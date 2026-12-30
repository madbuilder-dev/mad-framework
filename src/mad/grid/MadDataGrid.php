<?php
namespace Mad\Grid;
use Mad\Component\MadComponent;
use Mad\Component\MadComponentHandler;
use Mad\Filters\MadFilterable;
use Mad\Filters\MadFiltersTrait;
use Mad\Http\MadStateCrypt;
use Mad\Support\HighlightRules;
use Mad\View\MadBlade;


/**
 * MadDataGrid — Componente de tabela reativa com paginação, sort, filtros,
 * edição inline e ações por linha.
 *
 * ┌─ Como usar ─────────────────────────────────────────────────────────────┐
 * │                                                                         │
 * │  class ClienteGrid extends MadDataGrid                                  │
 * │  {                                                                      │
 * │      protected static string $wrapper = self::INTERNAL;                 │
 * │      protected string $model   = 'Cliente';                             │
 * │      protected int    $perPage = 15;                                    │
 * │                                                                         │
 * │      protected function columns(): array                                │
 * │      {                                                                  │
 * │          return [                                                        │
 * │              GridColumn::make('id',   'Cód.')->width(60)->sortable(),   │
 * │              GridColumn::make('nome', 'Nome')->sortable()->filter(),    │
 * │          ];                                                             │
 * │      }                                                                  │
 * │                                                                         │
 * │      protected function actions(): array                                │
 * │      {                                                                  │
 * │          return [                                                        │
 * │              GridAction::make('onEdit')->icon('edit')->label('Editar'), │
 * │          ];                                                             │
 * │      }                                                                  │
 * │                                                                         │
 * │      public function onEdit(int $id): void { ... }                      │
 * │  }                                                                      │
 * │                                                                         │
 * └─────────────────────────────────────────────────────────────────────────┘
 */
abstract class MadDataGrid extends MadComponent implements MadFilterable
{
    use MadFiltersTrait {
        // onLimpar é sobrescrito abaixo (no-auto-load volta ao vazio); o alias
        // preserva o comportamento da trait pro caso padrão.
        MadFiltersTrait::onLimpar as protected _traitOnLimpar;
        // Sobrescritos abaixo para o filtro avançado: a contagem soma as
        // condições do usuário, e a descoberta tira as props dele (ver
        // discoverFilterProps()).
        MadFiltersTrait::totalActiveFilters as protected _traitTotalActiveFilters;
        MadFiltersTrait::discoverFilterProps as protected _traitDiscoverFilterProps;
    }

    // Filtro avançado do usuário final (<mad-custom-filters>).
    use MadGridCustomFilters;
    // Visões salvas da listagem (<mad-grid saved-views>).
    use MadGridSavedViews;
    use MadGridWindow;
    // Quais linhas podem ser marcadas (<mad-row-select>).
    use MadGridRowSelect;

    // ── Props de estado (serializadas e criptografadas) ───────────────────

    public int    $page      = 1;
    public int    $perPage   = 15;
    /**
     * True quando o usuário escolheu explicitamente o tamanho de página via
     * o seletor "por página" (onPerPage). Enquanto false, o per-page declarado
     * no Blade (<mad-grid per-page="N">) é a autoridade do default — inclusive
     * no PRIMEIRO render, em que o loadData() do mount() já rodou com o
     * default 15 antes de o _renderInlineGrid() ver o config do Blade.
     * Serializado no mad_state, então sobrevive ao ciclo AJAX.
     */
    public bool   $perPageLocked = false;
    /**
     * Carga adiada — <mad-grid no-auto-load> ("Carregar registros ao abrir = Não"
     * do 4.0). Com $autoLoad=false o grid abre VAZIO sem tocar o banco; a
     * primeira ação explícita do usuário (Buscar/busca rápida/filtro de coluna/
     * sort/refresh) chama loadData(), que arma $loadRequested — daí em diante
     * paginar/ordenar recarrega normalmente. Limpar filtros volta ao vazio.
     * Ambas serializadas no mad_state: o Blade só é visto no primeiro render
     * (_renderInlineGrid) e o hydrate() dos AJAX seguintes precisa da decisão.
     * $loadRequested NÃO vai pra sessão (_saveToSession): toda abertura da
     * página começa adiada. Subclasse manual que chama parent::mount() pode
     * declarar `public bool $autoLoad = false;` pra pular a query do mount.
     */
    public bool   $autoLoad      = true;
    public bool   $loadRequested = false;
    /**
     * Filtro obrigatório — <mad-grid require-filter>. Implica $autoLoad=false e
     * vai além: NENHUMA ação (Carregar registros, Aplicar/Atualizar da sidebar,
     * busca rápida, sort, paginação, por página) consulta o banco sem ao menos
     * um filtro do usuário preenchido — a guarda mora em loadData(), por onde
     * todos os caminhos passam. $requireFilterFields (require-filter-fields=
     * "nome,cpf") restringe quais campos liberam a consulta; basta um deles.
     * Públicas porque as ações AJAX decidem sem ver o Blade.
     */
    public bool   $requireFilter       = false;
    public array  $requireFilterFields = [];
    public string $sortBy    = '';
    public string $sortDir   = 'asc';
    public array  $filters   = [];
    public array  $filterOps = [];  // operador por campo: '=', 'like', '>=', etc.
    public string $search    = '';
    public array  $colFilters = [];  // filtros de coluna criptografados: [field => {field, op, value, sub?}]

    // ── Seleção de linhas (<mad-grid selectable>) ─────────────────────────

    /**
     * Coluna de checkbox + barra de seleção. Vem do Blade no primeiro render
     * (`selectable`) e fica no state: os AJAX seguintes decidem sem o Blade.
     * Subclasse com columns() pode declarar `public bool $selectable = true;`.
     */
    public bool $selectable = false;

    /**
     * Ids marcados (LISTA de strings — lista de propósito: as chaves de prop
     * array pública são achatadas no contexto da view, e um id textual viraria
     * variável). Fonte da verdade no servidor: o campo oculto `__mad_grid_sel`
     * que viaja em toda requisição do grid (ver _syncSelection). Leia com
     * selectedIds(), que devolve o formato [id => id].
     */
    public array $selection = [];

    /**
     * Ações em lote (`<mad-bulk-action>`): label/icon/variant/confirm/min e
     * `method` OU `target`+`targetMethod`. No state porque o onBulkOpen() do
     * AJAX resolve o alvo pelo ÍNDICE — o alvo nunca vem do navegador.
     */
    public array $bulkActions = [];

    /**
     * `<mad-grid keep-selection>` (fw#658). null = o padrão: com ação em lote
     * declarada, a marcação ZERA quando a vista muda (busca, filtro,
     * ordenação, por página) e ao reabrir a tela — a ação não pode processar
     * linha que ninguém está vendo; sem ação em lote, ela segue como sempre
     * foi. true = a marcação atravessa busca, filtro e reabertura (a barra e o
     * aviso dizem quantas estão fora da página). Só o Blade escreve.
     */
    public ?bool $keepSelection = null;

    /** Retrato da vista do último render (ver _selectionViewSig): mudou → a marcação zera. */
    public string $selectionView = '';

    /** A seleção desta requisição já foi lida (campo oculto ou sessão)? */
    private bool $_selectionSynced = false;

    /** O servidor escreveu a seleção nesta requisição (Marcar todas, lote)? Ela já é da vista atual. */
    private bool $_selectionSetHere = false;

    // ── Inline config (definida via <mad-grid self> no Blade) ─────────────

    /** Config de colunas/ações injetada pelo Blade (<mad-grid self>). */
    protected ?array $_inlineConfig = null;

    /** True quando esta requisição tentou carregar sem o filtro exigido (aviso no Blade). */
    protected bool $_filterMissing = false;

    // ── Configurações da subclasse (não serializadas no state) ───────────

    /** Classe do model (repositório). Obrigatório se não sobrescrever query(). */
    protected string $model = '';

    /**
     * Relações Eloquent pra eager-load na query da página (anti-N+1).
     * Transforms que navegam relação ($row['__record']->cliente->nome)
     * leem do cache do eager load em vez de 1 SELECT por linha.
     */
    protected array $with = [];

    /** Campo para quebra de grupo. */
    protected string|array $groupBy = '';

    /** Template de exibição do grupo. Padrão: valor do campo. */
    protected string|array $groupMask = '';

    /**
     * Transformer do título do grupo, por nível (fórum #484): o mesmo
     * `transform` da coluna ('GridTransformer::tipoRotulos', 'custom:slug',
     * token built-in). Texto = todos os níveis; array = um por nível ('' = sem).
     * Só muda o TEXTO: agrupar e ordenar continuam pelo valor gravado.
     */
    protected string|array $groupTransform = '';

    /** Totalizar por grupo. */
    protected bool $groupTotal = false;

    /**
     * Banda da quebra: 'inline' (label + totais em texto corrido, default
     * histórico) ou 'cells' (cada total sob a sua coluna, rótulo em colspan).
     */
    protected string $groupBand = '';

    /**
     * Rótulo do sub-total da quebra. Aceita `{group}` (o label do grupo) e a
     * mesma sintaxe de máscara do group-mask. Vazio = rótulo histórico
     * ("TOTAL: <grupo>").
     */
    protected string $groupTotalLabel = '';

    /**
     * Máscara da 2ª linha descritiva por registro ('{descricao} conf. {doc}').
     * Vazio = sem linha extra. Vale na tela e no PDF; CSV/XLSX ignoram (linha
     * a mais quebraria tabela dinâmica / importação).
     */
    protected string $rowDetail = '';

    /** Barra de busca rápida. */
    protected bool $searchable = false;

    /** Campos para busca global. Se vazio, detecta automaticamente das colunas. */
    public array $searchColumns = [];

    /** Botões de exportação (CSV, XLSX, PDF). */
    protected bool $exportable = true;

    /** Botão de refresh na toolbar. Opt-in via <mad-grid refreshable>. Chama onReload(). */
    protected bool $refreshable = false;

    /**
     * Atualização automática, em segundos (`<mad-grid auto-refresh="15">`).
     * 0 = desligada (padrão). Mínimo 5. A listagem relê os dados na mesma
     * página, com os mesmos filtros e a mesma ordem; item que aparece numa
     * atualização dispara o evento `mad-new-items` com os ids.
     */
    protected int $autoRefresh = 0;

    /** Título da exportação (aparece no header do PDF e no sheet name do XLSX).
     *  Se vazio: $title da tela → título do <mad-page-header> da tela → nome da
     *  classe legível, sem o sufixo List ("EquipamentoList" → "Equipamento"). */
    protected string $exportTitle = '';

    /** Nome-base do arquivo exportado (sem extensao).
     *  Se vazio, usa $exportTitle. Ex: 'relatorio-clientes' → relatorio-clientes.csv/xlsx/pdf. */
    protected string $exportFilename = '';

    /** Subtítulo do relatório exportado — alimenta o {SUBTITLE} das bandas PDF. */
    protected string $exportSubtitle = '';

    /**
     * Separador do CSV exportado. `;` (padrão) abre direto no Excel em
     * português; troque por `,`, `|`, `tab` ou outro caractere quando o arquivo
     * vai para outro sistema. No Blade: `<mad-grid csv-delimiter="|">`, que
     * vence esta prop. Formas aceitas: GridCsvWriter::delimiter().
     */
    protected string $csvDelimiter = GridCsvWriter::DEFAULT_DELIMITER;

    /**
     * Metadados acima da tabela exportada (fw#631): título, "Gerado em … por
     * …", filtros (com a busca rápida) e ordenação no XLSX/CSV, e a busca
     * rápida no `{FILTERS}` do PDF. '' = segue `mad.export.meta.{xlsx,csv,pdf}`
     * do app (todos desligados por padrão); 'true' = XLSX e PDF (o CSV, que
     * costuma ir para importação em outro sistema, só se pedido); 'all' = os
     * três; 'false' = nenhum; ou a lista: 'xlsx', 'xlsx,csv', 'csv'… No Blade:
     * `<mad-grid export-meta>` ou `export-meta="xlsx,csv"`, que vence esta prop.
     */
    protected string $exportMetaFormats = '';

    /**
     * Texto ao lado do ícone do botão Exportar. '' = só o ícone (padrão, com
     * "Exportar" na dica). No Blade: `<mad-grid export-label="Exportar">`, ou
     * `export-label` nu para o texto traduzido — o atributo vence esta prop.
     */
    protected string $exportLabel = '';

    /**
     * Título na barra de ferramentas da grade, ao lado do atualizar (fórum
     * #387). '' = sem título (padrão). No Blade: `<mad-grid title="...">` ou
     * `:title="__('chave')"` — o atributo vence esta prop.
     */
    protected string $toolbarTitle = '';

    /**
     * Metadados do relatório que o AJAX de export precisa: título, nome do
     * arquivo, subtítulo, período e filtros já RESOLVIDOS em texto, e as
     * opções de quebra/linha descritiva.
     *
     * Pública pelo mesmo motivo do exportColConfigs/exportGroupConfig: prop
     * protegida não é serializada no mad_state, e o handler de export não
     * re-renderiza o Blade — sem isto o PDF sairia sem período nem filtros.
     */
    public array $exportMeta = [];

    /** Sticky para thead e linhas de quebra ao rolar. */
    protected bool $sticky = false;

    /**
     * Clique na linha executa a primeira ação dela — <mad-grid row-click>, o
     * "clique padrão" do 4.0 ("Desabilitar o click padrão = Não"). Só o
     * template lê: quem escolhe e dispara o botão é o madDataGrid (mad-ui.js),
     * então editar/navegar/confirmar/negar seguem iguais ao clique no ícone.
     * Subclasse com columns() pode declarar `protected bool $rowClick = true;`.
     */
    protected bool $rowClick = false;

    /**
     * Acabamento da linha (fw#494) — as props do <mad-grid> density,
     * truncate, header-icons e actions-inline, para subclasse com columns().
     * Vazio/null = o padrão do tema: no ERP linha 11px, texto numa linha com
     * reticências, ícones do cabeçalho só no hover e 2 ações na linha; no
     * default tudo como sempre foi. O Blade vence (ver _rowLookViewData).
     */
    protected string $density = '';          // compact | comfortable | spacious
    protected ?bool $truncate = null;
    protected string $headerIcons = '';      // hover | always
    protected int|string|null $actionsInline = null;  // N >= 1 | 'all'

    /**
     * Celular e lista curta (fw#495) — as props do <mad-grid> mobile,
     * card-columns, footer e compact, para subclasse com columns().
     * mobile: 'cards' (abaixo de 640 px a linha vira cartão; padrão no ERP) |
     * 'table' (fica tabela, também no ERP) | '' (o padrão do tema).
     * cardColumns: campos do cartão, na ordem ([] = escolha automática).
     * footer: 'auto' (some quando tudo cabe numa página; padrão no ERP) |
     * 'false' (nunca) | 'true' (sempre) | '' (o padrão do tema).
     * compact: lista de painel — rodapé 'auto' e sem o alternador tabela/cartão.
     */
    protected string $mobile = '';
    protected array|string $cardColumns = [];
    protected string $footer = '';
    protected bool $compact = false;

    /** Lado das ações: 'left' | 'right' */
    protected string $actionSide = 'right';

    /** Conexão (database) do grid. Padrão: MAIN_DATABASE ou 'business'. */
    protected string $database = '';

    /** Persistir filtros, sort e paginação na sessão entre page loads. */
    protected bool $rememberFilters = false;

    // ── MadFiltersTrait — props que a trait espera no host ──────────────
    // Em listagens, o periodType default e 'none' (sem filtro automatico de periodo).
    // Subclasse seta 'date-range' / 'preset' / 'month-year' quando quiser usar.

    /** Tipo do filtro de periodo: 'month-year' | 'date-range' | 'preset' | 'none'. */
    protected string $periodType = 'none';

    /** Campo de data usado em modos date-range e preset. */
    protected string $dateField = '';

    /** Colunas denormalizadas pra mes/ano (modo 'month-year'). */
    protected array $periodFields = ['mes' => 'mes', 'ano' => 'ano'];

    /** Mes/ano atuais como default no mount(). */
    protected bool $defaultToCurrentPeriod = false;

    /**
     * Período em que a tela abre (e para o qual o "Limpar" volta), pelo nome
     * do atalho: 'hoje', 'ontem', '7d', '30d', 'mes', 'mes_anterior',
     * 'trimestre', 'ano', 'ano_anterior'. '' = não usa. Vence
     * $defaultToCurrentPeriod.
     */
    protected string $defaultPeriod = '';

    /** Habilita dropdown de presets dentro do period-filter blade. */
    protected bool $usePresets = false;

    /** Aplica filtro automatico por unit (multi-tenant). */
    protected bool $applyUnitFilter = false;

    /** Nome da coluna de unit no model alvo. */
    protected string $unitField = 'unit_id';

    /** Per-model override do unitField. */
    protected array $unitFields = [];

    /** Props excluidas da auto-discovery — subclasse handle em onSearch(). */
    protected array $skipAutoFilter = [];

    /**
     * Auto-merge dos filtros declarados via <mad-dash-filters> na query.
     * Quando true, _buildQuery() aplica os auto-filters no builder antes do onSearch().
     * Listagens que ja fazem tudo no onSearch() podem desligar.
     */
    protected bool $autoMergeDashFilters = true;

    /** Config de colunas serializado para uso na exportação (preenchido no primeiro render). */
    public array $exportColConfigs = [];

    /**
     * Config de agrupamento serializada (by/mask/total) para a exportação.
     * groupBy/groupMask/groupTotal são protegidos (não serializam no state), e o
     * AJAX de export NÃO chama _renderInlineGrid — sem isto a quebra some do
     * CSV/XLSX/PDF. Espelha o exportColConfigs: preenchido no render, restaurado
     * no _loadAllForExport.
     */
    public array $exportGroupConfig = [];

    /**
     * O Blade da listagem (`<mad-grid self>`) declarou `<mad-del>`, na linha ou
     * num grupo: libera a exclusão embutida ({@see onMadGridDelete()}).
     *
     * Escrita SÓ no render, a partir do config compilado, e viaja no estado
     * criptografado; o navegador não a escreve (`mad:model` recusa, ver
     * MadComponent::_MODEL_STRUCTURAL_BLOCKED). Sem ela, toda listagem teria um
     * Excluir chamável por requisição — mesmo a que não desenha o botão.
     */
    public bool $gridDeleteDeclared = false;

    /**
     * ORDER BY declarativo do Blade (<mad-grid order-by="data_venda desc">).
     * Substitui o :query closure em grids paginados: closure não serializa no
     * mad_state e era silenciosamente ignorada. Público → serializado (o state é
     * criptografado) → sobrevive ao AJAX de paginação e ao export. Sintaxe
     * "campo [asc|desc]" (a mesma do defaultSort); validado pelo OrderGuard no
     * _buildQuery — nunca vai cru pro SQL. Precedência: clique do usuário
     * (sortBy) > baseOrder (Blade) > defaultSort (subclasse).
     */
    public string $baseOrder = '';

    /**
     * `<mad-grid reorder="ordem">`: coluna inteira que guarda a ordem das
     * linhas. O usuário arrasta as linhas pela alça e o onReorder() grava a
     * nova ordem nela. Só vem do Blade (config compilado); fica no state para
     * o AJAX. Vazio = sem arrastar.
     */
    public string $reorder = '';

    /**
     * Filtros declarativos do Blade (:filters="[['status','=','pago']]") — a
     * mesma DSL do mad-db-metric-card/mad-db-chart. Público → serializado →
     * sobrevive ao AJAX. Aplicado no _buildQuery via QuerySource com subselect
     * DESABILITADO: a prop round-tripa pelo client dentro do mad_state; mesmo
     * criptografado, fail-closed — filtro declarativo não precisa de subselect.
     */
    public array $baseFilters = [];

    // ── Dados de render (não serializados) ───────────────────────────────

    protected array $_rows         = [];
    protected array $_rawItems     = [];  // items originais (objetos do model) para re-normalize
    protected int   $_total        = 0;
    private   bool  $_dataLoaded   = false;
    protected array $_renderFields = [];  // campos {relacao->campo} detectados das colunas
    /** Relacoes derivadas das chains (colunas + quebra) para o with() da consulta. */
    protected array $_autoWith = [];
    private bool $_renderFieldsDetected = false;
    /** @var list<string> `field` das colunas da listagem (ver _detectRenderFields). */
    private array $_columnFields = [];
    /** Colunas calculadas já aplicadas nos itens desta carga (campo => true). */
    private array $_evaluated = [];
    /**
     * As linhas desta carga foram montadas JÁ com as colunas do `<mad-grid
     * self>`? Numa ação AJAX a consulta roda antes do render, quando as
     * colunas do Blade ainda não chegaram (ver _buildRows).
     */
    private bool $_rowsFromInline = false;
    /**
     * Colunas cujo total do rodapé soma só a PÁGINA exibida (campo => true),
     * preenchido pelo _footerTotals() — a tela avisa nessas células.
     */
    protected array $_totalsPageOnly = [];
    /**
     * Colunas cujo total vem do que as células mostram (transformador do app
     * que calcula a partir da linha, fórum #426): campo => true. O total do
     * banco não vale para elas. Preenchido pelo _computeTotals().
     */
    protected array $_totalsFromCells = [];

    // ── Relatório (perPage <= 0) e memória ───────────────────────────────

    /**
     * Teto de linhas da listagem sem paginação (o relatório). 0 = o que couber
     * na memória que sobra nesta requisição, contando o desenho da tela: o
     * mesmo relatório mostra mais linhas num servidor com 512 MB do que no
     * MadCloud com 128 MB. Acima do teto a tela pede filtro em vez de carregar.
     */
    protected int $reportMaxRows = 0;

    /** Linhas por consulta na carga em lotes do relatório. */
    protected int $reportChunkSize = 1000;

    /**
     * Total da consulta quando o relatório não coube (0 = carregou). A tela
     * mostra "filtre para gerar" no lugar das linhas — nunca um erro 500.
     */
    protected int $_tooManyRows = 0;

    /**
     * A carga que o hydrate() faria antes da ação ficou para quem precisa das
     * linhas: o render da grade, a própria ação (recarregar, exportar…) ou,
     * na tela que desenha a grade, a ação escrita no app. Um botão do
     * cabeçalho que só devolve `script()` numa tela sem `<mad-grid>` carregava
     * a tabela inteira para nada (27 mil linhas = 218 MB → erro 500).
     */
    private bool $_loadDeferred = false;

    /** Colunas da carga quando quem pede não é o render (a exportação). */
    private ?array $_loadColumns = null;

    /**
     * O último render da tela desenhou a grade? Vai no estado (`_gridOffView`)
     * só quando NÃO desenhou: estado sem a marca (o de antes desta versão,
     * ou tela que sobrescreve rendering() sem chamar o pai) carrega como antes.
     */
    private bool $_renderSeen = false;
    private bool $_gridDrawn = false;
    private bool $_gridOffView = false;

    /** @internal Sinaliza ao MadComponentHandler que dados internos foram carregados. */
    /** Quando true, _needsFullRender retorna false mesmo com _dataLoaded — usado por onInlineSave. */
    private bool $_skipFullRender = false;

    public function _needsFullRender(): bool {
        // Carga adiada conta como carregada: a ação que antes redesenhava a
        // tela (o hydrate() já tinha carregado) continua redesenhando — menos a
        // ação do app que não mudou nada do que a grade mostra (fw#661).
        return $this->_forceFullRender
            || (($this->_dataLoaded || $this->_loadDeferred) && !$this->_skipFullRender && !$this->_quietAction);
    }

    /**
     * Ação que só devolve ops (abrir drawer/modal, toast, html parcial) SEM
     * redesenhar a grid. Sem isto o re-render completo substitui o DOM alvo
     * das ops (ex.: `<div id="…">` dentro de um `<mad-drawer>`) DEPOIS de
     * `->html()` ter aplicado — o drawer abre vazio.
     *
     * Desde a fw#661 a ação escrita na tela que devolve um `MadResponse` com
     * ops e não grava no banco, não muda prop/campo da tela, não mexe na
     * sessão nem recarrega as linhas já sai sem redesenhar (o balão de filtro
     * aberto continua aberto). Chame isto quando a ação grava ou muda estado
     * e mesmo assim não deve redesenhar a grade; `forceFullRender()` faz o
     * contrário.
     */
    protected function skipFullRender(): void
    {
        $this->_skipFullRender = true;
    }

    // ── Carga adiada (no-auto-load) ──────────────────────────────────────

    /** True quando o grid pode consultar o banco sem ação explícita do usuário. */
    protected function _autoLoadAllowed(): bool
    {
        return $this->autoLoad || $this->loadRequested;
    }

    /** True enquanto o grid no-auto-load ainda não recebeu a primeira ação. */
    protected function _isDeferred(): bool
    {
        return !$this->_autoLoadAllowed();
    }

    /**
     * Volta ao estado "abre vazio": descarta as linhas em memória, desarma o
     * loadRequested e força re-render (sem _dataLoaded o handler não redesenha).
     */
    protected function _resetToDeferred(): void
    {
        $this->_rows      = [];
        $this->_rawItems  = [];
        $this->_total     = 0;
        $this->loadRequested = false;
        $this->page = 1;
        $this->forceFullRender();
    }

    /**
     * True quando o usuário preencheu ao menos um filtro (require-filter).
     *
     * Com require-filter-fields, só os campos listados contam. Sem lista, conta
     * qualquer filtro do USUÁRIO: busca rápida, filtro de coluna, período e as
     * props/campos de formulário da tela. As props do próprio grid (sortDir,
     * gridConfig, perPage…) ficam de fora — é por isso que totalActiveFilters()
     * não serve aqui: ele as conta e nunca chega a zero. Regras de carregamento
     * (:filters / baseFilters) também não contam: não foram escolha do usuário.
     *
     * Filtro `required` do bloco de filtros vazio barra antes de tudo, mesmo
     * com outros preenchidos (fórum #77: Início sem Fim filtrava só pelo
     * início). Sem require-filter, os obrigatórios preenchidos bastam.
     */
    protected function _hasUserFilter(): bool
    {
        if ($this->requiredFilters !== [] && $this->missingRequiredFilters() !== []) {
            return false;
        }
        if (!$this->requireFilter) {
            return true;
        }

        $formData = (isset($this->form) && $this->form instanceof \Mad\Form\MadForm)
            ? (array) $this->form->getDataRaw()
            : [];

        if (!empty($this->requireFilterFields)) {
            foreach ($this->requireFilterFields as $name) {
                $name = (string) $name;
                $prop = $this->_filterProp($name);
                $candidates = [
                    property_exists($this, $prop) && !str_starts_with($prop, '_')
                        ? $this->_filterValue($prop) : null,
                    $formData[$prop] ?? null,
                    $this->colFilters[$name]['value'] ?? null,
                    $this->filters[$name] ?? null,
                ];
                foreach ($candidates as $v) {
                    if (!static::_filterValueIsEmpty($v)) return true;
                }
            }
            // Condição do filtro avançado sobre um dos campos listados também
            // libera (casa pela chave/campo da def: `nome`, `cidade->nome`).
            foreach ($this->_cfActiveRules() as [$def]) {
                if (in_array($def['key'], $this->requireFilterFields, true)
                    || in_array($def['field'], $this->requireFilterFields, true)) {
                    return true;
                }
            }
            return false;
        }

        if (trim($this->search) !== '') return true;
        // Filtro avançado: condição VÁLIDA (revalidada contra as defs) conta
        // como filtro do usuário — "está vazio" não tem valor e mesmo assim
        // restringe a consulta.
        if ($this->_cfActiveRules() !== []) return true;
        foreach ($this->colFilters as $f) {
            if (!static::_filterValueIsEmpty($f['value'] ?? null)) return true;
        }
        foreach ($this->filters as $v) {
            if (!static::_filterValueIsEmpty($v)) return true;
        }
        if ($this->_periodIsActive()) return true;

        $own = static::_gridOwnPublicProps();
        foreach ((new \ReflectionObject($this))->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
            $name = $p->getName();
            if ($p->isStatic() || $name === '' || $name[0] === '_' || isset($own[$name])) continue;
            if (!$p->isInitialized($this)) continue;
            $v = $p->getValue($this);
            // Mesmo recorte do discoverFilterProps: filtro de tela é string/array.
            if (!is_string($v) && !is_array($v)) continue;
            if (!static::_filterValueIsEmpty($v)) return true;
        }
        foreach ($formData as $name => $v) {
            if (isset($own[$name]) || in_array($name, ['mes', 'ano', 'dtIni', 'dtFim', 'preset'], true)) continue;
            if (!static::_filterValueIsEmpty($v)) return true;
        }
        return false;
    }

    /** Config do Blade vista no render: inline (<mad-grid self>) ou standalone (gridConfig). */
    protected function _bladeGridConfig(): array
    {
        if (is_array($this->_inlineConfig)) return $this->_inlineConfig;
        return (property_exists($this, 'gridConfig') && is_array($this->gridConfig)) ? $this->gridConfig : [];
    }

    /** Segundos entre as atualizações automáticas; 0 = desligada. Mínimo 5. */
    public function getAutoRefresh(): int
    {
        $cfg     = $this->_bladeGridConfig();
        $seconds = (int) ($cfg['autoRefresh'] ?? $this->autoRefresh);

        return $seconds > 0 ? max(5, $seconds) : 0;
    }

    /**
     * Texto do botão Exportar ('' = só o ícone). O `export-label` do Blade
     * vence a prop PHP: `true` (atributo nu) = texto traduzido; false/null/''
     * = só o ícone. Lido do config do render (inline) ou do gridConfig, que
     * viaja no estado — o AJAX que redesenha o grid mantém o texto.
     */
    protected function _exportLabelText(): string
    {
        $cfg   = $this->_bladeGridConfig();
        $label = array_key_exists('exportLabel', $cfg) ? $cfg['exportLabel'] : $this->exportLabel;
        if ($label === true) {
            return (string) __('grid.export');
        }

        return is_string($label) ? trim($label) : '';
    }

    /**
     * Título da barra de ferramentas ('' = sem título). O `title` do Blade
     * vence a prop PHP. Lido do config do render (inline) ou do gridConfig,
     * que viaja no estado — o AJAX que redesenha a grade mantém o título.
     */
    protected function _toolbarTitleText(): string
    {
        $cfg   = $this->_bladeGridConfig();
        $title = array_key_exists('toolbarTitle', $cfg) ? $cfg['toolbarTitle'] : $this->toolbarTitle;

        return is_scalar($title) && !is_bool($title) ? trim((string) $title) : '';
    }

    /**
     * A carga depende de filtro do usuário: `require-filter` no grid ou campo
     * `required` no bloco de filtros. Nos dois casos a grid abre vazia, sem o
     * botão "Carregar registros", e nenhuma ação consulta enquanto
     * _hasUserFilter() for falso.
     */
    protected function _filterGateOn(): bool
    {
        // Exportação dos marcados: as chaves conferidas já recortam a consulta
        // (e ela roda sem os filtros do usuário, de propósito).
        if ($this->_bulkOnlyIds !== null) {
            return false;
        }

        return $this->requireFilter || $this->requiredFilters !== [];
    }

    /** Botão "Carregar registros" do estado vazio: some com no-load-button e sempre com filtro obrigatório. */
    protected function _showLoadButton(): bool
    {
        return !$this->_filterGateOn() && (($this->_bladeGridConfig()['loadButton'] ?? true) !== false);
    }

    /**
     * Acabamento da linha para o template, com nome próprio na view (o
     * contexto achata o gridConfig do <mad-grid model> e um `density` cru
     * passaria por cima). Valor inválido vira o padrão do tema.
     *
     * @return array{gridDensity: string, gridTruncate: ?bool, gridHeaderIcons: string, gridActionsInline: int|string, gridMobile: string, gridCardColumns: list<string>, gridFooter: string, gridCompact: bool}
     */
    protected function _rowLookViewData(): array
    {
        $cfg = $this->_bladeGridConfig();
        $density = strtolower(trim((string) ($cfg['density'] ?? $this->density)));
        $icons   = strtolower(trim((string) ($cfg['headerIcons'] ?? $this->headerIcons)));
        $trunc   = array_key_exists('truncate', $cfg) ? (bool) $cfg['truncate'] : $this->truncate;
        $inline  = $cfg['actionsInline'] ?? $this->actionsInline;
        $inline  = is_string($inline) && strtolower(trim($inline)) === 'all' ? 'all'
                 : (is_numeric($inline) && (int) $inline > 0 ? (int) $inline : 0);
        $mobile   = strtolower(trim((string) ($cfg['mobile'] ?? $this->mobile)));
        $cardCols = $cfg['cardColumns'] ?? $this->cardColumns;
        $cardCols = array_values(array_filter(array_map('trim', is_array($cardCols) ? array_map('strval', $cardCols) : explode(',', (string) $cardCols)), 'strlen'));
        $footer   = $cfg['footer'] ?? $this->footer;
        $footer   = is_bool($footer) ? ($footer ? 'true' : 'false') : strtolower(trim((string) $footer));
        $compact  = (bool) ($cfg['compact'] ?? $this->compact);

        return [
            'gridDensity'       => in_array($density, ['compact', 'comfortable', 'spacious'], true) ? $density : '',
            'gridTruncate'      => $trunc,
            'gridHeaderIcons'   => in_array($icons, ['hover', 'always'], true) ? $icons : '',
            // 0 = não declarado: o template usa 2 (o padrão do ERP) para montar
            // o menu ⋮, que no default só aparece com a prop.
            'gridActionsInline' => $inline,
            // Celular e lista curta (fw#495): o CSS decide pelo tema.
            'gridMobile'        => in_array($mobile, ['cards', 'table'], true) ? $mobile : '',
            'gridCardColumns'   => $cardCols,
            'gridFooter'        => in_array($footer, ['auto', 'false', 'true'], true) ? $footer : ($compact ? 'auto' : ''),
            'gridCompact'       => $compact,
        ];
    }

    /** Texto da listagem vazia (`empty-text`); '' = "Nenhum registro encontrado". */
    protected function _emptyText(): string
    {
        return trim((string)($this->_bladeGridConfig()['emptyText'] ?? ''));
    }

    /** Texto personalizado da listagem vazia (load-hint); '' = texto traduzido padrão. */
    protected function _loadHint(): string
    {
        return trim((string)($this->_bladeGridConfig()['loadHint'] ?? ''));
    }

    /**
     * Props públicas que pertencem ao framework (MadDataGrid, MadGrid e
     * ancestrais) — nunca são filtro do usuário. Props declaradas pela
     * subclasse da tela (ex.: bloco grid-filter-props da listagem gerada) são.
     *
     * @return array<string, true>
     */
    protected static function _gridOwnPublicProps(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cache = [];
        foreach ([self::class, MadGrid::class] as $cls) {
            if (!class_exists($cls)) continue;
            foreach ((new \ReflectionClass($cls))->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
                $cache[$p->getName()] = true;
            }
        }
        return $cache;
    }

    // ── Configuração de sort padrão ────────────────────────────────────────

    /** Sort padrão quando o usuário não clicou em nenhuma coluna. Ex: 'ano DESC, mes ASC' */
    protected string $defaultSort = '';

    // ── Critério de busca (montado pelo onSearch, não serializado) ──────

    /**
     * Filtro de busca Eloquent: closure fn(Builder $q) montada pelo onSearch().
     * Aplicada no caminho Eloquent do _autoQuery(). Não serializada (reconstruída
     * por request).
     * @var callable|null
     */
    protected $searchQuery = null;

    // ── API — sobrescreva nas subclasses ─────────────────────────────────

    /**
     * Retorna a lista de GridColumn para a tabela.
     * Pode ser omitido se as colunas forem declaradas via <mad-grid self> no Blade.
     * @return GridColumn[]
     */
    protected function columns(): array { return []; }

    /**
     * Retorna ações simples por linha.
     * @return GridAction[]
     */
    protected function actions(): array { return []; }

    /**
     * Retorna grupos de ações dropdown por linha.
     * @return GridActionGroup[]
     */
    protected function actionGroups(): array { return []; }

    /**
     * Monta os filtros de busca no builder, via closure em $this->searchQuery.
     *
     * Chamado automaticamente pelo _buildQuery() a cada load/reload.
     * O botão "Buscar" do form chama onReload() (mad:submit="onReload"),
     * que reseta a página e recarrega os dados.
     *
     * Subclasses sobrescrevem para montar filtros a partir das props de busca:
     *
     *   public function onSearch(): void
     *   {
     *       $this->searchQuery = function ($q) {
     *           $q->where('ativo', '=', '1');
     *           if ($this->busca) $q->where('nome', 'like', "%{$this->busca}%");
     *       };
     *   }
     */
    public function onSearch(): void
    {
        // Default: sem filtro de busca customizado.
        // Subclasses montam $this->searchQuery (closure no builder) aqui.
    }

    /**
     * Recarrega o grid resetando a página para 1.
     * Use como action do botão "Buscar": mad:submit="onReload"
     */
    public function onReload(): void
    {
        $this->page = 1;
        $this->loadData();
    }

    /**
     * Customiza a query. Monte e execute o builder com filtros e paginação,
     * e retorne ['items' => [...], 'total' => int].
     *
     * Se não sobrescrever, usa _autoQuery() com $this->model automaticamente.
     */
    protected function query(): array
    {
        return [];  // hook de extensão — vazio sinaliza usar _autoQuery (builder-native)
    }

    /**
     * Fonte da listagem por CONSULTA, no lugar da tabela do `$model`: linhas
     * que vêm de mais de uma tabela (`union`), de um `join` com colunas
     * próprias, de um agrupamento.
     *
     *   protected function sourceQuery(): mixed
     *   {
     *       $porTamanho = ProdutoTamanhoPreco::query()
     *           ->join('produto', 'produto.id', '=', 'produto_tamanho_preco.produto_id')
     *           ->selectRaw('produto_tamanho_preco.id as id, produto.nome, produto_tamanho_preco.preco');
     *       $precoUnico = Produto::query()->selectRaw('100000 + id as id, nome, preco');
     *
     *       return $porTamanho->unionAll($precoUnico);
     *   }
     *
     * A listagem usa a consulta como tabela: os `field` das colunas são os
     * nomes que ela devolve, e por cima dela valem página, ordenação, busca,
     * filtros, total do rodapé e exportação. `$model` não é usado. A linha não
     * é um registro de uma tabela: excluir, editar na célula e `manageRow` não
     * se aplicam; ação de linha recebe a coluna `id` da consulta.
     *
     * Escopos de empresa, unidade e lixeira entram quando a consulta parte dos
     * Models (`Produto::query()`), não de `DB::table()`.
     *
     * O `onSearch` (e o `searchQuery` que ele monta) filtra por cima da
     * consulta, que se chama `mad_src`: use o nome que ela devolve
     * (`$q->where('status', …)`). Filtro com o nome da tabela
     * (`pedido.status`) vale quando o select da consulta mostra de onde a
     * coluna vem (`pedido.status`, `pedido.status as situacao`, `pedido.*`):
     * vira `mad_src.status`. Coluna que a consulta não devolve, ou que não dá
     * para saber de que tabela veio, é recusada — a listagem abre sem linhas
     * com o aviso de filtro e o log diz as colunas que existem. Filtro por
     * coluna que a consulta não devolve vai DENTRO de `sourceQuery()`.
     *
     * @return \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder|null
     */
    protected function sourceQuery(): mixed
    {
        return null;   // null = a tabela do $model
    }

    /** A tela declara `sourceQuery()`? */
    protected function _usesSource(): bool
    {
        return $this->_usesSource
            ??= (new \ReflectionMethod($this, 'sourceQuery'))->getDeclaringClass()->getName() !== self::class;
    }

    private ?bool $_usesSource = null;

    /**
     * A consulta de `sourceQuery()` como tabela derivada, pronta para receber
     * filtros, ordenação e página — ou null quando a tela não a declara. Com a
     * fonte declarada o `$model` sai de cena: o que vale são as colunas da
     * consulta, não as da tabela dele.
     */
    protected function _sourceBase(): ?\Illuminate\Database\Query\Builder
    {
        if (!$this->_usesSource()) {
            return null;
        }
        $source = $this->sourceQuery();
        if ($source === null) {
            return null;
        }
        // toBase(): aplica os escopos globais do Model (lixeira, unidade, empresa).
        if ($source instanceof \Illuminate\Database\Eloquent\Builder) {
            $source = $source->toBase();
        }
        if (!$source instanceof \Illuminate\Database\Query\Builder) {
            throw new \LogicException(static::class . '::sourceQuery() precisa devolver uma consulta (Builder).');
        }
        // O model sai da consulta, mas continua sendo onde a linha é gravada
        // (editar na célula, excluir, manageRow) — fw#511.
        if ($this->model !== '') {
            $this->_sourceModel = $this->model;
        }
        $this->model = '';
        $this->_sourceInner = $source;

        return $source->getConnection()->query()->fromSub($source, 'mad_src');
    }

    /** A consulta de `sourceQuery()` (a de dentro do `mad_src`), para ler o select dela. */
    private ?\Illuminate\Database\Query\Builder $_sourceInner = null;

    /** Model da tela antes do `sourceQuery()` tirá-lo da consulta. */
    private string $_sourceModel = '';

    /**
     * Model onde a linha é lida e gravada: o `$model` da tela, mesmo quando a
     * listagem lê de `sourceQuery()` (que o tira da consulta).
     */
    protected function _recordModel(): string
    {
        if ($this->model !== '') {
            return $this->model;
        }
        if ($this->_sourceModel !== '') {
            return $this->_sourceModel;
        }
        try {
            return (string) (new \ReflectionProperty($this, 'model'))->getDefaultValue();
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * A linha `$id` da consulta de `sourceQuery()` (com as colunas extras dela),
     * ou null quando a listagem não a mostra.
     *
     * @return array<string, mixed>|null
     */
    protected function _sourceRow(int|string $id): ?array
    {
        $model = $this->_recordModel();
        if (! $this->_usesSource() || $model === '' || ! is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class)) {
            return null;
        }
        $pk = (new $model())->getKeyName();
        $find = function () use ($id, $pk): ?array {
            try {
                $q = $this->_buildQuery();
                $q->where('mad_src.' . $pk, $id);
                if ($this->searchQuery) {
                    ($this->searchQuery)($q);
                }
                $row = $q->first();
            } catch (\Throwable $e) {
                return null;
            }

            return $row === null ? null : (array) $row;
        };

        return $find() ?? $this->_withoutUserFilters($find);
    }

    /** @var array<string, list<string>> colunas da fonte, por SQL (só nesta requisição) */
    private array $_sourceColumnsBySql = [];

    /**
     * Os nomes das colunas que a consulta de `sourceQuery()` devolve, lidos do
     * próprio banco com `limit 0` (nenhuma linha é lida). Falha = lista vazia:
     * sem saber as colunas, nenhum filtro automático vira `where`.
     *
     * @return list<string>
     */
    protected function _sourceColumns(\Illuminate\Database\Query\Builder $source): array
    {
        $probe = (clone $source)->limit(0);
        $sql   = $probe->toSql();
        if (isset($this->_sourceColumnsBySql[$sql])) {
            return $this->_sourceColumnsBySql[$sql];
        }
        $cols = [];
        try {
            $conn = $probe->getConnection();
            $stmt = $conn->getReadPdo()->prepare($sql);
            $conn->bindValues($stmt, $conn->prepareBindings($probe->getBindings()));
            $stmt->execute();
            for ($i = 0, $n = $stmt->columnCount(); $i < $n; $i++) {
                $meta = $stmt->getColumnMeta($i);
                if (is_array($meta) && ($meta['name'] ?? '') !== '') {
                    $cols[] = (string) $meta['name'];
                }
            }
            $stmt->closeCursor();
        } catch (\Throwable $e) {
            error_log('[MadDataGrid::_sourceColumns] ' . static::class . ': ' . $e->getMessage());
        }

        return $this->_sourceColumnsBySql[$sql] = $cols;
    }

    /** O closure de busca que a fonte já recebe adaptado (para não embrulhar de novo). */
    private ?\Closure $_searchQueryForSource = null;

    /**
     * Com `sourceQuery()` a consulta é a do construtor de consultas, não a do
     * Eloquent. O `searchQuery` gerado é tipado `Builder $q` (o do Eloquent) e
     * quebrava a tela: o closure passa a receber a fonte embrulhada num Builder
     * do Eloquent, e os `where` dele caem na mesma consulta (#355).
     */
    private function _adaptSearchQueryToSource(): void
    {
        $fn = $this->searchQuery;
        if (!$fn instanceof \Closure || $fn === $this->_searchQueryForSource) {
            return;
        }
        $param    = (new \ReflectionFunction($fn))->getParameters()[0] ?? null;
        $eloquent = $param !== null && static::_hookWantsEloquent($param->getType());
        // fw#666: o que o closure filtra citando a tabela da fonte passa a valer
        // sobre o `mad_src` (ou é recusado), em qualquer consulta da tela.
        $this->searchQuery = $this->_searchQueryForSource = function ($q) use ($fn, $eloquent) {
            $mark = $this->_hookMark($q);
            $out  = $fn($eloquent && $q instanceof \Illuminate\Database\Query\Builder ? static::_eloquentOver($q) : $q);
            $this->_scopeHookToSource($q, $mark);

            return $out;
        };
    }

    /** Onde a consulta estava antes do gancho da tela (filtros, valores, ordem). */
    private function _hookMark($q): array
    {
        $b = $this->_queryBuilder($q);

        return [$b->wheres, $b->bindings['where'], $b->orders, $b->bindings['order']];
    }

    /**
     * fw#666 — com `sourceQuery()` a listagem lê de `(…) as mad_src`, e o filtro
     * do `onSearch` que citava a tabela da fonte (`pedido.status`) caía fora da
     * subconsulta: erro de banco (PostgreSQL 42P01, MySQL "Unknown column",
     * SQLite "no such column"). O que o gancho acrescentou desde `$mark` passa
     * a citar `mad_src.<coluna>` quando o select da fonte mostra de onde a
     * coluna vem; senão o gancho inteiro é desfeito e a consulta sai fechada,
     * com o aviso de filtro e as colunas que existem no log (fw#628).
     */
    private function _scopeHookToSource($q, array $mark): void
    {
        $b = $this->_queryBuilder($q);
        if ($this->_sourceInner === null || !$b instanceof \Illuminate\Database\Query\Builder
            || !$b->from instanceof \Illuminate\Contracts\Database\Query\Expression
            || !str_contains((string) $b->from->getValue($b->getGrammar()), 'mad_src')) {
            return;
        }
        $nWheres = count($mark[0]);
        $nOrders = count($mark[2] ?? []);
        try {
            $b->wheres = array_merge(array_slice($b->wheres, 0, $nWheres), $this->_sourceWheres(array_slice($b->wheres, $nWheres)));
            foreach (array_slice($b->orders ?? [], $nOrders, null, true) as $i => $o) {
                if (is_string($o['column'] ?? null)) {
                    $b->orders[$i]['column'] = $this->_sourceColumnRef($o['column']);
                }
            }
        } catch (\LogicException $e) {
            [$b->wheres, $b->bindings['where'], $b->orders, $b->bindings['order']] = $mark;
            $this->_failClosedOnSearch($q, $e);
        }
    }

    /** @param array<int, array<string, mixed>> $wheres */
    private function _sourceWheres(array $wheres): array
    {
        foreach ($wheres as $i => $w) {
            foreach (['column', 'first', 'second'] as $k) {
                if (is_string($w[$k] ?? null)) {
                    $wheres[$i][$k] = $this->_sourceColumnRef($w[$k]);
                }
            }
            foreach (is_array($w['columns'] ?? null) ? $w['columns'] : [] as $j => $c) {
                if (is_string($c)) {
                    $wheres[$i]['columns'][$j] = $this->_sourceColumnRef($c);
                }
            }
            // `where(function ($w) { … })`; subconsulta (exists, in) tem escopo próprio.
            if (($w['type'] ?? '') === 'Nested' && ($w['query'] ?? null) instanceof \Illuminate\Database\Query\Builder) {
                $w['query']->wheres = $this->_sourceWheres($w['query']->wheres);
            }
        }

        return $wheres;
    }

    /** `tabela.coluna` → `mad_src.<nome na fonte>`; o resto (sem tabela, `mad_src.x`, JSON, expressão) fica igual. */
    private function _sourceColumnRef(string $col): string
    {
        if (!preg_match('/^((?:[A-Za-z_][A-Za-z0-9_]*\.)*([A-Za-z_][A-Za-z0-9_]*))\.([A-Za-z_][A-Za-z0-9_]*)$/', $col, $m)
            || strcasecmp($m[1], 'mad_src') === 0) {
            return $col;
        }
        $name = $this->_sourceNameOf(strtolower($m[2]), $m[3]);
        if ($name === null) {
            $cols = $this->_sourceColumnsOfInner();
            throw new \LogicException(
                'onSearch de grade com sourceQuery() vê só as colunas que a consulta devolve (mad_src): '
                . ($cols !== [] ? implode(', ', $cols) : '(não foi possível ler as colunas)')
                . ". O filtro por `{$col}` não corresponde a nenhuma delas com certeza: filtre pelo nome que a consulta devolve, "
                . 'sem a tabela, ou ponha esse filtro dentro de sourceQuery().'
            );
        }
        $ref = 'mad_src.' . $name;
        if (!isset($this->_sourceRefsLogged[$col])) {
            $this->_sourceRefsLogged[$col] = true;
            \Illuminate\Support\Facades\Log::info('[MadDataGrid] ' . static::class . "::onSearch sobre sourceQuery(): {$col} → {$ref}");
        }

        return $ref;
    }

    /** @var array<string, true> reescritas já anotadas no log nesta requisição */
    private array $_sourceRefsLogged = [];

    /**
     * O nome que a fonte devolve para `$table.$col`, pelo select dela:
     * `t.c` / `t.c as a` dizem; `t.*` (ou `*` sem join) vale quando é a única
     * estrela e nenhum outro item devolve o mesmo nome. Dúvida = null.
     */
    private function _sourceNameOf(string $table, string $col): ?string
    {
        $inner   = $this->_sourceInner;
        $grammar = $inner->getGrammar();
        $tables  = [];
        foreach (array_merge([$inner->from], array_map(fn ($j) => $j->table, $inner->joins ?? [])) as $t) {
            if (is_string($t)) {
                $parts    = preg_split('/\s+as\s+/i', trim($t));
                $tables[] = strtolower(preg_replace('/^.*\./', '', (string) end($parts)));
            }
        }
        $items = [];
        foreach ($inner->columns ?? ['*'] as $c) {
            $sql = $c instanceof \Illuminate\Contracts\Database\Query\Expression ? (string) $c->getValue($grammar) : $c;
            if (is_string($sql)) {
                array_push($items, ...static::_splitSelectList($sql));
            }
        }
        $found = null;
        $stars = [];
        $names = [];   // nome devolvido => quantos itens o devolvem
        $col   = strtolower($col);
        foreach ($items as $item) {
            $item = trim(str_replace(['"', '`', '[', ']'], '', $item));
            if ($item === '*') {
                array_push($stars, ...$tables);
            } elseif (preg_match('/^(?:[A-Za-z_]\w*\.)*([A-Za-z_]\w*)\.\*$/', $item, $m)) {
                $stars[] = strtolower($m[1]);
            } elseif (preg_match('/^(?:[A-Za-z_]\w*\.)*([A-Za-z_]\w*)\.([A-Za-z_]\w*)(?:\s+as\s+([A-Za-z_]\w*))?$/i', $item, $m)) {
                $out = $m[3] ?? '' ?: $m[2];
                $names[strtolower($out)] = ($names[strtolower($out)] ?? 0) + 1;
                if (strtolower($m[1]) === $table && strtolower($m[2]) === $col) {
                    $found = $out;
                }
            } elseif (preg_match('/(?:^|\s)(?:as\s+)?([A-Za-z_]\w*)$/i', $item, $m)) {
                $names[strtolower($m[1])] = ($names[strtolower($m[1])] ?? 0) + 1;
            }
        }
        if ($found !== null) {
            return ($names[strtolower($found)] ?? 0) === 1 ? $this->_sourceSpelling($found) : null;
        }
        $stars = array_unique($stars);
        if ($stars === [$table] && !isset($names[$col])) {
            foreach ($this->_sourceColumnsOfInner() as $name) {
                if (strtolower($name) === $col) {
                    return $name;
                }
            }
        }

        return null;
    }

    /** O nome como o banco devolve (o PostgreSQL passa o alias sem aspas para minúsculas). */
    private function _sourceSpelling(string $name): string
    {
        if ($name === strtolower($name)) {
            return $name;
        }
        foreach ($this->_sourceColumnsOfInner() as $real) {
            if (strcasecmp($real, $name) === 0) {
                return $real;
            }
        }

        return $name;
    }

    /** @return list<string> as colunas que a fonte devolve (lidas do banco com `limit 0`) */
    private function _sourceColumnsOfInner(): array
    {
        $inner = $this->_sourceInner;

        return $inner === null ? [] : $this->_sourceColumns($inner->getConnection()->query()->fromSub($inner, 'mad_src'));
    }

    /** Itens de um select (`a.x, b.y as z, coalesce(a, b) as w`) — vírgula fora de parênteses e aspas. */
    private static function _splitSelectList(string $sql): array
    {
        $items = [];
        $depth = 0;
        $quote = '';
        $cur   = '';
        foreach (str_split($sql) as $ch) {
            if ($quote !== '') {
                $quote = $ch === $quote ? '' : $quote;
            } elseif ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
            } elseif ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
            } elseif ($ch === ',' && $depth === 0) {
                $items[] = $cur;
                $cur     = '';
                continue;
            }
            $cur .= $ch;
        }
        $items[] = $cur;

        return array_values(array_filter(array_map('trim', $items), fn ($i) => $i !== ''));
    }

    /**
     * Decora UM registro para a linha reapresentada pelo `manageRow`.
     *
     * Existe porque os dois caminhos de render não passam pelo mesmo lugar: a
     * listagem inteira nasce do `query()` do control (que é onde a subclasse
     * carimba coluna VIRTUAL — a que não existe no banco), enquanto o
     * `renderSingleRow()` refaz o registro sozinho, com `find($id)`, e pulava
     * essa decoração. Resultado: a linha voltava do `manageRow` com as colunas
     * virtuais VAZIAS — badge em branco, `when-field` lendo '' e anunciando o
     * rótulo errado na ação — e só se corrigia no F5. O sintoma era discreto
     * (uma linha certa, a que acabou de mudar errada) e não havia erro nem log.
     *
     * Quem carimba no `query()` sobrescreve aqui com a MESMA regra, sobre um
     * item só:
     *
     *     protected function decorateRow(array|object $record): array|object
     *     {
     *         return $this->withPasswordStatus([$record])[0] ?? $record;
     *     }
     *
     * Default: no-op. Grid que não sobrescreve renderiza exatamente como antes.
     *
     * @param  array|object  $record  registro recém-carregado (Eloquent, em regra)
     * @return array|object           o mesmo registro decorado, ou um array de
     *                                atributos que prevalece sobre os do banco
     */
    protected function decorateRow(array|object $record): array|object
    {
        return $record;
    }

    // ── Lifecycle ────────────────────────────────────────────────────────

    public function mount(array $params = []): void
    {
        $this->_gridMounted = true;

        // MadFiltersTrait — init form + carrega state de filtros
        $this->_initFiltersForm();

        // Período padrão declarado ($defaultPeriod) — so se subclasse nao seedou
        if ($this->_defaultPeriodPreset() !== '' && $this->mes === '' && $this->ano === ''
            && $this->dtIni === '' && $this->dtFim === '' && $this->preset === '') {
            $this->_seedDefaultPeriod();
        }

        // Period default — so se subclasse nao seedou
        if ($this->defaultToCurrentPeriod && $this->mes === '' && $this->ano === '') {
            $this->mes = date('m');
            $this->ano = date('Y');
        }

        // Filter session (so se rememberFilters=true)
        $before = $this->_filterPropValues();
        $this->loadFilterSession();

        // Request hydrate
        $req = array_merge($_GET ?? [], $_POST ?? []);
        $this->_svNoteOpenSource($req, $params);
        $this->_hydrateOpenFilters($req, $params);
        $this->_noteOpenFilterOutside($before);

        $this->syncFormFields();

        // Grid pagination/sort session + load (adiado com no-auto-load)
        $this->_restoreFromSession();
        // remember-filters: o guardado da última visita; o link vence de novo.
        $this->_restoreRemembered($req, $params);
        // Filtro avançado padrão do usuário: só tem efeito quando as defs já
        // são conhecidas aqui (grid standalone — o MadGrid as aplica antes do
        // parent::mount()). No <mad-grid self> quem aplica é o render.
        $this->_cfApplyDefaultFilter();
        // Visão padrão do usuário (grid standalone; no `self` quem aplica é o render).
        $this->_svApplyDefault();
        if ($this->_autoLoadAllowed()) {
            $this->loadData();
        }
    }

    public function hydrate(): void
    {
        $this->_gridHydrated = true;

        // remember-filters vem do Blade (protegida: não viaja no estado). A
        // ação roda antes do render: a config do último render diz se a carga
        // que ela fizer grava o estado para a próxima abertura.
        $cfg = $this->_bladeGridConfig();
        if ($cfg === []) {
            $cached = function_exists('session') ? session(static::class . '_dg_cfg') : null;
            $cfg    = is_array($cached) ? $cached : [];
        }
        if (array_key_exists('rememberFilters', $cfg)) {
            $this->rememberFilters = (bool) $cfg['rememberFilters'];
        }

        // Antes de qualquer ação: o método chamado (ação em lote, botão do
        // cabeçalho, ação de linha) já enxerga a seleção que o usuário vê.
        $this->_syncSelection();
        // A carga fica para quem usa as linhas (ver $_loadDeferred): as ações
        // da grade carregam sozinhas, o render carrega o que desenha, e a ação
        // do app numa tela que desenha a grade carrega antes, como sempre.
        if ($this->_autoLoadAllowed()) {
            $this->_loadDeferred = true;
        }
    }

    /** Faz a carga que o hydrate() adiou, se ninguém a fez ainda. */
    protected function _loadIfDeferred(): void
    {
        if ($this->_loadDeferred) {
            $this->loadData();
        }
    }

    /** O render começou: a grade ainda não foi desenhada nele. */
    public function rendering(): void
    {
        $this->_renderSeen = true;
        $this->_gridDrawn  = false;
    }

    public function _getState(): array
    {
        $state = parent::_getState();
        // Depois do render vale o que ele desenhou; antes (o retrato que o
        // handler tira antes da ação), o que veio no estado — sem diferença
        // entre os dois, o handler não gera op para a marca.
        $off = $this->_renderSeen ? !$this->_gridDrawn : $this->_gridOffView;
        if ($off) {
            $state['_gridOffView'] = true;
        }
        // Sem <mad-row-select> o estado sai como sempre saiu.
        if ($this->gridSelectRule === []) {
            unset($state['gridSelectRule']);
        }

        return $state;
    }

    public function _setState(array $state): void
    {
        $this->_gridOffView = !empty($state['_gridOffView']);
        unset($state['_gridOffView']);
        parent::_setState($state);
    }

    /**
     * Filtros que vêm no LINK da abertura — query string e params de quem abre
     * a tela (`<mad-transporter :params>`, `Mad.go`, `<mad-nav :params>`) — numa
     * tela cujo mount() não chama parent::mount(), o formato que a plataforma
     * gera. O mount() do framework sempre os aplicou; nessas telas só o
     * remember-filters os aplicava, e só quando havia uma visita guardada: a
     * listagem embutida que recebe `rota_dia_id` pelo transporter vinha vazia
     * com o "Lembrar filtros" desligado e na 1ª abertura com ele ligado (#441).
     *
     * Só as props públicas que a tela declarou como filtro (discoverFilterProps:
     * fora `$notFilterProps` e as do framework) e o período; valor vazio não
     * apaga nada. O onSearch() da tela continua inteiro por cima — o link só
     * escolhe o valor do filtro, nunca tira a regra de carregamento. Na ação o
     * estado é o da tela e nada daqui roda.
     */
    private function _linkFiltersOnOpen(array $params): void
    {
        if ($this->_gridMounted || $this->_gridHydrated || isset($_POST['mad_state'])) {
            return;   // parent::mount() já aplicou (ou é uma ação)
        }
        $link  = array_merge($_GET ?? [], $_POST ?? []);
        $names = array_merge(['mes', 'ano', 'dtIni', 'dtFim', 'preset'], $this->_filterLinkNames());
        $hit   = false;
        foreach ([$link, $params] as $src) {
            foreach ($names as $n) {
                $v = $src[$n] ?? null;
                if ($v !== null && $v !== '' && $v !== []) {
                    $hit = true;
                    break 2;
                }
            }
        }
        if (!$hit) {
            return;   // sem filtro no link: a abertura sai como antes
        }
        $this->_svNoteOpenSource($link, $params);
        $before = $this->_filterPropValues();
        $this->_hydrateOpenFilters($link, $params);
        $this->_noteOpenFilterOutside($before);
        $this->syncFormFields();
        $this->_dataLoaded = false;
    }

    /**
     * Fórum #520 (5.388.5) — o campo de filtro `$name` tem "Somente leitura
     * para" e o usuário logado está travado. Na abertura, o valor que o link
     * (query string, params de quem abre), o filtro lembrado ou a visão salva
     * puseram nesse filtro não vale para ele: o filtro volta ao valor que a tela
     * deu (vazio → o padrão do campo, por _filterFieldDefault) e a lista
     * recarrega com ele. Decisão do dono (09/12/2026): link de outra tela que
     * abre a listagem já filtrada deixa de valer nesse campo para o travado.
     *
     * Valor posto depois pelo código da tela (mount, onSearch) fica: só volta o
     * que veio de fora. Numa ação nada vem de fora — o estado é o da tela e o
     * navegador não muda o campo travado (MadComponent::_propTakesFromBrowser).
     *
     * @internal chamado por MadFormRegistry::readonlyFor(), antes de o campo ler o valor
     */
    public function _filterFieldLocked(string $name): void
    {
        if (!array_key_exists($name, $this->_openFilterOutside)) {
            return;
        }
        [$screen, $outside] = $this->_openFilterOutside[$name];
        unset($this->_openFilterOutside[$name]);
        if ($this->_filterValue($name) !== $outside) {
            return;   // a tela trocou o valor depois: fica o dela
        }
        $this->_writeFilter($name, $screen);
        if (isset($this->form) && $this->form instanceof \Mad\Form\MadForm) {
            $this->form->set($name, $screen);
        }
        \Mad\Component\MadRenderContext::overrideValue($this, $name, $screen);
        $this->page        = 1;
        $this->_dataLoaded = false;
        if ($this->filtersRemembered) {
            $this->filtersRemembered = $this->_rememberedHasFilter();
        }
    }

    /**
     * @var array<string, array{0: mixed, 1: mixed}> filtro que veio de fora na
     *      abertura (link, lembrado, visão salva): [valor da tela antes, valor posto]
     */
    private array $_openFilterOutside = [];

    /** @return array<string, mixed> valor de cada prop de filtro da tela agora */
    private function _filterPropValues(): array
    {
        $values = [];
        foreach ($this->discoverFilterProps() as $name) {
            $values[$name] = $this->_filterValue($name);
        }

        return $values;
    }

    /**
     * Anota o filtro que mudou desde `$before` por algo de fora (link, lembrado,
     * visão salva) — só na abertura; numa ação o estado é o da tela. Guarda o
     * valor da tela de ANTES da primeira mudança e o último valor posto.
     *
     * @param array<string, mixed> $before {@see _filterPropValues()}
     */
    private function _noteOpenFilterOutside(array $before): void
    {
        if ($this->_gridHydrated || isset($_POST['mad_state'])) {
            return;
        }
        foreach ($this->_filterPropValues() as $name => $now) {
            if (!array_key_exists($name, $before) || $now === $before[$name]) {
                continue;
            }
            $screen = array_key_exists($name, $this->_openFilterOutside) ? $this->_openFilterOutside[$name][0] : $before[$name];
            $this->_openFilterOutside[$name] = [$screen, $now];
        }
    }

    /**
     * Fórum #520 — um campo do bloco de filtros foi desenhado com o valor
     * padrão da tag (`default`, `:default="session('userid')"`, `value`)
     * porque o filtro estava vazio. O navegador devolve esse valor na próxima
     * ação (página, ordem, por página), e a grade passava a filtrar só a
     * partir dela: a abertura listava tudo ("1–15 de 25") e a página 2 vinha
     * filtrada — vazia. O valor que o campo mostra vira o filtro da carga, do
     * mesmo jeito que o período padrão ($defaultPeriod).
     *
     * Só na abertura e no "Limpar" (que volta a tela a como abriu), e só antes
     * de a grade ser desenhada (o bloco de filtros vem antes dela). Numa ação o
     * filtro vazio é escolha de quem usa a tela. Filtro já preenchido (link,
     * lembrado, volta do formulário) fica com o valor dele.
     *
     * `$shown` false: o campo veio com outro valor; só guarda qual é o padrão.
     *
     * Devolve se o campo deve ser desenhado com o padrão. Numa ação, filtro
     * vazio no bloco é o "Todos" que o usuário escolheu (limpou o campo): o
     * campo fica vazio, como a lista. Desenhado com o padrão, o navegador o
     * devolvia no próximo Pesquisar ou página e a lista voltava a filtrar por
     * ele sem ninguém ter pedido (fórum #520, reaberto).
     *
     * @internal chamado por MadFieldValue
     */
    public function _filterFieldDefault(string $name, string $value, bool $shown = true): bool
    {
        if ($value === '' || $this->_gridDrawn) {
            return true;
        }
        if (!in_array($name, $this->discoverFilterProps(), true)) {
            return true;
        }
        // O padrão é da tela, não do usuário: com ele a tela não abre com o
        // aviso "Filtros da sua última visita" (como o período padrão).
        $this->_filterFieldDefaults[$name] = $value;
        if ($this->filtersRemembered) {
            $this->filtersRemembered = $this->_rememberedHasFilter();
        }
        if (!$shown) {
            return true;   // o campo já veio com outro valor (link, lembrado, escolhido)
        }
        $current = $this->_filterValue($name);
        // Filtro de várias opções (prop array) tem o padrão dele no próprio campo.
        if ($current !== null && $current !== '') {
            return true;
        }
        if (!$this->_filterDefaultsAgain && ($this->_gridHydrated || isset($_POST['mad_state']))) {
            return false;
        }
        $value = $this->_coerceFilterValue($name, $value);
        if (!is_string($value) || $value === '') {
            return true;
        }
        $this->$name = $value;
        if (isset($this->form) && $this->form instanceof \Mad\Form\MadForm) {
            $this->form->set($name, $value);
        }
        $this->_dataLoaded = false;

        return true;
    }

    /** "Limpar" desta requisição: os padrões dos campos de filtro voltam a valer. */
    private bool $_filterDefaultsAgain = false;

    /** @var array<string, string> valor padrão de cada campo de filtro desenhado nesta requisição */
    private array $_filterFieldDefaults = [];

    /** O mount() do framework rodou nesta requisição (a tela chamou parent::mount()). */
    private bool $_gridMounted = false;

    /** Requisição de uma ação (estado restaurado), não a abertura da tela. */
    private bool $_gridHydrated = false;

    /**
     * Período padrão ($defaultPeriod) na ABERTURA de uma tela cujo mount()
     * não chama parent::mount() — o formato que a plataforma gera. Sem isto
     * ela abria sem período, com a tabela inteira, e só o Limpar aplicava o
     * padrão (#339). Mesma ordem do mount(): padrão, depois o período lembrado
     * (rememberFilters) e o do link, que vencem. Só na abertura: numa ação o
     * período vazio é escolha do usuário (o × do filtro).
     */
    private function _seedDefaultPeriodOnOpen(): void
    {
        if ($this->_gridMounted || $this->_gridHydrated || isset($_POST['mad_state'])
            || $this->_defaultPeriodPreset() === '') {
            return;
        }
        if ($this->mes !== '' || $this->ano !== '' || $this->dtIni !== '' || $this->dtFim !== '' || $this->preset !== '') {
            return;   // a própria tela já escolheu um período
        }
        $period = array_flip(['mes', 'ano', 'dtIni', 'dtFim', 'preset']);
        $this->_seedDefaultPeriod();
        if ($this->rememberFilters ?? false) {
            $saved = session($this->filterSessionKey('state'));
            if (is_array($saved)) {
                $this->applyFilterStateSnapshot(array_intersect_key($saved, $period));
            }
        }
        $this->hydrateFiltersFromArray(array_intersect_key(array_merge($_GET ?? [], $_POST ?? []), $period));
        $this->syncFormFields();
        $this->_dataLoaded = false;
    }

    // ── Seleção de linhas ────────────────────────────────────────────────

    /**
     * Ids marcados no grid — formato `[id => id]` (strings), como o
     * TCheckGroup/sessão do 4.0: percorra com foreach, passe a whereIn/count,
     * teste com isset($ids[$id]).
     *
     * É entrada do usuário (veio do navegador): autorize e filtre no método
     * que processa, como faria com qualquer parâmetro.
     */
    public function selectedIds(): array
    {
        $this->_syncSelection(true);

        return MadGridSelection::normalize($this->selection);
    }

    /** Substitui a seleção (vale para a tela e para quem lê de outra tela). */
    public function setSelectedIds(mixed $ids): void
    {
        $this->_selectionSynced = true;
        $this->_selectionSetHere = true;
        $norm = MadGridSelection::normalize($ids);
        $this->selection = array_values($norm);
        MadGridSelection::put($this->_selectionKey(), $norm);
    }

    /** Desmarca tudo (ex.: depois de processar o lote). */
    public function clearSelection(): void
    {
        $this->setSelectedIds([]);
    }

    /**
     * Ação em lote com `target=`: abre a tela passando `ids` ("1,2,3").
     *
     * Passa pelo servidor de propósito: esta requisição traz a seleção no
     * campo oculto e a grava na sessão ANTES de abrir o destino — quem lê por
     * MadGridSelection::get() na tela aberta vê exatamente o que foi marcado.
     * O alvo vem do state (índice), nunca do navegador.
     */
    public function onBulkOpen(int $index): \Mad\Http\MadResponse
    {
        $cfg = $this->bulkActions[$index] ?? null;
        // Ação pronta (preset): o botão sem método chega aqui, como o target.
        if (is_array($cfg) && ($cfg['preset'] ?? '') !== '') {
            return $this->onBulkRun($index);
        }
        $target = is_array($cfg) ? (string) ($cfg['target'] ?? '') : '';
        if ($target === '') {
            return (new \Mad\Http\MadResponse())->toast(__('grid.bulk_unavailable'), 'warning');
        }
        // O botão desta ação não está na barra (perfil sem ela): o pedido
        // forjado também não abre a tela.
        $perm = $this->_bulkDecision($cfg);
        if ($perm['mode'] !== 'allow') {
            return (new \Mad\Http\MadResponse())->toast($perm['title'] !== '' ? $perm['title'] : __('grid.bulk_unavailable'), 'warning');
        }

        $ids = $this->_selRuleSelected();
        $min = (int) ($cfg['min'] ?? 1);
        if (count($ids) < $min) {
            return (new \Mad\Http\MadResponse())->toast(trans_choice('grid.bulk_min', $min, ['count' => $min]), 'warning');
        }

        return \Mad\Http\MadResponse::open(
            $target,
            [MadGridSelection::PARAM => implode(',', $ids)],
            (string) ($cfg['targetMethod'] ?? 'show') ?: 'show'
        );
    }


    // ── Ações em lote prontas (<mad-bulk-action preset>, fórum #215) ─────

    /** Nome do campo do diálogo do `ask` (o valor volta como parâmetro, não por mad_model). */
    private const BULK_ASK_FIELD = 'value';

    /** Códigos mostrados no aviso de falha (o resto vira "e mais N"). */
    private const BULK_SHOW_IDS = 5;

    /** Teto de opções do combo do diálogo do `ask`. */
    private const BULK_ASK_MAX_OPTIONS = 1000;

    /** Colunas que costumam descrever um registro (rótulo do combo deduzido). */
    private const BULK_DISPLAY_GUESS = ['nome', 'name', 'descricao', 'description', 'titulo', 'title', 'razao_social', 'label'];

    /**
     * Ação em lote PRONTA (`<mad-bulk-action preset="delete|set">`): quem
     * executa é o framework — a tela não escreve PHP. O botão da barra de
     * seleção chama este método com o índice da ação, como o `onBulkOpen`.
     *
     * Regras dos dois presets:
     *  - a config (preset, coluna, valor) vem do estado cifrado pelo índice,
     *    nunca do navegador; a permissão é a da ação de linha equivalente
     *    (Excluir / editar na célula), recusada aqui também;
     *  - os ids marcados passam pela consulta da PRÓPRIA listagem (model,
     *    unidade/tenant, filtros fixos da tela): id forjado de um registro
     *    que ela não mostra é "não encontrado";
     *  - um por um, pelo Model (eventos, exclusão lógica, auditoria), cada
     *    um na sua transação: a falha de um não derruba o lote;
     *  - quem falhou continua marcado, quem deu certo sai da seleção; a
     *    listagem recarrega na mesma página (ou na última que sobrou) e os
     *    avisos dizem quantos deram certo, quantos não e por quê.
     *
     * Fase 2: `export` (só os marcados, pelo exportador da listagem — não
     * mexe na seleção), `duplicate` (uma cópia de cada, com `mark`/`reset`/
     * `with`) e `routine` (a rotina do projeto em cada marcado). Com mais de
     * `$bulkBatchSize` marcados (menos no export), o lote roda em partes:
     * a primeira resposta só abre a janela de progresso, e o navegador pede
     * cada parte em {@see onBulkStep()}.
     *
     * @param mixed      $value valor digitado no diálogo do `ask` (null = ainda não perguntado)
     * @param int|string $along 1 = quem clicou confirmou excluir junto o que pertence aos
     *                          registros (a mesma pergunta do Excluir da linha)
     * @param array      $hiddenColumns export: colunas que o usuário escondeu no seletor
     */
    public function onBulkRun(int $index, mixed $value = null, int|string $along = 0, array $hiddenColumns = []): \Mad\Http\MadResponse
    {
        $resp = new \Mad\Http\MadResponse();
        $cfg  = $this->bulkActions[$index] ?? null;
        if (!is_array($cfg) || ($cfg['preset'] ?? '') === '') {
            $this->skipFullRender();

            return $resp->toast(__('grid.bulk_unavailable'), 'warning');
        }
        // O botão desta ação não está na barra (perfil sem ela): o pedido
        // forjado também não executa.
        $perm = $this->_bulkDecision($cfg);
        if ($perm['mode'] !== 'allow') {
            $this->skipFullRender();

            return $resp->toast($perm['title'] !== '' ? $perm['title'] : __('grid.bulk_unavailable'), 'warning');
        }

        $ids = $this->_selRuleSelected();
        $min = max(1, (int) ($cfg['min'] ?? 1));
        if (count($ids) < $min) {
            $this->skipFullRender();

            return $resp->toast(trans_choice('grid.bulk_min', $min, ['count' => $min]), 'warning');
        }

        $model = $this->_recordModel();
        if ($model === '' || !is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class)) {
            $this->skipFullRender();

            return $resp->toast(__('grid.bulk_no_model'), 'warning');
        }

        $preset = (string) $cfg['preset'];
        if ($preset === 'export') {
            return $this->_bulkExport($ids, (string) ($cfg['format'] ?? 'xlsx'), $hiddenColumns);
        }
        if ($preset === 'duplicate' && !empty($cfg['openForm'])) {
            return $this->_bulkCopyToForm($cfg, $ids, $model);
        }

        $plan = $this->_bulkPlan($cfg, $model);
        if (is_string($plan)) {
            $this->skipFullRender();

            return $resp->toast($plan, 'warning');
        }

        if ($preset === 'set') {
            if (!empty($cfg['ask'])) {
                $field = $this->_bulkAskField($cfg, $model);
                if ($value === null) {
                    return $this->_bulkAskDialog($index, $cfg, $field);
                }
                $error = null;
                $value = $this->_bulkAskValue($field, $value, $error);
                if ($error !== null) {
                    $this->skipFullRender();

                    return $resp->toast($error, 'warning');
                }
            } else {
                $value = ($cfg['value'] ?? null) === '' ? null : ($cfg['value'] ?? null);
            }
        } else {
            $value = null;   // só o `ask` do set tem valor vindo do navegador
        }

        $confirmed = (string) $along === '1';
        if (count($ids) > max(1, $this->bulkBatchSize)) {
            return $this->_bulkJobStart($index, $cfg, $ids, $value, $confirmed);
        }

        $out = $this->_bulkProcess($cfg, $plan, $ids, $value, $confirmed);

        return $this->_bulkConclude($index, $cfg, $ids, $out, true);
    }

    /**
     * O que o preset precisa, conferido contra o banco e o Model (allowlist):
     * nada vem do navegador. Devolve o plano ou o texto da recusa (o motivo
     * técnico vai para o log).
     *
     *  - set: a coluna existe na tabela (e não é a chave);
     *  - duplicate: `mark` é coluna de texto, `reset` são colunas, `with` são
     *    relações hasMany do Model;
     *  - routine: a rotina existe, tem botão, tem origem e a origem é o
     *    model da listagem.
     *
     * @return array<string, mixed>|string
     */
    protected function _bulkPlan(array $cfg, string $model): array|string
    {
        $preset = (string) ($cfg['preset'] ?? '');
        $refuse = function (string $why) use ($model): string {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: ação em lote recusada — ' . $why . ' (' . static::class . ', ' . $model . ').'
            );

            return __('grid.bulk_unavailable');
        };

        if ($preset === 'set') {
            $column = (string) ($cfg['field'] ?? '');
            if (!$this->_bulkColumnExists($model, $column)) {
                return $refuse('"' . static::_logSafe($column) . '" não é coluna do model');
            }

            return ['column' => $column];
        }

        if ($preset === 'duplicate') {
            return MadBulkCopy::planDuplicate($cfg, $model, static::class);
        }

        if ($preset === 'routine') {
            $class = $this->_bulkRoutineClass($cfg, $model, $why);

            return $class === null ? $refuse($why) : ['class' => $class, 'mode' => (string) ($cfg['mode'] ?? 'redo')];
        }

        return [];   // delete
    }

    /**
     * Os registros marcados pelo preset, um por um — sem recarregar nem
     * avisar (quem chama decide: {@see _bulkConclude()} ou uma parte do lote
     * grande).
     *
     * @param  array<int|string, string> $ids
     * @return array{done:int, fail:array<string,string>, along:array<string,array>}
     */
    protected function _bulkProcess(array $cfg, array $plan, array $ids, ?string $value, bool $confirmedAlong): array
    {
        $ids     = array_values(array_map('strval', $ids));
        $records = $this->_bulkRecords($ids);
        // <mad-row-select>: quem não pode ser marcado agora não entra.
        $ids     = $this->_selRuleRecords($ids, $records);

        return match ((string) ($cfg['preset'] ?? '')) {
            'delete'    => $this->_bulkDeleteRun($records, $ids, $confirmedAlong),
            'set'       => $this->_bulkSetRun($records, $ids, (string) $plan['column'], $value),
            'duplicate' => $this->_bulkDuplicateRun($records, $ids, $plan),
            'routine'   => $this->_bulkRoutineRun($records, $ids, $plan),
            default     => ['done' => 0, 'fail' => array_fill_keys($ids, 'refused'), 'along' => []],
        };
    }

    /**
     * Fim do lote: seleção (quem falhou continua marcado), recarga e avisos —
     * e, no excluir, a pergunta do que vai junto.
     *
     * @param array{done:int, fail:array, along:array} $out
     * @param bool $updateSelection false = o lote em partes já tirou da seleção quem deu certo
     * @param bool $askAlong        false = não pergunta do que vai junto (lote parado no meio)
     */
    protected function _bulkConclude(int $index, array $cfg, array $ids, array $out, bool $updateSelection, bool $askAlong = true): \Mad\Http\MadResponse
    {
        $verb  = self::BULK_VERBS[(string) ($cfg['preset'] ?? '')] ?? 'updated';
        $along = $out['along'] ?? [];
        $resp  = $this->_bulkFinish($ids, (int) $out['done'], ($out['fail'] ?? []) + $along, $verb, $updateSelection);
        if ($along === [] || !$askAlong) {
            return $resp;
        }

        $what = [];
        foreach ($along as $list) {
            foreach ($list as $item) {
                $label = (string) ($item['label'] ?? '');
                $what[$label] = ($what[$label] ?? 0) + (int) ($item['count'] ?? 0);
            }
        }
        $txt = [];
        foreach ($what as $label => $n) {
            $txt[] = $n > 0 ? $label . ' (' . $n . ')' : $label;
        }
        $n    = count($along);
        $repl = ['count' => $n, 'what' => implode(', ', $txt)];
        $msg  = trans_choice('grid.bulk_along', $n, $repl);
        // Lixeira (fw#643): o que vai junto vai para a lixeira, não some. App
        // com o `lang/` de antes (sem a chave nova) cai no texto do pacote.
        if (!empty($out['trash'])) {
            $msg = trans_choice('grid.bulk_along_trash', $n, $repl);
            if ($msg === 'grid.bulk_along_trash') {
                $msg = $n === 1
                    ? "1 registro leva junto para a lixeira o que pertence a ele ({$repl['what']}). Excluir também?"
                    : "{$n} registros levam junto para a lixeira o que pertence a eles ({$repl['what']}). Excluir também?";
            }
        }
        $ask = \Mad\Ui\MadMessage::confirm(
            mad_t('mad.error.delete_along_title'),
            e($msg),
            $this,
            'trash-2'
        )
            ->button(mad_t('mad.error.delete_along_confirm'), 'onBulkRun', [$index, null, 1], 'destructive')
            ->onCancel(mad_t('mad.error.delete_along_cancel'))
            ->build();
        $resp->ops = array_merge($resp->ops, $ask->ops);

        return $resp;
    }

    /** Verbo dos avisos de cada preset (grid.bulk_<verbo> / grid.bulk_not_<verbo>). */
    private const BULK_VERBS = ['delete' => 'deleted', 'set' => 'updated', 'duplicate' => 'duplicated', 'routine' => 'ran'];

    /**
     * Os registros marcados que a listagem alcança — `[id => Model]`. A
     * consulta é a da própria listagem SEM os filtros do usuário (a seleção
     * sobrevive à troca de filtro: o marcado continua valendo), mas com o
     * recorte fixo da tela: model, escopos globais (unidade/tenant),
     * `:filters`, critérios do `onSearch()`. Tela com `query()` próprio vale o
     * Model com os escopos dele, como no Excluir da linha.
     *
     * @param  array<int|string, string> $ids
     * @return array<string, \Illuminate\Database\Eloquent\Model>
     */
    protected function _bulkRecords(array $ids): array
    {
        $model = $this->_recordModel();
        $ids   = array_values(array_map('strval', $ids));
        $found = [];
        $keep  = function (iterable $rows) use (&$found): void {
            foreach ($rows as $row) {
                if ($row instanceof \Illuminate\Database\Eloquent\Model) {
                    $found[(string) $row->getKey()] = $row;
                }
            }
        };

        if ((new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() !== self::class) {
            foreach (array_chunk($ids, 500) as $chunk) {
                $keep($model::query()->whereKey($chunk)->get());
            }

            return $found;
        }
        if ($this->_usesSource()) {
            foreach ($ids as $id) {
                if ($this->_sourceRow($id) !== null && ($row = $model::find($id)) !== null) {
                    $found[(string) $row->getKey()] = $row;
                }
            }

            return $found;
        }

        $this->_withoutUserFilters(function () use ($ids, $keep): void {
            foreach (array_chunk($ids, 500) as $chunk) {
                $q = $this->_buildQuery();
                if (!method_exists($q, 'whereKey')) {
                    return;
                }
                $q->whereKey($chunk);
                if ($this->searchQuery) {
                    ($this->searchQuery)($q);
                }
                $keep($q->get());
            }
        });

        return $found;
    }

    /** preset="delete": um por um pelo Model, como o Excluir da linha. */
    protected function _bulkDelete(int $index, array $ids, bool $confirmedAlong): \Mad\Http\MadResponse
    {
        $cfg = $this->bulkActions[$index] ?? ['preset' => 'delete'];
        $out = $this->_bulkDeleteRun($this->_bulkRecords($ids), array_values(array_map('strval', $ids)), $confirmedAlong);

        return $this->_bulkConclude($index, is_array($cfg) ? $cfg : ['preset' => 'delete'], $ids, $out, true);
    }

    /**
     * Exclusão de cada marcado (sem recarregar nem avisar).
     *
     * @param array<string, \Illuminate\Database\Eloquent\Model> $records
     * @param list<string> $ids
     * @return array{done:int, fail:array<string,string>, along:array<string,array>}
     */
    protected function _bulkDeleteRun(array $records, array $ids, bool $confirmedAlong): array
    {
        $done  = 0;
        $fail  = [];   // id => motivo
        $along = [];   // id => o que vai junto (falta a confirmação)
        $trash = false; // os marcados vão para a lixeira (fw#643: muda a pergunta)
        foreach ($ids as $id) {
            $id     = (string) $id;
            $record = $records[$id] ?? null;
            if ($record === null) {
                $fail[$id] = 'gone';
                continue;
            }
            // Condições do <mad-del> da linha (display-condition, when-*,
            // disabled-*) valem para o lote também.
            if (!$this->_gridDeleteAllowedFor($record)) {
                $fail[$id] = 'refused';
                continue;
            }
            try {
                // Lixeira: marcar não esbarra em quem usa o registro (a chave
                // estrangeira não reclama), e o que vai junto vai para a lixeira.
                $toTrash = \Mad\Ui\MadRecordInUse::isTrashDelete($record);
                $trash   = $trash || $toTrash;
                if (!$confirmedAlong) {
                    $with = \Mad\Ui\MadRecordInUse::alongWith($record);
                    if ($with !== []) {
                        if (!$toTrash && \Mad\Ui\MadRecordInUse::message($record) !== null) {
                            $fail[$id] = 'in_use';
                        } else {
                            $along[$id] = $with;
                        }
                        continue;
                    }
                }
                $deleted = $record->getConnection()->transaction(function () use ($record, $confirmedAlong, $toTrash): bool {
                    // delete() devolve false quando um `deleting` cancela; o
                    // estado do registro confirma (saiu do banco ou foi para a
                    // lixeira).
                    $result = $record->delete();
                    $ok     = $result !== false
                        && (!$record->exists || (method_exists($record, 'trashed') && $record->trashed()));
                    // "Excluir tudo" confirmado num registro com lixeira: as
                    // filhas com lixeira vão junto (fw#643).
                    if ($ok && $confirmedAlong && $toTrash) {
                        \Mad\Ui\MadRecordInUse::trashAlong($record);
                    }

                    return $ok;
                });
                if ($deleted) {
                    $done++;
                } else {
                    $fail[$id] = 'refused';
                }
            } catch (\Throwable $e) {
                $fail[$id] = $this->_bulkReason($e, true);
            }
        }

        return ['done' => $done, 'fail' => $fail, 'along' => $along, 'trash' => $trash];
    }

    /** preset="set": grava `$column` = `$value` nos marcados, um por um pelo Model. */
    protected function _bulkSet(array $ids, string $column, ?string $value): \Mad\Http\MadResponse
    {
        $ids = array_values(array_map('strval', $ids));
        $out = $this->_bulkSetRun($this->_bulkRecords($ids), $ids, $column, $value);

        return $this->_bulkFinish($ids, $out['done'], $out['fail'], 'updated');
    }

    /**
     * @param array<string, \Illuminate\Database\Eloquent\Model> $records
     * @param list<string> $ids
     * @return array{done:int, fail:array<string,string>, along:array}
     */
    protected function _bulkSetRun(array $records, array $ids, string $column, ?string $value): array
    {
        $done = 0;
        $fail = [];
        foreach ($ids as $id) {
            $id     = (string) $id;
            $record = $records[$id] ?? null;
            if ($record === null) {
                $fail[$id] = 'gone';
                continue;
            }
            try {
                $saved = $record->getConnection()->transaction(function () use ($record, $column, $value) {
                    $record->$column = $value;

                    return $record->save();
                });
                if ($saved === false) {
                    $fail[$id] = 'refused';   // `saving`/`updating` do Model recusou
                } else {
                    $done++;
                }
            } catch (\Throwable $e) {
                $fail[$id] = $this->_bulkReason($e, false);
            }
        }

        return ['done' => $done, 'fail' => $fail, 'along' => []];
    }

    /**
     * preset="duplicate": uma cópia de cada marcado pelo Eloquent
     * (`replicate()` + `save()` — os eventos `replicating`/`creating`/
     * `saving` do Model valem), cada uma numa transação com os itens de
     * `with` (a chave estrangeira deles passa a apontar para a cópia).
     *
     * `mark` ganha o sufixo " (cópia)" cabendo no tamanho da coluna; `reset`
     * volta ao padrão do Model (`$attributes`) ou, sem ele, ao do banco (a
     * coluna sai do INSERT). Coluna única repetida = motivo "valor que não
     * pode repetir" e nada daquele registro fica gravado.
     *
     * @param array<string, \Illuminate\Database\Eloquent\Model> $records
     * @param list<string> $ids
     * @param array{mark:string, markMax:?int, reset:list<string>, with:list<string>} $plan
     * @return array{done:int, fail:array<string,string>, along:array}
     */
    protected function _bulkDuplicateRun(array $records, array $ids, array $plan): array
    {
        $done   = 0;
        $fail   = [];
        $suffix = __('grid.bulk_copy_suffix');
        foreach ($ids as $id) {
            $id     = (string) $id;
            $record = $records[$id] ?? null;
            if ($record === null) {
                $fail[$id] = 'gone';
                continue;
            }
            try {
                $saved = MadBulkCopy::saveCopy($record, $plan, $suffix);
                if ($saved) {
                    $done++;
                } else {
                    $fail[$id] = 'refused';
                }
            } catch (\Throwable $e) {
                $fail[$id] = $e instanceof \Illuminate\Database\UniqueConstraintViolationException
                    ? 'unique'
                    : $this->_bulkReason($e, false);
            }
        }

        return ['done' => $done, 'fail' => $fail, 'along' => []];
    }

    /**
     * A cópia de `$record`, sem gravar: `replicate()` (sai a chave), `reset`
     * de volta ao padrão do Model (`$attributes`) ou, sem ele, fora do
     * INSERT, e `mark` com o sufixo " (cópia)" cabendo na coluna. A mesma
     * regra para o lote (que grava) e para o formulário (que só mostra).
     *
     * @param array{mark:string, markMax:?int, reset:list<string>, with:list<string>} $plan
     */
    protected static function _bulkCopyOf(\Illuminate\Database\Eloquent\Model $record, array $plan, string $suffix): \Illuminate\Database\Eloquent\Model
    {
        return MadBulkCopy::copyOf($record, $plan, $suffix);
    }

    /**
     * preset="duplicate" com `open-form` (fórum #303): em vez de gravar, abre
     * o formulário de cadastro com a cópia preenchida — `mark`/`reset` valem,
     * a chave não vai, e nada grava até o Salvar (Cancelar descarta).
     *
     * Um registro por vez: com mais de um marcado, avisa e não abre nada (o
     * formulário mostra um registro). A permissão já foi conferida em
     * {@see onBulkRun()} — a de Incluir —, e abrir o formulário pede a dele.
     * O registro passa pela consulta da listagem (escopos, unidade/tenant),
     * como no lote; a seleção não muda.
     *
     * @param list<string>|array<int|string, string> $ids
     */
    protected function _bulkCopyToForm(array $cfg, array $ids, string $model): \Mad\Http\MadResponse
    {
        $resp = new \Mad\Http\MadResponse();
        $this->skipFullRender();

        $ids = array_values(array_map('strval', $ids));
        if (count($ids) !== 1) {
            return $resp->toast(mad_t('mad.grid.copy_form_one'), 'warning');
        }

        $form = $this->_bulkCopyFormClass($cfg);
        if ($form === '') {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: duplicar com open-form sem formulário — use form="XForm" ou um <mad-nav navigate="XForm::onEdit({id})"> na linha (' . static::class . ').'
            );

            return $resp->toast(mad_t('mad.grid.copy_form_missing'), 'warning');
        }
        try {
            $nav = \Mad\Security\ActionGuard::decideNav($form, 'show');
            if (($nav['mode'] ?? 'allow') !== 'allow') {
                return $resp->toast((string) ($nav['title'] ?? '') !== '' ? (string) $nav['title'] : __('grid.bulk_unavailable'), 'warning');
            }
        } catch (\Throwable $e) {
            // sem sessão de permissões: liberado, como as ações de linha
        }

        $plan = $this->_bulkPlan($cfg, $model);
        if (is_string($plan)) {
            return $resp->toast($plan, 'warning');
        }

        $record = $this->_bulkRecords($ids)[$ids[0]] ?? null;
        if ($record === null) {
            return $resp->toast(mad_t('mad.grid.copy_form_gone'), 'warning');
        }

        $copy  = static::_bulkCopyOf($record, $plan, __('grid.bulk_copy_suffix'));
        $token = \Mad\Form\MadFormCopy::stash($form, $copy);
        $open  = \Mad\Http\MadResponse::open($form, [\Mad\Form\MadFormCopy::PARAM => $token], 'show');
        $resp->ops = array_merge($resp->ops, $open->ops);

        return $resp;
    }

    /**
     * O formulário que recebe a cópia: o `form=` da ação ou, sem ele, o do
     * Editar da linha (`<mad-nav navigate="XForm::onEdit({id})">`) — o mesmo
     * que a listagem gerada usa. '' quando não há (ou a classe não é tela).
     */
    protected function _bulkCopyFormClass(array $cfg): string
    {
        $class = ltrim((string) ($cfg['form'] ?? ''), '\\');
        if ($class === '') {
            $config = $this->_bladeGridConfig();
            if ($config === []) {
                $cached = session(static::class . '_dg_cfg');
                $config = is_array($cached) ? $cached : [];
            }
            foreach (static::_gridActConfigs($config) as $a) {
                if (!empty($a['isNav']) && ($a['navMethod'] ?? '') === 'onEdit' && (string) ($a['navClass'] ?? '') !== '') {
                    $class = ltrim((string) $a['navClass'], '\\');
                    break;
                }
            }
        }
        if ($class === '' || !class_exists($class) || !is_subclass_of($class, \Mad\Component\MadComponent::class)) {
            return '';
        }

        return $class;
    }

    /**
     * preset="routine": `redo`/`launch`/`reverse` da rotina para CADA marcado,
     * um por um (a rotina roda na transação dela). Um `RoutineStopped` vira o
     * motivo daquele registro, com o texto da própria rotina; o resto segue.
     *
     * @param array<string, \Illuminate\Database\Eloquent\Model> $records
     * @param list<string> $ids
     * @param array{class:class-string<\Mad\Routine\Routine>, mode:string} $plan
     * @return array{done:int, fail:array<string,string>, along:array}
     */
    protected function _bulkRoutineRun(array $records, array $ids, array $plan): array
    {
        $done  = 0;
        $fail  = [];
        $class = $plan['class'];
        foreach ($ids as $id) {
            $id     = (string) $id;
            $record = $records[$id] ?? null;
            if ($record === null) {
                $fail[$id] = 'gone';
                continue;
            }
            try {
                // A chave, não o Model: a rotina relê a origem COM os escopos
                // (unidade, empresa) e a trava para escrita.
                $key = $record->getKey();
                match ($plan['mode']) {
                    'launch'  => $class::launch($key),
                    'reverse' => $class::reverse($key),
                    default   => $class::redo($key),
                };
                $done++;
            } catch (\Mad\Routine\RoutineStopped $e) {
                $msg       = trim($e->getMessage());
                $fail[$id] = $msg !== '' ? self::BULK_MSG . $msg : 'refused';
            } catch (\Throwable $e) {
                $fail[$id] = $this->_bulkReason($e, false);
            }
        }

        return ['done' => $done, 'fail' => $fail, 'along' => []];
    }

    /** Prefixo do motivo que já é o texto para o usuário (mensagem da rotina). */
    private const BULK_MSG = 'msg:';

    /**
     * A classe da rotina do `preset="routine"`, ou null com o motivo em `$why`:
     * a rotina tem de existir no routines.json, ter botão, ter origem e a
     * origem ser o model da listagem (ou uma classe-mãe dele).
     */
    protected function _bulkRoutineClass(array $cfg, string $model, ?string &$why = null): ?string
    {
        $slug  = (string) ($cfg['routine'] ?? '');
        $entry = $slug !== '' ? \Mad\Routine\RoutineRegistry::find($slug) : null;
        if ($entry === null || !$entry->button) {
            $why = 'rotina "' . static::_logSafe($slug) . '" não existe ou não tem botão';

            return null;
        }
        $class = \Mad\Routine\RoutineTriggers::routineClass($entry);
        if ($class === null) {
            $why = 'classe da rotina "' . static::_logSafe($slug) . '" não encontrada';

            return null;
        }
        $source = $class::sourceModel();
        if ($source === null || $source === '') {
            $why = 'rotina "' . static::_logSafe($slug) . '" sem origem';

            return null;
        }
        if ($model === '' || !is_a($model, ltrim($source, '\\'), true)) {
            $why = 'a origem da rotina "' . static::_logSafe($slug) . '" é ' . $source . ', não o model da listagem';

            return null;
        }

        return $class;
    }

    /**
     * Colunas da tabela do model, por nome em minúsculas (informação do
     * `Schema::getColumns()`), ou null sem acesso ao catálogo.
     *
     * @return array<string, array<string, mixed>>|null
     */
    protected function _bulkTableColumns(string $model): ?array
    {
        return MadBulkCopy::tableColumns($model);
    }

    /** A coluna guarda texto (char/varchar/text…)? */
    protected static function _bulkIsTextColumn(array $info): bool
    {
        return MadBulkCopy::isTextColumn($info);
    }

    /** Tamanho máximo da coluna de texto ("varchar(60)" → 60), ou null. */
    protected static function _bulkColumnLength(array $info): ?int
    {
        return MadBulkCopy::columnLength($info);
    }

    /** "Pedido 12" + " (cópia)" cabendo em `$max` caracteres (corta o texto, não o sufixo). */
    protected static function _bulkWithSuffix(string $text, string $suffix, ?int $max): string
    {
        return MadBulkCopy::withSuffix($text, $suffix, $max);
    }

    /**
     * `with="itens"`: o nome é uma relação hasMany declarada no Model do app?
     * Confere ANTES de chamar o método — `with="delete"` (método do Eloquent)
     * ou um método com parâmetro não são relação e nunca são chamados.
     */
    protected static function _bulkHasManyRelation(\Illuminate\Database\Eloquent\Model $m, string $name): bool
    {
        return MadBulkCopy::hasManyRelation($m, $name);
    }

    /** Corpo do método sem tipo de retorno chama `hasMany(`? */
    private static function _bulkBodyHasMany(\ReflectionMethod $rm): bool
    {
        $file = $rm->getFileName();
        $from = (int) $rm->getStartLine();
        $to   = (int) $rm->getEndLine();
        if (!is_string($file) || $from < 1 || $to < $from || !is_readable($file)) {
            return false;
        }
        $lines = @file($file);
        if (!is_array($lines)) {
            return false;
        }

        return (bool) preg_match('/->\s*hasMany\s*\(/i', implode('', array_slice($lines, $from - 1, $to - $from + 1)));
    }

    /**
     * preset="export" (e o "Converter em código" do Studio): exporta SÓ os
     * `$ids` que a listagem alcança — a consulta dela sem os filtros do
     * usuário (os marcados podem ter vindo de outro filtro), mais `whereKey` —
     * pelo MESMO exportador da barra: colunas, formatadores, colunas
     * escondidas pelo usuário, título. Mesma permissão do Exportar da barra.
     * Não mexe na seleção e não recarrega a listagem.
     *
     * @param array<int|string, string> $ids
     * @param string $format xlsx | csv | pdf
     */
    protected function _bulkExport(array $ids, string $format = 'xlsx', array $hiddenColumns = []): \Mad\Http\MadResponse
    {
        $format = strtolower(trim($format));
        if (!in_array($format, MadGridCompiler::BULK_EXPORT_FORMATS, true)) {
            $format = 'xlsx';
        }
        if ($this->_exportBlocked()) {
            return $this->_exportBlockedToast();
        }
        $perm = $this->_bulkKeyDecision('export');
        if ($perm['mode'] !== 'allow') {
            $this->skipFullRender();

            return (new \Mad\Http\MadResponse())->toast($perm['title'] !== '' ? $perm['title'] : __('grid.bulk_unavailable'), 'warning');
        }

        $records = $this->_bulkRecords(MadGridSelection::normalize($ids));
        if ($records === []) {
            $this->skipFullRender();

            return (new \Mad\Http\MadResponse())->toast(__('grid.bulk_export_none'), 'warning');
        }
        $hidden = array_values(array_filter($hiddenColumns, 'is_string'));

        $this->_bulkOnlyIds = array_map('strval', array_keys($records));
        // `{FILTERS}` do PDF: o recorte é a seleção, não o filtro da barra.
        $meta = $this->exportMeta;
        $this->exportMeta['filters'] = trans_choice('grid.bulk_export_filters', count($records), ['count' => static::_bulkNumber(count($records))]);
        try {
            return $this->_withoutUserFilters(fn () => match ($format) {
                'csv'   => $this->onExportCSV($hidden),
                'pdf'   => $this->onExportPDF($hidden),
                default => $this->onExportXLSX($hidden),
            });
        } finally {
            $this->_bulkOnlyIds = null;
            $this->exportMeta   = $meta;
            // A listagem na tela não muda: só o diálogo do arquivo volta.
            $this->skipFullRender();
        }
    }

    /** Recorta a consulta às chaves da exportação dos marcados. */
    private function _applyBulkOnly($q, bool $fromSource): void
    {
        $ids = $this->_bulkOnlyIds ?? [];
        if ($fromSource) {
            $model = $this->_recordModel();
            $pk    = $model !== '' && class_exists($model) ? (new $model())->getKeyName() : 'id';
            $q->whereIn('mad_src.' . $pk, $ids);
        } elseif (method_exists($q, 'whereKey')) {
            $q->whereKey($ids);
        } else {
            $q->whereIn('id', $ids);
        }
    }

    /**
     * Itens de um `query()` próprio que estão entre as chaves da exportação
     * dos marcados (Model pela chave; linha de array/objeto pela coluna `id`).
     */
    private function _onlyBulkItems(array $items): array
    {
        $keep = array_flip($this->_bulkOnlyIds ?? []);
        $out  = [];
        foreach ($items as $k => $item) {
            $key = $item instanceof \Illuminate\Database\Eloquent\Model
                ? $item->getKey()
                : (is_array($item) ? ($item['id'] ?? null) : (is_object($item) ? ($item->id ?? null) : null));
            if (is_scalar($key) && isset($keep[(string) $key])) {
                $out[$k] = $item;
            }
        }

        return array_values($out);
    }

    /**
     * Exportação dos marcados em andamento: as chaves que a consulta da
     * listagem pode devolver (ver _buildQuery e loadData). null = sem recorte.
     *
     * @var list<string>|null
     */
    private ?array $_bulkOnlyIds = null;

    /**
     * Permissão de uma CHAVE do perfil (`export`, `insert`) para as ações em
     * lote que não têm método de linha equivalente — a mesma pergunta do menu
     * Exportar / do botão Novo, feita a cada dono da permissão.
     *
     * @return array{mode: 'allow'|'hide'|'disable', title: string}
     */
    protected function _bulkKeyDecision(string $key): array
    {
        try {
            foreach (\Mad\Security\PermissionGate::actionOwners($this) as $class) {
                $d = \Mad\Security\ActionGuard::decide($class, $key);
                if ($d['mode'] !== 'allow') {
                    return ['mode' => $d['mode'] === 'hide' ? 'hide' : 'disable', 'title' => (string) $d['title']];
                }
            }
        } catch (\Throwable $e) {
            // sem sessão de permissões: liberado, como as ações de linha
        }

        return ['mode' => 'allow', 'title' => ''];
    }

    // ── Lote em partes (progresso) ─────────────────────────────────────

    /**
     * Acima disto o lote roda em partes deste tamanho: cada parte é uma
     * requisição, com a janela de progresso ("Excluindo 300 de 1.240…") e o
     * botão Parar. Uma requisição só com milhares de exclusões estourava o
     * tempo limite e não dizia nada até o fim.
     */
    protected int $bulkBatchSize = 100;

    private const BULK_JOB_SESSION = 'mad_grid_bulk_job';

    /**
     * Abre o lote em partes: os ids são CONGELADOS aqui (a seleção encolhe
     * conforme dá certo, o trabalho não muda), e a resposta só abre a janela
     * de progresso — o navegador pede cada parte em onBulkStep().
     */
    protected function _bulkJobStart(int $index, array $cfg, array $ids, ?string $value, bool $confirmed): \Mad\Http\MadResponse
    {
        $job = [
            'id'        => bin2hex(random_bytes(8)),
            'index'     => $index,
            'ids'       => array_values(array_map('strval', $ids)),
            'pos'       => 0,
            'done'      => 0,
            'fail'      => [],
            'along'     => [],
            'value'     => $value,
            'confirmed' => $confirmed,
        ];
        $job = $this->_selRuleIntoJob($job);
        $this->_bulkJobPut($job);
        $this->skipFullRender();

        return $this->_bulkJobEvent($job, $cfg, [], false);
    }

    /**
     * Uma parte do lote grande (o navegador chama em sequência, a partir da
     * janela de progresso). `$stop` = 1: quem usa clicou Parar — nada mais é
     * processado; o resumo soma o que já foi feito e o resto continua marcado.
     * A config, a permissão e o plano são conferidos de novo a cada parte.
     */
    public function onBulkStep(string $job = '', int|string $stop = 0): \Mad\Http\MadResponse
    {
        $this->skipFullRender();
        $state = $this->_bulkJobGet();
        $cfg   = is_array($state) ? ($this->bulkActions[(int) ($state['index'] ?? -1)] ?? null) : null;
        if ($state === null || $job === '' || !hash_equals((string) ($state['id'] ?? ''), $job)
            || !is_array($cfg) || !in_array((string) ($cfg['preset'] ?? ''), ['delete', 'set', 'duplicate', 'routine'], true)) {
            return $this->_bulkJobEvent(['id' => $job, 'pos' => 0, 'ids' => []], [], [], true)
                ->toast(__('grid.bulk_unavailable'), 'warning');
        }

        $perm  = $this->_bulkDecision($cfg);
        $model = $this->_recordModel();
        $plan  = $perm['mode'] === 'allow' && $model !== '' && is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class)
            ? $this->_bulkPlan($cfg, $model)
            : ($perm['title'] !== '' ? $perm['title'] : __('grid.bulk_unavailable'));
        if (is_string($plan)) {
            return $this->_bulkJobFinish($state, $cfg, true, [])->toast($plan, 'warning');
        }
        if ((string) $stop === '1') {
            return $this->_bulkJobFinish($state, $cfg, true, []);
        }

        $chunk = array_slice($state['ids'], (int) $state['pos'], max(1, $this->bulkBatchSize));
        $out   = $this->_bulkProcess($cfg, $plan, $chunk, $state['value'] ?? null, !empty($state['confirmed']));

        $state['pos']   = (int) $state['pos'] + count($chunk);
        $state['done']  = (int) $state['done'] + (int) $out['done'];
        $state['fail']  = $state['fail'] + $out['fail'];
        $state['along'] = $state['along'] + $out['along'];
        $state          = $this->_selRuleIntoJob($state);

        // Quem deu certo sai da seleção já (o navegador também tira, pelo evento).
        $ok  = array_values(array_filter($chunk, fn ($id) => !isset($out['fail'][$id]) && !isset($out['along'][$id])));
        $sel = $this->selectedIds();
        foreach ($ok as $id) {
            unset($sel[$id]);
        }

        if ($state['pos'] >= count($state['ids'])) {
            $this->setSelectedIds($sel);

            return $this->_bulkJobFinish($state, $cfg, false, $ok);
        }
        // Parte do meio: só a sessão. Mexer na prop `selection` redesenharia a
        // grade e, com ela, a janela de progresso — o "Parar" clicado durante
        // esta parte se perderia. A lista na tela o navegador tira pelo evento.
        MadGridSelection::put($this->_selectionKey(), $sel);
        $this->_bulkJobPut($state);

        return $this->_bulkJobEvent($state, $cfg, $ok, false);
    }

    /** Fim do lote em partes (acabou ou parou): resumo somado, recarga, janela fechada. */
    protected function _bulkJobFinish(array $state, array $cfg, bool $stopped, array $ok): \Mad\Http\MadResponse
    {
        $this->_bulkJobPut(null);
        $total = count($state['ids']);
        $left  = max(0, $total - (int) $state['pos']);
        $resp  = $this->_bulkConclude(
            (int) $state['index'],
            $cfg,
            $state['ids'],
            ['done' => (int) $state['done'], 'fail' => (array) $state['fail'], 'along' => (array) $state['along']],
            false,
            !$stopped
        );
        if (($state['ruled'] ?? 0) > 0) {
            $this->_selRuleToast($resp, (int) $state['ruled']);
        }
        if ($stopped && $left > 0) {
            $resp->toast(trans_choice('grid.bulk_stopped', $left, ['count' => $left]), 'info');
        }

        return $resp->merge($this->_bulkJobEvent($state, $cfg, $ok, true));
    }

    /**
     * Op que leva o andamento à janela de progresso da grade que pediu (o
     * escopo da resposta): `ok` = ids que deram certo nesta parte (o
     * navegador os desmarca), `end` = fecha a janela.
     */
    protected function _bulkJobEvent(array $state, array $cfg, array $ok, bool $end): \Mad\Http\MadResponse
    {
        $total  = count((array) ($state['ids'] ?? []));
        $pos    = min($total, (int) ($state['pos'] ?? 0));
        $preset = (string) ($cfg['preset'] ?? '');
        $detail = [
            'job'   => (string) ($state['id'] ?? ''),
            'pos'   => $pos,
            'total' => $total,
            'ok'    => array_values(array_map('strval', $ok)),
            'end'   => $end,
            'title' => $cfg !== [] ? $this->_bulkLabel($cfg) : '',
            'text'  => $preset !== '' ? __('grid.bulk_progress_' . $preset, ['done' => static::_bulkNumber($pos), 'total' => static::_bulkNumber($total)]) : '',
        ];
        $json = json_encode($detail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return (new \Mad\Http\MadResponse())->script(
            'window.madGridBulk&&madGridBulk(typeof Mad!=="undefined"?Mad._opScope:null,' . $json . ')'
        );
    }

    /** @return array<string, mixed>|null o lote em partes desta grade */
    protected function _bulkJobGet(): ?array
    {
        try {
            $all = session(self::BULK_JOB_SESSION);
        } catch (\Throwable $e) {
            return null;
        }
        $job = is_array($all) ? ($all[$this->_selectionKey()] ?? null) : null;

        return is_array($job) && is_array($job['ids'] ?? null) ? $job : null;
    }

    protected function _bulkJobPut(?array $job): void
    {
        try {
            $all = session(self::BULK_JOB_SESSION);
            $all = is_array($all) ? $all : [];
            if ($job === null) {
                unset($all[$this->_selectionKey()]);
            } else {
                $all[$this->_selectionKey()] = $job;
            }
            session([self::BULK_JOB_SESSION => $all]);
        } catch (\Throwable $e) {
            // sem sessão (CLI): o lote em partes não continua
        }
    }

    /** 1240 → "1.240" (em inglês "1,240"). */
    protected static function _bulkNumber(int $n): string
    {
        $locale = function_exists('app') ? (string) app()->getLocale() : '';

        return number_format($n, 0, '', str_starts_with($locale, 'en') ? ',' : '.');
    }

    // ── Marcar todas as linhas do filtro ─────────────────────────────────

    private const BULK_ALL_SESSION = 'mad_grid_select_all';

    /**
     * "Marcar as N que batem com o filtro": a seleção passa a ser as linhas da
     * consulta da listagem COM os filtros do usuário, na ordem dela — até o
     * teto da seleção (MadGridSelection::MAX), e o aviso diz quando cortou.
     */
    public function onBulkSelectAll(): \Mad\Http\MadResponse
    {
        $resp = new \Mad\Http\MadResponse();
        if (!$this->_canSelectAll()) {
            $this->skipFullRender();

            return $resp->toast(__('grid.bulk_unavailable'), 'warning');
        }
        if ($this->_selRuleOn()) {
            return $this->_selRuleSelectAll();
        }
        $ids    = $this->_filteredIds(MadGridSelection::MAX + 1);
        $capped = count($ids) > MadGridSelection::MAX;
        $ids    = array_slice($ids, 0, MadGridSelection::MAX);
        $this->setSelectedIds($ids);
        $this->_selectAllPut([
            'sig'    => $this->_userFilterSignature(),
            'hash'   => static::_idsHash($ids),
            'n'      => count($ids),
            'capped' => $capped,
        ]);

        $this->loadData();
        $this->forceFullRender();
        if ($capped) {
            $resp->toast(__('grid.select_all_capped_toast', ['count' => static::_bulkNumber(MadGridSelection::MAX)]), 'warning');
        }

        return $resp;
    }

    /**
     * Dá para montar a seleção pela consulta? Precisa do Model e da consulta
     * do próprio framework (tela com `query()` próprio monta a dela por conta),
     * paginação, e a listagem já liberada (filtro obrigatório preenchido).
     */
    protected function _canSelectAll(): bool
    {
        $model = $this->_recordModel();
        if ($model === '' || !is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class) || $this->perPage <= 0) {
            return false;
        }
        if ((new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() !== self::class) {
            return false;
        }
        if ($this->_isDeferred() || ($this->_filterGateOn() && !$this->_hasUserFilter())) {
            return false;
        }

        return true;
    }

    /**
     * Chaves das linhas da listagem com os filtros do usuário, na ordem da
     * tela, até `$limit`.
     *
     * @return list<string>
     */
    protected function _filteredIds(int $limit): array
    {
        $model = $this->_recordModel();
        $pk    = (new $model())->getKeyName();
        $q     = $this->_buildQuery();
        if ($this->searchQuery) {
            ($this->searchQuery)($q);
        }
        if ($q instanceof \Illuminate\Database\Eloquent\Builder) {
            $col = $q->getModel()->getQualifiedKeyName();
        } elseif ($this->_usesSource()) {
            $col = 'mad_src.' . $pk;
        } else {
            return [];
        }
        $out = [];
        foreach ($q->limit($limit)->pluck($col) as $id) {
            if (is_scalar($id) && (string) $id !== '') {
                $out[(string) $id] = (string) $id;
            }
        }

        return array_values($out);
    }

    /**
     * Retrato dos filtros do usuário (período, busca, filtros de coluna e
     * avançado, campos do bloco de filtros): a seleção "todas do filtro" só
     * continua valendo enquanto ele não muda.
     */
    protected function _userFilterSignature(): string
    {
        return md5((string) json_encode($this->_userFilterValues(), JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /** Filtros do usuário que o próprio grid guarda: período, busca, filtros de coluna e filtro avançado. */
    private const USER_FILTER_BASE = ['mes', 'ano', 'dtIni', 'dtFim', 'preset', 'search', 'filters', 'filterOps', 'colFilters', 'customFilterState'];

    /** Props que guardam filtro do USUÁRIO: as do grid e as props de filtro da tela. */
    private function _userFilterProps(): array
    {
        return array_values(array_unique(array_merge(self::USER_FILTER_BASE, $this->discoverFilterProps())));
    }

    /** Prop de filtro da tela que o navegador não muda (contexto travado): fica fora do retrato e da troca. */
    private function _lockedFilterProp(string $name): bool
    {
        return !in_array($name, self::USER_FILTER_BASE, true) && !$this->_isModelAssignable($name);
    }

    /**
     * Valores dos filtros do usuário agora — as props de {@see _userFilterProps()}
     * e, em `__form`, os campos do bloco de filtros.
     *
     * @return array<string, mixed>
     */
    protected function _userFilterValues(): array
    {
        $vals = [];
        foreach ($this->_userFilterProps() as $name) {
            $vals[$name] = $this->_filterValue($name);
        }
        if (isset($this->form) && $this->form instanceof \Mad\Form\MadForm) {
            $vals['__form'] = $this->form->fields;
        }

        return $vals;
    }

    /** @param list<string> $ids */
    protected static function _idsHash(array $ids): string
    {
        $ids = array_map('strval', $ids);
        sort($ids, SORT_STRING);

        return md5(implode(',', $ids));
    }

    /** @return array{sig:string, hash:string, n:int, capped:bool}|null */
    protected function _selectAllGet(): ?array
    {
        try {
            $all = session(self::BULK_ALL_SESSION);
        } catch (\Throwable $e) {
            return null;
        }
        $rec = is_array($all) ? ($all[$this->_selectionKey()] ?? null) : null;

        return is_array($rec) && isset($rec['sig'], $rec['hash'], $rec['n']) ? $rec : null;
    }

    protected function _selectAllPut(?array $rec): void
    {
        try {
            $all = session(self::BULK_ALL_SESSION);
            $all = is_array($all) ? $all : [];
            if ($rec === null) {
                unset($all[$this->_selectionKey()]);
            } else {
                $all[$this->_selectionKey()] = $rec;
            }
            session([self::BULK_ALL_SESSION => $all]);
        } catch (\Throwable $e) {
            // sem sessão (CLI)
        }
    }

    /**
     * Estado de "todas do filtro" para a barra: a seleção atual é EXATAMENTE a
     * que o "Marcar as N" montou, com o mesmo filtro?
     *
     * @return array{all:bool, capped:bool, n:int}
     */
    protected function _selectAllState(): array
    {
        $rec = $this->_selectAllGet();
        if ($rec === null || (int) $rec['n'] !== count($this->selection)) {
            return ['all' => false, 'capped' => false, 'n' => 0];
        }
        if ($rec['hash'] !== static::_idsHash($this->selection) || $rec['sig'] !== $this->_userFilterSignature()) {
            return ['all' => false, 'capped' => false, 'n' => 0];
        }

        return ['all' => true, 'capped' => !empty($rec['capped']), 'n' => (int) $rec['n']];
    }

    /**
     * Motivo de um registro que falhou: em uso (chave estrangeira do banco ou
     * a guarda "em uso" do Model gerado), recusado (regra do próprio Model,
     * com mensagem para quem usa) ou erro (técnico — vai para o log, não para
     * a tela).
     */
    protected function _bulkReason(\Throwable $e, bool $deleting): string
    {
        if ($deleting && \Mad\Ui\MadRecordInUse::matches($e)) {
            return 'in_use';
        }
        if (!\Mad\Ui\MadUserError::isTechnical($e)) {
            return 'refused';
        }
        \Mad\Ui\MadUserError::report($e, static::class . '::onBulkRun');

        return 'error';
    }

    /**
     * Fim do lote: só os que falharam continuam marcados, a listagem recarrega
     * (na mesma página, ou na última que sobrou) e os avisos dizem o resultado.
     *
     * @param array<string, string|array> $fail id => motivo (ou a lista do "vai junto")
     * @param bool $updateSelection false = a seleção já foi acertada (lote em partes)
     */
    protected function _bulkFinish(array $ids, int $done, array $fail, string $verb, bool $updateSelection = true): \Mad\Http\MadResponse
    {
        if ($updateSelection) {
            $keep = [];
            foreach ($ids as $id) {
                if (isset($fail[(string) $id])) {
                    $keep[] = (string) $id;
                }
            }
            $this->setSelectedIds($keep);
        }

        $this->loadData();
        if ($this->perPage > 0 && $this->page > 1) {
            $last = max(1, (int) ceil($this->_total / $this->perPage));
            if ($this->page > $last) {
                $this->page = $last;
                $this->loadData();
            }
        }
        $this->forceFullRender();

        $resp = new \Mad\Http\MadResponse();
        if ($done > 0) {
            $resp->toast(trans_choice('grid.bulk_' . $verb, $done, ['count' => $done]), 'success');
        }
        $failed = array_filter($fail, 'is_string');
        if ($failed !== []) {
            $byReason = [];
            foreach ($failed as $id => $reason) {
                $byReason[$reason][] = (string) $id;
            }
            $budget = self::BULK_SHOW_IDS;
            $parts  = [];
            foreach ($byReason as $reason => $rids) {
                $show   = array_slice($rids, 0, max(0, $budget));
                $budget -= count($show);
                $codes  = implode(', ', $show);
                $rest   = count($rids) - count($show);
                if ($rest > 0) {
                    $codes .= ($codes !== '' ? ' ' : '') . __('grid.bulk_more', ['count' => $rest]);
                }
                // Motivo `msg:` já é o texto para o usuário (mensagem da rotina).
                $text    = str_starts_with((string) $reason, self::BULK_MSG)
                    ? substr((string) $reason, strlen(self::BULK_MSG))
                    : __('grid.bulk_reason_' . $reason);
                $parts[] = $text . ' (' . $codes . ')';
            }
            $n = count($failed);
            $resp->toast(
                trans_choice('grid.bulk_not_' . $verb, $n, ['count' => $n, 'reasons' => implode('; ', $parts)]),
                'warning'
            );
        }

        return $resp;
    }

    /** A coluna existe na tabela do model (e não é a chave)? */
    protected function _bulkColumnExists(string $model, string $column): bool
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
            return false;
        }
        try {
            $m = new $model();
            if ($column === $m->getKeyName()) {
                return false;
            }

            return \Illuminate\Support\Facades\Schema::connection($m->getConnectionName())->hasColumn($m->getTable(), $column);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Rótulo do botão: o escrito no Blade, ou o padrão do preset, traduzido. */
    protected function _bulkLabel(array $b): string
    {
        $label = (string) ($b['label'] ?? '');
        if ($label !== '') {
            return $label;
        }
        return match ((string) ($b['preset'] ?? '')) {
            'delete'    => __('grid.bulk_delete'),
            'export'    => ($b['format'] ?? '') === 'pdf' ? __('grid.bulk_export_pdf') : __('grid.bulk_export'),
            'duplicate' => __('grid.bulk_duplicate'),
            'routine'   => static::_bulkRoutineName((string) ($b['routine'] ?? '')),
            default     => __('grid.bulk_set', ['field' => $this->_bulkColumnLabel((string) ($b['field'] ?? ''))]),
        };
    }

    /**
     * Nome da rotina para o botão: o `name` do routines.json; sem ele, o slug
     * legível ("recalcular-pedido" → "Recalcular pedido").
     */
    protected static function _bulkRoutineName(string $slug): string
    {
        $entry = $slug !== '' ? \Mad\Routine\RoutineRegistry::find($slug) : null;
        if ($entry !== null && $entry->name !== '') {
            return $entry->name;
        }
        $human = trim(str_replace('-', ' ', $slug));

        return $human !== '' ? mb_strtoupper(mb_substr($human, 0, 1)) . mb_substr($human, 1) : __('grid.bulk_routine');
    }

    /** Confirmação antes do clique: o delete sempre confirma (vazio = a padrão). */
    protected function _bulkConfirm(array $b): string
    {
        $confirm = (string) ($b['confirm'] ?? '');
        if (($b['preset'] ?? '') === 'delete') {
            $confirm = $confirm === '' ? (string) __('grid.bulk_delete_confirm') : $confirm;
            // Model que declara colunas de arquivo (fórum #274): os arquivos vão junto.
            return \Mad\Database\MadRecordFiles::classHasColumns($this->_recordModel())
                ? \Mad\Database\MadRecordFiles::withFilesNote($confirm, true)
                : $confirm;
        }
        // Desfazer a rotina apaga o que ela gerou: confirma por padrão.
        if ($confirm === '' && ($b['preset'] ?? '') === 'routine' && ($b['mode'] ?? '') === 'reverse') {
            return __('grid.bulk_routine_reverse_confirm', ['routine' => static::_bulkRoutineName((string) ($b['routine'] ?? ''))]);
        }

        return $confirm;
    }

    /** Rótulo da coluna como a listagem a mostra; sem coluna, o nome legível. */
    protected function _bulkColumnLabel(string $field): string
    {
        $cols = $this->_effectiveColumns();
        if ($cols === []) {
            $cols = $this->_actionColumns();
        }
        foreach ($cols as $col) {
            if ($col instanceof GridColumn && static::_unbrace((string) $col->field) === $field) {
                $label = trim(strip_tags((string) $col->label));
                if ($label !== '') {
                    return $label;
                }
            }
        }
        $human = (string) preg_replace('/_id$/', '', $field);

        return ucfirst(str_replace('_', ' ', $human !== '' ? $human : $field));
    }

    /**
     * O campo do diálogo do `ask`: tipo, opções e se aceita vazio. Sem `type`
     * no Blade, deduzido — opções escritas, model escrito, relação belongsTo
     * da coluna (combo do model relacionado, com os escopos dele), cast do
     * Model e, por fim, o tipo da coluna no banco.
     *
     * @return array{kind:string, type:string, label:string, nullable:bool, options:array<string,string>, true:string, false:string, source:?array}
     */
    protected function _bulkAskField(array $cfg, string $model): array
    {
        $ask    = (array) ($cfg['ask'] ?? []);
        $column = (string) ($cfg['field'] ?? '');
        $kind   = (string) ($ask['kind'] ?? '');
        $label  = $this->_bulkColumnLabel($column);
        $source = null;   // fonte do combo: ['model' => cls|'' , 'table' => '', 'key' => '', 'display' => '', ...]

        $m       = new $model();
        $schema  = null;
        $colInfo = null;
        try {
            $schema = \Illuminate\Support\Facades\Schema::connection($m->getConnectionName());
            foreach ($schema->getColumns($m->getTable()) as $c) {
                if (($c['name'] ?? '') === $column) {
                    $colInfo = $c;
                    break;
                }
            }
        } catch (\Throwable $e) {
            $schema = null;
        }
        $nullable = $colInfo === null ? true : (bool) ($colInfo['nullable'] ?? true);

        if ($kind === '' && !empty($ask['opts'])) {
            $kind = 'select';
        }
        if ($kind === '' && ($ask['model'] ?? '') !== '') {
            $kind = 'dbcombo';
        }
        if (($kind === '' || $kind === 'dbcombo') && ($ask['model'] ?? '') === '') {
            $rel = static::_bulkBelongsTo($m, $column);
            if ($rel !== null) {
                // A relação diz QUAL tabela; o que o Blade escreveu no ask
                // (display, :filters, ordem) continua valendo sobre ela.
                $kind   = 'dbcombo';
                $source = $rel + [
                    'orderBy' => (string) ($ask['orderBy'] ?? ''),
                    'order'   => (string) ($ask['order'] ?? 'asc'),
                    'filters' => (array) ($ask['filters'] ?? []),
                ];
                if (($ask['display'] ?? '') !== '') {
                    $source['display'] = (string) $ask['display'];
                }
            }
        }
        if ($kind === '') {
            $cast = strtolower((string) ($m->getCasts()[$column] ?? ''));
            $kind = match (true) {
                in_array($cast, ['bool', 'boolean'], true)                                  => 'bool',
                in_array($cast, ['date', 'immutable_date'], true)                           => 'date',
                in_array($cast, ['datetime', 'immutable_datetime', 'timestamp'], true)      => 'datetime',
                in_array($cast, ['int', 'integer', 'float', 'double', 'real'], true),
                str_starts_with($cast, 'decimal')                                           => 'number',
                default                                                                     => '',
            };
        }
        $opts = (array) ($ask['opts'] ?? []);
        if ($kind === '' && $colInfo !== null) {
            $type  = strtolower((string) ($colInfo['type'] ?? ''));
            $tname = strtolower((string) ($colInfo['type_name'] ?? ''));
            if (preg_match("/^enum\\((.*)\\)$/", $type, $em)) {
                preg_match_all("/'((?:[^'\\\\]|\\\\.|'')*)'/", $em[1], $vals);
                foreach ($vals[1] as $v) {
                    $v = str_replace("''", "'", $v);
                    $opts[$v] = $v;
                }
                $kind = 'select';
            } elseif (in_array($tname, ['bool', 'boolean'], true) || $type === 'tinyint(1)') {
                $kind = 'bool';
            } elseif ($tname === 'date') {
                $kind = 'date';
            } elseif (str_starts_with($tname, 'datetime') || str_starts_with($tname, 'timestamp')) {
                $kind = 'datetime';
            } elseif (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint|int2|int4|int8|decimal|numeric|float|float4|float8|double|real|money)/', $tname)) {
                $kind = 'number';
            }
        }
        // Chave estrangeira sem relação no Model: combo da tabela referenciada.
        if (($kind === '' || $kind === 'number') && $source === null && $schema !== null) {
            try {
                foreach ($schema->getForeignKeys($m->getTable()) as $fk) {
                    if (($fk['columns'] ?? []) === [$column] && !empty($fk['foreign_table'])) {
                        $kind   = 'dbcombo';
                        $source = [
                            'model'      => '',
                            'connection' => $m->getConnectionName(),
                            'table'      => (string) $fk['foreign_table'],
                            'key'        => (string) (($fk['foreign_columns'] ?? ['id'])[0] ?? 'id'),
                            'display'    => '',
                        ];
                        break;
                    }
                }
            } catch (\Throwable $e) {
                // banco sem catálogo de FKs: fica o tipo da coluna
            }
        }
        if ($kind === 'dbcombo' && $source === null) {
            $source = [
                'model'      => (string) ($ask['model'] ?? ''),
                'connection' => (string) ($ask['database'] ?? ''),
                'table'      => '',
                'key'        => (string) ($ask['keyField'] ?? 'id'),
                'display'    => (string) ($ask['display'] ?? ''),
                'orderBy'    => (string) ($ask['orderBy'] ?? ''),
                'order'      => (string) ($ask['order'] ?? 'asc'),
                'filters'    => (array) ($ask['filters'] ?? []),
            ];
        }
        if ($kind === 'dbcombo' && ($source['model'] ?? '') === '' && ($source['table'] ?? '') === '') {
            $kind = 'text';   // combo sem fonte: vira texto, e o banco confere
        }
        $kind = $kind === '' ? 'text' : $kind;

        $true  = (string) ($ask['true'] ?? '1');
        $false = (string) ($ask['false'] ?? '0');
        $options = match ($kind) {
            'select'  => array_map('strval', $opts),
            'bool'    => [$true => mad_t('mad.gridcf.yes'), $false => mad_t('mad.gridcf.no')],
            'dbcombo' => $this->_bulkComboOptions($source),
            default   => [],
        };
        $type = match ($kind) {
            'number'   => 'number',
            'date'     => 'date',
            'datetime' => 'datetime',
            'select', 'bool', 'dbcombo' => 'select',
            default    => 'text',
        };

        return [
            'kind' => $kind, 'type' => $type, 'label' => $label, 'nullable' => $nullable,
            'options' => $options, 'true' => $true, 'false' => $false, 'source' => $source,
        ];
    }

    /** Relação belongsTo do Model cuja chave é `$column` → fonte do combo. */
    protected static function _bulkBelongsTo(\Illuminate\Database\Eloquent\Model $m, string $column): ?array
    {
        foreach ((new \ReflectionClass($m))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $method->getReturnType();
            if ($method->isStatic() || $method->getNumberOfParameters() > 0
                || !$type instanceof \ReflectionNamedType
                || !is_a($type->getName(), \Illuminate\Database\Eloquent\Relations\BelongsTo::class, true)) {
                continue;
            }
            try {
                $rel = $method->invoke($m);
            } catch (\Throwable $e) {
                continue;
            }
            if ($rel instanceof \Illuminate\Database\Eloquent\Relations\BelongsTo && $rel->getForeignKeyName() === $column) {
                return [
                    'model'      => get_class($rel->getRelated()),
                    'connection' => '',
                    'table'      => '',
                    'key'        => $rel->getOwnerKeyName(),
                    'display'    => '',
                ];
            }
        }

        return null;
    }

    /** Consulta da fonte do combo (com os escopos do model, quando há model). */
    protected function _bulkComboQuery(array $source): ?object
    {
        if (($source['model'] ?? '') !== '') {
            $cls = class_exists($source['model'])
                ? $source['model']
                : \Mad\Form\ModelOptionsLoader::resolveModelClass($source['model']);
            $q = ($source['connection'] ?? '') !== '' ? $cls::on($source['connection']) : $cls::query();
        } elseif (($source['table'] ?? '') !== '') {
            $q = \Illuminate\Support\Facades\DB::connection(($source['connection'] ?? '') !== '' ? $source['connection'] : null)->table($source['table']);
        } else {
            return null;
        }
        if (!empty($source['filters'])) {
            \Mad\Database\QuerySource::applyArrayFilters($q, (array) $source['filters']);
        }

        return $q;
    }

    /** Coluna que descreve o registro da fonte: a declarada ou a primeira conhecida. */
    protected function _bulkComboDisplay(array $source): string
    {
        if (($source['display'] ?? '') !== '') {
            return (string) $source['display'];
        }
        try {
            if (($source['model'] ?? '') !== '') {
                $cls = class_exists($source['model']) ? $source['model'] : \Mad\Form\ModelOptionsLoader::resolveModelClass($source['model']);
                $m   = new $cls();
                $cols = \Illuminate\Support\Facades\Schema::connection(($source['connection'] ?? '') !== '' ? $source['connection'] : $m->getConnectionName())->getColumnListing($m->getTable());
            } else {
                $cols = \Illuminate\Support\Facades\Schema::connection(($source['connection'] ?? '') !== '' ? $source['connection'] : null)->getColumnListing((string) $source['table']);
            }
        } catch (\Throwable $e) {
            $cols = [];
        }
        foreach (self::BULK_DISPLAY_GUESS as $c) {
            if (in_array($c, $cols, true)) {
                return $c;
            }
        }

        return (string) ($source['key'] ?? 'id');
    }

    /** @return array<string, string> chave => rótulo (até BULK_ASK_MAX_OPTIONS) */
    protected function _bulkComboOptions(?array $source): array
    {
        if ($source === null) {
            return [];
        }
        try {
            $q = $this->_bulkComboQuery($source);
            if ($q === null) {
                return [];
            }
            $key     = (string) ($source['key'] ?? 'id') ?: 'id';
            $display = $this->_bulkComboDisplay($source);
            $orderBy = (string) ($source['orderBy'] ?? '') ?: $display;
            $q->limit(self::BULK_ASK_MAX_OPTIONS);
            if ($q instanceof \Illuminate\Database\Eloquent\Builder) {
                return array_map('strval', \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                    $q, $key, $display, $orderBy, ($source['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc'
                ) ?: []);
            }
            $out = [];
            foreach ($q->orderBy($orderBy, ($source['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc')->get([$key, $display]) as $row) {
                $row = (array) $row;
                $out[(string) $row[$key]] = (string) ($row[$display] ?? $row[$key]);
            }

            return $out;
        } catch (\Throwable $e) {
            @error_log('[MadDataGrid] opções do diálogo da ação em lote: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * O valor digitado no diálogo, conferido como entrada do usuário: tipo,
     * opção existente, registro existente na fonte do combo. Vazio = nulo,
     * só onde a coluna aceita nulo.
     */
    protected function _bulkAskValue(array $field, mixed $raw, ?string &$error): ?string
    {
        $error = null;
        $label = $field['label'];
        if (!is_scalar($raw)) {
            $error = __('grid.bulk_invalid_value', ['field' => $label]);
            return null;
        }
        $v = trim((string) $raw);
        if ($v === '') {
            if (!$field['nullable']) {
                $error = __('grid.bulk_required_value', ['field' => $label]);
            }
            return null;
        }
        $ok = match ($field['kind']) {
            'number'   => is_numeric($v),
            'date'     => ($d = \DateTime::createFromFormat('!Y-m-d', $v)) !== false && $d->format('Y-m-d') === $v,
            'datetime' => (bool) preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $v)
                          && strtotime(str_replace('T', ' ', $v)) !== false,
            'select', 'bool' => array_key_exists($v, $field['options']),
            'dbcombo'  => $this->_bulkComboHas((array) $field['source'], $v),
            default    => true,
        };
        if (!$ok) {
            $error = __('grid.bulk_invalid_value', ['field' => $label]);
            return null;
        }

        return $field['kind'] === 'datetime' ? str_replace('T', ' ', $v) : $v;
    }

    /** A chave existe na fonte do combo (mesma consulta e escopos das opções)? */
    protected function _bulkComboHas(array $source, string $value): bool
    {
        try {
            $q = $this->_bulkComboQuery($source);

            return $q !== null && $q->where((string) ($source['key'] ?? 'id') ?: 'id', $value)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Diálogo de UM campo do `ask` (o MadDialog do framework, nada de
     * window.prompt). O valor volta como PARÂMETRO do onBulkRun — não pelo
     * mad_model, que o levaria ao formulário de filtros da listagem.
     */
    protected function _bulkAskDialog(int $index, array $cfg, array $field): \Mad\Http\MadResponse
    {
        $this->skipFullRender();
        $def = ['name' => self::BULK_ASK_FIELD, 'label' => $field['label'], 'type' => $field['type']];
        if ($field['type'] === 'select') {
            $def['options'] = [];
            foreach ($field['options'] as $k => $v) {
                $def['options'][] = ['value' => (string) $k, 'label' => (string) $v];
            }
        }
        if (!empty($cfg['hasValue']) && ($cfg['value'] ?? null) !== null && $cfg['value'] !== '') {
            $def['value'] = (string) $cfg['value'];
        }
        if (!$field['nullable']) {
            $def['required']     = true;
            $def['required_msg'] = __('grid.bulk_required_value', ['field' => $field['label']]);
        }
        $n    = count($this->selectedIds());
        $opts = json_encode([
            'type'    => 'info',
            'title'   => $this->_bulkLabel($cfg),
            'message' => e($n === 1 ? __('grid.selected_one') : str_replace(':count', (string) $n, __('grid.selected_many'))),
            'icon'    => (string) ($cfg['icon'] ?? '') !== '' ? (string) $cfg['icon'] : 'pencil',
            'fields'  => [$def],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $id   = json_encode($this->_getId());
        $btns = '[{label:' . json_encode(__('grid.bulk_apply'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
              . ',type:"primary",submit:true,callback:(v)=>MadWire.call(' . $id . ',"onBulkRun",[' . $index
              . ',String((v||{}).' . self::BULK_ASK_FIELD . '==null?"":v.' . self::BULK_ASK_FIELD . '),0])},'
              . '{label:' . json_encode(mad_t('mad.ui.cancel'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ',type:"secondary",callback:null}]';

        return (new \Mad\Http\MadResponse())->script('MadDialog.show(' . substr($opts, 0, -1) . ',"buttons":' . $btns . '})');
    }

    /**
     * Chave da seleção na sessão: a classe do grid (a que outra tela passa
     * para MadGridSelection::get()). O MadGrid declarativo usa a tela dona.
     */
    protected function _selectionKey(): string
    {
        return static::class;
    }

    /**
     * Lê a seleção UMA vez por requisição:
     *  - AJAX do grid: o campo oculto `__mad_grid_sel[<chave>]` manda (JSON)
     *    e é espelhado na sessão — outra tela passa a enxergá-lo;
     *  - primeira abertura (GET): restaura da sessão — marcar, sair e voltar
     *    mantém a seleção (como o modo "session" do 4.0).
     */
    protected function _syncSelection(bool $force = false): void
    {
        if ($this->_selectionSynced) {
            return;
        }

        $field = $_POST[MadGridSelection::REQUEST_FIELD] ?? null;
        $raw   = is_array($field) ? ($field[$this->_selectionStorageKey()] ?? null) : null;
        if (is_string($raw)) {
            $this->_selectionSynced = true;
            $ids = MadGridSelection::normalize($raw);
            $this->selection = array_values($ids);
            MadGridSelection::put($this->_selectionKey(), $ids);
            return;
        }

        // Grid sem seleção não paga a leitura da sessão. No primeiro render o
        // `selectable` do Blade só chega no _renderInlineGrid — por isso aqui
        // não se marca "lido": o render lê depois de conhecer a flag.
        if (!$this->selectable && !$force) {
            return;
        }
        $this->_selectionSynced = true;

        // Abertura da tela com ação em lote (fw#658): começa sem marcação — a
        // da visita anterior seria processada sem ninguém ver. `keep-selection`
        // (ou grade sem ação em lote) restaura, como antes.
        if (!$this->_gridHydrated && !isset($_POST['mad_state']) && !$this->_keepsSelection()) {
            $this->selection = [];
            MadGridSelection::put($this->_selectionKey(), []);
            return;
        }

        // Sem o campo (primeira abertura): a sessão manda — inclusive quando
        // outra tela esvaziou a seleção (MadGridSelection::clear) depois de
        // processar o lote.
        $this->selection = array_values(MadGridSelection::get($this->_selectionKey()));
    }

    /**
     * A marcação atravessa busca, filtro, ordenação e reabertura? `keep-selection`
     * decide; sem ele, só a grade SEM ação em lote mantém (fw#658).
     */
    protected function _keepsSelection(): bool
    {
        return $this->keepSelection ?? ($this->bulkActions === []);
    }

    /** O que a listagem mostra: filtros do usuário, busca, ordenação e linhas por página. */
    protected function _selectionViewSig(): string
    {
        return md5($this->_userFilterSignature() . '|' . $this->sortBy . '|' . $this->sortDir . '|' . $this->perPage);
    }

    /**
     * Render: a vista mudou desde o último (busca, filtro, ordenação, por
     * página) e a grade não mantém a marcação → ela zera, no estado e na
     * sessão. Trocar de página não conta: é a mesma lista (fw#658).
     */
    private function _selectionFollowView(): void
    {
        // Ação que não muda nada do que a grade mostra (fw#661): a tela não
        // redesenha, então a marcação e a vista ficam como o navegador as tem
        // — o texto que viajou no balão do filtro, sem Aplicar, não conta.
        if ($this->_quietAction) {
            return;
        }
        $view = $this->_selectionViewSig();
        if ($this->selection !== [] && $this->selectionView !== '' && $this->selectionView !== $view
            && !$this->_selectionSetHere && !$this->_keepsSelection()) {
            $this->selection = [];
            MadGridSelection::put($this->_selectionKey(), []);
        }
        $this->selectionView = $view;
    }

    /**
     * Os ids que a listagem ainda mostra (fw#658), na ordem recebida: a
     * consulta dela com os filtros do usuário — ou, com `keep-selection`, só o
     * recorte fixo (model, unidade/tenant, `:filters`, `onSearch()`), como as
     * ações prontas. Id de registro apagado, de outra unidade ou forjado sai
     * nos dois casos. Tela com `query()` próprio: o Model com os escopos dele.
     * Sem Model para conferir, devolve o que recebeu.
     *
     * @param  array<int|string, string> $ids
     * @return array<int|string, string>
     */
    protected function _bulkInView(array $ids, ?bool $userFilters = null): array
    {
        $model = $this->_recordModel();
        if ($ids === [] || $model === '' || !is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class)) {
            return $ids;
        }
        $list  = array_values(array_map('strval', $ids));
        $found = [];
        if ((new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() !== self::class) {
            foreach (array_chunk($list, 500) as $chunk) {
                foreach ($model::query()->whereKey($chunk)->pluck((new $model())->getKeyName()) as $id) {
                    $found[(string) $id] = true;
                }
            }
        } else {
            $collect = function () use ($list, $model, &$found): bool {
                foreach (array_chunk($list, 500) as $chunk) {
                    $q = $this->_buildQuery();
                    if ($this->searchQuery) {
                        ($this->searchQuery)($q);
                    }
                    if ($q instanceof \Illuminate\Database\Eloquent\Builder) {
                        $col = $q->getModel()->getQualifiedKeyName();
                    } elseif ($this->_usesSource()) {
                        $col = 'mad_src.' . (new $model())->getKeyName();
                    } else {
                        return false;
                    }
                    foreach ($q->whereIn($col, $chunk)->pluck($col) as $id) {
                        $found[(string) $id] = true;
                    }
                }

                return true;
            };
            // Com os filtros do usuário, valem os que a listagem NA TELA usou (o
            // retrato do último desenho), não o texto que viajou no balão sem
            // Aplicar. Sem retrato válido: os valores de agora, como antes.
            $applied = ($userFilters ?? !$this->_keepsSelection()) ? $this->_appliedFilterValues() : null;
            $ok = !($userFilters ?? !$this->_keepsSelection())
                ? $this->_withoutUserFilters($collect)
                : ($applied !== null ? $this->_withUserFilterValues($applied, $collect) : $collect());
            if (!$ok) {
                return $ids;
            }
        }

        return array_filter($ids, fn ($id) => isset($found[(string) $id]));
    }

    /**
     * Ação em lote chamada (método do app, `onBulkOpen`, `onBulkRun`): a
     * seleção — e o mapa que o método recebe — passam pela consulta da
     * listagem ANTES da chamada (fw#658). Devolve os argumentos da chamada, a
     * quantidade que ficou de fora e, quando não sobrou o mínimo da ação, a
     * resposta que a substitui.
     *
     * @return array{0: array, 1: int, 2: ?\Mad\Http\MadResponse}
     */
    private function _bulkScopeCall(string $method, array $data): array
    {
        $cfg = null;
        if (in_array($method, ['onBulkOpen', 'onBulkRun'], true)) {
            $index = $data[0] ?? null;
            $cfg   = is_numeric($index) ? ($this->bulkActions[(int) $index] ?? null) : null;
        } else {
            foreach ($this->bulkActions as $b) {
                if (is_array($b) && ($b['preset'] ?? '') === '' && (string) ($b['method'] ?? '') === $method
                    && ($b['when'] ?? true) !== false) {
                    $cfg = $b;
                    break;
                }
            }
        }
        // Ação que o perfil não tem: quem recusa é ela, sem consultar nada aqui.
        if (!is_array($cfg) || !$this->selectable || $this->_bulkDecision($cfg)['mode'] !== 'allow') {
            return [$data, 0, null];
        }
        if ($this->_selRuleOn()) {
            return $this->_selRuleScope($method, $data, $cfg);
        }

        $sel    = $this->selectedIds();
        $posted = !in_array($method, ['onBulkOpen', 'onBulkRun'], true) && is_array($data[0] ?? null)
            ? MadGridSelection::normalize($data[0]) : [];
        $all    = $sel + $posted;
        $kept   = $this->_bulkInView($all);
        if (($cfg['preset'] ?? '') !== '') {
            // Ação pronta: id que nem o recorte fixo alcança (outra unidade,
            // apagado) fica para ela — "não encontrado" e continua marcado.
            $base  = $this->_keepsSelection() ? $kept : $this->_bulkInView($all, false);
            $kept += array_diff_key($all, $base);
        }
        if (count($kept) === count($all)) {
            return [$data, 0, null];
        }

        $this->setSelectedIds(array_intersect_key($sel, $kept));
        $gone = count($posted !== [] ? array_diff_key($posted, $kept) : array_diff_key($sel, $kept));
        if ($posted !== []) {
            $left    = array_intersect_key($posted, $kept);
            $data[0] = array_is_list($data[0]) ? array_values($left) : $left;
        } else {
            $left = array_intersect_key($sel, $kept);
        }
        $this->_logBulkDropped($method, count($all) - count($kept));

        $min = (int) ($cfg['min'] ?? 1);
        if (($cfg['preset'] ?? '') !== '') {
            $min = max(1, $min);
        }
        if ($gone > 0 && count($left) < $min) {
            return [$data, $gone, (new \Mad\Http\MadResponse())->toast(__('grid.bulk_dropped_all'), 'warning')];
        }

        return [$data, $gone, null];
    }

    /** Registro dos marcados que a listagem não mostra e saíram da ação em lote (fw#658). */
    private function _logBulkDropped(string $method, int $count): void
    {
        \Illuminate\Support\Facades\Log::info(
            'MadDataGrid: ' . static::class . '::' . static::_logSafe($method) . ' — ' . $count
            . ' id(s) marcados fora da listagem ficaram de fora (fw#658, usuario ' . static::_logUser() . ').'
        );
    }

    /**
     * Rótulos das linhas para o `:items` do `confirm` (fw#658): as da página e
     * as marcadas fora dela, pelo `confirm-label="{campo}"` da ação ou pela
     * coluna-título (a 1ª coluna visível que não é a chave). Até 50 marcadas
     * de fora da página — o aviso mostra as primeiras e "e mais N".
     *
     * @return array<string, string>
     */
    private function _bulkItemLabels(array $b): array
    {
        $mask  = (string) ($b['confirmLabel'] ?? '');
        $idKey = $this->rowIdField();
        $field = '';
        if ($mask === '') {
            foreach ($this->_effectiveColumns() as $c) {
                if ($c instanceof GridColumn && !$c->hidden && $c->field !== '' && $c->field !== $idKey && $c->field !== 'id') {
                    $field = $c->field;
                    break;
                }
            }
            if ($field === '') {
                return [];
            }
        }
        $label = function (array $row) use ($mask, $field): string {
            $text = $mask !== '' ? static::_renderMask($mask, $row) : GridRenderHelpers::rowValue($row, $field);

            return is_scalar($text) ? trim(strip_tags((string) $text)) : '';
        };

        $out = [];
        foreach ($this->_rows as $i => $row) {
            if (!is_array($row)) continue;
            $id = (string) ($row[$idKey] ?? $row['id'] ?? $i);
            $out[$id] = $label($row);
        }
        $off = array_slice(array_values(array_diff(array_map('strval', $this->selection), array_keys($out))), 0, 50);
        if ($off !== []) {
            try {
                foreach ($this->_bulkRecords(MadGridSelection::normalize($off)) as $id => $record) {
                    $out[(string) $id] = $label($this->_actionRowData($record));
                }
            } catch (\Throwable $e) {
                // sem rótulo: o aviso conta as que não têm ("e mais N")
            }
        }

        return array_filter($out, fn ($v) => $v !== '');
    }

    /** Nome do campo oculto no DOM (sem barra invertida, igual ao storageKey da view). */
    protected function _selectionStorageKey(): string
    {
        return str_replace('\\', '_', static::class);
    }

    /** Campo oculto com o retrato cifrado dos filtros que a listagem na tela usou (fw#658). */
    public const VIEW_FIELD = '__mad_grid_view';

    /** Finalidade do token do retrato ({@see \Mad\Http\MadStateCrypt::encryptFor()}). */
    private const VIEW_PURPOSE = 'grid-view';

    /**
     * Filtros do usuário que a listagem NA TELA usou: o retrato cifrado que o
     * último desenho da grade pôs no HTML (fw#658). Null sem retrato, ou com
     * um que não abre, de outra tela ou de outro usuário — aí valem os de agora.
     *
     * @return array<string, mixed>|null
     */
    protected function _appliedFilterValues(): ?array
    {
        $field = $_POST[self::VIEW_FIELD] ?? null;
        $token = is_array($field) ? ($field[$this->_selectionStorageKey()] ?? null) : null;
        if (!is_string($token) || $token === '') {
            return null;
        }
        try {
            $data = \Mad\Http\MadStateCrypt::decryptFor(self::VIEW_PURPOSE, $token);
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($data) || ($data['grid'] ?? null) !== static::class || !is_array($data['v'] ?? null)) {
            return null;
        }

        return $data['v'];
    }

    /** Config de seleção para a view (data-grid.blade.php / data-grid-row). */
    protected function _selectionViewData(): array
    {
        if (!$this->selectable) {
            return ['selectable' => false, 'selected' => [], 'bulkActions' => [], 'selectionField' => ''];
        }
        $this->_syncSelection();
        $this->_selectionFollowView();
        $marks = $this->_selRuleMarks();

        // Ação em lote barrada pelo perfil — mesma regra das ações de linha e
        // dos <mad-btn>, pela preferência "Ações sem permissão": some da barra
        // (`hidden`, modo Ocultos) ou fica cinza com o motivo (`deny`, modo
        // Desabilitados). Antes só existia o cinza, e com Ocultos todos os
        // outros botões sumiam menos este. A ação NÃO sai da lista: o índice
        // dela é o que o navegador manda de volta (onBulkOpen(índice)).
        $bulk  = array_values($this->bulkActions);
        $model = null;
        $labels = [];
        foreach ($bulk as &$b) {
            $perm        = $this->_bulkDecision($b);
            $b['hidden'] = $perm['mode'] === 'hide';
            $b['deny']   = $perm['mode'] === 'disable' ? $perm['title'] : '';
            if (($b['preset'] ?? '') !== '') {
                $b['label']   = $this->_bulkLabel($b);
                $b['confirm'] = $this->_bulkConfirm($b);
            }
            // `:items` no aviso (fw#658): os rótulos das linhas vão junto.
            if (str_contains((string) ($b['confirm'] ?? ''), ':items') && !$b['hidden'] && $b['deny'] === '') {
                $b['labels'] = $labels[(string) ($b['confirmLabel'] ?? '')] ??= $this->_bulkItemLabels($b);
            }
            // Rotina que não serve para esta listagem (não existe, sem botão,
            // sem origem ou origem de outro model): o botão fica apagado com o
            // motivo, em vez de falhar só no clique. Ler o routines.json é de
            // memória, sem banco.
            if (($b['preset'] ?? '') === 'routine' && !$b['hidden'] && $b['deny'] === '') {
                $model ??= $this->_recordModel();
                if ($this->_bulkRoutineClass($b, $model, $why) === null) {
                    $b['deny'] = __('grid.bulk_routine_invalid');
                    static::_warnOnce('bulk-routine:' . ($b['routine'] ?? ''), 'ação em lote preset="routine": ' . $why . '.');
                }
            }
        }
        unset($b);

        // "Marcar as N que batem com o filtro": N = o total da consulta com os
        // filtros do usuário (0 = não oferece).
        $selAll   = $this->_selectAllState();
        $selTotal = $this->_canSelectAll() ? max(0, (int) $this->_total) : 0;

        // Retrato dos filtros que ESTE desenho usou (fw#658): a ação em lote
        // confere as marcadas com eles. Só grade com ação em lote.
        $viewField = $viewToken = '';
        if ($bulk !== []) {
            try {
                $applied = array_filter($this->_userFilterValues(), fn ($k) => $k === '__form' || !$this->_lockedFilterProp($k), ARRAY_FILTER_USE_KEY);
                $viewToken = \Mad\Http\MadStateCrypt::encryptFor(self::VIEW_PURPOSE, ['grid' => static::class, 'v' => $applied]);
                $viewField = self::VIEW_FIELD . '[' . $this->_selectionStorageKey() . ']';
            } catch (\Throwable $e) {
                $viewToken = '';
            }
        }

        return [
            'selectable'     => true,
            'viewField'      => $viewField,
            'viewToken'      => $viewToken,
            'selected'       => array_values(array_map('strval', $this->selection)),
            'bulkActions'    => $bulk,
            'selectionField' => MadGridSelection::REQUEST_FIELD . '[' . $this->_selectionStorageKey() . ']',
            'selTotal'       => $selTotal,
            'selAll'         => $selAll['all'],
            'selAllCapped'   => $selAll['capped'],
            'selAllCount'    => $selAll['n'],
        ] + ($marks !== null ? ['gridSelectMarks' => $marks] : []);
    }

    /**
     * O que o perfil diz sobre UMA ação em lote: allow | hide | disable (+ a
     * dica do botão recusado).
     *
     * `method`: quem responde é a tela dona do grid — a mesma pergunta que o
     * servidor faz ao receber o clique (PermissionGate::deniedActionKey).
     * `target`: a ação abre outra tela, então responde a tela de DESTINO, como
     * num `<mad-nav>`.
     *
     * @return array{mode: 'allow'|'hide'|'disable', title: string}
     */
    protected function _bulkDecision(array $b): array
    {
        // `@if`/`@canAccess` falso em volta da tag (fw#659): a ação não está na
        // tela, como qualquer bloco Blade com condição falsa — some nos dois
        // modos, e o índice (onBulkOpen/onBulkRun) recusa o pedido forjado.
        if (($b['when'] ?? true) === false) {
            return ['mode' => 'hide', 'title' => ''];
        }
        $livre  = ['mode' => 'allow', 'title' => ''];
        $method = (string) ($b['method'] ?? '');
        $target = (string) ($b['target'] ?? '');
        // Ação pronta: a MESMA pergunta da ação de linha equivalente — excluir
        // como o Excluir da linha, alterar como a edição na célula.
        $preset = (string) ($b['preset'] ?? '');
        if ($preset === 'export' && $this->_exportBlocked()) {
            // `no-export` na listagem vale também para o lote.
            return ['mode' => 'hide', 'title' => mad_t('mad.grid.export_disabled')];
        }
        if ($preset === 'export' || $preset === 'duplicate') {
            // Sem método de linha equivalente: a chave do perfil — a do menu
            // Exportar, e a de Incluir (a cópia é um registro novo).
            return $this->_bulkKeyDecision($preset === 'export' ? 'export' : 'insert');
        }
        if ($preset !== '') {
            $method = match ($preset) {
                'delete'  => 'onMadGridDelete',
                'routine' => 'onRunRoutine',   // a chave Editar, como o botão "Executar rotina"
                default   => 'onInlineSave',
            };
        }

        try {
            if ($method !== '') {
                $key = \Mad\Security\PermissionGate::deniedActionKey($this, $method);

                return $key === null ? $livre : [
                    'mode'  => \Mad\Security\ActionGuard::mode() === 'hide' ? 'hide' : 'disable',
                    'title' => \Mad\Security\ActionVocab::denyTitle($key, \Mad\Security\PermissionGate::actionOwners($this)),
                ];
            }
            if ($target !== '') {
                // Abre a tela de destino: sem acesso a ela, nem adianta (#469).
                $d = \Mad\Security\ActionGuard::decideNav($target, (string) ($b['targetMethod'] ?? 'show') ?: 'show');

                return ['mode' => $d['mode'], 'title' => (string) $d['title']];
            }
        } catch (\Throwable $e) {
            // sem sessão de permissões: liberado, como as ações de linha
        }

        return $livre;
    }

    /**
     * Normaliza a config de <mad-bulk-action> (compilador) — só as chaves
     * conhecidas, `method` XOR `target`.
     */
    protected static function _normalizeBulkActions(array $raw): array
    {
        $out = [];
        foreach ($raw as $b) {
            if (!is_array($b)) continue;
            // Condição Blade em volta da tag (fw#659): só a falsa fica marcada.
            $off    = array_key_exists('when', $b) && !$b['when'] ? ['when' => false] : [];
            // Cor livre (fórum #636): já conferida, em #rrggbb; o que não é cor some.
            $color  = \Mad\Support\ButtonFill::hex($b['color'] ?? null);
            if ($color !== '') $off['color'] = $color;
            $preset = static::_normalizeBulkPreset($b);
            if ($preset !== null) {
                $out[] = $preset + $off;
                continue;
            }
            if (isset($b['preset'])) continue;   // preset inválido: fora, como a ação sem destino
            $method = (string) ($b['method'] ?? '');
            $target = (string) ($b['target'] ?? '');
            if ($method === '' && $target === '') continue;
            $out[] = [
                'label'        => (string) ($b['label'] ?? ($method ?: $target)),
                'icon'         => (string) ($b['icon'] ?? ''),
                'variant'      => (string) ($b['variant'] ?? 'primary'),
                'confirm'      => (string) ($b['confirm'] ?? ''),
                'min'          => max(0, (int) ($b['min'] ?? 1)),
                'method'       => $method,
                'target'       => $method === '' ? $target : '',
                'targetMethod' => $method === '' ? (string) ($b['targetMethod'] ?? 'show') : '',
                'confirmLabel' => (string) ($b['confirmLabel'] ?? ''),
            ] + $off;
        }
        return $out;
    }

    /**
     * `<mad-bulk-action preset>` normalizada, ou null quando a entrada não é
     * um preset válido. `label` vazio = o rótulo padrão (traduzido no render);
     * `confirm` vazio no delete = a confirmação padrão (sempre confirma).
     */
    protected static function _normalizeBulkPreset(array $b): ?array
    {
        $preset = strtolower(trim((string) ($b['preset'] ?? '')));
        if (!in_array($preset, MadGridCompiler::BULK_PRESETS, true)) {
            return null;
        }
        $field = (string) ($b['field'] ?? '');
        $ask   = is_array($b['ask'] ?? null) ? static::_normalizeBulkAsk($b['ask']) : null;
        $has   = !empty($b['hasValue']) || array_key_exists('value', $b);
        if ($preset === 'set' && (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $field) || ($ask === null && !$has))) {
            return null;
        }
        $value = $b['value'] ?? null;

        // Fase 2: export / duplicate / routine.
        $ident  = fn ($v): bool => is_string($v) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $v) === 1;
        $idents = fn ($list): array => array_values(array_unique(array_filter(
            is_array($list) ? $list : (is_string($list) ? array_map('trim', explode(',', $list)) : []),
            $ident
        )));
        $format = strtolower((string) ($b['format'] ?? ''));
        $format = in_array($format, MadGridCompiler::BULK_EXPORT_FORMATS, true) ? $format : 'xlsx';
        $slug   = trim((string) ($b['routine'] ?? ''));
        $mode   = strtolower((string) ($b['mode'] ?? '')) ?: 'redo';
        if ($preset === 'routine' && (!preg_match('/^' . \Mad\Routine\RoutineEntry::SLUG_PATTERN . '$/', $slug)
            || !in_array($mode, MadGridCompiler::BULK_ROUTINE_MODES, true))) {
            return null;
        }
        $icon = match ($preset) {
            'delete'    => 'trash-2',
            'export'    => $format === 'pdf' ? 'file-text' : 'download',
            'duplicate' => 'copy',
            'routine'   => 'play',
            default     => '',
        };

        $out = [
            'label'        => (string) ($b['label'] ?? ''),
            'icon'         => (string) ($b['icon'] ?? $icon),
            'variant'      => (string) ($b['variant'] ?? ($preset === 'delete' ? 'danger' : 'primary')),
            'confirm'      => (string) ($b['confirm'] ?? ''),
            'confirmLabel' => (string) ($b['confirmLabel'] ?? ''),
            'min'          => max(0, (int) ($b['min'] ?? 1)),
            'method'       => '',
            'target'       => '',
            'targetMethod' => '',
            'preset'       => $preset,
            'field'        => $preset === 'set' ? $field : '',
            'hasValue'     => $preset === 'set' && $has,
            'value'        => is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) ? (string) $value : null),
            'ask'          => $preset === 'set' ? $ask : null,
            'format'       => $preset === 'export' ? $format : '',
            'mark'         => $preset === 'duplicate' && $ident($b['mark'] ?? null) ? (string) $b['mark'] : '',
            'reset'        => $preset === 'duplicate' ? $idents($b['reset'] ?? []) : [],
            'with'         => $preset === 'duplicate' ? $idents($b['with'] ?? []) : [],
            'routine'      => $preset === 'routine' ? $slug : '',
            'mode'         => $preset === 'routine' ? $mode : '',
        ];
        // `open-form` (fórum #303): só o duplicate, e só quando ligado — sem
        // ele a config fica como sempre foi, chave por chave.
        if ($preset === 'duplicate' && !empty($b['openForm'])) {
            $form = ltrim(trim((string) ($b['form'] ?? '')), '\\');
            $out['openForm'] = true;
            $out['form']     = preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $form) === 1 ? $form : '';
        }

        return $out;
    }

    /** Campo do diálogo do `ask` (vocabulário do `<mad-custom-filter>`). */
    protected static function _normalizeBulkAsk(array $a): array
    {
        $kind = (string) ($a['kind'] ?? '');
        $kind = $kind === '' ? '' : MadGridCompiler::customFilterKind($kind);
        if ($kind === 'dbsearch') {
            $kind = 'dbcombo';
        }
        $opts = $a['opts'] ?? [];
        if (is_string($opts)) {
            $opts = GridColumn::parseOptsMap($opts);
        }
        $out = ['kind' => $kind, 'opts' => is_array($opts) ? array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $opts) : []];
        foreach (['true', 'false', 'model', 'display', 'keyField', 'database', 'orderBy', 'order'] as $k) {
            if (isset($a[$k]) && is_scalar($a[$k]) && (string) $a[$k] !== '') {
                $out[$k] = (string) $a[$k];
            }
        }
        if (isset($a['filters']) && is_array($a['filters'])) {
            $out['filters'] = $a['filters'];
        }

        return $out;
    }

    /**
     * Props de configuração da seleção não vêm do cliente: o alvo das ações em
     * lote e a própria chave de ligar a coluna só mudam pelo Blade/servidor.
     * A seleção em si chega pelo campo oculto dedicado, não por mad:model.
     */
    protected function _isModelAssignable(string $prop): bool
    {
        if (in_array(strtolower($prop), ['selectable', 'selection', 'bulkactions', 'keepselection', 'selectionview', 'gridselectrule'], true)) {
            return false;
        }
        // Idem a trava de carga: `require-filter` e `no-auto-load` vêm do Blade
        // e ficam no state — `mad_model[requireFilter]=0` numa requisição
        // qualquer destravava a consulta sem filtro que a opção existe para
        // impedir. `perPageLocked` só muda pelo onPerPage().
        if (in_array($prop, ['requireFilter', 'autoLoad', 'loadRequested', 'perPageLocked', 'reorder'], true)
            || in_array($prop, self::SAVED_VIEW_PROPS, true)) {
            return false;
        }
        return parent::_isModelAssignable($prop);
    }

    /**
     * MadComponent hook — espelha mudancas em form->fields automaticamente.
     */
    public function updated(string $prop, mixed $value): void
    {
        parent::updated($prop, $value);
        // "Por página" ligado a um campo da tela (mad:model="perPage") passa
        // pelo mesmo teto do seletor — 0 aqui seria a listagem sem paginação.
        if ($prop === 'perPage') {
            $this->perPage = $this->_clampPerPage((int) $this->perPage);
        }
        $this->_filtersUpdatedHook($prop, $value);
    }

    /**
     * MadFiltersTrait hook — filtros mudaram (onShow/onLimpar/setProp/etc).
     * Default da trait e forceFullRender(); pra grid resetamos pagina + recarregamos.
     */
    protected function applyFiltersChanged(): void
    {
        $this->page = 1;
        $this->loadData();
    }

    // ── Persistência de filtros na sessão ────────────────────────────────

    /** Salva o estado público (filtros, sort, page) na sessão. */
    protected function _saveToSession(): void
    {
        if (!$this->rememberFilters) return;

        $key   = static::class . '_grid_state';
        $state = $this->_getState(); // herda de MadComponent — todas as props públicas

        // Remove props gerenciadas pela MadFiltersTrait (persistidas em filter session separada)
        if (is_array($state)) {
            foreach (['form', 'mes', 'ano', 'dtIni', 'dtFim', 'preset'] as $k) {
                unset($state[$k]);
            }
            // Toda abertura de um grid no-auto-load começa adiada.
            unset($state['loadRequested']);
            // Config do Blade (o bloco de filtros declara de novo a cada
            // render) — guardada, sobreviveria à tela que tirou o `required`.
            // A máscara dos campos de filtro (#557), idem.
            unset($state['requiredFilters'], $state['_maskedFilters']);
            // O que a tela trancou é do servidor: não volta por aqui.
            $state = array_filter($state, fn ($k): bool => !$this->_filterIsLocked((string) $k), ARRAY_FILTER_USE_KEY);
        }

        session([$key => $state]);
    }

    /** Props reservadas pelo MadFiltersTrait — restauradas via loadFilterSession(). */
    private const _GRID_RESERVED_FILTER_PROPS = ['form', 'mes', 'ano', 'dtIni', 'dtFim', 'preset'];

    /** Restaura o estado da sessão no mount (primeira carga). */
    protected function _restoreFromSession(): void
    {
        if (!$this->rememberFilters) return;

        $key   = static::class . '_grid_state';
        $state = session($key);

        if (!is_array($state) || empty($state)) return;

        $this->_restoreProps($state);
    }

    /** Aplica um estado salvo nas props públicas de tipo escalar/array do grid. */
    private function _restoreProps(array $state): void
    {
        foreach ($state as $name => $value) {
            if (!is_string($name) || !property_exists($this, $name)) continue;
            // Skip props gerenciadas pela trait (form + period state) — restauradas via loadFilterSession()
            if (in_array($name, self::_GRID_RESERVED_FILTER_PROPS, true)) continue;
            // Estado guardado que ainda traz uma propriedade trancada pela tela.
            if ($this->_filterIsLocked($name)) continue;
            // Estado lembrado de antes do par (RefusedFilterNames): o valor é do filtro.
            $pair = $this->_filterProp($name);
            if ($pair !== $name && !array_key_exists($pair, $state)) {
                $name = $pair;
            }
            $rp = new \ReflectionProperty($this, $name);
            if (!$rp->isPublic() || $rp->isStatic()) continue;
            // Skip props com tipo de classe (ex: MadForm) — nao restauraveis via array
            $type = $rp->getType();
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) continue;
            try {
                $this->$name = $value;
            } catch (\TypeError) {
                // Sessão de uma versão anterior da classe (prop que mudou de
                // tipo): mantém o default em vez de derrubar a tela.
            }
        }
    }

    // ── Filtros da última visita (<mad-grid remember-filters>, fórum #215) ─

    /**
     * O que o `remember-filters` guarda além dos filtros da tela (período e
     * campos do bloco de filtros, via filterStateSnapshot()): a navegação do
     * usuário — as mesmas props da volta de formulário, menos o "carregar"
     * do no-auto-load (toda abertura dele começa adiada).
     */
    private const _REMEMBER_PROPS = [
        'page', 'perPage', 'perPageLocked',
        'sortBy', 'sortDir', 'search', 'filters', 'filterOps', 'colFilters',
        'customFilterState',
    ];

    /**
     * A abertura desta requisição devolveu filtros da última visita: a barra
     * de filtros avisa ("Filtros da sua última visita" + Limpar). Viaja no
     * estado para o aviso não sumir ao trocar de página; sai no Limpar, no
     * "Limpar filtros" da barra e quando não sobra filtro nenhum.
     */
    public bool $filtersRemembered = false;

    /** A restauração da abertura já rodou nesta requisição (mount ou render). */
    private bool $_rememberDone = false;

    /** Chave dos filtros lembrados: a tela (o MadGrid standalone usa a tela dona + o model). */
    protected function _rememberKey(): string
    {
        return static::class;
    }

    private function _rememberSessionKey(): string
    {
        return $this->_rememberKey() . '_grid_remember';
    }

    /**
     * Abertura da tela: o `remember-filters` vem do Blade, mas o bloco de
     * filtros lê os valores ANTES de o template rodar — restaurar no prólogo
     * deixava a lista filtrada com os campos em branco (e a próxima ação
     * mandava o campo vazio de volta). A config que o último render deixou na
     * sessão diz se a tela lembra; sem ela (1ª abertura na sessão), quem
     * restaura é o prólogo do template.
     */
    private function _rememberOnOpenFromConfig(): void
    {
        if ($this->_gridHydrated || isset($_POST['mad_state']) || $this->_rememberDone) {
            return;
        }
        $cfg = $this->_bladeGridConfig();
        if ($cfg === []) {
            $cached = function_exists('session') ? session(static::class . '_dg_cfg') : null;
            $cfg    = is_array($cached) ? $cached : [];
        }
        if (!array_key_exists('rememberFilters', $cfg)) {
            return;
        }
        $this->rememberFilters = (bool) $cfg['rememberFilters'];
        $this->_restoreRemembered(array_merge($_GET ?? [], $_POST ?? []));
    }

    /**
     * Chamado no topo do template da tela pelo `<mad-grid self remember-filters>`
     * (o compilador põe a chamada lá): o bloco de filtros é desenhado ANTES da
     * grade e já tem de nascer com o que o usuário deixou da última vez.
     *
     * Só na ABERTURA (F5, menu, link): numa ação o estado já é o da tela. Na
     * volta de formulário quem restaura é a própria volta. O link vence o
     * guardado — os filtros da URL entram por cima.
     *
     * @internal
     */
    public function _rememberFiltersOnOpen(bool $on = true): void
    {
        $this->rememberFilters = $on;
        if (!$on || $this->_rememberDone) {
            return;
        }
        if ($this->_gridHydrated || isset($_POST['mad_state'])) {
            $this->_rememberDone = true;
            return;
        }
        $this->_restoreRemembered(array_merge($_GET ?? [], $_POST ?? []));
    }

    /**
     * Aplica o guardado da última visita (uma vez por requisição) e, por cima,
     * os filtros do link (`$link`: query string, params da abertura) — o link
     * vence. Link com filtro é outra busca: volta para a página 1. True quando
     * havia algo guardado (a grade recarrega).
     */
    protected function _restoreRemembered(array ...$link): bool
    {
        if (!$this->rememberFilters || $this->_rememberDone || $this->_returnPending) {
            return false;
        }
        $this->_rememberDone = true;

        $snap = session($this->_rememberSessionKey());
        if (!is_array($snap)) {
            return false;
        }
        $outsideFrom = $this->_filterPropValues();
        if (is_array($snap['filters'] ?? null)) {
            $this->applyFilterStateSnapshot($snap['filters']);
            $this->syncFormFields();
        }
        $grid = is_array($snap['grid'] ?? null) ? $snap['grid'] : [];
        $this->_restoreProps(array_intersect_key($grid, array_flip(self::_REMEMBER_PROPS)));

        $before = $this->filterStateSnapshot();
        $this->_hydrateOpenFilters($link[0] ?? [], $link[1] ?? []);
        if ($this->filterStateSnapshot() !== $before) {
            $this->page = 1;
        }
        $this->_noteOpenFilterOutside($outsideFrom);
        $this->syncFormFields();

        // O guardado vence a visão padrão do usuário (como um filtro no link).
        $this->_svExplicitOpen = true;
        $this->filtersRemembered = $this->_rememberedHasFilter();
        $this->_dataLoaded = false;

        return true;
    }

    /** Grava o estado da última carga para a próxima abertura (só com remember-filters). */
    protected function _saveRememberSnapshot(): void
    {
        if (!$this->rememberFilters || $this->_returnSnapshotSuspended || $this->_returnPending) {
            return;
        }
        $grid = [];
        foreach (self::_REMEMBER_PROPS as $name) {
            if (property_exists($this, $name)) {
                $grid[$name] = $this->$name;
            }
        }
        session([$this->_rememberSessionKey() => [
            'grid'    => $grid,
            'filters' => $this->_storableFilterState(),
        ]]);
    }

    /** Limpar: a próxima abertura começa do zero (a carga seguinte grava o estado limpo). */
    protected function _forgetRemembered(): void
    {
        $this->filtersRemembered = false;
        if (function_exists('session')) {
            session()->forget($this->_rememberSessionKey());
        }
    }

    /**
     * Sobrou filtro do usuário na tela? Busca, filtros de coluna, filtro
     * avançado, campos do bloco de filtros e o período — este só quando a tela
     * não abre num período padrão (aí ele é da tela, não do usuário).
     */
    protected function _rememberedHasFilter(): bool
    {
        if (trim($this->search) !== '') {
            return true;
        }
        foreach ($this->filters as $v) {
            if (!static::_filterValueIsEmpty($v)) {
                return true;
            }
        }
        foreach ($this->colFilters as $cf) {
            if (!static::_filterValueIsEmpty(is_array($cf) ? ($cf['value'] ?? null) : $cf)) {
                return true;
            }
        }
        if (!empty($this->customFilterState['rules'])) {
            return true;
        }
        foreach ($this->discoverFilterProps() as $name) {
            $now = $this->_filterValue($name);
            if (static::_filterValueIsEmpty($now)) {
                continue;
            }
            // Igual ao padrão do campo de filtro: é a tela abrindo como sempre abre.
            $default = $this->_filterFieldDefaults[$name] ?? null;
            if ($default !== null && is_scalar($now) && (string) $now === $default) {
                continue;
            }
            return true;
        }
        if ($this->_defaultPeriodPreset() === '' && !$this->defaultToCurrentPeriod) {
            foreach (['mes', 'ano', 'dtIni', 'dtFim', 'preset'] as $k) {
                if ($this->$k !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /** O aviso da barra de filtros: lembrado nesta tela e ainda com filtro. */
    protected function _rememberViewData(): array
    {
        if ($this->filtersRemembered && !$this->_rememberedHasFilter()) {
            $this->filtersRemembered = false;
        }

        return ['rememberedNotice' => $this->rememberFilters && $this->filtersRemembered];
    }

    // ── Volta de formulário (?_mad_return=) ──────────────────────────────

    /**
     * Parâmetro da VOLTA: a listagem reabre na página, ordem, busca e filtros
     * em que o usuário estava, e destaca a linha cujo id veio no valor.
     *
     *   return (new MadResponse())
     *       ->toast('Registro salvo com sucesso!', 'success')
     *       ->redirect('ClienteList', ['_mad_return' => $this->recordId]);
     *
     * É o "voltar" do formulário de PÁGINA INTEIRA (INTERNAL): ele substitui a
     * listagem na tela (Mad.go → _injectFull), então não há grid montado pra
     * receber um manageRow(). Formulário em gaveta/modal continua com
     * closeDrawer() + manageRow() — a listagem nunca saiu da tela.
     *
     * Só a navegação que traz o parâmetro restaura: abrir a listagem pelo menu
     * continua começando do zero (diferente do $rememberFilters, que vale pra
     * toda abertura). `?_mad_return=` sem valor = volta sem destaque — é o que
     * o botão "Voltar" de um formulário leva (`:params="['_mad_return' => '']"`).
     */
    public const RETURN_PARAM = '_mad_return';

    /**
     * Voltar/avançar do NAVEGADOR: o mad.js refaz o pedido da entrada do
     * histórico (popstate → Mad.load) com este header. Vale como uma volta sem
     * destaque — sair do formulário de página inteira pelo "voltar" do
     * navegador reabre a listagem como o usuário a deixou, e não na página 1.
     * O menu, o F5 e os botões não mandam o header.
     */
    public const HISTORY_HEADER = 'X-Mad-History';

    /**
     * O que a volta restaura: o estado de NAVEGAÇÃO do usuário. Config que vem
     * do Blade/código (modelo, colunas, defs do filtro avançado) fica de fora —
     * o render reaplica e uma versão velha na sessão não pode vencer o deploy.
     */
    private const _RETURN_PROPS = [
        'page', 'perPage', 'perPageLocked', 'loadRequested',
        'sortBy', 'sortDir', 'search', 'filters', 'filterOps', 'colFilters',
        'customFilterState',
    ];

    /** A requisição corrente é uma volta — capturado no show(), consumido 1×. */
    private bool $_returnPending = false;

    /** Suspende o snapshot da volta (o export carrega tudo com perPage=0). */
    private bool $_returnSnapshotSuspended = false;

    /**
     * Linha a destacar na volta (id do registro salvo). Só vale no render da
     * própria volta: não é pública, então não viaja no mad_state.
     */
    protected int|string|null $focusRowId = null;

    public function show(array $params = []): void
    {
        $this->_captureReturn(array_merge($_REQUEST, $params));
        parent::show($params);
    }

    /**
     * Lê `?_mad_return=`: presença = volta; valor não vazio = linha a destacar.
     * Sem o parâmetro, a navegação pelo histórico do navegador (HISTORY_HEADER)
     * também é volta, sem destaque.
     */
    protected function _captureReturn(array $request): void
    {
        if (!array_key_exists(self::RETURN_PARAM, $request)) {
            if (!static::_requestIsHistoryNavigation()) return;
            $request[self::RETURN_PARAM] = '';
        }

        $this->_returnPending = true;
        $id = $request[self::RETURN_PARAM];
        if ((is_int($id) || is_string($id)) && $id !== '' && strlen((string) $id) <= 64) {
            $this->focusRowId = $id;
        }
    }

    /** O request atual veio do voltar/avançar do navegador (header do mad.js)? */
    protected static function _requestIsHistoryNavigation(): bool
    {
        if (function_exists('request') && request()->headers->get(self::HISTORY_HEADER) === '1') {
            return true;
        }
        return ($_SERVER['HTTP_X_MAD_HISTORY'] ?? '') === '1';
    }

    /**
     * Estado de navegação da última carga — vale pra toda listagem, sem opt-in.
     *
     * Enquanto a volta não foi aplicada, nada é gravado: o mount() de um grid
     * que chama parent::mount() carrega a página 1 ANTES do render aplicar o
     * snapshot, e gravar ali apagava justamente o estado a restaurar.
     */
    protected function _saveReturnSnapshot(): void
    {
        if ($this->_returnSnapshotSuspended || $this->_returnPending) return;

        $grid = [];
        foreach (self::_RETURN_PROPS as $name) {
            if (property_exists($this, $name)) {
                $grid[$name] = $this->$name;
            }
        }

        session([static::class . '_grid_return' => [
            'grid'    => $grid,
            'filters' => $this->filterStateSnapshot(),
        ]]);
    }

    /**
     * Aplica o snapshot da volta UMA vez, antes da carga do primeiro render.
     * True quando aplicou — o chamador recarrega e roda _afterReturnLoad().
     */
    protected function _applyReturnSnapshot(): bool
    {
        if (!$this->_returnPending) return false;
        $this->_returnPending = false;

        $snap = session(static::class . '_grid_return');
        if (!is_array($snap)) return false;

        if (is_array($snap['filters'] ?? null)) {
            $this->applyFilterStateSnapshot($snap['filters']);
            $this->_fillEmptyLockedFilters($snap['filters']);
            $this->syncFormFields();
        }
        $grid = is_array($snap['grid'] ?? null) ? $snap['grid'] : [];
        $this->_restoreProps(array_intersect_key($grid, array_flip(self::_RETURN_PROPS)));

        $this->_dataLoaded = false;
        return true;
    }

    /**
     * Depois da carga da volta: a página guardada pode não existir mais (o
     * registro saiu do filtro, alguém excluiu linhas) — cai na última.
     */
    protected function _afterReturnLoad(): void
    {
        if (!$this->_dataLoaded) return;

        if ($this->perPage > 0 && $this->page > 1) {
            $last = max(1, (int) ceil($this->_total / $this->perPage));
            if ($this->page > $last) {
                $this->page = $last;
                $this->loadData();
            }
        }

        $this->_ensureFocusRow();
    }

    /**
     * Registro salvo que não está na página restaurada (novo, ou a ordenação o
     * levou pra outra página) entra no TOPO — o mesmo que o manageRow() faz no
     * formulário em gaveta. Busca com a MESMA consulta do grid: registro que não
     * casa com os filtros não aparece.
     *
     * Fica de fora quando a posição da linha é parte do dado (quebra, saldo
     * acumulado) e quando a subclasse monta a própria consulta (query()).
     */
    protected function _ensureFocusRow(): void
    {
        $id = $this->focusRowId;
        if ($id === null || empty($this->model) || !empty($this->groupBy)) return;

        $idField = $this->rowIdField();
        foreach ($this->_rows as $row) {
            if ((string) ($row[$idField] ?? $row['id'] ?? '') === (string) $id) return;
        }

        if ((new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() !== self::class) return;

        $columns = $this->_effectiveColumns();
        foreach ($columns as $col) {
            if ($col instanceof GridColumn && $col->isRunning()) return;
        }

        $q = $this->_buildQuery();
        if (!method_exists($q, 'whereKey')) return;
        $q->whereKey($id);

        [$page, $perPage] = [$this->page, $this->perPage];
        [$this->page, $this->perPage] = [1, 1];
        try {
            $items = $this->_runQuery($q)['items'] ?? [];
        } finally {
            [$this->page, $this->perPage] = [$page, $perPage];
        }
        if ($items === []) return;

        $evaluates = [];
        foreach ($columns as $col) {
            if ($col->evaluate !== '') $evaluates[$col->field] = $col->evaluate;
        }
        if ($evaluates !== []) $this->_applyEvaluates($items, $evaluates);

        $this->_rawItems = array_merge(array_values($items), $this->_rawItems);
        $this->_rows     = array_merge(array_values($this->_normalizeRows($items)), $this->_rows);
        $this->_applyRowDetail();
    }

    // ── Actions ──────────────────────────────────────────────────────────

    /**
     * As ações DA GRADE (página, "Por página", ordenar, filtrar, editar na
     * célula, excluir embutido) têm parâmetros tipados, e o que chega neles vem
     * do navegador. Um id em forma de lista, um nulo ou um texto onde cabe um
     * número faziam o PHP lançar TypeError — erro 500/422 com o detalhe técnico
     * na tela. Aqui a requisição malformada é recusada antes da chamada, com um
     * aviso curto e sem alterar nada.
     *
     * Só os métodos declarados pelo framework: ação escrita na tela do app
     * continua recebendo o que o MadWire mandar, como sempre.
     */
    public function _resolveAndCall(string $method, array $data = []): mixed
    {
        if ($data !== [] && array_is_list($data) && !$this->_actionArgsFit($method, $data)) {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: ' . static::class . '::' . static::_logSafe($method)
                . ' recusado — argumentos fora do tipo esperado (usuario ' . static::_logUser() . ').'
            );
            $this->_skipFullRender = true;

            return \Mad\Ui\MadToast::warning(mad_t('mad.error.bad_request'));
        }

        $refused = $this->_rowActionRefusal($method, $data);
        if ($refused !== null) {
            return $refused;
        }

        // Ação em lote (fw#658): só os marcados que a listagem ainda mostra.
        [$data, $bulkGone, $bulkRefused] = $this->_bulkScopeCall($method, $data);
        if ($bulkRefused !== null) {
            return $bulkRefused;
        }

        // Ação escrita no app: as linhas carregadas antes dela, como o
        // hydrate() sempre fez — ela pode ler o que a grade mostra. Só não
        // carrega quando a tela nem desenha a grade (o último render não a
        // desenhou): ali as linhas não estão na tela de ninguém.
        if ($this->_loadDeferred && !$this->_gridOffView && $this->_isAppMethod($method)) {
            $this->_windowFullLoad = true;
            try {
                $this->loadData();
            } finally {
                $this->_windowFullLoad = false;
            }
        }

        // Marcado que saiu pela regra de seleção: a tela é redesenhada sem ele.
        $quiet = $this->_selRuleOut > 0 ? null : $this->_quietActionProbe($method);
        try {
            $result = parent::_resolveAndCall($method, $data);
        } finally {
            if ($quiet !== null) {
                $this->_quietAction = $this->_quietActionHeld($quiet, $result ?? null);
            }
        }

        if ($bulkGone > 0 && ($result === null || $result instanceof \Mad\Http\MadResponse)) {
            $result = ($result ?? new \Mad\Http\MadResponse())
                ->toast(trans_choice('grid.bulk_dropped', $bulkGone, ['count' => $bulkGone]), 'warning');
        }
        if ($this->_selRuleOut > 0) {
            $result = $this->_selRuleNotice($result);
        }

        // O mount() da tela acabou e o render ainda não começou: o período
        // padrão entra AQUI para o bloco de filtros já desenhar o chip e os
        // campos preenchidos (#339). Semeado no render da grade, ele filtrava
        // mas chegava depois do bloco de filtros.
        if ($method === 'mount' && !$this->_returnPending) {
            $this->_seedDefaultPeriodOnOpen();
            // Os filtros do link da abertura, com ou sem remember-filters (#441).
            $this->_linkFiltersOnOpen(array_is_list($data) ? [] : $data);
            // remember-filters: pelo mesmo motivo, os filtros da última visita
            // entram aqui (o período padrão acima fica por baixo deles).
            $this->_rememberOnOpenFromConfig();
        }

        return $result;
    }

    /**
     * fw#661 — a ação do app desta requisição não mudou nada do que a grade
     * mostra: a tela sai só com as ops da resposta, sem redesenhar (a barra
     * de filtros com o balão aberto e o foco ficam como estão).
     */
    private bool $_quietAction = false;

    /** Cargas de linhas (loadData) nesta requisição. */
    private int $_loadCount = 0;

    /**
     * Retrato antes de uma ação escrita no app — estado da tela, sessão,
     * cargas e gravações no banco — ou null quando a regra não se aplica:
     * método que o framework declara (a tela o sobrescreve e quem o chama
     * conta com o redesenho). A marca "gravou" de cada conexão é zerada para
     * a ação e devolvida depois; conexão com réplica de leitura que já tinha
     * gravado fica como está (a leitura dela seguiria para o servidor de
     * escrita) e a regra não se aplica.
     */
    private function _quietActionProbe(string $method): ?array
    {
        if ($method === 'mount' || !$this->_isAppMethod($method) || method_exists(self::class, $method)) {
            return null;
        }
        try {
            $wrote = [];
            foreach (\Illuminate\Support\Facades\DB::getConnections() as $name => $conn) {
                if ($conn->hasModifiedRecords()) {
                    if ($conn->getRawReadPdo() !== null) {
                        return null;
                    }
                    $wrote[] = $name;
                }
            }
            $probe = [serialize($this->_getState()), serialize(session()->all()), $this->_loadCount, $wrote];
            foreach ($wrote as $name) {
                \Illuminate\Support\Facades\DB::connection($name)->setRecordModificationState(false);
            }

            return $probe;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** A ação devolveu ops e nada do retrato mudou (nem gravou no banco)? */
    private function _quietActionHeld(array $probe, mixed $result): bool
    {
        $wrote = false;
        foreach (\Illuminate\Support\Facades\DB::getConnections() as $name => $conn) {
            $wrote = $wrote || $conn->hasModifiedRecords();
            if (in_array($name, $probe[3], true)) {
                $conn->recordsHaveBeenModified();
            }
        }
        if ($wrote || !$result instanceof \Mad\Http\MadResponse || $result->getOps() === [] || $this->_loadCount !== $probe[2]) {
            return false;
        }
        try {
            return serialize($this->_getState()) === $probe[0] && serialize(session()->all()) === $probe[1];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * `exportMeta` só serve à exportação e nenhuma parte da tela o desenha; o
     * render o refaz a cada requisição — com o texto digitado no balão do
     * filtro ainda sem Aplicar, inclusive. Mudança nele não redesenha a tela
     * (fw#661).
     */
    public function _stateOnlyProps(): array
    {
        return ['exportMeta'];
    }

    /** Uma ação em lote da tela chama este método? (o "Visível para" da linha não vale para ela) */
    private function _bulkCalls(string $method): bool
    {
        if (!$this->selectable) {
            return false;
        }
        foreach ($this->bulkActions as $b) {
            if (is_array($b) && ($b['preset'] ?? '') === '' && (string) ($b['method'] ?? '') === $method
                && ($b['when'] ?? true) !== false) {
                return true;
            }
        }

        return false;
    }

    /** O método foi escrito no app (não no framework)? `__call` do MadGrid conta como framework. */
    private function _isAppMethod(string $method): bool
    {
        if (!method_exists($this, $method)) {
            return false;
        }
        $owner = (new \ReflectionMethod($this, $method))->getDeclaringClass()->getName();

        return !str_starts_with($owner, 'Mad\\');
    }

    /**
     * A ação de linha chamada vale para ESTA linha?
     *
     * As condições do `<mad-act>` — `display-condition`, `when-*` (exibir) e
     * `disabled-*` — só escondiam ou desabilitavam o botão: uma requisição
     * montada à mão (ou o clique numa tela aberta antes de a linha mudar)
     * rodava a ação na linha mesmo assim. Aqui elas são avaliadas de novo,
     * como no Excluir embutido ({@see _gridDeleteAllowedFor()}): mesma ação,
     * mesma linha, com o registro como está AGORA, buscado pela consulta da
     * listagem. Basta uma das ações com esse método (na linha ou num grupo)
     * aparecer habilitada.
     *
     * Ação sem condição, chamada sem id, ou listagem onde não dá para achar a
     * linha (`query()` próprio com `id-field` fora da chave) seguem como antes.
     *
     * @return mixed null = pode chamar; senão, a resposta da recusa
     */
    protected function _rowActionRefusal(string $method, array $data): mixed
    {
        $acts = $this->_rowActionsCalling($method);

        // "Visível para" (fórum #526): a ação que nenhuma das tags com esse
        // método libera para o usuário logado não roda — com ou sem id, e
        // também no Excluir embutido. Esconder o botão não bastava: o método
        // é público. Uma ação em lote com o mesmo método segue valendo (é
        // outro botão, com a regra dele).
        $allowed = array_values(array_filter($acts, static fn (GridAction $a): bool => $a->audienceAllows()));
        if ($acts !== [] && $allowed === [] && !$this->_bulkCalls($method)) {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: ' . static::class . '::' . static::_logSafe($method)
                . ' recusado — "Visível para" da ação não inclui o usuario ' . static::_logUser() . '.'
            );
            $this->_skipFullRender = true;

            return \Mad\Ui\MadToast::warning(mad_t('mad.error.action_not_yours'));
        }
        $acts = $allowed;

        if ($method === 'onMadGridDelete' || $data === [] || !array_is_list($data)
            || !is_scalar($data[0]) || (string) $data[0] === '') {
            return null;
        }
        foreach ($acts as $act) {
            // Uma das ações com o método vale em qualquer linha: nada a conferir.
            if (!$act->hasRowConditions()) {
                return null;
            }
        }
        if ($acts === []) {
            return null;
        }

        $id      = $data[0];
        $found   = false;
        $checked = false;
        $denied  = '';
        foreach ($acts as $act) {
            try {
                [$known, $record] = $this->_actionRowRecord($act->idField ?: 'id', $id);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning(
                    'MadDataGrid: ' . static::class . '::' . static::_logSafe($method)
                    . ' — não deu para conferir a condição da ação na linha: ' . static::_logSafe($e->getMessage())
                );

                return null;
            }
            if (!$known) {
                return null;
            }
            $checked = true;
            if ($record === null) {
                continue;
            }
            $found = true;
            if (static::_rowActionsAllow([$act], $this->_actionRowData($record), $denied)) {
                return null;
            }
        }
        if (!$checked) {
            return null;
        }

        \Illuminate\Support\Facades\Log::warning(
            'MadDataGrid: ' . static::class . '::' . static::_logSafe($method) . ' recusado — '
            . ($found ? 'a condição do <mad-act> não vale para' : 'a listagem não mostra')
            . ' o registro ' . static::_logSafe((string) $id) . ' (usuario ' . static::_logUser() . ').'
        );
        $this->loadData();

        // Recusada pela deny-condition (fw#636): o aviso diz o motivo da regra.
        if ($found && $denied !== '') {
            return \Mad\Ui\MadToast::warning(mad_t('mad.error.action_denied', ['reason' => $denied]));
        }

        return \Mad\Ui\MadToast::warning(mad_t($found ? 'mad.error.action_refused' : 'mad.error.action_gone'));
    }

    /**
     * As ações de linha (fora o Excluir embutido e a navegação) que chamam
     * `$method`: as do config do `<mad-grid>` — o selado ou o do último render
     * — ou, sem config, as de `actions()`/`actionGroups()` escritas à mão.
     *
     * @return list<GridAction>
     */
    protected function _rowActionsCalling(string $method): array
    {
        $dono  = $this->_permOwnerClass();
        $hosts = $this->_actionHosts();
        $acts  = [];

        $config = $this->_bladeGridConfig();
        if ($config === []) {
            $cached = session(static::class . '_dg_cfg');
            $config = is_array($cached) ? $cached : [];
        }
        if (isset($config['actConfigs']) || isset($config['actGroupConfigs'])) {
            foreach (static::_gridActConfigs($config) as $a) {
                if (($a['method'] ?? '') === $method && empty($a['isNav'])) {
                    $acts[] = static::_actFromConfig($a, $dono)?->resolveIn(...$hosts);
                }
            }
        } else {
            $todas = $this->actions();
            foreach ($this->actionGroups() as $grp) {
                if ($grp instanceof GridActionGroup) {
                    array_push($todas, ...array_values($grp->actions));
                }
            }
            foreach ($todas as $act) {
                if ($act instanceof GridAction && $act->method === $method && !$act->isNav) {
                    $acts[] = static::_hostStamp(static::_permStamp($act, $dono), $hosts);
                }
            }
        }

        return array_values(array_filter($acts));
    }

    /**
     * O registro da linha que a ação recebeu, pela consulta da listagem.
     *
     * @return array{0: bool, 1: ?object} [dá para procurar?, o registro ou null]
     */
    private function _actionRowRecord(string $idField, int|string $id): array
    {
        $eloquent = !empty($this->model) && is_subclass_of($this->model, \Illuminate\Database\Eloquent\Model::class);
        if ($eloquent && !$this->_usesSource() && $idField === (new $this->model())->getKeyName()) {
            return [true, $this->_visibleRecord($id)];
        }
        if ((new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() !== self::class
            || (!$eloquent && $this->_sourceBase() === null)) {
            return [false, null];
        }

        $busca = function () use ($idField, $id): ?object {
            $q = $this->_buildQuery();
            $q->where($idField, '=', $id);
            if ($this->searchQuery) {
                ($this->searchQuery)($q);
            }

            return $q->first();
        };

        return [true, $busca() ?? $this->_withoutUserFilters($busca)];
    }

    /** A linha como o render a entrega às condições: `toArray()` + `decorateRow()` + `__record`. */
    private function _actionRowData(object $record): array
    {
        $decorated = $this->decorateRow($record);
        $subject   = is_object($decorated) ? $decorated : $record;
        $row       = method_exists($subject, 'toArray') ? (array) $subject->toArray() : get_object_vars($subject);
        if (is_array($decorated)) {
            $row = $decorated + $row;
        }
        $row['__record'] = $subject;

        return $row;
    }

    /**
     * Alguma das ações aparece habilitada nesta linha? Quando não, `$denied`
     * recebe o motivo da `deny-condition` da primeira que aparece recusada
     * (fw#636) — o aviso da recusa diz o porquê.
     */
    private static function _rowActionsAllow(array $acts, array $row, ?string &$denied = null): bool
    {
        foreach ($acts as $act) {
            if (!$act instanceof GridAction || !$act->isVisible($row)) {
                continue;
            }
            if (!$act->isDisabled($row)) {
                return true;
            }
            if ((string) $denied === '') {
                $denied = $act->denyReason($row);
            }
        }

        return false;
    }

    /** Os argumentos posicionais cabem nos tipos que a ação declara? */
    private function _actionArgsFit(string $method, array $args): bool
    {
        try {
            $ref = new \ReflectionMethod($this, $method);
        } catch (\ReflectionException) {
            return true;   // __call (handler do <mad-grid>): não há assinatura
        }
        if (!str_starts_with($ref->getDeclaringClass()->getName(), 'Mad\\')) {
            return true;
        }
        if (count($args) < $ref->getNumberOfRequiredParameters()) {
            return false;
        }
        foreach ($ref->getParameters() as $i => $param) {
            if ($param->isVariadic() || !array_key_exists($i, $args)) {
                break;
            }
            if (!static::_argFitsType($param->getType(), $args[$i])) {
                return false;
            }
        }

        return true;
    }

    /** Mesma tolerância do PHP sem strict_types: "15" cabe em int, 15 cabe em string. */
    private static function _argFitsType(?\ReflectionType $type, mixed $value): bool
    {
        if ($type === null) {
            return true;
        }
        if ($value === null) {
            return $type->allowsNull();
        }
        if ($type instanceof \ReflectionUnionType) {
            foreach ($type->getTypes() as $t) {
                if (static::_argFitsType($t, $value)) return true;
            }

            return false;
        }
        if (!($type instanceof \ReflectionNamedType) || !$type->isBuiltin()) {
            return true;
        }

        return match ($type->getName()) {
            'int'    => is_int($value) || is_bool($value)
                        || ((is_float($value) || (is_string($value) && is_numeric($value)))
                            && is_finite((float) $value) && (float) $value == floor((float) $value)),
            'float'  => is_int($value) || is_float($value) || is_bool($value) || (is_string($value) && is_numeric($value)),
            'string', 'bool' => is_scalar($value),
            'array'  => is_array($value),
            default  => true,
        };
    }

    public function onPage(int $page): void
    {
        $this->page = max(1, $page);
        $this->loadData();
    }

    public function onSort(string $field): void
    {
        // Segurança: só aceita ordenar por coluna declarada como sortable.
        // Bloqueia injeção via ORDER BY na origem (o $field vem do clique AJAX).
        if (!$this->_isSortableField($field)) {
            return;
        }

        if ($this->sortBy === $field) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy  = $field;
            $this->sortDir = 'asc';
        }
        $this->page = 1;
        $this->loadData();
    }

    /**
     * Verifica se $field é uma coluna declarada como sortable.
     * Whitelist anti-injeção para o ORDER BY: usa exportColConfigs (público,
     * sobrevive ao ciclo AJAX) e cai para _effectiveColumns() quando vazio.
     */
    private function _isSortableField(string $field): bool
    {
        return $this->_sortableColumn($field) !== null;
    }

    /**
     * A coluna ordenável que responde por `$field` — ou null.
     *
     * Devolve a COLUNA (e não só sim/não) porque é ela que diz como ordenar:
     * coluna calculada ordena pela fórmula, não por um nome de coluna. E
     * "declarou `sortable`" não basta: coluna que só existe em PHP (fórmula sem
     * tradução para o banco, saldo acumulado por expressão) não tem ORDER BY
     * possível — a config crua do Blade guarda `sortable` e `evaluate` juntos,
     * e uma requisição com o nome dela derrubava a listagem com erro de SQL.
     */
    private function _sortableColumn(string $field): ?GridColumn
    {
        // Ordenar por `data|day` é ordenar pela COLUNA `data`: o sufixo só diz
        // como a quebra agrupa, não existe como identificador SQL.
        $field = GridRenderHelpers::groupGrainBase($field);
        if ($field === '') {
            return null;
        }

        $configs = $this->_stateColConfigs();
        if (empty($configs)) {
            foreach ($this->_effectiveColumns() as $c) {
                // _effectiveColumns() já passou pelo _normalizeSortable().
                if ($c instanceof GridColumn && $c->sortable && $c->field === $field) {
                    return $c;
                }
            }

            return null;
        }

        foreach ($configs as $c) {
            $cfgField = (string) ($c['field'] ?? '');
            if (is_array($c) && !empty($c['evaluate']) && is_string($c['evaluate'])) {
                $cfgField = GridColumn::ownEvaluateKey($cfgField, $c['evaluate'], is_string($c['label'] ?? null) ? $c['label'] : '') ?? $cfgField;
            }
            if (is_array($c) && !empty($c['sortable']) && $cfgField === $field) {
                $col = static::_colFromConfig($c);

                return $this->_columnHasOrderBy($col) ? $col : null;
            }
        }

        return null;
    }

    /**
     * Existe ORDER BY para esta coluna? Só as que vivem em PHP ficam de fora:
     * saldo acumulado por expressão (o campo é sintético) e coluna calculada
     * cuja fórmula o banco não reproduz (ver _evaluateOrderSql).
     */
    private function _columnHasOrderBy(GridColumn $col): bool
    {
        if ($col->isRunning() && $col->running !== 'self') {
            return false;
        }
        if ($col->evaluate !== '') {
            return $this->_evaluateOrderSql($col->evaluate) !== null;
        }
        // Accessor do Model sem coluna na tabela: o valor só existe em PHP.
        if ($this->_isVirtualField($col->field)) {
            return false;
        }

        return true;
    }

    /**
     * O campo é um accessor do Model que não existe na tabela (fórum #135)?
     *
     * `{nome_formatado}` e `{cliente->nome_formatado}` mostram o valor na
     * célula (a linha é o Model e o accessor dispara), mas não têm coluna para
     * ORDER BY, LIKE ou WHERE — mandá-los para o SQL derrubava a listagem.
     * Accessor com o nome de uma coluna real continua coluna. Fonte por
     * consulta (sourceQuery) ou Query Builder puro: não há Model para
     * perguntar, e a resposta é false.
     *
     * @param mixed $q builder da consulta; null = o $model da listagem
     */
    protected function _isVirtualField(string $field, $q = null): bool
    {
        $model = $this->_fieldModel($q);
        if ($model === null) {
            return false;
        }

        return \Mad\Database\ModelAccessors::virtualPath($model, GridRenderHelpers::groupGrainBase($field));
    }

    /** Model da listagem para perguntar sobre um campo: o do builder, ou o `$model` declarado. */
    private function _fieldModel($q = null): ?\Illuminate\Database\Eloquent\Model
    {
        if ($q !== null) {
            return static::_gridModel($q);
        }
        if (empty($this->model) || $this->_usesSource()) {
            return null;
        }
        try {
            $class = class_exists($this->model)
                ? $this->model
                : \Mad\Form\ModelOptionsLoader::resolveModelClass($this->model);
            if (is_subclass_of($class, \Illuminate\Database\Eloquent\Model::class)) {
                return new $class();
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /**
     * Colunas reais em que o campo calculado filtra e busca, declaradas no
     * accessor com `#[FilterBy('cpf', 'cnpj')]` (fórum #393). Só o accessor do
     * PRÓPRIO Model (sem caminho de relação). Lista vazia = só exibição.
     *
     * @return list<string>
     */
    protected function _virtualFilterColumns(string $field, $q = null): array
    {
        $name = static::_unbrace(GridRenderHelpers::groupGrainBase($field));
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            return [];
        }
        $model = $this->_fieldModel($q);

        return $model === null ? [] : \Mad\Database\ModelAccessors::filterColumns($model, $name);
    }

    /** Campo calculado SEM `#[FilterBy]`: não há WHERE possível (só exibição). */
    protected function _isUnfilterableField(string $field, $q = null): bool
    {
        return $this->_isVirtualField($field, $q) && $this->_virtualFilterColumns($field, $q) === [];
    }

    /**
     * Coluna de accessor sem coluna na tabela não oferece funil — nem o tipado
     * (`filter-type`), nem o legado (`filter`), nem o `<mad-col-filter>`: não
     * há WHERE possível. Vale o campo que o filtro de fato filtraria
     * (`filter-field` aponta para uma coluna real → o funil fica).
     */
    private function _dropVirtualFilter(GridColumn $col): void
    {
        // Accessor com `#[FilterBy]` (fórum #393) filtra nas colunas declaradas:
        // o funil fica.
        if ($col->filterKind !== ''
            && $this->_isUnfilterableField($col->filterField !== '' ? $col->filterField : $col->field)) {
            $col->filterKind = '';
        }
        if (($col->filterable || $col->hasFilterPopover) && $this->_isUnfilterableField($col->field)) {
            $col->filterable       = false;
            $col->hasFilterPopover = false;
        }
        if ($col->colFilterToken !== '' && $col->filterKind === ''
            && $this->_isUnfilterableField($col->colFilterField !== '' ? $col->colFilterField : $col->field)) {
            $col->colFilterToken = '';
        }
    }

    /**
     * A fórmula de uma coluna calculada como expressão de ORDER BY sobre a
     * tabela do Model — a mesma tradução do total do rodapé (GridTotalsQuery).
     * null = a fórmula usa algo que o banco não tem (caminho de relação, texto,
     * atributo calculado no Model) ou a listagem não tem Model.
     */
    private function _evaluateOrderSql(string $expr): ?string
    {
        if (array_key_exists($expr, $this->_evaluateSqlMemo)) {
            return $this->_evaluateSqlMemo[$expr];
        }

        $sql = null;
        try {
            if ($this->_usesSource()) {
                // Fonte por consulta: a fórmula lê as colunas da consulta.
                return $this->_evaluateSqlMemo[$expr] = GridTotalsQuery::sourceEvaluateSql(
                    \Illuminate\Support\Facades\DB::connection($this->_db()), $expr
                );
            }
            $class = (!empty($this->model) && !class_exists($this->model))
                ? \Mad\Form\ModelOptionsLoader::resolveModelClass($this->model)
                : $this->model;
            if (is_string($class) && $class !== '' && is_subclass_of($class, \Illuminate\Database\Eloquent\Model::class)) {
                $sql = GridTotalsQuery::evaluateSql(new $class(), $expr);
            }
        } catch (\Throwable) {
            $sql = null;
        }

        return $this->_evaluateSqlMemo[$expr] = $sql;
    }

    /** @var array<string, ?string> fórmula => SQL (ou null), por requisição */
    private array $_evaluateSqlMemo = [];

    /**
     * A coluna `editable` desta grid que responde por `$field` — ou null.
     *
     * Allowlist de ESCRITA do `onInlineSave`, na mesma fonte que a allowlist
     * de ORDER BY (`_isSortableField`) e a de filtro (`_declaredFilter`):
     * `exportColConfigs` (público, viaja no `mad_state`, que é AES-256-GCM
     * autenticado — o cliente não forja) com fallback para
     * `_effectiveColumns()`, que cobre a grid declarada em `columns()` na
     * subclasse e o primeiro render da grid do Blade.
     *
     * Estar NA grid não basta: a coluna precisa ser `editable`. Grid sem
     * coluna alguma (config perdido) recusa tudo — falha FECHADO.
     *
     * Devolve a COLUNA (e não só sim/não) porque é ela que diz o que o valor
     * pode ser: tipo do editor, mínimo, máximo e opções.
     */
    private function _editableColumn(string $field): ?GridColumn
    {
        if ($field === '') {
            return null;
        }

        $configs = $this->_stateColConfigs();
        if (empty($configs)) {
            foreach ($this->_effectiveColumns() as $c) {
                if ($c instanceof GridColumn && $c->editable && $c->field === $field) {
                    return $c;
                }
            }

            return null;
        }

        foreach ($configs as $c) {
            if (is_array($c) && !empty($c['editable']) && ($c['field'] ?? '') === $field) {
                return static::_colFromConfig($c);
            }
        }

        return null;
    }

    /**
     * O registro `$id`, se for uma linha que ESTA listagem mostra.
     *
     * As ações que recebem o id do navegador (editar na célula, excluir) não
     * podem buscar com `find()`: ele alcança qualquer linha da tabela, e o que
     * restringe a listagem a um dono, a uma situação, a uma unidade é a
     * CONSULTA dela — `:filters` do Blade, o `onSearch()`, o filtro por
     * unidade. A busca aqui é essa mesma consulta, mais a chave.
     *
     * Duas passadas: com os filtros que o usuário tem na tela e, se não achar,
     * sem eles. O filtro digitado e ainda não aplicado viaja em toda requisição
     * (`mad:model`) e esconderia da consulta uma linha que continua na tela; e a
     * tela que só lista com filtro preenchido não mostraria nada na segunda. Os
     * filtros do usuário só ESTREITAM a consulta — o recorte fixo vale nas duas.
     *
     * Tela com `query()` próprio monta a consulta por conta: não há como
     * reproduzi-la aqui, e vale o `find()` do Model (escopos globais inclusive).
     */
    protected function _visibleRecord(int|string $id): ?object
    {
        $model = $this->_recordModel();
        if ($model === '' || !is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class)) {
            return null;
        }
        if ((new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() !== self::class) {
            return $model::find($id);
        }
        // Listagem por `sourceQuery()`: a linha tem de estar na consulta dela;
        // gravar/excluir é no model (fw#511).
        if ($this->_usesSource()) {
            return $this->_sourceRow($id) !== null ? $model::find($id) : null;
        }

        return $this->_queryRecord($id)
            ?? $this->_withoutUserFilters(fn () => $this->_queryRecord($id));
    }

    /** A consulta da listagem (a mesma do loadData) restrita a uma chave. */
    private function _queryRecord(int|string $id): ?object
    {
        $q = $this->_buildQuery();
        if (!method_exists($q, 'whereKey')) {
            return null;
        }
        $q->whereKey($id);
        if ($this->searchQuery) {
            ($this->searchQuery)($q);
        }

        return $q->first();
    }

    /**
     * Roda `$fn` com os filtros do USUÁRIO em branco — período, filtros da
     * tela (props e campos do bloco de filtros), busca rápida, filtros de
     * coluna e filtro avançado — e devolve tudo como estava. O que a tela fixa
     * (`:filters`, `onSearch()`, unidade, contexto em `$notFilterProps`) fica.
     */
    private function _withoutUserFilters(callable $fn): mixed
    {
        return $this->_withUserFilterValues(null, $fn);
    }

    /**
     * Roda `$fn` com os filtros do USUÁRIO trocados por `$values` (o retrato
     * de {@see _userFilterValues()}; null = em branco) e devolve tudo como
     * estava. Só as props de filtro do usuário e os campos do bloco de filtros
     * mudam — chave fora delas é ignorada, e prop da tela que o mad:model não
     * pode mudar (contexto travado, ex. a unidade) fica como está nos dois
     * casos: em branco ela alargaria a consulta. O recorte que a tela fixa (`:filters`,
     * `onSearch()`, unidade, `sourceQuery()`, permissão) não passa por aqui:
     * o `_buildQuery()` refaz tudo dele a cada chamada. Valor que a prop não
     * aceita (tela mudou de tipo depois do retrato): roda com os de agora.
     */
    private function _withUserFilterValues(?array $values, callable $fn): mixed
    {
        $saved = [];
        try {
            foreach ($this->_userFilterProps() as $name) {
                if (($values !== null && !array_key_exists($name, $values)) || $this->_lockedFilterProp($name)) {
                    continue;
                }
                $saved[$name] = $this->$name;
                $this->$name  = $values === null ? (is_array($this->$name) ? [] : '') : $values[$name];
            }
        } catch (\Throwable $e) {
            foreach ($saved as $name => $value) {
                $this->$name = $value;
            }

            return $fn();
        }
        $form   = (isset($this->form) && $this->form instanceof \Mad\Form\MadForm) ? $this->form : null;
        $fields = $form?->fields;
        if ($form !== null && is_array($fields)) {
            // As chaves ficam (o onSearch lê `$data->campo`); só os valores mudam.
            // O fill([]) não muda campo nenhum: só descarta o getData() em cache,
            // que ainda traria os valores da primeira passada.
            $form->fields = $values === null
                ? array_map(fn ($v) => is_array($v) ? [] : '', $fields)
                : array_replace($fields, array_intersect_key(is_array($values['__form'] ?? null) ? $values['__form'] : [], $fields));
            // O campo do filtro trancado fica com o valor, como a propriedade.
            $form->fields = array_replace($form->fields, array_intersect_key($fields, $this->_lockedFilterValues()));
            $form->fill([]);
        }

        try {
            return $fn();
        } finally {
            foreach ($saved as $name => $value) {
                $this->$name = $value;
            }
            if ($form !== null && is_array($fields)) {
                $form->fields = $fields;
                $form->fill([]);
            }
        }
    }

    /**
     * Filtro de coluna legado (`filter` / `filter-popover`).
     *
     * O operador NÃO vem do cliente: o thead despacha só {field, value} e o
     * `$op` recebido aqui é o default do JS, não uma escolha declarada. Derivar
     * do servidor é o que faz `filter="select"` gerar `=` em vez de
     * `LIKE '%valor%'` (que casava qualquer registro contendo o valor) e
     * `filter="date"` gerar `whereDate` em vez de `LIKE '%2026-07-28%'`.
     *
     * Mesma whitelist do ORDER BY (`_isSortableField`): coluna que não declarou
     * filtro é ignorada — fecha `onFilter('password_hash', 'a')` em coluna que
     * a grid nunca expôs.
     */
    public function onFilter(string $field, mixed $value, string $op = 'like'): void
    {
        $decl = $this->_declaredFilter($field);
        if ($decl === null) {
            return;
        }

        if (! static::_filterValueIsEmpty($value)) {
            // filter-op-select: o usuário escolhe, mas só dentro da allowlist.
            $this->filters[$field]   = $value;
            $this->filterOps[$field] = $decl['opSelect']
                ? static::_sanitizeOp($op, $decl['op'])
                : $decl['op'];
        } else {
            unset($this->filters[$field]);
            unset($this->filterOps[$field]);
        }
        $this->page = 1;
        $this->loadData();
    }

    public function onClearFilter(string $field): void
    {
        unset($this->filters[$field]);
        unset($this->filterOps[$field]);
        $this->page = 1;
        $this->loadData();
    }

    public function onClearAllFilters(): void
    {
        $this->_forgetRemembered();
        $this->filters    = [];
        $this->filterOps  = [];
        $this->colFilters = [];
        $this->_cfClearRules();
        $this->page       = 1;
        // no-auto-load: limpar volta ao vazio — recarregar aqui dispararia o
        // COUNT(*) sem filtro que a opção existe pra evitar.
        if (!$this->autoLoad) {
            $this->_resetToDeferred();
            return;
        }
        $this->loadData();
    }

    /**
     * MadFiltersTrait::onLimpar — mesmo reset dos filtros, mas num grid
     * no-auto-load termina no estado vazio em vez de applyFiltersChanged().
     */
    public function onLimpar(): void
    {
        // Limpar = como abriu: o campo de filtro com valor padrão volta com ele
        // e a lista filtra por ele (_filterFieldDefault, fórum #520).
        $this->_filterDefaultsAgain = true;
        $this->_forgetRemembered();
        // "Limpar" zera TODOS os filtros da tela — as condições do filtro
        // avançado inclusive (as props dele ficam fora da descoberta da trait,
        // que é quem zera o resto).
        $this->_cfClearRules();
        $this->_resetNavigationFilters();
        if ($this->autoLoad) {
            $this->_traitOnLimpar();
            return;
        }
        $this->_seedDefaultPeriod();
        foreach ($this->_clientFilterProps() as $name) {
            $this->_writeFilter($name, is_array($this->$name) ? [] : '');
        }
        $this->syncFormFields();
        $this->saveFilterSession();
        $this->_resetToDeferred();
        // Limpar = como abriu: com require-filter e o período padrão de volta,
        // a tela carrega nele (sem padrão, volta a pedir os filtros).
        if ($this->requireFilter && $this->_hasUserFilter()) {
            $this->loadData();
        }
    }

    /**
     * Busca rápida, filtros de coluna, ordenação escolhida e seleção: o que o
     * "Limpar" sempre zerou do estado da grade. Antes isso acontecia por
     * acidente — a descoberta da trait tomava TODA prop pública da grade por
     * filtro e zerava junto a config (filtro fixo, colunas, ações em lote), que
     * só voltava porque o render do Blade a reaplicava. A descoberta agora só
     * enxerga os filtros da tela; estes continuam sendo zerados aqui.
     */
    protected function _resetNavigationFilters(): void
    {
        $this->search     = '';
        $this->filters    = [];
        $this->filterOps  = [];
        $this->colFilters = [];
        $this->sortBy     = '';
        $this->sortDir    = '';
        $this->selection  = [];
    }

    /**
     * MadFilterable — filtros ativos da tela + condições do filtro avançado.
     * (O badge "Filtros (N)" de botões manuais conta as duas coisas.)
     */
    public function totalActiveFilters(): int
    {
        return $this->_traitTotalActiveFilters() + count($this->_cfActiveRules());
    }

    /**
     * Descoberta de props-filtro da MadFiltersTrait SEM as props do filtro
     * avançado. Elas são public array/string (a trait as trataria como filtro
     * de tela): o hydrate por request/params sobrescreveria as defs com
     * `?customFilterDefs=x`, o `syncFormFields` as copiaria pro MadForm (estado
     * inflado) e o `applyAutoFiltersToQuery` as veria como coluna.
     */
    protected function discoverFilterProps(): array
    {
        return array_values(array_diff($this->_traitDiscoverFilterProps(), self::CUSTOM_FILTER_PROPS));
    }

    /**
     * Declaração de filtro da coluna `$field`, ou null se ela não declarou uma.
     *
     * Espelha `_isSortableField`: lê `exportColConfigs` (público, sobrevive ao
     * ciclo AJAX) e cai para `_effectiveColumns()` quando vazio.
     *
     * @return array{op: string, opSelect: bool}|null
     */
    private function _declaredFilter(string $field): ?array
    {
        if ($field === '') {
            return null;
        }

        $configs = $this->_stateColConfigs();
        if (empty($configs)) {
            $configs = array_map(
                fn($c) => [
                    'field'          => $c->field,
                    'filterable'     => $c->filterable,
                    'filterType'     => $c->filterType,
                    'filterPopover'  => $c->hasFilterPopover ? '__default__' : '',
                    'filterOpSelect' => $c->filterOpSelect,
                ],
                $this->_effectiveColumns()
            );
        }

        foreach ($configs as $c) {
            if (($c['field'] ?? '') !== $field) {
                continue;
            }
            $declared = !empty($c['filterable']) || !empty($c['filterPopover']);
            if (! $declared) {
                continue;
            }
            // Accessor do Model sem coluna: o estado pode trazer o `filter` de
            // antes, mas não há WHERE possível — a não ser que ele declare as
            // colunas com `#[FilterBy]` (fórum #393).
            if ($this->_isUnfilterableField($field)) {
                return null;
            }

            // `filter-op` explícito vence; senão o operador sai do tipo declarado.
            $op = static::_canonicalOp((string) ($c['filterOp'] ?? ''));
            if ($op === '') {
                $op = match ((string) ($c['filterType'] ?? 'text')) {
                    'select' => '=',
                    'date'   => 'date',
                    default  => 'like',
                };
            }

            return ['op' => $op, 'opSelect' => !empty($c['filterOpSelect'])];
        }
        return null;
    }

    /**
     * Filtro de coluna seguro via token criptografado.
     *
     * `$value` é mixed porque range (['de','ate']) e multi (['A','I']) mandam
     * array. Campo e operador saem do token — o cliente manda só o valor.
     */
    public function onColFilter(string $token, mixed $value, string $display = ''): void
    {
        $def = MadStateCrypt::decrypt($token);
        if (!$def || !isset($def['field'])) return;

        $field = $def['field'];
        $kind  = (string) ($def['kind'] ?? '');
        $value = static::_normalizeFilterValue($value, $kind);

        if (! static::_filterValueIsEmpty($value)) {
            $entry = [
                'field'   => $field,
                'op'      => $def['op'] ?? 'like',
                'kind'    => $kind,
                'value'   => $value,
                'display' => $display !== '' ? $display : static::_filterValueLabel($value),
            ];
            if (!empty($def['sub'])) {
                $entry['sub'] = $def['sub'];
            }
            $this->colFilters[$field] = $entry;
        } else {
            unset($this->colFilters[$field]);
        }

        $this->page = 1;
        $this->loadData();
    }

    /**
     * Coage o valor cru do cliente à forma que o `kind` exige.
     *
     * Sem isso um range que chega como string ("2026-01-01,2026-12-31" de um
     * input serializado) ou um multi que chega escalar (um item só) quebrariam
     * `_rangeParts`/`_scalarList` silenciosamente.
     */
    protected static function _normalizeFilterValue(mixed $value, string $kind): mixed
    {
        $isRange = str_ends_with($kind, '-range');

        if ($isRange) {
            if (is_array($value)) {
                [$a, $b] = static::_rangeParts($value);
                return [$a ?? '', $b ?? ''];
            }
            // "a,b" (input serializado) ou escalar solto = só o início.
            $parts = is_string($value) && str_contains($value, ',')
                ? array_map('trim', explode(',', $value, 2))
                : [(string) $value, ''];
            return [$parts[0] ?? '', $parts[1] ?? ''];
        }

        if ($kind === 'multi') {
            if (is_array($value)) return array_values($value);
            if ($value === '' || $value === null) return [];
            // <select multiple> serializado / valor único.
            return is_string($value) && str_contains($value, ',')
                ? array_map('trim', explode(',', $value))
                : [$value];
        }

        // Escalar: array aqui é lixo do cliente, não um valor.
        return is_array($value) ? '' : $value;
    }

    /** Rótulo do chip quando o cliente não mandou um display pronto. */
    protected static function _filterValueLabel(mixed $value): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }
        $parts = array_filter(array_map(
            fn($v) => is_scalar($v) ? (string) $v : '',
            $value
        ), fn($v) => $v !== '');

        return implode(' – ', $parts);
    }

    public function onClearColFilter(string $token): void
    {
        $def = MadStateCrypt::decrypt($token);
        if ($def && isset($def['field'])) {
            unset($this->colFilters[$def['field']]);
        }
        $this->page = 1;
        $this->loadData();
    }

    /** Handler da searchbar embutida do grid (mad-ui.js handleSearch). */
    public function onSearchTerm(string $term): void
    {
        $this->search = trim($term);
        $this->page   = 1;
        $this->loadData();
    }

    public function onPerPage(int $perPage): void
    {
        $this->perPage       = $this->_clampPerPage($perPage);
        $this->perPageLocked = true; // escolha explícita do usuário tem prioridade sobre o per-page do Blade
        $this->page          = 1;
        $this->loadData();
    }

    /**
     * "Por página" que o usuário pode pedir: de 5 até a maior opção do seletor
     * (100) — ou até o que a própria tela declara, quando é mais (relatório com
     * `per-page="500"`). O número vem do navegador: sem teto, uma requisição
     * pedia a tabela inteira numa página só.
     */
    protected function _clampPerPage(int $perPage): int
    {
        return min(max(5, $perPage), $this->_maxPerPage());
    }

    /** Maior "por página" aceito: 100 ou o declarado pela tela (classe / Blade). */
    protected function _maxPerPage(): int
    {
        // O per-page do <mad-grid self> só chega no render; nas ações AJAX
        // vale a cópia da config que o último render deixou na sessão.
        $cfg = $this->_bladeGridConfig();
        if ($cfg === []) {
            $cached = session(static::class . '_dg_cfg');
            $cfg    = is_array($cached) ? $cached : [];
        }
        $declared = (new \ReflectionClass(static::class))->getDefaultProperties()['perPage'] ?? 0;

        return max(100, (int) $declared, (int) ($cfg['perPage'] ?? 0));
    }

    // ── Excluir embutido (<mad-del>) ─────────────────────────────────────

    /**
     * O Excluir do `<mad-del>` numa listagem `<mad-grid self>`.
     *
     * Antes só o `<mad-grid model>` (MadGrid) tinha este método: na listagem o
     * botão aparecia e o clique respondia "Método não permitido". Agora ela
     * exclui como o `<mad-grid model>` — mas só quando o Blade declarou o
     * `<mad-del>` ({@see $gridDeleteDeclared}). O método é público em toda
     * listagem; sem a marca, uma requisição montada à mão excluiria numa tela
     * que nem desenha o botão.
     *
     * A permissão é a de Excluir da tela (ActionVocab: onMadGridDelete →
     * delete), conferida pelo handler antes de chegar aqui.
     *
     * @param int|string $along 1 = quem clicou já confirmou excluir junto o que
     *                          pertence ao registro ({@see _deleteVisibleRow()})
     */
    public function onMadGridDelete(int|string $id, int|string $along = 0): mixed
    {
        if (!$this->gridDeleteDeclared) {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: onMadGridDelete recusado — ' . static::class . ' não declara <mad-del> '
                . '(registro ' . static::_logSafe((string) $id) . ', usuario ' . static::_logUser() . ').'
            );

            return \Mad\Ui\MadToast::danger(mad_t('mad.error.bad_request'));
        }

        return $this->_deleteVisibleRow($id, (string) $along === '1');
    }

    /**
     * Exclui UMA linha que a listagem mostra e diz o que aconteceu — o corpo do
     * Excluir embutido, do `<mad-grid self>` e do `<mad-grid model>` (MadGrid).
     *
     * O id vem do navegador. A busca é pela consulta da própria listagem
     * (_visibleRecord): só se exclui linha que ela mostra — com `find()`, uma
     * requisição com o id de outra pessoa passava por cima do filtro fixo.
     *
     * "Excluído com sucesso" só quando o registro saiu do banco: linha que não
     * está mais na listagem (outra pessoa excluiu, mudou de dono) e exclusão que
     * o Model recusou no evento `deleting` avisam isso, e a listagem recarregada
     * mostra o que ficou.
     *
     * Registro com filhas que o banco exclui junto (`on delete cascade`: as
     * etapas da obra, os itens do contrato): antes de excluir, a tela diz o que
     * vai junto e pede um segundo "Excluir tudo" ($confirmedAlong). Se algo de
     * fora ainda usa o registro, a recusa vem já, sem a pergunta.
     */
    protected function _deleteVisibleRow(int|string $id, bool $confirmedAlong = false): mixed
    {
        $found   = false;
        $deleted = false;
        $blocked = false;   // a linha não tem o Excluir: escondido ou desabilitado pela condição
        $denied  = '';      // o motivo da deny-condition do <mad-del>, quando foi ela (fw#636)
        $target  = null;    // o registro que se tentou excluir: a recusa "em uso" diz quem o usa
        $ask     = null;    // o que vai junto, ainda sem a confirmação
        try {
            $this->_writeConnection()->transaction(function () use ($id, $confirmedAlong, &$found, &$deleted, &$blocked, &$denied, &$target, &$ask) {
                $record = $this->_visibleRecord($id);
                if (!$record) {
                    return;
                }
                $found = true;
                if (!$this->_gridDeleteAllowedFor($record, $denied)) {
                    $blocked = true;
                    return;
                }
                $target = $record;
                // Lixeira (fw#643): marcar não esbarra em quem usa o registro, e
                // o que vai junto vai para a lixeira — a pergunta diz isso.
                $toTrash = \Mad\Ui\MadRecordInUse::isTrashDelete($record);
                if (!$confirmedAlong) {
                    $along = \Mad\Ui\MadRecordInUse::alongWith($record);
                    if ($along !== []) {
                        $ask = [
                            'along' => $along,
                            'inUse' => $toTrash ? null : \Mad\Ui\MadRecordInUse::message($record),
                            'trash' => $toTrash,
                        ];
                        return;
                    }
                }
                // delete() devolve false quando um `deleting` cancela. O estado
                // do registro confirma (um delete() sobrescrito pode não devolver
                // nada): sumiu do banco, ou foi para a lixeira (SoftDeletes).
                $result  = $record->delete();
                $deleted = $result !== false
                    && (!$record->exists || (method_exists($record, 'trashed') && $record->trashed()));
                // "Excluir tudo" confirmado num registro com lixeira: as filhas
                // com lixeira vão junto para a lixeira (fw#643).
                if ($deleted && $confirmedAlong && $toTrash) {
                    \Mad\Ui\MadRecordInUse::trashAlong($record);
                }
            });
        } catch (\Throwable $e) {
            // Erro técnico (ex.: registro em uso — violação de FK) não vai cru
            // pra tela: o toast mostrava o SQL e o caminho do banco. Registro em
            // uso (FK do banco ou guard do Model gerado): a frase diz QUEM o usa.
            $inUse = \Mad\Ui\MadRecordInUse::explain($e, $target);

            return \Mad\Ui\MadUserError::isTechnical($e)
                ? \Mad\Ui\MadToast::danger(\Mad\Ui\MadUserError::message($e, $inUse ?? mad_t('mad.error.delete_failed'), static::class . '::onMadGridDelete'))
                : \Mad\Ui\MadToast::danger($inUse ?? mad_t('mad.ui.delete_error') . $e->getMessage());
        }

        if ($ask !== null) {
            if ($ask['inUse'] !== null) {
                return \Mad\Ui\MadToast::danger($ask['inUse']);
            }

            return \Mad\Ui\MadMessage::confirm(
                mad_t('mad.error.delete_along_title'),
                e(\Mad\Ui\MadRecordInUse::alongMessage($ask['along'], !empty($ask['trash']))),
                $this,
                'trash-2'
            )
                ->button(mad_t('mad.error.delete_along_confirm'), 'onMadGridDelete', [$id, 1], 'destructive')
                ->onCancel(mad_t('mad.error.delete_along_cancel'))
                ->build();
        }

        $this->loadData();
        if (!$found) {
            return \Mad\Ui\MadToast::warning(mad_t('mad.error.delete_gone'));
        }
        if ($blocked) {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: onMadGridDelete recusado — a condição do <mad-del> não vale para o registro '
                . static::_logSafe((string) $id) . ' (' . static::class . ', usuario ' . static::_logUser() . ').'
            );
        }
        if ($blocked && $denied !== '') {
            return \Mad\Ui\MadToast::warning(mad_t('mad.error.delete_denied', ['reason' => $denied]));
        }
        if ($blocked || !$deleted) {
            return \Mad\Ui\MadToast::warning(mad_t('mad.error.delete_refused'));
        }

        return \Mad\Ui\MadToast::success(mad_t('mad.ui.deleted_ok'));
    }

    // ── Duplicar embutido (<mad-act preset="duplicate">, fórum #614) ─────

    /**
     * O "Duplicar" que a tela desenhou: `<mad-act preset="duplicate">` na linha
     * ou num grupo ({@see _gridActConfigs()}).
     *
     * @return list<array<string,mixed>>
     */
    protected static function _gridDuplicateConfigs(array $config): array
    {
        return array_values(array_filter(
            static::_gridActConfigs($config),
            static fn (array $a): bool => ($a['method'] ?? '') === 'onMadGridDuplicate',
        ));
    }

    /** Config compilado da tela: o do Blade ou o último render (como o do Excluir). */
    protected function _gridRowConfig(): array
    {
        $config = $this->_bladeGridConfig();
        if ($config === []) {
            $cached = session(static::class . '_dg_cfg');
            $config = is_array($cached) ? $cached : [];
        }

        return $config;
    }

    /**
     * "Duplicar" da linha (`<mad-act preset="duplicate">`, fórum #614): copia o
     * registro desta linha com as opções do `<mad-bulk-action preset="duplicate">`
     * — mesma cópia, mesma conferência do Model. Permissão: Incluir
     * (ActionVocab: onMadGridDuplicate → insert). A tela tem de ter declarado a
     * ação; uma chamada montada à mão, sem ela, é recusada.
     */
    public function onMadGridDuplicate(int|string $id): mixed
    {
        $dups = static::_gridDuplicateConfigs($this->_gridRowConfig());
        if ($dups === []) {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: onMadGridDuplicate recusado — ' . static::class . ' não declara <mad-act preset="duplicate"> '
                . '(registro ' . static::_logSafe((string) $id) . ', usuario ' . static::_logUser() . ').'
            );

            return \Mad\Ui\MadToast::danger(mad_t('mad.error.bad_request'));
        }
        // A permissão do lote: Incluir (a cópia é um registro novo).
        $perm = $this->_bulkDecision(['preset' => 'duplicate']);
        if ($perm['mode'] !== 'allow') {
            return \Mad\Ui\MadToast::warning($perm['title'] !== '' ? $perm['title'] : mad_t('mad.grid.copy_row_refused'));
        }

        return $this->_duplicateVisibleRow($id, $dups);
    }

    /**
     * Copia UMA linha que a listagem mostra, pela ação de linha que vale para ela
     * (condições do `<mad-act>`, avaliadas de novo com o registro do banco).
     *
     * @param list<array<string,mixed>> $dups configs de "Duplicar" da tela
     */
    protected function _duplicateVisibleRow(int|string $id, array $dups): mixed
    {
        $record = $this->_visibleRecord($id);
        if (!$record) {
            return \Mad\Ui\MadToast::warning(mad_t('mad.grid.copy_form_gone'));
        }

        $dono  = $this->_permOwnerClass();
        $hosts = $this->_actionHosts();
        $row   = $this->_actionRowData($record);
        $cfg   = null;
        $denied = '';
        foreach ($dups as $candidate) {
            $act = static::_actFromConfig($candidate, $dono)?->resolveIn(...$hosts);
            if ($act !== null && static::_rowActionsAllow([$act], $row, $denied)) {
                $cfg = $candidate;
                break;
            }
        }
        if ($cfg === null) {
            return \Mad\Ui\MadToast::warning($denied !== ''
                ? mad_t('mad.grid.copy_row_denied', ['reason' => $denied])
                : mad_t('mad.grid.copy_row_refused'));
        }

        $model = $this->_recordModel();
        $cfg   = ['preset' => 'duplicate'] + $cfg;
        if (!empty($cfg['openForm'])) {
            return $this->_bulkCopyToForm($cfg, [(string) $id], $model);
        }

        $plan = $this->_bulkPlan($cfg, $model);
        if (is_string($plan)) {
            return \Mad\Ui\MadToast::warning($plan);
        }

        $key = (string) $id;
        $res = $this->_bulkDuplicateRun([$key => $record], [$key], $plan);
        $this->loadData();
        if (($res['done'] ?? 0) === 1) {
            return \Mad\Ui\MadToast::success(mad_t('mad.grid.copy_row_done'));
        }
        $why = (string) ($res['fail'][$key] ?? 'refused');
        $msg = match ($why) {
            'gone'    => mad_t('mad.grid.copy_form_gone'),
            'refused' => mad_t('mad.grid.copy_row_refused'),
            'unique'  => mad_t('mad.grid.copy_row_unique'),
            default   => $why,
        };

        return \Mad\Ui\MadToast::warning($msg);
    }

    /**
     * O config compilado do `<mad-grid>` tem o Excluir embutido — na linha
     * (`actConfigs`, já com os `@if` resolvidos) ou num `<mad-action-group>`?
     */
    protected static function _declaresGridDelete(array $config): bool
    {
        return static::_gridDeleteConfigs($config) !== [];
    }

    /**
     * Os `<mad-del>` do config compilado: os da linha e os dos grupos.
     *
     * @return list<array<string,mixed>>
     */
    protected static function _gridDeleteConfigs(array $config): array
    {
        return array_values(array_filter(
            static::_gridActConfigs($config),
            static fn (array $a): bool => ($a['method'] ?? '') === 'onMadGridDelete',
        ));
    }

    /**
     * Todas as ações de linha do config compilado: as da linha e as dos grupos.
     *
     * @return list<array<string,mixed>>
     */
    protected static function _gridActConfigs(array $config): array
    {
        $acoes = (array) ($config['actConfigs'] ?? []);
        foreach ((array) ($config['actGroupConfigs'] ?? []) as $grupo) {
            if (is_array($grupo)) {
                array_push($acoes, ...array_values((array) ($grupo['actions'] ?? [])));
            }
        }

        return array_values(array_filter($acoes, 'is_array'));
    }

    /**
     * O Excluir que a tela desenhou vale para ESTA linha?
     *
     * As condições do `<mad-del>` — `display-condition`, `when-*` (exibir) e
     * `disabled-*` — só escondiam ou desabilitavam o botão: uma requisição
     * montada à mão (ou o clique numa tela aberta antes de a linha mudar)
     * excluía a linha mesmo assim. Aqui elas são avaliadas de novo, como no
     * render — mesma ação, mesma linha (`toArray()` + `decorateRow()` + o
     * registro em `__record`) —, com o registro como está AGORA no banco.
     * Basta um dos `<mad-del>` (na linha ou num grupo) aparecer habilitado.
     *
     * Config: o selado do `<mad-grid model>` (gridConfig) ou o do último render
     * da listagem `<mad-grid self>` (a cópia na sessão, como no manageRow). Sem
     * `<mad-del>` nele — `actions()` escrito à mão, config fora de alcance —
     * nada muda aqui.
     */
    protected function _gridDeleteAllowedFor(object $record, ?string &$denied = null): bool
    {
        $config = $this->_bladeGridConfig();
        if ($config === []) {
            $cached = session(static::class . '_dg_cfg');
            $config = is_array($cached) ? $cached : [];
        }
        $dels = static::_gridDeleteConfigs($config);
        if ($dels === []) {
            return true;
        }

        $dono  = $this->_permOwnerClass();
        $hosts = $this->_actionHosts();

        return static::_rowActionsAllow(
            array_map(fn (array $a) => static::_actFromConfig($a, $dono)?->resolveIn(...$hosts), $dels),
            $this->_actionRowData($record),
            $denied,
        );
    }

    /**
     * Edição na célula: grava UMA coluna de UMA linha.
     *
     * Tudo o que chega aqui vem do navegador — a chave da linha, o nome da
     * coluna e o valor — e a atribuição é direta (`$record->coluna = ...`, que
     * NÃO passa pelo `$fillable` do Model). Então o servidor confere os três:
     *
     *  1. a linha é uma que esta listagem mostra (_visibleRecord);
     *  2. a coluna foi declarada `editable` (_editableColumn);
     *  3. o valor cabe no que a coluna declara — número, mínimo, máximo, uma
     *     das opções, data válida — e na regra do campo em `Model::rules()`.
     *
     * Mínimo, máximo e opções eram conferidos só pelo editor do navegador (e
     * nem por ele: Enter no campo numérico gravava -5 com `edit-min="0"`).
     *
     * Recusa nunca grava: a linha volta do banco (a edição da tela é desfeita)
     * com o motivo na célula e num aviso.
     */
    public function onInlineSave(int|string $id, string $field, mixed $value): \Mad\Http\MadResponse
    {
        $resp = new \Mad\Http\MadResponse();
        if ($this->_recordModel() === '') {
            // Nada a gravar: avisa em vez de deixar o valor novo na célula
            // como se tivesse sido gravado (fw#511).
            return $resp->toast(mad_t('mad.error.cell_not_saved'), 'warning');
        }

        // Só as ops voltam (a linha e o aviso): _skipFullRender faz o handler
        // devolver `partial`, sem o html completo da grade.
        $this->_skipFullRender = true;

        $record = $this->_visibleRecord($id);
        if ($record === null) {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: onInlineSave recusado — registro ' . static::_logSafe((string) $id)
                . ' nao esta na listagem ' . static::class . ' (usuario ' . static::_logUser() . ').'
            );
            // Sem manageRow: redesenhar a linha entregaria um registro que a
            // listagem não mostra.
            return $resp->toast(mad_t('mad.error.row_gone'), 'warning');
        }

        // Allowlist ANTES de qualquer escrita: sem ela, qualquer usuário que
        // alcançasse uma grid gravava QUALQUER coluna da tabela — inclusive
        // `is_admin` ou o hash de senha de outro registro.
        $col    = $this->_editableColumn($field);
        // `field="{estoque}"` (ref rename-safe resolvida no deploy) é a coluna
        // `estoque`; caminho de relação e máscara não são coluna gravável.
        $column = static::_unbrace($field);
        if ($col === null || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: onInlineSave recusado — coluna "' . static::_logSafe($field) . '" nao e editavel em '
                . static::class . ' (registro ' . static::_logSafe((string) $id) . ').'
            );
            // Devolve a linha do banco: a edição otimista da tela é desfeita.
            return $resp->manageRow($id, static::class);
        }

        $error = $this->_inlineValueError($col, $column, $value, $record);
        if ($error === null) {
            try {
                // Chave liga/desliga: grava o valor configurado da coluna
                // ('true'/'false' como booleano), não o texto que veio.
                if ($col->editType === 'switch') {
                    $value = $col->switchStoredValue(strtolower(trim((string) $value)) === strtolower($col->editOn));
                }
                // Transação na conexão DO REGISTRO — a mesma do save() (fórum #433).
                $saved = $record->getConnection()->transaction(
                    function () use ($record, $column, $value) {
                        $record->$column = ($value === '' || $value === null) ? null : $value;

                        return $record->save();
                    }
                );
                // `saving`/`updating` do Model devolvendo false: nada foi gravado.
                if ($saved === false) {
                    $error = mad_t('mad.error.cell_not_saved');
                }
            } catch (\Throwable $e) {
                // Erro técnico (tipo da coluna, índice único) não vai cru pra
                // tela; recusa do próprio Model (exceção de domínio) vai.
                $error = \Mad\Ui\MadUserError::message($e, mad_t('mad.error.save_failed'), static::class . '::onInlineSave');
            }
        }

        // Atualiza apenas a linha editada — sem full re-render da listagem.
        // O manageRow gera highlight + re-init.
        $resp->manageRow($id, static::class);
        if ($error === null) {
            // O rodapé de totais acompanha o valor gravado (a grade não é
            // redesenhada: só as células do total são trocadas).
            if (($totals = $this->_totalsOp()) !== null) {
                $resp->ops[] = $totals;
            }

            return $resp;
        }

        // Motivo na própria célula (mad.js lê `cellError` do manage_row) e no
        // aviso — que é o que aparece na visão em cartões.
        $resp->ops[array_key_last($resp->ops)]['cellError'] = ['col' => $col->fieldKey, 'message' => $error];
        $label = trim(strip_tags((string) $col->label));

        return $resp->toast($label !== '' ? $label . ': ' . $error : $error, 'danger');
    }

    /**
     * `reorder` do config compilado (inline `self` e MadGrid standalone, no
     * mount e no hydrate). Sem order-by declarado, a lista vem na ordem que o
     * usuário montou.
     */
    protected function _applyReorderConfig(array $config): void
    {
        if (!isset($config['reorder']) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $config['reorder'])) {
            return;
        }
        $this->reorder = (string) $config['reorder'];
        if ($this->baseOrder === '') {
            $this->baseOrder   = $this->reorder . ' asc';
            $this->_dataLoaded = false;
        }
    }

    /**
     * A grade deixa arrastar as linhas agora? Com `reorder`, model gravável e
     * sem ordenação escolhida pelo usuário (clique no cabeçalho): numa lista
     * ordenada por outra coluna, a posição arrastada não teria sentido na
     * coluna de ordem. Com quebra por grupo, só quebra por coluna da própria
     * tabela — a ordem vale dentro de cada grupo.
     */
    protected function _reorderActive(): bool
    {
        return $this->reorder !== ''
            && $this->_recordModel() !== ''
            && $this->sortBy === ''
            && $this->_reorderGroupColumns() !== null;
    }

    /**
     * Colunas da quebra que o arrastar respeita (a linha só troca de lugar
     * dentro do seu grupo). null = quebra por relação ou por granularidade
     * (`data|month`): o grupo não é um valor da linha — sem arrastar.
     *
     * @return string[]|null
     */
    protected function _reorderGroupColumns(): ?array
    {
        $fields = $this->_queryGroupFields();
        foreach ($fields as $f) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $f)) {
                return null;
            }
        }

        return $fields;
    }

    /** `reorder` para a view: liga a alça e o arrastar no madDataGrid. */
    protected function _reorderViewData(): array
    {
        return ['reorderActive' => $this->_reorderActive()];
    }

    /**
     * `<mad-grid reorder="ordem">`: grava a nova ordem das linhas da página.
     *
     * Chegam as chaves das linhas da página, na ordem em que o usuário as
     * deixou. Cada uma tem de estar nesta listagem (_visibleRecord) — a chave
     * vem do navegador. Os valores da coluna que essas linhas JÁ tinham são
     * redistribuídos na ordem nova, então a posição delas diante das outras
     * páginas e dos registros filtrados fora não muda. Sem valor ou com valor
     * repetido, numera em sequência a partir do menor (ou da posição da
     * página). Grava pelo Model (eventos e log de alterações valem).
     * Grade agrupada: chegam só as linhas de UM grupo (o navegador não deixa
     * soltar fora dele); linhas de grupos diferentes são recusadas.
     */
    public function onReorder(array $ids = []): \Mad\Http\MadResponse
    {
        $resp = new \Mad\Http\MadResponse();
        $col  = $this->reorder;
        $ids  = array_values(array_unique(array_map('strval', array_filter(
            $ids,
            fn ($v) => is_int($v) || (is_string($v) && $v !== '' && strlen($v) <= 64)
        ))));
        if (!$this->_reorderActive() || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $col)
            || count($ids) < 2 || count($ids) > 1000) {
            $this->loadData();

            return $resp->toast(mad_t('mad.grid.reorder_failed'), 'warning');
        }

        $records = [];
        foreach ($ids as $id) {
            $record = $this->_visibleRecord($id);
            if ($record === null) {
                \Illuminate\Support\Facades\Log::warning(
                    'MadDataGrid: onReorder recusado — registro ' . static::_logSafe($id)
                    . ' nao esta na listagem ' . static::class . ' (usuario ' . static::_logUser() . ').'
                );
                $this->loadData();

                return $resp->toast(mad_t('mad.error.row_gone'), 'warning');
            }
            $records[] = $record;
        }

        foreach ($this->_reorderGroupColumns() ?? [] as $gc) {
            $groups = array_unique(array_map(fn ($r) => (string) $r->getAttribute($gc), $records));
            if (count($groups) > 1) {
                $this->loadData();

                return $resp->toast(mad_t('mad.grid.reorder_failed'), 'warning');
            }
        }

        $current = array_map(fn ($r) => $r->getAttribute($col), $records);
        $nums    = array_values(array_filter($current, 'is_numeric'));
        if (count($nums) === count($current) && count(array_unique(array_map('strval', $nums))) === count($nums)) {
            sort($nums, SORT_NUMERIC);
            $values = $nums;
        } else {
            $start  = $nums !== [] ? (int) floor(min(array_map('floatval', $nums)))
                : (max(1, $this->page) - 1) * max(1, $this->perPage) + 1;
            $values = range($start, $start + count($records) - 1);
        }

        try {
            $this->_writeConnection()->transaction(function () use ($records, $values, $col) {
                foreach ($records as $i => $record) {
                    if ((string) $record->getAttribute($col) === (string) $values[$i]) {
                        continue;
                    }
                    $record->setAttribute($col, $values[$i]);
                    if ($record->save() === false) {
                        throw new \RuntimeException('save() recusado');
                    }
                }
            });
        } catch (\Throwable $e) {
            $this->loadData();

            return $resp->toast(\Mad\Ui\MadUserError::message($e, mad_t('mad.grid.reorder_failed'), static::class . '::onReorder'), 'danger');
        }

        $this->loadData();

        return $resp;
    }

    /**
     * Por que `$value` não pode ir para a coluna — ou null se pode.
     *
     * Vazio é "limpar a célula" (grava NULL) em todo tipo, menos no select de
     * opções fixas, onde só vale o que a lista oferece. Quem diz se a coluna
     * aceita ficar vazia é a regra do campo em `Model::rules()`.
     */
    private function _inlineValueError(GridColumn $col, string $column, mixed $value, object $record): ?string
    {
        if (is_array($value) || is_object($value)) {
            return mad_t('mad.error.cell_invalid');
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        $empty = $value === null || $value === '';

        switch ($col->editType) {
            case 'number':
            case 'numeric':
            case 'money':
            case 'spinner':
                if ($empty) break;
                if (!is_numeric($value)) {
                    return mad_t('mad.error.cell_number');
                }
                $n = (float) $value;
                if ($col->editMin !== null && $n < $col->editMin) {
                    return mad_t('mad.error.cell_min', ['min' => static::_plainNumber($col->editMin)]);
                }
                if ($col->editMax !== null && $n > $col->editMax) {
                    return mad_t('mad.error.cell_max', ['max' => static::_plainNumber($col->editMax)]);
                }
                break;

            case 'select':
                if (!array_key_exists((string) $value, $col->editOpts)) {
                    return mad_t('mad.error.cell_option');
                }
                break;

            case 'dbcombo':
            case 'dbunique-search':
                if (!$empty && !$this->_inlineOptionExists($col, $value)) {
                    return mad_t('mad.error.cell_option');
                }
                break;

            case 'date':
            case 'datetime':
                if (!$empty && !static::_isIsoDate((string) $value)) {
                    return mad_t('mad.error.cell_date');
                }
                break;

            case 'switch':
                // Só o valor de ligado ou o de desligado da coluna (fórum #297).
                if (!in_array(strtolower(trim((string) $value)), [strtolower($col->editOn), strtolower($col->editOff)], true)) {
                    return mad_t('mad.error.cell_option');
                }
                $sw = $col->switchStoredValue(strtolower(trim((string) $value)) === strtolower($col->editOn));

                return $this->_inlineRuleError($col, $column, $sw, $record);
        }

        return $this->_inlineRuleError($col, $column, $empty ? null : $value, $record);
    }

    /**
     * A regra do campo em `Model::rules($id)`, quando o Model a declara — a
     * mesma que o formulário aplica. Só a da coluna editada, com o registro
     * inteiro de contexto (regras que olham outro campo continuam valendo).
     */
    private function _inlineRuleError(GridColumn $col, string $column, mixed $value, object $record): ?string
    {
        $modelClass = get_class($record);
        if (!method_exists($modelClass, 'rules')) {
            return null;
        }

        try {
            $key   = method_exists($record, 'getKey') ? $record->getKey() : null;
            $rules = (new \ReflectionMethod($modelClass, 'rules'))->isStatic()
                ? $modelClass::rules($key)
                : $record->rules($key);
            if (!is_array($rules)) {
                return null;
            }
            // A chave pode vir como 'campo|Rótulo' (mesma convenção do MadForm::validate).
            $rule  = null;
            $label = trim(strip_tags((string) $col->label));
            foreach ($rules as $key => $r) {
                [$name, $keyLabel] = array_pad(explode('|', (string) $key, 2), 2, '');
                if ($name === $column) {
                    $rule  = $r;
                    $label = $label !== '' ? $label : trim($keyLabel);
                    break;
                }
            }
            if ($rule === null) {
                return null;
            }

            $data          = method_exists($record, 'getAttributes') ? (array) $record->getAttributes() : [];
            $data[$column] = $value;
            $errors        = \Mad\Form\MadValidator::validate(
                $data,
                [$column => $rule],
                [],
                [$column => $label !== '' ? $label : $column]
            );

            return $errors === [] ? null : (string) reset($errors);
        } catch (\Throwable $e) {
            // rules() quebrado não pode travar uma edição que o editor aceitou:
            // as conferências da coluna já rodaram. O motivo fica no log.
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: rules() de ' . $modelClass . ' falhou na edicao da celula "' . $column . '": ' . $e->getMessage()
            );

            return null;
        }
    }

    /** O valor é uma das opções que o editor dbcombo/dbunique-search oferece (`edit-filters` inclusive)? */
    private function _inlineOptionExists(GridColumn $col, mixed $value): bool
    {
        if (empty($col->editModel)) {
            return false;
        }

        try {
            $model = class_exists($col->editModel)
                ? $col->editModel
                : \Mad\Form\ModelOptionsLoader::resolveModelClass($col->editModel);
            $q = $model::query();
            if (!empty($col->editFilters)) {
                \Mad\Database\QuerySource::applyArrayFilters($q, $col->editFilters);
            }

            return $q->where($col->editKey ?: 'id', '=', $value)->exists();
        } catch (\Throwable $e) {
            \Mad\Form\OptionsLoadError::report($e, 'edição na grade (conferência da opção)', [
                'field' => (string) $col->field,
                'model' => (string) $col->editModel,
            ]);

            return false;
        }
    }

    /** `Y-m-d`, com hora opcional (`H:i` ou `H:i:s`, separada por espaço ou T) — o que os editores de data mandam. */
    private static function _isIsoDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]([01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?)?$/', trim($value), $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** 0.0 → "0", 2.5 → "2.5": o limite como foi declarado na coluna. */
    private static function _plainNumber(float $n): string
    {
        return $n == (int) $n ? (string) (int) $n : (string) $n;
    }

    /** Texto vindo do navegador que vai para o log: curto e sem quebra de linha. */
    protected static function _logSafe(string $value): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_\-.:{}>]/', '?', substr($value, 0, 64));
    }

    /** Usuário da sessão para o log ("-" sem sessão). */
    protected static function _logUser(): string
    {
        try {
            $quem = function_exists('session') ? session('userid') : null;
        } catch (\Throwable) {
            $quem = null;
        }

        return is_scalar($quem) && $quem !== '' ? (string) $quem : '-';
    }

    /** Força re-render recarregando os dados. */
    public function refresh(): void
    {
        $this->loadData();
    }

    /**
     * Só o rodapé de totais, sem redesenhar a grade. O navegador chama depois
     * que UMA linha mudou sem a listagem recarregar — o formulário em cortina
     * lateral que salva e devolve a linha (manageRow), o Excluir que tira a
     * linha (removeRow) —, para o total não ficar com o valor de antes.
     */
    public function onMadGridTotals(): \Mad\Http\MadResponse
    {
        $this->_skipFullRender = true;
        $resp = new \Mad\Http\MadResponse();
        if (!$this->_isDeferred() && ($op = $this->_totalsOp()) !== null) {
            $resp->ops[] = $op;
        }

        return $resp;
    }

    /**
     * A op `grid_totals`: chave da coluna => conteúdo novo da célula do rodapé
     * (mad.js troca só os `[data-mad-total]` desta grade). null = a listagem
     * não tem total.
     *
     * As linhas em memória numa ação são as do hydrate(), de ANTES do que a
     * ação gravou: recarrega, para a coluna que soma a página (a que o banco
     * não calcula) também sair com o valor novo.
     */
    protected function _totalsOp(): ?array
    {
        $columns = $this->_actionColumns();
        if (!array_filter($columns, fn ($c) => $c instanceof GridColumn && !empty($c->totalFunc))) {
            return null;
        }

        $this->_detectRenderFields($columns);
        $this->loadData();
        if (!$this->_dataLoaded || $this->_tooManyRows > 0) {
            return null;   // filtro obrigatório vazio / relatório que pediu filtro: nada carregado
        }
        $this->_buildRows($columns);

        $totals = $this->_footerTotals($columns);
        $cells  = [];
        foreach ($columns as $col) {
            if ($col instanceof GridColumn && isset($totals[$col->field])) {
                $cells[$col->fieldKey] = static::totalCellHtml($totals[$col->field], !empty($this->_totalsPageOnly[$col->field]));
            }
        }

        return ['op' => 'grid_totals', 'gridKey' => str_replace('\\', '_', static::class), 'totals' => $cells];
    }

    /**
     * Colunas numa AÇÃO: as do `<mad-grid self>` só existem no render — aqui
     * vale a cópia que o último render deixou no estado (exportColConfigs).
     *
     * @return GridColumn[]
     */
    protected function _actionColumns(): array
    {
        $columns = $this->_effectiveColumns();
        if (empty($columns) && !empty($this->exportColConfigs)) {
            $columns = static::_columnsForUser($this->_normalizeFilterTokens($this->_normalizeSortable(
                array_map(fn ($c) => static::_colFromConfig($c), $this->exportColConfigs)
            )));
        }

        return $columns;
    }

    /**
     * Conteúdo de uma célula do rodapé de totais: o número e, quando a coluna
     * soma só a página exibida, o aviso embaixo. Um lugar só — o Blade (render)
     * e a op `grid_totals` (atualização no lugar) escrevem o mesmo HTML.
     */
    public static function totalCellHtml(string $total, bool $pageOnly): string
    {
        if (!$pageOnly) {
            return $total;
        }

        return $total . '<span class="mad-dg-total-scope" title="'
            . htmlspecialchars((string) __('grid.page_total_title'), ENT_QUOTES) . '">'
            . htmlspecialchars((string) __('grid.page_total_hint'), ENT_QUOTES) . '</span>';
    }

    // ── Exportação ──────────────────────────────────────────────────────

    /** HTML customizado para header do PDF (contrato LEGADO — prefira
     *  exportPdfBands). Placeholders: os mesmos de exportPdfBands(). */
    protected function exportPdfHeader(): string { return ''; }

    /** Texto customizado para footer do PDF (contrato LEGADO — prefira
     *  exportPdfBands). Placeholders: {TITLE}, {DATE} */
    protected function exportPdfFooter(): string { return ''; }

    /**
     * Config de bandas do PDF exportado — override gerado pela plataforma
     * (bloco @mad-block:pdf-export-bands). null = sem config de página.
     *
     * Shape: ['header' => ['mode' => 'inherit|custom|none', 'html', 'heightMm'],
     *         'footer' => [idem + 'showPagination'],
     *         'orientation' => 'portrait|landscape',        // opcional
     *         'palette' => ['headerRule' => '#e3e8ef']]      // opcional
     * `orientation`/`palette` ausentes herdam do projeto (pdf-export.json);
     * sem nada, paisagem e a linha azul do cabeçalho padrão.
     * Placeholders no html: {TITLE} {SUBTITLE} {DATE} {PERIOD} {FILTERS}
     * {TOTAL_REGISTER} {APP_NAME} {UNIT_NAME} {USER_NAME} {TENANT_NAME} {LOGO}
     * {LOGO_SMALL} {PAGE_NUM} {PAGE_COUNT} — e os de exportPdfPlaceholders().
     */
    protected function exportPdfBands(): ?array { return null; }

    /**
     * Placeholders PRÓPRIOS da página pras bandas do PDF: `['CNPJ' => '…']` ou
     * `['{CNPJ}' => '…']` (chave com ou sem chaves). Valores são texto puro
     * (escapados na banda). Precedência: página > App\Support\PdfExportPlaceholders
     * ::resolve() (global do app) > built-ins de texto. {LOGO}/{LOGO_SMALL}/
     * {PAGE_NUM}/{PAGE_COUNT} não são sobrescrevíveis.
     *
     * Roda só no export PDF, DENTRO do AJAX do export — só props públicas
     * round-tripam via mad_state; recalcule o que precisar. Escreva fora dos
     * blocos @mad-block (a plataforma reescreve esses).
     */
    protected function exportPdfPlaceholders(): array { return []; }

    /** Fixos do projeto (pdf-export.json) < classe global do app < página; todos normalizados. */
    private function _resolvePdfPlaceholders(): array
    {
        return array_merge(
            MadGridPdfPlaceholders::fromProjectConfig(),
            MadGridPdfPlaceholders::fromGlobalHook(),
            MadGridPdfPlaceholders::normalize($this->exportPdfPlaceholders())
        );
    }

    /**
     * Resolve as bandas efetivas do PDF, POR BANDA, na precedência:
     * página (exportPdfBands) > hooks legados string > global do projeto
     * (MadGridPdfBranding / app/config/pdf-export.json) > default vitrine.
     *
     * A banda do projeto foi desenhada na largura da orientação do PROJETO:
     * página em outra orientação recebe a banda ajustada à largura da folha
     * dela (MadGridPdfBandFit), igual para o motor direto e o Dompdf.
     *
     * @return array{header: string|array, footer: string|array} valores no
     *         formato que MadGridExporter::pdf aceita (band config ou string
     *         legada — o exporter normaliza).
     */
    private function _resolvePdfBands(): array
    {
        $page = $this->exportPdfBands();
        $out  = [];
        $pageOrientation = $this->_resolvePdfPage()['orientation'] ?? null;

        foreach (['header', 'footer'] as $which) {
            $band = null;

            // 1. Config da página (custom/none decidem; inherit cai adiante)
            $p = is_array($page) ? ($page[$which] ?? null) : null;
            if (is_array($p) && in_array($p['mode'] ?? 'inherit', ['custom', 'none'], true)) {
                $band = $p;
            }

            // 2. Ponte legado: hooks string sobrescritos na subclasse
            if ($band === null) {
                $legacy = $which === 'header' ? $this->exportPdfHeader() : $this->exportPdfFooter();
                if ($legacy !== '') {
                    $band = $legacy; // string — exporter aplica a semântica legada
                }
            }

            // 3. Global do projeto (app/config/pdf-export.json)
            if ($band === null) {
                $g = MadGridPdfBranding::band($which);
                if ($g['mode'] === 'custom' && $pageOrientation !== null) {
                    $g['html'] = MadGridPdfBandFit::toOrientation(
                        $g['html'], MadGridPdfBranding::orientation() ?? 'landscape', $pageOrientation
                    );
                }
                if (in_array($g['mode'], ['custom', 'none'], true)) {
                    $band = $g;
                }
            }

            // 4. Default vitrine
            $out[$which] = $band ?? ['mode' => 'default'];
        }

        return $out;
    }

    /**
     * Orientação e paleta do PDF definidas pela PÁGINA (exportPdfBands()).
     * Só o que a página define: projeto e default ficam com o exporter
     * (MadGridExporter::pdfOrientation / pdfPalette).
     *
     * @return array{orientation?: 'portrait'|'landscape', palette?: array}
     */
    private function _resolvePdfPage(): array
    {
        $page = $this->exportPdfBands();
        if (! is_array($page)) {
            return [];
        }

        $out = [];
        $orientation = MadGridPdfBranding::normalizeOrientation($page['orientation'] ?? null);
        if ($orientation !== null) {
            $out['orientation'] = $orientation;
        }
        if (is_array($page['palette'] ?? null)) {
            $out['palette'] = $page['palette'];
        }

        return $out;
    }

    /** Título default da exportação (mesma regra de sempre). */
    private function _defaultExportTitle(): string
    {
        if ($this->exportTitle !== '') {
            return $this->exportTitle;
        }
        $title = trim(static::getTitle());
        if ($title !== '') {
            return $title;
        }
        if ($this->_pageHeaderTitle !== '') {
            return $this->_pageHeaderTitle;
        }

        return static::_humanizedClassTitle();
    }

    /** "EquipamentoList" → "Equipamento"; "OrdemServicoList" → "Ordem Servico". */
    protected static function _humanizedClassTitle(): string
    {
        $base = class_basename(static::class);
        $stem = (string) preg_replace('/(?<=.)(?:Listagem|Lista|List)$/', '', $base);
        $human = trim(\Illuminate\Support\Str::headline($stem));

        return $human !== '' ? $human : $base;
    }

    /**
     * Congela em $exportMeta o que o AJAX de export não consegue recalcular:
     * título/subtítulo/arquivo (atributos do Blade), período e opções de
     * relatório. `filters` NÃO é tocado aqui — quem o preenche é o
     * declareFilterFields() do <mad-dash-filters>, cuja ordem de render varia.
     */
    protected function _fillExportMeta(): void
    {
        $period = $this->reportPeriodLabel();
        // O título aceita {PERIOD} ("Analítico — {PERIOD}"): resolvido aqui, uma
        // vez, para valer igual no header do PDF e no nome do arquivo.
        $sub = fn(string $s): string => $s === '' ? '' : str_replace('{PERIOD}', $period, $s);

        $this->exportMeta = array_merge($this->exportMeta, [
            'title'         => $sub($this->_defaultExportTitle()),
            'filename'      => $sub($this->exportFilename ?: $this->_defaultExportTitle()),
            'subtitle'      => $sub($this->exportSubtitle),
            'period'        => $period,
            'groupBand'     => $this->groupBand,
            'rowDetail'     => $this->rowDetail !== '',
            'rowDetailMask' => $this->rowDetail,
            // `no-export` do Blade só chega no render; o AJAX de export não
            // re-renderiza e veria o default `true`. O exportMeta vai no
            // mad_state criptografado e o cliente não o sobrescreve
            // (_MODEL_STRUCTURAL_BLOCKED).
            'noExport'      => !$this->exportable,
            // csv-delimiter do Blade: mesmo motivo (o AJAX não re-renderiza).
            'csvDelimiter'  => $this->csvDelimiter,
            // export-meta do Blade: idem.
            'metaFormats'   => $this->exportMetaFormats,
        ]);
    }

    /**
     * Exportação desligada na tela (`no-export` ou `$exportable = false`).
     * Esconder o botão não basta: `onExportCSV` & cia. são ações públicas e
     * uma chamada montada à mão exportava assim mesmo.
     */
    protected function _exportBlocked(): bool
    {
        return !$this->exportable || !empty($this->exportMeta['noExport']);
    }

    private function _exportBlockedToast(): \Mad\Http\MadResponse
    {
        $this->skipFullRender();
        return \Mad\Ui\MadToast::danger(mad_t('mad.grid.export_disabled'));
    }

    /**
     * Rótulo do período ativo — o `{PERIOD}` das bandas do PDF.
     * '' quando a tela não tem filtro de período (periodType 'none').
     */
    public function reportPeriodLabel(): string
    {
        switch ($this->getPeriodType()) {
            case 'date-range':
                return $this->_reportRangeLabel($this->dtIni, $this->dtFim);

            case 'preset':
                if ($this->preset === '') return '';
                if ($this->preset === 'custom') {
                    return $this->_reportRangeLabel($this->dtIni, $this->dtFim);
                }
                [$start, $end] = $this->presetRange($this->preset);
                $range = $this->_reportRangeLabel(substr($start, 0, 10), substr($end, 0, 10));
                $label = (string) ($this->getOpcoesPreset()[$this->preset] ?? '');
                if ($range !== '' && $label !== '') {
                    return __('grid.period_label', ['label' => $label, 'range' => $range]);
                }
                return $range !== '' ? $range : $label;

            case 'month-year':
                $mes = $this->mes !== ''
                    ? (string) ($this->getOpcoesMes()[$this->mes] ?? $this->mes)
                    : '';
                return trim($mes . ' ' . $this->ano);
        }

        return '';
    }

    /** "01/01/2026 a 31/01/2026" / "a partir de …" / "até …" / ''. */
    private function _reportRangeLabel(string $ini, string $fim): string
    {
        $a = $this->_reportDateLabel($ini);
        $b = $this->_reportDateLabel($fim);

        if ($a !== '' && $b !== '') return __('grid.period_range', ['from' => $a, 'to' => $b]);
        if ($a !== '')              return __('grid.filter_range_from', ['from' => $a]);
        if ($b !== '')              return __('grid.filter_range_to',   ['to'   => $b]);

        return '';
    }

    /** Data do state (Y-m-d ou d/m/Y) no formato de exibição do locale. */
    private function _reportDateLabel(string $v): string
    {
        $db = static::_normalizeDateToDb($v);
        if ($db === '') return '';
        $dt = \DateTime::createFromFormat('Y-m-d', $db);

        return $dt ? $dt->format(mad_t('mad.tempo.date_format')) : $v;
    }

    /** Carrega todos os registros (sem paginação) respeitando filtros/sort atuais. */
    /** Grid no-auto-load ainda vazio: exportar carregaria a TABELA INTEIRA. */
    private function _deferredExportToast(): \Mad\Http\MadResponse
    {
        $this->skipFullRender();
        return \Mad\Ui\MadToast::warning(__('grid.load_first_export'));
    }

    /**
     * Colunas da exportação: todas as efetivas (evaluate/quebra leem delas) e
     * as visíveis que vão para o arquivo. Restaura antes o que o round-trip
     * AJAX perde (quebra, row-detail, colunas do inline config).
     *
     * @return array{0: GridColumn[], 1: GridColumn[]} [colunas, visíveis]
     */
    private function _prepareExportColumns(array $hiddenColumns): array
    {
        // Restaura a quebra perdida no round-trip AJAX (groupBy/Mask/Total são
        // protegidos; só exportGroupConfig sobrevive no state). ANTES do loadData
        // pra _resolveGroupLabels resolver a máscara já com os dados carregados.
        if (empty($this->groupBy) && !empty($this->exportGroupConfig['by'])) {
            $this->groupBy         = $this->exportGroupConfig['by'];
            $this->groupMask       = $this->exportGroupConfig['mask']  ?? '';
            $this->groupTransform  = $this->exportGroupConfig['transform'] ?? '';
            $this->groupTotal      = (bool)($this->exportGroupConfig['total'] ?? false);
            $this->groupBand       = (string)($this->exportGroupConfig['band'] ?? '');
            $this->groupTotalLabel = (string)($this->exportGroupConfig['totalLabel'] ?? '');
        }
        // row-detail idem: protegida, só o exportMeta a traz de volta.
        if ($this->rowDetail === '' && !empty($this->exportMeta['rowDetailMask'])) {
            $this->rowDetail = (string) $this->exportMeta['rowDetailMask'];
        }

        // Reconstrói colunas a partir do config salvo (AJAX perde _inlineConfig)
        $columns = $this->_effectiveColumns();
        if (empty($columns) && !empty($this->exportColConfigs)) {
            $columns = static::_columnsForUser(static::assignColKeys(array_map(fn($c) => static::_colFromConfig($c), $this->exportColConfigs)));
        }

        // O chooser usa a chave da coluna (fieldKey, inclusive para campos de
        // relacionamento; `__2`… na 2ª coluna do mesmo campo) e
        // guarda a seleção no navegador. O cliente só pode REMOVER colunas —
        // e só as que o seletor oferece (`not-hideable` fica sempre).
        $visibleCols = array_values(array_filter($columns, fn($c) =>
            !$c->hidden && $c->checkDisplay()
            && (!$c->hideable || !in_array($c->colKey(), $hiddenColumns, true))
        ));
        if (empty($visibleCols)) {
            throw new \RuntimeException(__('grid.export_no_columns'));
        }

        return [$columns, $visibleCols];
    }

    /**
     * Texto do `{FILTERS}` da exportação: os filtros da barra (congelados no
     * render) mais os do funil do cabeçalho de cada coluna. Antes o funil era
     * respeitado nas linhas mas não aparecia no texto — o leitor do PDF não
     * sabia que o relatório estava filtrado (#81).
     *
     * Com `$withSearch` a busca rápida (searchbar) entra no fim — ela também
     * recorta as linhas exportadas (fw#631).
     *
     * @param list<GridColumn> $columns
     */
    protected function _exportFiltersText(string $barText, array $columns, bool $withSearch = false): string
    {
        $parts = trim($barText) !== '' ? [trim($barText)] : [];
        foreach ($this->colFilters as $key => $f) {
            $value = $f['value'] ?? null;
            if (static::_filterValueIsEmpty($value)) {
                continue;
            }
            $field = (string) ($f['field'] ?? $key);
            $col   = null;
            foreach ($columns as $c) {
                if (! ($c instanceof GridColumn)) continue;
                $cField = $c->colFilterField ?: $c->field;
                if ($cField === $field || $c->field === $field || GridRenderHelpers::rowDataKey($c->field) === $field) {
                    $col = $c;
                    break;
                }
            }
            $label   = $col ? trim(strip_tags($col->label)) : '';
            $display = $col ? static::_colFilterDisplay($col, $value, (string) ($f['display'] ?? ''), $this->colFilters) : '';
            if ($display === '') {
                $display = trim((string) ($f['display'] ?? '')) ?: trim(static::_filterValueLabel($value));
            }
            if ($display === '') {
                continue;
            }
            $parts[] = ($label !== '' ? $label : $field) . ': ' . $display;
        }
        $term = trim($this->search);
        if ($withSearch && $term !== '') {
            $parts[] = static::_exportText('search', ['term' => $term], 'Busca: :term');
        }

        return implode('  ·  ', $parts);
    }

    /**
     * `export-meta` do Blade / `$exportMetaFormats` normalizado: bool vira
     * 'true'/'false' (o `(string) false` seria '' = "segue o app").
     */
    protected static function _exportMetaDecl(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return strtolower(trim((string) $value));
    }

    /**
     * Os metadados valem para este formato ('xlsx', 'csv', 'pdf')? O que a
     * tela declarou (congelado no render) vence a config do app; sem nada
     * declarado, `mad.export.meta.<formato>` (desligado por padrão).
     */
    protected function _exportMetaOn(string $format): bool
    {
        $decl = static::_exportMetaDecl($this->exportMeta['metaFormats'] ?? $this->exportMetaFormats);
        if ($decl === '') {
            return filter_var(config('mad.export.meta.' . $format, false), FILTER_VALIDATE_BOOL);
        }
        if (in_array($decl, ['all', '*'], true)) {
            return true;
        }
        // Ligado sem dizer o formato: o CSV fica de fora — quem importa o
        // arquivo em outro sistema não pode receber linhas a mais sem pedir.
        if (in_array($decl, ['true', '1', 'yes', 'on'], true)) {
            return $format !== 'csv';
        }
        if (in_array($decl, ['false', '0', 'no', 'none', 'off'], true)) {
            return false;
        }

        return in_array($format, array_map('trim', explode(',', $decl)), true);
    }

    /**
     * Linhas acima da tabela no XLSX/CSV: título, "Gerado em dd/mm/aaaa hh:mm
     * por <usuário>" (fuso do app), "Filtros: …" (barra, funil das colunas e
     * busca rápida; "nenhum" sem filtro) e "Ordenação: <coluna> (<sentido>)"
     * quando o usuário escolheu uma. [] = metadados desligados neste formato.
     *
     * @param list<GridColumn> $columns
     * @return list<string>
     */
    protected function _exportMetaLines(string $format, array $columns): array
    {
        if (!$this->_exportMetaOn($format)) {
            return [];
        }

        $date  = \Illuminate\Support\Carbon::now()->format('d/m/Y H:i');
        $who   = '';
        try {
            $who = trim((string) session('username', ''));
        } catch (\Throwable) {
        }
        $lines = [
            $this->_exportNames()[0],
            $who !== ''
                ? static::_exportText('generated_by', ['date' => $date, 'name' => $who], 'Gerado em :date por :name')
                : static::_exportText('generated_at', ['date' => $date], 'Gerado em :date'),
        ];

        $filters = $this->_exportFiltersText((string) ($this->exportMeta['filters'] ?? ''), $columns, true);
        $lines[] = $filters !== ''
            ? static::_exportText('filters', ['filters' => $filters], 'Filtros: :filters')
            : static::_exportText('filters_none', [], 'Filtros: nenhum');

        if ($this->sortBy !== '') {
            $label = $this->sortBy;
            foreach ($columns as $col) {
                if ($col instanceof GridColumn && ($col->field === $this->sortBy || $col->fieldKey === $this->sortBy)) {
                    $label = trim(strip_tags((string) $col->label)) ?: $this->sortBy;
                    break;
                }
            }
            $dir = strtolower($this->sortDir) === 'desc'
                ? static::_exportText('sort_desc', [], 'decrescente')
                : static::_exportText('sort_asc', [], 'crescente');
            $lines[] = static::_exportText('sort', ['column' => $label, 'dir' => $dir], 'Ordenação: :column (:dir)');
        }

        return $lines;
    }

    /** Texto do catálogo `mad.export.*`, com reserva em português. */
    private static function _exportText(string $key, array $replace, string $fallback): string
    {
        $text = mad_t('mad.export.' . $key, $replace);
        if ($text === 'mad.export.' . $key) {
            $text = $fallback;
            foreach ($replace as $k => $v) {
                $text = str_replace(':' . $k, (string) $v, $text);
            }
        }

        return $text;
    }

    /**
     * Rótulo do valor de um funil de coluna, igual ao chip "Filtros aplicados":
     * filtro tipado sai do mesmo `filterChipLabel` (opção do select, Sim/Não,
     * "de X até Y", nome do registro do dbcombo); o legado usa o texto que o
     * navegador mandou, resolvendo pelo model quando ele é o próprio id.
     */
    private static function _colFilterDisplay(GridColumn $col, mixed $value, string $display, array $colFilters): string
    {
        if ($col->filterKind !== '') {
            $labels = static::_buildFilterCaches([$col], $colFilters)[2][$col->field] ?? [];

            return trim(static::filterChipLabel($col, $value, $labels));
        }
        if (is_scalar($value) && ($display === '' || $display === (string) $value) && $col->filterModel !== '') {
            try {
                $record = $col->filterModel::find($value);
                if ($record !== null) {
                    $df = $col->filterDisplay ?: 'nome';
                    $display = (string) (str_contains($df, '{') ? $record->render($df) : ($record->$df ?? $display));
                }
            } catch (\Throwable) {
            }
        }

        return trim($display);
    }

    /** Separador do CSV: o do Blade, congelado no exportMeta, > prop PHP. */
    private function _csvDelimiter(): string
    {
        return (string) ($this->exportMeta['csvDelimiter'] ?? $this->csvDelimiter);
    }

    /** Título e nome-base do arquivo exportado (exportMeta > props > título da tela). */
    private function _exportNames(): array
    {
        return [
            (string) ($this->exportMeta['title']    ?? '') ?: $this->_defaultExportTitle(),
            (string) ($this->exportMeta['filename'] ?? '') ?: ($this->exportFilename ?: $this->_defaultExportTitle()),
        ];
    }

    private function _loadAllForExport(array $hiddenColumns = []): array
    {
        [$columns, $visibleCols] = $this->_prepareExportColumns($hiddenColumns);

        $savedPage    = $this->page;
        $savedPerPage = $this->perPage;
        $this->page    = 1;
        $this->perPage = 0; // desativa limit/offset
        $this->_detectRenderFields($columns);

        // Carga de export (perPage=0) não é navegação do usuário: gravá-la
        // faria a próxima volta abrir a listagem com TODAS as linhas. Vai em
        // lotes com as colunas da exportação (sem o custo do desenho da tela).
        $this->_returnSnapshotSuspended = true;
        $this->_loadColumns = $columns;
        try {
            $this->loadData();
        } finally {
            $this->_returnSnapshotSuspended = false;
            $this->_loadColumns = null;
        }
        $tooMany = $this->_tooManyRows;

        // No AJAX de export as colunas do `<mad-grid self>` vêm do estado
        // (exportColConfigs), e o loadData() acima não as conhece: monta as
        // linhas de novo com elas — colunas calculadas, campos de relação,
        // saldo acumulado e linha descritiva. Sem isto a coluna calculada saía
        // zerada no PDF.
        if (!empty($this->_rawItems)) {
            $this->_buildRows($columns);
        }

        // Período é recalculado (o state dos filtros round-tripa e é a verdade);
        // `filters` vem congelado do render, que é quando o <mad-dash-filters>
        // declara os campos.
        $meta = $this->exportMeta;
        // Funil do cabeçalho da coluna entra no `{FILTERS}` junto da barra (#81).
        $meta['filters']   = $this->_exportFiltersText((string) ($meta['filters'] ?? ''), $columns, $this->_exportMetaOn('pdf'));
        $meta['period']    = $this->reportPeriodLabel();
        $meta['groupBand'] = $this->groupBand;
        $meta['rowDetail'] = $this->rowDetail !== '';

        $result = [
            'columns'        => $visibleCols,
            'rows'           => $this->_rows,
            'exportTitle'    => $this->_exportNames()[0],
            'exportFilename' => $this->_exportNames()[1],
            'pdfBands'       => $this->_resolvePdfBands(),
            // Total geral (rodapé): mesmo cálculo do footer da grade viva.
            'grandTotals'    => $this->_computeTotals($visibleCols),
            'report'         => $meta,
            // > 0 = não coube na memória: nenhuma linha, o chamador avisa.
            'tooMany'        => $tooMany,
            // Todas as colunas (com as escondidas): rótulo da ordenação e do
            // funil nos metadados do XLSX/CSV.
            'allColumns'     => $columns,
        ];

        // Agrupamento
        if (!empty($this->groupBy)) {
            $result['groupData'] = $this->_computeGroupData($visibleCols);
        }

        // Coluna sem tipo: o Excel só trata "12.50" como número se a coluna do
        // banco for numérica — um varchar "4555.5555" é texto (fórum #47).
        GridExportSourceTypes::resolve($this->_exportModelClass(), $visibleCols);

        // Restaura estado e força re-load com paginação no próximo render
        $this->page        = $savedPage;
        $this->perPage     = $savedPerPage;
        $this->_dataLoaded = false;
        $this->_rows       = [];
        $this->_rawItems   = [];
        $this->_total      = 0;
        $this->_tooManyRows = 0;
        $this->_rowsBatched = false;

        return $result;
    }

    /**
     * O `onSearch` da tela falhou ao montar a exportação: a consulta saiu
     * fechada (nenhuma linha), e um arquivo vazio pareceria "não há
     * registros". Descarta o arquivo e avisa (fw#628). null = seguiu normal.
     */
    private function _exportSearchFailed(?string $file = null): ?\Mad\Http\MadResponse
    {
        if (!$this->_onSearchFailed) {
            return null;
        }
        if ($file !== null && $file !== '' && is_file($file)) {
            @unlink($file);
        }
        $this->skipFullRender();
        $msg = mad_t('mad.filters.search_failed_export');

        return \Mad\Ui\MadToast::danger($msg === 'mad.filters.search_failed_export'
            ? 'Não foi possível aplicar os filtros desta tela. Nada foi exportado; avise o administrador.'
            : $msg);
    }

    /** Aviso "listagem grande demais para exportar de uma vez" — sem redesenhar a grid. */
    private function _exportTooManyToast(int $total): \Mad\Http\MadResponse
    {
        $this->skipFullRender();
        $locale = function_exists('app') ? (string) app()->getLocale() : '';
        $n   = number_format($total, 0, '', str_starts_with($locale, 'en') ? ',' : '.');
        $msg = __('grid.export_too_many', ['total' => $n]);

        return \Mad\Ui\MadToast::warning($msg === 'grid.export_too_many'
            ? "Esta listagem tem {$n} registros, mais do que dá para exportar de uma vez. Filtre os registros e tente de novo."
            : $msg);
    }

    /**
     * Model de onde vieram as linhas exportadas: o do 1º item carregado (cobre
     * `query()` sobrescrito que devolve models de outra classe), senão o
     * `$model` declarado. null = linhas de array/query crua — mesmo com
     * `$model` declarado, um alias de join não é coluna da tabela dele.
     */
    private function _exportModelClass(): ?string
    {
        $items = $this->_rawItems;
        $first = is_array($items) && $items !== [] ? reset($items) : null;
        if ($first instanceof \Illuminate\Database\Eloquent\Model) {
            return get_class($first);
        }
        if ($first !== null || empty($this->model)) {
            return null;
        }
        try {
            return class_exists($this->model)
                ? $this->model
                : \Mad\Form\ModelOptionsLoader::resolveModelClass($this->model);
        } catch (\Throwable) {
            return null;
        }
    }

    public function onExportCSV(array $hiddenColumns = []): \Mad\Http\MadResponse
    {
        if ($this->_exportBlocked()) return $this->_exportBlockedToast();
        if ($this->_isDeferred()) return $this->_deferredExportToast();
        $out = $this->_streamExport('csv', $hiddenColumns) ?? $this->_loadedExport('csv', $hiddenColumns);
        if ($failed = $this->_exportSearchFailed($out['file'] ?? null)) return $failed;
        if (isset($out['refused'])) return $out['refused'];
        return $this->_exportDialog($out['file'], __('grid.export_csv'), $out['filename']);
    }

    public function onExportXLSX(array $hiddenColumns = []): \Mad\Http\MadResponse
    {
        if ($this->_exportBlocked()) return $this->_exportBlockedToast();
        if ($this->_isDeferred()) return $this->_deferredExportToast();
        // App que recebeu o framework novo só pelo canal de atualização ainda
        // não tem a biblioteca: aviso em vez de erro 500.
        if (!GridXlsxWriter::available()) {
            $this->skipFullRender();
            return \Mad\Ui\MadToast::danger(GridXlsxWriter::unavailableMessage());
        }
        $out = $this->_streamExport('xlsx', $hiddenColumns) ?? $this->_loadedExport('xlsx', $hiddenColumns);
        if ($failed = $this->_exportSearchFailed($out['file'] ?? null)) return $failed;
        if (isset($out['refused'])) return $out['refused'];
        return $this->_exportDialog($out['file'], __('grid.export_xlsx'), $out['filename']);
    }

    /** Caminho carregado: todas as linhas na memória (grid que não pode ir em fluxo). */
    private function _loadedExport(string $format, array $hiddenColumns): array
    {
        $data = $this->_loadAllForExport($hiddenColumns);
        if ($data['tooMany'] > 0) {
            return ['refused' => $this->_exportTooManyToast($data['tooMany'])];
        }
        $args = [$data['columns'], $data['rows'], $data['exportTitle'], $data['groupData'] ?? [], $data['grandTotals'] ?? []];
        $meta = $this->_exportMetaLines($format, $data['allColumns'] ?? $data['columns']);

        return [
            'file'     => $format === 'xlsx'
                ? MadGridExporter::xlsx(...[...$args, $meta])
                : MadGridExporter::csv(...[...$args, $this->_csvDelimiter(), $meta]),
            'filename' => $data['exportFilename'],
        ];
    }

    // ── Exportação em fluxo (CSV/XLSX) ───────────────────────────────────

    /**
     * Métodos que, sobrescritos pelo app, mudam o que a exportação lê ou
     * calcula. Com qualquer um deles sobrescrito a exportação carrega tudo,
     * como antes — ela precisa passar pelo código do app.
     */
    private const STREAM_EXPORT_HOOKS = [
        'query', '_autoQuery', '_runQuery', 'loadData', '_normalizeRows', '_applyEvaluates',
        '_computeTotals', '_computeTotalsForRows', '_computeGroupData', '_flattenGroups',
        '_resolveGroupLabels', '_postProcessRows', '_applyRunning',
    ];

    /** Linhas por consulta na exportação em fluxo. */
    protected int $exportChunkSize = 5000;

    /**
     * CSV/XLSX lendo o banco em lotes e escrevendo direto no arquivo: a
     * memória não cresce com o número de linhas. Carregar tudo custava
     * ~4,3 MB por mil linhas antes de escrever o primeiro byte — 100 mil
     * linhas não cabiam no limite de memória de nenhum ambiente.
     *
     * Mesmo resultado do caminho carregado e da tela: com quebra, os grupos
     * saem ordenados pela chave (o banco precisa entregar cada grupo inteiro
     * de uma vez) — desde a #445 a tela e o PDF seguem a mesma ordem.
     *
     * @return array{file:string, filename:string}|null null = esta grid não
     *         pode ir em fluxo (model ausente, `query()`/totais do app, saldo
     *         acumulado, quebra sem ORDER BY possível) — use o carregado.
     */
    private function _streamExport(string $format, array $hiddenColumns): ?array
    {
        [$columns, $visibleCols] = $this->_prepareExportColumns($hiddenColumns);
        if (!$this->_canStreamExport($columns)) {
            return null;
        }

        $savedPage    = $this->page;
        $savedPerPage = $this->perPage;
        $this->page    = 1;
        $this->perPage = 0;

        try {
            $this->_detectRenderFields($columns);
            $q = $this->_exportStreamQuery();
            if ($q === null) {
                return null;
            }

            // Tipo da fonte vem do schema — não precisa das linhas. Coluna sem
            // fonte conhecida fica texto (sem as linhas não há como inferir).
            GridExportSourceTypes::resolve(get_class($q->getModel()), $visibleCols);

            [$title, $filename] = $this->_exportNames();
            $meta   = $this->_exportMetaLines($format, $columns);
            $writer = $format === 'xlsx'
                ? GridXlsxWriter::open($visibleCols, $title, $meta)
                : GridCsvWriter::open($visibleCols, $this->_csvDelimiter(), $meta);

            try {
                $totals = $this->_streamExportRows($q, $columns, $visibleCols, $writer);
                $writer->grandTotalRow($totals->rendered(), $totals->raw());
                $file = $writer->finish();
            } catch (\Throwable $e) {
                $writer->abort();
                throw $e;
            }

            return ['file' => $file, 'filename' => $filename];
        } finally {
            // Mesmo reset do _loadAllForExport: o próximo render recarrega paginado.
            $this->page             = $savedPage;
            $this->perPage          = $savedPerPage;
            $this->_dataLoaded      = false;
            $this->_rows            = [];
            $this->_rawItems        = [];
            $this->_total           = 0;
            $this->_groupLabelCache = [];
        }
    }

    /** @param GridColumn[] $columns */
    private function _canStreamExport(array $columns): bool
    {
        if (empty($this->model) || ($this->_filterGateOn() && !$this->_hasUserFilter()) || $this->_keylessModel()) {
            return false;
        }
        foreach (self::STREAM_EXPORT_HOOKS as $method) {
            if ((new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() !== self::class) {
                return false;
            }
        }
        // Saldo acumulado atravessa lotes e quebras — fica no carregado.
        foreach ($columns as $col) {
            if ($col->isRunning()) {
                return false;
            }
        }

        return true;
    }

    /**
     * A mesma consulta da tela (filtros, busca, ordenação, eager-load das
     * chains) — que já traz a chave da quebra na FRENTE da ordenação
     * (_applyGroupOrder), então cada grupo chega inteiro e contíguo — com a
     * chave primária no fim: ler em lotes só é estável com ordem total.
     * null = não dá para ordenar pela quebra.
     */
    private function _exportStreamQuery(): ?\Illuminate\Database\Eloquent\Builder
    {
        $q = $this->_buildQuery();
        if (!$q instanceof \Illuminate\Database\Eloquent\Builder) {
            return null;
        }
        if (!$this->_groupOrdered && $this->_queryGroupFields() !== []) {
            return null;
        }
        if ($this->searchQuery) { ($this->searchQuery)($q); }

        $with = $this->with;
        foreach ($this->_autoWith as $rel) {
            if (!in_array($rel, $with, true) && !array_key_exists($rel, $with)) {
                $with[] = $rel;
            }
        }
        if (!empty($with)) {
            $q->with($with);
        }

        return static::_orderByKeyLast($q);
    }

    /**
     * Direção com que a ordenação atual já ordena a coluna (`asc` se não ordena).
     *
     * @param array<int, array> $orders os `orders` do query builder
     */
    private static function _orderDirectionFor(array $orders, string $col, string $table): string
    {
        foreach ($orders as $o) {
            $c = isset($o['column']) && is_string($o['column']) ? str_replace(['"', '`', '[', ']'], '', $o['column']) : null;
            if ($c === $col || $c === $table . '.' . $col) {
                return strtolower((string) ($o['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
            }
        }

        return 'asc';
    }

    /**
     * Lê em lotes e escreve. Com quebra, guarda só as linhas do grupo de TOPO
     * corrente: o cabeçalho do grupo precisa da contagem e do total antes das
     * linhas. O achatamento é o mesmo `_flattenGroups()` da tela.
     *
     * @param GridColumn[] $columns
     * @param GridColumn[] $visibleCols
     */
    private function _streamExportRows(
        \Illuminate\Database\Eloquent\Builder $q, array $columns, array $visibleCols, GridXlsxWriter|GridCsvWriter $writer
    ): GridTotalsAccumulator {
        $totals    = new GridTotalsAccumulator($visibleCols);
        $evaluates = [];
        foreach ($columns as $col) {
            if ($col->evaluate !== '') {
                $evaluates[$col->field] = $col->evaluate;
            }
        }

        $groupFields = $this->_groupFields();
        $masks       = empty($groupFields) ? [] : $this->_groupMasks($groupFields);
        $groupKey    = null;
        $groupRows   = [];

        $flush = function () use (&$groupRows, $writer, $groupFields, $masks, $visibleCols): void {
            if ($groupRows === []) {
                return;
            }
            $this->_rows            = $groupRows;
            $this->_groupLabelCache = $this->_resolveGroupLabels();
            $writer->groupItems($this->_flattenGroups($groupRows, $groupFields, $masks, 0, $visibleCols));
            $this->_rows = [];
            $groupRows   = [];
        };

        $this->_withExportSnapshot($q, function () use ($q, $evaluates, $totals, $writer, $groupFields, $flush, &$groupKey, &$groupRows): void {
            $q->chunk(max(100, $this->exportChunkSize), function ($models) use ($evaluates, $totals, $writer, $groupFields, $flush, &$groupKey, &$groupRows): void {
                $items = $models->all();
                if (!empty($evaluates)) {
                    $this->_applyEvaluates($items, $evaluates);
                }
                foreach ($this->_normalizeRows($items) as $row) {
                    $totals->add($row);
                    if (empty($groupFields)) {
                        $writer->dataRow($row);
                        continue;
                    }
                    $key = (string) (static::_rowValue($row, $groupFields[0]) ?? '');
                    if ($key !== $groupKey) {
                        $flush();
                        $groupKey = $key;
                    }
                    $groupRows[] = $row;
                }
            });
            $flush();
        });

        return $totals;
    }

    /**
     * Lotes lidos do MESMO instantâneo do banco: sem isto uma linha incluída
     * ou apagada durante a exportação desloca os lotes seguintes — a mesma
     * linha sai duas vezes ou some. Sem READ ONLY e com commit no fim: um
     * observer do app que grave algo durante a leitura segue funcionando.
     */
    private function _withExportSnapshot(\Illuminate\Database\Eloquent\Builder $q, \Closure $run): void
    {
        $conn   = $q->getModel()->getConnection();
        $driver = $conn->getDriverName();
        if ($conn->transactionLevel() > 0 || !in_array($driver, ['pgsql', 'mysql', 'mariadb'], true)) {
            $run();
            return;
        }

        // MySQL: vale para a PRÓXIMA transação. Postgres: primeira instrução DENTRO dela.
        if ($driver !== 'pgsql') {
            $conn->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
        $conn->beginTransaction();
        try {
            if ($driver === 'pgsql') {
                $conn->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            $run();
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }
    }

    // ── Exportação PDF ───────────────────────────────────────────────────

    /**
     * Teto de linhas do PDF. 0 = automático: o que cabe na memória e no tempo
     * que SOBRAM nesta requisição (_pdfRowBudget) — o mesmo sistema gera
     * mais linhas num servidor com 512 MB do que no MadCloud com 128 MB, e
     * menos numa tela que já carregou muita coisa. A tela pode fixar um valor.
     *
     * pdfMaxRows é o teto do PDF (motor direto, Pdf\GridPdfRenderer).
     * pdfHtmlMaxRows é até onde o Dompdf desenha o que o motor não reproduz
     * igual (célula com HTML, largura em calc()…) — ele monta a tabela inteira
     * em memória e cresce mais que linear. Acima dele o PDF sai pelo motor em
     * modo texto: não recusa.
     */
    protected int $pdfMaxRows = 0;
    protected int $pdfHtmlMaxRows = 0;

    public function onExportPDF(array $hiddenColumns = []): \Mad\Http\MadResponse
    {
        if ($this->_exportBlocked()) return $this->_exportBlockedToast();
        if ($this->_isDeferred()) return $this->_deferredExportToast();

        // O teto é decidido ANTES de carregar: carregar 100 mil linhas só para
        // contar já estoura a memória que o teto protege. Vale sempre o do motor
        // direto: o que o Dompdf não aguenta sai pelo motor em modo texto.
        [, $visibleCols] = $this->_prepareExportColumns($hiddenColumns);
        $max    = $this->_pdfRowLimit(true, count($visibleCols));
        $count  = $this->_countForExport();
        if ($count !== null && $count > $max) {
            return $this->_pdfTooManyRowsToast($max, $count);
        }

        $data = $this->_loadAllForExport($hiddenColumns);
        if ($failed = $this->_exportSearchFailed()) {
            return $failed;
        }
        if ($data['tooMany'] > 0) {
            return $this->_exportTooManyToast($data['tooMany']);
        }
        // Sem contagem prévia (query() do app, grid de array): conta carregado.
        $loaded = MadGridExporter::pdfRowCount($data['rows'], $data['groupData'] ?? []);
        if ($count === null && $loaded > $max) {
            return $this->_pdfTooManyRowsToast($max, $loaded);
        }
        // Só o PDF paga o hook do app (CSV/XLSX não têm bandas).
        $report = ($data['report'] ?? []) + $this->_resolvePdfPage();
        $report['placeholders']   = $this->_resolvePdfPlaceholders();
        // Até onde o Dompdf desenha o que o motor não reproduz igual (HTML na
        // célula, badge largo demais…); acima, o exporter usa o modo texto —
        // calculado agora, com a memória que sobrou depois de carregar.
        $report['pdfHtmlMaxRows'] = $this->_pdfRowLimit(false, count($visibleCols));
        try {
            $file = MadGridExporter::pdf(
                $data['columns'], $data['rows'], $data['exportTitle'],
                $data['groupData'] ?? [],
                $data['pdfBands']['header'] ?? '',
                $data['pdfBands']['footer'] ?? '',
                $data['grandTotals'] ?? [],
                $report
            );
        } catch (Pdf\GridPdfRowLimitException $e) {
            return $this->_pdfTooManyRowsToast($e->max, $e->rows);
        }
        return $this->_exportDialog($file, __('grid.export_pdf'), $data['exportFilename']);
    }

    /** Teto efetivo: o fixado pela tela ou o orçamento desta requisição, arredondado para o aviso. */
    private function _pdfRowLimit(bool $direct, int $cols): int
    {
        $fixed = $direct ? $this->pdfMaxRows : $this->pdfHtmlMaxRows;
        if ($fixed > 0) {
            return $fixed;
        }

        return static::_roundDownForHumans(
            static::_pdfRowBudget($direct, $cols, static::_freeMemoryBytes(), static::_maxExecutionSeconds())
        );
    }

    /**
     * Quantas linhas de PDF cabem na memória livre e no tempo de execução.
     * Números medidos (scripts/bench/grid-export-bench.php, 12 colunas):
     *
     *  - motor direto: linear — dados carregados + desenho ≈ 450 bytes por
     *    célula (10 mil linhas = 53 MB acima da base). Conta com 600 bytes e
     *    80% da memória livre, pela folga de texto mais longo. Tempo: ~2.300
     *    linhas/s nesta máquina; produção ~2× mais lenta → 800/s.
     *  - Dompdf: ~80 MB para 100 linhas com quebra, e mais que linear (1 mil
     *    linhas ≈ 700 MB, 2 mil ≈ 2,3 GB) — o teto sobe com a memória elevada
     *    a 0,6. Tempo: ~20 s por mil linhas → 20/s.
     *
     * @param int   $cols       colunas do PDF
     * @param float $freeBytes  memória livre (INF = sem memory_limit)
     * @param int   $maxSeconds tempo máximo da requisição (0 = sem limite)
     */
    protected static function _pdfRowBudget(bool $direct, int $cols, float $freeBytes, int $maxSeconds): int
    {
        $cols = max(1, $cols);

        if ($direct) {
            $byMemory = $freeBytes * 0.8 / ($cols * 600);
            $byTime   = $maxSeconds > 0 ? $maxSeconds * 800 : INF;

            return (int) max(100, min(100000, floor(min($byMemory, $byTime))));
        }

        $byMemory = 100 * (($freeBytes * 0.85) / (80 * 1024 ** 2 * $cols / 12)) ** 0.6;
        $byTime   = $maxSeconds > 0 ? $maxSeconds * 20 : INF;

        return (int) max(25, min(1000, floor(min($byMemory, $byTime))));
    }

    /** Memória que ainda cabe nesta requisição: memory_limit menos o que já está em uso. */
    protected static function _freeMemoryBytes(): float
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') {
            return INF;
        }
        $bytes = (float) $limit * match (strtolower(substr($limit, -1))) {
            'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1,
        };

        return $bytes <= 0 ? INF : max(0.0, $bytes - memory_get_usage(true));
    }

    /** max_execution_time — sob Octane o php.ini fica em 0 e quem corta é o octane.max_execution_time. */
    protected static function _maxExecutionSeconds(): int
    {
        $max = (int) ini_get('max_execution_time');
        if ($max <= 0 && !empty($_SERVER['LARAVEL_OCTANE']) && function_exists('config')) {
            $max = (int) config('octane.max_execution_time', 0);
        }

        return max(0, $max);
    }

    /** 10.912 → 10.000, 229 → 220: o aviso mostra um número redondo e estável. */
    protected static function _roundDownForHumans(int $n): int
    {
        if ($n < 100) {
            return $n;
        }
        $step = 10 ** ((int) floor(log10($n)) - 1);

        return intdiv($n, $step) * $step;
    }

    /** Aviso "linhas demais para PDF" com o tamanho real — sem redesenhar a grid (só o toast). */
    private function _pdfTooManyRowsToast(int $max, int $rows = 0): \Mad\Http\MadResponse
    {
        $this->skipFullRender();
        return \Mad\Ui\MadToast::warning(Pdf\GridPdfRowLimitException::userMessage($max, $rows));
    }

    /**
     * Quantas linhas a exportação vai ler, SEM carregá-las: a mesma consulta
     * da tela (filtros, busca, `onSearch`) num COUNT — o count do _runQuery.
     * null = não dá para saber antes: grid sem model, ou o app sobrescreve a
     * carga (`query()`, `_runQuery`…) e as linhas podem não ser as da consulta.
     */
    private function _countForExport(): ?int
    {
        if ((empty($this->model) && !$this->_usesSource()) || ($this->_filterGateOn() && !$this->_hasUserFilter())) {
            return null;
        }
        foreach (['query', '_autoQuery', '_runQuery', 'loadData'] as $method) {
            if ((new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() !== self::class) {
                return null;
            }
        }
        $q = $this->_buildQuery();
        if (!$q instanceof \Illuminate\Database\Eloquent\Builder && !$q instanceof \Illuminate\Database\Query\Builder) {
            return null;
        }
        $base = $this->_queryBuilder($q);
        $base->orders = null;
        // ORDER BY por subquery (chain) carrega bindings — mesmo cuidado do _runQuery.
        $base->bindings['order'] = [];
        if ($this->searchQuery) { ($this->searchQuery)($q); }

        return (int) $q->count();
    }

    /**
     * Dialog "Exportacao concluida" com botao Baixar e contagem de linhas /
     * tamanho do arquivo. Substitui o auto-download do runtime legado,
     * dando ao usuario controle sobre quando iniciar o download (melhor UX
     * em ambientes com popup-blocker e em mobile).
     */
    protected function _exportDialog(string $file, string $format, string $filename): \Mad\Http\MadResponse
    {
        $ext      = pathinfo($file, PATHINFO_EXTENSION);
        $size     = self::_exportFileSize($file);
        $sizeStr  = self::_humanFileSize($size);
        $safeName = preg_replace('#[\\\\/:*?"<>|]#', '_', $filename) . '.' . $ext;

        // Icone do formato — CSV/Excel/PDF traduzidos, mas o icone e fixo por extensao
        $iconMap = ['csv' => 'file-text', 'xlsx' => 'file-spreadsheet', 'pdf' => 'file-type'];
        $icon    = $iconMap[strtolower($ext)] ?? 'download';

        $message = '<div style="display:flex;align-items:center;gap:12px;">'
                 . '<div style="flex-shrink:0;width:40px;height:40px;border-radius:8px;background:#f1f5f9;'
                 . 'display:flex;align-items:center;justify-content:center;color:#475569;">'
                 . '<i data-lucide="' . htmlspecialchars($icon) . '" style="width:22px;height:22px;"></i>'
                 . '</div>'
                 . '<div style="flex:1;min-width:0;">'
                 . '<div style="font-weight:600;color:#1f2937;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">'
                 . htmlspecialchars($safeName) . '</div>'
                 . '<div style="font-size:12px;color:#6b7280;margin-top:2px;">'
                 . htmlspecialchars($format) . ' · ' . $sizeStr
                 . '</div>'
                 . '</div></div>';

        // Botao de download: cria um <a download> temporario, clica e remove.
        // Aponta pra rota AUTENTICADA mad.grid.export (não pro path cru do FS):
        // o arquivo fica fora do público e a rota devolve 410 se já foi purgado.
        // Forca nome do arquivo amigavel em vez do nome aleatorio do exporter.
        // O export fica amarrado a quem gerou e a esta tela, e o link é
        // assinado e curto (mad-framework#342) — ver GridExportAccess.
        GridExportAccess::grant($file, $this->_permOwnerClass());
        $dlUrl  = GridExportAccess::url($file, $safeName);
        $urlJs  = json_encode($dlUrl, JSON_UNESCAPED_SLASHES);
        $nameJs = json_encode($safeName, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // Antes, pergunta à rota: com o aviso aberto além da validade do link, o
        // navegador só mostrava "falha no download". Sem resposta, baixa direto.
        $expired = json_encode([
            'type'    => 'warning',
            'title'   => $safeName,
            'message' => __('grid.export_expired'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $downloadCb = '()=>{const go=()=>{const a=document.createElement("a");a.href=' . $urlJs
                    . ';a.download=' . $nameJs
                    . ';document.body.appendChild(a);a.click();document.body.removeChild(a);};'
                    . 'fetch(' . $urlJs . ',{method:"HEAD",credentials:"same-origin"})'
                    . '.then(r=>r.status===410?MadDialog.show(' . $expired . '):go(),go);}';

        $opts = json_encode([
            'type'    => 'success',
            'title'   => __('grid.export_success'),
            'message' => $message,
            'icon'    => 'check-circle-2',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $btnDownload = json_encode(__('grid.download'), JSON_UNESCAPED_UNICODE);
        $btnClose    = json_encode(__('grid.close'),    JSON_UNESCAPED_UNICODE);
        $buttons = '[{label:' . $btnDownload . ',type:"primary",callback:' . $downloadCb . '},'
                 . '{label:' . $btnClose . ',type:"secondary",callback:null}]';

        $optsWithBtns = substr($opts, 0, -1) . ',"buttons":' . $buttons . '}';

        return (new \Mad\Http\MadResponse())->script("MadDialog.show({$optsWithBtns})");
    }

    /**
     * Tamanho em bytes do arquivo exportado.
     *
     * O MadGridExporter devolve a CHAVE do disco de scratch
     * (`output/<uniqid>.<ext>`), não um caminho físico: `filesize()` na chave
     * resolvia relativo ao cwd do PHP (public/), não achava nada e o dialog
     * mostrava "0 B" para CSV, XLSX e PDF. Caminho absoluto (override de app
     * que ainda grava fora do scratch) continua aceito.
     */
    protected static function _exportFileSize(string $file): int
    {
        if ($file === '') return 0;

        try {
            if (\Mad\Service\MadScratchStorage::isValidKey($file, 'output')) {
                $disk = \Mad\Service\MadScratchStorage::disk();
                if ($disk->exists($file)) {
                    return (int) $disk->size($file);
                }
            }
        } catch (\Throwable $e) {
            // disco indisponível — cai no caminho físico abaixo
        }

        return is_file($file) ? (int) (@filesize($file) ?: 0) : 0;
    }

    /** Formata bytes em string humana: 12 B / 4.2 KB / 1.8 MB. */
    private static function _humanFileSize(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        $units = ['KB', 'MB', 'GB', 'TB'];
        $v = $bytes / 1024;
        $u = 0;
        while ($v >= 1024 && $u < count($units) - 1) { $v /= 1024; $u++; }
        return number_format($v, $v < 10 ? 2 : 1, ',', '.') . ' ' . $units[$u];
    }

    // ── View ─────────────────────────────────────────────────────────────

    /**
     * Nome da coluna que identifica a linha — a CHAVE do model, nao o literal
     * `id`. Tabela cuja PK tem nome proprio (`codigo`, `matricula`) nao tem
     * coluna `id` na linha: o Blade caia no INDICE do loop, e os botoes de
     * linha (Editar/Excluir) agiam no registro errado.
     *
     * Grid alimentado por array (sem model) continua em `id`.
     */
    protected function rowIdField(): string
    {
        if (empty($this->model)) return 'id';
        try {
            $cls = class_exists($this->model)
                 ? $this->model
                 : \Mad\Form\ModelOptionsLoader::resolveModelClass($this->model);
            if (!$cls || !class_exists($cls)) return 'id';
            $obj = new $cls();
            return method_exists($obj, 'getKeyName') ? (string)$obj->getKeyName() : 'id';
        } catch (\Throwable $e) {
            return 'id';
        }
    }

    /**
     * x-data do menu de uma linha (grupo "..." e ⋮ do actions-inline), na
     * tabela e no cartão (fw#494): a lista abre em posição fixa sob o botão e
     * para dentro da grade — alinhada pela esquerda quando o botão está na
     * metade esquerda dela (coluna de ações à esquerda), senão pela direita.
     * Sem lugar embaixo (última linha perto do fim da tela), abre para cima:
     * a lista se registra em `menu` (x-init) e a altura dela é medida depois
     * de aparecer (fw#495).
     * Vai por `{{ }}` (as aspas viram entidade dentro do atributo).
     */
    public const ROW_MENU_XDATA = "{open:false,menu:null,pos:{top:'0px',side:'right',x:'0px'},"
        . "place(){const r=this.\$refs.btn.getBoundingClientRect(),w=this.\$refs.btn.closest('.mad-dg-wrap'),"
        . "b=w?w.getBoundingClientRect():{left:0,right:window.innerWidth},l=(r.left+r.right)/2<(b.left+b.right)/2;"
        . "this.pos={top:(r.bottom+4)+'px',side:l?'left':'right',x:(l?r.left:window.innerWidth-r.right)+'px'};"
        . "this.\$nextTick(()=>{const h=this.menu?this.menu.offsetHeight:0;"
        . "if(h&&r.bottom+4+h>window.innerHeight&&r.top-4-h>=0)this.pos.top=(r.top-4-h)+'px'})}}";

    /**
     * Literal JS do id da linha, pros `isEditing(id, campo)` / `startEdit(...)`
     * do inline-edit. Inteiro sai cru (saida byte-identica a de sempre); todo
     * o resto vira string JSON — sem isto uma PK de texto chegava no Alpine
     * como `isEditing(ABC-1,…)` (erro de sintaxe) e uma PK numerica com zero a
     * esquerda (`0001`) virava literal OCTAL (1, ou SyntaxError em strict mode).
     *
     * Vai por `{{ }}`: as aspas do JSON precisam virar &quot; dentro do atributo.
     */
    public static function rowIdJs(mixed $rowId): string
    {
        if (is_int($rowId)) return (string)$rowId;
        if (is_string($rowId) && preg_match('/^(?:0|[1-9][0-9]*)$/', $rowId)) return $rowId;
        return json_encode((string)$rowId, JSON_UNESCAPED_UNICODE) ?: '""';
    }

    protected function view(): string|array
    {
        $this->_gridDrawn = true;

        // Volta de formulário: o mount() já carregou a página 1 — restaura o
        // estado guardado e recarrega (grid standalone; o <mad-grid self> faz
        // o mesmo no _renderInlineGrid).
        if ($this->_applyReturnSnapshot() && $this->_autoLoadAllowed()) {
            $this->loadData();
            $this->_afterReturnLoad();
        }
        $this->_loadIfDeferred();
        if ($this->_drawnForRowCount()) {
            throw new RowCountDone();
        }

        $columns = $this->_effectiveColumns();
        $this->_detectRenderFields($columns);

        $colsConfig = static::_colsClientConfig($columns);
        // Relatório grande só leitura: a 1ª janela (MadGridWindow).
        $window = $this->_windowRender($columns);

        return ['components.data-grid', [
            'columns'      => $columns,
            'rows'         => $this->_rows,
            'rowIdField'   => $this->rowIdField(),
            'total'        => $this->_total,
            'totalPages'   => $this->perPage > 0
                                ? (int)ceil($this->_total / $this->perPage)
                                : 1,
            'actions'      => $this->_effectiveActions(),
            'actionGroups' => $this->_effectiveActionGroups(),
            // Nome próprio na view: o contexto da tela achata o gridConfig do
            // <mad-grid model> em variáveis e um 'rowHighlights' cru (sem os
            // métodos resolvidos) passaria por cima destas regras.
            'rowHighlightRules' => $this->_effectiveRowHighlights(),
            'totals'       => $window !== null ? $window['totals'] : $this->_footerTotals($columns),
            'totalsPageOnly' => $window !== null ? [] : $this->_totalsPageOnly,
            'groupData'    => $window !== null ? [] : $this->_computeGroupData($columns),
            'gridWindow'   => $window,
            // Quebra na frente da ordenação: o clique em outra coluna ordena
            // dentro de cada grupo — o cabeçalho diz isso, como no relatório por janelas.
            'sortWithinGroup' => $window === null && $this->_groupOrdered && $this->_windowSortsWithinGroup(),
            'groupBy'      => $this->groupBy,
            'groupTotal'   => $this->groupTotal,
            'groupBand'    => $this->groupBand,
            'searchable'   => $this->searchable,
            'searchValue'  => $this->search,
            'exportable'   => $this->exportable,
            'exportLabel'  => $this->_exportLabelText(),
            'toolbarTitle' => $this->_toolbarTitleText(),
            'permExport'   => $this->_permExportMode(),
            'refreshable'  => $this->refreshable,
            'autoRefreshSeconds' => $this->getAutoRefresh(),
            'deferred'     => $this->_isDeferred(),
            'requireFilter' => $this->_filterGateOn(),
            'filterMissing' => $this->_filterMissing,
            // Relatório que não coube na memória: o texto que pede filtro.
            'tooManyRows'  => $this->_tooManyRows > 0 ? $this->reportTooManyMessage() : '',
            // onSearch da tela falhou: nenhuma linha, e o porquê (fw#628).
            'searchFailed' => $this->_onSearchFailedMessage(),
            'loadButton'   => $this->_showLoadButton(),
            'loadHint'     => $this->_loadHint(),
            'emptyText'    => $this->_emptyText(),
            'sticky'       => $this->sticky,
            'rowClick'     => $this->rowClick,
            'actionSide'   => $this->actionSide,
            'filterOps'    => $this->filterOps,
            'colFilters'   => $this->colFilters,
            // Filtro avançado — [] quando o grid não declarou <mad-custom-filters>.
            'customFilters' => $this->_customFiltersViewData($columns),
            'storageKey'   => str_replace('\\', '_', static::class),
            'gridClass'    => static::class,
            'colsConfig'   => $colsConfig,
            'focusRowId'   => $this->focusRowId,
            'cardView'     => false,
            'cardDefault'  => false,
            'cardBelow'    => 0,
            'cardCols'     => '',
        ] + $this->_selectionViewData() + $this->_rowLookViewData() + $this->_reorderViewData() + $this->_savedViewsViewData() + $this->_rememberViewData() + [
            // <mad-row-expand>: o chevron de cada linha (null = sem coluna). Nome
            // próprio pelo mesmo motivo do rowHighlightRules. Por último: contar
            // abre a tela de dentro, e tudo desta listagem já está lido.
            'rowExpandAction' => $this->_countedRowExpand($this->_rows),
        ]];
    }

    // ── Inline grid (<mad-grid self>) ─────────────────────────────────────

    /**
     * Chamado pelo Blade quando <mad-grid self> é usado dentro de uma view
     * de um MadDataGrid. Aplica a config inline, recarrega dados e retorna
     * o HTML do data-grid para ser embutido na page view.
     *
     * Uso no Blade:
     *   <mad-grid self per-page="15">
     *       <mad-columns> ... </mad-columns>
     *       <mad-actions> ... </mad-actions>
     *   </mad-grid>
     *
     * Uso na view() da subclasse:
     *   protected function view(): string|array
     *   {
     *       return ['minha-view', ['__component' => $this]];
     *   }
     */
    public function _renderInlineGrid(array $config): string
    {
        $this->_inlineConfig = $config;
        $this->_gridDrawn    = true;

        // Cache para renderSingleRow (manageRow) poder reconstruir colunas/ações
        session([static::class . '_dg_cfg' => $config]);

        // A marca do Excluir embutido acompanha o que ESTE render desenha: um
        // <mad-del> dentro de @if que deixou de valer deixa de excluir.
        $this->gridDeleteDeclared = static::_declaresGridDelete($config);

        // Volta de formulário: estado de navegação ANTES de qualquer carga — o
        // config abaixo ainda precisa entrar (model, per-page, filtro avançado)
        // e a carga do fim desta função já usa a página restaurada.
        $returned = $this->_applyReturnSnapshot();
        if (!$returned) {
            $this->_seedDefaultPeriodOnOpen();
        }

        // Propriedades não-serializadas: aplicar sempre (perdidas entre requests AJAX)
        if (array_key_exists('rememberFilters', $config)) $this->rememberFilters = (bool) $config['rememberFilters'];
        if (!empty($config['model']))      $this->model      = $config['model'];
        if (!empty($config['database']))   $this->database   = $config['database'];
        // order-by/:filters declarativos (props públicas — ver baseOrder/baseFilters).
        // Mesma armadilha do per-page: no PRIMEIRO render o loadData() do mount()
        // já rodou antes deste config chegar — se o valor mudou, força recarga.
        // Nos AJAX seguintes a prop sobrevive no state e é igual ao config (no-op).
        if (!empty($config['orderBy']) && $this->baseOrder !== (string) $config['orderBy']) {
            $this->baseOrder   = (string) $config['orderBy'];
            $this->_dataLoaded = false;
        }
        if (!empty($config['filters']) && is_array($config['filters'])
            && $this->baseFilters !== $config['filters']) {
            $this->baseFilters = $config['filters'];
            $this->_dataLoaded = false;
        }
        // :query (closure) NÃO funciona em grid paginado: o estado re-hidrata do
        // mad_state entre AJAX e closure não serializa — era ignorado em silêncio.
        // Loga uma vez por classe e aponta a alternativa declarativa.
        if (!empty($config['queryIgnored'])) {
            static $warned = [];
            if (empty($warned[static::class])) {
                $warned[static::class] = true;
                \Illuminate\Support\Facades\Log::warning(
                    static::class . ': :query em <mad-grid model=...> paginado é ignorado '
                    . '(closure não sobrevive ao AJAX). Use order-by="campo desc" e '
                    . ':filters="[[\'campo\',\'op\',\'valor\']]".'
                );
            }
        }
        if (!empty($config['groupBy'])) {
            $gb = (string)$config['groupBy'];
            $this->groupBy = str_contains($gb, ',')
                ? array_map('trim', explode(',', $gb))
                : $gb;
        }
        // group-mask do Blade (string '{campo}' ou array p/ multi-nível). Sem
        // isto a quebra do <mad-grid self> sempre cai no valor cru do campo.
        if (!empty($config['groupMask'])) $this->groupMask = $config['groupMask'];
        if (!empty($config['groupTransform'])) $this->groupTransform = $config['groupTransform'];
        if (isset($config['groupTotal']))  $this->groupTotal = (bool)$config['groupTotal'];
        if (!empty($config['groupBand']))       $this->groupBand       = (string)$config['groupBand'];
        if (!empty($config['groupTotalLabel'])) $this->groupTotalLabel = (string)$config['groupTotalLabel'];
        // row-detail muda o CONTEÚDO das linhas: se o loadData do mount já
        // rodou sem ele, força recarregar para a máscara ser materializada.
        if (!empty($config['rowDetail']) && $this->rowDetail !== (string)$config['rowDetail']) {
            $this->rowDetail   = (string)$config['rowDetail'];
            $this->_dataLoaded = false;
        }
        // window-rows (fw#569): linhas por janela do relatório grande, 0 = sem
        // janelas nesta tela. Fica no exportMeta (estado): o AJAX da próxima
        // janela decide antes de o Blade chegar. Mudou o tamanho depois do
        // loadData do mount → recarrega com ele.
        if (isset($config['windowRows'])) {
            $windowRows = max(0, (int) $config['windowRows']);
            if ($this->_windowRows() !== $windowRows) {
                $this->_dataLoaded = false;
            }
            $this->exportMeta['windowRows'] = $windowRows;
        }
        // export-title / -subtitle / -filename do Blade vencem a prop PHP: o
        // atributo é o que o editor visual mostra e reescreve.
        if (!empty($config['exportTitle']))    $this->exportTitle    = (string)$config['exportTitle'];
        if (!empty($config['exportFilename'])) $this->exportFilename = (string)$config['exportFilename'];
        if (!empty($config['exportSubtitle'])) $this->exportSubtitle = (string)$config['exportSubtitle'];
        if (isset($config['csvDelimiter']) && $config['csvDelimiter'] !== '') $this->csvDelimiter = (string)$config['csvDelimiter'];
        if (array_key_exists('exportMetaFormats', $config)) {
            $this->exportMetaFormats = static::_exportMetaDecl($config['exportMetaFormats']);
        }

        // Persiste a config de quebra pro AJAX de export (props de grupo são
        // protegidas e o handler de export não re-renderiza o Blade).
        if (!empty($this->groupBy)) {
            $this->exportGroupConfig = [
                'by'         => $this->groupBy,
                'mask'       => $this->groupMask,
                'total'      => $this->groupTotal,
                'band'       => $this->groupBand,
                'totalLabel' => $this->groupTotalLabel,
            ];
            // Só com a opção: o estado de quem não usa fica como era.
            if ($this->_hasGroupTransform()) {
                $this->exportGroupConfig['transform'] = $this->groupTransform;
            }
        }
        if (!empty($config['actionSide'])) $this->actionSide = $config['actionSide'];
        if (isset($config['searchable']))     $this->searchable    = (bool)$config['searchable'];
        if (!empty($config['searchColumns'])) $this->searchColumns = (array)$config['searchColumns'];
        if (isset($config['exportable']))     $this->exportable    = (bool)$config['exportable'];
        if (isset($config['refreshable']))    $this->refreshable   = (bool)$config['refreshable'];
        if (isset($config['sticky']))         $this->sticky        = (bool)$config['sticky'];
        if (isset($config['rowClick']))       $this->rowClick      = (bool)$config['rowClick'];
        // no-auto-load: pública (serializada) — o hydrate() dos AJAX seguintes
        // lê do state; aqui só o primeiro render enxerga o Blade.
        if (isset($config['autoLoad']))       $this->autoLoad      = (bool)$config['autoLoad'];
        $this->_applyReorderConfig($config);
        if (!empty($config['requireFilter'])) {
            $this->requireFilter = true;
            $this->autoLoad      = false;
        }
        // Campo `required` no bloco de filtros: o bloco renderiza ANTES do grid
        // (hoistFiltersOutOfHost) e já registrou $requiredFilters — mesma
        // abertura do require-filter, sem consultar com o obrigatório vazio.
        if ($this->requiredFilters !== []) {
            $this->autoLoad = false;
        }
        if (isset($config['requireFilterFields'])) $this->requireFilterFields = array_values((array)$config['requireFilterFields']);
        // Seleção de linhas: o Blade manda (flag + ações em lote); o state
        // leva ao AJAX — onBulkOpen() resolve o alvo pelo índice sem o Blade.
        if (!empty($config['selectable'])) $this->selectable = true;
        if (isset($config['bulkActions']) && is_array($config['bulkActions'])) {
            $this->bulkActions = static::_normalizeBulkActions($config['bulkActions']);
        }
        if (array_key_exists('keepSelection', $config)) $this->keepSelection = (bool) $config['keepSelection'];
        $this->_applyRowSelectConfig($config);

        // Filtro avançado (<mad-custom-filters>): as defs são a allowlist do que
        // o usuário final filtra, e só nascem aqui (config compilado = confiável).
        // Mesma armadilha do per-page: o loadData() do mount() já rodou antes
        // deste config chegar — se as defs mudaram E há condições no estado,
        // força recarregar. Depois, o filtro padrão do usuário (1ª abertura).
        if ($this->_cfApplyConfig(is_array($config['customFilters'] ?? null) ? $config['customFilters'] : null)) {
            $this->_dataLoaded = false;
        }
        if ($this->_cfApplyDefaultFilter()) {
            $this->_dataLoaded = false;
        }
        // Visão padrão do usuário (1ª abertura, sem filtro no link): vence o
        // filtro avançado padrão, porque a visão já traz as condições dela.
        $this->_applySavedViewsConfig($config);
        $this->_svOnRender();

        // Propriedades de estado: aplicar apenas como default na primeira carga.
        // Se loadData() já rodou (mount/hydrate), preservar o valor serializado.
        // Detecta render fields ANTES de loadData para que _normalizeRows resolva {relacao->campo}
        $columns = $this->_effectiveColumns();
        $this->_detectRenderFields($columns);

        // Salva config de colunas para exportação (serializado no mad_state)
        if (empty($this->exportColConfigs)) {
            $this->exportColConfigs = $config['colConfigs'] ?? [];
        }

        // per-page do Blade é o default autoritativo até o usuário escolher
        // explicitamente outro tamanho via o seletor (onPerPage → perPageLocked).
        // Sem isto, o primeiro render fica preso no default 15: o loadData() do
        // mount() já rodou (_dataLoaded=true) antes deste config chegar, então o
        // antigo guard "if (!_dataLoaded)" pulava a aplicação do per-page="20".
        $declaredPerPage = !empty($config['perPage']) ? (int)$config['perPage'] : 0;
        if ($declaredPerPage > 0 && !$this->perPageLocked && $this->perPage !== $declaredPerPage) {
            $this->perPage     = $declaredPerPage;
            $this->_dataLoaded = false; // força recarregar com o limit/offset corretos
        }

        // require-filter barra a consulta SEM filtro. Na abertura com um filtro
        // já preenchido (o período padrão da tela, o do link, o lembrado) a
        // regra está cumprida: abre carregado, em vez de mostrar o chip do
        // período e pedir o Buscar. Numa ação, quem decide é a própria ação.
        if ($this->_isDeferred() && $this->requireFilter && !$this->_gridHydrated && $this->_hasUserFilter()) {
            $this->loadRequested = true;
            $this->_dataLoaded   = false;
        }

        if ($this->_isDeferred()) {
            // Grid gerado pela plataforma não chama parent::mount(): nenhuma
            // query rodou até aqui. Subclasse manual que chamou parent::mount()
            // já consultou — descarta as linhas pra UI ficar consistente.
            $this->_rows     = [];
            $this->_rawItems = [];
            $this->_total    = 0;
        } elseif (!$this->_dataLoaded) {
            if ($declaredPerPage > 0 && !$this->perPageLocked) {
                $this->perPage = $declaredPerPage;
            }
            $this->loadData();
            if ($returned) {
                $this->_afterReturnLoad();
            }
        } elseif (!$this->_rowsFromInline && $this->_rowsBatched && $this->_window === null && $this->_windowHeld === null) {
            $this->_rebuildBatchedRows($columns);
        } elseif (!$this->_rowsFromInline && !empty($this->_rawItems)) {
            // A carga rodou antes de as colunas do Blade chegarem (mount() da
            // subclasse, ou a consulta de uma ação AJAX): monta as linhas de
            // novo, agora com as colunas calculadas, os campos de relação, o
            // saldo acumulado e os rótulos da quebra — o group-mask do Blade
            // também só chega AQUI.
            $this->_buildRows($columns);
        }
        if ($this->_drawnForRowCount()) {
            return '';
        }
        $colsConfig = static::_colsClientConfig($columns);

        $this->_fillExportMeta();
        // Relatório grande só leitura: a 1ª janela (MadGridWindow).
        $window = $this->_windowRender($columns);

        // display-condition, disabled e transform callbacks que acessam relacoes
        // do registro ($row['__record']->relacao->campo) funcionam via lazy-load
        // do Eloquent — sem necessidade de transacao aberta.
        return MadBlade::render('components.data-grid', [
            'columns'      => $columns,
            'rows'         => $this->_rows,
            'rowIdField'   => $this->rowIdField(),
            'total'        => $this->_total,
            'totalPages'   => $this->perPage > 0
                                ? (int)ceil($this->_total / $this->perPage)
                                : 1,
            'actions'      => $this->_effectiveActions(),
            'actionGroups' => $this->_effectiveActionGroups(),
            // Nome próprio na view: o contexto da tela achata o gridConfig do
            // <mad-grid model> em variáveis e um 'rowHighlights' cru (sem os
            // métodos resolvidos) passaria por cima destas regras.
            'rowHighlightRules' => $this->_effectiveRowHighlights(),
            'totals'       => $window !== null ? $window['totals'] : $this->_footerTotals($columns),
            'totalsPageOnly' => $window !== null ? [] : $this->_totalsPageOnly,
            'groupData'    => $window !== null ? [] : $this->_computeGroupData($columns),
            'gridWindow'   => $window,
            // Quebra na frente da ordenação: o clique em outra coluna ordena
            // dentro de cada grupo — o cabeçalho diz isso, como no relatório por janelas.
            'sortWithinGroup' => $window === null && $this->_groupOrdered && $this->_windowSortsWithinGroup(),
            'groupBy'      => $this->groupBy,
            'groupTotal'   => $this->groupTotal,
            'groupBand'    => $this->groupBand,
            'searchable'   => $this->searchable,
            'searchValue'  => $this->search,
            'exportable'    => $this->exportable,
            'exportLabel'   => $this->_exportLabelText(),
            'toolbarTitle'  => $this->_toolbarTitleText(),
            'permExport'    => $this->_permExportMode(),
            'refreshable'   => $this->refreshable,
            'autoRefreshSeconds' => $this->getAutoRefresh(),
            'deferred'      => $this->_isDeferred(),
            'requireFilter' => $this->_filterGateOn(),
            'filterMissing' => $this->_filterMissing,
            // Relatório que não coube na memória: o texto que pede filtro.
            'tooManyRows'  => $this->_tooManyRows > 0 ? $this->reportTooManyMessage() : '',
            // onSearch da tela falhou: nenhuma linha, e o porquê (fw#628).
            'searchFailed'  => $this->_onSearchFailedMessage(),
            'loadButton'    => $this->_showLoadButton(),
            'loadHint'      => $this->_loadHint(),
            'emptyText'     => $this->_emptyText(),
            'columnChooser' => $this->_inlineConfig['columnChooser'] ?? true,
            'sticky'        => $this->sticky,
            'rowClick'      => $this->rowClick,
            'actionSide'    => $this->actionSide,
            'storageKey'    => str_replace('\\', '_', static::class),
            'gridClass'     => static::class,
            'colsConfig'    => $colsConfig,
            'focusRowId'    => $this->focusRowId,
            // estado de paginação/sort/filtro — necessário pelo template
            'page'         => $this->page,
            'perPage'      => $this->perPage,
            'sortBy'       => $this->sortBy,
            'sortDir'      => $this->sortDir,
            'filters'      => $this->filters,
            'filterOps'    => $this->filterOps,
            'colFilters'   => $this->colFilters,
            // Filtro avançado — [] quando o grid não declarou <mad-custom-filters>.
            'customFilters' => $this->_customFiltersViewData($columns),
            // Card view
            'cardView'     => $this->_inlineConfig['cardView'] ?? false,
            'cardDefault'  => $this->_inlineConfig['cardDefault'] ?? false,
            'cardBelow'    => max(0, (int) ($this->_inlineConfig['cardBelow'] ?? 0)),
            'cardCols'     => $this->_inlineConfig['cardCols'] ?? '',
        ] + $this->_selectionViewData() + $this->_rowLookViewData() + $this->_reorderViewData() + $this->_savedViewsViewData() + $this->_rememberViewData() + [
            // <mad-row-expand>: o chevron de cada linha (null = sem coluna). Nome
            // próprio pelo mesmo motivo do rowHighlightRules. Por último: contar
            // abre a tela de dentro, e tudo desta listagem já está lido.
            'rowExpandAction' => $this->_countedRowExpand($this->_rows),
        ]);
    }

    /**
     * Retorna as colunas efetivas: usa $_inlineConfig se definido via Blade,
     * caso contrário chama columns() da subclasse. Sem as colunas que o
     * usuário logado não recebe ("Visível para", fórum #545): para ele a
     * coluna não existe em nada que a listagem faça.
     */
    protected function _effectiveColumns(): array
    {
        return static::_columnsForUser($this->_declaredColumns());
    }

    /**
     * Tira as colunas com "Visível para" que o usuário logado não recebe
     * (fórum #545). A chave de cada coluna (`colKey`) já foi dada sobre a
     * lista inteira: a da coluna que fica é a mesma para todos.
     *
     * @param  array<int, mixed> $cols
     * @return array<int, mixed>
     */
    public static function _columnsForUser(array $cols): array
    {
        foreach ($cols as $c) {
            if ($c instanceof GridColumn && !$c->audienceAllows()) {
                return array_values(array_filter($cols, fn ($c) => !($c instanceof GridColumn) || $c->audienceAllows()));
            }
        }

        return $cols;
    }

    /**
     * As colunas da tela guardadas no estado (`exportColConfigs`), sem as que
     * o usuário logado não recebe (fórum #545). O estado foi feito no render,
     * talvez para outro usuário: quem decide é o de agora.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function _stateColConfigs(): array
    {
        foreach ($this->exportColConfigs as $c) {
            if (!static::_configAudienceAllows($c)) {
                return array_values(array_filter($this->exportColConfigs, fn ($c) => static::_configAudienceAllows($c)));
            }
        }

        return $this->exportColConfigs;
    }

    /** O usuário logado recebe a coluna desta config? Regra ilegível = não. */
    private static function _configAudienceAllows(mixed $c): bool
    {
        if (!is_array($c) || !array_key_exists('visibleFor', $c) || $c['visibleFor'] === null) {
            return true;
        }
        if (!is_array($c['visibleFor'])) {
            return false;
        }
        $rule = \Mad\Security\VisibleFor::rule($c['visibleFor']['g'] ?? [], $c['visibleFor']['u'] ?? []);

        return $rule === null || \Mad\Security\VisibleFor::allows($rule['g'], $rule['u']);
    }

    /**
     * Campos das colunas que o usuário logado não recebe ("Visível para",
     * fórum #545) e que nenhuma coluna que ele recebe mostra. Vazio = nada a
     * esconder (o caso de quase toda listagem, sem custo de montar colunas
     * além das declaradas).
     *
     * @return array<string, true>
     */
    private function _deniedColumnFields(): array
    {
        $cols = $this->_declaredColumns();
        if ($cols === [] && !empty($this->exportColConfigs)) {
            $cols = array_map(fn ($c) => static::_colFromConfig($c), array_filter($this->exportColConfigs, 'is_array'));
        }
        $denied = $allowed = [];
        foreach ($cols as $c) {
            if (!$c instanceof GridColumn) {
                continue;
            }
            $f = static::_unbrace((string) $c->field);
            if ($f === '') {
                continue;
            }
            if ($c->audienceAllows()) {
                $allowed[$f] = true;
            } else {
                $denied[$f] = true;
            }
        }

        return array_diff_key($denied, $allowed);
    }

    /** As colunas declaradas, para todos os usuários (ver {@see _effectiveColumns()}). */
    private function _declaredColumns(): array
    {
        $cols = $this->_inlineConfig !== null
            ? array_map(
                fn($c) => static::_colFromConfig($c),
                $this->_inlineConfig['colConfigs'] ?? []
            )
            // Coluna calculada montada em PHP sem field: mesma chave própria
            // do Blade (fórum #417). Idempotente para quem veio do config.
            : array_map(
                fn($c) => $c instanceof GridColumn ? $c->useOwnEvaluateKey() : $c,
                $this->columns()
            );

        return $this->_lockSwitchColumns(
            static::assignColKeys($this->_normalizeFilterTokens($this->_normalizeSortable($cols)))
        );
    }

    /** Motivo de o perfil não poder editar na célula ('' = pode); null = ainda não perguntado. */
    private ?string $_inlineDeniedTitle = null;

    /**
     * Chave liga/desliga na célula (fórum #297): quem não pode editar (perfil
     * sem Editar nesta tela) vê a chave desabilitada, com o motivo na dica — a
     * mesma pergunta que o servidor faz ao receber o clique no onInlineSave.
     * Só as colunas `switch`: os outros editores continuam como eram.
     *
     * @param GridColumn[] $cols
     * @return GridColumn[]
     */
    private function _lockSwitchColumns(array $cols): array
    {
        $has = false;
        foreach ($cols as $c) {
            if ($c instanceof GridColumn && $c->editable && $c->editType === 'switch') {
                $has = true;
                break;
            }
        }
        if (!$has) {
            return $cols;
        }
        if ($this->_inlineDeniedTitle === null) {
            $this->_inlineDeniedTitle = '';
            try {
                $key = \Mad\Security\PermissionGate::deniedActionKey($this, 'onInlineSave');
                if ($key !== null) {
                    $this->_inlineDeniedTitle = \Mad\Security\ActionVocab::denyTitle(
                        $key,
                        \Mad\Security\PermissionGate::actionOwners($this)
                    );
                }
            } catch (\Throwable $e) {
                // sem sessão de permissões: liberado, como as ações de linha
            }
        }
        foreach ($cols as $c) {
            if ($c instanceof GridColumn && $c->editable && $c->editType === 'switch') {
                $c->editLockedTitle = $this->_inlineDeniedTitle;
            }
        }

        return $cols;
    }

    /**
     * A chave de ocultar de cada coluna (fw#578). A 1ª coluna de um campo fica
     * com o `fieldKey` — escolha guardada no navegador e visão salva continuam
     * valendo; as seguintes com o MESMO campo (`{id}` com transforms
     * diferentes) ganham `<fieldKey>__2`, `__3`… Antes dividiam a chave, e o
     * `hide-below` ou o seletor de uma escondia a outra também.
     *
     * @param GridColumn[] $cols
     * @return GridColumn[]
     */
    public static function assignColKeys(array $cols): array
    {
        $taken = [];
        foreach ($cols as $c) {
            if ($c instanceof GridColumn) $taken[$c->fieldKey] = true;
        }
        $used = [];
        foreach ($cols as $c) {
            if (!($c instanceof GridColumn)) continue;
            $key = $c->fieldKey;
            if (isset($used[$key])) {
                $n = 2;
                while (isset($used[$c->fieldKey . '__' . $n]) || isset($taken[$c->fieldKey . '__' . $n])) $n++;
                $key = $c->fieldKey . '__' . $n;
            }
            $c->colKey  = $key;
            $used[$key] = true;
        }

        return $cols;
    }

    /**
     * Cunha o token assinado das colunas com filtro tipado.
     *
     * PONTO ÚNICO onde campo+operador de filtro viram token: serve tanto as
     * colunas vindas do Blade (compiler) quanto as declaradas em columns()
     * (fluent), que não passam por compiler nenhum. Como o par sai daqui e
     * volta decriptado no onColFilter, o cliente não tem como forjar nem errar
     * o operador — é o que impede `between`/`in` de virarem superfície de
     * injeção.
     *
     * @param GridColumn[] $cols
     * @return GridColumn[]
     */
    protected function _normalizeFilterTokens(array $cols): array
    {
        foreach ($cols as $col) {
            if (! ($col instanceof GridColumn)) continue;
            $this->_dropVirtualFilter($col);
            if ($col->filterKind === '') continue;

            // `_unbrace` aqui e não só na query: o editor persiste a coluna como
            // ref rename-safe e o deploy resolve pra `{estado_id}` — COM chaves.
            // Sem normalizar no ponto único, as chaves vazariam pra chave do
            // state (`colFilters[...]`) e pro `data-filter-field` do DOM, e o
            // chip do filtro ativo deixaria de casar com o valor aplicado.
            $field = static::_unbrace($col->filterField !== '' ? $col->filterField : $col->field);
            $op    = static::_canonicalOp($col->filterOp) ?: 'like';

            $col->colFilterField = $field;
            $col->colFilterToken = MadStateCrypt::encrypt([
                'field' => $field,
                'op'    => $op,
                'kind'  => $col->filterKind,
            ]);
        }
        return $cols;
    }

    /**
     * Coluna de relação cujo model vive em OUTRA conexão não tem ORDER BY
     * possível — tira o `sortable` pro header não oferecer o clique (e o
     * whitelist de onSort recusar) em vez de prometer algo que não acontece.
     *
     * @param GridColumn[] $cols
     * @return GridColumn[]
     */
    protected function _normalizeSortable(array $cols): array
    {
        if (empty($this->model)) return $cols;

        foreach ($cols as $col) {
            if (! ($col instanceof GridColumn) || ! $col->sortable) continue;
            // Saldo acumulado por EXPRESSÃO não tem coluna no banco (o field é
            // sintético): oferecer o clique geraria ORDER BY sobre coluna
            // inexistente e derrubaria a listagem. Coluna calculada idem,
            // quando a fórmula não tem tradução para o banco; quando tem, o
            // clique ordena pela fórmula (ver _buildQuery).
            if (! $this->_columnHasOrderBy($col)) {
                $col->sortable = false;
                continue;
            }
            $chain = static::_chainParts($col->field);
            if ($chain === null) continue;
            $rels = $chain;
            array_pop($rels);                 // último segmento = coluna
            // Chain inteira precisa ficar na MESMA conexão: basta um salto fora
            // pra não existir ORDER BY possível. Salto DESCONHECIDO mantém o
            // comportamento de sempre (o clique simplesmente não ordena) — tirar
            // o sortable aqui mudaria o header de grids que já existem.
            $cursor = $this->model;
            foreach ($rels as $rel) {
                $meta = $this->_relMetaOn($cursor, $rel);
                if ($meta === null) break;
                if (! $meta['same']) { $col->sortable = false; break; }
                $cursor = $meta['class'];
            }
        }
        return $cols;
    }

    /**
     * Retorna as ações efetivas: usa $_inlineConfig se definido via Blade,
     * caso contrário chama actions() da subclasse.
     */
    protected function _effectiveActions(): array
    {
        $dono  = $this->_permOwnerClass();
        $hosts = $this->_actionHosts();

        if ($this->_inlineConfig !== null) {
            return $this->_filesStamp(array_values(array_filter(array_map(
                fn($a) => static::_actFromConfig($a, $dono)?->resolveIn(...$hosts),
                $this->_inlineConfig['actConfigs'] ?? []
            ))));
        }

        // actions() escrito à mão (listagem gerada) ou montado pelo <mad-grid>
        // declarativo: as ações chegam sem dono. Carimbar AQUI, no único ponto
        // por onde todas passam, é o que faz a permissão valer nos dois casos —
        // senão só o caminho inline (<mad-grid self>) seria checado.
        return $this->_filesStamp(array_map(
            fn($act) => static::_hostStamp(static::_permStamp($act, $dono), $hosts),
            $this->actions()
        ));
    }

    /**
     * O Model da listagem vai nas ações: a pergunta do Excluir diz "e os
     * arquivos dele" quando a linha tem arquivo nas colunas que o Model
     * declara em `$madFiles` (fórum #274). Sem a declaração, nada muda.
     *
     * @param list<GridAction> $actions
     * @return list<GridAction>
     */
    protected function _filesStamp(array $actions): array
    {
        $model = $this->_recordModel();
        if ($model === '' || !is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class)) {
            return $actions;
        }
        foreach ($actions as $act) {
            if ($act instanceof GridAction) {
                $act->filesModel = $model;
            }
        }

        return $actions;
    }

    /**
     * Onde procurar a condição/transform de uma ação escrita só com o NOME do
     * método (`display-condition="podeExcluir"`, como o painel Visibilidade do
     * Studio grava): a tela dona do grid, a classe de ações (`handler`) e a
     * própria classe. Ver {@see GridAction::resolveIn()}.
     *
     * @return list<string>
     */
    protected function _actionHosts(): array
    {
        $hosts = [];
        if (method_exists($this, '_permOwners')) {
            try {
                $hosts = (array) $this->_permOwners();
            } catch (\Throwable $e) {
                $hosts = [];
            }
        }
        $hosts[] = $this->_permOwnerClass();
        $hosts[] = static::class;

        return array_values(array_unique(array_filter(array_map(
            fn($h) => trim((string) $h),
            $hosts
        ))));
    }

    /** {@see GridAction::resolveIn()} para o que vier de actions()/actionGroups(). */
    protected static function _hostStamp(mixed $act, array $hosts): mixed
    {
        return $act instanceof GridAction ? $act->resolveIn(...$hosts) : $act;
    }

    /**
     * Diz à ação a quem perguntar pela permissão, quando ninguém disse ainda.
     *
     * Ação que NAVEGA pergunta à tela de destino (é ela que vai abrir e é ela
     * que o perfil marca); as demais, à tela dona do grid. `->perm()` escrito à
     * mão nunca é sobrescrito.
     */
    protected static function _permStamp(mixed $act, string $dono): mixed
    {
        if (!$act instanceof GridAction || $act->permClass !== '') {
            return $act;
        }

        return $act->isNav
            ? $act->perm($act->navClass, $act->navMethod)
            : $act->perm($dono, $act->method);
    }

    /**
     * A quem perguntar pela permissão das ações deste grid.
     *
     * Numa listagem gerada (subclasse de MadDataGrid) o dono é a própria tela.
     * No `<mad-grid>` declarativo, que roda numa classe do framework liberada a
     * todo usuário logado, o dono vem do `owner` gravado pelo compilador — ver
     * {@see \Mad\Grid\MadGrid::_permOwner()}.
     */
    protected function _permOwnerClass(): string
    {
        if (method_exists($this, '_permOwner')) {
            try {
                $dono = trim((string) $this->_permOwner());
            } catch (\Throwable $e) {
                $dono = '';
            }
            if ($dono !== '') {
                return $dono;
            }
        }

        return static::class;
    }

    /**
     * O que fazer com o menu Exportar: allow | hide | disable.
     *
     * Exportar é uma das cinco caixinhas do perfil, e é a única cuja "tela" é um
     * menu e não um botão — daí a decisão vir pronta para o template.
     */
    protected function _permExportMode(): string
    {
        return \Mad\Security\ActionGuard::decide($this->_permOwnerClass(), 'export')['mode'];
    }

    /**
     * Retorna os grupos de ações efetivos: usa $_inlineConfig se definido via Blade,
     * caso contrário chama actionGroups() da subclasse.
     */
    protected function _effectiveActionGroups(): array
    {
        $dono  = $this->_permOwnerClass();
        $hosts = $this->_actionHosts();

        if ($this->_inlineConfig !== null) {
            return array_map(function (array $g) use ($dono, $hosts) {
                $grp = GridActionGroup::make($g['label'] ?? '');
                if (!empty($g['icon'])) $grp->icon($g['icon']);
                foreach ($g['actions'] ?? [] as $a) {
                    $act = static::_actFromConfig($a, $dono);
                    if ($act) $grp->add($act->resolveIn(...$hosts));
                }
                $this->_filesStamp($grp->actions);
                return $grp;
            }, $this->_inlineConfig['actGroupConfigs'] ?? []);
        }

        // Mesmo carimbo do _effectiveActions(), para os grupos escritos à mão.
        $grupos = $this->actionGroups();
        foreach ($grupos as $grp) {
            if (!$grp instanceof GridActionGroup) continue;
            $this->_filesStamp($grp->actions);
            foreach ($grp->actions as $act) {
                static::_hostStamp(static::_permStamp($act, $dono), $hosts);
            }
        }

        return $grupos;
    }

    // ── Helpers de conversão config-array → objetos ───────────────────────
    // Movidos aqui para serem acessíveis tanto por MadDataGrid (self mode)
    // quanto por MadGrid (standalone mode).

    /**
     * Colunas que o madDataGrid conhece no navegador (seletor de colunas e
     * `hide-below`). `hideBelow` só vai quando ligado — o x-data da grid sem a
     * opção fica byte a byte igual. Só as que a tela desenha: a coluna com
     * `display-condition` falso ou fora do "Visível para" (fórum #545) não
     * aparece no seletor nem leva o rótulo para o navegador.
     */
    public static function _colsClientConfig(array $columns): array
    {
        return array_values(array_map(
            fn($c) => ['field' => $c->colKey(), 'label' => $c->label, 'hideable' => $c->hideable]
                + ($c->hideBelow > 0 ? ['hideBelow' => $c->hideBelow] : []),
            array_filter($columns, fn($c) => !$c->hidden && $c->checkDisplay())
        ));
    }

    public static function _colFromConfig(array $c, bool $ownEvaluateKey = true): GridColumn
    {
        $col = GridColumn::make($c['field'] ?? '', $c['label'] ?? '');

        if (!empty($c['width']))     $col->width($c['width']);
        if (!empty($c['align']))     $col->align($c['align']);
        if (!empty($c['sortable']))  $col->sortable();
        if (!empty($c['hidden']))    $col->hidden();
        if (!empty($c['hideBelow'])) $col->hideBelow((int) $c['hideBelow']);
        if (array_key_exists('hideable', $c) && !$c['hideable']) $col->notHideable();
        if (!empty($c['cardRole']))  $col->cardRole($c['cardRole']);
        if (!empty($c['editable'])) {
            $editType = $c['editType'] ?? 'text';
            match ($editType) {
                'select'          => $col->editSelect($c['editOpts'] ?? []),
                'date'            => $col->editDate($c['editDateFmt'] ?? 'Y-m-d'),
                'datetime'        => $col->editDatetime(),
                'number'          => $col->editNumber($c['editDecimals'] ?? 2),
                'numeric'         => $col->editNumeric($c['editDecimals'] ?? 2, $c['editPrefix'] ?? '', $c['editSuffix'] ?? ''),
                'money'           => $col->editMoney($c['editDecimals'] ?? 2, $c['editPrefix'] ?? ''),
                'textarea'        => $col->editTextarea($c['editRows'] ?? 3),
                'dbcombo'         => $col->editDbcombo(
                                        $c['editModel']    ?? '',
                                        $c['editDisplay']  ?? 'nome',
                                        $c['editDatabase'] ?? '',
                                        $c['editKey']      ?? 'id'
                                     ),
                'dbunique-search' => $col->editDbuniqueSearch(
                                        $c['editModel']     ?? '',
                                        $c['editDisplay']   ?? 'nome',
                                        $c['editDatabase']  ?? '',
                                        $c['editMinLength'] ?? 2
                                     ),
                'color'           => $col->editColor($c['editColors'] ?? []),
                'switch'          => $col->editSwitch((string) ($c['editOn'] ?? '1'), (string) ($c['editOff'] ?? '0')),
                'spinner'         => $col->editSpinner(
                                        $c['editMin']  ?? null,
                                        $c['editMax']  ?? null,
                                        $c['editStep'] ?? 1
                                     ),
                default           => $col->editable(),
            };
            // Props compartilhadas que valem para varios tipos
            if (isset($c['editOrderBy']))  $col->editOrderBy = $c['editOrderBy'];
            if (isset($c['editFilters']))  $col->editFilters = $c['editFilters'];
            if (isset($c['editMin']))      $col->editMin  = is_numeric($c['editMin']) ? (float)$c['editMin'] : null;
            if (isset($c['editMax']))      $col->editMax  = is_numeric($c['editMax']) ? (float)$c['editMax'] : null;
            if (isset($c['editStep']))     $col->editStep = is_numeric($c['editStep']) ? (float)$c['editStep'] : null;
            if (!empty($c['editMode'])) {
                $col->editMode($c['editMode']);
            }
        }
        if (!empty($c['totalFunc'])) $col->total($c['totalFunc']);
        if (!empty($c['totalMask'])) $col->totalMask((string) $c['totalMask']);
        if (!empty($c['totalFormula'])) $col->totalFormula((string) $c['totalFormula']);
        if (!empty($c['totalTarget'])) $col->totalTarget((string) $c['totalTarget']);
        if (!empty($c['group']))     $col->group($c['group']);

        // Saldo acumulado (running balance) — 3 props que precisam sobreviver
        // ao AJAX de export junto do resto do colConfig.
        if (!empty($c['running'])) {
            $col->running(
                (string) $c['running'],
                (string) ($c['runningReset'] ?? ''),
                (string) ($c['runningStart'] ?? '')
            );
        }

        if (!empty($c['filterable'])) {
            $col->filter($c['filterType'] ?? 'text', $c['filterOpts'] ?? []);
        }

        // Filtro tipado (filter-type=). O token NÃO é cunhado aqui: quem cunha é
        // _normalizeFilterTokens, no render — assim o mesmo caminho serve as
        // colunas vindas do Blade e as declaradas em columns() (que não passam
        // por compiler nenhum).
        if (!empty($c['filterKind'])) {
            $col->filterKind        = (string) $c['filterKind'];
            $col->filterOp          = (string) ($c['filterOp'] ?? '');
            $col->filterField       = (string) ($c['filterField'] ?? '');
            $col->filterOpts        = $c['filterOpts'] ?? [];
            $col->filterModel       = (string) ($c['filterModel'] ?? '');
            $col->filterDisplay     = (string) ($c['filterDisplay'] ?? 'nome');
            $col->filterKey         = (string) ($c['filterKey'] ?? 'id');
            $col->filterDatabase    = (string) ($c['filterDatabase'] ?? '');
            $col->filterOrderBy     = (string) ($c['filterOrderBy'] ?? '');
            $col->filterOrder       = (string) ($c['filterOrder'] ?? '');
            $col->filterFilters     = $c['filterFilters'] ?? [];
            $col->filterMinLength   = (int)    ($c['filterMinLength'] ?? 2);
            $col->filterTrue        = (string) ($c['filterTrue'] ?? '1');
            $col->filterFalse       = (string) ($c['filterFalse'] ?? '0');
            $col->filterPlaceholder = (string) ($c['filterPlaceholder'] ?? '');
            // Exclusividade: um filtro por coluna.
            $col->filterable        = false;
            $col->hasFilterPopover  = false;
        }

        if (!empty($c['filterPopover']) && empty($c['colFilterToken'])) {
            $html = $c['filterPopover'] === '__default__' ? '' : $c['filterPopover'];
            if ($html !== '') {
                // Restaura tags <mad-*> protegidas pelo MadGridCompiler
                MadBlade::assertDeclared($html);
                $html = str_replace('MAD__DEFER__', 'mad-', $html);
                try {
                    $html = MadBlade::renderString($html);
                } catch (\Throwable $e) {
                    // mantém o html cru em caso de erro
                }
            }
            $html = str_replace('data-mad-model=', 'x-model=', $html);
            $col->filterPopover($html, !empty($c['filterOpSelect']));
        }

        // Col-filter seguro (token criptografado)
        if (!empty($c['colFilterToken'])) {
            $col->colFilterToken = $c['colFilterToken'];
            $col->colFilterField = $c['colFilterField'] ?? $col->field;
            // HTML customizado do popover (se veio de <mad-col-filter>conteúdo</mad-col-filter>)
            if (!empty($c['filterPopoverHtml'])) {
                $raw  = $c['filterPopoverHtml'];
                MadBlade::assertDeclared($raw);
                $html = str_replace('MAD__DEFER__', 'mad-', $raw);
                try {
                    $html = MadBlade::renderString($html);
                } catch (\Throwable $e) {}
                $html = str_replace('data-mad-model=', 'x-model=', $html);
                $col->filterPopoverHtml = $html;

                // Extrai model/display do dbcombo para resolver display dos filtros ativos
                // $raw contém tags protegidas: <MAD__DEFER__dbcombo-field model="..." .../>
                if (preg_match('/model="([^"]+)"/', $raw, $m))    $col->filterModel    = $m[1];
                if (preg_match('/display="([^"]+)"/', $raw, $m))  $col->filterDisplay  = $m[1];
                if (preg_match('/database="([^"]+)"/', $raw, $m)) $col->filterDatabase = $m[1];
            }
        }

        switch ($c['renderType'] ?? '') {
            case 'badge':  $col->badge($c['badgeMap'] ?? []);           break;
            case 'money':  $col->money($c['moneyPrefix'] ?? '');        break;
            case 'number':
                $col->number($c['numberDecimals'] ?? 2);
                $col->numberDecimalsAuto = !empty($c['numberDecimalsAuto']);
                break;
            case 'date':   $col->date($c['dateFormat'] ?? 'd/m/Y');     break;
            case 'html':   $col->html();                                break;
        }

        // Transform estático: string callable 'Classe::metodo' ou closure
        if (!empty($c['transform'])) {
            $col->transform($c['transform']);
        }
        // Fórum #409: o Transformador escolhido no Studio ('percent', 'integer',
        // 'money'…) vence o `number`/`money` que o gerador pôs na coluna — o
        // painel não mostra esses dois e, como vinham antes no render, a coluna
        // saía 55,00 em vez de 55,0%. Formato de data (escolhido no painel) e
        // selo continuam vencendo, como antes.
        if ($col->builtinFormat !== '' && ($col->isNumber || $col->isMoney)) {
            // Fórum #409 (rodada 3): o Transformador "Real (1.234,56)" (token
            // `money`) é só o número, sem símbolo. Com `money="R$"` (ou a moeda
            // do app) na coluna, o símbolo fica: os dois pedem moeda e só o
            // `money` diz qual. Até a 5.356.0 era assim; a 5.356.1 tirava o R$.
            if ($col->isMoney && $col->builtinFormat === 'money' && trim($col->moneyPrefix) !== '') {
                $col->builtinFormat = '';
                $col->isNumber      = false;
            } else {
                $col->isNumber = false;
                $col->isMoney  = false;
            }
        }
        if (!empty($c['mediaCaption'])) {
            $col->mediaCaption((string) $c['mediaCaption']);
        }
        // Acabamento da célula (fw#494): linhas antes das reticências e a 2ª linha.
        if (isset($c['lines']) && is_numeric($c['lines'])) $col->lines((int) $c['lines']);
        if (!empty($c['subtitleField'])) $col->subtitle((string) $c['subtitleField']);
        if (!empty($c['codeField']))     $col->code((string) $c['codeField']);
        if (!empty($c['grow']))          $col->grow();

        // Evaluate: expressão computada '{valor} * {quantidade}'
        if (!empty($c['evaluate'])) {
            $col->evaluate($c['evaluate']);
            // Sem nome próprio (vazio, `{campo}` ou expressão): o resultado vai
            // para uma chave só da coluna (fórum #417). O mestre-detalhe passa
            // false — lá o Campo é a coluna do banco que recebe o valor.
            if ($ownEvaluateKey) {
                $col->useOwnEvaluateKey();
            }
        }

        // Display condition: string callable 'Classe::metodo'
        if (!empty($c['displayCondition'])) {
            $col->displayCondition($c['displayCondition']);
        }

        // "Visível para" (fórum #545): `['g' => grupos, 'u' => logins]`.
        if (isset($c['visibleFor']) && is_array($c['visibleFor'])) {
            $col->visibleFor((array) ($c['visibleFor']['g'] ?? []), (array) ($c['visibleFor']['u'] ?? []));
        }

        // Condição por linha da célula (fórum #365): `{campo} == 'A'`.
        if (!empty($c['visibleWhen']) && is_string($c['visibleWhen'])) {
            $col->visibleWhen($c['visibleWhen']);
        }

        return $col;
    }

    /**
     * @param string $owner Classe DONA da permissão das ações — a TELA que
     *                      contém o grid. Vazio = ninguém a declarou e a ação
     *                      fica fora do alcance do perfil (como sempre foi).
     */
    public static function _actFromConfig(array $a, string $owner = ''): ?GridAction
    {
        $method = $a['method'] ?? '';
        if (empty($method) && empty($a['isNav'])) {
            // O compilador do <mad-grid> já avisa (e nem emite a ação); aqui é
            // a config montada à mão.
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: ação de linha sem method nem navegação — ignorada'
                . (trim((string) ($a['label'] ?? '')) !== '' ? ' ("' . self::_logSafe((string) $a['label']) . '")' : '') . '.'
            );

            return null;
        }

        // Nav action sem method explícito: gera nome interno
        if (empty($method) && !empty($a['isNav'])) {
            $method = 'nav_' . strtolower($a['navClass'] ?? 'page');
        }

        $act = GridAction::make($method);

        if (!empty($a['label']))   $act->label($a['label']);
        if (!empty($a['icon']))    $act->icon($a['icon']);
        if (!empty($a['confirm'])) $act->confirm($a['confirm']);
        // `confirm-popover` era compilado e nunca lido: a ação configurada para
        // perguntar no popover executava direto, sem perguntar.
        if (!empty($a['confirmPopover'])) $act->confirmPopover = (string) $a['confirmPopover'];
        if (!empty($a['title']))   $act->title((string) $a['title']);
        if (!empty($a['tipHtml'])) $act->tipHtml = (string) $a['tipHtml'];
        if (!empty($a['color']))   $act->color((string) $a['color']);
        if (!empty($a['showLabel'])) $act->showLabel();
        if (!empty($a['danger']))  $act->danger();
        if (!empty($a['primary'])) $act->primary();
        // success/warning/info/ghost do painel (danger e primary têm flag própria).
        if (!empty($a['variant'])) $act->variant((string) $a['variant']);
        if (!empty($a['idField'])) $act->idField($a['idField']);
        if (!empty($a['params']))  $act->params($a['params']);

        if (!empty($a['isNav'])) {
            $act->nav($a['navClass'] ?? '', $a['navMethod'] ?? 'show', !empty($a['navDrawer']));
            if (!empty($a['navRow'])) $act->row();
            if (!empty($a['navParams'])) $act->navParams = (array)$a['navParams'];
            if (!empty($a['navArgs']))   $act->navArgs = array_values(array_map('strval', (array) $a['navArgs']));
            if (!empty($a['navView'])) $act->navView = true;
        }

        // Dono da permissão: a tela que contém o grid para <mad-del>/<mad-act>,
        // a tela de DESTINO para <mad-nav>. O `<mad-grid>` declarativo roda numa
        // classe do framework liberada a todo usuário logado, então sem isto a
        // exclusão embutida não era checada contra perfil nenhum (ver
        // MadGrid::_permOwner). Owner vazio = ninguém declarou: fica liberada.
        static::_permStamp($act, $owner);

        if (!empty($a['when'])) {
            $cond = $a['when'];
            if (is_string($cond)) {
                // String callable: 'Classe::metodo' — recebe (array $row) → bool
                $act->when($cond);
            } else {
                // Array field-based: ['field'=>..., 'op'=>..., 'value'=>...]
                $act->when(fn($row) => static::_evalCond($row, $cond));
            }
        }
        if (!empty($a['whenField']) && is_array($a['whenField'])) {
            $cond = $a['whenField'];
            $act->whenField(fn($row) => static::_evalCond($row, $cond));
        }
        if (!empty($a['disabled'])) {
            $cond = $a['disabled'];
            if (is_string($cond)) {
                $act->disabled($cond);
            } else {
                $act->disabled(fn($row) => static::_evalCond($row, $cond));
            }
        }
        // `deny-condition` (fw#636): 'Classe::metodo' (ou só o nome) que recebe
        // a linha e devolve ?string — o motivo da recusa.
        if (!empty($a['deny']) && (is_string($a['deny']) || is_callable($a['deny']))) {
            $act->deny($a['deny']);
        }
        // "Visível para" (fórum #526): `visible-groups`/`visible-users` da tag.
        if (isset($a['visibleFor']) && is_array($a['visibleFor'])) {
            $vf = $a['visibleFor'];
            $act->visibleFor(
                is_array($vf['g'] ?? null) || is_string($vf['g'] ?? null) ? $vf['g'] : [],
                is_array($vf['u'] ?? null) || is_string($vf['u'] ?? null) ? $vf['u'] : [],
            );
        }

        // Transform estático: string callable 'Classe::metodo' ou closure
        if (!empty($a['transform'])) {
            $act->transform($a['transform']);
        }

        return $act;
    }

    /**
     * Avalia uma condicao declarativa (when-* e disabled-*) contra uma linha.
     * Aceita tanto objeto de model (preferido — permite navegacao ->) quanto array.
     *
     * A avaliação mora em {@see HighlightRules::evalCond()}: é a mesma das
     * opções dos campos de banco (`<mad-option-highlights>`).
     */
    protected static function _evalCond(array|object $row, array $cond): bool
    {
        return HighlightRules::evalCond($row, $cond);
    }

    /** -1/0/1 entre o valor do campo e o da regra (número se os dois forem). */
    protected static function _cmpValues(string $a, string $b): int
    {
        return HighlightRules::cmpValues($a, $b);
    }

    protected static function _cmpOp(string $op, int $cmp): bool
    {
        return HighlightRules::cmpOp($op, $cmp);
    }

    // ── Linha expansível (<mad-row-expand>) ───────────────────────────────

    /**
     * Linha expansível de uma listagem escrita à mão (fórum #127). Mesmo
     * formato do `<mad-row-expand>` compilado:
     *
     *     return [
     *         'navClass'   => PedidoList::class,
     *         'navParams'  => ['cliente_id' => '{id}'],   // padrão: ['id' => <id da linha>]
     *         'navForward' => ['cliente_id'],             // o "Novo" da filha já leva o filtro
     *         'header'     => 'row',                      // row | compact | title | full
     *         'label'      => 'Pedidos',
     *         'when'       => ['field' => 'ativo', 'op' => 'eq', 'value' => '1'],  // ou 'metodo'
     *         'showCount'  => true,                       // quantos registros a filha tem na linha
     *     ];
     *
     * [] = sem linha expansível.
     */
    protected function rowExpand(): array
    {
        return [];
    }

    /**
     * O chevron da linha expansível: a ação do `<mad-grid self>` (config
     * inline) ou a de rowExpand(); null quando a listagem não tem.
     */
    public function _effectiveRowExpand(): ?GridAction
    {
        $raw = $this->_inlineConfig !== null
            ? (array) ($this->_inlineConfig['rowExpand'] ?? [])
            : (array) $this->rowExpand();

        return $raw === [] ? null : static::_rowExpandFromConfig($raw, $this->_permOwnerClass(), $this->_actionHosts());
    }

    /**
     * Config do `<mad-row-expand>` → a ação de navegação anexada à linha
     * (`row()`), com as opções do Mad.rowAttach: `expand` (o chevron abre e
     * fecha, sem o X), `embed` (o X-Mad-Embed da tela de dentro) e `label`
     * (título da cortina no modo cartão). A permissão é a da tela alvo, como
     * no `<mad-nav>` (ver _permStamp()).
     */
    public static function _rowExpandFromConfig(array $cfg, string $owner = '', array $hosts = []): ?GridAction
    {
        $class = trim((string) ($cfg['navClass'] ?? ''));
        if ($class === '') {
            return null;
        }
        $header = strtolower(trim((string) ($cfg['header'] ?? 'row')));
        if (!in_array($header, \Mad\Ui\MadTransporter::EMBED_MODES, true)) {
            $header = 'row';
        }
        $label = trim((string) ($cfg['label'] ?? ''));

        $act = static::_actFromConfig([
            'method'    => 'onRowExpand',
            'isNav'     => true,
            'navRow'    => true,
            'navClass'  => $class,
            'navMethod' => (string) ($cfg['navMethod'] ?? 'show') ?: 'show',
            'icon'      => (string) ($cfg['icon'] ?? '') ?: 'chevron-right',
            'label'     => $label !== '' ? $label : mad_t('mad.grid.expand_row'),
        ] + array_intersect_key($cfg, array_flip(['navParams', 'when', 'whenField', 'disabled'])), $owner);
        if ($act === null) {
            return null;
        }

        $act->row(true, array_filter(
            ['expand' => true, 'embed' => $header, 'label' => $label],
            fn ($v) => $v !== ''
        ));
        $act->forward((array) ($cfg['navForward'] ?? []));
        // show-count (fórum #659): lista vazia = ligado, ainda sem contar.
        $act->rowCounts = !empty($cfg['showCount']) ? [] : null;

        return $act->resolveIn(...$hosts);
    }

    /**
     * O chevron com a quantidade de registros da tela de dentro em cada uma
     * destas linhas (`show-count`, fórum #659). Com a opção desligada é o mesmo
     * de _effectiveRowExpand(), sem consulta nenhuma.
     *
     * @param list<array<string, mixed>> $rows
     */
    protected function _countedRowExpand(array $rows): ?GridAction
    {
        $act = $this->_effectiveRowExpand();
        if ($act?->rowCounts !== null) {
            RowCount::fill($act, $rows, $this->rowIdField());
        }

        return $act;
    }

    /**
     * Quantos registros a tela da linha expansível tem AGORA nesta linha. O
     * navegador pede depois que algo foi incluído ou excluído lá dentro: só o
     * número muda, a listagem não recarrega.
     *
     * O id vem do navegador: linha que não existe e linha que esta listagem não
     * mostra para a pessoa recebem a mesma resposta, sem número. Sempre há uma
     * op: resposta sem nenhuma faria o canal redesenhar a listagem.
     */
    public function onMadRowCount(mixed $id = null): \Mad\Http\MadResponse
    {
        $this->_skipFullRender = true;
        $known = (is_int($id) || is_string($id)) && (string) $id !== '';
        $act   = $row = $count = null;
        if ($known) {
            // Lido no servidor: a opção desligada não responde.
            $grid = $this->_gridRowConfig();
            $cfg  = (array) ($grid !== [] ? ($grid['rowExpand'] ?? []) : $this->rowExpand());
            $act  = empty($cfg['showCount']) ? null : static::_rowExpandFromConfig($cfg, $this->_permOwnerClass(), $this->_actionHosts());
            $row  = $act !== null ? $this->_rowForCount($id) : null;
        }
        $shown = $row !== null && $act->isVisible($row);
        if ($shown) {
            RowCount::fill($act, [$row], $this->rowIdField());
            $count = $act->rowCount($row[$this->rowIdField()] ?? $id);
        }

        $resp        = new \Mad\Http\MadResponse();
        $resp->ops[] = [
            'op'    => 'row_count',
            'rowId' => $known ? static::class . '_' . $id : '',
            'count' => $count,
            'text'  => $count !== null ? RowCount::text($count) : '',
            'label' => $shown ? RowCount::label($act->label, $count) : '',
        ];

        return $resp;
    }

    /** A linha `$id` como a listagem a mostra, ou null se ela não a mostra. */
    private function _rowForCount(int|string $id): ?array
    {
        $key = $this->rowIdField();
        // Consulta própria (`query()`): só ela sabe o que a pessoa vê, e vale o
        // que está na página.
        if ((new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() !== self::class) {
            $this->loadData();
            foreach ($this->_rows as $row) {
                if ((string) ($row[$key] ?? $row['id'] ?? '') === (string) $id) {
                    return $row;
                }
            }

            return null;
        }

        $record = $this->_visibleRecord($id);
        if ($record === null) {
            return null;
        }
        $columns = $this->_actionColumns();
        $this->_detectRenderFields($columns);

        return static::_singleRowData($this, $record, $id, $columns, '');
    }

    /** O desenho da listagem na contagem da linha expansível: chegou até aqui, a consulta vale. */
    private function _drawnForRowCount(): bool
    {
        $probe = RowCountProbe::active();
        if ($probe === null || !$probe->isScreen($this)) {
            return false;
        }
        if ($this->_isDeferred() || $this->_filterMissing || !$this->_dataLoaded) {
            $probe->refuse('a tela abre vazia, à espera de um filtro');
        }
        if ($this->rememberFilters) {
            $probe->refuse('a tela lembra o último filtro do usuário');
        }
        $probe->drawn();

        return true;
    }

    /** A consulta que contaria o total desta listagem, sem executar (a mesma do _runQuery()). */
    private function _captureForRowCount(RowCountProbe $probe): void
    {
        $this->_rows     = [];
        $this->_rawItems = [];
        $this->_total    = 0;
        if (!$probe->isScreen($this)) {
            return;   // outra grade dentro da tela
        }
        if (empty($this->model) && !$this->_usesSource()) {
            $probe->refuse('a listagem não tem consulta padrão');
        }

        $q = $this->_buildQuery();
        if ($this->searchQuery) { ($this->searchQuery)($q); }
        $base = clone ($q instanceof \Illuminate\Database\Eloquent\Builder ? $q->toBase() : $this->_queryBuilder($q));
        $base->applyBeforeQueryCallbacks();
        $base->orders            = null;
        $base->bindings['order'] = [];
        if ($this->_onSearchFailed) {
            $probe->refuse('o filtro da tela falhou');
        }
        $probe->capture($base, $this->perPage > 0 ? null : max(0, min($this->reportMaxRows ?: 500, 500)));
    }

    // ── Destaque da linha por condição (<mad-row-highlights>) ─────────────

    /** Tons do destaque — classes `mad-dg-hl--<tom>` com tokens --mad-* (claro e escuro). */
    public const ROW_HIGHLIGHT_TONES = HighlightRules::TONES;

    /**
     * Regras de destaque de uma listagem escrita à mão (builder#247). Mesmo
     * formato do `<mad-row-highlights>` compilado:
     *
     *     return [
     *         ['when' => ['field' => 'status', 'op' => 'eq', 'value' => 'atrasada'], 'tone' => 'danger'],
     *         ['when' => ['field' => 'estoque', 'op' => 'lt', 'value' => '10'], 'tone' => 'warning', 'cell' => 'estoque'],
     *         ['when' => 'podeDestacar', 'color' => '#fde68a'],   // método public static da tela
     *     ];
     *
     * Vale a primeira regra que casar. `cell` pinta só a célula da coluna.
     */
    protected function rowHighlights(): array
    {
        return [];
    }

    /** Regras efetivas: as do `<mad-grid self>` (config inline) ou as de rowHighlights(). */
    protected function _effectiveRowHighlights(): array
    {
        $raw = $this->_inlineConfig !== null
            ? (array) ($this->_inlineConfig['rowHighlights'] ?? [])
            : (array) $this->rowHighlights();

        return $raw === [] ? [] : static::_normalizeRowHighlights($raw, $this->_actionHosts());
    }

    /**
     * Saneia as regras: condição obrigatória (string 'Classe::metodo' ou só o
     * nome do método da tela; ou array when-*), tom conhecido, cor livre só se
     * for cor de verdade (vai para um atributo style), `cell` aparado.
     *
     * @return list<array{when: string|array, tone: string, color: string, cell: string}>
     */
    public static function _normalizeRowHighlights(array $raw, array $hosts = []): array
    {
        $out = [];
        foreach ($raw as $r) {
            $rule = HighlightRules::normalizeRule($r, $hosts);
            if ($rule === null) continue;
            $out[] = $rule + [
                'cell' => trim(str_replace(['{', '}'], '', (string) ($r['cell'] ?? ''))),
            ];
        }

        return $out;
    }

    /** Cor livre aceita: #hex, nome, rgb()/hsl()/oklch() ou var(--x). Qualquer outra coisa some. */
    protected static function _safeHighlightColor(string $c): string
    {
        return HighlightRules::safeColor($c);
    }

    /** A primeira regra que casa com a linha, ou null. */
    public static function rowHighlightFor(array $rules, array $row): ?array
    {
        foreach ($rules as $r) {
            if (static::_rowHighlightMatches($r['when'] ?? null, $row)) {
                return $r;
            }
        }

        return null;
    }

    protected static function _rowHighlightMatches(mixed $when, array $row): bool
    {
        $record = isset($row['__record']) && is_object($row['__record']) ? $row['__record'] : null;
        if (is_array($when)) {
            return static::_evalCond($record ?? $row, $when);
        }

        return HighlightRules::callableMatches($when, $record, $row, '[MadGrid] destaque de linha');
    }

    /** Classes da <tr> (e do cartão) — vazio quando a regra pinta só a célula. */
    public static function rowHighlightClass(?array $hl): string
    {
        if ($hl === null || ($hl['cell'] ?? '') !== '') return '';

        return ' ' . static::_highlightToneClasses($hl);
    }

    /** `style` da <tr>/cartão (cor livre) — vazio quando não há. */
    public static function rowHighlightStyle(?array $hl): string
    {
        if ($hl === null || ($hl['cell'] ?? '') !== '' || ($hl['color'] ?? '') === '') return '';

        return '--mad-dg-hl-color:' . $hl['color'];
    }

    /** Classes da célula da coluna `cell` da regra. */
    public static function cellHighlightClass(?array $hl, GridColumn $col): string
    {
        if (!static::_highlightHitsCell($hl, $col)) return '';

        return ' mad-dg-hl-cell ' . static::_highlightToneClass($hl);
    }

    /** Trecho de `style` da célula (cor livre), já com o `;` na frente. */
    public static function cellHighlightStyle(?array $hl, GridColumn $col): string
    {
        if (!static::_highlightHitsCell($hl, $col) || ($hl['color'] ?? '') === '') return '';

        return ';--mad-dg-hl-color:' . $hl['color'];
    }

    protected static function _highlightHitsCell(?array $hl, GridColumn $col): bool
    {
        $cell = $hl['cell'] ?? '';
        if ($cell === '') return false;
        $field = trim(str_replace(['{', '}'], '', (string) $col->field));

        return $cell === $field || $cell === (string) $col->fieldKey;
    }

    protected static function _highlightToneClasses(array $hl): string
    {
        return 'mad-dg-hl ' . static::_highlightToneClass($hl);
    }

    protected static function _highlightToneClass(array $hl): string
    {
        return ($hl['color'] ?? '') !== '' ? 'mad-dg-hl--color' : 'mad-dg-hl--' . ($hl['tone'] ?: 'warning');
    }

    // ── Internals ────────────────────────────────────────────────────────

    /**
     * Retorna os campos usados na busca global.
     * Se $searchColumns foi definido, usa diretamente.
     * Senão, pega as colunas que não são computadas (evaluate) e não são monetárias.
     * No AJAX de `<mad-grid self>` o Blade não roda de novo: valem as colunas
     * que o último render deixou no estado (exportColConfigs). Sem elas, as
     * colunas de texto da tabela do model.
     */
    protected function _searchableFields(): array
    {
        // "Visível para" (fórum #545): buscar pelo campo de uma coluna que o
        // usuário não recebe diria, pelas linhas que sobram, o valor dela.
        $denied = $this->_deniedColumnFields();
        if (!empty($this->searchColumns)) {
            return $denied === []
                ? $this->searchColumns
                : array_values(array_filter($this->searchColumns, fn ($f) => !isset($denied[static::_unbrace((string) $f)])));
        }

        $cols = $this->_effectiveColumns();
        // fw#430: sem isto a busca geral de `<mad-grid self searchable>` sem
        // `:search-columns` não achava campo nenhum no AJAX e não filtrava.
        if (empty($cols) && !empty($this->exportColConfigs)) {
            $cols = static::_columnsForUser(array_map(fn ($c) => static::_colFromConfig($c), $this->exportColConfigs));
        }
        // Todas as colunas são de quem não é este usuário: sem campo de busca
        // (a reserva abaixo, as colunas de texto da tabela, as incluiria).
        if (empty($cols) && $denied !== []) {
            return [];
        }
        if (!empty($cols)) {
            $fields = [];
            foreach ($cols as $col) {
                if ($col->evaluate !== '') continue;
                // Saldo acumulado é calculado em PHP (e o campo pode nem existir
                // na tabela) — buscar por ele emitiria SQL sobre coluna fantasma.
                if ($col->isRunning()) continue;
                if ($col->isMoney || $col->isDate || $col->isNumber) continue;
                $fields[] = $col->field;
            }
            return $fields;
        }

        // Reserva: colunas de texto da tabela do model. Um model novo não tem
        // atributo nenhum, então `getAttributes()` devolvia [] e a busca
        // seguia sem campo.
        if (!empty($this->model) && class_exists($this->model)) {
            try {
                $skip = ['id', 'created_at', 'updated_at', 'deleted_at'];

                return array_values(array_filter(
                    \Mad\Database\ModelAccessors::textColumns(new ($this->model)()),
                    fn ($a) => !in_array($a, $skip, true) && !str_ends_with($a, '_id')
                ));
            } catch (\Throwable $e) {}
        }

        return [];
    }

    /** Carrega dados via query() customizada ou auto-query do model.
     *  Eloquent/Query Builder abrem a conexão sob demanda (lazy) — sem transação explícita. */
    public function loadData(): void
    {
        // Filtro obrigatório: guarda ÚNICA, porque todos os caminhos de carga
        // (onReload, onShow/onAtualizar, busca, sort, página, por página e até
        // a chamada direta do browser — loadData é público) passam por aqui.
        // O hydrate() roda antes do fill() e ainda enxerga os filtros antigos;
        // a ação logo depois reavalia com os valores novos. Vale também para
        // campo `required` do bloco de filtros: ordenar ou paginar com Fim vazio
        // não pode filtrar só pelo Início.
        if ($this->_filterGateOn()) {
            if (!$this->_hasUserFilter()) {
                $this->_filterMissing = true;
                $this->_dataLoaded = false;
                $this->_resetToDeferred();
                return;
            }
            $this->_filterMissing = false;
        }

        $this->_dataLoaded   = true;
        $this->_loadDeferred = false;
        $this->_loadCount++;
        $this->_tooManyRows  = 0;
        $this->_rowsBatched  = false;
        // Os call sites automáticos (mount/hydrate/_renderInlineGrid) são
        // gateados por _autoLoadAllowed(); chegar aqui em estado adiado é
        // sempre ação explícita do usuário → arma o grid.
        $this->loadRequested = true;

        // O mount() chama loadData() ANTES do view()/_renderInlineGrid detectarem
        // as chains — sem isto o eager-load derivado nao existiria na consulta e
        // a chave da quebra nao seria materializada na primeira carga.
        if (! $this->_renderFieldsDetected) {
            $this->_detectRenderFields($this->_effectiveColumns());
        }

        // Contagem da linha expansível (fórum #659): a consulta é entregue, não executada.
        if (($probe = RowCountProbe::active()) !== null) {
            $this->_captureForRowCount($probe);
            return;
        }

        try {
            $result = $this->query();

            // Relatório (sem paginação): em lotes, com guarda de memória.
            // No AJAX de um `<mad-grid self>` as colunas ainda não chegaram:
            // vale a cópia do último render (chains e eager-load saem delas).
            $columns = $this->_loadColumns ?? $this->_actionColumns();
            $batchQ  = null;
            if (empty($result) && $this->perPage <= 0 && $this->_canLoadInBatches($columns)) {
                $this->_detectRenderFields($columns);
                $batchQ = $this->_reportQuery();
            }

            if ($batchQ !== null) {
                // Relatório grande e só leitura abre por janelas: aqui só conta
                // (MadGridWindow); o render desenha a 1ª janela.
                $counted = null;
                if (!$this->_windowDefer($batchQ, $columns, $counted)) {
                    $this->_loadUnpaged($batchQ, $columns, $counted);
                }
            } else {
                if (empty($result)) {
                    $result = $this->_autoQuery();
                }

                $this->_rawItems  = $result['items'] ?? [];
                // Exportação dos marcados numa tela com `query()` próprio: a
                // consulta é do app e não passa pelo _buildQuery — recorta aqui.
                if ($this->_bulkOnlyIds !== null) {
                    $this->_rawItems = $this->_onlyBulkItems($this->_rawItems);
                    $result['total'] = count($this->_rawItems);
                }
                $this->_evaluated = [];
                $this->_buildRows($this->_effectiveColumns());
                $this->_total     = $this->_tooManyRows > 0 ? 0 : (int)($result['total'] ?? count($this->_rows));
            }

            // A exportação dos marcados carrega SEM os filtros do usuário: não
            // é navegação e não pode virar o filtro lembrado nem o da volta.
            if ($this->_bulkOnlyIds === null) {
                $this->_saveToSession();
                $this->_saveReturnSnapshot();
                $this->_saveRememberSnapshot();
            }
        } catch (\Throwable $e) {
            $this->_rows  = [];
            $this->_total = 0;
            throw $e;
        }
    }

    /**
     * Dos itens crus da consulta ($_rawItems) às linhas da tela ($_rows):
     * colunas calculadas, normalização, rótulos da quebra, saldo acumulado e
     * linha descritiva — materializados para que tela, totais, CSV, XLSX e PDF
     * leiam exatamente o mesmo dado.
     *
     * Roda no loadData() e de novo no render do `<mad-grid self>` quando a
     * carga aconteceu ANTES de as colunas do Blade chegarem: toda ação AJAX
     * (página, busca, "Por página", ordenação, filtro) consulta primeiro e
     * renderiza depois, e as colunas do `<mad-grid self>` só existem no
     * render. Sem a segunda passada a coluna calculada saía 0,00 em toda
     * resposta que não fosse a primeira abertura, e o total do rodapé junto.
     *
     * Cada fórmula é aplicada UMA vez por carga ($_evaluated): ela grava o
     * resultado no próprio item, e reaplicar uma fórmula que lê o campo que
     * escreve (`field="total" evaluate="{total} * 1.1"`) acumularia.
     *
     * @param GridColumn[] $columns
     */
    protected function _buildRows(array $columns): void
    {
        $this->_wholeGroupMemo = [];

        // Linhas do relatório em lotes já saíram prontas (e sem os itens crus).
        if ($this->_rowsBatched) {
            return;
        }

        $evaluates = [];
        foreach ($columns as $col) {
            if ($col instanceof GridColumn && $col->evaluate !== '' && !isset($this->_evaluated[$col->field])) {
                $evaluates[$col->field] = $col->evaluate;
            }
        }
        if (!empty($evaluates) && !empty($this->_rawItems)) {
            $this->_applyEvaluates($this->_rawItems, $evaluates);
            $this->_evaluated += array_fill_keys(array_keys($evaluates), true);
        }

        $this->_rows = $this->_normalizeRows($this->_rawItems);

        // Pre-resolve group mask labels que dependem de relacionamentos
        $this->_groupLabelCache = $this->_resolveGroupLabels();

        $this->_postProcessRows($columns);

        $this->_rowsFromInline = $this->_inlineConfig !== null;
    }


    /**
     * Busca global (searchbar) builder-native — OR de (col LIKE %term% / fk IN
     * (SELECT id FROM rel WHERE col LIKE ...)). Tolera Eloquent|Query Builder.
     *
     * Todo LIKE daqui sai por `whereLike()` (sem diferenciar maiúsculas): o
     * `where($c, 'like', …)` cru é case-sensitive no Postgres, e "b1" não achava
     * "B1" — enquanto o mesmo termo no MySQL (collation `_ci`) achava.
     */
    protected function _applySearch($q): void
    {
        if ($this->search === '') return;

        $fields = !empty($this->searchColumns)
            ? $this->searchColumns
            : $this->_searchableFields();
        if (empty($fields)) return;

        // Accessor do Model sem coluna na tabela (`{nome_formatado}`) não tem
        // onde procurar no banco: sai do OR. Se TODOS os campos eram assim, a
        // busca procura nas colunas de texto da tabela — a mesma reserva do
        // campo de busca (dbunique-search) —, em vez de não filtrar nada.
        // Coluna com opções fixas (dia_da_semana 1 = "Segunda"): o termo casa
        // também com o RÓTULO e vira o código gravado (fórum #292).
        $optionCodes = $this->_searchOptionCodes($fields, $this->search, $q);

        // Accessor com `#[FilterBy('cpf', 'cnpj')]` (fórum #393) vira as colunas
        // que ele declara: a busca procura nelas, no mesmo OR.
        $real = [];
        foreach ($fields as $f) {
            if (! $this->_isVirtualField((string) $f, $q)) {
                $real[] = $f;
                continue;
            }
            foreach ($this->_virtualFilterColumns((string) $f, $q) as $col) {
                if (! in_array($col, $real, true)) {
                    $real[] = $col;
                }
            }
        }
        if ($real === [] && ($model = static::_gridModel($q)) !== null) {
            $real = \Mad\Database\ModelAccessors::textColumns($model);
        }
        if ($real === [] && $optionCodes === []) return;
        $fields = $real;

        $term = $this->search;
        $q->where(function ($w) use ($q, $fields, $term, $optionCodes) {
            foreach ($fields as $f) {
                $this->_applySearchField($w, $q, (string) $f, $term);
            }
            foreach ($optionCodes as $column => $codes) {
                $w->orWhereIn(\Mad\Database\QuerySource::qualify($q, $column), $codes);
            }
        });
    }

    /**
     * Busca geral × opções fixas (fórum #292). Para cada campo da busca que
     * uma coluna da listagem mostra com opções fixas — `filter-opts` do filtro
     * da coluna, opções do `edit-type="select"`, rótulos do `badge` —, devolve
     * os códigos cujo RÓTULO contém o termo, sem acento e sem diferenciar
     * maiúsculas: "terca" acha "Terça" e vira `dia_da_semana = 2`.
     *
     * A coluna vale para o campo da busca quando o mostra (`field`) ou quando o
     * filtro dela o filtra (`filter-field`) — é o caso da coluna que exibe um
     * accessor (`{vdiasemana}`) e filtra a coluna gravada (`dia_da_semana`).
     * Rótulo calculado em código (accessor, `transform`) não é lido: não há
     * como voltar do texto ao código. Listagem sem opções fixas não muda.
     *
     * @return array<string, list<string>> coluna da tabela => códigos
     */
    protected function _searchOptionCodes(array $fields, string $term, $q): array
    {
        $needle = static::_foldSearchText($term);
        if ($needle === '') {
            return [];
        }

        $wanted = [];
        foreach ($fields as $f) {
            $name = static::_unbrace((string) $f);
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                $wanted[$name] = true;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $cols = $this->_effectiveColumns();
        if (empty($cols) && !empty($this->exportColConfigs)) {
            $cols = static::_columnsForUser(array_map(fn ($c) => static::_colFromConfig($c), $this->exportColConfigs));
        }

        $out = [];
        foreach ($cols as $col) {
            if (! $col instanceof GridColumn) {
                continue;
            }
            $shown  = static::_unbrace($col->field);
            $target = $col->filterField !== '' ? static::_unbrace($col->filterField) : $shown;
            if (! isset($wanted[$target]) && ! isset($wanted[$shown])) {
                continue;
            }
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $target) || $this->_isVirtualField($target, $q)) {
                continue;
            }
            foreach (static::_columnOptionLabels($col) as $code => $labels) {
                foreach ($labels as $label) {
                    if (str_contains(static::_foldSearchText($label), $needle)) {
                        $out[$target][(string) $code] = true;
                        break;
                    }
                }
            }
        }

        return array_map(fn (array $codes) => array_map('strval', array_keys($codes)), $out);
    }

    /**
     * Código gravado => rótulos que a coluna mostra para ele (o texto escrito
     * e a tradução do app). Só mapas FIXOS: filtro de seleção, edição em
     * seleção e selo com rótulo.
     *
     * @return array<string, list<string>>
     */
    protected static function _columnOptionLabels(GridColumn $col): array
    {
        $map = [];
        $add = static function ($code, $label) use (&$map): void {
            if (! is_scalar($code) || ! is_scalar($label)) {
                return;
            }
            $label = trim((string) $label);
            if ($label === '') {
                return;
            }
            $map[(string) $code][] = $label;
            $translated = \Mad\I18n\AppText::translate($label);
            if ($translated !== $label) {
                $map[(string) $code][] = $translated;
            }
        };

        foreach ($col->filterOpts as $code => $label) {
            $add($code, $label);
        }
        if ($col->editType === 'select') {
            foreach ($col->editOpts as $code => $label) {
                $add($code, $label);
            }
        }
        if ($col->isBadge) {
            foreach ($col->badgeMap as $code => $entry) {
                if (is_array($entry)) {
                    $add($code, $entry['label'] ?? '');
                } elseif (is_string($entry) && str_contains($entry, ':')) {
                    $add($code, explode(':', $entry, 2)[1]);
                }
            }
        }

        return $map;
    }

    /** Texto para comparar na busca: minúsculo e sem acento ("Terça" → "terca"). */
    protected static function _foldSearchText(string $text): string
    {
        return \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii(trim($text)));
    }

    /**
     * Um OR da busca global. Sem `_searchColumns` explícito os fields vêm das
     * COLUNAS do grid — que podem ser chain ('{cliente->nome}') ou ref embrulhada
     * ('{nome}'). Mandar isso cru pro orWhere faz o Eloquent ler '->' como JSON
     * path (json_extract("{cliente", '$."nome}"')) e a listagem inteira 500.
     * Mesma tradução do filtro de coluna, inclusive o caminho cross-conexão.
     */
    protected function _applySearchField($w, $q, string $field, string $term): void
    {
        $like = "%{$term}%";

        if (($chain = static::_chainParts($field)) !== null && count($chain) === 2) {
            [$rel, $col] = $chain;

            $meta = $this->_relMeta($rel, $q);
            if ($meta !== null && ! $meta['same']) {
                $ids = $this->_relMatchingIds($meta, $col, 'like', $term);
                // Sem nenhum id casando, o termo não acha linha nenhuma por esse
                // campo: `1 = 0` no OR. Sair sem condição deixava a busca mostrar
                // a listagem inteira quando esse era o único campo (fórum #289).
                if (empty($ids)) {
                    $w->orWhereRaw('1 = 0');
                } else {
                    $w->orWhereIn(\Mad\Database\QuerySource::qualify($q, $meta['fk']), $ids);
                }
                return;
            }

            $model   = static::_gridModel($q);
            $relName = $model !== null ? static::_relMethodName($model, $rel) : null;
            if ($relName !== null) {
                try {
                    $w->orWhereHas($relName, function ($sub) use ($col, $like) {
                        $sub->whereLike($col, $like);
                    });
                    return;
                } catch (\Throwable $e) {
                    // método existe mas não é relação → cai no fallback
                }
            }

            $from = static::_fallbackRelTable($q, $rel);
            if ($from === null) {
                static::_warnFallbackRel('busca', $field, $rel);
                return;
            }
            $w->orWhereIn(\Mad\Database\QuerySource::qualify($q, $rel . '_id'), function ($sub) use ($from, $col, $like) {
                $sub->select('id')->from($from)->whereLike($col, $like);
            });
            return;
        }

        // Notação ponto legada ('familia_produto.nome') → subselect na tabela.
        // Com o schema na frente ('bi.grupo.nome') o subselect vai a ela.
        if (str_contains($field, '.')) {
            $parts = explode('.', $field);
            // Identificadores vêm da config de colunas; só plain idents
            // entram no SQL (defesa contra tabela/coluna maliciosa).
            if (count($parts) > 3) {
                return;
            }
            foreach ($parts as $part) {
                if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $part)) {
                    return;
                }
            }
            $col    = array_pop($parts);
            $table  = array_pop($parts);
            $schema = $parts[0] ?? null;
            // Era ignorado: só passa a valer quando a listagem tem a coluna da
            // convenção, para não virar erro de SQL numa tela que funcionava.
            if ($schema !== null && ($model = static::_gridModel($q)) !== null
                && \Mad\Database\ModelAccessors::isColumn($model, $table . '_id') === false) {
                return;
            }
            $from = static::_fallbackRelTable($q, $table, $schema);
            if ($from === null) {
                static::_warnFallbackRel('busca', $field, $table);
                return;
            }
            // Valor (input do usuário) vai PARAMETRIZADO via subquery builder.
            $w->orWhereIn(\Mad\Database\QuerySource::qualify($q, $table . '_id'), function ($sub) use ($from, $col, $like) {
                $sub->select('id')->from($from)->whereLike($col, $like);
            });
            return;
        }

        $field = static::_unbrace($field);

        // Chain profundo / resto de chave: ignora esse OR em vez de emitir SQL
        // inválido (fail-closed, igual _applyColWhere).
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $field)) {
            return;
        }

        $w->orWhereLike(\Mad\Database\QuerySource::qualify($q, $field), $like);
    }

    /**
     * Query builder-native (Fase 4c-2) — as 7 camadas direto no Eloquent Builder,
     * sem camada intermediária. Auto-filters via siblings do trait (F4c-1);
     * col-filters/searchbar/sort inline (mesmos ramos que o grid usa do applyFilter:
     * subselect-in, LIKE, escalar). Paginação fica no _autoQuery (count clonado sem
     * order/limit). onSearch dev aplica a closure searchQuery direto no builder.
     */
    protected function _buildQuery($base = null)
    {
        // $base: fonte alternativa (ex: derived table do MadSeekGrid). Sem ela, a
        // consulta de sourceQuery() quando a tela declara; senão, a tabela do model.
        // Filtro escondido por condição no bloco de filtros (#354): o valor
        // não vale nem para o automático nem para o onSearch da tela.
        $this->_forgetHiddenFilters();
        $source = $base === null ? $this->_sourceBase() : null;
        $q      = $base ?? $source ?? $this->_modelQuery();
        $model  = $this->model ?: null;

        // Exportação dos marcados (preset="export"): só as chaves que o lote
        // já conferiu. Vale para o caminho em fluxo, o carregado e o PDF.
        if ($this->_bulkOnlyIds !== null) {
            $this->_applyBulkOnly($q, $source !== null);
        }

        // (A) período + unit + auto-discovery — siblings builder-native.
        if ($this->autoMergeDashFilters) {
            $this->applyPeriodoToQuery($q, $model);
            $this->applyUnitToQuery($q, $model);
            // Fonte por consulta: sem model para conferir, o filtro só vira
            // `where` quando a consulta tem a coluna (#355).
            $this->applyAutoFiltersToQuery($q, $model, $source !== null ? ['columns' => $this->_sourceColumns($source)] : []);
        }

        // (A2) :filters declarativos do Blade — DSL do metric-card. Subselect
        // desabilitado de propósito (prop pública round-tripa no mad_state).
        if (!empty($this->baseFilters)) {
            \Mad\Database\QuerySource::applyArrayFilters($q, $this->baseFilters, false);
        }

        // (B) onSearch custom — builder-native: onSearch() monta a closure
        // searchQuery, aplicada no builder por _applyOnSearch.
        $mark = $source !== null ? $this->_hookMark($q) : null;
        $this->_applyOnSearch($q, $model);
        if ($source !== null) {
            $this->_scopeHookToSource($q, $mark);   // fw#666
            $this->_adaptSearchQueryToSource();
        }

        // (C) busca global (searchbar).
        $this->_applySearch($q);

        // (D) filtros de coluna legados (filter-popover).
        foreach ($this->filters as $field => $value) {
            if (static::_filterValueIsEmpty($value)) continue;
            $op = $this->filterOps[$field] ?? 'like';
            // Sem cast em $value: range/multi são array e o cast os destruiria.
            $this->_applyColWhere($q, (string) $field, (string) $op, $value);
        }

        // (E) filtros de coluna seguros (col-filter com token criptografado).
        foreach ($this->colFilters as $f) {
            // _filterValueIsEmpty e não empty(): empty('0') é true e engolia o
            // filtro booleano "Não".
            if (static::_filterValueIsEmpty($f['value'] ?? null)) continue;
            $op    = $f['op'] ?? 'like';
            $value = $f['value'];

            if (!empty($f['sub'])) {
                // O template de subselect interpola {value} num bind escalar. Com
                // valor array (range/multi) o preg_replace_callback abaixo faria
                // "Array to string conversion" e bindaria o literal 'Array'.
                if (! is_scalar($value)) {
                    continue;
                }
                // field vem do token assinado (MadStateCrypt); guard de identificador
                // por defesa em profundidade — fail-closed se não for coluna válida.
                if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', (string) $f['field'])
                    || $this->_isVirtualField((string) $f['field'], $q)) {
                    continue;
                }
                // Defesa em profundidade: mesmo vindo do token assinado, rejeita
                // template com terminador de statement / comentário (empilhamento,
                // comment-injection). Um template legítimo nunca os contém. Cobre o
                // caso de colFilters ser envenenado por qualquer canal futuro.
                if (preg_match('/;|--|\/\*|\*\/|\x00/', (string) $f['sub'])) {
                    continue;
                }
                // $f['sub'] é template SQL assinado; o {value} (input do usuário) vira
                // bind posicional ? em vez de ser escapado e inlined. Literal entre
                // aspas ('%{value}%') preserva os wildcards dentro do bind.
                $binds = [];
                $sub = preg_replace_callback(
                    "/'([^'\\\\;]*)\\{value\\}([^'\\\\;]*)'|\\{value\\}/",
                    function ($m) use (&$binds, $value) {
                        $binds[] = ($m[0][0] === "'") ? ($m[1] . $value . ($m[2] ?? '')) : $value;
                        return '?';
                    },
                    $f['sub']
                );
                $q->whereRaw("{$f['field']} in ({$sub})", $binds);
            } else {
                $this->_applyColWhere($q, (string) $f['field'], (string) $op, $value);
            }
        }

        // (E2) filtro avançado do usuário final (<mad-custom-filters>): UM grupo
        // `( … AND/OR … )` com as condições revalidadas contra as defs. Vem
        // depois dos filtros de coluna e antes do sort — o export passa pelo
        // mesmo _buildQuery, então CSV/XLSX/PDF saem filtrados igual à tela.
        $this->_applyCustomFilters($q);

        // (F) sort — _isSortableField guard + OrderGuard anti-injection (emite RAW
        // já validado, nunca orderBy() que escaparia).
        $orderExpr = '';
        $ordered   = false;   // já ordenado no builder (subquery de chain)
        $sortCol   = !empty($this->sortBy) ? $this->_sortableColumn($this->sortBy) : null;
        if ($sortCol !== null) {
            $dir = $this->sortDir === 'desc' ? 'desc' : 'asc';
            // `data|day` ordena pela coluna `data` — o sufixo de granularidade
            // não é identificador SQL e o OrderGuard rejeitaria.
            $sortField = GridRenderHelpers::groupGrainBase($this->sortBy);
            // Coluna calculada: o campo só existe em PHP. Ordena pela FÓRMULA,
            // escrita em SQL — só colunas da tabela (entre aspas do banco),
            // números e operadores, nada que venha da requisição.
            if ($sortCol->evaluate !== '') {
                $evalSql = $this->_evaluateOrderSql($sortCol->evaluate);
                if ($evalSql !== null) {
                    $q->orderByRaw($evalSql . ' ' . $dir);
                    $ordered = true;
                }
            }
            // '{rel->col}' não é identificador SQL — o OrderGuard rejeitaria e a
            // listagem 500 no clique do header. Traduz pra subquery correlacionada
            // (mesma conexão) ou desiste (outra conexão: ORDER BY não atravessa banco).
            elseif (($chain = static::_chainParts($sortField)) !== null) {
                $ordered = $this->_applyChainOrder($q, $chain, $dir);
                if (! $ordered) {
                    static::_warnOnce(
                        'sort-chain:' . $sortField,
                        'ordenação por "' . $sortField . '" ignorada: caminho de relação '
                        . 'sem ORDER BY possível (relação não-belongsTo ou em outra conexão).'
                    );
                }
            } else {
                // Coluna da tabela do model sai com a tabela na frente (join no
                // onSearch com coluna de mesmo nome = ORDER BY ambíguo).
                $plainSort = static::_unbrace($sortField);
                $qualified = \Mad\Database\QuerySource::qualify($q, $plainSort);
                if ($qualified !== $plainSort) {
                    $q->orderBy($qualified, $dir);
                    $ordered = true;
                } else {
                    $orderExpr = $plainSort . ' ' . $dir;
                }
            }
        }
        if (! $ordered && $orderExpr === '') {
            // order-by do Blade (declarativo) / defaultSort da subclasse. Vai
            // termo a termo: chain ('rubrica->codigo desc') não é identificador
            // SQL e ia CRUA pro OrderGuard — exceção "Invalid ORDER BY" = 500 na
            // abertura da tela, sem clique nenhum.
            $declared = $this->baseOrder !== '' ? $this->baseOrder : $this->defaultSort;
            if ($declared !== '') {
                // `defaultSort` é código da tela (como o sourceQuery()), nunca
                // vem do navegador: expressão (`CASE … END`) vale (fw#512).
                $trusted = $this->baseOrder === '';
                $ordered = $this->_applyDeclaredOrder($q, $declared, $trusted) || $ordered;
            }
        } elseif ($orderExpr !== '') {
            \Mad\Database\OrderGuard::validate($orderExpr, 'ORDER BY');
            $q->orderByRaw($orderExpr);
        }

        // (G) quebra: a chave na FRENTE da ordenação (#445) — a mesma regra na
        // tela, no relatório, no PDF e no CSV/XLSX.
        $this->_groupOrdered = $this->_applyGroupOrder($q);

        if (! $this->_groupOrdered && ! $ordered && $orderExpr === '' && $this->_hasDerivedGroup()) {
            static::_warnOnce(
                'group-chain-unordered',
                'quebra por caminho de relação ou por dia/mês/ano sem ordenação declarada '
                . '— os grupos saem na ordem que o banco devolver e podem aparecer '
                . 'repetidos. Declare order-by="campo asc" no <mad-grid>.'
            );
        }

        return $q;
    }

    /** A última consulta montada pelo _buildQuery() saiu ordenada pela quebra (ou não tem quebra). */
    private bool $_groupOrdered = false;

    /**
     * Põe as chaves da quebra na FRENTE da ordenação: cada grupo chega inteiro
     * e contíguo, e a ordenação da tela (clique, `order-by`, `defaultSort`)
     * passa a valer DENTRO de cada grupo. Sem isto a tela (paginada) e o PDF
     * agrupavam na ordem da data enquanto o CSV/XLSX já saía pela chave: três
     * ordens diferentes, e o grupo de uma pessoa partido entre as páginas.
     *
     * Ordenado pela própria chave (clique ou `order-by`): a quebra segue a
     * direção dele. Quebra granular (`data|month`) ordena pela coluna base —
     * o balde acompanha a coluna.
     *
     * false = a quebra não tem ORDER BY possível (fonte que não é Eloquent,
     * caminho de relação noutra conexão ou que não é belongsTo, campo que não
     * é coluna da tabela): a ordenação fica como estava e os grupos saem na
     * ordem de aparição, como antes.
     */
    protected function _applyGroupOrder($q): bool
    {
        $groupFields = $this->_queryGroupFields();
        if ($groupFields === []) {
            return true;
        }
        if (!$q instanceof \Illuminate\Database\Eloquent\Builder) {
            return false;
        }

        $base   = $this->_queryBuilder($q);
        $orders = $base->orders ?? [];
        $binds  = $base->bindings['order'] ?? [];
        $base->orders = null;
        $base->bindings['order'] = [];

        $model = $q->getModel();
        foreach ($groupFields as $field) {
            [$gBase] = GridRenderHelpers::splitGroupGrain((string) $field);
            $dir     = $this->_groupOrderDirection($gBase, $orders, $model->getTable());
            if (($chain = static::_chainParts($gBase)) !== null) {
                if ($this->_applyChainOrder($q, $chain, $dir)) {
                    continue;
                }
            } else {
                $col = static::_unbrace(trim($gBase));
                if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $col) && !$this->_isVirtualField($col, $q)) {
                    $q->orderBy($model->qualifyColumn($col), $dir);
                    continue;
                }
            }

            // Não deu: a ordenação de antes, intacta.
            $base->orders = $orders === [] ? null : $orders;
            $base->bindings['order'] = $binds;

            return false;
        }

        $base->orders = array_merge($base->orders ?? [], $orders);
        $base->bindings['order'] = array_merge($base->bindings['order'] ?? [], $binds);
        // Ordem total: sem a chave primária no fim, as linhas empatadas dentro
        // do grupo saíam numa ordem na tela e noutra no arquivo — e a paginação
        // podia repetir ou pular linha entre uma página e a seguinte.
        static::_orderByKeyLast($q);

        return true;
    }

    /** Chave primária no fim da ordenação (ordem total), sem repetir a que já está lá. */
    private static function _orderByKeyLast(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        // Model sem chave: não há coluna para fechar a ordem (`ORDER BY tabela.` era erro de SQL).
        if ((string) $q->getModel()->getKeyName() === '') {
            return $q;
        }
        $key    = $q->getModel()->getQualifiedKeyName();
        $orders = $q->getQuery()->orders ?? [];
        $last   = end($orders);
        if (is_array($last) && ($last['column'] ?? null) === $key) {
            return $q;
        }

        return $q->orderBy($key);
    }

    /**
     * Campos da quebra para a CONSULTA. No AJAX de um `<mad-grid self>`
     * (página, busca, ordenação, filtro) a quebra do Blade só chega no
     * render, depois da carga: vale a cópia do último render, como as colunas.
     *
     * @return string[]
     */
    private function _queryGroupFields(): array
    {
        if (!empty($this->groupBy) || empty($this->exportGroupConfig['by'])) {
            return $this->_groupFields();
        }
        $declared      = $this->groupBy;
        $this->groupBy = $this->exportGroupConfig['by'];
        try {
            return $this->_groupFields();
        } finally {
            $this->groupBy = $declared;
        }
    }

    /**
     * Direção da chave da quebra: a do usuário quando ele ordena pela própria
     * chave — clique no cabeçalho ou, sem clique, um termo do `order-by` /
     * `defaultSort` —; senão `asc`.
     *
     * @param array<int, array> $orders os `orders` do query builder antes da quebra
     */
    private function _groupOrderDirection(string $gBase, array $orders, string $table): string
    {
        $norm = static fn (string $f): string => str_replace(' ', '', GridRenderHelpers::stripBraces(GridRenderHelpers::groupGrainBase(trim($f))));
        $key  = $norm($gBase);

        $clicked = $this->sortBy !== '' && $this->_sortableColumn($this->sortBy) !== null;
        if ($clicked) {
            if ($norm($this->sortBy) === $key) {
                return $this->sortDir === 'desc' ? 'desc' : 'asc';
            }
        } else {
            $declared = $this->baseOrder !== '' ? $this->baseOrder : $this->defaultSort;
            foreach (explode(',', $declared) as $term) {
                $bits = preg_split('/\s+/', trim($term)) ?: [];
                if (($bits[0] ?? '') !== '' && $norm($bits[0]) === $key) {
                    return strtolower($bits[1] ?? '') === 'desc' ? 'desc' : 'asc';
                }
            }
        }

        // `orderBy()` do `onSearch()` da tela pela própria coluna.
        return static::_orderDirectionFor($orders, $key, $table);
    }

    /**
     * Há quebra cuja chave NÃO é a coluna crua — caminho de relação
     * (`rubrica->codigo`) ou granularidade (`data|day`)?
     *
     * Nos dois casos o banco não ordena pela chave do grupo sozinho: sem
     * `order-by` declarado o mesmo grupo pode aparecer em duas bandas.
     */
    protected function _hasDerivedGroup(): bool
    {
        foreach ($this->_groupFields() as $f) {
            $field = (string) $f;
            if (str_contains($field, '->')) return true;
            if (GridRenderHelpers::splitGroupGrain($field)[1] !== null) return true;
        }
        return false;
    }

    /**
     * Aplica o ORDER BY declarado (`order-by` / `defaultSort`) termo a termo.
     *
     * Termo com caminho de relação vira subquery correlacionada; termo simples
     * segue pelo OrderGuard, como sempre. Caminho sem ORDER BY possível (outra
     * conexão, relação que não é belongsTo) é IGNORADO com aviso — a listagem
     * abre sem essa ordenação em vez de estourar.
     *
     * @return bool algum termo foi aplicado por subquery de relação
     */
    protected function _applyDeclaredOrder($q, string $expr, bool $trusted = false): bool
    {
        $usedChain = false;

        // Expressão da própria tela (`defaultSort = "CASE grupo WHEN 'a' THEN 1
        // ELSE 2 END, codigo"`): o OrderGuard é para o que vem do navegador; o
        // termo-a-termo partiria o CASE nas vírgulas. Vai inteira.
        if ($trusted && ! \Mad\Database\OrderGuard::isSafeOrderBy($expr) && preg_match('/\bCASE\b/i', $expr)) {
            $q->orderByRaw($expr);

            return false;
        }

        foreach (explode(',', $expr) as $term) {
            $term = trim($term);
            if ($term === '') continue;

            $bits  = preg_split('/\s+/', $term) ?: [$term];
            // `order-by="data|day asc"` ordena pela coluna `data` (o sufixo é da
            // QUEBRA); sem o strip o termo iria cru pro OrderGuard = 500 na tela.
            $field = GridRenderHelpers::groupGrainBase($bits[0] ?? '');
            $dir   = strtolower($bits[1] ?? '');
            $simple = count($bits) <= 2 && ($dir === '' || $dir === 'asc' || $dir === 'desc');

            // Accessor do Model sem coluna (`{nome_formatado} asc`): o termo só
            // existe em PHP — fica de fora com aviso; os outros termos seguem.
            if ($simple && $this->_isVirtualField($field, $q)) {
                static::_warnOnce(
                    'order-virtual:' . $field,
                    'ordenação declarada por "' . $field . '" ignorada: é um campo calculado '
                    . 'no Model (accessor), sem coluna na tabela.'
                );
                continue;
            }

            if ($simple && ($chain = static::_chainParts($field)) !== null) {
                if ($this->_applyChainOrder($q, $chain, $dir === 'desc' ? 'desc' : 'asc')) {
                    $usedChain = true;
                } else {
                    static::_warnOnce(
                        'order-chain:' . $field,
                        'ordenação declarada por "' . $field . '" ignorada: caminho de relação '
                        . 'sem ORDER BY possível (relação não-belongsTo ou em outra conexão).'
                    );
                }
                continue;
            }

            // Coluna da tabela do model: com a tabela na frente, como o clique.
            $qualified = $simple ? \Mad\Database\QuerySource::qualify($q, static::_unbrace($field)) : '';
            if ($simple && $qualified !== static::_unbrace($field)) {
                $q->orderBy($qualified, $dir === 'desc' ? 'desc' : 'asc');
                continue;
            }

            // `{nome} asc` (ref embrulhada do editor) não é identificador SQL —
            // desembrulha antes do guard, senão a tela 500 sem clique nenhum.
            $plain = $simple
                ? static::_unbrace($field) . ($dir !== '' ? ' ' . $dir : '')
                : $term;

            \Mad\Database\OrderGuard::validate($plain, 'ORDER BY');
            $q->orderByRaw($plain);
        }

        return $usedChain;
    }

    /**
     * Executa a query: count (clone sem order; perPage=0/export conta tudo) +
     * paginação + eager-load. Tolera Eloquent|Query Builder (derived table do
     * MadSeekGrid — with() só em Eloquent).
     */
    protected function _runQuery($itemsQ): array
    {
        $countQ = clone $itemsQ;
        $countBuilder = $this->_queryBuilder($countQ);
        $countBuilder->orders = null;
        // ORDER BY por subquery (chain '{rel->col}') carrega bindings; zerar só
        // `orders` deixaria binds órfãos e o count estouraria por aridade.
        $countBuilder->bindings['order'] = [];
        if ($this->searchQuery) { ($this->searchQuery)($countQ); }
        $total = (int) $countQ->count();

        if ($this->perPage > 0) {
            $itemsQ->offset(($this->page - 1) * $this->perPage)->limit($this->perPage);
        }
        if ($this->searchQuery) { ($this->searchQuery)($itemsQ); }
        // `with` declarado pela subclasse + o derivado das chains. Sem o
        // derivado, cada `{rel->col}` de coluna ou de quebra dispara um SELECT
        // por linha (50 linhas = 51 consultas).
        $with = $this->with;
        foreach ($this->_autoWith as $rel) {
            if (in_array($rel, $with, true) || array_key_exists($rel, $with)) {
                continue;   // ja declarado (inclusive na forma relacao => closure)
            }
            $with[] = $rel;
        }
        if (!empty($with) && method_exists($itemsQ, 'with')) {
            $itemsQ->with($with);
        }

        // Sem paginação (relatório) é a tabela inteira de uma vez: o que não
        // cabe na memória desta requisição não carrega — a tela pede filtro.
        if ($this->perPage <= 0 && $total > 0 && !$this->_unpagedFits($itemsQ, $total)) {
            $this->_refuseReport($total);
            return ['items' => [], 'total' => 0];
        }

        return ['items' => $itemsQ->get()->all(), 'total' => $total];
    }

    /**
     * A carga de uma vez (sem lotes) cabe? O custo por linha sai de uma
     * amostra das primeiras linhas, em modelo e em linha da tela, mais o
     * desenho da tela quando é para a tela.
     */
    private function _unpagedFits($itemsQ, int $total): bool
    {
        $forScreen = $this->_loadColumns === null;
        if ($forScreen && $this->reportMaxRows > 0 && $total > $this->reportMaxRows) {
            return false;
        }
        $cols   = max(1, count($this->_loadColumns ?? $this->_actionColumns()));
        $render = $forScreen ? (float) $total * $cols * self::REPORT_RENDER_BYTES_PER_CELL : 0.0;
        $budget = static::_freeMemoryBytes() * self::REPORT_MEMORY_SHARE;
        if ($render > $budget) {
            return false;
        }
        if ($total <= 500 || $budget === INF) {
            return true;
        }

        $before = memory_get_usage();
        $sample = (clone $itemsQ)->limit(200)->get()->all();
        $rows   = $this->_normalizeRows($sample);
        $perRow = (memory_get_usage() - $before) / max(1, count($sample));
        unset($sample, $rows);

        return $perRow * $total + $render <= $budget;
    }

    /** Query automática builder-native (Fase 4c-2/4). Conexão do model (Eloquent). */
    protected function _autoQuery(): array
    {
        if (empty($this->model) && !$this->_usesSource()) return ['items' => [], 'total' => 0];
        return $this->_runQuery($this->_buildQuery());
    }

    // ── Relatório em lotes (perPage <= 0) ────────────────────────────────

    /**
     * Métodos que, sobrescritos pelo app, mudam como as linhas nascem dos
     * itens. Com qualquer um deles o relatório carrega como sempre (tudo de
     * uma vez, pelo código do app), só com a guarda de memória do _runQuery.
     */
    private const REPORT_BATCH_HOOKS = [
        'query', '_autoQuery', '_runQuery', '_normalizeRows', '_applyEvaluates', '_buildRows',
        '_postProcessRows', '_applyRunning', '_applyRowDetail', '_resolveGroupLabels',
    ];

    /**
     * Memória que o desenho da TELA gasta por célula: o HTML da linha, o
     * buffer do Blade e a cópia na resposta do AJAX. Medido com 11 colunas:
     * 2 mil linhas = 7,3 MB de HTML e ~33 MB no pico do render + resposta.
     */
    private const REPORT_RENDER_BYTES_PER_CELL = 1500;

    /** Fração da memória livre que a carga do relatório pode usar (o resto é a folga da requisição). */
    private const REPORT_MEMORY_SHARE = 0.8;

    /** As linhas desta carga vieram em lotes, sem itens crus para remontar (ver _buildRows). */
    private bool $_rowsBatched = false;

    /**
     * A consulta do relatório: a da tela (filtros, `onSearch`, busca,
     * ordenação com a quebra na frente, eager-load das chains) com a chave
     * primária no fim — ler em lotes só é estável com ordem total. null =
     * fonte que não é Eloquent
     * (`sourceQuery()` com consulta crua), que carrega de uma vez.
     */
    protected function _reportQuery(): ?\Illuminate\Database\Eloquent\Builder
    {
        $q = $this->_buildQuery();
        if (!$q instanceof \Illuminate\Database\Eloquent\Builder) {
            return null;
        }
        if ($this->searchQuery) { ($this->searchQuery)($q); }

        $with = $this->with;
        foreach ($this->_autoWith as $rel) {
            if (!in_array($rel, $with, true) && !array_key_exists($rel, $with)) {
                $with[] = $rel;
            }
        }
        if (!empty($with)) {
            $q->with($with);
        }

        return static::_orderByKeyLast($q);
    }

    /**
     * As linhas da consulta em lotes de `$size`, cada lote já na forma da
     * tela: colunas calculadas, campos de relação, linha descritiva, rótulos
     * da quebra (somados em $_groupLabelCache) e o delta do saldo acumulado
     * (`__run_src_*`; o acumulado sai depois, sobre todas as linhas, no
     * _applyRunning). Com `$lean`, a linha sai sem o registro (`__record`) e
     * os modelos do lote deixam a memória antes do próximo; com `$keep`, só
     * as chaves listadas ficam na linha. É isso que derruba o custo: em
     * modelo, a linha de 36 colunas custa ~4 KB; enxuta com 11, ~1 KB.
     *
     * Serve à tela e a quem precisar do mesmo resultado por partes.
     *
     * @param GridColumn[]             $columns
     * @param array<string, true>|null $keep    chaves que a linha leva (null = todas)
     * @param int                      $fromPage 1º lote (a janela do relatório por janelas)
     * @return \Generator<int, list<array>>
     */
    protected function _reportBatches(\Illuminate\Database\Eloquent\Builder $q, array $columns, bool $lean, ?int $size = null, ?array $keep = null, int $fromPage = 1): \Generator
    {
        $size      = max(100, $size ?? $this->reportChunkSize);
        $evaluates = [];
        $running   = [];
        foreach ($columns as $col) {
            if (!$col instanceof GridColumn) continue;
            if ($col->evaluate !== '') $evaluates[$col->field] = $col->evaluate;
            if ($col->isRunning()) $running[] = $col;
        }
        $totalLabelTokens = $lean ? $this->_groupTotalLabelTokens() : [];

        for ($page = max(1, $fromPage); ; $page++) {
            $items = (clone $q)->forPage($page, $size)->get()->all();
            $count = count($items);
            if ($count === 0) {
                return;
            }
            if (!empty($evaluates)) {
                $this->_applyEvaluates($items, $evaluates);
            }

            // Os passos por linha leem $_rows: o lote passa por ali.
            $kept        = $this->_rows;
            $this->_rows = $this->_normalizeRows($items);
            $this->_groupLabelCache += $this->_resolveGroupLabels();
            $this->_applyRowDetail();
            $batch       = $this->_rows;
            $this->_rows = $kept;
            unset($items, $kept);

            foreach ($batch as $i => $row) {
                foreach ($running as $col) {
                    $batch[$i]['__run_src_' . $col->fieldKey] = static::_runningDelta($col, $row);
                }
                if ($lean) {
                    // O rótulo do subtotal (group-total-label) resolve DEPOIS,
                    // sem o registro: o token que só ele resolve (accessor,
                    // `{rel->campo}`) vira chave da linha antes (fw#487).
                    foreach ($totalLabelTokens as $tok) {
                        if (!array_key_exists($tok, $batch[$i])) {
                            $v = GridRenderHelpers::rowValue($batch[$i], $tok);
                            if ($v !== null || GridRenderHelpers::rowHasField($batch[$i], $tok)) {
                                $batch[$i][$tok] = $v;
                            }
                        }
                    }
                    unset($batch[$i]['__record']);
                }
                if ($keep !== null) {
                    $batch[$i] = array_intersect_key($batch[$i], $keep);
                }
            }

            yield $batch;
            unset($batch);

            if ($count < $size) {
                return;
            }
        }
    }

    /**
     * O model da grade não tem chave primária (`$primaryKey = null`: tabela de
     * carga sem PK). Sem chave não há ordem total, e ler por página (lotes do
     * relatório, janelas, exportação em fluxo) podia repetir ou pular linha:
     * o relatório e a exportação leem numa consulta só.
     */
    private function _keylessModel(): bool
    {
        return !empty($this->model) && $this->rowIdField() === '';
    }

    /**
     * O relatório pode carregar em lotes? Precisa das colunas (no AJAX de um
     * `<mad-grid self>` elas só chegam no render — aí vale a cópia do estado),
     * da consulta Eloquent e de nenhum gancho de carga sobrescrito pelo app.
     *
     * @param GridColumn[] $columns
     */
    private function _canLoadInBatches(array $columns): bool
    {
        if ($columns === [] || empty($this->model) || $this->_keylessModel()) {
            return false;
        }
        foreach (self::REPORT_BATCH_HOOKS as $method) {
            if ((new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() !== self::class) {
                return false;
            }
        }

        return true;
    }

    /**
     * Alguma coisa da tela lê o REGISTRO da linha (não só os campos)? Então
     * a linha precisa levar o modelo (`__record`). Na exportação só as
     * colunas contam; na tela, também as condições das ações e do destaque.
     * Na dúvida, leva.
     *
     * @param GridColumn[] $columns
     */
    private function _reportNeedsRecord(array $columns, bool $forScreen): bool
    {
        foreach ($columns as $col) {
            if (!$col instanceof GridColumn) continue;
            if ($col->hasTransform || $col->transform !== null || $col->mediaCaption !== ''
                || $col->subtitleField !== '' || $col->codeField !== '') {
                return true;
            }
            $start = trim($col->runningStart);
            if ($col->isRunning() && $start !== '' && !is_numeric($start)) {
                return true;
            }
        }
        if (!$forScreen) {
            return false;
        }
        // AJAX de um `<mad-grid self>` antes do render: as ações e o destaque
        // do Blade ainda não chegaram — sem saber, leva o registro.
        if ($this->_inlineConfig === null && !empty($this->exportColConfigs)) {
            return true;
        }

        $actions = $this->_effectiveActions();
        foreach ($this->_effectiveActionGroups() as $group) {
            $actions = array_merge($actions, $group instanceof GridActionGroup ? $group->actions : []);
        }
        if (($expand = $this->_effectiveRowExpand()) !== null) {
            $actions[] = $expand;
        }
        foreach ($actions as $act) {
            if ($act instanceof GridAction && ($act->hasRowConditions() || $act->transformFn !== null)) {
                return true;
            }
        }
        foreach ($this->_effectiveRowHighlights() as $rule) {
            if (!is_array($rule['when'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * As chaves que a linha enxuta leva, ou null = todas.
     *
     * Na tela só o relatório "puro" corta: sem ações, destaque, linha
     * expansível, seleção nem edição na célula. Esses leem qualquer `{campo}`
     * da linha (parâmetros, navegação, condições), e cortar ali apagaria um
     * valor em silêncio. O que sobra — e tudo o que a exportação lê — são os
     * campos das colunas, a quebra (com a máscara), os totais, o saldo
     * acumulado e a linha descritiva.
     *
     * @param GridColumn[] $columns
     * @return array<string, true>|null
     */
    private function _reportKeepKeys(array $columns, bool $forScreen): ?array
    {
        if ($forScreen) {
            if ($this->selectable || $this->_effectiveActions() !== [] || $this->_effectiveActionGroups() !== []
                || $this->_effectiveRowExpand() !== null || $this->_effectiveRowHighlights() !== []) {
                return null;
            }
            foreach ($columns as $col) {
                if ($col instanceof GridColumn && $col->editable) {
                    return null;
                }
            }
        }

        $groupFields = $this->_groupFields();
        $fields = array_map('strval', array_keys($this->_renderFields));
        $texts  = [$this->rowDetail, $this->groupTotalLabel];
        $keep   = ['id' => true, $this->rowIdField() => true, '__detail' => true];
        foreach ($columns as $col) {
            if (!$col instanceof GridColumn) continue;
            $fields[] = $col->field;
            if ($col->isRunning()) {
                $keep['__run_src_' . $col->fieldKey] = true;
            }
        }
        foreach ($groupFields as $g) {
            $fields[] = (string) $g;
            $fields[] = GridRenderHelpers::splitGroupGrain((string) $g)[0];
        }
        foreach ($this->_groupMasks($groupFields) as $mask) {
            $texts[] = is_string($mask) ? $mask : '';
        }
        foreach ($fields as $f) {
            $bare = GridRenderHelpers::unbraceChain($f);
            $keep[$f] = $keep[$bare] = $keep['{' . $bare . '}'] = $keep[GridRenderHelpers::rowDataKey($f)] = true;
            $texts[] = $f;
        }
        foreach ($texts as $text) {
            if (preg_match_all('/\{([^}|]+)/', (string) $text, $m)) {
                foreach ($m[1] as $tok) {
                    $tok = trim($tok);
                    $keep[$tok] = $keep['{' . $tok . '}'] = true;
                }
            }
        }

        return $keep;
    }

    /**
     * Carga do relatório (perPage <= 0) em lotes, com guarda de memória.
     *
     * Antes de ler, conta: o que nem o desenho da tela comporta é recusado
     * sem tocar nas linhas. Depois, a cada lote, projeta o custo do total
     * pelo que já leu; passou do que sobra nesta requisição, para e recusa.
     * Recusa = a tela pede filtro ($_tooManyRows), nunca o erro fatal de
     * memória que derrubava a requisição com 500.
     *
     * @param GridColumn[] $columns
     */
    private function _loadUnpaged(\Illuminate\Database\Eloquent\Builder $q, array $columns, ?int $total = null): void
    {
        $forScreen = $this->_loadColumns === null;

        // $total: quem chama já contou (o modo por janela conta antes de decidir).
        if ($total === null) {
            $countQ = clone $q;
            $countQ->getQuery()->orders = null;
            $countQ->getQuery()->bindings['order'] = [];
            $total = (int) $countQ->count();
        }

        $this->_rawItems        = [];
        $this->_rows            = [];
        $this->_evaluated       = [];
        $this->_groupLabelCache = [];
        $this->_total           = $total;

        $render = $forScreen ? (float) $total * max(1, count($columns)) * self::REPORT_RENDER_BYTES_PER_CELL : 0.0;
        $budget = static::_freeMemoryBytes() * self::REPORT_MEMORY_SHARE;
        if (($forScreen && $this->reportMaxRows > 0 && $total > $this->reportMaxRows) || $render > $budget) {
            $this->_refuseReport($total);
            return;
        }

        $lean    = !$this->_reportNeedsRecord($columns, $forScreen);
        $keep    = $lean ? $this->_reportKeepKeys($columns, $forScreen) : null;
        $start   = memory_get_usage();
        $rows    = [];
        $refused = false;
        $this->_withExportSnapshot($q, function () use ($q, $columns, $lean, $keep, $total, $render, $budget, $start, &$rows, &$refused): void {
            foreach ($this->_reportBatches($q, $columns, $lean, null, $keep) as $batch) {
                foreach ($batch as $row) {
                    $rows[] = $row;
                }
                unset($batch);
                $loaded = count($rows);
                if ($loaded < $total && (memory_get_usage() - $start) / $loaded * $total + $render > $budget) {
                    $refused = true;
                    return;
                }
            }
        });
        if ($refused) {
            $rows = [];
            $this->_refuseReport($total);
            return;
        }

        $this->_rows = $rows;
        unset($rows);
        $this->_applyRunning($columns);
        foreach ($columns as $col) {
            if ($col instanceof GridColumn && $col->evaluate !== '') {
                $this->_evaluated[$col->field] = true;
            }
        }
        $this->_rowsBatched    = true;
        $this->_rowsFromInline = $this->_inlineConfig !== null;
    }

    /**
     * O relatório foi lido em lotes ANTES de as colunas e a quebra do Blade
     * chegarem (mount() da subclasse, ou a carga que antecede uma ação AJAX).
     * Linha com o registro remonta dele, como a carga de uma vez sempre fez;
     * linha enxuta não tem de onde remontar e lê de novo, já com o Blade.
     *
     * @param GridColumn[] $columns
     */
    private function _rebuildBatchedRows(array $columns): void
    {
        $records = [];
        foreach ($this->_rows as $row) {
            if (!isset($row['__record'])) {
                $this->loadData();
                return;
            }
            $records[] = $row['__record'];
        }

        $this->_rows        = [];
        $this->_rawItems    = $records;
        $this->_rowsBatched = false;
        unset($records);
        $this->_buildRows($columns);
    }

    /** Relatório grande demais: nenhuma linha, e a tela pede filtro. */
    private function _refuseReport(int $total): void
    {
        $this->_rows            = [];
        $this->_rawItems        = [];
        $this->_groupLabelCache = [];
        $this->_total           = 0;
        $this->_tooManyRows     = max(1, $total);
        static::_warnOnce(
            'report-too-many',
            "relatório sem paginação com {$total} linhas não coube na memória desta requisição — "
            . 'a tela pediu filtro em vez de carregar.'
        );
    }

    /** Texto da tela/aviso quando o relatório não coube ($_tooManyRows). */
    public function reportTooManyMessage(): string
    {
        $locale = function_exists('app') ? (string) app()->getLocale() : '';
        $n   = number_format($this->_tooManyRows, 0, '', str_starts_with($locale, 'en') ? ',' : '.');
        $msg = __('grid.report_too_many', ['total' => $n]);

        return $msg === 'grid.report_too_many'
            ? "Este relatório tem {$n} registros, mais do que dá para mostrar de uma vez. Use os filtros para reduzir e gere de novo."
            : $msg;
    }

    /** A consulta na tabela do `$model` — o ponto de partida de toda listagem sem fonte própria. */
    private function _modelQuery()
    {
        if (empty($this->model)) {
            throw new \LogicException(static::class . ': a listagem não tem $model'
                . ($this->_usesSource() ? ' e sourceQuery() devolveu null.' : '.'));
        }

        return $this->model::query();
    }

    /**
     * Detecta campos com {relacao->campo} nas colunas para uso no render().
     *
     * A QUEBRA entra junto: `group-by="rubrica->codigo"` precisa da chave
     * materializada na linha (`$row['rubrica->codigo']`), senao o achatamento
     * de grupos, o reset do saldo acumulado e a mascara procuram uma chave que
     * nao existe e tudo cai num grupo vazio so — em silencio.
     *
     * O mesmo levantamento produz o eager-load: cada chain vira a relacao
     * correspondente no `with()` da consulta, senao materializar a chave
     * custaria uma consulta por linha.
     */
    protected function _detectRenderFields(array $columns): void
    {
        $this->_columnFields = array_values(array_map(static fn ($c) => (string) $c->field, $columns));
        $this->_renderFields = GridRenderHelpers::detectRenderFields($columns)
            + GridRenderHelpers::groupRenderFields($this->_groupFields());

        $this->_autoWith = GridRenderHelpers::deriveEagerLoads(
            array_keys($this->_renderFields),
            $this->model ?: null
        );
        $this->_renderFieldsDetected = true;
    }

    /** Valor de um campo na linha tolerando `{a->b}` / `a->b` / `__record`. */
    protected static function _rowValue(array $row, string $field): mixed
    {
        return GridRenderHelpers::rowValue($row, $field);
    }

    /** Normaliza itens para array puro (delega ao helper compartilhado). */
    protected function _normalizeRows(array $items): array
    {
        return GridRenderHelpers::normalizeRows($items, $this->_renderFields, $this->_columnFields);
    }

    /**
     * Totalizadores das linhas CARREGADAS ($_rows) — a página, na tela; tudo,
     * na exportação (que carrega sem paginar). O rodapé da tela é o
     * _footerTotals(), que parte deste e troca pelo total do banco.
     */
    protected function _computeTotals(array $columns): array
    {
        return GridRenderHelpers::computeTotals($this->_rows, $columns, $this->_totalsFromCells);
    }

    /**
     * O total desta coluna vem do que as células mostram (fórum #426)? Decide
     * pelas linhas carregadas e guarda a resposta — o total do grupo, feito
     * antes ou depois do rodapé, pergunta a mesma coisa.
     */
    protected function _totalFromCells(GridColumn $col): bool
    {
        if (!GridCellTotals::candidate($col)) {
            return false;
        }
        if (!array_key_exists($col->field, $this->_totalsFromCells)) {
            $raw = GridRenderHelpers::computeRawTotals($this->_rows, [$col]);
            $this->_totalsFromCells[$col->field] = GridCellTotals::fromRows($col, $this->_rows, $raw[0] ?? 0) !== null;
        }

        return $this->_totalsFromCells[$col->field];
    }

    /**
     * Métodos que, sobrescritos pelo app, mudam as linhas ou a conta do total.
     * Com qualquer um deles sobrescrito o rodapé fica com o que o código do app
     * calcula (as linhas carregadas), sem consulta de total no banco.
     */
    private const TOTALS_QUERY_HOOKS = [
        'query', '_autoQuery', '_runQuery', '_buildQuery', 'loadData', '_normalizeRows',
        '_applyEvaluates', '_computeTotals',
    ];

    /**
     * O rodapé de totais da TELA: campo => texto.
     *
     * Regra: o rodapé soma o RESULTADO INTEIRO da listagem — todas as linhas
     * que passam pelos filtros, pela busca e pelo filtro fixo —, não a página
     * exibida. É o mesmo número em qualquer página, com qualquer "Por página"
     * e ordenação, e o mesmo "TOTAL GERAL" da exportação.
     *
     * O total vem de UMA consulta agregada no banco (GridTotalsQuery), feita
     * no render: depois de editar na célula ou excluir, o número já é o novo.
     * Listagem sem paginação (`per-page="0"`, o relatório) tem todas as linhas
     * carregadas e soma em PHP, como a exportação.
     *
     * Coluna que o banco não calcula igual ao PHP (caminho de relação, saldo
     * acumulado, atributo calculado no Model, `query()` próprio) continua
     * somando a página — e entra em $_totalsPageOnly quando há mais linhas do
     * que a página mostra, para a tela dizer "nesta página".
     *
     * @param GridColumn[] $columns
     * @return array<string, string>
     */
    protected function _footerTotals(array $columns): array
    {
        $this->_totalsPageOnly = [];

        // Relatório que pediu filtro (grande demais): sem linhas na tela, um
        // "0,00" no rodapé pareceria o total de verdade.
        if ($this->_tooManyRows > 0) {
            return [];
        }

        $totals = $this->_computeTotals($columns);
        if ($totals === [] || !$this->_dataLoaded || $this->perPage <= 0) {
            return $totals;
        }

        $partial = $this->_total > count($this->_rows);
        $grand   = $this->_grandTotals($columns);

        foreach ($columns as $i => $col) {
            if (!($col instanceof GridColumn) || empty($col->totalFunc) || !isset($totals[$col->field])) {
                continue;
            }
            // Total que vem das células (fórum #426): o banco soma o valor cru,
            // que o transformador não vê. Fica a conta das linhas carregadas.
            if (array_key_exists($i, $grand) && empty($this->_totalsFromCells[$col->field])) {
                $totals[$col->field] = GridRenderHelpers::renderTotal($col, $grand[$i]);
            } elseif ($partial) {
                $this->_totalsPageOnly[$col->field] = true;
            }
        }

        return $totals;
    }

    /**
     * Total geral no banco: índice da coluna => número, só das colunas que o
     * banco calcula. [] quando esta listagem não tem consulta que se possa
     * agregar (sem Model, consulta montada pelo código do app).
     *
     * @param GridColumn[] $columns
     * @return array<int, int|float>
     */
    protected function _grandTotals(array $columns): array
    {
        $source = $this->_usesSource();
        if (!$source && (empty($this->model) || !is_subclass_of($this->model, \Illuminate\Database\Eloquent\Model::class))) {
            return [];
        }
        foreach (self::TOTALS_QUERY_HOOKS as $method) {
            if ((new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() !== self::class) {
                return [];
            }
        }

        try {
            // A MESMA consulta da tela: _buildQuery() + o closure do onSearch(),
            // como o _runQuery() faz para contar as linhas.
            $q = $this->_buildQuery();
            // Fonte por consulta (sourceQuery): o total sai da tabela derivada.
            if ($source && $q instanceof \Illuminate\Database\Query\Builder) {
                if ($this->searchQuery) { ($this->searchQuery)($q); }

                return GridTotalsQuery::sourceTotals($q, $columns);
            }
            if (!$q instanceof \Illuminate\Database\Eloquent\Builder) {
                return [];
            }
            if ($this->searchQuery) { ($this->searchQuery)($q); }

            return GridTotalsQuery::totals($q, $columns);
        } catch (\Throwable $e) {
            // Banco que recusa a conta (tipo exótico, driver sem a conversão):
            // o rodapé fica com a soma da página em vez de derrubar a listagem.
            static::_warnOnce(
                'grand-totals',
                'total geral do rodapé indisponível — o rodapé soma a página. '
                . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300)
            );

            return [];
        }
    }

    /** @var array Cache de labels resolvidos para groupMask {relacao->campo} */
    protected array $_groupLabelCache = [];

    /**
     * Pre-resolve placeholders de relacionamento no groupMask.
     * Chamado DENTRO de loadData(); relacoes resolvem via lazy-load do Eloquent.
     */
    protected function _resolveGroupLabels(): array
    {
        $fields = $this->_groupFields();
        if (empty($fields)) return [];

        $masks      = $this->_groupMasks($fields);
        $transforms = $this->_groupTransforms($fields);

        $cache = [];
        foreach ($fields as $i => $field) {
            $mask = $masks[$i] ?? '';
            // Nível com transformer (fórum #484): o título sai daqui, com o
            // registro da linha à mão — o relatório por janelas lê este cache.
            if (($transforms[$i] ?? '') !== '') {
                foreach ($this->_rows as $row) {
                    $val      = (string)(static::_rowValue($row, $field) ?? '');
                    $cacheKey = $field . ':' . $val;
                    if (array_key_exists($cacheKey, $cache)) {
                        continue;
                    }
                    $label = $this->_groupLevelLabel($i, $field, (string) $mask, $val, $row);
                    if ($label === null && $mask && strpos($mask, '{') !== false) {
                        $label = static::_renderMask($mask, $row);
                    }
                    if ($label !== null) {
                        $cache[$cacheKey] = $label;
                    }
                }
                continue;
            }
            if (!$mask || strpos($mask, '{') === false) continue;

            // Coleta valores unicos deste campo + um sample row. O balde VAZIO
            // (data nula) entra junto: sem ele a banda desse grupo caía no
            // fallback de str_replace e imprimia o token da máscara cru.
            $uniqueVals = [];
            foreach ($this->_rows as $row) {
                $val = (string)(static::_rowValue($row, $field) ?? '');
                if (!array_key_exists($val, $uniqueVals)) {
                    $uniqueVals[$val] = $row;
                }
            }

            foreach ($uniqueVals as $val => $sampleRow) {
                $cache[$field . ':' . $val] = static::_renderMask($mask, $sampleRow);
            }
        }
        return $cache;
    }

    /**
     * Campos de quebra normalizados (string simples, "a,b" já explodido pelo
     * _renderInlineGrid, ou array). 4 linhas que viviam duplicadas.
     *
     * @return string[]
     */
    protected function _groupFields(): array
    {
        $fields = is_array($this->groupBy)
            ? array_values(array_filter($this->groupBy))
            : (empty($this->groupBy) ? [] : [$this->groupBy]);

        if (empty($fields)) {
            return $fields;
        }

        // Granularidade (`data_venda|day`): sufixo desconhecido cai fora com
        // aviso — ver GridRenderHelpers::normalizeGroupField.
        $fields = array_map(
            fn ($f) => GridRenderHelpers::normalizeGroupField((string) $f),
            $fields
        );

        if (empty($this->model)) {
            return $fields;
        }

        // Fail-closed: quebra por relação que o model não tem como resolver
        // (nem relação declarada, nem model homônimo pela convenção de FK)
        // jogaria TODAS as linhas num grupo de valor vazio, sem sinal nenhum.
        // Ignorar o nível com aviso é menos pior do que a tela mentir.
        $out = [];
        foreach ($fields as $field) {
            $f = (string) $field;
            // A validação é sobre o campo BASE: `venda->data|day` é a MESMA
            // relação de `venda->data`; o sufixo só diz como o valor vira chave.
            $base = GridRenderHelpers::groupGrainBase($f);
            if (! str_contains($base, '->') || GridRenderHelpers::isResolvableChain($this->model, $base)) {
                $out[] = $field;
                continue;
            }
            static::_warnOnce(
                'group-chain:' . $f,
                'quebra por "' . $f . '" ignorada: ' . $this->model . ' não declara a relação "'
                . trim(explode('->', GridRenderHelpers::unbraceChain($base))[0])
                . '" nem existe model com esse nome. Corrija o group-by do <mad-grid>.'
            );
        }

        return $out;
    }

    /**
     * Máscara por nível de quebra (string única replicada, ou array).
     *
     * @param string[] $fields
     * @return string[]
     */
    protected function _groupMasks(array $fields): array
    {
        return is_array($this->groupMask)
            ? $this->groupMask
            : array_fill(0, count($fields), (string)$this->groupMask);
    }

    /**
     * Transformer por nível de quebra (`group-transform`, fórum #484): texto
     * único vale para todos os níveis, como o group-mask; array = um por nível.
     *
     * @param string[] $fields
     * @return string[] '' = nível sem transformer
     */
    protected function _groupTransforms(array $fields): array
    {
        $raw = $this->groupTransform;
        $out = is_array($raw)
            ? array_values($raw)
            : array_fill(0, count($fields), (string) $raw);

        return array_map(fn ($t) => is_string($t) ? trim($t) : '', $out);
    }

    /** Algum nível da quebra declara transformer? */
    protected function _hasGroupTransform(): bool
    {
        $raw = $this->groupTransform;
        if (is_array($raw)) {
            foreach ($raw as $t) {
                if (is_string($t) && trim($t) !== '') {
                    return true;
                }
            }

            return false;
        }

        return trim((string) $raw) !== '';
    }

    /** @var array<string, string|null> nível+campo+valor => texto do transformer */
    private array $_groupTransformMemo = [];

    /**
     * Título de um grupo de nível com transformer, combinado com a máscara (a
     * máscara vence; o transformer troca só o valor do próprio campo nela).
     * Uma chamada do transformer por valor de grupo nesta carga, nunca por
     * linha. null = nível sem transformer, ou sem texto (valor vazio, erro,
     * transformer apagado): quem chama mantém o rótulo de sempre.
     */
    protected function _groupLevelLabel(int $level, string $field, string $mask, string $value, array $row): ?string
    {
        $raw = is_array($this->groupTransform)
            ? (array_values($this->groupTransform)[$level] ?? '')
            : $this->groupTransform;
        $ref = is_string($raw) ? trim($raw) : '';
        if ($ref === '') {
            return null;
        }

        $memoKey = $level . "\x1F" . $field . "\x1F" . $value;
        if (!array_key_exists($memoKey, $this->_groupTransformMemo)) {
            $this->_groupTransformMemo[$memoKey] = GridRenderHelpers::groupTransformText(
                $ref, $field, static::_rowValue($row, $field) ?? $value, $row
            );
        }
        $text = $this->_groupTransformMemo[$memoKey];
        if ($text === null) {
            return null;
        }

        return GridRenderHelpers::groupMaskWithText(
            $field, $mask, $text, $row,
            fn (string $m, array $r) => static::_renderMask($m, $r)
        );
    }

    /**
     * Renderiza uma máscara `{campo}` / `{campo|formatter}` / `{rel->campo}`
     * contra uma linha. Ponto ÚNICO usado por group-mask, row-detail e
     * group-total-label.
     *
     * Devolve TEXTO PURO: o formatter sai do \Mad\Support\ValueFormatter (o
     * mesmo catálogo do formatter-select do editor) e NÃO do
     * GridColumn::renderValue, que devolve HTML — o Blade imprime a máscara com
     * `{{ }}` e o HTML apareceria escapado na tela.
     *
     * Token desconhecido fica CRU (`{foo}`), sinalizando o erro em vez de
     * apagar silenciosamente o pedaço da máscara.
     */
    protected static function _renderMask(string $mask, array $row): string
    {
        if ($mask === '' || strpos($mask, '{') === false) {
            return $mask;
        }

        return (string) preg_replace_callback('/\{([^}]+)\}/', function ($m) use ($row) {
            $token = $m[1];
            $fmt   = '';
            if (strpos($token, '|') !== false) {
                [$token, $fmt] = explode('|', $token, 2);
                $fmt = trim($fmt);
            }
            $key = trim($token);

            // Chave direta, a outra grafia da chain (`{a->b}` ↔ `a->b`) e, em
            // último caso, o próprio registro da linha. O fallback antigo
            // instanciava `new ucfirst($rel)` — classe que nunca existiu no
            // namespace dos models — e por isso `{vendedor->nome}` numa máscara
            // de quebra saía LITERAL na tela.
            $val = GridRenderHelpers::rowValue($row, $key);

            if ($val === null) {
                // Campo que EXISTE na linha e está vazio (data nula) renderiza
                // vazio; token que a linha não tem continua CRU, sinalizando o
                // erro. Antes os dois saíam crus e a banda de um grupo sem data
                // levava `{data|date}` literal para a tela, o CSV e o PDF.
                return GridRenderHelpers::rowHasField($row, $key) ? '' : $m[0];
            }
            if (is_array($val) || (is_object($val) && ! method_exists($val, '__toString'))) {
                return $m[0];
            }

            // `{data|day}` / `|month` / `|year` / `|week`: os MESMOS baldes do
            // `group-by="data|day"`, para a máscara poder repetir o rótulo que
            // a quebra já produz. Não entram no catálogo do ValueFormatter (que
            // é lockstep com o formatter-select do editor) — `{data|date}` e os
            // demais `date*` continuam valendo aqui, inalterados.
            if ($fmt !== '' && in_array(strtolower($fmt), GridRenderHelpers::GROUP_GRAINS, true)) {
                return GridRenderHelpers::groupGrainLabel(
                    GridRenderHelpers::groupGrainKey($val, $fmt),
                    $fmt
                );
            }

            return $fmt !== ''
                ? \Mad\Support\ValueFormatter::apply($val, $fmt)
                : (string) $val;
        }, $mask);
    }

    /**
     * Rótulo do sub-total da quebra. `{group}` = o label do grupo; o resto da
     * máscara resolve contra a primeira linha do grupo (mesma sintaxe do
     * group-mask, formatter incluído).
     */
    /**
     * Tokens do group-total-label (sem `{group}` e sem `|formatter`).
     *
     * @return list<string>
     */
    protected function _groupTotalLabelTokens(): array
    {
        if ($this->groupTotalLabel === '' || !preg_match_all('/\{([^}|]+)/', $this->groupTotalLabel, $m)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('trim', $m[1]),
            fn (string $t) => $t !== '' && $t !== 'group'
        )));
    }

    protected function _groupTotalLabelFor(string $groupLabel, array $sampleRow): string
    {
        if ($this->groupTotalLabel === '') {
            return '';
        }

        return static::_renderMask(
            str_replace('{group}', $groupLabel, $this->groupTotalLabel),
            $sampleRow
        );
    }

    /** Produz lista achatada de itens (group/row/group-total) para o template. */
    protected function _computeGroupData(array $columns): array
    {
        $fields = $this->_groupFields();
        if (empty($fields)) return [];

        $items = $this->_flattenGroups($this->_rows, $fields, $this->_groupMasks($fields), 0, $columns);

        return $this->_wholeGroupNumbers($items, $fields, $columns);
    }

    /**
     * Métodos que, sobrescritos pelo app, mudam a conta do grupo: com qualquer
     * um deles o grupo fica com o que o código do app calcula (a página).
     */
    private const GROUP_TOTALS_HOOKS = ['_flattenGroups', '_computeTotalsForRows'];

    /** Números do grupo inteiro já consultados nesta carga: caminho => [n, totais]. */
    private array $_wholeGroupMemo = [];

    /**
     * Na tela paginada, o grupo que atravessa a página conta e soma o GRUPO
     * INTEIRO (#445): o cabeçalho dizia "2 registros" e o subtotal somava só
     * as linhas desta página, enquanto o Excel trazia as 10 linhas da pessoa.
     *
     * Com a quebra na frente da ordenação os grupos são contíguos: só o grupo
     * (de cada nível) que contém a PRIMEIRA linha da página — se há página
     * antes — e o que contém a ÚLTIMA — se há linhas depois — podem estar
     * partidos; os do meio já vieram inteiros. Para esses, UMA consulta
     * agregada cada (GridTotalsQuery), com os mesmos filtros, busca e
     * `onSearch` do rodapé, filtrada pela chave do grupo.
     *
     * O que o banco não calcula igual ao PHP (coluna calculada sem tradução,
     * `total="last"`, saldo acumulado, campo de relação, accessor) fica com a
     * conta da página, como no rodapé; chave que não vira filtro no banco
     * idem para o grupo todo.
     *
     * @param array<int, array> $items  o achatamento da página
     * @param string[]          $fields campos de quebra
     * @param GridColumn[]      $columns
     */
    private function _wholeGroupNumbers(array $items, array $fields, array $columns): array
    {
        if ($this->perPage <= 0 || !$this->_dataLoaded || $this->_tooManyRows > 0 || !$this->_groupOrdered
            || $this->_rows === [] || $this->_total <= count($this->_rows) || !$this->_canAggregateGroups()) {
            return $items;
        }

        $before = $this->page > 1;
        $after  = ($this->page - 1) * $this->perPage + count($this->_rows) < $this->_total;

        // Grupos de cada nível: o que abre a página (cadeia antes da 1ª linha)
        // e o último de cada nível (contém a última linha).
        $first = [];
        $last  = [];
        $path  = [];
        $seenRow = false;
        foreach ($items as $i => $item) {
            if ($item['type'] === 'row') {
                $seenRow = true;
                continue;
            }
            if ($item['type'] !== 'group') {
                continue;
            }
            $level = (int) $item['level'];
            $path  = array_slice($path, 0, $level);
            $path[] = (string) $item['value'];
            if (!$seenRow) {
                $first[$level] = [$i, $path];
            }
            $last[$level] = [$i, $path];
        }

        $targets = [];
        foreach ([[$before, $first], [$after, $last]] as [$wanted, $groups]) {
            if ($wanted) {
                foreach ($groups as [$i, $p]) {
                    $targets[$i] = $p;
                }
            }
        }

        foreach ($targets as $i => $p) {
            $whole = $this->_wholeGroup($p, $fields, $columns, $items, $i);
            if ($whole === null) {
                continue;
            }
            [$n, $raw] = $whole;
            // Menos linhas no banco do que na página: a chave não filtrou o
            // mesmo grupo (valor que o Model transforma) — fica a página.
            if ($n <= (int) $items[$i]['count']) {
                continue;
            }

            $totals = $items[$i]['totals'] ?? [];
            foreach ($raw as $c => $value) {
                $col = $columns[$c] ?? null;
                // Total que vem das células (fórum #426): o do banco não vale.
                if ($col instanceof GridColumn && $this->_totalFromCells($col)) {
                    continue;
                }
                if ($col instanceof GridColumn && isset($totals[$col->field])) {
                    $totals[$col->field] = GridRenderHelpers::renderTotal($col, $value);
                }
            }
            $items[$i]['count']  = $n;
            $items[$i]['totals'] = $totals;

            // O rodapé do grupo: o 1º group-total do mesmo nível depois dele.
            $level = $items[$i]['level'];
            for ($j = $i + 1, $max = count($items); $j < $max; $j++) {
                if ($items[$j]['type'] === 'group' && $items[$j]['level'] <= $level) {
                    break;
                }
                if ($items[$j]['type'] === 'group-total' && $items[$j]['level'] === $level) {
                    $items[$j]['totals'] = $totals;
                    break;
                }
            }
        }

        return $items;
    }

    /**
     * Contagem e totais de UM grupo no banco: [n, índice da coluna => número],
     * ou null quando não dá (chave que não vira filtro, consulta que não se
     * agrega, banco que recusa).
     *
     * @param string[]          $path   valor de cada nível até o grupo
     * @param array<int, array> $items  o achatamento (a 1ª linha do grupo dá os valores crus)
     */
    private function _wholeGroup(array $path, array $fields, array $columns, array $items, int $at): ?array
    {
        $memoKey = json_encode($path);
        if (array_key_exists($memoKey, $this->_wholeGroupMemo)) {
            return $this->_wholeGroupMemo[$memoKey];
        }

        $sample = null;
        for ($j = $at + 1, $max = count($items); $j < $max; $j++) {
            if ($items[$j]['type'] === 'row') {
                $sample = $items[$j]['data'];
                break;
            }
        }

        $out = null;
        try {
            $q = $this->_buildQuery();
            if ($sample !== null && $q instanceof \Illuminate\Database\Eloquent\Builder) {
                if ($this->searchQuery) { ($this->searchQuery)($q); }
                $ok = true;
                foreach (array_keys($path) as $level) {
                    if (!$this->_whereGroupKey($q, (string) $fields[$level], $sample)) {
                        $ok = false;
                        break;
                    }
                }
                $res = $ok ? GridTotalsQuery::groupTotals($q, $columns) : null;
                $out = $res === null ? null : [(int) $res['n'], $res['totals']];
            }
        } catch (\Throwable $e) {
            static::_warnOnce(
                'group-totals',
                'contagem e subtotal do grupo inteiro indisponíveis — o grupo partido entre páginas mostra a página. '
                . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 300)
            );
        }

        return $this->_wholeGroupMemo[$memoKey] = $out;
    }

    /**
     * Filtra a consulta pela chave de UM nível da quebra, com o valor CRU que
     * o banco guarda (lido do registro da linha), na mesma expressão que a
     * ordena: coluna da tabela, subquery do caminho de relação, ou o intervalo
     * do balde (`data|month` = do dia 1 ao dia 1 do mês seguinte).
     *
     * false = não dá para filtrar igual ao agrupamento do PHP (campo sem
     * coluna, accessor que muda o valor, relação noutra conexão).
     */
    private function _whereGroupKey(\Illuminate\Database\Eloquent\Builder $q, string $field, array $row): bool
    {
        [$gBase, $grain] = GridRenderHelpers::splitGroupGrain($field);
        $record = $row['__record'] ?? null;
        if (!$record instanceof \Illuminate\Database\Eloquent\Model) {
            return false;
        }
        $model = $q->getModel();

        if (($chain = static::_chainParts($gBase)) !== null) {
            $col   = array_pop($chain);
            $metas = $this->_chainRelMetas($chain, get_class($model), $model);
            $sub   = $metas === null ? null : $this->_chainOrderSub($metas, $col, $model->getTable(), 0);
            if ($sub === null) {
                return false;
            }
            $owner = GridRenderHelpers::resolveObjectPath($record, implode('->', $chain));
            if ($owner !== null && !static::_keyColumnReadable($owner, $col)) {
                return false;
            }
            $sql   = '(' . $sub->toSql() . ')';
            $binds = $sub->getBindings();
            $raw   = $owner?->getRawOriginal($col);
            $keyModel = $owner ?? new ($metas[count($metas) - 1]['class'])();
        } else {
            $col = static::_unbrace(trim($gBase));
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $col) || !static::_keyColumnReadable($record, $col)) {
                return false;
            }
            $sql   = $q->getQuery()->getGrammar()->wrap($model->qualifyColumn($col));
            $binds = [];
            $raw   = $record->getRawOriginal($col);
            $keyModel = $record;
        }

        if ($grain !== null) {
            $key = (string) (static::_rowValue($row, $field) ?? '');
            if ($key === '') {
                $q->whereRaw($sql . ' is null', $binds);
                return true;
            }
            // Balde de data sobre coluna numérica (epoch): o intervalo em texto não vale.
            $types = GridExportSourceTypes::tableColumns($keyModel);
            $range = static::_groupGrainRange($key, $grain);
            if ($range === null || $types === null || ($types[$col] ?? true)) {
                return false;
            }
            $q->whereRaw($sql . ' >= ? and ' . $sql . ' < ?', [...$binds, $range[0], ...$binds, $range[1]]);
            return true;
        }

        if ($raw === null) {
            $q->whereRaw($sql . ' is null', $binds);
        } else {
            $q->whereRaw($sql . ' = ?', [...$binds, $raw]);
        }

        return true;
    }

    /**
     * A coluna da chave sai do banco como a linha a mostra? Precisa vir no
     * registro e não passar por accessor (que mudaria o valor agrupado).
     */
    private static function _keyColumnReadable(mixed $record, string $col): bool
    {
        return $record instanceof \Illuminate\Database\Eloquent\Model
            && array_key_exists($col, $record->getAttributes())
            && !$record->hasGetMutator($col)
            && !(method_exists($record, 'hasAttributeGetMutator') && $record->hasAttributeGetMutator($col));
    }

    /**
     * Intervalo [início, fim) de um balde da quebra granular, em `Y-m-d` —
     * compara igual em coluna de data e de data e hora em todos os bancos.
     *
     * @return array{0:string, 1:string}|null null = chave que não é balde
     */
    private static function _groupGrainRange(string $key, string $grain): ?array
    {
        [$format, $step] = match (strtolower($grain)) {
            'day'   => ['Y-m-d', '+1 day'],
            'week'  => ['o-\WW', '+7 days'],
            'month' => ['Y-m', '+1 month'],
            'year'  => ['Y', '+1 year'],
            default => [null, null],
        };
        if ($format === null) {
            return null;
        }
        if ($grain === 'week') {
            if (!preg_match('/^(\d{4})-W(\d{2})$/', $key, $m)) {
                return null;
            }
            $start = (new \DateTimeImmutable('2000-01-01'))->setISODate((int) $m[1], (int) $m[2]);
        } else {
            $start = \DateTimeImmutable::createFromFormat('!' . $format, $key);
        }
        if (!$start || $start->format($format) !== $key) {
            return null;
        }

        return [$start->format('Y-m-d'), $start->modify($step)->format('Y-m-d')];
    }

    /**
     * A listagem tem consulta que se agrega por grupo? A mesma régua do total
     * geral do rodapé (_grandTotals) mais os ganchos da conta do grupo.
     */
    private function _canAggregateGroups(): bool
    {
        if ($this->_usesSource() || empty($this->model) || !is_subclass_of($this->model, \Illuminate\Database\Eloquent\Model::class)) {
            return false;
        }
        foreach ([...self::TOTALS_QUERY_HOOKS, ...self::GROUP_TOTALS_HOOKS] as $method) {
            if ((new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() !== self::class) {
                return false;
            }
        }

        return true;
    }

    /**
     * Achata grupos aninhados recursivamente em lista sequencial para o Blade.
     *
     * Cada item pode ser:
     *   ['type'=>'group',       'level'=>N, 'label'=>'...', 'field'=>'...', 'value'=>'...', 'count'=>N]
     *   ['type'=>'row',         'level'=>N, 'data'=>[...row array...]]
     *   ['type'=>'group-total', 'level'=>N, 'label'=>'...', 'totals'=>[...]]
     */
    protected function _flattenGroups(array $rows, array $fields, array $masks, int $depth, array $columns): array
    {
        if (empty($fields)) {
            $items = [];
            foreach ($rows as $row) {
                $items[] = ['type' => 'row', 'level' => $depth, 'data' => $row];
            }
            return $items;
        }

        $field           = $fields[0];
        $mask            = $masks[0] ?? '';
        $remainingFields = array_slice($fields, 1);
        $remainingMasks  = array_slice($masks, 1);

        // Agrupa preservando a ordem de aparição
        $grouped = [];
        $order   = [];
        foreach ($rows as $row) {
            $val = (string)(static::_rowValue($row, $field) ?? '');
            if (!array_key_exists($val, $grouped)) {
                $grouped[$val] = [];
                $order[]       = $val;
            }
            $grouped[$val][] = $row;
        }

        $items = [];
        foreach ($order as $val) {
            $groupRows = $grouped[$val];
            // Usa cache de labels pre-resolvido no loadData()
            $cacheKey = $field . ':' . $val;
            // Sem máscara o rótulo é o próprio valor — ou a data do balde no
            // formato do locale, quando a quebra declara granularidade
            // (`data_venda|day` → "09/03/2026").
            $shown = GridRenderHelpers::groupDefaultLabel($field, $val);
            if (isset($this->_groupLabelCache[$cacheKey])) {
                $label = $this->_groupLabelCache[$cacheKey];
            } elseif (($custom = $this->_groupLevelLabel($depth, $field, (string) $mask, $val, $groupRows[0])) !== null) {
                // group-transform (fórum #484) sem o cache do loadData.
                $label = $custom;
            } elseif ($mask) {
                // O token da máscara pode vir com ou sem chaves em volta da
                // chain — `{rel->col}` é o que o editor persiste, `rel->col` é
                // o que o group-by declara — e, na quebra granular, também
                // `{data|day}` / `{data}`.
                $label = str_replace(GridRenderHelpers::groupMaskTokens($field), $shown, $mask);
            } else {
                $label = $shown;
            }

            $groupTotals = $this->groupTotal ? $this->_computeTotalsForRows($groupRows, $columns) : [];

            $items[] = [
                'type'   => 'group',
                'level'  => $depth,
                'label'  => $label,
                'field'  => $field,
                'value'  => $val,
                'count'  => count($groupRows),
                'totals' => $groupTotals,
            ];

            // Filhos: sub-grupos ou linhas
            foreach ($this->_flattenGroups($groupRows, $remainingFields, $remainingMasks, $depth + 1, $columns) as $child) {
                $items[] = $child;
            }

            // Total por grupo (rodapé do grupo)
            if ($this->groupTotal) {
                $total = [
                    'type'   => 'group-total',
                    'level'  => $depth,
                    'label'  => $label,
                    'totals' => $groupTotals,
                ];
                // `totalLabel` só existe quando group-total-label foi declarado
                // — assim o shape do groupData de sempre não muda.
                if ($this->groupTotalLabel !== '') {
                    $total['totalLabel'] = $this->_groupTotalLabelFor($label, $groupRows[0] ?? []);
                }
                $items[] = $total;
            }
        }

        return $items;
    }

    /**
     * Totais de um GRUPO. Mesmo cálculo do rodapé geral — delegar em vez de
     * duplicar o switch é o que faz `total-mask`, `total="last"` e a regra do
     * saldo acumulado valerem também no sub-total da quebra (antes o total
     * geral formatava com a máscara e o de grupo ignorava).
     */
    protected function _computeTotalsForRows(array $rows, array $columns): array
    {
        return GridRenderHelpers::computeTotals($rows, $columns);
    }

    // ── Saldo acumulado (running balance) + linha descritiva ─────────────

    /**
     * Pós-processamento das linhas carregadas. Roda no fim do loadData() e
     * depois de cada re-normalização (que reconstrói $_rows dos items crus e
     * apagaria o que foi materializado aqui).
     *
     * @param GridColumn[] $columns
     */
    protected function _postProcessRows(array $columns): void
    {
        $this->_applyRunning($columns);
        $this->_applyRowDetail();
    }

    /** Avisa uma vez por classe (molde do queryIgnored). */
    private static function _warnOnce(string $tag, string $msg): void
    {
        static $warned = [];
        $key = static::class . '|' . $tag;
        if (!empty($warned[$key])) return;
        $warned[$key] = true;
        \Illuminate\Support\Facades\Log::warning(static::class . ': ' . $msg);
    }

    /**
     * Materializa o SALDO ACUMULADO das colunas `running` em $_rows.
     *
     * Por que em $_rows e não no achatamento dos grupos: `_computeGroupData`
     * roda 3× por render (view(), _renderInlineGrid, export) e os caminhos sem
     * quebra — tela, CSV, XLSX, PDF, totais — leem `$rows` direto. Materializar
     * uma vez é o que mantém os seis consistentes.
     *
     * @param GridColumn[] $columns
     */
    protected function _applyRunning(array $columns): void
    {
        $running = array_values(array_filter(
            $columns,
            fn($c) => $c instanceof GridColumn && $c->isRunning()
        ));
        if (empty($running) || empty($this->_rows)) {
            return;
        }

        $groupFields = $this->_groupFields();

        // Ordem de EXIBIÇÃO. Sem isto o prefix-sum seguiria a ordem da query
        // enquanto a tela mostra as linhas agrupadas — saldo e tela divergiriam.
        if (!empty($groupFields)) {
            $this->_rows = static::_rowsInGroupOrder($this->_rows, $groupFields);
        }

        if ($this->perPage > 0) {
            static::_warnOnce(
                'running-paginated',
                'coluna com saldo acumulado (running) em grid paginado — o saldo acumula '
                . 'dentro da PÁGINA. Use per-page="0" (o padrão do tipo relatório) para o '
                . 'saldo correr sobre o resultado inteiro.'
            );
        }
        if ($this->sortBy === '' && $this->baseOrder === '' && $this->defaultSort === '') {
            static::_warnOnce(
                'running-unordered',
                'coluna com saldo acumulado (running) sem ordenação declarada — o saldo '
                . 'segue a ordem que o banco devolver. Declare order-by="campo asc" no '
                . '<mad-grid> para o resultado ser estável.'
            );
        }

        foreach ($running as $col) {
            $field = $col->field;
            $level = static::_runningResetLevel($col->runningReset);
            if ($level === null || empty($groupFields)) {
                $level = null;   // sem quebra não há o que zerar
            }

            $acc          = null;
            $lastGroupKey = null;

            foreach ($this->_rows as $i => $row) {
                // Snapshot idempotente do delta: numa 2ª passada sobre as MESMAS
                // linhas o campo já guarda o acumulado, e sem isto o saldo
                // acumularia o acumulado.
                $srcKey = '__run_src_' . $col->fieldKey;
                if (array_key_exists($srcKey, $row)) {
                    $delta = (float) $row[$srcKey];
                } else {
                    $delta = static::_runningDelta($col, $row);
                    $this->_rows[$i][$srcKey] = $delta;
                }

                $gkey = $level === null ? '' : static::_groupKeyUpTo($row, $groupFields, $level);
                if ($acc === null || $gkey !== $lastGroupKey) {
                    $acc          = static::_runningStart($col, $row);
                    $lastGroupKey = $gkey;
                }

                $acc += $delta;
                $this->_rows[$i][$field] = $acc;
            }
        }
    }

    /**
     * Materializa a linha descritiva (`row-detail`) em `$row['__detail']`.
     * Uma passada só, no load — o Blade tem TRÊS pontos de render de `<tr>`
     * (ramo com grupo, ramo sem grupo e o partial do manage_row) e o PDF um
     * quarto; resolver a máscara em cada um deles é como eles divergem.
     */
    protected function _applyRowDetail(): void
    {
        if ($this->rowDetail === '' || empty($this->_rows)) {
            return;
        }

        foreach ($this->_rows as $i => $row) {
            $this->_rows[$i]['__detail'] = static::_renderMask($this->rowDetail, $row);
        }
    }

    /** Delta de UMA linha: o próprio campo (`self`) ou a expressão declarada. */
    protected static function _runningDelta(GridColumn $col, array $row): float
    {
        $expr = $col->running;

        if ($expr === '' || $expr === 'self') {
            $v = $row[$col->field] ?? 0;
            return is_numeric($v) ? (float) $v : 0.0;
        }

        // Atalho para `{campo}` puro (inclusive `{rel->campo}` já materializado
        // pelos renderFields): lê direto, sem passar pelo eval.
        if (preg_match('/^\{([^}]+)\}$/', trim($expr), $m)) {
            $key = trim($m[1]);
            if (isset($row[$key])) {
                return is_numeric($row[$key]) ? (float) $row[$key] : 0.0;
            }
        }

        // Expressão: mesma DSL e mesmo sanitizador do `evaluate`.
        $v = static::_computeEvaluate($expr, $row['__record'] ?? $row, $row);
        return is_numeric($v) ? (float) $v : 0.0;
    }

    /** Saldo inicial do escopo (número ou expressão sobre a linha). */
    protected static function _runningStart(GridColumn $col, array $row): float
    {
        $start = trim($col->runningStart);
        if ($start === '') {
            return 0.0;
        }
        if (is_numeric($start)) {
            return (float) $start;
        }

        $v = static::_computeEvaluate($start, $row['__record'] ?? $row, $row);
        return is_numeric($v) ? (float) $v : 0.0;
    }

    /**
     * Nível de quebra em que o acumulador zera.
     * '' / 'none' = nunca · 'group' = nível 0 · 'group:N' = nível N.
     */
    protected static function _runningResetLevel(string $reset): ?int
    {
        $reset = strtolower(trim($reset));
        if ($reset === '' || $reset === 'none') return null;
        if ($reset === 'group') return 0;
        if (preg_match('/^group:(\d+)$/', $reset, $m)) return (int) $m[1];

        return null;
    }

    /** Chave do grupo até o nível $level (identidade do escopo de reset). */
    protected static function _groupKeyUpTo(array $row, array $fields, int $level): string
    {
        $parts = [];
        $max   = min($level, count($fields) - 1);
        for ($i = 0; $i <= $max; $i++) {
            $parts[] = (string) (static::_rowValue($row, $fields[$i]) ?? '');
        }

        return implode("\x1F", $parts);
    }

    /**
     * Reordena as linhas para a ORDEM DE EXIBIÇÃO da quebra — grupos por
     * primeira aparição, recursivamente. Espelho exato do `_flattenGroups`;
     * um divergir do outro faria o saldo da tela não bater com o do PDF.
     */
    protected static function _rowsInGroupOrder(array $rows, array $fields): array
    {
        if (empty($fields)) {
            return array_values($rows);
        }

        $field   = $fields[0];
        $rest    = array_slice($fields, 1);
        $grouped = [];
        $order   = [];
        foreach ($rows as $row) {
            $val = (string) (static::_rowValue($row, $field) ?? '');
            if (!array_key_exists($val, $grouped)) {
                $grouped[$val] = [];
                $order[]       = $val;
            }
            $grouped[$val][] = $row;
        }

        $out = [];
        foreach ($order as $val) {
            foreach (static::_rowsInGroupOrder($grouped[$val], $rest) as $r) {
                $out[] = $r;
            }
        }

        return $out;
    }

    // ── Evaluate engine ──────────────────────────────────────────────────

    /**
     * Aplica expressões evaluate nos itens (objetos/arrays) ANTES de normalizar.
     * Caminhos de relacionamento (->) resolvem via lazy-load do Eloquent.
     *
     * @param array<object|array> &$items
     * @param array<string,string> $evaluates  campo => expressão
     */
    protected function _applyEvaluates(array &$items, array $evaluates): void
    {
        // Caminhos de relacionamento ('->') resolvem via lazy-load do Eloquent
        // — sem necessidade de transacao aberta.
        foreach ($items as &$item) {
            $row = is_object($item) && method_exists($item, 'toArray')
                ? $item->toArray()
                : (is_object($item) ? (array)$item : $item);

            foreach ($evaluates as $field => $expr) {
                // Sem chave não há onde guardar (coluna montada em `columns()`
                // sem field): `$item->{''}` derrubava a página no Eloquent.
                if ((string) $field === '') {
                    continue;
                }
                $value = static::_computeEvaluate($expr, $item, $row);
                if (is_object($item)) {
                    $item->$field = $value;
                } else {
                    $item[$field] = $value;
                }
            }
        }
        unset($item);
    }

    /**
     * Computa uma expressão evaluate substituindo {placeholders} por valores.
     *
     * @param string       $expr  Ex: '{valor} * {quantidade}'
     * @param object|array $item  Item original (objeto legado para traversal)
     * @param array        $row   Item como array (campos simples)
     */
    protected static function _computeEvaluate(string $expr, $item, array $row): mixed
    {
        $math = preg_replace_callback('/\{([^}]+)\}/', function ($m) use ($item, $row) {
            $key = trim($m[1]);

            // Caminho de relacionamento: produto->tipo_produto->percentual
            if (str_contains($key, '->') && is_object($item)) {
                return static::_evaluateOperand(static::_resolveObjectPath($item, $key));
            }

            // Campo simples do array
            if (array_key_exists($key, $row)) {
                return static::_evaluateOperand($row[$key]);
            }

            // Tenta propriedade do objeto
            if (is_object($item)) {
                return static::_evaluateOperand($item->$key ?? null);
            }

            return '0';
        }, $expr);

        // Sanitiza: permite apenas dígitos, ponto, operadores, parênteses, espaços
        $safe = preg_replace('/[^0-9.+\-*\/() ]/', '', $math);
        if ($safe === '' || !preg_match('/\d/', $safe)) {
            return 0;
        }

        try {
            $result = @eval("return ({$safe});");
            if (is_numeric($result) && is_finite((float)$result)) {
                return (float)$result;
            }
            return 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * O valor de um `{campo}` como texto para a conta. Não numérico vale 0.
     *
     * O número positivo comum sai como chegou. O resto é normalizado, porque o
     * valor entra na fórmula como TEXTO: negativo colado no operador
     * (`{a}-{b}` com b = -5 virava `3--5`, erro de sintaxe, e a célula saía 0),
     * notação científica (`1.0E-5` perdia o `E` no filtro e virava `1.0-5`) e
     * zero à esquerda (`08` é literal octal inválido) davam número errado.
     */
    protected static function _evaluateOperand(mixed $v): string
    {
        if (!is_numeric($v)) {
            return '0';
        }
        $s = is_string($v) ? trim($v) : (is_float($v) ? null : (string) $v);
        if ($s !== null && preg_match('/^(?:0|[1-9]\d*)(?:\.\d+)?$/', $s)) {
            return $s;
        }
        if ($s !== null && preg_match('/^-(?:0|[1-9]\d*)(?:\.\d+)?$/', $s)) {
            return '(' . $s . ')';
        }

        $f = (float) $v;
        if (!is_finite($f)) {
            return '0';
        }
        // 15 casas: o que um double garante; sem expoente e sem zeros à direita.
        $plain = sprintf('%.15F', abs($f));
        $plain = str_contains($plain, '.') ? rtrim(rtrim($plain, '0'), '.') : $plain;

        return $f < 0 ? '(-' . $plain . ')' : $plain;
    }

    /**
     * ORDER BY por chain ('{cliente->nome}'): subquery correlacionada na tabela
     * do relacionado. Só existe SQL possível quando as duas pontas estão na MESMA
     * conexão — cross-conexão (db-fk) devolve false e o grid segue sem essa
     * ordenação em vez de estourar.
     */
    protected function _applyChainOrder($q, array $parts, string $dir): bool
    {
        $model = static::_gridModel($q);
        if ($model === null || count($parts) < 2) {
            return false;
        }

        $path  = implode('->', $parts);
        $col   = array_pop($parts);           // último segmento = coluna
        $metas = $this->_chainRelMetas($parts, get_class($model), $model);
        if ($metas === null) {
            return false;
        }

        try {
            // Subqueries correlacionadas encadeadas. `a->b->c` vira
            //   order by (select (select c from b where b.id = a.b_id limit 1)
            //             from a where a.id = grid.a_id limit 1)
            $sub = $this->_chainOrderSub($metas, $col, $model->getTable(), 0);
            if ($sub === null) {
                return false;
            }

            $q->orderBy($sub, $dir);
            return true;
        } catch (\Throwable $e) {
            @error_log('[MadDataGrid] sort por ' . $path . ' falhou: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Subquery correlacionada do nível $i da chain, recursiva.
     * Nível folha seleciona a COLUNA; os de cima selecionam a subquery de baixo.
     *
     * @param array<int, array> $metas
     */
    protected function _chainOrderSub(array $metas, string $col, string $ownerTable, int $i)
    {
        if (! isset($metas[$i])) {
            return null;
        }
        $meta    = $metas[$i];
        $cls     = $meta['class'];
        $related = new $cls();
        $q       = $cls::query()
            ->whereColumn(
                $related->getTable() . '.' . $meta['ownerKey'],
                $ownerTable . '.' . $meta['fk'],
            )
            ->limit(1);

        if ($i === count($metas) - 1) {
            return $q->select($col);
        }

        $inner = $this->_chainOrderSub($metas, $col, $related->getTable(), $i + 1);
        if ($inner === null) {
            return null;
        }

        return $q->selectSub($inner, 'mad_chain_order');
    }

    /**
     * Metadados de CADA salto da chain, na ordem. null quando algum segmento
     * não é belongsTo ou quando o caminho atravessa conexão — ORDER BY não
     * cruza banco, e prometer a ordenação seria pior do que não ordenar.
     *
     * @param string[] $rels segmentos de RELAÇÃO (sem a coluna final)
     * @return array<int, array>|null
     */
    protected function _chainRelMetas(array $rels, string $ownerClass, $ownerInstance = null): ?array
    {
        $metas  = [];
        $cursor = $ownerClass;
        foreach ($rels as $i => $rel) {
            $meta = $this->_relMetaOn($cursor, $rel, $i === 0 ? $ownerInstance : null);
            if ($meta === null) {
                @error_log('[MadDataGrid] sort por "' . $rel . '" ignorado: '
                    . $cursor . ' não declara essa relação belongsTo.');
                return null;
            }
            if (! $meta['same']) {
                @error_log('[MadDataGrid] sort por "' . $rel . '" ignorado: '
                    . $meta['class'] . ' está em outra conexão (ORDER BY não atravessa banco).');
                return null;
            }
            $metas[] = $meta;
            $cursor  = $meta['class'];
        }

        return empty($metas) ? null : $metas;
    }

    /**
     * Teto de ids materializados ao filtrar/ordenar por relação que vive em
     * OUTRA conexão (db-fk). Truncar é logado — nunca silencioso.
     */
    protected const REL_ID_CAP = 5000;

    /**
     * Teto de saltos de relação de uma chain em filtro de coluna e em filtro
     * avançado (`{a->b->c->d->e->col}` = 5). Eram 3 até a 5.290.0; o editor
     * passou a oferecer o campo com 4 e 5 saltos (fórum #282) e o filtro dele
     * era ignorado em silêncio. Mais que isso continua fail-closed. Gêmeos:
     * `MadGridCompiler::normalizeCustomFilterField` e, no MadBuilder,
     * `ATTRIBUTE_CHAIN_MAX_HOPS`.
     */
    protected const CHAIN_FILTER_MAX_HOPS = \Mad\Database\RelationPath::MAX_HOPS;

    /**
     * Operadores aceitos num filtro de coluna. Allowlist DURA: o `where()` do
     * Laravel rebaixa operador desconhecido a VALOR — `where($f,'=','between')`
     * — em silêncio, então validar aqui é a diferença entre "não filtra" e
     * "filtra errado sem avisar".
     *
     * `date` e `date between` são pseudo-ops MAD: existem para `_whereOp` saber
     * usar whereDate/fronteiras de dia sem ganhar um parâmetro a mais.
     *
     * Do filtro avançado (<mad-custom-filters>): `starts`/`ends` (LIKE ancorado),
     * `empty`/`not empty` (NULL ou '' — só oferecidos a colunas de TEXTO) e
     * `date preset` (período nomeado, ver DATE_PRESETS). Entrar aqui também os
     * libera no `filter-op-select` legado, e lá continuam seguros: o `_whereOp`
     * ignora o valor nos sem-valor e descarta preset desconhecido.
     */
    protected const FILTER_OPS = [
        '=', '!=', '<>', '>', '>=', '<', '<=',
        'like', 'not like', 'in', 'not in',
        'between', 'date', 'date between',
        'is null', 'is not null',
        'starts', 'ends', 'empty', 'not empty', 'date preset',
    ];

    /**
     * Períodos nomeados do operador `date preset` (id → sem rótulo; o rótulo é
     * `mad.gridcf.preset.<id>`). Allowlist: o valor da regra só pode ser um
     * destes ids — nunca uma data solta.
     */
    public const DATE_PRESETS = [
        'today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month',
        'this_year', 'last_year', 'last_7_days', 'last_30_days', 'last_90_days',
        'next_7_days', 'next_30_days',
    ];

    /**
     * Teto de binds num `IN (...)`. Postgres aceita 65535 binds e SQL Server
     * 2100 — uma lista sem teto vinda do cliente derruba a conexão.
     */
    protected const FILTER_IN_CAP = 500;

    /** Cache de metadados de relação, keyed por "ModelFqcn::relacao". */
    private static array $_relMetaCache = [];

    /**
     * Normaliza e valida o operador. Devolve '' quando não é reconhecido — o
     * chamador trata como fail-closed (não filtra) em vez de deixar o Laravel
     * rebaixá-lo a valor.
     */
    protected static function _canonicalOp(string $op): string
    {
        $op = strtolower(trim($op));
        if ($op === '') {
            return '';
        }
        $op = match ($op) {
            '<>'          => '!=',
            'nin', 'notin', 'not_in'      => 'not in',
            'notlike', 'not_like'         => 'not like',
            'daterange', 'date_between'   => 'date between',
            'isnull', 'is_null'           => 'is null',
            'isnotnull', 'is_not_null'    => 'is not null',
            'startswith', 'starts_with', 'starts with', 'begins' => 'starts',
            'endswith', 'ends_with', 'ends with'                 => 'ends',
            'is empty', 'isempty', 'is_empty', 'blank'           => 'empty',
            'notempty', 'not_empty', 'is not empty', 'isnotempty', 'is_not_empty', 'filled' => 'not empty',
            'preset', 'date_preset', 'datepreset', 'period'      => 'date preset',
            default       => $op,
        };
        return in_array($op, static::FILTER_OPS, true) ? $op : '';
    }

    /**
     * Forma canônica de um operador ('' = não reconhecido). Pública para o
     * compilador validar o `ops=` do <mad-custom-filter> contra o MESMO
     * vocabulário do runtime. Estática: não é ação invocável pelo wire.
     */
    public static function canonicalFilterOp(string $op): string
    {
        return static::_canonicalOp($op);
    }

    /**
     * Intervalo [início, fim] (Y-m-d, inclusivos) de um período nomeado do
     * `date preset`, calculado com now() no fuso do app — semana começa na
     * SEGUNDA. "Últimos N dias" e "Próximos N dias" incluem hoje. null = id
     * fora da allowlist (o chamador não filtra).
     *
     * @return array{0: string, 1: string}|null
     */
    public static function datePresetRange(string $id): ?array
    {
        if (! in_array($id, static::DATE_PRESETS, true)) {
            return null;
        }

        $today = \Illuminate\Support\Carbon::now()->startOfDay();
        $d     = fn ($c) => $c->format('Y-m-d');

        return match ($id) {
            'today'        => [$d($today), $d($today)],
            'yesterday'    => [$d($today->copy()->subDay()), $d($today->copy()->subDay())],
            'this_week'    => [$d($today->copy()->startOfWeek(\Carbon\CarbonInterface::MONDAY)),
                               $d($today->copy()->endOfWeek(\Carbon\CarbonInterface::SUNDAY))],
            'last_week'    => [$d($today->copy()->subWeek()->startOfWeek(\Carbon\CarbonInterface::MONDAY)),
                               $d($today->copy()->subWeek()->endOfWeek(\Carbon\CarbonInterface::SUNDAY))],
            'this_month'   => [$d($today->copy()->startOfMonth()), $d($today->copy()->endOfMonth())],
            // subMonthNoOverflow: em 31/03 o "mês passado" é fevereiro, não março.
            'last_month'   => [$d($today->copy()->subMonthNoOverflow()->startOfMonth()),
                               $d($today->copy()->subMonthNoOverflow()->endOfMonth())],
            'this_year'    => [$d($today->copy()->startOfYear()), $d($today->copy()->endOfYear())],
            'last_year'    => [$d($today->copy()->subYear()->startOfYear()), $d($today->copy()->subYear()->endOfYear())],
            'last_7_days'  => [$d($today->copy()->subDays(6)), $d($today)],
            'last_30_days' => [$d($today->copy()->subDays(29)), $d($today)],
            'last_90_days' => [$d($today->copy()->subDays(89)), $d($today)],
            'next_7_days'  => [$d($today), $d($today->copy()->addDays(6))],
            'next_30_days' => [$d($today), $d($today->copy()->addDays(29))],
        };
    }

    /**
     * Operador escolhido pelo usuário (filter-op-select) contra a allowlist,
     * caindo no default declarado da coluna quando inválido.
     */
    protected static function _sanitizeOp(string $op, string $fallback): string
    {
        return static::_canonicalOp($op) ?: $fallback;
    }

    /**
     * Valor de filtro "vazio" (nada a aplicar).
     *
     * NÃO use `empty()`: `empty('0')` é true, e um filtro booleano com valor
     * '0' (Não) sumia em silêncio. Range é vazio só quando os dois extremos são.
     */
    protected static function _filterValueIsEmpty(mixed $v): bool
    {
        if ($v === null || $v === '' || $v === []) {
            return true;
        }
        if (is_array($v)) {
            foreach ($v as $item) {
                if (! static::_filterValueIsEmpty($item)) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }

    /**
     * Lista de escalares para IN/NOT IN — descarta aninhamento e aplica o cap.
     * @return array<int, scalar>
     */
    protected static function _scalarList(mixed $v): array
    {
        $items = is_array($v) ? $v : [$v];
        $out   = [];
        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;   // array aninhado / objeto: bind inválido
            }
            if ($item === '' || $item === null) {
                continue;
            }
            $out[] = $item;
            if (count($out) >= static::FILTER_IN_CAP) {
                @error_log('[MadDataGrid] lista de filtro truncada em '
                    . static::FILTER_IN_CAP . ' itens — resultado pode estar incompleto.');
                break;
            }
        }
        return array_values(array_unique($out, SORT_REGULAR));
    }

    /**
     * Extremos de um range. Aceita ['a','b'], ['from'=>..,'to'=>..] e escalar
     * (vira início aberto). Extremo ausente vira null — o chamador degrada para
     * `>=` / `<=` em vez de descartar o filtro inteiro.
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected static function _rangeParts(mixed $v): array
    {
        if (! is_array($v)) {
            $s = (string) $v;
            return [$s === '' ? null : $s, null];
        }
        $from = $v['from'] ?? $v['min'] ?? $v['start'] ?? $v[0] ?? null;
        $to   = $v['to']   ?? $v['max'] ?? $v['end']   ?? $v[1] ?? null;

        $norm = static fn($x) => (is_scalar($x) && (string) $x !== '') ? (string) $x : null;
        return [$norm($from), $norm($to)];
    }

    /**
     * Emite o predicado de UM operador. Ponto único: `_applyColWhere` (coluna
     * direta e whereHas de chain) e `_relMatchingIds` (cross-conexão) passam
     * todos por aqui, então um operador novo funciona nos três caminhos.
     *
     * `like`/`not like` vão por `whereLike()`/`whereNotLike()`, que compila pelo
     * driver da conexão DO BUILDER: `ilike` no Postgres, `like` nos demais. É o
     * builder e não o grid que decide porque no cross-conexão (`_relMatchingIds`)
     * o relacionado pode estar em outro motor.
     *
     * `$op` JÁ deve ter passado por `_canonicalOp`.
     */
    protected static function _whereOp($q, string $field, string $op, mixed $value): void
    {
        switch ($op) {
            case 'like':
                $q->whereLike($field, '%' . $value . '%');
                break;

            case 'not like':
                $q->whereNotLike($field, '%' . $value . '%');
                break;

            case 'starts':
                if (! is_scalar($value)) return;
                $q->whereLike($field, $value . '%');
                break;

            case 'ends':
                if (! is_scalar($value)) return;
                $q->whereLike($field, '%' . $value);
                break;

            case 'empty':
                // Vazio = NULL OU '' — agrupado, senão o OR vazaria pro resto
                // do WHERE. Só é oferecido a texto: `int_col = ''` estoura no
                // Postgres.
                $q->where(function ($g) use ($field) {
                    $g->whereNull($field)->orWhere($field, '=', '');
                });
                break;

            case 'not empty':
                $q->whereNotNull($field)->where($field, '<>', '');
                break;

            case 'in':
            case 'not in':
                $vals = static::_scalarList($value);
                if ($vals === []) {
                    // IN vazio é intenção explícita ("nenhum destes"), não erro
                    // de config: nada casa. NOT IN vazio não restringe.
                    $q->whereRaw($op === 'in' ? '1 = 0' : '1 = 1');
                    break;
                }
                $op === 'in' ? $q->whereIn($field, $vals) : $q->whereNotIn($field, $vals);
                break;

            case 'between':
                [$a, $b] = static::_rangeParts($value);
                if ($a !== null && $b !== null)  $q->whereBetween($field, [$a, $b]);
                elseif ($a !== null)             $q->where($field, '>=', $a);
                elseif ($b !== null)             $q->where($field, '<=', $b);
                break;

            case 'date':
                $q->whereDate($field, '=', (string) $value);
                break;

            case 'date between':
                // Fronteiras de dia em vez de whereDate duplo: whereDate sobre
                // coluna datetime mata o índice em MySQL/Postgres.
                [$a, $b] = static::_rangeParts($value);
                static::_whereDayRange($q, $field, $a, $b);
                break;

            case 'date preset':
                // Período nomeado resolvido AGORA (não na gravação): um filtro
                // salvo "Este mês" continua valendo no mês seguinte. Mesmas
                // fronteiras de dia do `date between`. Id fora da allowlist →
                // não filtra.
                $range = is_string($value) ? static::datePresetRange($value) : null;
                if ($range === null) return;
                static::_whereDayRange($q, $field, $range[0], $range[1]);
                break;

            case 'is null':
                $q->whereNull($field);
                break;

            case 'is not null':
                $q->whereNotNull($field);
                break;

            default:
                // Comparador simples, já validado contra FILTER_OPS.
                if (! is_scalar($value)) {
                    return;
                }
                $q->where($field, $op, $value);
                break;
        }
    }

    /**
     * Intervalo de DIAS, inclusivo nas duas pontas — `date between` e `date
     * preset`. Ponta ausente degrada para `>=` / `<=`.
     *
     * O início vai como o dia puro ('2026-01-01'), nunca com '00:00:00': o
     * SQLite guarda DATE como texto e compara como texto, e '2026-01-01' é
     * MENOR que '2026-01-01 00:00:00' — "a partir de 01/01" deixava o próprio
     * dia 01/01 de fora. Em MySQL/Postgres o dia puro já é a meia-noite, então
     * lá nada muda. O fim fecha em 23:59:59: pega o dia inteiro numa coluna
     * DATETIME e, numa DATE, '2026-01-31' continua <= '2026-01-31 23:59:59'.
     * Mesma convenção do `_cfApplyRule` e dos presets do dashboard.
     */
    protected static function _whereDayRange($q, string $field, ?string $from, ?string $to): void
    {
        $to = $to !== null ? $to . ' 23:59:59' : null;

        if ($from !== null && $to !== null)  $q->whereBetween($field, [$from, $to]);
        elseif ($from !== null)              $q->where($field, '>=', $from);
        elseif ($to !== null)                $q->where($field, '<=', $to);
    }

    /** Model do builder (null quando é Query Builder puro — ex.: MadSeekGrid). */
    protected static function _gridModel($q)
    {
        return $q instanceof \Illuminate\Database\Eloquent\Builder ? $q->getModel() : null;
    }

    /**
     * Field simples embrulhado pelo IR do editor ('{nome}') → 'nome'. O editor
     * persiste refs rename-safe e o deploy resolve o id mantendo as chaves, então
     * o runtime recebe `field="{nome}"` — que como identificador SQL não existe
     * (vira json_extract / é barrado pelo OrderGuard). Chains ('{a->b}') NÃO são
     * desembrulhados aqui: quem trata é _chainParts.
     */
    protected static function _unbrace(string $field): string
    {
        if (strlen($field) > 2 && $field[0] === '{' && substr($field, -1) === '}') {
            $inner = substr($field, 1, -1);
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $inner)) {
                return $inner;
            }
        }
        return $field;
    }

    /**
     * Chain rename-safe de N níveis: '{a->b}' | 'a->b->c' → ['a','b','c'].
     * O ÚLTIMO segmento é a coluna; os anteriores são relações.
     *
     * Quem só sabe traduzir 1 nível (busca global) checa `count($parts) === 2`
     * e cai no próprio fail-closed — emitir SQL para um caminho que não se sabe
     * percorrer filtraria pela relação errada. O filtro de coluna percorre até
     * 5 saltos (ver _applyColWhere e CHAIN_FILTER_MAX_HOPS).
     */
    protected static function _chainParts(string $field): ?array
    {
        return \Mad\Database\RelationPath::parts($field);
    }

    /**
     * Metadados do belongsTo `$rel`: ['class','fk','ownerKey','same'].
     * `same` = relacionado roda na MESMA conexão do model do grid. Quando é outra
     * (db-fk pra IAM, p.ex.), JOIN/whereHas/subselect NÃO atravessam o banco — a
     * única via é materializar os ids na conexão do relacionado.
     *
     * @param mixed $q Builder do grid; null = usa $this->model.
     */
    protected function _relMeta(string $rel, $q = null): ?array
    {
        $model = null;
        if ($q !== null) {
            $model = static::_gridModel($q);
            if ($model === null) return null;
            $cls = get_class($model);
        } else {
            $cls = $this->model ?: null;
            if ($cls === null || ! class_exists($cls)) return null;
        }

        $key = $cls . '::' . $rel;
        if (array_key_exists($key, self::$_relMetaCache)) {
            return self::$_relMetaCache[$key];
        }

        $meta = null;
        try {
            $model = $model ?? new $cls();
            // Ponte snake↔camel (`categoria_produto` → `categoriaProduto()`),
            // a mesma do _relMetaOn: sem ela o segmento do editor em snake não
            // achava a relação camelCase e o filtro caía no fallback de tabela.
            $name = static::_relMethodName($model, $rel);
            if ($name !== null) {
                $relation = $model->$name();
                if ($relation instanceof \Illuminate\Database\Eloquent\Relations\BelongsTo) {
                    $related = $relation->getRelated();
                    $meta = [
                        'class'    => get_class($related),
                        'fk'       => $relation->getForeignKeyName(),
                        'ownerKey' => $relation->getOwnerKeyName(),
                        'same'     => $related->getConnectionName() === $model->getConnectionName(),
                        'method'   => $name,
                    ];
                }
            }
        } catch (\Throwable $e) {
            $meta = null;
        }

        return self::$_relMetaCache[$key] = $meta;
    }

    /**
     * Nome REAL do método de relação para o segmento `$rel`: o próprio nome
     * quando o model o declara (comportamento de sempre — vence), senão a
     * variante camel/snake que for relação Eloquent. null = nenhum método.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     */
    protected static function _relMethodName($model, string $rel): ?string
    {
        return \Mad\Database\RelationPath::relationMethod($model, $rel);
    }

    /**
     * Caminho `a.b.c` (nomes REAIS de método) para whereHas aninhado, a partir
     * dos segmentos de relação de uma chain `{a->b->c->col}`.
     *
     * Todo salto precisa ser relação Eloquent declarada E viver na MESMA
     * conexão do model do grid: whereHas vira subconsulta no mesmo SQL e não
     * atravessa banco. Cross-conexão só é suportada em 1 nível (ids
     * materializados por _relMatchingIds); mais fundo → null (fail-closed).
     *
     * @param string[] $rels segmentos de relação (sem a coluna final)
     */
    protected function _relChainPath($q, array $rels): ?string
    {
        $model = static::_gridModel($q);
        if ($model === null || $rels === []) {
            return null;
        }

        return \Mad\Database\RelationPath::sameConnectionPath($model, $rels);
    }

    /**
     * Tabela do relacionado `$rel` no fallback por convenção (fk = `{rel}_id`,
     * chave `id`): Model sem a relação Eloquent, Query Builder puro e a notação
     * ponto legada da busca (`grupo.nome`, `bi.grupo.nome`). A regra (FK do
     * catálogo → schema do Model → nome puro só sem schema) mora em
     * {@see GridRenderHelpers::fallbackRelTable()}, a mesma da célula.
     *
     * @param mixed       $q      builder da listagem
     * @param string|null $schema schema escrito no campo (`bi.grupo.nome`)
     * @return string|null `grupo` | `bi.grupo` | null = não filtra por esse campo
     */
    protected static function _fallbackRelTable($q, string $rel, ?string $schema = null): ?string
    {
        try {
            $conn = $q->getConnection();
        } catch (\Throwable $e) {
            $conn = null;
        }

        return GridRenderHelpers::fallbackRelTable($conn, static::_fallbackOwnerTable($q), $rel, $schema);
    }

    /**
     * Tabela de onde a listagem lê: a do Model ou o FROM de texto do Query
     * Builder, sem o alias (`bi.item as i` → `bi.item`). null = FROM que não é
     * tabela (consulta da `sourceQuery()`, subconsulta).
     */
    protected static function _fallbackOwnerTable($q): ?string
    {
        if (($model = static::_gridModel($q)) !== null) {
            return $model->getTable();
        }
        if ($q instanceof \Illuminate\Database\Query\Builder && is_string($q->from) && trim($q->from) !== '') {
            return preg_replace('/\s+as\s+\S+$/i', '', trim($q->from));
        }

        return null;
    }

    /** Aviso (uma vez por campo) de que o fallback não achou a tabela de `$rel`. */
    private static function _warnFallbackRel(string $what, string $field, string $rel): void
    {
        static::_warnOnce(
            'fallback-rel:' . $what . ':' . $field,
            ($what === 'busca' ? 'busca por "' . $field . '" ignorada' : 'filtro por "' . $field . '" ignorado')
            . ': a tabela "' . $rel . '" não foi achada no '
            . 'schema da listagem nem na FK de "' . $rel . '_id" (ou a FK aponta para mais de um '
            . 'schema). Declare a relação no Model.'
        );
    }

    /** @var array<string, array|null> cache do _relMetaOn ("Fqcn::segmento"). */
    private static array $_relMetaOnCache = [];

    /**
     * Metadados de UM salto belongsTo a partir de uma classe QUALQUER — o que
     * permite percorrer `a->b->c` sem que o segundo salto precise sair do model
     * do grid.
     *
     * O nome do segmento passa pela ponte snake↔camel (`categoria_produto` →
     * `categoriaProduto()`), a mesma do `resolveRelationFallback`. O `_relMeta`
     * (filtro e busca global) usa a mesma ponte via `_relMethodName`, e emite
     * o whereHas com o nome RESOLVIDO.
     *
     * @param \Illuminate\Database\Eloquent\Model|null $ownerInstance instância real
     *        do dono (preserva conexão trocada em runtime); null = instancia nova.
     */
    protected function _relMetaOn(string $ownerClass, string $rel, $ownerInstance = null): ?array
    {
        $key = $ownerClass . '::' . $rel;
        if (array_key_exists($key, self::$_relMetaOnCache) && $ownerInstance === null) {
            return self::$_relMetaOnCache[$key];
        }

        $meta = null;
        try {
            $resolved = GridRenderHelpers::relationOn($ownerClass, $rel);
            if ($resolved !== null) {
                $model    = $ownerInstance ?? new $ownerClass();
                $relation = $model->{$resolved[0]}();
                if ($relation instanceof \Illuminate\Database\Eloquent\Relations\BelongsTo) {
                    $related = $relation->getRelated();
                    $meta = [
                        'class'    => get_class($related),
                        'fk'       => $relation->getForeignKeyName(),
                        'ownerKey' => $relation->getOwnerKeyName(),
                        'same'     => $related->getConnectionName() === $model->getConnectionName(),
                    ];
                }
            }
        } catch (\Throwable $e) {
            $meta = null;
        }

        return self::$_relMetaOnCache[$key] = $meta;
    }

    /**
     * Ids do model relacionado que casam com o predicado — caminho cross-conexão.
     * @return array<int, mixed>
     */
    protected function _relMatchingIds(array $meta, string $col, string $op, mixed $value): array
    {
        try {
            $cls = $meta['class'];
            $sub = $cls::query();
            static::_whereOp($sub, $col, $op, $value);

            $ids = $sub->limit(static::REL_ID_CAP + 1)->pluck($meta['ownerKey'])->all();
            if (count($ids) > static::REL_ID_CAP) {
                array_pop($ids);
                @error_log('[MadDataGrid] filtro cross-conexão truncado em ' . static::REL_ID_CAP
                    . ' ids (' . $cls . '.' . $col . ') — resultado pode estar incompleto.');
            }
            return $ids;
        } catch (\Throwable $e) {
            @error_log('[MadDataGrid] filtro cross-conexão falhou (' . ($meta['class'] ?? '?')
                . '.' . $col . '): ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Aplica um WHERE de filtro de coluna tolerando field em forma de chain
     * rename-safe ('{cliente->nome}' / 'cliente->nome'). Sem tratamento, o
     * Eloquent interpreta '->' como JSON path e as chaves viram SQL malformado
     * (json_extract("{cliente", '$."nome}"')). Chain de 1 nível vira whereHas
     * (mesma conexão) ou whereIn de ids materializados (conexões distintas);
     * de 2 a 5 saltos vira whereHas aninhado ('a.b.c'), só na mesma conexão.
     * Caminho que não se sabe percorrer, mais de 5 saltos ou field
     * não-identificador é fail-closed (não filtra, não quebra a listagem).
     */
    protected function _applyColWhere($q, string $field, string $op, mixed $value): void
    {
        // Operador desconhecido é fail-closed: sem isso o where() do Laravel o
        // rebaixa a VALOR (where($f, '=', 'between')) e a listagem filtra errado
        // sem sinal nenhum.
        $canonical = static::_canonicalOp($op ?: 'like');
        if ($canonical === '') {
            @error_log('[MadDataGrid] operador de filtro rejeitado: ' . $op
                . ' (campo ' . $field . ') — filtro ignorado.');
            return;
        }
        $op = $canonical;

        // Accessor do Model sem coluna na tabela ('{nome_formatado}',
        // '{cliente->nome_formatado}'): não há WHERE possível. O funil nem é
        // oferecido (_dropVirtualFilter); isto cobre o filtro que o estado de
        // antes ainda traga — ignorado em vez de derrubar a listagem.
        // Com `#[FilterBy('cpf', 'cnpj')]` no accessor (fórum #393), o filtro vai
        // às colunas declaradas com OU, com o mesmo operador.
        if ($this->_isVirtualField($field, $q)) {
            $cols = array_map(
                static fn (string $c) => \Mad\Database\QuerySource::qualify($q, $c),
                $this->_virtualFilterColumns($field, $q)
            );
            \Mad\Database\ModelAccessors::whereAnyColumn($q, $cols, $op, static function ($w, string $col, string $o) use ($value): void {
                static::_whereOp($w, $col, $o, $value);
            });
            return;
        }

        // Chain rename-safe de 1 nível: '{rel->col}' ou 'rel->col'. Caminho mais
        // profundo segue para o whereHas aninhado logo abaixo.
        if (($chain = static::_chainParts($field)) !== null && count($chain) === 2) {
            [$rel, $col] = $chain;

            $meta = $this->_relMeta($rel, $q);

            // Relacionado em OUTRA conexão: whereHas/subselect não atravessam o
            // banco — resolve os ids lá e filtra pela FK local.
            if ($meta !== null && ! $meta['same']) {
                $ids = $this->_relMatchingIds($meta, $col, $op, $value);
                if (empty($ids)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->whereIn(\Mad\Database\QuerySource::qualify($q, $meta['fk']), $ids);
                }
                return;
            }

            $where = function ($sub) use ($col, $op, $value) {
                static::_whereOp($sub, $col, $op, $value);
            };

            // Preferência: relação Eloquent real — resolve tabela/FK verdadeiras
            // (ex.: relação `cliente` apontando pra tabela `pessoa`). O nome
            // passa pela ponte snake↔camel (`categoria_produto` → método
            // `categoriaProduto()`).
            $model   = static::_gridModel($q);
            $relName = $model !== null ? static::_relMethodName($model, $rel) : null;
            if ($relName !== null) {
                try {
                    $q->whereHas($relName, $where);
                    return;
                } catch (\Throwable $e) {
                    // método existe mas não é relação → cai no fallback
                }
            }

            // Fallback (Query Builder / relação ausente): convenção fk = tabela_id,
            // com a tabela no schema certo (_fallbackRelTable).
            $from = static::_fallbackRelTable($q, $rel);
            if ($from === null) {
                static::_warnFallbackRel('filtro', $field, $rel);
                return;
            }
            $q->whereIn(\Mad\Database\QuerySource::qualify($q, $rel . '_id'), function ($sub) use ($from, $where) {
                $sub->select('id')->from($from);
                $where($sub);
            });
            return;
        }

        // Chain de 2 a 5 saltos ('{cidade->estado->nome}'): whereHas aninhado
        // ('cidade.estado'), desde que CADA salto seja relação declarada na
        // mesma conexão do grid. Qualquer outra coisa (salto desconhecido,
        // relação em outro banco, mais de 5 saltos) é fail-closed: o filtro
        // é ignorado em vez de filtrar pela relação errada.
        if ($chain !== null) {
            if (count($chain) > static::CHAIN_FILTER_MAX_HOPS + 1) {
                static::_warnOnce(
                    'filter-chain-depth:' . $field,
                    'filtro por "' . $field . '" ignorado: mais de '
                    . static::CHAIN_FILTER_MAX_HOPS . ' saltos de relação.'
                );
                return;
            }
            $col  = array_pop($chain);
            $path = $this->_relChainPath($q, $chain);
            if ($path === null) {
                static::_warnOnce(
                    'filter-chain:' . $field,
                    'filtro por "' . $field . '" ignorado: caminho de relação desconhecido '
                    . 'ou atravessando conexão (só 1 nível cruza banco).'
                );
                return;
            }
            try {
                $q->whereHas($path, function ($sub) use ($col, $op, $value) {
                    static::_whereOp($sub, $col, $op, $value);
                });
            } catch (\Throwable $e) {
                @error_log('[MadDataGrid] filtro por ' . $field . ' falhou: ' . $e->getMessage());
            }
            return;
        }

        // Ref do editor ('{nome}') → coluna real; sem isso o filtro era descartado.
        $field = static::_unbrace($field);

        // Chain profundo / field com metacaracteres: não dá pra traduzir com
        // segurança — ignora o filtro em vez de emitir SQL inválido.
        if (str_contains($field, '->') || str_contains($field, '{') || str_contains($field, '}')) {
            return;
        }

        // Com a tabela na frente: o onSearch da tela pode ligar outra tabela
        // com a mesma coluna, e sem tabela o WHERE fica ambíguo (fórum #175).
        static::_whereOp($q, \Mad\Database\QuerySource::qualify($q, $field), $op, $value);
    }

    /**
     * Resolve um caminho de propriedades aninhadas em um objeto.
     * Ex: 'produto->tipo_produto->percentual' → $obj->produto->tipo_produto->percentual
     */
    protected static function _resolveObjectPath($obj, string $path): mixed
    {
        $parts   = explode('->', $path);
        $current = $obj;

        foreach ($parts as $part) {
            $part = trim($part);
            if (is_object($current)) {
                try {
                    $current = $current->$part ?? null;
                } catch (\Throwable $e) {
                    return null;
                }
            } elseif (is_array($current)) {
                $current = $current[$part] ?? null;
            } else {
                return null;
            }
            if ($current === null) return null;
        }

        return $current;
    }

    protected function _db(): string
    {
        if (!empty($this->database)) return $this->database;
        return defined('MAIN_DATABASE') ? MAIN_DATABASE : 'business';
    }

    /**
     * Conexão em que a listagem GRAVA (edição na célula, arrastar linhas,
     * excluir): a do Model, que é onde os registros são lidos
     * (`$this->model::query()`) e onde o `save()`/`delete()` roda.
     *
     * Fórum #433: a transação era aberta em `_db()` — o `$database` da tela ou
     * a conexão principal. A listagem gerada não declara `$database` quando o
     * Model tem `protected $connection`, então as duas divergiam: no SQLite as
     * duas conexões abrem o mesmo arquivo e a gravação travava ("database is
     * locked", a chave voltava); no MySQL/Postgres gravava fora da transação.
     */
    protected function _writeConnection(): \Illuminate\Database\ConnectionInterface
    {
        $model = $this->_recordModel();
        if ($model !== '' && is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class)) {
            return (new $model())->getConnection();
        }

        return \Illuminate\Support\Facades\DB::connection($this->_db());
    }

    // ── ManageRow — renderiza uma <tr> individual para update/insert ──

    /**
     * Renderiza o HTML de uma única <tr> para uso em manageRow.
     *
     * Instancia o grid, restaura a config inline da sessão (para grids
     * que usam <mad-grid self>), carrega o registro e gera a <tr> em PHP.
     *
     * @param string     $gridClass  Classe do grid (ex: UnitList::class)
     * @param int|string $id         ID do registro
     * @return string                HTML da <tr>
     */
    /**
     * Nome real da classe da listagem, mesmo quando ela chega pelo apelido que
     * o autoload por nome curto cria (`ClienteList` → `App\Control\Cad\ClienteList`).
     * É por este nome que a listagem se identifica: sessão (`_dg_cfg`), id das
     * linhas e chave da grade. Nome que não é classe volta como veio.
     */
    public static function realGridClass(string $gridClass): string
    {
        if ($gridClass === '' || ! class_exists($gridClass)) {
            return $gridClass;
        }

        return (new \ReflectionClass($gridClass))->getName();
    }

    /**
     * Config de `<mad-grid self>` quando a sessão não a tem: desenha a listagem
     * numa instância à parte só para o `_renderInlineGrid()` rodar (ele mesmo
     * regrava `<grid>_dg_cfg` para o próximo save). Falhou, devolve null e o
     * chamador segue sem colunas. Só em grid de config inline: a standalone
     * (`gridConfig`) e a de colunas em PHP não dependem da sessão.
     */
    protected static function _recoverInlineConfig(string $gridClass): ?array
    {
        try {
            /** @var MadDataGrid $probe */
            $probe = new $gridClass();
            $probe->boot();
            $probe->mount();
            ob_start();
            try {
                $probe->render();
            } finally {
                ob_end_clean();
            }
            $cfg = $probe->_inlineConfig;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('manageRow: config da listagem fora da sessão e o redesenho falhou', [
                'grid' => $gridClass, 'error' => $e->getMessage(),
            ]);

            return null;
        }

        return is_array($cfg) && $cfg !== [] ? $cfg : null;
    }

    public static function renderSingleRow(string $gridClass, int|string $id): string
    {
        $parts = static::renderSingleRowParts($gridClass, $id);

        return $parts['card'] !== '' ? $parts['row'] . '<!-- CARD_HTML -->' . $parts['card'] : $parts['row'];
    }

    /**
     * Os dados de UMA linha a partir do registro, como o loadData() os
     * montaria: decoração da tela, campos de relação, colunas calculadas.
     *
     * @param GridColumn[] $columns
     * @return array<string, mixed>
     */
    private static function _singleRowData(MadDataGrid $grid, object $record, int|string $id, array $columns, string $detailMask): array
    {
        // Decoração da linha — o gancho que devolve ao `manageRow` as colunas
        // que só existem em PHP (ver `decorateRow()`).
        $decorated = $grid->decorateRow($record);
        // O hook normalmente devolve o PRÓPRIO registro (decorado in-place): só
        // o objeto volta para `$record`, porque o resto do método navega
        // relações por ele (`render()`, `evaluate`, `getKey()`). Um hook que
        // devolva array de atributos tem a palavra final sobre o que veio do
        // banco — é o que ele acabou de calcular —, mas não substitui o
        // registro.
        if (is_object($decorated)) {
            $record = $decorated;
        }

        $row = $record->toArray();
        // Listagem por `sourceQuery()`: as colunas extras da consulta (join,
        // calculadas) entram na linha, como no carregamento (fw#511).
        if (($sourceRow = $grid->_sourceRow($id)) !== null) {
            $row = $sourceRow + $row;
        }
        if (is_array($decorated)) {
            $row = $decorated + $row;
        }

        // Resolve campos de relacionamento {relacao->campo}
        if (!empty($grid->_renderFields)) {
            $hasRender = method_exists($record, 'render');
            foreach ($grid->_renderFields as $field => $pattern) {
                try {
                    // render() quando o objeto expõe; Eloquent: traversa {relacao->campo} (lazy-load).
                    $row[$field] = $hasRender
                        ? $record->render($pattern)
                        : GridRenderHelpers::resolveTemplate($pattern, $record, $row);
                } catch (\Throwable $e) { $row[$field] = ''; }
            }
        }

        // Resolve evaluate columns
        foreach ($columns as $col) {
            if ($col->evaluate !== '') {
                $row[$col->field] = static::_computeEvaluate($col->evaluate, $record, $row);
            }
        }

        $row = \Mad\Security\RecordOutput::blank($row, $record, \Mad\Security\RecordOutput::guardedFields($grid->_columnFields));

        // Mantem ref ao registro para callables de when/disabled/transform navegarem relacoes
        $row['__record'] = $record;

        // row-detail: a 2ª linha descritiva precisa ser recalculada aqui — o
        // manage_row não passa pelo loadData(), que é onde ela é materializada.
        // A máscara vem do config inline da sessão (prop protegida não viaja).
        if ($detailMask !== '') {
            $row['__detail'] = static::_renderMask($detailMask, $row);
        }

        return $row;
    }

    /**
     * A linha do `manageRow()` em partes: a <tr>, o cartão (com card view) e
     * as classes de largura de cada <th> para a página só com esta linha
     * (GridColumn::thShapeClass, na ordem das colunas visíveis). A grade
     * aberta vazia desenhou o cabeçalho sem saber quem é o título nem quem é
     * curto: o mad.js usa `heads` quando a linha fica sozinha na página, e a
     * lista sai igual a quando reabre (fórum #521).
     *
     * @return array{row: string, card: string, heads: list<string>}
     */
    public static function renderSingleRowParts(string $gridClass, int|string $id): array
    {
        // Classe inexistente aqui = fatal seco no meio de um save que JÁ gravou
        // (o manageRow é a última op da action). O erro nativo não diz o que
        // fazer; este diz — e o autoload já tentou resolver pelo basename antes
        // de chegar aqui (ver ControlNamespaceFallback).
        if (! class_exists($gridClass)) {
            throw new \RuntimeException(sprintf(
                'manageRow: grid "%s" nao existe. O identificador de um control e o BASENAME '
                .'(ex.: %s), nao o FQCN: confira se o `use App\\Control\\...` no topo do arquivo '
                .'nao inventou um modulo — tela sem modulo fica em app/control/ (classe global).',
                $gridClass,
                \Mad\Registry\ControlRegistry::idFor($gridClass)
            ));
        }

        /** @var MadDataGrid $grid */
        $grid = new $gridClass();
        // Nome curto (`use ClienteList;` numa tela da pasta do módulo) ou módulo
        // errado no `use` chegam como APELIDO da classe real. A listagem guarda
        // colunas/ações e desenha o id das linhas pelo nome real (static::class):
        // pelo apelido a linha saía sem nenhuma célula, invisível (fórum #141).
        $gridClass = static::realGridClass($gridClass);

        // Restaura config inline da sessão (grids com <mad-grid self>)
        $cfg = session($gridClass . '_dg_cfg');
        if (! $cfg) {
            // A chave some quando outra requisição da mesma sessão (o
            // `/broadcasting/auth` do Echo, aberto junto com a tela) lê a sessão
            // antes do render da listagem e grava depois. Sem ela a <tr> saía
            // sem células e a linha salva SUMIA da lista (1731, 14/11/2026).
            $cfg = static::_recoverInlineConfig($gridClass);
        }
        if ($cfg) {
            $grid->_inlineConfig = $cfg;
            if (!empty($cfg['model']))      $grid->model      = $cfg['model'];
            if (!empty($cfg['database']))   $grid->database   = $cfg['database'];
            if (!empty($cfg['actionSide'])) $grid->actionSide = $cfg['actionSide'];
        }

        $columns      = $grid->_effectiveColumns();
        $actions      = $grid->_effectiveActions();
        $actionGroups = $grid->_effectiveActionGroups();
        $grid->_detectRenderFields($columns);

        if (empty($columns)) {
            // Sem colunas a <tr> sai só com a célula de ações: "linha em branco".
            // Acontece quando o cache inline da sessão (<grid>_dg_cfg) não existe
            // e nem redesenhar a listagem o recupera — ex.: manageRow(id,
            // Outra::class) de um grid cujo Blade não abre fora da tela. '' faz
            // o mad.js MANTER a linha que já está na tela (dado velho até
            // recarregar), em vez de trocá-la por uma vazia.
            \Illuminate\Support\Facades\Log::warning('manageRow: grid sem colunas — a linha fica como estava', [
                'grid' => $gridClass, 'id' => $id, 'inlineCfgInSession' => $cfg !== null && $cfg !== [],
            ]);

            return ['row' => '', 'card' => '', 'heads' => []];
        }

        // Carrega o registro
        $modelClass = $grid->_recordModel();
        // Eloquent: construtor recebe array de atributos — carrega por id via find().
        // Objeto sem Eloquent: mantém o idioma `new $modelClass($id)`.
        $record = is_subclass_of($modelClass, \Illuminate\Database\Eloquent\Model::class)
            ? $modelClass::find($id)
            : new $modelClass($id);

        if ($record === null) {
            // Registro invisível para find(): id errado, global scope (tenant/
            // unidade) ou conexão. Devolver '' fazia o mad.js trocar a <tr> por
            // nada — a linha SUMIA em silêncio (o mad.js agora mantém a linha).
            \Illuminate\Support\Facades\Log::warning('manageRow: registro nao encontrado', [
                'grid' => $gridClass, 'model' => $modelClass, 'id' => $id,
            ]);

            return ['row' => '', 'card' => '', 'heads' => []];
        }

        $row    = static::_singleRowData($grid, $record, $id, $columns, (string) ($cfg['rowDetail'] ?? ''));
        $record = $row['__record'];

        // NOTA: display-condition e transform callbacks acessam relacoes via
        // lazy-load do Eloquent — sem necessidade de transacao aberta.

        $visibleColumns = array_values(array_filter($columns, fn($c) => !$c->hidden && $c->checkDisplay()));
        $hasActions     = !empty($actions) || !empty($actionGroups);
        // getKey() primeiro: a linha so tem coluna `id` quando a PK se chama
        // assim. Sem isto, `removeRow`/`data-row-id` erravam o alvo.
        $rowId          = (is_object($record) && method_exists($record, 'getKey') ? $record->getKey() : null)
                          ?? $row['id'] ?? $id;
        $_rowPrefix     = $gridClass . '_';

        // Reconstroi caches editComboOptions / editSearchToken / editSearchPreloaded
        // para que dbcombo/dbunique-search rendam labels (nao ID cru) e tenham
        // MAD Select funcional na linha re-renderizada.
        [$editComboOptions, $editSearchToken, $editSearchPreloaded]
            = static::_buildEditCaches($visibleColumns, [$row]);

        // Destaque por condição: a linha redesenhada recalcula a regra (o
        // registro pode ter acabado de mudar de situação).
        $rowHighlight = static::rowHighlightFor($grid->_effectiveRowHighlights(), $row);

        // <mad-row-expand>: a linha redesenhada mantém a célula do chevron.
        $rowExpand = $grid->_countedRowExpand([$row]);

        // <mad-row-select>: a caixa da linha redesenhada segue a regra.
        $selectMark = !empty($cfg['selectable']) || $grid->selectable ? $grid->_selRuleRowMark((array) $cfg, $row) : null;

        $rowHtml = static::_buildRowHtml(
            $row, $rowId, $_rowPrefix,
            $visibleColumns, $actions, $actionGroups, $hasActions, $grid->actionSide,
            $editComboOptions, $editSearchToken, $editSearchPreloaded,
            // Linha nova num grid com seleção ganha a célula do checkbox —
            // sem ela a <tr> entraria com uma coluna a menos.
            !empty($cfg['selectable']) || $grid->selectable,
            $rowHighlight,
            $rowExpand,
            // actions-inline: a linha redesenhada separa o menu ⋮ igual à lista.
            $grid->_rowLookViewData()['gridActionsInline'],
            // card-columns e row-click: o cartão do celular da linha redesenhada (fw#495).
            $grid->_rowLookViewData()['gridCardColumns'],
            !empty($cfg['rowClick']) || $grid->rowClick,
            $selectMark
        );

        // Se card view está habilitado, gera card HTML também
        $cardHtml = '';
        if (!empty($cfg['cardView'])) {
            $cardHtml = static::_buildCardHtml($row, $rowId, $_rowPrefix, $visibleColumns, $actions, $actionGroups,
                !empty($cfg['selectable']) || $grid->selectable, $rowHighlight, $rowExpand, $selectMark);
        }

        // Forma das colunas pela própria linha (a <tr> já a calculou; de novo
        // aqui para não depender da view).
        GridColumn::assignShapes($visibleColumns, [$row]);
        $heads = array_map(fn ($c) => trim($c->thShapeClass()), $visibleColumns);

        return ['row' => $rowHtml, 'card' => $cardHtml, 'heads' => $heads];
    }

    /**
     * Auto-atribui card roles para colunas sem role explícito.
     */
    protected static function _assignCardRoles(array $visibleColumns): array
    {
        $hasExplicit = false;
        foreach ($visibleColumns as $col) {
            if ($col->cardRole !== '') { $hasExplicit = true; break; }
        }

        $cardTitle = $cardSubtitle = $cardBadge = $cardImage = $cardHighlight = null;
        $cardBody = [];

        foreach ($visibleColumns as $col) {
            $role = $col->cardRole;
            if (!$hasExplicit) {
                if (!$cardTitle && !$col->isBadge && !$col->isMoney && !$col->isDate && $col->field !== 'id') {
                    $role = 'title';
                } elseif ($col->isBadge && !$cardBadge) {
                    $role = 'badge';
                } elseif ($col->isMoney && !$cardHighlight) {
                    $role = 'highlight';
                } elseif ($col->isDate && !$cardSubtitle) {
                    $role = 'subtitle';
                }
            }
            match ($role) {
                'title'     => $cardTitle     = $col,
                'subtitle'  => $cardSubtitle  = $col,
                'badge'     => $cardBadge     = $col,
                'image'     => $cardImage     = $col,
                'highlight' => $cardHighlight = $col,
                default     => $cardBody[]    = $col,
            };
        }

        return compact('cardTitle', 'cardSubtitle', 'cardBadge', 'cardImage', 'cardHighlight', 'cardBody');
    }

    /**
     * Gera o HTML de um card do data-grid em PHP puro.
     */
    protected static function _buildCardHtml(
        array $row,
        int|string $rowId,
        string $_rowPrefix,
        array $visibleColumns,
        array $actions,
        array $actionGroups,
        bool $selectable = false,
        ?array $rowHighlight = null,
        ?GridAction $rowExpand = null,
        ?array $selectMark = null
    ): string {
        $rid   = htmlspecialchars($_rowPrefix . $rowId, ENT_QUOTES);
        $roles = static::_assignCardRoles($visibleColumns);
        extract($roles); // cardTitle, cardSubtitle, cardBadge, cardImage, cardHighlight, cardBody

        $hlStyle = static::rowHighlightStyle($rowHighlight);
        $html = '<div class="mad-dg-card' . static::rowHighlightClass($rowHighlight) . '" data-card-id="' . $rid . '"'
              . ($hlStyle !== '' ? ' style="' . htmlspecialchars($hlStyle, ENT_QUOTES) . '"' : '') . '>';
        // <mad-grid selectable>: mesmo checkbox do card do primeiro render.
        if ($selectable && $selectMark !== null && !$selectMark['ok']) {
            // <mad-row-select>: a linha que não pode ser marcada.
            if ($selectMark['mode'] === 'disable') {
                $html .= '<label class="mad-dg-card-select" @click.stop><input type="checkbox" class="mad-dg-select"'
                       . ' aria-label="' . htmlspecialchars((string) __('grid.select_row'), ENT_QUOTES) . '" aria-disabled="true" data-mad-deny'
                       . ' title="' . htmlspecialchars($selectMark['reason'] !== '' ? $selectMark['reason'] : mad_t('mad.grid.select_rule_row'), ENT_QUOTES) . '"></label>';
            }
        } elseif ($selectable) {
            $sid   = htmlspecialchars(json_encode((string) $rowId, JSON_UNESCAPED_UNICODE), ENT_QUOTES);
            $html .= '<label class="mad-dg-card-select" @click.stop><input type="checkbox" class="mad-dg-select"'
                   . ' aria-label="' . htmlspecialchars((string) __('grid.select_row'), ENT_QUOTES) . '"'
                   . ' :checked="isSelected(' . $sid . ')" @change="toggleRow(' . $sid . ', $event.target.checked)"></label>';
        }

        // Image
        if ($cardImage) {
            // `visible-when` da coluna (fórum #365) vale no cartão como na tabela.
            $imgVal = $cardImage->cellVisible($row) ? ($row[$cardImage->field] ?? '') : '';
            if ($imgVal) {
                $html .= '<div class="mad-dg-card-image"><img src="' . htmlspecialchars($imgVal, ENT_QUOTES) . '" alt="" loading="lazy" /></div>';
            }
        }

        $html .= '<div class="mad-dg-card-body">';

        // Header: title + badge
        $html .= '<div class="mad-dg-card-header">';
        $html .= '<div class="mad-dg-card-titles">';
        if ($cardTitle) {
            $html .= '<span class="mad-dg-card-title">' . ($cardTitle->cellVisible($row) ? $cardTitle->renderValue($row[$cardTitle->field] ?? '', $row) : '') . '</span>';
        }
        if ($cardSubtitle) {
            $html .= '<span class="mad-dg-card-subtitle">' . ($cardSubtitle->cellVisible($row) ? $cardSubtitle->renderValue($row[$cardSubtitle->field] ?? '', $row) : '') . '</span>';
        }
        $html .= '</div>';
        if ($cardBadge) {
            $html .= $cardBadge->cellVisible($row) ? $cardBadge->renderValue($row[$cardBadge->field] ?? '', $row) : '';
        }
        $html .= '</div>';

        // Highlight
        if ($cardHighlight) {
            $html .= '<div class="mad-dg-card-highlight">' . ($cardHighlight->cellVisible($row) ? $cardHighlight->renderValue($row[$cardHighlight->field] ?? '', $row) : '') . '</div>';
        }

        // Body fields
        if (!empty($cardBody)) {
            $html .= '<div class="mad-dg-card-fields">';
            foreach ($cardBody as $col) {
                $cellVal = $row[$col->field] ?? '';
                if ($cellVal === '' || $cellVal === null || !$col->cellVisible($row)) continue;
                $hlCellStyle = ltrim(static::cellHighlightStyle($rowHighlight, $col), ';');
                $html .= '<div class="mad-dg-card-field' . static::cellHighlightClass($rowHighlight, $col) . '"'
                        . ($hlCellStyle !== '' ? ' style="' . htmlspecialchars($hlCellStyle, ENT_QUOTES) . '"' : '')
                        . " :class=\"{ 'mad-dg-col-hidden': isColHidden('" . $col->colKey() . "') }\">"
                        . '<span class="mad-dg-card-field-label">' . htmlspecialchars($col->label, ENT_QUOTES) . '</span>'
                        . '<span class="mad-dg-card-field-value">' . $col->renderValue($cellVal, $row) . '</span>'
                        . '</div>';
            }
            $html .= '</div>';
        }

        $html .= '</div>'; // card-body

        // Footer: actions (+ o botão do <mad-row-expand>, que no cartão abre
        // a tela na cortina lateral — não há <tr> onde anexar).
        $hasActions = !empty($actions) || !empty($actionGroups);
        $expandBtn  = $rowExpand !== null
            ? \Mad\View\MadBlade::render('components.data-grid-expand-cell', [
                'rxAction' => $rowExpand, 'row' => $row, 'rowId' => $rowId, 'card' => true,
            ])
            : '';
        if ($hasActions || $expandBtn !== '') {
            $html .= '<div class="mad-dg-card-footer"><div class="mad-dg-card-actions">';
            $html .= static::_buildCardActionsHtml($row, $rowId, $actions, $actionGroups);
            $html .= $expandBtn;
            $html .= '</div></div>';
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * Estado do botão da ação no HTML montado em PHP (linha re-renderizada):
     * recusada pela `deny-condition` (fw#636) sai como no Blade —
     * `aria-disabled` + `data-mad-deny`, nunca `disabled` (a dica tem de
     * aparecer) —, com o motivo no `title` quando `$withTitle`; senão
     * `disabled` pela regra da linha/perfil, como antes.
     */
    protected static function _actDisabledHtml(GridAction $act, array $row, bool $withTitle): string
    {
        $deny = $act->denyReason($row);
        if ($deny !== '') {
            return ' aria-disabled="true" data-mad-deny'
                . ($withTitle ? ' title="' . htmlspecialchars($deny, ENT_QUOTES) . '"' : '');
        }

        return $act->isDisabled($row) ? ' disabled' : '';
    }

    /**
     * Gera o HTML dos botões de ação de um card.
     */
    protected static function _buildCardActionsHtml(
        array $row,
        int|string $rowId,
        array $actions,
        array $actionGroups
    ): string {
        $html = '';

        foreach ($actions as $act) {
            if (!$act->isVisible($row)) continue;
            $aId = $row[$act->idField] ?? $rowId;
            $ep  = !empty($act->params) ? ', ' . json_encode($act->rowParams($row)) : '';
            $act = $act->getTransformed($row);
            $dis = static::_actDisabledHtml($act, $row, true);
            $ico = $act->icon
                ? '<i data-lucide="' . htmlspecialchars($act->icon, ENT_QUOTES) . '" style="width:14px;height:14px;"></i>'
                : '';
            $lbl = '<span>' . htmlspecialchars($act->label, ENT_QUOTES) . '</span>';
            $cls = 'mad-dg-card-action' . ($act->isDanger ? ' mad-dg-card-action-danger' : '');

            if ($act->isNav) {
                $html .= '<button type="button" class="' . $cls . '"' . $dis
                        . ' ' . $act->getNavAttr($aId, $row) . '>' . $ico . $lbl . '</button>';
            } elseif ($act->confirm || $act->confirmPopover) {
                $cMsg  = $act->confirmText($row);
                $cType = $act->confirmPopover ? "'popover'" : 'null';
                $click = 'confirmAction(' . json_encode($cMsg)
                       . ", () => \$dispatch('mad-dg-call',{method:" . json_encode($act->method)
                       . ',params:[' . self::rowIdJs($aId) . $ep . "]}), \$event, " . $cType . ')';
                $html .= '<button type="button" class="' . $cls . '"' . $dis
                        . ' @click="' . htmlspecialchars($click, ENT_COMPAT) . '">'
                        . $ico . $lbl . '</button>';
            } else {
                $html .= '<button type="button" class="' . $cls . '"' . $dis
                        . ' mad:click="' . htmlspecialchars($act->method . '(' . self::rowIdJs($aId) . $ep . ')', ENT_COMPAT) . '">'
                        . $ico . $lbl . '</button>';
            }
        }

        foreach ($actionGroups as $grp) {
            $html .= '<div class="mad-dg-dropdown-wrap" x-data="{open:false}" style="position:relative;">';
            $html .= '<button type="button" class="mad-dg-card-action" @click.stop="open=!open"'
                    . ' title="' . htmlspecialchars($grp->label, ENT_QUOTES) . '">';
            if ($grp->icon) $html .= '<i data-lucide="' . htmlspecialchars($grp->icon, ENT_QUOTES) . '" style="width:14px;height:14px;"></i>';
            if ($grp->label) $html .= '<span>' . htmlspecialchars($grp->label, ENT_QUOTES) . '</span>';
            $html .= '</button>';
            $html .= '<div class="mad-dg-dropdown" x-show="open" x-cloak @click.outside="open=false" style="position:absolute;top:100%;right:0;margin-top:4px;z-index:50;">';

            foreach ($grp->actions as $act) {
                if (!$act->isVisible($row)) continue;
                $aId = $row[$act->idField] ?? $rowId;
                $ep  = !empty($act->params) ? ', ' . json_encode($act->rowParams($row)) : '';
                $act = $act->getTransformed($row);
                $cls = 'mad-dg-dropdown-item' . ($act->isDanger ? ' mad-dg-dropdown-danger' : '');
                $dis = static::_actDisabledHtml($act, $row, true);
                $ico = $act->icon
                    ? '<i data-lucide="' . htmlspecialchars($act->icon, ENT_QUOTES) . '" style="width:13px;height:13px;"></i>'
                    : '';

                if ($act->isNav) {
                    $html .= '<button type="button" class="' . $cls . '"' . $dis
                            . ' @click="open=false" ' . $act->getNavAttr($aId, $row) . '>'
                            . $ico . htmlspecialchars($act->label, ENT_QUOTES) . '</button>';
                } elseif ($act->confirm || $act->confirmPopover) {
                    $cMsg  = $act->confirmText($row);
                    $cType = $act->confirmPopover ? "'popover'" : 'null';
                    $click = "open=false; confirmAction(" . json_encode($cMsg)
                           . ", () => \$dispatch('mad-dg-call',{method:" . json_encode($act->method)
                           . ',params:[' . self::rowIdJs($aId) . $ep . "]}), \$event, " . $cType . ')';
                    $html .= '<button type="button" class="' . $cls . '"' . $dis
                            . ' @click="' . htmlspecialchars($click, ENT_COMPAT) . '">'
                            . $ico . htmlspecialchars($act->label, ENT_QUOTES) . '</button>';
                } else {
                    $html .= '<button type="button" class="' . $cls . '"' . $dis
                            . ' @click="open=false" mad:click="' . htmlspecialchars($act->method . '(' . self::rowIdJs($aId) . $ep . ')', ENT_COMPAT) . '">'
                            . $ico . htmlspecialchars($act->label, ENT_QUOTES) . '</button>';
                }
            }

            $html .= '</div></div>';
        }

        return $html;
    }

    /**
     * Gera o HTML de uma <tr> do data-grid em PHP puro.
     * Replica a mesma estrutura que data-grid.blade.php gera (sem edição inline).
     */
    /**
     * Pre-carrega caches usados pelo render dos editores inline:
     *  - editComboOptions    [field => [id => label]] para edit-type=dbcombo
     *  - editSearchToken     [field => string] token AJAX assinado para dbunique-search
     *  - editSearchPreloaded [field => [id => label]] labels do registro selecionado
     *                        em colunas dbunique-search (batch lookup)
     *
     * Mesma logica do data-grid.blade.php — extraida pra ser reusada em renderSingleRow.
     *
     * @param GridColumn[] $visibleColumns
     * @param array<array> $rows  rows da pagina (usado para batch lookup do preloaded)
     * @return array{0: array, 1: array, 2: array}
     */
    public static function _buildEditCaches(array $visibleColumns, array $rows): array
    {
        $editComboOptions    = [];
        $editSearchToken     = [];
        $editSearchPreloaded = [];

        foreach ($visibleColumns as $col) {
            if (!$col->editable) continue;

            // dbcombo — carrega TODAS as options do model
            if ($col->editType === 'dbcombo' && !empty($col->editModel)) {
                try {
                    // F5: builder-native (:editFilters via applyArrayFilters direto no Query Builder).
                    $__m  = class_exists($col->editModel) ? $col->editModel : \Mad\Form\ModelOptionsLoader::resolveModelClass($col->editModel);
                    $__cq = $__m::query();
                    if (!empty($col->editFilters)) {
                        \Mad\Database\QuerySource::applyArrayFilters($__cq, $col->editFilters);
                    }
                    $editComboOptions[$col->field] = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                        $__cq,
                        $col->editKey,
                        $col->editDisplay,
                        $col->editOrderBy ?: null
                    );
                } catch (\Throwable $e) {
                    // Combo da edição na linha vazio, como antes — com o motivo no log.
                    \Mad\Form\OptionsLoadError::report($e, 'edição na grade (dbcombo)', [
                        'field'    => (string) $col->field,
                        'model'    => (string) $col->editModel,
                        'display'  => (string) $col->editDisplay,
                        'order_by' => (string) $col->editOrderBy,
                    ]);
                    $editComboOptions[$col->field] = [];
                }
                continue;
            }

            // dbunique-search — token AJAX + batch label lookup dos IDs presentes nas rows
            if ($col->editType === 'dbunique-search' && !empty($col->editModel)) {
                try {
                    // F5: builder-native — token carrega query_sql/bindings compilados do Query Builder.
                    $__m  = class_exists($col->editModel) ? $col->editModel : \Mad\Form\ModelOptionsLoader::resolveModelClass($col->editModel);
                    $__cq = $__m::query();
                    if (!empty($col->editFilters)) {
                        \Mad\Database\QuerySource::applyArrayFilters($__cq, $col->editFilters);
                    }
                    [$__sql, $__binds] = \Mad\Database\QuerySource::compileSql($__cq);
                    $editSearchToken[$col->field] = \Mad\Http\MadStateCrypt::encrypt([
                        'database'       => static::_searchTokenDatabase($col->editDatabase, $__cq),
                        'model'          => $col->editModel,
                        'key'            => $col->editKey,
                        'display'        => $col->editDisplay,
                        'order'          => $col->editOrderBy,
                        'column'         => '',
                        'query_sql'      => $__sql,
                        'query_bindings' => $__binds,
                        'limit'          => 500,
                    ]);

                    // Batch lookup dos labels (sem N+1)
                    $ids = [];
                    foreach ($rows as $r) {
                        $v = $r[$col->field] ?? null;
                        if ($v !== null && $v !== '') $ids[(string)$v] = true;
                    }
                    if (!empty($ids)) {
                        $__lq = $__m::query()->whereIn($col->editKey, array_keys($ids));
                        $editSearchPreloaded[$col->field] = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                            $__lq,
                            $col->editKey,
                            $col->editDisplay,
                            null
                        ) ?: [];
                    } else {
                        $editSearchPreloaded[$col->field] = [];
                    }
                } catch (\Throwable $e) {
                    \Mad\Form\OptionsLoadError::report($e, 'edição na grade (dbunique-search)', [
                        'field'   => (string) $col->field,
                        'model'   => (string) $col->editModel,
                        'display' => (string) $col->editDisplay,
                    ]);
                    $editSearchToken[$col->field]     = '';
                    $editSearchPreloaded[$col->field] = [];
                }
            }
        }

        return [$editComboOptions, $editSearchToken, $editSearchPreloaded];
    }

    /**
     * Conexão do token de busca AJAX (filtro `dbsearch`, edição inline
     * `dbunique-search`): a declarada na coluna; sem ela, a do PRÓPRIO builder
     * — é contra ela que o `query_sql` do token foi compilado (a do model,
     * senão a default do app). O Studio omite `filter-database` quando é o
     * banco padrão; antes caía na constante MAIN_DATABASE, que o app gerado não
     * define — o Error ia pro catch, o token saía vazio e a busca respondia
     * "Nenhum registro encontrado" para qualquer termo.
     */
    protected static function _searchTokenDatabase(string $declared, $query): string
    {
        if ($declared !== '') {
            return $declared;
        }

        return \Mad\Database\QuerySource::connectionName($query) ?: (string) config('database.default');
    }

    /**
     * Pre-carrega os caches do render dos filtros TIPADOS. Gêmeo de
     * _buildEditCaches:
     *  - filterComboOptions [field => [id => label]]  dbcombo/multi com model
     *  - filterSearchToken  [field => string]         token AJAX do dbsearch
     *  - filterActiveLabels [field => [id => label]]  rótulo do chip ativo
     *
     * As options são memoizadas por configuração: sem isso a MESMA query roda a
     * cada render do grid. E o rótulo do chip sai de um whereIn batelado — o
     * caminho legado fazia um `find()` por chip, dentro do loop do Blade.
     *
     * O memo é POR REQUEST e por unidade/tenant (DataScope::memo). Era um
     * `static` da classe: num worker persistente (Octane) a lista carregada
     * pela query escopada da unidade A era servida à unidade B.
     *
     * @param GridColumn[] $visibleColumns
     * @param array        $colFilters  state dos filtros ativos
     * @return array{0: array, 1: array, 2: array}
     */
    public static function _buildFilterCaches(array $visibleColumns, array $colFilters): array
    {
        $filterComboOptions = [];
        $filterSearchToken  = [];
        $filterActiveLabels = [];

        foreach ($visibleColumns as $col) {
            if (! ($col instanceof GridColumn) || $col->filterKind === '') continue;

            $needsOptions = in_array($col->filterKind, ['dbcombo', 'multi'], true);
            $needsSearch  = $col->filterKind === 'dbsearch';
            if ((! $needsOptions && ! $needsSearch) || $col->filterModel === '') continue;

            try {
                $model = class_exists($col->filterModel)
                    ? $col->filterModel
                    : \Mad\Form\ModelOptionsLoader::resolveModelClass($col->filterModel);

                // `filter-database` declarado resolve a connection via Model::on()
                // (mesmo padrão do MadDbSearchService/MadGantt). Antes só o token
                // do dbsearch usava a database — options e labels saíam da default.
                $db = $col->filterDatabase;

                if ($needsOptions) {
                    // database + order na chave: duas colunas com o mesmo model e
                    // connection/direção diferentes NÃO podem colidir no memo.
                    $memoKey = md5(implode('|', [
                        $model, json_encode($col->filterFilters),
                        $col->filterDisplay, $col->filterOrderBy, $col->filterKey,
                        $db, $col->filterOrder,
                    ]));

                    $filterComboOptions[$col->field] = \Mad\Database\DataScope::memo('grid.filter_options', $memoKey, function () use ($model, $db, $col) {
                        $q = $db !== '' ? $model::on($db) : $model::query();
                        if (! empty($col->filterFilters)) {
                            \Mad\Database\QuerySource::applyArrayFilters($q, $col->filterFilters);
                        }

                        return \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                            $q,
                            $col->filterKey,
                            $col->filterDisplay ?: 'nome',
                            $col->filterOrderBy ?: null,
                            $col->filterOrder === 'desc' ? 'desc' : 'asc'
                        );
                    });
                }

                if ($needsSearch) {
                    // Mesmo formato do token de edição inline, de propósito: assim
                    // o MadDbSearchService::onSearch atende os dois sem alteração.
                    $q = $db !== '' ? $model::on($db) : $model::query();
                    if (! empty($col->filterFilters)) {
                        \Mad\Database\QuerySource::applyArrayFilters($q, $col->filterFilters);
                    }
                    [$sql, $binds] = \Mad\Database\QuerySource::compileSql($q);
                    $filterSearchToken[$col->field] = MadStateCrypt::encrypt([
                        'database'       => static::_searchTokenDatabase($db, $q),
                        'model'          => $col->filterModel,
                        'key'            => $col->filterKey,
                        'display'        => $col->filterDisplay ?: 'nome',
                        'order'          => $col->filterOrderBy,
                        'order_dir'      => $col->filterOrder ?: 'asc',
                        'column'         => '',
                        'query_sql'      => $sql,
                        'query_bindings' => $binds,
                        'limit'          => 500,
                    ]);
                }

                // Rótulo do(s) valor(es) ativo(s) — um whereIn por coluna.
                $active = $colFilters[$col->colFilterField ?: $col->field]['value'] ?? null;
                $ids    = array_values(array_filter(
                    is_array($active) ? $active : [$active],
                    fn($v) => is_scalar($v) && (string) $v !== ''
                ));
                if ($ids !== []) {
                    // dbcombo/multi já têm o mapa completo carregado.
                    if (! empty($filterComboOptions[$col->field])) {
                        $filterActiveLabels[$col->field] = $filterComboOptions[$col->field];
                    } else {
                        $filterActiveLabels[$col->field] = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                            ($db !== '' ? $model::on($db) : $model::query())->whereIn($col->filterKey, $ids),
                            $col->filterKey,
                            $col->filterDisplay ?: 'nome',
                            null
                        ) ?: [];
                    }
                }
            } catch (\Throwable $e) {
                @error_log('[MadDataGrid] falha ao carregar opcoes do filtro ('
                    . $col->filterModel . '.' . $col->field . '): ' . $e->getMessage());
                if ($needsOptions) $filterComboOptions[$col->field] = [];
                if ($needsSearch)  $filterSearchToken[$col->field]  = '';
            }
        }

        return [$filterComboOptions, $filterSearchToken, $filterActiveLabels];
    }

    /**
     * Rótulo legível de um filtro ativo, por tipo. Range vira "de X até Y" (ou
     * só um lado quando o outro está aberto), multi lista os primeiros com
     * "+N", bool vira Sim/Não.
     */
    public static function filterChipLabel(GridColumn $col, mixed $value, array $labels = []): string
    {
        $kind = $col->filterKind;

        if (str_ends_with($kind, '-range')) {
            [$a, $b] = static::_rangeParts($value);
            $a = $a !== null ? static::filterValueLabel($col, $a, $kind) : null;
            $b = $b !== null ? static::filterValueLabel($col, $b, $kind) : null;
            if ($a !== null && $b !== null) return __('grid.filter_range_between', ['from' => $a, 'to' => $b]);
            if ($a !== null)                return __('grid.filter_range_from',    ['from' => $a]);
            if ($b !== null)                return __('grid.filter_range_to',      ['to'   => $b]);
            return '';
        }

        if ($kind === 'multi') {
            $items = static::_scalarList($value);
            $names = array_map(fn($v) => (string) ($labels[$v] ?? $col->filterOpts[$v] ?? $v), $items);
            $head  = array_slice($names, 0, 3);
            $rest  = count($names) - count($head);
            return implode(', ', $head)
                . ($rest > 0 ? ' ' . __('grid.filter_selected_more', ['count' => $rest]) : '');
        }

        if ($kind === 'bool') {
            return (string) $value === $col->filterTrue ? __('grid.yes') : __('grid.no');
        }

        $scalar = is_array($value) ? reset($value) : $value;
        if ($kind === 'date' || $kind === 'number') {
            return static::filterValueLabel($col, is_scalar($scalar) ? (string) $scalar : '', $kind);
        }
        return (string) ($labels[$scalar] ?? $col->filterOpts[$scalar] ?? $scalar);
    }

    /**
     * Um valor de filtro de data/número como a COLUNA o mostra.
     *
     * O filtro guarda a data em `Y-m-d` e o número cru do input ("5000"); o
     * chip repetia os dois assim — "a partir de 2026-01-01", "até 5000" — ao
     * lado de uma grade em "01/01/2026" e "5.000,00".
     *
     *  - data: a máscara da coluna (`date="d/m/Y"`) quando ela é só de dia; o
     *    filtro é por DIA, então coluna com hora (ou sem `date`) usa o formato
     *    de data do idioma;
     *  - número: dinheiro/número da coluna (mesma formatação da célula), token
     *    built-in numérico do formatter, ou — sem formato — milhar e decimal do
     *    idioma com as casas que foram digitadas.
     *
     * Valor que não é data/número (estado antigo, digitação livre) sai como veio.
     *
     * @param string $kind date | date-range | number | number-range ('' = o da coluna)
     */
    public static function filterValueLabel(GridColumn $col, string $value, string $kind = ''): string
    {
        $kind = $kind !== '' ? $kind : $col->filterKind;
        $v    = trim($value);
        if ($v === '') {
            return '';
        }

        if ($kind === 'date' || $kind === 'date-range') {
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ]\d{2}:\d{2}(?::\d{2})?)?$/', $v, $m)
                || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return $value;
            }
            $day = new \DateTimeImmutable("{$m[1]}-{$m[2]}-{$m[3]}");
            $fmt = ($col->isDate && $col->dateFormat !== '' && ! preg_match('/[aABgGhHisuveIOPpTZcrU]/', $col->dateFormat))
                ? $col->dateFormat
                : static::_localeDateFormat();

            // Mesmo texto da célula: nomes de dia/mês no idioma do app.
            return \Mad\Support\ValueFormatter::formatDate($day, $fmt);
        }

        if ($kind === 'number' || $kind === 'number-range') {
            if (! is_numeric($v)) {
                return $value;
            }
            [$dec, $tho] = \Mad\Support\ValueFormatter::separators();
            if ($col->isMoney) {
                return trim($col->moneyPrefix . ' ' . number_format((float) $v, $col->moneyDecimals, $dec, $tho));
            }
            if ($col->isNumber) {
                return number_format((float) $v, $col->numberDecimals, $dec, $tho);
            }
            if (in_array($col->builtinFormat, [
                'money', 'currency-usd', 'currency-eur', 'currency-gbp', 'currency-jpy',
                'number', 'number-en', 'integer', 'percent', 'decimal-4',
            ], true)) {
                return \Mad\Support\ValueFormatter::apply($v, $col->builtinFormat);
            }

            return static::_localeNumber($v);
        }

        return $value;
    }

    /** Formato de data do idioma do app (pt-BR/es: d/m/Y). */
    protected static function _localeDateFormat(): string
    {
        $fmt = \Mad\I18n\MadLang::t('mad.tempo.date_format');

        return ($fmt === '' || $fmt === 'mad.tempo.date_format') ? 'd/m/Y' : $fmt;
    }

    /**
     * Número cru ("1234.5") com milhar e decimal do idioma ("1.234,5"; em
     * inglês "1,234.5"), mantendo as casas digitadas.
     */
    protected static function _localeNumber(string $v): string
    {
        $en       = str_starts_with(strtolower(\Mad\I18n\MadLang::getLocale()), 'en');
        $decimals = preg_match('/\.(\d+)$/', $v, $m) ? min(strlen($m[1]), 6) : 0;

        return number_format((float) $v, $decimals, $en ? '.' : ',', $en ? ',' : '.');
    }

    protected static function _buildRowHtml(
        array $row,
        int|string $rowId,
        string $_rowPrefix,
        array $visibleColumns,
        array $actions,
        array $actionGroups,
        bool $hasActions,
        string $actionSide,
        array $editComboOptions = [],
        array $editSearchToken = [],
        array $editSearchPreloaded = [],
        bool $selectable = false,
        ?array $rowHighlight = null,
        ?GridAction $rowExpand = null,
        int|string $actionsInline = 0,
        array $cardColumns = [],
        bool $rowClick = false,
        ?array $selectMark = null
    ): string {
        // Reusa o partial Blade da row (mesmo render do primeiro paint)
        // — assim o manage_row tem os mesmos editores inline / click / dblclick.
        try {
            return \Mad\View\MadBlade::render('components.data-grid-row', [
                'row'                 => $row,
                'rowId'               => $rowId,
                '_rowPrefix'          => $_rowPrefix,
                'visibleColumns'      => $visibleColumns,
                'actions'             => $actions,
                'actionGroups'        => $actionGroups,
                'hasActions'          => $hasActions,
                'actionSide'          => $actionSide,
                'editComboOptions'    => $editComboOptions,
                'editSearchToken'     => $editSearchToken,
                'editSearchPreloaded' => $editSearchPreloaded,
                'selectable'          => $selectable,
                'isEven'              => false,
                'rowDepth'            => 0,
                '_lastRow'            => null,
                '_hl'                 => $rowHighlight,
                'rowExpandAction'     => $rowExpand,
                'gridActionsInline'   => $actionsInline,
                'gridCardColumns'     => $cardColumns,
                'rowClick'            => $rowClick,
                'gridSelectMarks'     => $selectMark !== null ? [(string) $rowId => $selectMark] : null,
                'gridSelectLive'      => true,
            ]);
        } catch (\Throwable $e) {
            // Fallback minimo — texto cru sem editores. Nao deveria acontecer em
            // producao, e marca claramente o erro pra investigar.
            $rid  = htmlspecialchars($_rowPrefix . $rowId, ENT_QUOTES);
            $html = '<tr class="mad-dg-row" data-row-id="' . $rid . '">';
            foreach ($visibleColumns as $col) {
                $cellVal  = $row[$col->field] ?? '';
                $rendered = $col->renderValue($cellVal, $row);
                $html .= '<td class="mad-dg-cell' . $col->nowrapClass() . '" style="text-align:' . $col->align . ';">' . $rendered . '</td>';
            }
            $html .= '</tr>';
            return $html;
        }
    }

    /**
     * Gera o HTML da célula de ações de uma row.
     */
    protected static function _buildActionsCell(
        array $row,
        int|string $rowId,
        array $actions,
        array $actionGroups
    ): string {
        $html = '<td class="mad-dg-cell mad-dg-actions-cell"><div class="mad-dg-actions">';

        foreach ($actions as $act) {
            if (!$act->isVisible($row)) continue;
            $aId = $row[$act->idField] ?? $rowId;
            $ep  = !empty($act->params) ? ', ' . json_encode($act->rowParams($row)) : '';
            $act = $act->getTransformed($row);
            $dis = static::_actDisabledHtml($act, $row, false);
            // Botão recusado pelo perfil explica o porquê no lugar do rótulo —
            // .mad-dg-action-btn:disabled não tem pointer-events:none, o title
            // do próprio botão aparece. Idem o motivo da deny-condition (fw#636).
            $ttl = ' title="' . htmlspecialchars($act->tooltip($row), ENT_QUOTES) . '"' . $act->tipAttr($row);
            $ico = $act->icon
                ? '<i data-lucide="' . htmlspecialchars($act->icon, ENT_QUOTES) . '" style="width:14px;height:14px;"></i>'
                : '';
            $lbl = ($act->label && !$act->icon) ? htmlspecialchars($act->label, ENT_QUOTES) : '';

            if ($act->isNav) {
                $html .= '<button type="button" class="' . $act->btnClass() . '"' . $dis . $ttl
                        . ' ' . $act->getNavAttr($aId, $row) . '>' . $ico . $lbl . '</button>';
            } elseif ($act->confirm || $act->confirmPopover) {
                $cMsg  = $act->confirmText($row);
                $cType = $act->confirmPopover ? "'popover'" : 'null';
                $click = 'confirmAction(' . json_encode($cMsg)
                       . ", () => \$dispatch('mad-dg-call',{method:" . json_encode($act->method)
                       . ',params:[' . self::rowIdJs($aId) . $ep . "]}), \$event, " . $cType . ')';
                $html .= '<button type="button" class="' . $act->btnClass() . '"' . $dis . $ttl
                        . ' @click="' . htmlspecialchars($click, ENT_COMPAT) . '">'
                        . $ico . $lbl . '</button>';
            } else {
                $html .= '<button type="button" class="' . $act->btnClass() . '"' . $dis . $ttl
                        . ' mad:click="' . htmlspecialchars($act->method . '(' . self::rowIdJs($aId) . $ep . ')', ENT_COMPAT) . '">'
                        . $ico . $lbl . '</button>';
            }
        }

        foreach ($actionGroups as $grp) {
            $gc = 'mad-dg-action-btn' . ($grp->label ? ' mad-dg-action-btn-group' : '');
            $html .= '<div class="mad-dg-dropdown-wrap" x-data="{open:false}">';
            $html .= '<button type="button" class="' . $gc . '" @click.stop="open=!open"'
                    . ' title="' . htmlspecialchars($grp->label, ENT_QUOTES) . '">';
            if ($grp->icon) $html .= '<i data-lucide="' . htmlspecialchars($grp->icon, ENT_QUOTES) . '" style="width:14px;height:14px;"></i>';
            if ($grp->label) $html .= '<span class="mad-dg-action-btn-label">' . htmlspecialchars($grp->label, ENT_QUOTES) . '</span>';
            $html .= '</button>';
            $html .= '<div class="mad-dg-dropdown" x-show="open" x-cloak @click.outside="open=false">';

            foreach ($grp->actions as $act) {
                if (!$act->isVisible($row)) continue;
                $aId = $row[$act->idField] ?? $rowId;
                $ep  = !empty($act->params) ? ', ' . json_encode($act->rowParams($row)) : '';
                $act = $act->getTransformed($row);
                $cls = 'mad-dg-dropdown-item' . ($act->isDanger ? ' mad-dg-dropdown-danger' : '');
                $dis = static::_actDisabledHtml($act, $row, false);
                // Item recusado pelo perfil (ou pela deny-condition) ganha a dica
                // do porquê (item de menu não tem rótulo em title — só o texto ao lado).
                $den = $act->refusalTitle($row);
                if ($den !== '') $dis .= ' title="' . htmlspecialchars($den, ENT_QUOTES) . '"';
                $ico = $act->icon
                    ? '<i data-lucide="' . htmlspecialchars($act->icon, ENT_QUOTES) . '" style="width:13px;height:13px;"></i>'
                    : '';

                if ($act->isNav) {
                    $html .= '<button type="button" class="' . $cls . '"' . $dis
                            . ' @click="open=false" ' . $act->getNavAttr($aId, $row) . '>'
                            . $ico . htmlspecialchars($act->label, ENT_QUOTES) . '</button>';
                } elseif ($act->confirm || $act->confirmPopover) {
                    $cMsg  = $act->confirmText($row);
                    $cType = $act->confirmPopover ? "'popover'" : 'null';
                    $click = "open=false; confirmAction(" . json_encode($cMsg)
                           . ", () => \$dispatch('mad-dg-call',{method:" . json_encode($act->method)
                           . ',params:[' . self::rowIdJs($aId) . $ep . "]}), \$event, " . $cType . ')';
                    $html .= '<button type="button" class="' . $cls . '"' . $dis
                            . ' @click="' . htmlspecialchars($click, ENT_COMPAT) . '">'
                            . $ico . htmlspecialchars($act->label, ENT_QUOTES) . '</button>';
                } else {
                    $html .= '<button type="button" class="' . $cls . '"' . $dis
                            . ' @click="open=false" mad:click="' . htmlspecialchars($act->method . '(' . self::rowIdJs($aId) . $ep . ')', ENT_COMPAT) . '">'
                            . $ico . htmlspecialchars($act->label, ENT_QUOTES) . '</button>';
                }
            }

            $html .= '</div></div>';
        }

        $html .= '</div></td>';
        return $html;
    }
}
