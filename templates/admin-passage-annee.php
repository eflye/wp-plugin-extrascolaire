<?php if (!defined('ABSPATH')) exit;
$psc_reinscription_labels = array(
    'confirme'     => __('Confirmé par la famille', 'periscolaire-registration'),
    'inscrit'      => __('Inscrit par la mairie', 'periscolaire-registration'),
    'retire'       => __('Retiré par la famille', 'periscolaire-registration'),
    'fin_de_cycle' => __('Fin de cycle', 'periscolaire-registration'),
    'sans_reponse' => __('Sans réponse', 'periscolaire-registration'),
);
?>
<div class="wrap psc-admin">
<h1><?php esc_html_e("Passage d'année — récapitulatif", 'periscolaire-registration'); ?></h1>

<?php if (!$from_year || !$to_year || empty($plan)): ?>
<div class="psc-box" data-testid="promotion-empty">
<p><?php esc_html_e("Aucun passage d'année en attente de confirmation.", 'periscolaire-registration'); ?> <a href="<?php echo esc_url(add_query_arg(array('page' => 'psc_school_calendar_v2', 'tab' => 'historique'), admin_url('admin.php'))); ?>"><?php esc_html_e("Retour à l'année scolaire", 'periscolaire-registration'); ?></a>.</p>
</div>
<?php else: ?>

<?php if ($choix_requis): ?>
<div class="notice notice-error" role="alert" data-testid="notice-promotion_choix_requis"><p id="psc-promotion-choix-requis"><?php esc_html_e("Passage d'année non appliqué : choisissez une classe ou « Ne pas inscrire » pour chaque enfant sans réponse.", 'periscolaire-registration'); ?></p></div>
<?php endif; ?>

<div class="notice notice-warning"><p>
<?php esc_html_e("Aucune écriture n'a encore eu lieu. Vérifiez et corrigez si besoin le choix proposé pour chaque enfant, puis confirmez en bas de page pour appliquer le passage de", 'periscolaire-registration'); ?> <strong><?php echo esc_html($from_year->year_key); ?></strong> <?php esc_html_e('vers', 'periscolaire-registration'); ?> <strong><?php echo esc_html($to_year->year_key); ?></strong>.
</p>
<p><?php esc_html_e('Seuls les enfants confirmés pendant la campagne de réinscription reçoivent une classe par défaut. Un enfant retiré par sa famille est proposé « Ne pas inscrire » ; pour un enfant sans réponse, la mairie décide. « Sortie » et « Ne pas inscrire » ne modifient pas l’année en cours : l’enfant n’est simplement pas inscrit à l’année suivante.', 'periscolaire-registration'); ?></p>
</div>

<div class="psc-box">
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<?php wp_nonce_field('psc_confirm_promotion'); ?>
<input type="hidden" name="action" value="psc_confirm_promotion">

<table class="widefat striped">
<caption class="screen-reader-text"><?php esc_html_e('Récapitulatif du passage d’année par enfant', 'periscolaire-registration'); ?></caption>
<thead><tr><th scope="col"><?php esc_html_e('Enfant', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Classe', 'periscolaire-registration'); ?> <?php echo esc_html($from_year->year_key); ?></th><th scope="col"><?php esc_html_e('Réinscription', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Choix', 'periscolaire-registration'); ?> <?php echo esc_html($to_year->year_key); ?></th></tr></thead>
<tbody>
<?php foreach ($plan as $row):
    $field_id = 'psc-classe-' . $row['child_id'];
    $psc_etat = $row['reinscription'] ?? 'sans_reponse';
    $psc_a_choisir = $row['classe_proposee'] === '';
    $psc_suggeree = $row['classe_suggeree'] ?? '';
?>
<tr data-testid="promotion-row-<?php echo esc_attr($row['child_id']); ?>">
<th scope="row"><?php echo esc_html($row['prenom'] . ' ' . $row['nom']); ?></th>
<td><?php echo esc_html($row['classe_actuelle'] !== '' ? ($classe_options[$row['classe_actuelle']] ?? $row['classe_actuelle']) : '—'); ?></td>
<td data-testid="promotion-etat-<?php echo esc_attr($row['child_id']); ?>"><?php echo esc_html($psc_reinscription_labels[$psc_etat] ?? $psc_etat); ?></td>
<td>
<label class="screen-reader-text" for="<?php echo esc_attr($field_id); ?>"><?php esc_html_e('Choix pour', 'periscolaire-registration'); ?> <?php echo esc_html($row['prenom']); ?></label>
<select id="<?php echo esc_attr($field_id); ?>" name="classe_<?php echo esc_attr($row['child_id']); ?>" data-testid="promotion-classe-select-<?php echo esc_attr($row['child_id']); ?>"<?php if ($psc_a_choisir): ?> required<?php if ($choix_requis): ?> aria-invalid="true" aria-describedby="psc-promotion-choix-requis"<?php endif; ?><?php endif; ?>>
<?php if ($psc_a_choisir): ?>
<option value=""><?php esc_html_e('— À décider —', 'periscolaire-registration'); ?></option>
<?php endif; ?>
<?php foreach ($classe_options as $code => $label): if ($code === '') continue; ?>
<option value="<?php echo esc_attr($code); ?>" <?php selected($row['classe_proposee'], $code); ?>><?php echo esc_html($label); ?><?php if ($psc_a_choisir && $code === $psc_suggeree) echo ' ' . esc_html__('(classe suivante)', 'periscolaire-registration'); ?></option>
<?php endforeach; ?>
<option value="non_inscrit" <?php selected($row['classe_proposee'], 'non_inscrit'); ?>><?php esc_html_e('Ne pas inscrire', 'periscolaire-registration'); ?></option>
<option value="sortie" <?php selected($row['classe_proposee'], 'sortie'); ?>><?php esc_html_e('Sortie (fin de cycle périscolaire)', 'periscolaire-registration'); ?></option>
</select>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<p style="margin-top:16px;">
<?php submit_button(__('Confirmer le passage d\'année', 'periscolaire-registration'), 'primary', 'submit', false, array('data-testid' => 'promotion-confirm-submit')); ?>
</p>
</form>

<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:8px;">
<?php wp_nonce_field('psc_cancel_promotion'); ?>
<input type="hidden" name="action" value="psc_cancel_promotion">
<?php submit_button(__('Annuler', 'periscolaire-registration'), 'secondary', 'submit', false, array('data-testid' => 'promotion-cancel-submit')); ?>
</form>
</div>
<?php endif; ?>
</div>
