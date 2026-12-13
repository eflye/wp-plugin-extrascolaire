<?php
/**
 * Affichage des montants (RED-15) : la forme lisible d'un montant en
 * euros, la même partout où un humain le lit — portail des familles,
 * écrans de la mairie, e-mails, export RGPD, factures PDF. Un PDF déjà
 * émis n'est jamais régénéré pour autant : seuls les PDF produits après ce
 * changement adoptent la forme (les versions antérieures gardaient une
 * espace ordinaire, visuellement identique).
 *
 * N'entre ici que la mise en forme pour la lecture. Les formats machine
 * (CSV et ODS numériques, XML SEPA, attributs data-*) gardent leur propre
 * écriture, imposée par le logiciel qui les lit.
 *
 * Le pendant navigateur est assets/js/psc-montants.js : il doit rendre la
 * même chaîne au caractère près (tests/unit/montants-cases.json, vérifié
 * des deux côtés).
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Montant en euros au format des factures : « 1 234,50 € ».
 *
 * Virgule décimale, deux décimales, espace insécable (U+00A0) entre les
 * milliers et devant le symbole, placé après le montant. Indépendant de
 * la langue du site : number_format_i18n() changeait de séparateur avec
 * elle, et un même montant s'affichait sous deux formes entre le portail
 * et la facture. U+00A0 plutôt que l'espace fine insécable (U+202F) :
 * c'est la seule des deux que la page de code des PDF (CP1252) sait
 * écrire, et la facture doit porter la même chaîne que l'écran.
 *
 * @param int|float|string|null $euros Montant en euros (pas en centimes :
 *                                     l'appelant divise par 100.0).
 * @return string
 */
function psc_format_euros($euros) {
    $value = round((float) $euros, 2);
    // Un « -0,00 € » n'a pas de sens pour un lecteur (et PHP 7 l'écrit).
    if ($value == 0) $value = 0.0;
    return number_format($value, 2, ',', "\u{00A0}") . "\u{00A0}€";
}
