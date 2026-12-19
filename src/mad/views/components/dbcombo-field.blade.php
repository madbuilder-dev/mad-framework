@php
    /**
     * mad-dbcombo-field — Select com busca ativa + auto-query do banco.
     * Combo de banco. Carrega options automaticamente via Eloquent/QuerySource.
     *
     * COMPONENTE UNIFICADO: <mad-dbselect-field> e um alias deste (mesmo
     * comportamento). Veja components/dbselect-field.blade.php.
     *
     * Props:
     *   name        string   Nome do campo
     *   label       string   Label do campo
     *   database    string   Conexão (padrão: main_database)
     *   model       string   Classe do modelo (ex: 'Cliente', 'Produto')
     *   key         string   Campo da PK (padrão: 'id')
     *   display     string   Campo a exibir; suporta template '{nome} {sobrenome}'
     *   order-by    string   Campo para ordenar (padrão: igual a display)
     *   filters     array           Atalho: [['field','op','val'], ...] — vira WHERE no builder.
     *                                COMPATÍVEL com depends-on: é a forma de filtrar um combo
     *                                dependente (vale no 1º render e na recarga da cascata).
     *   query       Builder|null    Eloquent/Query Builder já filtrado (:query="$that->metodo()").
     *                                Tem prioridade sobre model+filters; dispensa model/database
     *                                (vêm do builder). Preserva soft-delete via global scopes.
     *                                INCOMPATÍVEL com depends-on (cascata serializa a config no
     *                                token; Builder não serializa) → lança erro se combinados.
     *   selected    string   Valor pré-selecionado
     *   placeholder string   Opção vazia (padrão: 'Selecione...')
     *   no-empty    bool     Sem a opção vazia: o campo já abre no primeiro registro
     *   no-search   bool     Lista sem a caixa de busca
     *   hint        string   Texto de ajuda
     *   error       string   Mensagem de erro (PHP-driven)
     *   required    bool
     *   empty-as    string   Em branco grava: 'null' (padrão), 'zero' ou 'empty' ('' — comportamento antigo)
     *   disabled    bool
     *   readonly    bool     Trava o combo (o valor continua no POST); aceita :readonly="expr"
     *   attrs       string   Attrs extras: 'x-model="clienteId" @change="onCliente()"'
     *   depends-on  string   Campo pai para cascata automática (ex: 'familia_produto_id')
     *   depends-column string  Coluna do model filho a filtrar (default: igual a depends-on)
     *   id          string   ID do elemento (padrão: igual a name)
     *
     *   no-results-create-action        string  'Classe::metodo' — abre form em drawer/modal
     *   no-results-create-label         string  Texto do botao (padrao: 'Cadastrar novo')
     *   no-results-create-icon          string  Icone Lucide (padrao: 'plus')
     *   no-results-create-class         string  Classe CSS do botao (padrao: 'mad-btn mad-btn-primary mad-btn-sm')
     *   no-results-quick-register-action string 'Classe::metodoEstatico' — cadastra inline
     *   no-results-quick-register-label  string  Texto do botao (padrao: 'Adicionar')
     *   no-results-quick-register-icon   string  Icone Lucide (padrao: 'check')
     *   no-results-quick-register-class  string  Classe CSS do botao (padrao: 'mad-btn mad-btn-success mad-btn-sm')
     *   no-results-message              string  Mensagem quando nao ha resultados
     *
     *   allow-edit      bool    (padrão false) lápis ao lado do "+" para editar o registro
     *                           escolhido, no mesmo cadastro do "+". Precisa de `create`.
     *   create          string  'Classe::metodo' (ou 'Classe') — botão "+" ao lado do combo que
     *                           abre o cadastro; o returnToCombo() do form alvo devolve a option
     *                           nova selecionada (mesmo contrato do no-results-create-action)
     *   create-label    string  Dica/nome acessível do botão (padrao: 'Cadastrar novo')
     *   create-icon     string  Icone Lucide (padrao: 'plus')
     *   create-params   array   Parametros fixos da abertura (:create-params="['origem' => 'x']")
     *
     *   color-column string  Coluna do model com a cor da opção (`success`, `primary`, `#16a34a`):
     *       ponto colorido antes do texto, na lista e no valor escolhido.
     *   image-column string  Coluna do model com a imagem da opção (o logo do banco): arquivo
     *       gravado por um campo de Upload/Imagem, arquivo do app em public/ ou endereço http(s).
     *       Imagem pequena antes do texto, na lista e no valor escolhido; registro sem imagem
     *       fica só com o texto. Ver \Mad\Form\OptionImages.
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
     *     Lista posta por código (`$this->form->setItems()`) não tem registro para avaliar: sai sem destaque.
     *
     *   parent-column     string  Hierarquia (fórum #492): coluna do model com a chave do item pai
     *       (mesma tabela, ex. o plano de contas: `parent-column="conta_pai_id"`). A lista vira
     *       árvore com recuo por nível; cada nível é carregado ao abrir o item, por página
     *       (`tree-page-size`), e a busca mostra o item achado com o caminho dos pais. Sem a prop
     *       o combo é a lista simples de sempre. Com `:query`, o SELECT precisa trazer a coluna.
     *   parent-selectable bool    A conta pai (item com filhos) também pode ser escolhida. Padrão:
     *       não — ela aparece, abre e fecha, e o Salvar recusa o valor dela.
     *   tree-page-size    int     Itens por página em cada nível e na busca (10 a 200; padrão 50).
     *   code-column       string  Hierarquia por código (fórum #502), sem coluna pai: coluna do model
     *       com o código que guarda o nível (`1.01.001`). Junto com `code-mask`.
     *   code-mask         string  Tamanho de cada nível do código: grupos de 9 separados por `.`, `-`
     *       ou `/` (ex.: `9.99.999`). O pai é o código com o último nível preenchido zerado:
     *       `1.01.001` → `1.01.000` → `1.00.000`. Máscara inválida: lista simples.
     *       Com `parent-column` preenchida, ela vence.
     *   selectable-column string  "Pode ser escolhida quando" (fórum #502): coluna do model com a regra
     *       de quem entra no campo, no lugar de "ter filhos ou não" (ex.: `tipo`). Junto com:
     *   selectable-op     string  `in` (é um dos valores; padrão) ou `not-in` (não é nenhum deles).
     *   selectable-values string  Valores separados por vírgula (ex.: `T`), sem diferença de
     *       maiúsculas. O item que não passa aparece, abre e fecha, mas não entra no campo, e o
     *       Salvar recusa. Vale com `parent-column` ou com `code-column`.
     */

    $name          = $name          ?? '';
    $label         = $label         ?? '';
    $database      = $database      ?? (defined('MAIN_DATABASE') ? MAIN_DATABASE : 'business');
    $model         = $model         ?? '';
    $keyField      = $key           ?? 'id';
    $display       = $display       ?? 'nome';
    $orderBy       = $orderBy       ?? '';
    // Direção do `order-by`. O painel do builder já escrevia `order="desc"` e
    // nada acontecia: as options saíam sempre ASC. Valor fora do par cai em
    // asc no `itemsFromQuery` / no serviço de busca, que normalizam.
    $orderDir      = $order         ?? '';
    $filters       = $filters       ?? [];
    $query         = $query         ?? null;   // Eloquent/Query Builder (novo padrão)
    $autoFill      = $autoFill      ?? [];      // <fill> filhos → auto-fill ao selecionar
    // <mad-option-highlights> → regras saneadas (display-condition resolvido na
    // tela) + coletor que marca cada opção na MESMA consulta. Sem regras: [] e
    // null, e nada abaixo muda. Ver \Mad\Form\OptionHighlights.
    // `color-column`: coluna do model com a cor de cada opção (tom, nome do
    // selo ou #hex) → ponto na lista e no valor; vem depois dos destaques.
    $__hlRules     = \Mad\Form\OptionHighlights::withColorColumn(\Mad\Form\OptionHighlights::forField($optionHighlights ?? []), $colorColumn ?? '');
    $__hlMarks     = [];
    $__hlEach      = \Mad\Form\OptionHighlights::collector($__hlRules, $__hlMarks);
    // `image-column`: imagem de cada opção, lida na MESMA consulta (fórum #275).
    $__imgCol      = \Mad\Form\OptionImages::column($imageColumn ?? '');
    $__imgs        = [];
    $__optEach     = \Mad\Form\OptionImages::each($__hlEach, \Mad\Form\OptionImages::collector($__imgCol, $__imgs));

    // Largura — width / max-width (aceita calc(), %, px, ...) aplicados ao
    // wrapper .mad-field. Espelha o input-field e o preview do builder.
    $width    = $width    ?? '';
    $maxWidth = $maxWidth ?? '';
    $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false) . \Mad\Support\CssUnits::inputStyle($inputBg ?? '', $inputColor ?? '', $inputWeight ?? '', $inputItalic ?? false, $inputBorderColor ?? '', $inputBorderWidth ?? '', $inputBorderSides ?? '');

    // Campo de CAMINHO DE RELAÇÃO ('divisao->subgrupo->grupo_id'): o combo de
    // filtro da cascata, que não é coluna do registro editado. Na edição o
    // valor vem do registro que o fill() abriu — ver \Mad\Form\RelationPathValue.
    // O caminho que passa por um registro do Model das opções vale a CHAVE
    // dele: `…->grupo->nome` num combo de Grupo é o id do grupo (fórum #217).
    $__relModel = null;
    if (($name && \Mad\Form\RelationPathValue::isPath((string) $name)) || (($dependsOn ?? '') !== '' && \Mad\Form\RelationPathValue::isPath((string) $dependsOn))) {
        try {
            if (\Mad\Database\QuerySource::isQuery($query ?? null) && method_exists($query, 'getModel')) {
                $__relModel = get_class($query->getModel());
            } elseif (($model ?? '') !== '') {
                $__relModel = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
            }
        } catch (\Throwable $e) {
            $__relModel = null;
        }
    }

    $selected      = $selected      ?? null;
    if ($selected === null && $name) {
        // Resolve valor atual do MadForm/MadComponent (igual ao select-field)
        $_ctx = \Mad\Component\MadRenderContext::current();
        if (is_array($_ctx) && array_key_exists($name, $_ctx)) {
            $selected = (string) $_ctx[$name];
        } elseif (isset($$name)) {
            $selected = (string) $$name;
        }
    }
    // Cascata/edicao: name como caminho de relacao ('{estado->pais_id}') nao existe
    // no contexto (nao e coluna) — deriva o valor do record original.
    if (($selected === null || $selected === '') && $name && strpos($name, '->') !== false) {
        $__sv = \Mad\Form\RelationPathValue::fromRecord($name, $__relModel ?? '', (string) $keyField);
        if (is_scalar($__sv)) {
            $selected = (string) $__sv;
        }
    }
    $selected = (string) ($selected ?? '');
    // "Valor padrão" do Studio: só quando nem `selected` nem o registro trouxeram valor.
    $selected = \Mad\Support\MadFieldValue::withDefault((string) $name, $selected, $default ?? null);
    // O combo filho (`depends-on` = este name) filtra pelo valor que ESTE
    // combo escolheu, não pela coluna do fim do caminho.
    if ($name && strpos($name, '->') !== false) {
        \Mad\Form\RelationPathValue::remember($name, $selected);
    }
    $placeholder   = $placeholder   ?? mad_t('mad.ui.select_placeholder');
    // `no-empty`: a lista sai sem a opção em branco e o navegador elege o
    // primeiro registro — o `setDefaultOption(false)` de quem vem do 4.0.
    $noEmpty       = !empty($noEmpty ?? false);
    $noSearch      = !empty($noSearch ?? false);
    $hint          = $hint          ?? '';
    $error         = $error         ?? '';
    $required      = !empty($required);
    $disabled      = !empty($disabled);
    $_isHidden     = $name && \Mad\Component\MadRenderContext::isHidden($name);
    // `readonly` / `:readonly` da tag trava como o readonly do formulário
    // (fw#315: antes só o `$this->form->readonly()` travava; o da tag morria).
    $_isReadonly   = !empty($readonly ?? false)
        || ($name && \Mad\Component\MadRenderContext::isReadonly($name));
    $dependsOn     = $dependsOn     ?? '';     // nome do campo pai
    $dependsColumn = $dependsColumn ?? '';     // coluna do model (default: dependsOn)
    if ($dependsOn && !$dependsColumn) $dependsColumn = $dependsOn;
    $attrs         = $attrs         ?? '';
    if ($name && strpos($attrs, 'mad:model') === false && strpos($attrs, 'data-mad-model') === false) {
        $attrs = 'mad:model="' . $name . '" ' . $attrs;
    }
    $id = 'mad_' . $name . '_' . mt_rand(1000, 9999);
    $hasError    = !empty($error);
    // `hint-icon`: a ajuda vai para um ⓘ ao lado do rótulo (sai de baixo do campo).
    [$__hintTip, $hint] = \Mad\Support\FieldHint::split($hintIcon ?? false, $hint ?? '', $label ?? '');
    $reqStar     = $required ? ' <span class="mad-required">*</span>' : '';

    // Em branco grava NULL (a chave de outra tabela nunca é ''): coluna
    // inteira recusava o '' e o salvar quebrava. empty-as="empty" = antigo.
    $emptyAs = strtolower(trim((string) ($emptyAs ?? 'null'))) ?: 'null';

    // Hierarquia (`parent-column`, fórum #492): a lista vira árvore carregada
    // por nível (\Mad\Form\TreeOptions). Coluna que não é nome de coluna: a
    // lista simples de sempre. Lista posta pelo código (`setItems()`) vence.
    $__treeParent = \Mad\Form\TreeOptions::column($parentColumn ?? '');
    // Por código (fórum #502): só sem coluna pai; coluna ou máscara inválida = lista simples.
    $__treeCode   = '';
    $__treeMask   = null;
    if ($__treeParent === '' && is_string($codeColumn ?? null) && !str_contains($codeColumn, '->')) {
        $__treeMask = \Mad\Form\TreeCodeMask::parse($codeMask ?? '');
        $__treeCode = $__treeMask !== null ? \Mad\Form\TreeOptions::column($codeColumn) : '';
        if ($__treeCode === '') {
            $__treeMask = null;
        }
    }
    $__treeOn     = $__treeParent !== '' || $__treeCode !== '';
    $__treePick   = $__treeOn && !empty($parentSelectable ?? false);
    // "Pode ser escolhida quando" (fórum #502): só na árvore.
    $__treeRule   = $__treeOn ? \Mad\Form\TreeOptions::selectableRule($selectableColumn ?? '', $selectableOp ?? '', $selectableValues ?? '') : null;
    $__treeToken  = '';
    $__treeAttrs  = '';
    \Mad\Form\MadFormRegistry::register($name, 'select', [
        'label'    => strip_tags($label),
        'required' => $required,
        'emptyAs'  => $emptyAs,
        // De onde saem as opções (Model + :filters + depends-on, ou :query): o
        // valor NOVO é conferido nelas no Salvar — o número que chega é dado
        // do navegador (fw#531). Só vai para o estado da tela.
        'optionsSource' => ($model || \Mad\Database\QuerySource::isQuery($query)) ? [
            'one'           => true,
            'model'         => (string) $model,
            'key'           => (string) $keyField,
            'query'         => $query,
            'filters'       => $filters,
            'dependsOn'     => (string) $dependsOn,
            'dependsColumn' => (string) $dependsColumn,
        ] + ($__treeRule !== null
            // A regra decide quem entra (o Salvar confere a coluna dela).
            ? ['treeSelectable' => $__treeRule]
            : (!$__treePick
                ? ($__treeParent !== '' ? ['parentColumn' => $__treeParent] : [])
                    + ($__treeCode !== '' ? ['treeCode' => ['c' => $__treeCode, 'm' => $__treeMask->mask()]] : [])
                : [])) : '',
    ]);

    // `:query` escrita na tela (antes de :filters virar $query, logo abaixo).
    $__tagQuery = \Mad\Database\QuerySource::isQuery($query);

    // :filters → Query Builder interno, EXCETO com depends-on: a cascata serializa
    // a config no token (Builder não serializa). Sem cascata, :filters vira $query.
    if (!\Mad\Database\QuerySource::isQuery($query) && !empty($filters) && $model && !$dependsOn) {
        $__m   = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
        $query = $__m::query();
        \Mad\Database\QuerySource::applyArrayFilters($query, $filters);
    }

    // F5: :filters não-depends-on já viraram $query (builder) acima. 100% Query Builder.

    // Carrega options. Sem depends-on: lista completa.
    // Com depends-on E pai ja tem valor (edicao/onEdit + form->set): filtra pelo pai
    // inline pra evitar combo vazio no primeiro render — handler change so dispara
    // em interacao do usuario, nao em hidratacao server-side.
    // :query (Eloquent/Query Builder) é incompatível com depends-on: a cascata
    // serializa a config num token assinado (ver bloco $dependsToken abaixo) e
    // um Builder carrega conexão PDO + closures → não serializa. Falha cedo e
    // claro em vez de gerar token quebrado.
    if (\Mad\Database\QuerySource::isQuery($query) && $dependsOn) {
        throw new \InvalidArgumentException(
            "<mad-dbcombo-field name=\"{$name}\">: a prop :query não suporta depends-on (cascata). "
            . "Use :filters (ou model) com depends-on, ou remova depends-on para usar :query."
        );
    }

    $options = [];
    // Falha ao carregar (model que não resolve, coluna de display/order-by que
    // não existe, SQL inválido, conexão errada): o combo continua vazio para o
    // usuário final, mas o motivo vai para o log e, com APP_DEBUG, aparece no
    // próprio campo. Antes o catch engolia tudo sem rastro (fórum #41).
    $__optError = null;
    $__optCtx   = [
        'field'    => $name,
        'model'    => \Mad\Form\OptionsLoadError::sourceOf($query, (string) $model),
        'database' => $database,
        'display'  => $display,
        'order_by' => $orderBy,
    ];
    $__optMissing = [];
    // Lista posta pelo código da tela (`$this->form->setItems('tecnico_id', …)`
    // num On Change, no mount/onEdit): o desenho mostra ESSA lista, como o
    // `reload_combo` mostrou. Sem isto qualquer redesenho da tela — um método
    // que não devolve nada — voltava o combo filtrado para a lista inteira do
    // Model, sem erro (fw#139). Mesmo contrato do <mad-select-field>.
    $__codeItems = null;
    if ($name) {
        $__itemsForm = \Mad\Component\MadRenderContext::getForm();
        if ($__itemsForm && isset($__itemsForm->items[$name]) && is_array($__itemsForm->items[$name])) {
            $__codeItems = \Mad\Support\MadItems::normalize($__itemsForm->items[$name]);
            // Texto da opção vazia passado ao setItems (4º parâmetro), como no
            // reload_combo (fw#151).
            if (isset($__itemsForm->placeholders[$name])) {
                $placeholder = (string) $__itemsForm->placeholders[$name];
            }
        }
    }
    // "Carregar só ao buscar" (fórum #620): o combo do `multi-add` com a opção do
    // Detail Form ligada não põe o Model inteiro na página. Só o valor gravado sai
    // no <select>; a busca vai ao servidor pelo token `db-search` (o mesmo do
    // dbunique), com o filtro do combo (SQL do builder) e os scopes do Model
    // (tenant, soft delete). Com cascata (depends-on) ou árvore, segue a lista.
    $__lazyToken = '';
    $__lazyOn = !empty($lazyOptions ?? null) && $__codeItems === null && !$__treeOn && !$dependsOn
        && ($model || \Mad\Database\QuerySource::isQuery($query));
    if ($__codeItems !== null) {
        $options = $__codeItems;
    } elseif ($__lazyOn) {
        try {
            if (\Mad\Database\QuerySource::isQuery($query)) {
                $__lq = $query;
            } else {
                $__lm = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                $__lq = $__lm::query();
                if (!empty($filters)) {
                    \Mad\Database\QuerySource::applyArrayFilters($__lq, $filters);
                }
            }
            [$__lSql, $__lBind] = \Mad\Database\QuerySource::compileSql($__lq);
            $__lazyToken = \Mad\Http\MadStateCrypt::encryptFor('db-search', [
                'database'       => \Mad\Database\QuerySource::connectionName($__lq) ?: $database,
                'model'          => $model ? (string) $model : '',
                'key'            => $keyField,
                'display'        => $display,
                'search_columns' => [],
                'order'          => $orderBy ?: '',
                'order_dir'      => $orderDir ?: 'asc',
                'column'         => '',
                'query_sql'      => $__lSql,
                'query_bindings' => $__lBind,
                'limit'          => 50,
            ]);
            // Só o valor gravado sai na página, com o rótulo dele (como o dbunique).
            $options = ($selected !== null && (string) $selected !== '')
                ? \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                    (clone $__lq)->where($keyField, '=', $selected), $keyField, $display, null, 'asc', $__optMissing, $__optEach
                )
                : [];
        } catch (\Throwable $e) {
            $options = [];
            $__lazyToken = '';
            $__optError = \Mad\Form\OptionsLoadError::handle($e, 'mad-dbcombo-field', $__optCtx);
        }
    } elseif ($__treeOn && ($model || \Mad\Database\QuerySource::isQuery($query))) {
        // Hierarquia: nada da lista é lido aqui — o navegador pede a raiz ao
        // abrir e cada nível ao abrir um item. Só o valor do campo (texto,
        // marca, imagem) sai no <select>; fora da lista, a opção neutra.
        $__treeDep = '';
        if ($dependsOn) {
            $ctx = \Mad\Component\MadRenderContext::current();
            $__treeDep = isset($ctx[$dependsOn]) ? (string) $ctx[$dependsOn] : '';
            if ($__treeDep === '' && strpos($dependsOn, '->') !== false) {
                $__pv = \Mad\Form\RelationPathValue::chosen($dependsOn)
                    ?? \Mad\Form\RelationPathValue::fromRecord($dependsOn);
                if (is_scalar($__pv)) {
                    $__treeDep = (string) $__pv;
                }
            }
        }
        try {
            if (\Mad\Database\QuerySource::isQuery($query)) {
                $__treeSrc = $query;
            } else {
                $__m = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                $__treeSrc = $__m::query();
                if (!empty($filters)) {
                    \Mad\Database\QuerySource::applyArrayFilters($__treeSrc, $filters);
                }
            }
            $__treeCfg = \Mad\Form\TreeOptions::config($__treeSrc, [
                'database'         => $database,
                'model'            => $__tagQuery ? '' : (string) $model,
                'key'              => $keyField,
                'display'          => $display,
                'parent'           => $__treeParent,
                'codeColumn'       => $__treeCode,
                'codeMask'         => $__treeMask !== null ? $__treeMask->mask() : '',
                'selectable'       => $__treeRule,
                'order'            => $orderBy,
                'orderDir'         => $orderDir,
                'parentSelectable' => $__treePick,
                'pageSize'         => $treePageSize ?? null,
                'dependsColumn'    => $dependsOn ? $dependsColumn : '',
                'highlights'       => $__hlRules,
                'imageColumn'      => $__imgCol,
            ]);
            $__treeToken = \Mad\Form\TreeOptions::token($__treeCfg);
            if ($selected !== '') {
                $__treeSel = \Mad\Form\TreeOptions::make($__treeCfg, $__treeDep)->lookup([$selected]);
                if (isset($__treeSel[$selected])) {
                    $options = [$selected => $__treeSel[$selected]['text']];
                    if (isset($__treeSel[$selected]['hl'])) {
                        $__hlMarks[$selected] = $__treeSel[$selected]['hl'];
                    }
                    if (isset($__treeSel[$selected]['img'])) {
                        $__imgs[$selected] = $__treeSel[$selected]['img'];
                    }
                }
            }
            $__treeAttrs = ' data-mad-tree="' . e($__treeToken) . '"'
                . ($dependsOn ? ' data-mad-dep-value="' . e($__treeDep) . '"' : '')
                . ($__treePick ? ' data-mad-tree-pick-parent' : '');
        } catch (\Throwable $e) {
            $options = [];
            $__treeToken = '';
            $__optError = \Mad\Form\OptionsLoadError::handle($e, 'mad-dbcombo-field', $__optCtx);
        }
    } elseif (\Mad\Database\QuerySource::isQuery($query)) {
        // Novo padrão: builder pronto fornece o WHERE; soft-delete preservado.
        try {
            $options = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                $query,
                $keyField,
                $display,
                $orderBy ?: null, $orderDir ?: 'asc',
                $__optMissing, $__optEach
            );
        } catch (\Throwable $e) {
            $options = [];
            $__optError = \Mad\Form\OptionsLoadError::handle($e, 'mad-dbcombo-field', $__optCtx);
        }
    } elseif ($model) {
        $parentValue = '';
        if ($dependsOn) {
            $ctx = \Mad\Component\MadRenderContext::current();
            $parentValue = isset($ctx[$dependsOn]) ? (string)$ctx[$dependsOn] : '';
            // Cascata/edicao: dependsOn como caminho de relacao ('{estado->pais_id}')
            // ausente do contexto — deriva do record original p/ carregar as options
            // do filho ja filtradas no 1o render (senao o combo filho vem vazio e o
            // valor salvo nao tem <option> p/ pre-selecionar).
            // O pai já desenhado anotou o valor que escolheu (a chave do
            // registro dele, não a coluna do fim do caminho): é por ele que o
            // filho filtra. Pai que vem depois do filho: o fim do caminho.
            if ($parentValue === '' && strpos($dependsOn, '->') !== false) {
                $__pv = \Mad\Form\RelationPathValue::chosen($dependsOn)
                    ?? \Mad\Form\RelationPathValue::fromRecord($dependsOn);
                if (is_scalar($__pv)) {
                    $parentValue = (string) $__pv;
                }
            }
        }
        if (!$dependsOn || $parentValue !== '') {
            try {
                $__m  = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                $__cq = $__m::query();
                // Regra de carregamento CONVIVE com a cascata: sem depends-on os
                // :filters já viraram $query lá em cima; COM depends-on eles não
                // podem virar Builder (o throw acima), então são aplicados aqui.
                // Sem isto o combo dependente listava tudo — o filtro entrava no
                // Blade e não filtrava nada, sem erro nem log.
                if ($dependsOn && !empty($filters)) {
                    \Mad\Database\QuerySource::applyArrayFilters($__cq, $filters);
                }
                if ($dependsOn && $parentValue !== '') {
                    $__cq->where($dependsColumn, '=', $parentValue);
                }
                $options = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                    $__cq, $keyField, $display, $orderBy ?: null, $orderDir ?: 'asc', $__optMissing, $__optEach
                );
            } catch (\Throwable $e) {
                $options = [];
                $__optError = \Mad\Form\OptionsLoadError::handle($e, 'mad-dbcombo-field', $__optCtx);
            }
        }
    }
    $__optError ??= \Mad\Form\OptionsLoadError::handleMissing($__optMissing, 'mad-dbcombo-field', $__optCtx);

    // Valor que o campo já tem e a lista não mostra (cadastro de outra unidade
    // ou empresa, usuário que a pessoa não enxerga, filtro do campo, registro
    // inativo ou excluído, lista que não carregou): a opção dele fica no
    // campo, selecionada, com um rótulo neutro. Sem ela o campo abria em
    // "Selecione...", ia vazio na requisição e o Salvar apagava o valor sem
    // ninguém ter mexido nele — ver \Mad\Form\OutsideOption.
    $__outside = \Mad\Form\OutsideOption::applies($selected, $options);

    // Para depends-on, criptografa toda a config da query num token assinado.
    // O cliente nao ve nem manipula model/database/display/column — so o token
    // opaco. O servidor decripta, valida e executa a query com a config segura.
    // (F5: serializa só model/key/display/column — builder-native, nada de filtro serializado;
    // o filtro depends-on é aplicado server-side no MadDbComboService.)
    // `filters` entra no token (não no DOM) para que o recarregamento da cascata
    // aplique a MESMA regra de carregamento do 1º render — a regra é config de
    // servidor, o cliente continua vendo só o token opaco.
    $dependsToken = '';
    // Hierarquia: a cascata recarrega a ÁRVORE (data-mad-dep-value), não a lista simples.
    if ($dependsOn && $__treeToken === '') {
        // Finalidade 'db-combo': só o MadDbComboService aceita (colado no
        // db-search, listava o model sem a regra de carregamento do combo).
        $dependsToken = \Mad\Http\MadStateCrypt::encryptFor('db-combo', [
            'database' => $database,
            'model'    => $model,
            'key'      => $keyField,
            'display'  => $display,
            'order'    => $orderBy,
            'order_dir' => $orderDir,
            'column'   => $dependsColumn,
            'filters'  => $filters,
            // Regras do destaque das opções: a recarga marca as opções novas
            // com as MESMAS regras do 1º desenho (só existe com regras).
        ] + ($__hlRules ? ['highlights' => $__hlRules] : []) + ($__imgCol !== '' ? ['image_column' => $__imgCol] : []));
    }

    // Auto-fill (<fill>): cifra a config (model/key/db + query_sql do filtro do
    // combo + mapa de fills) num token assinado. O cliente só manda {token,value};
    // o MadAutoFillService re-carrega o registro DENTRO do filtro e resolve.
    $autoFillToken = '';
    // Combo que é a chave de uma relação (`peca_id` → `peca`): o navegador pede, ao
    // trocar a escolha, os campos do formulário ligados por ela (`peca->estoque_atual`),
    // sem <fill> na tela. O servidor só aceita o prefixo da própria relação (fórum #291 r4).
    // Só dentro de um formulário: o <mad-form> decide ao fim do render (ver
    // MadFormRegistry::resolveRelCombos) se há campo `rel->campo` no próprio formulário.
    // Sem ele, o HTML sai byte a byte igual ao de antes.
    $__relFill = (preg_match('/^([a-zA-Z_]\w*)_id$/', (string) $name, $__rfm) === 1) ? $__rfm[1] : '';
    $__relMarker = '';
    if (!empty($autoFill) || ($__relFill !== '' && \Mad\Component\MadRenderContext::getForm() !== null)) {
        $__afSql = '';
        $__afBindings = [];
        if (\Mad\Database\QuerySource::isQuery($query)) {
            try { [$__afSql, $__afBindings] = \Mad\Database\QuerySource::compileSql($query); }
            catch (\Throwable $e) { $__afSql = ''; $__afBindings = []; }
        } elseif ($model) {
            try {
                $__afm  = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                $__afqb = $__afm::query();
                if (!empty($filters)) {
                    \Mad\Database\QuerySource::applyArrayFilters($__afqb, $filters);
                }
                [$__afSql, $__afBindings] = \Mad\Database\QuerySource::compileSql($__afqb);
            } catch (\Throwable $e) { $__afSql = ''; $__afBindings = []; }
        }
        $__afToken = \Mad\Http\MadStateCrypt::encryptFor('auto-fill', [
            'database'       => $database,
            'model'          => $model,
            'key'            => $keyField,
            'query_sql'      => $__afSql,
            'query_bindings' => $__afBindings,
            'fills'          => $autoFill,
            'rel_fill'       => $__relFill,
        ]);
        if (!empty($autoFill)) {
            $autoFillToken = $__afToken;
            if ($__relFill !== '') {
                $__relMarker = \Mad\Form\MadFormRegistry::pendRelCombo($__relFill, ' data-mad-autofill-rel="' . e($__relFill) . '"');
            }
        } else {
            $__relMarker = \Mad\Form\MadFormRegistry::pendRelCombo($__relFill, ' data-mad-autofill-token="' . e($__afToken) . '" data-mad-autofill-fields="" data-mad-autofill-rel="' . e($__relFill) . '"');
        }
    }

    // `{combo->campo}` nas expressões da tela: o "Preencher valor" e o "Calcular"
    // (fórum #440) e as condições `*-when` (fórum #478) leem um campo do registro
    // escolhido NESTE combo. O combo deixa um marcador; ao fim do formulário (MadFormRegistry::resolveRelCombos) ele vira o
    // token cifrado do mesmo serviço do <fill>, com a lista dos campos que as
    // expressões da tela usam — só se alguma usar. Sem expressão, o HTML sai igual.
    // Só combo de Model: o Salvar relê o mesmo campo do mesmo registro, dentro do
    // filtro do combo (`:filters` ou a `:query` da tag) e dos escopos do Model.
    $__exprMarker = '';
    if ($model && preg_match('/^[a-zA-Z_]\w*$/', (string) $name) === 1 && \Mad\Component\MadRenderContext::getForm() !== null) {
        $__exprMarker = \Mad\Form\MadFormRegistry::pendExprCombo((string) $name, static function () use ($database, $model, $keyField, $filters, $__tagQuery, $query) {
            // Filtro que não monta lança: sem ele o registro não é lido (a lista
            // do próprio combo também não abre).
            if ($__tagQuery) {
                $qb = $query;
            } else {
                $m  = class_exists($model) ? $model : \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                $qb = $m::query();
                if (!empty($filters)) {
                    \Mad\Database\QuerySource::applyArrayFilters($qb, $filters);
                }
            }
            [$sql, $bindings] = \Mad\Database\QuerySource::compileSql($qb);

            return [
                // A conexão da própria consulta, a mesma da lista do combo.
                'database'       => (string) ($qb->getConnection()->getName() ?: $database),
                'model'          => $model,
                'key'            => $keyField,
                'query_sql'      => $sql,
                'query_bindings' => $bindings,
                'fills'          => [],
            ];
        }, $selected, \Mad\Form\ReadMode::mode($__env) !== '');
    }

    // No-results: create button + quick register (ver MadNoResultsHelper)
    $noResultsAttrs = \Mad\Form\MadNoResultsHelper::buildAttrs([
        'name'         => $name,
        'model'        => $model,
        'database'     => $database,
        'key'          => $keyField,
        'display'      => $display,
        'createAction' => $noResultsCreateAction        ?? '',
        'createLabel'  => $noResultsCreateLabel         ?? mad_t('mad.ui.create_new'),
        'createIcon'   => $noResultsCreateIcon          ?? 'plus',
        'createClass'  => $noResultsCreateClass         ?? 'mad-btn mad-btn-primary mad-btn-sm',
        'quickAction'  => $noResultsQuickRegisterAction ?? '',
        'quickLabel'   => $noResultsQuickRegisterLabel  ?? mad_t('mad.ui.add'),
        'quickIcon'    => $noResultsQuickRegisterIcon   ?? 'check',
        'quickClass'   => $noResultsQuickRegisterClass  ?? 'mad-btn mad-btn-success mad-btn-sm',
        'quickFields'  => $noResultsQuickFields         ?? [],
        'message'      => $noResultsMessage             ?? '',
    ]);

    // "+" ao lado do combo (`create`): cadastra e volta selecionado. Só string —
    // `$create` de outro escopo (o array do <mad-seek>) não liga o botão.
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

    // Lápis (`allow-edit`): edita o registro escolhido no mesmo cadastro do "+".
    // Desligado por padrão — app atual não muda. Só com "+" (`create`), que traz
    // a permissão da tela de cadastro. O dbcombo é sempre de registro único:
    // seleção múltipla fica de fora.
    $__allowEdit = !empty($allowEdit) && $allowEdit !== 'false';
    $_editBtn = ($__allowEdit && $_createBtn !== '')
        ? \Mad\Form\MadNoResultsHelper::editButton([
            'createAction' => is_string($create ?? null) ? $create : '',
            'createLabel'  => is_string($createLabel ?? null) ? $createLabel : '',
            'createIcon'   => is_string($createIcon ?? null) ? $createIcon : '',
            'params'       => is_array($createParams ?? null) ? $createParams : [],
            'name'         => $name,
            'model'        => $model,
            'database'     => $database,
            'key'          => $keyField,
            'display'      => $display,
        ], $disabled || $_isReadonly, $selected !== null && (string) $selected !== '')
        : '';
@endphp
{{-- Formulário em leitura (fw#498): rótulo e valor no lugar do controle. --}}
@php $__rm = \Mad\Form\ReadMode::mode($__env); @endphp
@if($__rm !== '')
{!! \Mad\Form\ReadMode::field($__rm, ['name' => $name, 'label' => $label, 'raw' => $selected, 'text' => \Mad\Form\ReadMode::optionText(is_array($options) ? $options : [], $selected), 'hidden' => $_isHidden, 'style' => $_dimStyle, 'hiddenAttrs' => $__exprMarker]) !!}
@else
<div class="mad-field{{ $_isHidden ? ' mad-hidden' : '' }}{{ $_isReadonly ? ' mad-readonly' : '' }}" @if($name) data-mad-field="{{ $name }}" @endif @if($_dimStyle) style="{{ $_dimStyle }}" @endif>
    @if($label)
        <label class="mad-label" for="{{ $id }}">{!! $label !!}{!! $reqStar !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</label>
    @else
        {!! \Mad\Support\FieldHint::iconLine($__hintTip, $reqStar) !!}
    @endif
    @if($_createBtn !== '')<div class="mad-combo-create-row" style="display:flex;gap:6px;align-items:flex-start;min-width:0"><div style="flex:1;min-width:0">@endif
    <select
        id="{{ $id }}"
        name="{{ $name }}"
        class="mad-select{{ $hasError ? ' mad-input-error' : '' }}{{ $_isReadonly ? ' mad-readonly-select' : '' }}"
        {!! $__lazyToken !== '' ? 'data-mad-dbsearch data-mad-search-token="' . e($__lazyToken) . '"' : 'data-mad-select' !!}
        @if($noSearch) data-mad-nosearch @endif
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
        {!! $noResultsAttrs !!}{!! $__relMarker !!}{!! $__exprMarker !!}{!! $__treeAttrs !!}
        {!! $attrs !!}
    >
        @if(!$noEmpty)
            <option value="">{{ $placeholder }}</option>
        @endif
        @if($__optError !== null)
            <option value="" disabled data-mad-options-error>{{ $__optError }}</option>
        @endif
        @foreach($options as $optKey => $optLabel)
            <option value="{{ $optKey }}"{!! $__hlMarks ? \Mad\Form\OptionHighlights::attrs($__hlMarks[(string) $optKey] ?? null) : '' !!}{!! $__imgs ? \Mad\Form\OptionImages::attr($__imgs[(string) $optKey] ?? null) : '' !!}
                    @if((string)$optKey === (string)$selected) selected @endif>
                {{ $optLabel }}
            </option>
        @endforeach
        @if($__outside)
            <option value="{{ $selected }}" selected {!! \Mad\Form\OutsideOption::ATTRS !!}>{{ \Mad\Form\OutsideOption::label() }}</option>
        @endif
    </select>
    @if($_createBtn !== '')</div>{!! $_createBtn !!}{!! $_editBtn !!}</div>@endif
    @include('components.partials.options-error', ['optionsError' => $__optError])
    {{-- Slot de erro SEMPRE presente: MadResponse::fieldError() escreve em
         [data-field-error="campo"]. Sem o elemento no DOM a mensagem some. --}}
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
@endif
