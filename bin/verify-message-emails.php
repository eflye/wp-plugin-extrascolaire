<?php
/**
 * Script de vérification autonome — envoi des e-mails de diffusion
 * (COM-10, audit du 11/12/2026). Même rôle que bin/verify-envois.php.
 *
 * Vérifie :
 *  - reprise : un envoi resté non_envoye (processus interrompu) est
 *    reprogrammé par la tâche psc_envois_reprise, sans doubler un lot en
 *    cours ni une diffusion qui vient de partir ; chaque famille reçoit
 *    son e-mail une seule fois ;
 *  - relance des échecs : seules les familles en échec reçoivent à
 *    nouveau l'e-mail ; le rappel aux non-lecteurs, lui, repart vers
 *    toutes les familles qui n'ont pas lu ; un message diffusé au seul
 *    portail ne se relance pas.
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

    if (!method_exists('Psc_Messages', 'reprendre_envois')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    global $wpdb;
    $t_msg    = psc_table('messages');
    $t_dest   = psc_table('message_destinataires');
    $t_parent = psc_table('parents');
    $prefix   = 'VerifyMessageEmails';
    $emails   = array('verify-message-emails-1@example.invalid', 'verify-message-emails-2@example.invalid');

    $purge = function () use ($wpdb, $t_msg, $t_dest, $t_parent, $prefix, $emails) {
        foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $t_msg WHERE titre LIKE %s", $wpdb->esc_like($prefix) . '%')) as $id) {
            $wpdb->delete($t_dest, array('message_id' => (int) $id));
            $wpdb->delete($t_msg, array('id' => (int) $id));
            $wpdb->delete($wpdb->options, array('option_name' => 'psc_message_lot_' . (int) $id));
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

    // Diffusion par e-mail déjà « envoyée », destinataires à l'état donné.
    $message = function ($tag, $minutes_ago) use ($wpdb, $t_msg, $t_dest, $prefix, $families) {
        $wpdb->insert($t_msg, array(
            'titre' => "$prefix $tag", 'corps' => '<p>Test</p>', 'categorie' => 'information', 'statut' => 'envoye',
            'cible_type' => 'familles', 'canaux' => wp_json_encode(array('portail' => true, 'email' => true, 'push' => false)),
            'date_envoi' => wp_date('Y-m-d H:i:s', time() - $minutes_ago * MINUTE_IN_SECONDS),
            'auteur_id' => 1, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql'),
        ));
        $id = (int) $wpdb->insert_id;
        foreach ($families as $family_id) {
            $wpdb->insert($t_dest, array('message_id' => $id, 'family_id' => $family_id, 'token' => wp_generate_password(32, false, false)));
        }
        return $id;
    };
    $statuts = function ($id) use ($wpdb, $t_dest) {
        return array_map('strval', $wpdb->get_col($wpdb->prepare("SELECT email_statut FROM $t_dest WHERE message_id = %d ORDER BY id", $id)));
    };
    $scheduled = function ($id) {
        return (bool) wp_next_scheduled('psc_send_message_emails', array((int) $id));
    };
    $lock = function ($id, $until) use ($wpdb) {
        $wpdb->replace($wpdb->options, array('option_name' => 'psc_message_lot_' . (int) $id, 'option_value' => (string) $until, 'autoload' => 'no'));
        wp_cache_delete('psc_message_lot_' . (int) $id, 'options');
    };

    try {
        /* Reprise d'un envoi abandonné. */
        $sent = array();
        $old = $message('abandon', 60);
        $recent = $message('recent', 0);

        // Lot en cours (verrou valide) : ni reprise ni second envoi.
        $lock($old, time() + 300);
        Psc_Messages::reprendre_envois();
        $check(!$scheduled($old), 'reprise : un lot en cours a été reprogrammé');
        Psc_Messages::process_email_batch($old);
        $check(!$sent, 'reprise : un second processus a envoyé pendant un lot en cours');

        // Processus interrompu (verrou expiré) : la tâche reprend l'envoi.
        $lock($old, time() - 1);
        Psc_Messages::reprendre_envois();
        $check($scheduled($old), 'reprise : envoi abandonné non reprogrammé');
        $check(!$scheduled($recent), 'reprise : une diffusion qui vient de partir a été reprogrammée');
        wp_clear_scheduled_hook('psc_send_message_emails', array($old));
        Psc_Messages::process_email_batch($old);
        $check($count($emails[0]) === 1 && $count($emails[1]) === 1, 'reprise : chaque famille doit recevoir un e-mail ' . wp_json_encode($sent));
        $check($statuts($old) === array('envoye', 'envoye'), 'reprise : statuts ' . wp_json_encode($statuts($old)));
        $check(!(int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", 'psc_message_lot_' . $old)), 'reprise : verrou non libéré');

        // Tout est parti : plus rien à reprendre, rien n'est renvoyé.
        Psc_Messages::reprendre_envois();
        $check(!$scheduled($old), 'reprise : diffusion terminée reprogrammée');
        Psc_Messages::process_email_batch($old);
        $check(count($sent) === 2, 'reprise : e-mail renvoyé à une famille déjà servie');

        /* Relance des seuls échecs, distincte du rappel aux non-lecteurs. */
        $sent = array();
        $refuse = array($emails[0]);
        $failed = $message('echec', 60);
        Psc_Messages::process_email_batch($failed);
        $check($statuts($failed) === array('echec', 'envoye'), 'échecs : statuts après envoi ' . wp_json_encode($statuts($failed)));
        $check(Psc_Messages::get_stats($failed)['echecs'] === 1, 'échecs : décompte du suivi inexact');
        $refuse = array();
        $sent = array();
        $check(Psc_Messages::relancer_echecs($failed) === 1, 'échecs : une seule famille à relancer');
        $check($scheduled($failed), 'échecs : relance non programmée');
        wp_clear_scheduled_hook('psc_send_message_emails', array($failed));
        Psc_Messages::process_email_batch($failed);
        $check($sent === array($emails[0]), 'échecs : la relance doit viser la seule famille en échec ' . wp_json_encode($sent));
        $check($statuts($failed) === array('envoye', 'envoye'), 'échecs : statuts après relance ' . wp_json_encode($statuts($failed)));
        $check(Psc_Messages::relancer_echecs($failed) === 0, 'échecs : seconde relance sans échec non nulle');

        // Rappel aux non-lecteurs : toutes les familles qui n'ont pas lu.
        $sent = array();
        $wpdb->update($t_dest, array('vu_le' => current_time('mysql'), 'vu_canal' => 'portail'), array('message_id' => $failed, 'family_id' => $families[$emails[1]]));
        $check(Psc_Messages::resend_unread($failed) === 1, 'rappel : une famille non lectrice attendue');
        wp_clear_scheduled_hook('psc_send_message_emails', array($failed));
        Psc_Messages::process_email_batch($failed);
        $check($sent === array($emails[0]), 'rappel : doit viser la seule famille qui n’a pas lu ' . wp_json_encode($sent));

        // Diffusion au seul portail : aucune relance d'e-mail.
        $portal = $message('portail', 60);
        $wpdb->update($t_msg, array('canaux' => wp_json_encode(array('portail' => true, 'email' => false, 'push' => false))), array('id' => $portal));
        $wpdb->update($t_dest, array('email_statut' => 'echec'), array('message_id' => $portal));
        $check(Psc_Messages::relancer_echecs($portal) === 0 && !$scheduled($portal), 'échecs : message sans e-mail relancé');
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
