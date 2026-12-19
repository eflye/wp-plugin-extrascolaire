(function () {
    'use strict';

    var boot = null;

    // Navigation entre enfants et mois (P2-07) : chaque chargement porte un
    // numéro ; seule la réponse du DERNIER chargement est appliquée. Une
    // réponse lente qui arrive après une plus récente est ignorée.
    var navSeq = 0;
    // Enfant dont la grille est réellement affichée — distinct de l'onglet
    // cliqué, qui peut encore être en cours de chargement ou avoir échoué.
    // Toute écriture vise cet enfant-là, jamais l'onglet visé.
    var shownChild = null;
    var DAY_ABBR = { 1: 'day_short_1', 2: 'day_short_2', 3: 'day_short_3', 4: 'day_short_4', 5: 'day_short_5', 6: 'day_short_6', 0: 'day_short_0' };
    // Fournie par le serveur (psc_allowed_services(), PSC.services) : une
    // seule source pour les colonnes de la grille, PHP et JavaScript confondus.
    var SERVICES = window.PSC.services;

    // Socle commun du portail (psc-ajax.js) : chaînes traduites côté
    // serveur (PSC.i18n, cf. Psc_Frontend::assets()), message d'erreur
    // d'après le code renvoyé, notices et confirmation.
    var portail = window.PscPortail;
    var t = portail.t;
    var messageFor = portail.messageFor;

    function refuseWriteInConsultation() {
        if (!window.PscReadonly || !window.PscReadonly.active()) return false;
        window.PscReadonly.announce();
        return true;
    }

    function enforceReadonlyControls() {
        if (!window.PscReadonly || !window.PscReadonly.active()) return;
        document.querySelectorAll(
            '.psc-pat-btn, .psc-exc-cell, .psc-exc-tout, #psc-exc-reset, #psc-apply-siblings, #psc-confirm-2'
        ).forEach(function (control) {
            window.PscReadonly.markControl(control);
        });
    }

    function post(payload) {
        // Le mois affiché accompagne chaque requête : l'état renvoyé est
        // celui de CE mois. Sans lui, le serveur retombe sur le mois courant
        // et un parent qui consulte novembre y était ramené au premier clic
        // sur le rythme. loadMonth() le remplace par le mois visé.
        return portail.post(payload, { month: boot.month });
    }

    // Montant au format des factures (« 1 234,50 € », symbole compris) :
    // window.PscMontants, partagé avec frontend.js (psc-montants.js).
    function euro(v) {
        return window.PscMontants.euros(v);
    }

    function activeChildMeta() {
        for (var i = 0; i < boot.children.length; i++) {
            if (boot.children[i].id === boot.active_child) return boot.children[i];
        }
        return null;
    }

    function childHasValidInsurance(childId) {
        for (var i = 0; i < boot.children.length; i++) {
            if (boot.children[i].id === childId) return boot.children[i].assurance_status === 'approved';
        }
        return false;
    }

    function renderInsuranceGate() {
        var valid = childHasValidInsurance(boot.active_child);
        var gate = document.querySelector('[data-testid="assurance-gate"]');
        var controls = document.querySelector('[data-planning-child-controls]');
        if (gate) gate.hidden = valid;
        if (controls) controls.hidden = !valid;
        document.querySelectorAll('[data-assurance-child]').forEach(function (card) {
            card.hidden = valid || parseInt(card.dataset.assuranceChild, 10) !== boot.active_child;
        });
    }

    // Colonnes du midi de la grille du mois : d'après le statut « cantine
    // sans repas » de chacun de ses jours (les deux si le mois est à
    // cheval), à défaut d'après le statut du jour.
    function monthMealColumns(state, withoutMealToday) {
        var cant = false;
        var msr = false;
        var cells = (state && state.cells) || {};
        var dates = Object.keys(cells);
        if (!dates.length) return { cant: !withoutMealToday, msr: withoutMealToday };
        dates.forEach(function (date) {
            if (cells[date].sans_repas) msr = true;
            else cant = true;
        });
        return { cant: cant, msr: msr };
    }

    function renderServiceColumns(state) {
        var child = activeChildMeta();
        var withoutMeal = !!(child && child.cantine_sans_repas);
        var order = withoutMeal ? boot.without_meal_order : SERVICES;
        var month = monthMealColumns(state, withoutMeal);
        // Grille du rythme : statut du jour, comme le serveur l'applique au
        // rythme habituel ; grille du mois : statut de ses jours.
        applyServiceColumns('.psc-pattern-grid tr', order,
            function (svc) { return withoutMeal ? svc === 'CANT' : svc === 'MSR'; },
            withoutMeal ? boot.without_meal_columns : boot.columns);
        applyServiceColumns('.psc-exception-grid tr', order,
            function (svc) { return (svc === 'CANT' && !month.cant) || (svc === 'MSR' && !month.msr); },
            month.msr && !month.cant ? boot.without_meal_columns : boot.columns);
    }

    function applyServiceColumns(selector, order, isHidden, columns) {
        document.querySelectorAll(selector).forEach(function (row) {
            // Déjà dans l'ordre voulu : rien à déplacer. Déplacer une cellule
            // (appendChild) retirerait le focus de la case qu'elle contient,
            // et la grille est réalignée après chaque écriture.
            var wanted = order.map(function (svc) {
                return row.querySelector('[data-service-column="' + svc + '"]');
            }).filter(Boolean);
            var present = Array.prototype.filter.call(row.children, function (el) {
                return el.hasAttribute('data-service-column');
            });
            var inOrder = wanted.length === present.length && wanted.every(function (cell, i) {
                return cell === present[i];
            });
            order.forEach(function (svc) {
                var cell = row.querySelector('[data-service-column="' + svc + '"]');
                if (!cell) return;
                cell.hidden = isHidden(svc);
                var label = cell.querySelector('[data-column-label]');
                if (label) {
                    label.textContent = columns[svc].label;
                    cell.title = columns[svc].title;
                }
                var price = cell.querySelector('.psc-exc-price');
                if (price) price.textContent = euro(columns[svc].price);
                // appendChild déplace la cellule existante : les colonnes
                // suivent l'ordre de `order` (MSR à la place de CANT).
                if (!inOrder) row.appendChild(cell);
            });
        });
    }

    function renderFrieze(frieze) {
        if (!frieze) return;
        var labelFor = function (m) {
            for (var i = 0; i < boot.months.length; i++) {
                if (boot.months[i].key === m) return boot.months[i].label;
            }
            return m;
        };
        document.querySelectorAll('.psc-frieze-btn').forEach(function (btn) {
            var m = btn.dataset.month;
            var count = typeof frieze[m] === 'number' ? frieze[m] : 0;
            btn.dataset.count = String(count);
            var countEl = btn.querySelector('.psc-frieze-count');
            if (countEl) countEl.textContent = count + ' j';
            btn.classList.toggle('is-zero', count === 0);
            // Complément masqué du nom accessible (après le texte visible, WCAG 2.5.3).
            var srEl = btn.querySelector('.psc-frieze-sr');
            if (srEl) srEl.textContent = ' — ' + labelFor(m) + ', ' + count + ' ' + (count > 1 ? t('days') : t('day'));
        });
        var estimate = document.querySelector('[data-year-amount]');
        if (estimate && typeof state_year_amount === 'number') {
            estimate.textContent = euro(state_year_amount);
        }
    }

    var state_year_amount = 0;

    // patterns : le rythme de l'enfant affiché, restreint à son année
    // ({weekday => {service => true}}) — le serveur retire les niveaux
    // enfant et année (cf. planning_state()).
    function renderPatternGrid(patterns) {
        var grid = document.querySelector('[data-testid="pattern-grid"]');
        if (!grid) return;
        grid.querySelectorAll('.psc-pat-btn').forEach(function (btn) {
            var wd = parseInt(btn.dataset.weekday, 10);
            var svc = btn.dataset.service;
            var on = !!(patterns && patterns[wd] && patterns[wd][svc]);
            btn.classList.toggle('is-on', on);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            btn.textContent = on ? '✓' : '';
            var active = activeChildMeta();
            var withoutMeal = !!(active && active.cantine_sans_repas);
            btn.disabled = withoutMeal ? svc === 'CANT' : svc === 'MSR';
        });
        var child = activeChildMeta();
        if (child) grid.dataset.child = String(child.id);
    }

    // Origine visible d'une case : l'exception prime sur le pattern.
    function stateForCell(cell) {
        if (cell.exception_value === true) return 'add';
        if (cell.exception_value === false) return 'remove';
        if (cell.origin === 'pattern') return 'pattern';
        return 'none';
    }

    /**
     * Case cochée à l'écran. Une prestation couverte par le seul forfait
     * est déclarée mais affichée vide (le forfait est coché dans sa
     * colonne) : un clic la choisit, il ne la retire pas.
     */
    function cellPressed(cell) {
        return cell.pressed !== undefined ? !!cell.pressed : !!cell.declared;
    }

    function dayShortLabel(date) {
        // Midi local : une date seule serait lue en UTC et pourrait
        // basculer sur la veille selon le fuseau.
        var d = new Date(date + 'T12:00:00');
        var key = DAY_ABBR[d.getDay()];
        var dd = ('0' + d.getDate()).slice(-2);
        var mm = ('0' + (d.getMonth() + 1)).slice(-2);
        return t(key) + ' ' + dd + '/' + mm;
    }

    function buildRow(date, day) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-testid', 'exc-row-' + date);
        if (day.locked) tr.className = 'psc-row-locked';

        var th = document.createElement('th');
        th.scope = 'row';
        th.className = 'psc-exc-day' + (day.locked ? ' is-locked' : '');
        th.textContent = dayShortLabel(date);
        if (day.locked) {
            var lock = document.createElement('span');
            lock.className = 'psc-lock';
            lock.setAttribute('aria-hidden', 'true');
            lock.textContent = '\uD83D\uDD12';
            th.appendChild(lock);
        }
        tr.appendChild(th);

        SERVICES.forEach(function (svc) {
            var cell = day.services[svc];
            if (!cell) return;
            var td = document.createElement('td');
            td.dataset.serviceColumn = svc;
            var btn = document.createElement('button');
            // Comme le rendu serveur : un jour verrouillé garde son état
            // (coche comprise) ; le verrou n'est qu'un attribut.
            var state = stateForCell(cell);

            btn.type = 'button';
            btn.className = 'psc-exc-cell psc-exc-' + state;
            btn.dataset.date = date;
            btn.dataset.service = svc;
            btn.dataset.state = state;
            btn.setAttribute('aria-pressed', cellPressed(cell) ? 'true' : 'false');
            btn.title = day.locked ? t('locked_title') : (day.lock_message || '');
            btn.disabled = !!day.locked || !!cell.closed;
            btn.setAttribute('data-testid', 'exc-' + date + '-' + svc);

            var glyph = document.createElement('span');
            glyph.className = 'psc-exc-glyph';
            glyph.setAttribute('aria-hidden', 'true');
            glyph.textContent = (state === 'pattern' || state === 'add') ? '✓' : (state === 'remove' ? '–' : '');
            btn.appendChild(glyph);

            var sr = document.createElement('span');
            sr.className = 'screen-reader-text';
            sr.textContent = t('exc_state_' + state)
                + (day.locked ? ' — ' + t('locked_title') : '')
                + (cell.closed && !day.locked ? ' ' + t('service_closed') : '');
            btn.appendChild(sr);

            // Clic : écouteur délégué sur le corps du tableau (cf.
            // DOMContentLoaded), valable pour les cases réalignées en place.
            td.appendChild(btn);
            tr.appendChild(td);
        });

        return tr;
    }

    /**
     * Réaligne une ligne existante sur celle que buildRow() vient de
     * produire (même jour) : la ligne, son en-tête et chaque case prennent
     * l'état du serveur, mais les boutons restent les mêmes nœuds. Faux si
     * la ligne n'a pas les mêmes colonnes : l'appelant la remplace alors.
     */
    function syncRow(tr, fresh) {
        var freshCells = Array.prototype.slice.call(fresh.querySelectorAll('td'));
        var pairs = [];
        var complete = tr.querySelectorAll('td').length === freshCells.length && freshCells.every(function (td) {
            var old = tr.querySelector('td[data-service-column="' + td.dataset.serviceColumn + '"] .psc-exc-cell');
            var btn = td.querySelector('.psc-exc-cell');
            if (!old || !btn) return false;
            pairs.push([old, btn]);
            return true;
        });
        var oldTh = tr.querySelector('th');
        var freshTh = fresh.querySelector('th');
        if (!complete || !oldTh || !freshTh) return false;

        tr.className = fresh.className;
        tr.replaceChild(freshTh, oldTh);
        pairs.forEach(function (pair) {
            var btn = pair[0];
            var model = pair[1];
            btn.className = model.className;
            btn.dataset.state = model.dataset.state;
            btn.setAttribute('aria-pressed', model.getAttribute('aria-pressed'));
            btn.title = model.title;
            btn.disabled = model.disabled;
            // Comme une case reconstruite : setBusy() ne lui rendra pas un
            // état antérieur à celui que le serveur vient de donner.
            delete btn.dataset.pscBusyWasDisabled;
            while (btn.firstChild) btn.removeChild(btn.firstChild);
            while (model.firstChild) btn.appendChild(model.firstChild);
        });
        return true;
    }

    /* ---------- Affichage optimiste des cases ---------- */

    // Un clic change la case tout de suite, puis l'écriture part dans la
    // file (PscPortail.writeQueue : une requête à la fois, dans l'ordre des
    // clics). La réponse réaligne la grille sur l'état du serveur (totaux,
    // conflits, verrous) ; un refus remet la case dans l'état du serveur
    // et l'annonce comme avant.
    //
    // pending[clé] : une case modifiée dont l'écriture n'est pas terminée.
    //   base   : dernier état connu du serveur ({ state, pressed }) ;
    //   target : état voulu par le dernier clic (booléen).
    // La clé porte le numéro de navigation et l'enfant : une écriture
    // lancée avant un changement d'enfant ou de mois ne se confond jamais
    // avec un clic sur la nouvelle grille.
    var writes = null;
    var pending = {};
    // Dernier état reçu du serveur pour la grille affichée.
    var lastState = null;

    function excButton(date, svc) {
        return document.querySelector('#psc-exception-body [data-testid="exc-' + date + '-' + svc + '"]');
    }

    function patButton(weekday, svc) {
        return document.querySelector('[data-testid="pattern-grid"] [data-testid="pattern-' + weekday + '-' + svc + '"]');
    }

    function recButton(rec) {
        return rec.kind === 'exc' ? excButton(rec.date, rec.service) : patButton(rec.weekday, rec.service);
    }

    function readLook(rec, btn) {
        return {
            state: rec.kind === 'exc' ? (btn.dataset.state || 'none') : '',
            pressed: btn.getAttribute('aria-pressed') === 'true'
        };
    }

    /**
     * Origine probable d'une case après bascule, en attendant le serveur :
     * cocher un jour retiré revient au rythme, cocher un autre jour est un
     * ajout ; décocher un ajout revient à « non déclaré », décocher un
     * autre jour est un retrait. La réponse corrige les cas particuliers
     * (forfait, cantine sans repas).
     */
    function optimisticState(from, on) {
        if (on) return from === 'remove' ? 'pattern' : 'add';
        return from === 'add' ? 'none' : 'remove';
    }

    /** Apparence voulue : celle du serveur si le clic y revient. */
    function wantedLook(rec) {
        if (rec.target === rec.base.pressed) return rec.base;
        return { state: rec.kind === 'exc' ? optimisticState(rec.base.state, rec.target) : '', pressed: rec.target };
    }

    function paint(rec, look) {
        var btn = recButton(rec);
        if (!btn) return;
        btn.setAttribute('aria-pressed', look.pressed ? 'true' : 'false');
        if (rec.kind === 'pat') {
            btn.classList.toggle('is-on', look.pressed);
            btn.textContent = look.pressed ? '✓' : '';
            return;
        }
        ['pattern', 'add', 'remove', 'none'].forEach(function (s) {
            btn.classList.toggle('psc-exc-' + s, s === look.state);
        });
        btn.dataset.state = look.state;
        var glyph = btn.querySelector('.psc-exc-glyph');
        if (glyph) glyph.textContent = (look.state === 'pattern' || look.state === 'add') ? '✓' : (look.state === 'remove' ? '–' : '');
        // Case modifiable (jamais verrouillée ni fermée) : le nom
        // accessible est le seul libellé d'état, comme dans buildRow().
        var sr = btn.querySelector('.screen-reader-text');
        if (sr) sr.textContent = t('exc_state_' + look.state);
    }

    /** État de la case d'après le dernier état reçu du serveur, sinon null. */
    function serverLook(rec) {
        if (!lastState || !stillCurrent(rec.ctx)) return null;
        if (rec.kind === 'exc') {
            var day = lastState.cells && lastState.cells[rec.date];
            var cell = day && day.services && day.services[rec.service];
            return cell ? { state: stateForCell(cell), pressed: cellPressed(cell) } : null;
        }
        var patterns = lastState.patterns;
        return { state: '', pressed: !!(patterns && patterns[rec.weekday] && patterns[rec.weekday][rec.service]) };
    }

    /**
     * Applique un état renvoyé par le serveur, puis remet par-dessus les
     * cases dont l'écriture attend encore son tour : elles gardent l'état
     * cliqué, sur la base de ce que le serveur vient de dire.
     */
    function applyServerState(state) {
        if (!state) return;
        applyState(state);
        lastState = state;
        Object.keys(pending).forEach(function (key) {
            var rec = pending[key];
            if (!stillCurrent(rec.ctx)) return;
            var truth = serverLook(rec);
            if (truth) rec.base = truth;
            paint(rec, wantedLook(rec));
        });
    }

    /** Fin d'une case : elle reprend l'état du serveur. */
    function settle(rec) {
        delete pending[rec.key];
        if (stillCurrent(rec.ctx)) paint(rec, serverLook(rec) || rec.base);
    }

    function announceFailure(rec, message) {
        if (rec.kind === 'exc') {
            var btn = recButton(rec);
            if (btn) btnNotice(btn, message);
        } else {
            flashNote(message);
        }
    }

    function failRec(rec, res, message) {
        var code = res && res.data && res.data.code;
        // Clic suivant sur la même case : il partait de l'état affiché,
        // que le refus vient de démentir.
        writes.drop(function (key) { return key === rec.key; });
        settle(rec);
        // Session expirée : toutes les écritures en attente échoueraient
        // de même. Elles sont retirées et leurs cases reviennent à l'état du
        // serveur ; un seul message, sur la case qui l'a révélé.
        if (code === 'expired') {
            writes.drop(function (key) { return !!pending[key]; });
            Object.keys(pending).forEach(function (key) { settle(pending[key]); });
        }
        if (!stillCurrent(rec.ctx)) return;
        announceFailure(rec, message);
    }

    function sendRec(rec) {
        // Revenu à l'état du serveur avant son tour (double clic) : rien à écrire.
        if (rec.target === rec.base.pressed) {
            settle(rec);
            return null;
        }
        var sent = rec.target;
        var sentLook = wantedLook(rec);
        var payload = rec.kind === 'exc'
            ? { action: 'psc_toggle_exception', child_id: rec.ctx.child, date: rec.date, service_code: rec.service, checked: sent ? '1' : '0' }
            : { action: 'psc_toggle_pattern', child_id: rec.ctx.child, weekday: rec.weekday, service_code: rec.service, checked: sent ? '1' : '0' };

        return post(payload).then(function (res) {
            if (!(res && res.success)) {
                failRec(rec, res, messageFor(res, 'generic'));
                return;
            }
            window.PSC_DATA_STALE = true;
            rec.base = sentLook;
            // Plus de clic en attente sur cette case : l'état du serveur
            // fait foi, y compris s'il diffère de l'affichage optimiste.
            if (!writes.has(rec.key)) delete pending[rec.key];
            if (!stillCurrent(rec.ctx)) return;
            // Le figeage des jours verrouillés (frozen > 0, rythme) est un
            // comportement attendu, pas une anomalie : ces jours sont de
            // toute façon grisés comme non modifiables — pas de message.
            applyServerState(res.data.state);
            if (res.data.forfait_switch) forfaitNote(rec.kind, res.data.forfait_switch);
        }).catch(function () {
            failRec(rec, null, t('network'));
        });
    }

    /** Bascule immédiate d'une case, puis écriture mise en file. */
    function toggleOptimistic(kind, btn, ids) {
        var ctx = writeContext();
        var key = [kind, ctx.seq, ctx.child, kind === 'exc' ? ids.date : ids.weekday, ids.service].join('|');
        var rec = pending[key];
        if (!rec) {
            rec = { kind: kind, key: key, ctx: ctx, date: ids.date, weekday: ids.weekday, service: ids.service };
            rec.base = readLook(rec, btn);
            rec.target = rec.base.pressed;
            pending[key] = rec;
        }
        rec.target = !rec.target;
        paint(rec, wantedLook(rec));
        writes.push(key, function () { return sendRec(rec); });
    }

    function renderExceptionTable(state) {
        var table = document.querySelector('[data-testid="exception-grid"]');
        var body = document.getElementById('psc-exception-body');
        if (!table || !body || !state || !state.cells) return;

        table.dataset.child = String(state.active_child ? state.active_child.id : '');

        var openDates = {};
        var dates = Object.keys(state.cells);
        var rows = body.children;
        // Mêmes jours, dans le même ordre (réponse à une écriture) : les
        // cases sont réalignées en place, sans être recréées — le focus
        // clavier reste sur la case cliquée, et un message d'erreur posé
        // dans une cellule n'est pas effacé. Autre mois ou autre enfant :
        // le corps du tableau est reconstruit.
        var sameDays = rows.length === dates.length && dates.every(function (date, i) {
            return rows[i].getAttribute('data-testid') === 'exc-row-' + date;
        });
        if (sameDays) {
            dates.forEach(function (date, i) {
                var fresh = buildRow(date, state.cells[date]);
                if (!syncRow(rows[i], fresh)) body.replaceChild(fresh, rows[i]);
            });
        } else {
            body.innerHTML = '';
            dates.forEach(function (date) {
                body.appendChild(buildRow(date, state.cells[date]));
            });
        }
        dates.forEach(function (date) {
            if (!state.cells[date].locked) openDates[date] = true;
        });

        // Boutons « Mois entier » : Tout / Aucun selon l'état de la colonne,
        // portée = mois affiché, jours non verrouillés.
        table.querySelectorAll('.psc-exc-tout').forEach(function (btn) {
            var svc = btn.dataset.service;
            var dates = [];
            Object.keys(openDates).forEach(function (date) {
                var cell = state.cells[date].services[svc];
                if (cell && !cell.closed) dates.push(date);
            });
            var allOn = dates.length > 0 && dates.every(function (d) { return state.cells[d].services[svc].declared; });
            btn.dataset.dates = dates.join(',');
            btn.dataset.state = allOn ? 'all' : 'none';
            btn.textContent = allOn ? t('exc_none') : t('exc_all');
            btn.disabled = dates.length === 0;
        });
    }

    function renderExcBar(state) {
        var child = state.active_child || activeChildMeta();
        if (!child) return;
        var row = state.per_child && state.per_child[child.id];
        var el = document.querySelector('[data-exc-bar-summary]');
        if (el && row) {
            el.innerHTML = '';
            el.appendChild(document.createTextNode(child.name + ' · ' + row.month_days + ' ' + (row.month_days > 1 ? t('days') : t('day')) + ' · '));
            var strong = document.createElement('strong');
            strong.textContent = euro(row.month_amount);
            el.appendChild(strong);
            el.appendChild(document.createTextNode(' ' + t('exc_bar_month')));
        }
        var reset = document.getElementById('psc-exc-reset');
        if (reset) {
            var count = parseInt(state.exceptions_count, 10) || 0;
            reset.dataset.count = String(count);
            reset.hidden = count === 0;
            reset.textContent = count === 0 ? '' : t('exc_reset_link', count);
        }
    }

    function renderRecap(state) {
        if (!state) return;

        document.querySelectorAll('.psc-child-tab').forEach(function (tab) {
            var cid = tab.dataset.childTab;
            var row = state.per_child && state.per_child[cid];
            var child = null;
            (state.children_list || boot.children).forEach(function (c) { if (String(c.id) === String(cid)) child = c; });
            var el = tab.querySelector('[data-tab-days]');
            if (el && row && child) el.textContent = child.classe + ' · ' + row.month_days + ' j. ' + t('exc_bar_month');
        });

        Object.keys(state.per_child || {}).forEach(function (cid) {
            var row = state.per_child[cid];
            var monthEl = document.querySelector('[data-recap-month="' + cid + '"]');
            var yearEl = document.querySelector('[data-recap-year="' + cid + '"]');
            if (monthEl) monthEl.textContent = row.month_days + ' j · ' + euro(row.month_amount) + ' ' + t('exc_bar_month');
            if (yearEl) yearEl.textContent = row.year_days + ' j · ' + euro(row.year_amount) + ' ' + t('recap_year_suffix');
        });

        var familyEl = document.querySelector('[data-recap-family-month]');
        if (familyEl) familyEl.textContent = euro(state.month_amount);

        state_year_amount = state.year_amount;
        var estimate = document.querySelector('[data-year-amount]');
        if (estimate) estimate.textContent = euro(state.year_amount);
    }

    function renderMonthLabel(state) {
        var el = document.querySelector('[data-exc-month]');
        if (el && state.month_label) el.textContent = state.month_label;
        var prev = document.querySelector('.psc-exc-prev');
        var next = document.querySelector('.psc-exc-next');
        if (prev) prev.disabled = monthShift(-1) === null;
        if (next) next.disabled = monthShift(1) === null;
    }

    function applyState(state) {
        if (!state) return;
        if (state.year_key) boot.year_key = state.year_key;
        if (state.month) boot.month = state.month;
        if (state.children_list) boot.children = state.children_list;
        if (state.all_patterns) boot.patterns = state.all_patterns;
        var child = activeChildMeta();
        var status = document.querySelector('[data-testid="planning-sans-repas"]');
        if (status) status.hidden = !(child && child.cantine_sans_repas);
        renderExceptionTable(state);
        renderPatternGrid(state.patterns || (state.all_patterns || {})[boot.active_child]);
        renderServiceColumns(state);
        renderFrieze(state.frieze);
        renderExcBar(state);
        renderRecap(state);
        renderMonthLabel(state);
        renderInsuranceGate();
        // loadMonth() reconstruit les cases : réappliquer la lecture seule
        // après chaque chargement autorisé, pas seulement au premier rendu.
        enforceReadonlyControls();
    }

    function setBusy(busy) {
        // Onglets enfants compris : la navigation est sérialisée.
        document.querySelectorAll('.psc-pat-btn, .psc-exc-cell, .psc-exc-tout, .psc-month-nav-btn, .psc-child-tab').forEach(function (el) {
            if (busy) {
                if (el.dataset.pscBusyWasDisabled === undefined) {
                    el.dataset.pscBusyWasDisabled = el.disabled ? '1' : '0';
                }
                el.disabled = true;
            } else if (el.dataset.pscBusyWasDisabled !== undefined) {
                // Ne rend la main qu'aux éléments que setBusy() a lui-même
                // désactivés : une case reconstruite par le serveur entre-
                // temps (jour verrouillé, prestation fermée) garde son état.
                if (el.dataset.pscBusyWasDisabled === '0') el.disabled = false;
                delete el.dataset.pscBusyWasDisabled;
            }
        });
    }

    /** Aligne les onglets sur l'enfant réellement affiché. */
    function syncTabs(childId) {
        document.querySelectorAll('.psc-child-tab').forEach(function (tb) {
            var active = parseInt(tb.dataset.childTab, 10) === childId;
            tb.classList.toggle('is-active', active);
            tb.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    }

    /**
     * Une réponse d'écriture est-elle encore d'actualité ? Si l'on a
     * changé d'enfant ou de mois depuis le clic, l'état qu'elle porte
     * concerne un autre affichage : l'écriture est faite, mais on ne
     * l'affiche pas par-dessus la vue courante.
     */
    function stillCurrent(ctx) {
        return ctx.seq === navSeq && ctx.child === shownChild;
    }

    function writeContext() {
        return { seq: navSeq, child: shownChild };
    }

    function flashNote(message) {
        var el = document.getElementById('psc-apply-siblings-feedback');
        if (!el) return;
        el.textContent = message;
        setTimeout(function () { if (el.textContent === message) el.textContent = ''; }, 6000);
    }

    /**
     * Bascule automatique au forfait (matin + cantine + soir réunis) :
     * annonce polie sous la grille concernée, effacée après 8 s.
     */
    function forfaitNote(kind, message) {
        var el = document.getElementById(kind === 'exc' ? 'psc-forfait-switch-exc' : 'psc-forfait-switch-pattern');
        if (!el) return;
        el.textContent = message;
        setTimeout(function () { if (el.textContent === message) el.textContent = ''; }, 8000);
    }

    function btnNotice(btn, message) {
        portail.notice(btn, message);
    }

    function onExceptionClick(btn) {
        if (refuseWriteInConsultation()) return;
        if (!btn || btn.disabled) return;
        toggleOptimistic('exc', btn, { date: btn.dataset.date, service: btn.dataset.service });
    }

    function onPatternClick(e) {
        if (refuseWriteInConsultation()) return;
        var btn = e.currentTarget;
        if (btn.disabled) return;
        toggleOptimistic('pat', btn, { weekday: btn.dataset.weekday, service: btn.dataset.service });
    }

    function onToutClick(e) {
        if (refuseWriteInConsultation()) return;
        var btn = e.currentTarget;
        var dates = (btn.dataset.dates || '').split(',').filter(Boolean);
        if (!dates.length || btn.disabled) return;

        var willCheck = btn.dataset.state !== 'all';
        var ctx = writeContext();
        btn.disabled = true;

        // Dans la file, après les cases cliquées avant lui : l'état du
        // mois qu'il renvoie tient compte de leurs écritures.
        writes.push(null, function () {
            return post({
                action: 'psc_toggle_exception_bulk',
                child_id: ctx.child,
                service_code: btn.dataset.service,
                checked: willCheck ? '1' : '0',
                dates: dates.join(',')
            }).then(function (res) {
                if (res && res.success) window.PSC_DATA_STALE = true;
                if (!stillCurrent(ctx)) return;
                if (res && res.success) {
                    applyServerState(res.data.state);
                } else {
                    btn.disabled = false;
                    btnNotice(btn, messageFor(res, 'generic'));
                }
            }).catch(function () {
                if (!stillCurrent(ctx)) return;
                btn.disabled = false;
                btnNotice(btn, t('network'));
            });
        });
    }

    function onReset(e) {
        e.preventDefault();
        if (refuseWriteInConsultation()) return;
        var link = e.currentTarget;
        if (!parseInt(link.dataset.count, 10)) return;
        if (!window.confirm(t('exc_reset_confirm'))) return;

        setBusy(true);
        writes.push(null, function () {
            return post({
                action: 'psc_reset_month_exceptions',
                child_id: shownChild,
                month: boot.month
            }).then(function (res) {
                setBusy(false);
                if (res && res.success) {
                    window.PSC_DATA_STALE = true;
                    applyServerState(res.data.state);
                    flashNote(t('exc_reset_done', res.data.deleted));
                } else {
                    flashNote(messageFor(res, 'generic'));
                }
            }).catch(function () {
                setBusy(false);
                flashNote(t('network'));
            });
        });
    }

    function onApplySiblings() {
        if (refuseWriteInConsultation()) return;
        var ctx = writeContext();
        // À son tour dans la file : le rythme à copier est celui que le
        // serveur a enregistré après les clics qui précèdent (boot.patterns
        // n'est mis à jour que par ses réponses).
        writes.push(null, function () {
            if (!stillCurrent(ctx)) return null;
            var mine = (boot.patterns && boot.patterns[boot.active_child]) || {};
            var sourcePatterns = (mine && mine[boot.year_key]) || {};
            var sourceNonEmpty = Object.keys(sourcePatterns).some(function (wd) {
                return Object.keys(sourcePatterns[wd] || {}).length > 0;
            });

            // Aucun rythme à copier : la copie est sans effet, on le dit
            // plutôt que de laisser croire à une action réussie.
            if (!sourceNonEmpty) {
                flashNote(t('apply_siblings_empty'));
                return null;
            }

            // Confirmation avant d'écraser des patterns non vides.
            var siblingsFilled = boot.children.some(function (c) {
                if (c.id === boot.active_child) return false;
                var p = (boot.patterns && boot.patterns[c.id]) || {};
                var yearly = (p && p[boot.year_key]) || {};
                return Object.keys(yearly).some(function (wd) { return Object.keys(yearly[wd] || {}).length > 0; });
            });
            if (siblingsFilled && !window.confirm(t('apply_siblings_confirm'))) return null;

            setBusy(true);
            return post({
                action: 'psc_apply_pattern_to_siblings',
                source_child_id: shownChild
            }).then(function (res) {
                setBusy(false);
                if (res && res.success) {
                    window.PSC_DATA_STALE = true;
                    applyServerState(res.data.state);
                    if (res.data.state && res.data.state.all_patterns) {
                        boot.patterns = res.data.state.all_patterns;
                    }
                    flashNote(t('apply_siblings_done'));
                } else {
                    flashNote(messageFor(res, 'generic'));
                }
            }).catch(function () {
                setBusy(false);
                flashNote(t('network'));
            });
        });
    }

    function monthShift(delta) {
        var idx = -1;
        boot.months.forEach(function (m, i) { if (m.key === boot.month) idx = i; });
        var next = idx + delta;
        if (next < 0 || next >= boot.months.length) return null;
        return boot.months[next];
    }

    /** Échec de navigation : l'affichage reste celui de l'enfant montré. */
    function revertNavigation() {
        boot.active_child = shownChild;
        syncTabs(shownChild);
        renderInsuranceGate();
    }

    function loadMonth(childId, monthKey) {
        var seq = ++navSeq;
        setBusy(true);
        post({
            action: 'psc_load_month',
            child_id: childId,
            month: monthKey
        }).then(function (res) {
            if (seq !== navSeq) return; // réponse périmée : une plus récente fait foi
            setBusy(false);
            if (res && res.success) {
                var state = res.data.state;
                boot.month = monthKey;
                shownChild = state.active_child ? state.active_child.id : childId;
                boot.active_child = shownChild;
                if (state.all_patterns) boot.patterns = state.all_patterns;
                if (state.children_list) boot.children = state.children_list;
                applyServerState(state);
                syncTabs(shownChild);
                // L'année peut avoir changé de clé si un état inattendu est
                // revenu : on réaligne silencieusement.
                if (state.year_key) boot.year_key = state.year_key;
            } else {
                revertNavigation();
                flashNote(messageFor(res, 'generic'));
            }
        }).catch(function () {
            if (seq !== navSeq) return;
            setBusy(false);
            revertNavigation();
            flashNote(t('network'));
        });
    }

    function initTabs() {
        document.querySelectorAll('.psc-child-tab').forEach(function (tab) {
            tab.addEventListener('click', function () {
                var cid = parseInt(tab.dataset.childTab, 10);
                if (tab.disabled || cid === boot.active_child) return;
                syncTabs(cid);
                boot.active_child = cid;
                renderInsuranceGate();
                if (!childHasValidInsurance(cid)) return;
                loadMonth(cid, boot.month);
            });
        });
    }

    function initNav() {
        var prev = document.querySelector('.psc-exc-prev');
        var next = document.querySelector('.psc-exc-next');
        if (prev) prev.addEventListener('click', function () {
            var m = monthShift(-1);
            if (m) loadMonth(boot.active_child, m.key);
        });
        if (next) next.addEventListener('click', function () {
            var m = monthShift(1);
            if (m) loadMonth(boot.active_child, m.key);
        });
    }

    /**
     * « Valider et recevoir mon planning » : l'e-mail ne part qu'après
     * confirmation dans une popin (un clic involontaire n'envoie rien).
     * Annuler, Échap ou un clic sur le fond ferment sans envoyer.
     */
    function onConfirm(btn, feedback) {
        if (refuseWriteInConsultation()) return;
        var overlay = document.getElementById('psc-confirm-modal-2');
        if (!overlay || !window.PscDialog) {
            portail.confirmation(btn, feedback, post);
            return;
        }
        window.PscDialog.open(overlay, { focus: '[data-testid="confirm-cancel-2"]', returnFocus: btn });
    }

    function initConfirmModal(btn, feedback) {
        var overlay = document.getElementById('psc-confirm-modal-2');
        if (!overlay) return;
        function close() { window.PscDialog.close(overlay); }
        overlay.querySelectorAll('[data-confirm-close]').forEach(function (el) {
            el.addEventListener('click', close);
        });
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) close();
        });
        var send = overlay.querySelector('[data-testid="confirm-send-2"]');
        if (send) send.addEventListener('click', function () {
            close();
            portail.confirmation(btn, feedback, post);
        });
    }

    function bootFromDom() {
        var el = document.getElementById('psc-planning2-data');
        if (!el) return false;
        try {
            boot = JSON.parse(el.textContent);
        } catch (err) {
            return false;
        }
        return !!boot;
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!bootFromDom()) return;
        state_year_amount = boot.year_amount;
        shownChild = boot.active_child;

        document.querySelectorAll('.psc-pat-btn').forEach(function (btn) {
            btn.addEventListener('click', onPatternClick);
        });
        writes = portail.writeQueue();
        // Un seul écouteur pour toutes les cases du mois, rendues par le
        // serveur ou par buildRow() : le corps du tableau, lui, ne change pas.
        var excBody = document.getElementById('psc-exception-body');
        if (excBody) excBody.addEventListener('click', function (e) {
            var cell = e.target && e.target.closest ? e.target.closest('.psc-exc-cell') : null;
            if (cell && excBody.contains(cell)) onExceptionClick(cell);
        });
        document.querySelectorAll('.psc-exc-tout').forEach(function (btn) {
            btn.addEventListener('click', onToutClick);
        });

        var reset = document.getElementById('psc-exc-reset');
        if (reset) reset.addEventListener('click', onReset);

        var apply = document.getElementById('psc-apply-siblings');
        if (apply) apply.addEventListener('click', onApplySiblings);

        initTabs();
        initNav();

        var btn = document.getElementById('psc-confirm-2');
        var feedback = document.getElementById('psc-confirm-feedback-2');
        if (btn && feedback) {
            btn.addEventListener('click', function () { onConfirm(btn, feedback); });
            initConfirmModal(btn, feedback);
        }
        enforceReadonlyControls();
    });
})();
