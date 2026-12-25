<?php

namespace Mad\Ai;

use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Responses\Data\TextUsage;

/**
 * AiTurnUsage — consumo dos passos já concluídos de um turno do chat.
 *
 * O laravel/ai só entrega o consumo no fim da resposta inteira. Quando ela para
 * antes, o que os passos prontos gastaram vem do evento StepCompleted, somado
 * aqui. O ouvinte é um só, registrado no MadServiceProvider; soma apenas os
 * turnos abertos com start(), pelo id da chamada, então agente chamado por outro
 * não entra na conta e nada sobra entre pedidos do mesmo processo.
 */
final class AiTurnUsage
{
    /** @var array<string, TextUsage|null> */
    private static array $turns = [];

    /** Abre a soma do turno, zerada. */
    public static function start(string $invocationId): void
    {
        self::$turns[$invocationId] = null;
    }

    public static function add(StepCompleted $event): void
    {
        if (array_key_exists($event->invocationId, self::$turns)) {
            self::$turns[$event->invocationId] = (self::$turns[$event->invocationId] ?? new TextUsage())->add($event->response->usage);
        }
    }

    /** Lê e fecha a soma. null = nenhum passo terminou. */
    public static function take(string $invocationId): ?TextUsage
    {
        $usage = self::$turns[$invocationId] ?? null;
        unset(self::$turns[$invocationId]);

        return $usage;
    }
}
