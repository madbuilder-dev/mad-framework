<?php

namespace Mad\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Mad\Support\VibePreview;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Agent Bridge em TODA página HTML do Teste Online (Modo Vibe, item 2).
 *
 * A plataforma injeta o bridge editando três views (shell/layout, shell/login,
 * site/layout — AgentBridgeInjector). Página de erro (403, 404, 419, 500) não
 * passa por nenhuma delas: o agente via `page_without_bridge` e ficava cego
 * justo onde mais precisava olhar. Este middleware GLOBAL anexa o mesmo bloco
 * antes do `</body>` de qualquer documento HTML que ainda não o tenha —
 * inclusive os que o handler de exceção renderizou. Fragmento (navegação
 * parcial, cortina, janela) não: entra numa página que já tem a ponte.
 *
 * Só é registrado com MAD_AGENT_BRIDGE=1 e MAD_AGENT_BRIDGE_ORIGINS
 * preenchido (MadServiceProvider). Os assets em public/ continuam vindo da
 * plataforma; aqui só a tag.
 */
class InjectAgentBridge
{
    /** Mesmo marker do AgentBridgeInjector: um só para o bloco inteiro. */
    public const MARKER = 'data-mad-agent-bridge';

    /** Na ordem: core antes da camada MAD (tags clássicas, sem defer). */
    public const SCRIPTS = ['agent-bridge.js', 'agent-bridge-mad.js'];

    /**
     * O `?v=` é o MAIOR mtime entre todos os assets copiados, nas duas tags —
     * a mesma regra do injector: uma edição só na camada MAD não pode seguir
     * servindo o JS velho do cache do navegador.
     */
    private const VERSION_FILES = [
        'agent-revision.php', 'agent-bridge.js', 'agent-bridge-mad.js', 'agent-bridge-html2canvas.js',
    ];

    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        // Navegação parcial (Mad.load/navigate, bootShell): a resposta é
        // fragmento e o casco que a recebe já tem a ponte (fw#611).
        if ($response instanceof Response && !$request->headers->has('X-Mad-Partial')) {
            self::inject($response);
        }

        return $response;
    }

    public static function inject(Response $response): void
    {
        if ($response instanceof BinaryFileResponse
            || $response instanceof StreamedResponse
            || $response instanceof JsonResponse) {
            return;
        }

        $type = (string) $response->headers->get('Content-Type', '');
        if ($type !== '' && stripos($type, 'text/html') === false) {
            return;
        }
        if (stripos((string) $response->headers->get('Content-Disposition', ''), 'attachment') !== false) {
            return;
        }

        $html = $response->getContent();
        if (!is_string($html) || $html === '' || str_contains($html, self::MARKER) || !self::isDocument($html)) {
            return;
        }
        $pos = self::bodyClosePosition($html);
        if ($pos === null) {
            return;
        }

        $origins = VibePreview::agentBridgeOrigins();
        if ($origins === []) {
            return;
        }

        $response->setContent(substr($html, 0, $pos) . self::tags($origins) . substr($html, $pos));
        $response->headers->remove('Content-Length');
    }

    /**
     * Documento inteiro: começa por `<!doctype` ou `<html` (sem diferenciar
     * caixa), depois de BOM, espaço e comentários (a página de exceção do
     * Symfony abre com um). Fragmento — aba, cortina lateral, janela, resposta
     * de um fetch sem `X-Mad-Partial` — não recebe a ponte: entra numa página
     * que já a tem, e um `</body>` dele está dentro de um texto (string JS,
     * `srcdoc`, `<template>`), onde a tag injetada cortava o script, fechava
     * o atributo ou ia parar no modelo (fw#611).
     */
    private static function isDocument(string $html): bool
    {
        return preg_match('~\A(?:\xEF\xBB\xBF)?(?:\s++|<!--.*?-->)*+<(?:!doctype|html)\b~is', $html) === 1;
    }

    /**
     * Onde fica o `</body>` de verdade: o último FORA de <script>, <style>,
     * <textarea> e comentário. Um `</body>` dentro de um texto de script (um
     * documento de exemplo guardado numa variável JS, como o da aba E-mail das
     * Preferências) não fecha nada: a tag injetada ali encerrava o script da
     * tela no meio do texto, e o navegador acusava "Invalid or unexpected
     * token" ao rodar o resto (fw#611). Sem nenhum fora desses blocos, nada
     * é injetado.
     */
    private static function bodyClosePosition(string $html): ?int
    {
        $pos = strripos($html, '</body>');
        if ($pos === false) {
            return null;
        }

        $found = preg_match_all('~<(script|style|textarea)\b[^>]*>.*?</\1\s*>|<!--.*?-->~is', $html, $m, PREG_OFFSET_CAPTURE);
        if ($found === false) {
            return $pos; // HTML grande demais para a regex: fica o último, como antes
        }

        $blocks = [];
        foreach ($m[0] as [$text, $start]) {
            $blocks[] = [$start, $start + strlen($text)];
        }
        while ($pos !== false) {
            $inside = false;
            foreach ($blocks as [$from, $to]) {
                if ($pos > $from && $pos < $to) {
                    $inside = true;
                    break;
                }
            }
            if (!$inside) {
                return $pos;
            }
            $pos = $pos > 0 ? strripos(substr($html, 0, $pos), '</body>') : false;
        }

        return null;
    }

    /** @param list<string> $origins */
    public static function tags(array $origins): string
    {
        $version = self::version();
        $originsAttr = htmlspecialchars(implode(',', $origins), ENT_QUOTES);
        $auth = self::authenticated() ? 1 : 0;

        $tag = '';
        foreach (self::SCRIPTS as $script) {
            $tag .= '    <script ' . self::MARKER . ' src="/' . $script . '?v=' . $version . '" data-allowed-origins="'
                . $originsAttr . '" data-mad-auth="' . $auth . '"></script>' . "\n";
        }
        return $tag;
    }

    private static function version(): int
    {
        $public = function_exists('public_path') ? public_path() : getcwd() . '/public';
        $mtimes = [];
        foreach (self::VERSION_FILES as $file) {
            $m = @filemtime($public . '/' . $file);
            if ($m !== false) {
                $mtimes[] = (int) $m;
            }
        }
        return $mtimes ? max($mtimes) : 0;
    }

    /**
     * Sessão autenticada? O shell perguntava ao `Auth::check()`, que só
     * enxerga o usuário nas rotas que passaram pelo MadAuthenticate (ele faz a
     * ponte sessão → guard); a página de erro não passa. A sessão do app
     * (`logged`, gravada no login) responde nos dois casos.
     */
    private static function authenticated(): bool
    {
        try {
            if (\Illuminate\Support\Facades\Auth::check()) {
                return true;
            }
        } catch (\Throwable) {
            // sem guard configurado: cai na sessão
        }
        try {
            return \Mad\Security\PermissionGate::isLogged();
        } catch (\Throwable) {
            return false;
        }
    }
}
