<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap psc-admin">
<h1><?php esc_html_e('Familles', 'periscolaire-registration'); ?></h1>

<?php
$psc_notices = array(
    'request_deleted' => array('success', __('Demande en attente de confirmation supprimée.', 'periscolaire-registration')),
    'request_not_unverified' => array('error', __('Cette demande n’est plus en attente de confirmation. Actualisez la liste des familles.', 'periscolaire-registration')),
    'request_delete_failed' => array('error', __('La suppression de la demande a échoué.', 'periscolaire-registration')),
    'added'       => array('success', __('Famille enregistrée. Vous pouvez maintenant lui envoyer son lien d\'accès.', 'periscolaire-registration')),
    'exists'      => array('error', __('Cette adresse e-mail est déjà enregistrée.', 'periscolaire-registration')),
    'invalid'     => array('error', __('Adresse e-mail invalide.', 'periscolaire-registration')),
    'not_found'   => array('error', __('Famille introuvable : elle a peut-être été supprimée. Actualisez la liste.', 'periscolaire-registration')),
    'busy'        => array('error', __('Enregistrement momentanément impossible, merci de réessayer.', 'periscolaire-registration')),
    'save_failed' => array('error', __('Enregistrement impossible : rien n’a été modifié. Réessayez, puis prévenez l’administrateur du site si le problème persiste.', 'periscolaire-registration')),
    'crypto_failed' => array('error', __('Le chiffrement des données bancaires a échoué : enregistrement refusé.', 'periscolaire-registration')),
    'crypto_unavailable' => array('error', __('Aucune primitive de chiffrement disponible sur le serveur : enregistrement refusé. Contactez l\'hébergeur (extension sodium ou OpenSSL requise).', 'periscolaire-registration')),
    'link_sent'   => array('success', __("Lien d'accès envoyé.", 'periscolaire-registration')),
    'mail_failed' => array('error', __("L'envoi a échoué. Vérifiez la configuration e-mail du site (une extension SMTP est souvent nécessaire).", 'periscolaire-registration')),
    'deactivated' => array('success', __('Famille désactivée : elle ne peut plus se connecter ni recevoir d’e-mails, et ses sessions et liens de connexion en cours sont révoqués. Elle reste facturée et les repas de ses enfants restent commandés ; pour qu’un enfant quitte le service, utilisez « Marquer sorti » dans l’écran Enfants.', 'periscolaire-registration')),
    'reactivated' => array('success', __('Famille réactivée.', 'periscolaire-registration')),
    'updated'     => array('success', __('Informations de la famille mises à jour.', 'periscolaire-registration')),
    'bad_country' => array('error', __('Pays du titulaire invalide : utilisez un code ISO de deux lettres.', 'periscolaire-registration')),
    'bad_iban'    => array('error', __('IBAN invalide ou hors zone SEPA : le prélèvement est impossible.', 'periscolaire-registration')),
    'bad_bic'     => array('error', __('BIC invalide.', 'periscolaire-registration')),
    'bad_code_postal' => array('error', __('Code postal invalide.', 'periscolaire-registration')),
    'no_mandate'  => array('error', __('Prélèvement impossible : cette famille n’a pas de mandat SEPA accepté. Rien n’a été enregistré.', 'periscolaire-registration')),
    'family_deleted' => array('success', __('Famille supprimée définitivement, avec ses enfants, inscriptions et justificatifs. Elle n’avait aucune facture à conserver.', 'periscolaire-registration')),
    'family_anonymized' => array('success', __('Famille supprimée : enfants, inscriptions, justificatifs et échanges effacés. Ses factures sont conservées au titre de l’obligation comptable, et la fiche reste dans la liste sous une identité anonymisée pour qu’elles restent rattachées.', 'periscolaire-registration')),
    'impersonation_stopped' => array('success', __('Consultation terminée.', 'periscolaire-registration')),
    'anonymized_locked' => array('error', __('Cette fiche a été anonymisée à la suppression de la famille : elle ne sert plus qu’à rattacher ses factures conservées et ne peut être ni modifiée ni réactivée.', 'periscolaire-registration')),
);
psc_admin_notice_map($psc_notices, $psc_msg); ?>

<div class="psc-box">
<p>
  <?php esc_html_e('Les familles ne sont', 'periscolaire-registration'); ?>
  <strong><?php esc_html_e('pas', 'periscolaire-registration'); ?></strong>
  <?php esc_html_e("des comptes WordPress : elles accèdent au formulaire via un lien envoyé par e-mail, sans mot de passe. Enregistrez ici les adresses communiquées par les familles, puis rattachez-leur les enfants depuis l'écran « Enfants ».", 'periscolaire-registration'); ?>
</p>
</div>

<?php if (!empty($edit_parent)): ?>
<div class="psc-box">
<h2><?php esc_html_e('Modifier —', 'periscolaire-registration'); ?> <?php echo esc_html($edit_parent->nom ?: $edit_parent->email); ?></h2>
<?php if ($edit_parent->active && current_user_can('psc_impersonate_family')): ?>
<p><a class="button button-secondary" data-testid="impersonate-open-<?php echo (int) $edit_parent->id; ?>"
      href="<?php echo esc_url(add_query_arg(array('page' => 'psc_impersonate', 'family_id' => (int) $edit_parent->id), admin_url('admin.php'))); ?>"><?php esc_html_e('Voir son espace', 'periscolaire-registration'); ?></a>
<a class="button button-secondary" data-testid="conversation-new-<?php echo (int) $edit_parent->id; ?>"
   href="<?php echo esc_url(add_query_arg(array('page' => 'psc_conversations', 'psc_new_family' => (int) $edit_parent->id), admin_url('admin.php')) . '#psc-conversation-new'); ?>"><?php esc_html_e('Nouvelle conversation', 'periscolaire-registration'); ?></a></p>
<?php endif; ?>
<?php if (current_user_can('psc_view_audit')): ?>
<p><a class="button button-secondary" data-testid="audit-view-<?php echo (int) $edit_parent->id; ?>"
      href="<?php echo esc_url(add_query_arg(array('page' => 'psc_audit', 'famille_id' => (int) $edit_parent->id), admin_url('admin.php'))); ?>"><?php esc_html_e('Voir le journal de cette famille', 'periscolaire-registration'); ?></a></p>
<?php endif; ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<?php wp_nonce_field('psc_edit_parent'); ?>
<input type="hidden" name="action" value="psc_edit_parent">
<input type="hidden" name="id" value="<?php echo esc_attr($edit_parent->id); ?>">
<table class="form-table">
<tr><th scope="row"><label for="psc-edit-nom"><?php esc_html_e('Nom de la famille', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-nom" type="text" name="nom" class="regular-text" maxlength="190"
    value="<?php echo esc_attr($edit_parent->nom ?? ''); ?>"></td></tr>
<tr><th scope="row"><label for="psc-edit-adresse"><?php esc_html_e('Adresse', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-adresse" type="text" name="adresse" class="large-text" maxlength="255"
    value="<?php echo esc_attr($edit_parent->adresse ?? ''); ?>"></td></tr>
<tr><th scope="row"><label for="psc-edit-cp"><?php esc_html_e('Code postal', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-cp" type="text" name="code_postal" class="small-text" maxlength="10"
    pattern="[0-9]{5}" title="<?php esc_attr_e('Format attendu : 5 chiffres.', 'periscolaire-registration'); ?>"
    value="<?php echo esc_attr($edit_parent->code_postal ?? ''); ?>"></td></tr>
<tr><th scope="row"><label for="psc-edit-ville"><?php esc_html_e('Ville', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-ville" type="text" name="ville" class="regular-text" maxlength="100"
    value="<?php echo esc_attr($edit_parent->ville ?? ''); ?>"></td></tr>
<?php if (current_user_can('psc_manage_billing')):
    $psc_mandate_ok = Psc_Admin_Familles::has_sepa_mandate($edit_parent);
    $psc_mandate_error = $psc_msg === 'no_mandate'; ?>
<tr><th scope="row"><?php esc_html_e('Mode de paiement', 'periscolaire-registration'); ?></th>
<td><fieldset aria-describedby="psc-edit-payment-mode-help<?php echo $psc_mandate_error ? ' psc-edit-payment-mode-error' : ''; ?>" data-testid="edit-parent-payment-mode"><legend class="screen-reader-text"><?php esc_html_e('Mode de paiement', 'periscolaire-registration'); ?></legend>
    <label><input type="radio" name="payment_mode" value="autre" <?php checked(($edit_parent->payment_mode ?? 'autre') !== 'prelevement'); ?>> <?php esc_html_e('Chèque ou espèces', 'periscolaire-registration'); ?></label><br>
    <label><input type="radio" name="payment_mode" value="prelevement" <?php checked(($edit_parent->payment_mode ?? 'autre') === 'prelevement'); ?><?php echo $psc_mandate_error ? ' aria-invalid="true" autofocus' : ''; ?>> <?php esc_html_e('Prélèvement automatique (SEPA)', 'periscolaire-registration'); ?></label>
</fieldset>
<?php if ($psc_mandate_error): ?>
<p id="psc-edit-payment-mode-error" class="notice notice-error inline" data-testid="edit-parent-no-mandate"><?php esc_html_e('Le prélèvement exige un mandat SEPA accepté par la famille : IBAN, référence unique de mandat (RUM) et date d’acceptation. La famille l’accepte elle-même dans « Mon profil » de son espace (envoyez-lui son lien d’accès si besoin) ; la mairie ne peut pas le faire à sa place.', 'periscolaire-registration'); ?></p>
<?php endif; ?>
<p class="description" id="psc-edit-payment-mode-help"><?php echo $psc_mandate_ok
    /* translators: %s: date d'acceptation du mandat SEPA (jj/mm/aaaa). */
    ? esc_html(sprintf(__('Mandat SEPA accepté par la famille le %s.', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime((string) $edit_parent->sepa_reglement_accepted_at))))
    : esc_html__('Aucun mandat SEPA accepté : le prélèvement ne peut être choisi qu’après son acceptation par la famille, dans « Mon profil » de son espace.', 'periscolaire-registration'); ?></p></td></tr>
<?php else: ?>
<tr><th scope="row"><?php esc_html_e('Mode de paiement', 'periscolaire-registration'); ?></th>
<td data-testid="edit-parent-payment-mode-readonly"><?php echo ($edit_parent->payment_mode ?? 'autre') === 'prelevement' ? esc_html__('Prélèvement automatique (SEPA)', 'periscolaire-registration') : esc_html__('Chèque ou espèces', 'periscolaire-registration'); ?>
<p class="description"><?php esc_html_e('Le mode de paiement n’est modifiable qu’avec l’habilitation « Facturation et prélèvements ».', 'periscolaire-registration'); ?></p></td></tr>
<?php endif; ?>
<tr><th scope="row"><?php esc_html_e('Menus de la cantine', 'periscolaire-registration'); ?></th>
<td><input type="checkbox" id="psc-edit-menu-emails" name="menu_emails" value="1" aria-describedby="psc-edit-menu-emails-help" data-testid="edit-parent-menu-emails" <?php checked((int) ($edit_parent->menu_emails ?? 1), 1); ?>>
<label for="psc-edit-menu-emails"><?php esc_html_e('Envoyer le menu par e-mail à cette famille', 'periscolaire-registration'); ?></label>
<p class="description" id="psc-edit-menu-emails-help"><?php esc_html_e('La famille peut aussi changer ce choix depuis « Mon profil » ou le lien en bas de chaque e-mail de menu.', 'periscolaire-registration'); ?></p></td></tr>
<?php
// IBAN jamais pré-rempli en clair (RGPD-07) ; données bancaires modifiables
// avec la seule habilitation « Facturation et prélèvements ».
$psc_masked_iban = psc_read_iban($edit_parent) !== '' ? psc_mask_iban(psc_read_iban($edit_parent)) : '';
if (current_user_can('psc_manage_billing')): ?>
<tr><th scope="row"><label for="psc-edit-sepa-titulaire"><?php esc_html_e('Titulaire du compte', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-sepa-titulaire" type="text" name="sepa_titulaire" class="regular-text" maxlength="190"
    value="<?php echo esc_attr($edit_parent->sepa_titulaire ?? ''); ?>"></td></tr>
<tr><th scope="row"><label for="psc-edit-sepa-adresse"><?php esc_html_e('Adresse du titulaire', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-sepa-adresse" type="text" name="sepa_adresse" class="large-text" maxlength="255"
    value="<?php echo esc_attr($edit_parent->sepa_adresse ?? ''); ?>"></td></tr>
<tr><th scope="row"><label for="psc-edit-sepa-cp"><?php esc_html_e('Code postal (titulaire)', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-sepa-cp" type="text" name="sepa_code_postal" class="small-text" maxlength="10"
    pattern="[0-9]{5}" title="<?php esc_attr_e('Format attendu : 5 chiffres.', 'periscolaire-registration'); ?>"
    value="<?php echo esc_attr($edit_parent->sepa_code_postal ?? ''); ?>"></td></tr>
<tr><th scope="row"><label for="psc-edit-sepa-ville"><?php esc_html_e('Ville (titulaire)', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-sepa-ville" type="text" name="sepa_ville" class="regular-text" maxlength="100"
    value="<?php echo esc_attr($edit_parent->sepa_ville ?? ''); ?>"></td></tr>
<tr><th scope="row"><label for="psc-edit-sepa-country"><?php esc_html_e('Pays de résidence du titulaire', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-sepa-country" type="text" name="sepa_country" maxlength="2" pattern="[A-Za-z]{2}" required class="small-text" value="<?php echo esc_attr($edit_parent->sepa_country ?? 'FR'); ?>">
<p class="description"><?php esc_html_e('Code ISO : FR pour la France. Indiquez le pays de l’adresse du titulaire, même si sa banque est à l’étranger.', 'periscolaire-registration'); ?></p></td></tr>
<tr><th scope="row"><label for="psc-edit-sepa-iban"><?php esc_html_e('IBAN', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-sepa-iban" type="text" name="sepa_iban" data-bank-validation="iban" data-bank-error="<?php esc_attr_e('IBAN invalide ou hors zone SEPA : vérifiez le pays, la longueur, les caractères et les chiffres de contrôle.', 'periscolaire-registration'); ?>" class="large-text" maxlength="42"
    value="" aria-describedby="psc-edit-sepa-iban-help" placeholder="<?php echo esc_attr($psc_masked_iban !== '' ? $psc_masked_iban : 'FR76 XXXX XXXX XXXX XXXX XXXX XXX'); ?>" autocomplete="off">
<p class="description" id="psc-edit-sepa-iban-help"><?php echo esc_html($psc_masked_iban !== ''
    /* translators: %s: IBAN masqué */
    ? sprintf(__('IBAN enregistré : %s. Laissez vide pour le conserver ; saisissez un nouvel IBAN pour le remplacer.', 'periscolaire-registration'), $psc_masked_iban)
    : __('Aucun IBAN enregistré.', 'periscolaire-registration')); ?></p></td></tr>
<tr><th scope="row"><label for="psc-edit-sepa-bic"><?php esc_html_e('BIC', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-edit-sepa-bic" type="text" name="sepa_bic" data-bank-validation="bic" data-bank-error="<?php esc_attr_e('Le BIC doit contenir 8 ou 11 caractères : 6 lettres, puis 2 ou 5 lettres ou chiffres.', 'periscolaire-registration'); ?>" class="regular-text" maxlength="11"
    value="<?php echo esc_attr($edit_parent->sepa_bic ?? ''); ?>" placeholder="XXXXFRPPXXX"></td></tr>
<?php if ($psc_masked_iban !== '' || !empty($edit_parent->sepa_bic) || !empty($edit_parent->sepa_titulaire)): ?>
<tr><th scope="row"><?php esc_html_e('Suppression', 'periscolaire-registration'); ?></th>
<td><input type="checkbox" id="psc-edit-sepa-supprimer" name="sepa_supprimer" value="1" aria-describedby="psc-edit-sepa-supprimer-help">
<label for="psc-edit-sepa-supprimer"><?php esc_html_e('Supprimer les coordonnées bancaires', 'periscolaire-registration'); ?></label>
<p class="description" id="psc-edit-sepa-supprimer-help"><?php esc_html_e('Efface l’IBAN, le BIC, le titulaire et son adresse, et repasse la famille en paiement par chèque ou espèces. Les champs bancaires ci-dessus sont alors ignorés.', 'periscolaire-registration'); ?></p></td></tr>
<?php endif; ?>
<?php else: ?>
<tr><th scope="row"><?php esc_html_e('Prélèvement SEPA', 'periscolaire-registration'); ?></th>
<td>
  <dl class="psc-readonly-sepa">
    <dt><?php esc_html_e('Titulaire du compte', 'periscolaire-registration'); ?></dt><dd><?php echo esc_html($edit_parent->sepa_titulaire ?: '—'); ?></dd>
    <dt><?php esc_html_e('IBAN', 'periscolaire-registration'); ?></dt><dd><?php echo esc_html($psc_masked_iban !== '' ? $psc_masked_iban : '—'); ?></dd>
    <dt><?php esc_html_e('BIC', 'periscolaire-registration'); ?></dt><dd><?php echo esc_html($edit_parent->sepa_bic ?: '—'); ?></dd>
  </dl>
  <p class="description"><?php esc_html_e('Les coordonnées bancaires ne sont modifiables qu’avec l’habilitation « Facturation et prélèvements ».', 'periscolaire-registration'); ?></p>
</td></tr>
<?php endif; ?>
<?php if (!empty($edit_parent->sepa_mandate_ref)): ?>
<tr><th scope="row"><?php esc_html_e('Référence du mandat SEPA', 'periscolaire-registration'); ?></th><td><code><?php echo esc_html($edit_parent->sepa_mandate_ref); ?></code></td></tr>
<?php endif; ?>
</table>
<?php submit_button(__('Enregistrer les modifications', 'periscolaire-registration')); ?>
</form>
</div>

<div class="psc-box">
<h2><?php esc_html_e('Consultations de l’espace famille', 'periscolaire-registration'); ?></h2>
<table class="widefat striped">
<caption class="screen-reader-text"><?php esc_html_e('Les 20 dernières consultations de cet espace famille par la mairie', 'periscolaire-registration'); ?></caption>
<thead><tr>
  <th scope="col"><?php esc_html_e('Agent', 'periscolaire-registration'); ?></th>
  <th scope="col"><?php esc_html_e('Début', 'periscolaire-registration'); ?></th>
  <th scope="col"><?php esc_html_e('Durée', 'periscolaire-registration'); ?></th>
  <th scope="col"><?php esc_html_e('Motif', 'periscolaire-registration'); ?></th>
  <th scope="col"><?php esc_html_e('Fin', 'periscolaire-registration'); ?></th>
</tr></thead>
<tbody>
<?php if (empty($impersonation_history)): ?>
<tr><td colspan="5"><?php esc_html_e('Aucune consultation enregistrée.', 'periscolaire-registration'); ?></td></tr>
<?php else:
    $psc_motif_labels = array(
        'reclamation' => __('Problème signalé par la famille', 'periscolaire-registration'),
        'verification' => __('Vérification avant de répondre', 'periscolaire-registration'),
        'autre' => __('Autre', 'periscolaire-registration'),
    );
    $psc_end_labels = array(
        'manuel' => __('Terminée manuellement', 'periscolaire-registration'),
        'expiration' => __('Expiration', 'periscolaire-registration'),
        'deconnexion' => __('Déconnexion', 'periscolaire-registration'),
        'remplacee' => __('Remplacée', 'periscolaire-registration'),
        'revoquee' => __('Révoquée', 'periscolaire-registration'),
    );
    foreach ($impersonation_history as $psc_consultation):
        // ended_at et started_at en heure du site, expires_at en UTC.
        $psc_end_at = $psc_consultation->ended_at ?: min(get_date_from_gmt($psc_consultation->expires_at), current_time('mysql'));
        $psc_duration_minutes = max(0, (int) floor((strtotime($psc_end_at) - strtotime($psc_consultation->started_at)) / MINUTE_IN_SECONDS));
        $psc_duration = $psc_duration_minutes < 1
            ? __('Moins d’une minute', 'periscolaire-registration')
            : sprintf(_n('%d minute', '%d minutes', $psc_duration_minutes, 'periscolaire-registration'), $psc_duration_minutes);
        $psc_motif = isset($psc_motif_labels[$psc_consultation->motif_type]) ? $psc_motif_labels[$psc_consultation->motif_type] : $psc_consultation->motif_type;
        if ($psc_consultation->motif_type === 'autre' && $psc_consultation->motif_detail) $psc_motif .= ' — ' . $psc_consultation->motif_detail;
?>
<tr>
  <td><?php echo esc_html($psc_consultation->agent_name ?: ($psc_consultation->agent_login ?: __('Compte supprimé', 'periscolaire-registration'))); ?></td>
  <td><?php echo esc_html(date_i18n('d/m/Y H:i', strtotime($psc_consultation->started_at))); ?></td>
  <td><?php echo esc_html($psc_duration); ?></td>
  <td><?php echo esc_html($psc_motif); ?></td>
  <td><?php echo esc_html($psc_consultation->ended_at ? (isset($psc_end_labels[$psc_consultation->ended_reason]) ? $psc_end_labels[$psc_consultation->ended_reason] : $psc_consultation->ended_reason) : __('En cours', 'periscolaire-registration')); ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<?php endif; ?>

<div class="psc-box">
<h2><?php esc_html_e('Enregistrer une famille', 'periscolaire-registration'); ?></h2>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<?php wp_nonce_field('psc_add_parent'); ?>
<input type="hidden" name="action" value="psc_add_parent">
<table class="form-table">
<tr><th scope="row"><label for="psc-p-mail"><?php esc_html_e('Adresse e-mail', 'periscolaire-registration'); ?></label></th><td><input id="psc-p-mail" type="email" name="email" class="regular-text" required></td></tr>
<tr><th scope="row"><label for="psc-p-nom"><?php esc_html_e('Nom de la famille', 'periscolaire-registration'); ?></label></th><td><input id="psc-p-nom" type="text" name="nom" class="regular-text" maxlength="190" placeholder="<?php esc_attr_e('Facultatif', 'periscolaire-registration'); ?>"></td></tr>
</table>
<?php submit_button(__('Enregistrer la famille', 'periscolaire-registration')); ?>
</form>
</div>

<div class="psc-box">
<h2><?php esc_html_e('Familles enregistrées', 'periscolaire-registration'); ?></h2>
<table class="widefat striped">
<caption class="screen-reader-text"><?php esc_html_e('Familles enregistrées', 'periscolaire-registration'); ?></caption>
<thead><tr><th scope="col"><?php esc_html_e('Nom', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('E-mail', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Adresse', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Paiement', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Dernière connexion', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Statut', 'periscolaire-registration'); ?></th><th scope="col"><?php esc_html_e('Actions', 'periscolaire-registration'); ?></th></tr></thead>
<tbody>
<?php if (empty($parents) && empty($awaiting_confirmation)): ?>
<tr><td colspan="7"><?php esc_html_e('Aucune famille enregistrée.', 'periscolaire-registration'); ?></td></tr>
<?php else: foreach ($parents as $p): $psc_anonymized = Psc_Privacy::is_anonymized_parent($p); ?>
<tr>
<td><?php echo $p->nom ? esc_html($p->nom) : '—'; ?></td>
<td><?php echo esc_html($p->email); ?></td>
<td><?php echo esc_html(trim(($p->adresse ?? '') . ($p->code_postal ? ' — ' . $p->code_postal : '') . ($p->ville ? ' ' . $p->ville : ''))); ?></td>
<td>
  <?php if (($p->payment_mode ?? 'autre') === 'prelevement'): ?>
    <?php esc_html_e('Prélèvement', 'periscolaire-registration'); ?><br><small><?php echo esc_html($p->sepa_iban ? psc_mask_iban(psc_read_iban($p)) : '—'); ?></small>
  <?php else: ?>
    <?php esc_html_e('Chèque / espèces', 'periscolaire-registration'); ?>
  <?php endif; ?>
</td>
<td><?php echo $p->last_login ? esc_html(date_i18n('d/m/Y H:i', strtotime($p->last_login))) : '<em>' . esc_html__('jamais', 'periscolaire-registration') . '</em>'; ?></td>
<td><?php echo $p->active ? '<span class="psc-active">' . esc_html__('Actif', 'periscolaire-registration') . '</span>' : '<em>' . ($psc_anonymized ? esc_html__('anonymisée (factures conservées)', 'periscolaire-registration') : esc_html__('désactivé', 'periscolaire-registration')) . '</em>'; ?></td>
<td>
  <?php if ($psc_anonymized): ?>
  <span class="description"><?php esc_html_e('Aucune action : fiche conservée pour ses factures.', 'periscolaire-registration'); ?></span>
  <?php else: ?>
  <a href="<?php echo esc_url(add_query_arg(array('page' => 'psc_parents', 'edit' => $p->id), admin_url('admin.php'))); ?>"
     class="button"><?php esc_html_e('Éditer', 'periscolaire-registration'); ?></a>
  <?php if ($p->active): ?>
  <?php if (current_user_can('psc_impersonate_family')): ?>
  <a href="<?php echo esc_url(add_query_arg(array('page' => 'psc_impersonate', 'family_id' => (int) $p->id), admin_url('admin.php'))); ?>"
     class="button" data-testid="impersonate-open-<?php echo (int) $p->id; ?>"><?php esc_html_e('Voir son espace', 'periscolaire-registration'); ?></a>
  <?php endif; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
    <?php wp_nonce_field('psc_send_link'); ?>
    <input type="hidden" name="action" value="psc_send_link">
    <input type="hidden" name="id" value="<?php echo esc_attr($p->id); ?>">
    <button class="button button-primary"><?php esc_html_e("Envoyer le lien d'accès", 'periscolaire-registration'); ?></button>
  </form>
  <?php endif; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
        onsubmit="return confirm('<?php echo $p->active ? esc_js(__("Désactiver cette famille ? Elle ne pourra plus se connecter ni recevoir d'e-mails (menus, factures). Elle reste facturée, prélèvements compris, et les repas de ses enfants restent commandés. Pour qu'un enfant quitte le service, utilisez plutôt « Marquer sorti » dans l'écran Enfants.", 'periscolaire-registration')) : esc_js(__('Réactiver cette famille ?', 'periscolaire-registration')); ?>');">
    <?php wp_nonce_field('psc_toggle_parent'); ?>
    <input type="hidden" name="action" value="psc_toggle_parent">
    <input type="hidden" name="id" value="<?php echo esc_attr($p->id); ?>">
    <button class="button"><?php echo $p->active ? esc_html__('Désactiver', 'periscolaire-registration') : esc_html__('Réactiver', 'periscolaire-registration'); ?></button>
  </form>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
        onsubmit="return confirm('<?php echo esc_js(__("Supprimer définitivement cette famille : ses enfants, leurs inscriptions et déclarations, justificatifs d'assurance, personnes autorisées et échanges ? Ses factures sont conservées, et sa fiche anonymisée s'il en existe. Générez d'abord la facture du mois en cours : les déclarations non encore facturées seront perdues. Cette action est irréversible.", 'periscolaire-registration')); ?>');">
    <?php wp_nonce_field('psc_delete_family'); ?>
    <input type="hidden" name="action" value="psc_delete_family">
    <input type="hidden" name="id" value="<?php echo esc_attr($p->id); ?>">
    <button class="button button-link-delete"><?php esc_html_e('Supprimer', 'periscolaire-registration'); ?></button>
  </form>
  <?php endif; ?>
</td>
</tr>
<?php endforeach; endif; ?>
<?php foreach ($awaiting_confirmation as $request): ?>
<tr>
<td><?php echo esc_html(trim($request->prenom . ' ' . $request->nom) ?: '—'); ?></td>
<td><?php echo esc_html($request->email); ?></td>
<td><?php echo esc_html(trim($request->adresse . ' ' . $request->code_postal . ' ' . $request->ville)); ?></td>
<td><?php echo $request->payment_mode === 'prelevement' ? esc_html__('Prélèvement', 'periscolaire-registration') : esc_html__('Chèque / espèces', 'periscolaire-registration'); ?></td>
<td><em><?php esc_html_e('jamais', 'periscolaire-registration'); ?></em></td>
<td><strong style="color:#996800"><?php esc_html_e('Attente de confirmation', 'periscolaire-registration'); ?></strong><br><small><?php echo esc_html(sprintf(__('Demande déposée le %s', 'periscolaire-registration'), date_i18n('d/m/Y H:i', strtotime($request->created_at)))); ?></small></td>
<td><span class="description"><?php esc_html_e('Le parent doit confirmer son adresse e-mail pour poursuivre son inscription.', 'periscolaire-registration'); ?></span>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('<?php echo esc_js(__('Supprimer définitivement cette demande et ses justificatifs ? Le lien de confirmation ne sera plus utilisable.', 'periscolaire-registration')); ?>');">
    <?php wp_nonce_field('psc_delete_request'); ?>
    <input type="hidden" name="action" value="psc_delete_request">
    <input type="hidden" name="source" value="families">
    <input type="hidden" name="id" value="<?php echo esc_attr($request->id); ?>">
    <button class="button button-link-delete"><?php esc_html_e('Supprimer', 'periscolaire-registration'); ?></button>
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
