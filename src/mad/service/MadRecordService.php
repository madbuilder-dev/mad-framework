<?php

namespace Mad\Service;

use Mad\Database\OrderGuard;
use Mad\Database\QuerySource;
use Mad\Form\ModelOptionsLoader;
use Mad\Security\RecordOutput;

/**
 * MadRecordService — base de serviços REST de Active Record (ex-serviço legado).
 *
 * Subclasses declaram as consts DATABASE e ACTIVE_RECORD (e opcionalmente
 * ATTRIBUTES) e ganham load/store/delete/loadAll/deleteAll/countAll + handle()
 * que despacha pelo verbo HTTP. Ex.: SystemUserRestService.
 *
 * Port pro Eloquent: o model resolve a própria conexão; DATABASE é mantido
 * por compatibilidade de assinatura (usado só nos paths QuerySource).
 */
class MadRecordService
{
    /**
     * Carrega um registro pelo id e devolve como array.
     */
    public function load($param)
    {
        $activeRecord = ModelOptionsLoader::resolveModelClass((string) static::ACTIVE_RECORD);

        return $this->exposed(RecordOutput::toArray($activeRecord::query()->findOrFail($param['id'])));
    }

    /**
     * Apaga um registro pelo id.
     */
    public function delete($param)
    {
        $activeRecord = ModelOptionsLoader::resolveModelClass((string) static::ACTIVE_RECORD);

        $activeRecord::query()->findOrFail($param['id'])->delete();
    }

    /**
     * Cria/atualiza um registro a partir de $param['data'].
     */
    public function store($param)
    {
        $activeRecord = ModelOptionsLoader::resolveModelClass((string) static::ACTIVE_RECORD);

        /** @var \Illuminate\Database\Eloquent\Model $probe */
        $probe = new $activeRecord();
        $pk    = $probe->getKeyName();

        $data      = (array) ($param['data'] ?? []);
        $data[$pk] = $data['id'] ?? null;

        $object = !empty($data[$pk])
            ? ($activeRecord::query()->find($data[$pk]) ?? new $activeRecord())
            : new $activeRecord();

        foreach ($data as $col => $value) {
            if ($col === 'id' && $pk !== 'id') {
                continue;
            }
            $object->{$col} = $value;
        }
        $object->save();

        return RecordOutput::toArray($object);
    }

    /**
     * Lista registros com filtros/paginação/ordenação.
     */
    public function loadAll($param)
    {
        $q = $this->queryFromParam($param);

        if (isset($param['order']) && OrderGuard::isSafeOrderBy($param['order'])) {
            $dir = (isset($param['direction']) && in_array(strtolower((string) $param['direction']), ['asc', 'desc'], true))
                ? strtolower((string) $param['direction']) : 'asc';
            $q->orderByRaw((string) $param['order'] . ' ' . $dir);
            RecordOutput::narrow($q, []);
        }
        if (isset($param['offset'])) $q->offset((int) $param['offset']);
        if (isset($param['limit']))  $q->limit((int) $param['limit']);

        return $q->get()->map(fn ($object) => $this->exposed(RecordOutput::toArray($object)))->all();
    }

    /**
     * Apaga registros casando os filtros. Devolve o total apagado.
     *
     * Model que declara colunas de arquivo (`$madFiles`, fórum #274): um por um
     * pelo Model, numa transação, para os arquivos saírem com cada registro (e
     * o `deleting` do Model valer). Sem a declaração, em massa, como sempre.
     */
    public function deleteAll($param)
    {
        $query = $this->queryFromParam($param);
        if (!\Mad\Database\MadRecordFiles::declares($query->getModel())) {
            return (int) $query->delete();
        }

        return (int) $query->getModel()->getConnection()->transaction(function () use ($query): int {
            $deleted = 0;
            foreach ($query->get() as $record) {
                if ($record->delete() !== false) {
                    $deleted++;
                }
            }

            return $deleted;
        });
    }

    /**
     * Conta registros casando os filtros.
     */
    public function countAll($param)
    {
        return (int) $this->queryFromParam($param)->count();
    }

    /**
     * Despacha pelo verbo HTTP (GET=load/loadAll, POST/PUT=store, DELETE=delete/deleteAll).
     */
    public function handle($param)
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        unset($param['class'], $param['method']);
        $param['data'] = $param;

        switch ($method) {
            case 'GET':
                return !empty($param['id']) ? $this->load($param) : $this->loadAll($param);
            case 'POST':
            case 'PUT':
                return $this->store($param);
            case 'DELETE':
                return !empty($param['id']) ? $this->delete($param) : $this->deleteAll($param);
        }

        return null;
    }

    /**
     * Keeps only the columns listed in the optional ATTRIBUTES const, so a
     * service can hide fields (password hashes, tokens) from its responses.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function exposed(array $row): array
    {
        $attributes = defined('static::ATTRIBUTES') ? constant('static::ATTRIBUTES') : null;
        if (! $attributes) {
            return $row;
        }

        return array_intersect_key($row, array_flip((array) $attributes));
    }

    /** Builder a partir de $param['filters'] = [[col, op, valor], ...] (F4e, 100% Query Builder). */
    private function queryFromParam($param)
    {
        $cls = \Mad\Form\ModelOptionsLoader::resolveModelClass((string) static::ACTIVE_RECORD);
        $q   = $cls::query();
        // Filtros vindos do REQUEST: allowSubselect=false — um valor "SELECT ..."
        // NUNCA vira whereRaw (subselect cru); cai no ramo literal parametrizado.
        // É o ponto onde `filters` do cliente entra sem passar por closure/builder,
        // então este é o gate que impede a injeção via valor de filtro.
        $filters = (array) ($param['filters'] ?? []);
        \Mad\Database\QuerySource::applyArrayFilters($q, $filters, false);

        // Coluna que não sai na resposta não filtra: nenhum registro (tirar só
        // o filtro faria o deleteAll() apagar tudo).
        $fields = array_map(static fn ($f): string => (string) (is_array($f) ? $f[0] ?? '' : ''), array_values($filters));
        foreach ($fields as $field) {
            if (RecordOutput::guardsField($q, $field)) {
                $q->whereRaw('1 = 0');
                break;
            }
        }
        RecordOutput::narrow($q, $fields);

        return $q;
    }
}
