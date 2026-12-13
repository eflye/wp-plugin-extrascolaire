/**
 * Appels AJAX WordPress — mécanique commune à tous les écrans.
 *
 * Chacun des quatre écrans portait son propre enrobage de fetch(), et ils
 * ne traitaient pas l'échec de la même façon : l'un absorbait une réponse
 * illisible en un code générique, un autre levait une exception, les deux
 * derniers se contentaient de res.json(). Un même incident réseau
 * produisait donc trois comportements selon la page.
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
 * data() rend directement data et rejette si le serveur a refusé. Les
 * unifier de force aurait imposé de réécrire tous les appelants sans rien
 * gagner — c'est la façon de signaler l'échec qui devait converger, pas
 * la façon d'appeler.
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
            // Permet au serveur de reconnaître un appel AJAX ; deux des
            // quatre écrans l'omettaient.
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

    window.PscPortail = {
        t: portalT,
        post: portalPost,
        messageFor: messageFor,
        notice: notice,
        confirmation: confirmation
    };
})();
