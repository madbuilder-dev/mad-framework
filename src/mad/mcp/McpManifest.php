<?php

namespace Mad\Mcp;

/**
 * McpManifest
 *
 * Value-object tipado sobre o `mcp.config.json` (manifest canonico emitido pelo
 * configurador madbuilder v5). Apenas leitura — o runtime consome, nao edita.
 *
 * Shape: ver "Contrato de Runtime" secao 2.
 */
final class McpManifest
{
    /** @param array<string,mixed> $data */
    public function __construct(private array $data)
    {
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function version(): string
    {
        return (string) ($this->data['version'] ?? '0.0.0');
    }

    /** @return array<string,mixed> */
    public function system(): array
    {
        return (array) ($this->data['system'] ?? []);
    }

    public function systemValue(string $key, string $default = ''): string
    {
        return (string) ($this->system()[$key] ?? $default);
    }

    public function endpoint(): string
    {
        return (string) ($this->data['endpoint'] ?? '');
    }

    /**
     * Conexao de banco que o motor abre p/ executar as tools.
     * Top-level "database" do manifest; fallback config [mcp] database;
     * fallback conexao principal do app (mad.general.main_database — a chave
     * mora em `general`; `mad.main_database` nao existe e o fallback caia na
     * conexao default do Laravel, que nao e a do negocio).
     */
    public function database(): string
    {
        if (! empty($this->data['database'])) {
            return (string) $this->data['database'];
        }

        $ini = \Mad\Core\AppConfig::get();
        if (! empty($ini['mcp']['database'])) {
            return (string) $ini['mcp']['database'];
        }

        return (string) (config('mad.main_database')
            ?: ($ini['general']['main_database'] ?? null)
            ?: config('database.default', 'default'));
    }

    /** @return array<string,mixed> */
    public function auth(): array
    {
        return (array) ($this->data['auth'] ?? []);
    }

    public function tokenPrefix(): string
    {
        return (string) ($this->auth()['token_prefix'] ?? 'mcp_');
    }

    public function authStrategy(): string
    {
        return (string) ($this->auth()['strategy'] ?? 'mapped_to_system_user');
    }

    /** @return array<int,array<string,mixed>> */
    public function namespaces(): array
    {
        return (array) ($this->data['namespaces'] ?? []);
    }

    /**
     * Todas as tools achatadas, com o namespace anexado em cada uma.
     *
     * @return array<int,array<string,mixed>>
     */
    public function tools(): array
    {
        $out = [];
        foreach ($this->namespaces() as $ns) {
            $nsId    = (string) ($ns['ns'] ?? '');
            $nsLabel = (string) ($ns['label'] ?? $nsId);
            foreach ((array) ($ns['tools'] ?? []) as $tool) {
                $tool['ns']       = $nsId;
                $tool['ns_label'] = $nsLabel;
                $out[] = $tool;
            }
        }

        return $out;
    }

    /** @return array<string,mixed>|null */
    public function tool(string $id): ?array
    {
        foreach ($this->tools() as $tool) {
            if (($tool['id'] ?? null) === $id) {
                return $tool;
            }
        }

        return null;
    }

    /**
     * Campos (colunas) declarados para uma tabela.
     *
     * @return array<int,array<string,mixed>>
     */
    public function fieldsFor(string $table): array
    {
        return (array) (($this->data['fields'] ?? [])[$table] ?? []);
    }

    /**
     * Campos expostos (expose=true) de uma tabela.
     *
     * @return array<int,array<string,mixed>>
     */
    public function exposedFieldsFor(string $table): array
    {
        return array_values(array_filter(
            $this->fieldsFor($table),
            static fn ($f): bool => (bool) ($f['expose'] ?? false)
        ));
    }

    /** @return array<int,string> nomes das colunas PII de uma tabela */
    public function piiColumnsFor(string $table): array
    {
        $cols = [];
        foreach ($this->fieldsFor($table) as $f) {
            if (! empty($f['pii'])) {
                $cols[] = (string) $f['name'];
            }
        }

        return $cols;
    }

    /** @return array<int,string> colunas que podem aparecer no retorno (expose=true) */
    public function exposedColumnNamesFor(string $table): array
    {
        return array_map(
            static fn ($f): string => (string) $f['name'],
            $this->exposedFieldsFor($table)
        );
    }

    /**
     * Estrutura de dados (fórum #561): entidade que não cria tabela nem view
     * no banco. O builder grava o SELECT dela em
     * `structures: {nome: {sql: "SELECT …"}}` e o gateway lê esse SELECT como
     * subconsulta, só leitura (sem tool de gravação). null = tabela ou view
     * de verdade.
     */
    public function structureSqlFor(string $table): ?string
    {
        $all   = (array) ($this->data['structures'] ?? []);
        $block = $all[$table] ?? null;
        if ($block === null) {
            foreach ($all as $name => $candidate) {
                if (is_string($name) && strcasecmp($name, $table) === 0) {
                    $block = $candidate;
                    break;
                }
            }
        }
        $sql = is_array($block) ? ($block['sql'] ?? null) : $block;

        return is_string($sql) && trim($sql) !== '' ? $sql : null;
    }

    public function isStructure(string $table): bool
    {
        return $this->structureSqlFor($table) !== null;
    }

    public function primaryKeyFor(string $table): string
    {
        foreach ($this->fieldsFor($table) as $f) {
            if (! empty($f['pk'])) {
                return (string) $f['name'];
            }
        }

        return 'id';
    }

    /**
     * Tela de cadastro (formulário) que edita cada tabela exposta — o builder
     * grava `forms: {tabela: Classe}`. É o que deixa o chat oferecer "Abrir no
     * sistema" num registro. Classe com nome inválido é descartada.
     *
     * @return array<string,string>
     */
    public function forms(): array
    {
        $out = [];
        foreach ((array) ($this->data['forms'] ?? []) as $table => $class) {
            if (! is_string($table) || $table === '' || ! is_string($class)) {
                continue;
            }
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class) !== 1) {
                continue;
            }
            $out[$table] = $class;
        }

        return $out;
    }

    public function formFor(string $table): ?string
    {
        return $this->forms()[$table] ?? null;
    }

    /** @return array<string,mixed> matriz de permissoes por profile_id (mad_iam_group) */
    public function permissions(): array
    {
        return (array) ($this->data['permissions'] ?? []);
    }

    /**
     * Perfis da matriz (`profiles` do manifest): id do perfil no Studio →
     * {name, code}. A plataforma emite desde o Copilot com permissões: o id é
     * o do `PermissionGroup` do projeto, que NÃO é o id do grupo no app (o
     * seeder cria o grupo pelo NOME). Sem o bloco (manifest escrito à mão ou
     * antigo) as chaves de `permissions` são comparadas com os ids crus dos
     * grupos do app, como sempre foram. Ver {@see McpProfiles}.
     *
     * `kind` (builtin | module | custom) chega do Studio desde a 5.421.1;
     * manifest anterior vem sem ele (string vazia) e o perfil de módulo é
     * reconhecido pelo id `module:<id>`.
     *
     * @return array<string, array{name: string, code: string, kind: string}>
     */
    public function profiles(): array
    {
        $out = [];
        foreach ((array) ($this->data['profiles'] ?? []) as $id => $p) {
            if (! is_array($p)) {
                continue;
            }
            $out[(string) $id] = [
                'name' => trim((string) ($p['name'] ?? '')),
                'code' => trim((string) ($p['code'] ?? '')),
                'kind' => strtolower(trim((string) ($p['kind'] ?? ''))),
            ];
        }

        return $out;
    }

    public function hasProfiles(): bool
    {
        return is_array($this->data['profiles'] ?? null);
    }

    /**
     * Tools de uma entidade (tabela), achatadas — crud de todos os verbos e as
     * queries salvas cuja base é ela.
     *
     * @return array<int,array<string,mixed>>
     */
    public function toolsForEntity(string $table): array
    {
        $table = strtolower($table);

        return array_values(array_filter(
            $this->tools(),
            static fn (array $t): bool => strtolower((string) ($t['entity'] ?? '')) === $table
        ));
    }

    /**
     * Decisao da matriz para (profile_id, tool_id): 'allow' | 'deny' | null (inherit).
     */
    public function matrixDecision(string $profileId, string $toolId): ?string
    {
        $perm = $this->permissions()[$profileId][$toolId] ?? null;

        return $perm !== null ? (string) $perm : null;
    }

    /**
     * Bloco de row-scope de uma entidade (do `scope` do manifest, emitido pelo
     * gerador a partir do schema REAL do app gerado). Framework-generico: cada
     * tabela declara as colunas de escopo que POSSUI.
     * shape: scope[<table>] = {
     *   owner_column?: 'created_by_user_id',   // existe coluna de dono(usuario)?
     *   unit_column?:  'created_by_unit_id',   // existe coluna de unidade?
     *   exempt?: bool,                          // tabela de lookup/referencia (sem dono)
     *   allow_coarsen?: bool,                   // nivel 'own' pode cair p/ unidade se so houver unit_column
     *   soft_delete?: 'deleted_at'
     * }
     *
     * @return array<string,mixed>|null null = sem bloco declarado
     */
    public function scopeBlock(string $table): ?array
    {
        $block = (($this->data['scope'] ?? [])[$table] ?? null);

        return is_array($block) ? $block : null;
    }

    public function hasScopeBlock(string $table): bool
    {
        return $this->scopeBlock($table) !== null;
    }

    /** Coluna de DONO (usuario) da entidade, ou null se a tabela nao tem. */
    public function ownerColumnFor(string $table): ?string
    {
        $c = $this->scopeBlock($table)['owner_column'] ?? null;

        return is_string($c) && $c !== '' ? $c : null;
    }

    /** Coluna de UNIDADE da entidade, ou null se a tabela nao tem. */
    public function unitColumnFor(string $table): ?string
    {
        $c = $this->scopeBlock($table)['unit_column'] ?? null;

        return is_string($c) && $c !== '' ? $c : null;
    }

    /** Entidade isenta de row-scope (lookup/referencia). So via exempt===true explicito. */
    public function isScopeExempt(string $table): bool
    {
        return (bool) (($this->scopeBlock($table) ?? [])['exempt'] ?? false);
    }

    /** Nivel 'own' pode degradar p/ unidade quando a tabela so tem unit_column. */
    public function allowsCoarsen(string $table): bool
    {
        return (bool) (($this->scopeBlock($table) ?? [])['allow_coarsen'] ?? false);
    }

    /** Coluna de soft-delete (p/ reaplicar no path raw do agente). null se nao houver. */
    public function softDeleteColumnFor(string $table): ?string
    {
        $c = ($this->scopeBlock($table) ?? [])['soft_delete'] ?? null;

        return is_string($c) && $c !== '' ? $c : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function glossary(): array
    {
        return (array) ($this->data['glossary'] ?? []);
    }

    /** @return array<int,array<string,mixed>> */
    public function fewshot(): array
    {
        return (array) ($this->data['fewshot'] ?? []);
    }

    /** Limites das skills do Copilot (#395). O Studio recusa acima disso; aqui é a segunda trava. */
    public const SKILLS_MAX             = 30;
    public const SKILL_NAME_MAX         = 64;
    public const SKILL_DESCRIPTION_MAX  = 500;
    public const SKILL_INSTRUCTIONS_MAX = 20000;
    public const SKILLS_TOTAL_MAX       = 100000;

    /**
     * Skills do Copilot (#395): procedimentos que o dono do sistema escreve no
     * MCP Server do Studio. O prompt leva só nome e descrição; as instruções
     * saem sob demanda pela tool `skill_get`.
     *
     * Texto de skill é dado: nome e descrição viram UMA linha (sem quebra, sem
     * caractere de controle), para não abrirem seção nova no system prompt.
     * Nome repetido (sem diferenciar maiúscula) fica com a primeira. Limites:
     * {@see SKILLS_MAX} skills, instruções cortadas em
     * {@see SKILL_INSTRUCTIONS_MAX} e {@see SKILLS_TOTAL_MAX} no total.
     *
     * @return list<array{name: string, description: string, instructions: string}>
     */
    public function skills(): array
    {
        $out   = [];
        $seen  = [];
        $total = 0;
        foreach ((array) ($this->data['skills'] ?? []) as $raw) {
            if (! is_array($raw) || count($out) >= self::SKILLS_MAX) {
                continue;
            }
            $name         = self::skillLine((string) ($raw['name'] ?? ''), self::SKILL_NAME_MAX);
            $description  = self::skillLine((string) ($raw['description'] ?? ''), self::SKILL_DESCRIPTION_MAX);
            $instructions = trim(str_replace("\r\n", "\n", (string) ($raw['instructions'] ?? '')));
            $instructions = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $instructions);
            if (mb_strlen($instructions) > self::SKILL_INSTRUCTIONS_MAX) {
                $instructions = mb_substr($instructions, 0, self::SKILL_INSTRUCTIONS_MAX);
            }
            $key = mb_strtolower($name);
            if ($name === '' || $instructions === '' || isset($seen[$key])) {
                continue;
            }
            $total += mb_strlen($instructions);
            if ($total > self::SKILLS_TOTAL_MAX) {
                break;
            }
            $seen[$key] = true;
            $out[]      = ['name' => $name, 'description' => $description, 'instructions' => $instructions];
        }

        return $out;
    }

    /** A skill de nome `$name` (sem diferenciar maiúscula nem espaço nas pontas), ou null. */
    public function skill(string $name): ?array
    {
        $key = mb_strtolower(self::skillLine($name, self::SKILL_NAME_MAX));
        if ($key === '') {
            return null;
        }
        foreach ($this->skills() as $skill) {
            if (mb_strtolower($skill['name']) === $key) {
                return $skill;
            }
        }

        return null;
    }

    /** Texto de uma linha só: sem quebra, tab nem caractere de controle; espaços juntos; cortado em $max. */
    private static function skillLine(string $text, int $max): string
    {
        $text = (string) preg_replace('/[\x00-\x1F\x7F\x{2028}\x{2029}]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)) : $text;
    }

    public function instructions(): string
    {
        return $this->systemValue('instructions');
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return $this->data;
    }
}
