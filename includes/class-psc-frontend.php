<?php
if (!defined('ABSPATH')) exit;

/**
 * Portail famille : prise de contrôle de la page (chrome, assets), onglets,
 * tableau de bord et vue invité.
 *
 * Les domaines métier vivent dans les classes Psc_Frontend_* déclarées par
 * init(). Cette classe n'en garde que ce qui ne relève d'aucun d'eux.
 */
class Psc_Frontend extends Psc_Frontend_Base {

    /**
     * Déclare les routes propres au noyau (shortcode, chrome, assets),
     * puis délègue à chaque domaine le soin de déclarer les siennes.
     * Le point d'entrée du plugin n'a donc pas à connaître le découpage
     * interne du portail.
     */
    public static function init() {
        add_shortcode('periscolaire_form', array(__CLASS__, 'shortcode'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'));
        // Préchargement de Public Sans (portail et écran intervenants).
        add_filter('wp_preload_resources', array(__CLASS__, 'preload_font'));

        // En-têtes anti-cache émis avant tout octet de sortie : le callback
        // du shortcode s'exécute après l'envoi du <head>, trop tard sans le
        // tampon de gabarit des versions récentes de WordPress.
        add_action('template_redirect', array(__CLASS__, 'portal_private_headers'));

        // Détection des pages à shortcode (psc_shortcode_page_id) : tout
        // enregistrement de page — y compris par l'éditeur de blocs, en
        // REST — vide le cache, pour que les liens suivent sans délai.
        add_action('save_post_page', 'psc_shortcode_page_id_flush');

        // Une fois connectée, la famille n'a plus besoin du texte de
        // présentation rédigé autour du shortcode dans l'éditeur (utile
        // uniquement avant connexion, pour donner envie/expliquer) : le
        // portail occupe alors toute la page, dès le haut.
        add_filter('the_content', array(__CLASS__, 'hide_page_chrome_when_connected'), 20);

        // Le titre de la page (H1 "wp-block-post-title") vient du modèle
        // de page, pas de post_content : le filtre the_content ci-dessus
        // ne peut pas l'atteindre. On ajoute une classe sur <body> pour le
        // masquer en CSS uniquement quand le portail est affiché.
        add_filter('body_class', array(__CLASS__, 'add_portal_body_class'));
        add_filter('document_title_parts', array(__CLASS__, 'prefix_impersonation_title'));

        foreach (array(
            'Psc_Frontend_Inscriptions',
            'Psc_Frontend_Enfants',
            'Psc_Frontend_Documents',
            'Psc_Frontend_Pickup',
            'Psc_Frontend_Profil',
            'Psc_Frontend_Reinscription',
            'Psc_Frontend_Menus',
        ) as $domain) {
            call_user_func(array($domain, 'init'));
        }
    }

    /**
     * Remplace tout le contenu de la page par le seul rendu du shortcode
     * quand une famille est connectée — le texte de présentation autour
     * (rédigé dans l'éditeur) n'a de sens qu'avant connexion. On ignore
     * volontairement $content : on ré-exécute le shortcode nous-mêmes
     * plutôt que d'essayer d'en extraire le rendu déjà mélangé au reste
     * de la page, ce qui évite toute dépendance à l'ordre des filtres
     * `the_content`.
     */
    public static function hide_page_chrome_when_connected($content) {
        if (!self::portal_takes_over_page()) return $content;
        return self::shortcode(array());
    }

    /** Ajoute une classe CSS sur <body> pour masquer le titre de page (venu
     *  du modèle, hors de portée de the_content) quand le portail s'affiche. */
    public static function add_portal_body_class($classes) {
        if (self::portal_takes_over_page()) {
            $classes[] = 'psc-portal-active';
        }
        return $classes;
    }

    /** Rend le contexte mairie impossible à confondre dans l'onglet. */
    public static function prefix_impersonation_title($parts) {
        if (!Psc_Parents::is_impersonated() || !self::portal_takes_over_page()) return $parts;
        $prefix = __('[Consultation]', 'periscolaire-registration');
        $parts['title'] = $prefix . ' ' . (isset($parts['title']) ? $parts['title'] : '');
        return $parts;
    }

    /** La page affichée porte-t-elle le shortcode du portail ? */
    public static function is_portal_page() {
        if (!is_singular()) return false;
        $post = get_post();
        return $post && has_shortcode($post->post_content, 'periscolaire_form');
    }

    /** Vrai si la page courante affiche le portail famille connecté (donc
     *  doit céder toute la page — titre et texte d'intro compris). */
    protected static function portal_takes_over_page() {
        return Psc_Parents::current() && self::is_portal_page();
    }

    /**
     * Pas de ressource tierce sur les pages du portail (P2-06) : le script
     * d'émojis de WordPress remplace, sur un navigateur qui ne les affiche
     * pas lui-même, chaque émoji par une image téléchargée depuis s.w.org —
     * l'adresse IP de la famille partait chez WordPress.org. Les émojis
     * restent affichés par le navigateur quand il le sait. Appelée depuis
     * wp_enqueue_scripts (priorité 1 de wp_head), avant l'impression du
     * script (priorité 7).
     */
    protected static function disable_wp_emoji() {
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');
        add_filter('emoji_svg_url', '__return_false');
        add_filter('wp_resource_hints', function ($urls, $relation) {
            if ($relation !== 'dns-prefetch') return $urls;
            return array_values(array_filter($urls, function ($url) {
                $href = is_array($url) ? ($url['href'] ?? '') : (string) $url;
                return strpos($href, 's.w.org') === false;
            }));
        }, 10, 2);
    }

    /**
     * <link rel="preload"> de Public Sans droite sur les pages du portail
     * (psc-portal). Pas sur l'écran des intervenants : il ne sautait pas,
     * et le préchargement y retardait l'analyse de la page de ~0,4 s en
     * mobile (mesure « après » du 15/12/2026).
     *
     * Sans lui, le navigateur ne découvre la police qu'après avoir lu
     * portal.css : sur mobile elle arrivait après le premier affichage et
     * la page sautait (CLS 0,238, mesure du 15/12/2026). Préchargée, elle
     * part avec les feuilles de style.
     *
     * Filtre wp_preload_resources : appelé dans wp_head après
     * wp_enqueue_scripts, quand les feuilles de la page sont connues.
     * L'adresse est celle du src de assets/css/fonts.css (sans ?ver=),
     * crossorigin obligatoire pour une police. Pas de préchargement si le
     * thème déclare encore sa propre copie (montgeroult-fonts, thème
     * antérieur à 1.3.1) : c'est elle que le navigateur utiliserait, le
     * fichier préchargé serait perdu.
     *
     * @param mixed $resources Ressources à précharger (tableau attendu).
     * @return array
     */
    public static function preload_font($resources) {
        if (!wp_style_is('psc-portal', 'enqueued') || wp_style_is('montgeroult-fonts', 'enqueued')) return $resources;
        $resources = is_array($resources) ? $resources : array();
        $resources[] = array(
            'href'        => PSC_URL . 'assets/fonts/publicsans-variable.woff2',
            'as'          => 'font',
            'type'        => 'font/woff2',
            'crossorigin' => 'anonymous',
        );
        return $resources;
    }

    public static function assets() {
        if (!self::is_portal_page()) return;

        self::disable_wp_emoji();
        wp_enqueue_style('psc-frontend', PSC_URL . 'assets/css/frontend.css', array(), PSC_VERSION);
        // Bascule des espaces (Psc_Espaces), y compris dans le bandeau du thème.
        wp_enqueue_style('psc-espaces', PSC_URL . 'assets/css/espaces.css', array(), PSC_VERSION);
        // Mécanique AJAX commune (assets/js/psc-ajax.js) : déclarée en
        // dépendance pour que WordPress garantisse l'ordre de chargement.
        wp_enqueue_script('psc-ajax', PSC_URL . 'assets/js/psc-ajax.js', array(), PSC_VERSION, true);
        // Montants lisibles (RED-15) : pendant JS de psc_format_euros(),
        // partagé par frontend.js et planning-2.js.
        wp_register_script('psc-montants', PSC_URL . 'assets/js/psc-montants.js', array(), PSC_VERSION, true);
        wp_enqueue_script('psc-frontend', PSC_URL . 'assets/js/frontend.js', array('psc-ajax', 'psc-montants'), PSC_VERSION, true);
        // Second jeton, lié à la famille connectée : le nonce WordPress seul
        // est identique pour tous les visiteurs non connectés (cf.
        // psc_parent_nonce()). Vide pour un visiteur non identifié — les
        // routes AJAX concernées exigent de toute façon une session.
        $psc_parent = Psc_Parents::current();
        wp_localize_script('psc-frontend', 'PSC', array(
            'ajax_url'     => admin_url('admin-ajax.php'),
            'nonce'        => wp_create_nonce('psc_front'),
            'parent_nonce' => $psc_parent ? psc_parent_nonce('psc_front', $psc_parent->id) : '',
            'read_actions' => Psc_Impersonation::read_actions(),
            // Prestations et exclusions mutuelles (RED-11) : une seule source,
            // helpers/services.php, pour planning-2.js (colonnes de la grille)
            // et frontend.js (cases décochées en cascade).
            'services'          => psc_allowed_services(),
            'service_conflicts' => psc_service_conflicts_map(),
            // Chaînes traduites côté serveur, consommées par frontend.js,
            // guest.js et portal.js : les codes d'erreur restent ceux
            // renvoyés par l'AJAX, seuls les libellés passent par ici.
            'i18n'         => array(
                'auth'              => __('Votre session a expiré. Rechargez la page pour demander un nouveau lien.', 'periscolaire-registration'),
                'forbidden'         => __("Vous n'êtes pas autorisé à modifier cette inscription.", 'periscolaire-registration'),
                'notfound'          => __('Enfant introuvable. Merci de recharger la page.', 'periscolaire-registration'),
                'day_closed'        => __("Ce jour n'est pas ouvert aux inscriptions.", 'periscolaire-registration'),
                'closed'            => __("Aucune période d'inscription n'est ouverte actuellement.", 'periscolaire-registration'),
                'locked'            => __('Le délai de modification est dépassé pour ce jour. Contactez la mairie.', 'periscolaire-registration'),
                'assurance_missing' => __('L\'assurance scolaire de cet enfant n\'est pas encore acceptée pour l\'année en cours (absente, en attente de validation ou refusée). Consultez « Mes enfants ».', 'periscolaire-registration'),
                'service_closed'    => __('Cette prestation est fermée ce jour-là. Contactez la mairie.', 'periscolaire-registration'),
                'service'           => __('Prestation inconnue.', 'periscolaire-registration'),
                'invalid'           => __('Données invalides.', 'periscolaire-registration'),
                'nochild'           => __('Aucun enfant rattaché à votre compte.', 'periscolaire-registration'),
                'rate'              => __('Trop de demandes. Merci de patienter quelques minutes.', 'periscolaire-registration'),
                'mail'              => __("L'envoi de l'e-mail a échoué.", 'periscolaire-registration'),
                'network'           => __('Erreur réseau. Vérifiez votre connexion et réessayez.', 'periscolaire-registration'),
                'generic'           => __("Une erreur est survenue. Merci de réessayer.", 'periscolaire-registration'),
                'impersonation_readonly' => __('Mode consultation : aucune modification n’est possible.', 'periscolaire-registration'),
                'readonly_attempt'  => __('Mode consultation : modification impossible', 'periscolaire-registration'),
                'day'               => __('jour', 'periscolaire-registration'),
                'days'              => __('jours', 'periscolaire-registration'),
                'tout'              => __('Tout', 'periscolaire-registration'),
                'remove'            => __('Retirer', 'periscolaire-registration'),
                'sending'           => __('Envoi en cours...', 'periscolaire-registration'),
                'summary_sent'      => __('Récapitulatif envoyé.', 'periscolaire-registration'),
                'week_load_failed'  => __('Impossible de charger cette semaine. Merci de réessayer.', 'periscolaire-registration'),
                'pickup_add_all_title' => __('Ajouter une personne autorisée', 'periscolaire-registration'),
                'pickup_edit_title' => __('Modifier — %s', 'periscolaire-registration'),
                'next'              => __('Suivant', 'periscolaire-registration'),
                'finish'            => __('Terminer', 'periscolaire-registration'),
                // Autocomplétion d'adresse (wizard invité, guest.js) :
                // recherche Base Adresse Nationale avec bascule manuelle.
                'address_search_placeholder' => __('Saisissez votre adresse (numéro, rue, ville)', 'periscolaire-registration'),
                'address_pick_required'      => __('Veuillez choisir une adresse dans la liste, ou saisir l\'adresse manuellement.', 'periscolaire-registration'),
                'address_no_result'          => __('Aucune adresse trouvée. Vous pouvez saisir votre adresse manuellement.', 'periscolaire-registration'),
                'address_service_error'      => __('Recherche d\'adresse momentanément indisponible. Vous pouvez saisir votre adresse manuellement.', 'periscolaire-registration'),
                'address_toggle_manual'      => __('Saisir l\'adresse manuellement', 'periscolaire-registration'),
                'address_toggle_search'      => __('Rechercher mon adresse', 'periscolaire-registration'),
                // Écran Planning - 2 (planning-2.js) : libellés d'état et
                // confirmations côté client.
                'day_short_0'    => __('Dim.', 'periscolaire-registration'),
                'day_short_1'    => __('Lun.', 'periscolaire-registration'),
                'day_short_2'    => __('Mar.', 'periscolaire-registration'),
                'day_short_3'    => __('Mer.', 'periscolaire-registration'),
                'day_short_4'    => __('Jeu.', 'periscolaire-registration'),
                'day_short_5'    => __('Ven.', 'periscolaire-registration'),
                'day_short_6'    => __('Sam.', 'periscolaire-registration'),
                'exc_all'        => __('Tout', 'periscolaire-registration'),
                'exc_none'       => __('Aucun', 'periscolaire-registration'),
                'exc_bar_month'  => __('ce mois', 'periscolaire-registration'),
                'recap_year_suffix' => __("sur l'année", 'periscolaire-registration'),
                'locked_title'   => __('Verrouillé (délai de modification dépassé)', 'periscolaire-registration'),
                'exc_state_pattern' => __('Rythme habituel', 'periscolaire-registration'),
                'exc_state_add'     => __('Ajout exceptionnel', 'periscolaire-registration'),
                'exc_state_remove'  => __('Retiré ce jour-là', 'periscolaire-registration'),
                'exc_state_none'    => __('Non déclaré', 'periscolaire-registration'),
                /* translators: %s: nombre d'exceptions du mois (inséré par planning-2.js). */
                'exc_reset_link'    => __('%s exception(s) ce mois-ci — revenir au rythme', 'periscolaire-registration'),
                'exc_reset_confirm' => __("Retirer toutes les exceptions de ce mois-ci et revenir au rythme habituel ? Les jours déjà verrouillés ne sont pas touchés.", 'periscolaire-registration'),
                /* translators: %s: nombre d'exceptions retirées (inséré par planning-2.js). */
                'exc_reset_done'    => __('%s exception(s) retirée(s) : ce mois-ci suit de nouveau le rythme habituel.', 'periscolaire-registration'),
                'apply_siblings_confirm' => __("Appliquer ce rythme à toute la fratrie ? Le rythme habituel des autres enfants sera remplacé (leurs exceptions personnelles sont conservées).", 'periscolaire-registration'),
                'apply_siblings_done'    => __('Rythme appliqué à toute la fratrie.', 'periscolaire-registration'),
                'apply_siblings_empty'   => __('Cochez d\'abord au moins une case du rythme habituel.', 'periscolaire-registration'),
                /* translators: 1: nombre de jours de l'année, 2: montant en euros. */
                'recap_year'        => __('Année : %1$s jour(s) · %2$s €', 'periscolaire-registration'),
            ),
        ));

        // Commun au portail connecté et à la vue invité —
        // psc-frontend reste le socle partagé par les deux (bascule de
        // connexion, cases à cocher du calendrier, popins, sauvegarde de
        // défilement).
        wp_enqueue_style('psc-fonts', PSC_URL . 'assets/css/fonts.css', array(), PSC_VERSION);
        wp_enqueue_style('psc-portal', PSC_URL . 'assets/css/portal.css', array('psc-frontend', 'psc-fonts'), PSC_VERSION);

        // Contrôle des IBAN (≈ 70 Ko de règles) : seulement là où un champ
        // bancaire existe — inscription, ou « Mon profil » d'un foyer qui
        // n'est pas encore en prélèvement.
        $psc_current_parent = Psc_Parents::current();
        if (!$psc_current_parent || ($psc_current_parent->payment_mode ?? 'autre') !== 'prelevement') {
            psc_banking_assets();
        }

        if ($psc_current_parent) {
            // psc-dialog : sémantique de dialogue des popins du portail
            // (role="dialog", aria-modal, piège de focus, Échap) — cf. les
            // modales de portal.js et le tour de découverte.
            wp_enqueue_script('psc-dialog', PSC_URL . 'assets/js/psc-dialog.js', array(), PSC_VERSION, true);
            wp_enqueue_script('psc-portal', PSC_URL . 'assets/js/portal.js', array('psc-ajax', 'psc-dialog', 'psc-frontend'), PSC_VERSION, true);
            // Écran Planning - 2 (rythme + exceptions) : re-rendu des zones
            // après chaque écriture AJAX, navigation mois et onglets enfants.
            // psc-frontend en dépendance : il porte window.PSC (services).
            wp_enqueue_script('psc-planning-2', PSC_URL . 'assets/js/planning-2.js', array('psc-ajax', 'psc-montants', 'psc-frontend', 'psc-dialog'), PSC_VERSION, true);
        } else {
            // psc-ajax : traduction commune (window.PscPortail).
            wp_enqueue_script('psc-guest', PSC_URL . 'assets/js/guest.js', array('psc-ajax', 'psc-frontend'), PSC_VERSION, true);
        }
    }

    /**
     * Onglet Planning : les deux variantes (Planning - 1 « saisie jour par
     * jour », Planning - 2 « rythme + exceptions ») lisent et écrivent LE
     * MÊME modèle — une saisie faite dans l'une se retrouve dans l'autre,
     * aucune synchronisation. L'exposition est décidée dans le code
     * (filtre psc_planning_variants) ; un onglet unique s'appellerait
     * simplement « Planning ».
     *
     * Quand les DEUX variantes sont exposées, Planning - 1 n'a pas de lien
     * dans le menu (cantine2 porte la navigation) : l'écran ne reste
     * accessible que par son URL directe (?psc_tab=cantine), d'où le drapeau
     * 'menu' consommé par portal_tabs_data()/frontend-portal.php. Aucun lien
     * du plugin n'y mène, pour que le compteur planning_v1_url ne mesure que
     * les familles qui l'ouvrent encore d'elles-mêmes.
     */
    protected static function planning_tab_defs() {
        $variants = psc_planning_variants();
        $single   = psc_planning_single_variant();
        $icon     = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3.5" y="5" width="17" height="15" rx="1"/><path d="M3.5 9.5h17"/><path d="M8 3v3M16 3v3"/></svg>';

        $defs = array();
        if (in_array('cantine', $variants, true)) {
            $defs['cantine'] = array(
                'label' => $single ? __('Planning', 'periscolaire-registration') : __('Planning - 1', 'periscolaire-registration'),
                'icon'  => $icon,
                'menu'  => $single,
            );
        }
        if (in_array('cantine2', $variants, true)) {
            $defs['cantine2'] = array(
                'label' => __('Planning', 'periscolaire-registration'),
                'icon'  => $icon,
                'menu'  => true,
            );
        }
        return $defs;
    }

    protected static function portal_tab_defs() {
        $tabs = array(
            'dashboard' => array(
                'label' => __('Tableau de bord', 'periscolaire-registration'),
                'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9h13v-9"/><path d="M10 19v-6h4v6"/></svg>',
            ),
        );
        $tabs = array_merge($tabs, self::planning_tab_defs());
        $tabs['menu'] = array(
            'label' => __('Menu de la semaine', 'periscolaire-registration'),
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6 3v8a2 2 0 0 0 4 0V3M6 6h4"/><path d="M14 3c-1.2 1.3-1.2 6 0 8M14 3v18M17 3v6a2 2 0 0 0 2 2v10"/></svg>',
        );
        $tabs['messages'] = array(
            'label' => __('Messages', 'periscolaire-registration'),
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="14" rx="1"></rect><path d="m3.5 6 8.5 6.5L20.5 6"></path></svg>',
        );
        $tabs['enfants'] = array(
            'label' => __('Mes enfants', 'periscolaire-registration'),
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="7" r="3.2"/><path d="M5 20c0-3.5 3.2-6 7-6s7 2.5 7 6"/></svg>',
        );
        $tabs['habilitations'] = array(
            'label' => __('Habilitations', 'periscolaire-registration'),
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3l7 3v5c0 4.6-3 7.6-7 9-4-1.4-7-4.4-7-9V6l7-3Z"/><path d="M9 11.5l2 2 4-4"/></svg>',
        );
        $tabs['factures'] = array(
            'label' => __('Mes factures', 'periscolaire-registration'),
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2Z"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>',
        );
        $tabs['profil'] = array(
            'label' => __('Mon profil', 'periscolaire-registration'),
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c0-4 3.1-7 7-7s7 3 7 7"/></svg>',
        );
        $tabs['documents'] = array(
            'label' => __('Documents', 'periscolaire-registration'),
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/></svg>',
        );
        // Onglet supplémentaire, visible seulement pendant la fenêtre de
        // réinscription ouverte par la mairie (Réglages) — pas une gestion
        // courante comme les autres onglets, une action annuelle ponctuelle.
        if (Psc_Frontend_Reinscription::reinscription_window_open()) {
            $tabs['reinscription'] = array(
                'label' => __('Réinscription', 'periscolaire-registration'),
                'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 12a8 8 0 1 1 2.34 5.66"/><path d="M4 21v-5h5"/></svg>',
            );
        }
        return $tabs;
    }

    /**
     * Onglet actif : ?psc_tab= si connu, sinon le tableau de bord. Un
     * message lié à la gestion des enfants (retour d'un POST classique,
     * cf. handle_parent_*) ramène toujours sur l'onglet "Mes enfants",
     * quel que soit l'onglet d'où le formulaire a été soumis — même chose
     * pour "Habilitations" (personnes autorisées) et pour "Mon profil"
     * avec les messages liés à leur propre mise à jour.
     */
    protected static function resolve_active_tab($psc_msg) {
        $known = array_keys(self::portal_tab_defs());
        $requested = isset($_GET['psc_tab']) ? sanitize_key(wp_unslash($_GET['psc_tab'])) : '';
        $tab = in_array($requested, $known, true) ? $requested : 'dashboard';

        // Un onglet Planning demandé mais non exposé (réglage variante) :
        // retombe sur le premier onglet Planning disponible, sinon dashboard.
        if (in_array($tab, array('cantine', 'cantine2'), true) && !in_array($tab, $known, true)) {
            $planning = array_intersect(array('cantine', 'cantine2'), $known);
            $tab = $planning ? reset($planning) : 'dashboard';
        }
        if ($requested === 'cantine' && $tab === 'cantine') {
            psc_record_legacy_usage('planning_v1_url');
        }

        if (in_array($psc_msg, array(
            'child_updated', 'child_added', 'child_added_with_pickups', 'child_invalid', 'child_limit', 'child_bad_birthdate',
            'child_add_failed', 'child_not_found', 'child_no_year', 'child_incomplete',
            'assurance_uploaded', 'assurance_invalid', 'assurance_upload_failed',
            'assurance_too_large', 'assurance_invalid_type', 'assurance_required', 'assurance_partial',
        ), true)) {
            if (!in_array(psc_get('psc_tab'), array('cantine', 'cantine2', 'reinscription'), true)) $tab = 'enfants';
        }
        // Personnes autorisées (ajout foyer, édition et retrait par ligne) :
        // le bloc vit dans l'onglet « Habilitations », les retours y reviennent.
        if (in_array($psc_msg, array(
            'pickup_updated', 'pickup_removed', 'pickup_invalid',
            'household_pickup_added', 'household_pickup_invalid', 'household_pickup_no_child',
            'household_pickup_exists', 'household_pickup_partial', 'household_pickup_limit',
            'household_pickup_failed', 'pickup_failed', 'child_added_pickups_partial',
        ), true)) {
            $tab = 'habilitations';
        }
        if (in_array($psc_msg, array(
            'profil_updated', 'profil_updated_email_pending', 'profil_error', 'profil_invalid', 'profil_incomplete',
            'profil_sepa_enabled', 'profil_sepa_already', 'profil_sepa_reglement_required', 'profil_sepa_missing',
            'profil_sepa_bad_iban', 'profil_sepa_bad_bic', 'profil_sepa_bad_postcode', 'profil_sepa_error',
            'email_taken', 'email_change_cancelled',
            'email_change_forbidden', 'email_change_relogin', 'email_change_rate',
            'bad_email_token', 'expired_email_token',
            'second_parent_updated', 'second_parent_removed',
            'email_prefs_updated', 'email_prefs_error',
            'second_parent_bad_email', 'second_parent_bad_phone', 'second_parent_email_taken', 'second_parent_email_same',
        ), true)) {
            $tab = 'profil';
        }
        if (in_array($psc_msg, array(
            'reinscription_confirmee', 'reinscription_invalid', 'reinscription_required',
            'reinscription_retiree', 'reinscription_failed',
        ), true)) {
            $tab = 'reinscription';
        }
        return $tab;
    }

    protected static function portal_tabs_data() {
        $base = remove_query_arg(array('psc_tab', 'psc_semaine', 'psc_msg'));
        $tabs = array();
        foreach (self::portal_tab_defs() as $key => $def) {
            $tabs[$key] = array(
                'label' => $def['label'],
                'icon'  => $def['icon'],
                'url'   => add_query_arg('psc_tab', $key, $base),
                // Les onglets sans lien de menu (Planning - 1 quand les deux
                // variantes sont exposées) restent rendus et atteignables par
                // leur URL directe — la sidebar, elle, saute les entrées
                // marquées menu = false.
                'menu'  => $def['menu'] ?? true,
            );
        }
        return $tabs;
    }

    /**
     * Statistiques du tableau de bord : cumul ANNÉE scolaire (tous enfants
     * actifs confondus), dernière facture
     * publiée, menu de la semaine réelle en cours, résumé par enfant.
     * Les déclarations viennent de Psc_Planning::year_summary() (source de
     * vérité unique, un lot de requêtes).
     */
    protected static function dashboard_data($parent, $children, $year_summary, $invoices) {
        $year = $year_summary['year'];
        $days_count = $year['days'];
        $amount = $year['amount'];
        $children_summaries = array();

        foreach ($children as $child) {
            $cid = (int) $child->id;
            $child_days = isset($year['per_child'][$cid]) ? $year['per_child'][$cid]['days'] : 0;
            $child_amount = isset($year['per_child'][$cid]) ? $year['per_child'][$cid]['amount'] : 0.0;

            $diet_bits = array();
            if ((int) $child->sans_porc) $diet_bits[] = __('Sans porc', 'periscolaire-registration');
            if ((int) $child->vegan) $diet_bits[] = __('Sans viande', 'periscolaire-registration');
            $meta = Psc_School_Years::classe_for($child->id);
            if ($diet_bits) $meta .= ($meta !== '' ? ' · ' : '') . implode(', ', $diet_bits);
            if (!empty($child->food_allergy_signal)) {
                $meta .= ($meta !== '' ? ' · ' : '') . __('Allergies alimentaires', 'periscolaire-registration');
            }
            if ($meta === '') $meta = '—';

            $children_summaries[] = array(
                'name'    => trim($child->prenom . ' ' . $child->nom),
                'meta'    => $meta,
                'summary' => sprintf(
                    /* translators: 1: nombre de jours déclarés, 2: montant en euros. */
                    _n('%1$d jour déclaré · %2$s', '%1$d jours déclarés · %2$s', $child_days, 'periscolaire-registration'),
                    $child_days,
                    psc_format_euros($child_amount)
                ),
            );
        }

        $next_invoice = null;
        if ($invoices) {
            $next_invoice = array(
                'mois_label'   => Psc_Invoices::month_label($invoices[0]->mois),
                'status_label' => __('Disponible', 'periscolaire-registration'),
            );
        }

        $current_week = psc_week_start(current_time('Y-m-d'));

        return array(
            /* translators: %s: nom de famille */
            'title'          => trim((string) $parent->nom) !== '' ? sprintf(__('Famille %s', 'periscolaire-registration'), $parent->nom) : __('Bienvenue', 'periscolaire-registration'),
            /* translators: %d: nombre de jours */
            'days_label'     => sprintf(_n('%d jour', '%d jours', $days_count, 'periscolaire-registration'), $days_count),
            'amount_label'   => psc_format_euros($amount),
            'next_invoice'   => $next_invoice,
            'menu'           => Psc_Frontend_Menus::menu_days_for_week($current_week),
            'origine_viande' => Psc_Menus::meat_origin(Psc_Menus::get_by_week($current_week)),
            'menu_no_school' => !Psc_Frontend_Menus::week_has_school_day($current_week),
            'children'       => $children_summaries,
        );
    }

    /**
     * Prestations à venir, non verrouillées, déclarées pour chaque enfant —
     * sert à peupler la popin "Annulation prestations" du tableau de bord.
     * Les déclarations viennent de la carte de résolution (Psc_Planning::is_declared)
     * : un forfait journée (FORF) couvre GM+CANT+GS pour un prix unique et
     * indivisible — il est listé comme 3 prestations séparées pour la
     * lisibilité, mais les 3 pointent vers la même exception — en cocher
     * une seule annule le forfait en entier. Un enfant sans prestation
     * annulable n'apparaît pas dans le résultat.
     */
    protected static function absence_candidates($children, $declared) {
        $today  = current_time('Y-m-d');
        $svc_labels = psc_services();

        $out = array();
        foreach ($children as $child) {
            $dates = isset($declared[(int) $child->id]) ? $declared[(int) $child->id] : array();
            ksort($dates);
            $items = array();
            foreach ($dates as $date => $services_map) {
                if ($date < $today) continue;
                if (psc_is_locked($date)) continue;
                if (!Psc_School_Year::is_school_day($date)) continue;

                $day_label = psc_day_date_label($date);
                $forf = psc_forfait_code();
                if (!empty($services_map[$forf])) {
                    // Un forfait se lit comme les trois prestations qu'il couvre :
                    // la famille les voit détaillées, mais c'est bien le forfait
                    // entier qui sera annulé (cf. 'service' ci-dessous).
                    foreach (psc_unit_services() as $sub) {
                        $items[] = array(
                            'date'    => $date,
                            'service' => $forf, // valeur réellement annulée (FORF)
                            'label'   => $day_label . ' — ' . ($svc_labels[$sub]['label'] ?? $sub),
                        );
                    }
                    continue;
                }
                foreach (psc_allowed_services() as $svc) {
                    if ($svc === psc_forfait_code()) continue; // traité ci-dessus, détaillé en unités
                    if (empty($services_map[$svc])) continue;
                    $items[] = array(
                        'date'    => $date,
                        'service' => $svc,
                        'label'   => $day_label . ' — ' . ($svc_labels[$svc]['label'] ?? $svc),
                    );
                }
            }
            if ($items) {
                $out[$child->id] = array(
                    'name'  => trim($child->prenom . ' ' . $child->nom),
                    'items' => $items,
                );
            }
        }
        return $out;
    }

    /**
     * Un message d'erreur retourné après une soumission de demande ratée
     * (validation serveur, cf. Psc_Requests::handle_submit) doit
     * rouvrir le stepper sur l'étape concernée — sinon l'erreur affichée
     * ne correspond à aucun champ visible. Le rechargement complet de la
     * page (redirection) efface aussi tout ce que le parent avait saisi,
     * y compris le mode de paiement choisi : pour une erreur liée au
     * prélèvement, on rouvre donc le panneau SEPA plutôt que de retomber
     * sur "Chèque ou espèces" (qui masquerait le champ à corriger).
     */
    protected static function wizard_error_context($psc_msg) {
        $map = array(
            'coordonnees_incomplete'   => array('step' => 0, 'sepa' => false),
            'second_parent_bad_email'   => array('step' => 0, 'sepa' => false),
            'second_parent_bad_phone'   => array('step' => 0, 'sepa' => false),
            'second_parent_email_same'  => array('step' => 0, 'sepa' => false),
            'need_child'               => array('step' => 1, 'sepa' => false),
            'child_incomplete'         => array('step' => 1, 'sepa' => false),
            'child_bad_birthdate'      => array('step' => 1, 'sepa' => false),
            'sepa_reglement_required'  => array('step' => 2, 'sepa' => true),
            'sepa_missing'             => array('step' => 2, 'sepa' => true),
            'bad_iban'                 => array('step' => 2, 'sepa' => true),
            'bad_bic'                  => array('step' => 2, 'sepa' => true),
            'bad_code_postal'          => array('step' => 2, 'sepa' => true),
            'reglement_required'       => array('step' => 3, 'sepa' => false),
        );
        if (isset($map[$psc_msg])) {
            return array(
                'step'         => $map[$psc_msg]['step'],
                'payment_mode' => $map[$psc_msg]['sepa'] ? 'prelevement' : 'autre',
                'has_error'    => true,
            );
        }
        return array('step' => 0, 'payment_mode' => 'autre', 'has_error' => false);
    }

    /**
     * En-têtes interdisant toute conservation de la page.
     *
     * AUCUN intermédiaire ne doit conserver ces pages : le portail
     * authentifie un visiteur hors comptes WordPress (cookie psc_session)
     * et des URL portant des jetons (liens de connexion) traversent le
     * rendu invité. Un cache partagé — extension de cache WordPress, CDN,
     * proxy d'hébergeur — qui traiterait ce cookie comme un marqueur
     * anonyme pourrait servir le HTML d'une famille à une autre.
     * `no-store` interdit aussi la conservation par le navigateur (retour
     * arrière, instantanés de session) ; `private` interdit la mise en
     * cache partagée même si un cache ignorait no-store.
     *
     * Partagée avec l'écran intervenants (Psc_Sidscm). À appeler sur
     * `template_redirect`, avant tout octet de sortie ; sans effet si les
     * en-têtes sont déjà partis.
     */
    public static function send_private_headers() {
        if (headers_sent()) {
            return;
        }
        header('Cache-Control: no-store, no-cache, must-revalidate, private, max-age=0', true);
        header('Pragma: no-cache', true);
        header('Expires: Wed, 11 Jan 1984 05:00:00 GMT', true);
        nocache_headers();
    }

    /**
     * template_redirect : en-têtes privés sur toute page portant le
     * portail — vue connectée comme vue invité : le wizard public porte
     * aussi des acceptations (SEPA, règlement).
     */
    public static function portal_private_headers() {
        if (self::is_portal_page()) {
            self::send_private_headers();
        }
    }

    /** Rendus du portail déjà produits dans la requête, par contexte. */
    private static $rendered = array();

    /**
     * Shortcode [periscolaire_form].
     *
     * Le portail connecté est demandé deux fois par page : par do_shortcode
     * (the_content, priorité 11), puis par hide_page_chrome_when_connected()
     * (priorité 20), qui remplace la page par le seul portail. Le rendu est
     * donc mémorisé pour la requête : le second appel ne refait ni les
     * requêtes ni le gabarit. La clé couvre ce dont dépend le rendu
     * (famille, consultation par la mairie, paramètres d'URL).
     */
    public static function shortcode($atts) {
        // Filet de sécurité (shortcode rendu hors d'une page singulière,
        // ex. bloc de widget) : sans effet si template_redirect les a déjà
        // émis ou si la sortie a commencé.
        self::send_private_headers();

        $parent = Psc_Parents::current();
        $key = md5((string) wp_json_encode(array(
            $parent ? (int) $parent->id : 0,
            Psc_Parents::is_impersonated(),
            wp_unslash($_GET), // phpcs:ignore WordPress.Security.NonceVerification -- clé de cache, aucune action
        )));
        if (!isset(self::$rendered[$key])) {
            self::$rendered[$key] = self::render();
        }
        return self::$rendered[$key];
    }

    /**
     * Options du plugin lues en rendant le portail, chargées en UNE
     * requête au début du rendu. Les options jamais enregistrées (valeur
     * par défaut) ou non chargées d'office coûtaient sinon une requête
     * chacune ; WordPress mémorise aussi leur absence. Liste indicative :
     * une option oubliée ici est simplement lue comme avant.
     */
    const PORTAL_OPTIONS = array(
        'psc_session_epoch', 'psc_login_link_ttl_minutes', 'psc_email_confirmation_ttl_days',
        'psc_service_prices', 'psc_lock_hours', 'psc_impersonation_visible_famille',
        'psc_reinscription_debut', 'psc_reinscription_fin',
        'psc_doc_reglement_interieur_id', 'psc_doc_reglement_prelevement_id',
        'psc_billing_org_ics', 'psc_billing_org_name', 'psc_classe_progression',
        'psc_assurance_review_mode', 'psc_conversations_delai_heures',
        'psc_conversations_telephone_urgence', 'psc_form_page_id', 'psc_sidscm_page_id',
    );

    /** Charge les options de PORTAL_OPTIONS absentes des caches, en une requête. */
    public static function prime_portal_options() {
        if (function_exists('wp_prime_option_caches')) {
            wp_prime_option_caches(self::PORTAL_OPTIONS);
        }
    }

    /**
     * Carte des déclarations ([child_id][date][service]) d'enfants sur des
     * dates, reprise d'une carte déjà résolue : même résultat que
     * Psc_Planning::declared_map() sur ces enfants et ces dates, dont la
     * résolution ne dépend que du couple (enfant, date). Les dates absentes
     * de la carte (hors des mois de l'année résolue) sont résolues à part.
     */
    protected static function declared_subset(array $map, array $child_ids, array $dates) {
        $missing = array();
        foreach ($dates as $date) {
            foreach ($child_ids as $cid) {
                if (!isset($map[$cid][$date])) { $missing[] = $date; break; }
            }
        }
        if ($missing) {
            foreach (Psc_Planning::declared_map($child_ids, $missing) as $cid => $days) {
                foreach ($days as $date => $services) $map[$cid][$date] = $services;
            }
        }
        $out = array();
        foreach ($child_ids as $cid) {
            foreach ($dates as $date) {
                if (isset($map[$cid][$date])) $out[$cid][$date] = $map[$cid][$date];
            }
        }
        return $out;
    }

    private static function render() {
        ob_start();
        self::prime_portal_options();

        $psc_msg = psc_notice_code();
        $parent = Psc_Parents::current();

        if (!$parent) {
            $psc_guest_menu = Psc_Frontend_Menus::guest_menu_data();
            $psc_wizard = self::wizard_error_context($psc_msg);
            include PSC_PATH . 'templates/frontend-guest.php';
            return ob_get_clean();
        }

        // La ceinture de sécurité historique peut créer une année scolaire.
        // En consultation, le portail doit refléter l'état réel sans réparer
        // silencieusement la configuration lors d'un simple affichage.
        if (!Psc_Parents::is_impersonated()) {
            Psc_School_Year::ensure_default();
        }

        $all_children = self::children_of($parent->id);               // pour la section "Mes enfants"
        // Enfants inscrits cette année : « Mes enfants » et « Habilitations ».
        $psc_active_children = array_filter($all_children, function ($c) { return $c->statut === 'actif'; });
        $children     = self::children_of($parent->id, true);         // uniquement actifs → planning
        $services = psc_services();
        $invoices = Psc_Invoices::get_for_parent($parent->id);
        $invoice_versions = Psc_Invoices::sent_versions_for_parent($parent->id);

        // Année scolaire et mois affiché (navigation ← →, ?psc_mois=YYYY-MM).
        $psc_year = Psc_School_Year::active();
        $psc_months = Psc_School_Year::months();
        $psc_month_keys = wp_list_pluck($psc_months, 'key');
        $psc_month_key = Psc_School_Year::default_month();
        $requested_month = psc_get('psc_mois');
        if (psc_valid_month($requested_month) && in_array($requested_month, $psc_month_keys, true)) {
            $psc_month_key = $requested_month;
        }
        $psc_month_index = array_search($psc_month_key, $psc_month_keys, true);
        $psc_prev_month  = $psc_month_index > 0 ? $psc_month_keys[$psc_month_index - 1] : null;
        $psc_next_month  = $psc_month_index !== false && $psc_month_index < count($psc_month_keys) - 1 ? $psc_month_keys[$psc_month_index + 1] : null;
        $psc_month_label = '';
        foreach ($psc_months as $m) {
            if ($m['key'] === $psc_month_key) { $psc_month_label = $m['label']; break; }
        }

        // Année scolaire : récap fratrie + estimation (frise, cartes,
        // tableau de bord) — un seul lot de résolutions, dont la carte sert
        // aussi aux annulations possibles (popin du tableau de bord).
        $psc_year_resolution = Psc_Planning::year_summary_with_map($children);
        $psc_year_summary = $psc_year_resolution['summary'];

        $active_tab       = self::resolve_active_tab($psc_msg);
        $psc_portal_tabs  = self::portal_tabs_data();
        $psc_portal_menu  = Psc_Frontend_Menus::portal_menu_data();
        // Sous-navigation de l'onglet Messages : « Informations de la
        // mairie » (diffusions) ou « Mes échanges »
        // (conversations privées). Seulement pertinente onglet actif — une
        // valeur ailleurs dans l'URL ne doit ni ouvrir ni marquer la lecture
        // d'une conversation (cf. Psc_Conversations_Frontend::data_for_family).
        $psc_messages_vue = $active_tab === 'messages' && isset($_GET['psc_vue']) && $_GET['psc_vue'] === 'echanges' ? 'echanges' : 'informations';
        // Pour une vraie famille, ouvrir un message marque sa lecture ; en
        // consultation, data_for_family() conserve au contraire son état réel.
        $psc_messages_data = Psc_Messages_Frontend::data_for_family((int) $parent->id, $active_tab === 'messages' && $psc_messages_vue === 'informations');
        $psc_conversations_data = Psc_Conversations_Frontend::data_for_family((int) $parent->id, $psc_messages_vue === 'echanges');
        $psc_portal_tabs['messages']['badge'] = $psc_messages_data['unread'] + $psc_conversations_data['unread'];
        $psc_portal_dashboard = self::dashboard_data($parent, $children, $psc_year_summary, $invoices);
        $psc_portal_dashboard['urgent_message'] = Psc_Messages_Frontend::urgent_message($psc_messages_data['messages']);
        $psc_portal_dashboard['message_digest'] = $psc_messages_data['messages'];
        $psc_portal_dashboard['message_unread'] = $psc_messages_data['unread'];
        $psc_assurance_map = Psc_Assurances::map_for($all_children);

        // Uniquement les enfants actifs : un enfant sorti disparaît du
        // planning (cf. $children plus haut), la liste des personnes
        // autorisées le suit pour la même raison.
        $psc_pickup_map = array();
        foreach ($children as $child) {
            $psc_pickup_map[$child->id] = Psc_Pickup_Persons::for_child($child->id);
        }

        // Données propres aux écrans Planning : chaque variante exposée est
        // rendue dans le DOM — pas seulement l'onglet actif — car la
        // navigation d'onglets bascule l'affichage localement (portal.js)
        // SANS recharger la page. Seul le mois affiché est rendu, jamais
        // l'année entière.
        $child_ids = array_map(function ($c) { return (int) $c->id; }, $children);
        $psc_planning_data = array(
            'active_child' => 0,
            'patterns'     => array(),
            'cells'        => array('dates' => array(), 'cells' => array()),
        );
        if (!empty($psc_portal_tabs['cantine'])) {
            $month_dates = Psc_School_Year::school_days_in_month($psc_month_key);
            Psc_School_Calendar::preload_closed($month_dates);
            $psc_planning_data['month_dates'] = $month_dates;
            // Cases « explicites » de la variante 1 : une case cochée =
            // une ligne stockée (pattern ou exception), le forfait ne
            // couvrant que sa propre colonne.
            $psc_planning_data['explicit']    = Psc_Planning::month_explicit_map($child_ids, $psc_month_key);
        }

        // Écran Planning - 2 (rythme + exceptions). La section est rendue dans le DOM dès que la variante est exposée —
        // pas seulement quand l'onglet est actif : le clic sur « Planning - 2 »
        // du menu bascule localement (portal.js) SANS recharger la page, une
        // section rendue vide y afficherait « Aucun enfant… » alors que le
        // foyer en a. Même raisonnement que le bloc ci-dessus.
        if (!empty($psc_portal_tabs['cantine2']) && !empty($children)) {
            // Enfant affiché (onglets) : ?psc_child= ou le premier.
            $requested_child = psc_get_int('psc_child');
            foreach ($children as $c) {
                if ((int) $c->id === $requested_child) { $psc_planning_data['active_child'] = $requested_child; break; }
            }
            if (!$psc_planning_data['active_child'] && $children) {
                $psc_planning_data['active_child'] = (int) $children[0]->id;
            }

            $psc_planning_data['patterns'] = Psc_Planning::load_patterns(array_map(function ($c) { return (int) $c->id; }, $children));
            $psc_planning_data['cells'] = $psc_planning_data['active_child']
                ? Psc_Planning::month_state($psc_planning_data['active_child'], $psc_month_key)
                : array('dates' => array(), 'cells' => array());
        }

        // Popin « Annulation prestations » du tableau de bord : les
        // déclarations à venir (non verrouillées) sur le reste de l'année,
        // quelle que soit la variante de planning exposée.
        $psc_portal_absence_days = ($children && $psc_year) ? self::absence_candidates(
            $children,
            self::declared_subset(
                $psc_year_resolution['map'],
                $child_ids,
                Psc_School_Year::school_days(current_time('Y-m-d'), $psc_year->date_end)
            )
        ) : array();

        $psc_portal_reinscription = null;
        if (isset($psc_portal_tabs['reinscription'])) {
            $psc_portal_reinscription = array(
                'target_year' => Psc_Frontend_Reinscription::reinscription_target_year(),
                'children'    => array_map(function ($child) {
                    return array(
                        'id'              => $child->id,
                        'name'            => trim($child->prenom . ' ' . $child->nom),
                        'classe_actuelle' => Psc_School_Years::classe_for($child->id),
                        'classe_proposee' => Psc_School_Years::classe_reinscription($child->id), // null|code classe|'sortie'
                    );
                }, $children),
            );
        }

        $psc_family_impersonations = null;
        if ((bool) get_option('psc_impersonation_visible_famille', 1)) {
            $psc_family_impersonations = Psc_Impersonation::history_for_family((int) $parent->id);
        }
        $psc_impersonation = Psc_Impersonation::active();
        include PSC_PATH . 'templates/frontend-portal.php';
        return ob_get_clean();
    }
}
