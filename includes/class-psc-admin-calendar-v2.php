<?php
if (!defined('ABSPATH')) exit;

/**
 * « Année scolaire » (slug psc_school_calendar_v2, conservé de l'ancien
 * « Calendrier scolaire en cours » — réorganisation du menu, §5) : deux
 * écrans historiques réunis sous une barre d'onglets WordPress native
 * (nav-tab-wrapper) plutôt que deux entrées de menu distinctes.
 *
 *   - ?tab=calendrier (défaut) : vue visuelle mois/semaine (façon Google
 *     Calendar) du calendrier scolaire, avec le statut de chaque jour ET
 *     de chacune des 3 prestations du jour (garderie matin, cantine,
 *     garderie soir), fermables/réouvrables individuellement en plus de
 *     la fermeture du jour entier proposée par l'onglet Historique.
 *   - ?tab=historique : l'ancien écran « Années scolaires », rendu par
 *     Psc_Admin_School_Years::page_school_years() — création/activation/
 *     archivage des années, import du calendrier officiel, passage
 *     d'année, configuration du planning.
 *
 * Le contenu de chaque onglet est inchangé (cf. templates/admin-calendar-v2.php
 * et templates/admin-annees.php, simplement privés de leur wrap/<h1> propre
 * — fournis ici). Classe volontairement isolée (assets, endpoints AJAX
 * propres) pour limiter les risques de régression sur Psc_Admin — seul
 * l'enregistrement du menu vit dans Psc_Admin::menu().
 */
class Psc_Admin_Calendar_V2 {

    public static function init() {
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));

        add_action('wp_ajax_psc_cal_v2_preview_close_day', array(__CLASS__, 'ajax_preview_close_day'));
        add_action('wp_ajax_psc_cal_v2_close_day', array(__CLASS__, 'ajax_close_day'));
        add_action('wp_ajax_psc_cal_v2_open_day', array(__CLASS__, 'ajax_open_day'));
        add_action('wp_ajax_psc_cal_v2_preview_close_service', array(__CLASS__, 'ajax_preview_close_service'));
        add_action('wp_ajax_psc_cal_v2_close_service', array(__CLASS__, 'ajax_close_service'));
        add_action('wp_ajax_psc_cal_v2_open_service', array(__CLASS__, 'ajax_open_service'));
    }

    public static function assets($hook) {
        if (strpos($hook, 'psc_school_calendar_v2') === false) return;
        wp_enqueue_style('psc-admin', PSC_URL . 'assets/css/admin.css', array(), PSC_VERSION);
        wp_enqueue_style('psc-admin-calendar-v2', PSC_URL . 'assets/css/admin-calendar-v2.css', array('psc-admin'), PSC_VERSION);
        // Mécanique AJAX commune (assets/js/psc-ajax.js) : déclarée en
        // dépendance pour que WordPress garantisse l'ordre de chargement.
        wp_enqueue_script('psc-ajax', PSC_URL . 'assets/js/psc-ajax.js', array(), PSC_VERSION, true);
        wp_enqueue_script('psc-admin-calendar-v2', PSC_URL . 'assets/js/admin-calendar-v2.js', array('psc-ajax'), PSC_VERSION, true);
        wp_localize_script('psc-admin-calendar-v2', 'PSC_CAL_V2', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('psc_calendar_v2'),
            'services' => psc_services(),
            // Idem : la liste des prestations élémentaires vient du serveur.
            'unit_services' => psc_unit_services(),
            // Libellés du menu contextuel et des popins de confirmation,
            // traduits côté serveur (%s remplacés côté navigateur).
            'i18n' => array(
                'ajax_error'            => __('Une erreur est survenue, merci de réessayer.', 'periscolaire-registration'),
                'reopen_day'            => __('Réouvrir ce jour', 'periscolaire-registration'),
                'reopen_date'           => __('Réouvrir le %s ?', 'periscolaire-registration'),
                'close_all_day'         => __('Fermer tout le jour', 'periscolaire-registration'),
                'reopen_service'        => __('Réouvrir %s', 'periscolaire-registration'),
                'reopen_service_date'   => __('Réouvrir %s le %s ?', 'periscolaire-registration'),
                'close_service'         => __('Fermer %s', 'periscolaire-registration'),
                'close_date'            => __('Fermer le %s', 'periscolaire-registration'),
                'close_service_date'    => __('Fermer %s le %s ?', 'periscolaire-registration'),
                // Le planning étant calculé (rythme + exceptions), rien
                // n'est supprimé en base : la fermeture soustrait le jour
                // au calcul — non facturé, absent des listes.
                'preview_day'           => __('%s déclaration(s) de %s famille(s) passeront à « non déclaré » ce jour-là. Ces prestations ne seront pas facturées, et chaque famille recevra un e-mail.', 'periscolaire-registration'),
                'no_registrations'      => __('Aucune déclaration ce jour-là.', 'periscolaire-registration'),
                'preview_service_direct' => __('%s déclaration(s) de %s passeront à « non déclaré » (%s famille(s), non facturées).', 'periscolaire-registration'),
                'preview_service_forf'  => __('%s enfant(s) au forfait journée (%s famille(s)) : ce jour-là, leurs prestations restantes seront facturées à leur tarif, et chaque famille recevra un e-mail.', 'periscolaire-registration'),
            ),
        ));
    }

    /* ------------------------------------------------------------------
     * Page
     * ------------------------------------------------------------------ */

    public static function page_calendar_v2() {
        if (!current_user_can('psc_manage_config')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));

        $tab = (isset($_GET['tab']) && sanitize_key(wp_unslash($_GET['tab'])) === 'historique') ? 'historique' : 'calendrier';

        echo '<div class="wrap psc-admin">';
        echo '<h1>' . esc_html__('Année scolaire', 'periscolaire-registration') . '</h1>';
        psc_admin_tab_nav('psc_school_calendar_v2', array(
            'calendrier' => __('Calendrier', 'periscolaire-registration'),
            'historique' => __('Historique', 'periscolaire-registration'),
        ), $tab);

        if ($tab === 'historique') {
            Psc_Admin_School_Years::page_school_years();
        } else {
            self::render_calendrier_tab();
        }

        echo '</div>';
    }

    private static function render_calendrier_tab() {
        $view = (isset($_GET['view']) && sanitize_key(wp_unslash($_GET['view'])) === 'week') ? 'week' : 'month';

        if ($view === 'week') {
            $week_param = isset($_GET['week']) ? psc_valid_date(sanitize_text_field(wp_unslash($_GET['week']))) : false;
            $week_start = $week_param ?: psc_today();
            $dates      = self::week_dates($week_start);
            $month      = null;
        } else {
            $month_raw = isset($_GET['month']) ? sanitize_text_field(wp_unslash($_GET['month'])) : '';
            $month     = preg_match('/^\d{4}-\d{2}$/', $month_raw) ? $month_raw : substr(psc_today(), 0, 7);
            $dates     = self::month_dates($month);
            $week_start = null;
        }

        $days          = self::build_days($dates);
        $services_meta = psc_services();

        include PSC_PATH . 'templates/admin-calendar-v2.php';
    }

    /* ------------------------------------------------------------------
     * Construction de la grille
     * ------------------------------------------------------------------ */

    /** Toutes les dates (Y-m-d) de la grille mois (semaines complètes lundi-dimanche encadrant le mois). */
    public static function month_dates($month) {
        $first = DateTime::createFromFormat('Y-m-d', $month . '-01');
        $first->setTime(0, 0);

        $grid_start = clone $first;
        $dow = (int) $grid_start->format('N');
        $grid_start->modify('-' . ($dow - 1) . ' days');

        $last = clone $first;
        $last->modify('last day of this month');
        $grid_end = clone $last;
        $dow_end = (int) $grid_end->format('N');
        $grid_end->modify('+' . (7 - $dow_end) . ' days');

        $dates = array();
        $cursor = clone $grid_start;
        while ($cursor <= $grid_end) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor->modify('+1 day');
        }
        return $dates;
    }

    /** Les 7 dates (Y-m-d) de la semaine lundi-dimanche contenant $date. */
    public static function week_dates($date) {
        $start = new DateTime($date);
        $dow = (int) $start->format('N');
        $start->modify('-' . ($dow - 1) . ' days');

        $dates = array();
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $start->format('Y-m-d');
            $start->modify('+1 day');
        }
        return $dates;
    }

    /**
     * Construit les données de chaque jour de la grille : statut du jour
     * (hors année scolaire / fermé avec sa catégorie / ouvert), et pour un
     * jour ouvert, le statut de chacune des prestations (fermée ou non,
     * effectif déclaré). Les jours d'école sont CALCULÉS (lundi, mardi,
     * jeudi, vendredi, moins vacances et fériés) — plus aucune ligne de
     * calendrier stockée ; les effectifs viennent de la source de vérité
     * unique (psc_is_declared), en un lot pour toute la grille.
     */
    private static function build_days(array $dates) {
        global $wpdb;
        $start = $dates[0];
        $end   = end($dates);

        $t_svc = psc_table('service_closures');
        $closure_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT jour_date, service, label FROM $t_svc WHERE jour_date BETWEEN %s AND %s",
            $start, $end
        ));
        $closures = array();
        foreach ($closure_rows as $r) {
            $closures[$r->jour_date][$r->service] = $r->label;
        }

        // Calendrier scolaire de la période (vacances importées, fermetures
        // manuelles) : lu en une fois, pour les libellés affichés.
        $t_cal = psc_table('school_calendar');
        $cal_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT jour_date, is_closed, source, label FROM $t_cal WHERE jour_date BETWEEN %s AND %s",
            $start, $end
        ));
        $school_calendar = array();
        foreach ($cal_rows as $r) {
            $school_calendar[$r->jour_date] = $r;
        }

        // Effectifs déclarés de la période : un seul lot de résolution.
        // Familles désactivées comprises, comme la commande de repas : leurs
        // enfants restent attendus.
        $children = $wpdb->get_results(
            'SELECT c.id FROM ' . psc_table('children') . ' c JOIN ' . psc_table('parents') . ' p ON p.id = c.parent_id'
            . ' WHERE (' . Psc_School_Years::inscrit_sql('c.id', Psc_School_Years::id_for_date($start))
            . ' OR ' . Psc_School_Years::inscrit_sql('c.id', Psc_School_Years::id_for_date($end)) . ')'
        );
        $child_ids = $children ? array_map(function ($c) { return (int) $c->id; }, $children) : array();
        $sans_repas = Psc_Sans_Repas::periods($child_ids);
        $declared = $child_ids ? Psc_Planning::declared_map($child_ids, $dates) : array();
        $forf = psc_forfait_code();

        $counts = array();
        foreach ($dates as $date) {
            $counts[$date] = array('GM' => 0, 'CANT' => 0, 'GS' => 0, 'FORF' => 0);
            foreach ($child_ids as $cid) {
                $day = isset($declared[$cid][$date]) ? $declared[$cid][$date] : array();
                // Même règle que la facturation, statut « sans repas » et
                // tarifs du jour compris ; le forfait sans repas compte
                // parmi les forfaits.
                foreach (psc_billing_services($day, psc_period_contains($sans_repas[$cid] ?? array(), $date), null, $date) as $svc) {
                    if ($svc === 'FSR') $svc = $forf;
                    $counts[$date][$svc] = ($counts[$date][$svc] ?? 0) + 1;
                }
            }
        }

        $days = array();

        foreach ($dates as $date) {
            $status = Psc_School_Year::day_status($date);
            // Hors année scolaire (été, années non configurées) : aucune
            // déclaration possible, affiché comme tel.
            if ($status === 'out_of_term') {
                $days[$date] = array('date' => $date, 'status' => 'out_of_term');
                continue;
            }

            // Week-end, mercredi, vacances (configurées ou importées), jour
            // férié ou fermeture manuelle : affiché comme tel.
            if ($status !== 'school') {
                $label = '';
                $category = $status;
                // Libellé de la ligne du calendrier (motif d'une fermeture
                // manuelle, nom des vacances importées), s'il y en a un.
                $row = isset($school_calendar[$date]) && $school_calendar[$date]->is_closed ? $school_calendar[$date] : null;
                if ($status === 'weekend') {
                    $label = __('Week-end', 'periscolaire-registration');
                } elseif ($status === 'wednesday') {
                    $label = __('Mercredi', 'periscolaire-registration');
                } elseif ($status === 'holiday') {
                    $label = __('Férié', 'periscolaire-registration');
                } elseif ($status === 'vacation') {
                    $label = $row && $row->label ? $row->label : __('Vacances', 'periscolaire-registration');
                } elseif ($status === 'closed') {
                    $label = $row && $row->label ? $row->label : __('Fermeture exceptionnelle', 'periscolaire-registration');
                }
                $days[$date] = array(
                    'date'       => $date,
                    'status'     => 'closed_day',
                    'category'   => $category,
                    'label'      => $label,
                    'reopenable' => Psc_School_Year::is_reopenable($date),
                );
                continue;
            }

            $services = array();
            foreach (psc_unit_services() as $code) {
                $services[$code] = array(
                    'closed' => isset($closures[$date][$code]),
                    'label'  => isset($closures[$date][$code]) ? $closures[$date][$code] : null,
                    'count'  => $counts[$date][$code],
                );
            }

            $days[$date] = array(
                'date'       => $date,
                'status'     => 'open',
                'services'   => $services,
                'forf_count' => $counts[$date][$forf],
            );
        }

        return $days;
    }

    /* ------------------------------------------------------------------
     * AJAX
     * ------------------------------------------------------------------ */

    private static function ajax_guard() {
        if (!current_user_can('psc_manage_config')) {
            wp_send_json_error(array('code' => 'forbidden'), 403);
        }
        check_ajax_referer('psc_calendar_v2', 'nonce');
    }

    public static function ajax_preview_close_day() {
        self::ajax_guard();
        $date = psc_valid_date(psc_post('date'));
        if (!$date) wp_send_json_error(array('code' => 'invalid_date'), 400);

        $affected = Psc_School_Calendar::affected_families($date);
        wp_send_json_success(array(
            'registrations' => $affected['registrations'],
            'families'      => count($affected['families']),
        ));
    }

    public static function ajax_close_day() {
        self::ajax_guard();
        $date  = psc_valid_date(psc_post('date'));
        $label = psc_post('label');
        if (!$date) wp_send_json_error(array('code' => 'invalid_date'), 400);

        $result = Psc_School_Calendar::close_day($date, $label);
        if (is_wp_error($result)) wp_send_json_error(array('code' => $result->get_error_code()), 400);

        wp_send_json_success();
    }

    public static function ajax_open_day() {
        self::ajax_guard();
        $date = psc_valid_date(psc_post('date'));
        if (!$date) wp_send_json_error(array('code' => 'invalid_date'), 400);

        $result = Psc_School_Calendar::open_day($date);
        if (is_wp_error($result)) {
            wp_send_json_error(array('code' => $result->get_error_code(), 'message' => $result->get_error_message()), 400);
        }
        wp_send_json_success();
    }

    public static function ajax_preview_close_service() {
        self::ajax_guard();
        $date    = psc_valid_date(psc_post('date'));
        $service = psc_post('service');
        if (!$date || !in_array($service, psc_unit_services(), true)) {
            wp_send_json_error(array('code' => 'invalid'), 400);
        }

        $affected = Psc_School_Calendar::affected_families_for_service($date, $service);
        wp_send_json_success(array(
            'direct_registrations' => $affected['direct']['registrations'],
            'direct_families'      => count($affected['direct']['families']),
            'forf_registrations'   => $affected['forf']['registrations'],
            'forf_families'        => count($affected['forf']['families']),
        ));
    }

    public static function ajax_close_service() {
        self::ajax_guard();
        $date    = psc_valid_date(psc_post('date'));
        $service = psc_post('service');
        $label   = psc_post('label');
        if (!$date || !in_array($service, psc_unit_services(), true)) {
            wp_send_json_error(array('code' => 'invalid'), 400);
        }

        $result = Psc_School_Calendar::close_service($date, $service, $label);
        if (is_wp_error($result)) wp_send_json_error(array('code' => $result->get_error_code()), 400);

        wp_send_json_success();
    }

    public static function ajax_open_service() {
        self::ajax_guard();
        $date    = psc_valid_date(psc_post('date'));
        $service = psc_post('service');
        if (!$date || !in_array($service, psc_unit_services(), true)) {
            wp_send_json_error(array('code' => 'invalid'), 400);
        }

        $result = Psc_School_Calendar::open_service($date, $service);
        if (is_wp_error($result)) wp_send_json_error(array('code' => $result->get_error_code()), 400);
        wp_send_json_success();
    }
}
