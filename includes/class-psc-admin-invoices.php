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
        add_action('admin_post_psc_download_invoice_version', array(__CLASS__, 'handle_download_invoice_version'));
        add_action('admin_post_psc_delete_invoices', array(__CLASS__, 'handle_delete_invoices'));
        add_action('admin_post_psc_download_pain008', array(__CLASS__, 'handle_download_pain008'));
        add_action('admin_post_psc_download_sepa', array(__CLASS__, 'handle_download_sepa'));
    }

    /**
     * Retour à l'écran Factures sur le mois traité : retomber sur le
     * premier mois de la liste ferait croire à la mairie que le message
     * porte sur celui-là.
     *
     * @param string $mois Mois validé, ou '' s'il est invalide.
     */
    private static function back_to_month($mois, $msg, array $extra = array()) {
        self::redirect('psc_factures', $msg, $mois !== '' ? array_merge(array('mois' => $mois), $extra) : $extra);
    }

    /** Mois posté, validé (AAAA-MM), ou ''. */
    private static function posted_month() {
        $mois = psc_valid_month(psc_post('mois'));
        return $mois === false ? '' : $mois;
    }

    public static function handle_payment_received() {
        self::guard('psc_payment_received');
        $mois = self::posted_month();
        $received = psc_post('received');
        if (!in_array($received, array('0', '1'), true)) self::back_to_month($mois, 'invalid');
        $invoice_id = absint(psc_post('invoice_id'));
        $month = Psc_Invoices::set_payment_received($invoice_id, $received === '1');
        if (is_wp_error($month)) {
            self::back_to_month($mois, $month->get_error_code() === 'invalid' ? 'payment_invalid' : 'payment_failed');
        }
        Psc_Audit::log('facture.paiement_enregistre', array(
            'objet_type' => 'facture', 'objet_id' => $invoice_id,
            'apres' => array('paiement_recu' => $received === '1'),
            'resume' => sprintf($received === '1' ? __('Facture #%d marquée payée.', 'periscolaire-registration') : __('Facture #%d marquée non payée.', 'periscolaire-registration'), $invoice_id),
        ));
        self::back_to_month((string) $month, 'payment_saved');
    }

    public static function handle_download_general() {
        self::guard('psc_download_general');
        $month = self::posted_month();
        if ($month === '') self::back_to_month('', 'invalid');
        $rows = Psc_Invoices::get_for_month($month);
        if (!$rows) self::back_to_month($month, 'general_none');
        $stream = fopen('php://temp', 'w+');
        if (!$stream) self::back_to_month($month, 'general_failed');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, array(
            __('Année', 'periscolaire-registration'),
            __('Mois', 'periscolaire-registration'),
            __('N° facture', 'periscolaire-registration'),
            __('Nom', 'periscolaire-registration'),
            __('Moyen de paiement', 'periscolaire-registration'),
            __('Montant', 'periscolaire-registration'),
        ), ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map('psc_csv_escape', array(
                substr($month, 0, 4), substr($month, 5, 2),
                Psc_Invoices::number((int) $row->id, $month, (int) ($row->version ?? 1)),
                $row->parent_nom,
                $row->mode_paiement === 'prelevement' ? __('prélèvement', 'periscolaire-registration') : __('chèque ou espèces', 'periscolaire-registration'),
                str_replace('.', ',', $row->total),
            )), ';', '"', '');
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

        $mois = self::posted_month();
        $result = $mois === '' ? new WP_Error('invalid_month', '') : Psc_Invoices::delete_month($mois);
        if (is_wp_error($result)) {
            self::back_to_month($mois, 'invalid');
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

        $mois = self::posted_month();
        if ($mois === '') {
            self::back_to_month('', 'invalid');
        }

        $rows = Psc_Invoices::sepa_rows($mois);
        if (is_wp_error($rows)) {
            self::back_to_month($mois, $rows->get_error_code() === 'not_generated' ? 'sepa_need_generate' : 'invalid');
        }
        if (!$rows) {
            self::back_to_month($mois, 'sepa_none');
        }

        $format = isset($_POST['format']) && $_POST['format'] === 'csv' ? 'csv' : 'ods';
        $tmp = psc_private_temp_file('psc-sepa-', '.' . $format);
        if (!$tmp) {
            self::back_to_month($mois, 'sepa_failed');
        }
        $built = $format === 'csv' ? Psc_Invoices::build_sepa_csv($tmp, $rows) : Psc_Invoices::build_sepa_ods($tmp, $rows);
        if (is_wp_error($built)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            self::back_to_month($mois, 'sepa_failed');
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

    /**
     * Téléchargement XML privé, sans envoi à la banque ni modification du
     * montant des factures : seule la date d'export des factures transmises
     * est notée (l'état des comptes les compte alors payées). Les erreurs
     * bloquantes reviennent sur l'écran Factures, au
     * mois exporté : leur liste est confiée un court instant à un
     * transitoire propre à l'utilisateur (références de facture et de
     * réglage seulement, aucune donnée bancaire).
     */
    public static function handle_download_pain008() {
        self::guard('psc_download_pain008');
        $month = self::posted_month();
        if ($month === '') self::back_to_month('', 'invalid');
        $date = psc_post('collection_date');
        $rows = Psc_Invoices::sepa_rows($month);
        if (is_wp_error($rows)) {
            self::back_to_month($month, $rows->get_error_code() === 'not_generated' ? 'sepa_need_generate' : 'invalid');
        }
        $xml = Psc_Sepa_Export::build($rows, Psc_Sepa_Export::creditor(), $month, $date);
        if (is_wp_error($xml)) {
            set_transient(self::pain008_errors_key(), $xml->get_error_message(), 10 * MINUTE_IN_SECONDS);
            self::back_to_month($month, 'pain008_invalid');
        }
        $filename = 'prelevements-' . $month . '-' . $date . '-pain008.xml';
        $exported = array();
        foreach ($rows as $row) {
            if ((float) $row['montant'] > 0) $exported[] = (int) $row['invoice_id'];
        }
        Psc_Invoices::mark_sepa_exported($exported);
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

    private static function pain008_errors_key() {
        return 'psc_pain008_errors_' . get_current_user_id();
    }

    /** Erreurs du dernier export pain.008 refusé, lues une seule fois. */
    public static function take_pain008_errors() {
        $errors = get_transient(self::pain008_errors_key());
        delete_transient(self::pain008_errors_key());
        return is_string($errors) ? $errors : '';
    }

    public static function handle_generate_invoices() {
        self::guard('psc_generate_invoices');

        $mois = self::posted_month();
        $report = $mois === '' ? new WP_Error('invalid_month', '') : Psc_Invoices::generate_month($mois);
        if (is_wp_error($report)) {
            self::back_to_month($mois, 'invalid');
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
                'rectifiees_a_zero'    => $report['zeroed'],
                'echecs'               => array_slice($report['errors'], 0, 50),
            ),
            'resume' => sprintf(
                /* translators: 1: nombre de factures générées ou réécrites, 2: mois (AAAA-MM), 3: nombre d'échecs. */
                __('%1$d facture(s) générée(s) pour %2$s, %3$d échec(s).', 'periscolaire-registration'),
                $report['generated'], $mois, $errors
            ),
        ));

        $nothing = !$report['generated'] && !$report['unchanged'] && !$report['removed'] && !$report['zeroed'] && !$errors;
        self::back_to_month($mois, $nothing ? 'gen_zero' : ($errors ? 'gen_partial' : 'generated'), array(
            'psc_ok' => $report['generated'],
            'psc_n'  => $report['unchanged'],
            'psc_ko' => $errors,
            'psc_rm' => $report['removed'],
            'psc_st' => $report['zeroed'],
        ));
    }

    public static function handle_send_invoice() {
        self::guard('psc_send_invoice');

        $invoice_id = psc_post_int('invoice_id');
        $mois       = self::posted_month();
        if (!$invoice_id) {
            self::back_to_month($mois, 'invalid');
        }

        $result = Psc_Invoices::send($invoice_id, psc_post('lot'));
        $msg    = is_wp_error($result) ? $result->get_error_code() : 'sent';
        if (!in_array($msg, array('sent', 'no_file', 'family_inactive'), true)) {
            $msg = 'mail_failed';
        }

        Psc_Audit::log('facture.envoi', array(
            'objet_type' => 'facture', 'objet_id' => $invoice_id,
            'resultat' => is_wp_error($result) ? 'erreur' : 'succes',
            'resume' => sprintf(__('Envoi de la facture #%d.', 'periscolaire-registration'), $invoice_id),
        ));

        self::back_to_month($mois, $msg);
    }

    public static function handle_send_all_invoices() {
        self::guard('psc_send_all_invoices');

        $mois = self::posted_month();
        if ($mois === '') {
            self::back_to_month('', 'invalid');
        }

        // Un seul lot pour tout l'envoi groupé : soumettre deux fois le même
        // formulaire ne renvoie aucune facture déjà acceptée. Les envois
        // sont réservés ici puis confiés à la tâche psc_envois_lot (cf.
        // Psc_Envois::traiter_lot()) : l'écran n'attend pas le serveur
        // d'envoi, il affiche les envois en cours. Les familles désactivées
        // ne reçoivent pas d'e-mail.
        $lot = Psc_Envois::lot(psc_post('lot'));
        $invoices = Psc_Invoices::get_for_month($mois);
        $queued = 0;
        $skipped = 0;
        foreach ($invoices as $inv) {
            if ($inv->sent_at) continue;
            if (empty($inv->parent_active)) {
                $skipped++;
                continue;
            }
            Psc_Envois::lancer('facture', (int) $inv->id, $lot, array((int) $inv->parent_id), 0);
            $queued++;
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
            'meta' => array('mois' => $mois, 'lot' => true, 'mises_en_file' => $queued, 'familles_desactivees' => $skipped, 'en_cours' => $bilan[Psc_Envois::A_ENVOYER], 'echecs' => $bilan[Psc_Envois::ECHEC]),
            'resume' => sprintf(
                /* translators: 1: mois (AAAA-MM), 2: nombre de factures mises en file d'envoi. */
                _n('Envoi groupé des factures de %1$s : %2$d facture mise en file d’envoi.', 'Envoi groupé des factures de %1$s : %2$d factures mises en file d’envoi.', $queued, 'periscolaire-registration'),
                $mois, $queued
            ),
        ));

        // Bilan fidèle : « envoyées » seulement si tout est accepté ; sinon
        // le nombre d'envois encore en cours, puis les échecs.
        if ($queued === 0 && $skipped > 0) {
            $msg = 'sent_none_inactive';
        } elseif ($bilan['total'] > 0 && $bilan[Psc_Envois::ACCEPTE] === $bilan['total']) {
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
                'psc_off' => $skipped,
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

    /** Version archivée d'une facture rectifiée, telle que la famille l'a reçue. */
    public static function handle_download_invoice_version() {
        if (!current_user_can('psc_manage_billing')) {
            wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403));
        }
        $version_id = psc_get_int('version_id');
        check_admin_referer('psc_download_invoice_version_' . $version_id);
        Psc_Invoices::download_version($version_id);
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
        $psc_off = isset($_GET['psc_off']) ? absint($_GET['psc_off']) : 0;
        $psc_msg  = isset($_GET['psc_msg']) ? sanitize_key(wp_unslash($_GET['psc_msg'])) : '';

        // Sans ICS, les familles qui activent le prélèvement ne reçoivent
        // aucun mandat et l'export pain.008 est refusé : le dire ici.
        $psc_ics_missing = false;
        if (get_option('psc_billing_org_ics', '') === '') {
            global $wpdb;
            $psc_ics_missing = (bool) $wpdb->get_var(
                'SELECT 1 FROM ' . psc_table('parents') . " WHERE active = 1 AND payment_mode = 'prelevement' LIMIT 1"
            );
        }

        include PSC_PATH . 'templates/admin-factures.php';
    }
}
