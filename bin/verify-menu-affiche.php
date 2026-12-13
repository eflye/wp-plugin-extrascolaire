<?php
/**
 * Vérifie les données de l'affiche A4 du menu de cantine d'une semaine
 * (Psc_Menu_Affiche), contrat du gabarit templates/affiche-menu.php.
 *
 *   wp --require=wp-content/plugins/periscolaire-registration/bin/verify-menu-affiche.php verify-menu-affiche
 *
 * Couvre :
 *  - le titre : semaine dans un mois, semaine à cheval sur deux mois ;
 *  - la grille : un jour fermé n'a pas de colonne, une catégorie vide toute
 *    la semaine n'a pas de ligne, une case par catégorie et par jour ;
 *  - les cases vides : tiret, « plat complet » (annoncé par le libellé du
 *    plat, ou saisi à la place de l'accompagnement) ;
 *  - les mentions : bio, durable, mots-clés cumulés, étoiles et mots-clés
 *    retirés des libellés, légende limitée aux mentions présentes ;
 *  - un menu ancien, sans types : plats répartis dans l'ordre du service ;
 *  - rien à afficher (pas de menu, aucun plat, semaine fermée) : null ;
 *  - les semaines d'une période : affiches, sans menu, fermées, borne ;
 *  - l'adresse de l'affiche et les habilitations déclarées.
 *
 * La route elle-même (403, 400, 404, page servie) est vérifiée par
 * tests/menu-impression.spec.ts.
 *
 * Données scopées (mars 2093, fermetures « verify-menu-affiche »), purgées
 * avant et après.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

require_once __DIR__ . '/lib-annee-test.php';

WP_CLI::add_command('verify-menu-affiche', function () {

    if (!class_exists('Psc_Menus') || !class_exists('Psc_Menu_Affiche')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    global $wpdb;
    $t_menu = psc_table('menus');
    $t_cal  = psc_table('school_calendar');
    $s1 = '2093-03-02'; // menu par type, jeudi fermé
    $s2 = '2093-03-09'; // menu ancien, sans types
    $s3 = '2093-03-16'; // semaine ouverte, menu sans aucun plat
    $s4 = '2093-03-23'; // semaine entièrement fermée, menu pourtant en base
    $s5 = '2093-03-30'; // semaine ouverte, sans menu
    $fermes = array('2093-03-05', '2093-03-23', '2093-03-24', '2093-03-26', '2093-03-27');

    $failures = array();
    $checks   = 0;
    $check = function ($condition, $label) use (&$failures, &$checks) {
        $checks++;
        if (!$condition) $failures[] = $label;
    };

    $purge = function () use ($wpdb, $t_menu, $t_cal) {
        $wpdb->query("DELETE FROM $t_menu WHERE semaine_debut BETWEEN '2093-03-01' AND '2093-04-10'");
        $wpdb->delete($t_cal, array('label' => 'verify-menu-affiche'));
        psc_verify_purge_annee_de_test('2093-03-02');
        Psc_School_Calendar::flush_closed_cache();
    };
    $mois = function ($date) { return date_i18n('F', strtotime($date)); };
    $noms = function ($case) { return wp_list_pluck($case['plats'], 'nom'); };

    $purge();

    try {
        /* ---------------- 1. Titre ---------------- */
        $check(Psc_Menu_Affiche::titre_semaine(array('2093-03-02', '2093-03-06')) === 'Semaine du 2 au 6 ' . $mois('2093-03-02'), 'titre : semaine dans un seul mois');
        $check(Psc_Menu_Affiche::titre_semaine(array('2093-09-28', '2093-10-02')) === 'Semaine du 28 ' . $mois('2093-09-28') . ' au 2 ' . $mois('2093-10-02'), 'titre : semaine à cheval sur deux mois');
        // Seules la première et la dernière date comptent.
        $check(Psc_Menu_Affiche::titre_semaine(array('2093-03-02', '2093-03-03', '2093-03-05', '2093-03-06')) === Psc_Menu_Affiche::titre_semaine(array('2093-03-02', '2093-03-06')), 'titre : dates intermédiaires prises en compte');
        $check(strpos(Psc_Menu_Affiche::titre_semaine(array('2093-03-02', '2093-03-06')), '2093') === false, 'titre : année affichée');
        $check(Psc_Menu_Affiche::titre_semaine(array()) === '' && Psc_Menu_Affiche::titre_semaine(array('2093-03-02', 'demain')) === '', 'titre : dates invalides acceptées');

        /* ---------------- 2. Préparation ---------------- */
        psc_verify_annee_de_test($s1);
        $check(count(psc_open_days($s1)) === 4 && count(psc_open_days($s4)) === 4, 'préparation : les semaines de test n’ont pas leurs quatre jours de cantine');
        // Menus enregistrés avant les fermetures : un jour fermé après coup
        // garde son texte en base, l'affiche ne doit pas le montrer.
        Psc_Menus::save(0, $s1, array(
            'lundi'    => array('entree' => 'Carottes râpées*', 'plat' => 'Poulet fermier rôti**', 'accompagnement' => 'Riz #local #cru', 'dessert' => "Pomme\nBiscuit*"),
            'mardi'    => array('entree' => 'Taboulé', 'plat' => 'Lasagnes (Plat Complet)', 'dessert' => 'Compote'),
            'jeudi'    => array('plat' => 'Plat du jeudi fermé**', 'fromage' => 'Brie'),
            'vendredi' => array('plat' => 'Hachis parmentier', 'accompagnement' => 'Plat complet'),
        ));
        Psc_Menus::save(0, $s2, array('lundi' => "Salade verte\nOmelette\nFrites\nYaourt\nFlan\nFruit", 'mardi' => 'Couscous'));
        Psc_Menus::save(0, $s3, array('lundi' => '', 'mardi' => ''));
        Psc_Menus::save(0, $s4, array('lundi' => array('plat' => 'Plat de la semaine fermée')));
        foreach ($fermes as $date) {
            $wpdb->insert($t_cal, array('jour_date' => $date, 'label' => 'verify-menu-affiche', 'is_closed' => 1, 'source' => 'manual', 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')));
        }
        Psc_School_Calendar::flush_closed_cache();
        $check(array_keys(psc_open_days($s1)) === array('lundi', 'mardi', 'vendredi') && psc_open_days($s4) === array(), 'préparation : fermetures non prises en compte (' . $wpdb->last_error . ')');
        $check((bool) Psc_Menus::get_by_week($s3) && (bool) Psc_Menus::get_by_week($s4), 'préparation : menus de test non enregistrés');

        /* ---------------- 3. Grille d'une semaine ---------------- */
        $a = Psc_Menu_Affiche::data($s1);
        $check(is_array($a) && array_keys($a) === array('semaine', 'titre', 'jours', 'categories', 'cases', 'mentions'), 'données : clés du contrat inattendues');
        if (is_array($a)) {
            $check($a['semaine'] === $s1 && $a['titre'] === 'Semaine du 2 au 6 ' . $mois($s1), 'données : semaine ou titre inattendus');
            $check($a['jours'] === array('lundi' => 'Lundi', 'mardi' => 'Mardi', 'vendredi' => 'Vendredi'), 'colonnes : le jour fermé n’est pas retiré');
            $check($a['categories'] === array('entree' => 'Entrée', 'plat' => 'Plat', 'accompagnement' => 'Accompagnement', 'dessert' => 'Dessert'), 'lignes : catégorie vide conservée (le fromage n’est servi que le jour fermé), ou ordre inattendu');
            $check(array_keys($a['cases']) === array_keys($a['categories']), 'cases : lignes différentes des catégories');
            $complet = true;
            foreach ($a['cases'] as $ligne) {
                if (array_keys($ligne) !== array_keys($a['jours'])) $complet = false;
                foreach ($ligne as $case) {
                    if (!is_array($case) || array_keys($case) !== array('plats', 'vide') || ($case['plats'] ? $case['vide'] !== '' : !in_array($case['vide'], array('tiret', 'plat_complet'), true))) $complet = false;
                }
            }
            $check($complet, 'cases : une case manque, ou sa forme n’est pas celle du contrat');
            $check(strpos(wp_json_encode($a), 'jeudi fermé') === false && strpos(wp_json_encode($a), 'Brie') === false, 'colonnes : un plat du jour fermé est affiché');

            // Labels : étoiles retirées, bio et Label Rouge portés par le plat.
            $check($a['cases']['entree']['lundi'] === array('plats' => array(array('nom' => 'Carottes râpées', 'labels' => array('bio'))), 'vide' => ''), 'labels : plat bio mal décrit');
            $check($a['cases']['plat']['lundi']['plats'] === array(array('nom' => 'Poulet fermier rôti', 'labels' => array('durable'))), 'labels : plat durable mal décrit');
            $check($a['cases']['accompagnement']['lundi']['plats'] === array(array('nom' => 'Riz', 'labels' => array('local', 'cru'))), 'labels : mentions cumulées mal décrites');
            $check($a['cases']['dessert']['lundi']['plats'][0] === array('nom' => 'Pomme', 'labels' => array()), 'labels : plat sans mention mal décrit');
            $check($noms($a['cases']['dessert']['lundi']) === array('Pomme', 'Biscuit') && $a['cases']['dessert']['lundi']['plats'][1]['labels'] === array('bio'), 'cases : deux plats de la même catégorie mal rendus');
            $check($a['mentions'] === array('bio', 'durable', 'local', 'cru'), 'labels : mentions de la légende inattendues');

            // Cases vides.
            $check($a['cases']['entree']['vendredi'] === array('plats' => array(), 'vide' => 'tiret') && $a['cases']['dessert']['vendredi']['vide'] === 'tiret', 'vide : tiret attendu');
            $check($noms($a['cases']['plat']['mardi']) === array('Lasagnes (Plat Complet)') && $a['cases']['accompagnement']['mardi'] === array('plats' => array(), 'vide' => 'plat_complet'), 'vide : plat complet annoncé par le libellé du plat (casse ignorée)');
            $check($a['cases']['accompagnement']['vendredi'] === array('plats' => array(), 'vide' => 'plat_complet'), 'vide : « Plat complet » saisi à la place de l’accompagnement');
        }

        // Sans plat labellisé : pas de légende.
        Psc_Menus::save(0, $s5, array('lundi' => array('plat' => 'Gratin de pâtes, plat complet'), 'mardi' => array('plat' => 'Poisson', 'fromage' => 'Yaourt')));
        $b = Psc_Menu_Affiche::data('2093-04-01'); // un jour quelconque de la semaine
        $check(is_array($b) && $b['semaine'] === $s5 && $b['mentions'] === array(), 'labels : légende annoncée sans plat labellisé, ou semaine non ramenée au lundi');
        if (is_array($b)) {
            $check($b['titre'] === 'Semaine du 30 ' . $mois('2093-03-30') . ' au 3 ' . $mois('2093-04-03'), 'titre : affiche à cheval sur deux mois');
            // L'accompagnement n'a aucun plat de la semaine, mais porte la mention du lundi.
            $check(array_keys($b['categories']) === array('plat', 'accompagnement', 'fromage'), 'lignes : catégories inattendues (plat complet sans autre accompagnement)');
            $check(isset($b['cases']['accompagnement']) && $b['cases']['accompagnement']['lundi']['vide'] === 'plat_complet' && $b['cases']['accompagnement']['mardi']['vide'] === 'tiret', 'vide : plat complet et tiret sur la même ligne');
            $check($b['cases']['fromage']['jeudi'] === array('plats' => array(), 'vide' => 'tiret'), 'cases : jour ouvert sans plat absent de la grille');
        }
        $wpdb->delete($t_menu, array('semaine_debut' => $s5));

        /* ---------------- 4. Menu ancien, sans types ---------------- */
        $menu = Psc_Menus::get_by_week($s2);
        $check($menu && $menu->lundi_types === '' && $menu->mardi_types === '', 'menu ancien : préparation en échec (types présents)');
        $c = Psc_Menu_Affiche::data($s2);
        $check(is_array($c) && array_keys($c['categories']) === Psc_Menus::TYPES && count($c['jours']) === 4, 'menu ancien : grille inattendue');
        if (is_array($c)) {
            $check($noms($c['cases']['entree']['lundi']) === array('Salade verte') && $noms($c['cases']['plat']['lundi']) === array('Omelette') && $noms($c['cases']['accompagnement']['lundi']) === array('Frites')
                && $noms($c['cases']['fromage']['lundi']) === array('Yaourt') && $noms($c['cases']['dessert']['lundi']) === array('Flan', 'Fruit'), 'menu ancien : plats non répartis dans l’ordre du service');
            $check($noms($c['cases']['entree']['mardi']) === array('Couscous') && $c['cases']['plat']['mardi']['vide'] === 'tiret', 'menu ancien : jour d’une seule ligne mal réparti');
            $check($c['cases']['dessert']['jeudi'] === array('plats' => array(), 'vide' => 'tiret'), 'menu ancien : jour sans plat mal rendu');
        }

        /* ---------------- 5. Rien à afficher ---------------- */
        $check(Psc_Menu_Affiche::data($s3) === null, 'null : menu sans aucun plat affiché');
        $check(Psc_Menu_Affiche::data($s4) === null, 'null : semaine fermée affichée');
        $check(Psc_Menu_Affiche::data($s5) === null, 'null : semaine sans menu affichée');
        $check(Psc_Menu_Affiche::data('pas-une-date') === null && Psc_Menu_Affiche::data('') === null, 'null : date invalide acceptée');

        /* ---------------- 6. Semaines d'une période ---------------- */
        $semaines = Psc_Menu_Affiche::semaines('2093-03-04', '2093-03-30'); // toute semaine entamée compte
        $check(array_keys($semaines) === array('pages', 'sans_menu', 'fermees'), 'période : clés inattendues');
        $check(array_keys($semaines['pages']) === array($s1, $s2) && $semaines['pages'][$s1] === $a, 'période : affiches inattendues');
        $check($semaines['sans_menu'] === array($s3, $s5), 'période : semaines sans menu inattendues');
        $check($semaines['fermees'] === array($s4), 'période : semaines fermées inattendues');
        $longue = Psc_Menu_Affiche::semaines('2093-03-02', '2099-12-31');
        $check(count($longue['pages']) + count($longue['sans_menu']) + count($longue['fermees']) === Psc_Menu_Affiche::MAX_SEMAINES, 'période : borne de 53 semaines non appliquée');
        $check(Psc_Menu_Affiche::semaines('2093-03-30', '2093-03-02') === array('pages' => array(), 'sans_menu' => array(), 'fermees' => array()), 'période : période inversée parcourue');

        $check(Psc_Menu_Affiche::erreur_periode('2093-03-02', '2093-03-02') === '' && Psc_Menu_Affiche::erreur_periode('2093-03-02', '2094-03-07') === '', 'période : période valable refusée');
        $check(Psc_Menu_Affiche::erreur_periode(false, '2093-03-02') === 'dates' && Psc_Menu_Affiche::erreur_periode('2093-03-02', 'x') === 'dates', 'période : dates manquantes acceptées');
        $check(Psc_Menu_Affiche::erreur_periode('2093-03-30', '2093-03-02') === 'ordre', 'période : période inversée acceptée');
        $check(Psc_Menu_Affiche::erreur_periode('2093-03-02', '2094-03-08') === 'longueur', 'période : plus d’une année acceptée');
        $check(array_keys(Psc_Menu_Affiche::erreurs()) === array('dates', 'ordre', 'longueur'), 'période : messages d’erreur inattendus');

        /* ---------------- 7. Adresse et habilitations ---------------- */
        $url = html_entity_decode(Psc_Menu_Affiche::url(array('semaine' => $s1, 'autre' => 'ignoré')));
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
        $check(strpos($url, admin_url('admin-post.php')) === 0 && isset($query['action'], $query['semaine'], $query['_wpnonce']) && $query['action'] === 'psc_menu_affiche' && $query['semaine'] === $s1 && !isset($query['autre']), 'adresse : affiche d’une semaine inattendue');
        $check(isset($query['_wpnonce']) && wp_verify_nonce($query['_wpnonce'], 'psc_menu_affiche') !== false, 'adresse : nonce absent ou invalide');
        $url = html_entity_decode(Psc_Menu_Affiche::url(array('debut' => $s1, 'fin' => '2093-03-30')));
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
        $check(isset($query['debut'], $query['fin']) && $query['debut'] === $s1 && $query['fin'] === '2093-03-30' && !isset($query['semaine']), 'adresse : affiches d’une période inattendue');
        $check(psc_required_capability('psc_menu_affiche') === 'psc_manage_presence', 'habilitation : l’affiche n’exige pas psc_manage_presence');
        $check(has_action('admin_post_psc_menu_affiche') !== false && has_action('admin_post_nopriv_psc_menu_affiche') === false, 'route : action absente, ou ouverte aux visiteurs');
    } finally {
        $purge();
    }

    if ($failures) {
        foreach ($failures as $failure) WP_CLI::warning($failure);
        WP_CLI::error(count($failures) . " vérification(s) en échec sur $checks.");
    }
    WP_CLI::success("$checks vérifications réussies.");
});
