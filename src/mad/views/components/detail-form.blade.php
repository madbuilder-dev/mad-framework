@php
    // ── Props ────────────────────────────────────────────────────────────────
    $name       = $name       ?? 'detail';
    $mode       = $mode       ?? 'inline';    // inline | modal | drawer
    $formTitle  = $formTitle  ?? '';
    $formCols   = (int)($formCols ?? 2);
    $addLabel   = $addLabel   ?? mad_t('mad.ui.add');
    // + Adicionar na linha dos campos, à direita do último (fórum #546). Só no
    // modo inline; sem a opção o cartão do formulário sai como antes, byte a byte.
    $_dfAddInline = strtolower(trim((string) ($addPosition ?? 'below'))) === 'inline';
    // Barra do Adicionar com título e cor de fundo (modal/cortina, fórum #439).
    // Título escapado na saída; cor validada (CssUnits::color) e a tinta do texto
    // escolhida pelo contraste com o fundo (vale no tema escuro). Sem os dois, a
    // barra sai como sempre, byte a byte.
    $_dfBarTitle = trim((string) ($toolbarTitle ?? ''));
    $_dfBarBg    = \Mad\Support\CssUnits::color($toolbarBg ?? '');
    $_dfBarInk   = $_dfBarBg !== '' ? \Mad\Support\CssUnits::contrastInk($_dfBarBg) : '';
    $_dfBarCls   = ($_dfBarTitle !== '' ? ' mad-df-toolbar--titled' : '') . ($_dfBarBg !== '' ? ' mad-df-toolbar--filled' : '');
    $_dfBarStyle = $_dfBarBg !== ''
        ? ' style="--mad-df-bar-bg:' . e($_dfBarBg) . ($_dfBarInk !== '' ? ';--mad-df-bar-ink:' . $_dfBarInk : '') . '"'
        : '';
    $beforeAdd    = $beforeAdd    ?? '';         // método PHP para validação server-side ao adicionar
    $beforeDelete = $beforeDelete ?? '';         // método PHP para validação server-side ao deletar
    $onTotalize   = trim((string) ($onTotalize ?? '')); // método PHP chamado com os totais (fórum #554)
    $model        = $model        ?? '';         // classe do model Eloquent (ex: 'DocReceitaItem')
    $foreignKey   = $foreignKey   ?? '';         // coluna FK no model filho (habilita auto-save/load)
    $database     = $database     ?? '';         // conexão do banco (default: MAIN_DATABASE)
    $width      = trim((string)($width ?? ''));   // largura do overlay (modal/drawer)
    // Janela do item (fórum #634): as mesmas opções do <mad-modal>/<mad-drawer>.
    // `confirm-close` (modal e cortina) pergunta antes de fechar com algo digitado
    // e ainda não adicionado; `draggable` (só modal) move a janela pelo cabeçalho.
    // `cancel-outline` (modal e cortina): o Cancelar ganha borda (.mad-btn-outline)
    // e vai para a direita do rodapé; o Adicionar/Atualizar continua à esquerda.
    // Desligadas, o HTML sai como antes, byte a byte.
    $_dfConfirm = in_array($mode, ['modal', 'drawer'], true)
        && filter_var($confirmClose ?? false, FILTER_VALIDATE_BOOL);
    $_dfDrag    = $mode === 'modal' && isset($draggable)
        && ($draggable === '' || filter_var($draggable, FILTER_VALIDATE_BOOL));
    $_dfCancelOut = in_array($mode, ['modal', 'drawer'], true)
        && filter_var($cancelOutline ?? false, FILTER_VALIDATE_BOOL);
    $_dfActionsCls = 'mad-df-form-actions' . ($_dfCancelOut ? ' mad-df-form-actions--split' : '');
    $_dfCancelCls  = $_dfCancelOut ? 'mad-btn-outline' : 'mad-btn-ghost';
    $perPage    = (int)($perPage ?? 0);
    $sticky     = !empty($sticky);
    // Altura da lista de itens (fórum #565): a caixa da tabela ganha altura
    // máxima e rola por dentro, com o cabeçalho parado (CSS .mad-df-scroll).
    // Medida validada como a do Checklist; vazia ou inválida = sem limite, e a
    // lista sai como antes, byte a byte.
    $_dfListH   = \Mad\Support\CssUnits::length((string) ($height ?? ''));
    // Lado da coluna de ações (fórum #357): mesmo `action-side` da <mad-grid>. Padrão: direita.
    // Na listagem, as diretivas desse lado ficam na coluna 0 de propósito: não deixam
    // espaço no HTML, e à direita a saída é a de antes, byte a byte. A célula das ações
    // é capturada uma vez (antes do x-for) e impressa do lado pedido.
    $actionSide = strtolower(trim((string) ($actionSide ?? 'right'))) === 'left' ? 'left' : 'right';
    $fieldSlot  = $fieldSlot  ?? '';
    $colConfigs = $colConfigs ?? [];
    $actConfigs = $actConfigs ?? [];
    $rowHighlights = $rowHighlights ?? [];    // <mad-row-highlights> (fórum #428)
    $rows       = $rows       ?? [];

    // Detail é sempre escopado por FK (builder-native); sem filtro extra.
    $_dfCritToken = '';

    // ── Instanciar GridColumn e GridAction a partir dos configs ──────────────
    $columns = [];
    foreach ($colConfigs as $c) {
        // false: no detalhe o Campo da coluna calculada é a coluna do banco que
        // recebe o valor (a listagem usa chave própria, fórum #417).
        $columns[] = \Mad\Grid\MadDataGrid::_colFromConfig($c, false);
    }
    // Coluna que a tela escondeu ("Oculta" ou `display-condition` falso) sai da
    // listagem, como na <mad-grid> — no detalhe as duas eram ignoradas (fórum
    // #365). O índice continua o da coluna (fórmulas de total contam por ele).
    $_dfShowCol = [];
    $_dfColWhen = [];
    foreach ($columns as $_dfCi => $_dfCol) {
        $_dfShowCol[$_dfCi] = !$_dfCol->hidden && $_dfCol->checkDisplay();
        // `visible-when` da coluna: o valor da célula só aparece nas linhas em que vale.
        if ($_dfShowCol[$_dfCi] && $_dfCol->visibleWhen !== '') $_dfColWhen[$_dfCi] = $_dfCol->visibleWhen;
    }
    unset($_dfCi, $_dfCol);
    // "Visível para" da coluna (fórum #545): para quem não está liberado, o
    // VALOR também não vai ao navegador — sai das linhas (e do `__fmt` e do
    // `__hlv:` delas) logo antes do x-data, a não ser que outra coluna, sem
    // regra ou liberada, mostre o mesmo campo. A regra fica no estado cifrado
    // para o Salvar ignorar o que chegar no campo (MadForm::deniedDetailKeys).
    $_dfDenied   = [];
    $_dfOpenKeys = [];
    $_dfColAud   = [];
    foreach ($columns as $_dfCol) {
        $_dfKeys = \Mad\Form\MadForm::detailColumnKeys((string) $_dfCol->field);
        $_dfColAud[] = ['k' => $_dfKeys, 'r' => $_dfCol->visibleFor];
        foreach ($_dfKeys as $_dfK) {
            if ($_dfCol->audienceAllows()) $_dfOpenKeys[$_dfK] = true; else $_dfDenied[$_dfK] = true;
        }
    }
    $_dfDenied = array_diff_key($_dfDenied, $_dfOpenKeys);
    \Mad\Component\MadRenderContext::getForm()?->declareDetailColumnAudience($name, $_dfColAud);
    unset($_dfCol, $_dfKeys, $_dfK, $_dfOpenKeys, $_dfColAud);
    // A linha do detalhe roda na TELA que contém o <mad-detail-form> — é ela que
    // o perfil marca. Sem informar o dono aqui, as ações da linha (Excluir e
    // companhia) eram as únicas da tela que escapavam da permissão por ação:
    // o servidor recusava o clique, mas o botão continuava lá, prometendo algo
    // que ia falhar. Fora de qualquer tela (preview/render solto) o dono é
    // vazio e nada muda, como no resto do gate.
    $_dfPermOwner = ($_dfPermComp = \Mad\Component\MadRenderContext::getComponent())
        ? get_class($_dfPermComp)
        : '';
    // "Visível para" do Editar e do Remover padrão da linha (fórum #526). Sem a
    // regra, os dois botões seguem como sempre. Fora dela, o botão não vem no
    // HTML e o Salvar não grava a alteração (ou a remoção) de item já gravado
    // (MadForm::detailRowLocks).
    $_dfEditAud   = isset($editVisibleFor) && is_array($editVisibleFor)
        ? \Mad\Security\VisibleFor::rule($editVisibleFor['g'] ?? [], $editVisibleFor['u'] ?? []) : null;
    $_dfRemoveAud = isset($removeVisibleFor) && is_array($removeVisibleFor)
        ? \Mad\Security\VisibleFor::rule($removeVisibleFor['g'] ?? [], $removeVisibleFor['u'] ?? []) : null;
    $_dfCanEdit   = $_dfEditAud === null || \Mad\Security\VisibleFor::allows($_dfEditAud['g'], $_dfEditAud['u']);
    $_dfCanRemove = $_dfRemoveAud === null || \Mad\Security\VisibleFor::allows($_dfRemoveAud['g'], $_dfRemoveAud['u']);

    $actions = [];
    $_dfActConds = [];   // índice da ação => config, das que só valem em algumas linhas (fw#363)
    $_dfActAud   = [];   // índice da ação => config, das que têm "Visível para" (fórum #526)
    foreach ($actConfigs as $a) {
        $act = \Mad\Grid\MadDataGrid::_actFromConfig($a, $_dfPermOwner);
        if ($act) {
            if ($act->hasRowConditions()) $_dfActConds[count($actions)] = $a;
            if ($act->visibleFor !== null) $_dfActAud[count($actions)] = $a;
            $actions[] = $act;
        }
    }

    // ── Destaques da linha/célula (<mad-row-highlights>, fórum #428) ──────────
    // As MESMAS regras da listagem (HighlightRules: condição, tom, cor saneada,
    // `cell`). `when-*` o navegador avalia na linha como ela está (também a
    // adicionada ou editada ali); `display-condition` é PHP da tela e vem
    // calculado por linha carregada (`__hl`), como as ações da linha (fw#363).
    $_dfHl = $rowHighlights
        ? \Mad\Grid\MadDataGrid::_normalizeRowHighlights((array) $rowHighlights, array_values(array_filter([$_dfPermOwner])))
        : [];

    // ── Colunas com caminho de relacionamento (`{cidade->estado->pais->nome}`) ──
    // Não existem no toArray() da linha: só resolvem percorrendo as relações do
    // registro filho. Mesmo mecanismo do <mad-grid>/<mad-data-table>.
    $_dfRenderFields = \Mad\Grid\GridRenderHelpers::detectRenderFields($columns);
    // Campo calculado do model (accessor) na condição de um destaque: não vem no
    // toArray() da linha. Vai numa chave `__hlv:<campo>` — o `__` não é gravado
    // no Salvar — e só fica na linha que não tem o campo de verdade.
    $_dfHlFields = [];
    foreach ($_dfHl as $_dfR) {
        if (is_array($_dfR['when']) && ($_dfF = trim((string) ($_dfR['when']['field'] ?? ''))) !== '' && !str_contains($_dfF, '{')) {
            $_dfHlFields[$_dfF] = true;
            $_dfRenderFields['__hlv:' . $_dfF] = '{' . $_dfF . '}';
        }
    }
    unset($_dfR, $_dfF);

    // ── Auto-load: se model+fk declarados e rows vazias, carrega do banco ─
    $_dfGivenRows = !empty($rows);
    if ($model && $foreignKey && empty($rows)) {
        $_form = \Mad\Component\MadRenderContext::getForm();
        if ($_form) {
            $rows = $_form->autoLoadDetailRows($name, $model, $foreignKey, $database, $_dfRenderFields);
        }
        unset($_form);
    }

    // ── Normalizar rows (garantir __id) ─────────────────────────────────────
    $normalizedRows = \Mad\Form\FieldListColumn::normalizeRows($rows);

    // Linhas entregues pelo código da tela (não pelo auto-load) num detail que
    // grava sozinho: o formulário anota que as mostrou — o Salvar só apaga a
    // linha que a tela mostrou e o usuário removeu.
    if ($_dfGivenRows && $model && $foreignKey && ($_form = \Mad\Component\MadRenderContext::getForm())) {
        $_form->noteDetailRows($name, $model, $foreignKey, $normalizedRows);
    }
    unset($_form, $_dfGivenRows);

    // ── Colunas calculadas (`evaluate`) nas linhas que já existem (#84) ─────
    // A linha adicionada no navegador é calculada pelo gêmeo JS
    // (`_applyEvaluates`); a que veio do banco era montada com `toArray()` e
    // saía 0 — e o total do rodapé junto. Mesma regra do servidor
    // (MadDetailFormRef::evaluateRow), aplicada antes da formatação abaixo.
    $_dfEvalCols = array_values(array_filter(array_map(
        fn($c) => $c->evaluate ? ['field' => $c->field, 'evaluate' => $c->evaluate] : null,
        $columns
    )));
    if ($_dfEvalCols && $normalizedRows) {
        try {
            $_dfModelCls = $model ? \Mad\Form\ModelOptionsLoader::resolveModelClass($model) : '';
        } catch (\Throwable $e) {
            $_dfModelCls = '';
        }
        $_dfEval = new \Mad\Form\MadDetailFormRef($name, $_dfEvalCols, $_dfModelCls);
        foreach ($normalizedRows as $_dfI => $_dfRow) {
            $_dfEval->evaluateRow($_dfRow);
            $normalizedRows[$_dfI] = $_dfRow;
        }
        unset($_dfEval, $_dfModelCls, $_dfRow, $_dfI);
    }
    unset($_dfEvalCols);

    // ── Transform CALLABLE / token de mídia: pré-computa no servidor ────────
    // O cliente não executa `Classe::metodo` nem monta o HTML de `file-thumb`.
    // Token built-in (money/cpf/date-long/…) NÃO entra aqui: tem gêmeo JS
    // (GridRenderHelpers::builtinFormatJs) e formata também a linha criada no
    // navegador. Aqui só o que depende do PHP.
    //
    // Chave `__fmt`: o prefixo `__` é descartado no save (MadForm::_saveDetailRows
    // e ::_persistDetailInstance pulam `__*`), então não vira coluna nem faz
    // linha vazia parecer preenchida. A linha CRIADA ou EDITADA no navegador não
    // tem `__fmt` (a editada é remontada pelo `formData`): o mesmo pedido que
    // resolve a coluna de relacionamento traz o `__fmt` dela (fórum #457,
    // MadFormRegistry::resolveDetailFormat) — até a resposta, o valor cru.
    $_dfFmtCols = array_filter(
        $columns,
        fn($c) => $c->audienceAllows() && $c->rendersOnServer()
    );
    // Config das colunas acima, só o que pinta a célula: vai no estado cifrado
    // para o pedido da linha nova refazer a MESMA formatação.
    $_dfFmtCfgs   = [];
    $_dfColCfgSeq = array_values($colConfigs);   // mesmo índice de $columns
    foreach (array_keys($_dfFmtCols) as $_dfCi) {
        $_dfCfg = is_array($_dfColCfgSeq[$_dfCi] ?? null) ? \Mad\Form\MadFormRegistry::detailFormatConfig($_dfColCfgSeq[$_dfCi]) : null;
        if ($_dfCfg !== null) $_dfFmtCfgs[$columns[$_dfCi]->field] = $_dfCfg;
    }
    unset($_dfCi, $_dfCfg, $_dfColCfgSeq);
    if ($_dfFmtCols) {
        foreach ($normalizedRows as $_dfI => $_dfRow) {
            $_dfFmt = [];
            foreach ($_dfFmtCols as $_dfCol) {
                // renderValue já escapa (htmlspecialchars) o que não é html/mídia
                // — por isso a célula desse ramo usa x-html. Transformer do dev
                // que lança não derruba o formulário: cai no valor cru.
                $_dfFmt[$_dfCol->field] = \Mad\Form\MadFormRegistry::formatDetailCell($_dfCol, $_dfRow);
            }
            $normalizedRows[$_dfI]['__fmt'] = $_dfFmt;
        }
    }

    // ── Destaques (fórum #428): o que só o servidor sabe, por linha carregada ──
    //  • `__hlv:<campo>`: valor do campo calculado (accessor) — sai da linha que
    //    tem o campo de verdade (ela usa o valor vivo, inclusive o editado);
    //  • `__hl`: índices das regras `display-condition` que casam nesta linha.
    // A linha adicionada/editada no navegador não tem nenhum dos dois: nela
    // valem só as regras `when-*` sobre os campos da própria linha.
    $_dfHlCfg  = [];
    $_dfHlCols = [];   // índice da coluna => true, se alguma regra pinta a célula dela
    if ($_dfHl) {
        foreach ($normalizedRows as $_dfI => $_dfRow) {
            foreach (array_keys($_dfHlFields) as $_dfF) {
                if (array_key_exists($_dfF, $_dfRow)) unset($normalizedRows[$_dfI]['__hlv:' . $_dfF]);
            }
        }
        foreach ($_dfHl as $_dfRi => $_dfR) {
            $_dfCell = ($_dfR['cell'] ?? '') !== '';
            $_dfCols = [];
            $_dfCls  = trim(\Mad\Grid\MadDataGrid::rowHighlightClass($_dfR));
            if ($_dfCell) {
                foreach ($columns as $_dfCi => $_dfCol) {
                    if (!$_dfShowCol[$_dfCi]) continue;
                    $_dfCc = trim(\Mad\Grid\MadDataGrid::cellHighlightClass($_dfR, $_dfCol));
                    if ($_dfCc === '') continue;
                    $_dfCols[] = $_dfCi;
                    $_dfCls = $_dfCc;
                    $_dfHlCols[$_dfCi] = true;
                }
            }
            $_dfIsFn = !is_array($_dfR['when']);
            if ($_dfIsFn) {
                foreach ($normalizedRows as $_dfI => $_dfRow) {
                    if (\Mad\Support\HighlightRules::callableMatches($_dfR['when'], null, $_dfRow, '[mad-detail-form] destaque de linha')) {
                        $normalizedRows[$_dfI]['__hl'][] = $_dfRi;
                    }
                }
            }
            $_dfHlCfg[] = array_filter([
                'w'     => $_dfIsFn ? null : $_dfR['when'],
                'f'     => $_dfIsFn ? 1 : null,
                'cls'   => $_dfCls,
                'color' => ($_dfR['color'] ?? '') !== '' ? $_dfR['color'] : null,
                'cols'  => $_dfCell ? $_dfCols : null,
            ], fn ($v) => $v !== null);
        }
        unset($_dfRi, $_dfR, $_dfCell, $_dfCols, $_dfCls, $_dfCi, $_dfCol, $_dfCc, $_dfIsFn, $_dfI, $_dfRow, $_dfF);
    }

    $normalizedRows = \Mad\Form\MadForm::withoutDetailKeys($normalizedRows, $_dfDenied);

    // ── Config JSON para Alpine ─────────────────────────────────────────────
    $alpineCfg = [
        'name'      => $name,
        'mode'      => $mode,
        'rows'      => $normalizedRows,
        'columns'   => array_map(fn($c) => array_filter([
            'field'    => $c->field,
            'default'  => '',
            'evaluate' => $c->evaluate ?: null,
            // Fórmula do rodapé (`total-formula`) vai pela config, não inline no
            // x-text: o texto do dev pode ter aspas. O rodapé chama pelo índice.
            'totalFormula' => $c->totalFormula !== '' ? $c->totalFormula : null,
            // Formatada no servidor (transformador de classe, mídia, ícone, cor): a
            // linha criada/editada no navegador pede o `__fmt` dela (fórum #457).
            'srvFmt'   => isset($_dfFmtCfgs[$c->field]) ? true : null,
        ], fn($v) => $v !== null), $columns),
        'perPage'   => $perPage,
        'beforeAdd'    => $beforeAdd ?: null,
        'beforeDelete' => $beforeDelete ?: null,
    ];

    // ── Registra no MadFormRegistry para acesso via $form->getDetailForm() ──
    \Mad\Form\MadFormRegistry::registerDetailForm($name, array_map(fn($c) => array_filter([
        'field'    => $c->field,
        'label'    => $c->label,
        'evaluate' => $c->evaluate ?: null,
        // "Visível para" (fórum #545): a linha nova não resolve esta coluna para quem não vê.
        'vf'       => $c->visibleFor,
    ], fn($v, $k) => $k !== 'vf' || $v !== null, ARRAY_FILTER_USE_BOTH), $columns), $model, $foreignKey, $database);
    \Mad\Form\MadFormRegistry::registerDetailFormatColumns($name, $_dfFmtCfgs);

    // ── Form fields: renderiza os componentes Blade do fieldSlot ────────────
    // O fieldSlot vem como string crua com tags Blade (<mad-input-field>, etc.)
    // Compilamos em runtime via MadBlade::renderString.
    // Snapshot do registry antes/depois: campos file/image que o sub-form
    // registrar são colunas de arquivo deste detail (auto-save por-linha).
    $_dfFieldsBefore = array_keys(\Mad\Form\MadFormRegistry::getFields());
    // Os campos desenhados daqui até o fim do editor são colunas da LINHA: o
    // formulário da tela não os toma por campos do registro principal.
    \Mad\Form\MadFormRegistry::beginDetailEditor($name);
    // ...e o valor inicial deles é o padrão da tag (`value`, `:checked`), não o
    // que o registro principal tem numa coluna de mesmo nome: é desse HTML que
    // a linha nova tira os padrões (mad-ui.js, _applyFieldDefaults).
    preg_match_all('/\sname\s*=\s*"([^"{}$]+)"/', (string) $fieldSlot, $_dfSlotNames);
    \Mad\Component\MadRenderContext::pushWithout($_dfSlotNames[1]);
    try {
        $formHtml = \Mad\View\MadBlade::renderString($fieldSlot, get_defined_vars());
    } finally {
        \Mad\Component\MadRenderContext::pop();
        \Mad\Form\MadFormRegistry::endDetailEditor($formHtml ?? '');
    }
    // Lista de itens da LINHA (fw#251): um <mad-field-list> com model e
    // foreign-key dentro do editor. Cada linha do detalhe leva os itens dela,
    // na chave com o nome da lista.
    if (($_form = \Mad\Component\MadRenderContext::getForm()) && $_form->hasNestedLists($name)) {
        $normalizedRows    = $_form->loadNestedRows($name, $normalizedRows);
        $alpineCfg['rows'] = $normalizedRows;
    }
    unset($_form);

    // Texto dos valores que as linhas já têm nos campos de busca no banco do
    // editor (fórum #273): o campo é desenhado vazio e, ao editar a linha, só
    // recebia a chave — mostrava "1619" no lugar de "1619 - Supermercado...".
    $_dfLabels = \Mad\Form\DetailRowLabels::resolve(
        array_values(array_diff(array_keys(\Mad\Form\MadFormRegistry::getFields()), $_dfFieldsBefore)),
        $normalizedRows
    );
    if ($_dfLabels) {
        $alpineCfg['labels'] = $_dfLabels;
    }
    unset($_dfLabels);

    // ── Casas dos campos numéricos do detalhe (fórum #291 r5): a coluna sem formato
    // explícito mostra o mesmo formato do campo (madNumFmt), na linha carregada e na recalculada.
    $_dfNumDecimals = [];
    if (preg_match_all('/<mad-(?:numeric|number)-field\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/', (string) $fieldSlot, $_dfNumTags)) {
        foreach ($_dfNumTags[0] as $_dfNumTag) {
            if (!preg_match('/\sname\s*=\s*"([^"{}$]+)"/', $_dfNumTag, $_dfNumN)) continue;
            $_dfNumDecimals[$_dfNumN[1]] = preg_match('/\s:?decimals\s*=\s*"(\d+)"/', $_dfNumTag, $_dfNumD)
                ? (int) $_dfNumD[1] : 2;
        }
    }
    unset($_dfNumTags, $_dfNumTag, $_dfNumN, $_dfNumD);

    // ── Casas DECLARADAS nos campos do sub-form (fórum #330): a coluna `money`, a
    // `num`/`number` sem valor e os formatos "Real"/"Número" (transform money/number)
    // mostram as casas que o campo de mesmo nome declara (`decimals`/`:decimals`),
    // na linha carregada, na criada/editada e no total. Coluna com casas escolhidas
    // (`num="4"`, decimal-4, inteiro…), campo sem `decimals` ou sem campo: nada muda.
    $_dfFieldDec = [];
    if (preg_match_all('/<mad-(?:numeric|number|money)-field\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/', (string) $fieldSlot, $_dfFdTags)) {
        foreach ($_dfFdTags[0] as $_dfFdTag) {
            if (!preg_match('/\sname\s*=\s*"([^"{}$]+)"/', $_dfFdTag, $_dfFdN)) continue;
            if (preg_match('/\s:?decimals\s*=\s*"(\d+)"/', $_dfFdTag, $_dfFdD)) {
                $_dfFieldDec[$_dfFdN[1]] = max(0, min(20, (int) $_dfFdD[1]));
            }
        }
    }
    unset($_dfFdTags, $_dfFdTag, $_dfFdN, $_dfFdD);
    $_dfInheritDec = static function ($col) use ($_dfFieldDec): ?int {
        if ($col->hasTransform || $col->mediaFormat !== '' || $col->iconFormat !== '' || $col->colorFormat !== '') return null;
        $key = \Mad\Grid\GridRenderHelpers::rowDataKey($col->field);
        if (!array_key_exists($key, $_dfFieldDec)) return null;
        if ($col->isMoney || ($col->isNumber && $col->numberDecimalsAuto)) return $_dfFieldDec[$key];
        if (!$col->isMoney && !$col->isNumber && in_array($col->builtinFormat, ['money', 'number'], true)) {
            return $_dfFieldDec[$key];
        }
        return null;
    };

    // ── Prefixo do <mad-money-field> do sub-form (fórum #570): a coluna SEM formato
    // próprio (ou com o Transformador "Real", `transform="money"`) cujo campo de
    // mesmo nome é de dinheiro mostra a linha (carregada, criada ou editada) e o
    // total como dinheiro, com o `prefix` do campo — sem `money="R$"` à mão. Campo
    // sem `prefix`: o do próprio campo (moeda do app ou R$); `prefix=""`: sem
    // símbolo; `:prefix` dinâmico: não dá para saber, nada muda. Formato escrito na
    // coluna (money, num, date, badge, transform PHP…) continua vencendo.
    $_dfMoneyPrefix = [];
    if (preg_match_all('/<mad-money-field\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/', (string) $fieldSlot, $_dfMpTags)) {
        foreach ($_dfMpTags[0] as $_dfMpTag) {
            if (!preg_match('/\sname\s*=\s*"([^"{}$]+)"/', $_dfMpTag, $_dfMpN)) continue;
            if (preg_match('/\s:prefix\s*=/', $_dfMpTag)) continue;
            if (preg_match('/\sprefix\s*=\s*"([^"]*)"/', $_dfMpTag, $_dfMpP)) {
                if (str_contains($_dfMpP[1], '{')) continue;   // {{ }} / {$x}: valor da tela
                $_dfMoneyPrefix[$_dfMpN[1]] = trim(html_entity_decode($_dfMpP[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            } else {
                $_dfMoneyPrefix[$_dfMpN[1]] = (string) \Mad\Support\AppCurrency::symbol('R$');
            }
        }
    }
    unset($_dfMpTags, $_dfMpTag, $_dfMpN, $_dfMpP);
    // [prefixo, casas] quando a coluna herda o dinheiro do campo; null = como antes.
    $_dfInheritMoney = static function ($col) use ($_dfMoneyPrefix, $_dfFieldDec): ?array {
        if ($col->hasTransform || $col->mediaFormat !== '' || $col->iconFormat !== '' || $col->colorFormat !== '') return null;
        if ($col->isMoney || $col->isNumber || $col->isDate || $col->isBadge || $col->isHtml) return null;
        if (!in_array($col->builtinFormat, ['', 'money'], true)) return null;
        $key = \Mad\Grid\GridRenderHelpers::rowDataKey($col->field);
        if (!array_key_exists($key, $_dfMoneyPrefix)) return null;
        return [$_dfMoneyPrefix[$key], $_dfFieldDec[$key] ?? \Mad\Support\AppCurrency::decimals(2)];
    };
    // JS do valor em dinheiro: `"R$ " + madNumFmt(v, casas)`; sem prefixo, só o número.
    // O prefixo vai como string JSON escapada para o atributo.
    $_dfMoneyJs = static function (array $m, string $v): string {
        $p = $m[0] !== '' ? e(json_encode($m[0] . ' ', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ' + ' : '';
        return $p . 'madNumFmt(' . $v . ', ' . (int) $m[1] . ')';
    };

    // ── Campos do sub-form com `compute` que lê o formulário principal (`{@campo}`,
    // fórum #291): as linhas que já existem recalculam esse campo quando o mestre
    // muda e na carga, como a tela. Só as tags com `{@` entram; as demais ficam como estão.
    $_dfMestreComputes = [];
    // `>` dentro de aspas (`{@peca->estoque_atual}`) não fecha a tag: o padrão anda por atributos
    // entre aspas (fórum #291 r5).
    if (preg_match_all('/<mad-[\w-]+\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/', (string) $fieldSlot, $_dfTags)) {
        foreach ($_dfTags[0] as $_dfTag) {
            if (!preg_match('/\scompute\s*=\s*"([^"]*\{@[^"]*)"/', $_dfTag, $_dfC)) continue;
            if (!preg_match('/\sname\s*=\s*"([^"{}$]+)"/', $_dfTag, $_dfN)) continue;
            $_dfMestreComputes[] = [
                'field' => $_dfN[1],
                'expr'  => html_entity_decode($_dfC[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ];
        }
    }
    if ($_dfMestreComputes) {
        $alpineCfg['mestreComputes'] = $_dfMestreComputes;
    }
    unset($_dfTags, $_dfTag, $_dfC, $_dfN, $_dfMestreComputes);

    // ── Ao totalizar (`on-totalize`, fórum #554) ───────────────────────────────
    // Mesmo evento do <mad-field-list>: depois de incluir, editar ou remover uma
    // linha, o navegador chama o método com `<campo>_sum` (texto pt-BR com as
    // casas da coluna), `<campo>_sum_value` (número) e `<campo>_count`. Entram as
    // colunas com `total="sum"`/`"count"` — oculta também, a que o usuário não pode
    // ver (Visível para) não: os valores dela nem chegam ao navegador. `k` é a
    // chave da linha (`{campo}` → `campo`), `f` a coluna (a linha carregada traz o
    // template resolvido nela). Sem o evento, a config sai como antes.
    //
    // Campo do mestre que recebe o total (`total-target`, fórum #554): `t` na
    // coluna. O navegador escreve o total nele pelo mesmo caminho (incluir,
    // editar, remover; nunca na carga), com ou sem o evento. Coluna que o
    // usuário não pode ver não entra, então também não escreve.
    $_dfTot = [];
    $_dfTotTarget = false;
    foreach ($columns as $_dfTc) {
        if (!in_array($_dfTc->totalFunc, ['sum', 'count'], true) || !$_dfTc->checkDisplay()) continue;
        $_dfTe = ['k' => \Mad\Grid\GridRenderHelpers::rowDataKey($_dfTc->field), 'f' => $_dfTc->field, 'fn' => $_dfTc->totalFunc];
        if ($_dfTc->totalFunc === 'sum') {
            $_dfTe['d'] = ($_dfInheritMoney($_dfTc)[1] ?? null) ?? $_dfInheritDec($_dfTc) ?? ($_dfTc->isMoney ? $_dfTc->moneyDecimals
                : ($_dfTc->isNumber ? $_dfTc->numberDecimals
                : ['integer' => 0, 'decimal-4' => 4][$_dfTc->builtinFormat] ?? 2));
        }
        if ($_dfTc->totalTarget !== '') {
            $_dfTe['t'] = $_dfTc->totalTarget;
            $_dfTotTarget = true;
        }
        $_dfTot[] = $_dfTe;
    }
    if ($onTotalize !== '') {
        $alpineCfg['onTotalize'] = $onTotalize;
    }
    if ($onTotalize !== '' || $_dfTotTarget) {
        $alpineCfg['totals'] = $_dfTot;
    }
    unset($_dfTot, $_dfTc, $_dfTe, $_dfTotTarget);

    // ── Ações da linha que só valem em algumas linhas (fw#363) ──────────────
    // `when-*`/`disabled-*` o navegador avalia na linha como ela está (também a
    // adicionada ali); `display-condition`, `disabled` por método e
    // `deny-condition` (fw#636) são PHP: vêm calculados por linha carregada —
    // o motivo da recusa vai em `actDeny` e vira a dica do botão. O servidor
    // reconfere antes de rodar a ação (MadComponent::_detailRowActionRefusal),
    // pelo que o formulário anota aqui.
    if ($_dfActConds) {
        $_dfHosts  = array_values(array_filter([$_dfPermOwner]));
        $_dfRules  = [];
        $_dfRowFn  = [];
        $_dfRowDeny = [];
        $_dfByMeth = [];
        foreach ($_dfActConds as $_dfI => $_dfA) {
            $_dfRule = array_filter([
                'w'  => is_array($_dfA['when'] ?? null) ? $_dfA['when'] : null,
                'wf' => is_array($_dfA['whenField'] ?? null) ? $_dfA['whenField'] : null,
                'd'  => is_array($_dfA['disabled'] ?? null) ? $_dfA['disabled'] : null,
            ]);
            $_dfFnCfg = array_filter([
                'method'   => (string) ($_dfA['method'] ?? ''),
                'when'     => is_string($_dfA['when'] ?? null) ? $_dfA['when'] : null,
                'disabled' => is_string($_dfA['disabled'] ?? null) ? $_dfA['disabled'] : null,
                'deny'     => is_string($_dfA['deny'] ?? null) ? $_dfA['deny'] : null,
            ]);
            if (count($_dfFnCfg) > 1 && ($_dfFnAct = \Mad\Grid\MadDataGrid::_actFromConfig($_dfFnCfg)?->resolveIn(...$_dfHosts))) {
                $_dfRule['f'] = 1;
                foreach ($normalizedRows as $_dfRow) {
                    $_dfRid = (string) ($_dfRow['__id'] ?? '');
                    if ($_dfRid === '') continue;
                    try {
                        $_dfSt = '';
                        if (!$_dfFnAct->isVisible($_dfRow)) {
                            $_dfSt = 'hide';
                        } elseif (($_dfDeny = $_dfFnAct->denyReason($_dfRow)) !== '') {
                            $_dfRowDeny[$_dfRid][$_dfI] = $_dfDeny;
                        } elseif ($_dfFnAct->isDisabled($_dfRow)) {
                            $_dfSt = 'off';
                        }
                    } catch (\Throwable $e) {
                        $_dfSt = '';
                    }
                    if ($_dfSt !== '') $_dfRowFn[$_dfRid][$_dfI] = $_dfSt;
                }
            }
            $_dfRules[$_dfI] = $_dfRule;
            $_dfByMeth[(string) ($_dfA['method'] ?? '')][] = array_intersect_key($_dfA, array_flip(['when', 'whenField', 'disabled', 'deny', 'visibleFor']));
        }
        $alpineCfg['actRules'] = $_dfRules;
        if ($_dfRowFn) $alpineCfg['actFn'] = $_dfRowFn;
        if ($_dfRowDeny) $alpineCfg['actDeny'] = $_dfRowDeny;
        unset($_dfHosts, $_dfRules, $_dfRowFn, $_dfRowDeny, $_dfDeny, $_dfI, $_dfA, $_dfRule, $_dfFnCfg, $_dfFnAct, $_dfRow, $_dfRid, $_dfSt);
    }
    // "Visível para" (fórum #526): a ação restrita também fica anotada no
    // formulário — o servidor recusa a chamada de quem não a recebe, com ou
    // sem linha (MadComponent::_detailAudienceRefusal). Com condição de linha
    // ela já entrou acima, com o "Visível para" junto.
    foreach ($_dfActAud as $_dfI => $_dfA) {
        if (!isset($_dfActConds[$_dfI])) {
            $_dfByMeth[(string) ($_dfA['method'] ?? '')][] = ['visibleFor' => $_dfA['visibleFor']];
        }
    }
    // Método que também tem ação SEM condição (nem "Visível para") vale em qualquer linha.
    if (isset($_dfByMeth)) {
        foreach ($actions as $_dfI => $_dfAct) {
            if (!isset($_dfActConds[$_dfI]) && !isset($_dfActAud[$_dfI])) unset($_dfByMeth[$_dfAct->method]);
        }
    }
    unset($_dfI, $_dfA, $_dfAct);
    \Mad\Component\MadRenderContext::getForm()?->declareDetailActions($name, $_dfByMeth ?? [], (string) $model, (string) $foreignKey);
    // A regra vai inteira para o estado: o Salvar decide de novo para quem salva.
    \Mad\Component\MadRenderContext::getForm()?->declareDetailRowAudience($name, $_dfEditAud, $_dfRemoveAud);
    unset($_dfByMeth);
    if ($_dfColWhen) $alpineCfg['colWhen'] = $_dfColWhen;
    if ($_dfHlCfg) $alpineCfg['hl'] = $_dfHlCfg;
    // "Repetir no próximo item" (fórum #564): campos `keep-value` do editor,
    // lidos pelo compilador. Sem nenhum, a config sai como antes.
    $_dfKeep = array_values(array_filter(array_map('strval', (array) ($keepFields ?? [])), fn ($f) => $f !== ''));
    if ($_dfKeep) $alpineCfg['keepFields'] = $_dfKeep;
    // `confirm-close` (fórum #634): o X e o Esc limpam o editor como o Cancelar.
    if ($_dfConfirm) $alpineCfg['confirmClose'] = true;
    // "Permitir marcar vários" (fórum #593): na linha nova, o combo `multi-add`
    // do editor vira a lista com caixas de marcar ($_dfMultiPanel, que o
    // madDetailForm põe no lugar do combo). Sem o atributo, nada muda.
    $_dfMulti = is_string($multiAdd ?? null) ? trim($multiAdd) : '';
    $_dfMultiPanel = '';
    if ($_dfMulti !== '') {
        $alpineCfg['multiAdd'] = $_dfMulti;
        // "Carregar só ao buscar" (fórum #620): a lista abre vazia e a busca traz do
        // servidor só o que combina; o marcado continua na lista. Desligado: nada muda.
        $_dfLazy = !empty($loadOnSearch ?? null);
        if ($_dfLazy) $alpineCfg['multiLazy'] = true;
        $_dfMultiSearch = e(mad_t('mad.ui.search_dots'));
        $_dfMultiAll    = e(mad_t('mad.ui.multi_add_all'));
        $_dfMultiEmpty  = e(mad_t($_dfLazy ? 'mad.ui.multi_add_lazy_hint' : 'mad.ui.multi_add_empty'));
        $_dfMultiCount  = e(json_encode(mad_t('mad.checklist.counter'), JSON_UNESCAPED_UNICODE));
        $_dfMultiPanel  = '<div class="mad-df-multi" data-mad-df-multi="' . e($_dfMulti) . '" x-show="multiOn()" x-cloak>'
            . '<div class="mad-df-multi-bar">'
            . '<div class="mad-df-multi-search-wrap"><i data-lucide="search" class="mad-df-multi-search-icon" style="width:13px;height:13px;"></i>'
            . '<input type="search" class="mad-df-multi-search" placeholder="' . $_dfMultiSearch . '" aria-label="' . $_dfMultiSearch . '" x-model="multiQuery" @input="multiSearch()" @keydown.enter.prevent.stop></div>'
            . '<label class="mad-checkbox-wrap mad-df-multi-all"><input type="checkbox" class="mad-checkbox" :checked="multiAllChecked()" x-effect="$el.indeterminate = multiSomeChecked()" :disabled="!multiShown().length" @change="multiToggleAll($event.target.checked)"><span class="mad-checkbox-box"></span><span class="mad-checkbox-label">' . $_dfMultiAll . '</span></label>'
            . '<span class="mad-df-multi-count" aria-live="polite" x-text="' . $_dfMultiCount . '.replace(\':n\', multiPicks.length).replace(\':total\', multiOpts.length)"></span>'
            . '</div>'
            . '<div class="mad-df-multi-list" role="group">'
            . '<template x-for="o in multiShown()" :key="o.value"><label class="mad-checkbox-wrap mad-df-multi-item"><input type="checkbox" class="mad-checkbox" :checked="multiPicks.includes(o.value)" @change="multiToggle(o.value, $event.target.checked)"><span class="mad-checkbox-box"></span><span class="mad-checkbox-label" x-text="o.text"></span></label></template>'
            . '<div class="mad-df-multi-empty" x-show="!multiShown().length">' . $_dfMultiEmpty . '</div>'
            . '</div>'
            . '</div>';
    }
    $alpineCfg = json_encode($alpineCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $_dfFileCols = [];
    $_dfColMeta  = [];
    $_dfDateFmt  = [];   // campo de data do editor => formato PHP da tela (célula sem formato)
    $_dfEditor   = [];   // campos do editor: colunas da LINHA, não do registro principal
    // Fórmulas do editor com `{combo->campo}` (fórum #440): o Salvar refaz a conta em cada linha.
    $_dfFormulas = [];
    $_dfCombos   = [];
    $_dfMasks    = [];
    $_dfSessionFills = [];
    foreach (\Mad\Form\MadFormRegistry::getFields() as $_dfFn => $_dfFp) {
        if (in_array($_dfFn, $_dfFieldsBefore, true)) {
            continue;
        }
        $_dfEditor[] = (string) $_dfFn;
        if (is_array($_dfFp['formula'] ?? null)
            && (\Mad\Form\ComboFieldRef::uses((string) ($_dfFp['formula']['compute'] ?? $_dfFp['formula']['fillValue'] ?? ''))
                || isset($_dfFp['formula']['fillSession']))) {
            $_dfFormulas[$_dfFn] = array_intersect_key($_dfFp, array_flip(['type', 'display_mask', 'formula']));
        }
        // Valor da sessão no "Preencher valor quando" (fórum #468): o Salvar decide em cada linha.
        if (isset($_dfFp['formula']['fillSession'])) {
            $_dfSessionFills[$_dfFn] = $_dfFp['formula'];
        }
        if (($__dfSrc = \Mad\Form\MadFormRegistry::comboSource((string) $_dfFn)) !== null) {
            $_dfCombos[$_dfFn] = $__dfSrc;
        }
        if (in_array($_dfFp['type'] ?? '', ['date', 'datetime'], true)) {
            $_dfMasks[$_dfFn] = (string) ($_dfFp['display_mask'] ?? '')
                ?: (($_dfFp['type'] ?? '') === 'datetime' ? \Mad\Support\DateMask::datetime() : \Mad\Support\DateMask::date());
        }
        // strip-mask do campo do editor vale para a coluna da linha: sem isto
        // o auto-save gravava '123.456.789-01' mesmo com strip-mask declarado.
        if (!empty($_dfFp['stripMask']) && !empty($_dfFp['mask'])) {
            $_dfColMeta[$_dfFn] = ['mask' => (string) $_dfFp['mask'], 'stripMask' => true];
        }
        $_dfT = $_dfFp['type'] ?? '';
        // Data / data e hora do editor (fórum #334): a linha grava no formato do
        // banco, como o formulário principal — o texto da tela ("16/11/2026 13:40")
        // ia cru e PostgreSQL/MySQL recusavam a linha. A célula sem formato
        // próprio mostra a data no formato do campo (inclusive a que volta do banco).
        if ($_dfT === 'date' || $_dfT === 'datetime') {
            $_dfColMeta[$_dfFn] = ($_dfColMeta[$_dfFn] ?? []) + array_filter([
                'date'        => $_dfT,
                'dbMask'      => (string) ($_dfFp['database_mask'] ?? ''),
                'displayMask' => (string) ($_dfFp['display_mask'] ?? ''),
            ]);
            $_dfDateFmt[$_dfFn] = \Mad\Support\DateMask::toPhp((string) ($_dfFp['display_mask'] ?? '')
                ?: ($_dfT === 'date' ? \Mad\Support\DateMask::date() : \Mad\Support\DateMask::datetime()));
        }
        // `image` SEM `storage` (<mad-image-field>, <mad-signature-field>)
        // guarda o base64 na própria coluna — o hidden com `name` o leva na
        // linha, como no formulário próprio da tabela. Como coluna de arquivo
        // (com "disk" no lugar do storage ausente) o Salvar pulava o valor e,
        // sem arquivo enviado, a coluna ficava NULL: a assinatura desenhada na
        // cortina sumia sem erro. O `file` sem storage segue indo para o disco,
        // e o `<mad-avatar-field>` também: ele só manda o arquivo (o
        // `<input type="file">` dele tem `name` mesmo sem storage), que é o
        // que o navegador captura como arquivo da linha.
        if ($_dfT === 'image' && empty($_dfFp['storage'])
            && !preg_match(
                '/<input\b(?=(?:[^>"\']|"[^"]*"|\'[^\']*\')*?\stype="file")(?=(?:[^>"\']|"[^"]*"|\'[^\']*\')*?\sname="'
                    . preg_quote(e((string) $_dfFn), '/') . '")/',
                (string) $formHtml
            )) {
            continue;
        }
        if ($_dfT === 'file' || $_dfT === 'image') {
            $_dfFileCols[$_dfFn] = [
                'storage'    => $_dfFp['storage'] ?? 'disk',
                'folder'     => $_dfFp['folder'] ?? 'uploads',
                'fileName'   => $_dfFp['fileName'] ?? 'prefix',
                'nameColumn' => $_dfFp['nameColumn'] ?? '',
                'multi'      => !empty($_dfFp['multiple']),
            ] + array_filter([
                // `public` (#244), Tipos aceitos e Tamanho máximo do campo valem
                // para o arquivo da linha como no formulário principal (fórum
                // #274: o arquivo ia para a pasta privada, sem conferir o tipo).
                'public'   => !empty($_dfFp['public']),
                'accept'   => (string) ($_dfFp['accept'] ?? ''),
                'maxBytes' => (int) ($_dfFp['maxBytes'] ?? 0),
            ]);
        }
    }
    // Sempre, mesmo sem campo de arquivo no editor: o formulário da tela anota
    // como o detalhe trata os arquivos das linhas, e o Salvar só aceita essa
    // descrição.
    \Mad\Form\MadFormRegistry::registerDetailFileColumns($name, $_dfFileCols);
    if ($_dfColMeta) {
        \Mad\Form\MadFormRegistry::registerDetailColMeta($name, $_dfColMeta);
    }
    \Mad\Form\MadFormRegistry::registerDetailEditorFields($name, $_dfEditor);
    \Mad\Form\MadFormRegistry::registerDetailFormulas($name, $_dfFormulas, $_dfCombos, $_dfMasks);
    if ($_dfSessionFills) {
        \Mad\Component\MadRenderContext::getForm()?->declareDetailSessionFills($name, $_dfSessionFills, $normalizedRows);
    }
    unset($_dfSessionFills);

    // Colunas da linha que este detail não mostra: o formulário anota como
    // estavam no banco — o Salvar não regrava a que ninguém mexeu. No detail
    // gravado à mão (sem model na tag) a base vem do loadDetailRows() da tela.
    if ($_form = \Mad\Component\MadRenderContext::getForm()) {
        $_form->noteDetailColumns($name, (string) $model, (string) $foreignKey, $normalizedRows);
    }
    // As linhas como vão para o navegador: o que voltar diferente nas colunas
    // que o detalhe não tem não é aceito (MadForm::takeRowsFromBrowser).
    \Mad\Component\MadRenderContext::getForm()?->rowsRendered($name, $normalizedRows);
    unset($_form, $_dfEditor);

    $hasTotals = !empty(array_filter($columns, fn($c, $i) => $_dfShowCol[$i] && ($c->totalFunc || $c->totalFormula !== ''), ARRAY_FILTER_USE_BOTH));

    // Formulário em leitura / modo Visualizar (#351, fórum #382): só a lista
    // dos itens — sem Adicionar, sem o formulário do item, sem Editar/Remover
    // e sem célula editável. Ação própria da linha segue a regra dos botões
    // da tela aberta pelo Visualizar (some a que grava).
    $_dfRead = \Mad\Form\ReadMode::mode($__env) !== '';
    $_dfActHidden = fn($act) => $act->permMode() === 'hide' || ($_dfRead && \Mad\Form\ViewOnly::hides((string) $act->method));
    $_dfShowActions = (! $_dfRead && ($_dfCanEdit || $_dfCanRemove)) || count(array_filter($actions, fn($a) => ! $_dfActHidden($a))) > 0;

    // `hide-below` da coluna (fórum #409): a coluna some — cabeçalho, células e
    // total — em tela mais estreita que N px, como na <mad-grid> e no
    // <mad-field-list>. Só a coluna com a opção ganha a classe `mad-df-cN`; sem
    // nenhuma, o HTML é o de antes. O valor continua indo no POST.
    $_dfHbCls = [];
    $_dfHbCss = '';
    $_dfHbUid = '';
    foreach ($columns as $_dfCi => $_dfCol) {
        if ($_dfShowCol[$_dfCi] && (int) $_dfCol->hideBelow > 0) $_dfHbCls[$_dfCi] = (int) $_dfCol->hideBelow;
    }
    if ($_dfHbCls) {
        $_dfHbUid = 'df' . bin2hex(random_bytes(5));
        $_dfHbBy = [];
        foreach ($_dfHbCls as $_dfCi => $_dfPx) $_dfHbBy[$_dfPx][] = $_dfCi;
        krsort($_dfHbBy);
        foreach ($_dfHbBy as $_dfPx => $_dfIdx) {
            $_dfSel = implode(',', array_map(fn ($i) => '[data-mad-df-uid="' . $_dfHbUid . '"] .mad-df-c' . (int) $i, $_dfIdx));
            $_dfHbCss .= '@media (max-width:' . ($_dfPx - 0.02) . 'px){' . $_dfSel . '{display:none !important}}';
        }
    }
    $_dfColCls = fn (int $i): string => isset($_dfHbCls[$i]) ? ' mad-df-c' . $i : '';
    unset($_dfCi, $_dfCol, $_dfPx, $_dfIdx, $_dfSel, $_dfHbBy);
@endphp

{{-- Consulta sem formulário (fórum #625): a lista não carrega nem grava — a tela avisa. --}}
{!! \Mad\Form\ListWithoutForm::notice((string) $name, $_dfRead) !!}
<div class="mad-df{{ $_dfRead ? ' mad-df-read' : '' }}" data-mad-df-name="{{ $name }}" x-data="madDetailForm({{ $alpineCfg }})">

    {{-- Token de escopo: sobrevive ao POST para o auto-save aplicar o mesmo escopo --}}
    @if($_dfCritToken)
        <input type="hidden" name="__mad_fl_crit[{{ $name }}]" value="{{ $_dfCritToken }}">
    @endif

    {{-- ═══════════════════════════════════════════════════════════════════════
         FORMULÁRIO — inline, modal ou drawer
         ═══════════════════════════════════════════════════════════════════════ --}}

    @php
        $dfOverlayName = 'df_' . $name;
        // `width` do <mad-detail-form> vira a prop `size` do overlay: token do
        // mapa (sm|md|lg|xl|full) ou medida livre — x-drawer/x-modal já passam
        // por CssUnits::length e caem no default deles se a medida for inválida.
        $dfModalSize   = $width !== '' ? $width : 'lg';
        $dfDrawerSize  = $width !== '' ? $width : 'md';
    @endphp

    @if($_dfRead)
    {{-- Em leitura: sem Adicionar e sem o formulário do item. --}}
@if($_dfBarTitle !== '' && $mode !== 'inline')
    {{-- O título da barra continua, sem o botão (fórum #439). --}}
    <div class="mad-df-toolbar{{ $_dfBarCls }}"{!! $_dfBarStyle !!}>
        <div class="mad-df-toolbar-title">{{ $_dfBarTitle }}</div>
    </div>
@endif
    @elseif($mode === 'modal')

    {{-- Botão Adicionar --}}
    <div class="mad-df-toolbar{{ $_dfBarCls }}"{!! $_dfBarStyle !!}>
@if($_dfBarTitle !== '')
        <div class="mad-df-toolbar-title">{{ $_dfBarTitle }}</div>
@endif
        <button type="button" class="mad-btn mad-btn-primary" @click="openNew()">
            <i data-lucide="plus" style="width:14px;height:14px;"></i>
            {!! $addLabel !!}
        </button>
    </div>

    {{-- Formulário do item: clique fora não fecha (perdia o que foi digitado);
         fecha no X, no Esc, em Cancelar e ao adicionar/atualizar. --}}
    <x-modal :name="$dfOverlayName" :title="$formTitle ?: 'Detalhe'" :size="$dfModalSize" :close-on-backdrop="false" :confirm-close="$_dfConfirm" :draggable="$_dfDrag">
        <div data-df-fields data-df-name="{{ $name }}" @keydown.enter.prevent="addOrUpdate()">
            {!! $formHtml !!}{!! $_dfMultiPanel !!}
        </div>
        <div class="{{ $_dfActionsCls }}">
            <button type="button" class="mad-btn mad-btn-primary" @click="addOrUpdate()">
                <span x-text="(typeof editIndex!=='undefined' && editIndex >= 0) ? '{{ addslashes(mad_t('mad.ui.update')) }}' : {!! \Mad\View\PhpLiteral::jsInAttr((string) $addLabel) !!}"></span>
            </button>
            <button type="button" class="mad-btn {{ $_dfCancelCls }}" @click="{{ $_dfConfirm ? 'askCancel()' : 'cancelEdit()' }}">{!! __('mad.cancel') !!}</button>
        </div>
    </x-modal>

    @elseif($mode === 'drawer')

    {{-- Botão Adicionar --}}
    <div class="mad-df-toolbar{{ $_dfBarCls }}"{!! $_dfBarStyle !!}>
@if($_dfBarTitle !== '')
        <div class="mad-df-toolbar-title">{{ $_dfBarTitle }}</div>
@endif
        <button type="button" class="mad-btn mad-btn-primary" @click="openNew()">
            <i data-lucide="plus" style="width:14px;height:14px;"></i>
            {!! $addLabel !!}
        </button>
    </div>

    {{-- Idem modal: clique fora não fecha a cortina do item. --}}
    <x-drawer :name="$dfOverlayName" :title="$formTitle ?: 'Detalhe'" :size="$dfDrawerSize" :close-on-backdrop="false" :confirm-close="$_dfConfirm">
        <div data-df-fields data-df-name="{{ $name }}" @keydown.enter.prevent="addOrUpdate()">
            {!! $formHtml !!}{!! $_dfMultiPanel !!}
        </div>
        <div class="{{ $_dfActionsCls }}">
            <button type="button" class="mad-btn mad-btn-primary" @click="addOrUpdate()">
                <span x-text="(typeof editIndex!=='undefined' && editIndex >= 0) ? '{{ addslashes(mad_t('mad.ui.update')) }}' : {!! \Mad\View\PhpLiteral::jsInAttr((string) $addLabel) !!}"></span>
            </button>
            <button type="button" class="mad-btn {{ $_dfCancelCls }}" @click="{{ $_dfConfirm ? 'askCancel()' : 'cancelEdit()' }}">{!! __('mad.cancel') !!}</button>
        </div>
    </x-drawer>

    @else {{-- inline --}}

    <div class="mad-df-form-inline mad-card{{ $_dfAddInline ? ' mad-df-form-inline--add-inline' : '' }}">
        <div data-df-fields data-df-name="{{ $name }}">
            {!! $formHtml !!}{!! $_dfMultiPanel !!}
        </div>
        <div class="mad-df-form-actions">
            <button type="button" class="mad-btn mad-btn-primary" @click="addOrUpdate()"
                    style="display:inline-flex;align-items:center;gap:6px;">
                <i data-lucide="plus" style="width:14px;height:14px;" x-show="(typeof editIndex!=='undefined' && editIndex < 0)"></i>
                <i data-lucide="check" style="width:14px;height:14px;" x-show="(typeof editIndex!=='undefined' && editIndex >= 0)" x-cloak></i>
                <span x-text="(typeof editIndex!=='undefined' && editIndex >= 0) ? '{{ addslashes(mad_t('mad.ui.update')) }}' : {!! \Mad\View\PhpLiteral::jsInAttr((string) $addLabel) !!}"></span>
            </button>
            <button type="button" class="mad-btn mad-btn-ghost" x-show="(typeof editIndex!=='undefined' && editIndex >= 0)" x-cloak
                    @click="cancelEdit()" style="display:inline-flex;align-items:center;gap:6px;">
                <i data-lucide="x" style="width:14px;height:14px;"></i> {{ mad_t('mad.ui.cancel') }}
            </button>
        </div>
    </div>

    @endif

    {{-- ═══════════════════════════════════════════════════════════════════════
         LISTAGEM (GRID)
         ═══════════════════════════════════════════════════════════════════════ --}}

    <div class="mad-df-list" style="margin-top:12px;">
        {{-- data-mobile="table": no celular o detalhe segue tabela, com rolagem
             lateral. O cartão do celular do tema ERP é da <mad-grid> (o servidor
             marca o lugar de cada célula); aqui escondia todas as células e
             sobravam só os botões da linha (fórum #409). --}}
@if($_dfHbCss !== '')
        <style>{!! $_dfHbCss !!}</style>
@endif
        <div class="mad-dg-wrap{{ $_dfListH !== '' ? ' mad-df-scroll' : '' }}" data-mobile="table"@if($_dfHbUid !== '') data-mad-df-uid="{{ $_dfHbUid }}"@endif style="overflow-x:auto;{{ $_dfListH !== '' ? 'max-height:' . $_dfListH . ';' : '' }}">
            <table class="mad-dg-table">
                <thead class="mad-dg-head{{ $sticky ? ' mad-dg-sticky' : '' }}">
                    <tr>
@if($actionSide === 'left' && $_dfShowActions)
                        <th class="mad-dg-th" style="width:80px;text-align:center;">{{ mad_t('mad.ui.actions') }}</th>
@endif
                        @foreach($columns as $col)
@continue(!$_dfShowCol[$loop->index])
                        @php
                            // Config crua (sem passar pelo setter fluente) trazia '140'
                            // sem unidade e a largura era descartada em silêncio.
                            $_thW = \Mad\Support\CssUnits::length((string) ($col->width ?? ''));
                        @endphp
                        <th class="mad-dg-th{{ $_dfColCls($loop->index) }}" style="text-align:{{ $col->align }};{{ $_thW !== '' ? 'width:'.$_thW.';' : '' }}">
                            {{ $col->label }}
                        </th>
                        @endforeach
@if($actionSide === 'right' && $_dfShowActions)
                        <th class="mad-dg-th" style="width:80px;text-align:center;">{{ mad_t('mad.ui.actions') }}</th>
@endif
                    </tr>
                </thead>
                <tbody>
@php ob_start(); @endphp
                            <td class="mad-dg-cell mad-dg-actions-cell" style="text-align:center;">
                                <div class="mad-dg-actions">
                                    @if(! $_dfRead)
@if($_dfCanEdit)
                                    <button type="button" class="mad-dg-action-btn" title="{{ mad_t('mad.ui.edit') }}"
                                            @click="editRow(idx)">
                                        <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                                    </button>
@endif
@if($_dfCanRemove)
                                    <button type="button" class="mad-dg-action-btn mad-dg-action-danger"
                                            title="{{ mad_t('mad.ui.remove') }}" @click="madDeletePopover($event, () => deleteRow(idx))">
                                        <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                                    </button>
@endif
                                    @endif
                                    @foreach($actions as $act)
                                    {{-- As linhas do detalhe são montadas no navegador (x-for), então
                                         não há linha em PHP para os callbacks por linha. Permissão não
                                         depende da linha — é da ação — e por isso vem de permMode(). --}}
                                    @if(! $_dfActHidden($act))
                                    @php
                                        $_dfCondAttr = isset($_dfActConds[$loop->index]) ? ' x-show="_actState(row, ' . $loop->index . ') !== \'hide\'" :disabled="_actState(row, ' . $loop->index . ') === \'off\'"' : '';
                                        // deny-condition (fw#636): na linha recusada, o botão fica
                                        // como o do perfil (aria-disabled + data-mad-deny) e a dica
                                        // é o motivo. A recusa do perfil, fixa, vence.
                                        if (!empty($_dfActConds[$loop->index]['deny']) && $act->permMode() !== 'disable') {
                                            $_dfDn = '_actDeny(row, ' . $loop->index . ')';
                                            $_dfCondAttr .= ' :aria-disabled="' . $_dfDn . ' ? \'true\' : null" :data-mad-deny="' . $_dfDn . ' ? \'\' : null"'
                                                . ' :title="' . $_dfDn . ' || ' . e(json_encode($act->label, JSON_UNESCAPED_UNICODE)) . '"';
                                        }
                                    @endphp
                                    <button type="button"
                                            class="mad-dg-action-btn{{ $act->isPrimary ? ' mad-dg-action-primary' : '' }}{{ $act->isDanger ? ' mad-dg-action-danger' : '' }}"
                                            title="{{ $act->denyTitle() ?: $act->label }}"@if($act->permMode() === 'disable') aria-disabled="true" data-mad-deny @endif{!! $_dfCondAttr !!}
                                            @click="callAction({!! \Mad\View\PhpLiteral::jsInAttr((string) $act->method) !!}, row, idx)">
                                        @if($act->icon)<i data-lucide="{{ $act->icon }}" style="width:14px;height:14px;"></i>@endif
                                    </button>
                                    @endif
                                    @endforeach
                                </div>
                            </td>
@php $_dfActionsCell = ob_get_clean(); @endphp
                    <template x-for="(row, idx) in (perPage > 0 ? pagedRows : rows)" :key="row.__id">
@if($_dfHlCfg)
                        {{-- Texto, não array: o :class do Alpine junta array com join(' ') e um objeto dentro vira "[object Object]". --}}
                        <tr class="mad-dg-row" :class="((typeof editIndex!=='undefined' && editIndex === idx) ? 'mad-df-row-editing ' : '') + _hlRow(row)" :style="_hlRowStyle(row)"
@else
                        <tr class="mad-dg-row" :class="{ 'mad-df-row-editing': (typeof editIndex!=='undefined' && editIndex === idx) }"
@endif
                            x-init="$nextTick(() => { if (typeof _madLucide === 'function') _madLucide([$el]); })">
@if($actionSide === 'left' && $_dfShowActions)
@php echo $_dfActionsCell; @endphp
@endif
                            @foreach($columns as $col)
@continue(!$_dfShowCol[$loop->index])
                            @php
                                // `field` e TEMPLATE DE EXIBICAO, nao chave da linha:
                                // a linha do servidor traz o template resolvido na
                                // propria chave, a criada no navegador so tem as
                                // chaves nuas dos inputs do sub-form. `$_cv` le as
                                // duas; `$_ck` e a chave de ESCRITA (edicao inline).
                                $_cv = \Mad\Grid\GridRenderHelpers::rowValueJs($col->field);
                                $_ck = \Mad\Grid\GridRenderHelpers::rowDataKey($col->field);

                                // Transform da coluna — MESMA precedência do
                                // GridColumn::renderValue (callable/mídia → badge →
                                // money → number → date → built-in → html → cru),
                                // pra célula do detalhe e célula da grid contarem a
                                // mesma história.
                                //  • callable/mídia: só o servidor resolve → lê o
                                //    mapa `__fmt` da linha (x-html: já vem escapado).
                                //  • built-in: gêmeo JS inline → vale também pra
                                //    linha criada/editada no navegador.
                                // O valor da linha NUNCA é tocado: `row[chave]`
                                // segue cru, que é o que vai no POST.
                                $_cFmtKey = \Mad\Grid\GridRenderHelpers::fieldKeyJs($col->field);
                                $_cSrvFmt = $col->rendersOnServer();
                                // Casas do campo do sub-form (fórum #330) — null = as da coluna.
                                $_cDec    = $_dfInheritDec($col);
                                // Dinheiro do <mad-money-field> de mesmo nome (fórum #570) — null = como antes.
                                $_cMoney  = $_dfInheritMoney($col);
                                // Formato em que o campo de data do sub-form escreve a linha
                                // criada/editada no navegador ("10/11/2026"): a célula lê por
                                // ele, e não como mês/dia (troca de dia e mês na grade).
                                $_cInFmt  = $_dfDateFmt[\Mad\Grid\GridRenderHelpers::rowDataKey($col->field)] ?? null;
                                $_cFmtJs  = $col->builtinFormat !== ''
                                    ? \Mad\Grid\GridRenderHelpers::builtinFormatJs($col->builtinFormat, $_cv, $_cDec, $_cInFmt)
                                    : '';
                                // Tem valor pré-formatado NESTA linha? (a criada/editada
                                // no navegador não tem — cai no ramo cru, escapado
                                // pelo x-text, nunca no x-html).
                                $_cHasFmt = "(row.__fmt && row.__fmt[{$_cFmtKey}] != null)";
                                // Coluna sem formato explícito cujo campo do detalhe é numérico: mesma
                                // casa do campo (fórum #291 r5). Coluna com formato próprio não muda.
                                $_cNumDec = null;
                                if ($col->builtinFormat === '' && !$col->hasTransform && $col->mediaFormat === ''
                                    && $col->iconFormat === '' && $col->colorFormat === '' && !$col->isNumber && !$col->isMoney && !$col->isDate
                                    && !$col->isBadge && !$col->isHtml) {
                                    $_cNumKey = \Mad\Grid\GridRenderHelpers::rowDataKey($col->field);
                                    if (array_key_exists($_cNumKey, $_dfNumDecimals)) {
                                        $_cNumDec = $_dfNumDecimals[$_cNumKey];
                                    }
                                }
                                // Idem para o campo de data / data e hora (fórum #334): a linha que
                                // volta do banco ("2026-11-16 13:40:00") aparece como a tela digita.
                                $_cDateFmt = null;
                                if ($_cNumDec === null && $col->builtinFormat === '' && !$col->hasTransform && $col->mediaFormat === ''
                                    && $col->iconFormat === '' && $col->colorFormat === '' && !$col->isNumber && !$col->isMoney && !$col->isDate
                                    && !$col->isBadge && !$col->isHtml) {
                                    $_cDateFmt = $_dfDateFmt[\Mad\Grid\GridRenderHelpers::rowDataKey($col->field)] ?? null;
                                }
                            @endphp
@if(isset($_dfHlCols[$loop->index]))
                            <td class="mad-dg-cell{{ $_dfColCls($loop->index) }}" style="text-align:{{ $col->align }};" :class="_hlCell(row, {{ $loop->index }})" :style="_hlCellStyle(row, {{ $loop->index }})">
@else
                            <td class="mad-dg-cell{{ $_dfColCls($loop->index) }}" style="text-align:{{ $col->align }};">
@endif
@if(isset($_dfColWhen[$loop->index]))
                                <span data-mad-col-when x-show="_colVis(row, {{ $loop->index }})">
@endif
                                @if(! $_dfRead && $_dfCanEdit && $col->editable && $col->editType === 'switch')
                                {{-- Chave liga/desliga (fórum #297): alterna o valor da linha;
                                     grava com o formulário. 'true'/'false' vão como booleano. --}}
                                @php
                                    $_swOnJs  = json_encode(strtolower($col->editOn) === 'true' ? true : (strtolower($col->editOn) === 'false' ? false : $col->editOn));
                                    $_swOffJs = json_encode(strtolower($col->editOff) === 'false' ? false : (strtolower($col->editOff) === 'true' ? true : $col->editOff));
                                    $_swOnLc  = json_encode(strtolower($col->editOn));
                                    $_swOffLc = json_encode(strtolower($col->editOff));
                                @endphp
                                <label class="mad-toggle mad-toggle--sm mad-dg-switch" data-mad-no-row-click>
                                    <input type="checkbox" data-mad-df-switch aria-label="{{ trim(strip_tags((string) $col->label)) }}"
                                           :checked="(v => { if (v === true) return true; if (v === false || v === null || v === undefined || v === '') return false; const s = String(v).trim().toLowerCase(); if (s === {{ $_swOnLc }}) return true; if (s === {{ $_swOffLc }}) return false; return ['1','true','t','on','sim','s','yes','y'].includes(s); })({!! $_cv !!})"
                                           @change="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $_ck) !!}] = $event.target.checked ? {{ $_swOnJs }} : {{ $_swOffJs }}">
                                    <span class="mad-toggle-track"></span>
                                </label>
                                @elseif(! $_dfRead && $_dfCanEdit && $col->editable && $col->editMode === 'inline')
                                {{-- Inline edit: campo sempre visível --}}
                                @if($col->editType === 'money')
                                <input type="text" inputmode="decimal" class="mad-input mad-dg-inline-input"
                                       :value="madNumFmt({!! $_cv !!} || 0, {{ $col->editDecimals }})"
                                       @focus="madSelectOnFocus($event)"
                                       @blur="let v=madNumParse($event.target.value);$event.target.value=madNumFmt(v,{{ $col->editDecimals }});row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $_ck) !!}]=v"
                                       style="text-align:{{ $col->align }};">
                                @elseif($col->editType === 'number')
                                <input type="number" class="mad-input mad-dg-inline-input"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $_ck) !!}]"
                                       step="{{ $col->editDecimals > 0 ? '0.'.str_repeat('0', $col->editDecimals - 1).'1' : '1' }}"
                                       style="text-align:{{ $col->align }};">
                                @else
                                <input type="text" class="mad-input mad-dg-inline-input"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $_ck) !!}]"
                                       style="text-align:{{ $col->align }};">
                                @endif
                                @elseif($_cSrvFmt)
                                {{-- Transform callable / token de mídia: HTML pronto do
                                     servidor (renderValue já escapou o que não é html).
                                     Linha do navegador não tem `__fmt` → span cru ao lado. --}}
                                <span x-html="{!! $_cHasFmt !!} ? row.__fmt[{!! $_cFmtKey !!}] : ''"
                                      x-show="!!{!! $_cHasFmt !!}"></span>
@if($col->isHtml && !$col->hasTransform)
                                {{-- Coluna html antes da resposta: só o texto, sem as tags. --}}
                                <span x-text="(v => v == null ? '' : new DOMParser().parseFromString(String(v), 'text/html').body.textContent)({!! $_cv !!})" x-show="!{!! $_cHasFmt !!}"></span>
@else
                                <span x-text="{!! $_cv !!}" x-show="!{!! $_cHasFmt !!}"></span>
@endif
                                @elseif($col->isBadge && !empty($col->badgeMap))
                                @php
                                    // O rótulo do mapa pode ter formatação; o valor da linha é sempre texto.
                                    $badgeJson = json_encode(array_map(
                                        static fn ($e) => is_string($e) && str_contains($e, '<') ? \Mad\Util\MadHtmlSanitizer::sanitize(\Mad\Util\MadHtmlSanitizer::escapeLooseLt($e)) : $e,
                                        $col->badgeMap
                                    ));
                                @endphp
                                <span x-html="(() => {
                                    let raw = {!! $_cv !!};
                                    let v = raw === true ? '1' : (raw === false ? '0' : (raw == null ? '' : String(raw)));
                                    let map = {{ $badgeJson }};
                                    let lv = v.trim().toLowerCase();
                                    let alias = ['1','t','true'].includes(lv) ? ['1','true'] : (['0','f','false'].includes(lv) ? ['0','false'] : []);
                                    let entry = map[v] ?? map[alias[0]] ?? map[alias[1]];
                                    let el = document.createElement('span');
                                    el.textContent = v;
                                    if (!entry) return el.innerHTML;
                                    let variant = 'secondary';
                                    if (typeof entry === 'string' && entry.includes(':')) {
                                        let parts = entry.split(':'); variant = parts[0]; if (parts[1]) el.innerHTML = parts[1];
                                    } else if (typeof entry === 'string') { variant = entry; }
                                    el.className = 'mad-badge mad-badge-' + variant;
                                    return el.outerHTML;
                                })()"></span>
                                @elseif($_cMoney !== null)
                                {{-- Coluna sem formato, campo <mad-money-field>: o prefixo dele (fórum #570). --}}
                                <span x-text="{!! $_dfMoneyJs($_cMoney, $_cv . ' || 0') !!}"></span>
                                @elseif($col->isMoney)
                                <span x-text="{!! \Mad\View\PhpLiteral::jsInAttr($col->moneyPrefix . ' ') !!} + madNumFmt({!! $_cv !!} || 0, {{ (int) ($_cDec ?? $col->moneyDecimals) }})"></span>
                                @elseif($col->isNumber)
                                {{-- attr `num=`/`number=` — faltava aqui e caía no valor cru --}}
                                <span x-text="madNumFmt({!! $_cv !!} || 0, {{ (int) ($_cDec ?? $col->numberDecimals) }})"></span>
                                @elseif($_cDateFmt !== null)
                                {{-- Campo de data do detalhe sem formato na coluna: o formato do campo (fórum #334). --}}
                                <span x-text="{!! \Mad\Grid\GridRenderHelpers::dateFormatJs($_cDateFmt, $_cv, $_cDateFmt) !!}"></span>
                                @elseif($_cNumDec !== null)
                                {{-- Campo numérico do detalhe sem formato na coluna: mesma casa do campo (fórum #291 r5). --}}
                                <span x-text="madNumFmt({!! $_cv !!} || 0, {{ (int) $_cNumDec }})"></span>
                                @elseif($col->isDate && $col->dateFormat)
                                {{-- Formato da coluna (H:i, l, d/m/Y…), igual à listagem; hora
                                     pura vale (fórum #294). Antes: sempre a data do navegador,
                                     "Invalid Date" na hora e o dia anterior a oeste de Greenwich. --}}
                                <span x-text="{!! \Mad\Grid\GridRenderHelpers::dateFormatJs($col->dateFormat, $_cv, $_cInFmt) !!}"></span>
                                @elseif($_cFmtJs !== '')
                                {{-- Token built-in do formatter-select (money/cpf/date-long/…):
                                     gêmeo JS do ValueFormatter, emitido inline. FALLBACK de
                                     propósito — os attrs de render-type acima vencem, igual
                                     ao GridColumn::renderValue. --}}
                                <span x-text="{!! $_cFmtJs !!}"></span>
                                @else
                                <span x-text="{!! $_cv !!}"></span>
                                @endif
@if(isset($_dfColWhen[$loop->index]))
                                </span>
@endif
                            </td>
                            @endforeach
@if($actionSide === 'right' && $_dfShowActions)
@php echo $_dfActionsCell; @endphp
@endif
                        </tr>
                    </template>
                </tbody>

                {{-- Empty state --}}
                <tbody x-show="rows.length === 0">
                    <tr>
                        <td colspan="{{ count(array_filter($_dfShowCol)) + ($_dfShowActions ? 1 : 0) }}" class="mad-dg-cell" style="text-align:center;padding:24px;color:var(--mad-muted-fg);">
                            <i data-lucide="inbox" style="width:24px;height:24px;margin-bottom:8px;opacity:.5;"></i>
                            <div>{{ mad_t('mad.ui.no_items_added') }}</div>
                        </td>
                    </tr>
                </tbody>

                {{-- Totals --}}
                @if($hasTotals)
                <tfoot class="mad-dg-foot" x-show="rows.length > 0">
                    <tr>
@if($actionSide === 'left' && $_dfShowActions)
                        <td></td>
@endif
                        @foreach($columns as $_dfColIdx => $col)
@continue(!$_dfShowCol[$_dfColIdx])
                        @php
                            // Agregado calculado no cliente por `_agg()` (madDetailForm) —
                            // as mesmas cinco funções da grid (computeTotals). O total é
                            // formatado com a MESMA precedência da célula (renderValue:
                            // money → number → transform built-in → número pt-BR):
                            // `transform="money" total="sum"` mostrava 9.990,00 na linha
                            // e 9.990 no rodapé, porque aqui só `money=` era conhecido e
                            // o resto caía num toLocaleString sem casas decimais.
                            //
                            // `total-formula` (fórum #199) vence o `total`: a conta sai
                            // das SOMAS dos campos — `{ctb} / {total} * 100` dá a
                            // contribuição da lista inteira, que somar ou tirar a média
                            // dos percentuais das linhas não dá. Mesmo formatador.
                            $_cv  = \Mad\Grid\GridRenderHelpers::rowValueJs($col->field, 'r');
                            $_hasFormula = $col->totalFormula !== '';
                            $_agg = $_hasFormula
                                ? '_aggFormula(' . (int) $_dfColIdx . ')'
                                : "_agg('{$col->totalFunc}', r => {$_cv})";
                            if (! $_hasFormula && $col->totalFunc === 'count') {
                                $_tot = 'rows.length';               // contagem: sem máscara de dinheiro
                            } elseif (! $_hasFormula && ! in_array($col->totalFunc, ['sum', 'avg', 'min', 'max'], true)) {
                                $_tot = '';
                            } elseif (($_tMoney = $_dfInheritMoney($col)) !== null) {
                                $_tot = $_dfMoneyJs($_tMoney, $_agg);   // dinheiro do campo (fórum #570)
                            } elseif ($col->isMoney) {
                                $_tot = \Mad\View\PhpLiteral::jsInAttr(html_entity_decode($col->moneyPrefix . ' ', ENT_QUOTES | ENT_HTML5, 'UTF-8')) . " + madNumFmt({$_agg}, " . (int) ($_dfInheritDec($col) ?? $col->moneyDecimals) . ')';
                            } elseif ($col->isNumber) {
                                $_tot = "madNumFmt({$_agg}, " . (int) ($_dfInheritDec($col) ?? $col->numberDecimals) . ')';
                            } elseif ($col->builtinFormat !== '') {
                                $_tot = \Mad\Grid\GridRenderHelpers::builtinFormatJs($col->builtinFormat, $_agg, $_dfInheritDec($col));
                            } else {
                                $_tot = "madNumFmt({$_agg}, 2)";
                            }
                        @endphp
                        <td class="mad-dg-cell{{ $_dfColCls($_dfColIdx) }}" style="text-align:{{ $col->align }};font-weight:600;">
                            @if($_tot !== '')
                            <span x-text="{!! $_tot !!}"></span>
                            @endif
                        </td>
                        @endforeach
@if($actionSide === 'right' && $_dfShowActions)
                        <td></td>
@endif
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>

        {{-- Paginação client-side --}}
        <template x-if="perPage > 0 && totalPages > 1">
            <div class="mad-df-pagination">
                <button type="button" class="mad-btn mad-btn-ghost mad-btn-sm" aria-label="{{ mad_t('mad.ui.pagination_prev') }}" title="{{ mad_t('mad.ui.pagination_prev') }}" :disabled="page <= 1" @click="goToPage(page - 1)">
                    <i data-lucide="chevron-left" style="width:14px;height:14px;"></i>
                </button>
                <span class="mad-df-page-info" x-text="page + ' / ' + totalPages"></span>
                <button type="button" class="mad-btn mad-btn-ghost mad-btn-sm" aria-label="{{ mad_t('mad.ui.pagination_next') }}" title="{{ mad_t('mad.ui.pagination_next') }}" :disabled="page >= totalPages" @click="goToPage(page + 1)">
                    <i data-lucide="chevron-right" style="width:14px;height:14px;"></i>
                </button>
            </div>
        </template>
    </div>

</div>
