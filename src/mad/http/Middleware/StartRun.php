<?php

namespace Mad\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Mad\Support\RunState;

/** Cada pedido começa com os valores da subida do app ({@see RunState}). */
class StartRun
{
    public function handle(Request $request, Closure $next): mixed
    {
        RunState::open(app());

        return $next($request);
    }
}
