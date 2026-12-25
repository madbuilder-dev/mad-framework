<?php
namespace Mad\View;
use Mad\Component\MadComponent;
use Mad\Grid\MadGridCompiler;
use Mad\Ui\MadAction;


use Illuminate\View\Compilers\BladeCompiler;

/**
 * MadBladeCompiler — BladeCompiler do Illuminate com o pipeline MAD:
 * compilers de tags (<mad-grid>, <mad-kanban>...), alias <mad-xxx> → <x-xxx>,
 * compilação própria de componentes (semântica clássica: todo atributo vira
 * variável no template) e pós-passe mad:* → data-mad-*.
 *
 * F1-10: substitui o BladeOne. A compilação nativa de <x-...> do Illuminate
 * (ComponentTagCompiler, que exige @props/classe) fica DESLIGADA — o
 * compileComponents() abaixo emite $__env->startComponent()/renderComponent()
 * (API clássica do Factory), preservando o contrato dos ~100 templates mad-*.
 */
class MadBladeCompiler extends BladeCompiler
{
    /** Desliga o ComponentTagCompiler nativo — <x-*> é nosso. */
    protected $compilesComponentTags = false;

    /** Diretório de views do app — só views dali ganham marcador de origem. */
    protected ?string $appViewsPath = null;

    public function setAppViewsPath(?string $path): void
    {
        $this->appViewsPath = $path;
    }

    /**
     * Com marcadores ligados, o compilado vai para OUTRO arquivo de cache: o
     * compilado sem marcador que já estava lá (mesmo mtime da view) não serve.
     * Desligado, o caminho é o de sempre.
     */
    public function getCompiledPath($path)
    {
        $compiled = parent::getCompiledPath($path);
        return MadSourceMarkers::enabled()
            ? substr($compiled, 0, -strlen('.' . $this->compiledExtension)) . '.src.' . $this->compiledExtension
            : $compiled;
    }

    /**
     * Compilado com data no futuro não vale (fórum #407). O Laravel carimba o
     * compilado com a data da view + 1 s; se a view chegou com a data adiantada
     * (zip extraído noutro fuso, cópia que preserva a hora), o compilado fica
     * no futuro e uma view nova publicada depois, com a hora certa, parece mais
     * velha que ele: a tela antiga continuava no ar. Folga de 1 min para
     * relógio e arredondamento.
     */
    public function isExpired($path)
    {
        if (parent::isExpired($path)) {
            return true;
        }

        try {
            return $this->files->lastModified($this->getCompiledPath($path)) > time() + 60;
        } catch (\ErrorException) {
            return true;
        }
    }

    /**
     * Nomes que a tela em compilação usa como campo EDITÁVEL (qualquer `<mad-*>`
     * com `name` que não seja o campo de exibição, `<input|select|textarea
     * name>` e `mad:model`). null fora de uma compilação. Ver whenServerFor().
     *
     * @var array<string, true>|null
     */
    private ?array $_whenEditable = null;

    /**
     * `{combo->campo}` lidos pelas condições `*-when` da tela em compilação
     * (fórum #478): combo => campos. Vai no `<mad-form>`, para o combo levar
     * também o que uma condição de FORA do formulário lê (botão do cabeçalho).
     *
     * @var array<string, list<string>>
     */
    private array $_whenRel = [];

    /**
     * A máscara de valores de atributo está ligada na compilação em curso? Fica
     * desligada na tela que já tem o texto dos marcadores (ver MASK_TAG).
     */
    private bool $_attrMask = false;

    public function compileString($value)
    {
        $this->_whenRel      = self::whenRelRefs((string) $value);
        $this->_whenEditable = self::editableNames($this->_whenRel ? self::withoutWhenRel((string) $value) : (string) $value);
        // 0. Marcadores de origem do Modo Vibe (MAD_SOURCE_MARKERS=1, só no
        //    Teste Online): <!--mad:s{n}@{view}--> em volta de cada <mad-*> da
        //    view do app, ANTES de qualquer precompiler mexer no texto — o
        //    ordinal é o da tag como o Studio a vê. Desligado, nada muda.
        if (MadSourceMarkers::enabled()) {
            $viewKey = MadSourceMarkers::viewKey(
                $this->getPath(),
                $this->appViewsPath ?? (function_exists('resource_path') ? resource_path('views') : null)
            );
            if ($viewKey !== null) {
                $value = MadSourceMarkers::annotate($value, $viewKey);
            }
        }

        // 0.85. Canonicaliza a POSIÇÃO do bloco de filtros: escrito DENTRO do
        //       componente que ele filtra (<mad-grid-filters> dentro de
        //       <mad-grid>, idem kanban/calendar/gantt), o bloco é içado pra
        //       imediatamente ANTES do host. Tem que ser o PRIMEIRO passo — a
        //       partir daqui todo o resto do pipeline (wrap de sidebar, o
        //       compiler do host, o compiler dos filtros) vê a forma canônica e
        //       não precisa saber que a outra existe.
        $value = \Mad\Dashboard\MadDashFiltersCompiler::hoistFiltersOutOfHost($value);

        // 0.86. "Visível para" (visible-groups / visible-users): a tag vira um
        //       `if` por usuário logado. Logo depois do içamento dos filtros (o
        //       filtro da grade restrita some junto) e ANTES de qualquer
        //       compiler consumir as tags — no render já seria tarde: o slot
        //       desenha os campos antes do template do bloco.
        $value = VisibleForCompiler::compile($value);

        // 0.9. <mad-grid-filters style="sidebar-*">: embrulha filters + o
        //      <mad-grid> seguinte no layout de coluna. TEM que rodar antes
        //      do MadGridCompiler — depois dele a tag <mad-grid> não existe
        //      mais e o wrap não teria como casar.
        if (strpos($value, '<mad-grid-filters') !== false) {
            $value = \Mad\Dashboard\MadDashFiltersCompiler::wrapGridSidebarLayout($value);
        }

        // 0.95. <mad-dash-filters style="sidebar-*">: embrulha filters + o resto
        //       do <mad-page-content> no layout de coluna do dashboard. Antes de
        //       qualquer compiler consumir as tags (o wrap fecha no
        //       </mad-page-content> literal).
        if (strpos($value, '<mad-dash-filters') !== false) {
            $value = \Mad\Dashboard\MadDashFiltersCompiler::wrapDashSidebarLayout($value);
        }

        // 1. Preprocessa <mad-grid>/<mad-col>/etc. → PHP puro (antes de qualquer outra coisa)
        $value = MadGridCompiler::compile($value);

        // 1.05. Preprocessa <mad-kanban>/<mad-kanban-card>/<mad-kanban-badge|meta|footer>.
        //       Substitui o antigo @include('components.kanban') por API declarativa.
        //       Lookahead nas regex evita conflito com <mad-kanban-filters> (tratado em 1.7).
        if (strpos($value, '<mad-kanban') !== false) {
            $value = \Mad\Calendar\MadKanbanCompiler::compile($value);
        }

        // 1.06. Preprocessa <mad-calendar>/<mad-calendar-toolbar|popover|resource|filter>.
        //       API Blade-first do MadCalendarComponent.
        //       Lookahead nas regex evita conflito com <mad-calendar-filters> (tratado em 1.7).
        if (strpos($value, '<mad-calendar') !== false) {
            $value = \Mad\Calendar\MadCalendarCompiler::compile($value);
        }

        // 1.07. Preprocessa <mad-gantt>/<mad-gantt-column|filter|header-action|baseline|holiday|resource|resource-filter|toolbar|popover>.
        //       API Blade-first do MadGanttComponent.
        //       Lookahead nas regex evita conflito com <mad-gantt-filters> (tratado em 1.7).
        if (strpos($value, '<mad-gantt') !== false) {
            $value = \Mad\Calendar\MadGanttCompiler::compile($value);
        }

        // 1.08. Preprocessa <mad-sheet>/<mad-sheet-col> (planilha de lançamento
        //       em lote). Lookahead nas regex evita casar <mad-sheet-col> na
        //       tag raiz.
        if (strpos($value, '<mad-sheet') !== false) {
            $value = \Mad\Sheet\MadSheetCompiler::compile($value);
        }

        // 1.09. Preprocessa <mad-reconcile> (conciliação two-panel).
        if (strpos($value, '<mad-reconcile') !== false) {
            $value = \Mad\Reconcile\MadReconcileCompiler::compile($value);
        }

        // 1.10. Preprocessa <mad-org-chart>/<mad-org-chart-card> (hierarquia
        //       visual). Lookahead nas regex evita casar a tag-filho.
        if (strpos($value, '<mad-org-chart') !== false) {
            $value = \Mad\OrgChart\MadOrgChartCompiler::compile($value);
        }

        // 1.11. Preprocessa <mad-pdv>/<mad-pdv-payment|action> (frente de
        //       caixa). API Blade-first do MadPdvComponent. Lookahead nas
        //       regex evita casar as sub-tags na tag raiz.
        if (strpos($value, '<mad-pdv') !== false) {
            $value = \Mad\Pdv\MadPdvCompiler::compile($value);
        }

        // 1.115. Preprocessa <mad-agenda>/<mad-agenda-event|toolbar> (agenda
        //        com uma coluna por recurso, Alpine). Lookahead nas regex
        //        evita casar as sub-tags na tag raiz.
        if (strpos($value, '<mad-agenda') !== false) {
            $value = \Mad\Agenda\MadAgendaCompiler::compile($value);
        }

        // 1.12. Desce o `submit` do <mad-form> para os <mad-btn type="submit">
        //       dentro dele, como perm-action. O botão "Salvar" é o único que
        //       não sabe o que faz: quem sabe é o formulário em volta, e no
        //       render é tarde (o slot renderiza ANTES do template do form).
        //       Sem isto, "Salvar" era o único botão sem como perguntar se o
        //       perfil permite incluir/editar.
        if (strpos($value, '<mad-form') !== false) {
            $value = \Mad\Security\MadPermissionCompiler::compile($value);
        }

        // 1.5. Preprocessa <mad-doc-repeater> do gerador de documentos.
        //      Converte em @foreach + acumuladores de agregados, publicando
        //      totais em $totals. Precisa rodar ANTES da etapa 3 (str_replace
        //      <mad- → <x-) senão a tag vira um componente Blade comum —
        //      que não consegue iterar o slot com $record por linha.
        if (strpos($value, '<mad-doc-repeater') !== false) {
            $value = \Mad\Doc\MadDocRepeaterCompiler::compile($value);
        }

        // 1.55. Valores ({{ }}) no meio dos parágrafos/títulos do documento não
        //       quebram a linha no hífen (OS-2026-0001) — ver MadDocRuntime::inline.
        if (strpos($value, '<mad-doc-text') !== false || strpos($value, '<mad-doc-heading') !== false) {
            $value = \Mad\Doc\MadDocRuntime::compileInlineEchoes($value);
        }

        // 1.6. Preprocessa <mad-doc-data-table> + filhos <mad-doc-data-table-column>.
        //      Mesma motivação do 1.5: agregamos os filhos em :columns="[…]"
        //      e emitimos um <x-doc-data-table> com :rows vindos da query do model
        //      (ou :rows literal como escape hatch).
        if (strpos($value, '<mad-doc-data-table') !== false) {
            $value = \Mad\Doc\MadDocTableCompiler::compile($value);
        }

        // 1.7. Preprocessa <mad-dash-filters style="..."> e aliases semanticos:
        //      <mad-grid-filters>, <mad-kanban-filters>, <mad-calendar-filters>,
        //      <mad-gantt-filters>. Mesmo compiler + renderers.
        if (strpos($value, '-filters') !== false
            && (strpos($value, '<mad-dash-filters') !== false
                || strpos($value, '<mad-grid-filters') !== false
                || strpos($value, '<mad-kanban-filters') !== false
                || strpos($value, '<mad-calendar-filters') !== false
                || strpos($value, '<mad-gantt-filters') !== false)) {
            $value = \Mad\Dashboard\MadDashFiltersCompiler::compile($value);
        }

        // 2. Normaliza <x-slot:name> → <x-slot name="name"> (sintaxe moderna)
        $value = preg_replace_callback(
            '/<x-slot:([a-zA-Z][a-zA-Z0-9_-]*)([\s\S]*?)>([\s\S]*?)<\/x-slot:\1>/s',
            fn($m) => '<x-slot name="' . $m[1] . '"' . $m[2] . '>' . $m[3] . '</x-slot>',
            $value
        );

        // 2.5. Extrai <mad-quick-form>...</mad-quick-form> de dentro de tags MAD de
        //      selecao e converte em props :no-results-quick-fields no pai.
        $value = \Mad\Form\MadQuickFormCompiler::process($value);

        // 2.55. Extrai filhos <fill> dos selects de banco e converte em
        //        :auto-fill="[...]" no pai. DEPOIS do quick-form (que reconcatena
        //        o corpo, preservando os <fill>) e ANTES do mapping mad→x.
        $value = \Mad\Form\MadAutoFillCompiler::process($value);

        // 2.56. Extrai o <mad-option-highlights> dos campos de banco (combo e
        //        buscas) e converte em :option-highlights="[...]" no pai. Depois
        //        do quick-form e do <fill>: os três convivem no mesmo campo.
        $value = \Mad\Form\MadOptionHighlightCompiler::process($value);

        // 2.6. Aliases de chart por tipo: <mad-{bar|line|pie|...|radar|mixed}-chart>
        //      → <mad-db-chart type="{tipo}">. Injeta type="..." preservando demais attrs.
        //      Só o nome da tag é trocado: os atributos ficam onde estão, então
        //      não há o que ler neles (um `/` num título, URL ou data URI
        //      impedia a troca quando a regex os percorria com `[^/>]*?`).
        $chartTypes = 'bar|line|pie|donut|rose|funnel|treemap|radar|mixed';
        $value = preg_replace(
            '#<mad-(' . $chartTypes . ')-chart(?=[\s/>])#',
            '<mad-db-chart type="$1"',
            $value
        );
        $value = preg_replace('#</mad-(' . $chartTypes . ')-chart>#s', '</mad-db-chart>', $value);

        // 2.9. Mascara o TEXTO dos valores de atributo das tags <mad-*>/<x-*>:
        //      as trocas dos passos 3 a 5 agem no arquivo inteiro e não sabem
        //      que estão dentro de aspas. `label="Veja <mad-btn close />"`
        //      virava um botão no meio da string PHP (a tela caía), `@php` virava
        //      bloco PHP e `mad:click=` virava `data-mad-click=`. Volta no fim.
        //      Tela que já tem o texto dos marcadores não é mascarada: a volta
        //      trocaria esse texto também.
        $outerMask       = $this->_attrMask;
        $this->_attrMask = strpos((string) $value, self::MASK_TAG) === false;
        if ($this->_attrMask) {
            $value = static::maskAttributeValues($value);
        }

        // 3. Converte <mad-xxx> → <x-xxx> (exceto as tags de grid já compiladas).
        //    Preserva Blade comments {{-- ... --}} — caso contrário, exemplos
        //    de uso dentro de comentários seriam compilados em invocações reais
        //    (e componentes que citam a si mesmos num exemplo vão recursar
        //    infinitamente). Extrai comentários, transforma, e restaura.
        $bladeComments = [];
        $value = preg_replace_callback('/\{\{--.*?--\}\}/s', function ($m) use (&$bladeComments) {
            $key = "\x00__MAD_BLADE_COMMENT_" . count($bladeComments) . "__\x00";
            $bladeComments[$key] = $m[0];
            return $key;
        }, $value);
        // Preserva blocos PHP — str_replace nao deve mexer em '<mad-...' que
        // aparece como literal de string dentro de blocos PHP do template
        // (ex: preg_replace com pattern '#<mad-tag\b#'). Sem isso, esses
        // literals viram '<x-tag' no PHP de runtime, contaminam o output de
        // helpers como renderString e o compileComponents seguinte enxerga
        // '<x-...' fora do contexto Blade — recusa-se a casar componentes ao
        // redor (body de <x-form> com a string literal nao bate o regex).
        $phpBlocks = [];
        $value = preg_replace_callback(
            '/(?:<\?(?:php|=)[\s\S]*?\?>)|(?:@php\b[\s\S]*?@endphp\b)/s',
            function ($m) use (&$phpBlocks) {
                $key = "\x00__MAD_PHP_BLOCK_" . count($phpBlocks) . "__\x00";
                $phpBlocks[$key] = $m[0];
                return $key;
            },
            $value
        );
        $value = str_replace('</mad-', '</x-', $value);
        $value = str_replace('<mad-',  '<x-',  $value);
        if ($phpBlocks) {
            $value = strtr($value, $phpBlocks);
        }
        if ($bladeComments) {
            $value = strtr($value, $bladeComments);
        }

        // 3.5. Compila componentes antes do token_get_all do BladeOne,
        //      pois blocos PHP gerados pelo MadGridCompiler fragmentam
        //      o HTML em multiplos T_INLINE_HTML, impedindo o regex de
        //      casar tags que abrem e fecham em segmentos diferentes.
        $value = $this->compileComponents($value);

        // 3.6. Dica com formatação escrita na tela (`title="<b>{{ $x }}</b>"`)
        //      numa tag comum: a formatação fica, o dado entra como texto.
        $value = \Mad\Support\MadTip::compileTags($value);

        // 4. BladeOne compila o resto
        $compiled = parent::compileString($value);

        // 5. Converte diretivas mad:* → atributos data-mad-* (HTML5)
        //    Protege blocos <pre>/<code> para não converter texto de documentação
        $preserved = [];
        $compiled = preg_replace_callback('/<(pre|code)\b[^>]*>[\s\S]*?<\/\1>/si', function ($m) use (&$preserved) {
            $key = '<!--MAD_PRE_' . count($preserved) . '-->';
            $preserved[$key] = $m[0];
            return $key;
        }, $compiled);

        $compiled = strtr($compiled, [
            'mad:click='          => 'data-mad-click=',
            'mad:model.live='     => 'data-mad-model-live=',
            'mad:model='          => 'data-mad-model=',
            'mad:submit='         => 'data-mad-submit=',
            'mad:change='         => 'data-mad-change=',
            'mad:loading.remove'  => 'data-mad-loading-remove',
            'mad:loading'         => 'data-mad-loading',
        ]);

        $compiled        = strtr($compiled, $preserved);
        $masked          = $this->_attrMask;
        $this->_attrMask = $outerMask;

        return $masked ? static::unmaskAttributeValues($compiled) : $compiled;
    }

    /**
     * Marcadores da máscara de valores de atributo: letras maiúsculas entre
     * dois `~`. Nenhuma função por onde o compilador passa o texto de um valor
     * muda esses caracteres (addslashes, var_export, trim, htmlspecialchars,
     * json_encode, a string JS do atributo), e nenhum é aspa, barra, cifrão ou
     * chave: a string PHP montada em volta do valor continua válida e o
     * marcador chega inteiro à volta. O `~` dos lados deixa o marcador fora de
     * palavra, como o caractere que ele guarda. A tela que já tem MASK_TAG
     * escrito não é mascarada.
     */
    private const MASK_TAG = 'MADMASK';
    private const MASK_LT  = '~MADMASKLT~';
    private const MASK_AT  = '~MADMASKAT~';
    private const MASK_CO  = '~MADMASKCO~';

    /**
     * Mascara, dentro dos valores entre aspas (simples ou duplas, literais ou
     * `:bound`) de cada tag `<mad-*>`/`<x-*>`, o que as trocas do arquivo
     * inteiro reconheceriam: `<` antes de `mad-`, `x-`, `/mad-`, `/x-` e `?`
     * (tag e PHP), `@` antes de `php`/`endphp`/`verbatim`/`endverbatim`, e o
     * `:` das diretivas que o passo 5 reescreve (`mad:click=`, `mad:model=`,
     * `mad:loading`…). O nome do atributo não é tocado (`mad:click="…"` segue
     * virando `data-mad-click`), nem `{{ }}`, nem o valor sem aspas, nem o
     * que está em comentário Blade e bloco PHP — que o passo 3 já guarda.
     * Template sem nada disso em valor sai igual, byte a byte.
     */
    protected static function maskAttributeValues(string $value): string
    {
        if (strpos($value, '<mad-') === false && strpos($value, '<x-') === false) {
            return $value;
        }
        $re      = '/\{\{--.*?--\}\}|<\?(?:php|=)[\s\S]*?\?>|@php\b[\s\S]*?@endphp\b|<(?:mad|x)-/s';
        $len     = strlen($value);
        $out     = '';
        $copied  = 0;     // até onde $value já foi para $out
        $changed = false;
        $pos     = 0;
        while ($pos < $len && preg_match($re, $value, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $pos = $m[0][1] + strlen($m[0][0]);
            if ($m[0][0][0] !== '<' || $m[0][0][1] === '?') {
                continue; // comentário Blade ou bloco PHP: fica como está
            }
            // Dentro da tag até o `>` fora de aspas. Um `<` fora de aspas é
            // outra tag (o valor sem aspas não é atributo para o compilador).
            $tagStart = $m[0][1];
            $edits    = [];   // [início do valor, fim do valor, texto mascarado]
            $closed   = false;
            while ($pos < $len) {
                $pos += strcspn($value, ">\"'{<", $pos);
                if ($pos >= $len) {
                    break;
                }
                $c = $value[$pos];
                if ($c === '>') {
                    $closed = true;
                    break;
                }
                if ($c === '<') {
                    break;
                }
                if ($c === '{') {
                    // `{{ expr }}` / `{!! expr !!}` como atributo: as aspas de
                    // dentro são do PHP, não delimitam valor.
                    $close = substr_compare($value, '{!!', $pos, 3) === 0 ? '!!}'
                        : (substr_compare($value, '{{', $pos, 2) === 0 ? '}}' : null);
                    $end   = $close === null ? false : strpos($value, $close, $pos + 2);
                    $pos   = $end === false ? $pos + 1 : $end + strlen($close);
                    continue;
                }
                $end = strpos($value, $c, $pos + 1);
                if ($end === false) {
                    $pos++;
                    break; // aspa sem fechamento
                }
                $inner  = substr($value, $pos + 1, $end - $pos - 1);
                $masked = self::maskAttrText($inner);
                if ($masked !== $inner) {
                    $edits[] = [$pos + 1, $end, $masked];
                }
                $pos = $end + 1;
            }
            // Só a tag que o compileComponents() compila (mesma gramática):
            // nela os valores viram string PHP. Tag quebrada (aspa sem par,
            // valor sem aspas) não compila — fica como sempre ficou.
            if ($edits && $closed
                && preg_match(self::TAG_GRAMMAR, substr($value, $tagStart, $pos - $tagStart + 1))) {
                foreach ($edits as [$from, $to, $masked]) {
                    $out    .= substr($value, $copied, $from - $copied) . $masked;
                    $copied  = $to;
                }
                $changed = true;
            }
        }

        return $changed ? $out . substr($value, $copied) : $value;
    }

    /**
     * Uma tag `<mad-*>`/`<x-*>` inteira, de `<` a `>`, que o compileComponents()
     * casa: os mesmos atributos do `$attr` de lá.
     */
    private const TAG_GRAMMAR = '/^<(?:mad|x)-[a-z0-9.-]+'
        . '(?:\s+(?:@?:?[a-zA-Z0-9_:.-]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'))?|\{\{[^}]*\}\}|\{!![^!]*!!\}))*\s*\/?>$/s';

    /** O texto de UM valor de atributo, mascarado (ver maskAttributeValues). */
    private static function maskAttrText(string $v): string
    {
        if (strpos($v, '<') !== false) {
            $v = (string) preg_replace('/<(?=\/?(?:mad|x)-|\?)/', self::MASK_LT, $v);
        }
        if (strpos($v, '@') !== false) {
            $v = (string) preg_replace('/@(?=(?:end)?(?:php|verbatim))/', self::MASK_AT, $v);
        }
        if (strpos($v, 'mad:') !== false) {
            // Só o que o strtr do passo 5 reescreveria: `Ahmad: gerente` fica.
            $v = (string) preg_replace('/(?<=mad):(?=click=|model\.live=|model=|submit=|change=|loading)/', self::MASK_CO, $v);
        }

        return $v;
    }

    /** Devolve o que maskAttributeValues() mascarou, depois de todas as trocas. */
    protected static function unmaskAttributeValues(string $compiled): string
    {
        if (strpos($compiled, '~' . self::MASK_TAG) === false) {
            return $compiled;
        }

        return strtr($compiled, [self::MASK_LT => '<', self::MASK_AT => '@', self::MASK_CO => ':']);
    }

    /**
     * Sobrescreve compileComponents para suportar:
     *  - Atributos multi-linha e '>' dentro de valores entre aspas
     *  - Named slots: <x-slot name="title">...</x-slot> dentro de <x-component>
     */
    protected function compileComponents($value)
    {
        // Atributos: sequência de name="val" | :name="expr" | @click="..." | mad:click="action" | name (booleano)
        // Permite espaços, quebras e '>' dentro das aspas.
        // O prefixo @?:? suporta Alpine directives (@click, @change, @mouseenter etc.)
        // Também aceita {{ expr }} e {!! expr !!} inline como atributos condicionais
        //   ex: {{ $isNew ? 'required' : '' }}
        $attr = '(?:\s+(?:@?:?[a-zA-Z0-9_:.-]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'))?|\{\{[^}]*\}\}|\{!![^!]*!!\}))*\s*';

        // ── Estratégia iterativa bottom-up ──────────────────────────────────
        // Compila de dentro para fora em múltiplas passadas:
        //  1. Self-closing: <x-component ... />
        //  2. Leaf components (sem <x-*> filhos): <x-component ...>...</x-component>
        //  3. Repete até não haver mais <x-*> tags
        // Evita o regex recursivo (?:(?!<\/x-\1>)[\s\S])* que estoura JIT stack.

        $compileSelfClosing = function (array $match): string {
            $paramsCompiled = $this->parseParams($match[2] ?? '', $match[1] ?? '');
            $template       = static::resolveComponentTemplate($match[1]);
            return '<?php $__env->startComponent(\'' . $template . '\', ' . $paramsCompiled . '); '
                 . 'echo $__env->renderComponent(); ?>';
        };

        $compileWithBody = function (array $match): string {
            $inner = $match[3] ?? '';

            // Converte <menu>...</menu> → <x-slot name="menu">...</x-slot> (shorthand)
            $inner = str_replace('<menu>',  '<x-slot name="menu">',  $inner);
            $inner = str_replace('</menu>', '</x-slot>', $inner);

            // Extrai <x-slot name="nome">...</x-slot> e converte em slots clássicos
            $namedSlots = '';
            $inner = preg_replace_callback(
                '/<x-slot\s+name=["\']([^"\']+)["\']\s*>([\s\S]*?)<\/x-slot>/s',
                function (array $sm) use (&$namedSlots): string {
                    $namedSlots .= "<?php \$__env->slot('{$sm[1]}'); ?>"
                                 . $sm[2]
                                 . '<?php $__env->endSlot(); ?>';
                    return ''; // remove do slot padrão
                },
                $inner
            );

            $paramsCompiled = $this->parseParams($match[2] ?? '', $match[1] ?? '');
            $template       = static::resolveComponentTemplate($match[1]);
            return '<?php $__env->startComponent(\'' . $template . '\', ' . $paramsCompiled . '); ?>'
                 . $namedSlots . $inner
                 . '<?php echo $__env->renderComponent(); ?>';
        };

        // Passo 1: self-closing <x-component ... />
        // (?!slot\b) — <x-slot> NUNCA é componente: é slot nomeado do pai.
        // No BladeOne o matcher inner-first comia <x-slot> como componente
        // ("Template not found: components.slot") — bug raiz dos named slots.
        $selfClose = '/<x-((?!slot\b)[a-z0-9.-]+)(' . $attr . ')\/>/s';
        $prev = '';
        $maxIter = 50;
        while ($value !== $prev && $maxIter-- > 0) {
            $prev = $value;
            $value = preg_replace_callback($selfClose, $compileSelfClosing, $value) ?? $value;
        }

        // Passo 2: componentes com corpo — innermost first (sem <x-*> filhos).
        // SEM regex sobre o corpo: a versão antiga casava o corpo inteiro com
        // (?:[^<]|<(?!x-…))* e em views grandes (~300KB, ex: showcase) o PCRE
        // estourava match_limit, preg_replace_callback devolvia NULL e o
        // `?? $value` ENGOLIA a falha — os wrappers mais externos
        // (<x-page-container>, <x-tabs>…) iam crus pro HTML. Aqui o regex só
        // casa a TAG DE ABERTURA (pequena); corpo e fechamento são resolvidos
        // por strpos/substr — O(n) em qualquer tamanho de view.
        $openTag = '/<x-((?!slot\b)[a-z0-9.-]+)(' . $attr . ')>/s';

        $offset = 0;
        while (preg_match($openTag, $value, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $full     = $m[0][0];
            $startPos = (int) $m[0][1];
            $tag      = $m[1][0];
            $attrStr  = $m[2][0];

            $bodyStart = $startPos + strlen($full);
            $closeTag  = '</x-' . $tag . '>';
            $closePos  = strpos($value, $closeTag, $bodyStart);

            if ($closePos === false) {
                // Sem fechamento (tag quebrada) — pula esta abertura.
                $offset = $startPos + 1;
                continue;
            }

            $body = substr($value, $bodyStart, $closePos - $bodyStart);

            // Leaf? Corpo não pode conter OUTRO componente <x-*> (x-slot é
            // permitido — vira named slot do componente sendo compilado).
            if (preg_match('/<\/?x-(?!slot\b)/', $body)) {
                // Tem filho componente — avança pra compilar o filho primeiro;
                // este wrapper é revisitado quando o offset resetar.
                $offset = $startPos + 1;
                continue;
            }

            $compiled = $compileWithBody([$full, $tag, $attrStr, $body]);
            $value    = substr($value, 0, $startPos)
                      . $compiled
                      . substr($value, $closePos + strlen($closeTag));

            // String mudou — recomeça do início (wrappers pais agora podem
            // ter virado leaf). Cada compile remove um <x-, então termina.
            $offset = 0;
        }

        return $value;
    }

    /**
     * Resolve o nome de um componente <x-tag> para o template Blade correspondente,
     * aplicando o namespace map do MAD.
     *
     * Regras (testadas em ordem de especificidade):
     *   - Tags comecando com "site-db-" → "site.components.db.{rest}"
     *     Ex: <x-site-db-blog-grid> → site.components.db.blog-grid
     *   - Tags comecando com "site-" → "site.components.{rest}"
     *     Ex: <x-site-hero> → site.components.hero
     *   - Qualquer outra tag → "components.{tag}" (comportamento original)
     *     Ex: <x-btn> → components.btn
     *
     * @param string $tag Nome do componente (apos o prefixo "x-")
     * @return string Dotted-path do template (sem extensao)
     */
    protected static function resolveComponentTemplate(string $tag): string
    {
        // Sub-namespace db-* dentro de site (variantes auto-query)
        // Precisa ser testado ANTES de site-* porque "site-db-X" tambem
        // comeca com "site-".
        if (str_starts_with($tag, 'site-db-')) {
            return 'site.components.db.' . substr($tag, 8); // tira 'site-db-'
        }

        // Namespace: site-*
        if (str_starts_with($tag, 'site-')) {
            return 'site.components.' . substr($tag, 5); // tira 'site-'
        }

        // Fallback: namespace admin (comportamento original)
        return 'components.' . $tag;
    }

    /**
     * Sobrescreve parseParams com parser manual que suporta:
     *  - name="value with spaces"   → string prop
     *  - :name="$phpExpr ?? ''"    → dynamic prop (PHP expression)
     *  - name='value'              → string prop (aspas simples)
     *  - name                      → boolean prop (true)
     *  - Atributos multi-linha e '>' dentro de valores entre aspas
     */
    /**
     * Mapa de diretivas mad:* → data-mad-* (HTML5 válido).
     * Usado em parseParams para converter diretivas em atributos HTML passthrough.
     */
    private static array $madDirectives = [
        'mad:click'          => 'data-mad-click',
        'mad:model.live'     => 'data-mad-model-live',
        'mad:model'          => 'data-mad-model',
        'mad:submit'         => 'data-mad-submit',
        'mad:change'         => 'data-mad-change',
        'mad:loading.remove' => 'data-mad-loading-remove',
        'mad:loading'        => 'data-mad-loading',
    ];

    /**
     * Expressão PHP que monta `data-mad-*="…"` de uma diretiva com `{{ }}` no
     * valor (`mad:click="onStatus('{{ $st }}')"`), pedaço a pedaço:
     *  - texto fixo vira string PHP — a aspa simples do argumento fechava a
     *    string gerada e a tela nem compilava (fw#272);
     *  - `{{ expr }}` sai escapado para o atributo, como todo `{{ }}` do Blade
     *    (sem escapar de novo o que já veio de `e()`): valor com aspas não
     *    corta o atributo no meio;
     *  - `{!! expr !!}` continua cru.
     */
    private static function directiveAttrExpr(string $htmlKey, string $val): string
    {
        $parts = ["'" . $htmlKey . "=\"'"];
        $segs  = preg_split('/(\{\{.*?\}\}|\{!!.*?!!\})/s', $val, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        foreach ($segs ?: [] as $seg) {
            if (preg_match('/^\{\{\s*(.+?)\s*\}\}$/s', $seg, $m)) {
                $parts[] = "htmlspecialchars((string) ({$m[1]}), ENT_QUOTES, 'UTF-8', false)";
            } elseif (preg_match('/^\{!!\s*(.+?)\s*!!\}$/s', $seg, $m)) {
                $parts[] = "({$m[1]})";
            } else {
                $parts[] = "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], str_replace('"', '&quot;', $seg)) . "'";
            }
        }
        $parts[] = "'\"'";

        return '(' . implode(' . ', $parts) . ')';
    }

    /**
     * Converte kebab-case para camelCase (padrão Laravel Blade).
     * Ex: "group-by" → "groupBy", "legend-position" → "legendPosition"
     */
    private static function kebabToCamel(string $key): string
    {
        if (strpos($key, '-') === false) return $key;
        return lcfirst(str_replace('-', '', ucwords($key, '-')));
    }

    /**
     * `close-drawer` / `close-modal` sem nome → fecha a camada que CONTÉM o
     * botão (Mad.closeOverlayOf, mad.js). `Mad.closeDrawer('')` não serve: o
     * evento com nome vazio não casa a gaveta aberta por Mad.go (o nome dela é
     * o id da tela). `open-*` sem nome não tem o que abrir: nenhum atributo
     * (antes vazava a prop `openDrawer`=>true, ignorada do mesmo jeito).
     */
    private static function overlayShortcutAttr(string $verb, string $kind): ?string
    {
        return $verb === 'close'
            ? "onclick=\"Mad.closeOverlayOf(this, '{$kind}')\""
            : null;
    }

    /**
     * `close` no `<mad-btn>` (fórum #317) — ação pronta Fechar: fecha a cortina
     * ou o modal em que o botão está, sem gravar; em página inteira volta para
     * a tela anterior do app (Mad.closeForm, mad.js). `close="TelaList"` (ou
     * `Classe::metodo`) diz para onde ir quando não há tela anterior.
     *
     * Devolve a expressão PHP do atributo `onclick`, ou null para
     * `close="false"`/`"0"` (o botão segue sem ação, como antes).
     */
    /** O atributo (ex.: label) foi escrito na tag? Nome ou :nome, com ou sem valor. */
    private static function hasParamAttr(string $params, string $name): bool
    {
        return preg_match('/(^|\s):?' . preg_quote($name, '/') . '(\s*=|\s|$)/', $params) === 1;
    }

    private static function closeActionExpr(string $val): ?string
    {
        $v   = trim($val);
        $low = strtolower($v);
        if (in_array($low, ['false', '0', 'no'], true)) {
            return null;
        }
        if (in_array($low, ['', 'true', '1', 'yes'], true)
            || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:::[A-Za-z_][A-Za-z0-9_]*)?$/', $v)) {
            return "'onclick=\"Mad.closeForm(this)\"'";
        }

        return '\\Mad\\View\\MadBlade::closeFormAttr(' . self::phpString($v) . ')';
    }


    /**
     * `<mad-input-field name="nome" autofocus />` — o cursor começa neste campo
     * quando a tela abre.
     *
     * Não vira atributo do `<input>`: o `autofocus` do HTML não vale para tela
     * injetada (cortina, janela, navegação sem recarregar). No render o campo
     * pede o foco ao MadForm, e ele sai pelo op `focus`: só na abertura da tela
     * e perdendo para `$this->form->focus()` chamado no código.
     *
     * null = tag que não é campo, ou `name` que não é literal (não dá para
     * saber o nome na compilação): `autofocus` segue como prop comum.
     *
     * @param string $on 'true', 'false' ou a expressão PHP de `:autofocus="…"`
     */
    private static function autofocusExpr(string $tag, string $params, string $on): ?string
    {
        if (! str_ends_with($tag, '-field')
            || ! preg_match('/(?<![\w:.-])name\s*=\s*(?|"([^"]*)"|\'([^\']*)\')/s', $params, $nm)
            || trim($nm[1]) === '' || preg_match('/\{\{|\{!!/', $nm[1])) {
            return null;
        }
        $call = '\\Mad\\Component\\MadRenderContext::autofocus("'
            . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $nm[1]) . '")';

        return match ($on) {
            'true'  => $call,
            'false' => 'false',
            default => '((' . $on . ') ? ' . $call . ' : false)',
        };
    }

    /**
     * `name` LITERAL de uma tag de campo (`<mad-*-field name="x">`) — null para
     * a tag que não é campo e para o `name` montado em runtime (`:name`,
     * `{{ }}`): aí não dá para saber o nome na compilação.
     */
    private static function fieldNameLiteral(string $tag, string $params): ?string
    {
        if (! str_ends_with($tag, '-field')
            || ! preg_match('/(?<![\w:.-])name\s*=\s*(?|"([^"]*)"|\'([^\']*)\')/s', $params, $nm)
            || trim($nm[1]) === '' || preg_match('/\{\{|\{!!/', $nm[1])) {
            return null;
        }

        return $nm[1];
    }

    /**
     * Props de TEXTO, que os templates só imprimem escapadas ou como texto de
     * elemento: nelas `&quot;`/`&#39;` também viram aspas. Nas demais (name,
     * value, href, style…) a aspa pode cair crua num atributo ou numa string
     * JS do template (`'mad:model="' . $name . '"'`, `madColorField('{{ $value }}')`).
     */
    private const TEXT_PROPS = [
        'title', 'subtitle', 'description', 'label', 'hint', 'placeholder',
        'confirm', 'tooltip', 'emptyText', 'breadcrumb', 'heading',
    ];

    /**
     * Texto de um atributo LITERAL (`title="Services &amp; materials"`), como o
     * HTML o lê: a entidade é só o jeito de escrever o caractere, e o template
     * escapa a prop ao imprimir. Sem isto a tela mostrava "&amp;amp;" (#575).
     *
     * Fica como está (tudo ou nada) o valor em que a entidade viraria um `<`
     * novo — rótulo de campo, breadcrumb, hint… saem CRUS (`{!! !!}`), e o
     * `&lt;img …&gt;` de um template montado com `e($dado)` viraria marcação —,
     * uma aspa nova fora das TEXT_PROPS, ou texto que ainda parece entidade
     * (`&amp;copy;` quer mostrar "&copy;"). `{{ }}` no valor não é tocado.
     */
    private static function literalAttrText(string $val, string $prop): string
    {
        if (strpos($val, '&') === false || preg_match('/\{\{|\{!!/', $val)) {
            return $val;
        }
        $text = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($text === $val
            || preg_match('/&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i', $text)) {
            return $val;
        }
        $risky = in_array($prop, self::TEXT_PROPS, true) ? ['<'] : ['<', '"', "'"];
        foreach ($risky as $ch) {
            if (substr_count($text, $ch) > substr_count($val, $ch)) {
                return $val;
            }
        }

        return $text;
    }

    /** `$text` como literal PHP entre aspas duplas. */
    private static function phpString(string $text): string
    {
        return '"' . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $text) . '"';
    }

    /**
     * Tags cujo botão passa pelo gate de permissão por ação. Restrito de
     * propósito: emitir `permClass`/`permAction` em toda tag MAD mudaria a
     * compilação de ~100 componentes para nada — só o `<mad-btn>` consome.
     */
    private const PERM_TAGS = ['btn'];

    /**
     * Props que os componentes imprimem sem escapar no lugar de atributo HTML
     * (`<input … {!! $attrs !!}>`) e o `name` dos campos, que sai cru em
     * `name="…"`: em `:prop="…"` o `&quot;` delas não vira `"` — a aspa crua
     * fecharia o atributo. Ficam como antes da 5.437.0.
     */
    private const QUOTE_KEEP_PROPS = ['attrs', 'attrs_start', 'attrs_end', 'name', 'name_start', 'name_end'];

    /** Tags em que o `title` é a dica do elemento (nas outras é um título na tela). */
    private const TIP_TAGS = ['btn', 'dropdown', 'tab', 'image', 'sidebar-nav-btn'];

    /**
     * Campos em que `compute="{a} * {b}"` vira cálculo no navegador (diretiva
     * `x-mad-compute`, mad-ui.js). Só os numéricos do formulário e o Display
     * (só mostra a conta, não grava — fórum #203): na coluna da Lista de itens
     * (`field-list-column`), na planilha (`sheet-col`) e nos cards de
     * indicador o `compute` é outra prop, lida pelo próprio componente.
     */
    private const COMPUTE_TAGS = ['money-field', 'numeric-field', 'number-field', 'display-field'];

    /**
     * Campos que NÃO aceitam `fill-when` (preencher valor por condição): não há
     * um valor de texto para escrever neles (arquivo, assinatura), eles só
     * mostram (`display-field`) ou têm dois valores (`daterange-field`). Nos
     * demais `<mad-*-field>` o trio `fill-when` / `fill-value` / `fill-overwrite`
     * vira a diretiva `x-mad-fill`. Mesma lista da regra R091 do validador do
     * Studio (`FILL_WHEN_NO_TAGS`).
     */
    private const NO_FILL_TAGS = [
        'display-field', 'file-field', 'image-field', 'avatar-field',
        'multi-file-field', 'signature-field', 'daterange-field',
    ];

    private static function isFillTag(string $tag): bool
    {
        return str_ends_with($tag, '-field') && ! in_array($tag, self::NO_FILL_TAGS, true);
    }

    /**
     * Campos em que o "Valor padrão" (`default` / `:default`) é o `value` da tag.
     *
     * O painel do Studio grava `default` em quase todo campo e o catálogo do
     * agente o anuncia, mas nenhum destes templates declara `default`: o valor
     * inicial sai de `value`, resolvido por `MadFieldValue` (registro aberto >
     * `value` > vazio). O `default` virava variável morta e o campo abria vazio
     * no cadastro novo (fórum #105: spinner com `:default="date('Y')"`).
     *
     * Só entram campos em que `value` PERDE para o registro — renomear ali é
     * seguro na edição. Ficam de fora, de propósito:
     *  - os campos de tabela (dbcombo, dbradio, dbunique-search…): neles a prop
     *    `selected` VENCE o registro, então o padrão entra no próprio template,
     *    por último (`MadFieldValue::withDefault`);
     *  - `checkbox-field`: lá `value` é o valor gravado quando marcado, não o
     *    estado inicial;
     *  - as tags que leem `default` de verdade (`mad-tabs`, `mad-sidebar-nav`…).
     */
    /** @internal também lido pelo VisibleForCompiler (valor padrão do "Somente leitura para") */
    public const DEFAULT_IS_VALUE_TAGS = [
        'input-field', 'textarea-field', 'password-field', 'search-field', 'seek-field',
        'number-field', 'numeric-field', 'money-field', 'spinner-field', 'range-field',
        'date-field', 'datetime-field', 'time-field', 'color-field', 'html-editor-field',
        'cep-field', 'cnpj-field', 'otp-field', 'dbentry-field',
        'select-field', 'radio-field', 'switch-field', 'hidden-field',
    ];

    /**
     * Destino do `default` de uma tag: `'value'` quando ele vira o valor
     * inicial, `false` quando a tag já traz `value` (o escrito vence o padrão e
     * o `default` é descartado — os dois na mesma tag virariam chave repetida no
     * array e o último ganharia), null quando a tag não está na lista.
     */
    private static function defaultTarget(string $tag, string $params): string|false|null
    {
        if (! in_array($tag, self::DEFAULT_IS_VALUE_TAGS, true)) {
            return null;
        }
        // Mesmo casamento de atributo do laço de parseParams: o valor entre
        // aspas é consumido inteiro, então um `value=` dentro de outro
        // atributo (hint, placeholder) não conta.
        preg_match_all('/(:?)([a-zA-Z0-9_.:-]+)\s*=\s*(?:"[^"]*"|\'[^\']*\')/s', $params, $m);

        return in_array('value', $m[2], true) ? false : 'value';
    }

    /**
     * @param string $tag Nome da tag sendo compilada ('btn', 'card'…), quando
     *                    o chamador sabe. Vazio = compilação avulsa.
     */
    /**
     * Os campos editáveis da tela (ver $_whenEditable). Na dúvida o nome entra:
     * nome a mais só deixa a condição para o navegador, como sempre foi.
     *
     * @return array<string, true>
     */
    private static function editableNames(string $src): array
    {
        $out = [];
        if (preg_match_all('/<mad-([a-z0-9-]+)\b([^>]*)>/i', $src, $tags, PREG_SET_ORDER)) {
            foreach ($tags as $t) {
                if (strtolower($t[1]) === 'display-field') {
                    continue;
                }
                if (preg_match_all('/(?:^|\s)(?:name|mad:model(?:\.[a-z]+)*)\s*=\s*["\']([A-Za-z_][A-Za-z0-9_]*)["\']/i', $t[2], $n)) {
                    foreach ($n[1] as $name) {
                        $out[$name] = true;
                    }
                }
            }
        }
        if (preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname\s*=\s*["\']([A-Za-z_][A-Za-z0-9_]*)["\']/i', $src, $n)) {
            foreach ($n[1] as $name) {
                $out[$name] = true;
            }
        }
        if (preg_match_all('/\bmad:model(?:\.[a-z]+)*\s*=\s*["\']([A-Za-z_][A-Za-z0-9_]*)["\']/i', $src, $n)) {
            foreach ($n[1] as $name) {
                $out[$name] = true;
            }
        }

        return $out;
    }

    /** Atributo de condição de uma tag, com o valor (aspas duplas ou simples). */
    private const WHEN_ATTR = '/(\s(?:disabled|readonly|required|visible)-when\s*=\s*)(?|"([^"]*)"|\'([^\']*)\')/';

    /**
     * Os `{combo->campo}` das condições `*-when` do arquivo (ver $_whenRel).
     *
     * @return array<string, list<string>>
     */
    private static function whenRelRefs(string $src): array
    {
        if (!str_contains($src, '-when') || !preg_match_all(self::WHEN_ATTR, $src, $m)) {
            return [];
        }
        $out = [];
        foreach ($m[2] as $expr) {
            foreach (\Mad\Form\ComboFieldRef::refs(html_entity_decode($expr, ENT_QUOTES | ENT_HTML5, 'UTF-8')) as $combo => $fields) {
                $out[$combo] = array_values(array_unique(array_merge($out[$combo] ?? [], $fields)));
            }
        }

        return $out;
    }

    /** O arquivo sem o `->` das condições: o `>` dele cortava a tag em editableNames(). */
    private static function withoutWhenRel(string $src): string
    {
        return (string) preg_replace_callback(self::WHEN_ATTR, static fn (array $m): string => $m[1] . '""', $src);
    }

    /**
     * O `visible-when` do botão pode ser decidido no SERVIDOR com os dados do
     * registro: a condição é do pedaço que o servidor entende e não lê nenhum
     * campo editável da tela (esses o navegador decide, na hora em que a
     * pessoa preenche). Ver MadComponent::_buttonWhenVerdict().
     */
    private function whenServerFor(string $expr): bool
    {
        if ($this->_whenEditable === null) {
            return false;
        }
        $refs = \Mad\Form\WhenCondition::fieldRefs(html_entity_decode($expr, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($refs === null) {
            return false;
        }
        foreach ($refs as $name) {
            if (isset($this->_whenEditable[$name])) {
                return false;
            }
        }

        return true;
    }

    protected function parseParams($params, string $tag = ''): string
    {
        $compiled     = [];
        $extraAttrs   = [];  // atributos HTML passthrough (mad:click etc.) — strings literais
        $rawPhpAttrs  = [];  // atributos com expressões Blade {{ }} — PHP runtime
        $_closeActive = false; // <mad-btn close>: botão só fecha (fórum #317)
        $_dupOn       = false; // <mad-btn duplicate>: Duplicar do formulário (fórum #614)
        $_dupCfg      = [];
        // O `attrs` da tag (literal ou `:attrs`) e o do navigate/target, em
        // ordem. Viram UMA chave `attrs` no fim do método, junto com os
        // atributos de passagem (fw#635) — ver attrsEntry().
        $_attrsOwn    = [];  // [expressão PHP, é string literal?]
        $_attrsNav    = [];  // expressões MadAction::…->auto() (sempre string)
        $_hasNav      = false; // true se navigate/target foi processado
        // Botão que executa ação: a ação vira chave de permissão (ver ActionGuard).
        $_wantsPerm   = in_array($tag, self::PERM_TAGS, true);
        // O que a tag diz sobre a GRAVAÇÃO do campo — ver o fim do método.
        $_fieldName   = self::fieldNameLiteral($tag, (string) $params);
        $_anchor      = null;   // tabela do modelo de dados (âncora do gerador)
        $_screenOnly  = null;   // 'true' | 'false' | expressão PHP
        $_lockedTag   = [];     // readonly/disabled na tag: 'true' | expressão PHP
        $_whenUses    = [];     // campos que as condições *-when da tag usam
        // Preencher valor por condição (fill-when / fill-value / fill-overwrite).
        $_fill        = self::isFillTag($tag) ? ['when' => null, 'value' => null, 'overwrite' => false] : null;
        // compute / fill-value com função de data (fórum #440) — ver o fim do método.
        $_dateFormula = null;
        // "Valor padrão" do Studio nos campos que leem `value` — ver DEFAULT_IS_VALUE_TAGS.
        $_defaultTo   = self::defaultTarget($tag, (string) $params);
        // Dica com formatação escrita na tag: o HTML vai à parte e o `title`
        // segue como texto. Com `hint-icon` a dica é a do ⓘ (FieldHint), que
        // tem a limpeza dela.
        if (in_array($tag, self::TIP_TAGS, true) && str_contains((string) $params, 'title')
            && !self::hasParamAttr((string) $params, 'hint-icon')) {
            $_mask  = $this->_attrMask;
            $params = (string) preg_replace_callback(
                '/(?<![\w:.@-])title\s*=\s*(?|"([^"]*)"|\'([^\']*)\')/s',
                static function (array $m) use (&$compiled, $_mask): string {
                    // A limpeza da dica lê o texto como foi escrito: com a
                    // máscara (maskAttributeValues) ela não via o `<` de um
                    // `<mad-…>` do texto e o deixava cru no HTML da dica. O que
                    // sai volta mascarado até o fim do compileString (só com a
                    // máscara ligada nesta compilação).
                    $text = html_entity_decode($_mask ? self::unmaskAttributeValues($m[1]) : $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (!\Mad\Support\MadTip::hasTag($text)) {
                        return $m[0];
                    }
                    $html       = \Mad\Support\MadTip::clean($text);
                    $plain      = \Mad\Support\MadTip::plain($html);
                    $compiled[] = '"title"=>' . self::phpString($_mask ? self::maskAttrText($plain) : $plain);
                    $compiled[] = '"madTipHtml"=>' . self::phpString($_mask ? self::maskAttrText($html) : $html);

                    return '';
                },
                (string) $params,
                1
            );
        }
        $pos        = 0;
        $len        = strlen($params);

        while ($pos < $len) {
            // Pula espaços/quebras
            if (preg_match('/\G\s+/', $params, $m, 0, $pos)) {
                $pos += strlen($m[0]);
                continue;
            }
            // Atributo com valor: (:?)name = "…" ou (:?)name = '…'
            // Inclui ':' e '.' no nome para suportar mad:click, mad:model.live etc.
            // O valor sai por classe de caractere (`(?|"…"|'…')`, um grupo só):
            // a forma antiga `(?:(?!\3)[\s\S])*?` gastava pilha do PCRE JIT a
            // cada caractere e, acima de ~26 KB, o preg_match falhava CALADO —
            // o atributo caía no ramo booleano abaixo e o valor virava `true`
            // (data URI da logo de um documento saía como `<img src="1">`).
            if (preg_match('/\G(:?)([a-zA-Z0-9_.:-]+)\s*=\s*(?|"([^"]*)"|\'([^\']*)\')/s', $params, $m, 0, $pos)) {
                $pos  += strlen($m[0]);
                $key   = $m[2];
                $val   = $m[3];
                // `:prop` é PHP: o `"` que o Studio escreve como `&quot;` (valor
                // com as duas aspas) é aspa do PHP. Sem isto a tela mostrava
                // `&quot;`. Só ela: `&lt;` etc. seguem como o autor escreveu.
                // Só em valor entre aspas duplas: ali não cabe `"` cru, então
                // não havia string PHP de aspas duplas para o `&quot;` fechar
                // (o `"` que sai dele dentro de `'…'` fica texto). Entre
                // aspas simples pode haver `"…"` do PHP com `&quot;` de texto:
                // decodificar ali fecharia a string e o resto viraria código.
                // Nas props que o componente imprime cruas no lugar de atributo
                // (QUOTE_KEEP_PROPS) o `&quot;` fica: a aspa crua fecharia o atributo.
                if ($m[1] === ':' && substr($m[0], -1) === '"' && strpos($val, '&quot;') !== false
                    && !in_array(self::kebabToCamel($key), self::QUOTE_KEEP_PROPS, true)) {
                    $val = str_replace('&quot;', '"', $val);
                }

                // <mad-btn duplicate mark=… reset=… with=… model=…> (fórum #614): a config
                // do Duplicar do formulário vai cifrada no atributo (MadFormDuplicate).
                if ($tag === 'btn' && $m[1] === '' && $key === 'duplicate') {
                    if (!in_array(strtolower(trim($val)), ['false', '0', 'no'], true)) {
                        $_dupOn = true;
                    }
                    continue;
                }
                if ($tag === 'btn' && $m[1] === '' && in_array($key, ['mark', 'reset', 'with', 'model'], true)
                    && preg_match('/(^|\s)duplicate(\s|=|$)/', $params) === 1) {
                    $_dupCfg[$key] = $val;
                    continue;
                }

                // Diretiva mad:* → acumula como atributo HTML passthrough
                if (isset(self::$madDirectives[$key])) {
                    $htmlKey = self::$madDirectives[$key];
                    // <mad-btn mad:click="onDelete(5)"> — o botão anuncia a ação
                    // que vai executar; o template pergunta ao perfil antes de
                    // desenhá-la. Só o nome do método interessa (os argumentos
                    // são da linha, não da permissão), e só quando ele é
                    // literal: valor montado em runtime não vira chave.
                    if ($_wantsPerm && $key === 'mad:click'
                        && preg_match('/^\s*(on[A-Za-z0-9_]*)\s*(?:\(|$)/', $val, $_pm)) {
                        $compiled[] = '"permAction"=>"' . $_pm[1] . '"';
                    }
                    if (preg_match('/\{\{.*?\}\}|\{!!.*?!!\}/', $val)) {
                        // Contém expressões Blade — gerar como expressão PHP avaliada em runtime
                        $rawPhpAttrs[] = self::directiveAttrExpr($htmlKey, $val);
                    } else {
                        $extraAttrs[] = $htmlKey . '="' . str_replace('"', '&quot;', $val) . '"';
                    }
                    continue;
                }

                // Estado condicional no cliente: disabled-when="{tipo_int} != 2"
                // (também readonly-/required-/visible-when) → diretiva Alpine
                // `x-mad-when:<kind>` no `attrs` do componente, avaliada contra os
                // valores do formulário (mad-ui.js). Só a forma LITERAL: `:x-when`
                // continua sendo prop PHP. O <mad-field-list-column> tem semântica
                // POR LINHA e é consumido antes pelo MadGridCompiler — a guarda
                // de tag é defensiva.
                if ($m[1] === '' && $tag !== 'field-list-column'
                    && preg_match('/^(disabled|readonly|required|visible)-when$/', $key, $wm)
                    && !preg_match('/\{\{|\{!!/', $val)) {
                    if (trim($val) !== '') {
                        $extraAttrs[] = 'x-mad-when:' . $wm[1] . '="'
                            . htmlspecialchars($val, ENT_COMPAT | ENT_HTML5, 'UTF-8', false) . '"';
                        // Botão cuja condição só lê dados do registro (campo de
                        // exibição, coluna fora da tela): o servidor decide e,
                        // falsa, o botão nem vai para o HTML e a ação recusa
                        // (decisão do dono, 26/11/2026).
                        if ($wm[1] === 'visible' && $tag === 'btn' && $this->whenServerFor($val)) {
                            $compiled[] = '"whenServer"=>true';
                        }
                        // O campo que a condição lê é usado pela TELA: quando
                        // não é coluna, é campo só de tela (não é valor perdido).
                        // O combo de um `{combo->campo}` também (fórum #478).
                        if (preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)(?:->[A-Za-z_]\w*)?\}/', $val, $_wt)) {
                            foreach ($_wt[1] as $_used) {
                                $_whenUses[$_used] = true;
                            }
                        }
                    }
                    continue;
                }

                // Campo calculado no cliente: compute="{preco} * {quantidade}"
                // → diretiva Alpine `x-mad-compute` no `attrs` do campo, que
                // refaz a conta a cada mudança do formulário (mad-ui.js). Mesma
                // fórmula da coluna da Lista de itens. Só a forma LITERAL:
                // `:compute` continua sendo prop PHP.
                if ($m[1] === '' && $key === 'compute' && in_array($tag, self::COMPUTE_TAGS, true)
                    && !preg_match('/\{\{|\{!!/', $val)) {
                    if (trim($val) !== '') {
                        $extraAttrs[] = 'x-mad-compute="'
                            . htmlspecialchars($val, ENT_COMPAT | ENT_HTML5, 'UTF-8', false) . '"';
                        // Função de data ou `{combo->campo}` (fórum #440): o Salvar refaz a conta no servidor.
                        if (\Mad\Form\DateFormula::redoneOnSave($val)) {
                            $_dateFormula = ['compute' => $val];
                        }
                        // Os campos da fórmula são usados pela TELA, como os do *-when
                        // (o combo de um `{combo->campo}` também).
                        if (preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)(?:->[A-Za-z_]\w*)?\}/', $val, $_ct)) {
                            foreach ($_ct[1] as $_used) {
                                $_whenUses[$_used] = true;
                            }
                        }
                    }
                    continue;
                }

                // Preencher valor por condição (fórum #277):
                //   fill-when="{situacao} == 'B'" fill-value="today()"
                // → diretiva Alpine `x-mad-fill` no `attrs` do campo (mad-ui.js),
                // montada no fim do método, quando os dois já foram lidos. Só a
                // forma LITERAL: `:fill-when` / `:fill-value` seguem como prop PHP.
                if ($_fill !== null && $m[1] === ''
                    && in_array($key, ['fill-when', 'fill-value', 'fill-overwrite'], true)
                    && !preg_match('/\{\{|\{!!/', $val)) {
                    if ($key === 'fill-overwrite') {
                        $_fill['overwrite'] = !in_array(strtolower(trim($val)), ['false', '0', 'no'], true);
                    } elseif (trim($val) !== '') {
                        $_fill[$key === 'fill-when' ? 'when' : 'value'] = $val;
                    }
                    continue;
                }

                // Âncora do gerador: o campo foi criado para uma coluna desta
                // tabela do modelo de dados. Segue também como atributo comum.
                if ($m[1] === '' && $key === 'data-mad-entity-id' && ctype_digit(trim($val))) {
                    $_anchor = (int) trim($val);
                }

                // close="…" no <mad-btn> (fórum #317): ação pronta Fechar — ver
                // closeActionExpr(). Só a forma literal; `:close` segue como prop.
                if ($tag === 'btn' && $key === 'close' && $m[1] === '') {
                    if (($_closeExpr = self::closeActionExpr($val)) !== null) {
                        $rawPhpAttrs[] = $_closeExpr;
                        $_closeActive  = true;
                    }
                    continue;
                }

                // readonly="…" / disabled="…" (e a forma `:`) no campo (fórum
                // #461): o usuário não digita nele. O atributo segue como prop do
                // componente; o formulário só fica sabendo, para o Salvar não
                // avisar "Valor não gravado" de um valor que veio de fill/compute.
                if (($key === 'readonly' || $key === 'disabled') && $_fieldName !== null
                    && !preg_match('/\{\{|\{!!/', $val)) {
                    if ($m[1] === ':') {
                        $_lockedTag[] = $val;
                    } elseif (!in_array(strtolower(trim($val)), ['false', '0', 'no', ''], true)) {
                        $_lockedTag[] = 'true';
                    }
                }

                // screen-only="…" / :screen-only="$expr": campo só de tela.
                if ($key === 'screen-only' && $_fieldName !== null) {
                    $_screenOnly = $m[1] === ':' ? $val
                        : (in_array(strtolower(trim($val)), ['false', '0', 'no'], true) ? 'false' : 'true');
                    continue;
                }

                // autofocus="…" / :autofocus="$expr" num campo — ver autofocusExpr().
                if ($key === 'autofocus') {
                    $on = $m[1] === ':' ? $val
                        : (in_array(strtolower(trim($val)), ['false', '0', 'no'], true) ? 'false' : 'true');
                    if (($focus = self::autofocusExpr($tag, $params, $on)) !== null) {
                        $compiled[] = '"autofocus"=>' . $focus;
                        continue;
                    }
                }

                // target="_blank" no botão e no item de menu é o destino do link, não uma tela.
                $_linkTarget = $key === 'target' && $m[1] !== ':'
                    && in_array($tag, ['btn', 'dropdown-item'], true)
                    && \Mad\Ui\MadRecordLink::isHtmlTarget($val);

                // target="Class" ou navigate="Class" → delega ao MadAction (auto-detect wrapper + forward params)
                if (!$_linkTarget && ($key === 'target' || $key === 'navigate')) {
                    $_hasNav = true;

                    // ALVO DINÂMICO — :target="$expr" (bind) ou target="{{ $expr }}"
                    // (interpolação). Sem isto o nome da classe virava string
                    // literal ('$c[\'target\']'), o MadAction gerava um onclick
                    // pra uma classe inexistente e TODO card/atalho renderizado
                    // dentro de @foreach virava link morto.
                    // Nessa forma o "::method" não é parseável — use method="…".
                    $navClassExpr = null;
                    // `:navigate="'Tela'"` / `:navigate="'Tela::onEdit'"`: o bind é
                    // só uma string literal — vale como o atributo sem bind, e o
                    // `::método` passa a ser lido (#356).
                    $navBind = $m[1] === ':';
                    if ($navBind && preg_match('/^\s*([\'"])([A-Za-z_\\\\][\w\\\\]*(?:::\w+(?:\(\s*\))?)?)\1\s*$/', $val, $navLit)) {
                        $val = $navLit[2];
                        $navBind = false;
                    }
                    if ($navBind || (strpos($val, '{{') !== false && strpos($val, '::') === false)) {
                        $segs = [];
                        foreach (preg_split('/(\{\{.*?\}\})/s', $navBind ? '{{'.$val.'}}' : $val,
                                            -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $seg) {
                            $segs[] = preg_match('/^\{\{\s*(.+?)\s*\}\}$/s', $seg, $sm)
                                ? '(' . $sm[1] . ')'
                                : "'" . addslashes($seg) . "'";
                        }
                        $navClassExpr = implode('.', $segs);
                    }

                    // Suporta navigate="Class::method" e navigate="Class::method({{ $id }})"
                    $navClass = $val;
                    $navMethodDefault = 'show';
                    $navMethodExplicito = false; // o autor nomeou o método?
                    $navMethodArgsExpr = null; // PHP expr extraída de args inline
                    $navArgRaw = null;         // args inline como o autor escreveu (`{cliente_id}`, `{{ $x }}`)
                    if ($navClassExpr === null && strpos($val, '::') !== false) {
                        [$navClass, $navMethodPart] = explode('::', $val, 2);
                        // `(.*)` e não `(.+)`: o studio gravava `onShow()` para
                        // método sem parâmetro. Com `.+` isso não casava, caía no
                        // else e o método virava a string "onShow()" — que sai na
                        // URL como /app/{slug}/onShow%28%29 e a rota rejeita.
                        $navMethodExplicito = true;
                        if (preg_match('/^(\w+)\s*\((.*)\)$/s', $navMethodPart, $mm)) {
                            $navMethodDefault = $mm[1];
                            $argRaw = trim($mm[2]);
                            // Parênteses vazios não são argumento — sem esta guarda
                            // o params vira ['id' => ()] e o Blade nem compila.
                            if ($argRaw !== '') {
                                $navArgRaw = $argRaw;
                                $navMethodArgsExpr = preg_replace('/\{\{\s*(.+?)\s*\}\}/', '$1', $argRaw);
                            }
                        } else {
                            $navMethodDefault = $navMethodPart;
                        }
                    }

                    // Extrai method — suporta method="onEdit" e method="onEdit({{ $id }})"
                    // Atributo method explícito sobrescreve o ::method do navigate
                    $navMethod = $navMethodDefault;
                    if (preg_match('/\bmethod\s*=\s*["\']([^"\']+)["\']/', $params, $nm)) {
                        $navMethodExplicito = true;
                        $navMethodRaw = $nm[1];
                        // Mesma tolerância do navigate: method="onShow()" tem que
                        // resolver para o método 'onShow', sem parênteses.
                        if (preg_match('/^(\w+)\s*\((.*)\)$/s', $navMethodRaw, $mm)) {
                            // method="onEdit({{ $fid }})" → método 'onEdit', arg como PHP expr
                            $navMethod = $mm[1];
                            $argRaw = trim($mm[2]);
                            if ($argRaw !== '') {
                                $navArgRaw = $argRaw;
                                $navMethodArgsExpr = preg_replace('/\{\{\s*(.+?)\s*\}\}/', '$1', $argRaw);
                            }
                        } else {
                            $navMethod = $navMethodRaw;
                        }
                    }

                    // Extrai params — :params="expr" (bind PHP) ou params="{literal}" ou vazio
                    $navParamsExpr = '[]'; // expressão PHP para o array de params
                    if (preg_match('/(?:^|\s):params\s*=\s*"([^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+)"/s', $params, $np)
                     || preg_match("/(?:^|\s):params\s*=\s*'([^'\\\\]*+(?:\\\\.[^'\\\\]*+)*+)'/s", $params, $np)) {
                        // :params="expr" → expr é PHP que retorna string JSON ou array
                        // Converte para array se necessário
                        $navParamsExpr = '\\Mad\\View\\MadBlade::navParams((' . $np[1] . '))';
                    } elseif (preg_match('/\bparams\s*=\s*["\']([^"\']+)["\']/', $params, $np)) {
                        // params="{key: val}" → valor JS literal, parsear como JSON relaxado
                        $literal = $np[1];
                        // Tenta converter JS object literal para JSON: {key:val} → {"key":"val"}
                        $jsonish = preg_replace('/(\w+)\s*:/', '"$1":', $literal);
                        $jsonish = preg_replace('/:\s*(\d+)/', ': $1', $jsonish);
                        $navParamsExpr = 'json_decode(\'' . addslashes($jsonish) . '\', true) ?: []';
                    }

                    // Se method tinha args inline e nenhum params explícito, usar arg como 'id'.
                    // `{campo}` (Argumentos › Coluna) e argumento que não é PHP
                    // válido não viram mais PHP colado: ver navInlinePlan().
                    $navInline = null;
                    if ($navMethodArgsExpr !== null && $navParamsExpr === '[]') {
                        $navInline = MadBlade::navInlinePlan((string) $navArgRaw);
                        if ($navInline === null) {
                            $navParamsExpr = "['id' => (" . $navMethodArgsExpr . ")]";
                        }
                    }

                    // Gera código PHP runtime: MadAction::to('Class','method', $params)->auto()
                    $navMethodExpr = PhpLiteral::sq($navMethod);
                    // Aspas duplas com o cifrão escapado: com addslashes,
                    // `method="on{${f()}}"` chamava f() (fórum #629).
                    $navPermExpr   = PhpLiteral::dq($navMethodExplicito ? $navMethod : '@open');
                    if ($navClassExpr !== null) {
                        // `:navigate="'Tela::onEdit(' . $id . ')'"`: classe, método e
                        // argumento só existem depois de avaliar — separa em
                        // execução (fw#589). Antes a expressão inteira ia como
                        // classe: o gate negava a tela e o clique ia para lugar nenhum.
                        $navSplit      = '\\Mad\\View\\MadBlade::navSplit(' . $navClassExpr . ')';
                        $navClassExpr  = $navSplit . "['class']";
                        if (!$navMethodExplicito) {
                            $navMethodExpr = '(' . $navSplit . "['method'] ?? " . $navMethodExpr . ')';
                            $navPermExpr   = '(' . $navSplit . "['method'] ?? '@open')";
                        }
                        if ($navParamsExpr === '[]') {
                            $navParamsExpr = $navSplit . "['params']";
                        }
                    }
                    $navClassExpr ??= PhpLiteral::sq($navClass);
                    // Botão que abre OUTRA tela: quem manda na permissão é a tela
                    // de DESTINO (é ela que o perfil marca), não a que contém o
                    // botão. Sem método nomeado, `@open`: a tela de destino decide
                    // em execução — formulário abre cadastro em branco (INCLUIR),
                    // listagem/dashboard só abrem (#356, ActionGuard::decideOpen).
                    if ($_wantsPerm) {
                        $compiled[] = '"permClass"=>' . $navClassExpr;
                        $compiled[] = '"permAction"=>' . $navPermExpr;
                    }
                    $_attrsNav[] = $navInline !== null
                        ? '\\Mad\\View\\MadBlade::navInline(' . $navClassExpr . ',' . $navMethodExpr . ',' . $navInline . ')'
                        : '\\Mad\\Ui\\MadAction::to(' . $navClassExpr . ',' . $navMethodExpr . ',' . $navParamsExpr . ')->auto()';
                    continue;
                }
                if ($_hasNav && ($key === 'method' || $key === 'params')) continue;

                // Overlay shortcuts: open-drawer="X" → onclick="Mad.openDrawer('X')"
                // Valor vazio (`close-drawer=""`) = a forma sem valor: não há nome
                // a casar — ver overlayShortcutAttr().
                if (preg_match('/^(open|close)-(drawer|modal)$/', $key, $om)) {
                    if (trim($val) === '') {
                        $shortcut = self::overlayShortcutAttr($om[1], $om[2]);
                        if ($shortcut !== null) $extraAttrs[] = $shortcut;
                        continue;
                    }
                    $method = $om[1] . ucfirst($om[2]);
                    // O nome entra como texto JS (fórum #629): cru, uma aspa
                    // fechava a string e o resto virava código no clique.
                    $extraAttrs[] = 'onclick="Mad.' . $method . '('
                        . PhpLiteral::jsInAttr(html_entity_decode($val, ENT_QUOTES | ENT_HTML5)) . ')"';
                    continue;
                }

                // `default` → `value` (o binding `:` vem junto, em $m[1]).
                if ($key === 'default' && $_defaultTo !== null) {
                    if ($_defaultTo === false) {
                        continue;
                    }
                    $key = $_defaultTo;
                }

                // Converte kebab-case → camelCase para PHP (ex: group-by → groupBy)
                $phpKey = self::kebabToCamel($key);

                if ($phpKey === 'attrs') {
                    $_attrsOwn[] = $m[1]
                        ? [$val, false]
                        : ['"' . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $val) . '"', true];
                    continue;
                }
                if ($m[1] === '') {
                    $val = self::literalAttrText($val, $phpKey);
                    // Rodapé do card (fórum #638): a quebra vira linha na tela, menos a
                    // seguida de recuo — é o código arrumado à mão, e segue numa linha
                    // só. O Enter do campo do Studio é gravado sem recuo.
                    if ($tag === 'card' && $phpKey === 'footer') {
                        $val = (string) preg_replace('/\s*\n[ \t]+/', ' ', $val);
                    }
                }

                $compiled[] = $m[1]  // tem ':' → expressão PHP
                    ? '"' . $phpKey . '"=>' . $val
                    // Escapar SO os chars que quebram string PHP double-quoted:
                    // backslash, aspas duplas, cifrao. NAO escapar aspa simples
                    // (addslashes() colocaria \' que vira literal e contamina
                    // valores como SQL com strftime('%Y-%m', dt_pedido)).
                    : '"' . $phpKey . '"=>"' . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $val) . '"';
                continue;
            }
            // Atributo booleano (sem valor): required, disabled, mad:loading…
            if (preg_match('/\G([a-zA-Z][a-zA-Z0-9_.:-]*)/', $params, $m, 0, $pos)) {
                $pos += strlen($m[0]);
                $key  = $m[1];

                // Diretiva booleana mad:loading → atributo HTML passthrough
                if (isset(self::$madDirectives[$key])) {
                    $extraAttrs[] = self::$madDirectives[$key];
                    continue;
                }

                // `duplicate` nu no <mad-btn> (fórum #614): ação pronta Duplicar do formulário.
                if ($tag === 'btn' && $key === 'duplicate') {
                    $_dupOn = true;
                    continue;
                }

                // `close` nu no <mad-btn> (fórum #317): ação pronta Fechar.
                if ($tag === 'btn' && $key === 'close') {
                    $rawPhpAttrs[] = self::closeActionExpr('');
                    $_closeActive  = true;
                    continue;
                }

                // `close-drawer` / `close-modal` SEM valor (o "Cancelar" que as
                // skills e o gerador ensinam): virava a prop `closeDrawer`=>true,
                // que nenhum componente declara — botão morto.
                if (preg_match('/^(open|close)-(drawer|modal)$/', $key, $om)) {
                    $shortcut = self::overlayShortcutAttr($om[1], $om[2]);
                    if ($shortcut !== null) $extraAttrs[] = $shortcut;
                    continue;
                }

                // `autofocus` nu num campo — ver autofocusExpr().
                if ($key === 'autofocus' && ($focus = self::autofocusExpr($tag, $params, 'true')) !== null) {
                    $compiled[] = '"autofocus"=>' . $focus;
                    continue;
                }

                // `readonly` / `disabled` nu no campo (fórum #461): ver acima.
                if (($key === 'readonly' || $key === 'disabled') && $_fieldName !== null) {
                    $_lockedTag[] = 'true';
                }

                // `screen-only` nu num campo: campo só de tela.
                if ($key === 'screen-only' && $_fieldName !== null) {
                    $_screenOnly = 'true';
                    continue;
                }

                // `fill-overwrite` nu: o preenchimento por condição troca o
                // valor que o campo já tem.
                if ($key === 'fill-overwrite' && $_fill !== null) {
                    $_fill['overwrite'] = true;
                    continue;
                }

                // Converte kebab-case → camelCase para PHP
                $phpKey = self::kebabToCamel($key);
                // `attrs` nu não tem atributo nenhum a passar (o `true` saía
                // como "1" no HTML do botão).
                if ($phpKey === 'attrs') {
                    continue;
                }
                $compiled[] = '"' . $phpKey . '"=>true';
                continue;
            }
            $pos++; // caractere desconhecido — pula
        }

        // `{combo->campo}` nas condições do arquivo (fórum #478): ver $_whenRel.
        if ($tag === 'form' && $this->_whenRel !== []) {
            $rel = [];
            foreach ($this->_whenRel as $combo => $fields) {
                $rel[] = self::phpString($combo) . '=>[' . implode(',', array_map([self::class, 'phpString'], $fields)) . ']';
            }
            $compiled[] = '"whenRel"=>[' . implode(',', $rel) . ']';
        }

        // O que a tag diz sobre a gravação do campo vai para o formulário da
        // tela quando os parâmetros são montados — antes de o campo se
        // desenhar. As chaves são props que nenhum componente usa.
        if ($_fieldName !== null && $_anchor !== null) {
            $compiled[] = '"madColumnOf"=>\\Mad\\Form\\MadFormRegistry::anchored('
                . self::phpString($_fieldName) . ',' . $_anchor . ')';
        }
        if ($_fieldName !== null && $_lockedTag !== []) {
            $call = '\\Mad\\Form\\MadFormRegistry::lockedByTag(' . self::phpString($_fieldName) . ')';
            $compiled[] = '"madLockedTag"=>' . (in_array('true', $_lockedTag, true)
                ? $call
                : '(((' . implode(') || (', $_lockedTag) . ')) ? ' . $call . ' : false)');
        }
        if ($_fieldName !== null && $_screenOnly !== null && $_screenOnly !== 'false') {
            $call = '\\Mad\\Form\\MadFormRegistry::screenOnly(' . self::phpString($_fieldName) . ')';
            $compiled[] = '"madScreenOnly"=>' . ($_screenOnly === 'true' ? $call : '((' . $_screenOnly . ') ? ' . $call . ' : false)');
        }
        // Preencher valor por condição: só com a regra E o valor (sem valor não
        // há o que escrever; sem regra, o valor inicial é o "Valor padrão").
        if ($_fill !== null && $_fill['when'] !== null && $_fill['value'] !== null) {
            $esc = static fn (string $v): string => htmlspecialchars($v, ENT_COMPAT | ENT_HTML5, 'UTF-8', false);
            $extraAttrs[] = 'x-mad-fill="' . $esc($_fill['when']) . '"';
            $extraAttrs[] = 'data-mad-fill-value="' . $esc($_fill['value']) . '"';
            if ($_fill['overwrite']) {
                $extraAttrs[] = 'data-mad-fill-overwrite="1"';
            }
            // Os campos que a regra e o valor leem são usados pela TELA, como os do *-when
            // (o combo de um `{combo->campo}` também).
            if (preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)(?:->[A-Za-z_]\w*)?\}/', $_fill['when'] . ' ' . $_fill['value'], $_ft)) {
                foreach ($_ft[1] as $_used) {
                    $_whenUses[$_used] = true;
                }
            }
            // Valor da sessão do usuário logado (fórum #468): o navegador recebe o
            // valor já resolvido, como texto, e o Salvar decide no servidor — o
            // que o navegador manda nesse campo não conta (Mad\Form\SessionFill).
            if (($_fillSession = \Mad\Form\SessionFill::key($_fill['value'])) !== null) {
                $rawPhpAttrs[] = '\\Mad\\Form\\SessionFill::attr(' . self::phpString($_fillSession) . ')';
                $_dateFormula = ['fillWhen' => $_fill['when'], 'fillSession' => $_fillSession, 'fillOverwrite' => $_fill['overwrite']];
            }
            // Só com função de data (com ou sem `{combo->campo}` nos argumentos): o
            // valor que só copia texto (`{campo}`, `{combo->campo}`) o navegador preenche
            // e o servidor não confere — ele conta número e data, não texto.
            elseif (\Mad\Form\DateFormula::uses($_fill['value'])) {
                $_dateFormula = ['fillWhen' => $_fill['when'], 'fillValue' => $_fill['value'], 'fillOverwrite' => $_fill['overwrite']];
            }
        }
        // Função de data (fórum #440): o Salvar refaz a conta no servidor (só
        // com o nome literal do campo), e a conta de dias úteis leva ao
        // navegador o calendário do app — os dois lados contam com a mesma lista.
        // Sem função de data nada disso entra: a tela compila como antes.
        if ($_dateFormula !== null) {
            if ($_fieldName !== null) {
                $compiled[] = '"madFormula"=>\\Mad\\Form\\MadFormRegistry::formula('
                    . self::phpString($_fieldName) . ',' . var_export($_dateFormula, true) . ')';
            }
            $_formulaText = (string) ($_dateFormula['compute'] ?? $_dateFormula['fillValue'] ?? '');
            if (\Mad\Form\DateFormula::uses($_formulaText, ['diffBusinessDays'])) {
                $rawPhpAttrs[] = '\\Mad\\Form\\DateFormula::calendarAttr()';
            }
        }
        if ($_whenUses) {
            $compiled[] = '"madWhenUses"=>\\Mad\\Form\\MadFormRegistry::screenOnly(['
                . implode(',', array_map([self::class, 'phpString'], array_keys($_whenUses))) . '])';
        }

        // Fechar só fecha: num botão de envio (type="submit", o Salvar do
        // formulário) o clique também enviaria o formulário e gravaria. A última
        // chave do array vence, então `type` fica "button" com ou sem o atributo.
        if ($_closeActive) {
            $compiled[] = '"type"=>"button"';
        }

        // <mad-btn duplicate> (fórum #614): o clique chama onMadFormDuplicate com o
        // token da config; permissão de Incluir; `type=button` para não enviar o form.
        if ($_dupOn) {
            $rawPhpAttrs[] = '\\Mad\\View\\MadBlade::duplicateFormAttr(' . var_export($_dupCfg, true) . ')';
            $compiled[]    = '"permAction"=>"onMadFormDuplicate"';
            $compiled[]    = '"type"=>"button"';
            if (!self::hasParamAttr($params, 'label')) {
                $compiled[] = '"label"=>mad_t(\'mad.ui.duplicate\')';
            }
            if (!self::hasParamAttr($params, 'icon')) {
                $compiled[] = '"icon"=>"copy"';
            }
        }

        // O `attrs` da tag, o do navigate e os atributos HTML de passagem
        // (mad:click, atalhos, x-mad-when…) numa chave `attrs` só.
        $_attrsParts = $_attrsOwn;
        foreach ($_attrsNav as $expr) {
            $_attrsParts[] = [$expr, false];
        }
        if ($extraAttrs) {
            $extra = str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], implode(' ', $extraAttrs));
            $_attrsParts[] = ['"' . $extra . '"', true];
        }
        foreach ($rawPhpAttrs as $expr) {
            $_attrsParts[] = [$expr, false];
        }
        if ($_attrsParts) {
            $compiled[] = '"attrs"=>' . self::attrsEntry($_attrsParts, $_attrsOwn);
        }

        // Uma segunda chave `attrs` no array apagaria a primeira em silêncio
        // (o PHP fica com a última) — e com ela o clique do botão. Melhor a
        // tela não compilar.
        if (count(preg_grep('/^"attrs"=>/', $compiled)) > 1) {
            throw new \LogicException(
                'MadBlade: <mad-' . ($tag !== '' ? $tag : '?') . '> montou o atributo `attrs` duas vezes; '
                . 'os atributos de passagem (mad:click, navigate…) se perderiam.'
            );
        }

        return '[' . implode(',', $compiled) . ']';
    }

    /**
     * Valor compilado da chave `attrs` a partir das partes, em ordem: o
     * `attrs`/`:attrs` da tag, o do navigate/target e os atributos de
     * passagem. Cada parte é [expressão PHP, é string literal?].
     *
     * Parte única sai como estava. Sem `:attrs` dinâmico todas as partes já
     * são string (literal, MadAction::…->auto(), diretiva com `{{ }}`) e são
     * concatenadas como antes. Com `:attrs` a expressão do app pode ser
     * string, null, Stringable ou array: junta em execução (joinAttrs) — a
     * forma antiga trocava a aspa final por regex, que só casava o `attrs`
     * literal, e o `mad:click` sumia (fw#635).
     *
     * @param list<array{0: string, 1: bool}> $parts
     * @param list<array{0: string, 1: bool}> $own
     */
    private static function attrsEntry(array $parts, array $own): string
    {
        $exprs = array_column($parts, 0);
        if (count($exprs) === 1) {
            return $exprs[0];
        }
        $dynamic = false;
        foreach ($own as [, $isLiteral]) {
            $dynamic = $dynamic || ! $isLiteral;
        }

        return $dynamic
            ? '\\Mad\\View\\MadBlade::joinAttrs(' . implode(',', $exprs) . ')'
            : implode(' . \' \' . ', $exprs);
    }
}

/**
 * MadRendered — wrapper fino que entrega HTML cru via show()/__toString().
 */
class MadRendered
{
    private string $html;

    public function __construct(string $html)
    {
        $this->html = $html;
    }

    public function show(): void
    {
        echo $this->html;
    }

    public function __toString(): string
    {
        return $this->html;
    }
}

/**
 * MadBlade — static facade around BladeOne with framework integration.
 *
 * Usage:
 *   // Render a Blade view and add to page
 *   parent::add(MadBlade::view('my-view', ['title' => 'Hello']));
 *
 *   // Render to string
 *   $html = MadBlade::render('my-view', ['items' => $items]);
 *
 *   // Render inline Blade template string
 *   $html = MadBlade::renderString('@if($ok) OK @endif', ['ok' => true]);
 *
 *   // Custom directive
 *   MadBlade::directive('myTag', fn($exp) => "<?php echo myHelper($exp); ?>");
 *
 * Views live in:  app/resources/views/
 * Cache lives in: tmp/blade-cache/
 */
class MadBlade
{
    private static ?\Illuminate\View\Factory $factory   = null;
    private static ?MadBladeCompiler         $compiler  = null;
    private static array $shared       = [];
    /**
     * Diretivas registradas por directive(), replicadas em todo compilador novo.
     * configure() zera a factory; sem este registro, @sitehead/@csrf e afins
     * sumiam do compilador seguinte e saíam no HTML como texto literal.
     */
    private static array $customDirectives = [];
    private static string $viewsPath   = '';
    private static string $cachePath   = '';
    /**
     * Namespaces de view de pacote (`pacote::tela`), registrados por
     * addNamespace() e reaplicados em toda factory nova (configure() a zera).
     *
     * @var array<string, list<string>>
     */
    private static array $namespaces = [];

    // ─── Configuration ────────────────────────────────────────────────────────

    /**
     * Override default paths before first use.
     * ('mode' do BladeOne é aceito e ignorado — compat de chamada.)
     *
     * @param array{views?: string, cache?: string} $options
     */
    public static function configure(array $options): void
    {
        if (isset($options['views'])) {
            self::$viewsPath = $options['views'];
            self::$factory   = null;
        }
        if (isset($options['cache'])) {
            self::$cachePath = $options['cache'];
            self::$factory   = null;
        }
    }

    /**
     * Views de um pacote: `MadBlade::render('pacote::tela')` procura em $paths,
     * com o mesmo compilador das telas do app (os `<mad-*>` funcionam). É o
     * equivalente do `loadViewsFrom` do Laravel, que registra na factory do
     * Laravel e não nesta.
     *
     * @param string|list<string> $paths
     */
    public static function addNamespace(string $namespace, string|array $paths): void
    {
        $paths = array_values(array_filter((array) $paths, 'is_string'));
        if ($namespace === '' || $paths === []) {
            return;
        }
        self::$namespaces[$namespace] = array_values(array_unique(array_merge(self::$namespaces[$namespace] ?? [], $paths)));
        if (self::$factory !== null) {
            self::$factory->getFinder()->replaceNamespace($namespace, self::$namespaces[$namespace]);
        }
    }

    /**
     * Pastas onde esta fábrica procura as telas: as do app, as do framework e as
     * dos pacotes (`addNamespace`). É o que o `view:cache` compila.
     *
     * @return list<string>
     */
    public static function viewPaths(): array
    {
        $finder = self::factory()->getFinder();
        $paths = $finder->getPaths();
        foreach ($finder->getHints() as $hint) {
            $paths = array_merge($paths, (array) $hint);
        }

        return array_values(array_unique($paths));
    }

    /**
     * Compila a tela no cache do MadBlade, o mesmo que a abertura usa. O nome do
     * compilado sai do caminho: passe-o escrito como a busca o monta (pasta de
     * {@see viewPaths()} + nome do arquivo), não o caminho real.
     */
    public static function precompile(string $path): void
    {
        self::factory();
        self::$compiler->compile($path);
    }

    /**
     * Volta a conferir a data de cada blade na próxima renderização (fw#668).
     *
     * O motor do Illuminate guarda as views que já conferiu e, daí em diante,
     * usa o compilado sem olhar o arquivo. O Laravel esquece essa memória ao
     * fim de cada requisição; esta fábrica é própria, então o MadServiceProvider
     * registra o mesmo gancho para ela. Sem isso, num processo longo (Octane,
     * FrankenPHP worker) o blade alterado no disco saía velho até reiniciar o
     * worker. Não recompila nada: só a view que mudou é compilada de novo.
     */
    public static function forgetCompiledOrNotExpired(): void
    {
        if (self::$factory === null) {
            return;
        }

        $engine = self::$factory->getEngineResolver()->resolve('blade');
        if ($engine instanceof \Illuminate\View\Engines\CompilerEngine) {
            $engine->forgetCompiledOrNotExpired();
        }
    }

    /**
     * Share a variable with all views (like Laravel's View::share).
     */
    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
        if (self::$factory !== null) {
            self::$factory->share($key, $value);
        }
    }

    /**
     * Register a custom Blade directive.
     */
    public static function directive(string $name, callable $handler): void
    {
        self::$customDirectives[$name] = $handler;
        self::factory(); // garante boot
        self::$compiler->directive($name, $handler);
    }

    // ─── Rendering ────────────────────────────────────────────────────────────

    /**
     * Render a Blade view file to an HTML string.
     * View files live in app/resources/views/ and use .blade.php extension.
     */
    /**
     * `$errors` da sessão, como numa view do Laravel: este Blade tem fábrica
     * própria e não recebe o que o `ShareErrorsFromSession` compartilha. Sem
     * isto o `@error()` da página do site e o recado do formulário recusado
     * (`withErrors()` no redirect) não apareciam (fw#546).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function withErrors(array $data): array
    {
        if (array_key_exists('errors', $data)) {
            return $data;
        }
        $bag = null;
        try {
            if (function_exists('app') && app()->bound('session')) {
                $bag = app('session')->get('errors');
            }
        } catch (\Throwable $e) {
            $bag = null;
        }
        $data['errors'] = $bag instanceof \Illuminate\Support\ViewErrorBag ? $bag : new \Illuminate\Support\ViewErrorBag();

        return $data;
    }

    public static function render(string $view, array $data = []): string
    {
        $factory = self::factory();
        $obLevel = ob_get_level();
        if (self::$isolated) {
            \Mad\Grid\RowCountProbe::active()?->sawView($factory->getFinder()->find($view));
        }

        try {
            return $factory->make($view, self::withErrors(array_merge(self::$shared, $data)))->render();
        } catch (\Throwable $e) {
            // Limpa buffers abertos pelo render parcial e o estado de
            // componentes/sections do Factory antes de propagar.
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
            $factory->flushState();
            throw $e;
        }
    }

    /** Dentro de {@see isolated()}. */
    private static bool $isolated = false;

    /**
     * Roda `$fn` com um desenho à parte: os componentes, seções e valores
     * compartilhados que ele abrir não tocam a página que está sendo desenhada
     * agora (e uma falha dele não limpa o estado dela, ver render()).
     *
     * @internal a contagem da linha expansível abre a tela de dentro no meio do desenho da listagem
     */
    public static function isolated(\Closure $fn): mixed
    {
        $outer = [self::factory(), self::$shared, self::$isolated];
        $own   = clone $outer[0];
        $own->flushState();
        $own->share('__env', $own);
        self::$factory  = $own;
        self::$isolated = true;
        try {
            return $fn();
        } finally {
            [self::$factory, self::$shared, self::$isolated] = $outer;
        }
    }

    /**
     * Render a Blade view and return a MadRendered element (for parent::add()).
     */
    public static function view(string $view, array $data = []): MadRendered
    {
        return new MadRendered(self::render($view, $data));
    }

    /**
     * O modelo que a tela declarou (célula, cartão, barra) antes de ir para
     * {@see renderString()}: tem de ser texto da tela, nunca um valor do pedido.
     * Texto comum (sem marcação nem sintaxe do Blade) pode coincidir: "Novo" no
     * botão e "Novo" na busca.
     */
    public static function assertDeclared(mixed $template): void
    {
        if (!is_string($template)
            || (preg_match('/\{\{|\{!!|@|</', $template) === 1 && \Mad\Http\RequestParams::contains($template))) {
            throw new \InvalidArgumentException('Modelo inválido: a tela precisa declará-lo.');
        }
    }

    /**
     * Render an inline Blade template string to HTML.
     */
    public static function renderString(string $template, array $data = []): string
    {
        $factory = self::factory();

        $dir = self::resolvedCachePath() . '/inline';
        self::ensureDir($dir);
        // Nome por hash do CONTEUDO: template mudou → arquivo novo → recompila.
        $path = $dir . '/' . sha1($template) . '.blade.php';

        $obLevel = ob_get_level();
        for ($try = 1; ; $try++) {
            try {
                if (!is_file($path)) {
                    self::writeInline($path, $template);
                }

                return $factory->file($path, self::withErrors(array_merge(self::$shared, $data)))->render();
            } catch (\Throwable $e) {
                while (ob_get_level() > $obLevel) {
                    ob_end_clean();
                }
                $factory->flushState();
                // O cache das telas foi limpo entre gravar e ler este arquivo
                // (fórum #479): ele ainda não começou a ser desenhado, grava de novo.
                clearstatcache(true, $path);
                if ($try === 3 || $e instanceof \Illuminate\View\ViewException || is_file($path) || !str_contains($e->getMessage(), $path)) {
                    throw $e;
                }
            }
        }
    }

    /** Grava de uma vez (arquivo ao lado + rename): outro pedido nunca lê pela metade. */
    private static function writeInline(string $path, string $template): void
    {
        self::ensureDir(dirname($path));
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $template) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            // sem rename (disco cheio, permissão): o erro de sempre, com o motivo
            file_put_contents($path, $template);
        }
    }

    /**
     * Render an inline Blade template string and return a MadRendered element.
     */
    public static function viewString(string $template, array $data = []): MadRendered
    {
        return new MadRendered(self::renderString($template, $data));
    }

    // ─── MadComponent (Livewire-like) ─────────────────────────────────────────

    /**
     * Instancia e renderiza um componente reativo (MadComponent).
     *
     * Uso no controller:
     *   parent::add(MadBlade::component(ContadorComponent::class));
     *   parent::add(MadBlade::component(BuscaComponent::class, ['query' => $q]));
     *
     * Uso direto em view Blade:
     *   {!! \Mad\View\MadBlade::component(\App\Components\ContadorComponent::class) !!}
     *
     * @param  string $class   FQCN da classe que extende MadComponent
     * @param  array  $params  Parâmetros passados para o método mount()
     * @return MadRendered
     */
    public static function component(string $class, array $params = []): MadRendered
    {
        if (!class_exists($class) || !is_subclass_of($class, MadComponent::class)) {
            throw new \InvalidArgumentException("Classe {$class} não é um MadComponent válido.");
        }

        /** @var MadComponent $component */
        $component = new $class();
        $component->mount($params);

        return new MadRendered($component->_renderWrapped());
    }

    // ─── Component renderers ──────────────────────────────────────────────────
    // These are called by Blade directives (@madIcon, @madField, etc.)
    // but can also be used directly in PHP controllers.

    /**
     * Lucide icon element.
     * Requires Lucide UMD loaded on the page (mad-ui.js calls lucide.createIcons()).
     */
    public static function _icon(string $name, string $class = '', string $size = ''): string
    {
        $attrs = 'data-lucide="' . htmlspecialchars($name) . '"';
        if ($class) $attrs .= ' class="' . htmlspecialchars($class) . '"';
        if ($size)  $attrs .= ' style="width:' . $size . ';height:' . $size . '"';
        return "<i {$attrs}></i>";
    }

    /**
     * Form field wrapper with label, content slot, and optional hint.
     */
    public static function _field(string $label, string $content, bool $required = false, string $hint = ''): string
    {
        $req     = $required ? ' <span class="mad-required" aria-hidden="true">*</span>' : '';
        $hintHtml = $hint ? "\n  <p class=\"mad-field-hint\">{$hint}</p>" : '';
        return <<<HTML
<div class="mad-field">
  <label class="mad-label">{$label}{$req}</label>
  {$content}{$hintHtml}
</div>
HTML;
    }

    /**
     * Section header with optional icon and description.
     */
    public static function _section(string $title, string $description = '', string $icon = ''): string
    {
        $iconHtml = $icon
            ? '<i data-lucide="' . htmlspecialchars($icon) . '" class="mad-section-icon"></i>'
            : '';
        $descHtml = $description
            ? "\n    <p class=\"mad-text-muted\" style=\"margin:0;font-size:.85rem\">{$description}</p>"
            : '';
        return <<<HTML
<div class="mad-section-header">
  <div class="mad-section-title">
    {$iconHtml}
    <div>
      <strong>{$title}</strong>{$descHtml}
    </div>
  </div>
</div>
HTML;
    }

    /**
     * Alert / info box.
     * @param string $type  info | success | warning | error
     */
    public static function _alert(string $message, string $type = 'info', string $title = '', string $icon = ''): string
    {
        $defaultIcons = [
            'info'    => 'info',
            'success' => 'check-circle',
            'warning' => 'alert-triangle',
            'error'   => 'x-circle',
        ];
        $icon     = $icon ?: ($defaultIcons[$type] ?? 'info');
        $titleHtml = $title ? "<strong>{$title}</strong> " : '';
        return <<<HTML
<div class="mad-alert mad-alert-{$type}" role="alert">
  <i data-lucide="{$icon}"></i>
  <span>{$titleHtml}{$message}</span>
</div>
HTML;
    }

    /**
     * Badge / pill element.
     * @param string $variant  default | primary | success | warning | error | info | dark | white
     */
    public static function _badge(string $text, string $variant = 'default'): string
    {
        return '<span class="mad-badge mad-badge-' . $variant . '">' . $text . '</span>';
    }

    /**
     * Button element.
     * @param string $variant  default | primary | ghost | outline | destructive | link
     */
    public static function _btn(
        string $label,
        string $variant = 'default',
        string $icon = '',
        string $attrs = '',
        string $size = ''
    ): string {
        $iconHtml     = $icon ? '<i data-lucide="' . htmlspecialchars($icon) . '"></i> ' : '';
        $variantClass = $variant !== 'default' ? " mad-btn-{$variant}" : '';
        $sizeClass    = $size ? " mad-btn-{$size}" : '';
        return "<button class=\"mad-btn{$variantClass}{$sizeClass}\" {$attrs}>{$iconHtml}{$label}</button>";
    }

    /**
     * Visual separator, optionally with a label.
     */
    public static function _separator(string $label = ''): string
    {
        if ($label) {
            return "<div class=\"mad-separator\"><span>{$label}</span></div>";
        }
        return '<hr class="mad-separator">';
    }

    /**
     * Card wrapper.
     */
    public static function _card(string $content, string $class = ''): string
    {
        $extra = $class ? " {$class}" : '';
        return "<div class=\"mad-card{$extra}\">{$content}</div>";
    }

    /**
     * Inline CSS file with optional Vue-style scoped isolation.
     *
     * Modes:
     *   _css('path/file.css')               → embed inline (global)
     *   _css('path/file.css', true)         → scoped: prefix selectors with [data-css-{hash}]
     *   _css('path/file.css', 'meu-scope')  → scoped with custom name
     *
     * Scoped output wraps content in <span data-css-{hash} style="display:contents;">
     * and prefixes every selector — only descendants of the wrapper match.
     *
     * Path resolution: tries absolute, project-relative, and views-relative.
     * Returns HTML comment if file not readable (no fatal).
     */
    public static function _css(string $path, bool|string $scope = false): string
    {
        $resolved = self::_resolveCssPath($path);
        if (!$resolved) {
            return "<!-- @css not found: " . htmlspecialchars($path) . " -->";
        }

        $css = (string) file_get_contents($resolved);
        // Texto entre aspas sai da minificação (`content: "a  b"`, `"/*"`,
        // `[title="a, b"]`): vira marcador e volta igual no fim (fw#367).
        $strings = [];
        $css = preg_replace_callback(
            '~("[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|\'[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+\')|/\*.*?\*/~s',
            static function (array $m) use (&$strings): string {
                if (($m[1] ?? '') === '') {
                    return '';
                }
                $key           = "\x01" . count($strings) . "\x01";
                $strings[$key] = $m[1];

                return $key;
            },
            $css
        );
        // Strip comments + collapse whitespace
        $css = preg_replace('/\s+/', ' ', trim($css));
        // `:` e `+` ficam de fora: no SELETOR o espaço antes de `:` é o
        // combinador de descendente (`.a :is(.b)` ≠ `.a:is(.b)`), e dentro de
        // calc()/clamp()/min()/max() o `+` exige espaço em volta (fw#350).
        $css = preg_replace('/\s*([{};,>~])\s*/', '$1', $css);
        $css = preg_replace(['/\(\s+/', '/\s+\)/'], ['(', ')'], $css);
        // Bloco de declarações (`{…}` sem chave dentro): ali o `:` separa
        // propriedade e valor e pode colar. Seletor e @media ficam como estão.
        $css = preg_replace_callback('/\{[^{}]*\}/', static fn (array $m): string => preg_replace('/\s*:\s*/', ':', $m[0]), $css);

        if ($scope === false) {
            $hash = substr(md5_file($resolved), 0, 8);
            $css  = strtr($css, $strings);
            return "<style data-css-src=\"" . htmlspecialchars(basename($path)) . "\" data-hash=\"{$hash}\">{$css}</style>";
        }

        // Scoped mode — prefix every selector with [data-css-{hash}]
        $hash      = is_string($scope) ? preg_replace('/[^a-z0-9-]/i', '', $scope) : substr(md5($resolved . microtime(true)), 0, 8);
        $attr      = "data-css-{$hash}";
        $scopedCss = strtr(self::_scopeCss($css, "[{$attr}]"), $strings);

        return "<span {$attr} style=\"display:contents;\">"
             . "<style data-css-src=\"" . htmlspecialchars(basename($path)) . "\" data-scope=\"{$hash}\">{$scopedCss}</style>"
             . "</span>";
    }

    /**
     * JS de um arquivo do projeto inline num `<script>` (builder#699): o gêmeo
     * do `@css` para o `code_create kind=js`, que mora em `resources/js/` e não
     * tem URL no app.
     *
     *   _jsfile('resources/js/alarme.js')
     *
     * Roda em página inteira, cortina lateral e modal (o framework reexecuta o
     * `<script>` do HTML que injeta) e de novo a cada vez que a tela entra. O
     * corpo vai num bloco `{ … }`: `const`/`let`/`class` do topo ficam no bloco
     * e a segunda abertura não estoura "Identifier has already been declared";
     * para expor algo, `window.nome = …`. `</script` dentro do arquivo vira
     * `<\/script` (não fecha o elemento). Arquivo ilegível vira comentário HTML
     * (sem fatal), como no `@css`.
     */
    public static function _jsfile(string $path): string
    {
        $resolved = self::_resolveCssPath($path);
        if (!$resolved) {
            return "<!-- @jsfile not found: " . htmlspecialchars($path) . " -->";
        }

        $js   = (string) preg_replace('~</(script)~i', '<\\/$1', (string) file_get_contents($resolved));
        $hash = substr(md5_file($resolved), 0, 8);

        return "<script data-js-src=\"" . htmlspecialchars(basename($path)) . "\" data-hash=\"{$hash}\">{\n" . rtrim($js) . "\n}</script>";
    }

    /** Separa a lista de seletores nas vírgulas de fora de parênteses. */
    private static function _splitSelectors(string $selectors): array
    {
        $parts = [];
        $depth = 0;
        $start = 0;
        $len   = strlen($selectors);
        for ($i = 0; $i < $len; $i++) {
            $c = $selectors[$i];
            if ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($c === ',' && $depth === 0) {
                $parts[] = substr($selectors, $start, $i - $start);
                $start   = $i + 1;
            }
        }
        $parts[] = substr($selectors, $start);

        return $parts;
    }

    private static function _resolveCssPath(string $path): ?string
    {
        if (is_readable($path)) {
            return realpath($path);
        }
        $root = defined('PATH') ? PATH : dirname(__DIR__, 3);
        $candidates = [
            $root . '/' . ltrim($path, '/'),
            $root . '/app/resources/views/' . ltrim($path, '/'),
            $root . '/app/lib/include/builder/ui/' . ltrim($path, '/'),
        ];
        foreach ($candidates as $c) {
            if (is_readable($c)) {
                return realpath($c);
            }
        }
        return null;
    }

    /**
     * Prefix every CSS selector with $prefix.
     * Skips @-rules (@media, @keyframes, @font-face, etc) — recurses into @media bodies.
     * Skips :root and html/body selectors (would be unreachable inside scoped wrapper).
     */
    private static function _scopeCss(string $css, string $prefix): string
    {
        $out    = '';
        $len    = strlen($css);
        $i      = 0;
        $depth  = 0;

        while ($i < $len) {
            // Capture @-rule
            if ($css[$i] === '@') {
                $end = strpos($css, '{', $i);
                $sc  = strpos($css, ';', $i);
                if ($sc !== false && ($end === false || $sc < $end)) {
                    // @import, @charset — passthrough until ;
                    $out .= substr($css, $i, $sc - $i + 1);
                    $i = $sc + 1;
                    continue;
                }
                if ($end === false) break;
                $rule = substr($css, $i, $end - $i + 1);
                // For @media/@supports — emit + recurse into body
                $bodyStart = $end + 1;
                $bodyEnd   = self::_matchBrace($css, $end);
                if ($bodyEnd === -1) break;
                $body = substr($css, $bodyStart, $bodyEnd - $bodyStart);
                $out .= $rule . self::_scopeCss($body, $prefix) . '}';
                $i = $bodyEnd + 1;
                continue;
            }

            // Regular selector { ... }
            $end = strpos($css, '{', $i);
            if ($end === false) break;
            $selectors = substr($css, $i, $end - $i);
            $bodyEnd   = self::_matchBrace($css, $end);
            if ($bodyEnd === -1) break;
            $body = substr($css, $end, $bodyEnd - $end + 1);

            // Prefix each comma-separated selector (a vírgula de dentro de
            // `:is(…)`/`:not(…)`/`:where(…)` não separa seletor).
            $parts = array_map('trim', self::_splitSelectors($selectors));
            $prefixed = array_map(function (string $sel) use ($prefix): string {
                if ($sel === '' || preg_match('/^(:root|html|body)\b/', $sel)) {
                    return $sel;
                }
                // Handle :scope explicitly (just the wrapper itself)
                if (str_starts_with($sel, ':scope')) {
                    return $prefix . substr($sel, 6);
                }
                return $prefix . ' ' . $sel;
            }, $parts);

            $out .= implode(',', $prefixed) . $body;
            $i = $bodyEnd + 1;
        }

        return $out;
    }

    private static function _matchBrace(string $css, int $openPos): int
    {
        $depth = 0;
        $len   = strlen($css);
        for ($i = $openPos; $i < $len; $i++) {
            if ($css[$i] === '{') $depth++;
            elseif ($css[$i] === '}') {
                $depth--;
                if ($depth === 0) return $i;
            }
        }
        return -1;
    }

    // ─── Engine illuminate/view (singleton) ──────────────────────────────────

    private static function resolvedCachePath(): string
    {
        $root = defined('PATH') ? PATH : dirname(__DIR__, 3);
        $base = self::$cachePath ?: $root . '/storage/framework/mad-blade';

        // O cache é invalidado pelo mtime do .blade.php do APP. Mas metade da
        // saída vem do MadGridCompiler (framework): subir uma versão nova do
        // framework muda o COMPILADOR sem tocar as views do app, e o Blade
        // devolveria o compilado velho pra sempre (bug real: props novas de
        // <mad-db-blocks> sumindo silenciosamente após upgrade).
        // Carimbar a versão no caminho faz o upgrade trocar de pasta.
        return $base . '/v' . self::frameworkVersion();
    }

    /** Versão do mad-framework (arquivo VERSION do pacote), pra chavear o cache. */
    private static function frameworkVersion(): string
    {
        static $v = null;
        if ($v === null) {
            $file = dirname(__DIR__, 3) . '/VERSION';
            $raw  = is_file($file) ? trim((string) file_get_contents($file)) : '';
            $v    = preg_replace('/[^0-9A-Za-z._-]/', '', $raw) ?: 'dev';
        }

        return $v;
    }

    /**
     * Cria a pasta se ela faltar, sem cair quando outro processo a cria no
     * mesmo instante. A pasta do cache leva a versão do framework no nome
     * (ver resolvedCachePath): no primeiro acesso de um app recém-publicado e
     * depois de cada atualização do framework ela ainda não existe, e os
     * primeiros pedidos chegam juntos. Com `is_dir` + `mkdir` soltos, quem
     * perdia a corrida recebia "mkdir(): File exists" e a página dava erro.
     */
    private static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("MadBlade: não foi possível criar a pasta {$dir}");
        }
    }

    private static function factory(): \Illuminate\View\Factory
    {
        if (self::$factory !== null) {
            return self::$factory;
        }

        $root = defined('PATH') ? PATH : dirname(__DIR__, 3); // project root

        $views    = self::$viewsPath ?: $root . '/resources/views';
        $madViews = dirname(__DIR__) . '/views'; // views do próprio package
        $cache    = self::resolvedCachePath();

        foreach ([$views, $madViews, $cache] as $dir) {
            self::ensureDir($dir);
        }

        $files = new \Illuminate\Filesystem\Filesystem();

        self::$compiler = new MadBladeCompiler($files, $cache);
        self::$compiler->setAppViewsPath($views);

        $resolver = new \Illuminate\View\Engines\EngineResolver();
        $resolver->register('blade', fn () => new MadCompilerEngine(self::$compiler, $files));
        $resolver->register('php',   fn () => new \Illuminate\View\Engines\PhpEngine($files));

        // app views primeiro (permite sobrescrever componentes mad)
        $finder = new \Illuminate\View\FileViewFinder($files, [$views, $madViews]);

        $dispatcher = new \Illuminate\Events\Dispatcher(new \Illuminate\Container\Container());

        self::$factory = new \Illuminate\View\Factory($resolver, $finder, $dispatcher);
        self::$factory->addExtension('blade.php', 'blade');
        foreach (self::$namespaces as $namespace => $paths) {
            $finder->replaceNamespace($namespace, $paths);
        }

        foreach (self::$shared as $key => $value) {
            self::$factory->share($key, $value);
        }

        self::registerDirectives(self::$compiler);
        foreach (self::$customDirectives as $name => $handler) {
            self::$compiler->directive($name, $handler);
        }

        return self::$factory;
    }

    // ─── Blade directives ─────────────────────────────────────────────────────

    private static function registerDirectives(MadBladeCompiler $blade): void
    {
        // @props(['title' => '', 'size' => 'md', 'required' => false])
        // Declara as props do componente com defaults — equivalente a @php $var = $var ?? default; @endphp
        // Não sobrescreve variáveis já definidas (vindas do pai via parseParams).
        $blade->directive('props', function (string $exp): string {
            return "<?php foreach ({$exp} as \$__k => \$__v) { if (!isset(\$\$__k)) \$\$__k = \$__v; } unset(\$__k, \$__v); ?>";
        });

        // @madIcon('name')  or  @madIcon('name', 'css-class')  or  @madIcon('name', '', '20px')
        $blade->directive('madIcon', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_icon({$exp}); ?>";
        });

        // @madField('Label', $inputHtml)  or  @madField('Label', $html, true, 'Hint text')
        $blade->directive('madField', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_field({$exp}); ?>";
        });

        // @madSection('Title')  or  @madSection('Title', 'description', 'icon-name')
        $blade->directive('madSection', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_section({$exp}); ?>";
        });

        // @madAlert('message')  or  @madAlert('message', 'success', 'Title', 'icon')
        $blade->directive('madAlert', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_alert({$exp}); ?>";
        });

        // @madBadge('text')  or  @madBadge('text', 'success')
        $blade->directive('madBadge', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_badge({$exp}); ?>";
        });

        // @madBtn('Label')  or  @madBtn('Save', 'primary', 'save', 'id="btn-save"')
        $blade->directive('madBtn', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_btn({$exp}); ?>";
        });

        // @madSeparator  or  @madSeparator('Section label')
        $blade->directive('madSeparator', function (string $exp): string {
            $arg = trim($exp) ?: "''";
            return "<?php echo \\Mad\\View\\MadBlade::_separator({$arg}); ?>";
        });

        // @madCard($content)  or  @madCard($content, 'extra-class')
        $blade->directive('madCard', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_card({$exp}); ?>";
        });

        // @css('path/file.css')                  → embed inline (global)
        // @css('path/file.css', true)            → Vue-style scoped (auto hash)
        // @css('path/file.css', 'meu-scope')     → scoped with custom name
        //
        // Reads file at compile-render time, minifies, wraps in <style>.
        // Scoped mode prefixes every selector with [data-css-{hash}] and wraps
        // content in <span data-css-{hash} style="display:contents;">.
        $blade->directive('css', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_css({$exp}); ?>";
        });

        // @jsfile('resources/js/x.js')           → o arquivo inline num <script>
        //
        // Gêmeo do @css para JS do projeto (builder#699): lido na renderização,
        // roda também em cortina lateral e modal. Ver _jsfile().
        $blade->directive('jsfile', function (string $exp): string {
            return "<?php echo \\Mad\\View\\MadBlade::_jsfile({$exp}); ?>";
        });

        // @madAction('Class')  →  onclick com navegação completa (Mad.go + friendly URL)
        // @madAction('Class', 'method')
        // @madAction('Class', 'method', ['id' => 42])
        $blade->directive('madAction', function (string $exp): string {
            return "<?php echo \\Mad\\Ui\\MadAction::to({$exp})->onclick(); ?>";
        });

        // @madGet('Class')  →  onclick="Mad.get('Class@show', {})"  chamada parcial (modal/drawer)
        // @madGet('Class', 'method', ['id' => 42])
        $blade->directive('madGet', function (string $exp): string {
            return "<?php echo \\Mad\\Ui\\MadAction::to({$exp})->onget(); ?>";
        });

        // @madUrl('Class')  → só a URL, sem onclick
        $blade->directive('madUrl', function (string $exp): string {
            return "<?php echo \\Mad\\Ui\\MadAction::to({$exp})->url(); ?>";
        });

        // @madBind('prop') → <span data-mad-bind="prop">valor</span>
        // Permite update parcial do span sem re-renderizar o componente inteiro.
        $blade->directive('madBind', function (string $exp): string {
            $prop = trim($exp, "'\" ");
            return "<?php echo '<span data-mad-bind=\"{$prop}\">'
                . htmlspecialchars((string)(\${$prop} ?? ''), ENT_QUOTES)
                . '</span>'; ?>";
        });

        // @madWire(['prop1', 'prop2']) → mad-data='{"prop1":valor,"prop2":valor}'
        // Emite atributo mad-data (alias de x-data via mad-ui.js) com valores iniciais
        // dos props publicos do MadComponent. Combinado com a op bind do MadWire,
        // a UI fica reativa a mudancas server-side sem full re-render.
        $blade->directive('madWire', function (string $exp): string {
            return "<?php
                \$_madCmp = \\Mad\\Component\\MadRenderContext::getComponent();
                \$_madProps = {$exp};
                if (is_string(\$_madProps)) {
                    \$_madProps = array_map('trim', explode(',', \$_madProps));
                }
                \$_madState = [];
                foreach ((array) \$_madProps as \$_p) {
                    if (\$_madCmp && property_exists(\$_madCmp, \$_p)) {
                        \$_madState[\$_p] = \$_madCmp->\$_p;
                    } else {
                        \$_madState[\$_p] = null;
                    }
                }
                echo \"mad-data='\" . htmlspecialchars(json_encode(\$_madState, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS), ENT_QUOTES) . \"'\";
            ?>";
        });

        // @js($value) — serializa PHP value para JSON safe em atributo HTML.
        // Equivalente ao @js() do Laravel: escapa aspas/<>/& via JSON_HEX_* + htmlspecialchars,
        // produzindo expressao JS valida dentro de atributos x-data, x-init, :class, etc.
        //
        // Uso:
        //   <div x-data="{ tem: @js($var) }">              -> "Y"  /  ""  /  null
        //   <div x-init="init(@js($arr))">                  -> [1,2,3]
        //   <div x-data='{ user: @js($user) }'>             -> {"id":1,"nome":"..."}
        //
        // Suporta tanto delimitador " quanto ' no atributo HTML (JSON_HEX_QUOT + JSON_HEX_APOS).
        $blade->directive('js', function (string $exp): string {
            return "<?php echo htmlspecialchars("
                . "json_encode({$exp}, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),"
                . " ENT_QUOTES, 'UTF-8'); ?>";
        });

        // @canAccess('Class') ... @endCanAccess
        // @canAccess('Class', 'method') ... @endCanAccess
        // Renderiza o bloco SOMENTE se o usuário logado tem acesso ao programa
        // (e, opcionalmente, à ação). Fonte da verdade única: PermissionGate.
        // NUNCA leia session('programs') / TSession na view — use esta diretiva.
        $blade->directive('canAccess', function (string $exp): string {
            return "<?php if (mad_can_access({$exp})): ?>";
        });

        $blade->directive('endCanAccess', function (string $exp): string {
            return "<?php endif; ?>";
        });
    }

    /**
     * Runtime do `close="Tela"`: `onclick` do Fechar com a tela de saída e a
     * URL amigável dela assada no servidor (mesma URL do `navigate`). Tela que
     * não resolve fica só com a classe: o Mad.go monta a rota genérica.
     */
    /** Atributo do `<mad-btn duplicate>` (fórum #614): ver MadFormDuplicate::attr(). */
    public static function duplicateFormAttr(array $cfg): string
    {
        return \Mad\Form\MadFormDuplicate::attr($cfg);
    }

    public static function closeFormAttr(string $target): string
    {
        [$class, $method] = array_pad(explode('::', $target, 2), 2, 'show');
        $url = '';
        try {
            $url = \Mad\Ui\MadAction::to($class, $method ?: 'show')->url();
        } catch (\Throwable) {
            $url = '';
        }
        $js = 'Mad.closeForm(this, ' . json_encode(
            ['class' => $class, 'method' => $method ?: 'show', 'url' => $url],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . ')';

        return 'onclick="' . htmlspecialchars($js, ENT_QUOTES, 'UTF-8') . '"';
    }

    /**
     * Runtime do `:attrs` dinâmico somado aos atributos que o compilador põe
     * no `attrs` (mad:click, navigate, atalhos, x-mad-when — fw#635): junta as
     * partes com espaço, pulando as vazias. Cada parte pode ser string,
     * Stringable, null/bool (nada) ou array `['data-x' => 'v', 'hidden' => true]`
     * (vira atributos HTML escapados; `false`/null somem). Outro tipo é
     * ignorado, como o componente faria com ele sozinho.
     */
    public static function joinAttrs(mixed ...$parts): string
    {
        $out = [];
        foreach ($parts as $part) {
            if (is_array($part)) {
                $part = self::attrsFromArray($part);
            } elseif (is_string($part) || is_int($part) || is_float($part) || $part instanceof \Stringable) {
                $part = (string) $part;
            } else {
                continue;
            }
            $part = trim($part);
            if ($part !== '') {
                $out[] = $part;
            }
        }

        return implode(' ', $out);
    }

    /** `['data-x' => 'v', 'hidden' => true, 0 => 'role="tab"']` → atributos HTML. */
    private static function attrsFromArray(array $attrs): string
    {
        $out = [];
        foreach ($attrs as $name => $value) {
            if (is_int($name)) {
                // Lista: cada item já é um pedaço de atributo pronto.
                if (is_string($value) || $value instanceof \Stringable) {
                    $out[] = trim((string) $value);
                }
                continue;
            }
            if ($value === null || $value === false || ! preg_match('/^[^\s"\'<>\/=]+$/', $name)) {
                continue;
            }
            if ($value === true) {
                $out[] = $name;
            } elseif (is_scalar($value) || $value instanceof \Stringable) {
                $out[] = $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
            }
        }

        return implode(' ', array_filter($out, static fn (string $s): bool => $s !== ''));
    }

    /**
     * Os argumentos inline de um `navigate`/`method` fora da listagem
     * (`<mad-btn navigate="Tela::onEdit({cliente_id})">`), lidos na compilação.
     *
     * Fórum #625 r7: o painel grava `Argumentos › Coluna` como `{campo}`. Na
     * listagem o MadGridCompiler troca `{campo}` pelo valor da linha; num botão
     * de formulário o argumento era colado como PHP (`['id' => ({cliente_id})]`)
     * e a tela inteira dava 500 ("syntax error, unexpected token "{"").
     *
     * Devolve:
     *   - null: nenhum `{campo}` e o argumento é PHP válido — segue o caminho de
     *     sempre (`['id' => (expr)]`, o Literal `{{ $form->get('x') }}`);
     *   - o código PHP da lista de argumentos para navInline(): `[['c','cliente_id']]`
     *     (`c` = coluna, só o NOME vai para o código, validado pelo NavColumn)
     *     e `['v', (expr)]` (Literal ao lado de uma coluna);
     *   - 'null': argumento que não dá para montar (`{a'.x().'}`, `{cliente->nome}`,
     *     Literal que não é PHP válido). Nada dele vai para o código: o botão
     *     avisa no clique e a tela abre.
     *
     * @internal do MadBladeCompiler::parseParams().
     */
    public static function navInlinePlan(string $raw): ?string
    {
        $items = self::splitInlineArgs($raw);
        $hasColumn = false;
        foreach ($items as $item) {
            if (self::isColumnArg($item)) {
                $hasColumn = true;
                break;
            }
        }

        if (!$hasColumn) {
            $expr = (string) preg_replace('/\{\{\s*(.+?)\s*\}\}/', '$1', $raw);

            return self::isPhpExpr($expr) ? null : 'null';
        }

        $out = [];
        foreach ($items as $item) {
            if (self::isColumnArg($item)) {
                $name = \Mad\Ui\NavColumn::name($item);
                if ($name === null) {
                    return 'null';
                }
                $out[] = "['c'," . var_export($name, true) . ']';
                continue;
            }
            $expr = (string) preg_replace('/\{\{\s*(.+?)\s*\}\}/', '$1', $item);
            if ($item === '' || str_contains(preg_replace('/\{\{.*?\}\}/s', '', $item) ?? '{', '{')
                || !self::isPhpExpr($expr)) {
                return 'null';
            }
            $out[] = "['v',(" . $expr . ')]';
        }

        return '[' . implode(',', $out) . ']';
    }

    /** `{campo}` (chave simples, não o `{{ … }}` do Blade). */
    private static function isColumnArg(string $item): bool
    {
        return strlen($item) >= 2 && $item[0] === '{' && $item[1] !== '{' && str_ends_with($item, '}');
    }

    /** O trecho é uma expressão PHP que compila (sem executar nada). */
    private static function isPhpExpr(string $expr): bool
    {
        if (trim($expr) === '') {
            return false;
        }
        try {
            token_get_all('<?php return (' . $expr . ');', TOKEN_PARSE);

            return true;
        } catch (\ParseError) {
            return false;
        }
    }

    /**
     * Separa `a, {b}, {{ f($x, $y) }}` nas vírgulas de fora de `{{ }}`, aspas,
     * parênteses e colchetes.
     *
     * @return list<string>
     */
    private static function splitInlineArgs(string $raw): array
    {
        $items = [];
        $cur   = '';
        $depth = 0;
        $quote = null;
        $len   = strlen($raw);
        for ($i = 0; $i < $len; $i++) {
            $ch = $raw[$i];
            if ($quote !== null) {
                $cur .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $cur .= $raw[++$i];
                } elseif ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '{' && substr($raw, $i, 2) === '{{' && ($end = strpos($raw, '}}', $i + 2)) !== false) {
                $cur .= substr($raw, $i, $end + 2 - $i);
                $i = $end + 1;
                continue;
            }
            if ($ch === '\'' || $ch === '"') {
                $quote = $ch;
            } elseif ($ch === '(' || $ch === '[') {
                $depth++;
            } elseif (($ch === ')' || $ch === ']') && $depth > 0) {
                $depth--;
            } elseif ($ch === ',' && $depth === 0) {
                $items[] = trim($cur);
                $cur = '';
                continue;
            }
            $cur .= $ch;
        }
        $items[] = trim($cur);

        return $items;
    }

    /**
     * O clique de um botão fora da listagem com `{campo}` nos argumentos
     * (fórum #625 r7) — ver navInlinePlan().
     *
     * `{campo}` vale o campo do registro que a tela tem aberto (o mesmo que
     * `{{ $form->get('campo') }}`); sem formulário, o valor da tela com esse
     * nome. A coluna vai com o próprio nome e, como na ação da listagem
     * (5.429.1), também no parâmetro de mesma posição do método de destino
     * (`onEdit(int|string $id)` recebe `id`) — GridAction::bindCallArgs().
     *
     * Campo vazio (cadastro ainda não salvo, ou registro sem o valor): o botão
     * não navega e avisa que é preciso salvar antes. Argumento que não pôde ser
     * montado (`$args` null): o botão avisa que a configuração está errada. Em
     * nenhum dos dois a tela deixa de abrir.
     *
     * @param list<array{0: string, 1: mixed}>|null $args ['c', nome da coluna] | ['v', valor]
     */
    public static function navInline(string $class, string $method, ?array $args): string
    {
        if ($args === null || $args === []) {
            return self::navNotice('mad.ui.nav_arg_invalid');
        }

        $sig    = \Mad\Grid\GridAction::navSignature($class, $method);
        $params = [];
        $cols   = [];
        foreach ($args as $i => [$kind, $x]) {
            if ($kind !== 'c') {
                continue;
            }
            $name = (string) $x;
            if (!\Mad\Ui\NavColumn::isName($name)) {
                return self::navNotice('mad.ui.nav_arg_invalid');
            }
            $v = self::navRecordValue($name);
            if (!is_scalar($v) || trim((string) $v) === '') {
                return self::navNotice('mad.ui.nav_arg_empty');
            }
            $params[$name] = (string) $v;
            $cols[$i]      = $name;
        }
        // Literal ao lado de uma coluna: vai para o parâmetro da mesma posição.
        foreach ($args as $i => [$kind, $x]) {
            if ($kind === 'c') {
                continue;
            }
            $key = $sig[$i][0] ?? ($i === 0 ? 'id' : null);
            if ($key !== null && !array_key_exists($key, $params) && (is_scalar($x) || $x === null)) {
                $params[$key] = $x;
            }
        }
        $params = \Mad\Grid\GridAction::bindCallArgs($class, $method, $cols, $params);

        return MadAction::to($class, $method, $params)->auto();
    }

    /** Valor do campo `$name` no registro aberto da tela. */
    private static function navRecordValue(string $name): mixed
    {
        $form = \Mad\Component\MadRenderContext::getForm();
        if ($form !== null) {
            return $form->get($name);
        }

        return \Mad\Component\MadRenderContext::current()[$name] ?? null;
    }

    /** onclick que só avisa (sem navegar). */
    private static function navNotice(string $key): string
    {
        $msg = json_encode(mad_t($key), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
        $js  = "if(typeof madToast==='function'){madToast(" . $msg . ",'warning')}";

        return 'onclick="' . htmlspecialchars($js, ENT_QUOTES, 'UTF-8') . '" data-mad-nav-notice="'
            . htmlspecialchars(substr($key, strrpos($key, '.') + 1), ENT_QUOTES, 'UTF-8') . '"';
    }

    /**
     * Destino de um `:navigate` dinâmico, avaliado em execução (fw#589):
     * `'Tela::onEdit(' . $id . ')'` → classe `Tela`, método `onEdit`, params
     * `['id' => '4']` — a mesma leitura do `navigate="Tela::onEdit({{ $id }})"`
     * literal. Sem `::` é só a classe (como antes).
     *
     * @return array{class: string, method: ?string, params: array<string, mixed>}
     */
    public static function navSplit(mixed $v): array
    {
        $v = trim((string) $v);
        if (preg_match('/^([A-Za-z_\\\\][\\w\\\\]*)::(\\w+)\\s*(?:\\((.*)\\))?$/s', $v, $m)) {
            $arg = trim($m[3] ?? '');
            if ($arg !== '' && preg_match('/^([\'"])(.*)\\1$/s', $arg, $q)) {
                $arg = $q[2];
            }

            return ['class' => $m[1], 'method' => $m[2], 'params' => $arg === '' ? [] : ['id' => $arg]];
        }

        return ['class' => $v, 'method' => null, 'params' => []];
    }

    /**
     * `:params` do `navigate`: array, JSON ou o objeto no jeito do JS que a
     * documentação mostra (`'{id: 42}'`, `"{id: 42, aba: 'x'}"`). Só o JSON
     * estrito era lido: o objeto do JS virava [] e o método de destino recebia
     * o pedido inteiro no 1º argumento — TypeError "int, array given" (fw#516).
     *
     * @return array<string, mixed>
     */
    public static function navParams(mixed $v): array
    {
        if (is_array($v)) {
            return $v;
        }
        if (!is_string($v) || trim($v) === '') {
            return [];
        }
        $json = json_decode($v, true);
        if (is_array($json)) {
            return $json;
        }
        $relaxed = preg_replace("/'([^'\\\\]*)'/", '"$1"', $v);
        $relaxed = preg_replace('/([{,]\\s*)([A-Za-z_]\\w*)\\s*:/', '$1"$2":', (string) $relaxed);
        $json = json_decode((string) $relaxed, true);

        return is_array($json) ? $json : [];
    }

    /**
     * O texto Blade de uma view pelo nome (`pages.x`), ou null. Para quem
     * precisa saber o que a tela lê sem desenhá-la de novo.
     */
    public static function viewSource(string $view): ?string
    {
        try {
            $path = self::factory()->getFinder()->find($view);
        } catch (\Throwable $e) {
            return null;
        }
        $src = @file_get_contents($path);

        return is_string($src) ? $src : null;
    }
}
