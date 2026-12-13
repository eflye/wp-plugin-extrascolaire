<?php if (!defined('ABSPATH')) exit; ?>
<div class="psc-portal-eyebrow"><?php esc_html_e('Famille', 'periscolaire-registration'); ?></div>
<h1 class="psc-portal-h1" data-testid="enfants-title"><?php esc_html_e('Mes enfants', 'periscolaire-registration'); ?></h1>
<?php if (class_exists('Psc_Privacy')) echo Psc_Privacy::privacy_notice_html('family'); ?>

<?php if (!empty($all_children)): ?>
<div class="psc-portal-table-scroll">
<table class="psc-portal-table psc-portal-table--children" data-testid="portal-children-table">
<caption class="screen-reader-text"><?php esc_html_e('Mes enfants', 'periscolaire-registration'); ?></caption>
  <colgroup>
    <col style="width:12%"><col style="width:16%"><col style="width:9%"><col style="width:11%">
    <col style="width:12%"><col style="width:17%"><col style="width:8%"><col style="width:15%">
  </colgroup>
  <thead>
    <tr>
      <th scope="col"><?php esc_html_e('Prénom', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Nom', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Classe', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Naissance', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Régime', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Allergies alimentaires', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Actif', 'periscolaire-registration'); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'periscolaire-registration'); ?></span></th>
    </tr>
  </thead>
  <tbody>
  <?php $psc_classe_labels = Psc_School_Years::classe_options(); ?>
  <?php foreach ($all_children as $c): ?>
    <tr data-testid="portal-child-row-<?php echo esc_attr($c->id); ?>">
      <td style="font-weight:500;" data-label="<?php esc_attr_e('Prénom', 'periscolaire-registration'); ?>"><?php echo esc_html($c->prenom); ?></td>
      <td data-label="<?php esc_attr_e('Nom', 'periscolaire-registration'); ?>"><?php echo esc_html($c->nom); ?></td>
      <?php $psc_c_classe = Psc_School_Years::classe_for($c->id); ?>
      <td data-label="<?php esc_attr_e('Classe', 'periscolaire-registration'); ?>"><?php echo esc_html($psc_c_classe ? ($psc_classe_labels[$psc_c_classe] ?? $psc_c_classe) : '—'); ?></td>
      <td data-label="<?php esc_attr_e('Naissance', 'periscolaire-registration'); ?>"><?php echo $c->date_naissance ? esc_html(date_i18n('d/m/Y', strtotime($c->date_naissance))) : '—'; ?></td>
      <td data-label="<?php esc_attr_e('Régime', 'periscolaire-registration'); ?>">
        <?php
          $psc_diet = array();
          if (!empty($c->cantine_sans_repas)) $psc_diet[] = __('Cantine sans repas', 'periscolaire-registration');
          if ((int) $c->sans_porc === 1) $psc_diet[] = __('Sans porc', 'periscolaire-registration');
          if ((int) $c->vegan === 1) $psc_diet[] = __('Sans viande', 'periscolaire-registration');
        ?>
        <?php if ($psc_diet): ?>
          <span class="psc-badge"><?php echo esc_html(implode(', ', $psc_diet)); ?></span>
        <?php else: ?>
          <span class="psc-portal-muted">—</span>
        <?php endif; ?>
      </td>
      <td data-label="<?php esc_attr_e('Allergies alimentaires', 'periscolaire-registration'); ?>">
        <?php if (!empty($c->food_allergy_signal)): ?><span class="psc-badge-warn"><?php esc_html_e('Échange mairie à prévoir', 'periscolaire-registration'); ?></span><?php else: ?><span class="psc-portal-muted">—</span><?php endif; ?>
      </td>
      <td data-label="<?php esc_attr_e('Actif', 'periscolaire-registration'); ?>">
        <?php if ($c->statut === 'actif'): ?>
          <span class="psc-badge-ok"><?php esc_html_e('Actif', 'periscolaire-registration'); ?></span>
        <?php else: ?>
          <span class="psc-badge-warn"><?php esc_html_e('Inactif', 'periscolaire-registration'); ?></span>
        <?php endif; ?>
      </td>
      <td class="psc-portal-row-save">
        <button type="button" class="psc-portal-btn-sm" data-child-edit-trigger data-child-id="<?php echo esc_attr($c->id); ?>"><?php esc_html_e('Modifier', 'periscolaire-registration'); ?><span class="screen-reader-text"> — <?php esc_html_e('le prénom, le nom ou la date de naissance de', 'periscolaire-registration'); ?> <?php echo esc_html($c->prenom); ?></span></button>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<div id="psc-child-edit-modal" class="psc-portal-modal-overlay" hidden data-testid="child-edit-modal">
  <div class="psc-portal-modal" role="dialog" aria-modal="true" aria-labelledby="psc-child-edit-modal-title" tabindex="-1">
    <h3 class="psc-portal-modal-title" id="psc-child-edit-modal-title"><?php esc_html_e('Corriger les informations', 'periscolaire-registration'); ?></h3>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-testid="child-edit-form">
      <?php wp_nonce_field('psc_parent_update_child_identity'); psc_parent_nonce_field('psc_parent_update_child_identity'); ?>
      <input type="hidden" name="action" value="psc_parent_update_child_identity">
      <input type="hidden" name="child_id" id="psc-child-edit-id" value="">

      <label class="psc-portal-field-label" for="psc-child-edit-prenom"><?php esc_html_e('Prénom', 'periscolaire-registration'); ?></label>
      <input type="text" id="psc-child-edit-prenom" name="prenom" maxlength="190" required class="psc-portal-field-underline">

      <label class="psc-portal-field-label" for="psc-child-edit-nom" style="margin-top:16px;"><?php esc_html_e('Nom', 'periscolaire-registration'); ?></label>
      <input type="text" id="psc-child-edit-nom" name="nom" maxlength="190" required class="psc-portal-field-underline">

      <label class="psc-portal-field-label" for="psc-child-edit-naissance" style="margin-top:16px;"><?php esc_html_e('Date de naissance', 'periscolaire-registration'); ?></label>
      <input type="date" id="psc-child-edit-naissance" name="naissance" max="<?php echo esc_attr(psc_child_birthdate_max()); ?>" required class="psc-portal-field-underline">

      <label class="psc-wizard-check-line" style="margin-top:16px;"><input type="checkbox" id="psc-child-edit-food-signal" name="food_allergy_signal" value="1" data-testid="child-edit-food-signal"> <?php esc_html_e('La mairie doit échanger avec nous au sujet de l’alimentation de cet enfant', 'periscolaire-registration'); ?></label>

      <div class="psc-portal-modal-actions">
        <button type="button" class="psc-portal-btn-outline-ink" data-child-edit-close><?php esc_html_e('Annuler', 'periscolaire-registration'); ?></button>
        <button type="submit" class="psc-portal-btn-gold" data-testid="child-edit-submit"><?php esc_html_e('Enregistrer', 'periscolaire-registration'); ?></button>
      </div>
    </form>
  </div>
</div>
<script type="application/json" id="psc-child-edit-data"><?php
  $psc_child_edit_data = array();
  foreach ($all_children as $c) {
      $psc_child_edit_data[$c->id] = array(
          'prenom'     => $c->prenom,
          'nom'        => $c->nom,
          'naissance'  => $c->date_naissance,
          // La case est renvoyée à chaque enregistrement : non pré-cochée,
          // une simple correction de prénom effacerait le signalement.
          'food_signal' => !empty($c->food_allergy_signal),
      );
  }
  echo wp_json_encode($psc_child_edit_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?></script>
<?php endif; ?>

<?php
$psc_active_children = array_filter($all_children, function ($c) { return $c->statut === 'actif'; });
$psc_active_year = Psc_School_Years::active();
if ($psc_active_year) {
    $psc_assurance_year_label = str_replace('-', '–', $psc_active_year->year_key);
} else {
    // Aucune année scolaire active (installation neuve) : repli sur l'année
    // de rentrée déduite de la date du jour.
    $psc_rentree_debut = psc_rentree_year();
    $psc_assurance_year_label = $psc_rentree_debut . '–' . ($psc_rentree_debut + 1);
}
?>
<?php if (!empty($psc_active_children)): ?>
<div class="psc-portal-panel psc-portal-panel--wide">
  <div class="psc-portal-panel-title"><?php esc_html_e('Assurance scolaire', 'periscolaire-registration'); ?> <?php echo esc_html($psc_assurance_year_label); ?></div>
  <p class="psc-portal-intro"><?php esc_html_e('Un justificatif à jour est nécessaire pour pouvoir déclarer des jours de cantine ou de garderie pour chaque enfant.', 'periscolaire-registration'); ?></p>
  <div class="psc-portal-table-scroll">
  <table class="psc-portal-table" data-testid="portal-assurance-table">
  <caption class="screen-reader-text"><?php esc_html_e('Justificatif d’assurance scolaire par enfant', 'periscolaire-registration'); ?></caption>
    <colgroup>
      <col style="width:13%"><col style="width:22%"><col style="width:47%"><col style="width:18%">
    </colgroup>
    <thead><tr><th scope="col"><?php esc_html_e('Prénom', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Nom', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Statut', 'periscolaire-registration'); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'periscolaire-registration'); ?></span></th></tr></thead>
    <tbody>
    <?php foreach ($psc_active_children as $c): $psc_a = $psc_assurance_map[$c->id] ?? null; ?>
      <tr data-testid="assurance-row-<?php echo esc_attr($c->id); ?>">
        <td style="font-weight:500;" data-label="<?php esc_attr_e('Prénom', 'periscolaire-registration'); ?>"><?php echo esc_html($c->prenom); ?></td>
        <td data-label="<?php esc_attr_e('Nom', 'periscolaire-registration'); ?>"><?php echo esc_html($c->nom); ?></td>
        <td data-label="<?php esc_attr_e('Statut', 'periscolaire-registration'); ?>">
          <span class="psc-portal-cell-value">
          <?php if ($psc_a): ?>
            <span class="<?php echo Psc_Assurances::status($psc_a) === 'approved' ? 'psc-badge-ok' : 'psc-badge-warn'; ?>" data-testid="assurance-status-<?php echo esc_attr($c->id); ?>"><?php echo esc_html(Psc_Assurances::status_label(Psc_Assurances::status($psc_a))); ?></span>
            <?php if (Psc_Assurances::status($psc_a) === 'rejected' && $psc_a->assurance_review_note): ?><br><?php echo esc_html($psc_a->assurance_review_note); ?><br><?php endif; ?>
            <?php esc_html_e('le', 'periscolaire-registration'); ?> <?php echo esc_html(date_i18n('d/m/Y', strtotime($psc_a->uploaded_at))); ?>
            — <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=psc_parent_download_assurance&child_id=' . $c->id), 'psc_parent_download_assurance_' . $c->id)); ?>" target="_blank" rel="noopener" data-testid="assurance-view-<?php echo esc_attr($c->id); ?>"><?php esc_html_e('Voir le fichier', 'periscolaire-registration'); ?></a>
          <?php else: ?>
            <span class="psc-badge-warn" data-testid="assurance-status-<?php echo esc_attr($c->id); ?>"><?php echo esc_html(Psc_Assurances::status_label('missing')); ?></span>
          <?php endif; ?>
          </span>
        </td>
        <td>
          <button type="button" class="psc-portal-btn-sm" data-assurance-upload-trigger data-child-id="<?php echo esc_attr($c->id); ?>"><?php echo esc_html($psc_a ? __('Remplacer', 'periscolaire-registration') : __('Uploader', 'periscolaire-registration')); ?><span class="screen-reader-text"> — <?php esc_html_e('le justificatif d\'assurance de', 'periscolaire-registration'); ?> <?php echo esc_html($c->prenom); ?></span></button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<div id="psc-assurance-upload-modal" class="psc-portal-modal-overlay" hidden data-testid="assurance-upload-modal">
  <div class="psc-portal-modal" role="dialog" aria-modal="true" aria-labelledby="psc-assurance-upload-title" tabindex="-1">
    <h3 class="psc-portal-modal-title" id="psc-assurance-upload-title"><?php echo esc_html(Psc_Assurances::upload_field_label()); ?></h3>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" data-testid="assurance-upload-form">
      <?php wp_nonce_field('psc_parent_upload_assurance'); psc_parent_nonce_field('psc_parent_upload_assurance'); ?>
      <input type="hidden" name="action" value="psc_parent_upload_assurance">
      <input type="hidden" name="child_id" id="psc-assurance-upload-child-id" value="">

      <div class="psc-portal-file-field">
        <label for="psc-assurance-upload-file" class="psc-portal-file-field-btn"><?php esc_html_e('Choisir un fichier', 'periscolaire-registration'); ?></label>
        <input type="file" id="psc-assurance-upload-file" name="assurance_file" accept=".pdf,.jpg,.jpeg,.png" required class="psc-portal-file-field-input" data-testid="assurance-upload-file">
        <span class="psc-portal-file-field-name" data-psc-file-name></span>
      </div>

      <div class="psc-portal-modal-actions">
        <button type="button" class="psc-portal-btn-outline-ink" data-assurance-upload-close><?php esc_html_e('Annuler', 'periscolaire-registration'); ?></button>
        <button type="submit" class="psc-portal-btn-gold" data-testid="assurance-upload-submit"><?php esc_html_e('Envoyer', 'periscolaire-registration'); ?></button>
      </div>
    </form>
  </div>
</div>
<script type="application/json" id="psc-assurance-upload-data"><?php
  $psc_assurance_upload_data = array();
  foreach ($psc_active_children as $c) {
      $psc_a = $psc_assurance_map[$c->id] ?? null;
      $psc_assurance_upload_data[$c->id] = array(
          'label' => $c->prenom . ' — ' . ($psc_a ? __('remplacer le justificatif', 'periscolaire-registration') : __('ajouter le justificatif', 'periscolaire-registration')),
      );
  }
  echo wp_json_encode($psc_assurance_upload_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?></script>
<?php endif; ?>


<div class="psc-portal-panel psc-portal-panel--wide">
  <div class="psc-portal-panel-title"><?php esc_html_e('Ajouter un enfant', 'periscolaire-registration'); ?></div>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" class="psc-add-child-form">
    <?php wp_nonce_field('psc_parent_add_child'); psc_parent_nonce_field('psc_parent_add_child'); ?>
    <input type="hidden" name="action" value="psc_parent_add_child">
    <div class="psc-portal-field-grid">
      <div>
        <label class="psc-portal-field-label" for="psc-new-prenom"><?php esc_html_e('Prénom', 'periscolaire-registration'); ?></label>
        <input id="psc-new-prenom" type="text" name="new_prenom" placeholder="<?php esc_attr_e('Prénom', 'periscolaire-registration'); ?>" maxlength="190" required class="psc-portal-field-underline">
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-new-nom"><?php esc_html_e('Nom', 'periscolaire-registration'); ?></label>
        <input id="psc-new-nom" type="text" name="new_nom" placeholder="<?php esc_attr_e('Nom', 'periscolaire-registration'); ?>" maxlength="190" required class="psc-portal-field-underline">
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-new-classe"><?php esc_html_e('Classe', 'periscolaire-registration'); ?></label>
        <select id="psc-new-classe" name="new_classe" required class="psc-portal-field-underline">
          <?php foreach (Psc_School_Years::classe_options() as $v => $l): ?>
          <option value="<?php echo esc_attr($v); ?>"><?php echo esc_html($l); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-new-naissance"><?php esc_html_e('Date de naissance', 'periscolaire-registration'); ?></label>
        <input id="psc-new-naissance" type="date" name="new_naissance" max="<?php echo esc_attr(psc_child_birthdate_max()); ?>" required class="psc-portal-field-underline">
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-new-assurance-file"><?php echo esc_html(Psc_Assurances::upload_field_label()); ?></label>
        <input id="psc-new-assurance-file" type="file" name="new_assurance_file" accept=".pdf,.jpg,.jpeg,.png" required class="psc-portal-field-underline">
      </div>
      <div>
        <div class="psc-portal-field-label"><?php esc_html_e('Régime alimentaire', 'periscolaire-registration'); ?></div>
        <div class="psc-portal-diet-checks">
          <label><input type="checkbox" name="new_sans_porc" value="1"> <?php esc_html_e('Sans porc', 'periscolaire-registration'); ?></label>
          <label><input type="checkbox" name="new_vegan" value="1"> <?php esc_html_e('Sans viande', 'periscolaire-registration'); ?></label>
        </div>
      </div>
      <div style="grid-column: 1 / -1;">
        <label><input type="checkbox" name="new_food_signal" value="1"> <strong style="font-weight:600;"><?php esc_html_e('La mairie doit échanger avec nous au sujet de l’alimentation de cet enfant', 'periscolaire-registration'); ?></strong></label>
        <p class="psc-portal-field-help"><?php esc_html_e('Ne renseignez aucun détail médical ici. La mairie décidera ensuite, si nécessaire, du statut « cantine sans repas ».', 'periscolaire-registration'); ?></p>
      </div>
      <?php $psc_sibling_pickups = Psc_Pickup_Persons::distinct_for_children(array_keys($psc_pickup_map ?? array())); ?>
      <?php if ($psc_sibling_pickups): ?>
      <div style="grid-column: 1 / -1;">
        <label for="psc-new-copy-pickups"><input id="psc-new-copy-pickups" type="checkbox" name="new_copy_pickups" value="1" checked aria-describedby="psc-new-copy-pickups-help" data-testid="add-child-copy-pickups"> <strong style="font-weight:600;"><?php esc_html_e('Reprendre les personnes autorisées de la fratrie', 'periscolaire-registration'); ?></strong></label>
        <p class="psc-portal-field-help" id="psc-new-copy-pickups-help"><?php
          echo esc_html(sprintf(
              /* translators: %s: liste des personnes autorisées (prénom nom), séparées par des virgules */
              __('Personnes déjà autorisées à récupérer ses frères et sœurs à la garderie du soir : %s. Vous pourrez ensuite modifier sa liste dans « Habilitations ».', 'periscolaire-registration'),
              implode(', ', array_map(function ($p) { return trim($p->prenom . ' ' . $p->nom); }, $psc_sibling_pickups))
          ));
        ?></p>
      </div>
      <?php endif; ?>
    </div>
    <button type="submit" class="psc-portal-btn-gold"><?php esc_html_e('Ajouter', 'periscolaire-registration'); ?></button>
  </form>
</div>
<script>
(function () {
    'use strict';
    var toggle = document.getElementById('psc-new-food-allergy-toggle');
    var field = document.getElementById('psc-new-food-allergy-field');
    var textarea = document.getElementById('psc-new-food-allergies');
    var consent = document.getElementById('psc-new-food-allergy-consent');
    if (!toggle || !field) return;
    toggle.addEventListener('change', function () {
        field.hidden = !toggle.checked;
        if (!toggle.checked) {
            textarea.value = '';
            if (consent) consent.checked = false;
        } else {
            textarea.required = true;
            if (consent) consent.required = true;
        }
    });
    var form = toggle.closest('form');
    form.addEventListener('submit', function (e) {
        if (!toggle.checked) {
            textarea.disabled = true;
            if (consent) consent.disabled = true;
        }
    });
})();
</script>
