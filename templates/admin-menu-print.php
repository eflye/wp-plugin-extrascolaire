<?php if (!defined('ABSPATH')) exit; ?>
<?php
/* Rendu comme onglet « Imprimer » de la page « Menus »
   (cf. Psc_Admin_Menu_Print::render_tab()) : ni wrap ni <h1> ici.
   $periode, $erreurs et $semaines (null tant qu'aucune période valide n'est
   demandée ; sinon cf. Psc_Menu_Affiche::semaines()) viennent de
   render_tab(). Les affiches elles-mêmes s'ouvrent hors de l'administration
   (cf. Psc_Menu_Affiche::handle()). */
$psc_semaine_label = function ($monday) {
    return date_i18n('d/m/Y', strtotime($monday));
};
$psc_pages = ($semaines !== null) ? $semaines['pages'] : array();
?>
<div class="psc-box psc-box-wide psc-print-controls" data-testid="print-controls">
<h2><?php esc_html_e('Imprimer les menus', 'periscolaire-registration'); ?></h2>
<p><?php esc_html_e('Choisissez une période : chaque semaine dont le menu est enregistré donne une affiche, au format A4 paysage. Rien n’est envoyé aux familles.', 'periscolaire-registration'); ?></p>

<?php if ($periode['erreur'] !== ''): ?>
<div class="notice notice-error inline" role="alert" id="psc-print-erreur" data-testid="print-erreur"><p><?php echo esc_html($erreurs[$periode['erreur']]); ?></p></div>
<?php endif; ?>

<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="psc-print-form" data-testid="print-form">
    <input type="hidden" name="page" value="psc_menus">
    <input type="hidden" name="tab" value="imprimer">
    <div>
        <label for="psc-print-debut"><?php esc_html_e('Début de la période', 'periscolaire-registration'); ?></label>
        <input type="date" id="psc-print-debut" name="debut" value="<?php echo esc_attr($periode['debut']); ?>" required<?php echo $periode['erreur'] !== '' ? ' aria-describedby="psc-print-erreur"' : ''; ?>>
    </div>
    <div>
        <label for="psc-print-fin"><?php esc_html_e('Fin de la période', 'periscolaire-registration'); ?></label>
        <input type="date" id="psc-print-fin" name="fin" value="<?php echo esc_attr($periode['fin']); ?>"<?php echo $periode['debut'] !== '' ? ' min="' . esc_attr($periode['debut']) . '"' : ''; ?> required<?php echo $periode['erreur'] !== '' ? ' aria-describedby="psc-print-erreur"' : ''; ?>>
    </div>
    <button type="submit" class="button<?php echo $psc_pages ? '' : ' button-primary'; ?>" data-testid="print-preparer"><?php esc_html_e('Préparer les affiches', 'periscolaire-registration'); ?></button>
</form>

<?php if ($semaines !== null): ?>
<div class="psc-print-bilan" data-testid="print-bilan">
<?php if ($psc_pages): ?>
    <p><strong><?php
    echo esc_html(sprintf(
        /* translators: %d: nombre d'affiches de menu, une par semaine. */
        _n('%d affiche à imprimer.', '%d affiches à imprimer, une par page.', count($psc_pages), 'periscolaire-registration'),
        count($psc_pages)
    ));
    ?></strong></p>
    <p>
        <a class="button button-primary" href="<?php echo esc_url(Psc_Menu_Affiche::url(array('debut' => $periode['debut'], 'fin' => $periode['fin']))); ?>" target="_blank" rel="noopener" data-testid="print-ouvrir"><?php
            esc_html_e('Ouvrir les affiches', 'periscolaire-registration');
        ?><span class="screen-reader-text"> <?php esc_html_e('(nouvel onglet)', 'periscolaire-registration'); ?></span></a>
    </p>
    <p class="description"><?php esc_html_e('Les affiches s’ouvrent dans un nouvel onglet, hors de l’administration : imprimez-les depuis le navigateur, en gardant l’orientation « Paysage ».', 'periscolaire-registration'); ?></p>
    <ul class="psc-print-semaines" data-testid="print-semaines">
    <?php foreach ($psc_pages as $psc_monday => $psc_page): ?>
        <li>
            <?php echo esc_html(Psc_Frontend_Menus::week_range_label($psc_monday)); ?> —
            <a href="<?php echo esc_url(Psc_Menu_Affiche::url(array('semaine' => $psc_monday))); ?>" target="_blank" rel="noopener" data-testid="print-semaine-<?php echo esc_attr($psc_monday); ?>"><?php
                esc_html_e('affiche seule', 'periscolaire-registration');
            ?><span class="screen-reader-text"> <?php
                echo esc_html(sprintf(
                    /* translators: %s: date du lundi de la semaine (jj/mm/aaaa). */
                    __('de la semaine du %s (nouvel onglet)', 'periscolaire-registration'),
                    $psc_semaine_label($psc_monday)
                ));
            ?></span></a>
        </li>
    <?php endforeach; ?>
    </ul>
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
