@php
    $id      = $id      ?? '';
    $title   = $title   ?? '';
    // Fórum #621: opt-in por tela com protected static string $titleIcon.
    $icon    = $icon    ?? '';
    $size    = $size    ?? 'lg';
    // Igual à gaveta: tela em modal não fecha no clique fora (opt-in por tela:
    // protected static bool $closeOnBackdrop = true).
    $closeOnBackdrop = (bool) ($closeOnBackdrop ?? false);
    // Igual à gaveta: opt-in por tela com protected static bool $confirmDiscard = true.
    $confirmClose = (bool) ($confirmClose ?? false);
    // Fórum #245: opt-in por tela com protected static bool $draggable = true.
    $draggable = (bool) ($draggable ?? false);
    // Fórum #493: opt-in por tela com protected static string $modalPosition = 'top'.
    $position  = ($position ?? 'center') === 'top' ? 'top' : 'center';
    $help    = $help    ?? '';
    // Para onde a camada que É a tela volta ao fechar (fw#638):
    // {class, method, url} ou null (MadComponentWrapper::returnTo).
    $back    = $back    ?? null;
    $wrapId  = 'madwrap-' . preg_replace('/[^a-z0-9]/', '-', strtolower($id));
@endphp
<div id="{{ $wrapId }}" data-mad-wrapper="modal"@if($back) data-mad-back="{{ json_encode($back, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"@endif>
    <mad-modal :name="$id" :title="$title" :icon="$icon" :size="$size" :close-on-backdrop="$closeOnBackdrop" :confirm-close="$confirmClose" :draggable="$draggable" :position="$position" :help="$help">
        {!! $content !!}
    </mad-modal>
</div>
<script>
(function () {
    var wrap = document.getElementById('{{ $wrapId }}');
    if (!wrap) return;

    // Remove instâncias anteriores da mesma modal
    document.querySelectorAll('#{{ $wrapId }}').forEach(function (el) {
        if (el !== wrap) el.remove();
    });

    // A janela que É a tela (aberta pela URL, ou rota aberta pelo menu) nasce
    // dentro do conteúdo e sobe para o body: a troca de tela não a levava junto
    // e ela ficava por cima da tela seguinte (fw#393). Fecha quando a rota muda.
    var host = wrap.parentNode;
    var routeLayer = !!(host && host.closest && host.closest('#mad_main, .mad-tab-pane, .mad-tab-panes'));
    // Onde ela nasceu: o lápis da listagem que reabre esta mesma tela (fórum
    // #575) põe a nova ali, para ela herdar o papel de tela (Mad.go).
    if (routeLayer) wrap._madRouteHost = host;
    var back = null;
    try { back = JSON.parse(wrap.getAttribute('data-mad-back') || 'null'); } catch (e) { back = null; }

    // Move para o body — ignora onde o framework inseriu
    document.body.appendChild(wrap);

    // z-index empilhado
    window._madOverlayDepth = (window._madOverlayDepth || 1000) + 10;
    var overlay = wrap.querySelector('.mad-modal-overlay');
    if (overlay) overlay.style.zIndex = window._madOverlayDepth;

    // Remove do DOM após fechar (aguarda transição)
    function onClose(e) {
        if (e.detail && e.detail.name === '{{ $id }}' && e.detail.action === 'close') {
            window.removeEventListener('madmodal', onClose);
            window.removeEventListener('mad:navigated', onRouteChange);
            window.removeEventListener('mad:tab-activated', onRouteChange);
            window._madOverlayDepth = Math.max(1000, (window._madOverlayDepth || 1010) - 10);
            setTimeout(function () { wrap.remove(); }, 300);
            // Fechou sem trocar de rota (Salvar com close, X, Esc, Cancelar):
            // sem tela por trás, a página ficava vazia (fw#638). O mad.js
            // volta para a tela de origem.
            if (routeLayer && window.Mad && typeof Mad.routeLayerClosed === 'function') {
                Mad.routeLayerClosed(routePath, back, host);
            }
        }
    }
    window.addEventListener('madmodal', onClose);

    // A rota é lida no tick seguinte: o pushState da navegação vem logo depois
    // do evento (e da própria abertura, quando o menu abre a rota da janela).
    var routePath = null;
    function onRouteChange() {
        setTimeout(function () {
            if (routePath === null || !wrap.isConnected) return;
            if (window.location.pathname !== routePath) {
                window.dispatchEvent(new CustomEvent('madmodal', { detail: { name: '{{ $id }}', action: 'close' } }));
            }
        }, 0);
    }
    if (routeLayer) {
        setTimeout(function () { routePath = window.location.pathname; }, 0);
        window.addEventListener('mad:navigated', onRouteChange);
        window.addEventListener('mad:tab-activated', onRouteChange);
    }

    if (window.Alpine) Alpine.initTree(wrap);
    if (window.lucide) lucide.createIcons();
    // Sequencia unica de init de campo — ver _madEnergizeFields (mad-ui.js).
    // Esta lista tinha SO os selects: form aberto em modal ficava sem mascara,
    // force-case, db-search e select-check.
    if (typeof _madEnergizeFields === 'function') _madEnergizeFields(wrap);
    // JS próprio da tela (data-mad-js, fórum #358): o conteúdo acabou de subir
    // para o <body> (x-teleport). Sem o mad.js ou o app.js ainda (página
    // carregada direto), quem liga é o DOMContentLoaded do mad.js.
    if (window.Mad && typeof Mad.initScreenJs === 'function') { try { Mad.initScreenJs(document); } catch (e) {} }
    window.dispatchEvent(new CustomEvent('madmodal', { detail: { name: '{{ $id }}', action: 'open' } }));
})();
</script>
