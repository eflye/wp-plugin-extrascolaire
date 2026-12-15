<?php
/**
 * Peuplement volumineux et reproductible de la stack de performance
 * (bin/perf-stack.sh, projet psc-perf, :8082).
 *
 * Usage (sous www-data, comme les autres seeds) :
 *   wp --require=bin/seed-perf.php seed-perf [--foyers=500] [--graine=20261215]
 *      [--audit=300000] [--out-dir=…] [--token-hours=168] [--wipe] [--tokens-only]
 *
 *   --foyers       nombre de foyers (défaut 500, ou variable FOYERS)
 *   --graine       graine du générateur : même graine, même date du jour,
 *                  mêmes données (défaut 20261215, ou variable GRAINE)
 *   --audit        lignes visées dans le journal d'audit (défaut 300000)
 *   --out-dir      dossier de l'export (liens de connexion, intervenants) ;
 *                  défaut wp-content/uploads/psc-perf/seed
 *   --token-hours  validité des liens de connexion exportés (défaut 168 h)
 *   --wipe         vide d'abord les tables du plugin (sinon : refus si des
 *                  foyers existent déjà)
 *   --tokens-only  renouvelle seulement les liens de connexion et l'export
 *                  (après bin/perf-stack.sh restore, par exemple)
 *
 * Réservé à la stack de performance : refuse de tourner sans la constante
 * PSC_PERF_STACK (posée par tests/perf/stack/docker-compose.perf.yml).
 *
 * Volume par défaut (500 foyers) :
 *  - 500 foyers, 30 % avec un second parent, 35 % en prélèvement SEPA
 *    (IBAN valides, chiffrés par l'extension, mandats RUM) ;
 *  - ~840 enfants de la PS au CM2, sur 3 années scolaires (deux archivées,
 *    l'active couvre la date du jour) avec leurs classes, sorties et
 *    justificatifs d'assurance ;
 *  - calendrier « importé » zone C (vacances), fériés, corrections
 *    manuelles prioritaires, fermetures de prestation ;
 *  - rythmes habituels et exceptions, cantine sans repas datée ;
 *  - tarifs datés (une grille par rentrée, une hausse en cours d'année) ;
 *  - 18 mois de factures (une par foyer et par mois), envoyées, payées,
 *    exportées en prélèvement, 4 % rectifiées avec leur version archivée ;
 *  - menus hebdomadaires, commandes fournisseur, propositions et notes ;
 *  - 50 diffusions et leurs destinataires (file d'envoi comprise) ;
 *  - échanges familles / mairie ;
 *  - personnes autorisées et leur historique (par l'API de l'extension) ;
 *  - intervenants (codes connus) et six semaines de pointages ;
 *  - ~300 000 lignes de journal d'audit, chaînées comme Psc_Audit::log().
 *
 * Par l'API de l'extension : années scolaires et fériés, tarifs, foyers
 * (chiffrement IBAN, journal), personnes autorisées (historique append-
 * only), menus, quantités des commandes fournisseur. En SQL groupé
 * ($wpdb->prepare() par lot) : tout le reste, pour le volume. Les
 * contraintes du schéma 4.26.0 sont respectées (clés étrangères, CHECK
 * sur les statuts, unicités, invariant « jamais d'exception égale au
 * rythme »).
 *
 * Les factures ne sont pas calculées par Psc_Invoices (un PDF par facture,
 * des minutes) : leur instantané suit build_snapshot() et leurs quantités
 * le rythme et les exceptions générés ici. Aucun PDF n'est écrit
 * (pdf_path vide).
 *
 * La date du jour est la vraie (l'écran des intervenants ne lit pas
 * l'horloge figée des tests) : l'année active est celle de la rentrée en
 * cours, et des vacances qui couvriraient la semaine courante sont
 * retirées pour que le pointage ait des enfants attendus.
 *
 * Dernière ligne de sortie : un objet JSON (volumes, durées, export).
 */

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

/** Générateur pseudo-aléatoire déterministe (xorshift32), indépendant de mt_rand(). */
final class Psc_Perf_Rng {
    /** @var int */
    private $state;

    public function __construct($seed) {
        $seed = ((int) $seed) & 0xFFFFFFFF;
        $this->state = $seed !== 0 ? $seed : 0x9E3779B9;
        for ($i = 0; $i < 8; $i++) $this->next();
    }

    public function next() {
        $x = $this->state;
        $x ^= ($x << 13) & 0xFFFFFFFF;
        $x ^= $x >> 17;
        $x ^= ($x << 5) & 0xFFFFFFFF;
        $this->state = $x & 0xFFFFFFFF;
        return $this->state;
    }

    /** Entier dans [$min, $max]. */
    public function int($min, $max) {
        if ($max <= $min) return (int) $min;
        return (int) $min + ($this->next() % ((int) $max - (int) $min + 1));
    }

    public function chance($p) {
        return $this->next() / 4294967296 < $p;
    }

    public function pick(array $items) {
        $items = array_values($items);
        return $items[$this->int(0, count($items) - 1)];
    }

    /** Clé tirée selon des poids (clé => poids). */
    public function weighted(array $weights) {
        $total = array_sum($weights);
        $r = $this->next() / 4294967296 * $total;
        foreach ($weights as $key => $w) {
            if ($r < $w) return $key;
            $r -= $w;
        }
        return array_key_last($weights);
    }

    /** $n éléments distincts de $items. */
    public function sample(array $items, $n) {
        $items = array_values($items);
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = $this->int(0, $i);
            $tmp = $items[$i];
            $items[$i] = $items[$j];
            $items[$j] = $tmp;
        }
        return array_slice($items, 0, max(0, (int) $n));
    }

    public function hex($length) {
        $out = '';
        while (strlen($out) < $length) $out .= sprintf('%08x', $this->next());
        return substr($out, 0, $length);
    }
}

final class Psc_Perf_Seed {

    const NOMS = array('Martin', 'Bernard', 'Thomas', 'Petit', 'Robert', 'Richard', 'Durand', 'Dubois', 'Moreau', 'Laurent',
        'Simon', 'Michel', 'Lefebvre', 'Leroy', 'Roux', 'David', 'Bertrand', 'Morel', 'Fournier', 'Girard', 'Bonnet', 'Dupont',
        'Lambert', 'Fontaine', 'Rousseau', 'Vincent', 'Muller', 'Lefevre', 'Faure', 'Andre', 'Mercier', 'Blanc', 'Guerin',
        'Boyer', 'Garnier', 'Chevalier', 'Francois', 'Legrand', 'Gauthier', 'Garcia', 'Perrin', 'Robin', 'Clement', 'Morin',
        'Nicolas', 'Henry', 'Roussel', 'Mathieu', 'Gautier', 'Masson', 'Marchand', 'Duval', 'Denis', 'Dumont', 'Marie',
        'Lemaire', 'Noel', 'Meyer', 'Dufour', 'Meunier', 'Brun', 'Blanchard', 'Giraud', 'Joly', 'Riviere', 'Lucas', 'Brunet',
        'Gaillard', 'Barbier', 'Arnaud', 'Martinez', 'Gerard', 'Roche', 'Renard', 'Schmitt', 'Roy', 'Leroux', 'Colin');
    const PRENOMS_ADULTES = array('Nathalie', 'Isabelle', 'Sylvie', 'Catherine', 'Sophie', 'Céline', 'Julie', 'Aurélie', 'Émilie',
        'Camille', 'Sandrine', 'Laure', 'Claire', 'Anne', 'Marion', 'Élodie', 'Stéphane', 'Nicolas', 'Julien', 'Sébastien',
        'Christophe', 'Frédéric', 'Olivier', 'Laurent', 'Thomas', 'Mathieu', 'Guillaume', 'Antoine', 'Romain', 'Vincent',
        'Jérôme', 'David', 'Alexandre', 'Pierre', 'Karim', 'Samira', 'Fatima', 'Mehdi', 'Inès', 'Yasmine');
    const PRENOMS_ENFANTS = array('Léo', 'Gabriel', 'Raphaël', 'Arthur', 'Louis', 'Jules', 'Adam', 'Lucas', 'Hugo', 'Maël',
        'Noah', 'Sacha', 'Gabin', 'Paul', 'Nathan', 'Aaron', 'Mohamed', 'Tom', 'Léon', 'Éden', 'Jade', 'Louise', 'Emma',
        'Ambre', 'Alice', 'Rose', 'Anna', 'Alba', 'Romy', 'Mia', 'Lina', 'Léna', 'Chloé', 'Inaya', 'Julia', 'Agathe', 'Iris',
        'Zoé', 'Lou', 'Manon', 'Camille', 'Victoire', 'Margaux', 'Nina', 'Lucie', 'Clémence', 'Timéo', 'Malo', 'Ethan', 'Axel');
    const RUES = array('rue des Tilleuls', 'rue de la Mairie', 'chemin des Vignes', 'rue du Moulin', 'allée des Peupliers',
        'rue de Courcelles', 'route de Pontoise', 'rue de la Fontaine', 'impasse des Lilas', 'rue du Bois', 'place de l\'Église');
    const LIENS = array('Grand-mère', 'Grand-père', 'Voisine', 'Voisin', 'Tante', 'Oncle', 'Amie de la famille', 'Nounou', 'Parrain', 'Marraine');
    const ENTREES = array('Carottes râpées', 'Salade de tomates', 'Concombre à la crème', 'Betteraves vinaigrette', 'Potage de légumes',
        'Taboulé', 'Œuf dur mayonnaise', 'Salade de lentilles', 'Céleri rémoulade', 'Pastèque');
    const PLATS = array('Poulet rôti', 'Bœuf bourguignon', 'Filet de colin', 'Sauté de dinde', 'Omelette', 'Lasagnes', 'Hachis parmentier',
        'Boulettes de soja', 'Rôti de porc', 'Poisson pané', 'Chili sin carne', 'Blanquette de veau');
    const ACCOMPAGNEMENTS = array('Haricots verts', 'Riz', 'Purée', 'Coquillettes', 'Petits pois', 'Ratatouille', 'Semoule', 'Brocolis', 'Frites');
    const FROMAGES = array('Yaourt nature', 'Camembert', 'Emmental', 'Petit-suisse', 'Fromage blanc', 'Comté', 'Saint-Paulin');
    const DESSERTS = array('Pomme', 'Compote', 'Crème vanille', 'Gâteau au chocolat', 'Poire', 'Clémentine', 'Banane', 'Riz au lait', 'Tarte aux pommes');
    const BANQUES = array(
        array('30004', 'BNPAFRPPXXX'),
        array('20041', 'PSSTFRPPPAR'),
        array('17515', 'CEPAFRPP751'),
        array('10278', 'CMCIFR2A'),
        array('18206', 'AGRIFRPP882'),
    );

    /** @var Psc_Perf_Rng */
    private $rng;
    /** @var wpdb */
    private $db;
    private $seed;
    private $foyers;
    private $audit_target;
    private $out_dir;
    private $token_hours;
    private $wipe;
    private $tokens_only;

    private $today;
    private $now;
    private $rentree;
    private $admin_id = 0;
    private $timings = array();

    /** Années : [key => {id, key, start, end, rentree}], de la plus ancienne à l'active. */
    private $years = array();
    private $active_key = '';
    /** @var array<string, string[]> Jours d'école par année. */
    private $school_days = array();
    /** @var array<int, array> Foyers générés. */
    private $families = array();
    /** @var array<int, array> Enfants : id => {parent, prenom, nom, naissance}. */
    private $children = array();
    /** @var array<int, array<string, array>> Inscriptions : enfant => année => {classe, statut, sortie}. */
    private $enroll = array();
    /** @var array<int, string> Cantine sans repas : enfant => début (année active). */
    private $sans_repas = array();
    /** @var array<int, array<string, array<int, string[]>>> Rythme : enfant => année => jour ISO => services. */
    private $patterns = array();
    /** @var array<int, array<string, array<string, int>>> Exceptions : enfant => date => service => valeur. */
    private $exceptions = array();
    /** @var array<int, array> Intervenants exportés (avec leur code en clair). */
    private $intervenants = array();
    private $message_ids = array();

    public function __construct(array $assoc) {
        $env_foyers = getenv('FOYERS');
        $env_graine = getenv('GRAINE');
        $this->foyers       = max(1, (int) ($assoc['foyers'] ?? ($env_foyers !== false && $env_foyers !== '' ? $env_foyers : 500)));
        $this->seed         = (int) ($assoc['graine'] ?? ($env_graine !== false && $env_graine !== '' ? $env_graine : 20261215));
        $this->audit_target = max(0, (int) ($assoc['audit'] ?? 300000));
        $this->out_dir      = rtrim((string) ($assoc['out-dir'] ?? (WP_CONTENT_DIR . '/uploads/psc-perf/seed')), '/');
        $this->token_hours  = max(1, (int) ($assoc['token-hours'] ?? 168));
        $this->wipe         = !empty($assoc['wipe']);
        $this->tokens_only  = !empty($assoc['tokens-only']);
        $this->rng = new Psc_Perf_Rng($this->seed);
        $this->db = $GLOBALS['wpdb'];
    }

    public function run() {
        if (!defined('PSC_PERF_STACK') || !PSC_PERF_STACK) {
            WP_CLI::error('Réservé à la stack de performance (constante PSC_PERF_STACK absente) : bin/perf-stack.sh seed.');
        }
        if (!class_exists('Psc_Parents') || !class_exists('Psc_School_Year') || !class_exists('Psc_Audit')) {
            WP_CLI::error('Le plugin periscolaire-registration ne semble pas actif sur ce site.');
        }
        if (get_option('psc_db_version') !== Psc_Installer::DB_VERSION) {
            WP_CLI::error(sprintf('Schéma %s attendu, %s en base : ouvrez une fois l\'administration pour la mise à jour.', Psc_Installer::DB_VERSION, (string) get_option('psc_db_version')));
        }
        $this->db->suppress_errors(false);
        $this->db->show_errors(false);

        $this->today = current_time('Y-m-d');
        $this->now = current_time('mysql');
        $this->rentree = Psc_School_Year::rentree_year($this->today);
        $admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
        $this->admin_id = $admins ? (int) $admins[0] : 0;
        $t0 = microtime(true);

        if ($this->tokens_only) {
            $this->load_years();
            $this->step('liens de connexion et export', array($this, 'export'));
            $this->finish($t0);
            return;
        }

        $existing = (int) $this->db->get_var('SELECT COUNT(*) FROM ' . psc_table('parents'));
        if ($existing > 0 && !$this->wipe) {
            WP_CLI::error("$existing foyers déjà en base. Base neuve : bin/perf-stack.sh reset, ou --wipe pour vider les tables du plugin.");
        }

        WP_CLI::log(sprintf('Peuplement : %d foyers, graine %d, date du jour %s, rentrée %d.', $this->foyers, $this->seed, $this->today, $this->rentree));

        if ($this->wipe) $this->step('vidage des tables', array($this, 'wipe_tables'));
        $this->step('tarifs datés', array($this, 'seed_tarifs'));
        $this->step('années, calendrier, fermetures', array($this, 'seed_years'));
        $this->step('foyers (API)', array($this, 'seed_families'));
        $this->step('enfants', array($this, 'seed_children'));
        $this->step('inscriptions et assurances', array($this, 'seed_enrollments'));
        $this->step('cantine sans repas', array($this, 'seed_sans_repas'));
        $this->step('rythmes', array($this, 'seed_patterns'));
        $this->step('exceptions', array($this, 'seed_exceptions'));
        $this->step('personnes autorisées (API)', array($this, 'seed_pickups'));
        $this->step('factures et versions', array($this, 'seed_invoices'));
        $this->step('menus et commandes fournisseur', array($this, 'seed_menus'));
        $this->step('diffusions et destinataires', array($this, 'seed_messages'));
        $this->step('échanges', array($this, 'seed_conversations'));
        $this->step('demandes d\'inscription', array($this, 'seed_requests'));
        $this->step('intervenants et pointages', array($this, 'seed_attendance'));
        $this->step('journal d\'audit', array($this, 'seed_audit'));
        $this->step('liens de connexion et export', array($this, 'export'));
        $this->finish($t0);
    }

    /* ------------------------------------------------------------------ */
    /* Outils                                                             */
    /* ------------------------------------------------------------------ */

    private function step($label, callable $fn) {
        $t = microtime(true);
        WP_CLI::log("→ {$label}…");
        $fn();
        $this->timings[$label] = round(microtime(true) - $t, 1);
        WP_CLI::log(sprintf('  %s : %.1f s', $label, $this->timings[$label]));
    }

    /**
     * INSERT groupé, par lots, via $wpdb->prepare(). $columns : nom =>
     * format (%d, %s, %f) ; chaque ligne est une liste dans l'ordre des
     * colonnes, null écrit NULL.
     */
    private function insert_rows($table, array $columns, array $rows, $ignore = false, $chunk = 1000) {
        if (!$rows) return 0;
        $names = implode(', ', array_keys($columns));
        $formats = array_values($columns);
        $done = 0;
        foreach (array_chunk($rows, $chunk) as $batch) {
            $tuples = array();
            $args = array();
            foreach ($batch as $row) {
                $ph = array();
                foreach (array_values($row) as $i => $value) {
                    if ($value === null) {
                        $ph[] = 'NULL';
                    } else {
                        $ph[] = $formats[$i];
                        $args[] = $value;
                    }
                }
                $tuples[] = '(' . implode(',', $ph) . ')';
            }
            $sql = 'INSERT ' . ($ignore ? 'IGNORE ' : '') . "INTO $table ($names) VALUES " . implode(',', $tuples);
            $result = $args ? $this->db->query($this->db->prepare($sql, $args)) : $this->db->query($sql);
            if ($result === false) {
                WP_CLI::error("Insertion dans $table : " . $this->db->last_error);
            }
            $done += (int) $result;
        }
        return $done;
    }

    private function in_transaction(callable $fn) {
        $this->db->query('START TRANSACTION');
        $fn();
        $this->db->query('COMMIT');
    }

    private function date_add($date, $days) {
        return gmdate('Y-m-d', strtotime($date . ' ' . sprintf('%+d', (int) $days) . ' days'));
    }

    private function weekday($date) {
        return (int) gmdate('N', strtotime($date));
    }

    /** Date-heure aléatoire d'un jour donné, entre deux heures. */
    private function at($date, $h_min = 7, $h_max = 20) {
        return sprintf('%s %02d:%02d:%02d', $date, $this->rng->int($h_min, $h_max), $this->rng->int(0, 59), $this->rng->int(0, 59));
    }

    private function random_date($from, $to) {
        $a = strtotime($from);
        $b = strtotime($to);
        if ($b <= $a) return $from;
        return gmdate('Y-m-d', $a + $this->rng->int(0, (int) (($b - $a) / DAY_IN_SECONDS)) * DAY_IN_SECONDS);
    }

    private function mobile() {
        return '06' . sprintf('%08d', $this->rng->int(0, 99999999));
    }

    private function slug($text) {
        return sanitize_key(remove_accents(strtolower((string) $text)));
    }

    /** IBAN français valide (clé RIB puis clé IBAN), à partir d'un code banque. */
    private function iban_fr($bank) {
        $guichet = sprintf('%05d', $this->rng->int(1, 99999));
        $compte = sprintf('%011d', $this->rng->int(1, 2147483647) * 10 + $this->rng->int(0, 9));
        $cle = 97 - ((89 * (int) $bank + 15 * (int) $guichet + 3 * (int) $compte) % 97);
        $bban = $bank . $guichet . $compte . sprintf('%02d', $cle);
        $num = $bban . '152700'; // F=15, R=27, 00
        $r = 0;
        for ($i = 0, $n = strlen($num); $i < $n; $i++) $r = ($r * 10 + (int) $num[$i]) % 97;
        return 'FR' . sprintf('%02d', 98 - $r) . $bban;
    }

    /** Année (clé) couvrant une date, parmi celles générées. */
    private function year_of($date) {
        foreach ($this->years as $key => $y) {
            if ($date >= $y['start'] && $date <= $y['end']) return $key;
        }
        return null;
    }

    /** Enfant inscrit (ou pas encore sorti) à cette date de cette année ? */
    private function attends($child_id, $key, $date) {
        if (!isset($this->enroll[$child_id][$key])) return false;
        $e = $this->enroll[$child_id][$key];
        return $e['sortie'] === null || $date < $e['sortie'];
    }

    /** Prestations déclarées un jour (rythme puis exceptions), comme psc_resolve_declaration() sans fermetures. */
    private function declared($child_id, $key, $date) {
        $pats = $this->patterns[$child_id][$key][$this->weekday($date)] ?? array();
        $set = array_fill_keys($pats, true);
        foreach ($this->exceptions[$child_id][$date] ?? array() as $svc => $value) {
            if ($value) $set[$svc] = true; else unset($set[$svc]);
        }
        return array_keys($set);
    }

    /* ------------------------------------------------------------------ */
    /* Étapes                                                             */
    /* ------------------------------------------------------------------ */

    public function wipe_tables() {
        $keep = array('document_versions');
        $tables = array('audit_log', 'conversation_messages', 'conversations', 'message_destinataires', 'messages', 'envois',
            'attendance', 'pickup_history', 'pickup_persons', 'invoice_versions', 'invoices', 'exception', 'pattern',
            'sans_repas', 'child_school_years', 'login_tokens', 'impersonations', 'children', 'parents', 'requests',
            'menus', 'menu_propositions', 'menu_notes', 'supplier_orders', 'school_calendar', 'service_closures',
            'holidays', 'school_years', 'tarifs');
        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_diff($tables, $keep) as $t) {
            $this->db->query('TRUNCATE TABLE ' . psc_table($t));
        }
        $this->db->query('SET FOREIGN_KEY_CHECKS = 1');
        update_option('psc_audit_last_hash', '', false);
        foreach (array('psc_session_epoch', 'psc_sidscm_intervenants', Psc_Sidscm::BLOCKS_OPTION) as $opt) delete_option($opt);
        $this->db->query("DELETE FROM {$this->db->options} WHERE option_name LIKE '\\_transient\\_psc\\_%' OR option_name LIKE '\\_transient\\_timeout\\_psc\\_%'");
        wp_cache_flush();
        Psc_School_Year::flush_cache();
        if (class_exists('Psc_Tarifs')) Psc_Tarifs::flush_cache();
    }

    public function seed_tarifs() {
        $defaults = psc_default_service_prices();
        for ($k = 0; $k < 3; $k++) {
            $y = $this->rentree - 2 + $k;
            $factor = 1 - 0.03 * (2 - $k);
            foreach (Psc_Tarifs::codes() as $code) {
                if (!isset($defaults[$code])) continue;
                $r = Psc_Tarifs::set($code, (int) round($defaults[$code] * 100 * $factor), sprintf('%d-09-01', $y));
                if (is_wp_error($r)) WP_CLI::warning("Tarif $code : " . $r->get_error_message());
            }
        }
        // Hausse de la cantine en cours d'année active (1er janvier).
        if (isset($defaults['CANT'])) {
            Psc_Tarifs::set('CANT', (int) round($defaults['CANT'] * 104), sprintf('%d-01-01', $this->rentree + 1));
        }
        Psc_Tarifs::flush_cache();
    }

    /** Premier jour ouvré (lundi-vendredi) à partir de $date, dans le sens $dir. */
    private function weekday_from($date, $dir) {
        while ($this->weekday($date) >= 6) $date = $this->date_add($date, $dir);
        return $date;
    }

    /** Samedi de la semaine dont le samedi tombe entre $from et $from + 6 jours. */
    private function saturday_from($from) {
        $d = $from;
        while ($this->weekday($d) !== 6) $d = $this->date_add($d, 1);
        return $d;
    }

    /** Vacances zone C approchées : [début, fin, libellé]. */
    private function vacation_ranges($y) {
        $ranges = array();
        $s = $this->saturday_from(sprintf('%d-10-17', $y));
        $ranges[] = array($s, $this->date_add($s, 15), 'Vacances de la Toussaint');
        $s = $this->saturday_from(sprintf('%d-12-17', $y));
        $ranges[] = array($s, $this->date_add($s, 15), 'Vacances de Noël');
        $s = $this->saturday_from(sprintf('%d-02-14', $y + 1));
        $ranges[] = array($s, $this->date_add($s, 15), 'Vacances d\'hiver');
        $s = $this->saturday_from(sprintf('%d-04-11', $y + 1));
        $ranges[] = array($s, $this->date_add($s, 15), 'Vacances de printemps');
        // Pont de l'Ascension (vendredi) : jeudi de l'Ascension = Pâques + 39.
        $easter = gmdate('Y-m-d', psc_perf_easter_ts($y + 1));
        $pont = $this->date_add($easter, 40);
        $ranges[] = array($pont, $pont, 'Pont de l\'Ascension');
        return $ranges;
    }

    public function seed_years() {
        $calendar = array();
        $now = $this->now;
        $monday = psc_week_start($this->today);
        $friday = $this->date_add($monday, 4);

        for ($k = 0; $k < 3; $k++) {
            $y = $this->rentree - 2 + $k;
            $start = $this->weekday_from(sprintf('%d-09-01', $y), 1);
            $end = $this->weekday_from(sprintf('%d-07-04', $y + 1), -1);
            $key = Psc_School_Year::key_for_start($start);
            $saved = Psc_School_Year::save($key, $start, $end, '[]', 48);
            if (is_wp_error($saved)) WP_CLI::error("Année $key : " . $saved->get_error_message());
            $row = Psc_School_Year::get($key);
            $this->years[$key] = array('id' => (int) $row->id, 'key' => $key, 'start' => $start, 'end' => $end, 'rentree' => $y);

            foreach ($this->vacation_ranges($y) as $r) {
                list($from, $to, $label) = $r;
                // Semaine courante gardée ouverte : le pointage des
                // intervenants doit avoir des enfants attendus.
                if ($k === 2 && $from <= $friday && $to >= $monday) {
                    WP_CLI::warning("$label ($from → $to) retirées du calendrier : elles couvrent la semaine en cours.");
                    continue;
                }
                for ($d = $from; $d <= $to; $d = $this->date_add($d, 1)) {
                    $calendar[$d] = array($d, $label, 1, 'import', $now, $now);
                }
            }
        }
        Psc_School_Year::flush_cache();

        // Une seule année active : la dernière ; les précédentes archivées.
        $keys = array_keys($this->years);
        $this->active_key = end($keys);
        if (!Psc_School_Year::activate($this->years[$this->active_key]['id'])) {
            WP_CLI::error('Activation de l\'année ' . $this->active_key . ' impossible.');
        }
        foreach ($keys as $key) {
            if ($key !== $this->active_key) Psc_School_Year::archive($this->years[$key]['id']);
        }

        $this->insert_rows(psc_table('school_calendar'),
            array('jour_date' => '%s', 'label' => '%s', 'is_closed' => '%d', 'source' => '%s', 'created_at' => '%s', 'updated_at' => '%s'),
            array_values($calendar), true);
        Psc_School_Calendar::flush_closed_cache();

        // Corrections manuelles (prioritaires sur l'import, règle 7) et
        // fermetures de prestation : hors de la semaine en cours.
        $manual = array();
        $closures = array();
        foreach ($this->years as $key => $y) {
            $days = array_values(array_filter(Psc_School_Year::school_days($y['start'], $y['end']), function ($d) use ($monday, $friday) {
                return $d < $monday || $d > $friday;
            }));
            foreach ($this->rng->sample($days, 2) as $i => $d) {
                $manual[$d] = array($d, $i === 0 ? 'Grève' : 'Journée pédagogique', 1, 'manual', $now, $now);
            }
            foreach ($this->rng->sample($days, 4) as $d) {
                $closures[] = array($d, $this->rng->pick(array('GM', 'CANT', 'GS')), $this->rng->pick(array('Sortie scolaire', 'Formation du personnel', 'Réunion de rentrée')), $now, $now);
            }
            // Réouverture manuelle du pont de l'Ascension (année précédente).
            if ($y['rentree'] === $this->rentree - 1) {
                foreach ($this->vacation_ranges($y['rentree']) as $r) {
                    if ($r[0] === $r[1]) $manual[$r[0]] = array($r[0], 'Pont travaillé', 0, 'manual', $now, $now);
                }
            }
        }
        foreach ($manual as $row) {
            $this->db->query($this->db->prepare(
                'INSERT INTO ' . psc_table('school_calendar') . ' (jour_date, label, is_closed, source, created_at, updated_at) VALUES (%s, %s, %d, %s, %s, %s)
                 ON DUPLICATE KEY UPDATE label = VALUES(label), is_closed = VALUES(is_closed), source = VALUES(source), updated_at = VALUES(updated_at)',
                $row
            ));
        }
        $this->insert_rows(psc_table('service_closures'),
            array('jour_date' => '%s', 'service' => '%s', 'label' => '%s', 'created_at' => '%s', 'updated_at' => '%s'), $closures, true);

        Psc_School_Calendar::flush_closed_cache();
        Psc_School_Year::flush_cache();
        foreach ($this->years as $key => $y) {
            $this->school_days[$key] = Psc_School_Year::school_days($y['start'], $y['end']);
        }
    }

    /** Années existantes (mode --tokens-only). */
    private function load_years() {
        foreach (Psc_School_Year::all() as $row) {
            $this->years[$row->year_key] = array('id' => (int) $row->id, 'key' => $row->year_key, 'start' => $row->date_start, 'end' => $row->date_end, 'rentree' => (int) substr($row->year_key, 0, 4));
            if ($row->statut === 'active') $this->active_key = $row->year_key;
        }
        if ($this->active_key === '') WP_CLI::error('Aucune année active : lancez d\'abord le peuplement complet.');
    }

    public function seed_families() {
        $reglement = class_exists('Psc_Document_Versions') ? Psc_Document_Versions::current_id('reglement_interieur') : null;
        $reglement_sepa = class_exists('Psc_Document_Versions') ? Psc_Document_Versions::current_id('reglement_prelevement') : null;
        $t_par = psc_table('parents');
        $since = $this->date_add($this->today, -3 * 365);

        for ($i = 1; $i <= $this->foyers; $i++) {
            $nom = $this->rng->pick(self::NOMS);
            $prenom = $this->rng->pick(self::PRENOMS_ADULTES);
            $created = $this->at($this->random_date($since, $this->date_add($this->today, -30)));
            $email = sprintf('famille%04d.%s@perf.invalid', $i, $this->slug($nom));
            $ville = $this->rng->chance(0.7) ? 'Montgeroult' : 'Courcelles-sur-Viosne';
            $extra = array(
                'prenom'                => $prenom,
                'telephone_mobile'      => $this->mobile(),
                'telephone_fixe'        => $this->rng->chance(0.3) ? '0134' . sprintf('%06d', $this->rng->int(0, 999999)) : '',
                'adresse'               => $this->rng->int(1, 80) . ' ' . $this->rng->pick(self::RUES),
                'code_postal'           => '95650',
                'ville'                 => $ville,
                'reglement_accepted_at' => $created,
                'reglement_version_id'  => $reglement,
                'onboarding_seen_at'    => $created,
            );
            $second = $this->rng->chance(0.30);
            if ($second) {
                $extra['second_parent_prenom']    = $this->rng->pick(self::PRENOMS_ADULTES);
                $extra['second_parent_nom']       = $this->rng->chance(0.7) ? $nom : $this->rng->pick(self::NOMS);
                $extra['second_parent_email']     = sprintf('second%04d@perf.invalid', $i);
                $extra['second_parent_telephone'] = $this->mobile();
            }
            $sepa = $this->rng->chance(0.35);
            if ($sepa) {
                $bank = $this->rng->pick(self::BANQUES);
                $extra += array(
                    'payment_mode'               => 'prelevement',
                    'sepa_iban'                  => $this->iban_fr($bank[0]),
                    'sepa_bic'                   => $bank[1],
                    'sepa_titulaire'             => $prenom . ' ' . $nom,
                    'sepa_adresse'               => $extra['adresse'],
                    'sepa_code_postal'           => '95650',
                    'sepa_ville'                 => $ville,
                    'sepa_reglement_accepted_at' => $created,
                    'sepa_reglement_version_id'  => $reglement_sepa,
                );
            }
            $id = Psc_Parents::create($email, $nom, $extra);
            if (is_wp_error($id)) WP_CLI::error("Foyer $email : " . $id->get_error_message());
            $id = (int) $id;
            $this->db->update($t_par, array(
                'created_at'       => $created,
                'last_login'       => $this->rng->chance(0.85) ? $this->at($this->random_date($this->date_add($this->today, -60), $this->today)) : null,
                'menu_emails'      => $this->rng->chance(0.85) ? 1 : 0,
                'sepa_mandate_ref' => $sepa ? psc_parent_sepa_mandate_ref($id) : null,
            ), array('id' => $id));
            $this->families[$id] = array('id' => $id, 'nom' => $nom, 'prenom' => $prenom, 'sepa' => $sepa, 'second' => $second, 'created' => $created);
            if ($i % 100 === 0) WP_CLI::log("  $i foyers");
        }
    }

    public function seed_children() {
        $rows = array();
        $ages = array(3 => 11, 4 => 11, 5 => 11, 6 => 11, 7 => 11, 8 => 11, 9 => 11, 10 => 13, 11 => 6, 12 => 4);
        foreach ($this->families as $fid => $f) {
            $n = (int) $this->rng->weighted(array(1 => 50, 2 => 35, 3 => 12, 4 => 3));
            $prenoms = $this->rng->sample(self::PRENOMS_ENFANTS, $n);
            foreach ($prenoms as $prenom) {
                $age = (int) $this->rng->weighted($ages);
                $birth = sprintf('%d-%02d-%02d', $this->rentree - $age, $this->rng->int(1, 12), $this->rng->int(1, 28));
                $rows[] = array($fid, $f['nom'], $prenom, $birth, $this->rng->chance(0.10) ? 1 : 0, $this->rng->chance(0.04) ? 1 : 0,
                    $this->rng->chance(0.06) ? 1 : 0, $f['created']);
            }
        }
        $this->insert_rows(psc_table('children'),
            array('parent_id' => '%d', 'nom' => '%s', 'prenom' => '%s', 'date_naissance' => '%s', 'sans_porc' => '%d', 'vegan' => '%d',
                'food_allergy_signal' => '%d', 'created_at' => '%s'), $rows);
        foreach ($this->db->get_results('SELECT id, parent_id, nom, prenom, date_naissance FROM ' . psc_table('children') . ' ORDER BY id') as $c) {
            $this->children[(int) $c->id] = array('parent' => (int) $c->parent_id, 'nom' => $c->nom, 'prenom' => $c->prenom, 'naissance' => $c->date_naissance);
        }
    }

    public function seed_enrollments() {
        psc_ensure_private_dir();
        $rel = Psc_Assurances::BASE . '/perf/attestation-assurance.pdf';
        $abs = psc_private_path($rel);
        wp_mkdir_p(dirname($abs));
        if (!file_exists($abs)) {
            $ok = @file_put_contents($abs, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"); // phpcs:ignore
            if ($ok === false) WP_CLI::error("Écriture impossible dans " . dirname($abs) . ' : le peuplement doit tourner sous www-data.');
        }
        $reglement = class_exists('Psc_Document_Versions') ? Psc_Document_Versions::current_id('reglement_interieur') : null;

        $rows = array();
        foreach ($this->children as $cid => $c) {
            foreach ($this->years as $key => $y) {
                $classe = Psc_School_Years::classe_for_birthdate($c['naissance'], $y['rentree']);
                if ($classe === '') continue;
                $active = $key === $this->active_key;
                $sortie = null;
                $exit_p = $active ? 0.03 : 0.02;
                $last_exit = $active ? $this->date_add($this->today, -7) : $y['end'];
                if ($this->rng->chance($exit_p) && $last_exit > $this->date_add($y['start'], 20)) {
                    $sortie = $this->random_date($this->date_add($y['start'], 20), $last_exit);
                }
                $missing = $active && $this->rng->chance(0.01);
                $inscription = $this->at($this->random_date(sprintf('%d-05-15', $y['rentree']), sprintf('%d-08-25', $y['rentree'])));
                $this->enroll[$cid][$key] = array('classe' => $classe, 'statut' => $sortie ? 'sorti' : 'inscrit', 'sortie' => $sortie, 'assurance' => !$missing);
                $rows[] = array($cid, $y['id'], $classe, $sortie ? 'sorti' : 'inscrit', $sortie ? $sortie . ' 12:00:00' : null, $inscription,
                    $inscription, $reglement, $missing ? null : $rel, $missing ? null : 'attestation-assurance.pdf',
                    $missing ? null : $inscription, 'approved', wp_generate_uuid4());
            }
        }
        $this->insert_rows(psc_table('child_school_years'),
            array('child_id' => '%d', 'school_year_id' => '%d', 'classe' => '%s', 'statut' => '%s', 'sorti_le' => '%s',
                'date_inscription' => '%s', 'reglement_accepted_at' => '%s', 'reglement_version_id' => '%d',
                'assurance_file_path' => '%s', 'assurance_original_filename' => '%s', 'assurance_uploaded_at' => '%s',
                'assurance_status' => '%s', 'assurance_revision' => '%s'), $rows);

        // Foyers sans enfant à l'année active : la moitié est désactivée
        // (familles parties), les autres gardent leur compte.
        $inactive = array();
        foreach ($this->families as $fid => $f) {
            $has = false;
            foreach ($this->children as $cid => $c) {
                if ($c['parent'] === $fid && isset($this->enroll[$cid][$this->active_key])) { $has = true; break; }
            }
            if (!$has && $this->rng->chance(0.5)) $inactive[] = $fid;
        }
        if ($inactive) {
            $this->db->query('UPDATE ' . psc_table('parents') . ' SET active = 0 WHERE id IN (' . implode(',', array_map('intval', $inactive)) . ')');
        }
        WP_CLI::log(sprintf('  %d inscriptions, %d foyers désactivés', count($rows), count($inactive)));
    }

    public function seed_sans_repas() {
        $rows = array();
        $active = $this->years[$this->active_key];
        foreach ($this->enroll as $cid => $years) {
            if (isset($years[$this->active_key]) && $this->rng->chance(0.03)) {
                $debut = $this->random_date($active['start'], max($active['start'], $this->today));
                $this->sans_repas[$cid] = $debut;
                $rows[] = array($cid, $debut, null, $this->at($debut), $this->admin_id ?: null);
            } elseif ($this->rng->chance(0.01)) {
                $prev = reset($this->years);
                $debut = $this->random_date($prev['start'], $this->date_add($prev['start'], 90));
                $rows[] = array($cid, $debut, $this->date_add($debut, $this->rng->int(20, 120)), $this->at($debut), $this->admin_id ?: null);
            }
        }
        $this->insert_rows(psc_table('sans_repas'),
            array('child_id' => '%d', 'debut' => '%s', 'fin' => '%s', 'created_at' => '%s', 'created_by' => '%d'), $rows);
        if (class_exists('Psc_Sans_Repas')) Psc_Sans_Repas::flush_cache();
    }

    public function seed_patterns() {
        $rows = array();
        $now = $this->now;
        foreach ($this->enroll as $cid => $years) {
            foreach ($years as $key => $e) {
                $profile = $this->rng->weighted(array('forfait' => 15, 'cantine_garderie' => 35, 'cantine' => 25, 'partiel' => 12, 'garderie' => 8, 'rien' => 5));
                $midi = ($key === $this->active_key && isset($this->sans_repas[$cid])) ? 'MSR' : 'CANT';
                $map = array();
                foreach (array(1, 2, 4, 5) as $wd) {
                    $s = array();
                    switch ($profile) {
                        case 'forfait':
                            $s = $this->rng->chance(0.85) ? array('FORF') : array($midi);
                            break;
                        case 'cantine_garderie':
                            $s = array($midi);
                            if ($this->rng->chance(0.5)) $s[] = 'GM';
                            if ($this->rng->chance(0.7)) $s[] = 'GS';
                            break;
                        case 'cantine':
                            $s = array($midi);
                            break;
                        case 'partiel':
                            if ($this->rng->chance(0.5)) $s = array($midi);
                            if ($this->rng->chance(0.3)) $s[] = 'GS';
                            break;
                        case 'garderie':
                            if ($this->rng->chance(0.6)) $s[] = 'GM';
                            if ($this->rng->chance(0.8)) $s[] = 'GS';
                            break;
                    }
                    if (!$s) continue;
                    $map[$wd] = $s;
                    foreach ($s as $svc) $rows[] = array($cid, $key, $wd, $svc, $now, $now);
                }
                $this->patterns[$cid][$key] = $map;
            }
        }
        $this->insert_rows(psc_table('pattern'),
            array('child_id' => '%d', 'school_year' => '%s', 'weekday' => '%d', 'service_code' => '%s', 'created_at' => '%s', 'updated_at' => '%s'), $rows);
        WP_CLI::log(sprintf('  %d lignes de rythme', count($rows)));
    }

    public function seed_exceptions() {
        $rows = array();
        foreach ($this->enroll as $cid => $years) {
            foreach ($years as $key => $e) {
                $days = $this->school_days[$key] ?? array();
                if ($e['sortie'] !== null) {
                    $limit = $e['sortie'];
                    $days = array_values(array_filter($days, function ($d) use ($limit) { return $d < $limit; }));
                }
                if (!$days) continue;
                $csr = $key === $this->active_key && isset($this->sans_repas[$cid]);
                foreach ($this->rng->sample($days, $this->rng->int(5, 25)) as $date) {
                    $pats = $this->patterns[$cid][$key][$this->weekday($date)] ?? array();
                    if ($pats && $this->rng->chance(0.6)) {
                        $svc = $this->rng->pick($pats);
                        $value = 0; // absence sur un jour du rythme
                    } else {
                        $candidates = array();
                        $pool = $pats ? array('GM', $csr ? 'MSR' : 'CANT', 'GS') : array('GM', $csr ? 'MSR' : 'CANT', 'GS', 'FORF');
                        foreach ($pool as $c) {
                            if (in_array($c, $pats, true)) continue;
                            if (array_intersect(psc_conflicting_services($c), $pats)) continue;
                            $candidates[] = $c;
                        }
                        if (!$candidates) continue;
                        $svc = $this->rng->pick($candidates);
                        $value = 1; // ajout hors rythme
                    }
                    if (isset($this->exceptions[$cid][$date])) continue; // une exception par jour et par enfant
                    $this->exceptions[$cid][$date][$svc] = $value;
                    $rows[] = array($cid, $date, $svc, $value, $this->at($this->date_add($date, -$this->rng->int(3, 40))));
                }
            }
        }
        $this->insert_rows(psc_table('exception'),
            array('child_id' => '%d', 'jour_date' => '%s', 'service_code' => '%s', '`value`' => '%d', 'created_at' => '%s'), $rows, true);
        if (class_exists('Psc_Planning')) Psc_Planning::flush_cache();
        WP_CLI::log(sprintf('  %d exceptions', count($rows)));
    }

    public function seed_pickups() {
        $by_family = array();
        foreach ($this->children as $cid => $c) {
            if (isset($this->enroll[$cid][$this->active_key]) && $this->enroll[$cid][$this->active_key]['statut'] === 'inscrit') {
                $by_family[$c['parent']][] = $cid;
            }
        }
        $added = 0;
        $person_ids = array();
        foreach ($by_family as $fid => $cids) {
            $persons = array();
            for ($i = 0, $n = $this->rng->int(1, 3); $i < $n; $i++) {
                $persons[] = array('prenom' => $this->rng->pick(self::PRENOMS_ADULTES), 'nom' => $this->rng->pick(self::NOMS),
                    'lien' => $this->rng->pick(self::LIENS), 'telephone' => $this->mobile());
            }
            foreach ($cids as $cid) {
                foreach ($persons as $p) {
                    $id = Psc_Pickup_Persons::add($cid, $p, 'parent', $fid);
                    if (is_wp_error($id)) { WP_CLI::warning('Personne autorisée : ' . $id->get_error_message()); continue; }
                    $person_ids[] = array((int) $id, $fid);
                    $added++;
                }
            }
        }
        $updated = 0;
        $removed = 0;
        foreach ($person_ids as $pair) {
            list($pid, $fid) = $pair;
            if ($this->rng->chance(0.10)) {
                $p = Psc_Pickup_Persons::get($pid);
                if ($p && !is_wp_error(Psc_Pickup_Persons::update($pid, array('nom' => $p->nom, 'prenom' => $p->prenom, 'lien' => $p->lien, 'telephone' => $this->mobile()), 'parent', $fid))) $updated++;
            }
            if ($this->rng->chance(0.06) && !is_wp_error(Psc_Pickup_Persons::remove($pid, 'parent', $fid))) $removed++;
        }
        WP_CLI::log("  $added ajouts, $updated modifications, $removed retraits");
    }

    public function seed_invoices() {
        $t_inv = psc_table('invoices');
        $current = substr($this->today, 0, 7);
        $previous = gmdate('Y-m', strtotime($current . '-01 -1 month'));
        $months = array();
        for ($k = 18; $k >= 1; $k--) $months[] = gmdate('Y-m', strtotime($current . "-01 -$k months"));

        $children_of = array();
        foreach ($this->children as $cid => $c) $children_of[$c['parent']][] = $cid;

        $columns = array('parent_id' => '%d', 'mois' => '%s', 'total' => '%f', 'version' => '%d', 'lines_json' => '%s',
            'payment_received_at' => '%s', 'payment_received_amount' => '%f', 'payment_mode' => '%s', 'sepa_exported_at' => '%s',
            'pdf_path' => '%s', 'sent_at' => '%s', 'created_at' => '%s');
        $versions = array();
        $count = 0;
        $rectified = 0;

        foreach ($months as $mois) {
            $dates = Psc_School_Year::school_days_in_month($mois);
            if (!$dates) continue;
            $key = $this->year_of($dates[0]);
            if ($key === null) continue;
            $tarifs = psc_billing_tariffs($dates[0]);
            $next = gmdate('Y-m', strtotime($mois . '-01 +1 month'));
            $created_at = $next . '-01 08:' . sprintf('%02d', $this->rng->int(0, 59)) . ':00';
            $rows = array();

            foreach ($this->families as $fid => $f) {
                $counts = array();
                $enfants = array();
                foreach ($children_of[$fid] ?? array() as $cid) {
                    $c = $this->children[$cid];
                    $enfants[$cid] = array('nom' => trim($c['prenom'] . ' ' . $c['nom']), 'cantine_sans_repas' => 0);
                    foreach ($dates as $d) {
                        if (!$this->attends($cid, $key, $d)) continue;
                        foreach ($this->declared($cid, $key, $d) as $svc) {
                            $counts[$svc][$cid] = ($counts[$svc][$cid] ?? 0) + 1;
                        }
                    }
                }
                if (!$counts) continue;
                ksort($enfants);
                ksort($counts);
                $lignes = array();
                $total_c = 0;
                foreach ($counts as $svc => $per_child) {
                    if (!isset($tarifs[$svc])) continue;
                    ksort($per_child);
                    $centimes = (int) $tarifs[$svc]['centimes'];
                    foreach ($per_child as $cid => $qty) {
                        $lignes[] = array('service' => $svc, 'libelle' => (string) $tarifs[$svc]['label'], 'enfant_id' => $cid,
                            'enfant' => $enfants[$cid]['nom'], 'quantite' => $qty, 'prix_unitaire' => $centimes / 100.0, 'total' => $centimes * $qty / 100.0);
                        $total_c += $centimes * $qty;
                    }
                }
                if ($total_c === 0) continue;
                $snapshot = array('calcul' => psc_billing_rule_version(), 'genere_le' => $created_at, 'enfants' => $enfants,
                    'lignes' => $lignes, 'total' => round($total_c / 100, 2), 'pdf' => $this->rng->hex(32));

                $sent = $mois !== $previous || $this->rng->chance(0.6);
                $sent_at = $sent ? $next . sprintf('-%02d %02d:%02d:00', $this->rng->int(3, 7), $this->rng->int(8, 17), $this->rng->int(0, 59)) : null;
                $mode = $sent ? ($f['sepa'] ? 'prelevement' : 'autre') : null;
                $age = (int) ((strtotime($current . '-01') - strtotime($mois . '-01')) / (30 * DAY_IN_SECONDS));
                $paid = $sent && $this->rng->chance($age >= 3 ? 0.93 : ($age === 2 ? 0.6 : 0.15));
                $received_at = $paid ? gmdate('Y-m-d H:i:s', strtotime($sent_at) + $this->rng->int(5, 25) * DAY_IN_SECONDS) : null;
                $exported = ($sent && $f['sepa']) ? $next . '-10 10:00:00' : null;
                $version = 1;
                $json = wp_json_encode($snapshot);

                if ($sent && $this->rng->chance(0.04)) {
                    // Rectification : la version reçue (une journée de plus
                    // sur la première ligne) est archivée, la version 2
                    // corrige le calcul.
                    $old = $snapshot;
                    $old['lignes'][0]['quantite']++;
                    $old['lignes'][0]['total'] = round($old['lignes'][0]['total'] + $old['lignes'][0]['prix_unitaire'], 2);
                    $old['total'] = round($snapshot['total'] + $old['lignes'][0]['prix_unitaire'], 2);
                    $archived_at = gmdate('Y-m-d H:i:s', strtotime($sent_at) + 3 * DAY_IN_SECONDS);
                    $versions[] = array($fid, $mois, 1, $old['total'], wp_json_encode($old), null, $sent_at, $created_at, $archived_at);
                    $version = 2;
                    $sent_at = $this->rng->chance(0.8) ? gmdate('Y-m-d H:i:s', strtotime($archived_at) + DAY_IN_SECONDS) : null;
                    if ($sent_at === null) { $received_at = null; $mode = null; }
                    $rectified++;
                }
                $rows[] = array($fid, $mois, $total_c / 100, $version, $json, $received_at, $received_at ? $total_c / 100 : null,
                    $mode, $exported, null, $sent_at, $created_at);
            }
            $this->in_transaction(function () use ($t_inv, $columns, $rows) {
                $this->insert_rows($t_inv, $columns, $rows, false, 500);
            });
            $count += count($rows);
        }

        if ($versions) {
            $ids = array();
            foreach ($this->db->get_results("SELECT id, parent_id, mois FROM $t_inv WHERE version = 2") as $r) {
                $ids[$r->parent_id . '|' . $r->mois] = (int) $r->id;
            }
            $rows = array();
            foreach ($versions as $v) {
                $id = $ids[$v[0] . '|' . $v[1]] ?? 0;
                if ($id) $rows[] = array_merge(array($id), $v);
            }
            $this->insert_rows(psc_table('invoice_versions'),
                array('invoice_id' => '%d', 'parent_id' => '%d', 'mois' => '%s', 'version' => '%d', 'total' => '%f', 'lines_json' => '%s',
                    'pdf_path' => '%s', 'sent_at' => '%s', 'created_at' => '%s', 'archived_at' => '%s'), $rows);
        }
        WP_CLI::log("  $count factures sur " . count($months) . " mois, $rectified rectifiées");
    }

    public function seed_menus() {
        $from = psc_week_start($this->years[array_keys($this->years)[1]]['start']);
        $to = $this->date_add($this->today, 28);
        $saved = 0;
        for ($monday = $from; $monday <= $to; $monday = $this->date_add($monday, 7)) {
            $open = psc_open_days($monday);
            if (!$open) continue;
            $jours = array();
            foreach (array_keys($open) as $jour) {
                $jours[$jour] = array(
                    'entree' => $this->rng->pick(self::ENTREES), 'plat' => $this->rng->pick(self::PLATS),
                    'accompagnement' => $this->rng->pick(self::ACCOMPAGNEMENTS), 'fromage' => $this->rng->pick(self::FROMAGES),
                    'dessert' => $this->rng->pick(self::DESSERTS),
                );
            }
            $id = Psc_Menus::save(0, $monday, $jours, $this->rng->chance(0.5) ? 'Viande bovine née, élevée et abattue en France' : null);
            if (is_wp_error($id)) { WP_CLI::warning("Menu $monday : " . $id->get_error_message()); continue; }
            if ($monday < $this->today) {
                $this->db->update(psc_table('menus'), array('sent_at' => $this->date_add($monday, -5) . ' 11:00:00'), array('semaine_debut' => $monday));
            }
            $saved++;
        }

        // Commandes fournisseur des 20 dernières semaines d'école.
        $orders = 0;
        $supplier = get_option('psc_supplier_email', '') ?: 'fournisseur@example.invalid';
        $monday = psc_week_start($this->date_add($this->today, -7));
        for ($k = 0; $k < 30 && $orders < 20; $k++, $monday = $this->date_add($monday, -7)) {
            if (!psc_open_days($monday)) continue;
            $data = Psc_Supplier_Orders::compute_counts($monday);
            if (is_wp_error($data)) continue;
            $built = Psc_Mailer::build_supplier_order($data);
            $this->db->insert(psc_table('supplier_orders'), array(
                'semaine_debut' => $data['semaine_debut'], 'counts_json' => wp_json_encode($data), 'total_repas' => (int) $data['total'],
                'supplier_email' => $supplier, 'email_subject' => (string) ($built['subject'] ?? ''), 'email_body' => (string) ($built['html'] ?? ''),
                'sent_at' => $this->date_add($monday, -4) . ' 10:00:00',
            ));
            $orders++;
        }

        // Propositions du fournisseur (classeur de tests/fixtures) et notes de changement.
        $props = 0;
        $fixture = PSC_PATH . 'tests/fixtures/menus-fournisseur.xlsx';
        if (class_exists('Psc_Menu_Xlsx') && is_readable($fixture)) {
            $data = Psc_Menu_Xlsx::read($fixture);
            if (is_array($data) && !empty($data['semaines'])) {
                $last = end($data['semaines']);
                foreach (array('menus_remplis', 'envoye') as $i => $statut) {
                    $at = $this->at($this->date_add($this->today, -30 * (2 - $i)));
                    $this->db->insert(psc_table('menu_propositions'), array(
                        'fichier_nom' => 'menus-fournisseur-' . ($i + 1) . '.xlsx', 'fichier_path' => null,
                        'periode_debut' => $data['semaines'][0]['semaine'], 'periode_fin' => $this->date_add($last['semaine'], 4),
                        'propositions_json' => wp_json_encode($data, JSON_UNESCAPED_UNICODE), 'statut' => $statut,
                        'supplier_email' => $supplier, 'sent_at' => $at, 'menus_remplis_at' => $statut === 'menus_remplis' ? $at : null,
                        'created_by' => $this->admin_id ?: null, 'created_at' => $at, 'updated_at' => $at,
                    ));
                    $props++;
                }
            }
        }
        foreach (array('appliquee', 'ignoree', 'a_confirmer') as $i => $statut) {
            $jour = $this->date_add($this->today, 7 * ($i - 1));
            $this->db->insert(psc_table('menu_notes'), array(
                'fichier_nom' => 'Note changement de menus ' . ($i + 1) . '.docx', 'jour_date' => $jour,
                'texte' => "• Remplacement du plat : " . $this->rng->pick(self::PLATS) . " au lieu de " . $this->rng->pick(self::PLATS),
                'changements_json' => wp_json_encode(array('detectes' => array(), 'jour_cite' => '', 'appliques' => array())),
                'statut' => $statut, 'applied_at' => $statut === 'appliquee' ? $this->now : null, 'created_by' => $this->admin_id ?: null,
                'created_at' => $this->now, 'updated_at' => $this->now,
            ));
        }
        WP_CLI::log("  $saved menus, $orders commandes, $props propositions, 3 notes");
    }

    public function seed_messages() {
        $t_msg = psc_table('messages');
        $start = $this->date_add($this->today, -540);
        $plan = array();
        for ($i = 0; $i < 50; $i++) {
            $date = $this->at($this->random_date($start, $this->date_add($this->today, -1)), 8, 18);
            $plan[] = array('statut' => 'envoye', 'date' => $date);
        }
        usort($plan, function ($a, $b) { return strcmp($a['date'], $b['date']); });
        $plan[] = array('statut' => 'programme', 'date' => null, 'prevue' => $this->at($this->date_add($this->today, 3), 8, 9));
        for ($i = 0; $i < 3; $i++) $plan[] = array('statut' => 'brouillon', 'date' => null);

        $rows = array();
        foreach ($plan as $i => $p) {
            $cat = $this->rng->pick(Psc_Messages::CATEGORIES);
            $created = $p['date'] ?? $this->now;
            $accuse = $this->rng->chance(0.2) ? 1 : 0;
            $reponses = $this->rng->chance(0.2) ? 1 : 0;
            $rows[] = array(
                sprintf('Information n° %d — %s', $i + 1, $cat), '<p>' . str_repeat('Message de la mairie aux familles du périscolaire. ', $this->rng->int(3, 12)) . '</p>',
                $cat, $p['statut'], 'all', null, wp_json_encode(array('portail' => true, 'email' => true, 'push' => false)), null,
                $i < 2 ? 1 : 0, $accuse, $reponses, $p['prevue'] ?? null, $p['date'], $this->admin_id ?: 1, $created, $created,
            );
        }
        $this->insert_rows($t_msg, array('titre' => '%s', 'corps' => '%s', 'categorie' => '%s', 'statut' => '%s', 'cible_type' => '%s',
            'cible_valeur' => '%s', 'canaux' => '%s', 'piece_jointe_id' => '%d', 'epingle' => '%d', 'accuse_requis' => '%d',
            'reponses_autorisees' => '%d', 'date_envoi_prevue' => '%s', 'date_envoi' => '%s', 'auteur_id' => '%d',
            'created_at' => '%s', 'updated_at' => '%s'), $rows);

        $dest = array();
        $envois = array();
        foreach ($this->db->get_results("SELECT id, date_envoi, accuse_requis, reponses_autorisees FROM $t_msg WHERE statut = 'envoye' ORDER BY id") as $m) {
            $this->message_ids[] = array('id' => (int) $m->id, 'reponses' => (int) $m->reponses_autorisees, 'date' => $m->date_envoi);
            $lot = 'perf-message-' . $m->id;
            foreach ($this->families as $fid => $f) {
                if ($f['created'] > $m->date_envoi) continue;
                $statut = $this->rng->weighted(array('envoye' => 96, 'echec' => 2, 'non_envoye' => 2));
                $seen = $this->rng->chance(0.7);
                $vu = $seen ? gmdate('Y-m-d H:i:s', strtotime($m->date_envoi) + $this->rng->int(600, 5 * DAY_IN_SECONDS)) : null;
                $dest[] = array((int) $m->id, $fid, $statut, $statut === 'echec' ? 'Échec wp_mail' : null, $vu,
                    $seen ? $this->rng->pick(array('portail', 'portail', 'email')) : null,
                    ($seen && $m->accuse_requis && $this->rng->chance(0.6)) ? $vu : null, md5('psc-perf|' . $this->seed . '|' . $m->id . '|' . $fid));
                if ($statut !== 'non_envoye') {
                    $at = gmdate('Y-m-d H:i:s', strtotime($m->date_envoi) + $this->rng->int(5, 600));
                    $envois[] = array('message', (int) $m->id, $lot, $fid, "message:{$m->id}:$lot:$fid", $statut === 'envoye' ? 'accepte' : 'echec',
                        $statut === 'envoye' ? 1 : 3, $statut === 'echec' ? 'Échec wp_mail' : null, $statut === 'envoye' ? $at : null, $m->date_envoi, $at);
                }
            }
        }
        $this->in_transaction(function () use ($dest, $envois) {
            $this->insert_rows(psc_table('message_destinataires'), array('message_id' => '%d', 'family_id' => '%d', 'email_statut' => '%s',
                'email_erreur' => '%s', 'vu_le' => '%s', 'vu_canal' => '%s', 'accuse_le' => '%s', 'token' => '%s'), $dest);
            $this->insert_rows(psc_table('envois'), array('objet_type' => '%s', 'objet_id' => '%d', 'lot' => '%s', 'famille_id' => '%d',
                'cle' => '%s', 'statut' => '%s', 'tentatives' => '%d', 'erreur' => '%s', 'accepte_at' => '%s', 'created_at' => '%s',
                'updated_at' => '%s'), $envois);
        });
        WP_CLI::log(sprintf('  %d diffusions, %d destinataires, %d envois', count($rows), count($dest), count($envois)));
    }

    public function seed_conversations() {
        $t_conv = psc_table('conversations');
        $t_cm = psc_table('conversation_messages');
        $family_ids = array_keys($this->families);
        $children_of = array();
        foreach ($this->children as $cid => $c) $children_of[$c['parent']][] = $cid;
        $replyable = array_values(array_filter($this->message_ids, function ($m) { return $m['reponses'] === 1; }));
        $sujets = array('Absence de mon enfant', 'Question sur la facture', 'Changement de planning', 'Personne autorisée', 'Allergie', 'Inscription à la cantine', 'Garderie du soir');

        $convs = array();
        $used = array();
        for ($i = 0; $i < 180; $i++) {
            $fid = $this->rng->pick($family_ids);
            $msg = null;
            if ($replyable && $this->rng->chance(0.2)) {
                $m = $this->rng->pick($replyable);
                if (!isset($used[$fid . '|' . $m['id']])) { $msg = $m; $used[$fid . '|' . $m['id']] = true; }
            }
            $start = $msg ? gmdate('Y-m-d H:i:s', strtotime($msg['date']) + $this->rng->int(3600, 3 * DAY_IN_SECONDS))
                : $this->at($this->random_date($this->date_add($this->today, -365), $this->today), 8, 21);
            $side = $msg ? 'famille' : ($this->rng->chance(0.85) ? 'famille' : 'mairie');
            $n = $this->rng->int(2, 6);
            $messages = array();
            $t = strtotime($start);
            for ($k = 0; $k < $n; $k++) {
                $author = ($k % 2 === 0) ? $side : ($side === 'famille' ? 'mairie' : 'famille');
                $messages[] = array($author, gmdate('Y-m-d H:i:s', $t));
                $t += $this->rng->int(1800, 2 * DAY_IN_SECONDS);
            }
            $last = end($messages);
            $closed = $this->rng->chance(0.65) && $last[1] < $this->date_add($this->today, -3);
            $kids = $children_of[$fid] ?? array();
            $convs[] = array(
                'row' => array($fid, $msg ? $msg['id'] : null, $this->rng->pick($sujets), $msg ? null : $this->rng->pick(Psc_Conversations::OBJETS),
                    ($kids && $this->rng->chance(0.3)) ? $this->rng->pick($kids) : null, $closed ? 'close' : 'ouverte', $side, $last[1], $last[0],
                    0, 0, null, null, $closed ? $last[1] : null, $closed ? ($this->admin_id ?: null) : null, $start, $last[1]),
                'messages' => $messages,
                'unread' => !$closed && $last[0] === 'famille' && $this->rng->chance(0.5),
            );
        }
        $this->insert_rows($t_conv, array('family_id' => '%d', 'message_id' => '%d', 'sujet' => '%s', 'objet' => '%s', 'enfant_id' => '%d',
            'statut' => '%s', 'initiee_par' => '%s', 'dernier_message_at' => '%s', 'dernier_auteur' => '%s', 'famille_dernier_lu_id' => '%d',
            'mairie_dernier_lu_id' => '%d', 'famille_notifie_le' => '%s', 'mairie_notifie_le' => '%s', 'close_le' => '%s', 'close_par' => '%d',
            'created_at' => '%s', 'updated_at' => '%s'), array_column($convs, 'row'));

        $ids = array_map('intval', $this->db->get_col("SELECT id FROM $t_conv ORDER BY id"));
        $rows = array();
        $unread = array();
        foreach ($convs as $i => $c) {
            if (!isset($ids[$i])) break;
            if ($c['unread']) $unread[] = $ids[$i];
            foreach ($c['messages'] as $m) {
                $rows[] = array($ids[$i], $m[0], $m[0] === 'mairie' ? ($this->admin_id ?: null) : null,
                    str_repeat('Bonjour, ' . ($m[0] === 'mairie' ? 'la mairie vous répond. ' : 'je vous écris au sujet de mon enfant. '), $this->rng->int(1, 4)), $m[1]);
            }
        }
        $this->insert_rows($t_cm, array('conversation_id' => '%d', 'auteur_type' => '%s', 'auteur_user_id' => '%d', 'corps' => '%s', 'created_at' => '%s'), $rows);
        $this->db->query("UPDATE $t_conv c JOIN (SELECT conversation_id, MAX(id) AS m FROM $t_cm GROUP BY conversation_id) x ON x.conversation_id = c.id
            SET c.famille_dernier_lu_id = x.m, c.mairie_dernier_lu_id = x.m");
        if ($unread) {
            $this->db->query("UPDATE $t_conv SET mairie_dernier_lu_id = 0 WHERE id IN (" . implode(',', $unread) . ')');
        }
        WP_CLI::log(sprintf('  %d échanges, %d messages, %d non lus par la mairie', count($ids), count($rows), count($unread)));
    }

    public function seed_requests() {
        $rows = array();
        for ($i = 1; $i <= 10; $i++) {
            $nom = $this->rng->pick(self::NOMS);
            $pending = $i <= 7;
            $created = $this->at($this->random_date($this->date_add($this->today, -20), $this->today));
            $kids = array(array('prenom' => $this->rng->pick(self::PRENOMS_ENFANTS), 'nom' => $nom,
                'date_naissance' => sprintf('%d-%02d-%02d', $this->rentree - $this->rng->int(3, 9), $this->rng->int(1, 12), $this->rng->int(1, 28)),
                'classe' => $this->rng->pick(array('PS', 'MS', 'CP', 'CE1'))));
            $rows[] = array(sprintf('demande%02d.%s@perf.invalid', $i, $this->slug($nom)), $nom, $this->rng->pick(self::PRENOMS_ADULTES),
                $this->mobile(), $this->rng->int(1, 80) . ' ' . $this->rng->pick(self::RUES), '95650', 'Montgeroult', wp_json_encode($kids),
                'Inscription pour la rentrée.', 1, $pending ? 'pending' : 'approved', $created, $pending ? null : $created);
        }
        $this->insert_rows(psc_table('requests'), array('email' => '%s', 'nom' => '%s', 'prenom' => '%s', 'telephone' => '%s', 'adresse' => '%s',
            'code_postal' => '%s', 'ville' => '%s', 'children_json' => '%s', 'message' => '%s', 'verified' => '%d', 'status' => '%s',
            'created_at' => '%s', 'decided_at' => '%s'), $rows);
    }

    public function seed_attendance() {
        // Intervenants : codes connus, exportés pour k6 et Playwright.
        $registry = array();
        foreach (array('Camille Simon', 'Sabrina Morel', 'Julien Faure', 'Karima Benali', 'Hélène Roux', 'Marc Petit') as $i => $nom) {
            $id = 'perf-int-' . ($i + 1);
            $code = sprintf('perf-code-%04d', $i + 1);
            $registry[] = array('id' => $id, 'nom' => $nom, 'code_hash' => wp_hash_password($code), 'active' => 1, 'expires_at' => '', 'created_at' => $this->now);
            $this->intervenants[] = array('id' => $id, 'nom' => $nom, 'code' => $code);
        }
        update_option('psc_sidscm_intervenants', $registry, false);

        // Six semaines de pointages, jusqu'à la veille : la journée en cours
        // reste « à pointer » pour le scénario des intervenants.
        $key = $this->active_key;
        $days = array_values(array_filter($this->school_days[$key], function ($d) {
            return $d < $this->today && $d >= $this->date_add($this->today, -42);
        }));
        $rows = array();
        foreach ($days as $d) {
            foreach ($this->enroll as $cid => $years) {
                if (!isset($years[$key]) || !$this->attends($cid, $key, $d)) continue;
                $declared = $this->declared($cid, $key, $d);
                $slots = array();
                foreach ($declared as $svc) {
                    if ($svc === 'FORF') { $slots = array_merge($slots, array('GM', 'CANT', 'GS')); continue; }
                    $slots[] = $svc === 'MSR' ? 'CANT' : $svc;
                }
                foreach (array_unique($slots) as $svc) {
                    $state = $this->rng->weighted(array('1' => 93, '0' => 5, 'null' => 2));
                    $present = $state === 'null' ? null : (int) $state;
                    $arrival = ($svc === 'GM' && $present === 1) ? sprintf('%02d:%02d:00', $this->rng->int(7, 8), $this->rng->int(0, 59)) : null;
                    $departure = ($svc === 'GS' && $present === 1) ? sprintf('%02d:%02d:00', $this->rng->int(16, 18), $this->rng->int(0, 59)) : null;
                    $hour = $svc === 'GM' ? 8 : ($svc === 'CANT' ? 12 : 18);
                    $rows[] = array($cid, $d, $svc, $present, $arrival, $departure, sprintf('%s %02d:%02d:00', $d, $hour, $this->rng->int(0, 59)));
                }
            }
        }
        $this->in_transaction(function () use ($rows) {
            $this->insert_rows(psc_table('attendance'), array('child_id' => '%d', 'jour_date' => '%s', 'service' => '%s', 'present' => '%d',
                'arrival_time' => '%s', 'departure_time' => '%s', 'pointed_at' => '%s'), $rows, true);
        });
        WP_CLI::log(sprintf('  %d intervenants, %d pointages sur %d jours', count($registry), count($rows), count($days)));
    }

    public function seed_audit() {
        $t = psc_table('audit_log');
        $existing = (int) $this->db->get_var("SELECT COUNT(*) FROM $t");
        $n = max(0, $this->audit_target - $existing);
        if ($n === 0) return;

        $codes = array();
        foreach (psc_audit_action_registry() as $entry) {
            if (!empty($entry['action'])) $codes[$entry['action']] = true;
        }
        $others = array_values(array_diff(array_keys($codes), array('planning.exception_modifiee', 'planning.rythme_modifie', 'presence.pointage', 'famille.lien_envoye')));
        $weights = array('famille.connexion' => 22, 'planning.exception_modifiee' => 30, 'planning.rythme_modifie' => 6,
            'presence.pointage' => 18, 'famille.lien_envoye' => 8, 'autre' => 16);
        $family_ids = array_keys($this->families);
        $child_of = array();
        foreach ($this->children as $cid => $c) $child_of[$c['parent']][] = $cid;
        $intervenants = $this->intervenants ?: array(array('nom' => 'Intervenant'));
        $admin_label = $this->admin_id ? (string) get_userdata($this->admin_id)->user_login : 'admin';
        $v2 = Psc_Audit::chain_v2_from() > 0;

        $columns = array('horodatage' => '%s', 'requete_id' => '%s', 'acteur_type' => '%s', 'acteur_id' => '%d', 'acteur_libelle' => '%s',
            'action' => '%s', 'categorie' => '%s', 'resultat' => '%s', 'objet_type' => '%s', 'objet_id' => '%d', 'famille_id' => '%d',
            'enfant_id' => '%d', 'resume' => '%s', 'details' => '%s', 'ip' => '%s', 'canal' => '%s', 'empreinte' => '%s', 'empreinte_contenu' => '%s');

        $locked = (string) $this->db->get_var("SELECT GET_LOCK('psc_audit_chain', 30)") === '1';
        if (!$locked) WP_CLI::error('Verrou du journal d\'audit indisponible.');
        try {
            $prev = (string) $this->db->get_var($this->db->prepare("SELECT option_value FROM {$this->db->options} WHERE option_name = %s", 'psc_audit_last_hash'));
            $from = strtotime($this->date_add($this->today, -548) . ' 06:00:00 UTC');
            $span = max(1, time() - 3600 - $from);
            $step = $span / $n;
            $batch = array();
            for ($i = 0; $i < $n; $i++) {
                $ts = gmdate('Y-m-d H:i:s', (int) ($from + $i * $step + $this->rng->int(0, (int) max(0, $step - 1))));
                $kind = $this->rng->weighted($weights);
                $fid = $this->rng->pick($family_ids);
                $cid = !empty($child_of[$fid]) ? $this->rng->pick($child_of[$fid]) : null;
                $ip = '10.' . $this->rng->int(0, 255) . '.' . $this->rng->int(0, 255) . '.' . $this->rng->int(1, 254);
                $details = null;
                switch ($kind) {
                    case 'famille.connexion':
                        $a = array('famille', $fid, sprintf('Famille #%d (titulaire)', $fid), 'famille', $fid, $fid, null, sprintf('Connexion : Famille #%d (titulaire).', $fid), 'portail');
                        break;
                    case 'planning.exception_modifiee':
                        $details = wp_json_encode(array('meta' => array('jours' => 1, 'service' => $this->rng->pick(array('GM', 'CANT', 'GS')), 'date' => substr($ts, 0, 10), 'statut' => $this->rng->pick(array('added', 'removed')))));
                        $a = array('famille', $fid, sprintf('Famille #%d (titulaire)', $fid), 'planning', $cid, $fid, $cid, psc_audit_default_resume($kind), 'ajax');
                        break;
                    case 'planning.rythme_modifie':
                        $details = wp_json_encode(array('meta' => array('weekday' => $this->rng->pick(array(1, 2, 4, 5)), 'service' => $this->rng->pick(array('GM', 'CANT', 'GS')), 'statut' => 'added')));
                        $a = array('famille', $fid, sprintf('Famille #%d (titulaire)', $fid), 'planning', $cid, $fid, $cid, psc_audit_default_resume($kind), 'ajax');
                        break;
                    case 'presence.pointage':
                        $int = $this->rng->pick($intervenants);
                        $details = wp_json_encode(array('meta' => array('date' => substr($ts, 0, 10), 'service' => $this->rng->pick(array('GM', 'CANT', 'GS')), 'state' => 'present')));
                        $a = array('intervenant', null, $int['nom'], 'presence', $cid, null, $cid, psc_audit_default_resume($kind), 'ajax');
                        break;
                    case 'famille.lien_envoye':
                        $a = array('public', null, 'Public', 'famille', $fid, $fid, null, sprintf('Lien de connexion envoyé au titulaire de la famille #%d.', $fid), 'portail');
                        break;
                    default:
                        $kind = $others ? $this->rng->pick($others) : 'famille.connexion';
                        $a = array('agent', $this->admin_id ?: null, $admin_label, strtok($kind, '.'), $this->rng->int(1, 5000), $this->rng->chance(0.5) ? $fid : null, null, psc_audit_default_resume($kind), 'admin');
                        $ip = '192.168.1.' . $this->rng->int(10, 30);
                }
                list($actor_type, $actor_id, $actor_label, $objet_type, $objet_id, $famille_id, $enfant_id, $resume, $canal) = $a;
                $resume = psc_audit_truncate_resume($resume);
                if ($v2) {
                    $contenu = psc_audit_content_hash($ts, $kind, $actor_type, $actor_id, $objet_type, $objet_id, $resume);
                    $hash = psc_audit_chain_hash($prev, $contenu);
                } else {
                    $contenu = null;
                    $hash = psc_audit_compute_hash($prev, $ts, $kind, $actor_type, $actor_id, $objet_type, $objet_id, $resume);
                }
                $prev = $hash;
                $batch[] = array($ts, $this->rng->hex(12) . substr($canal, 0, 1), $actor_type, $actor_id, $actor_label, $kind,
                    psc_audit_categorie_for_action($kind), 'succes', $objet_type, $objet_id, $famille_id, $enfant_id, $resume, $details,
                    $ip, $canal, $hash, $contenu);
                if (count($batch) >= 2000) {
                    $rows = $batch;
                    $this->in_transaction(function () use ($t, $columns, $rows) { $this->insert_rows($t, $columns, $rows, false, 2000); });
                    $batch = array();
                    if (($i + 1) % 50000 === 0) WP_CLI::log('  ' . ($i + 1) . ' lignes');
                }
            }
            if ($batch) {
                $rows = $batch;
                $this->in_transaction(function () use ($t, $columns, $rows) { $this->insert_rows($t, $columns, $rows, false, 2000); });
            }
            update_option('psc_audit_last_hash', $prev, false);
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('psc_audit_chain')");
        }
        $report = Psc_Audit::verify_chain_report(2000);
        WP_CLI::log("  $n lignes ajoutées (chaînage " . ($v2 ? 'v2' : 'v1') . ') ; vérification des 2000 dernières : ' . wp_json_encode($report));
    }

    /**
     * Liens de connexion (jeton dérivé de la graine, stocké haché comme
     * Psc_Parents::send_login_link()) des foyers actifs qui ont au moins un
     * enfant au planning ouvert, puis export JSON pour k6 et Playwright.
     */
    public function export() {
        $t_par = psc_table('parents');
        $t_ch = psc_table('children');
        $t_cy = psc_table('child_school_years');
        $year_id = (int) $this->years[$this->active_key]['id'];
        $expires = gmdate('Y-m-d H:i:s', time() + $this->token_hours * HOUR_IN_SECONDS);

        $rows = $this->db->get_results($this->db->prepare(
            "SELECT p.id AS pid, c.id AS cid, c.prenom FROM $t_par p
             JOIN $t_ch c ON c.parent_id = p.id
             JOIN $t_cy cy ON cy.child_id = c.id AND cy.school_year_id = %d AND cy.statut = 'inscrit' AND cy.assurance_file_path IS NOT NULL
             WHERE p.active = 1 ORDER BY p.id, c.id",
            $year_id
        ));
        $families = array();
        foreach ($rows as $r) {
            $pid = (int) $r->pid;
            if (!isset($families[$pid])) {
                $token = '1' . hash('sha256', 'psc-perf|' . $this->seed . '|' . $pid);
                $families[$pid] = array('id' => $pid, 'token' => $token, 'children' => array());
            }
            $families[$pid]['children'][] = array('id' => (int) $r->cid, 'prenom' => $r->prenom);
        }
        foreach ($families as $pid => $f) {
            $this->db->update($t_par, array('token_hash' => psc_hash_token($f['token']), 'token_expires' => $expires), array('id' => $pid));
        }
        $list = array_values($families);
        // Ordre stable mais mélangé : les premiers utilisateurs virtuels ne
        // sont pas tous des foyers à un enfant.
        $list = (new Psc_Perf_Rng($this->seed + 7))->sample($list, count($list));

        $front = null;
        foreach ($list as $f) {
            if (count($f['children']) >= 2) { $front = $f; break; }
        }
        $months = array();
        foreach (Psc_School_Year::months($this->active_key) as $m) $months[] = $m['key'];
        $invoice_months = $this->db->get_col('SELECT DISTINCT mois FROM ' . psc_table('invoices') . ' ORDER BY mois');
        $registry = $this->intervenants;
        if (!$registry) {
            foreach (Psc_Sidscm::intervenants() as $i => $row) {
                $registry[] = array('id' => (string) $row['id'], 'nom' => (string) $row['nom'], 'code' => sprintf('perf-code-%04d', $i + 1));
            }
        }

        $meta = array(
            'generated_at'   => gmdate('c'),
            'graine'         => $this->seed,
            'today'          => $this->today,
            'base_url'       => home_url('/'),
            'form_page_url'  => Psc_Mailer::form_page_url(),
            'sidscm_url'     => Psc_Sidscm::page_url(),
            'admin'          => array('login' => 'admin', 'password' => 'admin'),
            'year_key'       => $this->active_key,
            'months'         => $months,
            'current_month'  => substr($this->today, 0, 7),
            'invoice_months' => $invoice_months,
            'token_expires'  => $expires . ' UTC',
            'families'       => count($list),
            'front_family'   => $front ?: ($list ? $list[0] : null),
            'intervenants'   => $registry,
            'planning_tab'   => in_array('cantine2', psc_planning_variants(), true) ? 'cantine2' : 'cantine',
        );

        if (!wp_mkdir_p($this->out_dir)) WP_CLI::error("Dossier d'export impossible à créer : {$this->out_dir}");
        file_put_contents($this->out_dir . '/families.json', wp_json_encode($list)); // phpcs:ignore
        file_put_contents($this->out_dir . '/perf-seed.json', wp_json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); // phpcs:ignore
        WP_CLI::log(sprintf('  %d foyers exportés (liens valables jusqu\'au %s UTC) → %s', count($list), $expires, $this->out_dir));
    }

    private function finish($t0) {
        wp_cache_flush();
        $tables = array('parents', 'children', 'child_school_years', 'school_years', 'holidays', 'school_calendar', 'service_closures',
            'pattern', 'exception', 'sans_repas', 'tarifs', 'invoices', 'invoice_versions', 'menus', 'menu_propositions', 'menu_notes',
            'supplier_orders', 'messages', 'message_destinataires', 'envois', 'conversations', 'conversation_messages', 'requests',
            'pickup_persons', 'pickup_history', 'attendance', 'audit_log');
        $counts = array();
        WP_CLI::log('');
        WP_CLI::log('Volumes :');
        foreach ($tables as $t) {
            $counts[$t] = (int) $this->db->get_var('SELECT COUNT(*) FROM ' . psc_table($t));
            WP_CLI::log(sprintf('  %-24s %8d', $t, $counts[$t]));
        }
        $total = round(microtime(true) - $t0, 1);
        WP_CLI::log(sprintf('Durée totale : %.1f s', $total));
        WP_CLI::log(wp_json_encode(array('volumes' => $counts, 'durees_s' => $this->timings, 'total_s' => $total, 'export' => $this->out_dir)));
        WP_CLI::success('Peuplement de performance prêt.');
    }
}

/** Date de Pâques sans l'extension calendar (absente de l'image WordPress). */
function psc_perf_easter_ts($year) {
    $a = $year % 19;
    $b = intdiv($year, 100);
    $c = $year % 100;
    $d = intdiv($b, 4);
    $e = $b % 4;
    $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31);
    $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    return gmmktime(12, 0, 0, $month, $day, $year);
}

WP_CLI::add_command('seed-perf', function ($args, $assoc_args) {
    (new Psc_Perf_Seed($assoc_args))->run();
});
