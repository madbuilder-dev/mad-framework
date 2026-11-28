<?php

namespace Mad\Rest;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Mad\Form\MadUniqueViolation;
use Mad\Form\MadValidator;
use Mad\Ui\MadDbErrorMessage;

/**
 * Recusa do banco num POST/PUT da API REST → 422 com o campo (fórum #451).
 *
 * O `store`/`update` do {@see ApiResourceController} valida pelas `rules()` do
 * Model; o que só o BANCO confere (NOT NULL, UNIQUE, chave estrangeira, CHECK,
 * tipo e tamanho da coluna) chegava ao cliente da API como 500 "Server Error",
 * sem dizer o que corrigir. Aqui as recusas de dados — SQLSTATE 23xxx
 * (integridade) e 22xxx (dado inválido), e as equivalentes do SQLite e do
 * MySQL que saem com outro código — viram a mesma resposta de um erro de
 * validação: `{"message": …, "errors": {"campo": [ … ]}}`, com a frase da
 * regra que o Model poderia ter declarado ("O campo codigo já está sendo
 * utilizado.", "O campo cliente id selecionado é inválido.").
 *
 * O CAMPO vem do que o banco diz (coluna na mensagem) e, quando ele não diz,
 * do que se descobre depois do rollback: o valor recusado entre aspas casado
 * com o corpo (tipo inválido no PostgreSQL), as colunas da constraint CHECK, a
 * chave estrangeira cujo valor não existe na tabela ligada (SQLite). Sem campo
 * identificado, o erro vai na chave `body` (ou na da linha do detalhe).
 *
 * Nenhuma frase traz SQL, valor de outro registro, nome de tabela, de
 * constraint ou de conexão. Recusa que não é de dados (tabela que não existe,
 * banco fora do ar…) devolve `null`: quem chama relança a original (500).
 */
final class ApiDbRefusal
{
    /** Chave do erro quando o campo não foi identificado (fora de detalhe). */
    public const BODY_KEY = 'body';

    /**
     * @param array<string,mixed> $data   corpo da linha que estava sendo gravada
     * @param string              $prefix `itens.0.` numa linha de detalhe
     */
    public static function from(QueryException $e, Model $model, array $data, string $prefix = ''): ?ValidationException
    {
        $state = self::sqlState($e);
        $found = MadDbErrorMessage::classify($e);
        $kind  = $found['kind'] ?? null;

        $dataKinds = [
            MadDbErrorMessage::UNIQUE, MadDbErrorMessage::REQUIRED, MadDbErrorMessage::MISSING_REF,
            MadDbErrorMessage::IN_USE, MadDbErrorMessage::TOO_LONG, MadDbErrorMessage::INVALID,
        ];
        $family = in_array(substr($state, 0, 2), ['22', '23'], true);
        if (!$family && !in_array($kind, $dataKinds, true)) {
            return null;
        }

        $message = self::driverMessage($e);
        $lower   = strtolower($message);
        $columns = (array) ($found['columns'] ?? []);

        // A mensagem do PostgreSQL diz a tabela: recusa em OUTRA tabela (um
        // hook que grava log, um gatilho) não é de um campo deste corpo.
        $sameTable = self::sameTable($message, $model);

        [$field, $text] = match (true) {
            $state === '23514' || str_contains($lower, 'check constraint') => self::check($e, $model, $data, $message),
            $kind === MadDbErrorMessage::REQUIRED    => self::required($e, $model, $data, $columns),
            $kind === MadDbErrorMessage::UNIQUE      => self::unique($e, $model, $data, $columns),
            $kind === MadDbErrorMessage::MISSING_REF => self::missingRef($e, $model, $data, $message),
            $kind === MadDbErrorMessage::IN_USE      => self::inUse($e, $model, $data, $message),
            $kind === MadDbErrorMessage::TOO_LONG    => self::tooLong($e, $model, $data, $columns, $message),
            $kind === MadDbErrorMessage::INVALID,
            str_contains($lower, 'cannot store')     => self::invalid($e, $model, $data, $columns, $message, $state),
            default                                  => [null, null],
        };

        if (!$sameTable) {
            $field = null;
        }
        if ($field === null || $text === null) {
            $text ??= MadDbErrorMessage::for($e) ?? self::text(
                'db_rejected',
                [],
                'O banco de dados recusou um dos valores enviados. Confira os campos e tente de novo.'
            );
            $key = $prefix === '' ? self::BODY_KEY : rtrim($prefix, '.');
        } else {
            $key = $prefix . $field;
        }

        return ValidationException::withMessages([$key => $text]);
    }

    // ── Famílias ──────────────────────────────────────────────────────────────

    /** @return array{0: ?string, 1: ?string} */
    private static function required(QueryException $e, Model $model, array $data, array $columns): array
    {
        $field = self::pick($columns, $data, $model);

        return $field === null ? [null, null] : [$field, self::rule('required', $field)];
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function unique(QueryException $e, Model $model, array $data, array $columns): array
    {
        if ($columns === [] && $e instanceof UniqueConstraintViolationException) {
            $columns = MadUniqueViolation::columns($e, $model);
        }
        $field = self::pick($columns, $data, $model);

        return $field === null ? [null, null] : [$field, self::rule('unique', $field)];
    }

    /**
     * Chave estrangeira para um registro que não existe. PostgreSQL e MySQL
     * dizem a coluna; o SQLite só diz "FOREIGN KEY constraint failed": aí cada
     * chave estrangeira da tabela é conferida com o valor do corpo.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function missingRef(QueryException $e, Model $model, array $data, string $message): array
    {
        $columns = self::fkColumnsFrom($message);
        if ($columns === []) {
            $columns = self::missingForeignKey($model, $data);
        }
        $field = self::pick($columns, $data, $model);

        return $field === null ? [null, null] : [$field, self::rule('exists', $field)];
    }

    /**
     * A chave do registro mudou e outro cadastro ainda aponta para a antiga.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function inUse(QueryException $e, Model $model, array $data, string $message): array
    {
        $field = self::pick(self::fkColumnsFrom($message), $data, $model);

        return $field === null ? [null, null] : [$field, self::text(
            'db_in_use',
            ['attribute' => self::displayable($field)],
            'O campo :attribute não pode mudar: outro cadastro usa este registro.'
        )];
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function tooLong(QueryException $e, Model $model, array $data, array $columns, string $message): array
    {
        // PostgreSQL: "value too long for type character varying(10)".
        $max = preg_match('/\((\d+)\)/', $message, $m) ? (int) $m[1] : null;
        if ($columns === [] && $max !== null) {
            foreach ($data as $key => $value) {
                if (is_string($key) && is_string($value) && mb_strlen($value) > $max) {
                    $columns[] = $key;
                }
            }
            if (count($columns) > 1) {
                $columns = self::withLength($model, $columns, $max) ?: $columns;
            }
        }
        $field = self::pick($columns, $data, $model);
        if ($field === null) {
            return [null, null];
        }

        return [$field, $max !== null
            ? self::rule('max.string', $field, ['max' => (string) $max])
            : self::text('db_too_long', ['attribute' => self::displayable($field)], 'O campo :attribute tem mais texto do que o permitido.')];
    }

    /**
     * Valor que a coluna não aceita pelo tipo (22xxx; no SQLite, tabela STRICT
     * ou chave inteira). A frase é a da regra de validação do tipo.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function invalid(QueryException $e, Model $model, array $data, array $columns, string $message, string $state): array
    {
        $type = '';
        // SQLite STRICT: "cannot store TEXT value in INTEGER column pedido.quantidade".
        if (preg_match('/cannot store \w+ value in (\w+) column (?:[\w$]+\.)?([\w$]+)/i', $message, $m)) {
            $type    = strtolower($m[1]);
            $columns = [$m[2]];
        } elseif (preg_match('/for type ([a-z][a-z ]*?)(?:\(|:|$|\s*$)/i', $message, $m)
            || preg_match('/Incorrect (\w+) value/i', $message, $m)) {
            $type = strtolower(trim($m[1]));
        }

        // PostgreSQL não diz a coluna, diz o valor: `… integer: "abc"`.
        if ($columns === [] && preg_match('/"((?:[^"\\\\]|\\\\.)*)"/', $message, $m)) {
            $columns = self::keysWithValue($data, $m[1]);
        }
        // SQLite "datatype mismatch": texto na chave inteira (rowid).
        if ($columns === [] && str_contains(strtolower($message), 'datatype mismatch')) {
            $pk = $model->getKeyName();
            if (array_key_exists($pk, $data) && !is_int($data[$pk]) && !ctype_digit((string) $data[$pk])) {
                $columns = [$pk];
            }
        }

        $field = self::pick($columns, $data, $model);
        if ($field === null) {
            return [null, null];
        }

        $lower = strtolower($message);
        if ($state === '22003' || str_contains($lower, 'out of range') && !str_contains($lower, 'date/time')) {
            return [$field, self::text(
                'db_out_of_range',
                ['attribute' => self::displayable($field)],
                'O campo :attribute recebeu um número fora do limite permitido.'
            )];
        }

        $rule = match (true) {
            in_array($state, ['22007', '22008'], true),
            (bool) preg_match('/^(date|time|timestamp|datetime)/', $type) => 'date',
            (bool) preg_match('/^(integer|int|bigint|smallint|tinyint)$/', $type)  => 'integer',
            (bool) preg_match('/^(numeric|decimal|real|double|double precision|float|money)$/', $type) => 'numeric',
            $type === 'boolean'                                                     => 'boolean',
            $type === 'uuid'                                                        => 'uuid',
            $type === 'json' || $type === 'jsonb'                                   => 'json',
            str_contains($lower, 'enum')                                            => 'in',
            default                                                                 => null,
        };

        return [$field, $rule !== null
            ? self::rule($rule, $field)
            : self::text('db_invalid', ['attribute' => self::displayable($field)], 'O campo :attribute recebeu um valor que não serve para o tipo da coluna.')];
    }

    /**
     * CHECK: o banco diz só o nome da constraint (PostgreSQL, MySQL) ou a
     * expressão (SQLite). As colunas vêm da definição, lida depois do rollback.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function check(QueryException $e, Model $model, array $data, string $message): array
    {
        $field = self::pick(self::checkColumns($model, $message), $data, $model);

        return $field === null ? [null, null] : [$field, self::text(
            'db_check',
            ['attribute' => self::displayable($field)],
            'O campo :attribute recebeu um valor que não é permitido.'
        )];
    }

    // ── Descobrir o campo ─────────────────────────────────────────────────────

    /**
     * O primeiro candidato que veio no corpo; senão o primeiro que é coluna
     * do Model. Nada disso → null (sem campo).
     *
     * @param list<string> $candidates
     */
    private static function pick(array $candidates, array $data, Model $model): ?string
    {
        $candidates = array_values(array_filter(array_map('strval', $candidates), static fn ($c) => $c !== ''));
        foreach ($candidates as $c) {
            if (array_key_exists($c, $data)) {
                return $c;
            }
        }
        foreach ($candidates as $c) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_$]*$/', $c)) {
                return $c;
            }
        }

        return null;
    }

    /** `Key (cliente_id)=(999)` (PostgreSQL) · ``FOREIGN KEY (`cliente_id`)`` (MySQL). */
    private static function fkColumnsFrom(string $message): array
    {
        foreach (['/Key \(([^)]+)\)=\(/i', '/FOREIGN KEY \(([^)]+)\) REFERENCES/i'] as $pattern) {
            if (preg_match($pattern, $message, $m)) {
                return array_values(array_filter(array_map(
                    static fn ($c) => trim($c, " \t\"`'[]"),
                    explode(',', $m[1])
                )));
            }
        }

        return [];
    }

    /**
     * Chaves estrangeiras da tabela cujo valor (do corpo, ou do registro) não
     * existe na tabela ligada. Roda depois do rollback.
     *
     * @return list<string>
     */
    private static function missingForeignKey(Model $model, array $data): array
    {
        try {
            $connection = $model->getConnection();
            $out = [];
            foreach ($connection->getSchemaBuilder()->getForeignKeys($model->getTable()) as $fk) {
                $local   = array_values((array) ($fk['columns'] ?? []));
                $foreign = array_values((array) ($fk['foreign_columns'] ?? []));
                if (count($local) !== 1 || count($foreign) !== 1) {
                    continue;
                }
                $value = array_key_exists($local[0], $data) ? $data[$local[0]] : $model->getAttribute($local[0]);
                if ($value === null || $value === '' || !is_scalar($value)) {
                    continue;
                }
                $table = (string) ($fk['foreign_table'] ?? '');
                if ($table === '') {
                    continue;
                }
                $exists = $connection->table($table)->where($foreign[0], $value)->exists();
                if (!$exists) {
                    $out[] = $local[0];
                }
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Colunas citadas pela constraint CHECK recusada.
     *
     * @return list<string>
     */
    private static function checkColumns(Model $model, string $message): array
    {
        try {
            $connection = $model->getConnection();
            $driver     = $connection->getDriverName();
            $table      = $model->getTable();

            if ($driver === 'pgsql' && preg_match('/check constraint "([^"]+)"/i', $message, $m)) {
                $relation = preg_match('/relation "([^"]+)"/i', $message, $r) ? $r[1] : $table;
                $rows = $connection->select(
                    'select a.attname as col from pg_constraint c'
                    . ' join pg_attribute a on a.attrelid = c.conrelid and a.attnum = any(c.conkey)'
                    . " where c.contype = 'c' and c.conname = ? and c.conrelid = to_regclass(?)",
                    [$m[1], $relation]
                );

                return array_values(array_map(static fn ($row) => (string) $row->col, $rows));
            }

            $expression = null;
            if ($driver === 'sqlite' && preg_match('/CHECK constraint failed: (.+)$/im', $message, $m)) {
                $failed = trim($m[1]);
                // Constraint com nome: a expressão está no CREATE TABLE.
                if (preg_match('/^[A-Za-z_][A-Za-z0-9_$]*$/', $failed)) {
                    $sql = (string) ($connection->selectOne(
                        "select sql from sqlite_master where type = 'table' and name = ?",
                        [$connection->getTablePrefix() . $table]
                    )->sql ?? '');
                    $expression = self::checkBody($sql, $failed) ?? $failed;
                } else {
                    $expression = $failed;
                }
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)
                && preg_match("/Check constraint '([^']+)'/i", $message, $m)) {
                $expression = (string) ($connection->selectOne(
                    'select CHECK_CLAUSE as clause from information_schema.CHECK_CONSTRAINTS'
                    . ' where CONSTRAINT_SCHEMA = database() and CONSTRAINT_NAME = ?',
                    [$m[1]]
                )->clause ?? '');
            }
            if ($expression === null || $expression === '') {
                return [];
            }

            $tableColumns = array_map('strtolower', $connection->getSchemaBuilder()->getColumnListing($table));
            preg_match_all('/[A-Za-z_][A-Za-z0-9_$]*/', $expression, $ids);
            $out = [];
            foreach ($ids[0] as $id) {
                if (in_array(strtolower($id), $tableColumns, true) && !in_array($id, $out, true)) {
                    $out[] = $id;
                }
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** Expressão da `CONSTRAINT <nome> CHECK (…)` dentro do CREATE TABLE. */
    private static function checkBody(string $sql, string $name): ?string
    {
        if (!preg_match('/constraint\s+["`\[]?' . preg_quote($name, '/') . '["`\]]?\s+check\s*\(/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $start = $m[0][1] + strlen($m[0][0]);
        $depth = 1;
        for ($i = $start, $n = strlen($sql); $i < $n; $i++) {
            if ($sql[$i] === '(') {
                $depth++;
            } elseif ($sql[$i] === ')' && --$depth === 0) {
                return substr($sql, $start, $i - $start);
            }
        }

        return null;
    }

    /**
     * Chaves do corpo com este valor (o PostgreSQL devolve o valor recusado).
     *
     * @return list<string>
     */
    private static function keysWithValue(array $data, string $value): array
    {
        $out = [];
        foreach ($data as $key => $v) {
            if (is_string($key) && is_scalar($v) && !is_bool($v) && (string) $v === $value) {
                $out[] = $key;
            }
        }

        return $out;
    }

    /**
     * Das candidatas, as colunas de texto com este tamanho máximo.
     *
     * @param  list<string> $candidates
     * @return list<string>
     */
    private static function withLength(Model $model, array $candidates, int $max): array
    {
        try {
            $out = [];
            foreach ($model->getConnection()->getSchemaBuilder()->getColumns($model->getTable()) as $column) {
                $name = (string) ($column['name'] ?? '');
                if (in_array($name, $candidates, true) && str_contains((string) ($column['type'] ?? ''), '(' . $max . ')')) {
                    $out[] = $name;
                }
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** A recusa é da tabela deste Model (quando a mensagem diz a tabela). */
    private static function sameTable(string $message, Model $model): bool
    {
        if (!preg_match('/(?:of relation|on table|for relation) "([^"]+)"/i', $message, $m)) {
            return true;
        }
        $table = $model->getConnection()->getTablePrefix() . $model->getTable();
        $short = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;

        return strcasecmp($m[1], $short) === 0 || strcasecmp($m[1], $table) === 0;
    }

    // ── Texto ─────────────────────────────────────────────────────────────────

    /**
     * Frase da regra de validação do Laravel para o campo, igual à que o
     * `rules()` do Model daria (`lang/<idioma>/validation.php`; sem a linha,
     * a do MadValidator).
     *
     * @param array<string,string> $replace
     */
    private static function rule(string $rule, string $field, array $replace = []): string
    {
        $attribute = self::displayable($field);
        $key       = 'validation.' . $rule;
        $line      = null;
        try {
            $found = __($key, ['attribute' => $attribute] + $replace);
            if (is_string($found) && $found !== '' && $found !== $key) {
                $line = $found;
            }
        } catch (\Throwable) {
        }
        if ($line === null) {
            $line = MadValidator::ruleMessage($rule, $attribute);
            foreach ($replace as $name => $value) {
                $line = str_replace(':' . $name, $value, $line);
            }
        }

        return $line;
    }

    /** O nome do campo como o validador do Laravel o escreve na frase. */
    private static function displayable(string $field): string
    {
        try {
            return (string) validator([], [])->getDisplayableAttribute($field);
        } catch (\Throwable) {
            return str_replace('_', ' ', $field);
        }
    }

    /**
     * Mensagem do `lang/<idioma>/rest.php`; app que só atualizou o vendor não
     * tem a chave nova — aí vale o texto em português daqui.
     *
     * @param array<string,string> $replace
     */
    private static function text(string $key, array $replace, string $fallback): string
    {
        try {
            if (trans()->has('rest.' . $key)) {
                return (string) __('rest.' . $key, $replace);
            }
        } catch (\Throwable) {
        }
        foreach ($replace as $name => $value) {
            $fallback = str_replace(':' . $name, $value, $fallback);
        }

        return $fallback;
    }

    // ── Exceção ───────────────────────────────────────────────────────────────

    private static function sqlState(QueryException $e): string
    {
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            $info = $x instanceof \PDOException ? ($x->errorInfo ?? null) : null;
            if (is_array($info) && isset($info[0]) && is_string($info[0]) && strlen($info[0]) === 5) {
                return strtoupper($info[0]);
            }
        }
        $code = (string) $e->getCode();

        return strlen($code) === 5 ? strtoupper($code) : '';
    }

    /** Mensagem do driver (sem o SQL que o QueryException acrescenta). */
    private static function driverMessage(QueryException $e): string
    {
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            $info = $x instanceof \PDOException ? ($x->errorInfo ?? null) : null;
            if (is_array($info) && isset($info[2]) && is_string($info[2]) && $info[2] !== '') {
                return $info[2];
            }
        }

        return (string) ($e->getPrevious()?->getMessage() ?? $e->getMessage());
    }
}
