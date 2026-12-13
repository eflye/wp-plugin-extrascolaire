<?php
/**
 * Bascule « Espace familles / Espace intervenants » : seul balisage de la
 * bascule, rendu par Psc_Espaces::render() (INT-13).
 *
 * @var string                $psc_espace_courant  'familles' ou 'intervenants'.
 * @var array<string, string> $psc_espaces_liens   URL de chaque espace, '' si sa page n'existe pas.
 * @var bool                  $psc_espaces_bandeau Sur-titre et filet (visiteur, écran de code).
 */
if (!defined('ABSPATH')) exit;

$psc_espaces_libelles = array(
    'familles'     => __('Espace familles', 'periscolaire-registration'),
    'intervenants' => __('Espace intervenants', 'periscolaire-registration'),
);
$psc_espace_autre = $psc_espace_courant === 'familles' ? 'intervenants' : 'familles';
?>
<div class="psc-espaces <?php echo $psc_espaces_bandeau ? 'psc-espaces--bandeau' : 'psc-espaces--compact'; ?>" data-testid="espaces" data-espace="<?php echo esc_attr($psc_espace_courant); ?>">
  <?php if ($psc_espaces_bandeau): ?>
  <p class="psc-espaces-brand"><?php esc_html_e('Service périscolaire', 'periscolaire-registration'); ?></p>
  <?php endif; ?>
  <?php if ($psc_espaces_liens[$psc_espace_autre] !== ''): ?>
  <nav class="psc-espaces-nav" aria-label="<?php esc_attr_e('Changer d\'espace', 'periscolaire-registration'); ?>" data-testid="espaces-switch">
    <ul class="psc-espaces-list">
      <?php foreach ($psc_espaces_libelles as $psc_espace => $psc_espace_libelle): ?>
      <li>
        <?php if ($psc_espace === $psc_espace_courant): ?>
        <span class="psc-espaces-item is-current" aria-current="page" data-testid="espaces-<?php echo esc_attr($psc_espace); ?>"><?php echo esc_html($psc_espace_libelle); ?></span>
        <?php else: ?>
        <a class="psc-espaces-item" href="<?php echo esc_url($psc_espaces_liens[$psc_espace]); ?>" data-testid="espaces-<?php echo esc_attr($psc_espace); ?>"><?php echo esc_html($psc_espace_libelle); ?></a>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </nav>
  <?php endif; ?>
</div>
<?php if ($psc_espaces_bandeau): ?>
<div class="psc-espaces-hairline" aria-hidden="true"><span class="line"></span><span class="dot"></span><span class="line"></span></div>
<?php endif; ?>
