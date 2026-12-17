<?php

namespace Mad\Log;

/**
 * LaravelLog — leitura dos arquivos de log do Laravel (`storage/logs/laravel.log`
 * e os diários `laravel-*.log`), para a tela Log do Laravel e o
 * `php artisan mad:log` usarem a mesma busca.
 *
 * Só lê: nada de banco, nada de escrita. Memória constante: o arquivo é lido
 * em pedaços de até 64 KB e cada entrada guarda no máximo 256 KB (o resto vira
 * "[…]"); a busca continua valendo para a entrada inteira.
 *
 * Devolve as entradas CRUAS, sem máscara: quem mostra passa o texto por
 * `Mad\Security\SecretMasker::maskLogText()`.
 */
final class LaravelLog
{
    /** Máx. de entradas que uma busca devolve. */
    public const MAX_RESULTS = 50;

    /** Teto de bytes lidos numa busca (somando os arquivos). */
    public const MAX_BYTES = 256 * 1024 * 1024;

    /** O quanto de uma entrada fica na memória. */
    public const MAX_ENTRY_BYTES = 256 * 1024;

    /** Níveis que contam como erro em {@see latestErrors()}. */
    public const ERROR_LEVELS = ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    private const CHUNK = 64 * 1024;

    /** Janela inicial lida do fim do arquivo em {@see latestErrors()}. */
    private const TAIL_WINDOW = 1024 * 1024;

    /** `[2026-12-17 10:00:00] local.ERROR: texto` */
    private const HEADER = '~^\[(\d{4}-\d{2}-\d{2})[ T]([\d:]+)[^\]]*\]\s*([\w.-]+?)\.([A-Z]+):[ \t]?~';

    /** Texto buscado como dado: sem caractere de controle, até 100 caracteres. */
    public static function cleanSearch(string $term): string
    {
        return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $term) ?? ''), 0, 100);
    }

    /**
     * laravel.log e os laravel-*.log que existem, do mais novo para o mais
     * velho (por data de modificação). Inclui os que este usuário não lê.
     *
     * @return list<string>
     */
    public static function files(): array
    {
        $dir = storage_path('logs');
        $files = array_merge(
            is_file($dir . '/laravel.log') ? [$dir . '/laravel.log'] : [],
            glob($dir . '/laravel-*.log') ?: []
        );
        usort($files, static fn ($a, $b) => (int) @filemtime($b) <=> (int) @filemtime($a));

        return array_values($files);
    }

    /** @return list<string> */
    public static function readableFiles(): array
    {
        return array_values(array_filter(self::files(), 'is_readable'));
    }

    /**
     * Entradas de TODOS os arquivos de log que contêm `$term` (sem diferenciar
     * maiúsculas), das mais novas para as mais velhas.
     *
     * @return list<string>
     */
    public static function search(string $term, int $max = self::MAX_RESULTS, int $budget = self::MAX_BYTES): array
    {
        if ($term === '' || $max < 1) {
            return [];
        }

        $found = [];
        foreach (self::readableFiles() as $file) {
            $fh = @fopen($file, 'rb');
            if ($fh === false) {
                continue;
            }

            // Achados deste arquivo (em ordem): só os últimos interessam.
            $matches = [];
            self::scan($fh, 0, $term, static function (string $entry, bool $hit) use (&$matches, $max): void {
                if ($hit) {
                    $matches[] = $entry;
                    if (count($matches) > $max) {
                        array_shift($matches);
                    }
                }
            }, $budget);
            fclose($fh);

            foreach (array_reverse($matches) as $match) {
                $found[] = $match;
                if (count($found) >= $max) {
                    break 2;
                }
            }
            if ($budget <= 0) {
                break;
            }
        }

        return $found;
    }

    /**
     * As `$count` entradas de erro (ERROR, CRITICAL, ALERT, EMERGENCY) mais
     * novas, da mais nova para a mais velha. Lê do fim de cada arquivo para
     * trás, em janelas crescentes, e passa ao arquivo anterior se faltar.
     *
     * @return list<string>
     */
    public static function latestErrors(int $count, int $budget = self::MAX_BYTES): array
    {
        if ($count < 1) {
            return [];
        }

        $found = [];
        foreach (self::readableFiles() as $file) {
            $fh = @fopen($file, 'rb');
            if ($fh === false) {
                continue;
            }
            $size = (int) @filesize($file);
            $need = $count - count($found);
            $window = self::TAIL_WINDOW;

            do {
                $offset = max(0, $size - $window);
                $ring = [];
                self::scan($fh, $offset, null, static function (string $entry) use (&$ring, $need): void {
                    if (self::isError($entry)) {
                        $ring[] = $entry;
                        if (count($ring) > $need) {
                            array_shift($ring);
                        }
                    }
                }, $budget);
                $window *= 8;
            } while (count($ring) < $need && $offset > 0 && $budget > 0);
            fclose($fh);

            foreach (array_reverse($ring) as $entry) {
                $found[] = $entry;
            }
            if (count($found) >= $count || $budget <= 0) {
                break;
            }
        }

        return array_slice($found, 0, $count);
    }

    /**
     * Cabeçalho e resto de uma entrada crua.
     *
     * @return array{date:string,time:string,channel:string,level:string,text:string}|null
     */
    public static function header(string $entry): ?array
    {
        if (! preg_match(self::HEADER, $entry, $m)) {
            return null;
        }

        return [
            'date' => $m[1],
            'time' => $m[2],
            'channel' => $m[3],
            'level' => strtoupper($m[4]),
            'text' => (string) substr($entry, strlen($m[0])),
        ];
    }

    /**
     * Entrada crua → mensagem e contexto (o JSON que o monolog põe no fim). O
     * contexto pode ocupar várias linhas (rastro com quebras de linha de
     * verdade); sem JSON válido, tudo é mensagem.
     *
     * @return array{date:string,time:string,channel:string,level:string,message:string,context:array<mixed>|null}|null
     */
    public static function parse(string $entry): ?array
    {
        $head = self::header($entry);
        if ($head === null) {
            return null;
        }
        $text = rtrim($head['text']);
        $message = $text;
        $context = null;

        $tries = 0;
        $pos = -1;
        while ($tries < 20 && preg_match('/(?:^|[ \t])(\{(?:"|\}))/', $text, $m, PREG_OFFSET_CAPTURE, $pos + 1)) {
            $pos = $m[1][1];
            $tries++;
            $json = (string) preg_replace('/\s*\[\]\s*$/', '', substr($text, $pos));
            $decoded = json_decode(str_replace(["\r", "\n"], ['\\r', '\\n'], $json), true);
            if (is_array($decoded)) {
                $context = $decoded;
                $message = rtrim(substr($text, 0, $pos));
                break;
            }
        }

        return [
            'date' => $head['date'],
            'time' => $head['time'],
            'channel' => $head['channel'],
            'level' => $head['level'],
            'message' => $message,
            'context' => $context,
        ];
    }

    private static function isError(string $entry): bool
    {
        $head = self::header($entry);

        return $head !== null && in_array($head['level'], self::ERROR_LEVELS, true);
    }

    /**
     * Percorre o arquivo a partir de `$offset`, entrada por entrada (a entrada
     * começa na linha que abre com "[data"). Começando no meio, descarta o pedaço
     * até a primeira entrada inteira. `$onEntry(string $entry, bool $hit)`:
     * `$hit` diz se `$term` aparece na entrada inteira, mesmo depois do corte.
     *
     * @param  resource  $fh
     */
    private static function scan($fh, int $offset, ?string $term, callable $onEntry, int &$budget): void
    {
        if (fseek($fh, $offset) !== 0) {
            return;
        }

        $atLineStart = true;
        if ($offset > 0) {
            // O byte anterior diz se $offset está no começo de uma linha.
            fseek($fh, $offset - 1);
            $atLineStart = fread($fh, 1) === "\n";
        }

        $entry = null;
        $size = 0;
        $truncated = false;
        $hit = false;
        $carry = '';
        $keep = $term === null ? 0 : max(0, strlen($term) - 1);

        $emit = static function () use (&$entry, &$truncated, &$hit, $onEntry): void {
            if ($entry !== null) {
                $onEntry($truncated ? rtrim($entry) . " […]\n" : $entry, $hit);
            }
        };

        while ($budget > 0 && ($chunk = fgets($fh, self::CHUNK)) !== false) {
            $budget -= strlen($chunk);
            // Entrada nova = linha que abre com a data ("[2026-12-17 10:00:00]"). As
            // linhas "[stacktrace]" e "[previous exception]" do rastro são da mesma entrada.
            $starts = $atLineStart && $chunk !== '' && $chunk[0] === '['
                && preg_match('/^\[\d{4}-\d{2}-\d{2}[ T]/', $chunk) === 1;
            $atLineStart = str_ends_with($chunk, "\n");

            if ($starts) {
                $emit();
                $entry = '';
                $size = 0;
                $truncated = false;
                $hit = false;
                $carry = '';
            }
            if ($entry === null) {
                continue; // pedaço antes da primeira entrada inteira
            }

            if ($term !== null && ! $hit) {
                $hit = stripos($carry . $chunk, $term) !== false;
                $carry = $keep > 0 ? substr($chunk, -$keep) : '';
            }
            if ($size < self::MAX_ENTRY_BYTES) {
                $piece = substr($chunk, 0, self::MAX_ENTRY_BYTES - $size);
                $entry .= $piece;
                $size += strlen($piece);
                if (strlen($piece) < strlen($chunk)) {
                    $truncated = true;
                }
            } else {
                $truncated = true;
            }
        }
        $emit();
    }
}
