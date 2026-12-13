<?php
if (!defined('ABSPATH')) exit;

/**
 * Écrans transverses de l'administration : menu, ressources, alertes et
 * tableau de bord.
 *
 * Les domaines métier vivent dans les classes Psc_Admin_* déclarées par
 * init(). Cette classe n'en garde que ce qui ne relève d'aucun d'eux.
 */
class Psc_Admin extends Psc_Admin_Base {

    /**
     * Slugs des 5 intitulés de section — non cliquables, jamais
     * marqués courants (cf. le filtre submenu_file dans menu()) — avec,
     * dans l'ordre du menu, les entrées de chacune et la capacité qu'elles
     * exigent : un intitulé mène à la première entrée que l'utilisateur
     * peut ouvrir (cf. section_target()). Seule source de vérité pour
     * section_redirect() ET pour l'interception précoce
     * redirect_section_slugs() (cf. son docblock : la redirection posée
     * comme simple $callback de la page ne suffit pas).
     */
    const SECTION_TARGETS = array(
        'psc-section-cantine'       => array('psc_inscriptions' => 'psc_manage_presence'),
        'psc-section-communication' => array('psc_conversations' => 'psc_manage_messages', 'psc_email_templates' => 'psc_manage_config'),
        'psc-section-facturation'   => array('psc_factures' => 'psc_manage_billing'),
        'psc-section-familles'      => array('psc_requests' => 'psc_manage_families'),
        'psc-section-configuration' => array('psc_school_calendar_v2' => 'psc_manage_config', 'psc_audit' => 'psc_view_audit'),
    );

    /**
     * Première entrée de la section que l'utilisateur courant peut ouvrir,
     * à défaut la première de la section (WordPress refusera alors l'accès).
     */
    public static function section_target($section) {
        $pages = isset(self::SECTION_TARGETS[$section]) ? self::SECTION_TARGETS[$section] : array();
        foreach ($pages as $page => $cap) {
            if (current_user_can($cap)) return $page;
        }
        $first = array_keys($pages);
        return $first ? $first[0] : 'psc_dashboard';
    }

    /**
     * Anciens slugs retirés du menu, redirigés pendant admin_menu (cf.
     * redirect_legacy_urls()) : « À traiter » a disparu avec le classement
     * par domaine du 24/10/2026.
     */
    const LEGACY_PAGES = array(
        'psc_school_years'      => array('page' => 'psc_school_calendar_v2', 'tab' => 'historique'),
        'psc-section-a-traiter' => array('page' => 'psc_dashboard'),
    );

    /**
     * Enregistre les écrans communs, puis délègue à chaque domaine le soin
     * de déclarer ses propres routes. Le point d'entrée du plugin n'a donc
     * pas à connaître le découpage interne de l'administration.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        // wp-admin/menu.php vérifie user_can_access_admin_page() et meurt
        // en 403 pour un slug qui n'existe plus DU TOUT dans le menu — et
        // ce, avant même que admin_init ne se déclenche (require
        // wp-admin/menu.php précède do_action('admin_init') dans
        // wp-admin/admin.php). Un ancien slug totalement supprimé
        // (psc_school_years) doit donc être intercepté ICI, pendant
        // admin_menu lui-même — jamais sur admin_init, trop tard pour ce
        // cas précis (cf. redirect_legacy_urls()).
        add_action('admin_menu', array(__CLASS__, 'redirect_legacy_urls'), 20);
        // À l'inverse, les intitulés de section restent des pages
        // valablement enregistrées : leur rediriger depuis leur propre
        // $callback (section_redirect()) échoue avec "headers already
        // sent", ce callback s'exécutant après que wp-admin a déjà
        // commencé à écrire la page (en-tête, menu). admin_init reste ici
        // le bon moment — avant tout octet de sortie pour une page qui,
        // elle, existe bel et bien (cf. redirect_section_slugs()).
        add_action('admin_init', array(__CLASS__, 'redirect_section_slugs'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        // Le menu du plugin est visible sur TOUS les écrans d'administration :
        // ses intitulés de section doivent y être stylés (non cliquables),
        // pas seulement sur les écrans psc_ où admin.css est chargé (PRA-11).
        add_action('admin_enqueue_scripts', array(__CLASS__, 'menu_styles'));
        add_action('admin_notices', array(__CLASS__, 'notice_private_dir_exposed'));
        add_action('admin_notices', array(__CLASS__, 'notice_db_constraints'));
        add_action('admin_notices', array(__CLASS__, 'notice_migration_failed'));
        add_action('admin_notices', array(__CLASS__, 'notice_storage_move_failed'));
        add_action('admin_notices', array(__CLASS__, 'notice_audit_health'));
        add_action('admin_notices', array(__CLASS__, 'notice_privacy_incomplete'));
        add_action('admin_notices', array(__CLASS__, 'notice_cron_late'));
        add_action('admin_notices', array(__CLASS__, 'notice_invoice_debug_delete'));
        // Profil d'autrui seulement : personne ne modifie ses propres
        // habilitations (ni show_user_profile ni personal_options_update).
        add_action('edit_user_profile', array(__CLASS__, 'user_capabilities_fields'));
        add_action('edit_user_profile_update', array(__CLASS__, 'save_user_capabilities'));

        foreach (array(
            'Psc_Admin_School_Years',
            'Psc_Admin_Familles',
            'Psc_Admin_Assurances',
            'Psc_Admin_Inscriptions',
            'Psc_Admin_Cantine',
            'Psc_Admin_Menu_Propositions',
            'Psc_Admin_Menu_Notes',
            'Psc_Menu_Affiche',
            'Psc_Admin_Invoices',
            'Psc_Admin_Config',
            'Psc_Admin_Requests',
        ) as $domain) {
            call_user_func(array($domain, 'init'));
        }
    }

    /** Habilitations d'un autre compte, par qui gère la configuration. */
    private static function can_edit_capabilities_of($user_id) {
        $user_id = (int) $user_id;
        return $user_id > 0
            && $user_id !== get_current_user_id()
            && current_user_can('edit_user', $user_id)
            && current_user_can('psc_manage_config');
    }

    /** Capacité accordée par l'un des rôles du compte. */
    private static function role_grants($user, $cap) {
        foreach ((array) $user->roles as $role_name) {
            $role = get_role($role_name);
            if ($role && $role->has_cap($cap)) return true;
        }
        return false;
    }

    /**
     * Seules les capacités individuelles sont éditables : une capacité
     * accordée par le rôle est affichée cochée et désactivée, sinon
     * l'enregistrer la copierait sur le compte, où elle survivrait à un
     * changement de rôle.
     */
    public static function user_capabilities_fields($user) {
        if (!self::can_edit_capabilities_of($user->ID)) return;
        $caps = psc_domain_capabilities();
        wp_nonce_field('psc_user_capabilities', 'psc_user_capabilities_nonce');
        echo '<h2>' . esc_html__('Habilitations périscolaires', 'periscolaire-registration') . '</h2><p>' . esc_html__('Une personne peut cumuler plusieurs habilitations. Les cases contrôlent les accès métier côté serveur.', 'periscolaire-registration') . '</p><table class="form-table" role="presentation"><tbody>';
        foreach ($caps as $cap => $label) {
            if (self::role_grants($user, $cap)) {
                printf(
                    '<tr><th scope="row"><label for="psc-cap-%1$s">%2$s</label></th><td><label><input type="checkbox" id="psc-cap-%1$s" checked disabled aria-describedby="psc-cap-%1$s-role"> %3$s</label> <span id="psc-cap-%1$s-role" class="description">%4$s</span></td></tr>',
                    esc_attr($cap), esc_html($cap), esc_html($label), esc_html__('Accordée par le rôle', 'periscolaire-registration')
                );
                continue;
            }
            printf('<tr><th scope="row"><label for="psc-cap-%1$s">%2$s</label></th><td><label><input type="checkbox" id="psc-cap-%1$s" name="psc_caps[]" value="%1$s" %3$s> %4$s</label></td></tr>', esc_attr($cap), esc_html($cap), checked(!empty($user->caps[$cap]), true, false), esc_html($label));
        }
        echo '</tbody></table>';
    }

    public static function save_user_capabilities($user_id) {
        if (!self::can_edit_capabilities_of($user_id)) return;
        if (empty($_POST['psc_user_capabilities_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['psc_user_capabilities_nonce'])), 'psc_user_capabilities')) return;
        $user = get_user_by('id', $user_id);
        if (!$user) return;
        $allowed = array_keys(psc_domain_capabilities());
        $selected = isset($_POST['psc_caps']) && is_array($_POST['psc_caps']) ? array_map('sanitize_key', wp_unslash($_POST['psc_caps'])) : array();
        foreach ($allowed as $cap) {
            // Une capacité du rôle n'est jamais copiée sur le compte ; une
            // copie laissée par un enregistrement antérieur est retirée.
            if (in_array($cap, $selected, true) && !self::role_grants($user, $cap)) $user->add_cap($cap);
            elseif (isset($user->caps[$cap])) $user->remove_cap($cap);
        }
        Psc_Audit::log('utilisateur.habilitations_modifiees', array('objet_type' => 'utilisateur', 'objet_id' => (int) $user_id, 'meta' => array('nombre' => count(array_intersect($selected, $allowed)))));
    }

    /**
     * Réorganisation du menu (2026) : les 17 entrées à plat d'origine sont
     * regroupées en 6 sections, dans l'ordre où une mairie les consulte au
     * quotidien — ce qui attend une action humaine d'abord (À traiter,
     * seul endroit à porter des compteurs), ce qui se consulte
     * ponctuellement en dernier (Configuration). Le slug du menu de
     * premier niveau reste 'psc_dashboard' ; tous les slugs, capabilities
     * et callbacks des entrées réelles sont inchangés — seuls l'ordre, le
     * regroupement et (pour 6 d'entre elles, §4) l'intitulé affiché
     * changent. Aucun lien existant vers une de ces URL n'est cassé.
     *
     * Les intitulés de section (À TRAITER, CANTINE & GARDERIE...) sont des
     * entrées de sous-menu à part entière — WordPress n'a pas de troisième
     * niveau — rendues non cliquables par CSS (cf. .psc-menu-section dans
     * assets/css/admin.css) et dont le callback se contente de rediriger
     * vers la première entrée réelle de la section (sécurité : un accès
     * direct à l'URL ne tombe jamais sur une page blanche).
     */
    public static function menu() {
        $cap = psc_manage_cap();

        $pending     = self::cached_count('psc_menu_count_requests', array('Psc_Requests', 'pending_count'));
        $conv_unread = self::cached_count('psc_menu_count_conversations', array('Psc_Conversations', 'unread_count_for_mairie'));

        add_menu_page(
            __('Périscolaire', 'periscolaire-registration'),
            __('Périscolaire', 'periscolaire-registration') . self::count_badge($pending + $conv_unread),
            $cap, 'psc_dashboard', array(__CLASS__, 'page_dashboard'), 'dashicons-groups', 58
        );

        // Ordre par domaine, du plus fréquent au plus rare pour la
        // secrétaire (décision du 24/10/2026) : la cantine et la garderie
        // servent plusieurs fois par semaine, les demandes d'inscription
        // surtout une fois par an — leur pastille et celle du menu parent
        // les signalent malgré tout dès qu'une demande arrive.
        //
        // Chaque entrée exige la capacité métier de son domaine
        // (psc_domain_capabilities()), et non plus la capacité globale :
        // une personne habilitée à la seule facturation ne voit que la
        // facturation. Le tableau de bord, qui agrège tous les domaines,
        // reste réservé à la capacité globale ; WordPress fait alors
        // pointer le menu vers la première entrée accessible.
        //
        // "Tableau de bord" (slug psc_dashboard, identique au parent) doit
        // impérativement être le TOUT PREMIER add_submenu_page() enregistré
        // pour ce parent : WordPress (add_submenu_page(),
        // wp-admin/includes/plugin.php) injecte sinon automatiquement un
        // lien dupliqué vers le sommet du menu comme premier élément du
        // sous-menu. Il n'a pas d'intitulé de section au-dessus de lui.
        add_submenu_page('psc_dashboard', __('Tableau de bord', 'periscolaire-registration'), __('Tableau de bord', 'periscolaire-registration'), $cap, 'psc_dashboard', array(__CLASS__, 'page_dashboard'));

        /* ---------------- CANTINE & GARDERIE ---------------- */
        add_submenu_page('psc_dashboard', __('Cantine & garderie', 'periscolaire-registration'), self::section_label(__('Cantine & garderie', 'periscolaire-registration')), 'psc_manage_presence', 'psc-section-cantine', self::section_redirect('psc-section-cantine'));
        add_submenu_page('psc_dashboard', __('Présences déclarées', 'periscolaire-registration'), __('Présences déclarées', 'periscolaire-registration'), 'psc_manage_presence', 'psc_inscriptions', array('Psc_Admin_Inscriptions', 'page_inscriptions'));
        add_submenu_page('psc_dashboard', __('Menus', 'periscolaire-registration'), __('Menus', 'periscolaire-registration'), 'psc_manage_presence', 'psc_menus', array('Psc_Admin_Cantine', 'page_menus'));
        add_submenu_page('psc_dashboard', __('Commande fournisseur', 'periscolaire-registration'), __('Commande fournisseur', 'periscolaire-registration'), 'psc_manage_presence', 'psc_supplier_orders', array('Psc_Admin_Cantine', 'page_supplier_orders'));

        /* ---------------- COMMUNICATION ---------------- */
        // Échanges (conversations privées), diffusions et modèles d'e-mails
        // réunis. Deux capacités se partagent la section : l'intitulé
        // s'affiche pour qui détient l'une OU l'autre (section_cap()).
        add_submenu_page('psc_dashboard', __('Communication', 'periscolaire-registration'), self::section_label(__('Communication', 'periscolaire-registration')), self::section_cap(array('psc_manage_messages', 'psc_manage_config')), 'psc-section-communication', self::section_redirect('psc-section-communication'));
        add_submenu_page('psc_dashboard', __('Échanges familles', 'periscolaire-registration'), __('Échanges familles', 'periscolaire-registration') . self::count_badge($conv_unread), 'psc_manage_messages', 'psc_conversations', array('Psc_Conversations_Admin', 'page_list'));
        // Communication descendante. Les écrans d'édition et de suivi, sans
        // libellé de menu, restent enregistrés par Psc_Messages_Admin.
        add_submenu_page('psc_dashboard', __('Messages aux familles', 'periscolaire-registration'), __('Messages aux familles', 'periscolaire-registration'), 'psc_manage_messages', 'psc_messages', array('Psc_Messages_Admin', 'page_list'));
        add_submenu_page('psc_dashboard', __('Modèles d\'e-mails', 'periscolaire-registration'), __('Modèles d\'e-mails', 'periscolaire-registration'), 'psc_manage_config', 'psc_email_templates', array('Psc_Admin_Config', 'page_email_templates'));

        /* ---------------- FACTURATION ---------------- */
        add_submenu_page('psc_dashboard', __('Facturation', 'periscolaire-registration'), self::section_label(__('Facturation', 'periscolaire-registration')), 'psc_manage_billing', 'psc-section-facturation', self::section_redirect('psc-section-facturation'));
        add_submenu_page('psc_dashboard', __('Factures', 'periscolaire-registration'), __('Factures', 'periscolaire-registration'), 'psc_manage_billing', 'psc_factures', array('Psc_Admin_Invoices', 'page_factures'));
        add_submenu_page('psc_dashboard', __('État des comptes', 'periscolaire-registration'), __('État des comptes', 'periscolaire-registration'), 'psc_manage_billing', 'psc_comptes_familles', array('Psc_Admin_Invoices', 'page_comptes_familles'));

        /* ---------------- FAMILLES ---------------- */
        add_submenu_page('psc_dashboard', __('Familles', 'periscolaire-registration'), self::section_label(__('Familles', 'periscolaire-registration')), 'psc_manage_families', 'psc-section-familles', self::section_redirect('psc-section-familles'));
        add_submenu_page('psc_dashboard', __('Demandes d\'inscription', 'periscolaire-registration'), __('Demandes d\'inscription', 'periscolaire-registration') . self::count_badge($pending), 'psc_manage_families', 'psc_requests', array('Psc_Admin_Requests', 'page_requests'));
        // « Fiches familles » plutôt que « Familles » : l'intitulé de la
        // section porte déjà ce mot.
        add_submenu_page('psc_dashboard', __('Fiches familles', 'periscolaire-registration'), __('Fiches familles', 'periscolaire-registration'), 'psc_manage_families', 'psc_parents', array('Psc_Admin_Familles', 'page_parents'));
        add_submenu_page('psc_dashboard', __('Enfants', 'periscolaire-registration'), __('Enfants', 'periscolaire-registration'), 'psc_manage_families', 'psc_children', array('Psc_Admin_Familles', 'page_children'));
        add_submenu_page('psc_dashboard', __('Assurances scolaires', 'periscolaire-registration'), __('Assurances scolaires', 'periscolaire-registration'), 'psc_manage_families', 'psc_assurances', array('Psc_Admin_Assurances', 'page'));
        // Fiche "Personnes autorisées" d'un enfant — accessible uniquement
        // depuis la ligne de l'enfant dans Enfants, jamais dans le menu.
        add_submenu_page('psc_dashboard', __('Personnes autorisées', 'periscolaire-registration'), null, 'psc_manage_families', 'psc_pickup_persons', array('Psc_Admin_Familles', 'page_pickup_persons'));
        // Écran de confirmation d'une consultation : accessible depuis les
        // fiches famille, jamais comme destination autonome du menu.
        add_submenu_page('psc_dashboard', __('Consulter un espace famille', 'periscolaire-registration'), null, 'psc_impersonate_family', 'psc_impersonate', array('Psc_Admin_Familles', 'page_impersonate'));
        // Version d'un règlement approuvé (P2-14) : ouverte depuis une
        // demande ou une fiche, jamais comme destination du menu.
        add_submenu_page('psc_dashboard', __('Version de règlement', 'periscolaire-registration'), null, 'psc_manage_families', 'psc_reglement_version', array('Psc_Admin_Familles', 'page_reglement_version'));

        /* ---------------- ADMINISTRATION ---------------- */
        // Écrans rares : passage d'année, réglages, maintenance, journal.
        // Slug d'intitulé conservé (psc-section-configuration) pour les
        // liens existants ; intitulé visible pour la configuration OU le
        // seul journal d'audit.
        add_submenu_page('psc_dashboard', __('Administration', 'periscolaire-registration'), self::section_label(__('Administration', 'periscolaire-registration')), self::section_cap(array('psc_manage_config', 'psc_view_audit')), 'psc-section-configuration', self::section_redirect('psc-section-configuration'));
        // « Année scolaire » réunit Calendrier scolaire en cours et Années
        // scolaires sous une barre d'onglets (§5) — slug conservé de
        // l'ancien "Calendrier scolaire en cours".
        add_submenu_page('psc_dashboard', __('Année scolaire', 'periscolaire-registration'), __('Année scolaire', 'periscolaire-registration'), 'psc_manage_config', 'psc_school_calendar_v2', array('Psc_Admin_Calendar_V2', 'page_calendar_v2'));
        // Écran intermédiaire du passage d'année (récapitulatif + confirmation) :
        // pas un lien de menu à part entière, seulement atteint depuis
        // "Année scolaire" — menu_title à null pour ne pas apparaître dans
        // la barre latérale.
        add_submenu_page('psc_dashboard', __('Passage d\'année', 'periscolaire-registration'), null, 'psc_manage_config', 'psc_passage_annee', array('Psc_Admin_School_Years', 'page_passage_annee'));
        add_submenu_page('psc_dashboard', __('Réglages', 'periscolaire-registration'), __('Réglages', 'periscolaire-registration'), 'psc_manage_config', 'psc_settings', array('Psc_Admin_Config', 'page_settings'));
        add_submenu_page('psc_dashboard', __('Maintenance', 'periscolaire-registration'), __('Maintenance', 'periscolaire-registration'), 'psc_manage_config', 'psc_maintenance', array('Psc_Admin_Maintenance', 'page'));
        // Journal d'audit : capacité dédiée, plus restreinte que $cap (cf.
        // Psc_Installer::sync_roles()) — le journal agrège l'activité de
        // toutes les familles et de tous les agents, pas seulement le
        // périmètre courant d'un éditeur.
        add_submenu_page('psc_dashboard', __('Journal d\'audit', 'periscolaire-registration'), __('Journal d\'audit', 'periscolaire-registration'), 'psc_view_audit', 'psc_audit', array('Psc_Admin_Audit', 'page_list'));

        // Les intitulés de section redirigent avant tout rendu (cf.
        // section_redirect()) : dans l'usage normal, WordPress ne les
        // marque donc jamais "courants" (aucune page ne reste affichée le
        // temps qu'ils soient sélectionnés). Filet de sécurité explicite
        // demandé par la réorganisation malgré tout, au cas où un contexte
        // d'affichage inhabituel (aperçu, cache) contournerait la
        // redirection.
        add_filter('submenu_file', array(__CLASS__, 'never_highlight_sections'));

        // Écrans sans entrée de menu (menu_title null : fiche, confirmation,
        // édition) : WordPress génère malgré tout un lien vide, atteignable
        // au clavier (RGAA 6.2). Retirés du sous-menu une fois l'accès à la
        // page vérifié et son titre calculé (admin_head précède le rendu du
        // menu), puis rattachés à leur écran d'origine pour la surbrillance.
        add_action('admin_head', array(__CLASS__, 'remove_hidden_submenus'));
        add_filter('submenu_file', array(__CLASS__, 'highlight_hidden_parent'), 20);
    }

    /**
     * Écran d'origine de chaque page masquée du menu : c'est lui qui reste
     * en surbrillance quand la page masquée est affichée.
     */
    const HIDDEN_PAGE_ORIGINS = array(
        'psc_pickup_persons'    => 'psc_children',
        'psc_impersonate'       => 'psc_parents',
        'psc_reglement_version' => 'psc_parents',
        'psc_passage_annee'     => 'psc_school_calendar_v2',
        'psc_conversation'      => 'psc_conversations',
        'psc_message_edit'      => 'psc_messages',
        'psc_message_stats'     => 'psc_messages',
    );

    /** Slugs retirés du menu par remove_hidden_submenus() pendant la requête. */
    private static $hidden_submenus = array();

    /** admin_head : retire du menu du plugin toute entrée sans intitulé. */
    public static function remove_hidden_submenus() {
        global $submenu;
        if (empty($submenu['psc_dashboard']) || !is_array($submenu['psc_dashboard'])) return;
        foreach ($submenu['psc_dashboard'] as $item) {
            if (isset($item[2]) && (!isset($item[0]) || trim(wp_strip_all_tags((string) $item[0])) === '')) {
                self::$hidden_submenus[] = (string) $item[2];
            }
        }
        foreach (self::$hidden_submenus as $slug) {
            remove_submenu_page('psc_dashboard', $slug);
        }
    }

    /** Surbrillance : une page masquée met en avant son écran d'origine. */
    public static function highlight_hidden_parent($submenu_file) {
        global $plugin_page;
        $current = is_string($plugin_page) && $plugin_page !== '' ? $plugin_page : (string) $submenu_file;
        if (isset(self::HIDDEN_PAGE_ORIGINS[$current])) {
            return self::HIDDEN_PAGE_ORIGINS[$current];
        }
        return $submenu_file;
    }

    public static function never_highlight_sections($submenu_file) {
        return isset(self::SECTION_TARGETS[$submenu_file]) ? '' : $submenu_file;
    }

    /**
     * Interception précoce (admin_init, avant tout octet de sortie) des
     * intitulés de section : leur propre $callback (section_redirect())
     * arrive trop tard dans le cycle de wp-admin pour pouvoir rediriger
     * (l'en-tête d'administration est déjà envoyé) — cf. le commentaire
     * dans init(). C'est donc ici, et non dans le callback de la page, que
     * la redirection a réellement lieu en pratique.
     */
    public static function redirect_section_slugs() {
        if (!isset($_GET['page'])) return;
        $page = sanitize_key(wp_unslash($_GET['page']));
        if (!isset(self::SECTION_TARGETS[$page])) return;

        wp_safe_redirect(admin_url('admin.php?page=' . self::section_target($page)));
        exit;
    }

    /** Intitulé de section : balisage non cliquable stylé par menu_styles(). */
    protected static function section_label($label) {
        return '<span class="psc-menu-section">' . esc_html($label) . '</span>';
    }

    /**
     * Capacité d'un intitulé de section partagé entre plusieurs
     * habilitations : WordPress n'accepte qu'une capacité par entrée.
     * 'read' si l'utilisateur détient l'une d'elles, sinon aucune.
     *
     * @param string[] $caps
     */
    protected static function section_cap(array $caps) {
        foreach ($caps as $cap) {
            if (current_user_can($cap)) return 'read';
        }
        return 'do_not_allow';
    }

    /**
     * Callback d'un intitulé de section : redirige vers la première entrée
     * de la section ouverte à l'utilisateur, pour qu'un accès direct à
     * l'URL (favori, lien copié) n'affiche jamais une page blanche.
     */
    protected static function section_redirect($section) {
        return function () use ($section) {
            wp_safe_redirect(admin_url('admin.php?page=' . self::section_target($section)));
            exit;
        };
    }

    /**
     * Compteur mis en cache 60 secondes (réorganisation du menu, §7) :
     * Psc_Requests::pending_count() et Psc_Conversations::unread_count_for_mairie()
     * sont chacun une requête SQL triviale (COUNT() simple), la mise en
     * cache est donc un confort plutôt qu'une nécessité de performance —
     * elle évite surtout de recalculer à chaque affichage de sous-menu
     * (rendu sur CHAQUE écran d'administration, pas seulement les écrans
     * du plugin).
     */
    protected static function cached_count($transient_key, $callback) {
        $count = get_transient($transient_key);
        if ($count === false) {
            $count = (int) call_user_func($callback);
            set_transient($transient_key, $count, 60);
        }
        return (int) $count;
    }

    /**
     * Bulle de comptage WordPress standard, ajoutée à un $menu_title —
     * jamais de style maison. Rien n'est affiché si $count est à zéro.
     */
    protected static function count_badge($count) {
        if ($count <= 0) return '';
        return sprintf(' <span class="awaiting-mod"><span class="pending-count">%d</span></span>', $count);
    }

    /**
     * Compatibilité des anciennes URL (réorganisation du menu, §8) :
     * "Années scolaires" n'est plus une page autonome, fusionnée dans
     * "Année scolaire" (cf. §5). Aucun ancien slug de réglages fournisseur
     * n'a jamais existé en tant que page à part entière — ces réglages
     * vivaient comme simple section de la page Réglages (psc_settings),
     * jamais derrière leur propre ?page=, donc rien à rediriger pour eux.
     */
    public static function redirect_legacy_urls() {
        if (!isset($_GET['page'])) return;
        $page = sanitize_key(wp_unslash($_GET['page']));
        if (!isset(self::LEGACY_PAGES[$page])) return;

        wp_safe_redirect(add_query_arg(self::LEGACY_PAGES[$page], admin_url('admin.php')), 302);
        exit;
    }

    /**
     * Styles du sous-menu Périscolaire, ajoutés à la feuille « admin-menu »
     * du cœur (chargée partout) : intitulés de section non cliquables —
     * WordPress n'a pas de troisième niveau de menu natif — et filets de
     * regroupement.
     */
    public static function menu_styles() {
        // Filet AU-DESSUS de chaque intitulé de section : il sépare les
        // groupes au lieu de couper un intitulé de sa première entrée.
        $css = '#adminmenu .wp-submenu a:has(.psc-menu-section){border-top:1px solid rgba(240,246,252,.15);margin-top:8px;padding-top:6px}'
            . '#adminmenu .psc-menu-section{display:block;padding:8px 0 2px;font-size:10px;font-weight:700;letter-spacing:.08em;'
            . 'text-transform:uppercase;color:#a7aaad;white-space:nowrap;cursor:default;pointer-events:none}'
            . '#adminmenu li a:has(.psc-menu-section){cursor:default;background:none!important;pointer-events:none}';
        wp_add_inline_style('admin-menu', $css);
    }

    public static function assets($hook) {
        if (strpos($hook, 'psc_') === false) return;
        if (strpos($hook, 'psc_parents') !== false || strpos($hook, 'psc_settings') !== false) psc_banking_assets();
        wp_enqueue_style('psc-admin', PSC_URL . 'assets/css/admin.css', array(), PSC_VERSION);
        // Onglet « Menus de la semaine » seulement : les autres onglets
        // n'ont pas de saisie à prévisualiser.
        if (strpos($hook, 'psc_menus') !== false && !(isset($_GET['tab']) && in_array(sanitize_key(wp_unslash($_GET['tab'])), array('choix', 'notes', 'imprimer'), true))) {
            wp_enqueue_script('psc-menu-preview', PSC_URL . 'assets/js/menu-preview.js', array(), PSC_VERSION, true);
            wp_localize_script('psc-menu-preview', 'PSC_MENU', array('rules' => Psc_Menus::label_rules(), 'labels' => Psc_Menus::quality_labels(),
                'summary' => __('%n plats saisis · %b bio · %r durables et de qualité (%p % labellisés)', 'periscolaire-registration')));
        }
        // Onglet « Imprimer » : borne la fin de la période à son début.
        if (strpos($hook, 'psc_menus') !== false && isset($_GET['tab']) && sanitize_key(wp_unslash($_GET['tab'])) === 'imprimer') {
            wp_enqueue_script('psc-menu-print', PSC_URL . 'assets/js/menu-print.js', array(), PSC_VERSION, true);
        }
        if (strpos($hook, 'psc_settings') !== false) {
            wp_enqueue_media();
        }
    }

    /**
     * Alerte si les documents des familles sont téléchargeables sans
     * authentification.
     *
     * Les fichiers .htaccess/web.config posés par psc_ensure_private_dir()
     * ne protègent que sous Apache et IIS ; nginx les ignore. Plutôt que de
     * supposer que la protection tient, on la vérifie réellement (une requête
     * HTTP sur un fichier témoin, mise en cache) et on le dit clairement à
     * l'administrateur si ce n'est pas le cas — il n'a alors qu'une règle
     * serveur à poser.
     */
    public static function notice_private_dir_exposed() {
        if (!current_user_can('psc_manage_config')) return;

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $on_psc = $screen && strpos((string) $screen->id, 'psc_') !== false;
        if (!$on_psc && !($screen && $screen->id === 'dashboard')) return;

        // Un chemin déclaré mais inutilisable (droits refusés par
        // l'hébergeur, dossier parent inexistant) rendrait tous les
        // justificatifs et factures introuvables, sans le moindre message :
        // le plugin écrirait et lirait dans un dossier qui n'existe pas.
        // C'est le premier écueil d'une configuration manuelle, il vaut
        // mieux le nommer que laisser chercher.
        $dir = psc_private_dir();
        if (!is_dir($dir) || !wp_is_writable($dir)) {
            ?>
            <div class="notice notice-error">
                <p><strong><?php esc_html_e('Périscolaire — le dossier des documents est inutilisable.', 'periscolaire-registration'); ?></strong></p>
                <p>
                    <?php esc_html_e("L'extension ne peut ni créer ni écrire dans", 'periscolaire-registration'); ?>
                    <code><?php echo esc_html($dir); ?></code>. <?php esc_html_e("Les justificatifs d'assurance et les factures ne pourront pas être enregistrés ni téléchargés tant que ce sera le cas.", 'periscolaire-registration'); ?>
                </p>
                <p>
                    <?php esc_html_e('Vérifiez la ligne', 'periscolaire-registration'); ?> <code>PSC_PRIVATE_DIR</code> <?php esc_html_e('de', 'periscolaire-registration'); ?> <code>wp-config.php</code> :
                    <?php esc_html_e("le dossier parent doit exister et être accessible en écriture. Si le chemin est erroné, retirez la ligne — l'extension reprendra son emplacement par défaut.", 'periscolaire-registration'); ?>
                </p>
            </div>
            <?php
            return;
        }

        $base = psc_private_dir_url();
        if ($base === null) return; // dossier hors racine web : rien à vérifier

        $probe = trailingslashit($base) . 'psc-probe.txt';
        // Correctif privilégié : déplacer le dossier hors de la racine web
        // depuis wp-config.php. C'est le seul levier disponible en
        // hébergement mutualisé, où la configuration du serveur est hors de
        // portée — et il est plus sûr qu'une règle serveur, puisqu'il ne
        // dépend d'aucun réglage d'Apache ou de nginx.
        $suggestion = "define('PSC_PRIVATE_DIR', dirname(ABSPATH) . '/psc-private');";
        ?>
        <div class="notice notice-error" id="psc-private-exposed" hidden>
            <p><strong><?php esc_html_e('Périscolaire — les documents des familles sont téléchargeables sans connexion.', 'periscolaire-registration'); ?></strong></p>
            <p>
                <?php esc_html_e("Les justificatifs d'assurance et les factures sont accessibles publiquement sous", 'periscolaire-registration'); ?>
                <code><?php echo esc_html($base); ?></code>. <?php esc_html_e('Le serveur web ne tient pas compte du fichier', 'periscolaire-registration'); ?>
                <code>.htaccess</code> <?php esc_html_e("déposé par l'extension.", 'periscolaire-registration'); ?>
            </p>
            <p>
                <strong><?php esc_html_e('Correctif, sans accès au serveur :', 'periscolaire-registration'); ?></strong> <?php esc_html_e('ajoutez cette ligne dans', 'periscolaire-registration'); ?>
                <code>wp-config.php</code> <?php esc_html_e('(avant la ligne', 'periscolaire-registration'); ?> <code>/* C'est tout… */</code><?php esc_html_e('), puis rechargez cette page. Les documents déjà déposés seront déplacés automatiquement.', 'periscolaire-registration'); ?>
            </p>
            <pre style="background:#fff;border:1px solid #ccd0d4;padding:10px;overflow:auto;"><?php echo esc_html($suggestion); ?></pre>
            <p class="description">
                <?php esc_html_e("Ce dossier se place à côté de la racine du site (et non dedans), ce qui le rend inaccessible par le web quelle que soit la configuration de l'hébergement.", 'periscolaire-registration'); ?>
                <?php esc_html_e('Si votre hébergeur vous donne la main sur la configuration du serveur, une règle', 'periscolaire-registration'); ?>
                <code>deny</code> <?php esc_html_e('sur le dossier fonctionne également.', 'periscolaire-registration'); ?>
            </p>
        </div>
        <script>
        /* La vérification se fait depuis le navigateur, et non depuis le serveur :
           c'est le seul point de vue qui reflète ce qu'un visiteur peut réellement
           atteindre (le serveur, lui, n'arrive pas toujours à se joindre lui-même). */
        (function () {
            fetch(<?php echo wp_json_encode($probe); ?>, { cache: 'no-store', credentials: 'omit' })
                .then(function (r) { return r.ok ? r.text() : null; })
                .then(function (body) {
                    if (body && body.indexOf('psc-probe-') === 0) {
                        var el = document.getElementById('psc-private-exposed');
                        if (el) el.hidden = false;
                    }
                })
                .catch(function () { /* injoignable = protégé */ });
        })();
        </script>
        <?php
    }

    /**
     * Tâches planifiées en retard de plus de six heures (P1-11, alerte de
     * panne) : WP-Cron ne tourne plus — typique d'un WordPress en
     * conteneur sans trafic ni appel vers lui-même. Purges RGPD, reprise
     * des envois et messages programmés sont alors à l'arrêt sans aucune
     * erreur. Avis limité aux tableaux de bord (WordPress et Périscolaire).
     */
    public static function notice_cron_late() {
        if (!current_user_can('psc_manage_config')) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->id, array('dashboard', 'toplevel_page_psc_dashboard'), true)) return;

        $hooks = psc_recurring_cron_hooks();
        $next = array();
        foreach (array_keys($hooks) as $hook) $next[$hook] = wp_next_scheduled($hook);
        $late = psc_late_cron_hooks($next, time());
        if (!$late) return;

        $oldest = min(array_map(function ($h) use ($next) { return (int) $next[$h]; }, $late));
        $hours = (int) floor((time() - $oldest) / HOUR_IN_SECONDS);
        $delay = $hours >= 48
            ? sprintf(_n('%d jour', '%d jours', intdiv($hours, 24), 'periscolaire-registration'), intdiv($hours, 24))
            : sprintf(_n('%d heure', '%d heures', $hours, 'periscolaire-registration'), $hours);
        echo '<div class="notice notice-error" data-testid="notice-cron-late"><p><strong>'
            . esc_html__('Périscolaire — les tâches planifiées ne s’exécutent plus.', 'periscolaire-registration') . '</strong> '
            . esc_html(sprintf(
                /* translators: %s: durée (ex. « 2 jours ») */
                __('La plus ancienne est en retard de %s. Les purges prévues par la politique de conservation et la reprise des envois sont à l’arrêt.', 'periscolaire-registration'),
                $delay
            )) . '</p><ul style="list-style:disc;margin-left:20px">';
        foreach ($late as $hook) echo '<li>' . esc_html($hooks[$hook]) . '</li>';
        echo '</ul><p>' . esc_html__('Faites déclencher wp-cron.php régulièrement par l’hébergement (tâche planifiée du serveur ou du conteneur) : voir la documentation, « Tâches planifiées ».', 'periscolaire-registration') . '</p></div>';
    }

    /**
     * La notice de confidentialité montrée aux familles porte « Collectivité
     * (à adapter) » tant que le responsable du traitement n'est pas
     * renseigné : la mairie en est avertie sur les écrans du plugin.
     */
    public static function notice_privacy_incomplete() {
        if (!current_user_can('psc_manage_config')) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || strpos((string) $screen->id, 'psc_') === false) return;
        if (trim((string) get_option('psc_privacy_municipality', '')) !== '') return;
        $url = admin_url('admin.php?page=psc_settings#psc-confidentialite');
        echo '<div class="notice notice-warning" data-testid="notice-privacy-incomplete"><p>'
            . esc_html__('Notice de confidentialité : les familles voient « Collectivité (à adapter) ».', 'periscolaire-registration') . ' '
            . '<a href="' . esc_url($url) . '">' . esc_html__('Renseigner le responsable du traitement', 'periscolaire-registration') . '</a></p></div>';
    }

    /**
     * Le mode debug de suppression des factures (option activée par WP-CLI)
     * permet d'effacer des factures envoyées : il ne doit jamais être
     * oublié actif sur un site de production.
     */
    public static function notice_invoice_debug_delete() {
        if (!current_user_can('psc_manage_billing') || !Psc_Invoices::debug_delete_enabled()) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || strpos((string) $screen->id, 'psc_') === false) return;
        echo '<div class="notice notice-error" data-testid="notice-invoice-debug-delete"><p><strong>'
            . esc_html__('Mode debug de la facturation actif :', 'periscolaire-registration') . '</strong> '
            . esc_html__('les factures déjà envoyées peuvent être supprimées. À désactiver sur un site de production :', 'periscolaire-registration')
            . ' <code>wp option delete psc_invoice_debug_delete</code></p></div>';
    }

    /**
     * Mise à jour du schéma arrêtée (P1-17) : la version n'avance pas au-delà
     * de la dernière étape réussie, et la reprise a lieu à chaque écran
     * d'administration. Rien de personnel n'est affiché : l'étape, la
     * nature de la requête et sa table.
     */
    public static function notice_migration_failed() {
        if (!current_user_can('psc_manage_config')) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $on_psc = $screen && strpos((string) $screen->id, 'psc_') !== false;
        if (!$on_psc && !($screen && $screen->id === 'dashboard')) return;

        $failed = get_option('psc_migration_failed');
        if (!is_array($failed)) return;
        if (($failed['etape'] ?? '') === 'version') {
            // Schéma trop ancien : rien ne se débloquera tout seul.
            echo '<div class="notice notice-error" data-testid="notice-migration-failed"><p><strong>'
                . esc_html__('Périscolaire — la base de données est trop ancienne pour cette version.', 'periscolaire-registration') . '</strong></p><p>'
                . esc_html(ucfirst((string) ($failed['requete'] ?? ''))) . '.</p></div>';
            return;
        }
        ?>
        <div class="notice notice-error" data-testid="notice-migration-failed">
            <p><strong><?php esc_html_e('Périscolaire — la mise à jour de la base de données est incomplète.', 'periscolaire-registration'); ?></strong></p>
            <p>
                <?php
                printf(
                    /* translators: 1: étape de migration, 2: requête en échec (nature et table) */
                    esc_html__('Elle s’est arrêtée à l’étape %1$s (%2$s). Les étapes précédentes sont conservées ; une nouvelle tentative reprend à cette étape à chaque ouverture du backoffice.', 'periscolaire-registration'),
                    '<code>' . esc_html((string) ($failed['etape'] ?? '')) . '</code>',
                    esc_html(($failed['requete'] ?? '') !== '' ? $failed['requete'] : __('erreur SQL', 'periscolaire-registration'))
                );
                ?>
            </p>
            <p><?php esc_html_e('Si ce message persiste, transmettez-le à la personne qui maintient le site : la cause est le plus souvent côté hébergement (droits de modification des tables, quota, délai dépassé).', 'periscolaire-registration'); ?></p>
        </div>
        <?php
    }

    /**
     * Documents restés à un ancien emplacement (P1-17) : l'ancien chemin est
     * conservé et le déménagement retenté à chaque chargement, mais un
     * conflit de contenu demande une décision humaine.
     */
    public static function notice_storage_move_failed() {
        if (!current_user_can('psc_manage_config')) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $on_psc = $screen && strpos((string) $screen->id, 'psc_') !== false;
        if (!$on_psc && !($screen && $screen->id === 'dashboard')) return;

        $failed = get_option('psc_storage_move_failed');
        if (!is_array($failed) || !$failed) return;
        ?>
        <div class="notice notice-error" data-testid="notice-storage-move-failed">
            <p><strong><?php esc_html_e('Périscolaire — des documents n’ont pas pu être déplacés.', 'periscolaire-registration'); ?></strong></p>
            <ul>
                <?php foreach ($failed as $move) : ?>
                <li>
                    <?php
                    printf(
                        /* translators: 1: nombre de fichiers, 2: ancien dossier, 3: nouveau dossier */
                        esc_html(_n('%1$d fichier est resté dans %2$s au lieu de %3$s.', '%1$d fichiers sont restés dans %2$s au lieu de %3$s.', (int) ($move['restants'] ?? 0), 'periscolaire-registration')),
                        (int) ($move['restants'] ?? 0),
                        '<code>' . esc_html((string) ($move['depuis'] ?? '')) . '</code>',
                        '<code>' . esc_html((string) ($move['vers'] ?? '')) . '</code>'
                    );
                    ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <p><?php esc_html_e('Aucun fichier n’a été supprimé, mais ces documents ne peuvent pas être téléchargés depuis l’extension tant qu’ils ne sont pas au nouvel emplacement. Une nouvelle tentative a lieu à chaque chargement. Si ce message persiste, un fichier existe sous le même nom aux deux endroits avec un contenu différent, ou les droits du dossier empêchent le déplacement : comparez les deux fichiers, conservez le bon, puis rechargez cette page.', 'periscolaire-registration'); ?></p>
        </div>
        <?php
    }

    /**
     * Alerte si une contrainte de base (clé étrangère, CHECK) n'a pas pu
     * être posée — ALTER TABLE refusé par l'hébergeur, donnée hors liste.
     *
     * Ces échecs étaient jusqu'ici silencieux : psc_db_version avançait,
     * et la contrainte n'était retentée qu'à la prochaine montée de
     * version. Psc_Installer::store_constraints_state() publie désormais
     * l'état dans l'option psc_constraints_missing et retente à chaque
     * écran admin ; cet avis ferme la boucle côté mairie, qui voit enfin
     * pourquoi sa base ne garantit pas la cohérence qu'elle croit avoir.
     */
    public static function notice_db_constraints() {
        if (!current_user_can('psc_manage_config')) return;

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $on_psc = $screen && strpos((string) $screen->id, 'psc_') !== false;
        if (!$on_psc && !($screen && $screen->id === 'dashboard')) return;

        $missing = get_option('psc_constraints_missing');
        if (!is_array($missing) || !$missing) return;
        ?>
        <div class="notice notice-warning">
            <p><strong><?php esc_html_e('Périscolaire — contraintes de base de données non posées.', 'periscolaire-registration'); ?></strong></p>
            <p>
                <?php esc_html_e('Le site fonctionne, mais l\'hébergement a refusé une modification de schéma ou des données empêchent la pose des contraintes ci-dessous. La base ne garantit donc pas elle-même la cohérence des données — la validation applicative reste la première barrière.', 'periscolaire-registration'); ?>
            </p>
            <ul>
                <?php foreach ($missing as $constraint) : ?>
                <li><?php echo esc_html(self::constraint_label($constraint)); ?></li>
                <?php endforeach; ?>
            </ul>
            <p>
                <?php esc_html_e('Une nouvelle tentative est faite à chaque ouverture du backoffice : cet avertissement disparaîtra seul dès que la contrainte sera posée. S\'il persiste, la cause est côté hébergement (dépassement de quota, moteur de table non transactionnel) ou une donnée à corriger dans la liste ci-dessus.', 'periscolaire-registration'); ?>
            </p>
        </div>
        <?php
    }

    /**
     * Une défaillance silencieuse du journal d'audit est le pire des cas :
     * elle doit se voir. Deux signaux distincts, cf. Psc_Audit::log() et
     * Psc_Audit::capture_generic() : des insertions qui échouent
     * (psc_audit_failures) et des actions absentes du registre
     * (psc_audit_unknown_actions, journalisées sous 'inconnu.action').
     */
    public static function notice_audit_health() {
        if (!current_user_can('psc_view_audit')) return;

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $on_psc = $screen && strpos((string) $screen->id, 'psc_') !== false;
        if (!$on_psc && !($screen && $screen->id === 'dashboard')) return;

        $failures = (int) get_option('psc_audit_failures', 0);
        $unknown = get_option('psc_audit_unknown_actions', array());
        if (!is_array($unknown)) $unknown = array();
        // Une action classée depuis (mise à jour du plugin) n'est plus un
        // angle mort : l'alerte ne la cite plus.
        $unknown = array_values(array_diff($unknown, array_keys(psc_audit_action_registry())));
        if ($failures === 0 && !$unknown) return;
        ?>
        <div class="notice notice-warning">
            <p><strong><?php esc_html_e('Périscolaire — le journal d’audit signale un problème.', 'periscolaire-registration'); ?></strong></p>
            <?php if ($failures > 0): ?>
            <p><?php echo esc_html(sprintf(_n('%d écriture du journal a échoué (repli sur le fichier journal-acces.log).', '%d écritures du journal ont échoué (repli sur le fichier journal-acces.log).', $failures, 'periscolaire-registration'), $failures)); ?></p>
            <?php endif; ?>
            <?php if ($unknown): ?>
            <p><?php esc_html_e('Actions non classées dans le registre d’audit (journalisées sous « inconnu.action ») :', 'periscolaire-registration'); ?> <code><?php echo esc_html(implode(', ', $unknown)); ?></code></p>
            <?php endif; ?>
            <p>
                <?php if ($unknown): ?>
                <a class="button" href="<?php echo esc_url(add_query_arg(array('page' => 'psc_audit', 'action_code' => 'inconnu.action'), admin_url('admin.php'))); ?>"><?php esc_html_e('Voir les actions non classées dans le journal', 'periscolaire-registration'); ?></a>
                <?php else: ?>
                <a class="button" href="<?php echo esc_url(add_query_arg(array('page' => 'psc_audit'), admin_url('admin.php'))); ?>"><?php esc_html_e('Voir le journal', 'periscolaire-registration'); ?></a>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-left:8px;">
                    <?php wp_nonce_field('psc_audit_reset_failures'); ?>
                    <input type="hidden" name="action" value="psc_audit_reset_failures">
                    <button type="submit" class="button"><?php esc_html_e('Remettre le compteur à zéro', 'periscolaire-registration'); ?></button>
                </form>
            </p>
        </div>
        <?php
    }

    /**
     * Libellé lisible d'une contrainte non posée, pour l'alerte ci-dessus.
     * Les entrées viennent de Psc_Installer (clé 'type' = 'fk' | 'check' | 'unique').
     */
    private static function constraint_label($constraint) {
        $type = isset($constraint['type']) ? $constraint['type'] : '';

        if ($type === 'fk') {
            $labels = array(
                'SET NULL' => __('mise à null à la suppression', 'periscolaire-registration'),
                'RESTRICT' => __('suppression refusée tant que la ligne est citée', 'periscolaire-registration'),
                'CASCADE'  => __('suppression en cascade', 'periscolaire-registration'),
            );
            $action = isset($constraint['action'], $labels[$constraint['action']])
                ? $labels[$constraint['action']]
                : (isset($constraint['action']) ? (string) $constraint['action'] : '?');
            return sprintf(
                __('Clé étrangère %1$s.%2$s → %3$s (%4$s)', 'periscolaire-registration'),
                isset($constraint['table']) ? $constraint['table'] : '?',
                isset($constraint['column']) ? $constraint['column'] : '?',
                isset($constraint['ref']) ? $constraint['ref'] : '?',
                $action
            );
        }

        if ($type === 'unique') {
            return isset($constraint['reason']) && $constraint['reason'] === 'dirty'
                ? __('Unicité de l’e-mail du second parent : plusieurs foyers partagent la même adresse de second parent, à corriger dans Familles avant la pose.', 'periscolaire-registration')
                : __('Unicité de l’e-mail du second parent entre foyers.', 'periscolaire-registration');
        }

        if ($type === 'check' && isset($constraint['table']) && in_array($constraint['table'], array('school_years', 'child_school_years'), true)) {
            return sprintf(
                /* translators: %s: table (school_years ou child_school_years) */
                __('Contrainte CHECK sur %s.statut (statuts autorisés).', 'periscolaire-registration'),
                $constraint['table']
            );
        }

        if ($type === 'check' && isset($constraint['table']) && $constraint['table'] === 'envois') {
            return __('Contrainte CHECK sur envois.statut (états d’envoi autorisés).', 'periscolaire-registration');
        }

        return sprintf(
            /* translators: 1: constraint type, 2: table, 3: column */
            __('Contrainte %1$s sur %2$s.%3$s.', 'periscolaire-registration'),
            strtoupper($type !== '' ? $type : '?'),
            isset($constraint['table']) ? $constraint['table'] : '?',
            isset($constraint['column']) ? $constraint['column'] : '?'
        );
    }

    /**
     * Indicateurs globaux, sans notion d'urgence — la liste "à faire"
     * (dashboard_todos) porte les actions concrètes.
     */
    protected static function dashboard_stats() {
        global $wpdb;
        $annee = Psc_School_Year::active();
        return array(
            'annee'            => $annee,
            'familles_actives' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . psc_table('parents') . ' WHERE active = 1'),
            'enfants_actifs'   => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . psc_table('children') . ' c WHERE ' . Psc_School_Years::inscrit_sql('c.id', Psc_School_Years::active_id())),
        );
    }

    /**
     * Actions concrètes à faire dans les jours/semaines à venir, dérivées
     * de données déjà existantes (aucune nouvelle table) : demandes en
     * attente, menu et commande fournisseur de la semaine prochaine pas
     * encore envoyés, année scolaire proche de sa fin ou absente. Chaque
     * entrée : array('label'=>, 'done'=>bool, 'url'=>).
     */
    protected static function dashboard_todos() {
        global $wpdb;
        $todos = array();

        $pending = Psc_Requests::pending_count();
        $todos[] = array(
            'label' => $pending > 0
                ? sprintf(__('%d demande(s) d\'inscription en attente de traitement', 'periscolaire-registration'), $pending)
                : __('Aucune demande d\'inscription en attente', 'periscolaire-registration'),
            'done'  => $pending === 0,
            'url'   => admin_url('admin.php?page=psc_requests'),
        );

        // Échanges familles : contrairement aux autres lignes, affichée
        // seulement s'il y a effectivement quelque chose à traiter — pas de
        // ligne "aucun échange non lu" à demeure.
        $conv_unread = Psc_Conversations::unread_count_for_mairie();
        if ($conv_unread > 0) {
            $todos[] = array(
                'label' => sprintf(_n('%d échange non lu', '%d échanges non lus', $conv_unread, 'periscolaire-registration'), $conv_unread),
                'done'  => false,
                'url'   => admin_url('admin.php?page=psc_conversations&filtre=non_lues'),
            );
        }

        // Semaine prochaine, ramenée à la prochaine semaine ayant au moins un
        // jour d'école ouvert : inutile de rappeler à l'admin de saisir un
        // menu ou une commande fournisseur pour une semaine de vacances.
        $next_week = psc_next_open_week(psc_today_plus(7));
        $next_week_label = date_i18n('d/m', strtotime($next_week));

        $menu = Psc_Menus::get_by_week($next_week);
        $menu_has_content = !empty(Psc_Menus::served_days($menu));
        $menu_sent = $menu && $menu->sent_at;
        $todos[] = array(
            'label' => sprintf(
                __('Menu de cantine — semaine du %s : %s', 'periscolaire-registration'),
                $next_week_label,
                $menu_sent ? __('envoyé', 'periscolaire-registration') : ($menu_has_content ? __('saisi, pas encore envoyé', 'periscolaire-registration') : __('pas encore saisi', 'periscolaire-registration'))
            ),
            'done' => (bool) $menu_sent,
            'url'  => admin_url('admin.php?page=psc_menus'),
        );

        // Une commande est enregistrée avant l'envoi (sent_at NULL) et le reste
        // si le mail échoue : seule une date d'envoi la rend « envoyée ».
        $order = $wpdb->get_row($wpdb->prepare(
            'SELECT id, sent_at FROM ' . psc_table('supplier_orders') . ' WHERE semaine_debut = %s ORDER BY (sent_at IS NULL), id DESC LIMIT 1', $next_week
        ));
        $order_sent = $order && !empty($order->sent_at);
        if ($order_sent) {
            $order_state = __('envoyée', 'periscolaire-registration');
        } elseif ($order) {
            $order_state = __('enregistrée mais pas envoyée, à vérifier', 'periscolaire-registration');
        } else {
            $order_state = __('pas encore envoyée', 'periscolaire-registration');
        }
        $todos[] = array(
            'label' => sprintf(
                __('Commande fournisseur — semaine du %s : %s', 'periscolaire-registration'),
                $next_week_label,
                $order_state
            ),
            'done' => $order_sent,
            'url'  => admin_url('admin.php?page=psc_supplier_orders&semaine_debut=' . $next_week),
        );

        $annee = Psc_School_Year::active();
        if (!$annee) {
            $todos[] = array(
                'label' => __('Aucune année scolaire configurée — définissez dates, vacances et fériés pour ouvrir le planning', 'periscolaire-registration'),
                'done'  => false,
                'url'   => admin_url('admin.php?page=psc_school_calendar_v2&tab=historique'),
            );
        } else {
            $days_left = (int) floor((strtotime($annee->date_end) - strtotime(current_time('Y-m-d'))) / DAY_IN_SECONDS);
            if ($days_left <= 30) {
                $todos[] = array(
                    'label' => $days_left >= 0
                        ? sprintf(__('L\'année scolaire se termine dans %d jour(s) — préparez la suivante (dates, vacances, fériés)', 'periscolaire-registration'), $days_left)
                        : __('L\'année scolaire est terminée — configurez la suivante', 'periscolaire-registration'),
                    'done' => false,
                    'url'  => admin_url('admin.php?page=psc_school_calendar_v2&tab=historique'),
                );
            }
        }

        return $todos;
    }

    public static function page_dashboard() {
        if (!psc_user_can_manage()) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        $stats = self::dashboard_stats();
        $todos = self::dashboard_todos();
        include PSC_PATH . 'templates/admin-dashboard.php';
    }
}
