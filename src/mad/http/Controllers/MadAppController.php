<?php

namespace Mad\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Mad\Component\MadComponent;
use Mad\Component\MadComponentHandler;
use Mad\Http\ShellContent;
use Mad\Security\MadCsrf;
use Mad\Security\PermissionGate;
use Mad\Ui\MadForbidden;
use Mad\Ui\MadRenderSignal;

/**
 * Port Laravel do AppRouteResolver (modo driver=web do mad-framework).
 *
 * Diferença única vs original: o fragmento é executado instanciando o
 * MadComponent direto (show()), em vez do dispatcher de aplicação legado —
 * não existe dispatcher legado neste projeto.
 */
class MadAppController
{
    /** POST /app/_mad-wire — ciclo reativo (mesma lógica do MadAppWireController). */
    public function wire(Request $request): JsonResponse
    {
        // Token velho (a sessão foi trocada por outra aba ou pelo login por
        // link): 419, e o MadWire recarrega a página uma vez para pegar o token
        // novo. Com 403 a tela de login dizia "Sem permissão" e o Entrar nunca
        // entrava — só recarregando na mão (fw#527).
        if (!MadCsrf::validateWire()) {
            return new JsonResponse(['error' => 'CSRF token mismatch', 'csrf_expired' => true], 419);
        }

        // Envio acima do `post_max_size`: o PHP entrega a requisição sem corpo
        // (sem estado, sem tela para conferir permissão). Responde com o
        // tamanho enviado e o limite, em vez de "Sem permissão".
        $oversized = MadComponentHandler::oversizedPostPayload();
        if ($oversized !== null) {
            $status = (int) $oversized['status'];
            unset($oversized['status']);

            return new JsonResponse(
                $oversized,
                $status,
                ['X-Mad-App-Wire' => '1', 'Cache-Control' => 'no-store, private'],
                JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_UNESCAPED_UNICODE
            );
        }

        if (!PermissionGate::canAccessWire($_POST)) {
            // Mensagem traduzida: o `mad-livewire.js` mostra `error` ao usuário
            // (toast/modal), então "Permission denied" chegava em inglês na tela.
            // Recusa de AÇÃO numa tela que abre diz o que foi recusado ("Sem
            // permissão para excluir"); recusa da TELA mantém o recado de
            // sempre — e as três portas do wire respondem igual.
            return new JsonResponse(
                MadForbidden::wireDenied($_POST),
                403
            );
        }

        try {
            // Com a saída capturada: um MadResponse::emit() (ou echo) na ação
            // vira op, em vez de sair antes do JSON e derrubar a resposta.
            $result = MadComponentHandler::processCapturingOutput($_POST);
        } catch (\Throwable $e) {
            // Sem este catch a exception subia pro handler do Laravel, que
            // devolvia a PÁGINA DE ERRO HTML para um POST que o front espera em
            // JSON — o mad-livewire.js engolia o corpo e o usuário via NADA.
            // Agora volta JSON com `_exception` (só com APP_DEBUG) e o
            // MadErrorModal abre o relatório completo na tela.
            // Código para o suporte (fw#642): vai para o log com o usuário e a
            // rota, e o usuário o lê no fim da frase do diálogo de erro.
            $errorId = \Mad\Ui\MadErrorPage::errorId($e);
            \Mad\Ui\MadErrorPage::reportUnhandled($e, $errorId, MadComponentHandler::wireErrorContext($_POST));

            return new JsonResponse(
                MadComponentHandler::exceptionPayload($e, $_POST, $errorId),
                500,
                ['X-Mad-App-Wire' => '1', 'X-Mad-Wire-Error' => '1', 'Cache-Control' => 'no-store, private'],
                JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_UNESCAPED_UNICODE
            );
        }

        // O handler pode carimbar o status (403 da permissão por ação, decidida
        // só depois de o componente estar hidratado). Sem isto uma recusa saía
        // como 422 — "dado inválido" — e quem monitora não via a negativa.
        // O carimbo é de transporte, não faz parte do corpo.
        $status = (int) ($result['status'] ?? (isset($result['error']) ? 422 : 200));
        unset($result['status']);

        return new JsonResponse(
            $result,
            $status,
            ['X-Mad-App-Wire' => '1', 'Cache-Control' => 'no-store, private'],
            JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * GET /app/docs/{slug}/{id} — página de DOCUMENTO (PDF), registrada por
     * MadRoutes::exposeDocument. A classe é PLANA (não é MadComponent): expõe
     * show(int $id) devolvendo a Response do PDF (ver DocumentGenerator do
     * MadBuilder). Mesmo gate de permissão do run(); não passa pelo shell.
     */
    public function document(Request $request)
    {
        $route = $request->route();
        $class = (string) ($route->parameter('class') ?? '');
        $id    = (string) ($route->parameter('id') ?? '');

        if ($class === '' || $id === '' || !class_exists($class) || !method_exists($class, 'show')) {
            abort(404);
        }

        if (class_exists('MadTrace')) {
            \MadTrace::setTransactionName("{$class}::show");
            \MadTrace::setTransactionType('web');
        }

        if (!PermissionGate::canAccess($class, 'show')) {
            if (!session('logged')) {
                // Documento público (`$public = true`) cuja porta recusou: vai
                // para a tela que ela indicar (o login do portal), não o do app.
                $target = PermissionGate::isPublicPage($class) ? PermissionGate::publicGuardDenial($class) : null;

                return redirect(\Mad\Routing\MadRoutes::absoluteUrl($target !== null && $target !== ''
                    ? \Mad\Routing\MadRoutes::urlFor($target)
                    : \Mad\Security\LoginDestination::loginUrl($request, $class, 'show')));
            }

            return MadForbidden::response($request, $class);
        }

        $result = (new $class())->show(ctype_digit($id) ? (int) $id : $id);
        if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
            return $result;
        }
        if (is_string($result) && $result !== '') {
            return new Response($result, 200, ['Content-Type' => 'application/pdf']);
        }

        abort(404);
    }

    /**
     * Rotas declaradas (MadRoutes) — shell na navegação direta, fragmento no AJAX.
     *
     * class/method vêm dos PARÂMETROS DA ROTA por NOME (defaults do MadRoutes
     * ou segmentos do catch-all) — nunca da assinatura: com rotas tipo
     * /usuarios/{id}/editar a injeção posicional do dispatcher embaralharia
     * {id} em $class.
     */
    public function run(Request $request)
    {
        $route  = $request->route();
        $class  = (string) ($route->parameter('class') ?? '');
        $method = $route->parameter('method');
        $method = is_string($method) && $method !== '' ? $method : null;

        // A rota existe e aponta para uma tela que não carrega: não é "página que
        // não existe" (isso nem chega aqui, o roteador responde 404 antes), é
        // instalação incompleta ou desatualizada. Antes saía um 404 mudo, sem
        // nada no log — fórum #270, o "Perfil" do menu abrindo "404 Not Found".
        $loadError = null;
        try {
            $loadable = $class !== '' && class_exists($class) && is_subclass_of($class, MadComponent::class);
        } catch (\Throwable $e) {
            $loadable  = false;
            $loadError = $e;
        }
        if (!$loadable) {
            return $this->screenUnavailable($request, $class, $loadError);
        }

        // APM (MadTrace) — route real do programa ("TesteListagem::onSearch"),
        // não o genérico MadAppController@run do RouteMatched (last write wins).
        if (class_exists('MadTrace')) {
            \MadTrace::setTransactionName($method !== null ? "{$class}::{$method}" : $class);
            \MadTrace::setTransactionType('web');
        }

        if (!PermissionGate::canAccess($class, $method)) {
            // Não logado → manda pro login preservando UX; logado sem permissão → 403.
            // O endereço do login leva a tela pedida: depois de entrar a pessoa
            // volta para ela, não para o Início.
            if (!session('logged') && $class !== 'LoginForm') {
                return redirect(\Mad\Routing\MadRoutes::absoluteUrl(\Mad\Security\LoginDestination::loginUrl($request, $class, $method)));
            }

            // Método estático pela rota JSON: a recusa em JSON (fw#413).
            if ($method !== null && (string) $request->input('static') === '1'
                && method_exists($class, $method) && (new \ReflectionMethod($class, $method))->isStatic()) {
                return MadForbidden::json($class);
            }

            return MadForbidden::response($request, $class);
        }

        // Ação que a tela não tem: 404, nos dois canais (`?static=1` e fragmento).
        // Sem isto o show() não achava o método e desenhava a tela, e quem chamou
        // recebia 200 com HTML, como se a ação tivesse rodado.
        if ($method !== null && !self::hasAction($class, $method, $request)) {
            return $this->actionNotFound($request);
        }

        // Métodos PHP-ESTÁTICOS via ?static=1 — widgets JS consomem o echo
        // direto do método, sem shell e sem show() (ex.: FullCalendar monta
        // /app/TesteCalendario/getEvents?static=1 pra buscar o feed JSON).
        // ATENÇÃO: no engine legado static=1 significa apenas "sem template"
        // e o Mad.go SEMPRE manda static=1 — método de INSTÂNCIA cai no fluxo
        // normal de fragmento abaixo (nunca 404 por causa do static).
        if ($method !== null && (string) $request->input('static') === '1'
            && method_exists($class, $method)
            && (new \ReflectionMethod($class, $method))->isStatic()) {

            // Só é endpoint o método `public static` que recebe o pedido (1º
            // parâmetro sem tipo ou que aceita array, nenhum outro obrigatório).
            // Auxiliar estático (`shownTask($task)`, `taskScope()` tipado) e
            // método protegido não viram URL: 404 sem executar (fw#429).
            if (!self::isStaticEndpoint(new \ReflectionMethod($class, $method))) {
                abort(404);
            }

            // CSRF em profundidade no dispatch estático. `static=1` roda fora do
            // gate de wire(); a rota aceita GET+POST e o SameSite=lax deixa passar
            // navegação GET top-level cross-site — o vetor de CSRF-write. Métodos
            // que MUTAM estado exigem POST (o VerifyCsrfToken do Laravel já valida
            // o token nos POST; o GET é que ficava aberto). Lista CURADA: cobre
            // verbos de escrita e os on*-mutantes conhecidos, sem tocar nos
            // read-only on* (onSearch/onFilter/onLoad/onColFilter/onSort/onChange*)
            // que widgets buscam por GET.
            $mutates = preg_match(
                '/^(save|store|create|update|delete|remove|destroy|persist|insert|import|apply|register|upload|submit|confirm|generate)/i',
                $method
            ) || preg_match(
                '/^on(Save|Store|Create|Update|Delete|Remove|Destroy|Import|Apply|Register|Upload|Submit|Confirm|Run|Persist|Send|Move|Copy|Approve|Reject|Archive|Generate|Insert)/i',
                $method
            );
            if (session('logged') && $mutates && !$request->isMethod('post')) {
                return new Response('405 — state-changing action requires POST', 405, [
                    'Content-Type' => 'text/plain; charset=utf-8',
                    'Allow'        => 'POST',
                ]);
            }

            // Reconstrói $_REQUEST da Request do Laravel: no SAPI web o
            // conteúdo é o mesmo (inócuo), mas em testes (Request::create) os
            // superglobals ficam vazios — ou pior, com sobras do teste anterior
            // no mesmo processo — e o método não veria os params certos.
            $_REQUEST = array_merge($request->query(), $request->post());
            $_REQUEST['class'] = $class;

            ob_start();
            $bufferLevel = ob_get_level();
            try {
                $result = $class::$method($_REQUEST);
            } catch (\TypeError|\ArgumentCountError $e) {
                // Pedido que não serve ao método: 400, nunca 500 com arquivo e linha.
                self::closeBuffersFrom($bufferLevel);
                \Mad\Ui\MadUserError::report($e, "{$class}::{$method}?static=1");

                return new Response('400 — invalid request for this action', 400, [
                    'Content-Type'  => 'text/plain; charset=utf-8',
                    'Cache-Control' => 'no-store, private',
                ]);
            } catch (\Throwable $e) {
                // Ação que responde lançando (HttpResponseException do "Sair"
                // pelo menu lateral, abort(), erro): o buffer aberto acima
                // ficava para trás a cada chamada. Fecha e deixa a exceção seguir.
                self::closeBuffersFrom($bufferLevel);
                throw $e;
            }
            $out = (string) ob_get_clean();

            // O método devolveu a resposta pronta (redirect, CSS, arquivo): vale ela (fw#407, fw#507).
            if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
                return $result;
            }
            if ($out === '' && is_array($result)) {
                $out = (string) json_encode(\Mad\Security\RecordOutput::plain($result), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            return new Response($out, ...self::staticStatusAndHeaders());
        }

        if ($this->isDirectNavigation($request)) {
            $shell = $this->renderShell();

            // A tela vai dentro do casco: o navegador não faz o segundo pedido.
            // O casco primeiro, como sempre foi a ordem dos dois.
            if (ShellContent::wanted($request, $class) && $shell->getStatusCode() === 200
                && ShellContent::fits((string) $shell->getContent())) {
                $content = ShellContent::capture($request, fn () => $this->renderContent($request, $class, $method));
                if ($content !== null) {
                    ShellContent::embed($shell, $content);
                }
            }

            return $shell;
        }

        return $this->renderContent($request, $class, $method);
    }

    /** O conteúdo da tela: o que o pedido com `X-Mad-Partial` (ou um POST) devolve. */
    private function renderContent(Request $request, string $class, ?string $method)
    {
        // Reconstrói $_REQUEST da Request do Laravel (mesma razão do branch
        // static=1: no SAPI é inócuo; em testes vem vazio/sujo).
        $_REQUEST = array_merge($request->query(), $request->post());

        $_REQUEST['class'] = $class;
        if ($method !== null && $method !== '') {
            $_REQUEST['method'] = $method;
        } else {
            unset($_REQUEST['method']);
        }

        // Params de rota declarada (ex.: {id} de /usuarios/{id}/editar) entram
        // no $_REQUEST — MadComponent::show() despacha o método com eles.
        foreach ($request->route()->parameters() as $k => $v) {
            if ($k !== 'class' && $k !== 'method' && is_scalar($v)) {
                $_REQUEST[$k] = (string) $v;
            }
        }

        $screen = new $class();
        if ($screen instanceof \Mad\Component\MadComponent) {
            $screen->_openedByRoute($_REQUEST);
        }

        ob_start();
        try {
            $screen->show($_REQUEST);
        } finally {
            $html = ob_get_clean();
        }

        // Ação recusada pela permissão do perfil depois de a tela montar
        // ("Salvar" pela URL sem poder incluir/editar): a mesma recusa do
        // canal reativo, em JSON, com a frase do que foi recusado.
        if (($negada = $screen->deniedAction()) !== null) {
            return response()->json(
                MadForbidden::wirePayload($negada, PermissionGate::actionOwners($screen)),
                403,
                ['Cache-Control' => 'no-store, private']
            );
        }

        // Identidade da tela no fragmento: no modo web a URL amigável não
        // carrega a classe, e o <mad-tab-bar> / breadcrumb do casco precisam
        // saber QUAL programa veio (aba por tela, rótulo). Só metadado — o
        // HTML segue igual. Title só quando o programa declara static $title.
        $headers = [
            'Content-Type'  => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, private',
            'X-Mad-Class'   => class_basename($class),
        ];
        $title = trim((string) $class::getTitle());
        if ($title !== '' && preg_match('/^[^\r\n]{1,120}$/u', $title)) {
            // Header é ASCII/Latin-1 por contrato: acentos vão RFC 2047-free via rawurlencode.
            $headers['X-Mad-Title'] = rawurlencode($title);
        }
        // A ação aberta pela URL respondeu sem tela (aviso, diálogo, toast,
        // redirect): o Mad.go/Mad.load aplicam os ops e mantêm a tela aberta.
        if ($screen->respondedWithoutScreen()) {
            $headers['X-Mad-Ops-Only'] = '1';
        }

        // Tela que falhou ao montar responde 200 com o cartão de erro (o show()
        // captura a exceção). Dentro do Teste Online a resposta diz isso num
        // cabeçalho, para o teste de tela do agente de IA não ler a tela
        // quebrada como boa; num app publicado nada é acrescentado.
        return MadRenderSignal::stamp(new Response($html, 200, $headers), $screen->renderFailure());
    }

    /** A tela responde a este método pela URL? A regra mora em {@see MadComponentHandler::isUrlAction()}. */
    private static function hasAction(string $class, string $method, Request $request): bool
    {
        return MadComponentHandler::isUrlAction($class, $method, (string) $request->input('static') === '1');
    }

    /** Navegação direta: o 404 de sempre. Fragmento/AJAX: o corpo que o Mad.exec mostra. */
    private function actionNotFound(Request $request)
    {
        if ($this->isDirectNavigation($request) && (string) $request->input('static') !== '1') {
            abort(404);
        }

        return new Response(\Mad\Ui\MadErrorPage::actionNotFound(), 404, [
            'Content-Type'  => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * A rota registrou a tela `$class`, mas a classe não carrega (arquivo ausente
     * ou com outra caixa de letras, autoload do Composer desatualizado, tela de
     * outra versão do app). Responde com a tela de erro de produção e o código
     * curto, e deixa no log o que o suporte precisa para achar a causa.
     * Sem classe na rota não há o que diagnosticar: segue o 404 de sempre.
     */
    private function screenUnavailable(Request $request, string $class, ?\Throwable $loadError)
    {
        if ($class === '') {
            abort(404);
        }

        $route   = $request->route();
        $errorId = \Mad\Ui\MadErrorPage::errorId($loadError);
        $reason  = $loadError !== null
            ? 'o autoload falhou: ' . $loadError->getMessage()
            : (class_exists($class, false) ? 'a classe existe, mas não é uma tela (não estende MadComponent)' : 'a classe não foi encontrada');

        \Mad\Ui\MadErrorPage::report(
            $loadError ?? new \RuntimeException("Tela \"{$class}\" registrada na rota não carrega: {$reason}."),
            $errorId,
            [
                'screen'        => $class,
                'uri'           => $route ? $route->uri() : $request->path(),
                'routes_cached' => app()->routesAreCached(),
                'hint'          => 'Confira se o arquivo da tela existe em app/control (mesmo nome e mesmas maiúsculas), '
                    . 'rode "php artisan optimize:clear" e, se o app usa autoload otimizado, "composer dump-autoload".',
            ]
        );

        return new Response(\Mad\Ui\MadErrorPage::internal($errorId), 500, [
            'Content-Type'  => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** GET sem X-Mad-Partial = navegação direta do browser. */
    private function isDirectNavigation(Request $request): bool
    {
        return $request->isMethod('GET') && !$request->headers->has('X-Mad-Partial');
    }

    /**
     * Shell completo (casco do tema + menu) renderizado via Blade pelo
     * {@see \App\Http\Controllers\ShellController}. O conteúdo da tela vai
     * dentro dele ({@see ShellContent}); quando não pode ir, o Mad.bootShell()
     * o pede com X-Mad-Partial.
     */
    private function renderShell(): Response
    {
        // Tema e logo que chegaram pela aba Código Fonte (app/sync/*.b64) vão
        // para app/ e public/ antes de o casco ler o tema (fórum #271).
        \Mad\Support\MadSyncedFiles::refresh(base_path(), storage_path('framework/mad-synced-files.json'));

        $shell = app(\App\Http\Controllers\ShellController::class);

        $kind = $this->resolveShellKind();
        $response = match ($kind) {
            'iframe' => $shell->renderIframe(),
            'public' => $shell->renderPublic(),
            'layout' => $shell->renderLayout(),
            default  => $shell->renderLogin(),
        };
        // Faixa do ambiente (fórum #637): sem nome no `.env`, não toca no HTML.
        \Mad\Support\EnvironmentBar::apply($response, $kind);

        return $response;
    }

    /**
     * Qual casco renderizar — espelha a escolha do antigo BuilderTemplateParser::init():
     * logado + template=iframe → iframe; logado → layout; public_view → public;
     * tela que se declara pública (`$public = true`) → public; senão → login.
     */
    private function resolveShellKind(): string
    {
        if (session('logged')) {
            return (string) (request()->input('template') ?? '') === 'iframe' ? 'iframe' : 'layout';
        }

        $ini = mad_app_config();
        if (isset($ini['general']['public_view']) && $ini['general']['public_view'] == '1') {
            return 'public';
        }

        // Página pública (o portal do cliente do 4.0): o casco do login a
        // espremeria no cartão de login — uma listagem ficava com 400px. O
        // casco público dá a largura toda, sem o menu do app (o visitante só
        // enxerga o que é público).
        $class = (string) (request()->route()?->parameter('class') ?? '');
        if ($class !== '' && PermissionGate::isPublicPage($class)) {
            return 'public';
        }

        return 'login';
    }

    /**
     * O método estático é um endpoint da rota `?static=1`? `public`, e o 1º
     * parâmetro (se houver) sem tipo ou aceitando array; os demais opcionais.
     */
    private static function isStaticEndpoint(\ReflectionMethod $ref): bool
    {
        if (!$ref->isPublic() || !$ref->isStatic()) {
            return false;
        }
        foreach ($ref->getParameters() as $i => $param) {
            if ($i > 0) {
                if (!$param->isOptional()) {
                    return false;
                }
                continue;
            }
            $type = $param->getType();
            if ($type === null) {
                continue;
            }
            $names = $type instanceof \ReflectionUnionType
                ? array_map(static fn ($t) => $t instanceof \ReflectionNamedType ? $t->getName() : '', $type->getTypes())
                : [$type instanceof \ReflectionNamedType ? $type->getName() : ''];
            if (!array_intersect($names, ['array', 'mixed', 'iterable'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Fecha o buffer de saída aberto para o método estático e os que o método
     * deixou abertos por cima dele, descartando o conteúdo.
     */
    private static function closeBuffersFrom(int $level): void
    {
        while (ob_get_level() >= $level && ob_get_level() > 0) {
            ob_end_clean();
        }
    }

    /**
     * Status e cabeçalhos da resposta de um método estático: o `Content-Type`,
     * o `Location` e o código que o método definiu com header() /
     * http_response_code() valem (fw#407: CSS, texto, CSV; fw#507: redirect).
     * Sem nada definido, JSON 200 como sempre.
     *
     * @return array{0:int, 1:array<string,string>}
     */
    private static function staticStatusAndHeaders(): array
    {
        $headers = [
            'Content-Type'  => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store, private',
        ];
        foreach (headers_list() as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $lower = strtolower(trim($name));
            if ($lower === 'content-type') {
                $headers['Content-Type'] = trim($value);
            } elseif ($lower === 'location') {
                $headers['Location'] = trim($value);
            } elseif ($lower === 'content-disposition') {
                $headers['Content-Disposition'] = trim($value);
            }
        }
        $code   = http_response_code();
        $status = is_int($code) && $code >= 100 && $code < 600 ? $code : 200;
        if ($status !== 200) {
            // Processo que atende vários pedidos (Octane, testes): o código não
            // pode sobrar para o próximo — a resposta abaixo já o leva.
            @http_response_code(200);
        }
        if (isset($headers['Location']) && $status < 300) {
            $status = 302;
        }

        return [$status, $headers];
    }
}
