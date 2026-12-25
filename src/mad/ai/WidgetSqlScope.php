<?php

namespace Mad\Ai;

use Illuminate\Support\Facades\DB;
use Mad\Database\DataScope;
use Mad\Mcp\McpAccess;
use Mad\Security\ProtectedData;

/**
 * WidgetSqlScope — a SQL que o modelo escreve (preview/save_widget, query_db e
 * a re-execução dos widgets salvos) obedece às MESMAS regras das tools do MCP:
 * só tabelas concedidas ao perfil do usuário, só as colunas expostas (PII
 * mascarada) e só as linhas do escopo dele. Ver {@see McpAccess}.
 *
 * Até o 5.96.21 a SQL ignorava o manifest: qualquer usuário lia qualquer
 * tabela do banco que não fosse de credencial — clientes num perfil sem a tela
 * de clientes, as linhas de outro dono, a coluna que o manifest escondeu.
 *
 * Como, sem parser de SQL: toda relação (tabela/view) da conexão que a SQL
 * cita ganha uma CTE COM O MESMO NOME na frente da consulta —
 *
 *   WITH "ordem_servico" AS (SELECT <expostas>, <pii mascarada>
 *                            FROM "main"."ordem_servico" WHERE <escopo>),
 *        "cliente"       AS (SELECT * FROM "main"."cliente" WHERE 1=0)
 *   SELECT * FROM ( <SQL do modelo> ) __mad_w LIMIT n
 *
 * O nome não qualificado resolve na CTE antes da tabela (SQLite, Postgres e
 * MySQL 8), então qualquer forma de citá-la — maiúscula, "aspas", 'literal',
 * subconsulta, UNION, CTE do próprio modelo — lê a versão filtrada. O único
 * caminho que pularia a CTE é o nome QUALIFICADO (`main.x`, `public.x`,
 * `outrobanco.x`): o de uma relação conhecida é trocado pelo nome da CTE dela
 * antes de tudo (`bi.grupo` → `bi__grupo`, `public.grupo` → `grupo`), e o que
 * sobrar qualificado depois disso é recusado.
 *
 * Tabela em outro schema (PostgreSQL): o modelo escreve `bi.grupo`, como o
 * db_schema lista, ou o nome puro. O nome puro é o do schema padrão (o
 * search_path, como no Postgres); sem ele, vale a única tabela com esse nome;
 * em mais de um schema, sem a do padrão, a consulta é recusada pedindo o nome
 * com o schema. A permissão e as colunas são as da chave do manifest
 * (`bi.grupo`; `grupo` no schema padrão).
 *
 *  - Relação SEM concessão logo depois de FROM/JOIN → recusa amigável
 *    ("Você não tem acesso a cliente."), que o modelo repassa.
 *  - Relação sem concessão citada em outro ponto (vírgula de junção, apelido,
 *    coluna homônima) → CTE vazia: se era leitura disfarçada, não sai linha;
 *    se era só um nome, nada muda. A detecção de FROM/JOIN é para a mensagem
 *    honesta; a CTE vazia é a garantia.
 *  - Relação concedida → só as colunas expostas (coluna escondida não existe:
 *    `SELECT *` devolve as expostas, citar a escondida dá erro e não há
 *    oráculo por WHERE); PII vira '***' dentro da CTE, então nenhum apelido,
 *    função, WHERE ou GROUP BY a revela.
 *  - View só se o próprio manifest a expõe e concede; com Multi-unidade/pool
 *    ligado ela precisa ter a coluna de escopo (não dá para filtrar por
 *    dentro dela).
 *
 * Os valores do escopo são ids inteiros do contexto do token — nunca da SQL.
 */
final class WidgetSqlScope
{
    /**
     * @return array{ok: bool, error?: string, with?: string, sql?: string}
     *         with = prefixo "WITH … " (vazio quando a SQL não cita relação)
     *         sql  = a SQL do modelo a executar, com `schema.nome` trocado
     *                pelo nome da CTE
     */
    public static function plan(string $db, string $sql, ?McpAccess $access = null): array
    {
        $access ??= McpAccess::current();

        $rel = self::relations($db);
        if ($rel === null) {
            return ['ok' => false, 'error' => 'Não foi possível conferir as tabelas da consulta contra as permissões do seu perfil.'];
        }

        // `bi.grupo` / `public.grupo` → nome da CTE da relação; o que continuar
        // qualificado não é relação conhecida e pularia a CTE.
        $wrap = self::wrapper($db);
        $sql  = self::unqualify($sql, $rel, $wrap);
        if (($q = self::qualifiedReference($db, $sql)) !== null) {
            return ['ok' => false, 'error' => "A consulta cita \"{$q}\", que não é uma tabela que o assistente possa ler. Escreva o nome da tabela como o db_schema mostra."];
        }

        $mentioned = [];
        $ambiguous = [];
        // Diretório de usuários (id, nome): relação virtual, só quando o banco
        // não tem uma tabela de verdade com esse nome — ver UserDirectory.
        $users = false;
        foreach (ProtectedData::mentionedNames($sql) as $tok) {
            if (isset($rel['alias'][$tok])) {
                foreach ($rel['alias'][$tok] as $info) {
                    $mentioned[$info['alias']] = $info;
                }
            } elseif (isset($rel['ambiguous'][$tok])) {
                $ambiguous[$tok] = $rel['ambiguous'][$tok];
            } elseif ($tok === UserDirectory::TABLE) {
                $users = true;
            }
        }

        // Nome fora do padrão simples: a leitura por palavras não o acha
        // inteiro. Basta o texto conter o nome para a relação ganhar a CTE; se
        // era outra coisa (um texto, um apelido), a CTE fica sem uso.
        if ($rel['other'] !== []) {
            $folded = ProtectedData::foldName($sql);
            foreach ($rel['other'] as $key) {
                if (! ProtectedData::containsName($folded, $key)) {
                    continue;
                }
                foreach ($rel['alias'][$key] ?? [] as $info) {
                    $mentioned[$info['alias']] = $info;
                }
                if (isset($rel['ambiguous'][$key])) {
                    $ambiguous[$key] = $rel['ambiguous'][$key];
                }
            }
        }

        $targets = self::fromJoinTargets($sql);
        foreach ($targets as $target) {
            $infos = $rel['alias'][$target] ?? [];
            if ($infos !== [] && array_filter($infos, static fn (array $i): bool => self::granted($access, $i)) === []) {
                return ['ok' => false, 'error' => self::deniedMessage($infos[0]['key'])];
            }
            if (isset($rel['ambiguous'][$target])) {
                return ['ok' => false, 'error' => self::ambiguousMessage($rel['ambiguous'][$target])];
            }
        }

        if ($mentioned === [] && $ambiguous === [] && ! $users) {
            return ['ok' => true, 'with' => '', 'sql' => $sql];
        }

        $ctes = $users ? [UserDirectory::cte($db)] : [];
        foreach ($mentioned as $info) {
            $qualified = self::wrappedReference($wrap, $info);
            $alias     = $wrap($info['alias']);
            $empty     = "{$alias} AS (SELECT * FROM {$qualified} WHERE 1=0)";
            $target    = in_array(ProtectedData::foldName($info['alias']), $targets, true);
            // achada só como texto contido: nunca recusa a consulta
            $loose     = ! $target && ! ProtectedData::isPlainName($info['alias']);

            if (! self::granted($access, $info)) {
                $ctes[] = $empty;
                continue;
            }
            // Pelo apelido (`bi__v`) ou só no texto, a view não passou pela
            // conferência do ProtectedData.
            if ($info['view'] && ProtectedData::viewReadsProtected($db, $info['name'])) {
                if ($target) {
                    return ['ok' => false, 'error' => "A view {$info['key']} lê dados protegidos do sistema, e o assistente não pode consultá-la."];
                }
                $ctes[] = $empty;
                continue;
            }

            $body = self::grantedBody($db, $access, $info, $qualified);
            if (! $body['ok']) {
                if ($loose) {
                    $ctes[] = $empty;
                    continue;
                }

                return ['ok' => false, 'error' => $body['error']];
            }
            $ctes[] = "{$alias} AS ({$body['sql']})";
        }
        // Nome puro de mais de um schema citado fora de FROM/JOIN: CTE vazia
        // (o SQLite resolveria o nome puro num banco anexado), uma por escrita.
        $driver = DB::connection($db)->getDriverName();
        foreach ($ambiguous as $candidates) {
            $written = [];
            foreach ($candidates as $c) {
                $written[self::spelling($driver, $c['name'])] ??= $wrap($c['name']) . ' AS (SELECT * FROM '
                    . self::wrappedReference($wrap, $c) . ' WHERE 1=0)';
            }
            array_push($ctes, ...array_values($written));
        }

        return ['ok' => true, 'with' => 'WITH ' . implode(', ', $ctes) . ' ', 'sql' => $sql];
    }

    /**
     * Nome puro que existe em mais de um schema, nenhum deles o padrão.
     *
     * @param list<array{name: string, schema: string}> $candidates
     */
    private static function ambiguousMessage(array $candidates): string
    {
        $name    = $candidates[0]['name'];
        $schemas = array_map(static fn (array $c): string => $c['schema'], $candidates);

        return "A tabela {$name} existe em mais de um schema (" . implode(', ', $schemas) . '): escreva o nome com o schema, como '
            . $schemas[0] . '.' . $name . '.';
    }

    /** `schema.nome` da relação (só o nome quando o banco não informa schema). */
    private static function reference(array $info): string
    {
        return ($info['schema'] !== '' ? $info['schema'] . '.' : '') . $info['name'];
    }

    /**
     * O nome como o banco o distingue de outro: o SQLite ignora a maiúscula das
     * letras sem acento; nos demais, cada escrita é um nome.
     */
    private static function spelling(string $driver, string $name): string
    {
        return $driver === 'sqlite' ? strtolower($name) : $name;
    }

    /** @return \Closure(string): string nome inteiro entre as aspas do banco */
    private static function wrapper(string $db): \Closure
    {
        $q = in_array(DB::connection($db)->getDriverName(), ['mysql', 'mariadb'], true) ? '`' : '"';

        return static fn (string $name): string => $q . str_replace($q, $q . $q, $name) . $q;
    }

    /** `"schema"."nome"`: cada parte entre as suas aspas. */
    private static function wrappedReference(\Closure $wrap, array $info): string
    {
        return ($info['schema'] !== '' ? $wrap($info['schema']) . '.' : '') . $wrap($info['name']);
    }

    /**
     * Concedida ao perfil. Com outra relação de nome igual a menos da
     * maiúscula, só vale a que o manifest nomeia.
     */
    private static function granted(McpAccess $access, array $info): bool
    {
        return $access->canRead($info['key'])
            && (! $info['twin'] || ($access->readableTables()[strtolower($info['key'])] ?? null) === $info['key']);
    }

    /**
     * Troca `schema.nome` de relação conhecida (com ou sem "aspas", `crase`,
     * [colchetes]) pelo nome da CTE dela. Literal entre aspas simples fica
     * intacto: um `'bi.grupo'` dentro dele continua qualificado e é recusado.
     *
     * @param array{alias: array<string, list<array<string, mixed>>>, qualified: array<string, array<string, string>>} $rel
     * @param \Closure(string): string $wrap aspas do banco no nome da CTE
     */
    private static function unqualify(string $sql, array $rel, \Closure $wrap): string
    {
        if ($rel['qualified'] === []) {
            return $sql;
        }

        $seg   = '((?:"(?:[^"]|"")+"|`(?:[^`]|``)+`|\[[^\]]+\]|[A-Za-z0-9_$\x80-\xff]+))';
        $re    = '/(?<![\w$."`\]\x80-\xff])' . $seg . '\s*\.\s*' . $seg . '/';
        $parts = preg_split("/('(?:[^'\\\\]|\\\\.|'')*')/", $sql, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$sql];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue; // literal
            }
            $parts[$i] = (string) preg_replace_callback($re, static function (array $m) use ($rel, $wrap): string {
                $written = self::unquote($m[1]) . '.' . self::unquote($m[2]);
                $found   = $rel['qualified'][ProtectedData::foldName($written)] ?? [];
                // mais de uma a menos da maiúscula: a escrita igual; sem aspas,
                // a de minúsculas; senão fica qualificada e é recusada
                $alias   = count($found) === 1 ? reset($found)
                    : ($found[$written] ?? ($m[2][0] !== '"' ? ($found[strtolower($written)] ?? null) : null));

                return $alias !== null ? $wrap((string) $alias) : $m[0];
            }, $part);
        }

        return implode('', $parts);
    }

    /** Nome como está no banco: sem as aspas de fora e com as de dentro simples. */
    private static function unquote(string $written): string
    {
        $q = $written[0] ?? '';
        if (! in_array($q, ['"', '`', '[', "'"], true) || strlen($written) < 2) {
            return $written;
        }
        $name = substr($written, 1, -1);

        return $q === '[' ? $name : str_replace($q . $q, $q, $name);
    }

    /**
     * Recusa — a MESMA frase vai ao modelo (que a repete, pela regra do prompt
     * em {@see SystemPromptAssembler}) e à tela "Meus Dashboards" (widget de
     * painel compartilhado): por isso é só a frase para o usuário.
     */
    public static function deniedMessage(string $table): string
    {
        return "Você não tem acesso a {$table}.";
    }

    /**
     * SELECT da CTE de uma relação concedida: colunas expostas (PII mascarada)
     * + filtros de linha.
     *
     * @param  array{name: string, schema: string, view: bool, key: string, alias: string} $info
     * @return array{ok: bool, sql?: string, error?: string}
     */
    private static function grantedBody(string $db, McpAccess $access, array $info, string $qualified): array
    {
        $name    = $info['key'];
        $grammar = DB::connection($db)->getQueryGrammar();
        $real    = self::columnsOf($db, self::reference($info));
        if ($real === null) {
            return ['ok' => false, 'error' => "Não foi possível conferir as colunas de {$name}."];
        }

        $select = [];
        $seen   = [];
        foreach ($access->columns($name) as $f) {
            $col = (string) $f['name'];
            // manifest desatualizado (coluna que não existe mais): fica de fora
            if (! in_array(strtolower($col), $real, true) || isset($seen[strtolower($col)])) {
                continue;
            }
            $seen[strtolower($col)] = true;
            $w = $grammar->wrap($col);
            $select[] = ! empty($f['pii'])
                ? "CASE WHEN {$w} IS NULL THEN NULL ELSE '***' END AS {$w}"
                : $w;
        }
        if ($select === []) {
            return ['ok' => false, 'error' => self::deniedMessage($name)];
        }

        $rows = $access->rowFilters($db, $name);
        if (! $rows['ok']) {
            // o motivo é técnico (plano do row-scope): log, não tela
            error_log("[WidgetSqlScope] escopo de linha negado em {$name}: " . ($rows['reason'] ?? '?'));

            return ['ok' => false, 'error' => "Você não tem acesso aos registros de {$name}."];
        }

        // View concedida com Multi-unidade/pool: sem a coluna de escopo não há
        // como filtrar por dentro dela.
        if ($info['view']) {
            if ((DataScope::unitScopeActive() && ! in_array('unit_id', $real, true))
                || (DataScope::tenantScopeActive() && ! in_array('tenant_id', $real, true))) {
                return ['ok' => false, 'error' => "A view {$name} não traz a coluna de unidade/empresa e não pode ser filtrada para o seu acesso."];
            }
        }

        $where = [];
        foreach ($rows['filters'] ?? [] as [$col, $op, $val]) {
            $col = strtolower((string) $col);
            if (! in_array($col, $real, true)) {
                // soft delete declarado numa coluna que a tabela não tem: sem filtro
                if ($op === 'is null') {
                    continue;
                }

                return ['ok' => false, 'error' => "Não foi possível aplicar o seu escopo em {$name}."];
            }
            $w = $grammar->wrap($col);
            if ($op === 'is null') {
                $where[] = "{$w} IS NULL";
                if (! isset($seen[$col])) {
                    // o modelo escreve "deleted_at IS NULL": a coluna existe na CTE
                    $select[] = "NULL AS {$w}";
                    $seen[$col] = true;
                }
                continue;
            }
            if ($op !== 'in') {
                return ['ok' => false, 'error' => "Não foi possível aplicar o seu escopo em {$name}."];
            }
            $ids = [];
            foreach ((array) $val as $v) {
                if (! is_int($v) && ! (is_string($v) && preg_match('/^-?\d+$/', $v))) {
                    return ['ok' => false, 'error' => "Não foi possível aplicar o seu escopo em {$name}."];
                }
                $ids[] = (int) $v;
            }
            $where[] = $ids === [] ? '1=0' : "{$w} IN (" . implode(', ', $ids) . ')';
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $qualified
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '');

        return ['ok' => true, 'sql' => $sql];
    }

    /**
     * Relações citadas logo depois de FROM/JOIN (último segmento, sem aspas,
     * na forma de {@see ProtectedData::foldName()}). Só para a mensagem — a
     * garantia é a CTE vazia.
     *
     * @return list<string>
     */
    public static function fromJoinTargets(string $sql): array
    {
        // número sozinho (`substring(x from 2)`) não é nome
        $id = '(?:`(?:[^`]|``)+`|"(?:[^"]|"")+"|\[[^\]]+\]|\'(?:[^\']|\'\')+\'|(?!\d+(?![\w$\x80-\xff]))[A-Za-z0-9_$\x80-\xff]+)';
        $re = '/\b(?:from|join)\s+(?:(?:only|lateral)\s+)?(' . $id . '(?:\s*\.\s*' . $id . ')*)/i';
        if (! preg_match_all($re, $sql, $m)) {
            return [];
        }

        $out = [];
        foreach ($m[1] as $ref) {
            preg_match_all('/' . $id . '/', $ref, $parts);
            $last = ProtectedData::foldName(trim(self::unquote((string) (end($parts[0]) ?: ''))));
            if ($last !== '') {
                $out[$last] = true;
            }
        }

        return array_map('strval', array_keys($out));
    }

    /**
     * Primeiro `<esquema/banco>.<nome>` que a SQL escreve, ou null. Qualificar
     * pula a CTE de mesmo nome (e, no MySQL, alcança outro banco do servidor).
     */
    private static function qualifiedReference(string $db, string $sql): ?string
    {
        $folded = ProtectedData::foldName($sql);
        foreach (self::schemas($db) as $schema) {
            $name = implode('|', array_map(static fn (string $f): string => preg_quote($f, '/'), ProtectedData::writtenForms($schema)));
            // 63 bytes ou mais: o banco corta ali o que vier depois
            $tail = strlen($schema) >= 63 ? '[^`"\]\s.]*' : '';
            $re   = '/(?<![\w$])[`"\[\']?(?:' . $name . ')' . $tail . '[`"\]\']?\s*\.\s*'
                . '(`[^`]+`?|"[^"]+"?|\[[^\]]+\]?|\'[^\']+\'?|\d*[a-z_$\x80-\xff][\w$\x80-\xff]*)/';
            if (preg_match($re, $folded, $m)) {
                return $schema . '.' . trim($m[1], "`\"'[]");
            }
        }

        return null;
    }

    /** @return list<string> esquemas/bancos visíveis na conexão (+ temp do SQLite) */
    private static function schemas(string $db): array
    {
        return DataScope::memo('widget_sql.schemas', $db, static function () use ($db): array {
            $out = [];
            try {
                $conn = DB::connection($db);
                foreach ($conn->getSchemaBuilder()->getSchemas() as $s) {
                    $out[ProtectedData::foldName((string) ($s['name'] ?? ''))] = true;
                }
                if ($conn->getDriverName() === 'sqlite') {
                    $out['main'] = true;
                    $out['temp'] = true;
                }
            } catch (\Throwable $e) {
                error_log('[WidgetSqlScope] esquemas de ' . $db . ' ilegíveis: ' . $e->getMessage());
            }
            unset($out['']);

            return array_map('strval', array_keys($out));
        });
    }

    /**
     * Tabelas e views da conexão (memo por request):
     *   - alias:     nome da CTE em {@see ProtectedData::foldName()} → relações
     *                (mais de uma só quando diferem na maiúscula). O nome puro
     *                fica com a do schema padrão (ou com a única que tem esse
     *                nome); as outras ganham `schema__nome`.
     *   - qualified: `schema.nome` na mesma forma → [`schema.nome` exato → nome
     *                da CTE] (o que o {@see unqualify()} escreve no lugar).
     *   - ambiguous: nome puro sem dono → as relações dos schemas que o têm.
     *   - other:     as chaves de alias/ambiguous fora do padrão simples.
     * `key` é a chave da relação no manifest/permissão: `bi.grupo`, ou só
     * `grupo` no schema padrão.
     *
     * @return array{alias: array<string, list<array{name: string, schema: string, view: bool, key: string, alias: string, twin: bool}>>, qualified: array<string, array<string, string>>, ambiguous: array<string, list<array{name: string, schema: string, view: bool}>>, other: list<string>}|null
     */
    private static function relations(string $db): ?array
    {
        return DataScope::memo('widget_sql.scope_relations', $db, static function () use ($db): ?array {
            try {
                $conn   = DB::connection($db);
                $schema = $conn->getSchemaBuilder();
                $all    = [];
                foreach ($schema->getTables() as $t) {
                    $all[] = ['name' => (string) $t['name'], 'schema' => (string) ($t['schema'] ?? ''), 'view' => false];
                }
                foreach ($schema->getViews() as $v) {
                    $all[] = ['name' => (string) $v['name'], 'schema' => (string) ($v['schema'] ?? ''), 'view' => true];
                }

                $defaults = array_map('strtolower', (array) ($schema->getCurrentSchemaListing() ?? []));
                if ($conn->getDriverName() === 'pgsql' && ! in_array('public', $defaults, true)) {
                    $defaults[] = 'public';
                }

                return self::indexRelations($all, $defaults, $conn->getDriverName());
            } catch (\Throwable $e) {
                error_log('[WidgetSqlScope] introspecção de ' . $db . ' falhou: ' . $e->getMessage());

                return null;
            }
        });
    }

    /**
     * @param list<array{name: string, schema: string, view: bool}> $all
     * @param list<string> $defaults schemas do search_path, em ordem (minúsculas)
     */
    private static function indexRelations(array $all, array $defaults, string $driver): array
    {
        $byName = [];
        foreach ($all as $r) {
            $byName[ProtectedData::foldName($r['name'])][] = $r;
        }

        $out = ['alias' => [], 'qualified' => [], 'ambiguous' => [], 'other' => []];
        $other = []; // relações de outro schema com outra escrita do nome puro
        $own = []; // relações que ficam com o nome puro
        foreach ($byName as $lname => $list) {
            $rank = static function (array $r) use ($defaults): int {
                $i = array_search(strtolower($r['schema']), $defaults, true);

                return $r['schema'] === '' ? -1 : ($i === false ? PHP_INT_MAX : (int) $i);
            };
            usort($list, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));
            $first = array_values(array_filter($list, static fn (array $r): bool => $r['schema'] === $list[0]['schema']));
            if (count($first) === count($list) || $rank($list[0]) !== PHP_INT_MAX) {
                $own[$lname] = $first;
                // Outra escrita do nome, em outro schema: o banco chega a ela
                // pelo nome puro, então ela também precisa da CTE. No MySQL o
                // nome puro nunca sai do banco da conexão.
                if (! in_array($driver, ['mysql', 'mariadb'], true)) {
                    $taken = array_fill_keys(array_map(static fn (array $r): string => self::spelling($driver, $r['name']), $first), true);
                    foreach ($list as $r) {
                        $as = self::spelling($driver, $r['name']);
                        if (! isset($taken[$as])) {
                            $taken[$as]      = true;
                            $other[$lname][] = $r;
                        }
                    }
                }
            } else {
                $out['ambiguous'][$lname] = $list;
            }
        }

        foreach ($all as $r) {
            $lname   = ProtectedData::foldName($r['name']);
            $isOwn   = in_array($r, $own[$lname] ?? [], true);
            $isBare  = $isOwn || in_array($r, $other[$lname] ?? [], true);
            $r['twin'] = count(array_filter($byName[$lname], static fn (array $o): bool => $o['schema'] === $r['schema'])) > 1;
            $default = $r['schema'] === '' || in_array(strtolower($r['schema']), $defaults, true);
            // a chave do manifest: só o nome no schema padrão (como a plataforma publica)
            $r['key'] = $isOwn && $default ? $r['name'] : $r['schema'] . '.' . $r['name'];
            if ($isBare) {

                $r['alias'] = $r['name'];
            } else {
                $r['alias'] = $r['schema'] . '__' . $r['name'];
                // `schema__nome` que já é o nome de outra relação: sem apelido —
                // citada com o schema, continua qualificada e é recusada.
                if (isset($byName[ProtectedData::foldName($r['alias'])])) {
                    continue;
                }
            }
            $out['alias'][ProtectedData::foldName($r['alias'])][] = $r;
            if ($r['schema'] !== '') {
                $full = $r['schema'] . '.' . $r['name'];
                $out['qualified'][ProtectedData::foldName($full)][$full] = $r['alias'];
            }
        }
        foreach (array_keys($out['alias'] + $out['ambiguous']) as $key) {
            if (! ProtectedData::isPlainName((string) $key)) {
                $out['other'][] = (string) $key;
            }
        }

        return $out;
    }

    /** @return list<string>|null colunas reais (minúsculas) — null = não deu pra ler */
    private static function columnsOf(string $db, string $table): ?array
    {
        return DataScope::memo('widget_sql.columns', $db . '|' . $table, static function () use ($db, $table): ?array {
            try {
                $cols = array_map('strtolower', DB::connection($db)->getSchemaBuilder()->getColumnListing($table));

                return $cols !== [] ? $cols : null;
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
