<?php

namespace Mad\Support;

use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Cache\NullStore;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * MadCache — onde guardar o que seria consultado de novo. Serve ao framework,
 * ao template base, aos apps e ao agente de IA.
 *
 * Escolha pelo DONO do dado:
 *
 *  1. Repete no MESMO pedido → memória do pedido. Não envelhece.
 *
 *     $limites = MadCache::once("limites:{$orgId}", fn () => Limites::calcular($orgId));
 *
 *     // zera sozinho se este pedido gravar numa das tabelas:
 *     $org = MadCache::once("org:{$id}", fn () => Org::find($id), on: ['organizacao']);
 *
 *  2. É do USUÁRIO LOGADO e muda pouco → sessão (já é lida em todo pedido:
 *     custo zero de consulta). Arrays pequenos e escalares, nunca Model.
 *
 *     $perfil = MadCache::session('perfil', 'perfis', fn () => Perfil::de($userId)->only(['id', 'nome']));
 *
 *  3. Vale para TODOS → cache compartilhado.
 *
 *     $plano = MadCache::shared("plano:{$orgId}", 'planos', fn () => Plano::de($orgId)->toArray());
 *
 * O CARIMBO (2º argumento de `session()` e `shared()`) é o que faz o valor valer
 * até alguém gravar: guardado com o valor, conferido em cada pedido. Quem grava
 * carimba — à mão (`MadCache::touch('planos')`) ou pela tabela, uma vez só, no
 * `boot()` de um provider:
 *
 *     MadCache::watch(['plano' => 'planos', 'perfil' => 'perfis']);
 *
 * `watch()` enxerga qualquer gravação feita PELO APP na tabela (Model, query
 * builder, seed, SQL cru). Gravação por fora do app (psql, outro sistema) só
 * aparece quando o prazo vence (`seconds`, 10 min por padrão).
 *
 * UMA leitura de cache por pedido: com `CACHE_STORE=database` cada `Cache::get`
 * é uma consulta. Os carimbos do `watch()` e tudo o que o app anunciar saem num
 * `Cache::many` só, na primeira vez que alguém precisar:
 *
 *     MadCache::alsoRead(fn () => ['shared' => ["plano:{$org}"], 'keys' => ['portao.rev']]);
 *     $rev = MadCache::read(['portao.rev'])['portao.rev'];   // já veio junto
 *
 * Garantias:
 *  - Cache fora do ar, valor ausente, vencido ou de outro carimbo: roda a
 *    consulta. Nunca lança por causa do cache; a exceção da sua consulta sobe.
 *  - Gravou dentro de transação: o carimbo só anda depois do commit, e até lá
 *    quem lê neste processo consulta o banco.
 *  - Memória e sessão zeram com o pedido, o job e o login. NADA é `static`:
 *    worker de fila e Octane não misturam usuário nem empresa.
 *  - A chave tem de dizer DE QUEM é o dado (`plano:{$orgId}`, nunca `plano`).
 *    `session()` já separa por usuário; o que mais mudar o valor vai em `by`.
 */
final class MadCache
{
    /** Prazo padrão do valor guardado: teto do atraso de uma gravação feita por fora do app. */
    public const SECONDS = 600;

    /** Acima disto (serializado) o valor não vai para a sessão, que é lida e regravada em todo pedido. */
    public const SESSION_LIMIT = 8192;

    private const MEMORY = 'mad.cache.memory';
    private const PLAN   = 'mad.cache.plan';

    /** Prefixo das chaves na sessão. */
    private const SESSION = 'mad_cache';

    /** O carimbo dura mais que qualquer valor guardado sob ele. */
    private const STAMP_SECONDS = 31536000;

    /** Comando longo (sem pedido nem job que zere a memória): idade máxima do que veio do cache. */
    private const CONSOLE_AGE = 5.0;

    /** Alvo de um INSERT/UPDATE/DELETE, com as aspas e o esquema de cada banco. */
    private const WRITE_TARGET = '/^\s*(?:insert(?:\s+or\s+\w+)?(?:\s+ignore)?\s+into|replace\s+into|merge\s+into|update(?:\s+or\s+insert\s+into|\s+only|\s+ignore)?|delete\s+from(?:\s+only)?|truncate(?:\s+table)?)\s+(?:[`"\[]?\w+[`"\]]?\.)*[`"\[]?(\w+)/i';

    // ── 1. memória do pedido ────────────────────────────────────────────────

    /**
     * Calcula uma vez por pedido (ou job). Aceita qualquer valor, inclusive
     * Model — mas a MESMA instância volta para todos: quem for alterá-la usa
     * `clone`. Exceção não é guardada.
     *
     * @param list<string> $on tabelas cuja gravação, neste pedido, esquece o valor
     */
    public static function once(string $key, Closure $compute, array $on = []): mixed
    {
        $memory = self::memory();
        if ($memory === null) {
            return $compute();
        }
        $key = 'once:' . $key;
        if (! isset($memory->values[$key])) {
            $value = $compute();
            $memory->values[$key] = ['v' => $value, 'stamps' => [], 'on' => $on];
        }

        return $memory->values[$key]['v'];
    }

    /** Esquece um valor de `once()`. Com `*` no fim, todos os que começam assim. */
    public static function forget(string $key): void
    {
        $memory = self::memory();
        if ($memory === null) {
            return;
        }
        $key = 'once:' . $key;
        if (! str_ends_with($key, '*')) {
            unset($memory->values[$key]);

            return;
        }
        $prefix = substr($key, 0, -1);
        foreach (array_keys($memory->values) as $k) {
            if (str_starts_with((string) $k, $prefix)) {
                unset($memory->values[$k]);
            }
        }
    }

    /** Esquece toda a memória do pedido. O cache e a sessão ficam como estão. */
    public static function flush(): void
    {
        $memory = self::memory();
        if ($memory !== null) {
            $memory->reset();
        }
    }

    // ── 2. sessão ───────────────────────────────────────────────────────────

    /**
     * Valor do usuário logado, guardado na sessão dele.
     *
     * @param string|list<string>  $stamps  carimbos que o invalidam ([] = só o prazo e o `$by`)
     * @param Closure              $compute devolve escalar ou array pequeno
     * @param array<string,scalar|null> $by o que mais muda o valor (unidade ativa, idioma…);
     *                                      o usuário da sessão já entra sozinho
     */
    public static function session(string $key, string|array $stamps, Closure $compute, array $by = [], int $seconds = self::SECONDS): mixed
    {
        $memory = self::memory();
        if ($memory === null) {
            return $compute();
        }

        $session = self::startedSession();
        $stamps  = (array) $stamps;
        $owner   = md5((string) json_encode([$session?->get('userid'), $by], JSON_PARTIAL_OUTPUT_ON_ERROR));
        $slot    = 'session:' . $key . ':' . $owner;
        if (isset($memory->values[$slot])) {
            return $memory->values[$slot]['v'];
        }

        // Sem sessão, sem cache para conferir o carimbo, ou com gravação ainda
        // não confirmada: a consulta de sempre.
        $seen = $session === null ? null : self::seen($stamps);
        if ($seen === null) {
            $value = $compute();
            $memory->values[$slot] = ['v' => $value, 'stamps' => $stamps, 'on' => []];

            return $value;
        }

        $name = self::SESSION . '.' . $key;
        $kept = $session->get($name);
        if (is_array($kept) && ($kept['o'] ?? null) === $owner && ($kept['s'] ?? null) === $seen
            && (int) ($kept['e'] ?? 0) > time() && array_key_exists('v', $kept)) {
            $value = $kept['v'];
        } else {
            $value = $compute();
            if (self::plain($value) && strlen(serialize($value)) <= self::SESSION_LIMIT) {
                $session->put($name, ['o' => $owner, 's' => $seen, 'e' => time() + $seconds, 'v' => $value]);
            } else {
                $session->forget($name);
            }
        }
        $memory->values[$slot] = ['v' => $value, 'stamps' => $stamps, 'on' => []];

        return $value;
    }

    // ── 3. cache compartilhado ──────────────────────────────────────────────

    /**
     * Valor que vale para todos os que usam a mesma chave.
     *
     * @param string|list<string> $stamps  carimbos que o invalidam ([] = só o prazo)
     * @param Closure             $compute devolve escalar ou array (Model não é guardado)
     * @param bool                $secret  guarda cifrado (APP_KEY): senha, token, credencial
     */
    public static function shared(string $key, string|array $stamps, Closure $compute, int $seconds = self::SECONDS, bool $secret = false): mixed
    {
        $memory = self::memory();
        if ($memory === null) {
            return $compute();
        }
        $slot = 'shared:' . $key;
        if (isset($memory->values[$slot])) {
            return $memory->values[$slot]['v'];
        }

        $found = false;
        $value = self::peek($key, $stamps, $found);
        if (! $found) {
            $value = $compute();
            self::put($key, $stamps, $value, $seconds, $secret);
        }
        $memory->values[$slot] = ['v' => $value, 'stamps' => (array) $stamps, 'on' => []];

        return $value;
    }

    /** Só olha: o valor guardado por `shared()`/`put()`, ou null (`$found` diz se havia). Não calcula. */
    public static function peek(string $key, string|array $stamps, bool &$found = false): mixed
    {
        $found = false;
        $seen  = self::seen((array) $stamps);
        if ($seen === null) {
            return null;
        }
        $cacheKey = self::valueKey($key);
        $kept     = self::read([$cacheKey])[$cacheKey] ?? null;
        if (! is_array($kept) || ($kept['s'] ?? null) !== $seen || (int) ($kept['e'] ?? 0) <= time() || ! array_key_exists('v', $kept)) {
            return null;
        }
        $value = $kept['v'];
        if (! empty($kept['x'])) {
            try {
                $value = unserialize(Crypt::decryptString((string) $value), ['allowed_classes' => false]);
            } catch (\Throwable) {
                return null; // cifrado com outra APP_KEY
            }
        }
        $found = true;

        return $value;
    }

    /**
     * Guarda sob os carimbos que ESTE pedido viu — lidos antes do cálculo: se
     * alguém gravou no meio, o próximo pedido recalcula. `shared()` já faz isto;
     * use direto quando o valor é montado aos poucos.
     */
    public static function put(string $key, string|array $stamps, mixed $value, int $seconds = self::SECONDS, bool $secret = false): void
    {
        $seen = self::seen((array) $stamps);
        // Dentro de transação no banco do cache, a linha ficaria presa até o
        // commit e travaria os outros pedidos.
        if ($seen === null || ! self::plain($value) || self::cacheTransaction() !== null) {
            return;
        }
        try {
            $kept = ['s' => $seen, 'e' => time() + $seconds, 'v' => $value];
            if ($secret) {
                $kept['v'] = Crypt::encryptString(serialize($value));
                $kept['x'] = 1;
            }
            // Folga no prazo do cache: quem decide a validade é o `e`, e linha
            // vencida no cache em banco custa um DELETE a quem a lê.
            Cache::put(self::valueKey($key), $kept, $seconds + self::SECONDS);
        } catch (\Throwable) {
            // cache fora do ar: o próximo pedido consulta de novo
        }
    }

    // ── carimbos ────────────────────────────────────────────────────────────

    /**
     * Carimba: todo valor guardado sob estes carimbos é recalculado no próximo
     * pedido de cada um. Chame depois de gravar. Com `$connection` em
     * transação, espera o commit (rollback não carimba).
     *
     * @param string|list<string> $stamps
     */
    public static function touch(string|array $stamps, Connection|string|null $connection = null): void
    {
        $stamps = array_values(array_unique((array) $stamps));
        if ($stamps === []) {
            return;
        }
        self::forgetStamped($stamps);

        $conn = null;
        try {
            $conn = is_string($connection) ? app('db')->connection($connection) : $connection;
        } catch (\Throwable) {
            $conn = null;
        }
        $plan = self::plan();
        if ($conn !== null && $conn->transactionLevel() > 0 && $plan !== null) {
            $name = (string) $conn->getName();
            foreach ($stamps as $stamp) {
                $plan->pending[$name][$stamp] = true;
            }

            return;
        }

        self::writeStamps($stamps);
    }

    /** O carimbo que este pedido viu; null = nunca carimbado (ou cache fora do ar). */
    public static function stamp(string $stamp): ?string
    {
        $key   = self::stampKey($stamp);
        $value = self::read([$key])[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Gravou na tabela, carimba. Chame no `boot()` de um provider. Vale na web,
     * no terminal e na fila; o fim de um `migrate` ou `db:seed` carimba tudo que
     * é vigiado, para o que eles gravam sem passar por aqui.
     *
     * `$unless` recebe o SQL e os valores e diz se ESTA gravação não interessa
     * aos valores guardados (linha que nunca entra neles). Na dúvida, devolva
     * false: carimbar à toa custa uma consulta, deixar de carimbar mostra dado velho.
     *
     * @param array<string, string|list<string>>       $tables tabela => carimbo(s)
     * @param (Closure(string, array<mixed>): bool)|null $unless
     */
    public static function watch(array $tables, ?Closure $unless = null): void
    {
        $plan = self::plan();
        if ($plan === null) {
            return;
        }
        foreach ($tables as $table => $stamps) {
            foreach ((array) $stamps as $stamp) {
                $plan->watch[strtolower((string) $table)][$stamp] = $unless ?? false;
            }
        }
    }

    // ── a leitura única ─────────────────────────────────────────────────────

    /**
     * Anuncia o que este app vai ler do cache, para sair na leitura única do
     * pedido. A função roda quando a leitura acontece (depois da sessão, nas
     * telas) e devolve:
     *
     *   ['shared' => ['plano:7'], 'stamps' => ['inbox:3'], 'keys' => ['chave.crua.do.Cache']]
     *
     * @param Closure(): array{shared?: list<string>, stamps?: list<string>, keys?: list<string>} $plan
     */
    public static function alsoRead(Closure $plan): void
    {
        $p = self::plan();
        if ($p !== null) {
            $p->reads[] = $plan;
        }
    }

    /**
     * Lê chaves do `Cache` aproveitando a leitura única do pedido. Ausente (ou
     * cache fora do ar) = null.
     *
     * @param  list<string>        $keys
     * @return array<string, mixed>
     */
    public static function read(array $keys): array
    {
        $memory = self::memory();
        if ($memory === null) {
            return array_fill_keys($keys, null);
        }

        if (self::store() instanceof ArrayStore) {
            return array_merge(array_fill_keys($keys, null), Cache::many($keys)); // já é memória: nada a economizar
        }

        // O cache mora num banco no meio de uma transação: só o que já veio. Uma
        // leitura com erro abortaria a transação do app no Postgres, e no MySQL ela
        // veria os carimbos de quando a transação começou.
        if (self::cacheTransaction() !== null) {
            return array_merge(array_fill_keys($keys, null), array_intersect_key($memory->raw, array_flip($keys)));
        }

        if ($memory->readAt !== null && microtime(true) - $memory->readAt > self::CONSOLE_AGE && self::console()) {
            $memory->forgetCache();
        }

        $missing = array_filter($keys, static fn (string $k): bool => ! array_key_exists($k, $memory->raw));
        if ($memory->readAt === null) {
            $memory->readAt = microtime(true); // antes do anúncio: ele pode ler o cache
            $missing = array_merge($missing, self::announced());
        }
        if ($missing !== [] && ! $memory->down) {
            try {
                $missing = array_values(array_unique($missing));
                $memory->raw += array_merge(array_fill_keys($missing, null), Cache::many($missing));
            } catch (\Throwable) {
                $memory->down = true; // uma tentativa por pedido
            }
        }

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $memory->raw[$key] ?? null;
        }

        return $out;
    }

    // ── internos ────────────────────────────────────────────────────────────

    /** @internal Ligado no boot do framework. */
    public static function listen(Dispatcher $events): void
    {
        // Custo em pedido comum: um `stripos` por consulta de leitura.
        $events->listen(QueryExecuted::class, static function (QueryExecuted $event): void {
            if (stripos(ltrim(substr($event->sql, 0, 12)), 'select') === 0) {
                return;
            }
            $prefix = strtolower((string) $event->connection->getTablePrefix());
            foreach (self::writtenTables($event->sql, $event->bindings) as $table) {
                self::wrote(
                    $prefix !== '' && str_starts_with($table, $prefix) ? substr($table, strlen($prefix)) : $table,
                    $event,
                );
            }
        });

        // Só o COMMIT de fora (nível 0) grava de verdade. Ouvinte, e não o
        // `afterCommit()` da conexão: aquele depende do gerente de transações,
        // que os testes e as conexões criadas à mão não têm.
        $events->listen(TransactionCommitted::class, static function (TransactionCommitted $event): void {
            $plan = self::plan();
            $name = (string) $event->connectionName;
            if ($plan === null || $event->connection->transactionLevel() > 0) {
                return;
            }
            $stamps = array_map('strval', array_keys($plan->pending[$name] ?? []));
            unset($plan->pending[$name]);
            self::release($name, $stamps);
        });
        $events->listen(TransactionRolledBack::class, static function (TransactionRolledBack $event): void {
            $plan = self::plan();
            $name = (string) $event->connectionName;
            // O que foi lido dentro da transação desfeita não vale mais.
            $memory = self::memory();
            if ($memory !== null) {
                $memory->values = [];
            }
            if ($plan !== null && $event->connection->transactionLevel() === 0) {
                unset($plan->pending[$name]);
                self::release($name, []);
            }
        });

        // Carga de dados: o que ela grava por um caminho que o SQL não mostra
        // (procedimento, COPY, importador externo) também tem de valer já.
        $events->listen(CommandFinished::class, static function (CommandFinished $event): void {
            $command = (string) $event->command;
            $plan    = self::plan();
            if ($plan !== null && $plan->watch !== [] && ($command === 'db:seed' || $command === 'migrate' || str_starts_with($command, 'migrate:'))) {
                self::touch(array_map('strval', array_keys(array_merge(...array_values($plan->watch)))));
            }
        });

        // Quem grava o `Cache` direto neste processo não deixa a memória velha.
        $events->listen(KeyWritten::class, static function (KeyWritten $event): void {
            self::cacheChanged($event->storeName, (string) $event->key, $event->value);
        });
        $events->listen(KeyForgotten::class, static function (KeyForgotten $event): void {
            self::cacheChanged($event->storeName, (string) $event->key, null);
        });
        $events->listen(CacheFlushed::class, static function (): void {
            $memory = self::memory();
            if ($memory !== null) {
                $memory->forgetCache();
            }
        });
    }

    /**
     * A transação da conexão acabou: carimba o que ela gravou e o que esperava
     * por ela (cache no mesmo banco).
     *
     * @param list<string> $stamps
     */
    private static function release(string $connection, array $stamps): void
    {
        $plan = self::plan();
        if ($plan !== null && isset($plan->deferred[$connection])) {
            array_push($stamps, ...array_map('strval', array_keys($plan->deferred[$connection])));
            unset($plan->deferred[$connection]);
        }
        if ($stamps !== []) {
            self::forgetStamped($stamps);
            self::writeStamps($stamps);
        }
    }

    /** @internal Tabela em que a instrução grava, em minúsculas; null = não é gravação. */
    public static function writtenTable(string $sql): ?string
    {
        return preg_match(self::WRITE_TARGET, $sql, $m) === 1 ? strtolower($m[1]) : null;
    }

    /**
     * As tabelas que a consulta grava. Script de várias instruções
     * (`DB::unprepared` de um dump) pode gravar em mais de uma.
     *
     * @internal
     *
     * @param  array<mixed> $bindings
     * @return list<string>
     */
    public static function writtenTables(string $sql, array $bindings = []): array
    {
        if ($bindings === [] && preg_match('/;\s*\S|^\s*(?:--|\/\*)/', $sql) === 1) {
            preg_match_all(str_replace('/^\s*', '/(?:^|[;\n])\s*', self::WRITE_TARGET), $sql, $m);

            return array_values(array_unique(array_map('strtolower', $m[1])));
        }
        $table = self::writtenTable($sql);

        return $table === null ? [] : [$table];
    }

    private static function wrote(string $table, QueryExecuted $event): void
    {
        $memory = self::memory();
        if ($memory !== null) {
            foreach ($memory->values as $key => $entry) {
                if ($entry['on'] !== [] && in_array($table, $entry['on'], true)) {
                    unset($memory->values[$key]);
                }
            }
        }

        $plan = self::plan();
        if ($plan === null || ! isset($plan->watch[$table])) {
            return;
        }
        $stamps = [];
        foreach ($plan->watch[$table] as $stamp => $unless) {
            if ($unless === false || ! $unless($event->sql, $event->bindings)) {
                $stamps[] = (string) $stamp;
            }
        }
        self::touch($stamps, $event->connection);
    }

    /** @param list<string> $stamps */
    private static function forgetStamped(array $stamps): void
    {
        $memory = self::memory();
        if ($memory === null) {
            return;
        }
        foreach ($memory->values as $key => $entry) {
            if (array_intersect($entry['stamps'], $stamps) !== []) {
                unset($memory->values[$key]);
            }
        }
    }

    /** @param list<string> $stamps */
    private static function writeStamps(array $stamps): void
    {
        // O cache mora num banco que está no meio de uma transação: gravar
        // agora prenderia a linha do carimbo até o fim dela.
        $busy = self::cacheTransaction();
        $plan = self::plan();
        if ($busy !== null && $plan !== null) {
            foreach ($stamps as $stamp) {
                $plan->deferred[(string) $busy->getName()][$stamp] = true;
            }

            return;
        }

        try {
            Cache::putMany(array_fill_keys(array_map(self::stampKey(...), $stamps), self::token()), self::STAMP_SECONDS);
        } catch (\Throwable) {
            // cache fora do ar: ninguém lê valor guardado enquanto isso
        }
    }

    /** A conexão do cache em banco, quando ela está no meio de uma transação. */
    private static function cacheTransaction(): ?Connection
    {
        try {
            $store = Cache::getStore();
            $conn  = $store instanceof DatabaseStore ? $store->getConnection() : null;

            return $conn instanceof Connection && $conn->transactionLevel() > 0 ? $conn : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Os carimbos como este pedido os vê, num texto só; null = não dá para
     * confiar em valor guardado (cache fora do ar, gravação sem commit).
     *
     * @param list<string> $stamps
     */
    private static function seen(array $stamps): ?string
    {
        $plan = self::plan();
        if ($plan !== null) {
            foreach ([...array_values($plan->pending), ...array_values($plan->deferred)] as $waiting) {
                if (array_intersect_key($waiting, array_flip($stamps)) !== []) {
                    return null;
                }
            }
        }

        // Cache que não sobrevive à requisição (`array`, `null`) não guarda carimbo:
        // a gravação de outro processo nunca chegaria aqui. Nos testes o `array`
        // dura entre as requisições do mesmo processo, e serve.
        $store = self::store();
        if ($store === null || $store instanceof NullStore
            || ($store instanceof ArrayStore && ! app()->runningUnitTests())) {
            return null;
        }

        $values = self::read(array_map(self::stampKey(...), $stamps));
        $memory = self::memory();
        if ($memory === null || $memory->down) {
            return null;
        }
        foreach ($values as $key => $value) {
            if (! is_string($value) || $value === '') {
                $value = self::firstStamp($key);
                if ($value === null) {
                    return null;
                }
                $values[$key] = $value;
            }
        }

        return implode('|', $values);
    }

    /**
     * Carimbo que ainda não existe (app novo, cache limpo) nasce AGORA, antes do
     * cálculo. Se "sem carimbo" valesse como carimbo, limpar o cache depois de
     * uma gravação ressuscitaria o valor guardado antes dela. `add` e não `put`:
     * quem gravou neste meio-tempo carimbou primeiro, e vale o dele.
     */
    private static function firstStamp(string $key): ?string
    {
        if (self::cacheTransaction() !== null) {
            return null;
        }
        try {
            $value = self::token();
            if (! Cache::add($key, $value, self::STAMP_SECONDS)) {
                $value = Cache::get($key);
            }
        } catch (\Throwable) {
            return null;
        }
        if (! is_string($value) || $value === '') {
            return null;
        }
        $memory = self::memory();
        if ($memory !== null) {
            $memory->raw[$key] = $value;
        }

        return $value;
    }

    /** Microssegundo + sufixo aleatório: dois processos no mesmo instante não geram o mesmo carimbo. */
    private static function token(): string
    {
        return sprintf('%.6f', microtime(true)) . '.' . bin2hex(random_bytes(3));
    }

    private static function store(): ?Store
    {
        try {
            return Cache::getStore();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return list<string> */
    private static function announced(): array
    {
        $plan = self::plan();
        if ($plan === null) {
            return [];
        }
        $stamps = [];
        foreach ($plan->watch as $of) {
            $stamps += $of;
        }
        $keys = array_map(self::stampKey(...), array_keys($stamps));
        foreach ($plan->reads as $read) {
            try {
                $want = (array) $read();
            } catch (\Throwable) {
                continue; // anúncio quebrado não derruba a leitura dos outros
            }
            array_push(
                $keys,
                ...array_map(self::stampKey(...), array_values((array) ($want['stamps'] ?? []))),
                ...array_map(self::valueKey(...), array_values((array) ($want['shared'] ?? []))),
                ...array_map('strval', array_values((array) ($want['keys'] ?? []))),
            );
        }

        return $keys;
    }

    private static function stampKey(string $stamp): string
    {
        return 'mad.stamp.' . self::app() . '.' . $stamp;
    }

    private static function valueKey(string $key): string
    {
        return 'mad.value.' . self::app() . '.' . $key;
    }

    /**
     * Identidade do app nas chaves: dois apps no mesmo Redis, com o mesmo
     * `CACHE_PREFIX`, não leem valor um do outro.
     */
    private static function app(): string
    {
        $db = (array) config('database.connections.iam', []);

        return substr(md5((string) json_encode([
            config('app.key'),
            $db['driver'] ?? null, $db['url'] ?? null, $db['host'] ?? null, $db['port'] ?? null,
            $db['database'] ?? null, $db['search_path'] ?? null, $db['prefix'] ?? null,
        ], JSON_PARTIAL_OUTPUT_ON_ERROR)), 0, 10);
    }

    private static function cacheChanged(?string $store, string $key, mixed $value): void
    {
        $memory = self::memory();
        if ($memory === null || ! array_key_exists($key, $memory->raw)) {
            return;
        }
        if ($store === null || $store === (string) config('cache.default')) {
            $memory->raw[$key] = $value;
        }
    }

    /** Só escalar e array de escalares: objeto guardado quebra quando a classe muda. */
    private static function plain(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (! self::plain($item)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || is_scalar($value);
    }

    /** A sessão DESTE pedido, só depois de aberta. Pedir antes congelaria a duração dela. */
    private static function startedSession(): ?\Illuminate\Contracts\Session\Session
    {
        try {
            $request = app()->bound('request') ? app('request') : null;
            if ($request === null || ! $request->hasSession()) {
                return null;
            }
            $session = $request->session();

            return $session->isStarted() ? $session : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function console(): bool
    {
        try {
            return app()->runningInConsole();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Memória do pedido: instância `scoped`, e zerada quando o pedido HTTP muda. */
    private static function memory(): ?MadCacheMemory
    {
        try {
            $app = app();
            if (! $app->bound(self::MEMORY)) {
                $app->scoped(self::MEMORY, static fn () => new MadCacheMemory());
            }
            /** @var MadCacheMemory $memory */
            $memory = $app->make(self::MEMORY);
            $memory->follow($app->bound('request') ? $app->make('request') : null);

            return $memory;
        } catch (\Throwable) {
            return null;
        }
    }

    /** O que os providers registram (vale pela vida do app, não do pedido). */
    private static function plan(): ?MadCachePlan
    {
        try {
            $app = app();
            if (! $app->bound(self::PLAN)) {
                $app->instance(self::PLAN, new MadCachePlan());
            }

            return $app->make(self::PLAN);
        } catch (\Throwable) {
            return null;
        }
    }
}
