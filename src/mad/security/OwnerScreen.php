<?php

namespace Mad\Security;

use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/**
 * A Central de Comando: quem a usa é decidido pela regra do aplicativo
 * (`BuilderPermissionService::checkPermission()`), a mesma ao abrir a tela e em
 * cada ação do canal reativo. As ações rodam pelo botão (POST): o endereço só
 * abre a tela.
 */
final class OwnerScreen
{
    private const COMMAND_CENTER = 'App\\Control\\Builder\\CommandCenter';

    private const APP_RULE = ['App\\Service\\Builder\\BuilderPermissionService', 'checkPermission'];

    public static function is(string $class): bool
    {
        return is_a($class, self::COMMAND_CENTER, true);
    }

    /**
     * A tela é a Central e a regra do aplicativo recusa esta sessão?
     * Aplicativo sem a regra: vale o login `admin`.
     */
    public static function refuses(string $class): bool
    {
        if (! self::is($class)) {
            return false;
        }

        try {
            if (is_callable(self::APP_RULE)) {
                call_user_func(self::APP_RULE);

                return false;
            }

            return session('login') !== OwnerAdmin::LOGIN;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * O endereço que pede uma ação da Central sem ser pelo botão: 405.
     *
     * @param array<int|string, mixed> $params os do pedido mais os da rota
     */
    public static function guard(string $class, array $params): void
    {
        $method = $params['method'] ?? null;
        if (is_string($method) && $method !== '' && $method !== 'show'
            && self::is($class) && ! request()->isMethod('post')) {
            throw new MethodNotAllowedHttpException(['POST']);
        }
    }
}
