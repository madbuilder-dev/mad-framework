<?php

namespace Mad\Log;

use Illuminate\Support\Facades\Log;

/**
 * ToolErrorLog — o registro de uma ferramenta de IA que não terminou: diz onde
 * foi e por quê, sem os valores. Do erro do banco entram o código, a regra
 * quebrada e a 1ª linha da mensagem do próprio banco; a do Laravel (que junta a
 * consulta com os valores) e o DETAIL do PostgreSQL (que traz a linha toda) não.
 * O objeto do erro nunca vai no contexto: a mensagem inteira iria com ele.
 */
final class ToolErrorLog
{
    public static function write(\Throwable $e, string $tool = '', string $table = ''): void
    {
        // a do banco é a mais de dentro: o Laravel e o aplicativo a embrulham, e repetem o texto dela
        $db = null;
        for ($inner = $e; $inner !== null; $inner = $inner->getPrevious()) {
            $db = $inner instanceof \PDOException ? $inner : $db;
        }

        Log::error('[ia] a ferramenta não terminou', array_filter([
            'ferramenta' => $tool,
            'tabela'     => $table,
            'erro'       => $e::class,
            ...($db !== null ? self::database($db) : ['mensagem' => self::plain($e)]),
            'onde'       => self::where($e),
        ]));
    }

    /** O arquivo de quem chamou: o erro de consulta nasce sempre dentro do Laravel. */
    private static function where(\Throwable $e): string
    {
        foreach ([['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()] as $f) {
            if (isset($f['file']) && ! str_contains(strtr($f['file'], '\\', '/'), '/vendor/laravel/')) {
                return basename($f['file']) . ':' . ($f['line'] ?? 0);
            }
        }

        return basename($e->getFile()) . ':' . $e->getLine();
    }

    /** Erro que não é do banco: a 1ª linha. Se ela copia um texto do banco, vale o mesmo corte. */
    private static function plain(\Throwable $e): string
    {
        $line = explode("\n", $e->getMessage(), 2)[0];

        $line = explode('(Connection:', $line, 2)[0]; // daqui em diante o Laravel põe a consulta com os valores, sem aspas

        return self::cut($line, str_contains($line, 'SQLSTATE['));
    }

    /** @return array{codigo: string, regra: string, mensagem: string} */
    private static function database(\PDOException $e): array
    {
        $state = (string) ($e->errorInfo[0] ?? $e->getCode());
        $text  = (string) ($e->errorInfo[2] ?? $e->getMessage());
        $line  = explode("\n", $text, 2)[0];

        // PostgreSQL, classes 23 e 42: entre aspas só há nome de tabela, coluna ou regra. Fora o 42601
        // (sintaxe), que cita um trecho da consulta
        $names = preg_match('/\A(23(?!000)|42(?!000|601))/', $state) === 1;
        $rule  = match (true) {
            ($e->errorInfo[1] ?? null) === 3819 => '/\ACheck constraint \'([^\']+)\' is violated/', // CHECK do MySQL
            // repetido no MySQL e no SQLite, CHECK do MariaDB, chave estrangeira dos dois
            $state === '23000' => '/for key \'([\w.]+)\'\z|constraint failed: ([\w.]+(?:, [\w.]+)*)\z|\ACONSTRAINT `([^`]+)` failed|\ACannot .* CONSTRAINT `([^`]+)` FOREIGN KEY/',
            $names && str_starts_with($state, '23') => '/["«“„](\w+)["»”“]\z/u',
            default => null,
        };

        return [
            'codigo'   => implode('/', array_filter([$state, (string) ($e->errorInfo[1] ?? '')])),
            'regra'    => $rule !== null && preg_match($rule, $names ? $line : $text, $m) === 1 ? (string) end($m) : '',
            // nos outros erros o banco põe o valor entre aspas já na 1ª linha: ela para ali
            'mensagem' => self::cut($line, ! $names),
        ];
    }

    private static function cut(string $line, bool $beforeQuotes): string
    {
        if ($beforeQuotes) { // retas e as dos outros idiomas do banco: « » “ ” ‘ ’ „
            $line = preg_split('/[\'"\x{AB}\x{BB}\x{2018}-\x{201F}]/u', $line, 2)[0] ?? '';
        }

        return mb_substr(rtrim($line), 0, 300);
    }
}
