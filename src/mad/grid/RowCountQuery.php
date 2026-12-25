<?php

namespace Mad\Grid;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;

/**
 * As consultas da tela de dentro, uma por linha da listagem, viram UMA contagem
 * (linha expansível, fórum #659).
 *
 * Só junta quando as consultas são a mesma e a única diferença é o valor de uma
 * comparação `coluna = valor` no nível de cima do WHERE. Fora disso a linha fica
 * sem número: nunca um número que pode não bater com a tela.
 *
 * @internal
 */
final class RowCountQuery
{
    /**
     * @param array<array-key, Builder|null> $queries consulta de cada linha; null = linha sem número
     * @return array<array-key, int|null>
     */
    public static function count(array $queries): array
    {
        $out    = array_fill_keys(array_keys($queries), null);
        $groups = [];
        foreach ($queries as $row => $query) {
            if ($query === null || !self::isCountable($query)) {
                continue;
            }
            $groups[self::shape($query)][$row] = $query;
        }
        if ($groups === []) {
            return $out;
        }
        // A linha cuja consulta tem outro formato (o vínculo vazio, outra
        // conexão) fica sem número; as da maioria contam juntas.
        usort($groups, static fn (array $a, array $b): int => count($b) <=> count($a));

        return array_replace($out, self::countGroup($groups[0]));
    }

    /** @param non-empty-array<array-key, Builder> $queries */
    private static function countGroup(array $queries): array
    {
        $first    = $queries[array_key_first($queries)];
        $bindings = array_map(static fn (Builder $q): array => $q->getRawBindings(), $queries);

        $varying = [];
        $base    = $bindings[array_key_first($bindings)];
        foreach ($bindings as $sent) {
            if (array_map(count(...), $sent) !== array_map(count(...), $base)) {
                throw new RowCountRefused('a consulta muda fora do filtro');
            }
            foreach ($sent as $group => $values) {
                foreach ($values as $i => $value) {
                    if ($value === $base[$group][$i]) {
                        continue;
                    }
                    if (!self::isPlain($value) || !self::isPlain($base[$group][$i])) {
                        // Data, objeto: só vale se for o mesmo valor.
                        if (is_object($value) && $value == $base[$group][$i]) {
                            continue;
                        }
                        throw new RowCountRefused('o valor do vínculo não é simples');
                    }
                    if ($group !== 'where') {
                        throw new RowCountRefused('a consulta muda fora do filtro');
                    }
                    $varying[$i] = true;
                }
            }
        }

        if ($varying === []) {
            $total = self::run(static fn () => (clone $first)->count(), $first);

            return array_fill_keys(array_keys($queries), (int) $total);
        }

        [$column, $wheres] = self::link($first, array_keys($varying));

        $values = [];
        foreach ($bindings as $row => $sent) {
            $mine = array_unique(array_map(static fn (int $i): string => (string) $sent['where'][$i], array_keys($varying)));
            if (count($mine) !== 1) {
                throw new RowCountRefused('o vínculo tem mais de um valor');
            }
            $values[$row] = $sent['where'][array_key_first($varying)];
        }

        $merged           = clone $first;
        $merged->wheres   = array_values(array_diff_key($merged->wheres, array_flip($wheres)));
        $merged->bindings['where']  = array_values(array_diff_key($merged->bindings['where'], $varying));
        $merged->bindings['select'] = [];
        $merged->columns  = [$column . ' as mad_row_link'];
        $merged->selectRaw('count(*) as mad_row_total')
            ->whereIn($column, array_values(array_unique($values, SORT_STRING)))
            ->groupBy($column);

        $found = [];
        foreach (self::run(static fn () => $merged->get(), $merged) as $line) {
            $link = $line->mad_row_link;
            $found[is_scalar($link) ? (string) $link : ''] = (int) $line->mad_row_total;
        }

        return self::assign($values, $found);
    }

    /**
     * O total de cada linha. Zero só quando dá para afirmar: se o banco devolveu
     * um valor que ninguém pediu do mesmo jeito (`ABC` para `abc`, `1.00` para
     * `1`), ou se dois valores pedidos podem ser o mesmo para ele, a linha sem
     * resultado fica sem número.
     *
     * @param array<array-key, int|string> $values
     * @param array<array-key, int>        $found
     * @return array<array-key, int|null>
     */
    private static function assign(array $values, array $found): array
    {
        $asked = array_unique(array_map('strval', $values));
        $sure  = array_diff(array_map('strval', array_keys($found)), $asked) === []
            && count(array_unique(array_map(self::fold(...), $asked))) === count($asked);

        return array_map(static fn (int|string $v): ?int => $found[(string) $v] ?? ($sure ? 0 : null), $values);
    }

    /** O valor como um banco que ignora caixa, acento e espaço no fim o veria. */
    private static function fold(string $value): string
    {
        $value = rtrim($value);

        return is_numeric($value) ? 'n' . (float) $value : 't' . mb_strtolower(\Illuminate\Support\Str::ascii($value));
    }

    /**
     * A comparação que liga a linha à tela de dentro: a coluna e as posições
     * dela no WHERE. O mesmo vínculo pode aparecer mais de uma vez (o filtro
     * automático e o `onSearch()` da tela), desde que na mesma coluna.
     *
     * @param list<int> $positions posições dos valores que mudam entre as linhas
     * @return array{0: string, 1: list<int>}
     */
    private static function link(Builder $query, array $positions): array
    {
        foreach ($query->wheres as $where) {
            if (!in_array(strtolower((string) ($where['boolean'] ?? 'and')), ['and', 'and not'], true)) {
                throw new RowCountRefused('o filtro tem OU no nível de cima');
            }
        }

        $table  = is_string($query->from) ? preg_split('/\s+as\s+/i', $query->from) : [];
        $prefix = is_array($table) && $table !== [] ? end($table) . '.' : '';
        $at     = self::placeholders($query);
        $column = null;
        $wheres = [];
        foreach ($positions as $position) {
            $index = $at[$position];
            $where = $query->wheres[$index];
            if (($where['type'] ?? '') !== 'Basic' || ($where['operator'] ?? '') !== '='
                || strtolower((string) $where['boolean']) !== 'and'
                || !is_string($where['column'] ?? null) || !preg_match('/^\w+(\.\w+){0,2}$/', $where['column'])
                || ($where['value'] ?? null) instanceof Expression) {
                throw new RowCountRefused('o vínculo não é uma comparação simples');
            }
            $bare = $prefix !== '' && str_starts_with($where['column'], $prefix)
                ? substr($where['column'], strlen($prefix))
                : $where['column'];
            if ($column !== null && $column[0] !== $bare) {
                throw new RowCountRefused('mais de uma coluna muda entre as linhas');
            }
            $column ??= [$bare, $where['column']];
            $wheres[] = $index;
        }

        return [$column[1], $wheres];
    }

    /**
     * De qual condição do WHERE é cada valor: conta os `?` que cada uma escreve.
     *
     * @return list<int> posição do valor => índice da condição
     */
    private static function placeholders(Builder $query): array
    {
        $at = [];
        foreach ($query->wheres as $index => $where) {
            $one         = clone $query;
            $one->wheres = [$where];
            $sql         = $query->getGrammar()->compileWheres($one);
            $sql         = (string) preg_replace('/\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|`(?:[^`]|``)*`|\?\?/', '', $sql);
            array_push($at, ...array_fill(0, substr_count($sql, '?'), $index));
        }
        if (count($at) !== count($query->bindings['where'])) {
            throw new RowCountRefused('o filtro não pôde ser lido');
        }

        return $at;
    }

    /** Agrupada, com DISTINCT, união ou limite: o total da tela não é a soma por vínculo. */
    private static function isCountable(Builder $q): bool
    {
        return empty($q->groups) && empty($q->havings) && !$q->distinct && empty($q->unions)
            && $q->limit === null && $q->offset === null && $q->lock === null && $q->aggregate === null
            && empty($q->groupLimit);
    }

    private static function shape(Builder $query): string
    {
        $conn = $query->getConnection();

        return spl_object_id($conn) . '|' . $conn->getName() . '|' . $conn->getDatabaseName() . '|' . $query->toSql();
    }

    private static function isPlain(mixed $value): bool
    {
        return is_int($value) || is_string($value);
    }

    /** Executa na conexão da própria consulta, e só se ela for leitura e a conexão ainda for a do app. */
    private static function run(\Closure $fn, Builder $query): mixed
    {
        $conn = $query->getConnection();
        if ((\Illuminate\Support\Facades\DB::getConnections()[$conn->getName()] ?? null) !== $conn) {
            throw new RowCountRefused('a tela trocou de conexão');
        }
        if (!RowCountGuard::isReadOnly($query->toSql())) {
            throw new RowCountRefused('a consulta usa função não reconhecida');
        }
        try {
            // Dentro de uma transação do app, um erro aqui não pode derrubá-la
            // (no PostgreSQL o resto dela falharia): ponto de retorno próprio.
            return $conn->transactionLevel() > 0 ? $conn->transaction($fn) : $fn();
        } catch (\Illuminate\Database\QueryException) {
            // Sem a mensagem do banco: ela traz o SQL com os valores.
            throw new RowCountRefused('o banco recusou a contagem');
        }
    }
}
