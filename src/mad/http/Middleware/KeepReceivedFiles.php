<?php

namespace Mad\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Mad\Http\ReceivedFiles;

/**
 * Deixa os arquivos do pedido no formato de {@see ReceivedFiles}, em todas as
 * rotas.
 */
class KeepReceivedFiles
{
    public function handle(Request $request, Closure $next): mixed
    {
        ReceivedFiles::apply($request);

        return $next($request);
    }
}
