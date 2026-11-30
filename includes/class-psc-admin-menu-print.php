<?php
if (!defined('ABSPATH')) exit;

/**
 * Onglet « Imprimer » de la page « Menus » : les menus enregistrés d'une
 * période, un par page au format A4 paysage, puis l'impression du
 * navigateur. Lecture seule : rien n'est enregistré ni envoyé.
 */
class Psc_Admin_Menu_Print {

    /** Nombre maximal de semaines d'une période (une année). */
    const MAX_SEMAINES = 53;

    public static function init() {
        add_filter('admin_body_class', array(__CLASS__, 'body_class'));
    }

    /** Vrai sur l'onglet « Imprimer » de la page « Menus ». */
    public static function is_tab() {
        return isset($_GET['page'], $_GET['tab'])
            && sanitize_key(wp_unslash($_GET['page'])) === 'psc_menus'
            && sanitize_key(wp_unslash($_GET['tab'])) === 'imprimer';
    }

    /** Classe du <body> qui porte les règles d'impression (cf. assets/css/admin.css). */
    public static function body_class($classes) {
        return self::is_tab() ? $classes . ' psc-menus-imprimer ' : $classes;
    }

    /** Feuille de style de page et script, chargés sur cet onglet seulement. */
    public static function assets() {
        // @page vaut pour tout le document : hors de admin.css, pour ne pas
        // imposer le paysage aux autres écrans du plugin.
        wp_add_inline_style('psc-admin', '@page { size: A4 landscape; margin: 10mm; }');
        wp_enqueue_script('psc-menu-print', PSC_URL . 'assets/js/menu-print.js', array(), PSC_VERSION, true);
    }

    /**
     * Période demandée. Sans demande, les quatre semaines à partir de la
     * prochaine semaine de cantine.
     *
     * @return array array('debut' => Y-m-d, 'fin' => Y-m-d, 'demandee' => bool, 'erreur' => code ou '')
     */
    public static function periode() {
        $debut = isset($_GET['debut']) ? psc_valid_date(sanitize_text_field(wp_unslash($_GET['debut']))) : false;
        $fin   = isset($_GET['fin']) ? psc_valid_date(sanitize_text_field(wp_unslash($_GET['fin']))) : false;
        $demandee = isset($_GET['debut']) || isset($_GET['fin']);

        if (!$demandee) {
            $debut = psc_next_open_week(current_time('Y-m-d'));
            if (!$debut) $debut = psc_week_start(current_time('Y-m-d'));
            $fin = gmdate('Y-m-d', strtotime($debut . ' +25 days'));
            return array('debut' => $debut, 'fin' => $fin, 'demandee' => false, 'erreur' => '');
        }

        $erreur = '';
        if (!$debut || !$fin) {
            $erreur = 'dates';
        } elseif ($fin < $debut) {
            $erreur = 'ordre';
        } elseif ((strtotime(psc_week_start($fin)) - strtotime(psc_week_start($debut))) / WEEK_IN_SECONDS >= self::MAX_SEMAINES) {
            $erreur = 'longueur';
        }
        return array('debut' => $debut ? $debut : '', 'fin' => $fin ? $fin : '', 'demandee' => true, 'erreur' => $erreur);
    }

    public static function erreurs() {
        return array(
            'dates'    => __('Indiquez une date de début et une date de fin.', 'periscolaire-registration'),
            'ordre'    => __('La date de fin est antérieure à la date de début.', 'periscolaire-registration'),
            'longueur' => __('La période est trop longue : choisissez au plus une année.', 'periscolaire-registration'),
        );
    }

    /**
     * Semaines de la période (toute semaine entamée compte), réparties
     * entre celles qui s'impriment et celles qui n'ont rien à imprimer.
     *
     * @return array array(
     *     'pages'     => array(lundi => array('label', 'jours' => array(jour => array('label', 'ouvert', 'dish', 'types')), 'origine')),
     *     'sans_menu' => lundis ouverts sans menu enregistré,
     *     'fermees'   => lundis sans jour de cantine)
     */
    public static function semaines($debut, $fin) {
        $out    = array('pages' => array(), 'sans_menu' => array(), 'fermees' => array());
        $monday = psc_week_start($debut);
        $jours  = Psc_Menus::jour_labels();
        for ($i = 0; $monday && $monday <= $fin && $i < self::MAX_SEMAINES; $i++) {
            $open = psc_open_days($monday);
            $menu = Psc_Menus::get_by_week($monday);
            $cols = array();
            $rempli = false;
            foreach (psc_service_jour_offsets() as $jour => $offset) {
                if (!isset($jours[$jour])) continue;
                $date = gmdate('Y-m-d', strtotime($monday . " +{$offset} days"));
                $dish = ($menu && isset($open[$jour]) && isset($menu->{$jour})) ? trim((string) $menu->{$jour}) : '';
                if ($dish !== '') $rempli = true;
                $cols[$jour] = array(
                    'label'  => $jours[$jour] . ' ' . date_i18n('j F', strtotime($date)),
                    'ouvert' => isset($open[$jour]),
                    'dish'   => $dish,
                    'types'  => ($menu && isset($menu->{$jour . '_types'})) ? (string) $menu->{$jour . '_types'} : '',
                );
            }
            if (!$open) {
                $out['fermees'][] = $monday;
            } elseif (!$rempli) {
                $out['sans_menu'][] = $monday;
            } else {
                $out['pages'][$monday] = array(
                    'label'   => Psc_Frontend_Menus::week_range_label($monday),
                    'jours'   => $cols,
                    'origine' => Psc_Menus::meat_origin($menu),
                );
            }
            $monday = gmdate('Y-m-d', strtotime($monday . ' +7 days'));
        }
        return $out;
    }

    /**
     * Rendu de l'onglet (cf. Psc_Admin_Cantine::page_menus(), qui fournit
     * le wrap, le titre, la barre d'onglets et le contrôle du droit).
     */
    public static function render_tab() {
        $periode  = self::periode();
        $erreurs  = self::erreurs();
        $semaines = ($periode['demandee'] && $periode['erreur'] === '')
            ? self::semaines($periode['debut'], $periode['fin'])
            : null;
        // L'impression ne part d'elle-même qu'à la demande explicite du
        // formulaire, pas sur un simple lien vers la période.
        $auto = $semaines && $semaines['pages'] && !empty($_GET['imprimer']);

        include PSC_PATH . 'templates/admin-menu-print.php';
    }
}
