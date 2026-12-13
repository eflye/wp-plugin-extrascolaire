<?php
if (!defined('ABSPATH')) exit;

/**
 * Bascule « Espace familles / Espace intervenants » (INT-13).
 *
 * Un seul gabarit partiel (templates/partials/espaces-switch.php), rendu :
 * - aux visiteurs de la page famille : dans l'emplacement du thème
 *   (action montgeroult_espaces_switch, gabarit « Espace Familles »), ou à
 *   défaut en haut du contenu du plugin (frontend-guest.php) ;
 * - aux familles connectées : en haut à droite de la colonne du portail,
 *   sans sur-titre ni filet ;
 * - sur l'écran de code des intervenants.
 *
 * L'espace courant n'est pas un lien (aria-current) ; l'autre l'est, et
 * n'apparaît que si sa page existe : Psc_Mailer::form_page_url() et
 * Psc_Sidscm::page_url() retombent sur l'accueil du site quand aucune page
 * ne porte le shortcode, et un lien vers l'accueil n'est pas un espace.
 */
class Psc_Espaces {

    /** Emplacement déclenché par le thème du site (page-espace-familles.php). */
    const THEME_SLOT = 'montgeroult_espaces_switch';

    /** Bascule déjà rendue dans la requête : le repli du plugin s'abstient. */
    private static $rendered = false;

    public static function init() {
        add_action(self::THEME_SLOT, array(__CLASS__, 'theme_slot'));
    }

    /**
     * Emplacement du thème, au-dessus du contenu de la page : bandeau
     * visiteur de la page famille. Connectée, la famille voit la bascule
     * dans la colonne du portail, qui prend toute la page.
     */
    public static function theme_slot() {
        if (!Psc_Frontend::is_portal_page() || Psc_Parents::current()) return;
        if (self::is_sidscm_page()) return;
        self::render_once('familles', true);
    }

    /** Rendu unique dans la requête : emplacement du thème, sinon repli du plugin. */
    public static function render_once($current, $masthead = true) {
        if (self::$rendered) return;
        self::render($current, $masthead);
    }

    /**
     * @param string $current  'familles' ou 'intervenants' : l'espace affiché.
     * @param bool   $masthead Bandeau complet (sur-titre « Service
     *                         périscolaire » et filet à losange) ; sinon la
     *                         seule navigation, alignée à droite (portail).
     */
    public static function render($current, $masthead = true) {
        $current = $current === 'intervenants' ? 'intervenants' : 'familles';
        $links = self::links();
        $other = $current === 'familles' ? 'intervenants' : 'familles';
        if (!$masthead && $links[$other] === '') return;
        self::$rendered = true;
        $psc_espace_courant = $current;
        $psc_espaces_liens = $links;
        $psc_espaces_bandeau = (bool) $masthead;
        include PSC_PATH . 'templates/partials/espaces-switch.php';
    }

    /**
     * URL de chaque espace, ou '' quand sa page n'existe pas ou qu'il
     * s'agit de la page affichée (une page portant les deux shortcodes).
     *
     * @return array{familles: string, intervenants: string}
     */
    public static function links() {
        $here = (int) get_queried_object_id();
        $familles = (int) psc_shortcode_page_id('periscolaire_form', 'psc_form_page_id');
        $intervenants = (int) Psc_Sidscm::page_id();
        return array(
            'familles'     => ($familles && $familles !== $here) ? (string) Psc_Mailer::form_page_url() : '',
            'intervenants' => ($intervenants && $intervenants !== $here) ? (string) Psc_Sidscm::page_url() : '',
        );
    }

    /** La page affichée est-elle l'écran des intervenants ? */
    protected static function is_sidscm_page() {
        if (!is_singular()) return false;
        $post = get_post();
        if (!$post) return false;
        return has_shortcode($post->post_content, 'periscolaire_sidscm') || (int) Psc_Sidscm::page_id() === (int) $post->ID;
    }
}
