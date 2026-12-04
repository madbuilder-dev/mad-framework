<?php

namespace Mad\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Mad\Support\QueryMeter;

/**
 * Escreve a régua de consultas ({@see QueryMeter}) na resposta: `Server-Timing`
 * e `X-Mad-Db`. Só para quem está logado: o visitante de um app em debug não
 * precisa saber quantas consultas a página fez. Registrado só com
 * `APP_DEBUG=true`.
 */
class MeterQueries
{
    public function __construct(private QueryMeter $meter) {}

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // O debug pode ter sido desligado neste pedido (HideDebugFromGuests).
        if (config('app.debug') && $request->hasSession() && $request->session()->get('logged')) {
            $response->headers->set('Server-Timing', $this->meter->serverTiming(), false);
            $response->headers->set('X-Mad-Db', $this->meter->summary());
        }

        return $response;
    }

    public function terminate(Request $request, $response): void
    {
        $this->meter->reset();
    }
}
