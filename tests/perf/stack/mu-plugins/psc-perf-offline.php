<?php
/**
 * Stack de performance — reprend mu-plugins/psc-offline-updates.php du
 * dépôt (aucun appel à wordpress.org) : sans lui, le premier écran
 * d'administration attend les vérifications de mises à jour et la mesure
 * compterait un délai réseau étranger au plugin.
 *
 * Ce dossier (tests/perf/stack/mu-plugins) remplace mu-plugins/ dans la
 * stack psc-perf seulement : ni horloge figée, ni Mailpit.
 */

if (!defined('ABSPATH')) exit;

$psc_perf_offline = WP_CONTENT_DIR . '/plugins/periscolaire-registration/mu-plugins/psc-offline-updates.php';
if (is_readable($psc_perf_offline)) {
    require_once $psc_perf_offline;
}
unset($psc_perf_offline);
