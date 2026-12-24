<?php

namespace Mad\Database;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Mad\Security\PermissionGate;
use Mad\Security\ProtectedData;

/**
 * RowOwner — um registro é o pai das linhas de uma tabela filha?
 *
 * A Lista de itens, o Detail Form, o Upload Múltiplo e a seleção gravados em
 * outra tabela leem as linhas pela chave estrangeira igual à chave primária do
 * registro que preencheu a tela. A tela de um cadastro pode ser preenchida com
 * um registro de outro: aqui se olha a quem as linhas pertencem.
 *
 * @internal usado pelo MadForm
 */
final class RowOwner
{
    /** Tabela de um registro que não veio de um Model. Ver keyed(). */
    public const ANY_TABLE = '?';

    /** @var array<string, mixed> o que os Models e o banco declaram não muda durante o processo */
    private static array $memo = [];

    /**
     * As linhas com a chave de `$record` podem ser lidas por ele? Sim, quando o
     * Model da linha não declara outro cadastro nessa chave estrangeira, ou
     * quando o cadastro declarado acha, pelo Model dele, o registro com a mesma
     * chave, ou não tem nenhum.
     */
    public static function opens(Model $record, Model $row, string $foreignKey): bool
    {
        foreach (self::elsewhere($record, $row, $foreignKey) as [$parent, $ownerKey]) {
            if (! self::finds($parent, $ownerKey, $record->getKey())) {
                return false;
            }
        }

        return true;
    }

    /**
     * O mesmo, para os anexos do Upload Múltiplo, que o Salvar não copia: os de
     * outro cadastro só aparecem quando ele tem a mesma chave do de `$record`
     * (Cliente e Pessoa) ou quando o Model de `$record` também os declara.
     */
    public static function opensFiles(Model $record, Model $row, string $foreignKey): bool
    {
        $others = self::elsewhere($record, $row, $foreignKey);
        if ($others === []) {
            return true;
        }
        if (self::hasMany($record, $row, $foreignKey)) {
            return self::finds($record, $record->getKeyName(), $record->getKey());
        }

        return self::sharesKey($record, array_column($others, 0)) && self::opens($record, $row, $foreignKey);
    }

    /**
     * O Model de `$model` acha o registro com esse valor, ou não há nenhum? O
     * registro na lixeira conta como achado. Sem sessão, valem só os escopos que
     * não dependem dela. Se o banco não responder, não.
     */
    private static function finds(Model $model, string $column, mixed $value): bool
    {
        return self::ask($model, static function () use ($model, $column, $value): bool {
            $has   = static fn ($query): bool => $query->where($model->qualifyColumn($column), '=', $value)->exists();
            $query = $model->newQuery()->withoutGlobalScope(SoftDeletingScope::class);
            if (! PermissionGate::isLogged()) {
                $query->withoutGlobalScopes(array_diff(array_keys($model->getGlobalScopes()), ['mad_tenant', 'mad_unit']));
            }

            return $has($query) || ! $has($model->newQueryWithoutScopes());
        }) === true;
    }

    /** `$record` é da tabela `$table`? A VIEW que lê uma tabela só conta como ela. */
    public static function isOf(Model $record, string $table): bool
    {
        $table = self::name($table);

        return self::name($record->getTable()) === $table || self::tableOf($record) === $table;
    }

    /** A tabela do registro: a que a VIEW lê, se for uma só. Null = VIEW que junta, agrupa ou troca a chave. */
    public static function tableOf(Model $record): ?string
    {
        $own   = self::name($record->getTable());
        $views = ProtectedData::viewDefinitions((string) ($record->getConnectionName() ?? config('database.default')));

        return isset($views[$own]) ? self::tableOfView($views[$own], $record->getKeyName()) : $own;
    }

    /**
     * O registro de que só se sabe a chave, para perguntar por ele: `$class` é o
     * Model dele e `$table`, a tabela ('' = o formulário não a guarda mais).
     */
    public static function keyed(string $class, string $table, int|string $key, Model $row): Model
    {
        $record = is_a($class, Model::class, true) ? new $class() : (new class extends Model {})
            ->setTable($table)->setConnection($row->getConnectionName());
        $record->setRawAttributes([$record->getKeyName() => $key], true);
        $record->exists = true;

        return $record;
    }

    /** O nome da tabela, sem o schema e sem as aspas do banco. */
    public static function name(string $table): string
    {
        $parts = explode('.', strtolower(self::bare($table)));

        return (string) end($parts);
    }

    /** Os testes trocam de banco no mesmo processo. */
    public static function flush(): void
    {
        self::$memo = [];
    }

    /**
     * Uma pergunta que o banco pode recusar, sem perder a transação aberta.
     * Null = recusou.
     */
    public static function ask(Model $model, \Closure $ask): mixed
    {
        try {
            $db = $model->getConnection();

            return $db->transactionLevel() > 0 ? $db->transaction($ask) : $ask();
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Relações ────────────────────────────────────────────────────────────

    private static function hasMany(Model $parent, Model $row, string $foreignKey): bool
    {
        foreach (self::relations($parent, HasOneOrMany::class, MorphOneOrMany::class) as $relation) {
            if ($relation->getForeignKeyName() === $foreignKey
                && $relation->getLocalKeyName() === $parent->getKeyName()
                && self::name($relation->getRelated()->getTable()) === self::name($row->getTable())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Os cadastros que a linha declara nessa chave estrangeira, com a coluna que
     * ela aponta. Nenhum, se um deles for o de `$record`.
     *
     * @return list<array{0: Model, 1: string}>
     */
    private static function elsewhere(Model $record, Model $row, string $foreignKey): array
    {
        $parents = self::memo('parents', [$row::class, $row->getTable(), $foreignKey], static function () use ($row, $foreignKey): array {
            $parents = [];
            foreach (self::relations($row, BelongsTo::class, MorphTo::class) as $relation) {
                if ($relation->getForeignKeyName() === $foreignKey) {
                    $parents[] = [$relation->getRelated(), $relation->getOwnerKeyName()];
                }
            }

            return $parents;
        });
        foreach ($parents as [$parent]) {
            if (self::isOf($record, $parent->getTable())) {
                return [];
            }
        }

        return $parents;
    }

    /**
     * @param  class-string<Relation> $type
     * @param  class-string<Relation> $except
     * @return \Generator<int, Relation>
     */
    private static function relations(Model $model, string $type, string $except): \Generator
    {
        $model = $model->newInstance();
        foreach ((new \ReflectionClass($model))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $return = $method->getReturnType();
            if ($method->isStatic() || $method->getNumberOfParameters() > 0
                || ! $return instanceof \ReflectionNamedType
                || ! is_a($return->getName(), $type, true)
                || is_a($return->getName(), $except, true)) {
                continue;
            }
            try {
                $relation = Relation::noConstraints(static fn () => $method->invoke($model));
            } catch (\Throwable) {
                continue;
            }
            if ($relation instanceof $type && ! $relation instanceof $except) {
                yield $relation;
            }
        }
    }

    // ── A mesma chave em dois cadastros ─────────────────────────────────────

    /**
     * A chave de `$record` é também a de um destes cadastros? A chave primária
     * inteira de um lado, de uma coluna só, é chave estrangeira para a do outro.
     *
     * @param list<Model> $others
     */
    private static function sharesKey(Model $record, array $others): bool
    {
        foreach ($others as $other) {
            $shared = self::memo('shared', [$record::class, $record->getTable(), $other::class, $other->getTable()],
                static fn (): bool => self::keyIsKeyOf($record, $other) || self::keyIsKeyOf($other, $record));
            if ($shared) {
                return true;
            }
        }

        return false;
    }

    private static function keyIsKeyOf(Model $child, Model $parent): bool
    {
        $key   = $child->getKeyName();
        $table = self::tableOf($child);
        if ($table === null || self::tableOf($parent) === null || self::ask($child, static fn (): bool => self::isWholeKey($child, $table, $key)) !== true) {
            return false;
        }
        foreach (self::relations($child, BelongsTo::class, MorphTo::class) as $relation) {
            if ($relation->getForeignKeyName() === $key && $relation->getOwnerKeyName() === $parent->getKeyName()
                && self::isOf($parent, $relation->getRelated()->getTable())) {
                return true;
            }
        }
        if (self::hasMany($parent, $child, $key)) {
            return true;
        }

        return self::ask($child, static function () use ($child, $table, $key, $parent): bool {
            foreach ($child->getConnection()->getSchemaBuilder()->getForeignKeys($table) as $foreign) {
                if ($foreign['columns'] === [$key] && $foreign['foreign_columns'] === [$parent->getKeyName()]
                    && self::isOf($parent, (string) $foreign['foreign_table'])) {
                    return true;
                }
            }

            return false;
        }) === true;
    }

    private static function isWholeKey(Model $model, string $table, string $key): bool
    {
        foreach ($model->getConnection()->getSchemaBuilder()->getIndexes($table) as $index) {
            if ($index['primary']) {
                return $index['columns'] === [$key];
            }
        }

        return false;
    }

    // ── VIEW ────────────────────────────────────────────────────────────────

    /** A tabela que a VIEW lê, se for uma só, sem agrupar e com a chave dela no lugar. */
    private static function tableOfView(string $sql, string $key): ?string
    {
        $source = '/\b(?:from|join)\s+([^\s,;)]+)(?:\s+(?:as\s+)?(?!where\b|group\b|order\b|join\b|left\b|inner\b|union\b|limit\b)[\w`"\[\]]+)?\s*(,?)/i';
        if ($sql === '' || preg_match('/\b(?:group\s+by|distinct|union|intersect|except|having)\b/i', $sql) === 1
            || preg_match_all($source, $sql, $found) < 1 || implode('', $found[2]) !== '') {
            return null;
        }
        $tables = array_unique(array_map(self::name(...), $found[1]));
        $name   = preg_quote($key, '/');
        preg_match_all('/([^\s,]+)\s+(?:as\s+)?[`"\[]?' . $name . '[`"\]]?\s*(?=,|\bfrom\b)/i', $sql, $named);
        foreach ($named[1] as $from) {
            if (! in_array(strtolower($from), ['select', 'all'], true) && self::name($from) !== strtolower($key)) {
                return null;
            }
        }

        return count($tables) === 1 ? reset($tables) : null;
    }

    private static function bare(string $name): string
    {
        return str_replace(['`', '"', '[', ']'], '', $name);
    }

    /** @param list<string> $parts */
    private static function memo(string $what, array $parts, \Closure $make): mixed
    {
        return self::$memo[$what . '|' . implode('|', $parts)] ??= $make();
    }
}
