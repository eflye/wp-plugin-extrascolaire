<?php
if (!defined('ABSPATH')) exit;

/**
 * Socle commun des écrans d'administration : contrôle d'accès et
 * redirections.
 *
 * Psc_Admin réunissait quatre-vingt-deux méthodes couvrant dix domaines
 * métier. Chacun a désormais sa classe ; celle-ci ne porte que ce qu'ils
 * partagent réellement.
 */
abstract class Psc_Admin_Base {

    /**
     * Contrôle d'accès + nonce, appliqué en tête de chaque action.
     * Le nonce seul ne suffit pas (il prouve l'intention, pas le droit) ;
     * la capacité seule ne suffit pas non plus (elle n'empêche pas le CSRF).
     * La capacité vient de la table explicite psc_capability_map() : une
     * action qui n'y figure pas est refusée à tous (do_not_allow).
     *
     * $nonce_suffix sert aux liens signés par objet (« psc_download_invoice_12 ») :
     * la capacité reste celle de $action, le nonce vérifié est
     * $action . $nonce_suffix. Publique pour les classes métier qui reçoivent
     * aussi des actions d'administration (Psc_Requests, Psc_Impersonation).
     */
    public static function guard($action, $nonce_suffix = '') {
        $required = psc_required_capability($action);
        if (!current_user_can($required)) {
            wp_die(esc_html__('Vous n\'avez pas les droits nécessaires.', 'periscolaire-registration'), '', array('response' => 403));
        }
        check_admin_referer($action . $nonce_suffix);
    }

    /**
     * Variante AJAX de guard() : même table de capacités, refus en JSON
     * (403, code « forbidden ») et nonce lu dans le champ « nonce ».
     */
    public static function guard_ajax($action) {
        if (!current_user_can(psc_required_capability($action))) {
            wp_send_json_error(array('code' => 'forbidden'), 403);
        }
        check_ajax_referer($action, 'nonce');
    }

    /**
     * Fichier déposé dans le champ $field (une seule pièce) : l'entrée de
     * $_FILES si le dépôt a abouti, sinon 'manquant', 'taille' (limite du
     * serveur ou du formulaire) ou 'erreur'.
     *
     * @return array|string
     */
    protected static function uploaded_file($field) {
        $file = isset($_FILES[$field]) && is_array($_FILES[$field]) ? $_FILES[$field] : null;
        if (!$file || !isset($file['tmp_name'], $file['name'], $file['error']) || is_array($file['tmp_name'])
            || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            return 'manquant';
        }
        if (in_array((int) $file['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)) {
            return 'taille';
        }
        if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return 'erreur';
        }
        return $file;
    }

    /**
     * Retour à un écran du plugin avec un code de notice (psc_msg). Ne revient pas.
     *
     * $lead : paramètres placés entre page et psc_msg (identifiant de l'objet
     * affiché), $extra : paramètres placés après. L'ordre des paramètres de
     * l'URL de retour reste ainsi celui des redirections écrites à la main
     * avant leur factorisation (RED-12).
     */
    public static function redirect($page, $msg, $extra = array(), $lead = array()) {
        wp_safe_redirect(add_query_arg(
            array_merge(array('page' => $page), $lead, array('psc_msg' => $msg), $extra),
            admin_url('admin.php')
        ));
        exit;
    }
}
