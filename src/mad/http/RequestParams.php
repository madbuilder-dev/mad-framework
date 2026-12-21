<?php

namespace Mad\Http;

/**
 * Leitura dos parâmetros com que uma tela abre — a regra única de quem os monta
 * ({@see \Mad\Component\MadComponent::show()} e a porta das telas públicas,
 * {@see \Mad\Security\PermissionGate}).
 */
final class RequestParams
{
    /** Prefixo do parâmetro que uma tela repassa às que ela abre. */
    public const FORWARD_PREFIX = '_forward_param_';

    /**
     * Nomes que pertencem ao despacho do pedido, não aos dados da tela: quem os
     * define é a rota. Um parâmetro repassado nunca os preenche.
     */
    private const DISPATCH_KEYS = ['class', 'method', 'static'];

    /**
     * O nome pode ser repassado de uma tela para outra? Fora: os do despacho e
     * os internos do framework (`_…`, `mad_…`).
     */
    public static function isForwardable(string $key): bool
    {
        // O PHP lê `a.b` e `a b` da URL e do formulário como `a_b`; no JSON o nome chega cru.
        $key = strtr(strtolower(trim($key)), '. ', '__');

        return $key !== ''
            && $key[0] !== '_'
            && !str_starts_with($key, 'mad_')
            && !in_array($key, self::DISPATCH_KEYS, true);
    }

    /**
     * Separa os parâmetros repassados (já sem o prefixo) dos demais.
     *
     * @param  array<int|string, mixed> $params
     * @return array{0: array<string, mixed>, 1: array<int|string, mixed>} [repassados, próprios]
     */
    public static function split(array $params): array
    {
        $forward = [];
        $own     = [];
        foreach ($params as $key => $value) {
            if (!str_starts_with((string) $key, self::FORWARD_PREFIX)) {
                $own[$key] = $value;
                continue;
            }
            $name = substr((string) $key, strlen(self::FORWARD_PREFIX));
            if (self::isForwardable($name)) {
                $forward[$name] = $value;
            }
        }

        return [$forward, $own];
    }

    /**
     * O texto é, igual, um valor que veio no pedido atual? O que a tela declara
     * (modelo de célula, de cartão, de barra) nunca é.
     */
    public static function contains(string $text): bool
    {
        if (trim($text) === '') {
            return false;
        }
        $sources = [$_GET, $_POST, $_REQUEST];
        if (function_exists('app') && app()->bound('request')) {
            $sources[] = request()->all();
        }
        $wanted = [$text, base64_encode($text)];
        $found  = false;
        array_walk_recursive($sources, static function ($value) use ($wanted, &$found): void {
            $found = $found || (is_string($value) && in_array($value, $wanted, true));
        });

        return $found;
    }
}
