<?php

namespace Mad\Grid;

use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\DB;

/**
 * O que a tela de dentro pode fazer enquanto a linha expansível conta (fórum
 * #659): só ler. Gravação, HTTP, e-mail, notificação, fila, transmissão e
 * arquivo são barrados ANTES de acontecer, e a contagem acaba ali.
 *
 * A recusa fica anotada: o `try/catch` da tela pode engolir a exceção, mas não a
 * decisão.
 *
 * @internal
 */
final class RowCountGuard
{
    /** O motivo com a saída: é o caso comum de quem põe o nome do pai no título. */
    public const READS_EACH_ROW = 'a abertura da tela de dentro busca dados no banco para cada linha; '
        . 'mande o dado pronto nos parâmetros da linha expansível, por exemplo '
        . ':params="[\'cliente_id\' => \'{id}\', \'cliente_nome\' => \'{nome}\']"';

    /** Serviço do Laravel => o que ele faria. */
    private const SERVICES = [
        \Illuminate\Http\Client\Factory::class          => 'chamada HTTP',
        'mail.manager'                                  => 'e-mail',
        'mailer'                                        => 'e-mail',
        \Illuminate\Notifications\ChannelManager::class => 'notificação',
        'queue'                                         => 'fila',
        'queue.connection'                              => 'fila',
        \Illuminate\Bus\Dispatcher::class               => 'fila',
        \Illuminate\Broadcasting\BroadcastManager::class => 'transmissão',
        // Os contratos também: num provedor adiado o apelido só nasce quando ele carrega.
        \Illuminate\Contracts\Mail\Factory::class               => 'e-mail',
        \Illuminate\Contracts\Mail\Mailer::class                => 'e-mail',
        \Illuminate\Contracts\Mail\MailQueue::class             => 'e-mail',
        \Illuminate\Contracts\Notifications\Dispatcher::class   => 'notificação',
        \Illuminate\Contracts\Notifications\Factory::class      => 'notificação',
        \Illuminate\Contracts\Bus\Dispatcher::class             => 'fila',
        \Illuminate\Contracts\Bus\QueueingDispatcher::class     => 'fila',
        \Illuminate\Contracts\Broadcasting\Factory::class       => 'transmissão',
        \Illuminate\Contracts\Broadcasting\Broadcaster::class   => 'transmissão',
        'filesystem'                                    => 'arquivo',
        'filesystem.disk'                               => 'arquivo',
        'filesystem.cloud'                              => 'arquivo',
        \Illuminate\Process\Factory::class              => 'processo',
    ];

    /** O mesmo, visto pelo evento que o Laravel avisa antes de agir (serviço guardado antes da contagem). */
    private const EVENTS = [
        \Illuminate\Http\Client\Events\RequestSending::class          => 'chamada HTTP',
        \Illuminate\Mail\Events\MessageSending::class                 => 'e-mail',
        \Illuminate\Notifications\Events\NotificationSending::class   => 'notificação',
        \Illuminate\Queue\Events\JobQueueing::class                   => 'fila',
        \Illuminate\Queue\Events\JobProcessing::class                 => 'fila',
    ];

    /**
     * Funções e construções que uma consulta de leitura usa. Lista do que pode:
     * função do banco que não está aqui (uma `function` do app pode gravar)
     * encerra a contagem.
     */
    private const SQL_CALLS = [
        // Construções que o SQL escreve antes de "(".
        'select', 'from', 'join', 'on', 'where', 'and', 'or', 'not', 'in', 'exists', 'as', 'by', 'having', 'union', 'all',
        'any', 'some', 'except', 'intersect', 'distinct', 'when', 'then', 'else', 'case', 'between', 'like', 'ilike', 'is',
        'over', 'filter', 'using', 'values', 'with', 'recursive', 'materialized', 'lateral', 'limit', 'offset', 'group',
        'order', 'within', 'partition', 'interval', 'against', 'escape', 'end',
        // Tipos: `cast(a as varchar(10))`.
        'char', 'varchar', 'nvarchar', 'character', 'decimal', 'numeric', 'binary', 'varying', 'signed', 'unsigned',
        'timestamp', 'time', 'datetime', 'float',
        // Agregação e janela.
        'count', 'sum', 'avg', 'min', 'max', 'total', 'group_concat', 'string_agg', 'array_agg', 'json_agg', 'jsonb_agg',
        'bool_or', 'bool_and', 'row_number', 'rank', 'dense_rank', 'lag', 'lead', 'first_value', 'last_value', 'ntile',
        'json_arrayagg', 'json_objectagg', 'json_object_agg', 'jsonb_object_agg',
        // Valor, texto, número.
        'coalesce', 'ifnull', 'nullif', 'if', 'iif', 'greatest', 'least', 'cast', 'convert', 'collate', 'lower', 'upper',
        'trim', 'ltrim', 'rtrim', 'btrim', 'replace', 'substr', 'substring', 'left', 'right', 'concat', 'concat_ws', 'length',
        'char_length', 'character_length', 'octet_length', 'position', 'strpos', 'instr', 'locate', 'lpad', 'rpad', 'reverse',
        'regexp_replace', 'regexp_like', 'regexp_matches', 'split_part', 'translate', 'unaccent', 'format', 'to_char',
        'to_number', 'to_date', 'to_timestamp', 'abs', 'round', 'ceil', 'ceiling', 'floor', 'mod', 'power', 'sqrt', 'sign',
        'md5', 'typeof', 'array', 'array_to_string', 'array_length', 'unnest', 'generate_series', 'similarity', 'match',
        'find_in_set', 'field', 'printf', 'glob', 'hex',
        // Data.
        'now', 'date', 'date_trunc', 'date_part', 'date_format', 'date_add', 'date_sub', 'datediff', 'timestampdiff',
        'extract', 'year', 'month', 'day', 'week', 'weekday', 'dayofweek', 'dayofmonth', 'dayofyear', 'last_day', 'hour',
        'minute', 'second', 'quarter', 'curdate', 'current_date', 'current_timestamp', 'str_to_date', 'strftime', 'julianday',
        'unixepoch', 'age', 'make_date', 'from_unixtime', 'unix_timestamp', 'timezone', 'convert_tz',
        // JSON.
        'json_extract', 'json_unquote', 'json_contains', 'json_contains_path', 'json_length', 'json_each', 'json_valid',
        'json_type', 'json_array_length', 'jsonb_array_length', 'json_array_elements', 'jsonb_array_elements',
        'json_array_elements_text', 'jsonb_array_elements_text', 'json_object', 'json_array', 'json_build_object',
        'jsonb_build_object', 'json_quote', 'row_to_json', 'to_json', 'to_jsonb', 'json_overlaps',
        // Geografia (só cálculo).
        'st_distance', 'st_distance_sphere', 'st_x', 'st_y', 'st_contains', 'st_within', 'st_dwithin', 'st_makepoint',
        'st_setsrid', 'point', 'acos', 'cos', 'sin', 'radians', 'atan2', 'asin', 'pi',
        // Leitura da estrutura do banco, feita pelo Laravel e pelo framework.
        'database', 'schema', 'current_schema', 'current_schemas', 'current_database', 'pg_get_expr', 'pg_get_constraintdef',
        'format_type', 'col_description', 'obj_description', 'pg_table_is_visible', 'to_regclass', 'pg_get_indexdef',
        'pg_get_serial_sequence', 'pg_total_relation_size', 'pg_relation_size', 'pg_size_pretty', 'array_position', 'version',
        'pragma_table_info', 'pragma_table_xinfo', 'pragma_table_list', 'pragma_index_list', 'pragma_index_info',
        'pragma_foreign_key_list', 'pragma_compile_options',
    ];

    private const PRAGMAS = [
        'table_info', 'table_xinfo', 'table_list', 'index_list', 'index_info', 'index_xinfo', 'foreign_key_list',
        'compile_options', 'database_list',
    ];

    private static ?self $on = null;

    /** @var \WeakMap<Connection, true>|null conexões que já avisam antes de executar */
    private static ?\WeakMap $watched = null;

    /** @var \WeakMap<object, true>|null dispatchers que já avisam */
    private static ?\WeakMap $listening = null;

    public ?RowCountRefused $refused = null;

    /** Só a primeira linha pode consultar: da segunda em diante seria uma consulta por linha. */
    public bool $mayRead = true;

    /** @var (\Closure(Connection): void)|null quem quer saber da conexão que a tela abriu */
    public ?\Closure $established = null;

    private bool $inCache = false;

    public static function start(): self
    {
        self::$watched   ??= new \WeakMap();
        self::$listening ??= new \WeakMap();

        return self::$on = new self();
    }

    public function stop(): void
    {
        self::$on = null;
    }

    /** Anota a recusa e a lança. */
    public function refuse(string $rule, bool $lasting = false): never
    {
        $this->refused ??= new RowCountRefused($rule, $lasting);

        throw $this->refused;
    }

    /** Leitura do cache do app: apagar a chave vencida é o próprio cache, não a tela. */
    public static function readingCache(\Closure $read): mixed
    {
        if (self::$on === null) {
            return $read();
        }
        self::$on->inCache = true;
        try {
            return $read();
        } finally {
            if (self::$on !== null) {
                self::$on->inCache = false;
            }
        }
    }

    /** As conexões abertas passam a perguntar antes de executar. */
    public function watchConnections(Container $app): void
    {
        foreach (DB::getConnections() as $conn) {
            self::watch($conn);
        }
        $events = $app->make('events');
        if (isset(self::$listening[$events])) {
            return;
        }
        self::$listening[$events] = true;
        $events->listen(ConnectionEstablished::class, static function (ConnectionEstablished $e): void {
            if (self::$on !== null) {
                self::watch($e->connection);
                (self::$on->established ?? static fn () => null)($e->connection);
            }
        });
        foreach (self::EVENTS as $event => $what) {
            $events->listen($event, static function () use ($what): void {
                self::$on?->refuse($what, true);
            });
        }
    }

    /** No app isolado, pedir um destes serviços já é a tentativa. */
    public function blockServices(Container $box): void
    {
        if ($box instanceof \Illuminate\Foundation\Application) {
            // Serviço de provedor adiado: o provedor carregaria por cima do bloqueio.
            $box->setDeferredServices(array_diff_key($box->getDeferredServices(), self::SERVICES));
        }
        foreach (self::SERVICES as $service => $what) {
            $box->bind($service, function () use ($what): never {
                $this->refuse($what, true);
            });
        }
    }

    private static function watch(Connection $conn): void
    {
        if (isset(self::$watched[$conn])) {
            return;
        }
        self::$watched[$conn] = true;
        $conn->beforeExecuting(static function (string $sql): void {
            self::$on?->query($sql);
        });
    }

    private function query(string $sql): void
    {
        if ($this->inCache && preg_match('/^\s*delete\s+from\s/i', $sql)) {
            return;
        }
        $why = self::whyNotReadOnly($sql);
        if ($why !== null) {
            $this->refuse($why, $why === 'gravação no banco');
        }
        if (!$this->mayRead) {
            $this->refuse(self::READS_EACH_ROW);
        }
    }

    public static function isReadOnly(string $sql): bool
    {
        return self::whyNotReadOnly($sql) === null;
    }

    private static function whyNotReadOnly(string $sql): ?string
    {
        // Comentário que o MySQL executa e texto entre cifrões do PostgreSQL:
        // não há leitura do Laravel que use, e esconderiam o comando.
        if (str_contains($sql, '/*!') || preg_match('/\$\w*\$/', $sql)) {
            return 'gravação no banco';
        }
        // Barra invertida escapa a aspa no MySQL e não no PostgreSQL: vale a
        // leitura mais severa das duas.
        return self::inspect($sql, '\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"')
            ?? self::inspect($sql, '\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"');
    }

    private static function inspect(string $sql, string $quoted): ?string
    {
        $sql = preg_replace_callback(
            '~' . $quoted . '|`(?:[^`]|``)*`~s',
            // Identificador entre aspas seguido de "(" é chamada de função com
            // o nome escondido: deixa um nome que não está na lista.
            static fn (array $m): string => $m[0][0] === "'" ? "''" : ' quoted_name ',
            $sql
        );
        if (!is_string($sql) || preg_match('/[\'"`]/', str_replace("''", '', $sql))) {
            return 'gravação no banco';   // aspa sem par: não dá para saber onde o texto acaba
        }
        // Onde o comentário acaba depende do banco: com ele não dá para afirmar.
        if (preg_match('~--|\#|/\*~', $sql)) {
            return 'comentário na consulta';
        }
        $sql = strtolower(trim(rtrim(trim($sql), ';')));

        if (preg_match('/^pragma\s+(?:\w+\s*\.\s*)?(?:quoted_name\s*\.\s*)?(\w+)\s*(?:\([^()=]*\))?$/', $sql, $m)) {
            return in_array($m[1], self::PRAGMAS, true) ? null : 'gravação no banco';
        }
        // `select @x := 2` muda uma variável da conexão no MySQL.
        if (str_contains($sql, ';') || str_contains($sql, ':=') || !preg_match('/^[\s(]*(?:select|with|show)\b/', $sql)
            || preg_match('/\b(?:insert|update|delete|merge|truncate|drop|alter|create|grant|revoke|call|do|execute|into|lock|handler|load|copy|vacuum|analyze|set|begin|commit|rollback|savepoint|share|nextval|setval)\b/', $sql)) {
            return 'gravação no banco';
        }
        // Fora das aspas, letra acentuada e `$` fazem parte do nome no banco e não
        // na expressão abaixo, que leria só o fim dele. E `app.count(` é a função
        // de um esquema, não a do banco.
        if (preg_match('/[^\x00-\x7F]/', $sql)) {
            return 'função do banco não reconhecida';
        }
        $sql = str_replace('pg_catalog.', '', (string) preg_replace('/\s*\.\s*/', '.', $sql));
        preg_match_all('/([\w.$@#]+)\s*\(/', $sql, $calls);
        $unknown = array_diff($calls[1], self::SQL_CALLS);
        // `insert into t (a)` já saiu acima; aqui `with t (a) as (...)` e
        // `join t (...)` de tabela sem aspas caem como desconhecido: sem número.
        $unknown = array_filter($unknown, static fn (string $f): bool => !ctype_digit($f));

        return $unknown === [] ? null : 'função do banco não reconhecida';
    }
}
