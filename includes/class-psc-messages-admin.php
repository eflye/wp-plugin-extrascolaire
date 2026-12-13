<?php
if (!defined('ABSPATH')) exit;

class Psc_Messages_Admin extends Psc_Admin_Base {
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_post_psc_save_message', array(__CLASS__, 'handle_save'));
        add_action('admin_post_psc_send_message', array(__CLASS__, 'handle_send'));
        add_action('admin_post_psc_test_message', array(__CLASS__, 'handle_test'));
        add_action('admin_post_psc_delete_message', array(__CLASS__, 'handle_delete'));
        add_action('admin_post_psc_resend_message', array(__CLASS__, 'handle_resend'));
        add_action('admin_post_psc_retry_message_failures', array(__CLASS__, 'handle_retry_failures'));
        add_action('admin_post_psc_export_message', array(__CLASS__, 'handle_export'));
        add_action('wp_ajax_psc_message_count_targets', array(__CLASS__, 'ajax_count_targets'));
        // Les e-mails de diffusion passent par la file Psc_Envois (COM-10) :
        // l'événement psc_send_message_emails ne sert plus qu'aux diffusions
        // parties avant, que la tâche de reprise verse aussi dans la file.
        add_action('psc_send_message_emails', array('Psc_Messages', 'process_email_batch'));
        add_action('psc_envois_reprise', array('Psc_Messages', 'handle_reprise_cron'), 10, 0);
        add_action('psc_send_scheduled_messages', array('Psc_Messages', 'send_scheduled'));
        add_action('psc_cleanup_message_receipts', array('Psc_Messages', 'handle_purge_cron'), 10, 0);
        // Une mise à jour par zip ne rejoue pas l'activation : les tâches
        // planifiées se reprogramment ici si elles ont disparu.
        Psc_Messages::ensure_crons();
    }

    private static function guard_messages($nonce_action) {
        if (!current_user_can('psc_manage_messages')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        check_admin_referer($nonce_action);
    }

    public static function menu() {
        // Le lien visible est enregistré par Psc_Admin::menu() afin que sa
        // position reste déterministe juste sous le tableau de bord.
        add_submenu_page('psc_dashboard', __('Nouveau message', 'periscolaire-registration'), null, 'psc_manage_messages', 'psc_message_edit', array(__CLASS__, 'page_edit'));
        add_submenu_page('psc_dashboard', __('Suivi du message', 'periscolaire-registration'), null, 'psc_manage_messages', 'psc_message_stats', array(__CLASS__, 'page_stats'));
    }

    public static function assets($hook) {
        if (strpos($hook, 'psc_message') === false) return;
        wp_enqueue_style('psc-messages', PSC_URL . 'assets/css/psc-messages.css', array('psc-admin'), PSC_VERSION);
        wp_enqueue_script('psc-messages-admin', PSC_URL . 'assets/js/psc-messages-admin.js', array('jquery'), PSC_VERSION, true);
        wp_enqueue_media();
        wp_localize_script('psc-messages-admin', 'PSC_MESSAGES', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'countNonce' => wp_create_nonce('psc_message_count_targets'),
            'confirm' => __('Confirmer l’envoi de ce message ? Le ciblage sera figé et le message ne pourra plus être modifié.', 'periscolaire-registration'),
            // Chaînes de l'écran d'édition (PRA-06) ; %d remplacé côté JS.
            'i18n' => array(
                /* translators: %d: nombre de caractères du titre */
                'titleCount'          => __('%d / 160 caractères', 'periscolaire-registration'),
                'titlePlaceholder'    => __('Titre du message', 'periscolaire-registration'),
                /* translators: %d: nombre */
                'families'            => array(__('%d famille', 'periscolaire-registration'), __('%d familles', 'periscolaire-registration')),
                /* translators: %d: nombre */
                'children'            => array(__('%d enfant concerné', 'periscolaire-registration'), __('%d enfants concernés', 'periscolaire-registration')),
                /* translators: %d: nombre */
                'sendTo'              => array(__('Envoyer à %d famille', 'periscolaire-registration'), __('Envoyer à %d familles', 'periscolaire-registration')),
                'pickAttachment'      => __('Choisir une pièce jointe', 'periscolaire-registration'),
                'tooLarge'            => __('Le fichier dépasse 5 Mo.', 'periscolaire-registration'),
                'channelsPortal'      => __('Espace famille', 'periscolaire-registration'),
                'channelsPortalEmail' => __('Espace famille + e-mail', 'periscolaire-registration'),
                'withAttachment'      => __('avec pièce jointe', 'periscolaire-registration'),
                'withoutAttachment'   => __('sans pièce jointe', 'periscolaire-registration'),
            ),
        ));
    }

    /** Ciblage saisi : array(type, valeur), commun à l'enregistrement et au décompte. */
    private static function target_from_request() {
        $type = isset($_POST['cible_type']) ? sanitize_key(wp_unslash($_POST['cible_type'])) : 'all';
        $value = null;
        if ($type === 'ecole') $value = array('ecole' => isset($_POST['cible_ecole']) ? sanitize_key(wp_unslash($_POST['cible_ecole'])) : 'elementaire');
        if ($type === 'service') $value = array('service' => isset($_POST['cible_service']) ? sanitize_key(wp_unslash($_POST['cible_service'])) : 'cantine');
        if ($type === 'familles') $value = array('family_ids' => isset($_POST['family_ids']) ? array_map('absint', (array) $_POST['family_ids']) : array());
        return array($type, $value);
    }

    private static function posted_data($status) {
        list($type, $value) = self::target_from_request();
        return array(
            'id' => isset($_POST['id']) ? absint($_POST['id']) : 0,
            'titre' => isset($_POST['titre']) ? wp_unslash($_POST['titre']) : '',
            'corps' => isset($_POST['corps']) ? wp_unslash($_POST['corps']) : '',
            'categorie' => isset($_POST['categorie']) ? sanitize_key(wp_unslash($_POST['categorie'])) : 'information',
            'statut' => $status, 'cible_type' => $type, 'cible_valeur' => $value,
            'canaux' => array('portail' => true, 'email' => !empty($_POST['canal_email']), 'push' => !empty($_POST['canal_push'])),
            'piece_jointe_id' => isset($_POST['piece_jointe_id']) ? absint($_POST['piece_jointe_id']) : 0,
            'epingle' => !empty($_POST['epingle']), 'accuse_requis' => !empty($_POST['accuse_requis']),
            'reponses_autorisees' => !empty($_POST['reponses_autorisees']),
            'date_envoi_prevue' => isset($_POST['date_envoi_prevue']) ? sanitize_text_field(wp_unslash($_POST['date_envoi_prevue'])) : null,
        );
    }

    public static function handle_save() {
        self::guard_messages('psc_save_message');
        $existing = Psc_Messages::get(isset($_POST['id']) ? absint($_POST['id']) : 0);
        if ($existing && $existing->statut === 'envoye') {
            $result = Psc_Messages::save(array(
                'id' => (int) $existing->id,
                'epingle' => !empty($_POST['epingle']),
                'reponses_autorisees' => !empty($_POST['reponses_autorisees']),
            ));
            self::finish_save($result, 'options_saved');
        }
        $status = isset($_POST['submit_action']) && $_POST['submit_action'] === 'schedule' ? 'programme' : 'brouillon';
        $data = self::posted_data($status);
        $result = Psc_Messages::save($data);
        self::finish_save($result, $status === 'programme' ? 'scheduled' : 'saved', $data);
    }

    public static function handle_send() {
        self::guard_messages('psc_send_message');
        // Le nonce WordPress est partagé par plusieurs formulaires pendant sa
        // fenêtre de validité : il ne peut pas identifier un clic précis. Un
        // jeton propre au formulaire bloque le double envoi sans empêcher le
        // message suivant.
        $send_token = isset($_POST['send_token']) ? sanitize_text_field(wp_unslash($_POST['send_token'])) : '';
        if (!$send_token) $send_token = wp_generate_uuid4();
        $key = 'psc_message_send_used_' . hash('sha256', $send_token);
        if (get_transient($key)) self::redirect_edit(0, 'duplicate');
        set_transient($key, 1, DAY_IN_SECONDS);
        $data = self::posted_data('brouillon');
        $id = Psc_Messages::save($data);
        if (is_wp_error($id)) self::redirect_with_input($data, $id->get_error_code());
        $result = Psc_Messages::send($id);
        // Le brouillon est enregistré : l'écran le relit depuis la base.
        if (is_wp_error($result)) self::redirect_edit($id, $result->get_error_code());
        wp_safe_redirect(add_query_arg(array('page' => 'psc_messages', 'psc_msg' => 'sent'), admin_url('admin.php'))); exit;
    }

    /**
     * L'essai part du message enregistré : le brouillon est sauvegardé
     * d'abord, sans quoi la saisie disparaîtrait au retour sur l'écran.
     */
    public static function handle_test() {
        self::guard_messages('psc_test_message');
        $existing = Psc_Messages::get(isset($_POST['id']) ? absint($_POST['id']) : 0);
        $data = self::posted_data($existing && $existing->statut === 'programme' ? 'programme' : 'brouillon');
        $id = Psc_Messages::save($data);
        if (is_wp_error($id)) self::redirect_with_input($data, $id->get_error_code());
        $message = Psc_Messages::get($id);
        $recipient = (object) array('email' => wp_get_current_user()->user_email, 'token' => '', 'family_id' => 0);
        $ok = $message && Psc_Mailer::send_family_message($message, $recipient, true);
        self::redirect_edit($id, $ok ? 'test_sent' : 'test_failed');
    }

    public static function handle_delete() {
        self::guard_messages('psc_delete_message');
        Psc_Messages::delete(isset($_POST['id']) ? absint($_POST['id']) : 0);
        wp_safe_redirect(add_query_arg(array('page' => 'psc_messages', 'psc_msg' => 'deleted'), admin_url('admin.php'))); exit;
    }

    public static function handle_resend() {
        self::guard_messages('psc_resend_message');
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $count = Psc_Messages::resend_unread($id, self::posted_lot());
        wp_safe_redirect(add_query_arg(array('page' => 'psc_message_stats', 'id' => $id, 'psc_msg' => $count ? 'resent' : 'resent_none'), admin_url('admin.php'))); exit;
    }

    /**
     * Lot d'envoi porté par le formulaire de relance (jeton généré à
     * l'affichage) : une double soumission retombe sur le même lot et ne
     * renvoie rien (cf. Psc_Envois::lot()).
     */
    private static function posted_lot() {
        return Psc_Envois::lot(isset($_POST['lot']) ? sanitize_text_field(wp_unslash($_POST['lot'])) : '');
    }

    /** Relance des seuls e-mails en échec d'un message envoyé (COM-10). */
    public static function handle_retry_failures() {
        self::guard_messages('psc_retry_message_failures');
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $count = Psc_Messages::relancer_echecs($id, self::posted_lot());
        wp_safe_redirect(add_query_arg(array('page' => 'psc_message_stats', 'id' => $id, 'psc_msg' => $count ? 'retried' : 'retried_none'), admin_url('admin.php'))); exit;
    }

    /** @param array<string, mixed>|null $data Saisie à conserver si l'enregistrement échoue. */
    private static function finish_save($result, $message, $data = null) {
        if (is_wp_error($result)) {
            if ($data !== null) self::redirect_with_input($data, $result->get_error_code());
            self::redirect_edit(isset($_POST['id']) ? absint($_POST['id']) : 0, $result->get_error_code());
        }
        self::redirect_edit($result, $message);
    }

    private static function redirect_edit($id, $message) {
        wp_safe_redirect(add_query_arg(array('page' => 'psc_message_edit', 'id' => absint($id), 'psc_msg' => sanitize_key($message)), admin_url('admin.php'))); exit;
    }

    private static function input_key() {
        return 'psc_message_input_' . get_current_user_id();
    }

    /**
     * Retour à l'écran d'édition après un refus : la saisie est conservée
     * le temps de la redirection, par utilisateur, et réaffichée sur le
     * message qu'elle concernait.
     *
     * @param array<string, mixed> $data Saisie de posted_data().
     */
    private static function redirect_with_input($data, $code) {
        set_transient(self::input_key(), $data, 5 * MINUTE_IN_SECONDS);
        self::redirect_edit((int) $data['id'], $code);
    }

    /**
     * Saisie conservée pour le message $id, aux colonnes de psc_messages,
     * ou null. Lue une seule fois.
     *
     * @return array<string, mixed>|null
     */
    private static function take_input($id) {
        $data = get_transient(self::input_key());
        if (!is_array($data)) return null;
        delete_transient(self::input_key());
        if ((int) $data['id'] !== (int) $id) return null;
        return array(
            'titre' => sanitize_text_field((string) $data['titre']),
            'corps' => wp_kses((string) $data['corps'], Psc_Messages::allowed_html()),
            'categorie' => (string) $data['categorie'],
            'cible_type' => (string) $data['cible_type'],
            'cible_valeur' => $data['cible_valeur'] ? wp_json_encode($data['cible_valeur']) : null,
            'canaux' => wp_json_encode($data['canaux']),
            'piece_jointe_id' => $data['piece_jointe_id'] ?: null,
            'epingle' => $data['epingle'] ? 1 : 0,
            'accuse_requis' => $data['accuse_requis'] ? 1 : 0,
            'reponses_autorisees' => $data['reponses_autorisees'] ? 1 : 0,
            'date_envoi_prevue' => $data['date_envoi_prevue'] ?: null,
        );
    }

    /** Libellés des statuts d'un message (PRA-05 : jamais le code brut). */
    public static function status_labels() {
        return array(
            'brouillon' => __('Brouillon', 'periscolaire-registration'),
            'programme' => __('Programmé', 'periscolaire-registration'),
            'envoye'    => __('Envoyé', 'periscolaire-registration'),
        );
    }

    /** Libellés du canal de première lecture (colonne vu_canal). */
    public static function seen_channel_labels() {
        return array(
            'portail' => __('Espace famille', 'periscolaire-registration'),
            'email'   => __('Lien de l’e-mail', 'periscolaire-registration'),
            'push'    => __('Notification navigateur', 'periscolaire-registration'),
        );
    }

    public static function seen_channel_label($channel) {
        $labels = self::seen_channel_labels();
        return isset($labels[$channel]) ? $labels[$channel] : '';
    }

    /** Libellés des types de ciblage. */
    public static function target_labels() {
        return array(
            'all'      => __('Toutes les familles', 'periscolaire-registration'),
            'ecole'    => __('Une école', 'periscolaire-registration'),
            'service'  => __('Un service', 'periscolaire-registration'),
            'familles' => __('Familles précises', 'periscolaire-registration'),
        );
    }

    /**
     * Notices des écrans Messages, par code de retour (PRA-05) : un code
     * inconnu n'affiche rien — jamais le texte de l'URL.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function notices() {
        return array(
            'saved'                     => array('success', __('Brouillon enregistré.', 'periscolaire-registration')),
            'scheduled'                 => array('success', __('Message programmé.', 'periscolaire-registration')),
            'sent'                      => array('success', __('Message envoyé.', 'periscolaire-registration')),
            'deleted'                   => array('success', __('Message supprimé.', 'periscolaire-registration')),
            'options_saved'             => array('success', __('Options enregistrées.', 'periscolaire-registration')),
            'resent'                    => array('success', __('Relance envoyée aux familles qui n’ont pas lu le message.', 'periscolaire-registration')),
            'resent_none'               => array('warning', __('Aucune relance envoyée : ce message n’a pas été diffusé par e-mail, ou toutes les familles l’ont déjà lu.', 'periscolaire-registration')),
            'retried'                   => array('success', __('Les e-mails en échec sont renvoyés. Les familles déjà servies ne reçoivent rien de plus.', 'periscolaire-registration')),
            'retried_none'              => array('warning', __('Aucun e-mail en échec à renvoyer pour ce message.', 'periscolaire-registration')),
            'test_sent'                 => array('success', __('Message de test envoyé à votre adresse.', 'periscolaire-registration')),
            'test_failed'               => array('error', __('L’envoi du message de test a échoué.', 'periscolaire-registration')),
            'duplicate'                 => array('warning', __('Ce formulaire a déjà été envoyé : aucun nouvel envoi n’a été fait.', 'periscolaire-registration')),
            'psc_message_sent'          => array('error', __('Ce message a déjà été envoyé et ne peut plus être modifié.', 'periscolaire-registration')),
            'psc_message_required'      => array('error', __('Le titre et le message sont obligatoires.', 'periscolaire-registration')),
            'psc_message_schedule'      => array('error', __('Date de programmation invalide.', 'periscolaire-registration')),
            'psc_message_attachment'    => array('error', __('La pièce jointe doit être un PDF, JPG ou PNG de 5 Mo maximum.', 'periscolaire-registration')),
            'psc_message_db'            => array('error', __('Impossible d’enregistrer le message.', 'periscolaire-registration')),
            'psc_message_missing'       => array('error', __('Message introuvable.', 'periscolaire-registration')),
            'psc_message_no_target'     => array('error', __('Aucune famille ne correspond à ce ciblage : le message n’a pas été envoyé. Modifiez les destinataires.', 'periscolaire-registration')),
        );
    }

    public static function ajax_count_targets() {
        if (!current_user_can('psc_manage_messages')) wp_send_json_error(null, 403);
        check_ajax_referer('psc_message_count_targets', 'nonce');
        list($type, $value) = self::target_from_request();
        wp_send_json_success(Psc_Messages::count_targets($type, $value));
    }

    public static function page_list() {
        if (!current_user_can('psc_manage_messages')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $status = isset($_GET['statut']) ? sanitize_key(wp_unslash($_GET['statut'])) : '';
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $messages = Psc_Messages::query(array('statut' => $status, 'search' => $search, 'limit' => 100));
        $year = Psc_School_Year::administrative();
        $summary = array('sent' => 0, 'rate' => 0, 'families' => 0, 'invalid' => 0);
        if ($year) {
            $start = $year->date_debut . ' 00:00:00';
            $end = $year->date_fin . ' 23:59:59';
            $summary['sent'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('messages') . " WHERE statut='envoye' AND date_envoi BETWEEN %s AND %s", $start, $end));
            $summary['families'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT d.family_id) FROM ' . psc_table('message_destinataires') . ' d INNER JOIN ' . psc_table('messages') . " m ON m.id=d.message_id WHERE m.statut='envoye' AND m.date_envoi BETWEEN %s AND %s", $start, $end));
            $summary['rate'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(ROUND(AVG(x.rate)),0) FROM (SELECT 100*SUM(d.vu_le IS NOT NULL)/COUNT(*) rate FROM ' . psc_table('message_destinataires') . ' d INNER JOIN ' . psc_table('messages') . " m ON m.id=d.message_id WHERE m.statut='envoye' AND m.date_envoi BETWEEN %s AND %s GROUP BY d.message_id) x", $start, $end));
            // Foyers qu'aucune diffusion par e-mail n'atteint (ni titulaire ni second parent).
            foreach ($wpdb->get_results('SELECT email, second_parent_email FROM ' . psc_table('parents') . ' WHERE active=1') as $family) {
                if (!psc_family_emails($family, 'diffusion')) $summary['invalid']++;
            }
        }
        include PSC_PATH . 'templates/admin-messages-list.php';
    }

    public static function page_edit() {
        if (!current_user_can('psc_manage_messages')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $message = Psc_Messages::get(isset($_GET['id']) ? absint($_GET['id']) : 0);
        $input = $message && $message->statut === 'envoye' ? null : self::take_input($message ? (int) $message->id : 0);
        $families = $wpdb->get_results('SELECT id,nom,prenom,email FROM ' . psc_table('parents') . ' WHERE active=1 ORDER BY nom,prenom,email');
        $categories = Psc_Messages::get_categories();
        $shown = $input ? (object) $input : $message;
        $target_count = $shown ? Psc_Messages::count_targets($shown->cible_type, json_decode((string) $shown->cible_valeur, true)) : Psc_Messages::count_targets('all');
        include PSC_PATH . 'templates/admin-messages-edit.php';
    }

    public static function page_stats() {
        if (!current_user_can('psc_manage_messages')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        $message = Psc_Messages::get(isset($_GET['id']) ? absint($_GET['id']) : 0);
        if (!$message || $message->statut !== 'envoye') wp_die(esc_html__('Message introuvable.', 'periscolaire-registration'), '', array('response' => 404));
        $filter = isset($_GET['filter']) ? sanitize_key(wp_unslash($_GET['filter'])) : 'tous';
        $stats = Psc_Messages::get_stats($message->id);
        $recipients = Psc_Messages::get_recipients($message->id, $filter);
        $author = get_userdata($message->auteur_id);
        $conversations_count = Psc_Conversations::count_for_message($message->id);
        include PSC_PATH . 'templates/admin-messages-stats.php';
    }

    public static function handle_export() {
        self::guard_messages('psc_export_message');
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $rows = Psc_Messages::get_recipients($id);
        $out = psc_csv_start('suivi-message-' . $id . '.csv');
        psc_csv_put($out, array(__('Famille', 'periscolaire-registration'), __('E-mail', 'periscolaire-registration'), __('Enfants', 'periscolaire-registration'), __('Statut', 'periscolaire-registration'), __('Date de lecture', 'periscolaire-registration'), __('Canal', 'periscolaire-registration')));
        foreach ($rows as $row) psc_csv_put($out, array(psc_csv_escape(trim($row->prenom . ' ' . $row->nom)), psc_csv_escape($row->email), psc_csv_escape(self::children_label($row->family_id)), $row->vu_le ? __('A vu', 'periscolaire-registration') : __('Non lu', 'periscolaire-registration'), $row->vu_le ?: '', self::seen_channel_label((string) $row->vu_canal)));
        fclose($out); exit;
    }

    public static function children_label($family_id) {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT c.prenom,cy.classe FROM ' . psc_table('children') . ' c LEFT JOIN ' . psc_table('child_school_years') . ' cy ON cy.child_id=c.id AND cy.school_year_id=%d WHERE c.parent_id=%d AND cy.statut=%s ORDER BY c.prenom', Psc_School_Year::administrative_id(), $family_id, 'inscrit'));
        return implode(', ', array_map(function ($r) { return $r->prenom . ($r->classe ? ' (' . $r->classe . ')' : ''); }, $rows));
    }
}
