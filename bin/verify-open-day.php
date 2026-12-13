<?php
/**
 * Script de vérification autonome (RES-06, audit du 11/12/2026) — une
 * seule définition du jour ouvert. Planning, facturation, menus, commande
 * fournisseur et pointage des intervenants doivent voir les mêmes jours,
 * en conditions WP-CLI réelles.
 *
 * Année réservée 2077-2078 (1er septembre - 2 juillet), plages de vacances
 * saisies, un enfant inscrit à la cantine les quatre jours de service. On
 * y pose un férié retiré, un pont ajouté, une fermeture manuelle, une
 * réouverture manuelle dans une plage de vacances, puis, plages vidées,
 * des vacances importées dont un jour est rouvert.
 *
 * Vérifie, pour chaque date d'août 2077 à août 2078 :
 *  - psc_is_school_day() (menus, commande, pointage) = Psc_School_Year::is_school_day()
 *    (planning, facturation) ;
 *  - psc_open_days() de la semaine (jours du pointage des intervenants),
 *    Psc_Menus::open_days() et les lignes de
 *    Psc_Supplier_Orders::compute_counts() (un repas commandé chacune)
 *    contiennent la date si et seulement si c'est un jour d'école ;
 *  - Psc_School_Year::school_days_in_month() (jours facturés du mois)
 *    également ;
 *  - la carte déclarée de l'enfant (Psc_Planning::declared_map()) porte
 *    sa cantine ces jours-là et jamais un autre ;
 * puis les cas attendus : férié retiré ouvert, pont fermé, réouverture
 * manuelle prioritaire sur une plage et sur l'import, hors année fermé,
 * psc_next_open_week() jamais en été.
 *
 * Usage :
 *   wp --require=bin/verify-open-day.php verify-open-day
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

WP_CLI::add_command('verify-open-day', function () {

    if (!function_exists('psc_open_days') || !class_exists('Psc_Supplier_Orders')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    global $wpdb;
    $year_key = '2077-2078';
    $debut    = '2077-09-01';
    $fin      = '2078-07-02';
    $email    = 'verify-open-day@example.invalid';
    $label    = 'verify-open-day';
    $t_par    = psc_table('parents');
    $t_ch     = psc_table('children');
    $t_cal    = psc_table('school_calendar');

    $failures = array();
    $checks   = 0;
    $check = function ($condition, $msg) use (&$failures, &$checks) {
        $checks++;
        if (!$condition) $failures[] = $msg;
    };

    $flush = function () {
        Psc_School_Calendar::flush_closed_cache();
        Psc_School_Year::flush_cache();
        Psc_Planning::flush_cache();
    };
    $purge = function () use ($wpdb, $email, $t_par, $t_ch, $t_cal, $year_key, $flush) {
        $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $t_par WHERE email = %s", $email));
        if ($pid) {
            foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $t_ch WHERE parent_id = %d", $pid)) as $cid) {
                Psc_Planning::delete_for_child((int) $cid);
                $wpdb->delete(psc_table('child_school_years'), array('child_id' => (int) $cid));
            }
            $wpdb->delete($t_ch, array('parent_id' => $pid));
            $wpdb->delete($t_par, array('id' => $pid));
        }
        $wpdb->query("DELETE FROM $t_cal WHERE jour_date BETWEEN '2077-08-01' AND '2078-08-31'");
        $year = Psc_School_Years::get_by_key($year_key);
        if ($year && $year->statut !== 'active') Psc_School_Years::delete((int) $year->id);
        $wpdb->delete(psc_table('holidays'), array('year_key' => $year_key));
        $flush();
    };

    // Premier jour de service (lundi, mardi, jeudi, vendredi) à partir d'une date.
    $service_day = function ($from) {
        $d = $from;
        while (!in_array((int) date('N', strtotime($d)), array(1, 2, 4, 5), true)) {
            $d = gmdate('Y-m-d', strtotime($d . ' +1 day'));
        }
        return $d;
    };
    $insert_cal = function ($date, $closed, $source) use ($wpdb, $t_cal, $label) {
        $now = current_time('mysql');
        $wpdb->query($wpdb->prepare(
            "INSERT INTO $t_cal (jour_date, label, is_closed, source, created_at, updated_at) VALUES (%s, %s, %d, %s, %s, %s)
             ON DUPLICATE KEY UPDATE label = VALUES(label), is_closed = VALUES(is_closed), source = VALUES(source)",
            $date, $label, $closed ? 1 : 0, $source, $now, $now
        ));
    };

    /**
     * Compare tous les chemins sur août 2077 - août 2078 ; $phase nomme
     * la configuration dans les messages.
     */
    $compare = function ($phase, $child_id) use ($check, $flush) {
        $flush();
        $all = array();
        for ($d = '2077-08-01'; $d <= '2078-08-31'; $d = gmdate('Y-m-d', strtotime($d . ' +1 day'))) $all[] = $d;
        $declared = Psc_Planning::declared_map(array($child_id), $all);

        $by_month = array();
        $ecarts = array();
        foreach ($all as $d) {
            $ref = Psc_School_Year::is_school_day($d);
            if (psc_is_school_day($d) !== $ref) $ecarts[] = "$d psc_is_school_day";
            if (!empty($declared[$child_id][$d]['CANT']) !== $ref) $ecarts[] = "$d planning";
            $ym = substr($d, 0, 7);
            if (!isset($by_month[$ym])) $by_month[$ym] = Psc_School_Year::school_days_in_month($ym);
            if (in_array($d, $by_month[$ym], true) !== $ref) $ecarts[] = "$d facturation";
        }

        for ($monday = psc_week_start('2077-08-01'); $monday <= '2078-08-31'; $monday = gmdate('Y-m-d', strtotime($monday . ' +7 days'))) {
            $open = psc_open_days($monday);
            $attendus = array();
            foreach (psc_service_jour_offsets() as $jour => $offset) {
                $d = gmdate('Y-m-d', strtotime($monday . " +{$offset} days"));
                if (Psc_School_Year::is_school_day($d)) $attendus[$jour] = $d;
            }
            if ($open !== $attendus) $ecarts[] = "$monday psc_open_days";
            if (Psc_Menus::open_days($monday) !== $attendus) $ecarts[] = "$monday menus";
            $counts = Psc_Supplier_Orders::compute_counts($monday);
            if (is_wp_error($counts) || array_keys($counts['rows']) !== array_keys($attendus)
                || array_unique(array_column($counts['rows'], 'midi')) !== ($attendus ? array(1) : array())) {
                $ecarts[] = "$monday commande fournisseur";
            }
        }
        $check(!$ecarts, "$phase : chemins divergents " . wp_json_encode(array_slice($ecarts, 0, 10)));
    };

    $mails = 0;
    $capture = function () use (&$mails) { $mails++; return true; };
    add_filter('pre_wp_mail', $capture, 10);
    $purge();

    try {
        $y = Psc_School_Years::ensure($debut, $fin);
        $check(!is_wp_error($y), 'préparation : année de test non créée');
        if (is_wp_error($y)) throw new RuntimeException('année de test');
        $toussaint = array('2077-10-23', '2077-11-07');
        $saved = Psc_School_Year::save($year_key, $debut, $fin, wp_json_encode(array($toussaint)), 48);
        $check($saved === true, 'préparation : calendrier de l’année non enregistré');

        $pid = Psc_Parents::create($email, 'VerifyOpenDay');
        $wpdb->insert($t_ch, array('parent_id' => $pid, 'nom' => 'VerifyOpenDay', 'prenom' => 'Enfant', 'created_at' => current_time('mysql')));
        $cid = (int) $wpdb->insert_id;
        Psc_School_Years::enroll($cid, (int) $y, 'CE1');
        foreach (array(1, 2, 4, 5) as $wd) Psc_Planning::toggle_pattern($cid, $year_key, $wd, 'CANT', true);

        // Férié retiré : redevient un jour d'école. Hors de la plage de
        // Toussaint (le 1er novembre 2077, un lundi, y reste en vacances).
        $ferie = null;
        foreach (Psc_School_Year::holidays($year_key) as $h) {
            if ($h >= $toussaint[0] && $h <= $toussaint[1]) continue;
            if ($service_day($h) === $h) { $ferie = $h; break; }
        }
        $check($ferie !== null, 'préparation : aucun férié un jour de service');
        if ($ferie) Psc_School_Year::remove_holiday($year_key, $ferie);
        // Pont ajouté : fermé.
        $pont = $service_day('2078-03-10');
        Psc_School_Year::add_holiday($year_key, $pont, 'Pont verify');
        // Fermeture manuelle d'un jour d'école.
        $ferme = $service_day('2077-12-01');
        $insert_cal($ferme, true, 'manual');
        // Vacances importées hors des plages : ignorées tant que des plages existent.
        $import = $service_day('2078-02-10');
        $insert_cal($import, true, 'import');
        // Réouverture manuelle d'un jour de la plage de Toussaint.
        $rouvert = $service_day('2077-10-26');
        $flush();
        $check(Psc_School_Year::day_status($rouvert) === 'vacation', 'préparation : le jour de Toussaint n’est pas en vacances');
        $r = Psc_School_Calendar::open_day($rouvert);
        $check($r === true, 'règle 7 : réouverture d’un jour de plage refusée (' . (is_wp_error($r) ? $r->get_error_code() : '') . ')');

        $flush();
        $check($ferie && Psc_School_Year::is_school_day($ferie), 'férié retiré : toujours fermé');
        $check(!Psc_School_Year::is_school_day($pont), 'pont ajouté : ouvert');
        $check(Psc_School_Year::day_status($ferme) === 'closed', 'fermeture manuelle : non reconnue');
        $check(Psc_School_Year::is_school_day($import), 'plages saisies : le calendrier importé ferme encore un jour');
        $check(Psc_School_Year::is_school_day($rouvert), 'règle 7 : la réouverture manuelle ne l’emporte pas sur la plage');
        $check(Psc_School_Year::day_status($service_day('2077-10-28')) === 'vacation', 'plage : un autre jour de Toussaint est ouvert');
        $check(Psc_School_Year::day_status($service_day('2078-07-03')) === 'out_of_term' && Psc_School_Year::day_status($service_day('2077-08-20')) === 'out_of_term', 'hors année : un jour d’été est ouvert');
        $check(!psc_open_days('2078-07-06'), 'hors année : la semaine d’été a des jours ouverts');
        $next = psc_next_open_week('2078-07-04');
        $check($next < '2078-07-03' || $next > '2078-08-31', "hors année : semaine ouverte proposée en été ($next)");
        $compare('plages saisies', $cid);

        // Plages vidées : le calendrier importé s'applique, une réouverture
        // manuelle l'emporte sur lui.
        Psc_School_Year::save($year_key, $debut, $fin, '[]', 48);
        $noel = $service_day('2077-12-21');
        for ($d = '2077-12-18'; $d <= '2078-01-02'; $d = gmdate('Y-m-d', strtotime($d . ' +1 day'))) $insert_cal($d, true, 'import');
        $flush();
        $check(!Psc_School_Year::is_school_day($import) && !Psc_School_Year::is_school_day($noel), 'sans plages : vacances importées ouvertes');
        $r = Psc_School_Calendar::open_day($noel);
        $check($r === true && Psc_School_Year::is_school_day($noel), 'règle 7 : réouverture d’un jour importé sans effet');
        $check(Psc_School_Year::is_school_day($rouvert), 'sans plages : la réouverture de Toussaint est perdue');
        $compare('calendrier importé', $cid);
    } catch (RuntimeException $e) {
        $failures[] = 'arrêt : ' . $e->getMessage();
    } finally {
        $purge();
        remove_filter('pre_wp_mail', $capture, 10);
    }

    $check($mails === 0, "aucun e-mail attendu, $mails envoyé(s)");
    if ($failures) {
        foreach ($failures as $f) WP_CLI::warning($f);
        WP_CLI::error(sprintf('%d/%d vérifications en échec.', count($failures), $checks));
    }
    WP_CLI::success(sprintf('%d vérifications OK (jour ouvert : planning, facturation, menus, commande fournisseur, pointage).', $checks));
});
