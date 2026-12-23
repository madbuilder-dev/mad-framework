@php
    /**
     * mad-dbmulti-search-field — Select multiplo com busca AJAX no banco.
     *
     * Busca multipla de banco. MAD Select multi com load() remoto:
     * usuario digita → debounced fetch ao MadDbSearchService → retorna options.
     * Suporta mode comma (CSV) e mode table (pivot 1:N) com auto-save via form->save().
     *
     * Props DB:
     *   model       string   Classe do model Eloquent (obrigatorio)
     *   database    string   Conexao (padrao: main_database)
     *   key         string   Campo da PK (padrao: 'id')
     *   display     string   Campo a exibir; suporta template '{nome} - {documento}'
     *   search-columns string|array  Colunas pesquisadas no LIKE (csv ou array).
     *                                Default: as colunas do display.
     *   order-by    string   Campo para ordenar
     *   filters     array           Atalho: [['field','op','val'], ...]
     *   depends-on  string   Campo pai para cascata automatica
     *   depends-column string  Coluna do model a filtrar pelo valor do pai
     *   min-length  int      Chars minimos para disparar busca (padrao: 3)
     *
     * Props multi-search:
     *   name        string   Nome do campo (obrigatorio, envia como name[])
     *   label       string   Label do campo
     *   selected    array/string   IDs pre-selecionados
     *   placeholder string   Texto do placeholder
     *   max-size    int      Maximo de itens (0 = ilimitado)
     *   mode        string   comma | table
     *   pivot-model string   Model Eloquent da pivot (mode=table)
     *   foreign-key string   Coluna FK do registro pai (mode=table; padrão: singular da tabela do pai + _id)
     *   item-key    string   Coluna FK do item selecionado (mode=table)
     *   hint        string   Texto de ajuda
     *   error       string   Mensagem de erro
     *   required    bool
     *   disabled    bool
     *   attrs       string   Attrs extras
     *   id          string   ID do elemento
     *
     *   option-highlights array  Destaque das opções por condição. Em geral vem da tag filha:
     *       <mad-option-highlights>
     *           <mad-option-highlight when-field="status" when-value="inativo" tone="danger" badge="Inativo" />
     *           <mad-option-highlight when-field="saldo" when-op="lt" when-value="0" color="#fde68a" />
     *           <mad-option-highlight display-condition="estaInadimplente" tone="danger"
     *                                 badge="{dias_atraso} dias" paint="badge" />
     *       </mad-option-highlights>
     *     Condição: when-field + when-value / when-op (eq, neq, gt, gte, lt, lte) / when-in / when-nin,
     *     ou display-condition="metodo" (public static da tela) / "Classe::metodo". when-field é coluna
     *     do model do campo. tone: danger|warning|success|info; color: cor livre (vence o tom);
     *     badge: selo à direita da opção (texto ou máscara {coluna}); paint: row (padrão) ou badge
     *     (só o selo leva a cor). Vale a primeira regra que casar. À mão:
     *     :option-highlights="[['when' => ['field' => 'status', 'op' => 'eq', 'value' => 'inativo'], 'tone' => 'danger']]"
     *     Ver \Mad\Form\MadOptionHighlightCompiler.
     *     Vale na lista da busca, nas opções dos itens já gravados e em cada item escolhido (bolinha).
     *   image-column string  Coluna do model com a imagem da opção (o logo do banco): arquivo
     *       gravado por um campo de Upload/Imagem, arquivo do app em public/ ou endereço http(s).
     *       Imagem pequena antes do texto, na lista da busca e no valor escolhido; registro sem
     *       imagem fica só com o texto. Ver \Mad\Form\OptionImages.
     */

    $name          = $name          ?? '';
    $width         = $width         ?? '';
    $maxWidth      = $maxWidth      ?? '';
    $label         = $label         ?? '';
    // `database` omitido (forma do Studio quando o banco é o padrão do
    // projeto): a busca roda na conexão do PRÓPRIO Model, abaixo. O
    // fallback daqui só vale quando não há Model que diga a conexão.
    $__dbGiven     = isset($database) && (string) $database !== '';
    $database      = $__dbGiven ? $database : (defined('MAIN_DATABASE') ? MAIN_DATABASE : 'business');
    $model         = $model         ?? '';
    $keyField      = $key           ?? 'id';
    $display       = $display       ?? 'nome';
    // Ver dbunique-search-field: colunas do LIKE server-side; vazio = display.
    $searchColumns = $searchColumns ?? '';
    $searchColumns = array_values(array_filter(array_map(
        static fn ($c) => preg_replace('/[^A-Za-z0-9_.]/', '', trim((string) $c)),
        is_array($searchColumns) ? $searchColumns : explode(',', (string) $searchColumns)
    ), static fn ($c) => $c !== ''));
    $orderBy       = $orderBy       ?? '';
    // Direção do `order-by`. O painel do builder já escrevia `order="desc"` e
    // nada acontecia: as options saíam sempre ASC. Valor fora do par cai em
    // asc no `itemsFromQuery` / no serviço de busca, que normalizam.
    $orderDir      = $order         ?? '';
    $filters       = $filters       ?? [];
    $dependsOn     = $dependsOn     ?? '';
    $dependsColumn = $dependsColumn ?? '';
    if ($dependsOn && !$dependsColumn) $dependsColumn = $dependsOn;
    $minLength     = (int)($minLength ?? 3);
    $selected      = $selected      ?? [];
    $placeholder   = $placeholder   ?? mad_t('mad.ui.type_to_search');
    $maxSize       = (int)($maxSize   ?? 0);
    $mode          = $mode          ?? 'comma';
    $pivotModel    = $pivotModel    ?? '';
    $foreignKey    = $foreignKey    ?? '';
    $itemKey       = $itemKey       ?? '';
    $hint          = $hint          ?? '';
    // hint-icon: a ajuda vai para um ⓘ ao lado do rótulo (sai de baixo do campo).
    [$__hintTip, $hint] = \Mad\Support\FieldHint::split($hintIcon ?? false, $hint, $label ?? '');
    $error         = $error         ?? '';
    $required      = !empty($required);
    $disabled      = !empty($disabled);
    $attrs         = $attrs         ?? '';
    $noResultsCreateAction        = $noResultsCreateAction        ?? '';
    $noResultsCreateLabel         = $noResultsCreateLabel         ?? mad_t('mad.ui.create_new');
    $noResultsCreateIcon          = $noResultsCreateIcon          ?? 'plus';
    $noResultsCreateClass         = $noResultsCreateClass         ?? 'mad-btn mad-btn-primary mad-btn-sm';
    $noResultsQuickRegisterAction = $noResultsQuickRegisterAction ?? '';
    $noResultsQuickRegisterLabel  = $noResultsQuickRegisterLabel  ?? mad_t('mad.ui.add');
    $noResultsQuickRegisterIcon   = $noResultsQuickRegisterIcon   ?? 'check';
    $noResultsQuickRegisterClass  = $noResultsQuickRegisterClass  ?? 'mad-btn mad-btn-success mad-btn-sm';
    $noResultsQuickFields         = $noResultsQuickFields         ?? [];
    $noResultsMessage             = $noResultsMessage             ?? '';
    // <mad-option-highlights> → regras saneadas (display-condition resolvido na
    // tela). Sem regras: [] e nada abaixo muda. Ver \Mad\Form\OptionHighlights.
    $__hlRules = \Mad\Form\OptionHighlights::forField($optionHighlights ?? []);
    $__hlMarks = [];
    $__hlEach  = \Mad\Form\OptionHighlights::collector($__hlRules, $__hlMarks);
    // `image-column`: imagem de cada opção (fórum #275). A busca no servidor lê a
    // coluna pelo token; aqui vale para o valor já gravado.
    $__imgCol  = \Mad\Form\OptionImages::column($imageColumn ?? '');
    $__imgs    = [];
    $__optEach = \Mad\Form\OptionImages::each($__hlEach, \Mad\Form\OptionImages::collector($__imgCol, $__imgs));
    if ($name && strpos($attrs, 'mad:model') === false && strpos($attrs, 'data-mad-model') === false) {
        $attrs = 'mad:model="' . $name . '" ' . $attrs;
    }
        $id = 'mad_' . $name . '_' . mt_rand(1000, 9999);
    $hasError      = !empty($error);
    $reqStar       = $required ? ' <span class="mad-required">*</span>' : '';

    // Auto-resolve selected do MadRenderContext (MadForm fill)
    if (empty($selected) && $name && !\Mad\Component\MadRenderContext::valueOfOtherRecord($name, ($mode ?? '') === 'table')) {
        $_ctx = \Mad\Component\MadRenderContext::current();
        if (array_key_exists($name, $_ctx)) {
            $selected = $_ctx[$name];
        }
    }

    // Auto-load selected from pivot table (mode=table). O `name` vai junto: o
    // formulário guarda o que este campo entregou marcado, e o Salvar só
    // desmarca o que consta lá (ver MadForm::pivotLoaded / pivotShown).
    $__pivotNotice = null;
    if ($mode === 'table' && empty($selected) && $pivotModel && $itemKey && !\Mad\Component\MadRenderContext::marksClearedByAction($name)) {
        $selected = \Mad\Component\MadRenderContext::loadPivotSelected($pivotModel, $foreignKey, $itemKey, $database, $name);
        $__pivotNotice = \Mad\Component\MadRenderContext::pivotLoadNotice($name);
    }

    // Normaliza para lista de strings. O MadWire devolve a seleção como JSON
    // ('["5","4"]'): com explode() o redesenho da tela perdia todas as marcas.
    $selected = \Mad\Form\MadForm::selectionKeys($selected, ',');
    // "Valor padrão" (`default`, lista separada por vírgula): só no
    // cadastro novo e com a seleção vazia — ANTES de anotar o que vai marcado
    // para o navegador, que é a base do Salvar.
    $selected = \Mad\Support\MadFieldValue::withDefaultSelection((string) $name, $selected, $default ?? null);

    \Mad\Form\MadFormRegistry::register($name, 'db-multi-search', [
        'label'      => strip_tags($label),
        'required'   => $required,
        'mode'       => $mode,
        'pivotModel' => $pivotModel,
        'foreignKey' => $foreignKey,
        'itemKey'    => $itemKey,
        'database'   => $database,
        // De onde saem as opções: a marca nova é conferida, no Salvar, na consulta
        // deste Model — ou, com `:query` própria, na consulta do código da tela,
        // como ela era ao desenhar o campo (só vai para o estado da tela). Com
        // "Cadastrar novo"/"Adicionar", o item novo pode ficar fora da consulta própria.
        'optionsSource' => $mode === 'manual' ? '' : (\Mad\Database\QuerySource::isQuery($query ?? null)
            ? ((empty($noResultsCreateAction) && empty($noResultsQuickRegisterAction)) ? ['query' => $query, 'key' => $keyField] : '')
            : ($model ? ['model' => $model, 'key' => $keyField] : '')),
    ]);
    // De onde sai o texto dos valores: no editor do <mad-detail-form> eles chegam
    // da linha ao editar, depois do desenho (ver \Mad\Form\DetailRowLabels).
    if ($mode !== 'manual') {
        \Mad\Form\MadFormRegistry::labelSource((string) $name, (string) $model, (string) $keyField, (string) $display);
    }

    // Fonte do filtro → SEMPRE compila pra query_sql/query_bindings (parametrizado).
    // Aceita :query (builder) e :filters (DSL), compilados via QuerySource no render.
    $query = $query ?? null;
    $querySql = '';
    $queryBindings = [];
    // Falha ao montar a busca (model que não resolve, filtro inválido) ou ao
    // pré-carregar o rótulo do valor salvo: o campo segue como antes para o
    // usuário final, o motivo vai para o log e, com APP_DEBUG, aparece no
    // próprio campo (fórum #41) — ver \Mad\Form\OptionsLoadError.
    $__optError   = null;
    $__optMissing = [];
    $__optCtx     = [
        'field'    => $name,
        'model'    => \Mad\Form\OptionsLoadError::sourceOf($query, (string) $model),
        'database' => $database,
        'display'  => $display,
        'order_by' => $orderBy ?? '',
    ];
    if (\Mad\Database\QuerySource::isQuery($query)) {
        [$querySql, $queryBindings] = \Mad\Database\QuerySource::compileSql($query);
        $database = \Mad\Database\QuerySource::connectionName($query) ?: $database;
    } elseif ($model) {
        try {
            $__m  = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
            $__qb = $__m::query();
            if (!empty($filters)) {
                \Mad\Database\QuerySource::applyArrayFilters($__qb, $filters);
            }
            [$querySql, $queryBindings] = \Mad\Database\QuerySource::compileSql($__qb);
            // Sem `database` na tag, a SQL do Model roda na conexão dele — a
            // mesma dos itens já escolhidos. Antes ia para a conexão padrão
            // ('business'): com o Model em outro banco a busca não achava
            // a tabela e a lista abria vazia (fórum #212).
            if (!$__dbGiven) {
                $database = \Mad\Database\QuerySource::connectionName($__qb) ?: $database;
            }
        } catch (\Throwable $e) {
            $querySql = '';
            $queryBindings = [];
            $__optError = \Mad\Form\OptionsLoadError::handle($e, 'mad-dbmulti-search-field', $__optCtx);
        }
    }

    // Token AJAX criptografado
    $searchToken = '';
    if ($model || $querySql !== '') {
        $searchToken = \Mad\Http\MadStateCrypt::encryptFor('db-search', [
            'database'       => $database,
            'model'          => $model,
            'key'            => $keyField,
            'display'        => $display,
            'search_columns' => $searchColumns,
            'order'          => $orderBy,
            'order_dir'      => $orderDir,
            'column'         => $dependsColumn,
            'query_sql'      => $querySql,
            'query_bindings' => $queryBindings,
            'limit'          => 500,
            // Regras do destaque das opções: a busca marca cada resultado no
            // servidor; o navegador só recebe a marca (só existe com regras).
        ] + ($__hlRules ? ['highlights' => $__hlRules] : []) + ($__imgCol !== '' ? ['image_column' => $__imgCol] : []));
    }

    // Token depends-on
    $dependsToken = '';
    if ($dependsOn) {
        // Marcador de cascata (o JS só confere que existe) — nenhum serviço aceita.
        $dependsToken = \Mad\Http\MadStateCrypt::encryptFor('search-depends', [
            'database'       => $database,
            'model'          => $model,
            'key'            => $keyField,
            'display'        => $display,
            'order'          => $orderBy,
            'order_dir'      => $orderDir,
            'column'         => $dependsColumn,
            'query_sql'      => $querySql,
            'query_bindings' => $queryBindings,
        ]);
    }

    // No-results block
    $noResultsAttrs = \Mad\Form\MadNoResultsHelper::buildAttrs([
        'name'         => $name,
        'model'        => $model,
        'database'     => $database,
        'key'          => $keyField,
        'display'      => $display,
        'createAction' => $noResultsCreateAction,
        'createLabel'  => $noResultsCreateLabel,
        'createIcon'   => $noResultsCreateIcon,
        'createClass'  => $noResultsCreateClass,
        'quickAction'  => $noResultsQuickRegisterAction,
        'quickLabel'   => $noResultsQuickRegisterLabel,
        'quickIcon'    => $noResultsQuickRegisterIcon,
        'quickClass'   => $noResultsQuickRegisterClass,
        'quickFields'  => $noResultsQuickFields,
        'message'      => $noResultsMessage,
    ]);

    // Pre-carregar labels dos valores selecionados (para onEdit)
    $preloadOptions = [];
    if (!empty($selected) && $model) {
        try {
            $__pm = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
            $preloadOptions = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                $__pm::query()->whereIn($keyField, (array) $selected), $keyField, $display, null, 'asc', $__optMissing, $__optEach
            );
        } catch (\Exception $e) {
            $preloadOptions = [];
            $__optError ??= \Mad\Form\OptionsLoadError::handle($e, 'mad-dbmulti-search-field', $__optCtx);
        }
    }
    $__optError ??= \Mad\Form\OptionsLoadError::handleMissing($__optMissing, 'mad-dbmulti-search-field', $__optCtx);
    $__optError ??= $__pivotNotice;
    // (as opções desenhadas aqui são as dos itens selecionados cujo rótulo carregou)
    // mode=table: o que vai MARCADO para o navegador é a base do Salvar.
    if ($mode === 'table' && $pivotModel && $itemKey) {
        \Mad\Component\MadRenderContext::pivotRendered($name, $selected, array_keys($preloadOptions), $pivotModel, $foreignKey, $itemKey);
    }
    // Gravação na própria coluna (por vírgula): o que vai MARCADO para o
    // navegador é a base do Salvar — o item da coluna que a lista não mostra
    // não sai dela (ver MadForm::selectionShown).
    if ($mode !== 'table' && $mode !== 'manual') {
        \Mad\Component\MadRenderContext::selectionRendered($name, $selected, array_keys($preloadOptions));
    }
    // O que uma ação que só muda a seleção leva ao navegador (ver MadForm::choiceMarks).
    \Mad\Component\MadRenderContext::choiceContent($name, $preloadOptions, $selected, $mode === 'table');
@endphp
@php $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false) . \Mad\Support\CssUnits::inputStyle($inputBg ?? '', $inputColor ?? '', $inputWeight ?? '', $inputItalic ?? false, $inputBorderColor ?? '', $inputBorderWidth ?? '', $inputBorderSides ?? ''); @endphp
<div class="mad-field" @if($_dimStyle) style="{{ $_dimStyle }}" @endif>
    @if($label)
        <label class="mad-label" for="{{ $id }}">{!! $label !!}{!! $reqStar !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</label>
    @else
        {!! \Mad\Support\FieldHint::iconLine($__hintTip, $reqStar) !!}
    @endif
    <select
        id="{{ $id }}"
        name="{{ $name }}[]"
        multiple
        class="{{ $hasError ? 'mad-input-error' : '' }}"
        data-mad-dbmultisearch
        data-mad-search-token="{{ $searchToken }}"
        data-min-length="{{ $minLength }}"
        data-max-size="{{ $maxSize }}"
        data-placeholder="{{ $placeholder }}"
        @if($required) required @endif
        @if($disabled) disabled @endif
        @if($dependsOn)
            data-mad-depends="{{ $dependsOn }}"
            data-mad-dep-token="{{ $dependsToken }}"
        @endif
        {!! $noResultsAttrs !!}
        {!! $attrs !!}
    >
        @foreach($preloadOptions as $optKey => $optLabel)
            <option value="{{ $optKey }}"{!! $__hlMarks ? \Mad\Form\OptionHighlights::attrs($__hlMarks[(string) $optKey] ?? null) : '' !!}{!! $__imgs ? \Mad\Form\OptionImages::attr($__imgs[(string) $optKey] ?? null) : '' !!}
                @if(in_array((string)$optKey, $selected)) selected @endif>
                {{ $optLabel }}
            </option>
        @endforeach
    </select>
    @include('components.partials.options-error', ['optionsError' => $__optError])
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
