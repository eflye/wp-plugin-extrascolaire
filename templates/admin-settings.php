<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap psc-admin">
<h1><?php esc_html_e('Réglages', 'periscolaire-registration'); ?></h1>
<?php
psc_admin_notice_map(array(
    'saved' => array('success', __('Réglages enregistrés.', 'periscolaire-registration')),
    'tarif_saved' => array('success', __('Tarif enregistré.', 'periscolaire-registration')),
    'tarif_deleted' => array('success', __('Tarif à venir supprimé.', 'periscolaire-registration')),
    'tarif_invalid' => array('error', __('Tarif non enregistré : vérifiez la prestation, le montant et la date.', 'periscolaire-registration')),
    'tarif_refused' => array('error', __('Un tarif déjà entré en vigueur ne peut pas être supprimé : il a servi à facturer.', 'periscolaire-registration')),
    'sidscm_unblocked' => array('success', __('Blocage de l’intervenant levé : il peut de nouveau saisir son code, depuis toute connexion.', 'periscolaire-registration')),
    'sidscm_unblock_invalid' => array('error', __('Blocage non levé : intervenant introuvable.', 'periscolaire-registration')),
), $psc_msg);

// Champs refusés au dernier enregistrement (valeur précédente conservée).
if ($psc_msg === 'refused') {
    $psc_refused_labels = Psc_Admin_Config::refused_labels(isset($_GET['refus']) ? explode(',', sanitize_text_field(wp_unslash($_GET['refus']))) : array());
    psc_admin_notice(sprintf(
        /* translators: %s: list of refused settings fields */
        __('Réglages enregistrés, sauf ces champs dont la saisie n’est pas valide : %s. Leur valeur précédente est conservée.', 'periscolaire-registration'),
        $psc_refused_labels ? implode(' ; ', $psc_refused_labels) : __('champ inconnu', 'periscolaire-registration')
    ), 'error', false, 'settings-refused');
}

// Codes intervenants refusés au dernier enregistrement (SEC-03) : noms
// conservés brièvement par Psc_Admin_Config::handle_save_settings().
$psc_sidscm_rejected = get_transient('psc_sidscm_rejected_' . get_current_user_id());
if (is_array($psc_sidscm_rejected) && $psc_sidscm_rejected) {
    delete_transient('psc_sidscm_rejected_' . get_current_user_id());
    psc_admin_notice(sprintf(
        /* translators: 1: noms des intervenants concernés, 2: longueur minimale du code. */
        _n('Code refusé pour %1$s : %2$d caractères minimum. L’ancien code est conservé ; un nouvel intervenant n’est pas créé.', 'Codes refusés pour %1$s : %2$d caractères minimum. Les anciens codes sont conservés ; un nouvel intervenant n’est pas créé.', count($psc_sidscm_rejected), 'periscolaire-registration'),
        implode(', ', array_map('strval', $psc_sidscm_rejected)),
        defined('Psc_Sidscm::MIN_CODE_LENGTH') ? (int) Psc_Sidscm::MIN_CODE_LENGTH : 8
    ), 'error', true, 'sidscm-code-refused');
}
?>

<div class="psc-box" id="psc-tarifs">
<h2><?php esc_html_e('Tarifs des prestations', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e('Chaque tarif s’applique à partir de sa date : un changement de prix ne modifie jamais les jours précédents. La facture d’un mois applique à chaque jour le tarif de ce jour-là. Ces tarifs ne déclenchent aucun paiement en ligne (le service reste géré par la mairie).', 'periscolaire-registration'); ?></p>
<table class="widefat striped" data-testid="tarifs-table">
<caption class="screen-reader-text"><?php esc_html_e('Tarifs en vigueur et à venir, par prestation', 'periscolaire-registration'); ?></caption>
<thead><tr>
<th scope="col"><?php esc_html_e('Prestation', 'periscolaire-registration'); ?></th>
<th scope="col"><?php esc_html_e('Tarif du jour', 'periscolaire-registration'); ?></th>
<th scope="col"><?php esc_html_e('Historique et tarifs à venir', 'periscolaire-registration'); ?></th>
</tr></thead>
<tbody>
<?php foreach ($services as $code => $s): ?>
<tr data-testid="tarif-row-<?php echo esc_attr($code); ?>">
<th scope="row"><?php echo esc_html($s['label']); ?> (<?php echo esc_html($code); ?>)</th>
<td data-testid="tarif-current-<?php echo esc_attr($code); ?>"><?php echo esc_html(number_format_i18n((float) $s['price'], 2)); ?> €</td>
<td>
<?php $psc_history = Psc_Tarifs::ready() ? Psc_Tarifs::history($code) : array(); ?>
<?php if ($psc_history): ?>
<ul style="margin:0">
<?php foreach (array_reverse($psc_history) as $psc_t): ?>
<li data-testid="tarif-history-<?php echo esc_attr($code); ?>">
  <?php echo esc_html(number_format_i18n($psc_t['prix_centimes'] / 100, 2)); ?> €
  <?php echo esc_html($psc_t['fin'] === null
      ? sprintf(__('à partir du %s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($psc_t['debut'])))
      : sprintf(__('du %1$s au %2$s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($psc_t['debut'])), date_i18n('d/m/Y', strtotime($psc_t['fin'])))); ?>
  <?php if ($psc_t['debut'] > psc_today()): ?>
  <em><?php esc_html_e('(à venir)', 'periscolaire-registration'); ?></em>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
    <?php wp_nonce_field('psc_delete_tarif'); ?>
    <input type="hidden" name="action" value="psc_delete_tarif">
    <input type="hidden" name="id" value="<?php echo esc_attr($psc_t['id']); ?>">
    <button type="submit" class="button-link" data-testid="tarif-delete-<?php echo esc_attr($psc_t['id']); ?>"><?php echo esc_html(sprintf(__('Supprimer le tarif à venir du %s', 'periscolaire-registration'), date_i18n('d/m/Y', strtotime($psc_t['debut'])))); ?></button>
  </form>
  <?php endif; ?>
</li>
<?php endforeach; ?>
</ul>
<?php else: ?>—<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<h3><?php esc_html_e('Nouveau tarif', 'periscolaire-registration'); ?></h3>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-testid="tarif-form">
<?php wp_nonce_field('psc_save_tarif'); ?>
<input type="hidden" name="action" value="psc_save_tarif">
<table class="form-table">
<tr>
<th scope="row"><label for="psc-tarif-code"><?php esc_html_e('Prestation', 'periscolaire-registration'); ?></label></th>
<td><select id="psc-tarif-code" name="code" data-testid="tarif-code">
<?php foreach ($services as $code => $s): ?>
<option value="<?php echo esc_attr($code); ?>"><?php echo esc_html($s['label'] . ' (' . $code . ')'); ?></option>
<?php endforeach; ?>
</select></td>
</tr>
<tr>
<th scope="row"><label for="psc-tarif-prix"><?php esc_html_e('Tarif', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-tarif-prix" type="text" inputmode="decimal" name="prix" required pattern="[0-9]+([,.][0-9]{1,2})?" aria-describedby="psc-tarif-prix-aide" data-testid="tarif-prix"> €
<p class="description" id="psc-tarif-prix-aide"><?php esc_html_e('En euros, par exemple 5,80.', 'periscolaire-registration'); ?></p></td>
</tr>
<tr>
<th scope="row"><label for="psc-tarif-debut"><?php esc_html_e('À partir du', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-tarif-debut" type="date" name="debut" required value="<?php echo esc_attr(psc_today()); ?>" aria-describedby="psc-tarif-debut-aide" data-testid="tarif-debut">
<p class="description" id="psc-tarif-debut-aide"><?php esc_html_e('Une date passée change les factures pas encore envoyées de la période ; une facture déjà envoyée n’est rectifiée qu’à sa prochaine régénération, avec archivage de la version remise.', 'periscolaire-registration'); ?></p></td>
</tr>
</table>
<?php submit_button(__('Enregistrer le tarif', 'periscolaire-registration'), 'primary', 'submit', false, array('data-testid' => 'tarif-submit')); ?>
</form>
</div>

<div class="psc-box">
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<?php wp_nonce_field('psc_save_settings'); ?>
<input type="hidden" name="action" value="psc_save_settings">

<h2><?php esc_html_e('Page de l\'espace famille', 'periscolaire-registration'); ?></h2>
<table class="form-table">
<tr>
<th scope="row"><label for="psc-form-page"><?php esc_html_e('Page « Espace famille »', 'periscolaire-registration'); ?></label></th>
<td>
  <?php
  wp_dropdown_pages(array(
      'name'              => 'form_page_id',
      'id'                => 'psc-form-page',
      'selected'          => (int) get_option('psc_form_page_id', 0),
      'show_option_none'  => __('Détection automatique (page contenant [periscolaire_form])', 'periscolaire-registration'),
      'option_none_value' => 0,
  ));
  ?>
  <p class="description">
    <?php
    /* translators: %s: nom du shortcode, ex. [periscolaire_form] */
    echo esc_html(sprintf(__('Page WordPress contenant le shortcode %s, vers laquelle pointent les liens envoyés aux familles (connexion, planning, messages). Laissez sur détection automatique si une seule page utilise ce shortcode.', 'periscolaire-registration'), '[periscolaire_form]'));
    ?>
  </p>
</td>
</tr>
</table>

<h2><?php esc_html_e('Délai de modification', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e('Au-delà de ce délai avant le jour concerné, les familles ne peuvent plus modifier leur planning en ligne, y compris via le bouton "Annulation / signalement d\'absence" du tableau de bord. La mairie, elle, reste toujours en mesure de corriger depuis ce backoffice.', 'periscolaire-registration'); ?></p>
<table class="form-table">
<tr>
<th scope="row"><label for="psc-lock"><?php esc_html_e('Préavis minimum', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-lock" type="number" name="lock_hours" min="0" max="720" step="1"
         value="<?php echo esc_attr(psc_lock_hours()); ?>" class="small-text"> <?php esc_html_e('heures', 'periscolaire-registration'); ?>
  <p class="description"><?php esc_html_e('48 heures par défaut. Mettre 0 pour désactiver totalement le verrouillage. Ce délai est enregistré dans l’année scolaire active, dont il est aussi modifiable depuis l’écran Années scolaires.', 'periscolaire-registration'); ?></p>
</td>
</tr>
</table>

<h2><?php esc_html_e('Consultation des espaces famille', 'periscolaire-registration'); ?></h2>
<table class="form-table">
<tr>
<th scope="row"><?php esc_html_e('Transparence envers les familles', 'periscolaire-registration'); ?></th>
<td>
  <label>
    <input type="checkbox" name="impersonation_visible_famille" value="1"
           data-testid="impersonation-visible-family" <?php checked((bool) get_option('psc_impersonation_visible_famille', 1)); ?>>
    <?php esc_html_e('Indiquer aux familles les consultations de leur espace par la mairie', 'periscolaire-registration'); ?>
  </label>
  <p class="description"><?php esc_html_e('Activé par défaut. Les familles verront uniquement la date et le motif générique, jamais le nom de l’agent.', 'periscolaire-registration'); ?></p>
</td>
</tr>
</table>

<h2><?php esc_html_e('Notifications', 'periscolaire-registration'); ?></h2>
<table class="form-table">
<tr>
<th scope="row"><?php esc_html_e('Copie à la mairie', 'periscolaire-registration'); ?></th>
<td>
  <fieldset>
  <legend class="screen-reader-text"><?php esc_html_e('Copie à la mairie', 'periscolaire-registration'); ?></legend>
  <label>
    <input type="checkbox" name="notify_mairie" value="1" <?php checked(psc_notify_mairie_enabled()); ?>>
    <?php esc_html_e('Recevoir une copie de chaque planning validé par une famille', 'periscolaire-registration'); ?>
  </label><br>
  <label>
    <input type="checkbox" name="copie_mairie_menu" value="1" data-testid="copie-mairie-menu" <?php checked(psc_copie_mairie_enabled('menu')); ?>>
    <?php esc_html_e('Recevoir un exemplaire du menu de la semaine envoyé aux familles', 'periscolaire-registration'); ?>
  </label><br>
  <label>
    <input type="checkbox" name="copie_mairie_messages" value="1" data-testid="copie-mairie-messages" <?php checked(psc_copie_mairie_enabled('messages')); ?>>
    <?php esc_html_e('Recevoir un exemplaire des messages envoyés aux familles par e-mail (Communication)', 'periscolaire-registration'); ?>
  </label>
  <p class="description"><?php esc_html_e('Un seul exemplaire par envoi, à l’adresse de la mairie ci-dessous, quel que soit le nombre de familles. Il ne contient aucun lien personnel de famille.', 'periscolaire-registration'); ?></p>
  </fieldset>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-mairie-mail"><?php esc_html_e('Adresse de la mairie', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-mairie-mail" type="email" name="mairie_email" class="regular-text"
         value="<?php echo esc_attr(get_option('psc_mairie_email', '')); ?>"
         placeholder="<?php echo esc_attr(get_option('admin_email')); ?>">
  <p class="description"><?php esc_html_e("Laisser vide pour utiliser l'adresse d'administration du site.", 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-conversations-mail"><?php esc_html_e('Notifications des échanges familles', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-conversations-mail" type="email" name="conversations_email" class="regular-text"
         value="<?php echo esc_attr(get_option('psc_conversations_email', '')); ?>"
         placeholder="<?php echo esc_attr(get_option('admin_email')); ?>">
  <p class="description"><?php esc_html_e("Adresse prévenue quand une famille écrit dans un échange. Laisser vide pour utiliser l'adresse d'administration du site.", 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><?php esc_html_e('Texte des messages dans les e-mails', 'periscolaire-registration'); ?></th>
<td>
  <label for="psc-conversations-contenu">
    <input id="psc-conversations-contenu" type="checkbox" name="conversations_contenu_email" value="1" data-testid="settings-conversations-contenu" <?php checked(psc_conversations_contenu_email()); ?>>
    <?php esc_html_e('Inclure le texte des messages dans les e-mails de notification des échanges (familles et mairie)', 'periscolaire-registration'); ?>
  </label>
  <p class="description"><?php esc_html_e('Désactivé par défaut : l’e-mail annonce seulement un nouveau message. Coché, le texte est recopié dans les messageries, où il échappe aux purges et à l’effacement RGPD. Les pièces jointes ne sont jamais envoyées par e-mail : seul leur nom est indiqué.', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-conversations-delai"><?php esc_html_e('Délai de réponse annoncé', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-conversations-delai" type="number" name="conversations_delai_heures" class="small-text" min="1" max="240"
         value="<?php echo esc_attr(psc_conversations_delai_heures()); ?>"> <?php esc_html_e('heures ouvrées', 'periscolaire-registration'); ?>
  <p class="description"><?php esc_html_e('Affiché aux familles sur « Mes échanges » et sur le formulaire « Écrire à la mairie ».', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-conversations-tel-urgence"><?php esc_html_e('Téléphone d’urgence du jour', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-conversations-tel-urgence" type="text" name="conversations_telephone_urgence" class="regular-text" maxlength="40"
         value="<?php echo esc_attr(psc_conversations_telephone_urgence()); ?>" placeholder="01 23 45 67 89">
  <p class="description"><?php esc_html_e('Affiché à côté du délai de réponse. Laisser vide pour ne pas afficher de numéro.', 'periscolaire-registration'); ?></p>
</td>
</tr>
</table>

<h2><?php esc_html_e("Demandes d'inscription", 'periscolaire-registration'); ?></h2>
<table class="form-table">
<tr>
<th scope="row"><?php esc_html_e('Validation automatique', 'periscolaire-registration'); ?></th>
<td>
  <label>
    <input type="checkbox" name="auto_approve_requests" value="1" <?php checked(psc_auto_approve_requests_enabled()); ?>>
    <?php esc_html_e("Donner accès à l'espace famille dès la confirmation d'adresse e-mail, sans relecture par la mairie", 'periscolaire-registration'); ?>
  </label>
  <p class="description">
    <?php esc_html_e("Désactivé par défaut : chaque demande reste soumise à la modération de la mairie (Familles › Demandes d'inscription) avant de créer la famille et ses enfants. Si activé, la famille est créée et le parent est connecté immédiatement à son espace dès qu'il confirme son adresse (redirection directe, sans attendre un second e-mail) — les informations saisies ne sont alors jamais relues avant l'ouverture de l'accès.", 'periscolaire-registration'); ?>
  </p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-login-ttl"><?php esc_html_e('Lien de connexion', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-login-ttl" type="number" name="login_link_ttl_minutes" min="5" max="1440" step="1"
         value="<?php echo esc_attr((int) get_option('psc_login_link_ttl_minutes', 30)); ?>" class="small-text"> <?php esc_html_e('minutes', 'periscolaire-registration'); ?>
  <p class="description">
    <?php esc_html_e("Durée de validité du lien de connexion envoyé par e-mail (30 minutes par défaut). S'applique aussi au lien reçu par une famille dont la demande vient d'être validée par la mairie.", 'periscolaire-registration'); ?>
  </p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-email-confirm-ttl"><?php esc_html_e('Lien de confirmation par e-mail', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-email-confirm-ttl" type="number" name="email_confirmation_ttl_days" min="1" max="30" step="1"
         value="<?php echo esc_attr((int) get_option('psc_email_confirmation_ttl_days', 3)); ?>" class="small-text"> <?php esc_html_e('jours', 'periscolaire-registration'); ?>
  <p class="description">
    <?php esc_html_e('Durée de validité des liens qui confirment une adresse e-mail — nouvelle demande d\'inscription ou changement d\'adresse depuis "Mon profil" (3 jours par défaut). Ces liens ne connectent pas directement à l\'espace famille, ils valident seulement une adresse.', 'periscolaire-registration'); ?>
  </p>
</td>
</tr>
</table>

<h2><?php esc_html_e('Assurances scolaires', 'periscolaire-registration'); ?></h2>
<table class="form-table"><tr><th scope="row"><label for="psc-assurance-review"><?php esc_html_e('Validation des justificatifs', 'periscolaire-registration'); ?></label></th><td>
<select id="psc-assurance-review" name="assurance_review_mode" aria-describedby="psc-assurance-review-help">
<option value="auto" <?php selected(!Psc_Assurances::manual_review()); ?>><?php esc_html_e('Acceptation automatique après dépôt', 'periscolaire-registration'); ?></option>
<option value="manual" <?php selected(Psc_Assurances::manual_review()); ?>><?php esc_html_e('Revue par la mairie avant accès au planning', 'periscolaire-registration'); ?></option>
</select>
<p class="description" id="psc-assurance-review-help"><?php esc_html_e('Le planning reste bloqué tant que les assurances des enfants actifs ne sont pas acceptées. Les documents déjà acceptés restent valables pour leur année scolaire. Un document refusé doit être remplacé.', 'periscolaire-registration'); ?></p>
</td></tr></table>

<h2><?php esc_html_e('Calendrier scolaire', 'periscolaire-registration'); ?></h2>
<table class="form-table">
<tr>
<th scope="row"><label for="psc-ics-url"><?php esc_html_e('URL du calendrier officiel', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-ics-url" type="url" name="school_calendar_ics_url" class="regular-text"
         value="<?php echo esc_attr(get_option('psc_school_calendar_ics_url', '')); ?>"
         placeholder="<?php echo esc_attr(Psc_School_Calendar::ICS_URL); ?>">
  <p class="description">
      <?php esc_html_e("Laisser vide pour utiliser l'URL par défaut du ministère. Utilisée par le bouton « Charger le calendrier officiel » (Administration › Année scolaire).", 'periscolaire-registration'); ?>
  </p>
</td>
</tr>
</table>
<?php
$logo_left_id  = (int) get_option('psc_billing_logo_left_id', 0);
$logo_right_id = (int) get_option('psc_billing_logo_right_id', 0);
?>
<h2><?php esc_html_e('Facturation', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e('Ces informations apparaissent sur les factures PDF envoyées aux familles.', 'periscolaire-registration'); ?></p>
<table class="form-table">
<tr>
<th scope="row"><label for="psc-org-intro"><?php esc_html_e("Ligne d'introduction", 'periscolaire-registration'); ?></label></th>
<td>
    <input id="psc-org-intro" type="text" name="org_intro" class="large-text"
        value="<?php echo esc_attr(get_option('psc_billing_org_intro', '')); ?>"
        placeholder="<?php esc_attr_e("Ex : Syndicat Intercommunal d'Intérêt Scolaire de", 'periscolaire-registration'); ?>">
    <p class="description"><?php esc_html_e('Texte en petit au-dessus du nom (optionnel).', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-org-name"><?php esc_html_e("Nom de l'organisme", 'periscolaire-registration'); ?></label></th>
<td>
    <input id="psc-org-name" type="text" name="org_name" class="large-text"
        value="<?php echo esc_attr(get_option('psc_billing_org_name', '')); ?>"
        placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>" aria-describedby="psc-org-name-help">
    <p class="description" id="psc-org-name-help"><?php esc_html_e("Affiché en gras et grand dans l'en-tête des factures ; nom du créancier sur le mandat et le fichier de prélèvement. Laissé vide, le nom du site est utilisé.", 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-org-address"><?php esc_html_e('Siège social / Adresse', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-org-address" type="text" name="org_address" class="large-text"
    value="<?php echo esc_attr(get_option('psc_billing_org_address', '')); ?>"
    placeholder="<?php esc_attr_e('Ex : Siège social : rue de la Vallée 95650 Montgeroult', 'periscolaire-registration'); ?>"></td>
</tr>
<tr>
<th scope="row"><label for="psc-org-phone"><?php esc_html_e('Téléphone', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-org-phone" type="text" name="org_phone" class="regular-text"
    value="<?php echo esc_attr(get_option('psc_billing_org_phone', '')); ?>"></td>
</tr>
<tr>
<th scope="row"><label for="psc-org-fax"><?php esc_html_e('Télécopie', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-org-fax" type="text" name="org_fax" class="regular-text"
    value="<?php echo esc_attr(get_option('psc_billing_org_fax', '')); ?>"></td>
</tr>
<tr>
<th scope="row"><label for="psc-org-email"><?php esc_html_e('E-mail de contact', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-org-email" type="email" name="org_email" class="regular-text"
    value="<?php echo esc_attr(get_option('psc_billing_org_email', '')); ?>"></td>
</tr>
<tr>
<th scope="row"><label for="psc-org-city"><?php esc_html_e('Commune', 'periscolaire-registration'); ?></label></th>
<td>
    <input id="psc-org-city" type="text" name="org_city" class="regular-text"
        value="<?php echo esc_attr(get_option('psc_billing_org_city', '')); ?>"
        placeholder="<?php esc_attr_e('Ex : Montgeroult', 'periscolaire-registration'); ?>">
    <p class="description"><?php esc_html_e('Utilisée dans "Montgeroult, le 7 août 2026" en haut de la facture.', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-org-ics"><?php esc_html_e('Identifiant créancier SEPA (ICS)', 'periscolaire-registration'); ?></label></th>
<td>
    <input id="psc-org-ics" type="text" name="org_ics" class="regular-text"
        value="<?php echo esc_attr(get_option('psc_billing_org_ics', '')); ?>"
        placeholder="<?php esc_attr_e('Ex : FR15ZZZ612780', 'periscolaire-registration'); ?>">
    <p class="description"><?php esc_html_e("Affiché sur le mandat de prélèvement SEPA proposé aux familles lors de l'inscription.", 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-org-iban"><?php esc_html_e('IBAN du compte créancier', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-org-iban" type="text" name="org_iban" class="large-text" maxlength="42" autocomplete="off"
    data-bank-validation="iban" data-bank-error="<?php esc_attr_e('IBAN invalide ou hors zone SEPA : vérifiez le pays, la longueur et les clés de contrôle.', 'periscolaire-registration'); ?>"
    value="<?php echo esc_attr(psc_decrypt(get_option('psc_billing_org_iban', '')) ?? ''); ?>">
<p class="description"><?php esc_html_e('Compte de la collectivité à créditer lors des prélèvements. Nécessaire pour l’export pain.008 ; enregistré chiffré.', 'periscolaire-registration'); ?></p></td>
</tr>
<tr>
<th scope="row"><label for="psc-org-bic"><?php esc_html_e('BIC de la banque du créancier', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-org-bic" type="text" name="org_bic" class="regular-text" maxlength="11" autocomplete="off"
    data-bank-validation="bic" data-bank-error="<?php esc_attr_e('BIC invalide : 8 ou 11 caractères attendus.', 'periscolaire-registration'); ?>"
    value="<?php echo esc_attr(get_option('psc_billing_org_bic', '')); ?>">
<p class="description"><?php esc_html_e('Facultatif pour un compte dans l’EEE, sauf exigence de votre banque. À renseigner de préférence.', 'periscolaire-registration'); ?></p></td>
</tr>

<tr>
<th scope="row"><?php esc_html_e('Logo gauche', 'periscolaire-registration'); ?></th>
<td>
    <div id="psc-logo-left-preview" style="margin-bottom:6px;">
        <?php if ($logo_left_id) echo wp_get_attachment_image($logo_left_id, 'thumbnail', false, array('style' => 'max-height:60px;max-width:120px;')); ?>
    </div>
    <input type="hidden" name="logo_left_id" id="psc-logo-left-id" value="<?php echo esc_attr($logo_left_id ?: ''); ?>">
    <button type="button" class="button psc-media-select" data-target="psc-logo-left-id" data-preview="psc-logo-left-preview">
        <?php echo $logo_left_id ? esc_html__('Changer', 'periscolaire-registration') : esc_html__('Choisir une image', 'periscolaire-registration'); ?>
    </button>
    <?php if ($logo_left_id): ?>
    <button type="button" class="button psc-media-remove" data-target="psc-logo-left-id" data-preview="psc-logo-left-preview"><?php esc_html_e('Supprimer', 'periscolaire-registration'); ?></button>
    <?php endif; ?>
</td>
</tr>
<tr>
<th scope="row"><?php esc_html_e('Logo droit', 'periscolaire-registration'); ?></th>
<td>
    <div id="psc-logo-right-preview" style="margin-bottom:6px;">
        <?php if ($logo_right_id) echo wp_get_attachment_image($logo_right_id, 'thumbnail', false, array('style' => 'max-height:60px;max-width:120px;')); ?>
    </div>
    <input type="hidden" name="logo_right_id" id="psc-logo-right-id" value="<?php echo esc_attr($logo_right_id ?: ''); ?>">
    <button type="button" class="button psc-media-select" data-target="psc-logo-right-id" data-preview="psc-logo-right-preview">
        <?php echo $logo_right_id ? esc_html__('Changer', 'periscolaire-registration') : esc_html__('Choisir une image', 'periscolaire-registration'); ?>
    </button>
    <?php if ($logo_right_id): ?>
    <button type="button" class="button psc-media-remove" data-target="psc-logo-right-id" data-preview="psc-logo-right-preview"><?php esc_html_e('Supprimer', 'periscolaire-registration'); ?></button>
    <?php endif; ?>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-billing-footer"><?php esc_html_e('Texte pied de page', 'periscolaire-registration'); ?></label></th>
<td>
    <input id="psc-billing-footer" type="text" name="footer" class="large-text"
           value="<?php echo esc_attr(get_option('psc_billing_footer', '')); ?>"
           placeholder="<?php esc_attr_e('Ex : Cette somme sera prélevée le 15 du mois suivant.', 'periscolaire-registration'); ?>">
    <p class="description"><?php esc_html_e('Affiché en bas de chaque facture PDF.', 'periscolaire-registration'); ?></p>
</td>
</tr>
</table>

<h2 id="psc-confidentialite"><?php esc_html_e('Confidentialité', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e('Notice affichée aux familles au formulaire d’inscription et dans « Mes enfants ». À faire valider par le délégué à la protection des données (DPO) de la collectivité.', 'periscolaire-registration'); ?></p>
<table class="form-table">
<tr>
<th scope="row"><label for="psc-privacy-municipality"><?php esc_html_e('Responsable du traitement', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-privacy-municipality" type="text" name="privacy_municipality" class="regular-text" maxlength="190"
         value="<?php echo esc_attr(get_option('psc_privacy_municipality', '')); ?>"
         placeholder="<?php esc_attr_e('Ex. : Commune de Montgeroult', 'periscolaire-registration'); ?>" aria-describedby="psc-privacy-municipality-help">
  <p class="description" id="psc-privacy-municipality-help"><?php esc_html_e('Nom de la collectivité qui traite les données. Laissé vide, la notice affiche « Collectivité (à adapter) ».', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-privacy-dpo-email"><?php esc_html_e('E-mail du DPO', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-privacy-dpo-email" type="email" name="privacy_dpo_email" class="regular-text"
         value="<?php echo esc_attr(get_option('psc_privacy_dpo_email', '')); ?>" aria-describedby="psc-privacy-dpo-help">
  <p class="description" id="psc-privacy-dpo-help"><?php esc_html_e('Laissé vide : l’adresse d’administration du site est utilisée.', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-privacy-rights-email"><?php esc_html_e('E-mail pour exercer ses droits', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-privacy-rights-email" type="email" name="privacy_rights_email" class="regular-text"
         value="<?php echo esc_attr(get_option('psc_privacy_rights_email', '')); ?>" aria-describedby="psc-privacy-rights-help">
  <p class="description" id="psc-privacy-rights-help"><?php esc_html_e('Adresse affichée aux familles après « Pour exercer vos droits : ». Laissé vide : l’e-mail du DPO.', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><label for="psc-privacy-policy-url"><?php esc_html_e('Adresse de la notice complète', 'periscolaire-registration'); ?></label></th>
<td>
  <input id="psc-privacy-policy-url" type="url" name="privacy_policy_url" class="regular-text"
         value="<?php echo esc_attr(get_option('psc_privacy_policy_url', '')); ?>"
         placeholder="https://" aria-describedby="psc-privacy-url-help">
  <p class="description" id="psc-privacy-url-help"><?php esc_html_e('Page de la politique de confidentialité du site (http ou https). Renseignée, elle ajoute le lien « Lire la notice de confidentialité ».', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><?php esc_html_e('Conservation des factures', 'periscolaire-registration'); ?></th>
<td>
  <label for="psc-invoice-retention-enabled">
    <input id="psc-invoice-retention-enabled" type="checkbox" name="invoice_retention_enabled" value="1" data-testid="settings-invoice-retention" aria-describedby="psc-invoice-retention-help" <?php checked(Psc_Retention::invoice_retention_enabled()); ?>>
    <?php esc_html_e('Supprimer les factures arrivées au terme de leur conservation', 'periscolaire-registration'); ?>
  </label>
  <p>
    <label for="psc-invoice-retention-years"><?php esc_html_e('Durée de conservation (années révolues)', 'periscolaire-registration'); ?></label>
    <input id="psc-invoice-retention-years" type="number" name="invoice_retention_years" min="10" max="30" step="1" class="small-text"
           value="<?php echo esc_attr(Psc_Retention::invoice_retention_years()); ?>" aria-describedby="psc-invoice-retention-help">
  </p>
  <p class="description" id="psc-invoice-retention-help"><?php esc_html_e('10 ans au minimum (pièces comptables). Une facture est supprimée en entier, versions et PDF compris, une fois ce nombre d’années révolu après la fin de son année de facturation ; elle n’est jamais modifiée avant. Désactivé : aucune facture n’est jamais supprimée.', 'periscolaire-registration'); ?></p>
</td>
</tr>
<tr>
<th scope="row"><?php esc_html_e('Aperçu', 'periscolaire-registration'); ?></th>
<td>
  <div class="psc-privacy-preview" data-testid="privacy-preview" role="group" aria-label="<?php esc_attr_e('Aperçu de la notice telle que les familles la voient', 'periscolaire-registration'); ?>" style="max-width:640px;padding:12px 16px;background:#fff;border:1px solid #dcdcde;border-left:4px solid #24405C;">
    <?php echo Psc_Privacy::privacy_notice_html('preview'); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé par privacy_notice_html() ?>
  </div>
  <p class="description"><?php esc_html_e('Telle que les familles la voient, avec les valeurs enregistrées : enregistrez pour mettre l’aperçu à jour.', 'periscolaire-registration'); ?></p>
</td>
</tr>
</table>

<?php
$doc_ri_id = (int) get_option('psc_doc_reglement_interieur_id', 0);
$doc_rp_id = (int) get_option('psc_doc_reglement_prelevement_id', 0);
?>
<h2><?php esc_html_e('Documents', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e("Mis à disposition des familles au format PDF dans leur espace connecté (onglet « Documents »), en complément du texte affiché lors de l'inscription.", 'periscolaire-registration'); ?></p>
<table class="form-table">
<tr>
<th scope="row"><?php esc_html_e('Règlement intérieur', 'periscolaire-registration'); ?></th>
<td>
    <div id="psc-doc-ri-preview" style="margin-bottom:6px;">
        <?php if ($doc_ri_id): $url = wp_get_attachment_url($doc_ri_id); ?>
        <?php if ($url): ?><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener"><?php echo esc_html(basename($url)); ?></a><?php endif; ?>
        <?php endif; ?>
    </div>
    <input type="hidden" name="doc_reglement_interieur_id" id="psc-doc-ri-id" value="<?php echo esc_attr($doc_ri_id ?: ''); ?>">
    <button type="button" class="button psc-media-select-doc" data-target="psc-doc-ri-id" data-preview="psc-doc-ri-preview">
        <?php echo $doc_ri_id ? esc_html__('Changer', 'periscolaire-registration') : esc_html__('Choisir un fichier PDF', 'periscolaire-registration'); ?>
    </button>
    <?php if ($doc_ri_id): ?>
    <button type="button" class="button psc-media-remove" data-target="psc-doc-ri-id" data-preview="psc-doc-ri-preview"><?php esc_html_e('Supprimer', 'periscolaire-registration'); ?></button>
    <?php endif; ?>
</td>
</tr>
<tr>
<th scope="row"><?php esc_html_e('Règlement prélèvement automatique', 'periscolaire-registration'); ?></th>
<td>
    <div id="psc-doc-rp-preview" style="margin-bottom:6px;">
        <?php if ($doc_rp_id): $url = wp_get_attachment_url($doc_rp_id); ?>
        <?php if ($url): ?><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener"><?php echo esc_html(basename($url)); ?></a><?php endif; ?>
        <?php endif; ?>
    </div>
    <input type="hidden" name="doc_reglement_prelevement_id" id="psc-doc-rp-id" value="<?php echo esc_attr($doc_rp_id ?: ''); ?>">
    <button type="button" class="button psc-media-select-doc" data-target="psc-doc-rp-id" data-preview="psc-doc-rp-preview">
        <?php echo $doc_rp_id ? esc_html__('Changer', 'periscolaire-registration') : esc_html__('Choisir un fichier PDF', 'periscolaire-registration'); ?>
    </button>
    <?php if ($doc_rp_id): ?>
    <button type="button" class="button psc-media-remove" data-target="psc-doc-rp-id" data-preview="psc-doc-rp-preview"><?php esc_html_e('Supprimer', 'periscolaire-registration'); ?></button>
    <?php endif; ?>
</td>
</tr>
</table>

<h2><?php esc_html_e("Passage d'année : progression des classes", 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e("Classe suivante proposée pour chaque classe lors d'un passage d'année (Administration › Année scolaire). Modifiable ligne par ligne au moment du passage d'année lui-même — cette table ne sert que de proposition par défaut. Utile si l'école a des classes à plusieurs niveaux.", 'periscolaire-registration'); ?></p>
<table class="form-table">
<?php foreach (Psc_School_Years::classe_options() as $code => $label): if ($code === '') continue; ?>
<tr>
<th scope="row"><label for="psc-prog-<?php echo esc_attr($code); ?>"><?php echo esc_html($label); ?></label></th>
<td>
<select id="psc-prog-<?php echo esc_attr($code); ?>" name="progression_<?php echo esc_attr($code); ?>">
<?php foreach (Psc_School_Years::classe_options() as $next_code => $next_label): if ($next_code === '') continue; ?>
<option value="<?php echo esc_attr($next_code); ?>" <?php selected($psc_classe_progression[$code] ?? '', $next_code); ?>><?php echo esc_html($next_label); ?></option>
<?php endforeach; ?>
<option value="sortie" <?php selected($psc_classe_progression[$code] ?? '', 'sortie'); ?>><?php esc_html_e('Sortie (fin de cycle périscolaire)', 'periscolaire-registration'); ?></option>
</select>
</td>
</tr>
<?php endforeach; ?>
</table>

<h2><?php esc_html_e('Fenêtre de réinscription', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e("Pendant cette période, un onglet « Réinscription » apparaît dans l'espace connecté des familles pour confirmer chaque enfant pour l'année scolaire en préparation. Laisser vide pour ne jamais afficher cet onglet.", 'periscolaire-registration'); ?></p>
<table class="form-table">
<tr>
<th scope="row"><label for="psc-reins-debut"><?php esc_html_e('Ouverture', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-reins-debut" type="date" name="reinscription_debut" value="<?php echo esc_attr(get_option('psc_reinscription_debut', '')); ?>"></td>
</tr>
<tr>
<th scope="row"><label for="psc-reins-fin"><?php esc_html_e('Fermeture', 'periscolaire-registration'); ?></label></th>
<td><input id="psc-reins-fin" type="date" name="reinscription_fin" value="<?php echo esc_attr(get_option('psc_reinscription_fin', '')); ?>"></td>
</tr>
</table>

<h2 id="psc-sidscm"><?php esc_html_e('Listes intervenantes SIDSCM', 'periscolaire-registration'); ?></h2>
<?php $psc_intervenants = class_exists('Psc_Sidscm') ? Psc_Sidscm::intervenants() : array(); ?>
<p>
  <?php echo wp_kses(sprintf(
      /* translators: %s: shortcode, e.g. [periscolaire_sidscm] */
      __('Page publique dédiée aux intervenants sur le terrain (garderie, cantine), sans compte WordPress : chaque intervenant la déverrouille avec son identité et son code individuel. Insérez le shortcode %s sur une page WordPress dédiée pour l’activer.', 'periscolaire-registration'),
      '<code>[periscolaire_sidscm]</code>'
  ), array('code' => array())); ?>
</p>
<table class="form-table">
<tr>
<th scope="row"><label for="psc-sidscm-page"><?php esc_html_e('Page "Accès intervenants"', 'periscolaire-registration'); ?></label></th>
<td>
  <?php
  wp_dropdown_pages(array(
      'name'              => 'sidscm_page_id',
      'id'                => 'psc-sidscm-page',
      'selected'          => (int) get_option('psc_sidscm_page_id', 0),
      'show_option_none'  => __('Détection automatique (page contenant [periscolaire_sidscm])', 'periscolaire-registration'),
      'option_none_value' => 0,
  ));
  ?>
  <p class="description">
    <?php echo wp_kses(sprintf(
        /* translators: %s: shortcode, e.g. [periscolaire_sidscm] */
        __('Page WordPress contenant le shortcode %s, vers laquelle pointe le lien « Espace intervenants » affiché en haut de la page famille, avant comme après connexion (le lien est masqué tant qu’aucune page n’est trouvée). Laissez sur détection automatique si une seule page utilise ce shortcode.', 'periscolaire-registration'),
        '<code>[periscolaire_sidscm]</code>'
    ), array('code' => array())); ?>
  </p>
</td>
</tr>
<tr>
<th scope="row"><?php esc_html_e('Identités intervenantes', 'periscolaire-registration'); ?></th>
<td>
  <p class="description"><?php esc_html_e('Chaque intervenant dispose d’un identifiant et d’un code individuel : seuls les intervenants actifs ouvrent l’écran. Saisissez le prénom puis le nom : avant connexion, l’écran n’affiche que le prénom et l’initiale du nom (« Marie D. »). Laisser le code vide conserve le code existant. Pour couper l’accès d’un intervenant, même en urgence, décochez « Actif » et enregistrez : sa session ouverte tombe aussitôt.', 'periscolaire-registration'); ?></p>
  <?php if (class_exists('Psc_Sidscm') && !Psc_Sidscm::public_intervenants()): ?>
  <div class="notice notice-warning inline" data-testid="sidscm-aucun-intervenant"><p><?php esc_html_e('Aucun intervenant actif : personne ne peut ouvrir l’écran des intervenants. Créez au moins un intervenant ci-dessous.', 'periscolaire-registration'); ?></p></div>
  <?php endif; ?>
  <p class="description" id="psc-sidscm-code-min"><?php
    /* translators: %d: longueur minimale d'un code intervenant. */
    echo esc_html(sprintf(__('Code individuel : %d caractères minimum.', 'periscolaire-registration'), (int) (defined('Psc_Sidscm::MIN_CODE_LENGTH') ? Psc_Sidscm::MIN_CODE_LENGTH : 8)));
  ?></p>
  <?php foreach ($psc_intervenants as $i => $intervenant): ?>
    <p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="hidden" name="sidscm_intervenants[<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr($intervenant['id']); ?>">
      <input type="text" name="sidscm_intervenants[<?php echo (int) $i; ?>][nom]" value="<?php echo esc_attr($intervenant['nom']); ?>" placeholder="<?php esc_attr_e('Prénom et nom', 'periscolaire-registration'); ?>" aria-label="<?php esc_attr_e('Prénom et nom de l’intervenant', 'periscolaire-registration'); ?>" maxlength="120">
      <input type="password" name="sidscm_intervenants[<?php echo (int) $i; ?>][code]" value="" placeholder="<?php esc_attr_e('Nouveau code (facultatif)', 'periscolaire-registration'); ?>" aria-label="<?php esc_attr_e('Nouveau code (facultatif)', 'periscolaire-registration'); ?>" aria-describedby="psc-sidscm-code-min" minlength="<?php echo (int) (defined('Psc_Sidscm::MIN_CODE_LENGTH') ? Psc_Sidscm::MIN_CODE_LENGTH : 8); ?>" autocomplete="new-password">
      <input type="date" name="sidscm_intervenants[<?php echo (int) $i; ?>][expires_at]" value="<?php echo esc_attr($intervenant['expires_at'] ?? ''); ?>" aria-label="<?php esc_attr_e('Expiration', 'periscolaire-registration'); ?>">
      <label><input type="checkbox" name="sidscm_intervenants[<?php echo (int) $i; ?>][active]" value="1" <?php checked(!empty($intervenant['active'])); ?>> <?php esc_html_e('Actif', 'periscolaire-registration'); ?></label>
      <?php $psc_block = Psc_Sidscm::block_status($intervenant['id']); if ($psc_block): ?>
      <?php // Blocage après trop de codes erronés (SAC-02) : levé par le formulaire psc-sidscm-unblock-form, hors du formulaire des réglages. ?>
      <strong data-testid="sidscm-blocage-<?php echo esc_attr($intervenant['id']); ?>"><?php
        echo esc_html(sprintf(
            $psc_block['portee'] === 'toutes_adresses'
                /* translators: %s: heure de fin du blocage (HH:MM) */
                ? __('Bloqué jusqu’à %s : trop de codes erronés, toutes connexions confondues.', 'periscolaire-registration')
                /* translators: %s: heure de fin du blocage (HH:MM) */
                : __('Bloqué jusqu’à %s depuis une connexion : trop de codes erronés.', 'periscolaire-registration'),
            wp_date('H:i', $psc_block['until'])
        ));
      ?></strong>
      <button type="submit" class="button" form="psc-sidscm-unblock-form" name="intervenant_id" value="<?php echo esc_attr($intervenant['id']); ?>" data-testid="sidscm-debloquer-<?php echo esc_attr($intervenant['id']); ?>"><?php esc_html_e('Lever le blocage', 'periscolaire-registration'); ?><span class="screen-reader-text"> <?php
        /* translators: %s: nom de l'intervenant */
        echo esc_html(sprintf(__('de %s', 'periscolaire-registration'), $intervenant['nom']));
      ?></span></button>
      <?php endif; ?>
    </p>
  <?php endforeach; $new_index = count($psc_intervenants); ?>
  <p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <input type="text" name="sidscm_intervenants[<?php echo (int) $new_index; ?>][nom]" value="" placeholder="<?php esc_attr_e('Nouvel intervenant', 'periscolaire-registration'); ?>" aria-label="<?php esc_attr_e('Prénom et nom du nouvel intervenant', 'periscolaire-registration'); ?>" maxlength="120">
    <input type="password" name="sidscm_intervenants[<?php echo (int) $new_index; ?>][code]" value="" placeholder="<?php esc_attr_e('Code individuel', 'periscolaire-registration'); ?>" aria-label="<?php esc_attr_e('Code individuel du nouvel intervenant', 'periscolaire-registration'); ?>" aria-describedby="psc-sidscm-code-min" minlength="<?php echo (int) (defined('Psc_Sidscm::MIN_CODE_LENGTH') ? Psc_Sidscm::MIN_CODE_LENGTH : 8); ?>" autocomplete="new-password">
    <input type="date" name="sidscm_intervenants[<?php echo (int) $new_index; ?>][expires_at]" value="" aria-label="<?php esc_attr_e('Expiration', 'periscolaire-registration'); ?>">
    <label><input type="checkbox" name="sidscm_intervenants[<?php echo (int) $new_index; ?>][active]" value="1" checked> <?php esc_html_e('Actif', 'periscolaire-registration'); ?></label>
  </p>
</td>
</tr>
</table>

<?php submit_button(__('Enregistrer', 'periscolaire-registration')); ?>
</form>
<?php // Levée d'un blocage d'intervenant (SAC-02) : formulaire distinct, visé par l'attribut form des boutons « Lever le blocage ». ?>
<form id="psc-sidscm-unblock-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<?php wp_nonce_field('psc_sidscm_unblock'); ?>
<input type="hidden" name="action" value="psc_sidscm_unblock">
</form>
</div>

<script>
(function() {
    document.querySelectorAll('.psc-media-select').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var targetId  = this.dataset.target;
            var previewId = this.dataset.preview;
            var frame = wp.media({ title: '<?php echo esc_js(__('Choisir un logo', 'periscolaire-registration')); ?>', multiple: false, library: { type: 'image' } });
            frame.on('select', function() {
                var att = frame.state().get('selection').first().toJSON();
                document.getElementById(targetId).value = att.id;
                var img = document.createElement('img');
                img.src = att.url;
                img.style.maxHeight = '60px';
                img.style.maxWidth = '120px';
                document.getElementById(previewId).replaceChildren(img);
            });
            frame.open();
        });
    });
    document.querySelectorAll('.psc-media-select-doc').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var targetId  = this.dataset.target;
            var previewId = this.dataset.preview;
            var frame = wp.media({ title: '<?php echo esc_js(__('Choisir un document PDF', 'periscolaire-registration')); ?>', multiple: false, library: { type: 'application/pdf' } });
            frame.on('select', function() {
                var att = frame.state().get('selection').first().toJSON();
                document.getElementById(targetId).value = att.id;
                var link = document.createElement('a');
                link.href = att.url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.textContent = att.filename;
                document.getElementById(previewId).replaceChildren(link);
            });
            frame.open();
        });
    });
    document.querySelectorAll('.psc-media-remove').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.getElementById(this.dataset.target).value = '';
            document.getElementById(this.dataset.preview).replaceChildren();
        });
    });
})();
</script>

<div class="psc-box">
<h2><?php esc_html_e('Envoi des e-mails', 'periscolaire-registration'); ?></h2>
<p>
  <?php esc_html_e("Ce plugin utilise la fonction d'envoi standard de WordPress. Sur beaucoup d'hébergements, les messages partent en indésirables ou ne partent pas du tout sans configuration SMTP. Comme les familles reçoivent leur lien de connexion par e-mail, cette configuration est", 'periscolaire-registration'); ?>
  <strong><?php esc_html_e('indispensable au bon fonctionnement', 'periscolaire-registration'); ?></strong>
  <?php esc_html_e(" : faites installer une extension SMTP par l'administrateur du site et testez un envoi réel.", 'periscolaire-registration'); ?>
</p>
</div>
</div>
