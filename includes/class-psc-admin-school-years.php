<?php
if (!defined('ABSPATH')) exit;

/**
 * Années scolaires, calendrier officiel et passage d'année.
 *
 * Rendu sous l'onglet Historique de la page fusionnée « Année scolaire »
 * (slug psc_school_calendar_v2, cf. Psc_Admin_Calendar_V2::page_calendar_v2())
 * : créer une année, en importer le calendrier et faire monter les enfants
 * de classe sont trois moments du même geste annuel.
 */
class Psc_Admin_School_Years extends Psc_Admin_Base {

    /**
     * Toutes les actions de ce domaine retombent sur l'onglet Historique
     * de la page fusionnée « Année scolaire » (réorganisation du menu,
     * §5) — jamais sur l'onglet Calendrier, qui n'a pas de contenu à
     * afficher pour ces messages. Le slug survivant est celui de l'ancien
     * « Calendrier scolaire en cours » (psc_school_calendar_v2) ; l'ancien
     * slug psc_school_years n'est plus qu'une redirection de compatibilité
     * (cf. Psc_Admin::redirect_legacy_urls()).
     */
    protected static function redirect_years($msg, $extra = array()) {
        self::redirect('psc_school_calendar_v2', $msg, array_merge(array('tab' => 'historique'), $extra));
    }

    /** Retour au récapitulatif du passage d'année, resté en attente. */
    protected static function redirect_passage($msg) {
        self::redirect('psc_passage_annee', $msg);
    }

    public static function init() {
        add_action('admin_post_psc_add_school_year', array(__CLASS__, 'handle_add_school_year'));
        add_action('admin_post_psc_activate_school_year', array(__CLASS__, 'handle_activate_school_year'));
        add_action('admin_post_psc_archive_school_year', array(__CLASS__, 'handle_archive_school_year'));
        add_action('admin_post_psc_update_school_year', array(__CLASS__, 'handle_update_school_year'));
        add_action('admin_post_psc_delete_school_year', array(__CLASS__, 'handle_delete_school_year'));
        add_action('admin_post_psc_stage_promotion', array(__CLASS__, 'handle_stage_promotion'));
        add_action('admin_post_psc_confirm_promotion', array(__CLASS__, 'handle_confirm_promotion'));
        add_action('admin_post_psc_cancel_promotion', array(__CLASS__, 'handle_cancel_promotion'));
        add_action('admin_post_psc_import_school_calendar', array(__CLASS__, 'handle_import_school_calendar'));
        add_action('admin_post_psc_upload_school_calendar', array(__CLASS__, 'handle_upload_school_calendar'));
        add_action('admin_post_psc_close_school_day', array(__CLASS__, 'handle_close_school_day'));
        add_action('admin_post_psc_cancel_school_day_close', array(__CLASS__, 'handle_cancel_school_day_close'));
        add_action('admin_post_psc_open_school_day', array(__CLASS__, 'handle_open_school_day'));
        // Configuration du planning de l'année scolaire (dates, plages de
        // vacances, verrou) et jours fériés à exclure.
        add_action('admin_post_psc_save_school_year_config', array(__CLASS__, 'handle_save_school_year_config'));
        add_action('admin_post_psc_add_school_holiday', array(__CLASS__, 'handle_add_school_holiday'));
        add_action('admin_post_psc_remove_school_holiday', array(__CLASS__, 'handle_remove_school_holiday'));
    }

    public static function handle_add_school_year() {
        self::guard('psc_add_school_year');
        $result = Psc_School_Years::create(psc_post('date_debut'), psc_post('date_fin'));
        if (is_wp_error($result)) self::redirect_years($result->get_error_code());
        self::redirect_years('created');
    }

    public static function handle_activate_school_year() {
        self::guard('psc_activate_school_year');
        if (!Psc_School_Years::activate(psc_post_int('id'))) self::redirect_years('invalid');
        self::redirect_years('activated');
    }

    public static function handle_archive_school_year() {
        self::guard('psc_archive_school_year');
        $result = Psc_School_Years::archive(psc_post_int('id'));
        if (is_wp_error($result)) self::redirect_years($result->get_error_code());
        self::redirect_years('archived');
    }

    public static function handle_update_school_year() {
        self::guard('psc_update_school_year');
        $result = Psc_School_Years::update(psc_post_int('id'), psc_post('date_debut'), psc_post('date_fin'));
        if (is_wp_error($result)) self::redirect_years($result->get_error_code());
        self::redirect_years('updated');
    }

    public static function handle_delete_school_year() {
        self::guard('psc_delete_school_year');
        $result = Psc_School_Years::delete(psc_post_int('id'));
        if (is_wp_error($result)) self::redirect_years($result->get_error_code());
        self::redirect_years('year_deleted');
    }

    /**
     * Étape 1 du passage d'année : calcule le plan de montée de classe et
     * le met en attente (transient), sans rien écrire — l'admin voit un
     * récapitulatif et peut corriger des lignes avant de confirmer. Même
     * principe que la fermeture d'un jour de calendrier avec inscriptions
     * existantes (handle_close_school_day()).
     */
    public static function handle_stage_promotion() {
        self::guard('psc_stage_promotion');

        $from_year_id = psc_post_int('from_year_id');
        $to_year_id   = psc_post_int('to_year_id');
        if (!$from_year_id || !$to_year_id || $from_year_id === $to_year_id
            || !Psc_School_Years::get($from_year_id) || !Psc_School_Years::get($to_year_id)) {
            self::redirect_years('invalid');
        }

        $plan = Psc_School_Years::build_promotion_plan($from_year_id, $to_year_id);
        Psc_School_Years::stage_promotion($from_year_id, $to_year_id, $plan);

        wp_safe_redirect(add_query_arg(
            array('page' => 'psc_passage_annee'),
            admin_url('admin.php')
        ));
        exit;
    }

    /**
     * Étape 2 : écrit le plan (avec corrections éventuelles ligne par
     * ligne, envoyées comme classe_{child_id}) une fois confirmé
     * explicitement par l'admin.
     */
    public static function handle_confirm_promotion() {
        self::guard('psc_confirm_promotion');

        $staged = Psc_School_Years::staged_promotion();
        if (!$staged) self::redirect_years('invalid');

        // Même liste que la création d'un enfant par la mairie, plus la
        // sortie et « ne pas inscrire » : une valeur inconnue renvoie au
        // récapitulatif, resté en attente, sans rien écrire. Un enfant sans
        // réponse doit être tranché par la mairie.
        $allowed = array_merge(array_diff(array_keys(Psc_School_Years::classe_options()), array('')), Psc_School_Years::PROMOTION_SANS_INSCRIPTION);
        $overrides = array();
        $corrections = 0;
        foreach ($staged['plan'] as $row) {
            $key = 'classe_' . $row['child_id'];
            $classe = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : $row['classe_proposee'];
            if ($classe === '') {
                self::redirect_passage('promotion_choix_requis');
            }
            if (!in_array($classe, $allowed, true)) {
                self::redirect_years('promotion_invalid_classe');
            }
            $overrides[$row['child_id']] = $classe;
            if ($classe !== $row['classe_proposee']) $corrections++;
        }

        $applied = Psc_School_Years::apply_promotion($staged['to_year_id'], $staged['plan'], $overrides);
        if (is_wp_error($applied)) {
            // Rien n'a été écrit : le plan reste en attente pour être rejoué.
            self::redirect_years('promotion_failed');
        }
        Psc_School_Years::clear_staged_promotion();

        Psc_Audit::log('annee.passage', array(
            'objet_type' => 'annee', 'objet_id' => (int) $staged['to_year_id'],
            'meta' => array('enfants' => count($staged['plan']), 'inscrits' => (int) $applied, 'corrections_manuelles' => $corrections),
            'resume' => sprintf(
                /* translators: 1: enfants du récapitulatif, 2: enfants inscrits à l'année cible */
                __('Passage d’année appliqué à %1$d enfant(s), dont %2$d inscrit(s) à l’année cible.', 'periscolaire-registration'),
                count($staged['plan']), (int) $applied
            ),
        ));

        self::redirect_years('promoted');
    }

    public static function handle_cancel_promotion() {
        self::guard('psc_cancel_promotion');
        Psc_School_Years::clear_staged_promotion();
        self::redirect_years('promotion_cancelled');
    }

    /* ------------------------------------------------------------------
     * Configuration du planning de l'année scolaire
     * ------------------------------------------------------------------ */

    /**
     * Enregistre la configuration de l'année scolaire courante : bornes
     * (date_start / date_end, via Psc_School_Years::update()), plages de
     * vacances (6 lignes de paires date, les vides ignorées) et délai de
     * modification propre à l'année. Les plages vides = repli sur le
     * calendrier scolaire officiel importé.
     */
    public static function handle_save_school_year_config() {
        self::guard('psc_save_school_year_config');

        Psc_School_Year::ensure_default();
        $year = Psc_School_Year::active();
        if (!$year) self::redirect_years('year_invalid');

        $start = isset($_POST['date_start']) ? sanitize_text_field(wp_unslash($_POST['date_start'])) : '';
        $end   = isset($_POST['date_end']) ? sanitize_text_field(wp_unslash($_POST['date_end'])) : '';
        $lock  = psc_post_int('lock_hours', psc_lock_hours());

        // 6 lignes de plages possibles (rarement plus de 4 : Toussaint,
        // Noël, hiver, printemps, ponts) ; les paires incomplètes sont
        // ignorées, pas d'erreur bloquante pour une ligne vide.
        $ranges = array();
        if (isset($_POST['vacation_start']) && is_array($_POST['vacation_start'])) {
            $starts = wp_unslash($_POST['vacation_start']);
            $ends   = isset($_POST['vacation_end']) && is_array($_POST['vacation_end']) ? wp_unslash($_POST['vacation_end']) : array();
            for ($i = 0; $i < 6; $i++) {
                $s = isset($starts[$i]) ? sanitize_text_field((string) $starts[$i]) : '';
                $e = isset($ends[$i]) ? sanitize_text_field((string) $ends[$i]) : '';
                if ($s === '' && $e === '') continue;
                $ranges[] = array($s, $e);
            }
        }

        // Les dates passent par la même écriture que « Années existantes »
        // (mêmes contrôles, la clé suit la rentrée) ; save() n'enregistre
        // ensuite que plages et préavis sur les dates déjà validées.
        $updated = Psc_School_Years::update((int) $year->id, $start, $end);
        if (is_wp_error($updated)) {
            self::redirect_years($updated->get_error_code() === 'invalid' ? 'year_config_invalid' : $updated->get_error_code());
        }
        $result = Psc_School_Year::save(Psc_School_Years::key_for_start($start), $start, $end, wp_json_encode($ranges), $lock);
        if (is_wp_error($result)) {
            self::redirect_years($result->get_error_code() === 'psc_year_save' ? 'year_config_failed' : 'year_config_invalid');
        }

        // Les vacances peuvent couvrir des jours déclarés : la résolution
        // recalcule, mais les caches par requête doivent être vidés.
        Psc_School_Year::flush_cache();
        Psc_Planning::flush_cache();

        self::redirect_years('year_config_saved');
    }

    /** Ajoute un jour férié (ou pont) à exclure pour l'année courante. */
    public static function handle_add_school_holiday() {
        self::guard('psc_add_school_holiday');

        Psc_School_Year::ensure_default();
        $year = Psc_School_Year::active();
        if (!$year) self::redirect_years('year_invalid');

        $date = isset($_POST['jour_date']) ? sanitize_text_field(wp_unslash($_POST['jour_date'])) : '';
        $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash($_POST['label'])) : '';
        if (!psc_valid_date($date)) self::redirect_years('invalid_date');
        // Les fériés sont lus sous la clé de l'année qui couvre la date :
        // hors des bornes, le jour serait listé ici sans jamais fermer.
        if ($date < $year->date_start || $date > $year->date_end) self::redirect_years('holiday_out_of_year');

        if (!Psc_School_Year::add_holiday($year->year_key, $date, $label)) self::redirect_years('year_config_failed');
        Psc_Planning::flush_cache();
        self::redirect_years('year_config_saved');
    }

    /** Retire un jour férié de l'année courante (le jour redevient scolaire). */
    public static function handle_remove_school_holiday() {
        self::guard('psc_remove_school_holiday');

        $year = Psc_School_Year::active();
        if (!$year) self::redirect_years('year_invalid');

        $date = isset($_POST['jour_date']) ? sanitize_text_field(wp_unslash($_POST['jour_date'])) : '';
        Psc_School_Year::remove_holiday($year->year_key, $date);
        Psc_Planning::flush_cache();
        self::redirect_years('year_config_saved');
    }

    public static function page_school_years() {        if (!current_user_can('psc_manage_config')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        $years = Psc_School_Years::all();

        // Une seule année par rentrée : une candidate est « déjà créée » dès
        // que sa rentrée a une année, même aux dates légèrement différentes.
        $existing_keys = array();
        foreach ($years as $y) {
            $existing_keys[$y->year_key] = true;
        }
        $candidates = Psc_School_Calendar::candidate_school_years();
        foreach ($candidates as &$c) {
            $c['exists'] = isset($existing_keys[Psc_School_Years::key_for_start($c['date_debut'])]);
        }
        unset($c);

        $pending = get_transient(self::pending_close_key());
        $pending_affected = $pending ? Psc_School_Calendar::affected_families_range($pending['date_debut'], $pending['date_fin']) : null;

        $imported_at = get_option('psc_school_calendar_imported_at', '');
        $imported_n  = psc_get_int('n');
        $psc_msg     = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        $import_error = in_array($psc_msg, array('import_failed', 'upload_failed', 'import_rejected'), true) ? self::pull_import_error() : '';

        // "Jours fermés" n'a de valeur qu'en sortie immédiate d'un import
        // (log de ce qui vient d'être chargé) : afficher en permanence la
        // liste complète (potentiellement des milliers de lignes) n'apporte
        // rien au quotidien et coûte une requête à chaque chargement de page.
        $groups = array();
        if (in_array($psc_msg, array('imported', 'uploaded'), true)) {
            $groups = self::group_closed_days(Psc_School_Calendar::all());
        }

        // Configuration du planning de l'année en cours (dates, vacances,
        // fériés) — l'unité du portail famille.
        Psc_School_Year::ensure_default();
        $planning_year = Psc_School_Year::active();
        $planning_holidays = $planning_year ? Psc_School_Year::holidays_with_labels($planning_year->year_key) : array();
        $planning_ranges = $planning_year ? Psc_School_Year::vacation_ranges($planning_year->year_key) : array();
        $planning_school_days = $planning_year
            ? count(Psc_School_Year::school_days($planning_year->date_start, $planning_year->date_end))
            : 0;

        include PSC_PATH . 'templates/admin-annees.php';
    }

    public static function page_passage_annee() {
        if (!current_user_can('psc_manage_config')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        $staged = Psc_School_Years::staged_promotion();
        $from_year = $staged ? Psc_School_Years::get($staged['from_year_id']) : null;
        $to_year   = $staged ? Psc_School_Years::get($staged['to_year_id']) : null;
        $plan      = $staged ? $staged['plan'] : array();
        $classe_options = Psc_School_Years::classe_options();
        $choix_requis   = isset($_GET['psc_msg']) && sanitize_key(wp_unslash($_GET['psc_msg'])) === 'promotion_choix_requis'; // phpcs:ignore WordPress.Security.NonceVerification
        include PSC_PATH . 'templates/admin-passage-annee.php';
    }

    protected static function pending_close_key() {
        return 'psc_pending_close_' . get_current_user_id();
    }

    protected static function import_error_key() {
        return 'psc_ics_error_' . get_current_user_id();
    }

    /**
     * Motif précis d'un import refusé (adresse, réponse du serveur, dates
     * aberrantes…), affiché une fois au retour sur l'écran. Les messages
     * de Psc_School_Calendar ne contiennent aucune donnée personnelle.
     */
    protected static function remember_import_error(WP_Error $error) {
        set_transient(self::import_error_key(), $error->get_error_message(), 5 * MINUTE_IN_SECONDS);
    }

    /** Motif mémorisé par remember_import_error(), lu une seule fois ('' sinon). */
    protected static function pull_import_error() {
        $message = get_transient(self::import_error_key());
        if ($message === false) return '';
        delete_transient(self::import_error_key());
        return (string) $message;
    }

    public static function handle_import_school_calendar() {
        self::guard('psc_import_school_calendar');

        $result = Psc_School_Calendar::import();
        if (is_wp_error($result)) {
            self::remember_import_error($result);
            // Téléchargement refusé ou en échec : réessayer plus tard ou
            // charger le fichier. Calendrier reçu puis refusé : le motif suffit.
            self::redirect_years(in_array($result->get_error_code(), array('psc_ics_aberrant', 'psc_ics_parse', 'psc_ics_db'), true) ? 'import_rejected' : 'import_failed');
        }
        self::redirect_years('imported', array('n' => (int) $result));
    }

    /**
     * Import manuel d'un fichier .ics fourni par l'admin — palliatif quand
     * le serveur n'a pas d'accès sortant vers le flux du ministère.
     */
    public static function handle_upload_school_calendar() {
        self::guard('psc_upload_school_calendar');

        if (empty($_FILES['ics_file']) || !isset($_FILES['ics_file']['error']) || $_FILES['ics_file']['error'] !== UPLOAD_ERR_OK) {
            self::redirect_years('upload_failed');
        }

        $file     = $_FILES['ics_file'];
        $filetype = wp_check_filetype($file['name'], array('ics' => 'text/calendar'));
        if ($filetype['ext'] !== 'ics') {
            self::redirect_years('upload_invalid_type');
        }
        if ($file['size'] > Psc_School_Calendar::ICS_MAX_BYTES) {
            self::redirect_years('upload_too_large');
        }

        $body = file_get_contents($file['tmp_name']);
        $result = Psc_School_Calendar::import_from_upload($body);
        if (is_wp_error($result)) {
            self::remember_import_error($result);
            self::redirect_years(in_array($result->get_error_code(), array('psc_ics_aberrant', 'psc_ics_parse', 'psc_ics_db', 'psc_ics_too_large'), true) ? 'import_rejected' : 'upload_failed');
        }

        self::redirect_years('uploaded', array('n' => (int) $result));
    }

    /**
     * Fermeture manuelle d'un jour ou d'une plage de dates (formation des
     * enseignants, vacances scolaires, fermeture exceptionnelle...). Si des
     * déclarations existent déjà sur la période, on n'exécute rien au
     * premier passage : on stocke la demande et on redirige vers un écran
     * d'avertissement. Ce n'est qu'après confirmation explicite (confirm=1)
     * que la fermeture et l'e-mail aux familles ont lieu (rien n'est
     * supprimé : le planning est calculé, le jour fermé n'est plus déclaré).
     */
    public static function handle_close_school_day() {
        self::guard('psc_close_school_day');

        $date_debut = psc_valid_date(psc_post('date_debut'));
        $date_fin   = psc_valid_date(psc_post('date_fin')) ?: $date_debut;
        $label      = psc_post('label');
        $confirm    = psc_post_int('confirm');

        if (!$date_debut || !$date_fin || strtotime($date_fin) < strtotime($date_debut)) {
            self::redirect_years('invalid_date');
        }
        $span = (strtotime($date_fin) - strtotime($date_debut)) / DAY_IN_SECONDS;
        if ($span > psc_max_school_days()) {
            self::redirect_years('invalid_date');
        }

        $affected = Psc_School_Calendar::affected_families_range($date_debut, $date_fin);

        if ($affected['registrations'] > 0 && !$confirm) {
            set_transient(self::pending_close_key(), array('date_debut' => $date_debut, 'date_fin' => $date_fin, 'label' => $label), 10 * MINUTE_IN_SECONDS);
            self::redirect_years('confirm_needed');
        }

        delete_transient(self::pending_close_key());
        $result = Psc_School_Calendar::close_range($date_debut, $date_fin, $label);
        if (is_wp_error($result)) {
            self::redirect_years($result->get_error_code() === 'invalid_date' ? 'invalid_date' : 'close_failed');
        }
        // Les jours sont fermés ; les récapitulatifs partent hors requête
        // (Psc_Envois) : l'écran annonce les envois en cours.
        $bilan = $result['bilan'];
        self::redirect_years('closed', array(
            'psc_f' => count($result['affected']['families']),
            'psc_n' => $bilan ? (int) $bilan[Psc_Envois::A_ENVOYER] : 0,
        ));
    }

    public static function handle_cancel_school_day_close() {
        self::guard('psc_cancel_school_day_close');
        delete_transient(self::pending_close_key());
        self::redirect_years('cancelled');
    }

    public static function handle_open_school_day() {
        self::guard('psc_open_school_day');

        $date = psc_valid_date(psc_post('date'));
        if (!$date) {
            self::redirect_years('invalid_date');
        }

        $result = Psc_School_Calendar::open_day($date);
        if (is_wp_error($result)) {
            self::redirect_years($result->get_error_code() === 'db_error' ? 'open_failed' : $result->get_error_code());
        }
        self::redirect_years('opened');
    }

    /**
     * Regroupe les jours fermés consécutifs (même libellé) en périodes,
     * pour un affichage lisible plutôt qu'une liste de ~150 lignes.
     */
    protected static function group_closed_days($rows) {
        $groups = array();
        $current = null;

        foreach ($rows as $row) {
            if (!$row->is_closed) continue;

            $is_next_day = $current && (strtotime($row->jour_date) - strtotime($current['end'])) === DAY_IN_SECONDS;
            if ($current && $is_next_day && $row->label === $current['label'] && $row->source === $current['source']) {
                $current['end'] = $row->jour_date;
                $current['count']++;
            } else {
                if ($current) $groups[] = $current;
                $current = array(
                    'start' => $row->jour_date, 'end' => $row->jour_date,
                    'label' => $row->label, 'source' => $row->source, 'count' => 1,
                );
            }
        }
        if ($current) $groups[] = $current;

        return $groups;
    }
}
