{{-- ====================================================================
    Editor inline para o modo edit-mode="inline" do MadDataGrid.

    Variaveis esperadas:
      $col            \Mad\Grid\GridColumn
      $rowId          int|string
      $cellVal        mixed (valor cru da celula)
      $editInitVal    mixed (valor formatado para edicao — date pode vir Y-m-d)
      $editComboOptions    array (cache de options para dbcombo, indexado por $col->field)
      $editSearchToken     array (token para dbunique-search, indexado por $col->field)
      $editSearchPreloaded array ([colField => [id => label]] dos labels precarregados)
==================================================================== --}}
@php
    // Literal JS do id da linha (inteiro cru, resto como string JSON) — sem
    // isto uma PK de texto saia `commitInline(0198f1e2-…,…)`: SyntaxError que o
    // Alpine engole e a edicao inline nao salvava nada. Ver MadDataGrid::rowIdJs().
    $rowIdJs = \Mad\Grid\MadDataGrid::rowIdJs($rowId);
@endphp
@if($col->editType === 'select')
    <select class="mad-select mad-dg-inline-input" data-mad-dg-edit
            @change="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},$event.target.value)">
        @foreach($col->editOpts as $ov => $ol)
        <option value="{{ $ov }}" {{ (string)$cellVal===(string)$ov?'selected':'' }}>{{ $ol }}</option>
        @endforeach
    </select>
@elseif($col->editType === 'dbcombo')
    @php $opts = $editComboOptions[$col->field] ?? []; @endphp
    <select class="mad-select mad-dg-inline-input"
            data-mad-select data-mad-dg-edit
            @change="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},$event.target.value)">
        <option value="">—</option>
        @foreach($opts as $ov => $ol)
        <option value="{{ $ov }}" {{ (string)$cellVal===(string)$ov?'selected':'' }}>{{ $ol }}</option>
        @endforeach
    </select>
@elseif($col->editType === 'dbunique-search')
    @php
        $tok    = $editSearchToken[$col->field] ?? '';
        $preMap = $editSearchPreloaded[$col->field] ?? [];
        $preLbl = $preMap[(string)$cellVal] ?? '';
    @endphp
    <select class="mad-dg-inline-input"
            data-mad-dbsearch data-mad-dg-edit
            data-mad-search-token="{{ $tok }}"
            data-min-length="{{ $col->editMinLength }}"
            data-placeholder="{{ mad_t('mad.ui.type_to_search') }}"
            @change="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},$event.target.value)">
        <option value=""></option>
        @if((string)$cellVal !== '' && $preLbl !== '')
        <option value="{{ $cellVal }}" selected>{{ $preLbl }}</option>
        @endif
    </select>
@elseif($col->editType === 'date')
    @php
        $eid = 'dgdt_' . $rowId . '_' . preg_replace('/[^a-z0-9_]/i', '_', $col->field);
        $iso = !empty($cellVal) ? (string)$cellVal : '';
        // Valor como o seletor devolve (`databaseMask`): a célula só grava
        // quando a data muda (o seletor avisa a cada tecla com a data completa).
        $isoShown = ($__t = strtotime($iso)) ? date('Y-m-d', $__t) : '';
        $dpCfg = [
            'displayMask'  => \Mad\Support\DateMask::date(),
            'databaseMask' => 'yyyy-mm-dd',
            'initialValue' => $iso,
        ];
    @endphp
    <div class="mad-input-group mad-dg-datepicker-wrap" style="position:relative;"
         x-data="madDatePicker(Object.assign({{ json_encode($dpCfg, JSON_UNESCAPED_UNICODE) }}, {
            onCommit: function(iso) {
                // No nó do seletor: o aviso pode vir de um escopo filho (dia do calendário).
                var box = this.$root || this.$el;
                // Data que não existe (31/02/2026): o seletor a desloca para
                // 03/03/2026 e a célula gravaria outra data calada. Vai a
                // digitada, e o servidor a recusa com o erro da célula.
                var typed = box.querySelector ? box.querySelector('input.mad-dg-inline-input') : null;
                // Na ordem da máscara do seletor: em inglês o texto é mês/dia (fw#586).
                var monthFirst = String(this._displayMask || '').indexOf('mm') === 0;
                var tm = typed ? /^(\d{2})\/(\d{2})\/(\d{4})(?: (\d{2}):(\d{2}))?$/.exec(typed.value || '') : null;
                if (tm && iso) {
                    var asTyped = tm[3] + '-' + (monthFirst ? tm[1] + '-' + tm[2] : tm[2] + '-' + tm[1]) + (tm[4] ? ' ' + tm[4] + ':' + tm[5] : '');
                    if (asTyped !== iso) iso = asTyped;
                }
                if (box._dgLast === undefined) box._dgLast = {{ json_encode($isoShown) }};
                if (iso === box._dgLast) return;
                box._dgLast = iso;
                // Grava pela própria grade, como as outras células (marca de
                // salvando, aviso de rede). `window.MadWire` não existia e a
                // data editada nunca chegava ao servidor (fw#361).
                var g = this.$el.closest('.mad-dg-wrap');
                var d = (g && window.Alpine) ? window.Alpine.$data(g) : null;
                if (d && typeof d.commitInline === 'function') { d.commitInline({{ $rowIdJs }}, {!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!}, iso); return; }
                var w = this.$el.closest('[mad-component]');
                if (w && typeof MadWire !== 'undefined') MadWire.call(w, 'onInlineSave', [{{ $rowIdJs }}, {!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!}, iso]);
            }
         }))"
         @keydown.escape.window="close()"
         @click.outside="close()">
        <input id="{{ $eid }}" type="text" autocomplete="off" inputmode="numeric"
               class="mad-input mad-dg-inline-input{{ $col?->editAlignClass() }} mad-dg-datepicker"
               placeholder="{{ \Mad\Support\DateMask::placeholder() }}"
               @keydown.enter="$event.target.blur()">
        <button type="button" class="mad-datepicker-btn" tabindex="-1" @click="toggle()">
            <i data-lucide="calendar" style="width:14px;height:14px;"></i>
        </button>
        @include('components.partials.date-popup', ['withTime' => false])
    </div>
@elseif($col->editType === 'datetime')
    @php
        $eid = 'dgdt_' . $rowId . '_' . preg_replace('/[^a-z0-9_]/i', '_', $col->field);
        $iso = !empty($cellVal) ? (string)$cellVal : '';
        // Valor como o seletor devolve (`databaseMask`): a célula só grava
        // quando a data muda (o seletor avisa a cada tecla com a data completa).
        $isoShown = ($__t = strtotime($iso)) ? date('Y-m-d H:i', $__t) : '';
        $dpCfg = [
            'displayMask'  => \Mad\Support\DateMask::datetime(),
            'databaseMask' => 'yyyy-mm-dd hh:ii',
            'initialValue' => $iso,
        ];
    @endphp
    <div class="mad-input-group mad-dg-datepicker-wrap" style="position:relative;"
         x-data="madDateTimePicker(Object.assign({{ json_encode($dpCfg, JSON_UNESCAPED_UNICODE) }}, {
            onCommit: function(iso) {
                // No nó do seletor: o aviso pode vir de um escopo filho (dia do calendário).
                var box = this.$root || this.$el;
                // Data que não existe (31/02/2026): o seletor a desloca para
                // 03/03/2026 e a célula gravaria outra data calada. Vai a
                // digitada, e o servidor a recusa com o erro da célula.
                var typed = box.querySelector ? box.querySelector('input.mad-dg-inline-input') : null;
                // Na ordem da máscara do seletor: em inglês o texto é mês/dia (fw#586).
                var monthFirst = String(this._displayMask || '').indexOf('mm') === 0;
                var tm = typed ? /^(\d{2})\/(\d{2})\/(\d{4})(?: (\d{2}):(\d{2}))?$/.exec(typed.value || '') : null;
                if (tm && iso) {
                    var asTyped = tm[3] + '-' + (monthFirst ? tm[1] + '-' + tm[2] : tm[2] + '-' + tm[1]) + (tm[4] ? ' ' + tm[4] + ':' + tm[5] : '');
                    if (asTyped !== iso) iso = asTyped;
                }
                if (box._dgLast === undefined) box._dgLast = {{ json_encode($isoShown) }};
                if (iso === box._dgLast) return;
                box._dgLast = iso;
                // Grava pela própria grade, como as outras células (marca de
                // salvando, aviso de rede). `window.MadWire` não existia e a
                // data editada nunca chegava ao servidor (fw#361).
                var g = this.$el.closest('.mad-dg-wrap');
                var d = (g && window.Alpine) ? window.Alpine.$data(g) : null;
                if (d && typeof d.commitInline === 'function') { d.commitInline({{ $rowIdJs }}, {!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!}, iso); return; }
                var w = this.$el.closest('[mad-component]');
                if (w && typeof MadWire !== 'undefined') MadWire.call(w, 'onInlineSave', [{{ $rowIdJs }}, {!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!}, iso]);
            }
         }))"
         @keydown.escape.window="close()"
         @click.outside="close()">
        <input id="{{ $eid }}" type="text" autocomplete="off" inputmode="numeric"
               class="mad-input mad-dg-inline-input{{ $col?->editAlignClass() }} mad-dg-datetimepicker"
               placeholder="{{ \Mad\Support\DateMask::placeholder(\Mad\Support\DateMask::datetime()) }}"
               @keydown.enter="$event.target.blur()">
        <button type="button" class="mad-datepicker-btn" tabindex="-1" @click="toggle()">
            <i data-lucide="calendar-clock" style="width:14px;height:14px;"></i>
        </button>
        @include('components.partials.date-popup', ['withTime' => true])
    </div>
@elseif($col->editType === 'number')
    {{-- Texto com o separador do APP: o <input type="number"> mostra o decimal no idioma do navegador (#591). --}}
    @php
        $_dgNumShow = is_numeric($editInitVal) ? str_replace('.', \Mad\Support\ValueFormatter::separators()[0], (string) $editInitVal) : (string) $editInitVal;
        $_dgNumMin  = $col->editMin !== null ? (string) $col->editMin : 'null';
        $_dgNumMax  = $col->editMax !== null ? (string) $col->editMax : 'null';
    @endphp
    <input type="text" inputmode="decimal" class="mad-input mad-dg-inline-input{{ $col?->editAlignClass() }}" value="{{ $_dgNumShow }}"
           data-edit-number
           @focus="madSelectOnFocus($event)"
           @input="madDgNumberRaw($event.target)"
           @blur="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},madDgNumberRaw($event.target, {{ $_dgNumMin }}, {{ $_dgNumMax }}, true))"
           @keydown.enter="$event.target.blur()">
@elseif($col->editType === 'numeric')
    @php [$_dgDec, $_dgTho] = \Mad\Support\ValueFormatter::separators(); $fmtVal = number_format((float)$cellVal, $col->editDecimals, $_dgDec, $_dgTho); @endphp
    <div style="display:flex;align-items:center;gap:4px;" x-data="{ rawV: {{ json_encode((float)$cellVal) }} }">
        @if($col->editPrefix)<span class="mad-dg-edit-prefix">{{ $col->editPrefix }}</span>@endif
        <input type="text" inputmode="decimal" class="mad-input mad-dg-inline-input{{ $col?->editAlignClass() }}" value="{{ $fmtVal }}"
               data-edit-money data-edit-decimals="{{ $col->editDecimals }}"
               @focus="madSelectOnFocus($event)"
               @input="rawV = madDgMoneyMask($event.target, {{ $col->editDecimals }})"
               @blur="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},rawV)"
               @keydown.enter="$event.target.blur()">
        @if($col->editSuffix)<span class="mad-dg-edit-prefix">{{ $col->editSuffix }}</span>@endif
    </div>
@elseif($col->editType === 'money')
    @php [$_dgDec, $_dgTho] = \Mad\Support\ValueFormatter::separators(); $fmtVal = number_format((float)$cellVal, $col->editDecimals, $_dgDec, $_dgTho); @endphp
    <div style="display:flex;align-items:center;gap:4px;" x-data="{ rawV: {{ json_encode((float)$cellVal) }} }">
        @if($col->editPrefix)<span class="mad-dg-edit-prefix">{{ $col->editPrefix }}</span>@endif
        <input type="text" inputmode="decimal" class="mad-input mad-dg-inline-input{{ $col?->editAlignClass() }}" value="{{ $fmtVal }}"
               data-edit-money data-edit-decimals="{{ $col->editDecimals }}"
               @focus="madSelectOnFocus($event)"
               @input="rawV = madDgMoneyMask($event.target, {{ $col->editDecimals }})"
               @blur="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},rawV)"
               @keydown.enter="$event.target.blur()">
    </div>
@elseif($col->editType === 'spinner')
    <div class="mad-input-group" x-data="madSpinnerField({ min: {{ $col->editMin !== null ? $col->editMin : 'null' }}, max: {{ $col->editMax !== null ? $col->editMax : 'null' }}, step: {{ $col->editStep ?? 1 }} })" style="display:inline-flex;align-items:center;">
        <button type="button" class="mad-spinner-btn" @click="decrement()" :disabled="isAtMin()"><i data-lucide="minus" style="width:12px;height:12px;"></i></button>
        <input type="number" class="mad-input mad-dg-inline-input{{ $col?->editAlignClass() }}" x-ref="input" value="{{ $editInitVal }}"
               step="{{ $col->editStep ?? 1 }}"
               @if($col->editMin !== null) min="{{ $col->editMin }}" @endif
               @if($col->editMax !== null) max="{{ $col->editMax }}" @endif
               @change="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},$event.target.value)"
               @keydown.enter="$event.target.blur()">
        <button type="button" class="mad-spinner-btn" @click="increment()" :disabled="isAtMax()"><i data-lucide="plus" style="width:12px;height:12px;"></i></button>
    </div>
@elseif($col->editType === 'color')
    <div class="mad-colorfield-wrap" x-data="madColorField({!! \Mad\View\PhpLiteral::jsInAttr((string) ($cellVal ?: '#000000')) !!})" x-init="init()">
        <input type="text" class="mad-input mad-colorfield-input mad-dg-inline-input"
               x-model="color"
               @input="syncFromInput()"
               @blur="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},color)"
               placeholder="#000000" autocomplete="off">
        <button type="button" class="mad-colorfield-swatch"
                x-ref="swatch" :style="swatchStyle()"
                @click.prevent="pickr && pickr.show()"></button>
    </div>
@elseif($col->editType === 'textarea')
    <textarea class="mad-input mad-dg-inline-input{{ $col?->editAlignClass() }}" rows="{{ $col->editRows }}"
              @blur="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},$event.target.value)">{{ $cellVal }}</textarea>
@else
    <input type="text" class="mad-input mad-dg-inline-input{{ $col?->editAlignClass() }}" value="{{ $cellVal }}"
           @blur="commitInline({{ $rowIdJs }},{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!},$event.target.value)"
           @keydown.enter="$event.target.blur()">
@endif
