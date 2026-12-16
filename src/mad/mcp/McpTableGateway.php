<?php

namespace Mad\Mcp;

use Illuminate\Support\Facades\DB;
use Mad\Security\ProtectedData;
use Mad\Security\ProtectedDataException;
use PDO;

/**
 * McpTableGateway
 *
 * Acesso generico e PARAMETRIZADO a uma tabela cujo nome so e conhecido em
 * runtime (vem do manifest). Identificadores (tabela/colunas) sao validados
 * por formato e SEMPRE vem do manifest (whitelist confiavel); valores sao
 * bound (PDO prepared). Nunca concatena valor de usuario no SQL.
 *
 * Opera sobre o PDO NATIVO da conexao injetada via on() (DB::connection). Em
 * escritas, o chamador roda dentro de DB::connection($conn)->transaction(): como
 * getPdo() devolve o MESMO PDO da conexao, os statements crus participam da tx.
 *
 * DADO PROTEGIDO (5.96.20): nem um manifest que exponha a tabela de usuarios
 * (ou tokens, sessoes, chaves de pagamento) abre as credenciais para a IA —
 * tabela protegida e coluna de credencial (em coluna, filtro, ordenacao ou
 * escrita) sao recusadas aqui, no unico chokepoint, e o `SELECT *` nunca devolve
 * coluna de credencial. Ver \Mad\Security\ProtectedData.
 *
 * ESTRUTURA DE DADOS (5.401.0, forum #561): entidade sem tabela no banco. Com
 * withSource(SELECT do manifest), as leituras viram `FROM (SELECT …) AS nome`
 * (um SELECT so, conferido contra dado protegido) e as escritas sao recusadas.
 */
// NAO-final: McpScopedGateway estende este gateway p/ injetar o WHERE de
// row-scope no unico chokepoint (buildWhere). Ver McpScopedGateway.
class McpTableGateway
{
    private const OPS = ['=', '!=', '<>', '>', '>=', '<', '<=', 'like', 'ilike', 'in', 'not in', 'is null', 'is not null'];

    /** Conexao alvo (nome em config/database.php), injetada pelo chokepoint. */
    protected ?string $connection = null;

    /**
     * SELECT da estrutura de dados (fórum #561), quando a entidade é uma:
     * as leituras viram `FROM (SELECT …) AS nome` e as escritas são recusadas.
     */
    protected ?string $source = null;

    /**
     * As colunas e os valores da última escrita como foram ao banco (depois
     * do carimbo e das colunas de escopo tiradas): é o que a auditoria grava.
     *
     * @var array<string,mixed>
     */
    protected array $written = [];

    /** @return array<string,mixed> */
    public function written(): array
    {
        return $this->written;
    }

    /** Define a conexao MAD em que o gateway opera. Fluent. */
    public function on(?string $connection): static
    {
        $this->connection = $connection;

        return $this;
    }

    /**
     * Estrutura de dados: a entidade é lida pelo SELECT dela (do manifest),
     * como subconsulta, e não aceita escrita. null = tabela/view de verdade.
     */
    public function withSource(?string $sql): static
    {
        $this->source = $sql !== null && trim($sql) !== '' ? $sql : null;

        return $this;
    }

    protected function pdo(): PDO
    {
        return DB::connection($this->connection)->getPdo();
    }

    /**
     * O que vai depois do FROM nas leituras: a tabela, ou o SELECT da
     * estrutura de dados como subconsulta com o nome dela. O SELECT passa pela
     * mesma conferência de dado protegido da SQL que o assistente escreve
     * (tabela de credencial, catálogo, função de sistema, view que os lê).
     */
    private function from(string $table): string
    {
        $table = self::protectedIdent($table);
        if ($this->source === null) {
            return $table;
        }

        $sql = self::structureSelect($this->source);
        $violation = ProtectedData::sqlViolation($this->connection ?? DB::getDefaultConnection(), $sql, 'mcp');
        if ($violation !== null) {
            throw new ProtectedDataException($violation);
        }

        // quebra de linha antes do `)`: um `-- comentário` no fim do SELECT não engole o fechamento
        return "(\n{$sql}\n) AS " . self::ident($table);
    }

    /**
     * SELECT da estrutura de dados pronto para virar subconsulta: sem o `;`
     * final, um comando só, começando por SELECT ou WITH. Outra coisa é
     * recusada antes de chegar ao banco.
     */
    public static function structureSelect(string $sql): string
    {
        $sql = rtrim(trim($sql), "; \t\r\n");
        $body = (string) preg_replace('/^(?:\s+|--[^\n]*(?:\n|$)|\/\*.*?\*\/)*/s', '', $sql);
        if (! preg_match('/^\(*\s*(?:select|with)\b/i', $body)) {
            throw new \InvalidArgumentException('A estrutura de dados precisa ser uma consulta SELECT.');
        }
        // `;` fora de texto e comentário = mais de um comando. Confere pelas
        // regras do SQL padrão e pelas do MySQL (`\` escapa aspas, `--` só é
        // comentário com espaço depois, `/*! … */` roda): basta uma achar.
        if (self::hasStatementBreak($sql, false) || self::hasStatementBreak($sql, true)) {
            throw new \InvalidArgumentException('A estrutura de dados precisa ser uma consulta SELECT única, sem outro comando depois do ";".');
        }

        return $sql;
    }

    private static function hasStatementBreak(string $sql, bool $mysql): bool
    {
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            if ($c === "'" || $c === '"' || $c === '`') {
                for ($i++; $i < $len && $sql[$i] !== $c; $i++) {
                    if ($mysql && $sql[$i] === '\\') {
                        $i++;
                    }
                }
                if ($i >= $len) {
                    return true; // aspas sem fechar: não dá para provar que é um comando só
                }
                continue;
            }
            if ($c === '-' && ($sql[$i + 1] ?? '') === '-' && (! $mysql || ctype_space($sql[$i + 2] ?? ' '))) {
                $nl = strpos($sql, "\n", $i);
                if ($nl === false) {
                    return false;
                }
                $i = $nl;
                continue;
            }
            if ($c === '/' && ($sql[$i + 1] ?? '') === '*' && ! ($mysql && ($sql[$i + 2] ?? '') === '!')) {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    return true;
                }
                $i = $end + 1;
                continue;
            }
            if ($c === ';') {
                return true;
            }
        }

        return false;
    }

    /** Estrutura de dados é só leitura: nenhuma escrita chega ao banco. */
    private function assertWritable(string $table): void
    {
        if ($this->source !== null) {
            throw new \RuntimeException("\"{$table}\" é uma estrutura de dados, somente leitura: não aceita inclusão, alteração nem exclusão.");
        }
    }

    private static function ident(string $name): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Identificador inválido: {$name}");
        }

        return $name;
    }

    /**
     * SELECT parametrizado.
     *
     * @param array<int,string>                 $columns colunas (whitelist do manifest)
     * @param array<int,array{0:string,1:string,2:mixed}> $filters  [col, op, valor]
     * @param array<int,string>                 $allowedOrder colunas validas p/ ORDER BY
     * @return array<int,array<string,mixed>>
     */
    public function select(
        string $table,
        array $columns,
        array $filters = [],
        ?string $order = null,
        array $allowedOrder = [],
        int $limit = 50,
        int $offset = 0
    ): array {
        $from = $this->from($table);
        foreach ($columns as $c) {
            ProtectedData::assertColumn((string) $c);
        }
        $cols  = $columns === [] ? '*' : implode(', ', array_map([self::class, 'ident'], $columns));

        $sql  = "SELECT {$cols} FROM {$from}";
        [$where, $binds] = $this->buildWhere($filters);
        $sql .= $where;

        $sql .= $this->buildOrder($order, $allowedOrder);

        $limit  = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $sql   .= " LIMIT {$limit} OFFSET {$offset}";

        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($binds);

        // `SELECT *` numa tabela do negocio com coluna de credencial: ela nao sai.
        return ProtectedData::stripSecretColumns($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * Identificador de tabela validado + recusa de tabela protegida. Aceita a
     * tabela de outro schema (`bi.grupo`, como o manifest a nomeia): cada parte
     * validada, no máximo um ponto.
     */
    private static function protectedIdent(string $table): string
    {
        $parts = explode('.', $table);
        if (count($parts) > 2) {
            throw new \InvalidArgumentException("Identificador inválido: {$table}");
        }
        $table = implode('.', array_map([self::class, 'ident'], $parts));
        ProtectedData::assertTable($table);

        return $table;
    }

    /**
     * COUNT parametrizado.
     *
     * @param array<int,array{0:string,1:string,2:mixed}> $filters
     */
    public function count(string $table, array $filters = []): int
    {
        $from = $this->from($table);
        [$where, $binds] = $this->buildWhere($filters);

        $stmt = $this->pdo()->prepare("SELECT COUNT(*) AS c FROM {$from}{$where}");
        $stmt->execute($binds);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return (int) ($row['c'] ?? 0);
    }

    /** Funcoes de agregacao aceitas (lista fechada). */
    private const AGGREGATES = ['sum' => 'SUM', 'avg' => 'AVG', 'min' => 'MIN', 'max' => 'MAX'];

    /**
     * SUM/AVG/MIN/MAX parametrizado de UMA coluna (query salva, forum #553).
     * Mesmo WHERE do count()/select(); o chamador garante coluna exposta.
     *
     * @param array<int,array{0:string,1:string,2:mixed}> $filters
     */
    public function aggregate(string $table, string $fn, string $column, array $filters = []): int|float|string|null
    {
        $sqlFn = self::AGGREGATES[strtolower($fn)] ?? null;
        if ($sqlFn === null) {
            throw new \InvalidArgumentException("Agregação não permitida: {$fn}");
        }
        $from   = $this->from($table);
        $column = self::ident($column);
        ProtectedData::assertColumn($column);
        [$where, $binds] = $this->buildWhere($filters);

        $stmt = $this->pdo()->prepare("SELECT {$sqlFn}({$column}) AS v FROM {$from}{$where}");
        $stmt->execute($binds);
        $value = $stmt->fetch(PDO::FETCH_ASSOC)['v'] ?? null;

        if (is_string($value) && is_numeric($value)) {
            return $value + 0; // pgsql devolve numeric como string
        }

        return $value;
    }

    /**
     * SELECT por chave primaria. Retorna null se nao achar.
     *
     * @param array<int,string> $columns
     * @return array<string,mixed>|null
     */
    public function find(string $table, string $pk, mixed $id, array $columns = []): ?array
    {
        $rows = $this->select($table, $columns, [[$pk, '=', $id]], null, [], 1, 0);

        return $rows[0] ?? null;
    }

    /**
     * INSERT parametrizado. Retorna o id inserido (lastInsertId) quando aplicavel.
     *
     * @param array<string,mixed> $data coluna => valor (colunas do whitelist)
     */
    public function insert(string $table, array $data): string
    {
        $this->assertWritable($table);
        $table = self::protectedIdent($table);
        foreach (array_keys($data) as $c) {
            ProtectedData::assertColumn((string) $c);
        }
        if ($data === []) {
            throw new \InvalidArgumentException('INSERT sem dados.');
        }
        $this->written = $data;

        $cols  = array_map([self::class, 'ident'], array_keys($data));
        $marks = [];
        $binds = [];
        $i = 0;
        foreach ($data as $value) {
            $p = ':p' . $i++;
            $marks[] = $p;
            $binds[$p] = $this->normalize($value);
        }

        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $marks) . ')';
        $this->pdo()->prepare($sql)->execute($binds);

        return $this->pdo()->lastInsertId();
    }

    /**
     * UPDATE por PK. Retorna linhas afetadas.
     *
     * @param array<string,mixed> $data
     */
    public function update(string $table, string $pk, mixed $id, array $data): int
    {
        $this->assertWritable($table);
        $table = self::protectedIdent($table);
        foreach (array_keys($data) as $c) {
            ProtectedData::assertColumn((string) $c);
        }
        unset($data[$pk]);
        $this->written = $data;
        if ($data === []) {
            return 0;
        }

        $sets  = [];
        $binds = [];
        $i = 0;
        foreach ($data as $col => $value) {
            $col = self::ident((string) $col);
            $p = ':p' . $i++;
            $sets[]    = "{$col} = {$p}";
            $binds[$p] = $this->normalize($value);
        }
        $binds[':id'] = $id;

        $sql  = 'UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE ' . self::ident($pk) . ' = :id';
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($binds);

        return $stmt->rowCount();
    }

    /** DELETE por PK. Retorna linhas afetadas. */
    public function delete(string $table, string $pk, mixed $id): int
    {
        $this->assertWritable($table);
        $table = self::protectedIdent($table);
        $sql   = 'DELETE FROM ' . $table . ' WHERE ' . self::ident($pk) . ' = :id';
        $stmt  = $this->pdo()->prepare($sql);
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount();
    }

    /**
     * @param array<int,array{0:string,1:string,2:mixed}> $filters
     * @return array{0:string,1:array<string,mixed>}
     */
    private function buildWhere(array $filters): array
    {
        if ($filters === []) {
            return ['', []];
        }

        $clauses = [];
        $binds   = [];
        $i = 0;
        foreach ($filters as $f) {
            $col = self::ident((string) ($f[0] ?? ''));
            // filtro em coluna de credencial = oraculo (adivinhar o hash por LIKE)
            ProtectedData::assertColumn($col);
            $op  = strtolower(trim((string) ($f[1] ?? '=')));
            $val = $f[2] ?? null;

            if (! in_array($op, self::OPS, true)) {
                throw new \InvalidArgumentException("Operador não permitido: {$op}");
            }

            // IS NULL / IS NOT NULL: sem bind (PDO nao liga `= NULL`). Usado pelo
            // McpScopedGateway p/ reaplicar soft-delete no path raw do agente.
            if ($op === 'is null' || $op === 'is not null') {
                $clauses[] = "{$col} " . strtoupper($op);
                continue;
            }

            if ($op === 'in' || $op === 'not in') {
                $vals = is_array($val) ? array_values($val) : [$val];
                if ($vals === []) {
                    // IN vazio -> condicao falsa/verdadeira segura
                    $clauses[] = $op === 'in' ? '1=0' : '1=1';
                    continue;
                }
                $marks = [];
                foreach ($vals as $v) {
                    $p = ':p' . $i++;
                    $marks[]   = $p;
                    $binds[$p] = $this->normalize($v);
                }
                $clauses[] = "{$col} " . strtoupper($op) . ' (' . implode(', ', $marks) . ')';
                continue;
            }

            $p = ':p' . $i++;
            $clauses[] = $op === 'ilike' ? $this->ilike($col, $p) : "{$col} " . strtoupper($op) . " {$p}";
            $binds[$p] = $this->normalize($val);
        }

        return [' WHERE ' . implode(' AND ', $clauses), $binds];
    }

    /**
     * LIKE sem diferenciar maiusculas (forum #579), a mesma regra da busca do
     * grid (whereLike, 5.92.1): no PostgreSQL o LIKE diferencia, entao ILIKE
     * (com a coluna em texto, para numero e data tambem servirem); nos outros,
     * os dois lados em minusculas, que vale em qualquer collation.
     */
    private function ilike(string $col, string $placeholder): string
    {
        return DB::connection($this->connection)->getDriverName() === 'pgsql'
            ? "{$col}::text ILIKE {$placeholder}"
            : "LOWER({$col}) LIKE LOWER({$placeholder})";
    }

    /** @param array<int,string> $allowed */
    private function buildOrder(?string $order, array $allowed): string
    {
        if (empty($order)) {
            return '';
        }

        // "coluna" ou "coluna asc|desc"
        $parts = preg_split('/\s+/', trim($order));
        $col   = $parts[0] ?? '';
        $dir   = strtolower($parts[1] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        if ($allowed !== [] && ! in_array($col, $allowed, true)) {
            return ''; // ignora order nao-whitelisted (degrada gracioso)
        }
        // ordenar por credencial tambem e oraculo (a posicao revela o valor)
        ProtectedData::assertColumn($col);

        return ' ORDER BY ' . self::ident($col) . ' ' . $dir;
    }

    private function normalize(mixed $value): mixed
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_array($value)) {
            return json_encode($value);
        }

        return $value;
    }
}
