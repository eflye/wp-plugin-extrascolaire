<?php if (!defined('ABSPATH')) exit; ?>
<?php
/* Rendu comme onglet « Imprimer » de la page « Menus »
   (cf. Psc_Admin_Menu_Print::render_tab()) : ni wrap ni <h1> ici.
   $periode, $erreurs, $semaines (null tant qu'aucune période valide n'est
   demandée) et $auto viennent de render_tab(). */
$psc_semaine_label = function ($monday) {
    return date_i18n('d/m/Y', strtotime($monday));
};
?>
<div class="psc-box psc-box-wide psc-print-controls" data-testid="print-controls">
<h2><?php esc_html_e('Imprimer les menus', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e('Choisissez une période : chaque semaine dont le menu est enregistré s’imprime sur une page, au format A4 paysage. Rien n’est envoyé aux familles.', 'periscolaire-registration'); ?></p>

<?php if ($periode['erreur'] !== ''): ?>
<div class="notice notice-error inline" role="alert" id="psc-print-erreur" data-testid="print-erreur"><p><?php echo esc_html($erreurs[$periode['erreur']]); ?></p></div>
<?php endif; ?>

<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="psc-print-form" data-testid="print-form">
    <input type="hidden" name="page" value="psc_menus">
    <input type="hidden" name="tab" value="imprimer">
    <input type="hidden" name="imprimer" value="1">
    <div>
        <label for="psc-print-debut"><?php esc_html_e('Début de la période', 'periscolaire-registration'); ?></label>
        <input type="date" id="psc-print-debut" name="debut" value="<?php echo esc_attr($periode['debut']); ?>" required<?php echo $periode['erreur'] !== '' ? ' aria-describedby="psc-print-erreur"' : ''; ?>>
    </div>
    <div>
        <label for="psc-print-fin"><?php esc_html_e('Fin de la période', 'periscolaire-registration'); ?></label>
        <input type="date" id="psc-print-fin" name="fin" value="<?php echo esc_attr($periode['fin']); ?>" required<?php echo $periode['erreur'] !== '' ? ' aria-describedby="psc-print-erreur"' : ''; ?>>
    </div>
    <button type="submit" class="button button-primary" data-testid="print-preparer"><?php esc_html_e('Préparer et imprimer', 'periscolaire-registration'); ?></button>
</form>

<?php if ($semaines !== null): ?>
<div class="psc-print-bilan" data-testid="print-bilan">
<?php if ($semaines['pages']): ?>
    <p><strong><?php
    echo esc_html(sprintf(
        /* translators: %d: nombre de menus, donc de pages imprimées. */
        _n('%d menu à imprimer, sur une page.', '%d menus à imprimer, un par page.', count($semaines['pages']), 'periscolaire-registration'),
        count($semaines['pages'])
    ));
    ?></strong>
    <?php esc_html_e('Si la fenêtre d’impression ne s’est pas ouverte, ou pour la rouvrir :', 'periscolaire-registration'); ?>
    <button type="button" class="button" data-psc-print data-testid="print-lancer"><?php esc_html_e('Imprimer', 'periscolaire-registration'); ?></button></p>
    <p class="description"><?php esc_html_e('Dans la fenêtre d’impression, gardez l’orientation « Paysage » et cochez « Graphiques d’arrière-plan » pour conserver les couleurs des jours.', 'periscolaire-registration'); ?></p>
<?php else: ?>
    <p><strong data-testid="print-aucun"><?php esc_html_e('Aucun menu enregistré sur cette période : rien à imprimer.', 'periscolaire-registration'); ?></strong></p>
<?php endif; ?>
<?php if ($semaines['sans_menu']): ?>
    <p data-testid="print-sans-menu"><?php
    esc_html_e('Semaines sans menu enregistré, non imprimées :', 'periscolaire-registration');
    echo ' ' . esc_html(implode(', ', array_map($psc_semaine_label, $semaines['sans_menu']))) . '.';
    ?></p>
<?php endif; ?>
<?php if ($semaines['fermees']): ?>
    <p data-testid="print-fermees"><?php
    esc_html_e('Semaines sans cantine (vacances, fermeture), non imprimées :', 'periscolaire-registration');
    echo ' ' . esc_html(implode(', ', array_map($psc_semaine_label, $semaines['fermees']))) . '.';
    ?></p>
<?php endif; ?>
</div>
<?php endif; ?>
</div>

<?php if ($semaines !== null && $semaines['pages']): ?>
<div class="psc-menu-print-pages"<?php echo $auto ? ' data-psc-auto-print' : ''; ?> data-testid="print-pages">
<?php foreach ($semaines['pages'] as $psc_monday => $psc_page): ?>
<section class="psc-menu-print-page" data-testid="print-page-<?php echo esc_attr($psc_monday); ?>">
    <header class="psc-menu-print-entete">
        <p class="psc-menu-print-surtitre"><?php esc_html_e('Menu de la cantine', 'periscolaire-registration'); ?></p>
        <h3><?php echo esc_html($psc_page['label']); ?></h3>
    </header>
    <div class="psc-menu-print-jours">
    <?php foreach ($psc_page['jours'] as $psc_jour => $psc_col): ?>
        <section class="psc-menu-print-jour psc-choix-jour-<?php echo esc_attr($psc_jour); ?>" data-testid="print-jour-<?php echo esc_attr($psc_monday . '-' . $psc_jour); ?>">
            <h4><?php echo esc_html($psc_col['label']); ?></h4>
            <div class="psc-menu-print-plats">
            <?php if (!$psc_col['ouvert']): ?>
                <p class="psc-menu-print-vide"><?php esc_html_e('Pas de cantine', 'periscolaire-registration'); ?></p>
            <?php elseif ($psc_col['dish'] === ''): ?>
                <p class="psc-menu-print-vide"><?php esc_html_e('Menu non renseigné', 'periscolaire-registration'); ?></p>
            <?php else: ?>
                <?php echo Psc_Menus::render_dishes($psc_col['dish'], 'frontend', $psc_col['types']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML échappé par render_dishes(). ?>
            <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
    <footer class="psc-menu-print-pied">
        <?php echo Psc_Menus::render_legend($psc_page['jours']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML échappé par render_legend(). ?>
        <?php if ($psc_page['origine'] !== ''): ?>
        <p class="psc-menu-print-origine"><strong><?php esc_html_e('Origine de la viande :', 'periscolaire-registration'); ?></strong> <?php echo esc_html($psc_page['origine']); ?></p>
        <?php endif; ?>
    </footer>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>
