<?php

namespace Mad\Http;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Conteúdo da tela dentro do casco, na abertura da página inteira (F5, link
 * direto, favorito).
 *
 * Antes o navegador recebia só o casco e pedia o conteúdo em seguida, no mesmo
 * endereço com `X-Mad-Partial`: dois boots do Laravel, e a tela só aparecia
 * depois do segundo. Aqui o {@see \Mad\Http\Controllers\MadAppController} roda
 * a tela no MESMO pedido, depois de montar o casco (a ordem de sempre), e a
 * resposta que o navegador buscaria vai guardada num `<script>` JSON antes do
 * `</body>`. O `Mad.bootShell()` a lê por `window.__madBootPrefetch`, o mesmo
 * caminho da resposta pedida no `<head>` (fw#603): a tela entra pela mesma
 * injeção, com o mesmo status, os mesmos cabeçalhos e o mesmo HTML.
 *
 * Os middlewares rodam uma vez só, e a tela também: o que ela respondeu (a
 * tela, o cartão de erro, o JSON da ação recusada, a página de erro do app para
 * a exceção que escapa dela) é o que vai no casco. Fica de fora, com o casco de
 * sempre e o navegador buscando o conteúdo:
 *
 *  - o que nem chega a rodar a tela (redirecionamento e 403 dos middlewares);
 *  - resposta que não é texto, anexo ou redirecionamento, inclusive quando é o
 *    tratador de erros do app que a dá (a tela roda de novo no pedido do
 *    conteúdo: não há como entregar um desvio dentro do casco);
 *  - pedido que não é a navegação de uma página ({@see isPageNavigation()});
 *  - casco do app que carrega o conteúdo de outro jeito ({@see fits()}).
 *
 * Tela que encerra o processo no meio (`exit`, `dd()`, estouro de memória ou de
 * tempo) não deixa resposta nenhuma: o navegador é mandado de volta ao mesmo
 * endereço com um cookie curto que desliga o embutido nele ({@see retryPlain()}).
 *
 * Desligar: `mad.shell.embed_content` (`MAD_SHELL_EMBED_CONTENT=false`) no app
 * todo; `mad.shell.embed_except` para as telas listadas.
 */
final class ShellContent
{
    /** Id do `<script type="application/json">` com a resposta da tela. */
    public const ELEMENT_ID = 'mad-boot-content';

    /** Cookie (não cifrado) com a marca do endereço que sai sem o conteúdo. */
    public const PLAIN_COOKIE = 'mad_shell_plain';

    /** Por quanto tempo o endereço marcado sai sem o conteúdo. */
    private const PLAIN_SECONDS = 3600;

    /** O pedido do conteúdo que o casco faz no `<head>` (layout.blade.php, fw#603). */
    private const PREFETCH_SCRIPT = '~<script>[^<]*window\.__madBootPrefetch\s*=[^<]*</script>~';

    /** Endereço da tela que está rodando dentro do casco; null fora disso. */
    private static ?string $running = null;

    private static bool $shutdownRegistered = false;

    /** A tela deste pedido pode ir dentro do casco? */
    public static function wanted(Request $request, string $class): bool
    {
        if (! filter_var(config('mad.shell.embed_content', true), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        $except = config('mad.shell.embed_except', []);
        $except = is_string($except) ? explode(',', $except) : (array) $except;
        $except = array_map(static fn ($c): string => class_basename(trim((string) $c)), $except);

        return ! in_array(class_basename($class), $except, true)
            && self::isPageNavigation($request)
            && ($_COOKIE[self::PLAIN_COOKIE] ?? null) !== self::mark($request->getRequestUri());
    }

    /**
     * É o navegador abrindo uma página, e não outra coisa pedindo este endereço?
     *
     * Até aqui um GET sem `X-Mad-Partial` só devolvia o casco; quem rodava a
     * tela era o JavaScript dele. Embutir em qualquer GET faria
     * `<img src="/app/grupos/onDelete?id=5">` num texto escrito por outra
     * pessoa executar a ação na sessão de quem lê. Só a navegação de verdade —
     * a que rodaria o JavaScript do casco de qualquer jeito — roda a tela aqui:
     *
     *  - `Sec-Fetch-Dest: document` (todo navegador atual, em HTTPS e localhost);
     *  - `iframe` só onde o app pode ser aberto num (`mad.frameable`, o Teste
     *    Online): fora dele o navegador recusa a moldura e nada rodaria;
     *  - sem o cabeçalho (HTTP numa rede interna, navegador antigo) não dá para
     *    separar a página de uma moldura: vale só a abertura simples da tela,
     *    sem método na rota;
     *  - busca antecipada (`Sec-Purpose: prefetch`) nunca: a pessoa pode não abrir.
     */
    public static function isPageNavigation(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->headers->has('X-Mad-Partial') || $request->ajax()) {
            return false;
        }
        foreach (['Sec-Purpose', 'Purpose', 'X-Moz'] as $header) {
            if (stripos((string) $request->headers->get($header, ''), 'prefetch') !== false) {
                return false;
            }
        }

        $dest = strtolower((string) $request->headers->get('Sec-Fetch-Dest', ''));
        if ($dest !== '') {
            return $dest === 'document'
                || (in_array($dest, ['iframe', 'frame'], true) && (bool) config('mad.frameable', false));
        }

        $method = $request->route()?->parameter('method') ?? $request->input('method');

        return stripos((string) $request->headers->get('Accept', ''), 'text/html') !== false
            && in_array($method, [null, '', 'show'], true);
    }

    /**
     * O casco montado recebe o conteúdo? Precisa do `Mad.bootShell()` e do
     * `</body>`, e o pedido do `<head>`, se houver, tem de ser o conhecido
     * (senão ele sairia junto e a tela rodaria duas vezes).
     */
    public static function fits(string $shell): bool
    {
        return str_contains($shell, 'Mad.bootShell')
            && strripos($shell, '</body>') !== false
            && (! str_contains($shell, '__madBootPrefetch') || preg_match(self::PREFETCH_SCRIPT, $shell) === 1);
    }

    /**
     * Roda a tela como o pedido do conteúdo faria (com `X-Mad-Partial`) e
     * devolve a resposta dela, ou null quando ela não pode ir no casco.
     *
     * @param  callable(): mixed  $content
     */
    public static function capture(Request $request, callable $content): ?BaseResponse
    {
        self::registerShutdown();
        self::$running = $request->getRequestUri();
        $request->headers->set('X-Mad-Partial', '1');
        $level = ob_get_level();

        try {
            $response = $content();
        } catch (\Throwable $e) {
            // Exceção que escapa da tela (o show() trata as dela). Deixar o
            // navegador pedir o conteúdo rodaria a tela outra vez, e o que ela
            // gravou antes de falhar seria gravado em dobro: o tratador de erros
            // do app responde aqui, como responderia àquele pedido.
            self::closeBuffers($level);
            $handler = app(ExceptionHandler::class);
            $handler->report($e);
            $response = $handler->render($request, $e);
        } finally {
            self::closeBuffers($level);
            $request->headers->remove('X-Mad-Partial');
            self::$running = null;
        }

        return $response instanceof BaseResponse && self::embeddable($response) ? $response : null;
    }

    private static function closeBuffers(int $level): void
    {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }

    /** Resposta que o navegador leria como texto: tela, cartão de erro, JSON da recusa. */
    private static function embeddable(BaseResponse $response): bool
    {
        if (! $response instanceof Response && ! $response instanceof JsonResponse) {
            return false; // redirecionamento, arquivo, fluxo
        }
        $status = $response->getStatusCode();
        $type   = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type', 'text/html'))[0]));

        return $status >= 200 && ! in_array($status, [204, 205], true)
            && ($status < 300 || $status >= 400)
            && ! $response->headers->has('Content-Disposition')
            && in_array($type, ['text/html', 'application/json', 'text/plain'], true)
            && is_string($response->getContent());
    }

    /** Põe a resposta da tela no casco, com os cookies que ela trouxe. */
    public static function embed(Response $shell, BaseResponse $content): void
    {
        foreach ($content->headers->getCookies() as $cookie) {
            $shell->headers->setCookie($cookie);
        }
        $shell->setContent(self::withContent((string) $shell->getContent(), $content));
    }

    private static function withContent(string $shell, BaseResponse $content): string
    {
        $headers = [];
        foreach ($content->headers->all() as $name => $values) {
            if ($name === 'content-type' || str_starts_with($name, 'x-mad-')) {
                $headers[$name] = (string) ($values[0] ?? '');
            }
        }

        // JSON_HEX_TAG: nenhum "<" do conteúdo aparece no casco — nem </script>,
        // nem um </body> ou <head> que outro middleware procure na página.
        $json = json_encode(
            ['status' => $content->getStatusCode(), 'statusText' => BaseResponse::$statusTexts[$content->getStatusCode()] ?? '', 'headers' => $headers, 'body' => (string) $content->getContent()],
            JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );

        $shell = (string) preg_replace(self::PREFETCH_SCRIPT, '', $shell);
        $at    = (int) strripos($shell, '</body>');

        return substr($shell, 0, $at)
            . '<script type="application/json" id="' . self::ELEMENT_ID . '">' . $json . "</script>\n"
            . self::reader()
            . substr($shell, $at);
    }

    /**
     * Entrega a resposta guardada ao bootShell como se o navegador a tivesse
     * buscado: com o endereço dela, que o modal de erro mostra.
     */
    private static function reader(): string
    {
        return '<script>(function(){try{var e=document.getElementById("' . self::ELEMENT_ID . '"),c=JSON.parse(e.textContent);'
            . 'e.parentNode.removeChild(e);'
            . 'var r=new Response(c.body,{status:c.status,statusText:c.statusText,headers:c.headers}),u=location.pathname+location.search;'
            . 'Object.defineProperty(r,"url",{value:location.origin+u});'
            . 'window.__madBootPrefetch={url:u,res:Promise.resolve(r)};}catch(x){}})();</script>' . "\n";
    }

    // ── Tela que encerra o processo ─────────────────────────────────────────

    /** Uma tela está rodando dentro do casco neste momento? */
    public static function running(): bool
    {
        return self::$running !== null;
    }

    /**
     * Resposta para a tela que morreu dentro do casco: o mesmo endereço de
     * novo, sem o conteúdo. A pessoa vê o casco com o erro dentro, como sempre,
     * em vez de uma página de erro solta.
     */
    public static function retryPlain(): Response
    {
        $uri = (string) self::$running;
        self::$running = null;

        $response = new Response('', 302, ['Location' => $uri, 'Cache-Control' => 'no-store, private']);
        $response->headers->setCookie(new Cookie(
            self::PLAIN_COOKIE, self::mark($uri), time() + self::PLAIN_SECONDS, '/', null, null, true, false, Cookie::SAMESITE_LAX
        ));

        return $response;
    }

    /**
     * `exit`/`dd()` dentro da tela: o que ela ecoou não é uma página. Se nada
     * saiu ainda, vale o {@see retryPlain()}; se a tela já mandou o arquivo
     * dela (download escrito à mão), o navegador o recebeu e está entregue.
     */
    private static function registerShutdown(): void
    {
        if (self::$shutdownRegistered || PHP_SAPI === 'cli') {
            return;
        }
        self::$shutdownRegistered = true;

        register_shutdown_function(static function (): void {
            if (self::$running === null || headers_sent()) {
                return;
            }
            while (ob_get_level() > 0 && @ob_end_clean()) {
                // descarta o que a tela ecoou
            }
            header_remove();
            self::retryPlain()->send();
        });
    }

    private static function mark(string $uri): string
    {
        return substr(hash('sha256', $uri), 0, 16);
    }
}
