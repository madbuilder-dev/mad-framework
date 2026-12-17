<?php

namespace Mad\Ui;

/**
 * MadErrorRedactor — o detalhe técnico de um erro SEM os segredos.
 *
 * Por que existe: a mensagem de uma `QueryException` do Laravel traz o SQL com
 * os valores já no lugar dos `?`. Num INSERT de usuário isso é o HASH DA SENHA
 * (e token, segredo de 2º fator, chave de API…). Quem gravava essa mensagem no
 * log — ou a mostrava ao desenvolvedor com `APP_DEBUG` ligado — copiava o
 * segredo para um arquivo que vive muito mais do que a requisição. O stack
 * trace tem o mesmo problema por outro caminho: `getTraceAsString()` escreve os
 * ARGUMENTOS de cada chamada, e a senha digitada no login é argumento de três
 * delas.
 *
 * Regras:
 *  • valor de coluna sensível (senha, token, segredo, chave de API, hash) nunca
 *    é escrito — vira `••••`. A coluna é achada pelo SQL (`insert … (colunas)
 *    values (?, ?)`, `set coluna = ?`, `where coluna = ?`) e o critério é o
 *    mesmo do log SQL (`Mad\Security\SqlLogMasker::isSecretColumn()`);
 *  • o que TEM CARA de hash de senha (bcrypt, argon2, crypt) vira `••••` em
 *    qualquer texto, mesmo sem coluna para dizer o que é;
 *  • a linha inteira que o PostgreSQL anexa a um erro ("Failing row contains
 *    (…)") é cortada: ela traz todas as colunas do registro;
 *  • o trace sai sem argumento nenhum (arquivo, linha e função).
 *
 * Nada aqui decide o que o USUÁRIO vê — isso é do `MadUserError`. Este texto é
 * para o log e para as telas do desenvolvedor.
 */
final class MadErrorRedactor
{
    /** A mesma máscara do log de requisições e do log SQL. */
    public const MASK = \Mad\Security\SecretMasker::MASK;

    /**
     * Trechos de nome de coluna que marcam segredo ALÉM do critério comum
     * (`SqlLogMasker::isSecretColumn()`: senha, token, segredo, chave de API,
     * 2º fator, sessão, cartão…).
     */
    private const EXTRA_SENSITIVE = ['hash', 'salt'];

    /** Tamanho máximo de um valor de texto escrito por inteiro. */
    private const MAX_VALUE = 120;

    /** Hash de senha em qualquer lugar do texto: bcrypt, argon2 e os `crypt()` clássicos. */
    private const HASH_PATTERNS = [
        '/\$2[abxy]?\$\d{2}\$[.\/A-Za-z0-9]{53}/',
        '/\$argon2(?:id|i|d)\$[A-Za-z0-9+\/=,$.\-]{20,}/',
        '/\$(?:1|5|6|7|y|sha1|scrypt|pbkdf2(?:-[a-z0-9]+)?)\$[A-Za-z0-9.\/+=,$\-]{16,}/',
    ];

    /** Classe e mensagem da exceção, sem segredo. Uma linha. */
    public static function describe(\Throwable $e): string
    {
        return get_class($e) . ': ' . self::message($e);
    }

    /**
     * Como {@see describe()}, mas sem NENHUM valor da consulta: todo `?` do SQL
     * vira `••••` e o valor também sai da mensagem do driver. Para consulta
     * cujos valores vêm do que a pessoa digitou (a busca do combo em árvore):
     * o texto buscado não é segredo de coluna, mas também não vai para o log.
     */
    public static function describeWithoutValues(\Throwable $e): string
    {
        if (! $e instanceof \Illuminate\Database\QueryException) {
            return self::describe($e);
        }

        $bindings = array_values((array) $e->getBindings());
        $driver   = $e->getPrevious() instanceof \Throwable
            ? $e->getPrevious()->getMessage()
            : self::beforeConnectionDetails($e->getMessage());
        foreach ($bindings as $value) {
            $text = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
            if ($text !== '' && ! is_numeric($text)) {
                $driver = str_replace($text, self::MASK, $driver);
            }
        }
        $sql = (string) $e->getSql();
        $out = '';
        $quote = null;
        for ($i = 0, $n = strlen($sql); $i < $n; $i++) {
            $char = $sql[$i];
            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
            } elseif ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
            } elseif ($char === '?') {
                $char = self::MASK;
            }
            $out .= $char;
        }

        return get_class($e) . ': ' . self::text($driver)
            . ' (Connection: ' . (string) $e->getConnectionName() . ', SQL: ' . self::text($out) . ')';
    }

    /**
     * Mensagem da exceção sem segredo.
     *
     * Para erro de banco a mensagem é REMONTADA a partir das partes (texto do
     * driver + conexão + SQL com os valores mascarados), em vez de tentar
     * limpar a que o Laravel já montou — ali o valor está solto no meio do SQL
     * e não há como saber de qual coluna ele é.
     */
    public static function message(\Throwable $e): string
    {
        if ($e instanceof \Illuminate\Database\QueryException) {
            $driver = $e->getPrevious() instanceof \Throwable
                ? $e->getPrevious()->getMessage()
                : self::beforeConnectionDetails($e->getMessage());

            return self::text($driver)
                . ' (Connection: ' . (string) $e->getConnectionName()
                . ', SQL: ' . self::sql((string) $e->getSql(), (array) $e->getBindings()) . ')';
        }

        return self::text($e->getMessage());
    }

    /**
     * Texto livre (mensagem de driver, saída de comando) sem segredo.
     */
    public static function text(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // PostgreSQL: "DETAIL:  Failing row contains (1, admin, $2y$12$…, …)."
        $text = preg_replace('/Failing row contains \(.*?\)\.?(?=\s*(?:\(Connection:|\n|$))/s', 'Failing row contains (' . self::MASK . ').', $text) ?? $text;

        // SQL que JÁ veio com os valores no lugar dos `?` (mensagem de uma
        // QueryException copiada para dentro de outra exceção): não há como
        // saber de qual coluna é cada valor — fica só o começo da instrução.
        $text = self::cutSqlWithValues($text);

        // PostgreSQL: "Key (token)=(abc) already exists." — só quando a coluna é sensível.
        $text = preg_replace_callback('/Key \(([^)]*)\)=\((.*?)\)(?= (?:already exists|is not present|is still referenced|conflicts))/s', static function (array $m): string {
            foreach (explode(',', $m[1]) as $column) {
                if (self::isSensitiveColumn($column)) {
                    return 'Key (' . $m[1] . ')=(' . self::MASK . ')';
                }
            }

            return $m[0];
        }, $text) ?? $text;

        // MySQL/MariaDB: "Duplicate entry 'abc' for key 'usuario.usuario_token_unique'".
        $text = preg_replace_callback("/Duplicate entry '(.*?)' for key '([^']*)'/s", static function (array $m): string {
            return self::isSensitiveColumn($m[2])
                ? "Duplicate entry '" . self::MASK . "' for key '" . $m[2] . "'"
                : $m[0];
        }, $text) ?? $text;

        foreach (self::HASH_PATTERNS as $pattern) {
            $text = preg_replace($pattern, self::MASK, $text) ?? $text;
        }

        // Credencial em DSN, URL e par chave=valor: "mysql://app:segredo@host", "password=segredo".
        $text = preg_replace('/([a-z][a-z0-9+.\-]*:\/\/[^\s:\/@]+):[^\s@\/]+@/i', '$1:' . self::MASK . '@', $text) ?? $text;
        $text = preg_replace(
            '/\b(password|passwd|pwd|senha|secret|client_secret|api[_-]?key|access[_-]?token|token)\b(\s*[=:]\s*)("[^"]*"|\'[^\']*\'|[^\s,;&)\]]+)/i',
            '$1$2' . self::MASK,
            $text
        ) ?? $text;
        $text = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/\-]{12,}=*/', '$1 ' . self::MASK, $text) ?? $text;

        return $text;
    }

    /**
     * Texto do log LIDO (tela Log do Laravel e `php artisan mad:log`): o
     * {@see text()} e mais o valor que o próprio banco cita no erro e os
     * argumentos do rastro do relatório padrão do Laravel.
     *
     * Na gravação o valor citado pelo banco fica (o desenvolvedor do app lê o
     * arquivo dele); quem lê pela tela ou pelo comando vê a tabela, a coluna e
     * o índice, sem o dado.
     */
    public static function logText(string $text): string
    {
        return self::withoutTraceArguments(self::withoutDatabaseValues(self::text($text)));
    }

    /**
     * O valor que o banco cita na mensagem de erro vira `••••`; tabela, coluna,
     * índice e tipo ficam. MySQL/MariaDB ("Duplicate entry '…' for key",
     * "Incorrect integer value: '…' for column"), PostgreSQL ("Key (email)=(…)",
     * "invalid input syntax for type integer: \"…\""), SQL Server ("The duplicate
     * key value is (…)", "Conversion failed when converting the varchar value
     * '…'"). O SQLite não cita valor. Vale também para o texto escapado do
     * contexto JSON do log (`\"…\"`).
     */
    public static function withoutDatabaseValues(string $text): string
    {
        if ($text === '') {
            return '';
        }
        $mask = self::MASK;

        // MySQL / MariaDB
        $text = preg_replace("/(Duplicate entry ')(.*?)(' for key )/s", '${1}' . $mask . '${3}', $text) ?? $text;
        $text = preg_replace("/((?:Incorrect|Truncated incorrect) [\\w ]{1,40}? value: ')(.*?)('(?= for column|\\s|$|[,.;)\"\\\\]))/s", '${1}' . $mask . '${3}', $text) ?? $text;

        // PostgreSQL: "Key (cols)=(vals) already exists" e "existing key (cols)=(vals)."
        $cols = '\(((?:[^()]++|\((?2)\))*)\)';
        $text = preg_replace('/(\bKey ' . $cols . '=\()(.*?)(\)(?= (?:already exists|is not present|is still referenced|conflicts)))/s', '${1}' . $mask . '${4}', $text) ?? $text;
        $text = preg_replace('/(\bexisting key ' . $cols . '=\()(.*?)(\)(?=\.))/s', '${1}' . $mask . '${4}', $text) ?? $text;
        // PostgreSQL: valor entre aspas duplas — "…" ou, no contexto JSON, \"…\".
        foreach ([
            'invalid input syntax for (?:type )?[\w ]{1,40}?: ',
            'invalid input value for enum [\w."]{1,80}: ',
            'field value out of range: ',
            'malformed [\w ]{1,30}? literal: ',
            '\bvalue ',
            '\bToken ',
        ] as $prefix) {
            $text = preg_replace('/(' . $prefix . ')(\\\\?")(.*?)(\2)/s', '${1}${2}' . $mask . '${4}', $text) ?? $text;
        }

        // SQL Server
        $text = preg_replace('/(The duplicate key value is \()(.*?)(\)(?=\.(?:\s|$|"|\\\\)|\s|$))/s', '${1}' . $mask . '${3}', $text) ?? $text;
        $text = preg_replace("/(Conversion failed when converting the [\\w ]{1,30}? value ')(.*?)(' to data type)/s", '${1}' . $mask . '${3}', $text) ?? $text;
        $text = preg_replace("/(Truncated value: ')(.*?)('(?=\\.?(?:\\s|$|\"|\\\\)))/s", '${1}' . $mask . '${3}', $text) ?? $text;

        return $text;
    }

    /**
     * Rastro do relatório padrão do Laravel ("#0 /app/x.php(8): Login->attempt('Senha…', true)"):
     * os argumentos saem — a senha digitada é argumento de quem autentica.
     */
    public static function withoutTraceArguments(string $text): string
    {
        if (! str_contains($text, '#')) {
            return $text;
        }

        return preg_replace('/^(#\d+ (?:\[internal function\]|[^\n]*?\(\d+\)): [^\n(]*?)\([^\n]+\)([ \t\r]*)$/m', '$1(…)$2', $text) ?? $text;
    }

    /**
     * SQL com os valores no lugar dos `?`, e a máscara no lugar do valor de toda
     * coluna sensível.
     *
     * @param array<int|string,mixed> $bindings
     */
    public static function sql(string $sql, array $bindings): string
    {
        $bindings = array_values($bindings);
        if ($bindings === []) {
            return self::text($sql);
        }

        $insertColumns = self::insertColumns($sql);
        $valuesAt      = $insertColumns === null ? null : self::valuesKeywordPosition($sql);

        $out       = '';
        $index     = 0;      // qual binding
        $quote     = null;   // dentro de '…', "…" ou `…`
        $depth     = 0;      // parênteses depois do VALUES
        $tuplePos  = 0;      // posição dentro da tupla do VALUES
        $length    = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($quote !== null) {
                $out .= $char;
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $out  .= $char;
                continue;
            }

            if ($valuesAt !== null && $i >= $valuesAt) {
                if ($char === '(') {
                    $depth++;
                    if ($depth === 1) {
                        $tuplePos = 0;
                    }
                } elseif ($char === ')') {
                    $depth = max(0, $depth - 1);
                } elseif ($char === ',' && $depth === 1) {
                    $tuplePos++;
                }
            }

            if ($char !== '?' || ! array_key_exists($index, $bindings)) {
                $out .= $char;
                continue;
            }

            $column = ($valuesAt !== null && $i >= $valuesAt && $depth === 1)
                ? ($insertColumns[$tuplePos] ?? null)
                : self::columnBefore(substr($sql, 0, $i));

            $out .= self::value($bindings[$index], $column);
            $index++;
        }

        return self::text($out);
    }

    /**
     * Stack trace SEM argumentos: `#3 app/control/Iam/UserForm.php:227 App\Control\Iam\UserForm->onSave()`.
     *
     * `getTraceAsString()` escreve os argumentos (os 15 primeiros caracteres de
     * cada texto) — e a senha digitada é argumento de quem autentica.
     */
    public static function trace(\Throwable $e, int $limit = 40): string
    {
        $lines = [];
        foreach ($e->getTrace() as $i => $frame) {
            if ($i >= $limit) {
                $lines[] = '#' . $i . ' …';
                break;
            }
            $where = isset($frame['file'])
                ? self::relativePath((string) $frame['file']) . ':' . (int) ($frame['line'] ?? 0)
                : '[internal]';
            $call  = (isset($frame['class']) ? $frame['class'] . ($frame['type'] ?? '::') : '') . ($frame['function'] ?? '') . '()';
            $lines[] = '#' . $i . ' ' . $where . ' ' . $call;
        }

        return implode("\n", $lines);
    }

    /** Caminho relativo à raiz do projeto (o log não precisa da árvore do servidor). */
    public static function relativePath(string $path): string
    {
        try {
            $base = function_exists('base_path') ? rtrim((string) base_path(), '/\\') : '';
        } catch (\Throwable) {
            $base = '';
        }
        if ($base !== '' && str_starts_with($path, $base)) {
            return ltrim(substr($path, strlen($base)), '/\\');
        }

        return $path;
    }

    /**
     * O nome da coluna (ou do índice) é de dado que não se escreve?
     *
     * Mesmo critério do log SQL e do log de requisições, para os três logs
     * esconderem as mesmas colunas.
     */
    public static function isSensitiveColumn(?string $column): bool
    {
        $column = strtolower(trim((string) $column, " \t\"`'[]"));
        if ($column === '') {
            return false;
        }
        if (\Mad\Security\SqlLogMasker::isSecretColumn($column)) {
            return true;
        }
        foreach (self::EXTRA_SENSITIVE as $needle) {
            if (str_contains($column, $needle)) {
                return true;
            }
        }

        return false;
    }

    // ── Internos ────────────────────────────────────────────────────────

    /** Valor de um binding como texto de log. */
    private static function value(mixed $value, ?string $column): string
    {
        if ($column !== null && self::isSensitiveColumn($column)) {
            return self::MASK;
        }
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if ($value instanceof \DateTimeInterface) {
            return "'" . $value->format('Y-m-d H:i:s') . "'";
        }
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if (! is_scalar($value) && ! $value instanceof \Stringable) {
            return '[' . get_debug_type($value) . ']';
        }

        $text = (string) $value;
        // Binário (BLOB) não é texto de log.
        if ($text !== '' && ! mb_check_encoding($text, 'UTF-8')) {
            return '[binário ' . strlen($text) . ' bytes]';
        }
        if (mb_strlen($text) > self::MAX_VALUE) {
            $text = mb_substr($text, 0, self::MAX_VALUE) . '…';
        }

        return "'" . str_replace("'", "''", self::text($text)) . "'";
    }

    /**
     * Colunas de um `insert into t (a, b, c) values …` — null quando não é INSERT
     * com lista de colunas.
     *
     * @return list<string>|null
     */
    private static function insertColumns(string $sql): ?array
    {
        if (! preg_match('/^\s*(?:insert|replace)\b.*?\binto\s+[^\s(]+\s*\(([^)]*)\)\s*values\b/is', $sql, $m)) {
            return null;
        }

        return array_values(array_map(
            static fn (string $c): string => trim($c, " \t\n\r\"`'[]"),
            explode(',', $m[1]),
        ));
    }

    /** Posição logo depois do VALUES de um INSERT. */
    private static function valuesKeywordPosition(string $sql): ?int
    {
        if (preg_match('/\)\s*values\b/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            return $m[0][1] + strlen($m[0][0]);
        }

        return null;
    }

    /**
     * Coluna comparada/atribuída ao `?` que vem logo depois de $before:
     * `"password" = `, `t.token <> `, `lower("email") like `, `"token" in (?, `.
     */
    private static function columnBefore(string $before): ?string
    {
        $tail = substr($before, -200);
        $ident = '[`"\[]?([A-Za-z_][A-Za-z0-9_$]*)[`"\]]?';
        $ops   = '(?:=|<>|!=|<=|>=|<|>|\b(?:not\s+)?i?like\b|\b(?:not\s+)?in\s*\((?:\s*\?\s*,)*)';

        if (preg_match('/' . $ident . '\s*\)*\s*' . $ops . '\s*$/i', $tail, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Troca cada "(Connection: x, SQL: <sql com valores>)" por "(Connection: x,
     * SQL: insert into t …)". O fim do SQL é o ")" que fecha o "(Connection:",
     * contando parênteses fora de aspas — o resto da linha (o contexto do log:
     * usuário, rota, rastro) continua. Sem esse fechamento, corta até o último
     * ")" do texto, como antes (esconde a mais, nunca a menos).
     */
    private static function cutSqlWithValues(string $text): string
    {
        $offset = 0;
        while (preg_match('/\(Connection: [^()\n]*?, SQL: /', $text, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $open  = $m[0][1];
            $start = $open + strlen($m[0][0]);
            $end   = self::sqlEnd($text, $start);
            if ($end === null) {
                $last = strrpos($text, ')');
                if ($last === false || $last < $start) {
                    break;
                }
                $end = $last;
            }

            $replacement = $m[0][0] . self::statementHead(substr($text, $start, $end - $start)) . ')';
            $text   = substr($text, 0, $open) . $replacement . substr($text, $end + 1);
            $offset = $open + strlen($replacement);
        }

        return $text;
    }

    /**
     * Posição do ")" que fecha o "(Connection:" aberto antes de $from. Aspas
     * simples, duplas, crase e a aspa escapada do JSON (`\"`) não contam
     * parênteses. Um fechamento que não termina a mensagem (seguido de mais
     * texto do SQL) cede ao próximo ")" da mesma linha que termina.
     */
    private static function sqlEnd(string $text, int $from): ?int
    {
        $depth = 1;
        $quote = null;
        $n     = strlen($text);
        $close = null;
        for ($i = $from; $i < $n; $i++) {
            $c = $text[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    if ($quote === '\\"' && ($text[$i + 1] ?? '') === '"') {
                        $quote = null;
                    }
                    $i++;
                } elseif ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === '\\' && ($text[$i + 1] ?? '') === '"') {
                $quote = '\\"';
                $i++;
            } elseif ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')' && --$depth === 0) {
                $close = $i;
                break;
            }
        }
        if ($close === null) {
            return null;
        }
        if (self::endsMessage($text, $close + 1)) {
            return $close;
        }
        // Valor sem aspas com ")" (relatório padrão do Laravel): o fim de verdade
        // é o próximo ")" da linha seguido do fim da mensagem.
        for ($i = $close + 1; $i < $n && $text[$i] !== "\n"; $i++) {
            if ($text[$i] === ')' && self::endsMessage($text, $i + 1)) {
                return $i;
            }
        }

        return $close;
    }

    /** O que vem depois do ")" fecha a mensagem: fim, quebra, contexto JSON, " at arquivo", " | causa", aspa do JSON. */
    private static function endsMessage(string $text, int $at): bool
    {
        return (bool) preg_match('/\G(?:\s*$|\r?\n|\\\\[nr]|\s*\{|\s+at\s|\s+@\s|\s*\||\.?"|\.?\\\\"|\.(?:\s|$))/', $text, $m, 0, $at);
    }

    /** `insert into "t"`, `update "t"`, `delete from "t"`, `select …` — sem coluna e sem valor. */
    private static function statementHead(string $sql): string
    {
        $sql = trim($sql);
        if (preg_match('/^\s*((?:insert|replace)\b.*?\binto\s+[^\s(]+|update\s+[^\s(]+|delete\s+from\s+[^\s(]+)/is', $sql, $m)) {
            return $m[1] . ' …';
        }

        return (preg_match('/^\s*([a-z]+)/i', $sql, $m) ? $m[1] : '') . ' …';
    }

    /** O que vem antes do " (Connection: …" que o Laravel anexa. */
    private static function beforeConnectionDetails(string $message): string
    {
        $pos = strpos($message, ' (Connection: ');

        return $pos === false ? $message : substr($message, 0, $pos);
    }
}
