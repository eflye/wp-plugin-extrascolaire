<?php
/**
 * Année scolaire de test couvrant une date lointaine, pour les scripts
 * bin/verify-*.php (même mécanique que helpers/annee-test.ts côté
 * Playwright).
 *
 * Un jour n'est ouvert (menus, commande fournisseur, pointage, planning)
 * que dans les dates d'une année scolaire (RES-06). L'année créée va du
 * 1er septembre au 5 juillet et reste archivée : jamais cible de la
 * réinscription ni du passage d'année. Fériés pré-remplis et vacances du
 * calendrier importé donnent les mêmes jours ouverts qu'auparavant.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

if (!function_exists('psc_verify_annee_de_test')) {
    /** Crée l'année qui couvre $date si elle n'existe pas encore. */
    function psc_verify_annee_de_test($date) {
        global $wpdb;
        $key = Psc_School_Years::key_for_start($date);
        if ($key === '' || Psc_School_Year::get($key)) return;
        $y = (int) substr($key, 0, 4);
        Psc_School_Year::save($key, $y . '-09-01', ($y + 1) . '-07-05', '[]', 48);
        $wpdb->update(psc_table('school_years'), array('statut' => 'archivee'), array('year_key' => $key));
        Psc_School_Year::flush_cache();
    }

    /** Supprime l'année de test couvrant $date : archivée et sans enfant inscrit seulement. */
    function psc_verify_purge_annee_de_test($date) {
        global $wpdb;
        $key = Psc_School_Years::key_for_start($date);
        $year = $key !== '' ? Psc_School_Years::get_by_key($key) : null;
        if (!$year || $year->statut !== 'archivee') return;
        if ($wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('child_school_years') . ' WHERE school_year_id = %d', (int) $year->id))) return;
        Psc_School_Years::delete((int) $year->id);
        $wpdb->delete(psc_table('holidays'), array('year_key' => $key));
        Psc_School_Year::flush_cache();
    }
}
