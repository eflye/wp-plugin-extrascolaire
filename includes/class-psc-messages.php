<?php
if (!defined('ABSPATH')) exit;

/** Logique métier du canal descendant mairie vers familles. */
class Psc_Messages {
    const CATEGORIES = array('information', 'urgent', 'cantine', 'periscolaire', 'evenement');
    const STATUSES = array('brouillon', 'programme', 'envoye');
    const TARGETS = array('all', 'ecole', 'service', 'familles');
    const SEEN_CHANNELS = array('portail', 'email');

    public static function get_categories() {
        return array(
            'information'  => array('label' => __('Information', 'periscolaire-registration'), 'bg' => '#EEF1F5', 'fg' => '#24405C'),
            'urgent'       => array('label' => __('Urgent', 'periscolaire-registration'), 'bg' => '#9E4A4A', 'fg' => '#FFFFFF'),
            'cantine'      => array('label' => __('Cantine', 'periscolaire-registration'), 'bg' => '#F5E7DC', 'fg' => '#8A4B25'),
            'periscolaire' => array('label' => __('Périscolaire', 'periscolaire-registration'), 'bg' => '#E7EEE8', 'fg' => '#33553C'),
            'evenement'    => array('label' => __('Événement', 'periscolaire-registration'), 'bg' => '#E08A5F', 'fg' => '#1A1A1A'),
        );
    }

    public static function allowed_html() {
        return array(
            'p' => array(), 'br' => array(), 'strong' => array(), 'em' => array(),
            'ul' => array(), 'ol' => array(), 'li' => array(), 'h3' => array(),
            'a' => array('href' => true, 'title' => true, 'target' => true),
        );
    }

    public static function get($id) {
        global $wpdb;
        $id = absint($id);
        if (!$id) return null;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . psc_table('messages') . ' WHERE id = %d', $id));
    }

    public static function query($args = array()) {
        global $wpdb;
        $args = wp_parse_args($args, array('statut' => '', 'search' => '', 'orderby' => 'default', 'limit' => 50, 'offset' => 0));
        $where = array('1=1');
        $values = array();
        if (in_array($args['statut'], self::STATUSES, true)) {
            $where[] = 'm.statut = %s'; $values[] = $args['statut'];
        }
        if ($args['search'] !== '') {
            $where[] = 'm.titre LIKE %s'; $values[] = '%' . $wpdb->esc_like($args['search']) . '%';
        }
        $order = $args['orderby'] === 'date' ? 'm.date_envoi DESC, m.id DESC'
            : "FIELD(m.statut,'brouillon','programme','envoye'), COALESCE(m.date_envoi_prevue,m.date_envoi,m.created_at) DESC";
        $limit = max(1, min(200, (int) $args['limit']));
        $offset = max(0, (int) $args['offset']);
        $sql = 'SELECT m.*, COUNT(d.id) destinataires, SUM(d.vu_le IS NOT NULL) vus FROM ' . psc_table('messages') . ' m'
            . ' LEFT JOIN ' . psc_table('message_destinataires') . ' d ON d.message_id=m.id WHERE ' . implode(' AND ', $where)
            . " GROUP BY m.id ORDER BY $order LIMIT $limit OFFSET $offset";
        return $wpdb->get_results($values ? $wpdb->prepare($sql, $values) : $sql);
    }

    public static function save($data) {
        global $wpdb;
        $id = isset($data['id']) ? absint($data['id']) : 0;
        $existing = $id ? self::get($id) : null;
        if ($existing && $existing->statut === 'envoye') {
            $only_pin = array_diff(array_keys($data), array('id', 'epingle', 'reponses_autorisees')) === array();
            if (!$only_pin) return new WP_Error('psc_message_sent', __('Un message envoyé ne peut plus être modifié.', 'periscolaire-registration'));
            $update = array('updated_at' => current_time('mysql'));
            if (array_key_exists('epingle', $data)) $update['epingle'] = empty($data['epingle']) ? 0 : 1;
            if (array_key_exists('reponses_autorisees', $data)) $update['reponses_autorisees'] = empty($data['reponses_autorisees']) ? 0 : 1;
            $wpdb->update(psc_table('messages'), $update, array('id' => $id));
            return $id;
        }
        $title = mb_substr(sanitize_text_field(isset($data['titre']) ? $data['titre'] : ''), 0, 160);
        $body = wp_kses(isset($data['corps']) ? $data['corps'] : '', self::allowed_html());
        $category = isset($data['categorie']) && in_array($data['categorie'], self::CATEGORIES, true) ? $data['categorie'] : 'information';
        $status = isset($data['statut']) && in_array($data['statut'], self::STATUSES, true) ? $data['statut'] : 'brouillon';
        $target = isset($data['cible_type']) && in_array($data['cible_type'], self::TARGETS, true) ? $data['cible_type'] : 'all';
        if ($title === '' || trim(wp_strip_all_tags($body)) === '') return new WP_Error('psc_message_required', __('Le titre et le message sont obligatoires.', 'periscolaire-registration'));
        $target_value = self::normalize_target_value($target, isset($data['cible_valeur']) ? $data['cible_valeur'] : null);
        $channels = isset($data['canaux']) && is_array($data['canaux']) ? $data['canaux'] : array();
        $scheduled = !empty($data['date_envoi_prevue']) ? str_replace('T', ' ', sanitize_text_field($data['date_envoi_prevue'])) : null;
        // Champ datetime-local : AAAA-MM-JJTHH:MM, sans secondes.
        if ($scheduled && strlen($scheduled) === 16) $scheduled .= ':00';
        if ($status === 'programme' && (!$scheduled || strtotime($scheduled) === false)) return new WP_Error('psc_message_schedule', __('Date de programmation invalide.', 'periscolaire-registration'));
        $attachment_id = !empty($data['piece_jointe_id']) ? absint($data['piece_jointe_id']) : 0;
        if ($attachment_id) {
            $mime = get_post_mime_type($attachment_id);
            $path = get_attached_file($attachment_id);
            if (!in_array($mime, array('application/pdf', 'image/jpeg', 'image/png'), true) || !$path || !is_file($path) || filesize($path) > 5 * MB_IN_BYTES) {
                return new WP_Error('psc_message_attachment', __('La pièce jointe doit être un PDF, JPG ou PNG de 5 Mo maximum.', 'periscolaire-registration'));
            }
        }
        $row = array(
            'titre' => $title, 'corps' => $body, 'categorie' => $category, 'statut' => $status,
            'cible_type' => $target, 'cible_valeur' => $target === 'all' ? null : wp_json_encode($target_value),
            'canaux' => wp_json_encode(array('portail' => true, 'email' => !empty($channels['email']), 'push' => !empty($channels['push']))),
            'piece_jointe_id' => $attachment_id ?: null,
            'epingle' => empty($data['epingle']) ? 0 : 1, 'accuse_requis' => empty($data['accuse_requis']) ? 0 : 1,
            'reponses_autorisees' => empty($data['reponses_autorisees']) ? 0 : 1,
            'date_envoi_prevue' => $status === 'programme' ? $scheduled : null,
            'auteur_id' => $existing ? (int) $existing->auteur_id : get_current_user_id(), 'updated_at' => current_time('mysql'),
        );
        if ($existing) {
            $ok = $wpdb->update(psc_table('messages'), $row, array('id' => $id));
        } else {
            $row['created_at'] = current_time('mysql');
            $ok = $wpdb->insert(psc_table('messages'), $row); $id = (int) $wpdb->insert_id;
            if ($ok !== false) self::log_action('creation', $id);
        }
        if ($ok === false) return new WP_Error('psc_message_db', __('Impossible d’enregistrer le message.', 'periscolaire-registration'));
        if ($status === 'programme') self::ensure_schedule_cron();
        return $id;
    }

    private static function normalize_target_value($type, $value) {
        if (is_string($value)) $value = json_decode($value, true);
        if (!is_array($value)) $value = array();
        if ($type === 'ecole') return array('ecole' => isset($value['ecole']) && $value['ecole'] === 'maternelle' ? 'maternelle' : 'elementaire');
        if ($type === 'service') {
            $valid = array('cantine', 'accueil_matin', 'accueil_soir');
            return array('service' => isset($value['service']) && in_array($value['service'], $valid, true) ? $value['service'] : 'cantine');
        }
        if ($type === 'familles') return array('family_ids' => array_values(array_unique(array_filter(array_map('absint', isset($value['family_ids']) ? (array) $value['family_ids'] : array())))));
        return array();
    }

    /**
     * Familles destinataires d'un ciblage, parmi les familles actives ayant
     * au moins un enfant inscrit à l'année administrative.
     *
     * Ciblage « service » : la famille n'est retenue que si l'un de ces
     * enfants est réellement attendu à la prestation un jour ouvert de la
     * période (service_target_dates()), selon la règle commune du planning
     * (Psc_Planning::declared_map() : fermetures, sortie, forfait, cantine
     * sans repas). Un enfant « cantine sans repas » n'est pas attendu à la
     * cantine : son midi est un « midi sans repas », hors de ce ciblage.
     */
    public static function resolve_targets($type, $value = null) {
        global $wpdb;
        if (!in_array($type, self::TARGETS, true)) return array();
        $value = self::normalize_target_value($type, $value);
        $parents = psc_table('parents'); $children = psc_table('children'); $enrol = psc_table('child_school_years');
        $year = Psc_School_Year::administrative();
        if (!$year) return array();
        $base = "SELECT DISTINCT p.id FROM $parents p INNER JOIN $children c ON c.parent_id=p.id INNER JOIN $enrol cy ON cy.child_id=c.id AND cy.school_year_id=%d WHERE p.active=1 AND cy.statut='inscrit'";
        $args = array((int) $year->id);
        if ($type === 'ecole') {
            $classes = $value['ecole'] === 'maternelle' ? array('PS', 'MS', 'GS') : array('CP', 'CE1', 'CE2', 'CM1', 'CM2');
            $base .= ' AND cy.classe IN (' . implode(',', array_fill(0, count($classes), '%s')) . ')'; $args = array_merge($args, $classes);
        } elseif ($type === 'service') {
            return self::resolve_service_targets($year, $value['service']);
        } elseif ($type === 'familles') {
            $ids = $value['family_ids']; if (!$ids) return array();
            $base .= ' AND p.id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')'; $args = array_merge($args, $ids);
        }
        return array_values(array_unique(array_map('intval', $wpdb->get_col($wpdb->prepare($base, $args)))));
    }

    /**
     * Jours d'école sur lesquels porte le ciblage « service » : ceux qui
     * restent dans l'année administrative à partir d'aujourd'hui (la
     * famille dont l'enfant ne vient plus n'est pas destinataire), ou
     * l'année entière quand aucun ne reste (année pas encore commencée,
     * été avant le passage d'année).
     *
     * @return string[] Dates Y-m-d.
     */
    public static function service_target_dates($year = null) {
        $year = $year ?: Psc_School_Year::administrative();
        if (!$year) return array();
        $today = current_time('Y-m-d');
        $from = $today > $year->date_start ? $today : $year->date_start;
        $dates = Psc_School_Year::school_days($from, $year->date_end);
        return $dates ? $dates : Psc_School_Year::school_days($year->date_start, $year->date_end);
    }

    /**
     * Ciblage « service » : un présélecteur SQL (rythme ou ajout sur la
     * prestation ou le forfait) borne les enfants à résoudre, puis
     * Psc_Planning::declared_map() tranche en lot — nombre de requêtes
     * constant, quel que soit le nombre d'enfants et de jours.
     */
    private static function resolve_service_targets($year, $service) {
        global $wpdb;
        $map = array('cantine' => 'CANT', 'accueil_matin' => 'GM', 'accueil_soir' => 'GS');
        if (!isset($map[$service])) return array();
        $code = $map[$service];
        $forf = psc_forfait_code();
        $dates = self::service_target_dates($year);
        if (!$dates) return array();
        $parents = psc_table('parents'); $children = psc_table('children'); $enrol = psc_table('child_school_years');
        $pat = psc_table('pattern'); $exc = psc_table('exception');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT p.id AS parent_id, c.id AS child_id FROM $parents p INNER JOIN $children c ON c.parent_id=p.id INNER JOIN $enrol cy ON cy.child_id=c.id AND cy.school_year_id=%d"
            . " WHERE p.active=1 AND cy.statut='inscrit' AND (EXISTS (SELECT 1 FROM $pat pt WHERE pt.child_id=c.id AND pt.school_year=%s AND pt.service_code IN (%s,%s))"
            . " OR EXISTS (SELECT 1 FROM $exc ex WHERE ex.child_id=c.id AND ex.jour_date BETWEEN %s AND %s AND ex.value=1 AND ex.service_code IN (%s,%s)))",
            array((int) $year->id, $year->year_key, $code, $forf, $dates[0], $dates[count($dates) - 1], $code, $forf)
        ));
        if (!$rows) return array();
        $declared = Psc_Planning::declared_map(wp_list_pluck($rows, 'child_id'), $dates, array($code));
        $ids = array();
        foreach ($rows as $r) {
            $pid = (int) $r->parent_id;
            if (isset($ids[$pid])) continue;
            foreach ((array) ($declared[(int) $r->child_id] ?? array()) as $by_service) {
                if (!empty($by_service[$code])) { $ids[$pid] = $pid; break; }
            }
        }
        return array_values($ids);
    }

    public static function count_targets($type, $value = null) {
        global $wpdb;
        $ids = self::resolve_targets($type, $value);
        if (!$ids) return array('familles' => 0, 'enfants' => 0);
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $year = Psc_School_Year::administrative();
        $children = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT c.id) FROM ' . psc_table('children') . ' c INNER JOIN ' . psc_table('child_school_years') . " cy ON cy.child_id=c.id AND cy.school_year_id=%d WHERE c.parent_id IN ($ph) AND cy.statut='inscrit'", array_merge(array((int) $year->id), $ids)));
        return array('familles' => count($ids), 'enfants' => $children);
    }

    public static function send($message_id) {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        $message = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . psc_table('messages') . ' WHERE id=%d FOR UPDATE', absint($message_id)));
        if (!$message) { $wpdb->query('ROLLBACK'); return new WP_Error('psc_message_missing', __('Message introuvable.', 'periscolaire-registration')); }
        if ($message->statut === 'envoye') { $wpdb->query('ROLLBACK'); return new WP_Error('psc_message_sent', __('Ce message a déjà été envoyé.', 'periscolaire-registration')); }
        $targets = self::resolve_targets($message->cible_type, json_decode((string) $message->cible_valeur, true));
        if (!$targets) { $wpdb->query('ROLLBACK'); return new WP_Error('psc_message_no_target', __('Aucune famille ne correspond à ce ciblage : le message n’a pas été envoyé.', 'periscolaire-registration')); }
        foreach ($targets as $family_id) {
            $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . psc_table('message_destinataires') . ' (message_id,family_id,token) VALUES (%d,%d,%s)', (int) $message->id, $family_id, wp_generate_password(32, false, false)));
        }
        $updated = $wpdb->update(psc_table('messages'), array('statut' => 'envoye', 'date_envoi' => current_time('mysql'), 'updated_at' => current_time('mysql')), array('id' => (int) $message->id));
        if ($updated === false) { $wpdb->query('ROLLBACK'); return new WP_Error('psc_message_db', __('Envoi impossible.', 'periscolaire-registration')); }
        $wpdb->query('COMMIT');
        $channels = json_decode((string) $message->canaux, true);
        // E-mails par la file des envois suivis (COM-10) : réservés ici,
        // envoyés par la tâche psc_envois_lot, repris par psc_envois_reprise.
        // Lot propre au message : un second appel ne réserve rien de plus.
        if (!empty($channels['email'])) Psc_Envois::lancer(self::ENVOI, (int) $message->id, Psc_Envois::lot('envoi-' . (int) $message->id), $targets, 0);
        // Exemplaire de la mairie (Réglages › Notifications) : un seul, au
        // moment où le message passe à « envoyé » — jamais à une relance.
        if (!empty($channels['email']) && psc_copie_mairie_enabled('messages')) {
            Psc_Mailer::send_family_message_copy($message, count($targets));
        }
        self::log_action('envoi', (int) $message->id, array('destinataires' => count($targets)));
        return array('destinataires' => count($targets));
    }

    /** Type d'objet des e-mails de diffusion dans la file Psc_Envois. */
    const ENVOI = 'message';

    /** Échecs d'envoi de la requête, par message (cf. deliver()). */
    private static $failures = array();

    /**
     * Expéditeur Psc_Envois du type « message » (COM-10) : relit le
     * destinataire, son jeton et ses adresses, envoie un e-mail au
     * titulaire et un au second parent (COM-09) et reporte le résultat sur
     * message_destinataires.email_statut, que lit l'écran de suivi. La
     * famille est servie dès qu'une adresse a accepté l'e-mail.
     *
     * @return true|WP_Error Code d'erreur sans donnée personnelle.
     */
    public static function deliver($message_id, $family_id) {
        global $wpdb;
        $message = self::get($message_id);
        if (!$message || $message->statut !== 'envoye') return new WP_Error('message_absent');
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT d.id, d.token, p.email, p.second_parent_email FROM ' . psc_table('message_destinataires') . ' d LEFT JOIN ' . psc_table('parents') . ' p ON p.id = d.family_id WHERE d.message_id = %d AND d.family_id = %d',
            (int) $message_id, (int) $family_id
        ));
        if (!$row) return new WP_Error('destinataire_absent');
        $emails = psc_family_emails($row, 'diffusion');
        $ok = false;
        foreach ($emails as $email) {
            $ok = Psc_Mailer::send_family_message($message, (object) array('email' => $email, 'token' => $row->token)) || $ok;
        }
        $wpdb->update(psc_table('message_destinataires'), array('email_statut' => $ok ? 'envoye' : 'echec', 'email_erreur' => $ok ? null : ($emails ? 'Échec wp_mail' : 'Adresse invalide')), array('id' => (int) $row->id));
        if ($ok) return true;
        self::count_failure((int) $message_id);
        return new WP_Error($emails ? 'mail_refuse' : 'adresse_invalide');
    }

    /**
     * Un échec isolé n'est pas anormal (adresse invalide déjà connue) ; ce
     * qui mérite l'audit, c'est le passage qui en compte au moins un : une
     * ligne par message et par requête, en fin de requête — pas une ligne
     * par destinataire, qui noierait le signal.
     */
    private static function count_failure($message_id) {
        if (!self::$failures) add_action('shutdown', array(__CLASS__, 'log_failures'));
        self::$failures[$message_id] = (isset(self::$failures[$message_id]) ? self::$failures[$message_id] : 0) + 1;
    }

    /** @internal Action shutdown, cf. count_failure(). */
    public static function log_failures() {
        foreach (self::$failures as $message_id => $failures) {
            Psc_Audit::log('message.envoi', array(
                'objet_type' => 'message', 'objet_id' => (int) $message_id, 'resultat' => 'erreur',
                'meta' => array('lot' => true, 'echecs' => (int) $failures),
                /* translators: 1: nombre d'échecs, 2: identifiant du message */
                'resume' => sprintf(__('%1$d échec(s) d’envoi sur le lot d’e-mails du message #%2$d.', 'periscolaire-registration'), (int) $failures, (int) $message_id),
            ));
        }
        self::$failures = array();
    }

    /**
     * Verse dans la file les destinataires non_envoye d'un message parti
     * avant le passage par Psc_Envois (cf. reprendre_envois()), sous un lot
     * propre au message : un second passage ne réserve rien de plus.
     *
     * @return int Familles versées.
     */
    private static function queue_legacy_rows($message_id) {
        global $wpdb;
        $families = array_map('intval', $wpdb->get_col($wpdb->prepare(
            'SELECT family_id FROM ' . psc_table('message_destinataires') . ' WHERE message_id = %d AND email_statut = %s ORDER BY id',
            (int) $message_id, 'non_envoye'
        )));
        if (!$families) return 0;
        Psc_Envois::lancer(self::ENVOI, (int) $message_id, Psc_Envois::lot('reprise-' . (int) $message_id), $families, 0);
        return count($families);
    }

    /**
     * Tâche psc_envois_reprise (COM-10) : une diffusion partie avant le
     * passage par la file Psc_Envois, dont l'envoi a été interrompu, garde
     * des destinataires non_envoye qu'aucune ligne de la file ne porte.
     * Ils y sont versés ; la file fait ensuite le reste, reprise comprise.
     * Une diffusion déjà dans la file n'est pas touchée.
     *
     * @return int Diffusions versées dans la file.
     */
    public static function reprendre_envois() {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT d.message_id FROM ' . psc_table('message_destinataires') . ' d INNER JOIN ' . psc_table('messages') . ' m ON m.id = d.message_id'
            . ' WHERE m.statut = %s AND d.email_statut = %s'
            . ' AND NOT EXISTS (SELECT 1 FROM ' . psc_table('envois') . ' e WHERE e.objet_type = %s AND e.objet_id = d.message_id)'
            . ' ORDER BY d.message_id LIMIT 20',
            'envoye', 'non_envoye', self::ENVOI
        ));
        $done = 0;
        foreach ((array) $ids as $id) {
            $message = self::get((int) $id);
            $channels = $message ? json_decode((string) $message->canaux, true) : array();
            if (empty($channels['email'])) continue;
            if (self::queue_legacy_rows((int) $id)) $done++;
        }
        return $done;
    }

    /** Tâche psc_envois_reprise, cf. reprendre_envois(). */
    public static function handle_reprise_cron() {
        self::reprendre_envois();
    }

    /**
     * Traite tout de suite les e-mails en attente d'un message, tous lots
     * confondus (envoi, rappel, relance), par paquets de la file. Reste
     * branchée sur l'événement psc_send_message_emails, que seules des
     * diffusions envoyées avant le passage par la file portent encore :
     * leurs destinataires non_envoye y sont alors versés d'abord.
     */
    public static function process_email_batch($message_id) {
        global $wpdb;
        $message = self::get($message_id);
        $channels = $message ? json_decode((string) $message->canaux, true) : array();
        if (!$message || $message->statut !== 'envoye' || empty($channels['email'])) return;
        $t = psc_table('envois');
        if (!(int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE objet_type = %s AND objet_id = %d", self::ENVOI, (int) $message_id))) {
            self::queue_legacy_rows((int) $message_id);
        }
        $lots = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT lot FROM $t WHERE objet_type = %s AND objet_id = %d AND statut = %s AND tentatives = 0",
            self::ENVOI, (int) $message_id, Psc_Envois::A_ENVOYER
        ));
        foreach ((array) $lots as $lot) {
            Psc_Envois::traiter_lot(self::ENVOI, (string) $lot);
        }
    }

    public static function send_scheduled() {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . psc_table('messages') . ' WHERE statut=%s AND date_envoi_prevue<=%s', 'programme', current_time('mysql')));
        foreach ($ids as $id) {
            $result = self::send((int) $id);
            if (!is_wp_error($result) || $result->get_error_code() !== 'psc_message_no_target') continue;
            // Sans destinataire, le message redevient un brouillon visible
            // dans la liste plutôt qu'une programmation retentée chaque heure.
            $wpdb->update(psc_table('messages'), array('statut' => 'brouillon', 'date_envoi_prevue' => null, 'updated_at' => current_time('mysql')), array('id' => (int) $id));
            Psc_Audit::log('message.envoi', array(
                'objet_type' => 'message', 'objet_id' => (int) $id, 'resultat' => 'erreur',
                'meta' => array('programme' => true, 'destinataires' => 0),
                /* translators: %d: identifiant du message */
                'resume' => sprintf(__('Envoi programmé du message #%d annulé : aucune famille ne correspond au ciblage, le message est repassé en brouillon.', 'periscolaire-registration'), (int) $id),
            ));
        }
    }

    public static function ensure_schedule_cron() {
        if (!wp_next_scheduled('psc_send_scheduled_messages')) wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', 'psc_send_scheduled_messages');
    }

    public static function ensure_crons() {
        self::ensure_schedule_cron();
        if (!wp_next_scheduled('psc_cleanup_message_receipts')) wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'psc_cleanup_message_receipts');
    }

    /**
     * Limite de conservation des diffusions (COM-02, décision du
     * 12/12/2026) : fin de la dernière année scolaire terminée depuis plus
     * d'un an. Toute diffusion envoyée jusqu'à cette date est supprimée ;
     * une diffusion envoyée entre deux années suit l'année qui la suit.
     *
     * @return string|null Date-heure (heure du site), null si aucune année n'a expiré.
     */
    public static function retention_cutoff($now = null) {
        global $wpdb;
        $now = $now === null ? time() : (int) $now;
        $date_fin = $wpdb->get_var($wpdb->prepare(
            'SELECT MAX(date_fin) FROM ' . psc_table('school_years') . ' WHERE date_fin < %s',
            wp_date('Y-m-d', strtotime('-1 year', $now))
        ));
        return $date_fin ? $date_fin . ' 23:59:59' : null;
    }

    /** Tâche quotidienne psc_cleanup_message_receipts. */
    public static function handle_purge_cron() {
        self::purge_expired();
    }

    /**
     * Purge quotidienne des diffusions (COM-02) : messages envoyés jusqu'à
     * retention_cutoff(), avec leurs destinataires et accusés de lecture,
     * et leur pièce jointe quand elle n'est utilisée nulle part ailleurs.
     *
     * @return int Nombre de diffusions supprimées.
     */
    public static function purge_expired($now = null, $limit = 200) {
        global $wpdb;
        $cutoff = self::retention_cutoff($now);
        if ($cutoff === null) return 0;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, piece_jointe_id FROM ' . psc_table('messages') . " WHERE statut='envoye' AND date_envoi <= %s ORDER BY id LIMIT %d",
            $cutoff, max(1, (int) $limit)
        ));
        $done = 0; $files = 0;
        foreach ((array) $rows as $row) {
            if (!self::delete_rows((int) $row->id)) continue;
            $done++;
            if ($row->piece_jointe_id && self::delete_attachment_if_unused((int) $row->piece_jointe_id)) $files++;
        }
        if ($done) {
            Psc_Audit::log('systeme.purge', array(
                'objet_type' => 'message',
                'meta'       => array('portee' => 'diffusions_expirees', 'messages' => $done, 'pieces_jointes' => $files),
                /* translators: %d: nombre de messages supprimés */
                'resume'     => sprintf(_n('%d message de la mairie supprimé un an après la fin de son année scolaire.', '%d messages de la mairie supprimés un an après la fin de leur année scolaire.', $done, 'periscolaire-registration'), $done),
            ));
        }
        return $done;
    }

    /**
     * Supprime une pièce jointe de la médiathèque si plus rien ne s'en sert :
     * ni une autre diffusion, ni une publication (parent, image mise en
     * avant, lien dans le contenu).
     */
    private static function delete_attachment_if_unused($attachment_id) {
        global $wpdb;
        $post = get_post($attachment_id);
        if (!$post || $post->post_type !== 'attachment' || (int) $post->post_parent > 0) return false;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('messages') . ' WHERE piece_jointe_id = %d', $attachment_id))) return false;
        if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s", (string) $attachment_id))) return false;
        $file = get_attached_file($attachment_id);
        if ($file) {
            $like = '%' . $wpdb->esc_like(wp_basename($file)) . '%';
            if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type <> 'attachment' AND post_content LIKE %s", $like))) return false;
        }
        return (bool) wp_delete_attachment($attachment_id, true);
    }

    public static function mark_seen($message_id, $family_id, $channel) {
        global $wpdb;
        if (!in_array($channel, self::SEEN_CHANNELS, true)) return false;
        return $wpdb->query($wpdb->prepare('UPDATE ' . psc_table('message_destinataires') . ' SET vu_le=%s,vu_canal=%s WHERE message_id=%d AND family_id=%d AND vu_le IS NULL', current_time('mysql'), $channel, $message_id, $family_id)) !== false;
    }

    public static function mark_ack($message_id, $family_id) {
        global $wpdb;
        return $wpdb->query($wpdb->prepare('UPDATE ' . psc_table('message_destinataires') . ' SET accuse_le=COALESCE(accuse_le,%s) WHERE message_id=%d AND family_id=%d', current_time('mysql'), $message_id, $family_id)) !== false;
    }

    public static function get_stats($message_id) {
        global $wpdb;
        $rows = $wpdb->get_col($wpdb->prepare('SELECT TIMESTAMPDIFF(MINUTE,m.date_envoi,d.vu_le) FROM ' . psc_table('message_destinataires') . ' d INNER JOIN ' . psc_table('messages') . ' m ON m.id=d.message_id WHERE d.message_id=%d AND d.vu_le IS NOT NULL ORDER BY 1', $message_id));
        $total = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('message_destinataires') . ' WHERE message_id=%d', $message_id));
        $seen = count($rows); $median = null;
        if ($seen) { $middle = (int) floor($seen / 2); $median = $seen % 2 ? (int) $rows[$middle] : (int) round(((int) $rows[$middle - 1] + (int) $rows[$middle]) / 2); }
        $failed = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('message_destinataires') . ' WHERE message_id=%d AND email_statut=%s', $message_id, 'echec'));
        return array('total' => $total, 'vus' => $seen, 'non_lus' => $total - $seen, 'taux' => $total ? (int) round($seen * 100 / $total) : 0, 'delai_median_minutes' => $median, 'echecs' => $failed);
    }

    public static function get_recipients($message_id, $filter = 'tous') {
        global $wpdb;
        $where = $filter === 'vus' ? ' AND d.vu_le IS NOT NULL' : ($filter === 'non_lus' ? ' AND d.vu_le IS NULL' : '');
        return $wpdb->get_results($wpdb->prepare('SELECT d.*,p.nom,p.prenom,p.email FROM ' . psc_table('message_destinataires') . ' d LEFT JOIN ' . psc_table('parents') . " p ON p.id=d.family_id WHERE d.message_id=%d$where ORDER BY p.nom,p.email", $message_id));
    }

    public static function unread_count_for_family($family_id) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('message_destinataires') . ' d INNER JOIN ' . psc_table('messages') . " m ON m.id=d.message_id WHERE d.family_id=%d AND m.statut='envoye' AND d.vu_le IS NULL", $family_id));
    }

    public static function for_family($family_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT m.*,d.vu_le,d.vu_canal,d.accuse_le,d.email_statut,d.token FROM ' . psc_table('message_destinataires') . ' d INNER JOIN ' . psc_table('messages') . " m ON m.id=d.message_id WHERE d.family_id=%d AND m.statut='envoye' ORDER BY m.epingle DESC,m.date_envoi DESC", $family_id));
    }

    /**
     * Messages envoyés à une famille sur le canal « notification navigateur »
     * (PERF-08) : colonnes légères seulement (corps tronqué à 400
     * caractères), non lus d'abord si $unread_only, au plus $limit.
     *
     * @return object[] id, titre, extrait, vu_le
     */
    public static function push_for_family($family_id, $unread_only = false, $limit = 10) {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT m.id, m.titre, LEFT(m.corps, 400) AS extrait, m.canaux, d.vu_le FROM ' . psc_table('message_destinataires') . ' d INNER JOIN ' . psc_table('messages') . " m ON m.id=d.message_id
             WHERE d.family_id=%d AND m.statut='envoye'" . ($unread_only ? ' AND d.vu_le IS NULL' : '') . ' ORDER BY m.date_envoi DESC',
            $family_id
        ));
        $out = array();
        foreach ($rows as $row) {
            $channels = json_decode((string) $row->canaux, true);
            if (empty($channels['push'])) continue;
            unset($row->canaux);
            $out[] = $row;
            if ($limit > 0 && count($out) >= $limit) break;
        }
        return $out;
    }

    /** Durée de validité du lien d'un e-mail de diffusion, en jours (RGPD-09). */
    public static function link_ttl_days() {
        return max(1, (int) apply_filters('psc_message_link_ttl_days', 90));
    }

    /**
     * Destinataire désigné par le lien d'un e-mail de diffusion. Le lien
     * n'ouvre qu'un message envoyé depuis moins de link_ttl_days() jours
     * (RGPD-09) : au-delà, il ne mène plus qu'au portail, où la famille
     * retrouve le message une fois connectée. Le jeton reste stocké en
     * clair (décision du 15/10/2026) : il n'ouvre aucune session et ne
     * permet que d'afficher ce message et de le marquer vu.
     */
    public static function recipient($message_id, $token) {
        global $wpdb;
        // date_envoi est en heure du site (current_time('mysql')).
        $cutoff = wp_date('Y-m-d H:i:s', time() - self::link_ttl_days() * DAY_IN_SECONDS);
        return $wpdb->get_row($wpdb->prepare(
            'SELECT d.* FROM ' . psc_table('message_destinataires') . ' d INNER JOIN ' . psc_table('messages') . " m ON m.id = d.message_id
             WHERE d.message_id = %d AND d.token = %s AND m.statut = 'envoye' AND m.date_envoi >= %s",
            $message_id, $token, $cutoff
        ));
    }

    /**
     * Rappel aux non-lecteurs : l'e-mail repart vers toutes les familles
     * qui n'ont pas lu le message, y compris celles qui l'ont déjà reçu.
     * Un lot par clic ($lot, jeton du formulaire) : une double soumission
     * ne renvoie rien de plus (cf. Psc_Envois).
     *
     * @return int Familles visées.
     */
    public static function resend_unread($message_id, $lot = '') {
        global $wpdb;
        $message = self::get($message_id);
        $channels = $message ? json_decode((string) $message->canaux, true) : array();
        if (!$message || $message->statut !== 'envoye' || empty($channels['email'])) return 0;
        $families = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT family_id FROM ' . psc_table('message_destinataires') . ' WHERE message_id=%d AND vu_le IS NULL ORDER BY id', (int) $message->id)));
        if ($families) Psc_Envois::lancer(self::ENVOI, (int) $message->id, Psc_Envois::lot($lot), $families, 0);
        self::log_action('relance', (int) $message->id, array('portee' => 'non_lecteurs', 'destinataires' => count($families)));
        return count($families);
    }

    /**
     * Relance des seuls échecs d'envoi (COM-10) : les familles dont
     * l'e-mail n'a pas été accepté (email_statut = 'echec') le reçoivent à
     * nouveau ; celles dont l'e-mail est déjà parti ne reçoivent rien.
     * Distincte du rappel aux non-lecteurs (resend_unread()). Un lot par
     * clic, comme le rappel.
     *
     * @return int Familles remises en file.
     */
    public static function relancer_echecs($message_id, $lot = '') {
        global $wpdb;
        $message = self::get($message_id);
        $channels = $message ? json_decode((string) $message->canaux, true) : array();
        if (!$message || $message->statut !== 'envoye' || empty($channels['email'])) return 0;
        $families = array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT family_id FROM ' . psc_table('message_destinataires') . ' WHERE message_id=%d AND email_statut=%s ORDER BY id', (int) $message->id, 'echec')));
        if ($families) Psc_Envois::lancer(self::ENVOI, (int) $message->id, Psc_Envois::lot($lot), $families, 0);
        self::log_action('relance', (int) $message->id, array('portee' => 'echecs', 'destinataires' => count($families)));
        return count($families);
    }

    public static function delete($message_id) {
        self::log_action('suppression', $message_id);
        return self::delete_rows(absint($message_id));
    }

    private static function delete_rows($message_id) {
        global $wpdb;
        $wpdb->delete(psc_table('message_destinataires'), array('message_id' => absint($message_id)));
        // Suivi des e-mails de la diffusion : sans objet une fois celle-ci
        // supprimée (deliver() refuserait de toute façon de l'envoyer).
        $wpdb->delete(psc_table('envois'), array('objet_type' => self::ENVOI, 'objet_id' => absint($message_id)));
        wp_clear_scheduled_hook('psc_send_message_emails', array(absint($message_id)));
        // Les conversations rattachées à cette diffusion restent : seul le
        // lien vers la diffusion supprimée disparaît (cf. Psc_Conversations).
        $wpdb->update(psc_table('conversations'), array('message_id' => null), array('message_id' => absint($message_id)));
        return $wpdb->delete(psc_table('messages'), array('id' => absint($message_id))) !== false;
    }

    /**
     * Route vers le journal d'audit unifié (Psc_Audit, catégorie
     * communication) — journal-messages.log n'est plus écrit ici :
     * Psc_Audit::log() bascule elle-même sur son propre repli fichier si
     * l'insertion en base échoue.
     */
    private static function log_action($action, $message_id, $extra = array()) {
        $author_id = get_current_user_id();
        if (!$author_id) { $message = self::get($message_id); $author_id = $message ? (int) $message->auteur_id : 0; }

        $map = array(
            'creation'    => 'message.creation',
            'envoi'       => 'message.envoi',
            'suppression' => 'message.suppression',
            'relance'     => 'message.envoi',
        );
        $action_code = isset($map[$action]) ? $map[$action] : 'inconnu.action';

        Psc_Audit::log($action_code, array(
            'objet_type' => 'message',
            'objet_id'   => (int) $message_id,
            // auteur_id conservé même quand l'acteur résolu est "systeme"
            // (envoi programmé par cron) : sinon on perdrait la trace de
            // qui avait programmé l'envoi à l'origine.
            'meta'       => array_merge(array('auteur_id' => $author_id), $extra),
        ));
    }
}
