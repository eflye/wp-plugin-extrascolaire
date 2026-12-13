<?php
if (!defined('ABSPATH')) exit;

/**
 * Authentification des familles SANS compte WordPress.
 *
 * Principe : la mairie enregistre les adresses e-mail des familles.
 * Le parent saisit son adresse sur le site, reçoit un lien valable
 * 30 minutes, et accède à son planning. Aucun mot de passe n'est
 * créé ni transmis. Le lien n'est PAS à usage unique — pourquoi, cf.
 * maybe_consume_token() plus bas.
 *
 * Ce choix évite :
 *  - de gérer des mots de passe pour des données concernant des mineurs,
 *  - de dépendre des droits d'administration WordPress du site,
 *  - l'inscription libre, qui exposerait la base à n'importe qui.
 */
class Psc_Parents {

    /** @var object|null|false Foyer courant mémorisé pour la requête (false : pas encore résolu). */
    private static $current_cache = false;

    /**
     * Oublie le foyer courant mémorisé : la session vient de changer dans
     * la requête (ouverture, fermeture) ou un script de vérification en
     * enchaîne plusieurs.
     */
    public static function reset_current_cache() {
        self::$current_cache = false;
    }

    public static function init() {
        add_action('init', array(__CLASS__, 'maybe_consume_token'), 5);
        // Lien de confirmation envoyé à la nouvelle adresse : page en GET,
        // bascule en POST.
        add_action('init', array(__CLASS__, 'maybe_consume_email_change'), 5);
        add_action('admin_post_nopriv_psc_confirm_email_change', array(__CLASS__, 'handle_confirm_email_change'));
        add_action('admin_post_psc_confirm_email_change', array(__CLASS__, 'handle_confirm_email_change'));
        add_action('admin_post_nopriv_psc_request_link', array(__CLASS__, 'handle_request_link'));
        add_action('admin_post_psc_request_link', array(__CLASS__, 'handle_request_link'));
        add_action('admin_post_nopriv_psc_logout', array(__CLASS__, 'handle_logout'));
        add_action('admin_post_psc_logout', array(__CLASS__, 'handle_logout'));
        add_action('admin_post_nopriv_psc_cancel_email_change', array(__CLASS__, 'handle_cancel_email_change'));
        add_action('admin_post_psc_cancel_email_change', array(__CLASS__, 'handle_cancel_email_change'));
        // Lien d'annulation de l'avis envoyé à l'ancienne adresse (SEC-02) :
        // une page de confirmation en GET, l'annulation en POST.
        add_action('init', array(__CLASS__, 'maybe_show_email_cancel_page'), 5);
        add_action('admin_post_nopriv_psc_cancel_email_change_link', array(__CLASS__, 'handle_cancel_email_change_link'));
        add_action('admin_post_psc_cancel_email_change_link', array(__CLASS__, 'handle_cancel_email_change_link'));
    }

    /* ---------------- Accès aux données ---------------- */

    /**
     * Résout un e-mail vers son foyer — celui du titulaire (colonne
     * `email`) ou celui du second parent facultatif (`second_parent_email`) :
     * les deux donnent accès au même compte/session, cf. Psc_Parents::init()
     * et send_login_link() plus bas. `email` porte une contrainte UNIQUE en
     * base, mais pas `second_parent_email` — c'est pourquoi toute écriture
     * sur l'un ou l'autre champ (create(), update(), validation de
     * Psc_Requests::handle_submit()) doit revérifier ici qu'aucun autre
     * foyer ne l'utilise déjà, sous peine d'ambiguïté entre deux comptes.
     */
    public static function get_by_email($email) {
        global $wpdb;
        $email = sanitize_email($email);
        if (!is_email($email)) return null;
        $t = psc_table('parents');
        $email = strtolower($email);
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $t WHERE (email = %s OR second_parent_email = %s) AND active = 1", $email, $email
        ));
    }

    /**
     * Verrou d'identité : sérialise « vérifier qu'une adresse est libre,
     * puis l'écrire » entre toutes les requêtes. Sans lui, deux écritures
     * concurrentes (création d'un foyer, ajout d'un second parent,
     * changement d'adresse) vérifiaient chacune une adresse encore libre
     * avant de l'enregistrer toutes les deux. Verrou nommé MySQL : il ne
     * dépend pas des transactions en cours et se libère avec la connexion.
     */
    public static function identity_lock() {
        global $wpdb;
        $timeout = max(1, (int) apply_filters('psc_identity_lock_timeout', 10));
        return (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', self::identity_lock_name(), $timeout)) === 1;
    }

    public static function identity_unlock() {
        global $wpdb;
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::identity_lock_name()));
    }

    private static function identity_lock_name() {
        global $wpdb;
        return 'psc_identity_' . substr(md5($wpdb->dbname . '|' . $wpdb->prefix), 0, 16);
    }

    /**
     * Une adresse est-elle déjà l'identité d'un autre foyer — titulaire ou
     * second parent, actif ou non ? Lecture verrouillante : elle voit le
     * dernier état validé même depuis une transaction ouverte plus tôt
     * (Psc_Requests::approve_request()), là où une lecture ordinaire
     * relirait son instantané. À appeler sous identity_lock().
     */
    public static function email_in_use($email, $except_parent_id = 0) {
        global $wpdb;
        $email = strtolower(trim((string) $email));
        if ($email === '') return false;
        $t = psc_table('parents');
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $t WHERE (email = %s OR second_parent_email = %s) AND id <> %d LIMIT 1 LOCK IN SHARE MODE",
            $email, $email, (int) $except_parent_id
        ));
    }

    /**
     * Le foyer a-t-il un second parent ? Un seul de ses champs suffit :
     * une adresse seule ouvre déjà une session (get_by_email()), un
     * téléphone seul figure dans les contacts d'urgence. Critère commun
     * à « Mon profil », aux personnes autorisées et aux intervenants.
     */
    public static function has_second_parent($parent) {
        foreach (array('second_parent_prenom', 'second_parent_nom', 'second_parent_email', 'second_parent_telephone') as $field) {
            if (trim((string) ($parent->$field ?? '')) !== '') return true;
        }
        return false;
    }

    /**
     * Foyer par identifiant ; actif seulement, sauf $include_inactive (fiche
     * mairie d'une famille désactivée ou anonymisée).
     */
    public static function get_by_id($id, $include_inactive = false) {
        global $wpdb;
        $id = absint($id);
        if (!$id) return null;
        $t = psc_table('parents');
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $t WHERE id = %d" . ($include_inactive ? '' : ' AND active = 1'), $id
        ));
    }

    /* ---------------- Envoi du lien ---------------- */

    /**
     * Génère un jeton et envoie le lien de connexion.
     *
     * Renvoie toujours true côté appelant, même si l'adresse est inconnue :
     * répondre différemment permettrait à un tiers de découvrir quelles
     * familles sont inscrites au service (énumération).
     */
    public static function send_login_link($email, $context = 'login', $cible = null) {
        global $wpdb;

        $parent = self::get_by_email($email);
        if (!$parent) {
            return true; // réponse volontairement identique
        }
        // L'adresse qui reçoit le lien est celle réellement saisie — le
        // titulaire ou le second parent, cf. get_by_email() : jamais
        // $parent->email en dur, sinon un second parent qui demande son
        // lien recevrait le mail... dans la boîte du titulaire.
        $to_email = strtolower(sanitize_email($email));

        // Jeton aléatoire cryptographiquement sûr, stocké haché. Un
        // caractère de tête dit à quelle adresse il a été envoyé
        // (1 : titulaire, 2 : second parent) : le haché couvrant tout le
        // jeton, le modifier le rend invalide. La session ouverte sait
        // ainsi qui agit (SEC-02, cf. session_login_role()). 65 caractères
        // hexadécimaux : un jeton antérieur (64) se reconnaît à sa longueur.
        $role_prefix = strcasecmp($to_email, (string) $parent->email) === 0 ? '1' : '2';
        $token = $role_prefix . bin2hex(random_bytes(32));
        $wpdb->update(
            psc_table('parents'),
            array(
                'token_hash'    => psc_hash_token($token),
                'token_expires' => gmdate('Y-m-d H:i:s', time() + psc_login_link_ttl()),
            ),
            array('id' => $parent->id),
            array('%s', '%s'),
            array('%d')
        );

        $args = array('psc_pid' => $parent->id, 'psc_token' => $token);
        // Conversation visée : le lien y mène après connexion (le portail
        // vérifie ensuite qu'elle appartient bien à la famille).
        $conversation_id = Psc_Login_Tokens::conversation_of($cible);
        if ($conversation_id) {
            $args += array('psc_tab' => 'messages', 'psc_vue' => 'echanges', 'conversation_id' => $conversation_id);
        }
        $url = add_query_arg($args, Psc_Mailer::form_page_url());

        $sent = Psc_Mailer::send_login_link($to_email, $url, $context);
        Psc_Audit::log('famille.lien_envoye', array(
            'objet_type' => 'famille', 'objet_id' => $parent->id, 'famille_id' => $parent->id,
            'resultat' => $sent ? 'succes' : 'erreur',
            'resume' => $role_prefix === '1'
                /* translators: %d: identifiant de la famille */
                ? sprintf(__('Lien de connexion envoyé au titulaire de la famille #%d.', 'periscolaire-registration'), (int) $parent->id)
                /* translators: %d: identifiant de la famille */
                : sprintf(__('Lien de connexion envoyé au second parent de la famille #%d.', 'periscolaire-registration'), (int) $parent->id),
        ));
        return $sent;
    }

    public static function handle_request_link() {
        check_admin_referer('psc_request_link');

        $email = isset($_POST['psc_email']) ? sanitize_email(wp_unslash($_POST['psc_email'])) : '';
        $back  = Psc_Mailer::form_page_url();

        if (!is_email($email)) {
            wp_safe_redirect(add_query_arg('psc_msg', 'bad_email', $back));
            exit;
        }

        // Deux limites : par IP (évite l'usage du site comme relais
        // d'envoi), puis par adresse (évite le harcèlement d'une famille).
        // Une IP déjà plafonnée n'alimente pas le seau de l'adresse.
        $ok = psc_rate_limit_by_ip('ip_', 10, HOUR_IN_SECONDS)
            && psc_rate_limit('mail_' . strtolower($email), 3, 15 * MINUTE_IN_SECONDS);

        if ($ok) {
            $cible = isset($_POST['psc_cible']) ? sanitize_text_field(wp_unslash($_POST['psc_cible'])) : null;
            self::send_login_link($email, 'login', Psc_Login_Tokens::conversation_of($cible) ? $cible : null);
        } elseif (psc_rate_limit_by_ip('link_refus_log_', 1, HOUR_IN_SECONDS)) {
            // Un refus journalisé par adresse IP et par heure : une boucle
            // de requêtes ne remplit pas le journal.
            $parent = self::get_by_email($email);
            Psc_Audit::log('famille.lien_envoye', array(
                'objet_type' => 'famille', 'objet_id' => $parent ? $parent->id : null,
                'famille_id' => $parent ? $parent->id : null,
                'resultat' => 'refus',
                'resume' => __('Demande de lien de connexion bloquée par la limite de débit.', 'periscolaire-registration'),
            ));
        }

        // Message identique dans tous les cas.
        wp_safe_redirect(add_query_arg('psc_msg', 'link_sent', $back));
        exit;
    }

    /* ---------------- Consommation du jeton ---------------- */

    /**
     * Si l'URL contient un jeton valide, ouvre la session et retire le
     * jeton de l'URL par une redirection (évite qu'il reste dans
     * l'historique du navigateur ou dans un lien partagé).
     *
     * Le jeton n'est PAS effacé à la première utilisation : il reste
     * valable jusqu'à token_expires. Les passerelles de sécurité des
     * messageries (Outlook SafeLinks, Proofpoint…) suivent les liens
     * des e-mails entrants par un simple GET pour les analyser, souvent
     * avant que le parent n'ouvre son mail : un jeton à usage unique
     * était donc dépensé par la passerelle, et le parent tombait sur
     * « lien non valide » en cliquant. La session reste le contrôle
     * d'accès effectif : chaque clic valide en ouvre une (la passerelle
     * ne fait rien de la sienne, révocable individuellement), et le
     * jeton s'éteint seul à l'expiration (psc_login_link_ttl()).
     */
    public static function maybe_consume_token() {
        if (!empty($_GET['psc_lt'])) {
            self::consume_notification_token();
            return;
        }
        if (empty($_GET['psc_token']) || empty($_GET['psc_pid'])) {
            return;
        }

        global $wpdb;

        $pid = absint($_GET['psc_pid']);
        $token = sanitize_text_field(wp_unslash($_GET['psc_token']));
        $parent = self::get_by_id($pid);

        $redirect = remove_query_arg(array('psc_token', 'psc_pid'));

        if (!$parent || empty($parent->token_hash) || empty($parent->token_expires)) {
            self::log_failed_login(array(
                'objet_type' => 'famille', 'objet_id' => $parent ? $parent->id : null,
                'famille_id' => $parent ? $parent->id : null, 'resultat' => 'refus',
                'resume' => __('Tentative de connexion avec un jeton inconnu.', 'periscolaire-registration'),
            ));
            wp_safe_redirect(add_query_arg('psc_msg', 'bad_token', $redirect));
            exit;
        }

        if (strtotime($parent->token_expires . ' UTC') < time()) {
            self::log_failed_login(array(
                'objet_type' => 'famille', 'objet_id' => $parent->id, 'famille_id' => $parent->id, 'resultat' => 'refus',
                'resume' => __('Tentative de connexion avec un jeton expiré.', 'periscolaire-registration'),
            ));
            wp_safe_redirect(add_query_arg('psc_msg', 'expired_token', $redirect));
            exit;
        }

        // hash_equals : comparaison à temps constant, protège contre les
        // attaques par mesure du temps de réponse.
        if (!hash_equals($parent->token_hash, psc_hash_token($token))) {
            self::log_failed_login(array(
                'objet_type' => 'famille', 'objet_id' => $parent->id, 'famille_id' => $parent->id, 'resultat' => 'refus',
                'resume' => __('Tentative de connexion avec un jeton invalide.', 'periscolaire-registration'),
            ));
            wp_safe_redirect(add_query_arg('psc_msg', 'bad_token', $redirect));
            exit;
        }

        // Seul last_login est tracé : le jeton n'est pas effacé — cf.
        // doc de la méthode — il reste valable jusqu'à son expiration.
        $wpdb->update(
            psc_table('parents'),
            array('last_login' => current_time('mysql')),
            array('id' => $parent->id),
            array('%s'),
            array('%d')
        );

        // Adresse de connexion déduite du caractère de tête du jeton
        // (vérifié plus haut par son haché) ; jeton antérieur de 64
        // caractères : session sans identité de connexion.
        $prefix = strlen($token) === 65 ? substr($token, 0, 1) : '';
        $login_email = $prefix === '1' ? (string) $parent->email : ($prefix === '2' ? (string) $parent->second_parent_email : '');
        self::open_session($parent->id, $login_email);

        // L'acteur est forcé : la session vient tout juste d'être ouverte,
        // et la résolution automatique lirait un cookie posé par setcookie()
        // mais pas encore reflété dans $_COOKIE pour cette même requête.
        // Libellé sans nom ni e-mail (RGPD-04) : identifiant et rôle.
        $libelle = self::actor_label((int) $parent->id, $prefix === '1' ? 'titulaire' : ($prefix === '2' ? 'second' : ''));
        Psc_Audit::log('famille.connexion', array(
            'objet_type' => 'famille', 'objet_id' => $parent->id, 'famille_id' => $parent->id,
            /* translators: %s: libellé de l'acteur, ex. « Famille #12 (titulaire) » */
            'resume' => sprintf(__('Connexion : %s.', 'periscolaire-registration'), $libelle),
            'acteur' => array('type' => 'famille', 'id' => (int) $parent->id, 'libelle' => $libelle, 'pour_le_compte_de' => null),
        ));

        wp_safe_redirect(add_query_arg('psc_msg', 'welcome', $redirect));
        exit;
    }

    /**
     * Journalise un échec de connexion par lien, dans la limite de 20 par
     * adresse IP et par heure : au-delà, une boucle de requêtes anonymes
     * remplirait le journal (et prendrait son verrou) sans rien apprendre
     * de plus. Le refus lui-même ne dépend pas de cette limite.
     */
    private static function log_failed_login(array $args) {
        if (!psc_rate_limit_by_ip('login_fail_log_', 20, HOUR_IN_SECONDS)) return;
        Psc_Audit::log('famille.connexion_echouee', $args);
    }

    /**
     * Bouton d'un e-mail de notification (Psc_Login_Tokens) : ouvre la
     * session et amène la famille sur la conversation, si elle lui
     * appartient. Jeton expiré ou inconnu : retour au formulaire de
     * connexion, qui garde la conversation visée (le lien demandé y mènera).
     */
    private static function consume_notification_token() {
        global $wpdb;
        $token = sanitize_text_field(wp_unslash($_GET['psc_lt']));
        $back = remove_query_arg(array('psc_lt', 'psc_msg'));
        $row = Psc_Login_Tokens::consume($token);

        if (is_wp_error($row)) {
            $expired = $row->get_error_code() === 'expired_token';
            $data = $row->get_error_data();
            $pid = is_object($data) ? (int) $data->parent_id : null;
            self::log_failed_login(array(
                'objet_type' => 'famille', 'objet_id' => $pid, 'famille_id' => $pid, 'resultat' => 'refus',
                'resume' => $expired
                    ? __('Lien d’une notification d’échange expiré.', 'periscolaire-registration')
                    : __('Lien de notification d’échange inconnu.', 'periscolaire-registration'),
            ));
            wp_safe_redirect(add_query_arg('psc_msg', $expired ? 'expired_token' : 'bad_token', $back));
            exit;
        }

        $parent = self::get_by_id((int) $row->parent_id);
        $wpdb->update(psc_table('parents'), array('last_login' => current_time('mysql')), array('id' => $parent->id), array('%s'), array('%d'));
        self::open_session($parent->id, (string) $row->email);

        $row_email = strtolower((string) $row->email);
        $libelle = self::actor_label((int) $parent->id, $row_email === strtolower((string) $parent->email) ? 'titulaire' : ($row_email !== '' && $row_email === strtolower((string) $parent->second_parent_email) ? 'second' : ''));
        Psc_Audit::log('famille.connexion', array(
            'objet_type' => 'famille', 'objet_id' => $parent->id, 'famille_id' => $parent->id,
            /* translators: %s: libellé de l'acteur, ex. « Famille #12 (titulaire) » */
            'resume' => sprintf(__('Connexion depuis une notification d’échange : %s.', 'periscolaire-registration'), $libelle),
            'acteur' => array('type' => 'famille', 'id' => (int) $parent->id, 'libelle' => $libelle, 'pour_le_compte_de' => null),
        ));

        wp_safe_redirect(add_query_arg(Psc_Login_Tokens::landing_args($row), Psc_Mailer::form_page_url()));
        exit;
    }

    /* ---------------- Changement d'adresse e-mail ---------------- */

    /**
     * L'e-mail sert d'identifiant de connexion (lien magique) : un
     * changement ne doit jamais être appliqué immédiatement, au risque de
     * verrouiller le compte sur une faute de frappe. La nouvelle adresse
     * est stockée en attente ("pending_email") et un lien de confirmation
     * lui est envoyé — l'ancienne adresse reste pleinement fonctionnelle
     * tant qu'il n'a pas été cliqué.
     */
    public static function request_email_change($parent_id, $new_email) {
        global $wpdb;
        $new_email = strtolower(sanitize_email($new_email));
        if (!is_email($new_email)) {
            return new WP_Error('psc_bad_email', __('Adresse e-mail invalide.', 'periscolaire-registration'));
        }
        // Chaque demande envoie deux e-mails au nom de la mairie, dont un
        // vers une adresse saisie librement : 3 demandes par jour et par
        // foyer (SEC-10). Contrôlé après le format, pour qu'une faute de
        // frappe ne consomme pas le quota, mais avant l'unicité : sinon le
        // refus « adresse déjà utilisée » dirait sans limite si une adresse
        // est inscrite.
        if (!psc_rate_limit('email_change_' . (int) $parent_id, 3, DAY_IN_SECONDS)) {
            return new WP_Error('psc_rate', __('Trop de demandes de changement d’adresse. Réessayez demain.', 'periscolaire-registration'));
        }
        // Mêmes refus que la confirmation (email_in_use(), tous foyers
        // confondus, désactivés compris), plus le second parent de ce
        // foyer (get_by_email()) : un lien voué à l'échec n'est pas envoyé.
        if (self::get_by_email($new_email) || self::email_in_use($new_email, (int) $parent_id)) {
            return new WP_Error('psc_email_taken', __('Cette adresse est déjà utilisée par une autre famille.', 'periscolaire-registration'));
        }

        $token = bin2hex(random_bytes(32));
        $wpdb->update(
            psc_table('parents'),
            array(
                'pending_email'               => $new_email,
                'pending_email_token_hash'    => psc_hash_token($token),
                'pending_email_token_expires' => gmdate('Y-m-d H:i:s', time() + psc_email_confirmation_ttl()),
            ),
            array('id' => $parent_id),
            array('%s', '%s', '%s'),
            array('%d')
        );

        $parent = self::get_by_id($parent_id);
        $url = add_query_arg(
            array('psc_pid' => $parent_id, 'psc_email_token' => $token),
            Psc_Mailer::form_page_url()
        );

        Psc_Mailer::send_email_change_confirmation($parent, $new_email, $url);

        // L'ancienne adresse est prévenue, avec un lien d'annulation à usage
        // unique (SEC-02) : un changement fait depuis une session volée ne
        // passe plus inaperçu. Le lien reste valable après la confirmation
        // (il rétablit alors l'ancienne adresse), d'où une durée plus longue
        // que celle de la confirmation.
        if ($parent && is_email($parent->email)) {
            $cancel = bin2hex(random_bytes(32));
            $cancel_ttl = psc_email_confirmation_ttl() + WEEK_IN_SECONDS;
            set_transient(self::email_cancel_key($cancel), array(
                'parent_id' => (int) $parent_id,
                'old'       => strtolower((string) $parent->email),
                'new_hash'  => psc_hash_token($new_email),
            ), $cancel_ttl);
            // Index par foyer : la suppression d'un foyer retire aussi ces
            // liens, qui portent l'ancienne adresse en clair.
            $index = get_transient('psc_email_cancel_idx_' . (int) $parent_id);
            $index = is_array($index) ? $index : array();
            $index[] = self::email_cancel_key($cancel);
            set_transient('psc_email_cancel_idx_' . (int) $parent_id, array_values(array_unique($index)), $cancel_ttl);
            $cancel_url = add_query_arg('psc_email_cancel', $cancel, Psc_Mailer::form_page_url());
            Psc_Mailer::send_email_change_notice_old($parent->email, $new_email, $cancel_url);
        }

        Psc_Audit::log('famille.email_change_demande', array(
            'objet_type' => 'famille', 'objet_id' => $parent_id, 'famille_id' => $parent_id,
            'resume' => __('Changement d’adresse e-mail demandé (confirmation envoyée à la nouvelle adresse, avis à l’ancienne).', 'periscolaire-registration'),
        ));
        return true;
    }

    /**
     * Retire les liens d'annulation de changement d'adresse d'un foyer
     * (suppression du foyer, effacement RGPD).
     */
    public static function forget_email_cancels($parent_id) {
        $index_key = 'psc_email_cancel_idx_' . (int) $parent_id;
        $index = get_transient($index_key);
        foreach (is_array($index) ? $index : array() as $key) {
            delete_transient((string) $key);
        }
        delete_transient($index_key);
    }

    /**
     * Clé du transient d'un lien d'annulation : dérivée de l'empreinte du
     * jeton, jamais du jeton en clair.
     */
    private static function email_cancel_key($token) {
        return 'psc_email_cancel_' . substr(psc_hash_token('email_cancel|' . (string) $token), 0, 40);
    }

    /**
     * Lien de l'avis à l'ancienne adresse : n'annule rien en GET (les
     * passerelles de sécurité des messageries suivent les liens), affiche
     * une page de confirmation dont le bouton envoie l'annulation en POST.
     */
    public static function maybe_show_email_cancel_page() {
        if (empty($_GET['psc_email_cancel']) || (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'GET')) {
            return;
        }
        $token = sanitize_text_field(wp_unslash($_GET['psc_email_cancel']));
        $title = __('Annuler le changement d’adresse e-mail', 'periscolaire-registration');

        if (!preg_match('/\A[a-f0-9]{64}\z/', $token) || get_transient(self::email_cancel_key($token)) === false) {
            self::email_cancel_page($title, '<p>' . esc_html__('Ce lien d’annulation n’est pas valide, a expiré ou a déjà été utilisé. Si vous n’êtes pas à l’origine d’un changement d’adresse, contactez la mairie.', 'periscolaire-registration') . '</p>');
        }

        $form = '<p>' . esc_html__('Une demande de changement de l’adresse de connexion de votre espace famille a été faite. Si vous n’en êtes pas à l’origine, annulez-la : votre adresse actuelle restera (ou redeviendra) l’adresse de connexion, et toutes les sessions ouvertes seront fermées.', 'periscolaire-registration') . '</p>'
            . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . wp_nonce_field('psc_cancel_email_change_link', '_wpnonce', true, false)
            . '<input type="hidden" name="action" value="psc_cancel_email_change_link">'
            . '<input type="hidden" name="psc_email_cancel" value="' . esc_attr($token) . '">'
            . '<p><button type="submit" class="button button-primary" data-testid="email-cancel-confirm">' . esc_html__('Annuler le changement d’adresse', 'periscolaire-registration') . '</button></p>'
            . '</form>';
        self::email_cancel_page($title, $form);
    }

    /**
     * Annulation demandée depuis le lien de l'avis à l'ancienne adresse.
     * Le jeton est à usage unique. Changement encore en attente : il est
     * abandonné. Déjà confirmé : l'ancienne adresse est rétablie si elle
     * est libre, et toutes les sessions du foyer sont révoquées.
     */
    public static function handle_cancel_email_change_link() {
        check_admin_referer('psc_cancel_email_change_link');
        $title = __('Annuler le changement d’adresse e-mail', 'periscolaire-registration');
        $back  = '<p><a href="' . esc_url(Psc_Mailer::form_page_url()) . '">' . esc_html__('Aller à l’espace famille', 'periscolaire-registration') . '</a></p>';

        if (!psc_rate_limit_by_ip('email_cancel_', 20, HOUR_IN_SECONDS)) {
            self::email_cancel_page($title, '<p>' . esc_html__('Trop de tentatives. Réessayez plus tard.', 'periscolaire-registration') . '</p>', 429);
        }

        $token = isset($_POST['psc_email_cancel']) ? sanitize_text_field(wp_unslash($_POST['psc_email_cancel'])) : '';
        $key   = self::email_cancel_key($token);
        $data  = preg_match('/\A[a-f0-9]{64}\z/', $token) ? get_transient($key) : false;
        if (!is_array($data) || empty($data['parent_id'])) {
            self::email_cancel_page($title, '<p>' . esc_html__('Ce lien d’annulation n’est pas valide, a expiré ou a déjà été utilisé. Si vous n’êtes pas à l’origine d’un changement d’adresse, contactez la mairie.', 'periscolaire-registration') . '</p>' . $back);
        }
        delete_transient($key); // usage unique

        global $wpdb;
        $parent = self::get_by_id((int) $data['parent_id']);
        if (!$parent) {
            self::email_cancel_page($title, '<p>' . esc_html__('Ce compte n’est plus actif. Contactez la mairie.', 'periscolaire-registration') . '</p>');
        }
        $new_hash = (string) $data['new_hash'];
        $pending  = !empty($parent->pending_email) && hash_equals($new_hash, psc_hash_token(strtolower((string) $parent->pending_email)));
        $switched = hash_equals($new_hash, psc_hash_token(strtolower((string) $parent->email)));

        if ($switched) {
            $old = (string) $data['old'];
            if (!self::identity_lock()) {
                set_transient($key, $data, psc_email_confirmation_ttl());
                self::email_cancel_page($title, '<p>' . esc_html__('Annulation momentanément impossible, merci de réessayer.', 'periscolaire-registration') . '</p>', 503);
            }
            $restored = !self::email_in_use($old, (int) $parent->id) && false !== $wpdb->update(
                psc_table('parents'),
                array('email' => $old, 'pending_email' => null, 'pending_email_token_hash' => null, 'pending_email_token_expires' => null),
                array('id' => (int) $parent->id),
                array('%s', '%s', '%s', '%s'),
                array('%d')
            );
            self::identity_unlock();
            // Sessions et liens fermés dans tous les cas : quelqu'un a
            // changé l'adresse sans l'accord de son titulaire.
            self::revoke_access((int) $parent->id);
            Psc_Audit::log('famille.email_change_restaure', array(
                'objet_type' => 'famille', 'objet_id' => (int) $parent->id, 'famille_id' => (int) $parent->id,
                'resultat' => $restored ? 'succes' : 'erreur',
                'acteur' => array('type' => 'famille', 'id' => (int) $parent->id, 'libelle' => self::actor_label((int) $parent->id, 'ancienne'), 'pour_le_compte_de' => null),
                'resume' => $restored
                    /* translators: %d: identifiant de la famille */
                    ? sprintf(__('Changement d’adresse e-mail de la famille #%d annulé depuis l’ancienne adresse : ancienne adresse rétablie, sessions révoquées.', 'periscolaire-registration'), (int) $parent->id)
                    /* translators: %d: identifiant de la famille */
                    : sprintf(__('Changement d’adresse e-mail de la famille #%d contesté depuis l’ancienne adresse : rétablissement impossible (adresse déjà utilisée), sessions révoquées.', 'periscolaire-registration'), (int) $parent->id),
            ));
            if (!$restored) {
                self::email_cancel_page($title, '<p>' . esc_html__('Le changement d’adresse avait déjà été confirmé et votre ancienne adresse ne peut pas être rétablie automatiquement. Les sessions ouvertes ont été fermées. Contactez la mairie pour retrouver l’accès à votre espace.', 'periscolaire-registration') . '</p>');
            }
            self::email_cancel_page($title, '<p>' . esc_html__('Le changement d’adresse a été annulé : votre ancienne adresse est de nouveau l’adresse de connexion. Toutes les sessions ouvertes ont été fermées ; reconnectez-vous en demandant un lien. Si vous n’êtes pas à l’origine de ce changement, prévenez la mairie.', 'periscolaire-registration') . '</p>' . $back);
        }

        if ($pending) {
            $wpdb->update(
                psc_table('parents'),
                array('pending_email' => null, 'pending_email_token_hash' => null, 'pending_email_token_expires' => null),
                array('id' => (int) $parent->id),
                array('%s', '%s', '%s'),
                array('%d')
            );
            Psc_Audit::log('famille.email_change_annule', array(
                'objet_type' => 'famille', 'objet_id' => (int) $parent->id, 'famille_id' => (int) $parent->id,
                'acteur' => array('type' => 'famille', 'id' => (int) $parent->id, 'libelle' => self::actor_label((int) $parent->id, 'ancienne'), 'pour_le_compte_de' => null),
                /* translators: %d: identifiant de la famille */
                'resume' => sprintf(__('Changement d’adresse e-mail de la famille #%d annulé depuis l’ancienne adresse.', 'periscolaire-registration'), (int) $parent->id),
            ));
            self::email_cancel_page($title, '<p>' . esc_html__('La demande de changement d’adresse a été annulée : votre adresse actuelle reste l’adresse de connexion. Si vous n’êtes pas à l’origine de cette demande, prévenez la mairie.', 'periscolaire-registration') . '</p>' . $back);
        }

        self::email_cancel_page($title, '<p>' . esc_html__('Aucun changement d’adresse n’est en cours : il a déjà été annulé ou remplacé par une autre demande.', 'periscolaire-registration') . '</p>' . $back);
    }

    /**
     * Libellé d'acteur famille pour le journal, sans nom ni e-mail
     * (RGPD-04) : « Famille #12 (titulaire) », « (second parent) »,
     * « (ancienne adresse) », ou « Famille #12 » si le rôle est inconnu.
     */
    private static function actor_label($parent_id, $role) {
        switch ($role) {
            case 'titulaire':
                /* translators: %d: identifiant de la famille */
                return sprintf(__('Famille #%d (titulaire)', 'periscolaire-registration'), (int) $parent_id);
            case 'second':
                /* translators: %d: identifiant de la famille */
                return sprintf(__('Famille #%d (second parent)', 'periscolaire-registration'), (int) $parent_id);
            case 'ancienne':
                /* translators: %d: identifiant de la famille */
                return sprintf(__('Famille #%d (ancienne adresse)', 'periscolaire-registration'), (int) $parent_id);
        }
        /* translators: %d: identifiant de la famille */
        return sprintf(__('Famille #%d', 'periscolaire-registration'), (int) $parent_id);
    }

    /** Page autonome (sans thème) du parcours d'annulation ; termine la requête. */
    private static function email_cancel_page($title, $html, $status = 200) {
        nocache_headers();
        if (!headers_sent()) header('Referrer-Policy: no-referrer');
        wp_die(
            '<h1>' . esc_html($title) . '</h1>' . wp_kses($html, array(
                'p' => array(), 'a' => array('href' => array()),
                'form' => array('method' => array(), 'action' => array()),
                'input' => array('type' => array(), 'name' => array(), 'value' => array(), 'id' => array()),
                'button' => array('type' => array(), 'class' => array(), 'data-testid' => array()),
            )),
            esc_html($title),
            array('response' => (int) $status)
        );
    }

    /**
     * Foyer dont le jeton de changement d'e-mail est valide, ou code
     * d'erreur (bad_email_token, expired_email_token). Jeton et logique
     * séparés de maybe_consume_token() (lien de connexion) : les deux ne
     * doivent jamais interférer l'un avec l'autre.
     */
    private static function email_change_target($pid, $token) {
        $parent = self::get_by_id(absint($pid));
        if (!$parent || empty($parent->pending_email_token_hash) || empty($parent->pending_email_token_expires)) {
            return 'bad_email_token';
        }
        if (strtotime($parent->pending_email_token_expires . ' UTC') < time()) {
            return 'expired_email_token';
        }
        if (!hash_equals($parent->pending_email_token_hash, psc_hash_token((string) $token))) {
            return 'bad_email_token';
        }
        return $parent;
    }

    /**
     * Lien de confirmation envoyé à la nouvelle adresse : ne bascule rien
     * en GET (les passerelles de sécurité des messageries suivent les
     * liens), affiche une page dont le bouton confirme en POST.
     */
    public static function maybe_consume_email_change() {
        if (empty($_GET['psc_email_token']) || empty($_GET['psc_pid'])
            || (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'GET')) {
            return;
        }

        $pid    = absint($_GET['psc_pid']);
        $token  = sanitize_text_field(wp_unslash($_GET['psc_email_token']));
        $target = self::email_change_target($pid, $token);
        if (!is_object($target)) {
            wp_safe_redirect(add_query_arg('psc_msg', $target, remove_query_arg(array('psc_email_token', 'psc_pid'))));
            exit;
        }

        $title = __('Confirmer la nouvelle adresse e-mail', 'periscolaire-registration');
        $form = '<p>' . esc_html(sprintf(
                /* translators: %s: nouvelle adresse e-mail */
                __('Confirmez que %s devient l’adresse de connexion de votre espace famille. Les sessions ouvertes seront fermées : vous recevrez vos prochains liens de connexion à cette adresse.', 'periscolaire-registration'),
                $target->pending_email
            )) . '</p>'
            . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . wp_nonce_field('psc_confirm_email_change', '_wpnonce', true, false)
            . '<input type="hidden" name="action" value="psc_confirm_email_change">'
            . '<input type="hidden" name="psc_pid" value="' . esc_attr((string) $pid) . '">'
            . '<input type="hidden" name="psc_email_token" value="' . esc_attr($token) . '">'
            . '<p><button type="submit" class="button button-primary" data-testid="email-change-confirm">' . esc_html__('Confirmer la nouvelle adresse', 'periscolaire-registration') . '</button></p>'
            . '</form>';
        self::email_cancel_page($title, $form);
    }

    /** Bascule de l'adresse de connexion, confirmée depuis la page du lien. */
    public static function handle_confirm_email_change() {
        check_admin_referer('psc_confirm_email_change');
        global $wpdb;

        $redirect = Psc_Mailer::form_page_url();
        $token    = isset($_POST['psc_email_token']) ? sanitize_text_field(wp_unslash($_POST['psc_email_token'])) : '';
        $parent   = self::email_change_target(isset($_POST['psc_pid']) ? absint($_POST['psc_pid']) : 0, $token);
        if (!is_object($parent)) {
            wp_safe_redirect(add_query_arg('psc_msg', $parent, $redirect));
            exit;
        }

        // Ré-vérifie l'unicité au moment de la bascule, sous le verrou
        // d'identité : une autre famille a pu prendre l'adresse entre la
        // demande et le clic sur le lien, ou la prendre en même temps.
        if (!self::identity_lock()) {
            wp_safe_redirect(add_query_arg('psc_msg', 'email_taken', $redirect));
            exit;
        }
        $taken = self::email_in_use($parent->pending_email, (int) $parent->id);
        $switched = $taken ? false : $wpdb->update(
            psc_table('parents'),
            array(
                'email'                       => $parent->pending_email,
                'pending_email'               => null,
                'pending_email_token_hash'    => null,
                'pending_email_token_expires' => null,
            ),
            array('id' => $parent->id),
            array('%s', '%s', '%s', '%s'),
            array('%d')
        );
        self::identity_unlock();
        if ($taken || false === $switched) {
            wp_safe_redirect(add_query_arg('psc_msg', 'email_taken', $redirect));
            exit;
        }

        // Changement d'identité d'accès : l'ancienne adresse peut encore
        // détenir un lien de connexion valable, et les sessions ouvertes
        // survivent au changement sans cela. Révocation durable.
        self::revoke_access((int) $parent->id);

        Psc_Audit::log('famille.email_change_confirme', array(
            'objet_type' => 'famille', 'objet_id' => $parent->id, 'famille_id' => $parent->id,
            'resume' => __('Nouvelle adresse e-mail confirmée.', 'periscolaire-registration'),
        ));

        wp_safe_redirect(add_query_arg('psc_msg', 'email_changed', $redirect));
        exit;
    }

    public static function handle_cancel_email_change() {
        check_admin_referer('psc_cancel_email_change');

        if (self::is_impersonated()) {
            wp_safe_redirect(add_query_arg('psc_msg', 'impersonation_readonly', Psc_Mailer::form_page_url()));
            exit;
        }

        // Le nonce WordPress d'un visiteur non connecté est commun à tous :
        // seul le jeton du portail rattache la demande à ce foyer.
        $parent = self::current();
        if (!$parent || !psc_verify_posted_parent_nonce('psc_cancel_email_change', $parent->id)) {
            wp_safe_redirect(Psc_Mailer::form_page_url());
            exit;
        }

        global $wpdb;
        $wpdb->update(
            psc_table('parents'),
            array('pending_email' => null, 'pending_email_token_hash' => null, 'pending_email_token_expires' => null),
            array('id' => $parent->id),
            array('%s', '%s', '%s'),
            array('%d')
        );

        wp_safe_redirect(add_query_arg(
            'psc_msg', 'email_change_cancelled',
            add_query_arg('psc_tab', 'profil', Psc_Mailer::form_page_url())
        ));
        exit;
    }

    /* ---------------- Session ---------------- */

    /**
     * Public : appelée aussi par Psc_Requests::maybe_verify() pour ouvrir
     * la session tout de suite après une validation automatique de
     * demande, sans faire attendre un second e-mail au parent.
     */
    public static function open_session($parent_id, $login_email = '') {
        $expires = time() + psc_session_ttl();
        // Identifiant propre à cette session : c'est lui qui permet de la
        // révoquer isolément à la déconnexion. Sans lui, il faudrait
        // invalider toutes les sessions du foyer d'un coup — or le compte
        // est partagé entre les deux parents, qui se retrouveraient
        // déconnectés l'un l'autre.
        $sid = bin2hex(random_bytes(9));
        // Époque de session au moment de l'ouverture : toute invalidation
        // durable du foyer (retrait du second parent, changement d'adresse
        // du titulaire) incrémente ce compteur et rend ce cookie mort,
        // quelle que soit la copie qui en subsiste (cf. psc_bump_session_epoch()).
        $epoch   = psc_session_epoch($parent_id);
        // Empreinte de l'adresse qui ouvre la session (titulaire ou second
        // parent, SEC-02) ; vide si l'appelant ne la connaît pas.
        $login   = psc_session_login_fingerprint($login_email);
        $payload = $parent_id . '|' . $expires . '|' . $sid . '|' . $epoch . '|' . $login;
        $value   = $payload . '|' . psc_sign($payload);

        setcookie(
            psc_session_cookie_name(),
            $value,
            array(
                'expires'  => $expires,
                'path'     => COOKIEPATH ?: '/',
                'domain'   => COOKIE_DOMAIN,
                'secure'   => is_ssl(),
                'httponly' => true,   // inaccessible au JavaScript
                'samesite' => 'Lax',  // limite les requêtes inter-sites
            )
        );
        $_COOKIE[psc_session_cookie_name()] = $value;
        self::reset_current_cache();
    }

    public static function close_session() {
        // Avant d'effacer le cookie du navigateur, invalider la session
        // côté serveur : supprimer le cookie ne fait qu'en retirer une
        // copie, il resterait utilisable ailleurs jusqu'à son expiration.
        $session = self::read_session_cookie();
        if ($session) {
            psc_revoke_session($session['sid'], $session['expires']);
        }

        setcookie(
            psc_session_cookie_name(),
            '',
            array(
                'expires'  => time() - 3600,
                'path'     => COOKIEPATH ?: '/',
                'domain'   => COOKIE_DOMAIN,
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            )
        );
        unset($_COOKIE[psc_session_cookie_name()]);
        self::reset_current_cache();
    }

    /**
     * Parent actuellement connecté, ou null.
     * La validité est recalculée à chaque appel : signature, expiration,
     * puis existence effective du parent en base (un parent désactivé par
     * la mairie perd immédiatement l'accès).
     */
    public static function current() {
        if (self::$current_cache !== false) return self::$current_cache;
        self::$current_cache = self::resolve_current();
        return self::$current_cache;
    }

    /** Corps de current(), sans mémorisation. */
    private static function resolve_current() {
        // La consultation mairie est une identité séparée et prioritaire :
        // ne jamais lire le cookie famille tant qu'elle est active. Un agent
        // peut ainsi dépanner un foyer depuis un navigateur où sa propre
        // session famille existe, sans l'utiliser ni la révoquer.
        if (class_exists('Psc_Impersonation')) {
            $impersonation = Psc_Impersonation::active();
            if ($impersonation) {
                $family = self::get_by_id((int) $impersonation->family_id);
                if (!$family) {
                    Psc_Impersonation::end((int) $impersonation->id, 'revoquee');
                }
                return $family;
            }
        }

        $session = self::read_session_cookie();
        if (!$session) return null;
        if (psc_session_is_revoked($session['sid'])) return null;
        // Époque de session : un foyer dont l'accès a été durablement
        // invalidé (retrait du second parent, changement d'adresse du
        // titulaire) rejette tout cookie ouvert avant l'événement — même
        // copié ailleurs, même si un cache externe a évincé la révocation
        // individuelle (cf. psc_bump_session_epoch()).
        if ($session['epoch'] !== psc_session_epoch($session['parent_id'])) return null;

        return self::get_by_id($session['parent_id']);
    }

    /**
     * Qui a ouvert la session famille courante (SEC-02) : 'titulaire'
     * (adresse `email` du foyer), 'second' (`second_parent_email`) ou ''
     * — pas de session, consultation par la mairie, session ouverte sans
     * identité, ou adresse de connexion qui n'est plus celle du foyer.
     * Recalculé à chaque appel à partir des adresses actuelles.
     *
     * @return string
     */
    public static function session_login_role() {
        if (self::is_impersonated()) return '';
        $parent = self::current();
        $session = self::read_session_cookie();
        if (!$parent || !$session || $session['login'] === '' || (int) $session['parent_id'] !== (int) $parent->id) {
            return '';
        }
        if (hash_equals(psc_session_login_fingerprint($parent->email), $session['login'])) {
            return 'titulaire';
        }
        $second = trim((string) $parent->second_parent_email);
        if ($second !== '' && hash_equals(psc_session_login_fingerprint($second), $session['login'])) {
            return 'second';
        }
        return '';
    }

    /** Vrai lorsque le foyer courant est consulté par un agent de la mairie. */
    public static function is_impersonated() {
        return class_exists('Psc_Impersonation') && Psc_Impersonation::active() !== null;
    }

    /**
     * Révocation DURABLE de l'accès d'un foyer : toutes les sessions
     * ouvertes meurent (bump d'époque) et le lien de connexion encore
     * valable est effacé — l'événement déclencheur est un changement
     * d'identité d'accès (retrait ou remplacement du second parent,
     * changement d'adresse du titulaire), jamais une simple navigation.
     *
     * @param int $parent_id
     */
    public static function revoke_access($parent_id) {
        global $wpdb;
        $parent_id = (int) $parent_id;
        if (!$parent_id) return;

        psc_bump_session_epoch($parent_id);

        $wpdb->update(
            psc_table('parents'),
            array('token_hash' => null, 'token_expires' => null),
            array('id' => $parent_id),
            array('%s', '%s'),
            array('%d')
        );
    }

    /**
     * Décode le cookie de session et en vérifie la signature et la date.
     *
     * Ne dit rien du parent : c'est current() qui va le chercher en base.
     * Isolé ici parce que la déconnexion a besoin de l'identifiant de
     * session sans avoir à charger le foyer.
     *
     * Seul le format courant est lu : les formats antérieurs (3, 4 et 5
     * champs) sont échus depuis le déploiement de SEC-07, une session ne
     * vivant que douze heures.
     *
     * @return array{parent_id:string,expires:int,sid:string,epoch:int,login:string}|null
     */
    protected static function read_session_cookie() {
        $name = psc_session_cookie_name();
        if (empty($_COOKIE[$name])) return null;

        $raw   = sanitize_text_field(wp_unslash($_COOKIE[$name]));
        $parts = explode('|', $raw);

        // pid|expires|sid|epoch|login|signature, où login est l'empreinte
        // de l'adresse de connexion (SEC-02).
        if (count($parts) !== 6) return null;
        list($pid, $expires, $sid, $epoch, $login, $sig) = $parts;
        $payload = $pid . '|' . $expires . '|' . $sid . '|' . $epoch . '|' . $login;

        if (!hash_equals(psc_sign($payload), $sig)) return null;
        if ((int) $expires < time()) return null;

        return array(
            'parent_id' => $pid,
            'expires'   => (int) $expires,
            'sid'       => $sid,
            'epoch'     => (int) $epoch,
            'login'     => (string) $login,
        );
    }

    public static function handle_logout() {
        check_admin_referer('psc_logout');
        // Un lien (GET) ou un formulaire tiers ne déconnecte pas une
        // famille : POST et jeton du portail de son foyer exigés.
        $parent = self::current();
        $is_post = isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST';
        if (!$is_post || ($parent && !self::is_impersonated() && !psc_verify_posted_parent_nonce('psc_logout', $parent->id))) {
            wp_safe_redirect(Psc_Mailer::form_page_url());
            exit;
        }
        if (self::is_impersonated()) {
            $family_id = Psc_Impersonation::stop_current('manuel');
            wp_safe_redirect(add_query_arg(
                array('page' => 'psc_parents', 'edit' => $family_id, 'psc_msg' => 'impersonation_stopped'),
                admin_url('admin.php')
            ));
            exit;
        }
        self::close_session();
        wp_safe_redirect(add_query_arg('psc_msg', 'logged_out', Psc_Mailer::form_page_url()));
        exit;
    }

    /* ---------------- Administration ---------------- */

    public static function create($email, $nom = '', $extra = array()) {
        global $wpdb;

        $email = strtolower(sanitize_email($email));
        if (!is_email($email)) {
            return new WP_Error('psc_bad_email', __('Adresse e-mail invalide.', 'periscolaire-registration'));
        }
        if (!self::identity_lock()) {
            return new WP_Error('psc_identity_busy', __('Enregistrement momentanément impossible, merci de réessayer.', 'periscolaire-registration'));
        }
        try {
            return self::insert_family($email, $nom, $extra);
        } finally {
            self::identity_unlock();
        }
    }

    /** Corps de create(), exécuté sous le verrou d'identité. */
    private static function insert_family($email, $nom, $extra) {
        global $wpdb;

        if (self::email_in_use($email)) {
            return new WP_Error('psc_exists', __('Cette adresse est déjà enregistrée.', 'periscolaire-registration'));
        }
        $second_email = strtolower(trim((string) ($extra['second_parent_email'] ?? '')));
        if ($second_email !== '' && $second_email === $email) {
            return new WP_Error('psc_second_parent_email_same', __('L’adresse du second parent doit être différente de celle du titulaire.', 'periscolaire-registration'));
        }
        if ($second_email !== '' && self::email_in_use($second_email)) {
            return new WP_Error('psc_second_parent_email_taken', __('Cette adresse e-mail est déjà utilisée par un autre foyer.', 'periscolaire-registration'));
        }

        $payment_mode = ($extra['payment_mode'] ?? '') === 'prelevement' ? 'prelevement' : 'autre';

        // Chiffrement AVANT toute écriture : une indisponibilité des
        // primitives refuse la création plutôt que d'enregistrer l'IBAN
        // en clair (cf. psc_encrypt()).
        $sepa_iban_enc = psc_encrypt($extra['sepa_iban'] ?? null);
        if (is_wp_error($sepa_iban_enc)) {
            return $sepa_iban_enc;
        }

        $data = array(
            'email'                      => $email,
            'nom'                        => mb_substr(sanitize_text_field($nom), 0, 190),
            'prenom'                     => mb_substr(sanitize_text_field($extra['prenom'] ?? ''), 0, 190),
            // Déjà normalisés par l'appelant (psc_valid_phone()).
            'telephone_mobile'           => mb_substr(sanitize_text_field($extra['telephone_mobile'] ?? ''), 0, 40) ?: null,
            'telephone_fixe'             => mb_substr(sanitize_text_field($extra['telephone_fixe'] ?? ''), 0, 40) ?: null,
            'adresse'                    => mb_substr(sanitize_text_field($extra['adresse'] ?? ''), 0, 255),
            'code_postal'                => mb_substr(sanitize_text_field($extra['code_postal'] ?? ''), 0, 10),
            'ville'                      => mb_substr(sanitize_text_field($extra['ville'] ?? ''), 0, 100),
            'active'                     => 1,
            'payment_mode'               => $payment_mode,
            'sepa_iban'                  => $sepa_iban_enc,
            'sepa_bic'                   => $extra['sepa_bic'] ?? null,
            'sepa_titulaire'             => mb_substr(sanitize_text_field($extra['sepa_titulaire'] ?? ''), 0, 190) ?: null,
            'sepa_adresse'               => mb_substr(sanitize_text_field($extra['sepa_adresse'] ?? ''), 0, 255) ?: null,
            'sepa_code_postal'           => mb_substr(sanitize_text_field($extra['sepa_code_postal'] ?? ''), 0, 10) ?: null,
            'sepa_ville'                 => mb_substr(sanitize_text_field($extra['sepa_ville'] ?? ''), 0, 100) ?: null,
            'sepa_mandate_ref'           => $extra['sepa_mandate_ref'] ?? null,
            'reglement_accepted_at'      => $extra['reglement_accepted_at'] ?? null,
            'reglement_version_id'       => isset($extra['reglement_version_id']) ? (int) $extra['reglement_version_id'] : null,
            'sepa_reglement_accepted_at' => $extra['sepa_reglement_accepted_at'] ?? null,
            'sepa_reglement_version_id'  => isset($extra['sepa_reglement_version_id']) ? (int) $extra['sepa_reglement_version_id'] : null,
            // Second parent facultatif : jamais revalidé ici, l'appelant
            // (ex. Psc_Requests::approve_request()) est responsable du
            // format — mêmes conventions que sepa_iban/sepa_bic ci-dessus.
            'second_parent_prenom'       => mb_substr(sanitize_text_field($extra['second_parent_prenom'] ?? ''), 0, 190) ?: null,
            'second_parent_nom'          => mb_substr(sanitize_text_field($extra['second_parent_nom'] ?? ''), 0, 190) ?: null,
            'second_parent_email'        => $second_email !== '' ? $second_email : null,
            'second_parent_telephone'    => $extra['second_parent_telephone'] ?? null,
            // Laisser à null (défaut) déclenche la popin de découverte à la
            // première connexion, cf. Psc_Frontend_Profil::handle_parent_dismiss_onboarding()
            // et templates/frontend-portal.php. Un appelant peut passer une
            // date explicite pour créer un foyer déjà "onboardé" (ex. seeds
            // de test dont ce n'est pas l'objet).
            'onboarding_seen_at'         => $extra['onboarding_seen_at'] ?? null,
            'created_at'                 => current_time('mysql'),
        );

        $inserted = $wpdb->insert(psc_table('parents'), $data);
        if (false === $inserted) {
            return new WP_Error('psc_create_failed', __('Création du foyer impossible.', 'periscolaire-registration'));
        }

        $new_id = (int) $wpdb->insert_id;
        Psc_Audit::log('famille.creation', array(
            'objet_type' => 'famille', 'objet_id' => $new_id, 'famille_id' => $new_id,
            // IBAN en clair ici (avant chiffrement au-dessus) : c'est la seule
            // valeur exploitable par le masquage de psc_audit_redact_diff() —
            // celle stockée en base est un chiffré, pas un IBAN.
            'apres' => array(
                'email' => $email, 'nom' => $data['nom'], 'prenom' => $data['prenom'],
                'adresse' => $data['adresse'], 'code_postal' => $data['code_postal'], 'ville' => $data['ville'],
                'active' => 1, 'payment_mode' => $payment_mode,
                'sepa_iban' => isset($extra['sepa_iban']) ? $extra['sepa_iban'] : null,
                'second_parent_nom' => $data['second_parent_nom'], 'second_parent_prenom' => $data['second_parent_prenom'],
                'second_parent_email' => $data['second_parent_email'], 'second_parent_telephone' => $data['second_parent_telephone'],
            ),
            /* translators: %d: identifiant de la famille */
            'resume' => sprintf(__('Famille #%d créée.', 'periscolaire-registration'), $new_id),
        ));

        return $new_id;
    }

    /**
     * @param int        $parent_id
     * @param array      $data
     * @param array|null $acteur Acteur imposé au journal (cf. Psc_Audit::log()),
     *                           pour une écriture faite hors session (lien de
     *                           désinscription des menus) ; null = détecté.
     */
    public static function update($parent_id, $data, $acteur = null) {
        // L'adresse du second parent est une identité de connexion :
        // vérification et écriture sous le verrou d'identité.
        if (!array_key_exists('second_parent_email', (array) $data)) {
            return self::write_update($parent_id, $data, $acteur);
        }
        if (!self::identity_lock()) {
            return new WP_Error('psc_identity_busy', __('Enregistrement momentanément impossible, merci de réessayer.', 'periscolaire-registration'));
        }
        try {
            return self::write_update($parent_id, $data, $acteur);
        } finally {
            self::identity_unlock();
        }
    }

    /** Corps de update() ; sous le verrou d'identité quand l'adresse du second parent change. */
    private static function write_update($parent_id, $data, $acteur = null) {
        global $wpdb;
        $parent_id = absint($parent_id);
        if (!$parent_id) return false;

        $before_row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . psc_table('parents') . ' WHERE id = %d', $parent_id));

        $allowed = array(
            'nom'                   => 190,
            'prenom'                => 190,
            'telephone_mobile'      => 40,
            'telephone_fixe'        => 40,
            'adresse'               => 255,
            'code_postal'           => 10,
            'ville'                 => 100,
            'sepa_titulaire'        => 190,
            'sepa_adresse'          => 255,
            'sepa_code_postal'      => 10,
            'sepa_ville'            => 100,
            'second_parent_prenom'  => 190,
            'second_parent_nom'     => 190,
        );
        $set     = array();
        $formats = array();
        foreach ($allowed as $field => $max) {
            if (array_key_exists($field, $data)) {
                $val = mb_substr(sanitize_text_field((string) $data[$field]), 0, $max);
                $set[$field] = $val !== '' ? $val : null;
                $formats[]   = '%s';
            }
        }

        // Champs à validation dédiée (pas de simple sanitize_text_field).
        if (array_key_exists('payment_mode', $data)) {
            $set['payment_mode'] = ($data['payment_mode'] === 'prelevement') ? 'prelevement' : 'autre';
            $formats[] = '%s';
        }
        if (array_key_exists('menu_emails', $data)) {
            $set['menu_emails'] = $data['menu_emails'] ? 1 : 0;
            $formats[] = '%d';
        }
        if (array_key_exists('sepa_iban', $data)) {
            $has_iban = $data['sepa_iban'] !== '' && $data['sepa_iban'] !== null;
            $iban = $has_iban ? psc_valid_iban($data['sepa_iban']) : null;
            if ($has_iban && $iban === false) return new WP_Error('psc_bad_iban', __('IBAN invalide.', 'periscolaire-registration'));
            // Échec de chiffrement = enregistrement refusé (jamais en clair).
            $iban_enc = psc_encrypt($iban);
            if (is_wp_error($iban_enc)) return $iban_enc;
            $set['sepa_iban'] = $iban_enc;
            $formats[] = '%s';
        }
        if (array_key_exists('sepa_bic', $data)) {
            $bic = !empty($data['sepa_bic']) ? psc_valid_bic($data['sepa_bic']) : null;
            if (!empty($data['sepa_bic']) && !$bic) return new WP_Error('psc_bad_bic', __('BIC invalide.', 'periscolaire-registration'));
            $set['sepa_bic'] = $bic;
            $formats[] = '%s';
        }
        // Second parent : chaque champ reste facultatif, mais un format
        // invalide (s'il est renseigné) est rejeté plutôt qu'enregistré tel quel.
        if (array_key_exists('second_parent_email', $data)) {
            $raw_email = trim((string) $data['second_parent_email']);
            if ($raw_email !== '' && !is_email($raw_email)) {
                return new WP_Error('psc_bad_second_parent_email', __('E-mail du second parent invalide.', 'periscolaire-registration'));
            }
            $normalized_email = $raw_email !== '' ? strtolower(sanitize_email($raw_email)) : '';
            // email_in_use() exclut le foyer courant : l'égalité avec le
            // titulaire du même foyer, refusée à la création, l'est aussi ici.
            if ($normalized_email !== '' && $before_row && $normalized_email === strtolower((string) $before_row->email)) {
                return new WP_Error('psc_second_parent_email_same', __('L’adresse du second parent doit être différente de celle du titulaire.', 'periscolaire-registration'));
            }
            // Le second parent se connecte avec cette adresse (cf.
            // get_by_email()) : elle doit rester unique tous foyers
            // confondus, sinon une même adresse pointerait vers deux
            // comptes différents selon qui se connecte le premier.
            if ($normalized_email !== '' && self::email_in_use($normalized_email, $parent_id)) {
                return new WP_Error('psc_second_parent_email_taken', __('Cette adresse e-mail est déjà utilisée par un autre foyer.', 'periscolaire-registration'));
            }
            $set['second_parent_email'] = $normalized_email !== '' ? $normalized_email : null;
            $formats[] = '%s';
        }
        if (array_key_exists('second_parent_telephone', $data)) {
            $raw_phone = trim((string) $data['second_parent_telephone']);
            $phone     = $raw_phone !== '' ? psc_valid_phone($raw_phone) : null;
            if ($raw_phone !== '' && !$phone) {
                return new WP_Error('psc_bad_second_parent_phone', __('Téléphone du second parent invalide.', 'periscolaire-registration'));
            }
            $set['second_parent_telephone'] = $phone;
            $formats[] = '%s';
        }

        if (array_key_exists('sepa_country', $data)) {
            $country = strtoupper(trim((string) $data['sepa_country']));
            if (!preg_match('/\A[A-Z]{2}\z/', $country)) return new WP_Error('psc_bad_country', __('Pays du titulaire invalide : utilisez un code ISO de deux lettres.', 'periscolaire-registration'));
            $set['sepa_country'] = $country;
            $formats[] = '%s';
        }

        // Champs générés côté serveur (pas de saisie libre à nettoyer).
        foreach (array('sepa_mandate_ref', 'reglement_accepted_at', 'sepa_reglement_accepted_at') as $field) {
            if (array_key_exists($field, $data)) {
                $set[$field] = $data[$field] ?: null;
                $formats[]   = '%s';
            }
        }
        foreach (array('reglement_version_id', 'sepa_reglement_version_id') as $field) {
            if (array_key_exists($field, $data)) {
                $set[$field] = $data[$field] ? (int) $data[$field] : null;
                $formats[]   = '%d';
            }
        }

        if (empty($set)) return false;

        $result = $wpdb->update(psc_table('parents'), $set, array('id' => $parent_id), $formats, array('%d'));

        if ($result !== false && $before_row) {
            // $set contient parfois des colonnes hors liste blanche (référence
            // de mandat, dates d'acceptation…) : psc_audit_redact_diff() les
            // ignore silencieusement (fail-closed), inutile de les filtrer ici.
            $avant = array();
            $apres = array();
            foreach ($set as $field => $value) {
                if ($field === 'sepa_iban') {
                    // La colonne porte un chiffré : seule la valeur en clair
                    // (déjà validée plus haut dans $iban) est exploitable par
                    // le masquage de psc_audit_redact_diff().
                    $avant[$field] = psc_read_iban($before_row);
                    $apres[$field] = isset($iban) ? $iban : null;
                    continue;
                }
                $avant[$field] = isset($before_row->$field) ? $before_row->$field : null;
                $apres[$field] = $value;
            }
            Psc_Audit::log('famille.modification', array(
                'objet_type' => 'famille', 'objet_id' => $parent_id, 'famille_id' => $parent_id,
                'avant' => $avant, 'apres' => $apres, 'acteur' => $acteur,
            ));
        }

        return $result;
    }

    public static function all() {
        global $wpdb;
        $t = psc_table('parents');
        return $wpdb->get_results("SELECT * FROM $t ORDER BY nom, email");
    }
}
