<?php

namespace Mad\Database;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Mad\Grid\GridRenderHelpers;

/**
 * Caminho de relação escrito como o editor o grava: `{cliente->nome}`,
 * `pessoa->pais->nome`. Os segmentos antes do último são relações do Model;
 * o último é a coluna da tabela onde o caminho chega.
 *
 * Mora aqui porque dois lugares filtram por ele: o filtro da coluna da grade
 * ({@see \Mad\Grid\MadDataGrid::_applyColWhere()}) e o filtro automático da
 * barra de filtros, quando o nome do campo é uma coluna de tabela ligada
 * ({@see \Mad\Filters\MadFiltersTrait}, fórum #566). Mesma leitura do caminho,
 * mesma ponte snake↔camel do nome da relação, mesmo teto de saltos e a mesma
 * regra de conexão: whereHas só atravessa relação no mesmo banco.
 */
final class RelationPath
{
    /**
     * Teto de saltos de relação (`{a->b->c->d->e->col}` = 5). Gêmeo de
     * `MadDataGrid::CHAIN_FILTER_MAX_HOPS`, `MadGridCompiler::normalizeCustomFilterField`
     * e, no MadBuilder, `ATTRIBUTE_CHAIN_MAX_HOPS`.
     */
    public const MAX_HOPS = 5;

    /** Separador do nome de prop que representa um caminho (`pessoa__celular`). */
    public const PROP_SEPARATOR = '__';

    private const IDENT = '[A-Za-z_][A-Za-z0-9_]*';

    /**
     * Caminho de N níveis: '{a->b}' | 'a->b->c' → ['a','b','c']. null quando o
     * valor não é caminho (nome simples, máscara, expressão, segmento que não
     * é identificador).
     *
     * @return list<string>|null
     */
    public static function parts(string $field): ?array
    {
        $f = trim($field);
        if (strlen($f) > 2 && $f[0] === '{' && substr($f, -1) === '}') {
            $f = substr($f, 1, -1);
        }
        if (preg_match('/^' . self::IDENT . '(?:->' . self::IDENT . ')+$/', $f)) {
            return explode('->', $f);
        }

        return null;
    }

    /**
     * Nome de prop PHP para um caminho: `pessoa->pais->nome` → `pessoa__pais__nome`.
     * O mesmo nome sai do Studio e do backend do MadBuilder ao gravar o PHP da
     * tela; os três lados precisam concordar.
     *
     * @param list<string> $parts
     */
    public static function propName(array $parts): string
    {
        return implode(self::PROP_SEPARATOR, $parts);
    }

    /**
     * Nome REAL do método de relação para o segmento `$rel`: o próprio nome
     * quando o model o declara, senão a variante camel/snake que for relação
     * Eloquent (`categoria_produto` → `categoriaProduto()`). null = nenhum.
     */
    public static function relationMethod(object $model, string $rel): ?string
    {
        if ($rel === '') return null;
        if (method_exists($model, $rel)) return $rel;
        $resolved = GridRenderHelpers::relationOn(get_class($model), $rel);

        return $resolved[0] ?? null;
    }

    /**
     * Caminho `a.b.c` (nomes REAIS de método) para whereHas aninhado.
     *
     * Todo salto precisa ser relação Eloquent declarada E viver na MESMA
     * conexão do model de partida: whereHas vira subconsulta no mesmo SQL e
     * não atravessa banco. null = caminho que não se sabe percorrer.
     *
     * @param list<string> $rels segmentos de relação (sem a coluna final)
     */
    public static function sameConnectionPath(Model $model, array $rels): ?string
    {
        return self::walk($model, $rels)['path'] ?? null;
    }

    /**
     * O model onde o caminho chega (para ler o tipo da coluna final), ou null
     * quando um salto não é relação ou cruza de banco.
     *
     * @param list<string> $rels
     */
    public static function target(Model $model, array $rels): ?Model
    {
        return self::walk($model, $rels)['target'] ?? null;
    }

    /**
     * Um salto belongsTo para um model em OUTRA conexão: ['related', 'fk',
     * 'ownerKey']. null quando o segmento não é belongsTo ou fica no mesmo banco.
     *
     * @return array{related: Model, fk: string, ownerKey: string}|null
     */
    public static function crossConnectionHop(Model $model, string $rel): ?array
    {
        try {
            $name = self::relationMethod($model, $rel);
            if ($name === null) return null;
            $relation = $model->$name();
            if (! $relation instanceof BelongsTo) return null;
            $related = $relation->getRelated();
            if ($related->getConnectionName() === $model->getConnectionName()) return null;

            return [
                'related'  => $related,
                'fk'       => $relation->getForeignKeyName(),
                'ownerKey' => $relation->getOwnerKeyName(),
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return array{path: string, target: Model}|null */
    private static function walk(Model $model, array $rels): ?array
    {
        if ($rels === []) return null;

        $conn   = $model->getConnectionName();
        $cursor = $model;
        $names  = [];
        try {
            foreach ($rels as $seg) {
                $name = self::relationMethod($cursor, (string) $seg);
                if ($name === null) return null;
                $relation = $cursor->$name();
                if (! $relation instanceof Relation) return null;
                $related = $relation->getRelated();
                if ($related->getConnectionName() !== $conn) return null;
                $names[] = $name;
                $cursor  = $related;
            }
        } catch (\Throwable $e) {
            return null;
        }

        return ['path' => implode('.', $names), 'target' => $cursor];
    }
}
