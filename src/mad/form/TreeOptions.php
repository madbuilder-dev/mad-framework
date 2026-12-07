<?php

namespace Mad\Form;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Mad\Database\ModelAccessors;
use Mad\Database\QuerySource;
use Mad\Http\MadStateCrypt;

/**
 * Hierarquia no combo de banco (`parent-column`, fórum #492): o plano de contas
 * em árvore dentro do `<mad-dbcombo-field>`, com recuo por nível.
 *
 * A lista não é carregada inteira: o navegador pede os itens de um nível de
 * cada vez (a raiz, os filhos de um item que a pessoa abriu), por página, e a
 * busca devolve os itens achados com o caminho dos pais. Tudo pelo
 * `MadDbComboService::tree`, com um token cifrado (finalidade `db-tree`) que
 * leva a consulta do campo já compilada — a mesma do 1º desenho, com o filtro
 * da tag (`:filters` / `:query`) e os escopos do Model valendo. O navegador só
 * manda o que é dado: qual item abrir, a página, o texto da busca e o valor do
 * campo pai (cascata). Coluna nenhuma vem dele.
 *
 * Raiz = item sem pai, ou cujo pai não está na lista (pai 0, pai apagado, pai
 * que o filtro esconde): o item não some. Conta pai (item com filhos) não é
 * escolhida, a menos que o campo tenha `parent-selectable`; o Salvar confere
 * isso de novo no servidor (MadForm, anotação `pc`).
 *
 * Por código (`code-column` + `code-mask`, fórum #502): sem coluna pai, o pai
 * sai do próprio código — `1.01.001` › `1.01.000` › `1.00.000` (ver
 * \Mad\Form\TreeCodeMask). Mesma árvore, mesma busca, mesmo "Carregar mais";
 * o Salvar confere pelas anotações `cc`/`cm`.
 *
 * "Pode ser escolhida quando" (`selectable-column` + `selectable-op` +
 * `selectable-values`, fórum #502): uma regra coluna = valor(es) decide qual
 * item entra no campo, no lugar de "ter filhos ou não" — a conta Título do
 * plano de contas não entra, tenha filhos ou não. O valor da regra é dado,
 * comparado no PHP; o Salvar confere de novo (anotação `sw`).
 */
final class TreeOptions
{
    /** Finalidade do token: só o serviço da árvore aceita. */
    public const PURPOSE = 'db-tree';

    public const PAGE_DEFAULT = 50;

    public const PAGE_MIN = 10;

    public const PAGE_MAX = 200;

    /** Níveis de pais lidos para montar o caminho (protege de ciclo e de árvore funda demais). */
    public const MAX_DEPTH = 32;

    /** Chaves por consulta `IN (...)`. */
    private const CHUNK = 500;

    /** Valores da regra "Pode ser escolhida quando", no máximo. */
    private const RULE_VALUES = 50;

    private ?Model $proto = null;

    private bool $protoResolved = false;

    private ?TreeCodeMask $codeMask = null;

    /** @param array<string,mixed> $c config normalizada (ver config()) */
    private function __construct(private array $c, private string $depValue)
    {
        if (($c['p'] ?? '') === '' && ($c['cc'] ?? '') !== '') {
            $this->codeMask = TreeCodeMask::parse($c['cm'] ?? '');
        }
    }

    /**
     * Nome de coluna aceito (identificador simples). Qualquer outra coisa: ''.
     * `tabela.coluna` vira `coluna`: a árvore lê a consulta do campo como
     * subconsulta, onde a coluna é a do SELECT.
     */
    public static function column(mixed $column): string
    {
        if (!is_string($column)) {
            return '';
        }
        $column = trim(ModelAccessors::unbrace(trim($column)));
        if (str_contains($column, '.')) {
            $column = substr($column, (int) strrpos($column, '.') + 1);
        }

        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) === 1 ? $column : '';
    }

    /** Itens por página aceitos (10 a 200; vazio ou inválido = 50). */
    public static function pageSize(mixed $value): int
    {
        $n = is_numeric($value) ? (int) $value : 0;
        if ($n <= 0) {
            return self::PAGE_DEFAULT;
        }

        return max(self::PAGE_MIN, min(self::PAGE_MAX, $n));
    }

    /**
     * Regra "Pode ser escolhida quando" (fórum #502) das props da tag:
     * `selectable-column` (coluna do model), `selectable-op` (`in` = "é um
     * de", `not-in` = "não é nenhum de"; aceita também `=`/`eq` e
     * `!=`/`<>`/`neq`) e `selectable-values` (lista separada por vírgula ou
     * array). Coluna que não é nome de coluna, operador desconhecido ou lista
     * vazia: null (sem regra — vale "ter filhos ou não").
     *
     * @return array{c: string, n: bool, v: list<string>}|null c = coluna, n = "não é", v = valores em minúsculas
     */
    public static function selectableRule(mixed $column, mixed $op, mixed $values): ?array
    {
        $col = self::column($column);
        if ($col === '' || (is_string($column) && str_contains($column, '->'))) {
            return null;
        }
        $op = strtolower(trim(is_string($op) ? $op : ''));
        $negate = match ($op) {
            '', 'in', '=', '==', 'eq', 'is' => false,
            'not-in', 'not_in', 'notin', 'nin', '!=', '<>', 'neq', 'not', 'is-not' => true,
            default => null,
        };
        if ($negate === null) {
            return null;
        }
        $list = is_array($values) ? $values : (is_scalar($values) ? explode(',', (string) $values) : []);
        $out  = [];
        foreach ($list as $v) {
            if (!is_scalar($v)) {
                continue;
            }
            $v = mb_strtolower(trim((string) $v));
            if ($v !== '' && mb_strlen($v) <= 200 && !in_array($v, $out, true)) {
                $out[] = $v;
            }
            if (count($out) >= self::RULE_VALUES) {
                break;
            }
        }
        if ($out === []) {
            return null;
        }

        return ['c' => $col, 'n' => $negate, 'v' => $out];
    }

    /** A regra já normalizada (token, anotação do Salvar) conferida de novo. Null: inválida. */
    public static function ruleFrom(mixed $rule): ?array
    {
        if (!is_array($rule)) {
            return null;
        }

        return self::selectableRule($rule['c'] ?? '', !empty($rule['n']) ? 'not-in' : 'in', is_array($rule['v'] ?? null) ? $rule['v'] : []);
    }

    /**
     * O item com `$value` na coluna da regra pode ser escolhido? Comparação
     * sem diferença de maiúsculas e sem espaços nas pontas; vazio/NULL é ''.
     */
    public static function ruleAllows(array $rule, mixed $value): bool
    {
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        } elseif ($value instanceof \UnitEnum) {
            $value = $value->name;
        } elseif (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        $text = is_scalar($value) ? mb_strtolower(trim((string) $value)) : '';
        $in   = in_array($text, (array) ($rule['v'] ?? []), true);

        return !empty($rule['n']) ? !$in : $in;
    }

    /**
     * Config da árvore montada no desenho do campo — o que vai no token.
     *
     * @param mixed $query Eloquent/Query Builder já com o filtro da tag (sem a cascata)
     * @param array{database?:string, model?:string, key?:string, display?:string, parent?:string,
     *              codeColumn?:string, codeMask?:string, selectable?:array|null,
     *              order?:string, orderDir?:string, parentSelectable?:bool, pageSize?:mixed,
     *              dependsColumn?:string, highlights?:array, imageColumn?:string} $o
     * @return array<string,mixed>
     *
     * @throws \InvalidArgumentException coluna da chave, do pai, do código ou da cascata que não é nome de coluna; máscara inválida
     */
    public static function config(mixed $query, array $o): array
    {
        $parent = self::column($o['parent'] ?? '');
        $key    = self::column(($o['key'] ?? '') !== '' ? $o['key'] : 'id');
        // Por código (fórum #502): só sem coluna pai — ela vence quando as duas vêm.
        $code = '';
        $mask = null;
        if ($parent === '') {
            $code = self::column($o['codeColumn'] ?? '');
            $mask = TreeCodeMask::parse($o['codeMask'] ?? '');
            if ($code === '' || str_contains((string) ($o['codeColumn'] ?? ''), '->') || $mask === null) {
                throw new \InvalidArgumentException('Hierarquia: informe a coluna pai, ou a coluna do código com uma máscara como 9.99.999.');
            }
        }
        if ($key === '') {
            throw new \InvalidArgumentException('Hierarquia: a coluna pai e a chave precisam ser nomes de coluna.');
        }
        $depends = '';
        if (trim((string) ($o['dependsColumn'] ?? '')) !== '') {
            $depends = self::column($o['dependsColumn']);
            if ($depends === '' || str_contains((string) $o['dependsColumn'], '->')) {
                throw new \InvalidArgumentException('Hierarquia: a coluna da cascata (depends-column) precisa ser uma coluna da tabela.');
            }
        }

        [$sql, $bindings] = QuerySource::compileSql($query);
        $values = [];
        foreach ($bindings as $b) {
            if ($b instanceof \DateTimeInterface) {
                $b = $b->format('Y-m-d H:i:s');
            } elseif ($b instanceof \BackedEnum) {
                $b = $b->value;
            } elseif (is_bool($b)) {
                $b = (int) $b;
            }
            if ($b !== null && !is_scalar($b)) {
                throw new \InvalidArgumentException('Hierarquia: a consulta do campo tem um valor que não cabe no token.');
            }
            $values[] = $b;
        }

        $model = (string) ($o['model'] ?? '');
        if ($model === '' && $query instanceof \Illuminate\Database\Eloquent\Builder) {
            $model = get_class($query->getModel());
        }
        $display = (string) ($o['display'] ?? '') !== '' ? (string) $o['display'] : 'nome';

        $c = [
            'db' => (string) (QuerySource::connectionName($query) ?: ($o['database'] ?? '')),
            'm'  => $model,
            'k'  => $key,
            'd'  => $display,
            'p'  => $parent,
            'od' => strtolower((string) ($o['orderDir'] ?? '')) === 'desc' ? 'desc' : 'asc',
            'pp' => !empty($o['parentSelectable']),
            'n'  => self::pageSize($o['pageSize'] ?? null),
            'qs' => $sql,
            'qb' => $values,
            'dc' => $depends,
        ];
        if ($mask !== null) {
            $c['cc'] = $code;
            $c['cm'] = $mask->mask();
        }
        $rule = is_array($o['selectable'] ?? null) ? self::ruleFrom($o['selectable']) : null;
        if ($rule !== null) {
            $c['sw'] = $rule;
        }
        $hl = OptionHighlights::normalize($o['highlights'] ?? []);
        if ($hl !== []) {
            $c['hl'] = $hl;
        }
        $img = OptionImages::column($o['imageColumn'] ?? '');
        if ($img !== '') {
            $c['img'] = $img;
        }
        $tree      = new self($c, '');
        $c['o']    = $tree->orderColumn((string) ($o['order'] ?? ''));

        return $c;
    }

    /** Token cifrado da árvore (vai no `data-mad-tree` do `<select>`). */
    public static function token(array $config): string
    {
        return MadStateCrypt::encryptFor(self::PURPOSE, $config);
    }

    /** Árvore a partir da config do desenho (o próprio campo, sem token). */
    public static function make(array $config, string $depValue = ''): self
    {
        return new self($config, $depValue);
    }

    /** Árvore a partir do token que o navegador devolveu. Null: token inválido, de outra finalidade ou de outra pessoa. */
    public static function fromToken(string $token, string $depValue = ''): ?self
    {
        if ($token === '') {
            return null;
        }
        $c = MadStateCrypt::decryptFor(self::PURPOSE, $token);
        if (!is_array($c) || !is_string($c['qs'] ?? null) || $c['qs'] === '') {
            return null;
        }
        foreach (['k', 'p', 'o'] as $col) {
            if (self::column($c[$col] ?? '') !== ($c[$col] ?? null)) {
                return null;
            }
        }
        if (($c['dc'] ?? '') !== '' && self::column($c['dc']) !== $c['dc']) {
            return null;
        }
        // Sem coluna pai: a árvore é por código, com coluna e máscara válidas.
        if (($c['p'] ?? '') === '') {
            $code = (string) ($c['cc'] ?? '');
            if ($code === '' || self::column($code) !== $code || TreeCodeMask::parse($c['cm'] ?? '') === null) {
                return null;
            }
        } else {
            unset($c['cc'], $c['cm']);
        }
        if (isset($c['sw'])) {
            $rule = self::ruleFrom($c['sw']);
            if ($rule === null) {
                unset($c['sw']);
            } else {
                $c['sw'] = $rule;
            }
        }
        $c['qb'] = array_values(array_filter((array) ($c['qb'] ?? []), static fn ($v) => $v === null || is_scalar($v)));
        $c['n']  = self::pageSize($c['n'] ?? null);

        return new self($c, $depValue);
    }

    /** Coluna do Model que guarda o pai ('' na árvore por código). */
    public function parentColumn(): string
    {
        return (string) $this->c['p'];
    }

    /** Conta pai pode ser escolhida? */
    public function parentSelectable(): bool
    {
        return !empty($this->c['pp']);
    }

    /** Árvore montada pelo código (`code-column` + `code-mask`)? */
    public function byCode(): bool
    {
        return $this->codeMask !== null;
    }

    // ── leituras ────────────────────────────────────────────────────────────

    /**
     * Uma página dos itens de um nível: a raiz (`$parent` vazio) ou os filhos de `$parent`.
     *
     * @return array{items: list<array<string,mixed>>, more: bool}
     */
    public function children(?string $parent, int $page = 0): array
    {
        if ($this->blocked()) {
            return ['items' => [], 'more' => false];
        }
        $q = $this->base();
        if ($parent === null || $parent === '') {
            $this->whereRoot($q);
        } elseif ($this->codeMask !== null) {
            // Por código: os filhos do item aberto são os códigos cujo pai é
            // o código dele. O código vem do banco e só vira padrão de LIKE
            // depois de conferido contra a máscara (TreeCodeMask).
            $code     = $this->codeOfKey($parent);
            $patterns = $code === null ? [] : $this->codeMask->childPatterns($code);
            if ($patterns === []) {
                return ['items' => [], 'more' => false];
            }
            $cc = (string) $this->c['cc'];
            $q->where(static function ($w) use ($cc, $patterns): void {
                foreach ($patterns as $p) {
                    $w->orWhere($cc, 'like', $p);
                }
            })->where($cc, '<>', $code)->where($this->c['k'], '<>', $parent);
        } else {
            $q->where($this->c['p'], '=', $parent)->where($this->c['k'], '<>', $parent);
        }

        return $this->page($q, $page);
    }

    /** O código do item `$key` na lista do campo (null: fora da lista ou sem código). */
    private function codeOfKey(string $key): ?string
    {
        $v = $this->base()->where($this->c['k'], '=', $key)->value((string) $this->c['cc']);

        return is_scalar($v) && !is_bool($v) && (string) $v !== '' ? (string) $v : null;
    }

    /**
     * A raiz e, para mostrar o valor do campo no lugar dele, os filhos de cada
     * pai do caminho até ele (1ª página de cada nível). Pai do caminho (ou o
     * próprio valor) que cai depois da 1ª página entra no fim da lista do seu
     * nível, senão a lista abriria sem ele à vista.
     *
     * @return array{items: list<array<string,mixed>>, more: bool, open?: list<array{value:string, items:list<array<string,mixed>>, more:bool}>}
     */
    public function open(string $reveal = ''): array
    {
        $out = $this->children(null, 0);
        if ($reveal === '' || $this->blocked()) {
            return $out;
        }
        $found = $this->lookup([$reveal]);
        if (!isset($found[$reveal])) {
            return $out;
        }
        $chain = $found[$reveal]['keys'];
        $need  = array_merge($chain, [$reveal]);
        $known = $this->lookup($need);
        $out['items'] = self::withItem($out['items'], $need[0], $known);
        $open = [];
        foreach ($chain as $i => $ancestor) {
            $level          = $this->children($ancestor, 0);
            $level['items'] = self::withItem($level['items'], $need[$i + 1], $known);
            $open[]         = ['value' => $ancestor] + $level;
        }
        if ($open !== []) {
            $out['open'] = $open;
        }

        return $out;
    }

    /**
     * A lista com o item `$key` (do `lookup`) no fim, quando ainda não está nela.
     * Vem marcado `pinned`: o navegador o mantém no fim do nível até a página
     * dele chegar pelo "Carregar mais", e só então o põe no lugar da ordem.
     *
     * @param list<array<string,mixed>> $items
     * @param array<string,array<string,mixed>> $known
     * @return list<array<string,mixed>>
     */
    private static function withItem(array $items, string $key, array $known): array
    {
        foreach ($items as $item) {
            if ((string) $item['value'] === $key) {
                return $items;
            }
        }
        if (isset($known[$key])) {
            $item = $known[$key];
            unset($item['path'], $item['keys']);
            $items[] = ['value' => $key] + $item + ['pinned' => true];
        }

        return $items;
    }

    /**
     * Busca pelo texto do item (as colunas do `display`), por página. Cada item
     * achado vem com `path`: os textos dos pais, da raiz até o pai direto.
     *
     * @return array{items: list<array<string,mixed>>, more: bool}
     */
    public function search(string $term, int $page = 0): array
    {
        $term = trim($term);
        if ($term === '') {
            return $this->children(null, $page);
        }
        $columns = $this->searchColumns();
        if ($this->blocked() || $columns === []) {
            return ['items' => [], 'more' => false];
        }
        $q      = $this->base();
        $driver = strtolower((string) $q->getConnection()->getDriverName());
        $terms  = self::terms($term);
        $wrap   = static fn (string $col): string => $q->getGrammar()->wrap($col);
        $q->where(static function ($w) use ($columns, $terms, $driver, $wrap): void {
            foreach ($columns as $col) {
                foreach ($terms as $t) {
                    $like = '%' . $t . '%';
                    if ($driver === 'pgsql') {
                        $w->orWhereRaw('CAST(' . $wrap($col) . ' AS TEXT) ILIKE ?', [$like]);
                    } elseif ($driver === 'sqlite') {
                        $w->orWhere($col, 'like', $like);
                    } else {
                        $w->orWhereRaw('LOWER(' . $wrap($col) . ') LIKE ?', [mb_strtolower($like)]);
                    }
                }
            }
        });

        $n    = (int) $this->c['n'];
        $page = max(0, min($page, 100000));
        $this->ordered($q)->offset($page * $n)->limit($n + 1);
        $rows = $this->rows($q);
        $more = count($rows) > $n;
        if ($more) {
            array_pop($rows);
        }
        $paths = $this->paths($rows);

        return ['items' => $this->items($rows, $paths), 'more' => $more];
    }

    /**
     * Texto e caminho de chaves conhecidas (o valor do campo no 1º desenho).
     * Chave fora da lista (filtro, outra empresa, apagada) não volta.
     *
     * @param  list<string> $keys
     * @return array<string, array{text: string, path: list<string>, keys: list<string>, branch: bool, pick: bool, hl?: array, img?: string}>
     */
    public function lookup(array $keys): array
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys), static fn (string $k): bool => $k !== '')));
        if ($keys === [] || $this->blocked()) {
            return [];
        }
        $rows = [];
        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            array_push($rows, ...$this->rows($this->base()->whereIn($this->c['k'], $chunk)));
        }
        $paths = $this->paths($rows);
        $out   = [];
        foreach ($this->items($rows) as $item) {
            $k = (string) $item['value'];
            unset($item['value']);
            $out[$k] = $item + ['path' => $paths[$k]['texts'] ?? [], 'keys' => $paths[$k]['keys'] ?? []];
        }

        return $out;
    }

    // ── consulta ────────────────────────────────────────────────────────────

    /** Cascata sem o valor do pai: a lista fica vazia, como no 1º desenho. */
    private function blocked(): bool
    {
        return ($this->c['dc'] ?? '') !== '' && $this->depValue === '';
    }

    /** A consulta do campo (compilada no desenho) como subconsulta, com a cascata. */
    private function base(): QueryBuilder
    {
        $db = (string) ($this->c['db'] ?? '');
        $q  = DB::connection($db !== '' ? $db : null)->query()
            ->fromRaw('(' . $this->c['qs'] . ') as mad_tree', (array) ($this->c['qb'] ?? []));
        if (($this->c['dc'] ?? '') !== '') {
            $q->where($this->c['dc'], '=', $this->depValue);
        }

        return $q;
    }

    /** Sem pai, ou com um pai que não está na lista. */
    private function whereRoot(QueryBuilder $q): void
    {
        if ($this->codeMask !== null) {
            $this->whereRootByCode($q);

            return;
        }
        $p   = $this->c['p'];
        $sub = $this->base()->select($this->c['k']);
        $q->where(static function ($w) use ($p, $sub): void {
            $w->whereNull($p)->orWhereNotIn($p, $sub);
        });
    }

    /**
     * Raiz da árvore por código: sem código, código do 1º nível, fora da
     * máscara, ou cujo pai (o último nível preenchido zerado) não está na
     * lista. Ou seja: tudo, menos o código de nível 2+ cujo pai está na lista.
     */
    private function whereRootByCode(QueryBuilder $q): void
    {
        $cc     = (string) $this->c['cc'];
        $sub    = $this->base()->select($cc)->whereNotNull($cc);
        $levels = [];
        for ($j = 2, $n = $this->codeMask->levels(); $j <= $n; $j++) {
            [$expr, $bindings] = $this->parentCodeSql($q, $j);
            $levels[] = [
                'like'     => $this->codeMask->levelPattern($j),
                'notLike'  => $this->codeMask->levelPattern($j - 1),
                'sql'      => $expr . ' in (' . $sub->toSql() . ')',
                'bindings' => array_merge($bindings, $sub->getBindings()),
            ];
        }
        $q->where(static function ($w) use ($cc, $levels): void {
            $w->whereNull($cc)->orWhereNot(static function ($n) use ($cc, $levels): void {
                foreach ($levels as $l) {
                    $n->orWhere(static function ($w) use ($cc, $l): void {
                        $w->where($cc, 'like', $l['like'])
                            ->where($cc, 'not like', $l['notLike'])
                            ->whereRaw($l['sql'], $l['bindings']);
                    });
                }
            });
        });
    }

    /**
     * SQL do código do pai para um código do nível `$j`: o começo dele até o
     * nível `$j` mais o fim zerado da máscara (`SUBSTR(codigo, 1, 5) || '000'`).
     * O tamanho é um inteiro da máscara; o fim zerado vai como parâmetro.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function parentCodeSql(QueryBuilder $q, int $j): array
    {
        $col = $q->getGrammar()->wrap((string) $this->c['cc']);
        $len = (int) $this->codeMask->levelStart($j);
        $tail = [$this->codeMask->zeroTail($j)];

        return match (strtolower((string) $q->getConnection()->getDriverName())) {
            'mysql', 'mariadb' => ['CONCAT(SUBSTRING(' . $col . ', 1, ' . $len . '), ?)', $tail],
            'sqlsrv'           => ['(SUBSTRING(' . $col . ', 1, ' . $len . ') + ?)', $tail],
            default            => ['(SUBSTR(' . $col . ', 1, ' . $len . ') || ?)', $tail],
        };
    }

    private function ordered(QueryBuilder $q): QueryBuilder
    {
        $q->orderBy($this->c['o'], $this->c['od']);
        if ($this->c['o'] !== $this->c['k']) {
            $q->orderBy($this->c['k']);
        }

        return $q;
    }

    /** @return array{items: list<array<string,mixed>>, more: bool} */
    private function page(QueryBuilder $q, int $page): array
    {
        $n    = (int) $this->c['n'];
        $page = max(0, min($page, 100000));
        $this->ordered($q)->offset($page * $n)->limit($n + 1);
        $rows = $this->rows($q);
        $more = count($rows) > $n;
        if ($more) {
            array_pop($rows);
        }

        return ['items' => $this->items($rows), 'more' => $more];
    }

    /**
     * Ordem da lista: `order-by`; sem ele, a coluna do texto (a 1ª de uma
     * máscara `{codigo} - {nome}`); campo calculado não ordena no banco.
     * Desempate pela chave, para a página seguinte não repetir nem pular item.
     */
    private function orderColumn(string $order): string
    {
        $proto = $this->proto();
        $real  = static fn (string $c): bool => $c !== '' && ($proto === null || !ModelAccessors::virtualPath($proto, $c));
        $col   = self::column($order);
        if ($real($col)) {
            return $col;
        }
        foreach ($this->displayColumns() as $c) {
            if ($real($c)) {
                return $c;
            }
        }

        return (string) $this->c['k'];
    }

    /** Colunas da própria tabela citadas no `display` (sem relação `a->b`). @return list<string> */
    private function displayColumns(): array
    {
        $display = (string) $this->c['d'];
        if (str_contains($display, '{')) {
            preg_match_all('/\{([\w>-]+)\}/', $display, $m);
            $cols = [];
            foreach ($m[1] as $token) {
                if (!str_contains($token, '->') && ($c = self::column($token)) !== '') {
                    $cols[] = $c;
                }
            }

            return array_values(array_unique($cols));
        }
        $c = str_contains($display, '->') ? '' : self::column($display);

        return $c !== '' ? [$c] : [];
    }

    /** Onde a busca procura: as colunas do texto (sem campo calculado). @return list<string> */
    private function searchColumns(): array
    {
        $proto = $this->proto();
        $cols  = array_values(array_filter($this->displayColumns(), static fn (string $c): bool => $proto === null || !ModelAccessors::virtualPath($proto, $c)));
        if ($cols === [] && $proto !== null) {
            $cols = array_values(array_filter(array_map([self::class, 'column'], ModelAccessors::textColumns($proto))));
        }

        return $cols;
    }

    /** Termo digitado (espaço = qualquer coisa) e, com documento mascarado, só os dígitos. @return list<string> */
    private static function terms(string $q): array
    {
        $terms  = [str_replace(' ', '%', $q)];
        $digits = (string) preg_replace('/\D+/', '', $q);
        if (strlen($digits) >= 3 && !in_array($digits, $terms, true)) {
            $terms[] = $digits;
        }

        return $terms;
    }

    private function proto(): ?Model
    {
        if (!$this->protoResolved) {
            $this->protoResolved = true;
            $model = (string) ($this->c['m'] ?? '');
            if ($model !== '') {
                try {
                    $class       = ModelOptionsLoader::resolveModelClass($model);
                    $this->proto = new $class();
                } catch (\Throwable) {
                    $this->proto = null;
                }
            }
        }

        return $this->proto;
    }

    /**
     * Linhas → chave, pai, texto. Com relação ou campo calculado no texto, a
     * linha vira o Model do campo (sem consulta nova; relações de uma vez).
     *
     * @return list<array{key:string, parent:?string, text:string, record:object}>
     */
    private function rows(QueryBuilder $q): array
    {
        $raw = $q->get()->all();
        if ($raw === []) {
            return [];
        }
        $display = (string) $this->c['d'];
        $proto   = $this->proto();
        $chains  = ModelOptionsLoader::chainTokens($display);
        $objects = $raw;
        if ($proto !== null && ($chains !== [] || ModelAccessors::virtualTokens($proto, $display) !== [])) {
            $objects = $this->asModels($proto, $raw, $chains)->all();
        }
        $isTemplate   = str_contains($display, '{');
        $displayChain = !$isTemplate && str_contains($display, '->');
        $k  = (string) $this->c['k'];
        $p  = (string) $this->c['p'];
        $cc = $this->codeMask !== null ? (string) $this->c['cc'] : '';

        $out = [];
        foreach (array_values($objects) as $o) {
            $key = $o->{$k} ?? null;
            if ($key === null || $key === '' || !is_scalar($key)) {
                continue;
            }
            $text = ($isTemplate || $displayChain)
                ? ModelOptionsLoader::mask($o, $displayChain ? '{' . $display . '}' : $display)
                : (string) ($o->{$display} ?? '');
            $parent = $p !== '' ? ($o->{$p} ?? null) : null;
            $code   = $cc !== '' ? ($o->{$cc} ?? null) : null;
            $out[]  = [
                'key'    => (string) $key,
                'parent' => ($parent === null || $parent === '' || !is_scalar($parent)) ? null : (string) $parent,
                'code'   => ($code === null || !is_scalar($code) || is_bool($code)) ? null : (string) $code,
                'text'   => $text !== '' ? $text : (string) $key,
                'record' => $o,
            ];
        }

        return $out;
    }

    /** @param list<object> $rows */
    private function asModels(Model $proto, array $rows, array $chains): EloquentCollection
    {
        $db      = (string) ($this->c['db'] ?? '');
        $builder = $db !== '' ? $proto::on($db) : $proto::query();
        $models  = $builder->hydrate(array_map(static fn ($r) => (array) $r, $rows));
        if ($chains !== [] && ($with = ModelOptionsLoader::eagerPathsFor($proto, $chains))) {
            $models->load($with);
        }

        return $models;
    }

    /**
     * Quais destas chaves têm filhos na lista (são conta pai).
     *
     * @param  list<string> $keys
     * @return array<string,true>
     */
    private function branches(array $keys): array
    {
        $set = [];
        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            $values = $this->base()
                ->whereIn($this->c['p'], $chunk)
                ->whereColumn($this->c['p'], '<>', $this->c['k'])
                ->distinct()
                ->pluck($this->c['p']);
            foreach ($values as $v) {
                if ($v !== null && is_scalar($v)) {
                    $set[(string) $v] = true;
                }
            }
        }

        return $set;
    }

    /**
     * Por código: quais destas linhas têm filho na lista — algum código de
     * nível abaixo cujo pai (o último nível preenchido zerado) é o código
     * delas. Uma consulta por nível da máscara, com os códigos como parâmetro.
     *
     * @param  list<array{key:string, code:?string}> $rows
     * @return array<string,true> chaves das linhas com filho
     */
    private function branchesByCode(array $rows): array
    {
        $mask   = $this->codeMask;
        $levels = $mask->levels();
        $byCode = [];
        foreach ($rows as $r) {
            $level = $mask->level($r['code']);
            if ($level >= 1 && $level < $levels) {
                $byCode[$r['code']][] = ['key' => $r['key'], 'level' => $level];
            }
        }
        if ($byCode === []) {
            return [];
        }
        $cc     = (string) $this->c['cc'];
        $parent = [];
        for ($j = 2; $j <= $levels; $j++) {
            // Só código de nível abaixo de j pode ser pai de um código do nível j.
            $cands = [];
            foreach ($byCode as $code => $list) {
                if ($list[0]['level'] < $j) {
                    $cands[] = (string) $code;
                }
            }
            foreach (array_chunk($cands, self::CHUNK) as $chunk) {
                $q = $this->base();
                [$expr, $bindings] = $this->parentCodeSql($q, $j);
                $marks = implode(', ', array_fill(0, count($chunk), '?'));
                $found = $q->selectRaw($expr . ' as mad_tree_parent', $bindings)
                    ->where($cc, 'like', $mask->levelPattern($j))
                    ->where($cc, 'not like', $mask->levelPattern($j - 1))
                    ->whereRaw($expr . ' in (' . $marks . ')', array_merge($bindings, $chunk))
                    ->distinct()
                    ->pluck('mad_tree_parent');
                foreach ($found as $v) {
                    if (is_scalar($v)) {
                        $parent[(string) $v] = true;
                    }
                }
            }
        }
        $set = [];
        foreach ($byCode as $code => $list) {
            if (isset($parent[(string) $code])) {
                foreach ($list as $r) {
                    $set[$r['key']] = true;
                }
            }
        }

        return $set;
    }

    /**
     * Por código: o caminho de cada linha — os pais que estão na lista, do
     * pai direto para cima, até o primeiro que falta (dali para cima o item
     * está na raiz, como na árvore).
     *
     * @param  list<array{key:string, code:?string, text:string}> $rows
     * @return array<string, array{texts: list<string>, keys: list<string>}>
     */
    private function pathsByCode(array $rows): array
    {
        $chains = [];
        $need   = [];
        foreach ($rows as $r) {
            $chains[$r['key']] = $this->codeMask->ancestors($r['code']);
            foreach ($chains[$r['key']] as $a) {
                $need[$a] = true;
            }
        }
        $known = [];
        foreach ($rows as $r) {
            if ($r['code'] !== null && !isset($known[$r['code']])) {
                $known[$r['code']] = ['key' => $r['key'], 'text' => $r['text']];
            }
        }
        $ask = array_values(array_filter(array_map('strval', array_keys($need)), static fn (string $c): bool => !isset($known[$c])));
        foreach (array_chunk($ask, self::CHUNK) as $chunk) {
            foreach ($this->rows($this->ordered($this->base()->whereIn((string) $this->c['cc'], $chunk))) as $r) {
                if ($r['code'] !== null && !isset($known[$r['code']])) {
                    $known[$r['code']] = ['key' => $r['key'], 'text' => $r['text']];
                }
            }
        }

        $out = [];
        foreach ($rows as $r) {
            $texts = [];
            $keys  = [];
            foreach ($chains[$r['key']] as $a) {
                if (!isset($known[$a])) {
                    break;
                }
                array_unshift($texts, $known[$a]['text']);
                array_unshift($keys, $known[$a]['key']);
            }
            $out[$r['key']] = ['texts' => $texts, 'keys' => $keys];
        }

        return $out;
    }

    /**
     * Caminho de cada linha: textos e chaves dos pais, da raiz até o pai direto.
     * Lê os pais que faltam, nível a nível, só dentro da lista do campo.
     *
     * @param  list<array{key:string, parent:?string, text:string}> $rows
     * @return array<string, array{texts: list<string>, keys: list<string>}>
     */
    private function paths(array $rows): array
    {
        if ($this->codeMask !== null) {
            return $this->pathsByCode($rows);
        }
        /** @var array<string, array{text:string, parent:?string}|false> $known */
        $known = [];
        foreach ($rows as $r) {
            $known[$r['key']] = ['text' => $r['text'], 'parent' => $r['parent']];
        }
        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            $missing = [];
            foreach ($known as $info) {
                if ($info !== false && $info['parent'] !== null && !array_key_exists($info['parent'], $known)) {
                    $missing[$info['parent']] = true;
                }
            }
            if ($missing === []) {
                break;
            }
            $ask = array_map('strval', array_keys($missing));
            foreach (array_chunk($ask, self::CHUNK) as $chunk) {
                foreach ($this->rows($this->base()->whereIn($this->c['k'], $chunk)) as $r) {
                    $known[$r['key']] = ['text' => $r['text'], 'parent' => $r['parent']];
                }
            }
            // Pai que não está na lista (filtro, apagado): o caminho para nele.
            foreach ($ask as $k) {
                if (!array_key_exists($k, $known)) {
                    $known[$k] = false;
                }
            }
        }

        $out = [];
        foreach ($rows as $r) {
            $texts = [];
            $keys  = [];
            $seen  = [$r['key'] => true];
            $p     = $r['parent'];
            while ($p !== null && isset($known[$p]) && $known[$p] !== false && !isset($seen[$p]) && count($keys) < self::MAX_DEPTH) {
                $seen[$p] = true;
                array_unshift($texts, $known[$p]['text']);
                array_unshift($keys, (string) $p);
                $p = $known[$p]['parent'];
            }
            $out[$r['key']] = ['texts' => $texts, 'keys' => $keys];
        }

        return $out;
    }

    /**
     * Itens da resposta: valor, texto, se tem filhos (`branch`), se pode ser
     * escolhido (`pick`), a marca do destaque (`hl`), a imagem (`img`) e, na
     * busca, o caminho dos pais (`path`).
     *
     * @param  list<array{key:string, parent:?string, text:string, record:object}> $rows
     * @param  array<string, array{texts: list<string>, keys: list<string>}>|null $paths
     * @return list<array<string,mixed>>
     */
    private function items(array $rows, ?array $paths = null): array
    {
        if ($rows === []) {
            return [];
        }
        $branch = $this->codeMask !== null ? $this->branchesByCode($rows) : $this->branches(array_column($rows, 'key'));
        $rules  = isset($this->c['hl']) ? OptionHighlights::normalize($this->c['hl']) : [];
        $imgCol = OptionImages::column($this->c['img'] ?? '');
        $record = ($rules !== [] || $imgCol !== '') ? OptionHighlights::hydrator((string) ($this->c['m'] ?? ''), (string) ($this->c['db'] ?? '')) : null;
        // "Pode ser escolhida quando": a regra decide, no lugar de "ter filhos".
        $pickRule = isset($this->c['sw']) ? self::ruleFrom($this->c['sw']) : null;

        $out = [];
        foreach ($rows as $r) {
            $isBranch = isset($branch[$r['key']]);
            $item     = [
                'value'  => $r['key'],
                'text'   => $r['text'],
                'branch' => $isBranch,
                'pick'   => $pickRule !== null
                    ? self::ruleAllows($pickRule, $r['record']->{$pickRule['c']} ?? null)
                    : (!$isBranch || !empty($this->c['pp'])),
            ];
            if ($record !== null) {
                $rec = $record($r['record']);
                if ($rules !== [] && ($hl = OptionHighlights::markFor($rules, $rec)) !== null) {
                    $item['hl'] = $hl;
                }
                if ($imgCol !== '' && ($img = OptionImages::fromRecord($imgCol, $rec)) !== null) {
                    $item['img'] = $img;
                }
            }
            if ($paths !== null) {
                $item['path'] = $paths[$r['key']]['texts'] ?? [];
            }
            $out[] = $item;
        }

        return $out;
    }
}
