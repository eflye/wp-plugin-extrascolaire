<?php if (!defined('ABSPATH')) exit; ?>
<?php
/* Rendu comme onglet « Calendrier » de la page fusionnée « Année scolaire »
   (cf. Psc_Admin_Calendar_V2::page_calendar_v2()) : ni wrap ni <h1> ici,
   fournis par la page hôte. */
?>
<p class="description">
    <?php esc_html_e('Vue visuelle du calendrier — pour fermer une', 'periscolaire-registration'); ?>
    <strong><?php esc_html_e('plage de dates', 'periscolaire-registration'); ?></strong><?php esc_html_e(', faire une correction texte, ou recharger le calendrier officiel, utilisez l\'onglet', 'periscolaire-registration'); ?>
    <a href="<?php echo esc_url(add_query_arg(array('page' => 'psc_school_calendar_v2', 'tab' => 'historique'), admin_url('admin.php'))); ?>"><?php esc_html_e('Historique', 'periscolaire-registration'); ?></a>.
</p>

<div class="psc-box" style="max-width:none;">

<div class="psc-cal2-toolbar">
    <div class="psc-cal2-nav">
        <?php if ($view === 'month'):
            $prev_month = gmdate('Y-m', strtotime($month . '-01 -1 month'));
            $next_month = gmdate('Y-m', strtotime($month . '-01 +1 month'));
        ?>
        <a class="button" href="<?php echo esc_url(add_query_arg(array('view' => 'month', 'month' => $prev_month))); ?>">&larr;</a>
        <h2><?php echo esc_html(date_i18n('F Y', strtotime($month . '-01'))); ?></h2>
        <a class="button" href="<?php echo esc_url(add_query_arg(array('view' => 'month', 'month' => $next_month))); ?>">&rarr;</a>
        <a class="button" href="<?php echo esc_url(add_query_arg(array('view' => 'month', 'month' => substr(psc_today(), 0, 7)))); ?>"><?php esc_html_e("Aujourd'hui", 'periscolaire-registration'); ?></a>
        <?php else:
            $prev_week = gmdate('Y-m-d', strtotime($dates[0] . ' -7 days'));
            $next_week = gmdate('Y-m-d', strtotime($dates[0] . ' +7 days'));
        ?>
        <a class="button" href="<?php echo esc_url(add_query_arg(array('view' => 'week', 'week' => $prev_week))); ?>">&larr;</a>
        <h2><?php echo esc_html(date_i18n('d/m', strtotime($dates[0]))) . ' – ' . esc_html(date_i18n('d/m/Y', strtotime(end($dates)))); ?></h2>
        <a class="button" href="<?php echo esc_url(add_query_arg(array('view' => 'week', 'week' => $next_week))); ?>">&rarr;</a>
        <a class="button" href="<?php echo esc_url(add_query_arg(array('view' => 'week', 'week' => psc_today()))); ?>"><?php esc_html_e('Cette semaine', 'periscolaire-registration'); ?></a>
        <?php endif; ?>
    </div>
    <div class="psc-cal2-view-switch">
        <a class="button <?php echo $view === 'month' ? 'button-primary' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('view' => 'month', 'month' => substr(psc_today(), 0, 7), 'week' => false))); ?>"><?php esc_html_e('Mois', 'periscolaire-registration'); ?></a>
        <a class="button <?php echo $view === 'week' ? 'button-primary' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('view' => 'week', 'week' => $dates[0], 'month' => false))); ?>"><?php esc_html_e('Semaine', 'periscolaire-registration'); ?></a>
    </div>
</div>

<div class="psc-cal2-legend">
    <span><span class="psc-cal2-legend-swatch" style="background:#f4faf3;border:1px solid #b8dfb8;"></span><?php esc_html_e('Ouvert', 'periscolaire-registration'); ?></span>
    <span><span class="psc-cal2-legend-swatch" style="background:#fdf2f2;border:1px solid #f0b8b8;"></span><?php esc_html_e('Fermé (jour)', 'periscolaire-registration'); ?></span>
    <span><span class="psc-cal2-legend-swatch" style="background:#f6f7f7;border:1px solid #dcdcde;"></span><?php esc_html_e('Hors année scolaire', 'periscolaire-registration'); ?></span>
    <span><span class="psc-cal2-legend-swatch" style="background:#d63638;"></span><?php esc_html_e('Prestation fermée', 'periscolaire-registration'); ?></span>
    <span><?php esc_html_e('Cliquez sur un jour pour le fermer/réouvrir, en tout ou en partie.', 'periscolaire-registration'); ?></span>
</div>

<div class="psc-cal2-grid <?php echo $view === 'week' ? 'psc-cal2-grid--week' : ''; ?>">
<?php foreach (array(__('Lun', 'periscolaire-registration'), __('Mar', 'periscolaire-registration'), __('Mer', 'periscolaire-registration'), __('Jeu', 'periscolaire-registration'), __('Ven', 'periscolaire-registration'), __('Sam', 'periscolaire-registration'), __('Dim', 'periscolaire-registration')) as $wd): ?>
    <div class="psc-cal2-weekday"><?php echo esc_html($wd); ?></div>
<?php endforeach; ?>

<?php foreach ($dates as $date):
    $d = $days[$date];
    $in_month = $view === 'month' ? (substr($date, 0, 7) === $month) : true;
?>
    <div class="psc-cal2-day psc-cal2-day--<?php echo esc_attr($d['status']); ?><?php echo $in_month ? '' : ' psc-cal2-day--dimmed'; ?>"
         <?php if ($d['status'] !== 'out_of_term'): ?>data-date="<?php echo esc_attr($date); ?>" data-status="<?php echo esc_attr($d['status']); ?>"<?php endif; ?>
         <?php if ($d['status'] === 'closed_day'): ?>data-category="<?php echo esc_attr($d['category']); ?>" data-reopenable="<?php echo $d['reopenable'] ? '1' : '0'; ?>"<?php endif; ?>
         <?php if ($d['status'] === 'open'): foreach ($d['services'] as $code => $svc): ?>
         data-closed-<?php echo esc_attr(strtolower($code)); ?>="<?php echo $svc['closed'] ? '1' : '0'; ?>"
         <?php endforeach; endif; ?>>
        <div class="psc-cal2-daynum"><?php echo (int) substr($date, 8, 2); ?></div>

        <?php if ($d['status'] === 'out_of_term'): ?>
            <span class="psc-cal2-badge psc-cal2-badge--muted"><?php esc_html_e('Hors année scolaire', 'periscolaire-registration'); ?></span>
        <?php elseif ($d['status'] === 'closed_day'): ?>
            <span class="psc-cal2-badge psc-cal2-badge--closed"><?php echo esc_html($d['label']); ?></span>
        <?php else: ?>
            <span class="psc-cal2-badge psc-cal2-badge--open"><?php esc_html_e('Ouvert', 'periscolaire-registration'); ?></span>
            <div class="psc-cal2-services">
            <?php foreach ($d['services'] as $code => $svc):
                $lbl = isset($services_meta[$code]) ? $services_meta[$code]['label'] : $code;
            ?>
                <span class="psc-cal2-pill <?php echo $svc['closed'] ? 'psc-cal2-pill--closed' : 'psc-cal2-pill--open'; ?>">
                    <?php echo esc_html($lbl); ?><?php if ($svc['count']): ?> (<?php
                        if ($svc['sans_repas']) {
                            /* translators: 1: enfants présents au midi, 2: dont enfants sans repas fourni. */
                            echo esc_html(sprintf(__('%1$d, dont %2$d sans repas', 'periscolaire-registration'), (int) $svc['count'], (int) $svc['sans_repas']));
                        } else {
                            echo (int) $svc['count'];
                        }
                    ?>)<?php endif; ?>
                </span>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>

</div>

<div id="psc-cal2-modal-backdrop" class="psc-cal2-modal-backdrop" hidden></div>
<?php /* Boîte de dialogue pilotée par PscDialog (assets/js/psc-dialog.js) :
   focus piégé, Échap, retour du focus au jour du calendrier. */ ?>
<div id="psc-cal2-modal" class="psc-cal2-modal" role="dialog" aria-modal="true" aria-labelledby="psc-cal2-modal-title" aria-describedby="psc-cal2-modal-body" tabindex="-1" hidden>
    <h3 id="psc-cal2-modal-title"></h3>
    <p id="psc-cal2-modal-body"></p>
    <div class="psc-cal2-modal-actions" style="flex-direction:column;align-items:stretch;">
        <label for="psc-cal2-modal-label"><?php esc_html_e('Motif (optionnel)', 'periscolaire-registration'); ?></label>
        <input type="text" id="psc-cal2-modal-label" maxlength="191">
        <div style="display:flex;justify-content:flex-end;gap:8px;">
            <button type="button" class="button" id="psc-cal2-modal-cancel"><?php esc_html_e('Annuler', 'periscolaire-registration'); ?></button>
            <button type="button" class="button button-primary" id="psc-cal2-modal-confirm"><?php esc_html_e('Confirmer', 'periscolaire-registration'); ?></button>
        </div>
    </div>
</div>
