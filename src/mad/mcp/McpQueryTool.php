<?php

namespace Mad\Mcp;

use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * McpQueryTool
 *
 * Tool de query salva (Contrato 3.2). A estrutura (colunas/filtros/order/limit)
 * e FIXA no manifest; os `params` viram args dinamicos, sempre com bind
 * parametrizado (nunca concatenado). Somente leitura.
 *
 * spec.query = {
 *   columns[], order, limit,
 *   filters[[col, op, val]]   val fixo, ou {"param": "nome"} = valor do arg
 *                             `nome` (declarado em spec.params; opcional
 *                             ausente => o filtro sai),
 *   aggregate {fn, column?}   count | sum | avg | min | max => devolve so o
 *                             numero, sem linhas (forum #553)
 * }
 * spec.params = ["cliente_id?", ...]  ('?' = opcional). Param que nenhum
 * filtro referencia segue o contrato antigo: igualdade na coluna de mesmo nome.
 *
 * Filtro, param de igualdade e coluna agregada so em coluna EXPOSTA da
 * entidade (outra coluna = erro, nunca oraculo); operador pela lista fechada
 * do gateway; escopo de dono/unidade/empresa pelo gateway() de sempre.
 */
final class McpQueryTool extends McpManifestTool
{
    /** Agregacoes aceitas: count usa o count() do gateway; as outras, aggregate(). */
    private const AGGREGATES = ['count', 'sum', 'avg', 'min', 'max'];

    /** Tipo (manifest `type`) de coluna numerica, a unica que soma/media/min/max aceitam. */
    private const NUMERIC_TYPE = '/^(int|integer|bigint|smallint|tinyint|mediumint|int2|int4|int8|serial|bigserial|smallserial|double|float|float4|float8|real|decimal|numeric|money)\b/i';

    public function annotations(): array
    {
        return ['readOnlyHint' => true];
    }

    /** @return array<int,string> */
    private function params(): array
    {
        return array_map('strval', (array) ($this->spec['params'] ?? []));
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->schemaBuilder()->paramsSchema($schema, $this->params());
    }

    public function handle(Request $request): Response
    {
        $entity  = $this->entity();
        $query   = (array) ($this->spec['query'] ?? []);
        $exposed = $this->manifest->exposedColumnNamesFor($entity);

        $filters = $this->filters($query, $exposed, $request);
        if ($filters instanceof Response) {
            return $filters;
        }

        if (isset($query['aggregate'])) {
            return $this->aggregate((array) $query['aggregate'], $entity, $filters);
        }

        $columns = (array) ($query['columns'] ?? []);
        $columns = $columns !== [] ? array_values(array_intersect($columns, $exposed)) : $exposed;
        if ($columns === []) {
            $columns = $exposed;
        }

        $order = isset($query['order']) ? (string) $query['order'] : null;
        $limit = (int) ($query['limit'] ?? 50);

        try {
            $rows = $this->gateway()->select($entity, $columns, $filters, $order, $exposed, $limit);
        } catch (\Throwable $e) {
            return Response::error('Erro na query: ' . McpToolFailure::text($e, $this->name(), $entity, reads: true));
        }

        return Response::json([
            'total' => count($rows),
            'rows'  => $this->masker()->maskRows($rows),
        ]);
    }

    /**
     * Filtros fixos da query salva + params do agente. Erro (Response) quando
     * a query aponta coluna nao exposta, param nao declarado ou falta param
     * obrigatorio.
     *
     * @param  array<string,mixed> $query
     * @param  array<int,string>   $exposed
     * @return array<int,array{0:string,1:string,2:mixed}>|Response
     */
    private function filters(array $query, array $exposed, Request $request): array|Response
    {
        $declared = [];
        foreach ($this->params() as $param) {
            $declared[rtrim($param, '?')] = str_ends_with($param, '?');
        }

        $filters    = [];
        $referenced = [];
        foreach ((array) ($query['filters'] ?? []) as $f) {
            if (! is_array($f) || count($f) < 3) {
                continue;
            }
            [$col, $op, $val] = [(string) $f[0], (string) $f[1], $f[2]];
            if (! in_array($col, $exposed, true)) {
                return Response::error("Filtro em coluna não exposta: '{$col}'.");
            }

            if (is_array($val) && isset($val['param']) && is_string($val['param'])) {
                $name = $val['param'];
                if (! array_key_exists($name, $declared)) {
                    return Response::error("Parâmetro '{$name}' não declarado na consulta.");
                }
                $referenced[$name] = true;
                $val = $this->arg($request, $name);
                if ($val === null) {
                    if (! $declared[$name]) {
                        return Response::error("Parâmetro '{$name}' obrigatório.");
                    }
                    continue; // opcional ausente: o filtro sai
                }
                $isList = in_array(strtolower(trim($op)), ['in', 'not in'], true);
                if ($isList && is_string($val)) {
                    $val = array_values(array_filter(array_map('trim', explode(',', $val)), static fn ($v) => $v !== ''));
                } elseif (! $isList && is_array($val)) {
                    return Response::error("Parâmetro '{$name}' aceita um valor só.");
                }
            }

            $filters[] = [$col, $op, $val];
        }

        // params sem filtro que os use -> igualdade na coluna de mesmo nome (contrato antigo)
        foreach ($declared as $name => $optional) {
            if (isset($referenced[$name])) {
                continue;
            }
            $val = $this->arg($request, $name);
            if ($val === null) {
                if (! $optional) {
                    return Response::error("Parâmetro '{$name}' obrigatório.");
                }
                continue;
            }
            if (! in_array($name, $exposed, true)) {
                return Response::error("Parâmetro '{$name}' não corresponde a uma coluna exposta.");
            }
            $filters[] = [$name, '=', $val];
        }

        return $filters;
    }

    /** Valor do arg; null quando ausente ou vazio. */
    private function arg(Request $request, string $name): mixed
    {
        $val = $request->get($name);

        return ($val === null || $val === '' || $val === []) ? null : $val;
    }

    /**
     * Contar/somar/media/min/max com os mesmos filtros (e o escopo do
     * gateway), sem devolver linhas.
     *
     * @param array<string,mixed>                          $agg
     * @param array<int,array{0:string,1:string,2:mixed}>  $filters
     */
    private function aggregate(array $agg, string $entity, array $filters): Response
    {
        $fn = strtolower(trim((string) ($agg['fn'] ?? '')));
        if (! in_array($fn, self::AGGREGATES, true)) {
            return Response::error("Agregação não permitida: '{$fn}'.");
        }

        if ($fn === 'count') {
            try {
                return Response::json(['total' => $this->gateway()->count($entity, $filters)]);
            } catch (\Throwable $e) {
                return Response::error('Erro na query: ' . McpToolFailure::text($e, $this->name(), $entity, reads: true));
            }
        }

        $column = (string) ($agg['column'] ?? '');
        $field  = null;
        foreach ($this->manifest->exposedFieldsFor($entity) as $f) {
            if ((string) ($f['name'] ?? '') === $column) {
                $field = $f;
                break;
            }
        }
        if ($field === null) {
            return Response::error("Coluna da agregação não exposta: '{$column}'.");
        }
        if (! empty($field['pii'])) {
            return Response::error("A coluna '{$column}' é dado pessoal e não entra em agregação.");
        }
        if (! preg_match(self::NUMERIC_TYPE, (string) ($field['type'] ?? ''))) {
            return Response::error("A coluna '{$column}' não é numérica.");
        }

        try {
            $value = $this->gateway()->aggregate($entity, $fn, $column, $filters);
        } catch (\Throwable $e) {
            return Response::error('Erro na query: ' . McpToolFailure::text($e, $this->name(), $entity, reads: true));
        }

        return Response::json(['fn' => $fn, 'column' => $column, 'value' => $value]);
    }
}
