<?php

namespace Mad\Security;

use Illuminate\Http\Request;
use Mad\Component\MadComponent;
use Mad\Registry\ControlRegistry;
use Mad\Routing\MadRoutes;

/**
 * Para onde voltar depois do login.
 *
 * Quem abre `/app/<rota>?a=1` sem sessão vai ao login; o endereço do login leva
 * a tela pedida em `previous_class` / `previous_method` e os parâmetros da
 * query (o mesmo contrato que o `LoginForm` já lia), e depois de entrar a pessoa
 * cai nela, não no Início. Quem JÁ tem sessão e abre
 * `/app/login?previous_class=X&…` vai direto para X. Ação de uma tela aberta
 * com a sessão vencida (o wire) volta para a tela da página que a fez
 * ({@see loginUrlFromPage()}, fórum #630).
 *
 * Só tela do próprio app: classe com nome de classe, carregável e filha de
 * `MadComponent` — nunca URL livre (sem open redirect). A permissão de abrir a
 * tela continua com quem a abre: aqui só se escolhe o destino.
 */
final class LoginDestination
{
    /** Chaves que não viajam como parâmetro da tela. */
    private const RESERVED = ['class', 'method', 'static', 'previous_class', 'previous_method', 'previous_parameters', 'mad_state', '_token'];

    /** Teto do endereço do login: parâmetro demais não vira URL gigante. */
    private const MAX_QUERY = 1500;

    /** Teto do endereço da página (Referer) que a volta lê. */
    private const MAX_PAGE_URL = 2048;

    /**
     * Endereço do login que volta para a tela pedida. Pedido que não é
     * navegação (POST, chamada do wire) ou tela que não serve de destino: o
     * login puro, como antes.
     */
    public static function loginUrl(Request $request, string $class, ?string $method = null): string
    {
        $login = MadRoutes::loginUrl();
        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            return $login;
        }
        // Só o NOME é conferido aqui: este caminho atende o visitante sem login,
        // e carregar a tela (class_exists) faria uma tela com erro de
        // compilação devolver 500 em vez do login. O LoginForm confere a classe
        // de verdade antes de usar o destino.
        $class = ControlRegistry::idFor($class);
        if (!self::isClassName($class)) {
            return $login;
        }

        $query = ['previous_class' => $class];
        $method = is_string($method) ? trim($method) : '';
        if ($method !== '' && $method !== 'show' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $method)) {
            $query['previous_method'] = $method;
        }
        // Parâmetros da rota (o {id} de /pedidos/{id}/editar) e da query.
        $route = $request->route();
        $params = array_merge(
            $route && method_exists($route, 'parameters') ? (array) $route->parameters() : [],
            $request->query()
        );
        foreach ($params as $k => $v) {
            if (!is_string($k) || in_array($k, self::RESERVED, true) || !is_scalar($v)) {
                continue;
            }
            $query[$k] = (string) $v;
        }

        $qs = http_build_query($query);
        if (strlen($qs) > self::MAX_QUERY) {
            $qs = http_build_query(array_intersect_key($query, array_flip(['previous_class', 'previous_method'])));
        }

        return $login . '?' . $qs;
    }

    /**
     * Endereço do login para quem estava numa tela quando a sessão venceu no
     * meio de uma ação (Salvar, Buscar, ação do grid: o pedido do wire, fórum
     * #630). O pedido é um POST e não diz qual tela a pessoa via; quem diz é o
     * endereço da página que o fez (o Referer).
     *
     * A volta é a mesma da navegação ({@see loginUrl()}): o endereço da página
     * só serve para achar a TELA (a rota do app → classe, método e
     * parâmetros), e o login recebe `previous_class`/`previous_method`, nunca
     * um endereço. Endereço de outro domínio, fora do app, com esquema que não
     * é http(s), ou que não abre uma tela: login puro, como antes (Início).
     */
    public static function loginUrlFromPage(Request $request): string
    {
        $login = MadRoutes::loginUrl();
        try {
            $path = self::appPath((string) $request->headers->get('referer', ''), $request);
            if ($path === null) {
                return $login;
            }
            $page  = Request::create($path, 'GET');
            $route = app('router')->getRoutes()->match($page);
        } catch (\Throwable) {
            // 404, método não aceito (não é tela), domínio inválido no pedido:
            // a recusa continua sendo a da sessão, nunca um erro.
            return $login;
        }
        $page->setRouteResolver(static fn () => $route);

        $class  = $route->parameter('class') ?? $page->query('class');
        $method = $route->parameter('method') ?? $page->query('method');
        if (!is_string($class) || $class === '') {
            return $login;
        }

        return self::loginUrl($page, $class, is_string($method) ? $method : null);
    }

    /**
     * Caminho do próprio app, com a query e sem a pasta onde o app mora
     * (`/app/grupos/1/editar?aba=2`), de um endereço que veio de fora (o
     * Referer). Null quando não é: outro domínio, `//domínio`, esquema que não
     * é http(s), usuário/senha no endereço, barra invertida, espaço, caractere
     * de controle, `.`/`..` no caminho, fora da pasta do app ou longo demais.
     */
    public static function appPath(string $url, Request $request): ?string
    {
        if ($url === '' || strlen($url) > self::MAX_PAGE_URL || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        if (isset($parts['scheme']) || isset($parts['host'])) {
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true)
                || strtolower((string) ($parts['host'] ?? '')) !== strtolower($request->getHost())) {
                return null;
            }
        }

        $path = (string) ($parts['path'] ?? '');
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')
            || preg_match('#(^|/)\.{1,2}(/|$)#', $path) === 1) {
            return null;
        }

        // App numa pasta (`/sistema/public/app/...`): as rotas não têm a pasta.
        $base = rtrim($request->getBasePath(), '/');
        if ($base !== '') {
            $inside = null;
            foreach (array_unique(array_filter([rtrim($request->getBaseUrl(), '/'), $base])) as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                    $inside = substr($path, strlen($prefix));
                    break;
                }
            }
            if ($inside === null) {
                return null;
            }
            $path = $inside === '' ? '/' : $inside;
        }

        $query = (string) ($parts['query'] ?? '');

        return $path . ($query !== '' ? '?' . $query : '');
    }

    /**
     * Endereço da tela de destino lido da query do login
     * (`previous_class`/`previous_method` + parâmetros), ou null quando não há
     * destino válido.
     *
     * @param array<string, mixed> $query
     */
    public static function urlFromQuery(array $query): ?string
    {
        $class = is_string($query['previous_class'] ?? null) ? trim($query['previous_class']) : '';
        if (!self::isAllowedClass($class)) {
            return null;
        }
        $method = is_string($query['previous_method'] ?? null) ? trim($query['previous_method']) : '';
        if ($method !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $method)) {
            $method = '';
        }
        $params = [];
        foreach ($query as $k => $v) {
            if (is_string($k) && !in_array($k, self::RESERVED, true) && is_scalar($v)) {
                $params[$k] = (string) $v;
            }
        }

        return MadRoutes::urlFor($class, $method !== '' ? $method : null, $params);
    }

    /** Parece nome de classe (sem URL, sem espaço) e não é o próprio login. */
    public static function isClassName(string $class): bool
    {
        $class = trim($class);

        return $class !== '' && $class !== 'LoginForm' && preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $class) === 1;
    }

    /**
     * Tela do próprio app que pode ser destino: nome de classe (sem URL, sem
     * espaço), carregável, filha de `MadComponent`, e não o próprio login.
     */
    public static function isAllowedClass(string $class): bool
    {
        $class = trim($class);
        if (!self::isClassName($class)) {
            return false;
        }
        try {
            return class_exists($class) && is_subclass_of($class, MadComponent::class)
                && ControlRegistry::idFor($class) !== 'LoginForm';
        } catch (\Throwable $e) {
            return false;
        }
    }
}
