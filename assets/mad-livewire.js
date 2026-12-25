/**
 * mad-livewire.js — Sistema de componentes reativos (estilo Livewire).
 *
 * No Blade, o desenvolvedor usa mad:click, mad:model etc.
 * O PHP (MadComponent::_processDirectives) converte para data-mad-* antes
 * de enviar ao browser — sem problemas com parsers HTML e innerHTML do front-end legado.
 *
 * Diretivas (escritas no Blade):
 *   mad:click="metodo"           → chama o método ao clicar
 *   mad:click="metodo(1, 'x')"   → chama com parâmetros literais
 *   mad:click="$set('prop', v)"  → seta prop e re-renderiza (sem método PHP)
 *   mad:click="$set({...})"      → seta várias props de uma vez
 *   mad:click="$refresh"         → envia models atuais e re-renderiza
 *   mad:model="prop"             → sincroniza no próximo action
 *   mad:model.live="prop"        → sincroniza imediatamente (debounced)
 *   mad:submit="metodo"          → chama ao enviar o form
 *   mad:change="metodo"          → chama ao mudar valor (select/input)
 *   mad:loading                  → visível apenas durante requisição
 *   mad:loading.remove           → escondido durante requisição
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

/* ─────────────────────────────────────────────────────────────────────────────
 * MadErrorModal — visualizador de erro de servidor.
 *
 * Antes: um POST do wire (ou qualquer fetch do Mad.*) que voltasse 500 com a
 * página de erro HTML do Laravel caía no ramo "HTML legado" — os scripts
 * rodavam, NADA aparecia na tela e o dev só descobria abrindo o DevTools.
 *
 * Agora: qualquer resposta de erro abre um modal 90vw × 90vh com
 *   • a página de erro renderizada (iframe sandbox, fidelidade total),
 *   • o texto puro extraído (copiável),
 *   • um Markdown pronto pro agente de IA (contexto + exception + trace).
 *
 * API:
 *   MadErrorModal.show({ status, statusText, url, method, body, exception, context })
 *   MadErrorModal.showResponse(res, bodyText, context)  // res = Response do fetch
 *   MadErrorModal.isErrorPage(text)                     // heurística p/ HTML de erro
 *   MadErrorModal.buildMarkdown(info)                   // string markdown
 *   MadErrorModal.close()
 * ────────────────────────────────────────────────────────────────────────── */
(function () {
    'use strict';

    if (window.MadErrorModal) return;

    // Limite do dump de texto no markdown (o agente não precisa de 200 KB).
    const MAX_TEXT = 16000;
    // Chaves de campo que NUNCA vão pro markdown com valor.
    const SECRET_RE = /pass|senha|secret|token|csrf|api[_-]?key|authorization/i;

    let _el   = null;   // backdrop atual
    let _info = null;   // info do erro atual
    let _prevOverflow = '';
    let _back = null;   // foco ao fechar (fw#639c): elemento, ou função que o acha

    // ── CSS (injetado uma vez; usa tokens --mad-* → dark automático) ─────────

    function _injectCss() {
        if (document.getElementById('mad-errm-css')) return;
        const css = `
.mad-errm-backdrop{position:fixed;inset:0;z-index:2147483000;background:rgba(9,9,11,.62);
 display:flex;align-items:center;justify-content:center;
 font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.mad-errm{width:90vw;height:90vh;display:flex;flex-direction:column;overflow:hidden;
 background:var(--mad-bg,#fff);color:var(--mad-text,#18181b);
 border:1px solid var(--mad-border,#e5e7eb);border-radius:12px;
 box-shadow:0 24px 64px rgba(0,0,0,.45)}
.mad-errm-head{display:flex;align-items:flex-start;gap:12px;padding:14px 16px;
 border-bottom:1px solid var(--mad-border,#e5e7eb);background:var(--mad-bg-subtle,#fafafa)}
.mad-errm-badge{flex:none;font:600 12px/1 ui-monospace,SFMono-Regular,Menlo,monospace;
 padding:6px 8px;border-radius:6px;background:#dc2626;color:#fff;letter-spacing:.5px}
.mad-errm-htitle{flex:1;min-width:0}
.mad-errm-type{font-size:15px;font-weight:700;display:block}
.mad-errm-msg{display:block;margin-top:2px;font-size:13px;color:var(--mad-text-muted,#52525b);
 word-break:break-word;max-height:3.2em;overflow:auto}
.mad-errm-x{flex:none;border:0;background:transparent;cursor:pointer;font-size:22px;line-height:1;
 padding:2px 8px;border-radius:6px;color:var(--mad-text-muted,#52525b)}
.mad-errm-x:hover{background:var(--mad-bg-muted,#f4f4f5)}
.mad-errm-sub{padding:8px 16px;font:12px/1.5 ui-monospace,SFMono-Regular,Menlo,monospace;
 color:var(--mad-text-muted,#52525b);border-bottom:1px solid var(--mad-border,#e5e7eb);
 white-space:nowrap;overflow:auto}
.mad-errm-bar{display:flex;align-items:center;gap:6px;padding:8px 12px;flex-wrap:wrap;
 border-bottom:1px solid var(--mad-border,#e5e7eb);background:var(--mad-bg-subtle,#fafafa)}
.mad-errm-bar button{border:1px solid var(--mad-border,#e5e7eb);background:var(--mad-bg,#fff);
 color:var(--mad-text,#18181b);border-radius:7px;padding:6px 11px;font-size:13px;cursor:pointer}
.mad-errm-bar button:hover{background:var(--mad-bg-muted,#f4f4f5)}
.mad-errm-bar button.is-active{background:var(--mad-text,#18181b);color:var(--mad-bg,#fff);
 border-color:var(--mad-text,#18181b)}
.mad-errm-spacer{flex:1}
.mad-errm-bar button.mad-errm-cta{background:#4f46e5;border-color:#4f46e5;color:#fff;font-weight:600}
.mad-errm-bar button.mad-errm-cta:hover{background:#4338ca}
.mad-errm-body{flex:1;min-height:0;position:relative;background:var(--mad-bg,#fff)}
.mad-errm-pane{position:absolute;inset:0;width:100%;height:100%;border:0;margin:0;box-sizing:border-box}
pre.mad-errm-pane,textarea.mad-errm-pane{overflow:auto;padding:14px 16px;white-space:pre-wrap;
 word-break:break-word;font:12px/1.6 ui-monospace,SFMono-Regular,Menlo,monospace;
 background:var(--mad-bg,#fff);color:var(--mad-text,#18181b);resize:none}
textarea.mad-errm-pane{outline:0}
.mad-errm-pane[hidden]{display:none}
.mad-errm-toast{position:absolute;bottom:18px;left:50%;transform:translateX(-50%);
 background:#18181b;color:#fff;padding:8px 14px;border-radius:8px;font-size:13px;
 opacity:0;transition:opacity .18s;pointer-events:none;z-index:5}
.mad-errm-toast.is-on{opacity:1}
@media (max-width:640px){.mad-errm{width:96vw;height:94vh}}
`;
        const style = document.createElement('style');
        style.id = 'mad-errm-css';
        style.textContent = css;
        document.head.appendChild(style);
    }

    // ── Heurística: o corpo é uma página de erro (Laravel/PHP)? ──────────────

    function _isErrorPage(text) {
        if (!text) return false;
        // Erro de tela renderizado pelo framework (MadComponent::_renderError,
        // MadErrorRenderer, MadErrorPage::internal): fragmento SEM <html> que
        // pode chegar com status 200. A marca vem do servidor.
        if (_errorFragmentKind(text)) return true;
        const head = String(text).slice(0, 6000);
        if (!/<!doctype html|<html[\s>]/i.test(head)) {
            // Fatal do PHP com display_errors, sem casco HTML
            return /(Fatal error|Parse error|Uncaught \w*(Error|Exception))/i.test(head);
        }
        return /(Whoops|Server Error|Internal Server Error|Stack trace|Illuminate\\|Exception|Fatal error|Parse error|vendor\/laravel)/i.test(head);
    }

    /** 'overlay' | 'debug' | 'internal' quando o HTML é um erro de tela marcado pelo servidor. */
    function _errorFragmentKind(text) {
        const m = /\bdata-mad-error-page="(overlay|debug|internal)"/.exec(String(text || ''));
        return m ? m[1] : '';
    }

    // ── Extração de dados da página de erro HTML ─────────────────────────────

    function _extractFromHtml(html) {
        const out = { title: '', type: '', message: '', file: '', line: '', text: '' };
        let doc = null;
        try { doc = new DOMParser().parseFromString(String(html), 'text/html'); } catch (e) {}

        if (!doc || !doc.body) {
            out.text = String(html).replace(/<[^>]*>/g, ' ').replace(/\s{2,}/g, ' ').trim();
            return out;
        }

        doc.querySelectorAll('script,style,svg,noscript,link,iframe').forEach(n => n.remove());
        out.title = (doc.title || '').trim();

        // textContent gruda blocos vizinhos ("TypeError" + "vendor/…php:639" viram
        // uma palavra só e nenhum regex casa). Como o doc é destacado (sem layout,
        // sem innerText), quebramos linha na marra nos elementos de bloco.
        const BLOCKS = 'address,article,aside,blockquote,dd,div,dl,dt,fieldset,figcaption,'
                     + 'figure,footer,form,h1,h2,h3,h4,h5,h6,header,hr,li,main,nav,ol,p,pre,'
                     + 'section,table,tbody,tfoot,thead,tr,ul';
        doc.querySelectorAll('br').forEach(br => br.replaceWith(doc.createTextNode('\n')));
        doc.querySelectorAll('td,th').forEach(cell => cell.appendChild(doc.createTextNode('\t')));
        doc.querySelectorAll(BLOCKS).forEach(el => {
            el.insertBefore(doc.createTextNode('\n'), el.firstChild);
            el.appendChild(doc.createTextNode('\n'));
        });

        out.text = (doc.body.textContent || '')
            .replace(/\r/g, '')
            .replace(/[ \t]+\n/g, '\n')
            .replace(/\n{3,}/g, '\n\n')
            .replace(/[ \t]{3,}/g, '  ')
            .trim();

        const mType = out.text.match(/\b([A-Z][A-Za-z0-9_]*(?:Error|Exception))\b/);
        if (mType) out.type = mType[1];

        const mFile = out.text.match(/(?:^|[\s"'(])([\w./\\-]+\.php)[:( ](\d+)/);
        if (mFile) { out.file = mFile[1]; out.line = mFile[2]; }

        // No error page do Laravel o <title> é a própria mensagem.
        if (out.title && !/^(server error|internal server error|whoops|error|erro)$/i.test(out.title)) {
            out.message = out.title;
        } else if (out.type) {
            const after = out.text.split(out.type)[1] || '';
            out.message = after.replace(/^[\s:—-]+/, '').split('\n')[0].slice(0, 400).trim();
        }

        return out;
    }

    // ── Clipboard (com fallback p/ contexto não-seguro) ──────────────────────

    function _copy(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).catch(() => _copyFallback(text));
        }
        return Promise.resolve(_copyFallback(text));
    }

    function _copyFallback(text) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;top:-9999px;opacity:0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        ta.remove();
    }

    // ── Markdown pro agente de IA ────────────────────────────────────────────

    function _fence(body, lang) {
        return '```' + (lang || '') + '\n' + String(body || '').trim() + '\n```';
    }

    function _truncate(text, max) {
        const t = String(text || '');
        if (t.length <= max) return t;
        return t.slice(0, max) + '\n\n… [truncado: ' + (t.length - max) + ' caracteres omitidos]';
    }

    function _buildMarkdown(info) {
        info = info || {};
        const ex     = info.exception || {};
        const ctx    = info.context   || {};
        const parsed = info.parsed    || {};
        const type   = ex.type    || parsed.type    || '';
        const msg    = ex.message || parsed.message || info.statusText || '';
        const file   = ex.file    || parsed.file    || '';
        const line   = ex.line    || parsed.line    || '';
        const L      = [];

        L.push('# Bug — ' + (info.status ? 'HTTP ' + info.status : 'falha de requisição')
               + (type ? ' · ' + type : ''));
        L.push('');
        L.push('_Relatório gerado pelo MAD Framework (MadErrorModal) para um agente de IA._');
        L.push('');

        L.push('## Requisição');
        L.push('- **Endpoint:** `' + (info.method || 'GET') + ' ' + (info.url || '-') + '`');
        L.push('- **Status:** `' + (info.status || 0) + (info.statusText ? ' ' + info.statusText : '') + '`');
        L.push('- **Página aberta:** `' + location.href + '`');
        if (ctx.source)    L.push('- **Origem no front:** `' + ctx.source + '`');
        if (ctx.component) L.push('- **Componente:** `' + ctx.component + '`');
        if (ctx.action)    L.push('- **Ação (mad_action):** `' + ctx.action + '`');
        if (ctx.params && (Array.isArray(ctx.params) ? ctx.params.length : Object.keys(ctx.params || {}).length)) {
            L.push('- **Params:** `' + JSON.stringify(ctx.params) + '`');
        }
        L.push('- **Quando:** `' + new Date().toISOString() + '`');
        L.push('');

        const models = ctx.models || null;
        if (models && Object.keys(models).length) {
            L.push('## Campos enviados (mad_model)');
            L.push('');
            L.push('| campo | valor |');
            L.push('| --- | --- |');
            Object.keys(models).forEach(k => {
                let v = SECRET_RE.test(k) ? '«omitido»' : String(models[k]);
                if (v.length > 160) v = v.slice(0, 160) + '…';
                L.push('| `' + k + '` | ' + v.replace(/\|/g, '\\|').replace(/\n/g, ' ') + ' |');
            });
            L.push('');
        }

        L.push('## Exception');
        L.push('- **Tipo:** `' + (type || 'desconhecido') + '`');
        L.push('- **Mensagem:** ' + (msg || '_(não extraída)_'));
        if (file) L.push('- **Origem:** `' + file + (line ? ':' + line : '') + '`');
        if (ex.php)     L.push('- **PHP:** `' + ex.php + '`');
        if (ex.laravel) L.push('- **Laravel:** `' + ex.laravel + '`');
        if (ex.framework) L.push('- **mad-framework:** `' + ex.framework + '`');
        L.push('');

        if (ex.snippet) {
            L.push('## Trecho do código (origem)');
            L.push(_fence(ex.snippet, 'php'));
            L.push('');
        }

        if (ex.trace && ex.trace.length) {
            L.push('## Stack trace');
            L.push(_fence(ex.trace.join('\n')));
            L.push('');
        }

        const dump = parsed.text || info.body || '';
        if (dump) {
            L.push('## Página de erro (texto extraído)');
            L.push(_fence(_truncate(dump, MAX_TEXT)));
            L.push('');
        }

        L.push('## Tarefa');
        L.push('1. Aponte a causa raiz exata (arquivo:linha) e explique por que quebra neste fluxo.');
        L.push('2. Corrija na origem. Arquivos em `vendor/mad/framework/**` são cópia do pacote:');
        L.push('   a correção definitiva vai em `packages/mad-framework/**` (mesmo caminho relativo).');
        L.push('   Código do app corrige em `app/**`.');
        L.push('3. Cubra o caso com teste (ou explique por que não dá).');
        L.push('4. Liste os arquivos alterados no final.');

        return L.join('\n');
    }

    // ── Modal ────────────────────────────────────────────────────────────────

    function close() {
        if (!_el) return;
        _el.remove();
        _el = null;
        document.body.style.overflow = _prevOverflow;
        document.removeEventListener('keydown', _onKey, true);
        // O foco volta para quem o tinha ao abrir, ou para o botão da ação
        // (fw#639c) — sem isto ficava no <body>. Só se ninguém o levou.
        const back = _back;
        _back = null;
        if (!back) return;
        setTimeout(() => {
            const now = document.activeElement;
            if (now && now !== document.body && now.isConnected) return;
            const t = typeof back === 'function' ? back() : back;
            if (t && t.isConnected && typeof t.focus === 'function' && !t.disabled && t.getClientRects().length) {
                try { t.focus({ preventScroll: true }); } catch (e) {}
            }
        }, 0);
    }

    function _onKey(e) {
        if (e.key === 'Escape') { e.stopPropagation(); close(); }
    }

    function _toast(msg) {
        if (!_el) return;
        const t = _el.querySelector('.mad-errm-toast');
        if (!t) return;
        t.textContent = msg;
        t.classList.add('is-on');
        clearTimeout(t._timer);
        t._timer = setTimeout(() => t.classList.remove('is-on'), 1800);
    }

    function show(info) {
        info = info || {};
        _injectCss();
        close();
        const ae = document.activeElement;
        _back = (ae && ae !== document.body) ? ae
            : (typeof MadDialog !== 'undefined' && typeof MadDialog._focusHome === 'function' ? MadDialog._focusHome : null);

        const html   = info.body || '';
        const parsed = info.parsed || (typeof html === 'string' && html ? _extractFromHtml(html) : {});
        info.parsed  = parsed;
        _info = info;

        const ex    = info.exception || {};
        const type  = ex.type    || parsed.type    || madT('server_error', 'Erro do servidor');
        const msg   = ex.message || parsed.message || info.statusText || '';
        const file  = ex.file    || parsed.file    || '';
        const line  = ex.line    || parsed.line    || '';
        const isHtml = /<!doctype html|<html[\s>]/i.test(String(html).slice(0, 2000));

        const sub = [
            (info.method || 'GET') + ' ' + (info.url || ''),
            file ? file + (line ? ':' + line : '') : '',
            ex.laravel ? 'Laravel ' + ex.laravel : '',
            ex.php ? 'PHP ' + ex.php : '',
        ].filter(Boolean).join('  ·  ');

        const back = document.createElement('div');
        back.className = 'mad-errm-backdrop';
        back.setAttribute('role', 'dialog');
        back.setAttribute('aria-modal', 'true');
        back.innerHTML = `
<div class="mad-errm">
  <div class="mad-errm-head">
    <span class="mad-errm-badge">${info.status || 'ERR'}</span>
    <div class="mad-errm-htitle">
      <span class="mad-errm-type"></span>
      <span class="mad-errm-msg"></span>
    </div>
    <button type="button" class="mad-errm-x" aria-label="Fechar">&times;</button>
  </div>
  <div class="mad-errm-sub"></div>
  <div class="mad-errm-bar">
    <button type="button" data-tab="page"${isHtml ? ' class="is-active"' : ''}>Página do erro</button>
    <button type="button" data-tab="text"${isHtml ? '' : ' class="is-active"'}>Texto</button>
    <button type="button" data-tab="md">Markdown</button>
    <span class="mad-errm-spacer"></span>
    <button type="button" class="mad-errm-cta" data-act="md">Gerar Markdown p/ IA</button>
    <button type="button" data-act="copy">Copiar</button>
    <button type="button" data-act="download">Baixar .md</button>
    <button type="button" data-act="close">Fechar</button>
  </div>
  <div class="mad-errm-body">
    <iframe class="mad-errm-pane" data-pane="page" sandbox="allow-scripts" referrerpolicy="no-referrer"></iframe>
    <pre class="mad-errm-pane" data-pane="text"></pre>
    <textarea class="mad-errm-pane" data-pane="md" spellcheck="false" readonly></textarea>
    <div class="mad-errm-toast"></div>
  </div>
</div>`;

        back.querySelector('.mad-errm-type').textContent = type;
        back.querySelector('.mad-errm-msg').textContent  = msg;
        back.querySelector('.mad-errm-sub').textContent  = sub;
        back.querySelector('[data-pane="text"]').textContent =
            parsed.text || (typeof html === 'string' ? html : '') || _plainDump(info) || '(resposta vazia)';

        const frame = back.querySelector('[data-pane="page"]');
        if (isHtml) {
            frame.setAttribute('srcdoc', html);
        } else {
            // Sem página HTML (payload JSON do wire): a aba "Página do erro"
            // ficaria em branco — some com ela.
            frame.remove();
            const pageTab = back.querySelector('[data-tab="page"]');
            if (pageTab) pageTab.remove();
        }

        function setTab(name) {
            back.querySelectorAll('[data-tab]').forEach(b => {
                b.classList.toggle('is-active', b.dataset.tab === name);
            });
            back.querySelectorAll('.mad-errm-pane').forEach(p => {
                p.hidden = p.dataset.pane !== name;
            });
            if (name === 'md') _ensureMarkdown(back);
        }

        setTab(isHtml ? 'page' : 'text');

        back.addEventListener('click', (e) => {
            if (e.target === back) { close(); return; }
            const tabBtn = e.target.closest('[data-tab]');
            if (tabBtn) { setTab(tabBtn.dataset.tab); return; }
            const act = e.target.closest('[data-act]');
            if (!act) return;
            const kind = act.dataset.act;
            if (kind === 'close') { close(); return; }
            if (kind === 'md') {
                setTab('md');
                _copy(_ensureMarkdown(back)).then(() => _toast(madT('md_copied', 'Markdown copiado — cole no agente de IA')));
                return;
            }
            if (kind === 'copy') {
                const active = back.querySelector('.mad-errm-pane:not([hidden])');
                const pane   = active ? active.dataset.pane : 'text';
                const txt = pane === 'page' ? String(html)
                          : pane === 'md'   ? _ensureMarkdown(back)
                          : (parsed.text || String(html));
                _copy(txt).then(() => _toast('Copiado'));
                return;
            }
            if (kind === 'download') {
                const md   = _ensureMarkdown(back);
                const blob = new Blob([md], { type: 'text/markdown;charset=utf-8' });
                const a    = document.createElement('a');
                a.href     = URL.createObjectURL(blob);
                a.download = 'mad-erro-' + (info.status || 'x') + '-' + Date.now() + '.md';
                document.body.appendChild(a);
                a.click();
                setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 0);
                _toast(madT('md_downloaded', 'Arquivo .md baixado'));
            }
        });

        back.querySelector('.mad-errm-x').addEventListener('click', close);

        document.body.appendChild(back);
        _prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', _onKey, true);
        _el = back;

        try { console.error('[MadErrorModal]', info.status, info.url, type, msg); } catch (e) {}
        return back;
    }

    /** Texto legível do payload JSON (quando não veio página HTML). */
    function _plainDump(info) {
        const ex = (info && info.exception) || null;
        if (!ex) return '';

        const L = [ex.type + ': ' + ex.message];
        if (ex.file)     L.push('em ' + ex.file + (ex.line ? ':' + ex.line : ''));
        if (ex.previous) L.push('anterior: ' + ex.previous);
        if (ex.snippet)  L.push('', ex.snippet);
        if (ex.trace && ex.trace.length) L.push('', 'Stack trace:', ex.trace.join('\n'));
        if (ex.stray_output) L.push('', 'Output capturado:', ex.stray_output);

        return L.join('\n');
    }

    function _ensureMarkdown(root) {
        const ta = root.querySelector('[data-pane="md"]');
        if (!ta) return '';
        if (!ta.value) ta.value = _buildMarkdown(_info);
        return ta.value;
    }

    /**
     * Atalho pra respostas de fetch: MadErrorModal.showResponse(res, text, ctx).
     * `res` pode ser um Response real ou um objeto { status, statusText, url }.
     */
    function showResponse(res, bodyText, context) {
        let exception = null;
        const text = bodyText == null ? '' : String(bodyText);

        // Payload JSON estruturado do handler do wire ({ error, _exception })
        if (text.trimStart().startsWith('{')) {
            try {
                const j = JSON.parse(text);
                if (j && j._exception) exception = j._exception;
                else if (j && j.error)  exception = { type: 'Erro', message: String(j.error) };
            } catch (e) {}
        }

        return show({
            status:     res && res.status ? res.status : 0,
            statusText: (res && res.statusText) || '',
            url:        (res && res.url) || (context && context.url) || '',
            method:     (context && context.method) || 'GET',
            // Com payload estruturado o corpo é o próprio JSON — mostrar o JSON
            // cru não ajuda ninguém; o modal renderiza os campos de `_exception`.
            body:       exception ? '' : text,
            exception:  exception,
            context:    context || {},
        });
    }

    /**
     * Substitui `res.json()` em fetches que esperam JSON do wire.
     *
     * Resolve com o objeto JSON quando a resposta é sã; quando é erro
     * (500/HTML/`_exception`) abre o modal e resolve `null` — o chamador só
     * precisa de um `if (!data) return;`.
     */
    function guardJson(res, context) {
        return res.text().then(function (text) {
            let data = null;
            try { data = JSON.parse(text); } catch (e) {}

            if (data === null || typeof data !== 'object') {
                // Esperava JSON e veio outra coisa (HTML de erro com status 200,
                // corpo vazio, página de outro sistema…). Antes, com status 200,
                // ia só pro console e quem chamou saía calado: a ação "sumia".
                showResponse(
                    (!res.ok || _isErrorPage(text))
                        ? res
                        : { status: res.status, statusText: madT('unexpected_response', 'Resposta inesperada do servidor'), url: res.url },
                    text, context);
                return null;
            }

            if (data._exception) {
                show({
                    status:     res.status,
                    statusText: res.statusText,
                    url:        res.url || (context && context.url) || '',
                    method:     (context && context.method) || 'POST',
                    body:       '',
                    exception:  data._exception,
                    context:    context || {},
                });
                return null;
            }

            return data;
        });
    }

    window.MadErrorModal = {
        show:          show,
        showResponse:  showResponse,
        guardJson:     guardJson,
        close:         close,
        isErrorPage:   _isErrorPage,
        errorFragmentKind: _errorFragmentKind,
        buildMarkdown: _buildMarkdown,
        _extract:      _extractFromHtml,
    };
})();

/**
 * Listas (field-list / detail-form) de um componente, inclusive as que moram
 * num painel teleportado (`<mad-drawer>`/`<mad-modal>` dentro da tela) — ver
 * MadWire.ownedNodes. Sem o MadWire carregado, só o que está no wrapper.
 */
function _madListNodes(wrapper, sel) {
    if (typeof MadWire !== 'undefined' && MadWire && typeof MadWire.ownedNodes === 'function') {
        return MadWire.ownedNodes(wrapper, sel);
    }
    return Array.prototype.slice.call(wrapper.querySelectorAll(sel));
}

/**
 * Coleta dados de todos os mad-field-lists dentro de um wrapper.
 * Lê o Alpine `rows` de cada field-list e serializa como JSON no FormData.
 * Disponível globalmente para uso em mad-livewire.js e mad-ui.js.
 */
/**
 * Coleta dados de todos os mad-detail-forms dentro de um wrapper.
 * Lê o Alpine `rows` de cada detail-form e serializa como JSON no FormData.
 */
function _madCollectDetailForms(wrapper, body) {
    var result = {};
    _madListNodes(wrapper, '[data-mad-df-name]').forEach(function(df) {
        var name = df.getAttribute('data-mad-df-name');
        if (!name) return;
        try {
            var alpineData = (window.Alpine && Alpine.$data) ? Alpine.$data(df) : null;
            if (alpineData && alpineData.rows) {
                result[name] = JSON.parse(JSON.stringify(alpineData.rows));
            }
        } catch(e) {}
    });
    if (Object.keys(result).length > 0) {
        body.append('mad_detail_forms', JSON.stringify(result));
    }
}

/**
 * "Repetir no próximo item" (fórum #564): o Salvar do formulário principal que
 * GRAVOU zera a memória dos detalhes dele — o próximo lançamento começa limpo.
 * Gravou = envio do <form data-mad-submit> sem erro de campo, sem aviso de
 * erro e sem pergunta do servidor na resposta (a mesma leitura do
 * MadLeaveGuard.saved). Detalhe de outro formulário da tela fica como está.
 * Resposta que redesenha o componente recria o detalhe — a memória vai junto.
 */
function _madDfForgetKept(wrapper, sourceForm, ops) {
    if (!wrapper || !sourceForm || !sourceForm.matches || !sourceForm.matches('form[data-mad-submit]')) return;
    if (!window.Alpine || typeof Alpine.$data !== 'function') return;
    var list = Array.isArray(ops) ? ops : [];
    var failed = list.some(function(o) {
        if (!o) return false;
        if ((o.op === 'addClass' && o.content === 'mad-error') || o.op === 'df_field_error') return true;
        if ((o.op === 'toast' || o.op === 'alert') && /^(error|danger|warning)$/i.test(String(o.type || ''))) return true;
        return o.op === 'script' && /\b(MadDialog\.|madConfirm\(|__mad_question\()/.test(String(o.content || ''));
    });
    if (failed) return;
    _madListNodes(wrapper, '[data-mad-df-name]').forEach(function(df) {
        var form = df.closest ? df.closest('form[data-mad-submit]') : null;
        if (form && form !== sourceForm) return;
        try {
            var ad = Alpine.$data(df);
            if (ad && typeof ad._forgetKept === 'function') ad._forgetKept();
        } catch(e) {}
    });
}

function _madCollectFieldLists(wrapper, body) {
    var result = {};
    _madListNodes(wrapper, '[data-mad-fl-name]').forEach(function(fl) {
        var name = fl.getAttribute('data-mad-fl-name');
        if (!name) return;
        // Lista de itens da LINHA de um detalhe (fw#251): os itens vão dentro
        // da linha, em mad_detail_forms — não é uma lista do formulário.
        if (fl.hasAttribute('data-mad-fl-nested')) return;
        try {
            var alpineData = (window.Alpine && Alpine.$data) ? Alpine.$data(fl) : null;
            if (alpineData && alpineData.rows) {
                result[name] = JSON.parse(JSON.stringify(alpineData.rows));
            }
        } catch(e) {}
    });
    if (Object.keys(result).length > 0) {
        body.append('mad_field_lists', JSON.stringify(result));
    }

    // Coleta File objects de campos file/multifile do field-list
    if (window.__madFlFiles) {
        Object.keys(window.__madFlFiles).forEach(function(key) {
            var files = window.__madFlFiles[key];
            if (Array.isArray(files)) {
                for (var i = 0; i < files.length; i++) {
                    body.append('mad_fl_files[' + key + '][' + i + ']', files[i], files[i].name);
                }
            }
        });
    }
}

const MadWire = (() => {

    const CONFIG = { debounceDelay: 300 };

    // ── Utilitários ──────────────────────────────────────────────────────────

    function _debounce(fn, delay) {
        let timer;
        return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), delay); };
    }

    /**
     * <template> de origem do ramo teleportado que contém `el` (ou null).
     *
     * O Alpine, ao processar `x-teleport`, CLONA o conteúdo do template pro
     * alvo (`body`) e deixa `_x_teleportBack` no nó clonado apontando de volta
     * pro <template> — que continua no lugar original do DOM.
     */
    function _teleportOrigin(el) {
        for (let n = el; n; n = n.parentElement) {
            if (n._x_teleportBack) return n._x_teleportBack;
        }
        return null;
    }

    /**
     * `closest(sel)` que ATRAVESSA teleports: quando o ramo clonado acaba sem
     * casar, continua a subida a partir do <template> de origem. Fora de
     * teleport é exatamente `el.closest(sel)`.
     */
    function _closestAcross(el, sel) {
        for (let node = el, hops = 0; node && node.closest && hops < 10; hops++) {
            const hit = node.closest(sel);
            if (hit) return hit;
            const tpl = _teleportOrigin(node);
            if (!tpl) return null;
            node = tpl.parentElement;
        }
        return null;
    }

    /**
     * Raízes DOM de um componente: o wrapper + os ramos que ele TELEPORTOU.
     *
     * `<mad-drawer>` (e com ele o `style="drawer"` de `<mad-grid-filters>`,
     * `<mad-dash-filters>`, kanban e calendário) põe o painel num
     * `<template x-teleport="body">`: o Alpine clona o conteúdo pro <body> e
     * guarda o clone em `template._x_teleport`. O formulário do filtro fica
     * FORA do wrapper — e a coleta, que só olhava o wrapper, mandava o POST sem
     * os campos nem o token `__mad_form`: o grid recarregava sem filtro.
     */
    function _componentRoots(wrapper) {
        const roots = [wrapper];
        if (!wrapper || !wrapper.querySelectorAll) return roots;
        for (let i = 0; i < roots.length; i++) {
            roots[i].querySelectorAll('template[x-teleport], template[data-teleport-template]').forEach(tpl => {
                const clone = tpl._x_teleport;
                if (!clone || !clone.isConnected || roots.includes(clone)) return;
                // Teleport para alvo DENTRO de uma raiz já listada: contaria duas vezes.
                if (roots.some(r => r.contains && r.contains(clone))) return;
                roots.push(clone);
            });
        }
        return roots;
    }

    /**
     * Nós dos ramos teleportados que pertencem a ESTE componente — sem os de
     * componente aninhado (outro wire) e sem os do editor de detail-form /
     * field-list (esses viajam em bucket próprio, ver _collectModelValues).
     */
    function _teleportedNodes(wrapper, sel) {
        const out = [];
        _componentRoots(wrapper).slice(1).forEach(root => {
            root.querySelectorAll(sel).forEach(n => {
                if (_closestAcross(n, '[mad-component]') !== wrapper) return;
                if (_closestAcross(n, '[data-mad-df-name]') || _closestAcross(n, '[data-mad-fl-name]')) return;
                out.push(n);
            });
        });
        return out;
    }

    /** `wrapper.querySelectorAll(sel)` + o que o componente teleportou. */
    function _componentNodes(wrapper, sel) {
        return [...wrapper.querySelectorAll(sel), ..._teleportedNodes(wrapper, sel)];
    }

    /**
     * Listas do componente (`[data-mad-df-name]` / `[data-mad-fl-name]`),
     * inclusive as que moram num painel TELEPORTADO (`<mad-drawer>` /
     * `<mad-modal>` dentro da tela). Diferente do _teleportedNodes, aqui o nó
     * da lista é justamente o que se procura — ele não pode ser filtrado como
     * "editor de detail-form".
     *
     * Sem isso o `wrapper.querySelector` não enxergava o detail-form da gaveta:
     * a resposta do before-add (`df_add`) caía no vazio — a linha não entrava,
     * sem erro — e o salvar mandava o formulário sem as linhas do detalhe.
     */
    function _ownedNodes(wrapper, sel) {
        if (!wrapper || !wrapper.querySelectorAll) return [];
        const out = [...wrapper.querySelectorAll(sel)];
        _componentRoots(wrapper).slice(1).forEach(root => {
            root.querySelectorAll(sel).forEach(n => {
                if (!out.includes(n) && _closestAcross(n, '[mad-component]') === wrapper) out.push(n);
            });
        });
        return out;
    }

    /**
     * O que os campos de Upload Múltiplo põem na página para contar quais
     * anexos ela mostra: o valor cifrado (`__mad_upload_list[campo]`), os
     * mantidos e os identificadores dos novos.
     *
     * Num clique o pedido não é de formulário nenhum, e os outros ocultos do
     * `<form>` com envio ficam de fora (`__mad_file_removed` entre eles). Estes
     * vão, porque o servidor confere pelo valor cifrado de que formulário e de
     * que registro a lista é. Campo sem o valor cifrado não manda nada.
     *
     * O mesmo nome em dois formulários da tela: vai a lista do formulário em
     * que a pessoa clicou; clique fora deles, nenhuma.
     *
     * @returns {Set<HTMLInputElement>}
     */
    function _clickUploadLists(wrapper, clickForm) {
        const formOf = (n) => _closestAcross(n, 'form[data-mad-submit], [data-mad-block-form]');
        const hidden = _componentNodes(wrapper, 'input[type="hidden"][name^="__mad_"]')
            .filter((n) => _closestAcross(n, '[mad-component]') === wrapper);
        const owners = new Map();   // campo => formulários da tela que o têm
        hidden.forEach((n) => {
            const m = /^__mad_upload_list\[([^\]]+)\]$/.exec(n.name);
            if (m && n.value) owners.set(m[1], (owners.get(m[1]) || []).concat(formOf(n)));
        });
        const out = new Set();
        if (!owners.size) return out;
        hidden.forEach((n) => {
            const m = /^__mad_(?:upload_list|existing_files|new_files)\[([^\]]+)\](?:\[\])?$/.exec(n.name);
            const forms = m && owners.get(m[1]);
            if (!forms) return;
            const form = forms.length === 1 ? forms[0] : forms.find((f) => f && f === clickForm);
            if (form && formOf(n) === form) out.add(n);
        });
        return out;
    }

    /** Primeiro nó do componente que casa `sel` (ver _ownedNodes). */
    function _ownedNode(wrapper, sel) {
        return _ownedNodes(wrapper, sel)[0] || null;
    }

    function _getWrapper(el) {
        // Sobe até o [mad-component] dono ATRAVESSANDO teleports: `mode="drawer"`
        // / `mode="modal"` do detail-form (e todo <x-drawer>/<x-modal>) move o
        // sub-form pro <body>, então closest() morre na raiz teleportada e caía
        // no fallback abaixo — que acertava a LISTAGEM atrás do formulário, sem
        // o método do mad:change ("Método não permitido: onChangeX").
        const owner = _closestAcross(el, '[mad-component]');
        if (owner) return owner;

        // Fallback pro componente principal quando o elemento foi portaleado pra
        // fora do wrapper sem rastro de teleport (ex.: #mad-cc-drawer movido pro
        // <body> pelo madCC.boot() via appendChild) — mesmo contrato do Mad.call.
        return document.querySelector('#mad_main [mad-component]')
            || document.querySelector('main [mad-component]')
            || document.querySelector('[mad-component]');
    }

    /**
     * Editor de um <mad-detail-form> que contém `el` — `[data-df-fields]`, nos
     * três modos (inline/modal/drawer). Devolve `{ name, values }` com os campos
     * nomeados do sub-form, ou null quando o elemento não está num detail.
     *
     * Os campos do editor NÃO viajam em `mad_model` (ver _collectModelValues:
     * seriam clobber de campo homônimo do master) — vão neste bucket próprio, e
     * o servidor os expõe em `$this->form` só durante a action.
     */
    function _dfEditScope(el) {
        const box = el.closest('[data-df-fields]');
        if (!box) return null;
        const name = box.getAttribute('data-df-name') || '';
        if (!name) return null;

        const values = {};
        box.querySelectorAll('input[name], select[name], textarea[name]').forEach(inp => {
            const field = inp.getAttribute('name').replace(/\[\]$/, '');
            if (!field || field.startsWith('__')) return;
            if (inp.type === 'checkbox' && !inp.checked) { values[field] = ''; return; }
            if (inp.type === 'radio'    && !inp.checked) return;
            values[field] = inp.value;
        });
        return { name, values };
    }

    /**
     * Hidden do campo mascarado (numeric/money) quando `el` é o input VISÍVEL.
     *
     * Nesses campos o `name` mora no hidden: o visível só mostra a máscara. O
     * valor que vale — cru, com ponto decimal — é o do hidden.
     */
    function _maskedHidden(el) {
        if (el.getAttribute('name')) return null;
        const box = el.closest('.mad-field');
        return box ? box.querySelector('input[type="hidden"][name]') : null;
    }

    /**
     * Divide a lista de argumentos no nível de TOPO: vírgula dentro de string,
     * array, objeto ou parênteses não separa.
     */
    function _splitTopLevelArgs(src) {
        const out = [];
        let depth = 0, quote = '', cur = '';
        for (let i = 0; i < src.length; i++) {
            const c = src[i];
            if (quote) {
                cur += c;
                if (c === '\\') { cur += (src[i + 1] || ''); i++; continue; }
                if (c === quote) quote = '';
                continue;
            }
            if (c === '"' || c === "'") { quote = c; cur += c; continue; }
            if (c === '[' || c === '{' || c === '(') depth++;
            else if (c === ']' || c === '}' || c === ')') depth--;
            else if (c === ',' && depth === 0) { out.push(cur); cur = ''; continue; }
            cur += c;
        }
        out.push(cur);
        return out;
    }

    /**
     * Último fallback do _parseAction: argumento a argumento, e o token que não
     * for JSON válido vale como STRING.
     *
     * Sem isto uma PK de texto — `onDelete(0198f1e2-a4b1-73c2-9f10-...)` — fazia
     * os dois JSON.parse falharem e o parser devolvia `params: []`: o servidor
     * recebia a action SEM o id (ArgumentCountError) e o botão Excluir não
     * excluía nada, calado. Token JSON válido continua passando pelo caminho de
     * cima — este só entra quando o raw já não parseava.
     */
    function _looseArgs(src) {
        return _splitTopLevelArgs(src).map(tok => {
            const t = tok.trim();
            if (t === '') return '';
            try { return JSON.parse(t); } catch { /* não é JSON */ }
            try { return JSON.parse(t.replace(/'/g, '"')); } catch { /* nem com aspas duplas */ }
            // Token nu (UUID, ULID, código): string literal. O dado que o
            // tree-view põe fora de aspas vem com o resto em \uHHHH (um token
            // só, sem vírgula nem parêntese crus): volta ao texto original.
            return t.replace(/^['"]/, '').replace(/['"]$/, '')
                .replace(/\\u([0-9a-fA-F]{4})/g, (_, h) => String.fromCharCode(parseInt(h, 16)));
        });
    }

    function _parseAction(raw) {
        const match = raw.match(/^([\w$]+)\s*\((.+)\)\s*$/s);
        if (!match) return { action: raw.trim(), params: [] };
        let params;
        try {
            // Tenta JSON nativo (aspas duplas)
            params = JSON.parse('[' + match[2] + ']');
        } catch {
            try {
                // Fallback: converte aspas simples → duplas (ex: onSort('campo'))
                const normalized = match[2].replace(/'/g, '"');
                params = JSON.parse('[' + normalized + ']');
            } catch {
                // Último recurso: argumento a argumento, token nu vira string.
                params = _looseArgs(match[2]);
            }
        }
        return { action: match[1].trim(), params };
    }

    /**
     * Detecta chamadas $set no raw do mad:click.
     *
     * Formas suportadas:
     *   $set('prop', valor)                        → seta uma prop
     *   $set({'prop1': valor1, 'prop2': valor2})   → seta várias props
     *
     * Retorna objeto { chave: valor } ou null se não for $set.
     */
    function _parseSet(raw) {
        const match = raw.match(/^\$set\s*\(\s*(.+)\s*\)$/s);
        if (!match) return null;
        try {
            const parsed = JSON.parse('[' + match[1] + ']');

            // $set({'periodo': 'dia', 'categoria': 'todas'})
            if (parsed.length === 1 && typeof parsed[0] === 'object' && !Array.isArray(parsed[0])) {
                return parsed[0];
            }

            // $set('periodo', 'dia')
            if (parsed.length >= 2) {
                return { [String(parsed[0])]: parsed[1] };
            }
        } catch {}
        return null;
    }

    // ── Coleta valores de data-mad-model ─────────────────────────────────────

    function _collectModelValues(wrapper, sourceForm = null) {
        const result = {};
        // _componentNodes: inclui os campos do painel TELEPORTADO (drawer) do
        // componente — os `closest` abaixo atravessam o teleport pelo mesmo motivo.
        _componentNodes(wrapper, '[data-mad-model], [data-mad-model-live]').forEach(el => {
            const prop = (el.dataset.madModel || el.dataset.madModelLive || '').trim();
            if (!prop) return;

            // Skip inputs inside a detail-form/field-list editor. Their values are
            // serialized as rows (mad_detail_forms / mad_field_lists), not as master
            // model values — otherwise the (often empty) inline editor field clobbers
            // a master field that shares the same name (ex.: master e item com "descricao").
            if (_closestAcross(el, '[data-mad-df-name]') || _closestAcross(el, '[data-mad-fl-name]')) return;

            // Campo desabilitado por "Desabilitar quando" (`disabled-when`) não
            // vai no Salvar — é o que a dica do painel e o changelog 5.89
            // prometem, e o servidor trata chave ausente como "não mexer". O
            // `disabled` fixo do HTML não tem voto e continua indo.
            if (_whenDisabled(el)) return;

            // Skip models de MadComponents ANINHADOS (ex.: panes de dashboard
            // injetados dentro de um container): pertencem ao wire do filho,
            // não ao do wrapper que está submetendo.
            if (_closestAcross(el, '[mad-component]') !== wrapper) return;

            // When a sourceForm is provided, skip elements inside OTHER forms
            // (prevents duplicate model names from overwriting each other)
            if (sourceForm) {
                const elForm = _closestAcross(el, 'form[data-mad-submit], [data-mad-block-form]');
                if (elForm && elForm !== sourceForm) return;
            }

            // Checklist: coleta IDs dos checkboxes marcados como JSON array
            // + coleta outros inputs nomeados dentro do checklist (ex: slot columns)
            //
            // As marcas vêm do ESTADO do componente (madChecklist.selection():
            // a lista inteira), não das caixas desenhadas: com a busca
            // preenchida ou o filtro "somente selecionados" ligado, o que está
            // à mostra é só um pedaço da lista, e mandar só ele fazia o Salvar
            // desmarcar tudo o que a busca escondia. As caixas do DOM ficam de
            // reserva para a tela sem Alpine.
            if (el.classList.contains('mad-checklist')) {
                let state = null;
                try {
                    const ad = (window.Alpine && typeof Alpine.$data === 'function') ? Alpine.$data(el) : null;
                    if (ad && typeof ad.selection === 'function') state = ad.selection();
                } catch (e) { /* nó sem escopo Alpine */ }
                const fromDom = !Array.isArray(state);
                const checked = fromDom ? [] : state.map(String);
                const expectedName = prop + '[]';
                el.querySelectorAll('input[type="checkbox"][name]').forEach(cb => {
                    if (cb.name === expectedName) {
                        if (fromDom && cb.checked) checked.push(cb.value);
                    } else if (cb.checked) {
                        // Slot inputs: agrupa por name para envio direto no POST
                        const n = cb.name.replace(/\[\]$/, '');
                        if (!result.__clExtras) result.__clExtras = {};
                        if (!result.__clExtras[n]) result.__clExtras[n] = [];
                        result.__clExtras[n].push(cb.value);
                    }
                });
                result[prop] = JSON.stringify(checked);
                return;
            }

            // Checkbox group: coleta IDs dos checkboxes marcados como JSON array
            if (el.classList.contains('mad-checkbox-group')) {
                const checked = [];
                el.querySelectorAll('input[type="checkbox"]:checked').forEach(cb => {
                    if (cb.value) checked.push(cb.value);
                });
                result[prop] = JSON.stringify(checked);
                return;
            }

            // Lista ordenável: a ordem atual dos itens (o arraste move os nós),
            // como JSON array — o servidor grava por vírgula, como a família
            // da seleção múltipla. Antes ela nem ia no Salvar (fw#236).
            if (el.hasAttribute && el.hasAttribute('data-mad-sort-list')) {
                const order = [];
                el.querySelectorAll('input[type="hidden"]').forEach(inp => {
                    if (inp.name === prop + '[]') order.push(inp.value);
                });
                result[prop] = JSON.stringify(order);
                return;
            }

            // Radio group: coleta o valor do radio marcado
            if (el.dataset.madRadioGroup) {
                const checked = el.querySelector('input[type="radio"]:checked');
                result[prop] = checked ? checked.value : '';
                return;
            }

            // Multi-select: coleta todos os valores selecionados como JSON array.
            // O <select> nativo é a fonte da verdade (o MAD Select escreve sempre
            // nele), então lemos selectedOptions direto — sem modelo paralelo.
            if (el.tagName === 'SELECT' && el.multiple) {
                const selected = [];
                for (const opt of el.selectedOptions) {
                    if (opt.value) selected.push(opt.value);
                }
                result[prop] = JSON.stringify(selected);
                return;
            }

            // Campo com máscara escondido por condição devolve o valor que veio
            // do servidor quando só a formatação mudou (fórum #402, mad-ui.js).
            result[prop] = el.type === 'checkbox' ? (el.checked ? '1' : '0')
                : (typeof window._madMaskSendValue === 'function' ? window._madMaskSendValue(el) : el.value);
        });
        return result;
    }

    // Voto de disabled-when (x-mad-when:disabled, mad-ui.js) no controle — ou,
    // num grupo (rádio, checkbox, checklist), no primeiro controle de dentro.
    // Mesmo critério de _madWhen.disabledByWhen; repetido aqui para a coleta
    // não depender da ordem em que os scripts carregam.
    function _whenDisabled(el) {
        const voted = (c) => !!(c && c._madWhen && c._madWhen.disabled && c._madWhen.disabled.enforcing);
        if (voted(el)) return true;
        if (el.matches && el.matches('input, select, textarea')) return false;
        return voted(el.querySelector ? el.querySelector('input, select, textarea') : null);
    }

    // ── Executa scripts contidos em HTML (ex: erros do código legado) ─────────────

    function _execHtmlScripts(html) {
        const div = document.createElement('div');
        div.innerHTML = html;
        div.querySelectorAll('script').forEach(src => {
            const s = document.createElement('script');
            s.textContent = src.textContent;
            document.body.appendChild(s).remove();
        });
    }

    // ── Erro de servidor (500 / página HTML do Laravel) ──────────────────────

    function _madErrorPage(text) {
        return !!(window.MadErrorModal && window.MadErrorModal.isErrorPage(text));
    }

    /** Contexto do componente pro relatório de erro (MadErrorModal). */
    function _errContext(wrapper, action, params, models) {
        return {
            source:    'MadWire',
            method:    'POST',
            component: wrapper ? (wrapper.getAttribute('mad-component') || '') : '',
            action:    action || '',
            params:    params || [],
            models:    models || {},
        };
    }

    // ── Ops de lista (field-list / detail-form) ──────────────────────────────

    // Lista de itens que a op nomeia (`list`) dentro do componente; sem
    // `list` (ou sem achar), o componente inteiro — como o setItems sempre fez.
    function _flScope(op, wrapper) {
        if (!op.list) return wrapper;
        const name = String(op.list).replace(/"/g, '');
        return wrapper.querySelector('[data-mad-fl-name="' + name + '"]') || wrapper;
    }

    /**
     * fl_rows, fl_drop, df_add, df_delete, df_display e df_field_error — implementação
     * ÚNICA para os dois caminhos da resposta: o parcial (aqui no _requestNow)
     * e o redesenho completo (Mad.applyOps, em mad.js, depois do morph).
     *
     * Antes só o parcial os conhecia. Quando a ação do `before-add` mexia numa
     * prop array/objeto, o servidor redesenhava o componente inteiro; o df_add
     * ia para o Mad.applyOps, que não sabia o que era — a linha não entrava e
     * nada avisava.
     *
     * Devolve true quando o op é de lista (tratado aqui), false nos demais.
     */
    function _applyListOp(op, wrapper) {
        if (op.op === 'fl_rows') {
            // Substitui todas as rows de um field-list ou detail-form via Alpine
            const fl = _ownedNode(wrapper, `[data-mad-fl-name="${op.target}"]`)
                    || _ownedNode(wrapper, `[data-mad-df-name="${op.target}"]`);
            if (fl && window.Alpine) {
                try {
                    const ad = Alpine.$data(fl);
                    if (ad) {
                        let rows = op.rows || [];
                        // Field-list: as células de dinheiro / número / desconto /
                        // arquivo guardam o OBJETO da linha do momento em que nasceram.
                        // Linha que volta do servidor com o MESMO __id é reaproveitada
                        // pelo x-for (mesma chave) e a célula fica presa ao objeto
                        // antigo: mostrava o valor velho e o que se digitava ia para
                        // uma linha que já não estava na lista (sumia no salvar).
                        // Chave nova = a linha renasce com as células ligadas a ela.
                        if (fl.hasAttribute('data-mad-fl-name')) {
                            const atuais = new Set((ad.rows || []).map(r => r && r.__id));
                            rows = rows.map(r => (r && atuais.has(r.__id))
                                ? { ...r, __id: Date.now().toString(36) + Math.random().toString(36).slice(2) }
                                : r);
                        } else if (typeof ad._forgetKept === 'function') {
                            // Detail Form: o servidor trocou as linhas (outro
                            // registro aberto, recarga depois do Salvar) — o
                            // "Repetir no próximo item" recomeça (fórum #564).
                            ad._forgetKept();
                        }
                        ad.rows = rows;
                    }
                } catch(e) { console.error('[MadWire] fl_rows error:', e); }
            }
        } else if (op.op === 'fl_drop') {
            // Tira da Lista de itens / Detail Form as linhas que o Salvar não
            // regravou porque outra aba (ou outra pessoa) já as tinha removido.
            // Casadas por __id. Sem isto a linha ficava na tela até o F5, e cada
            // Salvar repetia o aviso "Itens já removidos".
            const el = _ownedNode(wrapper, `[data-mad-fl-name="${op.target}"]`)
                    || _ownedNode(wrapper, `[data-mad-df-name="${op.target}"]`);
            if (el && window.Alpine) {
                try {
                    const ad  = Alpine.$data(el);
                    const ids = new Set((op.ids || []).map(String));
                    if (ad && Array.isArray(ad.rows) && ids.size) {
                        // Detail Form: a linha aberta no editor é seguida pelo __id.
                        const hasEdit   = typeof ad.editIndex === 'number' && ad.editIndex >= 0;
                        const editingId = hasEdit && ad.rows[ad.editIndex] ? ad.rows[ad.editIndex].__id : null;
                        ad.rows = ad.rows.filter(r => !(r && ids.has(String(r.__id))));
                        if (hasEdit) {
                            const at = ad.rows.findIndex(r => r && r.__id === editingId);
                            if (at >= 0) ad.editIndex = at;
                            else if (typeof ad._resetForm === 'function') ad._resetForm();
                        }
                    }
                } catch(e) { console.error('[MadWire] fl_drop error:', e); }
            }
        } else if (op.op === 'df_add') {
            // Insere/atualiza uma row no detail-form (resposta do before-add)
            const df = _ownedNode(wrapper, `[data-mad-df-name="${op.target}"]`);
            if (!df) {
                console.warn('[MadWire] df_add: detail-form "' + op.target + '" não encontrado no componente — a linha não foi inserida.');
            } else if (window.Alpine) {
                try {
                    const ad = Alpine.$data(df);
                    if (ad) {
                        const row = { ...op.row };
                        let slot;
                        if (op.editIndex >= 0 && op.editIndex < ad.rows.length) {
                            row.__id = ad.rows[op.editIndex].__id;
                            ad.rows[op.editIndex] = row;
                            slot = ad.rows[op.editIndex];
                        } else {
                            row.__id = row.__id || (Date.now().toString(36) + Math.random().toString(36).slice(2));
                            ad.rows.push(row);
                            slot = ad.rows[ad.rows.length - 1];
                            // "Repetir no próximo item" (fórum #564): só a linha
                            // INCLUÍDA e aceita pelo servidor vira a memória.
                            if (typeof ad._rememberKept === 'function') ad._rememberKept(row);
                            // Lista com altura (fórum #565): mostra a linha nova.
                            if (typeof ad._revealAddedRow === 'function') ad._revealAddedRow();
                        }
                        // Coluna de outra tabela (`{produto_id->nome}`) e template
                        // composto: o "Adicionar" sem before-add pede ao servidor
                        // (op `df_display`); com before-add a linha entrava por aqui
                        // e a célula ficava VAZIA até salvar — e com o produto
                        // antigo na edição que troca a FK. Mesmo pedido, no
                        // elemento do array (o proxy reativo), não no literal. O
                        // MadWire.call vai para a fila do componente: sai depois
                        // que esta resposta termina de ser aplicada.
                        if (typeof ad._resolveDisplay === 'function') ad._resolveDisplay(slot);
                        ad._resetForm();
                        ad._closeFormOverlay();
                        if (typeof _madLucide === 'function') _madLucide();
                    }
                } catch(e) { console.error('[MadWire] df_add error:', e); }
            }
        } else if (op.op === 'df_add_many') {
            // Vários itens de uma vez (`multi-add` com before-add, fórum #593):
            // as linhas aceitas entram juntas; com `refused`, nenhuma entra e o
            // aviso diz qual item foi recusado.
            const df = _ownedNode(wrapper, `[data-mad-df-name="${op.target}"]`);
            if (!df) {
                console.warn('[MadWire] df_add_many: detail-form "' + op.target + '" não encontrado no componente — as linhas não foram inseridas.');
            } else if (window.Alpine) {
                try {
                    const ad = Alpine.$data(df);
                    if (ad && typeof ad._multiApply === 'function') {
                        ad._multiApply(Array.isArray(op.rows) ? op.rows : [], op.refused);
                        if (typeof _madLucide === 'function') _madLucide();
                    }
                } catch(e) { console.error('[MadWire] df_add_many error:', e); }
            }
        } else if (op.op === 'df_delete') {
            // Remove uma row do detail-form (resposta do before-delete)
            const df = _ownedNode(wrapper, `[data-mad-df-name="${op.target}"]`);
            if (!df) {
                console.warn('[MadWire] df_delete: detail-form "' + op.target + '" não encontrado no componente.');
            } else if (window.Alpine) {
                try {
                    const ad = Alpine.$data(df);
                    if (ad && op.index >= 0 && op.index < ad.rows.length) {
                        ad.rows.splice(op.index, 1);
                        if (ad.editIndex === op.index) ad._resetForm();
                        else if (ad.editIndex > op.index) ad.editIndex--;
                    }
                } catch(e) { console.error('[MadWire] df_delete error:', e); }
            }
        } else if (op.op === 'df_display') {
            // Preenche as colunas de APRESENTAÇÃO de uma row já
            // inserida — caminho de relacionamento ({produto->nome})
            // e template composto, que só o servidor resolve.
            // Casado por __id, não por índice: o usuário pode ter
            // mexido na lista durante o round-trip.
            const df = _ownedNode(wrapper, `[data-mad-df-name="${op.target}"]`);
            if (df && window.Alpine) {
                try {
                    const ad = Alpine.$data(df);
                    const r  = ad && Array.isArray(ad.rows)
                        ? ad.rows.find(x => x && x.__id === op.rowId)
                        : null;
                    if (r) {
                        const vals = op.values || {};
                        Object.keys(vals).forEach(k => { r[k] = vals[k]; });
                    }
                } catch(e) { console.error('[MadWire] df_display error:', e); }
            }
        } else if (op.op === 'df_field_error') {
            // Erro de campo scoped ao detail-form (não afeta campos master com mesmo name).
            // mode=drawer: o sub-form é teleportado pro body (x-teleport do <x-drawer>)
            // e sai de dentro de [data-mad-df-name] — o fallback global por
            // [data-df-fields][data-df-name] acha o container teleportado
            // (mesma estratégia do _getFieldsContainer no madDetailForm).
            const df = _ownedNode(wrapper, `[data-mad-df-name="${op.target}"]`);
            if (df) {
                const scope = df.querySelector('[data-df-fields]')
                    || document.querySelector(`[data-df-fields][data-df-name="${op.target}"]`)
                    || df;
                const errEl = scope.querySelector(`[data-field-error="${op.field}"]`);
                if (errEl) { errEl.innerHTML = op.message; errEl.classList.add('mad-error'); }
                const inp = scope.querySelector(`#${op.field}`) || scope.querySelector(`[name="${op.field}"]`);
                if (inp) inp.classList.add('mad-input-error');
            }
        } else {
            return false;
        }
        return true;
    }

    /**
     * Ops de uma resposta PARCIAL do wire, no escopo do componente: `bind` (os
     * <span> do @madBind e as props do @madWire), ops de lista, `fl_combo`,
     * `close_overlay`; o resto vai pro Mad.applyOps com o componente de escopo.
     *
     * Usado pelo _requestNow e — via MadWire.applyOps — pelos POSTs que o
     * mad-ui.js faz direto (eventos on-add / on-remove / on-totalize e cascata
     * do <mad-field-list>). Antes esses mandavam tudo para o Mad.applyOps, que
     * não conhece `bind`: o resumo de um on-totalize (@madBind) não mudava.
     */
    function _applyWireOps(ops, wrapper, componentId = '', flRow = null) {
        const data = { id: componentId || (wrapper && wrapper.getAttribute ? wrapper.getAttribute('mad-id') : '') };
        // As ops vão uma a uma para o Mad.applyOps: o lote inteiro (toast +
        // redirect do Após salvar) só é visto aqui.
        if (typeof Mad !== 'undefined' && Mad._flashBeforeLeaving) Mad._flashBeforeLeaving(ops);
        // Erro de validação (fórum #399): as marcas dos campos e o aviso chegam
        // em pedaços separados ao Mad.applyOps. Sem saber que a resposta
        // marcou campo, o aviso não nomeava nenhum ("Corrija os erros antes de
        // continuar.") e cada pedaço tentava levar ao campo por conta própria.
        // Vai o `marked` da resposta inteira; levar ao 1º campo, uma vez, no fim.
        const marked = (ops || []).some(o => o && o.op === 'addClass' && o.content === 'mad-error');
        const applied = [];
        // Gravou e fechou a camada (toast de sucesso + close_overlay) sem dizer à
        // tela de trás o que mudou: as listagens por trás relêem, como no
        // Mad.applyOps (fw#519). O lote inteiro só é visto aqui — o Salvar comum
        // responde parcial e nunca relia (fórum #591). Lido antes de fechar: o
        // fechamento tira este componente do DOM.
        const gridsBehind = (typeof Mad !== 'undefined' && Mad && typeof Mad._gridsBehindToRefresh === 'function')
            ? Mad._gridsBehindToRefresh(ops || [], wrapper) : [];
        (ops || []).forEach(op => {
            if (op.op === 'bind') {
                // Atualiza só o span gerado por @madBind('prop')
                _componentNodes(wrapper, `[data-mad-bind="${op.prop}"]`).forEach(el => {
                    el.innerHTML = op.content;
                });
                // Tambem atualiza Alpine state em qualquer [x-data] do wrapper
                // que contenha a prop (gerado por @madWire).
                if (window.Alpine) {
                    const _coerce = (cur, next) => {
                        if (typeof cur === 'number') {
                            const n = Number(next);
                            return Number.isNaN(n) ? next : n;
                        }
                        if (typeof cur === 'boolean') {
                            return next === true || next === 'true' || next === '1' || next === 1;
                        }
                        return next;
                    };
                    const _patch = (el) => {
                        try {
                            const ad = Alpine.$data(el);
                            if (ad && Object.prototype.hasOwnProperty.call(ad, op.prop)) {
                                ad[op.prop] = _coerce(ad[op.prop], op.content);
                            }
                        } catch (e) { /* el sem Alpine scope */ }
                    };
                    _patch(wrapper);
                    wrapper.querySelectorAll('[x-data]').forEach(_patch);
                }
            } else if (_applyListOp(op, wrapper)) {
                // fl_rows / df_add / df_delete / df_display / df_field_error
                // — tratados em _applyListOp (mesmo código do redesenho completo).
            } else if (op.op === 'fl_combo') {
                // setItems('campo[]') — aplica em TODAS as rows dos field-lists
                // (`list`: só na lista daquele nome; `keep`: as linhas ficam
                // com o valor que têm — coluna com :filters, fw#378).
                if (typeof _madFlApplyComboAll === 'function') {
                    _madFlApplyComboAll(_flScope(op, wrapper), op.target, op.options, op.keep);
                }
            } else if (op.op === 'fl_val' && flRow) {
                // `$this->form->set('col[]', v)` numa ação da Lista de itens
                // (<mad-field-list-action>): vale na linha onde ela foi clicada.
                if (flRow.isConnected && typeof _madFlApplyVal === 'function') {
                    _madFlApplyVal(flRow, op.target, op.content);
                }
            } else if (op.op === 'fl_dep_token') {
                if (typeof _madFlSetDepToken === 'function') {
                    _madFlSetDepToken(_flScope(op, wrapper), op.target, op.token);
                }
            } else if (op.op === 'close_overlay') {
                // Componente anexado à linha da grid (row-attach):
                // "fechar" = remover a <tr> de attach, não há drawer.
                const attachTr = wrapper.closest && wrapper.closest('tr.mad-dg-attach-row');
                if (attachTr) {
                    if (typeof Mad !== 'undefined' && Mad.rowDetach) Mad.rowDetach(attachTr);
                    else attachTr.remove();
                } else {
                    const evName = op.type === 'modal' ? 'madmodal' : 'maddrawer';
                    window.dispatchEvent(new CustomEvent(evName, {
                        detail: { name: data.id, action: 'close' }
                    }));
                }
            } else if (typeof Mad !== 'undefined' && Mad.applyOps) {
                // Escopo = este componente: erro de campo e set() acham o
                // campo DELE antes de um homônimo da página (ver _opTarget).
                applied.push(Promise.resolve(Mad.applyOps([op], wrapper, { marked, reveal: false })).catch((e) => { console.error('[MadWire] ops error:', e); }));
            }
        });
        if (marked && applied.length && typeof Mad !== 'undefined' && typeof Mad._madRevealFirstError === 'function') {
            Promise.all(applied).then(() => {
                try { Mad._madRevealFirstError(wrapper); } catch (e) { console.warn('[MadWire] reveal error', e); }
            });
        }
        if (gridsBehind.length) {
            Promise.all(applied).then(() => gridsBehind.forEach((el) => {
                if (el.isConnected === false) return;
                try { _refreshBehind(el); } catch (e) { console.error('[MadWire] grade atrás da camada:', e); }
            }));
        }
    }

    // ── Releitura da tela de trás (fórum #519) ───────────────────────────────

    // Tem o que a pessoa preenche? Fora da conta: os filtros da listagem e os
    // controles da própria grade. O formulário aberto NUMA LINHA dela conta: é
    // outro componente.
    const _FILL_SEL = 'form[data-mad-submit], [data-mad-block-form], [data-mad-df-name], [data-mad-fl-name], [data-mad-model]';
    // `onReload` é o Buscar do filtro escrito na tela da listagem (MadDataGrid),
    // mas nada impede um cadastro de usar o nome. Com Detail Form, lista de
    // campos ou arquivo dentro, é cadastro; nos demais, a tela só é redesenhada
    // se ninguém mexeu nela com o pedido no ar (`opts.typed`).
    function _isReloadForm(form) {
        return !!form && /^\s*onReload\s*(\(|$)/.test(form.getAttribute('data-mad-submit') || '')
            && !form.querySelector('[data-mad-df-name], [data-mad-fl-name], input[type="file"]');
    }
    function _isFilterForm(form) { return MadOverlayEsc._isFilter(form) || _isReloadForm(form); }
    function _hasFillable(el) {
        return Array.from(el.querySelectorAll(_FILL_SEL)).some(n => {
            const grid = n.closest('.mad-dg-wrap');
            return !_isFilterForm(n.closest('form[data-mad-submit]'))
                && !(_isDataGrid(grid) && grid.closest('[mad-component]') === n.closest('[mad-component]'));
        });
    }
    // `.mad-dg-wrap` de listagem — a tabela do Detail Form usa a mesma classe.
    function _isDataGrid(wrap) { return !!wrap && !wrap.closest('[data-mad-df-name]'); }

    /**
     * Uma camada gravou e fechou por cima de `el` (Mad._gridsBehindToRefresh).
     *
     * Tela só de listagem: relê inteira, como sempre. Tela com formulário: relê
     * SÓ as listas. Redesenhar o formulário desfazia o preenchimento do combo e
     * apagava o arquivo escolhido, o item meio digitado no Detail Form e tudo o
     * que a pessoa fez com o pedido no ar (fórum #519):
     *   - listagem que é um componente próprio (<mad-grid model>, tela embutida):
     *     relê esse componente;
     *   - listagem desenhada pela própria tela do formulário: o servidor
     *     redesenha a tela e só a listagem é trocada;
     *   - Detail Form: as linhas são da pessoa e ficam; o servidor resolve de
     *     novo só as colunas de exibição (o nome do registro relacionado).
     * Listagem com um formulário aberto numa linha não relê: trocá-la o levaria.
     */
    function _refreshBehind(el) {
        if (!_hasFillable(el)) {
            const reload = Array.from(el.querySelectorAll('form[data-mad-submit]')).some(_isReloadForm);
            return Promise.all([reload ? _request(el, '', [], {}, null, { typed: MadOverlayEsc.snapshot(el) }) : _request(el)]);
        }
        const comps = [];
        el.querySelectorAll('.mad-dg-wrap').forEach(w => {
            const c = _isDataGrid(w) && !_hasFillable(w) ? w.closest('[mad-component]') : null;
            if (c && !comps.includes(c)) comps.push(c);
        });
        const partial = comps.filter(_hasFillable);
        const whole   = comps.filter(c => !partial.includes(c));
        const runs = partial.map(c => _request(c, '', [], {}, null, { onlyGrids: true }))
            .concat(whole.filter(c => !whole.some(o => o !== c && o.contains(c))).map(c => _request(c)));
        el.querySelectorAll('[data-mad-df-name]').forEach(df => {
            if (!whole.some(c => c.contains(df))) runs.push(_refreshDetailDisplay(df));
        });
        return Promise.all(runs);
    }

    // Colunas de exibição das linhas do Detail Form, pelo mesmo pedido do
    // Adicionar (`_madDfResolveDisplay`): a resposta casa por `__id` e não
    // cria, apaga nem altera linha. 1000 = MadComponentHandler::DF_BATCH_MAX.
    function _refreshDetailDisplay(df) {
        const wrapper = df.closest('[mad-component]');
        const ad = window.Alpine && typeof Alpine.$data === 'function' ? Alpine.$data(df) : null;
        if (!wrapper || !ad || !Array.isArray(ad.rows) || typeof ad._displayCols !== 'function') return Promise.resolve();
        if (!ad._displayCols().length && !(typeof ad._fmtCols === 'function' && ad._fmtCols().length)) return Promise.resolve();
        const rows = ad.rows.filter(r => r && r.__id).map(r => ({ row_id: r.__id, row: { ...r } }));
        // Item mudado com o pedido no ar: o nome que chega é o do registro que
        // ele TINHA. Fica de fora — a edição já pediu o dele.
        const cols = ad._displayCols().concat('__fmt');
        const sign = row => JSON.stringify(Object.keys(row).filter(k => !cols.includes(k)).sort().map(k => [k, row[k]]));
        const sent = new Map(rows.map(r => [r.row_id, sign(r.row)]));
        const skipOp = op => {
            const now = op.op === 'df_display' ? ad.rows.find(r => r && r.__id === op.rowId) : null;
            return !!now && sign(now) !== sent.get(op.rowId);
        };
        const runs = [];
        for (let i = 0; i < rows.length; i += 1000) {
            runs.push(_request(wrapper, '_madDfResolveDisplay', [{ detail: df.getAttribute('data-mad-df-name'), rows: rows.slice(i, i + 1000) }],
                {}, null, { skipOp }));
        }
        return Promise.all(runs);
    }

    // Resposta completa da qual só as listagens desenhadas pelo próprio `wrapper`
    // são aplicadas. O formulário fica como está e, com ele, o `mad-state` que o
    // desenhou (o novo diria que a tela já mostra o que ela não mostra) e as ops
    // (um `set()` no render escreveria no campo). A listagem é casada pela chave
    // + a posição, como em Mad._expandCapture.
    function _swapGrids(wrapper, html) {
        const temp = document.createElement('div');
        temp.innerHTML = html;
        const fresh = temp.firstElementChild;
        if (!fresh) return;
        const own = root => Mad._outerGridWraps(root)
            .filter(g => _isDataGrid(g.w) && !_hasFillable(g.w) && g.w.closest('[mad-component]') === root);
        const next = own(fresh);
        own(wrapper).forEach(g => {
            const n = next.find(x => x.key === g.key && x.idx === g.idx);
            if (!n) return;
            const ui = Mad.captureUiState(g.w);
            g.w.replaceWith(n.w);
            _initLoadingElements(n.w);
            _execScripts(n.w);
            if (typeof _madRewriteAlpineAttrs === 'function') _madRewriteAlpineAttrs(n.w);
            if (window.Alpine) try { Alpine.initTree(n.w); } catch {}
            if (typeof _madLucide === 'function')               _madLucide();
            if (typeof _madEnergizeFields === 'function')       _madEnergizeFields(n.w);
            try { Mad.restoreUiState(n.w, ui); } catch (e) { console.error('[MadWire] ui state:', e); }
        });
    }

    // ── Loading ──────────────────────────────────────────────────────────────

    // Botão com o ponteiro pressionado em cima (fw#337). O mousedown no Salvar
    // tira o foco do campo, o `change` dele dispara um pedido, e o _setLoading
    // desabilitava o Salvar no meio do clique: o mouseup caía no elemento de
    // trás e o clique sumia, sem aviso. Esse botão fica habilitado até o clique
    // chegar; a ação dele entra na fila do componente atrás do pedido do campo.
    let _pressedBtn = null;
    // Botões de ação (mad:click) que ficaram de fora do carregando por estarem
    // pressionados: o clique deles cai na fila atrás do pedido do campo.
    const _heldOpen = new WeakSet();
    const _PRESSABLE = 'button[type="submit"], input[type="submit"], [data-mad-block-submit], [data-mad-click]';
    if (typeof document.addEventListener === 'function') {
        document.addEventListener('pointerdown', (e) => {
            const btn = e.target && e.target.closest ? e.target.closest(_PRESSABLE) : null;
            _pressedBtn = btn && !btn.disabled ? btn : null;
        }, true);
        // O clique chegou (antes do submit/handler, que já o marcam ocupado) ou
        // o ponteiro foi solto fora do botão: deixa de valer.
        document.addEventListener('click', () => { _pressedBtn = null; }, true);
        const _releasePressed = () => setTimeout(() => { _pressedBtn = null; }, 0);
        document.addEventListener('pointerup', _releasePressed, true);
        document.addEventListener('pointercancel', _releasePressed, true);
    }

    function _setLoading(wrapper, active, sourceForm = null) {
        _componentNodes(wrapper, '[data-mad-loading]').forEach(el => {
            el.style.display = active ? '' : 'none';
        });
        _componentNodes(wrapper, '[data-mad-loading-remove]').forEach(el => {
            el.style.display = active ? 'none' : '';
        });
        _componentNodes(wrapper, '[data-mad-click]').forEach(el => {
            if (active && el === _pressedBtn) { _heldOpen.add(el); return; }
            el.disabled = active;
        });
        // Submit buttons: if a sourceForm was provided (real submit event),
        // mark only its submits; otherwise mark all submits inside any
        // data-mad-submit form within this wrapper (defensive default).
        // Formulário de <mad-db-blocks> (div, fw#466) entra junto.
        const formsToTreat = sourceForm
            ? [sourceForm]
            : _componentNodes(wrapper, 'form[data-mad-submit]').concat(_componentNodes(wrapper, '[data-mad-block-form]'));
        formsToTreat.forEach(form => {
            form.querySelectorAll('button[type="submit"], input[type="submit"], [data-mad-block-submit]').forEach(btn => {
                if (active && btn === _pressedBtn) return;
                btn.disabled = active;
                btn.classList.toggle('mad-btn-loading-active', active);
            });
        });
    }

    /**
     * O botão que disparou a ação fica "ocupado" até a resposta ser aplicada
     * (fw#314): spinner no lugar do conteúdo + aria-busy. A ida e volta ao
     * servidor podia levar segundos (ação da grade que devolve um
     * MadMessage::confirm) sem nada na tela — a pessoa clicava de novo ou
     * achava que o clique não tinha pegado. O `mad-btn` usa o "carregando"
     * que já tem (o do submit); os demais (ação da linha da grade, ícone) o
     * `.mad-click-busy`. Devolve a mesma promessa.
     */
    function _markBusy(el, run) {
        if (!el || !el.classList || typeof el.classList.add !== 'function' || typeof el.setAttribute !== 'function') return run;
        const cls = el.classList.contains('mad-btn') ? 'mad-btn-loading-active' : 'mad-click-busy';
        el.classList.add(cls);
        el.setAttribute('aria-busy', 'true');
        const done = () => {
            el.classList.remove(cls);
            el.removeAttribute('aria-busy');
        };
        Promise.resolve(run).then(done, done);
        return run;
    }

    function _initLoadingElements(wrapper) {
        wrapper.querySelectorAll('[data-mad-loading]').forEach(el => {
            el.style.display = 'none';
        });
    }

    // ── Requisição HTTP ──────────────────────────────────────────────────────

    // Fila por componente: um clique durante request em voo lia o mad-state
    // ANTIGO do wrapper e a ultima resposta clobberava a primeira (drill-down
    // de chart perdido durante auto-refresh, por ex.). Serializa: cada request
    // espera o anterior do mesmo wrapper e re-resolve o elemento pelo mad-id
    // caso o morph tenha trocado o node.
    // A chave da fila é o `mad-id`, não o nó: o redesenho completo troca o
    // wrapper (`replaceWith` no _morph), e um pedido feito no nó NOVO não
    // esperava os que ainda estavam na fila do antigo. A repetição de um 503
    // chegava ao servidor DEPOIS de uma gravação mais nova e a desfazia (fw#347).
    const _inflightByWrapper = new Map();

    function _queueKey(wrapper) {
        const id = wrapper && wrapper.getAttribute ? wrapper.getAttribute('mad-id') : null;
        return id ? 'id:' + id : wrapper;
    }

    function _queueTail(wrapper, run) {
        const key  = _queueKey(wrapper);
        const tail = run.then(() => {}, () => {});
        _inflightByWrapper.set(key, tail);
        tail.then(() => { if (_inflightByWrapper.get(key) === tail) _inflightByWrapper.delete(key); });
    }

    // Pedidos do componente (na fila ou em voo) com a sua chave (`opts.key`:
    // o campo do mad:change, o form do submit, a de quem chamou MadWire.call).
    // Pedido com chave que tem outro MAIS NOVO de mesma chave atrás dele está
    // superado: a repetição do 503 é abandonada em vez de gravar o valor velho.
    const _pendingByWrapper = new Map();

    // Envios que esperam a vez na fila, ainda sem sair (fw#337): por form
    // (chave do submit) ou pelo botão mad:click. `_queuedOnce(k)` diz se já há
    // um; `_queuedOnce.hold(k)` o registra e devolve o `onStart` que o solta
    // quando o pedido sai (os valores são lidos nessa hora).
    const _queuedSet = new Set();
    function _queuedOnce(key) { return _queuedSet.has(key); }
    _queuedOnce.hold = (key) => {
        _queuedSet.add(key);
        return () => { _queuedSet.delete(key); };
    };

    // callOnce(): pedidos pendentes (na fila ou em voo) por componente e chave.
    const _onceByWrapper = new WeakMap();

    // Ordem das gravações entre abas (fw#362): a chamada com `{ key, seq: true }`
    // leva um carimbo crescente tirado na hora da edição (não na saída da
    // fila). O servidor guarda o último aceito da chave e recusa o mais velho
    // que chega depois — a fila acima só ordena dentro da MESMA aba.
    let _seqLast = 0;
    function _nextSeq() {
        _seqLast = Math.max(Date.now(), _seqLast + 1);
        return _seqLast;
    }

    // Recarga por token CSRF velho: no máximo uma a cada 30 s nesta aba.
    function _csrfReloadOnce() {
        const KEY = 'mad_csrf_reload_at';
        let last = 0;
        try { last = Number(sessionStorage.getItem(KEY) || 0); } catch (e) { /* sem storage */ }
        if (Date.now() - last < 30000) return false;
        try { sessionStorage.setItem(KEY, String(Date.now())); } catch (e) { return false; }
        window.location.reload();
        return true;
    }

    // Aviso "Sessão expirada" aberto: um só por vez — o Salvar e um mad:change
    // que estavam no ar voltam com a mesma recusa.
    let _sessionExpiredBox = null;

    /**
     * Sessão vencida numa ação da tela (fórum #630): a ação NÃO rodou. Antes o
     * navegador ia direto ao login, o clique sumia sem aviso e um Salvar
     * parecia gravado. Agora o aviso diz que é preciso entrar de novo, e o
     * botão leva ao login que o servidor mandou (ele volta para esta tela).
     * Fechar o aviso deixa a pessoa na tela (para copiar o que digitou); o
     * próximo clique avisa de novo. Sem o diálogo (página sem o mad.js):
     * false, e segue o desvio direto de antes.
     */
    function _sessionExpired(data) {
        if (typeof MadDialog === 'undefined' || typeof MadDialog.show !== 'function') return false;
        if (_sessionExpiredBox && _sessionExpiredBox.isConnected) return true;
        const target = _appPath(data.redirect);
        _sessionExpiredBox = MadDialog.show({
            type: 'warning',
            title: madT('session_expired_title', 'Sessão expirada'),
            message: _madTE('session_expired', 'Sua sessão não é mais válida. Faça login novamente para continuar.'),
            buttons: [{
                label: madT('session_expired_login', 'Entrar novamente'),
                type: 'primary',
                callback: function () {
                    // Endereço que não é caminho do app: recarrega, e a tela
                    // pede o login como na abertura (com a volta para ela).
                    if (target === null) { window.location.reload(); return; }
                    window.location.href = (typeof window.MadWebRoute === 'function')
                        ? window.MadWebRoute(target) : target;
                },
            }],
        }) || null;
        return true;
    }

    /**
     * Caminho do próprio app (`/app/login?previous_class=…`), ou null: começa
     * com UMA barra (sem `//` nem `/\`, que o navegador leva para outro
     * domínio), sem esquema, espaço nem barra invertida.
     */
    function _appPath(url) {
        const s = typeof url === 'string' ? url : '';
        return /^\/(?![\/\\])[^\s\\]*$/.test(s) ? s : null;
    }

    function _request(wrapper, action = '', params = [], extraModels = {}, sourceForm = null, opts = {}) {
        const madId = wrapper.getAttribute('mad-id');
        wrapper.setAttribute('data-mad-busy', '1');
        const clearBusy = () => {
            wrapper.removeAttribute('data-mad-busy');
            if (madId) {
                document.querySelectorAll(`[mad-id="${madId}"]`).forEach(el => el.removeAttribute('data-mad-busy'));
            }
        };
        const qkey = _queueKey(wrapper);
        const ticket = { key: opts.key != null && opts.key !== '' ? opts.key : null };
        if (opts.seq && ticket.key !== null && opts.seqStamp == null) opts = { ...opts, seqStamp: _nextSeq() };
        let pending = _pendingByWrapper.get(qkey);
        if (!pending) { pending = []; _pendingByWrapper.set(qkey, pending); }
        // Um mais velho de mesma chave pode estar esperando a próxima tentativa
        // do 503: ele confere já, desiste, e este segue com o valor novo.
        const supersedes = ticket.key !== null && pending.some(t => t.key === ticket.key);
        pending.push(ticket);
        if (supersedes) _downBar.answered();
        const superseded = () => ticket.key !== null
            && pending.slice(pending.indexOf(ticket) + 1).some(t => t.key === ticket.key);
        const release = () => {
            const i = pending.indexOf(ticket);
            if (i !== -1) pending.splice(i, 1);
            if (!pending.length && _pendingByWrapper.get(qkey) === pending) _pendingByWrapper.delete(qkey);
        };

        const prev = _inflightByWrapper.get(qkey) || Promise.resolve();
        const run  = prev.then(() => {
            if (typeof opts.onStart === 'function') opts.onStart();
            let target = wrapper;
            if (!target.isConnected && madId) {
                target = document.querySelector(`[mad-id="${madId}"]`) || target;
            }
            return _requestNow(target, action, params, extraModels, sourceForm, { ...opts, superseded });
        }).then(v => { release(); clearBusy(); return v; }, err => { release(); clearBusy(); throw err; });
        _queueTail(wrapper, run);
        return run;
    }

    // Campo HTML escrito à mão no <mad-form> enviado, com `name` e sem
    // `mad:model` (fw#665): o navegador só manda o que está ligado, e o valor
    // não chegava ao getData() — sem aviso nenhum ("Nada mudou."). Avisa no
    // console (uma vez por campo) e devolve os NOMES, que vão em
    // `mad_unbound[]` para o servidor avisar no log. O valor continua fora.
    //
    // Fora da conta: os controles das tags <mad-*> (dentro de um nó ligado, ou
    // com o nome de um campo que já vai — o oculto do numérico), linhas de
    // Lista de itens / Detail Form, checklist, formulário ou componente
    // aninhado, nomes `_…` (`_token`, `__mad_form`), arquivo, botão e
    // desabilitado.
    const _unboundWarned = new Set();
    function _unboundFields(wrapper, sourceForm, models) {
        if (!sourceForm || !sourceForm.matches || !sourceForm.matches('form[data-mad-submit]')) return [];
        const sent = new Set();
        Object.keys(models || {}).forEach(k => {
            sent.add(k);
            if (k.indexOf('.') !== -1) sent.add(k.slice(k.indexOf('.') + 1));
        });
        const out = [];
        sourceForm.querySelectorAll('input[name], select[name], textarea[name]').forEach(c => {
            const name = (c.getAttribute('name') || '').replace(/\[\]$/, '');
            if (!name || name.charAt(0) === '_' || sent.has(name) || out.indexOf(name) !== -1) return;
            if (c.disabled || /^(file|button|submit|reset|image)$/i.test(c.type || '')) return;
            if (c.closest('[data-mad-model], [data-mad-model-live], [data-mad-df-name], [data-mad-fl-name], [data-df-fields], .mad-checklist')) return;
            if (_closestAcross(c, '[mad-component]') !== wrapper) return;
            if (_closestAcross(c, 'form[data-mad-submit], [data-mad-block-form]') !== sourceForm) return;
            out.push(name);
        });
        out.forEach(name => {
            const key = (wrapper.getAttribute('mad-component') || '') + '|' + name;
            if (_unboundWarned.has(key)) return;
            _unboundWarned.add(key);
            console.warn('[MadWire] campo "' + name + '" do <mad-form> não foi enviado: tem name, mas não tem mad:model,'
                + ' e o valor não chega ao getData(). Ligue o campo: <input type="hidden" name="' + name
                + '" data-mad-model="' + name + '"> (no Blade, mad:model="' + name + '").');
        });
        return out;
    }

    async function _requestNow(wrapper, action = '', params = [], extraModels = {}, sourceForm = null, opts = {}) {
        const state    = wrapper.getAttribute('mad-state');
        const id       = wrapper.getAttribute('mad-id');
        const endpoint = wrapper.getAttribute('mad-endpoint');
        const models   = { ..._collectModelValues(wrapper, sourceForm), ...extraModels };

        if (!endpoint) {
            console.error('[MadWire] mad-endpoint não encontrado no wrapper', wrapper);
            return { ok: false, reason: 'config' };
        }

        _setLoading(wrapper, true, sourceForm);

        const body = new FormData();
        body.append('mad_state', state);
        body.append('mad_id',    id);
        if (action)        body.append('mad_action', action);
        // params pode ser array (posicional) ou objeto (resolvido por nome no PHP)
        const _hasParams = Array.isArray(params)
            ? params.length > 0
            : (params && typeof params === 'object' && Object.keys(params).length > 0);
        if (_hasParams) body.append('mad_params', JSON.stringify(params));
        if (opts.changeField) body.append('mad_change_field', String(opts.changeField));
        if (opts.seqStamp != null) {
            body.append('mad_seq_key', String(opts.key));
            body.append('mad_seq',     String(opts.seqStamp));
        }
        // Extras de checklists (slot inputs) vão direto no POST, não dentro de mad_model
        const clExtras = models.__clExtras || {};
        delete models.__clExtras;
        Object.entries(models).forEach(([k, v]) => body.append(`mad_model[${k}]`, v));
        for (const [n, vals] of Object.entries(clExtras)) {
            vals.forEach(v => body.append(`${n}[]`, v));
        }
        // Só o nome do campo solto (fw#665), nunca o valor: o aviso não pode
        // atrapalhar o envio.
        let unbound = [];
        try { unbound = _unboundFields(wrapper, sourceForm, models); } catch (e) { unbound = []; }
        unbound.forEach(n => body.append('mad_unbound[]', n));

        // Inclui o token do schema de formulário se presente no componente
        // (necessário para MadForm.getData() transformar datas, checkboxes, etc.)
        // O do formulário que disparou vem primeiro: o de um painel teleportado
        // não está no wrapper, e o primeiro do wrapper é o de OUTRO form.
        const tokenForm = sourceForm || opts.tokenForm || null;
        const formToken = (tokenForm && tokenForm.querySelector('input[name="__mad_form"]'))
            || wrapper.querySelector('input[name="__mad_form"]')
            || _teleportedNodes(wrapper, 'input[name="__mad_form"]')[0]
            || null;
        if (formToken) body.append('__mad_form', formToken.value);

        // Coleta labels dos campos para usar em mensagens de validação.
        //
        // A chave TEM que ser o NOME do campo: é por ele que o
        // `MadForm::validate()` acha o rótulo (`$attrs[$field]`). Este primeiro
        // laço keia pelo `for`, que nos `*-field` do kit é um id ALEATÓRIO
        // (`mad_nome_4821`) — nunca casava, e a mensagem saía com o nome da
        // coluna ("O campo name é obrigatório") em todo formulário do produto.
        // Fica por retrocompatibilidade: componente de terceiro que use
        // `for="<nome>"` continua funcionando.
        _componentNodes(wrapper, 'label.mad-label[for]').forEach(lbl => {
            const field = lbl.getAttribute('for');
            if (field) {
                const text = lbl.textContent.replace(/\s*\*\s*$/, '').trim();
                if (text) body.append(`mad_labels[${field}]`, text);
            }
        });

        // Laço AUTORITATIVO (depois do de cima de propósito: em `mad_labels[x]`
        // repetido o PHP fica com o último). Pega o rótulo pelo wrapper
        // `.mad-field` e o nome pelo `data-mad-field` — ou, quando o componente
        // não o declara, pelo `[name]` de dentro.
        _componentNodes(wrapper, '.mad-field').forEach(field => {
            const lbl = field.querySelector('.mad-label');
            if (!lbl) return;

            const text = lbl.textContent.replace(/\s*\*\s*$/, '').trim();
            if (!text) return;

            let name = field.getAttribute('data-mad-field');
            if (!name) {
                const input = field.querySelector('[name]');
                name = input ? (input.getAttribute('name') || '') : '';
            }
            // Grupos (checkbox-group, multi-file) postam `campo[]`; a regra de
            // validação é sobre `campo`.
            name = name.replace(/\[\]$/, '');
            if (!name) return;

            body.append(`mad_labels[${name}]`, text);
        });

        // Editor do detail-form que disparou o mad:change — bucket próprio, fora
        // do mad_model (ver _dfEditScope). O PHP expõe em $this->form durante a
        // action e devolve os set() como `val` mirado no sub-form.
        if (opts.dfScope && opts.dfScope.name) {
            body.append('mad_df_scope', opts.dfScope.name);
            body.append('mad_df_edit',  JSON.stringify(opts.dfScope.values || {}));
        }

        // Coleta dados de field-lists (rows Alpine) se houver
        _madCollectFieldLists(wrapper, body);

        // Coleta dados de detail-forms (rows Alpine) se houver
        _madCollectDetailForms(wrapper, body);

        // Coleta arquivos de file-fields (mad-file-field, mad-multi-file-field)
        _componentNodes(wrapper, 'input[type="file"]').forEach(function(input) {
            if (input.files && input.files.length > 0) {
                for (var i = 0; i < input.files.length; i++) {
                    body.append(input.name, input.files[i], input.files[i].name);
                }
            }
        });

        // Coleta hidden inputs de controle de arquivos (__mad_file_removed, __mad_existing_files)
        // E também __mad_db_blocks_state, etc.
        // IMPORTANTE: pula inputs que estao dentro de OUTRO <form data-mad-submit>
        // que nao seja o sourceForm (evita coletar state de outros mad-db-blocks
        // na mesma pagina). Sem sourceForm, coleta tudo (comportamento legado).
        // Num clique, dos formulários com envio só vai a lista dos Upload Múltiplo.
        const isClick = !sourceForm && action && !opts.changeField && !opts.background;
        let clickLists = null;
        _componentNodes(wrapper, 'input[type="hidden"][name^="__mad_"]').forEach(function(input) {
            var val = input.value;
            if (val === undefined || val === '') return;
            // Se o input esta dentro de um form data-mad-submit, so usa se for o sourceForm
            var parentForm = _closestAcross(input, 'form[data-mad-submit], [data-mad-block-form]');
            if (parentForm && sourceForm && parentForm !== sourceForm) return;
            if (parentForm && !sourceForm) {
                if (!isClick) return;
                clickLists = clickLists || _clickUploadLists(wrapper, opts.clickForm || null);
                if (!clickLists.has(input)) return;
            }
            body.append(input.name, val);
        });

        // CSRF: token do <meta name="csrf-token"> (injetado no full-load).
        // Enviado no header X-CSRF-TOKEN; o entry point do wire valida.
        const _csrfMeta  = document.querySelector('meta[name="csrf-token"]');
        const _csrfToken = _csrfMeta ? (_csrfMeta.getAttribute('content') || '') : '';
        const _headers   = { 'X-Requested-With': 'XMLHttpRequest' };
        if (_csrfToken) _headers['X-CSRF-TOKEN'] = _csrfToken;
        // Componente que mora num <mad-transporter>: o redesenho dele também
        // sai sem o casco de página (MadTransporter::embedHeader), como no GET.
        const _embedTp = wrapper.closest ? wrapper.closest('.mad-transporter') : null;
        if (_embedTp) _headers['X-Mad-Embed'] = _embedTp.getAttribute('data-mad-embed-header') || 'compact';

        // Desfecho da chamada, devolvido a quem chamou (MadWire.call): `ok` =
        // o servidor respondeu e a resposta foi aplicada; senão `reason` diz
        // por quê — 'network' (sem resposta), 'server' (página de erro, já
        // mostrada), 'error' (recusa, já avisada), 'client' (a resposta chegou
        // e falhou ao ser aplicada). Quem grava em silêncio (edição na célula
        // da listagem) usa isto para avisar quando o valor NÃO foi gravado.
        let _answered = false;
        try {
            const _send = () => fetch(endpoint, { method: 'POST', body, headers: _headers });
            let res = await _send();
            _answered = true;

            // App fora do ar por instantes (publicação, manutenção): o pedido
            // nem chegou a ele. Repete sozinho, com a faixa de aviso na tela.
            if (res.status === 503 && !opts.background) res = await _retryWhileUpdating(res, _send, opts.superseded);

            // Saiu pedido mais novo do mesmo campo enquanto este esperava a
            // repetição: ele leva o valor atual. Este não grava nem redesenha.
            if (res === null) {
                _setLoading(wrapper, false, sourceForm);
                return { ok: false, reason: 'superseded' };
            }

            // Container do Teste Online em repouso: o nginx de fallback devolve a
            // pagina "em repouso" INTEIRA (200 + header X-Mad-Offline:1) para
            // QUALQUER requisicao — inclusive este POST do wire. Sem este guard
            // o corpo cai no ramo "HTML legado" abaixo e os scripts/estilos da
            // tela de repouso rodam dentro do app (layout destruido). Recarrega:
            // o host adormecido devolve a tela de repouso como documento.
            if (res.headers.get('X-Mad-Offline') === '1') {
                window.location.reload();
                return { ok: false, reason: 'offline' };
            }

            const text = await res.text();

            // Resposta HTML (ex: erro do código legado com __mad_error) — executa os scripts
            let data;
            try {
                data = JSON.parse(text);
            } catch (_) {
                _setLoading(wrapper, false, sourceForm);
                // 413: o envio passou do limite do servidor (do PHP ou do
                // servidor web, antes de chegar ao app). Aviso ao usuário, não a
                // página de erro crua.
                // O app responde em JSON com o tamanho enviado e o limite; com
                // `display_errors` ligado o PHP escreve um aviso dele ANTES do
                // JSON — por isso a resposta é procurada no fim do corpo.
                if (res.status === 413) {
                    let notice = null;
                    const at = text.lastIndexOf('{"error"');
                    if (at !== -1) { try { notice = JSON.parse(text.slice(at)); } catch (_) {} }
                    const tooBig = (notice && notice.error)
                        || madT('upload_post_too_big', 'O envio passou do limite que o servidor aceita de uma vez. Nada foi salvo: envie arquivos menores ou em menos arquivos por vez.');
                    if (typeof __mad_warning === 'function') __mad_warning((notice && notice.title) || madT('upload_post_too_big_title', 'Envio acima do limite'), tooBig);
                    else alert(tooBig);
                    return { ok: false, reason: 'error' };
                }
                // Servidor indisponível (publicação, reinício, manutenção): aviso
                // curto ao usuário, nunca o visualizador de erro.
                if (res.status === 502 || res.status === 503 || res.status === 504) {
                    if (!opts.background) _downNotice();
                    return { ok: false, reason: 'unavailable' };
                }
                const errCtx = _errContext(wrapper, action, params, models);
                // Página de erro do Laravel/PHP (500 com HTML) — antes os scripts
                // rodavam e NADA aparecia: o dev só via no DevTools. Agora abre o
                // modal 90×90 com a página, o texto e o markdown pro agente de IA.
                // Vale também para o erro de tela marcado pelo framework, que
                // pode vir com status 200 (ver _isErrorPage).
                if ((!res.ok || _madErrorPage(text)) && window.MadErrorModal) {
                    window.MadErrorModal.showResponse(res, text, errCtx);
                    return { ok: false, reason: 'server' };
                }
                // Legado: HTML com <script> (ex.: __mad_error(...) de código antigo)
                // — os scripts são a resposta, rodam como sempre.
                if (/<script\b/i.test(text)) {
                    _execHtmlScripts(text);
                    return { ok: false, reason: 'server' };
                }
                // Nem JSON, nem script (ex.: ação que ecoou uma página e encerrou,
                // corpo vazio): antes isto era descartado e a ação "sumia" — o
                // usuário ficava esperando um resultado que nunca aparecia.
                if (window.MadErrorModal) {
                    window.MadErrorModal.showResponse(
                        { status: res.status, statusText: madT('unexpected_response', 'Resposta inesperada do servidor'), url: res.url || endpoint },
                        text, errCtx);
                } else if (typeof __mad_error === 'function') {
                    __mad_error(madT('exception', 'Exceção'), madT('unexpected_response_dot', 'Resposta inesperada do servidor.'));
                } else {
                    alert(madT('unexpected_response_dot', 'Resposta inesperada do servidor.'));
                }
                return { ok: false, reason: 'server' };
            }

            // Envia dados de debug para o console (se ativo)
            if (data._debug && typeof System !== 'undefined' && System.addDebug) {
                data._debug.forEach(d => System.addDebug(d));
            }

            // Pedido sem efeito que a tela deixou de querer enquanto voava (a
            // pessoa marcou uma linha, abriu um aviso): a resposta não se
            // aplica — nem op, nem estado, nem HTML (fw#660/#615).
            if (typeof opts.discardIf === 'function' && !data.error) {
                let drop = false;
                try { drop = !!opts.discardIf(); } catch (_) { drop = false; }
                if (drop) {
                    _setLoading(wrapper, false, sourceForm);
                    return { ok: false, reason: 'discarded' };
                }
            }

            // Token do formulário velho (a sessão foi trocada por outra aba ou
            // pelo login por link): recarrega a página uma vez para pegar o
            // token novo. A guarda evita laço se o token novo também falhar
            // (fw#527).
            if (res.status === 419 && data.csrf_expired && _csrfReloadOnce()) {
                return { ok: false, reason: 'csrf' };
            }

            if (data.error) {
                _setLoading(wrapper, false, sourceForm);
                // Gravação recusada por ser mais velha que a de outra aba
                // (fw#362): a ação não rodou. Aviso, não erro.
                if (data.stale) {
                    if (!opts.quietStale) {
                        if (typeof __mad_warning === 'function') __mad_warning(data.title || 'Aviso', data.error);
                        else console.warn('[MadWire]', data.error);
                    }
                    return { ok: false, reason: 'stale' };
                }
                console.error('[MadWire] Erro do servidor:', data.error);
                // Exception não tratada com payload de debug (APP_DEBUG=true):
                // modal grande com trace + markdown, em vez do alert de 1 linha.
                if (data._exception && window.MadErrorModal) {
                    window.MadErrorModal.show({
                        status:     res.status,
                        statusText: res.statusText,
                        url:        endpoint,
                        method:     'POST',
                        body:       '',
                        exception:  data._exception,
                        context:    _errContext(wrapper, action, params, models),
                    });
                    return { ok: false, reason: 'error' };
                }
                // Sessão vencida (fórum #630): a ação não rodou. Aviso com o
                // botão "Entrar novamente", em vez de ir ao login calado.
                if (data.session_expired && _sessionExpired(data)) {
                    return { ok: false, reason: 'session_expired' };
                }
                // Acesso negado no modo web (porta de tela pública): o servidor
                // manda para onde ir. Navega em vez de deixar o usuário preso
                // num popup de erro.
                if (data.redirect) {
                    window.location.href = (typeof window.MadWebRoute === 'function')
                        ? window.MadWebRoute(data.redirect) : data.redirect;
                    return { ok: false, reason: 'error' };
                }
                // Recusa por permissão (403) é regra do perfil, não pane: aviso
                // com o título que o servidor manda ("Sem permissão"). Antes
                // saía um diálogo de ERRO intitulado "Exceção".
                // Idem para a recusa que é aviso ao usuário (`warning`): o envio
                // acima do limite do servidor diz o tamanho e o limite.
                if (data.warning && typeof __mad_warning === 'function') {
                    __mad_warning(data.title || 'Aviso', data.error);
                } else if ((res.status === 403 || data.forbidden) && typeof __mad_warning === 'function') {
                    // Recusa com motivo (licença vencida, fw#321): o servidor
                    // manda os botões do próximo passo junto com o texto.
                    const next = (typeof _madDeniedButtons === 'function') ? _madDeniedButtons(data.actions) : null;
                    if (next && typeof MadDialog !== 'undefined') {
                        MadDialog.show({ type: 'warning', title: data.title || madT('no_permission', 'Sem permissão'), message: data.error, buttons: next });
                    } else {
                        __mad_warning(data.title || madT('no_permission', 'Sem permissão'), data.error);
                    }
                } else if (typeof __mad_error === 'function') {
                    // Erro com código para o suporte (fw#642): o servidor manda o título ("Erro").
                    __mad_error(data.title || madT('exception', 'Exceção'), data.error);
                } else {
                    alert(madT('error_prefix', 'Erro: ') + data.error);
                }
                return { ok: false, reason: 'error' };
            }

            if (opts.onlyGrids || (opts.typed !== undefined && MadOverlayEsc.snapshot(wrapper) !== opts.typed)) {
                if (data.html) _swapGrids(wrapper, data.html);
                _setLoading(wrapper, false, sourceForm);
                _downBar.answered();
                return { ok: true };
            }
            if (opts.skipOp) data.ops = (data.ops || []).filter(op => !opts.skipOp(op));

            // Formulário com aviso ao sair (confirm-leave, fw#632): o Salvar que
            // deu certo deixa a tela "limpa" ANTES dos ops — o redirect do Após
            // salvar, no mesmo lote, não pergunta.
            if (typeof MadLeaveGuard !== 'undefined') MadLeaveGuard.saved(wrapper, sourceForm, data.ops, action);
            // Detalhe com "Repetir no próximo item": o Salvar que gravou zera a memória (fórum #564).
            if (sourceForm) _madDfForgetKept(wrapper, sourceForm, data.ops);

            if (data.partial) {
                // Atualiza o estado encriptado no wrapper (para a próxima ação)
                wrapper.setAttribute('mad-state', data.mad_state);
                // `{#saved}` nas condições (fórum #568): o Salvar de um registro
                // novo passa a tela a "salvo" (o x-mad-when observa o atributo).
                if (typeof data.mad_saved === 'boolean') wrapper.setAttribute('data-mad-saved', data.mad_saved ? '1' : '0');
                // Aplica ops — 'bind' é scoped ao wrapper; outros vão via Mad.applyOps
                _applyWireOps(data.ops || [], wrapper, data.id, opts.flRow || null);
                _setLoading(wrapper, false, sourceForm);
                _downBar.answered();
                return { ok: true };
            }

            // Submit de um formulário: os campos dos OUTROS formulários da tela
            // não foram enviados, e o redesenho devolveria a eles o valor
            // antigo — o que a pessoa digitou e não salvou sumia (fw#384).
            // Guarda agora (pega o que ela digitou durante o pedido também) e
            // devolve depois do morph.
            const keepOthers = (sourceForm && typeof _otherFormsEdits === 'function')
                ? _otherFormsEdits(wrapper, sourceForm) : null;

            const fresh = _morph(wrapper, data.html) || wrapper;

            if (keepOthers) {
                try { _restoreOtherForms(fresh, keepOthers); } catch (e) { console.error('[MadWire] keep forms:', e); }
            }

            // Aplica ops tambem em full-render (ex: handler injeta um
            // script via _prependStrayOutputModal ou componente quer
            // disparar toast/dialog junto com o re-render).
            if (Array.isArray(data.ops) && data.ops.length && typeof Mad !== 'undefined' && Mad.applyOps) {
                try { await Mad.applyOps(data.ops, fresh); } catch (e) { console.error('[MadWire] ops error:', e); }
            }
            _downBar.answered();
            return { ok: true };
        } catch (err) {
            // Página saindo (recarga, link, aba fechada): o navegador aborta a
            // chamada em voo. Não é queda de rede: nada no console, nenhum aviso.
            if (!_answered && _pageLeaving(err)) {
                _setLoading(wrapper, false, sourceForm);
                return { ok: false, reason: 'unload' };
            }
            console.error('[MadWire] Erro de rede:', err);
            _setLoading(wrapper, false, sourceForm);
            if (!_answered && !opts.quietNetwork && !opts.background) _networkNotice();
            return { ok: false, reason: _answered ? 'client' : 'network' };
        }
    }

    // ── Formulários vizinhos no redesenho (fw#384) ──────────────────────────
    // Tela com vários <mad-form>: o submit de um manda só os campos dele. No
    // redesenho completo, campo de OUTRO formulário que a pessoa alterou volta
    // com o que ela digitou — desde que o servidor o tenha redesenhado com o
    // mesmo valor de antes. Se a ação mudou o campo (form->set), vale o dela.
    //
    // "Valor do servidor" de cada campo = o que o HTML trouxe: defaultValue /
    // defaultChecked / defaultSelected. O oculto (numeric/money) acompanha o
    // Alpine e não guarda isso: vale o que ele tinha quando a pessoa entrou no
    // campo (ver o `focusin` em Event delegation).
    const _fieldBaseline = new WeakMap();

    function _keepControls(form) {
        return Array.from(form.querySelectorAll('input[name], select[name], textarea[name]')).filter(c => {
            const n = c.getAttribute('name') || '';
            if (!n || n.indexOf('__') === 0) return false;
            if (/^(file|button|submit|reset|image)$/i.test(c.type || '')) return false;
            // Linhas de detail-form/field-list e checklist têm estado próprio.
            if (c.closest && c.closest('[data-mad-df-name], [data-mad-fl-name], .mad-checklist')) return false;
            // Campo do formulário de um <mad-db-blocks> dentro deste: é dele.
            if (c.closest && c.closest('form[data-mad-submit], [data-mad-block-form]') !== form) return false;
            return true;
        });
    }

    // [valor atual, valor desenhado pelo servidor] — null quando não há como saber.
    function _keepState(c) {
        const t = String(c.type || '').toLowerCase();
        if (t === 'checkbox' || t === 'radio') return [c.checked ? '1' : '', c.defaultChecked ? '1' : ''];
        if (c.tagName === 'SELECT') {
            const opts = Array.from(c.options || []);
            const cur  = opts.filter(o => o.selected).map(o => o.value);
            let def    = opts.filter(o => o.defaultSelected).map(o => o.value);
            // Single sem `selected` no HTML: o navegador elege a 1ª option do
            // servidor (a sintética do MAD Select não conta — nasce no cliente).
            if (!c.multiple) {
                const first = opts.find(o => !o.hasAttribute('data-mad-synthetic'));
                def = def.length ? [def[def.length - 1]] : (first ? [first.value] : []);
            }
            return [JSON.stringify(cur), JSON.stringify(def)];
        }
        if (t === 'hidden') return _fieldBaseline.has(c) ? [c.value, _fieldBaseline.get(c)] : null;
        return [c.value, c.defaultValue];
    }

    function _keepFormKey(form, i) {
        return form.id ? '#' + form.id : i + ':' + (form.getAttribute('data-mad-submit') || '');
    }

    function _otherFormsEdits(wrapper, sourceForm) {
        const forms = _componentNodes(wrapper, 'form[data-mad-submit], [data-mad-block-form]');
        const items = [];
        forms.forEach((form, i) => {
            if (form === sourceForm) return;
            const seen = {};
            _keepControls(form).forEach(c => {
                const name = c.getAttribute('name');
                const ord  = seen[name] = (seen[name] || 0) + 1;
                const st   = _keepState(c);
                if (!st || st[0] === st[1]) return;
                items.push({ form: _keepFormKey(form, i), name, ord, cur: st[0], base: st[1], hidden: c.type === 'hidden' });
            });
        });
        return items.length ? { count: forms.length, items } : null;
    }

    function _restoreOtherForms(wrapper, keep) {
        const forms = _componentNodes(wrapper, 'form[data-mad-submit], [data-mad-block-form]');
        // A tela mudou de forma (formulário a mais/a menos): não dá para casar.
        if (forms.length !== keep.count) return;
        const byKey = {};
        forms.forEach((form, i) => { byKey[_keepFormKey(form, i)] = form; });
        const lists = new Map();
        keep.items.forEach(it => {
            const form = byKey[it.form];
            if (!form) return;
            if (!lists.has(form)) lists.set(form, _keepControls(form));
            const c = lists.get(form).filter(x => x.getAttribute('name') === it.name)[it.ord - 1];
            if (!c || (c.type === 'hidden') !== it.hidden) return;
            const st = it.hidden ? null : _keepState(c);
            const server = it.hidden ? c.value : (st ? st[1] : null);
            if (server !== it.base) return; // a ação mexeu no campo: vale o do servidor
            _keepApply(c, it.cur);
            if (it.hidden) _fieldBaseline.set(c, it.base);
        });
    }

    function _keepApply(c, v) {
        const t = String(c.type || '').toLowerCase();
        if (t === 'checkbox' || t === 'radio') {
            c.checked = v === '1';
            const lbl = c.closest ? c.closest('.mad-radio-btn') : null;
            if (lbl && lbl.classList) lbl.classList.toggle('is-active', c.checked);
            return;
        }
        if (c.tagName === 'SELECT') {
            let vals = [];
            try { vals = JSON.parse(v); } catch (e) { return; }
            if (c._madSelect) { c._madSelect.setValue(c.multiple ? vals : (vals.length ? vals[0] : ''), true); return; }
            Array.from(c.options).forEach(o => { o.selected = vals.indexOf(o.value) !== -1; });
            return;
        }
        c.value = v;
        // Mascarado (numeric/money/data): o texto da tela mora no Alpine.
        if (typeof Mad !== 'undefined' && Mad && typeof Mad._syncMaskedDisplay === 'function') Mad._syncMaskedDisplay(c);
        if (t !== 'hidden') c.dispatchEvent(new Event('input', { bubbles: true }));
    }

    // Queda de rede numa ação (Salvar, clique de botão, filtro): o erro ia só
    // para o console e o usuário ficava sem saber se a ação valeu. Um aviso
    // por vez — as ações que estavam na fila caem juntas. Quem já avisa do seu
    // jeito (edição na célula da listagem, Planilha) chama com quietNetwork.
    const _NETWORK_TEXT = {
        pt: ['Sem resposta do servidor', 'Não foi possível falar com o servidor. Confira a conexão e tente de novo.'],
        en: ['No answer from the server', 'Could not reach the server. Check your connection and try again.'],
        es: ['Sin respuesta del servidor', 'No fue posible comunicarse con el servidor. Revise la conexión e inténtelo de nuevo.'],
    };
    let _networkNoticeAt = 0;

    function _networkNotice() {
        const now = Date.now();
        if (now - _networkNoticeAt < 5000) return;
        _networkNoticeAt = now;
        const lang = String((document.documentElement && document.documentElement.lang) || '').slice(0, 2).toLowerCase();
        const [title, text] = _NETWORK_TEXT[lang] || _NETWORK_TEXT.pt;
        if (typeof window.madToast === 'function') {
            window.madToast({ message: text, type: 'danger', duration: 6000 });
        } else if (typeof __mad_warning === 'function') {
            __mad_warning(title, text);
        }
    }

    // ── Servidor indisponível ────────────────────────────────────────────────
    // 502/503/504 sem JSON = o app saiu do ar por instantes (publicação,
    // reinício, manutenção). Não é erro da tela: em vez do visualizador de erro
    // (ferramenta de quem desenvolve), quem usa o app vê um aviso curto.
    // No 503 o pedido nem chegou ao app, então o wire repete sozinho, com uma
    // faixa na tela e o botão "Tentar agora". 502/504 podem ter chegado:
    // repetir um Salvar por conta própria gravaria duas vezes — só avisa.
    const _DOWN_TEXT = {
        pt: { updating: 'Atualizando o sistema. Nova tentativa em {s} s.', updatingTrying: 'Atualizando o sistema. Tentando de novo…',
              lost: 'Sem conexão com o servidor. Nova tentativa em {s} s.', lostTrying: 'Sem conexão com o servidor. Tentando reconectar…',
              stale: 'Não foi possível atualizar a tela. Nova tentativa em {s} s.', staleTrying: 'Não foi possível atualizar a tela. Tentando de novo…',
              now: 'Tentar agora', title: 'Sistema em atualização',
              text: 'O sistema está sendo atualizado e a ação não foi concluída. Tente de novo em instantes.' },
        en: { updating: 'Updating the system. Trying again in {s} s.', updatingTrying: 'Updating the system. Trying again…',
              lost: 'No connection to the server. Trying again in {s} s.', lostTrying: 'No connection to the server. Reconnecting…',
              stale: 'Could not refresh the screen. Trying again in {s} s.', staleTrying: 'Could not refresh the screen. Trying again…',
              now: 'Try now', title: 'System update in progress',
              text: 'The system is being updated and the action was not completed. Try again in a moment.' },
        es: { updating: 'Actualizando el sistema. Nuevo intento en {s} s.', updatingTrying: 'Actualizando el sistema. Intentando de nuevo…',
              lost: 'Sin conexión con el servidor. Nuevo intento en {s} s.', lostTrying: 'Sin conexión con el servidor. Reconectando…',
              stale: 'No fue posible actualizar la pantalla. Nuevo intento en {s} s.', staleTrying: 'No fue posible actualizar la pantalla. Intentando de nuevo…',
              now: 'Intentar ahora', title: 'Sistema en actualización',
              text: 'El sistema se está actualizando y la acción no se completó. Inténtelo de nuevo en unos instantes.' },
    };
    // Segundos entre as tentativas do 503 (cerca de 1 minuto no total).
    const _UPDATING_WAITS = [2, 3, 5, 5, 10, 15, 20];
    // Publicação (o portão do Teste Online diz "durante a publicação", ou manda
    // X-Mad-Publishing): com várias pessoas salvando, uma publicação emenda na
    // outra e passa de 1 minuto — a ação desistia com "Sistema em atualização"
    // no meio de um fluxo (builder#549). Depois do minuto, só ela segue tentando,
    // no ritmo do Retry-After, até 3 minutos no total.
    const _PUBLISHING_MAX_S = 180;

    function _downText() {
        const lang = String((document.documentElement && document.documentElement.lang) || '').slice(0, 2).toLowerCase();
        return _DOWN_TEXT[lang] || _DOWN_TEXT.pt;
    }

    function _injectDownCss() {
        if (document.getElementById('mad-wire-down-css')) return;
        // Par de cores próprio (fundo opaco + tinta da mesma matiz): lê igual
        // no tema claro e no escuro.
        const style = document.createElement('style');
        style.id = 'mad-wire-down-css';
        style.textContent = `
.mad-wire-down{position:fixed;top:12px;left:50%;transform:translateX(-50%);z-index:2147482000;
 display:flex;align-items:center;gap:12px;max-width:calc(100vw - 24px);box-sizing:border-box;
 padding:8px 12px;border-radius:10px;background:#fef3c7;color:#78350f;border:1px solid #f59e0b;
 box-shadow:0 6px 20px rgba(0,0,0,.18);
 font:500 14px/1.35 ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.mad-wire-down-btn{flex:none;border:1px solid #b45309;background:#fff;color:#78350f;border-radius:7px;
 padding:6px 10px;font:600 13px/1 ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;cursor:pointer}
.mad-wire-down-btn:hover{background:#fffbeb}
.mad-wire-down-btn[hidden]{display:none}
@media (max-width:480px){.mad-wire-down{left:12px;right:12px;top:8px;transform:none;max-width:none}
 .mad-wire-down-text{flex:1}}
`;
        document.head.appendChild(style);
    }

    /** Faixa "Atualizando o sistema…": uma só na página, some quando o servidor responde. */
    const _downBar = {
        el: null, label: null, btn: null, tick: null, onNow: null,

        show(text) {
            if (!this.el) {
                _injectDownCss();
                const el = document.createElement('div');
                el.className = 'mad-wire-down';
                el.setAttribute('role', 'status');
                el.setAttribute('aria-live', 'polite');
                const label = document.createElement('span');
                label.className = 'mad-wire-down-text';
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'mad-wire-down-btn';
                btn.textContent = _downText().now;
                btn.addEventListener('click', () => { if (this.onNow) this.onNow(); });
                el.appendChild(label);
                el.appendChild(btn);
                document.body.appendChild(el);
                this.el = el; this.label = label; this.btn = btn;
            }
            this.label.textContent = text;
            this.btn.hidden = !this.onNow;
        },

        hide() {
            clearInterval(this.tick);
            this.tick = null; this.onNow = null;
            if (this.el) { this.el.remove(); this.el = null; this.label = null; this.btn = null; }
        },

        /** O servidor respondeu a outra chamada: quem está esperando tenta já. */
        answered() { if (this.onNow) this.onNow(); },

        /** Conta `seconds` na faixa; resolve no fim da espera ou no "Tentar agora". */
        wait(seconds, kind = 'updating') {
            const t = _downText();
            return new Promise(resolve => {
                let left = seconds;
                let timer = null;
                const paint = () => this.show(t[kind].replace('{s}', left));
                const done  = () => {
                    clearTimeout(timer);
                    clearInterval(this.tick);
                    this.tick = null; this.onNow = null;
                    this.show(t[kind + 'Trying']);
                    resolve();
                };
                this.onNow = done;
                paint();
                clearInterval(this.tick);
                this.tick = setInterval(() => { left = Math.max(0, left - 1); paint(); }, 1000);
                timer = setTimeout(done, seconds * 1000);
            });
        },
    };

    /** 503 de "app fora do ar": sem JSON (a recusa do próprio app vem em JSON) e sem a marca de repouso. */
    async function _isUpdating(res) {
        if (!res || res.status !== 503 || res.headers.get('X-Mad-Offline') === '1') return false;
        let text = '';
        try { text = await res.clone().text(); } catch (_) {}
        return !/^\s*[{[]/.test(text);
    }

    /** 503 do portão de publicação: segundos até a próxima tentativa (Retry-After, 15 sem ele); 0 = não é publicação. */
    async function _publishingWait(res) {
        let text = '';
        try { text = await res.clone().text(); } catch (_) {}
        if (res.headers.get('X-Mad-Publishing') !== '1' && !/durante a publica/i.test(text)) return 0;
        const after = parseInt(res.headers.get('Retry-After') || '', 10);
        return after > 0 ? Math.min(after, 30) : 15;
    }

    /**
     * Repete o pedido enquanto o app responde 503; devolve a última resposta.
     * `superseded()` verdadeiro (saiu pedido mais novo da mesma chave) abandona
     * a repetição e devolve null: reenviar o corpo velho desfaria a gravação nova.
     */
    async function _retryWhileUpdating(first, send, superseded = null) {
        let res = first;
        let shown = false;
        let waited = 0;
        for (let i = 0; ; i++) {
            if (!(await _isUpdating(res))) break;
            let wait = _UPDATING_WAITS[i];
            if (wait === undefined) {
                const next = await _publishingWait(res);
                if (!next || waited + next > _PUBLISHING_MAX_S) break;
                wait = next;
            }
            if (superseded && superseded()) { res = null; break; }
            shown = true;
            await _downBar.wait(wait);
            waited += wait;
            if (superseded && superseded()) { res = null; break; }
            // Rede oscilando no meio da publicação: segue tentando.
            try { res = await send(); } catch (_) {}
        }
        if (shown) _downBar.hide();
        return res;
    }

    let _downNoticeAt = 0;

    /** O servidor continua fora: a ação não foi concluída (um aviso por vez). */
    function _downNotice() {
        const now = Date.now();
        if (now - _downNoticeAt < 5000) return;
        _downNoticeAt = now;
        const t = _downText();
        if (typeof __mad_warning === 'function') {
            __mad_warning(t.title, t.text);
        } else if (typeof window.madToast === 'function') {
            window.madToast({ message: t.text, type: 'warning', duration: 6000 });
        }
    }

    // Tela que se atualiza sozinha (quadro com auto-refresh, fila da cozinha) e
    // ficou sem resposta: a faixa fica na tela e `attempt()` é repetido com
    // espera crescente ATÉ dar certo — só então a faixa some. Uma falha a mais
    // não volta ao visual normal: a tela está com dados velhos e quem a usa
    // precisa saber. `alive()` falso (a tela saiu, navegação) encerra.
    const _reconnecting = new Map();

    function _reconnect(attempt, options = {}) {
        const key = options.key || attempt;
        if (_reconnecting.has(key)) return _reconnecting.get(key);

        const waits  = Array.isArray(options.waits) && options.waits.length ? options.waits : [15, 30, 60];
        const alive  = typeof options.alive === 'function' ? options.alive : () => true;
        const kindOf = (reason) => (reason === 'unavailable' ? 'updating' : (reason === 'network' ? 'lost' : 'stale'));

        const run = (async () => {
            let reason = options.reason || 'network';
            for (let i = 0; ; i++) {
                await _downBar.wait(waits[Math.min(i, waits.length - 1)], kindOf(reason));
                if (!alive()) break;
                let r = null;
                try { r = await attempt(); } catch (_) {}
                if (r && r.ok) { _downBar.hide(); return { ok: true }; }
                if (r && r.reason === 'unload') return r;
                if (!alive()) break;
                reason = (r && r.reason) || 'network';
            }
            _downBar.hide();
            return { ok: false, reason: 'gone' };
        })();

        _reconnecting.set(key, run);
        const done = () => _reconnecting.delete(key);
        run.then(done, done);
        return run;
    }

    // ── Página saindo ────────────────────────────────────────────────────────
    // Recarregar (ou sair de) uma tela com chamada em andamento rejeita o
    // `fetch` com "Failed to fetch", igual a uma queda de rede. `beforeunload`
    // pode ser cancelado ("Sair desta página?" → ficar), por isso vale só por
    // alguns segundos; `pagehide` vale até a página voltar do cache do
    // navegador (`pageshow`).
    let _leavingAt = 0;
    let _pageGone  = false;
    if (typeof window.addEventListener === 'function') {
        window.addEventListener('beforeunload', () => { _leavingAt = Date.now(); });
        window.addEventListener('pagehide',     () => { _pageGone = true; });
        window.addEventListener('pageshow',     () => { _pageGone = false; _leavingAt = 0; });
    }

    function _pageLeaving(err) {
        if (err && err.name === 'AbortError') return true;
        return _pageGone || (Date.now() - _leavingAt < 5000);
    }

    // ── DOM Morph ────────────────────────────────────────────────────────────

    function _execScripts(el) {
        // Mesmo caminho da navegacao (Mad._rerunScripts): copia todos os
        // atributos e desce no <template> de uma cortina teleportada.
        if (typeof Mad !== 'undefined' && Mad._rerunScripts) return Mad._rerunScripts(el);
        el.querySelectorAll('script').forEach(old => {
            const s = document.createElement('script');
            [...old.attributes].forEach(a => s.setAttribute(a.name, a.value));
            s.textContent = old.textContent;
            old.replaceWith(s);
        });
    }

    // Foco sem id nem name (card de KPI que filtra, botão de ação, aba): o
    // replace recria o nó e o foco caía no <body> — quem usa só o teclado
    // voltava ao começo da página a cada Enter. A chave é o tag com os data-*,
    // aria-label, title e href do elemento; sem eles, o caminho até o wrapper.
    const _FOCUS_ATTR = /^(data-(?!echart|mad-filtered|loading)[\w-]+|aria-label|title|href)$/;

    function _focusKey(el, root) {
        if (!el || !root || el === root || !el.tagName) return null;
        const path = [];
        for (let n = el; n !== root; n = n.parentElement) {
            if (!n || !n.parentElement) return null;
            path.unshift(Array.prototype.indexOf.call(n.parentElement.children, n));
        }
        const attrs = [];
        for (const a of el.attributes || []) if (_FOCUS_ATTR.test(a.name)) attrs.push([a.name, a.value]);
        return { tag: el.tagName, attrs, path };
    }

    function _findByFocusKey(root, key) {
        if (!root || !key) return null;
        let atPath = root;
        for (const i of key.path) atPath = atPath && atPath.children[i];
        if (!key.attrs.length) {
            return atPath && atPath.tagName === key.tag && atPath.tabIndex >= 0 ? atPath : null;
        }
        const hits = [];
        const walk = (n) => {
            for (const c of n.children) {
                if (c.tagName === key.tag && key.attrs.every(([k, v]) => c.getAttribute(k) === v)) hits.push(c);
                walk(c);
            }
        };
        walk(root);
        return hits.length > 1 && hits.includes(atPath) ? atPath : (hits[0] || null);
    }

    function _morph(oldWrapper, newHtml) {
        const temp = document.createElement('div');
        temp.innerHTML = newHtml;
        const newWrapper = temp.firstElementChild;
        if (!newWrapper) return;

        const focused     = document.activeElement;
        const focusedId   = focused?.id   || null;
        const focusedName = focused?.name || null;
        const focusedClass = focused?.classList?.contains('mad-dg-search') ? 'mad-dg-search' : null;
        const selStart    = focused?.selectionStart ?? null;
        const selEnd      = focused?.selectionEnd   ?? null;
        const focusedVal  = focused?.value ?? null;
        const focusKey    = (!focusedId && !focusedName && !focusedClass && typeof _focusKey === 'function') ? _focusKey(focused, oldWrapper) : null;

        // Aba ativa (de toda <mad-tabs>, inclusive das telas embutidas) e
        // rolagem: o replace recria o Alpine e as abas voltariam à `default`.
        const uiState = (typeof Mad !== 'undefined' && Mad.captureUiState) ? Mad.captureUiState(oldWrapper) : null;

        oldWrapper.replaceWith(newWrapper);
        _initLoadingElements(newWrapper);
        newWrapper.querySelectorAll('form[data-mad-submit]').forEach(f => f.setAttribute('novalidate', ''));
        _execScripts(newWrapper);

        let refocus = null;
        if (focusedId)        refocus = document.getElementById(focusedId);
        else if (focusedName) refocus = newWrapper.querySelector(`[name="${focusedName}"]`);
        else if (focusedClass) refocus = newWrapper.querySelector(`.${focusedClass}`);
        else if (focusKey)     refocus = _findByFocusKey(newWrapper, focusKey);

        if (refocus) {
            if (focusKey) { try { refocus.focus({ preventScroll: true }); } catch { refocus.focus(); } }
            else refocus.focus();
            if (focusedVal !== null) refocus.value = focusedVal;
            if (selStart !== null) try { refocus.setSelectionRange(selStart, selEnd); } catch {}
        }

        // Reinicializa componentes JS após morph
        if (typeof _madRewriteAlpineAttrs === 'function') _madRewriteAlpineAttrs(newWrapper);
        if (window.Alpine) try { Alpine.initTree(newWrapper); } catch {}
        if (typeof _madLucide === 'function')               _madLucide();
        // Sequencia unica de init de campo — ver _madEnergizeFields (mad-ui.js).
        // O morph troca os nos: os flags `_madMaskInit` / `_madForceInit` morrem
        // junto, entao a mascara precisa ser religada aqui.
        if (typeof _madEnergizeFields === 'function')       _madEnergizeFields(newWrapper);
        // JS próprio da tela (data-mad-js): o wrapper redesenhado é outro nó; a
        // página toda porque um pedaço teleportado (cortina) fica no <body>.
        if (typeof Mad !== 'undefined' && Mad.initScreenJs) try { Mad.initScreenJs(document); } catch {}

        // Depois do initTree: o <mad-tabs> novo já tem o activeTab do Alpine.
        if (uiState) try { Mad.restoreUiState(newWrapper, uiState); } catch (e) { console.error('[MadWire] ui state:', e); }

        // O wrapper antigo saiu do DOM: quem aplica ops depois do morph precisa
        // do NOVO pra escopar os alvos (Mad.applyOps(ops, wrapper)).
        return newWrapper;
    }

    // ── Event delegation ─────────────────────────────────────────────────────

    const _debouncedHandlers = new WeakMap();

    document.addEventListener('click', async (e) => {
        const el = e.target.closest('[data-mad-click]');
        if (!el) return;
        const wrapper = _getWrapper(el);
        if (!wrapper) return;
        e.preventDefault();

        // `<mad-btn validate>` (fw#645): antes de enviar — e antes do confirm=,
        // que perguntaria à toa —, a mesma trava do Salvar no formulário do
        // botão. Obrigatório e required-when vazios seguram o clique e marcam
        // o campo. Sem o atributo nada muda (botão de rascunho vai vazio).
        if (el.dataset.madValidate !== undefined && _clickBlocked(el, wrapper)) return;

        // data-mad-confirm="msg" → confirma antes de disparar (usa madConfirm
        // se disponivel; fallback nativo). Re-click após ok evita loop pelo flag.
        let confirmedAt = 0;
        const confirmMsg = el.getAttribute('data-mad-confirm');
        if (confirmMsg && !el.dataset.madConfirmed) {
            // `confirm-variant="danger"` / `variant="danger"` do <mad-btn> e
            // `confirm-focus="confirm"` chegam por data-* (fw#640). Sem eles,
            // o diálogo padrão: Confirmar azul e foco no Cancelar.
            const confirmOpts = {};
            if (/^(danger|destructive)$/.test(el.getAttribute('data-mad-confirm-variant') || '')) confirmOpts.danger = true;
            if (el.getAttribute('data-mad-confirm-focus') === 'confirm') confirmOpts.focus = 'confirm';
            const ok = typeof window.madConfirm === 'function'
                ? await window.madConfirm(confirmMsg, confirmOpts)
                : window.confirm(confirmMsg);
            if (!ok) return;
            el.dataset.madConfirmed = '1';
            setTimeout(() => { delete el.dataset.madConfirmed; }, 0);
            confirmedAt = Date.now();
        }

        const raw = (el.dataset.madClick || '').trim();

        // $refresh → envia models atuais e re-renderiza, sem action
        if (raw === '$refresh') {
            await _request(wrapper);
            return;
        }

        // $set('prop', valor) ou $set({...}) → envia como model values, sem action
        const setValues = _parseSet(raw);
        if (setValues) {
            await _request(wrapper, '', [], setValues);
            return;
        }

        // Botão de um formulário TELEPORTADO (ex.: "Atualizar" no drawer de
        // filtros): o token de schema é o desse form, que não está no wrapper.
        const clickForm = el.closest('form[data-mad-submit]');
        const tokenForm = clickForm && !wrapper.contains(clickForm) ? clickForm : null;

        // Botão DENTRO do editor de um <mad-detail-form> (`<mad-btn mad:click>`
        // entre os campos do sub-form): manda a linha em edição no mesmo bucket
        // do mad:change (ver _dfEditScope) — sem isso a action lia em
        // $this->form os campos do master, e a linha digitada não chegava.
        // Fora do editor _dfEditScope devolve null e nada muda.
        const { action, params } = _parseAction(raw);
        // Botão que o carregando deixou clicável por estar pressionado (fw#337):
        // um 2º clique enquanto o 1º ainda espera na fila é o mesmo pedido.
        if (_queuedOnce(el)) return;
        const onStart = _heldOpen.has(el) ? _queuedOnce.hold(el) : null;
        _heldOpen.delete(el);
        // Foco (fw#639c): o diálogo que a resposta abrir volta para este botão
        // (MadDialog._focusHome); sem diálogo, o foco perdido volta a ele.
        const home   = _focusHome(el, wrapper);
        const layers = _openLayers();
        const dlg    = typeof MadDialog !== 'undefined' ? MadDialog : null;
        if (dlg) dlg._focusHome = home;
        try {
            await _markBusy(el, _request(wrapper, action, params, {}, null, { tokenForm, dfScope: _dfEditScope(el), onStart, clickForm: el.closest('form[data-mad-submit], [data-mad-block-form]') }));
        } finally {
            if (dlg && dlg._focusHome === home) dlg._focusHome = null;
        }
        _refocus(home, confirmedAt, layers);
    });

    /**
     * Formulário que o `<mad-btn validate>` confere (fw#645): o do botão — o
     * editor do Detail Form, se ele está entre os campos da linha; senão o
     * `<form>` (ou o formulário do `<mad-db-blocks>`) em volta. Botão fora de
     * formulário (cabeçalho da tela): o formulário da tela, se ela tem um só
     * com envio — ou um só no total. Mais que isso, nenhum: não dá para saber
     * qual, e o clique segue como sem o atributo.
     */
    function _validateTarget(el, wrapper) {
        const editor = el.closest('[data-df-fields]');
        if (editor) return { scope: editor, editor: true };
        const own = el.closest('form, [data-mad-block-form]');
        if (own) return { scope: own, editor: false };
        const forms = _componentNodes(wrapper, 'form').filter((f) => _closestAcross(f, '[mad-component]') === wrapper);
        const sending = forms.filter((f) => f.hasAttribute('data-mad-submit'));
        const pick = sending.length === 1 ? sending[0] : (forms.length === 1 ? forms[0] : null);
        return pick ? { scope: pick, editor: false } : null;
    }

    /** O `validate` do botão segurou o clique? (trava do `_madWhen`, mad-ui.js) */
    function _clickBlocked(el, wrapper) {
        const W = window._madWhen;
        const t = W ? _validateTarget(el, wrapper) : null;
        if (!t) return false;
        const gate = t.editor ? W.blockEditor : W.blockSubmit;
        return typeof gate === 'function' && !!gate(t.scope);
    }

    /**
     * Onde o foco volta depois da ação de um botão `mad:click` (fw#639c). O
     * carregando desabilita o botão (fw#314) e o navegador manda o foco para
     * o <body>; o redesenho completo troca o wrapper e o botão junto.
     * Devolve uma função que acha, na hora: o próprio botão, se ainda está na
     * página; senão o equivalente no wrapper novo (mesmo `id`, ou o mesmo
     * `mad:click` na mesma posição); senão null.
     */
    function _focusHome(el, wrapper) {
        const id   = el.id || '';
        const raw  = el.getAttribute('data-mad-click') || '';
        const wid  = wrapper && wrapper.getAttribute ? wrapper.getAttribute('mad-id') : null;
        const same = (root) => (root && root.querySelectorAll)
            ? Array.from(root.querySelectorAll('[data-mad-click]')).filter((b) => b.getAttribute('data-mad-click') === raw)
            : [];
        const old  = same(wrapper);
        const pos  = old.indexOf(el);
        return () => {
            if (el.isConnected) return el;
            if (id) {
                const byId = document.getElementById(id);
                if (byId) return byId;
            }
            if (!wid || !raw || pos < 0) return null;
            const esc  = (window.CSS && CSS.escape) ? CSS.escape(wid) : wid;
            const list = same(document.querySelector('[mad-id="' + esc + '"]'));
            // Mesma quantidade: a posição aponta o mesmo botão (linha da grade).
            return list.length === old.length ? list[pos] : null;
        };
    }

    /** Camadas (cortina/modal) abertas — as marcas que o Esc usa. */
    function _openLayers() {
        return Array.from(document.querySelectorAll('[data-mad-overlay]')).filter((l) => l.getClientRects().length).length;
    }

    /**
     * Depois da resposta, o foco perdido (no <body>) volta ao botão da ação
     * (fw#639c). Não rouba o foco: se a resposta o levou (campo, diálogo) ou
     * abriu uma camada, fica como está. Depois do `confirm=`, espera o
     * diálogo de confirmação terminar de sair (ele devolve o foco no fim).
     */
    function _refocus(home, since, layers) {
        const wait = since ? Math.max(0, since + 200 - Date.now()) : 0;
        setTimeout(() => {
            const now = document.activeElement;
            if (now && now !== document.body && now.isConnected) return;
            if (_openLayers() > layers) return;
            const t = home();
            if (t && t.isConnected && typeof t.focus === 'function' && !t.disabled && t.getClientRects().length) {
                try { t.focus({ preventScroll: true }); } catch (e) {}
            }
        }, wait);
    }

    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!form.dataset || !form.dataset.madSubmit || !_getWrapper(form)) return;
        e.preventDefault();
        e.stopPropagation();
        await _submitForm(form);
    });

    // <form> que mora dentro de outro <form>: a barra de filtros de uma tela
    // embutida (<mad-transporter>), o formulário aberto na linha da listagem.
    // O `submit` dele não passa do <form> de fora, e o listener acima nunca o
    // via: aqui, na descida, ele é atendido no próprio formulário (fórum #471).
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || !form.dataset || !form.dataset.madSubmit || !_getWrapper(form)) return;
        if (!form.parentElement || !form.parentElement.closest('form')) return;
        form.addEventListener('submit', (ev) => {
            ev.preventDefault();
            ev.stopPropagation();
            _submitForm(form);
        }, { once: true });
    }, true);

    // ── Tela embutida dentro do formulário de outra (fórum #471) ─────────────
    // Para o navegador, o campo e o botão soltos de uma tela embutida são do
    // <form> em volta: o Enter na busca da listagem, ou um <button> sem `type`,
    // enviava o formulário da tela de fora — gravava o registro e fechava a
    // gaveta. O mesmo vale para os campos da própria listagem (busca, célula em
    // edição, colunas) quando ela está dentro de um <mad-form>.
    const _GRID_FIELDS = '.mad-dg-search, .mad-dg-cell-input, .mad-dg-inline-input, .mad-dg-select, .mad-dg-col-chooser-check, .mad-dg-gv-form input';

    /** `el` é de outra tela, e só está em `form` porque ela foi embutida ali? */
    function _borrowed(el, form) {
        return !!form && _closestAcross(el, '[mad-component]') !== _closestAcross(form, '[mad-component]');
    }

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || e.isComposing) return;
        const el = e.target;
        const form = el && el.tagName === 'INPUT' ? el.form : null;
        if (!form || /^(submit|image|button|reset)$/i.test(el.type || '')) return;
        if (_borrowed(el, form) || el.matches(_GRID_FIELDS)) {
            // `form=""` tira o campo do <form> sem mexer no resto do Enter: o
            // `change`, o `search` e o que a tela ouve continuam acontecendo.
            el.setAttribute('form', '');
            return;
        }
        // Enter num campo do próprio formulário aperta o PRIMEIRO botão de envio
        // dele: um botão sem `type` da tela embutida não pode ser esse.
        Array.from(form.elements).forEach((b) => {
            if (b.tagName === 'BUTTON' && !b.hasAttribute('type') && _borrowed(b, form)) b.type = 'button';
        });
    }, true);

    document.addEventListener('click', (e) => {
        const btn = e.target && e.target.closest ? e.target.closest('button') : null;
        if (btn && btn.form && !btn.hasAttribute('type') && _borrowed(btn, btn.form)) btn.type = 'button';
    }, true);

    // Envia um formulário MAD: o <form data-mad-submit> (listener acima) e o
    // formulário do <mad-db-blocks> (botão e Enter, ver _submitBlockForm).
    async function _submitForm(form) {
        const raw  = form.dataset.madSubmit || '';
        const wrapper = raw ? _getWrapper(form) : null;
        if (!wrapper) return;
        // Condição que lê `{combo->campo}` e ainda busca o registro que a pessoa
        // acabou de escolher (fórum #478): o Salvar espera o resultado. O 2º
        // clique nessa espera é o mesmo Salvar.
        if (form._madSettling) return;
        const settle = window._madRel && typeof window._madRel.settle === 'function' ? window._madRel.settle(form) : null;
        if (settle) {
            form._madSettling = true;
            try { await settle; } finally { form._madSettling = false; }
            if (!form.isConnected) return;
        }
        // Obrigatório (`required` e `required-when`) vazio segura o Salvar e
        // avisa no próprio campo — o form é `novalidate`, então sem isto o
        // asterisco era só desenho (mad-ui.js, _madWhen.blockSubmit).
        if (window._madWhen && typeof window._madWhen.blockSubmit === 'function'
            && window._madWhen.blockSubmit(form)) return;
        const { action, params } = _parseAction(raw);
        // Chave do formulário: um Salvar em repetição do 503 cede a vez ao
        // Salvar mais novo do MESMO form, que leva os valores atuais (fw#347).
        const key = form.id ? 'submit:' + action + ':' + form.id : form;
        // Um envio deste form já espera na fila (atrás da reação de um campo,
        // fw#337): o Salvar fica clicável nessa janela, e o 2º clique criava
        // um 2º registro. O da fila lê os campos quando sai, então o repetido
        // não traz nada novo — é ignorado. Em voo, o Salvar já está ocupado.
        if (_queuedOnce(key)) return;
        await _request(wrapper, action, params, {}, form, { key, onStart: _queuedOnce.hold(key) });
    }

    // Formulário do <mad-db-blocks> (comentários, anexos…): é um
    // <div data-mad-block-form>, não um <form>, para poder morar dentro de um
    // <mad-form> — <form> dentro de <form> o navegador descarta, e o botão do
    // bloco enviava o formulário da tela (fw#466). O botão e o Enter num campo
    // de uma linha enviam direto: um `submit` disparado no div não serviria, o
    // navegador o barra no <form> de fora antes de chegar ao document. Onde o
    // MadWire separa "campos deste formulário" dos de outro, o seletor casa os
    // dois: 'form[data-mad-submit], [data-mad-block-form]'.
    function _submitBlockForm(box) {
        const btn = box.querySelector('[data-mad-block-submit]');
        if (btn && btn.disabled) return;
        return _submitForm(box);
    }

    document.addEventListener('click', (e) => {
        const btn = e.target && e.target.closest ? e.target.closest('[data-mad-block-submit]') : null;
        if (!btn) return;
        const box = btn.closest('[data-mad-block-form]');
        if (!box) return;
        e.preventDefault();
        _submitBlockForm(box);
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || e.defaultPrevented || e.isComposing) return;
        const el = e.target;
        if (!el || el.tagName !== 'INPUT') return;
        if (/^(button|submit|reset|image|file|checkbox|radio|hidden)$/i.test(el.type || '')) return;
        const box = el.closest('[data-mad-block-form]');
        if (!box) return;
        e.preventDefault();
        _submitBlockForm(box);
    });

    document.addEventListener('change', async (e) => {
        const el  = e.target;
        const raw = el.dataset.madChange || '';
        if (!raw) return;
        // Op do servidor que reescreveu o campo com o MESMO valor (lista do
        // combo trocada por setItems, `val` repetido): depends-on e Alpine
        // recebem o `change`, o On Change não — o valor não mudou (fw#139).
        if (e.madSameValue) return;
        const wrapper = _getWrapper(el);
        if (!wrapper) return;
        const { action, params } = _parseAction(raw);

        // Campo mascarado (numeric/money): o browser dispara `change` no input
        // VISÍVEL ANTES do @blur do Alpine gravar o hidden — ler agora manda o
        // valor ANTERIOR pro servidor. Um tick de macrotask basta (o @blur e o
        // $nextTick dele rodam antes de qualquer setTimeout).
        const hidden = _maskedHidden(el);
        if (hidden) await new Promise(r => setTimeout(r, 0));

        // Sempre adiciona o valor do elemento como ULTIMO parametro.
        // Permite tanto data-mad-change="onMethod" (so value) quanto
        // data-mad-change="onMethod(id1, id2)" (extra args + value).
        params.push(hidden ? hidden.value : el.value);
        // Chave do campo: um 503 em repetição deste campo cede a vez ao
        // pedido mais novo dele (fw#347). Campo sem nome nem id não tem chave.
        const fieldKey = el.name || (el.getAttribute && el.getAttribute('name')) || el.id || '';
        await _request(wrapper, action, params, {}, null, {
            dfScope: _dfEditScope(el),
            key: fieldKey ? 'change:' + action + ':' + fieldKey : null,
            // O servidor converte o valor do campo de data para o formato do
            // banco antes de entregá-lo ao método (fw#529).
            changeField: el.name || '',
        });
    });

    document.addEventListener('input', (e) => {
        const el = e.target;
        if (!el.dataset.madModelLive) return;
        // Campo do editor do item (Detail Form): o valor é da linha e não vai no
        // pedido. O <mad-range-field> é `.live` por padrão, e o editor avisa os
        // campos ao montar: cada redesenho disparava o seguinte, sem fim.
        if (el.closest('[data-df-fields]')) return;
        const wrapper = _getWrapper(el);
        if (!wrapper) return;
        if (!_debouncedHandlers.has(el)) {
            _debouncedHandlers.set(el, _debounce(w => _request(w, '', []), CONFIG.debounceDelay));
        }
        _debouncedHandlers.get(el)(wrapper);
    });

    // Valor do oculto (numeric/money) quando a pessoa entra no campo — é a
    // referência "do servidor" dele no redesenho (ver _fieldBaseline, fw#384).
    document.addEventListener('focusin', (e) => {
        const box = e.target && e.target.closest ? e.target.closest('.mad-field') : null;
        if (!box || !box.closest('form[data-mad-submit], [data-mad-block-form]')) return;
        box.querySelectorAll('input[type="hidden"][name]').forEach(h => {
            if (!_fieldBaseline.has(h)) _fieldBaseline.set(h, h.value);
        });
    }, true);

    // ── Init ─────────────────────────────────────────────────────────────────

    function _initAll() {
        document.querySelectorAll('[mad-component]').forEach(_initLoadingElements);
        // Forms MAD não usam validação HTML nativa: o servidor valida, e o
        // obrigatório vazio é segurado no submit (_madWhen.blockSubmit)
        document.querySelectorAll('form[data-mad-submit]').forEach(f => f.setAttribute('novalidate', ''));
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', _initAll);
    } else {
        _initAll();
    }

    // ── API pública ──────────────────────────────────────────────────────────

    return {
        configure(options = {}) { Object.assign(CONFIG, options); },

        /**
         * Wrapper [mad-component] dono de um elemento — atravessa teleports
         * (drawer/modal). Exposto pro Mad.call usar o mesmo critério.
         */
        resolveWrapper(el) { return el ? _getWrapper(el) : null; },

        /**
         * `closest('[mad-component]')` que atravessa teleports, SEM o fallback
         * "primeiro componente da página" do resolveWrapper — null quando o
         * elemento não pertence a componente nenhum.
         */
        closestComponent(el) { return el ? _closestAcross(el, '[mad-component]') : null; },

        /**
         * Envia o formulário MAD `el` como o botão de envio faria: o
         * <form data-mad-submit> ou o formulário de um <mad-db-blocks>
         * (um div, que não recebe `submit` dentro de outro form — fw#466).
         */
        submit(el) { return el ? _submitForm(el) : Promise.resolve(); },

        /**
         * Raízes DOM do componente: o wrapper + os painéis que ele teleportou
         * pro <body> (drawer). Usado pelo Mad.applyOps para escopar alvos.
         */
        componentRoots(wrapper) { return wrapper ? _componentRoots(wrapper) : []; },

        /** Nós do componente que casam `sel`, incluindo os teleportados. */
        componentNodes(wrapper, sel) { return wrapper ? _componentNodes(wrapper, sel) : []; },

        /**
         * Listas do componente (`[data-mad-df-name]`, `[data-mad-fl-name]`),
         * inclusive as de um painel teleportado. Usado pelos coletores
         * (_madCollectDetailForms / _madCollectFieldLists).
         */
        ownedNodes(wrapper, sel) { return _ownedNodes(wrapper, sel); },

        /**
         * Aplica um op de lista (fl_rows / df_add / df_delete / df_display /
         * df_field_error) no componente. Usado pelo Mad.applyOps no redesenho
         * completo — o mesmo código do caminho parcial. True = era op de lista.
         */
        applyListOp(op, wrapper) { return wrapper ? _applyListOp(op, wrapper) : false; },

        /**
         * Ops de uma resposta do wire recebida FORA do _request (POSTs diretos
         * do mad-ui.js): mesmas regras do caminho parcial — `bind` incluído.
         */
        applyOps(ops, wrapper) { if (wrapper) _applyWireOps(ops, wrapper); },

        /**
         * Chama a ação do componente. `models` ({nome: valor}) vai junto dos
         * campos da tela em `mad_model` e vence o de mesmo nome — é por onde
         * os campos do diálogo (MadConfirm::field) chegam ao MadForm da ação.
         *
         * Resolve com o desfecho da chamada (`{ ok, reason }`, ver _requestNow)
         * depois que a resposta foi aplicada; `undefined` sem componente.
         *
         * Sem resposta do servidor o wire avisa o usuário; `options.quietNetwork`
         * cala esse aviso para quem dá o seu próprio a partir do desfecho.
         *
         * `options.background` marca a chamada AUTOMÁTICA (atualização
         * periódica): sem resposta do servidor ela não abre aviso nem repete
         * por conta própria — devolve o desfecho na hora, e quem chamou decide
         * (ver `reconnect`).
         *
         * `options.discardIf: () => bool` — SÓ para pedido sem efeito (leitura,
         * como a releitura do auto-refresh): conferido quando a resposta chega,
         * antes de aplicar qualquer coisa. Verdadeiro → a resposta é jogada
         * fora (nem op, nem `mad-state`, nem HTML) e resolve `{ ok: false,
         * reason: 'discarded' }`; quem chamou relê depois. O servidor já rodou
         * a ação: chamada que grava NUNCA usa isto — a tela ficaria com o
         * estado de antes da gravação (fw#660/#615).
         *
         * `options.key` marca o que a chamada grava (ex.: `'peso:' + id`): se
         * o app responder 503 e, durante a repetição automática, sair outra
         * chamada do componente com a mesma chave, esta desiste e resolve
         * `{ ok: false, reason: 'superseded' }` — a mais nova leva o valor
         * atual, e o valor velho não chega ao servidor depois dela.
         *
         * `options.seq: true` (com `key`) vale também entre abas e janelas: a
         * chamada leva um carimbo da hora da edição e o servidor recusa a
         * gravação mais velha que chega depois da mais nova da mesma chave —
         * resolve `{ ok: false, reason: 'stale' }` sem rodar a ação, com um
         * aviso na tela (`options.quietStale` cala o aviso). A chave tem de
         * dizer o registro e o campo (`'peso:' + id`).
         */
        /**
         * Mostra `el` ocupado (spinner + aria-busy) até `run` terminar — para
         * quem chama o wire por conta própria a partir de um botão (ação da
         * grade com `confirm=`, fw#314). Devolve `run`.
         */
        busy(el, run) { return _markBusy(el, run); },

        async call(idOrEl, action = '', params = [], models = {}, options = {}) {
            const wrapper = typeof idOrEl === 'string'
                ? document.querySelector(`[mad-id="${idOrEl}"]`)
                : (_getWrapper(idOrEl) || idOrEl);
            const extra = models && typeof models === 'object' && !Array.isArray(models) ? models : {};
            const opts  = options && options.quietNetwork ? { quietNetwork: true } : {};
            if (options && options.background) opts.background = true;
            if (options && typeof options.discardIf === 'function') opts.discardIf = options.discardIf;
            if (options && options.key != null && options.key !== '') opts.key = String(options.key);
            if (options && options.seq) opts.seq = true;
            if (options && options.quietStale) opts.quietStale = true;
            // Linha da Lista de itens que pediu (ação da linha): `fl_val` cai nela.
            if (options && options.flRow) opts.flRow = options.flRow;
            if (wrapper) return await _request(wrapper, action, params, extra, null, opts);
        },

        /**
         * Tela que se atualiza sozinha e ficou sem resposta: mostra a faixa
         * "Sem conexão com o servidor. Nova tentativa em N s." (com "Tentar
         * agora") e repete `attempt()` até dar certo. `attempt` devolve o
         * desfecho de um `MadWire.call(…, { background: true })`.
         *
         *   options.waits   segundos entre as tentativas (a última se repete); padrão [15, 30, 60]
         *   options.reason  desfecho da falha que abriu a reconexão ('network', 'unavailable'…)
         *   options.alive   () => bool — falso encerra (a tela saiu da página)
         *   options.key     uma reconexão por chave
         *
         * Resolve `{ ok: true }` quando o servidor respondeu.
         */
        reconnect(attempt, options = {}) { return _reconnect(attempt, options); },

        /**
         * call() que não se repete: enquanto um pedido com a mesma `key` está
         * na fila ou em voo neste componente, o repetido é descartado e quem
         * chamou recebe a promise do pendente. Para clique que abre formulário
         * (agenda, Gantt): o duplo clique mandava dois pedidos, a fila rodava
         * os dois e cada resposta abria uma cortina lateral. Quando a resposta
         * chega, o Mad.overlay já pôs o "Aguarde" por cima da tela.
         */
        callOnce(idOrEl, action = '', params = [], key = action) {
            const wrapper = typeof idOrEl === 'string'
                ? document.querySelector(`[mad-id="${idOrEl}"]`)
                : (_getWrapper(idOrEl) || idOrEl);
            if (!wrapper) return Promise.resolve();
            let pending = _onceByWrapper.get(wrapper);
            if (!pending) { pending = new Map(); _onceByWrapper.set(wrapper, pending); }
            if (pending.has(key)) return pending.get(key);
            const run = _request(wrapper, action, params, {});
            const release = () => { if (pending.get(key) === run) pending.delete(key); };
            run.then(release, release);
            pending.set(key, run);
            return run;
        },

        /**
         * Põe `job(wrapper)` na fila do componente — a MESMA do call() / set()
         * / refresh(). Para quem fala com o wire por conta própria (eventos e
         * cascata do <mad-field-list>, em mad-ui.js): sem a fila, dois pedidos
         * corriam em paralelo e valia a resposta que chegasse por último, não
         * a do último pedido. `job` roda quando os pedidos anteriores do
         * componente terminaram, recebe o wrapper atual (o morph pode ter
         * trocado o nó) e devolve uma promise; o seguinte espera ela.
         */
        enqueue(idOrEl, job) {
            const wrapper = typeof idOrEl === 'string'
                ? document.querySelector(`[mad-id="${idOrEl}"]`)
                : idOrEl;
            if (!wrapper || typeof job !== 'function') return Promise.resolve();
            const madId = wrapper.getAttribute ? wrapper.getAttribute('mad-id') : null;
            const prev  = _inflightByWrapper.get(_queueKey(wrapper)) || Promise.resolve();
            const run   = prev.then(() => {
                let target = wrapper;
                if (target.isConnected === false && madId) {
                    target = document.querySelector(`[mad-id="${madId}"]`) || target;
                }
                return job(target);
            });
            _queueTail(wrapper, run);
            return run;
        },

        /**
         * Seta prop(s) programaticamente e re-renderiza.
         *   MadWire.set(el, 'periodo', 'dia')
         *   MadWire.set(el, { periodo: 'dia', categoria: 'todas' })
         */
        async set(idOrEl, propOrObj, value) {
            const wrapper = typeof idOrEl === 'string'
                ? document.querySelector(`[mad-id="${idOrEl}"]`)
                : (_getWrapper(idOrEl) || idOrEl);
            if (!wrapper) return;
            const models = typeof propOrObj === 'object' ? propOrObj : { [propOrObj]: value };
            await _request(wrapper, '', [], models);
        },

        /**
         * Envia models atuais e re-renderiza o componente.
         * MadWire.refresh(el)
         */
        async refresh(idOrEl) {
            const wrapper = typeof idOrEl === 'string'
                ? document.querySelector(`[mad-id="${idOrEl}"]`)
                : (_getWrapper(idOrEl) || idOrEl);
            if (wrapper) await _request(wrapper);
        },

        /** Relê a tela por trás de uma camada que gravou e fechou, sem mexer no formulário dela. */
        refreshBehind(el) { return _refreshBehind(el); },

        /**
         * Reesconde [data-mad-loading] (e mostra [data-mad-loading-remove]) sob
         * `root` — chamar depois de injetar HTML novo via innerHTML (SPA nav,
         * Mad._reinit) que NUNCA passou pelo morph/_setLoading desta engine.
         * Sem isso o "Gerando…" (mad:loading) fica visível junto com o label
         * normal (mad:loading.remove) na primeira renderização da página.
         */
        initLoadingElements(root) { _initLoadingElements(root || document); },
    };

})();

// Também no `window` (fw#361): `const` de script clássico não vira propriedade
// do `window`, e o código que testava `window.MadWire` (de terceiros ou antigo)
// ficava morto, sem erro.
if (typeof window !== 'undefined' && !window.MadWire) window.MadWire = MadWire;
