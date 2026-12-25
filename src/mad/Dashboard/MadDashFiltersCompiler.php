<?php
namespace Mad\Dashboard;

/**
 * Pre-compiler for <mad-dash-filters style="..."> blocks.
 *
 * Extracts child native MAD tags (period-monthyear, dbcombo, dbsearch etc),
 * parses their attrs, preserves raw HTML, then replaces the block with
 * an @include of the renderer matching the chosen style.
 *
 * Runs BEFORE BladeOne's component pass so it controls what BladeOne sees.
 */
class MadDashFiltersCompiler
{
    /**
     * Native MAD tags recognized as filter fields.
     *
     * Só estas viram campo no layout automático (toolbar/chips/form/drawer/
     * modal/sidebar): tag de campo fora da lista SUMIA do render, sem erro nem
     * log — um `<mad-numeric-field>` com o percentual que a ação em lote lê, ou
     * o `<mad-radio-field>` do "filtro rápido", nunca aparecia e a ação recusava
     * o valor vazio. Os campos de valor escalar do kit entram todos (5.90.0);
     * o que não serve de filtro (upload, editor rico, checklist) continua fora.
 * As listas com caixas de marcar (`<mad-dbselect-check-field>`,
 * `<mad-select-check-field>`) filtram por vários valores, como o
 * `<mad-select-field multiple>` (5.230.1).
     */
    public const FILTER_TAGS = [
        'mad-period-monthyear',
        'mad-dbunique-search-field',
        'mad-dbcombo-field',
        'mad-dbselect-field',
        'mad-select-field',
        'mad-input-field',
        'mad-search-field',
        'mad-date-field',
        'mad-daterange-field',
        'mad-switch-field',
        'mad-checkbox-field',
        'mad-number-field',
        'mad-numeric-field',
        'mad-money-field',
        'mad-spinner-field',
        'mad-radio-field',
        'mad-dbradio-field',
        'mad-dbmulti-search-field',
        'mad-dbcheckbox-group-field',
        'mad-dbselect-check-field',
        'mad-select-check-field',
        'mad-datetime-field',
        'mad-time-field',
        'mad-textarea-field',
        'mad-color-field',
    ];

    /**
     * Logical filter type per tag. O tipo só escolhe como o rótulo do valor
     * ativo é resolvido (MadFiltersTrait::resolveFilterLabel): `dbcombo`/
     * `dbsearch` buscam o registro pelo model/display; tipo sem regra própria
     * mostra o valor cru.
     */
    public const TAG_TYPES = [
        'mad-period-monthyear'      => 'period-monthyear',
        'mad-dbunique-search-field' => 'dbsearch',
        'mad-dbcombo-field'         => 'dbcombo',
        'mad-dbselect-field'        => 'dbselect',
        'mad-select-field'          => 'select',
        'mad-input-field'           => 'input',
        'mad-search-field'          => 'search',
        'mad-date-field'            => 'date',
        'mad-daterange-field'       => 'daterange',
        'mad-switch-field'          => 'switch',
        'mad-checkbox-field'        => 'checkbox',
        'mad-number-field'          => 'number',
        'mad-numeric-field'         => 'number',
        'mad-money-field'           => 'number',
        'mad-spinner-field'         => 'number',
        'mad-radio-field'           => 'radio',
        'mad-dbradio-field'         => 'dbcombo',
        'mad-dbmulti-search-field'  => 'dbsearch',
        'mad-dbcheckbox-group-field' => 'dbcombo',
        'mad-dbselect-check-field'  => 'dbcombo',
        'mad-select-check-field'    => 'select',
        'mad-datetime-field'        => 'datetime',
        'mad-time-field'            => 'time',
        'mad-textarea-field'        => 'input',
        'mad-color-field'           => 'color',
    ];

    /** Style → renderer template (resolved via MadBlade component namespace). */
    public const STYLE_RENDERERS = [
        'toolbar'       => 'components.dash-filters-toolbar',
        'chips'         => 'components.dash-filters-chips',
        'drawer'        => 'components.dash-filters-drawer',
        'modal'         => 'components.dash-filters-modal',
        'form'          => 'components.dash-filters-form',     // form tradicional inline
        'sidebar'       => 'components.dash-filters-sidebar',  // alias → sidebar-left
        'sidebar-left'  => 'components.dash-filters-sidebar',
        'sidebar-right' => 'components.dash-filters-sidebar',
    ];

    /**
     * Compila TODOS os blocos de filtros declarativos no template.
     * Aliases semanticos (mesmo compiler + renderers):
     *   <mad-dash-filters>      → dashboards (MadDashboard)
     *   <mad-grid-filters>      → listagens (MadDataGrid)
     *   <mad-kanban-filters>    → kanbans (MadKanban)
     *   <mad-calendar-filters>  → calendarios (MadComponent + MadFullCalendar)
     *   <mad-gantt-filters>     → gantts (futuro — placeholder)
     */
    public const TAG_ALIASES = ['dash', 'grid', 'kanban', 'calendar', 'gantt'];

    /**
     * Attribute matcher — lida com valores quoted contendo '>':
     * attr="val" | attr='val' | attr=word | @click="..." | :prop="..." | bool attr.
     *
     * Valor sem aspas segue o HTML: sem espaço, aspas, `=`, `<`, `>` nem crase.
     * Com `\S+` o backtracking aceitava `style="form"><mad-date-field` como um
     * valor sem aspas quando o campo vinha colado na abertura do bloco
     * (`<mad-grid-filters style="form"><mad-date-field … />`): o padrão do
     * bloco self-closing casava até o `/>` do CAMPO e o campo sumia da tela.
     */
    /**
     * Marcador de origem do Modo Vibe (MadSourceMarkers), abertura e fim. O
     * `e` depois do filtro entra possessivo (`?+`): devolvido no backtracking,
     * o lookahead de idempotência do wrap do dashboard deixava de ver o
     * `mad-dashf-main` e embrulhava duas vezes.
     */
    private const SRC_S = '(?:<!--mad:s\d+@[^>]*?-->)';
    private const SRC_E = '(?:<!--mad:e\d+@[^>]*?-->)';

    private const ATTR_PATTERN = '(?:\s+(?:@?:?[a-zA-Z0-9_:.-]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?))*';

    /**
     * Componente "host" de cada alias de filtro — o que o bloco filtra.
     * `dash` fica de fora de propósito: o host dele é a página inteira, não uma
     * tag única (ver wrapDashSidebarLayout).
     */
    public const FILTER_HOSTS = [
        'grid'     => 'mad-grid',
        'kanban'   => 'mad-kanban',
        'calendar' => 'mad-calendar',
        'gantt'    => 'mad-gantt',
    ];

    /**
     * Iça `<mad-{alias}-filters>` de DENTRO do host pra imediatamente ANTES dele.
     *
     * Por que existe: escrever o bloco de filtros dentro do componente que ele
     * filtra é a leitura intuitiva ("os filtros são da grid, logo moram na grid")
     * e era o erro nº 1 de posicionamento — medido em 400 páginas de produção
     * (jul/2026): 22 tinham `<mad-grid-filters>` dentro do `<mad-grid>`, e nas 22
     * os filtros **não renderizavam**. O motivo era invisível: o MadGridCompiler
     * roda ANTES do compiler de filtros e descarta todo o corpo da grid que não
     * seja coluna/ação — quando o MadDashFiltersCompiler chegava, a tag já tinha
     * sido apagada junto com o `<mad-grid>`. Sem erro, sem log, sem filtro.
     *
     * A correção é de POSIÇÃO, não de semântica: em vez de ensinar cada compiler
     * de host a entender filtros (4 compilers, 4 duplicações, 4 chances de
     * divergir), normaliza-se o template uma vez, antes de todo mundo. Do passo
     * seguinte em diante o pipeline inteiro só conhece a forma canônica.
     *
     * Roda no passo 0.85 do MadBlade — ANTES do wrap de sidebar (0.9), senão
     * `style="sidebar-*"` içado não encontraria mais o par (filters + host) que o
     * wrap procura. Idempotente: uma vez fora, o bloco não casa de novo.
     *
     * Só move o filtro do PRÓPRIO alias: um `<mad-dash-filters>` perdido dentro de
     * uma grid continua onde está (é outro componente, e mover seria adivinhar).
     */
    public static function hoistFiltersOutOfHost(string $template): string
    {
        foreach (self::FILTER_HOSTS as $alias => $host) {
            $open = '<mad-' . $alias . '-filters';
            if (strpos($template, $open) === false)   continue;
            if (strpos($template, '<' . $host) === false) continue;

            // (?![-\w]) e NÃO \b: `<mad-grid\b` casaria `<mad-grid-filters`, e
            // `<mad-calendar\b` casaria `<mad-calendar-toolbar`.
            // O marcador de origem do host (MAD_SOURCE_MARKERS) vai junto com a
            // tag, e o do filtro, junto com o filtro: o par de cada um continua
            // em volta da própria tag depois do içamento. Sem marcador os grupos
            // opcionais casam vazio.
            $template = preg_replace_callback(
                '#(' . self::SRC_S . '?)<' . $host . '(?![-\w])(' . self::ATTR_PATTERN . ')\s*>(.*?)</' . $host . '\s*>#s',
                static function (array $m) use ($alias, $host, $open): string {
                    $body = $m[3];
                    if (strpos($body, $open) === false) return $m[0];

                    $lifted = '';
                    $body = preg_replace_callback(
                        '#(?:<!--mad:s(\d+)@[^>]*?-->)?' . preg_quote($open, '#') . '(?![-\w])(' . self::ATTR_PATTERN . ')\s*'
                            . '(?:/\s*>|>(.*?)</mad-' . $alias . '-filters\s*>)(?(1)<!--mad:e\1@[^>]*?-->)#s',
                        static function (array $f) use (&$lifted): string {
                            $lifted .= $f[0];
                            return '';
                        },
                        $body
                    );
                    if ($lifted === '') return $m[0];

                    return $lifted . $m[1] . '<' . $host . $m[2] . '>' . $body . '</' . $host . '>';
                },
                $template
            );
        }

        return $template;
    }

    public static function compile(string $template): string
    {
        // Trigger check rapido — qualquer prefix conhecido?
        $hit = false;
        foreach (self::TAG_ALIASES as $a) {
            if (strpos($template, '<mad-' . $a . '-filters') !== false) {
                $hit = true; break;
            }
        }
        if (!$hit) return $template;

        // 0. <mad-grid-filters style="sidebar-*"> em LISTAGEM: o renderer da
        //    sidebar exige um wrapper de coluna (.mad-gridf-layout-left|right)
        //    envolvendo sidebar + grid. Em dashboards o proprio fluxo do
        //    dashboard emite o wrapper; em listagens ninguem emitia e a
        //    sidebar empilhava full-width. Aqui embrulhamos o par
        //    (filters + <mad-grid> seguinte) automaticamente.
        $template = self::wrapGridSidebarLayout($template);
        $template = self::wrapDashSidebarLayout($template);

        $alt = implode('|', self::TAG_ALIASES); // (dash|grid|kanban|calendar|gantt)

        // Self-closing: <mad-{alt}-filters ... /> — sem filhos, fields vazio.
        // ATTR_PATTERN (nao [^>]*) pra nao truncar em label="a > b".
        $template = preg_replace_callback(
            '#<mad-(?:' . $alt . ')-filters(' . self::ATTR_PATTERN . ')\s*/\s*>#s',
            function ($m) {
                $wrapperAttrs = self::parseAttrs($m[1] ?? '');
                return self::buildOutput($wrapperAttrs, []);
            },
            $template
        );

        // Forma com filhos: <mad-{alt}-filters ...>...</mad-{alt}-filters>
        return preg_replace_callback(
            '#<mad-(' . $alt . ')-filters(' . self::ATTR_PATTERN . ')\s*>(.*?)</mad-\1-filters>#s',
            function ($m) {
                $wrapperAttrs = self::parseAttrs($m[2] ?? '');
                [$inner, $paths] = self::relationFieldNames($m[3] ?? '');
                $fields = self::parseInnerTags($inner);
                if ($paths !== []) {
                    foreach ($fields as $i => $f) {
                        $name = (string) ($f['attrs']['name'] ?? '');
                        if (isset($paths[$name])) {
                            $fields[$i]['path'] = $paths[$name];
                        }
                    }
                }
                // Preserva inner cru pra renderers que suportam layout="custom"
                // (form/drawer/modal/sidebar). Permite uso de <mad-form-grid>,
                // <mad-form-section>, <mad-tabs>, etc. dentro do wrapper.
                $wrapperAttrs['_raw_inner_b64'] = base64_encode($inner);
                return self::buildOutput($wrapperAttrs, $fields);
            },
            $template
        );
    }

    /**
     * Campo cujo `name` é uma coluna de tabela ligada (`pessoa->celular`,
     * `{pessoa->pais->nome}`, fórum #566): o PHP não tem prop com `->` no
     * nome, então o campo passa a mandar a prop `pessoa__celular` (a que o
     * MadBuilder declara) e o caminho vai junto nos metadados do campo — o
     * filtro automático segue a relação ({@see \Mad\Filters\MadFiltersTrait}).
     * O `depends-on` de um combo irmão que copiava esse nome segue junto.
     * Nome simples, máscara ou caminho com mais saltos que o teto: intocado.
     *
     * @return array{0:string,1:array<string,string>} [miolo, prop => caminho]
     */
    private static function relationFieldNames(string $inner): array
    {
        if (strpos($inner, '->') === false) {
            return [$inner, []];
        }

        $tags  = implode('|', array_map(static fn ($t) => preg_quote($t, '#'), array_keys(self::TAG_TYPES)));
        $tagRe = '#<(' . $tags . ')(?=[\s/>])(' . self::ATTR_PATTERN . ')(\s*/?\s*>)#s';
        $paths = [];

        $rename = static function (string $attr, string $attrs, callable $to): string {
            return preg_replace_callback(
                '/(\s' . preg_quote($attr, '/') . '\s*=\s*)(["\'])(.*?)\2/s',
                static fn ($a) => $a[1] . $a[2] . $to($a[3]) . $a[2],
                $attrs,
                1
            ) ?? $attrs;
        };

        $inner = preg_replace_callback($tagRe, static function ($m) use (&$paths, $rename) {
            $attrs = $rename('name', $m[2], static function (string $value) use (&$paths): string {
                $parts = \Mad\Database\RelationPath::parts($value);
                if ($parts === null || count($parts) - 1 > \Mad\Database\RelationPath::MAX_HOPS) {
                    return $value;
                }
                $prop = \Mad\Database\RelationPath::propName($parts);
                $paths[$prop] = implode('->', $parts);

                return $prop;
            });

            return '<' . $m[1] . $attrs . $m[3];
        }, $inner) ?? $inner;

        if ($paths !== []) {
            $props = array_flip($paths);
            $inner = preg_replace_callback($tagRe, static function ($m) use ($props, $rename) {
                $attrs = $rename('depends-on', $m[2], static function (string $value) use ($props): string {
                    $parts = \Mad\Database\RelationPath::parts($value);

                    return $parts !== null ? ($props[implode('->', $parts)] ?? $value) : $value;
                });

                return '<' . $m[1] . $attrs . $m[3];
            }, $inner) ?? $inner;
        }

        return [$inner, $paths];
    }

    /**
     * Embrulha <mad-grid-filters style="sidebar-*"> + o <mad-grid> seguinte no
     * layout de coluna (.mad-gridf-layout-left|right + .mad-gridf-main). O
     * main leva order:3 (a sidebar emite order:1/left ou order:4/right — mesmo
     * contrato do dashboard). Se o autor ja embrulhou na mao (qualquer coisa
     * entre o filters e o grid), o pattern nao casa e nada muda.
     *
     * PRECISA rodar ANTES do MadGridCompiler (que consome a tag <mad-grid>) —
     * por isso o MadBlade chama este metodo no passo 0.9, alem do fallback
     * dentro de compile() (idempotente: uma vez embrulhado, nao casa de novo).
     */
    public static function wrapGridSidebarLayout(string $template): string
    {
        if (strpos($template, '<mad-grid-filters') === false) {
            return $template;
        }

        return preg_replace_callback(
            // Marcadores de origem (MAD_SOURCE_MARKERS) entre o filtro e a grade
            // ficam cada um com a sua tag, dentro da coluna certa do layout.
            '#(' . self::SRC_S . '?(?:<mad-grid-filters' . self::ATTR_PATTERN . '\s*>.*?</mad-grid-filters>'
                . '|<mad-grid-filters' . self::ATTR_PATTERN . '\s*/\s*>)' . self::SRC_E . '?)'
                . '\s*(' . self::SRC_S . '?<mad-grid\b.*?</mad-grid>' . self::SRC_E . '?)#s',
            function ($m) {
                if (!preg_match('#style\s*=\s*["\']sidebar-(left|right)["\']#', $m[1], $s)) {
                    return $m[0];
                }
                return '<div class="mad-gridf-layout-' . $s[1] . '">'
                    . $m[1]
                    . '<div class="mad-gridf-main" style="order:3;">' . $m[2] . '</div>'
                    . '</div>';
            },
            $template
        );
    }

    /**
     * Embrulha <mad-dash-filters style="sidebar-*"> + TODO o conteudo seguinte
     * (ate </mad-page-content>) no layout de coluna .mad-dashf-layout-left|right.
     * No dashboard o "main" nao e uma tag unica como o <mad-grid> da listagem —
     * e o resto da pagina (KPIs, charts, grids) — por isso o wrap fecha no
     * </mad-page-content>. Sem isto o estilo degrada pra painel empilhado
     * full-width (o enum aceitava sidebar-left/right mas nada montava a coluna).
     *
     * Roda no passo 0.9 do MadBlade (antes de qualquer compiler consumir tags)
     * + fallback dentro de compile(). Idempotente: o lookahead pula quando o
     * conteudo seguinte ja e o <div class="mad-dashf-main"> de um wrap anterior.
     */
    public static function wrapDashSidebarLayout(string $template): string
    {
        if (strpos($template, '<mad-dash-filters') === false
            || strpos($template, 'sidebar-') === false) {
            return $template;
        }

        return preg_replace_callback(
            '#(' . self::SRC_S . '?(?:<mad-dash-filters' . self::ATTR_PATTERN . '\s*>.*?</mad-dash-filters>'
                . '|<mad-dash-filters' . self::ATTR_PATTERN . '\s*/\s*>)' . self::SRC_E . '?+)'
                . '(?!\s*<div class="mad-dashf-main")'
                . '\s*(.*?)(</mad-page-content>)#s',
            function ($m) {
                if (!preg_match('#style\s*=\s*["\']sidebar-(left|right)["\']#', $m[1], $s)) {
                    return $m[0];
                }
                return '<div class="mad-dashf-layout-' . $s[1] . '">'
                    . $m[1]
                    . '<div class="mad-dashf-main" style="order:3;">' . $m[2] . '</div>'
                    . '</div>' . $m[3];
            },
            $template
        );
    }

    /** Miolo da tag sem nada além de espaço, `{{-- --}}` e `<!-- -->`? */
    private static function innerIsBlank(string $b64): bool
    {
        if ($b64 === '') {
            return true;
        }
        $inner = (string) base64_decode($b64, true);
        $inner = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/<!--.*?-->/s'], '', $inner);

        return trim($inner) === '';
    }

    /**
     * Parses inner HTML, extracting metadata for each known native filter tag.
     */
    private static function parseInnerTags(string $inner): array
    {
        $fields = [];
        $tagAlt = implode('|', array_map('preg_quote', self::FILTER_TAGS));

        $attrPattern = self::ATTR_PATTERN;

        // Self-closing: <mad-X ATTRS />  OR open-close: <mad-X ATTRS>...</mad-X>
        $patternSelf  = '#<(' . $tagAlt . ')(' . $attrPattern . ')\s*/\s*>#s';
        $patternBlock = '#<(' . $tagAlt . ')(' . $attrPattern . ')\s*>(.*?)</\1>#s';

        $positions = [];

        if (preg_match_all($patternSelf, $inner, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $match) {
                $positions[$match[0][1]] = [
                    'tag'      => $match[1][0],
                    'attrsStr' => $match[2][0] ?? '',
                    'inner'    => '',
                    'raw_html' => $match[0][0],
                ];
            }
        }

        if (preg_match_all($patternBlock, $inner, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $match) {
                $positions[$match[0][1]] = [
                    'tag'      => $match[1][0],
                    'attrsStr' => $match[2][0] ?? '',
                    'inner'    => $match[3][0] ?? '',
                    'raw_html' => $match[0][0],
                ];
            }
        }

        // Tag aberta sem '/>' nem '</tag>': trata como void — antes o campo
        // sumia do render silenciosamente. Offsets ja capturados (abertura de
        // block-form) sao pulados.
        $patternOpen = '#<(' . $tagAlt . ')(' . $attrPattern . ')\s*>#s';
        if (preg_match_all($patternOpen, $inner, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $match) {
                $off = $match[0][1];
                if (isset($positions[$off])) continue;
                $positions[$off] = [
                    'tag'      => $match[1][0],
                    'attrsStr' => $match[2][0] ?? '',
                    'inner'    => '',
                    'raw_html' => $match[0][0],
                ];
            }
        }

        ksort($positions);

        // Condição Blade em volta de cada campo (`@if`/`@can`/… entre as tags):
        // o bloco é trocado inteiro por PHP e o texto entre os campos some —
        // sem isto o `@if` sumia junto e o campo aparecia para todos (#354).
        $whens = self::fieldConditions($inner, $positions);

        foreach ($positions as $pos => $data) {
            $attrs = self::parseAttrs($data['attrsStr']);

            // `filter-op` e instrucao pro WHERE do host, nao atributo do input:
            // sai do HTML re-renderizado (senao vazaria como atributo
            // desconhecido no DOM) e vira mapa coluna=>operador, consumido por
            // MadFiltersTrait::declareFilterOps.
            $rawHtml = $data['raw_html'];
            if (isset($attrs['filter-op'])) {
                $rawHtml = preg_replace('/\s*filter-op\s*=\s*(?:"[^"]*"|\'[^\']*\'|\S+)/', '', $rawHtml);
            }
            // Select opcional sem placeholder ganha a opção vazia "Todos" (#74).
            // Sem ela o navegador marca a 1ª opção e qualquer "Aplicar" da barra
            // (um form só para todos os filtros) enviava esse valor: a lista
            // filtrava sozinha e "Limpar filtros" não tinha para onde voltar.
            // Expressão (não texto) para seguir o idioma de quem abre a tela.
            if ($data['tag'] === 'mad-select-field' && self::selectNeedsEmptyOption($attrs)) {
                $rawHtml = preg_replace('#^<mad-select-field\b#', '<mad-select-field :placeholder="mad_t(\'mad.dashf.all\')"', $rawHtml, 1);
            }

            $field = [
                'tag'      => $data['tag'],
                'type'     => self::TAG_TYPES[$data['tag']] ?? 'unknown',
                'attrs'    => $attrs,
                // base64-encoded HTML — necessario porque steps subsequentes do
                // MadBlade::compileString fazem str_replace('<mad-', '<x-') no
                // template inteiro, incluindo strings PHP. Renderer decodifica
                // antes de passar pra MadBlade::renderString.
                'raw_html_b64' => base64_encode($rawHtml),
                'inner_b64'    => base64_encode($data['inner']),
            ];
            if (($whens[$pos] ?? '') !== '') {
                // Expressão PHP (não literal): o buildOutput a avalia no render.
                $field['when'] = $whens[$pos];
            }
            $fields[] = $field;
        }

        return $fields;
    }

    /** Diretivas de condição: abertura e ramo recebem expressão; `else`/`end*` não. */
    private const CONDITION_OPEN = ['if', 'unless', 'can', 'cannot', 'canany', 'isset', 'empty', 'auth', 'guest'];
    private const CONDITION_BRANCH = ['elseif', 'elsecan', 'elsecannot', 'elsecanany', 'elseauth', 'elseguest'];
    private const CONDITION_END = ['endif', 'endunless', 'endcan', 'endcannot', 'endcanany', 'endisset', 'endempty', 'endauth', 'endguest'];

    /**
     * A condição (expressão PHP) em volta de cada campo, por offset — '' quando
     * o campo não está dentro de nenhuma. Lê só o texto ENTRE os campos (o
     * miolo de um campo, como os `@foreach` das opções de um select, é dele).
     * Diretiva desconhecida ou bloco desequilibrado não muda nada: o campo
     * aparece, como sempre apareceu.
     *
     * @param array<int,array{raw_html:string}> $positions offset => campo (em ordem)
     * @return array<int,string>
     */
    private static function fieldConditions(string $inner, array $positions): array
    {
        if (strpos($inner, '@') === false) {
            return [];
        }
        $out   = [];
        $stack = [];   // cada nível: ['prior' => [cond...], 'cur' => cond]
        $from  = 0;
        foreach ($positions as $pos => $data) {
            if ($pos < $from) {
                continue;   // dentro de um campo já lido
            }
            foreach (self::scanDirectives(substr($inner, $from, $pos - $from)) as [$name, $args]) {
                if (in_array($name, self::CONDITION_OPEN, true)) {
                    $stack[] = ['prior' => [], 'cur' => self::conditionOf($name, $args)];
                } elseif ($stack === []) {
                    continue;
                } elseif (in_array($name, self::CONDITION_BRANCH, true) || $name === 'else') {
                    $top = array_pop($stack);
                    $top['prior'][] = $top['cur'];
                    $top['cur'] = $name === 'else' ? 'true' : self::conditionOf($name, $args);
                    $stack[] = $top;
                } elseif (in_array($name, self::CONDITION_END, true)) {
                    array_pop($stack);
                }
            }
            $parts = [];
            foreach ($stack as $level) {
                foreach ($level['prior'] as $p) {
                    $parts[] = '!(' . $p . ')';
                }
                if ($level['cur'] !== 'true') {
                    $parts[] = '(' . $level['cur'] . ')';
                }
            }
            $out[$pos] = implode(' && ', $parts);
            $from = $pos + strlen($data['raw_html']);
        }

        return $out;
    }

    /**
     * Diretivas de condição de um trecho, em ordem: [nome, argumentos sem os
     * parênteses de fora | null]. `@@if` (escapado) não conta.
     *
     * @return list<array{0:string,1:?string}>
     */
    private static function scanDirectives(string $text): array
    {
        $found = [];
        if (!preg_match_all('/(?<![@\w])@(\w+)/', $text, $m, PREG_OFFSET_CAPTURE)) {
            return $found;
        }
        $known = array_merge(self::CONDITION_OPEN, self::CONDITION_BRANCH, self::CONDITION_END, ['else']);
        foreach ($m[1] as [$name, $off]) {
            $name = strtolower($name);
            if (!in_array($name, $known, true)) {
                continue;
            }
            $i = $off + strlen($name);
            while ($i < strlen($text) && ctype_space($text[$i])) {
                $i++;
            }
            $found[] = [$name, ($text[$i] ?? '') === '(' ? self::balancedArgs($text, $i) : null];
        }

        return $found;
    }

    /** O que está entre o `(` em $open e o `)` que o fecha (aspas respeitadas). */
    private static function balancedArgs(string $text, int $open): ?string
    {
        $depth = 0;
        $quote = null;
        for ($i = $open, $n = strlen($text); $i < $n; $i++) {
            $c = $text[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')' && --$depth === 0) {
                return substr($text, $open + 1, $i - $open - 1);
            }
        }

        return null;
    }

    /** A expressão PHP que a diretiva testa (a mesma que o Blade compila). */
    private static function conditionOf(string $name, ?string $args): string
    {
        $args  = trim((string) $args);
        $gate  = 'app(\Illuminate\Contracts\Auth\Access\Gate::class)';
        $guard = 'auth()->guard(' . $args . ')';

        return match ($name) {
            'if', 'elseif'         => $args !== '' ? $args : 'true',
            'unless'               => '!(' . ($args !== '' ? $args : 'false') . ')',
            'can', 'elsecan'       => $gate . '->check(' . $args . ')',
            'cannot', 'elsecannot' => $gate . '->denies(' . $args . ')',
            'canany', 'elsecanany' => $gate . '->any(' . $args . ')',
            'isset'                => 'isset(' . $args . ')',
            'empty'                => 'empty(' . $args . ')',
            'auth', 'elseauth'     => $guard . '->check()',
            'guest', 'elseguest'   => $guard . '->guest()',
            default                => 'true',
        };
    }

    /**
     * Parses an HTML attributes string into a name=>value array.
     * Preserves :prefix (bind) and @prefix (alpine) in attribute names.
     * Values stored as literal strings (without surrounding quotes).
     */
    /**
     * Select de filtro precisa da opção vazia? Não quando o autor já deu um
     * placeholder, quando é obrigatório (vazio não é escolha válida) ou de
     * seleção múltipla (lá "nada marcado" já é o vazio).
     */
    private static function selectNeedsEmptyOption(array $attrs): bool
    {
        if (isset($attrs['placeholder']) || isset($attrs[':placeholder'])) {
            return false;
        }
        foreach (['required', 'multiple'] as $flag) {
            if (isset($attrs[$flag]) && $attrs[$flag] !== 'false') {
                return false;
            }
            if (isset($attrs[':' . $flag]) && trim((string) $attrs[':' . $flag]) !== 'false') {
                return false;
            }
        }

        return true;
    }

    public static function parseAttrs(string $str): array
    {
        $attrs = [];
        $pattern = '/(@?:?[\w\-]+(?::[\w\-]+)?)' .       // name (incl colons, dashes)
                   '(?:\s*=\s*' .
                       '(?:"([^"]*)"|\'([^\']*)\'|(\S+))' . // double / single / unquoted
                   ')?/';
        // UNMATCHED_AS_NULL: distingue grupo nao-casado (null) de valor vazio
        // ('') — antes !empty() colapsava attr="0" e attr="" em boolean true.
        if (preg_match_all($pattern, $str, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL)) {
            foreach ($matches as $m) {
                $name = $m[1];
                if (isset($m[2])) {
                    $attrs[$name] = $m[2];
                } elseif (isset($m[3])) {
                    $attrs[$name] = $m[3];
                } elseif (isset($m[4])) {
                    $attrs[$name] = $m[4];
                } else {
                    $attrs[$name] = true;
                }
            }
        }
        return $attrs;
    }

    /**
     * Builds Blade output: declares $__dashFields, $__dashStyle, $__dashWrapper
     * and @includes the proper renderer.
     */
    /**
     * Textos do wrapper que aceitam expressao (`:title="__('Busca')"`, o modo
     * traduzivel do editor). Antes o `:title` virava a chave literal ':title'
     * e o titulo traduzido nunca aparecia — caia no "Filtros" padrao.
     */
    private const BOUND_TEXT_ATTRS = ['title', 'apply-label', 'clear-label'];

    /**
     * Rotulos e botoes do wrapper, comuns a todos os estilos (forum #65:
     * "Buscar"/"Limpar" no lugar de "Aplicar"/"Limpar tudo", sem "Atualizar",
     * sem a linha de cabecalho do estilo Formulario).
     *
     * @return array{apply: string, clearAll: string, clear: string, refresh: bool, header: bool}
     */
    public static function chrome(array $wrapper): array
    {
        $text = static function (string $k) use ($wrapper): string {
            $v = $wrapper[$k] ?? null;
            return is_scalar($v) && !is_bool($v) ? trim((string) $v) : '';
        };
        $flag = static function (string $k) use ($wrapper): bool {
            $v = $wrapper[$k] ?? null;
            if ($v === null || $v === false) return false;
            return $v === true || !in_array(strtolower(trim((string) $v)), ['false', '0'], true);
        };
        $apply = $text('apply-label');
        $clear = $text('clear-label');

        return [
            'apply'    => $apply !== '' ? $apply : mad_t('mad.btn.apply'),
            'clearAll' => $clear !== '' ? $clear : mad_t('mad.btn.clear_all'),
            'clear'    => $clear !== '' ? $clear : mad_t('mad.btn.clear'),
            'refresh'  => !$flag('no-refresh'),
            'header'   => !$flag('no-header'),
        ];
    }

    /**
     * Variáveis da view que contém o bloco de filtros, para renderizar cada
     * campo com elas.
     *
     * Os renderers (`components.dash-filters-*`) desenham cada campo com um
     * `MadBlade::renderString()` à parte, que nasce sem escopo: um
     * `:filters="[['id', 'in', $projetoIds]]"` ou `:filters="$that->visiveis()"`
     * dentro de `<mad-kanban-filters>`/`<mad-grid-filters>`/`<mad-dash-filters>`
     * quebrava a tela com "Undefined variable" (#468). O renderer chega pelo
     * `@include`, que já traz as variáveis da view; aqui sai o que é do Blade
     * (`__env`, `__data`…) e os argumentos do próprio include.
     *
     * @param array<string,mixed> $vars get_defined_vars() do renderer
     * @return array<string,mixed>
     */
    public static function viewScope(array $vars): array
    {
        foreach (array_keys($vars) as $k) {
            if (!is_string($k) || str_starts_with($k, '__') || in_array($k, ['fields', 'style', 'wrapper'], true)) {
                unset($vars[$k]);
            }
        }

        return $vars;
    }

    private static function buildOutput(array $wrapperAttrs, array $fields): string
    {
        // Sem nenhum filtro declarado (tag vazia, só com comentários/blocos da
        // plataforma, ou self-closing), a barra virava uma faixa com só
        // "Atualizar" e "Limpar" — espaço ocupado sugerindo filtros que não
        // existem. Conteúdo próprio (layout custom) continua renderizando.
        if ($fields === [] && self::innerIsBlank((string) ($wrapperAttrs['_raw_inner_b64'] ?? ''))) {
            return '';
        }

        $style = (string) ($wrapperAttrs['style'] ?? 'toolbar');
        $renderer = self::STYLE_RENDERERS[$style] ?? self::STYLE_RENDERERS['toolbar'];

        // `:attr="expr"` dos textos vira PHP avaliado no render; o resto segue
        // literal. Expressao do proprio autor da tela, como qualquer `{{ }}`.
        $bound = [];
        foreach (self::BOUND_TEXT_ATTRS as $name) {
            $expr = $wrapperAttrs[':' . $name] ?? null;
            unset($wrapperAttrs[':' . $name]);
            if (is_string($expr) && trim($expr) !== '') {
                $bound[] = var_export($name, true) . ' => (' . $expr . ')';
                unset($wrapperAttrs[$name]);
            }
        }

        // Serialize fields + wrapper as PHP literals via var_export
        // Note: raw_html may contain double quotes; var_export handles by single-quoting strings.
        // Campo dentro de `@if`/`@can`/…: entra só quando a condição vale, e o
        // host fica sabendo dos escondidos (o valor do navegador não filtra).
        [$fieldsPhp, $whenPhp] = self::exportFields($fields);
        $wrapperPhp = self::exportArray($wrapperAttrs);
        if ($bound) {
            $wrapperPhp = 'array_merge(' . $wrapperPhp . ', [' . implode(', ', $bound) . '])';
        }

        // Operadores declarados no blade (`filter-op=`) → host. Emitido aqui,
        // no bloco comum, e nao em cada renderer de estilo: sao 8 estilos, e
        // um esquecido viraria filtro que ignora o operador em silencio.
        $opsPhp = self::exportArray(self::filterOpsOf($fields));

        // Campo com nome que a tela não recebe do navegador (`user_id`): a tela
        // que guarda o filtro em `filtro__user_id` troca o nome no desenho. Barra
        // sem nome desses sai igual.
        $namesPhp = \Mad\Filters\RefusedFilterNames::inFields($fields) === [] ? '' :
            "    if (\$__dashHost && method_exists(\$__dashHost, 'refusedFilterFields')) {\n"
            . "        [\$__dashFields, \$__dashWrapper] = \$__dashHost->refusedFilterFields(\$__dashFields, \$__dashWrapper);\n"
            . "    }\n";

        // PHP CRU (tag de abertura + tag de fechamento), NUNCA `@php`/`@endphp`.
        // Não é estilo: é correção de bug. O `storePhpBlocks()` do Blade casa
        // `/(?<!@)@php(.*?)@endphp/s` — não-guloso a partir do PRIMEIRO `@php`,
        // sem distinguir a forma shorthand `@php(<expr>)` da forma de bloco.
        // Se o template do usuário tiver um `@php($x = 1)` em qualquer ponto
        // ANTES deste bloco, o match começa lá e termina no `@endphp` daqui: o
        // span inteiro é reemitido como UM bloco só, o `; ` + fechamento que o
        // shorthand geraria some, a abertura fica colada no `(` (deixa de ser
        // tag de abertura válida) e todo o PHP gerado — o bloco de filtros
        // inclusive — vaza como HTML. Página quebrada, sem erro de compilação
        // que aponte a causa. Emitindo PHP cru não existe `@endphp` pra
        // ancorar o match: o shorthand do usuário compila normalmente e este
        // bloco atravessa o token_get_all como PHP real (mesmo contrato dos
        // demais compilers MAD que emitem PHP, ex. MadGridCompiler).
        //
        // Tela aberta dentro da linha de uma listagem (`<mad-row-expand>`,
        // X-Mad-Embed: row): o bloco inteiro some — a linha já é o filtro.
        // Nada é declarado ao host: sem campos, sem `required` travando a carga.
        return "<?php if (!\\Mad\\Ui\\MadTransporter::hidesFilters()):\n"
             . $whenPhp
             . "    \$__dashFields  = {$fieldsPhp};\n"
             . "    \$__dashStyle   = " . var_export($style, true) . ";\n"
             . "    \$__dashWrapper = {$wrapperPhp};\n"
             . "    \$__dashOps     = {$opsPhp};\n"
             . "    \$__dashHost    = \\Mad\\Component\\MadRenderContext::getComponent();\n"
             . $namesPhp
             . "    if (\$__dashOps && \$__dashHost && method_exists(\$__dashHost, 'declareFilterOps')) {\n"
             . "        \$__dashHost->declareFilterOps(\$__dashOps);\n"
             . "    }\n"
             // Filtros ativos como TEXTO, para o {FILTERS} das bandas do PDF
             // exportado pela grade. O method_exists degrada pra nada em app
             // com view compilada antiga — o `view:clear` do republish liga.
             . "    if (\$__dashHost && method_exists(\$__dashHost, 'declareFilterFields')) {\n"
             . "        \$__dashHost->declareFilterFields(\$__dashFields);\n"
             . "    }\n"
             . "?>\n"
             . "@include('{$renderer}', ['fields' => \$__dashFields, 'style' => \$__dashStyle, 'wrapper' => \$__dashWrapper])"
             . "<?php endif; ?>";
    }

    /**
     * Os campos como PHP: o literal de sempre quando nenhum tem condição; com
     * condição, cada uma avaliada uma vez (`$__dashWhenN`), o campo espalhado
     * só quando vale e os escondidos avisados ao host (`hideFilterFields`).
     *
     * @return array{0:string,1:string} [array de campos, PHP que vem antes]
     */
    private static function exportFields(array $fields): array
    {
        if (array_filter($fields, static fn ($f) => isset($f['when'])) === []) {
            return [self::exportArray($fields), ''];
        }

        $pre   = "    \$__dashHidden = [];\n";
        $parts = [];
        foreach (array_values($fields) as $i => $f) {
            $when = $f['when'] ?? null;
            unset($f['when']);
            if ($when === null) {
                $parts[] = self::exportArray($f);
                continue;
            }
            $var  = '$__dashWhen' . $i;
            $pre .= "    {$var} = (bool) ({$when});\n";
            $names = [];
            foreach (['name', 'name_start', 'name_end', 'name-start', 'name-end'] as $k) {
                if (is_string($f['attrs'][$k] ?? null) && $f['attrs'][$k] !== '') {
                    $names[] = $f['attrs'][$k];
                }
            }
            if ($names !== []) {
                $pre .= "    if (!{$var}) { array_push(\$__dashHidden, ..." . self::exportArray($names) . "); }\n";
            }
            $parts[] = '...(' . $var . ' ? [' . self::exportArray($f) . '] : [])';
        }
        $pre .= "    \$__dashCond = \\Mad\\Component\\MadRenderContext::getComponent();\n"
              . "    if (\$__dashCond && method_exists(\$__dashCond, 'hideFilterFields')) {\n"
              . "        \$__dashCond->hideFilterFields(\$__dashHidden);\n"
              . "    }\n";

        return ['[' . implode(', ', $parts) . ']', $pre];
    }

    /**
     * Troca o nome dos campos (`$map`: coluna => propriedade) nos metadados, no
     * HTML de cada campo e no miolo cru dos layouts próprios.
     *
     * @param array<int,array<string,mixed>> $fields
     * @param array<string,mixed>            $wrapper
     * @param array<string,string>           $map
     * @return array{0:array<int,array<string,mixed>>,1:array<string,mixed>}
     */
    public static function renameFields(array $fields, array $wrapper, array $map): array
    {
        $tags = array_keys(self::TAG_TYPES);
        $html = static fn (string $b64): string => base64_encode(\Mad\Filters\RefusedFilterNames::renameHtml(
            (string) base64_decode($b64),
            $tags,
            self::ATTR_PATTERN,
            $map
        ));
        foreach ($fields as $i => $f) {
            $fields[$i]['attrs'] = \Mad\Filters\RefusedFilterNames::renameAttrs($f['attrs'] ?? [], $map);
            if (isset($f['raw_html_b64'])) {
                $fields[$i]['raw_html_b64'] = $html((string) $f['raw_html_b64']);
            }
        }
        if (isset($wrapper['_raw_inner_b64'])) {
            $wrapper['_raw_inner_b64'] = $html((string) $wrapper['_raw_inner_b64']);
        }

        return [$fields, $wrapper];
    }

    /**
     * Mapa coluna => operador a partir dos campos parseados.
     *
     * @param array<int,array<string,mixed>> $fields
     * @return array<string,string>
     */
    private static function filterOpsOf(array $fields): array
    {
        $ops = [];
        foreach ($fields as $f) {
            $name = (string) ($f['attrs']['name'] ?? '');
            $op   = $f['attrs']['filter-op'] ?? '';
            if ($name === '' || !is_string($op) || $op === '') continue;
            $ops[$name] = $op;
        }

        return $ops;
    }

    /**
     * Exporta array como literal PHP short-syntax. Recursivo, sem regex
     * pos-var_export — valores contendo "array (" ou newline+")" corrompiam
     * o PHP compilado com a abordagem antiga.
     */
    public static function exportArray(array $arr): string
    {
        $parts = [];
        foreach ($arr as $k => $v) {
            $key = var_export($k, true);
            if (is_array($v)) {
                $val = self::exportArray($v);
            } elseif (is_scalar($v) || $v === null) {
                $val = var_export($v, true);
            } else {
                $val = var_export((string) $v, true);
            }
            $parts[] = $key . ' => ' . $val;
        }
        return '[' . implode(', ', $parts) . ']';
    }
}
