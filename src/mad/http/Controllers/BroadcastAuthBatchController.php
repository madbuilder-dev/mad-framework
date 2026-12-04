<?php

namespace Mad\Http\Controllers;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /broadcasting/auth-batch — autoriza vários canais ao vivo num pedido só.
 *
 * Abrir uma tela assina os canais do chat e o dos avisos, e o cliente do Reverb
 * pede a autorização de cada um separadamente: um boot do Laravel por canal (e
 * mais um por conversa do chat). O `MadEcho` (mad-notify.js) junta os pedidos do
 * mesmo instante e manda para cá.
 *
 * Esta rota não decide nada: cada canal é entregue à rota que já o autoriza
 * (`/broadcasting/auth-notifications` para os avisos, `/broadcasting/auth` para
 * o resto), com os middlewares próprios dela, e a resposta volta ao lado do
 * canal. App que trocou essas rotas continua com a regra dele; rota desligada é
 * canal recusado. Recusa ou falha de um canal não afeta os outros.
 *
 *   pedido:   {"channels": [{"channel_name": "…", "socket_id": "…"}, …]}
 *   resposta: {"results":  [{"status": 200, "data": {"auth": "…"}}, {"status": 403}, …]}  (mesma ordem)
 */
class BroadcastAuthBatchController
{
    /** Canais por pedido: o cliente manda o resto em outro. */
    public const MAX = 100;

    private const ROUTE = '/broadcasting/auth';

    private const NOTIFICATIONS_ROUTE = '/broadcasting/auth-notifications';

    public function __construct(private Router $router, private ExceptionHandler $errors)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $channels = $request->input('channels');
        if (! is_array($channels) || $channels === [] || count($channels) > self::MAX) {
            return new JsonResponse(['error' => 'channels: de 1 a ' . self::MAX], 422);
        }

        $results = [];
        foreach ($channels as $item) {
            $channel = is_array($item) && is_string($item['channel_name'] ?? null) ? $item['channel_name'] : '';
            $socket  = is_array($item) && is_string($item['socket_id'] ?? null) ? $item['socket_id'] : '';

            $results[] = $channel === '' || $socket === ''
                ? ['status' => 403]
                : $this->authorize($request, $channel, $socket);
        }

        return new JsonResponse(['results' => $results], 200, ['Cache-Control' => 'no-store, private']);
    }

    /** @return array{status: int, data?: array<string, mixed>} */
    private function authorize(Request $batch, string $channel, string $socket): array
    {
        $path = str_starts_with($channel, 'private-notifications.') ? self::NOTIFICATIONS_ROUTE : self::ROUTE;
        $one  = $this->singleRequest($batch, $path, $channel, $socket);

        // A regra pode ler o pedido pelo `request()` ou pela fachada: vale o do canal.
        self::bindRequest($one);
        try {
            $response = $this->run($batch, $one);
        } catch (\Throwable $e) {
            // Recusa (403), rota desligada (404) ou falha: a mesma resposta que o
            // pedido separado daria, só deste canal.
            $this->errors->report($e);
            $response = $this->errors->render($one, $e);
        } finally {
            self::bindRequest($batch);
        }

        $status = $response->getStatusCode();
        $data   = $status === 200 ? json_decode((string) $response->getContent(), true) : null;

        return is_array($data) ? ['status' => 200, 'data' => $data] : ['status' => $status === 200 ? 403 : $status];
    }

    /** O pedido corrente do app, trocado como o Kernel do Laravel faz (container e fachada). */
    private static function bindRequest(Request $request): void
    {
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }

    /** A rota do canal, com os middlewares que ela tem além dos que este pedido já passou. */
    private function run(Request $batch, Request $one): Response
    {
        $route = $this->router->getRoutes()->match($one);
        $one->setRouteResolver(static fn () => $route);

        $passed = $batch->route() !== null ? $this->router->gatherRouteMiddleware($batch->route()) : [];
        $own    = array_values(array_udiff(
            $this->router->gatherRouteMiddleware($route),
            $passed,
            static fn ($a, $b): int => (is_string($a) ? $a : spl_object_hash($a)) <=> (is_string($b) ? $b : spl_object_hash($b))
        ));

        return (new Pipeline(app()))
            ->send($one)
            ->through($own)
            ->then(fn (Request $r) => $this->router->prepareResponse($r, $route->run()));
    }

    private function singleRequest(Request $batch, string $path, string $channel, string $socket): Request
    {
        $one = Request::create(
            $batch->getSchemeAndHttpHost() . $path,
            'POST',
            ['channel_name' => $channel, 'socket_id' => $socket],
            $batch->cookies->all(),
            [],
            ['REMOTE_ADDR' => $batch->server->get('REMOTE_ADDR'), 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );
        if ($batch->hasSession()) {
            $one->setLaravelSession($batch->session());
        }
        $one->setUserResolver($batch->getUserResolver());

        return $one;
    }
}
