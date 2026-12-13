<?php
/**
 * Sessions familles, durées de validité et jetons anti-CSRF.
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

/** Durée d'une session parent une fois le lien utilisé. */
function psc_session_ttl() {
    return (int) apply_filters('psc_session_ttl', 12 * HOUR_IN_SECONDS);
}

function psc_session_cookie_name() {
    return 'psc_session';
}

/**
 * Pose (ou, valeur vide, retire) un cookie du plugin : HttpOnly, SameSite
 * Lax, Secure en HTTPS, sur le chemin et le domaine de WordPress. $_COOKIE
 * est tenu à jour pour la suite de la requête.
 */
function psc_set_cookie($name, $value, $expires) {
    setcookie($name, $value, array(
        'expires'  => $expires,
        'path'     => COOKIEPATH,
        'domain'   => COOKIE_DOMAIN ?: '',
        'secure'   => is_ssl(),
        'httponly' => true,   // inaccessible au JavaScript
        'samesite' => 'Lax',  // limite les requêtes inter-sites
    ));
    if ($value === '') {
        unset($_COOKIE[$name]);
    } else {
        $_COOKIE[$name] = $value;
    }
}

/**
 * Clé de stockage d'une session révoquée.
 *
 * Un cookie signé se vérifie sans rien consulter, ce qui fait sa légèreté
 * mais aussi sa faiblesse : supprimer le cookie du navigateur ne le rend
 * pas invalide. Quiconque en détient une copie — profil de navigateur
 * partagé, poste public, sauvegarde synchronisée — peut continuer à s'en
 * servir jusqu'à son expiration, malgré la déconnexion.
 *
 * On tient donc une courte liste des sessions explicitement fermées. Elle
 * ne grossit pas : chaque entrée expire d'elle-même en même temps que la
 * session qu'elle invalide.
 */
function psc_session_revoked_key($sid) {
    return 'psc_sess_rev_' . preg_replace('/[^a-f0-9]/', '', (string) $sid);
}

/** Marque une session comme révoquée jusqu'à sa date d'expiration. */
function psc_revoke_session($sid, $expires) {
    $remaining = (int) $expires - time();
    if ($sid === '' || $remaining <= 0) {
        return; // déjà expirée : la révoquer ne changerait rien
    }
    set_transient(psc_session_revoked_key($sid), 1, $remaining);
}

/** Vrai si la session a été fermée avant son expiration naturelle. */
function psc_session_is_revoked($sid) {
    return $sid !== '' && get_transient(psc_session_revoked_key($sid)) !== false;
}

/**
 * ÉPOQUE DE SESSION d'un foyer — registre de révocation PERSISTANT.
 *
 * La révocation individuelle (transients ci-dessus) couvre la
 * déconnexion, mais elle a deux angles morts : un cache externe peut
 * évincer le transient avant son terme, et les événements sensibles
 * (retrait du second parent, changement d'adresse du titulaire) exigent
 * d'invalider TOUTES les sessions ouvertes du foyer et le lien commun
 * encore valable — pas une session en particulier.
 *
 * L'époque est un simple compteur par foyer (option, donc en base) :
 * chaque cookie de session porte l'époque de son ouverture, et toute
 * lecture compare à l'époque courante. Un incrément invalide
 * instantanément et de façon durable chaque cookie antérieur, même sans
 * cache, même copié ailleurs. Les sessions ouvertes APRÈS l'incrément
 * restent valides (elles portent la nouvelle époque).
 */
function psc_session_epoch($parent_id) {
    $map = get_option('psc_session_epoch', array());
    if (!is_array($map)) return 0;
    return isset($map[(int) $parent_id]) ? (int) $map[(int) $parent_id] : 0;
}

/** Invalide durablement toutes les sessions ouvertes du foyer. */
function psc_bump_session_epoch($parent_id) {
    global $wpdb;
    $parent_id = (int) $parent_id;
    if (!$parent_id) return;
    // Une option pour tous les foyers : deux révocations simultanées
    // perdraient un incrément. Lecture en base (pas dans le cache de la
    // requête, qui date de son début) et écriture sous verrou ; verrou
    // indisponible (5 s) : écriture sans, comme avant.
    $locked = (int) $wpdb->get_var("SELECT GET_LOCK('psc_session_epoch', 5)") === 1;
    try {
        if (!wp_using_ext_object_cache()) wp_cache_delete('psc_session_epoch', 'options');
        $map = get_option('psc_session_epoch', array());
        if (!is_array($map)) $map = array();
        $map[$parent_id] = (isset($map[$parent_id]) ? (int) $map[$parent_id] : 0) + 1;
        update_option('psc_session_epoch', $map, false);
    } finally {
        if ($locked) $wpdb->query("SELECT RELEASE_LOCK('psc_session_epoch')");
    }
    // Les liens de connexion des e-mails de notification tombent avec les
    // sessions : ils en ouvriraient une nouvelle.
    if (class_exists('Psc_Login_Tokens')) Psc_Login_Tokens::forget_parent($parent_id);
}

/**
 * Empreinte de l'adresse qui a ouvert une session famille (SEC-02).
 *
 * Titulaire et second parent partagent la session du foyer : le cookie
 * porte donc l'empreinte de l'adresse de connexion, jamais l'adresse
 * elle-même (le cookie ne contient aucune donnée personnelle). La
 * comparaison avec les adresses actuelles du foyer dit qui agit, cf.
 * Psc_Parents::session_login_role(). Chaîne vide si aucune adresse.
 */
function psc_session_login_fingerprint($email) {
    $email = strtolower(trim((string) $email));
    if ($email === '') return '';
    return substr(psc_sign('login|' . $email), 0, 20);
}

/** Durée de validité d'un lien de connexion envoyé par e-mail (réglable, Réglages > Demandes d'inscription). */
function psc_login_link_ttl() {
    $minutes = (int) get_option('psc_login_link_ttl_minutes', 30);
    if ($minutes < 1) $minutes = 30;
    return (int) apply_filters('psc_login_link_ttl', $minutes * MINUTE_IN_SECONDS);
}

/**
 * Durée de validité d'un lien de confirmation par e-mail (adresse d'une
 * nouvelle demande, changement d'adresse e-mail depuis "Mon profil") —
 * réglable, Réglages > Demandes d'inscription. Distincte de
 * psc_login_link_ttl() : un lien de confirmation n'ouvre pas de session,
 * il valide juste une adresse, donc une durée plus longue est acceptable.
 */
function psc_email_confirmation_ttl() {
    $days = (int) get_option('psc_email_confirmation_ttl_days', 3);
    if ($days < 1) $days = 3;
    return (int) apply_filters('psc_email_confirmation_ttl', $days * DAY_IN_SECONDS);
}

/**
 * Jeton anti-CSRF lié à UNE famille.
 *
 * wp_create_nonce() ne convient pas ici : il dérive le jeton de
 * l'utilisateur WordPress courant, or les familles n'en sont pas. Pour tout
 * visiteur non connecté, l'uid vaut 0 — le nonce est donc identique pour
 * tout le monde, et un attaquant n'a qu'à charger la page publique pour
 * obtenir un jeton valide et le rejouer.
 *
 * On dérive donc le jeton de l'identifiant de la famille et d'un secret du
 * site : un tiers ne peut ni le calculer (il n'a pas le sel), ni le lire
 * (sans la session de la famille, la page ne lui en montre aucun).
 *
 * Découpage en tranches de 12 h, la précédente restant acceptée : un
 * formulaire ouvert longtemps reste valide jusqu'à 24 h, comme le
 * comportement natif de WordPress.
 */
function psc_parent_nonce($action, $parent_id, $tick_offset = 0) {
    $tick = (int) ceil(time() / (12 * HOUR_IN_SECONDS)) - (int) $tick_offset;
    return substr(hash_hmac(
        'sha256',
        $tick . '|' . $action . '|' . (int) $parent_id,
        // Même clé hors base que la signature des sessions (SEC-07).
        psc_session_signing_key() . '|psc_parent_nonce'
    ), 0, 24);
}

/** Vérifie un jeton du portail (comparaison à temps constant, deux tranches acceptées). */
function psc_verify_parent_nonce($action, $parent_id, $nonce) {
    if (!$nonce || !$parent_id) return false;
    $nonce = (string) $nonce;
    foreach (array(0, 1) as $offset) {
        if (hash_equals(psc_parent_nonce($action, $parent_id, $offset), $nonce)) {
            return true;
        }
    }
    return false;
}

/** Jeton du portail reçu en POST (psc_nonce), vérifié pour ce foyer. */
function psc_verify_posted_parent_nonce($action, $parent_id) {
    $nonce = isset($_POST['psc_nonce']) ? sanitize_text_field(wp_unslash($_POST['psc_nonce'])) : '';
    return psc_verify_parent_nonce($action, $parent_id, $nonce);
}

/**
 * Champ caché à placer dans chaque formulaire du portail — équivalent de
 * wp_nonce_field() pour une famille. Sans session ouverte, aucun jeton
 * n'est émis : le formulaire ne peut alors pas être soumis, ce qui est le
 * comportement voulu.
 */
function psc_parent_nonce_field($action) {
    $parent = Psc_Parents::current();
    if (!$parent) return;
    printf(
        '<input type="hidden" name="psc_nonce" value="%s">',
        esc_attr(psc_parent_nonce($action, $parent->id))
    );
}
