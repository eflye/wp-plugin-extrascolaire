<?php if (!defined('ABSPATH')) exit; ?>
<?php $invoice_versions = isset($invoice_versions) ? (array) $invoice_versions : array(); ?>
<div class="psc-portal-eyebrow"><?php esc_html_e('Comptabilité', 'periscolaire-registration'); ?></div>
<h1 class="psc-portal-h1" data-testid="factures-title"><?php esc_html_e('Mes factures', 'periscolaire-registration'); ?></h1>

<?php if (empty($invoices) && empty($invoice_versions)): ?>
<p class="psc-portal-dash-menu-empty" data-testid="portal-invoices-empty"><?php esc_html_e("Aucune facture n'a encore été envoyée à votre famille.", 'periscolaire-registration'); ?></p>
<?php endif; ?>

<?php if (!empty($invoices)): ?>
<div class="psc-portal-table-scroll">
<table class="psc-portal-table" data-testid="portal-invoices-table">
<caption class="screen-reader-text"><?php esc_html_e('Mes factures', 'periscolaire-registration'); ?></caption>
  <thead>
    <tr><th scope="col"><?php esc_html_e('Mois', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Montant', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Statut', 'periscolaire-registration'); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'periscolaire-registration'); ?></span></th></tr>
  </thead>
  <tbody>
  <?php foreach ($invoices as $inv): ?>
    <tr data-testid="portal-invoice-row-<?php echo esc_attr($inv->id); ?>">
      <td style="font-family:'Public Sans',sans-serif;font-weight:600;"><?php echo esc_html(Psc_Invoices::month_label($inv->mois)); ?></td>
      <td style="font-family:'Public Sans',sans-serif;font-weight:700;font-variant-numeric:tabular-nums;"><?php echo esc_html(number_format_i18n((float) $inv->total, 2)); ?> €</td>
      <td><span class="psc-portal-pill"><?php esc_html_e('Envoyée le', 'periscolaire-registration'); ?> <?php echo esc_html(date_i18n('d/m/Y', strtotime($inv->sent_at))); ?></span></td>
      <td>
        <?php if ($inv->pdf_path): ?>
        <a class="psc-portal-btn-outline-forest"
           href="<?php echo esc_url(wp_nonce_url(add_query_arg(array('action' => 'psc_parent_download_invoice', 'invoice_id' => $inv->id), admin_url('admin-post.php')), 'psc_parent_download_invoice_' . $inv->id)); ?>">
          <?php esc_html_e('Télécharger', 'periscolaire-registration'); ?>
        </a>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<?php if (!empty($invoice_versions)): ?>
<h2 class="psc-portal-panel-title" id="psc-invoice-versions-title" style="margin-top:24px;"><?php esc_html_e('Factures remplacées par une facture rectifiée', 'periscolaire-registration'); ?></h2>
<p id="psc-invoice-versions-help"><?php esc_html_e('Ces factures vous ont été envoyées, puis corrigées par la mairie. La facture rectifiée porte un numéro distinct ; l’ancienne reste consultable ici.', 'periscolaire-registration'); ?></p>
<div class="psc-portal-table-scroll">
<table class="psc-portal-table" data-testid="portal-invoice-versions-table" aria-describedby="psc-invoice-versions-help">
<caption class="screen-reader-text"><?php esc_html_e('Factures remplacées par une facture rectifiée', 'periscolaire-registration'); ?></caption>
  <thead>
    <tr><th scope="col"><?php esc_html_e('Mois', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('N° facture', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Montant', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Statut', 'periscolaire-registration'); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'periscolaire-registration'); ?></span></th></tr>
  </thead>
  <tbody>
  <?php foreach ($invoice_versions as $ver): ?>
    <tr data-testid="portal-invoice-version-row-<?php echo esc_attr($ver->id); ?>">
      <td style="font-family:'Public Sans',sans-serif;font-weight:600;"><?php echo esc_html(Psc_Invoices::month_label($ver->mois)); ?></td>
      <td><?php echo esc_html(Psc_Invoices::number((int) $ver->invoice_id, $ver->mois, (int) $ver->version)); ?></td>
      <td style="font-family:'Public Sans',sans-serif;font-weight:700;font-variant-numeric:tabular-nums;"><?php echo esc_html(number_format_i18n((float) $ver->total, 2)); ?> €</td>
      <td><span class="psc-portal-pill"><?php
        echo esc_html(sprintf(
            /* translators: %s: date d'envoi (jj/mm/aaaa). */
            __('Envoyée le %s, remplacée', 'periscolaire-registration'),
            date_i18n('d/m/Y', strtotime($ver->sent_at))
        ));
      ?></span></td>
      <td>
        <?php if ($ver->pdf_path): ?>
        <a class="psc-portal-btn-outline-forest"
           href="<?php echo esc_url(wp_nonce_url(add_query_arg(array('action' => 'psc_parent_download_invoice_version', 'version_id' => $ver->id), admin_url('admin-post.php')), 'psc_parent_download_invoice_version_' . $ver->id)); ?>">
          <?php esc_html_e('Télécharger', 'periscolaire-registration'); ?>
          <span class="screen-reader-text"><?php echo esc_html(sprintf(
              /* translators: %s: numéro de la facture remplacée. */
              __('la facture remplacée %s', 'periscolaire-registration'),
              Psc_Invoices::number((int) $ver->invoice_id, $ver->mois, (int) $ver->version)
          )); ?></span>
        </a>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
