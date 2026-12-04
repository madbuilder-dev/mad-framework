<?php

declare(strict_types=1);

namespace Mad\Database;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\ConfigurationUrlParser;
use Throwable;

use function Illuminate\Support\enum_value;

/**
 * Gerente de conexões com `mad.shared_connections` ligado: as conexões do config
 * que são o MESMO banco (servidor, porta, banco, usuário, senha, schema e opções
 * iguais) usam uma conexão só com o servidor. Cada uma continua com o seu nome.
 *
 * Só entra num grupo a conexão que está como o app a declarou em config/. Ficam
 * sempre de fora:
 *  - a apontada para o banco de uma empresa (o TenantConnectionResolver troca a
 *    configuração em tempo de execução) e as registradas depois da subida;
 *  - as de qualquer configuração diferente, mesmo que num detalhe;
 *  - as com leitura e gravação separadas, e SQLite, SQL Server, Oracle, Firebird.
 */
class MadDatabaseManager extends DatabaseManager
{
    private const DRIVERS = ['pgsql', 'mysql', 'mariadb'];

    /** @var array<string, PhysicalConnection> */
    private array $physical = [];

    /** @param array<string, mixed> $declared `database.connections` como veio de config/ */
    public function __construct($app, ConnectionFactory $factory, private readonly array $declared)
    {
        parent::__construct($app, $factory);

        $default = $this->reconnector;
        $this->reconnector = function ($connection) use ($default) {
            // Objeto antigo, de antes de um purge: volta pelo grupo da atual. Com
            // o PDO copiado, cada um contaria as transações por si. Com a
            // transação de outra aberta, segue na própria conexão: a transação é
            // só de quem a abriu.
            if (method_exists($connection, 'joinPhysical')) {
                $current = $this->connection($connection->getNameWithReadWriteType());
                if ($current !== $connection && ($physical = self::physicalOf($current)) !== null) {
                    if ($physical->transactions === 0) {
                        $connection->joinPhysical($physical);
                    } else {
                        $connection->setPdo($physical->connector);
                    }

                    return;
                }
            }
            $default($connection);
        };
    }

    public function reconnect($name = null)
    {
        $name = enum_value($name) ?: $this->getDefaultConnection();
        $connection = $this->connections[$name] ?? null;
        $physical = $connection === null ? null : self::physicalOf($connection);
        if ($physical === null) {
            return parent::reconnect($name);
        }

        // Transação de outra em curso: a conexão está viva e não é desta fechá-la.
        if (! $physical->hasForeignFrame($connection)) {
            $physical->renew();
        }
        $this->dispatchConnectionEstablishedEvent($connection);

        return $connection;
    }

    protected function dispatchConnectionEstablishedEvent(Connection $connection)
    {
        $this->share($connection);
        parent::dispatchConnectionEstablishedEvent($connection);
    }

    private function share(Connection $connection): void
    {
        $name = (string) $connection->getName();
        if (! method_exists($connection, 'joinPhysical')
            || $connection->getNameWithReadWriteType() !== $name
            || isset($this->dynamicConnectionConfigurations[$name])
            || ! $connection->getRawPdo() instanceof Closure
            || $connection->getRawReadPdo() !== null) {
            return;
        }

        $config = $this->app['config']['database.connections'][$name] ?? null;
        if (! is_array($config) || $config !== ($this->declared[$name] ?? null)
            || isset($this->extensions[$name]) || isset($this->extensions[$config['driver'] ?? ''])) {
            return;
        }

        $key = self::key($config);
        if ($key !== null) {
            $connection->joinPhysical($this->physical[$key] ??= new PhysicalConnection($key, $connection->getRawPdo()));
        }
    }

    /**
     * Impressão da configuração inteira, menos o nome. Só se iguala o que o
     * Laravel trata igual: chave ausente e vazia, número e texto.
     *
     * @param array<string, mixed> $config
     */
    private static function key(array $config): ?string
    {
        $config = (new ConfigurationUrlParser())->parseConfiguration($config);
        if (! in_array($config['driver'] ?? null, self::DRIVERS, true) || isset($config['read']) || isset($config['write'])) {
            return null;
        }
        unset($config['name']);
        $config = array_filter($config, static fn ($v): bool => $v !== null && $v !== '' && $v !== []);
        $config = array_map(static fn ($v) => is_int($v) ? (string) $v : $v, $config);
        ksort($config);

        try {
            return 'mad-shared:' . hash('sha256', serialize($config));
        } catch (Throwable) {
            return null; // opção que não dá para comparar (função anônima)
        }
    }

    private static function physicalOf(Connection $connection): ?PhysicalConnection
    {
        return method_exists($connection, 'physicalConnection') ? $connection->physicalConnection() : null;
    }
}
