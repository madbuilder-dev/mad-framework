@php
    /**
     * mad-dbunique-search-field — Select unico com busca AJAX no banco.
     *
     * Busca unica de banco. MAD Select com load() remoto:
     * usuario digita → debounced fetch ao MadDbSearchService → retorna options.
     * A config da query (model, database, display, query) e criptografada
     * server-side e embutida no DOM como token opaco — o cliente nunca ve.
     *
     * Props:
     *   name        string   Nome do campo (obrigatorio)
     *   label       string   Label do campo
     *   model       string   Classe do model Eloquent (obrigatorio)
     *   database    string   Conexao (padrao: main_database)
     *   key         string   Campo da PK (padrao: 'id')
     *   display     string   Campo a exibir; suporta template '{nome} - {documento}'
     *   search-columns string|array  Colunas pesquisadas no LIKE (csv ou array).
     *                                Default: as colunas do display. Use quando a
     *                                busca precisa cobrir colunas que NAO aparecem
     *                                no label (ex: cnpj, telefone, email).
     *   order-by    string   Campo para ordenar
     *   query       Builder|null    Query builder Eloquent (opcional)
     *   filters     array           Atalho: [['field','op','val'], ...]
     *   depends-on  string   Campo pai para cascata automatica
     *   depends-column string  Coluna do model a filtrar pelo valor do pai
     *   min-length  int      Chars minimos para disparar busca (padrao: 3)
     *   selected    string   ID pre-selecionado
     *   placeholder string   Texto do placeholder
     *   hint        string   Texto de ajuda
     *   error       string   Mensagem de erro
     *   required    bool
     *   empty-as    string   Em branco grava: 'null' (padrão), 'zero' ou 'empty' ('' — comportamento antigo)
     *   disabled    bool
     *   attrs       string   Attrs extras
     *   id          string   ID do elemento
     *   create      string   'Classe::metodo' (ou 'Classe') — botão "+" ao lado da busca que abre
     *                        o cadastro; o returnToCombo() do form alvo devolve a option nova
     *   create-label string  Dica/nome acessível do botão (padrao: 'Cadastrar novo')
     *   create-icon string   Icone Lucide (padrao: 'plus')
     *   create-params array  Parametros fixos da abertura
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
     *     Vale na lista da busca, na opção do valor já gravado e no valor escolhido (bolinha).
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
    // Colunas do LIKE server-side. Vazio = colunas do display (comportamento
    // historico). Aceita csv ('cnpj,telefone') ou array; sanitizado aqui porque
    // o service interpola o nome da coluna em whereRaw (lower()) no MySQL.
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
    $selected      = $selected      ?? '';
    $placeholder   = $placeholder   ?? mad_t('mad.ui.type_to_search');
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
    $autoFill                     = $autoFill                     ?? [];   // <fill> filhos → auto-fill ao selecionar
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

    // Auto-resolve selected do MadRenderContext
    if ($selected === '' && $name) {
        $_ctx = \Mad\Component\MadRenderContext::current();
        if (array_key_exists($name, $_ctx)) {
            $selected = (string)$_ctx[$name];
        }
    }
    $selected = (string)$selected;
    // "Valor padrão" do Studio: só quando nem `selected` nem o registro trouxeram valor.
    $selected = \Mad\Support\MadFieldValue::withDefault((string) $name, $selected, $default ?? null);

    // Em branco grava NULL (a chave de outra tabela nunca é ''): coluna
    // inteira recusava o '' e o salvar quebrava. empty-as="empty" = antigo.
    $emptyAs = strtolower(trim((string) ($emptyAs ?? 'null'))) ?: 'null';
    \Mad\Form\MadFormRegistry::register($name, 'select', [
        'label'    => strip_tags($label),
        'required' => $required,
        'emptyAs'  => $emptyAs,
        // De onde saem as opções: o valor NOVO é conferido nelas no Salvar
        // (fw#531). Com "Cadastrar novo"/cadastro rápido o registro criado na
        // hora pode não passar no filtro da tag: confere só o Model. Só vai
        // para o estado da tela.
        'optionsSource' => ($model || \Mad\Database\QuerySource::isQuery($query ?? null)) ? [
            'one'           => true,
            'model'         => (string) $model,
            'key'           => (string) $keyField,
            'query'         => $query ?? null,
            'filters'       => (empty($noResultsCreateAction) && empty($noResultsQuickRegisterAction)) ? $filters : [],
            'dependsOn'     => (string) $dependsOn,
            'dependsColumn' => (string) $dependsColumn,
        ] : '',
    ]);
    // De onde sai o texto do valor: no editor do <mad-detail-form> o valor chega
    // da linha ao editar, depois do desenho (ver \Mad\Form\DetailRowLabels).
    \Mad\Form\MadFormRegistry::labelSource((string) $name, (string) $model, (string) $keyField, (string) $display);

    // Fonte do filtro → SEMPRE compila pra query_sql/query_bindings (parametrizado),
    // sem serialize de objeto no token. Aceita :query (builder Eloquent) e
    // :filters (DSL), ambos baked no SQL parametrizado no render. O
    // service re-aplica como derived table (fromRaw). toBase() baked o soft-delete.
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
            $__optError = \Mad\Form\OptionsLoadError::handle($e, 'mad-dbunique-search-field', $__optCtx);
        }
    }

    // Token AJAX criptografado — toda a config da query segura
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

    // Token depends-on (para cascata — armazena parentValue no JS)
    $dependsToken = '';
    if ($dependsOn) {
        // Marcador de cascata: o JS só confere que existe (a busca usa o
        // search-token + depValue). Finalidade própria = nenhum serviço aceita.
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

    // Auto-fill (<fill>): reaproveita o query_sql/bindings já compilados acima
    // (mesmo filtro do select). Cliente só manda {token,value}; o
    // MadAutoFillService valida o value no conjunto e resolve os campos.
    $autoFillToken = '';
    if (!empty($autoFill) && ($model || $querySql !== '')) {
        $autoFillToken = \Mad\Http\MadStateCrypt::encryptFor('auto-fill', [
            'database'       => $database,
            'model'          => $model,
            'key'            => $keyField,
            'query_sql'      => $querySql,
            'query_bindings' => $queryBindings,
            'fills'          => $autoFill,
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

    // `:readonly` da tag e `$this->form->readonly()` travam a busca, como no
    // combo (fw#315); o select saía sem trava nenhuma (fw#539).
    $_isReadonly = !empty($readonly ?? false)
        || ($name && \Mad\Component\MadRenderContext::isReadonly($name));

    // "+" ao lado da busca (`create`): cadastra e volta selecionado.
    $_createBtn = \Mad\Form\MadNoResultsHelper::createButton([
        'createAction' => is_string($create ?? null) ? $create : '',
        'createLabel'  => is_string($createLabel ?? null) ? $createLabel : '',
        'createIcon'   => is_string($createIcon ?? null) ? $createIcon : '',
        'params'       => is_array($createParams ?? null) ? $createParams : [],
        'name'         => $name,
        'model'        => $model,
        'database'     => $database,
        'key'          => $keyField,
        'display'      => $display,
    ], $disabled || $_isReadonly);

    // Pre-carregar label do valor selecionado (para onEdit)
    $preloadOptions = [];
    if ($selected !== '' && $model) {
        try {
            $__pm = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
            $preloadOptions = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                $__pm::query()->where($keyField, '=', $selected), $keyField, $display, null, 'asc', $__optMissing, $__optEach
            );
        } catch (\Throwable $e) {
            $preloadOptions = [];
            $__optError ??= \Mad\Form\OptionsLoadError::handle($e, 'mad-dbunique-search-field', $__optCtx);
        }
    }
    $__optError ??= \Mad\Form\OptionsLoadError::handleMissing($__optMissing, 'mad-dbunique-search-field', $__optCtx);

    // Valor gravado que a busca não acha para quem está logado (cadastro de
    // outra unidade ou empresa, usuário que a pessoa não enxerga, registro
    // excluído): a opção dele fica no campo, com um rótulo neutro. Sem ela o
    // campo abria vazio e o Salvar apagava o valor sem ninguém ter mexido
    // nele — ver \Mad\Form\OutsideOption.
    $__outside = \Mad\Form\OutsideOption::applies($selected, $preloadOptions);
@endphp
@php $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false) . \Mad\Support\CssUnits::inputStyle($inputBg ?? '', $inputColor ?? '', $inputWeight ?? '', $inputItalic ?? false, $inputBorderColor ?? '', $inputBorderWidth ?? '', $inputBorderSides ?? ''); @endphp
{{-- Formulário em leitura (fw#498): rótulo e valor no lugar do controle.
     A busca continuava com seta e lista, parecendo editável (fw#539). --}}
@php $__rm = \Mad\Form\ReadMode::mode($__env); @endphp
@if($__rm !== '')
{!! \Mad\Form\ReadMode::field($__rm, ['name' => $name, 'label' => $label, 'raw' => $selected, 'text' => \Mad\Form\ReadMode::optionText(is_array($preloadOptions) ? $preloadOptions : [], $selected), 'hidden' => false, 'style' => $_dimStyle]) !!}
@else
<div class="mad-field{{ $_isReadonly ? ' mad-readonly' : '' }}" @if($_dimStyle) style="{{ $_dimStyle }}" @endif>
    @if($label)
        <label class="mad-label" for="{{ $id }}">{!! $label !!}{!! $reqStar !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</label>
    @else
        {!! \Mad\Support\FieldHint::iconLine($__hintTip, $reqStar) !!}
    @endif
    @if($_createBtn !== '')<div class="mad-combo-create-row" style="display:flex;gap:6px;align-items:flex-start;min-width:0"><div style="flex:1;min-width:0">@endif
    <select
        id="{{ $id }}"
        name="{{ $name }}"
        class="{{ $hasError ? 'mad-input-error' : '' }}{{ $_isReadonly ? ' mad-readonly-select' : '' }}"
        data-mad-dbsearch
        data-mad-search-token="{{ $searchToken }}"
        data-min-length="{{ $minLength }}"
        data-placeholder="{{ $placeholder }}"
        @if($required) required @endif
        @if($disabled) disabled @endif
        @if($dependsOn)
            data-mad-depends="{{ $dependsOn }}"
            data-mad-dep-token="{{ $dependsToken }}"
        @endif
        @if($autoFillToken)
            data-mad-autofill-token="{{ $autoFillToken }}"
            data-mad-autofill-fields="{{ implode(',', array_column($autoFill, 'field')) }}"
            {{-- Registro salvo: destinos que não são colunas dele, preenchidos ao abrir (fórum #528). --}}
            @php($__afOpen = \Mad\Form\AutoFillOnOpen::fields($autoFill, \Mad\Component\MadRenderContext::getForm()?->getSourceRecord(), (string) $name, (string) $selected))
            @if($__afOpen) data-mad-autofill-init="{{ implode(',', $__afOpen) }}" @endif
        @endif
        {!! $noResultsAttrs !!}
        {!! $attrs !!}
    >
        <option value="">{{ $placeholder }}</option>
        @foreach($preloadOptions as $optKey => $optLabel)
            <option value="{{ $optKey }}"{!! $__hlMarks ? \Mad\Form\OptionHighlights::attrs($__hlMarks[(string) $optKey] ?? null) : '' !!}{!! $__imgs ? \Mad\Form\OptionImages::attr($__imgs[(string) $optKey] ?? null) : '' !!} selected>{{ $optLabel }}</option>
        @endforeach
        @if($__outside)
            <option value="{{ $selected }}" selected {!! \Mad\Form\OutsideOption::ATTRS !!}>{{ \Mad\Form\OutsideOption::label() }}</option>
        @endif
    </select>
    @if($_createBtn !== '')</div>{!! $_createBtn !!}</div>@endif
    @include('components.partials.options-error', ['optionsError' => $__optError])
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
@endif
