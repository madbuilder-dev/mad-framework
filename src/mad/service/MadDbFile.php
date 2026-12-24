<?php

namespace Mad\Service;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Mad\Http\Controllers\MadDownloadController;

/**
 * MadDbFile — o arquivo guardado numa coluna do banco (`storage="db"`).
 *
 * É o único lugar que lê, mostra e entrega esse conteúdo:
 *
 *  - para VER e BAIXAR não existe cópia: {@see url()} monta um endereço
 *    assinado e o {@see \Mad\Http\Controllers\MadDbFileController} lê a coluna
 *    na hora do pedido;
 *  - no estado da tela fica um marcador curto ({@see marker()}); de qual
 *    registro ele é vai na parte cifrada do estado ({@see reference()});
 *  - a ação própria da tela recebe um caminho completo, que existe durante a
 *    ação, com o conteúdo daquele registro ({@see copyOf()}).
 *
 * A cópia fica no disco de trabalho (mad_tmp), numa pasta por dia, com nome
 * dado pelo servidor. O nome que o usuário deu ao arquivo é só rótulo.
 */
final class MadDbFile
{
    /** Primeira parte do marcador que fica no lugar do conteúdo no estado da tela. */
    private const MARK = 'mad-db-file';

    /** Pasta das cópias no disco de trabalho. */
    private const DIR = 'db-file';

    /** Tamanho máximo do rótulo de um arquivo, em caracteres. */
    private const NAME_MAX = 150;

    /** Tipos que abrem na tela, com a extensão da cópia. */
    private const INLINE = [
        'application/pdf' => 'pdf',
        'image/png'       => 'png',
        'image/jpeg'      => 'jpg',
        'image/gif'       => 'gif',
        'image/webp'      => 'webp',
    ];

    // ── Referência e marcador ───────────────────────────────────────────────

    /**
     * De onde o arquivo é lido: Model, chave, coluna, Coluna do nome, conexão
     * e banco. Null quando a coluna não é do registro ou ele ainda não existe.
     * Chave que não é texto UTF-8 (uuid em BINARY(16)) vai em base64 (`b`).
     * `$written`: a coluna acabou de ser gravada, e o registro na memória não a tem.
     *
     * @return array{c: string, k: string, b?: 1, f: string, n: string, cn: string, db: string}|null
     */
    public static function reference(?object $record, string $column, string $nameColumn = '', bool $written = false): ?array
    {
        if (!$record instanceof Model || !$record->exists || $column === ''
            || (!$written && !array_key_exists($column, $record->getAttributes()))) {
            return null;
        }
        $key = $record->getKey();
        if (!is_scalar($key) || (string) $key === '') {
            return null;
        }
        $connection = (string) $record->getConnectionName();
        $binary     = !mb_check_encoding((string) $key, 'UTF-8');

        return ($binary ? ['b' => 1] : []) + [
            'c'  => get_class($record),
            'k'  => $binary ? base64_encode((string) $key) : (string) $key,
            'f'  => $column,
            'n'  => $nameColumn,
            'cn' => $connection,
            'db' => self::databaseId($connection),
        ];
    }

    /** A chave do registro, como o banco a guarda. */
    public static function key(array $ref): string
    {
        $key = (string) ($ref['k'] ?? '');

        return empty($ref['b']) ? $key : (string) base64_decode($key, true);
    }

    /** O banco para o qual a conexão aponta agora (empresa com banco próprio troca o banco da mesma conexão). */
    private static function databaseId(string $connection): string
    {
        $config = DB::connection($connection !== '' ? $connection : null)->getConfig();

        return substr(self::seal([
            $config['host'] ?? '', $config['port'] ?? '', $config['database'] ?? '',
            $config['search_path'] ?? $config['schema'] ?? '',
        ]), 0, 24);
    }

    /** @param array<string, mixed> $ref */
    public static function marker(array $ref, string $type = ''): string
    {
        ksort($ref);
        $ext = self::INLINE[$type] ?? '';

        return self::MARK . '/' . substr(self::seal($ref), 0, 16) . '/arquivo' . ($ext !== '' ? '.' . $ext : '');
    }

    /**
     * O valor aponta para um arquivo do banco (marcador ou caminho de cópia de
     * trabalho) em vez de ser o conteúdo dele? Nunca é valor de coluna.
     */
    public static function isPointer(mixed $value): bool
    {
        return is_string($value) && strlen($value) < 4096 && (
            preg_match('#^' . self::MARK . '/[0-9a-f]{16}/#', $value) === 1
            || preg_match('#(^|/)' . self::DIR . '/\d{8}/[0-9a-f]{64}(\.[a-z]{3,4})?$#', $value) === 1
            || self::isOldPath($value)
        );
    }

    /** Marcador sem referência: não é arquivo e não abre nada. */
    public static function emptyMarker(): string
    {
        return self::MARK . '/' . str_repeat('0', 16) . '/arquivo';
    }

    /** Caminho de trabalho relativo no estado: não é lido, e a tela pede para ser recarregada. */
    public static function isOldPath(mixed $value): bool
    {
        return is_string($value) && preg_match('#^tmp/blob_cache/[0-9a-f]{32}/#', $value) === 1;
    }

    // ── Conteúdo ────────────────────────────────────────────────────────────

    /**
     * O registro da referência, pela consulta do Model (com as regras de
     * empresa e unidade ativas), ou null se a pessoa não o enxerga.
     *
     * @param array<string, mixed> $ref
     */
    public static function record(array $ref): ?Model
    {
        $class = (string) ($ref['c'] ?? '');
        if ($class === '' || !is_subclass_of($class, Model::class) || self::key($ref) === '') {
            return null;
        }
        $connection = (string) ($ref['cn'] ?? '');
        try {
            if (!hash_equals((string) ($ref['db'] ?? ''), self::databaseId($connection))) {
                return null;
            }
            $query = $connection !== '' ? $class::on($connection) : $class::query();

            return $query->whereKey(self::key($ref))->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** O valor da coluna como texto ('' = vazia). PostgreSQL entrega `bytea` como stream. */
    public static function text(mixed $value): string
    {
        if (is_resource($value)) {
            if ((stream_get_meta_data($value)['seekable'] ?? false)) {
                rewind($value);
            }
            $value = stream_get_contents($value);
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /** O conteúdo do arquivo a partir do valor da coluna: base64, ou o próprio valor quando não é base64. */
    public static function bytes(mixed $value): string
    {
        $text   = self::text($value);
        $binary = $text === '' ? '' : base64_decode($text, true);

        return $binary === false ? $text : $binary;
    }

    /** Tipo que abre na tela, pelo começo do CONTEÚDO; '' para todos os outros. */
    public static function inlineType(string $bytes): string
    {
        return match (true) {
            str_starts_with($bytes, '%PDF-')                                         => 'application/pdf',
            str_starts_with($bytes, "\x89PNG\r\n\x1a\n")                             => 'image/png',
            str_starts_with($bytes, "\xFF\xD8\xFF")                                  => 'image/jpeg',
            str_starts_with($bytes, 'GIF87a'), str_starts_with($bytes, 'GIF89a')     => 'image/gif',
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP'       => 'image/webp',
            default                                                                  => '',
        };
    }

    /** {@see inlineType()} lendo só o começo do valor da coluna. */
    public static function inlineTypeOf(string $columnText): string
    {
        $head = base64_decode(substr($columnText, 0, 64), true);

        return self::inlineType($head === false ? substr($columnText, 0, 48) : $head);
    }

    // ── Nome ────────────────────────────────────────────────────────────────

    /** O nome do arquivo para mostrar e para o Baixar: uma parte só, sem caractere de controle, no máximo 150 caracteres. */
    public static function label(mixed $name, string $type = ''): string
    {
        $name = is_scalar($name) ? (string) $name : '';
        if (!mb_check_encoding($name, 'UTF-8')) {
            $name = mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1');
        }
        $parts = explode('/', str_replace('\\', '/', $name));
        $name  = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', '', (string) end($parts));
        $name  = (string) preg_replace('/^[\s.]+|[\s.]+$/u', '', $name);
        if ($name === '') {
            $ext = self::INLINE[$type] ?? '';

            return 'arquivo' . ($ext !== '' ? '.' . $ext : '');
        }
        if (mb_strlen($name) > self::NAME_MAX) {
            $ext  = pathinfo($name, PATHINFO_EXTENSION);
            $ext  = $ext !== '' && mb_strlen($ext) <= 10 ? '.' . $ext : '';
            $name = mb_substr($name, 0, self::NAME_MAX - mb_strlen($ext)) . $ext;
        }

        return $name;
    }

    // ── Endereço ────────────────────────────────────────────────────────────

    /**
     * Endereço assinado para baixar (ou, com `$view`, ver na tela) o arquivo.
     * Vale para a pessoa logada que o recebeu; '' fora de uma sessão logada.
     *
     * @param array<string, mixed>            $ref
     * @param array<int|string, array>|null   $rules  "Visível para" do campo
     * @param string                          $screen classe da tela que o mostra
     * @param string                          $version ver {@see version()}
     */
    public static function url(array $ref, bool $view = false, ?array $rules = null, string $screen = '', string $version = ''): string
    {
        $user = MadDownloadController::recipient();
        if ($user === null || !function_exists('app') || !app()->bound('url')) {
            return '';
        }
        $what = ['r' => $ref];
        if ($rules) {
            $what['v'] = array_values($rules);
        }
        // A tela só entra na conferência quando a pessoa tem acesso a ela pelo
        // programa: um componente interno não tem programa próprio.
        if ($screen !== '' && \Mad\Security\PermissionGate::canAccess($screen)) {
            $what['t'] = $screen;
        }
        $params = ['f' => self::pack($what), 'u' => $user] + ($view ? ['ver' => 1] : []) + ($version !== '' ? ['c' => $version] : []);

        // Validade em degrau de 1 h, como a do mad_download_url().
        $expires = (intdiv(now()->getTimestamp(), 3600) + 7) * 3600;

        return \Mad\Routing\RoutingDriver::withRequestBase(\Illuminate\Support\Facades\URL::temporarySignedRoute(
            'mad.db-file',
            \Illuminate\Support\Carbon::createFromTimestamp($expires),
            $params,
            false
        ));
    }

    /**
     * Código do conteúdo, que vai no endereço do arquivo: conteúdo igual, código
     * igual; conteúdo novo, código novo. Quem entrega o arquivo não usa este código.
     */
    public static function version(array $ref, string $columnText): string
    {
        return substr(self::seal(['c', $ref['k'] ?? '', $ref['f'] ?? '', hash('sha256', $columnText)]), 0, 16);
    }

    /** @param array<string, mixed> $what */
    private static function pack(array $what): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($what)), '+/', '-_'), '=');
    }

    /** @return array<string, mixed>|null */
    public static function unpack(string $packed): ?array
    {
        $what = json_decode((string) base64_decode(strtr($packed, '-_', '+/'), true), true);

        return is_array($what) && is_array($what['r'] ?? null) ? $what : null;
    }

    /**
     * O valor da coluna é o caminho de um arquivo que está no disco de uploads
     * (campo que já foi `storage="disk"`), e não o conteúdo?
     */
    public static function isStoredPath(string $value): bool
    {
        return $value !== '' && strlen($value) <= 1024 && $value[0] !== '/' && !str_contains($value, '..')
            && preg_match('#^[^\0-\x1f\\\\]+\.\w{1,10}$#', $value) === 1
            && MadUploadStorage::exists($value);
    }

    // ── Cópia de trabalho ───────────────────────────────────────────────────

    /**
     * Grava uma cópia do conteúdo no disco de trabalho e devolve a CHAVE dela.
     * `$of` diz de quem é e de onde veio: outra pessoa, outro registro, outro
     * banco ou outro conteúdo é outra cópia.
     */
    public static function copyOf(string $bytes, array $of): string
    {
        $disk = MadScratchStorage::disk();
        $day  = self::DIR . '/' . date('Ymd');
        if (!$disk->exists($day)) {
            self::purge();
        }
        $who = self::person() ?: bin2hex(random_bytes(16));
        $ext = self::INLINE[self::inlineType($bytes)] ?? '';
        $key = $day . '/' . self::seal([$who, $of, hash('sha256', $bytes)]) . ($ext !== '' ? '.' . $ext : '');
        if (!$disk->exists($key) || $disk->size($key) !== strlen($bytes)) {
            MadScratchStorage::putContent($key, $bytes);
        }

        return $key;
    }

    /** De quem é a cópia: o usuário logado ou, sem login, a sessão. '' fora de uma sessão. */
    public static function person(): string
    {
        $user = MadDownloadController::recipient();
        if ($user !== null) {
            return $user;
        }
        try {
            $session = function_exists('app') && app()->bound('session') ? (string) session()->getId() : '';
        } catch (\Throwable) {
            $session = '';
        }

        return $session !== '' ? 's:' . substr(self::seal([$session]), 0, 32) : '';
    }

    /** Caminho completo de uma cópia. */
    public static function pathOf(string $key): string
    {
        return MadScratchStorage::disk()->path($key);
    }

    /** Apaga as pastas de cópias de antes de ontem para trás. Devolve quantas saíram. */
    public static function purge(): int
    {
        $limit = date('Ymd', strtotime('-1 day'));
        $gone  = 0;
        try {
            $disk = MadScratchStorage::disk();
            foreach ($disk->directories(self::DIR) as $dir) {
                if (preg_match('#/(\d{8})$#', $dir, $m) && $m[1] < $limit && $disk->deleteDirectory($dir)) {
                    $gone++;
                }
            }
        } catch (\Throwable) {
            // sem permissão agora: fica para a próxima
        }

        return $gone;
    }

    /** Código que só este app calcula. `serialize()` aceita qualquer byte (chave binária, texto fora do UTF-8). */
    private static function seal(array $of): string
    {
        return hash_hmac('sha256', serialize($of), 'mad-db-file|' . (string) config('app.key'));
    }
}
