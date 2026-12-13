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
    var SERVICES = ['GM', 'CANT', 'GS', 'FORF', 'MSR'];

    // Chaînes traduites côté serveur (PSC.i18n, cf. Psc_Frontend::assets()).
    function t(key) {
        var s = (window.PSC && window.PSC.i18n && window.PSC.i18n[key]) || '';
        for (var i = 1; i < arguments.length; i++) {
            s = s.replace('%s', arguments[i]);
        }
        return s;
    }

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
        var params = { nonce: window.PSC.nonce, parent_nonce: window.PSC.parent_nonce || '', month: boot.month };
        Object.keys(payload).forEach(function (k) { params[k] = payload[k]; });
        return window.PscAjax.envelope(window.PSC.ajax_url, params);
    }

    // Montant au format des factures (« 1 234,50 € », symbole compris) :
    // window.PscMontants, partagé avec frontend.js (psc-montants.js).
    function euro(v) {
        return window.PscMontants.euros(v);
    }

    function messageFor(res, fallback) {
        if (res && res.data && res.data.message) return res.data.message;
        var code = res && res.data && res.data.code;
        return (window.PSC.i18n && window.PSC.i18n[code]) || (window.PSC.i18n && window.PSC.i18n[fallback]) || t('generic');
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

    /* ---------- Rendu ---------- */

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
        var order = withoutMeal ? ['GM', 'MSR', 'GS', 'FORF', 'CANT'] : SERVICES;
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
                row.appendChild(cell);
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

    function dayShortLabel(date) {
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
            btn.setAttribute('aria-pressed', cell.declared ? 'true' : 'false');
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

            if (!btn.disabled) btn.addEventListener('click', onExceptionClick);

            td.appendChild(btn);
            tr.appendChild(td);
        });

        return tr;
    }

    function renderExceptionTable(state) {
        var table = document.querySelector('[data-testid="exception-grid"]');
        var body = document.getElementById('psc-exception-body');
        if (!table || !body || !state || !state.cells) return;

        table.dataset.child = String(state.active_child ? state.active_child.id : '');

        body.innerHTML = '';
        var openDates = {};
        Object.keys(state.cells).forEach(function (date) {
            body.appendChild(buildRow(date, state.cells[date]));
            if (!state.cells[date].locked) openDates[date] = true;
        });

        // Boutons « Mois entier » : Tout / Aucun selon l'état de la colonne,
        // portée = mois affiché, jours non verrouillés (maquette v3).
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

        // Onglets : classe + jours du mois par enfant.
        document.querySelectorAll('.psc-child-tab').forEach(function (tab) {
            var cid = tab.dataset.childTab;
            var row = state.per_child && state.per_child[cid];
            var child = null;
            (state.children_list || boot.children).forEach(function (c) { if (String(c.id) === String(cid)) child = c; });
            var el = tab.querySelector('[data-tab-days]');
            if (el && row && child) el.textContent = child.classe + ' · ' + row.month_days + ' j. ' + t('exc_bar_month');
        });

        // Blocs récapitulatifs : mois et année par enfant.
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

    /* ---------- Interactions ---------- */

    function flashNote(message) {
        var el = document.getElementById('psc-apply-siblings-feedback');
        if (!el) return;
        el.textContent = message;
        setTimeout(function () { if (el.textContent === message) el.textContent = ''; }, 6000);
    }

    function btnNotice(btn, message) {
        var cell = btn.closest('td') || btn.closest('th');
        if (!cell) return;
        var old = cell.querySelector('.psc-error');
        if (old) old.remove();
        var span = document.createElement('span');
        span.className = 'psc-error';
        span.setAttribute('role', 'alert');
        span.textContent = message;
        cell.appendChild(span);
        setTimeout(function () { span.remove(); }, 7000);
    }

    function onExceptionClick(e) {
        if (refuseWriteInConsultation()) return;
        var btn = e.currentTarget;
        var declared = btn.getAttribute('aria-pressed') === 'true';
        var target = !declared;
        var ctx = writeContext();

        btn.disabled = true;

        post({
            action: 'psc_toggle_exception',
            child_id: ctx.child,
            date: btn.dataset.date,
            service_code: btn.dataset.service,
            checked: target ? '1' : '0'
        }).then(function (res) {
            if (res && res.success) window.PSC_DATA_STALE = true;
            if (!stillCurrent(ctx)) return;
            if (res && res.success) {
                applyState(res.data.state);
            } else {
                btn.disabled = false;
                btnNotice(btn, messageFor(res, 'generic'));
            }
        }).catch(function () {
            if (!stillCurrent(ctx)) return;
            btn.disabled = false;
            btnNotice(btn, t('network'));
        });
    }

    function onPatternClick(e) {
        if (refuseWriteInConsultation()) return;
        var btn = e.currentTarget;
        var target = btn.getAttribute('aria-pressed') !== 'true';
        var ctx = writeContext();
        btn.disabled = true;

        post({
            action: 'psc_toggle_pattern',
            child_id: ctx.child,
            weekday: btn.dataset.weekday,
            service_code: btn.dataset.service,
            checked: target ? '1' : '0'
        }).then(function (res) {
            if (res && res.success) window.PSC_DATA_STALE = true;
            if (!stillCurrent(ctx)) return;
            if (res && res.success) {
                // Le figeage des jours verrouillés (frozen > 0) est un
                // comportement attendu, pas une anomalie : ces jours sont
                // de toute façon grisés comme non modifiables — pas de
                // message, une notice ici n'aurait jamais été comprise.
                applyState(res.data.state);
            } else {
                btn.disabled = false;
                flashNote(messageFor(res, 'generic'));
            }
        }).catch(function () {
            if (!stillCurrent(ctx)) return;
            btn.disabled = false;
            flashNote(t('network'));
        });
    }

    function onToutClick(e) {
        if (refuseWriteInConsultation()) return;
        var btn = e.currentTarget;
        var dates = (btn.dataset.dates || '').split(',').filter(Boolean);
        if (!dates.length || btn.disabled) return;

        // Tout / Aucun : portée = mois affiché, jours non verrouillés.
        var willCheck = btn.dataset.state !== 'all';
        var ctx = writeContext();
        btn.disabled = true;

        post({
            action: 'psc_toggle_exception_bulk',
            child_id: ctx.child,
            service_code: btn.dataset.service,
            checked: willCheck ? '1' : '0',
            dates: dates.join(',')
        }).then(function (res) {
            if (res && res.success) window.PSC_DATA_STALE = true;
            if (!stillCurrent(ctx)) return;
            if (res && res.success) {
                applyState(res.data.state);
            } else {
                btn.disabled = false;
                btnNotice(btn, messageFor(res, 'generic'));
            }
        }).catch(function () {
            if (!stillCurrent(ctx)) return;
            btn.disabled = false;
            btnNotice(btn, t('network'));
        });
    }

    function onReset(e) {
        e.preventDefault();
        if (refuseWriteInConsultation()) return;
        var link = e.currentTarget;
        if (!parseInt(link.dataset.count, 10)) return;
        if (!window.confirm(t('exc_reset_confirm'))) return;

        setBusy(true);
        post({
            action: 'psc_reset_month_exceptions',
            child_id: shownChild,
            month: boot.month
        }).then(function (res) {
            setBusy(false);
            if (res && res.success) {
                window.PSC_DATA_STALE = true;
                applyState(res.data.state);
                flashNote(t('exc_reset_done', res.data.deleted));
            } else {
                flashNote(messageFor(res, 'generic'));
            }
        }).catch(function () {
            setBusy(false);
            flashNote(t('network'));
        });
    }

    function onApplySiblings() {
        if (refuseWriteInConsultation()) return;
        var mine = (boot.patterns && boot.patterns[boot.active_child]) || {};
        var sourcePatterns = (mine && mine[boot.year_key]) || {};
        var sourceNonEmpty = Object.keys(sourcePatterns).some(function (wd) {
            return Object.keys(sourcePatterns[wd] || {}).length > 0;
        });

        // Aucun rythme à copier : la copie est sans effet, on le dit
        // plutôt que de laisser croire à une action réussie.
        if (!sourceNonEmpty) {
            flashNote(t('apply_siblings_empty'));
            return;
        }

        // Confirmation avant d'écraser des patterns non vides.
        var siblingsFilled = boot.children.some(function (c) {
            if (c.id === boot.active_child) return false;
            var p = (boot.patterns && boot.patterns[c.id]) || {};
            var yearly = (p && p[boot.year_key]) || {};
            return Object.keys(yearly).some(function (wd) { return Object.keys(yearly[wd] || {}).length > 0; });
        });
        if (siblingsFilled && !window.confirm(t('apply_siblings_confirm'))) return;

        setBusy(true);
        post({
            action: 'psc_apply_pattern_to_siblings',
            source_child_id: shownChild
        }).then(function (res) {
            setBusy(false);
            if (res && res.success) {
                window.PSC_DATA_STALE = true;
                applyState(res.data.state);
                // Les patterns de TOUS les enfants ont changé.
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
    }

    /* ---------- Navigation (mois, onglets enfants) ---------- */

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
                applyState(state);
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

    function onConfirm(btn, feedback) {
        if (refuseWriteInConsultation()) return;
        btn.disabled = true;
        var original = btn.textContent;
        btn.textContent = t('sending');
        feedback.textContent = '';
        feedback.className = 'psc-confirm-feedback';

        post({ action: 'psc_confirm' }).then(function (res) {
            btn.disabled = false;
            btn.textContent = original;
            if (res && res.success) {
                feedback.className = 'psc-confirm-feedback psc-ok-text';
                feedback.textContent = (res.data && res.data.message) || t('summary_sent');
            } else {
                feedback.className = 'psc-confirm-feedback psc-err-text';
                feedback.textContent = messageFor(res, 'generic');
            }
        }).catch(function () {
            btn.disabled = false;
            btn.textContent = original;
            feedback.className = 'psc-confirm-feedback psc-err-text';
            feedback.textContent = t('network');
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
        document.querySelectorAll('.psc-exc-cell').forEach(function (btn) {
            btn.addEventListener('click', onExceptionClick);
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
        }
        enforceReadonlyControls();
    });
})();
