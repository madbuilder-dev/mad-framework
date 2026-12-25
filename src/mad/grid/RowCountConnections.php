<?php

namespace Mad\Grid;

use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;

/**
 * As conexões do app durante a contagem da linha expansível (fórum #659). A tela
 * de dentro pode trocar o banco por baixo de uma conexão já aberta (a troca de
 * empresa faz isso), e a listagem seguiria lendo e gravando no banco errado.
 *
 * Depois de cada linha volta tudo: a lista de conexões e, em cada uma, a ligação
 * com o banco, o nome dele, o prefixo e o nível da transação. Se a tela trocou
 * alguma, a página sai sem números e as que ela abriu saem da lista.
 *
 * Não alcança: comando dado direto no PDO, por fora da conexão do Laravel.
 *
 * @internal
 */
final class RowCountConnections
{
    /** Diz qual banco a conexão usa: trocou, sem número. */
    private const TARGET = [
        'pdo', 'readPdo', 'readPdoConfig', 'database', 'readWriteType', 'tablePrefix', 'config', 'reconnector', 'queryGrammar',
    ];

    /** Só volta. */
    private const REST = [
        'schemaGrammar', 'postProcessor', 'events', 'fetchMode', 'transactions', 'transactionsManager', 'recordsModified',
        'readOnWriteConnection', 'pretending', 'loggingQueries', 'beforeStartingTransaction', 'beforeExecutingCallbacks',
    ];

    /** Guarda as conexões e devolve quem as põe de volta. */
    public static function keep(RowCountGuard $guard): \Closure
    {
        $manager = DB::getFacadeRoot();
        $config  = Container::getInstance()->make('config');
        $base    = $config->get('database');
        $list    = self::read($manager, DatabaseManager::class);
        $kept    = array_map(self::hold(...), array_values($list['connections']));
        $changed = false;
        // A que a tela abriu pela configuração de sempre pode ficar, como estava ao abrir.
        $guard->established = static function (Connection $conn) use (&$kept, &$changed, $config, $base): void {
            $changed = $changed || $config->get('database') !== $base;
            if (!in_array($conn, array_column($kept, 'conn'), true)) {
                $kept[] = self::hold($conn);
            }
        };

        return static function () use ($guard, $manager, $list, &$kept, &$changed): void {
            $guard->established = null;
            $now = self::read($manager, DatabaseManager::class);
            // O que a tela abriu e não fechou. Ligação perdida não tem o que
            // desfazer; a que fica é conferida no fim.
            foreach ([...array_values($now['connections']), ...array_column($kept, 'conn')] as $conn) {
                try {
                    $conn->rollBack(0);
                } catch (\Throwable) {
                }
            }

            $steps   = [];
            $changed = $changed || array_diff_key($now, ['connections' => 1]) !== array_diff_key($list, ['connections' => 1]);
            foreach ($kept as ['conn' => $conn, 'props' => $props, 'links' => $links]) {
                $after = self::read($conn, Connection::class);
                foreach ($links as $name => [$given, $opened]) {
                    // A ligação que só abriu agora é a mesma, e fica aberta.
                    $props[$name] = $opened() ?? $props[$name];
                    if ($after[$name] === $given) {
                        $after[$name] = $props[$name];
                    }
                }
                foreach (self::TARGET as $name) {
                    $changed = $changed || ($after[$name] ?? null) !== ($props[$name] ?? null);
                }
                $steps[] = static fn () => self::write($conn, Connection::class, $props);
                foreach ($links as $name => [, , $inside]) {
                    $steps[] = static function () use ($props, $name, $inside): void {
                        if (!$inside && self::inTransaction($props[$name])) {
                            $props[$name]->rollBack();
                        }
                    };
                }
            }

            $known = array_column($kept, 'conn');
            foreach ($now['connections'] as $name => $conn) {
                $changed = $changed || ($list['connections'][$name] ?? $conn) !== $conn || !in_array($conn, $known, true);
            }
            $changed = $changed || array_diff_key($list['connections'], $now['connections']) !== [];
            if (!$changed) {
                $list['connections'] = $now['connections'];
            }
            $steps[] = static fn () => self::write($manager, DatabaseManager::class, $list);

            RowCountNotRestored::unless($steps);
            if ($changed) {
                $guard->refused ??= new RowCountRefused('a tela trocou a conexão com o banco');
            }
        };
    }

    /**
     * A conexão como está agora.
     *
     * @return array{conn: Connection, props: array<string, mixed>, links: array<string, array{0: mixed, 1: \Closure(): ?\PDO, 2: bool}>}
     */
    private static function hold(Connection $conn): array
    {
        $props = array_intersect_key(self::read($conn, Connection::class), array_flip([...self::TARGET, ...self::REST]));
        $links = [];
        foreach (['pdo', 'readPdo'] as $name) {
            $links[$name] = [...self::lazy($props[$name]), self::inTransaction($props[$name])];
        }
        self::write($conn, Connection::class, array_map(static fn (array $link): mixed => $link[0], $links));

        return ['conn' => $conn, 'props' => $props, 'links' => $links];
    }

    /**
     * A ligação que ainda não abriu: a tela pode abri-la, e dá para saber que foi
     * esta e não outra.
     *
     * @return array{0: mixed, 1: \Closure(): ?\PDO} o que a conexão recebe e quem diz a ligação aberta
     */
    private static function lazy(mixed $pdo): array
    {
        if (!$pdo instanceof \Closure) {
            return [$pdo, static fn (): ?\PDO => null];
        }
        $open = null;

        return [
            static function () use ($pdo, &$open): mixed {
                return $open ??= $pdo();
            },
            static function () use (&$open): ?\PDO {
                return $open;
            },
        ];
    }

    private static function inTransaction(mixed $pdo): bool
    {
        return $pdo instanceof \PDO && $pdo->inTransaction();
    }

    /** @return array<string, mixed> */
    private static function read(object $from, string $scope): array
    {
        return \Closure::bind(fn (): array => get_object_vars($this), $from, $scope)();
    }

    /** @param array<string, mixed> $props */
    private static function write(object $to, string $scope, array $props): void
    {
        \Closure::bind(function () use ($props): void {
            foreach ($props as $name => $value) {
                $this->{$name} = $value;
            }
        }, $to, $scope)();
    }
}
