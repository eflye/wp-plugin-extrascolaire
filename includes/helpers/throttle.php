<?php
/**
 * Limitation de fréquence des formulaires publics.
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * La limitation de fréquence est-elle active ?
 *
 * Désactivée par défaut en environnement local/développement
 * (WP_ENVIRONMENT_TYPE) : évite d'avoir à purger des transients entre deux
 * runs de test. Le filtre psc_rate_limit_enabled reçoit ce défaut et peut
 * le renverser dans les deux sens — la désactiver ailleurs, ou la
 * réactiver en local pour vérifier son comportement de production
 * (bin/verify-rate-limit.php). Périscolaire › Maintenance signale une
 * limitation coupée.
 */
function psc_rate_limit_enabled() {
    $enabled = !in_array(wp_get_environment_type(), array('local', 'development'), true);
    return (bool) apply_filters('psc_rate_limit_enabled', $enabled);
}

/**
 * Limitation de fréquence (anti-spam / anti-énumération).
 * Renvoie false si la limite est atteinte.
 */
function psc_rate_limit($key, $max, $window) {
    if (!psc_rate_limit_enabled()) {
        return true;
    }

    $transient = 'psc_rl_' . md5($key);

    // Lecture et écriture sous verrou : sans lui, une rafale de requêtes
    // simultanées lit le même compteur et ne compte que pour une. Verrou
    // indisponible (2 s) : on compte sans, comme avant.
    global $wpdb;
    $locked = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $transient, 2)) === 1;
    try {
        return psc_rate_limit_count($transient, $max, $window);
    } finally {
        if ($locked) $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $transient));
    }
}

/** Compte une tentative dans le seau $transient ; false si la limite est atteinte. */
function psc_rate_limit_count($transient, $max, $window) {
    // Sans cache objet persistant, le transient est une option que cette
    // requête a pu mettre en cache avant d'obtenir le verrou.
    if (!wp_using_ext_object_cache()) {
        wp_cache_delete('_transient_' . $transient, 'options');
        wp_cache_delete('_transient_timeout_' . $transient, 'options');
    }
    $now = time();
    $data = get_transient($transient);

    // Fenêtre fixe : la date de fin est décidée à la première tentative et
    // ne bouge plus. Repousser l'échéance à chaque appel — ce que fait un
    // simple set_transient($count + 1, $window) — donne un compteur qu'un
    // attaquant maintient vivant indéfiniment : il suffit de continuer à
    // frapper pour qu'il n'expire jamais. Sur la clé « adresse e-mail »,
    // cela permettait de priver durablement une famille visée de son lien
    // de connexion, alors que la limite doit se lever d'elle-même.
    //
    // Le format antérieur stockait un entier nu : il est traité comme une
    // fenêtre absente, ce qui repart proprement.
    if (!is_array($data) || empty($data['expires']) || $data['expires'] <= $now) {
        $data = array('count' => 0, 'expires' => $now + $window);
    }

    if ($data['count'] >= $max) {
        return false;
    }

    $data['count']++;
    set_transient($transient, $data, $data['expires'] - $now);
    return true;
}

/**
 * La limite de psc_rate_limit($key, $max) est-elle déjà atteinte ? Lecture
 * seule : aucune tentative n'est comptée. Sert à refuser une demande AVANT
 * de l'évaluer (ex. un code testé alors que son titulaire est verrouillé).
 */
function psc_rate_limit_reached($key, $max) {
    if (!psc_rate_limit_enabled()) {
        return false;
    }
    $data = get_transient('psc_rl_' . md5($key));
    return is_array($data) && !empty($data['expires']) && $data['expires'] > time() && (int) $data['count'] >= (int) $max;
}

/**
 * Limitation de fréquence indexée sur l'adresse IP de l'appelant.
 *
 * Laisse passer lorsque l'IP n'est pas déterminable : à défaut, toutes les
 * requêtes tomberaient dans le même seau et les premiers visiteurs
 * épuiseraient le quota de tous les autres — la protection anti-abus se
 * retournerait en panne pour l'ensemble des familles. Les limites par
 * adresse e-mail, elles, continuent de s'appliquer.
 */
function psc_rate_limit_by_ip($prefix, $max, $window) {
    $ip = psc_rate_limit_ip_key(psc_client_ip());
    if ($ip === '') {
        return true;
    }
    return psc_rate_limit($prefix . $ip, $max, $window);
}

/**
 * Clé de seau d'une adresse IP : une adresse IPv6 est ramenée à son
 * préfixe /64, que tout client détient en entier et dans lequel il peut
 * changer d'adresse à chaque requête. Une adresse IPv4 transposée en IPv6
 * (::ffff:a.b.c.d) reste l'adresse IPv4.
 */
function psc_rate_limit_ip_key($ip) {
    $ip = (string) $ip;
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return $ip;
    }
    $bin = inet_pton($ip);
    if ($bin === false || strlen($bin) !== 16) {
        return $ip;
    }
    if (substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
        return (string) inet_ntop(substr($bin, 12));
    }
    return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
}

/**
 * Adresse IP de la requête, utilisée pour la limitation de fréquence et la
 * trace de sécurité d'une consultation mairie. Elle n'est stockée que dans
 * ce journal borné, dont la conservation sera gérée avec les consultations.
 *
 * REMOTE_ADDR par défaut : c'est la seule valeur que l'appelant ne choisit
 * pas. Un en-tête « X-Forwarded-For » est envoyé par le client lui-même —
 * s'y fier sans précaution offrirait à un attaquant une IP différente à
 * chaque requête, donc un contournement complet de la limitation.
 *
 * Derrière un répartiteur de charge ou un CDN, REMOTE_ADDR est en revanche
 * celui de l'intermédiaire, identique pour tout le monde. On peut alors
 * désigner explicitement l'en-tête à lire dans wp-config.php :
 *
 *     define('PSC_CLIENT_IP_HEADER', 'HTTP_X_FORWARDED_FOR');
 *
 * La valeur retenue est la DERNIÈRE de la liste, pas la première : un
 * intermédiaire ajoute l'adresse qu'il constate à la fin de l'en-tête, et
 * tout ce qui précède a pu être fabriqué par le client. Régler
 * PSC_TRUSTED_PROXIES si plusieurs intermédiaires se succèdent.
 *
 * @return string IP validée, ou chaîne vide si indéterminable.
 */
function psc_client_ip() {
    $remote = isset($_SERVER['REMOTE_ADDR'])
        ? filter_var(wp_unslash($_SERVER['REMOTE_ADDR']), FILTER_VALIDATE_IP)
        : false;

    $header = defined('PSC_CLIENT_IP_HEADER') ? PSC_CLIENT_IP_HEADER : '';
    $header = (string) apply_filters('psc_client_ip_header', $header);

    if ($header !== '' && !empty($_SERVER[$header])) {
        $chain = array_map('trim', explode(',', (string) wp_unslash($_SERVER[$header])));
        $depth = defined('PSC_TRUSTED_PROXIES') ? max(1, (int) PSC_TRUSTED_PROXIES) : 1;

        // On remonte la chaîne en sautant autant d'entrées qu'il y a
        // d'intermédiaires de confiance ; au-delà, plus rien n'est vérifiable.
        $index = count($chain) - $depth;
        if ($index >= 0 && isset($chain[$index])) {
            $candidate = filter_var($chain[$index], FILTER_VALIDATE_IP);
            if ($candidate) {
                return $candidate;
            }
        }
    }

    return $remote ?: '';
}
