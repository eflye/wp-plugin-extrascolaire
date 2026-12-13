<?php
/**
 * Script de vérification autonome — sessions des familles (identité de
 * connexion, changement d'adresse, signature), demandes d'inscription et
 * accès des intervenants, en conditions WP-CLI réelles. Les e-mails sont
 * interceptés (pre_wp_mail), les redirections et wp_die() sont capturés
 * pour lire la réponse sans terminer le processus.
 *
 * Origine : audit du 14/10/2026, lot 1.
 * Les références SEC-*, RGPD-*, PERF-*, PRA-* renvoient à AUDIT.md.
 *
 * Vérifie :
 *  - SEC-02 : identité de connexion de la session (titulaire, second
 *    parent, empreinte étrangère, falsification ; formats de cookie
 *    antérieurs refusés, SAU-12) ; changement d'adresse refusé au second parent et à
 *    une session sans identité, sans rien enregistrer ; accepté pour le
 *    titulaire, avec avis à l'ancienne adresse ; lien d'annulation : page
 *    de confirmation en GET (rien n'est annulé), annulation en POST,
 *    usage unique, rétablissement de l'ancienne adresse après
 *    confirmation, avec révocation des sessions.
 *  - SEC-01 : une soumission anonyme ne réécrit jamais une demande ; une
 *    demande en attente de la mairie reste intacte (réponse identique) ;
 *    les demandes non confirmées de la même adresse ne disparaissent qu'à
 *    la confirmation de l'une d'elles.
 *  - RGPD-03/L1 : coordonnées bancaires d'une demande effacées au refus
 *    et à la validation (IBAN, BIC, titulaire, adresse du compte).
 *  - RGPD-01/L1 : une demande en attente de la mairie depuis plus de 180
 *    jours est purgée par cleanup(), pas une plus récente.
 *  - SEC-03 : écran intervenants — session révoquée dès que l'intervenant
 *    est désactivé, code de moins de 8 caractères refusé à la création ou
 *    à la modification (code existant conservé), identifiant obligatoire,
 *    plafond d'échecs par intervenant toutes adresses confondues.
 *  - SAC-02 : blocage d'un intervenant depuis une adresse IP sans le
 *    bloquer ailleurs, blocage partout au plafond, une ligne de journal
 *    par blocage, levée par la mairie sur toutes les adresses.
 *  - RGPD-06 : liste intervenants — allergies et régime (INT-05) transmis
 *    seulement pour un enfant attendu au midi, personnes autorisées seulement sur demande
 *    (semaine en cours).
 *  - SEC-07 : avec une clé hors base, sessions et jetons du portail sont
 *    signés avec elle ; un cookie signé avec le sel en base est refusé.
 *  - SEC-10 : au plus 3 demandes de changement d'adresse par jour et par
 *    foyer ; la 4e est refusée sans e-mail (email_change_rate).
 *  - PERF-07 : sans objet depuis 4.20.0 (RGPD-10) — le rapprochement des
 *    allergies a été supprimé avec le texte libre ; vérifié absent.
 *  - PRA-18 : en consultation mairie, la lecture AJAX du planning ne crée
 *    pas d'année scolaire (ensure_default() non appelé).
 *  - PRA-14/L1 : purge des demandes non confirmées au seuil de 7 jours
 *    calculé en heure du site, comme created_at.
 *  - RGPD-04/L1 : les lignes du journal écrites pour le foyer de test ne
 *    contiennent ni e-mail ni nom (résumé et libellé d'acteur).
 *  - CPT-09 : désactiver puis réactiver une famille révoque sa session, son
 *    lien de connexion et ses jetons de notification.
 *  - SAC-05 : déconnexion et annulation du changement d'adresse refusées
 *    en GET ou sans jeton du portail.
 *  - SAU-06 : au plus 20 échecs de connexion anonymes journalisés par
 *    adresse IP et par heure, un seul refus de lien.
 *  - SAU-09 : un cookie famille ne vaut pas cookie de consultation ; une
 *    consultation n'est close que par sa propre échéance.
 *  - SAU-10 : l'ancien code partagé et ses sessions n'ouvrent plus rien ;
 *    une session vit au plus 12 h depuis le
 *    déverrouillage, renouvellements compris.
 *  - SAU-11 : l'incrément d'époque d'un foyer n'efface pas celui d'un
 *    autre écrit entre-temps.
 *  - SAU-02 : une adresse de second parent déjà inscrite reçoit la même
 *    réponse qu'une autre ; le conflit est signalé sur l'écran de
 *    validation (Psc_Requests::second_parent_conflict()).
 *  - SAU-02 : les e-mails des formulaires publics (lien de connexion,
 *    confirmation d'une demande) partent après la réponse ; avec un relais
 *    SMTP simulé lent, l'écart de temps de réponse entre une adresse
 *    inscrite et une adresse inconnue est mesuré avant et après.
 *
 * Usage :
 *   wp --require=bin/verify-sessions-demandes.php verify-sessions-demandes
 *
 * Crée puis supprime ses propres foyers (adresses @example.invalid). Les
 * lignes du journal d'audit, chaîné et en ajout seul, restent.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

if (!class_exists('Psc_Verify_Sessions_Demandes_Stop')) {
    class Psc_Verify_Sessions_Demandes_Stop extends Exception {
        public $kind;
        public $status;
        public function __construct($kind, $message, $status = 0) {
            parent::__construct((string) $message);
            $this->kind = (string) $kind;
            $this->status = (int) $status;
        }
    }
}

WP_CLI::add_command('verify-sessions-demandes', function () {

    if (!class_exists('Psc_Parents')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    global $wpdb;
    $t_par = psc_table('parents');
    $emails = array(
        'titulaire' => 'verify-sessions-titulaire@example.invalid',
        'second'    => 'verify-sessions-second@example.invalid',
        'nouvelle'  => 'verify-sessions-nouvelle@example.invalid',
        'autre'     => 'verify-sessions-autre@example.invalid',
        'occupant'  => 'verify-sessions-occupant@example.invalid',
        'demande'   => 'verify-sessions-demande@example.invalid',
        'sepa_refus' => 'verify-sessions-sepa-refus@example.invalid',
        'sepa_ok'    => 'verify-sessions-sepa-ok@example.invalid',
        'sidscm'     => 'verify-sessions-sidscm@example.invalid',
        'perf1'      => 'verify-sessions-perf1@example.invalid',
        'perf2'      => 'verify-sessions-perf2@example.invalid',
        'perf3'      => 'verify-sessions-perf3@example.invalid',
        'sau02'      => 'verify-sessions-sau02@example.invalid',
    );
    $t_req = psc_table('requests');
    $purge_requests = function () use ($wpdb, $emails, $t_req) {
        foreach (array('demande', 'sepa_refus', 'sepa_ok', 'perf1', 'perf2', 'perf3', 'sau02') as $k) {
            foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $t_req WHERE email = %s", $emails[$k])) as $rid) {
                Psc_Assurances::delete_pending_files((int) $rid);
                $wpdb->delete($t_req, array('id' => (int) $rid));
            }
        }
        // Foyer créé par la validation automatique (RGPD-03/L1).
        $fid = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . psc_table('parents') . ' WHERE email = %s', $emails['sepa_ok']));
        if ($fid) Psc_Admin_Familles::delete_family($fid);
    };
    $purge_requests();

    // Liens d'annulation (SEC-02) émis pour les foyers de test : transients
    // à supprimer, leur valeur porte l'ancienne adresse de test.
    $purge_transients = function () use ($wpdb) {
        $names = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s",
            $wpdb->esc_like('_transient_psc_email_cancel_') . '%',
            '%' . $wpdb->esc_like('verify-sessions-') . '%'
        ));
        foreach ($names as $name) delete_transient(substr($name, strlen('_transient_')));
    };
    $purge_transients();

    // Registre des intervenants : seuls les intervenants nommés ouvrent
    // l'écran (SAU-10). Les intervenants de test laissés par un run
    // interrompu (erreur fatale, qui contourne finally) sont d'abord
    // retirés, puis la valeur d'origine est sauvegardée et restaurée à
    // l'identique en fin de run, y compris sur erreur fatale (shutdown).
    $test_intervenants = array('Verif Court', 'Verif Long');
    $leftover = get_option('psc_sidscm_intervenants', null);
    if (is_array($leftover)) {
        $clean = array_values(array_filter($leftover, function ($row) use ($test_intervenants) {
            return !(is_array($row) && in_array($row['nom'] ?? '', $test_intervenants, true));
        }));
        if (count($clean) !== count($leftover)) {
            if ($clean) update_option('psc_sidscm_intervenants', $clean); else delete_option('psc_sidscm_intervenants');
        }
    }
    $saved_auto = get_option('psc_auto_approve_requests', null);
    $saved_intervenants = get_option('psc_sidscm_intervenants', null);
    $saved_shared = get_option('psc_sidscm_access_code', null);
    $options_restored = false;
    $restore_options = function () use (&$options_restored, $saved_intervenants, $saved_auto, $saved_shared) {
        if ($options_restored) return;
        $options_restored = true;
        if ($saved_intervenants === null) delete_option('psc_sidscm_intervenants'); else update_option('psc_sidscm_intervenants', $saved_intervenants);
        if ($saved_shared === null) delete_option('psc_sidscm_access_code'); else update_option('psc_sidscm_access_code', $saved_shared);
        if ($saved_auto === null) delete_option('psc_auto_approve_requests'); else update_option('psc_auto_approve_requests', $saved_auto);
    };
    register_shutdown_function($restore_options);

    $purge = function () use ($wpdb, $emails, $t_par) {
        foreach ($emails as $e) {
            $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $t_par WHERE email = %s OR second_parent_email = %s OR pending_email = %s", $e, $e, $e));
            foreach ($ids as $id) {
                $wpdb->delete($t_par, array('id' => (int) $id));
                $epochs = get_option('psc_session_epoch', array());
                if (is_array($epochs) && isset($epochs[(int) $id])) {
                    unset($epochs[(int) $id]);
                    update_option('psc_session_epoch', $epochs, false);
                }
            }
        }
    };
    $purge();

    $failures = array();
    $checks = 0;
    $check = function ($condition, $label) use (&$failures, &$checks) {
        $checks++;
        if (!$condition) $failures[] = $label;
    };

    $mails = array();
    $capture_mail = function ($null, $atts) use (&$mails) { $mails[] = $atts; return true; };
    $redirect = function ($location) { throw new Psc_Verify_Sessions_Demandes_Stop('redirect', $location, 302); };
    $die_handler = function () {
        return function ($message, $title = '', $args = array()) {
            $status = is_array($args) && isset($args['response']) ? (int) $args['response'] : 500;
            throw new Psc_Verify_Sessions_Demandes_Stop('die', is_scalar($message) ? (string) $message : '', $status);
        };
    };
    add_filter('pre_wp_mail', $capture_mail, 10, 2);
    // WP-CLI signale chaque redirection par un avertissement : la capture
    // ci-dessous la remplace.
    remove_all_filters('wp_redirect');
    add_filter('wp_redirect', $redirect, 99);
    add_filter('wp_die_handler', $die_handler, 99);
    add_filter('psc_rate_limit_enabled', '__return_false', 99);

    /**
     * Exécute un callable qui se termine par une redirection ou wp_die().
     * Les tâches repoussées après la réponse (psc_after_response(),
     * SAU-02) s'exécutent ensuite, comme à la fin d'une vraie requête —
     * sauf $after_response faux, pour observer la réponse seule.
     */
    $run = function (callable $fn, $after_response = true) {
        ob_start();
        try {
            $fn();
            ob_end_clean();
            $result = array('kind' => 'return', 'value' => '', 'status' => 0);
        } catch (Psc_Verify_Sessions_Demandes_Stop $stop) {
            ob_end_clean();
            $result = array('kind' => $stop->kind, 'value' => $stop->getMessage(), 'status' => $stop->status);
        }
        if ($after_response) psc_after_response_run();
        return $result;
    };
    $msg_of = function (array $r) {
        $q = array();
        parse_str((string) parse_url($r['value'], PHP_URL_QUERY), $q);
        return isset($q['psc_msg']) ? $q['psc_msg'] : '';
    };
    /** Cookie de session tel que l'émet Psc_Parents::open_session(). */
    $use_session = function ($pid, $login_email) {
        @Psc_Parents::open_session($pid, $login_email); // setcookie() sans en-têtes en CLI
    };
    $set_cookie = function ($value) {
        $_COOKIE[psc_session_cookie_name()] = $value;
        Psc_Parents::reset_current_cache();
    };
    $profile_post = function ($pid, $email) use ($run) {
        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $_REQUEST = array(
            'action'      => 'psc_parent_update_profile',
            '_wpnonce'    => wp_create_nonce('psc_parent_update_profile'),
            'psc_nonce'   => psc_parent_nonce('psc_parent_update_profile', $pid),
            'profil_nom'  => 'Verifsessions',
            'profil_prenom' => 'Verification',
            // Coordonnées exigées à l'enregistrement du profil (FAM-06).
            'profil_adresse'     => '1 rue de la Verification',
            'profil_code_postal' => '95000',
            'profil_ville'       => 'Montgeroult',
            'profil_email'  => $email,
        );
        return $run(function () { do_action('admin_post_nopriv_psc_parent_update_profile'); });
    };
    $parent_row = function ($pid) use ($wpdb, $t_par) {
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_par WHERE id = %d", $pid));
    };
    $cancel_token_of = function (array $mails, $to) {
        foreach ($mails as $m) {
            $dest = is_array($m['to']) ? $m['to'][0] : $m['to'];
            if (strcasecmp($dest, $to) === 0 && preg_match('/psc_email_cancel=([a-f0-9]{64})/', (string) $m['message'], $mm)) return $mm[1];
        }
        return '';
    };
    $confirm_token_of = function (array $mails, $to) {
        foreach ($mails as $m) {
            $dest = is_array($m['to']) ? $m['to'][0] : $m['to'];
            if (strcasecmp($dest, $to) === 0 && preg_match('/psc_email_token=([a-f0-9]{64})/', (string) $m['message'], $mm)) return $mm[1];
        }
        return '';
    };
    /** Lien de confirmation de la nouvelle adresse : page en GET, bascule en POST (SAU-05). */
    $confirm_post = function ($pid, $token) use ($run) {
        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = array();
        $_POST = $_REQUEST = array(
            'action'          => 'psc_confirm_email_change',
            '_wpnonce'        => wp_create_nonce('psc_confirm_email_change'),
            'psc_pid'         => (string) $pid,
            'psc_email_token' => $token,
        );
        return $run(function () { do_action('admin_post_nopriv_psc_confirm_email_change'); });
    };
    $cancel_post = function ($token) use ($run) {
        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = array();
        $_POST = $_REQUEST = array(
            'action'           => 'psc_cancel_email_change_link',
            '_wpnonce'         => wp_create_nonce('psc_cancel_email_change_link'),
            'psc_email_cancel' => $token,
        );
        return $run(function () { do_action('admin_post_nopriv_psc_cancel_email_change_link'); });
    };

    /** Soumission publique du formulaire d'inscription (anonyme). */
    $submit_request = function ($nom, $email_key = 'demande', $sepa = false, $after_response = true, array $extra = array()) use ($run, $emails) {
        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = array();
        $_POST = $_REQUEST = array(
            'action'             => 'psc_submit_request',
            '_wpnonce'           => wp_create_nonce('psc_submit_request'),
            'req_email'          => $emails[$email_key],
            'req_nom'            => $nom,
            'req_prenom'         => 'Verification',
            'req_telephone'      => '0612345678',
            'req_adresse'        => '1 rue de la Mairie',
            'req_code_postal'    => '95000',
            'req_ville'          => 'Montgeroult',
            'child_nom_0'        => $nom,
            'child_prenom_0'     => 'Enfant',
            'child_classe_0'     => 'CP',
            'child_naissance_0'  => (string) ((int) gmdate('Y') - 7) . '-03-15',
            'reglement_accepted' => '1',
            'payment_mode'       => 'autre',
        );
        if ($sepa) {
            $_POST += array(
                'payment_mode'            => 'prelevement',
                'sepa_reglement_accepted' => '1',
                'sepa_titulaire'          => 'Titulaire Verification',
                'sepa_adresse'            => '1 rue de la Mairie',
                'sepa_code_postal'        => '95000',
                'sepa_ville'              => 'Montgeroult',
                'sepa_iban'               => 'FR7630006000011234567890189',
                'sepa_bic'                => 'BNPAFRPP',
            );
            $_POST['payment_mode'] = 'prelevement';
            $_REQUEST = $_POST;
        }
        if ($extra) {
            $_POST = $_REQUEST = array_merge($_POST, $extra);
        }
        return $run(function () { do_action('admin_post_nopriv_psc_submit_request'); }, $after_response);
    };
    $verify_token_of = function (array $mails) {
        foreach (array_reverse($mails) as $m) {
            if (preg_match('/psc_req=(\d+)&psc_vtoken=([a-f0-9]{64})/', html_entity_decode((string) $m['message']), $mm)) return array((int) $mm[1], $mm[2]);
        }
        return array(0, '');
    };

    try {
        /* ---------- SEC-01 : demandes d'inscription ---------- */
        update_option('psc_auto_approve_requests', 0);
        $mails = array();
        $r = $submit_request('Premiere');
        $check($msg_of($r) === 'request_sent', 'SEC-01 : première soumission → ' . $r['kind'] . ' ' . $msg_of($r));
        list($first_id, $first_token) = $verify_token_of($mails);
        $first_before = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_req WHERE id = %d", $first_id));
        $check($first_id > 0 && $first_before && $first_before->status === 'unverified', 'SEC-01 données : première demande absente');

        $mails = array();
        $r = $submit_request('Tiers');
        list($second_id, $second_token) = $verify_token_of($mails);
        $first_after = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_req WHERE id = %d", $first_id));
        $check($second_id > 0 && $second_id !== $first_id, 'SEC-01 : la deuxième soumission n’a pas créé de nouvelle demande');
        $check($first_after && $first_after->nom === 'Premiere' && $first_after->verify_hash === $first_before->verify_hash, 'SEC-01 : la demande non confirmée existante a été réécrite');

        // Confirmation de la première : elle remplace la seconde.
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = array('psc_req' => (string) $first_id, 'psc_vtoken' => $first_token);
        $r = $run(function () { Psc_Requests::maybe_verify(); });
        $check($msg_of($r) === 'verified', 'SEC-01 : confirmation → ' . $msg_of($r));
        $check($wpdb->get_var($wpdb->prepare("SELECT status FROM $t_req WHERE id = %d", $first_id)) === 'pending', 'SEC-01 : demande confirmée non passée en attente');
        $check((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_req WHERE id = %d", $second_id)) === 0, 'SEC-01 : demande non confirmée concurrente conservée après confirmation');

        // SAU-05 : lien rejoué (passerelle de messagerie puis parent) sans effet.
        $mails = array();
        $r = $run(function () { Psc_Requests::maybe_verify(); });
        $check($msg_of($r) === 'already_verified', 'SAU-05 : second passage du lien de confirmation → ' . $msg_of($r));
        $check(count($mails) === 0, 'SAU-05 : second passage → ' . count($mails) . ' e-mail(s) envoyé(s)');
        $check($wpdb->get_var($wpdb->prepare("SELECT status FROM $t_req WHERE id = %d", $first_id)) === 'pending', 'SAU-05 : second passage a modifié la demande');
        $_GET = array('psc_req' => (string) $first_id, 'psc_vtoken' => str_repeat('0', 64));
        $r = $run(function () { Psc_Requests::maybe_verify(); });
        $check($msg_of($r) === 'bad_verify', 'SAU-05 : jeton faux sur une demande confirmée → ' . $msg_of($r));
        $_GET = array('psc_req' => (string) $first_id, 'psc_vtoken' => $first_token);

        // Demande en attente de la mairie : une nouvelle soumission ne change rien.
        $before = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_req WHERE id = %d", $first_id), ARRAY_A);
        $mails = array();
        $r = $submit_request('Attaquant');
        $after = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_req WHERE id = %d", $first_id), ARRAY_A);
        $check($msg_of($r) === 'request_sent', 'SEC-01 : réponse différente pour une demande en attente');
        $check($before === $after, 'SEC-01 : demande en attente modifiée par une soumission anonyme');
        $check((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_req WHERE email = %s", $emails['demande'])) === 1, 'SEC-01 : nouvelle demande créée malgré une demande en attente');
        $check(count($mails) === 0, 'SEC-01 : e-mail envoyé pour une demande en attente');
        $_GET = array();

        /* ---------- RGPD-03/L1 : coordonnées bancaires effacées à la décision ---------- */
        $sepa_cols = array('sepa_iban', 'sepa_bic', 'sepa_titulaire', 'sepa_adresse', 'sepa_code_postal', 'sepa_ville');
        $sepa_left = function ($rid) use ($wpdb, $t_req, $sepa_cols) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_req WHERE id = %d", $rid), ARRAY_A);
            if (!$row) return array('demande absente');
            return array_keys(array_filter(array_intersect_key($row, array_flip($sepa_cols)), function ($v) { return $v !== null; }));
        };
        // Refus par la mairie.
        $mails = array();
        $submit_request('Refus', 'sepa_refus', true);
        list($rid, $tok) = $verify_token_of($mails);
        $check($rid > 0 && count($sepa_left($rid)) === 6, 'RGPD-03/L1 données : demande SEPA incomplète avant refus');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = array('psc_req' => (string) $rid, 'psc_vtoken' => $tok);
        $run(function () { Psc_Requests::maybe_verify(); });
        $admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
        wp_set_current_user($admins ? (int) $admins[0] : 0);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = array();
        $_POST = $_REQUEST = array('action' => 'psc_reject_request', '_wpnonce' => wp_create_nonce('psc_reject_request'), 'id' => (string) $rid, 'note' => '');
        $run(function () { do_action('admin_post_psc_reject_request'); });
        wp_set_current_user(0);
        $check($wpdb->get_var($wpdb->prepare("SELECT status FROM $t_req WHERE id = %d", $rid)) === 'rejected', 'RGPD-03/L1 données : refus non enregistré');
        $check($sepa_left($rid) === array(), 'RGPD-03/L1 : coordonnées bancaires conservées après refus : ' . implode(', ', $sepa_left($rid)));
        // Validation (automatique, même chemin approve_request() que la mairie).
        update_option('psc_auto_approve_requests', 1);
        $mails = array();
        $submit_request('Valide', 'sepa_ok', true);
        list($rid, $tok) = $verify_token_of($mails);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = array('psc_req' => (string) $rid, 'psc_vtoken' => $tok);
        $mails = array();
        $run(function () { Psc_Requests::maybe_verify(); });
        unset($_COOKIE[psc_session_cookie_name()]);
        Psc_Parents::reset_current_cache();
        // SAU-05 : la famille reçoit « compte activé » même en validation automatique.
        $approved_subject = Psc_Email_Templates::subject('login_approved', array('site' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)));
        $check((bool) array_filter($mails, function ($m) use ($emails, $approved_subject) {
            return $m['to'] === $emails['sepa_ok'] && $m['subject'] === $approved_subject;
        }), 'SAU-05 : e-mail « compte activé » absent en validation automatique');
        $mails = array();
        $r = $run(function () { Psc_Requests::maybe_verify(); });
        unset($_COOKIE[psc_session_cookie_name()]);
        Psc_Parents::reset_current_cache();
        $check($msg_of($r) === 'already_verified' && count($mails) === 0, 'SAU-05 : lien rejoué après validation automatique → ' . $msg_of($r) . ', ' . count($mails) . ' e-mail(s)');
        $check((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('parents') . ' WHERE email = %s', $emails['sepa_ok'])) === 1, 'SAU-05 : lien rejoué a créé un second foyer');
        // Empreinte effacée à l'échéance par la purge quotidienne ; le lien n'est plus reconnu.
        $wpdb->update($t_req, array('verify_expires' => gmdate('Y-m-d H:i:s', time() - 60)), array('id' => $rid));
        Psc_Requests::cleanup();
        $check($wpdb->get_var($wpdb->prepare("SELECT verify_hash FROM $t_req WHERE id = %d", $rid)) === null, 'SAU-05 : empreinte conservée après l’échéance');
        $r = $run(function () { Psc_Requests::maybe_verify(); });
        $check($msg_of($r) === 'bad_verify', 'SAU-05 : lien échu après confirmation → ' . $msg_of($r));
        update_option('psc_auto_approve_requests', 0);
        $check($wpdb->get_var($wpdb->prepare("SELECT status FROM $t_req WHERE id = %d", $rid)) === 'approved', 'RGPD-03/L1 données : validation non enregistrée');
        $check($sepa_left($rid) === array(), 'RGPD-03/L1 : coordonnées bancaires conservées après validation : ' . implode(', ', $sepa_left($rid)));
        $fam = Psc_Parents::get_by_email($emails['sepa_ok']);
        $check($fam && !empty($fam->sepa_iban) && $fam->sepa_titulaire === 'Titulaire Verification', 'RGPD-03/L1 : coordonnées bancaires non reportées sur le compte famille');
        $check($fam && $fam->telephone_mobile === '0612345678', 'FAM-01 : téléphone du demandeur non reporté sur le foyer');
        $audit_row = $wpdb->get_row($wpdb->prepare('SELECT acteur_type, acteur_libelle FROM ' . psc_table('audit_log') . " WHERE action = 'demande.validation' AND objet_id = %d ORDER BY id DESC LIMIT 1", $rid));
        $check($audit_row && $audit_row->acteur_type === 'systeme' && $audit_row->acteur_libelle === 'validation-automatique', 'RES-14 : validation automatique absente du journal');
        $_GET = array();

        /* ---------- RGPD-01/L1 : demandes en attente purgées à 180 jours ---------- */
        $wpdb->update($t_req, array('created_at' => wp_date('Y-m-d H:i:s', time() - 181 * DAY_IN_SECONDS)), array('id' => $first_id));
        $fresh = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_req WHERE status = 'pending' AND created_at >= %s", wp_date('Y-m-d H:i:s', time() - 179 * DAY_IN_SECONDS)));
        Psc_Requests::cleanup();
        $check((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_req WHERE id = %d", $first_id)) === 0, 'RGPD-01/L1 : demande en attente depuis 181 jours conservée');
        $check((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_req WHERE status = 'pending' AND created_at >= %s", wp_date('Y-m-d H:i:s', time() - 179 * DAY_IN_SECONDS))) === $fresh, 'RGPD-01/L1 : demande en attente récente purgée');

        /* ---------- SEC-03 : écran intervenants ---------- */
        $auth = new ReflectionMethod('Psc_Sidscm', 'authenticate');
        $auth->setAccessible(true);
        $skey = new ReflectionMethod('Psc_Sidscm', 'session_key');
        $skey->setAccessible(true);
        $bad = new ReflectionMethod('Psc_Sidscm', 'count_bad_code');
        $bad->setAccessible(true);
        $rows = Psc_Sidscm::sanitize_intervenants(array(
            array('nom' => 'Verif Court', 'code' => 'court', 'active' => 1),
            array('nom' => 'Verif Long', 'code' => 'Code-Long-123', 'active' => 1),
        ));
        $check(count($rows) === 1 && $rows[0]['nom'] === 'Verif Long', 'SEC-03 : intervenant créé avec un code de moins de 8 caractères');
        $check(Psc_Sidscm::rejected_codes() === array('Verif Court'), 'SEC-03 : code trop court non signalé');
        $iid = (string) $rows[0]['id'];
        update_option('psc_sidscm_intervenants', $rows);
        $kept = Psc_Sidscm::sanitize_intervenants(array(array('id' => $iid, 'nom' => 'Verif Long', 'code' => '1234', 'active' => 1)));
        $check(count($kept) === 1 && wp_check_password('Code-Long-123', $kept[0]['code_hash']), 'SEC-03 : code existant perdu après une modification trop courte');
        update_option('psc_sidscm_intervenants', $rows);
        $check($auth->invoke(null, '', '', 'Code-Long-123') === false, 'SEC-03 : code accepté sans intervenant désigné');
        $actor = $auth->invoke(null, '', $iid, 'Code-Long-123');
        $check(is_array($actor) && $actor['id'] === $iid, 'SEC-03 : code valide refusé pour son intervenant');
        $token = wp_generate_password(48, false, false);
        set_transient($skey->invoke(null, $token), $actor + array('opened_at' => time()), HOUR_IN_SECONDS);
        $check(is_array($auth->invoke(null, $token, $iid, '')), 'SEC-03 : session valide refusée');
        // SAU-10 : durée de vie absolue de 12 h depuis le déverrouillage,
        // renouvellements compris ; une session sans instant d'ouverture
        // (ouverte avant la règle) est échue.
        $old_token = wp_generate_password(48, false, false);
        set_transient($skey->invoke(null, $old_token), $actor + array('opened_at' => time() - Psc_Sidscm::SESSION_MAX_LIFETIME - 1), HOUR_IN_SECONDS);
        $check($auth->invoke(null, $old_token, '', '') === false, 'SAU-10 : session ouverte depuis plus de 12 h acceptée');
        $check(get_transient($skey->invoke(null, $old_token)) === false, 'SAU-10 : session de plus de 12 h non supprimée');
        set_transient($skey->invoke(null, $old_token), $actor, HOUR_IN_SECONDS);
        $check($auth->invoke(null, $old_token, '', '') === false, 'SAU-10 : session sans instant d’ouverture acceptée');
        $near_token = wp_generate_password(48, false, false);
        set_transient($skey->invoke(null, $near_token), $actor + array('opened_at' => time() - Psc_Sidscm::SESSION_MAX_LIFETIME + 600), HOUR_IN_SECONDS);
        $check(is_array($auth->invoke(null, $near_token, '', '')), 'SAU-10 : session de moins de 12 h refusée');
        $near_timeout = (int) get_option('_transient_timeout_' . $skey->invoke(null, $near_token));
        $check(wp_using_ext_object_cache() || ($near_timeout > 0 && $near_timeout <= time() + 600), 'SAU-10 : renouvellement au-delà des 12 h');
        delete_transient($skey->invoke(null, $near_token));
        delete_transient($skey->invoke(null, $old_token));
        // SAC-01 : hors déverrouillage, seule la session authentifie ; le
        // bon code sans session n'ouvre rien, et le déverrouillage refuse
        // même le bon code une fois la limite d'échecs atteinte.
        $sess = new ReflectionMethod('Psc_Sidscm', 'session_actor');
        $sess->setAccessible(true);
        $_POST = array('intervenant_id' => $iid, 'code' => 'Code-Long-123', 'session_token' => '');
        $check($sess->invoke(null) === false && !Psc_Sidscm::is_authenticated_request(), 'SAC-01 : bon code accepté sans session');
        $_POST = array('session_token' => $token);
        $check(is_array($sess->invoke(null)) && Psc_Sidscm::is_authenticated_request(), 'SAC-01 : session valide refusée');
        $unlock = function () use ($iid) {
            $_POST = $_REQUEST = array('nonce' => wp_create_nonce('psc_sidscm_front'), 'intervenant_id' => $iid, 'code' => 'Code-Long-123');
            $ajax_die = function () { return function () { throw new Psc_Verify_Sessions_Demandes_Stop('die', '', 0); }; };
            add_filter('wp_doing_ajax', '__return_true');
            add_filter('wp_die_ajax_handler', $ajax_die, 99);
            ob_start();
            try { Psc_Sidscm::ajax_unlock(); } catch (Psc_Verify_Sessions_Demandes_Stop $e) { /* fin de wp_send_json */ }
            $out = (string) ob_get_clean();
            remove_filter('wp_die_ajax_handler', $ajax_die, 99);
            remove_filter('wp_doing_ajax', '__return_true');
            $json = json_decode($out, true);
            return is_array($json) ? $json : array();
        };
        $saved_ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.71';
        $ip_key = 'psc_rl_' . md5('sidscm_bad_203.0.113.71');
        delete_transient($ip_key);
        add_filter('psc_rate_limit_enabled', '__return_true', 100);
        $res = $unlock();
        $check(!empty($res['success']) && !empty($res['data']['session_token']), 'SAC-01 : déverrouillage par le bon code refusé');
        for ($i = 0; $i < Psc_Sidscm::BAD_CODES_PER_IP; $i++) $bad->invoke(null, '');
        $res = $unlock();
        $check(empty($res['success']) && ($res['data']['code'] ?? '') === 'rate', 'SAC-01 : bon code accepté au déverrouillage malgré la limite par adresse IP');
        remove_filter('psc_rate_limit_enabled', '__return_true', 100);
        delete_transient($ip_key);
        if ($saved_ip === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $saved_ip;
        $_POST = $_REQUEST = array();
        $rows[0]['active'] = 0;
        update_option('psc_sidscm_intervenants', $rows);
        $check($auth->invoke(null, $token, $iid, '') === false, 'SEC-03 : session d’un intervenant désactivé acceptée');
        $check(get_transient($skey->invoke(null, $token)) === false, 'SEC-03 : session d’un intervenant désactivé non supprimée');
        // SAC-02 : blocage dur par couple (intervenant, adresse IP) ; plafond
        // par intervenant toutes adresses confondues (SEC-03 : la rotation
        // d'adresse reste fermée) ; une ligne de journal par blocage ; levée
        // par la mairie sur toutes les adresses.
        add_filter('psc_rate_limit_enabled', '__return_true', 100);
        $is_blocked = new ReflectionMethod('Psc_Sidscm', 'is_blocked');
        $is_blocked->setAccessible(true);
        $id_key = new ReflectionMethod('Psc_Sidscm', 'bad_id_key');
        $id_key->setAccessible(true);
        $pair_key = new ReflectionMethod('Psc_Sidscm', 'bad_pair_key');
        $pair_key->setAccessible(true);
        $saved_blocks = get_option(Psc_Sidscm::BLOCKS_OPTION, null);
        $saved_ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $sac02_transients = array();
        $sac02_ips = array();
        $use_ip = function ($ip) use (&$sac02_transients, &$sac02_ips) {
            $_SERVER['REMOTE_ADDR'] = $ip;
            $sac02_ips[] = $ip;
            $sac02_transients[] = 'psc_rl_' . md5('sidscm_bad_' . $ip);
            delete_transient(end($sac02_transients));
        };
        $blocages = function () use ($wpdb) {
            return (int) $wpdb->get_var("SELECT COUNT(*) FROM " . psc_table('audit_log') . " WHERE action = 'intervenant.blocage'");
        };
        $check(Psc_Sidscm::unblock($iid), 'SAC-02 : levée refusée pour un intervenant du registre');
        $check(Psc_Sidscm::unblock('inconnu-sac02') === false, 'SAC-02 : levée acceptée pour un intervenant inconnu');
        $blocages_avant = $blocages();
        $use_ip('203.0.113.81');
        $last = null;
        for ($i = 0; $i < Psc_Sidscm::BAD_CODES_PER_ID_IP; $i++) $last = $bad->invoke(null, $iid);
        $check($last === true, 'SAC-02 : échec refusé avant la limite du couple');
        $check($is_blocked->invoke(null, $iid, '203.0.113.81'), 'SAC-02 : couple non bloqué à la limite');
        $check(!$is_blocked->invoke(null, $iid, '203.0.113.82'), 'SAC-02 : intervenant bloqué depuis une autre adresse par le blocage d’un couple');
        $check($bad->invoke(null, $iid) === false, 'SAC-02 : échec au-delà de la limite du couple accepté');
        $check($blocages() === $blocages_avant + 1, 'SAC-02 : blocage du couple non journalisé une fois');
        $status = Psc_Sidscm::block_status($iid);
        $check(is_array($status) && $status['portee'] === 'appareil' && $status['until'] > time(), 'SAC-02 : blocage du couple non visible par la mairie');
        // Rotation d'adresse : sous la limite de chaque couple, le plafond
        // par intervenant bloque partout.
        $n = Psc_Sidscm::BAD_CODES_PER_ID_IP + 1;
        $k = 82;
        while ($n < Psc_Sidscm::BAD_CODES_PER_ID && $k < 100) {
            $use_ip('203.0.113.' . $k++);
            for ($j = 0; $j < Psc_Sidscm::BAD_CODES_PER_ID_IP - 1 && $n < Psc_Sidscm::BAD_CODES_PER_ID; $j++, $n++) $bad->invoke(null, $iid);
        }
        $check(psc_rate_limit_reached($id_key->invoke(null, $iid), Psc_Sidscm::BAD_CODES_PER_ID), 'SEC-03 : plafond par intervenant non atteint');
        $use_ip('203.0.113.120');
        $check($is_blocked->invoke(null, $iid, '203.0.113.120'), 'SEC-03 : intervenant non bloqué depuis une nouvelle adresse au-delà du plafond');
        $check($bad->invoke(null, $iid) === false, 'SEC-03 : échec au-delà du plafond par intervenant accepté');
        $res = $unlock();
        $check(empty($res['success']) && ($res['data']['code'] ?? '') === 'rate', 'SAC-02 : déverrouillage tenté malgré le blocage de l’intervenant');
        $check($blocages() === $blocages_avant + 2, 'SAC-02 : blocage toutes adresses non journalisé une fois');
        $status = Psc_Sidscm::block_status($iid);
        $check(is_array($status) && $status['portee'] === 'toutes_adresses', 'SAC-02 : blocage toutes adresses non visible par la mairie');
        // Levée par la mairie : toutes les adresses, couple compris.
        $old_keys = array($id_key->invoke(null, $iid));
        foreach ($sac02_ips as $ip) $old_keys[] = $pair_key->invoke(null, $iid, $ip);
        $check(Psc_Sidscm::unblock($iid), 'SAC-02 : levée du blocage refusée');
        $check(!$is_blocked->invoke(null, $iid, '203.0.113.81') && !$is_blocked->invoke(null, $iid, '203.0.113.120'), 'SAC-02 : intervenant toujours bloqué après la levée');
        $check(Psc_Sidscm::block_status($iid) === null, 'SAC-02 : blocage encore affiché après la levée');
        foreach ($old_keys as $key) delete_transient('psc_rl_' . md5($key));
        foreach ($sac02_transients as $t) delete_transient($t);
        remove_filter('psc_rate_limit_enabled', '__return_true', 100);
        if ($saved_blocks === null) delete_option(Psc_Sidscm::BLOCKS_OPTION); else update_option(Psc_Sidscm::BLOCKS_OPTION, $saved_blocks, false);
        if ($saved_ip === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $saved_ip;
        $_POST = $_REQUEST = array();

        // SAU-10 : l'ancien code partagé a disparu. Même registre vide et
        // valeur restée dans l'ancienne option, il n'ouvre rien ; une
        // session ouverte avec lui (sans identifiant) est refusée et
        // supprimée.
        delete_option('psc_sidscm_intervenants');
        update_option('psc_sidscm_access_code', 'Partage-Verif-1');
        $check($auth->invoke(null, '', '', 'Partage-Verif-1') === false, 'SAU-10 : ancien code partagé accepté, registre vide');
        $check($auth->invoke(null, '', '', 'partage-verif-1') === false, 'SAU-10 : ancien code partagé accepté sans tenir compte de la casse');
        $legacy_token = wp_generate_password(48, false, false);
        set_transient($skey->invoke(null, $legacy_token), array('id' => null, 'nom' => 'écran intervenants (ancien code partagé)', 'opened_at' => time()), HOUR_IN_SECONDS);
        $check($auth->invoke(null, $legacy_token, '', '') === false, 'SAU-10 : session de l’ancien code partagé acceptée');
        $check(get_transient($skey->invoke(null, $legacy_token)) === false, 'SAU-10 : session de l’ancien code partagé non supprimée');
        delete_transient($skey->invoke(null, $legacy_token));
        if ($saved_shared === null) delete_option('psc_sidscm_access_code'); else update_option('psc_sidscm_access_code', $saved_shared);
        if ($saved_intervenants === null) delete_option('psc_sidscm_intervenants'); else update_option('psc_sidscm_intervenants', $saved_intervenants);

        /* ---------- RGPD-06 : minimisation de la liste intervenants ---------- */
        $open_days = psc_open_days(psc_week_start(current_time('Y-m-d')));
        $year_id = $open_days ? Psc_School_Year::id_for_date(reset($open_days)) : 0;
        if ($open_days && $year_id) {
            $sid_family = Psc_Parents::create($emails['sidscm'], 'Verifsessions', array('second_parent_prenom' => 'Second', 'second_parent_nom' => 'Verifsessions', 'second_parent_telephone' => '0612345678'));
            $t_child = psc_table('children');
            $mk = function ($prenom) use ($wpdb, $t_child, $sid_family) {
                $wpdb->insert($t_child, array('parent_id' => $sid_family, 'nom' => 'Verifsessions', 'prenom' => $prenom, 'food_allergy_signal' => 1, 'sans_porc' => 1, 'created_at' => current_time('mysql')));
                return (int) $wpdb->insert_id;
            };
            $garderie = $mk('Garderie');
            $cantine = $mk('Cantine');
            Psc_School_Years::enroll($garderie, $year_id, 'CP');
            Psc_School_Years::enroll($cantine, $year_id, 'CP');
            foreach ($open_days as $date) {
                Psc_Planning::toggle_exception($garderie, $date, 'GS', true, true);
                Psc_Planning::toggle_exception($cantine, $date, 'CANT', true, true);
            }
            Psc_Planning::flush_cache();
            $by_id = function (array $week) {
                $out = array();
                foreach ($week['children'] as $c) $out[$c['id']] = $c;
                return $out;
            };
            $with = $by_id(Psc_Sidscm::week_children($open_days, true));
            $without = $by_id(Psc_Sidscm::week_children($open_days, false));
            $check(isset($with[$garderie], $with[$cantine]), 'RGPD-06 données : enfants de test absents de la liste');
            if (isset($with[$garderie], $with[$cantine])) {
                $check($with[$garderie]['allergies'] === null, 'RGPD-06 : allergies transmises pour un enfant de garderie seule');
                $check(is_string($with[$cantine]['allergies']) && $with[$cantine]['allergies'] !== '', 'RGPD-06 : signalement d’allergie absent pour un enfant de cantine');
                $check($with[$garderie]['diet'] === null, 'INT-05 : régime transmis pour un enfant de garderie seule');
                $check(is_string($with[$cantine]['diet']) && $with[$cantine]['diet'] !== '', 'INT-05 : régime absent pour un enfant de cantine');
                $check(!empty($with[$garderie]['authorized']), 'RGPD-06 : personnes autorisées absentes pour la semaine en cours');
                $check(empty($with[$cantine]['authorized']), 'RGPD-06 : personnes autorisées transmises hors garderie du soir');
                $check(empty($without[$garderie]['authorized']), 'RGPD-06 : personnes autorisées transmises hors semaine en cours');
            }
            Psc_Admin_Familles::delete_family($sid_family);
        } else {
            WP_CLI::log('RGPD-06 : semaine sans jour ouvert, vérification sautée.');
        }

        $pid = Psc_Parents::create($emails['titulaire'], 'Verifsessions', array('second_parent_email' => $emails['second']));
        $check(is_int($pid) && $pid > 0, 'SEC-02 données : foyer non créé');
        $occupant = Psc_Parents::create($emails['occupant'], 'Occupant');
        if (!is_int($pid) || !is_int($occupant)) throw new RuntimeException('données de test');

        /* ---------- Identité de connexion ---------- */
        $use_session($pid, $emails['titulaire']);
        $check(Psc_Parents::session_login_role() === 'titulaire', 'SEC-02 : session du titulaire non reconnue');
        $use_session($pid, strtoupper($emails['second']));
        $check(Psc_Parents::session_login_role() === 'second', 'SEC-02 : session du second parent non reconnue');
        $use_session($pid, $emails['autre']);
        $check(Psc_Parents::current() && Psc_Parents::session_login_role() === '', 'SEC-02 : adresse étrangère au foyer reconnue');
        $use_session($pid, '');
        $check(Psc_Parents::current() && Psc_Parents::session_login_role() === '', 'SEC-02 : session sans adresse dotée d’une identité');

        // SAU-12 : formats antérieurs (5, 4 et 3 champs) refusés, même
        // correctement signés.
        $sid_legacy = bin2hex(random_bytes(9));
        foreach (array(
            $pid . '|' . (time() + 3600) . '|' . $sid_legacy . '|' . psc_session_epoch($pid),
            $pid . '|' . (time() + 3600) . '|' . $sid_legacy,
            $pid . '|' . (time() + 3600),
        ) as $legacy) {
            $set_cookie($legacy . '|' . psc_sign($legacy));
            $check(Psc_Parents::current() === null, 'SAU-12 : cookie antérieur à ' . (substr_count($legacy, '|') + 2) . ' champs accepté');
        }

        // Falsification : remplacer l'empreinte invalide la signature.
        $use_session($pid, $emails['second']);
        $parts = explode('|', $_COOKIE[psc_session_cookie_name()]);
        $check(count($parts) === 6, 'SEC-02 : format de cookie inattendu');
        $parts[4] = psc_session_login_fingerprint($emails['titulaire']);
        $set_cookie(implode('|', $parts));
        $check(Psc_Parents::current() === null && Psc_Parents::session_login_role() === '', 'SEC-02 : empreinte falsifiée acceptée');

        /* ---------- Lien de connexion : identité portée par le jeton ---------- */
        $mails = array();
        Psc_Parents::send_login_link($emails['second']);
        $link = '';
        foreach ($mails as $m) if (preg_match('/psc_token=([a-f0-9]+)/', (string) $m['message'], $mm)) $link = $mm[1];
        $check(strpos($link, '2') === 0 && strlen($link) === 65, 'SEC-02 : jeton du second parent sans préfixe de rôle');
        unset($_COOKIE[psc_session_cookie_name()]);
        $_GET = array('psc_pid' => (string) $pid, 'psc_token' => $link);
        $r = $run(function () { Psc_Parents::maybe_consume_token(); });
        $check($msg_of($r) === 'welcome' && Psc_Parents::session_login_role() === 'second', 'SEC-02 : lien du second parent sans identité « second »');
        // Préfixe modifié : le haché ne correspond plus.
        unset($_COOKIE[psc_session_cookie_name()]);
        $_GET = array('psc_pid' => (string) $pid, 'psc_token' => '1' . substr($link, 1));
        $r = $run(function () { Psc_Parents::maybe_consume_token(); });
        $check($msg_of($r) === 'bad_token', 'SEC-02 : jeton au préfixe modifié accepté');
        $_GET = array();

        /* ---------- CPT-09 : désactiver puis réactiver ne rend rien de valide ---------- */
        $use_session($pid, $emails['titulaire']);
        $old_cookie = $_COOKIE[psc_session_cookie_name()];
        $notif = Psc_Login_Tokens::issue($pid, $emails['titulaire'], Psc_Login_Tokens::MOTIF_ECHANGE);
        Psc_Parents::send_login_link($emails['titulaire']);
        $check(!empty($parent_row($pid)->token_hash) && is_string($notif), 'CPT-09 données : lien ou jeton de notification non émis');
        $admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
        wp_set_current_user($admins ? (int) $admins[0] : 0);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $toggles = array();
        for ($i = 0; $i < 2; $i++) {
            $_POST = $_REQUEST = array('action' => 'psc_toggle_parent', '_wpnonce' => wp_create_nonce('psc_toggle_parent'), 'id' => (string) $pid);
            $toggles[] = $msg_of($run(function () { do_action('admin_post_psc_toggle_parent'); }));
        }
        wp_set_current_user(0);
        $_POST = $_REQUEST = array();
        $check($toggles === array('deactivated', 'reactivated'), 'CPT-09 : désactivation puis réactivation → ' . implode(', ', $toggles));
        $set_cookie($old_cookie);
        $check(Psc_Parents::current() === null, 'CPT-09 : session antérieure à la désactivation valide après réactivation');
        $check(empty($parent_row($pid)->token_hash), 'CPT-09 : lien de connexion antérieur à la désactivation conservé');
        $check(is_wp_error(Psc_Login_Tokens::consume((string) $notif)), 'CPT-09 : jeton de notification antérieur à la désactivation valide après réactivation');

        /* ---------- SAC-05 : nonce anonyme seul refusé (déconnexion, annulation) ---------- */
        $family_action = function ($action, $method, $with_portal_nonce) use ($run, $pid) {
            wp_set_current_user(0);
            $_SERVER['REQUEST_METHOD'] = $method;
            $_POST = $_REQUEST = array('action' => $action, '_wpnonce' => wp_create_nonce($action));
            if ($with_portal_nonce) $_POST['psc_nonce'] = $_REQUEST['psc_nonce'] = psc_parent_nonce($action, $pid);
            $r = $run(function () use ($action) { @do_action('admin_post_nopriv_' . $action); });
            $_POST = $_REQUEST = array();
            Psc_Parents::reset_current_cache();
            return $r;
        };
        $use_session($pid, $emails['titulaire']);
        $family_action('psc_logout', 'GET', true);
        $check(Psc_Parents::current() !== null, 'SAC-05 : déconnexion par un simple GET');
        $family_action('psc_logout', 'POST', false);
        $check(Psc_Parents::current() !== null, 'SAC-05 : déconnexion sans jeton du portail');
        $r = $family_action('psc_logout', 'POST', true);
        $check($msg_of($r) === 'logged_out' && Psc_Parents::current() === null, 'SAC-05 : déconnexion légitime refusée → ' . $msg_of($r));
        $use_session($pid, $emails['titulaire']);
        $wpdb->update($t_par, array('pending_email' => $emails['nouvelle']), array('id' => $pid));
        $family_action('psc_cancel_email_change', 'POST', false);
        $check($parent_row($pid)->pending_email === $emails['nouvelle'], 'SAC-05 : changement d’adresse annulé sans jeton du portail');
        $r = $family_action('psc_cancel_email_change', 'POST', true);
        $check($msg_of($r) === 'email_change_cancelled' && empty($parent_row($pid)->pending_email), 'SAC-05 : annulation légitime refusée → ' . $msg_of($r));

        /* ---------- SAU-06 : échecs anonymes journalisés dans une limite ---------- */
        $t_audit_log = psc_table('audit_log');
        $count_audit = function ($action, $result) use ($wpdb, $t_audit_log) {
            return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_audit_log WHERE action = %s AND resultat = %s", $action, $result));
        };
        $saved_ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.72';
        $rl_keys = array('login_fail_log_203.0.113.72', 'link_refus_log_203.0.113.72', 'ip_203.0.113.72', 'mail_' . $emails['autre']);
        foreach ($rl_keys as $k) delete_transient('psc_rl_' . md5($k));
        add_filter('psc_rate_limit_enabled', '__return_true', 100);
        $before = $count_audit('famille.connexion_echouee', 'refus');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $codes = array();
        for ($i = 0; $i < 25; $i++) {
            $_GET = $i % 2 ? array('psc_lt' => 'x') : array('psc_pid' => '999999', 'psc_token' => 'x');
            $codes[$msg_of($run(function () { Psc_Parents::maybe_consume_token(); }))] = true;
        }
        $_GET = array();
        $check($count_audit('famille.connexion_echouee', 'refus') - $before === 20, 'SAU-06 : ' . ($count_audit('famille.connexion_echouee', 'refus') - $before) . ' échecs journalisés pour 25 tentatives (20 attendus)');
        $check(array_keys($codes) === array('bad_token'), 'SAU-06 : réponse modifiée au-delà de la limite : ' . implode(', ', array_keys($codes)));
        $before = $count_audit('famille.lien_envoye', 'refus');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        for ($i = 0; $i < 15; $i++) {
            $_POST = $_REQUEST = array('action' => 'psc_request_link', '_wpnonce' => wp_create_nonce('psc_request_link'), 'psc_email' => $emails['autre']);
            $run(function () { do_action('admin_post_nopriv_psc_request_link'); });
        }
        $_POST = $_REQUEST = array();
        $check($count_audit('famille.lien_envoye', 'refus') - $before === 1, 'SAU-06 : refus de lien journalisés ' . ($count_audit('famille.lien_envoye', 'refus') - $before) . ' fois (1 attendu)');
        remove_filter('psc_rate_limit_enabled', '__return_true', 100);
        foreach ($rl_keys as $k) delete_transient('psc_rl_' . md5($k));
        if ($saved_ip === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $saved_ip;

        /* ---------- SAU-09 : cookie famille refusé comme cookie de consultation ---------- */
        $t_imp = psc_table('impersonations');
        $imp_set_prop = new ReflectionProperty('Psc_Impersonation', 'active_cache_set');
        $imp_set_prop->setAccessible(true);
        $imp_row = function ($expires_in) use ($wpdb, $t_imp, $pid) {
            $wpdb->insert($t_imp, array('wp_user_id' => 1, 'family_id' => $pid, 'motif_type' => 'verification',
                'started_at' => current_time('mysql'), 'expires_at' => gmdate('Y-m-d H:i:s', time() + $expires_in)));
            return (int) $wpdb->insert_id;
        };
        $imp_active = function ($cookie) use ($imp_set_prop) {
            $_COOKIE[Psc_Impersonation::COOKIE_NAME] = $cookie;
            $imp_set_prop->setValue(null, false);
            $active = @Psc_Impersonation::active(); // setcookie() sans en-têtes en CLI
            unset($_COOKIE[Psc_Impersonation::COOKIE_NAME]);
            $imp_set_prop->setValue(null, false);
            return $active;
        };
        $imp_ended = function ($id) use ($wpdb, $t_imp) {
            return $wpdb->get_var($wpdb->prepare("SELECT ended_at FROM $t_imp WHERE id = %d", $id)) !== null;
        };
        $open_id = $imp_row(1800);
        // Cookie famille dont l'identifiant de session n'a que des chiffres :
        // même forme que le cookie de consultation, échéance à 0.
        $family_payload = $open_id . '|' . (time() + 3600) . '|123456789012345678|0|' . psc_session_login_fingerprint($emails['titulaire']);
        $imp_active($family_payload . '|' . psc_sign($family_payload));
        $check(!$imp_ended($open_id), 'SAU-09 : un cookie famille a clos une consultation en cours');
        // Cookie de consultation échu sur une ligne encore valable : la
        // ligne n'est pas close par l'échéance du cookie.
        $imp_payload = $open_id . '|1|' . $pid . '|' . (time() - 10) . '|x';
        $imp_active($imp_payload . '|' . psc_sign($imp_payload, Psc_Impersonation::SIGN_CONTEXT));
        $check(!$imp_ended($open_id), 'SAU-09 : ligne de consultation valable close par l’échéance du cookie');
        $past_id = $imp_row(-60);
        $imp_payload = $past_id . '|1|' . $pid . '|' . (time() - 10) . '|x';
        $imp_active($imp_payload . '|' . psc_sign($imp_payload, Psc_Impersonation::SIGN_CONTEXT));
        $check($imp_ended($past_id), 'SAU-09 : consultation échue non close');
        $wpdb->query($wpdb->prepare("DELETE FROM $t_imp WHERE id IN (%d, %d)", $open_id, $past_id));

        /* ---------- SAU-11 : incrément d'époque d'un autre foyer conservé ---------- */
        // Une autre requête incrémente l'époque de $occupant pendant que
        // celle-ci garde l'option en cache : l'incrément de $pid ne doit
        // pas l'effacer.
        $concurrent =get_option('psc_session_epoch', array());
        if (!is_array($concurrent)) $concurrent = array();
        $occupant_epoch = psc_session_epoch($occupant);
        $pid_epoch = psc_session_epoch($pid);
        $concurrent[$occupant] = $occupant_epoch + 1;
        $wpdb->update($wpdb->options, array('option_value' => maybe_serialize($concurrent)), array('option_name' => 'psc_session_epoch'));
        psc_bump_session_epoch($pid);
        $check(psc_session_epoch($occupant) === $occupant_epoch + 1, 'SAU-11 : incrément d’époque concurrent effacé');
        $check(psc_session_epoch($pid) === $pid_epoch + 1, 'SAU-11 : époque du foyer non incrémentée');

        /* ---------- Changement d'adresse refusé ---------- */
        $use_session($pid, $emails['second']);
        $r = $profile_post($pid, $emails['nouvelle']);
        $row = $parent_row($pid);
        $check($msg_of($r) === 'email_change_forbidden', 'SEC-02 : second parent → ' . $r['kind'] . ' ' . $msg_of($r) . ' au lieu de email_change_forbidden');
        $check(empty($row->pending_email) && $row->email === $emails['titulaire'], 'SEC-02 : adresse modifiée par le second parent');
        $check($row->prenom !== 'Verification', 'SEC-02 : profil écrit malgré le refus');

        $use_session($pid, '');
        $r = $profile_post($pid, $emails['nouvelle']);
        $check($msg_of($r) === 'email_change_relogin', 'SEC-02 : session sans identité → ' . $msg_of($r) . ' au lieu de email_change_relogin');
        $check(empty($parent_row($pid)->pending_email), 'SEC-02 : adresse modifiée par une session sans identité');

        // Le second parent garde la main sur le reste du profil.
        $use_session($pid, $emails['second']);
        $r = $profile_post($pid, $emails['titulaire']);
        $check($msg_of($r) === 'profil_updated' && $parent_row($pid)->prenom === 'Verification', 'SEC-02 : profil (hors adresse) refusé au second parent');

        /* ---------- Titulaire : demande, avis, annulation avant confirmation ---------- */
        $mails = array();
        $use_session($pid, $emails['titulaire']);
        $r = $profile_post($pid, $emails['nouvelle']);
        $check($msg_of($r) === 'profil_updated_email_pending', 'SEC-02 : titulaire → ' . $msg_of($r));
        $check($parent_row($pid)->pending_email === $emails['nouvelle'], 'SEC-02 : adresse en attente absente');
        $cancel = $cancel_token_of($mails, $emails['titulaire']);
        $check($cancel !== '', 'SEC-02 : aucun avis avec lien d’annulation à l’ancienne adresse');
        $check($cancel_token_of($mails, $emails['nouvelle']) === '', 'SEC-02 : lien d’annulation envoyé à la nouvelle adresse');
        $stored = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", '%' . $wpdb->esc_like($cancel) . '%'));
        $check((int) $stored === 0, 'SEC-02 : jeton d’annulation stocké en clair');

        // GET : page de confirmation, rien n'est annulé.
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = array('psc_email_cancel' => $cancel);
        $r = $run(function () { Psc_Parents::maybe_show_email_cancel_page(); });
        $check($r['kind'] === 'die' && $r['status'] === 200 && strpos($r['value'], 'psc_cancel_email_change_link') !== false, 'SEC-02 : page de confirmation absente');
        $check($parent_row($pid)->pending_email === $emails['nouvelle'], 'SEC-02 : annulation faite par un simple GET');

        $r = $cancel_post($cancel);
        $check($r['kind'] === 'die' && empty($parent_row($pid)->pending_email), 'SEC-02 : annulation avant confirmation inopérante');
        $r = $cancel_post($cancel);
        $check($r['kind'] === 'die' && strpos($r['value'], 'déjà été utilisé') !== false, 'SEC-02 : jeton d’annulation réutilisable');

        /* ---------- Annulation après confirmation : ancienne adresse rétablie ---------- */
        $mails = array();
        $use_session($pid, $emails['titulaire']);
        $profile_post($pid, $emails['nouvelle']);
        $cancel = $cancel_token_of($mails, $emails['titulaire']);
        $confirm = $confirm_token_of($mails, $emails['nouvelle']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = array('psc_pid' => (string) $pid, 'psc_email_token' => $confirm);
        $r = $run(function () { Psc_Parents::maybe_consume_email_change(); });
        $check($r['kind'] === 'die' && strpos($r['value'], 'psc_confirm_email_change') !== false, 'SAU-05 : page de confirmation de la nouvelle adresse absente');
        $check($parent_row($pid)->email === $emails['titulaire'] && $parent_row($pid)->pending_email === $emails['nouvelle'], 'SAU-05 : adresse basculée par un simple GET');
        $r = $confirm_post($pid, $confirm);
        $check($msg_of($r) === 'email_changed' && $parent_row($pid)->email === $emails['nouvelle'], 'SEC-02 données : confirmation du changement échouée');
        $r = $confirm_post($pid, $confirm);
        $check($msg_of($r) === 'bad_email_token', 'SAU-05 : jeton de confirmation réutilisable');
        $epoch = psc_session_epoch($pid);
        $r = $cancel_post($cancel);
        $row = $parent_row($pid);
        $check($row->email === $emails['titulaire'], 'SEC-02 : ancienne adresse non rétablie après confirmation');
        $check(psc_session_epoch($pid) > $epoch, 'SEC-02 : sessions non révoquées au rétablissement');

        /* ---------- Ancienne adresse prise entre-temps : rien n'est écrasé ---------- */
        $mails = array();
        $use_session($pid, $emails['titulaire']);
        $profile_post($pid, $emails['nouvelle']);
        $cancel = $cancel_token_of($mails, $emails['titulaire']);
        $confirm = $confirm_token_of($mails, $emails['nouvelle']);
        $confirm_post($pid, $confirm);
        $wpdb->update($t_par, array('second_parent_email' => $emails['titulaire']), array('id' => $occupant));
        $r = $cancel_post($cancel);
        $check($parent_row($pid)->email === $emails['nouvelle'] && strpos($r['value'], 'mairie') !== false, 'SEC-02 : ancienne adresse occupée, rétablissement inattendu ou message absent');
        /* ---------- SEC-07 : signature avec la clé hors base ---------- */
        $current_email = (string) $parent_row($pid)->email; // modifiée par la section SEC-02
        $use_session($pid, $current_email);
        $db_cookie = $_COOKIE[psc_session_cookie_name()];
        $db_nonce = psc_parent_nonce('psc_parent_update_profile', $pid);
        $outside = function ($secrets) { return array('constante' => 'verify-sessions-cle-hors-base-0123456789') + $secrets; };
        add_filter('psc_encryption_secrets', $outside);
        $check(psc_encryption_key_outside_db() && psc_session_signing_key() !== wp_salt('psc_session'), 'SEC-07 : clé hors base non utilisée pour signer');
        $set_cookie($db_cookie);
        $check(Psc_Parents::current() === null, 'SEC-07 : cookie signé avec le sel en base accepté malgré la clé hors base');
        $check(!psc_verify_parent_nonce('psc_parent_update_profile', $pid, $db_nonce), 'SEC-07 : jeton du portail signé avec le sel en base accepté');
        $use_session($pid, $current_email);
        $check(Psc_Parents::current() && Psc_Parents::session_login_role() === 'titulaire', 'SEC-07 : session signée avec la clé hors base refusée');
        remove_filter('psc_encryption_secrets', $outside);
        $check(psc_session_signing_key() === wp_salt('psc_session'), 'SEC-07 : repli sur wp_salt absent sans clé hors base');

        /* ---------- SEC-10 : limite des changements d'adresse ---------- */
        $wpdb->update($t_par, array('email' => $emails['titulaire'], 'pending_email' => null), array('id' => $pid));
        add_filter('psc_rate_limit_enabled', '__return_true', 100);
        $rl = 'psc_rl_' . md5('email_change_' . $pid);
        delete_transient($rl);
        $use_session($pid, $emails['titulaire']);
        $codes = array();
        for ($i = 0; $i < 4; $i++) $codes[] = $msg_of($profile_post($pid, $emails['nouvelle']));
        $mails = array();
        $codes[] = $msg_of($profile_post($pid, $emails['nouvelle']));
        // SAU-02 : quota épuisé, une adresse déjà inscrite reçoit la même
        // réponse qu'une adresse libre.
        $taken_code = $msg_of($profile_post($pid, $emails['occupant']));
        remove_filter('psc_rate_limit_enabled', '__return_true', 100);
        $check($taken_code === 'email_change_rate', 'SAU-02 : adresse inscrite distinguée après le quota → ' . $taken_code);
        delete_transient($rl);
        $check(array_slice($codes, 0, 3) === array_fill(0, 3, 'profil_updated_email_pending'), 'SEC-10 : demandes légitimes refusées : ' . implode(', ', $codes));
        $check($codes[3] === 'email_change_rate' && $codes[4] === 'email_change_rate', 'SEC-10 : 4e demande du jour acceptée : ' . implode(', ', $codes));
        $check(count($mails) === 0, 'SEC-10 : e-mail envoyé au-delà de la limite');

        /* ---------- SAU-02 : formulaire public validé avant de reconnaître une adresse ---------- */
        $mails = array();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $_REQUEST = array('action' => 'psc_submit_request', '_wpnonce' => wp_create_nonce('psc_submit_request'), 'req_email' => $emails['titulaire']);
        $r = $run(function () { do_action('admin_post_nopriv_psc_submit_request'); });
        $check($msg_of($r) === 'coordonnees_incomplete' && count($mails) === 0, 'SAU-02 : formulaire vide d’une famille inscrite → ' . $msg_of($r) . ', ' . count($mails) . ' e-mail(s)');
        $r = $submit_request('Verifsessions', 'titulaire');
        $check($msg_of($r) === 'request_sent' && count($mails) === 1, 'SAU-02 : formulaire complet d’une famille inscrite → ' . $msg_of($r) . ', ' . count($mails) . ' e-mail(s)');
        $_POST = $_REQUEST = array();

        /* ---------- SAU-02 : e-mails des formulaires publics envoyés après la réponse ---------- */
        // Un relais SMTP lent est simulé (pre_wp_mail, avant la capture) :
        // c'est la durée de l'envoi qui distinguait une adresse inscrite.
        $smtp_delay_us = 150000;
        $slow_smtp = function ($null) use ($smtp_delay_us) { usleep($smtp_delay_us); return $null; };
        add_filter('pre_wp_mail', $slow_smtp, 1);
        $unknown = 'verify-sessions-inconnue@example.invalid';
        $link_post = function ($email) use ($run) {
            wp_set_current_user(0);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = array();
            $_POST = $_REQUEST = array('action' => 'psc_request_link', '_wpnonce' => wp_create_nonce('psc_request_link'), 'psc_email' => $email);
            $t0 = microtime(true);
            $r = $run(function () { do_action('admin_post_nopriv_psc_request_link'); }, false);
            return array($r, microtime(true) - $t0);
        };
        // Meilleur de trois passages : le bruit de la machine ne compte pas.
        $best = function (callable $fn) {
            $times = array();
            for ($i = 0; $i < 3; $i++) $times[] = $fn();
            return min($times);
        };
        // Avant : l'envoi se faisait dans la requête (appel direct, comme
        // l'ancien handle_request_link()).
        $sync_known = $best(function () use ($emails) { $t0 = microtime(true); Psc_Parents::send_login_link($emails['titulaire']); return microtime(true) - $t0; });
        $sync_unknown = $best(function () use ($unknown) { $t0 = microtime(true); Psc_Parents::send_login_link($unknown); return microtime(true) - $t0; });
        // Après : la réponse rend la main avant tout envoi.
        $mails = array();
        list($r, $dt) = $link_post($emails['titulaire']);
        $check($msg_of($r) === 'link_sent' && count($mails) === 0 && psc_after_response_pending() === 1, 'SAU-02 : lien d’une adresse inscrite envoyé avant la réponse (' . count($mails) . ' e-mail(s), ' . psc_after_response_pending() . ' tâche(s) en attente)');
        psc_after_response_run();
        $to = $mails ? (is_array($mails[0]['to']) ? $mails[0]['to'][0] : $mails[0]['to']) : '';
        $check(count($mails) === 1 && strcasecmp($to, $emails['titulaire']) === 0 && strpos((string) $mails[0]['message'], 'psc_token=') !== false, 'SAU-02 : lien d’une adresse inscrite non envoyé après la réponse');
        $mails = array();
        list($r, $dt) = $link_post($unknown);
        psc_after_response_run();
        $check($msg_of($r) === 'link_sent' && count($mails) === 0, 'SAU-02 : adresse inconnue → ' . $msg_of($r) . ', ' . count($mails) . ' e-mail(s)');
        $after_known = $best(function () use ($link_post, $emails) { list(, $dt) = $link_post($emails['titulaire']); psc_after_response_run(); return $dt; });
        $after_unknown = $best(function () use ($link_post, $unknown) { list(, $dt) = $link_post($unknown); psc_after_response_run(); return $dt; });
        $gap_before = (int) round(($sync_known - $sync_unknown) * 1000);
        $gap_after = (int) round(($after_known - $after_unknown) * 1000);
        WP_CLI::log(sprintf('SAU-02 : écart de temps de réponse adresse inscrite / inconnue, relais simulé à %d ms : avant %d ms, après %d ms.', $smtp_delay_us / 1000, $gap_before, $gap_after));
        $check($gap_before >= $smtp_delay_us / 1000 - 10, 'SAU-02 : mesure « avant » sans effet du relais simulé (' . $gap_before . ' ms)');
        $check(abs($gap_after) < $smtp_delay_us / 2000, 'SAU-02 : écart de temps de réponse de ' . $gap_after . ' ms entre une adresse inscrite et une adresse inconnue');

        // Formulaire d'inscription : famille inscrite (lien de connexion)
        // et nouvelle demande (e-mail de confirmation), rien avant la réponse.
        $mails = array();
        $r = $submit_request('Verifsessions', 'titulaire', false, false);
        $pending_known = psc_after_response_pending();
        $check($msg_of($r) === 'request_sent' && count($mails) === 0 && $pending_known === 1, 'SAU-02 : formulaire d’une famille inscrite, e-mail avant la réponse (' . count($mails) . ', ' . $pending_known . ' en attente)');
        psc_after_response_run();
        $check(count($mails) === 1, 'SAU-02 : formulaire d’une famille inscrite, lien non envoyé après la réponse');
        $mails = array();
        // Sans ICS, aucun mandat n'est généré (Psc_Sepa_Mandate::build_temp_pdf()) :
        // la base de test n'en a pas forcément un, il est posé le temps du contrôle.
        $ics_before = get_option('psc_billing_org_ics', '');
        if ($ics_before === '') update_option('psc_billing_org_ics', 'FR00ZZZ000000');
        $r = $submit_request('Verifsessions', 'sau02', true, false);
        $pending_new = psc_after_response_pending();
        $check($msg_of($r) === 'request_sent' && count($mails) === 0 && $pending_new === 1, 'SAU-02 : nouvelle demande, e-mail avant la réponse (' . count($mails) . ', ' . $pending_new . ' en attente)');
        psc_after_response_run();
        if ($ics_before === '') update_option('psc_billing_org_ics', '');
        list($new_id, ) = $verify_token_of($mails);
        $check(count($mails) === 1 && $new_id > 0 && !empty($mails[0]['attachments']), 'SAU-02 : e-mail de confirmation (avec mandat SEPA) non envoyé après la réponse');
        foreach ((array) ($mails[0]['attachments'] ?? array()) as $f) {
            $check(!file_exists($f), 'SAU-02 : mandat SEPA temporaire laissé sur le disque');
        }
        remove_filter('pre_wp_mail', $slow_smtp, 1);
        $mails = array();
        $_POST = $_REQUEST = array();

        /* ---------- SAU-02 : second parent déjà inscrit, réponse neutre ---------- */
        // L'adresse d'un autre foyer en second parent ne se distingue plus
        // d'une adresse libre : la demande part, la mairie voit le conflit.
        $r = $submit_request('Verifsessions', 'sau02', false, true, array('second_parent_email' => strtoupper($emails['occupant'])));
        list($conflict_id, ) = $verify_token_of($mails);
        $check($msg_of($r) === 'request_sent' && count($mails) === 1 && $conflict_id > 0, 'SAU-02 : second parent inscrit ailleurs → ' . $msg_of($r) . ', ' . count($mails) . ' e-mail(s)');
        $conflict_req = Psc_Requests::get($conflict_id);
        $check($conflict_req && $conflict_req->second_parent_email === $emails['occupant'], 'SAU-02 : adresse du second parent non enregistrée dans la demande');
        $check($conflict_req && Psc_Requests::second_parent_conflict($conflict_req), 'SAU-02 : conflit du second parent non signalé à la mairie');
        $check(!Psc_Requests::second_parent_conflict((object) array('email' => $emails['sau02'], 'second_parent_email' => 'verify-sessions-libre@example.invalid')), 'SAU-02 : conflit signalé pour une adresse libre');
        $check(!Psc_Requests::second_parent_conflict((object) array('email' => $emails['titulaire'], 'second_parent_email' => $emails['second'])), 'SAU-02 : le second parent du foyer demandeur lui-même compté en conflit');
        $check(!Psc_Requests::second_parent_conflict((object) array('email' => $emails['sau02'], 'second_parent_email' => null)), 'SAU-02 : conflit signalé sans second parent');
        $mails = array();
        $_POST = $_REQUEST = array();

        /* ---------- PERF-07 : rapprochement supprimé avec le texte libre (RGPD-10) ---------- */
        $check(!method_exists('Psc_Requests', 'allergies_to_reconcile') && !has_action('admin_post_psc_reconcile_request_allergies'), 'PERF-07 : le rapprochement des allergies existe encore');

        /* ---------- PRA-14/L1 : horloge de la purge des demandes ---------- */
        $mk_unverified = function ($age) use ($wpdb, $t_req, $emails) {
            $wpdb->insert($t_req, array('email' => $emails['demande'], 'nom' => 'Horloge', 'prenom' => 'Test', 'status' => 'unverified', 'verified' => 0,
                'created_at' => wp_date('Y-m-d H:i:s', time() - $age)));
            return (int) $wpdb->insert_id;
        };
        $old_req = $mk_unverified(7 * DAY_IN_SECONDS + 30 * MINUTE_IN_SECONDS);
        $young_req = $mk_unverified(7 * DAY_IN_SECONDS - 30 * MINUTE_IN_SECONDS);
        Psc_Requests::cleanup();
        $check(!$wpdb->get_var($wpdb->prepare("SELECT id FROM $t_req WHERE id = %d", $old_req)), 'PRA-14/L1 : demande non confirmée de 7 j 30 min conservée');
        $check((bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM $t_req WHERE id = %d", $young_req)), 'PRA-14/L1 : demande non confirmée de 6 j 23 h 30 purgée');
        if (wp_timezone()->getOffset(new DateTime('now', new DateTimeZone('UTC'))) === 0) {
            WP_CLI::log('PRA-14/L1 : fuseau du site en UTC, le décalage d’horloge n’est pas exercé.');
        }

        /* ---------- PRA-18 : consultation en lecture seule ---------- */
        $ajax_year = new ReflectionMethod('Psc_Frontend_Inscriptions', 'ajax_year');
        $ajax_year->setAccessible(true);
        $imp_cache = new ReflectionProperty('Psc_Impersonation', 'active_cache');
        $imp_cache->setAccessible(true);
        $imp_set = new ReflectionProperty('Psc_Impersonation', 'active_cache_set');
        $imp_set->setAccessible(true);
        $year_queries = 0;
        $spy = function ($q) use (&$year_queries) {
            if (stripos($q, 'SHOW TABLES LIKE') !== false && strpos($q, psc_table('school_years')) !== false) $year_queries++;
            return $q;
        };
        add_filter('query', $spy);
        $imp_cache->setValue(null, (object) array('id' => 0, 'family_id' => $pid));
        $imp_set->setValue(null, true);
        $run(function () use ($ajax_year) { $ajax_year->invoke(null); });
        $check($year_queries === 0, 'PRA-18 : ensure_default() appelé pendant une consultation');
        $imp_cache->setValue(null, null);
        $imp_set->setValue(null, false);
        $run(function () use ($ajax_year) { $ajax_year->invoke(null); });
        $check($year_queries === 1, 'PRA-18 : ensure_default() non appelé hors consultation (sonde inopérante)');
        remove_filter('query', $spy);

        /* ---------- RGPD-04/L1 : journal sans identité ---------- */
        $t_audit = psc_table('audit_log');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT action, resume, acteur_libelle FROM $t_audit WHERE (famille_id = %d OR (objet_type = 'demande' AND objet_id IN (SELECT r.id FROM $t_req r WHERE r.email = %s))) AND horodatage >= %s",
            $pid, $emails['demande'], gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)
        ));
        $check(count($rows) > 0, 'RGPD-04/L1 : aucune ligne de journal relevée pour le foyer de test');
        foreach ($rows as $row) {
            foreach (array('resume', 'acteur_libelle') as $col) {
                $val = (string) $row->$col;
                $check(strpos($val, '@') === false && stripos($val, 'Verifsessions') === false && stripos($val, 'Verification') === false,
                    "RGPD-04/L1 : donnée d'identité dans $col de {$row->action}");
            }
        }
        $check((bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM $t_audit WHERE action = 'famille.connexion' AND famille_id = %d AND acteur_libelle LIKE %s", $pid, '%(second parent)%')),
            'RGPD-04/L1 : connexion du second parent sans rôle dans le libellé');
    } catch (Throwable $e) {
        $failures[] = 'exception ' . get_class($e) . ' : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
    } finally {
        if (isset($slow_smtp)) remove_filter('pre_wp_mail', $slow_smtp, 1);
        psc_after_response_run();
        remove_filter('pre_wp_mail', $capture_mail, 10);
        remove_filter('wp_redirect', $redirect, 99);
        remove_filter('wp_die_handler', $die_handler, 99);
        remove_filter('psc_rate_limit_enabled', '__return_false', 99);
        unset($_COOKIE[psc_session_cookie_name()]);
        Psc_Parents::reset_current_cache();
        $_GET = $_POST = $_REQUEST = array();
        $purge();
        $purge_requests();
        $purge_transients();
        $restore_options();
    }
    $check(get_option('psc_sidscm_intervenants', null) === $saved_intervenants, 'nettoyage : registre des intervenants non restauré à l’identique');
    // Valeur scalaire : le cache d'options peut rendre 0 pour '0'.
    $check(($saved_auto === null) === (get_option('psc_auto_approve_requests', null) === null) && (string) get_option('psc_auto_approve_requests', '') === (string) $saved_auto, 'nettoyage : réglage de validation automatique non restauré');
    $check((int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s AND (option_name LIKE %s OR option_name = 'psc_sidscm_intervenants')",
        '%' . $wpdb->esc_like('verify-sessions-') . '%', $wpdb->esc_like('_transient_') . '%'
    )) === 0, 'nettoyage : transient de test restant');

    if ($failures) {
        foreach ($failures as $f) WP_CLI::warning($f);
        WP_CLI::error(sprintf('%d/%d vérifications en échec.', count($failures), $checks));
    }
    WP_CLI::success(sprintf('%d vérifications OK.', $checks));
});
