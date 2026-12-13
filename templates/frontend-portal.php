<?php if (!defined('ABSPATH')) exit; ?>
<div class="psc-portal alignfull" data-testid="portal-root"<?php echo $psc_impersonation ? ' data-psc-readonly="1"' : ''; ?>>

  <?php if ($psc_impersonation): ?>
  <div class="psc-impersonation-banner" role="region" aria-label="<?php esc_attr_e('Mode consultation mairie', 'periscolaire-registration'); ?>" data-testid="impersonation-banner">
    <div class="psc-impersonation-banner-text">
      <span class="psc-impersonation-banner-icon" aria-hidden="true">&#128065;</span>
      <strong><?php esc_html_e('Lecture seule', 'periscolaire-registration'); ?></strong>
      <span><?php echo esc_html(sprintf(
          __('Vous consultez l’espace de la famille %1$s en lecture seule. Fin automatique à %2$s.', 'periscolaire-registration'),
          $parent->nom ?: $parent->email,
          wp_date('H:i', strtotime($psc_impersonation->expires_at . ' UTC'))
      )); ?></span>
    </div>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('psc_impersonate_stop'); ?>
      <input type="hidden" name="action" value="psc_impersonate_stop">
      <input type="hidden" name="family_id" value="<?php echo (int) $parent->id; ?>">
      <button type="submit" class="psc-impersonation-stop" data-testid="impersonation-stop"><?php esc_html_e('Quitter la consultation', 'periscolaire-registration'); ?></button>
    </form>
  </div>
  <p id="psc-readonly-live" class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true"></p>
  <?php endif; ?>

  <?php if (empty($parent->onboarding_seen_at)): ?>
  <div class="psc-portal-modal-overlay psc-onboarding-overlay" id="psc-onboarding-overlay" data-testid="onboarding-overlay">
    <div class="psc-portal-modal psc-onboarding-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Découverte de votre espace', 'periscolaire-registration'); ?>" tabindex="-1">
      <div class="psc-onboarding-dots" data-testid="onboarding-dots">
        <span class="psc-onboarding-dot is-active"></span>
        <span class="psc-onboarding-dot"></span>
        <span class="psc-onboarding-dot"></span>
        <span class="psc-onboarding-dot"></span>
        <span class="psc-onboarding-dot"></span>
      </div>

      <div class="psc-onboarding-step is-active" data-step="1">
        <p class="psc-portal-modal-title"><?php esc_html_e('Bienvenue dans votre espace famille', 'periscolaire-registration'); ?></p>
        <p class="psc-onboarding-text"><?php esc_html_e("Cet espace vous permet de gérer au quotidien la garderie, la cantine et les informations de vos enfants, sans avoir à contacter la mairie. Ce petit tour en 5 étapes vous montre l'essentiel.", 'periscolaire-registration'); ?></p>
      </div>

      <div class="psc-onboarding-step" data-step="2">
        <p class="psc-portal-modal-title"><?php esc_html_e('Planning', 'periscolaire-registration'); ?></p>
        <p class="psc-onboarding-text"><strong><?php if (psc_lock_hours() > 0): ?><?php echo esc_html(sprintf(__('Vous pouvez modifier le planning jusqu’à %s heures avant la date concernée.', 'periscolaire-registration'), psc_lock_hours())); ?><?php else: ?><?php esc_html_e('Vous pouvez modifier le planning sans délai de verrouillage.', 'periscolaire-registration'); ?><?php endif; ?></strong></p>
        <p class="psc-portal-text"><?php esc_html_e('Déclarez le rythme habituel de vos enfants pour toute l\'année scolaire, puis ajustez jour par jour quand un imprévu survient : chaque case est enregistrée immédiatement, sans bouton « Envoyer » à chercher. Vous pouvez aussi annuler rapidement une prestation depuis le tableau de bord si un jour ne convient plus.', 'periscolaire-registration'); ?></p>
      </div>

      <div class="psc-onboarding-step" data-step="3">
        <p class="psc-portal-modal-title"><?php esc_html_e('Mes enfants', 'periscolaire-registration'); ?></p>
        <p class="psc-onboarding-text"><?php esc_html_e("Ajoutez un enfant et déposez son justificatif d'assurance scolaire. Les personnes autorisées à venir le récupérer au départ de la", 'periscolaire-registration'); ?> <strong><?php esc_html_e('garderie du soir', 'periscolaire-registration'); ?></strong> <?php esc_html_e('se déclarent dans l’onglet « Habilitations » — vous et l’autre parent y figurez toujours automatiquement.', 'periscolaire-registration'); ?></p>
      </div>

      <div class="psc-onboarding-step" data-step="4">
        <p class="psc-portal-modal-title"><?php esc_html_e('Mon profil', 'periscolaire-registration'); ?></p>
        <p class="psc-onboarding-text"><?php esc_html_e('Tenez vos coordonnées à jour, et ajoutez un second parent si besoin : une fois renseigné, il pourra se connecter à cet espace avec sa propre adresse e-mail et agir exactement comme vous — aucune action supplémentaire à faire de votre côté.', 'periscolaire-registration'); ?></p>
      </div>

      <div class="psc-onboarding-step" data-step="5">
        <p class="psc-portal-modal-title"><?php esc_html_e('Mes factures & Documents', 'periscolaire-registration'); ?></p>
        <p class="psc-onboarding-text"><?php esc_html_e('Retrouvez vos factures mensuelles et leur statut de paiement, ainsi que le règlement intérieur et les autres documents mis à disposition par la mairie. Vous êtes prêt·e — bonne visite !', 'periscolaire-registration'); ?></p>
      </div>

      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="psc-onboarding-dismiss-form">
        <?php wp_nonce_field('psc_parent_dismiss_onboarding'); psc_parent_nonce_field('psc_parent_dismiss_onboarding'); ?>
        <input type="hidden" name="action" value="psc_parent_dismiss_onboarding">
      </form>

      <div class="psc-portal-modal-actions psc-onboarding-actions">
        <button type="button" class="psc-portal-btn-outline-ink" id="psc-onboarding-skip" data-testid="onboarding-skip"><?php esc_html_e('Passer', 'periscolaire-registration'); ?></button>
        <div class="psc-onboarding-nav-right">
          <button type="button" class="psc-portal-btn-outline-ink" id="psc-onboarding-prev" data-testid="onboarding-prev" hidden><?php esc_html_e('Précédent', 'periscolaire-registration'); ?></button>
          <button type="button" class="psc-portal-btn-gold" id="psc-onboarding-next" data-testid="onboarding-next"><?php esc_html_e('Suivant', 'periscolaire-registration'); ?></button>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <aside class="psc-portal-sidebar">
    <div class="psc-portal-section-label"><?php esc_html_e('Espace familles', 'periscolaire-registration'); ?></div>

    <nav class="psc-portal-nav" data-testid="portal-nav">
      <?php foreach ($psc_portal_tabs as $tab_key => $tab): ?>
      <?php if (isset($tab['menu']) && $tab['menu'] === false) continue; // onglet sans lien de menu (Planning - 1) ?>
      <a href="<?php echo esc_url($tab['url']); ?>"
         class="psc-portal-nav-btn<?php echo $tab_key === $active_tab ? ' is-active' : ''; ?>"
         <?php if ($tab_key !== 'messages'): ?>data-portal-tab="<?php echo esc_attr($tab_key); ?>"<?php endif; ?>
         data-testid="portal-nav-<?php echo esc_attr($tab_key); ?>">
        <?php echo $tab['icon']; ?>
        <?php echo esc_html($tab['label']); ?>
        <?php if (!empty($tab['badge'])): ?><span class="psc-message-nav-badge"><?php echo (int) $tab['badge']; ?></span><?php endif; ?>
      </a>
      <?php endforeach; ?>
    </nav>

    <div class="psc-portal-help">
      <?php psc_family_guide_link('psc-portal-help-link', __('Aide — guide des familles', 'periscolaire-registration'), 'portal-help-link'); ?>
    </div>

    <div class="psc-portal-account" data-testid="account-bar">
      <div class="psc-portal-account-label"><?php esc_html_e('Connecté avec', 'periscolaire-registration'); ?></div>
      <?php // Identité de la session : le second parent voit sa propre adresse ; rôle inconnu (consultation mairie, session sans identité) : celle du titulaire. ?>
      <div class="psc-portal-account-email" data-testid="account-email"><?php echo esc_html(Psc_Parents::session_login_role() === 'second' && !empty($parent->second_parent_email) ? $parent->second_parent_email : $parent->email); ?></div>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('psc_logout'); psc_parent_nonce_field('psc_logout'); ?>
        <input type="hidden" name="action" value="psc_logout">
        <button type="submit" class="psc-portal-account-logout" data-testid="logout-button"><?php esc_html_e('Se déconnecter', 'periscolaire-registration'); ?></button>
      </form>
    </div>
  </aside>

  <main class="psc-portal-main">
    <?php
    $psc_notices = array(
        'welcome'           => array('ok',  __('Vous êtes connecté.', 'periscolaire-registration')),
        'already_verified'  => array('ok',  __('Votre demande d’inscription est déjà confirmée : ce lien a déjà servi.', 'periscolaire-registration')),
        'child_updated'     => array('ok',  __("Informations de l'enfant mises à jour.", 'periscolaire-registration')),
        'child_added'       => array('ok',  __('Enfant ajouté à votre compte.', 'periscolaire-registration')),
        'child_added_with_pickups' => array('ok', __('Enfant ajouté à votre compte, avec les personnes autorisées de ses frères et sœurs.', 'periscolaire-registration')),
        /* translators: %d: nombre maximum de personnes autorisées par enfant */
        'child_added_pickups_partial' => array('err', sprintf(__('Enfant ajouté à votre compte, mais certaines personnes autorisées de ses frères et sœurs n’ont pas pu être reprises (%d personnes au plus par enfant, ou échec d’enregistrement). Vérifiez sa liste ci-dessous.', 'periscolaire-registration'), psc_max_pickup_persons_per_child())),
        'child_invalid'     => array('err', __('Merci de renseigner le prénom, le nom et la date de naissance de l’enfant.', 'periscolaire-registration')),
        'child_incomplete'  => array('err', __('Merci de renseigner le prénom, le nom, la classe et la date de naissance de l’enfant.', 'periscolaire-registration')),
        'child_not_found'   => array('err', __('Enfant introuvable. Rechargez la page.', 'periscolaire-registration')),
        'child_no_year'     => array('err', __("Aucune année scolaire n'est ouverte : l'enfant n'a pas pu être ajouté. Contactez la mairie.", 'periscolaire-registration')),
        'child_add_failed'  => array('err', __("L'enfant n'a pas pu être ajouté : rien n'a été enregistré. Merci de réessayer.", 'periscolaire-registration')),
        'child_limit'       => array('err', __("Nombre maximum d'enfants atteint.", 'periscolaire-registration')),
        'child_bad_birthdate' => array('err', __('La date de naissance est incohérente : jamais dans le futur, et au moins 3 ans au 1er septembre de l\'année en cours.', 'periscolaire-registration')),
        'absence_cancelled' => array('ok',  __('Absence signalée : la mairie a été prévenue, ces prestations ne seront pas facturées.', 'periscolaire-registration')),
        'absence_invalid'   => array('err', __("Impossible d'annuler ces prestations (délai dépassé, déjà annulées ou sélection invalide). Rechargez la page.", 'periscolaire-registration')),
        'impersonation_readonly' => array('err', __('Mode consultation : aucune modification n’est possible.', 'periscolaire-registration')),
        'conversation_auth'      => array('err', __('La page n’était plus à jour : votre message n’a pas été envoyé. Rouvrez l’onglet Messages et renvoyez-le.', 'periscolaire-registration')),

        'assurance_uploaded'      => array('ok',  Psc_Assurances::manual_review() ? __('Justificatif enregistré, en attente de validation par la mairie.', 'periscolaire-registration') : __('Justificatif d’assurance scolaire accepté.', 'periscolaire-registration')),
        'assurance_invalid'       => array('err', __('Enfant introuvable. Rechargez la page.', 'periscolaire-registration')),
        'assurance_upload_failed' => array('err', __("L'envoi du fichier a échoué. Merci de réessayer.", 'periscolaire-registration')),
        /* translators: %s: taille maximale d'un justificatif, ex. « 1 Mo » */
        'assurance_too_large'     => array('err', sprintf(__('Le fichier dépasse la taille maximale autorisée (%s).', 'periscolaire-registration'), size_format(Psc_Assurances::max_bytes()))),
        'assurance_partial'       => array('err', __('Le fichier a été transmis de façon incomplète. Sélectionnez-le à nouveau depuis les fichiers de votre appareil, puis renvoyez-le.', 'periscolaire-registration')),
        'assurance_invalid_type'  => array('err', __('Format de fichier non accepté (PDF, JPG ou PNG uniquement).', 'periscolaire-registration')),
        'assurance_required'      => array('err', __("Le justificatif d'assurance scolaire est obligatoire pour ajouter un enfant.", 'periscolaire-registration')),

        'profil_updated'               => array('ok',  __('Vos informations ont été mises à jour.', 'periscolaire-registration')),
        'profil_updated_email_pending' => array('ok',  __("Informations mises à jour. Un e-mail de confirmation a été envoyé à votre nouvelle adresse : cliquez sur le lien qu'il contient pour l'activer.", 'periscolaire-registration')),
        'profil_error'                 => array('err', __("Certaines informations n'ont pas pu être enregistrées. Vérifiez votre saisie.", 'periscolaire-registration')),
        'profil_incomplete'            => array('err', __('Profil non enregistré : prénom, nom, adresse, code postal et ville sont obligatoires. Complétez les champs signalés.', 'periscolaire-registration')),
        'profil_invalid'             => array('err', __("Certaines informations sont invalides : vérifiez les numéros de téléphone et le code postal.", 'periscolaire-registration')),
        'profil_sepa_enabled'          => array('ok',  __('Le prélèvement automatique SEPA est activé. Un e-mail de confirmation vous a été envoyé.', 'periscolaire-registration')),
        'profil_sepa_already'          => array('ok',  __('Le prélèvement automatique SEPA était déjà activé : rien n’a été modifié. Pour changer vos coordonnées bancaires, contactez la mairie.', 'periscolaire-registration')),
        'profil_sepa_reglement_required' => array('err', __('Vous devez accepter le règlement du prélèvement automatique.', 'periscolaire-registration')),
        'profil_sepa_missing'          => array('err', __('Le titulaire du compte est obligatoire.', 'periscolaire-registration')),
        'profil_sepa_bad_iban'         => array('err', __('L’IBAN renseigné n’est pas valide ou n’appartient pas à la zone SEPA (prélèvement impossible).', 'periscolaire-registration')),
        'profil_sepa_bad_bic'          => array('err', __('Le BIC renseigné n’est pas valide.', 'periscolaire-registration')),
        'profil_sepa_bad_postcode'     => array('err', __('Le code postal du titulaire doit contenir 5 chiffres.', 'periscolaire-registration')),
        'profil_sepa_error'            => array('err', __('Le prélèvement automatique n’a pas pu être activé. Vérifiez votre saisie.', 'periscolaire-registration')),
        'email_taken'                  => array('err', __('Cette adresse e-mail est déjà utilisée par une autre famille.', 'periscolaire-registration')),
        'email_change_cancelled'       => array('ok',  __("Changement d'adresse e-mail annulé.", 'periscolaire-registration')),
        'email_change_forbidden'       => array('err', __("Seul le titulaire du compte peut modifier l'adresse de connexion, depuis une session ouverte avec cette adresse. Aucune modification n'a été enregistrée.", 'periscolaire-registration')),
        'email_change_relogin'         => array('err', __("Pour modifier l'adresse de connexion, reconnectez-vous avec le lien envoyé à cette adresse. Aucune modification n'a été enregistrée.", 'periscolaire-registration')),
        'email_change_rate'            => array('err', __("Trop de demandes de changement d'adresse. Réessayez demain.", 'periscolaire-registration')),
        'bad_email_token'              => array('err', __("Ce lien de confirmation n'est pas valide.", 'periscolaire-registration')),
        'expired_email_token'          => array('err', __('Ce lien de confirmation a expiré. Refaites une demande depuis votre profil.', 'periscolaire-registration')),

        'reinscription_confirmee' => array('ok',  __('Réinscription enregistrée. Merci !', 'periscolaire-registration')),
        'reinscription_invalid'   => array('err', __('La fenêtre de réinscription est fermée ou votre sélection est invalide.', 'periscolaire-registration')),
        'reinscription_retiree'   => array('ok',  __('Réinscription mise à jour : les enfants décochés ne sont plus inscrits pour l’année prochaine. La mairie en est informée.', 'periscolaire-registration')),
        'reinscription_failed'    => array('err', __("L'enregistrement a été interrompu. Renvoyez le formulaire : les enfants déjà réinscrits ne seront pas comptés deux fois.", 'periscolaire-registration')),
        'reinscription_required'  => array('err', __("Merci de confirmer le règlement intérieur et de fournir un justificatif d'assurance pour chaque enfant réinscrit.", 'periscolaire-registration')),
        'reinscription_none'      => array('err', __('Aucun enfant n’a été confirmé : rien n’a été enregistré.', 'periscolaire-registration')),

        'pickup_updated' => array('ok',  __('Personne autorisée modifiée.', 'periscolaire-registration')),
        'pickup_removed' => array('ok',  __('Personne retirée de la liste des personnes autorisées.', 'periscolaire-registration')),
        'pickup_invalid' => array('err', __("Nom, prénom et téléphone sont obligatoires, le numéro de téléphone doit être valide, et l'enfant doit être le vôtre.", 'periscolaire-registration')),

        'email_prefs_updated' => array('ok',  __('Préférences d’e-mail enregistrées.', 'periscolaire-registration')),
        'email_prefs_error'   => array('err', __('Vos préférences d’e-mail n’ont pas pu être enregistrées. Merci de réessayer.', 'periscolaire-registration')),

        'second_parent_updated'     => array('ok',  __('Second parent enregistré.', 'periscolaire-registration')),
        'second_parent_removed'     => array('ok',  __('Second parent retiré.', 'periscolaire-registration')),
        'second_parent_bad_email'   => array('err', __("L'adresse e-mail du second parent n'est pas valide.", 'periscolaire-registration')),
        'second_parent_bad_phone'   => array('err', __("Le numéro de téléphone du second parent n'est pas valide.", 'periscolaire-registration')),
        'second_parent_email_taken' => array('err', __('Cette adresse e-mail est déjà utilisée par un autre foyer.', 'periscolaire-registration')),
        'second_parent_email_same'  => array('err', __('L’adresse e-mail du second parent doit être différente de celle du titulaire.', 'periscolaire-registration')),

        'household_pickup_added'   => array('ok',  __('Personne autorisée ajoutée (départ de garderie du soir).', 'periscolaire-registration')),
        'household_pickup_invalid' => array('err', __('Nom, prénom et téléphone sont obligatoires, et le numéro de téléphone doit être valide.', 'periscolaire-registration')),
        'household_pickup_no_child' => array('err', __('Aucun enfant n’est inscrit cette année : ajoutez d’abord un enfant dans « Mes enfants ».', 'periscolaire-registration')),
        'household_pickup_exists'   => array('ok',  __('Cette personne est déjà autorisée pour tous vos enfants : rien n’a été ajouté.', 'periscolaire-registration')),
        /* translators: %d: nombre maximum de personnes autorisées par enfant */
        'household_pickup_partial'  => array('err', sprintf(__('La personne n’a pas été ajoutée pour tous vos enfants : certains ont déjà %d personnes autorisées, ou l’enregistrement a échoué. Vérifiez la liste de chaque enfant ci-dessous.', 'periscolaire-registration'), psc_max_pickup_persons_per_child())),
        /* translators: %d: nombre maximum de personnes autorisées par enfant */
        'household_pickup_limit'    => array('err', sprintf(__('Personne non ajoutée : vos enfants ont déjà %d personnes autorisées. Retirez-en une avant d’en ajouter une autre.', 'periscolaire-registration'), psc_max_pickup_persons_per_child())),
        'household_pickup_failed'   => array('err', __('L’ajout a échoué : rien n’a été enregistré. Merci de réessayer.', 'periscolaire-registration')),
        'pickup_failed'             => array('err', __('La modification n’a pas pu être enregistrée. Merci de réessayer.', 'periscolaire-registration')),
    );
    // Confirmations : popin auto-masquée (cf. assets/js/frontend.js).
    // Erreurs à corriger : bandeau classique, le temps de lire et d'agir.
    $psc_toast_messages = array('welcome', 'child_updated', 'child_added', 'child_added_with_pickups','absence_cancelled', 'profil_updated', 'profil_sepa_enabled', 'assurance_uploaded', 'household_pickup_added', 'pickup_updated', 'pickup_removed', 'email_prefs_updated');
    if (!empty($psc_msg) && isset($psc_notices[$psc_msg])):
        list($type, $text) = $psc_notices[$psc_msg];
        $is_toast = in_array($psc_msg, $psc_toast_messages, true);
    ?>
      <?php if ($is_toast): ?>
      <div class="psc-notice psc-notice-<?php echo esc_attr($type); ?> psc-toast" role="status" data-testid="notice-<?php echo esc_attr($psc_msg); ?>">
        <span class="psc-toast-text"><?php echo esc_html($text); ?></span>
        <button type="button" class="psc-toast-close" aria-label="<?php esc_attr_e('Fermer', 'periscolaire-registration'); ?>">&times;</button>
      </div>
      <?php else: ?>
      <p class="psc-notice psc-notice-<?php echo esc_attr($type); ?>" data-testid="notice-<?php echo esc_attr($psc_msg); ?>"><?php echo esc_html($text); ?></p>
      <?php endif; ?>
    <?php endif; ?>

    <?php
    // Bascule de thème Encre / Clair : rendue dans le bandeau du thème
    // (action montgeroult_header_actions). Repli ici, en haut de la colonne
    // de contenu, quand le thème installé ne propose pas cet emplacement.
    if (!did_action('montgeroult_header_actions') && Psc_Theme_Toggle::in_scope()) {
        Psc_Theme_Toggle::render_button(true);
    }
    ?>

    <?php
    // Bascule Espaces (maquette Family Portal v2, vue « Vue famille connectée ») :
    // l'espace courant n'est pas un lien ; l'autre espace, oui. S'affiche en haut
    // à droite de la colonne de contenu (cf. .psc-portal-switch dans portal.css).
    $psc_intervenants_id = class_exists('Psc_Sidscm') ? Psc_Sidscm::page_id() : 0;
    if ($psc_intervenants_id && $psc_intervenants_id !== get_queried_object_id()):
    ?>
    <nav class="psc-portal-switch" data-testid="portal-switch" aria-label="<?php esc_attr_e('Changer d\'espace', 'periscolaire-registration'); ?>">
      <span class="psc-portal-switch-current"><?php esc_html_e('Espace familles', 'periscolaire-registration'); ?></span>
      <a href="<?php echo esc_url(get_permalink($psc_intervenants_id)); ?>" class="psc-portal-switch-link"><?php esc_html_e('Espace intervenants', 'periscolaire-registration'); ?></a>
    </nav>
    <?php endif; ?>

    <section class="psc-portal-section<?php echo $active_tab === 'dashboard' ? ' is-active' : ''; ?>" data-portal-section="dashboard" data-testid="portal-section-dashboard">
      <?php include PSC_PATH . 'templates/portal-dashboard.php'; ?>
    </section>

    <?php if (isset($psc_portal_tabs['cantine'])): ?>
    <section class="psc-portal-section<?php echo $active_tab === 'cantine' ? ' is-active' : ''; ?>" data-portal-section="cantine" data-testid="portal-section-cantine">
      <?php
      // Rendue seulement si la variante 1 est exposée : la bascule d'onglets
      // étant locale (portal.js), une section absente du DOM n'est jamais
      // atteignable — et le menu ne propose pas l'onglet (portal_tab_defs).
      include PSC_PATH . 'templates/portal-planning-1.php';
      ?>
    </section>
    <?php endif; ?>

    <?php if (isset($psc_portal_tabs['cantine2'])): ?>
    <section class="psc-portal-section<?php echo $active_tab === 'cantine2' ? ' is-active' : ''; ?>" data-portal-section="cantine2" data-testid="portal-section-cantine2">
      <?php
      // Comme pour la section « cantine » : rendue dès que la variante est
      // exposée, même inactive — le clic menu bascule l'affichage côté
      // client sans recharger la page (portal.js). Le template gère lui-même
      // le cas « aucun enfant » ; les données sont peuplées par
      // Psc_Frontend::shortcode() (cf. bloc $psc_planning_data['active_child']).
      include PSC_PATH . 'templates/portal-planning-2.php';
      ?>
    </section>
    <?php endif; ?>

    <section class="psc-portal-section<?php echo $active_tab === 'menu' ? ' is-active' : ''; ?>" data-portal-section="menu" data-testid="portal-section-menu">
      <?php include PSC_PATH . 'templates/portal-menu.php'; ?>
    </section>

    <section class="psc-portal-section<?php echo $active_tab === 'messages' ? ' is-active' : ''; ?>" data-portal-section="messages" data-testid="portal-section-messages">
      <?php include PSC_PATH . 'templates/frontend-messages.php'; ?>
    </section>

    <section class="psc-portal-section<?php echo $active_tab === 'enfants' ? ' is-active' : ''; ?>" data-portal-section="enfants" data-testid="portal-section-enfants">
      <?php include PSC_PATH . 'templates/portal-enfants.php'; ?>
    </section>

    <section class="psc-portal-section<?php echo $active_tab === 'habilitations' ? ' is-active' : ''; ?>" data-portal-section="habilitations" data-testid="portal-section-habilitations">
      <?php include PSC_PATH . 'templates/portal-habilitations.php'; ?>
    </section>

    <section class="psc-portal-section<?php echo $active_tab === 'factures' ? ' is-active' : ''; ?>" data-portal-section="factures" data-testid="portal-section-factures">
      <?php include PSC_PATH . 'templates/portal-factures.php'; ?>
    </section>

    <section class="psc-portal-section<?php echo $active_tab === 'profil' ? ' is-active' : ''; ?>" data-portal-section="profil" data-testid="portal-section-profil">
      <?php include PSC_PATH . 'templates/portal-profil.php'; ?>
    </section>

    <section class="psc-portal-section<?php echo $active_tab === 'documents' ? ' is-active' : ''; ?>" data-portal-section="documents" data-testid="portal-section-documents">
      <?php include PSC_PATH . 'templates/portal-documents.php'; ?>
    </section>

    <?php if (isset($psc_portal_tabs['reinscription'])): ?>
    <section class="psc-portal-section<?php echo $active_tab === 'reinscription' ? ' is-active' : ''; ?>" data-portal-section="reinscription" data-testid="portal-section-reinscription">
      <?php include PSC_PATH . 'templates/portal-reinscription.php'; ?>
    </section>
    <?php endif; ?>
  </main>
</div>
