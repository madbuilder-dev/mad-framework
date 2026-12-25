<?php

namespace Mad\Filters;

/**
 * Filtro por coluna cujo nome o MadComponent não aceita do navegador
 * (`user_id`, `created_by`, `role`, `registroId`...).
 *
 * O campo da barra mandava `mad_model[user_id]`, a trava de nomes recusava e o
 * filtro não fazia nada, sem aviso. A trava fica como está. A tela gravada pelo
 * Studio continua com a propriedade da coluna e ganha uma segunda, só para o
 * campo da barra, mais a marca:
 *
 *     public string $user_id = '';
 *
 *     public const REFUSED_FILTERS = ['user_id'];
 *     public mixed $filtro__user_id = '';
 *
 * Framework anterior não conhece a marca, e propriedade `mixed` não é filtro para
 * ele: a tela abre e filtra por link, clique e visão salva em `$user_id`, como
 * sempre.
 *
 * Aqui o par vale assim:
 *  - o campo da barra grava em `filtro__X`;
 *  - valor em `X` (posto pelo código, ou nos parâmetros de quem abre a tela)
 *    vence, e o campo da barra não passa por cima dele ({@see value()});
 *  - link, clique, visão salva e Limpar, que já mudavam `X`, trocam o valor
 *    todo: gravam em `filtro__X` e esvaziam `X`.
 *
 * Só na classe que declara a marca E as duas propriedades. Tela filha, que
 * herda o par sem ter sido conferida, segue só com `X`, e a tela que trancou a
 * coluna também. A coluna sai de uma lista fechada: marcar `senha` não cria
 * filtro por `senha`.
 */
final class RefusedFilterNames
{
    public const PREFIX = 'filtro__';

    /** Constante da tela com as colunas que têm o par. */
    public const MARK = 'REFUSED_FILTERS';

    /**
     * Nomes recusados em qualquer caixa (gêmea de MadComponent::_MODEL_BLOCKED_PROPS
     * sem as credenciais, os tokens e `authenticated`).
     */
    public const ANY_CASE = [
        'permissions', 'permission', 'role', 'roles',
        'is_admin', 'is_root', 'is_superadmin', 'isadmin', 'isroot',
        'admin', 'superadmin', 'root', 'super_admin',
        'created_by', 'updated_by', 'deleted_by', 'deleted_at',
        'user_id', 'system_user_id', 'tenant_id',
    ];

    /** Nomes recusados só nesta grafia (gêmea de MadComponent::_MODEL_STATE_LOCKED). */
    public const EXACT = [
        'recordId', 'registroId', 'editingId',
        'wizardStep', 'maxStepReached', 'wizardSectionIds',
    ];

    /** Atributos do campo que levam o nome de um campo da barra. */
    private const NAME_ATTRS = [
        'name', 'name_start', 'name-start', 'nameStart', 'name_end', 'name-end', 'nameEnd',
        'depends-on', 'dependsOn', 'mask-by', 'mad:model',
    ];

    public static function isColumn(string $name): bool
    {
        return in_array(strtolower($name), self::ANY_CASE, true) || in_array($name, self::EXACT, true);
    }

    /** `filtro__user_id` → `user_id`; null para qualquer outro nome. */
    public static function columnOf(string $prop): ?string
    {
        if (!str_starts_with($prop, self::PREFIX)) {
            return null;
        }
        $column = substr($prop, strlen(self::PREFIX));

        return self::isColumn($column) ? $column : null;
    }

    /**
     * Os pares que valem nesta tela.
     *
     * @return array<string,string> X => filtro__X
     */
    public static function pairs(object $screen): array
    {
        $pairs = self::marked($screen::class);
        if ($pairs === [] || !method_exists($screen, '_refusedFilterLocked')) {
            return $pairs;
        }

        return array_filter($pairs, static fn (string $prop): bool => !$screen->_refusedFilterLocked($prop));
    }

    /** @return array<string,string> os pares que a classe declara, trancados ou não */
    private static function marked(string $class): array
    {
        static $cache = [];
        if (isset($cache[$class])) {
            return $cache[$class];
        }
        $pairs = [];
        $mark  = (new \ReflectionClass($class))->getReflectionConstant(self::MARK);
        if ($mark !== false && $mark->getDeclaringClass()->getName() === $class && is_array($mark->getValue())) {
            foreach ($mark->getValue() as $column) {
                if (is_string($column) && self::isColumn($column)
                    && self::declaredBy($class, $column) && self::declaredBy($class, self::PREFIX . $column)) {
                    $pairs[$column] = self::PREFIX . $column;
                }
            }
        }

        return $cache[$class] = $pairs;
    }

    /** Propriedade pública de instância declarada pela própria classe (ou por trait dela). */
    private static function declaredBy(string $class, string $prop): bool
    {
        if (!property_exists($class, $prop)) {
            return false;
        }
        $ref = new \ReflectionProperty($class, $prop);

        return $ref->isPublic() && !$ref->isStatic() && $ref->getDeclaringClass()->getName() === $class;
    }

    /** A classe declara o par de `$prop` (`filtro__X`)? */
    public static function isMarked(object $screen, string $prop): bool
    {
        return in_array($prop, self::marked($screen::class), true);
    }

    /** Coluna guardada em `$prop` nesta tela, ou null quando `$prop` não é uma `filtro__X` que vale. */
    public static function activeColumn(object $screen, string $prop): ?string
    {
        $column = self::columnOf($prop);

        return $column !== null && isset(self::pairs($screen)[$column]) ? $column : null;
    }

    /** `filtro__X` da tela para a coluna `$name`, ou null quando o nome segue como está. */
    public static function activeProp(object $screen, string $name): ?string
    {
        return self::isColumn($name) ? (self::pairs($screen)[$name] ?? null) : null;
    }

    /**
     * Valor que filtra por `$prop`: num par, o de `X` quando houver; senão o da
     * própria propriedade, se for do tipo do filtro (`filtro__X` é `mixed`, e o
     * navegador pode mandar lista onde é texto). Consulta, exportação, gráfico,
     * agenda, resumo e visão salva leem daqui.
     */
    public static function value(object $screen, string $prop): mixed
    {
        $column = self::activeColumn($screen, $prop);
        $value  = $screen->$prop ?? null;
        if ($column === null) {
            return $value;
        }
        $own = $screen->$column ?? '';
        if ($own !== '' && $own !== []) {
            return $own;
        }
        if (is_array($own)) {
            return is_array($value) ? $value : [];
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Nomes recusados citados pelos campos de uma barra compilada.
     *
     * @param array<int,array<string,mixed>> $fields
     * @return list<string>
     */
    public static function inFields(array $fields): array
    {
        $names = [];
        foreach ($fields as $f) {
            foreach (self::NAME_ATTRS as $attr) {
                $v = $f['attrs'][$attr] ?? null;
                if (is_string($v) && self::isColumn(trim($v))) {
                    $names[trim($v)] = true;
                }
            }
        }

        return array_map('strval', array_keys($names));
    }

    /**
     * Troca os nomes nos metadados de um campo.
     *
     * @param array<string,mixed>  $attrs
     * @param array<string,string> $map X => filtro__X
     * @return array<string,mixed>
     */
    public static function renameAttrs(array $attrs, array $map): array
    {
        $name    = trim((string) (is_string($attrs['name'] ?? null) ? $attrs['name'] : ''));
        $depends = $attrs['depends-on'] ?? $attrs['dependsOn'] ?? null;
        foreach (self::NAME_ATTRS as $attr) {
            $v = $attrs[$attr] ?? null;
            if (is_string($v) && isset($map[trim($v)])) {
                $attrs[$attr] = $map[trim($v)];
            }
        }
        // Sem rótulo, a barra mostra o nome do campo: segue o da coluna.
        if (isset($map[$name]) && !isset($attrs['label'])) {
            $attrs['label'] = ucfirst($name);
        }
        // Sem `depends-column`, o combo filtra pela coluna de mesmo nome do pai.
        if (is_string($depends) && isset($map[trim($depends)]) && !self::hasDependsColumn($attrs)) {
            $attrs['depends-column'] = trim($depends);
        }

        return $attrs;
    }

    /**
     * A mesma troca no HTML das tags de campo. Só mexe na abertura das tags de
     * `$tags`; texto, opções e o resto do miolo ficam como estão.
     *
     * @param list<string>         $tags
     * @param string               $attrPattern padrão dos atributos do compilador
     * @param array<string,string> $map X => filtro__X
     */
    public static function renameHtml(string $html, array $tags, string $attrPattern, array $map): string
    {
        if ($map === []) {
            return $html;
        }
        $alt = implode('|', array_map(static fn (string $t): string => preg_quote($t, '#'), $tags));

        return preg_replace_callback(
            '#<(' . $alt . ')(?=[\s/>])(' . $attrPattern . ')(\s*/?\s*>)#s',
            static fn (array $m): string => '<' . $m[1] . self::renameAttrText($m[2], $map) . $m[3],
            $html
        ) ?? $html;
    }

    private static function renameAttrText(string $text, array $map): string
    {
        $depends = null;
        $hasColumn = false;
        // Um atributo por vez, valor inteiro: um texto que cita `name="role"`
        // dentro de outro atributo não é trocado.
        $out = preg_replace_callback(
            '/(\s+)([@:]?[a-zA-Z0-9_:.-]+)(\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)/s',
            static function (array $m) use ($map, &$depends, &$hasColumn): string {
                $quote = $m[4][0] === '"' || $m[4][0] === "'" ? $m[4][0] : '';
                $value = $quote === '' ? $m[4] : substr($m[4], 1, -1);
                $attr  = $m[2];
                if (self::hasDependsColumn([$attr => $value])) {
                    $hasColumn = true;
                }
                if (in_array($attr, self::NAME_ATTRS, true) && isset($map[trim($value)])) {
                    if ($attr === 'depends-on' || $attr === 'dependsOn') {
                        $depends = trim($value);
                    }
                    $value = $map[trim($value)];
                } elseif (preg_match('/^[a-z-]+-when$/', $attr) === 1) {
                    $value = preg_replace_callback(
                        '/\{\s*([A-Za-z_]\w*)\s*\}/',
                        static fn (array $f): string => isset($map[$f[1]]) ? '{' . $map[$f[1]] . '}' : $f[0],
                        $value
                    ) ?? $value;
                }

                return $m[1] . $attr . $m[3] . $quote . $value . $quote;
            },
            $text
        ) ?? $text;

        return $depends !== null && !$hasColumn ? $out . ' depends-column="' . $depends . '"' : $out;
    }

    /** @param array<string,mixed> $attrs */
    private static function hasDependsColumn(array $attrs): bool
    {
        foreach (['depends-column', 'dependsColumn', ':depends-column', ':dependsColumn'] as $k) {
            if (isset($attrs[$k])) {
                return true;
            }
        }

        return false;
    }
}
