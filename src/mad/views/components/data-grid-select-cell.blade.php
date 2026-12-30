{{-- ====================================================================
    Célula do checkbox de seleção de UMA linha (<mad-grid selectable>).

    Usado pelo data-grid.blade.php (linhas normais e agrupadas) e pelo
    data-grid-row.blade.php (manage_row). O estado vive no Alpine
    `madDataGrid` (isSelected/toggleRow); sem `name` de propósito: não é
    campo de formulário — a seleção viaja no campo oculto `__mad_grid_sel`.

    Com <mad-row-select>, a linha que não pode ser marcada vem sem a caixa ou
    com ela apagada (aria-disabled + data-mad-deny: o mad-ui.js barra o clique,
    o Espaço e o toque, e mostra a dica).

    Variáveis: $rowId (int|string)
               $gridSelectMarks (opcional) [id => ['ok', 'mode', 'reason']]
               $gridSelectLive  (opcional) linha redesenhada: avisa a grade
==================================================================== --}}
@php
    $_selId = json_encode((string) $rowId, JSON_UNESCAPED_UNICODE);
    $_selMark = is_array($gridSelectMarks ?? null) ? ($gridSelectMarks[(string) $rowId] ?? ['ok' => false, 'mode' => 'hide', 'reason' => '']) : null;
    $_selLive = $_selMark !== null && !empty($gridSelectLive) ? ' x-init="markable(' . e($_selId) . ', ' . ($_selMark['ok'] ? 'true' : 'false') . ')"' : '';
@endphp
@if($_selMark !== null && !$_selMark['ok'])
<td class="mad-dg-cell mad-dg-select-cell" @click.stop{!! $_selLive !!}>
@if($_selMark['mode'] === 'disable')
    <input type="checkbox" class="mad-dg-select" value="{{ $rowId }}"
           aria-label="{{ __('grid.select_row') }}" aria-disabled="true" data-mad-deny
           title="{{ $_selMark['reason'] !== '' ? $_selMark['reason'] : mad_t('mad.grid.select_rule_row') }}">
@endif
</td>
@else
<td class="mad-dg-cell mad-dg-select-cell" @click.stop{!! $_selLive !!}>
    <input type="checkbox" class="mad-dg-select" value="{{ $rowId }}"
           aria-label="{{ __('grid.select_row') }}"
           :checked="isSelected({{ $_selId }})"
           @change="toggleRow({{ $_selId }}, $event.target.checked)">
</td>
@endif
