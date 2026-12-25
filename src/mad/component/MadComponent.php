<?php
namespace Mad\Component;
use Illuminate\Database\Eloquent\Model;
use Mad\Form\MadComboOrigin;
use Mad\Form\MadForm;
use Mad\Form\ModelOptionsLoader;
use Mad\Grid\MadDataGrid;
use Mad\Http\MadRequest;
use Mad\Http\MadResponse;
use Mad\Http\MadStateCrypt;
use Mad\Ui\MadAction;
use Mad\Ui\MadDbErrorMessage;
use Mad\Ui\MadErrorPage;
use Mad\Ui\MadErrorRenderer;
use Mad\View\MadBlade;



/**
 * MadComponent — Componente PHP reativo, similar ao Livewire.
 *
 * ┌─ Como criar um componente ────────────────────────────────────────────────┐
 * │                                                                           │
 * │  1. Crie a classe em app/components/                                      │
 * │     class ContadorComponent extends \Mad\Component\MadComponent                     │
 * │     {                                                                     │
 * │         public int    $contador = 0;     ← propriedades públicas          │
 * │         public string $nome     = '';    ← são sincronizadas              │
 * │         public MadForm $form;            ← formulário como VO             │
 * │                                                                           │
 * │         public function incrementar(): void { $this->contador++; }       │
 * │         public function resetar(): void     { $this->contador = 0; }     │
 * │                                                                           │
 * │         protected function view(): string|array                           │
 * │         {                                                                 │
 * │             return 'components.contador';                                 │
 * │             // OU com dados extras para a view:                           │
 * │             // return ['components.contador', ['chart' => $html]];        │
 * │         }                                                                 │
 * │     }                                                                     │
 * │                                                                           │
 * │  2. Crie a view em app/resources/views/components/contador.blade.php      │
 * │     <div>                                                                 │
 * │         <p>{{ $contador }}</p>                                             │
 * │         <button mad:click="incrementar">+</button>                        │
 * │         <input mad:model="nome" value="{{ $nome }}">                      │
 * │     </div>                                                                │
 * │                                                                           │
 * │  3. Use na sua view ou controller:                                        │
 * │     {!! \Mad\View\MadBlade::component(ContadorComponent::class) !!}            │
 * │     {!! \Mad\View\MadBlade::component(MeuComp::class, ['id' => 5]) !!}        │
 * │                                                                           │
 * └───────────────────────────────────────────────────────────────────────────┘
 *
 * ┌─ Lifecycle (inspirado no Livewire 3) ─────────────────────────────────────┐
 * │                                                                           │
 * │  Primeira carga (show):                                                   │
 * │    boot() → mount($params) → rendering() → render() → rendered()         │
 * │    → dehydrate()                                                          │
 * │                                                                           │
 * │  Requisições AJAX (mad:click, mad:model):                                 │
 * │    boot() → hydrate() → updating/updated → action() →                    │
 * │    rendering() → render() → rendered() → dehydrate()                     │
 * │                                                                           │
 * └───────────────────────────────────────────────────────────────────────────┘
 *
 * ┌─ Hooks disponíveis ────────────────────────────────────────────────────────┐
 * │                                                                           │
 * │  boot()                          Toda requisição (inicial e AJAX)         │
 * │  mount(array $params)            Apenas na primeira carga                 │
 * │  hydrate()                       Após restaurar estado (AJAX)             │
 * │  updating(prop, old, new)        Antes de prop mudar via mad:model        │
 * │  updatingProp(new, old)          Idem, por prop específica                │
 * │  updated(prop, value)            Após prop mudar via mad:model            │
 * │  updatedProp(value)              Idem, por prop específica                │
 * │  rendering()                     Antes de render()                        │
 * │  rendered(string $html)          Após render()                            │
 * │  dehydrate()                     Antes de serializar o estado             │
 * │  exception(Throwable, callable)  Captura exceções na action               │
 * │                                                                           │
 * └───────────────────────────────────────────────────────────────────────────┘
 *
 * Diretivas disponíveis no Blade:
 *   mad:click="metodo"           → chama o método ao clicar
 *   mad:click="metodo(1, 'x')"   → chama com parâmetros
 *   mad:model="propriedade"      → two-way binding (sincroniza no próximo action)
 *   mad:model.live="propriedade" → two-way binding imediato (debounced)
 *   mad:submit="metodo"          → chama o método ao enviar o form
 *   mad:loading                  → visível apenas durante requisição
 *   mad:loading.remove           → escondido durante requisição
 */
abstract class MadComponent
{
    /**
     * Ações genéricas dos blocos de banco (`<mad-db-blocks>` e os presets
     * `<mad-comments>`/`<mad-attachments>`): blockAdd/blockEdit/blockRemove/
     * blockUpdate. Ficam na BASE de propósito — o Blade sozinho declara a
     * lista de filhos com formulário e o dev não escreve handler nenhum
     * (antes era preciso lembrar do `use MadDbBlocksTrait;` no controller,
     * exatamente o tipo de passo manual que se esquece).
     *
     * Segurança: toda ação exige o state CRIPTOGRAFADO que o componente
     * emitiu (model/FK/colunas viajam assinados — cliente não forja) e passa
     * pelo PermissionGate do wire, como qualquer outra action.
     *
     * Subclasses que já declaram `use MadDbBlocksTrait;` continuam válidas
     * (PHP permite a filha reusar trait do pai; a versão da filha vence).
     */
    use \Mad\Form\MadDbBlocksTrait;

    // Ação `onRunRoutine` (botão / ação de linha "Executar rotina"): toda tela
    // ganha, como os blocos acima; o handler a libera pelo nome.
    use \Mad\Routine\RunsRoutines;

    /** Tipos de wrapper de página. Use nas subclasses:
     *   protected static string $wrapper = self::MODAL;
     *
     * PADRÃO DE APRESENTAÇÃO: $wrapper declara a apresentação PADRÃO do
     * componente quando aberto standalone (MadAction::auto() lê via
     * getWrapper()). O CHAMADOR pode sobrescrever a apresentação por
     * invocação — `drawer` e `row` no <mad-nav> da grid — sem que o
     * componente precise mudar. No modo row-attach (form anexado à linha
     * da grid) o chrome drawer/modal é pulado e a view pode se adaptar
     * consultando $that->isRowAttach() (ex.: esconder abas, layout
     * compacto de edição rápida).
     */
    const INTERNAL = 'internal';
    const MODAL    = 'modal';
    const DRAWER   = 'drawer';

    /** Define como o componente é apresentado ao chamar show(). */
    protected static string $wrapper = self::MODAL;

    /** Título exibido no header do modal ou drawer. */
    protected static string $title = '';

    /** Tamanho do modal/drawer: sm | md | lg | xl — ou valor CSS direto: '800px', '75%', '60vw' */
    protected static string $size = 'lg';

    /** Lado do drawer: right | left */
    protected static string $side = 'right';

    /**
     * Registrar as requisições desta tela no log de requisições (Logs ›
     * Requisições)? Tela com conteúdo sensível (ouvidoria, denúncia, conversa
     * 1:1) declara `protected static bool $requestLog = false;` e nem a
     * abertura nem as ações dela são gravadas: sem login, IP nem corpo do envio.
     */
    protected static bool $requestLog = true;

    /**
     * Clique na área escurecida fecha a gaveta/modal da tela? Desligado: a
     * tela costuma ser um formulário e o clique fora perdia o que foi
     * digitado. X, Esc, Voltar e Salvar fecham sempre. Ligue em telas só de
     * consulta, se quiser o fechamento rápido.
     */
    protected static bool $closeOnBackdrop = false;

    /**
     * Bag de dados de formulário legado — armazena automaticamente qualquer campo
     * cujo `name` não corresponda a uma prop pública declarada pelo desenvolvedor.
     *
     * @deprecated Usar MadForm como propriedade pública. Ex: public MadForm $form;
     */
    public array $_fields = [];

    private string $_id    = '';
    private string $_class = '';

    /** Forward params persistidos no state para restaurar em MadWire requests. */
    protected array $_forwardParams = [];

    /**
     * Aberto em modo row-attach (anexado à linha da grid)? Detectado pelo
     * header X-Mad-Row-Attach no GET inicial e PERSISTIDO no state — os POSTs
     * do MadWire não reenviam o header, mas o re-render (ex.: erro de
     * validação) precisa manter a view no modo compacto.
     */
    protected bool $_rowAttach = false;

    /**
     * Aberta pela ação Visualizar da listagem (`<mad-grid view-action>`, fórum
     * #351: o `onEdit` da tela com `mad_view=1`): campos em leitura, sem os
     * botões que gravam, e o canal reativo recusa gravar
     * ({@see \Mad\Form\ViewOnly}). PERSISTIDO no state criptografado: o
     * navegador não desliga o modo (o parâmetro só LIGA — restringe quem o
     * manda, nunca libera nada).
     */
    protected bool $_viewOnly = false;

    /**
     * Ações próprias da tela que continuam valendo no modo Visualizar (só
     * leem: imprimir, gerar PDF). As outras são recusadas nesse modo.
     *
     *   protected static array $viewActions = ['onImprimir'];
     *
     * @var list<string>
     */
    protected static array $viewActions = [];

    /**
     * Combo que abriu esta tela ("Sem resultados → Cadastrar novo"), decriptado
     * do token assinado `_mad_origin`. Guardado como array porque PERSISTE NO
     * STATE — o POST do MadWire (o save) não reenvia a query string do GET
     * inicial, e é justamente no save que a origem precisa ser conhecida.
     * Exposto tipado por comboOrigin().
     *
     * @var array<string, string>
     */
    protected array $_comboOrigin = [];

    /**
     * Campos com mensagem de erro pintada pela resposta de uma ação
     * (`fieldError()`): campo => ação que pintou. Sobrevive aos POSTs do wire.
     *
     * @var array<string,string>
     */
    private array $_paintedErrors = [];

    /** @var array<string, MadForm> os formulários como vieram do estado da tela (a ação pode trocá-los) */
    private array $_openedForms = [];

    /**
     * Propriedades públicas que a tela entregou com uma DATA no formato do
     * banco e que têm um campo de data com o mesmo nome no formulário (fw#274).
     * Viajam no estado: o que o navegador devolve para elas volta ao formato
     * do banco — ver {@see _keepDbDates()}.
     *
     * @var array<string, true>
     */
    private array $_dbDateProps = [];

    /**
     * Cache de nomes de props públicas por classe.
     * Evita Reflection repetida a cada render/getState.
     *
     * @var array<class-string, string[]>
     */
    private static array $_propCache = [];

    /** Indica que boot()+mount() já foram executados (evita dupla chamada). */
    private bool $_mounted = false;

    /** A tela voltou do estado (uma ação), e não de uma abertura. */
    private bool $_fromState = false;

    /**
     * Parâmetros da abertura que vieram do endereço, sem os que o código passou.
     * Null: o mount() foi chamado direto pelo código, e tudo é dele.
     *
     * @var array<int|string, mixed>|null
     */
    private ?array $_addressParams = null;

    /**
     * A exceção que o show() capturou e trocou pelo cartão de erro. O status da
     * resposta continua 200, então é por aqui que quem despacha a tela fica
     * sabendo que ela não montou ({@see renderFailure()}).
     */
    private ?\Throwable $_renderFailure = null;

    /**
     * O método de entrada devolveu uma MadResponse: o show() emitiu só ela,
     * sem a tela ({@see respondedWithoutScreen()}).
     */
    private bool $_responseOnly = false;

    /**
     * Chave da ação recusada pela fase contextual no {@see show()} ("insert",
     * "edit") — o `MadAppController` responde 403 com ela. Null = nada recusado.
     */
    private ?string $_deniedAction = null;

    /** Título do <mad-page-header> desta tela, anotado durante o render (ver
     *  _notePageHeaderTitle). Não serializado: todo redesenho completo passa
     *  pelo cabeçalho de novo (a exportação da listagem o congela no exportMeta). */
    protected string $_pageHeaderTitle = '';

    // ── Getters estáticos públicos (usados por MadComponentWrapper) ───────────

    public static function getWrapper(): string { return static::$wrapper; }
    public static function getTitle(): string   { return static::translatedTitle(static::$title); }
    public static function getSize(): string    { return static::$size; }
    public static function getSide(): string    { return static::$side; }
    public static function logsRequests(): bool { return static::$requestLog; }
    public static function getCloseOnBackdrop(): bool { return static::$closeOnBackdrop; }

    /**
     * Título da tela no idioma do usuário. O título é gravado como texto no
     * idioma principal do projeto (`'Cadastro de cliente'`); o MadBuilder
     * exporta em `lang/{locale}.json` a tradução de cada texto cadastrado em
     * Traduções, então `__()` devolve o texto traduzido — ou o próprio texto
     * quando não há tradução. Chave `grupo.chave` também funciona.
     * Resultado não-string (texto que colide com nome de arquivo de `lang/`,
     * ex.: "Billing" devolveria o array do grupo) → o texto original.
     */
    protected static function translatedTitle(string $title): string
    {
        if ($title === '' || !function_exists('__')) {
            return $title;
        }
        try {
            $translated = __($title);
        } catch (\Throwable) {
            return $title;
        }
        return is_string($translated) && $translated !== '' ? $translated : $title;
    }

    // ── Lifecycle hooks — sobrescreva nas subclasses ──────────────────────────

    /**
     * Chamado no início de TODA requisição, antes de qualquer outro hook.
     * Use para setup compartilhado entre primeira carga e AJAX (ex: auth, DB).
     */
    public function boot(): void {}

    /**
     * Chamado uma única vez na primeira montagem do componente.
     * Use para inicializar propriedades com base nos parâmetros recebidos.
     *
     * Subclasses podem declarar o tipo que preferirem:
     *   mount(array $params = [])       — array associativo (compatibilidade)
     *   mount(MadRequest $request)      — objeto tipado com accessors
     *   mount()                         — sem parametros
     *
     * O _resolveAndCall() injeta o tipo correto automaticamente.
     */
    public function mount(): void {}

    /**
     * Chamado após restaurar o estado nas requisições AJAX (não na primeira carga).
     * Use para recarregar dados que não foram serializados no mad_state.
     */
    public function hydrate(): void {}

    /**
     * Chamado antes de uma prop ser atualizada via mad:model.
     *
     * @param string $prop  Nome da propriedade
     * @param mixed  $old   Valor atual
     * @param mixed  $new   Valor que será atribuído
     */
    public function updating(string $prop, mixed $old, mixed $new): void {}

    /**
     * Chamado após uma prop ser atualizada via mad:model.
     *
     * @param string $prop  Nome da propriedade
     * @param mixed  $value Novo valor (já atribuído)
     */
    public function updated(string $prop, mixed $value): void {}

    /**
     * Chamado imediatamente antes de render().
     * Use para preparar dados de última hora para a view.
     */
    public function rendering(): void {}

    /**
     * Chamado imediatamente após render(), recebe o HTML gerado.
     *
     * @param string $html HTML renderizado pelo Blade
     */
    public function rendered(string $html): void {}

    /**
     * Flag runtime para forçar full re-render na request atual.
     * Use `$this->forceFullRender()` dentro de uma action para ativar.
     */
    protected bool $_forceFullRender = false;

    /**
     * Força o MadComponentHandler a emitir HTML completo em vez de ops parciais
     * no final da action atual. Útil quando a mudança de estado afeta estrutura
     * (ex: troca de view mode que muda blocos inteiros do template).
     */
    public function forceFullRender(): void
    {
        $this->_forceFullRender = true;
    }

    /**
     * Retorna true se o componente carregou dados internos não-serializados
     * (ex: MadDataGrid após loadData) e precisa de re-render completo,
     * ignorando a otimização auto-bind do MadComponentHandler.
     *
     * @internal Consultado por MadComponentHandler::process()
     */
    public function _needsFullRender(): bool { return $this->_forceFullRender; }

    /**
     * `MadResponse::resetScreen()` (fórum #575): esta tela aberta de novo, como
     * no Novo. Instância nova da mesma classe, no mesmo lugar do navegador
     * (mesmo id), com o que a ABERTURA deixou no estado — parâmetros repassados,
     * tela anexada à linha, modo Visualizar, origem do combo —, `boot()` e
     * `mount()` com os parâmetros repassados. O que a ação deixou (registro
     * carregado, campos preenchidos, chave) fica para trás; o redesenho é
     * completo, então o que a tela lê do banco (a grade embaixo do formulário)
     * vem relido.
     *
     * Sem os outros parâmetros da abertura (a chave do `?id=`, o método): eles
     * não estão no estado, e voltar com a chave reabriria o registro salvo.
     *
     * @internal Usado por MadComponentHandler::process()
     */
    public function _reopened(): static
    {
        $kept = array_intersect_key(
            $this->_getState(),
            array_flip(['_forwardParams', '_rowAttach', '_viewOnly', '_comboOrigin']),
        );

        $fresh = new static();
        $fresh->boot();
        $fresh->_setState($kept);
        $fresh->_fromState     = false;
        $fresh->_addressParams = $fresh->_forwardParams;
        $fresh->_id = $this->_id;
        \Mad\Form\MadFormRegistry::actingComponent($fresh);
        $fresh->_resolveAndCall('mount', static::_withoutServerOnly($fresh->_forwardParams));
        $fresh->_mounted = true;
        $fresh->_forceFullRender = true;

        return $fresh;
    }

    /**
     * Chamado antes de serializar o estado para o mad_state (dehydrate).
     * Use para limpar props pesadas que não precisam ser persistidas.
     */
    public function dehydrate(): void {}

    /**
     * Chamado quando uma exceção ocorre durante a execução de uma action.
     * Chame $stopPropagation() para tratar o erro sem relançar a exceção.
     *
     * @param \Throwable $e               Exceção lançada
     * @param callable   $stopPropagation Chame para impedir que a exceção suba
     */
    public function exception(\Throwable $e, callable $stopPropagation): void {}

    /**
     * Retorna o nome da view Blade a renderizar, opcionalmente com dados extras.
     *
     * Formas de uso:
     *   return 'components.contador';                              // só o nome
     *   return ['components.dashboard', ['chart' => $chartHtml]];  // nome + dados
     *
     * Dados retornados aqui NÃO são serializados no state — são recalculados
     * a cada render, ideal para HTML gerado, objetos pesados, etc.
     *
     * @return string|array{0: string, 1: array<string, mixed>}
     */
    abstract protected function view(): string|array;

    // ── Ciclo de vida — orquestração ──────────────────────────────────────────

    /**
     * Renderiza e exibe o componente respeitando o $wrapper definido na classe.
     *
     * @param array $params Parâmetros passados para mount()
     */
    public function show(array $params = []): void
    {
        \Mad\Security\OwnerScreen::guard(static::class, array_merge($_REQUEST, $params));

        try {
            if (static::_requestIsRowAttach()) {
                $this->_rowAttach = true;
            }

            $cleanParams = $this->_openWith($params);

            $method = $cleanParams['method'] ?? null;
            if (is_string($method) && $method !== '' && $method !== 'show' && is_callable([$this, $method])
                && MadComponentHandler::isUrlAction(static::class, $method)) {
                // "Salvar" pela URL da ação (`Mad.exec('Tela@onSave')`): a
                // mesma decisão do canal reativo — com a tela montada, salvar
                // sem registro aberto é incluir, com registro é editar. A
                // porta de entrada só vê o nome do método e deixava passar.
                if (in_array($method, \Mad\Security\ActionVocab::CONTEXTUAL, true)) {
                    $negada = \Mad\Security\PermissionGate::deniedActionKey($this, $method);
                    if ($negada !== null) {
                        $this->_deniedAction = $negada;
                        $this->_responseOnly = true;

                        return;
                    }
                }
                try {
                    $result = $this->_resolveAndCall($method, $cleanParams);
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                    // O método de entrada não achou o registro (`/…/onEdit?id=N`
                    // do botão Editar da listagem): ele não existe, um escopo o
                    // esconde de quem abriu ou a trava do onEdit o recusou. É o
                    // "Registro não encontrado" do `mount()` gerado, não uma
                    // falha da tela — sem cartão de erro, sem log, igual com o
                    // debug ligado ou desligado. Só aqui: o mesmo erro no
                    // render() continua sendo defeito da tela.
                    $this->_echoRecordNotFound();

                    return;
                }
                if ($result instanceof MadResponse) {
                    // Ação aberta pela URL (`/app/<tela>/onAlgo?id=N`): a
                    // resposta dela É o que vai ao navegador — o aviso de "sem
                    // permissão", o diálogo, o toast, o redirect. Desenhar a
                    // tela por baixo mostrava o formulário vazio ("Novo …")
                    // que ninguém pediu, e a resposta era descartada (fw#386).
                    // Quem abre pelo Mad.go/Mad.load aplica os ops e mantém a
                    // tela que está aberta (cabeçalho X-Mad-Ops-Only).
                    $this->_responseOnly = true;
                    $result->emit();

                    return;
                }
                if ($result !== false) {
                    // Depois do método (create-action pode ser onNovo, não show):
                    // prefill não pode ser atropelado pelo que o método montou.
                    $this->_applyComboOriginPrefill($cleanParams);
                    $this->_applyUnitProfilePrefill($cleanParams);
                    $this->_offerForwardParams();
                    if ($this->_viewOnly) {
                        $this->viewOnly();
                    }
                    $this->_echoRendered();
                }
                return;
            }

            $this->_prepareScreen($cleanParams);
            $this->_echoRendered();

        } catch (\Throwable $e) {
            $this->_renderFailure = $e;
            $this->_renderError($e);
        }
    }

    /**
     * A montagem da abertura: separa os parâmetros, roda o boot() e o mount().
     *
     * @return array<int|string, mixed> os parâmetros como o mount() os recebeu
     */
    private function _openWith(array $params): array
    {
        $this->_addressParams = $this->_addressPart($params);

        // Merge $_REQUEST para garantir que mount() tenha acesso aos dados
        // do request independente do caminho de entrada (Mad.go, Mad.get, direto)
        $params = array_merge($_REQUEST, $params);

        // Extrai _forward_param_* do request e propaga via MadAction
        // sem o que só o servidor define nesta tela.
        [$forwardParams, $cleanParams] = array_map(static::_withoutServerOnly(...), \Mad\Http\RequestParams::split($params));
        if (!empty($forwardParams)) {
            MadAction::setForwardParams($forwardParams);
            $this->_forwardParams = $forwardParams;
            // Merge forward params (sem prefixo) para o mount() ter acesso
            $cleanParams = array_merge($forwardParams, $cleanParams);
        }

        // Origem "Sem resultados → Cadastrar novo": só este caminho precisa
        // capturar. Os outros call sites de mount() (MadResponse::teleport,
        // MadBlade::component, MadSitePage) embutem o componente sem chrome
        // de overlay e sem a query string do Mad.go — não há combo para onde
        // voltar.
        $this->_captureComboOrigin($cleanParams);

        // O que o mount() ou o método de abertura oferecer ao navegador
        // fora do render (um MadConfirm com campos) é declarado no
        // formulário desta tela.
        \Mad\Form\MadFormRegistry::actingComponent($this);

        // Ação "Visualizar" da listagem (fórum #351): o registro abre só
        // para leitura. Ligado antes do mount, o onEdit da tela já o vê.
        if (!empty($cleanParams[\Mad\Form\ViewOnly::PARAM])) {
            $this->_viewOnly = true;
        }

        if (!$this->_mounted) {
            $this->boot();
            $this->_resolveAndCall('mount', $cleanParams);
            $this->_mounted = true;
            // "Duplicar selecionados" com open-form (fórum #303): a cópia
            // chega pronta e a tela abre como cadastro novo, preenchido.
            if (is_string($cleanParams[\Mad\Form\MadFormCopy::PARAM] ?? null)) {
                $this->_applyFormCopy($cleanParams[\Mad\Form\MadFormCopy::PARAM]);
            }
        }

        return $cleanParams;
    }

    /** O pedido com que a rota abriu a tela; null = quem chamou o show() foi o código. */
    private ?array $_routeParams = null;

    /**
     * A rota avisa que vai abrir a tela com este pedido.
     *
     * @internal chamado por MadAppController antes do show()
     */
    public function _openedByRoute(array $request): void
    {
        $this->_routeParams = $request;
    }

    /**
     * Do que o mount() recebe, o que veio do endereço. Na tela aberta pela rota
     * a conta é por parâmetro: igual ao pedido é do endereço, e só o que um
     * show() da tela mudou ou somou é do código. Fora da rota, `$given` é do
     * código, a não ser que traga o pedido inteiro (`show($_REQUEST)`): aí só o
     * que foi somado é.
     *
     * @param  array<int|string, mixed> $given parâmetros do show()
     * @return array<int|string, mixed>
     */
    private function _addressPart(array $given): array
    {
        $equal = static fn (array $request): array => array_filter(
            $given,
            static fn (mixed $v, int|string $k): bool => array_key_exists($k, $request) && $request[$k] === $v,
            ARRAY_FILTER_USE_BOTH
        );
        if ($this->_routeParams !== null) {
            $code = array_diff_key($given, $equal($this->_routeParams));
        } else {
            $same = $equal($_REQUEST);
            $code = count($same) === count($_REQUEST) ? array_diff_key($given, $same) : $given;
        }

        [$forward, $own]         = \Mad\Http\RequestParams::split(array_diff_key($_REQUEST, $code));
        [$codeForward, $codeOwn] = \Mad\Http\RequestParams::split($code);

        // A mesma ordem do _openWith(): o próprio vence o repassado.
        return array_diff_key($own, $codeOwn) + array_diff_key($forward, $codeForward, $codeOwn);
    }

    /** O parâmetro da abertura foi passado pelo código, e não pelo endereço? */
    protected function _isCodeParam(string $name): bool
    {
        return $this->_addressParams === null || !array_key_exists($name, $this->_addressParams);
    }

    /** A tela está sendo aberta agora? Numa ação ela volta do estado. */
    protected function _isOpening(): bool
    {
        return !$this->_fromState;
    }

    /** O que a abertura sem método de entrada aplica entre o mount() e o desenho. */
    private function _prepareScreen(array $cleanParams): void
    {
        $this->_applyComboOriginPrefill($cleanParams);
        $this->_applyUnitProfilePrefill($cleanParams);
        $this->_offerForwardParams();
        if ($this->_viewOnly) {
            $this->viewOnly();
        }
    }

    /**
     * A mesma abertura do show() numa linha expansível, para um HTML que NÃO vai
     * ao navegador: a listagem de fora conta quantos registros esta tela
     * mostraria (fórum #659).
     *
     * Não passa pelo _wrapRenderedHtml(), que é onde o desenho vira o que o
     * formulário entregou: quem chama declara o descarte com _renderDiscarded([]).
     *
     * @internal {@see \Mad\Grid\RowCountProbe}
     */
    public function _openDiscarded(array $params): void
    {
        $this->_rowAttach = true;
        $this->_prepareScreen($this->_openWith($params));
        $this->render();
    }

    /**
     * A exceção que fez o show() mostrar o cartão de erro no lugar da tela, ou
     * null quando ela montou.
     *
     * O cartão sai com status 200 (o usuário vê o erro dentro do app). Quem
     * precisa saber por fora que a tela quebrou — o `MadAppController`, para o
     * sinal do teste de tela ({@see \Mad\Ui\MadRenderSignal}) — pergunta aqui.
     *
     * @internal
     */
    public function renderFailure(): ?\Throwable
    {
        return $this->_renderFailure;
    }

    /**
     * true quando o show() entregou só a MadResponse do método de entrada, sem
     * desenhar a tela. O `MadAppController` marca a resposta com
     * `X-Mad-Ops-Only: 1` para o navegador não trocar a tela aberta.
     *
     * @internal
     */
    public function respondedWithoutScreen(): bool
    {
        return $this->_responseOnly;
    }

    /**
     * A chave da ação que o show() recusou pela permissão do perfil ("insert",
     * "edit"), ou null. Ver {@see show()}.
     *
     * @internal
     */
    public function deniedAction(): ?string
    {
        return $this->_deniedAction;
    }

    /**
     * Abertura cujo método de entrada não achou o registro.
     *
     * Nada do que o método chegou a carregar vai ao navegador: nem o formulário
     * nem o estado da tela (a chave que um onEdit escrito à mão guardasse antes
     * de recusar seria o alvo do próximo Salvar). Em cortina lateral/janela a
     * resposta continua sendo a camada — o `Mad.go` troca a tela de trás por
     * qualquer fragmento que não seja camada —, com o aviso dentro.
     */
    private function _echoRecordNotFound(): void
    {
        $inLayer = in_array(static::$wrapper, [self::DRAWER, self::MODAL], true)
            && !$this->_rowAttach && !static::_requestIsRowAttach();

        $html = MadErrorPage::notFound($inLayer);
        if ($inLayer) {
            $this->_id = $this->_id ?: ('mc_' . bin2hex(random_bytes(6)));
            $html = MadComponentWrapper::wrap($this, $html);
        }

        echo $html;
    }

    /**
     * Saída da abertura da tela.
     *
     * O foco pedido com `$this->form->focus()` no mount()/onEdit() não tem
     * resposta de ação que o carregue. Sai como um `MadResponse::emit()`,
     * ANTES do HTML: é ali que o Mad.emitOps acha o componente, cortina e
     * janela incluídas. O render vem primeiro porque o view() também pode
     * pedir foco.
     */
    private function _echoRendered(): void
    {
        $html = $this->_renderWrapped();
        // A oferta dos parâmetros repassados vale só para este desenho.
        $this->_primaryForm()?->offerValues([]);

        foreach (get_object_vars($this) as $prop) {
            if ($prop instanceof MadForm && ($field = $prop->pullPendingFocus()) !== null) {
                (new MadResponse())->focus($field)->emit();
            }
        }

        echo $html;
    }

    // ── Origem "Sem resultados → Cadastrar novo" ──────────────────────────────

    /**
     * Combo que abriu esta tela, ou null quando ela foi aberta normalmente.
     *
     *   if (($o = $this->comboOrigin()) && $o->field() === 'pais_id') { … }
     */
    public function comboOrigin(): ?MadComboOrigin
    {
        return $this->_comboOrigin === [] ? null : MadComboOrigin::fromArray($this->_comboOrigin);
    }

    /**
     * Esta tela foi aberta por um combo E tem como devolver a option?
     *
     * INTERNAL responde false de propósito: um formulário de página inteira
     * SUBSTITUI a tela de origem (Mad.go → _injectFull), então o <select> que
     * receberia a option já não está mais no DOM.
     */
    public function openedFromCombo(): bool
    {
        return $this->comboOrigin() !== null && static::$wrapper !== self::INTERNAL;
    }

    /**
     * Resposta que devolve o registro recém-salvo ao combo de origem: insere a
     * option, seleciona, avisa e fecha o overlay. Retorna **null** quando a tela
     * não veio de um combo — é essa a forma de usar:
     *
     *   if (($r = $this->returnToCombo($this->recordId)) !== null) {
     *       return $r;                      // veio de combo: volta pra lá
     *   }
     *   return (new MadResponse())->…;      // fluxo normal da tela
     *
     * @param int|string|null $id    Chave do registro salvo.
     * @param string          $label Rótulo da option. Vazio = resolvido sozinho.
     * @param string          $toast Mensagem de sucesso. '' = sem mensagem.
     *                               null = "Registro cadastrado e selecionado."
     *                               (pelo "+") ou "Registro atualizado." (pelo lápis).
     */
    public function returnToCombo(
        int|string|null $id,
        string $label = '',
        ?string $toast = null,
    ): ?MadResponse {
        $origin = $this->comboOrigin();
        if ($origin === null || ! $this->openedFromCombo() || $id === null || $id === '') {
            return null;
        }
        // Aviso padrão: o do lápis (edição) não é o do "+" (fórum #519).
        $toast ??= mad_t($origin->edit() ? 'mad.ui.record_updated' : 'mad.ui.registered_selected');

        $text = $label !== '' ? $label : $this->_resolveComboOriginLabel($origin, $id);

        // Lápis (edit): a option já existe no combo — troca o rótulo dela.
        // "+" (cadastro novo): acrescenta e seleciona.
        $response = $origin->edit()
            ? (new MadResponse())->updateComboOption($origin->field(), (string) $id, $text, true, $origin->component())
            : (new MadResponse())->addComboOption($origin->field(), (string) $id, $text, true, $origin->component());

        if ($toast !== '') {
            $response->toast($toast, 'success');
        }

        return static::$wrapper === self::MODAL
            ? $response->closeModal()
            : $response->closeDrawer();
    }

    /**
     * Decripta o token assinado da origem. Sem token (ou token adulterado/de
     * outra instalação) simplesmente não há origem — nunca lança.
     *
     * @param array<string, mixed> $params
     */
    /**
     * Preenche o formulário da tela com a cópia guardada pela listagem
     * ({@see \Mad\Form\MadFormCopy}): o registro novo, sem chave, com os
     * campos que zeram vazios e o marcado com " (cópia)". Nada é gravado
     * aqui — quem grava é o Salvar, como num cadastro novo.
     *
     * Não aplica (e avisa) quando a cópia venceu, quando a tela não tem
     * formulário (`$form`) ou quando o `mount()` já abriu um registro
     * (`$recordId`): o Salvar gravaria por cima dele.
     */
    /**
     * "Duplicar" do formulário (`<mad-btn duplicate>`, fórum #614): copia o
     * registro aberto e abre a CÓPIA neste mesmo formulário, preenchida — nada
     * grava até o Salvar, e Cancelar descarta. A cópia é a da ação em lote
     * (MadBulkCopy: sem a chave, `reset`, `mark` com " (cópia)", com `with`
     * só no lote). Permissão: Incluir (ActionVocab: onMadFormDuplicate → insert).
     *
     * O token vem do render, cifrado com o model e as colunas do botão
     * ({@see \Mad\Form\MadFormDuplicate}): o navegador não escolhe o Model.
     */
    public function onMadFormDuplicate(string $token = ''): mixed
    {
        $key = \Mad\Security\PermissionGate::deniedActionKey($this, 'onMadFormDuplicate');
        if ($key !== null) {
            return (new \Mad\Http\MadResponse())->alert(__('grid.bulk_unavailable'), 'warning');
        }
        $cfg = \Mad\Form\MadFormDuplicate::read($token);
        if ($cfg === null) {
            return (new \Mad\Http\MadResponse())->alert(__('grid.bulk_unavailable'), 'warning');
        }
        // O token é desta tela: emitido pelo botão que renderizou ESTE formulário.
        // Um token de outra tela (reenviado pelo canal reativo) não copia nada.
        if ($cfg['screen'] === '' || $cfg['screen'] !== static::class) {
            return (new \Mad\Http\MadResponse())->alert(__('grid.bulk_unavailable'), 'warning');
        }
        // O registro é o do estado do formulário (_recordId, assinado, hidratado no
        // clique). O getSourceRecord só existe na requisição que chamou fill(); no
        // clique ele volta null, por isso ele só serve para conferir o model quando
        // estiver presente. O find passa pelos escopos globais (tenant).
        $id = $this->_recordId();
        if ($id === null || $id === '') {
            return (new \Mad\Http\MadResponse())->alert(mad_t('mad.grid.copy_form_unsaved'), 'warning');
        }
        $source = $this->_primaryForm()?->getSourceRecord();
        if ($source !== null && !$source instanceof $cfg['model']) {
            return (new \Mad\Http\MadResponse())->alert(__('grid.bulk_unavailable'), 'warning');
        }
        $record = ($cfg['model'])::query()->find($id);
        if ($record === null) {
            return (new \Mad\Http\MadResponse())->alert(mad_t('mad.grid.copy_form_gone'), 'warning');
        }
        $plan = \Mad\Grid\MadBulkCopy::planDuplicate(
            ['preset' => 'duplicate', 'mark' => $cfg['mark'], 'reset' => $cfg['reset'], 'with' => $cfg['with']],
            $cfg['model'],
            static::class,
        );
        if (is_string($plan)) {
            return (new \Mad\Http\MadResponse())->alert($plan, 'warning');
        }
        $copy  = \Mad\Grid\MadBulkCopy::copyOf($record, $plan, __('grid.bulk_copy_suffix'));
        $code  = \Mad\Form\MadFormCopy::stash(static::class, $copy);

        return \Mad\Http\MadResponse::open(static::class, [\Mad\Form\MadFormCopy::PARAM => $code], 'show');
    }

    private function _applyFormCopy(string $token): void
    {
        $copy = \Mad\Form\MadFormCopy::pull($token, static::class);
        $form = isset($this->form) && $this->form instanceof MadForm ? $this->form : null;
        if ($copy === null || $form === null) {
            (new MadResponse())->alert(mad_t('mad.grid.copy_form_expired'), 'warning')->emit();

            return;
        }
        if (isset($this->recordId) && $this->recordId !== '') {
            (new MadResponse())->alert(mad_t('mad.grid.copy_form_busy'), 'warning')->emit();

            return;
        }
        $form->fill($copy);
    }

    private function _captureComboOrigin(array $params): void
    {
        if (empty($params['_mad_origin'])) {
            return;
        }

        $payload = MadStateCrypt::decrypt((string) $params['_mad_origin']);
        if (! is_array($payload)) {
            return;
        }

        // `term` e `component` viajam FORA do token: mudam a cada abertura e não
        // são sensíveis (o term é o que o usuário digitou; o mad-id é público no
        // DOM). O que precisa de assinatura é model/database/field.
        $payload['term']      = (string) ($params['_term'] ?? '');
        $payload['component'] = (string) ($params['_mad_origin_cmp'] ?? '');

        $origin = MadComboOrigin::fromArray($payload);
        if ($origin !== null) {
            $this->_comboOrigin = $origin->toArray();
        }
    }

    /**
     * Pré-preenche o campo de exibição com o termo que o usuário digitou no
     * combo antes de não achar nada ("Testelândia" → `nome`).
     *
     * @param array<string, mixed> $params
     */
    private function _applyComboOriginPrefill(array $params): void
    {
        $origin = $this->comboOrigin();
        if ($origin === null || ! empty($params['id'])) {
            return; // edição não é sobrescrita pelo termo de busca
        }

        // `nome` ou `{nome}` (a forma que o Studio grava). Máscara composta
        // (`{nome} — {sigla}`) e caminho de relação não são nome de campo.
        $column = $origin->column();
        $term   = $origin->term();
        if ($term === '' || $column === null) {
            return;
        }

        $form = $this->_findMadForm();
        if ($form === null) {
            return;
        }

        if ((string) $form->get($column, '') === '') {
            $form->set($column, $term);
        }
    }

    /**
     * "Dados da unidade" ({@see \Mad\Database\UnitProfile}): o cadastro novo que
     * a ação Dados da tela Unidades abre (`?mad_unit_profile=<id>`) nasce ligado
     * à unidade — a coluna configurada recebe o id, com ou sem campo na tela (o
     * valor vai no estado, como o de um `set()` do código).
     *
     * Só no formulário configurado, sem registro aberto, com unidade alcançável
     * por quem abriu e que ainda não tem o registro dela. Campo já preenchido
     * pelo mount()/método fica como está.
     *
     * @param array<string, mixed> $params
     */
    private function _applyUnitProfilePrefill(array $params): void
    {
        if (!isset($params[\Mad\Database\UnitProfile::PARAM]) || !empty($params['id']) || $this->_recordId() !== null) {
            return;
        }

        $unitId = \Mad\Database\UnitProfile::prefillFor(static::class, $params[\Mad\Database\UnitProfile::PARAM]);
        $column = \Mad\Database\UnitProfile::column();
        $form   = $unitId === null || $column === null ? null : $this->_findMadForm();
        if ($form === null) {
            return;
        }

        if ((string) $form->get($column, '') === '') {
            $form->set($column, $unitId);
        }
    }

    /**
     * O "Novo" de uma listagem aberta dentro da linha (`<mad-row-expand
     * forward-params>`) ou de um `<mad-transporter forwardParams>` chega com os
     * `_forward_param_*` do registro pai (`cliente_id=2`). No cadastro novo, o
     * campo do formulário com esse nome nasce preenchido — o combo mostra o
     * rótulo, como numa edição.
     *
     * Só os parâmetros repassados (não qualquer query string), só o campo que a
     * tela desenha e só se estiver vazio: o que o mount()/método de entrada pôs
     * vence (MadForm::offerValues). Edição nunca. A chave `id` nunca: no
     * cadastro novo ela seria a do registro pai. Listagem também não: o
     * formulário dela é o de filtros, que a própria listagem aplica.
     */
    private function _offerForwardParams(): void
    {
        // Os `:create-params` do "+" do combo (assinados na origem) entram na
        // mesma oferta: cadastro novo, só campo vazio, só campo da tela.
        $offer = $this->_forwardParams + ($this->comboOrigin()?->params() ?? []);
        if ($offer === [] || $this->_recordId() !== null || $this instanceof \Mad\Grid\MadDataGrid) {
            return;
        }
        unset($offer['id']);
        $this->_primaryForm()?->offerValues($offer);
    }

    /**
     * MadForm da tela. Descoberto por varredura porque `public MadForm $form;` é
     * CONVENÇÃO do gerador, não contrato: wizard, telas importadas e componentes
     * escritos à mão usam outros nomes — e a prop tipada fica *uninitialized*
     * até o mount() rodar, onde um acesso direto seria Error fatal.
     */
    private function _findMadForm(): ?MadForm
    {
        foreach (get_object_vars($this) as $value) {
            if ($value instanceof MadForm) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Rótulo da nova option, na ordem: valor do form (quando o display é uma
     * coluna) → mesmo caminho que montou as options do combo (cobre máscara e
     * display computado) → heurística de nome → a própria chave.
     *
     * Nunca propaga exceção: resolver rótulo não pode transformar um save
     * bem-sucedido em erro na tela.
     */
    private function _resolveComboOriginLabel(MadComboOrigin $origin, int|string $id): string
    {
        $display = $origin->display();
        $column  = $origin->column();
        $form    = $this->_findMadForm();

        if ($column !== null && $form !== null) {
            $value = (string) $form->get($column, '');
            if ($value !== '') {
                return $value;
            }
        }

        if ($display !== '' && $origin->model() !== '') {
            try {
                $class  = ModelOptionsLoader::resolveModelClass($origin->model());
                $record = $class::query()->where($origin->key(), $id)->first();
                if ($record !== null) {
                    $label = $origin->isMask()
                        ? ModelOptionsLoader::mask($record, $display)
                        : (string) ($record->{$display} ?? '');
                    if ($label !== '') {
                        return $label;
                    }
                }
            } catch (\Throwable) {
                // segue para a heurística
            }
        }

        if ($form !== null) {
            foreach (['nome', 'name', 'descricao', 'description', 'titulo', 'title', 'razao_social'] as $guess) {
                $value = (string) $form->get($guess, '');
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return (string) $id;
    }

    /**
     * Renderiza o erro de forma rica (Ignition se disponível, senão MadErrorRenderer).
     * Captura internamente para evitar que o renderizador de exceções legado intercepte.
     *
     * @internal
     */
    protected function _renderError(\Throwable $e): void
    {
        // Conta do Teste Online sem espaço e a tela grava ao abrir (um registro
        // de acesso, por exemplo): a página diz o motivo, com o debug ligado ou
        // não — a tela rica mostraria um erro de SQL que não é defeito do código.
        if (MadDbErrorMessage::isStorageFull($e)) {
            MadErrorPage::report($e, MadErrorPage::errorId($e), ['component' => static::class]);
            echo MadErrorPage::storageFull();

            return;
        }

        // PRODUÇÃO (app.debug desligado): o usuário final recebe a tela mínima
        // traduzida com um código de erro, e o detalhe vai para o log.
        //
        // Sem esta guarda, TODA exceção não tratada de QUALQUER control MAD
        // imprimia caminho de arquivo, TRECHO DO CÓDIGO FONTE e stack trace na
        // cara de quem usa o app publicado — bastava um favorito velho de uma
        // tela que exige parâmetro (pego no navegador em 18/09/2026, com
        // `APP_DEBUG=false`).
        //
        // Com debug LIGADO nada muda: a tela rica (Ignition/MadErrorRenderer)
        // continua idêntica, que é o que o desenvolvedor precisa.
        if (! MadErrorPage::debugEnabled()) {
            $errorId = MadErrorPage::errorId($e);
            MadErrorPage::report($e, $errorId, ['component' => static::class]);
            echo MadErrorPage::internal($errorId);

            return;
        }

        if (class_exists(\Spatie\Ignition\Ignition::class)) {
            try {
                $ignition = \Spatie\Ignition\Ignition::make()
                    ->applicationPath(defined('PATH') ? PATH : dirname(__DIR__, 3))
                    ->setTheme('dark');

                ob_start();
                $ignition->renderException($e);
                $ignitionHtml = ob_get_clean();

                if ($ignitionHtml) {
                    $class = htmlspecialchars(static::class, ENT_QUOTES);

                    // Remove branding Flare/Laravel/Ignition
                    $ignitionHtml = preg_replace('/<a[^>]*flare\b[^>]*>.*?<\/a>/si', '', $ignitionHtml);
                    $ignitionHtml = preg_replace('/<a[^>]*laravel[^>]*>.*?<\/a>/si', '', $ignitionHtml);
                    $ignitionHtml = preg_replace('/<a[^>]*ignition[^>]*>.*?<\/a>/si', '', $ignitionHtml);
                    $ignitionHtml = preg_replace('/<a[^>]*spatie[^>]*>.*?<\/a>/si', '', $ignitionHtml);
                    $ignitionHtml = preg_replace('/<section[^>]*>\s*<a\s+id=["\']footer["\'][^>]*>.*?<\/section>/si', '', $ignitionHtml);

                    // CSS: esconder branding restante + impedir links de navegar o parent
                    $extraCSS = '<style>'
                        . '#footer,footer,[class*="flare"],[class*="Flare"],[data-flare],'
                        . '[class*="sponsor"],[class*="Sponsor"],'
                        . 'a[href*="flareapp"],a[href*="laravel.com"],a[href*="spatie.be"],'
                        . 'a[href*="github.com/spatie"]'
                        . '{display:none!important;}'
                        . '</style>';
                    $ignitionHtml = str_replace('</head>', $extraCSS . '</head>', $ignitionHtml);
                    $encoded = htmlspecialchars($ignitionHtml, ENT_QUOTES);

                    $mdEncoded = htmlspecialchars(
                        MadErrorRenderer::toMarkdown($e, static::class),
                        ENT_QUOTES
                    );

                    echo <<<HTML
                    <div data-mad-error-page="overlay" onclick="if(event.target===this)this.remove()" style="position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;">
                        <div style="width:95%;height:95%;background:#1e1e2e;border-radius:12px;overflow:hidden;box-shadow:0 8px 40px rgba(0,0,0,.5);display:flex;flex-direction:column;">
                            <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 16px;background:#313244;color:#cdd6f4;font-family:-apple-system,sans-serif;font-size:13px;">
                                <span>Erro em <strong>{$class}</strong></span>
                                <div style="display:flex;gap:8px;align-items:center;">
                                    <button data-md="{$mdEncoded}" onclick="
                                        var ta=document.createElement('textarea');
                                        ta.value=this.getAttribute('data-md');
                                        ta.style.cssText='position:fixed;left:-9999px';
                                        document.body.appendChild(ta);
                                        ta.select();
                                        document.execCommand('copy');
                                        ta.remove();
                                        this.textContent='Copiado!';
                                        var b=this;setTimeout(function(){b.textContent='Copiar MD';},2000);
                                    " style="background:#45475a;border:none;color:#a6e3a1;font-size:12px;cursor:pointer;padding:4px 10px;border-radius:4px;">Copiar MD</button>
                                    <button onclick="this.closest('[onclick]').remove()" style="background:none;border:none;color:#f38ba8;font-size:20px;cursor:pointer;padding:0 4px;">&times;</button>
                                </div>
                            </div>
                            <iframe srcdoc="{$encoded}" sandbox="allow-scripts allow-same-origin" style="flex:1;border:none;width:100%;"></iframe>
                        </div>
                    </div>
                    HTML;
                    return;
                }
            } catch (\Throwable $_) {
                // Fallback silencioso se Ignition falhar
            }
        }
        echo MadErrorRenderer::render($e, static::class);
    }

    /**
     * Renderiza o componente como HTML puro (sem wrapper de modal/drawer).
     * Dispara rendering() antes e rendered() depois.
     */
    public function render(): string
    {
        $this->rendering();

        // Resolve a view: string pura ou [string, array]
        $viewResult = $this->view();
        $viewName   = is_array($viewResult) ? $viewResult[0] : $viewResult;
        $viewData   = is_array($viewResult) ? $viewResult[1] : [];

        // Props serializadas (MadForm→toArray) para state
        $props = $this->_publicProps();

        // View recebe o objeto real (não serializado): MadForm para $form->get()
        // funcionar e Model para {{ $registro->titulo }} / relações continuarem
        // valendo (o envelope de state é detalhe de transporte, não da view).
        foreach ($this->_getPublicPropNames() as $name) {
            if (!$this->_isInitialized($name)) continue;
            if ($this->$name instanceof MadForm || $this->$name instanceof Model) {
                $props[$name] = $this->$name;
            }
        }

        // Props para contexto: MadForm→fields (permite flattening correto de campos)
        $propsForCtx = $this->_publicPropsForContext();
        $context     = MadRenderContext::push($propsForCtx, $this);
        $mad         = MadRenderContext::madHelper($context);

        // O contexto sai da pilha mesmo quando a view lança: num worker de longa
        // duração a tela que falhou ficaria no topo, e a próxima requisição
        // declararia nela (e não na tela da vez) os campos que a ação oferece.
        try {
            $html = MadBlade::render(
                $viewName,
                array_merge($props, $viewData, $context, ['_component' => $this, '__component' => $this, 'that' => $this, 'mad' => $mad])
            );
        } finally {
            MadRenderContext::pop();
        }

        $this->rendered($html);

        return $html;
    }

    /**
     * Popula propriedades públicas a partir de um array (ex: model->toArray()).
     * Preserva o tipo declarado na propriedade.
     *
     * Suporta chaves com ponto para MadForm: "form.campo" → $this->form->fields['campo']
     */
    public function fill(array $data): void
    {
        foreach ($data as $key => $value) {
            // Suporte a chave pontilhada: "nomeForm.campo" → MadForm->fields['campo']
            if (str_contains($key, '.')) {
                [$formName, $field] = explode('.', $key, 2);
                if ($this->_isPublicProp($formName) && $this->$formName instanceof MadForm) {
                    $this->$formName->fields[$field] = $value;
                    continue;
                }
            }

            if ($this->_isPublicProp($key)) {
                $ref      = new \ReflectionProperty($this, $key);
                $original = $ref->isInitialized($this) ? $this->$key : null;

                // Prop array + valor string: o wire serializa <select multiple>
                // e afins como JSON ('["1","2"]'); '' = seleção vazia. Sem isso
                // o settype abaixo embrulharia a string crua num array de 1 item.
                if (is_array($original) && is_string($value)) {
                    $trim = trim($value);
                    if ($trim === '') {
                        $this->$key = [];
                        continue;
                    }
                    if ($trim[0] === '[') {
                        $decoded = json_decode($trim, true);
                        if (is_array($decoded)) {
                            $this->$key = array_values(array_filter(
                                array_map(fn ($v) => is_scalar($v) ? (string) $v : $v, $decoded),
                                fn ($v) => $v !== '' && $v !== null
                            ));
                            continue;
                        }
                    }
                }

                if ($original !== null && !is_object($value)) {
                    settype($value, gettype($original));
                }

                // Mesma trava do _setState: array vindo de um model->toArray()
                // não pode estourar TypeError numa prop tipada de classe.
                if (!self::_valueFitsProp($ref, $value)) {
                    self::_warnState($key, sprintf(
                        'fill() recebeu %s incompatível com %s — ignorado',
                        get_debug_type($value),
                        (string) $ref->getType(),
                    ));
                    continue;
                }

                $this->$key = $value;
            } else {
                $this->_setInArrayProp($key, $value);
            }
        }
    }

    /**
     * Tenta definir $key dentro de alguma prop pública do tipo array ou MadForm.
     *
     * ⚠️ Prop de lista do FRAMEWORK nunca é destino (`_isProtectedArrayProp`).
     * A busca é "primeira prop array que já tem essa chave", e as do framework
     * carregam config/allowlist: `mad_model[0][field]=is_admin` reescrevia
     * `exportColConfigs[0]` (a allowlist do `onInlineSave` → gravar qualquer
     * coluna) e `mad_model[model]=User` reescrevia o `gridConfig['model']` do
     * MadGrid (listar outra tabela). O bloqueio por NOME do
     * `_isModelAssignable` não pega isso: a chave que chega é `0`/`model`, não
     * o nome da prop.
     */
    private function _setInArrayProp(string $key, mixed $value): void
    {
        $firstForm = null;

        foreach ($this->_getPublicPropNames() as $propName) {
            if ($propName === '_fields') continue;

            $ref = new \ReflectionProperty($this, $propName);
            if (!$ref->isInitialized($this)) continue;

            $propValue = $ref->getValue($this);

            if ($propValue instanceof MadForm) {
                if ($firstForm === null) {
                    $firstForm = $propValue;
                }
                if (array_key_exists($key, $propValue->fields)) {
                    $propValue->fields[$key] = $value;
                    return;
                }
                continue;
            }

            if (is_array($propValue) && array_key_exists($key, $propValue)) {
                if ($this->_isProtectedArrayProp($propName)) {
                    continue;
                }
                $original = $propValue[$key];
                settype($value, gettype($original));
                $propValue[$key] = $value;
                $ref->setValue($this, $propValue);
                return;
            }
        }

        if ($firstForm !== null) {
            $firstForm->fields[$key] = $value;
            return;
        }

        $this->_fields[$key] = $value;
    }

    /**
     * Prop de lista que o `_setInArrayProp` não pode usar como destino:
     *
     *  - declarada por uma classe do framework (namespace `Mad\`) em qualquer
     *    ponto da herança — é estado/config do componente (grid, seek, filtro
     *    avançado), preenchido por estado assinado ou por handler, nunca por
     *    campo digitado. Nenhum template do framework liga `mad:model` a elas;
     *  - com nome estrutural ou sensível (mesmas listas do
     *    `_isModelAssignable`), que cobre a subclasse que redeclara a prop.
     *
     * Array declarado pela TELA (`public array $dados = ['nome' => '']`, o
     * padrão legado de formulário sem MadForm) continua sendo destino.
     */
    private function _isProtectedArrayProp(string $propName): bool
    {
        $lower = strtolower($propName);
        if (in_array($lower, self::_MODEL_STRUCTURAL_BLOCKED, true)
            || in_array($lower, self::_MODEL_BLOCKED_PROPS, true)
            // Estado da tela em lista (`wizardSectionIds`: seção => id do
            // registro): `mad_model[<seção>]=<id>` caía aqui dentro. O estado
            // próprio da tela (`_lockedStateProps`) também, caso seja array.
            || $this->_isLockedState($propName)) {
            return true;
        }

        for ($class = static::class; $class !== false; $class = get_parent_class($class)) {
            // Classe anônima herda o nome do pai (`Mad\…\MadComponent@anonymous`):
            // não é do framework, é a tela.
            if (str_contains($class, '@anonymous')) {
                continue;
            }
            if (str_starts_with($class, 'Mad\\') && property_exists($class, $propName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Injeta dados de field-lists diretamente no primeiro MadForm do componente.
     * Chamado pelo MadComponentHandler ao receber mad_field_lists do AJAX.
     */
    public function _setFieldListData(array $flData): void
    {
        foreach ($this->_getPublicPropNames() as $name) {
            if (!$this->_isInitialized($name)) continue;
            if ($this->$name instanceof MadForm) {
                // O formulário confere o que chega: só listas que a tela tem,
                // e de cada linha só as colunas que a lista tem (antes ia tudo
                // para `$fields`, até um escalar com o nome de um campo).
                foreach ($flData as $flName => $rows) {
                    $this->$name->takeRowsFromBrowser((string) $flName, $rows);
                }
                $this->_warnRefusedByForms();
                return;
            }
        }
    }

    /** @return list<MadForm> formulários públicos (já inicializados) desta tela */
    private function _forms(): array
    {
        $forms = [];
        foreach ($this->_getPublicPropNames() as $name) {
            if ($this->_isInitialized($name) && $this->$name instanceof MadForm) {
                $forms[] = $this->$name;
            }
        }

        return $forms;
    }

    /**
     * O servidor desenhou `$html` para esta tela: o formulário anota o campo
     * escrito à mão que está ligado a ele (`mad:model`, `mad:click="$set()"`) —
     * é o que ele passa a aceitar do navegador, além das tags `<mad-*>`.
     *
     * Numa tela EMBUTIDA em outra, o formulário da tela de fora fica sabendo
     * que este trecho não é dele.
     *
     * @internal chamado por _wrapRenderedHtml() e, depois do render de uma ação, pelo MadComponentHandler
     */
    public function _declareFromHtml(string $html): void
    {
        foreach ($this->_forms() as $form) {
            $form->declareFromHtml($html);
        }
        $this->_htmlDeclared = true;

        $outer = MadRenderContext::getComponent();
        if ($outer instanceof self && $outer !== $this) {
            foreach ($outer->_forms() as $form) {
                $form->skipInScan($html);
            }
        }
    }

    /**
     * A mensagem de erro que a própria ação pintou num campo (`fieldError()`)
     * sai da tela quando a MESMA ação roda de novo e não a pinta: o campo
     * passou. Outra ação da tela (um filtro, um `mad:change`) não mexe nela.
     *
     * Devolve as ops de limpeza — o MadComponentHandler as põe ANTES das ops
     * da resposta — e passa a lembrar o que `$ops` pinta.
     *
     * @internal chamado pelo MadComponentHandler antes de cifrar o estado da resposta
     *
     * @param list<array<string,mixed>> $ops ops da resposta (as limpezas do `validate()` que passou inclusive)
     * @return list<array<string,mixed>>
     */
    public function _reconcilePaintedErrors(string $action, array $ops): array
    {
        $marks  = MadResponse::fieldErrorMarks($ops);
        $clears = [];

        if ($action !== '') {
            foreach ($this->_paintedErrors as $field => $paintedBy) {
                if ($paintedBy !== $action || array_key_exists($field, $marks)) {
                    continue;
                }
                $clears = [...$clears, ...(new MadResponse())->clearFieldError((string) $field)->getOps()];
                unset($this->_paintedErrors[$field]);
            }
        }

        foreach ($marks as $field => $painted) {
            if ($painted && $action !== '') {
                $this->_paintedErrors[$field] = $action;
            } else {
                unset($this->_paintedErrors[$field]);
            }
        }

        return $clears;
    }

    /** O HTML do render em curso já foi lido por _declareFromHtml()? (o redesenho completo embrulha o mesmo HTML) */
    private bool $_htmlDeclared = false;

    /**
     * O que a resposta de uma ação leva para o navegador além do render: o
     * trecho de HTML de um `->html()` (os campos ligados nele passam a ser da
     * tela) e as linhas de `setRows()` / `df_add` (passam a ser o que o
     * servidor entregou para a lista).
     *
     * @internal chamado pelo MadComponentHandler antes de cifrar o estado da resposta
     *
     * @param list<array<string,mixed>> $ops
     */
    public function _noteResponseOps(array $ops): void
    {
        $forms = $this->_forms();
        if (!$forms) {
            return;
        }

        // Checklists que a resposta troca no navegador: primeiro todos dizem o
        // que a lista nova oferece, depois as marcas que o código da tela leu
        // nesta ação (loadChecklist) viram a base.
        $reloads = array_filter($ops, static fn ($op): bool => is_array($op) && ($op['op'] ?? '') === 'reload_checklist');
        foreach ($reloads ? $forms : [] as $form) {
            foreach ($reloads as $op) {
                $form->checklistReloaded((string) ($op['name'] ?? ''), $op['items'] ?? null, empty($op['keep_marks']) ? ($op['selected'] ?? []) : null);
            }
            $form->marksDelivered();
        }

        foreach ($ops as $op) {
            if (!is_array($op)) {
                continue;
            }
            $kind   = (string) ($op['op'] ?? '');
            $target = is_string($op['target'] ?? null) ? $op['target'] : '';
            foreach ($kind === 'reload_checklist' ? [] : $forms as $form) {
                // Script: só o que abre ou fecha uma janela não mexe nas linhas.
                array_walk_recursive($op, static fn (mixed $value, $key) => is_string($value) && $key !== 'op'
                    && $form->unknownField($kind === 'script' && !preg_match('/^window\.dispatchEvent\([^;]+$/', $value) ? '<script>' : $value));
            }

            if (in_array($kind, ['choice_marks', 'reload_checkbox_group', 'reload_multi_entry', 'reload_sort_list'], true)) {
                foreach ($forms as $form) {
                    $form->choiceDelivered((string) ($op['name'] ?? ''), $kind === 'choice_marks' ? null : (array) ($op['selected'] ?? []));
                }
                continue;
            }

            // As linhas vão para o primeiro formulário — o mesmo que recebe as
            // que voltam (_setFieldListData).
            if ($kind === 'fl_rows' && is_array($op['rows'] ?? null)) {
                $forms[0]->rowsSent($target, $op['rows'], true);
                continue;
            }
            if ($kind === 'df_add' && is_array($op['row'] ?? null)) {
                $forms[0]->rowsSent($target, [$op['row']], false);
                continue;
            }
            if ($kind === 'df_add_many' && is_array($op['rows'] ?? null)) {
                $forms[0]->rowsSent($target, array_values(array_filter($op['rows'], 'is_array')), false);
                continue;
            }

            array_walk_recursive($op, static function (mixed $value) use ($forms): void {
                // Trecho com OUTRA tela dentro (`teleport`): os campos são do
                // formulário dela, que já os declarou ao ser desenhada.
                if (is_string($value) && str_contains($value, 'data-mad-') && ! str_contains($value, 'mad-component="')) {
                    foreach ($forms as $form) {
                        $form->declareFromHtml($value, false);
                    }
                }
            });
        }
    }

    /**
     * O HTML do render desta ação não vai para o navegador: a tela continua
     * mostrando o que mostrava, menos os campos que as ops trocam.
     *
     * @internal chamado pelo MadComponentHandler antes de cifrar o estado da resposta
     *
     * @param list<array<string,mixed>> $ops
     */
    public function _renderDiscarded(array $ops): void
    {
        $sent = [];
        $html = '';
        foreach (array_filter($ops, 'is_array') as $op) {
            $kind = (string) ($op['op'] ?? '');
            $name = $kind === 'fl_rows' ? ($op['target'] ?? null)
                : ($kind === 'choice_marks' || str_starts_with($kind, 'reload_') ? ($op['name'] ?? null) : null);
            if (is_string($name)) {
                $sent[$name] = true;
            }
            // Trecho de HTML da tela (ver _noteResponseOps).
            array_walk_recursive($op, static function (mixed $value) use (&$html): void {
                if (is_string($value) && str_contains($value, 'data-mad-') && ! str_contains($value, 'mad-component="')) {
                    $html .= $value;
                }
            });
        }
        foreach ($this->_forms() as $form) {
            $form->renderDiscarded($sent, $html);
        }
    }

    /**
     * Renderiza o componente envolvido no wrapper que o mad-livewire.js precisa.
     * Chama dehydrate() antes de serializar o estado.
     */
    public function _renderWrapped(): string
    {
        return $this->_wrapRenderedHtml($this->render());
    }

    /**
     * Envolve HTML já renderizado com o wrapper do mad-livewire.js.
     * Chama dehydrate() e criptografa o estado.
     *
     * @internal Usado por _renderWrapped() e MadComponentHandler (reuso de render).
     */
    public function _wrapRenderedHtml(string $html): string
    {
        $html = $this->_applyWhenHides($html);
        $this->dehydrate();

        // Este HTML vai para o navegador (quem embrulha é quem entrega: a
        // abertura da tela, o redesenho completo, a tela embutida). O que os
        // campos desenharam neste render passa a ser o que o formulário
        // entregou — a resposta parcial de uma ação não passa por aqui, e o
        // render dela não muda o que a tela está mostrando.
        if (!$this->_htmlDeclared) {
            $this->_declareFromHtml($html);
        }
        $this->_htmlDeclared = false;

        foreach ($this->_getPublicPropNames() as $name) {
            if ($this->_isInitialized($name) && $this->$name instanceof MadForm) {
                $this->$name->renderDelivered();
            }
        }

        $state = $this->_encryptState();
        $id    = $this->_id ?: ('mc_' . bin2hex(random_bytes(6)));
        $this->_id = $id;

        $class    = $this->_wireClassName();
        $endpoint = $this->_wireEndpoint($class);

        // "Nome do usuário nas mensagens" (fórum #235): os diálogos e avisos
        // que o navegador monta sozinho (descartar alterações, confirmar
        // exclusão, aviso do CEP…) leem o primeiro nome daqui. Só com a opção
        // ligada e alguém logado — senão o HTML é o mesmo de antes. Só o
        // primeiro nome, já limpo pelo toastUserName(), e escapado.
        $who = MadResponse::toastUserName();

        // Aviso ao sair com alteração não salva na tela inteira (fw#632):
        // `protected static bool $confirmLeave = true;` na tela.
        $leave = \Mad\Support\FormConfirmLeave::forScreen($this) ? \Mad\Support\FormConfirmLeave::attrs() : '';

        // "Posição dos avisos" do app (fórum #400): os avisos que o navegador
        // monta sozinho (madToast sem posição) vão para lá. Sem a opção, o
        // HTML é o mesmo de antes.
        $toastAt = \Mad\Ui\MadToastPosition::configured();

        // `{#saved}` nas condições (fórum #568): cadastro novo ou registro salvo.
        $saved = $this->_savedForWhen($html);

        // Row-attach (quick-edit anexado à linha da grid): o client injeta o
        // componente cru dentro da <tr> — o chrome drawer/modal não se aplica.
        // Checa o header além da flag: _renderWrapped pode rodar sem show()
        // (ex.: MadResponse::teleport).
        $isRowAttach = $this->_rowAttach || static::_requestIsRowAttach();

        // Página inteira com largura máxima (fórum #611): `protected static
        // string $maxWidth = '900px';` centraliza a tela na área do sistema.
        // Só a tela que É a página: na linha da listagem e embutida noutra
        // tela quem manda na largura é a de fora. Sem a declaração, o HTML é
        // o mesmo de antes.
        $maxWidth = static::$wrapper === self::INTERNAL && !$isRowAttach && \Mad\Ui\MadTransporter::embedHeader() === null
            ? MadComponentWrapper::pageMaxWidthAttrs($this)
            : '';

        $component = sprintf(
            '<div mad-component="%s" mad-id="%s" mad-state="%s" mad-endpoint="%s"%s%s%s%s%s>%s</div>',
            htmlspecialchars($class,    ENT_QUOTES),
            htmlspecialchars($id,       ENT_QUOTES),
            htmlspecialchars($state,    ENT_QUOTES),
            htmlspecialchars($endpoint, ENT_QUOTES),
            $who !== '' ? ' data-mad-user="' . htmlspecialchars($who, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '',
            $toastAt !== '' ? ' data-mad-toast-position="' . $toastAt . '"' : '',
            $leave,
            $saved === null ? '' : ' data-mad-saved="' . ($saved ? '1' : '0') . '"',
            $maxWidth,
            $html
        );

        // <mad-row-expand> na listagem em modo cartão: sem <tr> onde anexar, a
        // tela abre na cortina lateral — inclusive uma listagem (INTERNAL), que
        // sozinha não tem cortina. Só na abertura (GET); os POSTs do wire
        // redesenham o componente cru dentro dela, como em toda cortina.
        if (empty($_POST['mad_state']) && !$isRowAttach && static::_requestWantsDrawer()) {
            return MadComponentWrapper::wrap(
                $this,
                static::_embedHost($component),
                self::DRAWER,
                static::_requestDrawerTitle() ?: $this->_screenTitle()
            );
        }

        if (!empty($_POST['mad_state']) || static::$wrapper === self::INTERNAL || $isRowAttach) {
            return $component;
        }

        return MadComponentWrapper::wrap($this, $component);
    }

    /**
     * O request pede a tela na cortina lateral (`X-Mad-Wrap: drawer`)? Mandado
     * pelo Mad.rowAttach do `<mad-row-expand>` quando não há linha de tabela.
     */
    protected static function _requestWantsDrawer(): bool
    {
        $raw = (function_exists('request') ? (string) request()->header('X-Mad-Wrap', '') : '')
            ?: (string) ($_SERVER['HTTP_X_MAD_WRAP'] ?? '');

        return strtolower(trim($raw)) === self::DRAWER;
    }

    /** Título da cortina pedida pelo `X-Mad-Wrap-Title` (codificado como URI); '' = o da classe. */
    protected static function _requestDrawerTitle(): string
    {
        $raw = (function_exists('request') ? (string) request()->header('X-Mad-Wrap-Title', '') : '')
            ?: (string) ($_SERVER['HTTP_X_MAD_WRAP_TITLE'] ?? '');

        return mb_substr(trim(rawurldecode($raw)), 0, 120);
    }

    /**
     * Nome da tela na cortina do `<mad-row-expand>` sem `label`: o $title da
     * classe → o do <mad-page-header> (onde a listagem guarda o seu) → o nome
     * legível da classe. Nunca vazio: sem título a cortina não desenha o
     * cabeçalho nem o X de fechar.
     */
    protected function _screenTitle(): string
    {
        $title = trim(static::getTitle());
        if ($title !== '') {
            return $title;
        }

        return $this->_pageHeaderTitle !== '' ? $this->_pageHeaderTitle : static::_humanizedClassTitle();
    }

    /** "PedidoForm" → "Pedido"; "OrdemServicoList" → "Ordem Servico". */
    protected static function _humanizedClassTitle(): string
    {
        $base = class_basename(static::class);
        $stem = (string) preg_replace('/(?<=.)(?:Formulario|Form|Listagem|Lista|List)$/', '', $base);
        $human = trim(\Illuminate\Support\Str::headline($stem));

        return $human !== '' ? $human : $base;
    }

    /**
     * @internal Chamado pelo `<mad-page-header>` enquanto ESTA tela renderiza
     * (MadRenderContext::getComponent()). O primeiro cabeçalho vale: uma tela
     * embutida tem render próprio e anota no próprio componente.
     */
    public function _notePageHeaderTitle(mixed $title): void
    {
        if ($this->_pageHeaderTitle !== '' || !(is_scalar($title) || $title instanceof \Stringable)) {
            return;
        }
        $plain = trim(html_entity_decode(strip_tags((string) $title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->_pageHeaderTitle = (string) preg_replace('/\s+/u', ' ', $plain);
    }

    /**
     * Tela pedida com X-Mad-Embed fora de um <mad-transporter> (a cortina do
     * `<mad-row-expand>`): o componente mora num `.mad-transporter` com o modo,
     * para os POSTs do wire repetirem o header e a tela seguir enxuta nos
     * redesenhos (mad-livewire.js lê o modo do ancestral).
     */
    protected static function _embedHost(string $component): string
    {
        $mode = \Mad\Ui\MadTransporter::embedHeader();
        if ($mode === null) {
            return $component;
        }

        return '<div class="mad-transporter" data-mad-embed-header="' . htmlspecialchars($mode, ENT_QUOTES) . '">'
            . $component . '</div>';
    }

    // ── Gerenciamento de estado ───────────────────────────────────────────────

    /** Retorna todas as propriedades públicas de instância como array. */
    public function _getState(): array
    {
        foreach ($this->_openedForms as $name => $before) {
            if ($this->_isInitialized($name) && $this->$name instanceof MadForm && $this->$name !== $before) {
                $this->$name->keepUploadLists($before);
            }
        }
        $state = $this->_publicProps();
        // Só de render: a view as recebe (render() lê _publicProps()), o estado não.
        foreach ($this->_stateExcludedProps() as $renderOnly) {
            unset($state[$renderOnly]);
        }
        if (!empty($this->_forwardParams)) {
            $state['_forwardParams'] = $this->_forwardParams;
        }
        if ($this->_rowAttach) {
            $state['_rowAttach'] = true;
        }
        if ($this->_viewOnly) {
            $state['_viewOnly'] = true;
        }
        // Origem do combo: o POST do MadWire (o save) não reenvia a query string
        // do GET que abriu o drawer — sem isto, returnToCombo() sempre veria null.
        if ($this->_comboOrigin !== []) {
            $state['_comboOrigin'] = $this->_comboOrigin;
        }
        if ($this->_paintedErrors !== []) {
            $state['_paintedErrors'] = $this->_paintedErrors;
        }
        $dbDates = $this->_dbDatePropNames($state);
        if ($dbDates !== []) {
            $state['_dbDateProps'] = $dbDates;
        }
        return $state;
    }

    /**
     * Restaura propriedades públicas a partir de um array.
     * Reconstitui MadForm a partir de arrays serializados.
     */
    public function _setState(array $state): void
    {
        $this->_fromState = true;

        // Restaura forward params internos (não são props públicas)
        if (isset($state['_forwardParams']) && is_array($state['_forwardParams'])) {
            $this->_forwardParams = static::_withoutServerOnly($state['_forwardParams']);
            unset($state['_forwardParams']);
        }

        // Restaura modo row-attach (interno, sobrevive aos POSTs do wire)
        if (!empty($state['_rowAttach'])) {
            $this->_rowAttach = true;
            unset($state['_rowAttach']);
        }

        // Modo Visualizar (fórum #351): só o estado criptografado o liga.
        if (!empty($state['_viewOnly'])) {
            $this->_viewOnly = true;
        }
        unset($state['_viewOnly']);

        // Restaura a origem do combo (interna, sobrevive aos POSTs do wire)
        if (isset($state['_comboOrigin']) && is_array($state['_comboOrigin'])) {
            $this->_comboOrigin = $state['_comboOrigin'];
            unset($state['_comboOrigin']);
        }

        // Restaura as mensagens de erro que a tela pintou (interno)
        if (isset($state['_paintedErrors']) && is_array($state['_paintedErrors'])) {
            $this->_paintedErrors = array_filter($state['_paintedErrors'], 'is_string');
            unset($state['_paintedErrors']);
        }

        // Restaura as props de data no formato do banco (interno, fw#274)
        if (isset($state['_dbDateProps']) && is_array($state['_dbDateProps'])) {
            $this->_dbDateProps = array_fill_keys(array_filter($state['_dbDateProps'], 'is_string'), true);
            unset($state['_dbDateProps']);
        }

        foreach ($state as $key => $value) {
            if (!$this->_isPublicProp($key)) continue;

            $ref     = new \ReflectionProperty($this, $key);
            $type    = $ref->getType();
            $current = $ref->isInitialized($this) ? $this->$key : null;

            // MadForm: tipo declarado OU instância atual
            $isFormProp = ($type instanceof \ReflectionNamedType && $type->getName() === MadForm::class)
                || $current instanceof MadForm;
            if ($isFormProp && is_array($value)) {
                $this->$key = MadForm::fromArray($value);
                // Estado de uma tela aberta antes de o formulário anotar o que
                // declara: segue aceitando do navegador como antes.
                $this->$key->hydratedFromState();
                $this->_openedForms[$key] = $this->$key;
                continue;
            }

            // Model Eloquent serializado por _publicProps() → reidrata a
            // instância. Sem isso o array cru voltava pra uma prop tipada
            // (`public ?Tickets $registro`) e o PHP matava a request com
            // TypeError — 500 em HTML no meio do ciclo wire.
            if (self::_isModelStateEnvelope($value)) {
                $model = self::_modelFromState($value);
                if ($model === null) {
                    self::_warnState($key, 'envelope de Model inválido no state');
                    continue;
                }
                $value = $model;
            }

            // Cast pelo valor ATUAL (comportamento histórico). Não mexe quando o
            // novo valor já é objeto (Model reidratado) — settype o destruiria.
            if ($current !== null && !is_object($value)) {
                settype($value, gettype($current));
            }

            // Última trava: state antigo/incompatível não pode derrubar a request.
            if (!self::_valueFitsProp($ref, $value)) {
                self::_warnState($key, sprintf(
                    'valor %s incompatível com o tipo declarado %s — ignorado',
                    get_debug_type($value),
                    (string) $type,
                ));
                continue;
            }

            $this->$key = $value;
        }
    }

    // ── Model Eloquent no state (serialização/reidratação) ───────────────────

    /** Chave que marca um Model serializado dentro do state. */
    private const _MODEL_ENVELOPE_KEY = '__mad_model';

    /**
     * Teto de relações reidratadas por Model. Cada relação vira UMA query no
     * load() da volta; um Model com dezenas de relações carregadas explodiria o
     * custo por POST. Além do teto, o excedente é ignorado com aviso.
     */
    private const _MAX_STATE_RELATIONS = 20;

    /**
     * Model → array serializável no state (o state vira JSON criptografado).
     *
     * Guarda os atributos CRUS (getAttributes) — round-trip exato com
     * setRawAttributes, sem casts aplicados duas vezes.
     *
     * Relações: só os NOMES das já carregadas (top-level) viajam — nunca os
     * dados. Na volta, _modelFromState faz UM load() em lote (1 query por
     * relação, não N+1) para reidratá-las. Sem isso, tocar em `$reg->itens` no
     * re-render dispararia lazy-load — ou, com lazy-loading proibido
     * (preventLazyLoading), um LazyLoadingViolationException. Aninhadas
     * (`itens.produto`) NÃO round-trip: só o nível de topo.
     */
    private static function _modelToState(Model $model): array
    {
        $envelope = [
            self::_MODEL_ENVELOPE_KEY => get_class($model),
            'attributes'              => $model->getAttributes(),
            'exists'                  => $model->exists,
            'connection'              => $model->getConnectionName(),
        ];

        $relations = array_keys($model->getRelations());
        if ($relations !== []) {
            $envelope['relations'] = array_values($relations);
        }

        return $envelope;
    }

    /**
     * O valor é um Model serializado por _modelToState()?
     *
     * @internal Público só para o MadForm/handler distinguirem envelope de
     *           array de dados ao achatar/diferenciar o state.
     */
    public static function _isModelStateEnvelope(mixed $value): bool
    {
        return is_array($value)
            && isset($value[self::_MODEL_ENVELOPE_KEY])
            && is_string($value[self::_MODEL_ENVELOPE_KEY]);
    }

    /**
     * Envelope → instância de Model. Retorna null se a classe não existir mais
     * ou não for Model (state velho / adulteração — o state é cifrado, isto é
     * defesa em profundidade).
     */
    private static function _modelFromState(array $envelope): ?Model
    {
        $class = (string) ($envelope[self::_MODEL_ENVELOPE_KEY] ?? '');

        if ($class === '' || !class_exists($class) || !is_subclass_of($class, Model::class)) {
            return null;
        }

        /** @var Model $model */
        $model = new $class();

        $connection = $envelope['connection'] ?? null;
        if (is_string($connection) && $connection !== '') {
            $model->setConnection($connection);
        }

        $attributes = $envelope['attributes'] ?? [];
        $model->setRawAttributes(is_array($attributes) ? $attributes : [], true);
        $model->exists = !empty($envelope['exists']);

        $relations = $envelope['relations'] ?? [];
        if (is_array($relations) && $relations !== [] && $model->exists && $model->getKey() !== null) {
            self::_reloadStateRelations($model, $relations);
        }

        return $model;
    }

    /**
     * Reidrata as relações nomeadas via UM load() em lote (1 query por relação,
     * NUNCA N+1 — a query é por-relação, não por-linha).
     *
     * Guardas:
     *   • relação sumiu do Model (renome/remoção entre deploys) → pula + avisa;
     *   • nome que não resolve para uma Relation Eloquent (método público que
     *     não é relação) → pula + avisa. Os nomes vêm de getRelations() e o
     *     state é cifrado (cliente não forja), mas revalidamos por robustez;
     *   • acima do teto (_MAX_STATE_RELATIONS) → carrega até o teto, avisa o resto.
     *
     * @param string[] $names
     */
    private static function _reloadStateRelations(Model $model, array $names): void
    {
        $valid = [];

        foreach ($names as $name) {
            if (!is_string($name) || $name === '') {
                continue;
            }
            if (!method_exists($model, $name)) {
                self::_warnState($name, 'relação sumiu do Model — não reidratada');
                continue;
            }

            // Resolver a relação NÃO executa query (só monta o builder) — validação barata.
            try {
                $relation = $model->{$name}();
            } catch (\Throwable $e) {
                self::_warnState($name, 'não resolve para relação: ' . $e->getMessage());
                continue;
            }

            if (!$relation instanceof \Illuminate\Database\Eloquent\Relations\Relation) {
                self::_warnState($name, 'método não é relação Eloquent — ignorado');
                continue;
            }

            $valid[] = $name;
        }

        if ($valid === []) {
            return;
        }

        if (count($valid) > self::_MAX_STATE_RELATIONS) {
            $dropped = array_slice($valid, self::_MAX_STATE_RELATIONS);
            $valid   = array_slice($valid, 0, self::_MAX_STATE_RELATIONS);
            self::_warnState(
                implode(',', $dropped),
                'relações além do teto de ' . self::_MAX_STATE_RELATIONS . ' não reidratadas',
            );
        }

        try {
            $model->load($valid);
        } catch (\Throwable $e) {
            // load() nunca pode derrubar o ciclo wire — o pior caso é a relação
            // ficar não-carregada (lazy-load no acesso, comportamento pré-fix).
            self::_warnState(implode(',', $valid), 'load() falhou: ' . $e->getMessage());
        }
    }

    /**
     * O valor cabe no tipo declarado da propriedade? Só bloqueia o que o PHP
     * mataria com TypeError (tipo de classe recebendo não-instância); tipos
     * builtin/união/sem tipo continuam passando (settype já cuidou).
     */
    private static function _valueFitsProp(\ReflectionProperty $ref, mixed $value): bool
    {
        $type = $ref->getType();

        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
            return true;
        }

        if ($value === null) {
            return $type->allowsNull();
        }

        $name = $type->getName();

        return $name === 'object' || $value instanceof $name;
    }

    /** Aviso de state descartado (nunca derruba a request). */
    private static function _warnState(string $prop, string $why): void
    {
        $msg = sprintf('[MadComponent] state da prop "%s" descartado: %s', $prop, $why);

        if (function_exists('logger')) {
            logger()->warning($msg);
            return;
        }

        error_log($msg);
    }

    /**
     * Lista negra de props sensiveis que NUNCA podem ser modificadas via
     * mad_model do cliente. Defesa contra mass-assignment quando o componente
     * declara props publicas com nomes equivalentes a flags de seguranca.
     *
     * Componentes podem expandir/contrair isso sobrescrevendo
     * _isModelAssignable() com logica adicional especifica.
     */
    private const _MODEL_BLOCKED_PROPS = [
        // Credenciais
        'password', 'password_hash', 'password_confirm', 'password_confirmation',
        'pwd', 'pass', 'senha', 'senha_hash',
        // Privilegios
        'permissions', 'permission', 'role', 'roles',
        'is_admin', 'is_root', 'is_superadmin', 'isadmin', 'isroot',
        'admin', 'superadmin', 'root', 'super_admin',
        // "Já se identificou" — o token do instalador (#678): com a prop
        // escrevível, `mad_model[authenticated]=1` pulava o token num app
        // publicado e ainda não instalado. Fica aqui também para o app que
        // atualiza o framework e mantém o InstallForm antigo.
        'authenticated',
        // Audit / state-machine
        'created_by', 'updated_by', 'deleted_by', 'deleted_at',
        // Tenant / scoping (system_user_id = alias legado p/ apps pré-rename)
        'user_id', 'system_user_id', 'tenant_id',
        // Token interno do framework
        '_token', 'csrf_token',
    ];

    /**
     * Props ESTRUTURAIS do framework (grid/seek/config) que carregam
     * template SQL / configuração de query. NUNCA são canal legítimo de
     * mad:model — são populadas por estado assinado (mad_state) ou por ações
     * server-side que decifram token (onColFilter). Bloquear a escrita direta
     * via mad_model fecha o vetor de SQLi por mass-assignment (colFilters[sub]
     * / gridConfig[query_sql] → whereRaw/fromRaw). Ver PermissionGate/wire.
     */
    private const _MODEL_STRUCTURAL_BLOCKED = [
        'colfilters', 'gridconfig', 'filters', 'filterops', 'filtervalues',
        'exportcolconfigs', 'colconfigs', 'columns', 'query_sql', 'querysql',
        'sub', 'criteria', 'joins', 'rawwhere', 'rawselect', 'orderby',
        // Config do grid que decide COLUNA consultada/exportada ou tela aberta.
        // Assignáveis, viravam oráculo: `searchColumns[]=senha` ou
        // `baseFilters=[['senha','like','a%']]` + contagem de linhas revelam o
        // valor; `exportGroupConfig` agrupava o PDF por qualquer coluna.
        'searchcolumns', 'basefilters', 'baseorder', 'exportmeta', 'exportgroupconfig',
        'bulkactions', 'requirefilterfields',
        // Filtros obrigatórios do bloco de filtros (MadFiltersTrait): config
        // do Blade, não campo digitado — zerá-la pulava a trava de busca.
        'requiredfilters',
        // Filtro avançado do grid (MadGridCustomFilters): defs = allowlist de
        // colunas, state = regras (só mudam pelos handlers onCustomFilter*).
        'customfilterdefs', 'customfilterstate', 'customfilterconfig', 'customfilterseal',
        // Marca de que o Blade da listagem declarou <mad-del>: liga o Excluir
        // embutido (MadDataGrid::onMadGridDelete). Só o render a escreve.
        'griddeletedeclared',
    ];

    /**
     * Props públicas que guardam o ESTADO DA TELA — qual registro está aberto,
     * em que passo o wizard está — e que só o servidor escreve (`onEdit`,
     * `onSave`, a navegação do wizard). Viajam no estado criptografado
     * (mad_state); nenhum campo de tela é ligado a elas.
     *
     * Sem este bloqueio o navegador escolhia o registro: repetir o POST do
     * Salvar com `mad_model[recordId]=<outro id>` fazia o
     * `Model::findOrNew($this->recordId)` do `onSave` gerado gravar no registro
     * escolhido — pulando a trava escrita no `onEdit`, levando junto o
     * reconcile das linhas filhas e enganando a permissão por ação, que lê o
     * mesmo valor em `_recordId()` para separar "incluir" de "editar".
     *
     * São os nomes que o gerador da plataforma e as telas do esqueleto usam:
     *   - `recordId`   — form, form-view e wizard gerados;
     *   - `registroId` — telas escritas à mão (padrão do esqueleto e do agente);
     *   - `editingId`  — formulário do Gantt gerado (tem Salvar e Excluir);
     *   - `wizardStep` / `maxStepReached` / `wizardSectionIds` — wizard gerado
     *     (passo atual, maior passo validado, ids das seções vinculadas).
     *
     * Comparação EXATA (prop do PHP é case-sensitive): uma coluna `recordid`
     * que vira filtro de listagem (`public string $recordid`) segue ligável.
     * `id`, o terceiro degrau de `_recordId()`, fica de fora de propósito: é
     * nome de filtro de listagem e de campo de formulário — tela que guarda o
     * registro aberto em `$id` deve sobrescrever `_isModelAssignable()`.
     */
    private const _MODEL_STATE_LOCKED = [
        'recordId', 'registroId', 'editingId',
        'wizardStep', 'maxStepReached', 'wizardSectionIds',
    ];

    /**
     * Estado e opções da tela de login: só o servidor escreve, e o que a pessoa
     * digita vai para o formulário. Vale para a LoginForm e quem estende dela,
     * somada ao `_lockedStateProps()` da tela; em outra tela os mesmos nomes
     * seguem ligáveis.
     */
    private const _LOGIN_SCREEN = 'App\\Control\\Iam\\LoginForm';

    private const _LOGIN_STATE_LOCKED = [
        'multiunit', 'multiDatabase', 'multiLang', 'recaptchaEnabled', 'requireTerms',
        'requestUnitAfterLogin', 'userRegisterEnabled', 'resetPasswordEnabled', 'singleUserSession',
        'termPolicy', 'recaptchaKey', 'langOptions',
        'formTitle', 'formSubtitle', 'buttonLabel', 'customHtml', 'bigLogo',
        'loginVariant', 'rememberEnabled', 'loginLabel', 'loginPlaceholder',
        'loginInputField', 'lgpdNotice', 'contactAdminText', 'contactAdminUrl',
        'socialProviders', 'socialError',
        'pendingLogin', 'pendingPassword', 'pendingAttempt', 'pendingUnitId', 'pendingTenantId',
        'pendingLangId', 'pendingTwoFactor', 'pendingTermsAccepted', 'pendingRemember',
        'pendingTwoFactorVerified', 'pendingPasswordChanged', 'pendingSocial',
        'pendingProvisionOffered',
        'passwordChangeReason', 'loginNotice',
        'previousClass', 'previousMethod', 'previousParameters',
    ];

    /** A prop é estado que só o servidor escreve, pelo nome, pela tela ou por ser do login? */
    private function _isLockedState(string $prop): bool
    {
        return in_array($prop, self::_MODEL_STATE_LOCKED, true)
            || in_array($prop, $this->_lockedStateProps(), true)
            || (in_array($prop, self::_LOGIN_STATE_LOCKED, true) && is_a($this, self::_LOGIN_SCREEN));
    }

    /**
     * Estado/config PRÓPRIO da tela que o cliente também não escreve — o degrau
     * declarativo acima do `_MODEL_STATE_LOCKED` (que só conhece os nomes do
     * gerador). A tela devolve os nomes das suas props públicas de estado em vez
     * de sobrescrever `_isModelAssignable()` nome a nome:
     *
     *     protected function _lockedStateProps(): array
     *     {
     *         return ['pedidoId', 'etapaAtual'];
     *     }
     *
     * Vale para o que o SERVIDOR escreve e o Blade NÃO liga a `mad:model`:
     * qual registro está aberto sob outro nome (`$pedidoId`), o andamento de um
     * fluxo entre modais (as props `pending*` do login) ou a config da própria
     * tela que decide uma trava (`requireTerms`, `multiunit`...). A comparação é
     * EXATA (prop do PHP é case-sensitive), igual à do `_MODEL_STATE_LOCKED`:
     * uma coluna homônima que vira filtro de listagem segue ligável.
     *
     * Quando a propriedade é também um filtro da tela, o endereço só a preenche
     * na abertura e se ela estiver vazia; depois de aberta, nenhuma ação de
     * filtro a muda.
     *
     * @return string[]
     */
    protected function _lockedStateProps(): array
    {
        return [];
    }

    /**
     * Prop de id do registro aberto que a TELA ligou de propósito a um campo
     * (filtro numérico `public ?int $clienteId` num `<mad-dbcombo-field
     * name="clienteId">`): sai da trava automática de `_isAutoLockedId()`.
     *
     *     protected function _bindableStateProps(): array
     *     {
     *         return ['clienteId'];
     *     }
     *
     * @return string[]
     */
    protected function _bindableStateProps(): array
    {
        return [];
    }

    /** @var array<string, array<string, bool>> classe => prop => trancada */
    private static array $_autoLockedIdMemo = [];

    /**
     * Id de registro guardado em prop própria da tela (`public int $notaId`,
     * `public ?int $contaId`): só o servidor escreve, como o `recordId` (fw#524).
     * O navegador mandava `mad_model[notaId]=<id de outra empresa>` e a ação
     * agia sobre ele — num serviço que carrega sem escopo, em outra empresa.
     *
     * Regra: nome camelCase terminado em `Id` E tipo declarado que aceita
     * `int`. Filtro de listagem em texto (`public string $sessionId = ''`) e
     * coluna em snake (`cliente_id`) seguem ligáveis; o opt-out explícito é
     * `_bindableStateProps()`.
     */
    private function _isAutoLockedId(string $prop): bool
    {
        if (!preg_match('/^[a-z][A-Za-z0-9]*Id$/', $prop)) {
            return false;
        }
        $class = static::class;
        if (!isset(self::$_autoLockedIdMemo[$class][$prop])) {
            $locked = false;
            try {
                $type = (new \ReflectionProperty($this, $prop))->getType();
                $names = [];
                if ($type instanceof \ReflectionNamedType) {
                    $names = [$type->getName()];
                } elseif ($type instanceof \ReflectionUnionType) {
                    foreach ($type->getTypes() as $t) {
                        if ($t instanceof \ReflectionNamedType) {
                            $names[] = $t->getName();
                        }
                    }
                }
                $locked = in_array('int', $names, true);
            } catch (\ReflectionException) {
                $locked = false;
            }
            self::$_autoLockedIdMemo[$class][$prop] = $locked;
        }

        return self::$_autoLockedIdMemo[$class][$prop]
            && !in_array($prop, $this->_bindableStateProps(), true);
    }

    /**
     * Decide se uma chave de mad_model pode ser aplicada ao componente.
     *
     * Camadas de defesa (override em subclasse para customizar):
     *
     *   1) Recusa chaves comecadas com `_` (estado interno do framework).
     *
     *   2) Para PROPS PUBLICAS: aplica blacklist _MODEL_BLOCKED_PROPS
     *      (impede override direto de flags sensiveis como `is_admin`,
     *      `role`, `password` quando o componente declarou prop com nome
     *      colidente).
     *
     *   3) Para PROPS PUBLICAS: nao deixa sobrescrever objetos (ex: MadForm)
     *      com escalar do cliente.
     *
     *   3b) Para PROPS PUBLICAS: recusa o estado da tela que so o servidor
     *      escreve (_MODEL_STATE_LOCKED — `recordId`, `registroId`,
     *      `editingId`, passo do wizard). Tela com estado proprio do mesmo
     *      tipo (`$pedidoId`) estende a regra aqui:
     *
     *          protected function _isModelAssignable(string $prop): bool
     *          {
     *              return $prop !== 'pedidoId' && parent::_isModelAssignable($prop);
     *          }
     *
     *   4) Para CHAVES NAO-PUBLICAS (form fields que vao parar em
     *      $this->form->fields via _setInArrayProp): passam AQUI — `password`,
     *      `senha`, `login` sao nomes legitimos de campo, e a lista de nomes
     *      acima quebraria o login e os formularios. Quem confere a chave que
     *      vai para um MadForm e o proprio formulario, em _applyModelValues():
     *      ele so aceita do navegador o campo que a tela declarou
     *      (MadForm::takesFromBrowser).
     */
    protected function _isModelAssignable(string $prop): bool
    {
        // Conferindo o que a TELA recusa: a recusa daqui não conta.
        if ($prop === $this->_refusedFilterProbe) {
            return true;
        }

        if ($prop === '' || $prop[0] === '_') {
            return false;
        }

        // Chaves pontilhadas "form.field" — sempre permitido (delegado ao MadForm).
        if (str_contains($prop, '.')) {
            return true;
        }

        // Props estruturais (grid/seek/config) NUNCA são assignáveis via cliente —
        // fecham o vetor de SQLi por mass-assignment (colFilters/gridConfig →
        // whereRaw/fromRaw). Bloqueio precede a divisão público/não-público.
        if (in_array(strtolower($prop), self::_MODEL_STRUCTURAL_BLOCKED, true)) {
            return false;
        }

        // Caso 1: prop publica do componente — aplica regras estritas.
        if ($this->_isPublicProp($prop)) {
            if (in_array(strtolower($prop), self::_MODEL_BLOCKED_PROPS, true)) {
                return false;
            }
            // Estado da tela (registro aberto, passo do wizard): só o servidor
            // escreve — o valor de verdade já veio no mad_state. O
            // `_lockedStateProps()` estende a lista com o estado/config PRÓPRIO
            // da tela (ex.: as props `pending*` do login) sem redeclarar este
            // método nome a nome.
            if ($this->_isLockedState($prop) || $this->_isAutoLockedId($prop)) {
                return false;
            }
            if ($this->_isInitialized($prop) && is_object($this->$prop)) {
                return false;
            }
            return true;
        }

        // Caso 2: nao eh prop publica — vai para MadForm->fields via
        // _setInArrayProp. Passa aqui; o formulario confere se a tela declarou
        // o campo (_applyModelValues → MadForm::takesFromBrowser).
        return true;
    }

    /** Nome sendo conferido em {@see _refusedFilterLocked()} e {@see _screenLocks()}. */
    private ?string $_refusedFilterProbe = null;

    /**
     * A tela trancou a coluna do par `$prop` (`filtro__X`), em
     * `_lockedStateProps()` ou sobrescrevendo `_isModelAssignable()`? Trancar
     * `X` ou `filtro__X` tranca os dois: o par não vale e a tela fica só com `X`
     * ({@see \Mad\Filters\RefusedFilterNames}).
     *
     * @internal
     */
    public function _refusedFilterLocked(string $prop): bool
    {
        $column = (string) \Mad\Filters\RefusedFilterNames::columnOf($prop);
        if (array_intersect([$column, $prop], $this->_lockedStateProps()) !== []) {
            return true;
        }
        // O framework já recusa `X` pelo nome; aqui interessa só a recusa que a
        // tela escreveu.
        $this->_refusedFilterProbe = $column;
        try {
            return ! $this->_isModelAssignable($column) || ! $this->_isModelAssignable($prop);
        } finally {
            $this->_refusedFilterProbe = null;
        }
    }

    /**
     * A própria tela recusa esta propriedade do navegador, em `_lockedStateProps()`
     * ou sobrescrevendo `_isModelAssignable()`? O que o framework recusa pelo
     * nome (`user_id`, `recordId`…) não conta.
     */
    protected function _screenLocks(string $prop): bool
    {
        if (in_array($prop, $this->_lockedStateProps(), true)) {
            return true;
        }
        $before = $this->_refusedFilterProbe;
        $this->_refusedFilterProbe = $prop;
        try {
            return ! $this->_isModelAssignable($prop);
        } finally {
            $this->_refusedFilterProbe = $before;
        }
    }

    /**
     * Aplica valores vindos de mad:model (digitados pelo usuário).
     * Dispara hooks updating/updatingProp antes e updated/updatedProp depois.
     *
     * Filtra mass-assignment via _isModelAssignable() antes de tocar nas props.
     */
    public function _applyModelValues(array $values): void
    {
        // Filtra props nao-assignaveis (mass-assignment defense).
        $filtered = [];
        foreach ($values as $prop => $newValue) {
            if (! $this->_isModelAssignable((string) $prop)
                || (\Mad\Filters\RefusedFilterNames::isMarked($this, (string) $prop) && $this->_refusedFilterLocked((string) $prop))) {
                $this->_warnLockedStateWrite((string) $prop, $newValue);
                continue;
            }
            // Chave que vai parar num MadForm: o formulário só aceita do
            // navegador o campo que a tela declarou. Sem isto quem tinha a
            // tela gravava qualquer coluna do registro (`mad_model[status]`,
            // `mad_model[saldo]`) — o valor caía em `$form->fields` e o Salvar
            // o levava para o Model.
            [$form, $field] = $this->_formFieldFor((string) $prop);
            if ($form !== null && ! $form->takesFromBrowser($field, $newValue)) {
                continue;
            }
            if ($form === null && ! $this->_propTakesFromBrowser((string) $prop, $newValue)) {
                continue;
            }
            // Campo de Editor HTML: o conteúdo é limpo ao entrar, pelo que a
            // tela declarou (estado cifrado) — não pelo token `__mad_form`,
            // que é o navegador quem devolve.
            if ($form !== null) {
                $newValue = $form->cleanFromBrowser($field, $newValue);
            }
            $filtered[$prop] = $newValue;
        }
        $values = $filtered;
        $this->_warnRefusedByForms();
        // O que vai para as PROPRIEDADES: a data volta ao formato do banco
        // quando foi nele que a tela a entregou. O formulário segue recebendo
        // o que o navegador mandou ($values).
        $forProps = $this->_keepDbDates($values);

        // ── Fase 1: hooks updating (antes de alterar) ─────────────────────────
        foreach ($forProps as $prop => $newValue) {
            if (!$this->_isPublicProp($prop)) continue;

            $old = $this->_isInitialized($prop) ? $this->$prop : null;

            $this->updating($prop, $old, $newValue);

            $specific = 'updating' . ucfirst($prop);
            if (method_exists($this, $specific)) {
                $this->$specific($newValue, $old);
            }
        }

        // ── Fase 2: aplica os valores ─────────────────────────────────────────
        $this->fill($forProps);
        $this->_fillHomonymFormFields($values);

        // ── Fase 3: hooks updated (após alterar) ──────────────────────────────
        foreach ($values as $prop => $_) {
            if (!$this->_isPublicProp($prop)) continue;

            $current = $this->_isInitialized($prop) ? $this->$prop : null;

            $this->updated($prop, $current);

            $specific = 'updated' . ucfirst($prop);
            if (method_exists($this, $specific)) {
                $this->$specific($current);
            }
        }
    }

    /**
     * "Somente leitura para" num campo ligado a uma PROPRIEDADE da tela (fórum
     * #520): o campo do bloco de filtros de uma listagem escreve na prop de
     * mesmo nome, não no formulário, e o MadForm::takesFromBrowser() não era
     * consultado — quem estava travado trocava ou limpava o filtro mandando
     * outro valor na requisição. A regra fica no formulário da tela (estado
     * cifrado) e vale para o usuário LOGADO. Para o travado, a prop fica com o
     * valor do servidor; vazia, só aceita o "Valor padrão" literal da tag,
     * como o campo do formulário (MadForm::_takesLockedDefault).
     */
    private function _propTakesFromBrowser(string $prop, mixed $value): bool
    {
        if (str_contains($prop, '.') || ! $this->_isPublicProp($prop)) {
            return true;
        }
        foreach ($this->_getPublicPropNames() as $propName) {
            if ($propName === '_fields' || ! $this->_isInitialized($propName)) {
                continue;
            }
            $form = $this->$propName;
            if (! $form instanceof MadForm || ! $form->isReadonlyFor($prop)) {
                continue;
            }
            $current = $this->_isInitialized($prop) ? $this->$prop : null;

            return ($current === null || $current === '' || $current === []) && $form->takesFromBrowser($prop, $value);
        }

        return true;
    }

    /**
     * Propriedade pública com o mesmo nome de um campo de DATA do formulário
     * (fw#274). A tela põe `2026-10-11` na propriedade (no `mount`, por
     * exemplo), o campo mostra `11/10/2026` e devolvia esse texto a cada ação:
     * a propriedade trocava de formato sozinha e a consulta do render seguinte
     * não achava mais nada, sem erro.
     *
     * A propriedade recebe a data no formato do banco: o texto do campo de
     * data passa pela mesma conversão do `$form->get()`. Vale também para a
     * propriedade que nasce vazia e só o usuário preenche (fw#529): ela recebia
     * "05/03/2015", e um `Carbon::parse()` lia 3 de maio sem erro. Campo que
     * não é de data não é tocado.
     *
     * @param  array<string,mixed> $values já filtrados por _applyModelValues()
     * @return array<string,mixed>
     */
    private function _keepDbDates(array $values): array
    {
        foreach ($values as $prop => $value) {
            $prop = (string) $prop;
            if (!is_string($value) || !\Mad\Form\MadFormRegistry::isDisplayDate($value)) {
                continue;
            }
            $props = \Mad\Form\MadFormRegistry::requestFieldProps($prop);
            if (in_array($props['type'] ?? null, ['date', 'datetime'], true)) {
                $values[$prop] = \Mad\Form\MadFormRegistry::transformField($value, $props);
            }
        }

        return $values;
    }

    /**
     * Nomes para o `_dbDateProps` do estado: os que já vieram nele mais as
     * propriedades de texto que AGORA guardam uma data no formato do banco e
     * têm campo homônimo num formulário da tela. Uma vez na lista, fica — a
     * tela que limpa o filtro e escolhe outro dia continua no mesmo formato.
     *
     * @param  array<string,mixed> $publicState propriedades públicas já serializadas
     * @return list<string>
     */
    private function _dbDatePropNames(array $publicState): array
    {
        $names = $this->_dbDateProps;
        $forms = null;

        foreach ($publicState as $name => $value) {
            if (isset($names[$name]) || !is_string($value)
                || preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/', $value) !== 1) {
                continue;
            }
            $forms ??= $this->_forms();
            foreach ($forms as $form) {
                if ($form->declaresField((string) $name)) {
                    $names[$name] = true;
                    break;
                }
            }
        }

        return array_keys($names);
    }

    /**
     * Campo de `<mad-form>` com o mesmo nome de uma propriedade pública da tela
     * (fw#312): o `fill()` entrega o valor à PROPRIEDADE e o formulário ficava
     * sem ele — `$this->form->get('busca')` voltava vazio, e o Salvar/Buscar que
     * lia o formulário trabalhava com o campo em branco, sem aviso. O valor vai
     * também para o formulário que desenhou o campo com uma tag `<mad-*-field>`
     * (MadForm::declaresField); a propriedade continua recebendo como sempre.
     * Propriedade ligada só por `mad:model` escrito à mão não é campo de
     * formulário e não entra.
     *
     * @param array<string,mixed> $values já filtrados por _applyModelValues()
     */
    private function _fillHomonymFormFields(array $values): void
    {
        $forms = [];
        foreach ($this->_getPublicPropNames() as $propName) {
            if ($this->_isInitialized($propName) && $this->$propName instanceof MadForm && $this->$propName->declares()) {
                $forms[] = $this->$propName;
            }
        }
        if ($forms === []) {
            return;
        }

        foreach ($values as $prop => $value) {
            $prop = (string) $prop;
            if (str_contains($prop, '.') || !$this->_isPublicProp($prop)) {
                continue;
            }
            foreach ($forms as $form) {
                if ($form->declaresField($prop)) {
                    $form->noteBrowserValue($prop, $value);
                    $form->fields[$prop] = $form->cleanFromBrowser($prop, $value);
                }
            }
        }
    }

    /**
     * Avisa no log quando o POST tenta trocar uma prop de estado da tela
     * (_MODEL_STATE_LOCKED). O cliente do framework nunca manda essas chaves:
     * valor DIFERENTE do que está no estado é POST adulterado — ou uma tela
     * antiga que ligava um campo à prop, e aí o aviso é a pista de por que o
     * valor deixou de chegar. Valor igual (campo espelhado) passa calado.
     */
    private function _warnLockedStateWrite(string $prop, mixed $value): void
    {
        $locked = $this->_isLockedState($prop)
            || ($this->_isPublicProp($prop) && $this->_isAutoLockedId($prop));
        if (!$locked || !$this->_isPublicProp($prop)) {
            return;
        }

        $atual = $this->_isInitialized($prop) ? $this->$prop : null;
        if (is_scalar($value) && ($atual === null || is_scalar($atual)) && (string) $value === (string) $atual) {
            return;
        }

        // Quem tentou: sem sessão (tela pública, CLI) fica "-".
        $quem = null;
        try {
            $quem = function_exists('session') ? session('userid') : null;
        } catch (\Throwable) {
            // sessão indisponível — o aviso sai sem o usuário
        }

        $msg = sprintf(
            '[MadComponent] mad_model tentou alterar a prop de estado "%s" de %s (usuário %s) — ignorado',
            $prop,
            // Classe anônima traz um byte nulo + caminho no nome: fora do log.
            (string) preg_replace('/@anonymous.*$/s', '@anonymous', static::class),
            is_scalar($quem) && $quem !== '' ? (string) $quem : '-',
        );

        if (function_exists('logger')) {
            logger()->warning($msg);
            return;
        }

        error_log($msg);
    }

    /**
     * O MadForm que receberia `$key` de `mad_model`, e o nome do campo nele —
     * [null, ''] quando a chave é prop pública da tela, cai numa lista da tela
     * ou não há formulário. Mesma busca do `fill()` / `_setInArrayProp()`.
     *
     * @return array{0: ?MadForm, 1: string}
     */
    private function _formFieldFor(string $key): array
    {
        if (str_contains($key, '.')) {
            [$formName, $field] = explode('.', $key, 2);
            if ($this->_isPublicProp($formName) && $this->_isInitialized($formName) && $this->$formName instanceof MadForm) {
                return [$this->$formName, $field];
            }
        }
        if ($this->_isPublicProp($key)) {
            return [null, ''];
        }

        $first = null;
        foreach ($this->_getPublicPropNames() as $propName) {
            if ($propName === '_fields' || ! $this->_isInitialized($propName)) {
                continue;
            }
            $value = $this->$propName;
            if ($value instanceof MadForm) {
                $first ??= $value;
                if (array_key_exists($key, $value->fields)) {
                    return [$value, $key];
                }
                continue;
            }
            if (is_array($value) && array_key_exists($key, $value) && ! $this->_isProtectedArrayProp($propName)) {
                return [null, ''];
            }
        }

        return [$first, $key];
    }

    /**
     * Avisa no log do que chegou do navegador e os formulários da tela não
     * aceitaram (campo que a tela não declara, coluna de linha que a lista não
     * tem, coluna de controle). Nome do campo, tela e usuário — nunca o valor.
     *
     * O cliente do framework só manda o que a tela desenhou: o resto é
     * requisição adulterada, ou um campo que a tela cria por JavaScript e não
     * declarou — e aí o aviso é a pista de por que o valor deixou de chegar.
     *
     * @internal também chamado pelo MadComponentHandler depois da ação (o Salvar recusa colunas de controle)
     */
    public function _warnRefusedByForms(): void
    {
        foreach ($this->_forms() as $form) {
            foreach ($form->pullRefused() as $name => $why) {
                $name = (string) $name;
                $list = $name !== '' && $name[0] === '[';
                $tela = (string) preg_replace('/@anonymous.*$/s', '@anonymous', static::class);

                // Chave, coluna de controle, empresa: não adianta declarar.
                if ($name !== '' && $name[0] === '!') {
                    self::_log(sprintf(
                        '[MadForm] campo "%s" veio do navegador para %s (usuário %s) e foi ignorado: é %s, que o formulário não grava'
                        . ' a partir da tela, nem declarada como campo. Para gravá-la pelo código, atribua no registro ou nos extras de save($registro, [...]).',
                        substr($name, 1),
                        $tela,
                        self::_logUser(),
                        $why,
                    ));
                    continue;
                }

                $this->_refusedNow[$name] = true;
                self::_log($list
                    ? sprintf(
                        '[MadForm] lista "%s" de %s (usuário %s): %s.',
                        trim($name, '[]'),
                        $tela,
                        self::_logUser(),
                        $why,
                    )
                    : sprintf(
                        '[MadForm] campo "%s" veio do navegador para %s (usuário %s) e foi ignorado: %s.'
                        . ' Se a tela tem este campo fora das tags <mad-*> (criado por JavaScript, enviado por MadWire.call/MadWire.set),'
                        . " declare-o no mount(): \$this->form->accept('%s').",
                        $name,
                        $tela,
                        self::_logUser(),
                        $why,
                        $name,
                    ));
            }
        }
    }

    /** @var array<string,true> o que foi recusado do navegador nesta requisição (ver _explainRefused) */
    private array $_refusedNow = [];

    /**
     * Segundo aviso, para o campo recusado que PARECE ser da tela: o HTML que
     * ela desenha tem um campo com esse `name`, mas ele não está ligado ao
     * formulário — é o caso da tela legítima que monta o envio por JavaScript.
     *
     * @internal chamado pelo MadComponentHandler com o HTML do render da tela
     */
    public function _explainRefused(string $html): void
    {
        foreach (array_keys($this->_refusedNow) as $name) {
            $name = (string) $name;
            if ($name === '' || $name[0] === '[') {
                continue;
            }
            // O campo de mesmo nome é de um detalhe ou de uma tela embutida: o
            // primeiro aviso já disse onde ele está.
            foreach ($this->_forms() as $form) {
                if ($form->drawnElsewhere($name) !== null) {
                    continue 2;
                }
            }
            if (preg_match('/\\sname\\s*=\\s*["\\\']' . preg_quote($name, '/') . '(?:\\[\\])?["\\\']/', $html) === 1) {
                self::_log(sprintf(
                    '[MadForm] campo "%s" em %s: a tela desenha um campo com name="%s", mas ele não está ligado ao formulário'
                    . ' (falta mad:model="%s" ou uma tag <mad-*-field>) — por isso o valor que chegou do navegador foi ignorado.'
                    . " Ligue o campo com mad:model ou declare-o no mount(): \$this->form->accept('%s').",
                    $name,
                    (string) preg_replace('/@anonymous.*$/s', '@anonymous', static::class),
                    $name,
                    $name,
                    $name,
                ));
            }
        }
        $this->_refusedNow = [];
    }

    /**
     * O navegador avisou de campos HTML do `<mad-form>` enviado que têm `name`
     * e não têm `mad:model` (`mad_unbound[]`, fw#665): ele não os manda, e o
     * valor não chega ao getData() — antes sumia sem pista. Só o NOME vem,
     * nunca o valor; no máximo 20 por requisição.
     *
     * @internal chamado pelo MadComponentHandler
     */
    public function _warnUnboundFields(mixed $names): void
    {
        if (!is_array($names)) {
            return;
        }
        $tela  = (string) preg_replace('/@anonymous.*$/s', '@anonymous', static::class);
        $count = 0;
        foreach ($names as $name) {
            if (!is_string($name) || $name === '' || strlen($name) > 120) {
                continue;
            }
            if (++$count > 20) {
                break;
            }
            self::_log(sprintf(
                '[MadForm] campo "%s" em %s (usuário %s): o <mad-form> tem um campo HTML com name="%s" sem mad:model —'
                . ' o navegador não o envia, e o valor não chega ao getData(). Ligue o campo:'
                . ' <input type="hidden" name="%s" mad:model="%s"> (no HTML puro, data-mad-model="%s"), ou use uma tag <mad-*-field>.',
                $name,
                $tela,
                self::_logUser(),
                $name,
                $name,
                $name,
                $name,
            ));
        }
    }

    /** Usuário da sessão para os avisos de segurança ("-" sem sessão: tela pública, CLI). */
    private static function _logUser(): string
    {
        $quem = null;
        try {
            $quem = function_exists('session') ? session('userid') : null;
        } catch (\Throwable) {
            // sessão indisponível — o aviso sai sem o usuário
        }

        return is_scalar($quem) && $quem !== '' ? (string) $quem : '-';
    }

    private static function _log(string $message): void
    {
        // O nome do campo (e o da coluna de uma linha) vem do navegador: sem
        // quebra de linha nem caractere de controle no log, e sem tamanho livre.
        $message = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message);
        if (strlen($message) > 1200) {
            $message = substr($message, 0, 1200) . '…';
        }

        if (function_exists('logger')) {
            logger()->warning($message);

            return;
        }

        error_log($message);
    }

    public function _setId(string $id): void       { $this->_id = $id; }
    public function _getId(): string               { return $this->_id; }
    public function _getForwardParams(): array     { return $this->_forwardParams; }

    /**
     * A propriedade com o registro da tela (`registroId`, `recordId`, `id`):
     * o valor dela ('' = vazia, null = a tela não a tem). Pode ser a chave, um
     * número, um código.
     *
     * @internal
     */
    public function _recordProp(): ?string
    {
        $has = false;
        foreach (['registroId', 'recordId', 'id'] as $prop) {
            $has = $has || property_exists($this, $prop);
            if (property_exists($this, $prop) && $this->_isInitialized($prop)
                && (is_int($this->$prop) || is_string($this->$prop)) && !empty($this->$prop)) {
                return (string) $this->$prop;
            }
        }

        return $has ? '' : null;
    }

    /**
     * O registro que esta tela tem aberto — ou null quando é um cadastro novo.
     *
     * Serve a quem precisa distinguir "incluir" de "editar" sem olhar o corpo
     * da tela: a permissão de "Salvar" (ver Mad\Security\PermissionGate) e o
     * auto-load das pivots (MadRenderContext::loadPivotSelected).
     *
     * A escada existe porque três gerações de tela nomearam a mesma coisa de
     * três jeitos: `registroId` (legado), `recordId` (forms gerados) e `id`.
     * Se nenhuma delas estiver preenchida, sobra o registro que o `fill()` pôs
     * no MadForm — o caminho do `onEdit`, que carrega o registro sem escrever
     * o id numa prop.
     *
     * Sobrescreva numa tela cujo "registro aberto" não caiba nessa escada.
     */
    public function _recordId(): int|string|null
    {
        foreach (['registroId', 'recordId', 'id'] as $prop) {
            if (!$this->_isInitialized($prop)) {
                continue;
            }
            $valor = $this->$prop;
            if (empty($valor)) {
                continue;
            }
            if (is_int($valor) || is_string($valor)) {
                return $valor;
            }
        }

        $record = $this->_primaryForm()?->getSourceRecord();
        if ($record && method_exists($record, 'getKey')) {
            $chave = $record->getKey();
            if (is_int($chave) || is_string($chave)) {
                return $chave;
            }
        }

        return null;
    }

    /**
     * `{#saved}` nas condições do campo (fórum #568): `readonly-when="{#saved} == 1"`
     * trava o campo ao editar um registro salvo. Quem avalia é o navegador; o
     * servidor só diz o modo — `data-mad-saved` na raiz do componente e
     * `mad_saved` na resposta parcial de uma ação (o Salvar de um registro
     * novo que deixa a tela aberta passa a "salvo"). Salvo = a tela tem um
     * registro aberto, o mesmo `_recordId()` que separa incluir de editar na
     * permissão do Salvar.
     *
     * null quando a tela não usa `{#saved}`: o HTML e as respostas ficam como
     * antes.
     *
     * @internal usado por _wrapRenderedHtml() e MadComponentHandler
     */
    public function _savedForWhen(string $html): ?bool
    {
        return str_contains($html, '{#saved}') ? $this->_recordId() !== null : null;
    }

    /** Primeiro MadForm público do componente (o form "da tela"). */
    private function _primaryForm(): ?MadForm
    {
        foreach ($this->_getPublicPropNames() as $name) {
            if (!$this->_isInitialized($name)) continue;
            if ($this->$name instanceof MadForm) {
                return $this->$name;
            }
        }

        return null;
    }

    /**
     * O componente está aberto em modo row-attach (anexado à linha da grid)?
     * Use na view para adaptar o layout (esconder abas, versão compacta):
     *   @if($that->isRowAttach()) ... @endif
     * Válido no GET inicial E nos re-renders do MadWire (flag vive no state).
     */
    public function isRowAttach(): bool
    {
        return $this->_rowAttach;
    }

    /**
     * Liga o modo Visualizar (fórum #351) — a ação Visualizar da listagem faz
     * isso sozinha; pelo código serve para, por exemplo, abrir só para leitura
     * o registro já fechado, no onEdit: campos em leitura, botões que gravam
     * escondidos e gravar recusado no servidor. Vale para o resto da vida da
     * tela aberta.
     */
    public function viewOnly(): void
    {
        $this->_viewOnly = true;
        foreach ($this->_getPublicPropNames() as $name) {
            if (!$this->_isInitialized($name)) continue;
            if ($this->$name instanceof MadForm && $this->$name->readMode === '') {
                $this->$name->readMode();
            }
        }
    }

    /** A tela está aberta só para visualização ({@see viewOnly()})? */
    public function isViewOnly(): bool
    {
        return $this->_viewOnly;
    }

    /** @internal A ação própria está na lista `$viewActions` da tela? */
    public function _viewOnlyAllows(string $method): bool
    {
        return in_array($method, static::$viewActions, true);
    }

    /**
     * Parâmetros do `mount()` que só o servidor define (a configuração que a
     * tag monta). Nem o pedido nem os parâmetros repassados os preenchem.
     *
     * @return list<string>
     */
    protected static function _serverOnlyParams(): array
    {
        return [];
    }

    /**
     * @param  array<int|string, mixed> $params
     * @return array<int|string, mixed>
     */
    private static function _withoutServerOnly(array $params): array
    {
        return array_diff_key($params, array_flip(static::_serverOnlyParams()));
    }

    /** O request atual carrega o header X-Mad-Row-Attach? */
    protected static function _requestIsRowAttach(): bool
    {
        return (function_exists('request') && request()->hasHeader('X-Mad-Row-Attach'))
            || !empty($_SERVER['HTTP_X_MAD_ROW_ATTACH']);
    }

    /**
     * Entry-point estático chamado pelo mad-livewire.js via rota wire (/app/_mad-wire).
     */
    public static function wire(): never
    {
        MadComponentHandler::handle();
    }

    /**
     * Executa o hook exception() do componente.
     * Retorna true se $stopPropagation foi chamado (erro tratado pelo componente).
     *
     * @internal Chamado por MadComponentHandler::process()
     */
    public function _callExceptionHook(\Throwable $e): bool
    {
        $stopped = false;
        $this->exception($e, function () use (&$stopped) { $stopped = true; });
        return $stopped;
    }

    // ── Identidade da classe ─────────────────────────────────────────────────

    /**
     * Nome da classe usado no endpoint wire e no estado criptografado.
     * Subclasses em namespace (ex: Mad\Seek\MadSeekGrid) podem sobrescrever
     * para retornar o nome curto registrado no mapa de classes legado.
     */
    protected function _wireClassName(): string
    {
        return get_class($this);
    }

    /**
     * URL do endpoint reativo (mad-endpoint do wrapper): /app/_mad-wire (rota
     * do web.php com AuthAdminMiddleware + checagem de ação no controller).
     * Subclasses podem sobrescrever para apontar a outro handler — ex.: um
     * instalador standalone que processa o wire no próprio entrypoint
     * (install.php).
     */
    protected function _wireEndpoint(string $class): string
    {
        return \Mad\Routing\RoutingDriver::wireEndpoint();
    }

    // ── Criptografia ──────────────────────────────────────────────────────────

    /** Serializa e criptografa o estado atual para enviar ao cliente. */
    public function _encryptState(): string
    {
        return MadStateCrypt::encrypt([
            'class' => $this->_wireClassName(),
            'state' => $this->_getState(),
        ]);
    }

    /** Descriptografa o token enviado pelo cliente. Retorna null se inválido. */
    public static function _decryptState(string $token): ?array
    {
        return MadStateCrypt::decrypt($token);
    }

    // ── Reflexão (com cache) ──────────────────────────────────────────────────

    /**
     * Retorna os nomes das propriedades públicas de instância da classe.
     * Resultado é cacheado por classe — Reflection roda apenas uma vez.
     *
     * @return string[]
     */
    private function _getPublicPropNames(): array
    {
        $class = static::class;

        if (!isset(self::$_propCache[$class])) {
            $ref   = new \ReflectionClass($this);
            $names = [];

            foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
                if ($prop->isStatic()) continue;
                $names[] = $prop->getName();
            }

            self::$_propCache[$class] = $names;
        }

        return self::$_propCache[$class];
    }

    /**
     * Retorna apenas as propriedades públicas de instância como array.
     * MadForm é serializado via toArray(); Model Eloquent vira envelope
     * (_modelToState) para voltar como instância no _setState do próximo POST.
     */
    private function _publicProps(): array
    {
        $props = [];

        foreach ($this->_getPublicPropNames() as $name) {
            if (!(new \ReflectionProperty($this, $name))->isInitialized($this)) continue;
            $value = $this->$name;

            if ($value instanceof MadForm) {
                $props[$name] = $value->toArray();
            } elseif ($value instanceof Model) {
                $props[$name] = self::_modelToState($value);
            } else {
                $props[$name] = $value;
            }
        }

        return $props;
    }

    /**
     * Props públicas que ficam FORA do estado da tela (`mad-state`): as que só
     * servem ao render — a lista que a view percorre, o cardápio de uma
     * vitrine. O estado vai cifrado no HTML e texto cifrado não comprime: uma
     * lista grande numa prop pública dobrava o peso da página (fw#284).
     *
     *     protected function _stateExcludedProps(): array
     *     {
     *         return ['cardapio', 'categorias'];
     *     }
     *
     * O que muda para a prop listada: o render da abertura a enxerga como
     * sempre; numa AÇÃO ela chega com o valor inicial da classe (não veio do
     * navegador) — recarregue-a no `hydrate()`, que roda antes de toda ação.
     * Não liste aqui o que uma ação precisa lembrar (o registro aberto, o
     * filtro escolhido): isso é estado.
     *
     * @return list<string>
     */
    protected function _stateExcludedProps(): array
    {
        return [];
    }

    /**
     * Props para o contexto de render: MadForm é representado como seus fields
     * (array plano), permitindo que o flattening coloque nome, email, etc. no
     * topo do contexto para os field-components lerem automaticamente.
     */
    private function _publicPropsForContext(): array
    {
        $props    = [];
        $excluded = $this->_viewContextExcludedProps();

        foreach ($this->_getPublicPropNames() as $name) {
            if (in_array($name, $excluded, true)) continue;
            if (!(new \ReflectionProperty($this, $name))->isInitialized($this)) continue;
            $value = $this->$name;
            $props[$name] = ($value instanceof MadForm) ? $value->fieldsForRender() : $value;
        }

        // Prop sem valor (`public $vencimento;`, null) com o nome de um campo
        // do formulário: o escalar venceria o achatamento dos campos e o valor
        // que o mount() pôs com `form->set('vencimento', …)` sumia (fw#374).
        // Ela sai do contexto e o campo do formulário fica. Prop com valor —
        // inclusive o '' de um filtro `string` — continua mandando.
        foreach ($props as $name => $value) {
            if ($value !== null) continue;
            foreach ($this->_getPublicPropNames() as $formName) {
                if (in_array($formName, $excluded, true)) continue;
                if (!(new \ReflectionProperty($this, $formName))->isInitialized($this)) continue;
                $form = $this->$formName;
                if ($form instanceof MadForm && ($form->fields[$name] ?? null) !== null) {
                    unset($props[$name]);
                    break;
                }
            }
        }

        return $props;
    }

    /**
     * Props públicas que ficam FORA do contexto da view — nem pelo nome, nem
     * achatadas. O `MadRenderContext::push` espalha as chaves de toda prop
     * array como variáveis do Blade, e o contexto vence os dados da view: um
     * estado interno com chave `label`/`max`/`rules` virava `$label`/`$max`/
     * `$rules` na tela do usuário. Sobrescreva para esconder estado que a view
     * não lê (ela recebe o que precisa por view data).
     *
     * @return list<string>
     */
    protected function _viewContextExcludedProps(): array
    {
        return [];
    }

    // ── Resolução automática de parâmetros ──────────────────────────────

    /**
     * Chama um método do componente resolvendo parâmetros automaticamente via Reflection.
     *
     * Suporta:
     *   onEdit(int $id)                → extrai 'id' do array e faz cast
     *   onEdit(int $id, string $nome)  → extrai múltiplos params
     *   onEdit(array $params)          → passa o array inteiro
     *   mount(array $params)           → passa o array inteiro
     *   onAction()                     → sem parâmetros
     *
     * Resolução por parâmetro:
     *   1. Se o tipo é `array` → passa o $data inteiro
     *   2. Senão busca por nome no $data: $data[$paramName]
     *   3. Se não encontrar, usa default do parâmetro
     *   4. Cast automático para int, float, string, bool
     *
     * @param string $method Nome do método
     * @param array  $data   Dados disponíveis (ex: $_REQUEST, params do AJAX, etc.)
     * @return mixed          Retorno do método
     */
    public function _resolveAndCall(string $method, array $data = []): mixed
    {
        // Botão da tela recusado pela deny-condition no último desenho (fw#636).
        $denied = $this->_buttonDenyRefusal($method);
        if ($denied !== null) {
            return $denied;
        }

        // "Visível para" de uma ação de linha de Detail Form (fórum #526): quem
        // não a recebe não a chama, com ou sem linha.
        $notYours = $this->_detailAudienceRefusal($method);
        if ($notYours !== null) {
            return $notYours;
        }

        // Ação da linha de um Detail Form (`callAction(método, linha, índice)`).
        if ($data !== [] && array_is_list($data) && is_array($data[0])) {
            $refused = $this->_detailRowActionRefusal($method, $data[0]);
            if ($refused !== null) {
                return $refused;
            }
        }

        $ref    = new \ReflectionMethod($this, $method);
        $params = $ref->getParameters();

        // Sem parâmetros → chamada direta
        if (empty($params)) {
            return $this->$method();
        }

        // Array posicional (keys 0,1,2...) → mapeia por posição
        // Ex: MadWire envia [rowData, editIndex] como [0 => {...}, 1 => -1]
        $isPositional = array_is_list($data) && !empty($data);

        if ($isPositional) {
            return $this->$method(...$data);
        }

        // Um único parâmetro do tipo array → passa o $data inteiro (padrão legado)
        // Um único parâmetro do tipo MadRequest → injeta MadRequest com $data
        if (count($params) === 1) {
            $type = $params[0]->getType();
            if ($type instanceof \ReflectionNamedType && $type->getName() === 'array') {
                return $this->$method($data);
            }
            if ($type instanceof \ReflectionNamedType && $type->getName() === MadRequest::class) {
                return $this->$method(new MadRequest($data));
            }
        }

        // `navigate="Tela::onBaixa(row.chave)"` manda o argumento como `id`
        // (fw#548): o 1º parâmetro do método o recebe, seja qual for o nome
        // dele — `onBaixa($chave)` recebia o pedido inteiro e dava 500. Só
        // quando nenhum parâmetro se chama `id`, o nome dele não veio e ele
        // espera um valor: tipo escalar, ou sem tipo com nome que não é o do
        // pedido inteiro (`onEdit($param)` segue lendo `$param['id']`).
        $names = array_map(static fn ($p) => $p->getName(), $params);
        if (array_key_exists('id', $data) && !in_array('id', $names, true)
            && !array_key_exists($names[0], $data) && self::_takesScalar($params[0])) {
            $data[$names[0]] = $data['id'];
        }

        // Resolve cada parâmetro individualmente por nome
        $args = [];
        foreach ($params as $param) {
            $name = $param->getName();
            $type = $param->getType();

            // Injeta MadRequest automaticamente quando o tipo e MadRequest
            if ($type instanceof \ReflectionNamedType && $type->getName() === MadRequest::class) {
                $args[] = new MadRequest($data);
                continue;
            }

            if (array_key_exists($name, $data)) {
                $value = $data[$name];

                // Cast para o tipo declarado
                if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                    $args[] = $value;
                } elseif ($type instanceof \ReflectionNamedType) {
                    $args[] = match ($type->getName()) {
                        'int'    => (int)    $value,
                        'float'  => (float)  $value,
                        'string' => (string) $value,
                        'bool'   => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                        default  => $value,
                    };
                } else {
                    $args[] = $value;
                }
            } elseif ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
            } elseif ($type instanceof \ReflectionNamedType && $type->allowsNull()) {
                $args[] = null;
            } elseif ($type instanceof \ReflectionNamedType
                && in_array($type->getName(), ['int', 'float', 'string', 'bool'], true)) {
                // Faltou o valor de um parâmetro escalar obrigatório (`onOpen(int $id)`
                // aberto sem `?id=`, fw#699). O pedido inteiro não cabe nele: era o
                // TypeError com o código da tela na página de erro. É o "não
                // encontrado" de um registro que não existe.
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
            } else {
                return $this->$method($data);
            }
        }

        return $this->$method(...$args);
    }

    /**
     * Props públicas que só viajam no estado: o render as refaz e nenhuma parte
     * da tela as desenha. Mudança nelas, sozinha, não pede o redesenho da tela
     * (fw#661).
     *
     * @return list<string>
     */
    public function _stateOnlyProps(): array
    {
        return [];
    }

    /** @var array<string, array<string, bool>> classe → prop → lida numa diretiva de controle */
    private static array $_controlReads = [];

    /**
     * A view desta tela lê a propriedade numa diretiva de controle (`@if`,
     * `@elseif`, `@unless`, `@isset`, `@empty`, `@switch`, `@foreach`,
     * `@forelse`, `@for`, `@while`)? Aí trocar o valor muda o que a tela
     * mostra, e só o redesenho completo mostra — o op `bind` não alcança o
     * `@if` (fw#508).
     */
    public function _readsInControl(string $prop): bool
    {
        $cls = static::class;
        if (isset(self::$_controlReads[$cls][$prop])) {
            return self::$_controlReads[$cls][$prop];
        }
        $src = null;
        try {
            $view = $this->view();
            $name = is_array($view) ? ($view[0] ?? '') : $view;
            if (is_string($name) && $name !== '' && preg_match('/^[\w.\-:\/]+$/', $name)) {
                $src = \Mad\View\MadBlade::viewSource($name);
            }
        } catch (\Throwable $e) {
            $src = null;
        }
        $q   = preg_quote($prop, '/');
        $hit = is_string($src) && preg_match(
            '/@(?:if|elseif|unless|isset|empty|switch|foreach|forelse|for|while)\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\$(?:that->|this->)?' . $q . '\b/',
            $src
        ) === 1;

        return self::$_controlReads[$cls][$prop] = $hit;
    }

    /**
     * O parâmetro espera um valor (o id), não o pedido inteiro?
     *
     * Pública para a ação da listagem decidir do mesmo jeito para onde vai o
     * argumento de `navigate="Tela::onEdit({coluna})"` (GridAction).
     */
    public static function _takesScalar(\ReflectionParameter $p): bool
    {
        $type = $p->getType();
        if ($type === null) {
            return !in_array(strtolower($p->getName()), ['param', 'params', 'data', 'dados', 'request', 'args', 'input', 'payload'], true);
        }
        $types = $type instanceof \ReflectionUnionType ? $type->getTypes() : [$type];
        foreach ($types as $t) {
            if (!$t instanceof \ReflectionNamedType || !in_array($t->getName(), ['int', 'string', 'float', 'null'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A ação da linha de um `<mad-detail-form>` vale para ESTA linha?
     *
     * As condições do `<mad-act>` da linha (`when-*`, `display-condition`,
     * `disabled-*`) são avaliadas de novo aqui, como nas ações da linha da
     * grade (fw#240/#363): a linha que já está gravada é conferida pelo banco
     * — a que a tela entregou, sob o mesmo registro principal —, e a criada no
     * navegador, pelo que foi digitado nela. Basta uma das ações com esse
     * método valer. Ação sem condição (ou tela desenhada antes desta versão)
     * segue como antes.
     *
     * @return mixed null = pode chamar; senão, a resposta da recusa
     */
    /**
     * `deny-condition` do `<mad-btn>` (fw#636): o motivo de o botão que chama
     * `$method` ficar recusado com o registro aberto na tela. A regra
     * (`Classe::metodo` ou o nome de um método `public static` da tela) recebe
     * o registro como a ação de linha recebe a linha: os campos do formulário
     * da tela em array (com `__record` quando o registro veio do banco neste
     * pedido), ou o objeto, se ela pedir um só parâmetro tipado. Devolve
     * ?string; texto = recusado. O motivo fica anotado no estado do formulário
     * (MadForm::declareButtonDeny) para o servidor recusar a chamada forjada.
     *
     * @internal chamado pela view do framework (btn)
     */
    public function _buttonDenyReason(string $condition, string $method): string
    {
        $form   = $this->_primaryForm();
        $record = $form?->getSourceRecord();
        $row    = $form !== null ? $form->fields : [];
        if ($record !== null) {
            $row['__record'] = $record;
        }
        $fn     = \Mad\Grid\GridAction::hostCallable($condition, [static::class]);
        $reason = '';
        if (is_callable($fn)) {
            $reason = \Mad\Grid\GridAction::denyText(\Mad\Grid\GridAction::callRowCallback($fn, $record, $row));
        } else {
            \Illuminate\Support\Facades\Log::warning('MadComponent: ' . static::class . " — deny-condition \"{$condition}\" do botão de {$method} não é um método que dá para chamar; o botão fica normal.");
        }
        $form?->declareButtonDeny($method, $reason);

        return $reason;
    }

    /**
     * `visible-when` do botão decidido no SERVIDOR com os dados do registro
     * aberto (decisão do dono, 26/11/2026). O compilador só pede isto quando a
     * condição não lê campo editável da tela (MadBlade::whenServerFor).
     *
     * Os valores são os do registro como o campo de exibição os mostra ao
     * navegador (`data-mad-display-value`): booleano vira "1"/"0", lista vira
     * texto separado por vírgula, nulo vira "". Campo que o registro não tem
     * ou expressão fora do que o servidor entende dá null ("não sei"): o botão
     * sai como sempre e o navegador decide.
     *
     * Falsa: anota a recusa da ação do botão (`$method`) para a chamada forjada
     * — o mesmo caminho da deny-condition (fw#636). Verdadeira ou "não sei":
     * tira a anotação deixada por um desenho anterior, a não ser que a
     * deny-condition deste desenho tenha recusado (`$keepDeny`).
     *
     * @internal chamado pela view do framework (btn)
     */
    public function _buttonWhenVerdict(string $expr, string $method, bool $keepDeny = false): ?bool
    {
        $verdict = $this->_whenVerdictWith($expr, $this->_primaryForm());
        if ($verdict !== false && $method !== '') {
            // Verdadeira ou "não sei" agora: a anotação de um desenho anterior sai.
            $this->_primaryForm()?->declareButtonWhen($method, '');
        }

        return $verdict;
    }

    /**
     * A condição com os valores que o formulário tem agora: os do registro e,
     * numa chamada, os que a tela enviou para os campos que ela aceita. Campo
     * que não está em nenhum dos dois ou expressão fora do que o servidor
     * entende: null ("não sei").
     */
    private function _whenVerdictWith(string $expr, ?\Mad\Form\MadForm $form): ?bool
    {
        $refs = \Mad\Form\WhenCondition::fieldRefs($expr);
        if ($refs === null) {
            return null;
        }
        $data = $form !== null ? (array) $form->fields : [];
        if ($data === []) {
            $data = \Mad\Component\MadRenderContext::current();
        }
        $values = [];
        foreach ($refs as $name) {
            if (array_key_exists($name, $data)) {
                $values[$name] = self::_whenText($data[$name]);
            }
        }

        return \Mad\Form\WhenCondition::evaluate($expr, $values);
    }

    /** Botões que o desenho deu como falsos e esperam o fim do render (ver _applyWhenHides). @var array<string, array{0:string,1:string,2:list<string>}> */
    private array $_whenPending = [];

    /**
     * O botão saiu falso com o registro: o desenho o marca e a decisão fica
     * para quando a tela INTEIRA estiver pronta (inclusive o que veio de outro
     * arquivo, include ou parte desenhada em PHP) — só então dá para ter
     * certeza de que nenhum campo da condição é editável.
     *
     * @internal chamado pela view do framework (btn)
     * @return string a marca que envolve o botão no HTML
     */
    public function _deferWhenHide(string $expr, string $method): string
    {
        $token = 'v' . bin2hex(random_bytes(6));
        $this->_whenPending[$token] = [$expr, $method, \Mad\Form\WhenCondition::fieldRefs($expr) ?? []];

        return $token;
    }

    /**
     * Fecha a decisão dos botões marcados por _deferWhenHide() com o HTML final
     * da tela: algum campo da condição é editável (input/select/textarea com o
     * nome, `data-mad-model`) → o botão fica e o navegador decide; nenhum → o
     * botão sai do HTML e a ação dele fica anotada para a reavaliação na
     * chamada. Na dúvida (marca que não fecha) o botão fica.
     *
     * @internal chamado por quem entrega o HTML (abertura, redesenho)
     */
    public function _applyWhenHides(string $html): string
    {
        if ($this->_whenPending === []) {
            return $html;
        }
        $pending = $this->_whenPending;
        $this->_whenPending = [];
        $editable = self::_editableNamesIn($html);
        $form = $this->_primaryForm();
        foreach ($pending as $token => [$expr, $method, $refs]) {
            $open  = '<!--mad-vw:' . $token . '-->';
            $close = '<!--/mad-vw:' . $token . '-->';
            $a = strpos($html, $open);
            $b = $a === false ? false : strpos($html, $close, $a);
            if ($a === false || $b === false) {
                $html = str_replace([$open, $close], '', $html);
                continue;
            }
            $certain = $refs !== [];
            foreach ($refs as $name) {
                if (isset($editable[$name])) {
                    $certain = false;
                    break;
                }
            }
            if ($certain) {
                $html = substr($html, 0, $a) . substr($html, $b + strlen($close));
                $form?->declareButtonWhen($method, $expr);
            } else {
                $inner = substr($html, $a + strlen($open), $b - $a - strlen($open));
                $html  = substr($html, 0, $a) . $inner . substr($html, $b + strlen($close));
                $form?->declareButtonWhen($method, '');
            }
        }

        return $html;
    }

    /** Nomes que o HTML entrega como campo editável. @return array<string, true> */
    private static function _editableNamesIn(string $html): array
    {
        $out = [];
        if (preg_match_all('/<(?:input|select|textarea)\b[^>]*?\bname\s*=\s*["\']([^"\']+)["\']/i', $html, $m)) {
            foreach ($m[1] as $name) {
                $out[(string) preg_replace('/\[.*$/', '', $name)] = true;
            }
        }
        if (preg_match_all('/\b(?:data-mad-model(?:-live)?|mad:model(?:\.[a-z]+)*|x-model(?:\.[a-z]+)*)\s*=\s*["\']([A-Za-z_][A-Za-z0-9_]*)/i', $html, $m)) {
            foreach ($m[1] as $name) {
                $out[$name] = true;
            }
        }

        return $out;
    }

    /** O valor como o campo de exibição o entrega ao navegador (display-field, `_whenValue`). */
    private static function _whenText(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value)) {
            return implode(',', array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', array_filter($value, 'is_scalar')));
        }
        if (is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return '';
    }

    /** Recusa a chamada de `$method` quando o botão dele saiu recusado pela deny-condition (fw#636). */
    protected function _buttonDenyRefusal(string $method): mixed
    {
        foreach (get_object_vars($this) as $form) {
            if (!$form instanceof \Mad\Form\MadForm) {
                continue;
            }
            $reason = $form->buttonDenyFor($method);
            if ($reason !== '') {
                return \Mad\Ui\MadToast::warning(mad_t('mad.error.action_denied', ['reason' => $reason]));
            }
            // `visible-when` que o servidor decidiu falso (decisão do dono,
            // 26/11/2026): reavalia com os valores da tela AGORA — os do
            // registro e os enviados para campos que a tela aceita. Só recusa
            // se continuar falsa; "não sei" deixa passar.
            $when = $form->buttonWhenFor($method);
            if ($when !== '' && $this->_whenVerdictWith($when, $form) === false) {
                return \Mad\Ui\MadToast::warning(mad_t('mad.error.action_denied', ['reason' => mad_t('mad.error.when_false')]));
            }
        }

        return null;
    }

    /**
     * "Visível para" (fórum #526) das ações de linha dos Detail Forms desta
     * tela: o método que alguma ação anotada chama, sem nenhuma que o usuário
     * logado receba, é recusado — o botão nem foi desenhado para ele, e a
     * requisição montada à mão não roda. Sem ação anotada com o método, nada
     * muda aqui.
     *
     * @return mixed null = pode chamar; senão, a resposta da recusa
     */
    protected function _detailAudienceRefusal(string $method): mixed
    {
        $restricted = false;
        foreach (get_object_vars($this) as $form) {
            if (!$form instanceof \Mad\Form\MadForm) {
                continue;
            }
            foreach ($form->detailActionsCalling($method) as $entry) {
                foreach ($entry['a'] as $cfg) {
                    if (!is_array($cfg)) {
                        continue;
                    }
                    $act = \Mad\Grid\MadDataGrid::_actFromConfig(['method' => $method] + $cfg);
                    if ($act === null) {
                        continue;
                    }
                    if ($act->audienceAllows()) {
                        return null;
                    }
                    $restricted = true;
                }
            }
        }
        if (!$restricted) {
            return null;
        }

        \Illuminate\Support\Facades\Log::warning(
            'MadComponent: ' . static::class . '::' . preg_replace('/[^A-Za-z0-9_]/', '?', substr($method, 0, 64))
            . ' recusado — "Visível para" da ação do Detail Form não inclui o usuario ' . self::_logUser() . '.'
        );

        return \Mad\Ui\MadToast::warning(mad_t('mad.error.action_not_yours'));
    }

    protected function _detailRowActionRefusal(string $method, array $row): mixed
    {
        $verdict = null;
        $denied  = '';   // motivo da deny-condition, quando foi ela que recusou (fw#636)
        foreach (get_object_vars($this) as $form) {
            if (!$form instanceof \Mad\Form\MadForm) {
                continue;
            }
            foreach ($form->detailActionsCalling($method) as $name => $entry) {
                $v = $this->_detailRowActionVerdict($form, $name, $entry, $method, $row, $denied);
                if ($v === '') {
                    return null;
                }
                $verdict ??= $v;
            }
        }
        if ($verdict === null) {
            return null;
        }

        $id = $row['id'] ?? ($row['__id'] ?? '');
        \Illuminate\Support\Facades\Log::warning(
            'MadComponent: ' . static::class . '::' . preg_replace('/[^A-Za-z0-9_]/', '?', substr($method, 0, 64))
            . ' recusado — ' . ($verdict === 'refused' ? 'a condição do <mad-act> não vale para' : 'o Detail Form não mostra')
            . ' a linha ' . preg_replace('/[^A-Za-z0-9_\-.:]/', '?', substr(is_scalar($id) ? (string) $id : '', 0, 64))
            . ' (usuario ' . self::_logUser() . ').'
        );

        if ($verdict === 'refused' && $denied !== '') {
            return \Mad\Ui\MadToast::warning(mad_t('mad.error.action_denied', ['reason' => $denied]));
        }

        return \Mad\Ui\MadToast::warning(mad_t($verdict === 'refused' ? 'mad.error.action_refused' : 'mad.error.action_gone'));
    }

    /**
     * @param array{a: list<array<string,mixed>>, m: string, f: string} $entry
     * @param string $denied recebe o motivo da `deny-condition` da ação que
     *                       apareceu recusada na linha (fw#636), se ainda vazio
     * @return string '' = vale; 'refused' = a condição não vale; 'gone' = linha que o detalhe não mostra
     */
    private function _detailRowActionVerdict(\Mad\Form\MadForm $form, string $name, array $entry, string $method, array $row, string &$denied = ''): string
    {
        $hosts = [static::class];
        $acts  = [];
        foreach ($entry['a'] as $cfg) {
            if (is_array($cfg)) {
                $acts[] = \Mad\Grid\MadDataGrid::_actFromConfig(['method' => $method] + $cfg)?->resolveIn(...$hosts);
            }
        }
        // Ação só com "Visível para" (fórum #526), liberada para o usuário: vale
        // em qualquer linha, sem procurar o registro.
        foreach ($acts as $act) {
            if ($act !== null && !$act->hasRowConditions() && $act->audienceAllows()) {
                return '';
            }
        }
        $allows = static function (array $data) use ($acts, &$denied): bool {
            foreach ($acts as $act) {
                if ($act === null || !$act->isVisible($data)) {
                    continue;
                }
                if (!$act->isDisabled($data)) {
                    return true;
                }
                if ($denied === '') {
                    $denied = $act->denyReason($data);
                }
            }

            return false;
        };

        // Sem Model, as linhas só existem no formulário: vale o que veio.
        if ($entry['m'] === '') {
            return $allows($row) ? '' : 'refused';
        }
        try {
            $cls = \Mad\Form\ModelOptionsLoader::resolveModelClass($entry['m']);
            $pk  = (string) (new $cls())->getKeyName();
            // A chave da linha: a que a tela anotou para o __id que ela entregou;
            // sem ela, a que a linha traz. Sem nenhuma, é linha nova.
            $rowId = is_scalar($row['__id'] ?? null) ? (string) $row['__id'] : '';
            $key   = $rowId !== '' ? $form->knownRowKey($name, $rowId) : null;
            if ($key === null && is_scalar($row[$pk] ?? null) && (string) $row[$pk] !== '') {
                $key = $row[$pk];
            }
            if ($key === null) {
                return $allows($row) ? '' : 'refused';
            }
            $q = $cls::query()->whereKey($key);
            if ($entry['f'] !== '') {
                $parent = $form->knownParent($name);
                if ($parent === null) {
                    return 'gone';
                }
                $q->where($entry['f'], '=', $parent);
            }
            $record = $q->first();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('MadComponent: ' . static::class . ' — não deu para conferir a condição da ação na linha do detalhe ' . $name . ': ' . substr($e->getMessage(), 0, 200));

            return '';
        }
        if ($record === null) {
            return 'gone';
        }
        $data = method_exists($record, 'toArray') ? (array) $record->toArray() : get_object_vars($record);
        $data['__record'] = $record;

        return $allows($data) ? '' : 'refused';
    }

    /** Verifica se uma propriedade é pública e de instância. */
    private function _isPublicProp(string $name): bool
    {
        return in_array($name, $this->_getPublicPropNames(), true);
    }

    /** Verifica se uma prop pública está inicializada (seguro para typed props). */
    private function _isInitialized(string $name): bool
    {
        if (!property_exists($this, $name)) return false;
        return (new \ReflectionProperty($this, $name))->isInitialized($this);
    }

    public function onShow(): void
    {

    }

    // ── ORM / tree helpers (reusáveis por forms com PK slug e hierarquia) ──

    /**
     * Gera um ID único (slug) para um model cuja PK é texto/slug.
     * Deriva o slug de `$text` (lowercase, não-alfanum → "_") e sufixa
     * `_2`, `_3`… até achar um valor livre.
     *
     * Faz query no model para checar unicidade (Eloquent; sem transação obrigatória).
     *
     * @param class-string $modelClass  Ex.: 'GanttTask'
     * @param string       $text        Texto base (ex.: nome da tarefa)
     * @param string       $field       Coluna a checar unicidade (default PK 'id')
     */
    protected function generateUniqueId(string $modelClass, string $text, string $field = 'id'): string
    {
        $base = preg_replace('/[^a-z0-9]+/i', '_', strtolower(trim($text)));
        $base = trim((string) $base, '_') ?: 'item';
        $candidate = $base;
        $n = 1;
        while ($modelClass::where($field, '=', $candidate)->first()) {
            $candidate = $base . '_' . (++$n);
        }
        return $candidate;
    }

    /**
     * Coleta os IDs de todos os descendentes (recursivo) numa árvore
     * self-referenciada por `$parentField`. Útil para cascade delete.
     *
     * Faz queries no model (Eloquent); envolva numa transação se a deleção for atômica.
     *
     * @param class-string    $modelClass   Ex.: 'GanttTask'
     * @param string|int      $rootId       ID raiz
     * @param string          $parentField  Coluna FK pro pai (ex.: 'parent_id')
     * @param bool            $includeRoot  Inclui o próprio root no resultado
     * @return string[]                     Lista de IDs (root + descendentes)
     */
    protected function collectDescendantIds(string $modelClass, string|int $rootId, string $parentField, bool $includeRoot = true): array
    {
        $out   = $includeRoot ? [(string) $rootId] : [];
        $stack = [(string) $rootId];
        while ($stack) {
            $cur  = array_pop($stack);
            $kids = $modelClass::where($parentField, '=', $cur)->get();
            foreach ($kids as $k) {
                $out[]   = (string) $k->id;
                $stack[] = (string) $k->id;
            }
        }
        return $out;
    }
}
