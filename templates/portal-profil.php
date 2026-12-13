<?php if (!defined('ABSPATH')) exit; ?>
<div class="psc-portal-eyebrow"><?php esc_html_e('Famille', 'periscolaire-registration'); ?></div>
<h1 class="psc-portal-h1" data-testid="profil-title"><?php esc_html_e('Mon profil', 'periscolaire-registration'); ?></h1>
<p class="psc-portal-intro"><?php esc_html_e('État civil, coordonnées et adresse du foyer. Ces informations ne concernent que vous — la fiche de chaque enfant se modifie depuis "Mes enfants".', 'periscolaire-registration'); ?></p>

<?php if (!empty($parent->pending_email)): ?>
<p class="psc-notice psc-notice-ok" data-testid="profil-pending-email">
  <?php esc_html_e('Adresse en attente de confirmation :', 'periscolaire-registration'); ?> <strong><?php echo esc_html($parent->pending_email); ?></strong>.
  <?php esc_html_e("Vérifiez votre boîte mail pour l'activer.", 'periscolaire-registration'); ?>
</p>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:24px;">
  <?php wp_nonce_field('psc_cancel_email_change'); psc_parent_nonce_field('psc_cancel_email_change'); ?>
  <input type="hidden" name="action" value="psc_cancel_email_change">
  <button type="submit" class="psc-portal-btn-sm" data-testid="profil-cancel-email-change"><?php esc_html_e('Annuler ce changement', 'periscolaire-registration'); ?></button>
</form>
<?php endif; ?>

<?php
// FAM-06 : champs refusés au dernier envoi (le serveur les renvoie dans
// psc_champs), vidés comme à la saisie, signalés et reliés au champ.
$psc_profil_missing = array();
if (($psc_msg ?? '') === 'profil_incomplete') {
    $psc_profil_missing = array_values(array_intersect(
        array('prenom', 'nom', 'adresse', 'code_postal', 'ville'),
        explode(',', sanitize_text_field(wp_unslash($_GET['psc_champs'] ?? '')))
    ));
}
$psc_profil_errors = array(
    'prenom'      => __('Le prénom est obligatoire.', 'periscolaire-registration'),
    'nom'         => __('Le nom est obligatoire.', 'periscolaire-registration'),
    'adresse'     => __('L’adresse est obligatoire.', 'periscolaire-registration'),
    'code_postal' => __('Le code postal est obligatoire.', 'periscolaire-registration'),
    'ville'       => __('La ville est obligatoire.', 'periscolaire-registration'),
);
$psc_profil_attrs = function ($key) use ($psc_profil_missing) {
    if (!in_array($key, $psc_profil_missing, true)) return ' required';
    return ' required aria-invalid="true" aria-describedby="psc-profil-' . esc_attr($key) . '-error"'
        . ($key === $psc_profil_missing[0] ? ' autofocus' : '');
};
$psc_profil_value = function ($key, $value) use ($psc_profil_missing) {
    return in_array($key, $psc_profil_missing, true) ? '' : (string) $value;
};
$psc_profil_error = function ($key) use ($psc_profil_missing, $psc_profil_errors) {
    if (!in_array($key, $psc_profil_missing, true)) return;
    echo '<p id="psc-profil-' . esc_attr($key) . '-error" class="psc-portal-field-error" data-testid="profil-error-' . esc_attr($key) . '">' . esc_html($psc_profil_errors[$key]) . '</p>';
};
?>
<div class="psc-portal-panel">
  <div class="psc-portal-panel-title"><?php esc_html_e('État civil', 'periscolaire-registration'); ?></div>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="psc-portal-profile-form" data-testid="profil-form">
    <?php wp_nonce_field('psc_parent_update_profile'); psc_parent_nonce_field('psc_parent_update_profile'); ?>
    <input type="hidden" name="action" value="psc_parent_update_profile">
    <p class="psc-portal-field-help"><?php esc_html_e('Les champs marqués d’un astérisque (*) sont obligatoires.', 'periscolaire-registration'); ?></p>

    <div class="psc-portal-field-grid">
      <div>
        <label class="psc-portal-field-label" for="psc-profil-prenom"><?php esc_html_e('Prénom', 'periscolaire-registration'); ?> <span class="psc-req" aria-hidden="true">*</span></label>
        <input id="psc-profil-prenom" type="text" name="profil_prenom" value="<?php echo esc_attr($psc_profil_value('prenom', $parent->prenom)); ?>" maxlength="190" autocomplete="given-name" class="psc-portal-field-underline"<?php echo $psc_profil_attrs('prenom'); ?>>
        <?php $psc_profil_error('prenom'); ?>
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-profil-nom"><?php esc_html_e('Nom', 'periscolaire-registration'); ?> <span class="psc-req" aria-hidden="true">*</span></label>
        <input id="psc-profil-nom" type="text" name="profil_nom" value="<?php echo esc_attr($psc_profil_value('nom', $parent->nom)); ?>" maxlength="190" autocomplete="family-name" class="psc-portal-field-underline"<?php echo $psc_profil_attrs('nom'); ?>>
        <?php $psc_profil_error('nom'); ?>
      </div>
    </div>

    <div class="psc-portal-panel-title" style="margin-top:28px;"><?php esc_html_e('Coordonnées', 'periscolaire-registration'); ?></div>
    <div class="psc-portal-field-grid">
      <div>
        <label class="psc-portal-field-label" for="psc-profil-tel-mobile"><?php esc_html_e('Téléphone mobile', 'periscolaire-registration'); ?></label>
        <input id="psc-profil-tel-mobile" type="tel" name="profil_tel_mobile" value="<?php echo esc_attr($parent->telephone_mobile); ?>" maxlength="40" pattern="<?php echo esc_attr(psc_tel_pattern()); ?>" title="<?php esc_attr_e('Format attendu : 06 12 34 56 78 ou +33 6 12 34 56 78.', 'periscolaire-registration'); ?>" class="psc-portal-field-underline">
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-profil-tel-fixe"><?php esc_html_e('Téléphone fixe', 'periscolaire-registration'); ?></label>
        <input id="psc-profil-tel-fixe" type="tel" name="profil_tel_fixe" value="<?php echo esc_attr($parent->telephone_fixe); ?>" maxlength="40" pattern="<?php echo esc_attr(psc_tel_pattern()); ?>" title="<?php esc_attr_e('Format attendu : 06 12 34 56 78 ou +33 6 12 34 56 78.', 'periscolaire-registration'); ?>" class="psc-portal-field-underline">
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-profil-email"><?php esc_html_e('Adresse e-mail', 'periscolaire-registration'); ?></label>
        <?php
        // SEC-02 : seule une session ouverte par l'adresse du titulaire peut
        // la changer (contrôle côté serveur dans Psc_Frontend_Profil).
        $psc_login_role = Psc_Parents::session_login_role();
        $psc_email_locked = $psc_login_role !== 'titulaire';
        ?>
        <input id="psc-profil-email" type="email" name="profil_email" value="<?php echo esc_attr($parent->email); ?>" maxlength="191" required class="psc-portal-field-underline"<?php echo $psc_email_locked ? ' readonly aria-describedby="psc-profil-email-help"' : ''; ?> data-testid="profil-email">
        <?php if ($psc_email_locked): ?>
        <p id="psc-profil-email-help" class="psc-portal-field-help" data-testid="profil-email-locked">
          <?php echo $psc_login_role === 'second'
              ? esc_html__('Adresse de connexion du titulaire : seul le titulaire peut la modifier, depuis une session ouverte avec cette adresse.', 'periscolaire-registration')
              : esc_html__('Pour modifier l’adresse de connexion, reconnectez-vous avec le lien envoyé à cette adresse.', 'periscolaire-registration'); ?>
        </p>
        <?php endif; ?>
      </div>
    </div>

    <div class="psc-portal-panel-title" style="margin-top:28px;"><?php esc_html_e('Adresse du foyer', 'periscolaire-registration'); ?></div>
    <div class="psc-portal-field-grid">
      <div>
        <label class="psc-portal-field-label" for="psc-profil-adresse"><?php esc_html_e('Adresse', 'periscolaire-registration'); ?> <span class="psc-req" aria-hidden="true">*</span></label>
        <input id="psc-profil-adresse" type="text" name="profil_adresse" value="<?php echo esc_attr($psc_profil_value('adresse', $parent->adresse)); ?>" maxlength="255" autocomplete="street-address" class="psc-portal-field-underline"<?php echo $psc_profil_attrs('adresse'); ?>>
        <?php $psc_profil_error('adresse'); ?>
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-profil-code-postal"><?php esc_html_e('Code postal', 'periscolaire-registration'); ?> <span class="psc-req" aria-hidden="true">*</span></label>
        <input id="psc-profil-code-postal" type="text" name="profil_code_postal" value="<?php echo esc_attr($psc_profil_value('code_postal', $parent->code_postal)); ?>" maxlength="10" pattern="[0-9]{5}" title="<?php esc_attr_e('Format attendu : 5 chiffres.', 'periscolaire-registration'); ?>" autocomplete="postal-code" inputmode="numeric" class="psc-portal-field-underline"<?php echo $psc_profil_attrs('code_postal'); ?>>
        <?php $psc_profil_error('code_postal'); ?>
      </div>
      <div>
        <label class="psc-portal-field-label" for="psc-profil-ville"><?php esc_html_e('Ville', 'periscolaire-registration'); ?> <span class="psc-req" aria-hidden="true">*</span></label>
        <input id="psc-profil-ville" type="text" name="profil_ville" value="<?php echo esc_attr($psc_profil_value('ville', $parent->ville)); ?>" maxlength="100" autocomplete="address-level2" class="psc-portal-field-underline"<?php echo $psc_profil_attrs('ville'); ?>>
        <?php $psc_profil_error('ville'); ?>
      </div>
    </div>

    <p style="margin-top:24px;"><button type="submit" class="psc-portal-btn-gold" data-testid="profil-submit"><?php esc_html_e('Enregistrer', 'periscolaire-registration'); ?></button></p>
  </form>
</div>

<?php if (isset($psc_family_impersonations) && is_array($psc_family_impersonations)): ?>
<div class="psc-portal-panel" data-testid="profil-impersonation-history">
  <div class="psc-portal-panel-title"><?php esc_html_e('Consultations de votre espace par la mairie', 'periscolaire-registration'); ?></div>
  <p class="psc-portal-intro"><?php esc_html_e('Retrouvez ici les consultations effectuées par la mairie au cours des 12 derniers mois. Le nom de l’agent et les informations techniques ne sont jamais affichés.', 'periscolaire-registration'); ?></p>

  <?php if (!$psc_family_impersonations): ?>
    <p data-testid="profil-impersonation-empty"><?php esc_html_e('La mairie n’a pas consulté votre espace au cours des 12 derniers mois.', 'periscolaire-registration'); ?></p>
  <?php else: ?>
    <div class="psc-portal-table-scroll">
      <table class="psc-portal-table">
        <caption class="screen-reader-text"><?php esc_html_e('Consultations de votre espace par la mairie au cours des 12 derniers mois', 'periscolaire-registration'); ?></caption>
        <thead>
          <tr>
            <th scope="col"><?php esc_html_e('Intervenant', 'periscolaire-registration'); ?></th>
            <th scope="col"><?php esc_html_e('Date', 'periscolaire-registration'); ?></th>
            <th scope="col"><?php esc_html_e('Motif', 'periscolaire-registration'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($psc_family_impersonations as $psc_family_impersonation): ?>
            <tr data-testid="profil-impersonation-row">
              <td><?php esc_html_e('La mairie', 'periscolaire-registration'); ?></td>
              <td><time datetime="<?php echo esc_attr(mysql2date('c', $psc_family_impersonation->started_at)); ?>"><?php echo esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $psc_family_impersonation->started_at)); ?></time></td>
              <td><?php echo esc_html(Psc_Impersonation::family_motif_label($psc_family_impersonation->motif_type)); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="psc-portal-panel" data-testid="profil-payment-panel">
  <div class="psc-portal-panel-title"><?php esc_html_e('Mode de paiement', 'periscolaire-registration'); ?></div>
  <?php if (($parent->payment_mode ?? 'autre') === 'prelevement'): ?>
    <div class="psc-wizard-payment-cards">
      <div class="psc-wizard-payment-card is-active" data-testid="profil-payment-prelevement-active">
        <div class="psc-wizard-payment-card-title"><?php esc_html_e('Prélèvement automatique (SEPA)', 'periscolaire-registration'); ?></div>
        <div class="psc-wizard-payment-card-sub">
          <?php esc_html_e('Actif', 'periscolaire-registration'); ?>
          <?php $psc_profile_iban = psc_read_iban($parent); if ($psc_profile_iban): ?>
            — <?php echo esc_html(psc_mask_iban($psc_profile_iban)); ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <p class="psc-portal-intro"><?php esc_html_e('Pour modifier vos coordonnées bancaires ou mettre fin au prélèvement, contactez la mairie.', 'periscolaire-registration'); ?></p>
  <?php else: ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-testid="profil-sepa-form">
      <?php wp_nonce_field('psc_parent_enable_sepa'); psc_parent_nonce_field('psc_parent_enable_sepa'); ?>
      <input type="hidden" name="action" value="psc_parent_enable_sepa">

      <p class="psc-portal-intro"><?php esc_html_e('Vous réglez actuellement vos factures par chèque ou espèces. Vous pouvez activer le prélèvement automatique.', 'periscolaire-registration'); ?></p>
      <div class="psc-wizard-payment-cards">
        <button type="button" class="psc-wizard-payment-card is-active" id="psc-profile-pm-autre" data-testid="profil-payment-autre-active" aria-pressed="true">
          <div class="psc-wizard-payment-card-title"><?php esc_html_e('Chèque ou espèces', 'periscolaire-registration'); ?></div>
          <div class="psc-wizard-payment-card-sub"><?php esc_html_e('Mode actuel', 'periscolaire-registration'); ?></div>
        </button>
        <button type="button" class="psc-wizard-payment-card" id="psc-profile-pm-prelevement" data-testid="profil-payment-enable-sepa" aria-pressed="false">
          <div class="psc-wizard-payment-card-title"><?php esc_html_e('Prélèvement automatique', 'periscolaire-registration'); ?></div>
          <div class="psc-wizard-payment-card-sub"><?php esc_html_e('Gratuit — prélevé le 5 du mois suivant', 'periscolaire-registration'); ?></div>
        </button>
      </div>

      <div id="psc-profile-sepa-panel" class="psc-wizard-sepa-panel" hidden data-testid="profil-sepa-fields">
        <div class="psc-wizard-sepa-creditor">
          <strong><?php esc_html_e('Créancier :', 'periscolaire-registration'); ?></strong> <?php echo esc_html(psc_billing_org_name()); ?>
          <?php $psc_profile_ics = get_option('psc_billing_org_ics', ''); if ($psc_profile_ics): ?>
            <br><strong><?php esc_html_e('Identifiant créancier SEPA (ICS) :', 'periscolaire-registration'); ?></strong> <?php echo esc_html($psc_profile_ics); ?>
          <?php endif; ?>
        </div>

        <div class="psc-wizard-field-grid" style="margin-top:16px;">
          <div>
            <label class="psc-portal-field-label" for="psc-profile-sepa-titulaire"><?php esc_html_e('Titulaire du compte à débiter', 'periscolaire-registration'); ?> <span class="psc-req">*</span></label>
            <input id="psc-profile-sepa-titulaire" class="psc-portal-field-underline" type="text" name="sepa_titulaire" maxlength="190" value="<?php echo esc_attr(trim($parent->prenom . ' ' . $parent->nom)); ?>" autocomplete="name" required>
          </div>
          <div>
            <label class="psc-portal-field-label" for="psc-profile-sepa-iban"><?php esc_html_e('IBAN', 'periscolaire-registration'); ?> <span class="psc-req">*</span></label>
            <input id="psc-profile-sepa-iban" class="psc-portal-field-underline" type="text" name="sepa_iban" data-bank-validation="iban" data-bank-error="<?php echo esc_attr__('IBAN invalide ou hors zone SEPA : vérifiez le pays, la longueur, les caractères et les chiffres de contrôle.', 'periscolaire-registration'); ?>" maxlength="42" placeholder="FR76 XXXX XXXX XXXX XXXX XXXX XXX" autocomplete="off" required>
          </div>
          <div>
            <label class="psc-portal-field-label" for="psc-profile-sepa-bic"><?php esc_html_e('BIC', 'periscolaire-registration'); ?> <span class="psc-req">*</span></label>
            <input id="psc-profile-sepa-bic" class="psc-portal-field-underline" type="text" name="sepa_bic" data-bank-validation="bic" data-bank-error="<?php echo esc_attr__('Le BIC doit contenir 8 ou 11 caractères : 6 lettres, puis 2 ou 5 lettres ou chiffres.', 'periscolaire-registration'); ?>" maxlength="11" placeholder="XXXXFRPPXXX" autocomplete="off" required>
          </div>
        </div>

        <label class="psc-wizard-same-address">
          <input type="checkbox" id="psc-profile-sepa-same-address"
                 data-address="<?php echo esc_attr($parent->adresse); ?>"
                 data-postcode="<?php echo esc_attr($parent->code_postal); ?>"
                 data-city="<?php echo esc_attr($parent->ville); ?>">
          <?php esc_html_e("Adresse du titulaire identique à l'adresse du foyer", 'periscolaire-registration'); ?>
        </label>

        <div class="psc-wizard-field-grid" style="margin-bottom:16px;">
          <div>
            <label class="psc-portal-field-label" for="psc-profile-sepa-adresse"><?php esc_html_e('Adresse du titulaire', 'periscolaire-registration'); ?></label>
            <input id="psc-profile-sepa-adresse" class="psc-portal-field-underline" type="text" name="sepa_adresse" maxlength="255" autocomplete="street-address">
          </div>
          <div style="display:flex;gap:12px;">
            <span style="flex:0 0 100px;">
              <label class="psc-portal-field-label" for="psc-profile-sepa-cp"><?php esc_html_e('Code postal', 'periscolaire-registration'); ?></label>
              <input id="psc-profile-sepa-cp" class="psc-portal-field-underline" type="text" name="sepa_code_postal" maxlength="10" pattern="[0-9]{5}" title="<?php esc_attr_e('Format attendu : 5 chiffres.', 'periscolaire-registration'); ?>" autocomplete="postal-code">
            </span>
            <span style="flex:1;">
              <label class="psc-portal-field-label" for="psc-profile-sepa-ville"><?php esc_html_e('Ville', 'periscolaire-registration'); ?></label>
              <input id="psc-profile-sepa-ville" class="psc-portal-field-underline" type="text" name="sepa_ville" maxlength="100" autocomplete="address-level2">
            </span>
          </div>
        </div>

        <p style="font-weight:600;font-size:13px;margin-bottom:8px;"><?php esc_html_e('Règlement concernant le prélèvement', 'periscolaire-registration'); ?></p>
        <div class="psc-wizard-reglement-box" tabindex="0">
          <?php echo psc_reglement_prelevement_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- texte échappé à la source ?>
        </div>
        <?php echo psc_reglement_pdf_link_html('reglement_prelevement'); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé à la source ?>
        <label class="psc-wizard-check-line">
          <input type="checkbox" name="sepa_reglement_accepted" value="1" data-testid="profil-sepa-accept" required>
          <?php esc_html_e("J'ai pris connaissance du règlement concernant le prélèvement automatique et je l'approuve, ainsi que du mandat SEPA autorisant la mairie à débiter le compte ci-dessus.", 'periscolaire-registration'); ?>
          <span class="psc-req">*</span>
        </label>
        <p style="margin-top:20px;"><button type="submit" class="psc-portal-btn-gold" data-testid="profil-sepa-submit"><?php esc_html_e('Activer le prélèvement automatique', 'periscolaire-registration'); ?></button></p>
      </div>
    </form>
  <?php endif; ?>
</div>

<div class="psc-portal-panel" data-testid="profil-email-prefs-panel">
  <div class="psc-portal-panel-title" id="psc-email-prefs-title"><?php esc_html_e('E-mails', 'periscolaire-registration'); ?></div>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" aria-labelledby="psc-email-prefs-title" data-testid="profil-email-prefs-form">
    <?php wp_nonce_field('psc_parent_update_email_prefs'); psc_parent_nonce_field('psc_parent_update_email_prefs'); ?>
    <input type="hidden" name="action" value="psc_parent_update_email_prefs">
    <label class="psc-wizard-check-line">
      <input type="checkbox" name="menu_emails" value="1" aria-describedby="psc-menu-emails-help" data-testid="profil-menu-emails"<?php checked((int) ($parent->menu_emails ?? 1), 1); ?>>
      <?php esc_html_e('Recevoir le menu de la cantine par e-mail quand la mairie le publie', 'periscolaire-registration'); ?>
    </label>
    <p id="psc-menu-emails-help" class="psc-portal-field-help"><?php esc_html_e('Envoyé à l’adresse de connexion du titulaire. Le menu reste consultable à tout moment dans l’onglet « Menu ».', 'periscolaire-registration'); ?></p>
    <p style="margin-top:16px;"><button type="submit" class="psc-portal-btn-gold" data-testid="profil-email-prefs-submit"><?php esc_html_e('Enregistrer', 'periscolaire-registration'); ?></button></p>
  </form>
</div>

<div class="psc-portal-panel">
  <div class="psc-portal-panel-title"><?php esc_html_e('Second parent (facultatif)', 'periscolaire-registration'); ?></div>
  <?php $psc_has_second_parent = Psc_Parents::has_second_parent($parent); ?>
  <button type="button" id="psc-add-second-parent" class="psc-wizard-add-pickup-btn" data-testid="profil-add-second-parent"<?php echo $psc_has_second_parent ? ' hidden' : ''; ?>><?php esc_html_e('+ Ajouter un second parent', 'periscolaire-registration'); ?></button>

  <div id="psc-second-parent-block" data-testid="profil-second-parent-block"<?php echo $psc_has_second_parent ? '' : ' hidden'; ?>>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-testid="profil-second-parent-form">
      <?php wp_nonce_field('psc_parent_update_second_parent'); psc_parent_nonce_field('psc_parent_update_second_parent'); ?>
      <input type="hidden" name="action" value="psc_parent_update_second_parent">
      <div class="psc-portal-field-grid">
        <div>
          <label class="psc-portal-field-label" for="psc-second-parent-prenom"><?php esc_html_e('Prénom', 'periscolaire-registration'); ?></label>
          <input id="psc-second-parent-prenom" type="text" name="second_parent_prenom" value="<?php echo esc_attr($parent->second_parent_prenom); ?>" maxlength="190" class="psc-portal-field-underline">
        </div>
        <div>
          <label class="psc-portal-field-label" for="psc-second-parent-nom"><?php esc_html_e('Nom', 'periscolaire-registration'); ?></label>
          <input id="psc-second-parent-nom" type="text" name="second_parent_nom" value="<?php echo esc_attr($parent->second_parent_nom); ?>" maxlength="190" class="psc-portal-field-underline">
        </div>
        <div>
          <label class="psc-portal-field-label" for="psc-second-parent-email"><?php esc_html_e('E-mail', 'periscolaire-registration'); ?></label>
          <input id="psc-second-parent-email" type="email" name="second_parent_email" value="<?php echo esc_attr($parent->second_parent_email); ?>" class="psc-portal-field-underline">
        </div>
        <div>
          <label class="psc-portal-field-label" for="psc-second-parent-telephone"><?php esc_html_e('Téléphone', 'periscolaire-registration'); ?></label>
          <input id="psc-second-parent-telephone" type="tel" name="second_parent_telephone" value="<?php echo esc_attr($parent->second_parent_telephone); ?>" maxlength="40" pattern="<?php echo esc_attr(psc_tel_pattern()); ?>" title="<?php esc_attr_e('Format attendu : 06 12 34 56 78 ou +33 6 12 34 56 78.', 'periscolaire-registration'); ?>" class="psc-portal-field-underline">
        </div>
      </div>
      <p style="margin-top:16px;"><button type="submit" class="psc-portal-btn-gold" data-testid="profil-second-parent-submit"><?php esc_html_e('Enregistrer', 'periscolaire-registration'); ?></button></p>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-testid="profil-second-parent-remove-form">
      <?php wp_nonce_field('psc_parent_remove_second_parent'); psc_parent_nonce_field('psc_parent_remove_second_parent'); ?>
      <input type="hidden" name="action" value="psc_parent_remove_second_parent">
      <button type="submit" class="psc-wizard-remove-pickup-btn" data-testid="profil-remove-second-parent" onclick="return confirm('<?php echo esc_js(__('Retirer le second parent ?', 'periscolaire-registration')); ?>');"><?php esc_html_e('Retirer', 'periscolaire-registration'); ?></button>
    </form>
  </div>
</div>
