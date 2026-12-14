<?php
if (!defined('ABSPATH')) exit;

/**
 * Registre des durées de conservation (RGPD-14) : il décrit les purges
 * RÉELLEMENT exécutées par le plugin, avec la durée lue à la même source
 * que la purge et la tâche planifiée qui l'exécute. Il ne déclenche rien :
 * chaque purge reste appelée par sa propre tâche ; Psc_Retention::run()
 * n'en fait qu'une simulation (comptage).
 *
 * Une catégorie inactive ('enabled' => false) n'a pas de purge propre :
 * 'reason' dit pourquoi (purgée avec la fiche enfant, ou décision à
 * prendre). 'duration', facultatif, dit la durée en toutes lettres quand
 * 'days' ne l'exprime pas (échéance calendaire, heures, mois).
 *
 * @return array<string, array{label: string, enabled: bool, days: ?int, hook: ?string, reason: string, duration?: string}>
 */
function psc_retention_policies() {
    $children_days = max(1, (int) apply_filters('psc_children_retention_days', 400));
    // Durées des demandes : constantes de Psc_Requests, lues par cleanup().
    $request_days = function ($constant, $default) {
        return class_exists('Psc_Requests') && defined('Psc_Requests::' . $constant) ? (int) constant('Psc_Requests::' . $constant) : $default;
    };
    $with_child = __('Supprimé avec la fiche enfant (cf. « Enfants sortis »).', 'periscolaire-registration');
    $policies = array(
        'requests_unconfirmed' => array(
            'label' => __('Demandes d’inscription non confirmées', 'periscolaire-registration'),
            'enabled' => true, 'days' => $request_days('UNVERIFIED_RETENTION_DAYS', 7), 'hook' => 'psc_cleanup_requests',
            'reason' => __('Adresse e-mail jamais confirmée, à compter du dépôt.', 'periscolaire-registration'),
        ),
        'requests_processed' => array(
            'label' => __('Demandes d’inscription traitées', 'periscolaire-registration'),
            'enabled' => true, 'days' => $request_days('DECIDED_RETENTION_DAYS', 90), 'hook' => 'psc_cleanup_requests',
            'reason' => __('Validées ou refusées, à compter de la décision.', 'periscolaire-registration'),
        ),
        'requests_pending' => array(
            'label' => __('Demandes d’inscription en attente', 'periscolaire-registration'),
            'enabled' => true,
            'days' => $request_days('PENDING_RETENTION_DAYS', 180),
            'hook' => 'psc_cleanup_requests',
            'reason' => __('Jamais traitées par la mairie, à compter du dépôt.', 'periscolaire-registration'),
        ),
        'departed_children' => array(
            'label' => __('Enfants sortis', 'periscolaire-registration'),
            'enabled' => true, 'days' => $children_days, 'hook' => 'psc_purge_departed_children',
            'reason' => __('À compter de la sortie ou de la fin de la dernière année d’inscription (création de la fiche pour un enfant sans année).', 'periscolaire-registration'),
        ),
        'childless_families' => array(
            'label' => __('Foyers sans enfant', 'periscolaire-registration'),
            'enabled' => true, 'days' => $children_days, 'hook' => 'psc_purge_departed_children',
            'reason' => __('À compter de la dernière activité ; fiche anonymisée s’il reste des factures.', 'periscolaire-registration'),
        ),
        'conversations' => array(
            'label' => __('Échanges avec les familles (pièces jointes comprises)', 'periscolaire-registration'),
            'enabled' => true, 'days' => max(1, (int) apply_filters('psc_conversations_retention_days', 395)), 'hook' => 'psc_purge_conversations',
            'reason' => __('À compter du dernier message.', 'periscolaire-registration'),
        ),
        'audit_log' => array(
            'label' => __('Journal d’audit', 'periscolaire-registration'),
            'enabled' => true,
            'days' => function_exists('psc_audit_retention_days') ? psc_audit_retention_days('normal') : 365,
            'duration' => __('Selon le niveau', 'periscolaire-registration'),
            'hook' => 'psc_purge_audit_log',
            'reason' => function_exists('psc_audit_retention_days')
                /* translators: 1: jours (niveau critique), 2: jours (niveau normal), 3: jours (niveau volumineux) */
                ? sprintf(__('Par niveau : critique %1$d jours, normal %2$d jours, volumineux %3$d jours.', 'periscolaire-registration'), psc_audit_retention_days('critique'), psc_audit_retention_days('normal'), psc_audit_retention_days('volumineux'))
                : __('Par niveau (critique, normal, volumineux).', 'periscolaire-registration'),
        ),
        'impersonations' => array(
            'label' => __('Consultations de l’espace famille par la mairie', 'periscolaire-registration'),
            'enabled' => true, 'days' => max(1, (int) apply_filters('psc_impersonation_retention_days', 365)), 'hook' => 'psc_cleanup_impersonations',
            'reason' => __('À compter du début de la consultation.', 'periscolaire-registration'),
        ),
        'messages' => array(
            'label' => __('Messages de la mairie (destinataires, accusés de lecture et pièce jointe propre au message)', 'periscolaire-registration'),
            'enabled' => true, 'days' => 365, 'hook' => 'psc_cleanup_message_receipts',
            'duration' => __('1 an après la fin de l’année scolaire', 'periscolaire-registration'),
            'reason' => __('Supprimés un an après la fin de leur année scolaire ; un message envoyé entre deux années suit l’année suivante.', 'periscolaire-registration'),
        ),
        'envois' => array(
            'label' => __('Suivi des envois d’e-mails (identifiants et codes d’erreur)', 'periscolaire-registration'),
            'enabled' => true,
            'days' => (int) round((class_exists('Psc_Envois') ? Psc_Envois::CONSERVATION_MOIS : 13) * 365 / 12),
            /* translators: %d: nombre de mois */
            'duration' => sprintf(__('%d mois', 'periscolaire-registration'), class_exists('Psc_Envois') ? Psc_Envois::CONSERVATION_MOIS : 13),
            'hook' => 'psc_envois_reprise',
            /* translators: %d: nombre de mois */
            'reason' => sprintf(__('%d mois à compter de la mise en file.', 'periscolaire-registration'), class_exists('Psc_Envois') ? Psc_Envois::CONSERVATION_MOIS : 13),
        ),
        'login_tokens' => array(
            'label' => __('Liens de connexion des e-mails de notification', 'periscolaire-registration'),
            'enabled' => true, 'days' => 1, 'hook' => 'psc_cleanup_requests',
            'duration' => __('Jusqu’à leur expiration', 'periscolaire-registration'),
            'reason' => __('Supprimés à leur expiration (72 heures), ou plus tôt à la révocation des accès du foyer.', 'periscolaire-registration'),
        ),
        'planning_attendance' => array('label' => __('Planning et présences', 'periscolaire-registration'), 'enabled' => false, 'days' => null, 'hook' => null, 'reason' => $with_child),
        'pickup_persons'      => array('label' => __('Personnes autorisées et historique', 'periscolaire-registration'), 'enabled' => false, 'days' => null, 'hook' => null, 'reason' => $with_child),
        'allergies'           => array('label' => __('Allergies et régimes', 'periscolaire-registration'), 'enabled' => false, 'days' => null, 'hook' => null, 'reason' => $with_child),
        // 'days' n'est pas lu pour cette catégorie (ni pour login_tokens) :
        // l'échéance est une date ou une expiration, affichée par 'duration'.
        'private_files'       => array(
            'label' => __('Justificatifs d’assurance', 'periscolaire-registration'),
            'enabled' => true, 'days' => 1, 'hook' => 'psc_purge_departed_children',
            'duration' => __('Jusqu’au 30 septembre qui suit la fin de l’année', 'periscolaire-registration'),
            'reason' => __('Supprimé à partir du 1er octobre qui suit la fin de son année scolaire (l’année active est toujours conservée) ; sinon avec la fiche enfant.', 'periscolaire-registration'),
        ),
        'invoices'            => class_exists('Psc_Retention') && Psc_Retention::invoice_retention_enabled()
            ? array(
                'label' => __('Factures', 'periscolaire-registration'),
                'enabled' => true, 'days' => Psc_Retention::invoice_retention_years() * 365, 'hook' => 'psc_purge_departed_children',
                /* translators: %d: nombre d'années */
                'duration' => sprintf(__('%d ans révolus', 'periscolaire-registration'), Psc_Retention::invoice_retention_years()),
                /* translators: %d: nombre d'années */
                'reason' => sprintf(__('Jamais réécrites ; supprimées en entier (versions et PDF compris) %d ans révolus après la fin de leur année de facturation.', 'periscolaire-registration'), Psc_Retention::invoice_retention_years()),
            )
            : array('label' => __('Factures', 'periscolaire-registration'), 'enabled' => false, 'days' => null, 'hook' => null, 'reason' => __('Jamais supprimées ni réécrites : la purge à 10 ans est désactivée (Réglages › Confidentialité).', 'periscolaire-registration')),
    );
    return apply_filters('psc_retention_policies', $policies);
}

/**
 * Durée d'une catégorie du registre, en toutes lettres : sa clé
 * 'duration', sinon ses jours ; '—' pour une catégorie sans purge propre.
 */
function psc_retention_duration_label(array $policy) {
    if (!empty($policy['duration'])) return (string) $policy['duration'];
    if (empty($policy['enabled']) || empty($policy['days'])) return '—';
    /* translators: %d: nombre de jours */
    return sprintf(_n('%d jour', '%d jours', (int) $policy['days'], 'periscolaire-registration'), (int) $policy['days']);
}
