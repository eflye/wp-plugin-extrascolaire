<?php
if (!defined('ABSPATH')) exit;

/**
 * Onglet « Imprimer » de la page « Menus » : choix d'une période, bilan des
 * semaines imprimables, puis ouverture des affiches A4 paysage dans un
 * nouvel onglet (cf. Psc_Menu_Affiche, qui prépare les données et sert la
 * page). Lecture seule : rien n'est enregistré ni envoyé.
 */
class Psc_Admin_Menu_Print {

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

        return array(
            'debut'    => $debut ? $debut : '',
            'fin'      => $fin ? $fin : '',
            'demandee' => true,
            'erreur'   => Psc_Menu_Affiche::erreur_periode($debut, $fin),
        );
    }

    /**
     * Rendu de l'onglet (cf. Psc_Admin_Cantine::page_menus(), qui fournit
     * le wrap, le titre, la barre d'onglets et le contrôle du droit).
     */
    public static function render_tab() {
        $periode  = self::periode();
        $erreurs  = Psc_Menu_Affiche::erreurs();
        $semaines = ($periode['demandee'] && $periode['erreur'] === '')
            ? Psc_Menu_Affiche::semaines($periode['debut'], $periode['fin'])
            : null;

        include PSC_PATH . 'templates/admin-menu-print.php';
    }
}
