@php
    // ── Props (BladeOne nao suporta props nativamente) ────────────────────────
    $name      = $name      ?? 'field_list';
    $columns   = $columns   ?? [];          // FieldListColumn[]
    $actions   = $actions   ?? [];          // FieldListAction[]
    $rows      = $rows      ?? [];          // rows existentes (DB / vazio)
    $addable   = !empty($addable);
    $removable = !empty($removable);
    $sortable  = !empty($sortable);
    // Lista inteira só leitura (fw#415): `disabled` / `readonly` da tag, ou o
    // `$this->form->disable('itens')` / `readonly('itens')` da tela. As linhas
    // seguiam editáveis, com adicionar e remover, num formulário travado.
    $_flLocked = !empty($disabled ?? false) || !empty($readonly ?? false)
        || (($name ?? '') !== '' && (\Mad\Component\MadRenderContext::isDisabled((string) $name)
            || \Mad\Component\MadRenderContext::isReadonly((string) $name)));
    if ($_flLocked) {
        $addable = $removable = $sortable = false;
        $columns = array_map(static function ($c) {
            if (!$c instanceof \Mad\Form\FieldListColumn) {
                return $c;
            }
            $c = clone $c;
            $c->disabled = true;

            return $c;
        }, $columns);
    }
    $maxRows   = (int)($maxRows  ?? 0);
    $label     = $label     ?? '';
    $hint      = $hint      ?? '';
    $error     = $error     ?? '';
    $addLabel   = $addLabel   ?? mad_t('mad.ui.add_row');
    $class      = $class      ?? '';
    $model      = $model      ?? '';
    $foreignKey = $foreignKey ?? '';
    $database   = $database   ?? '';
    $onAdd      = $onAdd      ?? '';
    $onRemove   = $onRemove   ?? '';
    $onTotalize = $onTotalize ?? '';
    // Altura da lista: a caixa (.mad-fl-h) para nessa altura e as linhas rolam
    // por dentro; cabeçalho em cima e totais/"Adicionar linha" embaixo ficam
    // parados (CSS). Medida validada como a do Detail Form e do Checklist;
    // vazia ou inválida = sem limite, e a lista sai como antes, byte a byte.
    $_flH       = \Mad\Support\CssUnits::length((string) ($height ?? ''));

    // F5: filtro extra removido (builder-native); detail sempre por FK.
    $_flCritToken = '';

    // ── Lista de itens da LINHA de um detalhe (fw#251) ───────────────────────
    // Desenhada dentro do <mad-detail-fields>, com model + foreign-key: os itens
    // são da linha que o editor abre, não do registro da tela. Ela não carrega
    // nem grava sozinha — as linhas viajam dentro da linha do detalhe (mad-ui.js,
    // madDetailForm) e o Salvar as grava com a linha (MadForm::_saveNestedLists).
    $_flNested = '';
    if ($model && $foreignKey && ($_flScope = \Mad\Component\MadRenderContext::getForm()?->detailEditorScope())) {
        $_flNested       = (string) $_flScope;
        $_flNestedModel  = (string) $model;
        $_flNestedFk     = (string) $foreignKey;
        $model = $foreignKey = '';
        $rows  = [];
    }
    unset($_flScope);

    // ── Colunas com caminho de relacionamento (`{cidade->estado->pais->nome}`) ──
    // Não existem no toArray() da linha: só resolvem percorrendo as relações do
    // registro filho. Mesmo mecanismo do <mad-grid>/<mad-data-table>.
    $_flRenderFields = \Mad\Grid\GridRenderHelpers::detectRenderFields($columns);

    // ── Auto-load: se model+fk declarados e rows vazias, carrega do banco ─
    $_flGivenRows = !empty($rows);
    if ($model && $foreignKey && empty($rows)) {
        $_form = \Mad\Component\MadRenderContext::getForm();
        if ($_form) {
            $rows = $_form->autoLoadDetailRows($name, $model, $foreignKey, $database, $_flRenderFields);
        }
        unset($_form);
    }

    // ── Separa colunas visíveis das hidden ────────────────────────────────────
    $visibleCols = array_values(array_filter($columns, fn($c) => $c->type !== 'hidden'));
    $hiddenCols  = array_values(array_filter($columns, fn($c) => $c->type === 'hidden'));
    $hasSum      = !empty(array_filter($visibleCols, fn($c) => $c->doSum || $c->doCount));
    $computedCols = array_filter($columns, fn($c) => !empty($c->compute));

    // ── CSS Grid template (ex: '30% 30% 1fr 48px') ───────────────────────────
    // Cada coluna visível contribui com sua largura (ou '1fr' se vazia)
    // + coluna de ações customizadas (N*32 + 8px) quando $actions não vazio
    // + coluna de remover fixa (48px) quando removable=true
    //
    // A largura passa por cssTrack() e NÃO vai crua: `width="140"` (px implícito,
    // o contrato documentado) sem unidade é track inválido, e track inválido
    // invalida a declaração INTEIRA — o grid colapsa numa coluna e a lista toda
    // empilha. Normalizar aqui, em render, cobre os três caminhos de autoria de
    // uma vez: tag compilada, chain fluente e `:width="$x"` bind.
    //
    // Coluna sem width: `minmax(7.5rem, 1fr)`, não `1fr` cru. Com muitas colunas
    // de largura fixa o `1fr` sobrava com 0px (a coluna Nome sumia); com o piso
    // o cabeçalho transborda e a lista rola sozinha (_flFit do madFieldList).
    $__flTemplate = function (array $skip = []) use ($visibleCols, $sortable, $actions, $removable) {
        $parts = [];
        if ($sortable) $parts[] = '24px'; // espaço para o handle
        foreach ($visibleCols as $_i => $_c) {
            if (isset($skip[$_i])) continue;
            // Data/Hora (#340): piso de 9rem; em 7.5rem "16/11/2026 14:30" corta.
            $parts[] = trim((string) $_c->width) === ''
                ? ($_c->type === 'datetime' ? 'minmax(9rem, 1fr)' : 'minmax(7.5rem, 1fr)')
                : \Mad\Form\FieldListColumn::cssTrack($_c->width);
        }
        if (!empty($actions)) $parts[] = ((count($actions) * 32) + 8) . 'px';
        if ($removable) $parts[] = '48px';

        return implode(' ', $parts);
    };
    $gridTemplate = $__flTemplate();

    // ── Bandas de grupo (<mad-field-list-group label="...">) ─────────────────
    // Derivadas de $visibleCols, NÃO de um array paralelo montado no compilador:
    // visibilidade é `type !== 'hidden'` avaliado AQUI, em render (e `type` aceita
    // bind PHP), então contar o span neste laço é a única forma de ele bater com
    // $gridTemplate. Span errado desalinha TODAS as bandas seguintes.
    $groupBands = [];
    $hasGroups  = false;
    foreach ($visibleCols as $_gi => $_gc) {
        $_k    = $_gc->groupKey !== '' ? $_gc->groupKey : $_gc->group;
        $_last = $groupBands ? array_key_last($groupBands) : null;
        if ($_last !== null && $groupBands[$_last]['key'] === $_k) {
            $groupBands[$_last]['span']++;
            $groupBands[$_last]['cols'][] = $_gi;
        } else {
            $groupBands[] = ['key' => $_k, 'label' => $_gc->group, 'span' => 1, 'cols' => [$_gi]];
        }
        if ($_gc->group !== '') $hasGroups = true;
    }
    if (!$hasGroups) $groupBands = [];   // custo zero nas páginas existentes

    // ── hide-below por coluna (<mad-field-list-column hide-below="900">) ─────
    // Como o do <mad-col>: a coluna some em telas mais estreitas que N px. A
    // grade tem um template por faixa (as colunas que somem saem dele, senão as
    // da direita andam uma casa) e as bandas de grupo encolhem junto. Um @media
    // por limite, do maior para o menor: o menor vem depois e esconde mais.
    // Dentro do cartão do celular a célula também some (mesma régua). O valor
    // continua indo no POST: a célula só não aparece.
    $__flUid  = '';
    $__flHbCss = '';
    $__flHbs  = array_values(array_unique(array_filter(array_map(fn ($c) => (int) $c->hideBelow, $visibleCols))));
    if ($__flHbs) {
        rsort($__flHbs);
        $__flUid = 'fl' . bin2hex(random_bytes(5));
        $__r = '[data-mad-fl-uid="' . $__flUid . '"]';
        foreach ($__flHbs as $__t) {
            $__skip = [];
            foreach ($visibleCols as $_hi => $_hc) {
                if ((int) $_hc->hideBelow >= $__t) $__skip[$_hi] = true;
            }
            $__cells = [];
            foreach (array_keys($__skip) as $_hi) {
                $__cells[] = "{$__r} > .mad-fl-header > .mad-fl-c{$_hi}, {$__r} > .mad-fl-body > .mad-fl-row > .mad-fl-c{$_hi}, {$__r} > .mad-fl-totals > .mad-fl-c{$_hi}";
            }
            $__css = "{$__r} > .mad-fl-header, {$__r} > .mad-fl-body > .mad-fl-row, {$__r} > .mad-fl-totals, {$__r} > .mad-fl-group-band"
                . '{grid-template-columns:' . $__flTemplate($__skip) . ' !important}'
                . implode(',', $__cells) . '{display:none !important}';
            foreach ($groupBands as $_bi => $_band) {
                $_n   = count(array_filter($_band['cols'], fn ($i) => !isset($__skip[$i])));
                $_nth = $_bi + 1 + ($sortable ? 1 : 0);
                $__css .= "{$__r} > .mad-fl-group-band > .mad-fl-group-cell:nth-child({$_nth})"
                    . ($_n > 0 ? "{grid-column:span {$_n} !important}" : '{display:none !important}');
            }
            $__flHbCss .= '@media (max-width:' . ($__t - 0.02) . 'px){' . $__css . '}';
        }
    }

    // ── Normaliza rows e monta JSON de config para o Alpine ──────────────────
    $initialRows = \Mad\Form\FieldListColumn::normalizeRows($rows);

    // Linhas entregues pelo código da tela (não pelo auto-load) num detail que
    // grava sozinho: o formulário anota que as mostrou — o Salvar só apaga a
    // linha que a tela mostrou e o usuário removeu.
    if ($_flGivenRows && $model && $foreignKey && ($_form = \Mad\Component\MadRenderContext::getForm())) {
        $_form->noteDetailRows($name, $model, $foreignKey, $initialRows);
    }
    unset($_form, $_flGivenRows);

    // Registra os campos do field-list para getFieldList() no MadForm.
    // colMeta leva o que o SAVE precisa saber da coluna (force-case/strip-mask):
    // no request de save as colunas não são re-renderizadas, então o metadado
    // viaja no token cifrado. Só colunas que declaram algo entram.
    $_flColMeta = [];
    foreach ($columns as $_mc) {
        // Caixa de marcar / chave liga-desliga: desmarcada grava '0' — a linha
        // nova nasce com '' e o boolean do banco volta como false (fw#375).
        if (in_array($_mc->type, ['checkbox', 'toggle'], true)) {
            $_flColMeta[$_mc->field] = ['bool' => true];
            continue;
        }
        // Numérica com `empty-as="null"`: a célula vazia chega '' do navegador e o
        // getFieldList() entrega null — "vazio = usar o padrão" (fw#584).
        if ($_mc->keepsEmpty()) {
            $_flColMeta[$_mc->field] = ['emptyNull' => true];
            continue;
        }
        // Hora (fórum #500): o Salvar grava HH:MM:SS, vazio vira null e hora que
        // não existe é recusada na linha (MadForm::guardRowTimes).
        if ($_mc->type === 'time') {
            $_flColMeta[$_mc->field] = ['time' => true];
            continue;
        }
        if (!$_mc->supportsTextPresentation()) {
            continue;
        }
        if ($_mc->forceCase === '' && !($_mc->stripMask && $_mc->mask !== '')) {
            continue;
        }
        $_flColMeta[$_mc->field] = [
            'mask'      => $_mc->mask,
            'stripMask' => $_mc->stripMask,
            'forceCase' => $_mc->forceCase,
        ];
    }
    if ($_flNested !== '') {
        // Da linha do detalhe: quem a conhece é o detalhe, não o formulário.
        $_flLabels = [];
        foreach ($columns as $_lc) {
            $_flLabels[(string) $_lc->field] = trim(strip_tags((string) $_lc->label));
        }
        // Colunas de arquivo da lista da linha: o Salvar só aceita o caminho
        // que o item já guardava (fw#536, a sobra da #533).
        $_flNestedFiles = [];
        foreach ($columns as $_lc) {
            if (in_array($_lc->type, ['file', 'multifile'], true)) {
                $_flNestedFiles[(string) $_lc->field] = $_lc->type === 'multifile' ? 'm' : 'f';
            }
        }
        \Mad\Component\MadRenderContext::getForm()?->declareNestedList(
            $_flNested, $name, $_flNestedModel, $_flNestedFk,
            array_map(fn($c) => (string) $c->field, $columns), $_flColMeta, $_flLabels, trim(strip_tags((string) $label)),
            $_flNestedFiles
        );
        unset($_flLabels, $_lc, $_flNestedFiles);
    } else {
        \Mad\Form\MadFormRegistry::registerFieldList($name, array_map(fn($c) => $c->field, $columns), $model, $foreignKey, $database, $_flColMeta);
    }

    // Colunas da linha que a grade não mostra: o formulário anota como estavam
    // no banco — o Salvar não regrava a que ninguém mexeu. Na lista gravada à
    // mão (sem model na tag) a base vem do loadDetailRows() da tela.
    if ($_flNested === '' && ($_form = \Mad\Component\MadRenderContext::getForm())) {
        $_form->noteDetailColumns($name, (string) $model, (string) $foreignKey, $initialRows);
        // Colunas em que o usuário DIGITA (fora as só de leitura, desabilitadas,
        // calculadas e ocultas): a que não for coluna da tabela e tiver valor é
        // avisada no Salvar, em vez de descartada em silêncio.
        $_flTyped = [];
        foreach ($columns as $_tc) {
            if ($_tc->type !== 'hidden' && !$_tc->readonly && !$_tc->disabled
                && $_tc->compute === '' && $_tc->readonlyWhen === '' && $_tc->disabledWhen === '') {
                $_flTyped[(string) $_tc->field] = (string) $_tc->label;
            }
        }
        $_form->detailTypedColumns($name, $_flTyped, (string) $label);
        unset($_flTyped, $_tc);
    }
    unset($_form);

    // Colunas de arquivo (file/multifile/files) → auto-save por-linha via $form->save()
    $_flFileCols = [];
    foreach ($columns as $_fc) {
        if (in_array($_fc->type, ['file', 'multifile'], true)) {
            $_flFileCols[$_fc->field] = [
                'storage'    => $_fc->storage ?: 'disk',
                'folder'     => $_fc->folder ?: 'uploads',
                'fileName'   => $_fc->fileName ?: 'prefix',
                'nameColumn' => $_fc->nameColumn ?: '',
                'multi'      => $_fc->type === 'multifile',
            ];
            // multifile no disco: a célula manda a lista do que mantém e o
            // Salvar reconcilia pela coluna (fw#162; ver MadForm::_rowMultiFiles).
            if ($_fc->type === 'multifile' && ($_fc->storage ?: 'disk') === 'disk') {
                $_flFileCols[$_fc->field]['kind'] = 'multifile';
            }
        } elseif ($_fc->type === 'files' && $_fc->model && $_fc->foreignKey && $_fc->pathColumn) {
            // modal multi-arquivo → tabela NETO (1 linha por arquivo, disk ou db)
            $_flFileCols[$_fc->field] = [
                'kind'       => 'grandchild',
                'storage'    => $_fc->storage ?: 'disk',
                'folder'     => $_fc->folder ?: 'uploads',
                'fileName'   => $_fc->fileName ?: 'prefix',
                'model'      => $_fc->model,
                'foreignKey' => $_fc->foreignKey,
                'pathColumn' => $_fc->pathColumn,
                'nameColumn' => $_fc->nameColumn ?: '',
                'database'   => $_fc->database ?: $database,
            ];
        } else {
            continue;
        }
        // Tamanho máximo da coluna (`max-size`, em KB): o Salvar confere cada
        // arquivo das células (MadUploadRules::check) — antes só o navegador.
        // Entra na impressão das colunas que o estado da tela guarda: o
        // formulário recebido sem o limite não grava as linhas.
        if ((int) $_fc->maxSize > 0) {
            $_flFileCols[$_fc->field]['maxBytes'] = (int) $_fc->maxSize * 1024;
        }
        // Tipos aceitos da coluna (`accept`): mesma conferência no Salvar —
        // antes só filtravam a janela de escolha do navegador.
        if (trim((string) $_fc->accept) !== '') {
            $_flFileCols[$_fc->field]['accept'] = trim((string) $_fc->accept);
        }
    }
    // Sempre, mesmo sem coluna de arquivo: o formulário da tela anota como a
    // lista trata os arquivos das linhas, e o Salvar só aceita essa descrição.
    if ($_flNested === '') {
        \Mad\Form\MadFormRegistry::registerDetailFileColumns($name, $_flFileCols);
    }

    // type='files': injeta os netos já gravados em cada linha (edição) p/ o modal exibir.
    // Chave '__flfiles_<campo>' (prefixo __ → ignorada no save do item).
    $_filesCols = array_values(array_filter(
        $columns,
        fn ($c) => $c->type === 'files' && $c->model && $c->foreignKey && $c->pathColumn
    ));
    if ($_filesCols && !empty($initialRows)) {
        // O formulário guarda, por célula, os arquivos que ela está mostrando:
        // o Salvar só apaga o arquivo que consta lá e que o usuário tirou
        // (ver MadForm::noteCellFiles / _persistGrandchildFiles).
        $_flForm = \Mad\Component\MadRenderContext::getForm();
        // Chave da LINHA: a do Model do detalhe — nem toda tabela se chama `id`,
        // e com a chave errada a célula abria sempre vazia.
        $_flRowPk = 'id';
        if ($model) {
            try {
                $_flRowCls = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                $_flRowPk  = (new $_flRowCls())->getKeyName() ?: 'id';
            } catch (\Throwable $e) {
                // model que não resolve: fica o `id` de sempre
            }
        }
        foreach ($initialRows as $_ri => $_r) {
            $_rid = $_r[$_flRowPk] ?? null;
            // Linha nova que este formulário já gravou: a tela ainda a mostra sem
            // a chave (o navegador não fica sabendo a que o banco deu), e num
            // redesenho completo a célula abria vazia — o Salvar seguinte apagava
            // os arquivos dela como "removidos". A chave vem do formulário.
            if (!$_rid && $_flForm) {
                $_rid = $_flForm->knownRowKey($name, (string) ($_r['__id'] ?? ''));
            }
            foreach ($_filesCols as $_fc) {
                $_attr = '__flfiles_' . $_fc->field;
                $list  = [];
                $_isDb = (($_fc->storage ?: 'disk') === 'db');
                if ($_rid) {
                    try {
                        $_q = ($_fc->model)::where($_fc->foreignKey, $_rid);
                        // Mesma regra do Salvar: a coluna `storage` só discrimina
                        // quando o Model do neto a tem. Filtrar sempre fazia a
                        // leitura FALHAR em toda tabela neta sem essa coluna.
                        $_gcModel = $_fc->model;
                        if (in_array('storage', (new $_gcModel())->getFillable(), true)) {
                            $_q->where('storage', $_fc->storage ?: 'disk');
                        }
                        foreach ($_q->get() as $_gf) {
                            $_p  = (string) ($_gf->{$_fc->pathColumn} ?? '');
                            $_nm = $_fc->nameColumn ? (string) ($_gf->{$_fc->nameColumn} ?? '') : '';
                            $_nm = $_nm !== '' ? $_nm : ($_isDb ? ('arquivo_' . $_gf->id) : basename($_p));
                            $list[] = [
                                'id'   => (int) $_gf->id,
                                'name' => $_nm,
                                // chave de "manter" no reconcile do save: db→id, disk→path
                                'key'  => $_isDb ? ('id:' . $_gf->id) : $_p,
                                // download: disk via mad.download (path), db via mad.blob (base64)
                                'url'  => $_isDb
                                    ? mad_blob_url($_fc->model, (int) $_gf->id, $_fc->pathColumn, $_nm)
                                    : mad_download_url($_p, $_nm, $_gf), // dono: a linha neta (fw#713)
                            ];
                        }
                        $_flForm?->noteCellFiles($name, $_fc->field, $_rid, array_column($list, 'key'));
                    } catch (\Throwable $e) {
                        // Tabela neta ausente / sem conexão: a célula abre SEM os
                        // arquivos. Não é inofensivo — "nenhum arquivo mantido" no
                        // Salvar seguinte apagava todos os arquivos da linha, da
                        // tabela e do disco. O formulário anota que esta célula não
                        // mostrou nada, e o Salvar não apaga o que ela não mostrou.
                        $list = [];
                        $_flForm?->noteCellFiles($name, $_fc->field, $_rid, null);
                        error_log('[mad-field-list] falha ao carregar os arquivos de "' . $name . '.' . $_fc->field
                            . '" (model=' . $_fc->model . ', fk=' . $_fc->foreignKey . ', linha=' . $_rid
                            . ') — a célula abre vazia e o Salvar NAO vai apagar arquivos: ' . $e->getMessage());
                    }
                }
                $initialRows[$_ri][$_attr] = $list;
            }
        }
        unset($_flForm, $_flRowPk, $_flRowCls, $_gcModel);
    }

    // type='multifile' no disco: os caminhos moram na coluna da PRÓPRIA linha,
    // por vírgula. A célula recebe os arquivos gravados em `__flfiles_<campo>`
    // (o formato da célula Arquivos) e devolve no Salvar os que o usuário
    // manteve; o formulário anota o que cada célula mostrou — o Salvar só tira
    // da coluna o arquivo que a célula mostrou e o usuário removeu, e acrescenta
    // os novos (fw#162; ver MadForm::_rowMultiFiles). Linha que voltou do
    // navegador (redesenho) já traz a lista: a célula segue com o que tem, e o
    // que ela mostrou ao abrir continua valendo.
    $_multiCols = array_values(array_filter(
        $columns,
        fn ($c) => $c->type === 'multifile' && ($c->storage ?: 'disk') === 'disk'
    ));
    if ($_multiCols && !empty($initialRows)) {
        $_flForm  = \Mad\Component\MadRenderContext::getForm();
        $_flRowPk = 'id';
        if ($model) {
            try {
                $_flRowCls = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                $_flRowPk  = (new $_flRowCls())->getKeyName() ?: 'id';
            } catch (\Throwable $e) {
                // model que não resolve: fica o `id` de sempre
            }
        }
        foreach ($initialRows as $_ri => $_r) {
            $_rid = $_r[$_flRowPk] ?? null;
            if (!$_rid && $_flForm) {
                $_rid = $_flForm->knownRowKey($name, (string) ($_r['__id'] ?? ''));
            }
            foreach ($_multiCols as $_fc) {
                $_attr = '__flfiles_' . $_fc->field;
                if (is_array($_r[$_attr] ?? null)) {
                    continue;
                }
                $_paths = [];
                foreach (explode(',', is_scalar($_r[$_fc->field] ?? null) ? (string) $_r[$_fc->field] : '') as $_p) {
                    $_p = trim($_p);
                    if ($_p !== '' && !in_array($_p, $_paths, true)) {
                        $_paths[] = $_p;
                    }
                }
                $list = [];
                foreach ($_paths as $_p) {
                    $_nm = basename($_p);
                    $_nm = preg_match('/^[a-f0-9]{13,16}_(.+)$/i', $_nm, $_m) ? $_m[1] : $_nm;
                    $list[] = ['key' => $_p, 'name' => $_nm, 'url' => mad_download_url($_p, $_nm)];
                }
                if ($_rid) {
                    $_flForm?->noteCellFiles($name, $_fc->field, $_rid, $_paths);
                }
                $initialRows[$_ri][$_attr] = $list;
            }
        }
        unset($_flForm, $_flRowPk, $_flRowCls, $_paths, $_p, $_nm, $_m);
    }

    // Registra variáveis de autocomplete no VarRegistry para auto-bind
    foreach ($columns as $_col) {
        if ($_col->attrs && preg_match('/data-mad-autocomplete="([^"]+)"/', $_col->attrs, $_m)) {
            \Mad\Registry\MadVarRegistry::register($_m[1], 'completion');
        }
    }

    // As linhas como vão para o navegador: o que voltar diferente nas colunas
    // que a lista não tem não é aceito (MadForm::takeRowsFromBrowser).
    if ($_flNested === '') {
        \Mad\Component\MadRenderContext::getForm()?->rowsRendered($name, $initialRows);
    }

    $cfgJson = json_encode([
        'columns'    => array_map(fn($c) => $c->toArray(), $columns),
        'actions'    => array_map(fn($a) => $a->toArray(), $actions),
        'rows'       => $initialRows,
        'maxRows'    => $maxRows,
        'addable'    => $addable,
        'removable'  => $removable,
        'sortable'   => $sortable,
        'onAdd'      => $onAdd,
        'onRemove'   => $onRemove,
        'onTotalize' => $onTotalize,
        'name'       => $name,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // ── Label obrigatório ─────────────────────────────────────────────────────
    $reqStar  = '';
    $hasReq   = !empty(array_filter($visibleCols, fn($c) => $c->required));
    $hasError = !empty($error);
@endphp

{{-- Lista da linha de um detalhe: ocupa a largura toda do editor (na grade de
     duas colunas do <mad-detail-fields> ela ficava espremida em uma). --}}
<div class="mad-field {{ $class }}"@if($_flNested !== '') style="grid-column: 1 / -1;"@endif>

    {{-- Label e hint --------------------------------------------------------- --}}
    @if($label)
        <span class="mad-label">{{ $label }}</span>
    @endif

    {{-- Consulta sem formulário (fórum #625): a lista não carrega nem grava — a tela avisa. --}}
    {!! \Mad\Form\ListWithoutForm::notice((string) $name) !!}

    {{-- Container principal do field-list ------------------------------------ --}}
    @if($__flHbCss !== '')
        <style>{!! $__flHbCss !!}</style>
    @endif
    <div class="mad-fl {{ $hasError ? 'mad-fl-has-error' : '' }}{{ $_flH !== '' ? ' mad-fl-h' : '' }}"
         data-mad-fl-name="{{ $name }}"
         @if($__flUid !== '') data-mad-fl-uid="{{ $__flUid }}" @endif
         @if($_flNested !== '') data-mad-fl-nested="{{ $_flNested }}" @endif
         x-data="madFieldList({{ $cfgJson }})"@if($_flH !== '') style="max-height:{{ $_flH }};"@endif
         @if($sortable) data-sortable="1" @endif>

        {{-- Token de escopo: sobrevive ao POST para o auto-save aplicar o mesmo filtro --}}
        @if($_flCritToken)
            <input type="hidden" name="__mad_fl_crit[{{ $name }}]" value="{{ $_flCritToken }}">
        @endif

        {{-- Header ----------------------------------------------------------- --}}
        @if(count($visibleCols) > 0)
        {{-- Banda de grupos: mesmo grid-template do header, span por run de
             colunas visíveis, e as MESMAS células de filler (sortable/actions/
             removable) — o alinhamento sai por construção. --}}
        @if($hasGroups)
        <div class="mad-fl-group-band" style="grid-template-columns:{{ $gridTemplate }}">
            @if($sortable)
                <div class="mad-fl-group-cell mad-fl-group-spacer"></div>
            @endif
            @foreach($groupBands as $_b)
                <div class="mad-fl-group-cell{{ $_b['label'] === '' ? ' mad-fl-group-spacer' : '' }}"
                     style="grid-column:span {{ $_b['span'] }};"
                     @if($_b['label'] !== '') title="{{ $_b['label'] }}" @endif>{{ $_b['label'] }}</div>
            @endforeach
            @if(!empty($actions))
                <div class="mad-fl-group-cell mad-fl-group-spacer"></div>
            @endif
            @if($removable)
                <div class="mad-fl-group-cell mad-fl-group-spacer"></div>
            @endif
        </div>
        @endif
        <div class="mad-fl-header" style="grid-template-columns:{{ $gridTemplate }}">
            @if($sortable)
                <div class="mad-fl-header-cell"></div>
            @endif
            @foreach($visibleCols as $col)
                <div class="mad-fl-header-cell mad-fl-c{{ $loop->index }}">
                    {{ $col->label }}
                    @if($col->required)
                        <span style="color:var(--mad-danger);margin-left:2px;">*</span>
                    @endif
                    @if($col->hint !== '')
                        {{-- title no WRAPPER, não no <i>: o lucide troca o <i> por
                             um <svg> e nem sempre copia os atributos. --}}
                        <span class="mad-fl-hint-icon" title="{{ $col->tipHtml !== '' ? \Mad\Support\MadTip::plain($col->tipHtml) : $col->hint }}"{!! \Mad\Support\MadTip::attr($col->tipHtml) !!}>
                            <i data-lucide="help-circle" style="width:12px;height:12px;"></i>
                        </span>
                    @endif
                </div>
            @endforeach
            @if(!empty($actions))
                <div class="mad-fl-actions-header"></div>
            @endif
            @if($removable)
                <div class="mad-fl-actions-header"></div>
            @endif
        </div>
        @endif

        {{-- Body: x-for (Alpine) + @foreach de colunas (Blade compile-time) -- --}}
        {{-- O @foreach compila PHP-time; o x-for repete o HTML gerado por linha --}}
        <div class="mad-fl-body" x-ref="body">

            {{-- Empty state -------------------------------------------------- --}}
            <div class="mad-fl-empty" x-show="rows.length === 0" x-cloak>
                <i data-lucide="inbox" style="width:18px;height:18px;flex-shrink:0;"></i>
                <span>{{ mad_t('mad.ui.no_items_added') }}</span>
            </div>

            @php $__flMasterDeps = []; @endphp
            <template x-for="(row, rowIndex) in rows" :key="row.__id">
                <div class="mad-fl-row" :data-row-id="row.__id"
                     x-init="$nextTick(() => { _madLucide(); if (typeof _madEnergizeFields === 'function') _madEnergizeFields($el); if (typeof _madFlApplyCachedOptions === 'function') _madFlApplyCachedOptions($el); })"
                     style="grid-template-columns:{{ $gridTemplate }}">

                    {{-- Hidden de rastreamento (__id por linha) --------------- --}}
                    <input type="hidden" name="__id[]" :value="row.__id">

                    {{-- Hidden columns --------------------------------------- --}}
                    @foreach($hiddenCols as $col)
                        <input type="hidden"
                               name="{{ $col->field }}[]"
                               x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!}]">
                    @endforeach

                    {{-- Computed columns (x-effect auto-calc) --------------- --}}
                    @foreach($computedCols as $cc)
                        @php $_computeJs = \Mad\Form\FieldListColumn::compileFormula($cc->compute, true); @endphp
                        <span x-effect="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $cc->field) !!}] = {{ $_computeJs }}" style="display:none"></span>
                    @endforeach

                    {{-- Drag handle (somente quando sortable) ---------------- --}}
                    @if($sortable)
                        <div class="mad-fl-handle" title="{{ mad_t('mad.ui.drag_to_reorder') }}">
                            <i data-lucide="grip-vertical" style="width:13px;height:13px;"></i>
                        </div>
                    @endif

                    {{-- Células visíveis (compiladas PHP-time, repetidas pelo x-for) --}}
                    @foreach($visibleCols as $col)
                    @php
                        $fld = $col->field;
                        // Cru: os atributos que o usam já escapam no echo do Blade — escapar
                        // aqui também mostrava `&quot;` na tela (fw#302).
                        $ph  = $col->placeholder;

                        // Condições por-row compiladas ({campo} → row['campo']).
                        $dw = $col->disabledWhen !== '' ? \Mad\Form\FieldListColumn::compileCondition($col->disabledWhen) : '';
                        $rw = $col->readonlyWhen !== '' ? \Mad\Form\FieldListColumn::compileCondition($col->readonlyWhen) : '';
                        $qw = $col->requiredWhen !== '' ? \Mad\Form\FieldListColumn::compileCondition($col->requiredWhen) : '';
                        $vw = $col->visibleWhen  !== '' ? \Mad\Form\FieldListColumn::compileCondition($col->visibleWhen)  : '';

                        // on-change: método PHP (data-mad-fl-change) vs expressão Alpine
                        // (@change). Guard único — antes duplicado no select e no fallback,
                        // e AUSENTE em money/numeric/discount (expr Alpine ia crua pro
                        // data-mad-fl-change e virava "nome de método" no servidor).
                        $ocIsMethod = $col->onChange !== ''
                            && preg_match('/^[a-zA-Z_]\w*(\([^)]*\))?$/', trim($col->onChange))
                            && !str_contains($col->onChange, '$')
                            && !str_contains($col->onChange, ' ');
                    @endphp
                    {{-- hint também na célula: no mobile (<=640px) o header e a
                         banda somem, e só o data-label sobrevive via ::before.
                         visible-when falso esconde o CONTEÚDO e a célula fica na
                         grade (.mad-fl-cell-off = visibility:hidden; no cartão do
                         celular, display:none). Com x-show (display:none) as
                         células da direita andavam uma casa (fw#316). --}}
                    <div class="mad-fl-cell mad-fl-c{{ $loop->index }}" data-label="{{ $col->label }}"
                         @if($col->hint !== '') title="{{ $col->tipHtml !== '' ? \Mad\Support\MadTip::plain($col->tipHtml) : $col->hint }}"{!! \Mad\Support\MadTip::attr($col->tipHtml) !!} @endif
                         @if($vw !== '') :class="{ 'mad-fl-cell-off': !({{ $vw }}) }" :aria-hidden="!({{ $vw }}) ? 'true' : null" @endif>

                        @if($col->type === 'select' || $col->type === 'dbcombo')
                        @php
                            // ── Camada 1: auto-resolve dbcombo com depends-on + where ──
                            $depToken = '';
                            if ($col->type === 'dbcombo' && $col->model) {
                                // F5: option-load 100% Query Builder (where= via applyWhereStringToQuery).
                                $__m  = class_exists($col->model) ? $col->model : \Mad\Form\ModelOptionsLoader::resolveModelClass($col->model);
                                $__cq = $__m::query();
                                \Mad\Form\FieldListColumn::applyWhereStringToQuery($__cq, (string) $col->where);
                                // :filters (fw#378): mesmo formato do <mad-dbcombo-field>.
                                if ($col->filters) {
                                    \Mad\Database\QuerySource::applyArrayFilters($__cq, $col->filters);
                                }

                                // depends-on="@campo" (fw#250): o pai é um campo do
                                // formulário PRINCIPAL, não uma coluna da linha. As
                                // opções saem filtradas pelo valor dele (o mesmo que o
                                // campo mostra: registro aberto ou o que foi digitado).
                                $__flMaster = \Mad\Form\FieldListColumn::masterDependsOn((string) $col->dependsOn);

                                $depValues = [];
                                if ($__flMaster !== '') {
                                    $__flMv = \Mad\Component\MadRenderContext::current()[$__flMaster] ?? null;
                                    if (is_scalar($__flMv) && (string) $__flMv !== '') {
                                        $depValues = [(string) $__flMv];
                                        $__cq->where($col->dependsColumn ?: $__flMaster, '=', $__flMv);
                                    }
                                    unset($__flMv);
                                } elseif ($col->dependsOn && !empty($initialRows)) {
                                    $depValues = array_unique(array_filter(array_column($initialRows, $col->dependsOn)));
                                    if ($depValues) {
                                        $filterCol = $col->dependsColumn ?: $col->dependsOn;
                                        $__cq->whereIn($filterCol, array_values($depValues));
                                    }
                                }

                                // Só carrega se: não tem dependsOn OU tem valores no campo pai
                                if (!$col->dependsOn || !empty($depValues)) {
                                    $col->options = \Mad\Form\ModelOptionsLoader::itemsFromQuery(
                                        $__cq,
                                        $col->keyField,
                                        $col->display,
                                        $col->orderBy ?: null,
                                        $col->orderDir
                                    );
                                }

                                // ── Camada 3: token criptografado para cascata AJAX ──────────
                                // Mesmo padrao do <mad-dbcombo-field>: o cliente nao manipula
                                // model/database/where — apenas recebe um token opaco. O
                                // servidor decripta em _autoLoadDependentOptions e aplica o
                                // where= do desenvolvedor no builder como base, somando o
                                // filtro da cascata por cima.
                                if ($col->dependsOn) {
                                    $depToken = \Mad\Http\MadStateCrypt::encryptFor('field-list-dep', [
                                        'database' => $col->database ?: (defined('MAIN_DATABASE') ? MAIN_DATABASE : 'business'),
                                        'model'    => $col->model,
                                        'key'      => $col->keyField,
                                        'display'  => $col->display,
                                        'order'    => $col->orderBy,
                                        'order_dir' => $col->orderDir,
                                        'column'   => $col->dependsColumn ?: ($__flMaster !== '' ? $__flMaster : $col->dependsOn),
                                        'where'    => $col->where,
                                    ] + ($col->filters ? ['filters' => $col->filters] : []));
                                    // A linha vive num <template x-for>: sem linhas não há
                                    // <select> no DOM para dizer ao navegador que a coluna
                                    // depende do campo do principal. O marcador sai fora do
                                    // template, depois das linhas.
                                    if ($__flMaster !== '') {
                                        $__flMasterDeps[] = ['field' => $__flMaster, 'target' => $fld, 'token' => $depToken];
                                    }
                                }

                                // :filters enxergam o estado da tela ($recordId): o
                                // formulário guarda o que a coluna desenhou para que,
                                // mudando (Salvar de registro novo), a resposta leve as
                                // opções e o token novos (fw#378). Coluna que depende de
                                // coluna irmã tem lista por linha: só o token vai.
                                if ($col->filters) {
                                    \Mad\Component\MadRenderContext::fieldListFilteredRendered(
                                        (string) $name,
                                        (string) $fld,
                                        $col->filters,
                                        ($col->dependsOn && $__flMaster === '') ? null : (array) $col->options,
                                        $depToken
                                    );
                                }
                            }

                            // ── Preenchimento de campos (<fill> da coluna, fórum #550) ──
                            // Mesmo serviço e mesmo token cifrado do <fill> do
                            // <mad-dbcombo-field>: o navegador manda só {token, valor}.
                            // O SQL do token é o da coluna (where= + :filters, sem o
                            // filtro de render do depends-on): um valor fora dele não
                            // devolve nada. Os destinos são colunas DA MESMA linha
                            // (mad-ui.js, _madAutoFill → _madFlApplyVal).
                            $__flAfToken = '';
                            if ($col->type === 'dbcombo' && $col->model && $col->autoFill) {
                                try {
                                    $__afq = $__m::query();
                                    \Mad\Form\FieldListColumn::applyWhereStringToQuery($__afq, (string) $col->where);
                                    if ($col->filters) {
                                        \Mad\Database\QuerySource::applyArrayFilters($__afq, $col->filters);
                                    }
                                    [$__afSql, $__afBindings] = \Mad\Database\QuerySource::compileSql($__afq);
                                    $__flAfToken = \Mad\Http\MadStateCrypt::encryptFor('auto-fill', [
                                        'database'       => $col->database ?: $__afq->getConnection()->getName(),
                                        'model'          => $col->model,
                                        'key'            => $col->keyField,
                                        'query_sql'      => $__afSql,
                                        'query_bindings' => $__afBindings,
                                        'fills'          => $col->autoFill,
                                    ]);
                                } catch (\Throwable $e) {
                                    @error_log('[mad-field-list] <fill> da coluna ' . $fld . ': ' . $e->getMessage());
                                    $__flAfToken = '';
                                }
                                unset($__afq, $__afSql, $__afBindings);
                            }

                            // Valor da linha que a lista de quem edita não mostra
                            // (cadastro de outra unidade, usuário que a pessoa não
                            // enxerga, registro inativo): a linha ganha a opção
                            // neutra da fw#169, selecionada, só enquanto aquele é o
                            // valor DELA (fw#198). Sem ela o combo abria em
                            // "Selecione..." com o valor escondido na linha. As
                            // opções são as mesmas para todas as linhas (o x-for
                            // repete este HTML): a condição do x-if é o valor de
                            // cada linha contra os valores fora da lista que as
                            // linhas entregues têm — linha nova ou que trocou para
                            // um item da lista não a vê.
                            $__flOutCond = '';
                            if ($col->type === 'dbcombo') {
                                $__flOut = [];
                                foreach ($initialRows as $__flRow) {
                                    $__flV = $__flRow[$fld] ?? null;
                                    if (\Mad\Form\OutsideOption::applies($__flV, (array) $col->options)) {
                                        $__flOut[(string) $__flV] = true;
                                    }
                                }
                                if ($__flOut) {
                                    $__flOutCond = json_encode(array_map('strval', array_keys($__flOut)))
                                        . ".includes(String(row['{$fld}'] ?? ''))";
                                }
                                unset($__flOut, $__flRow, $__flV);
                            }
                        @endphp
                            {{-- readonly / readonly-when: mesma classe do <mad-select-field>
                                 (.mad-readonly-select). O MAD Select a lê na hora e não
                                 abre; o valor continua no POST — disabled o tiraria (fw#472). --}}
                            <select class="mad-input-sm{{ $col->readonly ? ' mad-readonly-select' : '' }}"
                                    name="{{ $fld }}[]"
                                    x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                    data-mad-select
                                    @if($col->readonly) aria-readonly="true" @endif
                                    @if($rw !== '') :class="{ 'mad-readonly-select': !!({{ $rw }}) }" :aria-readonly="({{ $rw }}) ? 'true' : null" @endif
                                    @if($col->required)  required  @endif
                                    @if($col->disabled)  disabled  @endif
                                    @if($dw !== '') :disabled="{{ $dw }}" @endif
                                    @if($qw !== '') :required="{{ $qw }}" @endif
                                    @if($col->onChange)
                                    @if($ocIsMethod)
                                        data-mad-fl-change="{{ $col->onChange }}"
                                    @else
                                        @change="{{ $col->onChange }}"
                                    @endif
                                    @endif
                                    @if($col->dependsOn)
                                        data-mad-fl-depends="{{ $col->dependsOn }}"
                                        data-mad-fl-dep-token="{{ $depToken }}"
                                    @endif
                                    @if($__flAfToken !== '')
                                        data-mad-autofill-token="{{ $__flAfToken }}"
                                        data-mad-autofill-fields="{{ implode(',', array_column($col->autoFill, 'field')) }}"
                                    @endif
                                    @if($col->attrs) {!! $col->attrs !!} @endif>
                                <option value="">{{ $col->placeholder !== '' ? $col->placeholder : mad_t('mad.ui.select_placeholder') }}</option>
                                @foreach($col->options as $optVal => $optLabel)
                                    <option value="{{ $optVal }}"
                                            :selected="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] == {!! \Mad\View\PhpLiteral::jsInAttr((string) $optVal) !!}">{{ is_scalar($optLabel) ? $optLabel : $optVal }}</option>
                                @endforeach
                                @if($__flOutCond !== '')
                                    <template x-if="{{ $__flOutCond }}">
                                        <option :value="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]" selected {!! \Mad\Form\OutsideOption::ATTRS !!}>{{ \Mad\Form\OutsideOption::label() }}</option>
                                    </template>
                                @endif
                            </select>
                            @if($dw !== '')
                                {{-- select disabled NAO submete → este hidden assume o name
                                     exatamente quando o select esta desabilitado (binds
                                     invertidos: sempre UM dos dois entra no POST, arrays
                                     paralelos por row nunca desalinham). --}}
                                <input type="hidden" name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                       :disabled="!({{ $dw }})">
                            @endif

                        @elseif($col->type === 'money')
                        @php
                            $mDecimals = $col->decimals ?? 2;
                            $mPrefix   = $col->prefix ?? '';
                            $mMin      = $col->min;
                            $mMax      = $col->max;
                        @endphp
                            <div class="mad-fl-money"
                                 x-data="madMoneyCell({ decimals: {{ $mDecimals }}, min: {{ $mMin !== null ? $mMin : 'null' }}, max: {{ $mMax !== null ? $mMax : 'null' }}, fillDirection: 'left', allowNegative: {{ $col->allowNegative ? 'true' : 'false' }}, field: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}, row: row })">
                                @if($mPrefix)
                                    <span class="mad-fl-money-prefix">{{ $mPrefix }}</span>
                                @endif
                                <input type="text"
                                       inputmode="decimal"
                                       class="mad-input mad-input-sm"
                                       x-ref="input"
                                       :value="display"
                                       placeholder="{{ $ph ?: '0,' . str_repeat('0', $mDecimals) }}"
                                       @input="_onInput($event)"
                                       @blur="_onBlur()"
                                       @focus="madSelectOnFocus($event)"
                                       @keydown.enter="$event.target.blur()"
                                       @if($col->required) required @endif
                                       @if($col->readonly) readonly @endif
                                       @if($col->disabled) disabled @endif
                                       @if($dw !== '') :disabled="{{ $dw }}" @endif
                                       @if($rw !== '') :readonly="{{ $rw }}" @endif
                                       @if($qw !== '') :required="{{ $qw }}" @endif
                                       @if($col->onChange && !$ocIsMethod) @change="{{ $col->onChange }}" @endif
                                       @if($col->attrs) {!! $col->attrs !!} @endif>
                                <input type="hidden"
                                       name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                       @if($col->onChange && $ocIsMethod) data-mad-fl-change="{{ $col->onChange }}" @endif>
                            </div>

                        @elseif($col->type === 'numeric')
                        @php
                            $nDecimals = $col->decimals ?? 2;
                            $nMin      = $col->min;
                            $nMax      = $col->max;
                        @endphp
                            <div x-data="madNumericCell({ decimals: {{ $nDecimals }}, min: {{ $nMin !== null ? $nMin : 'null' }}, max: {{ $nMax !== null ? $nMax : 'null' }}, allowNegative: {{ $col->allowNegative ? 'true' : 'false' }}, field: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}, row: row, emptyAs: '{{ $col->keepsEmpty() ? 'null' : '' }}' })">
                                <input type="text"
                                       inputmode="decimal"
                                       class="mad-input mad-input-sm"
                                       x-ref="input"
                                       :value="display"
                                       placeholder="{{ $ph ?: '0' }}"
                                       @input="_onInput($event)"
                                       @focus="_onFocus($event)"
                                       @blur="_onBlur($event)"
                                       @keydown.enter="$event.target.blur()"
                                       @if($col->required) required @endif
                                       @if($col->readonly) readonly @endif
                                       @if($col->disabled) disabled @endif
                                       @if($dw !== '') :disabled="{{ $dw }}" @endif
                                       @if($rw !== '') :readonly="{{ $rw }}" @endif
                                       @if($qw !== '') :required="{{ $qw }}" @endif
                                       @if($col->onChange && !$ocIsMethod) @change="{{ $col->onChange }}" @endif
                                       @if($col->attrs) {!! $col->attrs !!} @endif>
                                <input type="hidden"
                                       name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                       @if($col->onChange && $ocIsMethod) data-mad-fl-change="{{ $col->onChange }}" @endif>
                            </div>

                        @elseif($col->type === 'discount' || $col->type === 'combo_input')
                        @php
                            $dDecimals   = $col->decimals ?? 2;
                            $dMin        = $col->min;
                            $dMax        = $col->max;
                            $dTypeField  = $col->typeField ?: ($fld . '_tipo');
                            $dOptions    = $col->options;
                            if (empty($dOptions) && $col->type === 'discount') {
                                // Valor gravado continua 'R$' (= desconto em valor); o rótulo
                                // mostra o símbolo da moeda do app quando ela está definida.
                                $dOptions = ['%' => '%', 'R$' => \Mad\Support\AppCurrency::symbol('R$')];
                            }
                            $dIsDiscount = $col->type === 'discount' ? 'true' : 'false';
                            $dDefaultOpt = !empty($dOptions) ? array_key_first($dOptions) : '';
                        @endphp
                            <div class="mad-fl-discount"
                                 x-data="madDiscountCell({ decimals: {{ $dDecimals }}, min: {{ $dMin !== null ? $dMin : 'null' }}, max: {{ $dMax !== null ? $dMax : 'null' }}, field: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}, typeField: {!! \Mad\View\PhpLiteral::jsInAttr((string) $dTypeField) !!}, row: row, isDiscount: {{ $dIsDiscount }}, defaultOption: {!! \Mad\View\PhpLiteral::jsInAttr((string) $dDefaultOpt) !!} })">
                                <input type="text"
                                       inputmode="numeric"
                                       class="mad-input mad-input-sm"
                                       x-ref="input"
                                       :value="display"
                                       placeholder="0,{{ str_repeat('0', $dDecimals) }}"
                                       @input="_onInput($event)"
                                       @blur="_onBlur()"
                                       @focus="madSelectOnFocus($event)"
                                       @keydown.enter="$event.target.blur()"
                                       @if($col->required) required @endif
                                       @if($col->readonly) readonly @endif
                                       @if($col->disabled) disabled @endif
                                       @if($dw !== '') :disabled="{{ $dw }}" @endif
                                       @if($rw !== '') :readonly="{{ $rw }}" @endif
                                       @if($qw !== '') :required="{{ $qw }}" @endif
                                       @if($col->onChange && !$ocIsMethod) @change="{{ $col->onChange }}" @endif
                                       @if($col->attrs) {!! $col->attrs !!} @endif>
                                <select class="mad-fl-discount-type"
                                        x-model="tipo"
                                        @change="_changeTipo($event)"
                                        @if($col->disabled) disabled @endif
                                        @if($dw !== '') :disabled="{{ $dw }}" @endif>
                                    @foreach($dOptions as $optVal => $optLabel)
                                        <option value="{{ $optVal }}">{{ is_scalar($optLabel) ? $optLabel : $optVal }}</option>
                                    @endforeach
                                </select>
                                <input type="hidden" name="{{ $fld }}[]" x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                       @if($col->onChange && $ocIsMethod) data-mad-fl-change="{{ $col->onChange }}" @endif>
                                <input type="hidden" name="{{ $dTypeField }}[]" x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $dTypeField) !!}]">
                            </div>

                        @elseif($col->type === 'file' || $col->type === 'multifile')
                        @php
                            $fAccept  = $col->accept ?: '';
                            $fMaxSize = (int)($col->maxSize ?: 0);
                            $fMulti   = $col->type === 'multifile' ? 'true' : 'false';
                        @endphp
                            <div class="mad-fl-file"
                                 x-data="madFileCell({ field: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}, flName: {!! \Mad\View\PhpLiteral::jsInAttr((string) $name) !!}, row: row, multi: {{ $fMulti }}, accept: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fAccept) !!}, maxSize: {{ $fMaxSize }} })"
                                 @if($fMulti === 'true') :data-mad-upload="keyFor()" @endif
                                 @if($col->attrs) {!! $col->attrs !!} @endif>

                                {{-- Lista de arquivos selecionados --}}
                                <template x-for="(fname, fi) in allNames()" :key="fi">
                                    <span class="mad-fl-file-tag">
                                        <i data-lucide="file" style="width:11px;height:11px;flex-shrink:0;"></i>
                                        <span x-text="fname" class="mad-fl-file-tag-name"></span>
                                        <button type="button" class="mad-fl-file-tag-x"
                                                @click="removeFile(fi)" title="{{ mad_t('mad.ui.remove') }}"
                                                @if($col->disabled) disabled @endif>&times;</button>
                                    </span>
                                </template>

                                {{-- Botão selecionar --}}
                                <button type="button" class="mad-fl-file-pick"
                                        x-show="{{ $fMulti }} || allNames().length === 0"
                                        @click="$refs.fileInput.click()"
                                        @if($col->disabled) disabled @endif
                                        @if($dw !== '') :disabled="{{ $dw }}" @endif>
                                    <i data-lucide="upload" style="width:12px;height:12px;"></i>
                                </button>

                                {{-- Input file real (oculto) --}}
                                <input type="file" x-ref="fileInput"
                                       style="display:none"
                                       @if($fAccept) accept="{{ $fAccept }}" @endif
                                       @if($col->type === 'multifile') multiple @endif
                                       @change="onSelect($event)">

                                {{-- Hidden para sincronizar nome no x-model --}}
                                <input type="hidden"
                                       name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]">

                                @if($fMulti === 'true')
                                    {{-- Vários arquivos na própria linha (fw#162): os gravados que
                                         continuam na célula (o X tira daqui) e o identificador de
                                         cada arquivo novo, na ordem do envio — a resposta do Salvar
                                         devolve, por identificador, onde ele foi gravado (op
                                         files_saved). `__mad_cell_files` diz ao servidor que a
                                         célula mandou a lista, mesmo vazia: sem ele o Salvar só
                                         acrescenta. Leva valor porque o navegador não manda
                                         hidden em branco. --}}
                                    <template x-if="listKnown()">
                                        <input type="hidden" :name="'__mad_cell_files[' + keyFor() + ']'" value="1">
                                    </template>
                                    <template x-for="(ef, i) in keptKeys()" :key="'k'+i">
                                        <input type="hidden" :name="'__mad_existing_files[' + keyFor() + '][]'" :value="ef">
                                    </template>
                                    <template x-for="(nf, i) in _newFiles" :key="'u'+i">
                                        <input type="hidden" :name="'__mad_new_files[' + keyFor() + '][]'" :value="nf.__madUid || ''">
                                    </template>
                                @endif
                            </div>

                        @elseif($col->type === 'files')
                        @php
                            $fAccept   = $col->accept ?: '';
                            $fMaxSize  = (int)($col->maxSize ?: 0);
                            $fStorage  = $col->storage ?: 'disk';
                            $fExisting = '__flfiles_' . $col->field;
                        @endphp
                            <div class="mad-fl-files-cell" :data-mad-upload="keyFor()"
                                 x-data="madFlFileModal({ field: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}, row: row, flName: {!! \Mad\View\PhpLiteral::jsInAttr((string) $name) !!}, storage: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fStorage) !!}, accept: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fAccept) !!}, maxSize: {{ $fMaxSize }}, existingKey: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fExisting) !!} })">

                                {{-- Botão (abre modal) com contagem --}}
                                <button type="button" class="mad-btn mad-btn-ghost mad-btn-sm"
                                        @click="openModal()" @if($col->disabled) disabled @endif
                                        @if($dw !== '') :disabled="{{ $dw }}" @endif
                                        @if($col->attrs) {!! $col->attrs !!} @endif
                                        style="display:inline-flex;align-items:center;gap:6px;">
                                    <i data-lucide="paperclip" style="width:13px;height:13px;"></i>
                                    <span x-text="count() ? (count() + ' arquivo(s)') : 'Arquivos'"></span>
                                </button>

                                {{-- Hidden: a célula mandou a lista (mesmo vazia) — sem ele o
                                     Salvar só acrescenta — e as chaves dos netos MANTIDOS. --}}
                                <input type="hidden" :name="'__mad_cell_files[' + keyFor() + ']'" value="1">
                                <template x-for="(ef, i) in existing" :key="'k'+i">
                                    <input type="hidden" :name="'__mad_existing_files[' + keyFor() + '][]'" :value="ef.key">
                                </template>
                                {{-- Hidden: identificador de cada arquivo NOVO, na ordem em
                                     que eles vão no POST. A resposta do Salvar devolve, por
                                     identificador, a chave com que o arquivo foi gravado (op
                                     files_saved), e a célula deixa de tratá-lo como novo. --}}
                                <template x-for="(nf, i) in files" :key="'u'+nf.uid">
                                    <input type="hidden" :name="'__mad_new_files[' + keyFor() + '][]'" :value="nf.uid">
                                </template>

                                {{-- Modal de upload --}}
                                <div class="mad-modal-overlay mad-flm-overlay" x-show="open" x-cloak style="z-index:1070;"
                                     @click.self="open=false" @keydown.escape.window="open=false">
                                    <div class="mad-modal mad-flm-modal" @click.stop>
                                        <div class="mad-modal-header">
                                            <div class="mad-modal-title">
                                                {{ mad_t('mad.ui.row_files') }}
                                                <span x-show="storage==='db'" style="font-size:11px;color:var(--mad-text-muted);">{{ mad_t('mad.ui.storage_db') }}</span>
                                                <span x-show="storage!=='db'" style="font-size:11px;color:var(--mad-text-muted);">{{ mad_t('mad.ui.storage_disk') }}</span>
                                                <span class="mad-badge mad-badge-secondary" x-show="count()>0" x-text="count()" style="margin-left:6px;"></span>
                                            </div>
                                            <button type="button" class="mad-btn mad-btn-ghost mad-btn-sm mad-btn-icon" @click="open=false">&times;</button>
                                        </div>
                                        <div class="mad-modal-body">
                                            <div class="mad-file-body" @click="$refs.flmInput.click()"
                                                 style="cursor:pointer;border:1px dashed var(--mad-border);border-radius:8px;padding:22px;text-align:center;">
                                                <i data-lucide="upload-cloud" style="width:28px;height:28px;color:var(--mad-text-subtle);"></i>
                                                <div><strong>{{ mad_t('mad.ui.click_to_upload') }}</strong> {{ mad_t('mad.ui.or_drag_many') }}</div>
                                                @if($fAccept)<small style="color:var(--mad-text-muted);">{{ $fAccept }}</small>@endif
                                            </div>
                                            <input type="file" x-ref="flmInput" style="display:none" multiple
                                                   @if($fAccept) accept="{{ $fAccept }}" @endif @change="onSelect($event)">

                                            {{-- Galeria com miniaturas (imagens) ou ícone por extensão --}}
                                            <div class="mad-flm-gallery" x-show="count() > 0" x-cloak>
                                                <template x-for="(ef, i) in existing" :key="'e'+i">
                                                    <div class="mad-multi-file-card">
                                                        <template x-if="ef.isImage && ef.thumb">
                                                            <img :src="ef.thumb" class="mad-multi-file-card-img" alt="" loading="lazy">
                                                        </template>
                                                        <template x-if="!(ef.isImage && ef.thumb)">
                                                            <div class="mad-multi-file-card-icon" style="background:var(--mad-bg-muted,#f3f4f6);">
                                                                <i :data-lucide="ef.icon"></i>
                                                                <span class="mad-multi-file-card-ext" x-text="ef.ext"></span>
                                                            </div>
                                                        </template>
                                                        <div class="mad-multi-file-card-info">
                                                            <span class="mad-multi-file-card-name" x-text="ef.name" :title="ef.name"></span>
                                                            <span class="mad-multi-file-card-size">
                                                                <a x-show="ef.url" :href="ef.url" target="_blank" style="display:inline-flex;align-items:center;gap:3px;">
                                                                    <i data-lucide="download" style="width:11px;height:11px;"></i> {{ mad_t('mad.ui.download_lc') }}
                                                                </a>
                                                                <span x-show="!ef.url">{{ mad_t('mad.ui.existing') }}</span>
                                                            </span>
                                                        </div>
                                                        <button type="button" class="mad-multi-file-card-remove" @click="removeExisting(i)" title="{{ mad_t('mad.ui.remove') }}">&times;</button>
                                                    </div>
                                                </template>
                                                <template x-for="(f, i) in files" :key="'n'+i">
                                                    <div class="mad-multi-file-card">
                                                        <template x-if="f.isImage && f.thumb">
                                                            <img :src="f.thumb" class="mad-multi-file-card-img" alt="" loading="lazy">
                                                        </template>
                                                        <template x-if="!(f.isImage && f.thumb)">
                                                            <div class="mad-multi-file-card-icon" style="background:var(--mad-bg-muted,#f3f4f6);">
                                                                <i :data-lucide="f.icon"></i>
                                                                <span class="mad-multi-file-card-ext" x-text="f.ext"></span>
                                                            </div>
                                                        </template>
                                                        <div class="mad-multi-file-card-info">
                                                            <span class="mad-multi-file-card-name" x-text="f.name" :title="f.name"></span>
                                                            <span class="mad-multi-file-card-size" style="color:var(--mad-success);"><span x-text="f.sizeText"></span> {{ mad_t('mad.ui.new_suffix') }}</span>
                                                        </div>
                                                        <button type="button" class="mad-multi-file-card-remove" @click="removeNew(i)" title="{{ mad_t('mad.ui.remove') }}">&times;</button>
                                                    </div>
                                                </template>
                                            </div>
                                            <div x-show="count() === 0" style="color:var(--mad-text-muted);font-size:13px;text-align:center;padding:18px;">{{ mad_t('mad.ui.no_files_in_row') }}</div>
                                        </div>
                                        <div class="mad-modal-footer" style="padding:10px 16px;text-align:right;border-top:1px solid var(--mad-border);">
                                            <button type="button" class="mad-btn mad-btn-primary mad-btn-sm" @click="open=false">{{ mad_t('mad.ui.done') }}</button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        @elseif($col->type === 'checkbox')
                            <label class="mad-checkbox-wrap" style="justify-content:center;min-height:28px;">
                                <input type="checkbox"
                                       class="mad-checkbox"
                                       :checked="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] == '1' || row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] === true"
                                       @change="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] = $event.target.checked ? '1' : '0'{{ $col->onChange && !$ocIsMethod ? '; ' . $col->onChange : '' }}"
                                       @if($col->onChange && $ocIsMethod) data-mad-fl-change="{{ $col->onChange }}" @endif
                                       @if($col->disabled) disabled @endif
                                       @if($dw !== '') :disabled="{{ $dw }}" @endif
                                       @if($col->attrs) {!! $col->attrs !!} @endif>
                                <span class="mad-checkbox-box"></span>
                                <input type="hidden"
                                       name="{{ $fld }}[]"
                                       :value="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] == '1' || row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] === true ? '1' : '0'">
                            </label>

                        @elseif($col->type === 'toggle')
                            <label class="mad-toggle-wrap" style="justify-content:center;min-height:28px;">
                                <span class="mad-toggle">
                                    <input type="checkbox"
                                           :checked="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] == '1' || row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] === true"
                                           @change="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] = $event.target.checked ? '1' : '0'{{ $col->onChange && !$ocIsMethod ? '; ' . $col->onChange : '' }}"
                                           @if($col->onChange && $ocIsMethod) data-mad-fl-change="{{ $col->onChange }}" @endif
                                           @if($col->disabled) disabled @endif
                                           @if($dw !== '') :disabled="{{ $dw }}" @endif
                                           @if($col->attrs) {!! $col->attrs !!} @endif>
                                    <span class="mad-toggle-track"></span>
                                </span>
                                <input type="hidden"
                                       name="{{ $fld }}[]"
                                       :value="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] == '1' || row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] === true ? '1' : '0'">
                            </label>

                        @elseif($col->type === 'radio')
                            <div class="mad-fl-radio-group">
                                @foreach($col->options as $optVal => $optLabel)
                                <label class="mad-radio-wrap">
                                    <input type="radio"
                                           class="mad-radio"
                                           :name="{!! \Mad\View\PhpLiteral::jsInAttr($fld . '_') !!} + row.__id"
                                           value="{{ $optVal }}"
                                           :checked="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] == {!! \Mad\View\PhpLiteral::jsInAttr((string) $optVal) !!}"
                                           @change="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] = {!! \Mad\View\PhpLiteral::jsInAttr((string) $optVal) !!}{{ $col->onChange && !$ocIsMethod ? '; ' . $col->onChange : '' }}"
                                           @if($col->onChange && $ocIsMethod) data-mad-fl-change="{{ $col->onChange }}" @endif
                                           @if($col->disabled) disabled @endif
                                           @if($dw !== '') :disabled="{{ $dw }}" @endif>
                                    <span class="mad-radio-circle"></span>
                                    <span class="mad-radio-label">{{ is_scalar($optLabel) ? $optLabel : $optVal }}</span>
                                </label>
                                @endforeach
                                <input type="hidden"
                                       name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]">
                            </div>

                        @elseif($col->type === 'textarea')
                            <textarea class="mad-input mad-input-sm"
                                      name="{{ $fld }}[]"
                                      rows="2"
                                      x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                      placeholder="{{ $ph }}"
                                      @if($col->required)  required  @endif
                                      @if($col->readonly)  readonly  @endif
                                      @if($col->disabled)  disabled  @endif
                                      @if($dw !== '') :disabled="{{ $dw }}" @endif
                                      @if($rw !== '') :readonly="{{ $rw }}" @endif
                                      @if($qw !== '') :required="{{ $qw }}" @endif
                                      @if($col->onChange)
                                      @if($ocIsMethod)
                                          data-mad-fl-change="{{ $col->onChange }}"
                                      @else
                                          @change="{{ $col->onChange }}"
                                      @endif
                                      @endif
                                      @if($col->attrs) {!! $col->attrs !!} @endif></textarea>
                            @if($dw !== '')
                                {{-- textarea disabled NAO submete → hidden com bind invertido
                                     assume o name (mesmo padrao do select acima). --}}
                                <input type="hidden" name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                       :disabled="!({{ $dw }})">
                            @endif

                        @elseif($col->type === 'date' || $col->type === 'datetime')
                        @php
                            // `datetime` (fórum #340): o mesmo popup, com a hora
                            // (madDateTimePicker). Na tela dd/mm/aaaa hh:mm (a máscara
                            // do idioma); na linha e no banco AAAA-MM-DD HH:MM:SS. A
                            // coluna `date` sai exatamente como antes.
                            $_flDt = $col->type === 'datetime';
                            $minIso = '';
                            $maxIso = '';
                            if ($col->min !== null) { $ts = strtotime((string)$col->min); if ($ts) $minIso = date('Y-m-d', $ts); }
                            if ($col->max !== null) { $ts = strtotime((string)$col->max); if ($ts) $maxIso = date('Y-m-d', $ts); }
                            $dpCfg = [
                                'displayMask'  => $_flDt ? \Mad\Support\DateMask::datetime() : \Mad\Support\DateMask::date(),
                                'databaseMask' => $_flDt ? 'yyyy-mm-dd HH:MM:SS' : 'yyyy-mm-dd',
                                'min'          => $minIso,
                                'max'          => $maxIso,
                            ];
                        @endphp
                            <div class="mad-fl-date{{ $_flDt ? ' mad-fl-datetime' : '' }} mad-input-group" style="position:relative;"
                                 x-data="{{ $_flDt ? 'madDateTimePicker' : 'madDatePicker' }}(Object.assign({{ json_encode($dpCfg, JSON_UNESCAPED_UNICODE) }}, {
                                    initialValue: row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] || '',
                                    onCommit: function(iso) { row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] = iso; }
                                 }))"
                                 x-init="$watch(() => row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}], v => setIso(v))"
                                 @keydown.escape.window="close()"
                                 @click.outside="close()">
                                <input type="text"
                                       class="mad-input mad-input-sm"
                                       placeholder="{{ $ph ?: \Mad\Support\DateMask::placeholder($_flDt ? \Mad\Support\DateMask::datetime() : null) }}"
                                       autocomplete="off"
                                       inputmode="numeric"
                                       @if($col->required) required @endif
                                       @if($col->readonly) readonly @endif
                                       @if($col->disabled) disabled @endif
                                       @if($dw !== '') :disabled="{{ $dw }}" @endif
                                       @if($rw !== '') :readonly="{{ $rw }}" @endif
                                       @if($qw !== '') :required="{{ $qw }}" @endif
                                       {{-- o picker dispara change neste input no commit
                                            (mad-ui.js _writeInput) → dual-mode funciona --}}
                                       @if($col->onChange)
                                       @if($ocIsMethod)
                                           data-mad-fl-change="{{ $col->onChange }}"
                                       @else
                                           @change="{{ $col->onChange }}"
                                       @endif
                                       @endif
                                       @if($col->attrs) {!! $col->attrs !!} @endif>
                                <button type="button" class="mad-fl-date-btn mad-datepicker-btn" tabindex="-1"
                                        @click="toggle()"
                                        @if($col->disabled || $col->readonly) disabled @endif
                                        @if($dw !== '') :disabled="{{ $dw }}" @endif>
                                    <i data-lucide="{{ $_flDt ? 'calendar-clock' : 'calendar' }}" style="width:12px;height:12px;"></i>
                                </button>
                                <input type="hidden"
                                       name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]">
                                @include('components.partials.date-popup', ['withTime' => $_flDt])
                            </div>

                        @elseif($col->type === 'time')
                            {{-- Hora (fórum #500): o mesmo seletor do <mad-time-field> (o
                                 de hora do navegador). A célula mostra HH:MM; a linha
                                 guarda o que o banco devolveu (08:30:00) até a pessoa
                                 mudar, e o Salvar grava HH:MM:SS. O @input só põe o valor
                                 na linha: o @change fica livre para o on-change da coluna. --}}
                            <input type="time"
                                   class="mad-input mad-input-sm mad-fl-time"
                                   :value="(row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] == null ? '' : String(row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}])).slice(0, 5)"
                                   @input="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}] = $event.target.value"
                                   @if($col->required) required @endif
                                   @if($col->readonly) readonly @endif
                                   @if($col->disabled) disabled @endif
                                   @if($dw !== '') :disabled="{{ $dw }}" @endif
                                   @if($rw !== '') :readonly="{{ $rw }}" @endif
                                   @if($qw !== '') :required="{{ $qw }}" @endif
                                   @if($col->onChange)
                                   @if($ocIsMethod)
                                       data-mad-fl-change="{{ $col->onChange }}"
                                   @else
                                       @change="{{ $col->onChange }}"
                                   @endif
                                   @endif
                                   @if($col->attrs) {!! $col->attrs !!} @endif>
                            <input type="hidden"
                                   name="{{ $fld }}[]"
                                   x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]">

                        @elseif($col->type === 'spinner')
                        @php
                            // Spinner (− / número / +), o mesmo do <mad-spinner-field>
                            // com o valor na LINHA: o madSpinnerCell grava row[campo]
                            // (o save lê os rows do Alpine) e o input não tem x-model
                            // — ver a nota no mad-ui.js.
                            $spCfg = [
                                'min'   => $col->min,
                                'max'   => $col->max,
                                'step'  => $col->step,
                                'field' => $fld,
                            ];
                            // Os botões param junto com o input: disabled/readonly fixos
                            // e as condições por linha. Uma expressão só, porque o
                            // :disabled do Alpine sobrescreve o atributo estático.
                            $spOff = implode(' || ', array_filter([
                                ($col->disabled || $col->readonly) ? 'true' : '',
                                $dw !== '' ? '(' . $dw . ')' : '',
                                $rw !== '' ? '(' . $rw . ')' : '',
                            ]));
                            $spOff = $spOff !== '' ? $spOff . ' || ' : '';
                            // @change do próprio spinner (limita ao min/max) antes da
                            // expressão Alpine do on-change: dois @change na mesma
                            // tag, o navegador fica só com o primeiro.
                            $spChange = '_onChange($event)'
                                . ($col->onChange && !$ocIsMethod ? '; ' . $col->onChange : '');
                        @endphp
                            <div class="mad-input-group mad-fl-spinner"
                                 x-data="madSpinnerCell(Object.assign({{ json_encode($spCfg) }}, { row: row }))">
                                <button type="button" class="mad-spinner-btn" tabindex="-1"
                                        @click="decrement()"
                                        :disabled="{{ $spOff }}isAtMin()">
                                    <i data-lucide="minus" style="width:12px;height:12px;"></i>
                                </button>
                                <input type="number"
                                       class="mad-input mad-input-sm"
                                       x-ref="input"
                                       name="{{ $fld }}[]"
                                       placeholder="{{ $ph }}"
                                       @if($col->min !== null) min="{{ $col->min }}" @endif
                                       @if($col->max !== null) max="{{ $col->max }}" @endif
                                       step="{{ $col->step }}"
                                       @input="_onInput($event)"
                                       @blur="_onBlur($event)"
                                       @change="{{ $spChange }}"
                                       @if($col->required) required @endif
                                       @if($col->readonly) readonly @endif
                                       @if($col->disabled) disabled @endif
                                       @if($dw !== '') :disabled="{{ $dw }}" @endif
                                       @if($rw !== '') :readonly="{{ $rw }}" @endif
                                       @if($qw !== '') :required="{{ $qw }}" @endif
                                       @if($col->onChange && $ocIsMethod) data-mad-fl-change="{{ $col->onChange }}" @endif
                                       @if($col->attrs) {!! $col->attrs !!} @endif>
                                <button type="button" class="mad-spinner-btn" tabindex="-1"
                                        @click="increment()"
                                        :disabled="{{ $spOff }}isAtMax()">
                                    <i data-lucide="plus" style="width:12px;height:12px;"></i>
                                </button>
                            </div>
                            @if($dw !== '')
                                {{-- input disabled NAO submete → hidden com bind invertido
                                     assume o name (mesmo padrao do fallback abaixo). --}}
                                <input type="hidden" name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                       :disabled="!({{ $dw }})">
                            @endif

                        @else
                            {{-- text, number, email, tel, etc. ----------------- --}}
                            @php
                                // ── Apresentação da célula (fw 5.40) ─────────────────
                                // Paridade com <mad-input-field>: máscara, force-case,
                                // ícone, largura máxima, toggle de senha. Só nos tipos
                                // texto-ish (supportsTextPresentation): em money/numeric/
                                // date o runtime já formata no próprio @input, e um
                                // data-mad-mask por cima disputaria o mesmo evento.
                                $_pres    = $col->supportsTextPresentation();
                                $_mask    = $_pres ? $col->mask                 : '';
                                $_force   = $_pres ? strtolower($col->forceCase): '';
                                $_maxlen  = $_pres ? $col->effectiveMaxlength() : null;
                                $_icon    = $_pres ? $col->icon                 : '';
                                $_toggle  = $_pres && $col->togglePassword;
                                $_iconSd  = $col->iconSideNormalized();
                                $_useGrp  = $_icon !== '' || $_toggle;
                                $_iconSty = $col->iconColor !== ''
                                    ? ' style="color:' . htmlspecialchars($col->iconColor, ENT_QUOTES) . '"'
                                    : '';
                                // max-width limita o INPUT dentro da célula; `width` é o
                                // track da coluna no grid e continua no $gridTemplate.
                                // A normalização mora no FieldListColumn::cellDimStyle()
                                // — ver a nota lá sobre o FieldDimStyleTest.
                                $_inpDim  = $col->cellDimStyle();
                                $_force   = in_array($_force, ['upper', 'lower', 'title', 'sentence'], true) ? $_force : '';
                            @endphp
                            @if($_useGrp)
                            <div class="mad-input-group"@if($_toggle) x-data="{ pwVisible: false }"@endif>
                            @endif
                            @if($_icon !== '' && $_iconSd === 'left')
                                <span class="mad-input-addon"{!! $_iconSty !!}>
                                    <i data-lucide="{{ $_icon }}" style="width:13px;height:13px;"></i>
                                </span>
                            @endif
                            @if($col->type === 'number' && !$_toggle)
                            {{-- fw#591: o <input type="number"> nativo mostra o número no idioma do NAVEGADOR
                                 (app en num Chrome pt-BR via "5,20"). O campo visível mostra com o separador do
                                 app; a linha e o POST continuam com o valor cru ("5.20"), no hidden. --}}
                            <span style="display:contents"
                                  x-data="madNumberCell({ field: {!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}, row: row, min: {{ $col->min !== null ? json_encode((float) $col->min) : 'null' }}, max: {{ $col->max !== null ? json_encode((float) $col->max) : 'null' }} })">
                            <input type="text"
                                   inputmode="decimal"
                                   class="mad-input mad-input-sm"
                                   x-ref="input"
                                   placeholder="{{ $ph }}"
                                   @focus="_onFocus()"
                                   @input="_onInput($event)"
                                   @blur="_onBlur($event)"
                                   @keydown.enter="$event.target.blur()"
                                   @if($col->required)        required                    @endif
                                   @if($col->readonly)        readonly                    @endif
                                   @if($col->disabled)        disabled                    @endif
                                   @if($dw !== '') :disabled="{{ $dw }}" @endif
                                   @if($rw !== '') :readonly="{{ $rw }}" @endif
                                   @if($qw !== '') :required="{{ $qw }}" @endif
                                   @if($_maxlen !== null) maxlength="{{ $_maxlen }}"      @endif
                                   @if($_inpDim !== '') style="{{ $_inpDim }}"            @endif
                                   @if($col->onChange && !$ocIsMethod) @change="{{ $col->onChange }}" @endif
                                   @if($col->attrs) {!! $col->attrs !!}                  @endif>
                            <input type="hidden"
                                   name="{{ $fld }}[]"
                                   x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                   @if($col->onChange && $ocIsMethod) data-mad-fl-change="{{ $col->onChange }}" @endif>
                            </span>
                            @else
                            <input @if($_toggle) :type="pwVisible ? 'text' : 'password'" @else type="{{ $col->type }}" @endif
                                   class="mad-input mad-input-sm"
                                   name="{{ $fld }}[]"
                                   x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                   placeholder="{{ $ph }}"
                                   @if($col->required)        required                    @endif
                                   @if($col->readonly)        readonly                    @endif
                                   @if($col->disabled)        disabled                    @endif
                                   @if($dw !== '') :disabled="{{ $dw }}" @endif
                                   @if($rw !== '') :readonly="{{ $rw }}" @endif
                                   @if($qw !== '') :required="{{ $qw }}" @endif
                                   @if($col->min !== null)    min="{{ $col->min }}"       @endif
                                   @if($col->max !== null)    max="{{ $col->max }}"       @endif
                                   @if($col->type === 'number') step="{{ $col->step }}"  @endif
                                   @if($_mask !== '')   data-mad-mask="{{ $_mask }}"      @endif
                                   @if($_force !== '')  data-mad-force="{{ $_force }}"    @endif
                                   @if($_maxlen !== null) maxlength="{{ $_maxlen }}"      @endif
                                   @if($_inpDim !== '') style="{{ $_inpDim }}"            @endif
                                   @if($col->onChange)
                                   @if($ocIsMethod)
                                       data-mad-fl-change="{{ $col->onChange }}"
                                   @else
                                       @change="{{ $col->onChange }}"
                                   @endif
                                   @endif
                                   @if($col->attrs) {!! $col->attrs !!}                  @endif>
                            @endif
                            @if($_icon !== '' && $_iconSd === 'right' && !$_toggle)
                                <span class="mad-input-addon mad-input-addon-r"{!! $_iconSty !!}>
                                    <i data-lucide="{{ $_icon }}" style="width:13px;height:13px;"></i>
                                </span>
                            @endif
                            @if($_toggle)
                                <button type="button" class="mad-password-toggle-btn" tabindex="-1"
                                        @if($col->disabled || $col->readonly) disabled @endif
                                        @click="pwVisible = !pwVisible">
                                    <i data-lucide="eye"     x-show="!pwVisible" style="width:13px;height:13px;"></i>
                                    <i data-lucide="eye-off" x-show="pwVisible"  style="width:13px;height:13px;" x-cloak></i>
                                </button>
                            @endif
                            @if($_useGrp)
                            </div>
                            @endif
                            @if($dw !== '')
                                {{-- input disabled NAO submete → hidden com bind invertido
                                     assume o name (mesmo padrao do select/textarea). --}}
                                <input type="hidden" name="{{ $fld }}[]"
                                       x-model="row[{!! \Mad\View\PhpLiteral::jsInAttr((string) $fld) !!}]"
                                       :disabled="!({{ $dw }})">
                            @endif
                        @endif

                    </div>
                    @endforeach

                    {{-- Acoes customizadas ----------------------------------- --}}
                    @if(!empty($actions))
                        <div class="mad-fl-actions-cell">
                            @foreach($actions as $act)
                                @php
                                    $actJson  = json_encode($act->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                    $btnCls   = $act->btnClass();
                                    $btnStyle = $act->btnStyle();
                                    $btnTitle = $act->tipHtml !== '' ? \Mad\Support\MadTip::plain($act->tipHtml)
                                        : ($act->title !== '' ? $act->title : $act->label);
                                @endphp
                                <button type="button"
                                        class="{{ $btnCls }}"
                                        @if($btnStyle !== '') style="{{ $btnStyle }}" @endif
                                        @if($btnTitle !== '') title="{{ $btnTitle }}"{!! \Mad\Support\MadTip::attr($act->tipHtml) !!} @endif
                                        @click="_runAction({{ $actJson }}, row, rowIndex, $event)">
                                    @if($act->icon)
                                        <i data-lucide="{{ $act->icon }}" style="width:13px;height:13px;"></i>
                                    @endif
                                    @if($act->label !== '')
                                        <span class="mad-fl-action-btn-label">{{ $act->label }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif

                    {{-- Botão remover --------------------------------------- --}}
                    @if($removable)
                        <div class="mad-fl-actions-cell">
                            <button type="button"
                                    class="mad-fl-remove-btn"
                                    @click="removeRow(rowIndex)"
                                    title="{{ mad_t('mad.ui.remove_row') }}">
                                <i data-lucide="x" style="width:13px;height:13px;"></i>
                            </button>
                        </div>
                    @endif

                </div>
            </template>
            {{-- Colunas de combo que dependem de um campo do formulário principal
                 (depends-on="@campo", fw#250): o mad-ui.js recarrega as opções de
                 todas as linhas quando o campo muda. --}}
            @foreach($__flMasterDeps as $__flMd)
                <span hidden data-mad-fl-master-dep="{{ $__flMd['field'] }}" data-mad-fl-master-target="{{ $__flMd['target'] }}" data-mad-fl-dep-token="{{ $__flMd['token'] }}"></span>
            @endforeach
        </div>
        {{-- /mad-fl-body ---------------------------------------------------- --}}

        {{-- Linha de totais (apenas quando há colunas com .sum()) ----------- --}}
        @if($hasSum)
        <div class="mad-fl-totals" style="grid-template-columns:{{ $gridTemplate }}">
            @if($sortable) <div class="mad-fl-cell"></div> @endif
            @foreach($visibleCols as $col)
                <div class="mad-fl-cell mad-fl-total-cell mad-fl-c{{ $loop->index }}">
                    @if($col->doSum)
                        <span x-text="getSum({!! \Mad\View\PhpLiteral::jsInAttr((string) $col->field) !!})"></span>
                    @elseif($col->doCount)
                        <span x-text="getCount()"></span>
                    @endif
                </div>
            @endforeach
            @if(!empty($actions)) <div class="mad-fl-actions-cell"></div> @endif
            @if($removable) <div class="mad-fl-actions-cell"></div> @endif
        </div>
        @endif

        {{-- Botão adicionar linha ------------------------------------------- --}}
        @if($addable)
        <div class="mad-fl-add-row">
            <button type="button"
                    class="mad-btn mad-btn-ghost mad-btn-sm mad-fl-add-btn"
                    @click="addRow()"
                    :disabled="maxRows > 0 && rows.length >= maxRows">
                <i data-lucide="plus" style="width:13px;height:13px;"></i>
                {{ $addLabel }}
            </button>
            <span x-show="maxRows > 0" class="mad-text-xs mad-text-muted" style="margin-left:var(--mad-s2);">
                (<span x-text="rows.length"></span>/{{ $maxRows }})
            </span>
        </div>
        @endif

    </div>
    {{-- /mad-fl --}}

    {{-- Hint / Error --------------------------------------------------------- --}}
    @if($error)
        <div class="mad-field-hint" style="color:var(--mad-danger);">{{ $error }}</div>
    @elseif($hint)
        <div class="mad-field-hint">{{ $hint }}</div>
    @endif

</div>
{{-- /mad-field --}}
