@php
    /**
     * mad-dbsort-list-field — Lista ordenavel via drag-and-drop com auto-query do banco.
     *
     * Lista ordenavel de banco. Carrega items do banco via Eloquent/QuerySource
     * no render e renderiza com Sortable.js (mesmo visual do sort-list-field).
     *
     * Props DB:
     *   model       string   Classe do model Eloquent (obrigatorio)
     *   database    string   Conexao (padrao: main_database)
     *   key         string   Campo da PK (padrao: 'id')
     *   display     string   Campo a exibir; suporta template '{nome} ({codigo})'
     *   order-by    string   Campo para ordenar (padrao: igual a display)
     *   query       Builder|null    Eloquent/Query Builder (padrao novo)
     *   filters     array           Atalho: [['field','op','val'], ...]
     *
     * Props sort-list:
     *   name        string   Nome do campo (obrigatorio, envia como name[])
     *   label       string   Label do campo
     *   selected    array/string   Chaves pre-selecionadas/ordenadas
     *   orientation string   vertical | horizontal
     *   limit       int      Maximo de itens (-1 = sem limite)
     *   hint        string   Texto de ajuda
     *   error       string   Mensagem de erro
     *   required    bool
     *   disabled    bool
     */

    $name        = $name        ?? '';
    $label       = $label       ?? '';
    $database    = $database    ?? (defined('MAIN_DATABASE') ? MAIN_DATABASE : 'business');
    $model       = $model       ?? '';
    $keyField    = $key         ?? 'id';
    $display     = $display     ?? 'nome';
    $orderBy     = $orderBy     ?? '';
    // Direção do `order-by`. O painel do builder já escrevia `order="desc"` e
    // nada acontecia: as options saíam sempre ASC. Valor fora do par cai em
    // asc no `itemsFromQuery` / no serviço de busca, que normalizam.
    $orderDir    = $order       ?? '';
    $filters     = $filters     ?? [];
    $query       = $query       ?? null;   // Eloquent/Query Builder (novo padrão)
    $selected    = $selected    ?? [];
    $orientation = $orientation ?? 'vertical';
    $limit       = (int)($limit ?? -1);
    $hint        = $hint        ?? '';
    // hint-icon: a ajuda vai para um ⓘ ao lado do rótulo (sai de baixo do campo).
    [$__hintTip, $hint] = \Mad\Support\FieldHint::split($hintIcon ?? false, $hint, $label ?? '');
    $error       = $error       ?? '';
    $required    = !empty($required);
    $disabled    = !empty($disabled);
    $hasError    = !empty($error);
    $reqStar     = $required ? ' <span class="mad-required">*</span>' : '';
    $horizontal  = ($orientation === 'horizontal');

    // Sem `selected` na tag, vale a ordem do registro aberto (MadForm fill),
    // como no <mad-sort-list-field>: a edição abria na ordem da consulta, e o
    // Salvar gravava essa ordem por cima.
    if (empty($selected) && $name) {
        $_ctx = \Mad\Component\MadRenderContext::current();
        if (array_key_exists($name, $_ctx)) {
            $selected = $_ctx[$name];
        }
    }
    // Lista de strings: por vírgula, JSON ('["c","a"]') ou array.
    $selected = \Mad\Form\MadForm::selectionKeys($selected, ',');

    // :filters (array DSL) → Query Builder interno (100% builder-native) → caminho :query.
    if (!\Mad\Database\QuerySource::isQuery($query) && !empty($filters) && $model) {
        $__m   = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
        $query = $__m::query();
        \Mad\Database\QuerySource::applyArrayFilters($query, $filters);
    }

    // Falha ao carregar: o campo continua vazio para o usuário final, o motivo
    // vai para o log e, com APP_DEBUG, aparece no próprio campo (fórum #41).
    $__optError   = null;
    $__optMissing = [];
    $__optCtx     = [
        'field'    => $name,
        'model'    => \Mad\Form\OptionsLoadError::sourceOf($query, (string) $model),
        'database' => $database,
        'display'  => $display,
        'order_by' => $orderBy,
    ];
    // Carrega items do banco — :query (Builder) tem prioridade sobre model
    // Lista posta pelo código (`$this->form->setItems()`, num On Change ou no
    // mount/onEdit) vence a do Model: é a que o reload_sort_list mostrou. Sem isto qualquer
    // redesenho da tela voltava a lista inteira, sem erro (fw#228; o
    // <mad-dbcombo-field> já fazia assim, fw#139).
    $__codeItems = \Mad\Support\MadItems::fromForm((string) $name);
    $items = [];
    if ($__codeItems !== null) {
        $items = \Mad\Support\MadItems::normalize($__codeItems);
    } elseif (\Mad\Database\QuerySource::isQuery($query)) {
        try {
            $items = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                $query, $keyField, $display, $orderBy ?: null, $orderDir ?: 'asc', $__optMissing
            );
        } catch (\Throwable $e) {
            $items = [];
            $__optError = \Mad\Form\OptionsLoadError::handle($e, 'mad-dbsort-list-field', $__optCtx);
        }
    } elseif ($model) {
        try {
            $items = \Mad\Form\ModelOptionsLoader::items(
                $model, $keyField, $display,
                $orderBy ?: null, $orderDir ?: 'asc', $__optMissing
            );
        } catch (\Exception $e) {
            $items = [];
            $__optError = \Mad\Form\OptionsLoadError::handle($e, 'mad-dbsort-list-field', $__optCtx);
        }
    }
    $__optError ??= \Mad\Form\OptionsLoadError::handleMissing($__optMissing, 'mad-dbsort-list-field', $__optCtx);

    // Reorder items: selected first (in order), then remaining
    $orderedItems = [];
    foreach ($selected as $selKey) {
        if (array_key_exists($selKey, $items)) {
            $orderedItems[$selKey] = $items[$selKey];
        }
    }
    foreach ($items as $k => $v) {
        if (!array_key_exists((string)$k, $orderedItems)) {
            $orderedItems[(string)$k] = $v;
        }
    }
    // O que uma ação que só muda a seleção leva ao navegador (ver MadForm::choiceMarks).
    \Mad\Component\MadRenderContext::choiceContent($name, $orderedItems, array_keys($orderedItems));

    \Mad\Form\MadFormRegistry::register($name, 'sort-list', [
        'label'    => strip_tags($label),
        'required' => $required,
    ]);
    $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false);
@endphp
<div class="mad-field"@if($_dimStyle) style="{{ $_dimStyle }}"@endif>
    @if($label)
        <span class="mad-label">{!! $label !!}{!! $reqStar !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</span>
    @else
        {!! \Mad\Support\FieldHint::iconLine($__hintTip, $reqStar) !!}
    @endif
    <div
        class="mad-sort-list{{ $horizontal ? ' mad-sort-list-h' : '' }}"
        x-data="madSortList({ limit: {{ $limit }} })"
        x-ref="list"
        data-mad-sort-list="{{ $name }}"
        data-mad-sort-list-field-name="{{ $name }}"
        {{-- A ordem vai no Salvar: o MadWire só envia [data-mad-model] (fw#236). --}}
        @if($name) data-mad-model="{{ $name }}" @endif
        @if($disabled) style="pointer-events:none;opacity:.6;" @endif
    >
        @foreach($orderedItems as $key => $itemLabel)
            <div class="mad-sort-item" data-key="{{ $key }}">
                <span class="mad-sort-handle"><i data-lucide="grip-vertical"></i></span>
                <span class="mad-sort-label">{{ $itemLabel }}</span>
                <input type="hidden" name="{{ $name }}[]" value="{{ $key }}">
            </div>
        @endforeach
    </div>
    @include('components.partials.options-error', ['optionsError' => $__optError])
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
