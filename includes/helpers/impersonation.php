<?php
if (!defined('ABSPATH')) exit;

/**
 * Politique exhaustive des points d'entrée publics du portail famille.
 *
 * Ce registre central dit ce que la consultation en lecture seule laisse
 * passer : Psc_Impersonation::guard_read_only() et blocks_portal_action()
 * le lisent. Toute nouvelle action publique doit être classée ici pour
 * être accessible pendant une consultation.
 *
 * @return array<string,string> Action sans préfixe de hook => politique.
 */
function psc_impersonation_action_policy() {
    return array(
        // Lectures nécessaires au rendu et aux téléchargements du foyer.
        'psc_load_month'                         => 'lecture',
        'psc_menu_week'                          => 'lecture',
        'psc_message_notifications'              => 'lecture',
        'psc_parent_download_invoice'            => 'lecture',
        'psc_parent_download_invoice_version'    => 'lecture',
        'psc_parent_download_assurance'          => 'lecture',
        'psc_parent_download_conversation_attachment' => 'lecture',

        // Écran intervenants indépendant du portail famille.
        'psc_sidscm_unlock'                      => 'hors_portail',
        'psc_sidscm_lock'                        => 'hors_portail',
        'psc_sidscm_data'                        => 'hors_portail',
        'psc_sidscm_toggle'                      => 'hors_portail',
        'psc_sidscm_all_present'                 => 'hors_portail',
        'psc_sidscm_arrival'                     => 'hors_portail',
        'psc_sidscm_departure'                   => 'hors_portail',
        'psc_sidscm_contacts'                    => 'hors_portail',

        // Lien reçu par l'ANCIENNE adresse lors d'un changement d'e-mail
        // (SEC-02) : jeton à usage unique, sans session famille ; ne relève
        // pas du portail consulté par la mairie.
        'psc_cancel_email_change_link'           => 'hors_portail',
        // Confirmation, depuis la page du lien reçu par la NOUVELLE adresse,
        // du changement d'e-mail (SAU-05) : jeton, sans session famille.
        'psc_confirm_email_change'               => 'hors_portail',

        // Écritures du planning.
        'psc_toggle_exception'                   => 'ecriture',
        'psc_toggle_exception_bulk'              => 'ecriture',
        'psc_toggle_pattern'                     => 'ecriture',
        'psc_apply_pattern_to_siblings'          => 'ecriture',
        'psc_reset_month_exceptions'             => 'ecriture',
        'psc_confirm'                            => 'ecriture',
        'psc_cancel_absence'                     => 'ecriture',

        // Authentification, demandes publiques et messagerie.
        'psc_request_link'                       => 'ecriture',
        'psc_submit_request'                     => 'ecriture',
        'psc_cancel_email_change'                => 'ecriture',
        'psc_message_ack'                        => 'ecriture',
        // Cas spécial : guard_read_only() le laisse passer, le handler
        // termine la consultation sans toucher à une éventuelle session
        // famille du même navigateur.
        'psc_logout'                             => 'ecriture',

        // Profil, enfants, documents et habilitations du foyer.
        'psc_parent_update_profile'              => 'ecriture',
        'psc_parent_enable_sepa'                 => 'ecriture',
        'psc_parent_update_second_parent'        => 'ecriture',
        'psc_parent_remove_second_parent'        => 'ecriture',
        'psc_parent_update_email_prefs'          => 'ecriture',
        'psc_parent_dismiss_onboarding'           => 'ecriture',
        'psc_parent_reinscription'               => 'ecriture',
        'psc_parent_update_child_identity'       => 'ecriture',
        'psc_parent_add_child'                   => 'ecriture',
        'psc_parent_update_pickup_person'        => 'ecriture',
        'psc_parent_remove_pickup_person'        => 'ecriture',
        'psc_parent_add_household_pickup_person' => 'ecriture',
        'psc_parent_upload_assurance'            => 'ecriture',

        // Conversations privées famille ↔ mairie.
        'psc_parent_conversation_create'         => 'ecriture',
        'psc_parent_conversation_reply'          => 'ecriture',
    );
}
