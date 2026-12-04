<?php

namespace Mad\Registry;

/**
 * ClassIndexCache — guarda em disco o que cada arquivo de uma camada declara.
 *
 * O {@see AbstractClassRegistry} descobre as classes do app lendo e tokenizando
 * cada `.php` de `app/control`, `app/Service` e `app/Models`. O resultado vive em
 * memória estática, ou seja, em PHP-FPM/mod_php ele morre no fim do pedido e o
 * seguinte analisa tudo outra vez.
 *
 * Aqui fica só a RESPOSTA por arquivo ("declara a classe que o caminho promete?
 * de que tipo?"), assinada pela data, pelo tamanho e pelo ctime dele. Todo pedido
 * ainda percorre as pastas e confere a assinatura de cada arquivo, então não há o
 * que limpar em publicação, edição ou `git pull`: arquivo novo, trocado ou
 * apagado é percebido na hora, e só ele é lido de novo.
 *
 * - O `ctime` entra porque data e tamanho podem ser iguais num arquivo trocado
 *   (zip com data fixa, `rsync -t`); o ctime o sistema sempre atualiza.
 * - Arquivo mexido nos últimos {@see SETTLE_SECONDS} segundos é usado mas não é
 *   guardado: duas gravações no mesmo segundo teriam a mesma assinatura.
 * - JSON, e não PHP: nada do cache é executado.
 * - Nada aqui pode derrubar o app. Pasta sem escrita, disco cheio ou arquivo
 *   corrompido = o índice é montado do jeito antigo, lendo tudo.
 */
final class ClassIndexCache
{
    /** Suba quando a forma de ler o símbolo declarado mudar. */
    private const FORMAT = 1;

    private const SETTLE_SECONDS = 2;

    private const KINDS = ['', 'class', 'interface', 'trait', 'enum'];

    private ?string $file = null;

    /** @var array<string,string> o que estava em disco: caminho relativo => "assinatura:tipo" */
    private array $stored = [];

    /** @var array<string,string> o que vale agora (vai para o disco se for diferente) */
    private array $current = [];

    private int $now;

    /**
     * @param  list<string>  $dirs  pastas candidatas, em ordem de preferência
     * @param  int|null  $now  relógio do início da varredura (só os testes passam)
     */
    public function __construct(array $dirs, string $layer, ?int $now = null)
    {
        $this->now = $now ?? time();
        clearstatcache();

        foreach ($dirs as $dir) {
            if (is_dir($dir) && is_writable($dir)) {
                $name = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $layer));
                $this->file = $dir.'/mad-index-'.trim($name, '-').'.json';
                break;
            }
        }

        $this->stored = $this->load();
    }

    /**
     * Tipo declarado no arquivo ('' quando ele não declara o que o caminho
     * promete): do disco quando a assinatura bate, senão de `$read()`.
     *
     * @param  callable():string  $read
     */
    public function kind(string $rel, \SplFileInfo $file, callable $read): string
    {
        try {
            $mtime = $file->getMTime();
            $ctime = $file->getCTime();
            $signature = $mtime.':'.$file->getSize().':'.$ctime.':';
        } catch (\RuntimeException) {
            return $read(); // sumiu entre listar e conferir
        }

        $known = $this->stored[$rel] ?? null;
        if (is_string($known) && str_starts_with($known, $signature)) {
            $kind = substr($known, strlen($signature));
            if (in_array($kind, self::KINDS, true)) {
                $this->current[$rel] = $known;

                return $kind;
            }
        }

        $kind = $read();
        if ($this->settled($mtime) && $this->settled($ctime)) {
            $this->current[$rel] = $signature.$kind;
        }

        return $kind;
    }

    /**
     * A data está longe o bastante de agora para a assinatura ser confiável?
     * Data no FUTURO conta como assentada: zip extraído em outro fuso deixa o
     * mtime horas à frente, e quem denuncia a troca, nesse caso, é o ctime.
     */
    private function settled(int $time): bool
    {
        return abs($this->now - $time) >= self::SETTLE_SECONDS;
    }

    /** Grava só quando algo mudou; troca atômica, para nunca servir meio arquivo. */
    public function save(): void
    {
        if ($this->file === null || $this->current === [] || $this->current == $this->stored) {
            return;
        }

        $json = json_encode(['format' => self::FORMAT, 'files' => $this->current], JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return; // nome de arquivo fora de UTF-8
        }

        $tmp = $this->file.'.'.bin2hex(random_bytes(6)).'.tmp';
        if (@file_put_contents($tmp, $json) !== strlen($json) || ! @rename($tmp, $this->file)) {
            @unlink($tmp);
        }
    }

    /** @return array<string,string> */
    private function load(): array
    {
        $raw = $this->file !== null && is_file($this->file) ? @file_get_contents($this->file) : false;
        if ($raw === false) {
            return [];
        }
        $data = json_decode($raw, true);
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! is_array($data['files'] ?? null)) {
            return [];
        }

        return $data['files'];
    }
}
