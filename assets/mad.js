/**
 * mad.js — Motor AJAX moderno. Substituto do runtime legado.
 *
 * Usa fetch() + DOM nativo. Sem dependência de jQuery para AJAX.
 * Mantém funções __mad_* para compatibilidade com código legado.
 *
 * Novidades vs runtime legado:
 *   - Mad.exec('Classe@metodo', dados)   → chama método estático PHP
 *   - Mad.applyOps(ops)                  → aplica MadResponse no DOM
 *   - data-mad-action="Classe@metodo"    → field binding automático
 *   - data-mad-trigger="change|blur|input"
 *   - data-mad-target="#seletor"         → atualiza só esse elemento
 *
 * Inclua ANTES do Alpine.js e DEPOIS do Lucide.
 */


/* ── Textos de interface (i18n) ─────────────────────────────────────────────
 * Fora do pt-BR o framework injeta `window.MAD_I18N` (chave → texto no idioma
 * do app) antes dos scripts. `madT(chave, textoPtBr, {n: 3})` devolve o texto
 * traduzido ou, sem dicionário/chave, o texto pt-BR do próprio código: página
 * antiga sem o dicionário continua igual. Placeholders `:nome`, passada única.
 */
if (typeof window.madT !== 'function') {
    window.madT = function (key, fallback, rep) {
        var d = window.MAD_I18N;
        var s = (d && typeof d[key] === 'string') ? d[key] : String(fallback == null ? '' : fallback);
        if (rep) {
            s = s.replace(/:([A-Za-z_]+)/g, function (m, k) {
                return Object.prototype.hasOwnProperty.call(rep, k) ? String(rep[k]) : m;
            });
        }
        return s;
    };
}

// ─── madTabsScroller — fábrica Alpine do strip de abas (<mad-tabs>) ───────────
// Definida AQUI (asset global, carregado ANTES do Alpine) além do <script>
// inline de components/tabs-list.blade.php. Motivo: quando o <mad-tabs> é
// renderizado dentro de um drawer/modal injetado por AJAX, o Alpine podia
// avaliar x-data="madTabsScroller()" ANTES do <script> inline do fragmento
// rodar → "ReferenceError: madTabsScroller is not defined" (setas de scroll
// das abas falhavam). Com a definição global carregada no boot, a função já
// existe quando qualquer drawer abre, em qualquer ordem de inicialização. O
// guard `||` preserva uma definição anterior idêntica (inline = fallback).
window.madTabsScroller = window.madTabsScroller || function () {
    return {
        canLeft: false,
        canRight: false,

        init() {
            const list = this.$refs.list;
            if (!list) return;
            this.update();

            // Recalcula fade/setas quando o strip ou o conteúdo muda de tamanho
            if (typeof ResizeObserver === 'function') {
                this._ro = new ResizeObserver(() => { this.update(); this.fitTitles(); });
                this._ro.observe(list);
            }

            // Aba ativa (estado do pai) entra na vista ao trocar
            try {
                this.$watch('activeTab', () => this.$nextTick(() => this.scrollActiveIntoView()));
            } catch (e) { /* sem activeTab no escopo — ignora */ }

            this.$nextTick(() => {
                this.update();
                this.fitTitles();
                this.scrollActiveIntoView();
                if (typeof window._madLucide === 'function') window._madLucide();
            });
        },

        update() {
            const el = this.$refs.list;
            if (!el) return;
            const max = el.scrollWidth - el.clientWidth;
            const was = this.canLeft + ':' + this.canRight;
            this.canLeft  = el.scrollLeft > 1;
            this.canRight = el.scrollLeft < max - 1;
            // A calha da seta que surgiu/sumiu muda a largura útil: a aba que
            // acabou de ser trazida para a vista volta a ser enquadrada (1 vez).
            if (this._revealed && was !== this.canLeft + ':' + this.canRight) {
                const tab = this._revealed;
                this._revealed = null;
                requestAnimationFrame(() => this.reveal(tab, true));
            }
            // Sem esmaecimento (#359): a máscara de 32 px apagava a aba visível
            // da borda. Quem avisa que há mais abas é a seta, sempre visível
            // daquele lado numa calha própria (CSS .is-left/.is-right).
        },

        // Vertical (fórum #605): o título longo quebra em até 2 linhas e o
        // resto vira "…" (CSS). Só a aba cortada ganha o texto inteiro no
        // title; title escrito pelo autor fica como está.
        fitTitles() {
            const el = this.$refs.list;
            const tabs = el && el.closest('.mad-tabs');
            if (!tabs || !tabs.classList.contains('mad-tabs-vertical')) return;
            el.querySelectorAll(':scope > .mad-tab > .mad-tab-label').forEach((label) => {
                const tab = label.parentElement;
                const auto = tab.hasAttribute('data-mad-title-auto');
                if (tab.hasAttribute('title') && !auto) return;
                if (label.scrollHeight > label.clientHeight + 1) {
                    tab.setAttribute('title', (label.textContent || '').replace(/\s+/g, ' ').trim());
                    tab.setAttribute('data-mad-title-auto', '');
                } else if (auto) {
                    tab.removeAttribute('title');
                    tab.removeAttribute('data-mad-title-auto');
                }
            });
        },

        page(dir) {
            const el = this.$refs.list;
            if (!el) return;
            el.scrollBy({ left: dir * Math.max(180, el.clientWidth * 0.7), behavior: 'smooth' });
        },

        onWheel(e) {
            const el = this.$refs.list;
            if (!el || el.scrollWidth <= el.clientWidth) return;
            // Só sequestra o wheel quando o gesto é predominantemente vertical
            if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) {
                el.scrollLeft += e.deltaY;
                e.preventDefault();
            }
        },

        scrollActiveIntoView() {
            const el = this.$refs.list;
            if (!el) return;
            this.reveal(el.querySelector('.mad-tab-active, .mad-tab[aria-selected="true"]'));
        },

        // Traz a aba para a área útil, longe do esmaecimento. Também no foco por
        // teclado (Tab): o navegador rolava só o mínimo e a aba ficava apagada.
        reveal(tab, again) {
            const el = this.$refs.list;
            if (!el || !tab || !el.contains(tab)) return;
            const active = tab.closest('.mad-tab') || tab;
            this._revealed = again ? null : active;
            const pad = 16;
            const er = el.getBoundingClientRect();
            const ar = active.getBoundingClientRect();
            if (ar.left < er.left + pad) {
                el.scrollBy({ left: ar.left - er.left - pad, behavior: 'smooth' });
            } else if (ar.right > er.right - pad) {
                el.scrollBy({ left: ar.right - er.right + pad, behavior: 'smooth' });
            }
        },
    };
};

// CSS-escape de ids em seletores [data-row-id]/[data-card-id]. Os ids do grid
// carregam o FQCN da classe como prefixo (ex. "App\Control\Contab\Foo_1"), e a
// barra invertida é caractere de escape no CSS — sem escapar, o querySelector
// NÃO acha a linha: remove_row deixava linha fantasma e manage_row inseria
// duplicata em vez de substituir (issue #6).
// Elemento de UM grid específico (op.gridKey = classe do grid, vinda de
// manageRow/removeRow). Sem chave, ou grid ausente na página, cai no primeiro
// que casar — o comportamento histórico, que só acertava em tela com um grid.
window._madGridEl = function (gridKey, selector) {
    if (gridKey) {
        const wrap = document.querySelector('.mad-dg-wrap[data-grid-key="' + _madCssId(gridKey) + '"]');
        if (wrap) {
            const el = _madGridOwn(wrap, selector);
            if (el) return el;
        }
    }
    return document.querySelector(selector);
};

window._madCssId = function (id) {
    id = String(id);
    return (window.CSS && CSS.escape) ? CSS.escape(id) : id.replace(/["\\\]:.#>+~*^$=\s'/()\[]/g, '\\$&');
};

// Elementos de UMA grade, sem os da tela aberta numa linha dela
// (<mad-row-expand>, <mad-nav row>). A grade de dentro mora no tbody da de
// fora, ANTES do rodapé dela: o querySelector cru achava o rodapé, a paginação,
// as linhas e os totais da de dentro. `scope` é o .mad-dg-wrap ou o tbody.
// (tests/js/grid-row-expand.test.mjs)
window._madGridOwnAll = function (scope, selector) {
    if (!scope) return [];
    return Array.prototype.filter.call(scope.querySelectorAll(selector), function (el) {
        const attach = typeof el.closest === 'function' ? el.closest('tr.mad-dg-attach-row') : null;
        return !attach || !scope.contains(attach);
    });
};

window._madGridOwn = function (scope, selector) {
    if (!scope) return null;
    const first = scope.querySelector(selector);
    const attach = first && typeof first.closest === 'function' ? first.closest('tr.mad-dg-attach-row') : null;
    if (!attach || !scope.contains(attach)) return first;
    return _madGridOwnAll(scope, selector)[0] || null;
};

// manage_row: a linha salva/inserida pode estar fora da tela (grid longo, o
// usuário rolou até o fim antes de abrir a gaveta). Só a vista ativa rola —
// tabela e cards coexistem no DOM e a oculta tem offsetParent null.
function _madRevealRow(el) {
    if (el && el.offsetParent !== null && typeof el.scrollIntoView === 'function') {
        el.scrollIntoView({ block: 'nearest' });
    }
}

// manage_row com `cellError` ({ col, message }): a edição na célula foi recusada
// pelo servidor (mínimo, máximo, opção, regra do Model). A linha já voltou do
// banco; a célula ganha o contorno e o motivo, que somem no próximo redesenho
// da linha. O texto entra por textContent — vem de mensagem de validação.
// (tests/js/grid-cell-error.test.mjs)
window._madMarkCellError = function (row, err) {
    if (!row || !err || !err.col || !err.message) return false;
    const cell = row.querySelector('td[data-col="' + _madCssId(String(err.col)) + '"]');
    if (!cell) return false;
    cell.classList.add('mad-dg-cell-invalid');
    const note = document.createElement('div');
    note.className = 'mad-dg-cell-error';
    note.setAttribute('role', 'alert');
    note.textContent = String(err.message);
    cell.appendChild(note);
    return true;
};

// <mad-grid row-detail>: a 2a <tr> descritiva de um registro. Ela e irma da
// linha, entao remove_row/manage_row precisam apaga-la explicitamente — senao
// a descricao antiga sobrevive a exclusao ou duplica na edicao.
window._madRemoveRowDetail = function (rowId) {
    document
        .querySelectorAll('tr[data-detail-for="' + _madCssId(rowId) + '"]')
        .forEach(function (el) { el.remove(); });
};

// Linha anexada ao registro (form rápido do <mad-nav row>, tela do
// <mad-row-expand>): também é irmã da linha — o remove_row a leva junto.
window._madRemoveRowAttach = function (rowId) {
    document
        .querySelectorAll('tr.mad-dg-attach-row[data-attach-for="' + _madCssId(rowId) + '"]')
        .forEach(function (el) { el.remove(); });
};

// manage_row troca a <tr> e o chevron do <mad-row-expand> nasce fechado: se a
// tela da linha continua aberta logo abaixo, ele volta aberto.
window._madRowExpandKeep = function (tr) {
    const tbody = tr.parentElement;
    if (!tbody || !tbody.children) return;
    const id = tr.getAttribute('data-row-id');
    const open = Array.prototype.some.call(tbody.children, function (t) {
        return t.matches && t.matches('tr.mad-dg-attach-row') && t.getAttribute('data-attach-for') === id;
    });
    if (!open) return;
    const btn = tr.querySelector('.mad-dg-expand-btn');
    if (btn) btn.setAttribute('aria-expanded', 'true');
    tr.classList.add('mad-dg-row-expanded');
};

// Rodapé da grid ("1–15 de 40") depois que o remove_row tirou UMA linha da
// tela. Sem isto a Fila de Aprovação dizia "1–1 de 1" com a lista já vazia.
// Pura (tests/js/grid-remove-row-footer.test.mjs): recebe o texto atual do
// rodapé, quantas linhas sobraram NA PÁGINA e o tamanho da página; devolve:
//   { text }   ainda há linhas nesta página: fim do intervalo e total, um a menos
//   { empty }  era o último registro: o rodapé vira o "nenhum registro"
//   { page }   a página esvaziou mas há registros em outra: recarregar a página N
//   null       rodapé sem os três números (lista adiada, filtro obrigatório…)
window._madRangeAfterRemove = function (text, remaining, perPage) {
    const s = String(text || '');
    const nums = [];
    const re = /\d+(?:[.,]\d{3})*/g;
    let m;
    while ((m = re.exec(s)) !== null) {
        nums.push({ at: m.index, raw: m[0], n: parseInt(m[0].replace(/[.,]/g, ''), 10) });
    }
    if (nums.length !== 3) return null;
    const from = nums[0].n, to = nums[1].n, total = nums[2].n;
    const newTotal = Math.max(0, total - 1);
    if (newTotal === 0) return { empty: true };
    if (remaining <= 0) {
        const per = perPage > 0 ? perPage : Math.max(1, to - from + 1);
        const page = Math.floor((from - 1) / per) + 1;
        // Esvaziou a ÚLTIMA página → a anterior; senão a mesma (os registros
        // da página seguinte sobem para ela).
        return { page: (from - 1) >= newTotal ? Math.max(1, page - 1) : page };
    }
    // Troca só os NÚMEROS, no lugar — o resto do texto é a tradução do app.
    let out = '';
    let last = 0;
    [[nums[1], Math.max(from, to - 1)], [nums[2], newTotal]].forEach(function (pair) {
        out += s.slice(last, pair[0].at) + String(pair[1]);
        last = pair[0].at + pair[0].raw.length;
    });
    return { text: out + s.slice(last) };
};

// Par do _madRangeAfterRemove para o manage_row que INSERE uma linha (#75):
// "Após salvar" punha a linha nova na grid e o rodapé seguia "1–1 de 1" com 2
// linhas na tela. Pura (tests/js/grid-manage-row-footer.test.mjs): texto atual
// do rodapé, linhas NA PÁGINA depois da inserção e o modelo traduzido do
// rodapé (`data-range-tpl`, com __F__/__T__/__N__) para a lista que estava vazia.
window._madRangeAfterInsert = function (text, rowsOnPage, tpl) {
    const s = String(text || '');
    const nums = [];
    const re = /\d+(?:[.,]\d{3})*/g;
    let m;
    while ((m = re.exec(s)) !== null) {
        nums.push({ at: m.index, raw: m[0], n: parseInt(m[0].replace(/[.,]/g, ''), 10) });
    }
    if (nums.length === 3) {
        const from = nums[0].n, to = nums[1].n, total = nums[2].n;
        const newTotal = total + 1;
        const newTo = Math.min(newTotal, Math.max(to + 1, from + rowsOnPage - 1));
        let out = '';
        let last = 0;
        [[nums[1], newTo], [nums[2], newTotal]].forEach(function (pair) {
            out += s.slice(last, pair[0].at) + String(pair[1]);
            last = pair[0].at + pair[0].raw.length;
        });
        return { text: out + s.slice(last) };
    }
    if (tpl && rowsOnPage > 0) {
        return { text: String(tpl).replace('__F__', '1').replace('__T__', String(rowsOnPage)).replace('__N__', String(rowsOnPage)) };
    }
    return null;
};

// Relatório por janelas (#439): a próxima janela de linhas de UMA grid entra
// antes da sentinela (`tr[data-mad-window-more]`), que passa a levar o cursor
// da seguinte — ou sai, quando acabou. Resposta de um cursor que a grid não
// tem mais (filtrou ou ordenou enquanto a janela vinha) é descartada.
// Devolve as linhas novas e quais delas têm diretiva do Alpine: a linha
// enxuta (`td[data-k]`) e o seu detalhe não têm; cabeçalho e subtotal da
// quebra, sim. Tests: tests/js/grid-window-scroll.test.mjs.
window._madGridWindowApply = function (wrap, op) {
    const sentinel = wrap ? _madGridOwn(wrap, 'tr[data-mad-window-more]') : null;
    if (!sentinel || !op) return null;
    if (op.from !== undefined && op.from !== null
        && String(op.from) !== sentinel.getAttribute('data-mad-window-more')) {
        return null;
    }
    const prev = sentinel.previousElementSibling;
    sentinel.insertAdjacentHTML('beforebegin', op.html || '');
    const rows = [];
    for (let el = prev ? prev.nextElementSibling : sentinel.parentNode.firstElementChild;
        el && el !== sentinel; el = el.nextElementSibling) {
        rows.push(el);
    }
    if (op.more) sentinel.setAttribute('data-mad-window-more', String(op.more));
    else sentinel.remove();

    const compact = function (tr) {
        const td = tr.firstElementChild;
        if (!td) return true;
        if (td.hasAttribute('data-k')) return true;
        return tr.classList.contains('mad-dg-row-detail') && !td.hasAttribute(':colspan');
    };
    return { rows: rows, alpine: rows.filter(function (tr) { return !compact(tr); }), more: !!op.more };
};

// Aplica o _madRangeAfterInsert no rodapé de UMA grid (`.mad-dg-wrap`).
window._madGridFooterAfterInsert = function (wrap) {
    if (!wrap) return;
    const info = _madGridOwn(wrap, '.mad-dg-info');
    if (!info) return;
    const rows = _madGridOwnAll(wrap, '.mad-dg-body tr[data-row-id]').length;
    const act = _madRangeAfterInsert(info.textContent.trim(), rows, info.getAttribute('data-range-tpl') || '');
    if (act && act.text !== undefined) info.textContent = act.text;
};

// Aplica o _madRangeAfterRemove no rodapé de UMA grid (`.mad-dg-wrap`).
window._madGridFooterAfterRemove = function (wrap) {
    if (!wrap) return;
    const info = _madGridOwn(wrap, '.mad-dg-info');
    if (!info) return;
    const remaining = _madGridOwnAll(wrap, '.mad-dg-body tr[data-row-id]').length;
    const perSel = _madGridOwn(wrap, '.mad-dg-per-page select');
    const act = _madRangeAfterRemove(info.textContent, remaining, perSel ? (parseInt(perSel.value, 10) || 0) : 0);
    if (!act) return;
    if (act.text !== undefined) {
        info.textContent = act.text;
        return;
    }
    if (act.empty) {
        // O "nenhum registro" já vem traduzido na linha vazia da própria grid.
        const msg = _madGridOwn(wrap, '.mad-dg-empty-row .mad-dg-empty-inner > span');
        info.textContent = msg ? msg.textContent.trim() : '';
        const nav = _madGridOwn(wrap, '.mad-pagination');
        if (nav) nav.style.display = 'none';
        return;
    }
    if (act.page) {
        wrap.dispatchEvent(new CustomEvent('mad-dg-page', { detail: { page: act.page } }));
    }
};

// Rodapé de TOTAIS da grid (`<tfoot class="mad-dg-foot">`). O servidor manda a
// op `grid_totals` ({ gridKey, totals: { chaveDaColuna: html } }) quando o
// total muda sem a grade ser redesenhada: troca só o conteúdo dos
// [data-mad-total] DESTA grade. O html é o mesmo que o Blade escreve no render.
// (tests/js/grid-totals-refresh.test.mjs)
window._madApplyGridTotals = function (wrap, totals) {
    if (!wrap || !totals) return 0;
    let n = 0;
    _madGridOwnAll(wrap, 'tfoot.mad-dg-foot [data-mad-total]').forEach(function (el) {
        const key = el.getAttribute('data-mad-total');
        if (Object.prototype.hasOwnProperty.call(totals, key)) {
            el.innerHTML = String(totals[key]);
            n++;
        }
    });
    return n;
};

// Uma linha mudou sem a grade recarregar (manage_row / remove_row) e a
// resposta não trouxe o total novo: o rodapé ficaria com a soma de antes. Pede
// só o rodapé à própria grade (ação onMadGridTotals), uma vez por rajada de ops.
// Grade sem rodapé de totais não pede nada.
window._madGridTotalsStale = function (wrap, ops) {
    if (!wrap || !_madGridOwn(wrap, 'tfoot.mad-dg-foot [data-mad-total]')) return false;
    const key = wrap.getAttribute('data-grid-key') || '';
    const answered = Array.isArray(ops) && ops.some(function (o) {
        return o && o.op === 'grid_totals' && (!o.gridKey || o.gridKey === key);
    });
    if (answered) return false;
    clearTimeout(wrap._madTotalsTimer);
    wrap._madTotalsTimer = setTimeout(function () {
        if (wrap.isConnected === false) return;
        wrap.dispatchEvent(new CustomEvent('mad-dg-call', { detail: { method: 'onMadGridTotals', params: [] } }));
    }, 80);
    return true;
};

// Quantidade de registros na linha expansível (<mad-row-expand show-count>,
// fórum #659). O número é da grade DE FORA e muda quando algo entra ou sai da
// grade aberta DENTRO da linha: aí a de fora pede só o número daquela linha
// (ação onMadRowCount) e o servidor responde com a op `row_count`.
// (tests/js/grid-row-expand.test.mjs)
//   _madRowCountOwner(el) { wrap, id } da linha em cuja tela `el` está: a linha
//                         anexada, ou o cartão de onde a cortina abriu; null
//                         fora de uma tela de linha, ou sem número na tela
//   _madRowCountOff(op)   a linha do manage_row estava sem número? Então fica
//                         sem: sozinha ela poderia ganhar um que a página não deu
//   _madRowCountStale(el) pede o número de novo, uma vez por rajada
//   _madApplyRowCount(op) escreve o número, a seta apagada e o nome do botão
window._madRowCountOwner = function (el) {
    if (!el || typeof el.closest !== 'function') return null;
    let wrap = null;
    let id = null;
    const attach = el.closest('tr.mad-dg-expand-row');
    if (attach) {
        id = attach.getAttribute('data-attach-for');
        wrap = attach.closest('.mad-dg-wrap');
    } else {
        const inner = el.closest('.mad-dg-wrap');
        const owner = inner ? (window._madExpandOwners || {})[inner.getAttribute('data-grid-key') || ''] : null;
        if (!owner) return null;
        id = owner.id;
        wrap = document.querySelector('.mad-dg-wrap[data-grid-key="' + _madCssId(owner.key) + '"]');
    }
    if (!wrap || !id) return null;
    // Sem número na linha (opção desligada, ou não dava para garantir) não há o que atualizar.
    return _madRowCountButtons(id).length ? { wrap: wrap, id: id } : null;
};

// O botão da linha e o do cartão do mesmo registro, quando têm número.
window._madRowCountButtons = function (rowId) {
    const css = _madCssId(rowId);
    return Array.prototype.slice.call(document.querySelectorAll(
        'tr[data-row-id="' + css + '"] .mad-dg-expand-btn--count, [data-card-id="' + css + '"] .mad-dg-expand-btn--count'
    ));
};

window._madRowCountOff = function (op) {
    const css = _madCssId(op.rowId);
    const own = document.querySelectorAll('tr[data-row-id="' + css + '"] .mad-dg-expand-btn, [data-card-id="' + css + '"] .mad-dg-expand-btn');
    if (own.length) return _madRowCountButtons(op.rowId).length === 0;
    // Linha nova: vale o que as outras da página mostram.
    const body = _madGridEl(op.gridKey, '.mad-dg-body');
    const wrap = body && body.closest ? body.closest('.mad-dg-wrap') : null;
    const all = wrap ? Array.prototype.slice.call(_madGridOwnAll(wrap, '.mad-dg-expand-btn')) : [];
    return all.length > 0 && !all.some(function (b) { return b.classList.contains('mad-dg-expand-btn--count'); });
};

window._madRowCountStale = function (el) {
    const owner = _madRowCountOwner(el);
    if (!owner) return false;
    const wrap = owner.wrap;
    const key = wrap.getAttribute('data-grid-key') || '';
    // A linha é `App\\Control\\ClienteList_7`; a chave da grade, `App_Control_ClienteList`.
    const id = owner.id.replace(/\\/g, '_').indexOf(key + '_') === 0 ? owner.id.slice(key.length + 1) : owner.id;
    wrap._madCountTimers = wrap._madCountTimers || {};
    clearTimeout(wrap._madCountTimers[id]);
    wrap._madCountTimers[id] = setTimeout(function () {
        delete wrap._madCountTimers[id];
        if (wrap.isConnected === false) return;
        wrap.dispatchEvent(new CustomEvent('mad-dg-call', { detail: { method: 'onMadRowCount', params: [id] } }));
    }, 80);
    return true;
};

window._madApplyRowCount = function (op) {
    if (!op || !op.rowId) return 0;
    const known = op.count !== null && op.count !== undefined;
    const btns = _madRowCountButtons(op.rowId);
    btns.forEach(function (btn) {
        const n = btn.querySelector('.mad-dg-expand-count');
        if (known && n) {
            n.textContent = String(op.text);
        } else {
            // Sem número, a seta é a de sempre.
            if (n) n.remove();
            btn.classList.remove('mad-dg-expand-btn--count');
        }
        if (known && Number(op.count) === 0) btn.classList.add('mad-dg-expand-btn--empty');
        else btn.classList.remove('mad-dg-expand-btn--empty');
        const label = op.label || btn.getAttribute('title');
        if (label) btn.setAttribute('aria-label', String(label));
    });
    return btns.length;
};

// Total que uma grade mostra no rodapé ("1–15 de 40" → 40; vazia → 0): é por ele
// que se sabe se o redesenho da tela de dentro incluiu ou tirou registro.
window._madGridShownTotal = function (wrap) {
    const info = _madGridOwn(wrap, '.mad-dg-info');
    const nums = info ? String(info.textContent || '').replace(/(\d)[.,\u00a0\u202f ](?=\d{3}(?!\d))/g, '$1').match(/\d+/g) : null;
    return nums ? parseInt(nums[nums.length - 1], 10) : _madGridOwnAll(wrap, '.mad-dg-body tr[data-row-id]').length;
};

// manage_row numa grade com quebra (`group-by`, fórum #506). A <tr> avulsa não
// sabe em que grupo entra: posta no topo ficava fora de qualquer grupo (sem o
// cabeçalho, quando o grupo ainda não estava na tela), a edição que trocava o
// campo da quebra deixava a linha no grupo antigo, e contagem, subtotais e
// total geral ficavam os de antes até o F5. A grade relê a página em que está
// (onPage, com os filtros, a busca e a ordem de agora — a mesma releitura do
// auto-refresh) e a linha salva ganha o destaque de sempre quando volta.
//
// Só quando a gravação veio de FORA da grade (cortina, janela, outra tela). A
// resposta da própria grade (edição na célula, ação da linha) segue trocando a
// linha no lugar: quem está editando célula não perde o editor aberto, e a
// ação da grade que precisa de mais redesenha a grade ela mesma.
//   _madGridGroupedWrap(op, row, scope)  a .mad-dg-wrap da op, se ela tem
//                                 quebra (`data-mad-dg-group-page`, a página
//                                 atual) e a resposta não é dela (`scope`)
//   _madGridGroupedReload(wrap, op) true = a releitura vai sair (uma por grade
//                                 a cada rajada de ops); false = sem componente
//                                 ou wire — o chamador segue o caminho de
//                                 sempre (a linha avulsa).
// (tests/js/grid-group-manage-row.test.mjs, tests/e2e/grid-group-manage-row.e2e.mjs)
window._madGridGroupedWrap = function (op, row, scope) {
    let wrap = row && typeof row.closest === 'function' ? row.closest('.mad-dg-wrap') : null;
    if (!wrap) {
        const tbody = _madGridEl(op && op.gridKey, '.mad-dg-body');
        wrap = tbody && typeof tbody.closest === 'function' ? tbody.closest('.mad-dg-wrap') : null;
    }
    if (!wrap || !wrap.hasAttribute('data-mad-dg-group-page')) return null;
    if (scope && typeof scope.contains === 'function' && scope.contains(wrap)) return null;
    // A op que a grade guardou (editor aberto na linha) volta sem escopo: só
    // relê se ela já tinha vindo de fora (`_madGrouped`, marcada ao guardar).
    if (op && op._released && !op._madGrouped) return null;
    return wrap;
};

window._madGridGroupedReload = function (wrap, op) {
    const comp = wrap && typeof wrap.closest === 'function' ? wrap.closest('[mad-component]') : null;
    if (!comp || !window.MadWire || typeof window.MadWire.call !== 'function') return false;
    // Várias linhas na mesma resposta (gravação em lote): uma releitura só.
    if (wrap._madGroupReload) {
        wrap._madGroupReload.push(op);
        return true;
    }
    const batch = wrap._madGroupReload = [op];
    const page = parseInt(wrap.getAttribute('data-mad-dg-group-page'), 10) || 1;
    const key = wrap.getAttribute('data-grid-key') || '';
    const compId = comp.getAttribute('mad-id') || '';
    setTimeout(function () {
        wrap._madGroupReload = null;
        Promise.resolve(window.MadWire.call(comp, 'onPage', [page])).then(function (r) {
            if (r && r.ok === false) return;
            // O componente foi redesenhado: a grade de agora, não a de antes.
            const live = compId ? document.querySelector('[mad-id="' + _madCssId(compId) + '"]') : null;
            const grid = (live && key ? live.querySelector('.mad-dg-wrap[data-grid-key="' + _madCssId(key) + '"]') : null)
                || (live ? live.querySelector('.mad-dg-wrap') : null);
            if (!grid) return;
            batch.forEach(function (o) {
                const sel = _madCssId(o.rowId);
                const tr = _madGridOwn(grid, 'tr[data-row-id="' + sel + '"]');
                [[tr, 'mad-dg-row-highlight'],
                 [_madGridOwn(grid, '[data-card-id="' + sel + '"]'), 'mad-dg-card-highlight-anim']].forEach(function (pair) {
                    const el = pair[0];
                    if (!el) return;
                    el.classList.add(pair[1]);
                    setTimeout(function () { el.classList.remove(pair[1]); }, 2500);
                    _madRevealRow(el);
                });
                if (tr && o.cellError) _madMarkCellError(tr, o.cellError);
            });
        });
    }, 0);
    return true;
};

// Cabeçalho × 1ª linha (fórum #521). Quem fica com a sobra da largura e quem
// encolhe ao conteúdo sai das linhas da página (GridColumn::assignShapes): a
// grade aberta vazia desenhou o cabeçalho sem nenhuma. O 1º registro salvo na
// cortina entrava só com a <tr> e o "Cod." ficava com um terço da tabela até
// reabrir a tela. `heads` (manage_row) = as classes de largura de cada <th>
// para a página só com aquela linha, na ordem das colunas; com a linha
// sozinha na página, o cabeçalho fica o que o servidor desenharia ao reabrir.
// Com mais linhas, o cabeçalho de antes continua (ele já veio delas).
//   _madGridHeadShapes(wrap, heads)  true = o cabeçalho foi trocado
// (tests/js/grid-first-row-shape.test.mjs)
window._madGridHeadShapes = function (wrap, heads) {
    const SHAPES = ['mad-dg-col-grow', 'mad-dg-col-flex', 'mad-dg-col-fit'];
    if (!wrap || !Array.isArray(heads) || !heads.length) return false;
    if (_madGridOwnAll(wrap, 'tbody.mad-dg-body tr.mad-dg-row[data-row-id]').length !== 1) return false;
    const ths = _madGridOwnAll(wrap, 'thead th.mad-dg-th').filter(function (th) {
        return /(^|\s)mad-dg-th-align-/.test(th.className);
    });
    if (ths.length !== heads.length) return false;
    ths.forEach(function (th, i) {
        SHAPES.forEach(function (c) { th.classList.remove(c); });
        String(heads[i] || '').split(/\s+/).forEach(function (c) {
            if (SHAPES.indexOf(c) !== -1) th.classList.add(c);
        });
    });
    return true;
};

// Edição na célula × redesenho da linha (framework#175). A resposta de um
// salvamento (ou de outra ação) pode chegar com o usuário JÁ digitando de novo
// na mesma linha. Trocar a <tr> ali apagava a digitação — e o `blur` do campo
// arrancado do documento gravava o que estivesse nele. Quem sabe se há editor
// aberto é a própria grade (madDataGrid, em mad-ui.js):
//   _madGridHoldRow(tr, op)  true = a grade guardou a op e aplica quando o
//                            editor fechar (volta por Mad.applyOps, `_released`);
//   _madGridRowGone(tr)      a linha vai sair (remove_row): a grade larga o
//                            editor e a op guardada dela, sem gravar.
// (tests/js/grid-cell-edit-race.test.mjs)
window._madGridData = function (wrap) {
    if (!wrap || !window.Alpine || typeof window.Alpine.$data !== 'function') return null;
    try { return window.Alpine.$data(wrap) || null; } catch (e) { return null; }
};

window._madGridHoldRow = function (row, op) {
    if (!row || !op || op._released || typeof row.closest !== 'function') return false;
    const data = _madGridData(row.closest('.mad-dg-wrap'));
    return !!(data && typeof data.holdRowOp === 'function'
        && data.holdRowOp(row.getAttribute('data-row-id'), op));
};

window._madGridRowGone = function (row) {
    if (!row || typeof row.closest !== 'function') return;
    const data = _madGridData(row.closest('.mad-dg-wrap'));
    if (data && typeof data.rowGone === 'function') data.rowGone(row.getAttribute('data-row-id'));
};

// A detail carrega `:colspan="visibleColCount()"` (Alpine). Sem o initTree ela
// entraria com colspan 1 e a linha descritiva sairia espremida na 1a coluna.
window._madInitRowDetail = function (rowId) {
    if (!window.Alpine) return;
    document
        .querySelectorAll('tr[data-detail-for="' + _madCssId(rowId) + '"]')
        .forEach(function (el) { Alpine.initTree(el); });
};

// Localiza o <select> de um campo pelo `name`. Dois detalhes que um
// querySelector ingênuo erra:
//  - seleção múltipla renderiza name="X[]" (select-check, dbmulti-search…);
//  - com dois componentes abertos (drawer sobre a tela), o mesmo name pode
//    existir duas vezes — `scope` é o mad-id de quem deve receber a operação.
window._madFindSelect = function (name, scope) {
    const n = _madCssId(name);
    const sel = `select[name="${n}"], select[name="${n}[]"]`;
    if (scope) {
        const host = document.querySelector(`[mad-id="${_madCssId(scope)}"]`);
        const hit  = host && host.querySelector(sel);
        if (hit) return hit;
    }
    return document.querySelector(sel);
};

// Campo `<mad-seek>` (.mad-dbseek-field) dono do hidden `name` — alvo do
// combo_add_option quando o "Novo" do seek abriu o cadastro. Mesmo critério de
// escopo do _madFindSelect.
window._madFindSeek = function (name, scope) {
    const sel = `.mad-dbseek-field input[type="hidden"][name="${_madCssId(name)}"]`;
    let hit = null;
    if (scope) {
        const host = document.querySelector(`[mad-id="${_madCssId(scope)}"]`);
        hit = host && host.querySelector(sel);
    }
    hit = hit || document.querySelector(sel);
    return hit ? hit.closest('.mad-dbseek-field') : null;
};

// Aviso guardado para a próxima página (Mad._flashBeforeLeaving / _replayFlash).
const MAD_FLASH_KEY = 'mad:flash';

// ─── Namespace principal ─────────────────────────────────────────────────────

const Mad = {

    // ── Configuração ──────────────────────────────────────────────────────────

    contentTarget : '#mad_main',
    onlineTarget  : '#mad_partial',
    debug         : false,
    language      : 'pt',
    // Texto do MadLoader no idioma do app (MAD_I18N vem no <head>, antes deste script).
    waitMessage   : madT('wait', 'Aguarde...'),

    // ── Abas internas (<mad-tab-bar>) ─────────────────────────────────────────
    // Com use_tabs ligado, TODA tela vai pro MadTabs: link de menu/boot abre
    // (ou reativa) uma aba; navegacao de dentro da tela (Novo/Editar/voltar)
    // troca o conteudo da aba ativa. Desligado, nada muda: #mad_main direto.

    _tabsOn() {
        return !!(window.MadTabs && window.MadTabs.enabled);
    },

    /**
     * Entrada do histórico de uma aba do <mad-dashboard-tabs> (state.madTab,
     * sem `url`) cuja tela já saiu da página: o usuário foi para outra tela e
     * voltou. true = o voltar tem que carregar a tela da casca (a URL da
     * entrada traz a aba); false = não é entrada de aba, ou a casca está na
     * tela e troca a aba sozinha (fw#633).
     */
    _dbTabsGone(state) {
        const t = state && !state.url ? state.madTab : null;
        if (!t || !t.name) return false;
        const live = (window.__madDbTabsRoot || {})[t.name];
        return !(live && live.root && live.root.isConnected !== false && (!t.path || t.path === live.path));
    },

    /** Fragmento e um overlay (drawer/modal)? Esses nunca viram aba. */
    _isOverlayHtml(html) {
        if (!html || html.indexOf('data-mad-wrapper') === -1) return false;
        const tmp = document.createElement('div');
        tmp.innerHTML = html;
        const w = tmp.querySelector('[data-mad-wrapper]');
        return !!(w && (w.dataset.madWrapper === 'drawer' || w.dataset.madWrapper === 'modal'));
    },

    /** Metadado da tela no fragmento (MadAppController): classe e titulo declarado. */
    _tabMeta(res) {
        const h = res && res.headers;
        let cls = '', title = '';
        if (h) {
            cls = h.get('X-Mad-Class') || '';
            title = h.get('X-Mad-Title') || '';
            if (title) { try { title = decodeURIComponent(title); } catch (e) { title = ''; } }
        }
        return { cls, label: title || null };
    },

    /**
     * Resposta de uma AÇÃO aberta pela URL (`/app/<tela>/onAlgo`) que não
     * desenhou tela nenhuma — só o `<script>` dos ops (aviso, diálogo, toast,
     * redirect). O servidor marca com `X-Mad-Ops-Only: 1` (fw#386). Os ops
     * rodam e a tela aberta fica; trocá-la pelo fragmento deixava o conteúdo
     * em branco. Devolve true quando tratou.
     */
    _opsOnly(res, html) {
        if (!res || !res.headers || res.headers.get('X-Mad-Ops-Only') !== '1') return false;
        const box = document.createElement('div');
        box.hidden = true;
        box.innerHTML = html;
        document.body.appendChild(box);
        this._rerunScripts(box);
        setTimeout(() => box.remove(), 0);
        return true;
    },

    /**
     * Entrega um fragmento de TELA: aba nova (opts.tab — menu/boot) ou
     * conteudo principal (#mad_main, ou a aba ativa quando as abas estao
     * ligadas). Overlays seguem o fluxo de sempre do chamador.
     */
    _deliver(html, url, res, opts) {
        opts = opts || {};
        const meta = this._tabMeta(res);
        if (this._tabsOn() && !this._isOverlayHtml(html)) {
            const payload = { url: url || null, cls: opts.cls || meta.cls, label: meta.label, html };
            // Voltar/avançar do navegador: a aba que mostra (ou que é) a rota
            // passa a mostrar ESTA tela, em vez de só ser reativada.
            if (opts.history) payload.history = true;
            if (opts.tab) window.MadTabs.open(payload);
            else          window.MadTabs.navigate(payload);
            return;
        }
        // Gaveta/modal com rota própria aberta pela navegação interna (menu,
        // Mad.navigate, link, "Ir para…") com abas abertas: abre por cima da
        // aba ativa, como pelo botão da lista. Ia para o #mad_main — que, com
        // as abas ligadas, É o container das abas — e o innerHTML apagava
        // todas; ao fechar, tela em branco (fw#644). A URL não muda: as abas
        // continuam como estavam. Sem aba aberta, e no boot pela URL (que não
        // passa aqui), a camada segue sendo a tela (fw#393/#638).
        if (this._tabsOn() && this._tabPanesOpen() && this._isOverlayHtml(html)) {
            this._openOverlay(html);
            return;
        }
        // A classe vai junto para o menu do tema achar o módulo da tela
        // quando a rota não está no menu (/app/grupos/novo).
        this._injectFull(html, url, { history: !!opts.history, cls: opts.cls || meta.cls });
    },

    /** Injeta e reinicializa um fragmento num container (aba ou #mad_main). */
    _injectInto(el, html, url, opts) {
        if (!el) return;
        // Tela NOVA: aba pendente de um redesenho anterior não vale para ela.
        this._uiPendingTabs = [];
        el.innerHTML = html;
        this._reinit(el);
        try {
            window.dispatchEvent(new CustomEvent('mad:navigated', { detail: {
                el, url: url || null,
                cls: (opts && opts.cls) || null, history: !!(opts && opts.history),
            } }));
        } catch (e) {}
    },

    // ── Navegação completa ────────────────────────────────────────────────────

    /**
     * Carrega uma página completa via AJAX.
     * Equivale a __mad_load_page().
     */
    /**
     * Navegação SPA para uma ROTA AMIGÁVEL (/app/slug). Busca o fragmento
     * com X-Mad-Partial (senão o resolver devolve o casco inteiro),
     * injeta no #mad_main e atualiza a URL (pushState). 100% MAD —
     * roteia os links de menu sem runtime legado.
     */
    /**
     * Container do Teste Online em repouso: o nginx de fallback devolve a
     * pagina "em repouso" INTEIRA (200 + header X-Mad-Offline:1) para
     * qualquer fetch — inclusive os parciais (X-Mad-Partial). Injetar esse
     * casco no #mad_main encaixaria a tela de repouso dentro do app. Detecta
     * o header e recarrega a pagina toda. Retorna true se offline (o chamador
     * deve abortar a injecao).
     */
    _offline(res) {
        if (res && res.headers && res.headers.get('X-Mad-Offline') === '1') {
            window.location.reload();
            return true;
        }
        return false;
    },

    /**
     * A resposta é um ARQUIVO (PDF, planilha, imagem) e não uma tela? Vale para
     * `Content-Disposition: attachment` e para qualquer tipo que não seja HTML,
     * texto puro, JavaScript ou JSON. Só respostas de sucesso: erro segue o fluxo de erro.
     */
    _fileResponse(res) {
        if (!res || !res.ok || !res.headers) return false;
        const cd = String(res.headers.get('Content-Disposition') || '');
        if (/^\s*attachment/i.test(cd)) return true;
        const ct = String(res.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase();
        if (ct === '') return false;
        return !/^(text\/(html|plain|javascript)|application\/(json|javascript|xhtml\+xml|[\w.-]+\+json))$/.test(ct);
    },

    /**
     * Abre um DOCUMENTO (o PDF de `/app/docs/...`, um arquivo) numa aba do
     * navegador. É o que o clique de uma ação que aponta para um documento chama
     * (MadAction::jsDocument) e o que a navegação faz quando a resposta é
     * arquivo: encaixada na aba do app, ela aparecia como texto ilegível.
     *
     * Navegador que recusa a aba nova — a regra quando a abertura vem DEPOIS de
     * um fetch (Mad.go recebendo o PDF, op `redirect` de um método da tela): o
     * clique do usuário já expirou. Nunca troca a aba do app pelo arquivo (o
     * `location.assign` de antes fazia o app sumir, e no Teste Online do Studio
     * derrubava a ponte do iframe): mostra um aviso com "Abrir documento", que
     * é um clique novo e o navegador libera, e "Baixar".
     */
    openDocument(url) {
        if (!url) return;
        if (this._openDocumentTab(url)) return;
        this._documentBlocked(url);
    },

    /** window.open numa aba nova; false quando o navegador recusa. */
    _openDocumentTab(url) {
        let win = null;
        try { win = window.open(url, '_blank'); } catch (e) { win = null; }
        if (!win) return false;
        try { win.opener = null; } catch (e) {}
        return true;
    },

    /** Aviso da aba recusada: o documento abre (ou baixa) no clique do usuário. */
    _documentBlocked(url) {
        MadDialog.show({
            type: 'info',
            icon: 'file-text',
            title: madT('doc_ready', 'Documento pronto'),
            message: madT('doc_popup_blocked', 'O navegador não deixou abrir o documento em outra aba. Clique em <strong>Abrir documento</strong> para ver ou em <strong>Baixar</strong> para salvar o arquivo.'),
            buttons: [
                { label: madT('close', 'Fechar'), type: 'secondary', callback: null },
                { label: madT('download', 'Baixar'), type: 'secondary', callback: () => this._downloadDocument(url) },
                // Recusada até no clique (iframe sem permissão de pop-up): baixa.
                { label: madT('doc_open', 'Abrir documento'), type: 'primary',
                  callback: () => { if (!this._openDocumentTab(url)) this._downloadDocument(url); } },
            ],
        });
    },

    /** Baixa o arquivo por um link `download` (mesma origem): a aba do app fica. */
    _downloadDocument(url) {
        const a = document.createElement('a');
        a.href = url;
        a.setAttribute('download', '');
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        if (a.parentNode) a.parentNode.removeChild(a);
    },

    /**
     * Resposta de erro do servidor (500 com a página de erro do Laravel, fatal
     * do PHP, 4xx com HTML). Antes esse corpo era injetado no #mad_main e
     * destruía o layout — ou sumia. Agora abre o MadErrorModal (90vw × 90vh)
     * com a página renderizada, o texto e o markdown pro agente de IA.
     *
     * Retorna true se o erro foi tratado (o chamador deve abortar a injeção).
     */
    _httpError(res, text, ctx) {
        if (!res) return false;
        const body = String(text || '');
        // 200 com fatal do PHP (display_errors=on) também é erro pra nós.
        const fatal200 = res.ok
            && /^\s*(<br\s*\/?>)?\s*(Fatal error|Parse error)\s*:/i.test(body.slice(0, 400));
        const excPage = !!(window.MadErrorModal && window.MadErrorModal.isErrorPage(body));
        // 4xx "normal" (403 do guard, 404) continua no fluxo antigo — só 5xx e
        // página de exception viram modal de erro.
        if (!fatal200 && res.status < 500 && !(res.status >= 400 && excPage)) return false;
        if (!window.MadErrorModal) {
            console.error('[Mad] HTTP', res.status, res.url, text);
            MadDialog.show({ type: 'error', title: madT('error_status', 'Erro :status', { status: res.status }), message: madT('request_failed_server', 'A requisição falhou no servidor.') });
            return true;
        }
        window.MadErrorModal.showResponse(res, text, Object.assign({ source: 'Mad', method: 'GET' }, ctx || {}));
        return true;
    },

    async navigate(url, callback, opts) {
        // Aviso ao sair com alteração não salva (fw#632, MadLeaveGuard).
        const leave = typeof MadLeaveGuard !== 'undefined' ? MadLeaveGuard.beforeNavigate(opts) : null;
        if (leave && !(await leave)) return;
        url = this._withAppBase(url);
        MadLoader.show();
        this._navBusy++;
        try {
            const res  = await fetch(url, { headers: { 'X-Mad-Partial': '1' } });
            if (this._offline(res)) return;
            if (this._fileResponse(res)) { this.openDocument(url); return; }
            const html = await this._html(res);
            if (this._httpError(res, html, { url: url, method: 'GET', source: 'Mad.navigate' })) return;
            // opts.tab: veio de link de menu → aba nova (quando as abas estao ligadas).
            this._deliver(html, url, res, opts);
            if (typeof callback === 'function') callback(html);
        } catch (e) {
            this._onError(e);
        } finally {
            this._navBusy--;
            MadLoader.hide();
        }
    },

    /**
     * opts.history: a navegação veio do voltar/avançar do NAVEGADOR (popstate).
     * O pedido leva X-Mad-History — a listagem reabre na página, ordem, busca
     * e filtros em que o usuário a deixou (MadDataGrid::HISTORY_HEADER) — e a
     * URL não é empilhada de novo: o navegador já está nessa entrada.
     */
    async load(url, callback, opts) {
        opts = opts || {};
        // Clique de menu: com as abas ligadas vira aba nova (tab: true). O
        // voltar do navegador (history) já passou pelo MadLeaveGuard.onPopstate.
        const leave = (opts.history || typeof MadLeaveGuard === 'undefined') ? null : MadLeaveGuard.beforeNavigate({ tab: true });
        if (leave && !(await leave)) return;
        url = this._withAppBase(url);
        // Rota amigável (/app/...) vai direto com X-Mad-Partial (senão o
        // resolver devolve o casco). URL em formato de query (?class=) é
        // reescrita pra /app/* pelo shim de fetch (mad-web-routing.js).
        const friendly = this._isFriendlyUrl(url);
        const headers = {};
        if (friendly)     headers['X-Mad-Partial'] = '1';
        if (opts.history) headers['X-Mad-History'] = '1';

        MadLoader.show();
        this._navBusy++;
        try {
            const res  = await fetch(url, Object.keys(headers).length ? { headers } : undefined);
            if (this._offline(res)) return;
            if (this._fileResponse(res)) { this.openDocument(url); return; }
            const html = await this._html(res);
            if (this._httpError(res, html, { url: url, method: 'GET', source: 'Mad.load' })) return;
            if (this._opsOnly(res, html)) return;

            // Mad.load = clique de menu (runtime legado / ?class=): com as abas
            // ligadas vira aba nova. A classe vem do header X-Mad-Class; no
            // formato ?class= ainda da pra extrair da propria URL.
            const parsed = url.indexOf('class=') >= 0 ? this._parseClassMethodParams(url) : null;
            this._deliver(html, url, res, { tab: true, cls: parsed && parsed.cls ? parsed.cls : '', history: !!opts.history });
            if (typeof callback === 'function') callback(html);
        } catch (e) {
            this._onError(e);
        } finally {
            this._navBusy--;
            MadLoader.hide();
        }
    },

    /**
     * Boot do conteúdo no shell em modo web (rota amigável).
     *
     * Diferente de Mad.load()/__mad_load_page: NÃO transforma a URL em
     * index.php?class=... e NÃO faz pushState. Busca a URL ATUAL (amigável,
     * ex.: /app/usuarios) com o header X-Mad-Partial e injeta o fragmento no
     * #mad_main — a URL amigável permanece intacta na barra.
     *
     * Usado pelo shell renderizado por AppRouteResolver::renderShell (web mode).
     */
    // ── Assets sob demanda (fw#603) ────────────────────────────────────────
    // O casco publica window.MadLazyAssets = [{ test:[...], css:[...], js:[...] }]
    // (shell/partials/libraries.blade.php): TinyMCE, FullCalendar, ECharts,
    // C3/D3 e os componentes gantt/planilha/conciliação/organograma/PDV. Todo
    // HTML que chega do servidor passa por ensureAssets() ANTES de ir para a
    // tela: o que ela usa (achado por um trecho do HTML, ex. "madGantt") é
    // baixado primeiro. Depois do 1º conteúdo, loadAllLazyAssets() traz o
    // resto em segundo plano, para HTML que entra por outro caminho.
    _lazyState: null,

    // Componentes do pacote que o casco de um app ANTIGO não registra (o
    // libraries.blade.php é do app e não vem no `composer update`): entram
    // na lista com a versão das URLs que o casco já publica.
    _LAZY_BUILTINS: [
        { test: ['madAgenda', 'mad-agenda'], css: ['lib/mad/mad-agenda.css'], js: ['lib/mad/mad-agenda.js'] },
    ],

    _lazyList() {
        const list = window.MadLazyAssets;
        if (!Array.isArray(list)) return null;
        if (!list.__madBuiltins) {
            const ver = (JSON.stringify(list).match(/fwver=([^"&\\]+)/) || [])[1] || '';
            const q = (u) => (ver ? u + '?fwver=' + ver : u);
            this._LAZY_BUILTINS.forEach((b) => {
                if (list.some((e) => (e.test || []).indexOf(b.test[0]) !== -1)) return;
                list.push({ test: b.test.slice(), css: b.css.map(q), js: b.js.map(q) });
            });
            Object.defineProperty(list, '__madBuiltins', { value: true });
        }
        return list;
    },

    _loadLazy(i) {
        const list = this._lazyList();
        if (!Array.isArray(list) || !list[i]) return Promise.resolve();
        this._lazyState = this._lazyState || {};
        if (this._lazyState[i]) return this._lazyState[i];
        const entry = list[i];
        const marker = document.querySelector('meta[name="mad-lazy-css"]');
        (entry.css || []).forEach((href) => {
            if (document.querySelector('link[data-mad-lazy="' + href + '"]')) return;
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = href;
            link.setAttribute('data-mad-lazy', href);
            // No lugar do marcador (antes do CSS do tema): a cascata fica a
            // mesma de quando o <link> vinha no casco.
            if (marker && marker.parentNode) marker.parentNode.insertBefore(link, marker);
            else document.head.appendChild(link);
        });
        // JS em sequência: c3 depende do d3, echarts-dark do echarts.
        const run = (entry.js || []).reduce((chain, src) => chain.then(() => new Promise((resolve) => {
            const s = document.createElement('script');
            s.src = src;
            s.async = false;
            s.onload = () => resolve();
            s.onerror = () => { console.error('[Mad] não carregou ' + src); resolve(); };
            document.head.appendChild(s);
        })), Promise.resolve());
        // Rede travada não segura a tela para sempre.
        this._lazyState[i] = Promise.race([run, new Promise((r) => setTimeout(r, 8000))]);
        return this._lazyState[i];
    },

    ensureAssets(html) {
        const list = this._lazyList();
        if (!Array.isArray(list) || typeof html !== 'string' || !html) return Promise.resolve();
        const wait = [];
        list.forEach((entry, i) => {
            if ((entry.test || []).some((t) => html.indexOf(t) !== -1)) wait.push(this._loadLazy(i));
        });
        return wait.length ? Promise.all(wait) : Promise.resolve();
    },

    loadAllLazyAssets() {
        const list = this._lazyList();
        if (!Array.isArray(list)) return Promise.resolve();
        return Promise.all(list.map((_, i) => this._loadLazy(i)));
    },

    /** Corpo da resposta como texto, com os assets que ele usa já carregados. */
    async _html(res) {
        const text = await res.text();
        try { await this.ensureAssets(text); } catch (e) {}
        return text;
    },

    async bootShell(url) {
        url = url || (window.location.pathname + window.location.search);
        // A entrada do histórico de quem abriu a tela pela URL (F5, link,
        // login) nasce sem state: o voltar depois de um Mad.go caía nela e o
        // popstate não recarregava nada — a barra voltava, a tela e o menu não.
        try {
            if (!(history.state && history.state.url)) {
                history.replaceState(Object.assign({}, history.state, { url }), '', window.location.href);
            }
        } catch (e) {}
        MadLoader.show();
        try {
            // O casco já pediu o conteúdo no <head>, em paralelo com o CSS/JS
            // (fw#603). Usa essa resposta uma vez só; sem ela (outra URL,
            // falha de rede), pede como sempre.
            const pre = window.__madBootPrefetch;
            window.__madBootPrefetch = null;
            let res = null;
            if (pre && pre.url === url && pre.res) {
                try { res = await pre.res; } catch (e) { res = null; }
            }
            if (!res) res = await fetch(url, { headers: { 'X-Mad-Partial': '1' } });
            if (this._offline(res)) return;
            const html = await this._html(res);
            if (this._httpError(res, html, { url: url, method: 'GET', source: 'Mad.bootShell' })) return;
            if (this._tabsOn() && !this._isOverlayHtml(html)) {
                // Tela aberta por URL/F5 vira aba (a URL ja e a atual: sem pushState).
                const meta = this._tabMeta(res);
                window.MadTabs.open({ url, cls: meta.cls, label: meta.label, html });
                return;
            }
            // Gaveta/modal pela URL com abas restauradas (fw#644): a camada
            // continua sendo a tela (nasce no conteúdo — fw#393/#638), mas num
            // host próprio — o innerHTML do #mad_main apagava os painéis das
            // abas, e a aba de destino ficava em branco ao fechar.
            if (this._tabsOn() && this._tabPanesOpen() && this._isOverlayHtml(html)) {
                const host = document.createElement('div');
                host.className = 'mad-route-layer-host';
                host.hidden = true;
                document.querySelector(this.contentTarget).appendChild(host);
                this._injectInto(host, html, null);
                return;
            }
            // url=null → _injectFull NÃO faz pushState → mantém a URL amigável.
            this._injectFull(html, null);
        } catch (e) {
            this._onError(e);
        } finally {
            MadLoader.hide();
            // Depois do 1º conteúdo, o resto dos assets sob demanda vem em
            // segundo plano (HTML que entra por outro caminho já os acha).
            setTimeout(() => { try { this.loadAllLazyAssets(); } catch (e) {} }, 300);
        }
    },

    /**
     * Extrai { cls, method, params } de uma URL em formato de query ?class=X&method=Y&...
     * Retorna null se a URL nao parece uma navegacao MAD.
     */
    _parseClassMethodParams(url) {
        try {
            const qIdx = url.indexOf('?');
            if (qIdx < 0) return null;
            const qs = new URLSearchParams(url.substring(qIdx + 1));
            const cls = qs.get('class');
            if (!cls) return null;
            const method = qs.get('method') || 'show';
            const params = {};
            qs.forEach((v, k) => {
                if (k === 'class' || k === 'method' || k === 'static') return;
                params[k] = v;
            });
            return { cls, method, params };
        } catch (e) {
            return null;
        }
    },

    // ── Roteamento web (driver=web) ───────────────────────────────────────────

    /** Base das rotas amigáveis (/app), sem barra final. Null fora do modo web. */
    _appBase() {
        return (window.MadShell && window.MadShell.appBase)
            ? String(window.MadShell.appBase).replace(/\/+$/, '')
            : null;
    },

    /**
     * Caminho de tela escrito fixo (`'/app/conta/configuracoes'`) num app
     * instalado em SUBPASTA (fórum #271): a base é `/<pasta>/app` e o pedido ia
     * para a raiz do domínio, que devolvia 404 ("Perfil" do menu do usuário,
     * mensagens do cabeçalho). Aqui o caminho ganha a pasta. App na raiz
     * (base `/app`), URL que já tem a base, endereço completo ou relativo:
     * como veio.
     */
    _withAppBase(url) {
        const b = this._appBase();
        if (!b || b === '/app' || typeof url !== 'string' || !/\/app$/.test(b)) return url;
        if (!/^\/app(?:[\/?#]|$)/.test(url)) return url;
        if (url.indexOf(b) === 0 && (url.length === b.length || '/?#'.indexOf(url.charAt(b.length)) >= 0)) return url;
        const pasta = b.slice(0, -'/app'.length);
        // Já com a pasta (`/app/public/...`). Pasta `/app` é ambígua: aí só a base inteira conta.
        if (pasta !== '/app' && (url === pasta || url.indexOf(pasta + '/') === 0)) return url;
        return pasta + url;
    },

    /** A URL já é uma rota amigável /app/... (não é URL do dispatcher class=)? */
    _isFriendlyUrl(url) {
        const b = this._appBase();
        return !!b && typeof url === 'string'
            && url.indexOf(b + '/') === 0
            && url.indexOf('class=') === -1;
    },

    /**
     * Monta a rota amigável /app/{cls}/{method}. `extra` são pares de query
     * (ex.: { static: 1 }).
     */
    _classMethodUrl(cls, method, extra = {}) {
        const b = this._appBase() || '/app';
        const qs = new URLSearchParams(extra).toString();
        return b + '/' + encodeURIComponent(cls) + '/' + encodeURIComponent(method)
             + (qs ? '?' + qs : '');
    },

    /**
     * Resolve um TEMPLATE de URL amigável assado no servidor: troca cada
     * `__MAD_<key>__` pelo valor de params[key].
     *
     * O mapa de rotas não vive no client, então o PHP assa a URL mesmo quando
     * parte dela só é conhecida no clique (o id do card, da linha…). O
     * placeholder cobre inclusive id no PATH (`/app/clientes/__MAD_id__/editar`),
     * que uma query string não resolveria.
     *
     * Sem template (null/undefined) devolve null — quem chama cai no fallback
     * genérico, preservando o comportamento de payload antigo em cache.
     */
    /**
     * Anexa params na query de uma URL já montada, preservando o que ela já tem
     * (a rota amigável pode vir com ?static=1, ?_forward_param_*, …).
     * Chave repetida: a última vence no parse do PHP — é assim que um param
     * dinâmico sobrescreve o valor assado no servidor.
     */
    _urlWithParams(url, params = {}) {
        const u  = String(url == null ? '' : url);
        // Sem URL base não há o que anexar — devolve vazio (falsy) para quem
        // chama cair no fallback genérico, em vez de forjar um '?x=1' órfão.
        if (!u) return u;
        const qs = new URLSearchParams(params || {}).toString();
        if (!qs) return u;
        return u + (u.indexOf('?') >= 0 ? '&' : '?') + qs;
    },

    _resolveUrlTemplate(tpl, params = {}) {
        if (!tpl) return null;
        let url = String(tpl);
        for (const k in params) {
            if (Object.prototype.hasOwnProperty.call(params, k)) {
                url = url.split('__MAD_' + k + '__').join(encodeURIComponent(params[k]));
            }
        }
        return url;
    },

    /**
     * Envia um formulário via AJAX.
     * Equivale ao post-data legado.
     */
    async post(formId, action) {
        const form = document.getElementById(formId);
        if (!form) return;

        // Validação nativa do browser
        if (!form.hasAttribute('novalidate') && !form.checkValidity()) {
            form.reportValidity();
            return;
        }

        let url = action;
        let friendly = this._isFriendlyUrl(url);
        if (!friendly && url.substring(0, 5) === 'class') {
            // Action em formato de query crua ('class=X&method=Y&...') —
            // monta a rota amigável direto.
            const parsed = this._parseClassMethodParams('?' + url);
            if (parsed) {
                url = this._classMethodUrl(parsed.cls, parsed.method, parsed.params);
                friendly = true;
            }
        }

        MadLoader.show();
        try {
            const data = new FormData(form);
            const res  = await fetch(url, {
                method: 'POST',
                body: data,
                headers: friendly ? { 'X-Mad-Partial': '1' } : undefined,
            });
            if (this._offline(res)) return;
            const html = await this._html(res);
            if (this._httpError(res, html, { url: url, method: 'POST', source: 'Mad.postForm' })) return;

            if (friendly || url.indexOf('static=1') >= 0) {
                this._parsePartial(html, res, { url: url, method: 'POST', source: 'Mad.postForm' });
            } else {
                this._injectFull(html, url);
            }
        } catch (e) {
            this._onError(e);
        } finally {
            MadLoader.hide();
        }
    },

    // ── Chamadas de métodos estáticos (novo sistema) ──────────────────────────

    /**
     * Chama um método estático PHP e aplica o resultado.
     *
     * @param {string} classMethod  'MinhaClasse@meuMetodo'
     * @param {object} data         Dados extras a enviar (além do form)
     * @param {string} target       Seletor CSS do elemento a atualizar (opcional)
     * @param {string} friendlyUrl  URL amigável assada no PHP (opcional)
     *
     * Se o PHP retornar um JSON array de ops (MadResponse), aplica as ops.
     * Se retornar HTML puro, injeta no target ou no container principal.
     */
    async exec(classMethod, data = {}, target = null, friendlyUrl = null) {
        const [cls, method] = classMethod.split('@');
        // Com friendlyUrl, o PHP já resolveu a rota (e decidiu o static=1 olhando
        // se o método é REALMENTE estático). Sem ela, a forma genérica
        // /app/cls/method?static=1 — que só existe p/ classe com exposeClass().
        const url = friendlyUrl || this._classMethodUrl(cls, method, { static: 1 });

        MadLoader.show();
        try {
            const body = new URLSearchParams(data);
            const res  = await fetch(url, { method: 'POST', body });
            if (this._offline(res)) return;
            const text = await this._html(res);
            if (this._httpError(res, text, { url: url, method: 'POST', source: 'Mad.exec' })) return;

            // Tenta interpretar como MadResponse (JSON array de ops ou objeto com _debug)
            if (text.trimStart().startsWith('[') || text.trimStart().startsWith('{')) {
                try {
                    const parsed = JSON.parse(text);

                    // Formato com debug: { ops: [...], _debug: [...] }
                    if (parsed && parsed.ops && Array.isArray(parsed.ops)) {
                        if (parsed._debug && typeof System !== 'undefined' && System.addDebug) {
                            parsed._debug.forEach(d => System.addDebug(d));
                        }
                        await this.applyOps(parsed.ops);
                        return;
                    }
                    // Formato simples: [...]
                    if (Array.isArray(parsed)) {
                        await this.applyOps(parsed);
                        return;
                    }
                } catch (_) {}
            }

            // Fallback: HTML puro
            if (target) {
                const el = (target instanceof HTMLElement) ? target : document.querySelector(target);
                if (el) {
                    el.innerHTML = text;
                    this._reinit(el);
                }
            } else {
                this._parsePartial(text, res, { url: url, method: 'POST', source: 'Mad.exec' });
            }
        } catch (e) {
            this._onError(e);
        } finally {
            MadLoader.hide();
        }
    },

    /**
     * Troca o conteúdo de `el` pelo HTML de uma tela. Dentro de um <form>, o
     * `innerHTML` direto descarta o <form> da tela que chega: os campos e o
     * "Aplicar" da barra de filtros dela viravam do formulário de fora (fórum
     * #471). Montado à parte, o <form> de dentro entra inteiro.
     */
    _fill(el, html) {
        if (!el.closest || !el.closest('form')) { el.innerHTML = html; return; }
        const box = document.createElement(el.tagName === 'FORM' ? 'div' : el.tagName);
        box.innerHTML = html;
        el.replaceChildren(...box.childNodes);
    },

    /**
     * GET estático (sem body). Usa para carregar pedaços sem dados de form.
     */
    async get(classMethod, params = {}, target = null, friendlyUrl = null) {
        const [cls, method] = classMethod.split('@');
        // PHP entrega a URL amigavel pronta (params ja embutidos) — fetch
        // direto com X-Mad-Partial. Sem friendlyUrl, monta a forma generica /app/cls/method.
        const url = friendlyUrl || this._classMethodUrl(cls, method, params);
        const fetchInit = { headers: { 'X-Mad-Partial': '1' } };
        // Alvo dentro de um <mad-transporter>: a tela vem sem o casco de página
        // (cabeçalho/breadcrumb repetidos) — MadTransporter::embedHeader().
        const embed = target ? this._embedMode(target) : '';
        if (embed) fetchInit.headers['X-Mad-Embed'] = embed;
        // O lápis da grade dentro de uma gaveta/modal que reabre a mesma tela
        // (fórum #575) chega aqui, não no go(): no app gerado a classe da tela
        // é global e o `navigate` dela vira Mad.get. Lido antes do primeiro
        // await — window.event só vale durante o despacho do clique.
        const fromLayer = (target || (params && (params._mad_origin || params._field_name))) ? null : this._replaceableLayer();

        MadLoader.show();
        try {
            const res  = await fetch(url, fetchInit);
            if (this._offline(res)) return;
            if (this._fileResponse(res)) { this.openDocument(url); return; }
            const text = await this._html(res);
            if (this._httpError(res, text, { url: url, method: 'GET', source: 'Mad.get' })) return;

            if (text.trimStart().startsWith('[') || text.trimStart().startsWith('{')) {
                try {
                    const parsed = JSON.parse(text);
                    if (parsed && parsed.ops && Array.isArray(parsed.ops)) {
                        if (parsed._debug && typeof System !== 'undefined' && System.addDebug) {
                            parsed._debug.forEach(d => System.addDebug(d));
                        }
                        await this.applyOps(parsed.ops);
                        return;
                    }
                    if (Array.isArray(parsed)) { await this.applyOps(parsed); return; }
                } catch (_) {}
            }

            // Sem alvo, a resposta iria para o #mad_partial (fim da página):
            // a recusa de acesso vira diálogo em vez de sumir (fw#308).
            if (!target && this._deniedFragment(text, res)) return;
            if (target && this._opsOnly(res, text)) return;

            if (target) {
                const el = (target instanceof HTMLElement) ? target : document.querySelector(target);
                if (el) {
                    // Recarga no lugar (energize do transporter): aba e rolagem ficam.
                    const ui = this.captureUiState(el);
                    this._fill(el, text);
                    this._reinit(el);
                    this.restoreUiState(el, ui);
                }
            } else {
                const same = this._sameScreenLayerFor(fromLayer, text);
                if (same) this._mountLayer(text, same);
                else this._parsePartial(text, res, { url: url, method: 'GET', source: 'Mad.get' });
            }
        } catch (e) {
            this._onError(e);
        } finally {
            MadLoader.hide();
        }
    },

    // ── Overlay — carrega componente drawer/modal sem afetar a página ───────

    /**
     * Carrega um MadComponent (drawer/modal) como overlay sobre a página atual.
     * Diferente de Mad.get(), NÃO altera o conteúdo principal nem o history.
     *
     * Uso: Mad.overlay('DocComposicaoForm@show', { item_id: 123 })
     *
     * @param {string} classMethod  'Classe@metodo'
     * @param {object} params       Parâmetros da query string
     */
    async overlay(classMethod, params = {}, friendlyUrl = null) {
        const [cls, method] = classMethod.split('@');
        const url = friendlyUrl || this._classMethodUrl(cls, method || 'show', params);
        const fetchInit = { headers: { 'X-Mad-Partial': '1' } };

        MadLoader.show();
        try {
            const res  = await fetch(url, fetchInit);
            if (this._offline(res)) return;
            if (this._fileResponse(res)) { this.openDocument(url); return; }
            const html = await this._html(res);
            if (this._httpError(res, html, { url: url, method: 'GET', source: 'Mad.overlay' })) return;
            if (this._errorFragment(html, res, { url: url, method: 'GET', source: 'Mad.overlay' })) return;
            if (this._deniedFragment(html, res)) return;

            // Cria container temporário no body
            const container = document.createElement('div');
            container.innerHTML = html;
            document.body.appendChild(container);

            // Executa scripts (o wrapper drawer/modal tem <script> que move para o body e abre)
            this._rerunScripts(container);

            // Inicializa componentes (sequencia unica — ver _madEnergizeFields em mad-ui.js)
            if (window.Alpine) try { Alpine.initTree(container); } catch {}
            if (typeof _madLucide === 'function') _madLucide();
            if (typeof _madEnergizeFields === 'function') _madEnergizeFields(container);
            // JS próprio da tela (data-mad-js): o conteúdo já foi para o <body>.
            this.initScreenJs(document);

        } catch (e) {
            this._onError(e);
        } finally {
            MadLoader.hide();
        }
    },

    // ── Row-attach — tela anexada à linha da grid ───────────────────────────

    /**
     * Abre um MadComponent ANEXADO à linha da grid: insere uma <tr> extra logo
     * abaixo da linha clicada (depois da 2ª linha descritiva, se houver), com
     * o componente cru dentro (header X-Mad-Row-Attach faz o backend pular o
     * chrome drawer/modal).
     *
     * Comportamentos: toggle (clicar de novo fecha), uma aberta por tbody,
     * fallback para Mad.get (drawer padrão) quando não há <tr> ancestral
     * (ex.: card-view). O closeDrawer() do onSave fecha a attach-row via
     * interceptação do close_overlay no mad-livewire.js.
     *
     * `opts` (5º argumento, do <mad-row-expand> — fórum #127):
     *   expand  o botão é o chevron da linha: sem o X (o chevron fecha),
     *           aria-expanded acompanha e a linha volta a abrir depois que a
     *           grade redesenha (captureUiState/restoreUiState);
     *   embed   X-Mad-Embed da tela de dentro ('row' = só a barra de ações). O
     *           corpo anexado vira `.mad-transporter` com o modo, para os POSTs
     *           do wire dela repetirem o header (mad-livewire.js);
     *   label   título da cortina lateral quando não há <tr> (modo cartão).
     *
     * @param {HTMLElement} el     Botão clicado (âncora para achar a <tr>)
     * @param {string} classMethod 'Classe@metodo'
     * @param {object} params      Parâmetros da query string
     * @param {string} friendlyUrl URL amigável pronta (assada no PHP)
     * @param {object} opts        { expand, embed, label } — opcional
     */
    async rowAttach(el, classMethod, params = {}, friendlyUrl = null, opts = null) {
        opts = opts || {};
        const tr = el && el.closest ? el.closest('tr.mad-dg-row') : null;
        if (!tr) {
            return opts.expand
                ? this._rowExpandDrawer(classMethod, params, friendlyUrl, opts, el)
                : this.get(classMethod, params, null, friendlyUrl);
        }

        const rowId = tr.getAttribute('data-row-id') || '';
        const tbody = tr.closest('tbody') || tr.parentElement;

        // Toggle: já aberta para esta linha → fecha e sai. Só as linhas DESTA
        // tabela: uma grade aberta dentro da linha tem as suas próprias.
        const own = this._attachRows(tbody);
        const existing = own.find((t) => t.getAttribute('data-attach-for') === rowId);
        if (existing) { this.rowDetach(existing); return; }
        // Duplo clique enquanto a tela ainda vem: um pedido só.
        if (tr._madAttaching) return;

        // Uma aberta por tbody: as outras fecham (e o chevron delas volta).
        own.forEach((t) => this.rowDetach(t));

        const [cls, method] = classMethod.split('@');
        const url = friendlyUrl || this._classMethodUrl(cls, method || 'show', params);
        const fetchInit = { headers: { 'X-Mad-Partial': '1', 'X-Mad-Row-Attach': '1' } };
        if (opts.embed) fetchInit.headers['X-Mad-Embed'] = String(opts.embed);

        tr._madAttaching = true;
        MadLoader.show();
        try {
            const res  = await fetch(url, fetchInit);
            if (this._offline(res)) return;
            if (this._fileResponse(res)) { this.openDocument(url); return; }
            const text = await this._html(res);
            if (this._httpError(res, text, { url: url, method: 'GET', source: 'Mad.rowAttach' })) return;
            if (this._deniedFragment(text, res)) return;

            // Envelope JSON de ops (erro/permissão/MadMessage) → applyOps, igual Mad.get
            if (text.trimStart().startsWith('[') || text.trimStart().startsWith('{')) {
                try {
                    const parsed = JSON.parse(text);
                    if (parsed && parsed.ops && Array.isArray(parsed.ops)) { await this.applyOps(parsed.ops); return; }
                    if (Array.isArray(parsed)) { await this.applyOps(parsed); return; }
                } catch (_) {}
            }

            // A grade redesenhou enquanto a tela vinha: a linha clicada saiu.
            if (tr.isConnected === false) return;
            // Outra linha abriu nesse meio-tempo (clique rápido em duas).
            this._attachRows(tbody).forEach((t) => this.rowDetach(t));

            const attach = document.createElement('tr');
            attach.className = 'mad-dg-attach-row' + (opts.expand ? ' mad-dg-expand-row' : '');
            attach.setAttribute('data-attach-for', rowId);
            const td = document.createElement('td');
            td.colSpan = tr.children.length;
            const wrap = document.createElement('div');
            wrap.className = 'mad-dg-attach-wrap';
            if (!opts.expand) {
                const close = document.createElement('button');
                close.setAttribute('type', 'button');
                close.className = 'mad-dg-attach-close';
                close.setAttribute('onclick', 'Mad.rowDetach(this)');
                close.setAttribute('aria-label', madT('close', 'Fechar'));
                close.innerHTML = '<i data-lucide="x"></i>';
                wrap.appendChild(close);
            }
            const body = document.createElement('div');
            body.className = 'mad-dg-attach-body';
            if (opts.embed) {
                body.className += ' mad-transporter';
                body.setAttribute('data-mad-embed-header', String(opts.embed));
            }
            body.innerHTML = text;
            wrap.appendChild(body);
            td.appendChild(wrap);
            attach.appendChild(td);

            // Depois da 2ª linha descritiva (row-detail) do registro, se houver.
            const next = tr.nextElementSibling;
            const anchor = (next && next.matches && next.matches('tr.mad-dg-row-detail')
                && next.getAttribute('data-detail-for') === rowId) ? next : tr;
            anchor.after(attach);
            if (opts.expand) this._expandMark(tr, true);

            // Reescreve mad-* → x-* ANTES do initTree (o MutationObserver roda
            // em microtask; o initTree síncrono do _reinit passaria antes)
            if (typeof _madRewriteAlpineAttrs === 'function') _madRewriteAlpineAttrs(td);
            this._reinit(td);
            if (typeof attach.scrollIntoView === 'function') attach.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        } catch (e) {
            this._onError(e);
        } finally {
            tr._madAttaching = false;
            MadLoader.hide();
        }
    },

    /** Fecha a attach-row que contém (ou é) o elemento dado — e devolve o chevron. */
    rowDetach(el) {
        const tr = (el && el.matches && !el.matches('tr.mad-dg-attach-row'))
            ? el.closest('tr.mad-dg-attach-row')
            : el;
        if (!tr) return;
        const owner = this._attachOwner(tr);
        tr.remove();
        if (owner) this._expandMark(owner, false);
    },

    /** As attach-rows de UM tbody (filhas diretas — não as de uma grade aberta dentro). */
    _attachRows(tbody) {
        if (!tbody || !tbody.children) return [];
        return [...tbody.children].filter((t) => t.matches && t.matches('tr.mad-dg-attach-row'));
    },

    /** A linha da grade dona de uma attach-row (mesmo tbody, mesmo data-row-id). */
    _attachOwner(attach) {
        const id = attach && attach.getAttribute ? attach.getAttribute('data-attach-for') : null;
        const tbody = attach ? attach.parentElement : null;
        if (id === null || !tbody || !tbody.children) return null;
        return [...tbody.children].find((t) => t.matches && t.matches('tr.mad-dg-row')
            && t.getAttribute('data-row-id') === id) || null;
    },

    /** Estado aberto/fechado do chevron do <mad-row-expand> de uma linha. */
    _expandMark(tr, open) {
        if (!tr || !tr.querySelector) return;
        const btn = tr.querySelector('.mad-dg-expand-btn');
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (tr.classList) {
            if (open) tr.classList.add('mad-dg-row-expanded');
            else tr.classList.remove('mad-dg-row-expanded');
        }
    },

    /**
     * <mad-row-expand> sem <tr> (modo cartão): a tela abre na cortina lateral,
     * mesmo uma listagem — `X-Mad-Wrap: drawer` pede ao servidor o chrome da
     * cortina (MadComponent::_requestWantsDrawer), com o `label` de título.
     * `el` é o botão do cartão: a grade aberta na cortina fica ligada a ele,
     * para o número do show-count acompanhar.
     */
    async _rowExpandDrawer(classMethod, params = {}, friendlyUrl = null, opts = {}, el = null) {
        const [cls, method] = classMethod.split('@');
        const url = friendlyUrl || this._classMethodUrl(cls, method || 'show', params);
        const headers = { 'X-Mad-Partial': '1', 'X-Mad-Wrap': 'drawer' };
        if (opts.embed) headers['X-Mad-Embed'] = String(opts.embed);
        if (opts.label) headers['X-Mad-Wrap-Title'] = encodeURIComponent(String(opts.label));

        MadLoader.show();
        try {
            const res  = await fetch(url, { headers });
            if (this._offline(res)) return;
            if (this._fileResponse(res)) { this.openDocument(url); return; }
            const text = await this._html(res);
            if (this._httpError(res, text, { url: url, method: 'GET', source: 'Mad.rowAttach' })) return;
            if (this._deniedFragment(text, res)) return;
            if (text.trimStart().startsWith('[') || text.trimStart().startsWith('{')) {
                try {
                    const parsed = JSON.parse(text);
                    if (parsed && parsed.ops && Array.isArray(parsed.ops)) { await this.applyOps(parsed.ops); return; }
                    if (Array.isArray(parsed)) { await this.applyOps(parsed); return; }
                } catch (_) {}
            }
            const card = el && el.closest ? el.closest('[data-card-id]') : null;
            const outer = card ? card.closest('.mad-dg-wrap') : null;
            const before = outer ? [...document.querySelectorAll('.mad-dg-wrap')] : [];
            this._parsePartial(text, res, { url: url, method: 'GET', source: 'Mad.rowAttach' });
            if (outer) {
                window._madExpandOwners = window._madExpandOwners || {};
                document.querySelectorAll('.mad-dg-wrap').forEach((w) => {
                    if (before.includes(w)) return;
                    window._madExpandOwners[w.getAttribute('data-grid-key') || ''] = {
                        key: outer.getAttribute('data-grid-key') || '', id: card.getAttribute('data-card-id') || '',
                    };
                });
            }
        } catch (e) {
            this._onError(e);
        } finally {
            MadLoader.hide();
        }
    },

    // ── Mad.call — chama método do MadComponent atual via wire ──────────────

    /**
     * Chama um método público do MadComponent ativo na página, reaproveitando
     * todo o pipeline do MadWire (estado, mad:model, ops parciais, dehydrate).
     *
     * Diferente de Mad.exec (que faz POST estático cru), Mad.call envia o
     * mad_state corrente, então o backend tem acesso a todas as props públicas
     * do componente — exatamente como um botão `mad:click` faria.
     *
     * @param {string} method  Nome do método PHP (ex: 'onSearch', 'onFiltrar')
     * @param {object|array} params  Parâmetros — objeto resolve por nome de
     *                               argumento, array resolve posicional.
     * @param {HTMLElement} [context]  Elemento de origem opcional. Se omitido,
     *                                 usa o primeiro [mad-component] na página.
     * @param {object} [options]  Repassadas ao MadWire.call: `background`
     *                            (não repete nem avisa sem resposta),
     *                            `quietNetwork` e `key` (o que a chamada grava:
     *                            no 503, a repetição cede a vez à chamada mais
     *                            nova de mesma chave). `seq: true` (com
     *                            `key`) ordena também entre abas e janelas: o
     *                            servidor recusa a gravação mais velha que chega
     *                            depois (`reason: 'stale'`, com aviso;
     *                            `quietStale` cala o aviso).
     *
     * Resolve com o desfecho `{ ok, reason }` do MadWire.call.
     *
     * Uso:
     *   Mad.call('onSearch', { q: 'drawer' })   // resolve $q por nome
     *   Mad.call('onAprovar', [42])              // resolve $id por posição
     *   Mad.call('onRecarregar')                 // sem args
     *   Mad.call('onPeso', [id, valor], el, { key: 'peso:' + id })
     *   Mad.call('onPeso', [id, valor], el, { key: 'peso:' + id, seq: true })
     */
    async call(method, params = {}, context = null, options = {}) {
        if (typeof MadWire === 'undefined' || !MadWire.call) {
            console.error('[Mad.call] MadWire não está disponível');
            return;
        }
        let wrapper = null;
        if (context instanceof HTMLElement) {
            // resolveWrapper atravessa teleport (drawer/modal) — closest() puro
            // devolvia null pra elemento dentro de sub-form portaleado.
            wrapper = MadWire.resolveWrapper
                ? MadWire.resolveWrapper(context)
                : context.closest('[mad-component]');
        }
        if (!wrapper) {
            // Pega o componente principal — preferir INTERNAL na área de conteúdo
            wrapper = document.querySelector('#mad_main [mad-component]')
                   || document.querySelector('main [mad-component]')
                   || document.querySelector('[mad-component]');
        }
        if (!wrapper) {
            console.error('[Mad.call] nenhum [mad-component] encontrado na página');
            return;
        }
        return MadWire.call(wrapper, method, params || {}, {}, options || {});
    },

    // ── "+" ao lado do combo (`create` do <mad-dbcombo-field>) ─────────────
    // Abre o cadastro com a origem ASSINADA pelo PHP (MadNoResultsHelper::
    // createButton) — o mesmo contrato do "Sem resultados → Cadastrar novo"
    // (fireCreate) e do "Novo" do <mad-seek> (openCreate): o returnToCombo()
    // do form alvo devolve a option nova selecionada neste combo.
    comboCreate(btn) {
        let c = null;
        try { c = JSON.parse(btn.getAttribute('data-mad-combo-create') || 'null'); } catch (e) { c = null; }
        if (!c || !c.class) return;
        const params = { _field_name: c.field || '' };
        if (c.token) params._mad_origin = c.token;
        // Escopo do combo de origem: o drawer aberto por cima pode ter um
        // <select> homônimo — a option volta para o desta tela.
        const cmp = btn.closest ? btn.closest('[mad-component]') : null;
        if (cmp) params._mad_origin_cmp = cmp.getAttribute('mad-id') || '';
        const url = c.url ? this._urlWithParams(c.url, params) : undefined;
        return this.go(c.class, c.method || 'show', params, url);
    },

    // ── Lápis ao lado do "+" (`allow-edit` do <mad-dbcombo-field>) ──────────
    // Abre o MESMO cadastro do "+", com o `id` do registro escolhido agora no
    // combo (lido do <select> na hora do clique, não do render). A origem vai
    // assinada com `edit`: o returnToCombo() do form alvo troca o rótulo da
    // option (combo_update_option) em vez de acrescentar outra.
    // O combo é a lista comum (`data-mad-select`) ou o "carregar só ao buscar"
    // (`lazy-options`, `data-mad-dbsearch`): os dois têm o lápis (fórum #519).
    _comboEditSelect: 'select[data-mad-select], select[data-mad-dbsearch]',

    comboEdit(btn) {
        let c = null;
        try { c = JSON.parse(btn.getAttribute('data-mad-combo-edit') || 'null'); } catch (e) { c = null; }
        if (!c || !c.class) return;
        const row = btn.closest ? btn.closest('.mad-combo-create-row') : null;
        const sel = row ? row.querySelector(this._comboEditSelect) : null;
        const id  = sel ? sel.value : '';
        if (!id) return;
        const params = { id: id, _field_name: c.field || '' };
        if (c.token) params._mad_origin = c.token;
        const cmp = btn.closest ? btn.closest('[mad-component]') : null;
        if (cmp) params._mad_origin_cmp = cmp.getAttribute('mad-id') || '';
        const url = c.url ? this._urlWithParams(c.url, params) : undefined;
        return this.go(c.class, c.method || 'show', params, url);
    },

    // O lápis só aparece com um registro escolhido: some quando o combo fica vazio.
    _comboEditVisibility(sel) {
        const row = sel.closest ? sel.closest('.mad-combo-create-row') : null;
        const btn = row ? row.querySelector(':scope > .mad-combo-edit-btn') : null;
        if (btn) btn.hidden = !sel.value;
    },

    // ── Navegação inteligente: detecta página vs drawer/modal ──────────────

    async go(cls, method, params, friendlyUrl) {
        method = method || 'show';
        params = params || {};
        // Clique DENTRO de uma gaveta/modal que abre uma tela inteira (botão
        // `navigate` de "Voltar para a lista"): a tela de trás era trocada e a
        // camada ficava aberta por cima, escondendo a troca. Lida aqui, antes
        // do primeiro await — window.event só vale durante o despacho. Cadastro
        // aberto a partir de um combo (_mad_origin/_field_name) devolve a option
        // ao combo de origem: ele precisa continuar vivo, então não fecha nada.
        const fromLayer = (params._mad_origin || params._field_name) ? null : this._triggerLayer();
        // A mesma tela troca a camada no lugar só com o clique da própria tela
        // da camada, não de uma embutida nela (fórum #591).
        const sameFrom = fromLayer ? this._replaceableLayer() : null;
        // O PHP (MadAction) ja entrega a URL amigavel pronta (/app/slug)
        // — usamos ela direto pro fetch (com X-Mad-Partial pra receber fragmento,
        // nao o casco). A identidade da aba (cls) continua vindo separada, so pro
        // MadTabs. Sem friendlyUrl, monta a forma generica /app/cls/method.
        const url = friendlyUrl || this._classMethodUrl(cls, method, { static: 1, ...params });
        const fetchInit = { headers: { 'X-Mad-Partial': '1' } };

        MadLoader.show();
        this._navBusy++;
        try {
            const res  = await fetch(url, fetchInit);
            if (this._offline(res)) return;
            if (this._fileResponse(res)) { this.openDocument(url); return; }
            const html = await this._html(res);
            if (this._httpError(res, html, { url: url, method: 'GET', source: 'Mad.go' })) return;
            if (this._opsOnly(res, html)) return;

            // Detecta wrapper type no response
            const tmp = document.createElement('div');
            tmp.innerHTML = html;
            const wrapper = tmp.querySelector('[data-mad-wrapper]');

            if (wrapper && (wrapper.dataset.madWrapper === 'drawer' || wrapper.dataset.madWrapper === 'modal')) {
                // Overlay: injeta no body (mesmo fluxo do overlay())
                this._mountLayer(html, this._sameScreenLayer(sameFrom, wrapper));
            } else {
                // Pagina INTERNA aberta de DENTRO de uma tela (botao Novo/Editar,
                // voltar): com as abas ligadas troca o conteudo da aba ATIVA
                // (mad_tab_name explicito = aba propria, compat legado); sem abas,
                // substitui o conteudo principal (comportamento original).
                const tabName = params && params.mad_tab_name && params.mad_tab_name !== '*' ? params.mad_tab_name : null;
                // Aviso ao sair (fw#632): só agora se sabe que é tela inteira
                // (gaveta/modal abre por cima e não troca nada).
                const leave = typeof MadLeaveGuard !== 'undefined' ? MadLeaveGuard.beforeNavigate({ tab: !!tabName }) : null;
                if (leave) {
                    MadLoader.hide();
                    const ok = await leave;
                    MadLoader.show();
                    if (!ok) return;
                }
                if (tabName && this._tabsOn()) {
                    window.MadTabs.open({ url: friendlyUrl || url, cls, method, params, label: tabName, html });
                } else {
                    this._deliver(html, friendlyUrl || url, res, { cls });
                }
                // Tela inteira entregue: a camada de onde partiu o clique sai
                // (mesmo caminho do Esc — o wrapper remove o DOM e o z-index).
                if (fromLayer && fromLayer.isConnected) MadOverlayEsc.close(fromLayer);
            }
        } catch (e) {
            this._onError(e);
        } finally {
            this._navBusy--;
            MadLoader.hide();
        }
    },

    // ── Atalhos de overlay (drawer/modal por nome) ────────────────────────────

    openDrawer(name)  { window.dispatchEvent(new CustomEvent('maddrawer', { detail: { name, action: 'open'  } })); },
    closeDrawer(name) { window.dispatchEvent(new CustomEvent('maddrawer', { detail: { name, action: 'close' } })); },
    openModal(name)   { window.dispatchEvent(new CustomEvent('madmodal',  { detail: { name, action: 'open'  } })); },
    closeModal(name)  { window.dispatchEvent(new CustomEvent('madmodal',  { detail: { name, action: 'close' } })); },

    /**
     * Fecha a camada (gaveta/modal) que CONTÉM o elemento — é o que o
     * `close-drawer` / `close-modal` SEM valor do <mad-btn> compila
     * (onclick="Mad.closeOverlayOf(this, 'drawer')"), o "Cancelar" de um
     * formulário aberto em gaveta. Sem nome não há o que casar no evento
     * (closeDrawer('') não acha a gaveta do Mad.go, cujo nome é o id da tela),
     * então a camada é achada subindo o DOM pelas marcas data-mad-overlay* e
     * fechada pelo MESMO caminho do Esc/closeDrawer(nome).
     *
     * `kind` ('drawer'|'modal') prefere a camada desse tipo; sem ela, qualquer
     * camada (formulário aberto em modal com o botão escrito close-drawer).
     * Componente anexado à linha da grid (row-attach) não tem camada: fechar =
     * remover a <tr>, igual ao close_overlay do servidor. Fora de camada: no-op.
     * Devolve true quando fechou algo.
     */
    closeOverlayOf(el, kind) {
        if (!el || !el.closest) return false;
        const ROW = 'tr.mad-dg-attach-row';
        const typed = (kind === 'drawer' || kind === 'modal')
            ? el.closest('[data-mad-overlay="' + kind + '"], ' + ROW)
            : null;
        const layer = typed || el.closest('[data-mad-overlay], ' + ROW);
        if (!layer) return false;
        if (layer.matches(ROW)) { this.rowDetach(layer); return true; }
        MadOverlayEsc.close(layer);
        return true;
    },

    /**
     * Ação pronta Fechar do `<mad-btn close>` (fórum #317): só fecha, sem
     * gravar. Na cortina, no modal ou na linha anexada da grid, fecha a camada
     * que contém o botão (o mesmo caminho do Cancelar). Em página inteira,
     * volta para a tela anterior do app; sem tela anterior (aberta pelo
     * endereço ou F5), abre `fallback` ({class, url}, o `close="Tela"`) ou a
     * tela inicial do app.
     */
    closeForm(el, fallback) {
        if (this.closeOverlayOf(el)) return true;
        if (this._canGoBack()) { history.back(); return true; }
        if (fallback && fallback.class) {
            this.go(fallback.class, fallback.method || 'show', {}, fallback.url || undefined);
            return true;
        }
        window.location.assign(this._appBase() || '/app');
        return true;
    },

    /**
     * Há tela anterior DO APP no histórico? Cada navegação interna grava
     * `madDepth` (profundidade) no state; a entrada aberta pelo endereço fica
     * com 0. Sem isso, o voltar levaria para fora do app (outro site, login).
     */
    _canGoBack() {
        const s = window.history && window.history.state;
        return !!(s && s.madDepth > 0);
    },

    // Navegações internas em andamento (navigate/load/go) e a hora em que um
    // `redirect` mandou a página embora — lidos pelo routeLayerClosed.
    _navBusy: 0,
    _leavingAt: 0,

    /**
     * A gaveta/modal que É a tela fechou (fw#638). Aberta pela URL — link de
     * e-mail, favorito, F5, "Ir para…" de uma trava — ou pela rota do menu,
     * ela nasce no conteúdo e sobe para o <body> (fw#393): fechar no Salvar
     * (`closeDrawer()`), no X, no Esc ou no Cancelar deixava a página vazia.
     * Chamado pelo script do wrapper ao fechar; `path` é a rota da camada,
     * `back` o destino assado no servidor (MadComponentWrapper::returnTo) e
     * `host` o conteúdo onde ela nasceu.
     *
     * Espera o lote da resposta terminar (tick seguinte) e só age se ninguém
     * levou a tela antes: a rota não mudou, nenhuma navegação começou, nenhum
     * `redirect` mandou a página embora e o conteúdo continua vazio. Fechar
     * porque a rota mudou (menu, Mad.go, voltar) não chega aqui com a mesma rota.
     */
    routeLayerClosed(path, back, host) {
        if (!path || window.location.pathname !== path) return false;
        setTimeout(() => {
            if (window.location.pathname !== path || this._navBusy > 0) return;
            if (this._leavingAt && Date.now() < this._leavingAt + 5000) return;
            if (host && (!host.isConnected || !this._routeLayerEmpty(host))) return;
            this._routeLayerBack(back, path);
        }, 0);
        return true;
    },

    /** Só restos da tela que subiu (o <script> do wrapper, espaços): nada à vista. */
    _routeLayerEmpty(host) {
        return ![...(host.children || [])].some((c) => !/^(SCRIPT|STYLE|TEMPLATE|LINK)$/.test(c.tagName));
    },

    /**
     * Volta para a tela de origem pela navegação interna — o aviso da resposta
     * (toast "Enviado para aprovação") continua visível na tela de destino:
     *   1. entrada anterior do histórico é do app (madDepth) → history.back();
     *   2. `back` ($returnTo da tela, ou XForm → XList) → abre no lugar da
     *      entrada da camada (o voltar do navegador não reabre a gaveta);
     *   3. a tela inicial (o link do logo do casco), idem;
     *   4. sem nada disso, a base do app (carga completa).
     * Destino que é a PRÓPRIA rota da camada (`path`) é pulado: a gaveta que é
     * a tela inicial (fórum #464) voltava para si mesma e reabria sem parar,
     * prendendo o usuário. No lugar da tela inicial vai a página de
     * boas-vindas (`MadShell.blankUrl`), que nunca é camada.
     * Devolve o caminho tomado: 'back' | 'open' | 'reload'.
     */
    _routeLayerBack(back, path) {
        if (this._canGoBack()) {
            // A camada já fechou (e já perguntou, se era o caso): o voltar não
            // pergunta de novo pela gaveta que ainda some na transição (fw#639).
            if (typeof MadLeaveGuard !== 'undefined') MadLeaveGuard._passPop = true;
            history.back();
            return 'back';
        }
        let url = '';
        if (back && (back.url || back.class)) {
            url = back.url || this._classMethodUrl(back.class, back.method || 'show', {});
            if (this._isLayerRoute(url, path)) url = '';
        }
        if (!url) {
            const home = document.querySelector('a.mad-header-home[href]');
            url = home ? home.getAttribute('href') : '';
            if (this._isLayerRoute(url, path)) url = this._blankUrl();
        }
        if (!url) {
            window.location.replace(this._appBase() || '/app');
            return 'reload';
        }
        url = this._withAppBase(url);
        const browserUrl = (typeof window.MadWebRoute === 'function') ? window.MadWebRoute(url) : url;
        const depth = (history.state && history.state.madDepth) || 0;
        try { history.replaceState({ url, madDepth: depth }, '', browserUrl); } catch (e) { /* URL de outra origem */ }
        this.navigate(url, null, { history: true });
        return 'open';
    },

    /** `url` leva à mesma rota da camada que fechou (só o caminho conta)? */
    _isLayerRoute(url, path) {
        if (!url || !path) return false;
        let p = '';
        try { p = new URL(this._withAppBase(url), 'http://mad.local').pathname; } catch (e) { return false; }
        const trim = (s) => (s.length > 1 ? s.replace(/\/+$/, '') : s);
        return trim(p) === trim(String(path));
    },

    /** Página de boas-vindas do app (assada no casco); a rota genérica se faltar. */
    _blankUrl() {
        const b = window.MadShell && window.MadShell.blankUrl;
        return b ? this._withAppBase(String(b)) : this._classMethodUrl('EmptyPage', 'show', {});
    },


    /**
     * Camada (gaveta/modal) que contém o elemento cujo CLIQUE está sendo
     * despachado agora, ou null. Os chamadores do go() (onclick do MadAction,
     * ações da grid, Alpine) não passam o elemento; window.event, sim.
     */
    _triggerLayer() {
        const t = this._triggerEl();
        return t && t.closest ? t.closest('[data-mad-overlay]') : null;
    },

    /** Elemento do CLIQUE sendo despachado agora (nó de texto → o pai), ou null. */
    _triggerEl() {
        const ev = window.event;
        if (!ev || ev.type !== 'click') return null;
        let t = ev.target;
        if (t && t.nodeType !== 1) t = t.parentElement;
        return t || null;
    },

    /**
     * Camada que a mesma tela pode trocar no lugar ({@see _sameScreenLayer()}):
     * a do clique, só se ele veio da PRÓPRIA tela da camada. Clique numa tela
     * embutida nela (<mad-transporter>, aba de banco, detalhe da linha) abre
     * por cima: o Novo da lista embutida no formulário que abre esse mesmo
     * formulário trocava a janela de fora e, ao salvar, não sobrava lista
     * para mostrar o registro (fórum #591).
     */
    _replaceableLayer() {
        const t = this._triggerEl();
        const layer = t && t.closest ? t.closest('[data-mad-overlay]') : null;
        if (!layer) return null;
        const embedSel = (typeof MadOverlayEsc !== 'undefined' && MadOverlayEsc.EMBED)
            || '.mad-transporter, .mad-dbtabs-pane, .mad-dg-attach-body';
        const embed = t.closest(embedSel);
        return embed && embed.closest('[data-mad-overlay]') === layer ? null : layer;
    },

    /**
     * A camada de onde partiu o clique mostra a MESMA tela que a resposta
     * (`wrapper`) abre? Devolve a camada, ou null. Com alteração não salva
     * (confirm-close), null: a de trás continua aberta e nada se perde.
     */
    _sameScreenLayer(layer, wrapper) {
        if (!layer || !layer.isConnected || !wrapper) return null;
        const kind = wrapper.dataset.madWrapper;
        if (layer.getAttribute('data-mad-overlay') !== kind) return null;
        // Na resposta a cortina ainda está no <template x-teleport>: o
        // querySelector não entra no conteúdo do template.
        const inTemplate = (root) => {
            const hit = root.querySelector('[mad-component]');
            if (hit) return hit;
            for (const t of root.querySelectorAll('template')) {
                const found = t.content && inTemplate(t.content);
                if (found) return found;
            }
            return null;
        };
        const was = layer.querySelector('[mad-component]');
        const next = inTemplate(wrapper);
        if (!was || !next) return null;
        if (was.getAttribute('mad-component') !== next.getAttribute('mad-component')) return null;
        if (typeof MadOverlayEsc !== 'undefined' && MadOverlayEsc.isDirty(layer)) return null;
        return layer;
    },

    /**
     * {@see _sameScreenLayer()} a partir do HTML da resposta: a camada de onde
     * partiu o clique, se a resposta abre a MESMA tela numa camada; senão null.
     */
    _sameScreenLayerFor(layer, html) {
        if (!layer || !layer.isConnected) return null;
        const tmp = document.createElement('div');
        tmp.innerHTML = html;
        const wrapper = tmp.querySelector('[data-mad-wrapper]');
        if (!wrapper || (wrapper.dataset.madWrapper !== 'drawer' && wrapper.dataset.madWrapper !== 'modal')) return null;
        return this._sameScreenLayer(layer, wrapper);
    },

    /**
     * Abre a resposta (gaveta/modal) por cima da página. Com `same` (a mesma
     * tela reaberta de dentro dela — o lápis da listagem da própria tabela,
     * fórum #575), troca essa camada em vez de empilhar outra igual por cima;
     * a camada que é a tela (rota) passa o lugar onde nasceu para a nova, que
     * herda o papel.
     */
    _mountLayer(html, same = null) {
        const container = document.createElement('div');
        container.innerHTML = html;
        // A camada sobe para o <body> (x-teleport); o wrapper da tela
        // tem o id derivado do nome dela (_wrapper-drawer/-modal).
        const wrapOf = same && document.getElementById('madwrap-'
            + (same.getAttribute('data-mad-overlay-name') || '').toLowerCase().replace(/[^a-z0-9]/g, '-'));
        const routeHost = wrapOf && wrapOf._madRouteHost && wrapOf._madRouteHost.isConnected ? wrapOf._madRouteHost : null;
        (routeHost || document.body).appendChild(container);
        this._rerunScripts(container);
        if (window.Alpine) try { Alpine.initTree(container); } catch {}
        if (typeof _madLucide === 'function') _madLucide();
        if (typeof _madEnergizeFields === 'function') _madEnergizeFields(container);
        this.initScreenJs(document);
        if (same) MadOverlayEsc.close(same);
    },

    // ── Dump Modal (debug overlay mad_dump_modal / mdm) ───────────────────────

    openDumpModal(dumps, meta) {
        if (!Array.isArray(dumps) || !dumps.length) return;

        const esc = (s) => String(s == null ? '' : s).replace(/[<>&]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c]));

        let root = document.getElementById('mad-dump-modal-root');
        let panelDumps, panelRequest, panelSql;

        if (!root) {
            root = document.createElement('div');
            root.id = 'mad-dump-modal-root';
            root.style.cssText = 'position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;background:rgba(2,6,23,.72);backdrop-filter:blur(4px);font-family:ui-monospace,SFMono-Regular,"JetBrains Mono",Menlo,Consolas,monospace;font-size:13px;color:#e2e8f0;';
            root.tabIndex = -1;

            const card = document.createElement('div');
            card.style.cssText = 'width:min(960px,92vw);max-height:86vh;display:flex;flex-direction:column;background:#0b1220;border:1px solid #1e293b;border-radius:12px;box-shadow:0 30px 80px rgba(0,0,0,.6),0 0 0 1px rgba(99,102,241,.15);overflow:hidden;';

            const header = document.createElement('div');
            header.style.cssText = 'display:flex;align-items:center;gap:12px;padding:14px 18px;background:linear-gradient(180deg,#111827,#0b1220);border-bottom:1px solid #1e293b;';
            header.innerHTML = '<span style="font-size:18px;">🪲</span>'
                + '<div style="font-weight:600;color:#f1f5f9;letter-spacing:.3px;">MAD Debug</div>'
                + '<div style="flex:1;"></div>'
                + '<button type="button" data-act="copy" title="Copiar JSON" style="background:#1e293b;color:#cbd5e1;border:1px solid #334155;border-radius:6px;padding:5px 10px;cursor:pointer;font:inherit;font-size:11px;">📋 Copy</button>'
                + '<button type="button" data-act="clear" title="Limpar dumps" style="background:#1e293b;color:#cbd5e1;border:1px solid #334155;border-radius:6px;padding:5px 10px;cursor:pointer;font:inherit;font-size:11px;">🗑 Clear</button>'
                + '<button type="button" data-act="close" title="Fechar (Esc)" style="background:#7f1d1d;color:#fecaca;border:1px solid #991b1b;border-radius:6px;padding:5px 10px;cursor:pointer;font:inherit;font-size:11px;">✕ Close</button>';

            // Tabs bar
            const tabs = document.createElement('div');
            tabs.id = 'mad-dump-modal-tabs';
            tabs.style.cssText = 'display:flex;gap:2px;padding:0 18px;background:#0a0f1a;border-bottom:1px solid #1e293b;';

            const mkTab = (key, label, badgeColor) =>
                '<button type="button" data-tab="' + key + '" style="background:none;color:#94a3b8;border:none;border-bottom:2px solid transparent;padding:10px 14px;cursor:pointer;font:inherit;font-size:12px;display:flex;align-items:center;gap:6px;">'
                + '<span>' + label + '</span>'
                + '<span data-count="' + key + '" style="background:' + badgeColor + ';color:#0b1220;font-size:10px;font-weight:700;padding:1px 6px;border-radius:999px;min-width:18px;text-align:center;">0</span>'
                + '</button>';

            tabs.innerHTML = mkTab('dumps', '🪲 Dumps', '#6366f1')
                           + mkTab('request', '🌐 Request', '#10b981')
                           + mkTab('sql', '🗄 SQL', '#a78bfa');

            // Body with 3 panels (only one visible at a time)
            const body = document.createElement('div');
            body.style.cssText = 'flex:1;overflow:hidden;background:#0b1220;display:flex;';

            panelDumps = document.createElement('div');
            panelDumps.id = 'mad-dump-panel-dumps';
            panelDumps.style.cssText = 'flex:1;overflow:auto;padding:14px 18px;';

            panelRequest = document.createElement('div');
            panelRequest.id = 'mad-dump-panel-request';
            panelRequest.style.cssText = 'flex:1;overflow:auto;padding:14px 18px;display:none;';

            panelSql = document.createElement('div');
            panelSql.id = 'mad-dump-panel-sql';
            panelSql.style.cssText = 'flex:1;overflow:auto;padding:14px 18px;display:none;';

            body.appendChild(panelDumps);
            body.appendChild(panelRequest);
            body.appendChild(panelSql);

            const footer = document.createElement('div');
            footer.style.cssText = 'padding:8px 18px;background:#0a0f1a;border-top:1px solid #1e293b;color:#64748b;font-size:11px;display:flex;justify-content:space-between;align-items:center;';
            footer.innerHTML = '<span>Dev tool — mad_dump_modal() / mdm()</span><span style="opacity:.7;">Esc to close</span>';

            card.appendChild(header);
            card.appendChild(tabs);
            card.appendChild(body);
            card.appendChild(footer);
            root.appendChild(card);
            document.body.appendChild(root);

            const close = () => { root.remove(); document.removeEventListener('keydown', onKey); };
            const onKey = (e) => { if (e.key === 'Escape') close(); };
            document.addEventListener('keydown', onKey);

            // Tab switching
            const selectTab = (key) => {
                root._activeTab = key;
                tabs.querySelectorAll('[data-tab]').forEach(b => {
                    const active = b.dataset.tab === key;
                    b.style.color = active ? '#f1f5f9' : '#94a3b8';
                    b.style.borderBottomColor = active ? '#6366f1' : 'transparent';
                });
                panelDumps.style.display   = key === 'dumps'   ? 'block' : 'none';
                panelRequest.style.display = key === 'request' ? 'block' : 'none';
                panelSql.style.display     = key === 'sql'     ? 'block' : 'none';
            };
            root._selectTab = selectTab;
            selectTab('dumps');

            root.addEventListener('click', (e) => {
                if (e.target === root) close();
                const act = e.target.closest('[data-act]')?.dataset.act;
                if (act === 'close') close();
                if (act === 'clear') {
                    panelDumps.innerHTML = '';
                    root._dumpCache = [];
                    const badge = tabs.querySelector('[data-count="dumps"]');
                    if (badge) badge.textContent = '0';
                }
                if (act === 'copy') {
                    navigator.clipboard?.writeText(JSON.stringify({ dumps: root._dumpCache || [], meta: root._meta || null }, null, 2));
                    e.target.textContent = '✓ Copied';
                    setTimeout(() => { e.target.textContent = '📋 Copy'; }, 1200);
                }
                const tab = e.target.closest('[data-tab]')?.dataset.tab;
                if (tab) selectTab(tab);
            });

            root._dumpCache = [];
            root._meta = null;
        } else {
            panelDumps   = root.querySelector('#mad-dump-panel-dumps');
            panelRequest = root.querySelector('#mad-dump-panel-request');
            panelSql     = root.querySelector('#mad-dump-panel-sql');
        }

        const tabsBar = root.querySelector('#mad-dump-modal-tabs');
        const setBadge = (key, n) => {
            const el = tabsBar?.querySelector('[data-count="' + key + '"]');
            if (el) el.textContent = String(n);
        };

        // ── Renderiza Request tab (apenas primeira vez ou quando meta chega) ──
        if (meta && !panelRequest.dataset.rendered) {
            panelRequest.dataset.rendered = '1';
            root._meta = meta;

            const verb = (meta.method || '?').toUpperCase();
            const verbColor = { GET:'#60a5fa', POST:'#a78bfa', PUT:'#fbbf24', DELETE:'#f87171', PATCH:'#fb923c' }[verb] || '#94a3b8';

            const pill = (label, value, color) => value == null || value === '' ? '' :
                '<div style="display:flex;align-items:center;gap:6px;padding:4px 10px;background:#0a0f1a;border:1px solid #1e293b;border-radius:4px;">'
                + '<span style="color:#64748b;font-size:10px;text-transform:uppercase;letter-spacing:.5px;">' + label + '</span>'
                + '<span style="color:' + (color || '#e2e8f0') + ';">' + esc(value) + '</span>'
                + '</div>';

            const headLine = '<div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #1e293b;">'
                + '<span style="font-weight:700;color:' + verbColor + ';font-size:12px;padding:4px 10px;background:#0a0f1a;border:1px solid ' + verbColor + ';border-radius:4px;">' + verb + '</span>'
                + '<span style="color:#cbd5e1;font-size:12px;word-break:break-all;flex:1;">' + esc(meta.uri) + '</span>'
                + (meta.ajax ? '<span style="color:#10b981;font-size:10px;background:#022c22;border:1px solid #064e3b;padding:2px 6px;border-radius:4px;">AJAX</span>' : '')
                + '</div>';

            const pills = '<div style="display:flex;flex-wrap:wrap;gap:6px;font-size:11px;margin-bottom:14px;">'
                + pill('class', meta.class, '#f472b6')
                + pill('action', meta.action, '#fbbf24')
                + pill('user', meta.session_user, '#86efac')
                + pill('ip', meta.ip)
                + pill('php', meta.php)
                + pill('mem', meta.memory, '#60a5fa')
                + pill('peak', meta.memory_peak, '#60a5fa')
                + pill('duration', meta.duration_ms + ' ms', '#a78bfa')
                + pill('session', (meta.session_id || '').substring(0, 8))
                + pill('req', (meta.request_id || '').substring(0, 8))
                + '</div>';

            const renderKv = (obj) => {
                if (!obj || !Object.keys(obj).length) return '<span style="color:#475569;font-style:italic;">empty</span>';
                return Object.entries(obj).map(([k, v]) => {
                    const val = typeof v === 'object' ? JSON.stringify(v) : String(v);
                    return '<div style="padding:3px 0;"><span style="color:#fbbf24;">' + esc(k) + '</span> <span style="color:#64748b;">=&gt;</span> <span style="color:#86efac;">' + esc(val) + '</span></div>';
                }).join('');
            };

            const kvBlock = (title, obj) =>
                '<div style="background:#0a0f1a;border:1px solid #1e293b;border-radius:6px;padding:10px 12px;">'
                + '<div style="color:#94a3b8;font-size:11px;margin-bottom:6px;font-weight:600;">' + title + ' (' + Object.keys(obj || {}).length + ')</div>'
                + '<div>' + renderKv(obj) + '</div>'
                + '</div>';

            const grid = '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;font-size:11px;margin-bottom:12px;">'
                + kvBlock('$_GET', meta.get)
                + kvBlock('$_POST', meta.post)
                + '</div>';

            const referer = meta.referer
                ? '<div style="color:#64748b;font-size:11px;word-break:break-all;padding:8px 12px;background:#0a0f1a;border:1px solid #1e293b;border-radius:4px;">↩ <span style="color:#94a3b8;">referer:</span> ' + esc(meta.referer) + '</div>'
                : '';

            const uaLine = meta.user_agent
                ? '<div style="color:#64748b;font-size:11px;word-break:break-all;padding:8px 12px;background:#0a0f1a;border:1px solid #1e293b;border-radius:4px;margin-top:8px;">🖥 <span style="color:#94a3b8;">user-agent:</span> ' + esc(meta.user_agent) + '</div>'
                : '';

            panelRequest.innerHTML = headLine + pills + grid + referer + uaLine;

            // Badge request
            let reqCount = 0;
            if (meta.class) reqCount++;
            if (meta.action) reqCount++;
            reqCount += Object.keys(meta.get || {}).length;
            reqCount += Object.keys(meta.post || {}).length;
            setBadge('request', reqCount);
        }

        // ── Renderiza SQL tab ──
        if (meta && !panelSql.dataset.rendered) {
            panelSql.dataset.rendered = '1';

            const typeColor = { SELECT:'#60a5fa', INSERT:'#86efac', UPDATE:'#fbbf24', DELETE:'#f87171', BEGIN:'#94a3b8', COMMIT:'#94a3b8' };
            const sqlHighlight = (s) => esc(s)
                .replace(/\b(SELECT|FROM|WHERE|AND|OR|JOIN|LEFT|RIGHT|INNER|OUTER|ON|GROUP BY|ORDER BY|LIMIT|OFFSET|INSERT INTO|VALUES|UPDATE|SET|DELETE FROM|AS|IN|NOT|NULL|IS|BETWEEN|LIKE|CASE|WHEN|THEN|ELSE|END|HAVING|UNION|DISTINCT|COUNT|SUM|AVG|MIN|MAX)\b/gi, '<span style="color:#a78bfa;font-weight:600;">$1</span>')
                .replace(/'([^']*)'/g, '<span style="color:#86efac;">\'$1\'</span>')
                .replace(/\b(\d+)\b/g, '<span style="color:#60a5fa;">$1</span>');

            const summary = '<div style="display:flex;gap:10px;align-items:center;margin-bottom:12px;padding-bottom:10px;border-bottom:1px solid #1e293b;font-size:11px;">'
                + '<span style="color:#94a3b8;">Total:</span>'
                + '<span style="color:#e2e8f0;font-weight:600;">' + (meta.sql_count || 0) + ' queries</span>'
                + (meta.sql_total_ms ? '<span style="color:#475569;">·</span><span style="color:#a78bfa;">' + meta.sql_total_ms + ' ms</span>' : '')
                + '</div>';

            const sqlList = (meta.sql_queries || []).map((q, i) => {
                const c = typeColor[q.type] || '#94a3b8';
                const dur = q.duration_ms != null ? q.duration_ms + ' ms' : '';
                return '<div style="padding:10px 12px;margin-bottom:8px;background:#0a0f1a;border:1px solid #1e293b;border-left:3px solid ' + c + ';border-radius:4px;font-size:11px;">'
                    + '<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;color:#64748b;">'
                    +   '<span style="color:#475569;">#' + (i + 1) + '</span>'
                    +   '<span style="color:' + c + ';font-weight:600;">' + esc(q.type || '?') + '</span>'
                    +   '<span style="color:#475569;">·</span>'
                    +   '<span>' + esc(q.db || '') + '</span>'
                    +   (dur ? '<span style="color:#475569;">·</span><span>' + esc(dur) + '</span>' : '')
                    +   '<span style="color:#475569;">·</span>'
                    +   '<span>' + esc(q.time || '') + '</span>'
                    + '</div>'
                    + '<div style="font-family:ui-monospace,monospace;color:#cbd5e1;line-height:1.5;word-break:break-word;white-space:pre-wrap;">' + sqlHighlight(q.sql) + '</div>'
                    + '</div>';
            }).join('');

            const empty = '<div style="text-align:center;padding:32px;color:#475569;font-style:italic;">no SQL queries captured</div>';

            panelSql.innerHTML = summary + (sqlList || empty);

            setBadge('sql', meta.sql_count || 0);
        }

        // ── Renderiza Dumps tab (append) ──
        for (const dump of dumps) {
            root._dumpCache.push(dump);
            const card = document.createElement('div');
            card.style.cssText = 'margin-bottom:14px;padding:12px 14px;background:#0a0f1a;border:1px solid #1e293b;border-left:3px solid #6366f1;border-radius:6px;';

            const head = document.createElement('div');
            head.style.cssText = 'display:flex;align-items:center;gap:10px;margin-bottom:8px;color:#94a3b8;font-size:11px;';
            head.innerHTML = '<span style="color:#a5b4fc;font-weight:600;">📄 ' + esc(dump.file || '?') + ':' + esc(dump.line || 0) + '</span>'
                + '<span style="color:#475569;">·</span>'
                + '<span>' + esc(dump.time || '') + '</span>'
                + '<span style="color:#475569;">·</span>'
                + '<span>' + (dump.items?.length || 0) + ' var(s)</span>';
            card.appendChild(head);

            for (const item of (dump.items || [])) {
                const row = document.createElement('div');
                row.style.cssText = 'padding:6px 0;border-top:1px dashed #1e293b;';
                row.innerHTML = '<div style="color:#64748b;font-size:10px;margin-bottom:3px;">#' + item.index + ' · ' + esc(item.type || '') + '</div>'
                    + '<div style="line-height:1.5;">' + (item.html || '') + '</div>';
                card.appendChild(row);
            }
            panelDumps.appendChild(card);
        }

        setBadge('dumps', root._dumpCache.length);

        // Se nova mensagem chegou com aba ativa dumps, auto-scroll
        if (root._activeTab === 'dumps') {
            panelDumps.scrollTop = panelDumps.scrollHeight;
        }
        try { root.focus(); } catch (e) {}
    },

    // ── Aplicação de operações (MadResponse) ─────────────────────────────────

    /**
     * Campo mascarado (numeric/money): o `[name]` é o input HIDDEN, e o texto
     * que o usuário vê é `display` no Alpine. Setar só o hidden (op `val`, de
     * `$this->form->set('total', …)`) trocava o valor do POST mas deixava a
     * tela mostrando o número velho.
     */
    _syncMaskedDisplay(el) {
        // Implementação única em mad-ui.js (_madSyncMaskedField), onde moram os
        // componentes mascarados. Fallback local pro caso do mad-ui (defer)
        // ainda não ter carregado.
        if (typeof _madSyncMaskedField === 'function') {
            _madSyncMaskedField(el);
            return;
        }
        if (!window.Alpine || el.type !== 'hidden') return;
        const box = el.closest('[x-data]');
        if (!box) return;
        try {
            const ad = Alpine.$data(box);
            if (ad && typeof ad.setValue === 'function') {
                ad.setValue(el.value);
            }
        } catch (e) { /* nó sem escopo Alpine */ }
    },

    /**
     * Aviso que sai junto de uma navegação completa.
     *
     * "Após salvar › Ir para outra página" (e "Tela inteira", que volta para a
     * listagem) respondem `toast('Cliente salvo.')` + `redirect(...)` no mesmo
     * lote: o aviso era desenhado e a página ia embora na hora, levando-o junto
     * — nunca dava para ler. Quando o lote tem um `redirect` sem `delay`, os
     * `toast`/`alert` dele são guardados na sessionStorage na SAÍDA da página
     * (`pagehide`) e o próximo carregamento os mostra uma vez (_replayFlash).
     * Só na saída: um redirect que não sai da página (download de arquivo) não
     * deixa aviso pendurado para depois — nem o de DOCUMENTO (`document`), que
     * abre numa aba do navegador e deixa o app onde está. Chamado pelo applyOps
     * e pelo _applyWireOps do mad-livewire.js (que aplica as ops uma a uma).
     *
     * Com `delay` o aviso é lido na própria página. Menos o de lista não gravada
     * (`unsaved`): a página troca sozinha e o levava sem ninguém ler. Ele vai
     * anotado no próprio `redirect` do lote, que chama o _keepUnread ao sair.
     */
    _flashBeforeLeaving(ops) {
        const late = Array.isArray(ops) ? ops.find(o => o && o.op === 'redirect' && o.delay && !o.document) : null;
        const unsaved = late ? ops.filter(o => o && o.op === 'alert' && o.unsaved) : [];
        if (unsaved.length) late.unsaved = unsaved;
        if (!Array.isArray(ops) || !ops.some(o => o && o.op === 'redirect' && !o.delay && !o.document)) return;
        const notes = ops.filter(o => o && (o.op === 'toast' || o.op === 'alert') && !o.muted);
        if (!notes.length) return;
        this._saveOnLeave(() => notes);
    },

    /**
     * O `redirect` com `delay` vai sair para `dest`: o aviso de lista não gravada
     * que a pessoa ainda não fechou aparece de novo lá, uma vez. Não quando o
     * destino é esta mesma tela: ela volta com as linhas como estão no banco.
     */
    _keepUnread(unsaved, dest) {
        try {
            const to = new URL(dest, window.location.href);
            if (to.origin + to.pathname + to.search === window.location.origin + window.location.pathname + window.location.search) return;
        } catch (e) { return; }
        this._saveOnLeave(() => unsaved.filter(o => o.box && o.box.isConnected));
    },

    /** Guarda, quando a página sair, os avisos que `notesOf()` disser nessa hora. */
    _saveOnLeave(notesOf) {
        if (typeof window === 'undefined' || !window.addEventListener) return;

        const save = () => {
            const notes = notesOf().map(({ box, ...o }) => o);   // `box`: o diálogo na tela
            if (!notes.length) return;
            try {
                window.sessionStorage.setItem(MAD_FLASH_KEY, JSON.stringify({ at: Date.now(), ops: notes }));
            } catch (e) { /* sessionStorage indisponível: o aviso só aparece aqui */ }
        };
        window.addEventListener('pagehide', save, { once: true });
        // Página que não saiu (o destino era um download): ninguém grava depois.
        setTimeout(() => window.removeEventListener('pagehide', save), 30000);
    },

    /** Mostra, uma vez, o aviso guardado por _flashBeforeLeaving na página anterior. */
    _replayFlash() {
        let raw = null;
        try {
            raw = window.sessionStorage.getItem(MAD_FLASH_KEY);
            if (raw !== null) window.sessionStorage.removeItem(MAD_FLASH_KEY);
        } catch (e) { return; }
        if (!raw) return;

        let data = null;
        try { data = JSON.parse(raw); } catch (e) { return; }
        if (!data || !Array.isArray(data.ops) || !(Date.now() - (Number(data.at) || 0) < 60000)) return;
        // Só aviso: nada que mexa na tela ou rode código vem da página anterior.
        const notes = data.ops.filter(o => o && (o.op === 'toast' || o.op === 'alert'));
        if (!notes.length) return;

        // madToast/MadDialog moram no mad-ui.js, que pode carregar depois deste.
        let tries = 0;
        const run = () => {
            if (!window.madToast && tries++ < 40) { setTimeout(run, 50); return; }
            this.applyOps(notes);
        };
        run();
    },

    /**
     * Aplica uma lista de operações retornadas pelo MadResponse::send().
     *
     * `scope` (opcional) = wrapper [mad-component] de quem fez a requisição —
     * o MadWire sempre passa. Com ele, o alvo do op é procurado primeiro no
     * componente (ver _opTarget).
     */
    async applyOps(ops, scope = null, opts = null) {
        // HTML que vem nos ops (html/append/replace…) usa os assets dele já
        // carregados (fw#603).
        try { await this.ensureAssets(JSON.stringify(ops)); } catch (e) {}
        if (typeof this._flashBeforeLeaving === 'function') this._flashBeforeLeaving(ops);
        // Calculado ANTES do loop: fechar a camada tira o `scope` do DOM.
        const gridsBehind = this._gridsBehindToRefresh(ops, scope);
        try {
            await this._applyOpsLoop(ops, scope, opts);
        } finally {
            if (gridsBehind.length && typeof MadWire !== 'undefined' && MadWire && typeof MadWire.refresh === 'function') {
                gridsBehind.forEach((el) => {
                    if (el.isConnected === false) return;
                    try { MadWire.refreshBehind(el); } catch (e) { console.error('[Mad] grade atrás da camada:', e); }
                });
            }
        }
    },

    /**
     * Cortina/modal que gravou e fechou (`toast` de sucesso + `closeDrawer()`)
     * sem dizer à tela de trás o que mudou (`manageRow`, `removeRow`,
     * `refreshScreen`, redirect): as telas com listagem POR TRÁS da camada
     * relêem, como o `<mad-calendar>` já fazia (fw#519) — também a listagem
     * de outra camada aberta por baixo (fórum #591). Fechar sem gravar
     * (Cancelar, sem aviso de sucesso) não relê nada. Tela com formulário relê
     * só as listas ({@see MadWire.refreshBehind}, fórum #519).
     */
    _gridsBehindToRefresh(ops, scope) {
        if (!Array.isArray(ops) || !scope || !scope.closest) return [];
        const names = ops.map((o) => (o && o.op) || '');
        if (!names.includes('close_overlay')) return [];
        if (!ops.some((o) => o && o.op === 'toast' && o.type === 'success')) return [];
        if (names.some((n) => ['manage_row', 'remove_row', 'manage_card', 'remove_card', 'refresh_screen', 'redirect', 'reload'].includes(n))) return [];
        const own = scope.matches && scope.matches('[mad-component]') ? scope : scope.closest('[mad-component]');
        const layer = own ? own.closest('[data-mad-overlay]') : null;
        if (!layer) return [];
        let found = [...document.querySelectorAll('[mad-component]')].filter((el) =>
            el !== own && !layer.contains(el) && !el.closest('[data-mad-overlay]') && el.querySelector('.mad-dg-wrap'));
        found = found.filter((el) => !found.some((other) => other !== el && other.contains(el)));
        // Listagem numa OUTRA camada aberta por trás (a lista embutida no
        // modal de baixo, fórum #591): relê só a tela que desenha a grade, não
        // a de fora — ela pode ser um formulário com alteração não salva.
        const behind = found.slice();
        [...document.querySelectorAll('.mad-dg-wrap')].forEach((grid) => {
            if (layer.contains(grid) || !grid.closest('[data-mad-overlay]')) return;
            if (behind.some((el) => el.contains(grid))) return;
            const comp = grid.closest('[mad-component]');
            if (comp && comp !== own && !layer.contains(comp) && !found.includes(comp)) found.push(comp);
        });
        return found;
    },

    /**
     * `opts` (opcional), de quem aplica a resposta em pedaços — o MadWire manda op por op (fórum #399):
     *   marked  a resposta INTEIRA marca erro de campo (o aviso de validação vem num pedaço e as marcas
     *           em outros; sem isso o aviso não via campo nenhum e ficava o genérico);
     *   reveal  false: não leva ao 1º campo aqui — quem chama faz isso uma vez, no fim da resposta.
     */
    async _applyOpsLoop(ops, scope = null, opts = null) {
        // Esta resposta marca erro de validação em algum campo (MadResponse::fieldError)?
        const marked = (opts && typeof opts.marked === 'boolean')
            ? opts.marked
            : Array.isArray(ops) && ops.some((o) => o && o.op === 'addClass' && o.content === 'mad-error');
        for (const op of ops) {
            const el = op.target ? this._opTarget(op.target, scope) : null;

            switch (op.op) {

                case 'html':
                    if (el) {
                        // Slot de erro do campo (`<p data-field-error>`) também é
                        // onde mora a dica (`hint`). O 1º erro guarda a dica; o
                        // clearFieldError() (html '') a devolve — antes ele
                        // apagava a dica de todo campo validado sem erro.
                        let content = op.content;
                        if (op.target && op.target.indexOf('data-field-error') !== -1 && el.hasAttribute) {
                            if (!el.hasAttribute('data-mad-hint') && !el.classList.contains('mad-error')) {
                                el.setAttribute('data-mad-hint', el.innerHTML);
                            }
                            if (!content && el.hasAttribute('data-mad-hint')) content = el.getAttribute('data-mad-hint');
                        }
                        el.innerHTML = content;
                        this._reinit(el);
                        // fieldError() em campo dentro de aba inativa (x-show):
                        // o slot existe no DOM mas fica invisível — ativa a aba.
                        // Resposta de validação (`marked`) não: no fim ela leva ao
                        // 1º campo NA ORDEM DA TELA; abrir aqui a aba do 1º erro da
                        // lista do servidor travava as abas nela (fórum #399).
                        if (!marked && op.content && op.target && op.target.indexOf('data-field-error') !== -1) {
                            this._revealFieldError(el);
                        }
                    }
                    break;

                case 'val':
                    // Rádio e checkbox/switch: o valor mora no `checked`. O alvo
                    // `[name="r"]` casa o 1º rádio do grupo, e escrever `el.value`
                    // trocava o valor DAQUELA opção ("Sim" passava a enviar vazio)
                    // sem marcar nada — fw#385. Marca a opção certa; `value` intacto.
                    if (el && (el.type === 'radio' || el.type === 'checkbox')) {
                        const want = String(op.content ?? '');
                        let group = [el];
                        if (el.type === 'radio') {
                            const box = (el.closest && el.closest('[data-mad-radio-group]')) || el.form
                                || el.ownerDocument || document;
                            group = Array.from(box.querySelectorAll('input[type="radio"]')).filter(r => r.name === el.name);
                            if (!group.length) group = [el];
                        }
                        const onOf = (c) => (c.hasAttribute && c.hasAttribute('data-value-on') ? c.getAttribute('data-value-on') : c.value);
                        const markedBefore = group.find(r => r.checked) || null;
                        if (op.onlyEmpty && markedBefore) break;
                        let target = el;
                        if (el.type === 'radio') {
                            group.forEach(r => { r.checked = want !== '' && String(r.value) === want; });
                            target = group.find(r => r.checked) || el;
                        } else {
                            el.checked = want !== '' && String(onOf(el)) === want;
                        }
                        const markedAfter = group.find(r => r.checked) || null;
                        // `madFromServer`: valor posto pelo servidor não dispara o
                        // "preencher valor quando" (fill-when, mad-ui.js) — fórum #277.
                        const ckIn = new Event('input', { bubbles: true });
                        ckIn.madFromServer = true;
                        target.dispatchEvent(ckIn);
                        const ckEv = new Event('change', { bubbles: true });
                        ckEv.madFromServer = true;
                        if (markedAfter === markedBefore) ckEv.madSameValue = true;
                        target.dispatchEvent(ckEv);
                        // Rádio-botão: o realce segue a marca (o ouvinte do change
                        // realçaria o 1º rádio quando o grupo é limpo).
                        group.forEach(r => {
                            const lbl = r.closest ? r.closest('.mad-radio-btn') : null;
                            if (lbl && lbl.classList) lbl.classList.toggle('is-active', !!r.checked);
                        });
                        break;
                    }
                    if (el) {
                        if (op.onlyEmpty && el.value) break;
                        const valBefore = el.value;
                        // MAD Select: o widget só re-projeta pelo setValue (o
                        // `change` não sincroniza). Com `el.value` cru, o
                        // form->set('uf', 'PR') gravava no <select> nativo e a
                        // tela continuava em "Selecione...". Silent: o change
                        // sai logo abaixo, uma vez só.
                        if (el._madSelect) el._madSelect.setValue(op.content, true);
                        else el.value = op.content;
                        this._syncMaskedDisplay(el);
                        // `madFromServer`: um registro carregado no formulário
                        // (form->set) não pode disparar o "preencher valor quando"
                        // do fill-when — ele só reage a mudança feita na tela.
                        const valIn = new Event('input', { bubbles: true });
                        valIn.madFromServer = true;
                        el.dispatchEvent(valIn);
                        // Mesmo valor: os ouvintes de `change` recebem o evento,
                        // o On Change do campo (`mad:change`) não — fw#139.
                        const valEv = new Event('change', { bubbles: true });
                        valEv.madFromServer = true;
                        if (String(el.value) === String(valBefore)) valEv.madSameValue = true;
                        el.dispatchEvent(valEv);
                    }
                    break;

                case 'attr':
                    if (el) el.setAttribute(op.attr, op.content);
                    break;

                case 'addClass':
                    if (el) el.classList.add(...op.content.split(' '));
                    break;

                case 'removeClass':
                    if (el) el.classList.remove(...op.content.split(' '));
                    break;

                case 'show':
                    if (el) el.style.display = '';
                    break;

                case 'hide':
                    if (el) el.style.display = 'none';
                    break;

                case 'toast':
                    // Lista que não foi gravada: a mensagem de sucesso se cala ao lado do
                    // aviso (MadForm::settleNoticeTails), e o resto do lote segue igual.
                    if (op.muted) break;
                    // Com os campos marcados por esta resposta, o resumo vai para a faixa fixa no topo
                    // do formulário, com um link para cada campo (fw#645): o toast sumia sozinho. Sem
                    // formulário em volta dos campos, o toast de sempre.
                    if ((op.plain ?? op.message) === this.VALIDATION_TOAST && marked
                        && this._madErrorBanner(this._madErrorBannerHost(scope), { who: op.who || '' })) break;
                    if (window.madToast) {
                        // "Corrija os erros antes de continuar." sozinho não dizia QUAIS: com os campos já
                        // marcados por esta resposta, o aviso diz o que corrigir e lista os campos, cada
                        // um levando ao campo (ver _madErrorToast). Com o nome do usuário na frente
                        // (fórum #235) o op traz o texto original em `plain`.
                        const isValidation = (op.plain ?? op.message) === this.VALIDATION_TOAST && marked;
                        const detail = isValidation
                            ? this._madErrorToast(this._madErrorItems(scope), op.who || '', (it) => this._madRevealFirstError(scope, it))
                            : null;
                        madToast(Object.assign({ message: op.message, type: op.type || 'info', title: op.title || '', position: op.position || 'top-right' }, detail || {}));
                    }
                    break;

                case 'dump_modal':
                    Mad.openDumpModal(op.dumps || [], op.meta || null);
                    break;

                case 'alert':
                    if (op.muted) break;
                    {
                        const box = MadDialog.show({ type: op.type, title: op.title, message: op.message });
                        if (op.unsaved) op.box = box;
                    }
                    break;

                case 'reload':
                    // Chama método PHP e injeta resultado no target
                    await this.exec(`${op.class}@${op.method}`, op.params || {}, op.target);
                    break;

                case 'redirect': {
                    // Navegação COMPLETA (full page), não SPA — carrega o casco
                    // do destino (ex.: shell admin pós-login). Web-aware: usa o
                    // rewrite do mad-web-routing (MadWebRoute) p/ virar /app/* no
                    // modo web; no modo legado vai a URL crua. 100% MAD.
                    const _dest = (typeof window.MadWebRoute === 'function')
                        ? window.MadWebRoute(op.url) : op.url;
                    // Destino é um DOCUMENTO (o PDF de /app/docs/..., marcado pelo
                    // MadResponse::redirectUrl): abre numa aba do navegador como o
                    // clique da ação de documento. Navegar a página trocava o app
                    // inteiro pelo PDF.
                    if (op.document) {
                        if (op.delay) setTimeout(() => this.openDocument(_dest), op.delay);
                        else this.openDocument(_dest);
                        break;
                    }
                    // A página vai sair: a gaveta aberta pela URL que fechar no
                    // mesmo lote não navega por conta própria (fw#638).
                    this._leavingAt = Date.now() + (Number(op.delay) || 0);
                    if (op.delay) {
                        setTimeout(() => {
                            if (op.unsaved) this._keepUnread(op.unsaved, _dest);
                            window.location.href = _dest;
                        }, op.delay);
                    } else {
                        window.location.href = _dest;
                    }
                    break;
                }

                case 'script': {
                    // O escopo fica visível ao script durante o eval: um
                    // MadResponse::emit() de dentro de uma ação (saída do PHP que
                    // o handler vira op 'script') mira o MESMO componente.
                    const prevScope = this._opScope;
                    this._opScope = scope;
                    // eslint-disable-next-line no-eval
                    try { eval(op.content); } catch (e) { console.error('Mad script op:', e); }
                    finally { this._opScope = prevScope; }
                    break;
                }

                case 'reload_completion':
                    window[op.var] = op.items;
                    break;

                case 'mad_hide': {
                    const sel = this._madScopeSelector(op.scope, op.name);
                    this._opTargets(sel, scope).forEach(n => n.classList.add('mad-hidden'));
                    break;
                }

                case 'mad_show': {
                    const sel = this._madScopeSelector(op.scope, op.name);
                    this._opTargets(sel, scope).forEach(n => n.classList.remove('mad-hidden'));
                    break;
                }

                case 'mad_readonly':
                    this._madApplyReadonly(op.name, !!op.readonly);
                    break;

                case 'focus':
                    this._madFocusField(op.name, scope);
                    break;

                case 'mad_disabled': {
                    const safe = CSS.escape ? CSS.escape(op.name) : String(op.name).replace(/"/g, '\\"');
                    document.querySelectorAll(`[data-mad-btn="${safe}"]`).forEach(el => {
                        if (el.tagName === 'BUTTON') {
                            el.disabled = !!op.disabled;
                        } else {
                            // <a> renderizado pelo <mad-btn href=...>
                            if (op.disabled) {
                                el.setAttribute('aria-disabled', 'true');
                                el.setAttribute('tabindex', '-1');
                                el.style.opacity = '.45';
                                el.style.pointerEvents = 'none';
                            } else {
                                el.removeAttribute('aria-disabled');
                                el.removeAttribute('tabindex');
                                el.style.opacity = '';
                                el.style.pointerEvents = '';
                            }
                        }
                    });
                    break;
                }

                case 'fl_combo': {
                    // setItems('campo[]') — aplica em TODAS as rows dos field-lists
                    if (typeof _madFlApplyComboAll === 'function') {
                        // Escopo ao wrapper do componente atual (se disponível)
                        const w = document.querySelector('[mad-component]');
                        _madFlApplyComboAll(w || document, op.target, op.options);
                    }
                    break;
                }

                case 'files_saved': {
                    // Upload Múltiplo / célula Arquivos da Lista de itens: o servidor
                    // gravou os arquivos que o campo mandou como NOVOS (ver
                    // MadForm::_announceSavedFiles). O campo é o `[data-mad-upload]`
                    // de nome `op.field` DESTE componente; é ele quem troca os
                    // novos por gravados (markSaved) — senão os mandaria de novo, e
                    // cada Salvar regravaria o anexo com outra chave.
                    if (!window.Alpine || typeof Alpine.$data !== 'function') break;
                    const live  = scope && scope.isConnected !== false ? scope : null;
                    // ownedNodes: inclui o campo que mora num painel teleportado
                    // (cortina / modal dentro da tela) e a célula dentro da lista.
                    const nodes = (live && typeof MadWire !== 'undefined' && MadWire && typeof MadWire.ownedNodes === 'function')
                        ? MadWire.ownedNodes(live, '[data-mad-upload]')
                        : Array.from((live || document).querySelectorAll('[data-mad-upload]'));
                    nodes.forEach((node) => {
                        if (node.getAttribute('data-mad-upload') !== op.field) return;
                        try {
                            const ad = Alpine.$data(node);
                            if (ad && typeof ad.markSaved === 'function') ad.markSaved(op.files || []);
                        } catch (e) { console.error('Mad files_saved:', e); }
                    });
                    break;
                }

                case 'fl_rows':
                case 'fl_drop':
                case 'df_add':
                case 'df_add_many':
                case 'df_delete':
                case 'df_display':
                case 'df_field_error': {
                    // Ops de lista (field-list / detail-form). Chegam aqui quando o
                    // servidor redesenha o componente inteiro (html + ops) — ex.: a
                    // ação do before-add mexeu numa prop array. O código é o MESMO
                    // do caminho parcial (MadWire.applyListOp); antes o df_add caía
                    // no default deste switch e a linha não entrava, sem aviso.
                    const live = scope && scope.isConnected !== false ? scope : null;
                    const w = live || document.querySelector('[mad-component]');
                    if (w && typeof MadWire !== 'undefined' && MadWire && typeof MadWire.applyListOp === 'function') {
                        MadWire.applyListOp(op, w);
                    } else if (op.op === 'fl_rows') {
                        // Sem o MadWire carregado: só o fl_rows, como sempre.
                        const root = w || document;
                        const fl = root.querySelector(`[data-mad-fl-name="${op.target}"]`)
                                || root.querySelector(`[data-mad-df-name="${op.target}"]`);
                        if (fl && window.Alpine) {
                            try {
                                const ad = Alpine.$data(fl);
                                if (ad) ad.rows = op.rows || [];
                            } catch (e) { console.error('Mad fl_rows:', e); }
                        }
                    }
                    break;
                }

                case 'reload_combo': {
                    const sel = _madFindSelect(op.name, op.scope);
                    if (!sel) break;
                    const comboBefore = sel.value;
                    // Limpa options atuais
                    sel.innerHTML = '';
                    // Placeholder (opcional)
                    if (op.placeholder !== null && op.placeholder !== undefined) {
                        const ph = document.createElement('option');
                        ph.value = '';
                        ph.textContent = op.placeholder;
                        sel.appendChild(ph);
                    }
                    // Monta novas options
                    (op.items || []).forEach(item => {
                        const o = document.createElement('option');
                        o.value = item.value;
                        o.textContent = item.label;
                        if (op.selected !== null && op.selected !== undefined && String(op.selected) === String(item.value)) {
                            o.selected = true;
                        }
                        sel.appendChild(o);
                    });
                    // Notifica listeners (Alpine mad:model, depends-on, etc). O
                    // On Change do combo (`mad:change`) só quando o VALOR mudou:
                    // trocar a lista com o técnico ainda vazio chamava o método
                    // do combo à toa, e a resposta dele redesenhava a tela
                    // (fw#139).
                    const comboEv = new Event('change', { bubbles: true });
                    if (sel.value === comboBefore) comboEv.madSameValue = true;
                    sel.dispatchEvent(comboEv);
                    // MAD Select (mad-dbcombo/unique-search): re-projeta a UI a partir
                    // do <select> nativo (já reconstruído acima — fonte da verdade).
                    if (sel._madSelect) {
                        sel._madSelect.refreshOptions(true);
                    }
                    break;
                }

                // Acrescenta UMA option e seleciona — sem recarregar a lista.
                // É o retorno do formulário aberto por "Sem resultados →
                // Cadastrar novo" (MadComponent::returnToCombo).
                // SEM await aqui: em mad-livewire.js o `close_overlay` é tratado
                // inline no forEach enquanto ops desconhecidos caem num
                // Mad.applyOps NÃO aguardado — um await inverteria a ordem e o
                // drawer fecharia antes da option entrar.
                case 'combo_add_option': {
                    // <mad-seek create>: o campo de busca não tem <select> — a
                    // chave vai para o hidden e o seek resolve texto + <mad-fill>.
                    const seek = _madFindSeek(op.name, op.scope);
                    if (seek) {
                        seek.dispatchEvent(new CustomEvent('mad-seek-created', { detail: { id: op.value, label: op.label } }));
                        break;
                    }
                    const sel = _madFindSelect(op.name, op.scope);
                    if (!sel) {
                        console.warn('[Mad] combo_add_option: <select> não encontrado para', op.name);
                        break;
                    }
                    if (sel._madSelect) {
                        // MAD Select: escreve no <select> nativo (fonte da
                        // verdade) e re-projeta. addItem() já dispara o change.
                        sel._madSelect.addOption({ value: op.value, text: op.label });
                        if (op.select !== false) sel._madSelect.addItem(op.value, false);
                        sel._madSelect.refreshOptions(false);
                        sel._madSelect.close();
                    } else {
                        let opt = Array.from(sel.options).find(o => o.value === String(op.value));
                        if (!opt) {
                            opt = document.createElement('option');
                            opt.value = op.value;
                            opt.textContent = op.label;
                            sel.appendChild(opt);
                        }
                        if (op.select !== false) {
                            opt.selected = true;
                            sel.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }
                    break;
                }

                // Lápis (`allow-edit`): o cadastro salvo volta e a option JÁ existente
                // troca de rótulo; o change dispara de novo os campos que o combo
                // preenche (auto-fill, `{combo->campo}`), com o registro salvo.
                // A chave não muda, então a lista dos combos que dependem dele
                // (`depends-on`) também não: o change vai marcado (`madSameKey`)
                // e a cascata não limpa o filho nem o neto (fórum #519). Se o
                // combo estava em outro registro, o change é o comum.
                case 'combo_update_option': {
                    const sel = _madFindSelect(op.name, op.scope);
                    if (!sel) {
                        console.warn('[Mad] combo_update_option: <select> não encontrado para', op.name);
                        break;
                    }
                    const keyBefore = sel.value;
                    let opt = Array.from(sel.options).find(o => o.value === String(op.value));
                    if (!opt) {
                        opt = document.createElement('option');
                        opt.value = op.value;
                        sel.appendChild(opt);
                    }
                    opt.textContent = op.label;
                    if (sel._madSelect) {
                        sel._madSelect.addOption({ value: op.value, text: op.label });
                        if (op.select !== false) sel._madSelect.addItem(op.value, true);
                        sel._madSelect.refreshOptions(true);
                        sel._madSelect.close();
                    } else if (op.select !== false) {
                        opt.selected = true;
                    }
                    const changed = new Event('change', { bubbles: true });
                    if (sel.value === keyBefore) changed.madSameKey = true;
                    sel.dispatchEvent(changed);
                    break;
                }

                case 'reload_radio': {
                    const wrap = document.querySelector(`[data-mad-radio-group="${op.name}"]`);
                    if (!wrap) break;
                    const isButton = wrap.classList.contains('mad-radio-btn-group');
                    wrap.innerHTML = '';
                    (op.items || []).forEach(item => {
                        const oId = `${op.name}_${String(item.value).replace(/[^a-zA-Z0-9_]/g, '_')}`;
                        const isChecked = op.selected !== null && op.selected !== undefined && String(op.selected) === String(item.value);

                        if (isButton) {
                            const label = document.createElement('label');
                            label.className = 'mad-radio-btn' + (isChecked ? ' is-active' : '');
                            label.setAttribute('for', oId);

                            const input = document.createElement('input');
                            input.type = 'radio';
                            input.id = oId;
                            input.name = op.name;
                            input.value = item.value;
                            input.className = 'mad-radio-btn-input';
                            if (isChecked) input.checked = true;

                            const txt = document.createElement('span');
                            txt.className = 'mad-radio-btn-label';
                            txt.textContent = item.label;

                            label.appendChild(input);
                            label.appendChild(txt);
                            wrap.appendChild(label);
                        } else {
                            const label = document.createElement('label');
                            label.className = 'mad-radio-wrap';
                            label.setAttribute('for', oId);

                            const input = document.createElement('input');
                            input.type  = 'radio';
                            input.id    = oId;
                            input.name  = op.name;
                            input.value = item.value;
                            input.className = 'mad-radio';
                            if (isChecked) input.checked = true;

                            const circle = document.createElement('span');
                            circle.className = 'mad-radio-circle';

                            const txt = document.createElement('span');
                            txt.className = 'mad-radio-label';
                            txt.textContent = item.label;

                            label.appendChild(input);
                            label.appendChild(circle);
                            label.appendChild(txt);
                            wrap.appendChild(label);
                        }
                    });
                    wrap.dispatchEvent(new Event('change', { bubbles: true }));
                    break;
                }

                case 'reload_checkbox_group': {
                    const wrap = this._opTarget(`.mad-checkbox-group[data-mad-model="${op.name}"]`, scope);
                    if (!wrap) break;
                    const sel = (op.selected || []).map(String);
                    // break-items: os espaçadores de quebra são filhos do container
                    // e morrem no innerHTML=''. O blade grava o N em data-mad-break
                    // para que a reconstrução os recoloque.
                    const brk = parseInt(wrap.dataset.madBreak || '0', 10) || 0;
                    const total = (op.items || []).length;
                    wrap.innerHTML = '';
                    (op.items || []).forEach((item, idx) => {
                        const chkId = `${op.name}_${item.value}`;
                        const label = document.createElement('label');
                        label.className = 'mad-checkbox-wrap';
                        label.setAttribute('for', chkId);

                        const input = document.createElement('input');
                        input.type  = 'checkbox';
                        input.id    = chkId;
                        input.name  = `${op.name}[]`;
                        input.value = item.value;
                        input.className = 'mad-checkbox';
                        if (sel.includes(String(item.value))) input.checked = true;

                        const box = document.createElement('span');
                        box.className = 'mad-checkbox-box';

                        const txt = document.createElement('span');
                        txt.className = 'mad-checkbox-label';
                        txt.textContent = item.label;

                        label.appendChild(input);
                        label.appendChild(box);
                        label.appendChild(txt);
                        wrap.appendChild(label);

                        if (brk > 0 && (idx + 1) % brk === 0 && idx + 1 < total) {
                            const spacer = document.createElement('div');
                            spacer.className = 'mad-checkbox-break';
                            wrap.appendChild(spacer);
                        }
                    });
                    wrap.dispatchEvent(new Event('change', { bubbles: true }));
                    break;
                }

                case 'reload_multi_entry': {
                    const sel = this._opTarget(`select[name="${op.name}[]"][data-mad-multientry]`, scope);
                    if (!sel) break;
                    const selected = (op.selected || []).map(String);

                    // Reconstrói as options no <select> nativo (fonte da verdade)
                    sel.innerHTML = '';
                    (op.items || []).forEach(item => {
                        const o = document.createElement('option');
                        o.value = item.value;
                        o.textContent = item.label;
                        if (selected.includes(String(item.value))) o.selected = true;
                        sel.appendChild(o);
                    });
                    sel.dispatchEvent(new Event('change', { bubbles: true }));
                    // MAD Select: re-projeta a UI
                    if (sel._madSelect) sel._madSelect.refreshOptions(true);
                    break;
                }

                case 'reload_sort_list': {
                    const wrap = this._opTarget(`[data-mad-sort-list="${op.name}"]`, scope);
                    if (!wrap) break;
                    const selected = (op.selected || []).map(String);
                    const itemsMap = new Map();
                    (op.items || []).forEach(i => itemsMap.set(String(i.value), i.label));

                    // Ordena: selecionados primeiro (na ordem informada), resto depois
                    const ordered = [];
                    selected.forEach(k => { if (itemsMap.has(k)) ordered.push({ value: k, label: itemsMap.get(k) }); });
                    itemsMap.forEach((label, value) => {
                        if (!selected.includes(value)) ordered.push({ value, label });
                    });

                    wrap.innerHTML = '';
                    ordered.forEach(item => {
                        const div = document.createElement('div');
                        div.className = 'mad-sort-item';
                        div.dataset.key = item.value;

                        const handle = document.createElement('span');
                        handle.className = 'mad-sort-handle';
                        handle.innerHTML = '<i data-lucide="grip-vertical"></i>';

                        const lbl = document.createElement('span');
                        lbl.className = 'mad-sort-label';
                        lbl.textContent = item.label;

                        const hidden = document.createElement('input');
                        hidden.type  = 'hidden';
                        hidden.name  = `${op.name}[]`;
                        hidden.value = item.value;

                        div.appendChild(handle);
                        div.appendChild(lbl);
                        div.appendChild(hidden);
                        wrap.appendChild(div);
                    });

                    // Reinicializa lucide icons
                    if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                    wrap.dispatchEvent(new Event('change', { bubbles: true }));
                    break;
                }

                case 'choice_marks': {
                    // Só a seleção mudou: as opções, o visual e a busca do campo ficam.
                    const box = this._opTarget(`.mad-checkbox-group[data-mad-model="${op.name}"], select[multiple][name="${op.name}[]"], [data-mad-sort-list="${op.name}"]`, scope);
                    if (!box) break;
                    const marks = (op.items || []).map(i => String(i.value));
                    if (box.tagName === 'SELECT') {
                        // Busca no servidor: a opção marcada pode ainda não estar no campo.
                        (op.items || []).forEach(i => {
                            if (!Array.from(box.options).some(o => o.value === String(i.value))) box.add(new Option(i.label, i.value));
                        });
                        Array.from(box.options).forEach(o => { o.selected = marks.includes(o.value); });
                        if (box._madSelect) box._madSelect.refreshOptions(true);
                    } else if (box.hasAttribute('data-mad-sort-list')) {
                        const rows = Array.from(box.children);
                        marks.forEach(v => { const row = rows.find(r => r.dataset && r.dataset.key === v); if (row) box.appendChild(row); });
                    } else {
                        box.querySelectorAll('input[type="checkbox"]').forEach(c => { c.checked = marks.includes(String(c.value)); });
                    }
                    // As condições da tela acompanham; o On Change do campo, não:
                    // ninguém escolheu nada.
                    const ev = new Event('change', { bubbles: true });
                    ev.madFromServer = true;
                    ev.madSameValue = true;
                    box.dispatchEvent(ev);
                    break;
                }

                case 'reload_checklist': {
                    // Da tela que respondeu: com outra tela aberta atrás e o mesmo
                    // nome de campo, a primeira da página recebia as marcas dela.
                    const wrap = this._opTarget(`[data-mad-checklist="${op.name}"]`, scope);
                    if (!wrap) break;
                    // Os itens e as marcas são estado do x-data="madChecklist(...)".
                    // Até a 5.430.8 as marcas iam para `data.ids`, que o componente
                    // não lê: a lista ficava com as marcas do registro anterior e o
                    // Salvar as gravava neste (fórum #650).
                    if (window.Alpine && typeof Alpine.$data === 'function') {
                        const data = Alpine.$data(wrap);
                        if (data && typeof data.reloadMarks === 'function') {
                            data.reloadMarks(op.items, op.keep_marks ? null : op.selected || []);
                        } else if (data) {
                            data.items = op.items || [];
                            if (!op.keep_marks) data.checkedIds = (op.selected || []).map(String);
                        }
                    }
                    break;
                }

                case 'remove_row': {
                    const row = document.querySelector(`tr[data-row-id="${_madCssId(op.rowId)}"]`);
                    // Grid DESTA linha — o rodapé dela é acertado no fim do case.
                    const rowWrap = row ? row.closest('.mad-dg-wrap') : null;
                    const cardWrap = rowWrap ? null : _madGridEl(op.gridKey, '.mad-dg-cards');
                    // Editor da célula aberto nesta linha: é largado ANTES de
                    // ela sair — o blur do campo removido não grava nada.
                    if (row) _madGridRowGone(row);
                    if (row) row.remove();
                    // row-detail: a 2a linha descritiva do registro. Sem isto
                    // ela sobrevivia sozinha a exclusao da linha.
                    _madRemoveRowDetail(op.rowId);
                    // E a linha anexada (form rápido / <mad-row-expand>) também.
                    _madRemoveRowAttach(op.rowId);
                    // Also remove card view counterpart
                    const cardRm = document.querySelector(`[data-card-id="${_madCssId(op.rowId)}"]`);
                    if (cardRm) cardRm.remove();
                    // Restaura o empty-state quando a ULTIMA linha/card sai
                    // (tabela E cards) — "Nenhum registro" volta sem reload.
                    const dgBody = _madGridEl(op.gridKey, '.mad-dg-body');
                    if (dgBody && !_madGridOwn(dgBody, 'tr[data-row-id]')) {
                        const emptyTr = _madGridOwn(dgBody, '.mad-dg-empty-row');
                        if (emptyTr) emptyTr.style.display = '';
                    }
                    const dgCards = _madGridEl(op.gridKey, '.mad-dg-cards');
                    if (dgCards && !dgCards.querySelector('.mad-dg-card')) {
                        const cardsEmpty = _madGridEl(op.gridKey, '.mad-dg-cards-empty');
                        if (cardsEmpty) cardsEmpty.style.display = '';
                    }
                    // "1–1 de 1" com a lista vazia: o rodapé acompanha a remoção.
                    if (rowWrap) _madGridFooterAfterRemove(rowWrap);
                    // E o total do rodapé deixa de contar a linha que saiu.
                    if (rowWrap) _madGridTotalsStale(rowWrap, ops);
                    // Saiu da tela aberta numa linha expansível: o número dela muda.
                    _madRowCountStale(rowWrap || cardWrap);
                    break;
                }

                case 'row_count': {
                    _madApplyRowCount(op);
                    break;
                }

                case 'grid_totals': {
                    const totalsWrap = op.gridKey
                        ? document.querySelector('.mad-dg-wrap[data-grid-key="' + _madCssId(op.gridKey) + '"]')
                        : document.querySelector('.mad-dg-wrap');
                    _madApplyGridTotals(totalsWrap, op.totals);
                    // O total chegou: o pedido de rodapé que um manage_row da
                    // MESMA resposta agendou (as ops de uma resposta parcial
                    // entram uma a uma) não precisa mais sair.
                    if (totalsWrap) clearTimeout(totalsWrap._madTotalsTimer);
                    break;
                }

                case 'gantt_patch_task':
                case 'gantt_patch_tasks': {
                    const list = op.op === 'gantt_patch_task'
                        ? [{ id: op.taskId, start: op.start, end: op.end }]
                        : (op.tasks || []);
                    const selector = op.selector || '.mad-gantt';
                    const ganttRoots = document.querySelectorAll(selector);
                    ganttRoots.forEach((el) => {
                        if (!el || !el._x_dataStack) return;
                        // Alpine.$data() resolves the component instance regardless of nested stacks
                        const data = (window.Alpine && Alpine.$data) ? Alpine.$data(el) : null;
                        if (!data) return;
                        list.forEach((entry) => {
                            const t = data._getTask && data._getTask(entry.id);
                            if (!t) return;
                            // `undefined` = não mexe; null/'' = limpa a data
                            if (entry.start !== undefined) t.start = entry.start;
                            if (entry.end   !== undefined) t.end   = entry.end;
                        });
                        // Recompute geometry + repatch all bars in the list
                        if (data._fullRecompute) data._fullRecompute();
                        if (data._renderAll)    data._renderAll();
                    });
                    break;
                }

                case 'gantt_upsert_task': {
                    const selector = op.selector || '.mad-gantt';
                    document.querySelectorAll(selector).forEach((el) => {
                        const data = (window.Alpine && Alpine.$data) ? Alpine.$data(el) : null;
                        if (!data || !Array.isArray(data.tasks)) return;
                        // Normalização canônica (id string, milestone via type,
                        // progress em fração) — igual ao ingest do init; sem
                        // ela o upsert quebrava a invariante do componente.
                        const norm = (window.MadGantt && MadGantt.util && MadGantt.util.normalizeTask)
                            ? MadGantt.util.normalizeTask(op.task || {}, data.progressScale)
                            : (op.task || {});
                        const id = String(norm.id || '');
                        if (!id) return;
                        const idx = data.tasks.findIndex(t => String(t.id) === id);
                        if (idx >= 0) {
                            // merge — preserva chaves internas (expanded, resourceIds, ...)
                            data.tasks[idx] = Object.assign({}, data.tasks[idx], norm);
                        } else {
                            data.tasks.push(norm);
                        }
                        if (data._fullRecompute) data._fullRecompute();
                        if (data._renderAll)    data._renderAll();
                    });
                    break;
                }

                case 'gantt_remove_task': {
                    const selector = op.selector || '.mad-gantt';
                    const ids = new Set([String(op.taskId), ...((op.alsoRemove || []).map(String))]);
                    document.querySelectorAll(selector).forEach((el) => {
                        const data = (window.Alpine && Alpine.$data) ? Alpine.$data(el) : null;
                        if (!data || !Array.isArray(data.tasks)) return;
                        data.tasks = data.tasks.filter(t => !ids.has(String(t.id)));
                        if (Array.isArray(data.dependencies)) {
                            data.dependencies = data.dependencies.filter(
                                d => !ids.has(String(d.from)) && !ids.has(String(d.to)));
                        }
                        if (data._fullRecompute) data._fullRecompute();
                        if (data._renderAll)    data._renderAll();
                    });
                    break;
                }

                case 'manage_row': {
                    const existing = document.querySelector(`tr[data-row-id="${_madCssId(op.rowId)}"]`);
                    // Grade com quebra, gravada de fora dela (cortina, janela):
                    // relê a página — grupo, contagem e subtotais vêm do
                    // servidor (fórum #506). Editor aberto nesta linha segura a
                    // op como sempre e a devolve ao fechar.
                    const groupedWrap = _madGridGroupedWrap(op, existing, scope);
                    const countOff = _madRowCountOff(op);
                    if (groupedWrap) {
                        op._madGrouped = true;
                        if (existing && _madGridHoldRow(existing, op)) break;
                        if (_madGridGroupedReload(groupedWrap, op)) break;
                    }
                    if (existing) {
                        if (!op.html) {
                            // renderSingleRow não achou o registro (escopo/tenant/
                            // conexão): trocar a linha por '' a APAGAVA em silêncio.
                            // Mantém a linha velha e avisa — o banco está salvo, só a
                            // tela não reflete até recarregar.
                            console.warn('[mad] manage_row sem HTML para', op.rowId, '- linha mantida');
                            break;
                        }
                        // Editor da célula aberto NESTA linha (o usuário já
                        // está digitando de novo): a grade guarda a op e a
                        // devolve quando o editor fechar. O rodapé de totais
                        // não depende da linha e segue agora.
                        if (_madGridHoldRow(existing, op)) {
                            _madGridTotalsStale(existing.closest('.mad-dg-wrap'), ops);
                            break;
                        }
                        // A detail antiga e irma da <tr>: o outerHTML abaixo nao
                        // a alcanca, e o html novo ja traz a sua — sem remover,
                        // a descricao velha ficava duplicada logo abaixo.
                        _madRemoveRowDetail(op.rowId);
                        existing.outerHTML = op.html;
                        const updated = document.querySelector(`tr[data-row-id="${_madCssId(op.rowId)}"]`);
                        if (updated) {
                            updated.classList.add('mad-dg-row-highlight');
                            _madRowExpandKeep(updated);
                            if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                            if (window.Alpine) Alpine.initTree(updated);
                            _madInitRowDetail(op.rowId);
                            setTimeout(() => updated.classList.remove('mad-dg-row-highlight'), 2500);
                            _madRevealRow(updated);
                            if (op.cellError) _madMarkCellError(updated, op.cellError);
                        }
                    } else {
                        const tbody = _madGridEl(op.gridKey, '.mad-dg-body');
                        if (tbody) {
                            // Esconde (nao remove) o empty-state — remove_row o
                            // mostra de novo quando a lista esvazia.
                            const emptyTr = _madGridOwn(tbody, '.mad-dg-empty-row');
                            if (emptyTr) emptyTr.style.display = 'none';
                            tbody.insertAdjacentHTML('afterbegin', op.html);
                            const newRow = tbody.querySelector(`tr[data-row-id="${_madCssId(op.rowId)}"]`);
                            if (newRow) _madGridFooterAfterInsert(newRow.closest('.mad-dg-wrap'));
                            if (newRow) {
                                newRow.classList.add('mad-dg-row-highlight');
                                if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                                if (window.Alpine) Alpine.initTree(newRow);
                                _madInitRowDetail(op.rowId);
                                setTimeout(() => newRow.classList.remove('mad-dg-row-highlight'), 2500);
                                _madRevealRow(newRow);
                            }
                        }
                    }
                    // Linha sozinha na página: cabeçalho de quem reabre (fórum #521).
                    if (op.heads) {
                        const shaped = document.querySelector(`tr[data-row-id="${_madCssId(op.rowId)}"]`);
                        if (shaped) _madGridHeadShapes(shaped.closest('.mad-dg-wrap'), op.heads);
                    }
                    // Card view counterpart
                    if (op.cardHtml) {
                        const existingCard = document.querySelector(`[data-card-id="${_madCssId(op.rowId)}"]`);
                        if (existingCard) {
                            existingCard.outerHTML = op.cardHtml;
                            const updatedCard = document.querySelector(`[data-card-id="${_madCssId(op.rowId)}"]`);
                            if (updatedCard) {
                                updatedCard.classList.add('mad-dg-card-highlight-anim');
                                if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                                if (window.Alpine) Alpine.initTree(updatedCard);
                                setTimeout(() => updatedCard.classList.remove('mad-dg-card-highlight-anim'), 2500);
                                _madRevealRow(updatedCard);
                            }
                        } else {
                            const cardsWrap = _madGridEl(op.gridKey, '.mad-dg-cards');
                            if (cardsWrap) {
                                // Lista estava vazia: esconde o empty-state irmao
                                // (remove_row o mostra de novo ao esvaziar).
                                const cardsEmpty = _madGridEl(op.gridKey, '.mad-dg-cards-empty');
                                if (cardsEmpty) cardsEmpty.style.display = 'none';
                                cardsWrap.insertAdjacentHTML('afterbegin', op.cardHtml);
                                const newCard = cardsWrap.querySelector(`[data-card-id="${_madCssId(op.rowId)}"]`);
                                if (newCard) {
                                    newCard.classList.add('mad-dg-card-highlight-anim');
                                    if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                                    if (window.Alpine) Alpine.initTree(newCard);
                                    setTimeout(() => newCard.classList.remove('mad-dg-card-highlight-anim'), 2500);
                                    _madRevealRow(newCard);
                                }
                            }
                        }
                    }
                    if (countOff) _madApplyRowCount({ rowId: op.rowId, count: null });
                    // A linha mudou de valor (ou entrou): o total do rodapé
                    // acompanha, a menos que a resposta já o traga. A op que a
                    // grade guardou e devolveu já passou por aqui.
                    if (!op._released) {
                        const changed = document.querySelector(`tr[data-row-id="${_madCssId(op.rowId)}"]`);
                        _madGridTotalsStale(changed ? changed.closest('.mad-dg-wrap') : null, ops);
                        // Entrou (ou mudou) na tela aberta numa linha expansível.
                        _madRowCountStale(changed);
                    }
                    break;
                }

                // ── Kanban ops ──────────────────────────────
                case 'manage_card': {
                    const existingCard = document.querySelector('[data-card-id="' + _madCssId(op.cardId) + '"]');
                    if (existingCard) {
                        existingCard.outerHTML = op.html;
                        const updatedCard = document.querySelector('[data-card-id="' + _madCssId(op.cardId) + '"]');
                        if (updatedCard) {
                            updatedCard.classList.add('mad-kanban-card--highlight');
                            if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                            if (window.Alpine) Alpine.initTree(updatedCard);
                            setTimeout(() => updatedCard.classList.remove('mad-kanban-card--highlight'), 2500);
                        }
                    } else {
                        // Insert at top of matching stage
                        const tmp = document.createElement('div');
                        tmp.innerHTML = op.html;
                        const newCard = tmp.firstElementChild;
                        if (newCard) {
                            const stageId = newCard.dataset.stageId;
                            const container = document.querySelector('.mad-kanban-cards[data-stage-id="' + _madCssId(stageId) + '"]');
                            if (container) {
                                container.prepend(newCard);
                                newCard.classList.add('mad-kanban-card--highlight');
                                if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                                if (window.Alpine) Alpine.initTree(newCard);
                                setTimeout(() => newCard.classList.remove('mad-kanban-card--highlight'), 2500);
                            }
                        }
                    }
                    break;
                }

                case 'remove_card': {
                    const cardToRemove = document.querySelector('[data-card-id="' + _madCssId(op.cardId) + '"]');
                    if (cardToRemove) cardToRemove.remove();
                    break;
                }

                case 'grid_window': {
                    const wrap = op.gridKey
                        ? document.querySelector('.mad-dg-wrap[data-grid-key="' + _madCssId(op.gridKey) + '"]')
                        : null;
                    const res = _madGridWindowApply(wrap, op);
                    if (!res) break;
                    if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                    if (window.Alpine) res.alpine.forEach(function (tr) { Alpine.initTree(tr); });
                    wrap.dispatchEvent(new CustomEvent('mad-dg-window-loaded', { detail: res }));
                    break;
                }

                case 'append_cards': {
                    const cardsContainer = document.querySelector('.mad-kanban-cards[data-stage-id="' + _madCssId(op.stageId) + '"]');
                    let appended = 0;
                    if (cardsContainer && op.html) {
                        // Alpine.initTree SÓ nos cards realmente novos (slice a
                        // partir do count anterior) — o filtro antigo
                        // :not([x-data-initialized]) checava um atributo que
                        // nunca era setado e re-inicializava TODOS os cards a
                        // cada load-more (menus duplo-bindados).
                        const before = cardsContainer.querySelectorAll('.mad-kanban-card').length;
                        cardsContainer.insertAdjacentHTML('beforeend', op.html);
                        if (window.lucide) lucide.createIcons({ attrs: { class: ['lucide'] }, nameAttr: 'data-lucide' });
                        const all = Array.from(cardsContainer.querySelectorAll('.mad-kanban-card'));
                        all.slice(before).forEach(el => {
                            // dedupe: card pode já estar no board (movido por
                            // drag entre páginas do offset) — descarta a cópia
                            const dup = document.querySelectorAll('[data-card-id="' + _madCssId(el.dataset.cardId) + '"]');
                            if (dup.length > 1) { el.remove(); return; }
                            if (window.Alpine) Alpine.initTree(el);
                            appended++;
                        });
                    }
                    // Sinaliza o board Alpine: reseta loading, avança offset e
                    // marca exhausted quando o servidor manda hasMore=false.
                    // Borbulha do container → listener fica escopado por board.
                    const kbDetail = {
                        stageId:  op.stageId,
                        appended: appended,
                        hasMore:  op.hasMore !== undefined ? !!op.hasMore : !!(op.html),
                    };
                    if (cardsContainer) {
                        cardsContainer.dispatchEvent(new CustomEvent('mad-kanban-loaded', { bubbles: true, detail: kbDetail }));
                    } else {
                        window.dispatchEvent(new CustomEvent('mad-kanban-loaded', { detail: kbDetail }));
                    }
                    break;
                }

                case 'kanban_move_failed': {
                    // Servidor recusou o onCardMove — avisa o board (bubbles a
                    // partir do card) p/ desfazer o move otimista do drag.
                    const failedCard = document.querySelector('[data-card-id="' + _madCssId(op.cardId) + '"]');
                    if (failedCard) {
                        failedCard.dispatchEvent(new CustomEvent('mad-kanban-move-failed', {
                            bubbles: true,
                            detail: { cardId: String(op.cardId) },
                        }));
                    }
                    break;
                }

                case 'close_overlay':
                    this._closeOverlayOp(op, scope);
                    break;

                case 'refresh_screen':
                    this._refreshScreens(op, scope);
                    break;

                // ── Tree View ops ──────────────────────────────
                case 'tree_add': {
                    const treeEl = document.querySelector('[data-mad-tree="' + op.tree + '"]');
                    if (treeEl && window.Alpine) {
                        const treeData = Alpine.$data(treeEl);
                        if (treeData && treeData.addNode) treeData.addNode(op.node);
                    }
                    break;
                }

                case 'tree_remove': {
                    const treeRm = document.querySelector('[data-mad-tree="' + op.tree + '"]');
                    if (treeRm && window.Alpine) {
                        const treeRmData = Alpine.$data(treeRm);
                        if (treeRmData && treeRmData.removeNode) treeRmData.removeNode(op.id);
                    }
                    break;
                }

                case 'tree_update': {
                    const treeUp = document.querySelector('[data-mad-tree="' + op.tree + '"]');
                    if (treeUp && window.Alpine) {
                        const treeUpData = Alpine.$data(treeUp);
                        if (treeUpData && treeUpData.updateNode) treeUpData.updateNode(op.id, op.data);
                    }
                    break;
                }

                case 'tree_active': {
                    const treeAct = document.querySelector('[data-mad-tree="' + op.tree + '"]');
                    if (treeAct && window.Alpine) {
                        const treeActData = Alpine.$data(treeAct);
                        if (treeActData && treeActData.setActive) treeActData.setActive(op.id);
                    }
                    break;
                }
            }
        }
        // O erro do servidor só pintava o campo: num formulário comprido (cortina) ele ficava fora da
        // vista e o usuário via só o aviso. Agora a tela rola até o 1º campo com erro e ele pisca.
        // Enfeite: falhar aqui nunca pode impedir a resposta de ser aplicada.
        if (marked && !(opts && opts.reveal === false)) { try { this._madRevealFirstError(scope); } catch (e) { console.warn('[MadWire] reveal error', e); } }
    },

    /** Texto do aviso padrão de validação (MadValidationException::DEFAULT_TOAST). */
    VALIDATION_TOAST: madT('fix_errors', 'Corrija os erros antes de continuar.'),

    /**
     * "Luciano, corrija os campos…" — a mesma regra do MadResponse::withUserName
     * (fórum #235): 1ª letra em minúscula, a não ser em sigla ("CPF inválido").
     */
    _madToastWho(who, text) {
        const t = String(text || '').trim();
        if (!who || !t || t.toLowerCase().startsWith(String(who).toLowerCase())) return text;
        return madT('toast_user', ':name, :message', { name: who, message: this._madLcFirst(t) });
    },

    /**
     * 1ª letra em minúscula para a frase continuar outra ("Nome: selecione…"), a não ser em sigla ("CPF
     * inválido": a 2ª letra também maiúscula). "O campo…" não é sigla: o espaço não é letra (fórum #399).
     */
    _madLcFirst(text) {
        const t = String(text || '');
        const first = t.charAt(0);
        const second = t.charAt(1);
        const acronym = second !== '' && second.toLowerCase() !== second.toUpperCase() && second === second.toUpperCase();
        return (first !== first.toLowerCase() && !acronym) ? first.toLowerCase() + t.slice(1) : t;
    },

    /** Campos com erro marcado agora (slot `[data-field-error]` com `.mad-error` e texto), na ordem da tela. */
    _madErrorFields(scope = null) {
        const root = (scope && scope.querySelectorAll) ? (scope.closest('[data-mad-overlay]') || scope) : document;
        return [...root.querySelectorAll('[data-field-error]')]
            .filter((n) => n.classList && n.classList.contains('mad-error') && (n.textContent || '').trim() !== '')
            .map((n) => ({ slot: n, name: n.getAttribute('data-field-error'), box: n.closest('.mad-field') || n.parentElement }));
    },

    /** Rótulo legível do campo (sem o asterisco de obrigatório). */
    _madFieldLabel(box) {
        const lab = box && box.querySelector('.mad-label');
        if (!lab) return '';
        const clone = lab.cloneNode(true);
        clone.querySelectorAll('.mad-required, .mad-label-required, [aria-hidden="true"]').forEach((x) => x.remove());
        return (clone.textContent || '').replace(/\s*\*\s*$/, '').replace(/\s+/g, ' ').trim();
    },

    /**
     * Aviso que diz o que corrigir: um campo → a própria mensagem dele; até três → "Corrija A, B e C.";
     * mais → "Corrija os N campos marcados em vermelho, a começar por A." Sem rótulo, null (fica o padrão).
     */
    _madErrorSummary(scope = null, list = null) {
        const items = list || this._madErrorFields(scope);
        if (!items.length) return null;
        if (items.length === 1) {
            const t = (items[0].slot && items[0].slot.textContent || '').trim();
            return t || null;
        }
        const labels = items.map((i) => i.label || this._madFieldLabel(i.box)).filter(Boolean);
        if (!labels.length) return null;
        if (items.length <= 3 && labels.length === items.length) {
            var and = madT('and', ' e ');
            return madT('fix_fields', 'Corrija :fields.', { fields: labels.length === 2 ? labels.join(and) : labels.slice(0, -1).join(', ') + and + labels[labels.length - 1] });
        }
        return madT('fix_n_fields', 'Corrija os :n campos marcados em vermelho, a começar por :first.', { n: items.length, first: labels[0] });
    },

    /** Itens que o aviso com lista mostra (fórum #399); o resto vira "e mais N". */
    TOAST_ITEMS_MAX: 5,

    /** Quanto o aviso com lista fica na tela (ms): dá tempo de ler e clicar; com o ponteiro ou o foco nele, espera. */
    TOAST_ITEMS_DURATION: 12000,

    /**
     * Campos com erro para o aviso (fórum #399): rótulo, mensagem e se o campo some da tela por condição
     * (`visible-when` dele, da seção ou da aba; `.mad-hidden`). Esse continua no aviso, pelo nome — o
     * usuário precisa saber que ele existe —, mas sem levar até ele. Aba fechada não conta: o Salvar a abre.
     */
    _madErrorItems(scope = null, list = null) {
        const W = (typeof window !== 'undefined' && window._madWhen) || null;
        return (list || this._madErrorFields(scope)).map((i) => {
            let hidden = false;
            try { hidden = !!(W && typeof W.hiddenByCondition === 'function' && i.box && W.hiddenByCondition(i.box, null)); } catch (e) { hidden = false; }
            return Object.assign({}, i, {
                label: i.label || this._madFieldLabel(i.box),
                message: i.message || String((i.slot && i.slot.textContent) || '').replace(/\s+/g, ' ').trim(),
                hidden,
            });
        });
    },

    /**
     * Aviso do Salvar recusado que diz o que corrigir (fórum #399), como `madToast(detail)`:
     *   • um campo  → a mensagem dele; quando ela não cita o campo, o rótulo na frente
     *                 ("Este cadastro é de um convênio: selecione uma opção válida.");
     *   • dois ou + → "Corrija os N campos:" e a lista "Rótulo — mensagem", cada item um botão que abre a aba,
     *                 rola e põe o cursor no campo (`go(item)`); campo escondido por condição fica na lista
     *                 sem botão; passou de TOAST_ITEMS_MAX, "e mais N".
     * Sem item com texto, null: fica o aviso que veio.
     */
    _madErrorToast(items, who = '', go = null) {
        const list = (items || []).filter((it) => it && (it.label || it.message));
        if (!list.length) return null;
        const withWho = (t) => (who ? this._madToastWho(who, t) : t);
        if (list.length === 1) {
            const it = list[0];
            const cites = it.label && it.message && it.message.toLowerCase().indexOf(it.label.toLowerCase()) !== -1;
            const text = (!it.label || cites) ? it.message : (it.message ? it.label + ': ' + this._madLcFirst(it.message) : it.label);
            return { message: withWho(text) };
        }
        const shown = list.slice(0, this.TOAST_ITEMS_MAX).map((it) => ({
            label: it.label || '',
            message: it.message || '',
            go: (!it.hidden && typeof go === 'function') ? () => go(it) : null,
        }));
        const rest = list.length - shown.length;
        return {
            message: withWho(madT('fix_n_fields_list', 'Corrija os :n campos:', { n: list.length })),
            items: shown,
            more: rest > 0 ? madT('and_n_more', 'e mais :n', { n: rest }) : '',
            duration: this.TOAST_ITEMS_DURATION,
        };
    },

    /**
     * Faixa fixa com o resumo do erro no topo do formulário (fw#645). O aviso em toast sumia sozinho e
     * ficavam só os campos marcados. A faixa entra no `host` — o <form>, ou o editor do Detail Form — com
     * o mesmo texto do aviso (_madErrorToast) e um link para cada campo; acompanha as marcas sozinha (erro
     * que entra, muda ou sai — do servidor, do Salvar ou de quem limpa à mão) e some com a última.
     *   opts.who       nome do usuário na frente (fórum #235);
     *   opts.go(item)  o que o link faz (padrão: leva ao campo, _madRevealFirstError).
     * true = a faixa está na tela (quem chama não abre o toast); false = nada marcado no host.
     */
    _madErrorBanner(host, opts = {}) {
        if (!host || !host.querySelectorAll || typeof document === 'undefined') return false;
        const st = host._madErrBanner || (host._madErrBanner = { who: '', go: null, sig: '', el: null, obs: null });
        if (typeof opts.who === 'string') st.who = opts.who;
        if (typeof opts.go === 'function') st.go = opts.go;
        return this._madErrorBannerSync(host);
    },

    /** Onde entra a faixa de uma resposta de validação: o <form> do 1º campo marcado no escopo. */
    _madErrorBannerHost(scope = null) {
        const first = this._madErrorFields(scope)[0];
        return (first && first.slot.closest && first.slot.closest('form')) || null;
    },

    /** Campos com erro marcado no host, na ordem da tela. O editor do Detail Form tem a faixa dele. */
    _madErrorBannerFields(host) {
        const ED = '[data-df-fields]';
        const own = host.matches && host.matches(ED) ? host : null;
        const comp = host.closest ? host.closest('[mad-component]') : null;
        return [...host.querySelectorAll('[data-field-error]')]
            .filter((n) => n.classList && n.classList.contains('mad-error') && (n.textContent || '').trim() !== '')
            .filter((n) => (n.closest(ED) || null) === own && (!comp || n.closest('[mad-component]') === comp))
            .map((n) => ({ slot: n, name: n.getAttribute('data-field-error'), box: n.closest('.mad-field') || n.parentElement }));
    },

    /** Redesenha a faixa do host pelas marcas de agora; sem marca, tira a faixa. */
    _madErrorBannerSync(host) {
        const st = host && host._madErrBanner;
        if (!st) return false;
        const read = () => this._madErrorItems(null, this._madErrorBannerFields(host));
        const items = read();
        // O link procura o campo na hora: a faixa só redesenha quando o texto muda.
        const go = (it) => {
            const cur = read().find((x) => x.name === it.name) || it;
            return st.go ? st.go(cur) : this._madRevealFirstError(host, cur);
        };
        const detail = this._madErrorToast(items, st.who, go);
        if (!detail) { this._madErrorBannerDrop(host); return false; }
        // Um campo: a própria mensagem é o link (o aviso de um campo não tem lista).
        const one = detail.items ? null : items.find((it) => it && (it.label || it.message));
        const single = one && !one.hidden ? () => go(one) : null;
        let message = detail.message;
        if (!st.who && typeof window !== 'undefined' && typeof window.madUserText === 'function') message = window.madUserText(message);
        const sig = JSON.stringify([message, !!single, (detail.items || []).map((i) => [i.label, i.message, !!i.go]), detail.more || '']);
        let el = st.el;
        if (!el || el.parentNode !== host) {
            el = st.el = document.createElement('div');
            el.className = 'mad-alert mad-alert-warning mad-form-errors';
            el.setAttribute('role', 'alert');
            el.setAttribute('data-mad-form-errors', '');
            host.insertBefore(el, host.firstChild);
            st.sig = '';
        }
        if (st.sig !== sig) { this._madErrorBannerPaint(el, message, single, detail); st.sig = sig; }
        this._madErrorBannerWatch(host);
        return true;
    },

    /** Conteúdo da faixa: o resumo e, com dois ou mais campos, a lista "Rótulo — mensagem" (cada item um link). */
    _madErrorBannerPaint(el, message, single, detail) {
        const mk = (tag, cls, text) => {
            const n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text != null) n.textContent = text;
            return n;
        };
        const link = (go) => {
            const b = mk(go ? 'button' : 'span', go ? 'mad-form-errors-link' : 'mad-form-errors-link mad-form-errors-link-off');
            if (go) {
                b.type = 'button';
                b.addEventListener('click', (e) => { e.preventDefault(); go(); });
            }
            return b;
        };
        el.textContent = '';
        const icon = mk('i', 'mad-form-errors-icon');
        icon.setAttribute('data-lucide', 'alert-triangle');
        icon.setAttribute('aria-hidden', 'true');
        const body = mk('div', 'mad-form-errors-body');
        if (detail.items) {
            body.appendChild(mk('p', 'mad-form-errors-title', message));
            const ul = mk('ul', 'mad-form-errors-list');
            detail.items.forEach((it) => {
                const li = mk('li');
                const b = link(it.go);
                if (it.label) b.appendChild(mk('strong', '', it.label));
                if (it.label && it.message) b.appendChild(document.createTextNode(' — '));
                if (it.message) b.appendChild(mk('span', '', it.message));
                li.appendChild(b);
                ul.appendChild(li);
            });
            if (detail.more) ul.appendChild(mk('li', 'mad-form-errors-more', detail.more));
            body.appendChild(ul);
        } else {
            const b = link(single);
            b.textContent = message;
            body.appendChild(b);
        }
        el.appendChild(icon);
        el.appendChild(body);
        if (typeof _madLucide === 'function') { try { _madLucide([icon]); } catch (e) { /* sem ícone: o texto basta */ } }
    },

    /**
     * Marcas que mudam no host refazem a faixa. As de uma resposta chegam op a op: um tique junta todas
     * numa leitura só. A própria faixa redesenhando não conta.
     */
    _madErrorBannerWatch(host) {
        const st = host._madErrBanner;
        if (!st || st.obs || typeof MutationObserver === 'undefined') return;
        let queued = false;
        st.obs = new MutationObserver((records) => {
            if (queued || !records.some((r) => !(st.el && st.el.contains(r.target)))) return;
            queued = true;
            setTimeout(() => { queued = false; if (host._madErrBanner === st) this._madErrorBannerSync(host); }, 0);
        });
        st.obs.observe(host, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class'] });
    },

    /** Tira a faixa do host (último erro corrigido). */
    _madErrorBannerDrop(host) {
        const st = host && host._madErrBanner;
        if (!st) return;
        if (st.obs) { try { st.obs.disconnect(); } catch (e) { /* já solto */ } }
        if (st.el && st.el.parentNode) st.el.parentNode.removeChild(st.el);
        delete host._madErrBanner;
    },

    /**
     * Leva o usuário ao 1º campo com erro: abre a aba dele, rola até o meio da tela (a cortina rola
     * junto), põe o cursor SEM abrir a lista do combo (a lista cobria a mensagem) e o campo pisca.
     */
    _madRevealFirstError(scope = null, first = null) {
        // O 1º campo que dá para mostrar: um escondido por condição antes dele não segura o resto (fórum #399).
        const item = first || this._madErrorItems(scope).find((i) => !i.hidden);
        if (!item || !item.box) return;
        this._revealFieldError(item.slot || item.box);
        // Aba dentro de aba abre num tique do Alpine cada: espera a caixa do campo aparecer.
        let tries = 0;
        const go = () => {
            const box = item.box;
            if (!box.isConnected) return;
            if (!box.getClientRects().length) { if (tries++ < 10) setTimeout(go, 50); return; }
            try { box.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) { box.scrollIntoView(); }
            if (item.name) this._madFocusField(item.name, scope, { open: false });
            box.classList.remove('mad-error-flash');
            void box.offsetWidth;
            box.classList.add('mad-error-flash');
            setTimeout(() => box.classList.remove('mad-error-flash'), 1200);
        };
        setTimeout(go, 60);
    },

    // ── Field binding (data-mad-action) ──────────────────────────────────────

    /**
     * Manipulador interno chamado quando um campo com data-mad-action muda.
     */
    async _handleFieldAction(e) {
        const el = e.target;
        if (!el.dataset || !el.dataset.madAction) return;

        // Verifica se o trigger bate com o evento
        const trigger = el.dataset.madTrigger || 'change';
        if (e.type !== trigger) return;

        const action = el.dataset.madAction;   // ex: 'ClienteForm@onExitCep'
        const target = el.dataset.madTarget || null;
        // URL amigável assada pelo <mad-input-field> quando a classe resolve.
        const url    = el.dataset.madActionUrl || null;

        // Coleta dados do formulário pai + campo atual
        const data = {};
        const form = el.closest('form');
        if (form) {
            new FormData(form).forEach((v, k) => { data[k] = v; });
        }
        data[el.name] = el.value;

        await Mad.exec(action, data, target, url);
    },

    // ── Injeção de HTML ───────────────────────────────────────────────────────

    _injectFull(html, url, opts) {
        // Abas ligadas: o "conteudo principal" e a aba ativa — qualquer caminho
        // que chegue aqui (redirect de MadResponse, callbacks legados) troca o
        // conteudo dela e mantem URL/rotulo em dia. Overlays nunca passam aqui.
        if (this._tabsOn() && !this._isOverlayHtml(html)) {
            window.MadTabs.navigate({ url: url || null, html });
            return;
        }
        const el = document.querySelector(this.contentTarget);
        if (el) this._injectInto(el, html, url, opts);

        // Atualiza a URL do browser — menos no voltar/avançar do navegador
        // (opts.history): ele já está na entrada. Empilhar de novo apagava o
        // "avançar" e prendia o "voltar" na mesma tela.
        if (url && !(opts && opts.history) && !url.includes('register_state=false') && history.pushState) {
            // Roteia URL em formato de query (?class=...) pra rota amigavel
            // (/app/slug) ANTES do pushState — senao a barra mostra a query
            // crua mesmo com a rota declarada.
            const webRoute = (typeof window.MadWebRoute === 'function') ? window.MadWebRoute : null;
            const browserUrl = webRoute ? webRoute(url) : url;
            // madDepth: profundidade no app, lida pelo Fechar (_canGoBack, fórum #317).
            const madDepth = ((history.state && history.state.madDepth) || 0) + 1;
            history.pushState({ url, madDepth }, '', browserUrl);
        }
    },

    /** Com as abas ligadas, já há aba aberta (painel) no conteúdo principal? */
    _tabPanesOpen() {
        const el = document.querySelector(this.contentTarget);
        return !!(el && el.querySelector('.mad-tab-pane'));
    },

    /**
     * Gaveta/modal por cima da tela atual: num container próprio no <body>,
     * com scripts, Alpine, ícones, campos e o JS da tela — o mesmo caminho
     * do botão que abre o formulário da lista (Mad.go). A tela de baixo fica.
     */
    _openOverlay(html) {
        const container = document.createElement('div');
        container.innerHTML = html;
        document.body.appendChild(container);
        this._rerunScripts(container);
        if (window.Alpine) try { Alpine.initTree(container); } catch {}
        if (typeof _madLucide === 'function') _madLucide();
        if (typeof _madEnergizeFields === 'function') _madEnergizeFields(container);
        this.initScreenJs(document);
        return container;
    },

    /**
     * Erro de TELA que o servidor renderizou com status 200 (MadComponent::
     * _renderError → MadErrorRenderer com debug, MadErrorPage::internal sem
     * debug — os dois marcados com `data-mad-error-page`). Quem abre gaveta/
     * modal (Mad.get, Mad.overlay) jogava esse HTML no #mad_partial, no fim da
     * página — fora da vista, ou embaixo de uma listagem comprida: a tela não
     * abria e nada dizia por quê.
     *
     * Mostra o erro num diálogo e devolve true (o chamador aborta a injeção).
     * O conteúdo é o que o servidor mandou: sem debug ele não tem código fonte.
     */
    _errorFragment(html, res = null, ctx = null) {
        const kind = (window.MadErrorModal && typeof window.MadErrorModal.errorFragmentKind === 'function')
            ? window.MadErrorModal.errorFragmentKind(html)
            : ((/\bdata-mad-error-page="(overlay|debug|internal)"/.exec(String(html || '')) || [])[1] || '');
        if (!kind) return false;

        // Camada pronta (debug com Ignition): já é um overlay fixo — basta pôr no body.
        if (kind === 'overlay') {
            const box = document.createElement('div');
            box.innerHTML = html;
            document.body.appendChild(box);
            return true;
        }
        if (window.MadErrorModal) {
            window.MadErrorModal.showResponse(
                { status: 500, statusText: madT('screen_open_error', 'Erro ao abrir a tela'), url: (res && res.url) || (ctx && ctx.url) || '' },
                html,
                Object.assign({ source: 'Mad' }, ctx || {}));
            return true;
        }
        MadDialog.show({ type: 'error', title: madT('error', 'Erro'), message: madT('screen_open_failed', 'A tela não pôde ser aberta. A falha foi registrada.') });
        return true;
    },

    /**
     * Recusa (4xx) de uma tela pedida para abrir em camada — cortina, janela,
     * linha anexada (fw#308). O servidor manda a página "Você não tem acesso a
     * esta tela"; quem abre camada a anexava fora da vista e o clique parecia
     * morto. Mostra o título e o texto dela num diálogo e devolve true (o
     * chamador aborta a injeção).
     */
    _deniedFragment(html, res) {
        const m = _madDeniedMessage(res ? res.status : 0, html);
        if (!m) return false;
        // Recusa com motivo (licença vencida, fw#321): os botões do próximo
        // passo que a página traz também vão no diálogo.
        const buttons = _madDeniedButtons(m.actions);
        MadDialog.show({ type: 'warning', title: m.title, message: _madDeniedEscape(m.message), buttons: buttons });
        return true;
    },

    _parsePartial(html, res = null, ctx = null) {
        if (this._errorFragment(html, res, ctx)) return;
        html = html.trim()
            .replace(/window\.opener\./g, '')
            .replace(/window\.close\(\);/g, '');

        const target = document.querySelector(this.onlineTarget);

        if (target) {
            // O _reinit abaixo reexecuta todo <script> do #mad_partial, e os das
            // respostas anteriores já rodaram. O do wrapper de uma cortina que
            // ainda estava no DOM a reabria por cima da tela nova: o "Novo" de
            // Estados abria o cadastro de Cidades (fórum #153).
            target.querySelectorAll('script').forEach(s => { if (s._madRerun) s.remove(); });
            target.insertAdjacentHTML('beforeend', html);
            this._reinit(target);
        }
    },

    // ── UI ops (hide/show/readonly) ──────────────────────────────────────────

    /**
     * Resolve o seletor CSS para um scope+nome do MadForm.
     * scope ∈ 'field' | 'tab' | 'row'.
     */
    /**
     * Elemento-alvo de um op (`html`/`val`/`addClass`…).
     *
     * `fieldError()` mira `[data-field-error="campo"]` e `form->set()` mira
     * `[name="campo"]`. Com `document.querySelector` o PRIMEIRO da página
     * vencia: numa listagem com filtro `cliente_id` e o formulário "Novo" em
     * drawer/modal com o mesmo campo, o erro de validação ia parar no filtro
     * da listagem e o campo do formulário ficava limpo.
     *
     * Com `scope`, procura primeiro no componente que fez a requisição —
     * wrapper + painéis que ele teleportou pro <body> — e só então na página
     * (alvo de fora do componente, ex. um contador no cabeçalho, continua
     * funcionando). Sem `scope`, é o comportamento de sempre.
     */
    _opTarget(sel, scope = null) {
        // Wrapper já trocado pelo morph (desconectado) não serve de escopo.
        if (scope && scope.querySelector && scope.isConnected !== false) {
            const roots = (typeof MadWire !== 'undefined' && MadWire && typeof MadWire.componentRoots === 'function')
                ? MadWire.componentRoots(scope)
                : [scope];
            for (const root of roots) {
                if (root.matches && root.matches(sel)) return root;
                const hit = root.querySelector(sel);
                if (hit) return hit;
            }
        }
        return document.querySelector(sel);
    },

    /**
     * Todos os alvos de um op de lista (`mad_hide`/`mad_show`): os do
     * componente quando há `scope` e ele tem algum; senão os da página.
     * Sem isso `form->hide('btnSalvar', 'btn')` numa gaveta escondia TAMBÉM o
     * botão homônimo da listagem por trás.
     */
    _opTargets(sel, scope = null) {
        const nodes = this._scopeNodes(sel, scope);
        return nodes.length ? nodes : [...document.querySelectorAll(sel)];
    },

    /** Só os alvos de DENTRO do componente (o próprio incluído); sem escopo vivo, nenhum. */
    _scopeNodes(sel, scope = null) {
        if (!scope || !scope.querySelector || scope.isConnected === false) return [];
        const nodes = (typeof MadWire !== 'undefined' && MadWire && typeof MadWire.componentNodes === 'function')
            ? MadWire.componentNodes(scope, sel)
            : [...scope.querySelectorAll(sel)];
        if (scope.matches && scope.matches(sel) && !nodes.includes(scope)) nodes.unshift(scope);
        return nodes;
    },

    /**
     * Ops de um `MadResponse::emit()` (o `<script>` que ele ecoa).
     *
     * Na ABERTURA de uma tela o emit sai do mount(), ANTES do HTML do
     * componente, e o script rodava na hora em que o fragmento era injetado:
     * numa gaveta/modal o conteúdo ainda estava dentro do `<template
     * x-teleport>` (inerte, invisível ao querySelector), então `hide('#btn')`,
     * `html()`, `attr()`… acertavam a página de FUNDO — ou nada.
     *
     * Aqui o script se localiza (document.currentScript), acha o componente que
     * vem logo depois dele no fragmento e espera o resto do fragmento rodar (o
     * script do wrapper põe a gaveta no body e o Alpine clona o teleport) para
     * aplicar os ops com escopo NESSE componente. Dentro de uma ação (op
     * 'script' do MadWire) não há currentScript: vale o escopo da requisição.
     */
    emitOps(ops, script = null) {
        const anchor = this._emitAnchor(script);
        if (!anchor) return this.applyOps(ops, this._opScope || null);
        return new Promise((resolve) => {
            let tries = 0;
            const run = () => {
                const live = this._liveComponent(anchor);
                // Teleport ainda não processado: tenta de novo (até ~300ms).
                if (!live && tries++ < 10) { setTimeout(run, 30); return; }
                resolve(this.applyOps(ops, live || (anchor.isConnected ? anchor : null)));
            };
            setTimeout(run, 0);
        });
    },

    /** Componente a que o `<script>` do emit pertence: o que o contém ou o que vem depois dele. */
    _emitAnchor(script) {
        if (!script || !script.isConnected) return null;
        const own = script.parentElement && script.parentElement.closest
            ? script.parentElement.closest('[mad-component]') : null;
        if (own) return own;
        for (let n = script.nextElementSibling; n; n = n.nextElementSibling) {
            if (n.matches && n.matches('[data-mad-wrapper], [mad-component]')) return n;
            const inner = n.querySelector ? n.querySelector('[data-mad-wrapper], [mad-component]') : null;
            if (inner) return inner;
        }
        return null;
    },

    /**
     * `[mad-component]` VIVO do âncora: ele mesmo, um descendente, ou o que a
     * gaveta/modal teleportou para o body (`template._x_teleport`, o clone que
     * o Alpine guarda no <template> de origem). null = teleport ainda pendente.
     */
    _liveComponent(anchor) {
        if (!anchor || !anchor.isConnected) return null;
        if (anchor.matches && anchor.matches('[mad-component]')) return anchor;
        const direct = anchor.querySelector('[mad-component]');
        if (direct) return direct;
        for (const tpl of anchor.querySelectorAll('template')) {
            const clone = tpl._x_teleport;
            if (!clone || !clone.isConnected) continue;
            if (clone.matches && clone.matches('[mad-component]')) return clone;
            const hit = clone.querySelector ? clone.querySelector('[mad-component]') : null;
            if (hit) return hit;
        }
        return null;
    },

    /**
     * Op `close_overlay` — `MadResponse::closeDrawer()` / `closeModal()`.
     *
     * Sem `name` ele quer dizer "a gaveta/modal DESTE componente". Quando a
     * ação DEVOLVE a resposta, o MadWire resolve isso sozinho (mad-livewire.js
     * usa o id do componente). Pelo `emit()` — ação que não devolve a resposta,
     * ou o mount() — o op chega aqui só com o escopo e o evento saía com nome
     * vazio: nenhuma gaveta casava e a tela ficava aberta.
     *
     * Com escopo: componente anexado à linha da grid → remove a <tr> (igual ao
     * MadWire); senão fecha a camada do tipo pedido que CONTÉM o componente
     * (`data-mad-overlay*`, as mesmas marcas que o Esc usa). Com `name`, sem
     * escopo, ou com escopo fora de qualquer camada: como antes.
     */
    _closeOverlayOp(op, scope = null) {
        const kind = op.type === 'modal' ? 'modal' : 'drawer';
        let name = op.name || '';
        if (!name && scope && scope.closest && scope.isConnected !== false) {
            const attachTr = scope.closest('tr.mad-dg-attach-row');
            if (attachTr) { this.rowDetach(attachTr); return; }
            const layer = scope.closest('[data-mad-overlay="' + kind + '"]');
            if (layer) name = layer.getAttribute('data-mad-overlay-name') || '';
        }
        window.dispatchEvent(new CustomEvent(kind === 'modal' ? 'madmodal' : 'maddrawer', {
            detail: { name: name, action: 'close' }
        }));
    },

    /**
     * Op `refresh_screen` — `MadResponse::refreshScreen(...$telas)`.
     *
     * A gaveta/modal que gravou algo pede que a tela-mãe mostre o valor novo
     * (o total do pedido, a linha do tempo embutida). Cada `[mad-component]`
     * pedido que está na página é redesenhado pelo servidor com o estado que
     * tem (`MadWire.refresh`, o mesmo do `$refresh`): relê o banco.
     *
     * Com nomes: as telas dessas classes (nome curto ou completo), onde
     * estiverem — principal, embutida num <mad-transporter>, outra camada.
     * Sem nomes: as telas POR TRÁS da camada (gaveta/modal) do componente que
     * respondeu; fora de camada não há tela de trás e nada acontece.
     * Nunca o próprio componente; de uma tela embutida dentro de outra que
     * também será redesenhada, só a de fora (redesenhar a de fora recarrega o
     * <mad-transporter> junto). Devolve os componentes recarregados.
     */
    _refreshScreens(op, scope = null) {
        if (typeof MadWire === 'undefined' || !MadWire || typeof MadWire.refresh !== 'function') return [];
        const live = scope && scope.isConnected !== false && scope.closest ? scope : null;
        const own = live ? (live.matches && live.matches('[mad-component]') ? live : live.closest('[mad-component]')) : null;
        const shortName = (cls) => String(cls || '').split('\\').pop();
        const wanted = (Array.isArray(op.screens) ? op.screens : [])
            .map((s) => String(s || '').replace(/^\\+/, '').trim()).filter(Boolean);
        const layer = own ? own.closest('[data-mad-overlay]') : null;
        if (!wanted.length && !layer) return [];

        let found = [...document.querySelectorAll('[mad-component]')].filter((el) => {
            if (el === own || el.isConnected === false) return false;
            if (!wanted.length) {
                return !layer.contains(el);
            }
            const cls = el.getAttribute('mad-component') || '';
            return wanted.some((w) => w === cls || shortName(w) === shortName(cls));
        });
        found = found.filter((el) => !found.some((other) => other !== el && other.contains(el)));
        found.forEach((el) => {
            try { MadWire.refresh(el); } catch (e) { console.error('[Mad] refresh_screen:', e); }
        });
        return found;
    },

    _madScopeSelector(scope, name) {
        const safe = CSS.escape ? CSS.escape(name) : String(name).replace(/"/g, '\\"');
        if (scope === 'tab') return `[data-mad-tab="${safe}"]`;
        if (scope === 'row') return `[data-row-id="${safe}"]`;
        if (scope === 'btn') return `[data-mad-btn="${safe}"]`;
        // Sem escopo (`form->hide('btn_aprovar')`, como o doc do <mad-btn>
        // ensina) também acerta o botão: antes só `hide(x, 'btn')` escondia.
        return `[data-mad-field="${safe}"], [data-mad-btn="${safe}"]`;
    },

    /**
     * Aplica/remove modo read-only num campo. Lida com input/textarea, select
     * (com ou sem MAD Select) e wrappers de checkbox/radio/switch.
     */
    _madApplyReadonly(name, on) {
        const safe = CSS.escape ? CSS.escape(name) : String(name).replace(/"/g, '\\"');
        const wrap = document.querySelector(`[data-mad-field="${safe}"]`);
        document.querySelectorAll(`[name="${safe}"]`).forEach(el => {
            const tag = el.tagName.toLowerCase();
            if (tag === 'input' || tag === 'textarea') {
                el.readOnly = on;
            } else if (tag === 'select') {
                if (on) el.classList.add('mad-readonly-select');
                else    el.classList.remove('mad-readonly-select');
                if (el._madSelect) {
                    if (on) el._madSelect.lock();
                    else    el._madSelect.unlock();
                }
            }
        });
        if (wrap) {
            if (on) wrap.classList.add('mad-readonly');
            else    wrap.classList.remove('mad-readonly');
        }
    },

    /**
     * Op `focus` — `MadResponse::focus()` / `$this->form->focus()`.
     *
     * Na abertura da tela o op chega antes de o campo poder receber o cursor:
     * a cortina ainda está aparecendo, o select ainda não virou MAD Select.
     * Tenta de novo por ~2s; campo que não aparece (aba fechada, escondido)
     * fica sem foco, sem erro.
     *
     * No MAD Select o `<select>` nativo é invisível — foco nele não aparece
     * para ninguém. O combo abre e o cursor vai para a busca dele, como num
     * clique. Não pelo `onControlClick()`: o foco dele sai num `$nextTick`, e
     * com a tela abrindo outro componente libera a fila do Alpine antes de a
     * busca ficar visível (o foco se perdia). Aqui a busca entra na mesma
     * espera dos outros campos.
     */
    _madFocusField(name, scope = null, opts = {}) {
        let tries = 0;
        const attempt = () => {
            let el = this._madFocusTarget(name, scope);
            if (el && el._madSelect) {
                // Combo sem busca (`no-search`): não há caixa de digitação para
                // receber o cursor — o foco vai para o próprio controle, fechado.
                // Foco de erro de validação (`open: false`): também fechado — a
                // lista aberta cobria a mensagem do próprio campo.
                if (el._madSelect.searchable === false || opts.open === false) {
                    el = el._madSelect.control;
                } else {
                    el._madSelect.openDropdown();
                    el = el._madSelect.control_input;
                }
            }
            // Select que ainda vai virar MAD Select: espera, senão o foco fica no nativo.
            const ready = el && el.getClientRects().length > 0
                && !(typeof _MAD_SEL_SELECTOR === 'string' && el.matches(_MAD_SEL_SELECTOR));
            // Filtro no balão fechado da Barra ou do "+ filtro": quem põe o cursor
            // é o balão, ao abrir (madDashPop). Esperar daqui punha o cursor só se
            // o usuário abrisse aquele filtro logo depois da tela (fórum #475).
            if (!el && this._madInClosedFilter(name, scope)) return;
            if (!ready && tries++ < 40) { setTimeout(attempt, 50); return; }
            if (el) el.focus();
        };
        attempt();
    },

    /**
     * Controle que recebe o cursor para o campo `name`, ou null se ainda não há.
     *
     * Dentro do componente primeiro: numa cortina, o filtro homônimo da
     * listagem por trás não rouba o foco. Fora dele (ou sem escopo) vale o
     * ÚLTIMO da página — a camada de cima entra por último no DOM.
     */
    _madFocusTarget(name, scope = null) {
        const [pool, named] = this._madFocusPool(name, scope);
        // O controle que tem o `name` antes do invólucro do campo.
        pool.sort((a, b) => b.matches(named) - a.matches(named));
        for (const node of pool) {
            const el = this._madFocusable(node);
            if (el) return el;
        }
        return null;
    },

    /** Nós do campo `name` na ordem de procura, e o seletor dos que têm o `name`. */
    _madFocusPool(name, scope) {
        const safe = CSS.escape ? CSS.escape(name) : String(name).replace(/"/g, '\\"');
        const named = `[name="${safe}"], [name="${safe}[]"]`;
        const sel = `${named}, [data-mad-field="${safe}"]`;
        const inside = this._scopeNodes(sel, scope);
        return [inside.length ? inside : [...document.querySelectorAll(sel)].reverse(), named];
    },

    /** O campo `name` só existe dentro de balão de filtro que está fechado? */
    _madInClosedFilter(name, scope) {
        const [pool] = this._madFocusPool(name, scope);
        return pool.length > 0 && pool.every((n) => {
            const pop = n.closest('.mad-dashf-pop');
            return !!pop && !pop.getClientRects().length;
        });
    },

    /**
     * O nó do campo, se ele mesmo recebe cursor; senão o controle visível do
     * mesmo campo — em moeda, data e afins o `name` fica num input hidden.
     */
    _madFocusable(node) {
        const ok = (el) => !el.disabled && el.type !== 'hidden' && el.getClientRects().length > 0;
        if (node.matches('input, select, textarea') && ok(node)) return node;
        const box = node.closest('[data-mad-field], .mad-field');
        if (!box) return null;
        const pick = (q) => [...box.querySelectorAll(q)].find(ok) || null;
        return pick('input, select, textarea, [contenteditable="true"]')
            || pick('button, [tabindex]:not([tabindex="-1"])');
    },

    // ── Reinicialização após injeção de HTML ──────────────────────────────────

    /**
     * Reexecuta os <script> de um HTML que chegou por innerHTML: o navegador
     * marca todo script criado assim como "ja iniciado" e nao o roda. Unico
     * caminho para abrir cortina/modal (overlay, go), navegar (_reinit) e
     * redesenhar um componente (morph do mad-livewire.js).
     *
     *  - copia TODOS os atributos: recriar so com `type` + texto transformava
     *    `<script src="..." defer data-x>` num `<script></script>` vazio;
     *  - SO scripts JS reais: pula modelos/JSON (type proprio) e conteudo que
     *    claramente nao e JS (comeca com '<'). Sem esse guard, inserir um
     *    script desses dispara a execucao e lanca "SyntaxError: Unexpected
     *    token '<'", poluindo o console (e abortando o resto do reinit);
     *  - desce no conteudo dos <template> (o x-teleport da cortina, x-if): o
     *    querySelectorAll nao enxerga la dentro, e o clone que o Alpine leva
     *    para o <body> herdava a marca de "ja iniciado" — o script escrito no
     *    formulario de uma tela em cortina lateral nunca rodava, sem erro. O
     *    script novo nao roda dentro do <template> (fora do documento): roda
     *    quando o Alpine poe o clone na pagina, como numa pagina carregada
     *    direto. Os <template> vem ANTES porque o script do wrapper da
     *    cortina (que chama o Alpine.initTree) e um dos de fora;
     *  - o texto entra DEPOIS de o script novo estar no lugar: script inline
     *    vazio nao roda na insercao, roda quando o texto chega — fora da
     *    mutacao do pai. Rodando DENTRO do replaceWith, o WebKit (Safari)
     *    entrega os registros de mutacao do que o script mexe fora de ordem:
     *    o wrapper que o script da cortina leva para o <body> aparecia ao
     *    Alpine como inserido e DEPOIS removido, e o Alpine desmontava a
     *    cortina e a montava de novo, fechada. O primeiro "Novo" nao abria
     *    nada (forum #153).
     *    `_madRerun` marca o script que este helper ja recriou (ver _parsePartial).
     */
    _rerunScripts(root) {
        if (!root || !root.querySelectorAll) return;
        const recreate = (old) => {
            const type = (old.type || '').toLowerCase();
            const isJs = type === '' || type === 'text/javascript'
                || type === 'application/javascript' || type === 'module';
            if (!isJs) return;
            if ((old.textContent || '').replace(/^\s+/, '').charAt(0) === '<') return;
            try {
                const script = document.createElement('script');
                [...old.attributes].forEach(a => script.setAttribute(a.name, a.value));
                old.replaceWith(script);
                script.textContent = old.textContent;
                script._madRerun = true;
            } catch (e) { /* script invalido no fragmento — ignora p/ nao poluir o console */ }
        };
        const intoTemplates = (node) => node.querySelectorAll('template').forEach(t => {
            if (!t.content) return;
            intoTemplates(t.content);
            t.content.querySelectorAll('script').forEach(recreate);
        });
        intoTemplates(root);
        root.querySelectorAll('script').forEach(recreate);
    },

    _reinit(root) {
        // Reexecuta scripts no HTML injetado (ver _rerunScripts).
        this._rerunScripts(root);

        // Reesconde [data-mad-loading] no fragmento injetado — innerHTML nunca
        // passa pelo morph/_setLoading da mad-livewire, entao sem isso o botao
        // mostra o label normal E o "Gerando..." ao mesmo tempo na 1a renderizacao.
        if (typeof MadWire !== 'undefined' && MadWire.initLoadingElements) MadWire.initLoadingElements(root);

        // Reinicia Alpine.js na área atualizada
        if (window.Alpine) window.Alpine.initTree(root);

        // Reinicia MAD Select, mascara, force-case e demais campos com init JS
        // (sequencia unica — ver _madEnergizeFields em mad-ui.js)
        if (typeof _madEnergizeFields === 'function') _madEnergizeFields(root);

        // Ícones Lucide DEPOIS do Alpine (fórum #410). O ⋮ da linha da grade
        // (e cortina, janela, popover) mora num <template x-teleport="body">:
        // os <i data-lucide> dele só entram no <body> no initTree. Desenhando
        // antes, o menu abria sem ícone até o próximo redesenho da grade. O
        // _madLucide só desenha o <i> que ainda não virou <svg>: não dobra o
        // que já estava na página.
        if (typeof window._madLucide === 'function') window._madLucide();
        else if (window.lucide) window.lucide.createIcons();

        // Aba que o usuário tinha aberta numa tela embutida redesenhada junto
        // com a de fora: o HTML dela só chega agora (ver restoreUiState).
        this._applyPendingTabs(root);

        // JS próprio da tela (data-mad-js) no HTML que acabou de entrar. Na
        // página toda: a cortina/janela que chegou junto já subiu para o
        // <body> (script do wrapper + x-teleport), fora do `root`.
        this.initScreenJs(document);
    },

    /**
     * JS próprio de uma tela, sem <script> no Blade (fórum #358): o elemento
     * `<div data-mad-js="NomeDaTela">` chama `MadApp.NomeDaTela.init(el)`
     * quando o HTML da tela entra na página — abertura, navegação, cortina,
     * modal e redesenho do MadWire (o wrapper novo é outro nó). A classe mora
     * no JS global do projeto (`public/app/custom/app.js`, carregado pela
     * casca). Quem injeta HTML chama com `document`: o conteúdo de cortina e
     * janela sobe para o <body> (x-teleport). Um init por elemento; nome fora de identificador JS, classe
     * ausente ou sem `init` estático: nada acontece. Erro no init da tela não
     * derruba o resto da página.
     */
    initScreenJs(root) {
        const scope = root || document;
        const nodes = [];
        if (scope.matches && scope.matches('[data-mad-js]')) nodes.push(scope);
        if (scope.querySelectorAll) scope.querySelectorAll('[data-mad-js]').forEach((n) => nodes.push(n));
        nodes.forEach((el) => {
            if (el._madJsInit) return;
            const name = el.getAttribute('data-mad-js') || '';
            if (!/^[A-Za-z_][A-Za-z0-9_]*$/.test(name)) return;
            const screen = window.MadApp && Object.prototype.hasOwnProperty.call(window.MadApp, name) ? window.MadApp[name] : null;
            if (!screen || typeof screen.init !== 'function') return;
            el._madJsInit = true;
            try { screen.init(el); } catch (e) { console.error('[Mad] data-mad-js ' + name + ':', e); }
        });
    },

    /**
     * Erro de campo dentro de <mad-tab-panel> inativa fica invisível
     * (x-show="activeTab===…" esconde via display:none) — o usuário só vê o
     * toast. Ativa a aba que contém o slot do erro e, numa aba dentro de
     * outra, todas as de fora, de fora para dentro (fórum #399: só a de
     * dentro abria e o campo seguia escondido na de fora). Primeira aba com
     * erro vence: um lock curto no root das tabs impede que erros seguintes
     * (na mesma resposta) fiquem trocando de aba. Campo escondido por
     * condição não abre aba nenhuma: abrir não o mostraria, e a aba dele pode
     * ser uma que a condição tirou da tela.
     */
    _revealFieldError(el) {
        if (!el || !el.closest || !window.Alpine) return;
        const W = window._madWhen;
        try { if (W && typeof W.hiddenByCondition === 'function' && W.hiddenByCondition(el, null)) return; } catch (e) { /* segue */ }
        const chain = [];
        for (let p = el.closest('[data-mad-tab]'); p; p = p.parentElement ? p.parentElement.closest('[data-mad-tab]') : null) chain.unshift(p);
        for (const panel of chain) {
            const tabs = panel.closest('.mad-tabs');
            if (!tabs) continue;
            let ad = null;
            try { ad = Alpine.$data(tabs); } catch (e) { ad = null; } // tabs sem Alpine init — ignora
            if (!ad || !('activeTab' in ad)) continue;
            const name = panel.getAttribute('data-mad-tab');
            if (ad.activeTab === name) continue; // já aberta
            if (tabs._madErrTabLock) return;
            tabs._madErrTabLock = true;
            setTimeout(() => { tabs._madErrTabLock = false; }, 100);
            ad.activeTab = name;
        }
    },

    _onError(e) {
        if (this.debug) console.error('[Mad]', e);
        MadDialog.show({ type: 'error', title: madT('error', 'Erro'), message: madT('request_failed', 'Requisição falhou. Verifique a conexão.') });
    },

    // ── Transporter — energize (refresh por nome) ────────────────────────────

    energize(name, params) {
        window.dispatchEvent(new CustomEvent('mad:energize', {
            detail: { name, params: params || {} }
        }));
    },

    /**
     * Liga um <mad-transporter> (x-init do transporter.blade.php).
     *
     *   o.load()       busca a tela embutida (Mad.get no alvo do transporter);
     *   o.energize(p)  busca de novo com params extras (evento mad:energize);
     *   o.name         nome do energize;
     *   o.lazy         só busca quando o transporter fica VISÍVEL. Numa aba
     *                  fechada (x-show → display:none) ele não tem caixa; o
     *                  ResizeObserver avisa quando ganha uma (a aba abriu).
     *                  Sem ResizeObserver, carrega na hora, como sem lazy.
     *
     * O energize carrega mesmo escondido: quem pediu quer o dado novo.
     */
    transporter(el, o) {
        if (!el || !o || typeof o.load !== 'function') return;
        let done = false;
        const stopWatching = () => {
            if (!el._madLazyObserver) return;
            try { el._madLazyObserver.disconnect(); } catch (e) { /* já solto */ }
            el._madLazyObserver = null;
        };
        const load = () => {
            if (done) return;
            done = true;
            stopWatching();
            o.load();
        };
        if (o.name && !el._madEnergizeBound) {
            el._madEnergizeBound = true;
            const onEnergize = (e) => {
                // Transporter que saiu da página (tela redesenhada): solta o ouvinte.
                if (el.isConnected === false) { window.removeEventListener('mad:energize', onEnergize); return; }
                if (!e.detail || e.detail.name !== o.name) return;
                done = true;
                stopWatching();
                if (typeof o.energize === 'function') o.energize(e.detail.params || {});
                else o.load();
            };
            window.addEventListener('mad:energize', onEnergize);
        }
        if (!o.lazy || typeof ResizeObserver !== 'function') { load(); return; }
        const ro = new ResizeObserver(() => {
            if (el.isConnected !== false && el.getClientRects().length > 0) load();
        });
        el._madLazyObserver = ro;
        ro.observe(el);
    },

    /**
     * Modo de cabeçalho a pedir ao servidor quando o alvo de um Mad.get mora
     * num <mad-transporter> ('' = fora de transporter). Vai no header
     * X-Mad-Embed — ver MadTransporter::embedHeader().
     */
    _embedMode(target) {
        let el = null;
        try { el = typeof target === 'string' ? document.querySelector(target) : target; } catch (e) { el = null; }
        const tp = el && el.closest ? el.closest('.mad-transporter') : null;
        return tp ? (tp.getAttribute('data-mad-embed-header') || 'compact') : '';
    },

    // ── Estado de UI no redesenho (aba ativa, rolagem) ───────────────────────

    /**
     * Redesenhar uma tela troca o HTML inteiro — `MadWire.refresh`/`$refresh`,
     * `refreshScreen()`, ação que devolve a tela, `energize` de transporter.
     * O Alpine renasce e cada <mad-tabs> voltava para a aba `default`: salvar
     * um item na gaveta aberta pela aba "Produtos" devolvia a tela na primeira
     * aba. A rolagem também pulava enquanto as telas embutidas recarregavam.
     *
     * captureUiState(raiz) ANTES da troca; restoreUiState(novaRaiz, snap)
     * DEPOIS do Alpine.initTree. A aba é identificada pela tela dona
     * (`[mad-component]`) + os nomes das abas (+ a posição, se repetido). A de
     * uma tela embutida, que ainda vai ser buscada, fica pendente: o _reinit
     * aplica quando o HTML dela chega. Pendência vence em 15s.
     */
    _uiPendingTabs: [],

    captureUiState(root) {
        const snap = { tabs: [], scroll: [], height: 0, gridEdits: [] };
        if (!root || !root.querySelectorAll) return snap;
        // Tela aberta numa linha expansível com show-count: quantos ela mostra agora.
        snap.rowTotals = this._outerGridWraps(root)
            .filter((g) => _madRowCountOwner(g.w))
            .map((g) => ({ key: g.key, idx: g.idx, total: _madGridShownTotal(g.w) }));
        // Edição na célula aberta numa listagem: o redesenho arrancava o campo
        // (e o blur gravava a digitação pela metade). A grade nova a recebe de
        // volta — madDataGrid.captureEdit / restoreEdit, em mad-ui.js.
        this._gridWraps(root).forEach((w) => {
            const data = _madGridData(w);
            if (!data || typeof data.captureEdit !== 'function') return;
            let edit = null;
            try { edit = data.captureEdit(); } catch (e) { edit = null; }
            if (edit) snap.gridEdits.push({ key: w.getAttribute('data-grid-key') || '', edit });
        });
        snap.kanbans = this._kanbanCapture(root);
        snap.expands = this._expandCapture(root);
        this._tabsBlocks(root).forEach((t) => {
            const active = this._tabsActive(t);
            if (active) snap.tabs.push({ key: this._tabsKey(t), active, def: t.getAttribute('data-mad-tabs-default') });
        });
        let p = root.parentElement;
        while (p && p !== document.body && p !== document.documentElement) {
            if (p.scrollTop || p.scrollLeft) snap.scroll.push({ el: p, top: p.scrollTop, left: p.scrollLeft });
            p = p.parentElement;
        }
        const se = document.scrollingElement;
        if (se && (se.scrollTop || se.scrollLeft)) snap.scroll.push({ el: se, top: se.scrollTop, left: se.scrollLeft });
        snap.height = root.offsetHeight || 0;
        return snap;
    },

    restoreUiState(root, snap) {
        if (!root || !snap) return;
        const now = Date.now();
        const fresh = (snap.tabs || []).map((s) => ({ key: s.key, active: s.active, def: s.def, exp: now + 15000 }));
        this._uiPendingTabs = (this._uiPendingTabs || [])
            .filter((p) => p.exp > now && !fresh.some((f) => f.key === p.key))
            .concat(fresh);
        this._applyPendingTabs(root);

        if (snap.gridEdits && snap.gridEdits.length) {
            const wraps = this._gridWraps(root);
            snap.gridEdits.forEach((g) => {
                const w = wraps.find((x) => (x.getAttribute('data-grid-key') || '') === g.key);
                const data = w ? _madGridData(w) : null;
                if (!data || typeof data.restoreEdit !== 'function') return;
                try { data.restoreEdit(g.edit); } catch (e) { console.error('[mad] grid edit:', e); }
            });
        }

        if (snap.kanbans && snap.kanbans.length) this._kanbanRestore(root, snap.kanbans);

        if (snap.expands && snap.expands.length) this._expandRestore(root, snap.expands);

        // A tela de dentro foi redesenhada com outro total (excluir em lote,
        // recarregar depois de incluir): o número da linha de fora acompanha.
        if (snap.rowTotals && snap.rowTotals.length) {
            const inner = this._outerGridWraps(root);
            snap.rowTotals.forEach((t) => {
                const g = inner.find((w) => w.key === t.key && w.idx === t.idx);
                if (g && _madGridShownTotal(g.w) !== t.total) _madRowCountStale(g.w);
            });
        }

        if (!snap.scroll || !snap.scroll.length) return;
        // As telas embutidas voltam como "Carregando..." (mais baixas que o
        // conteúdo): segura a altura antiga até elas chegarem, senão a página
        // encolhe e a rolagem restaurada é cortada. Solta em até 5s.
        if (snap.height && root.style && this._hasVisibleLoading(root)) {
            const prev = root.style.minHeight;
            root.style.minHeight = snap.height + 'px';
            const t0 = Date.now();
            const release = () => {
                if (root.isConnected === false || !this._hasVisibleLoading(root) || Date.now() - t0 > 5000) {
                    root.style.minHeight = prev;
                    return;
                }
                setTimeout(release, 120);
            };
            setTimeout(release, 120);
        }
        snap.scroll.forEach((s) => {
            try {
                if (s.el.isConnected === false) return;
                s.el.scrollTop = s.top;
                s.el.scrollLeft = s.left;
            } catch (e) { /* elemento sem rolagem — ignora */ }
        });
    },

    /**
     * Quadros kanban sob `root`: a rolagem de cada coluna e a horizontal do
     * quadro. O redesenho devolvia toda coluna no topo — quem acompanhava o fim
     * de uma fila longa perdia o lugar a cada atualização (fw#285). A coluna é
     * ancorada no primeiro cartão à vista: se entraram ou saíram cartões acima
     * dele, ele continua no mesmo lugar da tela.
     */
    _kanbanCapture(root) {
        const out = [];
        if (!root || !root.querySelectorAll) return out;
        let i = -1;
        for (const board of root.querySelectorAll('.mad-kanban-board')) {
            i++;
            const cols = [];
            for (const col of board.querySelectorAll('.mad-kanban-cards')) {
                if (!col.scrollTop) continue;
                const s = { stage: col.getAttribute('data-stage-id') || '', top: col.scrollTop, card: null, gap: 0 };
                if (typeof col.getBoundingClientRect === 'function') {
                    const top = col.getBoundingClientRect().top;
                    for (const card of col.querySelectorAll('.mad-kanban-card')) {
                        const r = card.getBoundingClientRect();
                        if (r.bottom <= top) continue;
                        s.card = card.getAttribute('data-card-id');
                        s.gap = r.top - top;
                        break;
                    }
                }
                cols.push(s);
            }
            if (cols.length || board.scrollLeft) out.push({ i, left: board.scrollLeft || 0, cols });
        }
        return out;
    },

    _kanbanRestore(root, list) {
        if (!root || !root.querySelectorAll) return;
        const boards = Array.from(root.querySelectorAll('.mad-kanban-board'));
        (list || []).forEach((b) => {
            const board = boards[b.i];
            if (!board) return;
            try {
                if (b.left) board.scrollLeft = b.left;
                const cols = Array.from(board.querySelectorAll('.mad-kanban-cards'));
                b.cols.forEach((s) => {
                    const col = cols.find((c) => (c.getAttribute('data-stage-id') || '') === s.stage);
                    if (!col) return;
                    col.scrollTop = s.top;
                    if (s.card === null || typeof col.getBoundingClientRect !== 'function') return;
                    const card = Array.from(col.querySelectorAll('.mad-kanban-card'))
                        .find((c) => c.getAttribute('data-card-id') === s.card);
                    if (!card) return;
                    col.scrollTop += (card.getBoundingClientRect().top - col.getBoundingClientRect().top) - s.gap;
                });
            } catch (e) { console.error('[mad] kanban scroll:', e); }
        });
    },

    /** Listagens (`.mad-dg-wrap`) sob `root` (inclusive), na ordem do documento. */
    _gridWraps(root) {
        const out = [];
        if (!root || !root.querySelectorAll) return out;
        if (root.matches && root.matches('.mad-dg-wrap')) out.push(root);
        root.querySelectorAll('.mad-dg-wrap').forEach((w) => out.push(w));
        return out;
    },

    /**
     * Linhas abertas pelo <mad-row-expand> sob `root`. O redesenho troca a
     * grade inteira (ordenar, atualizar, salvar na cortina aberta pela tela de
     * dentro) e a linha aberta sumia. A grade é achada de novo pela chave +
     * a posição entre as de mesma chave (todo `<mad-grid model>` tem a chave
     * do MadGrid). Só as grades de fora: a tela de dentro é buscada de novo,
     * e o que estava aberto NELA não volta (v1).
     */
    _expandCapture(root) {
        const out = [];
        this._outerGridWraps(root).forEach((g) => {
            const tbody = g.w.querySelector('tbody.mad-dg-body');
            this._attachRows(tbody).forEach((a) => {
                if (!a.classList || !a.classList.contains('mad-dg-expand-row')) return;
                out.push({ key: g.key, idx: g.idx, rowId: a.getAttribute('data-attach-for') || '' });
            });
        });
        return out;
    },

    /**
     * Reabre o que _expandCapture guardou: clica o chevron da linha na grade
     * nova (os params e a permissão são os do redesenho). Linha que saiu da
     * página (filtro, outra página, excluída) fica fechada.
     */
    _expandRestore(root, list) {
        const wraps = this._outerGridWraps(root);
        list.forEach((x) => {
            const g = wraps.find((w) => w.key === x.key && w.idx === x.idx);
            const tbody = g ? g.w.querySelector('tbody.mad-dg-body') : null;
            if (!tbody || !tbody.children) return;
            if (this._attachRows(tbody).some((a) => a.getAttribute('data-attach-for') === x.rowId)) return;
            const tr = [...tbody.children].find((t) => t.matches && t.matches('tr.mad-dg-row')
                && t.getAttribute('data-row-id') === x.rowId);
            const btn = tr ? tr.querySelector('.mad-dg-expand-btn') : null;
            if (!btn || btn.disabled || btn.getAttribute('aria-disabled') === 'true') return;
            btn.click();
        });
    },

    /** As grades de `root` que não moram numa linha aberta DENTRO dele, com a posição por chave. */
    _outerGridWraps(root) {
        const seen = {};
        return this._gridWraps(root)
            .filter((w) => {
                const a = w.closest ? w.closest('tr.mad-dg-attach-row') : null;
                return !(a && a !== root && root.contains && root.contains(a));
            })
            .map((w) => {
                const key = w.getAttribute('data-grid-key') || '';
                seen[key] = (seen[key] === undefined ? -1 : seen[key]) + 1;
                return { w, key, idx: seen[key] };
            });
    },

    _hasVisibleLoading(root) {
        const list = root.querySelectorAll ? root.querySelectorAll('.mad-transporter-loading') : [];
        for (const el of list) if (el.getClientRects && el.getClientRects().length > 0) return true;
        return false;
    },

    _applyPendingTabs(root) {
        if (!root || !root.querySelectorAll || !this._uiPendingTabs || !this._uiPendingTabs.length) return;
        const now = Date.now();
        this._uiPendingTabs = this._uiPendingTabs.filter((p) => p.exp > now);
        this._tabsBlocks(root).forEach((t) => {
            const key = this._tabsKey(t);
            const i = this._uiPendingTabs.findIndex((p) => p.key === key);
            if (i < 0) return;
            const [p] = this._uiPendingTabs.splice(i, 1);
            // O servidor trocou a aba inicial (`default` novo, ex.: a ação
            // manda para a próxima etapa): vale a dele, não a do usuário.
            const def = t.getAttribute('data-mad-tabs-default');
            if (p.def != null && def != null && def !== p.def) return;
            this._tabsSelect(t, p.active);
        });
    },

    /** <mad-tabs> sob `root` (inclusive), na ordem do documento. */
    _tabsBlocks(root) {
        const out = [];
        if (root.matches && root.matches('.mad-tabs')) out.push(root);
        root.querySelectorAll('.mad-tabs').forEach((t) => out.push(t));
        return out;
    },

    /** Nomes das abas DESTE <mad-tabs> (não das de um <mad-tabs> aninhado). */
    _tabNames(tabs) {
        const out = [];
        tabs.querySelectorAll('.mad-tab[data-mad-tab]').forEach((b) => {
            if (b.closest('.mad-tabs') === tabs) out.push(b.getAttribute('data-mad-tab'));
        });
        return out;
    },

    _tabsKey(tabs) {
        const comp = tabs.closest('[mad-component]');
        const cls  = comp ? (comp.getAttribute('mad-component') || '') : '';
        const sig  = this._tabNames(tabs).join(',');
        let nth = 0;
        if (comp) {
            for (const other of comp.querySelectorAll('.mad-tabs')) {
                if (other === tabs) break;
                if (other.closest('[mad-component]') === comp && this._tabNames(other).join(',') === sig) nth++;
            }
        }
        return cls + '|' + sig + '#' + nth;
    },

    _tabsActive(tabs) {
        try {
            if (window.Alpine && tabs._x_dataStack) {
                const d = window.Alpine.$data(tabs);
                if (d && typeof d.activeTab === 'string') return d.activeTab;
            }
        } catch (e) { /* sem Alpine — cai no DOM */ }
        const on = [...tabs.querySelectorAll('.mad-tab.mad-tab-active')].find((b) => b.closest('.mad-tabs') === tabs);
        return on ? (on.getAttribute('data-mad-tab') || '') : '';
    },

    _tabsSelect(tabs, name) {
        if (!name || !window.Alpine || !tabs._x_dataStack) return;
        const btn = [...tabs.querySelectorAll('.mad-tab[data-mad-tab]')]
            .find((b) => b.closest('.mad-tabs') === tabs && b.getAttribute('data-mad-tab') === name);
        // A aba sumiu, ficou oculta (permissão/hide) ou desabilitada: fica a default.
        if (!btn || btn.disabled || (btn.classList && btn.classList.contains('mad-hidden'))) return;
        try {
            const d = window.Alpine.$data(tabs);
            if (d && 'activeTab' in d && d.activeTab !== name) d.activeTab = name;
        } catch (e) { /* tabs sem Alpine init — ignora */ }
    },

    // ── Confirmação ──────────────────────────────────────────────────────────

    /**
     * Promise<boolean> de confirmação. Usa o modal MAD (madConfirm, de
     * mad-ui.js) quando disponível; cai no confirm() nativo se a página não
     * carregou o mad-ui (fragmento isolado, tela de login, etc).
     */
    confirm(message, options) {
        return (typeof window.madConfirm === 'function')
            ? window.madConfirm(message, options || {})
            : Promise.resolve(window.confirm(message));
    },

    /**
     * Preenche o `{campo}` do link externo com o que está nos campos do
     * formulário agora. Campo que não está na tela usa o valor do servidor.
     * Mesma codificação do `MadRecordLink::fill` do PHP.
     */
    _fillRecordLink(a) {
        let known = {};
        try { known = JSON.parse(a.dataset.madHrefVals || '{}'); } catch (_) { known = {}; }
        const form = a.closest('form');
        const valueOf = (name) => {
            const field = form && form.elements.namedItem(name);
            return field && field.value !== undefined ? field.value : known[name];
        };
        const tpl = a.dataset.madHrefTpl;
        const fill = (part) => part.replace(/\{([A-Za-z_]\w*(?:->[A-Za-z_]\w*)*)\}/g, (_tok, name, at) => {
            const value = String(valueOf(name) ?? '');
            if (at === 0 && /^(?:https?:\/\/|mailto:|tel:|\/(?!\/))/i.test(value)) return value;
            return encodeURIComponent(value).replace(/[!'()*]/g, (c) => '%' + c.charCodeAt(0).toString(16).toUpperCase());
        });
        a.setAttribute('href', Mad._fillWhatsappLink(tpl, (name) => String(valueOf(name) ?? ''), fill) ?? fill(tpl));
    },

    /**
     * Link do WhatsApp com `{campo}` no número: o número sai só com dígitos (o
     * campo com máscara traz parêntese, traço e espaço, e o WhatsApp não
     * reconhece). O resto do link sai por `fill`. null = não é esse caso.
     * Mesma regra do `MadRecordLink::fillWhatsapp` do PHP.
     */
    _fillWhatsappLink(tpl, raw, fill) {
        const token = /\{([A-Za-z_]\w*(?:->[A-Za-z_]\w*)*)\}/g;
        const m = /^(\s*(?:(?:https?:)?(?:\/\/)?wa\.me\/|(?:(?:https?:)?(?:\/\/)?api\.whatsapp\.com\/|whatsapp:\/\/)send\/?\?(?:[^#]*?&(?:amp;)?)?phone=))([^/?#&]*)/i.exec(tpl);
        if (!m || m[2].search(token) === -1) return null;
        let known = true;
        // `%2B` escrito no link é um "+", não os dígitos 2 e B.
        const number = m[2].replace(/%[0-9a-f]{2}/gi, '').replace(token, (_tok, name) => {
            const value = raw(name);
            if (value === null || value === undefined) known = false;
            return String(value ?? '');
        });
        return known ? fill(m[1]) + number.replace(/\D+/g, '') + fill(tpl.slice(m[0].length)) : null;
    },

    /**
     * Gate de confirmação para elemento SEM onclick próprio (submit, reset,
     * <a href>, data-mad-click). Cancela o evento, pergunta, e re-dispara o
     * clique original se confirmado — o flag no dataset evita o loop.
     * Uso: onclick="return Mad.confirmGate(event, 'Tem certeza?')"
     */
    confirmGate(event, message, options) {
        const el = event.currentTarget || event.target;
        if (el.dataset.madConfirmed) {
            delete el.dataset.madConfirmed;
            return true;
        }
        event.preventDefault();
        event.stopPropagation();
        Mad.confirm(message, options).then(ok => {
            if (!ok) return;
            el.dataset.madConfirmed = '1';
            el.click();
        });
        return false;
    },
};

// ─── Loader (substitui $.blockUI) ────────────────────────────────────────────

const MadLoader = {
    _count: 0,
    _el: null,

    show(message) {

        this._count++;
        if (!this._el) {
            this._el = document.createElement('div');
            this._el.id = 'mad-loader-overlay';
            this._el.innerHTML = `
                <div class="mad-loader-box">
                    <div class="mad-spinner mad-spinner-sm mad-loader-spinner"></div>
                    <span>${message || Mad.waitMessage}</span>
                </div>`;
            document.body.appendChild(this._el);
        } else {
            // O overlay é criado uma vez só: sem isto, a 1ª mensagem ficava para sempre.
            const span = this._el.querySelector('.mad-loader-box > span');
            if (span) span.innerHTML = message || Mad.waitMessage;
        }
        this._el.classList.add('mad-loader-visible');
    },

    hide(force) {
        this._count = force ? 0 : Math.max(0, this._count - 1);
        if (this._count === 0 && this._el) {
            this._el.classList.remove('mad-loader-visible');
        }
    },
};

// ─── Sistema de diálogos (substitui bootbox) ─────────────────────────────────

/**
 * Título e texto da recusa de uma tela aberta em camada, ou null (fw#308).
 * Só 4xx: 5xx é do modal de erro, envelope JSON de ops segue o caminho dele.
 * Com a página de erro pronta do servidor (MadErrorPage: título e texto já no
 * idioma do usuário), usa a dela; sem, um aviso genérico — nunca silêncio.
 *
 * `actions` são os botões do próximo passo que a página marca com
 * `data-mad-denied-action` — recusa com motivo, como a licença vencida
 * ("Renovar assinatura", o contato de suporte; fw#321). O "Ir para o início"
 * não tem a marca: no diálogo o usuário já está numa tela.
 */
function _madDeniedMessage(status, html) {
    if (!(status >= 400 && status < 500)) return null;
    const body = String(html || '');
    const head = body.trimStart().charAt(0);
    if (head === '{' || head === '[') return null;
    const text = function (s) {
        return String(s || '').replace(/<[^>]*>/g, ' ')
            .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"')
            .replace(/&#0?39;|&#x27;/gi, "'").replace(/&amp;/g, '&')
            .replace(/\s+/g, ' ').trim();
    };
    const page = /class="[^"]*\bmad-error-page\b[^"]*"/.test(body);
    const h = page ? /<h[12][^>]*>([\s\S]*?)<\/h[12]>/i.exec(body) : null;
    const p = page ? /<p[^>]*>([\s\S]*?)<\/p>/i.exec(body) : null;
    if (h && text(h[1]) !== '') {
        // Quote-aware: o valor de um atributo pode ter `>` (o onclick do link).
        const actions = [];
        const link = /<a\b((?:[^>"']|"[^"]*"|'[^']*')*)>([\s\S]*?)<\/a>/gi;
        let a;
        while ((a = link.exec(body)) !== null) {
            const kind = /\bdata-mad-denied-action="(app|external)"/.exec(a[1]);
            const href = /\bhref="([^"]*)"/.exec(a[1]);
            const label = text(a[2]);
            const url = href ? text(href[1]) : '';
            // Só endereço do próprio sistema ou http(s)/mailto/tel.
            const scheme = /^([a-z][a-z0-9+.-]*):/i.exec(url);
            const safe = url !== '' && (!scheme || /^(https?|mailto|tel)$/i.test(scheme[1]));
            if (kind && label !== '' && safe) actions.push({ label: label, href: url, target: kind[1] });
        }
        return { title: text(h[1]), message: p ? text(p[1]) : '', actions: actions };
    }
    return {
        title: madT('screen_open_title', 'Não foi possível abrir a tela'),
        message: status === 403 || status === 401
            ? madT('screen_no_access', 'Você não tem acesso a esta tela. Peça a liberação a quem administra o sistema.')
            : madT('screen_bad_status', 'A tela não respondeu como esperado (erro :status). Tente de novo.', { status: status }),
        actions: [],
    };
}

/**
 * Botões do diálogo de recusa com motivo (fw#321): um por ação do próximo
 * passo, mais "Fechar". Ação `app` navega dentro do sistema; `external`
 * (e-mail, WhatsApp) abre fora, sem tirar o usuário de onde está. Sem ação,
 * null — o diálogo fica com o "OK" de sempre.
 */
function _madDeniedButtons(actions) {
    const list = Array.isArray(actions) ? actions.filter(a => a && a.label && a.href) : [];
    if (!list.length) return null;
    const buttons = list.map((a, i) => ({
        label: String(a.label),
        type: i === 0 ? 'primary' : 'secondary',
        callback: function () {
            const href = String(a.href);
            if (a.target !== 'external' && window.Mad && typeof Mad.navigate === 'function') {
                Mad.navigate(href);
            } else if (a.target !== 'external' || /^(mailto|tel):/i.test(href)) {
                window.location.href = href;
            } else {
                window.open(href, '_blank', 'noopener');
            }
        },
    }));
    buttons.push({ label: madT('close', 'Fechar'), type: 'secondary', callback: null });
    return buttons;
}

/** Texto cru → HTML seguro para o corpo do diálogo (que é innerHTML). */
function _madDeniedEscape(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

const MadDialog = {
    /**
     * Stack de overlays abertos. Cada item e o proprio element DOM.
     * O ultimo do array e o que esta no topo (z-index maior, fica visivel
     * por cima dos demais).
     */
    _stack: [],

    /**
     * Para onde o foco volta quando o diálogo abre com o foco no <body>
     * (fw#639c): função que acha o botão cuja ação do MadWire está em voo (ou
     * o equivalente no wrapper redesenhado). O carregando desabilita o botão
     * e o navegador tira o foco dele — o aviso de erro da resposta abria com
     * o foco no <body> e, ao fechar, ficava lá. O mad-livewire.js marca e
     * desmarca durante o pedido.
     */
    _focusHome: null,
    _baseZ: 99998,

    /**
     * Cria e retorna um NOVO overlay (nao reusa). Cada show() empilha.
     * Isso permite multiplas caixas abertas simultaneamente (varios erros
     * encadeados em uma so request, por ex).
     */
    _createOverlay() {
        const z = this._baseZ + this._stack.length * 10;
        const el = document.createElement('div');
        el.className = 'mad-dialog-overlay';
        // z-index dinamico (stack) continua inline; o resto vem do mad-ui.css
        el.style.zIndex = z;
        el.innerHTML = `
            <div class="mad-dialog-box">
                <div class="mad-dialog-header">
                    <i class="mad-dialog-icon" data-lucide=""></i>
                    <strong class="mad-dialog-title"></strong>
                </div>
                <div class="mad-dialog-body"></div>
                <div class="mad-dialog-footer"></div>
            </div>`;
        document.body.appendChild(el);

        // Click fora do box fecha APENAS este overlay (nao afeta os abaixo)
        el.addEventListener('click', e => {
            if (e.target === el) this._closeOverlay(el);
        });

        this._stack.push(el);
        this._ensureEscHandler();
        return el;
    },

    /**
     * Handler ESC global (registrado so uma vez). Fecha o dialog do topo
     * em cada pressionamento.
     */
    _ensureEscHandler() {
        if (this._escHandlerBound) return;
        this._escHandlerBound = true;
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            if (this._stack.length === 0) return;
            // Fecha apenas o do topo
            this._closeOverlay(this._stack[this._stack.length - 1]);
        });
    },

    /**
     * Remove um overlay especifico do stack e do DOM.
     */
    _closeOverlay(el) {
        const idx = this._stack.indexOf(el);
        if (idx === -1) return;
        this._stack.splice(idx, 1);
        if (el.parentNode) el.parentNode.removeChild(el);
        // O foco volta para quem o tinha antes do diálogo (fw#639b) — sem isto
        // ficava no <body>. Só se ninguém o levou para outro lugar (o callback
        // do botão pode abrir outra tela); depois do Enter que fechou.
        const saved = el._madBefore;
        el._madBefore = null;
        if (!saved) return;
        setTimeout(() => {
            const now = document.activeElement;
            if (now && now !== document.body && now.isConnected) return;
            // Botão de uma ação do MadWire (fw#639c): achado agora — o
            // redesenho pode ter trocado o nó.
            const before = typeof saved === 'function' ? saved() : saved;
            if (!before) return;
            if (before !== document.body && before.isConnected && typeof before.focus === 'function'
                && !before.disabled && before.getClientRects().length) {
                try { before.focus({ preventScroll: true }); } catch (e) {}
            }
        }, 150);
    },

    /**
     * Texto SEM HTML: as quebras de linha viram <br> (o corpo é innerHTML, e
     * ali o `\n` é só espaço — a confirmação com uma lista saía num parágrafo
     * só). Mensagem que já traz uma tag passa como está: quem a escreveu
     * decidiu as quebras.
     */
    _messageHtml(message) {
        const text = String(message == null ? '' : message);
        if (!/[\r\n]/.test(text) || /<\/?[a-z!]/i.test(text)) return text;
        return text.replace(/\r\n?|\n/g, '<br>');
    },

    show({ type = 'info', title = '', message = '', buttons = null, icon = '', fields = null } = {}) {
        const before = document.activeElement;
        const el = this._createOverlay();
        el._madBefore = (!before || before === document.body) && typeof this._focusHome === 'function'
            ? this._focusHome : before;

        const icons  = { info: 'info', success: 'check-circle', warning: 'alert-triangle', error: 'x-circle' };
        const colors = { info: 'var(--mad-info,#3b82f6)', success: 'var(--mad-success,#22c55e)',
                         warning: 'var(--mad-warning,#f59e0b)', error: 'var(--mad-danger,#ef4444)' };

        el.querySelector('.mad-dialog-icon').setAttribute('data-lucide', icon || icons[type] || 'info');
        el.querySelector('.mad-dialog-icon').style.color = colors[type] || colors.info;
        el.querySelector('.mad-dialog-title').textContent = title;
        el.querySelector('.mad-dialog-body').innerHTML = this._messageHtml(message);

        // Campos do diálogo (MadConfirm::field — o TInputDialog do Adianti):
        // o botão recebe os valores digitados ({nome: valor}) no callback.
        const inputs = this._renderFields(el.querySelector('.mad-dialog-body'), fields);

        // Botoes — cada click fecha APENAS este overlay (nao todos)
        const footer = el.querySelector('.mad-dialog-footer');
        footer.innerHTML = '';
        const btns = buttons || [{ label: madT('ok', 'OK'), type: 'primary', callback: null }];
        // Confirmação: foco inicial no botão que só fecha (o Cancelar do
        // MadMessage::confirm, o Não do __mad_question) — Enter logo depois do
        // clique não confirma a ação (fw#640). `cancel: true` marca o botão;
        // sem a marca, vale o que não tem callback quando outro tem. Diálogo
        // com campos: foco no 1º campo. Diálogo de um botão só (o OK do aviso
        // de erro): foco nele, para o Enter fechar (fw#639b).
        const hasAction = btns.some(b => typeof b.callback === 'function');
        const cancelOf  = btns.find(b => b.cancel === true)
            || (hasAction ? btns.find(b => typeof b.callback !== 'function' && !b.submit) : null);
        let startBtn = null;
        btns.forEach(b => {
            const btn = document.createElement('button');
            if (b === cancelOf || btns.length === 1) startBtn = btn;
            btn.className = `mad-btn mad-btn-${b.type || 'secondary'}`;
            btn.textContent = b.label;
            btn.onclick = () => {
                // Botão de ação (submit) não sai com obrigatório vazio.
                if (b.submit && !this._fieldsValid(inputs)) return;
                const values = this._fieldValues(inputs);
                this._closeOverlay(el);
                if (typeof b.callback === 'function') {
                    if (inputs.length) b.callback(values); else b.callback();
                }
            };
            footer.appendChild(btn);
        });

        if (window.lucide) window.lucide.createIcons();
        if (inputs.length && typeof inputs[0].control.focus === 'function') inputs[0].control.focus();
        else if (startBtn && typeof startBtn.focus === 'function') startBtn.focus();

        return el; // permite close programatico: MadDialog.close(el)
    },

    /**
     * Desenha os campos do diálogo no corpo, com DOM API (nunca innerHTML: o
     * rótulo e as opções podem vir de dado do usuário).
     * field = {name, label, type, options:[{value,label}], value, required, required_msg}
     * Devolve [{field, control, hint}] na ordem.
     */
    _renderFields(body, fields) {
        if (!Array.isArray(fields) || !fields.length || !body) return [];
        const box = document.createElement('div');
        box.className = 'mad-dialog-fields';
        box.style.cssText = 'display:flex;flex-direction:column;gap:12px;margin-top:12px';
        const inputTypes = { text: 'text', number: 'number', date: 'date', datetime: 'datetime-local',
                             time: 'time', password: 'password', hidden: 'hidden' };
        const out = [];
        fields.forEach((f, i) => {
            if (!f || !f.name) return;
            const type = f.type || 'text';
            let control;
            if (type === 'select') {
                control = document.createElement('select');
                const blank = document.createElement('option');
                blank.value = '';
                blank.textContent = '';
                control.appendChild(blank);
                (f.options || []).forEach(o => {
                    const opt = document.createElement('option');
                    opt.value = String(o.value);
                    opt.textContent = String(o.label);
                    control.appendChild(opt);
                });
            } else if (type === 'textarea') {
                control = document.createElement('textarea');
                control.rows = 3;
            } else {
                control = document.createElement('input');
                control.type = inputTypes[type] || 'text';
                if (type === 'number') control.step = 'any';
            }
            control.className = 'mad-input';
            control.name = f.name;
            control.id = 'mad_dlg_' + f.name + '_' + i + '_' + this._stack.length;
            if (f.value !== undefined && f.value !== null) {
                control.value = type === 'datetime' ? String(f.value).replace(' ', 'T') : String(f.value);
            }
            if (type === 'hidden') {
                box.appendChild(control);
                out.push({ field: f, control, hint: null });
                return;
            }
            const wrap = document.createElement('div');
            wrap.className = 'mad-field';
            const label = document.createElement('label');
            label.className = 'mad-label';
            label.htmlFor = control.id;
            label.textContent = f.label || f.name;
            if (f.required) {
                const star = document.createElement('span');
                star.className = 'mad-required';
                star.textContent = ' *';
                label.appendChild(star);
            }
            const hint = document.createElement('p');
            hint.className = 'mad-field-hint mad-error';
            hint.style.display = 'none';
            wrap.appendChild(label);
            wrap.appendChild(control);
            wrap.appendChild(hint);
            box.appendChild(wrap);
            out.push({ field: f, control, hint });
        });
        body.appendChild(box);
        return out;
    },

    /** {nome: valor} dos campos do diálogo (datetime-local "T" → espaço). */
    _fieldValues(inputs) {
        const values = {};
        (inputs || []).forEach(({ field, control }) => {
            const v = control.value == null ? '' : String(control.value);
            values[field.name] = field.type === 'datetime' ? v.replace('T', ' ') : v;
        });
        return values;
    },

    /** Obrigatório vazio: marca o campo, mostra a mensagem e segura o diálogo. */
    _fieldsValid(inputs) {
        let ok = true;
        (inputs || []).forEach(({ field, control, hint }) => {
            const empty = String(control.value == null ? '' : control.value).trim() === '';
            const bad = !!field.required && empty;
            if (control.classList) control.classList.toggle('mad-input-error', bad);
            if (hint) {
                hint.textContent = bad ? (field.required_msg || '') : '';
                hint.style.display = bad ? '' : 'none';
            }
            if (bad && ok && typeof control.focus === 'function') control.focus();
            if (bad) ok = false;
        });
        return ok;
    },

    confirm({ title = madT('confirm', 'Confirmar'), message = '', labelYes = madT('confirm', 'Confirmar'),
              labelNo = madT('cancel', 'Cancelar'), typeYes = 'primary', onYes, onNo } = {}) {
        return this.show({
            type: 'warning', title, message,
            buttons: [
                { label: labelNo,  type: 'secondary',  callback: onNo, cancel: true },
                { label: labelYes, type: typeYes,       callback: onYes },
            ],
        });
    },

    /**
     * close() sem argumento: fecha o dialog do TOPO (comportamento legado).
     * close(el): fecha um overlay especifico retornado por show().
     * closeAll(): fecha todos os dialogs abertos.
     */
    close(el) {
        if (el) {
            this._closeOverlay(el);
            return;
        }
        if (this._stack.length === 0) return;
        this._closeOverlay(this._stack[this._stack.length - 1]);
    },

    closeAll() {
        while (this._stack.length > 0) {
            this._closeOverlay(this._stack[this._stack.length - 1]);
        }
    },
};

// ── Diálogos MAD (substitui bootbox) ─────────────────────────────────────────

function __mad_error(title, message, callback) {
    MadDialog.show({ type: 'error', title, message,
        buttons: [{ label: madT('ok', 'OK'), type: 'primary', callback }] });
}

function __mad_warning(title, message, callback) {
    MadDialog.show({ type: 'warning', title, message,
        buttons: [{ label: madT('ok', 'OK'), type: 'primary', callback }] });
}

function __mad_question(title, message, cb_yes, cb_no, label_yes, label_no) {
    MadDialog.confirm({
        title, message,
        labelYes: label_yes || madT('yes', 'Sim'),
        labelNo:  label_no  || madT('no', 'Não'),
        onYes: cb_yes,
        onNo:  cb_no,
    });
}


function __mad_dialog(options) {
    MadDialog.show({
        type:    options.type || 'info',
        title:   options.title || '',
        message: options.message || '',
        buttons: [{ label: madT('ok', 'OK'), type: 'primary', callback: options.callback }],
    });
}

// ── Toast (usa madToast se disponível, senão alerta) ─────────────────────────


// ── Loader ────────────────────────────────────────────────────────────────────

function __mad_block_ui(message)  { MadLoader.show(message); }
function __mad_unblock_ui(force)  { MadLoader.hide(force === true); }

// ── Utilitários ───────────────────────────────────────────────────────────────



// ── Objetos globais legados (compat) ─────────────────────────────────────────
// Declarados com var ou guard para evitar conflito com o bundle legado

// ── Esc fecha a gaveta / modal do TOPO ───────────────────────────────────────
// <mad-drawer> e <mad-modal> (e a tela aberta com $wrapper DRAWER/MODAL, que
// usa os dois) só fechavam pelo X ou pelo clique fora — Esc não fazia nada. O
// overlay traz `data-mad-overlay` + nome + se é dispensável; aqui o Esc fecha
// SÓ o de cima, disparando o mesmo evento do X.
//
// Capture no window: decide com o estado de ANTES de qualquer outro handler
// (o MadDialog e o madConfirm se removem no próprio Esc — depois deles não
// daria mais para saber que havia um diálogo por cima). Quem está aberto por
// cima da gaveta fica com o Esc: diálogo, confirmação, dropdown de combo,
// calendário/seletor aberto dentro da gaveta, edição de célula.
const MadOverlayEsc = {
    /** Camadas que, abertas, são donas do Esc (ficam acima da gaveta). */
    BLOCKERS: '.mad-dialog-overlay, .mad-confirm-overlay, .mad-confirm-popover, .mad-quick-popover, '
            + '.mad-lightbox-overlay, .mad-df-delete-popover, #mad-dump-modal-root, .mad-sel-dropdown, '
            // Cortina da Ajuda (mad-help.js) aberta por cima da gaveta de tela:
            // o Esc e o clique fora são dela.
            + '.mad-help-overlay',

    _visible(el) {
        if (!el || !el.isConnected) return false;
        const cs = window.getComputedStyle ? window.getComputedStyle(el) : null;
        if (cs && (cs.display === 'none' || cs.visibility === 'hidden')) return false;
        return !el.getClientRects || el.getClientRects().length > 0;
    },

    _z(el) {
        const cs = window.getComputedStyle ? window.getComputedStyle(el) : null;
        const z = parseInt(cs ? cs.zIndex : (el.style && el.style.zIndex), 10);
        return isNaN(z) ? 0 : z;
    },

    /** Overlay visível mais alto (z-index; empate → o que veio depois no DOM). */
    top(doc) {
        let best = null, bestZ = -Infinity;
        (doc || document).querySelectorAll('[data-mad-overlay]').forEach((el) => {
            if (!this._visible(el)) return;
            const z = this._z(el);
            if (z >= bestZ) { best = el; bestZ = z; }
        });
        return best;
    },

    /**
     * Algum popup aberto DENTRO da camada (calendário, seletor de ícone,
     * menu de exportação…): o Esc é dele. Olha só o dado PRÓPRIO de cada
     * x-data (_x_dataStack[0]) — o merge do Alpine traria o `open` da própria
     * gaveta pelo escopo do teleport.
     */
    _popupOpen(root) {
        const nodes = root.querySelectorAll ? root.querySelectorAll('[x-data]') : [];
        for (const el of nodes) {
            const own = el._x_dataStack && el._x_dataStack[0];
            if (!own) continue;
            for (const k of Object.keys(own)) {
                if (own[k] === true && /^open|Open$/.test(k)) return true;
            }
        }
        return false;
    },

    /** Camada que o Esc deve fechar agora, ou null. */
    target(e, doc) {
        doc = doc || document;
        const t = e && e.target;
        // Campo com Esc próprio (edição de célula do grid, opt-in explícito).
        if (t && t.closest && t.closest('.mad-dg-cell-input, [data-mad-esc-local]')) return null;
        for (const b of doc.querySelectorAll(this.BLOCKERS)) {
            if (this._visible(b)) return null;
        }
        const top = this.top(doc);
        if (!top || top.getAttribute('data-mad-dismissible') === '0') return null;
        if (this._popupOpen(top)) return null;
        return top;
    },

    close(el) {
        const kind = el.getAttribute('data-mad-overlay') === 'modal' ? 'madmodal' : 'maddrawer';
        const name = el.getAttribute('data-mad-overlay-name') || '';
        window.dispatchEvent(new CustomEvent(kind, { detail: { name, action: 'close', from: this._host(el) } }));
    },

    /**
     * O <mad-modal>/<mad-drawer> de `el` no lugar em que foi escrito (a gaveta
     * é levada para o <body>). Vai no `from` do evento: a janela do item leva o
     * nome do Detail Form, e duas telas abertas podem ter um de mesmo nome.
     */
    _host(el) {
        return (el._x_teleportBack || el).parentElement || null;
    },

    // ── Confirmar antes de fechar com alteração não salva (fw#142) ─────────
    // Opt-in: `confirm-close` no <mad-drawer>/<mad-modal>, ou
    // `protected static bool $confirmDiscard = true;` na tela com $wrapper
    // DRAWER/MODAL, marcam o overlay com data-mad-confirm-close="1". Esc, X e
    // clique fora passam por dismiss(): com algo mudado, pergunta antes. O
    // fechamento que vem do servidor (closeDrawer() depois de salvar), o
    // Voltar e o Cancelar chamam close() e fecham direto.
    //
    // "Mudado" = os campos da camada diferem do retrato tirado no PRIMEIRO
    // toque do usuário nela (tecla ou clique). Retrato no toque, e não na
    // abertura: máscara, combo e valor padrão ainda se arrumam por código
    // logo depois que a camada abre — nada disso é do usuário.

    // Tela embutida (fórum #474): o que mora num <mad-transporter>, numa aba do
    // <mad-dashboard-tabs> ou aberto na linha da listagem é outra tela. Chega
    // depois do primeiro toque, recarrega, pagina e grava sozinha: nada disso é
    // alteração de quem está em volta. Os campos dela ficam FORA do retrato da
    // camada e ela tem o seu, tirado no primeiro toque do usuário NELA. A camada
    // está alterada se ela mesma ou alguma tela embutida estiver.

    EMBED: '.mad-transporter, .mad-dbtabs-pane, .mad-dg-attach-body',

    /** Controles da listagem: mudam o que se vê, não o que se grava. */
    LIST_UI: '.mad-dg-col-chooser-panel, .mad-dg-filter-popover',

    /** Telas embutidas dentro de `el` (em qualquer nível, sem ele mesmo). */
    embeds(el) {
        return el ? [...el.querySelectorAll(this.EMBED)] : [];
    },

    /** Id da tela que está em `t` agora: fica nos redesenhos, muda quando outra é carregada. */
    _embedId(t) {
        const c = t.querySelectorAll('[mad-component]')[0];
        return (c && c.getAttribute('mad-id')) || '';
    },

    /** Retrato da tela embutida em `t`, ou null (não tocada, ou já é outra carga). */
    embedBase(t) {
        const b = t._madEmbedBase;
        return b && b.id === this._embedId(t) ? b.fields : null;
    },

    embedDirty(t) {
        const base = this.embedBase(t);
        return base !== null && this.snapshot(t) !== base;
    },

    /** O formulário é uma barra de filtros (<mad-grid-filters> e afins, busca da listagem)? */
    _isFilter(form) {
        return !!form && /^\s*on(Show|Search)\s*(\(|$)/.test(form.getAttribute('data-mad-submit') || '');
    },

    /**
     * Valor de cada campo com `name` da própria camada: sem os de controle do
     * wire e sem os das telas embutidas nela. Numa tela embutida, também sem
     * os controles e os filtros da listagem.
     */
    snapshot(el) {
        const parts = [];
        const inner = this.embeds(el);
        const isEmbed = !!el.closest && el.closest(this.EMBED) === el;
        // Itens marcados na lista do `multi-add`: as caixas não têm `name`, e a
        // busca tira da tela a que está marcada. Vale o que o editor guarda.
        const item = this.itemFields(el);
        if (item && window.Alpine) {
            try { parts.push('picks=' + (Alpine.$data(item).multiPicks || []).join('|')); } catch (e) { /* sem Alpine */ }
        }
        // Itens do Detail Form: moram no Alpine, sem campo com `name` na tela.
        if (window.Alpine) {
            el.querySelectorAll('[data-mad-df-name]').forEach((d) => {
                if (inner.length && inner.includes(d.closest(this.EMBED))) return;
                try { parts.push('rows:' + d.getAttribute('data-mad-df-name') + '=' + this._rows(Alpine.$data(d))); } catch (e) { /* ainda montando */ }
            });
        }
        el.querySelectorAll('input[name], select[name], textarea[name], [contenteditable="true"]').forEach((f) => {
            const name = f.getAttribute('name') || '';
            if (name.startsWith('__mad') || name === '_token' || name === 'mad_state') return;
            if (inner.length && inner.includes(f.closest(this.EMBED))) return;
            if (isEmbed && (f.closest(this.LIST_UI) || this._isFilter(f.closest('[data-mad-submit]')))) return;
            const type = (f.getAttribute('type') || '').toLowerCase();
            let v;
            if (!name) v = f.innerHTML;
            else if (type === 'hidden' || f.tagName === 'TEXTAREA') v = this._fieldValue(f);
            else if (type === 'checkbox' || type === 'radio') v = f.checked ? 'on:' + f.value : '';
            else if (type === 'file') v = [...(f.files || [])].map((x) => x.name + ':' + x.size).join('|');
            else if (f.multiple && f.options) v = [...f.options].filter((o) => o.selected).map((o) => o.value).join('|');
            else v = f.value;
            parts.push(name + '=' + v);
        });
        return parts.join('\u0001');
    },

    /**
     * Os itens de um Detail Form em texto, para comparar: só o que se grava.
     * Ficam fora as chaves internas (`__id`, `__fmt`…), as colunas de exibição
     * que o servidor resolve depois e o vazio, que o editor troca de null para
     * ''. "10.00" do banco e "10" do editor são o mesmo número.
     */
    _rows(df) {
        const show = df && typeof df._displayCols === 'function' ? df._displayCols() : [];
        const plain = (v) => {
            if (Array.isArray(v)) return v.map(plain);
            if (v && typeof v === 'object') {
                const out = [];
                Object.keys(v).sort().forEach((k) => {
                    if (k.startsWith('__') || show.includes(k)) return;
                    const x = plain(v[k]);
                    if (x !== '' && !(Array.isArray(x) && !x.length)) out.push([k, x]);
                });
                return out;
            }
            if (v === null || v === undefined) return '';
            const t = v === true ? '1' : (v === false ? '0' : String(v));
            return /^-?\d+\.\d+$/.test(t) ? t.replace(/\.?0+$/, '') : t;
        };
        return JSON.stringify(((df && df.rows) || []).map(plain));
    },

    /**
     * Valor de um campo. Número e dinheiro: o que o Alpine guarda (o campo
     * escondido recebe depois). Texto rico: o conteúdo do editor, que arruma o
     * HTML do registro sem ninguém digitar; enquanto é só o arrumado
     * (`_madEditorFirst`), vale o do registro, igual a antes de o editor montar.
     */
    _fieldValue(f) {
        try {
            if (f.tagName === 'TEXTAREA') {
                const ed = window.tinymce && f.id ? window.tinymce.get(f.id) : null;
                const v = ed && ed.initialized ? ed.getContent() : f.value;
                const first = f._madEditorFirst;
                return first && first.html === v ? first.raw : v;
            }
            const box = window.Alpine ? f.closest('[x-data]') : null;
            const ad  = box ? Alpine.$data(box) : null;
            if (ad && 'rawValue' in ad) return String(ad.rawValue);
        } catch (e) { /* sem escopo Alpine ou editor ainda montando */ }
        return f.value;
    },

    /** Os campos do item, quando `el` é a janela de um <mad-detail-form> (fórum #634); senão, null. */
    itemFields(el) {
        const name = (el.getAttribute && el.getAttribute('data-mad-overlay-name')) || '';
        if (!name.startsWith('df_')) return null;
        const f = el.querySelector('[data-df-fields]');
        return f && name === 'df_' + f.getAttribute('data-df-name') ? f : null;
    },

    /** Quem tem alteração em `el`: ele mesmo (retrato em `key`) e as telas embutidas nele. */
    dirtyOwners(el, key) {
        if (!el) return [];
        const own = typeof el[key] === 'string' && this.snapshot(el) !== el[key];
        return (own ? [el] : []).concat(this.embeds(el).filter((t) => this.embedDirty(t)));
    },

    /** Alguma alteração desde o primeiro toque do usuário nesta camada? */
    isDirty(el) {
        return this.dirtyOwners(el, '_madBaseline').length > 0;
    },

    /** Esquece o retrato de `el` e o das telas embutidas nele. */
    forget(el, key) {
        delete el[key];
        this.embeds(el).forEach((t) => { delete t._madEmbedBase; });
    },

    /** Retrato das telas embutidas tocadas, da mais de dentro até `root` (sem ele). */
    touchEmbeds(target, root) {
        let t = target.closest(this.EMBED);
        const inner = t ? this.embeds(root) : [];
        for (; t && inner.includes(t); t = t.parentElement ? t.parentElement.closest(this.EMBED) : null) {
            if (this.embedBase(t) === null) t._madEmbedBase = { id: this._embedId(t), fields: this.snapshot(t) };
        }
    },

    /**
     * Resposta do wire a uma tela embutida, ANTES do redesenho: paginar,
     * ordenar, filtrar ou recarregar troca campos por código. Sem nada
     * alterado nela, o retrato sai e o próximo toque tira outro. Com
     * formulário de gravar só a recarga (pedido sem ação) faz isso: ali, linha
     * que entra ou sai pela ação do usuário é alteração.
     */
    embedAnswered(wrapper, action) {
        const t = wrapper && wrapper.closest ? wrapper.closest(this.EMBED) : null;
        if (!t || !t._madEmbedBase || this.embedDirty(t)) return;
        const editing = [...t.querySelectorAll('[data-mad-submit]')]
            .some((f) => f.closest(this.EMBED) === t && !this._isFilter(f));
        if (!editing || !action) delete t._madEmbedBase;
    },

    /** Camada com `confirm-close` visível e alterada (beforeunload, fw#639). */
    dirtyOpen(doc) {
        return [...(doc || document).querySelectorAll('[data-mad-confirm-close="1"]')]
            .some((el) => this._visible(el) && this.isDirty(el));
    },

    /**
     * O formulário que o "Salvar e fechar" envia (fw#639): o ÚNICO
     * <form data-mad-submit> visível de quem foi alterado, com um botão de envio
     * visível e habilitado (sem ele — tela só de leitura, perfil sem Salvar — a
     * pergunta fica com as duas opções de sempre). null = sem a opção.
     *
     * Quem foi alterado = a camada ou UMA tela embutida nela. Os dois juntos:
     * sem a opção, salvar um fecharia e descartaria o outro.
     */
    saveForm(el) {
        // Janela do item do Detail Form: quem guarda o item é o Adicionar dela,
        // não um formulário. Só as duas opções (fórum #634).
        if (this.itemFields(el)) return null;
        const dirty = this.dirtyOwners(el, '_madBaseline');
        if (dirty.length > 1) return null;
        const owner = dirty[0] || el;
        const inner = this.embeds(owner);
        const mine  = (f) => !inner.length || !inner.includes(f.closest(this.EMBED));
        const forms = [...owner.querySelectorAll('form[data-mad-submit]')]
            .filter((f) => this._visible(f) && mine(f) && !(owner !== el && this._isFilter(f)));
        if (forms.length !== 1) return null;
        const form = forms[0];
        const own  = [...form.querySelectorAll('button[type="submit"], input[type="submit"]')].filter(mine);
        const ext  = form.id ? [...document.querySelectorAll('[form="' + form.id + '"]')] : [];
        const ok   = own.concat(ext).some((b) => !b.disabled && this._visible(b)
            && (b.tagName !== 'BUTTON' || (b.getAttribute('type') || 'submit') === 'submit'));
        return ok ? form : null;
    },

    /**
     * A pergunta de descarte. Promise<true | false | 'alt'>: "Descartar",
     * "Continuar editando" (também Esc e clique fora) e "Salvar e fechar".
     * O foco abre em "Continuar editando" (madConfirm, fw#640): Enter só
     * descarta com o foco no "Descartar". `form` (o de saveForm) põe a 3ª
     * opção; null = só as duas.
     */
    ask(el, form) {
        const msg  = el.getAttribute('data-mad-confirm-close-msg') || madT('discard_confirm', 'Há alterações que não foram salvas. Fechar e descartar o que foi digitado?');
        const yes  = el.getAttribute('data-mad-confirm-close-yes') || madT('discard', 'Descartar');
        const no   = el.getAttribute('data-mad-confirm-close-no') || madT('keep_editing', 'Continuar editando');
        // "Continuar editando" devolve o foco a quem o tinha (madConfirm);
        // se ele sumiu, ao 1º campo do formulário da camada (fw#639b).
        const opts = { danger: true, confirmText: yes, cancelText: no, focusBack: () => this.firstField(el) };
        if (form) opts.altText = madT('save_and_close', 'Salvar e fechar');
        el._madAsking = true;
        const ask = typeof window.madConfirm === 'function'
            ? window.madConfirm(msg, opts)
            : Promise.resolve(window.confirm(msg));
        return Promise.resolve(ask).then((r) => {
            el._madAsking = false;
            return r === 'alt' && form ? 'alt' : !!r && r !== 'alt';
        });
    },

    /** 1º campo visível e habilitado do formulário da camada (senão, da camada), ou null. */
    firstField(el) {
        const sel = 'input:not([type=hidden]):not([type=button]):not([type=submit]):not([disabled]), select:not([disabled]), textarea:not([disabled])';
        const pick = (root) => root ? [...root.querySelectorAll(sel)].find((f) => this._visible(f)) || null : null;
        return pick(el.querySelector('form')) || pick(el);
    },

    /**
     * "Salvar e fechar": envia o formulário pelo caminho do botão de envio
     * (MadWire.submit — obrigatório vazio é barrado e marcado no campo). A
     * resposta que gravou (sem erro de campo nem aviso de erro, e sem outra
     * pergunta do servidor) fecha a camada; com erro ela fica aberta, com os
     * campos marcados. O veredito chega pelo MadLeaveGuard.saved.
     */
    saveAndClose(el, form) {
        if (!form || typeof MadWire === 'undefined' || typeof MadWire.submit !== 'function') return Promise.resolve(false);
        const job = { form, ok: null };
        el._madSaving = job;
        return Promise.resolve(MadWire.submit(form)).catch(() => {}).then(() => {
            if (el._madSaving === job) el._madSaving = null;
            if (job.ok !== true) return false;
            if (this._visible(el)) this.close(el);
            return true;
        });
    },

    /**
     * Fechamento pedido pelo USUÁRIO (Esc, X, clique fora): com
     * `confirm-close` e alteração não salva, pergunta antes de fechar.
     */
    dismiss(el) {
        if (!el) return;
        const ask = el.getAttribute('data-mad-confirm-close') === '1';
        if (ask) this.leaveNumber(el);
        if (!ask || !this.isDirty(el)) { this.close(el); return; }
        if (el._madAsking || el._madSaving) return;   // Esc repetido com a pergunta aberta / salvando
        el._madAsking = true;
        // Depois do despacho do Esc: o madConfirm escuta o Esc no document e o
        // MESMO keydown ainda vai chegar lá — cancelaria a pergunta na hora.
        setTimeout(() => {
            const form = this.saveForm(el);
            this.ask(el, form).then((r) => {
                if (r === 'alt') return this.saveAndClose(el, form);
                if (r) MadOverlayEsc.close(el);
            });
        }, 0);
    },

    /**
     * O número digitado só vale ao sair do campo, e o Esc não sai dele. Sai e
     * volta, como o Adicionar do item faz (fórum #634).
     */
    leaveNumber(el) {
        const f = document.activeElement;
        if (!f || !el.contains(f) || f.tagName !== 'INPUT' || f.getAttribute('name')) return;
        f.blur();
        if (this.isDirty(el)) f.focus({ preventScroll: true });
    },

    /**
     * O clique dentro do editor de texto rico fica no iframe dele: a página só
     * percebe que perdeu o foco para ele. É o primeiro toque também.
     */
    onFrame() {
        const f = document.activeElement;
        // Só o editor: um iframe qualquer (mapa, PDF) não é campo.
        if (!f || f.tagName !== 'IFRAME' || !f.closest('.tox-tinymce')) return;
        MadOverlayEsc.onTouch({ isTrusted: true, target: f });
        if (typeof MadLeaveGuard !== 'undefined') MadLeaveGuard.onTouch({ isTrusted: true, target: f });
    },

    /** Primeiro toque do usuário numa camada com confirm-close: retrato dos campos. */
    onTouch(e) {
        if (!e.isTrusted || !e.target || !e.target.closest) return;
        const el = e.target.closest('[data-mad-overlay]');
        if (!el || el.getAttribute('data-mad-confirm-close') !== '1') return;
        MadOverlayEsc.touchEmbeds(e.target, el);
        if (typeof el._madBaseline === 'string') return;
        el._madBaseline = MadOverlayEsc.snapshot(el);
        // Voltar do navegador e fechar/recarregar a aba (fw#639): liga o gancho
        // do histórico e o beforeunload do MadLeaveGuard (só agora, no toque).
        if (typeof MadLeaveGuard !== 'undefined') MadLeaveGuard._wake();
    },

    /** <mad-drawer>/<mad-modal> reaberto (o DOM fica): retrato novo no próximo toque. */
    onOpen(e) {
        const d = e.detail || {};
        if (d.action !== 'open') return;
        document.querySelectorAll('[data-mad-overlay]').forEach((el) => {
            if ((el.getAttribute('data-mad-overlay-name') || '') !== (d.name || '')) return;
            if (d.from && !d.from.contains(MadOverlayEsc._host(el))) return;
            if (el.getAttribute('data-mad-confirm-close') === '1') MadOverlayEsc.forget(el, '_madBaseline');
            MadOverlayEsc.raise(el);
        });
    },

    /**
     * A janela que abre fica por cima das que já estão abertas. Cada tela em
     * camada sobe 10 no z-index; a gaveta/modal de dentro dela tem o fixo do
     * CSS: sobre a segunda tela empilhada ela abria atrás, e o Esc procurava a
     * camada errada. Só mexe se precisa, e desfaz na abertura seguinte.
     */
    raise(el) {
        if (el._madZ !== undefined) { el.style.zIndex = el._madZ; delete el._madZ; }
        const own = this._z(el);
        let z = own;
        document.querySelectorAll('[data-mad-overlay]').forEach((o) => {
            if (o === el || el.contains(o) || !this._visible(o)) return;
            // Empate: vale quem vem depois no documento.
            const after = !!(o.compareDocumentPosition(el) & 4);
            z = Math.max(z, this._z(o) + (after ? 0 : 1));
        });
        if (z === own) return;
        el._madZ = el.style.zIndex;
        el.style.zIndex = z;
    },

    onKeydown(e) {
        if (e.key !== 'Escape' || e.isComposing || e.defaultPrevented) return;
        const el = MadOverlayEsc.target(e);
        if (!el) return;
        e.preventDefault();
        MadOverlayEsc.dismiss(el);
    },

    bind() {
        if (window.__madOverlayEscBound) return;
        window.__madOverlayEscBound = true;
        // O retrato vem ANTES do Esc (os dois no capture do window, nesta
        // ordem): Esc como primeiro toque compara o retrato com ele mesmo.
        window.addEventListener('keydown', MadOverlayEsc.onTouch, true);
        window.addEventListener('pointerdown', MadOverlayEsc.onTouch, true);
        // Arquivo solto sobre a tela: chega sem tecla nem clique nela.
        window.addEventListener('drop', MadOverlayEsc.onTouch, true);
        window.addEventListener('blur', () => { MadOverlayEsc.onFrame(); setTimeout(MadOverlayEsc.onFrame, 0); });
        window.addEventListener('keydown', MadOverlayEsc.onKeydown, true);
        window.addEventListener('maddrawer', MadOverlayEsc.onOpen);
        window.addEventListener('madmodal', MadOverlayEsc.onOpen);
    },
};
MadOverlayEsc.bind();

// ── Foco preso na gaveta / modal do TOPO (fw#698) ───────────────────────────
// Com a gaveta aberta, o Tab passava do último campo para o menu e o topo da
// casca, atrás da área escura: quem usa teclado ou leitor de tela "sumia" da
// gaveta. Padrão de diálogo modal do WAI-ARIA: Tab no último volta ao
// primeiro, Shift+Tab no primeiro vai ao último, e o foco que está atrás da
// camada (o botão que abriu a gaveta, o <body>) entra nela no próximo Tab.
//
// Bubble no window e respeitando o defaultPrevented: quem já cuida do Tab
// (célula do grid, combo, seletor) decide antes. O que está POR CIMA da camada
// (lista do combo levada para o <body>, aviso) não é puxado de volta. Com um
// diálogo ou confirmação aberto por cima, o foco é dele: a trava não age.
const MadFocusTrap = {
    /** O que tem foco próprio por cima da camada. A lista aberta do combo não entra: ela fica num campo da camada. */
    blockers() {
        return MadOverlayEsc.BLOCKERS.split(',').map((s) => s.trim())
            .filter((s) => s && s !== '.mad-sel-dropdown').join(', ');
    },

    /** Camada que segura o foco agora, ou null. */
    layer(doc) {
        doc = doc || document;
        for (const b of doc.querySelectorAll(this.blockers())) {
            if (MadOverlayEsc._visible(b)) return null;
        }
        return MadOverlayEsc.top(doc);
    },

    /** O Tab para nele? (link, botão, campo, tabindex >= 0…, habilitado e visível) */
    tabbable(el) {
        const tag = (el.tagName || '').toLowerCase();
        const ti  = el.getAttribute('tabindex');
        if (ti !== null && ti !== '' && parseInt(ti, 10) < 0) return false;
        const ce  = el.getAttribute('contenteditable');
        const can = (ti !== null && ti !== '')
            || ((tag === 'a' || tag === 'area') && el.getAttribute('href') !== null)
            || tag === 'button' || tag === 'select' || tag === 'textarea' || tag === 'iframe'
            || (tag === 'input' && (el.getAttribute('type') || '').toLowerCase() !== 'hidden')
            || (ce !== null && ce.toLowerCase() !== 'false');
        if (!can || el.disabled) return false;
        if (el.closest && el.closest('[inert], fieldset[disabled]')) return false;
        return MadOverlayEsc._visible(el);
    },

    /** Paradas do Tab dentro da camada, na ordem do documento. */
    stops(layer) {
        return [...layer.querySelectorAll('*')].filter((el) => this.tabbable(el));
    },

    /** z-index do ramo: o primeiro numérico, de cima para baixo (0 = auto). */
    _branchZ(nodes) {
        for (const n of nodes) {
            const cs = window.getComputedStyle ? window.getComputedStyle(n) : null;
            const z  = parseInt(cs ? cs.zIndex : '', 10);
            if (!isNaN(z)) return z;
        }
        return 0;
    },

    /**
     * `el` (fora da camada) está pintado POR CIMA dela? Compara os ramos a
     * partir do ancestral comum: maior z-index ganha; empate, o que vem depois.
     * O <body> e quem contém a camada ficam atrás.
     */
    above(el, layer) {
        const chain = (n) => { const a = []; for (; n; n = n.parentElement) a.unshift(n); return a; };
        const a = chain(el), b = chain(layer);
        let i = 0;
        while (i < a.length && i < b.length && a[i] === b[i]) i++;
        if (i === 0 || i >= a.length) return false;
        if (i >= b.length) return true;
        const za = this._branchZ(a.slice(i)), zb = this._branchZ(b.slice(i));
        if (za !== zb) return za > zb;
        const kids = [...a[i - 1].children];
        return kids.indexOf(a[i]) > kids.indexOf(b[i]);
    },

    /** O foco está atrás da camada (na casca, no <body>, em lugar nenhum)? */
    behind(el, layer) {
        if (!el) return true;
        if (layer.contains(el)) return false;
        return !this.above(el, layer);
    },

    /** Tab que o navegador ia levar para fora: vai para a outra ponta. */
    onKeydown(e) {
        if (e.key !== 'Tab' || e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || e.isComposing) return;
        const T = MadFocusTrap;
        const layer = T.layer();
        if (!layer) return;
        const active = document.activeElement;
        const stops  = T.stops(layer);
        if (!stops.length) {
            if (T.behind(active, layer) || layer.contains(active)) e.preventDefault();
            return;
        }
        const first = stops[0], last = stops[stops.length - 1];
        let to = null;
        if (T.behind(active, layer)) to = e.shiftKey ? last : first;
        else if (layer.contains(active)) {
            if (!e.shiftKey && active === last) to = first;
            else if (e.shiftKey && active === first) to = last;
        }
        if (to) {
            e.preventDefault();
            to.focus();
            return;
        }
        // Tab que o navegador resolve (grupo de rádio, tabindex > 0, campo
        // dentro de um iframe): se o foco cair atrás da camada, volta (onFocusIn).
        T._tab = { layer, shift: !!e.shiftKey };
        setTimeout(() => { T._tab = null; }, 0);
    },

    onFocusIn(e) {
        const T = MadFocusTrap;
        const tab = T._tab;
        if (!tab || !tab.layer.isConnected || !T.behind(e.target, tab.layer)) return;
        T._tab = null;
        const stops = T.stops(tab.layer);
        if (stops.length) (tab.shift ? stops[stops.length - 1] : stops[0]).focus();
    },

    bind() {
        if (window.__madFocusTrapBound) return;
        window.__madFocusTrapBound = true;
        window.addEventListener('keydown', MadFocusTrap.onKeydown);
        window.addEventListener('focusin', MadFocusTrap.onFocusIn, true);
    },
};
MadFocusTrap.bind();

// ── Aviso ao sair com alteração não salva (fw#632) ──────────────────────────
// Opt-in: `confirm-leave` no <mad-form>, `protected static bool $confirmLeave
// = true;` na tela (vale para a tela inteira) ou a opção global
// `mad.confirm_leave.enabled` (todo <mad-form> com `submit`) marcam o escopo
// com data-mad-confirm-leave="1". Com algo mudado no escopo:
//   - navegação do mad.js que TROCA a tela (menu, links, `navigate=`,
//     Mad.go/navigate/load): o diálogo do confirm-close, com os mesmos
//     textos. "Descartar" segue; "Continuar editando" fica;
//   - voltar/avançar do navegador: a URL volta na hora para a da tela e o
//     diálogo pergunta. "Descartar" refaz o movimento;
//   - fechar ou recarregar a aba: o aviso nativo do navegador (beforeunload).
// "Mudado" é a regra do confirm-close: os campos diferem do retrato tirado no
// PRIMEIRO toque do usuário no escopo. O Salvar que deu certo (resposta sem
// erro de campo) devolve o escopo a "limpo" — e a navegação que vem na mesma
// resposta (o redirect do Após salvar) não pergunta.
// Sem escopo marcado nada disto entra em jogo: o gancho do histórico e o
// beforeunload só se ligam no primeiro toque num escopo.
const MadLeaveGuard = {
    SEL: '[data-mad-confirm-leave="1"]',
    _on: false,        // algum escopo já foi tocado: ganchos ligados
    _here: null,       // { url, state } da entrada do histórico em que a tela está
    _passPop: false,   // o próximo popstate é o "Descartar" de um voltar
    _asking: null,     // pergunta aberta (Promise<boolean>)

    /** Escopos marcados em `root` (ele mesmo incluído). */
    scopes(root) {
        const r = root || document;
        const out = r.querySelectorAll ? [...r.querySelectorAll(this.SEL)] : [];
        if (r.matches && r.matches(this.SEL)) out.unshift(r);
        return out;
    },

    isDirty(el) {
        return MadOverlayEsc.dirtyOwners(el, '_madLeaveBase').length > 0;
    },

    /** Primeiro escopo alterado em `root`, ou null. */
    dirtyIn(root) {
        if (!this._on) return null;
        return this.scopes(root).find((el) => this.isDirty(el)) || null;
    },

    /** O que a navegação de dentro do app troca: a aba ativa ou o #mad_main. */
    contentRoot() {
        if (typeof Mad !== 'undefined' && Mad._tabsOn() && typeof window.MadTabs.activePane === 'function') {
            return window.MadTabs.activePane() || document;
        }
        return (typeof Mad !== 'undefined' && document.querySelector(Mad.contentTarget)) || document;
    },

    /**
     * A navegação pode trocar o conteúdo de `root` (padrão: contentRoot())?
     * null = nada alterado ali, siga já — sem await, a navegação corre como
     * sempre; Promise<boolean> = a resposta do usuário (true = "Descartar").
     */
    check(root) {
        root = root || this.contentRoot();
        const el = this.dirtyIn(root);
        if (!el) return null;
        // Outro clique com a pergunta aberta: fica com a primeira.
        if (this._asking) return this._asking.then(() => false);
        const msg = el.getAttribute('data-mad-confirm-leave-msg') || madT('discard_confirm', 'Há alterações que não foram salvas. Fechar e descartar o que foi digitado?');
        const yes = el.getAttribute('data-mad-confirm-leave-yes') || madT('discard', 'Descartar');
        const no  = el.getAttribute('data-mad-confirm-leave-no') || madT('keep_editing', 'Continuar editando');
        const ask = typeof window.madConfirm === 'function'
            ? window.madConfirm(msg, { danger: true, confirmText: yes, cancelText: no })
            : Promise.resolve(window.confirm(msg));
        this._asking = Promise.resolve(ask).then((ok) => {
            this._asking = null;
            // Descartado: a saída em curso não pergunta de novo (beforeunload).
            if (ok) this.scopes(root).forEach((s) => MadOverlayEsc.forget(s, '_madLeaveBase'));
            return !!ok;
        });
        return this._asking;
    },

    /**
     * Navegação do mad.js (Mad.navigate/load/go) que vai TROCAR a tela em que
     * o usuário está — o #mad_main, ou a aba ativa com as abas ligadas.
     * `opts.tab` com as abas ligadas abre aba nova: a tela fica na dela, nada
     * a perguntar. null = siga já; Promise<boolean> = a resposta.
     */
    beforeNavigate(opts) {
        if (opts && opts.tab && typeof Mad !== 'undefined' && Mad._tabsOn()) return null;
        return this.check();
    },

    /**
     * Voltar/avançar do navegador (handler global de popstate). Só a entrada
     * que o mad.js carrega (state.url) troca a tela; a de uma aba do
     * <mad-dashboard-tabs> não. true = o guarda segurou: a URL voltou para a
     * da tela e a pergunta está aberta.
     */
    onPopstate(e) {
        const dest = e && e.state;
        if (this._passPop) { this._passPop = false; this._note(); return false; }
        // Troca a tela: a entrada do mad.js (state.url) ou a aba de um
        // <mad-dashboard-tabs> que já saiu da tela (Mad._dbTabsGone, fw#633).
        const gone = !!dest && !dest.url && typeof Mad !== 'undefined' && typeof Mad._dbTabsGone === 'function' && Mad._dbTabsGone(dest);
        if (dest && (dest.url || gone) && this._here && this._layerPopstate(dest)) return true;
        if (!dest || !(dest.url || gone) || !this._here || !this.dirtyIn(this.contentRoot())) { this._note(); return false; }
        const here = this._here;
        const fwd  = (dest.madDepth || 0) > ((here.state && here.state.madDepth) || 0);
        const destUrl = location.href;
        const destLoad = dest.url || (location.pathname + location.search);
        try { history.pushState(here.state, '', here.url); } catch (err) { this._note(); return false; }
        Promise.resolve(this.check()).then((ok) => {
            if (!ok) return;
            if (fwd) {
                // O avançar perdeu a entrada da frente no pushState: esta vira ela.
                history.replaceState(dest, '', destUrl);
                Mad.load(destLoad, null, { history: true });
                return;
            }
            this._passPop = true;
            history.back();
        });
        return true;
    },

    /**
     * Voltar/avançar com uma gaveta/modal de `confirm-close` alterada por cima
     * (fw#639): a URL volta na hora para a da tela e a pergunta de descarte
     * abre (sem o "Salvar e fechar": o voltar é para sair). "Continuar
     * editando" fica onde está; "Descartar" fecha a camada e refaz o
     * movimento — passando antes pelo aviso da ficha de baixo, se ela também
     * mudou (confirm-leave). true = segurou.
     */
    _layerPopstate(dest) {
        const el = MadOverlayEsc.top();
        if (!el || el.getAttribute('data-mad-confirm-close') !== '1' || !MadOverlayEsc.isDirty(el)) return false;
        const here = this._here;
        const fwd  = (dest.madDepth || 0) > ((here.state && here.state.madDepth) || 0);
        const destUrl  = location.href;
        const destLoad = dest.url || (location.pathname + location.search);
        try { history.pushState(here.state, '', here.url); } catch (err) { this._note(); return false; }
        if (el._madAsking || el._madSaving) return true;   // voltar repetido com a pergunta aberta
        MadOverlayEsc.ask(el, null).then((ok) => {
            if (!ok) return;
            MadOverlayEsc.close(el);
            return Promise.resolve(this.check()).then((go) => {
                if (go === false) return;
                if (fwd) {
                    history.replaceState(dest, '', destUrl);
                    Mad.load(destLoad, null, { history: true });
                    return;
                }
                this._passPop = true;
                history.back();
            });
        });
        return true;
    },

    onBeforeUnload(e) {
        // Ficha com confirm-leave (fw#632) ou gaveta/modal de confirm-close
        // aberta (fw#639) com alteração não salva.
        if (!MadLeaveGuard.dirtyIn(document) && !MadOverlayEsc.dirtyOpen()) return;
        e.preventDefault();
        e.returnValue = '';
        return '';
    },

    /**
     * Resposta do wire a um pedido do componente (MadWire._requestNow), ANTES
     * de aplicar os ops. Gravou? — envio do formulário (`sourceForm`) ou aviso
     * de sucesso, e nenhum erro de campo nem aviso de erro. Então os escopos
     * do formulário viram "limpos" já (a navegação do mesmo lote não pergunta)
     * e o retrato novo fica para o próximo toque. true = limpou.
     */
    saved(wrapper, sourceForm, ops, action) {
        MadOverlayEsc.embedAnswered(wrapper, action);
        const list = Array.isArray(ops) ? ops : [];
        const notice = (o) => o.op === 'toast' || o.op === 'alert';
        const bad = list.some((o) => o && (
            (o.op === 'addClass' && o.content === 'mad-error') || o.op === 'df_field_error'
            || (notice(o) && /^(error|danger|warning)$/i.test(String(o.type || '')))));
        // Envio de um formulário de gaveta/modal com confirm-close (fw#639):
        // gravou = o que está nela é o salvo (retrato novo no próximo toque —
        // fechar depois não pergunta, recarregar a aba não avisa) e o
        // "Salvar e fechar" pode fechar. Outra pergunta do servidor na
        // resposta (MadMessage::confirm) ainda não é "gravou".
        //
        // Formulário de uma tela embutida (fórum #474): gravou só o que é dela.
        // O digitado na tela em volta continua sem salvar, e ela continua alterada.
        const asks  = list.some((o) => o && o.op === 'script' && /\b(MadDialog\.|madConfirm\(|__mad_question\()/.test(String(o.content || '')));
        const embed = sourceForm && sourceForm.closest ? sourceForm.closest(MadOverlayEsc.EMBED) : null;
        const inside = (el) => !!embed && MadOverlayEsc.embeds(el).includes(embed);
        if (embed && !bad && !asks && !MadOverlayEsc._isFilter(sourceForm)) delete embed._madEmbedBase;
        const layer = sourceForm && sourceForm.closest ? sourceForm.closest('[data-mad-confirm-close="1"]') : null;
        if (layer) {
            const ok = !bad && !asks;
            if (ok && !inside(layer)) delete layer._madBaseline;
            if (layer._madSaving && layer._madSaving.form === sourceForm) layer._madSaving.ok = ok;
        }
        if (!this._on) return false;
        if (bad) return false;
        if (!sourceForm && !list.some((o) => o && notice(o) && String(o.type || '') === 'success')) return false;
        let scopes = [];
        if (sourceForm && sourceForm.closest) {
            for (let el = sourceForm.closest(this.SEL); el && !inside(el); el = el.parentElement ? el.parentElement.closest(this.SEL) : null) scopes.push(el);
        } else if (wrapper) {
            const inner = MadOverlayEsc.embeds(wrapper);
            scopes = this.scopes(wrapper).filter((s) => !inner.includes(s.closest(MadOverlayEsc.EMBED)));
        }
        scopes.forEach((el) => { delete el._madLeaveBase; });
        return scopes.length > 0;
    },

    _note() {
        try { this._here = { url: location.href, state: history.state }; } catch (e) {}
    },

    /** Primeiro toque num escopo: liga o histórico e o beforeunload. */
    _wake() {
        if (this._on) return;
        this._on = true;
        this._note();
        // A entrada em que a tela está, para devolver a URL no voltar: toda
        // troca de URL (Mad, abas, <mad-dashboard-tabs>) passa por aqui.
        ['pushState', 'replaceState'].forEach((fn) => {
            const orig = history[fn];
            if (typeof orig !== 'function' || orig.__madLeave) return;
            const wrapped = function () {
                const r = orig.apply(this, arguments);
                MadLeaveGuard._note();
                return r;
            };
            wrapped.__madLeave = true;
            try { history[fn] = wrapped; } catch (e) {}
        });
        window.addEventListener('beforeunload', MadLeaveGuard.onBeforeUnload);
    },

    /** Primeiro toque do usuário num escopo: retrato dos campos dele. */
    onTouch(e) {
        if (!e.isTrusted || !e.target || !e.target.closest) return;
        let el = e.target.closest(MadLeaveGuard.SEL);
        while (el) {
            MadOverlayEsc.touchEmbeds(e.target, el);
            if (typeof el._madLeaveBase !== 'string') {
                MadLeaveGuard._wake();
                el._madLeaveBase = MadOverlayEsc.snapshot(el);
            }
            el = el.parentElement ? el.parentElement.closest(MadLeaveGuard.SEL) : null;
        }
    },

    bind() {
        if (window.__madLeaveGuardBound) return;
        window.__madLeaveGuardBound = true;
        window.addEventListener('keydown', MadLeaveGuard.onTouch, true);
        window.addEventListener('pointerdown', MadLeaveGuard.onTouch, true);
        window.addEventListener('drop', MadLeaveGuard.onTouch, true);
    },
};
MadLeaveGuard.bind();
window.MadLeaveGuard = MadLeaveGuard;
// ── fim Esc ──

// ── Clique fora fecha a gaveta / modal (só onde é permitido) ─────────────────
// O overlay marca `data-mad-close-on-backdrop="1"` quando o clique na área
// escurecida pode fechar — `<mad-drawer>`/`<mad-modal>` avulsos, por padrão. A
// tela aberta com $wrapper DRAWER/MODAL e o formulário do <mad-detail-form>
// marcam "0": o clique fora fechava o formulário e perdia o que foi digitado.
//
// Fecha só se o botão DESCEU e SUBIU na própria área escura. O `@click.self`
// de antes não distinguia: quem arrasta a seleção do texto de um campo e solta
// fora gera o click no ancestral comum — o overlay — e a gaveta fechava. Com
// um diálogo, confirmação ou dropdown aberto no mousedown, o clique é dele (a
// gaveta fica). Capture no window: decide antes do handler que fecha o
// dropdown no mousedown do document.
const MadOverlayBackdrop = {
    _down: null,   // overlay em que o botão desceu (e podia fechar)
    _up:   null,   // overlay em que o botão subiu, se for o mesmo

    /** O próprio overlay (a área escura) que aceita fechar no clique fora, ou null. */
    _layer(t) {
        if (!t || !t.getAttribute || t.getAttribute('data-mad-overlay') === null) return null;
        return t.getAttribute('data-mad-close-on-backdrop') === '1'
            && t.getAttribute('data-mad-dismissible') !== '0' ? t : null;
    },

    _blocked(doc) {
        for (const b of (doc || document).querySelectorAll(MadOverlayEsc.BLOCKERS)) {
            if (MadOverlayEsc._visible(b)) return true;
        }
        return false;
    },

    onDown(e) {
        const el = (e.button === undefined || e.button === 0) ? MadOverlayBackdrop._layer(e.target) : null;
        MadOverlayBackdrop._down = el && !MadOverlayBackdrop._blocked() ? el : null;
        MadOverlayBackdrop._up = null;
    },

    onUp(e) {
        const down = MadOverlayBackdrop._down;
        MadOverlayBackdrop._up = down && e.target === down ? down : null;
    },

    onClick(e) {
        const el = MadOverlayBackdrop._down;
        const close = !!el && MadOverlayBackdrop._up === el && e.target === el;
        MadOverlayBackdrop._down = MadOverlayBackdrop._up = null;
        if (close) MadOverlayEsc.dismiss(el);
    },

    bind() {
        if (window.__madOverlayBackdropBound) return;
        window.__madOverlayBackdropBound = true;
        window.addEventListener('mousedown', MadOverlayBackdrop.onDown, true);
        window.addEventListener('mouseup', MadOverlayBackdrop.onUp, true);
        window.addEventListener('click', MadOverlayBackdrop.onClick, true);
    },
};
MadOverlayBackdrop.bind();
// ── fim clique fora ──

// ── X flutuante da janela sem título (fórum #319) ───────────────────────────
// `<mad-drawer>`/`<mad-modal>` sem título não têm faixa de cabeçalho: o X (e o
// ? da Ajuda) ficam num grupo absoluto no canto da janela (.mad-overlay-float).
// Quando a primeira coisa da janela é uma Seção com título, o grupo desce até
// a linha do título dela. A conta usa offsetTop (layout), não getBoundingClientRect:
// a transição de abertura escala a janela e o retângulo mediria errado.
const MadOverlayFloat = {
    /** Distância vertical de `el` até o topo de `panel`, ou null se `panel` não é ancestral posicionado. */
    offsetIn(el, panel) {
        let y = 0, n = el;
        while (n && n !== panel) { y += n.offsetTop; n = n.offsetParent; }
        return n === panel ? y : null;
    },

    align(box) {
        const panel = box.parentElement;
        if (!panel || box.offsetParent === null) return;
        box.style.top = '';
        const body = panel.querySelector(':scope > .mad-drawer-body, :scope > .mad-modal-body');
        const sec = body ? body.querySelector('.mad-form-section') : null;
        const title = sec ? sec.querySelector(':scope > .mad-form-section-header .mad-form-section-title') : null;
        if (!title || !title.offsetHeight) return;
        const bodyTop = MadOverlayFloat.offsetIn(body, panel);
        const secTop = MadOverlayFloat.offsetIn(sec, panel);
        const titleTop = MadOverlayFloat.offsetIn(title, panel);
        if (bodyTop === null || secTop === null || titleTop === null) return;
        // Só quando a Seção abre a janela: conteúdo acima dela empurra o topo.
        const pad = parseFloat(getComputedStyle(body).paddingTop) || 0;
        if (secTop - (bodyTop + pad) > 6) return;
        const top = Math.round(titleTop + title.offsetHeight / 2 - box.offsetHeight / 2);
        box.style.top = Math.max(4, top) + 'px';
    },

    alignAll() {
        document.querySelectorAll('[data-mad-overlay-float]').forEach(MadOverlayFloat.align);
    },

    /** Mede depois que o Alpine mostrou a janela e de novo quando a transição termina. */
    schedule() {
        requestAnimationFrame(() => MadOverlayFloat.alignAll());
        setTimeout(() => MadOverlayFloat.alignAll(), 260);
    },

    bind() {
        if (window.__madOverlayFloatBound) return;
        window.__madOverlayFloatBound = true;
        const onOpen = (e) => { if (e.detail && e.detail.action === 'open') MadOverlayFloat.schedule(); };
        window.addEventListener('maddrawer', onOpen);
        window.addEventListener('madmodal', onOpen);
        window.addEventListener('resize', () => MadOverlayFloat.alignAll());
    },
};
window.MadOverlayFloat = MadOverlayFloat;
MadOverlayFloat.bind();
// ── fim X flutuante ──

// ── Modal arrastável (fórum #245) ──────────────────────────────────────────
// `<mad-modal draggable>` e a tela com `protected static bool $draggable = true`
// ($wrapper = MODAL) marcam a janela com data-mad-draggable="1". O cabeçalho
// vira a alça: o usuário move a janela para ver a tela de trás. Botão, link e
// campo do cabeçalho não começam o arraste. A janela não sai da área visível
// (nem quando o navegador encolhe ou o conteúdo cresce) e volta ao centro ao
// reabrir: a posição é só um transform, zerado quando a modal abre. Em tela
// estreita (até 640px, a quebra do CSS de celular) não arrasta.
const MadModalDrag = {
    NARROW: '(max-width: 640px)',
    MARGIN: 8,   // px livres entre a janela e a borda da área visível
    NO_DRAG: 'button, a, input, select, textarea, label, [contenteditable], [role="button"], .mad-no-drag',
    _s: null,    // arraste em curso
    _ro: null,

    _offset(modal) {
        return { x: parseFloat(modal.dataset.madDx || '0') || 0, y: parseFloat(modal.dataset.madDy || '0') || 0 };
    },

    _apply(modal, x, y) {
        modal.dataset.madDx = String(x);
        modal.dataset.madDy = String(y);
        modal.style.transform = (x || y) ? `translate(${x}px, ${y}px)` : '';
    },

    /** Retângulo da janela no centro (sem o deslocamento). */
    _base(modal) {
        const off = MadModalDrag._offset(modal), r = modal.getBoundingClientRect();
        return { left: r.left - off.x, right: r.right - off.x, top: r.top - off.y, bottom: r.bottom - off.y };
    },

    /** Deslocamento que mantém a janela inteira à vista (maior que a tela: fica no centro).
     *  A modal no topo (fórum #493) nasce colada na borda: o lugar dela de
     *  origem continua valendo, sem pular os 8px da margem no 1º arraste. */
    _clamp(base, x, y) {
        const m = MadModalDrag.MARGIN;
        const minX = Math.min(m, base.left) - base.left, maxX = window.innerWidth - m - base.right;
        const minY = Math.min(m, base.top) - base.top, maxY = window.innerHeight - m - base.bottom;
        return {
            x: minX > maxX ? 0 : Math.round(Math.min(maxX, Math.max(minX, x))),
            y: minY > maxY ? 0 : Math.round(Math.min(maxY, Math.max(minY, y))),
        };
    },

    onDown(e) {
        if (e.button !== 0 || e.isPrimary === false || !e.target.closest) return;
        const header = e.target.closest('.mad-modal-header');
        const modal = header && header.parentElement;
        if (!modal || !modal.matches('.mad-modal[data-mad-draggable="1"]')) return;
        if (e.target.closest(MadModalDrag.NO_DRAG) || window.matchMedia(MadModalDrag.NARROW).matches) return;
        const off = MadModalDrag._offset(modal);
        MadModalDrag._s = { modal, header, id: e.pointerId, x0: e.clientX, y0: e.clientY, dx0: off.x, dy0: off.y, base: MadModalDrag._base(modal) };
        try { header.setPointerCapture(e.pointerId); } catch (_) { /* navegador sem captura: segue pelo document */ }
        modal.classList.add('mad-modal--dragging');
        document.documentElement.classList.add('mad-modal-dragging');
    },

    onMove(e) {
        const s = MadModalDrag._s;
        if (!s || e.pointerId !== s.id) return;
        const p = MadModalDrag._clamp(s.base, s.dx0 + e.clientX - s.x0, s.dy0 + e.clientY - s.y0);
        MadModalDrag._apply(s.modal, p.x, p.y);
    },

    onUp(e) {
        const s = MadModalDrag._s;
        if (!s || e.pointerId !== s.id) return;
        MadModalDrag._s = null;
        s.modal.classList.remove('mad-modal--dragging');
        document.documentElement.classList.remove('mad-modal-dragging');
        try { s.header.releasePointerCapture(e.pointerId); } catch (_) { /* já solta */ }
        if (MadModalDrag._ro) MadModalDrag._ro.observe(s.modal);
    },

    /** O navegador encolheu ou a janela cresceu: a janela movida continua inteira à vista. */
    reclamp(modal) {
        const off = MadModalDrag._offset(modal);
        if (!off.x && !off.y) return;
        if (window.matchMedia(MadModalDrag.NARROW).matches) return MadModalDrag._apply(modal, 0, 0);
        const p = MadModalDrag._clamp(MadModalDrag._base(modal), off.x, off.y);
        if (p.x !== off.x || p.y !== off.y) MadModalDrag._apply(modal, p.x, p.y);
    },

    /** Ao abrir, volta ao centro (a <mad-modal name> fica no DOM entre uma abertura e outra). */
    onModal(e) {
        const d = e.detail || {};
        if (d.action !== 'open' || !d.name) return;
        document.querySelectorAll('[data-mad-overlay="modal"]').forEach((ov) => {
            if (ov.getAttribute('data-mad-overlay-name') !== String(d.name)) return;
            const modal = ov.querySelector(':scope > .mad-modal[data-mad-draggable="1"]');
            if (modal) MadModalDrag._apply(modal, 0, 0);
        });
    },

    bind() {
        if (window.__madModalDragBound) return;
        window.__madModalDragBound = true;
        document.addEventListener('pointerdown', MadModalDrag.onDown);
        document.addEventListener('pointermove', MadModalDrag.onMove);
        document.addEventListener('pointerup', MadModalDrag.onUp);
        document.addEventListener('pointercancel', MadModalDrag.onUp);
        window.addEventListener('madmodal', MadModalDrag.onModal);
        window.addEventListener('resize', () => {
            document.querySelectorAll('.mad-modal[data-mad-draggable="1"]').forEach(MadModalDrag.reclamp);
        });
        if (window.ResizeObserver) {
            MadModalDrag._ro = new ResizeObserver((entries) => entries.forEach((en) => MadModalDrag.reclamp(en.target)));
        }
    },
};
MadModalDrag.bind();
window.MadModalDrag = MadModalDrag;
// ── fim modal arrastável ──

// ── Expor Mad em window para acesso de scripts em outros escopos ──────────────
// `const Mad` cria binding global, mas NAO propriedade em window. Scripts que
// usam `window.Mad` (tipo o override de __mad_load_page em <mad-tab-bar>)
// precisam dessa atribuicao explicita.
window.Mad = Mad;
window.MadLoader = MadLoader;
// Registro das classes de JS das telas (`MadApp.NomeDaTela = class …`), ver initScreenJs.
window.MadApp = window.MadApp || {};
// Tela que veio na página inteira (sem injeção): o JS dela liga ao carregar.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => Mad.initScreenJs(document), { once: true });
} else {
    Mad.initScreenJs(document);
}

// Aviso que a página anterior mandou junto de uma navegação completa (o toast
// "Cliente salvo." de Após salvar › Ir para outra página): aparece agora.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => Mad._replayFlash(), { once: true });
} else {
    Mad._replayFlash();
}

// Lápis do combo (allow-edit): acompanha a seleção de qualquer combo de banco,
// inclusive o "carregar só ao buscar" (`lazy-options`).
document.addEventListener('change', (e) => {
    const t = e.target;
    if (t && t.matches && t.matches(Mad._comboEditSelect)) Mad._comboEditVisibility(t);
});

// ── number_format global (ex-builder.js, legado) ──────────────────────────
// Usado por formatters de chart (EChart emite chamadas number_format(...) no
// client). Realocado pra cá pra permitir remover o builder.js legado (jQuery).
window.number_format = function (number, decimals, decPoint, thousandsSep) {
    number = (number + '').replace(/[^0-9+\-Ee.]/g, '');
    var n = !isFinite(+number) ? 0 : +number;
    var prec = !isFinite(+decimals) ? 0 : Math.abs(decimals);
    var sep = (typeof thousandsSep === 'undefined') ? ',' : thousandsSep;
    var dec = (typeof decPoint === 'undefined') ? '.' : decPoint;
    var s = '';
    var toFixedFix = function (n, prec) {
        var k = Math.pow(10, prec);
        return '' + (Math.round(n * k) / k).toFixed(prec);
    };
    s = (prec ? toFixedFix(n, prec) : '' + Math.round(n)).split('.');
    if (s[0].length > 3) {
        s[0] = s[0].replace(/\B(?=(?:\d{3})+(?!\d))/g, sep);
    }
    if ((s[1] || '').length < prec) {
        s[1] = s[1] || '';
        s[1] += new Array(prec - s[1].length + 1).join('0');
    }
    return s.join(dec);
};

// ── Clipboard (copia robusta) ────────────────────────────────────────────────
// navigator.clipboard so existe em CONTEXTO SEGURO (https ou localhost). Em
// http://host (LAN, IP, .local) ele e undefined e `navigator.clipboard.writeText`
// lanca "Cannot read properties of undefined". madCopy() tenta a Clipboard API
// quando disponivel e cai no fallback legado (textarea + execCommand) caso
// contrario. Retorna Promise<boolean> (true = copiou).
window.madCopy = function (text) {
    text = String(text == null ? '' : text);

    var legacy = function () {
        try {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-9999px';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, ta.value.length);
            var ok = document.execCommand('copy');
            document.body.removeChild(ta);
            return !!ok;
        } catch (e) {
            return false;
        }
    };

    if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
        return navigator.clipboard.writeText(text)
            .then(function () { return true; })
            .catch(function () { return legacy(); });
    }
    return Promise.resolve(legacy());
};

// ── Página sem moldura (builder#396) ─────────────────────────────────────────
// `<mad-page-container frameless>` — tela de parede (cozinha, painel de senhas,
// TV): enquanto ESSA tela é a visível, o casco esconde topo, menu e abas
// (`body.mad-frameless`, regras no notch-base.css). O botão "Menu" do casco
// mostra a moldura de novo sem sair da tela (`mad-frameless-peek`); trocar de
// tela ou de aba devolve a moldura.

Mad._syncFrameless = function (scope) {
    const body = document.body;
    if (!body) return;
    let box = scope && scope.querySelector ? scope : null;
    if (!box) {
        const tabs = window.MadTabs;
        box = (tabs && tabs.enabled && typeof tabs.activePane === 'function' && tabs.activePane())
            || document.getElementById('mad_content');
    }
    const on = !!(box && box.querySelector && box.querySelector('[data-mad-frameless]'));
    body.classList.toggle('mad-frameless', on);
    if (!on) body.classList.remove('mad-frameless-peek');
    const btn = document.querySelector('[data-mad-frameless-toggle]');
    if (btn) btn.setAttribute('aria-pressed', body.classList.contains('mad-frameless-peek') ? 'true' : 'false');
};

window.addEventListener('mad:navigated', (e) => Mad._syncFrameless(e.detail && e.detail.el));
window.addEventListener('mad:tab-activated', (e) => Mad._syncFrameless(e.detail && e.detail.pane));

// Antes do navegador usar o link (clique, botão do meio e menu do botão direito).
['click', 'auxclick', 'contextmenu'].forEach((type) => document.addEventListener(type, (e) => {
    const link = e.target.closest && e.target.closest('a[data-mad-href-tpl]');
    if (link) Mad._fillRecordLink(link);
}, true));

document.addEventListener('click', (e) => {
    const btn = e.target.closest && e.target.closest('[data-mad-frameless-toggle]');
    if (!btn) return;
    e.preventDefault();
    const peek = document.body.classList.toggle('mad-frameless-peek');
    btn.setAttribute('aria-pressed', peek ? 'true' : 'false');
});

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => Mad._syncFrameless());
else Mad._syncFrameless();

// ── Navegação via popstate (browser back/forward) ─────────────────────────────

window.addEventListener('popstate', (e) => {
    // Formulário com aviso ao sair alterado (fw#632): o guarda devolve a URL
    // e pergunta; "Descartar" refaz o voltar, que chega aqui de novo.
    if (typeof MadLeaveGuard !== 'undefined' && MadLeaveGuard.onPopstate(e)) return;
    if (e.state?.url) Mad.load(e.state.url, null, { history: true });
    // Aba de um <mad-dashboard-tabs> cuja tela já saiu (foi para outra tela e
    // voltou): carrega a casca na URL da entrada, que traz a aba (fw#633).
    else if (typeof Mad._dbTabsGone === 'function' && Mad._dbTabsGone(e.state)) Mad.load(location.pathname + location.search, null, { history: true });
});

// ── Event listeners globais ───────────────────────────────────────────────────


// Field binding — escuta change, blur e input em elementos com data-mad-action
['change', 'blur', 'input'].forEach(ev => {
    document.addEventListener(ev, Mad._handleFieldAction.bind(Mad), true);
});

// ── Roteamento de links de menu (generator="mad") ─────────────────────────────
// Substitui o interceptor do runtime legado ([generator legado]). Os links
// de menu emitidos por BuilderMenuThemeBuilder usam generator="mad" e sao
// roteados via Mad.load (AJAX → MadTabs/_injectFull), SEM full reload.
//
// Tambem blinda os botoes "switcher" de modulo (menu-target / top-menu-target),
// que usam href="#": o default do browser e cancelado para nao recarregar a
// pagina (a troca de submenu fica a cargo do MadTemplate.js do tema).
(function () {
    var _isAuthUrl = function (url) {
        // Formato legado (?class=Login...) E rota amigavel (/app/login/onLogout).
        // O menu lateral emite href amigavel (rewriteFriendlyHrefs), sem class=,
        // entao a navegacao AJAX injetava o login no #mad_content em vez de sair
        // de fato. Logout/troca-de-unidade PRECISAM de navegacao real.
        return /(^|[?&])class=(Login|Logout|SystemLogin|SystemLogout|SystemChangeUnit|LoginFormMobile|TokenLoginForm|Reset)/.test(url)
            || /\/app\/login(\/|\?|$)/i.test(url)
            || /\/onLogout(\/|\?|$)/i.test(url);
    };
    // Formato de query (?class=): só o casco aberto sabe virar rota amigável.
    var _isDispatcher = function (url) {
        return /[?&]class=/.test(url) || url.indexOf('index.php') >= 0;
    };

    /**
     * Endereço da tela quando ela abre sozinha em outra guia (já com a pasta
     * da instalação), ou '' quando ele só funciona dentro da página: âncora,
     * entrar/sair, `?class=` e `static=1` (devolve um pedaço de tela, sem o
     * casco). Usado também pela cortina da Ajuda (mad-help.js).
     */
    var _standaloneHref = function (href) {
        href = String(href || '').trim();
        if (!href || href.charAt(0) === '#' || /^javascript:/i.test(href)) return '';
        if (_isAuthUrl(href) || _isDispatcher(href) || /[?&]static=1(&|#|$)/.test(href)) return '';
        return Mad._withAppBase(href);
    };
    Mad.standaloneHref = _standaloneHref;

    // Ctrl/Cmd/Shift+clique num link do app (menu, Ajuda, atalhos) vale como
    // num link comum: o navegador abre a tela em outra guia ou janela, e a tela
    // aberta, o grupo do menu e o item marcado ficam como estavam (fórum #584).
    // Na fase de captura, antes de quem trocaria a tela. Onde o endereço só
    // funciona dentro da página, e em link com clique próprio (uma pergunta
    // antes de ir, por exemplo), nada muda.
    var _PLAIN_NAVIGATE = /^\s*(if\s*\(window\.Mad\s*&&\s*Mad\.navigate\)\s*\{\s*)?Mad\.navigate\(this\.getAttribute\('href'\)\);\s*return false;?\s*\}?\s*$/;
    document.addEventListener('click', function (e) {
        if (e.button || !(e.ctrlKey || e.metaKey || e.shiftKey)) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a) return;
        var own = a.getAttribute('onclick');
        if (own ? !_PLAIN_NAVIGATE.test(own) : a.getAttribute('generator') !== 'mad') return;
        var href = _standaloneHref(a.getAttribute('href'));
        if (!href) return;
        a.setAttribute('href', href);
        e.stopImmediatePropagation();
    }, true);

    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a');
        if (!a) return;

        // 1) Link de menu MAD → navegacao AJAX
        if (a.getAttribute('generator') === 'mad') {
            e.preventDefault();
            var href = a.getAttribute('href') || '';
            if (!href || href === '#') return;
            // URLs de auth (logout/troca de unidade) precisam de navegacao real
            if (_isAuthUrl(href)) { window.location.href = href; return; }

            var M = window.Mad;
            if (!M) { window.location.href = href; return; }

            // Rotas amigaveis (/app/grupos) vao via Mad.navigate (fetch
            // X-Mad-Partial + inject). URLs em formato de query (?class=)
            // continuam via Mad.load (MadTabs + reescrita pelo mad-web-routing).
            var isDispatcher = _isDispatcher(href);

            // Link de MENU (rail, submenu, menu superior, mega-menu) → aba nova
            // quando as abas estao ligadas. Fora do menu, generator="mad" segue
            // navegando na tela/aba corrente.
            var fromMenu = !!a.closest('.container-submenu, .container-menu, .notch-topmenu, .notch-megamenu, .builder-menu, [data-mad-tab], [data-mad-nav]')
                || /[?&]mad_open_tab=1(&|$)/.test(href);   // dica legada emitida pelo menu builder
            if (!isDispatcher && typeof M.navigate === 'function') {
                M.navigate(href, null, { tab: fromMenu });
            } else if (typeof M.load === 'function') {
                M.load(href);
            } else {
                window.location.href = href;
            }
            return;
        }

        // 2) Botao switcher de modulo (href="#") → nunca navega
        if (a.hasAttribute('menu-target') || a.hasAttribute('top-menu-target')) {
            var h = a.getAttribute('href');
            if (!h || h === '#') e.preventDefault();
        }
    });
})();

// ── MadShell v1: API da casca por regiões ──────────────────────── [mad-shell:start]
// Contrato público (casca por regiões, contrato v1) para o tema que troca
// partes da casca: gaveta do menu, painel das ações do topo, tela ativa,
// eventos, item ativo, contador e navegação. Marcação reconhecida:
//   [data-mad-nav]            contêiner da navegação do tema (links abrem como
//                             aba, item ativo marcado, gaveta fecha ao escolher)
//   [data-mad-nav-toggle]     botão que abre/fecha a gaveta do menu
//   [data-mad-actions-toggle] botão que abre/fecha o painel das ações do topo
// As chaves de configuração que outros scripts gravam em window.MadShell
// (routingDriver, appBase, blankUrl, language, onClearDOM, onBeforeLoad,
// onAfterLoad) não são tocadas: só as funções abaixo são (re)postas.
(function (w) {
    'use strict';
    var d = w.document;
    if (!d) return;
    var VERSION = 1;
    var listeners = {};
    var current = null;
    var MOBILE = '(max-width: 992px)';

    function emit(ev, detail) {
        (listeners[ev] || []).slice().forEach(function (fn) {
            try { fn(detail); } catch (e) { if (w.console) w.console.error('[MadShell] ' + ev, e); }
        });
    }
    function on(ev, fn) {
        if (typeof fn !== 'function') return function () {};
        (listeners[ev] = listeners[ev] || []).push(fn);
        return function () {
            var l = listeners[ev] || [];
            var i = l.indexOf(fn);
            if (i >= 0) l.splice(i, 1);
        };
    }
    function mobile() {
        try { return !!(w.matchMedia && w.matchMedia(MOBILE).matches); } catch (e) { return false; }
    }
    /** O <body> diz quais regiões o tema trocou nesta página (data-mad-regions). */
    function themed(name) {
        var r = ' ' + ((d.body && d.body.getAttribute('data-mad-regions')) || '') + ' ';
        // Região do tema que deu erro: a padrão está no lugar, e é ela que abre.
        return r.indexOf(' ' + name + ' ') >= 0 && !d.querySelector('[data-mad-region-fallback="' + name + '"]');
    }
    function each(sel, fn) { Array.prototype.forEach.call(d.querySelectorAll(sel), fn); }

    // Gaveta (nav) e painel das ações (actions). Na casca padrão delega ao ☰ e
    // ao ⋮ do Notch, que só existem no celular; com a navigation / topbar-actions
    // do tema, a classe body.mad-nav-open / body.mad-actions-open é do tema.
    function panel(kind) {
        var notchSel = kind === 'nav' ? '.toggle-menu' : '.toggle-top-menu';
        var bodyCls = kind === 'nav' ? 'mad-nav-open' : 'mad-actions-open';
        var toggleSel = kind === 'nav' ? '[data-mad-nav-toggle]' : '[data-mad-actions-toggle]';
        function notch() {
            // A parte que o ☰/⋮ abre é do tema: a raiz da topbar-actions padrão
            // é o próprio painel (.header-track) que o ⋮ mostra.
            if (themed(kind === 'nav' ? 'navigation' : 'topbar-actions')) return null;
            return d.querySelector(notchSel);
        }
        function isOpen() {
            var b = notch();
            if (b) return b.getAttribute('aria-expanded') === 'true';
            return !!d.body && d.body.classList.contains(bodyCls);
        }
        function set(open) {
            open = !!open;
            if (isOpen() === open) return;
            var b = notch();
            if (b) {
                // O ☰/⋮ do Notch só existe abaixo de 992 px; no desktop o menu e
                // as ações já estão à vista e o clique esconderia as ações.
                if (!mobile()) return;
                b.click();
            } else if (d.body) {
                d.body.classList.toggle(bodyCls, open);
            }
            each(toggleSel, function (t) { t.setAttribute('aria-expanded', String(open)); });
            emit(kind, { open: open });
        }
        return {
            open: function () { set(true); },
            close: function () { set(false); },
            toggle: function () { set(!isOpen()); },
            isOpen: isOpen,
        };
    }

    function labelOf(root) {
        var el = root && root.querySelector ? root.querySelector('.mad-page-title, [data-mad-tab-label], h1') : null;
        return el ? String(el.getAttribute('data-mad-tab-label') || el.textContent || '').trim() : '';
    }
    function screen() {
        if (current) return { url: current.url, cls: current.cls, label: current.label };
        var main = d.getElementById('mad_content') || d.getElementById('mad_main');
        return { url: w.location.pathname + w.location.search, cls: null, label: labelOf(main) || d.title || '' };
    }
    function path(u) {
        try {
            var x = new URL(String(u), d.baseURI);
            if (x.origin !== w.location.origin) return null;
            return x.pathname.replace(/\/+$/, '') || '/';
        } catch (e) { return null; }
    }
    function markActive(root) {
        var here = path(screen().url || '');
        var scope = root && root.querySelectorAll ? root : d;
        var navs = scope.matches && scope.matches('[data-mad-nav]') ? [scope] : scope.querySelectorAll('[data-mad-nav]');
        Array.prototype.forEach.call(navs, function (nav) {
            Array.prototype.forEach.call(nav.querySelectorAll('a[href]'), function (a) {
                var hit = here !== null && path(a.getAttribute('href')) === here;
                a.classList.toggle('is-active', hit);
                if (hit) a.setAttribute('aria-current', 'page');
                else if (a.getAttribute('aria-current') === 'page') a.removeAttribute('aria-current');
            });
        });
    }
    function badge(key, value) {
        if (w.Mad && typeof w.Mad.menuBadge === 'function') return w.Mad.menuBadge(key, value);
        // Sem o script do Notch: o mesmo desenho dele (span.mad-menu-badge no item).
        var show = !(value === null || value === undefined || value === false || value === '' || value === 0 || value === '0');
        each('[data-mad-menu-item]', function (el) {
            if (el.getAttribute('data-mad-menu-item') !== String(key)) return;
            var span = el.querySelector(':scope > .mad-menu-badge');
            if (!show) { if (span) span.remove(); return; }
            if (!span) {
                span = d.createElement('span');
                span.className = 'mad-menu-badge';
                span.setAttribute('data-mad-menu-badge', String(key));
                el.appendChild(span);
            }
            span.textContent = String(value);
        });
        var m = {};
        m[key] = show ? String(value) : null;
        emit('badges', m);
    }
    function go(url) {
        if (!url) return;
        var M = w.Mad;
        var dispatcher = /[?&]class=/.test(url) || String(url).indexOf('index.php') >= 0;
        if (M && !dispatcher && typeof M.navigate === 'function') return M.navigate(url, null, { tab: true });
        if (M && typeof M.load === 'function') return M.load(url);
        w.location.href = url;
    }

    var api = {
        version: VERSION,
        nav: panel('nav'),
        actions: panel('actions'),
        screen: screen,
        on: on,
        markActive: markActive,
        badge: badge,
        go: go,
    };
    /** @internal Nomes da API (o teste trava a lista contra as chaves de configuração). */
    var API_KEYS = ['version', 'nav', 'actions', 'screen', 'on', 'markActive', 'badge', 'go'];
    function attach() {
        var s = w.MadShell = w.MadShell || {};
        if (s.version === VERSION && s.go === go) return;
        API_KEYS.forEach(function (k) { s[k] = api[k]; });
    }
    attach();

    function onScreen(detail, root) {
        var dt = detail || {};
        current = {
            url: dt.url || (w.location.pathname + w.location.search),
            cls: dt.cls || null,
            label: dt.label || labelOf(root) || d.title || '',
        };
        markActive();
        emit('navigate', screen());
    }
    w.addEventListener('mad:navigated', function (e) { onScreen(e.detail, e.detail && e.detail.el); });
    w.addEventListener('mad:tab-activated', function (e) { onScreen(e.detail, e.detail && e.detail.pane); });
    w.addEventListener('mad-menu-badges', function (e) { emit('badges', (e && e.detail) || {}); });

    // Auth (sair, trocar unidade) precisa de navegação de verdade — mesma regra
    // do roteador de links do menu, acima.
    var AUTH = /(^|[?&])class=(Login|Logout|SystemLogin|SystemLogout|SystemChangeUnit|LoginFormMobile|TokenLoginForm|Reset)|\/app\/login(\/|\?|$)|\/onLogout(\/|\?|$)/i;
    d.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;
        var btn = t.closest('[data-mad-nav-toggle], [data-mad-actions-toggle]');
        if (btn) {
            e.preventDefault();
            (btn.hasAttribute('data-mad-nav-toggle') ? api.nav : api.actions).toggle();
            return;
        }
        var a = t.closest('[data-mad-nav] a[href]');
        if (!a) return;
        if (mobile()) api.nav.close();
        if (e.defaultPrevented || a.getAttribute('generator') === 'mad') return; // o roteador do menu já cuida
        if (e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var href = a.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#' || a.hasAttribute('download') || a.hasAttribute('data-mad-nav-ignore')) return;
        if ((a.getAttribute('target') || '') !== '' && a.getAttribute('target') !== '_self') return;
        if (path(href) === null || AUTH.test(href)) return;
        e.preventDefault();
        go(href);
    });
    d.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        // Só o que é do tema (classe no <body>); o ☰/⋮ do Notch fecham sozinhos.
        if (d.body && d.body.classList.contains('mad-nav-open')) api.nav.close();
        if (d.body && d.body.classList.contains('mad-actions-open')) api.actions.close();
    });
    // Alguém atribuiu o objeto inteiro (cópia servida antiga): reanexa.
    function boot() { attach(); markActive(); }
    if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', boot, { once: true });
    else boot();
})(window);
// [mad-shell:end]
