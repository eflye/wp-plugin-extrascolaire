<?php
/**
 * Script de vérification autonome — ciblage des messages par service
 * (feuille de route §6.7, « Ciblage des messages »). Même rôle que
 * bin/verify-planning-states.php : ce script joue celui du test unitaire,
 * en conditions WP-CLI réelles.
 *
 * Une famille n'est destinataire d'un message « service » que si l'un de
 * ses enfants inscrits y est réellement attendu un jour ouvert de la
 * période (Psc_Messages::service_target_dates()), selon la règle commune
 * du planning (Psc_Planning::declared_map()). Vérifie :
 *  - un ajout de cantine un jour ouvert cible la famille pour la cantine,
 *    pas pour l'accueil du soir ;
 *  - un ajout de cantine posé sur un jour où la cantine est fermée ne la
 *    cible pas ;
 *  - un rythme de cantine d'un enfant « cantine sans repas » ne la cible
 *    pas pour la cantine (midi sans repas ≠ cantine) ;
 *  - un rythme au forfait cible la famille pour les trois services ;
 *  - un enfant sorti n'est plus attendu : seul le service de son frère
 *    resté inscrit cible la famille ;
 *  - une famille désactivée n'est jamais ciblée ;
 *  - le ciblage garde un nombre de requêtes constant (résolution en lot).
 *
 * Usage :
 *   wp --require=bin/verify-message-targets.php verify-message-targets
 *
 * Familles de test dédiées (adresses verify-message-targets-*), fermeture
 * de cantine posée par le script : supprimées avant et après le run.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

WP_CLI::add_command('verify-message-targets', function () {

    if (!method_exists('Psc_Messages', 'service_target_dates') || !class_exists('Psc_Planning')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    global $wpdb;
    $t_parent = psc_table('parents');
    $t_child  = psc_table('children');
    $t_cy     = psc_table('child_school_years');
    $t_pat    = psc_table('pattern');
    $t_exc    = psc_table('exception');
    $t_svc    = psc_table('service_closures');
    $t_csr    = psc_table('sans_repas');
    $prefix   = 'verify-message-targets-';
    $closure_label = 'VerifyMessageTargets';

    $purge = function () use ($wpdb, $t_parent, $t_child, $t_cy, $t_pat, $t_exc, $t_svc, $t_csr, $prefix, $closure_label) {
        $pids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $t_parent WHERE email LIKE %s", $wpdb->esc_like($prefix) . '%'));
        foreach ($pids as $pid) {
            foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $t_child WHERE parent_id = %d", (int) $pid)) as $cid) {
                foreach (array($t_pat, $t_exc, $t_cy, $t_csr) as $t) $wpdb->delete($t, array('child_id' => (int) $cid));
                $wpdb->delete($t_child, array('id' => (int) $cid));
            }
            $wpdb->delete($t_parent, array('id' => (int) $pid));
        }
        $wpdb->delete($t_svc, array('label' => $closure_label));
        Psc_Planning::flush_cache();
    };
    $purge();

    // Base vierge (CI) : pas encore d'année administrative ; on active
    // l'année par défaut qui couvre aujourd'hui, comme le ferait la mairie.
    $year = Psc_School_Year::administrative();
    if (!$year) {
        $default = Psc_School_Year::ensure_default();
        if ($default) {
            $activated = Psc_School_Year::activate((int) $default->id);
            if (is_wp_error($activated)) WP_CLI::error($activated->get_error_message());
        }
        $year = Psc_School_Year::administrative();
    }
    if (!$year) WP_CLI::error('Aucune année scolaire active.');
    $dates = Psc_Messages::service_target_dates($year);

    // Deux jours de la période sans fermeture de cantine : l'un reste
    // ouvert, l'autre reçoit la fermeture posée par le script.
    $closed_cant = array();
    if ($dates) {
        $ph = implode(',', array_fill(0, count($dates), '%s'));
        $closed_cant = $wpdb->get_col($wpdb->prepare("SELECT jour_date FROM $t_svc WHERE service = 'CANT' AND jour_date IN ($ph)", $dates));
    }
    $free = array_values(array_diff($dates, $closed_cant));
    if (count($free) < 2) WP_CLI::error('La période ciblée compte moins de deux jours d’école ouverts à la cantine.');
    $d_open = $free[0];
    $d_closed = $free[1];
    $weekday = (int) date('N', strtotime($d_open));

    $failures = array();
    $checks = 0;
    $check = function ($condition, $label) use (&$failures, &$checks) {
        $checks++;
        if (!$condition) $failures[] = $label;
    };

    $now = current_time('mysql');
    $n = 0;
    $family = function ($active = 1) use ($wpdb, $t_parent, $prefix, $now, &$n) {
        $n++;
        $wpdb->insert($t_parent, array('email' => $prefix . $n . '@example.invalid', 'nom' => 'VerifyMessageTargets' . $n, 'active' => $active, 'created_at' => $now));
        return (int) $wpdb->insert_id;
    };
    $child = function ($pid, $statut = 'inscrit') use ($wpdb, $t_child, $t_cy, $year, $now) {
        $wpdb->insert($t_child, array('parent_id' => $pid, 'nom' => 'VerifyMessageTargets', 'prenom' => 'Lou', 'created_at' => $now));
        $cid = (int) $wpdb->insert_id;
        $row = array('child_id' => $cid, 'school_year_id' => (int) $year->id, 'classe' => 'CP', 'statut' => $statut, 'date_inscription' => $now);
        if ($statut === 'sorti') $row['sorti_le'] = $now;
        $wpdb->insert($t_cy, $row);
        return $cid;
    };
    $pattern = function ($cid, $code) use ($wpdb, $t_pat, $year, $weekday, $now) {
        $wpdb->insert($t_pat, array('child_id' => $cid, 'school_year' => $year->year_key, 'weekday' => $weekday, 'service_code' => $code, 'created_at' => $now, 'updated_at' => $now));
    };
    $add = function ($cid, $date, $code) use ($wpdb, $t_exc, $now) {
        $wpdb->insert($t_exc, array('child_id' => $cid, 'jour_date' => $date, 'service_code' => $code, 'value' => 1, 'created_at' => $now));
    };
    $targets = function ($service) {
        Psc_Planning::flush_cache();
        return Psc_Messages::resolve_targets('service', array('service' => $service));
    };

    try {
        // Fermeture de la cantine sur $d_closed.
        $wpdb->insert($t_svc, array('jour_date' => $d_closed, 'service' => 'CANT', 'label' => $closure_label, 'created_at' => $now, 'updated_at' => $now));

        // 1. Ajout de cantine un jour ouvert.
        $f_open = $family();
        $add($child($f_open), $d_open, 'CANT');

        // 2. Ajout de cantine le seul jour où elle est fermée.
        $f_closed = $family();
        $add($child($f_closed), $d_closed, 'CANT');

        // 3. Rythme de cantine d'un enfant « cantine sans repas ».
        $f_csr = $family();
        $c_csr = $child($f_csr);
        $pattern($c_csr, 'CANT');
        Psc_Sans_Repas::set($c_csr, true, '2000-01-01');

        // 4. Rythme au forfait.
        $f_forf = $family();
        $pattern($child($f_forf), psc_forfait_code());

        // 5. Enfant sorti (rythme de cantine conservé) et frère inscrit au soir.
        $f_exit = $family();
        $pattern($child($f_exit, 'sorti'), 'CANT');
        $pattern($child($f_exit), 'GS');

        // 6. Famille désactivée.
        $f_off = $family(0);
        $pattern($child($f_off), 'CANT');

        $cantine = $targets('cantine');
        $soir    = $targets('accueil_soir');
        $matin   = $targets('accueil_matin');

        $check(in_array($f_open, $cantine, true), 'ajout de cantine un jour ouvert : famille non ciblée pour la cantine');
        $check(!in_array($f_open, $soir, true), 'ajout de cantine : famille ciblée pour l’accueil du soir');
        $check(!in_array($f_closed, $cantine, true), 'ajout de cantine un jour de fermeture : famille ciblée');
        $check(!in_array($f_csr, $cantine, true), 'enfant « cantine sans repas » : famille ciblée pour la cantine');
        $check(in_array($f_forf, $cantine, true), 'forfait : famille non ciblée pour la cantine');
        $check(in_array($f_forf, $soir, true), 'forfait : famille non ciblée pour l’accueil du soir');
        $check(in_array($f_forf, $matin, true), 'forfait : famille non ciblée pour l’accueil du matin');
        $check(!in_array($f_exit, $cantine, true), 'enfant sorti : famille ciblée pour la cantine');
        $check(in_array($f_exit, $soir, true), 'frère inscrit au soir : famille non ciblée pour l’accueil du soir');
        $check(!in_array($f_off, $cantine, true), 'famille désactivée ciblée');

        // Le compte du ciblage suit la même règle.
        $count = Psc_Messages::count_targets('service', array('service' => 'cantine'));
        $check((int) $count['familles'] === count($cantine), 'compte des familles différent de la liste ciblée');

        // Budget de requêtes : résolution en lot, indépendante du nombre
        // d'enfants (les sept de ce script et ceux du site).
        Psc_Planning::flush_cache();
        $before = (int) $wpdb->num_queries;
        Psc_Messages::resolve_targets('service', array('service' => 'cantine'));
        $spent = (int) $wpdb->num_queries - $before;
        $check($spent <= 25, "ciblage par service : $spent requêtes (25 au plus attendues)");
    } finally {
        $purge();
    }

    if ($failures) {
        foreach ($failures as $f) WP_CLI::warning($f);
        WP_CLI::error(count($failures) . " échec(s) sur $checks vérification(s).");
    }
    WP_CLI::success("$checks vérifications : le ciblage par service suit le planning.");
});
