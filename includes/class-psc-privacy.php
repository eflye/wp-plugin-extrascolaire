<?php
if (!defined('ABSPATH')) exit;

/**
 * Intégration à l'outil natif WordPress « Exporter les données
 * personnelles » (Outils > Exporter les données personnelles).
 *
 * Les familles ne sont pas des comptes WordPress (Psc_Parents::current(),
 * jamais is_user_logged_in()) : l'outil natif retrouve donc le foyer par
 * adresse e-mail, comme il le fait déjà pour un compte utilisateur ou un
 * commentateur. Un agent autorisé (administrateur) déclenche l'export
 * depuis wp-admin ; ce n'est pas une action que la famille fait elle-même.
 *
 * Cette classe couvre également l'outil natif « Effacer les données
 * personnelles » (Outils > Effacer les données personnelles), ainsi que le
 * texte suggéré injecté dans le brouillon de la page de confidentialité
 * (Réglages > Confidentialité) via wp_add_privacy_policy_content().
 */
class Psc_Privacy {
    public static function init() {
        add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'register_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'register_eraser'));
        add_action('admin_init', array(__CLASS__, 'add_privacy_policy_content'));
    }

    /**
     * Réglages normalisés utilisés par les points de collecte et la notice.
     * Les valeurs par défaut sont volontairement marquées « à adapter » :
     * elles ne constituent jamais une notice juridique prête à publier.
     */
    public static function privacy_settings() {
        $settings = array(
            'municipality' => trim((string) get_option('psc_privacy_municipality', __('Collectivité (à adapter)', 'periscolaire-registration'))),
            'dpo_email'    => sanitize_email((string) get_option('psc_privacy_dpo_email', '')),
            'rights_email' => sanitize_email((string) get_option('psc_privacy_rights_email', '')),
            'policy_url'   => esc_url_raw((string) get_option('psc_privacy_policy_url', '')),
        );

        if ($settings['municipality'] === '') {
            $settings['municipality'] = __('Collectivité (à adapter)', 'periscolaire-registration');
        }
        if ($settings['dpo_email'] === '') {
            $settings['dpo_email'] = sanitize_email((string) get_option('admin_email', ''));
        }
        if ($settings['rights_email'] === '') {
            $settings['rights_email'] = $settings['dpo_email'];
        }

        return apply_filters('psc_privacy_settings', $settings);
    }

    /** Notice courte, réutilisable au formulaire public et dans le portail. */
    public static function privacy_notice_html($context = 'guest') {
        $settings = self::privacy_settings();
        $html = '<p class="psc-privacy-notice">'
            . esc_html(sprintf(
                /* translators: %s: nom de la collectivité */
                __('Les données sont traitées par %s pour gérer les inscriptions périscolaires, la sécurité des enfants et la facturation.', 'periscolaire-registration'),
                $settings['municipality']
            ))
            . '</p>';

        if ($settings['policy_url'] !== '') {
            $html .= '<p class="psc-privacy-notice-link"><a href="' . esc_url($settings['policy_url']) . '">'
                . esc_html__('Lire la notice de confidentialité', 'periscolaire-registration')
                . '</a></p>';
        }

        if ($settings['rights_email'] !== '') {
            $html .= '<p class="psc-privacy-notice-contact">'
                . esc_html__('Pour exercer vos droits :', 'periscolaire-registration') . ' '
                . '<a href="mailto:' . esc_attr($settings['rights_email']) . '">' . esc_html($settings['rights_email']) . '</a></p>';
        }

        return apply_filters('psc_privacy_notice_html', $html, $context);
    }

    /**
     * wp_add_privacy_policy_content() n'affiche rien tant qu'un administrateur
     * n'a pas cliqué sur « Copier le texte suggéré » depuis Réglages >
     * Confidentialité : le texte reste une suggestion à relire, adapter (nom
     * de la mairie, coordonnées du DPO) et publier soi-même, jamais publié
     * automatiquement à la place de l'équipe.
     */
    public static function add_privacy_policy_content() {
        if (!function_exists('wp_add_privacy_policy_content')) return;

        $content = '<p class="privacy-policy-tutorial">' . esc_html__('Ce texte est une suggestion à adapter (coordonnées de la mairie, du délégué à la protection des données) puis à publier sur votre page de confidentialité.', 'periscolaire-registration') . '</p>';

        $content .= '<h3>' . esc_html__('Inscriptions périscolaires', 'periscolaire-registration') . '</h3>';

        $content .= '<p>' . esc_html__('Lorsque vous inscrivez un enfant aux services périscolaires (garderie, cantine, accueil du soir), nous collectons et conservons les données suivantes :', 'periscolaire-registration') . '</p>';
        $content .= '<ul>'
            . '<li>' . esc_html__('Identité et coordonnées du ou des responsables légaux (nom, prénom, adresse, téléphone, e-mail).', 'periscolaire-registration') . '</li>'
            . '<li>' . esc_html__('Identité de l’enfant, sa classe et son année de scolarité.', 'periscolaire-registration') . '</li>'
            . '<li>' . esc_html__('Régimes alimentaires déclarés et signalement, par la famille, d’un échange à prévoir avec la mairie au sujet de l’alimentation (aucun détail médical n’est demandé dans ce parcours).', 'periscolaire-registration') . '</li>'
            . '<li>' . esc_html__('Rythme de fréquentation et présences (planning, pointage).', 'periscolaire-registration') . '</li>'
            . '<li>' . esc_html__('Personnes autorisées à récupérer l’enfant.', 'periscolaire-registration') . '</li>'
            . '<li>' . esc_html__('Justificatifs d’assurance scolaire déposés par la famille.', 'periscolaire-registration') . '</li>'
            . '<li>' . esc_html__('Données de facturation et, en cas de paiement par prélèvement, l’IBAN et le mandat SEPA associés (chiffrés).', 'periscolaire-registration') . '</li>'
            . '<li>' . esc_html__('Échanges écrits entre la famille et la mairie via la messagerie du portail.', 'periscolaire-registration') . '</li>'
            . '</ul>';

        $content .= '<p><strong>' . esc_html__('Pourquoi collectons-nous ces données ?', 'periscolaire-registration') . '</strong> '
            . esc_html__('Ces informations sont nécessaires à la gestion de l’inscription, à l’organisation du service et à sa facturation. Le signalement alimentaire sert uniquement à déclencher un échange oral avec la mairie ; la décision opérationnelle « cantine sans repas » est ensuite prise par la mairie.', 'periscolaire-registration') . '</p>';

        $content .= '<p><strong>' . esc_html__('Combien de temps conservons-nous ces données ?', 'periscolaire-registration') . '</strong> '
            . esc_html__('Les données de scolarité et de santé sont conservées le temps de la relation avec le service périscolaire. Les pièces comptables (factures) sont conservées dix ans, conformément à l’obligation légale de conservation des documents comptables, même après la fin de l’inscription.', 'periscolaire-registration') . '</p>';

        $content .= '<p><strong>' . esc_html__('Vos droits.', 'periscolaire-registration') . '</strong> '
            . esc_html__('Conformément au Règlement Général sur la Protection des Données, vous disposez d’un droit d’accès, de rectification et d’effacement de vos données. Une demande d’export ou d’effacement peut être traitée depuis les outils de confidentialité de ce site (Outils > Exporter/Effacer les données personnelles) ; le droit à l’effacement ne s’applique pas aux pièces comptables dont la conservation est une obligation légale.', 'periscolaire-registration') . '</p>';

        wp_add_privacy_policy_content(
            __('Inscriptions périscolaires', 'periscolaire-registration'),
            wp_kses_post($content)
        );
    }

    public static function register_exporter($exporters) {
        $exporters['periscolaire-registration-familles'] = array(
            'exporter_friendly_name' => __('Périscolaire — données de la famille', 'periscolaire-registration'),
            'callback'               => array(__CLASS__, 'export_family_data'),
        );
        return $exporters;
    }

    /**
     * Le volume de données d'un foyer (quelques enfants, une année
     * scolaire de planning, quelques factures et échanges) reste borné :
     * tout est renvoyé en une seule page plutôt que d'implémenter une
     * pagination incrémentale — done=true dès le premier appel.
     */
    public static function export_family_data($email_address, $page = 1) {
        $email_address = trim((string) wp_unslash($email_address));
        $parent = self::find_family_by_email($email_address);
        if (!$parent) {
            // Famille jamais validée : seules ses demandes d'inscription
            // existent (RGPD-03).
            $items = self::request_items(array($email_address));
            if ($items && class_exists('Psc_Audit')) {
                Psc_Audit::log('privacy.export', array('objet_type' => 'demande', 'meta' => array('demandes' => count($items))));
            }
            return array('data' => $items, 'done' => true);
        }

        // Adresse du seul second parent : il obtient ses propres données et
        // celles des enfants communs, pas les coordonnées du titulaire ni
        // les données de facturation du foyer (RGPD-05).
        $requested = strtolower(sanitize_email($email_address));
        $second_only = $requested !== strtolower((string) $parent->email)
            && $parent->second_parent_email && $requested === strtolower((string) $parent->second_parent_email);

        if (class_exists('Psc_Audit')) {
            Psc_Audit::log('privacy.export', array('famille_id' => (int) $parent->id, 'objet_type' => 'famille', 'objet_id' => (int) $parent->id, 'meta' => array('portee' => $second_only ? 'second_parent' : 'foyer')));
        }

        if ($second_only) return array('data' => self::second_parent_export_items($parent), 'done' => true);

        $items = array();

        $items[] = array(
            'group_id'    => 'psc-famille-profil',
            'group_label' => __('Périscolaire — profil de la famille', 'periscolaire-registration'),
            'item_id'     => 'psc-famille-' . $parent->id,
            'data'        => self::profile_fields($parent),
        );

        foreach (self::children_of_parent($parent->id) as $child) {
            $items = array_merge($items, self::child_export_items($child));
        }
        $items = array_merge($items, self::household_export_items($parent));

        $items = array_merge($items, self::request_items(array($parent->email, $parent->second_parent_email)));

        foreach (self::message_receipts_of_family($parent->id) as $receipt) {
            $items[] = array(
                'group_id'    => 'psc-diffusions',
                'group_label' => __('Périscolaire — messages de la mairie reçus', 'periscolaire-registration'),
                'item_id'     => 'psc-diffusion-' . $receipt->id,
                'data'        => array(
                    array('name' => __('Message', 'periscolaire-registration'), 'value' => (string) $receipt->titre),
                    array('name' => __('Envoyé le', 'periscolaire-registration'), 'value' => (string) $receipt->date_envoi),
                    array('name' => __('Statut de l’e-mail', 'periscolaire-registration'), 'value' => self::code_label('email', $receipt->email_statut)),
                    array('name' => __('Lu le', 'periscolaire-registration'), 'value' => (string) $receipt->vu_le),
                    array('name' => __('Accusé de lecture le', 'periscolaire-registration'), 'value' => (string) $receipt->accuse_le),
                ),
            );
        }

        return array('data' => $items, 'done' => true);
    }

    /** Groupes d'export propres à un enfant (fiche, scolarité, planning, présences, personnes autorisées). */
    private static function child_export_items($child) {
        $items = array();
        $items[] = array(
            'group_id'    => 'psc-enfants',
            'group_label' => __('Périscolaire — enfants', 'periscolaire-registration'),
            'item_id'     => 'psc-enfant-' . $child->id,
            'data'        => self::child_fields($child),
        );

        foreach (self::enrollments_of_child($child->id) as $enrollment_data) {
            $items[] = array(
                'group_id'    => 'psc-scolarite',
                'group_label' => __('Périscolaire — scolarité par année', 'periscolaire-registration'),
                'item_id'     => 'psc-scolarite-' . $enrollment_data['item_key'],
                'data'        => $enrollment_data['fields'],
            );
        }

        $planning = self::planning_fields_for_child($child->id);
        if ($planning) {
            $items[] = array(
                'group_id'    => 'psc-planning',
                'group_label' => __('Périscolaire — planning (rythme et exceptions)', 'periscolaire-registration'),
                'item_id'     => 'psc-planning-' . $child->id,
                'data'        => $planning,
            );
        }

        foreach (self::pickup_persons_of_child($child->id) as $pp) {
            $items[] = array(
                'group_id'    => 'psc-personnes-autorisees',
                'group_label' => __('Périscolaire — personnes autorisées à récupérer un enfant', 'periscolaire-registration'),
                'item_id'     => 'psc-personne-' . $pp->id,
                'data'        => self::pickup_person_fields($pp, $child),
            );
        }

        $presences = self::attendance_fields_for_child($child->id);
        if ($presences) {
            $items[] = array(
                'group_id'    => 'psc-presences',
                'group_label' => __('Périscolaire — présences et heures', 'periscolaire-registration'),
                'item_id'     => 'psc-presences-' . $child->id,
                'data'        => $presences,
            );
        }
        $history = self::pickup_history_fields_for_child($child->id);
        if ($history) {
            $items[] = array(
                'group_id'    => 'psc-historique-autorises',
                'group_label' => __('Périscolaire — historique des personnes autorisées', 'periscolaire-registration'),
                'item_id'     => 'psc-historique-autorises-' . $child->id,
                'data'        => $history,
            );
        }
        return $items;
    }

    /** Groupes d'export du foyer : factures, échanges, consultations par la mairie. */
    private static function household_export_items($parent) {
        $items = array();
        if (class_exists('Psc_Invoices')) {
            foreach (Psc_Invoices::get_for_parent($parent->id) as $invoice) {
                $items[] = array(
                    'group_id'    => 'psc-factures',
                    'group_label' => __('Périscolaire — factures', 'periscolaire-registration'),
                    'item_id'     => 'psc-facture-' . $invoice->id,
                    'data'        => self::invoice_fields($invoice),
                );
            }
            // Versions reçues puis remplacées par une rectification.
            foreach (Psc_Invoices::sent_versions_for_parent($parent->id) as $version) {
                $items[] = array(
                    'group_id'    => 'psc-factures',
                    'group_label' => __('Périscolaire — factures', 'periscolaire-registration'),
                    'item_id'     => 'psc-facture-' . $version->invoice_id . '-v' . $version->version,
                    'data'        => array(
                        array('name' => __('Mois', 'periscolaire-registration'), 'value' => Psc_Invoices::month_label($version->mois)),
                        array('name' => __('N° facture', 'periscolaire-registration'), 'value' => Psc_Invoices::number((int) $version->invoice_id, $version->mois, (int) $version->version)),
                        array('name' => __('Montant', 'periscolaire-registration'), 'value' => number_format_i18n((float) $version->total, 2) . ' €'),
                        array('name' => __('Envoyée le', 'periscolaire-registration'), 'value' => (string) $version->sent_at),
                        array('name' => __('Remplacée le', 'periscolaire-registration'), 'value' => (string) $version->archived_at),
                    ),
                );
            }
        }

        if (class_exists('Psc_Conversations')) {
            foreach (Psc_Conversations::list_for_family($parent->id) as $conversation) {
                $messages = Psc_Conversations::messages($conversation->id);
                $items[] = array(
                    'group_id'    => 'psc-echanges',
                    'group_label' => __('Périscolaire — échanges avec la mairie', 'periscolaire-registration'),
                    'item_id'     => 'psc-echange-' . $conversation->id,
                    'data'        => self::conversation_fields($conversation, $messages),
                );
            }
        }

        $consultations = self::impersonation_fields($parent->id);
        if ($consultations) {
            $items[] = array(
                'group_id'    => 'psc-consultations',
                'group_label' => __('Périscolaire — consultations de l’espace famille par la mairie', 'periscolaire-registration'),
                'item_id'     => 'psc-consultations-' . $parent->id,
                'data'        => $consultations,
            );
        }
        return $items;
    }

    /** Export visant l'adresse du seul second parent : ses coordonnées, les enfants, ses demandes. */
    private static function second_parent_export_items($parent) {
        $items = array(array(
            'group_id'    => 'psc-famille-profil',
            'group_label' => __('Périscolaire — profil de la famille', 'periscolaire-registration'),
            'item_id'     => 'psc-famille-' . $parent->id,
            'data'        => array(
                array('name' => __('Second parent — prénom', 'periscolaire-registration'), 'value' => (string) $parent->second_parent_prenom),
                array('name' => __('Second parent — nom', 'periscolaire-registration'), 'value' => (string) $parent->second_parent_nom),
                array('name' => __('Second parent — e-mail', 'periscolaire-registration'), 'value' => (string) $parent->second_parent_email),
                array('name' => __('Second parent — téléphone', 'periscolaire-registration'), 'value' => (string) $parent->second_parent_telephone),
            ),
        ));
        foreach (self::children_of_parent($parent->id) as $child) {
            $items = array_merge($items, self::child_export_items($child));
        }
        return array_merge($items, self::request_items(array($parent->second_parent_email), true));
    }

    /** Présences pointées (tous services, toutes années). */
    private static function attendance_fields_for_child($child_id) {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT jour_date, service, present, arrival_time, departure_time FROM ' . psc_table('attendance') . ' WHERE child_id = %d ORDER BY jour_date, service',
            $child_id
        ));
        $fields = array();
        foreach ($rows as $row) {
            $fields[] = array(
                /* translators: 1: date, 2: code du service */
                'name'  => sprintf(__('Pointage du %1$s (%2$s)', 'periscolaire-registration'), $row->jour_date, $row->service),
                // present NULL = ligne ouverte mais jamais pointée (schéma 4.22.0).
                'value' => trim(($row->present === null ? __('à pointer', 'periscolaire-registration') : ((int) $row->present === 1 ? __('présent', 'periscolaire-registration') : __('absent', 'periscolaire-registration')))
                    /* translators: %s: heure d'arrivée */
                    . ($row->arrival_time ? ' · ' . sprintf(__('arrivée %s', 'periscolaire-registration'), $row->arrival_time) : '')
                    /* translators: %s: heure de départ */
                    . ($row->departure_time ? ' · ' . sprintf(__('départ %s', 'periscolaire-registration'), $row->departure_time) : '')),
            );
        }
        return $fields;
    }

    /** Historique (append-only) des personnes autorisées : instantané de chaque modification. */
    private static function pickup_history_fields_for_child($child_id) {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT action, person_snapshot, source, acteur_label, created_at FROM ' . psc_table('pickup_history') . ' WHERE child_id = %d ORDER BY id',
            $child_id
        ));
        $fields = array();
        foreach ($rows as $row) {
            $snapshot = json_decode((string) $row->person_snapshot, true);
            $parts = array();
            if (is_array($snapshot)) {
                foreach ($snapshot as $key => $value) {
                    if (is_scalar($value) && (string) $value !== '') $parts[] = $key . ' : ' . $value;
                }
            }
            $fields[] = array(
                /* translators: 1: date, 2: action (ajout, modification, retrait) */
                'name'  => sprintf(__('%1$s — %2$s', 'periscolaire-registration'), $row->created_at, $row->action),
                'value' => implode(' ; ', $parts),
            );
        }
        return $fields;
    }

    /** Consultations de l'espace famille par un agent de la mairie (motif, période). */
    private static function impersonation_fields($family_id) {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT motif_type, motif_detail, started_at, ended_at FROM ' . psc_table('impersonations') . ' WHERE family_id = %d ORDER BY id',
            $family_id
        ));
        $fields = array();
        foreach ($rows as $row) {
            $fields[] = array(
                /* translators: %s: date de début de la consultation */
                'name'  => sprintf(__('Consultation du %s', 'periscolaire-registration'), $row->started_at),
                'value' => trim($row->motif_type . ($row->motif_detail ? ' — ' . $row->motif_detail : '') . ($row->ended_at ? ' · ' . sprintf(/* translators: %s: date de fin de la consultation */ __('fin %s', 'periscolaire-registration'), $row->ended_at) : '')),
            );
        }
        return $fields;
    }

    private static function anonymized_parent_email($parent_id) {
        return 'famille-supprimee-' . (int) $parent_id . '@invalide.local';
    }

    /**
     * Fiche anonymisée par anonymized_parent_fields() : conservée pour ses
     * factures, elle ne se modifie ni ne se réactive (CPT-04).
     */
    public static function is_anonymized_parent($parent) {
        return $parent && isset($parent->email, $parent->id)
            && (string) $parent->email === self::anonymized_parent_email((int) $parent->id);
    }

    /* ------------------------------------------------------------------ */
    /* Demandes d'inscription et accusés de lecture (RGPD-03)              */
    /* ------------------------------------------------------------------ */

    /**
     * Demandes d'inscription dont l'adresse est celle du demandeur ou du
     * second parent déclaré, quel que soit leur statut.
     *
     * @param string[] $emails
     * @return object[]
     */
    public static function requests_for_emails(array $emails) {
        global $wpdb;
        $emails = self::normalize_emails($emails);
        if (!$emails) return array();
        $ph = implode(',', array_fill(0, count($emails), '%s'));
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . psc_table('requests') . " WHERE LOWER(email) IN ($ph) OR LOWER(second_parent_email) IN ($ph) ORDER BY id",
            array_merge($emails, $emails)
        ));
    }

    /**
     * Efface les demandes d'inscription déposées depuis ces adresses
     * (justificatifs en attente compris). Une demande déposée par un autre
     * demandeur, qui cite l'une de ces adresses comme second parent, n'est
     * jamais supprimée : seuls ses champs second_parent_* sont vidés, quelle
     * que soit la portée de l'effacement (RGP-07).
     *
     * @param string[] $emails
     * @return int Nombre de demandes supprimées ou modifiées.
     */
    public static function forget_requests(array $emails) {
        global $wpdb;
        $emails = self::normalize_emails($emails);
        $count = 0;
        foreach (self::requests_for_emails($emails) as $request) {
            $is_requester = in_array(strtolower((string) $request->email), $emails, true);
            if (!$is_requester) {
                $wpdb->update(psc_table('requests'), array(
                    'second_parent_prenom' => null, 'second_parent_nom' => null,
                    'second_parent_email' => null, 'second_parent_telephone' => null,
                ), array('id' => (int) $request->id));
                $count++;
                continue;
            }
            if (class_exists('Psc_Assurances')) Psc_Assurances::delete_pending_files((int) $request->id);
            $count += (int) $wpdb->delete(psc_table('requests'), array('id' => (int) $request->id), array('%d'));
        }
        return $count;
    }

    /** Accusés de lecture et jetons des diffusions d'une famille (aucune clé étrangère ne les couvre). */
    public static function delete_message_receipts($family_id) {
        global $wpdb;
        return (int) $wpdb->delete(psc_table('message_destinataires'), array('family_id' => (int) $family_id), array('%d'));
    }

    private static function normalize_emails(array $emails) {
        $out = array();
        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && is_email($email) && !in_array($email, $out, true)) $out[] = $email;
        }
        return $out;
    }

    private static function message_receipts_of_family($family_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT d.id, d.email_statut, d.vu_le, d.accuse_le, m.titre, m.date_envoi FROM ' . psc_table('message_destinataires') . ' d
             LEFT JOIN ' . psc_table('messages') . ' m ON m.id = d.message_id
             WHERE d.family_id = %d ORDER BY d.id',
            (int) $family_id
        ));
    }

    /** Groupe d'export « demandes d'inscription » pour ces adresses. */
    private static function request_items(array $emails, $second_only = false) {
        $items = array();
        $own = self::normalize_emails($emails);
        foreach (self::requests_for_emails($emails) as $request) {
            // Visé seulement comme second parent d'une demande déposée par
            // l'autre parent : ses propres champs et les enfants, pas les
            // coordonnées ni les données bancaires du demandeur.
            $limited = $second_only || !in_array(strtolower((string) $request->email), $own, true);
            $items[] = array(
                'group_id'    => 'psc-demandes',
                'group_label' => __('Périscolaire — demandes d’inscription', 'periscolaire-registration'),
                'item_id'     => 'psc-demande-' . $request->id,
                'data'        => self::request_fields($request, $limited),
            );
        }
        return $items;
    }

    /**
     * Libellé lisible d'un code de statut restitué dans l'archive ; un code
     * inconnu est restitué tel quel plutôt que perdu.
     */
    private static function code_label($kind, $code) {
        $code = (string) $code;
        $labels = array(
            'demande' => array(
                'unverified' => __('Adresse e-mail non confirmée', 'periscolaire-registration'),
                'pending'    => __('En attente de traitement', 'periscolaire-registration'),
                'approved'   => __('Acceptée', 'periscolaire-registration'),
                'rejected'   => __('Refusée', 'periscolaire-registration'),
            ),
            'inscription' => array(
                'inscrit' => __('Inscrit', 'periscolaire-registration'),
                'sorti'   => __('Sorti', 'periscolaire-registration'),
            ),
            'personne' => array(
                'active'  => __('Autorisée', 'periscolaire-registration'),
                'retiree' => __('Retirée', 'periscolaire-registration'),
            ),
            'conversation' => array(
                'ouverte' => __('Ouvert', 'periscolaire-registration'),
                'close'   => __('Clos', 'periscolaire-registration'),
            ),
            'email' => array(
                'non_envoye' => __('Non envoyé', 'periscolaire-registration'),
                'envoye'     => __('Envoyé', 'periscolaire-registration'),
                'echec'      => __('Échec de l’envoi', 'periscolaire-registration'),
            ),
        );
        return isset($labels[$kind][$code]) ? $labels[$kind][$code] : $code;
    }

    private static function request_fields($request, $limited = false) {
        if ($limited) {
            return array_merge(array(
                array('name' => __('Déposée le', 'periscolaire-registration'), 'value' => (string) $request->created_at),
                array('name' => __('Statut', 'periscolaire-registration'), 'value' => self::code_label('demande', $request->status)),
                array('name' => __('Second parent', 'periscolaire-registration'), 'value' => trim($request->second_parent_prenom . ' ' . $request->second_parent_nom . ' ' . $request->second_parent_email . ' ' . $request->second_parent_telephone)),
            ), self::request_children_fields($request));
        }
        $fields = array(
            array('name' => __('Déposée le', 'periscolaire-registration'), 'value' => (string) $request->created_at),
            array('name' => __('Statut', 'periscolaire-registration'), 'value' => self::code_label('demande', $request->status)),
            array('name' => __('Décidée le', 'periscolaire-registration'), 'value' => (string) $request->decided_at),
            array('name' => __('E-mail', 'periscolaire-registration'), 'value' => (string) $request->email),
            array('name' => __('Nom', 'periscolaire-registration'), 'value' => (string) $request->nom),
            array('name' => __('Prénom', 'periscolaire-registration'), 'value' => (string) $request->prenom),
            array('name' => __('Téléphone', 'periscolaire-registration'), 'value' => (string) $request->telephone),
            array('name' => __('Adresse', 'periscolaire-registration'), 'value' => trim($request->adresse . ' ' . $request->code_postal . ' ' . $request->ville)),
            array('name' => __('Second parent', 'periscolaire-registration'), 'value' => trim($request->second_parent_prenom . ' ' . $request->second_parent_nom . ' ' . $request->second_parent_email . ' ' . $request->second_parent_telephone)),
            array('name' => __('Message', 'periscolaire-registration'), 'value' => (string) $request->message),
            array('name' => __('Mode de paiement', 'periscolaire-registration'), 'value' => (string) $request->payment_mode),
        );
        if (!empty($request->sepa_iban) && function_exists('psc_decrypt')) {
            $iban = (string) psc_decrypt($request->sepa_iban);
            $fields[] = array('name' => __('IBAN (partiellement masqué)', 'periscolaire-registration'), 'value' => function_exists('psc_mask_iban') ? psc_mask_iban($iban) : self::mask_iban($iban));
        }
        if (!empty($request->sepa_titulaire)) {
            $fields[] = array('name' => __('Titulaire du compte', 'periscolaire-registration'), 'value' => (string) $request->sepa_titulaire);
        }
        return array_merge($fields, self::request_children_fields($request));
    }

    private static function request_children_fields($request) {
        $fields = array();
        $children = json_decode((string) $request->children_json, true);
        if (is_array($children)) {
            foreach (array_values($children) as $i => $c) {
                if (!is_array($c)) continue;
                $fields[] = array(
                    /* translators: %d: rang de l'enfant dans la demande */
                    'name'  => sprintf(__('Enfant %d', 'periscolaire-registration'), $i + 1),
                    'value' => trim(($c['prenom'] ?? '') . ' ' . ($c['nom'] ?? '') . ' ' . ($c['date_naissance'] ?? '') . ' ' . ($c['classe'] ?? '')),
                );
            }
        }
        return $fields;
    }

    public static function register_eraser($erasers) {
        $erasers['periscolaire-registration-familles'] = array(
            'eraser_friendly_name' => __('Périscolaire — données de la famille', 'periscolaire-registration'),
            'callback'             => array(__CLASS__, 'erase_family_data'),
        );
        return $erasers;
    }

    /**
     * Le second parent n'a jamais de ligne propre : c'est un jeu de champs
     * dénormalisés sur la ligne du parent titulaire. Une demande visant
     * l'adresse du second parent n'efface donc que ces quatre champs — le
     * reste du foyer (parent titulaire, enfants, planning, factures,
     * échanges) reste le service en cours de l'autre parent.
     *
     * Une demande visant l'adresse du parent titulaire déclenche l'effacement
     * complet du foyer, à une exception près : les factures. L'article 17§3-b
     * du RGPD écarte le droit à l'effacement quand le traitement reste
     * nécessaire au respect d'une obligation légale — ici la conservation
     * décennale des pièces comptables imposée par le Code de commerce. Tant
     * qu'une facture existe, la ligne « parents » n'est donc pas supprimée
     * mais anonymisée sur place : les factures gardent un parent_id qui
     * pointe vers une ligne réelle. Sans facture, elle est supprimée — le
     * chemin est celui de Psc_Admin_Familles::delete_family() (RGPD-13).
     */
    public static function erase_family_data($email_address, $page = 1) {
        $email_address = trim((string) wp_unslash($email_address));
        $parent = self::find_family_by_email($email_address);
        if (!$parent) {
            // Famille jamais validée : ses demandes d'inscription (RGPD-03).
            // Visée comme second parent d'une demande, l'adresse n'efface
            // que ses propres champs, pas la demande de l'autre parent.
            $removed = self::forget_requests(array($email_address));
            if ($removed > 0 && class_exists('Psc_Audit')) {
                Psc_Audit::log('privacy.effacement', array('objet_type' => 'demande', 'meta' => array('portee' => 'demandes', 'demandes' => $removed)));
            }
            return array(
                'items_removed'  => $removed > 0,
                'items_retained' => false,
                'messages'       => $removed > 0 ? array(__('Les demandes d’inscription liées à cette adresse ont été supprimées.', 'periscolaire-registration')) : array(),
                'done'           => true,
            );
        }

        $email = sanitize_email(strtolower($email_address));
        $is_second_parent_request = ($email !== strtolower((string) $parent->email))
            && $parent->second_parent_email
            && $email === strtolower((string) $parent->second_parent_email);

        if ($is_second_parent_request) {
            $result = self::erase_second_parent($parent);
            if (class_exists('Psc_Audit')) Psc_Audit::log('privacy.effacement', array('objet_type' => 'famille', 'objet_id' => (int) $parent->id, 'famille_id' => (int) $parent->id, 'meta' => array('portee' => 'second_parent')));
            return $result;
        }

        $result = self::erase_household($parent);
        if (class_exists('Psc_Audit')) Psc_Audit::log('privacy.effacement', array('objet_type' => 'famille', 'objet_id' => (int) $parent->id, 'famille_id' => (int) $parent->id, 'meta' => array('portee' => 'foyer')));
        return $result;
    }

    private static function erase_second_parent($parent) {
        global $wpdb;

        // Journal d'audit : les lignes qui nomment le second parent sont
        // neutralisées, le reste du suivi du foyer est conservé (RGPD-04).
        if (class_exists('Psc_Audit')) Psc_Audit::forget_second_parent((int) $parent->id);
        self::forget_requests(array($parent->second_parent_email));

        $wpdb->update(
            psc_table('parents'),
            array(
                'second_parent_prenom'   => null,
                'second_parent_nom'      => null,
                'second_parent_email'    => null,
                'second_parent_telephone' => null,
            ),
            array('id' => $parent->id)
        );
        // Même règle que le retrait depuis le portail : sessions ouvertes,
        // lien magique en cours et jetons des notifications sont révoqués.
        Psc_Parents::revoke_access((int) $parent->id);

        return array(
            'items_removed'  => true,
            'items_retained' => true,
            'messages'       => array(
                __('Les coordonnées du second parent ont été supprimées. Le reste des données du foyer est conservé : elles relèvent du suivi en cours du parent titulaire.', 'periscolaire-registration'),
            ),
            'done' => true,
        );
    }

    /**
     * Champs d'anonymisation d'une ligne « parents ». Partagé par
     * l'effaceur RGPD et par la suppression manuelle mairie (cf.
     * Psc_Admin_Familles::handle_delete_family()) : les deux chemins doivent
     * laisser exactement le même reliquat, sans quoi l'un finirait par
     * oublier un champ que l'autre nettoie — et l'oubli porterait ici sur
     * une adresse ou un IBAN.
     *
     * L'adresse e-mail n'est pas vidée mais remplacée par une valeur unique
     * et invalide : la colonne porte une contrainte d'unicité, et deux
     * foyers anonymisés se marcheraient dessus.
     */
    public static function anonymized_parent_fields($parent_id) {
        return array(
            'email'                       => self::anonymized_parent_email($parent_id),
            'nom'                         => null,
            'prenom'                      => null,
            'telephone_mobile'            => null,
            'telephone_fixe'              => null,
            'adresse'                     => null,
            'code_postal'                 => null,
            'ville'                       => null,
            'pending_email'               => null,
            'pending_email_token_hash'    => null,
            'pending_email_token_expires' => null,
            'token_hash'                  => null,
            'token_expires'               => null,
            'last_login'                  => null,
            'active'                      => 0,
            'sepa_iban'                   => null,
            'sepa_bic'                    => null,
            'sepa_titulaire'              => null,
            'sepa_adresse'                => null,
            'sepa_code_postal'            => null,
            'sepa_ville'                  => null,
            'sepa_mandate_ref'            => null,
            'second_parent_prenom'        => null,
            'second_parent_nom'           => null,
            'second_parent_email'         => null,
            'second_parent_telephone'     => null,
        );
    }

    /**
     * Effacement complet du foyer : même chemin que la suppression manuelle
     * depuis Périscolaire › Familles (RGPD-13), pour laisser exactement le
     * même reliquat — fiche supprimée s'il n'existe aucune facture,
     * anonymisée sinon, factures jamais réécrites ni supprimées.
     */
    private static function erase_household($parent) {
        $result = class_exists('Psc_Admin_Familles') ? Psc_Admin_Familles::delete_family((int) $parent->id) : null;
        $retained = is_array($result) && $result['invoices_retained'] > 0;

        return array(
            'items_removed'  => is_array($result),
            'items_retained' => $retained,
            'messages'       => array($retained
                ? (Psc_Retention::invoice_retention_enabled()
                    ? sprintf(
                        /* translators: %d: invoice retention period in years */
                        __('Les données du foyer (enfants, planning, personnes autorisées, échanges, demandes d’inscription, accusés de lecture) ont été supprimées. Les factures sont conservées, comme le prévoit l’obligation légale de conservation des pièces comptables : %d ans après la fin de leur année de facturation, puis purge automatique.', 'periscolaire-registration'),
                        Psc_Retention::invoice_retention_years()
                    )
                    : __('Les données du foyer (enfants, planning, personnes autorisées, échanges, demandes d’inscription, accusés de lecture) ont été supprimées. Les factures sont conservées, comme le prévoit l’obligation légale de conservation des pièces comptables (10 ans minimum) ; leur purge automatique est désactivée.', 'periscolaire-registration'))
                : __('Les données du foyer (enfants, planning, personnes autorisées, échanges, demandes d’inscription, accusés de lecture) ont été supprimées. Aucune facture n’était à conserver.', 'periscolaire-registration')),
            'done'           => true,
        );
    }

    /* ------------------------------------------------------------------ */
    /* Lecture (requêtes directes : cette classe n'hérite d'aucun socle    */
    /* frontend/admin existant, elle ne fait que lire pour l'export)       */
    /* ------------------------------------------------------------------ */

    /**
     * Volontairement distinct de Psc_Parents::get_by_email() : celle-ci ne
     * retrouve que les foyers actifs (correct pour une connexion), alors
     * qu'une demande RGPD doit aboutir même pour un foyer désactivé mais
     * dont les données existent toujours en base — les deux cas ont des
     * exigences différentes, pas une régression de l'un vers l'autre.
     */
    private static function find_family_by_email($email) {
        global $wpdb;
        $email = sanitize_email($email);
        if (!is_email($email)) return null;
        $email = strtolower($email);
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . psc_table('parents') . ' WHERE email = %s OR second_parent_email = %s',
            $email, $email
        ));
    }

    private static function children_of_parent($parent_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . psc_table('children') . ' WHERE parent_id = %d ORDER BY prenom',
            $parent_id
        ));
    }

    private static function enrollments_of_child($child_id) {
        if (!class_exists('Psc_School_Years')) return array();
        $out = array();
        foreach (Psc_School_Years::all() as $year) {
            $enrollment = Psc_School_Years::enrollment($child_id, $year->id);
            if (!$enrollment) continue;
            $out[] = array(
                'item_key' => $child_id . '-' . $year->id,
                'fields'   => array(
                    array('name' => __('Année scolaire', 'periscolaire-registration'), 'value' => $year->year_key),
                    array('name' => __('Classe', 'periscolaire-registration'), 'value' => (string) $enrollment->classe),
                    array('name' => __('Statut d’inscription', 'periscolaire-registration'), 'value' => self::code_label('inscription', $enrollment->statut)),
                    array('name' => __('Sorti le', 'periscolaire-registration'), 'value' => (string) $enrollment->sorti_le),
                    array('name' => __('Date d’inscription', 'periscolaire-registration'), 'value' => (string) $enrollment->date_inscription),
                    array('name' => __('Règlement intérieur accepté le', 'periscolaire-registration'), 'value' => (string) $enrollment->reglement_accepted_at),
                    array('name' => __('Version du règlement intérieur acceptée', 'periscolaire-registration'), 'value' => $enrollment->reglement_accepted_at ? Psc_Document_Versions::label($enrollment->reglement_version_id ?? null) : ''),
                    array('name' => __('Justificatif d’assurance déposé', 'periscolaire-registration'), 'value' => $enrollment->assurance_original_filename ? (string) $enrollment->assurance_original_filename : __('Aucun', 'periscolaire-registration')),
                    array('name' => __('Assurance déposée le', 'periscolaire-registration'), 'value' => (string) $enrollment->assurance_uploaded_at),
                    array('name' => __('Statut de l’assurance', 'periscolaire-registration'), 'value' => class_exists('Psc_Assurances') ? Psc_Assurances::status_label(Psc_Assurances::status($enrollment)) : (string) $enrollment->assurance_status),
                ),
            );
        }
        return $out;
    }

    /**
     * Rythme habituel (une ligne par jour/service coché) et exceptions
     * ponctuelles, toutes années confondues — un enfant garde rarement
     * plus de quelques dizaines de lignes au total, pas besoin de
     * pagination dédiée.
     */
    private static function planning_fields_for_child($child_id) {
        global $wpdb;
        $fields = array();

        $pattern_rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . psc_table('pattern') . ' WHERE child_id = %d ORDER BY school_year, weekday',
            $child_id
        ));
        $jours = array(1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 0 => 'Dimanche');
        foreach ($pattern_rows as $row) {
            $fields[] = array(
                /* translators: 1: année scolaire, 2: jour de la semaine */
                'name'  => sprintf(__('Rythme %1$s (%2$s)', 'periscolaire-registration'), $row->school_year, $jours[(int) $row->weekday] ?? $row->weekday),
                'value' => $row->service_code,
            );
        }

        $exception_rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . psc_table('exception') . ' WHERE child_id = %d ORDER BY jour_date',
            $child_id
        ));
        foreach ($exception_rows as $row) {
            $fields[] = array(
                /* translators: %s: date */
                'name'  => sprintf(__('Exception du %s', 'periscolaire-registration'), $row->jour_date),
                'value' => sprintf('%s : %s', $row->service_code, $row->value ? __('ajouté', 'periscolaire-registration') : __('retiré', 'periscolaire-registration')),
            );
        }

        return $fields;
    }

    private static function pickup_persons_of_child($child_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . psc_table('pickup_persons') . ' WHERE child_id = %d ORDER BY id',
            $child_id
        ));
    }

    /* ------------------------------------------------------------------ */
    /* Mise en forme des groupes de champs (format attendu par l'outil WP) */
    /* ------------------------------------------------------------------ */

    private static function profile_fields($parent) {
        $fields = array(
            array('name' => __('E-mail', 'periscolaire-registration'), 'value' => (string) $parent->email),
            array('name' => __('Nom', 'periscolaire-registration'), 'value' => (string) $parent->nom),
            array('name' => __('Prénom', 'periscolaire-registration'), 'value' => (string) $parent->prenom),
            array('name' => __('Téléphone mobile', 'periscolaire-registration'), 'value' => (string) $parent->telephone_mobile),
            array('name' => __('Téléphone fixe', 'periscolaire-registration'), 'value' => (string) $parent->telephone_fixe),
            array('name' => __('Adresse', 'periscolaire-registration'), 'value' => (string) $parent->adresse),
            array('name' => __('Code postal', 'periscolaire-registration'), 'value' => (string) $parent->code_postal),
            array('name' => __('Ville', 'periscolaire-registration'), 'value' => (string) $parent->ville),
            array('name' => __('Second parent — prénom', 'periscolaire-registration'), 'value' => (string) $parent->second_parent_prenom),
            array('name' => __('Second parent — nom', 'periscolaire-registration'), 'value' => (string) $parent->second_parent_nom),
            array('name' => __('Second parent — e-mail', 'periscolaire-registration'), 'value' => (string) $parent->second_parent_email),
            array('name' => __('Second parent — téléphone', 'periscolaire-registration'), 'value' => (string) $parent->second_parent_telephone),
            array('name' => __('Mode de paiement', 'periscolaire-registration'), 'value' => (string) $parent->payment_mode),
            array('name' => __('Reçoit le menu de la cantine par e-mail', 'periscolaire-registration'), 'value' => (int) ($parent->menu_emails ?? 1) === 1 ? __('oui', 'periscolaire-registration') : __('non', 'periscolaire-registration')),
            array('name' => __('Règlement intérieur accepté le', 'periscolaire-registration'), 'value' => (string) $parent->reglement_accepted_at),
            array('name' => __('Version du règlement intérieur acceptée', 'periscolaire-registration'), 'value' => $parent->reglement_accepted_at ? Psc_Document_Versions::label($parent->reglement_version_id ?? null) : ''),
            array('name' => __('Compte actif', 'periscolaire-registration'), 'value' => $parent->active ? __('oui', 'periscolaire-registration') : __('non', 'periscolaire-registration')),
            array('name' => __('Dernière connexion', 'periscolaire-registration'), 'value' => (string) $parent->last_login),
            array('name' => __('Compte créé le', 'periscolaire-registration'), 'value' => (string) $parent->created_at),
        );

        // Prélèvement SEPA : l'IBAN est chiffré au repos (psc_encrypt) mais
        // c'est bien la donnée de la famille elle-même qui la demande via
        // cet export — on la déchiffre, on ne renvoie jamais le chiffré tel
        // quel, illisible et sans valeur pour elle.
        if (!empty($parent->sepa_iban) && function_exists('psc_decrypt')) {
            $iban = (string) psc_decrypt($parent->sepa_iban);
            $fields[] = array('name' => __('IBAN (partiellement masqué)', 'periscolaire-registration'), 'value' => function_exists('psc_mask_iban') ? psc_mask_iban($iban) : self::mask_iban($iban));
            $fields[] = array('name' => __('BIC', 'periscolaire-registration'), 'value' => (string) $parent->sepa_bic);
            $fields[] = array('name' => __('Titulaire du compte', 'periscolaire-registration'), 'value' => (string) $parent->sepa_titulaire);
            $fields[] = array('name' => __('Référence du mandat SEPA', 'periscolaire-registration'), 'value' => (string) $parent->sepa_mandate_ref);
            $fields[] = array('name' => __('Mandat SEPA accepté le', 'periscolaire-registration'), 'value' => (string) $parent->sepa_reglement_accepted_at);
            $fields[] = array('name' => __('Version du règlement de prélèvement acceptée', 'periscolaire-registration'), 'value' => $parent->sepa_reglement_accepted_at ? Psc_Document_Versions::label($parent->sepa_reglement_version_id ?? null) : '');
        }

        return $fields;
    }

    /** Périodes « cantine sans repas » d'un enfant, en clair (export RGPD). */
    private static function sans_repas_text($child_id) {
        $periods = Psc_Sans_Repas::periods(array($child_id))[$child_id] ?? array();
        if (!$periods) return __('non', 'periscolaire-registration');
        return implode(' ; ', array_map(function ($p) {
            return $p['fin'] === null
                /* translators: %s: date de début */
                ? sprintf(__('depuis le %s', 'periscolaire-registration'), $p['debut'])
                /* translators: 1: date de début, 2: date de fin */
                : sprintf(__('du %1$s au %2$s', 'periscolaire-registration'), $p['debut'], $p['fin']);
        }, $periods));
    }

    private static function child_fields($child) {
        return array(
            array('name' => __('Prénom', 'periscolaire-registration'), 'value' => (string) $child->prenom),
            array('name' => __('Nom', 'periscolaire-registration'), 'value' => (string) $child->nom),
            array('name' => __('Date de naissance', 'periscolaire-registration'), 'value' => (string) $child->date_naissance),
            array('name' => __('Régime sans porc', 'periscolaire-registration'), 'value' => $child->sans_porc ? __('oui', 'periscolaire-registration') : __('non', 'periscolaire-registration')),
            array('name' => __('Régime végétalien', 'periscolaire-registration'), 'value' => $child->vegan ? __('oui', 'periscolaire-registration') : __('non', 'periscolaire-registration')),
            array('name' => __('Cantine sans repas fourni (périodes)', 'periscolaire-registration'), 'value' => self::sans_repas_text((int) $child->id)),
            array('name' => __('Signalement alimentaire à traiter par la mairie', 'periscolaire-registration'), 'value' => !empty($child->food_allergy_signal) ? __('oui', 'periscolaire-registration') : __('non', 'periscolaire-registration')),
            array('name' => __('Fiche créée le', 'periscolaire-registration'), 'value' => (string) $child->created_at),
        );
    }

    private static function pickup_person_fields($pp, $child) {
        return array(
            array('name' => __('Enfant concerné', 'periscolaire-registration'), 'value' => trim($child->prenom . ' ' . $child->nom)),
            array('name' => __('Prénom', 'periscolaire-registration'), 'value' => (string) $pp->prenom),
            array('name' => __('Nom', 'periscolaire-registration'), 'value' => (string) $pp->nom),
            array('name' => __('Lien avec l’enfant', 'periscolaire-registration'), 'value' => (string) $pp->lien),
            array('name' => __('Téléphone', 'periscolaire-registration'), 'value' => (string) $pp->telephone),
            array('name' => __('Statut', 'periscolaire-registration'), 'value' => self::code_label('personne', $pp->statut)),
            array('name' => __('Ajoutée le', 'periscolaire-registration'), 'value' => (string) $pp->created_at),
            array('name' => __('Retirée le', 'periscolaire-registration'), 'value' => (string) $pp->retiree_le),
        );
    }

    private static function invoice_fields($invoice) {
        return array(
            array('name' => __('Mois', 'periscolaire-registration'), 'value' => class_exists('Psc_Invoices') ? Psc_Invoices::month_label($invoice->mois) : (string) $invoice->mois),
            array('name' => __('Montant', 'periscolaire-registration'), 'value' => number_format_i18n((float) $invoice->total, 2) . ' €'),
            array('name' => __('Envoyée le', 'periscolaire-registration'), 'value' => (string) $invoice->sent_at),
            array('name' => __('Mode de paiement', 'periscolaire-registration'), 'value' => ($invoice->payment_mode ?? '') === 'prelevement' ? __('prélèvement', 'periscolaire-registration') : (($invoice->payment_mode ?? '') === 'autre' ? __('chèque ou espèces', 'periscolaire-registration') : '')),
            array('name' => __('Paiement reçu le', 'periscolaire-registration'), 'value' => (string) $invoice->payment_received_at),
            array('name' => __('Montant reçu', 'periscolaire-registration'), 'value' => isset($invoice->payment_received_amount) ? number_format_i18n((float) $invoice->payment_received_amount, 2) . ' €' : ''),
            array('name' => __('Transmise au prélèvement le', 'periscolaire-registration'), 'value' => (string) ($invoice->sepa_exported_at ?? '')),
        );
    }

    private static function conversation_fields($conversation, $messages) {
        $fields = array(
            array('name' => __('Sujet', 'periscolaire-registration'), 'value' => (string) $conversation->sujet),
            array('name' => __('Statut', 'periscolaire-registration'), 'value' => self::code_label('conversation', $conversation->statut)),
            array('name' => __('Ouvert le', 'periscolaire-registration'), 'value' => (string) $conversation->created_at),
        );
        foreach ($messages as $i => $message) {
            $fields[] = array(
                /* translators: 1: rang du message, 2: auteur (famille ou mairie), 3: date */
                'name'  => sprintf(__('Message %1$d (%2$s, %3$s)', 'periscolaire-registration'), $i + 1, $message->auteur_type, $message->created_at),
                'value' => (string) $message->corps . ($message->piece_jointe_nom ? ' [' . sprintf(/* translators: %s: nom du fichier joint */ __('pièce jointe : %s', 'periscolaire-registration'), $message->piece_jointe_nom) . ']' : ''),
            );
        }
        return $fields;
    }

    private static function mask_iban($iban) {
        $iban = preg_replace('/\s+/', '', (string) $iban);
        if (strlen($iban) < 8) return str_repeat('•', strlen($iban));
        return substr($iban, 0, 4) . str_repeat('•', max(0, strlen($iban) - 8)) . substr($iban, -4);
    }
}
