<?php

namespace Mad\Support;

use Closure;

/**
 * O que os providers registraram no {@see MadCache}: tabelas vigiadas e
 * leituras anunciadas. Não guarda dado de ninguém.
 *
 * @internal Use o MadCache.
 */
final class MadCachePlan
{
    /** @var array<string, array<string, Closure|false>> tabela => carimbo => gravação que não interessa (false = toda interessa) */
    public array $watch = [];

    /** @var list<Closure> */
    public array $reads = [];

    /** @var array<string, array<string, true>> conexão em transação => carimbos da gravação dela (rollback descarta) */
    public array $pending = [];

    /** @var array<string, array<string, true>> conexão DO CACHE em transação => carimbos já valendo, à espera dela acabar */
    public array $deferred = [];
}
