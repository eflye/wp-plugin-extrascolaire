<?php
if (!defined('ABSPATH')) exit;

/**
 * Factures : génération, envoi et téléchargement.
 */
class Psc_Admin_Invoices extends Psc_Admin_Base {

    public static function init() {
        add_action('admin_post_psc_download_general', array(__CLASS__, 'handle_download_general'));
        add_action('admin_post_psc_payment_received', array(__CLASS__, 'handle_payment_received'));
        add_action('admin_post_psc_generate_invoices', array(__CLASS__, 'handle_generate_invoices'));
        add_action('admin_post_psc_send_invoice', array(__CLASS__, 'handle_send_invoice'));
        add_action('admin_post_psc_send_all_invoices', array(__CLASS__, 'handle_send_all_invoices'));
        add_action('admin_post_psc_download_invoice', array(__CLASS__, 'handle_download_invoice'));
        add_action('admin_post_psc_delete_invoices', array(__CLASS__, 'handle_delete_invoices'));
        add_action('admin_post_psc_download_pain008', array(__CLASS__, 'handle_download_pain008'));
        add_action('admin_post_psc_download_sepa', array(__CLASS__, 'handle_download_sepa'));
    }

    public static function handle_payment_received() {
        self::guard('psc_payment_received');
        $received = psc_post('received');
        if (!in_array($received, array('0', '1'), true)) self::redirect('psc_factures', 'invalid');
        $invoice_id = absint(psc_post('invoice_id'));
        $month = Psc_Invoices::set_payment_received($invoice_id, $received === '1');
        if (is_wp_error($month)) wp_die(esc_html($month->get_error_message()), '', array('response' => 400));
        Psc_Audit::log('facture.paiement_enregistre', array(
            'objet_type' => 'facture', 'objet_id' => $invoice_id,
            'apres' => array('paiement_recu' => $received === '1'),
            'resume' => sprintf($received === '1' ? __('Facture #%d marquée payée.', 'periscolaire-registration') : __('Facture #%d marquée non payée.', 'periscolaire-registration'), $invoice_id),
        ));
        wp_safe_redirect(add_query_arg(array('page' => 'psc_factures', 'mois' => $month, 'psc_msg' => 'payment_saved'), admin_url('admin.php')));
        exit;
    }

    public static function handle_download_general() {
        self::guard('psc_download_general');
        $month = psc_post('mois');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) self::redirect('psc_factures', 'invalid');
        $rows = Psc_Invoices::get_for_month($month);
        if (!$rows) self::redirect('psc_factures', 'sepa_need_generate');
        $stream = fopen('php://temp', 'w+');
        if (!$stream) self::redirect('psc_factures', 'sepa_failed');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, array('Année', 'Mois', 'Nom', 'Moyen de paiement', 'Montant'), ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map('psc_csv_escape', array(substr($month, 0, 4), substr($month, 5, 2), $row->parent_nom,
                $row->payment_mode === 'prelevement' ? 'prélèvement' : 'chèque ou espèces', str_replace('.', ',', $row->total))), ';', '"', '');
        }
        rewind($stream);
        psc_log_download('factures', 'periscolaire/factures/' . $month . '/facturation-' . $month . '.csv');
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="facturation-' . $month . '.csv"');
        fpassthru($stream);
        fclose($stream);
        exit;
    }

    /**
     * Supprime toutes les factures d'un mois (lignes et PDF) — la mairie
     * efface un mois pour le regénérer quand elle veut, y compris un mois
     * déjà envoyé. La confirmation navigateur est le garde-fou côté UI.
     */
    public static function handle_delete_invoices() {
        self::guard('psc_delete_invoices');

        $mois = isset($_POST['mois']) ? sanitize_text_field(wp_unslash($_POST['mois'])) : '';
        $result = Psc_Invoices::delete_month($mois);
        if (is_wp_error($result)) {
            self::redirect('psc_factures', 'invalid');
        }

        Psc_Audit::log('facture.suppression', array(
            'objet_type' => 'facture',
            'meta' => array('mois' => $mois, 'supprimees' => $result['deleted'], 'conservees' => $result['kept'], 'mode' => $result['debug'] ? 'debug' : 'production'),
            'resume' => sprintf(__('Factures du mois %1$s : %2$d supprimée(s), %3$d conservée(s) (mode %4$s).', 'periscolaire-registration'), $mois, $result['deleted'], $result['kept'], $result['debug'] ? 'debug' : 'production'),
        ));

        wp_safe_redirect(add_query_arg(
            array('page' => 'psc_factures', 'mois' => $mois, 'psc_msg' => $result['kept'] > 0 ? 'deleted_partial' : 'deleted', 'psc_ok' => $result['deleted'], 'psc_ko' => $result['kept']),
            admin_url('admin.php')
        ));
        exit;
    }

    /**
     * Export .ods ou .csv des prélèvements SEPA du mois : une ligne par famille en
     * prélèvement, montant de sa facture, IBAN déchiffré, référence de
     * mandat — tout ce qu'il faut pour saisir les prélèvements dans
     * l'outil bancaire de la mairie. Le fichier est construit à la volée,
     * jamais stocké ; le téléchargement est journalisé (données bancaires).
     */
    public static function handle_download_sepa() {
        self::guard('psc_download_sepa');

        $mois = isset($_POST['mois']) ? sanitize_text_field(wp_unslash($_POST['mois'])) : '';
        if (!preg_match('/^\d{4}-\d{2}$/', $mois)) {
            self::redirect('psc_factures', 'invalid');
        }

        $rows = Psc_Invoices::sepa_rows($mois);
        if (is_wp_error($rows)) {
            // Le mois est préservé dans la redirection : retomber sur le
            // premier mois de la liste (2029-09 avec les seeds) ferait
            // croire à la mairie que c'est celui qu'elle a exporté.
            wp_safe_redirect(add_query_arg(
                array('page' => 'psc_factures', 'mois' => $mois, 'psc_msg' => $rows->get_error_code() === 'not_generated' ? 'sepa_need_generate' : 'invalid'),
                admin_url('admin.php')
            ));
            exit;
        }
        if (!$rows) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'psc_factures', 'mois' => $mois, 'psc_msg' => 'sepa_none'),
                admin_url('admin.php')
            ));
            exit;
        }

        $tmp = tempnam(get_temp_dir(), 'psc-sepa-');
        if (!$tmp) {
            self::redirect('psc_factures', 'sepa_failed');
        }
        $format = isset($_POST['format']) && $_POST['format'] === 'csv' ? 'csv' : 'ods';
        $built = $format === 'csv' ? Psc_Invoices::build_sepa_csv($tmp, $rows) : Psc_Invoices::build_sepa_ods($tmp, $rows);
        if (is_wp_error($built)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            self::redirect('psc_factures', 'sepa_failed');
        }

        // Journalisation : mêmes règles que les autres lectures du
        // répertoire privé — ce fichier contient des IBAN en clair.
        psc_log_download('prelevements', 'periscolaire/factures/' . $mois . '/prelevements-' . $mois . '.' . $format);

        $filename = 'prelevements-' . $mois . '.' . $format;
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . ($format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.oasis.opendocument.spreadsheet'));
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (string) filesize($tmp));
        readfile($tmp);
        @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        exit;
    }

    /** Téléchargement XML privé, sans envoi à la banque ni modification des factures. */
    public static function handle_download_pain008() {
        self::guard('psc_download_pain008');
        $month = psc_post('mois');
        $date = psc_post('collection_date');
        $rows = Psc_Invoices::sepa_rows($month);
        $xml = is_wp_error($rows) ? $rows : Psc_Sepa_Export::build($rows, Psc_Sepa_Export::creditor(), $month, $date);
        if (is_wp_error($xml)) {
            wp_die(nl2br(esc_html($xml->get_error_message())), esc_html__('Export pain.008 impossible', 'periscolaire-registration'), array('response' => 400, 'back_link' => true));
        }
        $filename = 'prelevements-' . $month . '-' . $date . '-pain008.xml';
        psc_log_download('prelevements', 'periscolaire/factures/' . $month . '/' . $filename);
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Content-Type: application/xml; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($xml));
        echo $xml; // XML construit par DOM et validé par XSD.
        exit;
    }

    public static function handle_generate_invoices() {
        self::guard('psc_generate_invoices');

        $mois = isset($_POST['mois']) ? sanitize_text_field(wp_unslash($_POST['mois'])) : '';
        if (!preg_match('/^\d{4}-\d{2}$/', $mois)) {
            self::redirect('psc_factures', 'invalid');
        }

        $report = Psc_Invoices::generate_month($mois);
        if (is_wp_error($report)) {
            self::redirect('psc_factures', 'invalid');
        }
        $errors = count($report['errors']);

        // Les échecs sont journalisés par identifiant de famille et code
        // d'erreur, sans nom ni montant.
        Psc_Audit::log('facture.generation', array(
            'objet_type' => 'facture',
            'resultat'   => $errors ? 'erreur' : 'succes',
            'meta'       => array(
                'mois'                 => $mois,
                'factures'             => $report['generated'],
                'inchangees'           => $report['unchanged'],
                'brouillons_supprimes' => $report['removed'],
                'envoyees_sans_calcul' => $report['kept_without_data'],
                'echecs'               => array_slice($report['errors'], 0, 50),
            ),
            'resume' => sprintf(
                /* translators: 1: nombre de factures générées ou réécrites, 2: mois (AAAA-MM), 3: nombre d'échecs. */
                __('%1$d facture(s) générée(s) pour %2$s, %3$d échec(s).', 'periscolaire-registration'),
                $report['generated'], $mois, $errors
            ),
        ));

        $nothing = !$report['generated'] && !$report['unchanged'] && !$report['removed'] && !$report['kept_without_data'] && !$errors;
        wp_safe_redirect(add_query_arg(
            array(
                'page'    => 'psc_factures',
                'mois'    => $mois,
                'psc_msg' => $nothing ? 'gen_zero' : ($errors ? 'gen_partial' : 'generated'),
                'psc_ok'  => $report['generated'],
                'psc_n'   => $report['unchanged'],
                'psc_ko'  => $errors,
                'psc_rm'  => $report['removed'],
                'psc_st'  => $report['kept_without_data'],
            ),
            admin_url('admin.php')
        ));
        exit;
    }

    public static function handle_send_invoice() {
        self::guard('psc_send_invoice');

        $invoice_id = psc_post_int('invoice_id');
        $mois       = isset($_POST['mois']) ? sanitize_text_field(wp_unslash($_POST['mois'])) : '';
        if (!$invoice_id) {
            self::redirect('psc_factures', 'invalid');
        }

        $result = Psc_Invoices::send($invoice_id, psc_post('lot'));
        $msg    = is_wp_error($result) ? $result->get_error_code() : 'sent';
        if ($msg !== 'no_file' && is_wp_error($result)) {
            $msg = 'mail_failed';
        }

        Psc_Audit::log('facture.envoi', array(
            'objet_type' => 'facture', 'objet_id' => $invoice_id,
            'resultat' => is_wp_error($result) ? 'erreur' : 'succes',
            'resume' => sprintf(__('Envoi de la facture #%d.', 'periscolaire-registration'), $invoice_id),
        ));

        wp_safe_redirect(add_query_arg(
            array('page' => 'psc_factures', 'mois' => $mois, 'psc_msg' => $msg),
            admin_url('admin.php')
        ));
        exit;
    }

    public static function handle_send_all_invoices() {
        self::guard('psc_send_all_invoices');

        $mois = isset($_POST['mois']) ? sanitize_text_field(wp_unslash($_POST['mois'])) : '';
        if (!preg_match('/^\d{4}-\d{2}$/', $mois)) {
            self::redirect('psc_factures', 'invalid');
        }

        // Un seul lot pour tout l'envoi groupé : soumettre deux fois le même
        // formulaire ne renvoie aucune facture déjà acceptée. Les envois
        // sont réservés ici puis confiés à la tâche psc_envois_lot (cf.
        // Psc_Envois::traiter_lot()) : l'écran n'attend pas le serveur
        // d'envoi, il affiche les envois en cours.
        $lot = Psc_Envois::lot(psc_post('lot'));
        $invoices = Psc_Invoices::get_for_month($mois);
        $queued = 0;
        foreach ($invoices as $inv) {
            if (!$inv->sent_at) {
                Psc_Envois::lancer('facture', (int) $inv->id, $lot, array((int) $inv->parent_id), 0);
                $queued++;
            }
        }
        // Les premiers envois partent tout de suite (un petit mois se
        // termine dans la requête) ; le reste attend la tâche planifiée.
        if ($queued > 0) {
            Psc_Envois::traiter_lot('facture', $lot, Psc_Envois::INLINE_MAX);
        }
        $bilan = Psc_Envois::bilan_lot('facture', $lot);

        // Une ligne pour tout l'envoi groupé, pas une par facture.
        Psc_Audit::log('facture.envoi', array(
            'objet_type' => 'facture',
            'meta' => array('mois' => $mois, 'lot' => true, 'mises_en_file' => $queued, 'en_cours' => $bilan[Psc_Envois::A_ENVOYER], 'echecs' => $bilan[Psc_Envois::ECHEC]),
            'resume' => sprintf(
                /* translators: 1: mois (AAAA-MM), 2: nombre de factures mises en file d'envoi. */
                _n('Envoi groupé des factures de %1$s : %2$d facture mise en file d’envoi.', 'Envoi groupé des factures de %1$s : %2$d factures mises en file d’envoi.', $queued, 'periscolaire-registration'),
                $mois, $queued
            ),
        ));

        // Bilan fidèle : « envoyées » seulement si tout est accepté ; sinon
        // le nombre d'envois encore en cours, puis les échecs.
        if ($bilan['total'] > 0 && $bilan[Psc_Envois::ACCEPTE] === $bilan['total']) {
            $msg = 'sent_all';
        } elseif ($bilan[Psc_Envois::A_ENVOYER] > 0) {
            $msg = 'sent_all_queued';
        } elseif ($bilan[Psc_Envois::ECHEC] > 0) {
            $msg = 'sent_all_partial';
        } else {
            $msg = 'sent_all';
        }
        wp_safe_redirect(add_query_arg(
            array(
                'page' => 'psc_factures', 'mois' => $mois,
                'psc_msg' => $msg,
                'psc_ok' => $bilan[Psc_Envois::ACCEPTE], 'psc_ko' => $bilan[Psc_Envois::ECHEC], 'psc_n' => $bilan[Psc_Envois::A_ENVOYER],
            ),
            admin_url('admin.php')
        ));
        exit;
    }

    public static function handle_download_invoice() {
        if (!current_user_can('psc_manage_billing')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }
        $invoice_id = psc_get_int('invoice_id');
        check_admin_referer('psc_download_invoice_' . $invoice_id);
        Psc_Invoices::download($invoice_id);
    }

    public static function page_comptes_familles() {
        if (!current_user_can('psc_manage_billing')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        $as_of = current_time('Y-m-d');
        $accounts = Psc_Invoices::family_accounts(substr($as_of, 0, 7));
        include PSC_PATH . 'templates/admin-comptes-familles.php';
    }

    public static function page_factures() {
        if (!current_user_can('psc_manage_billing')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));

        $all_months    = Psc_Invoices::months_with_data();
        $selected_mois = isset($_GET['mois']) ? sanitize_text_field(wp_unslash($_GET['mois'])) : '';
        if (!$selected_mois && !empty($all_months)) {
            $selected_mois = $all_months[0];
        }
        $invoices = $selected_mois ? Psc_Invoices::get_for_month($selected_mois) : array();
        $invoice_bilans = Psc_Envois::bilans('facture', wp_list_pluck((array) $invoices, 'id'));
        $psc_ok = isset($_GET['psc_ok']) ? absint($_GET['psc_ok']) : 0;
        $psc_ko = isset($_GET['psc_ko']) ? absint($_GET['psc_ko']) : 0;
        $psc_n  = isset($_GET['psc_n']) ? absint($_GET['psc_n']) : 0;
        $psc_rm = isset($_GET['psc_rm']) ? absint($_GET['psc_rm']) : 0;
        $psc_st = isset($_GET['psc_st']) ? absint($_GET['psc_st']) : 0;
        $psc_msg  = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';

        include PSC_PATH . 'templates/admin-factures.php';
    }
}
