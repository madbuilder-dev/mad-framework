<?php

namespace Mad\Grid;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;

/**
 * O cache que a tela de dentro enxerga enquanto a linha expansível conta: lê o
 * cache do app e guarda o que ela gravar só na memória, até a contagem acabar.
 *
 * @internal
 */
final class RowCountCache extends CacheManager
{
    public function __construct($app, private readonly CacheManager $real)
    {
        parent::__construct($app);
    }

    public function resolve($name)
    {
        return new Repository(new class($this->real->store($name)->getStore()) extends ArrayStore {
            /** @var array<string, true> chaves já lidas ou mexidas aqui: o cache do app não responde mais por elas */
            private array $known = [];

            private bool $flushed = false;

            public function __construct(private readonly Store $app)
            {
                parent::__construct();
            }

            public function get($key)
            {
                if (!isset($this->known[$key]) && !$this->flushed) {
                    $value = RowCountGuard::readingCache(fn () => $this->app->get($key));
                    $this->known[$key] = true;
                    if ($value !== null) {
                        parent::forever($key, $value);
                    }
                }

                return parent::get($key);
            }

            public function put($key, $value, $seconds)
            {
                $this->known[$key] = true;

                return parent::put($key, $value, $seconds);
            }

            public function increment($key, $value = 1)
            {
                $this->get($key);

                return parent::increment($key, $value);
            }

            public function touch($key, $seconds)
            {
                $value = $this->get($key);

                return $value !== null && $this->put($key, $value, $seconds);
            }

            public function forget($key)
            {
                $this->known[$key] = true;

                return parent::forget($key);
            }

            public function flush()
            {
                $this->flushed = true;

                return parent::flush();
            }

            public function getPrefix()
            {
                return $this->app->getPrefix();
            }
        });
    }
}
