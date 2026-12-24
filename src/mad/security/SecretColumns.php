<?php

namespace Mad\Security;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use WeakMap;

/**
 * SecretColumns — colunas das tabelas do framework que uma PÁGINA feita no
 * Studio nunca mostra nem devolve: a senha embaralhada e o segredo de dois
 * fatores dos usuários, os tokens, as chaves e os segredos (risco 8 do fórum
 * #585).
 *
 * A página gerada sobre uma dessas tabelas (incorporada ao modelo ou
 * importada) lê pelo Model que o MadBuilder gera, e esse Model chama
 * {@see guard()} no booted(). Daí em diante, por esse Model:
 *
 *  - a coluna não sai do banco: `SELECT *` vira a lista das outras colunas, e
 *    a coluna pedida pelo nome (listagem, relatório, `pluck`, combo, API REST,
 *    exportação) volta vazia (`NULL AS coluna`);
 *  - filtro, busca e ordenação por ela não respondem pelo valor gravado (a
 *    condição compara com vazio, a ordenação sai) — nada de adivinhar o valor
 *    letra a letra pela busca. Vale também para o SQL escrito à mão
 *    (`whereRaw`, `orderByRaw`, `selectRaw`), fora de texto entre aspas simples;
 *  - gravar por ela não grava: o Salvar de um formulário ou da API REST
 *    descarta o valor e mantém o que está no banco. Senha e dois fatores
 *    seguem trocados só pelas telas e serviços do framework.
 *
 * Os Models do próprio framework (`App\Models\Iam\User`…) NÃO chamam guard():
 * login, troca de senha e dois fatores precisam da coluna. A IA do app tem a
 * barreira própria ({@see ProtectedData}). Fora do alcance: atualização em
 * massa pelo construtor de consulta (`Model::query()->update([...])`),
 * `saveQuietly()` e SQL que junta (join) a tabela a partir de outro Model —
 * é código escrito à mão, não o que a página gerada faz.
 */
final class SecretColumns
{
    /** Nome do escopo global que o guard() registra. */
    public const SCOPE = 'mad_secret_columns';

    /**
     * Tabela do framework → colunas que a página não mostra nem grava.
     * Conferido no schema do framework (create_mad_schema + migrations).
     *
     * @var array<string, list<string>>
     */
    public const TABLES = [
        // senha embaralhada e segredo do aplicativo autenticador
        'mad_iam_user' => ['password', 'two_factor_secret'],
        // credencial do login pela API REST
        'mad_api_session' => ['credential_fp'],
        'mad_api_token' => ['token_hash'],
        'mad_api_refresh_token' => ['token_hash'],
        // tokens do Copilot IA, da Central de Comando e do MCP
        'mad_mcp_token' => ['token_hash'],
        // link público de documento: o token e a senha do link
        'mad_ged_shared_link' => ['token', 'token_sealed', 'password_hash'],
        // webhooks recebidos: chave do endereço e segredo da assinatura
        'mad_sys_webhook_endpoint' => ['key_hash', 'key_sealed', 'secret', 'secret_previous'],
        // link da tarefa para quem é de fora do app
        'mad_wf_task' => ['external_token_hash'],
        // cartão no provedor de pagamento
        'mad_iam_payment_method' => ['gateway_token'],
        // onde fica o banco de cada empresa
        'mad_iam_tenant' => ['db_config'],
        // tabelas do Laravel que o framework cria
        'password_reset_tokens' => ['token'],
        'sessions' => ['payload'],
    ];

    /** Preferências: a coluna do valor é secreta só nas linhas de segredo. */
    public const PREFERENCE_TABLE = 'mad_sys_preference';

    /**
     * Linhas de segredo das preferências, quando o app não tem a lista
     * ({@see \App\Service\Sys\PreferenceSecrets::KEYS}).
     *
     * @var list<string>
     */
    private const PREFERENCE_FALLBACK = [
        'smtp_pass', 'ai_openrouter_api_key', 'ai_anthropic_api_key', 'ai_google_api_key',
        'ai_openai_api_key', 'ai_xai_api_key', 'google_recaptcha_secret_key',
        'social_google_client_secret', 'social_microsoft_client_secret',
    ];

    /** Colunas listadas por tabela (o `SELECT *` vira a lista sem as secretas). */
    private static array $columnCache = [];

    /** @var list<string>|null linhas de segredo das preferências, já reunidas */
    private static ?array $preferenceKeys = null;

    /** Expressões que esta classe criou (não são reescritas de novo). */
    private static ?WeakMap $own = null;

    /** @return list<string> as colunas secretas da tabela (vazio = nenhuma) */
    public static function of(string $table): array
    {
        return self::TABLES[self::bare($table)] ?? [];
    }

    /** A tabela tem coluna secreta, inteira ou em algumas linhas? */
    public static function protects(string $table): bool
    {
        return self::of($table) !== [] || self::bare($table) === self::PREFERENCE_TABLE;
    }

    public static function isSecret(string $table, string $column): bool
    {
        return in_array(strtolower(self::unquote($column)), self::of($table), true);
    }

    /**
     * Liga a proteção no Model (chamado do booted() do Model gerado). Tabela
     * sem coluna secreta: a consulta segue como está.
     *
     * @param class-string<Model> $modelClass
     */
    public static function guard(string $modelClass): void
    {
        if (! is_subclass_of($modelClass, Model::class)) {
            return;
        }

        $modelClass::addGlobalScope(self::SCOPE, static function (Builder $builder): void {
            $table = $builder->getModel()->getTable();
            if (! self::protects($table)) {
                return;
            }
            $query = $builder->getQuery();
            // Já agora: filtro e ordem desta consulta, também quando ela vira
            // subconsulta de outra (whereHas, has) e não passa pelo callback.
            self::rewrite($query, $table, false);
            $query->beforeQuery(static function (QueryBuilder $q) use ($table): void {
                self::rewrite($q, $table);
            });
        });

        $modelClass::saving(static function (Model $model): void {
            foreach (self::writableSecrets($model) as $column) {
                $model->offsetUnset($column);
            }
        });
    }

    /**
     * A consulta como vai ao banco: sem a coluna secreta no SELECT, e sem
     * filtro nem ordenação que respondam pelo valor dela.
     */
    public static function rewrite(QueryBuilder $query, string $table, bool $columns = true): void
    {
        $prefix = self::alias($query, $table);
        $map = self::replacements($query, $table, $prefix);
        if ($map === []) {
            return;
        }

        if ($columns) {
            if ($query->aggregate === null) {
                self::rewriteColumns($query, $table, $prefix, $map);
            } elseif (is_array($query->aggregate['columns'] ?? null)) {
                $query->aggregate['columns'] = array_map(
                    static fn ($c) => ($sql = self::replaceRef($c, $query, $table, $prefix, $map)) === null ? $c : self::own(new Expression($sql)),
                    $query->aggregate['columns'],
                );
            }
        }
        if (is_array($query->wheres)) {
            self::rewriteWheres($query->wheres, $query, $table, $prefix, $map);
        }
        foreach (['orders', 'unionOrders'] as $key) {
            if (is_array($query->{$key})) {
                $query->{$key} = self::rewriteOrders($query->{$key}, $query, $table, $prefix, $map);
            }
        }
    }

    /**
     * Só a ordenação da consulta, como em {@see rewrite()}: a coluna secreta
     * sai, e o valor das preferências ordena sem os segredos.
     */
    public static function rewriteOrder(QueryBuilder $query, string $table): void
    {
        $wheres = $query->wheres;
        $query->wheres = [];
        try {
            self::rewrite($query, $table, false);
        } finally {
            $query->wheres = $wheres;
        }
    }

    /** Esquece as colunas listadas (teste, migration no mesmo processo). */
    public static function flush(): void
    {
        self::$columnCache = [];
        self::$preferenceKeys = null;
    }

    // ── internos ──────────────────────────────────────────────────────────────

    /**
     * Coluna secreta → o SQL que entra no lugar dela. A secreta vira `NULL`;
     * o valor das preferências vira vazio só nas linhas de segredo.
     *
     * @return array<string, string>
     */
    private static function replacements(QueryBuilder $query, string $table, string $prefix): array
    {
        $map = array_fill_keys(self::of($table), 'NULL');
        if (self::bare($table) === self::PREFERENCE_TABLE) {
            $grammar = $query->getGrammar();
            $keys = array_values(array_filter(self::preferenceKeys(), static fn (string $k): bool => preg_match('/^[a-z0-9_.-]+$/i', $k) === 1));
            if ($keys !== []) {
                $map['preference'] = sprintf(
                    '(CASE WHEN %s IN (%s) THEN NULL ELSE %s END)',
                    $grammar->wrap($prefix . '.id'),
                    implode(', ', array_map(static fn (string $k): string => "'" . $k . "'", $keys)),
                    $grammar->wrap($prefix . '.preference'),
                );
            }
        }

        return $map;
    }

    /** Colunas secretas que o registro traz para gravar (o Salvar as descarta). */
    private static function writableSecrets(Model $model): array
    {
        $table = $model->getTable();
        $attributes = $model->getAttributes();
        $out = [];
        foreach (self::of($table) as $column) {
            if (array_key_exists($column, $attributes)) {
                $out[] = $column;
            }
        }
        if (self::bare($table) === self::PREFERENCE_TABLE && array_key_exists('preference', $attributes)
            && in_array((string) $model->getAttribute('id'), self::preferenceKeys(), true)) {
            $out[] = 'preference';
        }

        return $out;
    }

    /** @param array<string, string> $map */
    private static function rewriteColumns(QueryBuilder $query, string $table, string $prefix, array $map): void
    {
        $grammar = $query->getGrammar();
        $out = [];
        foreach ($query->columns ?? ['*'] as $column) {
            if (is_string($column) && self::isStar($column, $table, $prefix)) {
                $bareStar = trim($column) === '*';
                $tablePrefix = $bareStar ? $prefix : substr(trim(self::unquote($column)), 0, -2);
                foreach (self::listing($query, $table) as $name) {
                    $lower = strtolower($name);
                    if (($map[$lower] ?? null) === 'NULL') {
                        continue;
                    }
                    $out[] = isset($map[$lower])
                        ? self::own(new Expression($map[$lower] . ' as ' . $grammar->wrap($name)))
                        : $tablePrefix . '.' . $name;
                }
                // `*` com junção traz também as colunas das outras tabelas.
                if ($bareStar) {
                    foreach ((array) $query->joins as $join) {
                        if ($join instanceof JoinClause && is_string($join->table)) {
                            $out[] = self::alias($join, $join->table) . '.*';
                        }
                    }
                }

                continue;
            }
            if (is_string($column) && ($ref = self::reference($column, $table, $prefix, $map)) !== null) {
                [$name, $as] = $ref;
                $out[] = self::own(new Expression($map[$name] . ' as ' . $grammar->wrap($as)));

                continue;
            }
            if ($column instanceof Expression && ! self::isOwn($column)) {
                $sql = (string) $column->getValue($grammar);
                $new = self::replaceInSql($sql, $table, $prefix, $map);
                $out[] = $new === $sql ? $column : self::own(new Expression($new));

                continue;
            }
            $out[] = $column;
        }
        $query->columns = $out;
    }

    /** @param array<string, string> $map */
    private static function rewriteWheres(array &$wheres, QueryBuilder $query, string $table, string $prefix, array $map): void
    {
        foreach ($wheres as &$where) {
            if (($where['type'] ?? '') === 'Nested' && ($where['query'] ?? null) instanceof QueryBuilder) {
                if (is_array($where['query']->wheres)) {
                    self::rewriteWheres($where['query']->wheres, $query, $table, $prefix, $map);
                }

                continue;
            }
            if (strtolower((string) ($where['type'] ?? '')) === 'raw' && is_string($where['sql'] ?? null)) {
                $where['sql'] = self::replaceInSql($where['sql'], $table, $prefix, $map);

                continue;
            }
            foreach (['column', 'first', 'second'] as $key) {
                if (! array_key_exists($key, $where)) {
                    continue;
                }
                $sql = self::replaceRef($where[$key], $query, $table, $prefix, $map);
                if ($sql !== null) {
                    $where[$key] = self::own(new Expression($sql));
                }
            }
        }
        unset($where);
    }

    /**
     * Ordem pela coluna secreta sai (o PostgreSQL nem aceita `ORDER BY NULL`);
     * pelo valor das preferências, ordena pelo valor já sem os segredos.
     *
     * @param array<string, string> $map
     */
    private static function rewriteOrders(array $orders, QueryBuilder $query, string $table, string $prefix, array $map): array
    {
        $out = [];
        foreach ($orders as $order) {
            if (isset($order['column'])) {
                $sql = self::replaceRef($order['column'], $query, $table, $prefix, $map);
                if ($sql === null) {
                    $out[] = $order;
                } elseif (! self::isNullSql($sql)) {
                    $order['column'] = self::own(new Expression($sql));
                    $out[] = $order;
                }

                continue;
            }
            if (strtolower((string) ($order['type'] ?? '')) === 'raw' && is_string($order['sql'] ?? null)) {
                $terms = [];
                foreach (self::splitTopLevel($order['sql']) as $term) {
                    $new = self::replaceInSql($term, $table, $prefix, $map);
                    if (! self::isNullSql((string) preg_replace('/\s+(asc|desc)?\s*(nulls\s+(first|last))?\s*$/i', '', $new))) {
                        $terms[] = $new;
                    }
                }
                if ($terms !== []) {
                    $order['sql'] = implode(', ', $terms);
                    $out[] = $order;
                }

                continue;
            }
            $out[] = $order;
        }

        return $out;
    }

    /**
     * O SQL que entra no lugar da referência (nome de coluna ou expressão
     * escrita à mão); null quando ela não toca coluna secreta.
     *
     * @param array<string, string> $map
     */
    private static function replaceRef(mixed $ref, QueryBuilder $query, string $table, string $prefix, array $map): ?string
    {
        if (is_string($ref)) {
            $hit = self::reference($ref, $table, $prefix, $map);

            return $hit === null ? null : $map[$hit[0]];
        }
        if ($ref instanceof Expression && ! self::isOwn($ref)) {
            $sql = (string) $ref->getValue($query->getGrammar());
            $new = self::replaceInSql($sql, $table, $prefix, $map);

            return $new === $sql ? null : $new;
        }

        return null;
    }

    /**
     * `password`, `mad_iam_user.password`, `"password" as senha` → [coluna,
     * nome na saída]; null quando não é coluna secreta desta tabela.
     *
     * @param array<string, string> $map
     * @return array{0: string, 1: string}|null
     */
    private static function reference(string $column, string $table, string $prefix, array $map): ?array
    {
        $expr = trim($column);
        $as = null;
        if (preg_match('/^(.+?)\s+as\s+(.+)$/i', $expr, $m)) {
            [$expr, $as] = [trim($m[1]), self::unquote(trim($m[2]))];
        }
        $expr = self::unquote($expr);
        if (preg_match('/[^\w.]/', $expr)) {
            return null;
        }
        $qualifier = null;
        if (str_contains($expr, '.')) {
            $qualifier = substr($expr, 0, (int) strrpos($expr, '.'));
            $expr = substr($expr, (int) strrpos($expr, '.') + 1);
        }
        $name = strtolower($expr);
        if (! isset($map[$name]) || ($qualifier !== null && ! self::sameTable($qualifier, $table, $prefix))) {
            return null;
        }

        return [$name, $as ?? $expr];
    }

    /**
     * Troca a coluna secreta dentro de SQL escrito à mão (fora de texto entre
     * aspas simples). Com a tabela na frente, só se for esta tabela.
     *
     * @param array<string, string> $map
     */
    private static function replaceInSql(string $sql, string $table, string $prefix, array $map): string
    {
        $parts = preg_split("/('(?:[^']|'')*')/", $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $sql;
        }
        $names = implode('|', array_map(static fn (string $c): string => preg_quote($c, '/'), array_keys($map)));
        $pattern = '/(?<![\w$])((?:["`\[]?[A-Za-z_]\w*["`\]]?\s*\.\s*)?)["`\[]?(' . $names . ')["`\]]?(?![\w$(])/i';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue; // texto entre aspas simples
            }
            $parts[$i] = (string) preg_replace_callback($pattern, static function (array $m) use ($table, $prefix, $map): string {
                $qualifier = trim(rtrim(trim($m[1]), '.'));
                if ($qualifier !== '' && ! self::sameTable($qualifier, $table, $prefix)) {
                    return $m[0];
                }

                return $map[strtolower($m[2])];
            }, $part);
        }

        return implode('', $parts);
    }

    /** Termos de um ORDER BY escrito à mão, separados pelas vírgulas de fora. */
    private static function splitTopLevel(string $sql): array
    {
        $terms = [];
        $depth = 0;
        $quote = null;
        $current = '';
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];
            if ($quote !== null) {
                $quote = $ch === $quote ? null : $quote;
            } elseif ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
            } elseif ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
            } elseif ($ch === ',' && $depth === 0) {
                $terms[] = trim($current);
                $current = '';

                continue;
            }
            $current .= $ch;
        }
        $terms[] = trim($current);

        return array_values(array_filter($terms, static fn (string $t): bool => $t !== ''));
    }

    private static function isNullSql(string $sql): bool
    {
        return preg_match('/^[\s(]*NULL[\s)]*$/i', $sql) === 1;
    }

    private static function isStar(string $column, string $table, string $prefix): bool
    {
        $column = trim(self::unquote($column));
        if ($column === '*') {
            return true;
        }

        return str_ends_with($column, '.*') && self::sameTable(substr($column, 0, -2), $table, $prefix);
    }

    private static function sameTable(string $name, string $table, string $prefix): bool
    {
        $name = strtolower(trim(self::unquote($name)));

        return $name === strtolower($table) || $name === strtolower(self::unquote($prefix)) || self::bare($name) === self::bare($table);
    }

    /** O nome com que a tabela aparece no FROM (o alias, quando há). */
    private static function alias(QueryBuilder $query, string $table): string
    {
        $from = $query instanceof JoinClause ? $query->table : $query->from;
        $from = is_string($from) ? trim($from) : $table;
        if (preg_match('/\s+as\s+(\S+)$/i', $from, $m)) {
            return $m[1];
        }

        return $from;
    }

    /** @return list<string> */
    private static function listing(QueryBuilder $query, string $table): array
    {
        $connection = $query->getConnection();
        $key = $connection->getName() . '|' . $connection->getDatabaseName() . '|' . $table;
        if (! isset(self::$columnCache[$key])) {
            self::$columnCache[$key] = array_values($connection->getSchemaBuilder()->getColumnListing($table));
        }

        return self::$columnCache[$key];
    }

    /**
     * As linhas de segredo das preferências: a lista do app, quando ele tem, e
     * sempre a do pacote e a das credenciais de cobrança do app.
     *
     * @return list<string>
     */
    public static function preferenceKeys(): array
    {
        if (self::$preferenceKeys !== null) {
            return self::$preferenceKeys;
        }
        $keys = self::PREFERENCE_FALLBACK;
        foreach (['App\\Service\\Sys\\PreferenceSecrets::KEYS', 'App\\Service\\Billing\\BillingSettings::SECRET_KEYS'] as $list) {
            if (class_exists(strstr($list, '::', true)) && defined($list)) {
                $keys = array_merge($keys, array_map('strval', (array) constant($list)));
            }
        }

        return self::$preferenceKeys = array_values(array_unique($keys));
    }

    private static function own(Expression $expr): Expression
    {
        self::$own ??= new WeakMap();
        self::$own[$expr] = true;

        return $expr;
    }

    private static function isOwn(Expression $expr): bool
    {
        return self::$own !== null && isset(self::$own[$expr]);
    }

    private static function unquote(string $name): string
    {
        return str_replace(['"', '`', '[', ']'], '', $name);
    }

    /** `schema.tabela` → `tabela`, sem aspas, minúsculo. */
    private static function bare(string $name): string
    {
        $name = strtolower(trim(self::unquote($name)));

        return str_contains($name, '.') ? substr($name, (int) strrpos($name, '.') + 1) : $name;
    }
}
