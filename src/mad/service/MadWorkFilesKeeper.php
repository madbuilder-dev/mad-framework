<?php

namespace Mad\Service;

use Illuminate\Support\Facades\Log;

/**
 * MadWorkFilesKeeper — guarda em `anteriores/` (disco de trabalho mad_tmp) os
 * arquivos de trabalho que não são mais usados. Nada é apagado, e nenhuma
 * limpeza passa por `anteriores/`.
 *
 * Roda no fim de cada pedido e de cada comando ({@see run()}); sem nada a
 * guardar, custa duas consultas ao disco. São dois passos:
 *
 *  1. a pasta inteira vai, por `rename`, para uma pasta de nome sorteado na
 *     raiz do app;
 *  2. dali para `anteriores/`: por `rename` ou, quando o destino é outra
 *     montagem, arquivo por arquivo — copia, confere o conteúdo, põe no lugar
 *     e só então tira o original.
 *
 * Um pedido por vez (`flock`), com limite de tempo no passo 2. O que falta fica
 * anotado em `anteriores/.pendente/` (só o nome da pasta de destino), e o pedido
 * seguinte continua: a queda do processo em qualquer ponto não perde nem repete
 * arquivo. O log só recebe a causa, quando a mudança não foi feita.
 *
 * Atalho dentro da pasta é movido como atalho; no lugar de um caminho deste
 * arquivo, nada é aberto nem gravado (causa "atalho"). Todo arquivo gravado aqui
 * nasce novo (modo `x`) e só então recebe o nome dele por `rename`: nada é
 * escrito por cima de um arquivo que já existe.
 *
 * Rodando como root, só age num app em que tudo é do root e em que mais ninguém
 * grava: nos outros, quem faz a mudança é o pedido seguinte, como usuário do
 * site.
 */
final class MadWorkFilesKeeper
{
    private const OLD = 'anteriores';

    /** Tempo máximo do passo 2 por pedido, em segundos. */
    private const SECONDS = 3;

    /** Intervalo entre duas tentativas (e dois avisos) quando algo impede a mudança, em segundos. */
    private const RETRY = 600;

    /** Arquivo mexido há menos que isto pode estar sendo escrito: a cópia fica para o próximo pedido. */
    private const SETTLED = 5;

    /** Pendência sem o passo 1: a raiz do app não aceita gravação. */
    private const DIRECT = 'direto';

    private string $cause = '';

    /** Ver {@see user()}. */
    private static ?int $user = null;

    /** Número do usuário que administra o sistema. */
    private static int $admin = 0;

    private function __construct(private string $from, private string $root, private float $limit)
    {
    }

    /** Nunca lança. */
    public static function run(): void
    {
        $from = public_path('tmp/blob_cache');
        $root = storage_path('app/mad-tmp/' . self::OLD);
        if (!is_dir($from) && !is_dir($root . '/.pendente')) {
            return;
        }
        if (self::asRoot() && !self::allFromRoot($from, $root)) {
            return;
        }
        $keeper = new self($from, $root, microtime(true) + self::SECONDS);
        try {
            $keeper->keep();
        } catch (\Throwable) {
            $keeper->cause = $keeper->cause ?: 'sem permissão';
        }
        if ($keeper->cause !== '') {
            self::notice($keeper->cause);
        }
    }

    private function keep(): void
    {
        clearstatcache();
        if (self::paused()) {
            return;
        }
        foreach ([$this->root, $this->root . '/.pendente', $this->root . '/.pendente/' . self::DIRECT, $this->root . '/.trava',
            $this->root . '/.parcial', storage_path('framework/mad-work-files.' . self::user())] as $path) {
            if (is_link($path)) {
                $this->cause = 'atalho';

                return;
            }
        }
        if (!self::folder(dirname($this->root)) || !self::folder($this->root)) {
            $this->cause = 'sem permissão';

            return;
        }
        $lock = $this->lock();
        if ($lock === null) {
            $this->cause = $this->cause ?: 'sem permissão';

            return;
        }
        try {
            // Outro pedido já está nisso: sai sem fazer nada.
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return;
            }
            clearstatcache();
            if (self::asRoot() && !$this->contentFromRoot()) {
                $this->cause = 'arquivo de outro usuário';

                return;
            }
            $this->stage();
            foreach ($this->pending() as $id) {
                $this->finish($id);
            }
            @rmdir($this->root . '/.pendente');
        } finally {
            fclose($lock);
        }
    }

    /** @return resource|null A trava aberta, sem criar nem esvaziar nada através de um atalho. */
    private function lock()
    {
        $file = $this->root . '/.trava';
        $lock = @fopen($file, 'x+') ?: @fopen($file, 'r+');
        if ($lock === false) {
            return null;
        }
        clearstatcache();
        $open = fstat($lock);
        $here = @lstat($file);
        if (is_link($file) || $open === false || $here === false || $open['ino'] !== $here['ino']) {
            $this->cause = 'atalho';
            fclose($lock);

            return null;
        }

        return $lock;
    }

    /** @return list<string> as pendências anotadas; outro nome em `.pendente/` não é deste arquivo */
    private function pending(): array
    {
        return array_values(preg_grep('/^(' . self::DIRECT . '|[0-9a-f]{64})\z/', @scandir($this->root . '/.pendente') ?: []));
    }

    /** Passo 1. A pendência é anotada antes do `rename`. */
    private function stage(): void
    {
        if (!is_dir($this->from)) {
            return;
        }
        if (is_link($this->from) || is_link(dirname($this->from))) {
            $this->cause = 'atalho';

            return;
        }
        if (!self::folder($this->root . '/.pendente')) {
            $this->cause = 'sem permissão';

            return;
        }
        $id    = bin2hex(random_bytes(32));
        $stage = self::stagePath($id);
        if (!$this->note($id)) {
            $this->cause = 'sem permissão';

            return;
        }
        if (@mkdir($stage, 0700)) {
            if (@rename($this->from, $stage . '/c')) {
                return;
            }
            @rmdir($stage);
        }
        @unlink($this->root . '/.pendente/' . $id);
        clearstatcache();
        if (is_dir($this->from) && !is_file($this->root . '/.pendente/' . self::DIRECT) && !$this->note(self::DIRECT)) {
            $this->cause = 'sem permissão';
        }
    }

    /** Passo 2 de uma pendência: até o fim ou até o limite de tempo. */
    private function finish(string $id): void
    {
        $note   = $this->root . '/.pendente/' . $id;
        $direct = $id === self::DIRECT;
        $stage  = $direct ? '' : self::stagePath($id);
        $source = $direct ? $this->from : $stage . '/c';
        if (is_link($note) || is_link($source) || is_link($direct ? dirname($source) : $stage)) {
            $this->cause = 'atalho';

            return;
        }
        $name = is_file($note) ? trim((string) @file_get_contents($note)) : '';
        if (preg_match('/^\d{8}-\d{6}-[0-9a-f]{8}$/', $name) !== 1) {
            if (is_dir($source) || !$direct && is_dir($stage)) {
                $this->note($id); // a anotação não chegou a ser escrita: refaz
            } else {
                @unlink($note);
            }

            return;
        }
        // A pasta é de outro usuário do sistema (o do comando, ou o do servidor
        // web): quem a criou continua.
        if (!$direct && is_dir($stage) && !is_writable($stage)) {
            return;
        }
        $target = $this->root . '/' . $name;
        if (is_link($target)) {
            $this->cause = 'atalho';

            return;
        }
        if (is_dir($source)) {
            if (!is_dir($target) && @rename($source, $target)) {
                // inteira, de uma vez
            } elseif (!$this->moveFiles($source, $target)) {
                return;
            }
        }
        if ($stage !== '') {
            @rmdir($stage);
        }
        @unlink($this->root . '/.parcial');
        @unlink($note);
    }

    /** True quando a pasta de origem ficou vazia e saiu. */
    private function moveFiles(string $source, string $target): bool
    {
        $first = null;
        do {
            $moved = $seen = 0;
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
                \RecursiveIteratorIterator::CATCH_GET_CHILD
            );
            foreach ($items as $item) {
                $path = $item->getPathname();
                if (!$item->isLink() && $item->isDir()) {
                    @rmdir($path);
                    continue;
                }
                if (!$item->isLink() && (int) @filemtime($path) > time() - self::SETTLED) {
                    continue;
                }
                $seen++;
                if (microtime(true) > $this->limit) {
                    return false;
                }
                if ($this->moveOne($path, $target, substr($path, strlen($source)), $item->isLink())) {
                    $moved++;
                }
            }
            $first ??= $moved;
            @rmdir($source);
            clearstatcache();
        } while ($moved > 0 && is_dir($source));

        if (is_dir($source)) {
            // O que apareceu durante a mudança fica para o próximo pedido.
            $this->cause = $this->cause ?: ($seen > 0 && $first === 0 ? 'sem permissão' : '');

            return false;
        }

        return true;
    }

    private function moveOne(string $path, string $base, string $name, bool $link): bool
    {
        $target = $base . $name;
        // Um atalho já guardado não serve de pasta para outro arquivo.
        for ($dir = dirname($target); strlen($dir) >= strlen($base); $dir = dirname($dir)) {
            if (is_link($dir)) {
                $this->cause = 'atalho';

                return false;
            }
        }
        if (!self::folder(dirname($target))) {
            $this->cause = 'sem permissão';

            return false;
        }
        if ($link) {
            $to = (string) @readlink($path);
            if ((is_link($target) && @readlink($target) === $to) || (!file_exists($target) && @symlink($to, $target))) {
                return @unlink($path);
            }
            $this->cause = 'atalho';

            return false;
        }
        // Só arquivo comum é lido: a leitura de um canal (fifo) não terminaria.
        $hash = is_file($path) ? @hash_file('sha256', $path) : false;
        if ($hash === false) {
            $this->cause = is_file($path) ? 'sem permissão' : $this->cause;

            return false;
        }
        // Já está lá (o processo caiu antes de tirar o original), ou é outra
        // coisa com o mesmo nome: esse ganha um nome próprio.
        if (is_link($target) || is_dir($target) || is_file($target) && @hash_file('sha256', $target) !== $hash) {
            $target .= '-' . substr($hash, 0, 16);
            if (is_link($target)) {
                $this->cause = 'atalho';

                return false;
            }
        }
        if (!is_file($target)) {
            // A cópia só ganha o nome definitivo depois de conferida.
            $part = $this->root . '/.parcial';
            if (!self::copyTo($path, $part) || @hash_file('sha256', $part) !== $hash || !@rename($part, $target)) {
                $free        = @disk_free_space($this->root);
                $this->cause = $free !== false && $free < (float) @filesize($path) + 1048576 ? 'sem espaço no destino' : 'outro volume';
                @unlink($part);

                return false;
            }
        }
        if (!@unlink($path)) {
            $this->cause = 'sem permissão';

            return false;
        }

        return true;
    }

    private function note(string $id): bool
    {
        return $this->put($this->root . '/.pendente/' . $id, date('Ymd-His') . '-' . bin2hex(random_bytes(4)));
    }

    /** Grava um arquivo de `anteriores/`: inteiro ou nada, sem abrir o que estiver no lugar dele. */
    private function put(string $file, string $text): bool
    {
        $part = $this->root . '/.parcial';
        $new  = self::create($part);
        if ($new === null) {
            return false;
        }
        $done = @fwrite($new, $text) === strlen($text);
        $done = @fclose($new) && $done;
        if ($done && @rename($part, $file)) {
            return true;
        }
        @unlink($part);

        return false;
    }

    private static function copyTo(string $path, string $part): bool
    {
        $from = @fopen($path, 'rb');
        $new  = $from === false ? null : self::create($part);
        $done = $new !== null && @stream_copy_to_stream($from, $new) !== false;
        $done = ($new === null || @fclose($new)) && $done;
        if ($from !== false) {
            fclose($from);
        }

        return $done;
    }

    /** @return resource|null Arquivo novo. O modo `x` não abre o que já existe nem segue atalho. */
    private static function create(string $file)
    {
        @unlink($file);

        return @fopen($file, 'x') ?: null;
    }

    private static function stagePath(string $id): string
    {
        return base_path('.' . $id);
    }

    /** Onde fica a hora da última falha deste usuário (arquivo vazio): o segundo só vale quando o primeiro é um atalho. */
    private static function pauseFile(): ?string
    {
        $file = storage_path('framework/mad-work-files.' . self::user());
        foreach ([$file, $file . '.2'] as $option) {
            if (!is_link($option)) {
                return $option;
            }
        }

        return null;
    }

    private static function mark(string $file): bool
    {
        $new = self::create($file);

        return $new !== null && fclose($new);
    }

    private static function paused(): bool
    {
        $file = self::pauseFile();

        return $file !== null && is_file($file) && filemtime($file) > time() - self::RETRY;
    }

    private static function notice(string $cause): void
    {
        $file = self::pauseFile();
        if ($file === null || !self::mark($file)) {
            return; // sem onde marcar a hora, o aviso sairia a cada pedido
        }
        try {
            Log::warning('[mad] A mudança dos arquivos de trabalho de uma versão anterior não foi concluída. Causa: ' . $cause . '.');
        } catch (\Throwable) {
            // o aviso nunca derruba o pedido
        }
    }

    /**
     * Número do usuário do sistema que roda este processo. Sem a extensão posix,
     * é o dono de um arquivo temporário criado agora. Se nem isso der, 0: vale a
     * regra mais estreita, a do root.
     */
    private static function user(): int
    {
        if (self::$user === null) {
            $file       = function_exists('posix_geteuid') ? null : @tmpfile();
            self::$user = $file === null ? posix_geteuid() : (int) ($file === false ? 0 : (fstat($file)['uid'] ?? 0));
        }

        return self::$user;
    }

    /** No Windows não há root: o acesso é por lista de permissões, e o número do usuário é sempre 0. */
    private static function asRoot(): bool
    {
        return PHP_OS_FAMILY !== 'Windows' && self::user() === self::$admin;
    }

    /**
     * Todo caminho que a mudança usa é do root e só o root grava nele? Vale
     * também para as pastas acima de cada um e, num atalho, para o destino. De
     * um caminho que não existe, vale a pasta em que ele será criado.
     */
    private static function allFromRoot(string $from, string $root): bool
    {
        $paths = [
            base_path(), public_path(), dirname($from), $from,
            storage_path(), storage_path('app'), storage_path('framework'), storage_path('logs'),
            dirname($root), $root, $root . '/.pendente',
        ];
        clearstatcache();
        $seen = [];
        foreach ($paths as $path) {
            while (@lstat($path) === false && dirname($path) !== $path) {
                $path = dirname($path);
            }
            if (!self::closed($path, $seen)) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, bool> $seen */
    private static function closed(string $path, array &$seen): bool
    {
        if (isset($seen[$path])) {
            return $seen[$path];
        }
        $seen[$path] = false; // atalhos em círculo param aqui
        $up          = dirname($path);
        if ($up !== $path && !self::closed($up, $seen) || !self::onlyRootWrites($path)) {
            return false;
        }
        if (is_link($path)) {
            $to = (string) @readlink($path);
            if (!self::closed(str_starts_with($to, '/') ? $to : $up . '/' . $to, $seen)) {
                return false;
            }
        }

        return $seen[$path] = true;
    }

    /** O mesmo, para o que já está dentro das pastas que a mudança vai percorrer. */
    private function contentFromRoot(): bool
    {
        $folders = [$this->from, $this->root];
        foreach ($this->pending() as $id) {
            $folders[] = $id === self::DIRECT ? $this->from : self::stagePath($id);
        }
        foreach (array_unique($folders) as $folder) {
            if (is_link($folder) || !is_dir($folder)) {
                continue;
            }
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($items as $path) {
                if (!self::onlyRootWrites($path)) {
                    return false;
                }
            }
            if (!self::onlyRootWrites($folder)) {
                return false;
            }
        }

        return true;
    }

    /**
     * O dono é o root e, sendo pasta, nem o grupo nem os demais gravam nela. O
     * grupo não passa nem quando é o 0: há contêiner em que o site está nesse
     * grupo, e a gravação dada a um usuário por ACL aparece no bit do grupo.
     */
    private static function onlyRootWrites(string $path): bool
    {
        $stat = @lstat($path);
        if ($stat === false || $stat['uid'] !== 0 && $stat['uid'] !== self::$admin) {
            return false;
        }

        return ($stat['mode'] & 0170000) !== 0040000 || ($stat['mode'] & 0022) === 0;
    }

    private static function folder(string $dir): bool
    {
        if (is_dir($dir)) {
            return true;
        }

        return @mkdir($dir, self::asRoot() ? 0750 : 0770, true) || is_dir($dir);
    }
}
