<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap psc-admin">
<h1><?php esc_html_e('État des comptes', 'periscolaire-registration'); ?></h1>
<p><?php echo esc_html(sprintf(__('Situation au %s — factures générées jusqu’au mois en cours, hors mois futurs.', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($as_of)))); ?></p>
<p class="description"><?php esc_html_e('Chaque facture garde le mode de paiement de la famille au moment de son envoi. Un prélèvement est compté payé une fois la facture transmise à la banque par l’export pain.008 ; un chèque ou des espèces, à hauteur du montant marqué reçu dans Factures. Si une facture a été rectifiée après le pointage, l’écart reste dû (ou est signalé en trop-perçu).', 'periscolaire-registration'); ?></p>
<?php if (!$accounts): ?>
<p><?php esc_html_e('Aucune famille enregistrée.', 'periscolaire-registration'); ?></p>
<?php else: ?>
<p><strong><?php esc_html_e('Total dû à ce jour :', 'periscolaire-registration'); ?> <?php echo esc_html(number_format(array_sum(array_column($accounts, 'due')) / 100, 2, ',', ' ')); ?> €</strong></p>
<table class="widefat striped">
<caption class="screen-reader-text"><?php esc_html_e('État des comptes des familles', 'periscolaire-registration'); ?></caption>
<thead><tr>
<th scope="col"><?php esc_html_e('Famille', 'periscolaire-registration'); ?></th>
<th scope="col"><?php esc_html_e('Factures payées et non payées', 'periscolaire-registration'); ?></th>
<th scope="col" style="text-align:right"><?php esc_html_e('Total payé', 'periscolaire-registration'); ?></th>
<th scope="col" style="text-align:right"><?php esc_html_e('Somme due à ce jour', 'periscolaire-registration'); ?></th>
</tr></thead>
<tbody>
<?php foreach ($accounts as $account): ?>
<tr>
<td><strong><?php echo esc_html($account['name'] ?: '—'); ?></strong><br><?php echo esc_html($account['email']); ?></td>
<td>
<?php if (!$account['invoices']): ?>
<?php esc_html_e('Aucune facture à ce jour.', 'periscolaire-registration'); ?>
<?php else: ?>
<details><summary><?php echo esc_html(sprintf(__('%1$d payée(s), %2$d non payée(s) — voir les factures', 'periscolaire-registration'), count(array_filter($account['invoices'], static function ($invoice) { return $invoice['paid']; })), count(array_filter($account['invoices'], static function ($invoice) { return !$invoice['paid']; })))); ?></summary>
<ul class="psc-comptes-factures">
<?php foreach ($account['invoices'] as $invoice): ?>
<li>
<a href="<?php echo esc_url(add_query_arg(array('page' => 'psc_factures', 'mois' => $invoice['month']), admin_url('admin.php'))); ?>"><?php echo esc_html(Psc_Invoices::month_label($invoice['month'])); ?></a>
 — <?php echo esc_html(number_format($invoice['cents'] / 100, 2, ',', ' ')); ?> € —
<strong><?php echo $invoice['paid'] ? esc_html__('Payée', 'periscolaire-registration') : esc_html__('Non payée', 'periscolaire-registration'); ?></strong>
<?php if ($invoice['direct_debit']): ?>
(<?php echo $invoice['exported_at']
    /* translators: %s: date de l'export pain.008 (jj/mm/aaaa). */
    ? esc_html(sprintf(__('prélèvement transmis à la banque le %s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($invoice['exported_at']))))
    : esc_html__('prélèvement pas encore transmis à la banque', 'periscolaire-registration'); ?>)
<?php elseif ($invoice['received_at']): ?>
(<?php echo esc_html(sprintf(
    /* translators: 1: date du pointage (jj/mm/aaaa), 2: montant reçu. */
    __('%2$s € reçus le %1$s', 'periscolaire-registration'),
    date_i18n('d/m/Y', strtotime($invoice['received_at'])),
    number_format((int) $invoice['received'] / 100, 2, ',', ' ')
)); ?>)
<?php if ($invoice['ecart'] > 0): ?>
— <?php echo esc_html(sprintf(/* translators: %s: reste dû après rectification. */ __('écart après rectification : %s € restent dus', 'periscolaire-registration'), number_format($invoice['ecart'] / 100, 2, ',', ' '))); ?>
<?php elseif ($invoice['ecart'] < 0): ?>
— <?php echo esc_html(sprintf(/* translators: %s: trop-perçu après rectification. */ __('écart après rectification : trop-perçu de %s €', 'periscolaire-registration'), number_format(abs($invoice['ecart']) / 100, 2, ',', ' '))); ?>
<?php endif; ?>
<?php endif; ?>
</li>
<?php endforeach; ?>
</ul>
</details>
<?php endif; ?>
</td>
<td style="text-align:right"><?php echo esc_html(number_format($account['paid'] / 100, 2, ',', ' ')); ?> €</td>
<td style="text-align:right"><strong><?php echo esc_html(number_format($account['due'] / 100, 2, ',', ' ')); ?> €</strong></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</div>
