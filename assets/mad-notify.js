/* ============================================================
   MadEcho — a conexão ao vivo (Reverb) que chat, correio e avisos dividem.

     · MadEcho.connect(reverb, csrf)  → a instância do Echo daquele servidor. Uma
       conexão por página, não uma por recurso.
     · MadEcho.afterContent(fn)       → roda fn quando o conteúdo da tela chegou
       (`mad:navigated`), ou no teto de tempo se a tela não avisar.

   Cada canal privado precisa da autorização do servidor, e o cliente do Reverb
   faz um pedido por canal. Aqui os canais assinados no mesmo instante vão juntos
   em `/broadcasting/auth-batch`; quem decide cada um continua sendo a rota de
   sempre, e um canal recusado não atrapalha os outros. App sem a rota em lote
   (rotas em cache de uma versão anterior) segue com um pedido por canal.
   ============================================================ */
(function () {
    'use strict';

    if (window.MadEcho) return;

    var AUTH       = '/broadcasting/auth';
    var AUTH_NOTIF = '/broadcasting/auth-notifications';
    var AUTH_BATCH = '/broadcasting/auth-batch';

    var CONTENT_WAIT_MS = 2500;  // teto da espera pelo conteúdo da tela
    var JOIN_MS         = 25;    // janela em que os canais se juntam
    var MAX_CHANNELS    = 100;   // BroadcastAuthBatchController::MAX

    var shared = {};             // conexão por servidor (chave + endereço)

    // ── espera do conteúdo ────────────────────────────────────────────────
    var waiting = [], contentIn = false;

    window.addEventListener('mad:navigated', function arrived() {
        contentIn = true;
        window.removeEventListener('mad:navigated', arrived);
        waiting.splice(0).forEach(function (fn) {
            try { fn(); } catch (e) { console.error('[MadEcho]', e); } // um recurso não segura os outros
        });
    });

    function afterContent(fn) {
        if (contentIn) { fn(); return; }
        var timer = null, done = false;
        var once = function () {
            if (done) return;
            done = true;
            clearTimeout(timer);
            fn();
        };
        timer = setTimeout(once, CONTENT_WAIT_MS);
        waiting.push(once);
    }

    // ── autorização dos canais ────────────────────────────────────────────

    /** Token da página: o do <head> acompanha o login refeito sem recarregar. */
    function headersFor(csrf) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': (meta && meta.content) || csrf || '',
            'X-Requested-With': 'XMLHttpRequest',
        };
    }

    function denied(status) {
        var err = new Error('Canal ao vivo não autorizado (HTTP ' + status + ')');
        err.status = status;
        return err;
    }

    function authorizerFor(base, csrf) {
        var queue = [], timer = null, batchMissing = false;

        function single(item) {
            var path = item.channel.indexOf('private-notifications.') === 0 ? AUTH_NOTIF : AUTH;
            var body = new URLSearchParams();
            body.append('socket_id', item.socket);
            body.append('channel_name', item.channel);
            fetch(base + path, { method: 'POST', headers: headersFor(csrf), body: body, credentials: 'same-origin' })
                .then(function (res) {
                    if (!res.ok) throw denied(res.status);
                    return res.json();
                })
                .then(function (data) { item.done(null, data); }, function (err) { item.done(err, null); });
        }

        function together(items) {
            if (batchMissing || items.length === 1) { items.forEach(single); return; }

            var headers = headersFor(csrf);
            headers['Content-Type'] = 'application/json';
            fetch(base + AUTH_BATCH, {
                method: 'POST',
                headers: headers,
                credentials: 'same-origin',
                body: JSON.stringify({ channels: items.map(function (i) { return { channel_name: i.channel, socket_id: i.socket }; }) }),
            }).then(function (res) {
                if (res.status === 404 || res.status === 405) batchMissing = true;
                if (!res.ok) throw denied(res.status);
                return res.json();
            }).then(function (data) {
                var results = data && data.results;
                if (!results || results.length !== items.length) throw denied(500);
                return results;
            }).then(function (results) {
                items.forEach(function (item, i) {
                    var r = results[i] || {};
                    if (r.status === 200 && r.data) item.done(null, r.data);
                    else item.done(denied(r.status || 403), null);
                });
            }, function (err) {
                // Sessão expirada, token ou limite de pedidos valem para todos. O
                // resto é problema do lote: cada canal tenta a rota dele.
                if ([401, 403, 419, 429].indexOf(err && err.status) !== -1) {
                    items.forEach(function (item) { item.done(err, null); });
                } else {
                    items.forEach(single);
                }
            });
        }

        function flush() {
            timer = null;
            var items = queue.splice(0);
            while (items.length) together(items.splice(0, MAX_CHANNELS));
        }

        return function (channel) {
            return {
                authorize: function (socketId, callback) {
                    queue.push({ channel: channel.name, socket: socketId, done: callback });
                    if (timer === null) timer = setTimeout(flush, JOIN_MS);
                },
            };
        };
    }

    // ── conexão ───────────────────────────────────────────────────────────

    /** null sem a biblioteca do Echo ou sem servidor configurado. */
    function connect(rv, csrf) {
        if (!rv || !rv.key || typeof window.Echo !== 'function') return null;

        var endpoint = rv.authEndpoint || AUTH;
        var options = {
            broadcaster: 'reverb',
            key: rv.key,
            wsHost: rv.host,
            wsPort: rv.port,
            wssPort: rv.port,
            forceTLS: (rv.scheme === 'https'),
            enabledTransports: ['ws', 'wss'],
            namespace: 'App.Events',
            authEndpoint: endpoint,
            auth: { headers: { 'X-CSRF-TOKEN': csrf || '', 'X-Requested-With': 'XMLHttpRequest' } },
        };

        // App com endereço de autorização próprio: conexão só dele, como sempre foi.
        var m = /^(.*)\/broadcasting\/auth(?:-notifications)?$/.exec(endpoint);
        if (!m) return new window.Echo(options);

        var id = [rv.key, rv.host, rv.port, rv.scheme, m[1]].join('|');
        if (!shared[id]) {
            options.authorizer = authorizerFor(m[1], csrf);
            shared[id] = new window.Echo(options);
        }
        return shared[id];
    }

    window.MadEcho = { connect: connect, afterContent: afterContent };
})();

/* ============================================================
   MadNotify — classe JS fina das notificações (sino do notch header).
   FONTE: packages/mad-framework/assets/mad-notify.js
   Servido em public/lib/mad/mad-notify.js (composer mad:sync) e carregado UMA vez
   em libraries.html. Auto-boot a partir de window.__NOTIFY_BOOT__ (injetado no
   layout pelo ShellViewModel::notifyBoot).

   Responsabilidades (o resto é server-driven):
     · realtime: assinar canal privado notifications.{id} (Reverb/Echo) → badge +
       toast + refresh do dropdown do sino
     · open(id): abrir o detalhe (NotificationView) e reatualizar o sino
     · markAllRead(): POST /app/notifications/mark-all-read + refresh

   Reverb DESLIGADO (ou Echo ausente) → só o polling do MadTemplate atualiza o
   sino (degradação graciosa: "funciona com Reverb e/ou polling").
   ============================================================ */
(function () {
    'use strict';

    var S = {
        cfg: null,
        echo: null,
        echoBound: null,   // canal já assinado (evita assinatura dupla)
        echoWait: false,   // esperando o conteúdo da tela para conectar
    };

    function refreshMenu() {
        if (typeof MadTemplate !== 'undefined' && MadTemplate.updateNotificationsMenu) {
            try { MadTemplate.updateNotificationsMenu(); } catch (e) {}
        }
    }

    function badgeEl() {
        return document.querySelector('#envelope_notifications .ball-notice');
    }

    var MadNotify = {

        /** Chamado pelo auto-boot (idempotente). */
        init: function (cfg) {
            S.cfg = cfg || S.cfg || {};
            this.deferEcho();
        },

        /**
         * Conecta o canal ao vivo quando o conteúdo da tela chegou, ou no teto de
         * tempo do MadEcho: autenticar o canal é um pedido ao servidor e não deve
         * disputar a fila com o conteúdo que o usuário está esperando.
         */
        deferEcho: function () {
            var rv = S.cfg && S.cfg.reverb;
            if (!rv || !rv.key || S.echoBound || S.echoWait) return;

            var self = this;
            S.echoWait = true;
            window.MadEcho.afterContent(function () {
                S.echoWait = false;
                self.setupEcho();
            });
        },

        /** Abre o detalhe de uma notificação e reatualiza o sino (abrir = ler). */
        open: function (id) {
            if (window.Mad && Mad.go) {
                Mad.go('NotificationView', 'onOpen', { id: id });
            }
            setTimeout(refreshMenu, 450); // após marcar lida no servidor
        },

        /** Marca todas como lidas (link do header do dropdown). */
        markAllRead: function () {
            var csrf = (S.cfg && S.cfg.csrf)
                || (document.querySelector('meta[name="csrf-token"]') || {}).content
                || '';
            // Resolve contra o <base> do documento (nunca "/" fixo): sob
            // `Alias /projeto` o app roda em subpath e a rota absoluta cairia
            // fora dele. Na raiz o resultado e identico ao anterior.
            var url = new URL('app/notifications/mark-all-read', document.baseURI).href;
            fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function () { refreshMenu(); }).catch(function () {});
            return false;
        },

        /** Atualização otimista do badge (o refresh do menu traz a contagem autoritativa). */
        bumpBadge: function (count) {
            var b = badgeEl();
            if (!b) return;
            if (typeof count === 'number') {
                b.textContent = count;
                b.setAttribute('data-count', count);
            }
            b.classList.add('pop');
            setTimeout(function () { b.classList.remove('pop'); }, 360);
        },

        // ── toast client-side (realtime) ──────────────────────────────────────

        toast: function (text) {
            if (!text) return;
            var wrap = document.getElementById('madNotifyToasts');
            if (!wrap) {
                wrap = document.createElement('div');
                wrap.id = 'madNotifyToasts';
                wrap.style.cssText = 'position:fixed;top:16px;right:16px;z-index:99999;display:flex;flex-direction:column;gap:8px;';
                document.body.appendChild(wrap);
            }
            var t = document.createElement('div');
            t.style.cssText = 'background:var(--mad-surface,#fff);color:var(--mad-text,#111);border:1px solid var(--mad-border,#e5e7eb);box-shadow:0 6px 24px rgba(0,0,0,.12);border-radius:10px;padding:10px 14px;font-size:13px;max-width:320px;opacity:0;transform:translateY(-6px);transition:all .2s;';
            t.textContent = text;
            wrap.appendChild(t);
            requestAnimationFrame(function () { t.style.opacity = '1'; t.style.transform = 'none'; });
            setTimeout(function () {
                t.style.opacity = '0';
                setTimeout(function () { t.remove(); }, 220);
            }, 4500);
        },

        // ── realtime (Reverb/Echo) ────────────────────────────────────────────

        setupEcho: function () {
            var rv = S.cfg && S.cfg.reverb;

            // window.Echo é a CLASSE (build IIFE do laravel-echo); instanciamos uma vez.
            if (!rv || !rv.key || typeof window.Echo !== 'function' || !S.cfg.meId) {
                return; // sem Reverb → só polling
            }

            var channel = 'notifications.' + S.cfg.meId;
            if (S.echoBound === channel) return; // já assinado nesta sessão

            try {
                if (!S.echo) {
                    // A conexão que chat, correio e avisos dividem (MadEcho); um Echo
                    // já aberto por código do app tem preferência.
                    if (window.MadMailEcho) {
                        S.echo = window.MadMailEcho;
                    } else if (window.Echo && typeof window.Echo.private === 'function') {
                        S.echo = window.Echo;
                    } else {
                        S.echo = window.MadEcho.connect({
                            key: rv.key, host: rv.host, port: rv.port, scheme: rv.scheme,
                            authEndpoint: rv.authEndpoint || '/broadcasting/auth-notifications',
                        }, S.cfg.csrf);
                    }
                    window.MadNotifyEcho = S.echo;
                }

                var self = this;
                S.echo.private(channel).listen('.MadNotificationReceived', function (e) {
                    self.bumpBadge(e && typeof e.unread_count === 'number' ? e.unread_count : undefined);
                    self.toast((e && e.title) ? e.title : '');
                    refreshMenu();
                });
                S.echoBound = channel;
            } catch (err) {
                // Reverb indisponível → segue só no polling.
            }
        },
    };

    window.MadNotify = MadNotify;

    // Auto-boot a partir do blob global injetado no layout.
    function boot() {
        if (window.__NOTIFY_BOOT__) {
            MadNotify.init(window.__NOTIFY_BOOT__);
        }
    }
    if (document.readyState !== 'loading') boot();
    else document.addEventListener('DOMContentLoaded', boot);
})();
