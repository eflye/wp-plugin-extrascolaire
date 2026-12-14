<?php
/**
 * Script de vérification du scénario de migration, en conditions WP-CLI
 * réelles (rôle d'un test unitaire, pas de harnais PHPUnit ici).
 *
 * ⚠ DÉSTRUCTIF — à réserver à un site jetable (l'intégration continue
 * l'exécute juste après l'installation, avant le peuplement des
 * scénarios ; en local, sur la stack de test jetable : npm run verify:local
 * migrations). Il DÉTRUIT le
 * schéma périscolaire, le reconstruit dans l'état d'un site en schéma
 * 4.15.0 (version 5.28.0, la plus ancienne dont la montée est prise en
 * charge : cf. Psc_Installer::MIN_UPGRADE_FROM), rejoue la montée
 * complète (Psc_Installer::maybe_upgrade, le chemin d'une mise à jour par
 * copie de fichiers), vérifie le résultat, puis reconstruit un schéma
 * vierge (Psc_Installer::activate), après avoir vérifié qu'une
 * réactivation sur un schéma 4.15.0 rejoue bien les étapes de migration.
 *
 * Ce que le scénario verrouille :
 *  - en deçà de 4.15.0, la montée est refusée avec une alerte explicite,
 *    sans toucher à la base ;
 *  - 4.16.0 : chaînage v2 du journal d'audit, empreinte de contenu des
 *    lignes existantes (identique au calcul PHP), chaîne toujours valide ;
 *  - 4.17.0 : grille de tarifs reprise de l'ancienne option (et des tarifs
 *    par défaut), enfant « cantine sans repas » converti en période, ancienne
 *    colonne et ancienne option supprimées ;
 *  - 4.18.0 : table des versions de règlements et colonnes d'acceptation ;
 *  - 4.20.0 : texte libre des allergies supprimé des enfants et des
 *    demandes, converti en signalement ; index du journal d'audit par enfant ;
 *  - 4.21.0 : familles existantes abonnées aux menus par e-mail ;
 *  - 4.22.0 : attendance.present nullable (NULL = à pointer), les pointages
 *    d'époque gardent leur valeur ;
 *  - 4.26.0 : colonnes de paiement des factures ; une facture pointée garde
 *    son total comme montant reçu, une facture envoyée prend le mode de
 *    paiement actuel du foyer, un brouillon n'en a pas ; colonne
 *    reponse_path des propositions de menus ;
 *  - clés étrangères posées, aucune contrainte manquante ;
 *  - une seconde montée ne duplique rien.
 *
 * Usage :
 *   wp --require=bin/verify-migrations.php verify-migrations
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

WP_CLI::add_command('verify-migrations', function () {

    if (!class_exists('Psc_Installer')) {
        WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
    }

    global $wpdb;
    $failures = array();
    $checks   = 0;
    $assert = function ($label, $actual, $expected) use (&$failures, &$checks) {
        $checks++;
        if ($actual !== $expected) {
            $failures[] = sprintf('%s : attendu %s, obtenu %s', $label, var_export($expected, true), var_export($actual, true));
        }
    };
    $column_exists = function ($table, $column) use ($wpdb) {
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
            psc_table($table), $column
        )) > 0;
    };
    $table_exists = function ($table) use ($wpdb) {
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
            psc_table($table)
        )) > 0;
    };
    $fk_exists = function ($table, $column) use ($wpdb) {
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s AND REFERENCED_TABLE_NAME IS NOT NULL',
            psc_table($table), $column
        )) > 0;
    };
    $drop_all_psc_tables = function () use ($wpdb) {
        $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix) . 'psc_%'));
        $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach ((array) $tables as $t) $wpdb->query("DROP TABLE IF EXISTS `$t`");
        $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
    };
    $flush = function () {
        Psc_Tarifs::flush_cache();
        Psc_Sans_Repas::flush_cache();
        Psc_Planning::flush_cache();
        Psc_Document_Versions::flush_cache();
    };

    /* ---------------------------------------------------------------- */
    /* 1. Site en schéma 4.15.0                                            */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('Reconstruction d’un site en schéma 4.15.0…');
    $drop_all_psc_tables();
    foreach (array('psc_audit_chain_v2_from', 'psc_audit_last_hash', 'psc_migration_failed', 'psc_constraints_missing') as $o) delete_option($o);
    update_option('psc_db_version', '4.15.0');
    // Première passe de dbDelta, telle qu'une montée la ferait : en schéma
    // 4.15.0, children porte encore cantine_sans_repas (cf. create_tables).
    $create = new ReflectionMethod('Psc_Installer', 'create_tables');
    $create->setAccessible(true);
    $create->invoke(null);
    $assert('4.15.0 : colonne children.cantine_sans_repas présente', $column_exists('children', 'cantine_sans_repas'), true);
    $assert('4.15.0 : colonne children.food_allergies présente', $column_exists('children', 'food_allergies'), true);
    // Colonne ajoutée en 4.21.0 sans être conditionnée : on la retire pour
    // que la montée l'ajoute réellement sous une famille existante.
    $wpdb->query('ALTER TABLE ' . psc_table('parents') . ' DROP COLUMN menu_emails');
    // Avant 4.22.0, present était NOT NULL DEFAULT 1 (présent par défaut) :
    // create_tables() décrit déjà le schéma cible, on remet la colonne
    // d'époque pour que la montée la convertisse réellement.
    $wpdb->query('ALTER TABLE ' . psc_table('attendance') . ' MODIFY present TINYINT(1) NOT NULL DEFAULT 1');
    // Colonnes ajoutées en 4.26.0 : retirées pour que la montée les ajoute
    // sous des factures existantes.
    $wpdb->query('ALTER TABLE ' . psc_table('invoices') . ' DROP COLUMN payment_received_amount, DROP COLUMN payment_mode, DROP COLUMN sepa_exported_at');
    $wpdb->query('ALTER TABLE ' . psc_table('menu_propositions') . ' DROP COLUMN reponse_path');

    // Données d'époque : grille dans l'ancienne option, un enfant signalé,
    // des lignes de journal chaînées en v1.
    update_option('psc_service_prices', array('CANT' => 6.10, 'FSR' => 7.00));
    $wpdb->insert(psc_table('school_years'), array('year_key' => '2026-2027', 'date_debut' => '2026-09-01', 'date_fin' => '2027-07-03', 'statut' => 'active', 'created_at' => current_time('mysql')));
    $wpdb->insert(psc_table('parents'), array('email' => 'verif-migrations@example.invalid', 'nom' => 'Migration', 'active' => 1, 'created_at' => current_time('mysql')));
    $parent_id = (int) $wpdb->insert_id;
    $wpdb->insert(psc_table('children'), array('parent_id' => $parent_id, 'nom' => 'Migration', 'prenom' => 'Sans', 'cantine_sans_repas' => 1, 'food_allergies' => 'Arachide (test de migration)', 'created_at' => current_time('mysql')));
    $flagged = (int) $wpdb->insert_id;
    $wpdb->insert(psc_table('children'), array('parent_id' => $parent_id, 'nom' => 'Migration', 'prenom' => 'Avec', 'cantine_sans_repas' => 0, 'created_at' => current_time('mysql')));
    $unflagged = (int) $wpdb->insert_id;
    // Pointages d'époque (4.22.0) : un présent, un absent.
    $wpdb->insert(psc_table('attendance'), array('child_id' => $flagged, 'jour_date' => '2026-09-07', 'service' => 'GM', 'present' => 1, 'pointed_at' => current_time('mysql')));
    $wpdb->insert(psc_table('attendance'), array('child_id' => $flagged, 'jour_date' => '2026-09-07', 'service' => 'CANT', 'present' => 0, 'pointed_at' => current_time('mysql')));
    // Demande d'époque portant encore le texte libre d'allergies (4.20.0).
    $wpdb->insert(psc_table('requests'), array('email' => 'verif-migrations-demande@example.invalid', 'status' => 'pending', 'created_at' => current_time('mysql'),
        'children_json' => wp_json_encode(array(array('nom' => 'Migration', 'prenom' => 'Demande', 'food_allergies' => 'Gluten (test)', 'food_allergy_consent_at' => '2026-01-01 10:00:00'), array('nom' => 'Migration', 'prenom' => 'Vide', 'food_allergies' => '')))));
    $legacy_request = (int) $wpdb->insert_id;
    // Factures d'époque (4.26.0) : envoyée et pointée, envoyée seulement,
    // brouillon ; le foyer est en prélèvement.
    $wpdb->update(psc_table('parents'), array('payment_mode' => 'prelevement'), array('id' => $parent_id));
    $legacy_invoices = array();
    foreach (array('2026-09' => array('2026-10-02 09:00:00', '2026-10-10 09:00:00'), '2026-10' => array('2026-11-02 09:00:00', null), '2026-11' => array(null, null)) as $m => list($sent, $received)) {
        $wpdb->insert(psc_table('invoices'), array('parent_id' => $parent_id, 'mois' => $m, 'total' => '42.50', 'sent_at' => $sent, 'payment_received_at' => $received, 'created_at' => current_time('mysql')));
        $legacy_invoices[$m] = (int) $wpdb->insert_id;
    }
    foreach (array('A', 'B', 'C') as $l) Psc_Audit::log('menu.enregistrement', array('objet_type' => 'menu', 'resume' => 'Migration ' . $l));
    $audit_before = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . psc_table('audit_log'));

    /* ---------------------------------------------------------------- */
    /* 2. En deçà de 4.15.0 : refus explicite, base intacte                */
    /* ---------------------------------------------------------------- */

    update_option('psc_db_version', '4.14.0');
    Psc_Installer::maybe_upgrade();
    $failed = get_option('psc_migration_failed');
    $assert('< 4.15.0 : version inchangée', get_option('psc_db_version'), '4.14.0');
    $assert('< 4.15.0 : refus consigné (étape « version »)', is_array($failed) ? $failed['etape'] : null, 'version');
    $assert('< 4.15.0 : la colonne d’époque est intacte', $column_exists('children', 'cantine_sans_repas'), true);
    delete_option('psc_migration_failed');

    /* ---------------------------------------------------------------- */
    /* 3. Montée 4.15.0 → version courante                                 */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('Montée de version 4.15.0 → ' . Psc_Installer::DB_VERSION . ' (maybe_upgrade)…');
    update_option('psc_db_version', '4.15.0');
    Psc_Installer::maybe_upgrade();
    // Les contraintes se posent au premier écran d'administration (cf.
    // run_upgrade()) : WP-CLI n'en est pas un, on le simule.
    $constraints = new ReflectionMethod('Psc_Installer', 'store_constraints_state');
    $constraints->setAccessible(true);
    $constraints->invoke(null);
    $flush();

    $assert('psc_db_version portée à la version courante', get_option('psc_db_version'), Psc_Installer::DB_VERSION);
    $assert('aucune montée en échec consignée', get_option('psc_migration_failed'), false);
    $assert('aucune contrainte manquante', get_option('psc_constraints_missing'), array());

    // 4.16.0 : journal d'audit.
    $seuil = (int) get_option('psc_audit_chain_v2_from');
    $assert('4.16.0 : seuil du chaînage v2 après les lignes existantes', $seuil > $audit_before, true);
    $ecarts = 0;
    foreach ($wpdb->get_results('SELECT * FROM ' . psc_table('audit_log') . " WHERE id < $seuil") as $r) {
        if ($r->empreinte_contenu !== psc_audit_content_hash($r->horodatage, $r->action, $r->acteur_type, $r->acteur_id, $r->objet_type, $r->objet_id, $r->resume)) $ecarts++;
    }
    $assert('4.16.0 : empreintes de contenu calculées en SQL = calcul PHP', $ecarts, 0);
    $assert('4.16.0 : chaîne du journal valide', Psc_Audit::verify_chain_report(1000)['rupture'], null);

    // 4.17.0 : tarifs et statut datés.
    $prix = function ($code) use ($wpdb) {
        return (int) $wpdb->get_var($wpdb->prepare('SELECT prix_centimes FROM ' . psc_table('tarifs') . ' WHERE code = %s', $code));
    };
    $assert('4.17.0 : tarif de l’ancienne option repris', $prix('CANT'), 610);
    $assert('4.17.0 : forfait sans repas de l’ancienne option repris', $prix('FSR'), 700);
    $assert('4.17.0 : tarif par défaut pour le reste', $prix('GM'), 185);
    $assert('4.17.0 : grille à compter de la première rentrée', (string) $wpdb->get_var('SELECT MIN(debut) FROM ' . psc_table('tarifs')), '2026-09-01');
    $assert('4.17.0 : ancienne option supprimée', get_option('psc_service_prices', null), null);
    $assert('4.17.0 : enfant signalé converti en période', Psc_Sans_Repas::on($flagged, '2026-10-01'), true);
    $assert('4.17.0 : enfant non signalé sans période', Psc_Sans_Repas::on($unflagged, '2026-10-01'), false);
    $assert('4.17.0 : colonne children.cantine_sans_repas supprimée', $column_exists('children', 'cantine_sans_repas'), false);
    $assert('4.17.0 : clé étrangère des périodes', $fk_exists('sans_repas', 'child_id'), true);

    // 4.18.0 : versions des règlements.
    $assert('4.18.0 : table des versions', $table_exists('document_versions'), true);
    foreach (array(array('parents', 'reglement_version_id'), array('parents', 'sepa_reglement_version_id'), array('requests', 'reglement_version_id'), array('child_school_years', 'reglement_version_id')) as list($t, $c)) {
        $assert("4.18.0 : $t.$c avec sa clé étrangère", $column_exists($t, $c) && $fk_exists($t, $c), true);
    }

    // 4.20.0 : texte libre des allergies supprimé, converti en signalement (RGPD-10).
    $assert('4.20.0 : colonne children.food_allergies supprimée', $column_exists('children', 'food_allergies'), false);
    $assert('4.20.0 : colonne children.food_allergy_consent_at supprimée', $column_exists('children', 'food_allergy_consent_at'), false);
    $assert('4.20.0 : enfant avec texte d’allergie signalé', (int) $wpdb->get_var($wpdb->prepare('SELECT food_allergy_signal FROM ' . psc_table('children') . ' WHERE id = %d', $flagged)), 1);
    $assert('4.20.0 : enfant sans texte non signalé', (int) $wpdb->get_var($wpdb->prepare('SELECT food_allergy_signal FROM ' . psc_table('children') . ' WHERE id = %d', $unflagged)), 0);
    $req_children = json_decode((string) $wpdb->get_var($wpdb->prepare('SELECT children_json FROM ' . psc_table('requests') . ' WHERE id = %d', $legacy_request)), true);
    $assert('4.20.0 : texte et consentement retirés des demandes', strpos(wp_json_encode($req_children), 'food_allergies') === false && strpos(wp_json_encode($req_children), 'consent') === false, true);
    $assert('4.20.0 : demande avec texte → signalement', array((int) ($req_children[0]['food_allergy_signal'] ?? 0), (int) ($req_children[1]['food_allergy_signal'] ?? 0)), array(1, 0));

    // 4.20.0 : index du journal d'audit par enfant (PERF-12).
    $assert('4.20.0 : index audit_log.enfant_horodatage', (bool) $wpdb->get_var("SHOW INDEX FROM " . psc_table('audit_log') . " WHERE Key_name = 'enfant_horodatage'"), true);

    // 4.21.0 : choix de recevoir le menu par e-mail, acquis aux familles existantes.
    $assert('4.21.0 : famille existante abonnée aux menus', (int) $wpdb->get_var($wpdb->prepare('SELECT menu_emails FROM ' . psc_table('parents') . ' WHERE id = %d', $parent_id)), 1);

    // 4.22.0 : pointage à trois états, NULL = à pointer.
    $present_col = $wpdb->get_row($wpdb->prepare(
        'SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
        psc_table('attendance'), 'present'
    ));
    $assert('4.22.0 : attendance.present nullable', $present_col ? $present_col->IS_NULLABLE : null, 'YES');
    // Selon le moteur, un défaut NULL se lit NULL (MySQL) ou 'NULL' (MariaDB).
    $assert('4.22.0 : attendance.present sans défaut (NULL)', $present_col && in_array($present_col->COLUMN_DEFAULT, array(null, 'NULL'), true), true);
    $legacy_att = $wpdb->get_results($wpdb->prepare('SELECT service, present FROM ' . psc_table('attendance') . ' WHERE child_id = %d ORDER BY service', $flagged), OBJECT_K);
    $assert('4.22.0 : pointage d’époque présent conservé', isset($legacy_att['GM']) ? $legacy_att['GM']->present : null, '1');
    $assert('4.22.0 : pointage d’époque absent conservé', isset($legacy_att['CANT']) ? $legacy_att['CANT']->present : null, '0');
    $wpdb->insert(psc_table('attendance'), array('child_id' => $flagged, 'jour_date' => '2026-09-08', 'service' => 'GS', 'pointed_at' => current_time('mysql')));
    $assert('4.22.0 : nouvelle ligne sans present = à pointer (NULL)', $wpdb->get_var($wpdb->prepare('SELECT present FROM ' . psc_table('attendance') . " WHERE child_id = %d AND service = 'GS'", $flagged)), null);

    // 4.26.0 : paiement des factures.
    foreach (array('payment_received_amount', 'payment_mode', 'sepa_exported_at') as $c) {
        $assert("4.26.0 : colonne invoices.$c", $column_exists('invoices', $c), true);
    }
    $assert('4.26.0 : colonne menu_propositions.reponse_path', $column_exists('menu_propositions', 'reponse_path'), true);
    $inv_after = $wpdb->get_results('SELECT mois, payment_received_amount, payment_mode, sepa_exported_at FROM ' . psc_table('invoices') . ' WHERE id IN (' . implode(',', array_map('intval', $legacy_invoices)) . ')', OBJECT_K);
    $assert('4.26.0 : facture pointée, montant reçu = total', isset($inv_after['2026-09']) ? $inv_after['2026-09']->payment_received_amount : null, '42.50');
    $assert('4.26.0 : facture non pointée sans montant reçu', isset($inv_after['2026-10']) ? $inv_after['2026-10']->payment_received_amount : 'absente', null);
    $assert('4.26.0 : factures envoyées au mode actuel du foyer', array($inv_after['2026-09']->payment_mode ?? null, $inv_after['2026-10']->payment_mode ?? null), array('prelevement', 'prelevement'));
    $assert('4.26.0 : brouillon sans mode figé', isset($inv_after['2026-11']) ? $inv_after['2026-11']->payment_mode : 'absente', null);
    $assert('4.26.0 : aucune date d’export pain.008 inventée', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . psc_table('invoices') . ' WHERE sepa_exported_at IS NOT NULL'), 0);

    // Seconde montée : rien ne se duplique.
    update_option('psc_db_version', '4.15.0');
    Psc_Installer::maybe_upgrade();
    $flush();
    $assert('seconde montée : une seule ligne de tarif par code', (int) $wpdb->get_var('SELECT MAX(n) FROM (SELECT COUNT(*) n FROM ' . psc_table('tarifs') . ' GROUP BY code) x'), 1);
    $assert('seconde montée : une seule période pour l’enfant signalé', (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('sans_repas') . ' WHERE child_id = %d', $flagged)), 1);
    $assert('seconde montée : version courante', get_option('psc_db_version'), Psc_Installer::DB_VERSION);
    $assert('seconde montée : montant reçu inchangé', (string) $wpdb->get_var($wpdb->prepare('SELECT payment_received_amount FROM ' . psc_table('invoices') . ' WHERE id = %d', $legacy_invoices['2026-09'])), '42.50');

    /* ---------------------------------------------------------------- */
    /* 3 bis. Réactivation sur un schéma 4.15.0 (ADM-01)                    */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('Réactivation de l’extension sur un schéma 4.15.0…');
    update_option('psc_db_version', '4.15.0');
    $wpdb->query('ALTER TABLE ' . psc_table('attendance') . ' MODIFY present TINYINT(1) NOT NULL DEFAULT 1');
    $wpdb->query('ALTER TABLE ' . psc_table('children') . ' ADD COLUMN food_allergies TEXT NULL');
    $wpdb->update(psc_table('children'), array('food_allergies' => 'Noisette (réactivation)', 'food_allergy_signal' => 0), array('id' => $unflagged));
    Psc_Installer::activate();
    $flush();
    $assert('réactivation : version courante', get_option('psc_db_version'), Psc_Installer::DB_VERSION);
    $assert('réactivation : aucune montée en échec', get_option('psc_migration_failed'), false);
    $assert('réactivation : 4.20.0 rejouée (colonne food_allergies supprimée)', $column_exists('children', 'food_allergies'), false);
    $assert('réactivation : 4.20.0 rejouée (texte converti en signalement)', (int) $wpdb->get_var($wpdb->prepare('SELECT food_allergy_signal FROM ' . psc_table('children') . ' WHERE id = %d', $unflagged)), 1);
    $present_col = $wpdb->get_row($wpdb->prepare(
        'SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
        psc_table('attendance'), 'present'
    ));
    $assert('réactivation : 4.22.0 rejouée (attendance.present nullable)', $present_col ? $present_col->IS_NULLABLE : null, 'YES');

    /* ---------------------------------------------------------------- */
    /* 4. Nettoyage : schéma reconstruit vierge                            */
    /* ---------------------------------------------------------------- */

    WP_CLI::log('Nettoyage (reconstruction du schéma)…');
    $drop_all_psc_tables();
    foreach (array('psc_audit_chain_v2_from', 'psc_audit_last_hash') as $o) delete_option($o);
    Psc_Installer::activate();
    $flush();

    WP_CLI::log('');
    WP_CLI::log(sprintf('%d vérification(s) effectuée(s), %d échec(s).', $checks, count($failures)));
    if ($failures) {
        foreach ($failures as $f) WP_CLI::log('  ÉCHEC — ' . $f);
        WP_CLI::error('Le scénario de migration ne produit pas le schéma / les données attendus.');
    }
    WP_CLI::success('Scénario de migration conforme (schéma reconstruit vierge).');
});
