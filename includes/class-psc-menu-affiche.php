<?php
if (!defined('ABSPATH')) exit;

/**
 * Affiche A4 paysage du menu de cantine d'une semaine : une grille
 * catégories × jours de cantine ouverts, servie comme page HTML autonome
 * (ni thème, ni barre d'administration) depuis le backoffice.
 *
 * Cette classe prépare les données (data(), semaines()) et porte la route
 * protégée (admin-post.php?action=psc_menu_affiche) ; le rendu appartient
 * au gabarit templates/affiche-menu.php, qui ne lit que $affiches.
 * Lecture seule : rien n'est enregistré ni envoyé.
 */
class Psc_Menu_Affiche extends Psc_Admin_Base {

    /** Nombre maximal de semaines d'une période (une année). */
    const MAX_SEMAINES = 53;

    public static function init() {
        add_action('admin_post_psc_menu_affiche', array(__CLASS__, 'handle'));
    }

    /**
     * Titre de l'affiche, sans année : « Semaine du 12 au 16 octobre », ou
     * « Semaine du 29 septembre au 3 octobre » à cheval sur deux mois.
     *
     * @param array $dates Dates Y-m-d de la semaine civile ; seules la
     *                     première (lundi) et la dernière (vendredi) comptent.
     * @return string Chaîne vide si une des deux dates est invalide.
     */
    public static function titre_semaine(array $dates) {
        $debut = psc_valid_date(reset($dates));
        $fin   = psc_valid_date(end($dates));
        if (!$debut || !$fin) return '';

        $jour_debut = date_i18n('j', strtotime($debut));
        $jour_fin   = date_i18n('j', strtotime($fin));
        $mois_fin   = date_i18n('F', strtotime($fin));
        if (substr($debut, 0, 7) === substr($fin, 0, 7)) {
            /* translators: 1: jour du mois du lundi, 2: jour du mois du vendredi, 3: nom du mois. Exemple : « Semaine du 12 au 16 octobre ». */
            return sprintf(__('Semaine du %1$s au %2$s %3$s', 'periscolaire-registration'), $jour_debut, $jour_fin, $mois_fin);
        }
        /* translators: 1: jour du mois du lundi, 2: nom du mois du lundi, 3: jour du mois du vendredi, 4: nom du mois du vendredi. Exemple : « Semaine du 29 septembre au 3 octobre ». */
        return sprintf(__('Semaine du %1$s %2$s au %3$s %4$s', 'periscolaire-registration'), $jour_debut, date_i18n('F', strtotime($debut)), $jour_fin, $mois_fin);
    }

    /**
     * Données de l'affiche d'une semaine : contrat du gabarit
     * templates/affiche-menu.php.
     *
     * @param string $monday Date Y-m-d de la semaine (ramenée à son lundi).
     * @return array|null null s'il n'y a rien à afficher (pas de menu,
     *     semaine sans jour de cantine, aucun plat sur les jours ouverts),
     *     sinon array(
     *       'semaine'     => lundi Y-m-d,
     *       'titre'       => cf. titre_semaine(),
     *       'jours'       => array(jour => libellé), jours de cantine ouverts seulement,
     *       'categories'  => array(type => libellé), sans les catégories vides toute la semaine,
     *       'cases'       => array(type => array(jour => array(
     *                            'plats' => array(array('nom' => string, 'labels' => array('bio'|'label_rouge'))),
     *                            'vide'  => '' | 'plat_complet' | 'tiret'))),
     *       'bio'         => bool, au moins un plat bio,
     *       'label_rouge' => bool, au moins un plat Label Rouge)
     */
    public static function data($monday) {
        $monday = psc_week_start($monday);
        if (!$monday) return null;
        $open = psc_open_days($monday);
        $menu = $open ? Psc_Menus::get_by_week($monday) : null;
        if (!$menu) return null;

        $jours = array();
        foreach (Psc_Menus::jour_labels() as $jour => $label) {
            if (isset($open[$jour])) $jours[$jour] = $label;
        }

        // Plats de chaque jour ouvert, rangés par type (répartis dans
        // l'ordre du service quand le menu n'a pas de types fiables).
        $plats    = array();
        $complets = array();
        $present  = array('bio' => false, 'label_rouge' => false);
        $rempli   = false;
        foreach ($jours as $jour => $label) {
            $par_type = Psc_Menus::par_type(
                isset($menu->{$jour}) ? (string) $menu->{$jour} : '',
                isset($menu->{$jour . '_types'}) ? (string) $menu->{$jour . '_types'} : ''
            );
            $complets[$jour] = false;
            foreach ($par_type as $type => $texte) {
                $plats[$type][$jour] = array();
                foreach (Psc_Menus::parse_menu_lines((string) $texte) as $plat) {
                    $plats[$type][$jour][] = array('nom' => $plat['name'], 'labels' => $plat['label'] ? array($plat['label']) : array());
                    if ($type === 'plat' && self::contient_plat_complet($plat['name'])) $complets[$jour] = true;
                }
            }
            // Le fournisseur écrit parfois « Plat complet » à la place de
            // l'accompagnement : ce n'est pas un plat, c'est la mention.
            if (count($plats['accompagnement'][$jour]) === 1 && self::est_mention_plat_complet($plats['accompagnement'][$jour][0]['nom'])) {
                $plats['accompagnement'][$jour] = array();
                $complets[$jour] = true;
            }
            foreach ($plats as $par_jour) {
                foreach ($par_jour[$jour] as $plat) {
                    $rempli = true;
                    foreach ($plat['labels'] as $label_qualite) $present[$label_qualite] = true;
                }
            }
        }
        if (!$rempli) return null;

        $categories = array();
        $cases      = array();
        foreach (Psc_Menus::type_labels() as $type => $label) {
            $ligne  = array();
            $garder = false;
            foreach ($jours as $jour => $jour_label) {
                $liste = isset($plats[$type][$jour]) ? $plats[$type][$jour] : array();
                $vide  = '';
                if (!$liste) $vide = ($type === 'accompagnement' && $complets[$jour]) ? 'plat_complet' : 'tiret';
                if ($vide !== 'tiret') $garder = true;
                $ligne[$jour] = array('plats' => $liste, 'vide' => $vide);
            }
            // Une catégorie dont toutes les cases seraient des tirets n'est pas affichée.
            if (!$garder) continue;
            $categories[$type] = $label;
            $cases[$type]      = $ligne;
        }

        return array(
            'semaine'     => $monday,
            'titre'       => self::titre_semaine(array($monday, gmdate('Y-m-d', strtotime($monday . ' +4 days')))),
            'jours'       => $jours,
            'categories'  => $categories,
            'cases'       => $cases,
            'bio'         => $present['bio'],
            'label_rouge' => $present['label_rouge'],
        );
    }

    /** Vrai si le libellé d'un plat le déclare complet : « Lasagnes (plat complet) ». */
    private static function contient_plat_complet($nom) {
        return mb_stripos((string) $nom, 'plat complet') !== false;
    }

    /** Vrai si le libellé n'est que la mention « Plat complet » (ponctuation et casse ignorées). */
    private static function est_mention_plat_complet($nom) {
        return preg_match('/^[\s.()\-–—]*plat\s+complet[\s.()\-–—]*$/iu', (string) $nom) === 1;
    }

    /**
     * Code d'erreur d'une période, ou chaîne vide si elle est valable
     * (libellés : erreurs()).
     *
     * @param string|false $debut Date Y-m-d validée, ou false.
     * @param string|false $fin   Date Y-m-d validée, ou false.
     * @return string '' | 'dates' | 'ordre' | 'longueur'
     */
    public static function erreur_periode($debut, $fin) {
        if (!$debut || !$fin || !psc_valid_date($debut) || !psc_valid_date($fin)) return 'dates';
        if ($fin < $debut) return 'ordre';
        if ((strtotime(psc_week_start($fin)) - strtotime(psc_week_start($debut))) / WEEK_IN_SECONDS >= self::MAX_SEMAINES) return 'longueur';
        return '';
    }

    public static function erreurs() {
        return array(
            'dates'    => __('Indiquez une date de début et une date de fin.', 'periscolaire-registration'),
            'ordre'    => __('La date de fin est antérieure à la date de début.', 'periscolaire-registration'),
            'longueur' => __('La période est trop longue : choisissez au plus une année.', 'periscolaire-registration'),
        );
    }

    /**
     * Semaines de la période (toute semaine entamée compte, au plus
     * MAX_SEMAINES), réparties entre celles qui ont une affiche et celles
     * qui n'ont rien à imprimer.
     *
     * @return array array(
     *     'pages'     => array(lundi => données de l'affiche, cf. data()),
     *     'sans_menu' => lundis des semaines ouvertes sans menu (ou sans aucun plat),
     *     'fermees'   => lundis des semaines sans jour de cantine)
     */
    public static function semaines($debut, $fin) {
        $out    = array('pages' => array(), 'sans_menu' => array(), 'fermees' => array());
        $fin    = psc_valid_date($fin);
        $monday = $fin ? psc_week_start($debut) : false;
        for ($i = 0; $monday && $monday <= $fin && $i < self::MAX_SEMAINES; $i++) {
            if (!psc_open_days($monday)) {
                $out['fermees'][] = $monday;
            } else {
                $data = self::data($monday);
                if ($data) $out['pages'][$monday] = $data;
                else $out['sans_menu'][] = $monday;
            }
            $monday = gmdate('Y-m-d', strtotime($monday . ' +7 days'));
        }
        return $out;
    }

    /**
     * Adresse de l'affiche, avec son nonce. Comme toute adresse rendue par
     * wp_nonce_url(), elle est déjà échappée pour un attribut HTML.
     *
     * @param array $args Soit array('semaine' => Y-m-d), soit
     *                    array('debut' => Y-m-d, 'fin' => Y-m-d).
     * @return string
     */
    public static function url(array $args) {
        $query = array('action' => 'psc_menu_affiche');
        foreach (array('semaine', 'debut', 'fin') as $key) {
            if (isset($args[$key]) && is_scalar($args[$key])) $query[$key] = rawurlencode((string) $args[$key]);
        }
        return wp_nonce_url(add_query_arg($query, admin_url('admin-post.php')), 'psc_menu_affiche');
    }

    /**
     * Sert la ou les affiches (GET) : ?semaine=Y-m-d pour une semaine,
     * ?debut=Y-m-d&fin=Y-m-d pour une affiche par semaine imprimable de la
     * période. Capacité et nonce contrôlés par guard() avant toute lecture.
     */
    public static function handle() {
        self::guard('psc_menu_affiche');

        $date = function ($key) {
            return isset($_GET[$key]) ? psc_valid_date(sanitize_text_field(wp_unslash($_GET[$key]))) : false;
        };

        if (isset($_GET['semaine'])) {
            $semaine = $date('semaine');
            if (!$semaine) {
                wp_die(esc_html__('Semaine invalide : indiquez une date au format AAAA-MM-JJ.', 'periscolaire-registration'), '', array('response' => 400));
            }
            $data     = self::data($semaine);
            $affiches = $data ? array($data) : array();
            $aucune   = __('Aucune affiche à imprimer pour cette semaine : son menu n’est pas enregistré, ou la cantine est fermée.', 'periscolaire-registration');
        } else {
            $debut  = $date('debut');
            $fin    = $date('fin');
            $erreur = self::erreur_periode($debut, $fin);
            if ($erreur !== '') {
                $erreurs = self::erreurs();
                wp_die(esc_html($erreurs[$erreur]), '', array('response' => 400));
            }
            $semaines = self::semaines($debut, $fin);
            $affiches = array_values($semaines['pages']);
            $aucune   = __('Aucune affiche à imprimer sur cette période : aucun menu n’y est enregistré.', 'periscolaire-registration');
        }
        if (!$affiches) {
            wp_die(esc_html($aucune), '', array('response' => 404));
        }

        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        include PSC_PATH . 'templates/affiche-menu.php';
        exit;
    }
}
