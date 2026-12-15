/**
 * Appels AJAX WordPress des écrans famille, intervenants et calendrier
 * d'administration (frontend, portal, planning-2, sidscm,
 * admin-calendar-v2), pour qu'une même panne y produise le même échec.
 * psc-message-notifications.js garde son propre fetch() : interrogation
 * en arrière-plan, dont l'échec reste silencieux.
 *
 * Trois garanties, ici, quelle que soit la panne :
 *
 *   - une réponse illisible (page d'erreur PHP, coupure en cours de
 *     transfert) devient un échec propre, jamais une exception de parsing
 *     remontée telle quelle ;
 *   - une panne réseau devient elle aussi un échec structuré, portant le
 *     code « network », pour que l'appelant propose de réessayer ;
 *   - le « -1 » de check_ajax_referer() (nonce expiré, page restée ouverte
 *     plus de 12 à 24 h) porte le code « expired » : seul un rechargement
 *     de la page en sort.
 *
 * Deux formes sont proposées parce que les écrans en attendent deux :
 * envelope() rend toujours { success, data } et ne rejette jamais ;
 * data() rend directement data et rejette si le serveur a refusé.
 */
(function () {
    'use strict';

    var readonlyAnnounced = false;

    function readonlyRoot() {
        return document.querySelector('[data-psc-readonly="1"]');
    }

    function readonlyLabel() {
        return window.PSC && window.PSC.i18n && window.PSC.i18n.readonly_attempt
            ? window.PSC.i18n.readonly_attempt
            : 'Mode consultation : modification impossible';
    }

    function announceReadonly() {
        if (readonlyAnnounced) return;
        var region = document.getElementById('psc-readonly-live');
        if (!region) return;
        region.textContent = readonlyLabel();
        readonlyAnnounced = true;
    }

    function isReadAction(action) {
        var allowed = window.PSC && Array.isArray(window.PSC.read_actions)
            ? window.PSC.read_actions
            : ['psc_load_month', 'psc_menu_week', 'psc_message_notifications'];
        return allowed.indexOf(action) !== -1;
    }

    function blocksAction(action) {
        return !!readonlyRoot() && !!action && !isReadAction(action);
    }

    function markControl(control) {
        if (!control) return;
        control.dataset.pscReadonlyControl = '1';
        control.setAttribute('aria-disabled', 'true');
        if ('disabled' in control) control.disabled = true;
    }

    function send(url, params) {
        if (blocksAction(params && params.action)) {
            announceReadonly();
            return Promise.resolve({
                success: false,
                data: {
                    code: 'impersonation_readonly',
                    message: window.PSC && window.PSC.i18n
                        ? window.PSC.i18n.impersonation_readonly
                        : readonlyLabel()
                }
            });
        }

        var body = new URLSearchParams();
        Object.keys(params || {}).forEach(function (k) {
            if (params[k] !== undefined && params[k] !== null) body.set(k, params[k]);
        });

        return fetch(url, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            // La requête va au bout même si la page se ferme : une écriture
            // partie (ou vidée de la file au pagehide) n'est pas perdue. Le
            // navigateur plafonne keepalive à 64 Ko : au-delà (long message),
            // envoi ordinaire.
            keepalive: body.toString().length < 60000,
            // Permet au serveur de reconnaître un appel AJAX.
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (res) {
            return res.json().then(function (json) {
                return json === -1 ? { success: false, data: { code: 'expired' } } : json;
            }, function () {
                return { success: false, data: { code: 'generic' } };
            });
        }).catch(function () {
            return { success: false, data: { code: 'network' } };
        });
    }

    window.PscAjax = {

        /** Toujours { success, data }. Ne rejette jamais. */
        envelope: function (url, params) {
            return send(url, params).then(function (json) {
                if (!json || typeof json !== 'object') {
                    return { success: false, data: { code: 'generic' } };
                }
                if (!json.data) json.data = {};
                return json;
            });
        },

        /**
         * Rend data, ou rejette avec une Error portant l'enveloppe reçue
         * dans .data — forme attendue par les écrans qui enchaînent sur
         * un .catch().
         */
        data: function (url, params) {
            return this.envelope(url, params).then(function (json) {
                if (!json.success) {
                    var err = new Error('psc_ajax_failed');
                    err.data = json;
                    throw err;
                }
                return json.data;
            });
        }
    };

    // Partagé par les scripts du portail : une seule détection, une seule
    // annonce et le même marquage accessible pour tous les contrôles.
    window.PscReadonly = {
        active: function () { return !!readonlyRoot(); },
        announce: announceReadonly,
        markControl: markControl
    };

    /* ---------- Traduction (RED-11) ---------- */

    /**
     * Remplace les marqueurs d'une chaîne traduite côté serveur :
     * numérotés (%1$s, %2$s — l'ordre peut changer d'une langue à
     * l'autre), puis simples (%s, remplacés dans l'ordre des arguments).
     * Écrite auparavant cinq fois, dont une seule gérait « %1$s ».
     */
    function format(s, args) {
        s = s.replace(/%(\d+)\$s/g, function (m, n) {
            var v = args[parseInt(n, 10) - 1];
            return v === undefined ? m : String(v);
        });
        args.forEach(function (v) { s = s.replace('%s', String(v)); });
        return s;
    }

    /**
     * Fabrique la fonction t('cle', args…) d'un écran. dict est lu à
     * chaque appel (fonction) : l'objet injecté par wp_localize_script()
     * peut être imprimé après ce script. Clé inconnue : chaîne vide.
     */
    function translator(dict) {
        return function (key) {
            var strings = typeof dict === 'function' ? dict() : dict;
            var s = (strings && strings[key]) || '';
            return format(s, Array.prototype.slice.call(arguments, 1));
        };
    }

    window.PscI18n = { format: format, translator: translator };

    /* ---------- Portail famille (RED-11) ---------- */

    // Socle des scripts du portail (frontend.js, planning-2.js, portal.js,
    // guest.js), qui en portaient chacun une copie. window.PSC est injecté
    // par Psc_Frontend::assets() sur le handle psc-frontend : il est lu à
    // l'appel, jamais au chargement de ce fichier.
    function portalConfig() {
        return window.PSC || {};
    }

    var portalT = translator(function () { return portalConfig().i18n; });

    /**
     * Appel AJAX du portail : jetons (nonce WordPress et jeton de la
     * famille), puis defaults, puis payload. Rend toujours { success, data }.
     */
    function portalPost(payload, defaults) {
        var cfg = portalConfig();
        var params = { nonce: cfg.nonce, parent_nonce: cfg.parent_nonce || '' };
        [defaults, payload].forEach(function (src) {
            Object.keys(src || {}).forEach(function (k) { params[k] = src[k]; });
        });
        return window.PscAjax.envelope(cfg.ajax_url, params);
    }

    /** Message du serveur, sinon libellé du code, sinon celui de fallback. */
    function messageFor(res, fallback) {
        if (res && res.data && res.data.message) return res.data.message;
        var strings = portalConfig().i18n || {};
        var code = res && res.data && res.data.code;
        return strings[code] || strings[fallback] || portalT('generic');
    }

    /**
     * Erreur annoncée (role="alert") dans la cellule du contrôle, retirée
     * au bout de 7 s. opts.within : sélecteur du conteneur (par défaut la
     * cellule td, à défaut th) ; opts.testid : data-testid du message.
     */
    function notice(el, message, opts) {
        opts = opts || {};
        var cell = opts.within ? el.closest(opts.within) : (el.closest('td') || el.closest('th'));
        if (!cell) return;
        var old = cell.querySelector('.psc-error');
        if (old) old.remove();

        var span = document.createElement('span');
        span.className = 'psc-error';
        span.setAttribute('role', 'alert');
        if (opts.testid) span.setAttribute('data-testid', opts.testid);
        span.textContent = message;
        cell.appendChild(span);
        setTimeout(function () { span.remove(); }, 7000);
    }

    /**
     * Bouton « M'envoyer le récapitulatif » (action psc_confirm) : bouton
     * occupé pendant l'envoi, verdict dans feedback. send : fonction d'envoi
     * de l'écran (par défaut portalPost).
     */
    function confirmation(btn, feedback, send) {
        send = send || portalPost;
        btn.disabled = true;
        var original = btn.textContent;
        btn.textContent = portalT('sending');
        feedback.textContent = '';
        feedback.className = 'psc-confirm-feedback';

        send({ action: 'psc_confirm' }).then(function (res) {
            btn.disabled = false;
            btn.textContent = original;
            if (res && res.success) {
                feedback.className = 'psc-confirm-feedback psc-ok-text';
                feedback.textContent = (res.data && res.data.message) || portalT('summary_sent');
            } else {
                feedback.className = 'psc-confirm-feedback psc-err-text';
                feedback.textContent = messageFor(res, 'generic');
            }
        }).catch(function () {
            btn.disabled = false;
            btn.textContent = original;
            feedback.className = 'psc-confirm-feedback psc-err-text';
            feedback.textContent = portalT('network');
        });
    }

    /* ---------- File d'écritures du planning (affichage optimiste) ---------- */

    // Écritures en attente, toutes files confondues : tant qu'il en reste,
    // le portail porte data-psc-saving="1" (repère des tests) et un lien
    // suivi attend la fin de l'envoi plutôt que d'abandonner une écriture
    // déjà affichée comme faite.
    var savingCount = 0;
    var guardInstalled = false;
    var idleWaiters = [];

    function savingRoot() {
        return document.querySelector('[data-testid="portal-root"]') || document.documentElement;
    }

    function setSaving(delta) {
        savingCount = Math.max(0, savingCount + delta);
        var root = savingRoot();
        if (!root) return;
        if (savingCount > 0) root.setAttribute('data-psc-saving', '1');
        else root.removeAttribute('data-psc-saving');
        if (savingCount === 0) idleWaiters.splice(0).forEach(function (fn) { fn(); });
    }

    function whenIdle(fn) {
        if (savingCount === 0) fn();
        else idleWaiters.push(fn);
    }

    // Lien suivi pendant un envoi (onglet du portail, frise des mois) : la
    // navigation attend la fin des écritures, puis reprend. Les liens
    // internes (#…) et ceux qui ouvrent ailleurs ne sont pas retenus.
    function installNavigationGuard() {
        if (guardInstalled) return;
        guardInstalled = true;
        document.addEventListener('click', function (e) {
            if (savingCount === 0 || e.defaultPrevented || e.button !== 0) return;
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
            if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')) return;
            var href = link.getAttribute('href') || '';
            if (!href || href.charAt(0) === '#') return;
            e.preventDefault();
            e.stopImmediatePropagation();
            whenIdle(function () { window.location.assign(link.href); });
        }, true);
    }

    /**
     * File d'écritures sérialisées : une seule requête en vol, dans l'ordre
     * des clics, pour que chaque réponse (état du mois calculé après SON
     * écriture) arrive dans l'ordre et que la dernière fasse foi.
     *
     * push(key, run) : run() rend une promesse ; il est appelé quand vient
     * son tour. Une tâche de même clé encore en attente (pas encore
     * envoyée) est remplacée plutôt que doublée : deux clics rapides sur
     * la même case ne produisent jamais deux envois identiques. key null :
     * tâche jamais fusionnée (actions de lot).
     */
    function writeQueue() {
        var tasks = [];
        var keys = {};
        var busy = false;
        installNavigationGuard();

        // Rechargement, retour arrière ou fermeture moins d'une seconde
        // après une série de clics : les écritures encore en file partent
        // toutes tout de suite (keepalive les laisse aboutir après la
        // fermeture). Leur ordre n'est plus garanti, mais chacune porte sa
        // propre case : rien n'est perdu. Chaque envoi libère son repère
        // d'enregistrement à sa réponse (page restaurée du cache arrière).
        window.addEventListener('pagehide', function () {
            var pending = tasks;
            tasks = [];
            keys = {};
            pending.forEach(function (task) {
                var release = function () { setSaving(-1); };
                var p;
                try {
                    p = Promise.resolve(task.run());
                } catch (err) {
                    p = Promise.resolve();
                }
                p.then(release, release);
            });
        });

        function next() {
            if (busy) return;
            var task = tasks.shift();
            if (!task) return;
            if (task.key !== null) delete keys[task.key];
            busy = true;
            var done = function () {
                busy = false;
                setSaving(-1);
                next();
            };
            var p;
            try {
                p = Promise.resolve(task.run());
            } catch (err) {
                p = Promise.resolve();
            }
            p.then(done, done);
        }

        return {
            push: function (key, run) {
                key = key === undefined ? null : key;
                if (key !== null && keys[key]) {
                    keys[key].run = run;
                    return;
                }
                var task = { key: key, run: run };
                tasks.push(task);
                if (key !== null) keys[key] = task;
                setSaving(1);
                next();
            },
            /** Une tâche de cette clé attend-elle son envoi ? */
            has: function (key) {
                return !!keys[key];
            },
            /** Retire les tâches en attente qui satisfont test(key). */
            drop: function (test) {
                tasks = tasks.filter(function (task) {
                    if (task.key === null || !test(task.key)) return true;
                    delete keys[task.key];
                    setSaving(-1);
                    return false;
                });
            }
        };
    }

    window.PscPortail = {
        t: portalT,
        post: portalPost,
        messageFor: messageFor,
        notice: notice,
        confirmation: confirmation,
        writeQueue: writeQueue
    };
})();
