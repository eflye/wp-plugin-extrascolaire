<?php
/**
 * Seed idempotent pour tests/sidscm.spec.ts.
 *
 * Usage :
 *   wp --require=bin/seed-sidscm.php seed-sidscm
 *
 * Met en place l'écran « Espace intervenants » (SIDSCM) pour le scénario
 * de pointage :
 *
 *   - un intervenant nommé de test (identifiant e2esidscm), ajouté au
 *     registre ou remplacé s'il y est déjà : seuls les intervenants nommés
 *     ouvrent l'écran (l'ancien code partagé a disparu, SAU-10). Les autres
 *     intervenants du site sont conservés ;
 *   - page dédiée au shortcode [periscolaire_sidscm], créée une fois puis
 *     retrouvée par son slug aux runs suivants ;
 *   - une famille de test (parent + deux enfants actifs, noms et e-mail
 *     dédiés pour ne jamais croiser les autres seeds), purgée puis
 *     recréée à chaque run ;
 *   - des PATTERNS de rythme (v4) pour la semaine réellement en cours :
 *     Nina GM + CANT + GS, Marco CANT + GS, chaque lundi/mardi/jeudi/
 *     vendredi de l'année — psc_open_days(), le même calcul que l'écran,
 *     exclut déjà vacances, fériés et fermetures.
 *
 * Aucune ligne de pointage (wp_psc_attendance) n'est créée ici : les
 * enfants sont « à pointer » (ni présents ni absents) tant que
 * l'intervenant ne les a pas pointés — pointage à trois états depuis le
 * schéma 4.22.0, plus de présence par défaut.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

WP_CLI::add_command('seed-sidscm', function () {
    global $wpdb;

    if (!class_exists('Psc_Installer')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    $config = array(
        'parent_email'    => 'sidscm.e2e@example.test',
        'parent_nom'      => 'SidscmTest',
        'enfant_a_prenom' => 'Nina',
        'enfant_b_prenom' => 'Marco',
        'nom'             => 'SidscmTest',
        'access_code'     => 'E2E-SIDSCM-42',
        'intervenant_id'  => 'e2esidscm',
        'intervenant_nom' => 'Camille Sidscmtest',
        'page_slug'       => 'acces-intervenants-e2e',
        'page_title'      => 'Accès intervenants (e2e)',
    );

    /* ---------------------------------------------------------------- */
    /* Purge — les données de CE seed uniquement                          */
    /* ---------------------------------------------------------------- */

    $t_parent = psc_table('parents');
    $t_child  = psc_table('children');
    $t_att    = psc_table('attendance');

    $parent_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $t_parent WHERE email = %s", $config['parent_email']));
    if ($parent_id) {
        $child_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $t_child WHERE parent_id = %d", $parent_id));
        foreach ((array) $child_ids as $cid) {
            $wpdb->delete($t_att, array('child_id' => (int) $cid), array('%d'));
            Psc_Planning::delete_for_child((int) $cid);
        }
        $wpdb->delete($t_child, array('parent_id' => $parent_id), array('%d'));
        $wpdb->delete($t_parent, array('id' => $parent_id), array('%d'));
    }

    /* ---------------------------------------------------------------- */
    /* Intervenant nommé + page du shortcode                              */
    /* ---------------------------------------------------------------- */

    $intervenants = array_values(array_filter((array) get_option('psc_sidscm_intervenants', array()), function ($row) use ($config) {
        return is_array($row) && (string) ($row['id'] ?? '') !== $config['intervenant_id'];
    }));
    $intervenants[] = array(
        'id'         => $config['intervenant_id'],
        'nom'        => $config['intervenant_nom'],
        'code_hash'  => wp_hash_password($config['access_code']),
        'active'     => 1,
        'expires_at' => '',
        'created_at' => current_time('mysql'),
    );
    update_option('psc_sidscm_intervenants', $intervenants);

    $page_id = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'page' AND post_status = 'publish'",
        $config['page_slug']
    ));
    if (!$page_id) {
        $page_id = (int) wp_insert_post(array(
            'post_title'   => $config['page_title'],
            'post_name'    => $config['page_slug'],
            'post_content' => '[periscolaire_sidscm]',
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ));
        if (!$page_id || is_wp_error($page_id)) {
            WP_CLI::error('Création de la page SIDSCM impossible.');
        }
    }
    update_option('psc_sidscm_page_id', $page_id);
    $page_url = get_permalink($page_id);

    /* ---------------------------------------------------------------- */
    /* Famille + enfants                                                  */
    /* ---------------------------------------------------------------- */

    $wpdb->insert($t_parent, array(
        'email'      => $config['parent_email'],
        'nom'        => $config['parent_nom'],
        'active'     => 1,
        'created_at' => current_time('mysql'),
    ), array('%s', '%s', '%d', '%s'));
    $parent_id = (int) $wpdb->insert_id;

    $make_child = function ($prenom, $sans_porc = 0) use ($wpdb, $t_child, $parent_id, $config) {
        $wpdb->insert($t_child, array(
            'parent_id'  => $parent_id,
            'nom'        => $config['nom'],
            'prenom'     => $prenom,
            'sans_porc'  => $sans_porc,
            'created_at' => current_time('mysql'),
        ), array('%d', '%s', '%s', '%d', '%s', '%s'));
        return (int) $wpdb->insert_id;
    };
    $enfant_a_id = $make_child($config['enfant_a_prenom'], 1);
    $enfant_b_id = $make_child($config['enfant_b_prenom']);

    /* ---------------------------------------------------------------- */
    /* Configuration de l'année + rythmes de la semaine courante          */
    /* ---------------------------------------------------------------- */

    Psc_School_Year::ensure_default();
    $year = Psc_School_Year::active();
    if (!$year) {
        WP_CLI::error("Aucune configuration d'année scolaire — le scénario SIDSCM n'a pas de terrain.");
    }
    // L'écran des intervenants liste les enfants inscrits à l'année de la
    // semaine affichée (le statut est porté par l'année depuis 4.15.0).
    $week_year_id = Psc_School_Years::id_for_date(current_time('Y-m-d')) ?: (int) $year->id;
    Psc_School_Years::enroll($enfant_a_id, $week_year_id, 'CE1');
    Psc_School_Years::enroll($enfant_b_id, $week_year_id, 'CM1');    // Le même calcul que Psc_Sidscm::ajax_data() : la seed et l'écran
    // voient toujours les mêmes jours, vacances/fériés compris.
    $monday = psc_week_start(current_time('Y-m-d'));
    $open_days = psc_open_days($monday);
    if (empty($open_days)) {
        WP_CLI::error("Semaine sans jour ouvert (vacances, hors des dates de l'année ?) — le scénario SIDSCM n'a pas de terrain.");
    }

    // Déclarations explicites de la semaine courante — l'ancien seed
    // écrivait une ligne d'inscription par jour ouvert, le scénario attend
    // Nina GM+CANT+GS et Marco CANT+GS sur TOUS les jours ouverts, passés
    // compris (lundi/mardi déjà verrouillés). Une seed par PATTERN serait
    // faux ici : la sauvegarde d'un rythme fige les jours verrouillés dans
    // leur état d'avant (non déclaré) — le pointage perdrait deux jours.
    // La seed écrit donc des exceptions AJOUT par jour ouvert, en passant
    // le verrou (elle agit pour la mairie, qui n'y est jamais soumise).
    // psc_open_days() est bornée aux dates de l'année (RES-06) : un jour
    // hors année n'est ni listé à l'écran ni déclarable.
    foreach ($open_days as $date) {
        foreach (array('GM', 'CANT', 'GS') as $service) {
            Psc_Planning::toggle_exception($enfant_a_id, $date, $service, true, true);
        }
        Psc_Planning::toggle_exception($enfant_b_id, $date, 'CANT', true, true);
        Psc_Planning::toggle_exception($enfant_b_id, $date, 'GS', true, true);
    }
    Psc_Planning::flush_cache();

    /* ---------------------------------------------------------------- */
    /* Sortie                                                             */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('');
    WP_CLI::log("Page SIDSCM ............. $page_url");
    WP_CLI::log("Intervenant ............. {$config['intervenant_nom']} ({$config['intervenant_id']})");
    WP_CLI::log("Code d'accès ............ {$config['access_code']}");
    WP_CLI::log("Année scolaire .......... {$year->year_key}");
    WP_CLI::log("Enfants ................. {$config['enfant_a_prenom']} (id $enfant_a_id), {$config['enfant_b_prenom']} (id $enfant_b_id)");
    WP_CLI::log('Jours ouverts ...........' . wp_json_encode($open_days));

    WP_CLI::log('');
    WP_CLI::log(wp_json_encode(array(
        'page_url'        => $page_url,
        'access_code'     => $config['access_code'],
        'intervenant_id'  => $config['intervenant_id'],
        'enfant_a_id'     => $enfant_a_id,
        'enfant_a_prenom' => $config['enfant_a_prenom'],
        'enfant_b_id'     => $enfant_b_id,
        'enfant_b_prenom' => $config['enfant_b_prenom'],
        'first_jour'      => array_key_first($open_days),
        'first_date'      => reset($open_days),
    )));

    WP_CLI::success('Seed SIDSCM prêt.');
});
