<?php
if (!defined('ABSPATH')) exit;

/**
 * Présences déclarées : consultation, correction par la mairie, export.
 *
 * L'unité est le MOIS de l'année scolaire (navigation mois par mois) — la
 * correction de la mairie écrit des exceptions (ajout / retrait), sans être
 * soumise au verrou de 48 h : elle corrige au dernier moment, comme elle
 * pouvait supprimer une ligne de l'ancienne table. La source de vérité est
 * unique (psc_is_declared) : ce que la mairie voit est exactement ce que la
 * facturation comptera.
 */
class Psc_Admin_Inscriptions extends Psc_Admin_Base {

    public static function init() {
        add_action('admin_post_psc_admin_update_registrations', array(__CLASS__, 'handle_admin_update_registrations'));
        add_action('admin_post_psc_export_csv', array(__CLASS__, 'handle_export_csv'));
    }

    public static function page_inscriptions() {
        if (!current_user_can('psc_manage_presence')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;

        Psc_School_Year::ensure_default();

        // Navigation mois par mois sur toutes les années enregistrées : les
        // présences de juin et juillet se corrigent encore quand l'année
        // suivante couvre déjà la date du jour. L'année affichée (classes
        // comprises) est celle du mois demandé, sinon l'année courante.
        $months_by_year = array();
        foreach (array_reverse(Psc_School_Year::all()) as $row) {
            $months_by_year[$row->year_key] = Psc_School_Year::months($row->year_key);
        }
        $mois = isset($_GET['mois']) ? sanitize_text_field(wp_unslash($_GET['mois'])) : '';
        $annee = null;
        if (preg_match('/^\d{4}-\d{2}$/', $mois)) {
            foreach (Psc_School_Year::all() as $row) {
                if (in_array($mois, wp_list_pluck($months_by_year[$row->year_key], 'key'), true)) { $annee = $row; break; }
            }
        }
        if (!$annee) {
            $annee = Psc_School_Year::active();
            $month_keys = $annee ? wp_list_pluck($months_by_year[$annee->year_key], 'key') : array();
            $today = current_time('Y-m');
            $mois = in_array($today, $month_keys, true) ? $today : ($month_keys ? $month_keys[0] : '');
        }

        $parents   = Psc_Parents::all();
        $parent_id = psc_get_int('parent_id');
        $selected_parent = $parent_id ? Psc_Parents::get_by_id($parent_id) : null;

        $children = array();
        $month_dates = array();
        $declared    = array();
        $explicit    = array();
        $services    = psc_services();

        if ($selected_parent && $mois && $annee) {
            $t_child  = psc_table('children');
            $t_cy     = psc_table('child_school_years');
            $year_id  = (int) $annee->id;
            $children = $wpdb->get_results($wpdb->prepare(
                "SELECT c.*, cy.classe AS classe
                 FROM $t_child c
                 LEFT JOIN $t_cy cy ON cy.child_id = c.id AND cy.school_year_id = %d
                 WHERE c.parent_id = %d ORDER BY c.nom", $year_id, $parent_id
            ));

            $month_dates = Psc_School_Year::school_days_in_month($mois);
            Psc_School_Calendar::preload_closed($month_dates);
            if (!empty($children) && $month_dates) {
                $child_ids = array_map(function ($c) { return (int) $c->id; }, $children);
                $declared = Psc_Planning::declared_map($child_ids, $month_dates);
                $explicit = Psc_Planning::month_explicit_map($child_ids, $mois);
            }
        }

        $psc_msg = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        include PSC_PATH . 'templates/admin-inscriptions.php';
    }

    /**
     * Correction de la mairie : le POST porte l'état complet des cases du
     * mois (regs[enfant][date][service]) pour la famille affichée. Les cases
     * changées par rapport à l'écran sont écrites en exceptions
     * (psc_correction_writes), puis le changement de l'état effectif est
     * notifié à la famille.
     */
    public static function handle_admin_update_registrations() {
        self::guard('psc_admin_update_registrations');

        $parent_id = psc_post_int('parent_id');
        $mois      = psc_post('mois');
        if (!$parent_id || !preg_match('/^\d{4}-\d{2}$/', $mois)) {
            self::redirect('psc_inscriptions', 'invalid');
        }

        $parent = Psc_Parents::get_by_id($parent_id);
        if (!$parent) self::redirect('psc_inscriptions', 'invalid');

        $dates = Psc_School_Year::school_days_in_month($mois);
        if (!$dates) self::redirect_to_inscriptions($parent_id, $mois, 'invalid');

        $children = array();
        global $wpdb;
        $t_child  = psc_table('children');
        $children = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $t_child WHERE parent_id = %d ORDER BY nom", $parent_id
        ));
        if (empty($children)) {
            self::redirect_to_inscriptions($parent_id, $mois, 'unchanged');
        }

        $child_ids = array_map(function ($c) { return (int) $c->id; }, $children);
        $child_set = array_flip($child_ids);
        $dates_set = array_flip($dates);

        // État soumis (cases cochées du formulaire).
        $submitted = array();
        $regs_post = isset($_POST['regs']) && is_array($_POST['regs']) ? wp_unslash($_POST['regs']) : array();
        foreach ($regs_post as $cid => $by_date) {
            $cid = (int) $cid;
            if (!isset($child_set[$cid]) || !is_array($by_date)) continue;
            foreach ($by_date as $date => $svcs) {
                $date = sanitize_text_field((string) $date);
                if (!isset($dates_set[$date]) || !is_array($svcs)) continue;
                foreach ($svcs as $svc => $on) {
                    $svc = strtoupper(sanitize_key((string) $svc));
                    if (!psc_is_valid_service($svc)) continue;
                    $submitted[$cid . '|' . $date . '|' . $svc] = true;
                }
            }
        }

        $before = self::declared_keys($child_ids, $dates);

        // La mairie n'est pas soumise au délai de modification.
        $displayed = Psc_Planning::month_explicit_map($child_ids, $mois);
        $failed = 0;
        foreach (psc_correction_writes($displayed, $submitted) as $write) {
            list($cid, $date, $svc, $on) = $write;
            $r = Psc_Planning::toggle_exception($cid, $date, $svc, $on, true);
            if (!in_array($r['status'], array('added', 'removed'), true)) $failed++;
        }

        // La famille est informée de ce qui a réellement changé dans son
        // planning effectif, pas des cases touchées.
        Psc_Planning::flush_cache();
        $after = self::declared_keys($child_ids, $dates);
        $diff_added   = array_keys(array_diff_key($after, $before));
        $diff_removed = array_keys(array_diff_key($before, $after));

        $mailed = false;
        if ($diff_added || $diff_removed) {
            $mailed = (bool) Psc_Mailer::send_admin_correction($parent, Psc_School_Year::year_key_for_date($dates[0]), $children, psc_services(), $diff_added, $diff_removed);
        }

        // Regroupement par requête : la correction porte potentiellement sur
        // plusieurs enfants, jours et services — une seule ligne, le détail
        // (nombre d'ajouts/retraits) en meta plutôt qu'une ligne par triplet.
        Psc_Audit::log('planning.correction_mairie', array(
            'objet_type' => 'planning', 'famille_id' => $parent_id,
            'meta' => array('mois' => $mois, 'ajouts' => count($diff_added), 'retraits' => count($diff_removed), 'echecs' => $failed, 'email' => $mailed),
            'resume' => sprintf(__('Correction du planning de %s pour %s (%d ajout(s), %d retrait(s)).', 'periscolaire-registration'), trim($parent->nom . ' ' . $parent->prenom) ?: $parent->email, $mois, count($diff_added), count($diff_removed)),
        ));

        if ($failed) {
            $msg = 'partial';
        } elseif (!$diff_added && !$diff_removed) {
            $msg = 'unchanged';
        } else {
            $msg = $mailed ? 'saved' : 'saved_mail_failed';
        }
        self::redirect_to_inscriptions($parent_id, $mois, $msg);
    }

    /**
     * @param int[]    $child_ids
     * @param string[] $dates
     * @return array<string, true> Clés « enfant|date|prestation » déclarées.
     */
    private static function declared_keys(array $child_ids, array $dates) {
        $keys = array();
        foreach (Psc_Planning::declared_map($child_ids, $dates) as $cid => $by_date) {
            foreach ($by_date as $date => $by_svc) {
                foreach ($by_svc as $svc => $on) {
                    if ($on) $keys[$cid . '|' . $date . '|' . $svc] = true;
                }
            }
        }
        return $keys;
    }

    private static function redirect_to_inscriptions($parent_id, $mois, $msg) {
        wp_safe_redirect(add_query_arg(array(
            'page'         => 'psc_inscriptions',
            'parent_id'    => $parent_id,
            'mois'         => $mois,
            'psc_msg'      => $msg,
        ), admin_url('admin.php')));
        exit;
    }

    /**
     * Export CSV des présences déclarées : mois de l'année scolaire (toutes
     * familles), via la source de vérité unique. La mairie vise l'export
     * des effectifs prévisionnels par jour et par service — ce fichier est
     * la base révisable ; l'export dédié prestataire (commande cantine)
     * vit dans Psc_Supplier_Orders.
     */
    public static function handle_export_csv() {
        if (!current_user_can('psc_manage_presence')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }
        check_admin_referer('psc_export_csv');

        $mois = sanitize_text_field(wp_unslash($_GET['mois'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}$/', $mois)) {
            wp_die(esc_html__('Mois invalide.', 'periscolaire-registration'));
        }

        global $wpdb;
        $dates = Psc_School_Year::school_days_in_month($mois);
        if (!$dates) {
            wp_die(esc_html__('Aucun jour d\'école ce mois-ci.', 'periscolaire-registration'));
        }

        $t_child = psc_table('children');
        $t_cy = psc_table('child_school_years');
        // Année du mois exporté, pas l'année active : un export de
        // septembre fait avant le passage d'année reste juste.
        $year_id = Psc_School_Years::id_for_date(reset($dates));
        $children = $wpdb->get_results(
            "SELECT c.*, cy.classe, p.email AS parent_email
             FROM $t_child c
             INNER JOIN $t_cy cy ON cy.child_id = c.id AND cy.school_year_id = " . (int) $year_id . " AND cy.statut = 'inscrit'
             LEFT JOIN " . psc_table('parents') . " p ON p.id = c.parent_id
             WHERE p.active = 1
             ORDER BY c.nom, c.prenom"
        );
        if (!$children) {
            wp_die(esc_html__('Aucun enfant actif.', 'periscolaire-registration'));
        }

        $child_ids = array_map(function ($c) { return (int) $c->id; }, $children);
        $declared = Psc_Planning::declared_map($child_ids, $dates);
        $sans_repas = Psc_Sans_Repas::periods($child_ids);

        $filename = 'inscriptions-periscolaire-' . $mois . '-' . gmdate('Ymd') . '.csv';

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel
        fputcsv($out, array(
            __('Nom', 'periscolaire-registration'),
            __('Prénom', 'periscolaire-registration'),
            __('Classe', 'periscolaire-registration'),
            __('Contact parent', 'periscolaire-registration'),
            __('Date', 'periscolaire-registration'),
            __('Jour', 'periscolaire-registration'),
            __('Service', 'periscolaire-registration'),
        ), ';');
        foreach ($children as $row) {
            foreach ($dates as $date) {
                foreach (psc_billing_services(isset($declared[$row->id][$date]) ? $declared[$row->id][$date] : array(), psc_period_contains($sans_repas[(int) $row->id] ?? array(), $date), null, $date) as $svc) {
                    // psc_csv_escape() neutralise les formules Excel : les noms
                    // proviennent d'une saisie parent, donc de données non fiables.
                    fputcsv($out, array(
                        psc_csv_escape($row->nom),
                        psc_csv_escape($row->prenom),
                        psc_csv_escape($row->classe),
                        psc_csv_escape($row->parent_email),
                        $date,
                        psc_day_label($date),
                        $svc,
                    ), ';');
                }
            }
        }
        fclose($out);
        exit;
    }
}
