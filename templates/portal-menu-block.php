<?php if (!defined('ABSPATH')) exit; ?>
<div class="psc-portal-menu-nav" data-testid="portal-menu-widget">
  <a class="psc-portal-menu-nav-btn" data-testid="portal-menu-nav-prev" href="<?php echo esc_url($psc_portal_menu['prev_url']); ?>" aria-label="<?php esc_attr_e('Semaine précédente', 'periscolaire-registration'); ?>">&larr;</a>

  <div class="psc-portal-menu-week">
    <h2 class="psc-portal-menu-week-label" data-testid="portal-menu-week-label"><?php echo esc_html($psc_portal_menu['week_label']); ?></h2>
    <?php if (!$psc_portal_menu['is_current_week']): ?>
      <a class="psc-portal-menu-today-link" data-testid="portal-menu-today-link" href="<?php echo esc_url($psc_portal_menu['reset_url']); ?>"><?php esc_html_e('Revenir à cette semaine', 'periscolaire-registration'); ?></a>
    <?php endif; ?>
  </div>

  <a class="psc-portal-menu-nav-btn" data-testid="portal-menu-nav-next" href="<?php echo esc_url($psc_portal_menu['next_url']); ?>" aria-label="<?php esc_attr_e('Semaine suivante', 'periscolaire-registration'); ?>">&rarr;</a>
</div>

<?php
$psc_menu_semaine = $psc_portal_menu;
$psc_menu_classe  = 'psc-portal-menu';
$psc_menu_testids = array('table' => 'portal-menu-table', 'no_school' => 'portal-menu-no-school', 'empty' => 'portal-menu-empty');
include PSC_PATH . 'templates/partials/menu-semaine.php';
