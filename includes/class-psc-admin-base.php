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
     */
    protected static function guard($nonce_action) {
        $required = psc_required_capability($nonce_action);
        if (!current_user_can($required)) {
            wp_die(esc_html__('Vous n\'avez pas les droits nécessaires.', 'periscolaire-registration'), '', array('response' => 403));
        }
        check_admin_referer($nonce_action);
    }

    public static function redirect_public($page, $msg) {
        self::redirect($page, $msg);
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

    protected static function redirect($page, $msg, $extra = array()) {
        wp_safe_redirect(add_query_arg(
            array_merge(array('page' => $page, 'psc_msg' => $msg), $extra),
            admin_url('admin.php')
        ));
        exit;
    }
}
