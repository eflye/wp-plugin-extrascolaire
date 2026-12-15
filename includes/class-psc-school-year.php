<?php
if (!defined('ABSPATH')) exit;

/**
 * Calendrier de l'année scolaire et calcul des jours d'école.
 *
 * L'unité du portail est l'ANNÉE scolaire. L'année est une seule ligne
 * de psc_school_years, qui porte
 * à la fois le dossier (statut) et le calendrier. Cette classe est la
 * seule à lire et écrire cette ligne (ANN-17) ; Psc_School_Years ne garde
 * que les inscriptions enfant × année et le passage d'année. Colonnes :
 *  - year_key         '2026-2027' (clé unique, format rentrée-année)
 *  - date_debut/fin   exposées ici sous les noms date_start / date_end
 *  - vacation_ranges  JSON [[start, end], …] — vacances de la mairie
 *  - lock_hours       délai de prévenance (48 h par défaut)
 *
 * psc_holidays porte les jours fériés à exclure, année par année
 * (pré-rempli avec les fériés métropole, complété à la main pour les ponts).
 *
 * Les jours d'école sont CALCULÉS, jamais stockés : jours de semaine
 * 1, 2, 4, 5 (pas de mercredi) compris dans les dates d'une année,
 * moins vacances et fériés, moins les
 * fermetures manuelles posées par la mairie (table school_calendar,
 * source 'manual'), une réouverture manuelle rendant le jour aux vacances.
 * Tous les domaines lisent cette règle (cf. psc_is_school_day()).
 *
 * Deux règles de sélection, et deux seulement :
 *  - l'année administrative (dossier, classes, enfants inscrits) est celle
 *    au statut 'active' (administrative()) ;
 *  - l'année d'une date (planning, facturation) est celle dont les dates la
 *    couvrent (for_date(), sans repli), sinon l'année « courante » du
 *    planning (year_key_for_date(), id_for_date()). Celle-ci (active()
 *    ci-dessous) est celle qui couvre aujourd'hui, sinon la plus récente :
 *    en juillet, une famille déclare déjà le rythme de la rentrée.
 *
 * La rentrée d'une date suit une seule règle, rentree_year() : août
 * appartient à l'année qui commence (COH-11).
 */
class Psc_School_Year {

    /** Cache par requête : état d'un jour, plages de vacances, fériés. */
    private static $day_cache = array();
    private static $holiday_cache = array();

    /**
     * Cache par requête des LECTURES de configuration. La résolution du
     * planning interroge la clé d'année (donc la configuration) pour CHAQUE
     * (enfant × date × prestation) : sans ce cache, un simple clic dans la
     * grille lançait plusieurs centaines de requêtes identiques — la table
     * compte une à trois lignes, tout tient en mémoire.
     */
    private static $all_cache = null;
    private static $vacation_decoded = array();
    private static $school_days_month_cache = array();

    /**
     * Toutes les années, de la plus récente à la plus ancienne. Seule
     * lecture de la table (ANN-17) : les autres lectures de la ligne d'année
     * s'y résolvent. Le cache est vidé à toute écriture sur la table, même
     * en SQL direct (Psc_School_Years::on_table_write()).
     */
    public static function all() {
        if (self::$all_cache === null) {
            global $wpdb;
            self::watch();
            $rows = $wpdb->get_results(
                'SELECT *, date_debut AS date_start, date_fin AS date_end FROM ' . psc_table('school_years') . ' ORDER BY date_debut DESC'
            );
            self::$all_cache = is_array($rows) ? $rows : array();
        }
        return self::$all_cache;
    }

    /** Branche l'invalidation du cache sur les écritures de la table (une fois). */
    private static function watch() {
        static $done = false;
        if ($done) return;
        $done = true;
        Psc_School_Years::on_table_write(array(psc_table('school_years')), array(__CLASS__, 'flush_cache'));
    }

    public static function get($year_key) {
        $year_key = self::sanitize_key($year_key);
        if ($year_key === '') return null;
        foreach (self::all() as $row) {
            if ($row->year_key === $year_key) return $row;
        }
        return null;
    }

    public static function get_by_id($id) {
        $id = absint($id);
        if (!$id) return null;
        foreach (self::all() as $row) {
            if ((int) $row->id === $id) return $row;
        }
        return null;
    }

    /**
     * Année administrative : celle au statut 'active' (dossier, classes,
     * enfants inscrits, assurances), ou null (installation neuve). Une seule
     * à la fois (activate()) ; la plus récemment créée l'emporterait sinon.
     */
    public static function administrative() {
        $found = null;
        foreach (self::all() as $row) {
            if ($row->statut === 'active' && (!$found || (int) $row->id > (int) $found->id)) $found = $row;
        }
        return $found;
    }

    /** Identifiant de l'année administrative, 0 sans année active. */
    public static function administrative_id() {
        $row = self::administrative();
        return $row ? (int) $row->id : 0;
    }

    /**
     * Configuration de l'année courante : celle qui couvre aujourd'hui,
     * sinon la plus récente (été compris — une famille qui déclare son
     * rythme en juillet pour la rentrée doit retomber sur la bonne année).
     * Résolue depuis le cache all() : même sémantique que les requêtes
     * d'origine (couvrante d'abord, sinon la plus récente par date_start).
     */
    public static function active() {
        $today = current_time('Y-m-d');
        $rows = self::all();
        foreach ($rows as $row) {
            if ($row->date_start <= $today && $row->date_end >= $today) return $row;
        }
        return $rows ? $rows[0] : null;
    }

    /**
     * Année dont les dates couvrent la date (date_start <= date <=
     * date_end), ou null : aucun repli implicite, chaque appelant choisit le
     * sien (année courante du planning, année administrative).
     */
    public static function for_date($date) {
        $date = psc_valid_date($date);
        if (!$date) return null;
        foreach (self::all() as $row) {
            if ($row->date_start <= $date && $row->date_end >= $date) return $row;
        }
        return null;
    }

    /**
     * Identifiant de l'année couvrant une date (planning, facturation),
     * sinon de l'année courante du planning (active()) ; 0 sans aucune
     * année enregistrée.
     */
    public static function id_for_date($date) {
        $row = self::for_date($date) ?: self::active();
        return $row ? (int) $row->id : 0;
    }

    /**
     * Clé d'année d'une date : l'année couvrante, sinon l'année courante du
     * planning (active()), sinon — aucune année enregistrée — la clé de sa
     * rentrée (une date de mars 2027 → '2026-2027').
     */
    public static function year_key_for_date($date) {
        $row = self::for_date($date) ?: self::active();
        return $row ? $row->year_key : self::key_for_start($date);
    }

    /**
     * Clé d'une année d'après sa date de début : '2026-2027' pour une
     * rentrée entre août 2026 et juillet 2027 (rentree_year()), '' pour une
     * date invalide.
     */
    public static function key_for_start($date_debut) {
        $y = self::rentree_year($date_debut);
        return $y ? $y . '-' . ($y + 1) : '';
    }

    /** Normalise une clé d'année ('2026-2027') ou retourne ''. */
    public static function sanitize_key($key) {
        $key = trim((string) $key);
        return preg_match('/^\d{4}-\d{4}$/', $key) ? $key : '';
    }

    /** Clé d'année courante (année de rentrée du jour), sans requête. */
    public static function current_key() {
        return self::key_for_start(current_time('Y-m-d'));
    }

    /**
     * Année de rentrée d'une date Y-m-d : 2026 du 1er août 2026 au 31
     * juillet 2027, 0 pour une date invalide. Seule règle de rattachement
     * d'une date à une rentrée (COH-11) : clé d'année (key_for_start()),
     * année courante (psc_rentree_year()) et dossiers datés la lisent. Août
     * appartient à l'année qui commence : les années se préparent l'été et
     * une rentrée peut tomber fin août.
     */
    public static function rentree_year($date) {
        $d = psc_valid_date($date);
        if (!$d) return 0;
        $y = (int) substr($d, 0, 4);
        return (int) substr($d, 5, 2) < 8 ? $y - 1 : $y;
    }

    /**
     * Plages de vacances configurées [[start, end], …]. Si la mairie n'a
     * rien configuré (JSON vide), on retombe sur le calendrier scolaire
     * importé (iCal officiel zone C + corrections), pour qu'un site qui
     * n'a pas encore resaisi ses vacances continue de fermer les bons jours.
     */
    public static function vacation_ranges($year_key = null) {
        $row = $year_key !== null ? self::get($year_key) : self::active();
        if (!$row) return array();

        // Décodage une seule fois par année et par requête : is_vacation()
        // est appelé pour chaque date de chaque résolution.
        if (isset(self::$vacation_decoded[$row->year_key])) {
            return self::$vacation_decoded[$row->year_key];
        }

        $raw = trim((string) $row->vacation_ranges);
        $ranges = array();
        if ($raw !== '' && $raw !== '[]' && $raw !== 'null') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $r) {
                    if (!is_array($r) || count($r) < 2) continue;
                    $start = psc_valid_date($r[0]);
                    $end   = psc_valid_date($r[1]);
                    if ($start && $end && strtotime($end) >= strtotime($start)) {
                        $ranges[] = array($start, $end);
                    }
                }
            }
        }

        self::$vacation_decoded[$row->year_key] = $ranges;
        return $ranges;
    }

    /** Un jour est-il en vacances (plages configurées, sinon calendrier importé) ? */
    public static function is_vacation($date) {
        $ranges = self::vacation_ranges(self::year_key_for_date($date));
        if ($ranges) {
            foreach ($ranges as list($start, $end)) {
                if ($date >= $start && $date <= $end) return true;
            }
            return false;
        }
        // Repli : calendrier scolaire importé (iCal + corrections mairie).
        return Psc_School_Calendar::is_closed($date);
    }

    /** Jours fériés à exclure pour l'année couvrant la date (table psc_holidays). */
    public static function holidays($year_key) {
        $year_key = self::sanitize_key($year_key);
        if ($year_key === '') return array();
        if (isset(self::$holiday_cache[$year_key])) return self::$holiday_cache[$year_key];

        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT jour_date FROM ' . psc_table('holidays') . ' WHERE year_key = %s ORDER BY jour_date',
            $year_key
        ));
        $dates = $rows ? wp_list_pluck($rows, 'jour_date') : array();
        self::$holiday_cache[$year_key] = $dates;
        return $dates;
    }

    /** Jours fériés avec libellé (pour l'écran mairie) : [date => label|null]. */
    public static function holidays_with_labels($year_key) {
        $year_key = self::sanitize_key($year_key);
        if ($year_key === '') return array();

        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT jour_date, label FROM ' . psc_table('holidays') . ' WHERE year_key = %s ORDER BY jour_date',
            $year_key
        ));
        $out = array();
        if ($rows) {
            foreach ($rows as $r) $out[$r->jour_date] = $r->label;
        }
        return $out;
    }

    /** Un jour est-il férié ? Repli sur les fériés métropole calculés si l'année n'a aucun férié enregistré. */
    public static function is_holiday($date) {
        $year_key = self::year_key_for_date($date);
        $holidays = self::holidays($year_key);
        if (empty($holidays)) {
            return psc_is_holiday($date);
        }
        return in_array($date, $holidays, true);
    }

    /** Une année enregistrée couvre-t-elle la date (date_start <= date <= date_end) ? */
    public static function covers($date) {
        foreach (self::all() as $row) {
            if ($row->date_start <= $date && $row->date_end >= $date) return true;
        }
        return false;
    }

    /**
     * État d'un jour : 'out_of_term' (aucune année ne couvre la date)
     * | 'weekend' | 'wednesday' | 'closed' (fermeture manuelle)
     * | 'vacation' | 'holiday' | 'school'.
     *
     * Une date hors de toute année n'est jamais un jour d'école, même si
     * for_date() la rattache à une année pour en lire le rythme : sans ce
     * contrôle, juillet et août devenaient déclarés et facturés dès que
     * des plages de vacances étaient saisies. La fermeture manuelle est
     * testée avant les vacances : sans plages, is_vacation() lit le
     * calendrier importé, qui contient aussi les fermetures manuelles.
     * Une réouverture manuelle l'emporte sur les vacances, importées ou
     * saisies en plages (règle métier 7), pas sur un férié de l'année.
     *
     * Seule définition du jour ouvert : planning, facturation, menus,
     * commande fournisseur et pointage y passent (psc_is_school_day()).
     */
    public static function day_status($date) {
        $date = psc_valid_date($date);
        if (!$date) return 'closed';
        if (isset(self::$day_cache[$date])) return self::$day_cache[$date];

        $dow = (int) date('N', strtotime($date)); // 1 (lundi) .. 7 (dimanche)
        $status = 'school';
        if (!self::covers($date)) {
            $status = 'out_of_term';
        } elseif ($dow >= 6) {
            $status = 'weekend';
        } elseif ($dow === 3) {
            $status = 'wednesday';
        } elseif (Psc_School_Calendar::is_manually_closed($date)) {
            $status = 'closed';
        } elseif (!Psc_School_Calendar::is_manually_opened($date) && self::is_vacation($date)) {
            $status = 'vacation';
        } elseif (self::is_holiday($date)) {
            $status = 'holiday';
        }

        self::$day_cache[$date] = $status;
        return $status;
    }

    /**
     * Un jour fermé peut-il être réouvert par une correction du calendrier
     * (Psc_School_Calendar::open_day()) ? Oui pour une fermeture manuelle
     * et pour des vacances (importées ou saisies en plages) ; non pour un
     * week-end, un mercredi, un jour hors année ou un férié de l'année,
     * qui se corrige dans la liste des fériés.
     * Un jour d'école peut toujours recevoir une correction (il est alors
     * protégé d'un import ultérieur).
     */
    public static function is_reopenable($date) {
        return in_array(self::day_status($date), array('school', 'closed', 'vacation'), true);
    }

    public static function is_school_day($date) {
        return self::day_status($date) === 'school';
    }

    /** Jours d'école d'une plage inclusive, triés. */
    public static function school_days($date_start, $date_end) {
        $date_start = psc_valid_date($date_start);
        $date_end   = psc_valid_date($date_end);
        if (!$date_start || !$date_end || strtotime($date_end) < strtotime($date_start)) return array();

        // Liste d'abord, PRÉCHARGE ensuite (fermetures importées/manuelles en
        // 2 requêtes pour toute la plage), puis filtre : sans préchargement,
        // chaque date interrogeait le calendrier deux fois — des centaines
        // de requêtes par résolution (frise, récapitulatifs, clics).
        $all = array();
        $cursor = new DateTime($date_start);
        $end = new DateTime($date_end);
        $guard = 0;
        while ($cursor <= $end && $guard++ < psc_max_school_days()) {
            $all[] = $cursor->format('Y-m-d');
            $cursor->modify('+1 day');
        }
        Psc_School_Calendar::preload_closed($all);
        Psc_School_Calendar::preload_manual_closed($all);

        return array_values(array_filter($all, array(__CLASS__, 'is_school_day')));
    }

    /**
     * Précharge les fermetures (importées et manuelles) de tous les jours
     * d'une liste de mois (YYYY-MM) en deux requêtes : le récapitulatif
     * annuel lit ensuite ses onze mois sans requête, au lieu de deux par
     * mois. Sans effet sur le résultat, seulement sur les caches de requête.
     */
    public static function preload_months(array $month_keys) {
        $keys = array_values(array_filter($month_keys, 'psc_valid_month'));
        if (!$keys) return;
        sort($keys);
        $cursor = new DateTime($keys[0] . '-01');
        $end = new DateTime(gmdate('Y-m-t', strtotime(end($keys) . '-01')));
        $all = array();
        $guard = 0;
        while ($cursor <= $end && $guard++ < 24 * 31) {
            $all[] = $cursor->format('Y-m-d');
            $cursor->modify('+1 day');
        }
        Psc_School_Calendar::preload_closed($all);
        Psc_School_Calendar::preload_manual_closed($all);
    }

    /** Jours d'école d'un mois (YYYY-MM), triés — une seule résolution par mois et par requête (frise, récapitulatifs). */
    public static function school_days_in_month($ym) {
        if (!psc_valid_month($ym)) return array();
        if (isset(self::$school_days_month_cache[$ym])) return self::$school_days_month_cache[$ym];
        $start = $ym . '-01';
        $end = gmdate('Y-m-t', strtotime($start));
        $days = self::school_days($start, $end);
        self::$school_days_month_cache[$ym] = $days;
        return $days;
    }

    /**
     * Mois de l'année scolaire (configurée ou active), du plus ancien au
     * plus récent : [['key' => '2026-09', 'label' => 'Septembre 2026'], …].
     * La frise de Planning - 2 et la navigation mois par mois s'appuient
     * sur cette liste — onze boutons de septembre à juillet.
     */
    public static function months($year_key = null) {
        $row = $year_key !== null ? self::get($year_key) : self::active();
        if (!$row) return array();

        $months = array();
        $cursor = new DateTime($row->date_start);
        $end = new DateTime($row->date_end);
        $guard = 0;
        while ($cursor <= $end && $guard++ < 24) {
            $key = $cursor->format('Y-m');
            $months[] = array(
                'key'   => $key,
                'label' => date_i18n('F Y', $cursor->getTimestamp()),
                'short' => date_i18n('M', $cursor->getTimestamp()),
            );
            $cursor->modify('first day of next month');
        }
        return $months;
    }

    /**
     * Mois affiché par défaut ('Y-m') : le mois courant s'il appartient à
     * l'année (configurée ou active), sinon son premier mois (été), sinon ''.
     */
    public static function default_month($year_key = null) {
        $keys  = wp_list_pluck(self::months($year_key), 'key');
        $today = current_time('Y-m');
        return in_array($today, $keys, true) ? $today : (string) reset($keys);
    }

    /**
     * Délai de modification d'une année (heures, 0 à 720) — l'année active
     * par défaut —, repli sur l'option psc_lock_hours (48 h) quand l'année
     * n'en porte pas. Seule lecture du réglage : psc_lock_hours() s'y fie.
     */
    public static function lock_hours($year_key = null) {
        $row = $year_key !== null ? self::get($year_key) : self::active();
        if ($row && $row->lock_hours !== null && (int) $row->lock_hours >= 0) {
            return min(720, (int) $row->lock_hours);
        }
        $h = (int) get_option('psc_lock_hours', 48);
        return max(0, min(720, $h));
    }

    /** Écrit le délai de modification d'une année existante (borné à 0-720 h). */
    public static function set_lock_hours($year_key, $hours) {
        global $wpdb;
        $year_key = self::sanitize_key($year_key);
        if ($year_key === '') return false;
        $written = $wpdb->update(psc_table('school_years'),
            array('lock_hours' => max(0, min(720, (int) $hours)), 'updated_at' => current_time('mysql')),
            array('year_key' => $year_key),
            array('%d', '%s'), array('%s')
        );
        self::flush_cache();
        return $written !== false;
    }

    public static function flush_cache() {
        self::$day_cache = array();
        self::$vacation_decoded = array();
        self::$holiday_cache = array();
        self::$all_cache = null;
        self::$school_days_month_cache = array();
    }

    /**
     * Bornes d'une année : dates valides, fin après début. Seule validation
     * des dates d'une année (save(), create(), update()).
     *
     * @return array{0: string, 1: string}|WP_Error [début, fin] normalisés.
     */
    protected static function checked_dates($date_start, $date_end) {
        $date_start = psc_valid_date($date_start);
        $date_end   = psc_valid_date($date_end);
        if (!$date_start || !$date_end) {
            return new WP_Error('invalid', __('Dates invalides.', 'periscolaire-registration'));
        }
        if (strtotime($date_end) < strtotime($date_start)) {
            return new WP_Error('order_dates', __('La date de fin doit être après la date de début.', 'periscolaire-registration'));
        }
        return array($date_start, $date_end);
    }

    /**
     * Valide des bornes d'année et en déduit la clé. Une clé déjà prise par
     * une autre année est refusée : une année par rentrée.
     *
     * @return string|WP_Error La clé.
     */
    protected static function checked_key($date_debut, $date_fin, $except_id = 0) {
        $dates = self::checked_dates($date_debut, $date_fin);
        if (is_wp_error($dates)) return $dates;
        $key = self::key_for_start($dates[0]);
        $other = self::get($key);
        if ($other && (int) $other->id !== (int) $except_id) {
            return new WP_Error('year_exists', sprintf(
                /* translators: %s: clé d'année, ex. 2026-2027 */
                __('L’année %s existe déjà : une seule année par rentrée.', 'periscolaire-registration'),
                $key
            ));
        }
        return $key;
    }

    /** @return int|WP_Error Identifiant de l'année créée (en préparation). */
    public static function create($date_debut, $date_fin) {
        global $wpdb;
        $key = self::checked_key($date_debut, $date_fin);
        if (is_wp_error($key)) return $key;

        $now = current_time('mysql');
        $inserted = $wpdb->insert(psc_table('school_years'), array(
            'year_key'   => $key,
            'date_debut' => psc_valid_date($date_debut),
            'date_fin'   => psc_valid_date($date_fin),
            'statut'     => 'preparation',
            // Délai en vigueur (année active, sinon réglage général) : une
            // valeur nulle s'affichait « 0 » et l'enregistrement du
            // calendrier désactivait alors le verrou.
            'lock_hours' => psc_lock_hours(),
            'created_at' => $now,
            'updated_at' => $now,
        ), array('%s', '%s', '%s', '%s', '%d', '%s', '%s'));
        if (false === $inserted) {
            self::flush_cache();
            return new WP_Error('psc_year_create', __('L’année scolaire n’a pas pu être créée.', 'periscolaire-registration'));
        }
        $id = (int) $wpdb->insert_id;
        self::seed_holidays($key, psc_valid_date($date_debut), psc_valid_date($date_fin));
        self::flush_cache();
        return $id;
    }

    /**
     * Année de la rentrée de $date_debut : créée si elle manque, recalée
     * sur ces dates sinon. Pour le peuplement des environnements de test et
     * les scripts de vérification, qui se partagent les années d'une même
     * rentrée (une seule année par rentrée).
     *
     * Réservé aux scripts (bin/seed-*.php, bin/verify-*.php) : aucun appelant
     * dans le plugin lui-même.
     *
     * @return int|WP_Error Identifiant de l'année.
     */
    public static function ensure($date_debut, $date_fin) {
        $existing = self::get(self::key_for_start($date_debut));
        if (!$existing) return self::create($date_debut, $date_fin);
        $updated = self::update((int) $existing->id, $date_debut, $date_fin);
        return is_wp_error($updated) ? $updated : (int) $existing->id;
    }

    /**
     * Corrige les dates d'une année existante — mêmes règles que create().
     * Si la rentrée change, la clé suit, et avec elle rythmes et fériés
     * (clés étrangères ON UPDATE CASCADE). Les fériés des dates gagnées
     * sont pré-remplis, comme dans save().
     */
    public static function update($id, $date_debut, $date_fin) {
        global $wpdb;
        $before = self::get_by_id($id);
        if (!$before) return new WP_Error('invalid', __('Année scolaire introuvable.', 'periscolaire-registration'));
        $id = (int) $before->id;

        $key = self::checked_key($date_debut, $date_fin, $id);
        if (is_wp_error($key)) return $key;

        $updated = $wpdb->update(psc_table('school_years'), array(
            'year_key'   => $key,
            'date_debut' => psc_valid_date($date_debut),
            'date_fin'   => psc_valid_date($date_fin),
            'updated_at' => current_time('mysql'),
        ), array('id' => $id), array('%s', '%s', '%s', '%s'), array('%d'));
        self::flush_cache();
        if (false === $updated) {
            return new WP_Error('psc_year_update', __('L’année scolaire n’a pas pu être modifiée.', 'periscolaire-registration'));
        }
        self::seed_holidays_extension($key, $before->date_debut, $before->date_fin, psc_valid_date($date_debut), psc_valid_date($date_fin));
        return true;
    }

    /**
     * Supprime une année scolaire. Jamais l'année active (casserait
     * administrative_id() partout ailleurs dans le plugin) : il faut d'abord
     * en activer une autre. Les inscriptions enfant × année (classe, statut,
     * justificatif d'assurance de cette année-là) partent avec elle
     * (Psc_School_Years::delete_year_enrollments()).
     */
    public static function delete($id) {
        global $wpdb;
        $year = self::get_by_id($id);
        if (!$year) return new WP_Error('invalid', __('Année scolaire introuvable.', 'periscolaire-registration'));
        if ($year->statut === 'active') {
            return new WP_Error('active_year', __('Impossible de supprimer l\'année active : activez-en une autre au préalable.', 'periscolaire-registration'));
        }

        Psc_School_Years::delete_year_enrollments((int) $year->id);
        $wpdb->delete(psc_table('school_years'), array('id' => (int) $year->id), array('%d'));
        self::flush_cache();

        return true;
    }

    /**
     * Active une année : une seule année active à la fois, tout ou rien.
     *
     * Archiver l'ancienne puis activer la nouvelle se faisait en deux
     * écritures indépendantes : un échec entre les deux laissait le site
     * sans année active (portail des familles vide). Les deux se font
     * désormais dans une transaction, sous verrou des années, et le
     * résultat est vérifié avant validation. Réactiver l'année déjà
     * active ne change rien.
     *
     * Dossier et calendrier sont la même ligne : planning et verrous
     * voient l'année que voient classes et assurances.
     */
    public static function activate($id) {
        global $wpdb;
        $id = absint($id);
        $t_years = psc_table('school_years');
        if (!$id) return false;

        $wpdb->query('START TRANSACTION');
        $rows = $wpdb->get_results("SELECT id, statut FROM $t_years FOR UPDATE");
        $target = null;
        foreach ((array) $rows as $row) {
            if ((int) $row->id === $id) $target = $row;
        }
        if (!$target) {
            $wpdb->query('ROLLBACK');
            return false;
        }

        $ok = $wpdb->query($wpdb->prepare("UPDATE $t_years SET statut = 'archivee' WHERE statut = 'active' AND id <> %d", $id)) !== false
            && $wpdb->update($t_years, array('statut' => 'active'), array('id' => $id), array('%s'), array('%d')) !== false;
        $actives = $ok ? $wpdb->get_col("SELECT id FROM $t_years WHERE statut = 'active'") : array();
        if (!$ok || count($actives) !== 1 || (int) $actives[0] !== $id) {
            $wpdb->query('ROLLBACK');
            self::flush_cache();
            return false;
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            self::flush_cache();
            return false;
        }

        self::flush_cache();
        return true;
    }

    /**
     * Archive une année. Jamais l'année active, comme delete() : le site
     * resterait sans année active (portail des familles vide, assurances
     * manquantes). L'archivage retire l'année des années ouvertes aux
     * familles (Psc_School_Years::inscrit_ouvert_sql()) ; il ne la met pas
     * en lecture seule.
     *
     * @return true|WP_Error
     */
    public static function archive($id) {
        global $wpdb;
        $year = self::get_by_id($id);
        if (!$year) return new WP_Error('invalid', __('Année scolaire introuvable.', 'periscolaire-registration'));
        if ($year->statut === 'active') {
            return new WP_Error('active_year_archive', __('Impossible d’archiver l’année active : activez-en une autre au préalable.', 'periscolaire-registration'));
        }

        $updated = $wpdb->update(psc_table('school_years'), array('statut' => 'archivee'), array('id' => (int) $year->id), array('%s'), array('%d'));
        self::flush_cache();
        if (false === $updated) {
            return new WP_Error('psc_year_update', __('L’année scolaire n’a pas pu être modifiée.', 'periscolaire-registration'));
        }
        return true;
    }

    /**
     * Crée (ou remplace) le calendrier d'une année : dates, vacances et
     * délai. Une année absente est créée « en préparation » ; son
     * activation reste un geste de la mairie (activate()).
     * Les fériés métropole sont pré-remplis à la création, puis pour les
     * seules dates gagnées quand les bornes s'élargissent — la mairie les
     * complète (ponts) ou les retire.
     */
    public static function save($year_key, $date_start, $date_end, $vacation_ranges_json, $lock_hours) {
        global $wpdb;
        $year_key = self::sanitize_key($year_key);
        if ($year_key === '' || !psc_valid_date($date_start) || !psc_valid_date($date_end)) {
            return new WP_Error('invalid', __('Clé d\'année ou dates invalides.', 'periscolaire-registration'));
        }
        $dates = self::checked_dates($date_start, $date_end);
        if (is_wp_error($dates)) return $dates;
        list($date_start, $date_end) = $dates;
        // La clé nomme la rentrée : des dates d'une autre rentrée
        // désigneraient une autre année.
        if (self::key_for_start($date_start) !== $year_key) {
            return new WP_Error('year_key_mismatch', __('La date de début ne correspond pas à cette année scolaire.', 'periscolaire-registration'));
        }

        // Plages : JSON strict [[start, end], …], revalidé entrée par entrée.
        $decoded = json_decode((string) $vacation_ranges_json, true);
        $clean = array();
        if (is_array($decoded)) {
            foreach ($decoded as $r) {
                if (!is_array($r) || count($r) < 2) continue;
                $s = psc_valid_date($r[0]);
                $e = psc_valid_date($r[1]);
                if ($s && $e && strtotime($e) >= strtotime($s)) $clean[] = array($s, $e);
            }
        }

        $lock_hours = max(0, min(720, (int) $lock_hours));
        $now = current_time('mysql');
        $t = psc_table('school_years');

        $existing = self::get($year_key);
        $exists = $existing ? (int) $existing->id : 0;
        if ($exists) {
            $written = $wpdb->update($t, array(
                'date_debut'      => $date_start,
                'date_fin'        => $date_end,
                'vacation_ranges' => wp_json_encode($clean),
                'lock_hours'      => $lock_hours,
                'updated_at'      => $now,
            ), array('id' => (int) $exists), array('%s', '%s', '%s', '%d', '%s'), array('%d'));
        } else {
            $written = $wpdb->insert($t, array(
                'year_key'        => $year_key,
                'date_debut'      => $date_start,
                'date_fin'        => $date_end,
                'statut'          => 'preparation',
                'vacation_ranges' => wp_json_encode($clean),
                'lock_hours'      => $lock_hours,
                'created_at'      => $now,
                'updated_at'      => $now,
            ), array('%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s'));
        }
        if (false === $written) {
            self::flush_cache();
            return new WP_Error('psc_year_save', __('Le calendrier de l’année n’a pas pu être enregistré.', 'periscolaire-registration'));
        }

        if ($existing) {
            self::seed_holidays_extension($year_key, $existing->date_debut, $existing->date_fin, $date_start, $date_end);
        } else {
            self::seed_holidays($year_key, $date_start, $date_end);
        }
        self::flush_cache();
        return true;
    }

    /**
     * Pré-remplit les fériés des seules dates nouvellement couvertes quand
     * les bornes d'une année s'élargissent : un férié que la mairie a
     * retiré dans la période déjà couverte ne revient jamais.
     */
    public static function seed_holidays_extension($year_key, $old_start, $old_end, $new_start, $new_end) {
        $count = 0;
        if ($new_start < $old_start) {
            $count += self::seed_holidays($year_key, $new_start, min($new_end, gmdate('Y-m-d', strtotime($old_start . ' -1 day'))));
        }
        if ($new_end > $old_end) {
            $count += self::seed_holidays($year_key, max($new_start, gmdate('Y-m-d', strtotime($old_end . ' +1 day'))), $new_end);
        }
        return $count;
    }

    /** Pré-remplit psc_holidays avec les fériés métropole couvrant la période. Idempotent. */
    public static function seed_holidays($year_key, $date_start, $date_end) {
        global $wpdb;
        $year_key = self::sanitize_key($year_key);
        $date_start = psc_valid_date($date_start);
        $date_end   = psc_valid_date($date_end);
        if ($year_key === '' || !$date_start || !$date_end) return 0;

        $y1 = (int) substr($date_start, 0, 4);
        $y2 = (int) substr($date_end, 0, 4);
        $candidates = array();
        for ($y = $y1; $y <= $y2; $y++) {
            foreach (psc_french_holidays($y) as $h) {
                if ($h >= $date_start && $h <= $date_end) $candidates[$h] = true;
            }
        }
        if (!$candidates) return 0;

        $t = psc_table('holidays');
        $count = 0;
        foreach (array_keys($candidates) as $h) {
            $count += (int) $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO $t (year_key, jour_date) VALUES (%s, %s)",
                $year_key, $h
            ));
        }
        self::flush_cache();
        return $count;
    }

    public static function add_holiday($year_key, $date, $label = '') {
        global $wpdb;
        $year_key = self::sanitize_key($year_key);
        $date = psc_valid_date($date);
        if ($year_key === '' || !$date) return false;
        $t = psc_table('holidays');
        $written = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $t (year_key, jour_date, label) VALUES (%s, %s, %s)",
            $year_key, $date, $label !== '' ? sanitize_text_field($label) : null
        ));
        self::flush_cache();
        return false !== $written;
    }

    public static function remove_holiday($year_key, $date) {
        global $wpdb;
        $year_key = self::sanitize_key($year_key);
        $date = psc_valid_date($date);
        if ($year_key === '' || !$date) return false;
        $wpdb->delete(psc_table('holidays'), array('year_key' => $year_key, 'jour_date' => $date), array('%s', '%s'));
        self::flush_cache();
        return true;
    }

    /**
     * Garantit qu'une configuration existe pour l'année courante (et la
     * crée par dérivation sinon) : appelée à la montée de version et en
     * ceinture de sécurité du portail, pour qu'un planning reste
     * affichable même si la mairie n'a rien configuré.
     */
    public static function ensure_default() {
        global $wpdb;
        $t = psc_table('school_years');
        if (!$wpdb->get_var("SHOW TABLES LIKE '$t'")) return null;

        $covering = self::for_date(current_time('Y-m-d'));
        if ($covering) return $covering;

        $year_key = self::current_key();
        $y = (int) substr($year_key, 0, 4);
        if (!self::get($year_key)) {
            // Dates provisoires (rentrée et fin d'année habituelles du
            // calendrier national), que la mairie corrige à la configuration.
            self::save($year_key, sprintf('%d-09-01', $y), sprintf('%d-07-06', $y + 1), '[]', psc_lock_hours());
        }
        return self::get($year_key);
    }
}
