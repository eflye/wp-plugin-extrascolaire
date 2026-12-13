<?php
if (!defined('ABSPATH')) exit;

/**
 * Familles, enfants et personnes autorisées à les récupérer.
 */
class Psc_Admin_Familles extends Psc_Admin_Base {

    public static function init() {
        add_action('admin_post_psc_add_child', array(__CLASS__, 'handle_add_child'));
        add_action('admin_post_psc_delete_child', array(__CLASS__, 'handle_delete_child'));
        add_action('admin_post_psc_delete_family', array(__CLASS__, 'handle_delete_family'));
        add_action('admin_post_psc_mark_child_sorti', array(__CLASS__, 'handle_mark_child_sorti'));
        add_action('admin_post_psc_mark_child_actif', array(__CLASS__, 'handle_mark_child_actif'));
        add_action('admin_post_psc_toggle_cantine_sans_repas', array(__CLASS__, 'handle_toggle_cantine_sans_repas'));
        add_action('admin_post_psc_family_reglement_pdf', array(__CLASS__, 'handle_reglement_pdf'));
        add_action('admin_post_psc_add_parent', array(__CLASS__, 'handle_add_parent'));
        add_action('admin_post_psc_toggle_parent', array(__CLASS__, 'handle_toggle_parent'));
        add_action('admin_post_psc_send_link', array(__CLASS__, 'handle_send_link'));
        add_action('admin_post_psc_edit_parent', array(__CLASS__, 'handle_edit_parent'));
        add_action('admin_post_psc_download_assurance', array(__CLASS__, 'handle_download_assurance'));
    }

    public static function handle_add_child() {
        self::guard('psc_add_child');
        global $wpdb;

        $parent_id = psc_post_int('parent_id');
        $nom       = psc_post('nom');
        $prenom    = psc_post('prenom');
        $classe    = psc_post('classe');
        $naissance = psc_valid_date(psc_post('naissance'));

        if (!$parent_id || $nom === '' || $prenom === '') {
            self::redirect('psc_children', 'invalid');
        }
        // Date bien formée mais incohérente : refusée, cf.
        // psc_valid_child_birthdate() (futur, moins de 3 ans au 1er
        // septembre de l'année en cours).
        if ($naissance && !psc_valid_child_birthdate($naissance)) {
            self::redirect('psc_children', 'child_bad_birthdate');
        }

        if (!Psc_Parents::get_by_id($parent_id)) {
            self::redirect('psc_children', 'nouser');
        }

        $classe = Psc_School_Years::valid_classe($classe);

        // Fiche et inscription à l'année : tout ou rien, comme l'ajout par
        // la famille (Psc_Frontend_Enfants::create_child_with_document()).
        $wpdb->query('START TRANSACTION');
        $inserted = $wpdb->insert(psc_table('children'), array(
            'parent_id'      => $parent_id,
            'nom'            => mb_substr($nom, 0, 190),
            'prenom'         => mb_substr($prenom, 0, 190),
            'date_naissance' => $naissance ?: null,
            'created_at'     => current_time('mysql'),
        ), array('%d', '%s', '%s', '%s', '%s'));
        $child_id = false === $inserted ? 0 : (int) $wpdb->insert_id;

        // Un enfant n'est actif qu'inscrit à une année : inscrit à l'année
        // active, avec ou sans classe connue.
        $year_id = Psc_School_Years::active_id();
        $ok = $child_id && (!$year_id || Psc_School_Years::enroll($child_id, $year_id, $classe !== '' ? $classe : null, 'inscrit'));
        if (!$ok || false === $wpdb->query('COMMIT')) {
            $wpdb->query('ROLLBACK');
            self::redirect('psc_children', 'save_failed');
        }

        Psc_Audit::log('enfant.creation', array(
            'objet_type' => 'enfant', 'objet_id' => $child_id, 'famille_id' => $parent_id, 'enfant_id' => $child_id,
            'apres' => array('nom' => $nom, 'prenom' => $prenom, 'date_naissance' => $naissance ?: null, 'classe' => $classe),
            /* translators: %d: identifiant de l'enfant */
            'resume' => sprintf(__('Enfant #%d ajouté par la mairie.', 'periscolaire-registration'), $child_id),
        ));

        self::redirect('psc_children', 'added');
    }

    public static function handle_delete_child() {
        self::guard('psc_delete_child');
        $id = psc_post_int('id');
        $child = self::child_row($id);
        if (!$child) self::redirect('psc_children', 'child_not_found');
        $parent_id = (int) $child->parent_id;
        self::purge_child($id);
        // Trace sans identité (RGPD-04) : la fiche vient d'être effacée,
        // le journal ne doit pas en garder une copie (nom, date de naissance).
        Psc_Audit::log('enfant.suppression', array(
            'objet_type' => 'enfant', 'objet_id' => $id, 'famille_id' => $parent_id ?: null, 'enfant_id' => $id,
            /* translators: %d: identifiant de l'enfant */
            'resume' => sprintf(__('Enfant #%d supprimé.', 'periscolaire-registration'), $id),
        ));
        self::redirect('psc_children', 'deleted');
    }

    /**
     * Purge complète d'un enfant : justificatifs d'assurance sur disque,
     * puis toutes les lignes le concernant (inscriptions, pointage SIDSCM,
     * historique des personnes autorisées). Utilisé par la suppression d'un
     * enfant seul, par la suppression complète d'une famille (cf.
     * handle_delete_family) et par l'effaceur RGPD (Psc_Privacy) — un seul
     * endroit qui sait purger un enfant, pour ne jamais oublier une table
     * dans l'un de ces chemins. Public pour cette dernière raison.
     */
    public static function purge_child($child_id) {
        global $wpdb;
        $t_cy = psc_table('child_school_years');

        // Journal d'audit : identité de l'enfant retirée tant que sa fiche
        // existe encore pour fournir les aiguilles (RGPD-04).
        Psc_Audit::forget_child((int) $child_id);

        $paths = $wpdb->get_col($wpdb->prepare(
            "SELECT assurance_file_path FROM $t_cy WHERE child_id = %d AND assurance_file_path IS NOT NULL",
            $child_id
        ));
        foreach ($paths as $rel_path) {
            $abs = psc_private_path($rel_path);
            if (file_exists($abs)) {
                @unlink($abs); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            }
        }

        $wpdb->delete(psc_table('attendance'), array('child_id' => $child_id), array('%d'));
        // Planning (v4) : rythme habituel + exceptions. L'historique de
        // l'ancienne table des inscriptions suit via la cascade enfant
        // (cf. Psc_Installer::foreign_key_map()).
        Psc_Planning::delete_for_child($child_id);
        $wpdb->delete(psc_table('child_school_years'), array('child_id' => $child_id), array('%d'));
        // RGPD : les coordonnées de tiers (personnes autorisées) suivent la
        // même durée de conservation que la fiche enfant, historique compris
        // — cf. README.
        $wpdb->delete(psc_table('pickup_history'), array('child_id' => $child_id), array('%d'));
        $wpdb->delete(psc_table('pickup_persons'), array('child_id' => $child_id), array('%d'));
        // Périodes « cantine sans repas » : la clé étrangère les emporte,
        // sauf sur un hébergement qui a refusé les contraintes.
        $wpdb->delete(psc_table('sans_repas'), array('child_id' => $child_id), array('%d'));
        $wpdb->delete(psc_table('children'), array('id' => $child_id), array('%d'));
    }

    /**
     * Suppression d'une famille : purge chacun de ses enfants (cf.
     * purge_child), ses échanges, ses traces d'impersonation, ses demandes
     * d'inscription (retrouvées par adresse e-mail, elles ne référencent
     * pas parent_id) et les accusés de lecture de ses diffusions.
     *
     * Les factures ne sont jamais détruites : ce sont des pièces comptables,
     * dont la conservation relève d'une obligation légale qui prime sur la
     * demande de suppression (même arbitrage que l'effaceur RGPD, cf.
     * Psc_Privacy::erase_household()). Tant qu'il en existe une, la ligne
     * parent est donc anonymisée sur place au lieu d'être supprimée : une
     * facture qui pointerait vers un parent_id disparu ne serait plus
     * rattachable à personne, ni pour la mairie ni pour un contrôle.
     * Sans facture, il n'y a rien à conserver et la suppression est
     * complète.
     */
    public static function handle_delete_family() {
        self::guard('psc_delete_family');

        $result = self::delete_family(psc_post_int('id'));
        if ($result === null) self::redirect('psc_parents', 'not_found');

        self::redirect('psc_parents', $result['invoices_retained'] > 0 ? 'family_anonymized' : 'family_deleted');
    }

    /**
     * Corps de la suppression, séparé du handler pour être exécutable hors
     * requête HTTP (sondes d'intégration) : le handler ne garde que le
     * contrôle d'accès et la redirection.
     *
     * @return array|null Bilan de la suppression, ou null si la famille est
     *                    introuvable. Les clés `invoices_retained` et
     *                    `parent_anonymized` disent ce qui a survécu, pour
     *                    que l'appelant n'ait pas à le redéduire.
     */
    public static function delete_family($id) {
        global $wpdb;

        $id = (int) $id;
        $t_parent = psc_table('parents');
        $family_row = $id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_parent WHERE id = %d", $id)) : null;
        if (!$family_row) return null;

        $t_child = psc_table('children');
        // Noms des enfants capturés avant purge_child() (qui supprime la
        // fiche) : nécessaires ensuite pour repérer, dans le journal
        // d'audit, les résumés qui les nomment (cf. Psc_Audit::forget_family()).
        $children_rows = $wpdb->get_results($wpdb->prepare("SELECT id, nom, prenom FROM $t_child WHERE parent_id = %d", $id));
        foreach ($children_rows as $child) {
            self::purge_child((int) $child->id);
        }

        $t_inv = psc_table('invoices');
        $invoices = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $t_inv WHERE parent_id = %d", $id
        ));

        // Ne pas dépendre uniquement de la contrainte étrangère : certains
        // hébergeurs ne permettent pas sa création (état déjà surveillé).
        Psc_Impersonation::delete_for_family($id);
        Psc_Login_Tokens::forget_parent($id);
        Psc_Parents::forget_email_cancels($id);
        Psc_Conversations::delete_for_family($id);
        // Demandes d'inscription (titulaire et second parent) et accusés de
        // lecture des diffusions : même reliquat que l'effaceur RGPD (RGPD-03).
        Psc_Privacy::forget_requests(array($family_row->email, $family_row->second_parent_email));
        Psc_Privacy::delete_message_receipts($id);

        if ($invoices > 0) {
            $wpdb->update($t_parent, Psc_Privacy::anonymized_parent_fields($id), array('id' => $id));
        } else {
            $wpdb->delete($t_parent, array('id' => $id), array('%d'));
        }

        // Dernière trace avant disparition, sans identité (RGPD-04) : le
        // détail serait de toute façon vidé par forget_family() ci-dessous.
        Psc_Audit::log('famille.suppression', array(
            'objet_type' => 'famille', 'objet_id' => $id, 'famille_id' => $id,
            'meta'   => array('factures_conservees' => $invoices),
            'resume' => $invoices > 0
                /* translators: 1: identifiant de la famille, 2: nombre de factures conservées */
                ? sprintf(_n('Famille #%1$d supprimée ; %2$d facture conservée au titre de l’obligation comptable, fiche anonymisée.', 'Famille #%1$d supprimée ; %2$d factures conservées au titre de l’obligation comptable, fiche anonymisée.', $invoices, 'periscolaire-registration'), $id, $invoices)
                /* translators: %d: identifiant de la famille */
                : sprintf(__('Famille #%d supprimée.', 'periscolaire-registration'), $id),
        ));

        // Droit à l'oubli : le journal garde la trace des actions passées
        // (obligation de traçabilité) mais plus l'identité de la famille
        // (cf. Psc_Audit::forget_family()) — y compris la ligne ci-dessus,
        // qui vient elle-même d'être écrite avec famille_id = $id.
        $needles = array(
            $family_row->nom, $family_row->prenom, $family_row->email,
            trim($family_row->nom . ' ' . $family_row->prenom),
            $family_row->second_parent_nom, $family_row->second_parent_prenom, $family_row->second_parent_email,
        );
        foreach ($children_rows as $child) {
            $needles[] = $child->nom;
            $needles[] = $child->prenom;
        }
        $anonymized = Psc_Audit::forget_family($id, array_filter($needles, function ($n) { return $n !== null && trim((string) $n) !== ''; }));
        if ($anonymized > 0) {
            Psc_Audit::log('audit.purge', array(
                'meta'   => array('operation' => 'oubli_famille', 'famille_id' => $id, 'lignes_anonymisees' => $anonymized),
                'resume' => sprintf(
                    /* translators: 1: nombre de lignes du journal, 2: identifiant de la famille */
                    _n('%1$d ligne du journal d’audit anonymisée suite à la suppression de la famille #%2$d.', '%1$d lignes du journal d’audit anonymisées suite à la suppression de la famille #%2$d.', $anonymized, 'periscolaire-registration'),
                    $anonymized, $id
                ),
            ));
        }

        return array(
            'invoices_retained'     => $invoices,
            'parent_anonymized'     => $invoices > 0,
            'children_purged'       => count($children_rows),
            'audit_rows_anonymized' => $anonymized,
        );
    }

    public static function handle_mark_child_sorti() {
        self::guard('psc_mark_child_sorti');
        $id = psc_post_int('id');
        $year_id = psc_post_int('school_year_id') ?: Psc_School_Years::active_id();
        $child = self::child_row($id);
        if (!$child) self::redirect('psc_children', 'child_not_found');
        if (!Psc_School_Years::get($year_id)) self::redirect('psc_children', 'year_not_found');
        if (!Psc_School_Years::mark_sorti($id, $year_id)) self::redirect('psc_children', 'save_failed');
        Psc_Audit::log('enfant.sortie', array('objet_type' => 'enfant', 'objet_id' => $id, 'famille_id' => (int) $child->parent_id ?: null, 'enfant_id' => $id, 'meta' => array('annee' => $year_id)));
        self::redirect('psc_children', 'marked_sorti');
    }

    /**
     * Statut « cantine sans repas » d'un enfant (décision de la mairie,
     * posée sur la fiche), À PARTIR D'UNE DATE (P1-16) : ses déclarations
     * de cantine valent ensuite « midi sans repas » — facturation au tarif
     * MSR, aucun repas commandé au fournisseur, mention sur la liste
     * intervenants. Les jours avant la date ne changent pas, déjà facturés
     * ou non. Aucune écriture dans le planning de la famille : la
     * conversion se fait à la résolution (psc_cantine_sans_repas_convert()).
     */
    public static function handle_toggle_cantine_sans_repas() {
        self::guard('psc_toggle_cantine_sans_repas');

        $child_id = psc_post_int('id');
        $on = psc_post('sans_repas') === '1';
        $from = psc_valid_date(psc_post('a_partir_du')) ?: psc_today();
        $child = self::child_row($child_id);
        if (!$child) self::redirect('psc_children', 'child_not_found');

        $result = Psc_Sans_Repas::set($child_id, $on, $from);
        if (is_wp_error($result)) self::redirect('psc_children', 'save_failed');

        Psc_Audit::log('enfant.modification', array(
            'objet_type' => 'enfant', 'objet_id' => $child_id, 'famille_id' => (int) $child->parent_id ?: null, 'enfant_id' => $child_id,
            'meta' => array('cantine_sans_repas' => $on ? 1 : 0, 'a_partir_du' => $from, 'periodes' => $result['apres']),
            'resume' => $on
                /* translators: %s: date de début (jj/mm/aaaa) */
                ? sprintf(__('Cantine sans repas à partir du %s.', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($from)))
                /* translators: %s: date de début (jj/mm/aaaa) */
                : sprintf(__('Repas rétablis à partir du %s.', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($from))),
        ));

        self::redirect('psc_children', $on ? 'csr_on' : 'csr_off');
    }

    public static function handle_mark_child_actif() {
        self::guard('psc_mark_child_actif');
        $id = psc_post_int('id');
        $year_id = psc_post_int('school_year_id') ?: Psc_School_Years::active_id();
        $child = self::child_row($id);
        if (!$child) self::redirect('psc_children', 'child_not_found');
        if (!Psc_School_Years::get($year_id)) self::redirect('psc_children', 'year_not_found');
        if (!Psc_School_Years::mark_actif($id, $year_id)) self::redirect('psc_children', 'save_failed');
        Psc_Audit::log('enfant.reactivation', array('objet_type' => 'enfant', 'objet_id' => $id, 'famille_id' => (int) $child->parent_id ?: null, 'enfant_id' => $id, 'meta' => array('annee' => $year_id)));
        self::redirect('psc_children', 'marked_actif');
    }

    /** Identifiant et famille d'un enfant, ou null s'il n'existe pas. */
    private static function child_row($child_id) {
        global $wpdb;
        $child_id = (int) $child_id;
        return $child_id ? $wpdb->get_row($wpdb->prepare('SELECT id, parent_id FROM ' . psc_table('children') . ' WHERE id = %d', $child_id)) : null;
    }

    /**
     * Version d'un règlement approuvé (P2-14) : le texte exact affiché à la
     * famille, l'empreinte, le PDF conservé et le nombre d'acceptations qui
     * la citent. Consultation seule.
     */
    public static function page_reglement_version() {
        if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $version = Psc_Document_Versions::get(psc_get_int('id'));
        if (!$version) wp_die(esc_html__('Version introuvable.', 'periscolaire-registration'), '', array('response' => 404));
        $psc_acceptations = 0;
        foreach (array(
            array('parents', 'reglement_version_id'), array('parents', 'sepa_reglement_version_id'),
            array('requests', 'reglement_version_id'), array('requests', 'sepa_reglement_version_id'),
            array('child_school_years', 'reglement_version_id'),
        ) as list($table, $column)) {
            $psc_acceptations += (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table($table) . " WHERE $column = %d", (int) $version->id));
        }
        Psc_Audit::log('reglage.version_reglement_consultee', array(
            'objet_type' => 'reglage', 'meta' => array('version' => (int) $version->id),
            /* translators: %d: numéro de version du règlement */
            'resume' => sprintf(__('Version n° %d d’un règlement consultée.', 'periscolaire-registration'), (int) $version->id),
        ));
        include PSC_PATH . 'templates/admin-reglement-version.php';
    }

    /** PDF conservé d'une version de règlement, servi depuis le répertoire privé. */
    public static function handle_reglement_pdf() {
        if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        check_admin_referer('psc_family_reglement_pdf');
        $version = Psc_Document_Versions::get(psc_get_int('id') ?: psc_post_int('id'));
        if (!$version || !$version->pdf_fichier) wp_die(esc_html__('Fichier introuvable.', 'periscolaire-registration'), '', array('response' => 404));
        $path = psc_private_path($version->pdf_fichier);
        if (!$path || !file_exists($path)) wp_die(esc_html__('Fichier introuvable.', 'periscolaire-registration'), '', array('response' => 404));
        psc_log_download('reglement', $version->pdf_fichier);
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . sanitize_file_name($version->type . '-version-' . (int) $version->id . '.pdf') . '"');
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions
        exit;
    }

    public static function page_children() {
        if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $t_child = psc_table('children');
        $t_parent = psc_table('parents');
        $t_cy = psc_table('child_school_years');

        $years = Psc_School_Years::all();
        $selected_year_id = psc_get_int('school_year_id') ?: Psc_School_Years::active_id();
        // État de l'enfant POUR L'ANNÉE CHOISIE : inscrit, sorti en cours
        // d'année, ou sans inscription (non réinscrit) ; « tous » sinon.
        $etats = array('inscrit', 'sorti', 'non_inscrit', 'tous');
        $etat = isset($_GET['etat']) ? sanitize_key(wp_unslash($_GET['etat'])) : 'inscrit';
        if (!in_array($etat, $etats, true)) $etat = 'inscrit';
        $wheres = array(
            'inscrit'     => "AND cy.statut = 'inscrit'",
            'sorti'       => "AND cy.statut = 'sorti'",
            'non_inscrit' => 'AND cy.id IS NULL',
            'tous'        => '',
        );
        $where = $wheres[$etat];
        $children = $selected_year_id ? $wpdb->get_results($wpdb->prepare(
            "SELECT c.*, p.nom AS parent_nom, p.email AS parent_email,
                    cy.classe AS classe, cy.statut AS statut_annee, cy.sorti_le AS sorti_le,
                    cy.assurance_original_filename AS assurance_filename,
                    cy.assurance_uploaded_at AS assurance_uploaded_at,
                    cy.assurance_file_path AS assurance_file_path,
                    cy.assurance_status AS assurance_status
             FROM $t_child c
             LEFT JOIN $t_parent p ON p.id = c.parent_id
             LEFT JOIN $t_cy cy ON cy.child_id = c.id AND cy.school_year_id = %d
             WHERE 1=1 $where
             ORDER BY c.nom",
            $selected_year_id
        )) : array();

        // Statut « sans repas » du jour et périodes (P1-16).
        Psc_Sans_Repas::annotate($children);
        $psc_sans_repas = Psc_Sans_Repas::periods(wp_list_pluck($children, 'id'));

        // Seules les familles actives peuvent recevoir un enfant (cf. handle_add_child()).
        $parents = array_values(array_filter(Psc_Parents::all(), function ($p) { return (int) $p->active === 1; }));
        // Lu une fois pour toute la liste : le gabarit le relisait par enfant.
        $psc_active_year_id = Psc_School_Years::active_id();
        $psc_classe_labels = Psc_School_Years::classe_options();
        $psc_msg = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        include PSC_PATH . 'templates/admin-children.php';
    }

    /**
     * Fiche "Personnes autorisées" d'un enfant — consultation seule côté
     * mairie (liste courante + historique complet). Aucune écriture :
     * seule la famille édite cette liste, cf. Psc_Frontend.
     */
    public static function page_pickup_persons() {
        if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;

        $child_id = psc_get_int('child_id');
        $child = $child_id ? $wpdb->get_row($wpdb->prepare(
            'SELECT c.*, p.nom AS parent_nom, p.email AS parent_email
             FROM ' . psc_table('children') . ' c
             LEFT JOIN ' . psc_table('parents') . ' p ON p.id = c.parent_id
             WHERE c.id = %d', $child_id
        )) : null;

        if (!$child) {
            wp_die(esc_html__('Enfant introuvable.', 'periscolaire-registration'), '', array('response' => 404));
        }

        $pickup_persons = Psc_Pickup_Persons::for_child($child_id);
        $pickup_history = Psc_Pickup_Persons::history_for_child($child_id);
        // Les parents (titulaire + éventuel second parent) figurent toujours
        // dans la liste courante, au même titre que sur "Mes enfants" et
        // l'écran SIDSCM — jamais des lignes wp_psc_pickup_persons, donc
        // absents de l'historique, cohérent avec le reste du plugin.
        $parent_row = $child->parent_id ? $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . psc_table('parents') . ' WHERE id = %d', $child->parent_id
        )) : null;
        $pickup_parent_rows = $parent_row ? Psc_Pickup_Persons::parent_entries($parent_row) : array();
        include PSC_PATH . 'templates/admin-pickup-persons.php';
    }

    public static function handle_add_parent() {
        self::guard('psc_add_parent');

        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $nom   = psc_post('nom');

        $result = Psc_Parents::create($email, $nom);
        if (is_wp_error($result)) {
            $codes = array('psc_exists' => 'exists', 'psc_bad_email' => 'invalid', 'psc_identity_busy' => 'busy');
            self::redirect('psc_parents', $codes[$result->get_error_code()] ?? 'save_failed');
        }
        self::redirect('psc_parents', 'added');
    }

    public static function handle_toggle_parent() {
        self::guard('psc_toggle_parent');
        global $wpdb;

        $id = psc_post_int('id');
        $parent = $id ? $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . psc_table('parents') . ' WHERE id = %d', $id
        )) : null;
        if (!$parent) self::redirect('psc_parents', 'not_found');
        if (Psc_Privacy::is_anonymized_parent($parent)) self::redirect('psc_parents', 'anonymized_locked');

        $updated = $wpdb->update(
            psc_table('parents'),
            array('active' => $parent->active ? 0 : 1),
            array('id' => $id),
            array('%d'),
            array('%d')
        );
        if ($updated === false) self::redirect('psc_parents', 'save_failed');
        // Sessions, lien de connexion et jetons de notification ne doivent
        // pas redevenir valides si la famille est réactivée.
        if ($parent->active) Psc_Parents::revoke_access($id);
        Psc_Audit::log('famille.desactivation', array(
            'objet_type' => 'famille', 'objet_id' => $id, 'famille_id' => $id,
            'avant' => array('active' => (int) $parent->active), 'apres' => array('active' => $parent->active ? 0 : 1),
            'meta' => array('vers' => $parent->active ? 'inactif' : 'actif'),
            'resume' => sprintf(
                /* translators: %d: identifiant de la famille */
                $parent->active ? __('Famille #%d désactivée.', 'periscolaire-registration') : __('Famille #%d réactivée.', 'periscolaire-registration'),
                $id
            ),
        ));
        self::redirect('psc_parents', $parent->active ? 'deactivated' : 'reactivated');
    }

    /**
     * Envoie manuellement un lien d'accès (première mise en service,
     * ou parent qui ne reçoit pas le message).
     */
    public static function handle_send_link() {
        self::guard('psc_send_link');

        $id = psc_post_int('id');
        $parent = Psc_Parents::get_by_id($id);
        if (!$parent) self::redirect('psc_parents', 'not_found');

        $ok = Psc_Parents::send_login_link($parent->email);
        self::redirect('psc_parents', $ok ? 'link_sent' : 'mail_failed');
    }

    public static function handle_edit_parent() {
        self::guard('psc_edit_parent');

        $id = psc_post_int('id');
        $parent = Psc_Parents::get_by_id($id, true);
        if (!$parent) self::redirect('psc_parents', 'not_found');
        if (Psc_Privacy::is_anonymized_parent($parent)) self::redirect('psc_parents', 'anonymized_locked');

        // Formats contrôlés ici et pas dans Psc_Parents::update() : la
        // même méthode écrit les coordonnées depuis l'approbation d'une
        // demande (déjà validée à la source) — la rejeter là rendrait des
        // demandes légitimes inapprovables. Facultatif : seules les valeurs
        // renseignées sont contrôlées.
        foreach (array(psc_post('code_postal'), current_user_can('psc_manage_billing') && empty($_POST['sepa_supprimer']) ? psc_post('sepa_code_postal') : '') as $psc_edit_cp) {
            if ($psc_edit_cp !== '' && !psc_valid_postcode($psc_edit_cp)) {
                self::redirect('psc_parents', 'bad_code_postal', array('edit' => $id));
            }
        }

        $can_billing = current_user_can('psc_manage_billing');
        // IBAN structurellement valide mais hors zone SEPA : le prélèvement
        // serait refusé à l'export, pour tout le lot du mois.
        $psc_edit_iban = $can_billing && empty($_POST['sepa_supprimer']) ? psc_valid_iban(wp_unslash($_POST['sepa_iban'] ?? '')) : false;
        if ($psc_edit_iban && !psc_iban_in_sepa_zone($psc_edit_iban)) {
            wp_safe_redirect(add_query_arg(array('page' => 'psc_parents', 'edit' => $id, 'psc_msg' => 'bad_iban'), admin_url('admin.php')));
            exit;
        }
        // Passage en prélèvement : seulement avec un mandat accepté par la
        // famille (IBAN, référence unique de mandat, date d'acceptation),
        // que la mairie ne peut pas créer à sa place.
        if ($can_billing && psc_post('payment_mode') === 'prelevement' && empty($_POST['sepa_supprimer'])
            && ($parent->payment_mode ?? 'autre') !== 'prelevement'
            && !self::has_sepa_mandate($parent, (bool) $psc_edit_iban)) {
            self::redirect('psc_parents', 'no_mandate', array('edit' => $id));
        }

        $data = array(
            'nom'              => psc_post('nom'),
            'adresse'          => psc_post('adresse'),
            'code_postal'      => psc_post('code_postal'),
            'ville'            => psc_post('ville'),
            'menu_emails'      => !empty($_POST['menu_emails']) ? 1 : 0,
        );
        // Le mode de paiement relève de l'habilitation « Facturation »,
        // comme les coordonnées bancaires : sans elle, la clé est absente
        // et le mode enregistré reste inchangé.
        if ($can_billing) {
            $data['payment_mode'] = psc_post('payment_mode');
        }
        $data = array_merge($data, self::bank_fields_from_request($can_billing));
        $result = Psc_Parents::update($id, $data);
        if (is_wp_error($result) || $result === false) {
            $codes = array(
                'psc_bad_country'        => 'bad_country',
                'psc_bad_iban'           => 'bad_iban',
                'psc_bad_bic'            => 'bad_bic',
                'psc_crypto_failed'      => 'crypto_failed',
                'psc_crypto_unavailable' => 'crypto_unavailable',
                'psc_identity_busy'      => 'busy',
            );
            $code = is_wp_error($result) ? $result->get_error_code() : '';
            self::redirect('psc_parents', $codes[$code] ?? 'save_failed', array('edit' => $id));
        }
        self::redirect('psc_parents', 'updated');
    }

    /**
     * Mandat SEPA complet : IBAN (enregistré, ou valide dans le formulaire),
     * référence unique de mandat et date d'acceptation par la famille.
     */
    public static function has_sepa_mandate($parent, $new_iban = false) {
        return ($new_iban || (string) ($parent->sepa_iban ?? '') !== '')
            && trim((string) ($parent->sepa_mandate_ref ?? '')) !== ''
            && !empty($parent->sepa_reglement_accepted_at);
    }

    /**
     * Champs bancaires du formulaire d'édition d'une famille (RGPD-07) :
     * rien sans l'habilitation « Facturation » ($can_billing). L'IBAN n'est
     * jamais pré-rempli : un champ vide le laisse inchangé ; la case
     * « Supprimer les coordonnées bancaires » vide IBAN, BIC, titulaire et
     * adresse SEPA et repasse le foyer hors prélèvement. Le journal
     * (famille.modification) n'en garde que l'IBAN masqué.
     *
     * @return array Champs à passer à Psc_Parents::update().
     */
    public static function bank_fields_from_request($can_billing) {
        if (!$can_billing) return array();
        if (!empty($_POST['sepa_supprimer'])) {
            return array(
                'payment_mode'     => 'autre',
                'sepa_iban'        => '',
                'sepa_bic'         => '',
                'sepa_titulaire'   => '',
                'sepa_adresse'     => '',
                'sepa_code_postal' => '',
                'sepa_ville'       => '',
            );
        }
        $fields = array(
            'sepa_titulaire'   => psc_post('sepa_titulaire'),
            'sepa_adresse'     => psc_post('sepa_adresse'),
            'sepa_code_postal' => psc_post('sepa_code_postal'),
            'sepa_ville'       => psc_post('sepa_ville'),
            'sepa_country'     => psc_post('sepa_country', 'FR'),
            'sepa_bic'         => psc_post('sepa_bic'),
        );
        $new_iban = trim(sanitize_text_field(wp_unslash($_POST['sepa_iban'] ?? '')));
        if ($new_iban !== '') $fields['sepa_iban'] = $new_iban;
        return $fields;
    }

    public static function page_parents() {
        if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        global $wpdb;
        $parents     = Psc_Parents::all();
        $awaiting_confirmation = Psc_Requests::awaiting_confirmation();
        $psc_msg     = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';
        $edit_id     = psc_get_int('edit');
        $edit_parent = $edit_id ? Psc_Parents::get_by_id($edit_id, true) : null;
        if (Psc_Privacy::is_anonymized_parent($edit_parent)) {
            $edit_parent = null;
            if ($psc_msg === '') $psc_msg = 'anonymized_locked';
        }
        $impersonation_history = $edit_parent ? $wpdb->get_results($wpdb->prepare(
            'SELECT i.*, u.display_name AS agent_name, u.user_login AS agent_login
             FROM ' . psc_table('impersonations') . " i
             LEFT JOIN {$wpdb->users} u ON u.ID = i.wp_user_id
             WHERE i.family_id = %d
             ORDER BY i.started_at DESC, i.id DESC
             LIMIT 20",
            $edit_id
        )) : array();
        include PSC_PATH . 'templates/admin-parents.php';
    }

    /** Écran intermédiaire qui explicite la portée avant toute consultation. */
    public static function page_impersonate() {
        if (!current_user_can('psc_impersonate_family')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }

        global $wpdb;
        $family_id = psc_get_int('family_id');
        $family = $family_id ? Psc_Parents::get_by_id($family_id) : null;
        $active_children = $family ? (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM " . psc_table('children') . ' c WHERE c.parent_id = %d AND ' . Psc_School_Years::inscrit_ouvert_sql('c.id'),
            $family_id
        )) : 0;
        $psc_msg = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';

        include PSC_PATH . 'templates/admin-impersonate.php';
    }

    /**
     * Consultation par la mairie d'un justificatif d'assurance scolaire.
     * Lecture seule : aucune validation/rejet n'existe pour l'instant
     * (auto-validation à l'upload, cf. Psc_Frontend_Documents::handle_parent_upload_assurance()).
     */
    public static function handle_download_assurance() {
        if (!current_user_can('psc_manage_families')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }
        $child_id = psc_get_int('child_id');
        check_admin_referer('psc_download_assurance_' . $child_id);

        $year_id = psc_get_int('school_year_id') ?: Psc_School_Years::active_id();
        $doc = $year_id ? Psc_School_Years::enrollment($child_id, $year_id) : null;
        if (!$doc || !$doc->assurance_file_path) {
            wp_die(esc_html__('Aucun document pour cette année.', 'periscolaire-registration'), '', array('response' => 404));
        }

        if (isset($_GET['revision']) && psc_get('revision') !== (string) $doc->assurance_revision) {
            wp_die(esc_html__('Ce justificatif a été remplacé. Rechargez la page de revue.', 'periscolaire-registration'), '', array('response' => 409));
        }

        global $wpdb;
        $family_id = $wpdb->get_var($wpdb->prepare('SELECT parent_id FROM ' . psc_table('children') . ' WHERE id = %d', $child_id));
        Psc_Assurances::stream($doc->assurance_file_path, $doc->assurance_original_filename, array(
            'objet_id' => $child_id, 'enfant_id' => $child_id, 'famille_id' => $family_id !== null ? (int) $family_id : null,
        ));
    }
}
