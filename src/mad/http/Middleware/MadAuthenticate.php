<?php

namespace Mad\Http\Middleware;

use Mad\Core\AppConfig;
use Closure;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Mad\Component\MadComponent;
use Mad\Routing\MadRoutes;
use Mad\Security\ClassSource;
use Mad\Security\LoginDestination;
use Mad\Security\PermissionGate;
use Mad\Security\SessionAccount;
use Mad\Site\MadSitePage;
use Illuminate\Support\Facades\Auth;

/**
 * Porta de autenticação do app interno (port Laravel-nativo do
 * AuthAdminMiddleware original). Exige usuário logado, exceto classes
 * públicas (public_classes[] / LoginForm / public_entry) e telas que se
 * declaram públicas (`protected static bool $public = true`, com a porta
 * `publicGuard()` opcional — ver PermissionGate::isPublicPage).
 *
 * Permissão de PROGRAMA/AÇÃO é dos próximos estágios (MadProgramPermission
 * nas rotas de conteúdo; PermissionGate::canAccessWire no endpoint reativo).
 *
 * Ao negar: wire/XHR → JSON 401 de sessão expirada (o aviso com o botão para
 * entrar de novo, fórum #630); conteúdo → fragmento que redireciona o browser
 * pro login, com a volta para a tela pedida.
 */
class MadAuthenticate
{
    public function handle(Request $request, Closure $next)
    {
        if (PermissionGate::isLogged()) {
            // Usuário apagado ou inativado com a sessão aberta: a sessão cai e
            // este request é o de um não-logado.
            if ($this->enforceSessionUser()) {
                return $this->deny($request);
            }

            // "Entrar como": a conta de quem entrou também é conferida.
            if (SessionAccount::impersonatorEnded() && $this->dropSession(revokeTokens: true)) {
                return $this->deny($request);
            }

            // Senha retirada no login social: as sessões abertas antes caem.
            if ($this->enforceAccountCut()) {
                return $this->deny($request);
            }

            $this->bridgeGuard();
            $this->refreshStalePermissions();

            // Senha vencida NO MEIO da sessão: o guard já derrubou a sessão, e
            // daqui pra frente este request é o de um não-logado — mesma
            // resposta (HTML que navega pro login, ou 401+redirect no wire).
            if ($this->enforcePasswordPolicy()) {
                return $this->deny($request);
            }

            return $next($request);
        }

        $class = $this->resolveClass($request);

        // Página do SITE PÚBLICO: existe justamente para quem não está logado
        // (a home, os planos, o contato). Liberada aqui pelo TIPO — sem isso,
        // uma rota de site que caísse neste middleware devolveria o desvio para
        // o login e o visitante nunca veria o produto. A checagem usa o FQCN
        // ANTES da normalização para basename (é a herança que decide), e a
        // herança é LIDA do código: ver isPublicSitePage().
        if ($class !== '' && $this->isPublicSitePage($class)) {
            return $next($request);
        }

        // O wire manda o get_class() do componente (FQCN App\Control\<Dominio>\<Nome>);
        // normaliza p/ o BASENAME (LoginForm / UserForm) antes das checagens literais
        // abaixo — senão o login (e toda ação reativa de tela pública) daria 401.
        if ($class !== '' && class_exists(\Mad\Registry\ControlRegistry::class)) {
            $class = \Mad\Registry\ControlRegistry::idFor($class);
        }

        // Tela que se declara pública (`protected static bool $public = true`,
        // a "página pública" do 4.0): abre sem login. Com porta própria
        // (`publicGuard()`) que recusa, o visitante vai para a tela indicada
        // por ela — o login do portal —, não para o login do app. A decisão
        // final continua no PermissionGate (canAccess/canAccessWire usam a
        // classe do estado cifrado, não a da query string).
        if ($class !== '' && PermissionGate::isPublicPage($class)) {
            $target = PermissionGate::publicGuardDenial($class);

            return $target === null ? $next($request) : $this->deny($request, $target);
        }

        if ($class !== '' && (
            $class === 'LoginForm'
            || in_array($class, PermissionGate::publicClasses(), true)
            || $class === $this->publicEntry()
        )) {
            return $next($request);
        }

        return $this->deny($request);
    }

    /**
     * A classe alvo é uma página do site público (Mad\Site\MadSitePage)?
     *
     * Decide pela herança DECLARADA no código ({@see ClassSource::inherits()}),
     * sem carregar a classe. Aqui passa TODO pedido de quem não está logado,
     * para qualquer tela — e antes de saber se ela abre. Com `class_exists` a
     * tela pedida era carregada neste ponto: uma tela com erro de compilação
     * (fatal, sem catch) devolvia 500 ao visitante anônimo em vez do desvio
     * para o login. Na dúvida (herança não provada), não é página de site e o
     * pedido segue o fluxo normal de login.
     */
    private function isPublicSitePage(string $class): bool
    {
        try {
            return ClassSource::inherits($class, MadSitePage::class);
        } catch (\Throwable $e) {
            if (function_exists('report')) {
                report($e);
            }

            return false;
        }
    }

    /** Classe alvo: route default/param {class}, ou a do mad_state (wire). */
    /**
     * Ponte sessão → guard do Laravel.
     *
     * A identidade do app mora na sessão (`logged`, `userid`, `username`…,
     * gravadas pelo LoginForm); o guard do Laravel nunca recebia
     * `Auth::login()`, então `auth()->id()`, `auth()->user()`,
     * `Auth::check()` e `request()->user()` eram null em TODO request —
     * tela e ação reativa. Código gerado com `created_by = auth()->id()`
     * gravava NULL em silêncio, e a sessão #bW0nBn (11/set/2026) gastou
     * seis rodadas culpando a action do PDV por um "guard que não propaga".
     *
     * Aqui, com a sessão logada, o guard recebe o usuário da sessão SÓ
     * para este request (`setUser`, sem `login()` — nada é gravado na
     * sessão do Laravel, e o logout do app continua sendo o que apaga
     * `logged`). Prefere o modelo real do provider (`config/auth.php` →
     * `App\Models\Iam\User`); provider quebrado (AUTH_MODEL inexistente,
     * tabela ausente) cai num `GenericUser` com os dados da sessão — pior
     * do que o Eloquent, melhor do que null. Nunca lança: a ponte é
     * cortesia, não porta.
     */
    private function bridgeGuard(): void
    {
        $userId = (int) session('userid');
        if ($userId <= 0) {
            return;
        }

        try {
            $guard = Auth::guard();
            if ($guard->check()) {
                return; // app que já faz Auth::login() por conta própria
            }

            $user = null;
            if (method_exists($guard, 'getProvider')) {
                try {
                    $provider = $guard->getProvider();
                    $user = $this->loadedUser($provider, $userId) ?? $provider->retrieveById($userId);
                } catch (\Throwable) {
                    $user = null;
                }
            }

            $guard->setUser($user ?? new GenericUser([
                'id'        => $userId,
                'name'      => (string) session('username', ''),
                'login'     => (string) session('login', ''),
                'email'     => (string) session('usermail', ''),
                'unit_id'   => session('userunitid'),
                'tenant_id' => session('tenant_id'),
            ]));
        } catch (\Throwable) {
            // guard exótico sem setUser/provider: segue sem ponte.
        }
    }

    /**
     * O cadastro que a checagem do usuário da sessão já leu neste pedido, para
     * não consultá-lo de novo. Só quando o provider devolveria a mesma linha: é
     * o MESMO modelo dele (`AUTH_MODEL` próprio continua sendo lido por ele), sem
     * consulta ajustada (`withQuery`), e o cadastro passa pelos filtros do Model
     * — na lixeira, ou escondido por um filtro do app, o `CurrentUser` devolve
     * null e quem responde é o provider, como sempre.
     *
     * Ponte por `class_exists` sobre o NOME, como as outras: app com o template
     * anterior não tem a classe e segue com a leitura do provider.
     */
    private function loadedUser(object $provider, int $userId): ?\Illuminate\Contracts\Auth\Authenticatable
    {
        $current = 'App\\Service\\Iam\\CurrentUser';
        if (! method_exists($provider, 'getModel') || ! class_exists($current) || ! method_exists($current, 'find')) {
            return null;
        }
        if (method_exists($provider, 'getQueryCallback') && $provider->getQueryCallback() !== null) {
            return null;
        }
        $user = $current::find($userId);

        return $user instanceof \Illuminate\Contracts\Auth\Authenticatable
            && $user::class === ltrim((string) $provider->getModel(), '\\') ? $user : null;
    }

    /**
     * Recalcula a permissão da sessão quando a licença mudou POR FORA dela.
     *
     * `session('programs')`/`session('unit_modules')` são calculados no login.
     * Quando o cliente paga um upgrade, quem escreve na licença é outro
     * processo (webhook do provedor, "marcar como paga" do dono) e a sessão
     * dele continua com o menu de antes — o módulo pago só apareceria depois de
     * sair e entrar. O serviço do APP compara um carimbo de revisão (uma
     * leitura de cache) e recarrega só quando mudou.
     *
     * Ponte por `class_exists` sobre o NOME: o pacote não depende de classe do
     * app. App gerado com framework anterior ao serviço simplesmente não tem a
     * classe e este método é um no-op. try/catch porque um recálculo de menu
     * não pode derrubar request nenhum.
     */
    private function refreshStalePermissions(): void
    {
        $refresher = 'App\\Service\\Iam\\SessionPermissionRefresher';

        if (! class_exists($refresher) || ! method_exists($refresher, 'refreshIfStale')) {
            return;
        }

        try {
            $refresher::refreshIfStale();
        } catch (\Throwable) {
            // otimização de sessão: falha aqui nunca vira falha de request
        }
    }

    /**
     * Expira a sessão quando a senha vence DURANTE ela.
     *
     * O modal do login cobre quem entra com a senha vencida; uma sessão de
     * "lembrar de mim" dura até 30 dias sem passar por lá, então sem esta
     * checagem a validade nunca alcançaria quem marcou a caixa. O serviço do
     * APP decide (no máximo uma consulta por hora por sessão) e devolve `true`
     * quando já derrubou a sessão — aqui só resta responder como se responde a
     * um não-logado.
     *
     * Ponte por `class_exists` sobre o NOME, igual ao refreshStalePermissions:
     * o pacote não depende de classe do app, e app gerado com framework
     * anterior ao serviço simplesmente não tem a classe. try/catch porque uma
     * política de senha não pode derrubar request nenhum — na dúvida, deixa
     * passar (o login ainda vai cobrar a troca na próxima entrada).
     */
    private function enforcePasswordPolicy(): bool
    {
        $guard = 'App\\Service\\Iam\\PasswordExpirationGuard';

        if (! class_exists($guard) || ! method_exists($guard, 'enforceIfStale')) {
            return false;
        }

        try {
            return (bool) $guard::enforceIfStale();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Derruba a sessão de quem foi apagado ou inativado depois do login.
     *
     * Ponte por `class_exists` sobre o NOME, igual ao enforcePasswordPolicy: o
     * pacote não depende de classe do app. Com o arquivo presente, é ele que
     * responde, e o pacote confere também a lixeira do Model; sem ele,
     * {@see SessionAccount::ended()}. Na dúvida, deixa passar.
     */
    private function enforceSessionUser(): bool
    {
        $guard = 'App\\Service\\Iam\\SessionUserGuard';

        if (! class_exists($guard)) {
            return SessionAccount::ended() && $this->dropSession(revokeTokens: true);
        }
        if (! method_exists($guard, 'enforce')) {
            return false;
        }

        try {
            if ($guard::enforce()) {
                return true;
            }
        } catch (\Throwable) {
            // sem a resposta do app, resta a lixeira
        }

        return SessionAccount::inTrash() && $this->dropSession(revokeTokens: true);
    }

    /** A leitura é a mesma do enforceSessionUser: não há consulta a mais. */
    private function enforceAccountCut(): bool
    {
        return \Mad\Security\SocialAccountLink::sessionEnded() && $this->dropSession();
    }

    /**
     * Esvazia a sessão e grava, com o mesmo `_token`: a página aberta ainda
     * envia com ele, e o login seguinte não pode responder 419.
     *
     * Não usa o `LoginForm::freeSession()`, que é do app. `$revokeTokens` cancela antes os tokens do assistente que a
     * sessão segurava, no app que tem o serviço deles.
     */
    private function dropSession(bool $revokeTokens = false): true
    {
        $tokens = 'App\\Service\\Mcp\\McpTokenService';
        if ($revokeTokens && class_exists($tokens) && method_exists($tokens, 'revokeSessionTokens')) {
            try {
                $tokens::revokeSessionTokens();
            } catch (\Throwable) {
                // a sessão cai do mesmo jeito
            }
        }
        $token = session()->token();
        session()->flush();
        session(['_token' => $token]);
        session()->save();

        return true;
    }

    private function resolveClass(Request $request): string
    {
        $class = (string) ($request->route('class') ?? $request->get('class', ''));
        if ($class !== '') {
            return $class;
        }

        $token = $_POST['mad_state'] ?? null;
        if ($token) {
            $decoded = MadComponent::_decryptState((string) $token);
            if (is_array($decoded) && !empty($decoded['class'])) {
                return (string) $decoded['class'];
            }
        }

        return '';
    }

    private function publicEntry(): string
    {
        $ini = AppConfig::get();
        if (($ini['general']['public_view'] ?? '0') === '1') {
            return (string) ($ini['general']['public_entry'] ?? '');
        }

        return '';
    }

    /** @param  string|null  $target  tela para onde mandar (porta da tela pública); vazio = login do app */
    private function deny(Request $request, ?string $target = null)
    {
        $loginUrl = $target !== null && $target !== '' ? MadRoutes::urlFor($target) : MadRoutes::loginUrl();

        if ($this->isWire($request)) {
            // Porta de tela pública com destino próprio: o desvio de sempre.
            if ($target !== null && $target !== '') {
                return new JsonResponse(['error' => 'Permission denied', 'redirect' => $loginUrl], 401);
            }

            return $this->sessionExpired($request);
        }

        // Navegação até uma tela: o login leva o destino e devolve a pessoa a
        // ela depois de entrar ({@see LoginDestination}).
        if ($target === null || $target === '') {
            $method   = $request->route('method');
            $loginUrl = LoginDestination::loginUrl($request, $this->resolveClass($request), is_string($method) ? $method : null);
        }

        // Literal JS (não entidade HTML): dentro do <script> o `&amp;` não vira
        // `&` e quebraria os parâmetros do destino.
        $url = json_encode($loginUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        return new Response(
            '<script>window.location.href=' . $url . ';</script>',
            401,
            ['Content-Type' => 'text/html; charset=utf-8']
        );
    }

    /**
     * Ação de uma tela aberta com a sessão que não vale mais (venceu, o usuário
     * foi inativado, a senha venceu no meio dela). Fórum #630: o navegador ia
     * direto ao login, o clique se perdia sem aviso e, depois de entrar, a
     * pessoa caía no Início — um Salvar nessa hora parecia gravado.
     *
     * A ação continua sem rodar (a resposta sai daqui, antes do controller). O
     * corpo diz ao `mad-livewire.js` que é sessão vencida (`session_expired`):
     * ele mostra o aviso, e o botão leva a `redirect`, o login que volta para a
     * tela da página ({@see LoginDestination::loginUrlFromPage()}). `error` e
     * `redirect` continuam: o JS de antes (em cache) segue indo ao login.
     * Nenhum dado da sessão ou do pedido vai na resposta.
     */
    private function sessionExpired(Request $request): JsonResponse
    {
        return new JsonResponse(
            [
                'error'           => self::text('session_expired', 'Sua sessão não é mais válida. Faça login novamente para continuar.'),
                'title'           => self::text('session_expired_title', 'Sessão expirada'),
                'login_label'     => self::text('session_expired_login', 'Entrar novamente'),
                'session_expired' => true,
                'redirect'        => LoginDestination::loginUrlFromPage($request),
            ],
            401,
            ['Cache-Control' => 'no-store, private'],
            JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_UNESCAPED_UNICODE
        );
    }

    /** Texto do grupo `mad.js` do catálogo do framework, com a reserva em pt-BR. */
    private static function text(string $key, string $fallback): string
    {
        try {
            $t = \Mad\I18n\MadLang::t('mad.js.' . $key);
            if (is_string($t) && $t !== '' && $t !== 'mad.js.' . $key) {
                return $t;
            }
        } catch (\Throwable) {
            // cai na reserva
        }

        return $fallback;
    }

    private function isWire(Request $request): bool
    {
        if (str_contains($request->path(), '_mad-wire')) {
            return true;
        }

        // Serviço de um campo (combo, busca, CEP): o fetch dele não diz que é um
        // pedido de script, e o campo mostra na tela o `error` do JSON. Quem abre o
        // endereço no navegador pede text/html e segue para o login.
        $accept = (string) $request->header('Accept');
        if (str_starts_with($request->path(), 'app/services/') && ! str_contains($accept, 'text/html')) {
            return true;
        }

        return $request->ajax() && str_contains($accept, 'application/json');
    }
}
