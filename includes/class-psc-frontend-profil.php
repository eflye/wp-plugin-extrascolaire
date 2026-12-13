<?php
if (!defined('ABSPATH')) exit;

/**
 * Profil du foyer depuis « Mon profil » : état civil et coordonnées,
 * second parent facultatif, popin de découverte à la première connexion.
 * Le changement d'e-mail du titulaire suit un chemin séparé
 * (Psc_Parents::request_email_change), lancé depuis handle_parent_update_profile().
 */
class Psc_Frontend_Profil extends Psc_Frontend_Base {

    public static function init() {
        add_action('admin_post_nopriv_psc_parent_update_profile', array(__CLASS__, 'handle_parent_update_profile'));
        add_action('admin_post_psc_parent_update_profile', array(__CLASS__, 'handle_parent_update_profile'));
        add_action('admin_post_nopriv_psc_parent_enable_sepa', array(__CLASS__, 'handle_parent_enable_sepa'));
        add_action('admin_post_psc_parent_enable_sepa', array(__CLASS__, 'handle_parent_enable_sepa'));

        add_action('admin_post_nopriv_psc_parent_update_second_parent', array(__CLASS__, 'handle_parent_update_second_parent'));
        add_action('admin_post_psc_parent_update_second_parent', array(__CLASS__, 'handle_parent_update_second_parent'));
        add_action('admin_post_nopriv_psc_parent_remove_second_parent', array(__CLASS__, 'handle_parent_remove_second_parent'));
        add_action('admin_post_psc_parent_remove_second_parent', array(__CLASS__, 'handle_parent_remove_second_parent'));

        add_action('admin_post_nopriv_psc_parent_update_email_prefs', array(__CLASS__, 'handle_parent_update_email_prefs'));
        add_action('admin_post_psc_parent_update_email_prefs', array(__CLASS__, 'handle_parent_update_email_prefs'));

        add_action('admin_post_nopriv_psc_parent_dismiss_onboarding', array(__CLASS__, 'handle_parent_dismiss_onboarding'));
        add_action('admin_post_psc_parent_dismiss_onboarding', array(__CLASS__, 'handle_parent_dismiss_onboarding'));
    }

    /**
     * Mise à jour de l'état civil / coordonnées / adresse du foyer depuis
     * "Mon profil". Le changement d'e-mail suit un chemin séparé
     * (Psc_Parents::request_email_change) : il ne prend effet qu'après
     * confirmation par lien, jamais immédiatement.
     */
    public static function handle_parent_update_profile() {
        $parent = self::authed_parent('psc_parent_update_profile');
        if (!$parent) self::parent_form_redirect('auth');

        // L'adresse de connexion du titulaire ne se change que depuis une
        // session ouverte par cette adresse (SEC-02) : le second parent ne
        // peut pas évincer le titulaire, et une session sans identité de
        // connexion (cookie antérieur) doit d'abord se reconnecter. Contrôle
        // fait avant toute écriture : rien n'est enregistré en cas de refus.
        $new_email = strtolower(sanitize_email(psc_post('profil_email')));
        $email_changes = $new_email && $new_email !== strtolower((string) $parent->email);
        if ($email_changes) {
            $role = Psc_Parents::session_login_role();
            if ($role === '') self::parent_form_redirect('email_change_relogin');
            if ($role !== 'titulaire') self::parent_form_redirect('email_change_forbidden');
        }

        // Complétude et formats contrôlés ici et pas dans Psc_Parents::update() :
        // la même méthode écrit les coordonnées depuis l'approbation d'une
        // demande et depuis le backoffice (foyers créés par la mairie avec
        // l'e-mail et le nom seuls). Les téléphones restent facultatifs : seuls
        // ceux renseignés sont contrôlés, et enregistrés sous la forme
        // normalisée de psc_valid_phone(), comme celui du second parent.
        $profil_values = array(
            'prenom'      => psc_post('profil_prenom'),
            'nom'         => psc_post('profil_nom'),
            'adresse'     => psc_post('profil_adresse'),
            'code_postal' => psc_post('profil_code_postal'),
            'ville'       => psc_post('profil_ville'),
        );
        $profil_missing = psc_profile_missing_fields($profil_values);
        if ($profil_missing) {
            self::parent_form_redirect('profil_incomplete', array('psc_champs' => implode(',', $profil_missing)));
        }

        $profil_cps = $profil_values['code_postal'];
        $profil_phones = array();
        foreach (array('mobile' => psc_post('profil_tel_mobile'), 'fixe' => psc_post('profil_tel_fixe')) as $profil_kind => $profil_tel) {
            $profil_phones[$profil_kind] = $profil_tel !== '' ? psc_valid_phone($profil_tel) : '';
            if ($profil_phones[$profil_kind] === false) {
                self::parent_form_redirect('profil_invalid');
            }
        }
        if ($profil_cps !== '' && !psc_valid_postcode($profil_cps)) {
            self::parent_form_redirect('profil_invalid');
        }

        $result = Psc_Parents::update($parent->id, array(
            'nom'              => $profil_values['nom'],
            'prenom'           => $profil_values['prenom'],
            'telephone_mobile' => $profil_phones['mobile'],
            'telephone_fixe'   => $profil_phones['fixe'],
            'adresse'          => $profil_values['adresse'],
            'code_postal'      => $profil_values['code_postal'],
            'ville'            => $profil_values['ville'],
        ));
        if (is_wp_error($result)) self::parent_form_redirect('profil_error');

        if ($email_changes) {
            $r = Psc_Parents::request_email_change($parent->id, $new_email);
            if (is_wp_error($r)) self::parent_form_redirect($r->get_error_code() === 'psc_rate' ? 'email_change_rate' : 'email_taken');
            self::parent_form_redirect('profil_updated_email_pending');
        }

        self::parent_form_redirect('profil_updated');
    }

    /**
     * Choix de recevoir le menu de la cantine par e-mail, depuis « Mon
     * profil ». Réglage du foyer : titulaire et second parent peuvent le
     * modifier, comme les coordonnées (décision du 16/10/2026).
     */
    public static function handle_parent_update_email_prefs() {
        $parent = self::authed_parent('psc_parent_update_email_prefs');
        if (!$parent) self::parent_form_redirect('auth');

        $result = Psc_Parents::update($parent->id, array('menu_emails' => !empty($_POST['menu_emails']) ? 1 : 0));
        if ($result === false || is_wp_error($result)) self::parent_form_redirect('email_prefs_error');

        self::parent_form_redirect('email_prefs_updated');
    }

    /** Active le prélèvement depuis « Mon profil » avec les contrôles de l'inscription initiale. */
    public static function handle_parent_enable_sepa() {
        $parent = self::authed_parent('psc_parent_enable_sepa');
        if (!$parent) self::parent_form_redirect('auth');
        if (($parent->payment_mode ?? 'autre') === 'prelevement') {
            self::parent_form_redirect('profil_sepa_already');
        }

        $sepa = psc_validate_sepa_input();
        if (is_wp_error($sepa)) {
            // Codes littéraux : tests/unit/messages-portail.php vérifie que
            // chacun a son message.
            switch ($sepa->get_error_code()) {
                case 'sepa_reglement_required': self::parent_form_redirect('profil_sepa_reglement_required');
                case 'sepa_missing':            self::parent_form_redirect('profil_sepa_missing');
                case 'bad_iban':                self::parent_form_redirect('profil_sepa_bad_iban');
                case 'bad_bic':                 self::parent_form_redirect('profil_sepa_bad_bic');
                default:                        self::parent_form_redirect('profil_sepa_bad_postcode');
            }
        }
        $titulaire   = $sepa['titulaire'];
        $adresse     = $sepa['adresse'];
        $code_postal = $sepa['code_postal'];
        $ville       = $sepa['ville'];
        $iban        = $sepa['iban'];
        $bic         = $sepa['bic'];

        $rum = !empty($parent->sepa_mandate_ref)
            ? (string) $parent->sepa_mandate_ref
            : psc_parent_sepa_mandate_ref($parent->id);
        $accepted_at = current_time('mysql');
        $mandate = Psc_Sepa_Mandate::build_temp_pdf($rum, array(
            'titulaire'   => $titulaire,
            'adresse'     => $adresse,
            'code_postal' => $code_postal,
            'ville'       => $ville,
            'iban'        => $iban,
            'bic'         => $bic,
        ));

        $result = Psc_Parents::update($parent->id, array(
            'payment_mode'               => 'prelevement',
            'sepa_iban'                  => $iban,
            'sepa_bic'                   => $bic,
            'sepa_titulaire'             => $titulaire,
            'sepa_adresse'               => $adresse,
            'sepa_code_postal'           => $code_postal,
            'sepa_ville'                 => $ville,
            'sepa_mandate_ref'           => $rum,
            'sepa_reglement_accepted_at' => $accepted_at,
            'sepa_reglement_version_id'  => Psc_Document_Versions::current_id('reglement_prelevement'),
        ));
        if (is_wp_error($result) || $result === false) {
            if ($mandate && file_exists($mandate)) unlink($mandate);
            self::parent_form_redirect('profil_sepa_error');
        }

        // Code dédié (catégorie bancaire, rétention longue) : update()
        // journalise déjà le diff de champs sous famille.modification, mais
        // sans ce code-ci une activation de mandat resterait retenue comme
        // une simple modification de fiche (rétention normale, pas bancaire).
        Psc_Audit::log('sepa.mandat_active', array(
            'objet_type' => 'famille', 'objet_id' => (int) $parent->id, 'famille_id' => (int) $parent->id,
            'apres' => array('payment_mode' => 'prelevement', 'sepa_iban' => $iban),
            /* translators: %d: identifiant de la famille */
            'resume' => sprintf(__('Prélèvement SEPA activé pour la famille #%d.', 'periscolaire-registration'), (int) $parent->id),
        ));

        if (!$mandate) {
            Psc_Sepa_Mandate::log_not_generated(array('objet_type' => 'famille', 'objet_id' => (int) $parent->id, 'famille_id' => (int) $parent->id));
        }
        Psc_Mailer::send_sepa_enabled($parent, $mandate ? array($mandate) : array());
        if ($mandate && file_exists($mandate)) unlink($mandate);
        self::parent_form_redirect('profil_sepa_enabled');
    }

    /**
     * Enregistre/modifie le second parent (facultatif) depuis "Mon
     * profil". Chaque champ reste indépendamment optionnel — même
     * logique de validation que Psc_Requests::handle_submit() côté
     * inscription (Psc_Parents::update() revalide email/téléphone).
     */
    public static function handle_parent_update_second_parent() {
        $parent = self::authed_parent('psc_parent_update_second_parent');
        if (!$parent) self::parent_form_redirect('auth');

        // Compare AVANT l'écriture : un remplacement du second parent est
        // un changement d'identité d'accès — l'ancien titulaire de
        // l'adresse perd sessions ouvertes et lien encore valable.
        $previous_email = trim((string) $parent->second_parent_email);

        $result = Psc_Parents::update($parent->id, array(
            'second_parent_prenom'    => psc_post('second_parent_prenom'),
            'second_parent_nom'       => psc_post('second_parent_nom'),
            'second_parent_email'     => psc_post('second_parent_email'),
            'second_parent_telephone' => psc_post('second_parent_telephone'),
        ));
        if (is_wp_error($result)) {
            $codes = array(
                'psc_bad_second_parent_email'    => 'second_parent_bad_email',
                'psc_second_parent_email_taken'  => 'second_parent_email_taken',
                'psc_second_parent_email_same'   => 'second_parent_email_same',
                'psc_bad_second_parent_phone'    => 'second_parent_bad_phone',
            );
            self::parent_form_redirect($codes[$result->get_error_code()] ?? 'profil_error');
        }
        if (false === $result) self::parent_form_redirect('profil_error');

        // Un premier ajout ne retire aucun accès existant : conserver les sessions.
        // Seul le remplacement d’une adresse déjà autorisée impose une révocation.
        $new_email = sanitize_email(trim((string) psc_post('second_parent_email')));
        if ($previous_email !== '' && strcasecmp($new_email, $previous_email) !== 0) {
            Psc_Parents::revoke_access((int) $parent->id);
        }

        self::parent_form_redirect('second_parent_updated');
    }

    /**
     * Retire le second parent : vide les 4 champs. Il disparaît alors de
     * la liste des personnes autorisées (synthétisée à la lecture depuis
     * wp_psc_parents, jamais une ligne wp_psc_pickup_persons à supprimer).
     */
    public static function handle_parent_remove_second_parent() {
        $parent = self::authed_parent('psc_parent_remove_second_parent');
        if (!$parent) self::parent_form_redirect('auth');

        // 0 ligne modifiée vaut succès ; false ou WP_Error : rien n'a été
        // retiré, les accès restent tels quels.
        $result = Psc_Parents::update($parent->id, array(
            'second_parent_prenom'    => '',
            'second_parent_nom'       => '',
            'second_parent_email'     => '',
            'second_parent_telephone' => '',
        ));
        if (false === $result || is_wp_error($result)) self::parent_form_redirect('profil_error');

        // Changement d'identité d'accès : la personne retirée peut détenir
        // une session ouverte ou le lien commun encore valable — elles
        // meurent immédiatement (et durablement), pas « jusqu'à 12 h ».
        $role = Psc_Parents::session_login_role();
        Psc_Parents::revoke_access((int) $parent->id);
        // Renouveler uniquement la session qui vient d’effectuer le retrait,
        // avec la même identité de connexion (SEC-02). Un second parent qui
        // se retire lui-même garde une session sans identité.
        Psc_Parents::open_session((int) $parent->id, $role === 'titulaire' ? (string) $parent->email : '');

        self::parent_form_redirect('second_parent_removed');
    }

    /**
     * Popin de découverte affichée une seule fois, à la toute première
     * connexion (cf. templates/frontend-portal.php et
     * assets/js/portal.js:initOnboardingTour()) — plusieurs étapes
     * naviguées côté client (aucun aller-retour serveur entre elles),
     * un seul appel ici quand le parent la termine ou la passe. Le drapeau
     * est sur le foyer (wp_psc_parents), pas par personne : si le second
     * parent se connecte après le titulaire l'a déjà vue, elle ne
     * réapparaît pas — cohérent avec le compte partagé du foyer.
     */
    public static function handle_parent_dismiss_onboarding() {
        $parent = self::authed_parent('psc_parent_dismiss_onboarding');
        if (!$parent) self::parent_form_redirect('auth');

        global $wpdb;
        $wpdb->update(
            psc_table('parents'),
            array('onboarding_seen_at' => current_time('mysql')),
            array('id' => $parent->id),
            array('%s'),
            array('%d')
        );

        // Code volontairement absent de $psc_notices (templates/frontend-portal.php) :
        // aucun bandeau à afficher, la popin elle-même vient de se fermer.
        self::parent_form_redirect('onboarding_dismissed');
    }
}
