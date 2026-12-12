<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap psc-admin">
<h1><?php esc_html_e('Factures', 'periscolaire-registration'); ?></h1>

<?php
$psc_notices = array(
    'payment_saved' => array('updated', __('Statut du paiement enregistré.', 'periscolaire-registration')),
    'gen_zero'    => array('warning', __('Aucune déclaration à facturer pour ce mois.', 'periscolaire-registration')),
    'deleted'     => array('updated', sprintf(__('Factures du mois supprimées (fichiers inclus) : %d.', 'periscolaire-registration'), $psc_ok)),
    'deleted_partial' => array('warning', sprintf(__('%1$d facture(s) non envoyée(s) supprimée(s). %2$d facture(s) conservée(s) : une facture déjà envoyée à une famille ne peut pas être supprimée.', 'periscolaire-registration'), $psc_ok, $psc_ko)),
    'sepa_need_generate' => array('warning', __('Générez d\'abord les factures du mois : l\'export des prélèvements reprend leur montant.', 'periscolaire-registration')),
    'sepa_none'   => array('warning', __('Aucune famille en prélèvement (avec facture) pour ce mois.', 'periscolaire-registration')),
    'sepa_failed' => array('error', __('Création du fichier d\'export impossible.', 'periscolaire-registration')),
    'sent'        => array('updated', __('Facture envoyée par e-mail.', 'periscolaire-registration')),
    'sent_all'    => array('updated', sprintf(__('Toutes les factures ont été envoyées (%d).', 'periscolaire-registration'), $psc_ok)),
    'sent_all_partial' => array('error', sprintf(__('%1$d facture(s) envoyée(s), %2$d échec(s). Les factures en échec restent « non envoyées » : relancez l’envoi pour elles seules.', 'periscolaire-registration'), $psc_ok, $psc_ko)),
    'mail_failed' => array('error', __("L'envoi du mail a échoué. Vérifiez la configuration e-mail.", 'periscolaire-registration')),
    'no_file'     => array('error', __('Fichier PDF introuvable. Regénérez la facture.', 'periscolaire-registration')),
    'family_inactive' => array('error', __('Famille désactivée : la facture n’est pas envoyée par e-mail. Téléchargez-la pour la lui remettre.', 'periscolaire-registration')),
    'sent_none_inactive' => array('warning', __('Aucune facture envoyée : les factures restantes sont celles de familles désactivées, qui ne reçoivent pas d’e-mail. Téléchargez-les pour les leur remettre.', 'periscolaire-registration')),
    'invalid'     => array('error', __('Paramètre invalide.', 'periscolaire-registration')),
    'general_none'   => array('warning', __('Aucune facture générée pour ce mois : l’export général liste les factures du mois.', 'periscolaire-registration')),
    'general_failed' => array('error', __('Création du fichier d\'export impossible.', 'periscolaire-registration')),
    'payment_invalid' => array('error', __('Seules les factures chèque ou espèces peuvent être pointées.', 'periscolaire-registration')),
    'payment_failed'  => array('error', __('Enregistrement du paiement impossible.', 'periscolaire-registration')),
);
psc_admin_notice_map($psc_notices, $psc_msg);
if (!empty($psc_off) && in_array($psc_msg, array('sent_all', 'sent_all_partial', 'sent_all_queued'), true)) {
    psc_admin_notice(sprintf(
        /* translators: %d: nombre de factures de familles désactivées, non envoyées. */
        _n('%d facture d’une famille désactivée n’a pas été envoyée : téléchargez-la pour la lui remettre.', '%d factures de familles désactivées n’ont pas été envoyées : téléchargez-les pour les leur remettre.', $psc_off, 'periscolaire-registration'),
        $psc_off
    ), 'warning', true, 'sent-all-inactive');
}
if (!empty($psc_ics_missing)): ?>
<div class="notice notice-warning" data-testid="notice-ics-missing"><p>
<?php esc_html_e('Des familles sont en prélèvement mais l’identifiant créancier SEPA (ICS) n’est pas renseigné : leurs mandats ne sont pas générés et l’export pain.008 est impossible.', 'periscolaire-registration'); ?>
<a href="<?php echo esc_url(admin_url('admin.php?page=psc_settings#psc-org-ics')); ?>"><?php esc_html_e('Renseigner l’ICS', 'periscolaire-registration'); ?></a>
</p></div>
<?php endif;
if ($psc_msg === 'pain008_invalid'):
    $psc_pain008_errors = Psc_Admin_Invoices::take_pain008_errors();
?>
<div class="notice notice-error is-dismissible" role="alert" data-testid="notice-pain008-invalid">
<p><strong><?php esc_html_e('Export pain.008 impossible : aucun fichier n’a été produit. Corrigez les points suivants puis relancez l’export.', 'periscolaire-registration'); ?></strong></p>
<?php if ($psc_pain008_errors !== ''): ?>
<ul>
<?php foreach (explode("\n", $psc_pain008_errors) as $psc_pain008_error): ?>
    <li><?php echo esc_html($psc_pain008_error); ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<?php endif;
if ($psc_msg === 'generated' || $psc_msg === 'gen_partial') {
    $psc_gen_lines = array(sprintf(
        /* translators: 1: factures créées ou réécrites, 2: factures inchangées. */
        __('Génération terminée : %1$d facture(s) créée(s) ou mise(s) à jour, %2$d inchangée(s).', 'periscolaire-registration'),
        $psc_ok, $psc_n
    ));
    if ($psc_rm > 0) {
        /* translators: %d: nombre de brouillons supprimés. */
        $psc_gen_lines[] = sprintf(__('%d facture(s) non envoyée(s) supprimée(s) : la famille n’a plus aucune déclaration ce mois-ci.', 'periscolaire-registration'), $psc_rm);
    }
    psc_admin_notice(implode(' ', $psc_gen_lines), 'updated', true, 'generation');
    if ($psc_st > 0) {
        psc_admin_notice(sprintf(
            /* translators: %d: nombre de factures déjà envoyées rectifiées à 0 €. */
            __('%d facture(s) déjà envoyée(s) n’ont plus aucune déclaration ce mois-ci : la version reçue par la famille est archivée et une version rectifiée à 0 € est à envoyer. Vérifiez le planning de ces familles avant l’envoi.', 'periscolaire-registration'),
            $psc_st
        ), 'warning', true, 'generation-sans-declaration');
    }
    if ($psc_ko > 0) {
        psc_admin_notice(sprintf(
            /* translators: %d: nombre de familles dont la facture n'a pas pu être générée. */
            __('%d facture(s) n’ont pas pu être générées ou rectifiées. Le détail (famille et cause) est dans le journal d’audit, à l’action « facture.generation ». Relancez la génération après correction.', 'periscolaire-registration'),
            $psc_ko
        ), 'error', true, 'generation-echecs');
    }
}
if ($psc_msg === 'sent_all_queued'):
    // Envoi groupé confié à la tâche psc_envois_lot : bilan provisoire,
    // annoncé aux technologies d'assistance (role="status").
?>
<div class="notice notice-info is-dismissible" role="status" aria-live="polite" data-testid="notice-sent-all-queued"><p>
<?php
echo esc_html(sprintf(
    /* translators: %d: nombre de factures dont l'envoi est en cours. */
    _n('%d envoi de facture en cours.', '%d envois de factures en cours.', $psc_n, 'periscolaire-registration'),
    $psc_n
));
if ($psc_ok > 0) {
    echo ' ' . esc_html(sprintf(
        /* translators: %d: nombre de factures déjà acceptées par le serveur d'envoi. */
        _n('%d déjà envoyée.', '%d déjà envoyées.', $psc_ok, 'periscolaire-registration'),
        $psc_ok
    ));
}
if ($psc_ko > 0) {
    echo ' ' . esc_html(sprintf(
        /* translators: %d: nombre d'envois en échec. */
        _n('%d échec.', '%d échecs.', $psc_ko, 'periscolaire-registration'),
        $psc_ko
    ));
}
echo ' ' . esc_html__('Les envois se poursuivent en arrière-plan : rechargez la page dans quelques minutes pour voir l’état de chaque facture.', 'periscolaire-registration');
?>
</p></div>
<?php endif; ?>

<?php if (empty($all_months)): ?>
<p><?php esc_html_e('Aucune année scolaire ni aucune facture enregistrée. Créez une année scolaire pour pouvoir facturer ses mois.', 'periscolaire-registration'); ?></p>
<?php else: ?>

<!-- Sélection du mois + génération -->
<div class="psc-factures-toolbar">
    <form method="get" style="display:inline-flex;align-items:center;gap:10px;">
        <input type="hidden" name="page" value="psc_factures">
        <label><strong><?php esc_html_e('Mois :', 'periscolaire-registration'); ?></strong>
            <select name="mois" onchange="this.form.submit()">
            <?php foreach ($all_months as $m): ?>
                <option value="<?php echo esc_attr($m); ?>" <?php selected($selected_mois, $m); ?>>
                    <?php echo esc_html(Psc_Invoices::month_label($m)); ?>
                </option>
            <?php endforeach; ?>
            </select>
        </label>
    </form>

    <?php if ($selected_mois): ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
        <input type="hidden" name="action" value="psc_generate_invoices">
        <input type="hidden" name="mois" value="<?php echo esc_attr($selected_mois); ?>">
        <?php wp_nonce_field('psc_generate_invoices'); ?>
        <button type="submit" class="button button-primary"
                onclick="return confirm('<?php echo esc_js(sprintf(
                    /* translators: %s: mois facturé, ex. « Octobre 2026 ». */
                    __('Générer ou régénérer les factures de %s ? Les factures non envoyées sont recalculées. Une facture envoyée dont le calcul n’a pas changé n’est pas touchée ; si son calcul a changé, la version reçue par la famille est archivée et une version rectifiée est à renvoyer.', 'periscolaire-registration'),
                    Psc_Invoices::month_label($selected_mois)
                )); ?>');">
            &#8635; <?php esc_html_e('Générer / Regénérer les factures de', 'periscolaire-registration'); ?> <?php echo esc_html(Psc_Invoices::month_label($selected_mois)); ?>
        </button>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
        <input type="hidden" name="action" value="psc_delete_invoices">
        <input type="hidden" name="mois" value="<?php echo esc_attr($selected_mois); ?>">
        <?php wp_nonce_field('psc_delete_invoices'); ?>
        <button type="submit" class="button"
                onclick="return confirm('<?php echo esc_js(Psc_Invoices::debug_delete_enabled()
                    ? sprintf(__('MODE DEBUG : supprimer TOUTES les factures de %s, y compris celles déjà envoyées, avec leurs PDF et leurs versions archivées ? Action irréversible.', 'periscolaire-registration'), Psc_Invoices::month_label($selected_mois))
                    : sprintf(__('Supprimer les factures non envoyées de %s ? Les factures déjà envoyées aux familles sont conservées. Action irréversible.', 'periscolaire-registration'), Psc_Invoices::month_label($selected_mois))); ?>');">
            &#10005; <?php echo Psc_Invoices::debug_delete_enabled() ? esc_html__('Supprimer les factures du mois (mode debug)', 'periscolaire-registration') : esc_html__('Supprimer les factures non envoyées du mois', 'periscolaire-registration'); ?>
        </button>
    </form>
    <?php endif; ?>
</div>

<section class="postbox" style="padding:16px;margin-top:20px;" aria-labelledby="psc-exports-title">
<h2 id="psc-exports-title" style="margin-top:0;"><?php esc_html_e('Exports par mois', 'periscolaire-registration'); ?></h2>
<form method="get" style="margin-bottom:16px;">
    <input type="hidden" name="page" value="psc_factures">
    <label for="psc-export-month"><strong><?php esc_html_e('Mois à exporter', 'periscolaire-registration'); ?></strong></label>
    <select id="psc-export-month" name="mois" onchange="this.form.submit()">
        <?php foreach ($all_months as $m): ?>
        <option value="<?php echo esc_attr($m); ?>" <?php selected($selected_mois, $m); ?>><?php echo esc_html(Psc_Invoices::month_label($m)); ?></option>
        <?php endforeach; ?>
    </select>
    <button class="button"><?php esc_html_e('Choisir', 'periscolaire-registration'); ?></button>
</form>
<div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
<?php foreach (array('csv', 'ods', 'general') as $format): $action = $format === 'general' ? 'psc_download_general' : 'psc_download_sepa'; ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">
    <input type="hidden" name="format" value="<?php echo esc_attr($format); ?>">
    <input type="hidden" name="mois" value="<?php echo esc_attr($selected_mois); ?>">
    <?php wp_nonce_field($action); ?>
    <button class="button button-secondary"><?php echo esc_html($format === 'general' ? __('Export général (.csv)', 'periscolaire-registration') : sprintf(__('Export prélèvements (SEPA, .%s)', 'periscolaire-registration'), $format)); ?></button>
</form>
<?php endforeach; ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
    <input type="hidden" name="action" value="psc_download_pain008">
    <input type="hidden" name="mois" value="<?php echo esc_attr($selected_mois); ?>">
    <?php wp_nonce_field('psc_download_pain008'); ?>
    <label for="psc-collection-date"><?php esc_html_e('Date de prélèvement :', 'periscolaire-registration'); ?></label>
    <input id="psc-collection-date" type="date" name="collection_date" required min="<?php echo esc_attr((new DateTimeImmutable('tomorrow', wp_timezone()))->format('Y-m-d')); ?>">
    <button class="button button-secondary"><?php esc_html_e('Export fichier pain.008', 'periscolaire-registration'); ?></button>
</form>
</div>
<p class="description"><?php esc_html_e('Pour le fichier pain.008, choisissez la date convenue avec votre banque. Le téléchargement ne transmet aucun ordre à la banque.', 'periscolaire-registration'); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=psc_settings#psc-org-ics')); ?>"><?php esc_html_e('Configurer le compte créancier', 'periscolaire-registration'); ?></a></p>
</section>

<?php if ($selected_mois && !empty($invoices)): ?>

<p style="margin-top:16px;">
    <?php echo count($invoices); ?> <?php esc_html_e('facture(s) — mois de', 'periscolaire-registration'); ?> <?php echo esc_html(Psc_Invoices::month_label($selected_mois)); ?>
    &nbsp;|&nbsp;
    <?php $unsent = array_filter($invoices, fn($i) => !$i->sent_at && !empty($i->parent_active)); ?>
    <?php $psc_unsent_inactive = count(array_filter($invoices, fn($i) => !$i->sent_at && empty($i->parent_active))); ?>
    <?php if (!empty($unsent)): ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
        <input type="hidden" name="action" value="psc_send_all_invoices">
        <input type="hidden" name="mois" value="<?php echo esc_attr($selected_mois); ?>">
        <input type="hidden" name="lot" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
        <?php wp_nonce_field('psc_send_all_invoices'); ?>
        <button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js(__('Envoyer les', 'periscolaire-registration')); ?> <?php echo count($unsent); ?> <?php echo esc_js(__('facture(s) non encore envoyées ?', 'periscolaire-registration')); ?>');">
            &#9993; <?php esc_html_e('Envoyer toutes les factures non envoyées (', 'periscolaire-registration'); ?><?php echo count($unsent); ?>)
        </button>
    </form>
    <?php elseif (!$psc_unsent_inactive): ?>
    <em><?php esc_html_e('Toutes les factures de ce mois ont été envoyées.', 'periscolaire-registration'); ?></em>
    <?php endif; ?>
    <?php if ($psc_unsent_inactive): ?>
    <em data-testid="factures-familles-desactivees"><?php echo esc_html(sprintf(
        /* translators: %d: nombre de factures non envoyées de familles désactivées. */
        _n('%d facture non envoyée d’une famille désactivée : elle n’est pas envoyée par e-mail.', '%d factures non envoyées de familles désactivées : elles ne sont pas envoyées par e-mail.', $psc_unsent_inactive, 'periscolaire-registration'),
        $psc_unsent_inactive
    )); ?></em>
    <?php endif; ?>
</p>

<table class="widefat striped psc-recap">
<caption class="screen-reader-text"><?php esc_html_e('Factures du mois sélectionné, par famille', 'periscolaire-registration'); ?></caption>
<thead>
<tr>
    <th scope="col"><?php esc_html_e('N° facture', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Famille', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Email', 'periscolaire-registration'); ?></th>
    <th scope="col" style="text-align:right"><?php esc_html_e('Total', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Générée le', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Envoyée le', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Paiement', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Actions', 'periscolaire-registration'); ?></th>
</tr>
</thead>
<tbody>
<?php foreach ($invoices as $inv): ?>
<tr>
    <td><?php echo esc_html(Psc_Invoices::number((int) $inv->id, $inv->mois, (int) ($inv->version ?? 1))); ?></td>
    <td><?php echo esc_html($inv->parent_nom ?: '—'); ?></td>
    <td><?php echo esc_html($inv->parent_email); ?></td>
    <td style="text-align:right"><strong><?php echo esc_html(number_format((float) $inv->total, 2, ',', ' ')); ?> €</strong></td>
    <td><?php echo esc_html(date_i18n('d/m/Y H:i', strtotime($inv->created_at))); ?></td>
    <td>
        <?php if ($inv->sent_at): ?>
            <span style="color:#46b450">✔ <?php echo esc_html(date_i18n('d/m/Y H:i', strtotime($inv->sent_at))); ?></span>
        <?php else: ?>
            <span style="color:#666"><?php esc_html_e('Non envoyée', 'periscolaire-registration'); ?></span>
        <?php endif; ?>
        <?php $inv_bilan = $invoice_bilans[(int) $inv->id] ?? null; ?>
        <?php if ($inv_bilan && $inv_bilan[Psc_Envois::ECHEC] > 0): ?>
            <br><span style="color:#B32D2E" data-testid="facture-echec-<?php echo esc_attr($inv->id); ?>"><?php esc_html_e('Échec du dernier envoi', 'periscolaire-registration'); ?></span>
        <?php elseif (!$inv->sent_at && $inv_bilan && $inv_bilan[Psc_Envois::A_ENVOYER] > 0): ?>
            <br><span data-testid="facture-en-cours-<?php echo esc_attr($inv->id); ?>"><?php esc_html_e('Envoi en cours', 'periscolaire-registration'); ?></span>
        <?php endif; ?>
        <?php if ((int) ($inv->version ?? 1) > 1): ?>
            <br><span style="color:#9E4A4A">
                <?php printf(esc_html__('Rectifiée — version %d', 'periscolaire-registration'), (int) $inv->version); ?>
            </span>
            <br><small><?php esc_html_e('Le calcul a changé après l’envoi : les versions précédentes sont archivées telles que la famille les a reçues.', 'periscolaire-registration'); ?></small>
            <?php foreach (Psc_Invoices::versions_for_invoice((int) $inv->id) as $psc_ver): ?>
                <?php if (empty($psc_ver->pdf_path)) continue; ?>
                <br><a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=psc_download_invoice_version&version_id=' . (int) $psc_ver->id), 'psc_download_invoice_version_' . (int) $psc_ver->id)); ?>" data-testid="facture-version-<?php echo esc_attr($psc_ver->id); ?>">
                    <?php echo esc_html(sprintf(
                        /* translators: 1: numéro de la version archivée, 2: date d'envoi ou « non envoyée ». */
                        __('Version %1$s (%2$s)', 'periscolaire-registration'),
                        Psc_Invoices::number((int) $inv->id, $inv->mois, (int) $psc_ver->version),
                        $psc_ver->sent_at ? sprintf(__('envoyée le %s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($psc_ver->sent_at))) : __('non envoyée', 'periscolaire-registration')
                    )); ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </td>
    <td data-testid="facture-paiement-<?php echo esc_attr($inv->id); ?>">
        <?php $psc_pay = Psc_Invoices::payment_status($inv); ?>
        <?php if ($inv->mode_paiement === 'autre'): ?>
        <strong><?php echo $inv->payment_received_at ? esc_html__('Reçu', 'periscolaire-registration') : esc_html__('Non reçu', 'periscolaire-registration'); ?></strong><br>
        <small><?php esc_html_e('Chèque ou espèces', 'periscolaire-registration'); ?><?php if ($inv->payment_received_at) echo ' — ' . esc_html(date_i18n('d/m/Y', strtotime($inv->payment_received_at))); ?></small>
        <?php if ($psc_pay['ecart'] !== 0 && $psc_pay['received'] !== null): ?>
        <br><span style="color:#9E4A4A" data-testid="facture-ecart-<?php echo esc_attr($inv->id); ?>"><?php echo esc_html(sprintf(
            $psc_pay['ecart'] > 0
                /* translators: 1: montant pointé reçu, 2: reste dû après rectification. */
                ? __('%1$s € reçus avant rectification : reste dû %2$s €.', 'periscolaire-registration')
                /* translators: 1: montant pointé reçu, 2: trop-perçu après rectification. */
                : __('%1$s € reçus avant rectification : trop-perçu de %2$s €.', 'periscolaire-registration'),
            number_format($psc_pay['received'] / 100, 2, ',', ' '),
            number_format(abs($psc_pay['ecart']) / 100, 2, ',', ' ')
        )); ?></span>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="psc_payment_received">
            <input type="hidden" name="invoice_id" value="<?php echo esc_attr($inv->id); ?>">
            <input type="hidden" name="mois" value="<?php echo esc_attr($selected_mois); ?>">
            <input type="hidden" name="received" value="<?php echo $inv->payment_received_at ? '0' : '1'; ?>">
            <?php wp_nonce_field('psc_payment_received'); ?>
            <button class="button button-small"><?php echo $inv->payment_received_at ? esc_html__('Marquer non reçu', 'periscolaire-registration') : esc_html__('Marquer reçu', 'periscolaire-registration'); ?></button>
        </form>
        <?php if ($psc_pay['ecart'] > 0 && $psc_pay['received'] !== null): ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="psc_payment_received">
            <input type="hidden" name="invoice_id" value="<?php echo esc_attr($inv->id); ?>">
            <input type="hidden" name="mois" value="<?php echo esc_attr($selected_mois); ?>">
            <input type="hidden" name="received" value="1">
            <?php wp_nonce_field('psc_payment_received'); ?>
            <button class="button button-small"><?php esc_html_e('Marquer le nouveau total reçu', 'periscolaire-registration'); ?></button>
        </form>
        <?php endif; ?>
        <?php else: ?>
        <?php esc_html_e('Prélèvement', 'periscolaire-registration'); ?><br>
        <small><?php echo $inv->sepa_exported_at
            /* translators: %s: date de l'export pain.008 (jj/mm/aaaa). */
            ? esc_html(sprintf(__('Transmis à la banque le %s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($inv->sepa_exported_at))))
            : esc_html__('Pas encore transmis à la banque', 'periscolaire-registration'); ?></small>
        <?php endif; ?>
    </td>
    <td style="white-space:nowrap">
        <!-- Télécharger -->
        <a class="button button-small"
           href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=psc_download_invoice&invoice_id=' . $inv->id), 'psc_download_invoice_' . $inv->id)); ?>">
            &#8659; <?php esc_html_e('Télécharger', 'periscolaire-registration'); ?>
        </a>
        &nbsp;
        <?php if (empty($inv->parent_active)): ?>
        <span data-testid="facture-famille-desactivee-<?php echo esc_attr($inv->id); ?>"><?php esc_html_e('Famille désactivée : pas d’envoi par e-mail', 'periscolaire-registration'); ?></span>
        <?php else: ?>
        <!-- Envoyer -->
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
            <input type="hidden" name="action" value="psc_send_invoice">
            <input type="hidden" name="invoice_id" value="<?php echo esc_attr($inv->id); ?>">
            <input type="hidden" name="lot" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
            <input type="hidden" name="mois" value="<?php echo esc_attr($selected_mois); ?>">
            <?php wp_nonce_field('psc_send_invoice'); ?>
            <button type="submit" class="button button-small <?php echo $inv->sent_at ? '' : 'button-primary'; ?>"
                    onclick="return confirm('<?php echo esc_js(__('Envoyer la facture à', 'periscolaire-registration')); ?> <?php echo esc_js($inv->parent_email); ?> ?');">
                &#9993; <?php echo $inv->sent_at ? esc_html__('Renvoyer', 'periscolaire-registration') : esc_html__('Envoyer', 'periscolaire-registration'); ?>
            </button>
        </form>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
<tfoot>
<tr>
    <th scope="row" colspan="3"><?php esc_html_e('Total du mois', 'periscolaire-registration'); ?></th>
    <td style="text-align:right">
        <?php echo esc_html(number_format(array_sum(array_column($invoices, 'total')), 2, ',', ' ')); ?> €
    </td>
    <td colspan="4"></td>
</tr>
</tfoot>
</table>

<?php elseif ($selected_mois): ?>
<p><?php esc_html_e('Aucune facture générée pour', 'periscolaire-registration'); ?> <?php echo esc_html(Psc_Invoices::month_label($selected_mois)); ?>.
<?php esc_html_e('Cliquez sur « Générer » pour créer les factures à partir des inscriptions du mois (déclarations réelles, mêmes futures).', 'periscolaire-registration'); ?></p>
<?php endif; ?>
<?php endif; ?>
</div>
