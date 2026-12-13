<?php
/**
 * Calendrier scolaire : vacances, jours d'école, semaines de service.
 * Le jour d'école est celui de Psc_School_Year (une seule définition).
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Un jour est-il un jour d'école (donc de service périscolaire/cantine
 * potentiel) ? Même règle que le planning et la facturation
 * (Psc_School_Year::day_status()) : bornée aux dates d'une année, plages
 * de vacances et fériés de l'année, corrections manuelles prioritaires.
 */
function psc_is_school_day($date_str) {
    return Psc_School_Year::is_school_day($date_str);
}

/**
 * Décalage en jours depuis le lundi pour chacun des 4 jours de service
 * (lundi/mardi/jeudi/vendredi) — le mercredi n'est jamais un jour de
 * service périscolaire/cantine. Seule liste des jours de service : menus
 * de cantine, commandes fournisseur et notes du fournisseur la lisent.
 */
function psc_service_jour_offsets() {
    return array('lundi' => 0, 'mardi' => 1, 'jeudi' => 3, 'vendredi' => 4);
}

/**
 * Jours scolaires ouverts (parmi lundi/mardi/jeudi/vendredi) de la
 * semaine donnée, sous la forme [jour => date Y-m-d]. Un jour fermé
 * (vacances, jour férié, fermeture ponctuelle) n'a pas de service
 * périscolaire/cantine ce jour-là, donc rien à saisir ni à commander.
 */
function psc_open_days($monday) {
    $monday = psc_week_start($monday);
    if (!$monday) return array();
    $dates = array();
    foreach (psc_service_jour_offsets() as $jour => $offset) {
        $dates[$jour] = gmdate('Y-m-d', strtotime($monday . " +{$offset} days"));
    }
    Psc_School_Calendar::preload_closed(array_values($dates));
    Psc_School_Calendar::preload_manual_closed(array_values($dates));
    return array_filter($dates, 'psc_is_school_day');
}

/**
 * Premier lundi (à partir de $from_date) dont la semaine contient au
 * moins un jour scolaire ouvert — évite de proposer par défaut une
 * semaine entièrement fermée (vacances, pont...).
 */
function psc_next_open_week($from_date) {
    $monday = psc_week_start($from_date);
    if (!$monday) return false;
    for ($i = 0; $i < 26; $i++) {
        if (!empty(psc_open_days($monday))) return $monday;
        $monday = gmdate('Y-m-d', strtotime($monday . ' +7 days'));
    }
    return $monday; // garde-fou : calendrier scolaire mal configuré / jamais chargé
}

/**
 * Année de rentrée en cours (ex : 2026 du 1er août 2026 au 31 juillet
 * 2027), selon la règle unique de Psc_School_Year::rentree_year() : août
 * appartient à l'année qui commence, comme pour la clé d'une année. Sert de
 * repère pour dater les documents (assurance, dossiers) quand aucune année
 * scolaire n'est explicitement fournie.
 *
 * @param int|null $timestamp Horodatage Unix (UTC) ; maintenant par défaut.
 */
function psc_rentree_year($timestamp = null) {
    // Horodatage Unix réel (UTC), lu au fuseau du site par wp_date() :
    // current_time('timestamp') est déprécié et décalé (AGENTS §4.1).
    $ts = $timestamp ? (int) $timestamp : time();
    return Psc_School_Year::rentree_year(wp_date('Y-m-d', $ts));
}
