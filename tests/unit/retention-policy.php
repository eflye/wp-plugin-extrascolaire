<?php
/**
 * Registre des durées de conservation (RGPD-14) : il décrit les purges
 * réelles. Chaque catégorie active porte une durée > 0 et une tâche
 * planifiée récurrente connue ; une catégorie inactive dit pourquoi.
 */
define('ABSPATH', '/wp/');
function psc_test_fail($message) { fwrite(STDERR, $message); exit(1); }
$GLOBALS['psc_test_options'] = array();
function get_option($key, $default = false) { return $GLOBALS['psc_test_options'][$key] ?? $default; }
function apply_filters($tag, $value) { return $value; }
function __($text, $domain = null) { return $text; }
require __DIR__ . '/../../includes/helpers/retention.php';

$recurring = array(
    'psc_purge_departed_children', 'psc_purge_audit_log', 'psc_purge_conversations', 'psc_cleanup_requests',
    'psc_cleanup_impersonations', 'psc_cleanup_message_receipts', 'psc_send_scheduled_messages', 'psc_envois_reprise',
);
$policies = psc_retention_policies();
if (count($policies) !== 16) psc_test_fail("Nombre de catégories inattendu\n");
foreach (array('requests_pending', 'childless_families', 'departed_children', 'conversations', 'audit_log', 'impersonations', 'messages', 'envois', 'login_tokens') as $key) {
    if (empty($policies[$key]['enabled'])) psc_test_fail("Catégorie active attendue : $key\n");
}
foreach ($policies as $key => $policy) {
    if (!empty($policy['enabled'])) {
        if ((int) $policy['days'] <= 0) psc_test_fail("Durée absente : $key\n");
        if (!in_array($policy['hook'], $recurring, true)) psc_test_fail("Tâche planifiée inconnue : $key\n");
    } elseif (trim((string) $policy['reason']) === '') {
        psc_test_fail("Catégorie inactive sans raison : $key\n");
    }
}
if ($policies['requests_pending']['days'] !== 180 || $policies['departed_children']['days'] !== 400) psc_test_fail("Durées par défaut inattendues\n");
if (!empty($policies['invoices']['enabled'])) psc_test_fail("Les factures ne doivent jamais être purgées par le registre\n");
// Durée affichée dans Périscolaire › Maintenance (RGP-05).
if (!function_exists('_n')) {
    function _n($single, $plural, $number, $domain = null) { return $number == 1 ? $single : $plural; }
}
if (psc_retention_duration_label($policies['requests_pending']) !== '180 jours') psc_test_fail("Durée en jours mal libellée\n");
if (psc_retention_duration_label($policies['messages']) !== '1 an après la fin de l’année scolaire') psc_test_fail("Durée en toutes lettres ignorée\n");
if (psc_retention_duration_label($policies['allergies']) !== '—') psc_test_fail("Catégorie sans purge propre : durée inattendue\n");
if (psc_retention_duration_label(array('enabled' => true, 'days' => 1)) !== '1 jour') psc_test_fail("Durée d'un jour mal libellée\n");
echo "Politique de rétention : OK\n";
