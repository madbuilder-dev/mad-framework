<?php

namespace Mad\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\QueryExecuted;
use Mad\Http\Middleware\MeterQueries;

/**
 * Régua de consultas do pedido: quantas foram ao banco, quanto demoraram,
 * quantas se repetiram iguais e quantas conexões foram abertas.
 *
 * Só com `APP_DEBUG=true`; a resposta leva o resultado em dois cabeçalhos
 * ({@see MeterQueries}). Com o debug desligado nada é registrado — nem ouvinte
 * nem middleware.
 *
 * Conta desde a subida do app até a resposta. Fica de fora o que roda depois
 * de responder (`terminate`), como o log de requisições.
 */
final class QueryMeter
{
    public int $total = 0;

    public float $ms = 0.0;

    /** Consultas com o mesmo SQL e os mesmos valores de outra deste pedido. */
    public int $repeated = 0;

    /** @var list<string> conexões abertas, na ordem */
    public array $connections = [];

    /** @var array<string, true> */
    private array $seen = [];

    /** Liga a régua neste app. Chamado pelo framework quando `app.debug` está ligado. */
    public static function install(Application $app): self
    {
        $meter = new self();
        $app->instance(self::class, $meter);
        $app['events']->listen(QueryExecuted::class, static fn (QueryExecuted $q) => $meter->count($q));
        $app['events']->listen(ConnectionEstablished::class, static function (ConnectionEstablished $c) use ($meter): void {
            $meter->connections[] = (string) $c->connectionName;
        });
        // Por fora de todos: a gravação da sessão e o que os outros middlewares
        // consultam na volta também contam.
        $app->booted(static function () use ($app): void {
            $kernel = $app->make(Kernel::class);
            if (method_exists($kernel, 'prependMiddleware')) {
                $kernel->prependMiddleware(MeterQueries::class);
            }
        });

        return $meter;
    }

    public function count(QueryExecuted $query): void
    {
        $this->total++;
        $this->ms += (float) $query->time;

        $hash = md5($query->connectionName . '|' . $query->sql . '|' . json_encode($query->bindings, JSON_PARTIAL_OUTPUT_ON_ERROR));
        if (isset($this->seen[$hash])) {
            $this->repeated++;
        }
        $this->seen[$hash] = true;
    }

    /** Próximo pedido do mesmo processo (Octane) começa do zero. */
    public function reset(): void
    {
        $this->total       = 0;
        $this->ms          = 0.0;
        $this->repeated    = 0;
        $this->connections = [];
        $this->seen        = [];
    }

    /** `Server-Timing`: aparece na aba Timing do pedido, nas ferramentas do navegador. */
    public function serverTiming(): string
    {
        return sprintf('mad-db;dur=%.1f;desc="%d consultas, %d repetidas"', $this->ms, $this->total, $this->repeated);
    }

    /** `X-Mad-Db`: o mesmo, para script e teste. */
    public function summary(): string
    {
        return sprintf(
            'total=%d; ms=%.1f; repeated=%d; connections=%d (%s)',
            $this->total,
            $this->ms,
            $this->repeated,
            count($this->connections),
            preg_replace('/[^\w,.-]/', '', implode(',', $this->connections))
        );
    }
}
