<?php

namespace Mad\Database;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Mad\Service\MadUploadStorage;
use Mad\Ui\MadRecordInUse;

/**
 * MadRecordFiles — os arquivos de um registro saem com ele, quando ele sai DE
 * FATO do banco (fórum #274, decisão do dono: "só quando de fato excluir do
 * banco de dados").
 *
 * Só vale para o Model que DECLARA as colunas que guardam arquivo enviado
 * (o caminho no disco de uploads, como o Upload grava com `storage="disk"`):
 *
 *     class Pedido extends Model
 *     {
 *         protected array $madFiles = ['foto', 'anexos'];
 *     }
 *
 * O Studio escreve essa linha quando a coluna tem a marca "Guarda arquivo
 * enviado" em Modelos de dados. Sem a declaração nada muda: nenhum arquivo é
 * apagado. `protected array $madFiles = [];` (vazio) não apaga nada do registro,
 * mas leva os arquivos das filhas que o banco apaga junto (abaixo).
 *
 * Quando o arquivo sai (tudo conferido DEPOIS do commit, uma linha por vez):
 *
 *  - o registro não existe mais no banco — exclusão lógica (HasMadSoftDeletes
 *    com a coluna, SoftDeletes) não apaga nada, nem dele nem das filhas;
 *  - exclusão recusada (`deleting` devolve false), que lança erro ou cuja
 *    transação é desfeita: nada sai;
 *  - nenhuma linha da mesma tabela cita o caminho, em nenhuma das colunas
 *    declaradas ({@see stillCited()}; a linha na lixeira conta: restaurada,
 *    volta com ele);
 *  - o caminho é um arquivo do disco de uploads: `data:`/BLOB, endereço
 *    `http(s)://`, caminho absoluto ou com `..` ficam de fora;
 *  - o arquivo público sai com a pasta própria (fórum #269).
 *
 * Filhas: a que o próprio Model apaga junto (o `deleting` do Model gerado, pela
 * ação Cascade da FK) dispara os eventos dela, e cuida dos arquivos dela se
 * declarar os seus. A que só o BANCO apaga (`on delete cascade`, sem evento) é
 * lida ANTES da exclusão, pelas relações hasMany/hasOne do Model e pela regra
 * da FK no banco — a mesma leitura da pergunta "vai junto" da listagem —, até
 * {@see MAX_DEPTH} níveis; cada uma só tem o arquivo apagado se a linha dela
 * de fato sumiu. Exclusão em massa pela consulta (`Model::where()->delete()`)
 * não passa pelo Model e não apaga arquivo.
 *
 * A conferência do caminho é uma só para tudo o que tira arquivo do disco: o
 * Salvar do formulário e o bloco de anexos passam por {@see release()}.
 */
final class MadRecordFiles
{
    /** Níveis de filhas lidos: filhas, netas e bisnetas (como a pergunta "vai junto"). */
    public const MAX_DEPTH = 3;

    /** Linhas filhas lidas por exclusão; acima disso os arquivos delas ficam (e vai para o log). */
    public const MAX_ROWS = 2000;

    /** Arquivos procurados por consulta em {@see stillCited()}. */
    private const PATHS_PER_QUERY = 50;

    /** Linhas lidas antes de percorrer todas: quase sempre a primeira já responde. */
    private const FIRST_ROWS = 100;

    /** @var \WeakMap<Model, list<array{0:class-string<Model>,1:?string,2:mixed,3:string,4:string}>>|null */
    private static ?\WeakMap $pending = null;

    /** @var list<\Closure> O que espera o fim da requisição ({@see atRequestEnd()}). */
    private static array $atEnd = [];

    /** Liga os listeners (MadServiceProvider). */
    public static function listen(\Illuminate\Contracts\Events\Dispatcher $events): void
    {
        $events->listen('eloquent.deleting: *', [self::class, 'onDeleting']);
        $events->listen('eloquent.deleted: *', [self::class, 'onDeleted']);

        // Fim do pedido web ANTES do terminate dos middlewares: o da empresa com
        // banco próprio devolve a conexão ao banco padrão.
        $events->listen(\Illuminate\Foundation\Http\Events\RequestHandled::class, static fn () => self::flush());
        // O worker de fila não passa pelo fim de requisição. O job síncrono roda
        // no meio da tela, e espera por ela.
        foreach ([\Illuminate\Queue\Events\JobProcessed::class, \Illuminate\Queue\Events\JobExceptionOccurred::class] as $end) {
            $events->listen($end, static function (object $e): void {
                if ($e->connectionName !== 'sync') {
                    self::flush();
                }
            });
        }
    }

    /**
     * Roda `$callback` no fim da requisição, do job ou do comando: o registro
     * preenchido e gravado pelo código da tela, sem transação e sem o save() do
     * formulário, só então está gravado.
     */
    public static function atRequestEnd(\Closure $callback): void
    {
        self::$atEnd[] = $callback;
    }

    /** @internal Roda o que esperava o fim da requisição. O que não é pedido web nem job chega aqui pelo `terminating`. */
    public static function flush(): void
    {
        while (($callback = array_shift(self::$atEnd)) !== null) {
            try {
                $callback();
            } catch (\Throwable $e) {
                error_log('[MadRecordFiles] a conferência do fim da requisição falhou (' . $e::class . ').');
            }
        }
    }

    /** O Model declara `$madFiles` (mesmo vazio)? */
    public static function declares(Model $model): bool
    {
        return property_exists($model, 'madFiles');
    }

    /**
     * As colunas de arquivo que o Model declara, sem repetir e só com nome de
     * coluna válido.
     *
     * @return list<string>
     */
    public static function columns(Model $model): array
    {
        if (! self::declares($model)) {
            return [];
        }
        $raw = (fn () => $this->madFiles ?? [])->call($model);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $column) {
            if (is_string($column) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) && ! in_array($column, $out, true)) {
                $out[] = $column;
            }
        }

        return $out;
    }

    /** O registro tem algum arquivo nas colunas declaradas (para a pergunta da listagem)? */
    public static function hasFiles(Model $model): bool
    {
        foreach (self::columns($model) as $column) {
            foreach (self::paths($model->getRawOriginal($column, $model->getAttribute($column))) as $path) {
                if (self::isUploadPath($path)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * A linha da listagem (os valores, como a listagem os carregou) tem algum
     * arquivo nas colunas que `$class` declara? Coluna que a listagem não
     * carregou não conta.
     *
     * @param class-string<Model> $class
     */
    public static function rowHasFiles(string $class, array $row): bool
    {
        if (! is_subclass_of($class, Model::class)) {
            return false;
        }
        $model = new $class();
        // Com lixeira a exclusão só marca: nenhum arquivo sai — a pergunta não promete.
        if (MadRecordInUse::isTrashDelete($model)) {
            return false;
        }
        foreach (self::columns($model) as $column) {
            foreach (self::paths($row[$column] ?? null) as $path) {
                if (self::isUploadPath($path)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** O Model `$class` declara ao menos uma coluna de arquivo e a exclusão dele é de verdade (sem lixeira)? */
    public static function classHasColumns(string $class): bool
    {
        if (! is_subclass_of($class, Model::class)) {
            return false;
        }
        $model = new $class();

        return self::columns($model) !== [] && ! MadRecordInUse::isTrashDelete($model);
    }

    /**
     * "Excluir este registro?" → "Excluir este registro e os arquivos dele?".
     * Sem o "?" no fim, o complemento vai no fim.
     */
    public static function withFilesNote(string $message, bool $many = false): string
    {
        $note = (string) mad_t($many ? 'mad.ui.confirm_delete_files_many' : 'mad.ui.confirm_delete_files');
        if ($note === '' || str_starts_with($note, 'mad.ui.')) {
            $note = $many ? ' e os arquivos deles' : ' e os arquivos dele';
        }
        $trimmed = rtrim($message);
        if (str_ends_with($trimmed, '?')) {
            return substr($trimmed, 0, -1) . $note . '?';
        }

        return $trimmed . $note;
    }

    /** @internal Listener de `eloquent.deleting: *`. */
    public static function onDeleting(string $event, array $payload): void
    {
        $model = $payload[0] ?? null;
        if (! $model instanceof Model || ! self::declares($model) || MadRecordInUse::isTrashDelete($model)) {
            return;
        }
        try {
            $found = self::own($model);
            MadRecordInUse::forgetForeignKeys();
            $rows = 0;
            self::cascaded($model, 1, $found, $rows);
        } catch (\Throwable $e) {
            // Sem a lista, nada é apagado: o arquivo fica.
            error_log('[MadRecordFiles] não deu para ler os arquivos de ' . $model::class . ' (' . $e::class . ').');

            return;
        } finally {
            MadRecordInUse::forgetForeignKeys();
        }
        if ($found !== []) {
            self::$pending ??= new \WeakMap();
            self::$pending[$model] = $found;
        }
    }

    /** @internal Listener de `eloquent.deleted: *`. */
    public static function onDeleted(string $event, array $payload): void
    {
        $model = $payload[0] ?? null;
        if (! $model instanceof Model || self::$pending === null || ! isset(self::$pending[$model])) {
            return;
        }
        $found = self::$pending[$model];
        unset(self::$pending[$model]);

        $class = $model::class;
        $conn  = $model->getConnectionName();
        $key   = $model->getKey();
        self::afterCommit($model, static function () use ($class, $conn, $key, $found): void {
            self::discard($class, $conn, $key, $found);
        });
    }

    // ── A conferência ───────────────────────────────────────────────────

    /**
     * Tira do disco os arquivos que nenhuma linha da tabela de `$row` cita
     * mais. Chame depois de a gravação estar confirmada: a própria linha também
     * conta, e só então ela já não cita o que foi trocado.
     *
     * Na dúvida o arquivo fica: consulta que falha, valor que não dá para
     * interpretar, linha sem Model. Nunca lança.
     *
     * @param array<string, list<string>> $pathsByColumn coluna que guardava => caminhos
     * @param string|null                 $database      {@see databaseId()} de quando a linha foi gravada
     * @param list<string>                $also          outras colunas de arquivo da tela, conferidas também
     */
    public static function release(object $row, array $pathsByColumn, ?string $database = null, array $also = []): void
    {
        $paths = array_values(array_unique(array_filter(
            array_merge([], ...array_values($pathsByColumn)),
            static fn (string $path): bool => $path !== '' && ! str_starts_with($path, 'data:')
        )));
        if ($paths === [] || ! $row instanceof Model) {
            return;
        }
        $columns = array_values(array_filter(array_map('strval', array_keys($pathsByColumn)), static fn (string $c): bool => $c !== ''));
        try {
            if ($database !== null && $database !== self::databaseId($row)) {
                throw new \RuntimeException('a conexão aponta para outro banco');
            }
            $cited = self::stillCited($row, $columns, $paths, null, $also);
        } catch (\Throwable $e) {
            self::logKept($row, $columns, $e);

            return;
        }
        foreach (array_diff($paths, $cited) as $path) {
            try {
                MadUploadStorage::delete($path) || throw new \RuntimeException('o disco não apagou o arquivo');
            } catch (\Throwable $e) {
                // O banco já confirmou: o que sobra é um arquivo sem dono, no log.
                self::logKept($row, $columns, $e);
            }
        }
    }

    /**
     * O banco para o qual a conexão da linha aponta agora: na empresa com banco
     * próprio a conexão mantém o nome e troca de banco.
     */
    public static function databaseId(object $row): string
    {
        if (! $row instanceof Model) {
            return '';
        }
        $connection = $row->getConnection();

        return sha1((string) json_encode([
            $connection->getDatabaseName(),
            $connection->getTablePrefix(),
            DataScope::databaseIdentity((array) $connection->getConfig()),
        ], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * {@see release()} quando a transação da linha confirmar (desfeita, nada
     * sai). Sem transação aberta, roda já.
     *
     * @param array<string, list<string>> $pathsByColumn
     */
    public static function releaseAfterCommit(Model $row, array $pathsByColumn): void
    {
        self::afterCommit($row, static fn () => self::release($row, $pathsByColumn));
    }

    /**
     * Quais de `$paths` alguma linha da tabela de `$row` ainda cita, nas
     * colunas pedidas ou nas declaradas em `$madFiles`.
     *
     * Sem os filtros do Model (lixeira, unidade, dono): a linha escondida
     * também usa o arquivo. Lança se a consulta falhar — quem chama decide, e a
     * decisão é ficar com o arquivo.
     *
     * @param list<string> $columns
     * @param list<string> $paths
     * @param mixed        $exceptKey chave de uma linha que não conta
     * @param list<string> $also      outras colunas de arquivo da tela; a que a tabela não tem é ignorada
     * @return list<string>
     */
    public static function stillCited(Model $row, array $columns, array $paths, mixed $exceptKey = null, array $also = []): array
    {
        $columns = array_values(array_unique(array_merge($columns, self::columns($row))));
        $columns = array_merge($columns, self::inTable($row, $also, $columns));
        if ($columns === []) {
            return $paths;   // sem coluna para conferir: ficam todos
        }
        $connection = $row->getConnection();
        $cited      = [];
        foreach (array_chunk($paths, self::PATHS_PER_QUERY) as $chunk) {
            $search = static fn (): array => self::citedIn($row, $columns, $chunk, $exceptKey);
            // Transação aberta por outro motivo: num savepoint, para a consulta
            // que falha não derrubá-la (PostgreSQL).
            $cited = array_merge($cited, $connection->transactionLevel() > 0 ? $connection->transaction($search) : $search());
        }

        return $cited;
    }

    /**
     * As colunas de `$names` que a tabela de `$row` tem, com o nome que ela dá,
     * fora as de `$except`. Lança se a consulta falhar.
     *
     * @param  list<string> $names
     * @param  list<string> $except
     * @return list<string>
     */
    private static function inTable(Model $row, array $names, array $except): array
    {
        $names = array_diff(array_map('strtolower', $names), array_map('strtolower', $except));
        if ($names === []) {
            return [];
        }
        $connection = $row->getConnection();
        $list       = static fn (): array => $connection->getSchemaBuilder()->getColumnListing($row->getTable());
        $table      = $connection->transactionLevel() > 0 ? $connection->transaction($list) : $list();
        if ($table === []) {
            throw new \RuntimeException('não deu para ler as colunas da tabela');
        }

        return array_values(array_filter($table, static fn (string $column): bool => in_array(strtolower($column), $names, true)));
    }

    /**
     * De quem é `$path` antes de gravar nele um arquivo novo da coluna `$column`
     * de `$row`, pelo que está no banco agora (a linha na lixeira conta):
     *
     *  - `free`: ninguém o cita;
     *  - `own`: só essa coluna dessa linha;
     *  - `other`: outra linha ou outra coluna de arquivo, ou não deu para saber.
     *
     * Não olha o disco: o caminho citado pode estar sem o arquivo. Sem coluna de
     * arquivo a conferir, `free`. Nunca lança.
     *
     * @param list<string> $also outras colunas de arquivo da tela
     */
    public static function holder(?object $row, string $column, string $path, array $also = []): string
    {
        if (! $row instanceof Model) {
            return 'free';
        }
        try {
            $columns = self::inTable($row, array_filter([$column, ...self::columns($row), ...$also], static fn (string $c): bool => $c !== ''), []);
            if ($columns === []) {
                return 'free';
            }
            $key    = $row->exists ? $row->getKey() : null;
            $holder = 'free';
            if ($key !== null) {
                $connection = $row->getConnection();
                $read       = static fn (): ?object => $row->newInstance()->newQueryWithoutScopes()->toBase()->useWritePdo()
                    ->select($columns)->where($row->getKeyName(), $key)->first();
                foreach ((array) ($connection->transactionLevel() > 0 ? $connection->transaction($read) : $read()) as $name => $value) {
                    if (self::cites($value, $path)) {
                        if (strcasecmp((string) $name, $column) !== 0) {
                            return 'other';
                        }
                        $holder = 'own';
                    }
                }
            }

            return self::stillCited($row, $columns, [$path], $key) === [] ? $holder : 'other';
        } catch (\Throwable) {
            return 'other';
        }
    }

    /**
     * @param list<string> $columns
     * @param list<string> $paths
     * @return list<string>
     */
    private static function citedIn(Model $row, array $columns, array $paths, mixed $exceptKey): array
    {
        $names = [];
        foreach ($paths as $path) {
            // `\` é escape no LIKE, e `[` abre uma lista no SQL Server: viram o
            // curinga de um caractere. O curinga só traz linhas a mais; quem
            // decide é cites().
            $base    = basename($path);
            $names[] = str_replace(['\\', '['], '_', $base);
            // Em JSON o acento é gravado escapado.
            $names[] = str_replace(['\\', '['], '_', trim((string) json_encode($base), '"'));
        }
        $names = array_values(array_unique(array_filter($names, static fn (string $n): bool => $n !== '')));

        // Pela conexão de escrita: numa réplica atrasada, a linha recém-gravada
        // que usa o arquivo ainda não aparece.
        $query = $row->newInstance()->newQueryWithoutScopes()->toBase()->useWritePdo()->select($columns)
            ->where(static function ($q) use ($columns, $names): void {
                foreach ($columns as $column) {
                    foreach ($names as $name) {
                        $q->orWhere($column, 'like', '%' . $name . '%');
                    }
                }
            });
        if ($exceptKey !== null) {
            $query->where($row->getKeyName(), '!=', $exceptKey);
        }

        $left  = array_combine($paths, $paths);
        $check = static function (iterable $rows) use (&$left): int {
            $read = 0;
            foreach ($rows as $found) {
                $read++;
                foreach ((array) $found as $value) {
                    foreach ($left as $key => $path) {
                        if (self::cites($value, (string) $path)) {
                            unset($left[$key]);
                        }
                    }
                }
                if ($left === []) {
                    break;
                }
            }

            return $read;
        };
        // Um arquivo procurado: a primeira linha que o cita encerra a leitura.
        // Só percorre o resto quando as primeiras eram de nomes parecidos.
        $read = $check((clone $query)->limit(self::FIRST_ROWS)->get());
        if ($left !== [] && $read === self::FIRST_ROWS) {
            $check($query->cursor());
        }

        return array_values(array_diff($paths, $left));
    }

    /**
     * O valor da coluna cita `$path`? Um caminho só, lista por vírgula ou JSON
     * de qualquer formato. O valor que contém o caminho e não dá para
     * interpretar (JSON quebrado, texto livre, endereço completo) conta como
     * citação: o arquivo fica.
     */
    public static function cites(mixed $value, string $path): bool
    {
        if (is_resource($value)) {
            $value = stream_get_contents($value);
        }
        if (! is_string($value) || $path === '') {
            return false;
        }
        $value = trim($value);
        if ($value === '' || str_starts_with($value, 'data:')) {
            return false;
        }
        if ($value === $path) {
            return true;
        }
        if (in_array($value[0], ['[', '{', '"'], true)) {
            $data = json_decode($value, true);
            if ($data === null) {
                return str_contains($value, basename($path));
            }

            return self::citesIn($data, $path);
        }
        foreach (explode(',', $value) as $part) {
            $part = trim($part);
            if ($part === $path) {
                return true;
            }
            if (! self::isUploadPath($part) && str_contains($part, $path)) {
                return true;
            }
        }
        // O caminho inteiro solto no texto (ou com vírgula no nome): nem
        // `a.pdf` dentro de `aa.pdf`, nem dentro de outra pasta.
        return preg_match('#(?<![\p{L}\p{N}_./\-])' . preg_quote($path, '#') . '(?![\p{L}\p{N}_./\-])#u', $value) !== 0
            && str_contains($value, $path);
    }

    /** {@see cites()} em cada texto (chaves inclusive) de um JSON já lido. */
    private static function citesIn(mixed $data, string $path): bool
    {
        if (is_array($data)) {
            foreach ($data as $key => $item) {
                if ((is_string($key) && self::cites($key, $path)) || self::citesIn($item, $path)) {
                    return true;
                }
            }

            return false;
        }

        return is_string($data) && self::cites($data, $path);
    }

    /**
     * O arquivo ficou no disco. Sem o caminho e sem a mensagem do erro: a do
     * banco traz o SQL com o nome do arquivo.
     *
     * @param list<string> $columns
     */
    private static function logKept(Model $row, array $columns, \Throwable $e): void
    {
        error_log('[MadRecordFiles] arquivo mantido no disco: ' . $row->getTable() . '.' . implode(',', $columns) . ' (' . $e::class . ').');
    }

    // ── Internos ────────────────────────────────────────────────────────

    /**
     * As colunas de arquivo do próprio registro, com o valor gravado.
     *
     * @return list<array{0:class-string<Model>,1:?string,2:mixed,3:string,4:string}>
     */
    private static function own(Model $model): array
    {
        $out = [];
        $key = $model->getKey();
        if ($key === null) {
            return [];
        }
        foreach (self::columns($model) as $column) {
            $value = $model->getRawOriginal($column, $model->getAttribute($column));
            if (self::paths($value) !== []) {
                $out[] = [$model::class, $model->getConnectionName(), $key, $column, $value];
            }
        }

        return $out;
    }

    /**
     * As filhas que o BANCO vai apagar junto (`on delete cascade`), com o valor
     * das colunas das que declaram arquivos.
     *
     * @param list<array{0:class-string<Model>,1:?string,2:mixed,3:string,4:string}> $found
     */
    private static function cascaded(Model $model, int $depth, array &$found, int &$rows, ?\Illuminate\Database\Eloquent\Builder $parents = null): void
    {
        foreach (MadRecordInUse::childRelations($model, $parents === null) as $relation) {
            if (MadRecordInUse::deleteRule($relation, $model) !== 'cascade') {
                continue;
            }
            $query = $relation->getQuery();
            if ($parents !== null) {
                $query->whereIn(
                    $relation->getQualifiedForeignKeyName(),
                    (clone $parents)->select($model->qualifyColumn($relation->getLocalKeyName()))
                );
                if ($relation instanceof MorphOneOrMany) {
                    $query->where($relation->getQualifiedMorphType(), $relation->getMorphClass());
                }
            }
            // O banco apaga a linha da filha mesmo na lixeira dela: o escopo da
            // lixeira não pode esconder nenhuma.
            $query = $query->withoutGlobalScopes();
            $child = $relation->getRelated();
            $columns = self::columns($child);
            if ($columns !== []) {
                if ($rows >= self::MAX_ROWS) {
                    return;
                }
                foreach ((clone $query)->limit(self::MAX_ROWS - $rows + 1)->get() as $row) {
                    if (++$rows > self::MAX_ROWS) {
                        error_log('[MadRecordFiles] mais de ' . self::MAX_ROWS . ' linhas filhas ao excluir ' . $model::class . ': os arquivos das que passaram do limite ficam.');

                        return;
                    }
                    foreach ($columns as $column) {
                        $value = $row->getRawOriginal($column);
                        if (self::paths($value) !== []) {
                            $found[] = [$child::class, $row->getConnectionName(), $row->getKey(), $column, $value];
                        }
                    }
                }
            }
            if ($depth < self::MAX_DEPTH) {
                self::cascaded($child, $depth + 1, $found, $rows, $query);
            }
        }
    }

    /**
     * Depois do commit: apaga o que de fato ficou sem dono.
     *
     * @param class-string<Model>                                                     $rootClass
     * @param list<array{0:class-string<Model>,1:?string,2:mixed,3:string,4:string}> $found
     */
    private static function discard(string $rootClass, ?string $rootConn, mixed $rootKey, array $found): void
    {
        try {
            // O registro voltou (lixeira por outro caminho, restaurado, outra
            // inserção com a mesma chave): nada sai.
            if (self::rowExists($rootClass, $rootConn, $rootKey)) {
                return;
            }
        } catch (\Throwable $e) {
            error_log('[MadRecordFiles] não deu para conferir ' . $rootClass . ' (' . $e::class . ').');

            return;
        }

        $gone  = [];   // classe|chave => a linha sumiu?
        $files = [];   // classe|conexão => coluna => caminhos
        foreach ($found as [$class, $conn, $key, $column, $value]) {
            try {
                $id = $class . '|' . $conn . '|' . (string) $key;
                $gone[$id] ??= ! self::rowExists($class, $conn, $key);
                if (! $gone[$id]) {
                    continue;
                }
                foreach (self::storedFiles($value) as $path) {
                    if (self::isUploadPath($path)) {
                        $files[$class . '|' . $conn] ??= [self::instance($class, $conn), []];
                        $files[$class . '|' . $conn][1][$column][] = $path;
                    }
                }
            } catch (\Throwable $e) {
                error_log('[MadRecordFiles] não deu para conferir ' . $class . ' (' . $e::class . ').');
            }
        }
        foreach ($files as [$model, $pathsByColumn]) {
            self::release($model, $pathsByColumn);
        }
    }

    /** @param class-string<Model> $class */
    private static function rowExists(string $class, ?string $conn, mixed $key): bool
    {
        if ($key === null) {
            return true;   // sem chave não dá para conferir: o arquivo fica
        }

        return self::instance($class, $conn)->newQueryWithoutScopes()->whereKey($key)->toBase()->useWritePdo()->exists();
    }

    /** @param class-string<Model> $class */
    private static function instance(string $class, ?string $conn): Model
    {
        $model = new $class();
        if ($conn !== null) {
            $model->setConnection($conn);
        }

        return $model;
    }

    /**
     * Caminhos guardados numa célula: um só, a lista por vírgula (vários
     * arquivos) ou uma lista JSON de textos.
     *
     * @return list<string>
     */
    public static function paths(mixed $value): array
    {
        if (! is_string($value) || trim($value) === '') {
            return [];
        }
        $value = trim($value);
        if (str_starts_with($value, 'data:')) {
            return [];
        }
        if (str_starts_with($value, '[')) {
            $list = json_decode($value, true);

            return is_array($list)
                ? array_values(array_filter(array_map(static fn ($p) => is_string($p) ? trim($p) : '', $list), static fn (string $p): bool => $p !== ''))
                : [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $p): bool => $p !== ''));
    }

    /**
     * {@see paths()} do que vai sair do disco. A vírgula separa a lista de
     * vários arquivos, mas também cabe no nome de um arquivo só: o valor inteiro
     * que existe no disco é um caminho, e a parte sem pasta é pedaço de nome —
     * aí nada sai. Lança se o disco não responder.
     *
     * @return list<string>
     */
    private static function storedFiles(mixed $value): array
    {
        $paths = self::paths($value);
        $whole = is_string($value) ? trim($value) : '';
        if (count($paths) < 2 || str_starts_with($whole, '[')) {
            return $paths;
        }
        if (self::isUploadPath($whole) && MadUploadStorage::exists($whole)) {
            return [$whole];
        }
        foreach ($paths as $path) {
            if (! str_contains($path, '/')) {
                return [];
            }
        }

        return $paths;
    }

    /** Caminho relativo do disco de uploads (nada de `data:`, URL, absoluto ou `..`)? */
    public static function isUploadPath(string $path): bool
    {
        return $path !== ''
            && strlen($path) <= 1024
            && ! str_contains($path, "\0")
            && ! str_starts_with($path, 'data:')
            && ! str_contains($path, '://')
            && ! str_starts_with($path, '/')
            && ! str_starts_with($path, '\\')
            && ! preg_match('/^[A-Za-z]:/', $path)
            && ! in_array('..', preg_split('#[/\\\\]+#', $path), true);
    }

    /**
     * Roda `$callback` quando a transação do registro confirmar (desfeita, ele
     * não roda). Sem transação aberta, roda já — o banco já confirmou.
     */
    private static function afterCommit(Model $model, \Closure $callback): void
    {
        $connection = $model->getConnection();
        if ($connection->transactionLevel() === 0) {
            $callback();

            return;
        }
        try {
            $connection->afterCommit($callback);
        } catch (\RuntimeException $e) {
            // Transação aberta sem o gerenciador: não há como saber se ela vai
            // confirmar. O arquivo fica.
            error_log('[MadRecordFiles] transação sem gerenciador: os arquivos de ' . $model::class . ' ficam.');
        }
    }
}
