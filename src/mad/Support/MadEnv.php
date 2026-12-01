<?php

namespace Mad\Support;

/**
 * Variável de ambiente lida onde o `.env` realmente chega.
 *
 * O Laravel carrega o `.env` em `$_ENV` e `$_SERVER` sempre; em `getenv()`
 * só quando `putenv()` está liberado. Hospedagem que põe `putenv` em
 * `disable_functions` (padrão do aaPanel, comum em painéis compartilhados)
 * deixa o `getenv()` cego para tudo o que está no `.env`: um
 * `MAD_REST_DRIVER_ENABLED=true` ali não ligava o Driver REST (fórum #459).
 *
 * Ordem: `$_ENV`, `$_SERVER`, `getenv()` — a mesma fonte do `env()` do
 * Laravel, mas sem depender do repositório dele (vale fora do container e
 * com o config em cache, quando o `.env` não é carregado e só sobra o
 * ambiente real do processo).
 *
 * Vazio conta como ausente: quem decide o padrão é quem chama (fail-closed).
 */
final class MadEnv
{
    /** Valor cru (texto) da variável, ou `null` se ausente/vazia. */
    public static function get(string $key): ?string
    {
        foreach ([$_ENV[$key] ?? null, $_SERVER[$key] ?? null] as $v) {
            if (is_scalar($v) && trim((string) $v) !== '') {
                return trim((string) $v);
            }
        }
        $v = getenv($key);

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
}
