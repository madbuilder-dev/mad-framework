<?php

namespace Mad\Support;

/**
 * `force-case="sentence"` (fórum #646): só a primeira letra do texto em
 * maiúscula, o resto em minúscula. Espelho do modo `sentence` de
 * `_madApplyForceCase` (mad-ui.js): os dois lados têm de dar o mesmo texto.
 *
 * "Primeira letra" é a primeira que TEM maiúscula: espaço, número, símbolo e
 * emoji antes dela ficam como estão, e `º`/`ª` não contam ("1º andar" vira
 * "1º Andar"). Sigla no meio fica minúscula: não há como saber que é sigla.
 */
final class SentenceCase
{
    public static function apply(string $value): string
    {
        $lower = mb_strtolower($value, 'UTF-8');
        $done  = false;

        return preg_replace_callback('/\p{Ll}/u', static function (array $m) use (&$done): string {
            if ($done) {
                return $m[0];
            }
            $upper = mb_strtoupper($m[0], 'UTF-8');
            if ($upper === $m[0]) {
                return $m[0];
            }
            $done = true;

            // `ß` vira duas letras: fica como está, senão cada passada mudaria o texto.
            return mb_strlen($upper, 'UTF-8') === 1 ? $upper : $m[0];
        }, $lower) ?? $lower;
    }
}
