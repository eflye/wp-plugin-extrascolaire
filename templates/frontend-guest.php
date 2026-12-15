<?php if (!defined('ABSPATH')) exit; ?>
<div class="psc-guest alignfull" data-testid="guest-root">
  <div class="psc-guest-inner">
    <?php
    // Repli de la bascule de thème quand le bandeau du thème installé ne
    // propose pas l'emplacement montgeroult_header_actions.
    if (!did_action('montgeroult_header_actions') && Psc_Theme_Toggle::in_scope()) {
        Psc_Theme_Toggle::render_button(true);
    }
    ?>

    <?php
    // Bandeau « Service périscolaire » et bascule des espaces : rendus au-
    // dessus de la page par le thème (action montgeroult_espaces_switch,
    // modèle « Espace Familles »), ici sinon (INT-13).
    Psc_Espaces::render_once('familles', true);
    ?>

    <?php include PSC_PATH . 'templates/guest-menu.php'; ?>

    <?php
    $psc_notices = array(
        'link_sent'     => array('ok', __('Si cette adresse est enregistrée auprès de la mairie, un lien de connexion vient d\'être envoyé. Pensez à vérifier vos courriers indésirables.', 'periscolaire-registration')),
        'bad_email'     => array('err', __('Merci de saisir une adresse e-mail valide.', 'periscolaire-registration')),
        'bad_token'     => array('err', __('Ce lien n\'est pas valide. Demandez-en un nouveau ci-dessous.', 'periscolaire-registration')),
        'expired_token' => array('err', __('Ce lien a expiré. Demandez-en un nouveau ci-dessous.', 'periscolaire-registration')),
        'logged_out'    => array('ok', __('Vous êtes déconnecté.', 'periscolaire-registration')),
        // Session expirée au moment d'un envoi depuis l'espace famille.
        'auth'          => array('err', __('Votre session a expiré : rien n’a été enregistré. Demandez un nouveau lien de connexion ci-dessous, puis recommencez.', 'periscolaire-registration')),
        'conversation_auth' => array('err', __('Votre session a expiré : le message n’a pas été envoyé. Demandez un nouveau lien de connexion ci-dessous, puis recommencez.', 'periscolaire-registration')),
        // Confirmation d'une nouvelle adresse : toutes les sessions sont
        // fermées avant la redirection, ces retours s'affichent donc ici.
        'email_changed'       => array('ok', __('Votre nouvelle adresse e-mail est confirmée. Toutes les sessions ont été fermées : demandez un lien de connexion avec cette adresse.', 'periscolaire-registration')),
        'bad_email_token'     => array('err', __('Ce lien de confirmation d’adresse n’est pas valide : votre adresse de connexion n’a pas changé.', 'periscolaire-registration')),
        'expired_email_token' => array('err', __('Ce lien de confirmation d’adresse a expiré : votre adresse de connexion n’a pas changé. Connectez-vous, puis refaites la demande depuis « Mon profil ».', 'periscolaire-registration')),
        'email_taken'         => array('err', __('La nouvelle adresse n’a pas pu être confirmée : elle est déjà utilisée par une autre famille. Votre adresse de connexion n’a pas changé.', 'periscolaire-registration')),
        'request_sent'  => array('ok', __('Votre demande a bien été prise en compte. Un e-mail de confirmation vient de vous être envoyé : cliquez sur le lien qu\'il contient pour la transmettre à la mairie.', 'periscolaire-registration')),
        'request_store_failed' => array('err', __('Votre demande n’a pas pu être enregistrée et aucun e-mail ne vous a été envoyé. Merci de la déposer à nouveau ; si le problème persiste, contactez la mairie.', 'periscolaire-registration')),
        'verified'      => array('ok', __('Merci, votre adresse est confirmée. Votre demande a été transmise à la mairie, qui vous répondra par e-mail.', 'periscolaire-registration')),
        'verified_auto' => array('ok', __('Merci, votre adresse est confirmée. Votre espace famille est prêt : vous allez recevoir votre lien d\'accès par e-mail.', 'periscolaire-registration')),
        'already_verified' => array('ok', __('Votre demande est déjà confirmée : ce lien a déjà servi. Si votre espace famille a été ouvert, connectez-vous ci-dessous avec votre adresse e-mail ; sinon, la mairie vous répondra par e-mail.', 'periscolaire-registration')),
        'bad_verify'    => array('err', __('Ce lien de confirmation n\'est pas valide.', 'periscolaire-registration')),
        'expired_verify'=> array('err', __('Ce lien de confirmation a expiré. Vous pouvez déposer une nouvelle demande.', 'periscolaire-registration')),
        'coordonnees_incomplete'  => array('err', __('Merci de renseigner tous les champs (prénom, nom, téléphone, adresse, code postal, ville), avec un téléphone et un code postal valides.', 'periscolaire-registration')),
        'need_child'    => array('err', __('Merci d\'indiquer au moins un enfant (nom et prénom).', 'periscolaire-registration')),
        'child_incomplete' => array('err', __('Merci de renseigner tous les champs de chaque enfant (prénom, nom, classe, date de naissance).', 'periscolaire-registration')),
        'child_bad_birthdate' => array('err', __('La date de naissance d\'un enfant est incohérente : jamais dans le futur, et au moins 3 ans au 1er septembre de l\'année en cours.', 'periscolaire-registration')),
        'pickup_person_incomplete' => array('err', __('Merci de renseigner le prénom, le nom et un téléphone valide pour chaque personne autorisée.', 'periscolaire-registration')),
        'assurance_partial' => array('err', __('Le transfert du justificatif est incomplet. Sélectionnez à nouveau le PDF depuis les fichiers de votre appareil, puis renvoyez la demande.', 'periscolaire-registration')),
        'assurance_upload_failed' => array('err', __('Le serveur n’a pas pu recevoir le justificatif. Réessayez ; si le problème persiste, contactez la mairie.', 'periscolaire-registration')),
        'assurance_required'      => array('err', __('Merci de joindre le justificatif d\'assurance scolaire de chaque enfant déclaré.', 'periscolaire-registration')),
        /* translators: %s: taille maximale d'un justificatif, ex. « 1 Mo » */
        'assurance_too_large'     => array('err', sprintf(__('Un des justificatifs d\'assurance dépasse la taille maximale autorisée (%s).', 'periscolaire-registration'), size_format(Psc_Assurances::max_bytes()))),
        'assurance_invalid_type'  => array('err', __('Format de justificatif non accepté (PDF, JPG ou PNG uniquement).', 'periscolaire-registration')),
        'reglement_required'      => array('err', __('Merci de prendre connaissance du règlement intérieur et de cocher la case d\'approbation.', 'periscolaire-registration')),
        'sepa_reglement_required' => array('err', __('Merci de prendre connaissance du règlement concernant le prélèvement et de cocher la case d\'approbation.', 'periscolaire-registration')),
        'sepa_missing'            => array('err', __('Merci de renseigner le titulaire du compte à débiter.', 'periscolaire-registration')),
        'bad_iban'                => array('err', __('L\'IBAN saisi n\'est pas valide ou n\'appartient pas à la zone SEPA (prélèvement impossible). Vérifiez sa saisie.', 'periscolaire-registration')),
        'bad_bic'                 => array('err', __('Le BIC saisi n\'est pas valide. Vérifiez sa saisie.', 'periscolaire-registration')),
        'bad_code_postal'         => array('err', __('Le code postal saisi n\'est pas valide. Vérifiez sa saisie.', 'periscolaire-registration')),
        'crypto_unavailable'      => array('err', __('Le chiffrement de vos coordonnées bancaires est momentanément indisponible sur le serveur : votre demande n\'a pas été envoyée, aucune donnée n\'a été enregistrée. Réessayez plus tard ou contactez la mairie.', 'periscolaire-registration')),
        'second_parent_bad_email'   => array('err', __('L\'adresse e-mail du second parent n\'est pas valide.', 'periscolaire-registration')),
        'second_parent_bad_phone'   => array('err', __('Le numéro de téléphone du second parent n\'est pas valide.', 'periscolaire-registration')),
        'second_parent_email_same'  => array('err', __('L’adresse e-mail du second parent doit être différente de la vôtre.', 'periscolaire-registration')),
    );
    // Confirmations : popin auto-masquée (cf. assets/js/frontend.js).
    // Erreurs, dont le lien de connexion invalide ou expiré : bandeau
    // persistant en haut de page, annoncé (role="alert") — une erreur ne
    // doit pas disparaître avant d'avoir été lue (RGAA 7.5).
    // Erreurs du wizard d'inscription (need_child, bad_iban, ...) :
    // affichées DANS le wizard lui-même (cf. templates/guest-request.php)
    // plutôt qu'ici, tout en haut — sinon le message n'a aucun lien visuel
    // avec l'étape qui vient de s'ouvrir automatiquement pour le corriger,
    // cf. Psc_Frontend::wizard_error_context().
    $psc_toast_messages = array('link_sent', 'logged_out', 'request_sent');
    // Erreurs qui se règlent en redemandant un lien : le bandeau mène au
    // champ e-mail du formulaire de connexion.
    $psc_relink_messages = array('bad_token', 'expired_token');
    $psc_wizard_messages = array(
        'coordonnees_incomplete',
        'need_child', 'child_incomplete', 'child_bad_birthdate', 'pickup_person_incomplete',
        'assurance_required', 'assurance_too_large', 'assurance_invalid_type', 'assurance_partial', 'assurance_upload_failed',
        'reglement_required', 'sepa_reglement_required',
        'sepa_missing', 'bad_iban', 'bad_bic', 'bad_code_postal', 'crypto_unavailable',
        'second_parent_bad_email', 'second_parent_bad_phone', 'second_parent_email_same',
    );
    if (!empty($psc_msg) && isset($psc_notices[$psc_msg]) && !in_array($psc_msg, $psc_wizard_messages, true)):
        list($type, $text) = $psc_notices[$psc_msg];
        $is_toast = in_array($psc_msg, $psc_toast_messages, true);
    ?>
      <?php if ($is_toast): ?>
      <div class="psc-notice psc-notice-<?php echo esc_attr($type); ?> psc-toast" data-testid="notice-<?php echo esc_attr($psc_msg); ?>">
        <span class="psc-toast-text"><?php echo esc_html($text); ?></span>
        <button type="button" class="psc-toast-close" aria-label="<?php esc_attr_e('Fermer', 'periscolaire-registration'); ?>">&times;</button>
      </div>
      <?php else: ?>
      <p class="psc-notice psc-notice-<?php echo esc_attr($type); ?>"<?php echo $type === 'err' ? ' role="alert"' : ''; ?> data-testid="notice-<?php echo esc_attr($psc_msg); ?>">
        <?php echo esc_html($text); ?>
        <?php if (in_array($psc_msg, $psc_relink_messages, true)): ?>
        <a href="#psc-email" class="psc-notice-action" data-testid="notice-relink"><?php esc_html_e('Demander un nouveau lien', 'periscolaire-registration'); ?></a>
        <?php endif; ?>
      </p>
      <?php endif; ?>
    <?php endif; ?>

    <p class="psc-guest-help">
      <?php esc_html_e('Première visite ou une question ?', 'periscolaire-registration'); ?>
      <?php psc_family_guide_link('psc-guest-help-link', __('Consultez le guide des familles', 'periscolaire-registration'), 'guest-help-link'); ?>
    </p>

    <?php include PSC_PATH . 'templates/guest-login.php'; ?>

    <div class="psc-guest-divider">
      <div class="psc-guest-divider-rule"></div>
      <div class="psc-guest-divider-label"><?php esc_html_e('Nouvelle famille', 'periscolaire-registration'); ?></div>
      <div class="psc-guest-divider-rule"></div>
    </div>

    <?php include PSC_PATH . 'templates/guest-request.php'; ?>

  </div>
</div>
