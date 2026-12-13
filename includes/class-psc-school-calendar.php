<?php
if (!defined('ABSPATH')) exit;

/**
 * Calendrier scolaire officiel (zone C), chargé depuis le flux iCal du
 * ministère de l'Éducation nationale. Remplace toute logique de vacances
 * codée en dur : la mairie charge/actualise elle-même le calendrier, et
 * peut corriger un jour ponctuel (formation des enseignants, fermeture
 * exceptionnelle...) sans toucher au code.
 */
class Psc_School_Calendar {

    const ICS_URL = 'https://fr.ftp.opendatasoft.com/openscol/fr-en-calendrier-scolaire/Zone-A-B-C-Corse.ics';

    /**
     * Cache des lectures de is_closed(), pour la durée de la requête PHP.
     * is_closed() est la lecture la plus chaude du plugin : chaque
     * psc_is_school_day() y passe, psc_open_days() l'appelle pour chaque
     * jour de la semaine visée, et psc_next_open_week() balaye les
     * semaines une par une — l'écran calendrier v2 documente déjà ce
     * coût par date (cf. classify_closed_day(), qui pré-charge sa propre
     * grille pour la même raison). L'état d'un jour ne peut pas changer
     * au fil d'une même requête sauf écriture explicite, qui vide le
     * cache (flush_closed_cache()).
     */
    private static $closed_cache = array();

    /** URL effectivement utilisée pour le chargement automatique (réglable dans Réglages). */
    public static function ics_url() {
        $custom = get_option('psc_school_calendar_ics_url', '');
        return $custom !== '' ? $custom : self::ICS_URL;
    }

    /** Tous les jours enregistrés (fermés ou réouverts manuellement), triés. */
    public static function all() {
        global $wpdb;
        return $wpdb->get_results('SELECT * FROM ' . psc_table('school_calendar') . ' ORDER BY jour_date');
    }

    public static function is_closed($date_str) {
        if (!isset(self::$closed_cache[$date_str])) {
            global $wpdb;
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT is_closed FROM ' . psc_table('school_calendar') . ' WHERE jour_date = %s',
                $date_str
            ));
            self::$closed_cache[$date_str] = $row ? (bool) $row->is_closed : false;
        }
        return self::$closed_cache[$date_str];
    }

    /**
     * Vide les caches de is_closed() et de is_manually_closed(). Appelé
     * après chaque écriture de la table : un même traitement PHP ne doit
     * jamais lire l'état périmé d'un jour qu'il vient de fermer ou de rouvrir.
     * Vide aussi les états de jour de Psc_School_Year, qui en dérivent :
     * c'est la seule définition du jour ouvert (RES-06, psc_is_school_day()).
     */
    public static function flush_closed_cache() {
        self::$closed_cache = array();
        self::$manual_cache = array();
        if (class_exists('Psc_School_Year')) Psc_School_Year::flush_cache();
    }

    /**
     * Cache par requête des fermetures manuelles + préchargement en une
     * requête (preload_manual_closed). day_status() est appelé pour chaque
     * date de chaque résolution : une requête par date était le premier
     * poste de lenteur du planning (cf. Psc_School_Year::school_days()).
     */
    private static $manual_cache = array();

    /** Précharge l'état « fermé manuellement » d'une liste de dates en UNE requête. */
    public static function preload_manual_closed($dates) {
        $dates = array_values(array_unique(array_filter((array) $dates)));
        if (!$dates) return;
        global $wpdb;
        $missing = array_values(array_filter($dates, function ($d) {
            return !array_key_exists($d, self::$manual_cache);
        }));
        if (!$missing) return;

        $t = psc_table('school_calendar');
        $placeholders = implode(',', array_fill(0, count($missing), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT jour_date, is_closed FROM $t WHERE source = 'manual' AND jour_date IN ($placeholders)",
            $missing
        ));
        $found = array();
        if ($rows) {
            foreach ($rows as $r) {
                self::$manual_cache[$r->jour_date] = (bool) $r->is_closed;
                $found[$r->jour_date] = true;
            }
        }
        foreach ($missing as $d) {
            if (!isset($found[$d])) self::$manual_cache[$d] = null;
        }
    }

    /**
     * Correction manuelle d'un jour : true (fermé), false (réouvert),
     * null (aucune correction).
     *
     * @return bool|null
     */
    private static function manual_state($date_str) {
        if (!array_key_exists($date_str, self::$manual_cache)) {
            global $wpdb;
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT is_closed FROM " . psc_table('school_calendar') . " WHERE jour_date = %s AND source = 'manual'",
                $date_str
            ));
            self::$manual_cache[$date_str] = $row ? (bool) $row->is_closed : null;
        }
        return self::$manual_cache[$date_str];
    }

    /**
     * Réouverture MANUELLE (source 'manual', is_closed = 0) : prioritaire
     * sur les vacances, importées ou saisies en plages par la mairie
     * (règle métier 7).
     */
    public static function is_manually_opened($date_str) {
        return self::manual_state($date_str) === false;
    }

    /**
     * Fermeture MANUELLE posée par la mairie (source 'manual') : formation
     * des enseignants, fermeture exceptionnelle… Toujours soustraite des
     * jours d'école, même quand la mairie configure ses propres plages de
     * vacances (une fermeture exceptionnelle n'est pas une vacation).
     * Utilisée par Psc_School_Year::day_status() — cf. la règle 1 de
     * Psc_Planning::is_declared() : hors jour d'école, toujours false.
     */
    public static function is_manually_closed($date_str) {
        return self::manual_state($date_str) === true;
    }

    /**
     * Précharge l'état fermé/ouvert d'une liste de dates en UNE requête.
     * Les résolutions en lot (carte de déclaration d'un mois, facturation,
     * effectifs) balayent des centaines de dates : sans préchargement,
     * is_closed() ferait autant de requêtes que de dates. Remplit le même
     * cache que is_closed() ; les lectures suivantes n'interrogent plus la base.
     */
    public static function preload_closed($dates) {
        // Seules les dates absentes du cache sont lues : un second
        // préchargement du même mois ne coûte plus de requête.
        $dates = array_values(array_filter(array_unique(array_filter((array) $dates)), function ($d) {
            return !isset(self::$closed_cache[$d]);
        }));
        if (!$dates) return;
        global $wpdb;
        $t = psc_table('school_calendar');
        $placeholders = implode(',', array_fill(0, count($dates), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT jour_date, is_closed FROM $t WHERE jour_date IN ($placeholders)",
            $dates
        ));
        $found = array();
        if ($rows) {
            foreach ($rows as $r) {
                self::$closed_cache[$r->jour_date] = (bool) $r->is_closed;
                $found[$r->jour_date] = true;
            }
        }
        foreach ($dates as $d) {
            if (!isset($found[$d])) self::$closed_cache[$d] = false; // aucune ligne = jour non marqué
        }
    }

    /** Taille maximale d'un calendrier importé (le flux officiel pèse ~200 Ko). */
    const ICS_MAX_BYTES = 2097152;

    /** Redirections suivies au plus, chacune revalidée. */
    const ICS_MAX_REDIRECTS = 3;

    /** Fermeture continue la plus longue admise à l'import (les grandes vacances en font ~60 jours). */
    const MAX_CLOSURE_DAYS = 100;

    /**
     * Une URL de calendrier est-elle sûre à télécharger depuis le serveur ?
     *
     * L'URL est réglable par un gestionnaire : sans contrôle, elle ferait
     * du serveur un relais vers ses propres services internes (SSRF) —
     * loopback, réseau privé de l'hébergeur, service de métadonnées cloud
     * (169.254.169.254). On exige http(s), un port web, et un hôte dont
     * TOUTES les adresses résolues sont publiques (une seule adresse
     * interne suffit à refuser).
     *
     * @return true|WP_Error
     */
    public static function validate_ics_url($url) {
        $parts = wp_parse_url((string) $url);
        if (!$parts || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true)) {
            return new WP_Error('psc_ics_url', __('Adresse de calendrier refusée : seules les adresses http(s) sont acceptées.', 'periscolaire-registration'));
        }
        if (isset($parts['port']) && !in_array((int) $parts['port'], array(80, 443), true)) {
            return new WP_Error('psc_ics_url', __('Adresse de calendrier refusée : port non autorisé.', 'periscolaire-registration'));
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return new WP_Error('psc_ics_url', __('Adresse de calendrier refusée : identifiants dans l’adresse.', 'periscolaire-registration'));
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = array($host);
        } else {
            $ips = gethostbynamel($host) ?: array();
            if (function_exists('dns_get_record')) {
                foreach ((array) @dns_get_record($host, DNS_AAAA) as $record) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
                    if (!empty($record['ipv6'])) $ips[] = $record['ipv6'];
                }
            }
        }
        // Filtrable pour les tests (résolution simulée), jamais en production.
        $ips = (array) apply_filters('psc_ics_resolved_ips', $ips, $host);
        if (!$ips) {
            return new WP_Error('psc_ics_url', __('Adresse de calendrier refusée : hôte introuvable.', 'periscolaire-registration'));
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return new WP_Error('psc_ics_url', __('Adresse de calendrier refusée : elle désigne un réseau interne.', 'periscolaire-registration'));
            }
        }
        self::$validated_ips[$host] = array_values($ips);
        return true;
    }

    /** Adresses publiques retenues par la dernière validation, par hôte. */
    private static $validated_ips = array();

    /**
     * Entrée CURLOPT_RESOLVE (« hôte:port:adresse ») qui épingle l'hôte de
     * $url sur une adresse validée par validate_ics_url() : la connexion
     * part vers l'adresse vérifiée, sans seconde résolution DNS (fenêtre
     * de DNS rebinding, SEC-11). null si l'hôte est une adresse IP ou n'a
     * pas été validé.
     */
    public static function curl_resolve_entry($url) {
        $parts = wp_parse_url((string) $url);
        if (!$parts || empty($parts['host'])) return null;
        $host = strtolower(trim($parts['host'], '[]'));
        if (filter_var($host, FILTER_VALIDATE_IP) || empty(self::$validated_ips[$host])) return null;
        $ips = self::$validated_ips[$host];
        $v4 = array_values(array_filter($ips, function ($ip) { return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4); }));
        $ip = $v4 ? $v4[0] : '[' . $ips[0] . ']';
        $port = isset($parts['port']) ? (int) $parts['port'] : (strtolower((string) ($parts['scheme'] ?? '')) === 'https' ? 443 : 80);
        return $host . ':' . $port . ':' . $ip;
    }

    /**
     * Télécharge et importe le calendrier officiel zone C. N'écrase jamais
     * une correction manuelle (source = 'manual'). Retourne le nombre de
     * jours importés/mis à jour, ou WP_Error — auquel cas le calendrier
     * enregistré n'a pas été touché.
     *
     * Les redirections sont suivies à la main, chacune revalidée : une
     * adresse publique qui redirige vers le réseau interne est refusée.
     */
    public static function import() {
        $url = self::ics_url();
        for ($hop = 0; $hop <= self::ICS_MAX_REDIRECTS; $hop++) {
            $safe = self::validate_ics_url($url);
            if (is_wp_error($safe)) return $safe;

            // Épinglage de l'adresse validée (SEC-11) : cURL se connecte à
            // l'IP contrôlée ci-dessus au lieu de résoudre l'hôte une seconde
            // fois. Transport cURL de WordPress uniquement (le seul utilisé
            // quand l'extension est présente) ; l'hôte TLS reste vérifié.
            $resolve = self::curl_resolve_entry($url);
            $pin = function ($handle) use ($resolve) {
                if ($resolve !== null && defined('CURLOPT_RESOLVE')) {
                    curl_setopt($handle, CURLOPT_RESOLVE, array($resolve));
                }
            };
            add_action('http_api_curl', $pin, 10, 1);
            try {
                $response = wp_remote_get($url, array(
                    'timeout'             => 20,
                    'redirection'         => 0,
                    'limit_response_size' => self::ICS_MAX_BYTES + 1,
                    'reject_unsafe_urls'  => true,
                ));
            } finally {
                remove_action('http_api_curl', $pin, 10);
            }
            if (is_wp_error($response)) {
                return $response;
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code >= 300 && $code < 400) {
                $location = wp_remote_retrieve_header($response, 'location');
                if (!$location) {
                    return new WP_Error('psc_ics_http', __('Redirection sans destination.', 'periscolaire-registration'));
                }
                $url = WP_Http::make_absolute_url($location, $url);
                continue;
            }
            if ($code !== 200) {
                return new WP_Error('psc_ics_http', sprintf(__('Le serveur du ministère a répondu %s.', 'periscolaire-registration'), $code));
            }
            $body = wp_remote_retrieve_body($response);
            if (!$body) {
                return new WP_Error('psc_ics_empty', __('Réponse vide.', 'periscolaire-registration'));
            }
            if (strlen($body) > self::ICS_MAX_BYTES) {
                return new WP_Error('psc_ics_too_large', __('Calendrier trop volumineux : import refusé.', 'periscolaire-registration'));
            }
            return self::import_ics_content($body);
        }
        return new WP_Error('psc_ics_http', __('Trop de redirections : import refusé.', 'periscolaire-registration'));
    }

    /**
     * Importe un fichier .ics fourni manuellement par l'admin (contournement
     * en cas d'accès Internet sortant indisponible depuis le serveur).
     */
    public static function import_from_upload($body) {
        if (!$body) {
            return new WP_Error('psc_ics_empty', __('Fichier vide.', 'periscolaire-registration'));
        }
        if (strlen($body) > self::ICS_MAX_BYTES) {
            return new WP_Error('psc_ics_too_large', __('Calendrier trop volumineux : import refusé.', 'periscolaire-registration'));
        }
        return self::import_ics_content($body);
    }

    /**
     * Rejette un calendrier aberrant avant toute écriture : un flux
     * détourné ou corrompu ne doit pas fermer l'école des mois durant.
     * Bornes larges pour le flux officiel (plusieurs années, toutes zones
     * filtrées) : dates proches d'aujourd'hui, pas de fermeture continue
     * de plus de 100 jours (les grandes vacances en font ~60).
     */
    private static function sanity_check($closed_days) {
        if (!$closed_days) {
            return new WP_Error('psc_ics_parse', __('Aucun jour de fermeture pour la zone C dans ce calendrier.', 'periscolaire-registration'));
        }
        $now = (int) current_time('Y');
        $dates = array_keys($closed_days);
        sort($dates);
        $run = 1;
        $prev = null;
        foreach ($dates as $date) {
            $year = (int) substr($date, 0, 4);
            if ($year < $now - 5 || $year > $now + 5) {
                return new WP_Error('psc_ics_aberrant', __('Calendrier refusé : il contient des dates aberrantes.', 'periscolaire-registration'));
            }
            if ($prev !== null && strtotime($date) - strtotime($prev) === DAY_IN_SECONDS) {
                if (++$run > self::MAX_CLOSURE_DAYS) {
                    return new WP_Error('psc_ics_aberrant', __('Calendrier refusé : une fermeture continue dépasse 100 jours.', 'periscolaire-registration'));
                }
            } else {
                $run = 1;
            }
            $prev = $date;
        }
        return true;
    }

    /**
     * Logique d'import commune, que le contenu iCal vienne du réseau ou
     * d'un upload. Tout ou rien : le calendrier est contrôlé avant la
     * première écriture, puis écrit dans une transaction — un échec laisse
     * le calendrier existant intact.
     */
    private static function import_ics_content($body) {
        $closed_days = self::parse_ics($body);
        if (is_wp_error($closed_days)) {
            return $closed_days;
        }
        $sane = self::sanity_check($closed_days);
        if (is_wp_error($sane)) {
            return $sane;
        }

        global $wpdb;
        $t     = psc_table('school_calendar');
        $count = 0;
        $now   = current_time('mysql');

        // Corrections manuelles de la période, lues en UNE requête : elles
        // priment toujours sur l'import (règle métier n°7) et ne sont pas
        // comptées. Puis upsert multi-lignes par paquets (PERF-11), avec la
        // même garde dans ON DUPLICATE KEY UPDATE au cas où une correction
        // serait posée entre-temps.
        $dates = array_keys($closed_days);
        $manual = array();
        if ($dates) {
            foreach ((array) $wpdb->get_col($wpdb->prepare(
                "SELECT jour_date FROM $t WHERE source = 'manual' AND jour_date BETWEEN %s AND %s",
                min($dates), max($dates)
            )) as $d) {
                $manual[(string) $d] = true;
            }
        }

        $wpdb->query('START TRANSACTION');
        $rows = array();
        foreach ($closed_days as $date => $label) {
            if (isset($manual[$date])) continue; // ne jamais écraser une correction manuelle
            $rows[] = array($date, mb_substr($label, 0, 191));
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            $values = array();
            $args = array();
            foreach ($chunk as $row) {
                $values[] = "(%s, %s, 1, 'import', %s, %s)";
                array_push($args, $row[0], $row[1], $now, $now);
            }
            $written = $wpdb->query($wpdb->prepare(
                "INSERT INTO $t (jour_date, label, is_closed, source, created_at, updated_at)
                 VALUES " . implode(', ', $values) . "
                 ON DUPLICATE KEY UPDATE
                    label      = IF(source = 'manual', label, VALUES(label)),
                    is_closed  = IF(source = 'manual', is_closed, 1),
                    updated_at = IF(source = 'manual', updated_at, VALUES(updated_at)),
                    source     = IF(source = 'manual', 'manual', 'import')",
                $args
            ));
            if (false === $written) {
                $wpdb->query('ROLLBACK');
                self::flush_closed_cache();
                return new WP_Error('psc_ics_db', __('Enregistrement du calendrier impossible : rien n’a été modifié.', 'periscolaire-registration'));
            }
            $count += count($chunk);
        }
        $wpdb->query('COMMIT');

        update_option('psc_school_calendar_imported_at', $now);
        self::flush_closed_cache();

        return $count;
    }

    /**
     * Parse le flux iCal et renvoie un tableau [date Y-m-d => libellé] des
     * jours sans école pour la zone C.
     *
     * Convention du flux (vérifiée empiriquement : les événements
     * "Vacances d'Hiver"/"Printemps" s'enchaînent zone par zone sans
     * trou — le DTSTART d'un segment est exactement le DTEND du
     * précédent) : DTEND est EXCLUSIF (c'est le jour de reprise, un jour
     * d'école, pas un jour de vacances) pour les événements multi-jours.
     * Exception : les événements ponctuels où DTSTART = DTEND (ex. Pont
     * de l'Ascension) désignent un unique jour bien fermé.
     */
    public static function parse_ics($ics) {
        if (!preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $matches)) {
            return new WP_Error('psc_ics_parse', __('Aucun événement trouvé dans le flux.', 'periscolaire-registration'));
        }

        $closed = array();
        foreach ($matches[1] as $block) {
            if (!preg_match('/DTSTART;VALUE=DATE:(\d{8})/', $block, $m_start)) continue;
            if (!preg_match('/DTEND;VALUE=DATE:(\d{8})/', $block, $m_end)) continue;
            if (!preg_match('/SUMMARY:(.+)/', $block, $m_sum)) continue;
            if (!preg_match('/LOCATION:(.+)/', $block, $m_loc)) continue;

            $summary  = trim($m_sum[1]);
            $location = trim($m_loc[1]);

            // Marqueurs purement informatifs (doublon de l'événement plage
            // correspondant) et journées "prérentrée enseignants" (ne
            // concernent pas les élèves, donc pas le périscolaire).
            if (stripos($summary, 'prérentrée') !== false) continue;
            if (stripos($summary, 'Début des') === 0) continue;

            $zone_part = preg_replace('/ - Corse$/', '', $location);
            if ($zone_part === 'Corse' || $zone_part === '') continue;
            $zones = explode('/', preg_replace('/^Zones? /', '', $zone_part));
            if (!in_array('C', $zones, true)) continue;

            // Contrôlé ici, avant tout développement jour par jour : une date
            // impossible ferait échouer DateTime, et un événement de
            // plusieurs siècles épuiserait la mémoire avant sanity_check().
            // Le calendrier est alors refusé en bloc, comme par sanity_check().
            $start = self::ics_date_to_ymd($m_start[1]);
            $end   = self::ics_date_to_ymd($m_end[1]);
            if (!$start || !$end || strtotime($end) - strtotime($start) > self::MAX_CLOSURE_DAYS * DAY_IN_SECONDS) {
                return new WP_Error('psc_ics_aberrant', __('Calendrier refusé : il contient des dates aberrantes.', 'periscolaire-registration'));
            }

            $label = trim(preg_replace('/ - Zones?.*/', '', $summary));

            if ($start === $end) {
                $closed[$start] = $label;
                continue;
            }

            $cursor = new DateTime($start);
            $end_dt = new DateTime($end);
            $end_dt->modify('-1 day'); // DTEND exclusif
            if ($cursor > $end_dt) continue;
            while ($cursor <= $end_dt) {
                $closed[$cursor->format('Y-m-d')] = $label;
                $cursor->modify('+1 day');
            }
        }

        return $closed;
    }

    private static function ics_date_to_ymd($ics_date) {
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $ics_date, $m)) return false;
        return psc_valid_date("{$m[1]}-{$m[2]}-{$m[3]}");
    }

    /**
     * Regroupe les jours fermés consécutifs de même libellé (et, si
     * $by_source, de même source) en périodes : un affichage lisible plutôt
     * qu'une liste de ~150 lignes, et les étés d'où se déduisent les
     * années candidates.
     *
     * @param object[] $rows      Lignes de psc_school_calendar triées par date.
     * @param bool     $by_source Couper une période quand la source change.
     * @return array<int, array{start: string, end: string, label: string, source: ?string, count: int}>
     */
    public static function group_closed_days($rows, $by_source = true) {
        $groups = array();
        $current = null;

        foreach ($rows as $row) {
            if (!$row->is_closed) continue;
            $source = $by_source ? $row->source : null;

            $is_next_day = $current && (strtotime($row->jour_date) - strtotime($current['end'])) === DAY_IN_SECONDS;
            if ($current && $is_next_day && $row->label === $current['label'] && $source === $current['source']) {
                $current['end'] = $row->jour_date;
                $current['count']++;
            } else {
                if ($current) $groups[] = $current;
                $current = array(
                    'start' => $row->jour_date, 'end' => $row->jour_date,
                    'label' => $row->label, 'source' => $source, 'count' => 1,
                );
            }
        }
        if ($current) $groups[] = $current;

        return $groups;
    }

    /**
     * Années scolaires candidates déduites du calendrier importé : le flux
     * ICS du ministère ne contient aucune date explicite de rentrée/fin
     * d'année (seulement des périodes de vacances), donc une année scolaire
     * est ici définie comme l'intervalle entre deux étés consécutifs.
     * Ne crée rien : sert uniquement à pré-remplir le formulaire "Créer une
     * année scolaire" (l'admin garde la main sur la création elle-même).
     */
    public static function candidate_school_years() {
        global $wpdb;
        $t = psc_table('school_calendar');
        $rows = $wpdb->get_results(
            "SELECT jour_date, label, is_closed FROM $t WHERE is_closed = 1 ORDER BY jour_date"
        );
        // Périodes de même libellé, quelle que soit leur source.
        $periods = self::group_closed_days($rows, false);

        $summers = array_values(array_filter($periods, function ($p) {
            return strpos(remove_accents(mb_strtolower($p['label'])), 'ete') !== false;
        }));

        // Deux segments "vacances d'été" proches l'un de l'autre (quelques
        // jours à quelques semaines d'écart) sont presque certainement UN
        // SEUL été interrompu — par exemple des jours rouverts manuellement
        // au milieu de l'été, ou un import partiel — et non deux étés
        // d'années scolaires différentes (qui sont eux distants d'environ
        // 11 mois). On les fusionne avant de calculer les candidats, sous
        // peine de générer une fausse "année scolaire" de quelques jours.
        $merged_summers = array();
        foreach ($summers as $s) {
            $n = count($merged_summers);
            if ($n > 0 && (strtotime($s['start']) - strtotime($merged_summers[$n - 1]['end'])) <= 45 * DAY_IN_SECONDS) {
                $merged_summers[$n - 1]['end'] = $s['end'];
            } else {
                $merged_summers[] = $s;
            }
        }
        $summers = $merged_summers;

        $candidates = array();
        for ($i = 0; $i < count($summers) - 1; $i++) {
            $date_debut = gmdate('Y-m-d', strtotime($summers[$i]['end'] . ' +1 day'));
            $date_fin   = gmdate('Y-m-d', strtotime($summers[$i + 1]['start'] . ' -1 day'));

            // Garde-fou : une vraie année scolaire dure plusieurs mois. Si
            // l'écart calculé est bien plus court, ce n'est pas une année
            // mais un résidu de données (à ne pas proposer à l'admin).
            if ((strtotime($date_fin) - strtotime($date_debut)) < 150 * DAY_IN_SECONDS) {
                continue;
            }

            $candidates[] = array(
                'label'      => gmdate('Y', strtotime($date_debut)) . '-' . gmdate('Y', strtotime($date_fin)),
                'date_debut' => $date_debut,
                'date_fin'   => $date_fin,
            );
        }

        return $candidates;
    }

    /* ------------------------------------------------------------------
     * Bascule manuelle d'un jour (formation des enseignants, correction…)
     * ------------------------------------------------------------------ */

    /**
     * Familles ayant une déclaration effective à cette date — utilisé pour
     * avertir l'admin avant une fermeture manuelle et notifier les familles.
     * Une ligne par créneau de présence (psc_day_slots) : une journée au
     * forfait s'annonce par ses créneaux, pas par le forfait ET ses
     * créneaux. Rien n'est supprimé en base quand le jour ferme : la
     * résolution l'ignore, la facturation ne le compte pas.
     */
    public static function affected_families($date_str) {
        return self::families_for(array($date_str), array(__CLASS__, 'slot_items'));
    }

    /**
     * Même lecture que affected_families() sur une plage de dates (vacances,
     * fermeture de plusieurs jours), résolue en un lot.
     */
    public static function affected_families_range($date_debut, $date_fin) {
        $dates = Psc_School_Year::school_days($date_debut, $date_fin);
        if (!$dates) {
            return array('registrations' => 0, 'families' => array());
        }
        return self::families_for($dates, array(__CLASS__, 'slot_items'));
    }

    /** Une ligne par créneau de présence de la journée. */
    private static function slot_items(array $day) {
        return array_map(function ($code) { return array('service' => $code); }, psc_day_slots($day));
    }

    /**
     * Socle des listes de familles concernées : enfants inscrits sur l'année
     * des dates, cartes résolues en un lot (declared_map), regroupement par
     * famille. $pick reçoit la carte {code => bool} d'une journée et renvoie
     * les lignes à annoncer pour cet enfant ce jour-là (tableaux fusionnés
     * dans l'objet ligne) ; 'registrations' compte ces lignes.
     *
     * @param string[] $dates Jours concernés, dans l'ordre.
     * @param callable $pick  function (array $day): array[]
     * @return array {registrations: int, families: {parent_id: {email, nom, items: object[]}}}
     */
    private static function families_for(array $dates, callable $pick) {
        return self::families_by_pick($dates, array($pick))[0];
    }

    /**
     * families_for() pour plusieurs sélections sur les mêmes jours : enfants
     * et cartes ne sont résolus qu'une fois.
     *
     * @param callable[] $picks Sélections, par clé.
     * @return array Résultat de families_for() pour chaque clé de $picks.
     */
    private static function families_by_pick(array $dates, array $picks) {
        global $wpdb;
        $t_child = psc_table('children');
        $t_par   = psc_table('parents');
        $first   = reset($dates);
        $last    = end($dates);

        $enrolled = Psc_School_Years::inscrit_sql('c.id', Psc_School_Years::id_for_date($first));
        if ($last !== $first) {
            $enrolled = '(' . $enrolled . ' OR ' . Psc_School_Years::inscrit_sql('c.id', Psc_School_Years::id_for_date($last)) . ')';
        }
        $children = $wpdb->get_results(
            "SELECT c.id, c.nom AS child_nom, c.prenom AS child_prenom, c.parent_id,
                    p.email, p.nom AS parent_nom
             FROM $t_child c
             JOIN $t_par p ON p.id = c.parent_id
             WHERE p.active = 1 AND $enrolled
             ORDER BY p.email, c.nom"
        );
        $map = $children ? Psc_Planning::declared_map(wp_list_pluck($children, 'id'), $dates) : array();

        $out = array();
        foreach ($picks as $key => $pick) {
            $by_family = array();
            $count = 0;
            foreach ((array) $children as $c) {
                foreach ($dates as $date) {
                    $items = call_user_func($pick, isset($map[$c->id][$date]) ? $map[$c->id][$date] : array());
                    if (!$items) continue;

                    $pid = (int) $c->parent_id;
                    if (!isset($by_family[$pid])) {
                        $by_family[$pid] = array(
                            'email' => $c->email,
                            'nom'   => $c->parent_nom,
                            'items' => array(),
                        );
                    }
                    foreach ($items as $item) {
                        $count++;
                        $by_family[$pid]['items'][] = (object) array_merge(array(
                            'child_id'     => (int) $c->id,
                            'child_nom'    => $c->child_nom,
                            'child_prenom' => $c->child_prenom,
                            'jour_date'    => $date,
                        ), $item);
                    }
                }
            }
            $out[$key] = array(
                'registrations' => $count,
                'families'      => $by_family,
            );
        }
        return $out;
    }

    /**
     * Ferme manuellement un jour : même chemin que close_range() sur une
     * plage d'un jour (récapitulatif par famille envoyé hors requête).
     * Le planning étant calculé (rythme + exceptions), il n'y a rien à
     * supprimer en base : Psc_Planning::is_declared() retourne false pour un jour
     * fermé, la facturation et les listes s'ajustent d'elles-mêmes.
     *
     * @return array|WP_Error Familles concernées (cf. affected_families()).
     */
    public static function close_day($date_str, $label) {
        $result = self::close_range($date_str, $date_str, $label);
        return is_wp_error($result) ? $result : $result['affected'];
    }

    /**
     * Ferme manuellement une plage de dates (vacances scolaires, fermeture
     * exceptionnelle...) :
     *  1. les familles concernées sont calculées UNE fois, avant fermeture ;
     *  2. tous les jours sont marqués fermés en une transaction (requêtes
     *     groupées) : une interruption ne laisse pas de jours facturables ;
     *  3. chaque famille reçoit UN récapitulatif (modèle « day_closed »),
     *     envoyé par Psc_Envois hors de la requête (type « fermeture »).
     *
     * @return array|WP_Error ['days' => int, 'affected' => array, 'bilan' => array|null]
     */
    public static function close_range($date_debut, $date_fin, $label) {
        $date_debut = psc_valid_date($date_debut);
        $date_fin   = psc_valid_date($date_fin);
        if (!$date_debut || !$date_fin || strtotime($date_fin) < strtotime($date_debut)) {
            return new WP_Error('invalid_date', __('Dates invalides.', 'periscolaire-registration'));
        }
        $label = $label !== '' ? sanitize_text_field($label) : __('Fermeture exceptionnelle', 'periscolaire-registration');

        $start = new DateTime($date_debut);
        $end   = new DateTime($date_fin);
        $end->modify('+1 day');
        $days = array();
        foreach (new DatePeriod($start, new DateInterval('P1D'), $end) as $d) {
            if (count($days) >= psc_max_school_days()) break;
            $days[] = $d->format('Y-m-d');
        }
        $date_fin = end($days);

        $affected = self::affected_families_range($date_debut, $date_fin);

        global $wpdb;
        $t   = psc_table('school_calendar');
        $now = current_time('mysql');
        $wpdb->query('START TRANSACTION');
        foreach (array_chunk($days, 200) as $chunk) {
            $rows = array();
            $args = array();
            foreach ($chunk as $day) {
                $rows[] = "(%s, %s, 1, 'manual', %s, %s)";
                array_push($args, $day, $label, $now, $now);
            }
            $ok = $wpdb->query($wpdb->prepare(
                "INSERT INTO $t (jour_date, label, is_closed, source, created_at, updated_at) VALUES " . implode(', ', $rows) . "
                 ON DUPLICATE KEY UPDATE label = VALUES(label), is_closed = 1, source = 'manual', updated_at = VALUES(updated_at)",
                $args
            ));
            if ($ok === false) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('db_error', __('La fermeture n’a pas pu être enregistrée : aucun jour n’a été fermé.', 'periscolaire-registration'));
            }
        }
        $wpdb->query('COMMIT');

        self::flush_closed_cache();
        Psc_School_Year::flush_cache();

        $bilan = null;
        if (!empty($affected['families'])) {
            $items = array();
            foreach ($affected['families'] as $pid => $fam) {
                foreach ($fam['items'] as $item) {
                    $items[(int) $pid][] = array((int) $item->child_id, (string) $item->jour_date, (string) $item->service);
                }
            }
            $closure_id = self::store_closure(array(
                'kind' => 'jour', 'debut' => $date_debut, 'fin' => $date_fin, 'label' => $label, 'items' => $items,
            ));
            if ($closure_id) {
                $bilan = Psc_Envois::lancer('fermeture', $closure_id, Psc_Envois::lot(), array_keys($items));
            }
        }

        return array('days' => count($days), 'affected' => $affected, 'bilan' => $bilan);
    }

    /* ------------------------------------------------------------------
     * Fermetures en attente de notification : ce qu'il faut annoncer à
     * chaque famille est figé AVANT la fermeture (ensuite, les jours
     * fermés ne sont plus déclarés). Stocké en option non chargée
     * d'office, identifiants seulement (enfant, jour, prestation) : les
     * noms et l'adresse sont relus à l'envoi. Conservé FERMETURE_TTL pour
     * permettre la relance des échecs, puis purgé.
     * ------------------------------------------------------------------ */

    const FERMETURE_TTL = 60 * DAY_IN_SECONDS;

    /** Enregistre une fermeture à notifier ; renvoie son identifiant (0 en cas d'échec). */
    private static function store_closure(array $data) {
        global $wpdb;
        self::prune_closures();
        // Compteur atomique : deux fermetures simultanées n'obtiennent
        // jamais le même identifiant.
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no')
             ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(option_value + 1)",
            'psc_fermeture_seq'
        ));
        $id = (int) $wpdb->rows_affected === 1 ? 1 : (int) $wpdb->insert_id;
        wp_cache_delete('psc_fermeture_seq', 'options');
        if ($id < 1) return 0;
        $data['created'] = time();
        return add_option('psc_fermeture_' . $id, $data, '', 'no') ? $id : 0;
    }

    /** Fermeture à notifier, ou null si inconnue ou purgée. */
    public static function get_closure($id) {
        $data = get_option('psc_fermeture_' . (int) $id, null);
        return is_array($data) ? $data : null;
    }

    /** Purge des fermetures notifiées depuis plus de FERMETURE_TTL. */
    private static function prune_closures() {
        global $wpdb;
        $names = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s",
            $wpdb->esc_like('psc_fermeture_') . '%', 'psc_fermeture_seq'
        ));
        foreach ((array) $names as $name) {
            $data = get_option($name, null);
            if (!is_array($data) || empty($data['created']) || (int) $data['created'] < time() - self::FERMETURE_TTL) {
                delete_option($name);
            }
        }
    }

    /**
     * Destinataire et lignes d'une famille, relus au moment de l'envoi :
     * array('email', 'emails' (psc_family_emails()), 'nom', 'items' => objets child_id, child_prenom,
     * child_nom, jour_date, service, remaining) — même forme que
     * families_for(). Un enfant supprimé depuis est ignoré.
     */
    private static function family_payload($famille_id, array $rows) {
        global $wpdb;
        $parent = Psc_Parents::get_by_id($famille_id);
        if (!$parent) return new WP_Error('famille_inactive', 'Famille inactive ou supprimée');
        $emails = psc_family_emails($parent, 'fermeture');
        if (!$emails) return new WP_Error('adresse_invalide', 'Adresse invalide');

        $ids = array_values(array_unique(array_map(function ($r) { return (int) $r[0]; }, $rows)));
        $ph  = implode(',', array_fill(0, count($ids), '%d'));
        $children = array();
        foreach ((array) $wpdb->get_results($wpdb->prepare(
            'SELECT id, nom, prenom FROM ' . psc_table('children') . " WHERE parent_id = %d AND id IN ($ph)",
            array_merge(array((int) $famille_id), $ids)
        )) as $c) {
            $children[(int) $c->id] = $c;
        }
        $items = array();
        foreach ($rows as $r) {
            if (!isset($children[(int) $r[0]])) continue;
            $items[] = (object) array(
                'child_id'     => (int) $r[0],
                'child_nom'    => $children[(int) $r[0]]->nom,
                'child_prenom' => $children[(int) $r[0]]->prenom,
                'jour_date'    => $r[1],
                'service'      => $r[2],
                'remaining'    => isset($r[3]) ? (array) $r[3] : array(),
            );
        }
        if (!$items) return new WP_Error('aucun_enfant', 'Plus aucun enfant concerné');
        return array('email' => $parent->email, 'emails' => $emails, 'nom' => $parent->nom, 'items' => $items);
    }

    /** Lignes d'une famille dans une fermeture stockée, ou WP_Error. */
    private static function closure_rows($closure_id, $famille_id, $kind, $group) {
        $c = self::get_closure($closure_id);
        if (!$c || ($c['kind'] ?? '') !== $kind) return new WP_Error('fermeture_introuvable', 'Fermeture introuvable');
        if (empty($c[$group][(int) $famille_id])) return new WP_Error('famille_hors_fermeture', 'Famille non concernée');
        return array($c, $c[$group][(int) $famille_id]);
    }

    /** Expéditeur Psc_Envois « fermeture » : récapitulatif d'une plage fermée. */
    public static function deliver_closure($closure_id, $famille_id) {
        $found = self::closure_rows($closure_id, $famille_id, 'jour', 'items');
        if (is_wp_error($found)) return $found;
        list($c, $rows) = $found;
        $fam = self::family_payload((int) $famille_id, $rows);
        if (is_wp_error($fam)) return $fam;
        return Psc_Mailer::send_closure_recap($fam, $c['debut'], $c['fin'], $c['label']) ? true : new WP_Error('mail_refuse', 'Envoi refusé');
    }

    /** Expéditeur Psc_Envois « fermeture_service » : prestation fermée, hors forfait. */
    public static function deliver_service_closure($closure_id, $famille_id) {
        $found = self::closure_rows($closure_id, $famille_id, 'service', 'direct');
        if (is_wp_error($found)) return $found;
        list($c, $rows) = $found;
        $fam = self::family_payload((int) $famille_id, $rows);
        if (is_wp_error($fam)) return $fam;
        return Psc_Mailer::send_service_closed($fam, $c['date'], self::service_label($c['service']), $c['label']) ? true : new WP_Error('mail_refuse', 'Envoi refusé');
    }

    /** Expéditeur Psc_Envois « forfait_declasse » : forfait journée incomplet. */
    public static function deliver_forfait_downgrade($closure_id, $famille_id) {
        $found = self::closure_rows($closure_id, $famille_id, 'service', 'forf');
        if (is_wp_error($found)) return $found;
        list($c, $rows) = $found;
        $fam = self::family_payload((int) $famille_id, $rows);
        if (is_wp_error($fam)) return $fam;
        return Psc_Mailer::send_forfait_downgraded($fam, $c['date'], self::service_label($c['service'])) ? true : new WP_Error('mail_refuse', 'Envoi refusé');
    }

    private static function service_label($code) {
        $services = psc_services();
        return isset($services[$code]) ? $services[$code]['label'] : $code;
    }

    /**
     * Réouvre un jour (annule une fermeture, import ou manuelle). Refusé,
     * sans rien écrire, pour un jour qu'une correction du calendrier ne
     * peut pas rouvrir (cf. Psc_School_Year::is_reopenable()) ; signalé
     * quand le jour reste fermé après l'écriture (fermeture manuelle levée
     * sur un jour férié de l'année). La réouverture l'emporte sur les
     * vacances, importées ou saisies en plages (règle métier 7).
     *
     * @return true|WP_Error
     */
    public static function open_day($date_str) {
        $date_str = psc_valid_date($date_str);
        if (!$date_str) return new WP_Error('invalid_date', __('Date invalide.', 'periscolaire-registration'));

        if (!Psc_School_Year::is_reopenable($date_str)) {
            return self::not_reopenable_error(Psc_School_Year::day_status($date_str));
        }

        global $wpdb;
        $t   = psc_table('school_calendar');
        $now = current_time('mysql');
        $written = $wpdb->query($wpdb->prepare(
            "INSERT INTO $t (jour_date, label, is_closed, source, created_at, updated_at)
             VALUES (%s, NULL, 0, 'manual', %s, %s)
             ON DUPLICATE KEY UPDATE label = NULL, is_closed = 0, source = 'manual', updated_at = VALUES(updated_at)",
            $date_str, $now, $now
        ));

        self::flush_closed_cache();
        Psc_School_Year::flush_cache();
        Psc_Planning::flush_cache();
        if (false === $written) {
            return new WP_Error('db_error', __('La réouverture n’a pas pu être enregistrée.', 'periscolaire-registration'));
        }
        if (!Psc_School_Year::is_school_day($date_str)) {
            return new WP_Error('still_closed', __('La fermeture manuelle est levée, mais le jour reste fermé : c’est un jour férié de l’année.', 'periscolaire-registration'));
        }
        return true;
    }

    /** Motif du refus de open_day(), d'après l'état du jour. */
    private static function not_reopenable_error($status) {
        switch ($status) {
            case 'holiday':
                return new WP_Error('reopen_holiday', __('Ce jour est un jour férié de l’année : retirez-le de la liste « Jours fériés à exclure » pour le rouvrir.', 'periscolaire-registration'));
            case 'out_of_term':
                return new WP_Error('reopen_out_of_term', __('Ce jour est en dehors des dates de toute année scolaire.', 'periscolaire-registration'));
            default:
                return new WP_Error('reopen_not_service_day', __('Le service n’ouvre ni le mercredi ni le week-end.', 'periscolaire-registration'));
        }
    }

    /* ------------------------------------------------------------------
     * Fermeture manuelle d'une seule prestation (garderie matin, cantine,
     * garderie soir) pour un jour donné, indépendamment de la fermeture du
     * jour entier — utilisée par le calendrier scolaire v2.
     * ------------------------------------------------------------------ */


    /** Codes des prestations fermées ce jour-là (ex. ['GM']). */
    public static function closed_services_for_date($date_str) {
        global $wpdb;
        $t = psc_table('service_closures');
        return $wpdb->get_col($wpdb->prepare(
            "SELECT service FROM $t WHERE jour_date = %s",
            $date_str
        ));
    }

    /**
     * Familles concernées par la fermeture d'une seule prestation ce
     * jour-là, en deux groupes disjoints :
     *  - direct : les enfants qui l'ont déclarée hors forfait ;
     *  - forf   : les enfants au forfait journée ; chaque ligne porte
     *    'remaining', les créneaux qui leur restent ce jour-là (retraits de
     *    la famille et autres fermetures compris), facturés au tarif
     *    unitaire (psc_billing_services).
     * Rien n'est supprimé : la résolution ignore la prestation fermée.
     */
    public static function affected_families_for_service($date_str, $service) {
        $forf = psc_forfait_code();
        return self::families_by_pick(array($date_str), array(
            'direct' => function (array $day) use ($service, $forf) {
                return (!empty($day[$service]) && empty($day[$forf])) ? array(array('service' => $service)) : array();
            },
            'forf' => function (array $day) use ($service, $forf) {
                if (empty($day[$forf])) return array();
                return array(array(
                    'service'   => $forf,
                    'remaining' => array_values(array_diff(psc_day_slots($day), array($service))),
                ));
            },
        ));
    }

    /**
     * Ferme une seule prestation (GM/CANT/GS) pour un jour donné,
     * indépendamment du reste de la journée : enregistre la fermeture
     * (service_closures) et notifie les familles concernées.
     *
     * Le planning étant calculé, il n'y a plus rien à supprimer ni à
     * convertir en base : Psc_Planning::is_declared() retourne false pour la
     * prestation fermée, et un forfait qui perd une de ses composantes
     * n'est jamais facturé « moins un service » — il retombe de lui-même
     * sur les prestations restantes (la règle de facturation compte les
     * prestations élémentaires déclarées du jour quand le forfait n'est
     * plus réalisable). Les familles au forfait reçoivent l'e-mail de
     * déclassement ci-dessous, inchangé.
     */
    public static function close_service($date_str, $service, $label) {
        $date_str = psc_valid_date($date_str);
        if (!$date_str) return new WP_Error('invalid_date', __('Date invalide.', 'periscolaire-registration'));
        if (!in_array($service, psc_unit_services(), true)) {
            return new WP_Error('invalid_service', __('Prestation invalide.', 'periscolaire-registration'));
        }
        $label = $label !== '' ? sanitize_text_field($label) : __('Fermeture exceptionnelle', 'periscolaire-registration');

        $affected = self::affected_families_for_service($date_str, $service);

        global $wpdb;
        $t_svc = psc_table('service_closures');
        $now   = current_time('mysql');
        $written = $wpdb->query($wpdb->prepare(
            "INSERT INTO $t_svc (jour_date, service, label, created_at, updated_at)
             VALUES (%s, %s, %s, %s, %s)
             ON DUPLICATE KEY UPDATE label = VALUES(label), updated_at = VALUES(updated_at)",
            $date_str, $service, $label, $now, $now
        ));
        if (false === $written) {
            return new WP_Error('db_error', __('La fermeture n’a pas pu être enregistrée : aucune famille n’a été prévenue.', 'periscolaire-registration'));
        }
        Psc_Planning::flush_cache();

        // Notifications figées avant tout envoi, puis confiées à
        // Psc_Envois (hors requête, reprise et relance comprises).
        $groups = array();
        foreach (array('direct' => 'fermeture_service', 'forf' => 'forfait_declasse') as $group => $type) {
            foreach ((array) $affected[$group]['families'] as $pid => $fam) {
                foreach ($fam['items'] as $item) {
                    $row = array((int) $item->child_id, (string) $item->jour_date, (string) $item->service);
                    if ($group === 'forf') $row[] = array_values((array) ($item->remaining ?? array()));
                    $groups[$group][(int) $pid][] = $row;
                }
            }
        }
        if ($groups) {
            $closure_id = self::store_closure(array(
                'kind' => 'service', 'date' => $date_str, 'service' => $service, 'label' => $label,
                'direct' => $groups['direct'] ?? array(), 'forf' => $groups['forf'] ?? array(),
            ));
            if ($closure_id) {
                if (!empty($groups['direct'])) Psc_Envois::lancer('fermeture_service', $closure_id, Psc_Envois::lot(), array_keys($groups['direct']));
                if (!empty($groups['forf'])) Psc_Envois::lancer('forfait_declasse', $closure_id, Psc_Envois::lot(), array_keys($groups['forf']));
            }
        }

        return $affected;
    }

    /**
     * Réouvre une prestation (annule sa fermeture) : le planning étant
     * calculé, les déclarations du jour comptent de nouveau.
     *
     * @return true|WP_Error
     */
    public static function open_service($date_str, $service) {
        $date_str = psc_valid_date($date_str);
        if (!$date_str) return new WP_Error('invalid_date', __('Date invalide.', 'periscolaire-registration'));
        if (!in_array($service, psc_unit_services(), true)) {
            return new WP_Error('invalid_service', __('Prestation invalide.', 'periscolaire-registration'));
        }

        global $wpdb;
        $t = psc_table('service_closures');
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM $t WHERE jour_date = %s AND service = %s",
            $date_str, $service
        ));
        if (false === $deleted) {
            return new WP_Error('db_error', __('La réouverture n’a pas pu être enregistrée.', 'periscolaire-registration'));
        }
        Psc_Planning::flush_cache();

        return true;
    }
}
