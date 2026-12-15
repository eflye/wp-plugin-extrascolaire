<?php
if (!defined('ABSPATH')) exit;

/**
 * Écran de consultation du journal d'audit — réservé à l'habilitation
 * dédiée psc_view_audit, donnée par défaut aux administrateurs et
 * attribuable agent par agent sur le profil : le journal agrège
 * l'activité de toutes les familles et de tous les agents.
 */
class Psc_Admin_Audit extends Psc_Admin_Base {
    const PER_PAGE = 50;

    /** Au-delà, l'ODS (construit en mémoire avant d'être zippé) refuse plutôt que d'épuiser la mémoire PHP. */
    const ODS_MAX_ROWS = 20000;

    public static function init() {
        add_action('admin_post_psc_audit_verify', array(__CLASS__, 'handle_verify'));
        add_action('admin_post_psc_audit_reset_failures', array(__CLASS__, 'handle_reset_failures'));
        add_action('admin_post_psc_audit_export_csv', array(__CLASS__, 'handle_export_csv'));
        add_action('admin_post_psc_audit_export_ods', array(__CLASS__, 'handle_export_ods'));
        add_action('admin_post_psc_audit_save_retention', array(__CLASS__, 'handle_save_retention'));
    }

    /**
     * Filtres de l'écran, revalidés côté serveur — jamais fait confiance
     * aux paramètres GET pour construire la requête (Psc_Audit::query()
     * les prépare de toute façon, mais les bornes ci-dessous évitent par
     * exemple une catégorie ou un résultat hors liste connue).
     */
    public static function filters_from_request() {
        // Dates saisies en heure du site, converties en UTC par Psc_Audit::build_where().
        $default_du = wp_date('Y-m-d', time() - 30 * DAY_IN_SECONDS);
        $default_au = wp_date('Y-m-d');
        $du = psc_get('du', $default_du);
        $au = psc_get('au', $default_au);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $du)) $du = $default_du;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $au)) $au = $default_au;

        $acteur_type = isset($_GET['acteur_type']) ? sanitize_key(wp_unslash($_GET['acteur_type'])) : '';
        if (!in_array($acteur_type, array_keys(psc_audit_acteur_labels()), true)) $acteur_type = '';

        $categorie = isset($_GET['categorie']) ? sanitize_key(wp_unslash($_GET['categorie'])) : '';
        if (!in_array($categorie, array_keys(psc_audit_categorie_labels()), true)) $categorie = '';

        $resultat = isset($_GET['resultat']) ? sanitize_key(wp_unslash($_GET['resultat'])) : '';
        if (!in_array($resultat, array_keys(psc_audit_resultat_labels()), true)) $resultat = '';

        $niveau = isset($_GET['niveau']) ? sanitize_key(wp_unslash($_GET['niveau'])) : '';
        if (!in_array($niveau, array_keys(psc_audit_niveau_labels()), true)) $niveau = '';

        return array(
            'du'          => $du,
            'au'          => $au,
            'acteur_type' => $acteur_type,
            'acteur_id'   => psc_get_int('acteur_id') ?: null,
            'famille_id'  => psc_get_int('famille_id') ?: null,
            'enfant_id'   => psc_get_int('enfant_id') ?: null,
            'categorie'   => $categorie,
            'action'      => psc_get('action_code'),
            'resultat'    => $resultat,
            'niveau'      => $niveau,
            'recherche'   => psc_get('recherche'),
            'page'        => max(1, psc_get_int('paged') ?: 1),
        );
    }

    /**
     * Paramètres d'URL qui reproduisent des filtres (pagination, exports) :
     * le code d'action circule sous action_code, « action » étant réservé
     * au hook admin-post.
     */
    public static function filters_to_query(array $filters) {
        $query = array_filter($filters, function ($v) { return $v !== '' && $v !== null; });
        unset($query['page']);
        if (isset($query['action'])) {
            $query['action_code'] = $query['action'];
            unset($query['action']);
        }
        return $query;
    }

    public static function page_list() {
        if (!current_user_can('psc_view_audit')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }
        global $wpdb;

        $filters = self::filters_from_request();
        $items = Psc_Audit::query(array_merge($filters, array('per_page' => self::PER_PAGE)));
        $total = Psc_Audit::count($filters);

        $families = $wpdb->get_results('SELECT id, nom, prenom, email FROM ' . psc_table('parents') . ' ORDER BY nom, prenom, email');

        $retention_refused = array_values(array_intersect(explode(',', psc_get('refus')), array('critique', 'normal', 'volumineux')));

        $psc_msg = psc_notice_code();
        $chain_break_id = psc_get_int('rupture_id');
        $chain_anonymized = psc_get_int('anonymisees');

        // Consulter l'écran est aussi une action journalisée — une seule
        // fois par requête, sans les résultats affichés (les filtres
        // suffisent à documenter ce qui a été consulté).
        Psc_Audit::log('audit.consultation', array(
            'meta'   => array('filtres' => self::logged_filters($filters, array('page'))),
            'resume' => __('Consultation du journal d’audit.', 'periscolaire-registration'),
        ));

        include PSC_PATH . 'templates/admin-audit.php';
    }

    /**
     * Libellés des familles citées par une page du journal (colonne Acteur
     * et « pour le compte de »), lus en UNE requête quel que soit le nombre
     * de lignes affichées. Famille disparue : « famille #N (supprimée) ».
     *
     * @param object[] $items Lignes de Psc_Audit::query().
     * @return array<int, string> [famille_id => libellé]
     */
    public static function family_labels($items) {
        $ids = array();
        foreach ((array) $items as $item) {
            if ($item->acteur_type === 'famille' && (int) $item->acteur_id) $ids[(int) $item->acteur_id] = true;
            if ((int) $item->pour_le_compte_de) $ids[(int) $item->pour_le_compte_de] = true;
        }
        if (!$ids) return array();
        $ids = array_keys($ids);

        global $wpdb;
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, nom, prenom, email FROM ' . psc_table('parents') . " WHERE id IN ($placeholders)",
            $ids
        ));
        $found = array();
        foreach ((array) $rows as $row) {
            $found[(int) $row->id] = $row;
        }

        $labels = array();
        foreach ($ids as $id) {
            if (!isset($found[$id])) {
                $labels[$id] = sprintf(__('famille #%d (supprimée)', 'periscolaire-registration'), $id);
                continue;
            }
            $name = trim($found[$id]->nom . ' ' . $found[$id]->prenom);
            $labels[$id] = $name !== '' ? $name : $found[$id]->email;
        }
        return $labels;
    }

    /**
     * Lien vers la fiche d'un objet quand elle existe encore — l'objet
     * d'une vieille ligne peut avoir disparu depuis (famille supprimée,
     * diffusion effacée) : dans ce cas, pas de lien, juste l'identifiant.
     */
    public static function objet_url($objet_type, $objet_id) {
        if (!$objet_id) return null;
        switch ($objet_type) {
            case 'famille':
                return add_query_arg(array('page' => 'psc_parents', 'edit' => (int) $objet_id), admin_url('admin.php'));
            case 'message':
                return add_query_arg(array('page' => 'psc_message_stats', 'id' => (int) $objet_id), admin_url('admin.php'));
            case 'conversation':
                return add_query_arg(array('page' => 'psc_conversation', 'id' => (int) $objet_id), admin_url('admin.php'));
            default:
                return null;
        }
    }

    public static function handle_verify() {
        self::guard('psc_audit_verify');

        $limit = 1000;
        $report = Psc_Audit::verify_chain_report($limit);
        $rupture_id = $report['rupture'];
        // Lignes anonymisées (oubli d'une famille ou d'un enfant) : acceptées
        // via leur empreinte de contenu, décomptées à part (PERF-05).
        $anonymized = (int) $report['anonymisees'];

        Psc_Audit::log('audit.verification', array(
            'resultat' => $rupture_id ? 'erreur' : 'succes',
            'meta'     => array('limite' => $limit, 'rupture_id' => $rupture_id, 'anonymisees' => $anonymized),
            'resume'   => $rupture_id
                ? sprintf(__('Rupture de chaîne détectée à la ligne #%d.', 'periscolaire-registration'), $rupture_id)
                : sprintf(__('Chaîne d’intégrité vérifiée sur les %d dernières lignes : aucune rupture.', 'periscolaire-registration'), $limit),
        ));

        $extra = array();
        if ($rupture_id) $extra['rupture_id'] = $rupture_id;
        if ($anonymized > 0) $extra['anonymisees'] = $anonymized;
        self::redirect('psc_audit', $rupture_id ? 'chain_broken' : 'chain_ok', $extra);
    }

    public static function handle_reset_failures() {
        self::guard('psc_audit_reset_failures');
        $previous_failures = (int) get_option('psc_audit_failures', 0);
        $previous_lock_timeouts = (int) get_option('psc_audit_lock_timeouts', 0);
        update_option('psc_audit_failures', 0);
        update_option('psc_audit_lock_timeouts', 0, false);
        delete_option('psc_audit_unknown_actions');

        Psc_Audit::log('audit.sante_reinitialisee', array(
            'meta'   => array('compteur_precedent' => $previous_failures, 'verrous_manques_precedent' => $previous_lock_timeouts),
            'resume' => __('Compteur de défaillances du journal remis à zéro.', 'periscolaire-registration'),
        ));

        self::redirect('psc_audit', 'health_reset');
    }

    /**
     * Durées de rétention, entre 30 et 3 650 jours. Une saisie vide, non
     * entière ou hors bornes est refusée et la valeur précédente conservée :
     * la ramener à la borne la plus proche viderait le journal sans le dire.
     */
    public static function handle_save_retention() {
        self::guard('psc_audit_save_retention');

        $before = array();
        $refused = array();
        foreach (array('critique', 'normal', 'volumineux') as $niveau) {
            $before[$niveau] = psc_audit_retention_days($niveau);
            if (!isset($_POST['retention_' . $niveau])) continue;
            $raw = trim((string) wp_unslash($_POST['retention_' . $niveau]));
            if (!preg_match('/^\d+$/', $raw) || (int) $raw < 30 || (int) $raw > 3650) {
                $refused[] = $niveau;
                continue;
            }
            update_option('psc_audit_retention_' . $niveau, (int) $raw);
        }

        Psc_Audit::log('reglage.modification', array(
            'objet_type' => 'reglage',
            'meta'       => array(
                'champ' => 'retention_journal_audit',
                'avant' => $before,
                'apres' => array(
                    'critique'   => psc_audit_retention_days('critique'),
                    'normal'     => psc_audit_retention_days('normal'),
                    'volumineux' => psc_audit_retention_days('volumineux'),
                ),
            ),
            'resume' => __('Durées de rétention du journal d’audit modifiées.', 'periscolaire-registration'),
        ));

        self::redirect('psc_audit', $refused ? 'retention_refused' : 'retention_saved', $refused ? array('refus' => implode(',', $refused)) : array());
    }

    /** Colonnes communes aux deux formats d'export, dans cet ordre. */
    private static function export_headers() {
        return array(
            __('Horodatage (UTC)', 'periscolaire-registration'),
            __('Horodatage (local)', 'periscolaire-registration'),
            __('Requête', 'periscolaire-registration'),
            __('Type d’acteur', 'periscolaire-registration'),
            __('Acteur', 'periscolaire-registration'),
            __('Pour le compte de (famille)', 'periscolaire-registration'),
            __('Code action', 'periscolaire-registration'),
            __('Action', 'periscolaire-registration'),
            __('Catégorie', 'periscolaire-registration'),
            __('Résultat', 'periscolaire-registration'),
            __('Type d’objet', 'periscolaire-registration'),
            __('Objet', 'periscolaire-registration'),
            __('Famille', 'periscolaire-registration'),
            __('Enfant', 'periscolaire-registration'),
            __('Résumé', 'periscolaire-registration'),
            __('Détails (JSON)', 'periscolaire-registration'),
            __('IP', 'periscolaire-registration'),
            __('Canal', 'periscolaire-registration'),
        );
    }

    /**
     * Une ligne exportée, dans l'ordre d'export_headers(). "Acteur" exporte
     * le libellé figé (acteur_libelle) plutôt qu'un identifiant brut : il
     * reste lisible même si le compte a disparu depuis. "Pour le compte de"
     * reste en revanche l'identifiant brut de famille, cohérent avec les
     * colonnes famille_id/enfant_id et sans jointure supplémentaire pendant
     * le flux.
     */
    private static function export_row($row) {
        return array(
            $row->horodatage,
            get_date_from_gmt($row->horodatage, 'Y-m-d H:i:s'),
            $row->requete_id,
            $row->acteur_type,
            $row->acteur_libelle,
            $row->pour_le_compte_de,
            $row->action,
            psc_audit_action_label($row->action),
            $row->categorie,
            $row->resultat,
            $row->objet_type,
            $row->objet_id,
            $row->famille_id,
            $row->enfant_id,
            $row->resume,
            $row->details,
            $row->ip,
            $row->canal,
        );
    }

    /**
     * Un export est journalisé avant toute construction ou envoi du flux
     * (et non après) : s'il échoue en cours de route (mémoire, client qui
     * coupe) ou s'il est refusé, la trace de sa tentative reste — cohérent
     * avec le reste du journal, qui privilégie la trace de l'intention à la
     * confirmation de son achèvement complet.
     */
    /**
     * Filtres recopiés dans la ligne de consultation ou d'export. La
     * recherche libre n'y figure que par sa présence : un nom tapé par
     * l'agent survivrait sinon, dans une ligne sans famille, à l'effacement
     * du foyer.
     */
    private static function logged_filters(array $filters, array $omit) {
        $logged = array_diff_key($filters, array_flip($omit));
        if (array_key_exists('recherche', $logged)) {
            $logged['recherche'] = $logged['recherche'] !== '';
        }
        return $logged;
    }

    private static function log_export($format, array $filters, $count, $resultat = 'succes') {
        Psc_Audit::log('audit.export', array(
            'resultat' => $resultat,
            'meta'   => array(
                'format'  => $format,
                'lignes'  => $count,
                'du'      => $filters['du'],
                'au'      => $filters['au'],
                'filtres' => self::logged_filters($filters, array('page', 'du', 'au')),
            ),
            'resume' => sprintf(
                /* translators: 1: format (csv/ods), 2: number of rows */
                __('Export %1$s du journal d’audit (%2$d lignes).', 'periscolaire-registration'),
                strtoupper($format),
                $count
            ),
        ));
    }

    /** Freine l'extraction répétée d'un journal qui contient des données personnelles. */
    private static function guard_export_rate_limit() {
        if (!psc_rate_limit('audit_export_' . get_current_user_id(), 5, HOUR_IN_SECONDS)) {
            wp_die(
                esc_html__('Trop d’exports du journal d’audit ont été demandés récemment. Réessayez dans quelques minutes.', 'periscolaire-registration'),
                '',
                array('response' => 429)
            );
        }
    }

    public static function handle_export_csv() {
        self::guard('psc_audit_export_csv');
        self::guard_export_rate_limit();

        $filters = self::filters_from_request();
        $count = Psc_Audit::count($filters);
        self::log_export('csv', $filters, $count);

        $filename = 'journal-audit-' . $filters['du'] . '_' . $filters['au'] . '-' . gmdate('Ymd-His') . '.csv';

        $out = psc_csv_start($filename);
        psc_csv_put($out, self::export_headers());

        $flush_counter = 0;
        Psc_Audit::stream($filters, function ($row) use ($out, &$flush_counter) {
            psc_csv_put($out, array_map('psc_csv_escape', self::export_row($row)));
            $flush_counter++;
            if ($flush_counter % 500 === 0) {
                flush();
            }
        });

        fclose($out);
        exit;
    }

    public static function handle_export_ods() {
        self::guard('psc_audit_export_ods');
        self::guard_export_rate_limit();

        $filters = self::filters_from_request();
        $count = Psc_Audit::count($filters);
        $refused = $count > self::ODS_MAX_ROWS || !class_exists('ZipArchive');
        self::log_export('ods', $filters, $count, $refused ? 'refus' : 'succes');

        if ($count > self::ODS_MAX_ROWS) {
            wp_die(
                esc_html(sprintf(
                    /* translators: 1: nombre de lignes demandé, 2: nombre maximal de lignes de l'export ODS */
                    __('Trop de lignes (%1$d) pour un export ODS, limité à %2$d pour préserver la mémoire du serveur. Réduisez la période filtrée ou utilisez l’export CSV, qui n’a pas cette limite.', 'periscolaire-registration'),
                    $count,
                    self::ODS_MAX_ROWS
                )),
                '',
                array('response' => 400, 'back_link' => true)
            );
        }

        if (!class_exists('ZipArchive')) {
            wp_die(esc_html__('L’extension PHP ZipArchive est requise pour générer l’export ODS.', 'periscolaire-registration'));
        }

        // Contrairement au CSV en flux, l'ODS est nécessairement construit
        // en mémoire avant d'être zippé (cf. ODS_MAX_ROWS) : c'est le prix
        // accepté d'un format tableur plutôt qu'un flux de texte brut.
        $data = array();
        Psc_Audit::stream($filters, function ($row) use (&$data) {
            $data[] = self::export_row($row);
        });

        $tmp = tempnam(get_temp_dir(), 'psc-audit-');
        if (!$tmp) {
            wp_die(esc_html__('Création du fichier d’export impossible.', 'periscolaire-registration'));
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            wp_die(esc_html__('Création du fichier d’export impossible.', 'periscolaire-registration'));
        }
        $zip->addFromString('mimetype', psc_ods_mimetype());
        if (method_exists($zip, 'setCompressionIndex')) {
            $zip->setCompressionIndex(0, ZipArchive::CM_STORE); // mimetype non compressé (convention ODF)
        }
        $zip->addFromString('META-INF/manifest.xml', psc_ods_manifest_xml());
        $zip->addFromString('content.xml', psc_ods_content_xml(
            __('Journal d’audit', 'periscolaire-registration'),
            self::export_headers(),
            $data
        ));
        $zip->close();

        $filename = 'journal-audit-' . $filters['du'] . '_' . $filters['au'] . '-' . gmdate('Ymd-His') . '.ods';

        nocache_headers();
        header('Content-Type: application/vnd.oasis.opendocument.spreadsheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . (string) filesize($tmp));
        readfile($tmp);
        @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        exit;
    }
}
