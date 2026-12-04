<?php

namespace Mad\Support;

use WeakReference;

/**
 * Memória do pedido do {@see MadCache}. Vive numa instância `scoped` do
 * contêiner: o Laravel a descarta a cada job e a cada pedido do Octane.
 *
 * @internal Use o MadCache.
 */
final class MadCacheMemory
{
    /** @var array<string, array{v: mixed, stamps: list<string>, on: list<string>}> */
    public array $values = [];

    /** @var array<string, mixed> o que a leitura única do cache trouxe */
    public array $raw = [];

    /** Quando a leitura única aconteceu (null = ainda não). */
    public ?float $readAt = null;

    /** O cache não respondeu neste pedido. */
    public bool $down = false;

    /** @var WeakReference<object>|null */
    private ?WeakReference $request = null;

    /**
     * Pedido HTTP novo no mesmo contêiner (vários `$this->get()` num teste,
     * pedido disparado por dentro do app): começa do zero.
     */
    public function follow(?object $request): void
    {
        $current = $this->request?->get();
        if ($request === null || $current === $request) {
            return;
        }
        if ($this->request !== null) {
            $this->reset();
        }
        $this->request = WeakReference::create($request);
    }

    public function reset(): void
    {
        $this->values = [];
        $this->forgetCache();
    }

    /** Esquece o que veio do cache (o que foi calculado só neste pedido fica). */
    public function forgetCache(): void
    {
        $this->raw    = [];
        $this->readAt = null;
        $this->down   = false;
        foreach (array_keys($this->values) as $key) {
            if (! str_starts_with((string) $key, 'once:')) {
                unset($this->values[$key]);
            }
        }
    }
}
