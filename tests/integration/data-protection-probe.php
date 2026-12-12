<?php
/**
 * wp eval-file tests/integration/data-protection-probe.php
 *
 * Sonde non destructive de la protection des données : réglages de
 * confidentialité normalisés, notice sans consentement global, rapport de
 * rétention structuré et simulation sans suppression, actions RGPD
 * classées dans le registre d'audit (contrats techniques P1-06 à P1-11).
 *
 * Origine : audit du 14/10/2026, suivi P1 (sonde résumée).
 */
if (!defined('ABSPATH')) exit('WordPress requis\n');

$failures = array();
$check = function ($label, $ok) use (&$failures) {
    if (!$ok) $failures[] = $label;
};

$settings = Psc_Privacy::privacy_settings();
$check('réglages de confidentialité normalisés', is_array($settings) && isset($settings['municipality'], $settings['rights_email'], $settings['policy_url']));
$check('notice sans case de consentement globale', strpos(Psc_Privacy::privacy_notice_html('probe'), 'consentement global') === false);

$now = time();
$report = Psc_Retention::run($now);
$check('rapport de rétention structuré', is_array($report) && isset($report['categories'], $report['examined'], $report['errors']) && array_key_exists('next_run', $report));
$check('simulation sans suppression', Psc_Retention::run($now)['examined'] === $report['examined']);

$check('action export RGPD classée', psc_audit_categorie_for_action('privacy.export') === 'donnees_famille');
$check('action effacement RGPD classée', psc_audit_niveau_for_action('privacy.effacement') === 'critique');

if ($failures) {
    foreach ($failures as $failure) echo "FAIL : $failure\n";
    exit(1);
}
echo "Protection des données : OK (sonde non destructive)\n";
