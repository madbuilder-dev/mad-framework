{{-- ====================================================================
    Chevron do <mad-row-expand> de UMA linha (fórum #127).

    Usado pelo data-grid.blade.php (linhas normais, agrupadas e cartão), pelo
    data-grid-row.blade.php (manage_row) e pelo MadDataGrid::_buildCardHtml().
    O clique é o Mad.rowAttach com `expand`: abre a tela alvo numa linha logo
    abaixo e fecha no segundo clique (aria-expanded acompanha). No cartão não
    há <tr>: o botão vai no rodapé e a tela abre na cortina lateral.

    Linha que não passa na condição (display-condition / when-*) ou perfil sem
    acesso à tela alvo (modo "ocultos"): a célula fica vazia — a coluna segue
    alinhada.

    Com `show-count` (fórum #659) o número de registros da tela alvo vai ao lado
    do chevron; zero deixa o botão apagado, mas ele abre igual. Sem a opção, ou
    sem número na linha, o HTML é o de sempre, byte a byte.

    Variáveis: $rxAction (GridAction|null), $row (array), $rowId,
               $card (bool, opcional — botão do rodapé do cartão)
==================================================================== --}}
@php
    $_rxCard = (bool) ($card ?? false);
    $_rx = (($rxAction ?? null) instanceof \Mad\Grid\GridAction && $rxAction->isVisible($row))
        ? $rxAction->getTransformed($row)
        : null;
    $_rxId = $_rx ? ($row[$_rx->idField] ?? $rowId) : null;
    $_rxCount = $_rx ? $rxAction->rowCount($rowId) : null;
    $_rxClass = $_rxCount !== null ? ' mad-dg-expand-btn--count' . ($_rxCount === 0 ? ' mad-dg-expand-btn--empty' : '') : '';
    $_rxLabel = $_rx ? \Mad\Grid\RowCount::label($_rx->label, $_rxCount) : '';
    $_rxBadge = $_rxCount !== null ? '<span class="mad-dg-expand-count" aria-hidden="true">' . \Mad\Grid\RowCount::text($_rxCount) . '</span>' : '';
@endphp
@if($_rxCard)
@if($_rx)
<button type="button" class="mad-dg-card-action mad-dg-expand-btn{{ $_rxClass }}"@if($_rxCount !== null) aria-label="{{ $_rxLabel }}"@endif {!! $_rx->stateAttrs($row) !!}
        title="{{ $_rx->tooltip($row) }}"{!! $_rx->tipAttr($row) !!} aria-expanded="false" {!! $_rx->getNavAttr($_rxId, $row) !!}>
    <i data-lucide="{{ $_rx->icon }}" style="width:14px;height:14px;"></i><span>{{ $_rx->label }}</span>{!! $_rxBadge !!}
</button>
@endif
@else
<td class="mad-dg-cell mad-dg-expand-cell">
    @if($_rx)
    <button type="button" class="mad-dg-expand-btn{{ $_rxClass }}" {!! $_rx->stateAttrs($row) !!}
            title="{{ $_rx->tooltip($row) }}"{!! $_rx->tipAttr($row) !!} aria-label="{{ $_rxLabel }}" aria-expanded="false"
            {!! $_rx->getNavAttr($_rxId, $row) !!}>
        <i data-lucide="{{ $_rx->icon }}" style="width:16px;height:16px;"></i>{!! $_rxBadge !!}
    </button>
    @endif
</td>
@endif
