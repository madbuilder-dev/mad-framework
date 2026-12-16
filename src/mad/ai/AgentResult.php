<?php

namespace Mad\Ai;

use Laravel\Ai\Responses\Data\TextUsage;

/**
 * AgentResult — retorno de AgentRunner::run().
 *
 * Substitui o retorno antigo (string pura) por um VO que tambem carrega o
 * consumo de tokens (Usage do laravel/ai) e se a iteracao foi abortada pelo
 * cliente. Usado pelo EmbedChatController p/ gravar mad_ai_token_usage.
 *
 *   text     texto final agregado (p/ persistir no historico)
 *   usage    consumo combinado (null em abort ou quando o provider nao reporta)
 *   aborted  true se o cliente desconectou no meio do stream
 *   model    modelo que RESPONDEU, como o provedor (ou a plataforma, no
 *            proxy) informou no stream; null = não informado (o Consumo de IA
 *            grava o configurado)
 */
final class AgentResult
{
    public function __construct(
        public string $text,
        public ?TextUsage $usage,
        public bool $aborted,
        public ?string $model = null,
    ) {
    }
}
