<?php
/**
 * Destinataires des e-mails d'un foyer (COM-09) : le second parent reçoit
 * les messages de la mairie, les avis de fermeture et les notifications
 * d'échange ; factures et menus restent au titulaire. Inclus par run.php
 * ($assert déjà défini).
 */

if (!function_exists('is_email')) {
    function is_email($email) { return (bool) filter_var($email, FILTER_VALIDATE_EMAIL); }
}
require_once __DIR__ . '/../../includes/helpers/emails.php';

$psc_foyer = (object) array('email' => 'titulaire@example.org', 'second_parent_email' => 'second@example.org');
foreach (array('diffusion', 'fermeture', 'echange') as $psc_type) {
    $assert("destinataires $psc_type : les deux parents", psc_family_emails($psc_foyer, $psc_type), array('titulaire@example.org', 'second@example.org'));
}
foreach (array('facture', 'menu', 'inconnu') as $psc_type) {
    $assert("destinataires $psc_type : titulaire seul", psc_family_emails($psc_foyer, $psc_type), array('titulaire@example.org'));
}
$assert('destinataires : second parent identique au titulaire dédoublonné',
    psc_family_emails(array('email' => 'Titulaire@example.org', 'second_parent_email' => 'titulaire@EXAMPLE.org'), 'diffusion'),
    array('Titulaire@example.org'));
$assert('destinataires : adresse du titulaire invalide, second parent seul',
    psc_family_emails(array('email' => 'famille-supprimee-3', 'second_parent_email' => 'second@example.org'), 'fermeture'),
    array('second@example.org'));
$assert('destinataires : aucune adresse valide',
    psc_family_emails(array('email' => '', 'second_parent_email' => null), 'diffusion'),
    array());
// Libellé de l'émetteur (COM-18) : le nom du site, entités décodées ;
// repli si le site n'a pas de titre.
if (!function_exists('get_bloginfo')) {
    function get_bloginfo($show = '') { return $GLOBALS['psc_test_blogname'] ?? ''; }
}
if (!function_exists('wp_specialchars_decode')) {
    function wp_specialchars_decode($text, $quote_style = ENT_NOQUOTES) { return htmlspecialchars_decode((string) $text, $quote_style); }
}
$GLOBALS['psc_test_blogname'] = 'Périscolaire de Montgeroult &amp; Courcelles';
$assert('émetteur : nom du site', psc_emetteur_label(), 'Périscolaire de Montgeroult & Courcelles');
$GLOBALS['psc_test_blogname'] = '  ';
$assert('émetteur : repli sans titre de site', psc_emetteur_label(), 'Service périscolaire');
unset($GLOBALS['psc_test_blogname']);

$assert('destinataires : titulaire invalide pour une facture',
    psc_family_emails(array('email' => 'x', 'second_parent_email' => 'second@example.org'), 'facture'),
    array());
