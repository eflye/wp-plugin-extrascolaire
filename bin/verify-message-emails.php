<?php
/**
 * Script de vérification autonome — envoi des e-mails de diffusion
 * (COM-10, audit du 11/12/2026). Même rôle que bin/verify-envois.php.
 *
 * Vérifie :
 *  - file : les e-mails d'une diffusion passent par Psc_Envois (type
 *    « message ») ; rien ne part à la réservation, la tâche du lot envoie
 *    une fois à chaque famille, email_statut suit, un second lancement du
 *    même lot ne renvoie rien ;
 *  - reprise : un envoi resté en attente (processus interrompu) est repris
 *    par psc_envois_reprise, une seule fois ; une diffusion partie avant
 *    le passage par la file, interrompue, y est versée une seule fois ;
 *  - relance des échecs : seules les familles en échec reçoivent à
 *    nouveau l'e-mail, une double soumission ne renvoie rien ; le rappel
 *    aux non-lecteurs, lui, repart vers toutes les familles qui n'ont pas
 *    lu ; un message diffusé au seul portail ne se relance pas ;
 *  - suppression : le suivi des envois d'une diffusion part avec elle.
 *
 * Usage :
 *   wp --require=bin/verify-message-emails.php verify-message-emails
 *
 * Aucun e-mail ne part (pre_wp_mail). Familles et messages de test
 * dédiés (préfixe VerifyMessageEmails), supprimés avant et après.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

WP_CLI::add_command('verify-message-emails', function () {

    if (!method_exists('Psc_Messages', 'deliver') || !class_exists('Psc_Envois')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    global $wpdb;
    $t_msg    = psc_table('messages');
    $t_dest   = psc_table('message_destinataires');
    $t_parent = psc_table('parents');
    $t_env    = psc_table('envois');
    $prefix   = 'VerifyMessageEmails';
    $emails   = array('verify-message-emails-1@example.invalid', 'verify-message-emails-2@example.invalid');

    $purge = function () use ($wpdb, $t_msg, $t_dest, $t_parent, $t_env, $prefix, $emails) {
        foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $t_msg WHERE titre LIKE %s", $wpdb->esc_like($prefix) . '%')) as $id) {
            foreach ($wpdb->get_col($wpdb->prepare("SELECT DISTINCT lot FROM $t_env WHERE objet_type = 'message' AND objet_id = %d", (int) $id)) as $lot) {
                wp_clear_scheduled_hook('psc_envois_lot', array('message', (string) $lot));
            }
            $wpdb->delete($t_env, array('objet_type' => 'message', 'objet_id' => (int) $id));
            $wpdb->delete($t_dest, array('message_id' => (int) $id));
            $wpdb->delete($t_msg, array('id' => (int) $id));
            wp_clear_scheduled_hook('psc_send_message_emails', array((int) $id));
        }
        foreach ($emails as $email) {
            $wpdb->delete($t_parent, array('email' => $email));
        }
    };
    $purge();

    $failures = array();
    $checks = 0;
    $check = function ($condition, $label) use (&$failures, &$checks) {
        $checks++;
        if (!$condition) $failures[] = $label;
    };

    // Serveur d'envoi simulé : refuse les adresses listées.
    $sent = array();
    $refuse = array();
    $filter = function ($null, $atts) use (&$sent, &$refuse) {
        $to = is_array($atts['to']) ? implode(',', $atts['to']) : (string) $atts['to'];
        if (in_array($to, $refuse, true)) return false;
        $sent[] = $to;
        return true;
    };
    add_filter('pre_wp_mail', $filter, 99, 2);
    $count = function ($to) use (&$sent) {
        return count(array_filter($sent, function ($s) use ($to) { return $s === $to; }));
    };
    $old_copie = get_option('psc_copie_mairie_messages', null);
    update_option('psc_copie_mairie_messages', 0);

    $families = array();
    foreach ($emails as $i => $email) {
        $wpdb->insert($t_parent, array('email' => $email, 'nom' => $prefix . $i, 'active' => 1, 'created_at' => current_time('mysql')));
        $families[$email] = (int) $wpdb->insert_id;
    }
    $family_ids = array_values($families);

    // Diffusion par e-mail déjà « envoyée », destinataires non_envoye.
    $message = function ($tag) use ($wpdb, $t_msg, $t_dest, $prefix, $family_ids) {
        $wpdb->insert($t_msg, array(
            'titre' => "$prefix $tag", 'corps' => '<p>Test</p>', 'categorie' => 'information', 'statut' => 'envoye',
            'cible_type' => 'familles', 'canaux' => wp_json_encode(array('portail' => true, 'email' => true, 'push' => false)),
            'date_envoi' => current_time('mysql'), 'auteur_id' => 1, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql'),
        ));
        $id = (int) $wpdb->insert_id;
        foreach ($family_ids as $family_id) {
            $wpdb->insert($t_dest, array('message_id' => $id, 'family_id' => $family_id, 'token' => wp_generate_password(32, false, false)));
        }
        return $id;
    };
    $statuts = function ($id) use ($wpdb, $t_dest) {
        return array_map('strval', $wpdb->get_col($wpdb->prepare("SELECT email_statut FROM $t_dest WHERE message_id = %d ORDER BY id", $id)));
    };
    $queued = function ($id) use ($wpdb, $t_env) {
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_env WHERE objet_type = 'message' AND objet_id = %d", $id));
    };

    try {
        /* File Psc_Envois : réservation, envoi par lot, idempotence. */
        $sent = array();
        $queue = $message('file');
        $bilan = Psc_Envois::lancer(Psc_Messages::ENVOI, $queue, 'verify-file', $family_ids, 0);
        $check(!$sent && $bilan[Psc_Envois::A_ENVOYER] === 2, 'file : la réservation doit précéder tout envoi ' . wp_json_encode($bilan));
        $check((bool) wp_next_scheduled('psc_envois_lot', array('message', 'verify-file')), 'file : tâche du lot non programmée');
        Psc_Envois::traiter_lot(Psc_Messages::ENVOI, 'verify-file');
        $check($count($emails[0]) === 1 && $count($emails[1]) === 1, 'file : un e-mail par famille attendu ' . wp_json_encode($sent));
        $check($statuts($queue) === array('envoye', 'envoye'), 'file : email_statut non reporté ' . wp_json_encode($statuts($queue)));
        $bilan = Psc_Envois::lancer(Psc_Messages::ENVOI, $queue, 'verify-file', $family_ids, 5);
        $check(count($sent) === 2 && $bilan[Psc_Envois::ACCEPTE] === 2, 'file : second lancement du même lot a renvoyé');

        /* Reprise d'un envoi interrompu (ligne réclamée, jamais conclue). */
        $sent = array();
        $wpdb->query($wpdb->prepare(
            "UPDATE $t_env SET statut = %s, tentatives = 1, updated_at = %s WHERE objet_type = 'message' AND objet_id = %d AND famille_id = %d",
            Psc_Envois::A_ENVOYER, gmdate('Y-m-d H:i:s', time() - 2 * Psc_Envois::REPRISE_APRES), $queue, $families[$emails[1]]
        ));
        $wpdb->update($t_dest, array('email_statut' => 'non_envoye'), array('message_id' => $queue, 'family_id' => $families[$emails[1]]));
        Psc_Envois::reprendre();
        $check($sent === array($emails[1]), 'reprise : seule la famille interrompue doit être servie ' . wp_json_encode($sent));
        $check($statuts($queue) === array('envoye', 'envoye'), 'reprise : statuts ' . wp_json_encode($statuts($queue)));
        Psc_Envois::reprendre();
        $check(count($sent) === 1, 'reprise : e-mail renvoyé à une famille déjà servie');

        /* Diffusion partie avant la file, envoi interrompu. */
        $sent = array();
        $legacy = $message('avant-file');
        $wpdb->update($t_dest, array('email_statut' => 'envoye'), array('message_id' => $legacy, 'family_id' => $families[$emails[0]]));
        $check(Psc_Messages::reprendre_envois() >= 1 && $queued($legacy) === 1, 'avant la file : seule la famille non servie doit être versée (' . $queued($legacy) . ')');
        Psc_Messages::reprendre_envois();
        $check($queued($legacy) === 1, 'avant la file : versée deux fois');
        Psc_Messages::process_email_batch($legacy);
        $check($sent === array($emails[1]), 'avant la file : envoi inexact ' . wp_json_encode($sent));
        Psc_Messages::process_email_batch($legacy);
        $check(count($sent) === 1, 'avant la file : e-mail renvoyé');

        /* Relance des seuls échecs, distincte du rappel aux non-lecteurs. */
        $sent = array();
        $refuse = array($emails[0]);
        $failed = $message('echec');
        Psc_Envois::lancer(Psc_Messages::ENVOI, $failed, 'verify-echec', $family_ids, 0);
        Psc_Messages::process_email_batch($failed);
        $check($statuts($failed) === array('echec', 'envoye'), 'échecs : statuts après envoi ' . wp_json_encode($statuts($failed)));
        $check(Psc_Messages::get_stats($failed)['echecs'] === 1, 'échecs : décompte du suivi inexact');
        $refuse = array();
        $sent = array();
        $check(Psc_Messages::relancer_echecs($failed, 'verify-relance') === 1, 'échecs : une seule famille à relancer');
        $check(!$sent, 'échecs : la relance doit passer par la file');
        // Double soumission du même formulaire : même lot, rien de plus.
        Psc_Messages::relancer_echecs($failed, 'verify-relance');
        Psc_Messages::process_email_batch($failed);
        $check($sent === array($emails[0]), 'échecs : la relance doit viser la seule famille en échec, une fois ' . wp_json_encode($sent));
        $check($statuts($failed) === array('envoye', 'envoye'), 'échecs : statuts après relance ' . wp_json_encode($statuts($failed)));
        $check(Psc_Messages::relancer_echecs($failed, 'verify-relance-2') === 0, 'échecs : relance sans échec non nulle');

        // Rappel aux non-lecteurs : toutes les familles qui n'ont pas lu.
        $sent = array();
        $wpdb->update($t_dest, array('vu_le' => current_time('mysql'), 'vu_canal' => 'portail'), array('message_id' => $failed, 'family_id' => $families[$emails[1]]));
        $check(Psc_Messages::resend_unread($failed, 'verify-rappel') === 1, 'rappel : une famille non lectrice attendue');
        Psc_Messages::process_email_batch($failed);
        $check($sent === array($emails[0]), 'rappel : doit viser la seule famille qui n’a pas lu ' . wp_json_encode($sent));

        // Diffusion au seul portail : aucune relance d'e-mail.
        $portal = $message('portail');
        $wpdb->update($t_msg, array('canaux' => wp_json_encode(array('portail' => true, 'email' => false, 'push' => false))), array('id' => $portal));
        $wpdb->update($t_dest, array('email_statut' => 'echec'), array('message_id' => $portal));
        $check(Psc_Messages::relancer_echecs($portal) === 0 && Psc_Messages::resend_unread($portal) === 0 && !$queued($portal), 'portail seul : relance d’e-mail effectuée');

        /* Suppression : le suivi des envois part avec la diffusion. */
        Psc_Messages::delete($failed);
        $check($queued($failed) === 0, 'suppression : suivi des envois conservé');
    } finally {
        remove_filter('pre_wp_mail', $filter, 99);
        if ($old_copie === null) delete_option('psc_copie_mairie_messages'); else update_option('psc_copie_mairie_messages', $old_copie);
        $purge();
    }

    if ($failures) {
        foreach ($failures as $failure) WP_CLI::warning($failure);
        WP_CLI::error(count($failures) . " vérification(s) en échec sur $checks.");
    }
    WP_CLI::success("E-mails de diffusion : $checks vérifications.");
});
