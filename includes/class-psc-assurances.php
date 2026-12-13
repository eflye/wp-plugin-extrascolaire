<?php
if (!defined('ABSPATH')) exit;

/**
 * Justificatifs d'assurance scolaire, du dépôt à la suppression.
 *
 * Ces documents nominatifs concernent des mineurs ; leur manipulation est
 * un sujet en soi — validation du type, écriture en zone privée hors
 * racine web, diffusion sous contrôle d'accès. Elle vivait pourtant dans
 * Psc_Frontend, la classe du portail famille, où l'administration et les
 * demandes d'inscription venaient la chercher : trois couches
 * dépendaient d'un écran pour lire un fichier.
 *
 * L'emplacement des fichiers se décidait par ailleurs à deux endroits —
 * ici pour un enfant inscrit, dans Psc_Requests pour une demande en
 * attente. Une seule classe en décide désormais, ce qui compte pour des
 * documents qu'il faut savoir retrouver et effacer.
 */
class Psc_Assurances {

    /**
     * Racine de tous les justificatifs, sous le dossier privé. Un seul
     * endroit décide de l'arborescence : c'est ce qui permet de les
     * retrouver — et de les effacer — sans en oublier.
     */
    const BASE = 'periscolaire/assurances';

    /** Formats acceptés (wp_check_filetype()) : PDF, JPEG, PNG. */
    const MIMES = array(
        'pdf'      => 'application/pdf',
        'jpg|jpeg' => 'image/jpeg',
        'png'      => 'image/png',
    );

    /** Extensions acceptées, dérivées de MIMES. */
    public static function extensions() {
        return explode('|', implode('|', array_keys(self::MIMES)));
    }

    /** Valeur de l'attribut accept des champs de dépôt. */
    public static function accept_attr() {
        return '.' . implode(',.', self::extensions());
    }

    /**
     * Un enfant a-t-il fourni son assurance scolaire pour l'année scolaire
     * active ? Un document fourni l'an dernier ne compte plus une fois
     * l'année suivante activée par la mairie : pas de tâche cron
     * nécessaire, la vérification se fait à la volée à chaque tentative de
     * déclaration d'un jour (cf. ajax_toggle()).
     */
    public static function has_valid($child_id) {
        $year_id = Psc_School_Years::active_id();
        $doc = $year_id ? Psc_School_Years::enrollment($child_id, $year_id) : null;
        return self::status($doc) === 'approved';
    }

    public static function manual_review() {
        return get_option('psc_assurance_review_mode', 'auto') === 'manual';
    }

    public static function status($doc) {
        if (!$doc || empty($doc->assurance_file_path)) return 'missing';
        $status = $doc->assurance_status ?? 'approved';
        if ($status === 'pending' && !self::manual_review()) return 'approved';
        return $status;
    }

    public static function status_label($status) {
        $labels = array(
            'missing'  => __('À fournir', 'periscolaire-registration'),
            'pending'  => __('En attente de validation', 'periscolaire-registration'),
            'approved' => __('Acceptée', 'periscolaire-registration'),
            'rejected' => __('Refusée — à remplacer', 'periscolaire-registration'),
        );
        return $labels[$status] ?? $labels['missing'];
    }

    /**
     * Pourquoi le planning d'un enfant reste fermé, selon l'état de son
     * justificatif : absent, déposé mais pas encore validé, ou refusé.
     */
    public static function blocking_message($status, $prenom = '') {
        switch ($status) {
            case 'pending':
                /* translators: %s: prénom de l'enfant (peut être vide) */
                return sprintf(__('Le justificatif d’assurance scolaire de %s est en attente de validation par la mairie : les jours se déclarent dès qu’il est accepté.', 'periscolaire-registration'), $prenom !== '' ? $prenom : __('cet enfant', 'periscolaire-registration'));
            case 'rejected':
                /* translators: %s: prénom de l'enfant (peut être vide) */
                return sprintf(__('Le justificatif d’assurance scolaire de %s a été refusé par la mairie : déposez-en un nouveau depuis « Mes enfants » pour déclarer des jours.', 'periscolaire-registration'), $prenom !== '' ? $prenom : __('cet enfant', 'periscolaire-registration'));
        }
        /* translators: %s: prénom de l'enfant (peut être vide) */
        return sprintf(__('L’assurance scolaire de %s n’a pas été fournie pour l’année en cours : ajoutez-la depuis « Mes enfants » pour déclarer des jours.', 'periscolaire-registration'), $prenom !== '' ? $prenom : __('cet enfant', 'periscolaire-registration'));
    }

    /** Libellé du champ de dépôt, formats et taille tirés des contrôles réels. */
    public static function upload_field_label() {
        /* translators: %s: taille maximale, ex. « 1 Mo » */
        return sprintf(__('Justificatif d’assurance scolaire (PDF, JPG ou PNG — %s maximum)', 'periscolaire-registration'), size_format(self::max_bytes()));
    }

    /** Tous les enfants actifs doivent être couverts avant d'ouvrir le planning familial. */
    public static function blocked_children($children) {
        return array_values(array_filter($children, function ($child) {
            return $child->statut === 'actif' && !self::has_valid($child->id);
        }));
    }

    /** La révision empêche de valider un document remplacé depuis l'ouverture de la visionneuse. */
    public static function review($child_id, $year_id, $revision, $status, $note = '') {
        global $wpdb;
        if (!in_array($status, array('approved', 'rejected'), true)) return false;
        $table = psc_table('child_school_years');
        return 1 === $wpdb->query($wpdb->prepare(
            "UPDATE $table SET assurance_status = %s, assurance_reviewed_at = %s, assurance_reviewed_by = %d, assurance_review_note = %s
             WHERE child_id = %d AND school_year_id = %d AND assurance_revision = %s AND assurance_file_path IS NOT NULL",
            $status, current_time('mysql'), get_current_user_id(), sanitize_textarea_field($note), $child_id, $year_id, $revision
        ));
    }

    /**
     * Statut d'assurance scolaire (année active) pour une liste d'enfants,
     * en une seule requête groupée — même principe que reg_map() ci-dessus.
     * Clé : child_id. Renvoie des objets avec les mêmes propriétés que
     * l'ancienne table child_assurances (file_path, original_filename,
     * uploaded_at), pour ne pas changer les templates qui les lisent.
     */
    public static function map_for($children) {
        global $wpdb;
        if (empty($children)) return array();
        $year_id = Psc_School_Years::active_id();
        if (!$year_id) return array();

        $ids = array_map('intval', wp_list_pluck($children, 'id'));
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $t_cy = psc_table('child_school_years');
        $params = array_merge(array($year_id), $ids);

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT child_id, assurance_file_path, assurance_status, assurance_review_note,
                    assurance_file_path AS file_path,
                    assurance_original_filename AS original_filename,
                    assurance_uploaded_at AS uploaded_at
             FROM $t_cy
             WHERE school_year_id = %d AND child_id IN ($placeholders) AND assurance_file_path IS NOT NULL",
            $params
        ));

        $map = array();
        foreach ($rows as $r) {
            $map[$r->child_id] = $r;
        }
        return $map;
    }

    /**
     * Chemin relatif (au répertoire privé, cf. psc_private_path()) du
     * fichier d'assurance d'un enfant pour une année de rentrée donnée.
     * Hors de toute URL publique : le fichier n'est jamais lié directement,
     * seulement streamé via Psc_Frontend_Documents::handle_parent_download_assurance()
     * / Psc_Admin_Familles::handle_download_assurance() après contrôle d'accès.
     */
    public static function rel_path($child_id, $rentree_year, $ext) {
        return self::BASE . '/' . $rentree_year . '/child-' . (int) $child_id . '.' . $ext;
    }

    /**
     * Chemin relatif d'un justificatif encore rattaché à une demande, avant
     * qu'un enfant n'existe. Exposé parce que ce chemin est enregistré dans
     * la demande elle-même : le reconstruire à la main ailleurs ferait de
     * nouveau dépendre l'emplacement des fichiers de deux endroits.
     */
    public static function pending_rel_path($request_id, $child_index, $ext) {
        return self::BASE . '/pending/' . (int) $request_id . '/child-' . (int) $child_index . '.' . $ext;
    }

    /**
     * Zone d'attente pour les justificatifs d'assurance scolaire uploadés
     * avec le wizard public : aucun child_id n'existe encore à ce stade
     * (la demande doit d'abord être vérifiée par e-mail PUIS approuvée par
     * la mairie). Les fichiers y restent jusqu'à ce que handle_approve()
     * les rattache à un vrai enfant (Psc_Assurances::promote_pending())
     * ou que la demande soit purgée sans jamais avoir été approuvée.
     */
    public static function pending_dir($request_id) {
        return psc_private_path(self::BASE . '/pending/' . (int) $request_id);
    }

    /**
     * Validation pure d'un fichier d'assurance scolaire (présence, taille,
     * type), sans aucun effet de bord — utilisable en pré-contrôle avant de
     * créer quoi que ce soit en base (ex : ajout d'un enfant, où l'on ne
     * veut pas insérer la fiche si le justificatif obligatoire est absent).
     * Retourne true, ou un code : 'required'|'too_large'|'invalid_type'|'partial'|'failed'.
     */
    public static function validate_upload($file) {
        $max = self::max_bytes();
        if (empty($file)) return 'required';
        $error = $file['error'] ?? null;
        if ($error === UPLOAD_ERR_NO_FILE) return 'required';
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) return 'too_large';
        if ($error === UPLOAD_ERR_PARTIAL) return 'partial';
        if ($error !== UPLOAD_ERR_OK) return 'failed';
        if (empty($file['size'])) return 'partial';
        if ($file['size'] > $max) {
            return 'too_large';
        }
        $filetype = wp_check_filetype($file['name'], self::MIMES);
        if (!$filetype['ext']) {
            return 'invalid_type';
        }
        // Le nom et la taille viennent du navigateur : le contenu réel
        // (taille, signature, type, intégrité) est jugé sur le fichier reçu,
        // AVANT tout déplacement — l'ancien justificatif reste en place.
        return psc_validate_document_file($file['tmp_name'] ?? '', $file['name'], $max);
    }

    /** Taille maximale d'un justificatif, en octets. */
    public static function max_bytes() {
        return MB_IN_BYTES;
    }

    /**
     * Code de message (psc_msg) d'un refus de validate_upload() /
     * store_upload(), commun à tous les formulaires de dépôt de la famille.
     */
    public static function upload_error_notice($code) {
        $map = array(
            'required'     => 'assurance_required',
            'too_large'    => 'assurance_too_large',
            'invalid_type' => 'assurance_invalid_type',
            'partial'      => 'assurance_partial',
        );
        return $map[$code] ?? 'assurance_upload_failed';
    }

    /**
     * Enregistre le justificatif d'assurance scolaire d'un enfant déjà
     * existant en base, pour l'année scolaire donnée (l'année active par
     * défaut ; la réinscription passe explicitement l'année en
     * préparation, pas encore active). Chaque dépôt réinitialise la revue
     * selon le mode configuré par la mairie. $file doit
     * être un upload de LA REQUÊTE EN COURS (move_uploaded_file() échoue
     * sinon) — cf. promote_pending() pour le cas d'un fichier
     * déplacé lors d'une requête précédente.
     * Retourne true, ou un code : 'required'|'too_large'|'invalid_type'|'failed'.
     */
    public static function store_upload($child_id, $file, $school_year_id = null) {
        $check = self::validate_upload($file);
        if ($check !== true) return $check;

        $year_id = $school_year_id ? absint($school_year_id) : Psc_School_Years::active_id();
        $year = $year_id ? Psc_School_Years::get($year_id) : null;
        if (!$year) return 'failed';
        $rentree_year = (int) date('Y', strtotime($year->date_debut));

        $filetype = wp_check_filetype($file['name'], self::MIMES);

        $rel_dir = self::BASE . '/' . $rentree_year;
        $dir = psc_private_path($rel_dir);
        if (!wp_mkdir_p($dir)) {
            return 'failed';
        }

        $rel_path = self::rel_path($child_id, $rentree_year, $filetype['ext']);
        $target   = psc_private_path($rel_path);
        $temp = trailingslashit($dir) . '.upload-' . wp_generate_uuid4() . '.' . $filetype['ext'];

        // Même principe que le filtre « pre_move_uploaded_file » du cœur :
        // un code appelant (scripts de vérification) peut fournir le fichier
        // ou simuler un échec disque ; null = déplacement PHP ordinaire.
        $moved = apply_filters('psc_pre_move_uploaded_file', null, $file['tmp_name'], $temp);
        if (null === $moved) {
            $moved = @move_uploaded_file($file['tmp_name'], $temp); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        }
        if (!$moved) {
            @unlink($temp); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            return 'failed';
        }

        $backup = $target . '.previous';
        if (file_exists($target) && !@rename($target, $backup)) { @unlink($temp); return 'failed'; }
        if (!@rename($temp, $target) || !self::upsert_row($child_id, $rel_path, $file['name'], $year_id)) {
            @unlink($temp);
            @unlink($target);
            if (file_exists($backup)) @rename($backup, $target);
            return 'failed';
        }
        if (file_exists($backup)) @unlink($backup);
        self::remove_stale_extensions($dir, $child_id, $filetype['ext']);
        return true;
    }

    /**
     * Supprime les versions d'un autre format du justificatif d'un enfant
     * (ancien JPG remplacé par un PDF). Appelé seulement après publication
     * et écriture SQL réussies : une panne ne peut pas perdre le document.
     */
    protected static function remove_stale_extensions($dir, $child_id, $keep_ext) {
        foreach (self::extensions() as $ext) {
            $stale = trailingslashit($dir) . 'child-' . (int) $child_id . '.' . $ext;
            if ($ext !== $keep_ext && file_exists($stale)) @unlink($stale); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        }
    }

    /**
     * Rattache à un enfant un justificatif déjà présent sur le disque mais
     * NE PROVENANT PAS de l'upload de la requête en cours (ex : fichier
     * déposé en zone d'attente lors de la soumission du wizard public,
     * promu ici seulement après approbation de la mairie, potentiellement
     * plusieurs jours plus tard). move_uploaded_file() échouerait sur un tel
     * fichier ; rename() est la bonne primitive.
     */
    public static function promote_pending($child_id, $abs_source_path, $original_filename) {
        $ext = strtolower(pathinfo($abs_source_path, PATHINFO_EXTENSION));
        if (!in_array($ext, self::extensions(), true)) return false;
        // Même contrôle de contenu qu'un dépôt direct : un fichier en
        // attente déposé avant ce contrôle n'est pas rattaché s'il n'est
        // pas un document valide (la zone d'attente est alors conservée).
        if (psc_validate_document_file($abs_source_path, $abs_source_path, self::max_bytes()) !== true) return false;

        $rentree_year = psc_rentree_year();
        $rel_dir = self::BASE . '/' . $rentree_year;
        $dir = psc_private_path($rel_dir);
        if (!wp_mkdir_p($dir)) return false;

        $rel_path = self::rel_path($child_id, $rentree_year, $ext);
        $target   = psc_private_path($rel_path);

        $backup = $target . '.previous';
        if (file_exists($target) && !@rename($target, $backup)) return false;
        if (!rename($abs_source_path, $target)) {
            if (file_exists($backup)) @rename($backup, $target);
            return false;
        }

        if (!self::upsert_row($child_id, $rel_path, $original_filename ?: basename($abs_source_path))) {
            @rename($target, $abs_source_path);
            if (file_exists($backup)) @rename($backup, $target);
            return false;
        }
        if (file_exists($backup)) @unlink($backup);
        self::remove_stale_extensions($dir, $child_id, $ext);
        return true;
    }

    /**
     * Rattachements en échec à l'approbation d'une demande : consignés
     * dans la zone d'attente elle-même (promotions.json), qui devient la
     * source de reprise. Le manifeste se suffit à lui-même : la demande
     * peut être purgée sans que la reprise perde l'enfant de destination.
     *
     * @param int   $request_id
     * @param array $entries Liste de [child_id, chemin relatif, nom d'origine].
     */
    public static function record_failed_promotions($request_id, array $entries) {
        $manifest = array();
        foreach ($entries as $e) {
            $manifest[] = array(
                'child_id'  => (int) $e[0],
                'rel_path'  => (string) $e[1],
                'filename'  => (string) $e[2],
                'failed_at' => current_time('mysql'),
            );
        }
        return self::write_manifest($request_id, $manifest);
    }

    /** Vrai tant qu'une demande garde des justificatifs à rattacher. */
    public static function has_failed_promotions($request_id) {
        return file_exists(self::manifest_path($request_id));
    }

    /**
     * Reprend les rattachements en échec de toutes les demandes (tâche
     * quotidienne, avant la purge). Idempotente : une entrée réussie ou
     * devenue sans objet quitte le manifeste, et la zone d'attente n'est
     * supprimée qu'une fois le manifeste vide. Un justificatif déposé
     * depuis par la famille n'est jamais écrasé par l'ancien.
     *
     * @return array{rattaches:int, abandonnes:int, restants:int}
     */
    public static function retry_failed_promotions() {
        $out = array('rattaches' => 0, 'abandonnes' => 0, 'restants' => 0);
        $manifests = glob(trailingslashit(psc_private_path(self::BASE . '/pending')) . '*/promotions.json');
        foreach ((array) $manifests as $path) {
            $request_id = (int) basename(dirname($path));
            $entries = json_decode((string) file_get_contents($path), true); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if (!$request_id || !is_array($entries)) continue;

            $left = array();
            foreach ($entries as $e) {
                $child_id = (int) ($e['child_id'] ?? 0);
                $source = psc_private_path((string) ($e['rel_path'] ?? ''));
                $enrollment = Psc_School_Years::enrollment($child_id);
                // Sans objet : enfant supprimé, fichier disparu, ou document
                // plus récent déposé par la famille entre-temps.
                $moot = !file_exists($source) || !self::child_exists($child_id)
                    || ($enrollment && $enrollment->assurance_uploaded_at && $enrollment->assurance_uploaded_at > ($e['failed_at'] ?? ''));
                if ($moot) {
                    $out['abandonnes']++;
                } elseif (!$enrollment) {
                    // Pas (ou plus) inscrit à l'année active : on attend,
                    // sans créer d'inscription par effet de bord.
                    $left[] = $e;
                } elseif (self::promote_pending((int) $e['child_id'], $source, (string) ($e['filename'] ?? ''))) {
                    $out['rattaches']++;
                } else {
                    $left[] = $e;
                }
            }
            $out['restants'] += count($left);
            if ($left) {
                self::write_manifest($request_id, $left);
            } else {
                self::delete_pending_files($request_id);
            }
        }
        if ($out['rattaches'] || $out['abandonnes'] || $out['restants']) {
            Psc_Audit::log('assurance.promotion_reprise', array(
                'objet_type' => 'demande',
                'meta'       => $out,
                'resume'     => sprintf(
                    /* translators: 1: justificatifs rattachés, 2: toujours en échec */
                    __('Reprise des justificatifs en attente : %1$d rattaché(s), %2$d toujours en échec.', 'periscolaire-registration'),
                    $out['rattaches'], $out['restants']
                ),
            ));
        }
        return $out;
    }

    protected static function child_exists($child_id) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . psc_table('children') . ' WHERE id = %d', $child_id));
    }

    protected static function manifest_path($request_id) {
        return trailingslashit(self::pending_dir($request_id)) . 'promotions.json';
    }

    protected static function write_manifest($request_id, array $manifest) {
        return false !== file_put_contents(self::manifest_path($request_id), wp_json_encode($manifest), LOCK_EX); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }

    /**
     * N'écrit QUE les colonnes assurance_* de la ligne enfant x année
     * active — ne touche jamais classe/statut/règlement, déjà posés par
     * ailleurs (approbation de demande, passage d'année) ou à venir (Mes
     * enfants ne gère que l'assurance, jamais la classe).
     */
    public static function upsert_row($child_id, $rel_path, $original_filename, $school_year_id = null) {
        global $wpdb;
        $year_id = $school_year_id ? absint($school_year_id) : Psc_School_Years::active_id();
        if (!$year_id) return false;

        $t_cy = psc_table('child_school_years');
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $t_cy WHERE child_id = %d AND school_year_id = %d", $child_id, $year_id
        ));

        $data = array(
            'assurance_file_path'         => $rel_path,
            'assurance_original_filename' => sanitize_file_name($original_filename),
            'assurance_uploaded_at'       => current_time('mysql'),
            'assurance_status'            => self::manual_review() ? 'pending' : 'approved',
            'assurance_revision'          => wp_generate_uuid4(),
            'assurance_reviewed_at'       => null,
            'assurance_reviewed_by'       => null,
            'assurance_review_note'       => null,
        );

        if ($existing) {
            return false !== $wpdb->update($t_cy, $data, array('id' => $existing));
        } else {
            $data['child_id'] = $child_id;
            $data['school_year_id'] = $year_id;
            $data['statut'] = 'inscrit';
            $data['date_inscription'] = current_time('mysql');
            return false !== $wpdb->insert($t_cy, $data);
        }
    }

    /**
     * Streame un document d'assurance scolaire. Partagé par le
     * téléchargement côté parent (avec contrôle d'appartenance) et côté
     * admin (avec contrôle de capacité) — même principe que
     * Psc_Invoices::download().
     */
    public static function stream($rel_path, $filename, array $context = array()) {
        $path = psc_private_path($rel_path);

        if (!file_exists($path)) {
            wp_die(esc_html__('Fichier introuvable.', 'periscolaire-registration'));
        }

        // Le document quitte le répertoire privé : c'est ici, au point de
        // service unique, que l'accès est journalisé (cf. psc_log_download()).
        psc_log_download('assurance', $rel_path, $context);

        $filetype = wp_check_filetype($path);
        nocache_headers();
        header('Content-Type: ' . ($filetype['type'] ?: 'application/octet-stream'));
        header('Content-Disposition: inline; filename="' . sanitize_file_name($filename) . '"');
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions
        exit;
    }

    public static function delete_pending_files($request_id) {
        $dir = self::pending_dir($request_id);
        if (!is_dir($dir)) return;
        foreach (glob(trailingslashit($dir) . '*') as $file) {
            @unlink($file); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        }
        @rmdir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors
    }
}
