<?php
namespace Mad\Component;
use Mad\Form\MadForm;
use Mad\Form\MadFormRegistry;
use Mad\Form\MadValidationException;
use Mad\Form\FieldListColumn;
use Mad\Http\MadResponse;
use Mad\Http\CurrentControl;
use Mad\Http\MadStateCrypt;
use Mad\Security\PermissionGate;
use Mad\Ui\MadAction;
use Mad\Ui\MadForbidden;
use Mad\Registry\MadVarRegistry;


/**
 * MadComponentHandler — processa requisições AJAX dos componentes reativos.
 *
 * O cliente envia:
 *   mad_state   → string base64 criptografada (classe + estado atual)
 *   mad_id      → id do componente no DOM
 *   mad_action  → nome do método público a chamar (opcional)
 *   mad_params  → JSON com os parâmetros do método (opcional)
 *   mad_model[] → array de propriedades mad:model vindas do formulário
 *
 * Responde com JSON:
 *   { "id": "mc_xxx", "html": "<div>...</div>" }
 *   ou em caso de erro:
 *   { "error": "mensagem" }
 *
 * Como registrar num endpoint dedicado:
 *   if ($_POST['__mad_component'] ?? false) {
 *       \Mad\Component\MadComponentHandler::handle();
 *   }
 */
class MadComponentHandler
{
    /**
     * Métodos declarados na base que continuam abrindo pela URL.
     * `show` é o método padrão de {@see MadAction}; `onShow` é o alvo dos links
     * `Tela::onShow` gravados em Blade (ex.: "Trocar unidade" do casco), e a base
     * o declara vazio para a tela que não o sobrescreve abrir normalmente.
     */
    private const URL_BASE_METHODS = ['show', 'onShow'];

    /**
     * Ações que as telas prontas do framework (listagem, painel, calendário,
     * kanban, agenda, PDV…) e os serviços de busca oferecem pelo endereço.
     *
     * Método do framework fora desta lista não abre por URL: os demais públicos
     * existem para o Blade e para o PHP da tela. Ação nova que precise de
     * endereço entra aqui. Método escrito na tela do app não depende da lista.
     */
    private const URL_FRAMEWORK_ACTIONS = [
        // filtros, período e recarga
        'onFiltrar', 'onAtualizar', 'onRefresh', 'onReload', 'onLimpar', 'refresh',
        'setMesAno', 'setProp', 'clearFilter', 'onToggleWidget',
        // listagem
        'onSearch', 'onSearchTerm', 'onPage', 'onPerPage', 'onSort',
        'onFilter', 'onClearFilter', 'onClearAllFilters', 'onColFilter', 'onClearColFilter',
        'onExportCSV', 'onExportXLSX', 'onExportPDF',
        'onMadGridDelete', 'onMadGridDuplicate', 'onMadGridTotals', 'onMadRowCount', 'onInlineSave', 'onReorder', 'onGridWindow',
        'onBulkOpen', 'onBulkRun', 'onBulkStep', 'onBulkSelectAll', 'onSelect',
        'onCustomFilterApply', 'onCustomFilterRemove', 'onCustomFilterClear', 'onCustomFilterMatch', 'onCustomFilterCount',
        'onSavedFilterSave', 'onSavedFilterApply', 'onSavedFilterDelete', 'onSavedFilterDefault', 'onSavedFilterRename',
        'onGridViewSave', 'onGridViewApply', 'onGridViewReset', 'onGridViewDelete', 'onGridViewDefault',
        'onGridViewRename', 'onGridViewSync',
        // calendário, gantt, kanban, agenda, organograma
        'getEvents', 'onAddEvent', 'onDayClick', 'onSlotClick', 'onEventClick', 'onEventUpdate', 'onTaskUpdate',
        'onCardMove', 'onStageMove', 'onLoadMore',
        'onAgendaLoad', 'onAgendaMove', 'onAgendaResize',
        'onLoadChildren', 'onReparent',
        // PDV, planilha, conciliação, grade da semana, mural
        'onProductLookup', 'onComposeItem', 'onItemOptions', 'onFinalizeSale',
        'onValidateBatch', 'onSaveBatch',
        'onAutoMatch', 'onManualMatch', 'onConfirmGroup', 'onConfirmAll', 'onRejectGroup', 'onUnmatch',
        'onWeekGo', 'onWeekCell', 'onWeekNote', 'onWeekCopy',
        'onNoteMove', 'onNoteText', 'onNoteColor', 'onNoteAdd', 'onNoteDelete',
        // serviços de busca (/app/services/…)
        'load', 'tree', 'resolve', 'onRun',
    ];

    /**
     * Ponto de entrada HTTP.
     * Deve ser chamado antes de qualquer saída HTML.
     */
    public static function handle(): void
    {
        // Descarta qualquer output acumulado antes desta chamada
        // (erros PHP com display_errors, buffers do framework legado, BOM, etc.)
        // Isso é o mesmo que o Livewire/Laravel fazem internamente.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/json; charset=utf-8');

        // Captura qualquer saida acidental durante process() (warnings/notices
        // com display_errors=on, echos/prints, etc) pra nao corromper o JSON.
        ob_start();

        try {
            $result = self::process($_POST);

            // Recusa por permissão carimba o status (403). É de transporte:
            // sai no cabeçalho, não no corpo — quem monitora precisa ver a
            // negativa, e o front continua lendo só `error`.
            if (isset($result['status'])) {
                http_response_code((int) $result['status']);
                unset($result['status']);
            }

            $stray = ob_get_clean();

            $debugPayload = \Mad\Service\MadLogService::getDebugPayload();
            if ($debugPayload) {
                $result['_debug'] = $debugPayload;
            }

            // Se houve warning/notice/echo solto, injeta modal de erro no
            // comeco dos ops pra o dev enxergar (em vez de corromper o JSON).
            if ($stray !== '' && $stray !== false) {
                $result = self::_prependStrayOutputModal($result, $stray);
            }

            $json = json_encode(\Mad\Security\RecordOutput::plain($result), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            echo $json;
        } catch (\Throwable $e) {
            $stray = ob_get_clean();
            http_response_code(500);
            // Código para o suporte (fw#642), como no MadAppController.
            $errorId = \Mad\Ui\MadErrorPage::errorId($e);
            \Mad\Ui\MadErrorPage::reportUnhandled($e, $errorId, self::wireErrorContext($_POST));
            $payload = self::exceptionPayload($e, $_POST, $errorId);
            if ($stray !== '' && $stray !== false) {
                $payload['error'] .= "\n\nOutput capturado:\n" . strip_tags($stray);
                if (isset($payload['_exception'])) {
                    $payload['_exception']['stray_output'] = strip_tags($stray);
                }
            }
            echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        }

        exit;
    }

    /**
     * Payload JSON de uma exception não tratada no ciclo wire.
     *
     * O front (MadErrorModal, em mad-livewire.js) usa `_exception` para abrir o
     * modal 90×90 com trace + snippet e gerar o markdown pro agente de IA.
     *
     * Detalhes (arquivo, linha, trace, snippet) SÓ vão com APP_DEBUG ligado —
     * em produção volta apenas a mensagem genérica.
     *
     * Com `$errorId` (o código que foi para o log, fw#642) a frase genérica
     * termina com "Código para o suporte: E-7K2Q9" — o front a mostra num
     * diálogo de erro — e o `_exception` do desenvolvedor leva o `error_id`.
     *
     * @param array<string,mixed> $post $_POST do request wire (contexto)
     * @return array{error:string,error_id?:string,title?:string,warning?:bool,_exception?:array<string,mixed>}
     */
    public static function exceptionPayload(\Throwable $e, array $post = [], ?string $errorId = null): array
    {
        // Conta do Teste Online sem espaço: o banco recusou o registro novo. Não
        // é defeito da tela — nem o modal do desenvolvedor, nem o código de
        // suporte ajudam. O aviso diz o que aconteceu e o que fazer.
        if (\Mad\Ui\MadDbErrorMessage::isStorageFull($e)) {
            return [
                'error'   => \Mad\Support\MadStorageSpace::recordMessage(),
                'title'   => \Mad\Support\MadStorageSpace::title(),
                'warning' => true,
            ];
        }

        if (!self::_debugEnabled()) {
            if ($errorId !== null && $errorId !== '') {
                $title = mad_t('mad.error.title');

                return [
                    'error'    => \Mad\Ui\MadUserError::withSupportCode(\Mad\Ui\MadUserError::friendly(), $errorId),
                    'error_id' => $errorId,
                    'title'    => ($title === '' || $title === 'mad.error.title') ? 'Erro' : $title,
                ];
            }

            return ['error' => 'Erro interno no servidor. Consulte o log da aplicação.'];
        }

        // Tela do DESENVOLVEDOR: o detalhe técnico aparece, os segredos não. A
        // mensagem de um erro de banco traz o SQL com os valores (o hash da
        // senha, num INSERT de usuário) — sai pelo MadErrorRedactor.
        $message = \Mad\Ui\MadErrorRedactor::message($e);

        $exception = [
            'type'      => get_class($e),
            'message'   => $message,
            'code'      => $e->getCode(),
            'file'      => self::_relPath($e->getFile()),
            'line'      => $e->getLine(),
            'php'       => PHP_VERSION,
            'laravel'   => function_exists('app') ? app()->version() : '',
            'framework' => class_exists(\Mad\Support\MadFramework::class)
                ? \Mad\Support\MadFramework::version()
                : '',
            'action'    => isset($post['mad_action']) ? (string) $post['mad_action'] : '',
            'component' => isset($post['mad_id']) ? (string) $post['mad_id'] : '',
            'snippet'   => self::_sourceSnippet($e->getFile(), $e->getLine()),
            'trace'     => self::_traceLines($e),
        ];
        if ($errorId !== null && $errorId !== '') {
            $exception['error_id'] = $errorId;
        }

        $prev = $e->getPrevious();
        if ($prev instanceof \Throwable) {
            $exception['previous'] = get_class($prev) . ': ' . \Mad\Ui\MadErrorRedactor::message($prev)
                . ' (' . self::_relPath($prev->getFile()) . ':' . $prev->getLine() . ')';
        }

        return [
            'error'      => get_class($e) . ': ' . $message,
            '_exception' => $exception,
        ];
    }

    /**
     * Tela e ação de uma chamada do wire que falhou, para a linha do log do
     * código de suporte (fw#642). A tela vem do estado já decifrado (a classe
     * que estava rodando); a ação, do pedido. Nunca lança.
     *
     * @param array<string,mixed> $post $_POST do request wire
     * @return array<string,string>
     */
    public static function wireErrorContext(array $post): array
    {
        $out = [];
        try {
            $class = CurrentControl::get();
            if (is_string($class) && $class !== '') {
                $out['component'] = $class;
            }
        } catch (\Throwable) {
            // sem a tela: segue com a ação
        }
        $action = $post['mad_action'] ?? '';
        if (is_string($action) && $action !== '' && strlen($action) <= 120) {
            $out['action'] = $action;
        }

        return $out;
    }

    /** APP_DEBUG ligado? (config quando há Laravel; env como fallback) */
    private static function _debugEnabled(): bool
    {
        if (function_exists('config')) {
            return (bool) config('app.debug', false);
        }
        $env = getenv('APP_DEBUG');
        return $env !== false && filter_var($env, FILTER_VALIDATE_BOOLEAN);
    }

    /** Caminho relativo à raiz do projeto (não vaza a árvore do servidor). */
    private static function _relPath(string $path): string
    {
        $base = function_exists('base_path') ? base_path() : '';
        if ($base !== '' && str_starts_with($path, $base)) {
            return ltrim(substr($path, strlen($base)), '/\\');
        }
        return $path;
    }

    /** Linhas ao redor da origem do erro, numeradas (contexto pro agente). */
    private static function _sourceSnippet(string $file, int $line, int $radius = 8): string
    {
        if ($file === '' || !is_file($file) || !is_readable($file) || filesize($file) > 2_000_000) {
            return '';
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if ($lines === false) return '';

        $start = max(0, $line - $radius - 1);
        $end   = min(count($lines) - 1, $line + $radius - 1);
        $out   = [];

        for ($i = $start; $i <= $end; $i++) {
            $marker = ($i + 1 === $line) ? '>' : ' ';
            $out[]  = sprintf('%s %5d | %s', $marker, $i + 1, $lines[$i]);
        }

        return implode("\n", $out);
    }

    /**
     * Stack trace em linhas, com caminhos relativos e limite de frames.
     *
     * SEM os argumentos de cada chamada: `getTraceAsString()` escreve o começo
     * de cada texto passado como argumento — a senha digitada no login, o
     * valor de um `set('password', …)`.
     *
     * @return string[]
     */
    private static function _traceLines(\Throwable $e, int $max = 40): array
    {
        $base  = function_exists('base_path') ? base_path() : '';
        $lines = explode("\n", $e->getTraceAsString());
        $lines = array_map(
            static fn ($l) => preg_replace('/^(#\d+ (?:.*?\(\d+\)|\[internal function\]): (?:\{[^}]*\}|[^({])*)\(.*\)$/s', '$1()', $l) ?? $l,
            $lines,
        );

        if ($base !== '') {
            $lines = array_map(static fn ($l) => str_replace($base . DIRECTORY_SEPARATOR, '', $l), $lines);
        }

        if (count($lines) > $max) {
            $omitted = count($lines) - $max;
            $lines   = array_slice($lines, 0, $max);
            $lines[] = '… (' . $omitted . ' frames omitidos)';
        }

        return $lines;
    }

    /**
     * {@see self::process()} com a saída solta capturada — para as portas
     * Laravel do wire (`MadAppController::wire`, `MadSiteWireController`), que
     * devolvem um JsonResponse em vez de ecoar como o {@see self::handle()}.
     *
     * Sem o buffer, um `MadResponse::emit()` (ou echo/print) dentro da ação
     * saía ANTES do JSON: o PHP acusava "headers already sent", a resposta da
     * ação se perdia e o front recebia só o `<script>`, que rodava fora do
     * componente — um `closeDrawer()` ali não achava a gaveta. Agora a saída
     * vira ops pela mesma regra do handle(): `<script>` → op `script` (roda com
     * o escopo do componente), texto solto → diálogo só com `app.debug`.
     *
     * Exception: a saída parcial é descartada e a exception segue para quem
     * chamou (que monta o JSON de erro).
     *
     * @param  array<string,mixed>  $data  $_POST do wire
     * @return array<string,mixed>
     */
    public static function processCapturingOutput(array $data): array
    {
        $level = ob_get_level();
        ob_start();
        try {
            $result = self::process($data);
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }

        // A ação pode ter aberto buffers próprios sem fechar: junta tudo, na
        // ordem em que foi escrito (o buffer de fora veio antes).
        $stray = '';
        while (ob_get_level() > $level) {
            $stray = (string) ob_get_clean() . $stray;
        }

        return $stray !== '' ? self::_prependStrayOutputModal($result, $stray) : $result;
    }

    /**
     * Ponte de teste para {@see self::_prependStrayOutputModal()}.
     *
     * O método é privado (e continua) porque ninguém de fora deve montar o
     * diálogo; o que o teste precisa provar é a REGRA — warning do PHP, que
     * carrega caminho de arquivo, não chega à tela com `app.debug` desligado.
     *
     * @param  array<string,mixed>  $result
     * @return array<string,mixed>
     */
    public static function _prependStrayOutputModalForTest(array $result, string $stray): array
    {
        return self::_prependStrayOutputModal($result, $stray);
    }

    /**
     * Adiciona um op de modal de erro com o output capturado no topo da lista
     * de ops, convertendo o handler em partial response quando necessario.
     */
    private static function _prependStrayOutputModal(array $result, string $stray): array
    {
        // Separa <script>...</script> (JS legitimo — download legado, abertura de pagina legada,
        // etc) do resto (warnings/notices/echos). Scripts sao executados como
        // op 'script'; o resto vira dialog de erro pro dev enxergar.
        $scriptJs = '';
        $clean = preg_replace_callback(
            '#<script\b[^>]*>(.*?)</script>#is',
            function ($m) use (&$scriptJs) {
                $scriptJs .= trim($m[1]) . "\n";
                return '';
            },
            $stray
        );

        $ops = (isset($result['ops']) && is_array($result['ops'])) ? $result['ops'] : [];

        // Texto solto sobrando (fora de <script>) = warning/notice/echo indevido.
        $remaining = trim(strip_tags((string) $clean));
        // Warning/notice do PHP carrega CAMINHO DE ARQUIVO e linha
        // ("Undefined array key ... in /var/www/app/control/Foo.php on line 12").
        // É diagnóstico de desenvolvedor: com `app.debug` desligado vai só para
        // o log, nunca para o diálogo na tela do usuário. Os <script> legítimos
        // (download, abertura de tela legada) continuam executando.
        if ($remaining !== '' && ! self::_debugEnabled()) {
            try {
                if (function_exists('logger')) {
                    logger()->warning('[mad-wire] saída PHP durante a requisição: ' . $remaining);
                }
            } catch (\Throwable $ignored) {
                // silêncio deliberado
            }
            $remaining = '';
        }
        if ($remaining !== '') {
            $js = 'MadDialog.show(' . json_encode([
                'type'    => 'error',
                'title'   => 'PHP output durante requisição',
                'message' => $remaining,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ')';
            array_unshift($ops, ['op' => 'script', 'content' => $js]);
        }

        // Scripts legitimos — executam apos o morph/aplicacao do html.
        $scriptJs = trim($scriptJs);
        if ($scriptJs !== '') {
            // Detecta __mad_error(...) / __mad_message(...) / __mad_warning(...)
            // emitidos por TExceptionView / TMessage em modo debug. Essas funcoes dependem
            // de bootbox+jquery (nao garantidos em telas MadComponent) e "somem" no eval
            // silencioso do op 'script'. Convertemos em op 'alert' (MadDialog.show),
            // que e sempre visivel no contexto MAD.
            $alertOps = self::_extractMadDialogCalls($scriptJs, $scriptJs);

            foreach ($alertOps as $alertOp) {
                array_unshift($ops, $alertOp);
            }

            if ($scriptJs !== '') {
                $ops[] = ['op' => 'script', 'content' => $scriptJs];
            }
        }

        if (!empty($ops)) {
            $result['ops'] = $ops;
        }
        return $result;
    }

    /**
     * Extrai chamadas __mad_error/__mad_message/__mad_warning do script
     * e as transforma em ops 'alert' (MadDialog.show), que sao sempre visiveis.
     * O script $js e modificado por referencia — as chamadas extraidas sao removidas.
     *
     * @return array<int, array{op:string,type:string,title:string,message:string}>
     */
    private static function _extractMadDialogCalls(string $jsIn, string &$jsOut): array
    {
        $out = [];
        $typeMap = [
            '__mad_error'   => 'error',
            '__mad_warning' => 'warning',
            '__mad_message' => 'info',
        ];

        // Casa chamadas tipo:  __mad_error('titulo', 'mensagem' [, callback]) ;
        // (aspas simples, com escapes \' ou \\)  — padrao emitido pelo gerador de scripts legado.
        $pattern = '/\b(__mad_(?:error|warning|message))\s*\(\s*\'((?:\\\\.|[^\'\\\\])*)\'\s*,\s*\'((?:\\\\.|[^\'\\\\])*)\'\s*(?:,\s*[^)]*)?\)\s*;?/s';

        $jsOut = preg_replace_callback(
            $pattern,
            function ($m) use (&$out, $typeMap) {
                $fn      = $m[1];
                $title   = stripslashes($m[2]);
                $message = stripslashes($m[3]);
                $type    = $typeMap[$fn] ?? 'info';

                $out[] = [
                    'op'      => 'alert',
                    'type'    => $type,
                    'title'   => $title,
                    'message' => $message,
                ];
                return '';
            },
            $jsIn
        );

        $jsOut = trim((string) $jsOut);
        return $out;
    }

    /**
     * Processa os dados recebidos e retorna o array de resposta.
     * Separado de handle() para facilitar testes.
     *
     * @param  array $data Normalmente $_POST
     * @return array { id, html } ou { error }
     */
    /**
     * Resposta do wire para a requisição que passou do `post_max_size` do PHP
     * (corpo descartado: `$_POST` e `$_FILES` vazios) — ou null quando não é o
     * caso. Aviso, não erro de sistema: diz o tamanho enviado e o limite.
     *
     * @return array{error:string,title:string,warning:bool,status:int}|null
     */
    public static function oversizedPostPayload(): ?array
    {
        $message = \Mad\Form\MadUploadRules::oversizedPost();
        if ($message === null) {
            return null;
        }

        return [
            'error'   => $message,
            'title'   => \Mad\Form\MadUploadRules::oversizedTitle(),
            'warning' => true,
            'status'  => 413,
        ];
    }

    public static function process(array $data): array
    {
        // ── 1. Descriptografar estado ──────────────────────────────────────────
        $token = $data['mad_state'] ?? '';
        if (!$token) {
            // Requisição acima do `post_max_size`: o PHP descartou o corpo
            // inteiro (por isso não há estado). O usuário precisa saber que
            // foi o tamanho do envio — e que nada foi salvo.
            return self::oversizedPostPayload() ?? ['error' => 'mad_state ausente'];
        }

        $decoded = MadStateCrypt::decrypt($token);
        if (!$decoded) {
            return ['error' => 'mad_state inválido ou expirado'];
        }

        $class = $decoded['class'] ?? '';
        $state = $decoded['state'] ?? [];
        CurrentControl::set($class ?: null); // p/ class_name dos logs de auditoria
        $id    = $data['mad_id'] ?? '';

        // ── 2. Validar classe ──────────────────────────────────────────────────
        if (!self::_isValidComponent($class)) {
            return ['error' => "Classe inválida: {$class}"];
        }

        // ── 2b. Ordem das gravações entre abas (fw#362) ───────────────────────
        // Chamada com `{ key, seq: true }`: gravação mais velha que a última
        // aceita da mesma chave (outra aba/janela) é recusada sem rodar a ação.
        $seqKey = isset($data['mad_seq_key']) && is_string($data['mad_seq_key']) ? $data['mad_seq_key'] : '';
        if ($seqKey !== '' && !MadWriteOrder::admit($class, $seqKey, (int) ($data['mad_seq'] ?? 0))) {
            return [
                'error'  => mad_t('mad.error.stale_write'),
                'stale'  => true,
                'status' => 409,
            ];
        }

        // Central de Comando: a regra do aplicativo, antes de criar o componente.
        if (\Mad\Security\OwnerScreen::refuses($class)) {
            return MadForbidden::wirePayload() + ['status' => 403];
        }

        // ── 3. Hidratar componente ─────────────────────────────────────────────
        /** @var MadComponent $component */
        $component = new $class();
        $component->boot();          // toda requisição AJAX
        $component->_setState($state);
        // Arquivo guardado no banco: o código da tela recebe um caminho que existe.
        $dbForms = array_filter(get_object_vars($component), static fn ($p): bool => $p instanceof \Mad\Form\MadForm);
        if ($dbForms !== [] && self::_runsOwnCode($component, (string) ($data['mad_action'] ?? ''))) {
            foreach ($dbForms as $_dbForm) {
                $_dbForm->openDbFiles();
            }
        }
        $component->hydrate();       // após restaurar o estado
        foreach ($dbForms as $_dbForm) {
            $_dbForm->screenOpened($component->_recordId(...));
        }
        if ($id) {
            $component->_setId($id);
        }

        // O que a AÇÃO desenhar fora do render (um trecho devolvido por
        // `->html()`, um MadConfirm com campos) é declarado no formulário
        // desta tela.
        MadFormRegistry::actingComponent($component);

        // Restaura forward params persistidos no state do componente
        $fwd = $component->_getForwardParams();
        if (!empty($fwd)) {
            MadAction::setForwardParams($fwd);
        }

        // ── 4. Aplicar valores mad:model (dispara updating/updated hooks) ──────
        $modelValues = [];
        if (!empty($data['mad_model']) && is_array($data['mad_model'])) {
            $modelValues = $data['mad_model'];
        }
        if ($modelValues) {
            $component->_applyModelValues($modelValues);
        }
        // Campo HTML do <mad-form> com name e sem mad:model: o navegador não o
        // mandou e diz quais são (só o nome), para o aviso no log (fw#665).
        if (isset($data['mad_unbound'])) {
            $component->_warnUnboundFields($data['mad_unbound']);
        }

        // ── 4b. Aplicar dados de field-lists (rows Alpine) ─────────────────────
        if (!empty($data['mad_field_lists'])) {
            $flData = json_decode($data['mad_field_lists'], true);
            if (is_array($flData)) {
                $component->_setFieldListData($flData);
            }
        }

        // ── 4c. Aplicar dados de detail-forms (rows Alpine) ──────────────────
        if (!empty($data['mad_detail_forms'])) {
            $dfData = json_decode($data['mad_detail_forms'], true);
            if (is_array($dfData)) {
                $component->_setFieldListData($dfData);
            }
        }

        // Campo de arquivo guardado no banco não recebe valor do navegador, por canal nenhum.
        foreach ($dbForms as $_dbForm) {
            $_dbForm->keepDbFiles();
        }

        // ── 5. Chamar action se fornecida ──────────────────────────────────────
        $result     = null;
        $action     = $data['mad_action'] ?? '';
        $stateAntes = $component->_getState(); // snapshot antes da action
        $recordAntes = $component->_recordId();

        // APM (MadTrace) — route real da acao reativa: Classe::acao
        if (class_exists('MadTrace')) {
            \MadTrace::setTransactionName($action ? "{$class}::{$action}" : $class);
            \MadTrace::setTransactionType('web');
        }

        if ($action) {
            // ── Handler interno: auto-load dependent options (Camada 3) ──────
            if ($action === '_madFlDependentOptions') {
                $params   = json_decode($data['mad_params'] ?? '{}', true);
                $response = FieldListColumn::_autoLoadDependentOptions($params ?: []);
                return [
                    'partial'   => true,
                    'id'        => $component->_getId(),
                    'mad_state' => $component->_encryptState(),
                    'ops'       => $response->getOps(),
                ];
            }

            // ── Handler interno: resolve colunas de apresentação do detail ───
            // A linha criada no navegador ("Adicionar") não tem a coluna de
            // caminho de relacionamento — o cliente não percorre relação. Aqui
            // o servidor resolve e devolve um patch por `__id`.
            if ($action === '_madDfResolveDisplay') {
                $decoded = json_decode($data['mad_params'] ?? '{}', true);
                $params  = is_array($decoded) ? $decoded : [];
                // MadWire.call manda os params numa lista; aceita os dois formatos.
                if (isset($params[0]) && is_array($params[0])) {
                    $params = $params[0];
                }

                $detail = $params['detail'] ?? '';
                // Várias linhas incluídas juntas (`multi-add`, fórum #593): `rows`
                // com {row_id, row} de cada uma, num pedido só.
                $batch  = $params['rows'] ?? [['row_id' => $params['row_id'] ?? '', 'row' => $params['row'] ?? []]];
                if (!is_string($detail) || !is_array($batch) || count($batch) > self::DF_BATCH_MAX) {
                    return ['error' => 'Parâmetros inválidos em _madDfResolveDisplay'];
                }
                foreach ($batch as $item) {
                    if (!is_array($item) || !is_string($item['row_id'] ?? null) || !is_array($item['row'] ?? null)) {
                        return ['error' => 'Parâmetros inválidos em _madDfResolveDisplay'];
                    }
                }

                // O registry do form NÃO sobrevive entre requests: quem o carrega
                // é o token `__mad_form` (MadWire.call já o posta junto). Sem isto
                // `$detailForms` está vazio no AJAX e a resolução devolve [] —
                // célula continua vazia, sem erro nenhum.
                MadFormRegistry::fromRequest();

                $response = new MadResponse();
                foreach ($batch as $item) {
                    $row    = $item['row'];
                    $values = MadFormRegistry::resolveDetailDisplay($detail, $row);
                    // Coluna com transformador de classe / mídia / ícone (fórum #457):
                    // só o servidor formata. O transformador é o que a tela declarou
                    // (estado cifrado); do navegador vem só o detail e a linha.
                    $fmt = MadFormRegistry::resolveDetailFormat($detail, array_merge($row, $values));
                    if ($fmt) {
                        $values['__fmt'] = $fmt;
                    }
                    $response->dfDisplay($detail, $item['row_id'], $values);
                }

                return [
                    'partial'   => true,
                    'id'        => $component->_getId(),
                    'mad_state' => $component->_encryptState(),
                    'ops'       => $response->getOps(),
                ];
            }

            // ── Vários itens de uma vez com before-add (fórum #593) ──────────
            // `multi-add` no editor do detalhe: o navegador manda as linhas
            // marcadas num pedido só e o before-add roda linha a linha
            // (_dfAddMany). Daqui em diante o pedido É a ação do before-add:
            // passa pelos mesmos portões do Adicionar de um item (exposição,
            // somente leitura, permissão por ação).
            $dfBatch = null;
            if ($action === '_madDfAddMany') {
                $dfBatch = self::_dfBatchFrom($data);
                if (is_string($dfBatch)) {
                    return ['error' => $dfBatch];
                }
                $action = $dfBatch['method'];
            }

            // `<mad-pdv>`/`<mad-agenda>`/`<mad-reconcile>` embutidos numa tela
            // comum: as ações deles chegam à tela, que não as tem — o
            // componente atende (a config vem da tela, redesenhada a seco).
            $target = $component;
            if (!self::isInvokableAction($class, $action)) {
                $target = \Mad\Pdv\MadPdvComponent::_embeddedFor($component, $action)
                    ?? \Mad\Agenda\MadAgenda::_embeddedFor($component, $action)
                    ?? \Mad\Reconcile\MadReconcile::_embeddedFor($component, $action);
                if ($target === null) {
                    return ['error' => "Método não permitido: {$action}"];
                }
            }

            // ── Permissão POR AÇÃO (fase contextual) ─────────────────────────
            // Só aqui, com o componente já hidratado, dá para saber se um
            // "Salvar" é inclusão ou edição — e é por isso que esta checagem
            // não cabe no gate de entrada (que só vê a classe e o nome do
            // método). Vale também para o <mad-grid> declarativo, que roda numa
            // classe do framework e informa a tela dona por _permOwner().
            // A recusa diz O QUE foi recusado ("Sem permissão para excluir"),
            // não "você não tem acesso a esta tela" — a tela ABRIU, contradizer
            // isso parece defeito do sistema em vez de regra do perfil.
            // Registro aberto pela ação Visualizar (fórum #351): só leitura.
            // Salvar, incluir, editar, excluir e ações próprias da tela são
            // recusados aqui — o modo vem do estado criptografado, e esconder
            // o botão não basta.
            if (method_exists($component, 'isViewOnly') && $component->isViewOnly()
                && \Mad\Form\ViewOnly::refuses($action, $component)) {
                return \Mad\Form\ViewOnly::wirePayload();
            }

            $negada = PermissionGate::deniedActionKey($component, $action);
            if ($negada !== null) {
                return MadForbidden::wirePayload($negada, PermissionGate::actionOwners($component)) + ['status' => 403];
            }

            $params = [];
            if (!empty($data['mad_params'])) {
                $decoded_params = json_decode($data['mad_params'], true);
                if (is_array($decoded_params)) {
                    $params = $decoded_params;
                }
            }
            $params = self::isoChangedDate($params, (string) ($data['mad_change_field'] ?? ''));
            if ($dfBatch !== null) {
                $params = []; // as linhas vão uma a uma ao before-add (_dfAddMany)
            }

            // ── 5a. File change callback: staging do arquivo no scratch ──────
            // Detecta quando o primeiro param é o nome de um campo em $_FILES
            // (enviado pelo _fireMadChange do JS: MadWire.call(wrapper, action, [fieldName])).
            // O arquivo vai pro disco de scratch (MadScratchStorage, chave
            // "mad_uploads/<nome>") e a AÇÃO recebe a CHAVE — quem consome lê
            // via Storage (ex.: DataImportForm::onUpload).
            $triggerField = $params[0] ?? '';
            if ($triggerField && !empty($_FILES) && isset($_FILES[$triggerField])) {
                $fileData = $_FILES[$triggerField];
                // O PHP recusou o arquivo (acima do limite do servidor, envio
                // interrompido): a ação receberia o NOME do campo no lugar do
                // arquivo e não faria nada. Avisa em vez de seguir calado.
                foreach (\Mad\Form\MadUploadRules::entries($fileData) as $_sent) {
                    $_problem = \Mad\Form\MadUploadRules::phpProblem($_sent['error'], $_sent['name']);
                    if ($_problem !== null) {
                        return ['error' => $_problem, 'title' => \Mad\Form\MadUploadRules::refusedTitle(), 'warning' => true];
                    }
                }
                $scratch  = \Mad\Service\MadScratchStorage::disk();
                // Limpeza probabilística: remove staged > 1h (1 em 50 requests)
                if (rand(1, 50) === 1) {
                    foreach ($scratch->files('mad_uploads') as $_old) {
                        if ($scratch->lastModified($_old) < time() - 3600) {
                            $scratch->delete($_old);
                        }
                    }
                }
                if (is_array($fileData['tmp_name'])) {
                    $paths = [];
                    foreach ($fileData['tmp_name'] as $i => $tmpName) {
                        if (empty($tmpName) || $fileData['error'][$i] !== UPLOAD_ERR_OK) continue;
                        $safeName = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileData['name'][$i]);
                        $key = "mad_uploads/{$safeName}";
                        if (\Mad\Service\MadScratchStorage::putUploaded($tmpName, $key)) {
                            $paths[] = $key;
                        }
                    }
                    if ($paths) $params[0] = $paths;
                } else {
                    if (!empty($fileData['tmp_name']) && $fileData['error'] === UPLOAD_ERR_OK) {
                        $safeName = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileData['name']);
                        $key = "mad_uploads/{$safeName}";
                        if (\Mad\Service\MadScratchStorage::putUploaded($fileData['tmp_name'], $key)) {
                            $params[0] = $key;
                        }
                    }
                }
            }

            // ── 5b. Escopo do editor de detail-form (mad:change no sub-form) ──
            // Os campos do sub-form não viajam em mad_model (clobber de homônimo
            // do master) — vêm no bucket `mad_df_edit` e ficam visíveis em
            // $this->form SÓ durante a action. Ver MadForm::beginDetailScope().
            $dfForms = $dfBatch === null ? self::_openDetailScope($component, $data) : [];

            try {
                $result = $dfBatch !== null
                    ? self::_dfAddMany($target, $component, $dfBatch)
                    : $target->_resolveAndCall($action, $params);
            } catch (\Throwable $e) {
                // Dá ao componente a chance de tratar o erro via exception()
                if ($component->_callExceptionHook($e)) {
                    // Tratado: re-renderiza o componente com o estado atual (ex: $this->erro)
                    $result = null;
                } elseif ($e instanceof MadValidationException) {
                    // Validação que escapou da ação vira erro NO CAMPO, como o
                    // `catch … return $e->asInline()` dos formulários. Ação
                    // `void` não tem como devolver MadResponse — é o caso do
                    // onShow() do bloco de filtros com campo obrigatório vazio
                    // (fórum #77); antes caía no modal de erro 500.
                    $result = $e->detailFormName() !== '' ? $e->asDetailForm() : $e->asInline();
                } else {
                    foreach ($dfForms as $_df) { $_df->endDetailScope(); }
                    throw $e; // não tratado → propaga para handle() → JSON de erro
                }
            }

            // Fecha ANTES do snapshot de estado/render: o diff do auto-bind tem
            // que ver os campos do master, não os do editor do detail.
            foreach ($dfForms as $_df) {
                $_df->endDetailScope();
            }

            // O que a ação recusou do navegador ao gravar (coluna de controle,
            // detalhe que a tela não desenhou) vai para o log.
            $component->_warnRefusedByForms();
        }

        // ── 6a/6b. Gerar ops (MadResponse explícito + auto-bind) ─────────────
        $explicitOps = ($result instanceof MadResponse) ? $result->getOps() : [];

        // `->resetScreen()` (fórum #575): a tela volta como no Novo, no mesmo
        // pedido. Daqui em diante o render, o estado e o diff são os da tela
        // nova; o pedido em si não vai ao navegador. Só a própria tela: a ação
        // atendida por um componente embutido (PDV, agenda) não a reabre.
        $resetOps = array_filter($explicitOps, static fn ($op): bool => is_array($op) && ($op['op'] ?? '') === MadResponse::RESET_SCREEN_OP);
        if ($resetOps !== []) {
            $explicitOps = array_values(array_diff_key($explicitOps, $resetOps));
            if (($target ?? $component) === $component) {
                $component = $component->_reopened();
            }
        }
        // Opções que a resposta troca no navegador (reloadCombo e afins): o
        // formulário confere a escolha também nelas (fw#531).
        if ($explicitOps !== []) {
            foreach (get_object_vars($component) as $_propVal) {
                if ($_propVal instanceof \Mad\Form\MadForm) {
                    $_propVal->optionsSentToBrowser($explicitOps);
                }
            }
        }

        // O formulário anota o que a ação mudou nele: é o que diz se o render
        // abaixo tem de trazer as marcas de outro registro, e se a resposta
        // leva a recarga do checklist (fórum #650).
        foreach (get_object_vars($component) as $_prop => $_propVal) {
            if ($_propVal instanceof \Mad\Form\MadForm) {
                $_propVal->actionEnded((array) ($stateAntes[$_prop]['fields'] ?? []), $recordAntes, $component->_recordId());
            }
        }

        // Render antecipado para popular o VarRegistry
        // (templates registram vars de autocomplete e inputs durante o render)
        // IMPORTANTE: render() chama rendering() que pode popular props (ex: threads,
        // contadores). O snapshot do state deve ser DEPOIS do render para capturar
        // essas mudanças no diff do auto-bind.
        MadVarRegistry::reset();
        $html = $component->_applyWhenHides($component->render());

        // O formulário anota o que ESTE render declara (é o que ele aceita do
        // navegador na próxima requisição) e, se algo foi recusado agora e a
        // tela desenha um campo com aquele nome, o log explica o que falta.
        $component->_declareFromHtml($html);
        $component->_explainRefused($html);

        $stateDepois = $component->_getState();

        $bindOps       = [];
        $precisaRender = $component->_needsFullRender()
            || self::_refreshesItself($explicitOps, $component, $target ?? null);

        $stateOnly = $component->_stateOnlyProps();
        foreach ($stateDepois as $prop => $valor) {
            if ($prop === '_forwardParams' || $prop === '_rowAttach' || $prop === '_comboOrigin') continue; // interno, não é prop renderizável
            if (in_array($prop, $stateOnly, true)) continue; // só viaja no estado: a tela não a desenha (fw#661)
            if ($valor === ($stateAntes[$prop] ?? null)) {
                continue; // não mudou
            }

            // Objeto → full re-render
            if (is_object($valor)) {
                $precisaRender = true;
                break;
            }

            // MadForm serializado → diff dos fields e gerar val ops
            if (is_array($valor) && isset($valor['__mad_form_name'])) {
                // 1) Diff dos VALORES dos campos → val ops (inputs, selects, etc)
                $antes  = ($stateAntes[$prop] ?? [])['fields'] ?? [];
                $depois = $valor['fields'] ?? [];
                foreach ($depois as $field => $fieldVal) {
                    if (($antes[$field] ?? null) === $fieldVal) continue;
                    // O marcador do arquivo guardado no banco é do servidor: o campo não o mostra.
                    if (\Mad\Service\MadDbFile::isPointer($fieldVal)) continue;
                    // Coluna do registro que não sai do servidor (ver RecordOutput) e que a tela não desenha.
                    if ($component->{$prop} instanceof \Mad\Form\MadForm && $component->{$prop}->holdsGuarded((string) $field)
                        && !str_contains($html, 'name="' . $field . '"')) continue;
                    if (is_scalar($fieldVal) || $fieldVal === null) {
                        $bindOps[] = [
                            'op'      => 'val',
                            'target'  => "[name=\"{$field}\"]",
                            'content' => (string) $fieldVal,
                        ];
                    }
                }

                // 1b) Diff do bucket HIDDEN → mad_hide / mad_show ops
                $antesHidden  = ($stateAntes[$prop] ?? [])['hidden'] ?? [];
                $depoisHidden = $valor['hidden'] ?? [];
                foreach ($depoisHidden as $hName => $hScope) {
                    if (($antesHidden[$hName] ?? null) === $hScope) continue;
                    $bindOps[] = ['op' => 'mad_hide', 'scope' => $hScope, 'name' => $hName];
                }
                foreach ($antesHidden as $hName => $hScope) {
                    if (!array_key_exists($hName, $depoisHidden)) {
                        $bindOps[] = ['op' => 'mad_show', 'scope' => $hScope, 'name' => $hName];
                    }
                }

                // 1c) Diff do bucket READONLY → mad_readonly ops
                $antesRo  = ($stateAntes[$prop] ?? [])['readonly'] ?? [];
                $depoisRo = $valor['readonly'] ?? [];
                foreach ($depoisRo as $roName => $_) {
                    if (!empty($antesRo[$roName])) continue;
                    $bindOps[] = ['op' => 'mad_readonly', 'name' => $roName, 'readonly' => true];
                }
                foreach ($antesRo as $roName => $_) {
                    if (empty($depoisRo[$roName])) {
                        $bindOps[] = ['op' => 'mad_readonly', 'name' => $roName, 'readonly' => false];
                    }
                }

                // 1d) Diff do bucket DISABLED (botões) → mad_disabled ops
                $antesDis  = ($stateAntes[$prop] ?? [])['disabled'] ?? [];
                $depoisDis = $valor['disabled'] ?? [];
                foreach ($depoisDis as $dName => $_) {
                    if (!empty($antesDis[$dName])) continue;
                    $bindOps[] = ['op' => 'mad_disabled', 'name' => $dName, 'disabled' => true];
                }
                foreach ($antesDis as $dName => $_) {
                    if (empty($depoisDis[$dName])) {
                        $bindOps[] = ['op' => 'mad_disabled', 'name' => $dName, 'disabled' => false];
                    }
                }

                // Colunas da Lista de itens com :filters cujo resultado mudou
                // nesta ação (Salvar de registro novo: o $recordId entra no
                // filtro) — opções e token da cascata novos (fw#378).
                if (($valor['flf'] ?? []) !== (($stateAntes[$prop] ?? [])['flf'] ?? [])
                    && ($component->{$prop} ?? null) instanceof \Mad\Form\MadForm) {
                    array_push($bindOps, ...$component->{$prop}->fieldListFilteredOps(($stateAntes[$prop] ?? [])['flf'] ?? []));
                }

                // 2) Diff do bucket ITEMS → reload_* ops (combos, radios, grupos, etc)
                $antesItems  = ($stateAntes[$prop] ?? [])['items'] ?? [];
                $depoisItems = $valor['items'] ?? [];
                $placeholders = $valor['placeholders'] ?? [];
                $schema       = \Mad\Form\MadFormRegistry::getFields();

                foreach ($depoisItems as $field => $fieldItems) {
                    if (($antesItems[$field] ?? null) === $fieldItems) continue;

                    $type = $schema[$field]['type'] ?? '';
                    if ($type === 'checklist') continue; // ver checklistReloads(), abaixo
                    $selected = $depois[$field] ?? null;

                    // A seleção dos campos de seleção múltipla, como o campo a
                    // entrega: o MadWire a devolve em JSON (`'["1","3"]'`), o código
                    // da tela pode pô-la em lista ou separada pelo `separator` do
                    // campo. Com explode(',') o JSON virava `['["1"', '"3"]']`, que
                    // não casa com item nenhum: o campo voltava sem marca nenhuma.
                    $selectedKeys = \Mad\Form\MadForm::selectionKeys($selected, (string) ($schema[$field]['separator'] ?? ''));
                    // Outro registro e gravação em tabela: as marcas são as que o
                    // render leu do banco, não as que o navegador mandou.
                    if (($component->{$prop} ?? null) instanceof \Mad\Form\MadForm) {
                        $selectedKeys = $component->{$prop}->choiceOfOtherRecord((string) $field) ?? $selectedKeys;
                    }

                    // setItems() com lista de objetos [['value' => …, 'label' => …]]
                    // vira mapa antes (\Mad\Support\MadItems) — senão cada item saía
                    // como "Array" na op.
                    $normalized = [];
                    foreach (\Mad\Support\MadItems::normalize((array) $fieldItems) as $k => $lbl) {
                        $normalized[] = ['value' => (string) $k, 'label' => (string) $lbl];
                    }

                    switch ($type) {
                        case 'select':
                            $bindOps[] = [
                                'op'          => 'reload_combo',
                                'name'        => $field,
                                'items'       => $normalized,
                                'selected'    => is_scalar($selected) ? (string) $selected : null,
                                'placeholder' => $placeholders[$field] ?? null,
                            ];
                            break;

                        case 'radio':
                            $bindOps[] = [
                                'op'       => 'reload_radio',
                                'name'     => $field,
                                'items'    => $normalized,
                                'selected' => is_scalar($selected) ? (string) $selected : null,
                            ];
                            break;

                        case 'checkbox-group':
                        case 'db-checkbox-group':
                            $sel = $selectedKeys;
                            $bindOps[] = [
                                'op'       => 'reload_checkbox_group',
                                'name'     => $field,
                                'items'    => $normalized,
                                'selected' => $sel,
                            ];
                            break;

                        case 'multi-entry':
                            $sel = $selectedKeys;
                            $bindOps[] = [
                                'op'       => 'reload_multi_entry',
                                'name'     => $field,
                                'items'    => $normalized,
                                'selected' => $sel,
                            ];
                            break;

                        case 'sort-list':
                            $sel = $selectedKeys;
                            $bindOps[] = [
                                'op'       => 'reload_sort_list',
                                'name'     => $field,
                                'items'    => $normalized,
                                'selected' => $sel,
                            ];
                            break;

                        default:
                            // Tipo desconhecido/não-registrado → full re-render
                            $precisaRender = true;
                            break 2;
                    }
                }

                continue;
            }

            // Consulta o registry para saber o tipo da variável
            $varType = MadVarRegistry::getType($prop);

            if (is_array($valor)) {
                if ($varType === 'completion') {
                    // Array é source de autocomplete → op granular
                    $bindOps[] = [
                        'op'    => 'reload_completion',
                        'var'   => $prop,
                        'items' => array_values($valor),
                    ];
                } else {
                    // Array sem registro → full re-render
                    $precisaRender = true;
                    break;
                }
                continue;
            }

            // Escalar lido num `@if`/`@foreach` da view: o op `bind` só troca
            // os spans @madBind, e a parte que o `@if` mostra ou esconde não
            // aparecia sem `forceFullRender()` (fw#508).
            if ($varType !== 'val' && $component->_readsInControl((string) $prop)) {
                $precisaRender = true;
                break;
            }

            // Escalar → bind op (para spans @madBind)
            $bindOps[] = [
                'op'      => 'bind',
                'prop'    => $prop,
                'content' => htmlspecialchars((string) $valor, ENT_QUOTES),
            ];

            // Se tem input registrado com esse name → val op também
            if ($varType === 'val') {
                $bindOps[] = [
                    'op'      => 'val',
                    'target'  => "[name=\"{$prop}\"]",
                    'content' => (string) $valor,
                ];
            }
        }

        // Checklists cuja lista, marcas ou registro a ação trocou, e os outros
        // campos de várias escolhas cuja seleção ela mudou. Com o redesenho
        // completo o HTML já leva tudo. A troca só de marcas acompanha as outras
        // ops: sozinha, a resposta continua sendo a tela redesenhada.
        $marksOps = [];
        foreach (get_object_vars($component) as $_prop => $_propVal) {
            if (!$_propVal instanceof \Mad\Form\MadForm) {
                continue;
            }
            $itemsAntes  = (array) ($stateAntes[$_prop]['items'] ?? []);
            $itemsDepois = (array) ($stateDepois[$_prop]['items'] ?? []);
            foreach ($_propVal->checklistReloads($itemsAntes, $explicitOps) as $op) {
                if (($itemsAntes[$op['name']] ?? null) !== ($itemsDepois[$op['name']] ?? null)) {
                    $bindOps[] = $op;
                } else {
                    $marksOps[] = $op;
                }
            }
            array_push($marksOps, ...$_propVal->choiceMarks($itemsAntes, $explicitOps));
        }

        // Mescla ops explícitos (MadResponse) + auto-bind + dump_modal pendente
        $dumpOps = [];
        if (\Mad\Util\MadDumpModal::hasPending()) {
            $dumps = \Mad\Util\MadDumpModal::flush();
            $dumpOps[] = [
                'op'    => 'dump_modal',
                'dumps' => $dumps,
                'meta'  => \Mad\Util\MadDumpModal::collectRequestMeta(),
            ];
        }
        // Pending fl_combo ops geradas por setItems('campo[]')
        $pendingFlOps = [];
        // Mensagem de erro de campo que passou neste request: sai ANTES das ops
        // da resposta, para não apagar o erro que a própria resposta pinta.
        $clearedErrorOps = [];
        foreach (get_object_vars($component) as $_propVal) {
            if ($_propVal instanceof \Mad\Form\MadForm) {
                $clearedErrorOps = array_merge($clearedErrorOps, $_propVal->takePassedFieldClears());
                $pendingFlOps = array_merge($pendingFlOps, $_propVal->getPendingFlOps());
            }
        }

        // Mensagem que esta mesma ação pintou antes (`fieldError()`) e agora não pinta.
        $clearedErrorOps = array_merge(
            $clearedErrorOps,
            $component->_reconcilePaintedErrors((string) $action, array_merge($clearedErrorOps, $explicitOps)),
        );

        $allOps = array_merge($clearedErrorOps, $explicitOps, $bindOps, $dumpOps, $pendingFlOps);
        if (!$precisaRender && $allOps !== []) {
            $allOps = array_merge($allOps, $marksOps);
        }
        // Aviso do formulário numa resposta que fecha a tela: não manda atualizá-la (fw#233).
        $allOps = \Mad\Form\MadForm::settleNoticeTails($allOps);

        // O que a resposta leva além do render (trecho de HTML, linhas de uma
        // lista) passa a ser o que o servidor entregou a esta tela.
        $component->_noteResponseOps($allOps);

        if (!$precisaRender && !empty($allOps)) {
            $component->_renderDiscarded($allOps);
            $partial = [
                'partial'   => true,
                'id'        => $component->_getId(),
                'mad_state' => $component->_encryptState(),
                'ops'       => $allOps,
            ];
            // `{#saved}` nas condições (fórum #568): o Salvar de um registro
            // novo que deixa a tela aberta passa a "salvo" sem redesenho.
            $saved = $component->_savedForWhen($html);
            if ($saved !== null) {
                $partial['mad_saved'] = $saved;
            }

            return $partial;
        }

        // ── 6c. Re-render completo — reusa o HTML já renderizado acima ────────
        // Inclui ops (toast, openModal, etc) junto com o HTML: o client aplica
        // ambos em sequência (morph + Mad.applyOps) após full render.
        $wrappedHtml = $component->_wrapRenderedHtml($html);

        $fullResponse = [
            'id'   => $component->_getId(),
            'html' => $wrappedHtml,
        ];

        if (!empty($allOps)) {
            $fullResponse['ops'] = $allOps;
        }

        return $fullResponse;
    }

    /**
     * A resposta pede `refreshScreen()` da PRÓPRIA tela (`->refreshScreen('Agenda')`
     * respondido pela Agenda)? O navegador nunca recarrega quem respondeu, então o
     * pedido não fazia nada e o dia/semana mudado ficava parado na tela (fw#584).
     * Com o nome dela na lista, a resposta volta com a tela redesenhada — o mesmo
     * que `forceFullRender()`; as outras telas pedidas seguem pelo op.
     *
     * @param list<array<string,mixed>> $ops
     */
    private static function _refreshesItself(array $ops, MadComponent $component, ?object $target): bool
    {
        // Mesmo critério do navegador (Mad._refreshScreens): nome completo ou curto.
        $short = static fn (string $cls): string => substr((string) strrchr('\\' . $cls, '\\'), 1);
        $mine  = [];
        foreach ([$component, $target] as $obj) {
            if ($obj instanceof MadComponent) {
                $mine[$short(get_class($obj))] = true;
            }
        }
        foreach ($ops as $op) {
            if (!is_array($op) || ($op['op'] ?? '') !== 'refresh_screen') {
                continue;
            }
            foreach ((array) ($op['screens'] ?? []) as $screen) {
                $screen = ltrim(trim((string) $screen), '\\');
                if ($screen !== '' && isset($mine[$short($screen)])) {
                    return true;
                }
            }
        }

        return false;
    }

    // ── Helpers de segurança ───────────────────────────────────────────────────

    /**
     * Verifica se a classe existe e é subclasse de MadComponent.
     */
    private static function _isValidComponent(string $class): bool
    {
        if (!$class || !class_exists($class)) {
            return false;
        }
        return is_subclass_of($class, MadComponent::class);
    }

    /**
     * Verifica se o método pode ser chamado remotamente:
     *   - deve existir na classe
     *   - deve ser público (nao estatico, nao abstrato)
     *   - não pode começar com underscore (métodos internos)
     *   - não pode ser um lifecycle/render method da base MadComponent
     *
     * Convencao do projeto: actions reativas seguem o prefixo "on*", mas existem
     * excecoes legitimas (ex: blockAdd/blockRemove/blockUpdate do MadDbBlocksTrait,
     * verbos em portugues em controllers legados como "gerarParcelas"). Por isso
     * usamos blacklist em vez de whitelist por prefixo.
     */
    /** Linhas por pedido de "vários itens de uma vez" (fórum #593). */
    public const DF_BATCH_MAX = 1000;

    /**
     * O pedido `_madDfAddMany`: `{detail, method, rows}`. As linhas só levam
     * valores simples (o editor posta campos), como no escopo do editor.
     *
     * @return array{detail:string,method:string,rows:list<array<string,mixed>>}|string  o pedido ou o erro
     */
    private static function _dfBatchFrom(array $data): array|string
    {
        $decoded = json_decode((string) ($data['mad_params'] ?? ''), true);
        // MadWire.call manda os params numa lista; aceita os dois formatos.
        $p = is_array($decoded) && isset($decoded[0]) && is_array($decoded[0]) ? $decoded[0] : (is_array($decoded) ? $decoded : []);

        $detail = $p['detail'] ?? null;
        $method = $p['method'] ?? null;
        $rows   = $p['rows'] ?? null;
        $bad    = 'Parâmetros inválidos em _madDfAddMany';
        if (!is_string($detail) || $detail === '' || !is_string($method) || $method === ''
            || !is_array($rows) || $rows === [] || !array_is_list($rows)) {
            return $bad;
        }
        if (count($rows) > self::DF_BATCH_MAX) {
            return mad_t('mad.js.df_multi_too_many', ['max' => self::DF_BATCH_MAX]);
        }
        foreach ($rows as $row) {
            if (!is_array($row) || array_is_list($row) && $row !== []) {
                return $bad;
            }
            foreach ($row as $v) {
                if (!is_scalar($v) && $v !== null) {
                    return $bad;
                }
            }
        }

        return ['detail' => $detail, 'method' => $method, 'rows' => $rows];
    }

    /**
     * Roda o before-add em cada linha do lote, como o Adicionar de um item
     * (`[$linha, -1]`). Todas aceitas: um op `df_add_many` com as linhas que
     * o before-add devolveu (e as outras ops dele, sem repetir). A primeira
     * recusa (validação, gancho de exceção, ou resposta sem `df_add`) para o
     * lote: volta o que ela respondeu e o `df_add_many` sem linhas, com a
     * posição da recusada — nenhuma linha entra.
     *
     * @param array{detail:string,method:string,rows:list<array<string,mixed>>} $batch
     */
    private static function _dfAddMany(MadComponent $target, MadComponent $component, array $batch): MadResponse
    {
        $accepted = [];
        $extra    = [];
        foreach ($batch['rows'] as $i => $row) {
            try {
                $r = $target->_resolveAndCall($batch['method'], [$row, -1]);
            } catch (\Throwable $e) {
                if ($component->_callExceptionHook($e)) {
                    $r = null;
                } elseif ($e instanceof MadValidationException) {
                    $r = $e->detailFormName() !== '' ? $e->asDetailForm() : $e->asInline();
                } else {
                    throw $e;
                }
            }

            $added  = null;
            $others = [];
            foreach ($r instanceof MadResponse ? $r->getOps() : [] as $op) {
                if ($added === null && is_array($op) && ($op['op'] ?? '') === 'df_add'
                    && ($op['target'] ?? '') === $batch['detail'] && is_array($op['row'] ?? null)) {
                    $added = $op['row'];
                    continue;
                }
                $others[] = $op;
            }

            if ($added === null) {
                $refusal      = new MadResponse();
                $refusal->ops = $others;

                return $refusal->dfAddMany($batch['detail'], [], $i);
            }
            $accepted[] = $added;
            foreach ($others as $op) {
                if (!in_array($op, $extra, true)) {
                    $extra[] = $op;
                }
            }
        }

        $response      = new MadResponse();
        $response->ops = $extra;

        return $response->dfAddMany($batch['detail'], $accepted);
    }

    /**
     * Abre o escopo do editor de detail-form em todos os MadForm do componente
     * quando o POST traz `mad_df_scope` (mad:change disparado dentro de
     * `<mad-detail-fields>`). Devolve os forms abertos, pra fechar depois.
     *
     * @return array<int,MadForm>
     */
    private static function _openDetailScope(MadComponent $component, array $data): array
    {
        $detail = trim((string) ($data['mad_df_scope'] ?? ''));
        if ($detail === '') {
            return [];
        }

        $decoded = json_decode((string) ($data['mad_df_edit'] ?? '{}'), true);
        $values  = is_array($decoded) ? $decoded : [];

        // Só escalares: o editor posta inputs, e array aqui seria payload forjado
        // caindo em fields (de onde sai getData()/fillRecord()).
        $values = array_filter($values, fn ($v) => is_scalar($v) || $v === null);

        $forms = [];
        foreach (get_object_vars($component) as $prop) {
            if ($prop instanceof MadForm) {
                $prop->beginDetailScope($detail, $values);
                $forms[] = $prop;
            }
        }

        return $forms;
    }

    /**
     * O método pode ser invocado por HTTP nesta classe?
     *
     * É o portão de EXPOSIÇÃO (o que existe como ação), não o de permissão (o
     * que este usuário pode fazer) — esse é o {@see PermissionGate}. Público
     * porque a descoberta automática das ações de um programa pergunta
     * exatamente isto para montar a lista de caixinhas da tela de Perfis: o que
     * o canal reativo aceita chamar é o que faz sentido oferecer ali.
     */
    public static function isInvokableAction(string $class, string $method): bool
    {
        return self::_isAllowedMethod($class, $method);
    }

    /**
     * Este pedido roda código da tela (a ação dela, ou um gancho de valores) e
     * não só do framework (paginar a listagem, abrir um combo)?
     */
    private static function _runsOwnCode(MadComponent $component, string $action): bool
    {
        $own = static function (string $method) use ($component): bool {
            return method_exists($component, $method)
                && !str_starts_with((new \ReflectionMethod($component, $method))->getDeclaringClass()->getName(), 'Mad\\');
        };
        if ($action === '_madDfAddMany' || ($action !== '' && $own($action))) {
            return true;
        }
        foreach (get_class_methods($component) as $method) {
            if (preg_match('/^(hydrate$|updat(ed|ing))/', $method) && $own($method)) {
                return true;
            }
        }

        return false;
    }

    private static function _isAllowedMethod(string $class, string $method): bool
    {
        // Bloqueia tudo que comeca com underscore (metodos internos + magic methods)
        if (str_starts_with($method, '_')) {
            return false;
        }

        // Lifecycle e render de MadComponent: nunca devem ser invocados por HTTP.
        // Inclui metodos que aceitam arrays/state arbitrarios (fill, show)
        // ou que mudam o pipeline de render (forceFullRender).
        $blocked = [
            // render pipeline
            'render', 'rendering', 'rendered', 'forceFullRender',
            // lifecycle hooks
            'boot', 'mount', 'hydrate', 'dehydrate',
            'updating', 'updated', 'exception',
            // entry-point/state
            'show', 'fill',
        ];
        if (in_array($method, $blocked, true)) {
            return false;
        }

        if (!method_exists($class, $method)) {
            return false;
        }

        $ref = self::_declaredMethod($class, $method);
        if ($ref === null || !$ref->isPublic() || $ref->isStatic() || $ref->isAbstract()) {
            return false;
        }

        // Bloqueia metodos declarados diretamente na base \Mad\Component\MadComponent.
        // Isso protege contra novas exposicoes acidentais quando a base ganhar
        // novos metodos publicos no futuro — exige que o dev sobrescreva
        // explicitamente na subclasse para tornar invocavel via HTTP.
        $declaring = $ref->getDeclaringClass()->getName();
        if ($declaring === \Mad\Component\MadComponent::class) {
            // ⚠️ EXCEÇÃO: as ações do MadDbBlocksTrait.
            //
            // O trait foi içado para a BASE justamente para o dev não precisar
            // lembrar do `use MadDbBlocksTrait;` no controller — mas método de
            // trait tem `getDeclaringClass()` = a classe que USA o trait, ou
            // seja MadComponent. O guard acima passou a barrar exatamente o
            // caso que o içamento veio resolver: `<mad-comments>` e
            // `<mad-attachments>` numa tela sem o `use` explícito devolviam
            // "Método não permitido: blockAdd" ao adicionar um item.
            //
            // Não afrouxa a segurança: as 4 ações exigem o state CRIPTOGRAFADO
            // que o componente emitiu (model/FK/colunas viajam assinados) e
            // passam pelo PermissionGate como qualquer outra action.
            // Mesma razão: `onRunRoutine` vem do trait Mad\Routine\RunsRoutines,
            // içado na base para toda tela ter o "Executar rotina". Só roda
            // rotina marcada para botão e passa pelo PermissionGate (Editar).
            // `onMadFormDuplicate` é o "Duplicar" do formulário (<mad-btn duplicate>): só
            // o canal reativo. Ele confere a permissão e lê o token cifrado; não entra
            // na porta da URL ({@see isUrlAction}).
            return self::_isBaseAction($method) || $method === 'onMadFormDuplicate';
        }

        return true;
    }

    /**
     * O método pode ser chamado pelo endereço da tela (`/app/<Tela>/<método>`)?
     *
     * Regra única das duas portas: a do controller (antes de instanciar a tela)
     * e a do {@see MadComponent::show()} (que recebe `method` também de quem não
     * passa pelo controller, via `$_REQUEST`). Não é a regra do canal reativo:
     * aqui `public static` vale.
     *
     *  - nome que começa com `_`: interno, recusado (como no canal reativo);
     *  - nome que não existe na classe: decidem `__call`/`__callStatic`;
     *  - método que existe e não é `public`: recusado, mesmo com `__call`;
     *  - método declarado na própria {@see MadComponent}: recusado (como no canal
     *    reativo), salvo {@see URL_BASE_METHODS} e as ações içadas para a base;
     *  - método escrito em outra classe ou trait do framework: só os de
     *    {@see URL_FRAMEWORK_ACTIONS};
     *  - `$staticRoute`: o pedido é da rota `?static=1`. Método `public static` da
     *    base segue valendo ali, menos o `wire` (o canal reativo tem rota
     *    própria) — quem decide se é endpoint é o controller;
     *  - nome em grafia diferente da declarada: recusado ({@see _declaredMethod()}).
     */
    public static function isUrlAction(string $class, string $method, bool $staticRoute = false): bool
    {
        if ($method === '' || $method[0] === '_') {
            return false;
        }

        if (!method_exists($class, $method)) {
            return method_exists($class, '__call') || method_exists($class, '__callStatic');
        }

        $ref = self::_declaredMethod($class, $method);
        if ($ref === null || !$ref->isPublic()) {
            return false;
        }

        if (in_array($method, self::URL_BASE_METHODS, true) || self::_isBaseAction($method)) {
            return true;
        }

        if ($ref->getDeclaringClass()->getName() === MadComponent::class) {
            return $staticRoute && $ref->isStatic() && $method !== 'wire';
        }

        return !self::_isFrameworkCode($ref) || in_array($method, self::URL_FRAMEWORK_ACTIONS, true);
    }

    /**
     * O corpo do método está no pacote do framework? Pelo arquivo, e não pela
     * classe: método de trait conta como declarado na tela que usa o trait.
     */
    private static function _isFrameworkCode(\ReflectionMethod $ref): bool
    {
        return str_starts_with((string) $ref->getFileName(), dirname(__DIR__) . DIRECTORY_SEPARATOR);
    }

    /**
     * O método que o pedido nomeou, desde que na grafia em que foi declarado;
     * null quando veio com outra.
     *
     * O PHP não diferencia maiúsculas ao chamar um método, mas a permissão por
     * ação ({@see PermissionGate}, {@see \Mad\Security\ActionVocab}) e as listas
     * de método comparam o nome exato. Sem esta recusa, o mesmo método pedido em
     * outra grafia não casava com nenhuma regra e executava mesmo assim.
     *
     * É a regra única das portas de exposição: endereço da tela
     * ({@see isUrlAction()}) e canal reativo ({@see _isAllowedMethod()}).
     */
    private static function _declaredMethod(string $class, string $method): ?\ReflectionMethod
    {
        $ref = new \ReflectionMethod($class, $method);

        return $ref->getName() === $method ? $ref : null;
    }

    /**
     * Ações içadas para a base que continuam sendo ações de tela (ver {@see _isAllowedMethod}).
     *
     * Esta lista também é a porta da URL ({@see isUrlAction}): nada novo entra aqui.
     */
    private static function _isBaseAction(string $method): bool
    {
        return self::_isDbBlocksAction($method) || $method === 'onRunRoutine';
    }

    /**
     * O método é uma das ações públicas do {@see \Mad\Form\MadDbBlocksTrait}
     * (blockAdd/blockEdit/blockRemove/blockUpdate)?
     *
     * Lido do próprio trait por reflection em vez de lista fixa: ação nova no
     * trait passa a valer sozinha, e ação removida deixa de valer — sem
     * allowlist paralela pra esquecer de atualizar.
     */
    private static function _isDbBlocksAction(string $method): bool
    {
        static $acoes = null;

        if ($acoes === null) {
            $acoes = [];
            $ref = new \ReflectionClass(\Mad\Form\MadDbBlocksTrait::class);
            foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
                if (! str_starts_with($m->getName(), '_')) {
                    $acoes[$m->getName()] = true;
                }
            }
        }

        return isset($acoes[$method]);
    }

    /**
     * O `$value` do `mad:change` de um campo de data chega no formato do banco
     * (fw#529), como o `$form->get()`: o JS manda o texto da tela
     * ("05/03/2026"), que `Carbon::parse()` e o Postgres em MDY liam como 3 de
     * maio sem erro. O valor é sempre o último parâmetro da chamada.
     *
     * @param  array<int|string, mixed> $params
     * @return array<int|string, mixed>
     */
    public static function isoChangedDate(array $params, string $field): array
    {
        if ($field === '' || $params === [] || !array_is_list($params)) {
            return $params;
        }
        $last  = array_key_last($params);
        $value = $params[$last];
        if (!is_string($value) || !\Mad\Form\MadFormRegistry::isDisplayDate($value)) {
            return $params;
        }
        $props = \Mad\Form\MadFormRegistry::requestFieldProps($field);
        if (in_array($props['type'] ?? null, ['date', 'datetime'], true)) {
            $params[$last] = \Mad\Form\MadFormRegistry::transformField($value, $props);
        }

        return $params;
    }
}
