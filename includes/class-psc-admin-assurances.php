<?php
if (!defined('ABSPATH')) exit;

class Psc_Admin_Assurances {
    public static function init() {
        add_action('admin_post_psc_review_assurance', array(__CLASS__, 'handle_review'));
    }

    public static function handle_review() {
        if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        $child_id = psc_post_int('child_id');
        $year_id = psc_post_int('school_year_id');
        check_admin_referer('psc_review_assurance_' . $child_id . '_' . $year_id);
        $status = psc_post('decision');
        $note = sanitize_textarea_field(wp_unslash($_POST['review_note'] ?? ''));
        if ($status === 'rejected' && trim($note) === '') wp_die(esc_html__('Précisez le motif du refus pour la famille.', 'periscolaire-registration'), '', array('response' => 400, 'back_link' => true));
        $ok = Psc_Assurances::review($child_id, $year_id, psc_post('revision'), $status, $note);
        $review = $ok ? 'saved' : 'stale';
        if ($ok) {
            Psc_Audit::log('assurance.validation', array(
                'objet_type' => 'assurance', 'objet_id' => $child_id, 'enfant_id' => $child_id,
                'apres' => array('statut' => $status),
                'resume' => sprintf($status === 'rejected' ? __('Justificatif d’assurance refusé (enfant #%d).', 'periscolaire-registration') : __('Justificatif d’assurance validé (enfant #%d).', 'periscolaire-registration'), $child_id),
            ));
            if ($status === 'rejected') $review = self::notify_rejection($child_id, $year_id, $note);
        }
        wp_safe_redirect(add_query_arg(array('page' => 'psc_assurances', 'child_id' => $child_id, 'review' => $review), admin_url('admin.php')));
        exit;
    }

    /**
     * Avis de refus à la famille (modèle « Justificatif d'assurance refusé »).
     * Une famille désactivée ne reçoit pas d'e-mail (décision CPT-01).
     *
     * @return string Code de retour de l'écran : saved_mailed, saved_mail_failed ou saved_no_mail.
     */
    private static function notify_rejection($child_id, $year_id, $note) {
        global $wpdb;
        $child = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . psc_table('children') . ' WHERE id = %d', $child_id));
        $parent = $child ? Psc_Parents::get_by_id((int) $child->parent_id) : null;
        $year = Psc_School_Year::get_by_id($year_id);
        if (!$child || !$parent || empty($parent->active) || !is_email($parent->email)) return 'saved_no_mail';
        return Psc_Mailer::send_assurance_rejected($parent, $child, $year ? $year->year_key : '', $note) ? 'saved_mailed' : 'saved_mail_failed';
    }

    public static function page() {
        if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $year_id = Psc_School_Year::administrative_id();
        $children_table = psc_table('children');
        $enrollments = psc_table('child_school_years');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT c.id AS child_id, c.prenom, c.nom, cy.assurance_file_path, cy.assurance_original_filename,
                    cy.assurance_uploaded_at, cy.assurance_status, cy.assurance_revision, cy.assurance_review_note,
                    cy.assurance_reviewed_at
             FROM $children_table c LEFT JOIN $enrollments cy ON cy.child_id = c.id AND cy.school_year_id = %d
             WHERE cy.statut = 'inscrit' ORDER BY CASE WHEN cy.assurance_status = 'pending' THEN 0 ELSE 1 END, c.nom, c.prenom", $year_id
        ));
        $selected = null;
        foreach ($rows as $row) {
            if ((int) $row->child_id === psc_get_int('child_id')) $selected = $row;
        }
        include PSC_PATH . 'templates/admin-assurances.php';
    }
}
