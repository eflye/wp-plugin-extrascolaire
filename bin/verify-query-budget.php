<?php
/**
 * Script de vérification autonome (P2-09) — budget de requêtes des
 * lectures en masse, mesuré sur un effectif synthétique.
 *
 * Chaque lecture est mesurée à N puis 2N enfants : le nombre de requêtes
 * ne doit pas grandir avec l'effectif (aucun N+1) et doit rester sous le
 * budget fixé ci-dessous. Le temps et la mémoire sont affichés à titre
 * indicatif, sans seuil : ils dépendent de la machine.
 *
 * Lectures mesurées :
 *  - SIDSCM, semaine d'un service (Psc_Sidscm::week_children()) ;
 *  - planning en lot, un mois pour tous les enfants (declared_map()) ;
 *  - personnes autorisées en lot (authorized_for_children()) ;
 *  - écran Enfants du backoffice (Psc_Admin_Familles::page_children()) ;
 *  - libellés des familles d'une page du journal d'audit
 *    (Psc_Admin_Audit::family_labels()) ;
 *  - versions archivées des factures rectifiées d'un mois
 *    (Psc_Invoices::versions_for_invoices()).
 *
 * Contrôles du portail, hors tableau de budget : fermetures de l'année
 * lues en deux requêtes par le récapitulatif annuel, annulations possibles
 * reprises de sa carte (identiques à une résolution à part), options du
 * rendu chargées en une requête.
 *
 * Usage :
 *   wp --require=bin/verify-query-budget.php verify-query-budget [--n=60]
 *
 * Données synthétiques scopées (adresses verify-budget-*), purgées avant
 * et après.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

WP_CLI::add_command('verify-query-budget', function ($args, $assoc) {

    if (!class_exists('Psc_Sidscm') || !method_exists('Psc_Sidscm', 'week_children')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    // Budget : requêtes maximales par lecture, quel que soit l'effectif.
    $budget = array(
        'SIDSCM, semaine'         => 25,
        'planning en lot, un mois' => 12,
        'personnes autorisées'    => 5,
        'écran Enfants'           => 40,
        // Une requête groupée, plus une ligne par famille ou par facture.
        'journal, familles'       => 1,
        'factures, versions'      => 1,
    );
    // Tolérance d'un effectif au double (requêtes de cache différées).
    $tolerance = 2;

    global $wpdb;
    $n = max(10, (int) ($assoc['n'] ?? 60));
    $t_parent = psc_table('parents');
    $t_child  = psc_table('children');
    $t_pat    = psc_table('pattern');
    $t_pick   = psc_table('pickup_persons');
    $t_inv    = psc_table('invoices');
    $t_invv   = psc_table('invoice_versions');

    $purge = function () use ($wpdb, $t_parent, $t_child, $t_pat, $t_pick, $t_inv, $t_invv) {
        $pids = $wpdb->get_col("SELECT id FROM $t_parent WHERE email LIKE 'verify-budget-%'");
        if (!$pids) return;
        $ph = implode(',', array_map('intval', $pids));
        $wpdb->query("DELETE FROM $t_invv WHERE parent_id IN ($ph)");
        $wpdb->query("DELETE FROM $t_inv WHERE parent_id IN ($ph)");
        $cids = $wpdb->get_col("SELECT id FROM $t_child WHERE parent_id IN ($ph)");
        if ($cids) {
            $cph = implode(',', array_map('intval', $cids));
            $wpdb->query("DELETE FROM $t_pat WHERE child_id IN ($cph)");
            $wpdb->query("DELETE FROM $t_pick WHERE child_id IN ($cph)");
            $wpdb->query('DELETE FROM ' . psc_table('child_school_years') . " WHERE child_id IN ($cph)");
            $wpdb->query("DELETE FROM $t_child WHERE id IN ($cph)");
        }
        $wpdb->query("DELETE FROM $t_parent WHERE id IN ($ph)");
    };
    $purge();

    $config = Psc_School_Year::active();
    if (!$config) WP_CLI::error('Aucune configuration d’année scolaire.');
    $year_id = Psc_School_Year::administrative_id();

    // Semaine d'école de l'année configurée.
    $week = null;
    $cursor = strtotime(psc_week_start($config->date_start));
    for ($i = 0; $i < 52 && $week === null; $i++) {
        $monday = date('Y-m-d', $cursor + $i * WEEK_IN_SECONDS);
        if (psc_open_days($monday)) $week = $monday;
    }
    if ($week === null) WP_CLI::error('Aucune semaine d’école dans l’année configurée.');
    $open_days = psc_open_days($week);
    $month_dates = Psc_School_Year::school_days_in_month(substr($week, 0, 7));

    $created = array();
    $families = array();
    $invoices = array();
    $grow = function ($target) use (&$created, &$families, &$invoices, $wpdb, $t_parent, $t_child, $t_pat, $t_pick, $t_inv, $t_invv, $config, $year_id) {
        $now = current_time('mysql');
        while (count($created) < $target) {
            $i = count($created);
            $wpdb->insert($t_parent, array('email' => "verify-budget-$i@example.invalid", 'nom' => "Budget$i", 'active' => 1, 'created_at' => $now));
            $pid = (int) $wpdb->insert_id;
            $families[] = $pid;
            // Facture rectifiée (version 3) et ses deux versions archivées.
            $wpdb->insert($t_inv, array('parent_id' => $pid, 'mois' => '2099-12', 'total' => 10, 'version' => 3, 'created_at' => $now));
            $inv_id = (int) $wpdb->insert_id;
            $invoices[] = $inv_id;
            foreach (array(1, 2) as $v) {
                $wpdb->insert($t_invv, array('invoice_id' => $inv_id, 'parent_id' => $pid, 'mois' => '2099-12', 'version' => $v, 'total' => 10, 'created_at' => $now, 'archived_at' => $now));
            }
            $wpdb->insert($t_child, array('parent_id' => $pid, 'nom' => "Budget$i", 'prenom' => 'Enfant', 'created_at' => $now));
            $cid = (int) $wpdb->insert_id;
            foreach (array(1, 2, 4, 5) as $wd) {
                foreach (array('CANT', 'GS') as $svc) {
                    $wpdb->insert($t_pat, array('child_id' => $cid, 'school_year' => $config->year_key, 'weekday' => $wd, 'service_code' => $svc, 'created_at' => $now, 'updated_at' => $now));
                }
            }
            foreach (array('Mamie', 'Voisin') as $lien) {
                $wpdb->insert($t_pick, array('child_id' => $cid, 'nom' => "Budget$i", 'prenom' => $lien, 'lien' => $lien, 'telephone' => '0600000000', 'statut' => 'active', 'created_at' => $now, 'updated_at' => $now));
            }
            if ($year_id) {
                Psc_School_Years::enroll($cid, $year_id, 'CE1', 'inscrit');
                // Une assurance par enfant : l'écran Enfants lisait son statut enfant par enfant.
                Psc_Assurances::upsert_row($cid, 'verify-budget/assurance.pdf', 'assurance.pdf', $year_id);
            }
            $created[] = $cid;
        }
    };

    $admins = get_users(array('role' => 'administrator', 'number' => 1));
    $measure = function ($label, callable $fn) use ($wpdb) {
        Psc_Planning::flush_cache();
        Psc_School_Year::flush_cache();
        $before = $wpdb->num_queries;
        $t0 = microtime(true);
        $m0 = memory_get_usage();
        $fn();
        return array(
            'requetes' => $wpdb->num_queries - $before,
            'ms'       => (int) round((microtime(true) - $t0) * 1000),
            'ko'       => (int) round((memory_get_usage() - $m0) / 1024),
        );
    };
    // Lignes d'une page du journal : une par famille, la moitié « pour le
    // compte de » une autre famille.
    $audit_items = function () use (&$families) {
        $items = array();
        foreach ($families as $k => $pid) {
            $items[] = (object) array('acteur_type' => 'famille', 'acteur_id' => $pid, 'pour_le_compte_de' => $k % 2 ? $families[$k - 1] : 0);
        }
        return $items;
    };
    $readings = function () use ($measure, &$created, &$invoices, $audit_items, $open_days, $month_dates, $admins) {
        return array(
            'SIDSCM, semaine' => $measure('sidscm', function () use ($open_days) { Psc_Sidscm::week_children($open_days); }),
            'planning en lot, un mois' => $measure('planning', function () use (&$created, $month_dates) { Psc_Planning::declared_map($created, $month_dates); }),
            'personnes autorisées' => $measure('pickup', function () use (&$created) { Psc_Pickup_Persons::authorized_for_children($created); }),
            'écran Enfants' => $measure('enfants', function () use ($admins) {
                wp_set_current_user((int) $admins[0]->ID);
                ob_start();
                Psc_Admin_Familles::page_children();
                ob_end_clean();
                wp_set_current_user(0);
            }),
            'journal, familles' => $measure('audit', function () use ($audit_items) { Psc_Admin_Audit::family_labels($audit_items()); }),
            'factures, versions' => $measure('versions', function () use (&$invoices) { Psc_Invoices::versions_for_invoices($invoices); }),
        );
    };

    $failures = array();
    try {
        $grow($n);
        $small = $readings();
        $grow(2 * $n);
        $large = $readings();

        foreach ($budget as $label => $max) {
            $a = $small[$label];
            $b = $large[$label];
            WP_CLI::log(sprintf('%-26s %3d → %3d requêtes (N=%d → %d) · %d ms · %d Ko', $label, $a['requetes'], $b['requetes'], $n, 2 * $n, $b['ms'], $b['ko']));
            if ($b['requetes'] - $a['requetes'] > $tolerance) {
                $failures[] = "$label : $a[requetes] → $b[requetes] requêtes quand l'effectif double (N+1)";
            }
            if ($b['requetes'] > $max) {
                $failures[] = "$label : $b[requetes] requêtes, budget $max";
            }
        }

        // Les lectures groupées rendent ce que rendaient les lectures unitaires.
        $labels = Psc_Admin_Audit::family_labels(array_merge($audit_items(), array(
            (object) array('acteur_type' => 'famille', 'acteur_id' => PHP_INT_MAX, 'pour_le_compte_de' => 0),
        )));
        if (($labels[$families[0]] ?? '') !== 'Budget0' || count($labels) !== count($families) + 1
            || strpos((string) ($labels[PHP_INT_MAX] ?? ''), '#' . PHP_INT_MAX) === false) {
            $failures[] = 'journal, familles : libellés différents de la lecture unitaire';
        }
        $grouped = Psc_Invoices::versions_for_invoices($invoices);
        foreach ($invoices as $inv_id) {
            $one = wp_list_pluck(Psc_Invoices::versions_for_invoice($inv_id), 'id');
            if (wp_list_pluck($grouped[$inv_id] ?? array(), 'id') !== $one) {
                $failures[] = "factures, versions : facture $inv_id différente de la lecture unitaire";
                break;
            }
        }
        // Portail : récapitulatif annuel avec les fermetures de toute l'année
        // lues en deux requêtes (et non deux par mois) ; annulations
        // possibles reprises de sa carte, identiques à une résolution à part.
        $sample = $wpdb->get_results('SELECT id, prenom, nom FROM ' . $t_child . ' WHERE id IN (' . implode(',', array_map('intval', array_slice($created, 0, 3))) . ') ORDER BY id');
        $sample_ids = array_map('intval', wp_list_pluck($sample, 'id'));
        Psc_Planning::flush_cache();
        Psc_School_Calendar::flush_closed_cache();
        $calendar_reads = 0;
        $count_calendar = function ($sql) use (&$calendar_reads) {
            if (strpos($sql, psc_table('school_calendar')) !== false) $calendar_reads++;
            return $sql;
        };
        add_filter('query', $count_calendar);
        $resolution = Psc_Planning::year_summary_with_map($sample);
        remove_filter('query', $count_calendar);
        $year_months = count(Psc_School_Year::months());
        WP_CLI::log(sprintf('%-26s %3d requêtes de calendrier (%d mois)', 'récapitulatif annuel', $calendar_reads, $year_months));
        if ($calendar_reads > 2) {
            $failures[] = "récapitulatif annuel : $calendar_reads lectures du calendrier, 2 attendues pour toute l'année";
        }
        if (Psc_Planning::year_summary($sample) !== $resolution['summary']) {
            $failures[] = 'récapitulatif annuel : year_summary() et year_summary_with_map() divergent';
        }
        $absence_dates = Psc_School_Year::school_days($config->date_start, $config->date_end);
        $subset = new ReflectionMethod('Psc_Frontend', 'declared_subset');
        $subset->setAccessible(true);
        if ($subset->invoke(null, $resolution['map'], $sample_ids, $absence_dates) !== Psc_Planning::declared_map($sample_ids, $absence_dates)) {
            $failures[] = 'portail : annulations possibles différentes d’une résolution à part';
        }
        // Dates hors de la carte : résolues à part, même résultat.
        if ($subset->invoke(null, array(), $sample_ids, $absence_dates) !== Psc_Planning::declared_map($sample_ids, $absence_dates)) {
            $failures[] = 'portail : dates absentes de la carte non résolues';
        }

        // Portail : options lues au rendu chargées en une requête.
        foreach (Psc_Frontend::PORTAL_OPTIONS as $name) wp_cache_delete($name, 'options');
        wp_cache_delete('notoptions', 'options');
        $q = $wpdb->num_queries;
        Psc_Frontend::prime_portal_options();
        $primed = $wpdb->num_queries - $q;
        $q = $wpdb->num_queries;
        foreach (Psc_Frontend::PORTAL_OPTIONS as $name) get_option($name);
        if ($primed > 1 || $wpdb->num_queries !== $q) {
            $failures[] = sprintf('portail : options lues en %d + %d requêtes, 1 attendue', $primed, $wpdb->num_queries - $q);
        }

        // Les gabarits ne relisent plus ligne à ligne.
        $tpl_factures = (string) file_get_contents(PSC_PATH . 'templates/admin-factures.php');
        $tpl_audit = (string) file_get_contents(PSC_PATH . 'templates/admin-audit.php');
        if (strpos($tpl_factures, 'versions_for_invoice(') !== false) {
            $failures[] = 'factures, versions : le gabarit lit encore les versions facture par facture';
        }
        if (strpos($tpl_audit, '->get_row(') !== false) {
            $failures[] = 'journal, familles : le gabarit lit encore les familles ligne par ligne';
        }
    } finally {
        $purge();
    }

    if ($failures) {
        foreach ($failures as $failure) WP_CLI::warning($failure);
        WP_CLI::error(count($failures) . ' dépassement(s) de budget.');
    }
    WP_CLI::success('Budget de requêtes respecté pour ' . count($budget) . ' lectures.');
});
