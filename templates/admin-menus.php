<?php if (!defined('ABSPATH')) exit; ?>
<?php
/* Rendu comme onglet « Menus de la semaine » de la page « Menus »
   (cf. Psc_Admin_Cantine::page_menus()) : ni wrap ni <h1> ici, fournis
   par la page hôte. */
$psc_notices = array(
    'saved'     => array('success',  __('Menu enregistré.', 'periscolaire-registration')),
    'sent'      => array('success',  __('Menu envoyé aux familles.', 'periscolaire-registration')),
    'sent_zero' => array('warning',  __("Aucune famille à notifier : vérifiez qu'il y a des enfants actifs, et que toutes les familles n'ont pas choisi de ne plus recevoir le menu par e-mail.", 'periscolaire-registration')),
    'sent_partial' => array('error', __('Le menu n’a pas pu être envoyé à toutes les familles : consultez le bilan dans la liste et relancez les échecs.', 'periscolaire-registration')),
    'deleted'   => array('success',  __('Menu supprimé.', 'periscolaire-registration')),
    'invalid'   => array('error',    __('Paramètre invalide.', 'periscolaire-registration')),
    'not_saved' => array('error',    __('Le menu n’a pas pu être enregistré : vos modifications ne sont pas prises en compte, saisissez-les de nouveau.', 'periscolaire-registration')),
);
psc_admin_notice_map($psc_notices, $psc_msg);
if ($psc_msg === 'sent_queued'):
    // Envoi confié à la tâche psc_envois_lot : bilan provisoire, annoncé
    // aux technologies d'assistance (role="status").
?>
<div class="notice notice-info is-dismissible" role="status" aria-live="polite" data-testid="notice-menu-sent-queued"><p>
<?php
echo esc_html(sprintf(
    /* translators: %d: nombre d'e-mails de menu en cours d'envoi. */
    _n('%d envoi en cours.', '%d envois en cours.', $psc_n, 'periscolaire-registration'),
    $psc_n
));
echo ' ' . esc_html__('Les envois se poursuivent en arrière-plan : le menu sera marqué « envoyé » quand toutes les familles l’auront reçu. Rechargez la page dans quelques minutes.', 'periscolaire-registration');
?>
</p></div>
<?php endif; ?>

<div class="psc-box">
<h2><?php echo $editing ? esc_html__('Modifier le menu', 'periscolaire-registration') : esc_html__('Saisir un menu', 'periscolaire-registration'); ?> — <?php esc_html_e('semaine du', 'periscolaire-registration'); ?> <?php echo esc_html(date_i18n('d/m/Y', strtotime($target_week))); ?></h2>
<p><?php esc_html_e("Rangez chaque plat dans son type : entrée, plat, accompagnement, fromage ou laitage, dessert. Les familles voient le type devant le plat ; un type laissé vide ne leur est pas affiché. Plusieurs plats du même type : un par ligne.", 'periscolaire-registration'); ?></p>
<p><?php esc_html_e("Pour signaler une mention du fournisseur, ajoutez son mot-clé après le nom du plat, précédé d’un croisillon. Un plat peut en porter plusieurs : l’icône s’affiche automatiquement côté familles, dans l’e-mail et sur l’affiche, avec sa légende.", 'periscolaire-registration'); ?></p>
<ul class="psc-menu-examples" data-testid="menu-mentions-aide">
<?php foreach (Psc_Menus::quality_labels() as $psc_label_key => $psc_label) : ?>
    <li><code>#<?php echo esc_html($psc_label_key); ?></code> → <?php echo Psc_Menus::label_image($psc_label_key); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html($psc_label['alt']); ?></li>
<?php endforeach; ?>
</ul>
<p><?php
/* translators: 1, 2: exemples de saisie d'un plat. */
echo wp_kses(sprintf(__('Exemple : %1$s. Les étoiles restent acceptées en fin de ligne : %2$s.', 'periscolaire-registration'), '<code>Jambon blanc #porc #durable</code>', '<code>Carottes râpées*</code> (bio), <code>Poulet fermier rôti**</code> (durable et de qualité)'), array('code' => array()));
?></p>
<p>
    <?php esc_html_e("Une semaine = un menu. Seuls les jours d'école effectivement ouverts sont proposés ci-dessous : les vacances scolaires et les fermetures ponctuelles (Périscolaire", 'periscolaire-registration'); ?>
    &gt; <?php esc_html_e('Calendrier scolaire) sont pris en compte automatiquement.', 'periscolaire-registration'); ?>
    <?php esc_html_e("L'e-mail n'est envoyé qu'après avoir cliqué sur « Envoyer aux familles » dans la liste ci-dessous — l'enregistrement seul reste un brouillon.", 'periscolaire-registration'); ?>
</p>

<form method="get" style="display:flex;align-items:center;gap:10px;margin-bottom:16px;">
    <input type="hidden" name="page" value="psc_menus">
    <label for="psc-menu-week-picker"><strong><?php esc_html_e('Semaine du', 'periscolaire-registration'); ?></strong></label>
    <input id="psc-menu-week-picker" type="date" name="semaine_debut" value="<?php echo esc_attr($target_week); ?>">
    <button type="submit" class="button"><?php esc_html_e('Changer de semaine', 'periscolaire-registration'); ?></button>
</form>

<?php if ($editing && isset($psc_affiches[$target_week])): ?>
<p class="psc-menu-affiche-edition">
    <a class="button" href="<?php echo esc_url(Psc_Menu_Affiche::url(array('semaine' => $target_week))); ?>" target="_blank" rel="noopener" data-testid="menu-affiche-edition"><?php
        esc_html_e('Imprimer l’affiche', 'periscolaire-registration');
    ?><span class="screen-reader-text"> <?php
        echo esc_html(sprintf(
            /* translators: %s: date du lundi de la semaine (jj/mm/aaaa). */
            __('de la semaine du %s (nouvel onglet)', 'periscolaire-registration'),
            date_i18n('d/m/Y', strtotime($target_week))
        ));
    ?></span></a>
    <span class="description"><?php esc_html_e('L’affiche s’ouvre dans un nouvel onglet et reprend le menu enregistré : enregistrez vos modifications avant de l’imprimer.', 'periscolaire-registration'); ?></span>
</p>
<?php endif; ?>

<?php if (empty($open_days)): ?>
<p><em><?php esc_html_e("Aucun jour d'école cette semaine-là (vacances scolaires ou jour férié) — pas de service cantine, rien à saisir.", 'periscolaire-registration'); ?></em></p>
<?php else: ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<?php wp_nonce_field('psc_save_menu'); ?>
<input type="hidden" name="action" value="psc_save_menu">
<input type="hidden" name="id" value="<?php echo esc_attr($editing ? $editing->id : 0); ?>">
<input type="hidden" name="semaine_debut" value="<?php echo esc_attr($target_week); ?>">
<table class="form-table">
<?php foreach (Psc_Menus::jour_labels() as $key => $label): if (!isset($open_days[$key])) continue; ?>
<tr>
    <th scope="row" id="psc-menu-<?php echo esc_attr($key); ?>-titre"><?php echo esc_html($label); ?> <span class="description">(<?php echo esc_html(date_i18n('d/m', strtotime($open_days[$key]))); ?>)</span></th>
    <td>
        <div role="group" aria-labelledby="psc-menu-<?php echo esc_attr($key); ?>-titre" data-testid="menu-jour-<?php echo esc_attr($key); ?>">
        <?php echo Psc_Menus::render_type_fields($key, 'psc-menu-' . $key, Psc_Menus::par_type($editing ? $editing->$key : '', $editing && isset($editing->{$key . '_types'}) ? $editing->{$key . '_types'} : ''), true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
    </td>
</tr>
<?php endforeach; ?>
<tr>
    <th scope="row"><label for="psc-menu-origine-viande"><?php esc_html_e('Origine de la viande', 'periscolaire-registration'); ?></label></th>
    <td>
        <textarea id="psc-menu-origine-viande" name="origine_viande" rows="4" class="large-text" maxlength="2000"><?php echo esc_textarea($editing && isset($editing->origine_viande) ? $editing->origine_viande : Psc_Menus::default_meat_origin()); ?></textarea>
        <p class="description"><?php esc_html_e('Mention affichée sous le menu de cette semaine et dans son e-mail. Laissez vide pour ne pas l’afficher.', 'periscolaire-registration'); ?></p>
    </td>
</tr>
</table>
<div class="psc-menu-save"><?php submit_button($editing ? __('Enregistrer les modifications', 'periscolaire-registration') : __('Enregistrer le menu', 'periscolaire-registration')); ?><span id="psc-menu-summary" role="status" aria-live="polite"></span></div>
</form>
<?php endif; ?>
</div>

<div class="psc-box">
<h2><?php esc_html_e('Menus enregistrés', 'periscolaire-registration'); ?></h2>
<p data-testid="menu-recipients-summary"><?php
echo esc_html(sprintf(
    /* translators: %d: nombre de familles qui recevront le menu par e-mail. */
    _n('Un envoi part à %d famille.', 'Un envoi part à %d familles.', $psc_menu_recipients, 'periscolaire-registration'),
    $psc_menu_recipients
));
if ($psc_menu_opted_out > 0) {
    echo ' ' . esc_html(sprintf(
        /* translators: %d: nombre de familles qui ont choisi de ne pas recevoir le menu par e-mail. */
        _n('%d famille a choisi de ne pas recevoir le menu par e-mail (« Mon profil » ou lien de désinscription) ; il reste consultable dans son espace.', '%d familles ont choisi de ne pas recevoir le menu par e-mail (« Mon profil » ou lien de désinscription) ; il reste consultable dans leur espace.', $psc_menu_opted_out, 'periscolaire-registration'),
        $psc_menu_opted_out
    ));
}
?></p>
<table class="widefat striped">
<caption class="screen-reader-text"><?php esc_html_e('Menus enregistrés', 'periscolaire-registration'); ?></caption>
<thead>
<tr>
    <th scope="col"><?php esc_html_e('Semaine du', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Aperçu', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Envoi', 'periscolaire-registration'); ?></th>
    <th scope="col"><?php esc_html_e('Actions', 'periscolaire-registration'); ?></th>
</tr>
</thead>
<tbody>
<?php if (empty($recent)): ?>
<tr><td colspan="4"><?php esc_html_e('Aucun menu enregistré pour le moment.', 'periscolaire-registration'); ?></td></tr>
<?php else: foreach ($recent as $m): ?>
<tr>
    <td><strong><?php echo esc_html(date_i18n('d/m/Y', strtotime($m->semaine_debut))); ?></strong></td>
    <td data-testid="menu-apercu-<?php echo esc_attr($m->semaine_debut); ?>">
        <?php
        $preview = array_values(array_intersect_key(Psc_Menus::jour_labels(), Psc_Menus::served_days($m)));
        echo $preview ? esc_html(implode(', ', $preview) . ' ' . __('renseigné(s)', 'periscolaire-registration')) : '<em>' . esc_html__('vide', 'periscolaire-registration') . '</em>';
        ?>
    </td>
    <td data-testid="menu-envoi-<?php echo esc_attr($m->id); ?>">
        <?php $bilan = $menu_bilans[(int) $m->id] ?? null; ?>
        <?php if ($m->sent_at): ?>
            <span style="color:#2E7D32">✔ <?php echo esc_html(date_i18n('d/m/Y H:i', strtotime($m->sent_at))); ?></span>
        <?php elseif (!$bilan): ?>
            <span style="color:#666"><?php esc_html_e('Non envoyé', 'periscolaire-registration'); ?></span>
        <?php endif; ?>
        <?php if ($bilan && ($bilan[Psc_Envois::ECHEC] > 0 || $bilan[Psc_Envois::A_ENVOYER] > 0)): ?>
            <br><span<?php echo $bilan[Psc_Envois::ECHEC] > 0 ? ' style="color:#B32D2E"' : ''; ?> data-testid="menu-bilan-<?php echo esc_attr($m->id); ?>">
                <?php printf(
                    /* translators: 1: envois acceptés, 2: total, 3: échecs, 4: en attente. */
                    esc_html__('Dernier envoi : %1$d/%2$d accepté(s), %3$d échec(s), %4$d en attente', 'periscolaire-registration'),
                    (int) $bilan[Psc_Envois::ACCEPTE], (int) $bilan['total'], (int) $bilan[Psc_Envois::ECHEC], (int) $bilan[Psc_Envois::A_ENVOYER]
                ); ?>
            </span>
        <?php endif; ?>
    </td>
    <td style="white-space:nowrap">
        <a class="button button-small" href="<?php echo esc_url(add_query_arg(array('page' => 'psc_menus', 'semaine_debut' => $m->semaine_debut), admin_url('admin.php'))); ?>">
            <?php esc_html_e('Modifier', 'periscolaire-registration'); ?>
        </a>
        &nbsp;
        <?php if (isset($psc_affiches[$m->semaine_debut])): ?>
        <a class="button button-small" href="<?php echo esc_url(Psc_Menu_Affiche::url(array('semaine' => $m->semaine_debut))); ?>" target="_blank" rel="noopener" data-testid="menu-affiche-<?php echo esc_attr($m->semaine_debut); ?>"><?php
            esc_html_e('Imprimer l’affiche', 'periscolaire-registration');
        ?><span class="screen-reader-text"> <?php
            echo esc_html(sprintf(
                /* translators: %s: date du lundi de la semaine (jj/mm/aaaa). */
                __('de la semaine du %s (nouvel onglet)', 'periscolaire-registration'),
                date_i18n('d/m/Y', strtotime($m->semaine_debut))
            ));
        ?></span></a>
        &nbsp;
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
            <input type="hidden" name="action" value="psc_send_menu">
            <input type="hidden" name="id" value="<?php echo esc_attr($m->id); ?>">
            <input type="hidden" name="lot" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
            <?php wp_nonce_field('psc_send_menu'); ?>
            <button type="submit" class="button button-small <?php echo $m->sent_at ? '' : 'button-primary'; ?>" data-testid="menu-envoyer-<?php echo esc_attr($m->semaine_debut); ?>"
                    onclick="return confirm('<?php echo esc_js(__('Envoyer ce menu aux familles qui le reçoivent par e-mail ?', 'periscolaire-registration')); ?>');">
                &#9993; <?php echo $m->sent_at ? esc_html__('Renvoyer', 'periscolaire-registration') : esc_html__('Envoyer aux familles', 'periscolaire-registration'); ?>
            </button>
        </form>
        <?php if ($bilan && $bilan[Psc_Envois::ECHEC] > 0): ?>
        &nbsp;
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
            <input type="hidden" name="action" value="psc_retry_menu">
            <input type="hidden" name="id" value="<?php echo esc_attr($m->id); ?>">
            <?php wp_nonce_field('psc_retry_menu'); ?>
            <button type="submit" class="button button-small" data-testid="menu-relancer-<?php echo esc_attr($m->id); ?>">
                <?php printf(esc_html__('Relancer les échecs (%d)', 'periscolaire-registration'), (int) $bilan[Psc_Envois::ECHEC]); ?>
            </button>
        </form>
        <?php endif; ?>
        &nbsp;
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" onsubmit="return confirm('<?php echo esc_js(__('Supprimer ce menu ?', 'periscolaire-registration')); ?>');">
            <input type="hidden" name="action" value="psc_delete_menu">
            <input type="hidden" name="id" value="<?php echo esc_attr($m->id); ?>">
            <?php wp_nonce_field('psc_delete_menu'); ?>
            <button type="submit" class="button button-small button-link-delete"><?php esc_html_e('Supprimer', 'periscolaire-registration'); ?></button>
        </form>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
