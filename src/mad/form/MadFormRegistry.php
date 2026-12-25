<?php
namespace Mad\Form;
use Mad\Http\MadStateCrypt;
use Mad\Registry\MadVarRegistry;


/**
 * MadFormRegistry — Registro de campos de formulário para processamento estático.
 *
 * Durante o render do blade, cada componente de campo chama register().
 * Ao final do form, <mad-form-token> chama token() e emite um input hidden
 * com o schema criptografado.
 *
 * No controller, o método static onSave() usa fromRequest() para decodificar
 * o schema sem construir o formulário — ganho de performance significativo.
 *
 * Uso no controller:
 *   public static function onSave()
 *   {
 *       $schema = MadFormRegistry::fromRequest();
 *       $data   = MadFormRegistry::filterData($_POST, $schema);
 *       $errors = MadFormRegistry::validate($data, $schema);
 *       if ($errors) { ... }
 *       MadFormRegistry::fill($model, $data, $schema);
 *   }
 */
class MadFormRegistry
{
    /** @var array[] Campos registrados durante o render atual */
    private static array $fields = [];

    /** @var array[] Detail-forms registrados durante o render atual */
    private static array $detailForms = [];

    /** @var array[] Field-lists registrados durante o render atual: name => [field1, field2, ...] */
    private static array $fieldLists = [];

    /**
     * Colunas de arquivo (file/multifile) por detail (field-list ou detail-form).
     * Permite que o auto-save persista uploads por-linha vindos de
     * $_FILES['mad_fl_files'][detail__rowId__field].
     *
     *   ['anexos' => ['arquivo' => ['storage'=>'disk','folder'=>'uploads','fileName'=>'prefix','nameColumn'=>'arquivo_nome','multi'=>false]]]
     */
    private static array $detailFileColumns = [];

    /**
     * Capturas abertas (pilha): cada uma recebe os campos registrados enquanto
     * está aberta. O `<mad-db-blocks>` captura os campos do próprio formulário
     * de inclusão — o form do bloco posta sozinho, e o schema da tela não
     * descreve esses campos (ver beginCapture()).
     *
     * @var list<array<string, array>>
     */
    private static array $captures = [];

    /**
     * De onde sai o TEXTO do valor de um campo de busca no banco (Model, chave
     * e display), por nome do campo. Só no servidor, durante o render: nunca
     * vai para o estado nem para o formulário `__mad_form`. O `<mad-detail-form>`
     * usa para mostrar, ao editar uma linha, o texto do valor que ela já tem
     * (ver DetailRowLabels).
     *
     * @var array<string, array{model: string, key: string, display: string}>
     */
    private static array $labelSources = [];

    /**
     * "Visível para" (#346): regras de cada campo de bloco restrito desenhado
     * nesta requisição, negado ou não — `[nome => [chave => ['g' => grupos, 'u' => logins]]]`
     * (bloco restrito dentro de outro: as duas regras, e TODAS têm de deixar).
     * Vai no token cifrado: o Salvar reavalia para o usuário LOGADO, e o token
     * de quem pode ver, reaproveitado por quem não pode, não reabre o campo.
     */
    private static array $guards = [];

    /**
     * Fórum #403: quantos `<mad-detail-fields>` estão abertos agora, e os
     * nomes que só os campos de LINHA (de dentro deles) registraram. Um campo
     * da linha com o mesmo nome de um campo da tela (o "Celular" do contato e
     * o "Celular" da pessoa) não troca as props do da tela.
     */
    private static int $editorDepth = 0;

    /** @var array<string, true> */
    private static array $editorOnly = [];

    /** @var string Chave secreta para AES-256-CBC */
    private static string $secret = '';

    // ── Configuração ──────────────────────────────────────────────────────────

    /**
     * Define a chave de criptografia.
     * Se não chamado, usa APP_KEY do ambiente ou um fallback fixo.
     */
    public static function setSecret(string $secret): void
    {
        self::$secret = $secret;
    }

    public static function getSecret(): string
    {
        if (self::$secret) {
            return self::$secret;
        }

        // 1) Fonte canônica: APP_KEY resolvido pelo Laravel (config('app.key')).
        //    AUTORITATIVO mesmo sob `php artisan config:cache` — cenário em que
        //    getenv('APP_KEY')/$_ENV ficam VAZIOS (o Dotenv não é recarregado).
        //    Usa a string crua (inclui prefixo base64:) para preservar a validade
        //    dos tokens já emitidos em deploys sem config:cache.
        $appKey = self::resolveAppKey();
        if ($appKey !== '') {
            return $appKey;
        }

        // 2) secret_key explícito em config/mad.php ([general] ou raiz).
        $ini = function_exists('mad_app_config') ? mad_app_config() : [];
        if (is_array($ini) && $ini) {
            $secret = $ini['secret_key'] ?? ($ini['general']['secret_key'] ?? '');
            if (is_string($secret) && $secret !== '') {
                return $secret;
            }
        }

        // 3) Seed do projeto — SOMENTE se for uma seed real. Rejeita os defaults
        //    públicos embarcados no template (a derivação com eles é adivinhável).
        $seed = is_array($ini) ? ($ini['general']['seed'] ?? ($ini['seed'] ?? '')) : '';
        $weakSeeds = ['', 's8dkld83kf73kf094', 'spike-dev-seed', 'spike-dev-token', 'spike-dev-rest-key'];
        if (is_string($seed) && !in_array($seed, $weakSeeds, true)) {
            $appName = defined('APPLICATION_NAME') ? APPLICATION_NAME : '';
            return hash('sha256', 'mad-state:' . $seed . ':' . $appName . ':' . __FILE__);
        }

        // 4) Nenhum segredo forte disponível. FAIL-CLOSED por padrão.
        //
        //    ALLOWLIST de ambientes de desenvolvimento, nunca denylist de
        //    produção. A denylist anterior (`in_array($env, ['production',
        //    'staging'])`) só reconhecia essas DUAS strings exatas: ambiente
        //    vazio — o que `config:cache` gerado com env vazia produz, e o que
        //    `APP_ENV=` sem valor produz, porque `env('APP_ENV','production')`
        //    devolve '' e não o default — mais 'prod', 'homolog', 'qa' e até
        //    'PRODUCTION' passavam batido e recebiam a chave fallback PÚBLICA,
        //    em silêncio.
        //
        //    Com chave pública o `mad_state` deixa de ser autenticado: quem lê
        //    o código do framework emite state válido, e com ele caem juntas a
        //    allowlist de escrita da grid (onInlineSave), a whitelist do ORDER
        //    BY (_isSortableField) e a de filtro (_declaredFilter) — todas
        //    confiam no state por ele ser inforjável. Abortar é mais seguro que
        //    operar comprometido.
        $envRaw = self::currentEnv();
        $env    = strtolower(trim($envRaw));

        if (!in_array($env, ['local', 'development', 'dev', 'testing', 'test'], true)) {
            throw new \RuntimeException(
                'MadFormRegistry: nenhuma chave de criptografia segura configurada (ambiente "'
                . ($envRaw !== '' ? $envRaw : '(vazio)') . '"). Defina APP_KEY '
                . '(php artisan key:generate) ou general.secret_key em config/mad.php. '
                . 'Recusando operar com chave fallback.'
            );
        }

        // 5) local/dev/testing: fallback fixo com aviso alto.
        if (function_exists('error_log')) {
            error_log('[MadFormRegistry] AVISO: usando chave de criptografia fallback (dev/local). '
                . 'Defina APP_KEY ou general.secret_key ANTES de ir a produção.');
        }
        return 'mad-form-registry-default-key-2024';
    }

    /**
     * Resolve o APP_KEY de forma segura a config:cache: prefere config('app.key')
     * (autoritativo quando o Dotenv não está carregado) e cai para o ambiente.
     * Retorna a string CRUA (mantém prefixo base64:) — igual ao valor usado
     * historicamente, para não invalidar tokens já emitidos.
     */
    private static function resolveAppKey(): string
    {
        if (function_exists('config')) {
            $key = (string) (config('app.key') ?? '');
            if ($key !== '') {
                return $key;
            }
        }
        $key = getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? '');
        return (string) $key;
    }

    /** Ambiente atual (config('app.env') → APP_ENV do ambiente). */
    private static function currentEnv(): string
    {
        if (function_exists('config')) {
            $env = (string) (config('app.env') ?? '');
            if ($env !== '') {
                return $env;
            }
        }
        return (string) (getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? ''));
    }

    // ── Ciclo de vida do render ───────────────────────────────────────────────

    /**
     * Limpa o registro. Chamar antes de renderizar o formulário.
     * Normalmente não precisa ser chamado manualmente — <mad-form-token>
     * gerencia isso automaticamente.
     */
    public static function reset(): void
    {
        self::$fields            = [];
        self::$detailForms       = [];
        self::$fieldLists        = [];
        self::$detailFileColumns = [];
        self::$captures          = [];
        self::$labelSources      = [];
        self::$guards            = [];
        self::$editorDepth       = 0;
        self::$editorOnly        = [];
        self::$pendingFormulas   = [];
        self::$pendingRelCombos  = [];
        self::$pendingExprCombos = [];
        self::$comboSources      = [];
    }

    /**
     * Fórmulas com função de data dos campos (fórum #440), à espera do
     * register() do campo — o Blade compilado anuncia a fórmula ao montar os
     * parâmetros, antes de o campo se desenhar.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $pendingFormulas = [];

    /**
     * O campo `$name` calcula (`compute`) ou preenche (`fill-when` +
     * `fill-value`) com uma função de data: a fórmula vai no estado cifrado do
     * formulário (props `formula`), e o Salvar refaz a conta no servidor
     * (MadForm::_applyDateFormulas). Só o que o Blade da TELA escreveu — o
     * navegador nunca manda fórmula.
     *
     * @internal chamado pelo Blade compilado (MadBlade::parseParams)
     *
     * @param array{compute?: string, fillWhen?: string, fillValue?: string, fillSession?: string, fillOverwrite?: bool} $meta
     */
    public static function formula(string $name, array $meta): bool
    {
        if ($name !== '' && $meta !== []) {
            self::$pendingFormulas[$name] = $meta;
            // Valor da sessão (fórum #468): também no estado cifrado do
            // FORMULÁRIO da tela, que toda ação traz — o token o navegador
            // poderia deixar de mandar. O campo do editor de um Detail Form é
            // da linha: vai pelo detail-form (declareDetailSessionFills).
            if (isset($meta['fillSession']) && self::$editorDepth === 0) {
                foreach (self::screenForms() as $form) {
                    $form->declareSessionFill($name, $meta);
                }
            }
        }

        return true;
    }

    /**
     * Anota de onde sai o texto do valor do campo `$name` (Model, chave e
     * display). Chamado pelos campos de busca no banco (`<mad-dbunique-search-field>`,
     * `<mad-dbmulti-search-field>`), que só carregam a opção do valor salvo
     * quando ele vem do registro: no editor do `<mad-detail-form>` o valor
     * chega depois, da linha, e sem isto o campo mostrava a chave.
     *
     * @internal chamado pelas views dos campos
     */
    public static function labelSource(string $name, string $model, string $key, string $display): void
    {
        if ($name === '' || $model === '' || $key === '' || $display === '') {
            return;
        }
        self::$labelSources[$name] = ['model' => $model, 'key' => $key, 'display' => $display];
    }

    /**
     * Origem do texto anotada para `$name` (ver labelSource()), ou null.
     *
     * @return array{model: string, key: string, display: string}|null
     */
    public static function labelSourceOf(string $name): ?array
    {
        return self::$labelSources[$name] ?? null;
    }

    /**
     * Começa a anotar os campos registrados a partir daqui (aninhável). O
     * `<mad-db-blocks>` abre uma captura em volta do `<mad-db-blocks-form>` e
     * guarda o schema no state do bloco: data, número e escolha do item são
     * convertidos como no formulário da tela, esteja o bloco dentro ou fora de
     * um `<mad-form>`.
     *
     * @internal chamado pelo código compilado do `<mad-db-blocks>`
     */
    public static function beginCapture(): void
    {
        self::$captures[] = [];
    }

    /**
     * Fecha a captura mais recente e devolve `nome => props` dos campos
     * registrados nela.
     *
     * @internal
     * @return array<string, array>
     */
    public static function endCapture(): array
    {
        return array_pop(self::$captures) ?? [];
    }

    /**
     * Registra um campo durante o render do componente.
     *
     * @param string $name     Nome do campo (atributo name do input)
     * @param string $type     Tipo do componente: input, select, textarea, switch, etc.
     * @param array  $props    Propriedades relevantes: required, maxlength, min, max, etc.
     */
    public static function register(string $name, string $type, array $props = []): void
    {
        if (!$name) {
            return;
        }
        // De onde saem as opções de uma seleção múltipla sobre tabela (Model e
        // coluna-chave): é da TELA, vai só para o estado cifrado — nunca para o
        // formulário `__mad_form`, que o navegador devolve (ver mais abaixo).
        $optionsSource = is_array($props['optionsSource'] ?? null) ? $props['optionsSource'] : [];
        unset($props['optionsSource']);
        // Combo de Model lido por `{combo->campo}` numa fórmula (fórum #440): o
        // Model e a chave vão com a FÓRMULA que o lê (token()), não com o campo.
        if (!empty($optionsSource['model']) && !empty($optionsSource['one'])) {
            self::$comboSources[$name] = [
                'model' => (string) $optionsSource['model'],
                'key'   => (string) ($optionsSource['key'] ?? '') ?: 'id',
            ];
        }

        // Remove props sem valor para manter o token enxuto
        $props = array_filter($props, fn($v) => $v !== '' && $v !== null && $v !== false);

        // Fórmula com função de data anunciada pelo Blade deste campo (fórum #440).
        if (isset(self::$pendingFormulas[$name])) {
            $props['formula'] = self::$pendingFormulas[$name];
            unset(self::$pendingFormulas[$name]);
        }

        $entry = array_merge(['type' => $type], $props);
        // Fórum #403: campo da LINHA de um detalhe (dentro de
        // `<mad-detail-fields>`) com o mesmo nome de um campo da tela não troca
        // as props do campo da tela. O "Celular" do contato (sem máscara)
        // apagava a máscara e o "Remover máscara ao salvar" do "Celular" da
        // pessoa: o Salvar conferia "(11) 3456-7890" (14) contra a coluna de
        // 11 e recusava. A linha do detalhe tem as colunas dela à parte
        // (registerDetailForm). Campo da tela desenhado DEPOIS continua
        // trocando o da linha, como sempre.
        if (self::$editorDepth > 0) {
            if (!isset(self::$fields[$name]) || isset(self::$editorOnly[$name])) {
                self::$fields[$name]     = $entry;
                self::$editorOnly[$name] = true;
            }
        } else {
            self::$fields[$name] = $entry;
            unset(self::$editorOnly[$name]);
        }
        foreach (array_keys(self::$captures) as $i) {
            self::$captures[$i][$name] = $entry;
        }

        // O formulário da tela fica sabendo que TEM este campo: é o que ele
        // aceita do navegador (MadForm::takesFromBrowser). O tipo vai junto: o
        // conteúdo de um Editor HTML é limpo pelo que a tela declarou, sem
        // depender do token (MadForm::cleanFromBrowser).
        // E fica sabendo ONDE o campo grava fora da coluna do registro (tabela
        // e chave estrangeira do Upload em outra tabela, tabela de ligação,
        // pasta): o formulário `__mad_form` é o navegador quem devolve, e o
        // Salvar só grava o campo descrito como a tela o desenhou
        // (MadForm::declareWrites).
        // E de que Model saem as opções de uma seleção múltipla sobre tabela: a
        // marca nova é conferida nessa consulta (MadForm::declareOptionsSource).
        foreach (self::screenForms() as $form) {
            $form->declareField($name, $type);
            $form->declareWrites($name, $entry);
            $form->declareOptionsSource($name, $optionsSource, (string) ($entry['separator'] ?? ''));
        }

        // Registra no VarRegistry para auto-bind de escalares
        MadVarRegistry::register($name, 'val');
    }

    /**
     * As chaves das opções que um campo de seleção múltipla com consulta
     * própria (`:query`) carregou ao ser desenhado — depois do register(), que
     * acontece antes de a consulta rodar. O Salvar só aceita marca nova que
     * esteja entre elas (MadForm::declareOptionsSource). Vai só para o estado
     * da tela, nunca para o formulário `__mad_form`.
     *
     * @internal chamado pelas views dos campos
     *
     * @param array<int|string,mixed> $keys
     */
    public static function offered(string $name, array $keys): void
    {
        if ($name === '') {
            return;
        }
        foreach (self::screenForms() as $form) {
            $form->declareOptionsSource($name, ['offered' => array_values($keys)], (string) (self::$fields[$name]['separator'] ?? ''));
        }
    }

    // ── A tela que está declarando ────────────────────────────────────────────

    /** Tela cuja ação está rodando nesta requisição do wire (fora do render não há MadRenderContext). */
    private static ?\WeakReference $acting = null;

    /**
     * A tela desta requisição do wire. O campo `<mad-*>`, a lista e o diálogo
     * que a AÇÃO desenha (um trecho devolvido por `->html()`, um MadConfirm
     * com campos) são declarados no formulário dela — fora do render o
     * MadRenderContext está vazio.
     *
     * Referência fraca: não segura a tela viva depois da requisição (worker de
     * longa duração).
     *
     * @internal chamado por MadComponentHandler::process()
     */
    public static function actingComponent(?object $component): void
    {
        self::$acting = $component !== null ? \WeakReference::create($component) : null;
    }

    /**
     * Formulários da tela que está desenhando — ou, fora de um render, da
     * tela cuja ação está rodando.
     *
     * @return list<MadForm>
     */
    /**
     * "Visível para" (fórum #346): o bloco destes campos não foi desenhado para
     * o usuário (ramo `else` do `if` que o MadBlade põe em volta). Os
     * formulários da tela anotam a regra e passam a recusá-los no Salvar.
     *
     * @param  list<string>  $names
     * @param  list<string>  $groups
     * @param  list<string>  $users
     */
    public static function denyFields(array $names, array|string $groups, array|string $users): void
    {
        self::restrictFields($names, $groups, $users, true);
    }

    /**
     * Ramo `if` (o usuário vê o bloco): só anota a regra dos campos, que vai no
     * token e no estado da tela para o Salvar reavaliar — o token ou o estado
     * desta tela, levados para a sessão de quem não vê, não liberam o campo.
     *
     * @param  list<string>  $names
     */
    public static function guardFields(array $names, array|string $groups, array|string $users): void
    {
        self::restrictFields($names, $groups, $users, false);
    }

    /**
     * "Somente leitura para" (fórum #496): o campo `$name` fica travado para
     * os grupos/logins da regra. Anota a regra nos formulários da tela (vai no
     * estado cifrado; o Salvar a reavalia para o usuário LOGADO) e devolve se o
     * usuário logado está travado agora — vira o `disabled` do campo.
     *
     * `$default` é o "Valor padrão" literal da tag: no cadastro novo, é o único
     * valor que o travado consegue gravar.
     *
     * Campo do editor de um Detail Form (linha) não trava: a regra é do
     * formulário da tela.
     *
     * Travado, a tela que desenha o campo fica sabendo antes de o campo ler o
     * valor: no bloco de filtros de uma listagem, o filtro volta ao valor que a
     * tela deu (fórum #520, 5.388.5).
     *
     * @internal chamado pelo Blade compilado (VisibleForCompiler)
     *
     * @param  list<string>|string  $groups
     * @param  list<string>|string  $users
     */
    public static function readonlyFor(string $name, array|string $groups, array|string $users, ?string $default = null): bool
    {
        $groups = array_values(is_array($groups) ? $groups : \Mad\Security\VisibleFor::parse($groups));
        $users  = array_values(is_array($users) ? $users : \Mad\Security\VisibleFor::parse($users));
        if ($name === '' || ($groups === [] && $users === []) || self::$editorDepth > 0) {
            return false;
        }
        foreach (self::screenForms() as $form) {
            $form->restrictEdit($name, $groups, $users, $default);
        }

        $locked = \Mad\Security\ReadonlyFor::locks($groups, $users);
        // Campo do bloco de filtros de uma listagem: o valor que o link, o
        // filtro lembrado ou a visão salva puseram na abertura não vale para o
        // travado — volta o da tela (MadDataGrid::_filterFieldLocked).
        $host = \Mad\Component\MadRenderContext::getComponent();
        if ($locked && $host !== null && method_exists($host, '_filterFieldLocked')) {
            $host->_filterFieldLocked($name);
        }

        return $locked;
    }

    private static function restrictFields(array $names, array|string $groups, array|string $users, bool $denied): void
    {
        $groups = array_values(is_array($groups) ? $groups : \Mad\Security\VisibleFor::parse($groups));
        $users  = array_values(is_array($users) ? $users : \Mad\Security\VisibleFor::parse($users));
        foreach ($names as $name) {
            $name = (string) $name;
            if ($name === '') {
                continue;
            }
            $rule = ['g' => $groups, 'u' => $users];
            self::$guards[$name][md5(serialize($rule))] = $rule;
            if ($denied) {
                unset(self::$fields[$name], self::$fieldLists[$name], self::$detailForms[$name]);
            }
        }
        foreach (self::screenForms() as $form) {
            $form->restrictFields($names, $groups, $users, $denied);
        }
    }

    /**
     * Tira do schema (decifrado do token) os campos de bloco restrito que o
     * usuário logado não vê.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function withoutDenied(array $schema, mixed $guards): array
    {
        if (!is_array($guards) || $guards === []) {
            return $schema;
        }
        foreach ($guards as $name => $rules) {
            if (\Mad\Security\VisibleFor::allowsAll($rules)) {
                continue;
            }
            unset($schema[$name], self::$fieldLists[$name], self::$detailForms[$name], self::$detailFileColumns[$name]);
        }

        return $schema;
    }

    private static function screenForms(): array
    {
        $component = \Mad\Component\MadRenderContext::getComponent() ?? self::$acting?->get();
        if (!is_object($component)) {
            return [];
        }

        $forms = [];
        // Fora do escopo da classe: só as propriedades públicas já inicializadas.
        foreach (get_object_vars($component) as $value) {
            if ($value instanceof MadForm) {
                $forms[] = $value;
            }
        }

        return $forms;
    }

    /**
     * A tela que está desenhando — ou, fora de um render, a tela cuja ação
     * está rodando nesta requisição. Null fora de uma requisição de tela.
     *
     * @internal
     */
    public static function actingScreen(): ?object
    {
        $component = \Mad\Component\MadRenderContext::getComponent() ?? self::$acting?->get();

        return is_object($component) ? $component : null;
    }

    /**
     * A tag do campo `$name` traz a âncora do gerador (`data-mad-entity-id`):
     * a plataforma o criou para uma coluna da tabela `$entity`. É por ela que
     * o Salvar recusa o campo gerado cujo nome deixou de ser coluna, em vez de
     * descartar o valor — ver MadForm::_fieldsWithoutColumn().
     *
     * Devolve true para poder ser usado como valor de prop no Blade compilado.
     *
     * @internal chamado pelo Blade compilado (MadBladeCompiler::parseParams)
     */
    public static function anchored(string $name, int $entity): bool
    {
        foreach (self::screenForms() as $form) {
            $form->declareColumnField($name, $entity);
        }

        return true;
    }

    /**
     * O campo tem `readonly` ou `disabled` na tag (fórum #461): o usuário não
     * digita nele. O valor que o navegador devolve veio de `fill`/`compute`, e
     * o Salvar não avisa "Valor não gravado" quando ele não é coluna — ver
     * MadForm::lockedByTag().
     *
     * @internal chamado pelo Blade compilado (MadBladeCompiler::parseParams)
     */
    public static function lockedByTag(string $name): bool
    {
        if ($name !== '') {
            foreach (self::screenForms() as $form) {
                $form->lockedByTag($name);
            }
        }

        return true;
    }

    /**
     * Campos SÓ DE TELA, pelo que o Blade diz: o atributo `screen-only` da tag
     * e os campos que uma condição `*-when` usa. O valor deles não é do
     * registro — ver MadForm::screenOnly().
     *
     * @internal chamado pelo Blade compilado (MadBladeCompiler::parseParams)
     *
     * @param string|list<string> $names
     */
    public static function screenOnly(string|array $names): bool
    {
        $names = array_values(array_filter(array_map('strval', (array) $names), static fn ($n) => $n !== ''));
        if ($names) {
            foreach (self::screenForms() as $form) {
                $form->screenOnly(...$names);
            }
        }

        return true;
    }

    /**
     * Um campo que o CÓDIGO da tela está oferecendo ao navegador fora de uma
     * tag `<mad-*>` — o campo de um diálogo (MadConfirm::field).
     *
     * @internal
     */
    public static function declareScreenField(string $name): void
    {
        foreach (self::screenForms() as $form) {
            $form->declareField($name);
        }
    }

    /**
     * O `<mad-detail-fields>` de `$name` começa a ser desenhado: os campos
     * registrados até o fim dele são colunas da LINHA — o formulário da tela
     * não os toma por campos do registro principal.
     *
     * @internal chamado pelo Blade do detail-form
     */
    public static function beginDetailEditor(string $name): void
    {
        self::$editorDepth++;
        foreach (self::screenForms() as $form) {
            $form->beginDetailEditor($name);
        }
    }

    /** @internal fim do `<mad-detail-fields>` — `$html` é o que ele desenhou */
    public static function endDetailEditor(string $html): void
    {
        self::$editorDepth = max(0, self::$editorDepth - 1);
        foreach (self::screenForms() as $form) {
            $form->endDetailEditor($html);
        }
    }

    /**
     * Colunas que `$name` (Lista de itens ou Detail Form) tem na tela, pelo
     * que foi registrado neste render — a grade e, quando já registrado, o
     * editor.
     *
     * @return list<string>
     */
    private static function detailColumnNames(string $name): array
    {
        if (isset(self::$fieldLists[$name])) {
            return array_values(array_filter(self::getFieldListFields($name), 'is_string'));
        }

        $names = [];
        foreach ((array) (self::$detailForms[$name]['columns'] ?? []) as $column) {
            $field = is_array($column) ? (string) ($column['field'] ?? '') : '';
            if ($field !== '') {
                $names[] = $field;
                $names[] = \Mad\Grid\GridRenderHelpers::rowDataKey($field);
            }
        }
        foreach ((array) (self::$detailForms[$name]['editor'] ?? []) as $field) {
            $names[] = (string) $field;
        }

        return $names;
    }

    /** Avisa o formulário da tela das colunas que `$name` tem (MadForm::declareDetail). */
    private static function declareDetail(string $name): void
    {
        $entry = self::$fieldLists[$name] ?? self::$detailForms[$name] ?? null;
        if (!$name || !is_array($entry)) {
            return;
        }
        foreach (self::screenForms() as $form) {
            $form->declareDetail(
                $name,
                self::detailColumnNames($name),
                (string) ($entry['model'] ?? ''),
                (string) ($entry['foreignKey'] ?? ''),
            );
        }
    }

    /**
     * Gera o token criptografado com o schema atual.
     * Retorna string base64 pronta para ser colocada em um input hidden.
     *
     * @param string $html o conteúdo do formulário, antes do resolveRelCombos():
     *                     dele saem os combos que uma condição lê ({@see withWhenCombos()})
     */
    public static function token(string $html = ''): string
    {
        if (empty(self::$fields) && empty(self::$fieldLists) && empty(self::$detailForms)) {
            return '';
        }

        $payload = self::withFormulaCombos(self::withWhenCombos(self::$fields, $html));

        // Embute metadata de details no token para uso no save (auto-save)
        if (!empty(self::$fieldLists)) {
            $payload['__mad_field_lists'] = self::$fieldLists;
        }
        if (!empty(self::$detailForms)) {
            $payload['__mad_detail_forms'] = self::$detailForms;
        }
        if (!empty(self::$detailFileColumns)) {
            $payload['__mad_detail_file_cols'] = self::$detailFileColumns;
        }
        if (!empty(self::$guards)) {
            $payload['__mad_visible_for'] = self::$guards;
        }

        return MadStateCrypt::encrypt($payload);
    }

    // ── Processamento no onSave ───────────────────────────────────────────────

    /**
     * Decodifica o schema a partir da requisição (POST/GET).
     * Retorna array com os campos registrados ou [] em caso de erro.
     *
     * @param string $field Nome do input hidden (padrão: __mad_form)
     */
    public static function fromRequest(string $field = '__mad_form'): array
    {
        $token = $_REQUEST[$field] ?? '';
        if (!$token) {
            return [];
        }
        $data = self::decode($token);

        // Restaura registries de details embutidos no token
        if (isset($data['__mad_field_lists'])) {
            self::$fieldLists = $data['__mad_field_lists'];
            unset($data['__mad_field_lists']);
        }
        if (isset($data['__mad_detail_forms'])) {
            self::$detailForms = $data['__mad_detail_forms'];
            unset($data['__mad_detail_forms']);
        }
        if (isset($data['__mad_detail_file_cols'])) {
            self::$detailFileColumns = $data['__mad_detail_file_cols'];
            unset($data['__mad_detail_file_cols']);
        }
        $guards = $data['__mad_visible_for'] ?? null;
        unset($data['__mad_visible_for']);

        return self::withoutDenied($data, $guards);
    }

    /**
     * Props de UM campo no schema da requisição (`__mad_form`), só leitura.
     *
     * `fromRequest()` restaura de quebra os registries de details
     * (`$fieldLists`/`$detailForms`) a partir do token postado: certo no
     * começo da ação, errado no meio de um render — uma view que lesse
     * `$form->get()` trocaria o que o render atual já registrou. Aqui nada
     * muda. O token decifrado fica guardado enquanto for o MESMO token (um
     * só: em worker de longa duração não acumula).
     */
    public static function requestFieldProps(string $name, string $field = '__mad_form'): ?array
    {
        $props = self::requestSchema($field)[$name] ?? null;

        return is_array($props) ? $props : null;
    }

    /**
     * O schema da requisição como a tela o registrou, só leitura: com as chaves
     * internas (`__mad_…`) e sem as regras de permissão de fromRequest().
     *
     * @return array<string,mixed>
     */
    public static function requestSchema(string $field = '__mad_form'): array
    {
        $token = $_REQUEST[$field] ?? '';
        if (!is_string($token) || $token === '') {
            return [];
        }
        if (self::$requestSchemaToken !== $token) {
            self::$requestSchema      = self::decode($token);
            self::$requestSchemaToken = $token;
        }

        return self::$requestSchema;
    }

    /** @var array<string,mixed> schema decifrado do último token lido por requestSchema() */
    private static array $requestSchema = [];

    private static ?string $requestSchemaToken = null;

    /**
     * Data/hora no formato de EXIBIÇÃO, como `<mad-date-field>` e
     * `<mad-datetime-field>` postam: "24/09/2026", "24/09/2026 10:30[:00]".
     */
    public static function isDisplayDate(string $value): bool
    {
        return preg_match('~^\d{2}/\d{2}/\d{4}(?: \d{2}:\d{2}(?::\d{2})?)?$~', $value) === 1;
    }

    /**
     * Decodifica um token gerado por token().
     */
    public static function decode(string $token): array
    {
        return MadStateCrypt::decrypt($token) ?? [];
    }

    // ── Helpers para uso no controller ───────────────────────────────────────

    /**
     * Filtra $data mantendo apenas os campos presentes no schema.
     * Evita mass-assignment de campos não registrados.
     *
     * @param array $data   Dados brutos (ex: $_POST)
     * @param array $schema Schema decodificado por fromRequest()
     * @return array        Dados filtrados (somente campos do schema)
     */
    public static function filterData(array $data, array $schema): array
    {
        $filtered = [];
        foreach ($schema as $name => $props) {
            if (array_key_exists($name, $data)) {
                $filtered[$name] = $data[$name];
            } else {
                // Checkboxes e switches desmarcados não enviam valor.
                // Para switch (e checkbox com value_off explicito), respeita o
                // valor "off" registrado — suporta dual-value tipo 'A'/'I'.
                $type = $props['type'] ?? '';
                if (in_array($type, ['checkbox', 'switch'])) {
                    $filtered[$name] = $props['value_off'] ?? '0';
                } elseif (in_array($type, ['checkbox-group', 'db-checkbox-group', 'checklist', 'multi-search', 'db-multi-search'])) {
                    $filtered[$name] = [];
                }
            }
        }
        return $filtered;
    }

    /** Chegou arquivo novo em $_FILES para um campo de upload? */
    private static function _hasUploadedFile(string $name, string $type): bool
    {
        if (!in_array($type, ['file', 'image', 'multi-file'], true)) return false;
        if (!empty($_POST['__mad_file_removed'][$name])) return false;

        $f = $_FILES[$name] ?? null;
        if (!is_array($f)) return false;

        // multi-file chega com arrays paralelos.
        $tmp = $f['tmp_name'] ?? '';

        return is_array($tmp) ? !empty(array_filter($tmp)) : $tmp !== '';
    }

    /**
     * Valida $data contra as regras do schema.
     * Retorna array de erros: ['campo' => 'mensagem', ...]
     *
     * Regras suportadas (vindas das props do componente):
     *   required, min, max, maxlength, minlength
     *
     * @param array $data   Dados filtrados
     * @param array $schema Schema decodificado
     * @return array        Erros encontrados (vazio = válido)
     */
    public static function validate(array $data, array $schema): array
    {
        $errors = [];

        foreach ($schema as $name => $props) {
            $value = $data[$name] ?? '';
            $label = $props['label'] ?? $name;
            $type  = $props['type'] ?? 'input';

            // required
            // Campo de upload nao posta valor: o arquivo vive em $_FILES.
            // Sem esta checagem, imagem obrigatoria reprovava com o arquivo
            // anexado — mesmo ponto cego que o MadForm::validate tinha.
            if (!empty($props['required']) && $value === '' && !self::_hasUploadedFile($name, $type)) {
                $errors[$name] = "{$label} é obrigatório.";
                continue;
            }

            if ($value === '') {
                continue;
            }

            // minlength
            if (isset($props['minlength']) && strlen($value) < (int)$props['minlength']) {
                $errors[$name] = "{$label} deve ter pelo menos {$props['minlength']} caracteres.";
                continue;
            }

            // maxlength
            if (isset($props['maxlength']) && strlen($value) > (int)$props['maxlength']) {
                $errors[$name] = "{$label} deve ter no máximo {$props['maxlength']} caracteres.";
                continue;
            }

            // min/max numérico
            if (in_array($type, ['input', 'number', 'range'])) {
                if (isset($props['min']) && is_numeric($value) && (float)$value < (float)$props['min']) {
                    $errors[$name] = "{$label} deve ser no mínimo {$props['min']}.";
                    continue;
                }
                if (isset($props['max']) && is_numeric($value) && (float)$value > (float)$props['max']) {
                    $errors[$name] = "{$label} deve ser no máximo {$props['max']}.";
                    continue;
                }
            }
        }

        return $errors;
    }

    /**
     * Hidrata um objeto model com os dados filtrados, respeitando o whitelist do schema.
     *
     * @param object $model  Objeto a ser preenchido (ActiveRecord legado ou stdClass)
     * @param array  $data   Dados filtrados por filterData()
     * @param array  $schema Schema decodificado
     */
    public static function fill(object $model, array $data, array $schema): void
    {
        foreach ($schema as $name => $props) {
            if (!array_key_exists($name, $data)) {
                continue;
            }
            // Suporte a campos aninhados: "endereco[cep]" → ignora por ora
            if (strpos($name, '[') !== false) {
                continue;
            }
            $model->$name = $data[$name];
        }
    }

    /** Marcadores de combo de chave de relação (uid => [relação, atributos]) — fórum #291 r4. */
    private static array $pendingRelCombos = [];

    /**
     * Um combo `x_id` dentro de um formulário deixa um marcador no HTML; ao fim do
     * formulário, resolveRelCombos() troca o marcador pelos atributos de auto-fill
     * da relação só se o próprio formulário tiver um campo `x->campo`.
     */
    public static function pendRelCombo(string $relation, string $attrs): string
    {
        $uid = bin2hex(random_bytes(6));
        self::$pendingRelCombos[$uid] = ['relation' => $relation, 'attrs' => $attrs];

        return ' data-madrel="' . $uid . '"';
    }

    /** Marcadores de combo lido por `{combo->campo}` (uid => [combo, config]) — fórum #440. */
    private static array $pendingExprCombos = [];

    /** @var array<string, array{model: string, key: string}> combo de Model da tela (fórum #440) */
    private static array $comboSources = [];

    /**
     * Model e chave do combo `$name` desenhado nesta tela (null = não é combo
     * de Model) — o que o Salvar usa para ler `{combo->campo}`.
     *
     * @return array{model: string, key: string}|null
     */
    public static function comboSource(string $name): ?array
    {
        return self::$comboSources[$name] ?? null;
    }

    /**
     * As fórmulas que leem `{combo->campo}` levam o Model e a chave desses
     * combos (`formula.combos`): no Salvar, o estado da tela diz de onde ler.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function withFormulaCombos(array $fields): array
    {
        if (self::$comboSources === []) {
            return $fields;
        }
        foreach ($fields as $name => $props) {
            if (!is_array($props) || !is_array($props['formula'] ?? null)) {
                continue;
            }
            $refs = ComboFieldRef::refs((string) ($props['formula']['compute'] ?? $props['formula']['fillValue'] ?? ''));
            if ($refs !== []) {
                $fields[$name]['formula']['combos'] = array_intersect_key(self::$comboSources, $refs);
            }
        }

        return $fields;
    }

    /**
     * O campo que leva a própria condição no estado da tela (`visibleWhen`: o
     * do documento conferido no Salvar) leva também a config dos combos que ela
     * lê por `{combo->campo}` (`whenCombos`, fórum #478): o servidor lê o mesmo
     * registro, com o mesmo filtro, que a tela.
     *
     * Só o combo cujo marcador está no HTML DESTE formulário: a lista de
     * pendentes é estática e, num processo que atende vários pedidos, pode ter
     * sobra de outra tela, com o filtro de outra empresa.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function withWhenCombos(array $fields, string $html): array
    {
        if ($html === '' || self::$pendingExprCombos === []) {
            return $fields;
        }
        foreach ($fields as $name => $props) {
            $expr = is_array($props) ? (string) ($props['visibleWhen'] ?? '') : '';
            if ($expr === '' || !str_contains($expr, '->')) {
                continue;
            }
            $refs = ComboFieldRef::refs($expr);
            foreach (self::$pendingExprCombos as $uid => $entry) {
                $combo = (string) $entry['combo'];
                if (!isset($refs[$combo]) || isset($fields[$name]['whenCombos'][$combo])
                    || !str_contains($html, ' data-madrx="' . $uid . '"')) {
                    continue;
                }
                try {
                    $fields[$name]['whenCombos'][$combo] = ($entry['config'])();
                } catch (\Throwable) {
                    // Sem a config, a condição é "não sei": o campo continua conferido.
                }
            }
        }

        return $fields;
    }

    /**
     * Um combo de Model dentro de um formulário deixa um marcador; ao fim do
     * formulário, resolveRelCombos() o troca pelo token das expressões
     * (`data-mad-rel-token`) só se alguma expressão da tela (`compute`,
     * `fill-value` e as condições `*-when`) ler `{combo->campo}` deste combo. O
     * token leva só esses campos: o navegador não escolhe o que ler.
     *
     * @param \Closure(): array<string, mixed> $config   config do auto-fill (model, key, filtro)
     * @param string                           $selected registro já escolhido ao desenhar
     * @param bool                             $read     formulário em leitura: só as condições contam
     */
    public static function pendExprCombo(string $combo, \Closure $config, string $selected = '', bool $read = false): string
    {
        $uid = bin2hex(random_bytes(6));
        self::$pendingExprCombos[$uid] = ['combo' => $combo, 'config' => $config, 'selected' => $selected, 'read' => $read];

        return ' data-madrx="' . $uid . '"';
    }

    /**
     * Resolve os marcadores do HTML de um formulário: com campo `rel->campo` nele,
     * vira os atributos do combo; sem, some (o HTML fica como era). O mesmo
     * para o combo lido por `{combo->campo}` numa expressão (fórum #440).
     *
     * @param array<string, list<string>> $whenRel combo => campos lidos por condições do mesmo
     *                                             arquivo, também as de fora do formulário
     */
    public static function resolveRelCombos(string $html, array $whenRel = []): string
    {
        if (self::$pendingExprCombos !== [] && str_contains($html, 'data-madrx="')) {
            $html = (string) preg_replace_callback(
                '/ data-madrx="([a-f0-9]{12})"/',
                static function (array $m) use ($html, $whenRel): string {
                    $entry = self::$pendingExprCombos[$m[1]] ?? null;
                    unset(self::$pendingExprCombos[$m[1]]);
                    if ($entry === null) {
                        return '';
                    }
                    $combo  = (string) $entry['combo'];
                    $when   = array_values(array_unique(array_merge(
                        ComboFieldRef::whenFieldsInHtml($html, $combo),
                        array_filter((array) ($whenRel[$combo] ?? []), 'is_string'),
                    )));
                    $fields = empty($entry['read']) ? ComboFieldRef::fieldsInHtml($html, $combo) : [];
                    $fields = array_slice(array_values(array_unique(array_merge($when, $fields))), 0, 50);
                    if ($fields === []) {
                        return '';
                    }
                    try {
                        $config = ($entry['config'])();
                    } catch (\Throwable) {
                        return '';
                    }
                    $token = \Mad\Http\MadStateCrypt::encryptFor('auto-fill', $config + ['expr' => $fields]);

                    return ' data-mad-rel-token="' . htmlspecialchars($token, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"'
                        . self::whenValsAttr($config, (string) ($entry['selected'] ?? ''), $when);
                },
                $html,
            );
        }
        if (self::$pendingRelCombos === [] || !str_contains($html, 'data-madrel="')) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/ data-madrel="([a-f0-9]{12})"/',
            static function (array $m) use ($html): string {
                $entry = self::$pendingRelCombos[$m[1]] ?? null;
                unset(self::$pendingRelCombos[$m[1]]);
                if ($entry === null) {
                    return '';
                }
                $rel = preg_quote($entry['relation'], '/');
                $has = preg_match('/\sname="' . $rel . '(?:->|-&gt;)[a-zA-Z_]\w*"/', $html) === 1;

                return $has ? $entry['attrs'] : '';
            },
            $html,
        );
    }

    /**
     * Os campos que as condições leem do registro JÁ escolhido vão com a tela
     * (`data-mad-rel-vals`): o campo abre escondido ou à vista como deve, sem
     * esperar a busca. Só esses campos, pela mesma porta do serviço do combo.
     *
     * @param array<string, mixed> $config
     * @param list<string>         $fields
     */
    private static function whenValsAttr(array $config, string $selected, array $fields): string
    {
        if ($selected === '' || $fields === []) {
            return '';
        }
        $record = ComboFieldRef::filtered($config, $selected);
        $vals   = [];
        foreach ($fields as $f) {
            $vals[$f] = $record === null ? '' : ComboFieldRef::read($record, $f);
        }
        $json = json_encode(['k' => $selected, 'v' => (object) $vals], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return $json === false ? '' : ' data-mad-rel-vals="' . htmlspecialchars($json, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
    }

    /**
     * Retorna todos os campos registrados no render atual (para debug).
     */
    public static function getFields(): array
    {
        return self::$fields;
    }

    // ── Detail Forms ────────────────────────────────────────────────────────

    /**
     * Registra um detail-form durante o render do componente Blade.
     * Chamado pelo detail-form.blade.php ao renderizar.
     *
     * @param string $name       Nome do detail-form
     * @param array  $columns    Colunas com field, label, evaluate, etc.
     * @param string $model      Classe do model Eloquent (ex: 'DocReceitaItem') — habilita lazy-load no evaluate
     * @param string $foreignKey Coluna FK no model filho (ex: 'pedido_venda_id') — habilita auto-save/load
     * @param string $database   Conexão do banco (default: MAIN_DATABASE)
     */
    public static function registerDetailForm(string $name, array $columns, string $model = '', string $foreignKey = '', string $database = ''): void
    {
        self::$detailForms[$name] = [
            'columns'    => $columns,
            'model'      => $model,
            'foreignKey' => $foreignKey,
            'database'   => $database,
        ];
        self::declareDetail($name);
    }

    /**
     * O que o SAVE das linhas de um detail-form precisa saber das colunas
     * (hoje: `strip-mask`), lido dos campos do editor `<mad-detail-fields>`.
     * Mesmo formato do `colMeta` do field-list — o transformFieldListRows()
     * aplica igual. Vai no token junto com o detail-form: no request do save o
     * Blade não renderiza de novo.
     *
     * @param array<string, array{mask: string, stripMask: bool}> $colMeta
     */
    public static function registerDetailColMeta(string $name, array $colMeta): void
    {
        if (!$name || !$colMeta || !isset(self::$detailForms[$name])) {
            return;
        }
        self::$detailForms[$name]['colMeta'] = $colMeta;
    }

    /**
     * Campos do editor (`<mad-detail-fields>`) de um detail-form — os que o
     * sub-form registrou e que o formulário principal ainda não tinha.
     *
     * Eles entram no schema do formulário junto com os campos da tela, mas são
     * colunas da LINHA: um campo do editor chamado `status` não faz da coluna
     * `status` do registro principal um campo da tela. Vai no token, para o
     * Salvar (que não renderiza de novo) saber separar os dois — ver
     * MadForm::fillRecord().
     *
     * @param list<string> $fields
     */
    public static function registerDetailEditorFields(string $name, array $fields): void
    {
        if (!$name || !isset(self::$detailForms[$name])) {
            return;
        }
        self::$detailForms[$name]['editor'] = array_values(array_map('strval', $fields));
        self::declareDetail($name);
    }

    /**
     * Fórmulas do editor (`<mad-detail-fields>`) que leem `{combo->campo}`
     * (fórum #440): o Salvar refaz a conta em cada LINHA, como no formulário
     * principal (MadForm::_rowsWithFormulas). Vai no estado cifrado junto com
     * o detail-form — a fórmula nunca vem do navegador.
     *
     * @param array<string, array<string, mixed>> $targets campo => props (type, display_mask, formula)
     * @param array<string, array<string, mixed>> $combos  combo do editor => optionsSource
     * @param array<string, string>               $masks   campo de data do editor => máscara de exibição
     */
    public static function registerDetailFormulas(string $name, array $targets, array $combos, array $masks): void
    {
        if (!$name || !$targets || !isset(self::$detailForms[$name])) {
            return;
        }
        self::$detailForms[$name]['formulas'] = ['t' => $targets, 'c' => $combos, 'm' => $masks];
    }

    /**
     * As fórmulas de linha de um detail-form ({@see registerDetailFormulas()}),
     * do estado restaurado ou do formulário recebido. Vazio = nada a refazer.
     *
     * @return array{t?: array, c?: array, m?: array}
     */
    public static function detailFormulas(string $name, string $field = '__mad_form'): array
    {
        if (isset(self::$detailForms[$name])) {
            return (array) (self::$detailForms[$name]['formulas'] ?? []);
        }
        $token = $_REQUEST[$field] ?? '';
        if (!is_string($token) || $token === '') {
            return [];
        }
        if (self::$requestSchemaToken !== $token) {
            self::$requestSchema      = self::decode($token);
            self::$requestSchemaToken = $token;
        }
        $f = self::$requestSchema['__mad_detail_forms'][$name]['formulas'] ?? [];

        return is_array($f) ? $f : [];
    }

    /**
     * Nomes que estão no schema só por serem campo do editor de algum
     * detail-form (nome => true). Token antigo, sem a lista: vazio.
     *
     * @return array<string,true>
     */
    public static function detailEditorFields(): array
    {
        $names = [];
        foreach (self::$detailForms as $entry) {
            foreach ((array) ($entry['editor'] ?? []) as $field) {
                $names[(string) $field] = true;
            }
        }

        return $names;
    }

    /**
     * Colunas da linha que um detail (Lista de itens ou Detail Form) TEM na
     * tela (nome => true): as colunas da grade e, no Detail Form, os campos do
     * editor. Null quando não dá para saber (detail não registrado, ou
     * detail-form de um token antigo, sem a lista do editor) — aí o Salvar
     * grava a linha inteira, como sempre gravou.
     *
     * @return array<string,true>|null
     */
    public static function detailShownFields(string $name): ?array
    {
        if (isset(self::$fieldLists[$name])) {
            $shown = [];
            foreach (self::getFieldListFields($name) as $field) {
                if (is_string($field) && $field !== '') {
                    $shown[$field] = true;
                }
            }

            return $shown;
        }

        $entry = self::$detailForms[$name] ?? null;
        if (!is_array($entry) || !is_array($entry['editor'] ?? null)) {
            return null;
        }

        $shown = array_fill_keys(array_map('strval', $entry['editor']), true);
        foreach ((array) ($entry['columns'] ?? []) as $column) {
            $field = is_array($column) ? (string) ($column['field'] ?? '') : '';
            if ($field !== '') {
                $shown[$field] = true;
                $shown[\Mad\Grid\GridRenderHelpers::rowDataKey($field)] = true;
            }
        }

        return $shown;
    }

    /**
     * Retorna os dados registrados de um detail-form.
     */
    public static function getDetailForm(string $name): array
    {
        return self::$detailForms[$name] ?? [];
    }

    /**
     * Resolve as colunas DISPLAY-ONLY (`{rel->col}`, `{rel->rel2->col}`,
     * `{a} - {b}` e a chain NUA `rel->col`) de UMA linha de detail-form.
     *
     * O `field` de `<mad-col>` é template de EXIBIÇÃO, não chave da linha. A
     * linha carregada do banco traz o template resolvido na própria chave
     * (MadForm::autoLoadDetailRows), mas a linha criada no navegador pelo botão
     * "Adicionar" só tem as chaves dos inputs do sub-form — o `name` nu. O
     * cliente NÃO consegue resolver um caminho de relacionamento: quem percorre
     * relação é o servidor. Sem isto a coluna de outra tabela fica VAZIA na
     * linha recém-adicionada (e STALE na editada, quando a FK muda).
     *
     * A instância do model é temporária e NUNCA é salva: existe só para o
     * `belongsTo` lazy-loadar a partir da FK que veio na linha.
     *
     * ⚠️ A `$row` vem do CLIENTE. Não é confiável para nada além de exibição:
     * aqui ela só hidrata atributos de uma instância descartável (chaves `__*`,
     * de template e de chain são puladas) e o retorno é texto para pintar
     * célula. Nada daqui vai para persistência.
     *
     * @param  string $name Nome do detail-form (`name=` do `<mad-detail-form>`)
     * @param  array  $row  Linha crua do cliente
     * @return array<string,string> ['{produto->nome}' => 'Teclado', ...]
     */
    public static function resolveDetailDisplay(string $name, array $row): array
    {
        $entry = self::$detailForms[$name] ?? null;   // restaurado do state cifrado
        if (!$entry) {
            return [];
        }

        // Só o que o cliente NÃO sabe montar: chain ou template composto.
        // Token simples (`{quantidade}`) já chega na chave nua — é o contrato
        // do GridRenderHelpers::rowDataKey/rowValueJs, não mexer aqui.
        $patterns = [];
        foreach (($entry['columns'] ?? []) as $col) {
            $field = is_array($col) ? (string) ($col['field'] ?? '') : '';
            if ($field === '') {
                continue;
            }
            // "Visível para" da coluna (fórum #545): quem não vê não a recebe
            // montada — reavaliado aqui, para quem pede.
            if (is_array($col['vf'] ?? null)) {
                $rule = \Mad\Security\VisibleFor::rule($col['vf']['g'] ?? [], $col['vf']['u'] ?? []);
                if ($rule !== null && !\Mad\Security\VisibleFor::allows($rule['g'], $rule['u'])) {
                    continue;
                }
            }
            // Chain NUA (`produto->nome`, sem chaves): mesma regra da carga
            // do banco (GridRenderHelpers::detectRenderFields) — a chave da
            // linha é o `field` como declarado, o pattern ganha as chaves.
            if (!str_contains($field, '{')) {
                if (str_contains($field, '->')) {
                    $patterns[$field] = '{' . trim($field) . '}';
                }
                continue;
            }
            if (\Mad\Grid\GridRenderHelpers::rowDataKey($field) === $field) {
                $patterns[$field] = $field;
            }
        }
        if (!$patterns) {
            return [];
        }

        $obj = null;
        if (!empty($entry['model'])) {
            try {
                $cls = ModelOptionsLoader::resolveModelClass((string) $entry['model']);
                $obj = new $cls();
                foreach ($row as $k => $v) {
                    $k = (string) $k;
                    // `__id`/`__*`: metadado do Alpine. `{`/`->`: chave de
                    // apresentação, não coluna — mesma regra do save
                    // (MadForm::isDisplayOnlyDetailKey).
                    if ($k === '' || str_starts_with($k, '__')) continue;
                    if (str_contains($k, '{') || str_contains($k, '->')) continue;
                    if (is_array($v) || is_object($v)) continue;
                    $obj->setAttribute($k, $v);
                }
            } catch (\Throwable $e) {
                // Fail-closed: sem model a chain não resolve, mas a tela não cai.
                // Sem este log o sintoma é uma coluna vazia sem nenhuma pista.
                error_log('[MadFormRegistry::resolveDetailDisplay] model "' . $entry['model']
                    . '" não instanciável no detail "' . $name . '" — coluna de '
                    . 'relacionamento vai ficar VAZIA: ' . $e->getMessage());
                $obj = null;
            }
        }

        $out = [];
        foreach ($patterns as $field => $pattern) {
            try {
                $out[$field] = \Mad\Grid\GridRenderHelpers::resolveTemplate(
                    $pattern,
                    $obj ?: (object) $row,
                    $row
                );
            } catch (\Throwable $e) {
                error_log('[MadFormRegistry::resolveDetailDisplay] "' . $pattern
                    . '" não resolveu no detail "' . $name . '": ' . $e->getMessage());
                $out[$field] = '';
            }
        }

        return $out;
    }

    // ── Transformador da coluna na linha do navegador (fórum #457) ───────────

    /**
     * Chaves do `<mad-col>` que decidem o que a célula mostra (o que o
     * GridColumn::renderValue lê). Só elas vão para o estado cifrado: filtro,
     * edição, total e agrupamento não pintam célula, e o popover de filtro
     * seria renderizado de novo a cada pedido.
     */
    private const DETAIL_FMT_KEYS = [
        'field', 'label', 'renderType', 'badgeMap', 'moneyPrefix', 'numberDecimals',
        'numberDecimalsAuto', 'dateFormat', 'transform', 'mediaCaption',
    ];

    /**
     * Config da coluna que o servidor formata (transformador de classe, mídia
     * ou ícone), reduzida ao que pinta a célula — ou `null` quando ela não vai
     * para o estado: transformador que não é texto (closure não atravessa o
     * request) fica com o valor cru na linha nova, como antes.
     *
     * @param  array<string,mixed> $c config do `<mad-col>` (colConfigs)
     * @return array<string,mixed>|null
     */
    public static function detailFormatConfig(array $c): ?array
    {
        if (array_key_exists('transform', $c) && $c['transform'] !== null && !is_string($c['transform'])) {
            return null;
        }
        $cfg = array_intersect_key($c, array_flip(self::DETAIL_FMT_KEYS));
        if ((string) ($cfg['field'] ?? '') === '') {
            return null;
        }

        return $cfg;
    }

    /**
     * Colunas de um detail-form que só o servidor formata, indexadas pelo
     * `field`. Vão no estado cifrado: no pedido da linha nova o navegador diz
     * só QUAL detail e a linha — o transformador é sempre o que a tela
     * declarou, nunca um nome vindo do request.
     *
     * @param array<string, array<string,mixed>> $cfgs field => config reduzida
     */
    public static function registerDetailFormatColumns(string $name, array $cfgs): void
    {
        if (!$name || !$cfgs || !isset(self::$detailForms[$name])) {
            return;
        }
        self::$detailForms[$name]['fmt'] = $cfgs;
    }

    /**
     * Célula de coluna formatada no servidor, pronta para `x-html`: o
     * renderValue já escapa o que não é html/mídia. Transformador que lança
     * não derruba o formulário: cai no valor cru, escapado. O log diz a coluna
     * e onde o erro nasceu — não a mensagem, que pode trazer dado da linha.
     */
    public static function formatDetailCell(\Mad\Grid\GridColumn $col, array $row): string
    {
        $raw = $row[\Mad\Grid\GridRenderHelpers::rowDataKey($col->field)] ?? ($row[$col->field] ?? '');
        // "peso <= 10" numa coluna html: o `<` solto é texto, não some na limpeza.
        $value = is_string($raw) && $col->showsStoredHtml() ? \Mad\Util\MadHtmlSanitizer::escapeLooseLt($raw) : $raw;
        try {
            return $col->renderValue($value, $row);
        } catch (\Throwable $e) {
            error_log('[mad-detail-form] transform da coluna "' . $col->field . '" lançou '
                . get_class($e) . ' em ' . basename($e->getFile()) . ':' . $e->getLine()
                . ' — exibindo valor cru.');

            return htmlspecialchars(is_scalar($raw) ? (string) $raw : '', ENT_QUOTES);
        }
    }

    /**
     * `__fmt` de UMA linha criada ou editada no navegador: o mesmo valor que a
     * linha carregada do banco já traz pronto (detail-form.blade.php). Sem
     * isto a coluna com transformador de classe mostrava o valor cru ("A" em
     * vez de "Ativo") até salvar e reabrir.
     *
     * ⚠️ A `$row` vem do CLIENTE: só alimenta o transformador que a tela
     * declarou (lido do estado cifrado) e o retorno é para pintar célula.
     *
     * @param  array<string,mixed> $row linha crua do cliente (com os valores de apresentação já resolvidos)
     * @return array<string,string> field => HTML da célula
     */
    public static function resolveDetailFormat(string $name, array $row): array
    {
        $cfgs = self::$detailForms[$name]['fmt'] ?? null;
        if (!is_array($cfgs) || !$cfgs) {
            return [];
        }
        // Metadado do Alpine (`__id`, `__fmt`, `__hl`…) não é dado da linha.
        $row = array_filter($row, fn ($k) => !str_starts_with((string) $k, '__'), ARRAY_FILTER_USE_KEY);

        $out = [];
        foreach ($cfgs as $cfg) {
            if (!is_array($cfg)) {
                continue;
            }
            $cfg = self::detailFormatConfig($cfg);
            if ($cfg === null) {
                continue;
            }
            try {
                $col = \Mad\Grid\MadDataGrid::_colFromConfig($cfg, false);
            } catch (\Throwable $e) {
                continue;
            }
            if (!$col->rendersOnServer()) {
                continue;
            }
            $out[$col->field] = self::formatDetailCell($col, $row);
        }

        return $out;
    }

    // ── Field-list registry ──────────────────────────────────────────────────

    /**
     * Registra um field-list com seus campos.
     * Chamado automaticamente pelo template field-list.blade.php.
     *
     * @param string $name       Nome do field-list
     * @param array  $fields     Nomes dos campos (ex: ['produto_id', 'quantidade'])
     * @param string $model      Classe do model Eloquent (ex: 'PedidoVendaItem') — habilita auto-save/load
     * @param string $foreignKey Coluna FK no model filho (ex: 'pedido_venda_id') — habilita auto-save/load
     * @param string $database   Conexão do banco (default: MAIN_DATABASE)
     * @param array  $colMeta    Metadados por coluna que o SAVE precisa conhecer:
     *                           ['campo' => ['mask'=>, 'stripMask'=>, 'forceCase'=>]].
     *                           Só as colunas que declaram algo entram — field-list
     *                           sem máscara nenhuma não engorda o token.
     */
    public static function registerFieldList(string $name, array $fields, string $model = '', string $foreignKey = '', string $database = '', array $colMeta = []): void
    {
        self::$fieldLists[$name] = [
            'fields'     => $fields,
            'model'      => $model,
            'foreignKey' => $foreignKey,
            'database'   => $database,
        ];
        if ($colMeta) {
            self::$fieldLists[$name]['colMeta'] = $colMeta;
        }
        self::declareDetail($name);
    }

    /**
     * Registra colunas de arquivo (file/multifile) de um detail (field-list ou
     * detail-form). Chamado pelos templates field-list.blade.php / detail-form.blade.php.
     *
     * Habilita o auto-save por-linha de uploads: MadForm::_saveDetailRows() lê
     * $_FILES['mad_fl_files'][<detailName>__<rowId>__<field>] e persiste cada
     * arquivo no model filho (disco → path na coluna; db → BLOB base64).
     *
     * As views chamam SEMPRE, uma vez por render, com todas as colunas de
     * arquivo que o detail tem — inclusive nenhuma: o que estava registrado
     * antes (o que o `fromRequest()` restaurou do formulário recebido) é
     * trocado, e o formulário da tela anota como ESTE render as desenhou
     * (MadForm::declareDetailFiles). É por essa anotação, no estado cifrado,
     * que o Salvar não aceita as colunas de arquivo do formulário de outra
     * tela — nem a falta delas.
     *
     * @param string $name Nome do detail
     * @param array  $cols ['field' => ['storage'=>,'folder'=>,'fileName'=>,'nameColumn'=>,'multi'=>bool]]
     */
    public static function registerDetailFileColumns(string $name, array $cols): void
    {
        if (!$name) {
            return;
        }
        if (empty($cols)) {
            unset(self::$detailFileColumns[$name]);
        } else {
            self::$detailFileColumns[$name] = $cols;
        }
        foreach (self::screenForms() as $form) {
            $form->declareDetailFiles($name, $cols);
        }
    }

    /**
     * Retorna as colunas de arquivo registradas de um detail (ou [] se nenhuma).
     */
    public static function getDetailFileColumns(string $name): array
    {
        return self::$detailFileColumns[$name] ?? [];
    }

    /**
     * Retorna os campos registrados de um field-list.
     */
    public static function getFieldListFields(string $name): array
    {
        $entry = self::$fieldLists[$name] ?? [];
        // Backward compat: formato antigo era array plano de field names
        return $entry['fields'] ?? $entry;
    }

    /**
     * Aplica nas rows de um field-list o que a COLUNA declarou: force-case e
     * strip-mask.
     *
     * Por que no servidor: o client mascara para o humano ler, mas o que chega
     * no POST é a string mascarada. Sem isto, `strip-mask` numa coluna gravaria
     * '123.456.789-01' num campo que o schema espera cru — exatamente o que o
     * <mad-input-field> já evita no transformField(). O metadado vem do token
     * cifrado (registerFieldList → token() → fromRequest()), então vale também
     * para o request de save, onde as colunas não foram renderizadas de novo.
     *
     * Entry sem `colMeta` (token antigo, ou field-list sem máscara) devolve as
     * rows intocadas — custo zero para quem não usa.
     */
    public static function transformFieldListRows(string $name, array $rows): array
    {
        // field-list declara na coluna (FieldListColumn); detail-form herda do
        // campo do editor (`<mad-detail-fields>`) — ver registerDetailColMeta().
        $meta = self::$fieldLists[$name]['colMeta'] ?? self::$detailForms[$name]['colMeta'] ?? [];
        if (!isset(self::$fieldLists[$name]) && !isset(self::$detailForms[$name])) {
            $meta = self::requestBoolColumns($name);
        }

        return self::transformRowsWith((array) $meta, $rows);
    }

    /**
     * As caixas de marcar da lista `$name` segundo o formulário recebido, só
     * leitura: a lista gravada à mão lê `getFieldList()` antes de qualquer
     * `fromRequest()` e, sem isto, o desmarcado ia vazio ao banco (fw#375).
     *
     * @return array<string,array{bool?: true, emptyNull?: true, time?: true}>
     */
    private static function requestBoolColumns(string $name, string $field = '__mad_form'): array
    {
        $token = $_REQUEST[$field] ?? '';
        if (!is_string($token) || $token === '') {
            return [];
        }
        if (self::$requestSchemaToken !== $token) {
            self::$requestSchema      = self::decode($token);
            self::$requestSchemaToken = $token;
        }
        $meta = self::$requestSchema['__mad_field_lists'][$name]['colMeta']
            ?? self::$requestSchema['__mad_detail_forms'][$name]['colMeta'] ?? [];

        // Também a numérica com `empty-as="null"` (fw#584): vazio vira null; e a
        // Hora (fórum #500): grava HH:MM:SS e a que não existe é recusada.
        return array_filter(is_array($meta) ? $meta : [], static fn ($cfg) => is_array($cfg) && (!empty($cfg['bool']) || !empty($cfg['emptyNull']) || !empty($cfg['time'])));
    }

    /**
     * A mesma transformação de transformFieldListRows(), com o metadado de
     * coluna entregue por quem chama (a Lista de itens da linha de um detalhe
     * guarda o dela no estado da tela — MadForm::declareNestedList).
     *
     * @param array<string,array<string,mixed>> $meta coluna => ['mask', 'stripMask', 'forceCase']
     */
    public static function transformRowsWith(array $meta, array $rows): array
    {
        if (!$meta || !$rows) {
            return $rows;
        }

        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $blank = self::blankRow($row);
            foreach ($meta as $field => $cfg) {
                // Caixa de marcar / chave: vazio, nulo e false são "desmarcada"
                // e gravam '0' (antes iam ao banco como NULL; fw#375). O resto
                // ('1', 'S', 't'…) segue como veio. A linha toda em branco fica
                // como está: o Salvar continua a descartá-la.
                if (!empty($cfg['bool'])) {
                    if (!$blank && array_key_exists($field, $row) && !is_array($row[$field])) {
                        $value = $row[$field];
                        if ($value === null || $value === false || (is_string($value) && trim($value) === '')) {
                            $rows[$i][$field] = '0';
                        } elseif ($value === true) {
                            $rows[$i][$field] = '1';
                        }
                    }
                    continue;
                }
                // Data / data e hora do editor de um Detail Form (fórum #334): o texto
                // da tela ("16/11/2026 13:40", "11/16/2026" em inglês) vai ao banco no
                // formato dele, como no formulário principal (transformField); vazio
                // vira null. Valor já no formato do banco (a linha que voltou dele)
                // passa igual; data que não existe também — quem grava a aponta
                // (MadForm::_guardRowDates). A linha toda em branco fica como está.
                if (!empty($cfg['date'])) {
                    if (!$blank && array_key_exists($field, $row) && ($row[$field] === null || is_string($row[$field]))) {
                        $value = trim((string) $row[$field]);
                        $rows[$i][$field] = $value === '' ? null : self::transformField($value, array_filter([
                            'type'          => (string) $cfg['date'],
                            'database_mask' => (string) ($cfg['dbMask'] ?? ''),
                            'display_mask'  => (string) ($cfg['displayMask'] ?? ''),
                        ]));
                    }
                    continue;
                }
                // Hora do Field List (fórum #500): o seletor manda HH:MM e o banco
                // devolve HH:MM:SS; as duas formas gravam HH:MM:SS, vazio vira
                // null. Hora que não existe (25:00) passa igual — quem grava a
                // aponta na linha (MadForm::guardRowTimes). A linha toda em branco
                // fica como está.
                if (!empty($cfg['time'])) {
                    if (!$blank && array_key_exists($field, $row) && ($row[$field] === null || is_string($row[$field]))) {
                        $value = trim((string) $row[$field]);
                        $rows[$i][$field] = $value === '' ? null : (self::normalizeTime($value) ?? $value);
                    }
                    continue;
                }
                // Numérica com `empty-as="null"` (fw#584): vazio vira null. A linha
                // toda em branco fica como está (o Salvar a descarta).
                if (!empty($cfg['emptyNull'])) {
                    if (!$blank && array_key_exists($field, $row) && is_string($row[$field]) && trim($row[$field]) === '') {
                        $rows[$i][$field] = null;
                    }
                    continue;
                }
                if (!array_key_exists($field, $row) || !is_string($row[$field]) || $row[$field] === '') {
                    continue;
                }
                $value = $row[$field];

                $case = strtolower((string) ($cfg['forceCase'] ?? ''));
                if ($case !== '') {
                    $value = match ($case) {
                        'upper' => mb_strtoupper($value),
                        'lower' => mb_strtolower($value),
                        'title' => mb_convert_case(mb_strtolower($value), MB_CASE_TITLE, 'UTF-8'),
                        'sentence' => \Mad\Support\SentenceCase::apply($value),
                        default => $value,
                    };
                }

                if (!empty($cfg['stripMask']) && !empty($cfg['mask'])) {
                    $value = \Mad\Support\MadMask::strip($value);
                }

                $rows[$i][$field] = $value;
            }
        }

        return $rows;
    }

    /** Linha sem nenhum valor (fora as chaves internas `__…`)? */
    private static function blankRow(array $row): bool
    {
        foreach ($row as $key => $value) {
            if (str_starts_with((string) $key, '__')) {
                continue;
            }
            if (is_array($value) ? $value !== [] : trim((string) ($value ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Colunas de data do editor de um Detail Form (fórum #334): coluna => 'date' | 'datetime'.
     *
     * @return array<string,string>
     */
    public static function detailDateColumns(string $name): array
    {
        $out = [];
        foreach ((array) (self::$detailForms[$name]['colMeta'] ?? []) as $field => $cfg) {
            if (is_array($cfg) && in_array($cfg['date'] ?? null, ['date', 'datetime'], true)) {
                $out[(string) $field] = (string) $cfg['date'];
            }
        }

        return $out;
    }

    /**
     * Colunas Hora da lista `$name` (fórum #500), field-list ou Lista de itens.
     *
     * @return list<string>
     */
    public static function rowTimeColumns(string $name): array
    {
        // Como no transformFieldListRows(): a lista que o Salvar não registrou
        // (gravada à mão, sem model) é lida do formulário recebido.
        $meta = self::$fieldLists[$name]['colMeta'] ?? self::$detailForms[$name]['colMeta'] ?? [];
        if (!isset(self::$fieldLists[$name]) && !isset(self::$detailForms[$name])) {
            $meta = self::requestBoolColumns($name);
        }
        $out = [];
        foreach ((array) $meta as $field => $cfg) {
            if (is_array($cfg) && !empty($cfg['time'])) {
                $out[] = (string) $field;
            }
        }

        return $out;
    }

    /**
     * Hora no formato do banco: "8:30", "08:30" e "08:30:00" viram "08:30:00".
     * Hora que não existe (24:00, 08:60) ou texto que não é hora: null.
     */
    public static function normalizeTime(string $value): ?string
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?$/', trim($value), $m)) {
            return null;
        }
        [$h, $i, $sec] = [(int) $m[1], (int) $m[2], (int) ($m[3] ?? 0)];
        if ($h > 23 || $i > 59 || $sec > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $h, $i, $sec);
    }

    /** A coluna `$field` da lista `$name` é caixa de marcar / chave (fw#375)? */
    public static function isBoolColumn(string $name, string $field): bool
    {
        return !empty((self::$fieldLists[$name]['colMeta'] ?? self::$detailForms[$name]['colMeta'] ?? [])[$field]['bool']);
    }

    /**
     * Retorna todos os details (field-lists + detail-forms) que declaram model + foreignKey.
     * Usado por MadForm::_autoSaveDetails() para auto-persistir itens.
     *
     * @return array<string, array{type: string, model: string, foreignKey: string, database: string}>
     */
    public static function getAutoSaveDetails(): array
    {
        $details = [];

        foreach (self::$fieldLists as $name => $entry) {
            $model = $entry['model'] ?? '';
            $fk    = $entry['foreignKey'] ?? '';
            if ($model && $fk) {
                $details[$name] = [
                    'type'       => 'field-list',
                    'model'      => $model,
                    'foreignKey' => $fk,
                    'database'   => $entry['database'] ?? '',
                ];
            }
        }

        foreach (self::$detailForms as $name => $entry) {
            $model = $entry['model'] ?? '';
            $fk    = $entry['foreignKey'] ?? '';
            if ($model && $fk) {
                $details[$name] = [
                    'type'       => 'detail-form',
                    'model'      => $model,
                    'foreignKey' => $fk,
                    'database'   => $entry['database'] ?? '',
                ];
            }
        }

        return $details;
    }

    // ── Transformação de valores ──────────────────────────────────────────────

    /** Tipos de campo cuja lista de opções vira CSV numa coluna (mesmos braços do {@see transformField()}). */
    public const CSV_LIST_TYPES = ['checkbox-group', 'checklist', 'multi-search', 'db-multi-search', 'sort-list', 'db-checkbox-group'];

    public static function isCsvListType(string $type): bool
    {
        return in_array($type, self::CSV_LIST_TYPES, true);
    }

    /**
     * Transforma um valor de campo de acordo com as props do schema.
     *
     * - date:     display_mask do campo (dd/mm/yyyy, mm/dd/yyyy…) → database_mask
     *             (padrão yyyy-mm-dd); vazio → null
     * - datetime: display_mask do campo (dd/mm/yyyy hh:ii…) → database_mask; vazio → null
     * - time:     passthrough (display == banco); vazio → null
     * - number/numeric/money/spinner/range: passthrough; vazio → null
     *   (ou 0 / '' conforme a prop `empty-as` do campo)
     * - select/radio/seek/unique-search: vazio → null quando o campo declara
     *   `empty-as` (os de banco declaram; ver _convertChoiceEmpty)
     * - checkbox/switch: bool/string → '1'/'0'
     * - demais: passthrough
     *
     * Usado por MadForm::getData() (instância e estático).
     */
    public static function transformField(mixed $value, array $props, array $data = []): mixed
    {
        $type = $props['type'] ?? 'input';

        $transformed = match ($type) {
            // A data é lida com a MESMA máscara que o campo exibiu: num app em
            // inglês ela é mm/dd/yyyy, e ler dd/mm trocava dia e mês. Sem
            // display_mask vale a máscara do idioma (fw#586).
            'date'      => self::_convertDate((string) $value, $props['database_mask'] ?? 'yyyy-mm-dd', (string) ($props['display_mask'] ?? '') ?: \Mad\Support\DateMask::date()),
            'datetime'  => self::_convertDatetime((string) $value, $props['database_mask'] ?? 'yyyy-mm-dd HH:MM:SS', (string) ($props['display_mask'] ?? '') ?: \Mad\Support\DateMask::datetime()),
            // time nao converte formato (display == banco), mas o campo vazio
            // precisa do mesmo NULL que date/datetime — '' nao e TIME valido.
            'time'      => ((string) $value === '') ? null : $value,
            // Numericos: valor passa CRU (a normalizacao decimal e contrato do
            // hidden rawValue dos blades money/numeric), so o vazio e coagido.
            'number', 'numeric', 'money', 'spinner',
            'range'     => self::_convertNumericEmpty($value, $props),
            // Escolha única (combo, radio, busca, seek): vazio vira NULL só
            // quando o campo declara `emptyAs` — os de BANCO declaram
            // (default 'null'); os de lista fixa não. Ver _convertChoiceEmpty.
            'select', 'radio', 'seek',
            'unique-search' => self::_convertChoiceEmpty($value, $props),
            // checkbox/switch: dual-value via value_on/value_off (TCheckButton-like).
            // Se $value bate exatamente com value_on, retorna value_on. Senao, value_off.
            // Fallback: '1'/'0' quando props nao registradas (uso legado).
            'switch'    => self::_resolveBooleanValue($value, $props['value_on'] ?? '1', $props['value_off'] ?? '0'),
            'checkbox'  => self::_resolveBooleanValue($value, $props['value'] ?? '1', $props['value_off'] ?? '0'),
            // `checkbox-group` estava FORA desta lista — e era o único
            // multi-seleção assim. O `mad-livewire.js` serializa
            // `.mad-checkbox-group` com `JSON.stringify`, então o valor chegava
            // como a STRING `'["7","8"]'` em vez do CSV que a família inteira
            // entrega. Quem lia com `explode(',')` — o padrão do produto —
            // produzia `['["7"', '"8"]']`, cujo `intval` é 0: a escolha do
            // usuário virava ZERO em silêncio (pego no downgrade da cobrança,
            // que desativava justamente quem o cliente marcou para ficar).
            //
            // O irmão `db-checkbox-group` renderiza o MESMO DOM
            // (`.mad-checkbox-group`), posta o MESMO JSON e já convertia: o
            // contrato da família sempre foi CSV, só esta linha não sabia.
            'checkbox-group',
            'checklist',
            'multi-search',
            'db-multi-search',
            // Lista ordenável: chega como JSON na ordem escolhida (fw#236).
            'sort-list',
            'db-checkbox-group' => self::_transformMultiSelect($value, (string) ($props['separator'] ?? '')),
            default     => $value,
        };

        return self::stripMaskValue($transformed, $props, $data);
    }

    /**
     * `strip-mask`: remove a máscara (tudo que não é dígito/letra) quando o
     * campo declarou `mask` + `stripMask` — o banco recebe '12345678901', não
     * '123.456.789-01'. Usado no getData() e no validate() (a validação confere
     * o MESMO valor que vai pro banco: `max` da coluna, `unique` contra as
     * linhas gravadas sem máscara).
     *
     * Não olha o `type`: `<mad-input-field>` registra o tipo HTML (`text`,
     * `tel`…) e `<mad-cep-field>`/`<mad-cnpj-field>` registram `text`. Um
     * `$type === 'input'` aqui deixava o strip-mask morto nos três — o CPF ia
     * pro banco com pontuação.
     *
     * Sem `mask` não remove nada: o valor não foi mascarado no client, e
     * "tirar a máscara" apagaria caractere legítimo do dado.
     *
     * Campo com `mask-by` (fórum #381/#391) não tem `mask` fixa: ela sai do
     * valor do campo de controle ENVIADO junto (`$data`), pelo mapa assinado
     * da tela. Sem os dados (ou valor fora do mapa) não há máscara e nada é
     * removido. Antes o strip-mask ficava morto nesses campos: o CNPJ
     * mascarado (18) caía no `max:14` da coluna.
     *
     * @param  array<string,mixed>  $data  dados do formulário (campo de controle do `mask-by`)
     */
    public static function stripMaskValue(mixed $value, array $props, array $data = []): mixed
    {
        if (!empty($props['maskBy'])) {
            $props = \Mad\Support\MadMask::resolveBy($props, $data);
        }
        if (empty($props['stripMask']) || empty($props['mask'])
            || !is_string($value) || $value === '') {
            return $value;
        }

        return \Mad\Support\MadMask::strip($value);
    }

    /**
     * Resolve valor de checkbox/switch com suporte a dual-value (value_on/value_off).
     *
     * Regras:
     * - Se $value bate exatamente com $valueOn (string compare): retorna $valueOn
     * - Se $value bate exatamente com $valueOff: retorna $valueOff
     * - Se $value e bool/int: usa truthiness ($value ? $valueOn : $valueOff)
     * - String vazia, null: retorna $valueOff
     * - Default: truthiness
     *
     * Suporta TCheckButton-like (indexValue / inactiveIndexValue como 'A'/'I')
     * sem quebrar uso legado (bool true/false → '1'/'0').
     */
    private static function _resolveBooleanValue(mixed $value, mixed $valueOn, mixed $valueOff): mixed
    {
        $on  = (string) $valueOn;
        $off = (string) $valueOff;
        if ($value === null || $value === '') {
            return $valueOff;
        }
        if (is_bool($value)) {
            return $value ? $valueOn : $valueOff;
        }
        $sval = (string) $value;
        if ($sval === $on)  { return $valueOn; }
        if ($sval === $off) { return $valueOff; }
        return $value ? $valueOn : $valueOff;
    }

    /**
     * Transforma valor de campo multi-select (checklist, multi-search, db-checkbox-group).
     * Aceita: array PHP, JSON string '["1","2"]', ou string CSV '1,2,3'.
     * Retorna: string CSV '1,2,3' (para persistência comma mode), unida pelo
     * `separator` do campo quando ele declara outro (`separator=";"` → '1;2;3').
     * O campo LÊ a coluna com esse separador: gravar com vírgula fazia a tela
     * seguinte ler a lista inteira como um item só (nada aparecia marcado).
     */
    private static function _transformMultiSelect(mixed $value, string $separator = ''): string
    {
        if (is_array($value)) {
            $arr = $value;
        } elseif (is_string($value) && str_starts_with($value, '[')) {
            $arr = json_decode($value, true) ?: [];
        } else {
            return (string) $value;
        }
        return implode($separator !== '' ? $separator : ',', array_filter(array_map('trim', array_map('strval', $arr)), fn($v) => $v !== ''));
    }

    /**
     * Máscara MAD → formato PHP date(). Cobre os tokens nas DUAS caixas:
     * os blades de date/datetime registram máscara minúscula ('yyyy-mm-dd
     * hh:ii') — um str_replace só de HH/MM/SS deixava 'hh'/'ii' crus no
     * formato e o DateTime::format duplicava hora/minuto no valor gravado
     * (ex: '09:00' → '0909:0000'). strtr não reaplica sobre o resultado.
     */
    private static function _maskToPhpFormat(string $mask): string
    {
        return strtr($mask, [
            'yyyy' => 'Y', 'yy' => 'y',
            'mm' => 'm', 'dd' => 'd',
            'HH' => 'H', 'hh' => 'H',
            'MM' => 'i', 'ii' => 'i',
            'SS' => 's', 'ss' => 's',
        ]);
    }

    /**
     * Campo NUMERICO vazio → NULL (default), 0 ou '' conforme `empty-as`.
     *
     * O valor preenchido passa CRU: quem normaliza o decimal e o hidden
     * `rawValue` dos blades money/numeric, nao o servidor (ver os testes de
     * passthrough em MadFormRegistryTransformTest). Aqui so o VAZIO muda.
     *
     * Por que NULL: `''` nao e literal numerico em banco nenhum. Medido em
     * 2026-09-09, coluna NULLABLE:
     *   MariaDB 11.4 estrito → 1366 Incorrect integer/decimal value: ''
     *   PostgreSQL 17        → 22P02 invalid input syntax for type integer: ""
     *   SQLite               → aceita e GRAVA o texto '' na coluna INTEGER;
     *                          `IS NULL` da falso e `WHERE qtd > 0` CASA a
     *                          linha (TEXT > numero no ordering do SQLite).
     * O SQLite e o pior dos tres: nao acusa nada no dev/CI e mente no filtro.
     *
     * `empty-as` existe para o unico caso em que a coercao quebra codigo que
     * funcionava: campo numerico apontado para coluna de TEXTO `NOT NULL`,
     * que antes recebia `''` e agora recusaria o NULL.
     *   empty-as="null"  (default) → NULL
     *   empty-as="zero"            → 0    (coluna numerica NOT NULL sem default)
     *   empty-as="empty"           → ''   (comportamento legado)
     * Valor desconhecido cai no default — a prop nao inventa comportamento.
     */
    private static function _convertNumericEmpty(mixed $value, array $props): mixed
    {
        $isEmpty = $value === null
            || (is_string($value) && trim($value) === '');

        if (!$isEmpty) {
            return $value;
        }

        return match (strtolower((string) ($props['emptyAs'] ?? 'null'))) {
            'zero'  => 0,
            'empty' => '',
            default => null,
        };
    }

    /**
     * Campo de ESCOLHA ÚNICA em branco → NULL, 0 ou '' conforme `empty-as`.
     *
     * O combo opcional sem seleção posta `''` (a option placeholder). Num
     * campo de banco (`<mad-dbcombo-field>`, `<mad-dbunique-search-field>`,
     * `<mad-dbradio-field>`, `<mad-dbseek-field>`, `<mad-seek-field>`) o valor é
     * a CHAVE de outra tabela — e `''` não é chave de nada: coluna inteira
     * recusa (`invalid input syntax for type integer: ""` no PostgreSQL, 1366
     * no MariaDB estrito) e o salvar quebra com erro de banco. NULL é "sem
     * vínculo". É também o que o Laravel entrega num request comum
     * (ConvertEmptyStringsToNull), que o POST do MadWire não atravessa.
     *
     * Por que SÓ quando o campo declara `emptyAs`:
     *   - os campos de banco registram `emptyAs` (default 'null');
     *   - os de LISTA FIXA (`<mad-select-field>`, `<mad-radio-field>`,
     *     `<mad-unique-search-field>`) não: lá `''` pode ser um valor escolhido
     *     de propósito (`:items="['' => 'Não informado', …]"`) numa coluna de
     *     texto NOT NULL — convertê-lo quebraria o que hoje funciona;
     *   - token antigo (sem a chave) mantém o comportamento de antes.
     *
     * Só a string vazia (ou só espaços) muda. Seleção múltipla chega como
     * array ou JSON (`'[]'`), nunca `''` — passa intacta, assim como qualquer
     * valor preenchido (inclusive `'0'`).
     *   empty-as="null"  (default dos campos de banco) → NULL
     *   empty-as="zero"                                → 0
     *   empty-as="empty"                               → ''  (comportamento antigo)
     */
    private static function _convertChoiceEmpty(mixed $value, array $props): mixed
    {
        if (!array_key_exists('emptyAs', $props)) {
            return $value;
        }
        if (!is_string($value) || trim($value) !== '') {
            return $value;
        }

        return match (strtolower((string) $props['emptyAs'])) {
            'zero'  => 0,
            'empty' => '',
            default => null,
        };
    }

    /**
     * Converte data no formato de display (dd/mm/yyyy) para o formato do banco.
     *
     * Campo vazio vira NULL, não ''. String vazia NUNCA é data válida: num
     * MySQL/MariaDB em modo estrito o INSERT com '' numa coluna DATE nullable
     * estoura `SQLSTATE[22007] 1292 Incorrect date value: ''`, e fora do modo
     * estrito grava o lixo '0000-00-00'. NULL é a representação correta de
     * "sem data" nos dois casos.
     */
    private static function _convertDate(string $value, string $dbMask, string $displayMask = ''): ?string
    {
        if ($value === '') {
            return null;
        }
        $fmt = \Mad\Support\DateMask::toPhp($displayMask ?: \Mad\Support\DateMask::date());
        $dt = \DateTime::createFromFormat('!' . $fmt, $value);
        // O PHP aceita 31/02 e devolve 03/03: data que não volta igual não
        // existe e passa crua — quem grava a recusa (MadForm::fillRecord).
        if (!$dt || $dt->format($fmt) !== $value) {
            return $value;
        }
        return $dt->format(self::_maskToPhpFormat($dbMask));
    }

    /**
     * Converte datetime no formato de display (dd/mm/yyyy hh:ii[:ss]) para o
     * formato do banco. Valor que não casa com o display (ex: já veio no
     * formato do banco via form->set) passa cru. Vazio vira NULL — ver
     * _convertDate().
     */
    private static function _convertDatetime(string $value, string $dbMask, string $displayMask = ''): ?string
    {
        if ($value === '') {
            return null;
        }
        $fmt = \Mad\Support\DateMask::toPhp($displayMask ?: \Mad\Support\DateMask::datetime());
        // A máscara sem segundos também aceita o texto com segundos (o valor
        // que volta do banco/servidor já formatado).
        $formats = [$fmt];
        if (str_contains($fmt, 'i') && !str_contains($fmt, 's')) {
            $formats[] = $fmt . ':s';
        }
        $dt = false;
        foreach ($formats as $f) {
            $try = \DateTime::createFromFormat('!' . $f, $value);
            // Data (ou hora) que não existe passa crua — ver _convertDate().
            if ($try && $try->format($f) === $value) {
                $dt = $try;
                break;
            }
        }
        if (!$dt) {
            return $value;
        }
        return $dt->format(self::_maskToPhpFormat($dbMask));
    }
}