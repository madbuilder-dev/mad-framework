<?php

namespace Mad\Grid;

/**
 * A contagem da linha expansível (fórum #659) não conseguiu pôr de volta alguma
 * coisa que a abertura da tela de dentro mexeu. É a única falha dela que chega à
 * listagem: melhor a tela de erro do que seguir o pedido no estado da outra tela.
 *
 * @internal
 */
final class RowCountNotRestored extends \RuntimeException
{
    /**
     * Roda todas as devoluções, mesmo que alguma falhe; se falhou, avisa no fim.
     *
     * @param iterable<\Closure> $steps
     */
    public static function unless(iterable $steps): void
    {
        $failed = null;
        foreach ($steps as $step) {
            try {
                $step();
            } catch (\Throwable $e) {
                $failed ??= $e;
            }
        }
        if ($failed !== null) {
            throw $failed instanceof self
                ? $failed
                : new self('Linha expansível: o estado do app não voltou depois da contagem', 0, $failed);
        }
    }
}
