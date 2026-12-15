(function () {
    'use strict';

    // Socle commun du portail (psc-ajax.js) : libellés traduits côté
    // serveur (PSC.i18n, cf. Psc_Frontend::assets()), appel AJAX avec les
    // jetons, message d'erreur d'après le code renvoyé.
    var portail = window.PscPortail;
    var t = portail.t;
    var messageFor = portail.messageFor;
    var post = portail.post;

    function cellNotice(cb, message) {
        portail.notice(cb, message, { within: 'td', testid: 'toggle-error' });
    }

    // Totaux du mois (par enfant et fratrie) : fournis par le serveur dans
    // l'état renvoyé après chaque écriture, calculés par la règle de
    // facturation unique (psc_billing_services) — les mêmes que la facture.
    // Aucun calcul de prix côté navigateur : il divergerait de la règle.
    // Montant au format des factures : window.PscMontants (psc-montants.js).
    function totalText(days, amount) {
        return days + ' ' + (days > 1 ? t('days') : t('day')) + ' · ' +
            window.PscMontants.euros(amount);
    }

    function applyTotals(state) {
        if (!state || !state.per_child) return;
        document.querySelectorAll('.psc-portal-child-block').forEach(function (childBlock) {
            var totalEl = childBlock.querySelector('[data-child-total]');
            var row = state.per_child[childBlock.dataset.childId];
            if (totalEl && row) totalEl.textContent = totalText(row.month_days, row.month_amount);
        });
        var valueEl = document.querySelector('#psc-sibling-banner [data-sibling-total]');
        if (valueEl) valueEl.textContent = totalText(state.month_days, state.month_amount);
    }

    function applyServerState(state) {
        applyExplicitState(state);
        applyTotals(state);
    }

    // La réponse du serveur porte l'état « explicite » de toutes les cases
    // du mois affiché (une case cochée = une ligne stockée) : on réaligne
    // le DOM sur son verdict — l'invariant côté serveur peut avoir retiré
    // une exception résiduelle, et les verrous évoluent avec le temps.
    function applyExplicitState(state) {
        var explicit = state && state.explicit;
        if (!explicit) return;
        Object.keys(explicit).forEach(function (childId) {
            Object.keys(explicit[childId]).forEach(function (date) {
                Object.keys(explicit[childId][date]).forEach(function (service) {
                    var cell = explicit[childId][date][service];
                    var cb = document.querySelector('.psc-check[data-child="' + childId + '"][data-date="' + date + '"][data-service="' + service + '"]');
                    if (!cb) return;
                    cb.checked = !!cell.explicit;
                    cb.disabled = !!cell.locked || !!cell.closed || cb.dataset.assuranceMissing === '1';
                });
            });
        });
    }

    function btnNotice(btn, message) {
        portail.notice(btn, message, { within: 'th', testid: 'tout-error' });
    }

    // Jours déclarables (data-dates, calculés côté serveur au chargement)
    // -> cases correspondantes réellement présentes dans le tableau.
    function toutTargets(btn) {
        var dates = (btn.dataset.dates || '').split(',').filter(Boolean);
        var table = btn.closest('table');
        var service = btn.dataset.service;
        var map = {};
        if (!table) return map;
        dates.forEach(function (date) {
            var cb = table.querySelector('.psc-check[data-date="' + date + '"][data-service="' + service + '"]');
            if (cb) map[date] = cb;
        });
        return map;
    }

    // État "Tout" / "Retirer" recalculé depuis l'état réel des cases —
    // jamais suivi séparément, pour ne jamais désynchroniser un clic
    // individuel du bouton de sa colonne.
    function recomputeToutButton(btn) {
        var targets = toutTargets(btn);
        var dates = Object.keys(targets);
        if (!dates.length) return;
        var allChecked = dates.every(function (d) { return targets[d].checked; });
        btn.classList.toggle('psc-tout-btn-all', allChecked);
        btn.textContent = allChecked ? t('remove') : t('tout');
    }

    function recomputeToutButtonsIn(table) {
        if (!table) return;
        table.querySelectorAll('.psc-tout-btn').forEach(recomputeToutButton);
    }

    function onToutClick(btn) {
        if (btn.disabled) return;

        var targets = toutTargets(btn);
        var dates = Object.keys(targets);
        if (!dates.length) return;

        var willCheck  = !btn.classList.contains('psc-tout-btn-all');
        var table      = btn.closest('table');

        btn.disabled = true;

        // Application optimiste : les cases déjà désactivées (verrou, prestation
        // fermée, assurance manquante) ne sont pas touchées, le serveur les
        // rejettera de toute façon.
        var previousChecked = {};
        dates.forEach(function (d) {
            var cb = targets[d];
            previousChecked[d] = cb.checked;
            if (!cb.disabled) cb.checked = willCheck;
        });

        if (table) recomputeToutButtonsIn(table);

        // Dans la file commune, après les cases cliquées avant lui.
        writes.push(null, function () {
            return post({
                action: 'psc_toggle_exception_bulk',
                child_id: btn.dataset.child,
                service_code: btn.dataset.service,
                checked: willCheck ? '1' : '0',
                dates: dates.join(',')
            }).then(function (res) {
                if (res && res.success) {
                    var applied = (res.data && res.data.applied) || [];
                    var appliedSet = {};
                    applied.forEach(function (d) { appliedSet[d] = true; });

                    // Dates non réellement appliquées (verrou tombé entre le
                    // chargement de la page et le clic, etc.) : reviennent à
                    // leur état précédent plutôt que de mentir sur l'écran.
                    dates.forEach(function (d) {
                        if (!appliedSet[d]) targets[d].checked = previousChecked[d];
                    });

                    applyServerStateKeepingQueued(res.data && res.data.state, null);
                    window.PSC_DATA_STALE = true;
                } else {
                    dates.forEach(function (d) { targets[d].checked = previousChecked[d]; });
                    btnNotice(btn, messageFor(res, 'generic'));
                }

                btn.disabled = false;
                if (table) recomputeToutButtonsIn(table);
            }).catch(function () {
                dates.forEach(function (d) { targets[d].checked = previousChecked[d]; });
                btn.disabled = false;
                if (table) recomputeToutButtonsIn(table);
                btnNotice(btn, t('network'));
            });
        });
    }

    // Affichage optimiste (Planning - 1) : la case cochée l'est tout de
    // suite et reste utilisable ; l'écriture part dans la file commune
    // (PscPortail.writeQueue : une requête à la fois, dans l'ordre des
    // clics). Un refus remet la case dans l'état du serveur et l'annonce.
    var writes = null;
    var jobSeq = 0;
    // Bascules cliquées dont l'écriture attend son tour, par clé de file.
    var queuedJobs = {};

    function cellKey(cb) {
        return cb.dataset.child + '|' + cb.dataset.date + '|' + cb.dataset.service + '#';
    }

    function queuedInOrder() {
        return Object.keys(queuedJobs).map(function (k) { return queuedJobs[k]; })
            .sort(function (a, b) { return a.id - b.id; });
    }

    /**
     * État du serveur, puis, par-dessus, les bascules qui attendent encore
     * leur envoi : elles restent affichées telles que cliquées.
     */
    function applyServerStateKeepingQueued(state, table) {
        applyServerState(state);
        queuedInOrder().forEach(function (job) {
            job.cb.checked = job.will;
            job.siblings.forEach(function (sib) { sib.checked = false; });
        });
        if (table) recomputeToutButtonsIn(table);
    }

    function onToggle(cb) {
        var willBeChecked = cb.checked;
        var table = cb.closest('table');

        // Cascade UI — exclusivités du créneau. La garderie matin, la
        // garderie soir (et « midi sans repas ») sont compatibles entre
        // elles ; seules deux prétentions sur le même créneau s'excluent :
        //  - le forfait (matin + cantine + soir) contre toute prestation
        //    individuelle, y compris « midi sans repas » ;
        //  - la cantine contre « midi sans repas » : un même midi, l'enfant
        //    déjeune à la cantine ou y est sans repas, jamais les deux.
        // Chaque case décochée part en exception de retrait pour CE jour
        // seulement : le rythme de la semaine n'est pas touché.
        // Table des exclusions fournie par le serveur
        // (psc_conflicting_services(), PSC.service_conflicts) : aucune
        // copie de la règle dans le navigateur.
        function pscConflicts(a, b) {
            var conflicts = (window.PSC.service_conflicts || {})[a] || [];
            return conflicts.indexOf(b) !== -1;
        }
        var siblingsToUncheck = [];
        if (willBeChecked) {
            var row = cb.closest('tr');
            if (row) {
                row.querySelectorAll('.psc-check').forEach(function (c) {
                    if (c === cb || !c.checked || c.disabled) return;
                    if (!pscConflicts(cb.dataset.service, c.dataset.service)) return; // compatible
                    if (psc_is_locked_date(c.dataset.date)) return;
                    siblingsToUncheck.push(c);
                });
            }
            siblingsToUncheck.forEach(function (sib) { sib.checked = false; });
        }

        if (table) recomputeToutButtonsIn(table);

        var job = { id: ++jobSeq, cb: cb, will: willBeChecked, siblings: siblingsToUncheck, table: table };
        job.key = cellKey(cb) + job.id;
        queuedJobs[job.key] = job;
        writes.push(job.key, function () { return runToggle(job); });
    }

    function runToggle(job) {
        delete queuedJobs[job.key];
        var cb = job.cb;
        var willBeChecked = job.will;
        var table = job.table;
        var siblingsToUncheck = job.siblings;

        // Une unité cochée sur un jour au forfait : le forfait est retiré
        // AVANT l'écriture de l'unité. Dans l'ordre inverse, l'unité, déjà
        // couverte par le forfait, ne s'écrivait pas et le retrait du
        // forfait vidait ensuite toute la journée.
        var forfaitFirst = cb.dataset.service !== 'FORF'
            ? siblingsToUncheck.filter(function (sib) { return sib.dataset.service === 'FORF'; })
            : [];
        var cascadeAfter = siblingsToUncheck.filter(function (sib) { return forfaitFirst.indexOf(sib) === -1; });
        var before = forfaitFirst.reduce(function (chain, sib) {
            return chain.then(function (prev) {
                if (prev && !prev.success) return prev;
                return post({
                    action: 'psc_toggle_exception',
                    child_id: sib.dataset.child,
                    date: sib.dataset.date,
                    service_code: sib.dataset.service,
                    checked: '0'
                });
            });
        }, Promise.resolve({ success: true }));

        var forfaitRemoved = false;
        // Après un échec, seules les cases dont le retrait n'a pas eu lieu
        // reviennent cochées.
        function restoreSiblings() {
            siblingsToUncheck.forEach(function (sib) {
                if (forfaitRemoved && forfaitFirst.indexOf(sib) !== -1) return;
                sib.checked = true;
            });
        }

        // Échec : la case revient à l'état du serveur. Les clics suivants
        // sur la même case partaient de l'état affiché, que le refus vient
        // de démentir : ils sont retirés de la file, et les cases qu'ils
        // avaient décochées par exclusion reviennent cochées.
        function revert() {
            var prefix = cellKey(cb);
            queuedInOrder().forEach(function (other) {
                if (other.key.indexOf(prefix) !== 0) return;
                delete queuedJobs[other.key];
                other.siblings.forEach(function (sib) { sib.checked = true; });
            });
            writes.drop(function (key) { return key.indexOf(prefix) === 0; });
            cb.checked = !willBeChecked;
            restoreSiblings();
            if (table) recomputeToutButtonsIn(table);
        }

        return before.then(function (prev) {
            if (prev && !prev.success) return prev;
            forfaitRemoved = forfaitFirst.length > 0;
            return post({
                action: 'psc_toggle_exception',
                child_id: cb.dataset.child,
                date: cb.dataset.date,
                service_code: cb.dataset.service,
                checked: willBeChecked ? '1' : '0'
            });
        }).then(function (res) {
            if (res && res.success) {
                var cell = cb.closest('td');
                cell.classList.add('psc-ok');
                setTimeout(function () { cell.classList.remove('psc-ok'); }, 700);

                // D'autres onglets déjà rendus au chargement (ex : Tableau
                // de bord, "X jours déclarés") deviennent obsolètes dès
                // qu'une case change réellement côté serveur — cf.
                // portal.js, qui force un rechargement complet au prochain
                // changement d'onglet plutôt qu'une bascule client instantanée.
                window.PSC_DATA_STALE = true;

                // Boutons « Tout » après réalignement serveur : l'état
                // explicite peut différer de l'optimiste (invariant, cascade).
                applyServerStateKeepingQueued(res.data && res.data.state, table);

                return Promise.all(cascadeAfter.map(function (sib) {
                    return post({
                        action: 'psc_toggle_exception',
                        child_id: sib.dataset.child,
                        date: sib.dataset.date,
                        service_code: sib.dataset.service,
                        checked: '0'
                    }).then(function (res2) {
                        // La réponse de la cascade porte l'état du mois : on
                        // réaligne, sinon la case cascade reste visuellement
                        // cochée alors que le serveur l'a retirée.
                        if (res2 && res2.success) {
                            applyServerStateKeepingQueued(res2.data && res2.data.state, table);
                        }
                    });
                }));
            }

            revert();

            var code = res && res.data && res.data.code;

            // Si le serveur signale un verrou ou une assurance manquante, la
            // case est désactivée : la situation a pu changer pendant que
            // la page était ouverte (délai expiré, ou document retiré).
            if (code === 'locked' || code === 'assurance_missing' || code === 'day_closed' || code === 'service_closed') {
                cb.disabled = true;
                cb.closest('tr').classList.add('psc-row-locked');
            }
            cellNotice(cb, messageFor(res, 'generic'));
        }).catch(function () {
            revert();
            cellNotice(cb, t('network'));
        });
    }

    function psc_is_locked_date(date) {
        var cell = document.querySelector('.psc-check[data-date="' + date + '"]');
        return !!(cell && cell.closest('tr') && cell.closest('tr').classList.contains('psc-row-locked'));
    }

    // Les formulaires du plan (connexion, inscription, gestion des
    // enfants) restent des POST classiques (rechargement de page) : sans
    // intervention, le navigateur revient en haut de page après chaque
    // enregistrement. On mémorise la position juste avant l'envoi, et on
    // la restaure au chargement suivant — la popin reste alors visible
    // au même endroit, sans que la page ne "remonte".
    var SCROLL_KEY = 'psc_scroll_restore';

    function initScrollSave() {
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (form.matches('.psc-login-form, .psc-request-form, .psc-add-child-form')) {
                sessionStorage.setItem(SCROLL_KEY, String(window.scrollY));
            }
        });
    }

    function restoreScroll() {
        var saved = sessionStorage.getItem(SCROLL_KEY);
        if (saved === null) return;
        sessionStorage.removeItem(SCROLL_KEY);

        var y = parseInt(saved, 10);
        if (isNaN(y)) return;

        window.scrollTo(0, y);
        // Filet de sécurité : si des éléments encore en cours de chargement
        // (images, polices) décalent la mise en page, on recale une fois
        // tout chargé.
        window.addEventListener('load', function () { window.scrollTo(0, y); }, { once: true });
    }

    // Au tout début du script (chargé en pied de page, le DOM du contenu
    // est déjà présent) : restaurer avant la première peinture visible
    // limite le "saut" perceptible en haut de page.
    restoreScroll();

    // Popin auto-masquée (ex : "lien de connexion envoyé") : disparaît
    // seule après 3 s (ou plus tôt via la croix de fermeture), et nettoie
    // ?psc_msg de l'URL pour qu'un rechargement de page ne la réaffiche pas.
    function hideToast(toast) {
        if (toast.classList.contains('psc-toast-hide')) return;
        toast.classList.add('psc-toast-hide');

        var removed = false;
        var remove = function () {
            if (removed) return;
            removed = true;
            toast.remove();
        };
        toast.addEventListener('animationend', remove, { once: true });
        // Filet de sécurité : un onglet en arrière-plan ou un réglage
        // "réduire les animations" peut empêcher animationend de se
        // déclencher — la popin ne doit jamais rester bloquée à l'écran.
        setTimeout(remove, 400);
    }

    function initToast() {
        var toast = document.querySelector('.psc-toast');
        if (!toast) return;

        var timer = setTimeout(function () { hideToast(toast); }, 3000);

        var closeBtn = toast.querySelector('.psc-toast-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                clearTimeout(timer);
                hideToast(toast);
            });
        }

        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            if (url.searchParams.has('psc_msg')) {
                url.searchParams.delete('psc_msg');
                window.history.replaceState({}, '', url);
            }
        }
    }

    // Action d'un bandeau qui vise un champ de la page (« Demander un
    // nouveau lien » → adresse e-mail) : une ancre ne fait que défiler,
    // le champ reçoit ici le focus pour une saisie immédiate.
    function initNoticeActions() {
        document.querySelectorAll('.psc-notice-action[href^="#"]').forEach(function (link) {
            link.addEventListener('click', function (e) {
                var target = document.getElementById(link.getAttribute('href').slice(1));
                if (!target) return;
                e.preventDefault();
                target.focus();
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initToast();
        initNoticeActions();
        initScrollSave();

        var checks = document.querySelectorAll('.psc-check');
        if (checks.length) writes = portail.writeQueue();
        checks.forEach(function (cb) {
            cb.addEventListener('change', function () { onToggle(cb); });
        });

        document.querySelectorAll('.psc-tout-btn').forEach(function (btn) {
            btn.addEventListener('click', function () { onToutClick(btn); });
        });

        var btn = document.getElementById('psc-confirm');
        var feedback = document.getElementById('psc-confirm-feedback');
        if (btn && feedback) {
            btn.addEventListener('click', function () { portail.confirmation(btn, feedback); });
        }

    });
})();
