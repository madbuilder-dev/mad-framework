<?php

namespace Mad\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Mad\Routing\MadRoutes;
use Mad\Routing\RoutingDriver;
use Mad\Security\SocialAccountLink as Link;
use Mad\Security\SocialAccountPage as Page;

/**
 * Primeira entrada com Google ou Microsoft numa conta que já tem senha.
 *
 * O login do app corre inteiro como sempre (empresa, unidade, termos, segunda
 * etapa). No fim, antes de a sessão valer, este middleware a guarda no servidor
 * e mostra as telas do {@see Page}. Quando a pessoa termina, devolve a sessão.
 *
 * Mora no pacote, no fim do grupo `web`, e a página responde no endereço que a
 * pessoa abrir: não há rota nova, e a tela de login copiada pelo app não muda.
 *
 *  - ORIGEM: a tentativa de login aberta pela volta do provedor leva a marca
 *    `via`, que atravessa a troca de modais do login.
 *  - ABERTA: gravada na sessão ANTES de o login rodar. Se o pedido for
 *    interrompido depois de a sessão ser gravada, o próximo ainda a encontra e
 *    mostra a tela.
 *  - GUARDADA: a sessão inteira, fora do alcance das telas.
 */
class LinkSocialAccount
{
    private const HOLD = 'mad_account_hold';

    private const OPEN = 'mad_account_open';

    private const ATTEMPT = 'mad_login_attempt';

    private const TICKET = 'mad_social_ticket';

    /** Segundos para concluir as telas. */
    public const TTL = 600;

    public function handle(Request $request, Closure $next): mixed
    {
        if (! $request->hasSession()) {
            return $next($request);
        }
        $startedAt = microtime(true);

        $held = $this->before($request);
        if ($held !== null) {
            return $held;
        }
        $before = session('logged') ? (int) session('userid') : 0;
        $via    = $this->via();
        $origin = $this->impersonator();

        $response = $next($request);

        try {
            $this->after($request, $before, $via, $origin, $startedAt);
        } catch (\Throwable $e) {
            // Sem conseguir conferir, a entrada não vale.
            Link::log('entrada', $e);
            $this->end();
            $this->flash(Page::t('failed'));
        }

        return $response;
    }

    // ── antes do pedido ──────────────────────────────────────────────────

    /** Resposta pronta quando há uma entrada guardada; null = o pedido segue. */
    private function before(Request $request): mixed
    {
        if (session('logged')) {
            $open = session(self::OPEN);
            if (is_array($open) && (int) ($open['uid'] ?? 0) === (int) session('userid')) {
                try {
                    $this->settle($open);
                } catch (\Throwable $e) {
                    Link::log('entrada', $e);
                    $this->end();
                }
            } elseif ($open !== null) {
                session()->forget(self::OPEN);
            }
            // As rotas de tela conferem no MadAuthenticate, com a linha já lida.
            if (session('logged') && ! $this->isScreen($request) && Link::sessionEnded()) {
                $this->end();
            }
        }

        $hold = session(self::HOLD);
        if (is_array($hold)) {
            return $this->held($request, $hold);
        }

        $this->prepareAttempt($request);

        return null;
    }

    /** A tentativa de login em curso: origem, código do corte e o aviso de entrada aberta. */
    private function prepareAttempt(Request $request): void
    {
        // Usuário e senha digitados começam outra tentativa: a do provedor acaba aqui.
        if ($request->isMethod('POST') && $request->input('mad_action') === 'onLogin') {
            $this->forgetAttempt();
        }
        $this->markOrigin();

        $attempt = session(self::ATTEMPT);
        if (is_array($attempt)) {
            $code = Link::code(Link::row((int) ($attempt['user_id'] ?? 0)));
            if ($code !== null && ! hash_equals($code, (string) ($attempt['code'] ?? ''))) {
                $this->forgetAttempt();
            }
        }

        $via = $this->via();
        if ($via !== null && (! session('logged') || $via['uid'] !== (int) session('userid'))) {
            session([self::OPEN => $via]);
        } elseif (session()->has(self::OPEN)) {
            session()->forget(self::OPEN);
        }
    }

    /** A volta do provedor deixou uma tentativa aberta: anota de onde ela veio. */
    private function markOrigin(): void
    {
        $ticket  = session(self::TICKET);
        $attempt = session(self::ATTEMPT);
        if (! is_array($ticket) || ! is_array($attempt) || isset($attempt['via'])) {
            return;
        }
        $id  = (int) ($attempt['user_id'] ?? 0);
        $row = Link::row($id);
        if ($row === null) {
            return;
        }
        $attempt['via'] = [
            'uid'      => $id,
            'provider' => (string) ($ticket['provider'] ?? ''),
            'hash'     => Link::emailHash($id, $row->email ?? null),
        ];
        // O provedor acabou de confirmar a pessoa: vale o código de agora.
        $attempt['code'] = Link::code($row);
        session([self::ATTEMPT => $attempt]);
    }

    /** @return array{uid: int, provider: string, hash: string}|null */
    private function via(): ?array
    {
        $attempt = session(self::ATTEMPT);
        $via     = is_array($attempt) ? ($attempt['via'] ?? null) : null;

        return is_array($via) ? $via : null;
    }

    /** Quem está personificando nesta sessão; 0 = ninguém. */
    private function impersonator(): int
    {
        $service = 'App\\Service\\Iam\\ImpersonationService';
        if ((string) (session('impersonated_by') ?? '') === '' || ! defined($service . '::ORIGIN')) {
            return 0;
        }

        return (int) (session(constant($service . '::ORIGIN'))['id'] ?? 0);
    }

    private function forgetAttempt(): void
    {
        session()->forget([self::ATTEMPT, self::TICKET, self::OPEN]);
    }

    // ── depois do pedido ─────────────────────────────────────────────────

    private function after(Request $request, int $before, ?array $via, int $origin, float $startedAt): void
    {
        $now = session('logged') ? (int) session('userid') : 0;

        // Ninguém entrou neste pedido. A volta do provedor também passa por aqui
        // quando o navegador já está com uma conta aberta.
        if ($now === 0 || $now === $before) {
            $this->markOrigin();
            $this->stampAttempt($startedAt);

            return;
        }

        if ($before !== 0) {
            // Personificação, ou a volta dela: não é um login.
            $impersonation = (string) (session('impersonated_by') ?? '') !== '' || $origin === $now;
            if ($impersonation || $via === null || $via['uid'] !== $now) {
                Link::switchedAccount($before, $now, $startedAt);
                $this->forgetAttempt();

                return;
            }
        }
        session()->forget(self::HOLD); // entrou por outro caminho: a guardada não serve mais
        $row = Link::stampSession($now, $startedAt);

        if ($via !== null && $via['uid'] === $now) {
            $this->settle($via);

            return;
        }
        session()->forget(self::OPEN);

        // Entrou com a senha nova, e a pergunta sobre as chaves ficou em aberto.
        // Pedido com Bearer não é uma pessoa entrando.
        if ($row !== null && $request->bearerToken() === null && Link::keysPending($row)) {
            $this->hold(['uid' => $now, 'provider' => '', 'hash' => Link::emailHash($now, $row->email ?? null)], 'keys');
        }
    }

    /** Tentativa nova (senha conferida, falta uma etapa): guarda o código que vale. */
    private function stampAttempt(float $startedAt): void
    {
        $attempt = session(self::ATTEMPT);
        if (! is_array($attempt) || array_key_exists('code', $attempt)) {
            return;
        }
        $row = Link::row((int) ($attempt['user_id'] ?? 0));
        if ($row !== null && Link::cutSince($row, $startedAt)) {
            $this->forgetAttempt();

            return;
        }
        $attempt['code'] = Link::code($row);
        session([self::ATTEMPT => $attempt]);
    }

    /** Entrou pelo provedor: segue direto ou mostra as telas. */
    private function settle(array $via): void
    {
        $columns = Link::ensureColumns();
        $row     = Link::row($via['uid']);
        if ($row === null || ! hash_equals($via['hash'], Link::emailHash($via['uid'], $row->email ?? null))) {
            throw new \RuntimeException('social account changed');
        }

        if ($columns && Link::linked($row)) {
            if (Link::keysPending($row)) {
                $this->hold($via, 'keys');
            } else {
                session()->forget(self::OPEN);
            }

            return;
        }
        if (Link::neverHadPassword($row)) {
            if ($columns) {
                Link::confirmInvited($via['uid'], $via['hash']);
            }
            session()->forget(self::OPEN);

            return;
        }
        $this->hold($via, 'password');
    }

    // ── entrada guardada ─────────────────────────────────────────────────

    private function hold(array $via, string $step): void
    {
        // Os tokens de sessão nascem no login do app: morrem aqui, e a entrada
        // devolvida ganha outros.
        $embed = session()->has('embed_copilot_token');
        $this->mcp('revokeSessionTokens');

        $payload = session()->all();
        unset($payload[self::OPEN], $payload[self::ATTEMPT], $payload[self::TICKET]);
        $hold = $via + [
            'payload' => $payload, 'step' => $step, 'at' => now()->getTimestamp(), 'embed' => $embed,
            'shown' => $step === 'keys' ? Link::keysSignature(Link::keys($via['uid'])) : null,
        ];
        $token = session()->token();
        session()->flush();
        session(['_token' => $token, self::HOLD => $hold]);
    }

    private function held(Request $request, array $hold): mixed
    {
        // Começou de novo pelo provedor: a entrada guardada não serve mais.
        if ($request->routeIs('login.social.*')) {
            $this->drop();
            $this->prepareAttempt($request);

            return null;
        }
        if (! $this->isApp($request)) {
            return null; // página pública: segue como visitante
        }

        $row = Link::row($hold['uid']);
        if ((now()->getTimestamp() - (int) $hold['at']) > self::TTL || ! $this->stillValid($row, $hold)) {
            $this->drop();
            if ($hold['provider'] !== '') {
                $this->flash(Page::t('expired', ['provider' => $this->label($hold)]));
            }

            return $this->isPage($request) || $this->isStep($request) ? $this->toLogin() : $this->refuse();
        }

        if ($this->isStep($request)) {
            if (! hash_equals((string) session()->token(), (string) $request->input('_token'))) {
                return redirect($this->home(), 303);
            }

            return $this->answer($request, $hold, $row);
        }
        if (! $this->isPage($request)) {
            return $this->refuse();
        }

        return $this->page($request, $hold, $row);
    }

    private function stillValid(?object $row, array $hold): bool
    {
        if ($row === null || ! hash_equals($hold['hash'], Link::emailHash($hold['uid'], $row->email ?? null))) {
            return false;
        }

        return \Mad\Support\IamFlag::userOn($row);
    }

    private function page(Request $request, array $hold, object $row): Response
    {
        if (! isset($hold['dest']) && $request->getBaseUrl() . $request->getPathInfo() !== parse_url($this->login(), PHP_URL_PATH)) {
            $hold['dest'] = '/' . ltrim($request->getRequestUri(), '/'); // sempre neste endereço
        }
        $error = (string) ($hold['error'] ?? '');
        unset($hold['error']);

        $view = [
            'step' => $hold['step'], 'provider' => $this->label($hold), 'email' => (string) ($row->email ?? ''),
            'error' => $error, 'mail' => $hold['step'] === 'mail' && $this->delivers(),
        ];
        if ($hold['step'] === 'keys') {
            $view['keys']  = Link::keys($hold['uid']);
            $hold['shown'] = Link::keysSignature($view['keys']);
        }
        session([self::HOLD => $hold]);

        return $this->html(Page::render($view, $this->wire()));
    }

    private function html(string $page): Response
    {
        return new Response($page, 200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store, private',
            'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'same-origin',
        ]);
    }

    private function answer(Request $request, array $hold, object $row): mixed
    {
        $step = (string) $request->input(Page::FIELD);
        $at   = $hold['step'];

        try {
            if ($step === 'cancel') {
                $this->drop();

                return $this->toLogin();
            }
            if ($step === 'password' && $at === 'password') {
                return $this->password($request, $hold, $row);
            }
            if ($step === 'forgot' && $at === 'password') {
                return $this->go(['step' => $hold['provider'] === 'google' ? 'reset' : 'mail'] + $hold);
            }
            if ($step === 'back' && in_array($at, ['reset', 'mail'], true)) {
                return $this->go(['step' => 'password'] + $hold);
            }
            if ($step === 'reset' && $at === 'reset') {
                if (! Link::ensureColumns()) {
                    return $this->go(['step' => 'password', 'error' => Page::t('failed')] + $hold);
                }
                Link::resetAccess($hold['uid'], $hold['hash']);
                $this->notice($row, $this->label($hold));

                return $this->keysOrDone($hold);
            }
            if ($step === 'mail' && $at === 'mail') {
                return $this->mailLink($request, $hold, $row);
            }
            if (in_array($step, ['keep', 'remove'], true) && $at === 'keys') {
                return Link::confirm($hold['uid'], $hold['hash'], (string) $hold['shown'], $step === 'remove')
                    ? $this->release($hold)
                    : $this->go(['error' => Page::t('keys_changed')] + $hold);
            }
        } catch (\Throwable $e) {
            Link::log($at, $e);

            return $this->go(['error' => Page::t('failed')] + $hold);
        }

        return redirect($this->home(), 303);
    }

    private function password(Request $request, array $hold, object $row): mixed
    {
        $wait = $this->throttle($request, $row);
        if ($wait > 0) {
            return $this->go(['error' => Page::t('throttled', ['minutes' => (string) $wait])] + $hold);
        }
        if (! Link::passwordMatches($row, (string) $request->input('password'))) {
            $this->throttle($request, $row, true);

            return $this->go(['error' => Page::t('wrong')] + $hold);
        }

        return $this->keysOrDone($hold);
    }

    /** Há chaves: pergunta. Não há: liga a conta e devolve a entrada. */
    private function keysOrDone(array $hold): mixed
    {
        $keys = Link::keys($hold['uid']);
        if ($keys === [] && Link::confirm($hold['uid'], $hold['hash'])) {
            return $this->release($hold);
        }

        return $this->go(['step' => 'keys', 'shown' => Link::keysSignature(Link::keys($hold['uid']))] + $hold);
    }

    /** Uma gravação só: some a entrada guardada e volta a sessão, já com o código de agora. */
    private function release(array $hold): mixed
    {
        $payload = $hold['payload'];
        $codes   = (array) ($payload[Link::SESSION_CODES] ?? []);
        $codes[$hold['uid']] = Link::code(Link::row($hold['uid']));
        $payload[Link::SESSION_CODES] = $codes;

        session()->flush();
        session($payload);
        if ($hold['embed']) {
            $this->mcp('startSessionEmbed', (int) $hold['uid'], (string) session('login'));
        }

        return redirect()->to($hold['dest'] ?? $this->home(), 303);
    }

    private function go(array $hold): mixed
    {
        session([self::HOLD => $hold]);

        return redirect($this->home(), 303);
    }

    /** Desiste da entrada guardada; o navegador fica livre para outra conta. */
    private function drop(): void
    {
        $token = session()->token();
        try {
            $log = 'App\\Service\\Log\\AccessLogService';
            if (class_exists($log)) {
                $log::registerLogout();
            }
        } catch (\Throwable) {
            // o registro de saída não segura a desistência
        }
        session()->flush();
        session(['_token' => $token]);
    }

    /** Encerra a sessão como o login do app encerra (preserva o token do formulário). */
    private function end(): void
    {
        $this->mcp('revokeSessionTokens');
        $token = session()->token();
        session()->flush();
        session(['_token' => $token]);
    }

    // ── senha e e-mail ───────────────────────────────────────────────────

    /**
     * O mesmo contador do login, pelo identificador que a pessoa digitaria lá.
     *
     * @return int minutos de espera; 0 = pode tentar
     */
    private function throttle(Request $request, object $row, bool $failed = false): int
    {
        $ip      = (string) $request->ip();
        $limiter = 'App\\Service\\Iam\\LoginRateLimiter';
        $logins  = array_unique(array_filter([mb_strtolower((string) ($row->login ?? '')), mb_strtolower((string) ($row->email ?? ''))]));

        if (! class_exists($limiter)) {
            $key = 'mad-account-link|' . $row->id . '|' . $ip;
            if ($failed) {
                RateLimiter::hit($key, 900);
            }

            return RateLimiter::tooManyAttempts($key, 5) ? max(1, (int) ceil(RateLimiter::availableIn($key) / 60)) : 0;
        }

        $keys = array_map(static fn (string $login): string => $limiter::keyFor($ip, $login), $logins);
        if ($failed) {
            array_map([$limiter, 'registerFailure'], $keys);
            $limiter::registerFailureIp($limiter::keyForIp($ip));

            return 0;
        }
        try {
            array_map([$limiter, 'check'], $keys);
            $limiter::checkIp($limiter::keyForIp($ip));
        } catch (\Throwable $e) {
            return max(1, (int) ceil((int) ($e->retryAfter ?? 900) / 60));
        }

        return 0;
    }

    /** O link de troca de senha que o app já envia, com o mesmo limite de pedidos. */
    private function mailLink(Request $request, array $hold, object $row): mixed
    {
        if (! $this->delivers() || ! Link::ensureColumns()) {
            return $this->go(['error' => Page::t('failed')] + $hold);
        }
        $origin  = 'mad-account-mail|' . $hold['uid'] . '|' . $request->ip();
        $account = 'mad-account-mail|' . $hold['uid'];
        if (! RateLimiter::tooManyAttempts($origin, 3) && ! RateLimiter::tooManyAttempts($account, 5)) {
            RateLimiter::hit($origin, 900);
            RateLimiter::hit($account, 3600);

            Link::requestCut($hold['uid'], $hold['hash']);
            $user = \App\Models\Iam\User::allUnits()->findOrFail($hold['uid']);
            \App\Service\Iam\PasswordSetupLinkService::send($user);
        }

        // A entrada guardada acaba aqui: o link pode ser aberto neste navegador.
        $email = (string) ($row->email ?? '');
        $this->drop();

        return $this->html(Page::render(['step' => 'sent', 'provider' => $this->label($hold), 'email' => $email], $this->login()));
    }

    private function delivers(): bool
    {
        try {
            $settings = 'App\\Service\\Email\\MailSettings';

            return class_exists($settings) && (bool) ($settings::status()['delivers'] ?? false);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Aviso à pessoa. Sem nome no texto; envio que falha não segura a entrada. */
    private function notice(object $row, string $provider): void
    {
        try {
            if (! $this->delivers()) {
                return;
            }
            $app     = (string) (mad_app_config()['general']['title'] ?? config('app.name', ''));
            $subject = Page::t('notice_subject');
            $html    = '<p>' . htmlspecialchars(Page::t('notice_text', ['app' => $app, 'provider' => $provider]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
            \App\Service\Email\MailService::send((string) $row->email, $subject, \App\Service\Email\EmailTemplateService::wrap($html, $subject));
        } catch (\Throwable $e) {
            Link::log('aviso', $e);
        }
    }

    // ── apoio ────────────────────────────────────────────────────────────

    private function mcp(string $method, mixed ...$args): void
    {
        try {
            $service = 'App\\Service\\Mcp\\McpTokenService';
            if (class_exists($service) && method_exists($service, $method)) {
                $service::{$method}(...$args);
            }
        } catch (\Throwable $e) {
            Link::log('token de sessão', $e);
        }
    }

    private function flash(string $message): void
    {
        $service = 'App\\Service\\Iam\\SocialLoginService';
        if (class_exists($service)) {
            $service::flashError($message);
        }
    }

    private function label(array $hold): string
    {
        return $hold['provider'] === 'microsoft' ? 'Microsoft' : 'Google';
    }

    private function isStep(Request $request): bool
    {
        return $request->isMethod('POST') && is_string($request->input(Page::FIELD));
    }

    /** Navegação até uma página, e não um pedido feito por ela. */
    private function isPage(Request $request): bool
    {
        $mode = (string) $request->headers->get('Sec-Fetch-Mode', '');

        return $request->isMethod('GET') && ! $request->ajax() && ! $request->expectsJson() && ($mode === '' || $mode === 'navigate');
    }

    private function isScreen(Request $request): bool
    {
        return in_array('mad.auth', $request->route()?->gatherMiddleware() ?? [], true);
    }

    private function isApp(Request $request): bool
    {
        $path   = rtrim($request->getPathInfo(), '/');
        $prefix = RoutingDriver::prefix();

        return $this->isScreen($request) || $path === $prefix || str_starts_with($path, $prefix . '/');
    }

    private function refuse(): JsonResponse
    {
        return new JsonResponse(['error' => 'Permission denied', 'redirect' => $this->home()], 401);
    }

    private function toLogin(): mixed
    {
        return redirect($this->login(), 303);
    }

    private function login(): string
    {
        return MadRoutes::absoluteUrl(MadRoutes::loginUrl());
    }

    private function home(): string
    {
        return MadRoutes::absoluteUrl(RoutingDriver::appBase());
    }

    private function wire(): string
    {
        return MadRoutes::absoluteUrl(RoutingDriver::appBase() . '/_mad-wire');
    }
}
