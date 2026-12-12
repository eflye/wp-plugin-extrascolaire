<?php
/**
 * Script de vérification autonome pour Psc_School_Years::build_promotion_plan()
 * / apply_promotion() — pas de harnais PHPUnit dans ce projet (Playwright
 * seul pour les tests E2E) et aucune nouvelle dépendance Composer n'est
 * ajoutée pour ça : ce script joue le rôle du test unitaire, en conditions
 * WP-CLI réelles (progression par défaut + table de correspondance
 * personnalisée, déduction par date de naissance, exclusion des enfants
 * sortis, réponse de chaque enfant à la campagne de réinscription,
 * application refusée tant qu'un enfant sans réponse n'est pas tranché,
 * puis avec correction manuelle d'une ligne ; « Sortie » ne touche pas
 * l'année en cours, et un enfant sorti n'a plus rien de déclaré après sa
 * date de sortie, son rythme étant conservé).
 *
 * Usage :
 *   wp --require=bin/verify-promotion-logic.php verify-promotion-logic
 *
 * Toutes les données créées (années, enfants, parent) sont scopées par un
 * préfixe de libellé dédié, purgées avant ET après le run : ne laisse rien
 * derrière lui, contrairement aux seed-*.php destinés à Playwright.
 * N'active jamais les années créées (Psc_School_Years::activate() est
 * volontairement évité) : ce script ne doit jamais perturber l'année
 * active réelle du site.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

WP_CLI::add_command('verify-promotion-logic', function ($args, $assoc_args) {

    if (!class_exists('Psc_Installer') || !class_exists('Psc_School_Years')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    global $wpdb;
    $t_parent = psc_table('parents');
    $t_child  = psc_table('children');
    $t_years  = psc_table('school_years');
    $t_cy     = psc_table('child_school_years');

    // Deux rentrées réservées à ce script (une seule année par rentrée).
    $year_keys     = array('2097-2098', '2098-2099');
    $parent_email  = 'verif.promotion@example.test';

    $failures = array();
    $checks   = 0;

    $assert = function ($label, $actual, $expected) use (&$failures, &$checks) {
        $checks++;
        if ($actual !== $expected) {
            $failures[] = sprintf(
                "%s : attendu %s, obtenu %s",
                $label,
                var_export($expected, true),
                var_export($actual, true)
            );
        }
    };

    /* ---------------------------------------------------------------- */
    /* Purge (avant ET après, idempotent — mêmes principes que seed-*.php) */
    /* ---------------------------------------------------------------- */

    $purge = function () use ($wpdb, $t_parent, $t_child, $t_years, $t_cy, $year_keys, $parent_email) {
        $parent_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM $t_parent WHERE email = %s", $parent_email));
        if ($parent_id) {
            $child_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $t_child WHERE parent_id = %d", $parent_id));
            if ($child_ids) {
                $ph = implode(',', array_fill(0, count($child_ids), '%d'));
                $wpdb->query($wpdb->prepare("DELETE FROM $t_cy WHERE child_id IN ($ph)", $child_ids));
                foreach ($child_ids as $cid) Psc_Planning::delete_for_child((int) $cid);
            }
            $wpdb->delete($t_child, array('parent_id' => $parent_id), array('%d'));
            $wpdb->delete($t_parent, array('id' => $parent_id), array('%d'));
        }
        $year_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $t_years WHERE year_key IN (%s, %s)", $year_keys[0], $year_keys[1]));
        foreach ($year_ids as $yid) {
            $wpdb->delete($t_cy, array('school_year_id' => $yid), array('%d'));
            $wpdb->delete($t_years, array('id' => $yid), array('%d'));
        }
    };

    WP_CLI::log('Purge préalable…');
    $purge();

    /* ---------------------------------------------------------------- */
    /* Fixtures : deux années (ni l'une ni l'autre activée), un parent    */
    /* fictif, cinq enfants couvrant les cas limites.                    */
    /* ---------------------------------------------------------------- */

    $from_debut = '2097-09-01';
    $from_fin   = '2098-07-03';
    $to_debut   = '2098-09-01';
    $to_fin     = '2099-07-03';

    $from_year_id = Psc_School_Years::create($from_debut, $from_fin);
    $to_year_id   = Psc_School_Years::create($to_debut, $to_fin);
    if (is_wp_error($from_year_id) || is_wp_error($to_year_id)) {
        WP_CLI::error('Création des années de test impossible.');
    }

    $parent_id = Psc_Parents::create($parent_email, 'Vérification');
    if (is_wp_error($parent_id)) {
        WP_CLI::error('Création du parent de test : ' . $parent_id->get_error_message());
    }

    // rentree_year de l'année N+1, utilisé par Psc_School_Years::classe_for_birthdate()
    // pour la fixture "classe inconnue" : un enfant né il y a 6 ans doit
    // être déduit en CP à cette rentrée-là (âge au 31/12).
    $rentree_year_to = (int) date('Y', strtotime($to_debut));
    $birthdate_for_cp = ($rentree_year_to - 6) . '-06-15';

    // L'enfant CM2 suppose que la table de correspondance (par défaut ou
    // personnalisée dans Réglages) fait toujours de CM2 une fin de cycle
    // ('sortie') — vrai dans tous les cas réalistes pour un périscolaire
    // d'école primaire française. Si ce site a une configuration exotique
    // qui contredit cette hypothèse, l'assertion "CM2 marqué sorti"
    // ci-dessous échouera légitimement : à ajuster manuellement plutôt
    // qu'à ignorer.
    $fixtures = array(
        'cp_vers_ce1'      => array('classe' => 'CP',  'naissance' => null,             'statut' => 'actif'),
        'cm2_vers_sortie'  => array('classe' => 'CM2', 'naissance' => null,             'statut' => 'actif'),
        'sans_classe'      => array('classe' => '',    'naissance' => $birthdate_for_cp, 'statut' => 'actif'),
        'retire'           => array('classe' => 'CE1', 'naissance' => null,             'statut' => 'actif'),
        'enfant_sorti'     => array('classe' => 'CE2', 'naissance' => null,             'statut' => 'sorti'),
    );

    $child_ids = array();
    foreach ($fixtures as $key => $f) {
        $wpdb->insert($t_child, array(
            'parent_id'      => $parent_id,
            'nom'            => 'Test',
            'prenom'         => $key,
            'date_naissance' => $f['naissance'],
            'created_at'     => current_time('mysql'),
        ), array('%d', '%s', '%s', '%s', '%s'));
        $child_id = (int) $wpdb->insert_id;
        $child_ids[$key] = $child_id;

        // Le statut est porté par l'année (4.15.0) : l'enfant sorti l'est
        // de l'année de départ.
        Psc_School_Years::enroll($child_id, $from_year_id, $f['classe'], $f['statut'] === 'sorti' ? 'sorti' : 'inscrit');
    }

    // Campagne de réinscription (ANN-06) : le CP est confirmé par sa
    // famille, le CE1 « retire » décoché ; l'enfant sans classe n'a pas
    // répondu.
    Psc_School_Years::enroll($child_ids['cp_vers_ce1'], $to_year_id, Psc_School_Years::classe_superieure('CP'), 'inscrit', current_time('mysql'));
    Psc_Audit::log('enfant.reinscription_retiree', array(
        'objet_type' => 'enfant', 'objet_id' => $child_ids['retire'], 'enfant_id' => $child_ids['retire'],
        'famille_id' => (int) $parent_id, 'meta' => array('annee' => $year_keys[1]),
        'resume' => 'verify-promotion-logic',
    ));

    /* ---------------------------------------------------------------- */
    /* build_promotion_plan() — progression par défaut                   */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('Vérification de build_promotion_plan() (progression par défaut)…');

    $plan = Psc_School_Years::build_promotion_plan($from_year_id, $to_year_id);
    $by_child = array();
    foreach ($plan as $row) {
        $by_child[$row['child_id']] = $row;
    }

    $assert(
        "Enfant sorti absent du plan",
        isset($by_child[$child_ids['enfant_sorti']]),
        false
    );
    $etat = function ($key) use ($by_child, $child_ids) {
        $row = $by_child[$child_ids[$key]] ?? array();
        return array($row['reinscription'] ?? null, $row['classe_proposee'] ?? null);
    };
    // Seul l'enfant confirmé reçoit une classe par défaut (ANN-06), celle
    // de son inscription à l'année cible.
    $assert("CP confirmé : sa classe de réinscription proposée", $etat('cp_vers_ce1'), array('confirme', Psc_School_Years::classe_superieure('CP')));
    $assert("CM2 : fin de cycle, sortie proposée", $etat('cm2_vers_sortie'), array('fin_de_cycle', 'sortie'));
    $assert("Enfant retiré par sa famille : « ne pas inscrire » proposé", $etat('retire'), array('retire', 'non_inscrit'));
    $assert("Enfant sans réponse : aucun choix par défaut", $etat('sans_classe'), array('sans_reponse', ''));
    // Comparé à la progression réellement configurée (Psc_School_Years::classe_progression()),
    // pas à une valeur codée en dur : la mairie a pu la personnaliser.
    $assert(
        "Classe suggérée d'après la table de correspondance configurée",
        $by_child[$child_ids['retire']]['classe_suggeree'] ?? null,
        Psc_School_Years::classe_superieure('CE1')
    );
    $assert(
        "Classe inconnue : suggestion déduite de la date de naissance -> CP",
        $by_child[$child_ids['sans_classe']]['classe_suggeree'] ?? null,
        'CP'
    );

    /* ---------------------------------------------------------------- */
    /* apply_promotion() — choix requis, puis correction manuelle        */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('Vérification de apply_promotion() (choix requis, override manuel)…');

    $refus = Psc_School_Years::apply_promotion($to_year_id, $plan);
    $assert("Enfant sans réponse non tranché : passage refusé", is_wp_error($refus) ? $refus->get_error_code() : $refus, 'psc_promotion_choice');
    $assert("Passage refusé : rien d'écrit pour l'enfant sans réponse", Psc_School_Years::enrollment($child_ids['sans_classe'], $to_year_id), null);

    // La mairie décide pour l'enfant sans réponse : CE1 plutôt que le CP suggéré.
    $overrides = array($child_ids['sans_classe'] => 'CE1');
    $applied = Psc_School_Years::apply_promotion($to_year_id, $plan, $overrides);
    $assert("Deux enfants inscrits à l'année cible", $applied, 2);

    $assert(
        "CP confirmé inscrit dans sa classe pour N+1",
        Psc_School_Years::classe_for($child_ids['cp_vers_ce1'], $to_year_id),
        Psc_School_Years::classe_superieure('CP')
    );
    $assert(
        "Override manuel respecté (CE1 au lieu du CP suggéré)",
        Psc_School_Years::classe_for($child_ids['sans_classe'], $to_year_id),
        'CE1'
    );
    $assert("Enfant retiré : aucune ligne pour N+1", Psc_School_Years::enrollment($child_ids['retire'], $to_year_id), null);

    // ANN-03 : « Sortie » ne touche pas l'année en cours.
    $cm2_child = Psc_School_Years::enrollment($child_ids['cm2_vers_sortie'], $from_year_id);
    $assert(
        "CM2 : toujours inscrit à l'année qu'il termine",
        $cm2_child ? array($cm2_child->statut, $cm2_child->sorti_le) : null,
        array('inscrit', null)
    );
    $assert("CM2 : aucune ligne pour N+1", Psc_School_Years::enrollment($child_ids['cm2_vers_sortie'], $to_year_id), null);
    $retire_from = Psc_School_Years::enrollment($child_ids['retire'], $from_year_id);
    $assert("Enfant retiré : toujours inscrit à l'année en cours", $retire_from ? $retire_from->statut : null, 'inscrit');

    /* ---------------------------------------------------------------- */
    /* ANN-03 — rien de déclaré après la date de sortie, rythme gardé    */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('Vérification du planning après une sortie…');

    $from_key = $year_keys[0];
    $cid = $child_ids['retire'];
    foreach (array(1, 2, 4, 5) as $wd) Psc_Planning::toggle_pattern($cid, $from_key, $wd, 'CANT', true);
    $jours = array();
    for ($d = '2098-01-05'; count($jours) < 2 && $d < '2098-03-01'; $d = gmdate('Y-m-d', strtotime($d . ' +1 day'))) {
        if (in_array((int) date('N', strtotime($d)), array(1, 2, 4, 5), true) && Psc_School_Year::is_school_day($d)) $jours[] = $d;
    }
    $assert("Sortie : deux jours d'école trouvés en janvier 2098", count($jours), 2);
    if (count($jours) === 2) {
        list($jour_sortie, $lendemain) = $jours;
        $wpdb->update($t_cy, array('statut' => 'sorti', 'sorti_le' => $jour_sortie . ' 10:00:00'), array('child_id' => $cid, 'school_year_id' => $from_year_id));
        Psc_Planning::flush_cache();
        $map = Psc_Planning::declared_map(array($cid), array($jour_sortie, $lendemain));
        $assert("Sortie : le jour de la sortie reste déclaré", !empty($map[$cid][$jour_sortie]['CANT']), true);
        $assert("Sortie : rien de déclaré le jour d'école suivant", !empty($map[$cid][$lendemain]['CANT']), false);
        $assert("Sortie : is_declared suit la même règle", array(Psc_Planning::is_declared($cid, $jour_sortie, 'CANT'), Psc_Planning::is_declared($cid, $lendemain, 'CANT')), array(true, false));
        $explicit = Psc_Planning::month_explicit_map(array($cid), substr($lendemain, 0, 7));
        $assert("Sortie : rien de facturé le jour d'école suivant", !empty($explicit[$cid][$lendemain]['CANT']['declared']), false);
        $patterns = Psc_Planning::load_patterns(array($cid));
        $assert("Sortie : rythme conservé", !empty($patterns[$cid][$from_key][1]), true);
        Psc_School_Years::mark_actif($cid, $from_year_id);
        $assert("Réinscription dans l'année : de nouveau déclaré", Psc_Planning::is_declared($cid, $lendemain, 'CANT'), true);
    }

    $sorti_enrollment = Psc_School_Years::enrollment($child_ids['enfant_sorti'], $to_year_id);
    $assert(
        "Enfant déjà sorti : aucune ligne créée pour N+1",
        $sorti_enrollment,
        null
    );

    /* ---------------------------------------------------------------- */
    /* Nettoyage                                                          */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('Nettoyage…');
    $purge();

    WP_CLI::log('');
    WP_CLI::log(sprintf('%d vérification(s) effectuée(s), %d échec(s).', $checks, count($failures)));
    if ($failures) {
        foreach ($failures as $f) {
            WP_CLI::log('  ÉCHEC — ' . $f);
        }
        WP_CLI::error('La logique de passage d\'année ne correspond pas au comportement attendu.');
    }

    WP_CLI::success('Logique de passage d\'année conforme.');
});
