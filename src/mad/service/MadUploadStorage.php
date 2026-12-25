<?php

namespace Mad\Service;

use Illuminate\Cache\MemcachedStore;
use Illuminate\Cache\RedisStore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Mad\Security\StoredSecret;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MadUploadStorage — ponto único de escrita/leitura dos uploads persistidos
 * (campos de arquivo do MadForm storage="disk", documentos do GED, anexos de
 * chat, modelos de importação), SEMPRE via API de Filesystem do Laravel
 * (facade Storage / Flysystem).
 *
 * O disco vem de config('mad.uploads.disk') (env MAD_UPLOAD_DISK). Vazio ⇒
 * default LOCAL_DISK ('mad_uploads', declarado em config/filesystems.php com
 * root em storage/app/mad — tudo dentro de storage/, convenção Laravel).
 * Qualquer outro disco (s3, MinIO, ...) ⇒ mesmo código, chaves relativas
 * idênticas no banco ("uploads/x.pdf", "files/ged/1/v1_doc.pdf").
 *
 * Serve SEMPRE streamando pelo app (FilesystemAdapter::response) — bucket
 * privado, rotas autenticadas/assinadas; nunca URL direta de storage.
 *
 * ATENÇÃO ('throw' => false): os discos engolem erros do driver retornando
 * false. put()/putContent() LANÇAM RuntimeException nesse caso — senão o path
 * seria gravado no banco sem objeto atrás (falha silenciosa).
 */
final class MadUploadStorage
{
    /**
     * Disco local default — declarado em config/filesystems.php com root em
     * storage/app/mad (tudo dentro de storage/, convenção Laravel).
     */
    public const LOCAL_DISK = 'mad_uploads';

    /** Nome de disco validado (memoizado). */
    private static ?string $diskName = null;

    private static bool $resolved = false;

    /**
     * Nome do disco configurado (env MAD_UPLOAD_DISK), validado — ou
     * LOCAL_DISK quando não configurado / sem container bootado.
     */
    public static function diskName(): string
    {
        if (self::$resolved) {
            return self::$diskName ?? self::LOCAL_DISK;
        }

        $name = null;
        try {
            if (function_exists('app') && app()->bound('config')) {
                $name = config('mad.uploads.disk') ?: null;
            }
        } catch (\Throwable) {
            $name = null; // sem container — disco local default
        }

        if (function_exists('app') && app()->bound('config')) {
            $name = self::projectDisk($name);
        }

        if ($name !== null && $name !== self::LOCAL_DISK) {
            self::validateDisk((string) $name);
        }

        self::$diskName = $name !== null ? (string) $name : self::LOCAL_DISK;
        self::$resolved = true;

        return self::$diskName;
    }

    /** Project-managed S3 is separate from AWS credentials used by mail/queues. */
    private static function projectDisk(?string $name): ?string
    {
        $s3 = (array) config('mad.uploads.s3', []);
        $file = config('mad.uploads.settings_file');
        // Teste Online owns its .env; structural sync overlays a private JSON file.
        // Read outside config cache so changes take effect on the next request.
        if (is_string($file) && is_file($file)) {
            $vars = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $name = $vars['MAD_UPLOAD_DISK'] ?? null;
            if (!in_array($name, [self::LOCAL_DISK, 'mad_s3'], true)) {
                throw new \RuntimeException('Configuração de armazenamento inválida.');
            }
            self::sealSettingsFile($file, $vars);
            $s3 = [
                'driver' => 's3',
                'key' => StoredSecret::open($vars['MAD_UPLOAD_S3_KEY'] ?? null, 'Propriedades do projeto › Armazenamento › Access key') ?: null,
                'secret' => StoredSecret::open($vars['MAD_UPLOAD_S3_SECRET'] ?? null, 'Propriedades do projeto › Armazenamento › Secret key') ?: null,
                'region' => $vars['MAD_UPLOAD_S3_REGION'] ?? null,
                'bucket' => $vars['MAD_UPLOAD_S3_BUCKET'] ?? null,
                'endpoint' => ($vars['MAD_UPLOAD_S3_ENDPOINT'] ?? '') ?: null,
                'use_path_style_endpoint' => ($vars['MAD_UPLOAD_S3_PATH_STYLE'] ?? 'false') === 'true',
                'visibility' => 'private', 'throw' => true, 'report' => false,
            ];
        }
        if ($name === 'mad_s3') {
            if (empty($s3['bucket']) || empty($s3['region']) || empty($s3['key']) || empty($s3['secret'])) {
                throw new \RuntimeException('Configure bucket, região e credenciais nas propriedades do projeto.');
            }
            config(['filesystems.disks.mad_s3' => $s3]);
            Storage::forgetDisk('mad_s3');
            self::validateDisk('mad_s3');
            // Bucket policies govern access; do not send legacy object ACLs.
            Storage::disk('mad_s3')->getClient()->getHandlerList()->appendInit(\Aws\Middleware::mapCommand(function ($command) {
                unset($command['ACL']);
                return $command;
            }), 'mad-upload-no-acl');
        }

        return $name;
    }

    /** Credenciais do S3 no arquivo da plataforma: guardadas cifradas (StoredSecret). */
    private const SETTINGS_SECRETS = ['MAD_UPLOAD_S3_KEY', 'MAD_UPLOAD_S3_SECRET'];

    /**
     * Cifra, no próprio arquivo, a credencial que chegou em texto puro: uma
     * cópia do `storage/` que saia sem o `.env` não leva a chave do bucket. O
     * valor continua sendo lido por `StoredSecret::open()`, que aceita os dois.
     * Sem permissão de escrita, segue como está.
     *
     * @param array<string,mixed> $vars
     */
    private static function sealSettingsFile(string $file, array $vars): void
    {
        try {
            $plain = false;
            foreach (self::SETTINGS_SECRETS as $key) {
                if (isset($vars[$key]) && StoredSecret::needsSealing((string) $vars[$key])) {
                    $vars[$key] = StoredSecret::seal((string) $vars[$key]);
                    $plain = true;
                }
            }
            if (! $plain || ! is_writable(dirname($file))) {
                return;
            }
            $tmp = $file . '.tmp' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, json_encode($vars, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
                return;
            }
            $mode = @fileperms($file);
            @chmod($tmp, $mode !== false ? ($mode & 0777) : 0600);
            if (! @rename($tmp, $file)) {
                @unlink($tmp);
            }
        } catch (\Throwable) {
            // Nunca derruba quem só queria o disco de uploads.
        }
    }

    /** Há um disco CUSTOM configurado (MAD_UPLOAD_DISK ≠ local default)? */
    public static function usesCustomDisk(): bool
    {
        return self::diskName() !== self::LOCAL_DISK;
    }

    /** Limpa a memoização (testes trocam config('mad.uploads.disk') em runtime). */
    public static function flush(): void
    {
        self::$diskName = null;
        self::$resolved = false;
    }

    /**
     * Persiste um arquivo (tmp de upload ou arquivo comum) no destino relativo
     * do disco de uploads, via writeStream (memória constante).
     *
     * Lança RuntimeException em falha de escrita (discos têm 'throw' => false —
     * erro de credencial S3 viria como false e gravaria path sem objeto). O tmp
     * só é consumido (@unlink) quando é upload HTTP real — paridade com
     * move_uploaded_file; fixtures de teste sobrevivem.
     */
    public static function put(string $tmpPath, string $relPath): bool
    {
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return false;
        }

        $stream = @fopen($tmpPath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException("Não foi possível ler o arquivo de upload: {$tmpPath}");
        }

        $fromRealUpload = is_uploaded_file($tmpPath);

        try {
            $ok = self::disk()->writeStream($relPath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($ok === false) {
            throw new \RuntimeException(
                "Falha ao gravar '{$relPath}' no disco de uploads '" . self::diskName() . "' — verifique credenciais/bucket."
            );
        }

        if ($fromRealUpload) {
            @unlink($tmpPath); // consome o tmp, como move_uploaded_file faria
        }

        return true;
    }

    /** Segundos que a trava de {@see putNew()} dura: mais que o envio de um arquivo grande. */
    private const LOCK_SECONDS = 900;

    /** Segundos de espera pela trava. */
    private const LOCK_WAIT = 3;

    /**
     * {@see put()} que só grava num caminho livre. False = o caminho já tem
     * arquivo, ou não deu para saber: quem chama usa outro nome. Lança em falha
     * de gravação.
     *
     * Dois envios ao mesmo tempo para o mesmo caminho: só um grava. No disco
     * local quem decide é a criação do arquivo, que falha se ele existe; nos
     * outros, uma trava curta em volta da pergunta e da gravação ({@see lockFor()}).
     */
    public static function putNew(string $tmpPath, string $relPath): bool
    {
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return false;
        }

        return self::disk()->getAdapter() instanceof LocalFilesystemAdapter
            ? self::putNewLocal($tmpPath, $relPath)
            : self::putNewLocked($tmpPath, $relPath);
    }

    private static function putNewLocal(string $tmpPath, string $relPath): bool
    {
        $disk = self::disk();
        try {
            if ($disk->exists($relPath)) {   // recusa também o caminho que sai do disco
                return false;
            }
            $file = $disk->path($relPath);
            if (!is_dir(dirname($file))) {
                $disk->makeDirectory(dirname($relPath));
            }
            $mine = @fopen($file, 'xb');     // só cria: com o arquivo lá, falha
        } catch (\Throwable) {
            return false;
        }
        if ($mine === false) {
            return false;
        }
        fclose($mine);

        try {
            return self::put($tmpPath, $relPath);
        } catch (\Throwable $e) {
            self::delete($relPath);          // o vazio que esta chamada criou
            throw $e;
        }
    }

    private static function putNewLocked(string $tmpPath, string $relPath): bool
    {
        try {
            $lock = self::lockFor($relPath);
            $lock->block(self::LOCK_WAIT);
        } catch (\Throwable) {
            return false;                    // ocupada, ou não deu para travar
        }

        try {
            try {
                if (self::disk()->exists($relPath)) {
                    return false;
                }
            } catch (\Throwable) {
                return false;
            }

            return self::put($tmpPath, $relPath);
        } finally {
            try {
                $lock->release();
            } catch (\Throwable) {
                // vence sozinha
            }
        }
    }

    /**
     * A trava de um caminho. No cache do app só quando ele é Redis ou Memcached.
     * Nos outros é um arquivo: com o cache no banco a trava entraria na
     * transação do Salvar, que esperaria por outro Salvar aberto e cairia com o
     * erro dela. A de arquivo vale entre os processos do mesmo servidor.
     */
    private static function lockFor(string $relPath): Lock
    {
        $store = Cache::getStore();
        if (!$store instanceof RedisStore && !$store instanceof MemcachedStore) {
            $store = Cache::build(['driver' => 'file', 'path' => storage_path('framework/cache/data')])->getStore();
        }

        return $store->lock('mad:upload:' . hash('sha256', self::diskName() . '|' . $relPath), self::LOCK_SECONDS);
    }

    /**
     * O nome com um trecho sorteado antes da extensão, para quando o caminho do
     * nome original já tem arquivo. Cabe no limite de 255 bytes do sistema de arquivos.
     */
    public static function otherName(string $fileName): string
    {
        $ext  = (string) pathinfo($fileName, PATHINFO_EXTENSION);
        $tail = '-' . bin2hex(random_bytes(6)) . ($ext !== '' ? '.' . $ext : '');

        return mb_strcut((string) pathinfo($fileName, PATHINFO_FILENAME), 0, max(0, 255 - strlen($tail)), 'UTF-8') . $tail;
    }

    /** Grava conteúdo gerado em memória (ex.: CSV modelo). Lança em falha. */
    public static function putContent(string $relPath, string $contents): void
    {
        if (self::disk()->put($relPath, $contents) === false) {
            throw new \RuntimeException(
                "Falha ao gravar '{$relPath}' no disco de uploads '" . self::diskName() . "' — verifique credenciais/bucket."
            );
        }
    }

    /** Objeto existe no disco de uploads? */
    public static function exists(string $relPath): bool
    {
        return self::disk()->exists($relPath);
    }

    /**
     * Data de modificação e tamanho do arquivo (`[timestamp, bytes]`), ou
     * `[null, null]` quando o disco não informa — validadores baratos do cache
     * do navegador no download (sem ler o conteúdo; no S3 é um HEAD).
     *
     * @return array{0: ?int, 1: ?int}
     */
    public static function stat(string $relPath): array
    {
        try {
            $disk = self::disk();

            return [(int) $disk->lastModified($relPath), (int) $disk->size($relPath)];
        } catch (\Throwable) {
            return [null, null];
        }
    }

    /**
     * Os primeiros bytes do arquivo ('' se não existe ou não deu para ler) —
     * para conferir o tipo pelo conteúdo sem baixar o arquivo inteiro.
     */
    public static function head(string $relPath, int $bytes = 32): string
    {
        try {
            $stream = self::disk()->readStream($relPath);
        } catch (\Throwable) {
            return '';
        }
        if (!is_resource($stream)) {
            return '';
        }
        try {
            $head = '';
            while (strlen($head) < $bytes && !feof($stream)) {
                $chunk = fread($stream, $bytes - strlen($head));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $head .= $chunk;
            }

            return $head;
        } finally {
            fclose($stream);
        }
    }

    /** Pasta própria de um arquivo público: `_public/<pasta>/<hmac>` (ver MadPublicUpload). */
    private const PUBLIC_FOLDER = '#^' . MadPublicUpload::PREFIX . '/(?:[^/]+/)+[0-9a-f]{24}$#';

    /**
     * Remove o arquivo do disco de uploads (idempotente). False = o
     * disco não apagou, e o arquivo continua lá.
     *
     * Arquivo público (`_public/<pasta>/<hmac>/<nome>`, #244): a pasta do
     * `<hmac>` existe só para ele e sobrava vazia depois da exclusão (fórum
     * #269). Sai junto, se ficou vazia. Nunca sobe além dela: `_public/<pasta>`
     * e o resto ficam como estão.
     */
    public static function delete(string $relPath): bool
    {
        if ($relPath === '') {
            return true;
        }

        $gone = self::disk()->delete($relPath);

        if (MadPublicUpload::isPublicPath($relPath)) {
            self::removeIfEmpty(dirname($relPath));
        }

        return $gone;
    }

    /**
     * Pastas de arquivo público JÁ vazias no disco de uploads (sobras de
     * exclusões de antes do #269): `_public/<pasta>/<hmac>` sem arquivo e sem
     * subpasta. Só olha — não remove.
     *
     * @return list<string>
     */
    public static function emptyPublicFolders(): array
    {
        $disk  = self::disk();
        $empty = [];
        foreach ($disk->allDirectories(MadPublicUpload::PREFIX) as $dir) {
            if (preg_match(self::PUBLIC_FOLDER, $dir) === 1 && self::isEmptyFolder($dir)) {
                $empty[] = $dir;
            }
        }
        sort($empty);

        return $empty;
    }

    /**
     * Remove as pastas de {@see emptyPublicFolders()}. Pasta que ganhou arquivo
     * no meio do caminho fica. Devolve as que saíram.
     *
     * @return list<string>
     */
    public static function pruneEmptyPublicFolders(): array
    {
        $removed = [];
        foreach (self::emptyPublicFolders() as $dir) {
            if (self::removeIfEmpty($dir)) {
                $removed[] = $dir;
            }
        }

        return $removed;
    }

    private static function isEmptyFolder(string $dir): bool
    {
        $disk = self::disk();

        return $disk->files($dir) === [] && $disk->directories($dir) === [];
    }

    /**
     * Remove a pasta se, e só se, estiver vazia. No disco local usa `rmdir`,
     * que recusa pasta com conteúdo (sem janela entre conferir e remover: um
     * arquivo que chegou agora não é apagado). Em S3 e afins a "pasta" é só um
     * prefixo, e o que sobra é, no máximo, o marcador dela.
     *
     * Nunca lança: o arquivo já saiu, e uma pasta que fica não é erro.
     */
    private static function removeIfEmpty(string $dir): bool
    {
        if ($dir === '' || $dir === '.' || $dir === '/') {
            return false;
        }

        try {
            $disk = self::disk();
            if ($disk->getAdapter() instanceof \League\Flysystem\Local\LocalFilesystemAdapter) {
                $abs = $disk->path($dir);

                return is_dir($abs) && @rmdir($abs);
            }
            if (! self::isEmptyFolder($dir)) {
                return false;
            }
            $disk->deleteDirectory($dir);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Troca o arquivo de `$toPath` pelo de `$fromPath` (que deixa de existir).
     * É o segundo tempo de uma gravação em dois tempos: o conteúdo novo espera
     * num caminho provisório e só ocupa o lugar do antigo quando quem gravou
     * confirma (ver MadForm::_storeFile). Lança em falha.
     */
    public static function replace(string $fromPath, string $toPath): void
    {
        if ($fromPath === '' || $toPath === '' || $fromPath === $toPath) {
            return;
        }

        $disk = self::disk();
        $stream = $disk->readStream($fromPath);
        if (!is_resource($stream)) {
            throw new \RuntimeException("Não foi possível ler '{$fromPath}' no disco de uploads '" . self::diskName() . "'.");
        }

        try {
            $ok = $disk->writeStream($toPath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if ($ok === false) {
            throw new \RuntimeException(
                "Falha ao gravar '{$toPath}' no disco de uploads '" . self::diskName() . "' — verifique credenciais/bucket."
            );
        }

        $disk->delete($fromPath);
    }

    /** Remove um diretório/prefixo inteiro (prune/trash do GED). */
    public static function deleteDirectory(string $relDir): void
    {
        if ($relDir === '') {
            return;
        }

        self::disk()->deleteDirectory($relDir);
    }

    /**
     * StreamedResponse do objeto no disco de uploads (readStream/fpassthru —
     * memória constante; nunca get()).
     *
     * Passe SEMPRE Content-Type explícito nos $headers (derivado da extensão
     * pelo caller — nunca confiar em metadata remota) e Content-Length quando
     * conhecido (evita um HEAD extra no S3).
     *
     * Anexo do chat aberto na página (`inline`): imagem, áudio, vídeo e PDF
     * saem como sempre; os demais (SVG, HTML, XML, texto) saem com
     * `Content-Security-Policy: sandbox`: o navegador mostra o conteúdo, sem
     * ligação com o aplicativo. O SVG dentro de `<img>` não muda. Vale o
     * cabeçalho do chamador, se ele mandar um. Nas outras pastas nada muda.
     */
    public static function response(
        string $relPath,
        ?string $name = null,
        array $headers = [],
        string $disposition = 'inline'
    ): StreamedResponse {
        $response = self::disk()->response($relPath, $name, $headers, $disposition);

        if (str_starts_with($relPath, self::CHAT_DIR)
            && $disposition !== 'attachment'
            && ! $response->headers->has('Content-Security-Policy')
            && ! self::isPlainMedia((string) $response->headers->get('Content-Type'))) {
            $response->headers->set('Content-Security-Policy', 'sandbox');
        }

        return $response;
    }

    /** Pasta dos anexos do chat. */
    private const CHAT_DIR = 'files/chat/';

    /** Imagem comum (não SVG), áudio, vídeo ou PDF? O leitor de PDF não abre em `sandbox`. */
    private static function isPlainMedia(string $contentType): bool
    {
        $type = strtolower(trim(explode(';', $contentType, 2)[0]));

        return $type === 'application/pdf'
            || preg_match('#^(image|audio|video)/(?!.*xml)[a-z0-9.+-]+$#', $type) === 1;
    }

    private static function disk(): FilesystemAdapter
    {
        return Storage::disk(self::diskName());
    }

    /** Falha cedo e com mensagem clara em misconfiguração — na 1ª chamada. */
    private static function validateDisk(string $name): void
    {
        $disks = (array) config('filesystems.disks', []);
        if (array_key_exists($name, $disks)) {
            $driver = (string) ($disks[$name]['driver'] ?? '');
            if ($driver === 's3' && !class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class)) {
                throw new \RuntimeException(
                    "O disco de uploads '{$name}' usa driver s3, mas o adapter não está instalado. "
                    . 'Rode: composer require league/flysystem-aws-s3-v3'
                );
            }

            return;
        }

        // Sem entrada em filesystems.disks — ainda pode ser um disco injetado
        // em runtime no manager (Storage::fake em testes). Se nem o manager
        // resolve, falha claro.
        try {
            Storage::disk($name);
        } catch (\Throwable) {
            throw new \RuntimeException(
                "MAD_UPLOAD_DISK aponta para disco inexistente em config/filesystems.php: '{$name}'."
            );
        }
    }
}
