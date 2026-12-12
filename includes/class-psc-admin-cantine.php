<?php
if (!defined('ABSPATH')) exit;

/**
 * Menus de cantine et commande au fournisseur.
 */
class Psc_Admin_Cantine extends Psc_Admin_Base {

    public static function init() {
        add_action('admin_post_psc_save_menu', array(__CLASS__, 'handle_save_menu'));
        add_action('admin_post_psc_send_menu', array(__CLASS__, 'handle_send_menu'));
        add_action('admin_post_psc_delete_menu', array(__CLASS__, 'handle_delete_menu'));
        add_action('admin_post_psc_retry_menu', array(__CLASS__, 'handle_retry_menu'));
        add_action('admin_post_psc_retry_supplier_order', array(__CLASS__, 'handle_retry_supplier_order'));
        add_action('admin_post_psc_send_supplier_order', array(__CLASS__, 'handle_send_supplier_order'));
        add_action('admin_post_psc_cancel_class_meals', array(__CLASS__, 'handle_cancel_class_meals'));
        add_action('admin_post_psc_dismiss_cancel_class_meals', array(__CLASS__, 'handle_dismiss_cancel_class_meals'));
        add_action('admin_post_psc_save_supplier_settings', array(__CLASS__, 'handle_save_supplier_settings'));
    }

    /**
     * Réglages fournisseur (réorganisation du menu, §6) : action dédiée,
     * distincte de Psc_Admin_Config::handle_save_settings(). Ce champ
     * vivait dans le même <form> géant que tous les autres réglages ; le
     * déplacer vers l'onglet Réglages de cette page sans lui donner sa
     * propre action aurait signifié soit soumettre à nouveau les ~30
     * autres champs à l'aveugle (impossible depuis cette page), soit les
     * voir réinitialisés à vide au premier enregistrement (isset($_POST[...])
     * absent => valeur par défaut). Le nom de l'option et sa validation ne
     * changent pas.
     */
    public static function handle_save_supplier_settings() {
        self::guard('psc_save_supplier_settings');
        $supplier_mail = isset($_POST['supplier_email']) ? sanitize_email(wp_unslash($_POST['supplier_email'])) : '';
        update_option('psc_supplier_email', is_email($supplier_mail) ? $supplier_mail : '');
        // Adresse de la mairie en copie de la réponse aux choix de menus
        // (cf. Psc_Menu_Propositions::copie()) ; vide = pas de copie.
        if (isset($_POST['supplier_cc_email'])) {
            $cc_mail = sanitize_email(wp_unslash($_POST['supplier_cc_email']));
            update_option('psc_supplier_cc_email', is_email($cc_mail) ? $cc_mail : '');
        }
        // Nom porté en face d'« Etablissement » dans le fichier de choix
        // des menus renvoyé au fournisseur (cf. Psc_Menu_Propositions::marks()).
        if (isset($_POST['supplier_etablissement'])) {
            update_option('psc_supplier_etablissement', mb_substr(sanitize_text_field(wp_unslash($_POST['supplier_etablissement'])), 0, 100));
        }
        self::redirect('psc_supplier_orders', 'settings_saved', array('tab' => 'reglages'));
    }

    public static function handle_save_menu() {
        self::guard('psc_save_menu');

        $id      = psc_post_int('id');
        $semaine = psc_post('semaine_debut');
        $jours   = array();
        foreach (Psc_Menus::JOURS as $jour) {
            // Pas psc_post() ici : sanitize_text_field() écrase les retours
            // à la ligne. Chaque jour arrive rangé par type de plat
            // (lundi[entree]…), un champ multi-lignes par type ;
            // Psc_Menus::save() applique sanitize_textarea_field(), qui les
            // préserve — un seul point d'assainissement.
            $jours[$jour] = isset($_POST[$jour]) && is_array($_POST[$jour]) ? wp_unslash($_POST[$jour]) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        }

        $origin = isset($_POST['origine_viande']) && is_string($_POST['origine_viande']) ? wp_unslash($_POST['origine_viande']) : null;
        $result = Psc_Menus::save($id, $semaine, $jours, $origin);
        if (is_wp_error($result)) {
            if ($result->get_error_code() === 'psc_menu_stockage') self::redirect_to_menu(psc_week_start($semaine), 'not_saved');
            self::redirect('psc_menus', 'invalid');
        }
        self::redirect_to_menu(psc_week_start($semaine), 'saved');
    }

    public static function handle_send_menu() {
        self::guard('psc_send_menu');

        $id   = psc_post_int('id');
        $menu = Psc_Menus::get($id);
        if (!$menu) self::redirect('psc_menus', 'invalid');

        $bilan = Psc_Menus::send($menu, psc_post('lot'));
        self::redirect_to_menu($menu->semaine_debut, self::menu_bilan_msg($bilan), $bilan);
    }

    public static function handle_retry_menu() {
        self::guard('psc_retry_menu');

        $menu = Psc_Menus::get(psc_post_int('id'));
        if (!$menu) self::redirect('psc_menus', 'invalid');

        $bilan = Psc_Menus::relancer($menu);
        self::redirect_to_menu($menu->semaine_debut, self::menu_bilan_msg($bilan), $bilan);
    }

    /**
     * Message fidèle au bilan : jamais « envoyé » s'il reste un échec ou un
     * envoi en cours (traité en arrière-plan par psc_envois_lot).
     */
    private static function menu_bilan_msg($bilan) {
        if ($bilan['total'] === 0) return 'sent_zero';
        if ($bilan[Psc_Envois::A_ENVOYER] > 0) return 'sent_queued';
        if ($bilan[Psc_Envois::ECHEC] > 0) return 'sent_partial';
        return 'sent';
    }

    public static function handle_delete_menu() {
        self::guard('psc_delete_menu');
        $id = psc_post_int('id');
        if ($id) Psc_Menus::delete($id);
        self::redirect('psc_menus', 'deleted');
    }

    private static function redirect_to_menu($semaine, $msg, $bilan = null) {
        $args = array('page' => 'psc_menus', 'semaine_debut' => $semaine, 'psc_msg' => $msg);
        if ($bilan) $args['psc_n'] = (int) $bilan[Psc_Envois::A_ENVOYER];
        wp_safe_redirect(add_query_arg(
            $args,
            admin_url('admin.php')
        ));
        exit;
    }

    /**
     * « Menus » réunit quatre onglets : ?tab=menus (défaut, saisie et envoi
     * du menu de la semaine), ?tab=choix (choix des menus proposés par le
     * fournisseur, cf. Psc_Admin_Menu_Propositions::render_tab()),
     * ?tab=notes (notes de changement du fournisseur, cf.
     * Psc_Admin_Menu_Notes::render_tab()) et ?tab=imprimer (affiches des
     * menus d'une période, cf. Psc_Admin_Menu_Print::render_tab()).
     */
    public static function page_menus() {
        if (!current_user_can('psc_manage_presence')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));

        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        if (!in_array($tab, array('choix', 'notes', 'imprimer'), true)) $tab = 'menus';

        echo '<div class="wrap psc-admin">';
        echo '<h1>' . esc_html__('Menus', 'periscolaire-registration') . '</h1>';
        psc_admin_tab_nav('psc_menus', array(
            'menus' => __('Menus de la semaine', 'periscolaire-registration'),
            'choix' => __('Choix fournisseur', 'periscolaire-registration'),
            'notes' => __('Notes du fournisseur', 'periscolaire-registration'),
            'imprimer' => __('Imprimer', 'periscolaire-registration'),
        ), $tab);

        if ($tab === 'choix') {
            Psc_Admin_Menu_Propositions::render_tab();
        } elseif ($tab === 'notes') {
            Psc_Admin_Menu_Notes::render_tab();
        } elseif ($tab === 'imprimer') {
            Psc_Admin_Menu_Print::render_tab();
        } else {
            self::render_menus_tab();
        }

        echo '</div>';
    }

    private static function render_menus_tab() {

        // Une semaine = un menu (Psc_Menus::save() les fusionne déjà par
        // semaine) : le formulaire est ancré sur la semaine, pas sur un id.
        // Par défaut, la prochaine semaine ayant au moins un jour d'école
        // ouvert — ce formulaire sert à préparer le menu à venir, pas à
        // consulter l'historique (la liste ci-dessous s'en charge).
        $requested   = isset($_GET['semaine_debut']) ? psc_valid_date(wp_unslash($_GET['semaine_debut'])) : false;
        $target_week = $requested
            ? psc_week_start($requested)
            : Psc_Menus::next_open_week(gmdate('Y-m-d', strtotime('+7 days')));

        $open_days = Psc_Menus::open_days($target_week);
        $editing   = Psc_Menus::get_by_week($target_week);

        $recent  = Psc_Menus::recent(12);
        // Les actions d'envoi ne vivent que dans cette liste : la semaine
        // affichée y figure toujours, même hors des douze plus lointaines.
        if ($editing && !in_array((int) $editing->id, array_map('intval', wp_list_pluck((array) $recent, 'id')), true)) {
            $recent[] = $editing;
            usort($recent, function ($a, $b) { return strcmp($b->semaine_debut, $a->semaine_debut); });
        }
        $menu_bilans = Psc_Envois::bilans('menu', wp_list_pluck((array) $recent, 'id'));
        $psc_msg = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        $psc_n   = psc_get_int('psc_n');
        $psc_menu_recipients = count(Psc_Menus::recipients());
        $psc_menu_opted_out  = Psc_Menus::opted_out_count();
        // Semaines dont l'affiche a quelque chose à montrer (menu rempli sur
        // au moins un jour de cantine ouvert) : seules celles-là reçoivent
        // le bouton « Imprimer l'affiche ».
        $psc_affiches = array();
        foreach ((array) $recent as $recent_menu) {
            if (Psc_Menu_Affiche::data($recent_menu->semaine_debut)) $psc_affiches[$recent_menu->semaine_debut] = true;
        }
        if ($editing && Psc_Menu_Affiche::data($target_week)) $psc_affiches[$target_week] = true;

        include PSC_PATH . 'templates/admin-menus.php';
    }

    public static function handle_send_supplier_order() {
        self::guard('psc_send_supplier_order');

        $semaine = psc_post('semaine_debut');
        $result  = Psc_Supplier_Orders::send($semaine, psc_post('lot'));

        if (is_wp_error($result)) {
            $known = array('psc_invalid_week', 'psc_no_supplier_email', 'psc_mail_failed', 'psc_order_not_saved');
            $msg   = in_array($result->get_error_code(), $known, true) ? $result->get_error_code() : 'error';
            wp_safe_redirect(add_query_arg(
                array('page' => 'psc_supplier_orders', 'semaine_debut' => $semaine, 'psc_msg' => $msg),
                admin_url('admin.php')
            ));
            exit;
        }

        wp_safe_redirect(add_query_arg(
            array('page' => 'psc_supplier_orders', 'semaine_debut' => $semaine, 'psc_msg' => 'sent'),
            admin_url('admin.php')
        ));
        exit;
    }

    public static function handle_retry_supplier_order() {
        self::guard('psc_retry_supplier_order');

        $order = Psc_Supplier_Orders::get(psc_post_int('id'));
        if (!$order) self::redirect('psc_supplier_orders', 'error');

        $result = Psc_Supplier_Orders::relancer((int) $order->id);
        wp_safe_redirect(add_query_arg(
            array('page' => 'psc_supplier_orders', 'semaine_debut' => $order->semaine_debut, 'psc_msg' => is_wp_error($result) ? 'psc_mail_failed' : 'sent'),
            admin_url('admin.php')
        ));
        exit;
    }

    protected static function pending_cantine_key() {
        return 'psc_pending_cantine_' . get_current_user_id();
    }

    /**
     * Annulation de la cantine pour une classe entière un jour donné
     * (sortie scolaire...). Même logique avertissement -> confirmation
     * que Psc_Admin::handle_close_school_day() : rien n'est supprimé au
     * premier passage si des inscriptions existent, l'admin doit
     * confirmer explicitement après avoir vu qui est concerné.
     */
    public static function handle_cancel_class_meals() {
        self::guard('psc_cancel_class_meals');

        $date    = psc_valid_date(psc_post('date'));
        $classe  = psc_post('classe');
        $reason  = isset($_POST['reason']) ? sanitize_textarea_field(wp_unslash($_POST['reason'])) : '';
        $confirm = psc_post_int('confirm');

        if (!$date) {
            self::redirect('psc_supplier_orders', 'cantine_invalid');
        }
        if ($reason === '') {
            self::redirect('psc_supplier_orders', 'cantine_reason_required');
        }

        $affected = Psc_Supplier_Orders::cantine_registrations_for_class_day($date, $classe);
        if (empty($affected)) {
            self::redirect('psc_supplier_orders', 'cantine_none');
        }

        if (!$confirm) {
            set_transient(
                self::pending_cantine_key(),
                array('date' => $date, 'classe' => $classe, 'reason' => $reason),
                10 * MINUTE_IN_SECONDS
            );
            self::redirect('psc_supplier_orders', 'cantine_confirm_needed');
        }

        delete_transient(self::pending_cantine_key());
        $result = Psc_Supplier_Orders::cancel_class_meals($date, $classe, $reason);
        if (is_wp_error($result)) {
            self::redirect('psc_supplier_orders', 'cantine_invalid');
        }

        $msg = ($result['refus'] > 0 || $result['mails_echoues'] > 0) ? 'cantine_cancelled_partial' : 'cantine_cancelled';
        wp_safe_redirect(add_query_arg(
            array('page' => 'psc_supplier_orders', 'psc_msg' => $msg, 'n' => (int) $result['annules'], 'refus' => (int) $result['refus'], 'mails' => (int) $result['mails_echoues']),
            admin_url('admin.php')
        ));
        exit;
    }

    public static function handle_dismiss_cancel_class_meals() {
        self::guard('psc_dismiss_cancel_class_meals');
        delete_transient(self::pending_cantine_key());
        self::redirect('psc_supplier_orders', 'cantine_dismissed');
    }

    /**
     * « Commande fournisseur » réunit désormais deux onglets (réorganisation
     * du menu, §6) : ?tab=commande (défaut, écran inchangé de préparation /
     * envoi) et ?tab=reglages (destinataire de la commande, déplacé
     * depuis Réglages — cf. handle_save_supplier_settings()).
     */
    public static function page_supplier_orders() {
        if (!current_user_can('psc_manage_presence')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));

        $tab = (isset($_GET['tab']) && sanitize_key(wp_unslash($_GET['tab'])) === 'reglages') ? 'reglages' : 'commande';

        echo '<div class="wrap psc-admin">';
        echo '<h1>' . esc_html__('Commande fournisseur', 'periscolaire-registration') . '</h1>';
        psc_admin_tab_nav('psc_supplier_orders', array(
            'commande' => __('Commande', 'periscolaire-registration'),
            'reglages' => __('Réglages', 'periscolaire-registration'),
        ), $tab);

        if ($tab === 'reglages') {
            self::render_reglages_tab();
        } else {
            self::render_commande_tab();
        }

        echo '</div>';
    }

    private static function render_reglages_tab() {
        $psc_msg = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        include PSC_PATH . 'templates/admin-supplier-settings.php';
    }

    private static function render_commande_tab() {
        $requested     = isset($_GET['semaine_debut']) ? sanitize_text_field(wp_unslash($_GET['semaine_debut'])) : '';
        $semaine_debut = psc_week_start($requested) ?: psc_next_open_week(gmdate('Y-m-d', strtotime('+7 days')));

        $preview = Psc_Supplier_Orders::compute_counts($semaine_debut);
        // Rendu de l'e-mail qui partira : affiché dans la popin de
        // confirmation avant tout envoi (le backoffice visualise ce que le
        // fournisseur recevra). Aucun envoi à ce stade.
        $email_preview = is_wp_error($preview) ? null : Psc_Mailer::build_supplier_order($preview);
        $recent  = Psc_Supplier_Orders::recent(20);
        $supplier_bilans = Psc_Envois::bilans('commande_fournisseur', wp_list_pluck((array) $recent, 'id'));
        $psc_msg = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        $cantine_n     = psc_get_int('n');
        $cantine_refus = psc_get_int('refus');
        $cantine_mails = psc_get_int('mails');

        $pending_cantine = get_transient(self::pending_cantine_key());
        $pending_cantine_affected = $pending_cantine
            ? Psc_Supplier_Orders::cantine_registrations_for_class_day($pending_cantine['date'], $pending_cantine['classe'])
            : array();

        include PSC_PATH . 'templates/admin-supplier-orders.php';
    }
}
