<?php
if (!defined('ABSPATH')) exit;

/**
 * Demandes d'inscription : écran de modération.
 *
 * Le traitement lui-même (validation, refus, purge) vit dans Psc_Requests,
 * qui porte le cycle de vie complet d'une demande, dépôt public compris.
 */
class Psc_Admin_Requests extends Psc_Admin_Base {

    public static function page_requests() {
        if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $pending = Psc_Requests::by_status('pending');
        $t   = psc_table('requests');
        $t_p = psc_table('parents');
        $handled = $wpdb->get_results(
            "SELECT r.*, COALESCE(p.nom, r.nom) AS nom
             FROM $t r
             LEFT JOIN $t_p p ON p.email = r.email
             WHERE r.status IN ('approved','rejected')
             ORDER BY r.decided_at DESC LIMIT 100"
        );
        $psc_msg = psc_notice_code();
        include PSC_PATH . 'templates/admin-requests.php';
    }
}
