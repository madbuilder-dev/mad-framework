<?php

namespace Mad\Security;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * RecordOutput — o registro como ele sai do servidor (resposta de API, JSON da
 * página), sem as colunas de {@see SecretColumns}.
 *
 * Vale só na saída e só na instância que está saindo: quem manda é a TABELA do
 * registro, em qualquer nível de relação carregada, seja qual for o Model do
 * app. Nada é ligado no Model: consulta, gravação e a leitura do campo pelo
 * código (`$user->password`) seguem como estão. O {@see SecretColumns::guard()}
 * é outra coisa: a consulta do Model que a página gerada usa.
 *
 * Tabela sem coluna secreta: o mesmo array de sempre, sem consulta ao banco.
 */
final class RecordOutput
{
    /**
     * Nomes que o app também pode dar a uma tabela dele: só valem quando a
     * tabela tem estas colunas, as da tabela que o Laravel cria.
     *
     * @var array<string, list<string>>
     */
    private const LARAVEL_TABLES = [
        'sessions' => ['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity'],
        'password_reset_tokens' => ['email', 'token', 'created_at'],
    ];

    /** @var array<string, list<string>> tabela (como o Model a escreve) → colunas */
    private static array $byTable = [];

    /** @var array<string, bool> conexão|banco|tabela → é a tabela do Laravel? */
    private static array $laravelTable = [];

    /** @var array<string, true>|null todo nome de coluna secreta, de qualquer tabela */
    private static ?array $names = null;

    /**
     * O `toArray()` do registro (ou da coleção), pronto para sair.
     *
     * @return array<array-key, mixed>
     */
    public static function toArray(object $value): array
    {
        self::hide($value);
        $data = $value instanceof Arrayable || method_exists($value, 'toArray') ? (array) $value->toArray() : (array) $value;

        // Relação que um accessor carregou durante o próprio toArray().
        return self::strip($value, $data);
    }

    /**
     * Esconde as colunas nos registros de `$value` (registro, coleção, página
     * ou array), em qualquer nível de relação já carregada.
     */
    public static function hide(mixed $value): void
    {
        $seen = [];
        self::walk($value, $seen);
    }

    /**
     * Valor que ainda leva registro dentro → o que vai no JSON. O resto volta
     * como veio.
     */
    public static function plain(mixed $value): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_array($item) || is_object($item)) {
                    $value[$key] = self::plain($item);
                }
            }

            return $value;
        }
        if ($value instanceof Model) {
            // Model com JSON próprio: a forma é dele.
            if ((new \ReflectionMethod($value, 'jsonSerialize'))->class === Model::class) {
                return self::toArray($value);
            }
            self::hide($value);

            return $value;
        }
        if ($value instanceof Collection && (new \ReflectionMethod($value, 'jsonSerialize'))->class === Collection::class) {
            return array_map(self::plainItem(...), $value->all());
        }
        self::hide($value);

        return $value;
    }

    /** Item de coleção, na mesma ordem do `Collection::jsonSerialize()`. */
    private static function plainItem(mixed $item): mixed
    {
        if ($item instanceof \JsonSerializable || ! ($item instanceof Jsonable || $item instanceof Arrayable)) {
            return self::plain($item);
        }
        self::hide($item);

        return self::plain($item instanceof Jsonable ? json_decode($item->toJson(), true) : $item->toArray());
    }

    /**
     * O caminho (`coluna`, `relacao.coluna`, `itens.*.coluna`; com `->` também)
     * termina numa coluna que não sai?
     */
    public static function hidesPath(mixed $record, string $path): bool
    {
        $parts = array_map(trim(...), explode('.', str_replace('->', '.', trim($path, "{} \t\n\r"))));
        // Só anda pelas relações quando algum trecho tem nome de coluna secreta.
        $names = self::names();
        foreach ($parts as $part) {
            if (isset($names[strtolower($part)])) {
                return self::reaches($record, $parts);
            }
        }

        return false;
    }

    /**
     * Dos campos de coluna de uma listagem, os que podem ser de coluna que não
     * sai (pelo nome; quem confirma, linha a linha, é {@see hidesPath()}).
     *
     * @param  list<string> $fields
     * @return list<string>
     */
    public static function guardedFields(array $fields): array
    {
        $names = implode('|', array_keys(self::names()));

        return array_values(array_unique(array_filter(
            $fields,
            static fn (string $field): bool => preg_match('/(?<![\w])(?:' . $names . ')(?![\w])/i', $field) === 1,
        )));
    }

    /**
     * Esvazia, na linha pronta para a tela, os campos (`coluna`,
     * `relacao->coluna`, `{a} - {relacao->b}`) que terminam em coluna que não sai.
     *
     * @param  array<array-key, mixed> $row
     * @param  list<string>            $fields os de {@see guardedFields()}
     * @return array<array-key, mixed>
     */
    public static function blank(array $row, mixed $record, array $fields): array
    {
        if (! $record instanceof Model) {
            return $row;
        }
        foreach ($fields as $field) {
            foreach (preg_match_all('/\{([^}]+)\}/', $field, $m) ? $m[1] : [$field] as $path) {
                if (self::hidesPath($record, $path)) {
                    $row[$field] = null;
                    break;
                }
            }
        }

        return $row;
    }

    /** Colunas do registro que não saem. @return list<string> */
    public static function columnsOf(Model $record): array
    {
        $table = $record->getTable();
        $columns = self::ofTable($table);
        if ($columns === []) {
            return [];
        }
        if ($columns === ['preference']) {
            // Só nas linhas de segredo; sem o id não dá para saber qual é a linha.
            $id = $record->getAttributes()['id'] ?? null;

            return $id === null || in_array((string) $id, SecretColumns::preferenceKeys(), true) ? $columns : [];
        }

        return self::isFrameworkTable($record->getConnection(), $table) ? $columns : [];
    }

    /**
     * O campo do pedido (`coluna`, `tabela.coluna`, `apelido.coluna`) é coluna
     * que não sai, na tabela do Model ou numa que a consulta junta? O valor
     * das preferências não entra: depende da linha.
     */
    public static function guardsField(Builder $query, string $field): bool
    {
        $field = strtolower(trim(self::unquote(explode('->', $field)[0])));
        $dot = strrpos($field, '.');
        $column = $dot === false ? $field : substr($field, $dot + 1);
        if ($column === 'preference' || ! isset(self::names()[$column])) {
            return false;
        }

        $owner = $dot === false ? null : self::bare(substr($field, 0, $dot));
        $model = $query->getModel();
        $connection = $model->getConnection();
        // Model com o SecretColumns::guard() já não responde pela coluna dele.
        $own = $model::hasGlobalScope(SecretColumns::SCOPE) && ! in_array(SecretColumns::SCOPE, $query->removedScopes(), true)
            ? self::bare($model->getTable())
            : null;
        foreach (self::tablesOf($query) as [$table, $alias]) {
            if (self::bare($table) !== $own && ($owner === null || $owner === $alias || $owner === self::bare($table))
                && in_array($column, self::ofTable($table), true)
                && self::isFrameworkTable($connection, $table)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Filtro e ordem do pedido na consulta das preferências, e a ordem nas
     * outras tabelas daqui: não respondem pelo que não sai.
     *
     * @param list<string> $filtered campos filtrados pelo pedido
     */
    public static function narrow(Builder $query, array $filtered): void
    {
        $model = $query->getModel();
        $table = $model->getTable();
        $columns = self::ofTable($table);
        if ($columns === [] || ! self::isFrameworkTable($model->getConnection(), $table)) {
            return;
        }
        if ($columns === ['preference']) {
            foreach ($filtered as $field) {
                $field = self::bare(explode('->', $field)[0]);
                if ($field === 'preference') {
                    $query->whereNotIn($model->qualifyColumn('id'), SecretColumns::preferenceKeys());
                    break;
                }
            }
        }
        SecretColumns::rewriteOrder($query->getQuery(), $table);
    }

    /** Esquece o que foi lido do catálogo (teste, migration no mesmo processo). */
    public static function flush(): void
    {
        self::$byTable = self::$laravelTable = [];
    }

    // ── internos ──────────────────────────────────────────────────────────────

    /** @return list<string> */
    private static function ofTable(string $table): array
    {
        return self::$byTable[$table] ??= self::bare($table) === SecretColumns::PREFERENCE_TABLE
            ? ['preference']
            : SecretColumns::of($table);
    }

    /** @return list<array{0: string, 1: string}> [tabela, apelido] da consulta e das junções */
    private static function tablesOf(Builder $query): array
    {
        $out = [];
        $from = $query->getQuery()->from;
        foreach ([is_string($from) ? $from : $query->getModel()->getTable(), ...array_map(
            static fn ($join) => $join->table,
            (array) $query->getQuery()->joins,
        )] as $table) {
            if (is_string($table)) {
                $parts = preg_split('/\s+as\s+/i', trim($table)) ?: [$table];
                $out[] = [$parts[0], self::bare($parts[1] ?? $parts[0])];
            }
        }

        return $out;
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

    /** @return array<string, true> */
    private static function names(): array
    {
        return self::$names ??= array_fill_keys(array_merge(['preference'], ...array_values(SecretColumns::TABLES)), true);
    }

    /** @param array<int, true> $seen registros já percorridos (relação circular) */
    private static function walk(mixed $value, array &$seen): void
    {
        if ($value instanceof Model) {
            $id = spl_object_id($value);
            if (isset($seen[$id])) {
                return;
            }
            $seen[$id] = true;
            $columns = self::columnsOf($value);
            if ($columns !== [] && array_diff($columns, $value->getHidden()) !== []) {
                $value->makeHidden($columns);
            }
            foreach ($value->getRelations() as $related) {
                if ($related !== null) {
                    self::walk($related, $seen);
                }
            }

            return;
        }
        if ($value instanceof Paginator || $value instanceof CursorPaginator) {
            $value = $value->items();
        } elseif ($value instanceof Collection) {
            $value = $value->all();
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (is_object($item) || is_array($item)) {
                    self::walk($item, $seen);
                }
            }
        }
    }

    /**
     * Tira as colunas do array já montado, seguindo as relações carregadas.
     *
     * @param  array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private static function strip(mixed $value, array $data): array
    {
        if ($value instanceof Model) {
            foreach (self::columnsOf($value) as $column) {
                unset($data[$column]);
            }
            foreach ($value->getRelations() as $name => $related) {
                $key = $value::$snakeAttributes ? Str::snake((string) $name) : $name;
                if (is_object($related) && is_array($data[$key] ?? null)) {
                    $data[$key] = self::strip($related, $data[$key]);
                }
            }

            return $data;
        }
        if ($value instanceof Collection) {
            foreach ($value->all() as $key => $item) {
                if (is_object($item) && is_array($data[$key] ?? null)) {
                    $data[$key] = self::strip($item, $data[$key]);
                }
            }
        }

        return $data;
    }

    /** @param list<string> $parts */
    private static function reaches(mixed $target, array $parts): bool
    {
        while ($parts !== []) {
            $part = array_shift($parts);
            if ($part === '*') {
                foreach (is_iterable($target) ? $target : [] as $item) {
                    if (self::reaches($item, $parts)) {
                        return true;
                    }
                }

                return false;
            }
            if ($target instanceof Model && in_array(strtolower($part), self::columnsOf($target), true)) {
                return true;
            }
            if ($target === null || is_scalar($target)) {
                return false;
            }
            $target = data_get($target, $part);
        }

        return false;
    }

    private static function isFrameworkTable(Connection $connection, string $table): bool
    {
        $expected = self::LARAVEL_TABLES[self::bare($table)] ?? null;
        if ($expected === null) {
            return true;
        }

        $key = $connection->getName() . '|' . $connection->getDatabaseName() . '|' . $table;
        if (! isset(self::$laravelTable[$key])) {
            try {
                $columns = array_map('strtolower', $connection->getSchemaBuilder()->getColumnListing($table));
            } catch (\Throwable) {
                $columns = [];
            }
            // Catálogo ilegível: não dá para dizer que é do app.
            self::$laravelTable[$key] = $columns === [] || array_diff($expected, $columns) === [];
        }

        return self::$laravelTable[$key];
    }
}
