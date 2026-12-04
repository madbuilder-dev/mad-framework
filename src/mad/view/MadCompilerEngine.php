<?php

namespace Mad\View;

use ErrorException;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\ViewException;
use Throwable;

/**
 * Motor Blade que não cai quando o cache das telas é limpo no meio do pedido
 * (fórum #479): o `view:clear` (deploy, "Limpar caches" da Central) apaga os
 * compilados que os pedidos em andamento acabaram de conferir ou de gravar.
 *
 * Só entra em ação quando o compilado DESTA view sumiu, o que acontece antes de
 * ela começar: compila de novo e tenta outra vez. Erro de dentro da tela passa
 * direto, e uma tela que já começou a ser desenhada nunca é desenhada de novo.
 */
class MadCompilerEngine extends CompilerEngine
{
    private const TRIES = 5;

    public function get($path, array $data = [])
    {
        $this->lastCompiled[] = $path;

        if (! isset($this->compiledOrNotExpired[$path]) && $this->compiler->isExpired($path)) {
            $this->compileView($path);
        }

        $results = $this->evaluatePath($this->compiler->getCompiledPath($path), $data);

        $this->compiledOrNotExpired[$path] = true;

        array_pop($this->lastCompiled);

        return $results;
    }

    protected function evaluatePath($path, $data)
    {
        $view = end($this->lastCompiled);

        for ($try = 1; ; $try++) {
            try {
                return parent::evaluatePath($path, $data);
            } catch (ViewException $e) {
                if ($try === self::TRIES || ! $this->vanishedBeforeStart($e, $path)) {
                    throw $e;
                }
                $this->compileView($view);
            }
        }
    }

    /**
     * O próprio compilado sumiu antes do `require`? O erro de uma view de dentro
     * já vem embrulhado numa ViewException; o nosso é o do Filesystem.
     */
    private function vanishedBeforeStart(ViewException $e, string $path): bool
    {
        $cause = $e->getPrevious();

        return ($cause instanceof FileNotFoundException || $cause instanceof ErrorException)
            && ! $cause instanceof ViewException
            && (str_starts_with($cause->getMessage(), "File does not exist at path {$path}")
                || str_starts_with($cause->getMessage(), "require({$path})"));
    }

    /** Compila e grava; pasta ou arquivo do cache apagado no meio da gravação = grava de novo. */
    private function compileView(string $view): void
    {
        for ($try = 1; ; $try++) {
            try {
                $this->compiler->compile($view);

                return;
            } catch (Throwable $e) {
                if ($try === self::TRIES || ! $this->cacheError($e, $view)) {
                    throw $e;
                }
                clearstatcache();
            }
        }
    }

    private function cacheError(Throwable $e, string $view): bool
    {
        return $e instanceof ErrorException
            && (str_contains($e->getMessage(), dirname($this->compiler->getCompiledPath($view)))
                || str_starts_with($e->getMessage(), 'tempnam()'));
    }
}
