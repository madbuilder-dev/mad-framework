<?php

namespace Mad\Rest;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mad\Security\RecordOutput;
use Mad\Support\MadStorageSpace;
use Mad\Ui\MadDbErrorMessage;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * ApiResourceController — base REST/CRUD para models Eloquent.
 *
 * Port Eloquent-native do antigo Mad\Rest\ApiResourceController (legado). Casa
 * com Route::apiResource (index/show/store/update/destroy), recebe
 * Illuminate\Http\Request e devolve JsonResponse. Atomicidade master+detalhes
 * via DB::transaction() na conexão do model.
 *
 * O que ganha sobre o original:
 *  - MÚLTIPLOS detalhes, dirigidos por relações Eloquent (hasMany) já declaradas
 *    no model. A FK vem da própria relação ($details = ['items','payments']).
 *    Chave do JSON diferente do nome da relação: ['itens' => 'items'] (fórum #349).
 *  - SYNC de detalhes no update: cria novos, atualiza por PK, APAGA os ausentes
 *    (o original nunca apagava → órfãos).
 *  - Regras de carregamento default: $with / $withCount eager-load (sem N+1; os
 *    detalhes entram automaticamente no eager-load do index).
 *  - Validação pela convenção Model::rules() (master e cada detail model).
 *  - destroy() apaga detalhes em cascata e faz 404 de verdade.
 *  - Sem render(): projeção via dot-notation de relações + accessors ($appends).
 *
 * Exemplo:
 *   class OrderApiController extends ApiResourceController
 *   {
 *       protected string $model    = \App\Models\Order::class;
 *       protected array  $searchable = ['status', 'customer_id'];
 *       protected array  $sortable   = ['created_at', 'total'];
 *       protected array  $with       = ['customer'];
 *       protected array  $details    = ['items', 'payments'];
 *   }
 *   // routes: Route::apiResource('orders', OrderApiController::class);
 */
abstract class ApiResourceController
{
    /** FQCN do model (Eloquent\Model). Obrigatório. */
    protected string $model;

    /** PK do recurso. Null → deriva de $model->getKeyName(). */
    protected ?string $primaryKey = null;

    /** Colunas filtráveis (whitelist do DSL de filtros). */
    protected array $searchable = [];

    /** Colunas ordenáveis (whitelist de sort). */
    protected array $sortable = [];

    /** Eager-load default (regras de carregamento). Os $details entram junto. */
    protected array $with = [];

    /** withCount default. */
    protected array $withCount = [];

    /** Accessors computados a incluir na resposta (Model::append). */
    protected array $appends = [];

    /** Projeção da listagem. Vazio = todos menos $hidden. Suporta 'rel.campo' e alias. */
    protected array $indexFields = [];

    /** Projeção do show. Vazio = todos menos $hidden. */
    protected array $showFields = [];

    /** Campos sempre removidos da resposta. */
    protected array $hidden = [];

    /** Ordem default: "coluna asc|desc". Aplicada quando não vem sort no request. */
    protected ?string $defaultOrder = null;

    /** Itens por página default. */
    protected int $perPage = 15;

    /** Teto de itens por página (defesa contra per_page abusivo). */
    protected int $maxPerPage = 200;

    /**
     * Relações hasMany tratadas como detalhes (mestre-detalhe). Múltiplas.
     * Ex.: ['items', 'payments']. A FK vem da relação; sync por diff de PK.
     *
     * Para o JSON usar outro nome, dê a chave (fórum #349):
     * ['precos' => 'precoVolumeProdutos'] — os itens vêm e vão em `precos`
     * (index, show, store, update). Na entrada a chave com o nome da relação
     * continua aceita. Entrada sem chave (lista) segue igual ao de sempre.
     */
    protected array $details = [];

    /** Transformers do master: campo => fn($value, $model). */
    protected array $transformers = [];

    /**
     * Chaves do corpo do último store/update que não chegaram ao registro
     * (ver ignoredKeys()): 'master' => lista, 'details' => [relação => [chave
     * da linha => lista]]. Zerado a cada persist().
     *
     * @var array{master: list<string>, details: array<string, array<string, list<string>>>}
     */
    private array $ignoredInBody = ['master' => [], 'details' => []];

    /**
     * O que o persist() está gravando agora — o registro, o corpo dele e o
     * prefixo do erro (`itens.0.` numa linha de detalhe) — para dizer o campo
     * quando o banco recusa (fórum #451). `null` fora de uma gravação.
     *
     * @var array{model: Model, data: array<string,mixed>, prefix: string}|null
     */
    private ?array $writing = null;

    /** Chave do JSON de cada detalhe na gravação corrente (relação => chave). */
    private array $writingListKeys = [];

    public function __construct()
    {
        if (empty($this->model) || !class_exists($this->model)) {
            throw new \LogicException(static::class . ': defina $model com o FQCN do Record.');
        }
    }

    // ─── Ações REST ─────────────────────────────────────────────────────────

    /** GET /recurso — lista paginada com filtros/ordenação/eager-load. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('index', $request);

        $query   = $this->newQuery();
        $this->dropGuardedOrder($query);
        $filters = $this->requestFilters($request);
        $this->validateFilterValues($filters);
        $this->applyFilters($query, $this->withoutGuarded($query, $filters));
        $this->applyOrder($query, $request);
        RecordOutput::narrow($query, array_values(array_intersect(array_map('strval', array_keys($filters)), $this->searchable)));

        $perPage = $this->resolvePerPage($request);
        $page    = max(1, (int) $request->input('page', 1));

        try {
            $total = (clone $query)->toBase()->getCountForPagination();
            $items = $query->forPage($page, $perPage)->get();
        } catch (QueryException $e) {
            // Valor de filtro que o banco recusa pelo tipo da coluna e que o
            // validateFilterValues() não pegou (ex.: "abc" numa data no
            // PostgreSQL): 422 em vez de 500. Qualquer outro erro sobe igual.
            throw $this->filterValueRejected($e, $filters) ?? $e;
        }

        $data = [];
        foreach ($items as $object) {
            $data[] = $this->outgoing($object, $this->indexFields);
        }

        $meta = [
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => (int) max(1, ceil($total / $perPage)),
        ];
        // O que veio em `filters` e NÃO foi aplicado (coluna fora de
        // $searchable, operador desconhecido): sem esta lista a resposta
        // trazia todas as linhas como se o filtro tivesse valido.
        if ($ignored = $this->ignoredFilters($filters)) {
            $meta['ignored_filters'] = $ignored;
        }

        return response()->json([
            'data' => $data,
            'meta' => $meta,
        ]);
    }

    /** GET /recurso/{id} — um registro. */
    public function show(Request $request): JsonResponse
    {
        $this->authorize('show', $request);

        $object = $this->newQuery()->find($this->resolveId($request));
        if (!$object) {
            return $this->notFound();
        }

        return response()->json($this->outgoing($object, $this->showFields));
    }

    /** POST /recurso — cria master (+ detalhes). */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('store', $request);

        $object = $this->persist($request, null);

        return response()->json($this->withIgnoredKeys($this->serializeFresh($object)), 201);
    }

    /** PUT/PATCH /recurso/{id} — atualiza master e SINCRONIZA detalhes. */
    public function update(Request $request): JsonResponse
    {
        $this->authorize('update', $request);

        $id = $this->resolveId($request);
        if (!$this->newModel()->newQuery()->whereKey($id)->exists()) {
            return $this->notFound();
        }

        $object = $this->persist($request, $id);

        return response()->json($this->withIgnoredKeys($this->serializeFresh($object)));
    }

    /** DELETE /recurso/{id} — apaga master + detalhes em cascata. */
    public function destroy(Request $request): JsonResponse
    {
        $this->authorize('destroy', $request);

        $id     = $this->resolveId($request);
        $object = $this->newModel()->newQuery()->find($id);
        if (!$object) {
            return $this->notFound();
        }

        DB::connection($this->connectionName())->transaction(function () use ($object) {
            foreach ($this->detailRelations() as $relation) {
                foreach ($this->relation($object, $relation)->get() as $child) {
                    $child->delete();
                }
            }
            $this->beforeDelete($object);
            $object->delete();
        });

        return response()->json(['message' => 'Resource deleted successfully']);
    }

    // ─── Persistência (store + update compartilham) ───────────────────────────

    /**
     * Cria ($id null) ou atualiza ($id) o master e sincroniza os detalhes,
     * tudo numa transação. Valida master e cada linha de detalhe ANTES de
     * escrever (ValidationException → rollback + 422).
     *
     * O que só o banco confere (NOT NULL, UNIQUE, chave estrangeira, CHECK,
     * tipo e tamanho da coluna) também vira 422, com o campo (fórum #451):
     * ver dbRefusal(). Os demais erros do banco sobem como antes (500).
     */
    protected function persist(Request $request, $id): Model
    {
        try {
            return $this->persistInTransaction($request, $id);
        } catch (QueryException $e) {
            // Conta do Teste Online sem espaço: 507 com o motivo, e não o erro
            // de SQL num 500. Não é dado inválido (422): repetir depois resolve.
            if (MadDbErrorMessage::isStorageFull($e)) {
                throw new HttpException(507, MadStorageSpace::recordMessage(), $e);
            }
            // Fora da transação, já desfeita: no PostgreSQL a transação que
            // falhou não aceita mais consulta, e achar o campo pode precisar.
            throw $this->dbRefusal($e) ?? $e;
        } finally {
            $this->writing         = null;
            $this->writingListKeys = [];
        }
    }

    /**
     * Recusa de DADOS do banco na gravação corrente → 422 com o campo, no
     * formato dos erros de validação; outra recusa → null (o 500 de sempre).
     */
    protected function dbRefusal(QueryException $e): ?ValidationException
    {
        $writing = $this->writing ?? ['model' => $this->newModel(), 'data' => [], 'prefix' => ''];

        return ApiDbRefusal::from($e, $writing['model'], $writing['data'], $writing['prefix']);
    }

    private function persistInTransaction(Request $request, $id): Model
    {
        $this->ignoredInBody = ['master' => [], 'details' => []];
        $payload = ImportTemplateRules::payload($this, $request->all());

        // Separa os detalhes do payload do master. A chave do JSON pode ser
        // outra que a relação ($details com chave, fórum #349); a da relação
        // continua aceita, e nenhuma das duas vai para o master.
        $detailPayload = [];
        $sentKeys      = [];
        foreach ($this->detailRelations() as $key => $relation) {
            $sent = array_key_exists($key, $payload) ? $key : (array_key_exists($relation, $payload) ? $relation : null);
            if ($sent !== null) {
                $detailPayload[$relation] = (array) ($payload[$sent] ?? []);
                $sentKeys[$relation]      = $sent;
            }
            unset($payload[$key], $payload[$relation]);
        }

        return DB::connection($this->connectionName())->transaction(function () use ($payload, $detailPayload, $sentKeys, $id) {
            $master = $id !== null
                ? $this->newQuery()->findOrFail($id)
                : $this->newModel();

            // Validação (master + cada detalhe) antes de qualquer escrita.
            $this->validateData($this->model, $payload, $id);
            foreach ($detailPayload as $relation => $rows) {
                $hasMany     = $this->relation($master, $relation);
                $detailClass = get_class($hasMany->getRelated());
                $detailPk    = $this->keyOf($detailClass);
                // A FK do mestre vem da relação (syncDetails), nunca do corpo:
                // a linha não a traz — no store o mestre nem existe ainda — e o
                // valor do corpo é descartado. Exigir/conferir a FK aqui dava
                // 422 "pedido id é obrigatório" a toda linha nova (fórum #371).
                $foreign = $hasMany->getForeignKeyName();
                foreach (array_values($rows) as $index => $row) {
                    $row = (array) $row;
                    unset($row[$foreign]);
                    try {
                        $this->validateData(
                            $detailClass, $row,
                            $this->detailRowKey($master, $hasMany, $row[$detailPk] ?? null),
                            [$foreign]
                        );
                    } catch (ValidationException $e) {
                        // Erro da linha com a lista e a posição: `itens.1.produto_id`.
                        $prefix = ($sentKeys[$relation] ?? $relation) . '.' . $index . '.';
                        $keyed  = [];
                        foreach ($e->errors() as $field => $messages) {
                            $keyed[$prefix . $field] = $messages;
                        }
                        throw ValidationException::withMessages($keyed);
                    }
                }
            }

            // Escrita do master.
            $this->writing         = ['model' => $master, 'data' => $payload, 'prefix' => ''];
            $this->writingListKeys = $sentKeys;
            $this->beforeSave($master, $payload);
            $master->fill($payload);
            $master->save();
            $this->afterSave($master, $payload);
            $this->ignoredInBody['master'] = $this->ignoredKeys(
                $master, $payload, array_filter([$master->getKeyName(), $this->primaryKey])
            );

            // Sync de cada detalhe.
            foreach ($detailPayload as $relation => $rows) {
                $this->syncDetails($master, $relation, $rows);
            }

            return $master;
        });
    }

    /**
     * A chave com que uma linha de detalhe é VALIDADA: a que o corpo traz, só
     * quando é mesmo uma linha deste master — a mesma pergunta que o
     * syncDetails() faz para decidir entre atualizar e criar. Linha de outro
     * registro (ou que não existe) é linha nova: `null`.
     *
     * As regras do Model usam a chave para dispensar o que o registro JÁ TEM
     * (`unique` ignora a própria linha; a chave para outro cadastro só é
     * conferida quando muda). Com a chave do corpo sem conferir, bastava a
     * linha nova dizer que era uma linha de OUTRO registro que já apontava
     * para um cadastro de outra unidade para a conferência ser dispensada — e
     * a linha nascia apontando para ele.
     */
    protected function detailRowKey(Model $master, HasMany $hasMany, mixed $key): mixed
    {
        if ($key === null || $key === '' || !is_scalar($key) || !$master->exists) {
            return null;
        }

        return (clone $hasMany)->whereKey($key)->exists() ? $key : null;
    }

    /**
     * Sincroniza uma relação hasMany: cria linhas sem PK, atualiza por PK e
     * APAGA as que sumiram do payload (diff). A FK vem da própria relação.
     */
    protected function syncDetails(Model $master, string $relation, array $rows): void
    {
        $hasMany = $this->relation($master, $relation);
        $related = $hasMany->getRelated();
        $foreign = $hasMany->getForeignKeyName();
        $pk      = $related->getKeyName();

        // Prefixo do erro de uma linha: a chave do JSON e a posição, como na
        // validação (`itens.1.produto_id`).
        $listKey  = $this->writingListKeys[$relation] ?? $relation;
        $position = 0;

        $kept = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $existingId = $row[$pk] ?? null;

            $child = $existingId
                ? ((clone $hasMany)->whereKey($existingId)->first() ?? $related->newInstance())
                : $related->newInstance();

            $this->writing = ['model' => $child, 'data' => $row, 'prefix' => $listKey . '.' . $position++ . '.'];
            $child->fill($row);
            $child->{$foreign} = $master->getKey();
            // Multiunidade: o detalhe vai para a unidade do mestre (fw#483).
            \Mad\Database\ParentUnit::fill($child, $master);

            $this->beforeSaveDetail($master, $child, $relation, $row);
            $child->save();
            $this->afterSaveDetail($master, $child, $relation, $row);

            // A chave da linha e a do mestre vêm da relação, não do corpo.
            if ($ignored = $this->ignoredKeys($child, $row, [$pk, $foreign])) {
                $this->ignoredInBody['details'][$relation][(string) $child->getKey()] = $ignored;
            }

            $kept[] = $child->getKey();
        }

        // Apaga os detalhes que não vieram no payload (respeita soft-delete).
        foreach ((clone $hasMany)->get() as $child) {
            if (!in_array($child->getKey(), $kept, false)) {
                // Linha em uso por outro cadastro: o erro vai na lista.
                $this->writing = ['model' => $child, 'data' => [], 'prefix' => $listKey . '.'];
                $child->delete();
            }
        }
    }

    /**
     * Chaves do corpo que NÃO chegaram ao registro: fora do `$fillable` (o
     * `fill()` as descarta calado — nome antigo de uma coluna renomeada, erro
     * de digitação) e com um valor que o registro gravado não tem. A que um
     * hook (beforeSave…) gravou por conta própria, ou que já tinha aquele
     * valor, não é aviso; `$skip` são as chaves de identidade (PK, FK do
     * detalhe), que valem pela rota/relação.
     *
     * Não recusa (422): integração que manda campo a mais continua
     * funcionando. A lista volta na resposta, em `ignored` (withIgnoredKeys()).
     * Hook que consome uma chave sem coluna (ex.: `senha` → hash em
     * `password`) pode sobrescrever este método para tirá-la da lista.
     *
     * @return list<string>
     */
    protected function ignoredKeys(Model $record, array $data, array $skip = []): array
    {
        $stored  = $record->getAttributes();
        $ignored = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            if (in_array($key, $skip, true) || $record->isFillable($key)) {
                continue;
            }
            if (array_key_exists($key, $stored) && self::sameStoredValue($stored[$key], $value)) {
                continue;
            }
            $ignored[] = $key;
        }

        return $ignored;
    }

    /** O valor gravado é o que veio no corpo? (`'10'` = `10`, nulo = nulo) */
    private static function sameStoredValue(mixed $stored, mixed $sent): bool
    {
        if ($stored === null || $sent === null) {
            return $stored === $sent;
        }
        if (!is_scalar($stored) || !is_scalar($sent)) {
            return false;
        }

        return (string) $stored === (string) $sent;
    }

    /**
     * Põe na resposta do store/update o que o corpo mandou e não foi gravado:
     * `ignored` no registro e em cada linha filha (casada pela chave dela).
     * Sem nada ignorado a resposta sai como antes.
     */
    protected function withIgnoredKeys(array $body): array
    {
        if ($this->ignoredInBody['master']) {
            $body['ignored'] = $this->ignoredInBody['master'];
        }

        $keys = array_flip($this->detailRelations());
        foreach ($this->ignoredInBody['details'] as $relation => $byKey) {
            // A chave do JSON ($details com chave, fórum #349); sem ela, a da
            // relação — toArray() a devolve em snake_case, a projeção pelo nome.
            $field = $keys[$relation] ?? $relation;
            if (!array_key_exists($field, $body)) {
                $field = array_key_exists($relation, $body) ? $relation : \Illuminate\Support\Str::snake($relation);
            }
            if (!isset($body[$field]) || !is_array($body[$field])) {
                continue;
            }

            $pk = $this->relation($this->newModel(), $relation)->getRelated()->getKeyName();
            foreach ($body[$field] as $i => $row) {
                $key = is_array($row) ? ($row[$pk] ?? null) : null;
                if ($key !== null && isset($byKey[(string) $key])) {
                    $body[$field][$i]['ignored'] = $byKey[(string) $key];
                }
            }
        }

        return $body;
    }

    // ─── Query / filtros / ordenação ──────────────────────────────────────────

    /** Query base com eager-load default (with + withCount + detalhes). */
    protected function newQuery(): Builder
    {
        $with = array_values(array_unique(array_merge($this->with, array_values($this->detailRelations()))));

        $query = $this->model::query();
        if ($with) {
            $query->with($with);
        }
        if ($this->withCount) {
            $query->withCount($this->withCount);
        }

        return $query;
    }

    /** Operadores do DSL de filtros (os mesmos do applyFilter()). */
    protected const FILTER_OPERATORS = [
        '=', 'eq', '!=', 'ne', 'not', '>', 'gt', '>=', 'gte', '<', 'lt', '<=', 'lte',
        'like', 'like_start', 'like_end', 'ilike', 'ilike_start', 'ilike_end',
        'in', 'not in', 'not_in', 'between',
        'is null', 'is_null', 'is not null', 'is_not_null',
    ];

    /**
     * Os filtros do pedido no formato `coluna => [operador => valor]`, venham
     * eles como array (`filters[status][eq]=open`, ou o objeto de um corpo
     * JSON) ou como TEXTO JSON na query string
     * (`filters={"status":{"eq":"open"}}` — a forma do
     * `curl --data-urlencode` da documentação). Antes o texto virava
     * `[0 => '{…}']`, era descartado, e a API devolvia todas as linhas.
     *
     * Texto que não é um objeto JSON é recusado (422): seguir sem ele
     * devolveria todas as linhas a quem pediu só algumas.
     */
    protected function requestFilters(Request $request): array
    {
        $filters = $request->input('filters', []);

        if ($filters === null) {
            return [];
        }
        if (is_array($filters)) {
            return $filters;
        }

        $text = trim((string) $filters);
        if ($text === '') {
            return [];
        }

        $decoded = json_decode($text, true);
        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw ValidationException::withMessages([
                'filters' => __('rest.filters_invalid_json'),
            ]);
        }

        return $decoded;
    }

    /**
     * Filtro por coluna que não sai na resposta ({@see RecordOutput}): nenhum
     * registro, seja qual for o operador ou o valor. Devolve os outros filtros.
     * O escopo fecha a consulta inteira, também a que já traz um OU.
     */
    private function withoutGuarded(Builder $query, array $filters): array
    {
        foreach (array_keys($filters) as $field) {
            if (in_array($field, $this->searchable, true) && RecordOutput::guardsField($query, (string) $field)) {
                unset($filters[$field]);
                $query->withGlobalScope('mad_no_records', static fn (Builder $q) => $q->whereRaw('1 = 0'));
            }
        }

        return $filters;
    }

    /** Coluna que não sai na resposta também não ordena: fica a ordem de sempre. */
    private function dropGuardedOrder(Builder $query): void
    {
        $open = static fn (string $field): bool => ! RecordOutput::guardsField($query, $field);
        $this->sortable = array_values(array_filter($this->sortable, $open));
        $order = $this->defaultOrder ? preg_split('/\s+/', trim($this->defaultOrder))[0] : '';
        if ($order !== '' && ! $open($order)) {
            $this->defaultOrder = null;
        }
    }

    /**
     * O que veio em `filters` e o applyFilters() não aplica: coluna fora de
     * `$searchable` ou sem operador (`coluna`) e operador desconhecido
     * (`coluna[operador]`). Volta em `meta.ignored_filters` — a resposta
     * continua 200, como antes, para não quebrar quem manda filtro a mais.
     *
     * @return list<string>
     */
    protected function ignoredFilters(array $filters): array
    {
        $ignored = [];
        foreach ($filters as $field => $conditions) {
            if (!in_array($field, $this->searchable, true) || !is_array($conditions)) {
                $ignored[] = (string) $field;
                continue;
            }

            foreach (array_keys($conditions) as $operator) {
                if (!in_array((string) $operator, static::FILTER_OPERATORS, true)) {
                    $ignored[] = $field . '[' . $operator . ']';
                }
            }
        }

        return $ignored;
    }

    /**
     * Traduz o DSL JSON de filtros para o query builder.
     * Shape: filters = { coluna: { operador: valor } }. Só colunas em $searchable.
     */
    protected function applyFilters(Builder $query, array $filters): void
    {
        foreach ($this->withoutGuarded($query, $filters) as $field => $conditions) {
            if (!in_array($field, $this->searchable, true) || !is_array($conditions)) {
                continue;
            }

            foreach ($conditions as $operator => $value) {
                $this->applyFilter($query, $field, (string) $operator, $value);
            }
        }
    }

    /** Operadores que comparam o valor com a coluna — aí o tipo do valor importa. */
    protected const VALUE_OPERATORS = [
        '=', 'eq', '!=', 'ne', 'not', '>', 'gt', '>=', 'gte', '<', 'lt', '<=', 'lte',
        'in', 'not in', 'not_in', 'between',
    ];

    /**
     * SQLSTATE de valor que não converte para o tipo da coluna (fórum #308):
     * data/hora inválida (22007, 22008), texto em coluna numérica (22P02,
     * 22018), número fora da faixa (22003), byte que não é UTF-8 (22021).
     */
    protected const FILTER_VALUE_SQLSTATES = ['22007', '22008', '22P02', '22018', '22003', '22021'];

    /**
     * Recusa (422, com o nome do filtro) o valor que não serve para o tipo da
     * coluna: data que não existe (`2026-09-31`), texto em coluna inteira ou
     * numérica, booleano que não é verdadeiro/falso. Antes o valor ia cru ao
     * banco; o PostgreSQL recusava e a API devolvia 500 "Server Error".
     *
     * O tipo vem dos `$casts` do model e, para o resto, das colunas da tabela
     * (uma consulta ao catálogo, só quando há filtro de comparação). Data em
     * outro formato que não `AAAA-MM-DD[ hh:mm[:ss]]` segue para o banco, que
     * decide: o que ele recusar vira 422 no index() (filterValueRejected()).
     */
    protected function validateFilterValues(array $filters): void
    {
        $values = [];
        foreach ($filters as $field => $conditions) {
            if (!in_array($field, $this->searchable, true) || !is_array($conditions)) {
                continue;
            }
            foreach ($conditions as $operator => $value) {
                if (!in_array((string) $operator, static::VALUE_OPERATORS, true)) {
                    continue;
                }
                foreach ((is_array($value) ? $value : [$value]) as $v) {
                    if ($v !== null && $v !== '' && !is_array($v)) {
                        $values[(string) $field][] = $v;
                    }
                }
            }
        }
        if ($values === []) {
            return;
        }

        $kinds  = $this->filterColumnKinds(array_keys($values));
        $errors = [];
        foreach ($values as $field => $list) {
            $kind = $kinds[strtolower($field)] ?? null;
            if ($kind === null) {
                continue;
            }
            foreach ($list as $v) {
                if (!self::filterValueFits($kind, $v)) {
                    $errors['filters.' . $field] = self::filterMessage('filter_invalid_' . $kind, $field, $v);
                    break;
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Tipo de cada coluna filtrada: date | integer | number | boolean (chave em
     * minúsculas). Coluna de texto ou desconhecida fica de fora (sem conferência).
     *
     * @param  list<string> $fields
     * @return array<string, string>
     */
    protected function filterColumnKinds(array $fields): array
    {
        $model  = $this->newModel();
        $wanted = array_map('strtolower', $fields);
        $kinds  = [];

        foreach ($model->getCasts() as $column => $cast) {
            $key = strtolower((string) $column);
            if (in_array($key, $wanted, true) && ($kind = self::kindOfCast((string) $cast)) !== null) {
                $kinds[$key] = $kind;
            }
        }
        if (count($kinds) === count(array_unique($wanted))) {
            return $kinds;
        }

        try {
            $columns = Schema::connection($model->getConnectionName())->getColumns($model->getTable());
        } catch (\Throwable) {
            return $kinds; // sem catálogo: o banco decide, e o index() trata a recusa
        }
        foreach ($columns as $column) {
            $key = strtolower((string) ($column['name'] ?? ''));
            if (!isset($kinds[$key]) && in_array($key, $wanted, true)
                && ($kind = self::kindOfDbType((string) ($column['type_name'] ?? ''))) !== null) {
                $kinds[$key] = $kind;
            }
        }

        return $kinds;
    }

    private static function kindOfCast(string $cast): ?string
    {
        $c = strtolower(explode(':', $cast, 2)[0]);

        return match (true) {
            // 'timestamp' de cast é inteiro (Unix), não data
            in_array($c, ['date', 'datetime', 'immutable_date', 'immutable_datetime'], true) => 'date',
            in_array($c, ['int', 'integer'], true)                                         => 'integer',
            in_array($c, ['real', 'float', 'double', 'decimal'], true)                     => 'number',
            in_array($c, ['bool', 'boolean'], true)                                        => 'boolean',
            default                                                                         => null,
        };
    }

    private static function kindOfDbType(string $type): ?string
    {
        $t = strtolower(trim($type));

        return match (true) {
            in_array($t, ['date', 'datetime', 'datetime2', 'smalldatetime', 'datetimeoffset', 'timestamp',
                'timestamptz', 'timestamp without time zone', 'timestamp with time zone'], true) => 'date',
            // tinyint fica de fora: no MySQL costuma ser booleano
            in_array($t, ['int', 'integer', 'int2', 'int4', 'int8', 'smallint', 'bigint', 'mediumint',
                'serial', 'bigserial', 'smallserial'], true)                                        => 'integer',
            in_array($t, ['numeric', 'decimal', 'float', 'float4', 'float8', 'double', 'double precision',
                'real', 'money', 'smallmoney'], true)                                               => 'number',
            in_array($t, ['bool', 'boolean'], true)                                                 => 'boolean',
            default                                                                                  => null,
        };
    }

    private static function filterValueFits(string $kind, mixed $v): bool
    {
        if (is_bool($v)) {
            return $kind !== 'date';
        }
        if (!is_scalar($v)) {
            return true;
        }
        $s = trim((string) $v);

        return match ($kind) {
            'integer' => is_int($v) || (is_float($v) && floor($v) == $v) || preg_match('/^[+-]?\d+$/', $s) === 1,
            'number'  => is_int($v) || is_float($v) || is_numeric($s),
            'boolean' => in_array(strtolower($s), ['1', '0', 't', 'f', 'true', 'false', 'y', 'n', 'yes', 'no', 'on', 'off'], true),
            'date'    => !self::isImpossibleDate($s),
            default   => true,
        };
    }

    /**
     * Data no formato AAAA-MM-DD (com hora opcional) que não existe no
     * calendário: 2026-09-31, 2026-02-30, mês 13, 25:00. Outros formatos não
     * são julgados aqui.
     */
    private static function isImpossibleDate(string $s): bool
    {
        $re = '/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ](\d{1,2}):(\d{1,2})(?::(\d{1,2})(?:[.,]\d+)?)?\s*(?:Z|[+-]\d{1,2}(?::?\d{2})?)?)?$/i';
        if (preg_match($re, $s, $m) !== 1) {
            return false;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return true;
        }
        if (($m[4] ?? '') !== '') {
            $h = (int) $m[4];
            $i = (int) $m[5];
            $sec = ($m[6] ?? '') !== '' ? (int) $m[6] : 0;
            if ($h > 24 || $i > 59 || $sec > 60 || ($h === 24 && ($i > 0 || $sec > 0))) {
                return true;
            }
        }

        return false;
    }

    /**
     * QueryException do index() causada por um valor de filtro (SQLSTATE em
     * FILTER_VALUE_SQLSTATES) → ValidationException (422). O filtro sai do
     * texto do erro, que traz o valor recusado entre aspas no PostgreSQL;
     * sem achar, o erro vai em `filters`. Outro SQLSTATE → null (sobe o 500).
     */
    protected function filterValueRejected(QueryException $e, array $filters): ?ValidationException
    {
        $state = strtoupper((string) ($e->errorInfo[0] ?? $e->getCode()));
        if (!in_array($state, static::FILTER_VALUE_SQLSTATES, true)) {
            return null;
        }

        $dbMessage = (string) ($e->errorInfo[2] ?? $e->getPrevious()?->getMessage() ?? $e->getMessage());
        $errors = [];
        foreach ($filters as $field => $conditions) {
            if (!in_array($field, $this->searchable, true) || !is_array($conditions)) {
                continue;
            }
            foreach ($conditions as $value) {
                foreach ((is_array($value) ? $value : [$value]) as $v) {
                    if (is_scalar($v) && !is_bool($v) && (string) $v !== ''
                        && str_contains($dbMessage, '"' . $v . '"')) {
                        $errors['filters.' . $field] = self::filterMessage('filter_invalid_value', (string) $field, $v);
                        continue 3;
                    }
                }
            }
        }

        return ValidationException::withMessages(
            $errors !== [] ? $errors : ['filters' => self::filterMessage('filters_invalid_value', '', '')]
        );
    }

    /**
     * Mensagem do `lang/<idioma>/rest.php`; app que só atualizou o vendor não
     * tem a chave nova — aí vale o texto em português daqui.
     */
    private static function filterMessage(string $key, string $field, mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : (string) json_encode($value);
        if (mb_strlen($text) > 60) {
            $text = mb_substr($text, 0, 60) . '…';
        }
        $replace = ['field' => $field, 'value' => $text];

        if (trans()->has('rest.' . $key)) {
            return (string) __('rest.' . $key, $replace);
        }

        $fallback = [
            'filter_invalid_date'    => 'O filtro :field recebeu ":value", que não é uma data válida.',
            'filter_invalid_integer' => 'O filtro :field recebeu ":value", que não é um número inteiro.',
            'filter_invalid_number'  => 'O filtro :field recebeu ":value", que não é um número.',
            'filter_invalid_boolean' => 'O filtro :field recebeu ":value", que não é verdadeiro ou falso (use true, false, 1 ou 0).',
            'filter_invalid_value'   => 'O filtro :field recebeu ":value", que não serve para o tipo da coluna.',
            'filters_invalid_value'  => 'Um dos filtros recebeu um valor que não serve para o tipo da coluna.',
        ][$key] ?? 'Um dos filtros recebeu um valor que não serve para o tipo da coluna.';

        return strtr($fallback, [':field' => $field, ':value' => $text]);
    }

    /** Aplica um único operador de filtro. */
    protected function applyFilter(Builder $query, string $field, string $operator, $value): void
    {
        $isNullOp  = in_array($operator, ['is null', 'is_null', 'is not null', 'is_not_null'], true);
        $isRangeOp = in_array($operator, ['between', 'in', 'not in', 'not_in'], true);

        // Mesma regra do legado: ignora valores vazios (exceto 0 / '0'),
        // mas operadores de presença/range têm semântica própria.
        if (!$isNullOp && !$isRangeOp
            && (($value === '' || $value === null || $value === []) && $value !== '0' && $value !== 0)) {
            return;
        }

        switch ($operator) {
            case '=':
            case 'eq':          $query->where($field, '=', $value); break;
            case '!=':
            case 'ne':
            case 'not':         $query->where($field, '!=', $value); break;
            case '>':
            case 'gt':          $query->where($field, '>', $value); break;
            case '>=':
            case 'gte':         $query->where($field, '>=', $value); break;
            case '<':
            case 'lt':          $query->where($field, '<', $value); break;
            case '<=':
            case 'lte':         $query->where($field, '<=', $value); break;

            case 'like':        $query->where($field, 'like', "%{$value}%"); break;
            case 'like_start':  $query->where($field, 'like', "{$value}%"); break;
            case 'like_end':    $query->where($field, 'like', "%{$value}"); break;

            // ilike portável: lower(col) like lower(?). $field é da whitelist.
            case 'ilike':       $this->whereILike($query, $field, "%{$value}%"); break;
            case 'ilike_start': $this->whereILike($query, $field, "{$value}%"); break;
            case 'ilike_end':   $this->whereILike($query, $field, "%{$value}"); break;

            case 'in':          $query->whereIn($field, (array) $value); break;
            case 'not in':
            case 'not_in':      $query->whereNotIn($field, (array) $value); break;

            case 'between':
                if (is_array($value) && count($value) === 2) {
                    $query->whereBetween($field, [$value[0], $value[1]]);
                }
                break;

            case 'is null':
            case 'is_null':     if ($value) { $query->whereNull($field); } break;
            case 'is not null':
            case 'is_not_null': if ($value) { $query->whereNotNull($field); } break;
        }
    }

    /** ilike portável (sqlite/mysql case-insensitive; pgsql via lower()). */
    protected function whereILike(Builder $query, string $field, string $pattern): void
    {
        $column = $query->getQuery()->getGrammar()->wrap($field);
        $query->whereRaw("lower({$column}) like ?", [mb_strtolower($pattern)]);
    }

    /** Itens por página efetivos (request per_page, com teto $maxPerPage). */
    protected function resolvePerPage(Request $request): int
    {
        $perPage = (int) $request->input('per_page', $this->perPage);
        if ($perPage < 1) {
            $perPage = $this->perPage;
        }
        return min($perPage, $this->maxPerPage);
    }

    /** Ordenação: sort+direction (whitelist) ou $defaultOrder. */
    protected function applyOrder(Builder $query, Request $request): void
    {
        $sort      = $request->input('sort');
        $direction = strtolower((string) $request->input('direction', 'asc'));
        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';

        if ($sort && in_array($sort, $this->sortable, true)) {
            $query->orderBy($sort, $direction);
            return;
        }

        if ($this->defaultOrder) {
            $parts = preg_split('/\s+/', trim($this->defaultOrder));
            $col   = $parts[0];
            $dir   = strtolower($parts[1] ?? 'asc');
            $query->orderBy($col, in_array($dir, ['asc', 'desc'], true) ? $dir : 'asc');
        }
    }

    // ─── Serialização ─────────────────────────────────────────────────────────

    /** Recarrega o master com o eager-load default e serializa (resposta de write). */
    protected function serializeFresh(Model $object): array
    {
        $fresh = $this->newQuery()->find($object->getKey()) ?? $object;

        return $this->outgoing($fresh, $this->showFields);
    }

    /**
     * O registro como vai na resposta: o serializeItem() (da base ou da
     * subclasse), sem as colunas que não saem ({@see RecordOutput}).
     */
    private function outgoing(Model $object, array $fields): array
    {
        RecordOutput::hide($object);

        return (array) RecordOutput::plain($this->serializeItem($object, $fields));
    }

    /**
     * Serializa um registro. $fields vazio → toArray (todos menos $hidden).
     * Com $fields → projeção, suportando 'rel.campo' (achata p/ rel_campo) e
     * alias (chave => campo). Não vaza a PK se ela estiver em $hidden.
     */
    protected function serializeItem(Model $object, array $fields): array
    {
        if ($this->appends) {
            $object->append($this->appends);
        }
        if ($this->hidden) {
            $object->makeHidden($this->hidden);
        }

        if (empty($fields)) {
            return $this->applyTransformers($this->renameDetailKeys(RecordOutput::toArray($object)), $object);
        }

        $data = [];
        foreach ($fields as $key => $field) {
            $outputKey = is_string($key) ? $key : $field;
            $outputKey = str_replace('.', '_', trim($outputKey, '{}'));

            if (in_array($field, $this->hidden, true) || RecordOutput::hidesPath($object, (string) $field)) {
                continue;
            }

            $data[$outputKey] = data_get($object, $field);
            RecordOutput::hide($data[$outputKey]);
        }

        // PK sempre presente — exceto se explicitamente escondida.
        $pk = $this->keyName();
        if (!array_key_exists($pk, $data) && !in_array($pk, $this->hidden, true)) {
            $data[$pk] = $object->getKey();
        }

        // Detalhes eager-loaded entram pela chave do JSON (a relação, ou a
        // chave dada em $details — fórum #349).
        foreach ($this->detailRelations() as $key => $relation) {
            if ($object->relationLoaded($relation)) {
                $data[$key] = RecordOutput::toArray($object->getRelation($relation));
            }
        }

        return $this->applyTransformers($data, $object);
    }

    /** Registra um transformer de campo do master. */
    public function addTransformer(string $field, callable $transformer): static
    {
        $this->transformers[$field] = $transformer;
        return $this;
    }

    /** Aplica os transformers registrados sobre o array de saída. */
    protected function applyTransformers(array $data, Model $object): array
    {
        foreach ($this->transformers as $field => $transformer) {
            if (array_key_exists($field, $data) && is_callable($transformer)) {
                $data[$field] = $transformer($data[$field], $object);
            }
        }
        return $data;
    }

    // ─── Validação ─────────────────────────────────────────────────────────────

    /**
     * Valida $data contra Model::rules($id). Lança ValidationException (→ 422)
     * em falha. Sem rules() no model, passa direto. `$except` = campos cujas
     * regras não valem aqui (a FK do mestre numa linha de detalhe).
     *
     * @param  list<string>  $except
     */
    protected function validateData(string $modelClass, array $data, $id = null, array $except = []): array
    {
        if (!method_exists($modelClass, 'rules')) {
            return $data;
        }

        $rules = array_diff_key((array) $modelClass::rules($id), array_flip($except));
        if (!$rules) {
            return $data;
        }

        $validator = validator($data, $rules);
        // Mesmo verificador dos formulários: com Multi-unidade/tenant em pool,
        // `unique` e `exists` contam só as linhas da unidade corrente (um código
        // de outra unidade não bloqueia; um id de outra unidade não vale).
        $verifier = \Mad\Form\MadValidator::presenceVerifier();
        if ($verifier !== null) {
            $validator->setPresenceVerifier($verifier);
        }

        return $validator->validate();
    }

    // ─── Hooks (override opcional na subclasse) ─────────────────────────────────

    /**
     * Autorização por ação ('index'|'show'|'store'|'update'|'destroy'). No-op
     * default, fora a API dos modelos de importação ({@see ImportTemplateRules}).
     */
    protected function authorize(string $action, Request $request): void
    {
        ImportTemplateRules::authorize($this, $action);
    }

    protected function beforeSave(Model $object, array $data): void {}
    protected function afterSave(Model $object, array $data): void {}
    protected function beforeSaveDetail(Model $master, Model $detail, string $relation, array $data): void {}
    protected function afterSaveDetail(Model $master, Model $detail, string $relation, array $data): void {}
    protected function beforeDelete(Model $object): void {}

    // ─── Helpers internos ───────────────────────────────────────────────────────

    /** Instância nova do model. */
    protected function newModel(): Model
    {
        $class = $this->model;
        return new $class();
    }

    /** Nome da PK do recurso (override $primaryKey ou deriva do model). */
    protected function keyName(): string
    {
        return $this->primaryKey ?? $this->newModel()->getKeyName();
    }

    /** Nome da PK de um model arbitrário (detail). */
    protected function keyOf(string $modelClass): string
    {
        return (new $modelClass())->getKeyName();
    }

    /** Conexão do model (null → default das conexões configuradas). */
    protected function connectionName(): ?string
    {
        return $this->newModel()->getConnectionName();
    }

    /** Resolve a relação hasMany pelo nome (valida que é hasMany). */
    /**
     * `$details` como [chave do JSON => relação]. Na lista (['items']) a chave
     * é o próprio nome da relação; com chave (['itens' => 'items'], fórum
     * #349), a chave dada.
     *
     * @return array<string, string>
     */
    protected function detailRelations(): array
    {
        $out = [];
        foreach ($this->details as $key => $relation) {
            $relation = (string) $relation;
            if ($relation === '') {
                continue;
            }
            $out[is_string($key) && $key !== '' ? $key : $relation] = $relation;
        }

        return $out;
    }

    /**
     * Saída sem projeção (toArray): a relação vem com o nome do Eloquent (em
     * snake_case, por padrão). Detalhe com chave própria em $details passa a
     * sair nessa chave; os demais ficam como sempre.
     */
    private function renameDetailKeys(array $data): array
    {
        foreach ($this->detailRelations() as $key => $relation) {
            if ($key === $relation) {
                continue;
            }
            foreach ([$relation, \Illuminate\Support\Str::snake($relation)] as $natural) {
                if (array_key_exists($natural, $data)) {
                    $data[$key] = $data[$natural];
                    unset($data[$natural]);
                    break;
                }
            }
        }

        return $data;
    }

    protected function relation(Model $object, string $name): HasMany
    {
        $relation = $object->{$name}();
        if (!$relation instanceof HasMany) {
            throw new \LogicException(static::class . ": detalhe '{$name}' deve ser uma relação hasMany.");
        }
        return $relation;
    }

    /**
     * Id do recurso a partir da rota (último parâmetro da rota do apiResource)
     * ou, em fallback, do corpo/query pela PK.
     */
    protected function resolveId(Request $request)
    {
        $params = $request->route() ? $request->route()->parameters() : [];
        if ($params) {
            return end($params);
        }
        return $request->input($this->keyName());
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['error' => 'Resource not found'], 404);
    }
}
