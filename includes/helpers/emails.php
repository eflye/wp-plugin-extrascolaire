<?php
/**
 * Destinataires et émetteur des e-mails envoyés aux familles.
 *
 * Critère d'appartenance : décide à qui un e-mail du plugin s'adresse ou
 * au nom de qui il part, sans composer ni envoyer l'e-mail lui-même.
 */

if (!defined('ABSPATH')) exit;

/**
 * Types d'envoi qui vont aussi au second parent (COM-09, décision du
 * 12/12/2026) : messages de la mairie (toutes catégories), avis de
 * fermeture (jour, prestation, cantine d'une classe, forfait journée
 * incomplet) et notifications d'échange. Factures et menus restent au
 * seul titulaire.
 *
 * @return string[]
 */
function psc_family_email_types_both_parents() {
    return array('diffusion', 'fermeture', 'echange');
}

/**
 * Adresses d'un foyer pour un type d'envoi : le titulaire, puis le second
 * parent quand le type le prévoit (psc_family_email_types_both_parents()).
 * Seules les adresses valides sont rendues, sans doublon : un foyer sans
 * adresse valide rend un tableau vide.
 *
 * @param object|array $family Ligne de psc_parents (email, second_parent_email).
 * @param string       $type   'diffusion' | 'fermeture' | 'echange' | 'facture' | 'menu'…
 * @return string[]
 */
function psc_family_emails($family, $type) {
    $family = (object) $family;
    $candidates = array(isset($family->email) ? (string) $family->email : '');
    if (in_array($type, psc_family_email_types_both_parents(), true) && isset($family->second_parent_email)) {
        $candidates[] = (string) $family->second_parent_email;
    }
    $emails = array();
    foreach ($candidates as $email) {
        $email = trim($email);
        if ($email === '' || !is_email($email) || isset($emails[strtolower($email)])) continue;
        $emails[strtolower($email)] = $email;
    }
    return array_values($emails);
}
