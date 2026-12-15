(function () {
    'use strict';

    // Fournie par le serveur (psc_unit_services()) : une seule source pour
    // la composition du forfait, PHP et JavaScript confondus.
    var SERVICES = PSC_CAL_V2.unit_services;
    var menuEl = null;
    // Jour dont le menu ou la popin est ouvert : le focus y revient à la
    // fermeture (l'entrée du menu qui a ouvert la popin a disparu).
    var activeCell = null;

    // Chaînes traduites côté serveur (PSC_CAL_V2.i18n, cf.
    // Psc_Admin_Calendar_V2::assets()) : t('cle', args…) remplace les %s
    // dans l'ordre des arguments — traducteur commun (PscI18n, psc-ajax.js).
    var t = window.PscI18n.translator(PSC_CAL_V2.i18n);

    function svcLabel(code) {
        return (PSC_CAL_V2.services[code] && PSC_CAL_V2.services[code].label) || code;
    }

    function formatDDMMYYYY(dateStr) {
        var parts = (dateStr || '').split('-');
        return parts.length === 3 ? parts[2] + '/' + parts[1] + '/' + parts[0] : (dateStr || '');
    }

    /* ---------------- AJAX ---------------- */

    function ajax(action, params) {
        var all = { action: action, nonce: PSC_CAL_V2.nonce };
        Object.keys(params || {}).forEach(function (k) { all[k] = params[k]; });
        return window.PscAjax.data(PSC_CAL_V2.ajax_url, all);
    }

    function reload() { window.location.reload(); }

    // Message du serveur quand il en fournit un (refus motivé), sinon le
    // message générique.
    function showAjaxError(e) {
        var msg = e && e.data && e.data.data && e.data.data.message;
        window.alert(msg || t('ajax_error'));
    }

    /* ---------------- Menu contextuel (clic sur un jour) ---------------- */

    function closeMenu() {
        if (menuEl) { menuEl.remove(); menuEl = null; }
    }

    // Un jour n'a de menu que s'il propose une action (mêmes conditions
    // que openMenu()) : seuls ceux-là entrent dans l'ordre de tabulation.
    function hasActions(cell) {
        var status = cell.getAttribute('data-status');
        return status === 'open'
            || (status === 'closed_day' && cell.getAttribute('data-reopenable') === '1');
    }

    function positionNear(el, anchor) {
        var r = anchor.getBoundingClientRect();
        el.style.position = 'fixed';
        el.style.top = Math.max(8, Math.min(r.bottom, window.innerHeight - 220)) + 'px';
        el.style.left = Math.max(8, Math.min(r.left, window.innerWidth - 260)) + 'px';
    }

    function addMenuItem(items, label, run) {
        items.push({ label: label, run: run });
    }

    function openMenu(cell, fromKeyboard) {
        closeMenu();
        activeCell = cell;
        var date = cell.getAttribute('data-date');
        var status = cell.getAttribute('data-status');
        var items = [];

        // Seuls une fermeture manuelle et des vacances se rouvrent ici :
        // fériés, mercredis et week-ends se corrigent ailleurs
        // (Psc_School_Year::is_reopenable()).
        if (status === 'closed_day' && cell.getAttribute('data-reopenable') === '1') {
            addMenuItem(items, t('reopen_day'), function () {
                confirmSimple(t('reopen_date', formatDDMMYYYY(date)), function () {
                    return ajax('psc_cal_v2_open_day', { date: date });
                });
            });
        } else if (status === 'open') {
            addMenuItem(items, t('close_all_day'), function () { openCloseDayModal(date); });
            SERVICES.forEach(function (code) {
                var closed = cell.getAttribute('data-closed-' + code.toLowerCase()) === '1';
                if (closed) {
                    addMenuItem(items, t('reopen_service', svcLabel(code)), function () {
                        confirmSimple(t('reopen_service_date', svcLabel(code), formatDDMMYYYY(date)), function () {
                            return ajax('psc_cal_v2_open_service', { date: date, service: code });
                        });
                    });
                } else {
                    addMenuItem(items, t('close_service', svcLabel(code)), function () { openCloseServiceModal(date, code); });
                }
            });
        }

        if (!items.length) return;

        menuEl = document.createElement('div');
        menuEl.className = 'psc-cal2-menu';
        items.forEach(function (it) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'psc-cal2-menu-item';
            btn.textContent = it.label;
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                closeMenu();
                it.run();
            });
            menuEl.appendChild(btn);
        });
        // Échap referme le menu et rend le focus au jour.
        menuEl.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            e.preventDefault();
            closeMenu();
            cell.focus();
        });
        document.body.appendChild(menuEl);
        positionNear(menuEl, cell);
        if (fromKeyboard) menuEl.querySelector('button').focus();
    }

    function confirmSimple(message, run) {
        if (!window.confirm(message)) return;
        run().then(reload).catch(showAjaxError);
    }

    /* ---------------- Modal de confirmation (fermetures avec preview) ---------------- */

    // Fermeture de la popin en cours (Annuler, Échap, clic sur le fond).
    var closeModal = null;

    function showConfirmModal(opts) {
        var modal = document.getElementById('psc-cal2-modal');
        var backdrop = document.getElementById('psc-cal2-modal-backdrop');
        document.getElementById('psc-cal2-modal-title').textContent = opts.title;
        document.getElementById('psc-cal2-modal-body').textContent = opts.body;
        var labelInput = document.getElementById('psc-cal2-modal-label');
        labelInput.value = '';
        backdrop.hidden = false;
        // Sémantique et clavier communs (assets/js/psc-dialog.js) : focus
        // sur le motif, Tab piégé, Échap = Annuler, retour au jour.
        window.PscDialog.open(modal, {
            focus: '#psc-cal2-modal-label',
            onEscape: function () { onCancel(); },
            returnFocus: activeCell,
        });

        var confirmBtn = document.getElementById('psc-cal2-modal-confirm');
        var cancelBtn = document.getElementById('psc-cal2-modal-cancel');
        confirmBtn.disabled = false;

        function cleanup() {
            closeModal = null;
            window.PscDialog.close(modal);
            backdrop.hidden = true;
            confirmBtn.removeEventListener('click', onConfirm);
            cancelBtn.removeEventListener('click', onCancel);
        }
        function onCancel() { cleanup(); }
        closeModal = onCancel;
        function onConfirm() {
            confirmBtn.disabled = true;
            opts.onConfirm(labelInput.value)
                .then(function () { cleanup(); reload(); })
                .catch(function (e) { confirmBtn.disabled = false; showAjaxError(e); });
        }
        confirmBtn.addEventListener('click', onConfirm);
        cancelBtn.addEventListener('click', onCancel);
    }

    function openCloseDayModal(date) {
        ajax('psc_cal_v2_preview_close_day', { date: date }).then(function (data) {
            var body = data.registrations > 0
                ? t('preview_day', data.registrations, data.families)
                : t('no_registrations');
            showConfirmModal({
                title: t('close_date', formatDDMMYYYY(date)),
                body: body,
                onConfirm: function (label) {
                    return ajax('psc_cal_v2_close_day', { date: date, label: label });
                },
            });
        }).catch(showAjaxError);
    }

    function openCloseServiceModal(date, service) {
        ajax('psc_cal_v2_preview_close_service', { date: date, service: service }).then(function (data) {
            var parts = [];
            if (data.direct_registrations > 0) {
                parts.push(t('preview_service_direct', data.direct_registrations, svcLabel(service), data.direct_families));
            }
            if (data.forf_registrations > 0) {
                parts.push(t('preview_service_forf', data.forf_registrations, data.forf_families));
            }
            var body = parts.length ? parts.join(' ') : t('no_registrations');
            showConfirmModal({
                title: t('close_service_date', svcLabel(service), formatDDMMYYYY(date)),
                body: body,
                onConfirm: function (label) {
                    return ajax('psc_cal_v2_close_service', { date: date, service: service, label: label });
                },
            });
        }).catch(showAjaxError);
    }

    /* ---------------- Init ---------------- */

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.psc-cal2-day[data-date]').forEach(function (cell) {
            cell.addEventListener('click', function (e) {
                e.stopPropagation();
                openMenu(cell, false);
            });
            if (!hasActions(cell)) return;
            // Atteignable et activable au clavier comme un bouton.
            cell.setAttribute('tabindex', '0');
            cell.setAttribute('role', 'button');
            cell.addEventListener('keydown', function (e) {
                if (e.target !== cell || (e.key !== 'Enter' && e.key !== ' ')) return;
                e.preventDefault();
                e.stopPropagation();
                openMenu(cell, true);
            });
        });
        document.addEventListener('click', closeMenu);
        document.getElementById('psc-cal2-modal-backdrop').addEventListener('click', function () {
            if (closeModal) closeModal();
        });
    });
})();
