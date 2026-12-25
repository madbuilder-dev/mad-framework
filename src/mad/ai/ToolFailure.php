<?php

namespace Mad\Ai;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Mad\I18n\MadLang;
use Mad\Log\ToolErrorLog;
use Mad\Mcp\McpScopeException;
use Mad\Security\ProtectedDataException;

/**
 * A frase fixa no lugar do erro de uma ferramenta de IA. O erro de verdade já
 * foi para o registro: o report() vazio evita a segunda linha.
 */
final class ToolFailure extends \RuntimeException
{
    /**
     * O texto que pode sair do servidor: a mensagem escrita para a pessoa, como
     * está, ou a frase fixa. O erro vai para o registro como sempre foi, pelo
     * report(); $logged diz que quem chamou já registrou.
     */
    public static function text(\Throwable $e, bool $logged = false): string
    {
        if ($e instanceof ValidationException) {
            return implode(' ', $e->validator->errors()->all()) ?: $e->getMessage();
        }
        if ($e instanceof self || self::isForPeople($e)) {
            return $e->getMessage();
        }

        if (! $logged) {
            report($e);
        }

        return MadLang::t('mad.ai.tool_failed');
    }

    /** Regra de negócio e recusa de permissão ou de escopo. */
    public static function isForPeople(\Throwable $e): bool
    {
        return $e instanceof \DomainException
            || $e instanceof AuthorizationException
            || $e instanceof McpScopeException
            || $e instanceof ProtectedDataException;
    }

    public function report(): void
    {
    }
}
