{{-- <mad-dash-filters style="toolbar"> renderer --}}
{{-- UM unico <mad-form> envolve toda a toolbar. Cada filtro vira um popover    --}}
{{-- com mini-button + dropdown. Apply submete o form unico (todos os campos    --}}
{{-- aplicam-se de uma vez). Isso evita o problema de multiplos tokens          --}}
{{-- __mad_form em $_REQUEST (ultimo ganha → schema parcial → getData() filtra  --}}
{{-- fora os campos de outras popovers).                                        --}}
@php
    use Mad\Support\CssUnits;
    use Mad\View\MadBlade;
    // Variáveis da view (e $that) para as expressões dos campos (`:filters="$that->…"`):
    // cada campo é renderizado à parte e, sem elas, dava "Undefined variable".
    $__madScope = \Mad\Dashboard\MadDashFiltersCompiler::viewScope(get_defined_vars());
    // Rótulos/botões configuráveis no wrapper (apply-label, clear-label, no-refresh).
    $chrome = \Mad\Dashboard\MadDashFiltersCompiler::chrome($wrapper ?? []);
    $component    = \Mad\Component\MadRenderContext::getComponent();
    $isFilterable = $component instanceof \Mad\Filters\MadFilterable;
    $totalActive  = $isFilterable ? $component->activeFiltersCount($fields) : 0;
    // Celular (fw#495): abaixo de 640 px a barra vira um botão "Filtros (n)"
    // que abre os filtros empilhados — padrão no tema ERP, opt-in com
    // mobile="button" (mobile="inline" desliga). Fora disso o botão some.
    $_mobile = strtolower(trim((string) ($wrapper['mobile'] ?? '')));
    // Só filtro de LISTA (select, combo, busca no banco, opções) leva a seta;
    // data e hora levam o ícone do calendário/relógio; texto, número e caixa
    // de marcar ficam sem — a seta prometia uma lista que não existia.
    $_listTypes = ['select', 'dbselect', 'dbcombo', 'dbsearch', 'radio'];
    $_iconTypes = ['date' => 'calendar', 'daterange' => 'calendar', 'datetime' => 'calendar', 'time' => 'clock'];
@endphp

<mad-form submit="onShow">
    <div class="mad-dashf-toolbar" x-data="{ mOpen: false }" :class="{ 'mad-dashf-m-open': mOpen }"@if (in_array($_mobile, ['button', 'inline'], true)) data-mobile="{{ $_mobile }}"@endif>
        <button type="button" class="mad-dashf-m-toggle" @click="mOpen = !mOpen" :aria-expanded="mOpen ? 'true' : 'false'">
            <i data-lucide="sliders-horizontal" style="width:15px;height:15px;"></i>
            <span>{{ $totalActive > 0 ? mad_t('mad.dashf.filters_with_count', ['n' => $totalActive]) : mad_t('mad.dashf.filters') }}</span>
            <span class="mad-dashf-mini-chev" aria-hidden="true">▾</span>
        </button>
        {{-- Campos num grupo que quebra linha; as ações (contagem, Atualizar,
             Limpar) num grupo à parte, que nunca desce sozinho para outra linha. --}}
        <div class="mad-dashf-fields">
        @foreach ($fields as $field)
            @if ($field['type'] === 'period-monthyear')
                {{-- period-monthyear sem form interno — Apply submete o form pai --}}
                @php
                    $periodHtml = base64_decode($field['raw_html_b64']);
                    // Injeta wrap-form="false" no tag <mad-period-monthyear ...>
                    // pra evitar form aninhado.
                    if (strpos($periodHtml, 'wrap-form=') === false) {
                        $periodHtml = preg_replace(
                            '#<mad-period-monthyear\b#',
                            '<mad-period-monthyear wrap-form="false"',
                            $periodHtml,
                            1
                        );
                    }
                @endphp
                {!! MadBlade::renderString($periodHtml, $__madScope) !!}

            @else
                @php
                    $name   = $field['attrs']['name']  ?? '';
                    // daterange: 2 props (name_start/name_end) — o clear limpa
                    // ambas via clearFilter("a|b") e o label vem do attr.
                    if (($field['type'] ?? '') === 'daterange' && $name === '') {
                        $name = trim(($field['attrs']['name_start'] ?? '') . '|' . ($field['attrs']['name_end'] ?? ''), '|');
                    }
                    $label  = $field['attrs']['label'] ?? ucfirst($name);
                    // Guard instanceof (nao truthiness): host MadComponent puro
                    // sem MadFilterable fatalava em isFilterActive().
                    $active = $isFilterable && $component->isFilterActive($field);
                    $valLbl = $active ? $component->resolveFilterLabel($field) : ($field['attrs']['placeholder'] ?? mad_t('mad.dashf.all'));
                    $cls    = $active ? 'mad-dashf-mini active' : 'mad-dashf-mini';
                    $ftype  = (string) ($field['type'] ?? '');
                    $icon   = $_iconTypes[$ftype] ?? null;
                    $isList = in_array($ftype, $_listTypes, true);
                    // name vai dentro de JS-em-atributo: restringe a identifier (| = filtro composto).
                    $safeName  = preg_replace('/[^\w\-|]/', '', $name);
                    $attrClear = 'data-mad-click="clearFilter(\'' . $safeName . '\')"';
                @endphp

                {{-- madDashPop (fw#658): Cancelar, ×, Esc e clique fora devolvem o valor da abertura. --}}
                <div class="mad-dashf-anchor" x-data="madDashPop()">
                    {{-- Caixa de campo: rótulo como prefixo discreto; sem valor, o
                         placeholder sai apagado (is-empty), nunca com cara de valor escolhido. --}}
                    <button type="button" class="{{ $cls }}" x-ref="trigger" @click="toggle()"@if ($active) title="{{ $label }}: {{ $valLbl }}"@endif
                            aria-haspopup="true" :aria-expanded="open ? 'true' : 'false'">
                        <span class="mad-dashf-mini-lbl">{{ $label }}</span>
                        <span class="mad-dashf-mini-val{{ $active ? '' : ' is-empty' }}">{{ $valLbl }}</span>
                        @if ($isList)
                            <span class="mad-dashf-mini-chev" aria-hidden="true">▾</span>
                        @elseif ($icon)
                            <i data-lucide="{{ $icon }}" class="mad-dashf-mini-ico" aria-hidden="true"></i>
                        @endif
                    </button>
                    @php
                        $isMulti = !empty($field['attrs']['multiple']);
                        // Largura em percentual é a parte do campo no painel; no balão ele é o único.
                        $fieldHtml = CssUnits::fullPercent(static fn () => MadBlade::renderString(base64_decode($field['raw_html_b64']), $__madScope));
                    @endphp
                    {{-- multi: largura FIXA — o campo cresce ao mostrar os nomes
                         escolhidos quando a lista fecha, e o popover alargando
                         movia o botão Aplicar para fora do clique. --}}
                    {{-- Enter num campo (fórum #475): o navegador "clica" no 1º botão de enviar do
                         formulário, que é do balão de OUTRO filtro. Esse clique (detail 0, cursor
                         ainda no campo) não é clique fora: contado como fora, desfazia o texto
                         digitado antes do envio e o filtro ia vazio. --}}
                    <div class="mad-dashf-pop" x-show="open" x-cloak @if ($isMulti) style="width:340px;max-width:calc(100vw - 32px)" @endif
                         @click.outside.capture="if (($event.detail || !$el.contains(document.activeElement)) && !$event.target.closest('.mad-sel-dropdown') && !$refs.trigger.contains($event.target)) cancel()" @keydown.escape.window="if (open) cancel(true)">
                        <div class="mad-dashf-pop-head">
                            <span>{{ mad_t('mad.dashf.filter_by', ['label' => mb_strtolower($label)]) }}</span>
                            <button type="button" class="mad-dashf-pop-close" @click="cancel()" aria-label="{{ mad_t('mad.btn.close') }}">×</button>
                        </div>
                        {{-- Seleção múltipla: a lista do select abre PARA BAIXO por cima do
                             popover (teleportada) e cobriria os botões — ações vão pro topo. --}}
                        @if (!$isMulti)
                            {!! $fieldHtml !!}
                        @endif
                        <div class="mad-dashf-pop-actions" @if ($isMulti) style="margin:0 0 10px" @endif>
                            @if ($active)
                                <mad-btn variant="ghost" size="sm" icon="x-circle" :attrs="$attrClear">{{ mad_t('mad.btn.clear') }}</mad-btn>
                            @endif
                            <mad-btn variant="ghost" size="sm" :attrs="'@click.prevent=\'cancel()\''">{{ mad_t('mad.btn.cancel') }}</mad-btn>
                            <mad-btn type="submit" variant="primary" size="sm" icon="check">{{ $chrome['apply'] }}</mad-btn>
                        </div>
                        @if ($isMulti)
                            {!! $fieldHtml !!}
                        @endif
                    </div>
                </div>
            @endif
        @endforeach
        </div>

        <div class="mad-dashf-actions">
            @if ($totalActive > 0)
                <span class="mad-dashf-pill">{{ $totalActive === 1 ? mad_t('mad.dashf.filter_one') : mad_t('mad.dashf.filter_many', ['n' => $totalActive]) }}</span>
            @endif
            @if ($chrome['refresh'])
            <mad-btn variant="ghost" icon="refresh-cw" size="sm" mad:click="onAtualizar">{{ mad_t('mad.btn.refresh') }}</mad-btn>
            @endif
            <mad-btn variant="ghost" icon="x-circle" size="sm" mad:click="onLimpar">{{ $chrome['clear'] }}</mad-btn>
        </div>
    </div>
</mad-form>
