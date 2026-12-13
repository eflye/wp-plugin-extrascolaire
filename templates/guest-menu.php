<?php if (!defined('ABSPATH')) exit; ?>
<div class="psc-guest-menu-nav" data-testid="menu-widget">
  <a class="psc-portal-menu-nav-btn" data-testid="menu-nav-prev" href="<?php echo esc_url($psc_guest_menu['prev_url']); ?>" aria-label="<?php esc_attr_e('Semaine précédente', 'periscolaire-registration'); ?>">&larr;</a>

  <div style="text-align:center">
    <div class="psc-guest-menu-label"><?php esc_html_e('Menu de la cantine', 'periscolaire-registration'); ?></div>
    <div class="psc-guest-menu-week" data-testid="menu-week-label"><?php echo esc_html($psc_guest_menu['week_label']); ?></div>
    <?php if (!$psc_guest_menu['is_current_week']): ?>
      <a class="psc-guest-menu-today-link" href="<?php echo esc_url($psc_guest_menu['reset_url']); ?>"><?php esc_html_e('Revenir à cette semaine', 'periscolaire-registration'); ?></a>
    <?php endif; ?>
  </div>

  <a class="psc-portal-menu-nav-btn" data-testid="menu-nav-next" href="<?php echo esc_url($psc_guest_menu['next_url']); ?>" aria-label="<?php esc_attr_e('Semaine suivante', 'periscolaire-registration'); ?>">&rarr;</a>
</div>

<?php
$psc_menu_semaine = $psc_guest_menu;
$psc_menu_classe  = 'psc-guest-menu';
$psc_menu_testids = array('table' => '', 'no_school' => 'menu-no-school', 'empty' => 'menu-not-filled');
include PSC_PATH . 'templates/partials/menu-semaine.php';
