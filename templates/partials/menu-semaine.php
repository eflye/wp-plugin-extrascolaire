<?php
/**
 * Menu d'une semaine côté famille (onglet Menu du portail, vue invité) :
 * tableau des jours, légende, origine de la viande, ou phrase d'état.
 *
 * Variables attendues :
 *   $psc_menu_semaine (array)  données de Psc_Frontend_Menus::menu_nav_data()
 *   $psc_menu_classe  (string) préfixe des classes ('psc-portal-menu', 'psc-guest-menu')
 *   $psc_menu_testids (array)  data-testid : 'table' ('' : aucun), 'no_school', 'empty'
 */
if (!defined('ABSPATH')) exit;
?>
<?php if ($psc_menu_semaine['has_content']): ?>
<table class="<?php echo esc_attr($psc_menu_classe); ?>-table"<?php echo $psc_menu_testids['table'] !== '' ? ' data-testid="' . esc_attr($psc_menu_testids['table']) . '"' : ''; ?>>
<caption class="screen-reader-text"><?php esc_html_e('Menu de la cantine, par jour', 'periscolaire-registration'); ?></caption>
  <?php foreach ($psc_menu_semaine['days'] as $d): ?>
  <tr>
    <th scope="row"><?php echo esc_html($d['day']); ?></th>
    <td><?php echo Psc_Menus::render_dishes($d['dish'], 'frontend', $d['types'] ?? ''); ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php echo Psc_Menus::render_legend($psc_menu_semaine['days']); ?>
<?php if (!empty($psc_menu_semaine['origine_viande'])): ?>
<aside class="psc-menu-origin" data-testid="menu-meat-origin">
  <h3><?php esc_html_e('Origine de la viande', 'periscolaire-registration'); ?></h3>
  <p><?php echo nl2br(esc_html($psc_menu_semaine['origine_viande'])); ?></p>
</aside>
<?php endif; ?>
<?php elseif ($psc_menu_semaine['no_school_week']): ?>
<p class="<?php echo esc_attr($psc_menu_classe); ?>-empty" data-testid="<?php echo esc_attr($psc_menu_testids['no_school']); ?>"><?php esc_html_e("Pas d'école cette semaine (vacances scolaires) : pas de périscolaire ni de cantine.", 'periscolaire-registration'); ?></p>
<?php else: ?>
<p class="<?php echo esc_attr($psc_menu_classe); ?>-empty" data-testid="<?php echo esc_attr($psc_menu_testids['empty']); ?>"><?php esc_html_e('Menu non encore renseigné pour cette semaine.', 'periscolaire-registration'); ?></p>
<?php endif; ?>
