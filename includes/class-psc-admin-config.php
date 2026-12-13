<?php
if (!defined('ABSPATH')) exit;

/**
 * Réglages de l'extension et modèles d'e-mails.
 */
class Psc_Admin_Config extends Psc_Admin_Base {

    public static function init() {
        add_action('admin_post_psc_save_settings', array(__CLASS__, 'handle_save_settings'));
        add_action('admin_post_psc_sidscm_unblock', array(__CLASS__, 'handle_sidscm_unblock'));
        add_action('admin_post_psc_save_tarif', array(__CLASS__, 'handle_save_tarif'));
        add_action('admin_post_psc_delete_tarif', array(__CLASS__, 'handle_delete_tarif'));
        add_action('admin_post_psc_save_email_templates', array(__CLASS__, 'handle_save_email_templates'));
        add_action('admin_post_psc_reset_email_template', array(__CLASS__, 'handle_reset_email_template'));
        add_action('admin_post_psc_reset_email_templates', array(__CLASS__, 'handle_reset_email_templates'));
    }

    /**
     * Nouveau tarif daté (P1-16) : un prix à partir d'une date, sans effet
     * sur les jours précédents (cf. Psc_Tarifs).
     */
    public static function handle_save_tarif() {
        self::guard('psc_save_tarif');
        $code = sanitize_text_field(wp_unslash($_POST['code'] ?? ''));
        $raw = str_replace(',', '.', sanitize_text_field(wp_unslash($_POST['prix'] ?? '')));
        $debut = psc_valid_date(psc_post('debut'));
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $raw) || (float) $raw > 1000 || !$debut) {
            wp_safe_redirect(admin_url('admin.php?page=psc_settings&psc_msg=tarif_invalid#psc-tarifs'));
            exit;
        }
        $avant = psc_billing_tariffs($debut)[$code]['price'] ?? null;
        $result = Psc_Tarifs::set($code, (int) round((float) $raw * 100), $debut);
        if (is_wp_error($result)) {
            wp_safe_redirect(admin_url('admin.php?page=psc_settings&psc_msg=tarif_invalid#psc-tarifs'));
            exit;
        }
        Psc_Audit::log('reglage.tarif', array(
            'objet_type' => 'reglage',
            'meta' => array('code' => $code, 'a_partir_du' => $debut, 'avant' => $avant, 'apres' => round((float) $raw, 2)),
            /* translators: 1: code du service, 2: nouveau tarif (« 1,50 € »), 3: date d'effet. */
            'resume' => sprintf(__('Tarif %1$s : %2$s à partir du %3$s.', 'periscolaire-registration'), $code, psc_format_euros($raw), date_i18n('d/m/Y', strtotime($debut))),
        ));
        wp_safe_redirect(admin_url('admin.php?page=psc_settings&psc_msg=tarif_saved#psc-tarifs'));
        exit;
    }

    /**
     * Levée du blocage d'un intervenant (SAC-02) : après trop de codes
     * erronés, l'intervenant est bloqué une heure ; la mairie peut le
     * débloquer sans attendre, sur toutes les connexions.
     */
    public static function handle_sidscm_unblock() {
        self::guard('psc_sidscm_unblock');
        $id = sanitize_key((string) psc_post('intervenant_id'));
        $row = null;
        foreach (Psc_Sidscm::intervenants() as $candidate) {
            if ((string) $candidate['id'] === $id) { $row = $candidate; break; }
        }
        if (!$row || !Psc_Sidscm::unblock($id)) {
            wp_safe_redirect(admin_url('admin.php?page=psc_settings&psc_msg=sidscm_unblock_invalid#psc-sidscm'));
            exit;
        }
        Psc_Audit::log('intervenant.deblocage', array(
            'objet_type' => 'reglage',
            'meta' => array('intervenant_id' => $id),
            /* translators: %s: nom de l'intervenant */
            'resume' => sprintf(__('Blocage de l’intervenant %s levé.', 'periscolaire-registration'), (string) $row['nom']),
        ));
        wp_safe_redirect(admin_url('admin.php?page=psc_settings&psc_msg=sidscm_unblocked#psc-sidscm'));
        exit;
    }

    /** Suppression d'un tarif pas encore entré en vigueur. */
    public static function handle_delete_tarif() {
        self::guard('psc_delete_tarif');
        $id = psc_post_int('id');
        $result = Psc_Tarifs::delete($id);
        if (is_wp_error($result)) {
            wp_safe_redirect(admin_url('admin.php?page=psc_settings&psc_msg=' . ($result->get_error_code() === 'past' ? 'tarif_refused' : 'tarif_invalid') . '#psc-tarifs'));
            exit;
        }
        Psc_Audit::log('reglage.tarif_suppression', array(
            'objet_type' => 'reglage', 'meta' => array('id' => $id),
            'resume' => __('Tarif à venir supprimé.', 'periscolaire-registration'),
        ));
        wp_safe_redirect(admin_url('admin.php?page=psc_settings&psc_msg=tarif_deleted#psc-tarifs'));
        exit;
    }

    /**
     * Enregistrement des réglages : chaque groupe de champs est lu,
     * assaini et écrit par une méthode dédiée, dans l'ordre historique du
     * formulaire (l'ordre des options modifiées est celui consigné au
     * journal). Règle unique pour une saisie invalide : le champ est
     * refusé, sa valeur précédente conservée, le reste enregistré, et
     * l'écran énumère les champs refusés (cf. refused_labels()).
     */
    public static function handle_save_settings() {
        self::guard('psc_save_settings');

        list($changed_options, $untrack) = self::track_changed_options();

        $refused = array();
        $creditor = self::read_creditor($refused);

        self::save_delays_and_switches();
        self::save_link_lifetimes();
        self::save_sidscm();
        self::save_contacts($refused);
        self::save_privacy($refused);
        self::save_calendar_url($refused);
        self::save_billing($creditor, $refused);
        self::save_documents();
        self::save_school_year($refused);

        // La liste des options modifiées (noms, jamais leur valeur —
        // certaines portent des coordonnées bancaires ou un code d'accès)
        // suffit à documenter QUOI a changé sans y exposer de secret.
        $untrack();
        $changed = $changed_options();
        Psc_Audit::log('reglage.modification', array(
            'objet_type' => 'reglage',
            'meta' => array('champs' => array_keys($changed)),
        ));

        if ($refused) {
            self::redirect('psc_settings', 'refused', array('refus' => implode(',', array_unique($refused))));
        }
        self::redirect('psc_settings', 'saved');
    }

    /**
     * Libellés des champs refusés à l'enregistrement, dans l'ordre de
     * l'écran ; une clé inconnue de l'URL est ignorée.
     *
     * @param string[] $keys
     * @return string[]
     */
    public static function refused_labels(array $keys) {
        $labels = array(
            'mairie_email'            => __('Adresse de la mairie', 'periscolaire-registration'),
            'conversations_email'     => __('Notifications des échanges familles', 'periscolaire-registration'),
            'school_calendar_ics_url' => __('URL du calendrier officiel (adresse web publique, http ou https)', 'periscolaire-registration'),
            'org_email'               => __('E-mail de contact', 'periscolaire-registration'),
            'org_ics'                 => __('Identifiant créancier SEPA (ICS)', 'periscolaire-registration'),
            'org_iban'                => __('IBAN du compte créancier', 'periscolaire-registration'),
            'org_bic'                 => __('BIC de la banque du créancier', 'periscolaire-registration'),
            'privacy_dpo_email'       => __('E-mail du DPO', 'periscolaire-registration'),
            'privacy_rights_email'    => __('E-mail pour exercer ses droits', 'periscolaire-registration'),
            'privacy_policy_url'      => __('Adresse de la notice complète', 'periscolaire-registration'),
            'reinscription'           => __('Fenêtre de réinscription (ouverture et fermeture toutes deux renseignées, l’ouverture au plus tard le jour de la fermeture)', 'periscolaire-registration'),
        );
        return array_values(array_intersect_key($labels, array_flip($keys)));
    }

    /**
     * Adresse e-mail facultative : vide efface, valide remplace, invalide
     * est refusée (valeur précédente conservée).
     *
     * @param string   $field
     * @param string   $option
     * @param string[] $refused
     */
    private static function save_optional_email($field, $option, array &$refused) {
        $raw = isset($_POST[$field]) ? trim((string) wp_unslash($_POST[$field])) : '';
        if ($raw === '') {
            update_option($option, '');
        } elseif (is_email($raw)) {
            update_option($option, sanitize_email($raw));
        } else {
            $refused[] = $field;
        }
    }

    /**
     * Options réellement modifiées par cet enregistrement (noms seuls,
     * jamais les valeurs) : le journal ne liste plus tous les champs du
     * formulaire comme « modifiés » (PRA-17). Retourne une fonction qui
     * livre les noms accumulés au fil des écritures et celle qui retire
     * les écouteurs.
     *
     * @return array{0: callable(): array<string, true>, 1: callable(): void}
     */
    private static function track_changed_options() {
        $changed = array();
        $track = function ($name, $old = null, $new = null) use (&$changed) {
            if (strpos((string) $name, 'psc_') !== 0) return;
            if (func_num_args() >= 3 && $old === $new) return;
            $changed[(string) $name] = true;
        };
        $on_update = function ($name, $old, $new) use ($track) { $track($name, $old, $new); };
        $on_add = function ($name) use ($track) { $track($name); };
        add_action('updated_option', $on_update, 10, 3);
        add_action('added_option', $on_add, 10, 1);
        $untrack = function () use ($on_update, $on_add) {
            remove_action('updated_option', $on_update, 10);
            remove_action('added_option', $on_add, 10);
        };
        $changed_options = function () use (&$changed) { return $changed; };
        return array($changed_options, $untrack);
    }

    /**
     * Coordonnées du créancier (IBAN, BIC, ICS), validées avant toute
     * sauvegarde : une valeur invalide est refusée (null, ou false pour
     * l'IBAN chiffré : valeur précédente conservée par save_billing()).
     * wp_die() si le chiffrement échoue — aucun réglage n'a alors été
     * modifié.
     *
     * @param string[] $refused
     * @return array{ics: ?string, iban_encrypted: string|null|false, bic: ?string}
     */
    private static function read_creditor(array &$refused) {
        $org_iban_raw = wp_unslash($_POST['org_iban'] ?? '');
        $org_bic_raw = wp_unslash($_POST['org_bic'] ?? '');
        $org_ics_raw = wp_unslash($_POST['org_ics'] ?? '');
        $org_iban = $org_iban_raw === '' ? '' : psc_valid_iban($org_iban_raw);
        if ($org_iban && !psc_iban_in_sepa_zone($org_iban)) $org_iban = false;
        $org_bic = $org_bic_raw === '' ? '' : psc_valid_bic($org_bic_raw);
        $org_ics = $org_ics_raw === '' ? '' : Psc_Sepa_Export::valid_ics($org_ics_raw);
        if ($org_ics === false) $refused[] = 'org_ics';
        if ($org_iban === false) $refused[] = 'org_iban';
        if ($org_bic === false) $refused[] = 'org_bic';

        $org_iban_encrypted = false;
        if ($org_iban !== false) {
            $org_iban_encrypted = psc_encrypt($org_iban === '' ? null : $org_iban);
            if (is_wp_error($org_iban_encrypted)) wp_die(esc_html($org_iban_encrypted->get_error_message()), '', array('response' => 500, 'back_link' => true));
        }

        return array(
            'ics'            => $org_ics === false ? null : $org_ics,
            'iban_encrypted' => $org_iban_encrypted,
            'bic'            => $org_bic === false ? null : $org_bic,
        );
    }

    /** Délai de prévenance (borné) et interrupteurs généraux. */
    private static function save_delays_and_switches() {
        // Délai de prévenance, borné pour éviter une valeur absurde. Il vit
        // dans l'année active (Psc_School_Year::lock_hours()) : l'option ne
        // sert que de repli, l'écrire seule restait sans effet.
        $hours = max(0, min(720, psc_post_int('lock_hours', psc_lock_hours())));
        update_option('psc_lock_hours', $hours);
        $year = Psc_School_Year::active();
        if ($year) Psc_School_Year::set_lock_hours($year->year_key, $hours);

        update_option('psc_notify_mairie', isset($_POST['notify_mairie']) ? 1 : 0);
        update_option('psc_copie_mairie_menu', isset($_POST['copie_mairie_menu']) ? 1 : 0);
        update_option('psc_copie_mairie_messages', isset($_POST['copie_mairie_messages']) ? 1 : 0);
        update_option('psc_impersonation_visible_famille', isset($_POST['impersonation_visible_famille']) ? 1 : 0);
        update_option('psc_auto_approve_requests', isset($_POST['auto_approve_requests']) ? 1 : 0);
        update_option('psc_assurance_review_mode', psc_post('assurance_review_mode') === 'manual' ? 'manual' : 'auto');
    }

    /**
     * Durées de validité des liens envoyés par e-mail, bornées pour
     * éviter une valeur absurde (lien de connexion : entre 5 min et
     * 24h ; lien de confirmation : entre 1 et 30 jours).
     */
    private static function save_link_lifetimes() {
        $login_ttl_minutes = psc_post_int('login_link_ttl_minutes', 30);
        update_option('psc_login_link_ttl_minutes', max(5, min(1440, $login_ttl_minutes)));
        $email_ttl_days = psc_post_int('email_confirmation_ttl_days', 3);
        update_option('psc_email_confirmation_ttl_days', max(1, min(30, $email_ttl_days)));
    }

    /** Écran des intervenants : intervenants nommés, page. */
    private static function save_sidscm() {
        // L'ancien code partagé n'ouvre plus rien (SAU-10) : sa valeur,
        // gardée en clair, disparaît au premier enregistrement.
        delete_option('psc_sidscm_access_code');
        if (class_exists('Psc_Sidscm')) {
            $rows = isset($_POST['sidscm_intervenants']) && is_array($_POST['sidscm_intervenants']) ? wp_unslash($_POST['sidscm_intervenants']) : array();
            update_option('psc_sidscm_intervenants', Psc_Sidscm::sanitize_intervenants($rows));
            // Codes refusés (trop courts, SEC-03) : noms gardés le temps de
            // l'affichage suivant, pour cet utilisateur seulement — jamais
            // dans l'URL.
            $rejected = method_exists('Psc_Sidscm', 'rejected_codes') ? Psc_Sidscm::rejected_codes() : array();
            if ($rejected) {
                set_transient('psc_sidscm_rejected_' . get_current_user_id(), array_values($rejected), 5 * MINUTE_IN_SECONDS);
            }
        }
        update_option('psc_sidscm_page_id', psc_post_int('sidscm_page_id', 0));
        update_option('psc_form_page_id', psc_post_int('form_page_id', 0));
    }

    /**
     * Adresses de la mairie, échanges, conservation des factures, délai et téléphone d'urgence.
     *
     * @param string[] $refused
     */
    private static function save_contacts(array &$refused) {
        self::save_optional_email('mairie_email', 'psc_mairie_email', $refused);
        self::save_optional_email('conversations_email', 'psc_conversations_email', $refused);

        update_option('psc_conversations_contenu_email', isset($_POST['conversations_contenu_email']) ? 1 : 0);

        // Conservation des factures (RGPD-08) : 10 ans révolus au minimum.
        update_option('psc_invoice_retention_enabled', isset($_POST['invoice_retention_enabled']) ? 1 : 0, false);
        update_option('psc_invoice_retention_years', max(10, min(30, psc_post_int('invoice_retention_years', 10))), false);

        $conv_delai = psc_post_int('conversations_delai_heures', 48);
        update_option('psc_conversations_delai_heures', max(1, min(240, $conv_delai)));
        $conv_tel = isset($_POST['conversations_telephone_urgence']) ? sanitize_text_field(wp_unslash($_POST['conversations_telephone_urgence'])) : '';
        update_option('psc_conversations_telephone_urgence', mb_substr(trim($conv_tel), 0, 40));

        // psc_supplier_email : déplacé vers Commande fournisseur > Réglages
        // (réorganisation du menu, §6) — cf.
        // Psc_Admin_Cantine::handle_save_supplier_settings(), qui seul
        // écrit désormais cette option.
    }

    /**
     * Confidentialité : notice des familles (cf. Psc_Privacy).
     *
     * @param string[] $refused
     */
    private static function save_privacy(array &$refused) {
        $municipality = isset($_POST['privacy_municipality']) ? sanitize_text_field(wp_unslash($_POST['privacy_municipality'])) : '';
        update_option('psc_privacy_municipality', mb_substr(trim($municipality), 0, 190));
        self::save_optional_email('privacy_dpo_email', 'psc_privacy_dpo_email', $refused);
        self::save_optional_email('privacy_rights_email', 'psc_privacy_rights_email', $refused);
        $policy_raw = isset($_POST['privacy_policy_url']) ? trim((string) wp_unslash($_POST['privacy_policy_url'])) : '';
        $policy_url = $policy_raw === '' ? '' : esc_url_raw($policy_raw, array('http', 'https'));
        if ($policy_raw !== '' && !preg_match('#^https?://[^\s/]+#i', $policy_url)) {
            $refused[] = 'privacy_policy_url';
        } else {
            update_option('psc_privacy_policy_url', $policy_url);
        }
    }

    /**
     * Adresse du calendrier : refusée si elle n'est pas une adresse web
     * publique — cf. validate_ics_url().
     *
     * @param string[] $refused
     */
    private static function save_calendar_url(array &$refused) {
        $ics_url = isset($_POST['school_calendar_ics_url']) ? esc_url_raw(wp_unslash($_POST['school_calendar_ics_url'])) : '';
        if ($ics_url === '' || !is_wp_error(Psc_School_Calendar::validate_ics_url($ics_url))) {
            update_option('psc_school_calendar_ics_url', $ics_url);
            return;
        }
        $refused[] = 'school_calendar_ics_url';
    }

    /**
     * En-tête et pied des factures, coordonnées du créancier (déjà
     * validées par read_creditor() : null / false = refusée, inchangée),
     * logos.
     *
     * @param array{ics: ?string, iban_encrypted: string|null|false, bic: ?string} $creditor
     * @param string[] $refused
     */
    private static function save_billing(array $creditor, array &$refused) {
        $billing_fields = array(
            'psc_billing_org_intro'   => 'sanitize_text_field',
            'psc_billing_org_name'    => 'sanitize_text_field',
            'psc_billing_org_address' => 'sanitize_text_field',
            'psc_billing_org_phone'   => 'sanitize_text_field',
            'psc_billing_org_fax'     => 'sanitize_text_field',
            'psc_billing_org_city'    => 'sanitize_text_field',
            'psc_billing_footer'      => 'sanitize_text_field',
        );
        foreach ($billing_fields as $option => $sanitizer) {
            $post_key = str_replace('psc_billing_', '', $option);
            $val = isset($_POST[$post_key]) ? call_user_func($sanitizer, wp_unslash($_POST[$post_key])) : '';
            update_option($option, $val);
        }
        self::save_optional_email('org_email', 'psc_billing_org_email', $refused);
        if ($creditor['ics'] !== null) update_option('psc_billing_org_ics', $creditor['ics']);
        if ($creditor['iban_encrypted'] !== false) update_option('psc_billing_org_iban', $creditor['iban_encrypted'], false);
        if ($creditor['bic'] !== null) update_option('psc_billing_org_bic', $creditor['bic'], false);
        update_option('psc_billing_logo_left_id',  absint(isset($_POST['logo_left_id'])  ? $_POST['logo_left_id']  : 0));
        update_option('psc_billing_logo_right_id', absint(isset($_POST['logo_right_id']) ? $_POST['logo_right_id'] : 0));
    }

    /** Documents PDF remis aux familles (règlements). */
    private static function save_documents() {
        update_option('psc_doc_reglement_interieur_id',   absint(isset($_POST['doc_reglement_interieur_id'])   ? $_POST['doc_reglement_interieur_id']   : 0));
        update_option('psc_doc_reglement_prelevement_id', absint(isset($_POST['doc_reglement_prelevement_id']) ? $_POST['doc_reglement_prelevement_id'] : 0));
    }

    /**
     * Table de passage d'année et fenêtre de réinscription. La fenêtre
     * n'est enregistrée que vide, ou complète et dans l'ordre : sinon
     * l'onglet Réinscription ne s'ouvrirait jamais, sans que rien ne le dise.
     *
     * @param string[] $refused
     */
    private static function save_school_year(array &$refused) {
        // Table de correspondance des classes (passage d'année) : un select
        // par classe existante vers sa classe suivante, ou "sortie".
        $progression = self::sanitize_progression(wp_unslash($_POST));
        update_option('psc_classe_progression', $progression);

        $debut_raw = trim((string) psc_post('reinscription_debut'));
        $fin_raw   = trim((string) psc_post('reinscription_fin'));
        $reins_debut = psc_valid_date($debut_raw);
        $reins_fin   = psc_valid_date($fin_raw);
        if ($debut_raw === '' && $fin_raw === '') {
            update_option('psc_reinscription_debut', '');
            update_option('psc_reinscription_fin', '');
        } elseif ($reins_debut && $reins_fin && $reins_debut <= $reins_fin) {
            update_option('psc_reinscription_debut', $reins_debut);
            update_option('psc_reinscription_fin', $reins_fin);
        } else {
            $refused[] = 'reinscription';
        }
    }

    /**
     * Table de passage d'année reçue du formulaire (champs progression_{code}) :
     * seule une classe connue ou « sortie » est acceptée ; une valeur
     * inconnue (formulaire forgé) conserve la correspondance en place, un
     * champ absent vaut « sortie » (comportement historique).
     *
     * @param array $input Données du formulaire, déjà déséchappées.
     * @return array [code => classe suivante | 'sortie']
     */
    public static function sanitize_progression(array $input) {
        $progression = array();
        $classes = array_keys(Psc_School_Years::classe_options());
        $current = Psc_School_Years::classe_progression();
        foreach ($classes as $code) {
            if ($code === '') continue;
            $next = isset($input['progression_' . $code]) && is_string($input['progression_' . $code])
                ? sanitize_text_field($input['progression_' . $code]) : 'sortie';
            if ($next !== 'sortie' && ($next === '' || !in_array($next, $classes, true))) {
                $next = isset($current[$code]) ? (string) $current[$code] : 'sortie';
            }
            $progression[$code] = $next;
        }
        return $progression;
    }

    public static function page_settings() {
        if (!current_user_can('psc_manage_config')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        $services = psc_billing_tariffs();
        $psc_classe_progression = Psc_School_Years::classe_progression();
        $psc_msg = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        include PSC_PATH . 'templates/admin-settings.php';
    }

    public static function handle_save_email_templates() {
        self::guard('psc_save_email_templates');
        $input = isset($_POST['templates']) ? wp_unslash($_POST['templates']) : array();
        Psc_Email_Templates::save(is_array($input) ? $input : array());
        Psc_Audit::log('reglage.modele_email', array(
            'objet_type' => 'reglage', 'meta' => array('modeles' => is_array($input) ? array_keys($input) : array()),
            'resume' => __('Modèles d’e-mails modifiés.', 'periscolaire-registration'),
        ));
        self::redirect('psc_email_templates', 'saved');
    }

    public static function handle_reset_email_template() {
        if (!current_user_can('psc_manage_config')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }
        $key = isset($_GET['key']) ? sanitize_key(wp_unslash($_GET['key'])) : '';
        check_admin_referer('psc_reset_email_template_' . $key);
        if ($key) {
            Psc_Email_Templates::reset($key);
            Psc_Audit::log('reglage.modele_email', array(
                'objet_type' => 'reglage', 'meta' => array('modele_reinitialise' => $key),
                'resume' => sprintf(__('Modèle d’e-mail « %s » réinitialisé.', 'periscolaire-registration'), $key),
            ));
        }
        self::redirect('psc_email_templates', 'reset_one');
    }

    public static function handle_reset_email_templates() {
        if (!current_user_can('psc_manage_config')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }
        check_admin_referer('psc_reset_email_templates');
        Psc_Email_Templates::reset();
        Psc_Audit::log('reglage.modele_email', array(
            'objet_type' => 'reglage', 'meta' => array('modeles_reinitialises' => 'tous'),
            'resume' => __('Tous les modèles d’e-mails réinitialisés.', 'periscolaire-registration'),
        ));
        self::redirect('psc_email_templates', 'reset_all');
    }

    public static function page_email_templates() {
        if (!current_user_can('psc_manage_config')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }
        $templates = Psc_Email_Templates::get_all();
        $psc_msg   = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        include PSC_PATH . 'templates/admin-email-templates.php';
    }
}
