<?php

namespace Mad\Support;

/**
 * MadStorageSpace — a conta do Teste Online está sem espaço?
 *
 * O Teste Online soma o banco, os arquivos enviados e os logs dos projetos da
 * conta. No limite, o servidor (não o app) para o que é NOVO: o banco recusa
 * INSERT e CREATE do usuário do projeto, e o PHP recusa todo arquivo enviado
 * (`upload_max_filesize` de 1 byte). Consultar, editar e excluir continuam, e
 * tudo volta sozinho quando sobra espaço.
 *
 * Sem esta classe o usuário lia o erro cru do MySQL/PostgreSQL ("INSERT command
 * denied to user…") e "o servidor aceita até 1 B por arquivo". O servidor diz
 * que é este o caso com `MAD_STORAGE_FULL=1` no ambiente da REQUISIÇÃO (a
 * configuração do Apache da caixa; não vem de cabeçalho do navegador). Fora do
 * Teste Online ela nunca existe, e nada aqui muda a resposta de um app
 * publicado.
 */
final class MadStorageSpace
{
    /** A conta está sem espaço agora (só numa requisição web do Teste Online). */
    public static function full(): bool
    {
        return (string) ($_SERVER['MAD_STORAGE_FULL'] ?? '') === '1';
    }

    /**
     * O banco recusou gravar algo NOVO porque a conta está sem espaço?
     *
     * @param string $state   SQLSTATE do driver
     * @param int    $code    código do driver (MySQL/MariaDB)
     * @param string $message mensagem do driver, sem o SQL
     */
    public static function deniedByDatabase(string $state, int $code, string $message): bool
    {
        if (! self::full()) {
            return false;
        }

        // MySQL/MariaDB: "INSERT command denied to user 'x'@'y' for table 't'".
        if (in_array($code, [1142, 1143], true) || stripos($message, 'command denied to user') !== false) {
            return preg_match('/\b(insert|create)\b[^\']*\bcommand denied\b/i', $message) === 1;
        }

        // PostgreSQL: "permission denied for table t" / "for schema public". A
        // recusa de uma política de linha (RLS) do projeto usa o mesmo código e
        // não tem a ver com o espaço.
        return $state === '42501' && stripos($message, 'row-level security') === false;
    }

    /** "Espaço do Teste Online cheio" */
    public static function title(): string
    {
        return self::text('full_title', 'Espaço do Teste Online cheio');
    }

    /** O registro (ou a tabela) que não foi gravado. */
    public static function recordMessage(): string
    {
        return self::text(
            'full_record',
            'O espaço do Teste Online desta conta está cheio e nada foi gravado. Consultar, editar e excluir continuam funcionando. Para voltar a gravar, libere espaço no painel do Teste Online.',
        );
    }

    /** O arquivo que não foi salvo. */
    public static function fileMessage(string $file): string
    {
        return self::text(
            'full_file',
            'O espaço do Teste Online desta conta está cheio e o arquivo :file não foi salvo. Editar e excluir continuam funcionando. Para voltar a enviar, libere espaço no painel do Teste Online.',
            ['file' => $file],
        );
    }

    /**
     * O que os campos de arquivo levam para o navegador: com a conta sem espaço,
     * o aviso pronto (com `:file` no lugar do nome) — o arquivo é recusado na
     * escolha, e não depois de enviado. Com espaço, nada: a configuração do
     * campo sai igual à de um app publicado.
     *
     * @return array{}|array{serverFull: string}
     */
    public static function fieldConfig(): array
    {
        return self::full() ? ['serverFull' => self::fileMessage(':file')] : [];
    }

    /** @param array<string,string> $replace */
    private static function text(string $key, string $fallback, array $replace = []): string
    {
        try {
            $text = function_exists('mad_t') ? (string) mad_t('mad.storage.' . $key, $replace) : '';
        } catch (\Throwable) {
            $text = '';
        }
        if ($text === '' || $text === 'mad.storage.' . $key) {
            $text = $fallback;
            foreach ($replace as $name => $value) {
                $text = str_replace(':' . $name, $value, $text);
            }
        }

        return $text;
    }
}
