<?php
/**
 * Réglages : plafonds, destinataires, options d'exploitation.
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Nombre maximum de jours qu'une plage de dates peut couvrir (fermeture de
 * jours, calcul des jours d'école d'une année). Garde-fou contre une saisie
 * erronée qui générerait des millions d'itérations.
 */
function psc_max_school_days() {
    return (int) apply_filters('psc_max_school_days', 400);
}

/**
 * Nombre maximum d'enfants qu'un même compte parent peut créer.
 * Empêche qu'un compte compromis ou un script ne remplisse la table.
 */
function psc_max_children_per_user() {
    return apply_filters('psc_max_children_per_user', 10);
}

/**
 * Nombre maximum de personnes autorisées à récupérer un même enfant
 * (liste courante, actives). Même esprit que psc_max_children_per_user().
 */
function psc_max_pickup_persons_per_child() {
    return apply_filters('psc_max_pickup_persons_per_child', 8);
}

/**
 * Nom du créancier imprimé sur les factures et le mandat SEPA, affiché
 * aux familles et transmis dans le fichier pain.008 : le réglage s'il
 * est renseigné, sinon le nom du site.
 */
function psc_billing_org_name() {
    $name = trim((string) get_option('psc_billing_org_name', ''));
    return $name !== '' ? $name : (string) get_bloginfo('name');
}

/**
 * Suggestions de lien avec l'enfant pour la liste déroulante (<datalist>)
 * du champ "lien" — champ libre malgré tout : psc_pickup_lien_options()
 * n'est qu'une aide à la saisie, jamais une validation côté serveur.
 */
function psc_pickup_lien_suggestions() {
    return array(
        __('Grand-parent', 'periscolaire-registration'),
        __('Frère / Sœur', 'periscolaire-registration'),
        __('Oncle / Tante', 'periscolaire-registration'),
        __('Voisin(e)', 'periscolaire-registration'),
        __('Nounou / Assistant(e) maternel(le)', 'periscolaire-registration'),
        __('Ami(e) de la famille', 'periscolaire-registration'),
        __('Autre', 'periscolaire-registration'),
    );
}

function psc_notify_mairie_enabled() {
    return (bool) get_option('psc_notify_mairie', 0);
}

/**
 * La mairie reçoit-elle son exemplaire d'un envoi général aux familles ?
 * Un seul exemplaire par envoi, à psc_mairie_email(), jamais une copie par
 * famille (Réglages › Notifications).
 *
 * @param string $envoi 'menu' (menu de la semaine) | 'messages' (messages aux familles).
 */
function psc_copie_mairie_enabled($envoi) {
    $options = array('menu' => 'psc_copie_mairie_menu', 'messages' => 'psc_copie_mairie_messages');
    return isset($options[$envoi]) && (bool) get_option($options[$envoi], 0);
}

/**
 * Auto-validation des demandes d'inscription : dès que la famille
 * confirme son adresse e-mail, elle accède directement à son espace,
 * sans relecture de la mairie. Désactivé par défaut — la modération
 * manuelle (Périscolaire > Demandes) reste le comportement standard.
 */
function psc_auto_approve_requests_enabled() {
    return (bool) apply_filters('psc_auto_approve_requests', get_option('psc_auto_approve_requests', 0));
}

function psc_mairie_email() {
    $mail = get_option('psc_mairie_email', '');
    if (!$mail || !is_email($mail)) {
        $mail = get_option('admin_email');
    }
    return $mail;
}

/** Destinataire des notifications d'échange famille → mairie (Réglages > Notifications des échanges familles). */
function psc_conversations_email() {
    $mail = get_option('psc_conversations_email', '');
    if (!$mail || !is_email($mail)) {
        $mail = get_option('admin_email');
    }
    return $mail;
}

/**
 * Le texte des messages figure-t-il dans les e-mails de notification des
 * échanges (famille et mairie) ? Désactivé par défaut (RGPD-12, protection
 * des données dès la conception) : une copie dans une messagerie échappe aux
 * purges et à l'effacement. La mairie peut l'activer (Réglages › Notifications).
 */
function psc_conversations_contenu_email() {
    return (bool) get_option('psc_conversations_contenu_email', 0);
}

/** Délai de réponse annoncé aux familles sur l'écran « Mes échanges » (Réglages > Notifications des échanges familles). */
function psc_conversations_delai_heures() {
    return max(1, (int) get_option('psc_conversations_delai_heures', 48));
}

/** Téléphone d'urgence affiché à côté du délai de réponse ci-dessus — vide par défaut, la mairie doit le renseigner. */
function psc_conversations_telephone_urgence() {
    return trim((string) get_option('psc_conversations_telephone_urgence', ''));
}

/**
 * Phrase affichée en tête de « Mes échanges » et en sous-titre du
 * formulaire « Écrire à la mairie » — un seul texte pour les deux écrans
 * (cf. tâche de refonte messagerie, §4.2 et §6.1).
 */
function psc_conversations_delai_note() {
    $delai = psc_conversations_delai_heures();
    $tel = psc_conversations_telephone_urgence();
    if ($tel !== '') {
        return sprintf(
            __('Le service périscolaire répond sous %d h ouvrées. Pour une urgence du jour, appelez le %s.', 'periscolaire-registration'),
            $delai,
            $tel
        );
    }
    return sprintf(__('Le service périscolaire répond sous %d h ouvrées.', 'periscolaire-registration'), $delai);
}

/**
 * Variante(s) de l'écran Planning exposée(s) aux familles.
 *
 * Deux variantes sont livrées en parallèle (Planning - 1 : saisie jour par
 * jour ; Planning - 2 : rythme + exceptions) pour que la mairie tranche sur
 * pièces. Le réglage (Réglages > Périscolaire) permet de retirer l'écran non
 * retenu sans redéploiement :
 *   'both' (défaut) → les deux onglets « Planning - 1 » et « Planning - 2 » ;
 *   '1' → un seul onglet « Planning » (saisie jour par jour) ;
 *   '2' → un seul onglet « Planning » (rythme + exceptions).
 *
 * Retour : tableau des slugs d'onglet exposés ('cantine', 'cantine2').
 */
function psc_planning_variants() {
    // Décision de CODE, plus de réglage admin : les deux variantes sont
    // livrées et exposées, « Planning - 1 » sans lien de menu (Planning - 2
    // porte la navigation). Filtrable pour restreindre à une seule
    // variante ('cantine' ou 'cantine2') sans toucher à la base.
    return (array) apply_filters('psc_planning_variants', array('cantine', 'cantine2'));
}

/** Un seul écran Planning exposé ? (le libellé d'onglet redevient « Planning ») */
function psc_planning_single_variant() {
    return count(psc_planning_variants()) === 1;
}

/**
 * Compteur technique des chemins de compatibilité à observer avant retrait.
 * Aucune URL, identité ou donnée métier n'est conservée : uniquement un nom
 * de chemin connu, un total et les premier/dernier horodatages UTC.
 */
function psc_record_legacy_usage($key) {
    static $recorded = array();
    // Seul compteur restant : les lectures des tables d'avant 4.0 ont
    // disparu avec leurs migrations (aucune installation < 4.0, 26/09/2026).
    $allowed = array(
        'planning_v1_url',
    );
    if (!in_array($key, $allowed, true) || isset($recorded[$key])) return;

    // Ces compteurs techniques ne doivent pas être gonflés par un agent qui
    // observe simplement le portail d'une famille en lecture seule.
    if (class_exists('Psc_Parents') && Psc_Parents::is_impersonated()) return;
    $recorded[$key] = true;

    $counts = get_option('psc_legacy_usage_counts', array());
    if (!is_array($counts)) $counts = array();
    $now = gmdate('Y-m-d H:i:s');
    $current = isset($counts[$key]) && is_array($counts[$key]) ? $counts[$key] : array();
    $counts[$key] = array(
        'count'      => isset($current['count']) ? (int) $current['count'] + 1 : 1,
        'first_seen' => !empty($current['first_seen']) ? $current['first_seen'] : $now,
        'last_seen'  => $now,
    );
    update_option('psc_legacy_usage_counts', $counts, false);
}

/**
 * Pages qui portent les shortcodes publics du plugin, et option de
 * Réglages qui permet de les désigner explicitement.
 */
function psc_shortcode_pages() {
    return array(
        'periscolaire_form'   => 'psc_form_page_id',
        'periscolaire_sidscm' => 'psc_sidscm_page_id',
    );
}

/**
 * ID de la page publiée qui porte $shortcode : d'abord la page choisie en
 * Réglages ($option), sinon la première page publiée portant le shortcode.
 * 0 si rien n'est configuré ni détectable.
 *
 * La détection est mise en cache (transient) : 24 h quand une page est
 * trouvée — et revalidée à chaque lecture (toujours publiée, porte
 * toujours le shortcode) —, 5 min seulement quand rien n'est trouvé, pour
 * qu'une page publiée après coup soit prise en compte. Tout enregistrement
 * de page vide le cache (psc_shortcode_page_id_flush, sur save_post_page).
 *
 * @param string $shortcode Nom du shortcode, ex. 'periscolaire_form'.
 * @param string $option    Option contenant l'ID choisi en Réglages.
 * @return int
 */
function psc_shortcode_page_id($shortcode, $option) {
    $shortcode = sanitize_key($shortcode);
    $id = (int) get_option($option, 0);
    if ($id && get_post_status($id) === 'publish') {
        return $id;
    }

    $key   = 'psc_page_lookup_' . $shortcode;
    $found = get_transient($key);
    if ($found !== false) {
        $found = (int) $found;
        if ($found === 0) {
            return 0;
        }
        $post = get_post($found);
        if ($post && $post->post_status === 'publish' && has_shortcode($post->post_content, $shortcode)) {
            return $found;
        }
    }

    $found = 0;
    $pages = get_posts(array(
        'post_type'   => 'page',
        'post_status' => 'publish',
        'numberposts' => 50,
        's'           => $shortcode,
    ));
    foreach ($pages as $p) {
        if (has_shortcode($p->post_content, $shortcode)) {
            $found = (int) $p->ID;
            break;
        }
    }
    set_transient($key, $found, $found ? DAY_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    return $found;
}

/**
 * Vide le cache de détection des pages à shortcode. Branché sur
 * save_post_page (Psc_Frontend::init) : publier, dépublier ou modifier une
 * page met les liens à jour immédiatement.
 */
function psc_shortcode_page_id_flush() {
    foreach (array_keys(psc_shortcode_pages()) as $shortcode) {
        delete_transient('psc_page_lookup_' . $shortcode);
    }
    // Clés d'avant la mutualisation (expirent d'elles-mêmes sous 24 h).
    delete_transient('psc_form_page_lookup');
    delete_transient('psc_sidscm_page_lookup');
}
