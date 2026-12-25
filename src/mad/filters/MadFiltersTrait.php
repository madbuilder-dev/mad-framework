<?php
namespace Mad\Filters;

use Mad\Form\MadForm;
use Mad\Util\MadTempo;

/**
 * MadFiltersTrait — Filter machinery shared by MadDashboard and MadDataGrid.
 *
 * Consumers must declare (on host class):
 *   - protected string $periodType    ('month-year' | 'date-range' | 'preset' | 'none')
 *   - protected string $dateField
 *   - protected array  $periodFields  (e.g. ['mes' => 'mes', 'ano' => 'ano'])
 *   - protected bool   $defaultToCurrentPeriod
 *   - protected string $defaultPeriod (opcional: atalho de período da abertura
 *       e do "Limpar" — 'hoje', 'ontem', '7d', '30d', 'mes', 'mes_anterior',
 *       'trimestre', 'ano', 'ano_anterior'; vence $defaultToCurrentPeriod)
 *   - protected bool   $usePresets
 *   - protected bool   $rememberFilters
 *   - protected bool   $applyUnitFilter
 *   - protected string $unitField
 *   - protected array  $unitFields
 *   - protected array  $skipAutoFilter
 *   - protected array  $autoFilterOps (coluna => operador do filtro automatico:
 *       '=', '!=', 'like', 'starts', 'ends', '>', '>=', '<', '<='. Sem
 *       declaracao, coluna de texto usa 'like' e o resto '='.)
 *   - protected array  $notFilterProps (public props que NAO sao filtros:
 *       ficam fora de hydrate/limpar/snapshot/contagem — opt-out da discovery)
 *   - protected string $database (or override _filtersDb())
 *
 * Trait owns:
 *   - public MadForm $form
 *   - public string  $mes, $ano, $dtIni, $dtFim, $preset
 *
 * Apply trigger:
 *   Override applyFiltersChanged() in host. Default impl calls forceFullRender()
 *   which works for MadDashboard. MadDataGrid overrides to reset page + reload.
 *
 * onSearch contract:
 *   Trait does NOT declare onSearch() (sig collision between hosts).
 *   Trait calls it via reflection inside _applyOnSearch — only when the host
 *   declared a `(Builder $q [, ?string])` version.
 *   The 0-arg `(): void` MadDataGrid version is invoked separately by the grid
 *   itself when building its query.
 *   Falha fechada (fw#628): onSearch (ou o closure searchQuery) que lança deixa
 *   a consulta sem linha nenhuma, registra no log com a pilha e a tela avisa
 *   (_onSearchFailedMessage/_onSearchFailedNotice). A exportação não gera arquivo.
 */
trait MadFiltersTrait
{
    // ───────────────────────────────────────────────────────────────────
    // STATE PUBLICO (serializado via MadComponent)
    // ───────────────────────────────────────────────────────────────────

    public MadForm $form;
    public string $mes    = '';
    public string $ano    = '';
    public string $dtIni  = '';
    public string $dtFim  = '';
    public string $preset = '';

    /**
     * Campos marcados `required` no bloco <mad-*-filters>, registrados no render
     * por declareFilterFields(): [campo do erro => ['label' => rótulo,
     * 'fields' => [props que precisam de valor]]]. O daterange entra uma vez,
     * pelo `name_start`, exigindo as duas pontas.
     *
     * Antes o `required` de um filtro só desenhava o asterisco: "Buscar" com
     * Início preenchido e Fim vazio filtrava só pelo início (fórum #77). Agora
     * o Aplicar/Atualizar recusa com o erro no campo e a grid não consulta com
     * obrigatório vazio. Público porque as ações AJAX decidem sem ver o Blade.
     */
    public array $requiredFilters = [];

    /** Props "reservadas" — sao state interno do trait, nao filtros. */
    // requireFilterFields: config do <mad-grid require-filter-fields> — array
    // público que o onLimpar zeraria se fosse tratado como filtro. Idem
    // requiredFilters (config vinda do Blade).
    private static array $_MAD_FILTERS_RESERVED = ['form', 'mes', 'ano', 'dtIni', 'dtFim', 'preset', 'requireFilterFields', 'requiredFilters'];

    /** Cache de colunas por (database, modelClass). Vazio = schema desconhecido. */
    private static array $__columnsCache = [];

    /** Cache de tipo por (database, modelClass, coluna). '' = desconhecido. */
    private static array $__columnTypeCache = [];

    /**
     * Colunas => tipo lidos da PRÓPRIA consulta do Model, por (database,
     * modelClass), para o Model que não é uma tabela do schema (fórum #561).
     * Presente e vazio = não deu para ler: o filtro automático fecha.
     */
    private static array $__queryColumnTypes = [];

    /**
     * Operadores vindos do blade (`filter-op=` num filho de
     * <mad-*-filters>), registrados por declareFilterOps() no render do bloco:
     * coluna => operador. Estado de INSTANCIA de proposito: registry estatico
     * sobreviveria ao request no Octane e vazaria operador de uma tela pra
     * outra.
     *
     * Pública para viajar no estado da tela: a ação que consulta antes de
     * redesenhar a barra (Recarregar, exportar, o filtro do kanban) não a vê
     * registrada naquele request e caía no operador padrão. O `_` a deixa fora
     * do que o navegador escreve e dos filtros da tela; o estado é cifrado, e
     * quem lê ({@see _declaredFilterOp()}) só aceita AUTO_FILTER_OPS.
     *
     * @var array<string,string>
     */
    public array $_filterOps = [];

    /**
     * Nome antigo de {@see $_filterOps}, protegido e fora do estado. Mantido
     * (e preenchido junto) para quem o lia numa subclasse.
     *
     * @deprecated use $_filterOps
     */
    protected array $_madBladeFilterOps = [];

    /**
     * Filtros que o bloco `<mad-*-filters>` escondeu por condição (`@if`/
     * `@can` em volta do campo, #354), anotados no render por
     * hideFilterFields(). Pública para viajar no estado da tela — ação sem
     * render (exportar) também ignora o valor —, e o `_` do nome a deixa fora
     * do que o navegador escreve e dos filtros da tela.
     *
     * @var list<string>
     */
    public array $_hiddenFilters = [];

    /**
     * Campos de filtro de texto com máscara (`mask=` ou `mask-by` no campo do
     * bloco `<mad-*-filters>`, fórum #557): nome => `strip-mask` ligado.
     * Anotados no render por declareFilterFields(). O filtro automático procura
     * o digitado OU o valor sem máscara ({@see _autoFilterValues()}). Pública
     * para viajar no estado da tela (exportar não redesenha); o `_` a deixa
     * fora do que o navegador escreve e dos filtros da tela.
     *
     * @var array<string,bool>
     */
    public array $_maskedFilters = [];

    /**
     * Campos da barra `<mad-*-filters>` cujo nome é uma coluna de tabela
     * ligada (fórum #566): prop => caminho (`pessoa__celular` =>
     * `pessoa->celular`). Anotados no render por declareFilterFields(); o
     * filtro automático segue a relação ({@see _applyRelationAutoFilter()}).
     * Pública para viajar no estado da tela (exportar não redesenha); o `_` a
     * deixa fora do que o navegador escreve e dos filtros da tela.
     *
     * @var array<string,string>
     */
    public array $_relationFilters = [];

    /**
     * Teto de ids trazidos do outro banco quando o caminho do campo da barra
     * atravessa conexão (um salto belongsTo). Gêmeo de `MadDataGrid::REL_ID_CAP`.
     */
    private const RELATION_FILTER_ID_CAP = 5000;

    /** Operadores aceitos no filtro automatico. */
    public const AUTO_FILTER_OPS = ['=', '!=', 'like', 'starts', 'ends', '>', '>=', '<', '<='];

    // ───────────────────────────────────────────────────────────────────
    // HOOKS DO HOST
    // ───────────────────────────────────────────────────────────────────

    /**
     * Trigger chamado quando filtros mudam (apply, clear, setProp, setMesAno).
     * Default: forceFullRender() — funciona pra MadDashboard.
     * MadDataGrid override: $this->page = 1; $this->loadData();
     */
    protected function applyFiltersChanged(): void
    {
        if (method_exists($this, 'forceFullRender')) {
            $this->forceFullRender();
        }
    }

    /** Inicializa $this->form lazy. Hosts chamam isso no mount(). */
    protected function _initFiltersForm(): void
    {
        if (!isset($this->form)) {
            $this->form = new MadForm('form');
        }
    }

    /** Resolve database pra operacoes do trait. */
    protected function _filtersDb(): string
    {
        $db = $this->database ?? '';
        if ($db !== '') return $db;
        return defined('MAIN_DATABASE') ? MAIN_DATABASE : 'business';
    }

    // ───────────────────────────────────────────────────────────────────
    // HYDRATE / SYNC
    // ───────────────────────────────────────────────────────────────────

    /** Aplica valores de uma fonte (request, session, params) nos filters. */
    protected function hydrateFiltersFromArray(array $source): void
    {
        foreach (['mes', 'ano', 'dtIni', 'dtFim', 'preset'] as $k) {
            if (isset($source[$k]) && is_scalar($source[$k]) && (string) $source[$k] !== '') {
                $this->$k = (string) $source[$k];
            }
        }
        foreach ($this->discoverFilterProps() as $name) {
            $key = $this->_filterKeyIn($source, $name);
            if ($key === null) continue;
            $val = $this->_coerceFilterValue($name, $source[$key]);
            // Vazio nao sobrescreve (simetrico com as period keys acima) —
            // um campo vazio no request nao apaga valor restaurado da session.
            if ($val === null || $val === '' || $val === []) continue;
            if ($this->_filterIsLocked($name) && !$this->_lockedFilterTakes($name, $key, $val)) continue;
            $column = $this->_filterColumn($name);
            if ($column !== $name && !$this->_cameFromBrowser($key, $source[$key])) {
                $this->$column = $val;   // de quem abre a tela, no servidor
                continue;
            }
            $this->_writeFilter($name, $val);
        }
    }

    /**
     * Os filtros da abertura: o endereço e, por cima, os parâmetros com que a
     * tela foi aberta.
     */
    protected function _hydrateOpenFilters(array $link, array $params): void
    {
        $before = $this->_lockedFilterValues();
        $this->hydrateFiltersFromArray($link);
        $this->_emptyLockedOnOpen = array_keys(array_filter($before, static fn ($v): bool => $v === '' || $v === []));
        $this->_codeFilterParams = array_values(array_filter(
            array_map('strval', array_keys($params)),
            fn (string $n): bool => $this->_isCodeParam($n)
        ));
        try {
            $this->hydrateFiltersFromArray($params);
        } finally {
            $this->_codeFilterParams = [];
            $this->_emptyLockedOnOpen = [];
        }
    }

    // ── Filtro trancado pela tela (`_lockedStateProps()`, `_isModelAssignable()`) ──
    // O endereço só preenche a propriedade vazia, na abertura. O valor do
    // código entra sempre. Depois de aberta, nenhuma ação de filtro a muda, e
    // ela não vai para a sessão nem para a visão salva.

    /** @var list<string> parâmetros que o código passou, durante o _hydrateOpenFilters() */
    private array $_codeFilterParams = [];

    /**
     * Filtros trancados que estavam vazios antes do endereço, durante o
     * _hydrateOpenFilters(). O endereço chega duas vezes, cru no `$_GET` e
     * aparado pelo Laravel nos parâmetros: o segundo vale sobre o primeiro.
     *
     * @var list<string>
     */
    private array $_emptyLockedOnOpen = [];

    /** O endereço não preenche filtro trancado, mesmo vazio (os eventos do calendário). */
    private bool $_lockedFiltersClosed = false;

    protected function _filterIsLocked(string $prop): bool
    {
        if (!method_exists($this, '_screenLocks')) {
            return false;
        }

        // O que o framework declara e recusa por conta própria não é tranca da tela.
        return in_array($prop, $this->_lockedStateProps(), true)
            || (!isset(self::_frameworkOwnedProps(static::class)[$prop]) && $this->_screenLocks($prop));
    }

    /** @return list<string> filtros que a pessoa muda com a tela aberta */
    protected function _clientFilterProps(): array
    {
        return array_values(array_filter($this->discoverFilterProps(), fn (string $n): bool => !$this->_filterIsLocked($n)));
    }

    /** @return array<string, string|array> filtros trancados e o valor de cada um */
    protected function _lockedFilterValues(): array
    {
        $values = [];
        foreach ($this->discoverFilterProps() as $name) {
            if ($this->_filterIsLocked($name)) {
                $values[$name] = $this->$name ?? '';
            }
        }

        return $values;
    }

    /** O filtro trancado `$name` recebe `$val`, que veio com o nome `$key`? */
    private function _lockedFilterTakes(string $name, string $key, string|array $val): bool
    {
        $now = $this->$name ?? '';
        if (!$this->_lockedFiltersClosed) {
            // Do código só o que a abertura provou que é. Comparar com o pedido
            // não prova: o valor chega aqui já aparado pelo Laravel.
            if (in_array($key, $this->_codeFilterParams, true)) {
                return true;
            }
            if (($now === '' || $now === [] || in_array($name, $this->_emptyLockedOnOpen, true)) && $this->_isOpening()) {
                return true;
            }
        }
        if ($now !== $val) {
            $this->_warnRefusedFilterWrite($name, 'o endereço', 'que a tela trancou');
        }

        return false;
    }

    /** O retrato que vai para a sessão ou para uma visão salva: sem os trancados. */
    protected function _storableFilterState(): array
    {
        return array_diff_key($this->filterStateSnapshot(), $this->_lockedFilterValues());
    }

    /** Volta do formulário: o valor guardado só entra no filtro trancado vazio. */
    protected function _fillEmptyLockedFilters(array $saved): void
    {
        foreach ($this->_lockedFilterValues() as $name => $now) {
            $val = array_key_exists($name, $saved) ? $this->_coerceFilterValue($name, $saved[$name]) : null;
            if ($val !== null && ($now === '' || $now === [])) {
                $this->$name = $val;
            }
        }
    }

    /**
     * Coage valor de fonte externa (request/params/session) pro tipo declarado
     * da prop. Retorna null quando incompativel — request malformado
     * (?prop[]=x contra prop string) nao pode fatalar com TypeError.
     */
    private function _coerceFilterValue(string $name, mixed $value): string|array|null
    {
        try {
            $type = (new \ReflectionProperty($this, $this->_filterColumn($name)))->getType();
        } catch (\ReflectionException $e) {
            return null;
        }
        $tname = $type instanceof \ReflectionNamedType ? $type->getName() : null;

        if (is_array($value)) {
            if ($tname === 'string') return null;
            // So elementos escalares — nested array estoura no whereIn.
            return array_values(array_filter($value, 'is_scalar'));
        }
        if (!is_scalar($value)) return null;
        $str = (string) $value;
        if ($tname === 'array') {
            // Lista em texto: querystring de Mad.get/overlay (URLSearchParams
            // junta array com vírgula) ou CSV "1,2" em URL — vira itens.
            if ($str === '') return [];
            return array_values(array_filter(array_map('trim', explode(',', $str)), fn ($v) => $v !== ''));
        }
        return $str;
    }

    /** Sincroniza form->fields com props publicas pra renderizar selected. */
    protected function syncFormFields(): void
    {
        if (!isset($this->form) || !($this->form instanceof MadForm)) return;
        foreach (['mes', 'ano', 'dtIni', 'dtFim', 'preset'] as $k) {
            $this->form->set($k, $this->$k);
        }
        foreach ($this->discoverFilterProps() as $name) {
            $this->form->set($name, $this->_filterValue($name));
        }
    }

    /**
     * Hook que cada host chama do seu metodo `updated($prop, $value)`.
     * Espelha mudancas em form->fields automaticamente.
     */
    protected function _filtersUpdatedHook(string $prop, mixed $value): void
    {
        if (!isset($this->form) || !($this->form instanceof MadForm)) return;

        $periodKeys = ['mes', 'ano', 'dtIni', 'dtFim', 'preset'];
        if (in_array($prop, $periodKeys, true)
            || in_array($prop, $this->discoverFilterProps(), true)) {
            $this->form->set($prop, $value);
        }

        // Preset "fechado" (nao-custom) torna dtIni/dtFim obsoletos — limpa
        // pra nao vazarem em currentFilters()/drillTo()/contagem de badges.
        if ($prop === 'preset' && $value !== '' && $value !== 'custom'
            && ($this->dtIni !== '' || $this->dtFim !== '')) {
            $this->dtIni = '';
            $this->dtFim = '';
            $this->form->set('dtIni', '');
            $this->form->set('dtFim', '');
        }
    }

    // ───────────────────────────────────────────────────────────────────
    // AUTO-DISCOVERY DE PROPS
    // ───────────────────────────────────────────────────────────────────

    /**
     * Auto-discovery: TODAS public props que sao filtros (state purposes).
     * Inclui props em $skipAutoFilter — fazem parte do state mesmo se nao auto-aplicam.
     *
     * Só entra o que a TELA declarou. Propriedade do framework (ver
     * _frameworkOwnedProps) nunca é filtro: a grade guarda em props públicas o
     * filtro fixo (`baseFilters`), as colunas (`exportColConfigs`), as colunas
     * da busca, a config do <mad-grid> — públicas só para viajarem no estado
     * cifrado. Tratadas como filtro, o "Limpar" as zerava (a listagem perdia o
     * filtro fixo), a query string da abertura as preenchia e o snapshot da
     * sessão as devolvia por cima do Blade.
     */
    protected function discoverFilterProps(): array
    {
        static $cache = [];
        $class = static::class;
        if (isset($cache[$class])) {
            return $this->_pairedFilterProps($cache[$class]);
        }
        $props = [];
        $framework = self::_frameworkOwnedProps($class);
        $ref = new \ReflectionClass($class);
        foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
            $name = $p->getName();
            if ($p->isStatic()) continue;
            if ($name !== '' && $name[0] === '_') continue;
            if (in_array($name, self::$_MAD_FILTERS_RESERVED, true)) continue;
            if (isset($framework[$name])) continue;
            // Opt-out do host: public prop que NAO e filtro (nao hidrata via
            // request, nao reseta no onLimpar, nao entra em snapshot/contagem).
            if (in_array($name, $this->notFilterProps ?? [], true)) continue;
            $type = $p->getType();
            if ($type instanceof \ReflectionNamedType) {
                $tname = $type->getName();
                if ($tname !== 'string' && $tname !== 'array') continue;
            }
            $props[] = $name;
        }
        $cache[$class] = $props;

        return $this->_pairedFilterProps($props);
    }

    // ── Coluna de nome recusado (RefusedFilterNames) ─────────────────────
    // Link, clique, visão salva e a configuração escrita com o nome da coluna
    // (`user_id`) valem para a propriedade que guarda o filtro
    // (`filtro__user_id`), e só passam por aqui. Nas outras telas e colunas as
    // funções devolvem o nome que receberam.

    /**
     * Na tela com par, o filtro descoberto como `user_id` é `filtro__user_id`.
     *
     * @param  list<string> $props
     * @return list<string>
     */
    private function _pairedFilterProps(array $props): array
    {
        $pairs = RefusedFilterNames::pairs($this);
        if ($pairs === []) {
            return $props;
        }
        $names = array_map(static fn (string $n): string => $pairs[$n] ?? $n, $props);

        return array_values(array_diff(array_unique($names), $this->notFilterProps ?? []));
    }

    /** Coluna da propriedade de filtro `$prop`. */
    protected function _filterColumn(string $prop): string
    {
        // `filtro->user_id` (relação chamada "filtro") usa o mesmo nome de propriedade.
        if (isset($this->_relationFilters[$prop])) {
            return $prop;
        }

        return RefusedFilterNames::activeColumn($this, $prop) ?? $prop;
    }

    /** Propriedade que guarda o filtro da coluna `$name`. */
    protected function _filterProp(string $name): string
    {
        return RefusedFilterNames::activeProp($this, $name) ?? $name;
    }

    /**
     * Valor que filtra. Num par, `user_id` preenchido pelo código vence: o campo
     * da barra não passa por cima dele.
     */
    protected function _filterValue(string $prop): mixed
    {
        return $this->_filterColumn($prop) === $prop ? ($this->$prop ?? null) : RefusedFilterNames::value($this, $prop);
    }

    /**
     * Grava o filtro por um caminho que sempre pôde mudar a coluna (link,
     * clique, visão salva, Limpar): o valor antigo de `user_id` sai junto.
     */
    protected function _writeFilter(string $prop, mixed $value): void
    {
        $this->$prop = $value;
        $column = $this->_filterColumn($prop);
        if ($column !== $prop) {
            $this->$column = is_array($this->$column ?? '') ? [] : '';
        }
    }

    /**
     * O valor está no endereço ou no pedido do navegador? Fora dele, veio só dos
     * parâmetros que outra tela passou no servidor (`:params="['user_id' =>
     * session('userid')]"`): isso limita a lista, e o campo da barra não muda.
     */
    private function _cameFromBrowser(string $key, mixed $value): bool
    {
        $request = array_merge($_GET ?? [], $_POST ?? []);
        if (!array_key_exists($key, $request)) {
            return false;
        }
        $sent = $request[$key];

        return is_array($value) || is_array($sent)
            ? $value === $sent
            : (is_scalar($value) && is_scalar($sent) && (string) $value === (string) $sent);
    }

    /** @return list<string> nomes com que um filtro da tela pode vir no link */
    protected function _filterLinkNames(): array
    {
        $names = [];
        foreach ($this->discoverFilterProps() as $name) {
            $names[] = $name;
            $names[] = $this->_filterColumn($name);
        }

        return array_values(array_unique($names));
    }

    /** Chave de `$source` com o valor do filtro `$prop`: a propriedade ou a coluna. */
    private function _filterKeyIn(array $source, string $prop): ?string
    {
        foreach ([$prop, $this->_filterColumn($prop)] as $key) {
            if (array_key_exists($key, $source)) {
                return $key;
            }
        }

        return null;
    }

    /** Metadados de um campo da barra com o nome da propriedade que guarda o filtro. */
    private function _filterField(array $field): array
    {
        $map = $this->_filterNameMap([$field]);
        if ($map !== []) {
            $field['attrs'] = RefusedFilterNames::renameAttrs($field['attrs'], $map);
        }

        return $field;
    }

    /** @return array<string,string> coluna => propriedade, só dos nomes que mudam nesta tela */
    private function _filterNameMap(array $fields): array
    {
        $map = [];
        foreach (RefusedFilterNames::inFields($fields) as $name) {
            $prop = $this->_filterProp($name);
            if ($prop !== $name) {
                $map[$name] = $prop;
            }
        }

        return $map;
    }

    /**
     * Os campos da barra e o miolo cru com os nomes desta tela. Chamado pelo
     * bloco compilado de <mad-*-filters> só quando ele cita um nome recusado.
     *
     * @internal
     * @param array<int,array<string,mixed>> $fields
     * @param array<string,mixed>            $wrapper
     * @return array{0:array<int,array<string,mixed>>,1:array<string,mixed>}
     */
    public function refusedFilterFields(array $fields, array $wrapper): array
    {
        $map = $this->_filterNameMap($fields);
        // Valor posto em `user_id` vence: o campo mostra ele, e não o digitado.
        foreach ($map as $prop) {
            $value = $this->_filterValue($prop);
            if ($value === ($this->$prop ?? null)) {
                continue;
            }
            \Mad\Component\MadRenderContext::overrideValue($this, $prop, $value);
            if (isset($this->form) && $this->form instanceof MadForm) {
                $this->form->set($prop, $value);
            }
        }

        return $map === []
            ? [$fields, $wrapper]
            : \Mad\Dashboard\MadDashFiltersCompiler::renameFields($fields, $wrapper, $map);
    }

    /**
     * Propriedades que pertencem ao FRAMEWORK: declaradas, com qualquer
     * visibilidade, por uma classe `Mad\` em algum ponto da herança (as da
     * própria trait entram pela classe que a usa). São estado e configuração do
     * componente — modelo, conexão, filtro fixo, colunas, ordenação padrão,
     * filtro por unidade — e não mudam de natureza quando a tela as redeclara
     * (`public array $baseFilters = [...]` continua sendo o filtro fixo).
     *
     * Mesmo critério do MadComponent::_isProtectedArrayProp(). Classe anônima
     * herda o nome do pai (`Mad\...\MadDataGrid@anonymous`): é a tela.
     *
     * @return array<string,true>
     */
    private static function _frameworkOwnedProps(string $class): array
    {
        static $cache = [];
        if (isset($cache[$class])) {
            return $cache[$class];
        }
        $own = [];
        for ($c = $class; $c !== false; $c = get_parent_class($c)) {
            if (str_contains($c, '@anonymous') || !str_starts_with($c, 'Mad\\')) {
                continue;
            }
            foreach ((new \ReflectionClass($c))->getProperties() as $p) {
                $own[$p->getName()] = true;
            }
        }

        return $cache[$class] = $own;
    }

    /**
     * O navegador pode escrever nesta propriedade pelas ações de filtro
     * (setProp / clearFilter)?
     *
     * Só o período da trait e os filtros que a TELA declarou
     * (discoverFilterProps) — menos o que ela mesma trava para o navegador
     * (_lockedStateProps, o gancho do MadComponent para estado da tela).
     * As duas ações são públicas, logo despacháveis pelo MadWire com o nome
     * que o cliente quiser; `property_exists` vale para propriedade protegida
     * e privada, e sem esta lista uma requisição trocava o modelo da listagem,
     * esvaziava o filtro fixo ou desligava o filtro por unidade.
     *
     * Nome que não é propriedade nenhuma (filtro que vive só no MadForm)
     * continua ignorado em silêncio. Propriedade que EXISTE e não é filtro é
     * requisição adulterada — ou tela antiga que usava setProp numa
     * propriedade qualquer —, e vai para o log.
     */
    private function _acceptsClientFilter(string $prop, string $action): bool
    {
        if (in_array($prop, ['mes', 'ano', 'dtIni', 'dtFim', 'preset'], true)) {
            return true;
        }
        if (in_array($prop, $this->discoverFilterProps(), true)
            && !$this->_filterIsLocked($prop)) {
            return true;
        }
        if ($prop !== '' && property_exists($this, $prop)) {
            $this->_warnRefusedFilterWrite($prop, $action);
        }

        return false;
    }

    /** Tela, usuário e nome da propriedade — nunca o valor. */
    private function _warnRefusedFilterWrite(string $prop, string $action, string $why = 'que não é filtro da tela'): void
    {
        // Quem tentou: sem sessão (tela pública, CLI) fica "-".
        $quem = null;
        try {
            $quem = function_exists('session') ? session('userid') : null;
        } catch (\Throwable) {
            // sessão indisponível — o aviso sai sem o usuário
        }

        $msg = sprintf(
            '[MadFilters] %s tentou alterar a propriedade "%s" de %s (usuário %s), %s — ignorado',
            $action,
            // O nome vem do cliente: só identificador vai para o log.
            (string) preg_replace('/[^A-Za-z0-9_]/', '?', substr($prop, 0, 64)),
            // Classe anônima traz um byte nulo + caminho no nome: fora do log.
            (string) preg_replace('/@anonymous.*$/s', '@anonymous', static::class),
            is_scalar($quem) && $quem !== '' ? (string) $quem : '-',
            $why,
        );

        try {
            \Illuminate\Support\Facades\Log::warning($msg);
        } catch (\Throwable $e) {
            error_log($msg);
        }
    }

    /** Subset de discoverFilterProps() — exclui props em $skipAutoFilter. */
    protected function autoFilterProps(): array
    {
        $skip = $this->skipAutoFilter ?? [];
        if (empty($skip)) return $this->discoverFilterProps();
        return array_values(array_filter(
            $this->discoverFilterProps(),
            fn($n) => !in_array($n, $skip, true) && !in_array($this->_filterColumn($n), $skip, true)
        ));
    }

    /** Resolve coluna mes/ano pra um model especifico via $periodFields. */
    protected function periodColumnFor(string $which, ?string $model = null): ?string
    {
        $pf = $this->periodFields ?? [];
        [$found, $perModel] = $this->_modelMapFind($pf, $model);
        if ($found && is_array($perModel)) {
            return !empty($perModel[$which]) ? (string) $perModel[$which] : null;
        }
        return !empty($pf[$which]) ? (string) $pf[$which] : null;
    }

    /**
     * Lookup tolerante em mapas keyed-por-model ($periodFields/$unitFields):
     * aceita a chave como veio da blade, o FQCN resolvido ou o basename —
     * antes um override keyed por FQCN silenciosamente nao pegava quando a
     * blade usava short-name. Retorna [found, value].
     */
    private function _modelMapFind(array $map, ?string $model): array
    {
        if ($model === null || $map === []) return [false, null];
        if (array_key_exists($model, $map)) return [true, $map[$model]];

        $cands = [basename(str_replace('\\', '/', $model))];
        try {
            $fqcn = ltrim(\Mad\Form\ModelOptionsLoader::resolveModelClass($model), '\\');
            array_unshift($cands, $fqcn, '\\' . $fqcn);
        } catch (\Throwable $e) {
        }
        foreach ($cands as $c) {
            if ($c !== $model && array_key_exists($c, $map)) return [true, $map[$c]];
        }
        return [false, null];
    }

    // ───────────────────────────────────────────────────────────────────
    // HANDLERS (publicos pra serem chamados via MadWire)
    // ───────────────────────────────────────────────────────────────────

    /**
     * Handler primario de submit do form de filtro.
     *
     * Filtro obrigatório vazio lança MadValidationException ANTES de gravar a
     * sessão e de recarregar: o handler do wire marca o campo, como no
     * formulário, e a tela continua mostrando a última busca válida.
     */
    public function onShow(): void
    {
        $this->syncFormFields();
        $this->assertRequiredFilters();
        $this->saveFilterSession();
        $this->applyFiltersChanged();
    }

    /** Alias publico — compatibilidade com submit="onFiltrar". */
    public function onFiltrar(): void { $this->onShow(); }

    /** Re-executa queries do dashboard/listagem sem alterar filtros. */
    public function onAtualizar(): void
    {
        $this->syncFormFields();
        $this->assertRequiredFilters();
        $this->applyFiltersChanged();
    }

    /**
     * Recusa a busca quando um filtro `required` do bloco está vazio.
     *
     * @throws \Mad\Form\MadValidationException ['campo' => 'O campo X é obrigatório.']
     */
    protected function assertRequiredFilters(): void
    {
        $errors = $this->requiredFilterErrors();
        if ($errors !== []) {
            throw new \Mad\Form\MadValidationException($errors, array_keys($this->requiredFilters));
        }
    }

    /**
     * Chaves (as de $requiredFilters) dos filtros obrigatórios sem valor.
     *
     * @return array<int,string>
     */
    protected function missingRequiredFilters(): array
    {
        $missing = [];
        foreach ($this->requiredFilters as $key => $def) {
            foreach ((array) ($def['fields'] ?? []) as $name) {
                if (self::_requiredValueIsEmpty($this->_requiredFilterValue((string) $name))) {
                    $missing[] = (string) $key;
                    break;
                }
            }
        }

        return $missing;
    }

    /**
     * Mensagem de cada filtro obrigatório vazio, na mesma redação do
     * formulário ("O campo Fim é obrigatório.").
     *
     * @return array<string,string>
     */
    protected function requiredFilterErrors(): array
    {
        $missing = $this->missingRequiredFilters();
        if ($missing === []) {
            return [];
        }

        $data = $rules = $attrs = [];
        foreach ($missing as $key) {
            $data[$key]  = '';
            $rules[$key] = 'required';
            $attrs[$key] = $this->_requiredFilterLabel($key);
        }

        return \Mad\Form\MadValidator::validate($data, $rules, [], $attrs);
    }

    /**
     * Valor atual de um filtro: a prop pública da tela (o que o `mad:model`
     * preenche) ou, sem prop declarada, o campo no MadForm.
     */
    private function _requiredFilterValue(string $name): mixed
    {
        if ($name === '' || $name[0] === '_') {
            return null;
        }
        $name = $this->_filterProp($name);
        if (property_exists($this, $name)) {
            $p = new \ReflectionProperty($this, $name);
            if ($p->isPublic() && !$p->isStatic()) {
                return $p->isInitialized($this) ? $this->_filterValue($name) : null;
            }
        }
        if (isset($this->form) && $this->form instanceof MadForm) {
            return $this->form->fields[$name] ?? null;
        }

        return null;
    }

    /** Vazio para o `required`: null, só espaços, [] ou lista só de vazios. */
    private static function _requiredValueIsEmpty(mixed $v): bool
    {
        if ($v === null || $v === []) return true;
        if (is_string($v)) return trim($v) === '';
        if (is_array($v)) {
            foreach ($v as $item) {
                if (!self::_requiredValueIsEmpty($item)) return false;
            }
            return true;
        }

        return false;
    }

    /**
     * Rótulo do campo na mensagem: o que o usuário vê na tela (postado pelo
     * wire em `mad_labels`) > o do schema do form > o do atributo `label` >
     * o nome.
     */
    private function _requiredFilterLabel(string $key): string
    {
        $posted = $_POST['mad_labels'][$key] ?? null;
        if (is_string($posted) && trim($posted) !== '') {
            return trim($posted);
        }
        $props = \Mad\Form\MadFormRegistry::requestFieldProps($key);
        $label = trim((string) ($props['label'] ?? ''));
        if ($label !== '') {
            return $label;
        }
        $label = trim((string) ($this->requiredFilters[$key]['label'] ?? ''));

        return $label !== '' ? $label : $this->_filterColumn($key);
    }

    /** Alias publico — compatibilidade com mad:click="onRefresh". */
    public function onRefresh(): void { $this->onAtualizar(); }

    /**
     * Defaults do periodo (boot e "Limpar"). Com $defaultToCurrentPeriod:
     *   month-year → mes/ano correntes (comportamento historico, mantido
     *                mesmo nos outros tipos por compatibilidade);
     *   date-range → dtIni = dia 1 do mes, dtFim = hoje (MTD — a janela que
     *                a comparacao 'mtd' espera). Antes ficava vazio e o
     *                dashboard abria agregando a TABELA INTEIRA, com a pill
     *                em "→ 0,0%" ate o usuario escolher um periodo;
     *   preset     → 'mes' (mes atual).
     * Com $defaultPeriod ('hoje', '7d', 'mes'…) vale o atalho declarado.
     */
    protected function _seedDefaultPeriod(): void
    {
        $default = $this->_defaultPeriodPreset();
        if ($default !== '') {
            $this->_seedPeriodFromPreset($default);
            return;
        }
        $useCurrent = $this->defaultToCurrentPeriod ?? false;
        $type       = $this->periodType ?? 'month-year';
        $this->mes   = $useCurrent ? date('m') : '';
        $this->ano   = $useCurrent ? date('Y') : '';
        $this->dtIni = $useCurrent && $type === 'date-range' ? date('Y-m-01') : '';
        $this->dtFim = $useCurrent && $type === 'date-range' ? date('Y-m-d') : '';
        $this->preset = $useCurrent && $type === 'preset' ? 'mes' : '';
    }

    /**
     * O atalho de período declarado em `$defaultPeriod`, na chave que
     * presetRange() entende, ou '' quando a tela não declara (ou declara um
     * nome que não existe: vale o comportamento de antes, com aviso no log).
     * Os nomes em inglês são apelidos: 'today' = 'hoje', 'last7' = '7d'…
     */
    protected function _defaultPeriodPreset(): string
    {
        $raw = strtolower(trim((string) ($this->defaultPeriod ?? '')));
        if ($raw === '') {
            return '';
        }
        $preset = [
            'today'      => 'hoje',
            'yesterday'  => 'ontem',
            'last7'      => '7d',
            'last30'     => '30d',
            'month'      => 'mes',
            'last-month' => 'mes_anterior',
            'quarter'    => 'trimestre',
            'year'       => 'ano',
            'last-year'  => 'ano_anterior',
        ][$raw] ?? $raw;
        if ($this->presetRange($preset)[0] === '') {
            $this->periodFilterWarning('[MadFilters] $defaultPeriod "' . $raw . '" ignorado em ' . static::class
                . ': use hoje, ontem, 7d, 30d, mes, mes_anterior, trimestre, ano ou ano_anterior.');

            return '';
        }

        return $preset;
    }

    /**
     * Período de abertura a partir de um atalho, no formato do tipo de período:
     *   date-range → dtIni/dtFim com o intervalo do atalho;
     *   preset     → o próprio atalho;
     *   month-year → mês e ano ('mes', 'mes_anterior'), só o ano ('ano',
     *                'ano_anterior') ou o mês corrente (o tipo não sabe dizer
     *                "hoje" nem "7 dias").
     */
    private function _seedPeriodFromPreset(string $preset): void
    {
        $this->mes = $this->ano = $this->dtIni = $this->dtFim = $this->preset = '';
        [$start, $end] = $this->presetRange($preset);

        switch ($this->periodType ?? 'month-year') {
            case 'date-range':
                $this->dtIni = substr($start, 0, 10);
                $this->dtFim = substr($end, 0, 10);
                break;
            case 'preset':
                $this->preset = $preset;
                break;
            case 'month-year':
                if ($preset === 'ano' || $preset === 'ano_anterior') {
                    $this->ano = substr($start, 0, 4);
                } elseif ($preset === 'mes_anterior') {
                    $this->mes = substr($start, 5, 2);
                    $this->ano = substr($start, 0, 4);
                } else {
                    $this->mes = date('m');
                    $this->ano = date('Y');
                }
                break;
        }
    }

    /** Reseta todos os filtros pros defaults. */
    public function onLimpar(): void
    {
        $this->_seedDefaultPeriod();

        foreach ($this->_clientFilterProps() as $name) {
            $this->_writeFilter($name, is_array($this->$name) ? [] : '');
        }

        $this->syncFormFields();
        $this->saveFilterSession();
        $this->applyFiltersChanged();
    }

    /** Seta mes + ano numa unica acao (preset buttons). */
    public function setMesAno(string $mes = '', string $ano = ''): void
    {
        $this->mes = $mes;
        $this->ano = $ano;
        $this->syncFormFields();
        $this->saveFilterSession();
        $this->applyFiltersChanged();
    }

    /**
     * Seta UM filtro da tela (ou o período) + persist + apply.
     *
     * Só filtro: ver _acceptsClientFilter(). Outra propriedade pública da tela
     * se escreve com `mad:model` no campo ou com uma ação própria.
     */
    public function setProp(string $prop, string $value = ''): void
    {
        $prop = $this->_filterProp($prop);
        if (!$this->_acceptsClientFilter($prop, 'setProp')) return;
        // Prop array (multi-select): string vira lista de 1 (vazio limpa) —
        // atribuicao direta fatalaria com TypeError.
        $this->_writeFilter($prop, is_array($this->$prop)
            ? ($value === '' ? [] : [$value])
            : $value);
        $this->syncFormFields();
        $this->saveFilterSession();
        $this->applyFiltersChanged();
    }

    /** Clear de filtro individual. '_period' limpa mes E ano. */
    public function clearFilter(string $name): void
    {
        // "a|b" limpa múltiplas props de um filtro composto (ex.: daterange
        // com name_start|name_end) num único wire.
        foreach (explode('|', $name) as $one) {
            $one = $this->_filterProp($one);
            if ($one === '_period') {
                $this->mes = '';
                $this->ano = '';
            } elseif ($this->_acceptsClientFilter($one, 'clearFilter')) {
                $current = $this->$one;
                $this->_writeFilter($one, is_array($current) ? [] : '');
            }
        }
        $this->syncFormFields();
        $this->saveFilterSession();
        $this->applyFiltersChanged();
    }


    // ───────────────────────────────────────────────────────────────────
    // BUILDER-NATIVE — applyPeriodo/Unit/AutoFilters aplicam filtros
    // direto num Eloquent Builder. Usados pelo grid e pelo baseQuery.
    // ───────────────────────────────────────────────────────────────────

    /** Builder-native de applyPeriodo. */
    public function applyPeriodoToQuery($q, ?string $model = null): void
    {
        $pt = $this->periodType ?? 'none';
        $df = $this->dateField ?? '';

        switch ($pt) {
            case 'month-year':
                if ($this->mes === '' && $this->ano === '') {
                    break;
                }
                $mesCol = $this->periodColumnFor('mes', $model);
                $anoCol = $this->periodColumnFor('ano', $model);
                $hasMes = $mesCol && $this->modelHasColumn($model, $mesCol);
                $hasAno = $anoCol && $this->modelHasColumn($model, $anoCol);
                // Tabela sem `mes`/`ano` (só tem data, ex.: dt_abertura): o filtro
                // não recortava nada e não avisava (#87). Com a coluna de data da
                // tela, o mês/ano recorta por ela.
                if (!$hasMes && !$hasAno) {
                    if ($df !== '' && $this->modelHasColumn($model, $df)) {
                        if ($this->mes !== '') $q->whereMonth(\Mad\Database\QuerySource::qualify($q, $df), '=', (int) $this->mes);
                        if ($this->ano !== '') $q->whereYear(\Mad\Database\QuerySource::qualify($q, $df), '=', (int) $this->ano);
                    } else {
                        $this->periodFilterWarning('[MadFilters] filtro mês/ano ignorado em ' . ($model ?: 'consulta')
                            . ': a tabela não tem colunas mes/ano e a tela não define $dateField. Use o período por data'
                            . ' (date-range com dtIni/dtFim) ou defina $dateField.');
                    }
                    break;
                }
                if ($this->mes !== '' && $hasMes) {
                    $q->where(\Mad\Database\QuerySource::qualify($q, $mesCol), '=', $this->mes);
                }
                if ($this->ano !== '' && $hasAno) {
                    $q->where(\Mad\Database\QuerySource::qualify($q, $anoCol), '=', $this->ano);
                }
                break;

            case 'date-range':
                if ($df === '' || !$this->modelHasColumn($model, $df)) break;
                $iniDb = self::_normalizeDateToDb($this->dtIni);
                $fimDb = self::_normalizeDateToDb($this->dtFim);
                if ($iniDb !== '') {
                    $q->where(\Mad\Database\QuerySource::qualify($q, $df), '>=', $iniDb);
                }
                if ($fimDb !== '') {
                    $q->where(\Mad\Database\QuerySource::qualify($q, $df), '<=', $fimDb . ' 23:59:59');
                }
                break;

            case 'preset':
                $this->applyPresetsToQuery($q);
                break;
        }
    }

    /**
     * Aviso de filtro de período que não pôde recortar (#87). Uma vez por
     * mensagem por requisição: o mesmo dashboard chama o filtro por cartão.
     */
    protected function periodFilterWarning(string $message): void
    {
        static $seen = [];
        if (isset($seen[$message])) {
            return;
        }
        $seen[$message] = true;
        try {
            \Illuminate\Support\Facades\Log::warning($message);
        } catch (\Throwable $e) {
            error_log($message);
        }
    }

    /** Builder-native de applyPresets. */
    protected function applyPresetsToQuery($q): void
    {
        $df = $this->dateField ?? '';
        if ($this->preset === '' || $df === '') {
            return;
        }
        $df = \Mad\Database\QuerySource::qualify($q, $df);
        if ($this->preset === 'custom') {
            // Range custom escolhido no dropdown: aplica dtIni/dtFim como o
            // modo date-range — antes retornava sem filtro NENHUM.
            $iniDb = self::_normalizeDateToDb($this->dtIni);
            $fimDb = self::_normalizeDateToDb($this->dtFim);
            if ($iniDb !== '') $q->where($df, '>=', $iniDb);
            if ($fimDb !== '') $q->where($df, '<=', $fimDb . ' 23:59:59');
            return;
        }
        [$start, $end] = $this->presetRange($this->preset);
        if ($start === '' || $end === '') {
            return;
        }
        if (str_ends_with($start, ' 00:00:00')) {
            $start = substr($start, 0, 10);
        }
        $q->where($df, '>=', $start);
        $q->where($df, '<=', $end);
    }

    /** Builder-native de applyUnit. */
    public function applyUnitToQuery($q, ?string $model = null): void
    {
        if (!($this->applyUnitFilter ?? false)) return;
        $unit = session('userunitid');
        if (!$unit) return;

        $col = $this->unitField ?? 'unit_id';
        [$found, $override] = $this->_modelMapFind($this->unitFields ?? [], $model);
        if ($found) {
            if ($override === null) return;
            $col = (string) $override;
        }
        $q->where(\Mad\Database\QuerySource::qualify($q, $col), '=', $unit);
    }

    /**
     * Builder-native de applyAutoFilters: aplica os valores das props públicas
     * direto no builder. O hook onSearch é aplicado por _applyOnSearch.
     */
    public function applyAutoFiltersToQuery($q, ?string $model = null, array $opts = []): void
    {
        $this->_forgetHiddenFilters();
        $only    = $opts['only']    ?? null;
        $exclude = $opts['exclude'] ?? [];
        // Colunas conhecidas da consulta (fonte da listagem sem model): prop que
        // não é coluna dela fica fora do automático — o nome do campo de filtro
        // virava coluna (`where "f_x" = ?`) e a lista zerava ou dava erro (#355).
        $columns = isset($opts['columns']) && is_array($opts['columns'])
            ? array_flip(array_map('strtolower', $opts['columns']))
            : null;

        foreach ($this->autoFilterProps() as $name) {
            $column = $this->_filterColumn($name);
            if (is_array($only) && !in_array($name, $only, true) && !in_array($column, $only, true)) continue;
            if (in_array($name, $exclude, true) || in_array($column, $exclude, true)) continue;

            $val = $this->_filterValue($name);
            if ($val === '' || $val === null || $val === []) continue;
            // Campo da barra com coluna de tabela ligada (`pessoa->celular`,
            // fórum #566): segue a relação, como o filtro da coluna da grade.
            $path = $this->_relationFilters[$name] ?? null;
            if (is_string($path) && $path !== '') {
                $this->_applyRelationAutoFilter($q, $name, $path, $val);
                continue;
            }
            // `filtro__user_id` filtra a coluna `user_id` (RefusedFilterNames).
            $name = $column;
            if ($model !== null && !$this->modelHasColumn($model, $name)) {
                // Campo calculado do Model com `#[FilterBy('cpf', 'cnpj')]`
                // (fórum #393): filtra nas colunas declaradas, com OU.
                $this->_applyAccessorAutoFilter($q, $model, $name, $val);
                continue;
            }
            if ($columns !== null && !isset($columns[strtolower($name)])) continue;

            // Coluna NUMÉRICA com valor que não é número: a opção do filtro não
            // é um valor da coluna, é uma faixa/categoria que a própria tela
            // trata (ex.: `estoque` com "baixo"/"zerado" no bloco de filtros do
            // usuário). Aplicar mesmo assim dava `where estoque = 'zerado'` —
            // zero linhas no SQLite, as linhas erradas no MySQL (o texto vira
            // 0), erro no Postgres — e nenhum aviso. Então o automático PULA.
            // Schema desconhecido segue como sempre.
            $numeric = $this->_isNumericColumn($model, $name);

            if (is_array($val)) {
                // Defesa em profundidade: nested array em whereIn = QueryException.
                $val = array_values(array_filter($val, 'is_scalar'));
                if ($numeric) {
                    $val = array_values(array_filter($val, 'is_numeric'));
                }
                if ($val === []) continue;
                $q->whereIn(\Mad\Database\QuerySource::qualify($q, $name), $val);
            } else {
                $op   = $this->autoFilterOpFor($name, $model);
                $vals = $this->_autoFilterValues($name, (string) $val);
                // like/starts/ends é busca por TEXTO pedida de propósito
                // (`filter-op=`): "ab" numa coluna de código achar nada é a
                // resposta certa, não um filtro a pular. Com máscara, o valor
                // sem ela pode ser o número que a coluna guarda (#557).
                if ($numeric && !in_array($op, ['like', 'starts', 'ends'], true)) {
                    $vals = array_values(array_filter($vals, 'is_numeric'));
                    if ($vals === []) continue;
                }
                // Com a tabela na frente: o onSearch pode ligar outra tabela com a
                // mesma coluna, e sem tabela o WHERE fica ambíguo (fórum #175).
                $this->_applyAutoFilterValues($q, \Mad\Database\QuerySource::qualify($q, $name), $vals, $op);
            }
        }
        // onSearch(Builder) é aplicado por _applyOnSearch (camada B); o antigo
        // contrato 2-arg foi removido — o hook hoje recebe só o Query Builder.
    }

    /**
     * Filtro automático de um campo CALCULADO do Model (accessor) que declara
     * as colunas em que filtra: `#[FilterBy('cpf', 'cnpj')]` (fórum #393).
     *
     * O valor vai a cada coluna declarada com o operador do campo e as colunas
     * se unem com OU ("123" acha o CPF OU o CNPJ com 123); `!=` nega o grupo
     * inteiro. Só valem colunas reais da tabela do Model
     * ({@see \Mad\Database\ModelAccessors::filterColumns()}); sem
     * declaração, o campo continua fora do automático, como antes.
     *
     * Operador: o declarado (`$autoFilterOps`/`filter-op=`) ou, sem ele, `like`
     * quando alguma coluna é texto e `=` nas outras. Coluna numérica com valor
     * que não é número sai do grupo (como no filtro de uma coluna só).
     */
    protected function _applyAccessorAutoFilter($q, string $modelClass, string $name, mixed $val): void
    {
        $columns = $this->_accessorFilterColumns($modelClass, $name);
        if ($columns === []) {
            return;
        }

        $declared = $this->_declaredFilterOp($name);
        $anyText  = false;
        foreach ($columns as $col) {
            if ($this->_isTextColumn($modelClass, $col)) {
                $anyText = true;
                break;
            }
        }
        $op = in_array($declared, self::AUTO_FILTER_OPS, true) ? $declared : ($anyText ? 'like' : '=');

        if (is_array($val)) {
            $vals = array_values(array_filter($val, 'is_scalar'));
            if ($vals === []) return;
            $op = 'in';
        } else {
            // Campo com máscara: o digitado e o valor sem máscara (#557).
            $vals = $this->_autoFilterValues($name, (string) $val);
        }

        $eligible = [];
        $perCol   = [];
        foreach ($columns as $col) {
            $numeric = $this->_isNumericColumn($modelClass, $col);
            $colVals = $vals;
            if ($numeric && $op === 'in') {
                if (array_filter($vals, 'is_numeric') === []) continue;
            } elseif ($numeric && !in_array($op, ['like', 'starts', 'ends'], true)) {
                $colVals = array_values(array_filter($vals, 'is_numeric'));
                if ($colVals === []) continue;
            }
            $qualified            = \Mad\Database\QuerySource::qualify($q, $col);
            $eligible[]           = $qualified;
            $perCol[$qualified]   = $colVals;
        }
        if ($eligible === []) return;

        \Mad\Database\ModelAccessors::whereAnyColumn($q, $eligible, $op, function ($w, string $col, string $o) use ($val, $perCol): void {
            if ($o === 'in') {
                $w->whereIn($col, array_values(array_filter((array) $val, 'is_scalar')));
                return;
            }
            $this->_applyAutoFilterValues($w, $col, $perCol[$col] ?? [(string) $val], $o);
        });
    }

    /**
     * Filtro automático de um campo da barra cujo nome é uma coluna de tabela
     * ligada (`pessoa->celular`, prop `pessoa__celular`, fórum #566).
     *
     * Segue a relação como o filtro da coluna da grade
     * ({@see \Mad\Database\RelationPath}): whereHas aninhado quando todo salto
     * é relação no mesmo banco (até 5 saltos); num único salto belongsTo para
     * outro banco, os ids de lá. As regras são as do automático, lidas na
     * coluna do destino: texto procura por pedaço, número pula valor que não é
     * número, lista vira IN, operador declarado (`filter-op=`) vale, máscara
     * procura também sem ela. Caminho que não se sabe percorrer ou coluna que
     * não existe: o campo não filtra (aviso no log) e a listagem não quebra.
     */
    protected function _applyRelationAutoFilter($q, string $name, string $path, mixed $val): void
    {
        $parts = \Mad\Database\RelationPath::parts($path);
        $model = $q instanceof \Illuminate\Database\Eloquent\Builder ? $q->getModel() : null;
        if ($parts === null || $model === null || count($parts) - 1 > \Mad\Database\RelationPath::MAX_HOPS) {
            self::_warnRelationFilter($name, $path, 'a consulta não é de um Model ou o caminho passa do limite de saltos');
            return;
        }
        $col = array_pop($parts);

        $hop    = count($parts) === 1 ? \Mad\Database\RelationPath::crossConnectionHop($model, $parts[0]) : null;
        $target = $hop['related'] ?? \Mad\Database\RelationPath::target($model, $parts);
        if ($target === null) {
            self::_warnRelationFilter($name, $path, 'relação desconhecida ou atravessando banco em mais de um salto');
            return;
        }
        $targetClass = get_class($target);
        if (!$this->modelHasColumn($targetClass, $col)) {
            self::_warnRelationFilter($name, $path, '"' . $col . '" não é coluna de ' . $target->getTable());
            return;
        }

        $numeric = $this->_isNumericColumn($targetClass, $col);
        if (is_array($val)) {
            $vals = array_values(array_filter($val, 'is_scalar'));
            if ($numeric) {
                $vals = array_values(array_filter($vals, 'is_numeric'));
            }
            if ($vals === []) return;
            $where = static function ($sub) use ($col, $vals): void {
                $sub->whereIn(\Mad\Database\QuerySource::qualify($sub, $col), $vals);
            };
        } else {
            $declared = $this->_declaredFilterOp($name);
            $op = in_array($declared, self::AUTO_FILTER_OPS, true)
                ? $declared
                : ($this->_isTextColumn($targetClass, $col) ? 'like' : '=');
            $vals = $this->_autoFilterValues($name, (string) $val);
            if ($numeric && !in_array($op, ['like', 'starts', 'ends'], true)) {
                $vals = array_values(array_filter($vals, 'is_numeric'));
                if ($vals === []) return;
            }
            $where = function ($sub) use ($col, $vals, $op): void {
                $this->_applyAutoFilterValues($sub, \Mad\Database\QuerySource::qualify($sub, $col), $vals, $op);
            };
        }

        if ($hop !== null) {
            $related = $hop['related']->newQuery();
            $where($related);
            $ids = $related->limit(self::RELATION_FILTER_ID_CAP + 1)->pluck($hop['ownerKey'])->all();
            if (count($ids) > self::RELATION_FILTER_ID_CAP) {
                array_pop($ids);
                self::_warnRelationFilter($name, $path, 'resultado limitado a ' . self::RELATION_FILTER_ID_CAP . ' registros do outro banco');
            }
            if ($ids === []) {
                $q->whereRaw('1 = 0');
            } else {
                $q->whereIn(\Mad\Database\QuerySource::qualify($q, $hop['fk']), $ids);
            }
            return;
        }

        $relPath = \Mad\Database\RelationPath::sameConnectionPath($model, $parts);
        if ($relPath === null) {
            self::_warnRelationFilter($name, $path, 'relação desconhecida');
            return;
        }
        $q->whereHas($relPath, $where);
    }

    /** Aviso no log, uma vez por campo e motivo, de que o campo da barra não filtrou. */
    private static function _warnRelationFilter(string $name, string $path, string $why): void
    {
        static $warned = [];
        $key = static::class . '|' . $name . '|' . $why;
        if (isset($warned[$key])) return;
        $warned[$key] = true;
        \Illuminate\Support\Facades\Log::warning(
            static::class . ': filtro "' . $name . '" (' . $path . ') ignorado: ' . $why . '.'
        );
    }

    /**
     * Colunas declaradas no accessor `$name` do Model `$modelClass` com
     * `#[FilterBy]`, já validadas contra a tabela. Lista vazia = não declarado.
     *
     * @return list<string>
     */
    protected function _accessorFilterColumns(string $modelClass, string $name): array
    {
        try {
            if (!class_exists($modelClass) || !is_subclass_of($modelClass, \Illuminate\Database\Eloquent\Model::class)) {
                return [];
            }
            return \Mad\Database\ModelAccessors::filterColumns(new $modelClass(), $name);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Campos do bloco de filtros que a condição em volta (`@if`/`@can`/…)
     * escondeu neste render. Chamado pelo bloco compilado de <mad-*-filters>
     * (MadDashFiltersCompiler) antes de a consulta ser montada. O valor que
     * vier do navegador para eles é descartado: o campo não aparece, e quem
     * não o vê não filtra por ele (#354).
     *
     * @param list<string> $names
     */
    public function hideFilterFields(array $names): void
    {
        $this->_hiddenFilters = array_values(array_unique(array_filter(
            array_map(fn ($n) => $this->_filterProp((string) $n), $names),
            static fn (string $n) => $n !== ''
        )));
        $this->_forgetHiddenFilters();
    }

    /**
     * Zera o valor dos filtros escondidos: a propriedade (só a que é filtro da
     * tela) e o campo do formulário, que é o que `form->getData()` lê no
     * onSearch.
     */
    protected function _forgetHiddenFilters(): void
    {
        if ($this->_hiddenFilters === []) {
            return;
        }
        $own  = $this->discoverFilterProps();
        $form = isset($this->form) && $this->form instanceof MadForm ? $this->form : null;
        foreach ($this->_hiddenFilters as $name) {
            $name = $this->_filterProp($name);
            if (in_array($name, $own, true)) {
                $this->_writeFilter($name, is_array($this->$name) ? [] : '');
            }
            if ($form !== null && array_key_exists($name, $form->fields)) {
                $form->set($name, is_array($form->fields[$name]) ? [] : '');
            }
        }
    }

    /**
     * Registra os operadores declarados no blade (`filter-op=`). Chamado pelo
     * bloco compilado de <mad-*-filters>, que renderiza ANTES do host (o
     * hoistFiltersOutOfHost garante a ordem), logo antes de a query ser montada.
     *
     * @param array<string,string> $ops coluna => operador
     */
    public function declareFilterOps(array $ops): void
    {
        foreach ($ops as $col => $op) {
            $op = strtolower(trim((string) $op));
            if ($col === '' || !in_array($op, self::AUTO_FILTER_OPS, true)) continue;
            $this->_filterOps[(string) $col]         = $op;
            $this->_madBladeFilterOps[(string) $col] = $op;
        }
    }

    /**
     * Operador declarado para a prop `$name`, em minúsculas, ou '' sem um
     * válido. Precedência: declaração do host ($autoFilterOps) > `filter-op=`
     * do blade (registrado neste request ou vindo no estado da tela).
     */
    protected function _declaredFilterOp(string $name): string
    {
        $column   = $this->_filterColumn($name);
        $prop     = $this->_filterProp($name);
        $declared = ($this->autoFilterOps ?? [])[$name]
            ?? ($this->autoFilterOps ?? [])[$column]
            ?? ($this->autoFilterOps ?? [])[$prop]
            ?? $this->_filterOps[$name]
            ?? $this->_filterOps[$column]
            ?? $this->_filterOps[$prop]
            ?? $this->_madBladeFilterOps[$name]
            ?? '';
        $declared = strtolower(trim(is_scalar($declared) ? (string) $declared : ''));

        return in_array($declared, self::AUTO_FILTER_OPS, true) ? $declared : '';
    }

    /**
     * Registra os filtros obrigatórios em $requiredFilters e congela os
     * filtros ATIVOS como texto em `$exportMeta['filters']` — o `{FILTERS}`
     * das bandas do PDF exportado pela grade.
     *
     * Chamado pelo bloco compilado de <mad-*-filters>, no render. Guardar o
     * TEXTO resolvido (e não a metadata) é deliberado: `$__dashFields` carrega
     * o `inner_b64` de cada <mad-select-field> e inflaria o mad_state, que
     * viaja em toda requisição AJAX da tela.
     *
     * Host sem `$exportMeta` (dashboards) não exporta — o método existe pra
     * todos os hosts da trait, mas só a grade tem exportação.
     *
     * O período (`daterange`) vai em palavras — "de 01/01/2026 a 31/12/2026",
     * "a partir de …", "até …" —, como o `{PERIOD}`: o chip da tela usa `→`,
     * `≥` e `≤`, e o PDF da grade desenha numa fonte que não tem esses sinais
     * (saíam como "?").
     *
     * @param array<int,array<string,mixed>> $fields metadata dos campos
     */
    public function declareFilterFields(array $fields): void
    {
        $fields = array_map(fn ($f) => is_array($f) ? $this->_filterField($f) : $f, $fields);
        $this->requiredFilters = self::requiredFiltersOf($fields);
        $this->_maskedFilters  = self::maskedFiltersOf($fields);
        // Soma em vez de trocar: tela com mais de um bloco de filtros não perde
        // o caminho dos campos do primeiro ao desenhar o segundo.
        $this->_relationFilters = self::relationFiltersOf($fields) + $this->_relationFilters;

        if (! property_exists($this, 'exportMeta')) {
            return;
        }

        $parts = [];
        foreach ($fields as $f) {
            $chip = $this->activeFiltersSummary([$f])[0] ?? null;
            if ($chip === null) continue;
            $value = ($f['type'] ?? '') === 'daterange'
                ? $this->_exportDateRangeLabel($f)
                : trim((string) ($chip['value'] ?? ''));
            if ($value === '') continue;
            $label = trim((string) ($chip['label'] ?? ''));
            $parts[] = $label !== '' ? ($label . ': ' . $value) : $value;
        }

        $this->exportMeta['filters'] = implode('  ·  ', $parts);
    }

    /**
     * O período de um `daterange` em palavras, para o texto da exportação:
     * as mesmas frases do `{PERIOD}` (`grid.period_range`,
     * `grid.filter_range_from`, `grid.filter_range_to`).
     */
    private function _exportDateRangeLabel(array $field): string
    {
        [$ini, $fim] = $this->_dateRangeEnds($field);
        if ($ini !== '' && $fim !== '') {
            return (string) __('grid.period_range', ['from' => $ini, 'to' => $fim]);
        }
        if ($ini !== '') {
            return (string) __('grid.filter_range_from', ['from' => $ini]);
        }
        if ($fim !== '') {
            return (string) __('grid.filter_range_to', ['to' => $fim]);
        }

        return '';
    }

    /**
     * Filtros com `required` na metadata compilada do bloco (MadDashFiltersCompiler).
     *
     * Só o atributo literal conta (`required`, `required="true"`); um
     * `:required="..."` é expressão de runtime e fica de fora. O daterange
     * exige as duas pontas e responde pelo `name_start`, que é onde o campo
     * mostra o erro.
     *
     * @param array<int,array<string,mixed>> $fields
     * @return array<string,array{label:string,fields:array<int,string>}>
     */
    public static function requiredFiltersOf(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $attrs = is_array($f['attrs'] ?? null) ? $f['attrs'] : [];
            if (!self::_attrIsOn($attrs['required'] ?? null)) continue;

            $label = $attrs['label'] ?? '';
            // Rótulo com Blade (`{{ __('x') }}`) só se resolve no render; aí
            // vale o que o wire posta em `mad_labels`.
            $label = is_string($label) && !str_contains($label, '{{') && !str_contains($label, '{!!')
                ? trim(strip_tags($label))
                : '';

            if (($f['type'] ?? '') === 'daterange') {
                $start = self::_firstAttr($attrs, ['name_start', 'name-start', 'nameStart']);
                $end   = self::_firstAttr($attrs, ['name_end', 'name-end', 'nameEnd']);
                $names = array_values(array_filter([$start, $end], fn ($n) => $n !== ''));
                if ($names === []) continue;
                $out[$names[0]] = ['label' => $label, 'fields' => $names];
                continue;
            }

            $name = self::_firstAttr($attrs, ['name']);
            if ($name === '') continue;
            $out[$name] = ['label' => $label, 'fields' => [$name]];
        }

        return $out;
    }

    /**
     * Campos de texto do bloco com máscara (fórum #557): nome => `strip-mask`.
     *
     * Só o literal conta: `mask="phone"`, ou `mask-by` com `mask-map` (a
     * máscara pelo valor de outro campo, fórum #381). Um `:mask="..."` é
     * expressão de runtime e fica de fora — pode não dar máscara nenhuma, e
     * tirar a pontuação de um texto livre mudaria a busca.
     *
     * @param array<int,array<string,mixed>> $fields
     * @return array<string,bool>
     */
    public static function maskedFiltersOf(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (($f['type'] ?? '') !== 'input') continue;
            $attrs = is_array($f['attrs'] ?? null) ? $f['attrs'] : [];
            $name  = self::_firstAttr($attrs, ['name']);
            if ($name === '') continue;

            $mask   = $attrs['mask'] ?? null;
            $by     = $attrs['mask-by'] ?? null;
            $map    = $attrs['mask-map'] ?? null;
            $masked = (is_string($mask) && trim($mask) !== '')
                || (is_string($by) && \Mad\Support\MadMask::maskByName($by) !== ''
                    && is_string($map) && \Mad\Support\MadMask::parseMap($map) !== []);
            if (!$masked) continue;

            $out[$name] = self::_attrIsOn($attrs['strip-mask'] ?? null);
        }

        return $out;
    }

    /**
     * Campos com coluna de tabela ligada, a partir dos metadados que o bloco
     * compilado passa (`path`, fórum #566). Só vale o caminho que corresponde
     * ao nome da prop do campo.
     *
     * @param array<int,array<string,mixed>> $fields
     * @return array<string,string> prop => caminho
     */
    public static function relationFiltersOf(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $path  = $f['path'] ?? null;
            $attrs = is_array($f['attrs'] ?? null) ? $f['attrs'] : [];
            $name  = is_string($attrs['name'] ?? null) ? $attrs['name'] : '';
            if (!is_string($path) || $name === '') continue;
            $parts = \Mad\Database\RelationPath::parts($path);
            if ($parts === null || \Mad\Database\RelationPath::propName($parts) !== $name) continue;
            $out[$name] = implode('->', $parts);
        }

        return $out;
    }

    /** Atributo booleano ligado: presença nua ou valor que não seja false/0/off/no. */
    private static function _attrIsOn(mixed $v): bool
    {
        if ($v === null || $v === false) return false;
        if ($v === true) return true;

        return !in_array(strtolower(trim((string) $v)), ['false', '0', 'off', 'no'], true);
    }

    /** Primeiro atributo string não vazio entre as grafias aceitas. */
    private static function _firstAttr(array $attrs, array $keys): string
    {
        foreach ($keys as $k) {
            $v = $attrs[$k] ?? null;
            if (is_string($v) && trim($v) !== '') return trim($v);
        }

        return '';
    }

    /**
     * Operador do filtro automatico de uma prop.
     *
     * Precedencia: declaracao do host ($autoFilterOps) > `filter-op=` do blade
     * > default pelo TIPO da coluna.
     *
     * O default e a correcao do bug que motivou isto: o filtro lateral sempre
     * comparou com `=`, entao "parte do nome" nunca achava nada — enquanto o
     * filtro por COLUNA da mesma grid, com a mesma cara, usava `LIKE '%v%'`.
     * Coluna de texto passa a procurar por pedaco; o resto continua igualdade.
     * Schema desconhecido cai em `=` (comportamento historico).
     */
    protected function autoFilterOpFor(string $name, ?string $model = null): string
    {
        $declared = $this->_declaredFilterOp($name);
        if ($declared !== '') {
            return $declared;
        }

        return $this->_isTextColumn($model, $this->_filterColumn($name)) ? 'like' : '=';
    }

    /**
     * Valores que o filtro automático procura para a prop `$name` (fórum #557).
     *
     * Campo de filtro com máscara ({@see $_maskedFilters}): o digitado OU o
     * valor sem máscara — só letras e dígitos, como o `strip-mask` grava —,
     * porque a coluna pode guardar o número em outro formato (a grade o
     * mostra formatado de qualquer jeito). Com `strip-mask` no campo de
     * filtro, só o valor sem máscara. Sem máscara, vazio sem ela ou igual ao
     * digitado: só o digitado, sem condição repetida.
     *
     * @return list<string>
     */
    protected function _autoFilterValues(string $name, string $val): array
    {
        $masks = $this->_maskedFilters ?? [];
        if (is_array($masks) && !array_key_exists($name, $masks)) {
            $name = $this->_filterProp($name);
        }
        if (!is_array($masks) || !array_key_exists($name, $masks)) {
            return [$val];
        }
        $plain = \Mad\Support\MadMask::strip($val);
        if ($plain === '' || $plain === $val) {
            return [$val];
        }

        return $masks[$name] ? [$plain] : [$val, $plain];
    }

    /**
     * Aplica o operador do filtro automático a um ou mais valores da mesma
     * coluna. Vários valores (#557) vão em OU, num grupo entre parênteses, para
     * não abrir a busca para fora do E dos outros filtros. `!=` exige as duas
     * condições: "diferente" de qualquer das formas.
     *
     * @param list<string> $vals
     */
    protected function _applyAutoFilterValues($q, string $col, array $vals, string $op): void
    {
        if (count($vals) === 1) {
            $this->_applyAutoFilterWhere($q, $col, $vals[0], $op);
            return;
        }
        if ($op === '!=') {
            foreach ($vals as $v) {
                $this->_applyAutoFilterWhere($q, $col, $v, $op);
            }
            return;
        }
        $q->where(function ($group) use ($col, $vals, $op): void {
            foreach ($vals as $v) {
                $group->orWhere(function ($one) use ($col, $v, $op): void {
                    $this->_applyAutoFilterWhere($one, $col, $v, $op);
                });
            }
        });
    }

    /**
     * Aplica um operador do filtro automatico no builder.
     *
     * like/starts/ends vao por `whereLike()`: sem diferenciar maiusculas em
     * qualquer banco (`ilike` no Postgres, onde o `like` cru e case-sensitive).
     */
    protected function _applyAutoFilterWhere($q, string $col, string $val, string $op): void
    {
        switch ($op) {
            case 'like':   $q->whereLike($col, '%' . $val . '%'); break;
            case 'starts': $q->whereLike($col, $val . '%');       break;
            case 'ends':   $q->whereLike($col, '%' . $val);       break;
            default:       $q->where($col, $op, $val);
        }
    }

    /**
     * A coluna do model e textual? Falso tambem quando o schema e desconhecido
     * — na duvida mantem o `=` historico em vez de trocar a semantica de uma
     * tela publicada.
     *
     * Casa pelo RADICAL do tipo nativo porque cada driver escreve o seu:
     * varchar / character varying / nvarchar / bpchar / longtext / citext.
     */
    protected function _isTextColumn(?string $modelClass, string $column): bool
    {
        $type = $this->columnTypeOf($modelClass, $column);
        if ($type === '' || strpos($type, 'json') !== false) return false;

        return $type === 'string'
            || strpos($type, 'char') !== false
            || strpos($type, 'text') !== false;
    }

    /**
     * A coluna do model e numerica? Falso tambem quando o schema e
     * desconhecido (comportamento historico).
     *
     * Casa pelo RADICAL de cada palavra do tipo nativo, sem os digitos do fim:
     * int4/int8/float8 (Postgres), bigint unsigned / tinyint (MySQL),
     * integer / double precision / unsigned big int (SQLite). Palavra inteira
     * de proposito — `point` e `interval` contem "int" e nao sao numero.
     */
    protected function _isNumericColumn(?string $modelClass, string $column): bool
    {
        $type = $this->columnTypeOf($modelClass, $column);
        if ($type === '') return false;

        $radicals = [
            'int', 'integer', 'tinyint', 'smallint', 'mediumint', 'bigint',
            'serial', 'smallserial', 'bigserial',
            'decimal', 'dec', 'numeric', 'number', 'float', 'double', 'real',
            'money', 'smallmoney',
        ];
        foreach (preg_split('/[^a-z0-9]+/', $type, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (in_array(rtrim($word, '0123456789'), $radicals, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tipo da coluna segundo o schema, '' quando indisponivel. Cacheado junto
     * com tableColumns() — a pergunta e por request, nao por linha.
     */
    protected function columnTypeOf(?string $modelClass, string $column): string
    {
        if (!$modelClass || $column === '' || strpos($column, '(') !== false) return '';

        // Model fora do schema (estrutura de dados, fórum #561): o tipo vem do
        // metadado da própria consulta, lido junto com as colunas.
        $modelKey = $this->_filtersDb() . '.' . $modelClass;
        $this->tableColumns($this->_filtersDb(), $modelClass);
        if (isset(self::$__queryColumnTypes[$modelKey])) {
            $name = strpos($column, '.') !== false ? substr($column, strrpos($column, '.') + 1) : $column;
            return self::$__queryColumnTypes[$modelKey][$name] ?? '';
        }

        $key = $this->_filtersDb() . '.' . $modelClass . '.' . $column;
        if (isset(self::$__columnTypeCache[$key])) {
            return self::$__columnTypeCache[$key];
        }

        $type = '';
        try {
            $resolved = $modelClass;
            if (!class_exists($resolved)) {
                $resolved = \Mad\Form\ModelOptionsLoader::resolveModelClass($modelClass);
            }
            if (class_exists($resolved)) {
                $instance = new $resolved();
                if ($instance instanceof \Illuminate\Database\Eloquent\Model) {
                    $type = (string) $instance->getConnection()->getSchemaBuilder()
                        ->getColumnType($instance->getTable(), $column);
                }
            }
        } catch (\Throwable $e) {
            // Driver sem introspeccao de tipo (ou coluna inexistente): cai no
            // comportamento historico em vez de derrubar a listagem.
            $type = '';
        }

        return self::$__columnTypeCache[$key] = strtolower($type);
    }

    /**
     * Invoca o hook onSearch aplicando-o num Eloquent Builder.
     * Detecta o contrato:
     *   - onSearch(Builder $q [, $model])  → aplica $q->where direto.
     *   - onSearch()                       → legado (grid/kanban), aplica no builder.
     */
    /** Query\Builder subjacente — tolera Eloquent|Query Builder. */
    protected function _queryBuilder($q)
    {
        return method_exists($q, 'getQuery') ? $q->getQuery() : $q;
    }

    protected function _applyOnSearch($q, ?string $model = null): void
    {
        if (!method_exists($this, 'onSearch')) return;
        try {
            $ref  = new \ReflectionMethod($this, 'onSearch');
            $n    = $ref->getNumberOfParameters();
            $p    = $ref->getParameters();
            $type = (isset($p[0]) && $p[0]->getType()) ? ltrim((string) $p[0]->getType(), '?\\') : '';

            if ($n >= 1 && str_contains($type, 'Builder')) {
                // `onSearch(Builder $q)` do Eloquent numa fonte do construtor de
                // consultas (sourceQuery): recebe a mesma consulta embrulhada (#355).
                $arg = $q instanceof \Illuminate\Database\Query\Builder && static::_hookWantsEloquent($p[0]->getType())
                    ? static::_eloquentOver($q)
                    : $q;
                $n >= 2 ? $this->onSearch($arg, $model) : $this->onSearch($arg);
            } elseif ($n === 0) {
                // onSearch() 0-arg ainda pode setar $this->searchQuery (closure que
                // recebe o builder).
                $this->onSearch();
            }
        } catch (\Throwable $e) {
            // O recorte por permissão de muitas telas mora no onSearch. Antes a
            // falha ia para o log e a consulta seguia SEM ele: grade, exportação,
            // kanban e calendário mostravam todas as linhas (fw#628).
            $this->_failClosedOnSearch($q, $e);
        }
    }

    /**
     * O `onSearch` (ou o closure `searchQuery` que ele montou) falhou NESTA
     * requisição: a consulta saiu fechada e a tela avisa. Não é estado
     * serializado — cada requisição decide de novo.
     */
    protected bool $_onSearchFailed = false;

    /** Detalhe técnico (sem segredo) da falha, só com APP_DEBUG ligado. */
    protected string $_onSearchFailedDetail = '';

    /**
     * Falha fechada: a consulta não devolve linha nenhuma, a falha vai para o
     * log com a pilha e a tela fica sabendo ($_onSearchFailed).
     *
     * Fechar no fim, e não só aqui: o gancho pode ter posto um `orWhere` no
     * topo da consulta antes de lançar, e camadas seguintes (o closure do
     * `onSearch()` sem argumento) ainda acrescentam condições. Na hora de
     * executar, tudo o que a consulta tiver vira `1 = 0 and (…)`.
     */
    protected function _failClosedOnSearch($q, \Throwable $e): void
    {
        $b = $this->_queryBuilder($q);
        $b->whereRaw('1 = 0');
        $b->beforeQuery(static function ($query): void {
            $nested = $query->forNestedWhere();
            $nested->wheres = $query->wheres;
            $nested->bindings['where'] = $query->bindings['where'];
            $query->wheres = [];
            $query->bindings['where'] = [];
            $query->whereRaw('1 = 0');
            $query->addNestedWhereQuery($nested);
        });

        if (! $this->_onSearchFailed) {
            \Mad\Ui\MadUserError::report($e, static::class . '::onSearch');
            if (filter_var(config('app.debug', false), FILTER_VALIDATE_BOOL)) {
                $this->_onSearchFailedDetail = \Mad\Ui\MadErrorRedactor::describe($e);
            }
        }
        $this->_onSearchFailed = true;
    }

    /**
     * Aviso da tela quando o `onSearch` falhou: nenhuma linha aparece porque
     * os filtros da tela não puderam ser aplicados. '' quando não falhou.
     */
    protected function _onSearchFailedMessage(): string
    {
        if (! $this->_onSearchFailed) {
            return '';
        }
        $msg = mad_t('mad.filters.search_failed');
        if ($msg === 'mad.filters.search_failed') {
            $msg = 'Não foi possível aplicar os filtros desta tela, por isso nenhum registro é mostrado. Avise o administrador.';
        }

        return $this->_onSearchFailedDetail !== '' ? $msg . ' (' . $this->_onSearchFailedDetail . ')' : $msg;
    }

    /** O aviso acima pronto para a tela (caixa de alerta), '' quando não falhou. */
    protected function _onSearchFailedNotice(): string
    {
        $msg = $this->_onSearchFailedMessage();
        if ($msg === '') {
            return '';
        }

        return '<div class="mad-alert mad-alert-danger mad-search-failed" role="alert" style="margin-bottom:var(--mad-s3);">'
            . '<i data-lucide="circle-alert" style="flex-shrink:0;width:16px;height:16px;margin-top:1px;"></i>'
            . '<div style="flex:1;font-size:var(--mad-text-sm);">' . e($msg) . '</div></div>';
    }

    /**
     * O parâmetro do gancho só aceita o Builder do Eloquent (não o do construtor
     * de consultas)? Sem tipo, `mixed` ou união com o de consultas: não.
     */
    protected static function _hookWantsEloquent(?\ReflectionType $type): bool
    {
        if ($type === null) {
            return false;
        }
        $eloquent = false;
        foreach ($type instanceof \ReflectionUnionType ? $type->getTypes() : [$type] as $t) {
            if (!$t instanceof \ReflectionNamedType) {
                continue;
            }
            $name = $t->getName();
            if (in_array($name, ['mixed', 'object'], true) || is_a(\Illuminate\Database\Query\Builder::class, $name, true)) {
                return false;
            }
            $eloquent = $eloquent || is_a(\Illuminate\Database\Eloquent\Builder::class, $name, true);
        }

        return $eloquent;
    }

    /**
     * Um Builder do Eloquent por cima de uma consulta do construtor: `where`,
     * `when`, `orderBy`… caem na MESMA consulta. O model é neutro — só serve ao
     * `where(function ($q) { … })` aninhado; a fonte (`from`) não muda.
     */
    protected static function _eloquentOver(\Illuminate\Database\Query\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        $model = new class extends \Illuminate\Database\Eloquent\Model {
            protected $table = 'mad_src';
        };
        $model->setConnection($q->getConnection()->getName());
        $eb = new \Illuminate\Database\Eloquent\Builder($q);
        (function ($m) { $this->model = $m; })->call($eb, $model);

        return $eb;
    }

    /**
     * Builder do período/unit/auto-filters atual (:query) — F5 puro-builder.
     * Os hosts (dashboard/grid) usam via :query="$that->baseQuery(Model::class)".
     */
    public function baseQuery(string $model, array $opts = []): \Illuminate\Database\Eloquent\Builder
    {
        return $this->baseQueryNative($model, $opts);
    }

    /**
     * Builder-native de período+unit+auto-filters direto no Eloquent Builder,
     * sem camada intermediária (Fase 4c-1; baseQuery delega aqui).
     */
    public function baseQueryNative(string $model, array $opts = []): \Illuminate\Database\Eloquent\Builder
    {
        $class = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
        $query = $class::query();
        if (($opts['period'] ?? true) !== false) {
            $this->applyPeriodoToQuery($query, $model);
        }
        if (($opts['unit'] ?? true) !== false) {
            $this->applyUnitToQuery($query, $model);
        }
        $this->applyAutoFiltersToQuery($query, $model, $opts);
        return $query;
    }

    // ───────────────────────────────────────────────────────────────────
    // SCHEMA HELPERS
    // ───────────────────────────────────────────────────────────────────

    /**
     * Lista colunas reais da tabela do model. Cache por request.
     *
     * Model que não é uma tabela do schema — a estrutura de dados, cuja
     * consulta parte de uma subconsulta (`fromSub`), ou tabela que o schema não
     * conhece — tem as colunas lidas da PRÓPRIA consulta (fórum #561). Antes o
     * schema devolvia vazio, o guard virava fail-open e o campo de filtro que a
     * tela trata no onSearch entrava como `where <campo>`: "Unknown column".
     */
    protected function tableColumns(string $database, string $modelClass): array
    {
        $key = $database . '.' . $modelClass;
        if (isset(self::$__columnsCache[$key])) {
            return self::$__columnsCache[$key];
        }

        $cols = [];
        try {
            // Blades passam short-name ('Cliente'); sem resolver, class_exists
            // falhava e o guard modelHasColumn virava fail-open permanente.
            $resolved = $modelClass;
            if (!class_exists($resolved)) {
                $resolved = \Mad\Form\ModelOptionsLoader::resolveModelClass($modelClass);
            }
            if (!class_exists($resolved)) {
                self::$__columnsCache[$key] = [];
                return [];
            }
            $instance = new $resolved();

            // Model Eloquent puro: lista colunas pela connection do próprio
            // model — sem transação explícita.
            if ($instance instanceof \Illuminate\Database\Eloquent\Model) {
                $base = self::_modelBaseQuery($instance);
                if ($base !== null && !is_string($base->from)) {
                    return $this->_rememberQueryColumns($key, $base);
                }
                $cols = $instance->getConnection()->getSchemaBuilder()->getColumnListing($instance->getTable());
                if ($cols === [] && $base !== null && !self::_schemaKnowsTable($instance)) {
                    return $this->_rememberQueryColumns($key, $base);
                }
                self::$__columnsCache[$key] = $cols;
                return $cols;
            }

            if (method_exists($instance, 'getAttributes')) {
                $attrs = $instance->getAttributes();
                if (is_array($attrs) && count($attrs) > 0) {
                    self::$__columnsCache[$key] = $attrs;
                    return $attrs;
                }
            }

            $entity = $instance->getTable();
            if (!$entity) {
                self::$__columnsCache[$key] = [];
                return [];
            }

            $cols = \Illuminate\Support\Facades\Schema::connection($database)->getColumnListing($entity);
        } catch (\Throwable $e) {
            $cols = [];
        }

        self::$__columnsCache[$key] = $cols;
        return $cols;
    }

    /**
     * Retorna true se a tabela do model tem a coluna (ou se schema desconhecido
     * — fail-open). Model fora do schema cujas colunas nem a própria consulta
     * deu para ler fecha: nada que não seja coluna conhecida vira `where`.
     */
    protected function modelHasColumn(?string $modelClass, string $column): bool
    {
        if (!$modelClass) return true;
        if ($column === '') return false;

        $colName = $column;
        if (strpos($colName, '(') !== false) return true;
        if (strpos($colName, '.') !== false) {
            $colName = substr($colName, strrpos($colName, '.') + 1);
        }

        $cols = $this->tableColumns($this->_filtersDb(), $modelClass);
        if (empty($cols)) {
            return !isset(self::$__queryColumnTypes[$this->_filtersDb() . '.' . $modelClass]);
        }
        return in_array($colName, $cols, true);
    }

    /** Consulta base do Model (com o `fromSub` de uma estrutura), sem escopos globais. */
    private static function _modelBaseQuery(\Illuminate\Database\Eloquent\Model $instance): ?\Illuminate\Database\Query\Builder
    {
        try {
            return $instance->newModelQuery()->getQuery();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** O schema conhece a tabela do Model? Na dúvida (introspecção falhou), sim: fail-open histórico. */
    private static function _schemaKnowsTable(\Illuminate\Database\Eloquent\Model $instance): bool
    {
        try {
            return $instance->getConnection()->getSchemaBuilder()->hasTable($instance->getTable());
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Lê colunas e tipos da consulta do Model sem trazer linha (`limit 0` +
     * metadado do PDO, como a fonte por consulta da listagem) e guarda no
     * cache do request. Falhou: fica vazio e marcado — fail-closed.
     *
     * @return list<string>
     */
    private function _rememberQueryColumns(string $key, \Illuminate\Database\Query\Builder $base): array
    {
        $types = [];
        try {
            $probe = (clone $base)->limit(0);
            $conn  = $probe->getConnection();
            $read  = static function () use ($probe, $conn): array {
                $stmt = $conn->getReadPdo()->prepare($probe->toSql());
                $conn->bindValues($stmt, $conn->prepareBindings($probe->getBindings()));
                $stmt->execute();
                $out = [];
                for ($i = 0, $n = $stmt->columnCount(); $i < $n; $i++) {
                    $meta = $stmt->getColumnMeta($i);
                    if (is_array($meta) && ($meta['name'] ?? '') !== '') {
                        $out[(string) $meta['name']] = self::_metaColumnType($meta);
                    }
                }
                $stmt->closeCursor();
                return $out;
            };
            // Dentro de transação, num savepoint: no Postgres um SELECT que
            // falha abortaria a transação inteira de quem chamou.
            $types = $conn->transactionLevel() > 0 ? $conn->transaction($read) : $read();
        } catch (\Throwable $e) {
            error_log('[MadFilters] colunas de ' . $key . ' ilegíveis; filtro automático só por coluna conhecida: ' . $e->getMessage());
            $types = [];
        }

        self::$__queryColumnTypes[$key] = $types;
        return self::$__columnsCache[$key] = array_keys($types);
    }

    /**
     * Tipo de uma coluna a partir do metadado do PDO, no mesmo vocabulário do
     * schema (o que `_isTextColumn`/`_isNumericColumn` entendem). O tipo
     * declarado vence (SQLite, SQL Server); o MySQL fala o nome do protocolo
     * (VAR_STRING, LONG, NEWDECIMAL…); o Postgres já fala o do schema.
     * Expressão sem tipo conhecido: ''.
     */
    private static function _metaColumnType(array $meta): string
    {
        foreach ($meta as $k => $v) {
            if (is_string($k) && str_ends_with($k, ':decl_type') && is_string($v) && $v !== '') {
                return strtolower($v);
            }
        }

        $native = strtolower((string) ($meta['native_type'] ?? ''));

        return match ($native) {
            'var_string', 'string' => 'varchar',
            'blob'                 => 'text',
            'tiny'                 => 'tinyint',
            'short'                => 'smallint',
            'long', 'int24'        => 'int',
            'longlong'             => 'bigint',
            'newdecimal'           => 'decimal',
            'null'                 => '',
            default                => $native,
        };
    }

    // ───────────────────────────────────────────────────────────────────
    // PRESET RANGES
    // ───────────────────────────────────────────────────────────────────

    /**
     * Normaliza data display ('d/m/Y') ou DB ('Y-m-d') pra DB format.
     * Tolerante: aceita strings com/sem hora, fallback strtotime.
     */
    private static function _normalizeDateToDb(string $v): string
    {
        $v = trim($v);
        if ($v === '') return '';
        // Ja em formato DB? Valida componentes (rejeita 9999-99-99).
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(\s.*)?$/', $v, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? substr($v, 0, 10) : '';
        }
        // d/m/Y e d-m-Y estritos: getLastErrors barra rollover (31/02→03/03)
        // e parciais ('04/07'). Em inglês a tela mostra mês/dia (fw#586).
        foreach (\Mad\Support\DateMask::monthFirst() ? ['m/d/Y', 'm-d-Y'] : ['d/m/Y', 'd-m-Y'] as $fmt) {
            $dt  = \DateTime::createFromFormat('!' . $fmt, substr($v, 0, 10));
            $err = \DateTime::getLastErrors();
            $clean = $err === false || (($err['warning_count'] ?? 0) === 0 && ($err['error_count'] ?? 0) === 0);
            if ($dt && $clean) return $dt->format('Y-m-d');
        }
        // String com barra que nao casou d/m/Y: NAO cair no strtotime — ele
        // interpreta m/d/Y americano ('04/07' viraria 7 de abril).
        if (str_contains($v, '/')) return '';
        $ts = strtotime($v);
        return $ts ? date('Y-m-d', $ts) : '';
    }

    /** Retorna [start, end] em formato 'Y-m-d H:i:s' pra um preset. */
    public function presetRange(string $preset): array
    {
        // Ancora no meio-dia: aritmetica N*86400 nunca troca de dia civil
        // atravessando transicao de DST (offset maximo 1h).
        $noon = strtotime(date('Y-m-d 12:00:00'));
        switch ($preset) {
            case 'hoje':
                return [date('Y-m-d 00:00:00'), date('Y-m-d 23:59:59')];
            case 'ontem':
                return [
                    date('Y-m-d 00:00:00', $noon - 86400),
                    date('Y-m-d 23:59:59', $noon - 86400),
                ];
            case '7d':
                return [
                    date('Y-m-d 00:00:00', $noon - 6 * 86400),
                    date('Y-m-d 23:59:59'),
                ];
            case '30d':
                return [
                    date('Y-m-d 00:00:00', $noon - 29 * 86400),
                    date('Y-m-d 23:59:59'),
                ];
            case 'mes':
                return [date('Y-m-01 00:00:00'), date('Y-m-t 23:59:59')];
            case 'mes_anterior':
                $first = strtotime('first day of last month');
                $last  = strtotime('last day of last month');
                return [
                    date('Y-m-d 00:00:00', $first),
                    date('Y-m-d 23:59:59', $last),
                ];
            case 'trimestre':
                $m = (int) date('m');
                $y = (int) date('Y');
                $q = (int) floor(($m - 1) / 3) + 1;
                $startMonth = ($q - 1) * 3 + 1;
                $endMonth   = $startMonth + 2;
                $endDate    = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $y, $endMonth)));
                return [
                    sprintf('%d-%02d-01 00:00:00', $y, $startMonth),
                    $endDate . ' 23:59:59',
                ];
            case 'ano':
                $y = (int) date('Y');
                return [sprintf('%d-01-01 00:00:00', $y), sprintf('%d-12-31 23:59:59', $y)];
            case 'ano_anterior':
                $y = (int) date('Y') - 1;
                return [sprintf('%d-01-01 00:00:00', $y), sprintf('%d-12-31 23:59:59', $y)];
            default:
                return ['', ''];
        }
    }

    // ───────────────────────────────────────────────────────────────────
    // CHIPS / LABELS / SUMMARY (consumidos por dash-filters-*.blade)
    // ───────────────────────────────────────────────────────────────────

    /**
     * As duas pontas de um `daterange` como texto de exibição: o hook
     * `filterValueLabel` do host vence; senão `Y-m-d` vira `d/m/Y`.
     *
     * @return array{0:string,1:string} [início, fim] ('' = ponta vazia)
     */
    private function _dateRangeEnds(array $field): array
    {
        $fmt = function (string $prop): string {
            if ($prop === '' || !property_exists($this, $prop)) {
                return '';
            }
            $v = (string) $this->_filterValue($prop);
            if ($v === '') {
                return '';
            }
            if (method_exists($this, 'filterValueLabel')) {
                try {
                    $custom = $this->filterValueLabel($prop, $v);
                    if (is_string($custom) && $custom !== '') {
                        return $custom;
                    }
                } catch (\Throwable $e) {
                }
            }
            return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)
                ? "{$m[3]}/{$m[2]}/{$m[1]}"
                : $v;
        };

        return [$fmt($field['attrs']['name_start'] ?? ''), $fmt($field['attrs']['name_end'] ?? '')];
    }

    /** Resolve label exibivel pro valor atual de um filter field metadata. */
    public function resolveFilterLabel(array $field): string
    {
        $field = $this->_filterField($field);
        // daterange: "01/01/2026 → 31/12/2026" (hook filterValueLabel do host
        // vence a formatação default de cada ponta; um lado só = "a partir de"
        // / "até").
        if (($field['type'] ?? '') === 'daterange') {
            [$ini, $fim] = $this->_dateRangeEnds($field);
            if ($ini !== '' && $fim !== '') {
                return "{$ini} → {$fim}";
            }
            if ($ini !== '') {
                return "≥ {$ini}";
            }
            if ($fim !== '') {
                return "≤ {$fim}";
            }

            return '';
        }

        // Fora do ramo daterange o rótulo sai da prop nomeada pelo campo. A
        // atribuição existia e foi perdida num refactor: sem ela o `$this->$name`
        // abaixo lia uma variável indefinida e TODO filtro não-daterange saía em
        // branco nos chips e na barra de filtros.
        $name = $field['attrs']['name'] ?? '';
        if ($name === '' || !property_exists($this, $name)) {
            return '';
        }

        // '__single' = item isolado de um filtro multi-valor (recursão abaixo)
        $value = array_key_exists('__single', $field) ? $field['__single'] : $this->_filterValue($name);
        if ($value === '' || $value === null || $value === []) {
            return '';
        }

        // Hook do host: label custom por prop (ex.: select com :items dinâmico
        // guarda o ID — o inner do compiler não tem <option> literal pra
        // resolver o nome). Retorno não-vazio vence qualquer estratégia abaixo.
        if (method_exists($this, 'filterValueLabel')) {
            try {
                $custom = $this->filterValueLabel($name, $value);
                if (is_string($custom) && $custom !== '') {
                    return $custom;
                }
            } catch (\Throwable $e) {
                // label é cosmético — nunca derruba a toolbar
            }
        }

        $type = $field['type'] ?? '';

        // Liga/desliga: ligado lê "Sim", não o valor gravado ("1", "S"...).
        $toggle = self::_toggleValues($field);
        if ($toggle !== null && !is_array($value) && (string) $value === $toggle[0]) {
            return mad_t('mad.gridcf.yes');
        }

        // Multi-valor (ex. select multiple): rótulo de cada item; até 2 itens
        // lista os nomes, acima disso mostra a contagem.
        if (is_array($value)) {
            $labels = [];
            foreach ($value as $item) {
                if ($item === '' || $item === null || is_array($item)) {
                    continue;
                }
                $labels[] = $this->resolveFilterLabel(
                    ['attrs' => ['name' => $name] + ($field['attrs'] ?? []), '__single' => $item] + $field
                );
            }
            $labels = array_values(array_filter($labels, fn ($l) => $l !== ''));
            if ($labels === []) {
                return '';
            }

            if (count($labels) <= 2) {
                return implode(', ', $labels);
            }

            return function_exists('mad_t')
                ? mad_t('mad.filters.selected', ['n' => count($labels)])
                : count($labels) . ' selecionados';
        }

        if ($type === 'dbsearch' || $type === 'dbcombo' || $type === 'dbselect') {
            $model = $field['attrs']['model'] ?? '';
            $display = $field['attrs']['display'] ?? 'nome';
            if ($model === '') return (string) $value;
            try {
                // Short-name 'TesteCliente' → App\Models\TesteCliente; o prefixo
                // '\' cru só funciona pra classes globais (legado).
                try {
                    $full = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                } catch (\Throwable $e) {
                    $full = (strpos($model, '\\') === 0) ? $model : ('\\' . $model);
                }
                $rec = $full::find($value);
                if (!$rec) return (string) $value;
                if (strpos($display, '{') !== false) {
                    if (method_exists($rec, 'render')) {
                        return (string) $rec->render($display);
                    }
                    return \Mad\Support\LabelMask::render($display, function (string $prop) use ($rec) {
                        return (string) ($rec->{$prop} ?? '');
                    }, '/\{([^}]+)\}/');
                }
                return (string) ($rec->$display ?? $value);
            } catch (\Throwable $e) {
                return (string) $value;
            }
        }
        if ($type === 'select') {
            // Resolve o label da <option> correspondente ao value selecionado
            // (metadata do compiler guarda o inner do <mad-select-field> em b64).
            $inner = base64_decode((string) ($field['inner_b64'] ?? '')) ?: '';
            if ($inner !== '' && preg_match_all('#<option[^>]*\bvalue\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</option>#si', $inner, $m, PREG_SET_ORDER)) {
                foreach ($m as $opt) {
                    if ((string) $opt[2] === (string) $value) {
                        $label = trim(strip_tags($opt[3]));
                        if ($label !== '') return $label;
                    }
                }
            }
            // `:items="['execucao' => 'Execução', …]"` — o que o gerador emite.
            // Sem isto a etiqueta mostrava o valor cru ("Tipo: execucao", #74).
            $items = (string) ($field['attrs'][':items'] ?? '');
            if ($items !== '' && preg_match_all('/([\'"])((?:(?!\1).)*)\1\s*=>\s*([\'"])((?:(?!\3).)*)\3/u', $items, $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $pair) {
                    if ((string) $pair[2] === (string) $value && trim($pair[4]) !== '') {
                        return trim($pair[4]);
                    }
                }
            }
            // `:items="Classe::MESES"`, `self::MESES`, `$that->meses` ou
            // `$that->meses()`: o mapa valor => rótulo só existe avaliado, e o
            // chip mostrava "Mês: 10" no lugar de "Mês: Outubro" (fw#520).
            $label = self::_itemLabel($this->_evaluatedItems($items), $value);
            if ($label !== '') {
                return $label;
            }
            return (string) $value;
        }
        if ($type === 'date' || $type === 'daterange') {
            // Formata DB (Y-m-d) → display no formato do locale ativo.
            $db = self::_normalizeDateToDb((string) $value);
            if ($db !== '') {
                $dt = \DateTime::createFromFormat('Y-m-d', $db);
                if ($dt) return $dt->format(mad_t('mad.tempo.date_format'));
            }
            return (string) $value;
        }
        return (string) $value;
    }

    /**
     * Os itens de um `:items` que é constante de classe, prop ou método
     * público sem argumentos desta tela. Nada de `eval`: qualquer outra
     * expressão devolve [].
     *
     * @return array<mixed>
     */
    private function _evaluatedItems(string $expr): array
    {
        $expr = trim($expr);
        if ($expr === '') {
            return [];
        }
        try {
            if (preg_match('/^\$(?:this|that)->([A-Za-z_]\w*)(\(\s*\))?$/', $expr, $m)) {
                if (isset($m[2])) {
                    $ok = method_exists($this, $m[1]) && (new \ReflectionMethod($this, $m[1]))->isPublic()
                        && (new \ReflectionMethod($this, $m[1]))->getNumberOfRequiredParameters() === 0;
                    $items = $ok ? $this->{$m[1]}() : [];
                } else {
                    $items = property_exists($this, $m[1]) ? $this->{$m[1]} : [];
                }

                return is_array($items) ? $items : [];
            }
            if (preg_match('/^(\\\\?[A-Za-z_][\w\\\\]*)::([A-Za-z_]\w*)$/', $expr, $m)) {
                $class = ltrim($m[1], '\\');
                if (in_array(strtolower($class), ['self', 'static'], true)) {
                    $class = static::class;
                } elseif (! class_exists($class)) {
                    $ns    = (new \ReflectionClass($this))->getNamespaceName();
                    $class = $ns !== '' && class_exists($ns . '\\' . $class) ? $ns . '\\' . $class : $class;
                }
                $const = $class . '::' . $m[2];
                $items = defined($const) ? constant($const) : [];

                return is_array($items) ? $items : [];
            }
        } catch (\Throwable $e) {
            return [];
        }

        return [];
    }

    /** Rótulo de `$value` num mapa `valor => rótulo` ou numa lista de `['value'|'id', 'label'|'name']`. */
    private static function _itemLabel(array $items, mixed $value): string
    {
        if ($items === [] || is_array($value)) {
            return '';
        }
        foreach ($items as $key => $item) {
            if (is_array($item)) {
                $v = $item['value'] ?? $item['id'] ?? null;
                $l = $item['label'] ?? $item['name'] ?? $item['nome'] ?? null;
                if ($v !== null && (string) $v === (string) $value && is_scalar($l) && trim((string) $l) !== '') {
                    return trim((string) $l);
                }
                continue;
            }
            if ((string) $key === (string) $value && is_scalar($item) && trim((string) $item) !== '') {
                return trim((string) $item);
            }
        }

        return '';
    }

    /** Check if a filter has an active (non-empty) value. */
    public function isFilterActive(array $field): bool
    {
        $field = $this->_filterField($field);
        $name  = $field['attrs']['name'] ?? '';
        if (($field['type'] ?? '') === 'period-monthyear') {
            return $this->mes !== '' || $this->ano !== '';
        }
        // daterange: 2 props (name_start/name_end), sem attr name
        if (($field['type'] ?? '') === 'daterange') {
            foreach (['name_start', 'name_end'] as $k) {
                $p = $field['attrs'][$k] ?? '';
                if ($p !== '' && property_exists($this, $p) && (string) $this->_filterValue($p) !== '') {
                    return true;
                }
            }

            return false;
        }
        if ($name === '' || !property_exists($this, $name)) {
            return false;
        }
        $value = $this->_filterValue($name);
        if ($value === '' || $value === null || $value === [] || $value === false) {
            return false;
        }
        // Liga/desliga desligado manda o valor "desligado" (`value-off`, "0"):
        // isso é "sem filtro", não um filtro por 0 (fw#310). O chip aparecia
        // destacado com "…: 0" e o contador dizia "1 filtro" sem a lista filtrar.
        $toggle = self::_toggleValues($field);
        if ($toggle !== null && !is_array($value) && (string) $value === $toggle[1]) {
            return false;
        }

        return true;
    }

    /**
     * [ligado, desligado] de um filtro liga/desliga, ou null para os demais.
     * Mesmos atributos e padrões dos campos: `<mad-switch-field value-on
     * value-off>` e `<mad-checkbox-field value value-off>` ("1" / "0").
     *
     * @return array{0:string,1:string}|null
     */
    private static function _toggleValues(array $field): ?array
    {
        $type  = $field['type'] ?? '';
        $attrs = $field['attrs'] ?? [];
        $pick  = static function (string $key, string $default) use ($attrs): string {
            $v = $attrs[$key] ?? null;

            return is_string($v) || is_int($v) ? (string) $v : $default;
        };
        if ($type === 'switch') {
            return [$pick('value-on', '1'), $pick('value-off', '0')];
        }
        if ($type === 'checkbox') {
            return [$pick('value', '1'), $pick('value-off', '0')];
        }

        return null;
    }

    /** Count active filters across a list of field metadata. */
    public function activeFiltersCount(array $fields): int
    {
        $count = 0;
        foreach ($fields as $f) {
            if ($this->isFilterActive($f)) $count++;
        }
        return $count;
    }

    /**
     * Total active filters = period + auto-discovered public props.
     * Convenient pra botoes manuais fora do wrapper.
     */
    public function totalActiveFilters(): int
    {
        $count = $this->_periodIsActive() ? 1 : 0;
        foreach ($this->discoverFilterProps() as $name) {
            $value = $this->_filterValue($name);
            if (!($value === '' || $value === null || $value === [])) $count++;
        }
        return $count;
    }

    /**
     * Periodo ativo considerando SO os campos do periodType configurado —
     * state stale de outro modo (ex: dtIni sobrando em month-year) nao conta.
     */
    protected function _periodIsActive(): bool
    {
        return match ($this->periodType ?? 'none') {
            'month-year' => $this->mes !== '' || $this->ano !== '',
            'date-range' => $this->dtIni !== '' || $this->dtFim !== '',
            'preset'     => $this->preset !== ''
                            && ($this->preset !== 'custom' || $this->dtIni !== '' || $this->dtFim !== ''),
            default      => false,
        };
    }

    /** Chaves de periodo relevantes pro periodType atual. */
    protected function _activePeriodKeys(): array
    {
        return match ($this->periodType ?? 'none') {
            'month-year' => ['mes', 'ano'],
            'date-range' => ['dtIni', 'dtFim'],
            'preset'     => ['preset', 'dtIni', 'dtFim'],
            default      => [],
        };
    }

    /** Chips para active filters (chips renderer). */
    public function activeFiltersSummary(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (!$this->isFilterActive($f)) continue;
            if (($f['type'] ?? '') === 'period-monthyear') {
                $opts = $this->getOpcoesMes();
                $m = $this->mes !== '' && isset($opts[$this->mes]) ? $opts[$this->mes] : '';
                $a = $this->ano !== '' ? $this->ano : '';
                $out[] = [
                    'label'      => $f['attrs']['label'] ?? mad_t('mad.dashf.period'),
                    'value'      => trim($m . ' ' . $a) ?: mad_t('mad.dashf.all'),
                    'clear'      => null,
                    'clear_pair' => true,
                ];
                continue;
            }
            $name = $f['attrs']['name'] ?? '';
            // daterange: 2 props (name_start/name_end) — o × limpa as duas via
            // clearFilter("a|b"). Sem isto o alvo saía vazio e o × não fazia nada.
            $clear = $name;
            if ($clear === '' && ($f['type'] ?? '') === 'daterange') {
                $clear = trim(($f['attrs']['name_start'] ?? '') . '|' . ($f['attrs']['name_end'] ?? ''), '|');
            }
            $out[] = [
                'label' => $f['attrs']['label'] ?? ucfirst($this->_filterColumn((string) $name)),
                'value' => $this->resolveFilterLabel($f),
                'clear' => $clear,
            ];
        }
        return $out;
    }

    // ───────────────────────────────────────────────────────────────────
    // DRILL-DOWN
    // ───────────────────────────────────────────────────────────────────

    /** Filtros atuais como array key=>value (so period keys do periodType ativo). */
    public function currentFilters(): array
    {
        $f = [];
        foreach ($this->_activePeriodKeys() as $k) {
            if ($this->$k !== '') $f[$k] = $this->$k;
        }
        foreach ($this->discoverFilterProps() as $name) {
            $val = $this->_filterValue($name);
            if ($val !== '' && $val !== null && $val !== []) $f[$this->_filterColumn($name)] = $val;
        }
        return $f;
    }

    /** URL pra outra tela preservando filtros. */
    public function drillTo(string $class, string $method = 'show', array $extra = []): string
    {
        // MadRoutes monta a friendly URL direto.
        return \Mad\Routing\MadRoutes::urlFor(
            $class,
            $method,
            array_merge($this->currentFilters(), $extra)
        );
    }

    /** Params pra <mad-btn navigate :params>. */
    public function drillToParams(array $extra = []): array
    {
        return array_merge($this->currentFilters(), $extra);
    }

    // ───────────────────────────────────────────────────────────────────
    // SESSION PERSISTENCE (independente da serializacao do MadComponent)
    // ───────────────────────────────────────────────────────────────────

    /** Key da session pra filtros desta classe. */
    protected function filterSessionKey(string $suffix = 'state'): string
    {
        return 'mad_filters_' . static::class . '_' . $suffix;
    }

    /** Legacy key — formato usado por MadDashboard antes do trait. */
    protected function _legacyFilterSessionKey(string $suffix = 'state'): string
    {
        return 'mad_dashboard_' . static::class . '_' . $suffix;
    }

    /** Snapshot dos valores de filtro (periodo + props publicas descobertas). */
    public function filterStateSnapshot(): array
    {
        $state = [];
        foreach (['mes', 'ano', 'dtIni', 'dtFim', 'preset'] as $k) {
            $state[$k] = $this->$k;
        }
        foreach ($this->discoverFilterProps() as $name) {
            $state[$this->_filterColumn($name)] = $this->_filterValue($name);
        }
        return $state;
    }

    /** Aplica um snapshot salvo (inverso de filterStateSnapshot). */
    public function applyFilterStateSnapshot(array $saved): void
    {
        foreach (['mes', 'ano', 'dtIni', 'dtFim', 'preset'] as $k) {
            if (isset($saved[$k]) && is_scalar($saved[$k])) {
                $this->$k = (string) $saved[$k];
            }
        }
        // Filtro trancado que um retrato antigo ainda traz é ignorado.
        foreach ($this->_clientFilterProps() as $name) {
            $key = $this->_filterKeyIn($saved, $name);
            if ($key === null) continue;
            // Session pode ter snapshot de versao anterior da classe (prop que
            // mudou de tipo) — coercao evita TypeError; vazio AQUI restaura
            // (snapshot representa o estado completo).
            $val = $this->_coerceFilterValue($name, $saved[$key]);
            if ($val !== null) {
                $this->_writeFilter($name, $val);
            }
        }
    }

    public function saveFilterSession(): void
    {
        if (!($this->rememberFilters ?? false)) return;
        session([$this->filterSessionKey('state') => $this->_storableFilterState()]);
    }

    public function loadFilterSession(): void
    {
        if (!($this->rememberFilters ?? false)) return;
        $saved = session($this->filterSessionKey('state'));
        if (!is_array($saved) || empty($saved)) {
            // Back-compat: read legacy dashboard key if new key empty.
            $saved = session($this->_legacyFilterSessionKey('state'));
        }
        if (!is_array($saved)) return;
        $this->applyFilterStateSnapshot($saved);
    }

    // ───────────────────────────────────────────────────────────────────
    // OPCOES DE DROPDOWN
    // ───────────────────────────────────────────────────────────────────

    public function getOpcoesMes(): array
    {
        return MadTempo::getMeses();
    }

    public function getOpcoesAno(): array
    {
        return MadTempo::getAnos();
    }

    public function getOpcoesPreset(): array
    {
        return [
            ''             => mad_t('mad.dashf.preset_select'),
            'hoje'         => mad_t('mad.dashf.preset_today'),
            'ontem'        => mad_t('mad.dashf.preset_yesterday'),
            '7d'           => mad_t('mad.dashf.preset_7d'),
            '30d'          => mad_t('mad.dashf.preset_30d'),
            'mes'          => mad_t('mad.dashf.preset_month'),
            'mes_anterior' => mad_t('mad.dashf.preset_prev_month'),
            'trimestre'    => mad_t('mad.dashf.preset_quarter'),
            'ano'          => mad_t('mad.dashf.preset_year'),
            'ano_anterior' => mad_t('mad.dashf.preset_prev_year'),
        ];
    }

    // ───────────────────────────────────────────────────────────────────
    // GETTERS (acesso Blade)
    // ───────────────────────────────────────────────────────────────────

    public function getPeriodType(): string      { return $this->periodType ?? 'none'; }
    public function getDateField(): string       { return $this->dateField ?? ''; }
    public function getRememberFilters(): bool   { return (bool) ($this->rememberFilters ?? false); }
    public function getUsePresets(): bool        { return (bool) ($this->usePresets ?? false); }
}
