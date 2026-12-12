<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap psc-admin">
<h1><?php esc_html_e('Enfants inscrits', 'periscolaire-registration'); ?></h1>

<?php
$psc_notices = array(
    'added'        => array('success', __('Enfant ajouté.', 'periscolaire-registration')),
    'deleted'      => array('success', __('Enfant supprimé, ainsi que ses inscriptions.', 'periscolaire-registration')),
    'marked_sorti' => array('success', __('Enfant marqué sorti.', 'periscolaire-registration')),
    'marked_actif' => array('success', __('Enfant inscrit pour cette année.', 'periscolaire-registration')),
    'csr_on'       => array('success', __('Cantine sans repas à partir de la date choisie : ses déclarations de cantine valent « midi sans repas » (tarif MSR, aucun repas commandé). Les jours précédents ne changent pas.', 'periscolaire-registration')),
    'csr_off'      => array('success', __('Repas rétablis à partir de la date choisie : les déclarations de cantine de cet enfant comptent à nouveau comme des repas. Les jours précédents ne changent pas.', 'periscolaire-registration')),
    'nouser'       => array('error', __("Famille introuvable ou désactivée. Enregistrez-la d'abord dans « Fiches familles ».", 'periscolaire-registration')),
    'invalid'      => array('error', __('Merci de choisir une famille et de renseigner le nom et le prénom.', 'periscolaire-registration')),
    'child_not_found' => array('error', __('Enfant introuvable : il a peut-être été supprimé. Actualisez la liste.', 'periscolaire-registration')),
    'year_not_found'  => array('error', __('Année scolaire introuvable. Actualisez la liste.', 'periscolaire-registration')),
    'save_failed'  => array('error', __('Enregistrement impossible : rien n’a été modifié. Réessayez, puis prévenez l’administrateur du site si le problème persiste.', 'periscolaire-registration')),
    'child_bad_birthdate' => array('error', __('Date de naissance incohérente : jamais dans le futur, et au moins 3 ans au 1er septembre de l\'année en cours.', 'periscolaire-registration')),
);
psc_admin_notice_map($psc_notices, $psc_msg); ?>

<div class="psc-box">
<h2><?php esc_html_e('Rattacher un enfant à un parent existant', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e("Les familles ajoutent leurs enfants depuis leur espace ; utilisez ce formulaire pour le faire à leur place. L'enfant est rattaché à une famille enregistrée et active.", 'periscolaire-registration'); ?></p>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<?php wp_nonce_field('psc_add_child'); ?>
<input type="hidden" name="action" value="psc_add_child">
<table class="form-table">
<tr><th scope="row"><label for="psc-parent"><?php esc_html_e('Famille', 'periscolaire-registration'); ?></label></th><td>
<?php if (empty($parents)): ?>
  <em><?php esc_html_e("Enregistrez d'abord une famille dans « Fiches familles ».", 'periscolaire-registration'); ?></em>
<?php else: ?>
<select id="psc-parent" name="parent_id" required>
<option value=""><?php esc_html_e('— Choisir —', 'periscolaire-registration'); ?></option>
<?php foreach ($parents as $p): ?>
<option value="<?php echo esc_attr($p->id); ?>"><?php echo esc_html(($p->nom ? $p->nom . ' — ' : '') . $p->email); ?></option>
<?php endforeach; ?>
</select>
<?php endif; ?>
</td></tr>
<tr><th scope="row"><label for="psc-nom"><?php esc_html_e("Nom de l'enfant", 'periscolaire-registration'); ?></label></th><td><input id="psc-nom" type="text" name="nom" maxlength="190" required></td></tr>
<tr><th scope="row"><label for="psc-prenom"><?php esc_html_e("Prénom de l'enfant", 'periscolaire-registration'); ?></label></th><td><input id="psc-prenom" type="text" name="prenom" maxlength="190" required></td></tr>
<tr><th scope="row"><label for="psc-classe"><?php esc_html_e('Classe', 'periscolaire-registration'); ?></label></th><td>
<select id="psc-classe" name="classe">
<?php foreach ($psc_classe_labels as $v => $l): ?>
<option value="<?php echo esc_attr($v); ?>"><?php echo esc_html($l); ?></option>
<?php endforeach; ?>
</select>
<?php if (!Psc_School_Years::active_id()): ?>
<p class="description"><?php esc_html_e("Aucune année scolaire active : la classe ne pourra pas être enregistrée tant qu'une année n'est pas activée.", 'periscolaire-registration'); ?></p>
<?php endif; ?>
</td></tr>
<tr><th scope="row"><label for="psc-naissance"><?php esc_html_e('Date de naissance', 'periscolaire-registration'); ?></label></th><td><input id="psc-naissance" type="date" name="naissance" max="<?php echo esc_attr(psc_child_birthdate_max()); ?>"></td></tr>
</table>
<?php submit_button(__('Ajouter', 'periscolaire-registration')); ?>
</form>
</div>

<div class="psc-box">
<h2><?php esc_html_e('Liste des enfants', 'periscolaire-registration'); ?></h2>
<form method="get" style="display:flex;align-items:center;gap:16px;margin-bottom:12px;">
<input type="hidden" name="page" value="psc_children">
<label><?php esc_html_e('Année :', 'periscolaire-registration'); ?>
<select name="school_year_id" onchange="this.form.submit()">
<?php foreach ($years as $y): ?>
<option value="<?php echo esc_attr($y->id); ?>" <?php selected($selected_year_id, $y->id); ?>><?php echo esc_html($y->year_key . ' (' . $y->statut . ')'); ?></option>
<?php endforeach; ?>
</select>
</label>
<label><?php esc_html_e('Enfants :', 'periscolaire-registration'); ?>
<select name="etat" onchange="this.form.submit()" data-testid="children-etat">
<?php foreach (array('inscrit' => __('inscrits à cette année', 'periscolaire-registration'), 'sorti' => __('sortis en cours d’année', 'periscolaire-registration'), 'non_inscrit' => __('non inscrits à cette année', 'periscolaire-registration'), 'tous' => __('tous', 'periscolaire-registration')) as $psc_v => $psc_l): ?>
<option value="<?php echo esc_attr($psc_v); ?>" <?php selected($etat, $psc_v); ?>><?php echo esc_html($psc_l); ?></option>
<?php endforeach; ?>
</select>
</label>
<noscript><?php submit_button(__('Filtrer', 'periscolaire-registration'), 'secondary', '', false); ?></noscript>
</form>
<table class="widefat striped">
<caption class="screen-reader-text"><?php esc_html_e('Liste des enfants', 'periscolaire-registration'); ?></caption>
<thead><tr><th scope="col"><?php esc_html_e('Nom', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Prénom', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Classe', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Naissance', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Régime cantine', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Signalement alimentaire', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Cantine', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Statut', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Famille', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Assurance', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Action', 'periscolaire-registration'); ?></th></tr></thead>
<tbody>
<?php if (empty($children)): ?>
<tr><td colspan="11"><?php esc_html_e('Aucun enfant enregistré', 'periscolaire-registration'); ?><?php echo $selected_year_id ? ' ' . esc_html__('pour cette année', 'periscolaire-registration') : ' ' . esc_html__(" (créez d'abord une année scolaire)", 'periscolaire-registration'); ?>.</td></tr>
<?php else: foreach ($children as $c): ?>
<tr>
<td><?php echo esc_html($c->nom); ?></td>
<td><?php echo esc_html($c->prenom); ?></td>
<td><?php echo esc_html($c->classe ? ($psc_classe_labels[$c->classe] ?? $c->classe) : '—'); ?></td>
<td><?php echo $c->date_naissance ? esc_html(date_i18n('d/m/Y', strtotime($c->date_naissance))) : '—'; ?></td>
<td>
<?php
$diet = array();
if ((int) $c->sans_porc) $diet[] = __('Sans porc', 'periscolaire-registration');
if ((int) $c->vegan) $diet[] = __('Sans viande', 'periscolaire-registration');
echo $diet ? esc_html(implode(' · ', $diet)) : '—';
?>
</td>
<td><?php echo !psc_user_can_view_health() ? psc_health_restricted_html() : (!empty($c->food_allergy_signal) ? '<div style="max-width:220px;line-height:1.45;color:#9E4A4A;">' . esc_html__('Signalement alimentaire : échange à prévoir', 'periscolaire-registration') . '</div>' : '—'); ?></td>
<td style="white-space:nowrap">
<?php
$psc_csr_on = (int) $c->cantine_sans_repas === 1;
$psc_csr_note = '';
foreach ($psc_sans_repas[(int) $c->id] ?? array() as $psc_p) {
    if ($psc_csr_on && $psc_p['debut'] <= psc_today() && ($psc_p['fin'] === null || $psc_p['fin'] >= psc_today())) {
        $psc_csr_note = $psc_p['fin'] === null
            ? sprintf(__('depuis le %s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($psc_p['debut'])))
            : sprintf(__('du %1$s au %2$s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($psc_p['debut'])), date_i18n('d/m/Y', strtotime($psc_p['fin'])));
    } elseif (!$psc_csr_on && $psc_p['debut'] > psc_today()) {
        $psc_csr_note = sprintf(__('sans repas à partir du %s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($psc_p['debut'])));
        break;
    }
}
?>
<?php if ($psc_csr_on): ?>
  <strong style="color:#9E4A4A;" data-testid="child-csr-<?php echo esc_attr($c->id); ?>"><?php esc_html_e('Sans repas', 'periscolaire-registration'); ?></strong>
<?php else: ?>
  <span style="color:#666;" data-testid="child-csr-<?php echo esc_attr($c->id); ?>"><?php esc_html_e('Repas cantine', 'periscolaire-registration'); ?></span>
<?php endif; ?>
<?php if ($psc_csr_note !== ''): ?><br><small data-testid="child-csr-note-<?php echo esc_attr($c->id); ?>"><?php echo esc_html($psc_csr_note); ?></small><?php endif; ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:4px;">
<?php wp_nonce_field('psc_toggle_cantine_sans_repas'); ?>
<input type="hidden" name="action" value="psc_toggle_cantine_sans_repas">
<input type="hidden" name="id" value="<?php echo esc_attr($c->id); ?>">
<input type="hidden" name="sans_repas" value="<?php echo $psc_csr_on ? '0' : '1'; ?>">
<label for="psc-csr-from-<?php echo esc_attr($c->id); ?>"><?php esc_html_e('À partir du', 'periscolaire-registration'); ?></label>
<input type="date" id="psc-csr-from-<?php echo esc_attr($c->id); ?>" name="a_partir_du" value="<?php echo esc_attr(psc_today()); ?>" required data-testid="child-csr-from-<?php echo esc_attr($c->id); ?>">
<button class="button button-small" data-testid="child-csr-toggle-<?php echo esc_attr($c->id); ?>" title="<?php echo esc_attr(__('Sans effet sur les déclarations de la famille ni sur les jours avant la date : sa cantine est simplement comptée et facturée comme « midi sans repas ».', 'periscolaire-registration')); ?>">
  <?php echo $psc_csr_on ? esc_html__('Rétablir les repas', 'periscolaire-registration') : esc_html__('Cantine sans repas', 'periscolaire-registration'); ?>
</button>
</form>
</td>
<td data-testid="child-statut-<?php echo esc_attr($c->id); ?>"><?php
if ($c->statut_annee === 'inscrit') {
    echo '<span class="psc-active">' . esc_html__('Inscrit', 'periscolaire-registration') . '</span>';
} elseif ($c->statut_annee === 'sorti') {
    echo '<em>' . esc_html__('Sorti', 'periscolaire-registration') . ($c->sorti_le ? ' ' . esc_html(sprintf(/* translators: %s: date */ __('le %s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($c->sorti_le)))) : '') . '</em>';
} else {
    echo '<em>' . esc_html__('Non inscrit', 'periscolaire-registration') . '</em>';
}
?></td>
<td><?php echo $c->parent_email ? esc_html($c->parent_nom ?: $c->parent_email) : '<em>' . esc_html__('famille supprimée', 'periscolaire-registration') . '</em>'; ?></td>
<td>
<?php if ($c->assurance_uploaded_at): ?>
<?php if ((int) $selected_year_id === (int) $psc_active_year_id): ?><a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=psc_assurances&child_id=' . (int) $c->id)); ?>"><?php esc_html_e('Examiner', 'periscolaire-registration'); ?></a><?php endif; ?>
<a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=psc_download_assurance&child_id=' . $c->id . '&school_year_id=' . $selected_year_id), 'psc_download_assurance_' . $c->id)); ?>" target="_blank" rel="noopener">
<?php echo esc_html(Psc_Assurances::status_label(Psc_Assurances::status($c))); ?> — <?php esc_html_e('Fournie le', 'periscolaire-registration'); ?> <?php echo esc_html(date_i18n('d/m/Y', strtotime($c->assurance_uploaded_at))); ?>
</a>
<?php else: ?>
<em><?php echo esc_html(Psc_Assurances::status_label('missing')); ?></em>
<?php endif; ?>
</td>
<td style="white-space:nowrap">
<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=psc_pickup_persons&child_id=' . $c->id)); ?>"><?php esc_html_e('Personnes autorisées', 'periscolaire-registration'); ?></a>
<?php if (current_user_can('psc_view_audit')): ?>
<a class="button" href="<?php echo esc_url(add_query_arg(array('page' => 'psc_audit', 'enfant_id' => (int) $c->id), admin_url('admin.php'))); ?>"><?php esc_html_e('Journal', 'periscolaire-registration'); ?></a>
<?php endif; ?>
<?php if ($c->statut_annee === 'inscrit'): ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
<?php wp_nonce_field('psc_mark_child_sorti'); ?>
<input type="hidden" name="action" value="psc_mark_child_sorti">
<input type="hidden" name="id" value="<?php echo esc_attr($c->id); ?>">
<input type="hidden" name="school_year_id" value="<?php echo esc_attr($selected_year_id); ?>">
<button class="button" onclick="return confirm('<?php echo esc_js(__("Marquer cet enfant sorti ? Il disparaîtra des listes actives et du planning, et plus rien ne lui sera facturé à partir de demain. Son historique reste consultable.", 'periscolaire-registration')); ?>');"><?php esc_html_e('Marquer sorti', 'periscolaire-registration'); ?></button>
</form>
<?php else: ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
<?php wp_nonce_field('psc_mark_child_actif'); ?>
<input type="hidden" name="action" value="psc_mark_child_actif">
<input type="hidden" name="id" value="<?php echo esc_attr($c->id); ?>">
<input type="hidden" name="school_year_id" value="<?php echo esc_attr($selected_year_id); ?>">
<button class="button"><?php echo $c->statut_annee === 'sorti' ? esc_html__('Réinscrire', 'periscolaire-registration') : esc_html__('Inscrire à cette année', 'periscolaire-registration'); ?></button>
</form>
<?php endif; ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js(__('Supprimer cet enfant et toutes ses inscriptions ? Cette action est irréversible.', 'periscolaire-registration')); ?>');">
<?php wp_nonce_field('psc_delete_child'); ?>
<input type="hidden" name="action" value="psc_delete_child">
<input type="hidden" name="id" value="<?php echo esc_attr($c->id); ?>">
<button class="button button-link-delete"><?php esc_html_e('Supprimer', 'periscolaire-registration'); ?></button>
</form>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
</div>
