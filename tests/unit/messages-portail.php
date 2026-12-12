<?php
/**
 * Codes de retour des formulaires de l'espace famille (FAM-02) : chaque
 * code littéral passé à parent_form_redirect() doit avoir un message dans
 * la table du portail ou dans celle de la vue invité (session expirée,
 * confirmation d'adresse). Sans quoi la famille revient sur une page sans
 * aucun retour.
 *
 * Lecture statique des sources, sans WordPress. Inclus par run.php
 * ($assert déjà défini).
 */

$psc_root = __DIR__ . '/../../';

$psc_declared = array();
foreach (array('templates/frontend-portal.php', 'templates/frontend-guest.php') as $psc_tpl) {
    $psc_src = (string) file_get_contents($psc_root . $psc_tpl);
    if (preg_match_all("/^\s*'([a-z0-9_]+)'\s*=>\s*array\(\s*'(?:ok|err)'/m", $psc_src, $psc_m)) {
        $psc_declared = array_merge($psc_declared, $psc_m[1]);
    }
}
$assert('messages du portail : tables de messages lues', count($psc_declared) > 20, true);

// Codes volontairement sans message : la popin de découverte vient de se
// fermer d'elle-même.
$psc_silent = array('onboarding_dismissed');

foreach (glob($psc_root . 'includes/class-psc-frontend*.php') as $psc_file) {
    $psc_src = (string) file_get_contents($psc_file);
    if (!preg_match_all("/parent_form_redirect\(\s*'([a-z0-9_]+)'\s*\)/", $psc_src, $psc_m)) continue;
    foreach (array_unique($psc_m[1]) as $psc_code) {
        if (in_array($psc_code, $psc_silent, true)) continue;
        $assert(
            basename($psc_file) . " : le code « $psc_code » a un message",
            in_array($psc_code, $psc_declared, true),
            true
        );
    }
}
