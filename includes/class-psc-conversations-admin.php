<?php
if (!defined('ABSPATH')) exit;

/** Administration des conversations privées famille ↔ mairie. */
class Psc_Conversations_Admin extends Psc_Admin_Base {
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_psc_conversation_reply', array(__CLASS__, 'handle_reply'));
        add_action('admin_post_psc_conversation_close', array(__CLASS__, 'handle_close'));
        add_action('admin_post_psc_conversation_reopen', array(__CLASS__, 'handle_reopen'));
        add_action('admin_post_psc_conversation_create', array(__CLASS__, 'handle_create'));
        add_action('admin_post_psc_download_conversation_attachment', array(__CLASS__, 'handle_download_attachment'));
        add_action('psc_conversation_notify', array('Psc_Conversations', 'notify'), 10, 2);
        add_action('psc_purge_conversations', array('Psc_Conversations', 'handle_purge_cron'));
        // Une mise à jour par zip ne rejoue pas l'activation : la purge RGPD
        // se reprogramme ici si elle a disparu.
        Psc_Conversations::ensure_crons();
    }

    private static function guard_conversations($nonce_action) {
        if (!current_user_can('psc_manage_messages')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        check_admin_referer($nonce_action);
    }

    /** Écran de détail, sans lien de menu visible (même pattern que Psc_Messages_Admin::menu()). */
    public static function menu() {
        add_submenu_page('psc_dashboard', __('Conversation', 'periscolaire-registration'), null, 'psc_manage_messages', 'psc_conversation', array(__CLASS__, 'page_detail'));
    }

    public static function page_list() {
        if (!current_user_can('psc_manage_messages')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $filtre = isset($_GET['filtre']) ? sanitize_key($_GET['filtre']) : 'toutes';
        if (!in_array($filtre, array('non_lues', 'ouvertes', 'closes', 'toutes'), true)) $filtre = 'toutes';
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $message_id = isset($_GET['message_id']) ? absint($_GET['message_id']) : 0;
        $result = Psc_Conversations::query_admin(array('filtre' => $filtre, 'search' => $search, 'message_id' => $message_id, 'page' => $page));
        $source_message = $message_id ? Psc_Messages::get($message_id) : null;
        $new_family_id = isset($_GET['psc_new_family']) ? absint($_GET['psc_new_family']) : 0;
        $input = self::take_input(0);
        $families = $wpdb->get_results('SELECT id,nom,prenom,email FROM ' . psc_table('parents') . ' WHERE active=1 ORDER BY nom,prenom,email');
        include PSC_PATH . 'templates/admin-conversations-list.php';
    }

    public static function page_detail() {
        if (!current_user_can('psc_manage_messages')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
        $conversation = Psc_Conversations::get($id);
        if (!$conversation) wp_die(esc_html__('Conversation introuvable.', 'periscolaire-registration'), '', array('response' => 404));
        $family = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . psc_table('parents') . ' WHERE id=%d', (int) $conversation->family_id));
        $source_message = $conversation->message_id ? Psc_Messages::get($conversation->message_id) : null;
        $messages = Psc_Conversations::messages($id);
        $input = self::take_input($id);
        Psc_Conversations::mark_read($id, 'mairie');
        include PSC_PATH . 'templates/admin-conversation.php';
    }

    /** URL signée de téléchargement d'une pièce jointe, côté mairie (PRA-04). */
    public static function attachment_url($message_id) {
        $message_id = (int) $message_id;
        return wp_nonce_url(
            add_query_arg(array('action' => 'psc_download_conversation_attachment', 'message_id' => $message_id), admin_url('admin-post.php')),
            'psc_download_conversation_attachment_' . $message_id
        );
    }

    /**
     * Téléchargement par la mairie d'une pièce jointe d'échange (PRA-04) :
     * habilitation « Messages », nonce propre au message, fichier servi
     * depuis le répertoire privé par Psc_Conversations::stream_attachment().
     */
    public static function handle_download_attachment() {
        if (!current_user_can('psc_manage_messages')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        $message_id = isset($_GET['message_id']) ? absint($_GET['message_id']) : 0;
        check_admin_referer('psc_download_conversation_attachment_' . $message_id);

        global $wpdb;
        $message = $wpdb->get_row($wpdb->prepare(
            'SELECT m.id, m.conversation_id, m.piece_jointe_path, m.piece_jointe_nom, c.family_id FROM ' . psc_table('conversation_messages') . ' m
             INNER JOIN ' . psc_table('conversations') . ' c ON c.id = m.conversation_id WHERE m.id = %d',
            $message_id
        ));
        if (!$message || empty($message->piece_jointe_path)) {
            wp_die(esc_html__('Fichier introuvable.', 'periscolaire-registration'), '', array('response' => 404));
        }
        Psc_Audit::log('conversation.piece_jointe_telechargement', array(
            'objet_type' => 'conversation', 'objet_id' => (int) $message->conversation_id, 'famille_id' => (int) $message->family_id,
            'meta'       => array('message_id' => (int) $message->id),
            /* translators: %d: identifiant de l'échange */
            'resume'     => sprintf(__('Pièce jointe de l’échange #%d téléchargée par la mairie.', 'periscolaire-registration'), (int) $message->conversation_id),
        ));
        Psc_Conversations::stream_attachment($message->piece_jointe_path, $message->piece_jointe_nom);
    }

    public static function handle_reply() {
        self::guard_conversations('psc_conversation_reply');
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $conversation = Psc_Conversations::get($id);
        if (!$conversation) wp_die(esc_html__('Conversation introuvable.', 'periscolaire-registration'), '', array('response' => 404));

        $corps = isset($_POST['corps']) ? wp_unslash($_POST['corps']) : '';
        $variant = isset($_POST['submit_action']) ? sanitize_key($_POST['submit_action']) : 'reply';
        $result = Psc_Conversations::reply($id, 'mairie', $corps, get_current_user_id());
        if (is_wp_error($result)) {
            self::keep_input(array('id' => $id, 'corps' => $corps));
            wp_safe_redirect(add_query_arg(array('page' => 'psc_conversation', 'id' => $id, 'psc_msg' => $result->get_error_code()), admin_url('admin.php')));
            exit;
        }
        if ($variant === 'reply_close') Psc_Conversations::close($id, get_current_user_id());
        if ($variant === 'reply_reopen') Psc_Conversations::reopen($id);

        wp_safe_redirect(add_query_arg(array('page' => 'psc_conversation', 'id' => $id, 'psc_msg' => 'conversation_sent'), admin_url('admin.php')) . '#conversation-dernier-message');
        exit;
    }

    public static function handle_close() {
        self::guard_conversations('psc_conversation_close');
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        Psc_Conversations::close($id, get_current_user_id());
        wp_safe_redirect(add_query_arg(array('page' => 'psc_conversation', 'id' => $id, 'psc_msg' => 'conversation_closed'), admin_url('admin.php')));
        exit;
    }

    public static function handle_reopen() {
        self::guard_conversations('psc_conversation_reopen');
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        Psc_Conversations::reopen($id);
        wp_safe_redirect(add_query_arg(array('page' => 'psc_conversation', 'id' => $id, 'psc_msg' => 'conversation_reopened'), admin_url('admin.php')));
        exit;
    }

    public static function handle_create() {
        self::guard_conversations('psc_conversation_create');
        $family_id = isset($_POST['family_id']) ? absint($_POST['family_id']) : 0;
        $sujet = isset($_POST['sujet']) ? wp_unslash($_POST['sujet']) : '';
        $corps = isset($_POST['corps']) ? wp_unslash($_POST['corps']) : '';
        $result = Psc_Conversations::create_by_mairie($family_id, $sujet, $corps, get_current_user_id());
        if (is_wp_error($result)) {
            self::keep_input(array('id' => 0, 'sujet' => $sujet, 'corps' => $corps));
            wp_safe_redirect(add_query_arg(array('page' => 'psc_conversations', 'psc_new_family' => $family_id, 'psc_msg' => $result->get_error_code()), admin_url('admin.php')) . '#psc-conversation-new');
            exit;
        }
        wp_safe_redirect(add_query_arg(array('page' => 'psc_conversation', 'id' => (int) $result, 'psc_msg' => 'conversation_sent'), admin_url('admin.php')));
        exit;
    }

    /**
     * Notices des écrans Échanges, par code de retour : un code inconnu
     * n'affiche rien.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function notices() {
        return array(
            'conversation_sent'          => array('success', __('Message envoyé.', 'periscolaire-registration')),
            'conversation_closed'        => array('success', __('Échange clos.', 'periscolaire-registration')),
            'conversation_reopened'      => array('success', __('Échange rouvert.', 'periscolaire-registration')),
            'psc_conversation_body'      => array('error', __('Le message doit contenir entre 1 et 2000 caractères.', 'periscolaire-registration')),
            'psc_conversation_sujet'     => array('error', __('Le sujet doit contenir entre 1 et 160 caractères.', 'periscolaire-registration')),
            'psc_conversation_duplicate' => array('warning', __('Ce message vient déjà d’être envoyé : il n’a pas été enregistré une seconde fois.', 'periscolaire-registration')),
            'psc_conversation_family'    => array('error', __('Famille introuvable ou inactive : le message n’a pas été envoyé.', 'periscolaire-registration')),
            'psc_conversation_missing'   => array('error', __('Conversation introuvable.', 'periscolaire-registration')),
            'psc_conversation_db'        => array('error', __('Impossible d’enregistrer le message. Réessayez.', 'periscolaire-registration')),
        );
    }

    private static function input_key() {
        return 'psc_conversation_input_' . get_current_user_id();
    }

    /** @param array{id:int,corps:string,sujet?:string} $input Saisie refusée, réaffichée au retour. */
    private static function keep_input($input) {
        set_transient(self::input_key(), $input, 5 * MINUTE_IN_SECONDS);
    }

    /**
     * Saisie refusée pour l'échange $id (0 : nouvelle conversation), lue une
     * seule fois.
     *
     * @return array{corps:string,sujet:string}
     */
    public static function take_input($id) {
        $input = get_transient(self::input_key());
        $empty = array('corps' => '', 'sujet' => '');
        if (!is_array($input)) return $empty;
        delete_transient(self::input_key());
        if ((int) $input['id'] !== (int) $id) return $empty;
        return array('corps' => (string) $input['corps'], 'sujet' => isset($input['sujet']) ? (string) $input['sujet'] : '');
    }
}
