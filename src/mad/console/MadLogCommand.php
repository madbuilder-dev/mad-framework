<?php

namespace Mad\Console;

use Illuminate\Console\Command;
use Mad\Log\LaravelLog;
use Mad\Security\SecretMasker;
use Mad\Ui\MadErrorRedactor;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * `php artisan mad:log [código] [--ultimos=N] [--completo]` (fórum #585).
 *
 * Mostra no terminal a entrada do log de um código de erro ("Código para o
 * suporte: E-7K2Q9") ou os últimos erros, quando ninguém consegue entrar no
 * app para abrir a tela Log do Laravel — por exemplo, com o banco fora do ar.
 *
 * Mesma busca (`Mad\Log\LaravelLog`) e mesma máscara
 * (`SecretMasker::maskLogText()`) da tela. Não existe opção para ver sem
 * máscara. Só lê os arquivos de `storage/logs`: não usa o banco, não grava
 * nada e não chama nenhum programa — o texto digitado é só o que se procura.
 */
class MadLogCommand extends Command
{
    protected $signature = 'mad:log
        {codigo? : Código do erro que o usuário leu na tela (ex.: E-7K2Q9) ou outro texto a buscar}
        {--ultimos= : Mostra os N erros mais recentes (de 1 a 50)}
        {--completo : Mostra o rastro inteiro e todo o contexto}';

    protected $description = 'Mostra a entrada do log de um código de erro, ou os últimos erros, já mascarada';

    /** Linhas do rastro mostradas sem --completo. */
    private const TRACE_LINES = 5;

    /** Quantos erros sem código e sem --ultimos. */
    private const DEFAULT_LATEST = 5;

    /** Tamanho do contexto extra mostrado sem --completo. */
    private const CONTEXT_CHARS = 300;

    /** Chaves do contexto mostradas em linha própria. */
    private const KNOWN_KEYS = ['error_id', 'user', 'route', 'file', 'line', 'trace', 'exception'];

    protected function configure(): void
    {
        parent::configure();

        $this->setHelp(<<<'TXT'
Quando usar: o usuário viu um erro com "Código para o suporte" (E-XXXXX) e você
quer ler a entrada do log sem entrar no app. Serve também quando ninguém
consegue entrar, por exemplo com o banco fora do ar: aí a tela de erro não
mostra código, e --ultimos traz os erros mais recentes.

  php artisan mad:log E-7K2Q9              a entrada desse código
  php artisan mad:log --ultimos=5          os 5 erros mais recentes
  php artisan mad:log E-7K2Q9 --completo   com o rastro inteiro

Mostra data, mensagem, arquivo e linha, usuário, rota e o começo do rastro.
Usa a mesma busca e a mesma máscara da tela Log do Laravel: senha, token,
cookie, os valores do comando SQL e o valor citado pelo banco no erro aparecem
como ••••. Não existe opção para ver sem máscara. Só lê os arquivos de
storage/logs: não grava nada e não usa o banco.

Se o app nem inicia (configuração ou pacote quebrado), este comando também não
roda. Leia o arquivo direto no servidor:

  tail -n 100 storage/logs/laravel.log

Atenção: assim o texto sai sem máscara, com senhas e dados como foram gravados.
Apague esses dados antes de colar o trecho em chamado ou conversa.
TXT);
    }

    public function handle(): int
    {
        $code = LaravelLog::cleanSearch((string) $this->argument('codigo'));
        $full = (bool) $this->option('completo');
        $limit = null;
        $option = $this->option('ultimos');
        if ($option !== null) {
            $limit = is_string($option) && preg_match('/^\d{1,3}$/', trim($option)) ? (int) trim($option) : 0;
            if ($limit < 1 || $limit > LaravelLog::MAX_RESULTS) {
                $this->say('<error>--ultimos precisa de um número de 1 a ' . LaravelLog::MAX_RESULTS . '.</error>');

                return self::INVALID;
            }
        }

        if (! $this->canRead()) {
            return self::FAILURE;
        }

        if ($code !== '') {
            $entries = LaravelLog::search($code, $limit ?? LaravelLog::MAX_RESULTS);
            if ($entries === []) {
                $this->say('Nenhuma entrada com “' . $this->esc($code) . '” nos arquivos de log.');
                $this->say('Confira o código. Se o erro aconteceu em outro servidor, rode o comando lá.');

                return self::FAILURE;
            }
            $n = count($entries);
            $this->say($n . ' ' . ($n === 1 ? 'entrada' : 'entradas') . ' com “' . $this->esc($code) . '”, da mais nova para a mais velha.');
        } else {
            $entries = LaravelLog::latestErrors($limit ?? self::DEFAULT_LATEST);
            if ($entries === []) {
                $this->say('Nenhum erro no log.');

                return self::SUCCESS;
            }
            $n = count($entries);
            $this->say($n . ' ' . ($n === 1 ? 'erro mais recente' : 'erros mais recentes') . ', do mais novo para o mais velho.');
            if ($limit === null) {
                $this->say('Para um código: php artisan mad:log E-XXXXX');
            }
        }
        $this->say('Senha, token, cookie, valores do SQL e o valor citado pelo banco aparecem como ' . SecretMasker::MASK . '.');

        foreach ($entries as $entry) {
            $this->entry($entry, $full);
        }

        return self::SUCCESS;
    }

    // ── onde está o log ──────────────────────────────────────────────

    /** Há arquivo de log que este usuário lê? Senão, diz por quê e o que fazer. */
    private function canRead(): bool
    {
        $dir = storage_path('logs');
        $files = LaravelLog::files();

        if ($files === []) {
            if (! $this->logsToFile()) {
                $this->say('O log deste app não fica em arquivo: o canal de log ("' . $this->esc((string) config('logging.default')) . '") escreve na saída do processo, e este comando só lê ' . $this->esc($this->shortPath($dir)) . '.');
                $this->say('Na MadCloud é assim: o log não fica em arquivo e não há o que este comando ler. Para ver o erro de um app na MadCloud, fale com o suporte do MadBuilder e informe o código do erro.');
                $this->say('Em outro servidor, veja a saída do processo (o log do contêiner ou do serviço) ou passe a gravar em arquivo com LOG_CHANNEL=daily no .env.');

                return false;
            }
            if (is_dir($dir) && ! is_readable($dir)) {
                $this->unreadable($dir);

                return false;
            }
            $this->say('Nenhum arquivo de log em ' . $this->esc($this->shortPath($dir)) . ': o app ainda não gravou nada aqui. Se o erro aconteceu em outro servidor, rode o comando lá.');

            return false;
        }

        $blocked = array_values(array_filter($files, static fn (string $f): bool => ! is_readable($f)));
        if (count($blocked) === count($files)) {
            $this->unreadable($blocked[0]);

            return false;
        }
        if ($blocked !== []) {
            $this->say('<comment>Sem permissão para ler ' . count($blocked) . ' arquivo(s) de log; eles ficam de fora: '
                . $this->esc(implode(', ', array_map(fn (string $f): string => basename($f), $blocked))) . '.</comment>');
        }
        if (! $this->logsToFile()) {
            $this->say('<comment>O canal de log atual não grava em arquivo: estes arquivos são de antes da troca.</comment>');
        }

        return true;
    }

    private function unreadable(string $path): void
    {
        $me = $this->userName(function_exists('posix_geteuid') ? posix_geteuid() : null) ?? get_current_user();
        $owner = $this->userName(@fileowner($path) ?: null);

        $this->say('O usuário do terminal (' . $this->esc($me) . ') está sem permissão para ler ' . $this->esc($this->shortPath($path))
            . ($owner !== null ? ' (dono: ' . $this->esc($owner) . ')' : '') . '.');
        if ($owner !== null) {
            $this->say('Rode o comando com o usuário dono do arquivo:');
            $this->say('  sudo -u ' . $this->esc($owner) . ' php artisan mad:log ' . $this->esc('<código>'));
        } else {
            $this->say('Rode o comando com um usuário que possa ler o arquivo.');
        }
    }

    private function userName(?int $uid): ?string
    {
        if ($uid === null || ! function_exists('posix_getpwuid')) {
            return null;
        }
        $info = @posix_getpwuid($uid);

        return is_array($info) && ($info['name'] ?? '') !== '' ? (string) $info['name'] : (string) $uid;
    }

    /** Algum canal do log padrão grava em arquivo? (stderr, errorlog e syslog não gravam.) */
    private function logsToFile(): bool
    {
        return $this->channelWritesFile((string) config('logging.default'), 0);
    }

    private function channelWritesFile(string $name, int $depth): bool
    {
        $config = config('logging.channels.' . $name);
        if (! is_array($config) || $depth > 5) {
            return false;
        }
        $driver = (string) ($config['driver'] ?? '');
        if ($driver === 'stack') {
            $channels = $config['channels'] ?? [];
            foreach (is_string($channels) ? explode(',', $channels) : (array) $channels as $channel) {
                if ($this->channelWritesFile(trim((string) $channel), $depth + 1)) {
                    return true;
                }
            }

            return false;
        }
        if ($driver === 'single' || $driver === 'daily') {
            return true;
        }
        if ($driver === 'monolog') {
            $stream = $config['with']['stream'] ?? $config['path'] ?? null;

            return is_string($stream) && $stream !== '' && ! str_starts_with($stream, 'php://');
        }

        return false;
    }

    // ── uma entrada ──────────────────────────────────────────────────

    private function entry(string $raw, bool $full): void
    {
        $this->newLine();
        $parsed = LaravelLog::parse($raw);
        if ($parsed === null) {
            $this->say($this->esc(SecretMasker::maskLogText(rtrim($raw))));

            return;
        }

        $context = $parsed['context'] === null ? [] : SecretMasker::maskLogContext($parsed['context']);
        $message = SecretMasker::maskLogText($parsed['message']);
        $code = $this->codeOf($context, $message);

        $this->say('<info>━━ ' . $this->esc($parsed['date'] . ' ' . $parsed['time'] . ' · ' . $parsed['level'] . ($code !== null ? ' · ' . $code : '')) . '</info>');
        $this->field('Mensagem', $message);

        $exception = is_string($context['exception'] ?? null) ? (string) $context['exception'] : '';
        $where = $this->whereOf($context, $parsed['message'], $exception);
        if ($where !== null) {
            $this->field('Onde', $where);
        }
        foreach (['user' => 'Usuário', 'route' => 'Rota'] as $key => $label) {
            if (is_scalar($context[$key] ?? null) && (string) $context[$key] !== '') {
                $this->field($label, (string) $context[$key]);
            }
        }

        $extra = array_diff_key($context, array_flip(self::KNOWN_KEYS));
        if ($extra !== []) {
            $json = (string) json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
            if (! $full && mb_strlen($json) > self::CONTEXT_CHARS) {
                $json = mb_substr($json, 0, self::CONTEXT_CHARS) . '… (--completo mostra tudo)';
            }
            $this->field('Contexto', $json);
        }

        [$trace, $previous] = $this->traceOf($context, $exception);
        if ($trace !== []) {
            $this->say('<comment>Rastro:</comment>');
            $shown = $full ? $trace : array_slice($trace, 0, self::TRACE_LINES);
            foreach ($shown as $line) {
                $this->say('  ' . $this->esc($this->rel($line)));
            }
            if (count($trace) > count($shown)) {
                $rest = count($trace) - count($shown);
                $this->say('  (mais ' . $rest . ($rest === 1 ? ' linha' : ' linhas') . '; use --completo para ver o rastro inteiro)');
            }
        }
        if ($full && $previous !== '') {
            $this->say('<comment>Exceções anteriores:</comment>');
            $this->say($this->esc($this->rel($previous)));
        }
    }

    /** @param array<mixed> $context */
    private function codeOf(array $context, string $message): ?string
    {
        $id = $context['error_id'] ?? null;
        if (is_string($id) && preg_match('/^E-[0-9A-Z]{5}$/', $id)) {
            return $id;
        }

        return preg_match('/\bE-[2-9A-HJKMNP-TW-Z]{5}\b/', $message, $m) ? $m[0] : null;
    }

    /**
     * Arquivo e linha: do contexto da página de erro, do " at arquivo:linha)" do
     * relatório padrão do Laravel ou do " @ arquivo:linha" do MadUserError.
     *
     * @param  array<mixed>  $context
     */
    private function whereOf(array $context, string $message, string $exception): ?string
    {
        if (is_string($context['file'] ?? null) && $context['file'] !== '') {
            $line = $context['line'] ?? null;

            return MadErrorRedactor::relativePath($context['file']) . (is_numeric($line) ? ':' . (int) $line : '');
        }
        if ($exception !== '') {
            // O último " at arquivo:linha)" antes do rastro: a mensagem pode ter
            // outros " at " ("connection to server at \"127.0.0.1\"").
            $head = explode('[stacktrace]', $exception, 2)[0];
            if (preg_match('/^.* at (\S[^\n]*?):(\d+)\)\s*$/s', $head, $m)) {
                return MadErrorRedactor::relativePath($m[1]) . ':' . $m[2];
            }
        }
        if (preg_match('/ @ (\S+?):(\d+)(?= \| |\s*$)/', $message, $m)) {
            return MadErrorRedactor::relativePath($m[1]) . ':' . $m[2];
        }

        return null;
    }

    /**
     * Linhas do rastro e, no relatório padrão do Laravel, as exceções
     * anteriores (já mascaradas).
     *
     * @param  array<mixed>  $context
     * @return array{0: list<string>, 1: string}
     */
    private function traceOf(array $context, string $exception): array
    {
        $previous = '';
        $trace = '';
        if (is_string($context['trace'] ?? null)) {
            $trace = $context['trace'];
        } elseif ($exception !== '' && str_contains($exception, '[stacktrace]')) {
            $rest = explode('[stacktrace]', $exception, 2)[1];
            $parts = preg_split('/\R\s*\R(?=\[previous exception\])/', $rest, 2) ?: [$rest];
            $trace = $parts[0];
            $previous = trim($parts[1] ?? '');
        }
        $lines = array_values(array_filter(
            array_map('rtrim', preg_split('/\R/', trim($trace)) ?: []),
            static fn (string $l): bool => $l !== ''
        ));

        return [$lines, $previous];
    }

    // ── saída ────────────────────────────────────────────────────────

    private function field(string $label, string $value): void
    {
        $pad = str_repeat(' ', max(1, 10 - mb_strlen($label)));
        $value = str_replace("\n", "\n" . str_repeat(' ', 11), rtrim($this->esc($this->rel($value))));
        $this->say('<comment>' . $label . ':</comment>' . $pad . $value);
    }

    /** Caminhos dentro da pasta do app ficam relativos a ela, como no rastro da página de erro. */
    private function rel(string $text): string
    {
        $base = rtrim((string) base_path(), '/\\');

        return $base === '' ? $text : str_replace($base . DIRECTORY_SEPARATOR, '', $text);
    }

    /** Linha já formatada (o texto variável passa antes por esc()). */
    private function say(string $line): void
    {
        $this->output->writeln($line);
    }

    /**
     * Texto do log ou do terminal como DADO: sem sequência de escape do
     * terminal, sem caractere de controle e sem tag de formatação do console.
     */
    private function esc(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        // CSI (\e[…m) e OSC (\e]…\a) inteiros, depois o que sobrar de controle.
        $text = (string) preg_replace('/\x1B\[[0-?]*[ -\/]*[@-~]|\x1B\][^\x07\x1B]*(?:\x07|\x1B\\\\)?|\x1B[@-_]?/u', '', $text);
        $text = (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F\x{80}-\x{9F}]/u', '', $text);

        return OutputFormatter::escape($text);
    }

    private function shortPath(string $path): string
    {
        return MadErrorRedactor::relativePath($path);
    }
}
