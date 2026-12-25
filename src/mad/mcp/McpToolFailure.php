<?php

namespace Mad\Mcp;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Mad\I18n\MadLang;
use Mad\Log\ToolErrorLog;
use Mad\Security\ProtectedDataException;

/**
 * A resposta de uma tool do MCP que não terminou: a mensagem escrita para a
 * pessoa sai como está; qualquer outra vira a frase fixa, e o registro do
 * aplicativo diz onde foi ({@see ToolErrorLog}). $reads é para a tool que só
 * lê: nada ficou pela metade.
 */
final class McpToolFailure
{
    public static function text(\Throwable $e, string $tool, string $entity = '', bool $reads = false): string
    {
        if ($e instanceof ValidationException) {
            return implode(' ', $e->validator->errors()->all()) ?: $e->getMessage();
        }
        if (self::isForPeople($e)) {
            return $e->getMessage();
        }

        ToolErrorLog::write($e, $tool, $entity);

        return MadLang::t($reads ? 'mad.mcp.read_failed' : 'mad.mcp.tool_failed');
    }

    /** Regra de negócio, recusa de permissão, de escopo ou de dado protegido, e os avisos fixos do gateway. */
    private static function isForPeople(\Throwable $e): bool
    {
        return $e instanceof \DomainException
            || $e instanceof AuthorizationException
            || $e instanceof McpScopeException
            || $e instanceof ProtectedDataException
            // a classe exata: a PDOException também é RuntimeException e nasce no mesmo arquivo
            || (in_array($e::class, [\InvalidArgumentException::class, \RuntimeException::class], true)
                && $e->getFile() === (new \ReflectionClass(McpTableGateway::class))->getFileName());
    }
}
