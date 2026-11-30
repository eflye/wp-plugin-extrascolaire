<?php if (!defined('ABSPATH')) exit; ?>
<?php
/**
 * Affiche A4 paysage du menu de la cantine, à imprimer pour le tableau
 * extérieur de l'école.
 *
 * Document HTML autonome : ni thème, ni barre d'administration, ni
 * wp_head(). Seuls le menu et les dates y figurent.
 *
 * Variable attendue :
 *   $affiches  Liste non vide ; une feuille A4 par élément :
 *     - semaine     string  Lundi de la semaine (AAAA-MM-JJ).
 *     - titre       string  « Semaine du 3 au 7 mars ».
 *     - jours       array   clé => libellé, dans l'ordre (3 à 5 colonnes).
 *     - categories  array   clé => libellé, catégories non vides, dans l'ordre.
 *     - cases       array   [catégorie][jour] => array(
 *                             'plats' => array(array('nom' => string, 'labels' => string[])),
 *                             'vide'  => '' | 'plat_complet' | 'tiret').
 *     - mentions  string[]  Mentions présentes sur la feuille (légende), cf. Psc_Menus::LABELS.
 *
 * Styles : assets/css/affiche-menu.css. Les deux seuls scripts de la page
 * sont en bas de document (bouton « Imprimer », tenue sur une page).
 */

$affiches = isset($affiches) && is_array($affiches) ? array_values($affiches) : array();

// Icônes des catégories, au trait (décoratives : le libellé suit toujours).
$icones = array(
    'entree'         => '<svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path d="M4 15h24a12 9 0 0 1-24 0Z" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round"/><path d="M11 15c0-5 3-8 7-9M17 15c1-3 4-5 7-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>',
    'plat'           => '<svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><circle cx="17" cy="16" r="10" fill="none" stroke="currentColor" stroke-width="2.4"/><circle cx="17" cy="16" r="5.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M4 5v8M2.5 5v5a1.5 1.5 0 0 0 3 0V5M4 13v14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
    'accompagnement' => '<svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path d="M8 26 22 10l3 3L11 27Z" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round"/><path d="M22 10c0-3 1-5 3-6M23.5 11.5c2-1 4-1 6 0M22 10c-2-1-3-3-3-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    'fromage'        => '<svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path d="M4 22 26 9l2 4v11H4Z" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round"/><path d="M4 22h24" stroke="currentColor" stroke-width="2.4"/><circle cx="20" cy="18" r="1.8" fill="currentColor"/><circle cx="13" cy="19.5" r="1.3" fill="currentColor"/></svg>',
    'dessert'        => '<svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path d="M16 10c-4-3-11-1-11 7 0 6 5 11 8 11 1.5 0 2-1 3-1s1.5 1 3 1c3 0 8-5 8-11 0-8-7-10-11-7Z" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round"/><path d="M16 10c0-3 1-5 3-6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>',
);

// Feuille de l'en-tête (deux aplats ; la seconde est retournée par la CSS).
$feuille = '<path d="M24 44C24 30 30 16 44 6 42 26 36 38 24 44Z" fill="#E3B505"/><path d="M24 44C24 32 16 20 4 14 6 30 12 40 24 44Z" fill="#1F3D2B"/>';

// Mentions des plats : le bio garde sa pastille de texte « BIO », les autres
// mentions portent leur icône (texte alternatif), expliquée dans la légende.
$mentions = Psc_Menus::quality_labels();
$marque   = function ($label) use ($mentions) {
    if ($label === 'bio') return '<span class="bio">' . esc_html__('BIO', 'periscolaire-registration') . '</span>';
    return '<img class="picto" data-label="' . esc_attr($label) . '" src="' . esc_url($mentions[$label]['url']) . '" alt="' . esc_attr($mentions[$label]['alt']) . '">';
};

$titre_page = __('Menu de la cantine', 'periscolaire-registration');
if ($affiches) {
    $premier = isset($affiches[0]['titre']) ? (string) $affiches[0]['titre'] : '';
    $dernier = isset($affiches[count($affiches) - 1]['titre']) ? (string) $affiches[count($affiches) - 1]['titre'] : '';
    if (count($affiches) > 1 && $dernier !== '' && $dernier !== $premier) {
        /* translators: 1: titre de la première semaine, 2: titre de la dernière semaine. */
        $titre_page = sprintf(__('Menu de la cantine — %1$s – %2$s', 'periscolaire-registration'), $premier, $dernier);
    } elseif ($premier !== '') {
        /* translators: %s: titre de la semaine, par exemple « Semaine du 3 au 7 mars ». */
        $titre_page = sprintf(__('Menu de la cantine — %s', 'periscolaire-registration'), $premier);
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr(get_bloginfo('language')); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html($titre_page); ?></title>
<link rel="stylesheet" href="<?php echo esc_url(PSC_URL . 'assets/css/affiche-menu.css?ver=' . PSC_VERSION); ?>">
</head>
<body>
<div class="outils">
    <button type="button" class="imprimer" data-affiche-imprimer data-testid="affiche-imprimer"><?php esc_html_e('Imprimer', 'periscolaire-registration'); ?></button>
    <p class="alerte" role="alert" data-affiche-alerte data-testid="affiche-alerte" hidden><?php esc_html_e('Ce menu est trop long pour tenir sur une page : le bas de l’affiche est coupé. Raccourcissez les libellés des plats, puis rouvrez l’affiche.', 'periscolaire-registration'); ?></p>
</div>
<main>
<?php foreach ($affiches as $i => $affiche) :
    $jours      = isset($affiche['jours']) && is_array($affiche['jours']) ? $affiche['jours'] : array();
    $categories = isset($affiche['categories']) && is_array($affiche['categories']) ? $affiche['categories'] : array();
    $cases      = isset($affiche['cases']) && is_array($affiche['cases']) ? $affiche['cases'] : array();
    $id_titre   = 'affiche-titre-' . ($i + 1);
    $id_semaine = 'affiche-semaine-' . ($i + 1);

    // Légende : un label n'y figure que s'il est présent sur la feuille.
    $legendes = array();
    foreach (isset($affiche['mentions']) && is_array($affiche['mentions']) ? $affiche['mentions'] : array() as $label) {
        if (!isset($mentions[$label])) continue;
        $legendes[] = array('label' => $label, 'texte' => $label === 'bio' ? __('Produit issu de l’agriculture biologique', 'periscolaire-registration') : $mentions[$label]['alt']);
    }
    $pied_long = count($legendes) > 3;
    $legendes[] = array('label' => '', 'texte' => __('Bon appétit !', 'periscolaire-registration'));
    ?>
    <article class="sheet" data-testid="affiche-feuille" data-semaine="<?php echo esc_attr(isset($affiche['semaine']) ? $affiche['semaine'] : ''); ?>">
        <header class="head">
            <svg class="feuille" width="46" height="46" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><?php echo $feuille; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG statique défini plus haut. ?></svg>
            <div class="titles">
                <h1 class="title" id="<?php echo esc_attr($id_titre); ?>"><?php esc_html_e('Menu de la cantine', 'periscolaire-registration'); ?></h1>
                <p class="week" id="<?php echo esc_attr($id_semaine); ?>"><?php echo esc_html(isset($affiche['titre']) ? $affiche['titre'] : ''); ?></p>
            </div>
            <svg class="feuille feuille--droite" width="46" height="46" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><?php echo $feuille; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG statique défini plus haut. ?></svg>
        </header>

        <div class="grid" role="table" aria-labelledby="<?php echo esc_attr($id_titre . ' ' . $id_semaine); ?>" style="<?php echo esc_attr('--jours:' . max(1, count($jours)) . ';--categories:' . count($categories)); ?>">
            <div class="ligne" role="row">
                <div class="coin" role="columnheader"><span class="sr-only"><?php esc_html_e('Catégorie', 'periscolaire-registration'); ?></span></div>
                <?php foreach ($jours as $jour => $libelle_jour) : ?>
                    <div class="day" role="columnheader" data-jour="<?php echo esc_attr($jour); ?>"><?php echo esc_html($libelle_jour); ?></div>
                <?php endforeach; ?>
            </div>
            <?php foreach ($categories as $categorie => $libelle_categorie) : ?>
                <div class="ligne" role="row">
                    <div class="cat" role="rowheader" data-categorie="<?php echo esc_attr($categorie); ?>">
                        <?php
                        if (isset($icones[$categorie])) {
                            echo $icones[$categorie]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG statique défini plus haut.
                        }
                        ?>
                        <span><?php echo esc_html($libelle_categorie); ?></span>
                    </div>
                    <?php foreach ($jours as $jour => $libelle_jour) :
                        $case  = isset($cases[$categorie][$jour]) && is_array($cases[$categorie][$jour]) ? $cases[$categorie][$jour] : array();
                        $plats = isset($case['plats']) && is_array($case['plats']) ? $case['plats'] : array();
                        $vide  = isset($case['vide']) ? (string) $case['vide'] : '';
                        ?>
                        <?php if ($plats) : ?>
                            <div class="cell" role="cell" data-categorie="<?php echo esc_attr($categorie); ?>" data-jour="<?php echo esc_attr($jour); ?>">
                                <?php foreach ($plats as $plat) :
                                    $labels = isset($plat['labels']) && is_array($plat['labels']) ? array_intersect(array_keys($mentions), $plat['labels']) : array();
                                    ?>
                                    <span class="plat">
                                        <span class="nom"><?php echo esc_html(isset($plat['nom']) ? $plat['nom'] : ''); ?></span>
                                        <?php if ($labels) : ?>
                                            <span class="pastilles">
                                                <?php foreach ($labels as $label) : ?>
                                                    <?php echo $marque($label); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé dans $marque. ?>
                                                <?php endforeach; ?>
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($vide === 'plat_complet') : ?>
                            <div class="cell none" role="cell" data-categorie="<?php echo esc_attr($categorie); ?>" data-jour="<?php echo esc_attr($jour); ?>"><?php esc_html_e('Plat complet', 'periscolaire-registration'); ?></div>
                        <?php else : ?>
                            <div class="cell tiret" role="cell" data-categorie="<?php echo esc_attr($categorie); ?>" data-jour="<?php echo esc_attr($jour); ?>"><span aria-hidden="true">—</span><span class="sr-only"><?php esc_html_e('Aucun plat', 'periscolaire-registration'); ?></span></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <footer class="foot<?php echo $pied_long ? ' foot--long' : ''; ?>">
            <?php foreach ($legendes as $n => $legende) : ?>
                <?php if ($n > 0) : ?><span class="sep<?php echo $legende['label'] === '' ? ' salut' : ''; ?>" aria-hidden="true">·</span><?php endif; ?>
                <span class="legende<?php echo $legende['label'] === '' ? ' salut' : ''; ?>"<?php echo $legende['label'] !== '' ? ' data-legende="' . esc_attr($legende['label']) . '"' : ''; ?>>
                    <?php if ($legende['label'] !== '') : ?>
                        <?php echo str_replace(' alt="' . esc_attr($mentions[$legende['label']]['alt']) . '"', ' alt=""', $marque($legende['label'])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé dans $marque ; l'icône est décorative ici, son texte suit. ?>
                    <?php endif; ?>
                    <span><?php echo esc_html($legende['texte']); ?></span>
                </span>
            <?php endforeach; ?>
        </footer>
    </article>
<?php endforeach; ?>
</main>
<script>
(function () {
    'use strict';

    // Bouton « Imprimer » (masqué à l'impression par la feuille de styles).
    var bouton = document.querySelector('[data-affiche-imprimer]');
    if (bouton) {
        bouton.addEventListener('click', function () { ajuster(); window.print(); });
    }

    // Tenue sur une page : si le contenu d'une feuille dépasse, la taille des
    // plats (--dish) baisse par paliers de 1 px, jusqu'à 18 px ; au-delà, la
    // feuille passe en présentation resserrée (.sheet--dense).
    var MIN = 18;

    function deborde(feuille) {
        var style = getComputedStyle(feuille);
        var cadre = feuille.getBoundingClientRect();
        var pied = feuille.lastElementChild ? feuille.lastElementChild.getBoundingClientRect() : cadre;
        var limite = cadre.bottom - parseFloat(style.paddingBottom) - parseFloat(style.borderBottomWidth || 0);
        return pied.bottom > limite + 0.5 || feuille.scrollHeight > feuille.clientHeight || feuille.scrollWidth > feuille.clientWidth;
    }

    function ajuster() {
        var coupee = false;
        Array.prototype.forEach.call(document.querySelectorAll('.sheet'), function (feuille) {
            var taille = parseFloat(getComputedStyle(feuille).getPropertyValue('--dish')) || 23;
            while (taille > MIN && deborde(feuille)) {
                taille -= 1;
                feuille.style.setProperty('--dish', taille + 'px');
            }
            if (deborde(feuille)) {
                feuille.classList.add('sheet--dense');
            }
            // Au-delà, rien ne rattrape le débordement : on le dit à l'écran
            // plutôt que de laisser imprimer une affiche coupée sans le savoir.
            if (deborde(feuille)) {
                coupee = true;
            }
        });
        var alerte = document.querySelector('[data-affiche-alerte]');
        if (alerte) {
            alerte.hidden = !coupee;
        }
    }

    // Impression lancée avant la fin du chargement (Ctrl/Cmd + P) : on ajuste
    // d'abord, avec les polices déjà disponibles.
    window.addEventListener('beforeprint', ajuster);

    // Les mesures n'ont de sens qu'une fois les polices de l'affiche chargées.
    function attendrePolices() {
        if (!document.fonts || !document.fonts.load) {
            return Promise.resolve();
        }
        return Promise.all([
            document.fonts.load("700 44px Fredoka"),
            document.fonts.load("600 17px Fredoka"),
            document.fonts.load("500 23px 'Public Sans'"),
            document.fonts.load("800 13px 'Public Sans'")
        ]).catch(function () {}).then(function () { return document.fonts.ready; });
    }

    function demarrer() {
        attendrePolices().then(function () {
            ajuster();
            document.documentElement.setAttribute('data-affiche-prete', '1');
        });
    }

    if (document.readyState === 'complete') {
        demarrer();
    } else {
        window.addEventListener('load', demarrer);
    }
})();
</script>
</body>
</html>
