/**
 * Montants lisibles (RED-15) — pendant navigateur de psc_format_euros()
 * (includes/helpers/montants.php) : « 1 234,50 € », virgule décimale,
 * espace insécable (U+00A0) entre les milliers et devant le symbole.
 *
 * toLocaleString('fr-FR') n'est pas utilisé : selon le navigateur, il
 * sépare les milliers par une espace fine insécable (U+202F) ou par une
 * espace insécable, et la chaîne affichée après un clic différait de
 * celle que le serveur avait écrite au chargement. Les deux côtés rendent
 * ici la même chaîne au caractère près (tests/unit/montants-cases.json,
 * vérifié par tests/unit/run.php et tests/unit/montants-browser.cjs).
 *
 * Expose window.PscMontants.euros(montant) ; aucune dépendance.
 */
(function () {
    'use strict';

    var NBSP = '\u00a0';

    function euros(value) {
        var n = Number(value == null || value === '' ? 0 : value);
        if (!isFinite(n)) n = 0;
        var negative = n < 0;
        // Arrondi au centime, demi loin de zéro comme round() en PHP ;
        // toPrecision(15) efface la poussière binaire (1.005 * 100 vaut
        // 100.49999…), comme le pré-arrondi de PHP.
        var cents = Math.round(Number((Math.abs(n) * 100).toPrecision(15)));
        var whole = String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, NBSP);
        var decimals = String(cents % 100);
        if (decimals.length < 2) decimals = '0' + decimals;
        return (negative && cents > 0 ? '-' : '') + whole + ',' + decimals + NBSP + '€';
    }

    window.PscMontants = { euros: euros };
})();
