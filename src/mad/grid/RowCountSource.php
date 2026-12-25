<?php

namespace Mad\Grid;

use Illuminate\Support\Facades\Cache;

/**
 * O que o CÓDIGO da tela de dentro diz antes de ela ser aberta para contar
 * (linha expansível, fórum #659).
 *
 * Duas perguntas: a classe chama algo que não dá para segurar em execução (sair
 * do programa, rede e arquivo sem passar pelo Laravel)? E a contagem já recusou
 * esta tela antes, com o mesmo código?
 *
 * Só olha a classe, os pais e as traits dela que são do app: o que está em
 * outra classe não aparece aqui.
 *
 * @internal
 */
final class RowCountSource
{
    /** Funções que agem fora do programa sem passar pelo Laravel. */
    private const FUNCTIONS = [
        'curl_exec', 'curl_init', 'curl_multi_exec', 'fsockopen', 'pfsockopen', 'stream_socket_client', 'socket_connect',
        'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'pcntl_fork',
        'mail', 'mb_send_mail', 'file_put_contents', 'fwrite', 'fputs', 'fputcsv', 'unlink', 'rename', 'copy',
        'mkdir', 'rmdir', 'touch', 'move_uploaded_file',
        // Encerram o pedido, ou deixam algo para o fim dele.
        'dd', 'ddd', 'register_shutdown_function', 'header_register_callback', 'fastcgi_finish_request',
        // Alcançam a saída da página que está sendo desenhada.
        'ob_end_clean', 'ob_end_flush', 'ob_flush', 'flush',
    ];

    /** Classes cujo uso direto tem o mesmo efeito. */
    private const CLASSES = ['soapclient', 'pdo', 'mysqli', 'guzzlehttp\client', 'illuminate\filesystem\filesystem'];

    private const FILE = ['file', 'illuminate\support\facades\file'];

    private const CACHE_PREFIX = 'mad_row_count_refused:';

    /** @var array<string, string|null> por arquivo + data + tamanho */
    private static array $memo = [];

    /** O que a classe chama e a contagem não aceita, ou null. */
    public static function forbidden(string $class): ?string
    {
        foreach (self::parts($class) as $part) {
            $file = (string) $part->getFileName();
            $stat = @stat($file);
            $key  = $part->getName() . '|' . $file . '|' . ($stat['mtime'] ?? 0) . '|' . ($stat['size'] ?? 0);
            if (!array_key_exists($key, self::$memo)) {
                self::$memo[$key] = self::scan((string) @file_get_contents($file), (int) $part->getStartLine(), (int) $part->getEndLine());
            }
            if (self::$memo[$key] !== null) {
                return self::$memo[$key];
            }
        }

        return null;
    }

    /** A recusa guardada para esta tela, se o código dela não mudou desde então. */
    public static function refusal(string $class): ?string
    {
        $saved = Cache::get(self::CACHE_PREFIX . $class);
        if (!is_array($saved) || !is_string($saved['rule'] ?? null) || !is_array($saved['files'] ?? null)) {
            return null;
        }
        foreach ($saved['files'] as $file => $hash) {
            if (self::hash((string) $file) !== $hash) {
                Cache::forget(self::CACHE_PREFIX . $class);

                return null;
            }
        }

        return $saved['rule'];
    }

    /**
     * Guarda a recusa até o código da tela mudar: a classe e as views que ela
     * desenhou.
     *
     * @param list<string> $views arquivos de view abertos na prova
     */
    public static function refuse(string $class, string $rule, array $views): void
    {
        $files = [];
        foreach (array_merge(self::files($class), $views) as $file) {
            $files[$file] = self::hash($file);
        }
        Cache::forever(self::CACHE_PREFIX . $class, ['rule' => $rule, 'files' => $files]);
    }

    private static function hash(string $file): string
    {
        return is_file($file) ? (string) sha1_file($file) : '';
    }

    /** @return list<string> */
    private static function files(string $class): array
    {
        return array_values(array_unique(array_map(static fn (\ReflectionClass $p) => (string) $p->getFileName(), self::parts($class))));
    }

    /**
     * A classe, os pais e as traits, menos os do framework e os de pacotes.
     *
     * @return list<\ReflectionClass<object>>
     */
    private static function parts(string $class): array
    {
        $parts = [];
        for ($ref = new \ReflectionClass($class); $ref !== false; $ref = $ref->getParentClass()) {
            foreach (array_merge([$ref], self::traits($ref)) as $part) {
                $file = (string) $part->getFileName();
                if ($file !== '' && !self::isPackage($part->getName(), $file)) {
                    $parts[$part->getName()] = $part;
                }
            }
        }

        return array_values($parts);
    }

    /** @return list<\ReflectionClass<object>> */
    private static function traits(\ReflectionClass $ref): array
    {
        $out = [];
        foreach ($ref->getTraits() as $trait) {
            $out[] = $trait;
            array_push($out, ...self::traits($trait));
        }

        return $out;
    }

    /** Código do framework ou de `vendor/`: não é o que a tela escreveu. */
    public static function isPackage(string $class, string $file): bool
    {
        return str_starts_with($class, 'Mad\\') || str_contains(str_replace('\\', '/', $file), '/vendor/')
            || str_starts_with($file, dirname(__DIR__) . DIRECTORY_SEPARATOR);
    }

    /** O corpo da classe (as linhas dela no arquivo), com os `use` do arquivo para achar o nome inteiro. */
    private static function scan(string $code, int $from, int $to): ?string
    {
        try {
            $tokens = \PhpToken::tokenize($code);
        } catch (\Throwable) {
            return 'código ilegível';
        }
        $tokens = array_values(array_filter(
            $tokens,
            static fn (\PhpToken $t) => !$t->isIgnorable() && $t->line >= $from && $t->line <= $to,
        ));
        $imports = [];
        preg_match_all('/^\s*use\s+\\\\?([\w\\\\]+)(?:\s+as\s+(\w+))?\s*;/mi', $code, $uses, PREG_SET_ORDER);
        foreach ($uses as $use) {
            $full  = strtolower($use[1]);
            $short = strtolower($use[2] ?? '') ?: (string) substr(strrchr('\\' . $full, '\\'), 1);
            $imports[$short] = $full;
        }

        foreach ($tokens as $i => $token) {
            if ($token->is(T_EXIT)) {
                return 'exit';
            }
            if ($token->text === '`') {
                return 'shell_exec';
            }
            if (!$token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }
            $name   = strtolower(ltrim($token->text, '\\'));
            $before = $tokens[$i - 1] ?? null;
            $after  = $tokens[$i + 1] ?? null;

            // `new \PDO(...)`, `new Client(...)` com o `use GuzzleHttp\Client;`.
            if (in_array($imports[$name] ?? $name, self::CLASSES, true) && ($before?->is(T_NEW) || $after?->is(T_DOUBLE_COLON))) {
                return $imports[$name] ?? $name;
            }
            $method = $before?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) ?? false;
            if ($method && in_array($name, ['getpdo', 'getrawpdo'], true)) {
                return 'getPdo';
            }
            if ($before?->is(T_DOUBLE_COLON) && in_array($name, RowCountFiles::WRITES, true)) {
                $owner = strtolower(ltrim($tokens[$i - 2]->text ?? '', '\\'));
                if (in_array($imports[$owner] ?? $owner, self::FILE, true)) {
                    return 'File::' . $token->text;
                }
            }
            if ($after?->text === '(' && !$method && !($before?->is([T_FUNCTION, T_NEW]) ?? false)
                && in_array($name, self::FUNCTIONS, true)) {
                return $name;
            }
        }

        return null;
    }
}
