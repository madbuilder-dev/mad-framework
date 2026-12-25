<?php

declare(strict_types=1);

namespace Mad\Database;

/**
 * Uma ferramenta de IA falhou com transação aberta e não deu para voltar ao
 * ponto anterior. Quem segura erro de ferramenta tem de deixar esta passar: se
 * a conversa seguisse, a próxima gravação cairia nessa transação e se perderia.
 */
final class UnclosedTransactionException extends \RuntimeException
{
}
