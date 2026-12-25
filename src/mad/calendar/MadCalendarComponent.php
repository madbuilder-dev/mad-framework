<?php
namespace Mad\Calendar;

use Mad\Component\MadComponent;
use Illuminate\Support\Facades\DB;
use Mad\Database\QuerySource;
use Mad\Filters\MadFilterable;
use Mad\Filters\MadFiltersTrait;
use Mad\Http\MadResponse;
use Mad\Ui\MadMessage;
use Mad\Ui\MadToast;
use Mad\View\MadBlade;

/**
 * MadCalendarComponent — calendario reativo Blade-first.
 *
 * Subclass declara behaviors (hooks) e a config inteira mora no Blade via
 * <mad-calendar model="..." title-field="..." start-field="..." ...>.
 *
 * ┌─ Como usar — caso minimo (auto-query) ──────────────────────────────────┐
 * │                                                                         │
 * │  class AgendaCalendar extends MadCalendarComponent {}                   │
 * │                                                                         │
 * │  // agenda-calendar.blade.php                                           │
 * │  <mad-calendar                                                          │
 * │      model="Evento" database="business"                                  │
 * │      title-field="titulo" start-field="data_inicio" end-field="data_fim"│
 * │      color-field="cor" default-view="agendaWeek" editable               │
 * │      event-form="EventoForm"                                            │
 * │      period-type="date-range" date-field="data_inicio" remember-filters/>│
 * │                                                                         │
 * └─────────────────────────────────────────────────────────────────────────┘
 *
 * `event-form="EventoForm"` liga o formulário dos eventos num atributo só:
 * clique no evento → EventoForm::onEdit({id}); clique em horário vazio →
 * EventoForm::onCreate({date}); botão "Novo" na toolbar. `click-target` /
 * `day-click-target` explícitos continuam valendo e ganham do `event-form`.
 *
 * Subclass adiciona PHP somente pra:
 *   - onSearch()              — busca custom (id-or-text, regras de negocio)
 *   - buildQuery()            — filtros derivados de props publicas (mount)
 *   - mapEvent()              — composicao custom de titulo/cor/payload
 *   - loadEvents()            — fonte de eventos custom (sem auto-query)
 *   - beforeEventUpdate()     — autorizar/bloquear drag/resize
 *   - afterEventUpdate()      — auditoria pos-save
 *   - onEventClick/DayClick/SlotClick — override total dos callbacks
 *   - onLimpar()              — limpar props publicas extras
 */
abstract class MadCalendarComponent extends MadComponent implements MadFilterable
{
    use MadFiltersTrait;

    // ── Wrapper default ──────────────────────────────────────────────────
    protected static string $wrapper = self::INTERNAL;

    // ── Data source ──────────────────────────────────────────────────────

    protected string $model       = '';
    protected string $database    = '';
    protected string $idField     = 'id';
    protected string $titleField  = 'title';
    protected string $startField  = 'start';
    protected string $endField    = 'end';
    protected string $colorField  = '';
    /** Coluna do model de evento com FK pro recurso. Emitida como `resourceId` no JSON do FullCalendar. */
    protected string $resourceField = '';
    /** Coluna booleana — evento dia inteiro. Emitida como `allDay` no JSON. */
    protected string $allDayField   = '';
    /** Coluna booleana — sobrescreve `editable` por evento. Emitida como `editable` no JSON. */
    protected string $editableField = '';
    protected string $color       = '#3b82f6';
    /** JSON: {"field":"tipo","map":{"A":"#3b82f6","B":"#f59e0b"}} */
    protected string $colorMap    = '';
    /** CSV de campos extras serializados no payload do evento. */
    protected string $extraFields = '';
    protected string $orderBy     = '';
    /** Escape hatch — bypass auto-query. Quando vazio, MadCalendarComponent fabrica URL apontando pra ::getEvents(). */
    protected string $eventsUrl   = '';

    // ── View / periodo ───────────────────────────────────────────────────

    protected string $defaultView    = 'dayGridMonth';
    protected string $timeRange      = '00:00-24:00';
    protected string $enableDays     = '0,1,2,3,4,5,6';
    protected bool   $noWeekend      = false;
    protected string $locale         = 'pt-br';
    protected string $currentDate    = '';
    protected string $slotDuration   = '01:00';
    protected int    $numDays        = 4;

    // ── Display ──────────────────────────────────────────────────────────

    protected int    $height         = 0;
    protected bool   $fullHeight     = false;
    protected string $calendarId     = '';
    protected string $header         = '';
    /** Pass-through de opcoes FullCalendar (JSON ou array). Ex: '{"slotDuration":"00:30:00","nowIndicator":true}'. */
    protected string $extraOptions   = '';

    // ── Editing / drag-drop ──────────────────────────────────────────────

    protected bool   $editable        = false;
    protected bool   $noDragging      = false;
    protected bool   $noResizing      = false;
    protected bool   $autoUpdate      = true;
    protected string $confirmUpdate   = '';

    // ── Click / callbacks ────────────────────────────────────────────────

    protected string $clickTarget        = '';
    protected string $clickTargetMode    = '';
    protected string $dayClickTarget     = '';
    protected string $slotClickTarget    = '';
    /**
     * Formulário dos eventos (classe em gaveta/modal). Atalho para os três
     * cliques — ver docblock da classe. Vazio = calendário só de visualização.
     */
    protected string $eventForm          = '';
    protected string $eventUpdateMethod  = 'onEventUpdate';
    protected string $dayClickMethod     = 'onDayClick';
    protected string $eventClickMethod   = 'onEventClick';
    protected string $slotClickMethod    = 'onSlotClick';

    // ── Popover ──────────────────────────────────────────────────────────

    protected string $popoverTitle   = '';
    protected string $popoverContent = '';
    protected string $popoverTrigger = 'hover';
    /**
     * Dica do bloco do evento (fw#525): campo ou template (`{paciente->nome} · {obs}`)
     * mostrado ao passar o mouse. Sem ela vale o popover-title/-content e, sem
     * eles, o título do evento — o bloco estreito da Semana corta o texto.
     */
    protected string $tooltipField   = '';
    /** Quais das máscaras acima foram escritas na tag (preenchido pelo compilador). */
    protected string $tipMasks       = '';

    // ── Resource timeline ────────────────────────────────────────────────

    protected string $resourceModel       = '';
    protected string $resourceDatabase    = '';
    protected string $resourceIdField     = 'id';
    protected string $resourceTitleField  = 'name';
    protected string $resourceColorField  = '';
    protected string $resourceLabel       = 'Recurso';
    protected string $resourceOrderBy     = '';

    // ── MadFiltersTrait — props esperadas pelo trait ────────────────────

    protected string $periodType            = 'none';
    protected string $dateField             = '';
    protected array  $periodFields          = ['mes' => 'mes', 'ano' => 'ano'];
    protected bool   $defaultToCurrentPeriod = false;
    protected bool   $usePresets            = false;
    protected bool   $rememberFilters       = false;
    protected bool   $applyUnitFilter       = false;
    protected string $unitField             = 'unit_id';
    protected array  $unitFields            = [];
    protected array  $skipAutoFilter        = [];
    protected bool   $autoMergeDashFilters  = true;

    // Auto-discovery de props publicas como Filter segue o default do trait —
    // mesmo contrato de Kanban/Listagem/Dashboard (prop publica = coluna).
    // Props de state que nao sao coluna (negociacaoId etc) sao ignoradas pelo
    // guard modelHasColumn() em applyAutoFilters(); pra colisao real de nome,
    // use $skipAutoFilter. buildQuery() passa o FQCN resolvido pro guard
    // funcionar com short-names ('TesteEvento' → App\Models\TesteEvento).

    // ── Inline config (vinda do MadCalendarCompiler) ─────────────────────

    /**
     * Config extraida do <mad-calendar> declarativo.
     * Estrutura: ['toolbar' => 'base64', 'popover' => 'base64',
     *             'resource' => [...], 'filter' => [[...], ...],
     *             'resourceFilter' => [[...], ...]]
     */
    protected ?array $_inlineConfig = null;


    /** Indica se _renderInlineCalendar ja rodou (evita dupla aplicacao). */
    private bool $_configApplied = false;

    /** Snapshot de defaults capturado pre-render — pra reset entre blocos. */
    private array $_capturedDefaults = [];
    private bool  $_defaultsCaptured = false;

    /** Props que o compiler pode setar. Reset entre blocos do showcase. */
    private const COMPILER_ATTRS = [
        'model', 'database', 'idField', 'titleField', 'startField', 'endField',
        'colorField', 'resourceField', 'allDayField', 'editableField', 'color', 'colorMap', 'extraFields', 'orderBy', 'eventsUrl',
        'defaultView', 'timeRange', 'enableDays', 'noWeekend', 'locale', 'currentDate',
        'slotDuration', 'numDays', 'height', 'fullHeight', 'calendarId', 'header', 'extraOptions',
        'editable', 'noDragging', 'noResizing', 'autoUpdate', 'confirmUpdate',
        'clickTarget', 'clickTargetMode', 'dayClickTarget', 'slotClickTarget', 'eventForm',
        'eventUpdateMethod', 'dayClickMethod', 'eventClickMethod', 'slotClickMethod',
        'popoverTitle', 'popoverContent', 'popoverTrigger', 'tooltipField', 'tipMasks',
        'resourceModel', 'resourceDatabase', 'resourceIdField', 'resourceTitleField',
        'resourceColorField', 'resourceLabel', 'resourceOrderBy',
        'periodType', 'dateField', 'periodFields', 'rememberFilters',
        'defaultToCurrentPeriod', 'usePresets', 'applyUnitFilter', 'unitField', 'unitFields',
    ];

    /** HTML gerado do calendario — protected pra NAO virar bindable. */
    protected string $calendar = '';

    // ── Lifecycle ────────────────────────────────────────────────────────

    public function mount(array $params = []): void
    {
        $this->_initFiltersForm();
        if ($this->defaultToCurrentPeriod && $this->mes === '' && $this->ano === '') {
            $this->mes = date('m');
            $this->ano = date('Y');
        }
        $this->loadFilterSession();
        $req = array_merge($_GET ?? [], $_POST ?? []);
        $this->_hydrateOpenFilters($req, $params);
        $this->syncFormFields();
    }

    public function updated(string $prop, mixed $value): void
    {
        parent::updated($prop, $value);
        $this->_filtersUpdatedHook($prop, $value);
    }

    /**
     * Restaura config do <mad-calendar> em toda requisicao AJAX.
     *
     * Props de config (model, startField, etc) sao protected — nao serializam
     * no mad_state. Sem essa restauracao, actions como onEventUpdate enxergam
     * defaults vazios e respondem que o arrastar nao esta habilitado.
     */
    public function hydrate(): void
    {
        parent::hydrate();
        $this->_restoreConfigFromSession();
    }

    /**
     * Hook do MadFiltersTrait — re-renderiza o wrapper.
     *
     * Wrapper novo = Alpine init = calendar reconstruido = fetch eventos fresh.
     * Filtros aplicados via session no endpoint static getEvents().
     */
    protected function applyFiltersChanged(): void
    {
        $this->saveFilterSession();
        if (method_exists($this, 'forceFullRender')) {
            $this->forceFullRender();
        }
    }

    // ── Hooks query / mapeamento (override-able) ─────────────────────────

    /**
     * Hook: subclasse declara onSearch(?\Illuminate\Database\Eloquent\Builder $q)
     * e aplica $q->where(...) — chamado por buildQuery via _applyOnSearch (builder-native).
     * O contrato da grid — onSearch() SEM argumento montando $searchQuery — também
     * vale: é o que o stub do calendário gerado pela plataforma escreve.
     */

    /**
     * Filtro dos eventos montado por um `onSearch()` sem argumento:
     * closure fn(Builder $q). Mesmo contrato da MadDataGrid. Não serializada
     * (não é pública) — refeita a cada consulta.
     * @var callable|null
     */
    protected $searchQuery = null;

    /**
     * Builder dos eventos. Ordem aplicada no recordsFromQuery:
     * <mad-calendar-filter> fixos → viewport → onSearch → período/unit/auto-filters (trait).
     */
    protected function buildQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $modelClass = $this->_resolveModelClass($this->model);
        $q     = $modelClass::query();
        $model = $this->model !== '' ? $modelClass : null;

        // 1. <mad-calendar-filter> fixos
        $this->_applyRowsToQuery($q, $this->_inlineConfig['filter'] ?? []);

        // 2. Viewport (start/end do FullCalendar) — normalizado pro formato naive.
        $start = self::_viewportStamp((string) ($_GET['start'] ?? ''), ' 00:00:00');
        $end   = self::_viewportStamp((string) ($_GET['end']   ?? ''), ' 23:59:59');
        $endCol = $this->_endColumn();
        if ($endCol !== '' && $this->startField !== '') {
            // Com coluna de fim: o evento que SOBREPÕE a janela (fw#414). Antes
            // era início >= janela e fim <= janela — o recesso de 22/12 a 05/01
            // sumia em janeiro, e o fim vazio (marco de um dia) sumia sempre.
            // Fim vazio = evento de um dia, pelo início. O fim compara pelo dia
            // (coluna `date` contra '… 00:00:00' falha como texto no SQLite).
            $sf = $this->startField;
            if ($end !== '') {
                $q->where($sf, '<=', $end);
            }
            if ($start !== '') {
                $day = substr($start, 0, 10);
                $q->where(function ($w) use ($endCol, $sf, $start, $day) {
                    $w->where($endCol, '>=', $day)
                      ->orWhere(function ($n) use ($endCol, $sf, $start) {
                          $n->whereNull($endCol)->where($sf, '>=', $start);
                      });
                });
            }
        } elseif ($this->startField !== '') {
            if ($start !== '') {
                $q->where($this->startField, '>=', $start);
            }
            if ($end !== '') {
                $q->where($this->startField, '<=', $end);
            }
        }

        // 3. onSearch hook (builder-native ou bridge legado) + a closure
        //    $searchQuery que um onSearch() sem argumento monta (stub gerado).
        $this->_applyOnSearch($q, $model);
        $this->_applySearchQuery($q);

        // 4. trait — período + unit + auto-filters.
        $this->applyPeriodoToQuery($q, $model);
        $this->applyUnitToQuery($q, $model);
        $this->applyAutoFiltersToQuery($q, $model);

        return $q;
    }

    /**
     * Aplica a closure `$this->searchQuery` que um `onSearch()` sem argumento
     * montou — o stub do calendário gerado escreve os filtros da busca ali,
     * igual à listagem. Antes só a MadDataGrid a aplicava: no calendário a
     * busca era ignorada e todos os eventos apareciam.
     */
    private function _applySearchQuery($q): void
    {
        if (!is_callable($this->searchQuery)) {
            return;
        }
        try {
            ($this->searchQuery)($q);
        } catch (\Throwable $e) {
            // Mesma política do _applyOnSearch: a tela não cai, mas a agenda
            // também não mostra evento sem o recorte da busca (fw#628).
            $this->_failClosedOnSearch($q, $e);
        }
    }

    /** Aplica rows declarativas (field/op/value/value2) num builder — between/in/null. */
    protected function _applyRowsToQuery($q, $rows): void
    {
        if (!is_array($rows)) return;
        foreach ($rows as $f) {
            if (!is_array($f)) continue;
            $field = (string) ($f['field'] ?? '');
            if ($field === '') continue;
            $op     = strtolower((string) ($f['op'] ?? '='));
            $value  = $f['value']  ?? null;
            $value2 = $f['value2'] ?? null;
            if ($value === 'null' && in_array($op, ['is', 'is not'], true)) {
                $value = null;
            }

            if (str_contains($op, 'between') && $value2 !== null && $value2 !== '') {
                $q->whereBetween($field, [$value, $value2]);
            } elseif (in_array($op, ['is', 'is not'], true) && $value === null) {
                $op === 'is' ? $q->whereNull($field) : $q->whereNotNull($field);
            } elseif ($op === 'in' && is_array($value)) {
                $q->whereIn($field, $value);
            } else {
                $q->where($field, $op === '!=' ? '<>' : $op, $value);
            }
        }
    }

    /**
     * Normaliza stamp de viewport do FullCalendar pro formato naive do banco.
     * Date-only ganha o sufixo ($suffix); datetime ISO vira 'Y-m-d H:i:s'
     * (troca o 'T' por espaço e poda offset/Z — o banco guarda hora local).
     */
    private static function _viewportStamp(string $v, string $suffix): string
    {
        if ($v === '') {
            return '';
        }
        $v = str_replace('T', ' ', trim($v));
        $v = preg_replace('/(?:Z|[+-]\d{2}:?\d{2})$/', '', $v);
        return strlen($v) > 10 ? $v : $v . $suffix;
    }

    /**
     * Mapeia um registro (model Eloquent) para o array de evento consumido
     * pelo FullCalendar. Override pra composicao custom de titulo/cor.
     */
    protected function mapEvent(object $r): array
    {
        $event = [
            'id'    => (string) $this->_resolvePath($r, $this->idField),
            'title' => (string) $this->_resolveFieldOrTemplate($r, $this->titleField),
            'start' => $this->_normalizeDateTime((string) ($this->_resolvePath($r, $this->startField) ?? '')),
        ];
        // Início só com data (coluna `date`, texto AAAA-MM-DD) sem all-day-field
        // (fw#408): saía como horário 00:00 e sumia na Semana/Dia (fora do
        // horário visível). Vira evento de dia inteiro, na faixa do topo.
        $dateOnly = $this->allDayField === '' && $this->_isDateOnly($r, $this->startField, $event['start']);
        if ($dateOnly) {
            $event['start']  = substr($event['start'], 0, 10);
            $event['allDay'] = true;
        }
        if (($endCol = $this->_endColumn()) !== '') {
            $endVal = $this->_resolvePath($r, $endCol);
            if ($endVal !== null && $endVal !== '') {
                $event['end'] = $this->_normalizeDateTime((string) $endVal);
                if ($dateOnly) {
                    $event['end'] = substr($event['end'], 0, 10);
                }
            }
        }

        // Dica do bloco (fw#505 / fw#525): resolvida por registro aqui — o
        // navegador não tem os campos do registro para montar o template.
        if ($this->tooltipField !== '') {
            $tip = trim((string) $this->_resolveFieldOrTemplate($r, $this->tooltipField));
            if ($tip !== '') $event['tooltip'] = $tip;
        }
        if ($this->popoverTitle !== '') {
            $event['popoverTitle'] = (string) $this->_resolveFieldOrTemplate($r, $this->popoverTitle);
        }
        if ($this->popoverContent !== '') {
            $event['popoverContent'] = (string) $this->_resolveFieldOrTemplate($r, $this->popoverContent);
        }
        if (($tipHtml = $this->_eventTipHtml($r, $event)) !== '') {
            $event['madTipHtml'] = $tipHtml;
        }

        // Cor: colorField > colorMap > fallback $color
        $color = '';
        if ($this->colorField !== '') {
            $color = (string) $this->_resolveFieldOrTemplate($r, $this->colorField);
        }
        if ($color === '' && $this->colorMap !== '') {
            $map = json_decode($this->colorMap, true);
            if (is_array($map) && !empty($map['field']) && !empty($map['map'])) {
                $key = (string) ($this->_resolvePath($r, $map['field']) ?? '');
                if (isset($map['map'][$key])) {
                    $color = (string) $map['map'][$key];
                }
            }
        }
        if ($color === '') $color = $this->color;
        if ($color !== '') $event['color'] = $color;

        // Resource FK → resourceId (key magic do FullCalendar resource timeline)
        if ($this->resourceField !== '') {
            $rid = $this->_resolvePath($r, $this->resourceField);
            if ($rid !== null && $rid !== '') {
                $event['resourceId'] = (string) $rid;
            }
        }

        // All-day flag → allDay
        if ($this->allDayField !== '') {
            $v = $this->_resolvePath($r, $this->allDayField);
            if ($v !== null) {
                $event['allDay'] = $this->_truthy($v);
            }
        }

        // Fim de evento de dia inteiro numa coluna `date`: o FullCalendar trata o
        // `end` como EXCLUSIVO, e a atividade de 03/11 a 07/11 aparecia de 03 a
        // 06. O feed manda o dia seguinte; a volta do arrasto desfaz
        // ({@see _storedAllDayEnd}). Início = fim continua um dia só.
        if (!empty($event['allDay']) && isset($event['end']) && $endCol !== ''
            && $this->_isDateOnly($r, $endCol, $event['end'])) {
            $event['end'] = self::_shiftDay(substr($event['end'], 0, 10), 1);
        }

        // Per-event editable override → editable
        if ($this->editableField !== '') {
            $v = $this->_resolvePath($r, $this->editableField);
            if ($v !== null) {
                $event['editable'] = $this->_truthy($v);
            }
        }

        // Extra fields
        if ($this->extraFields !== '') {
            foreach (array_map('trim', explode(',', $this->extraFields)) as $path) {
                if ($path === '') continue;
                $key = str_replace('.', '_', $path);
                // A dica formatada só sai da máscara escrita na tela.
                if ($key === 'madTipHtml' || $key === 'extendedProps') continue;
                $val = $this->_resolvePath($r, $path);
                // `url` vira o link do evento: caminho do app ou endereço da web.
                if ($key === 'url' && (!is_scalar($val) || !\Mad\View\TreeMenuTemplate::safeUrl((string) $val))) continue;
                $event[$key] = $val;
            }
        }

        return $event;
    }

    /**
     * A dica do evento com a formatação escrita na máscara e os campos como
     * texto. Vazio quando a máscara não tem tag: vale o texto de `tooltip` ou
     * do popover, na mesma ordem em que o navegador os lê.
     */
    private function _eventTipHtml(object $r, array $event): string
    {
        $props = isset($event['tooltip']) ? ['tooltipField' => 'tooltip'] : ['popoverTitle' => 'popoverTitle', 'popoverContent' => 'popoverContent'];
        $parts = [];
        $rich  = false;
        foreach ($props as $prop => $key) {
            $text = (string) ($event[$key] ?? '');
            if (trim($text) === '') continue;
            $html = '';
            if ($this->_tipMaskIsLiteral($prop)) {
                $render = $this->_usesModelRender($r, $this->{$prop});
                $html   = \Mad\Support\MadTip::fromMask($this->{$prop}, fn (string $token): string => $this->_resolveTemplateToken($r, $token, $render));
            }
            $rich    = $rich || $html !== '';
            $parts[] = $html !== '' ? $html : \Mad\Support\MadTip::data($text);
        }

        return $rich ? trim(implode("\n", $parts)) : '';
    }

    /** A máscara foi escrita na tag ou é o valor da propriedade na classe? */
    private function _tipMaskIsLiteral(string $prop): bool
    {
        return in_array($prop, explode(',', $this->tipMasks), true)
            || ((new \ReflectionClass($this))->getDefaultProperties()[$prop] ?? null) === $this->{$prop};
    }

    /**
     * Carrega eventos. Default: query Eloquent do $model (via buildQuery).
     * Override pra fontes custom (array hard-coded, multiplas tabelas, etc).
     */
    protected function loadEvents(string $start = '', string $end = ''): array
    {
        if ($this->model === '') {
            return [];
        }
        $order   = $this->orderBy !== '' ? $this->orderBy : $this->startField;
        $records = QuerySource::recordsFromQuery($this->buildQuery(), $order ?: null);
        $events = [];
        foreach ($records as $r) {
            $events[] = $this->mapEvent($r);
        }
        return $events;
    }

    /**
     * Carrega recursos (resource-timeline). Default: query Eloquent do resourceModel.
     * Subclass pode override pra retornar array hardcoded (sem resourceModel).
     */
    protected function loadResources(): array
    {
        $rcls = $this->resourceModel !== ''
            ? $this->_resolveModelClass($this->resourceModel)
            : $this->_resourceModelFromFk();
        if ($rcls === '') {
            return [];
        }
        $rq   = $rcls::query();
        $this->_applyRowsToQuery($rq, $this->_inlineConfig['resourceFilter'] ?? []);
        $records = QuerySource::recordsFromQuery($rq, $this->resourceOrderBy ?: null);
        $resources = [];
        foreach ($records as $r) {
            $resources[] = $this->mapResource($r);
        }
        return $resources;
    }

    /**
     * Tabela dos recursos a partir da FK de `resource-field` (fórum #530).
     *
     * A seção "Resource Timeline" do painel grava só a coluna do evento que liga
     * ao recurso (`sala_id`) e as colunas do recurso — não o model. O model sai
     * da ligação `belongsTo` que o model do evento declara para essa coluna: a
     * de nome convencional (`sala_id` → `sala()`) primeiro, depois qualquer
     * outra com a mesma chave. Só são chamados métodos públicos que declaram
     * retorno `BelongsTo` (o que o gerador escreve); um método qualquer do model
     * nunca roda. Sem ligação, devolve '' e a agenda abre como calendário comum.
     *
     * Quando `resource-id-field` ficou no padrão (`id`) e a ligação aponta para
     * outra chave do recurso, a chave da ligação vale — é ela que casa com o
     * `resourceId` dos eventos.
     */
    protected function _resourceModelFromFk(): string
    {
        $field = trim($this->resourceField);
        if ($field === '' || $this->model === '' || preg_match('/[^A-Za-z0-9_]/', $field)) {
            return '';
        }
        $cls = $this->_resolveModelClass($this->model);
        if (!class_exists($cls) || !is_subclass_of($cls, \Illuminate\Database\Eloquent\Model::class)) {
            return '';
        }

        $conventional = \Illuminate\Support\Str::camel(str_ends_with($field, '_id') ? substr($field, 0, -3) : $field);
        $names = [];
        foreach ((new \ReflectionClass($cls))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->isStatic() || $m->getNumberOfRequiredParameters() > 0) {
                continue;
            }
            $type = $m->getReturnType();
            if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()
                || !is_a($type->getName(), \Illuminate\Database\Eloquent\Relations\BelongsTo::class, true)
                || is_a($type->getName(), \Illuminate\Database\Eloquent\Relations\MorphTo::class, true)) {
                continue;
            }
            $names[] = $m->getName();
        }
        usort($names, fn ($a, $b) => (int) ($b === $conventional) <=> (int) ($a === $conventional));

        try {
            $instance = new $cls();
        } catch (\Throwable $e) {
            return '';
        }
        foreach ($names as $name) {
            try {
                $rel = $instance->{$name}();
            } catch (\Throwable $e) {
                continue;
            }
            if (!$rel instanceof \Illuminate\Database\Eloquent\Relations\BelongsTo
                || $rel instanceof \Illuminate\Database\Eloquent\Relations\MorphTo
                || $rel->getForeignKeyName() !== $field) {
                continue;
            }
            if ($this->resourceIdField === 'id' && $rel->getOwnerKeyName() !== '') {
                $this->resourceIdField = $rel->getOwnerKeyName();
            }

            return get_class($rel->getRelated());
        }

        return '';
    }

    /**
     * Mapeia um registro do resourceModel para a linha do resource-timeline.
     * Irmã de mapEvent() — override pra composicao custom.
     *
     * Titulo e cor passam pelo MESMO resolvedor de titleField/colorField do
     * evento: o painel oferece mascara multi-atributo ("{nome} - andar {andar}")
     * e caminho de relacao ("setor.nome") para o recurso tambem. O acesso direto
     * `$r->{$campo}` devolvia NULL na mascara e a linha aparecia SEM nome na
     * timeline — sem erro, sem log.
     */
    protected function mapResource(object $r): array
    {
        $entry = [
            'id'    => (string) ($this->_resolvePath($r, $this->resourceIdField) ?? ''),
            'title' => $this->_resolveFieldOrTemplate($r, $this->resourceTitleField),
        ];
        if ($this->resourceColorField !== '') {
            $cor = $this->_resolveFieldOrTemplate($r, $this->resourceColorField);
            if ($cor !== '') $entry['color'] = $cor;
        }
        return $entry;
    }

    // ── Hooks de interacao (drag/resize/click) ───────────────────────────

    /**
     * Pre-hook do auto-update. Retornar false cancela o save.
     */
    protected function beforeEventUpdate(int|string $id, string $start, string $end): bool
    {
        return true;
    }

    /**
     * Pos-hook do auto-update. Override pra auditoria/log.
     */
    protected function afterEventUpdate(int|string $id, string $oldStart, string $oldEnd, string $newStart, string $newEnd): void
    {
        // No-op default.
    }

    /**
     * Drag ou resize do evento. Default: grava no banco se autoUpdate=true.
     *
     * O id vem do navegador. A busca é pela consulta da própria agenda
     * (_visibleRecord): só se move evento que ela mostra a quem está logado —
     * com `find()`, uma requisição com a chave de um evento de outro dono, de
     * outra unidade, passava por cima do `<mad-calendar-filter>` e do
     * `onSearch()`. Evento de fora: nada é gravado, os ganchos
     * (beforeEventUpdate/afterEventUpdate) não são chamados e a resposta não
     * leva nada dele.
     */
    public function onEventUpdate(string $id, string $start, string $end): MadResponse
    {
        if (!$this->autoUpdate || $this->model === '') {
            return MadToast::info(mad_t('mad.calendar_drag_off'));
        }
        // PK de texto (UUID/ULID/codigo) tem que chegar inteira na busca:
        // `(int) '0198f1e2-...'` virava 0 e o drag salvava no registro errado
        // (ou em nenhum). Inteiro continua inteiro — caminho de sempre.
        $recKey = ctype_digit($id) ? (int) $id : $id;

        try {
            $rec = $this->_visibleRecord($recKey);
        } catch (\Throwable $e) {
            return MadMessage::error(mad_t('mad.ui.error'), \Mad\Ui\MadUserError::message($e, mad_t('mad.error.save_failed'), static::class . '::onEventUpdate'));
        }
        if (!$rec) {
            return $this->_eventUpdateRefused('mad.calendar_event_gone');
        }
        $endCol = $this->_endColumn();
        $end    = $this->_storedAllDayEnd($rec, $endCol, $start, $end);
        if (!$this->beforeEventUpdate($recKey, $start, $end)) {
            return $this->_eventUpdateRefused('mad.calendar_update_refused');
        }

        try {
            $oldStart = (string) ($rec->{$this->startField} ?? '');
            $oldEnd   = $endCol !== '' ? (string) ($rec->{$endCol} ?? '') : '';
            $saved    = true;
            // Transação na conexão REAL do model (a do `database` pode ser outra).
            $conn = method_exists($rec, 'getConnectionName') ? $rec->getConnectionName() : null;
            DB::connection($conn ?: ($this->database !== '' ? $this->database : $this->_filtersDb()))
                ->transaction(function () use ($rec, $start, $end, $endCol, &$saved) {
                    if ($this->startField !== '') $rec->{$this->startField} = $start;
                    if ($endCol           !== '') $rec->{$endCol}           = $end;
                    // save() devolve false quando o Model recusa (evento `saving`).
                    $saved = $rec->save() !== false;
                });
            if (!$saved) {
                return $this->_eventUpdateRefused('mad.calendar_update_refused');
            }

            $this->afterEventUpdate($recKey, $oldStart, $oldEnd, $start, $end);

            return MadToast::success('Atualizado');
        } catch (\Throwable $e) {
            return MadMessage::error(mad_t('mad.ui.error'), \Mad\Ui\MadUserError::message($e, mad_t('mad.error.save_failed'), static::class . '::onEventUpdate'));
        }
    }

    /**
     * Fim que vai para a coluna, vindo do arrasto/redimensionamento.
     *
     * Evento de dia inteiro: o navegador manda o fim EXCLUSIVO (meia-noite do
     * dia seguinte ao último). Numa coluna `date` isso gravava um dia a mais;
     * aqui volta ao último dia do evento. Coluna com horário fica como veio.
     */
    protected function _storedAllDayEnd(object $rec, string $endCol, string $start, string $end): string
    {
        if ($endCol === '' || !preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T]00:00(?::00)?)?$/', trim($end), $m)) {
            return $end;
        }
        $old = (string) ($rec instanceof \Illuminate\Database\Eloquent\Model ? ($rec->getAttributes()[$endCol] ?? '') : ($rec->{$endCol} ?? ''));
        if (!$this->_isDateOnly($rec, $endCol, $old)) {
            return $end;
        }
        $startDay = substr(trim($start), 0, 10);

        return $m[1] > $startDay ? self::_shiftDay($m[1], -1) : $m[1];
    }

    private static function _shiftDay(string $day, int $delta): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        return $d ? $d->modify(($delta >= 0 ? '+' : '') . $delta . ' day')->format('Y-m-d') : $day;
    }

    /**
     * Arrastar que não valeu: avisa e redesenha a agenda, para o evento voltar
     * ao lugar (o navegador já o tinha movido na tela) ou sumir, se não é dela.
     */
    private function _eventUpdateRefused(string $key): MadResponse
    {
        $response = MadToast::warning(mad_t($key));
        if ($this->calendarId !== '') {
            return $response->refetchCalendar($this->calendarId);
        }
        $this->forceFullRender();

        return $response;
    }

    /**
     * O evento `$id`, se for um que ESTA agenda mostra a quem está logado.
     *
     * O que restringe a agenda a um dono, a uma situação, a uma unidade é a
     * CONSULTA dela: os `<mad-calendar-filter>` do Blade, o `onSearch()`, o
     * filtro por unidade, os recortes do Model. A busca aqui é essa mesma
     * consulta (`buildQuery()`), mais a chave — e sem a janela visível
     * (`start`/`end` do FullCalendar), que diz o que está na tela agora, não o
     * que é da agenda.
     *
     * Duas passadas, como na listagem: com os filtros que o usuário tem na
     * tela e, se não achar, sem eles. Período e filtros da tela só ESTREITAM a
     * consulta — um filtro digitado e ainda não aplicado viaja em toda
     * requisição e esconderia um evento que continua na tela. O recorte fixo
     * vale nas duas; o que é contexto da tela e não filtro do usuário vai em
     * `$notFilterProps` e também fica.
     */
    protected function _visibleRecord(int|string $id): ?object
    {
        if ($this->model === '') {
            return null;
        }

        return $this->_eventByKey($id)
            ?? $this->_withoutUserFilters(fn () => $this->_eventByKey($id));
    }

    /** A consulta dos eventos (a mesma do feed), sem a janela visível, restrita a uma chave. */
    private function _eventByKey(int|string $id): ?object
    {
        $get = $_GET;
        unset($_GET['start'], $_GET['end']);
        try {
            $q = $this->buildQuery();
        } finally {
            $_GET = $get;
        }
        // A chave que o navegador tem é a do `id-field` (o `id` do evento).
        $key = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $this->idField) === 1
            ? $this->idField
            : $q->getModel()->getKeyName();

        return $q->where($q->getModel()->qualifyColumn($key), '=', $id)->first();
    }

    /**
     * Roda `$fn` com os filtros do USUÁRIO em branco — período e filtros da
     * tela (props e campos do bloco de filtros) — e devolve tudo como estava.
     * O que a tela fixa (`<mad-calendar-filter>`, `onSearch()`, unidade,
     * contexto em `$notFilterProps`) fica.
     */
    private function _withoutUserFilters(callable $fn): mixed
    {
        $saved = [];
        foreach (array_merge(['mes', 'ano', 'dtIni', 'dtFim', 'preset'], $this->_clientFilterProps()) as $name) {
            $saved[$name] = $this->$name;
            $this->$name  = is_array($this->$name) ? [] : '';
        }
        $form   = (isset($this->form) && $this->form instanceof \Mad\Form\MadForm) ? $this->form : null;
        $fields = $form?->fields;
        if ($form !== null) {
            // As chaves ficam (o onSearch lê `$data->campo`); só os valores saem.
            // O fill([]) não muda campo nenhum: só descarta o getData() em cache.
            // O campo do filtro trancado fica com o valor, como a propriedade.
            $form->fields = array_replace(
                array_map(fn ($v) => is_array($v) ? [] : '', $fields),
                array_intersect_key($fields, $this->_lockedFilterValues())
            );
            $form->fill([]);
        }

        try {
            return $fn();
        } finally {
            foreach ($saved as $name => $value) {
                $this->$name = $value;
            }
            if ($form !== null) {
                $form->fields = $fields;
                $form->fill([]);
            }
        }
    }

    /**
     * O evento `$id` que ESTA agenda mostra a quem está logado, ou null. É a
     * pergunta que o formulário dos eventos (outra classe) faz antes de abrir,
     * salvar ou excluir com uma chave que veio do navegador:
     *
     *     $evento = AgendaCalendar::visibleEvent($id);
     *     if (! $evento) { ... registro não encontrado ... }
     *
     * Vale o recorte fixo da agenda (`<mad-calendar-filter>`, `onSearch()`,
     * unidade, recortes do Model), sem os filtros que o usuário escolhe na
     * tela. A config do `<mad-calendar>` vem de quando a agenda foi desenhada
     * nesta sessão; se ainda não foi (formulário aberto pelo endereço), ela é
     * desenhada uma vez, sem mostrar, só para conhecê-la.
     */
    public static function visibleEvent(int|string $id): ?object
    {
        $tela = new static();
        $tela->_restoreConfigFromSession();
        if ($tela->model === '') {
            ob_start();
            try {
                $draft = new static();
                $draft->boot();
                $draft->mount([]);
                $draft->render();
            } catch (\Throwable) {
                // sem a agenda não há o que mostrar
            } finally {
                ob_end_clean();
            }
            $tela->_restoreConfigFromSession();
        }
        if ($tela->model === '') {
            return null;
        }
        $tela->_initFiltersForm();
        $tela->syncFormFields();

        return $tela->_visibleRecord($id);
    }

    /**
     * Clique em evento. Default: abre clickTarget (Classe::metodo({id})).
     */
    public function onEventClick(string $id, string $title, string $view): MadResponse
    {
        if ($this->clickTarget === '') {
            return $this->_openEventForm('onEdit', ['id' => $id]);
        }
        [$class, $method, $params] = $this->_parseTarget($this->clickTarget, [
            'id' => $id, 'title' => $title,
        ]);
        return MadResponse::open($class, $params, $method);
    }

    /**
     * Clique em dia vazio. Default: abre dayClickTarget (Classe::metodo({date})).
     */
    public function onDayClick(string $date, string $view): MadResponse
    {
        if ($this->dayClickTarget === '') {
            return $this->_openEventForm('onCreate', ['date' => $date]);
        }
        [$class, $method, $params] = $this->_parseTarget($this->dayClickTarget, [
            'date' => $date,
        ]);
        return MadResponse::open($class, $params, $method);
    }

    /**
     * Clique em slot vazio do resource-timeline.
     */
    public function onSlotClick(string $date, string $resourceId, string $resourceTitle): MadResponse
    {
        if ($this->slotClickTarget === '') {
            return $this->_openEventForm('onCreate', ['date' => $date, 'resourceId' => $resourceId]);
        }
        [$class, $method, $params] = $this->_parseTarget($this->slotClickTarget, [
            'date' => $date, 'resourceId' => $resourceId, 'resourceTitle' => $resourceTitle,
        ]);
        return MadResponse::open($class, $params, $method);
    }

    /**
     * Botão "Novo" da toolbar (só existe com `event-form`). O evento novo
     * nasce na próxima hora cheia de hoje — o usuário ajusta no formulário.
     */
    public function onAddEvent(): MadResponse
    {
        $next = (new \DateTimeImmutable('now'))->setTime((int) date('H'), 0)->modify('+1 hour');

        return $this->_openEventForm('onCreate', ['date' => $next->format('Y-m-d H:i:s')]);
    }

    /**
     * Abre o `event-form` no método pedido. Sem formulário vinculado, nada
     * acontece (calendário só de visualização). Formulário que não existe mais
     * (apagado/renomeado depois de vinculado) avisa em vez de quebrar o clique.
     * Formulário comum sem `onCreate()` abre vazio (mount) com a data nos params.
     */
    protected function _openEventForm(string $method, array $params): MadResponse
    {
        $form = trim($this->eventForm);
        if ($form === '') {
            return new MadResponse();
        }
        if (!class_exists($form)) {
            return MadToast::warning(mad_t('mad.calendar_form_missing', ['form' => $form]));
        }
        if (!method_exists($form, $method)) {
            $method = 'show';
        }

        return MadResponse::open($form, $params, $method);
    }

    public function onReload(): void
    {
        // No-op — full re-render acontece via MadComponent ciclo.
    }

    /**
     * Hook low-level — recebe o builder MadFullCalendar antes do render().
     * Override pra setar options nao expostas via Blade attrs (->option(...)).
     */
    protected function configureCalendar(MadFullCalendar $cal): void
    {
        // No-op default.
    }

    // ── Render pipeline ──────────────────────────────────────────────────

    /**
     * Entry point do <mad-calendar> declarativo (compilado pelo MadCalendarCompiler).
     * Aplica os atributos do Blade nas props do componente + sobe config inline.
     */
    public function _renderInlineCalendar(array $config): string
    {
        // Captura defaults pre-render (uma vez por instancia) e reseta a
        // cada chamada — permite multiplos <mad-calendar> na mesma pagina
        // sem vazamento de estado entre blocos.
        $this->_captureDefaults();
        $this->_resetToDefaults();

        $this->_applyInlineConfig($config);
        $this->_persistConfigToSession($config);
        $this->_persistFilterState();

        return $this->renderCalendarHtml();
    }

    protected function _captureDefaults(): void
    {
        if ($this->_defaultsCaptured) return;
        foreach (self::COMPILER_ATTRS as $name) {
            if (property_exists($this, $name)) {
                $this->_capturedDefaults[$name] = $this->{$name};
            }
        }
        $this->_defaultsCaptured = true;
    }

    protected function _resetToDefaults(): void
    {
        if (!$this->_defaultsCaptured) return;
        foreach ($this->_capturedDefaults as $name => $value) {
            $this->{$name} = $value;
        }
        $this->_inlineConfig = null;
    }

    /**
     * Atribui config do Blade nas props correspondentes + extrai inline blocks.
     */
    protected function _applyInlineConfig(array $config): void
    {
        // Mapa de chaves do compiler → propriedade local
        $scalar = [
            'model', 'database', 'idField', 'titleField', 'startField', 'endField',
            'colorField', 'resourceField', 'allDayField', 'editableField', 'color', 'colorMap', 'extraFields', 'orderBy', 'eventsUrl',
            'defaultView', 'timeRange', 'enableDays', 'locale', 'currentDate',
            'slotDuration', 'numDays',
            'height', 'calendarId', 'header', 'extraOptions',
            'confirmUpdate', 'clickTarget', 'clickTargetMode',
            'dayClickTarget', 'slotClickTarget', 'eventForm',
            'eventUpdateMethod', 'dayClickMethod', 'eventClickMethod', 'slotClickMethod',
            'popoverTitle', 'popoverContent', 'popoverTrigger', 'tooltipField', 'tipMasks',
            'resourceModel', 'resourceDatabase', 'resourceIdField', 'resourceTitleField',
            'resourceColorField', 'resourceLabel', 'resourceOrderBy',
            'periodType', 'dateField', 'unitField',
        ];
        $bool = [
            'noWeekend', 'fullHeight', 'editable', 'noDragging', 'noResizing',
            'autoUpdate', 'rememberFilters', 'defaultToCurrentPeriod', 'usePresets',
            'applyUnitFilter',
        ];
        $json = ['periodFields', 'unitFields'];

        foreach ($scalar as $k) {
            if (array_key_exists($k, $config) && $config[$k] !== '') {
                if ($k === 'height' || $k === 'numDays') {
                    $this->$k = (int) $config[$k];
                } else {
                    $this->$k = (string) $config[$k];
                }
            }
        }
        foreach ($bool as $k) {
            if (array_key_exists($k, $config)) {
                $this->$k = $this->_truthy($config[$k]);
            }
        }
        foreach ($json as $k) {
            if (!empty($config[$k])) {
                $decoded = json_decode((string) $config[$k], true);
                if (is_array($decoded)) {
                    $this->$k = $decoded;
                }
            }
        }

        if ($this->noWeekend) {
            $this->enableDays = '1,2,3,4,5';
        }

        // Inline blocks (toolbar/popover/resource/filter/resourceFilter)
        $inline = [];
        foreach (['toolbar', 'popover', 'resource', 'filter', 'resourceFilter'] as $k) {
            if (isset($config[$k])) {
                $inline[$k] = $config[$k];
            }
        }
        if (!empty($inline)) {
            $this->_inlineConfig = $inline;
        }

        // Resource sub-tag aplica props do resource (model, label, etc) — ja vem
        // como mapa associativo no $config['resource'].
        if (!empty($config['resource']) && is_array($config['resource'])) {
            $r = $config['resource'];
            foreach (['model' => 'resourceModel', 'database' => 'resourceDatabase',
                      'idField' => 'resourceIdField', 'titleField' => 'resourceTitleField',
                      'colorField' => 'resourceColorField', 'label' => 'resourceLabel',
                      'orderBy' => 'resourceOrderBy', 'slotDuration' => 'slotDuration',
                      'numDays' => 'numDays', 'slotClickTarget' => 'slotClickTarget'] as $src => $dst) {
                if (isset($r[$src]) && $r[$src] !== '') {
                    if ($dst === 'numDays') {
                        $this->$dst = (int) $r[$src];
                    } else {
                        $this->$dst = (string) $r[$src];
                    }
                }
            }
        }

        $this->_configApplied = true;
    }

    /** Salva config na session pro getEvents() static restaurar. */
    protected function _persistConfigToSession(array $config): void
    {
        session([static::class . '_cal_cfg' => $config]);
        // Segunda cópia: getEvents() roda numa instância nova e, quando a
        // gravação da sessão do render não chega ao feed (outra requisição da
        // mesma sessão terminou depois e gravou por cima, workers), ficava sem
        // config e devolvia [] silencioso.
        //
        // A config NÃO é estável por classe: os atributos `:x="..."` e os
        // `<mad-calendar-filter :value="session('userid')">` chegam aqui já
        // avaliados para quem desenhou a agenda. Por isso a cópia é de UMA
        // sessão e de UM usuário/unidade/tenant (_configCopyKey) — com a chave
        // só da classe, a sessão que não tinha a config recebia a agenda
        // filtrada para outro usuário.
        $key = $this->_configCopyKey();
        if ($key !== null) {
            try { cache()->put($key, $config, 3600); } catch (\Throwable $e) { /* opcional */ }
        }
    }

    /**
     * Chave da cópia da config no cache: classe + sessão + quem está logado
     * (usuário, unidade, tenant). null sem sessão — sem dono, não há cópia.
     */
    private function _configCopyKey(): ?string
    {
        try {
            $sid = (string) session()->getId();
        } catch (\Throwable $e) {
            return null;
        }
        if ($sid === '') {
            return null;
        }
        $who = [];
        foreach (['userid', 'userunitid', 'tenant_id'] as $k) {
            $v = session($k);
            $who[] = is_scalar($v) ? (string) $v : '';
        }

        return 'mad_cal_cfg:' . sha1(static::class . '|' . $sid . '|' . implode('|', $who));
    }

    /**
     * Persiste valores ATUAIS dos filtros na session — transporte pro endpoint
     * static getEvents(), que roda numa instancia nova sem o mad_state.
     *
     * Chamado a cada render do <mad-calendar>: cobre mount, Aplicar (onShow →
     * forceFullRender) e Limpar. Sempre ativo — NAO gated por rememberFilters,
     * que segue controlando apenas a persistencia cross-visita (mount).
     *
     * A sessão é uma por classe, igual em todas as abas: o filtro trancado não
     * passa por ela, vai no endereço dos eventos desta tela ({@see _lockedEventsUrl()}).
     */
    protected function _persistFilterState(): void
    {
        session([static::class . '_cal_filters' => $this->_storableFilterState()]);
    }

    /** Parâmetro do endereço dos eventos com os filtros trancados da tela aberta. */
    private const LOCKED_PARAM = '_cal';

    /**
     * O endereço dos eventos com o valor dos filtros que a tela trancou, cifrado
     * para este usuário e esta classe. Sem filtro trancado, o endereço não muda.
     */
    private function _lockedEventsUrl(string $url): string
    {
        $values = $this->_lockedFilterValues();
        if ($values === []) {
            return $url;
        }
        $token = \Mad\Http\MadStateCrypt::encryptFor('cal-locked', ['cal' => static::class, 'filters' => $values]);

        return $url . (str_contains($url, '?') ? '&' : '?') . self::LOCKED_PARAM . '=' . rawurlencode($token);
    }

    /**
     * Põe na instância dos eventos os filtros trancados que vieram no endereço.
     * False: a tela tranca um filtro e o código não veio ou não é dela, e aí
     * nenhum evento sai, porque sem o valor a lista viria sem o recorte.
     */
    private function _restoreLockedFilters(mixed $token): bool
    {
        $names = array_keys($this->_lockedFilterValues());
        if ($names === []) {
            return true;
        }
        $data = is_string($token) && $token !== '' ? \Mad\Http\MadStateCrypt::decryptFor('cal-locked', $token) : null;
        if (($data['cal'] ?? null) !== static::class || !is_array($data['filters'] ?? null)) {
            return false;
        }
        foreach ($names as $name) {
            if (!array_key_exists($name, $data['filters'])) {
                return false;   // a tela passou a trancar mais um filtro depois de aberta
            }
            $this->$name = $data['filters'][$name];
        }

        return true;
    }

    /** Restaura valores de filtro do transporte — usado por getEvents() static. */
    protected function _restoreFilterState(): void
    {
        $saved = session(static::class . '_cal_filters');
        if (is_array($saved)) {
            $this->applyFilterStateSnapshot($saved);
        }
    }

    /** Restaura config persistida — usado por getEvents() static. */
    protected function _restoreConfigFromSession(): void
    {
        $cfg = session(static::class . '_cal_cfg');
        if (!is_array($cfg)) {
            // A cópia desta sessão e deste usuário — nunca a de outro (ver
            // _persistConfigToSession). Sem ela a agenda fica sem config:
            // eventos vazios e ações recusadas, em vez do recorte alheio.
            $key = $this->_configCopyKey();
            try { $cfg = $key !== null ? cache()->get($key) : null; } catch (\Throwable $e) { $cfg = null; }
        }
        if (is_array($cfg)) {
            $this->_applyInlineConfig($cfg);
        }
    }

    /**
     * Monta o MadFullCalendar interno e renderiza o HTML.
     */
    protected function renderCalendarHtml(): string
    {
        $cal = MadFullCalendar::make($this->currentDate ?: null)
            ->defaultView($this->defaultView)
            ->locale($this->locale);

        if ($this->calendarId !== '') {
            $cal->id($this->calendarId);
        }

        // Time range
        [$min, $max] = $this->_parseTimeRange();
        if ($min !== '' || $max !== '') {
            $cal->timeRange($min ?: '00:00:00', $max ?: '24:00:00');
        }

        // Enable days
        $days = array_values(array_filter(array_map(
            fn($d) => is_numeric(trim($d)) ? (int) trim($d) : null,
            explode(',', $this->enableDays)
        ), fn($d) => $d !== null));
        if (!empty($days) && count($days) !== 7) {
            $cal->enableDays($days);
        }

        if ($this->height > 0) $cal->height($this->height);
        if ($this->fullHeight) $cal->fullHeight(true);
        if ($this->editable)   $cal->editable(true);
        if ($this->noDragging) $cal->disableDragging();
        if ($this->noResizing) $cal->disableResizing();

        // Eventos: events-url (escape hatch) OU URL fabricado apontando pra getEvents()
        $url = $this->eventsUrl !== '' ? $this->eventsUrl : $this->_lockedEventsUrl($this->_buildEventsUrl());
        $cal->eventsUrl($url);

        // Callbacks PHP
        $cal->onDayClick($this->dayClickMethod);
        $cal->onEventClick($this->eventClickMethod);
        if (trim($this->eventForm) !== '') {
            $cal->onAddEvent('onAddEvent', mad_t('mad.btn.new'));
        }
        if ($this->editable) {
            $cal->onEventUpdate($this->eventUpdateMethod);
        }

        // Popover
        if ($this->popoverTitle !== '' || $this->popoverContent !== '') {
            $cal->popover($this->popoverTitle, $this->popoverContent);
        }

        // Resource timeline: ativa quando resourceModel definido OU defaultView eh resource*
        // OU subclass override loadResources() retornando array nao-vazio.
        $wantResource = $this->resourceModel !== ''
            || str_starts_with($this->defaultView, 'resourceTimeline');
        $resources = $this->loadResources();
        if (!empty($resources)) {
            $wantResource = true;
        }
        if ($wantResource && !empty($resources)) {
            $cal->resources($resources);
            $cal->resourceLabel($this->resourceLabel);
            $cal->slotDuration($this->slotDuration);
            if ($this->numDays > 0) $cal->numDays($this->numDays);
            $cal->onSlotClick($this->slotClickMethod);
        }

        // Slot duration tambem aplica em views nao-resource. SEMPRE enviado: o
        // default da prop (01:00) é o que o editor mostra como "1 hora", mas o
        // FullCalendar sozinho cai em 00:30 — pular o 01:00 fazia o app mostrar
        // meia hora enquanto o editor prometia uma.
        if (!$wantResource && $this->slotDuration !== '') {
            $cal->option('slotDuration', $this->slotDuration . (substr_count($this->slotDuration, ':') === 1 ? ':00' : ''));
        }

        // Header customizado
        if ($this->header !== '') {
            $cal->option('headerToolbar', json_decode($this->header, true) ?: $this->header);
        }

        // Extra options pass-through (JSON)
        if ($this->extraOptions !== '') {
            $opts = json_decode($this->extraOptions, true);
            if (is_array($opts)) {
                foreach ($opts as $k => $v) {
                    $cal->option($k, $v);
                }
            }
        }

        // Hook pra subclass adicionar config low-level (chamadas raw em MadFullCalendar)
        $this->configureCalendar($cal);

        $html = $cal->render();

        // Toolbar inline (renderizada acima do calendario)
        $toolbarHtml = '';
        if (!empty($this->_inlineConfig['toolbar'])) {
            $tpl = base64_decode((string) $this->_inlineConfig['toolbar']);
            MadBlade::assertDeclared($tpl);
            try {
                $toolbarHtml = MadBlade::renderString($tpl, ['that' => $this, '_component' => $this]);
            } catch (\Throwable $e) {
                $toolbarHtml = '';
            }
        }

        $this->calendar = $this->_searchFailedProbe() . $toolbarHtml . $html;
        return $this->calendar;
    }

    /**
     * Os eventos chegam depois, pelo `getEvents()`: quem desenha a agenda não
     * vê a consulta falhar. Aqui o `onSearch` roda sobre a consulta do model
     * (nada é executado) e, se falhar, a agenda abre com o aviso — o feed
     * devolve a lista vazia pelo mesmo motivo (fw#628).
     */
    private function _searchFailedProbe(): string
    {
        if ($this->model === '' || (!method_exists($this, 'onSearch') && !is_callable($this->searchQuery))) {
            return '';
        }
        try {
            $modelClass = $this->_resolveModelClass($this->model);
            $q = $modelClass::query();
            $this->_applyOnSearch($q, $modelClass);
            $this->_applySearchQuery($q);
        } catch (\Throwable) {
            return '';
        }

        return $this->_onSearchFailedNotice();
    }

    /** Fabrica URL pro endpoint static getEvents() do proprio componente. */
    protected function _buildEventsUrl(): string
    {
        // getEvents é método estático. Usa o BASENAME (não o FQCN): o routeMap do
        // MadRoutes é indexado por basename (expose()/screen() gravam
        // $routeMap[<basename>]). Com o FQCN, toFriendlyUrl não acha a entrada e
        // cai no path do FQCN (/app/App/Control/.../getEvents) → 404 e calendário
        // vazio. Com a tela registrada via expose() (methodRoute=true), o
        // toFriendlyUrl emite /app/{slug}/getEvents?static=1. (issue #5)
        return \Mad\Routing\MadRoutes::urlFor(class_basename(static::class), 'getEvents', ['static' => 1]);
    }

    /** Endpoint estatico chamado pelo FullCalendar com ?start=&end=. */
    public static function getEvents($param = null): void
    {
        $param = $param ?? array_merge($_GET ?? [], $_POST ?? []);
        $start = (string) ($param['start'] ?? '');
        $end   = (string) ($param['end']   ?? '');

        $events = [];
        try {
            /** @var static $instance */
            $instance = new static();
            $instance->_restoreConfigFromSession();
            $instance->_initFiltersForm();
            $instance->loadFilterSession();
            // Transporte sempre vence o rememberFilters: reflete o estado da
            // ultima renderizacao do calendario (Aplicar/Limpar inclusos).
            $instance->_restoreFilterState();
            $complete = $instance->_restoreLockedFilters($param[self::LOCKED_PARAM] ?? null);
            $instance->_lockedFiltersClosed = true;
            $instance->hydrateFiltersFromArray($param);
            // Espelha props publicas (hidratadas da session) em form->fields
            // pra $this->form->getData() funcionar no onSearch deste endpoint
            // mesmo sem POST do form de filtro.
            $instance->syncFormFields();
            $events = $complete ? $instance->loadEvents($start, $end) : [];
        } catch (\Throwable $e) {
            $events = [];
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($events, JSON_UNESCAPED_UNICODE);
    }

    // ── View default ─────────────────────────────────────────────────────

    /**
     * View default — pode ser sobrescrita por subclass.
     * Quando subclass overrida, $this->calendar fica disponivel.
     */
    protected function view(): string|array
    {
        // Quando o template Blade da subclass usa <mad-calendar>, o
        // _renderInlineCalendar() ja foi chamado pelo compiler e populou
        // $this->calendar. Render via template default que so ecoa.
        return ['components.calendar-component-default', ['calendar' => $this->calendar]];
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * Resolve o model (short-name 'Pedido' ou FQCN) para FQCN App\Models\*.
     *
     * Captura \Throwable (class-not-found pode subir como Error, nao Exception)
     * e devolve o nome original — o erro real estoura no ponto de uso, com a
     * mesma semantica do legado.
     */
    /**
     * Coluna de fim que dá pra usar DE VERDADE: a do `end-field` (padrão `end`),
     * desde que exista na tabela do model. Sem ela o evento é pontual.
     *
     * O padrão `end` era usado às cegas: num calendário só com `start-field`
     * (tabela sem coluna `end`) o filtro da janela virava `"end" <= …` — no
     * SQLite um texto literal, que nenhum evento satisfaz; no Postgres/MySQL um
     * erro de coluna que o getEvents engole — e o calendário abria VAZIO, sem
     * erro nem log. Caminho de relação/expressão e introspecção que falha
     * seguem como antes.
     */
    private function _endColumn(): string
    {
        $f = trim($this->endField);
        if ($f === '' || $this->model === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $f)) {
            return $f;
        }
        try {
            $cls   = $this->_resolveModelClass($this->model);
            $model = new $cls();
            $conn  = $model->getConnectionName();
            $table = $model->getTable();
        } catch (\Throwable) {
            return $f;
        }

        $cols = \Mad\Database\DataScope::memo('calendar.columns', ($conn ?? '') . '|' . $table, static function () use ($conn, $table): ?array {
            try {
                $c = array_map('strtolower', \Illuminate\Support\Facades\Schema::connection($conn)->getColumnListing($table));

                return $c !== [] ? $c : null;
            } catch (\Throwable) {
                return null;
            }
        });
        if ($cols === null) {
            return $f;
        }

        return in_array(strtolower($f), $cols, true) ? $f : '';
    }

    private function _resolveModelClass(string $model): string
    {
        try {
            return \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
        } catch (\Throwable $e) {
            return $model;
        }
    }

    /**
     * Resolve field OU template.
     *
     *   "titulo"                              → dot-notation simples
     *   "tipo.cor"                            → $r->tipo->cor
     *   "{tipo.nome} - {cliente.nome}"        → template (substitui {path})
     *   "{tipo->nome}" / "{tipo_id->nome}"    → template estilo legado (arrow);
     *                                           usa $r->render() se o model
     *                                           expuser, senao normaliza pra
     *                                           dot-path e navega via data_get.
     */
    protected function _resolveFieldOrTemplate(object $r, string $expr): string
    {
        if ($expr === '') return '';
        if (strpos($expr, '{') === false) {
            $v = $this->_resolvePath($r, $expr);
            return $v === null ? '' : (string) $v;
        }
        // Template arrow estilo legado — delega ao render() nativo quando existir.
        if ($this->_usesModelRender($r, $expr)) {
            try {
                return (string) $r->render($expr);
            } catch (\Throwable $e) {
                // segue pro fallback local abaixo
            }
        }
        return (string) preg_replace_callback('/\{([^}]+)\}/', fn ($m) => $this->_resolveTemplateToken($r, $m[0], false), $expr);
    }

    private function _usesModelRender(object $r, string $expr): bool
    {
        return strpos($expr, '->') !== false && method_exists($r, 'render');
    }

    /** Valor de um `{token}` do template, pelo mesmo caminho do template inteiro. */
    private function _resolveTemplateToken(object $r, string $token, bool $viaRender): string
    {
        if ($viaRender) {
            try {
                return (string) $r->render($token);
            } catch (\Throwable $e) {
                // mesmo fallback do template inteiro
            }
        }
        $v = $this->_resolvePath($r, trim(substr($token, 1, -1)));

        return $v === null ? '' : (string) $v;
    }

    /**
     * Normaliza datetime malformado por input bugado.
     *
     * Caso conhecido: form usou date('HH:ii') no lugar de date('H:i'), gerando
     * datas tipo "2026-06-18 0202:0000" (HH duplicado, MM duplicado, sem SS).
     * Detecta padrao \d{4}:\d{4} apos espaco e reduz cada grupo aos 2 primeiros
     * digitos + ":00" pra SS.
     *
     * Inputs validos (HH:MM:SS ou HH:MM) passam intactos.
     */
    /**
     * O valor do início não tem hora? Texto AAAA-MM-DD, ou coluna `date` do
     * model (o cast entrega Carbon com 00:00, o valor cru no banco não tem hora).
     */
    protected function _isDateOnly(object $r, string $path, string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value))) {
            return true;
        }
        if ($path === '' || str_contains($path, '.') || str_contains($path, '->')
            || !$r instanceof \Illuminate\Database\Eloquent\Model) {
            return false;
        }
        $raw = $r->getAttributes()[$path] ?? null;
        if (is_string($raw) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($raw))) {
            return true;
        }

        return $r->hasCast($path, ['date', 'immutable_date']);
    }

    protected function _normalizeDateTime(string $v): string
    {
        if ($v === '') return '';
        // "YYYY-MM-DD HHHH:MMSS" → "YYYY-MM-DD HH:MM:SS"
        return preg_replace_callback(
            '/(\d{4}-\d{2}-\d{2}\s+)(\d\d)\d\d:(\d\d)\d\d(?::\d\d)?/',
            fn($m) => $m[1] . $m[2] . ':' . $m[3] . ':00',
            $v
        );
    }

    /**
     * Resolve 'tipo.cor' → $r->tipo->cor (suporta dot-notation).
     *
     * Tambem aceita arrow-notation legada 'a->b' / 'a_id->b': segmentos
     * intermediarios perdem o sufixo '_id' (FK 'tipo_id' → relacao Eloquent
     * 'tipo') e o path vira 'a.b'. Eloquent resolve relacoes via __get usando
     * a conexao registrada em config/database.php (lazy, sem open explicito).
     * Fallback final: data_get($r, path).
     */
    protected function _resolvePath(object $r, string $path): mixed
    {
        if ($path === '') return null;

        // Arrow-notation → dot-path ('a_id->b' → 'a.b'; ultimo segmento intacto)
        if (strpos($path, '->') !== false) {
            $segs = array_map('trim', explode('->', $path));
            $last = array_pop($segs);
            $segs = array_map(
                fn($s) => str_ends_with($s, '_id') ? substr($s, 0, -3) : $s,
                $segs
            );
            $segs[] = $last;
            $path = implode('.', $segs);
        }

        if (strpos($path, '.') === false) {
            try { return $r->{$path} ?? null; } catch (\Throwable $e) { return null; }
        }
        $cur = $r;
        foreach (explode('.', $path) as $p) {
            if (is_object($cur)) {
                try { $cur = $cur->{$p} ?? null; } catch (\Throwable $e) { $cur = null; }
            } elseif (is_array($cur)) {
                $cur = $cur[$p] ?? null;
            } else {
                $cur = null;
            }
            if ($cur === null) break;
        }
        if ($cur === null) {
            // Fallback data_get — cobre accessors/ArrayAccess que o loop nao pegou.
            try { return data_get($r, $path); } catch (\Throwable $e) { return null; }
        }
        return $cur;
    }

    /** Parse "07:00-19:00" → ['07:00:00','19:00:00']. */
    protected function _parseTimeRange(): array
    {
        if ($this->timeRange === '' || $this->timeRange === '00:00-24:00') {
            return ['', ''];
        }
        $parts = explode('-', $this->timeRange);
        if (count($parts) !== 2) return ['', ''];
        $norm = function ($t) {
            $t = trim($t);
            if (preg_match('/^\d{1,2}:\d{2}$/', $t)) return $t . ':00';
            return $t;
        };
        return [$norm($parts[0]), $norm($parts[1])];
    }

    /** Parse "Classe::metodo({id},{date})" → [class, method, params]. */
    protected function _parseTarget(string $target, array $resolved): array
    {
        if (strpos($target, '::') === false) {
            return [$target, 'show', $resolved];
        }
        [$class, $rest] = explode('::', $target, 2);
        $method = $rest;
        $params = [];
        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\((.*)\)$/', $rest, $m)) {
            $method = $m[1];
            foreach (array_map('trim', explode(',', $m[2])) as $p) {
                if ($p === '') continue;
                $key = trim($p, '{}');
                if (isset($resolved[$key])) {
                    $params[$key] = $resolved[$key];
                }
            }
        }
        // Merge demais valores resolvidos (caso target nao explicite mas a action espere)
        $params = array_merge($resolved, $params);
        return [$class, $method, $params];
    }

    /** Converte "true"/"false"/bool em bool. */
    protected function _truthy(mixed $v): bool
    {
        if (is_bool($v)) return $v;
        if (is_int($v) || is_float($v)) return (bool) $v;
        if (!is_string($v)) return (bool) $v;
        $s = mb_strtolower(trim($v));
        // 'N'/'não' (switch S/N, comum nos sistemas em português): antes só
        // 'no' contava como falso, e o evento com "Dia inteiro" DESLIGADO
        // (valor N) virava dia inteiro — fórum #431.
        if (in_array($s, ['', '0', 'false', 'f', 'no', 'n', 'nao', 'não', 'off', 'null'], true)) return false;
        return true;
    }
}
