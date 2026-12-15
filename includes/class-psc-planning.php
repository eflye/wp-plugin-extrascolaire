<?php
if (!defined('ABSPATH')) exit;

/**
 * Moteur du planning : rythme habituel (psc_pattern) + exceptions
 * (psc_exception), résolution unique Psc_Planning::is_declared() et délai
 * de modification (psc_lock_hours(), réglable par année) sur les deux écritures.
 *
 * ARCHITECTURE — source de vérité unique. Facturation, listes intervenants,
 * effectifs cantine, exports mairie, ciblage des messages par prestation :
 * tout passe par Psc_Planning::is_declared() (à l'unité) ou
 * Psc_Planning::declared_map() (en lot, mêmes règles, deux requêtes).
 * Aucun autre code ne RÉSOUT une déclaration. Lectures brutes de
 * psc_pattern et psc_exception hors de cette classe : l'export RGPD
 * (Psc_Privacy) et le présélecteur SQL du ciblage des messages
 * (Psc_Messages::resolve_targets()), qui ne fait que borner les enfants
 * passés ensuite à declared_map().
 *
 * INVARIANT EN ÉCRITURE — jamais d'exception dont la valeur égale le rythme.
 * Un parent qui coche puis décoche un jour provoque la SUPPRESSION de la
 * ligne, pas sa mise à jour (psc_exception_write_decision()). Sans cela la
 * table se remplit de bruit et un futur changement de rythme ne se propage
 * plus à ce jour.
 *
 * VERROU SUR LES DEUX ÉCRITURES :
 *  - une exception en deçà du délai est refusée côté serveur (pas
 *    seulement grisée côté client) ;
 *  - un changement de pattern ne repropage JAMAIS sur les jours déjà
 *    verrouillés : à la sauvegarde, chaque jour verrouillé concerné dont
 *    l'état effectif change est matérialisé en exception figée. Sans ce
 *    second point, un parent qui change son rythme un lundi soir
 *    modifierait rétroactivement le mardi déjà transmis à la cantine.
 */
class Psc_Planning {

    /** Cache par requête de la lecture unitaire (is_declared). */
    private static $single_cache = array();

    /**
     * Cache par requête des fermetures PAR PRESTATION (service_closures),
     * clé = date. open_map() est appelé par chaque résolution (declared_map,
     * month_state, month_explicit_map) sur des plages qui se recouvrent :
     * sans ce cache, les mêmes lignes relisaient trois fois par clic.
     */
    private static $svc_closed_cache = array();

    /** Cache par requête des jours d'école d'un (jour de semaine, année). */
    private static $weekday_days_cache = array();

    const WEEKDAYS = array(1, 2, 4, 5); // lundi, mardi, jeudi, vendredi — jamais le mercredi

    /* ================================================================
     * LECTURES — source de vérité
     * ================================================================ */

    /**
     * SOURCE DE VÉRITÉ — l'état déclaré d'un triplet (enfant, date, prestation).
     * Règle 1 : hors jour d'école / prestation fermée → toujours false.
     * Règle 2 : une exception sur le triplet gagne, quelle que soit sa valeur.
     * Règle 3 : sinon le pattern du jour de semaine, à défaut le forfait.
     */
    public static function is_declared($child_id, $date, $service_code) {
        $child_id = (int) $child_id;
        $date = psc_valid_date($date);
        if (!$child_id || !$date || !psc_is_valid_service($service_code)) return false;
        if (self::service_restricted_for_child($child_id, $service_code, $date)) return false;

        $key = $child_id . '|' . $date . '|' . $service_code;
        if (array_key_exists($key, self::$single_cache)) return self::$single_cache[$key];

        $year_key = Psc_School_Year::year_key_for_date($date);
        $weekday  = (int) date('N', strtotime($date));

        $patterns = self::load_patterns(array($child_id));
        $pats     = isset($patterns[$child_id][$year_key][$weekday]) ? $patterns[$child_id][$year_key][$weekday] : array();
        $excs     = self::load_exceptions(array($child_id), array($date));
        $exc      = isset($excs[$child_id][$date]) ? $excs[$child_id][$date] : array();
        $exits    = self::exits_for(array($child_id));
        $open     = psc_after_exit($exits[$child_id], Psc_School_Year::id_for_date($date), $date)
            ? self::closed_day()
            : self::open_map(array($date))[$date];

        list($declared) = self::resolve_day($child_id, $date, $pats, $exc, $open, self::cantine_sans_repas_on($child_id, $date), array($service_code));
        $value = (bool) $declared[$service_code];

        self::$single_cache[$key] = $value;
        return $value;
    }

    /**
     * Déclarations effectives d'un enfant un jour donné : préparation et
     * arbitrage communs aux lectures (is_declared, declared_map,
     * month_state, month_explicit_map). Entrées : rythme du jour de
     * semaine, exceptions du jour, ouverture (open_map() ou closed_day())
     * et statut « cantine sans repas » de l'enfant ce jour-là — ses
     * déclarations de cantine valent alors midi sans repas
     * (cf. psc_cantine_sans_repas_convert()).
     *
     * @return array{0: array<string, bool|null>, 1: array, 2: array}
     *         [prestation => déclarée, null si elle est interdite à
     *         l'enfant ce jour-là], rythme et exceptions après conversion.
     */
    private static function resolve_day($child_id, $date, array $pats, array $exc, array $open, $csr, array $services) {
        if ($csr) {
            list($pats, $exc) = psc_cantine_sans_repas_convert($pats, $exc);
        }
        $forf     = psc_forfait_code();
        $forf_exc = array_key_exists($forf, $exc) ? (bool) $exc[$forf] : null;
        $declared = array();
        foreach ($services as $svc) {
            if (self::service_restricted_for_child($child_id, $svc, $date)) {
                $declared[$svc] = null;
                continue;
            }
            $declared[$svc] = psc_resolve_declaration(
                $svc === $forf,
                !empty($pats[$svc]),
                array_key_exists($svc, $exc) ? (bool) $exc[$svc] : null,
                !empty($pats[$forf]),
                $forf_exc,
                $open['day_open'],
                $svc === $forf ? true : $open['services'][$svc],
                $open['forf_open'],
                self::midi_slot($svc, $pats, $exc, $csr)
            );
        }
        return array($declared, $pats, $exc);
    }

    /** Journée fermée (même forme que open_map()) : enfant sorti à cette date. */
    protected static function closed_day() {
        return array(
            'day_open'  => false,
            'services'  => array_fill_keys(array_merge(psc_unit_services(), array(psc_midi_sans_repas_code())), false),
            'forf_open' => false,
        );
    }

    /** Cache par requête des sorties (Psc_School_Years::exits()), vidé à toute écriture des inscriptions. */
    private static $exit_cache = array();

    /**
     * Sorties d'une liste d'enfants (cf. psc_after_exit()) : un enfant
     * sorti n'a plus rien de déclaré après le jour de sa sortie, son rythme
     * restant en base.
     */
    protected static function exits_for(array $child_ids) {
        static $watching = false;
        if (!$watching) {
            $watching = true;
            Psc_School_Years::on_table_write(array(psc_table('child_school_years')), array(__CLASS__, 'flush_cache'));
        }
        $missing = array_values(array_diff($child_ids, array_keys(self::$exit_cache)));
        if ($missing) {
            foreach (Psc_School_Years::exits($missing) as $cid => $exit) self::$exit_cache[$cid] = $exit;
        }
        $out = array();
        foreach ($child_ids as $cid) {
            $out[$cid] = isset(self::$exit_cache[$cid]) ? self::$exit_cache[$cid] : array('sortie' => null, 'inscrit' => array());
        }
        return $out;
    }

    /** Identifiants d'année des dates, calculés une fois par résolution. */
    protected static function year_ids(array $dates) {
        $out = array();
        foreach ($dates as $d) $out[$d] = Psc_School_Year::id_for_date($d);
        return $out;
    }

    /**
     * Données du créneau du midi (pattern + exception de CANT et de MSR)
     * pour l'arbitrage du résolveur — cf. psc_resolve_declaration().
     * Vide pour toute prestation hors créneau du midi. $cantine_sans_repas
     * (flag mairie) autorise le repli forfait du MSR : le midi d'un forfait
     * sans repas est une présence sans repas.
     */
    protected static function midi_slot($service_code, array $pats, array $exc, $cantine_sans_repas = false) {
        $msr = psc_midi_sans_repas_code();
        if ($service_code !== 'CANT' && $service_code !== $msr) {
            return array();
        }
        return array(
            'request'        => $service_code,
            'cant_pattern'   => !empty($pats['CANT']),
            'cant_exception' => array_key_exists('CANT', $exc) ? (bool) $exc['CANT'] : null,
            'msr_pattern'    => !empty($pats[$msr]),
            'msr_exception'  => array_key_exists($msr, $exc) ? (bool) $exc[$msr] : null,
            'msr_forf_repli' => (bool) $cantine_sans_repas,
        );
    }

    /**
     * Patterns d'une liste d'enfants, en UNE requête.
     * Retour : [child_id][year_key][weekday][service_code] = true.
     */
    public static function load_patterns($child_ids) {
        global $wpdb;
        $child_ids = array_values(array_unique(array_map('intval', (array) $child_ids)));
        if (!$child_ids) return array();

        $t = psc_table('pattern');
        $placeholders = implode(',', array_fill(0, count($child_ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT child_id, school_year, weekday, service_code FROM $t WHERE child_id IN ($placeholders)",
            $child_ids
        ));

        $map = array();
        if ($rows) {
            foreach ($rows as $r) {
                $map[(int) $r->child_id][$r->school_year][(int) $r->weekday][$r->service_code] = true;
            }
        }
        return $map;
    }

    /**
     * Exceptions d'une liste d'enfants (toutes, ou restreintes à des dates),
     * en UNE requête. Retour : [child_id][date][service_code] = valeur.
     */
    public static function load_exceptions($child_ids, $dates = null) {
        global $wpdb;
        $child_ids = array_values(array_unique(array_map('intval', (array) $child_ids)));
        if (!$child_ids) return array();

        $t = psc_table('exception');
        $placeholders = implode(',', array_fill(0, count($child_ids), '%d'));
        $params = $child_ids;
        $sql_dates = '';
        if ($dates !== null) {
            $dates = array_values(array_unique(array_filter(array_map(array(__CLASS__, 'clean_date'), (array) $dates))));
            if (!$dates) return array();
            $sql_dates = " AND jour_date IN (" . implode(',', array_fill(0, count($dates), '%s')) . ")";
            $params = array_merge($params, $dates);
        }

        // prepare() accepte un unique tableau de paramètres, ce qui évite
        // d'interpoler manuellement placeholders enfants + placeholders dates.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT child_id, jour_date, service_code, `value` FROM $t WHERE child_id IN ($placeholders)$sql_dates",
            $params
        ));

        $map = array();
        if ($rows) {
            foreach ($rows as $r) {
                $map[(int) $r->child_id][$r->jour_date][$r->service_code] = (bool) $r->value;
            }
        }
        return $map;
    }

    /** Nettoie une date entrante (retourne false si invalide) — callback de load_exceptions(). */
    protected static function clean_date($d) {
        return psc_valid_date($d) ? psc_valid_date($d) : false;
    }

    /**
     * Carte des déclarations effectives d'une liste d'enfants sur une liste
     * de dates — la version en lot de Psc_Planning::is_declared(), mêmes règles, deux
     * requêtes de données quel que soit le volume. Utilisée par la
     * facturation, les listes intervenants, les effectifs cantine, les
     * exports mairie et les écrans Planning.
     * Retour : [child_id][date][service_code] = bool.
     */
    public static function declared_map($child_ids, $dates, $services = null) {
        $child_ids = array_values(array_unique(array_map('intval', (array) $child_ids)));
        $dates = array_values(array_unique(array_filter(array_map(array(__CLASS__, 'clean_date'), (array) $dates))));
        sort($dates);
        if (!$child_ids || !$dates) return array();

        $services = $services ?: psc_allowed_services();

        $patterns   = self::load_patterns($child_ids);
        $exceptions = self::load_exceptions($child_ids, $dates);
        $open_map   = self::open_map($dates);
        $csr_periods = Psc_Sans_Repas::periods($child_ids);
        $exits      = self::exits_for($child_ids);
        $year_ids   = self::year_ids($dates);
        $closed     = self::closed_day();

        // Calculs par DATE une seule fois (clé d'année et jour de semaine) :
        // les boucles ci-dessous parcourent enfant × date × prestation, les
        // refaire par triplet revenait à interroger la configuration d'année
        // plusieurs centaines de fois par clic (cf. caches Psc_School_Year).
        $year_keys = array();
        $weekdays  = array();
        foreach ($dates as $date) {
            $year_keys[$date] = Psc_School_Year::year_key_for_date($date);
            $weekdays[$date]  = (int) date('N', strtotime($date));
        }

        $map = array();
        foreach ($child_ids as $cid) {
            foreach ($dates as $date) {
                $open = psc_after_exit($exits[$cid], $year_ids[$date], $date) ? $closed : $open_map[$date];
                $weekday = $weekdays[$date];
                $year_key = $year_keys[$date];
                $pats = isset($patterns[$cid][$year_key][$weekday]) ? $patterns[$cid][$year_key][$weekday] : array();
                $exc  = isset($exceptions[$cid][$date]) ? $exceptions[$cid][$date] : array();
                // Statut « cantine sans repas » CE JOUR-LÀ.
                $csr = psc_period_contains($csr_periods[$cid] ?? array(), $date);
                list($declared) = self::resolve_day($cid, $date, $pats, $exc, $open, $csr, $services);
                foreach ($declared as $svc => $value) {
                    $map[$cid][$date][$svc] = $value === null ? false : $value;
                }
            }
        }
        return $map;
    }

    /** Fermetures (jour entier + prestations) d'une liste de dates, en 2 requêtes au plus par requête PHP. */
    protected static function open_map($dates) {
        global $wpdb;
        $map = array();
        foreach ($dates as $d) {
            $map[$d] = array(
                'day_open'  => false,
                'services'  => array_fill_keys(array_merge(psc_unit_services(), array(psc_midi_sans_repas_code())), true),
                'forf_open' => false,
            );
        }
        if (!$dates) return $map;

        // Fermeture manuelle du jour entier.
        Psc_School_Calendar::preload_closed($dates);
        // Fermeture par prestation : les passages successifs (declared_map,
        // month_state, month_explicit_map) se recouvrent largement — seules
        // les dates jamais vues déclenchent la requête.
        $missing = array_values(array_filter($dates, function ($d) {
            return !array_key_exists($d, self::$svc_closed_cache);
        }));
        if ($missing) {
            $t_svc = psc_table('service_closures');
            $placeholders = implode(',', array_fill(0, count($missing), '%s'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT jour_date, service FROM $t_svc WHERE jour_date IN ($placeholders)",
                $missing
            ));
            if ($rows) {
                foreach ($rows as $r) {
                    self::$svc_closed_cache[$r->jour_date][$r->service] = true;
                }
            }
            foreach ($missing as $d) {
                if (!isset(self::$svc_closed_cache[$d])) self::$svc_closed_cache[$d] = array();
            }
        }
        $closed_services = self::$svc_closed_cache;

        foreach ($dates as $d) {
            $day_open = Psc_School_Year::is_school_day($d);
            $closed = isset($closed_services[$d]) ? array_keys($closed_services[$d]) : array();
            $services = array();
            foreach (psc_unit_services() as $svc) {
                $services[$svc] = !in_array($svc, $closed, true);
            }
            // « Midi sans repas » suit le jour d'école mais pas les fermetures
            // de la cantine : l'enfant apporte son repas, la fermer parce que
            // la cantine ferme n'aurait pas de sens. Le forfait est
            // indivisible : bloqué dès qu'une seule de ses composantes est
            // fermée, puisqu'on ne peut pas en facturer une partie.
            $services[psc_midi_sans_repas_code()] = $day_open;
            $map[$d] = array(
                'day_open'  => $day_open,
                'services'  => $services,
                'forf_open' => $day_open && !array_intersect(psc_unit_services(), $closed),
            );
        }
        return $map;
    }

    /**
     * État détaillé d'un mois pour UN enfant (écran Planning - 2, zone
     * exceptions) : jours d'école du mois, état effectif par prestation,
     * origine lisible (exception | pattern | none)
     * et verrou. Seul le mois affiché est rendu — jamais l'année entière.
     */
    public static function month_state($child_id, $ym) {
        $child_id = (int) $child_id;
        $dates = Psc_School_Year::school_days_in_month($ym);
        if (!$child_id || !$dates) return array('dates' => array(), 'cells' => array());

        $first = $dates[0];
        $year_key = Psc_School_Year::year_key_for_date($first);
        $forf = psc_forfait_code();
        $covered = psc_unit_services();

        $patterns = self::load_patterns(array($child_id));
        $pats     = isset($patterns[$child_id][$year_key]) ? $patterns[$child_id][$year_key] : array();

        $month_start = $ym . '-01';
        $month_end   = gmdate('Y-m-t', strtotime($month_start));
        $exceptions  = self::load_exceptions(array($child_id), Psc_School_Year::school_days($month_start, $month_end));
        $excs        = isset($exceptions[$child_id]) ? $exceptions[$child_id] : array();
        $open_map    = self::open_map($dates);
        $exits       = self::exits_for(array($child_id));
        $year_ids    = self::year_ids($dates);

        $cells = array();
        foreach ($dates as $date) {
            $weekday = (int) date('N', strtotime($date));
            $open    = psc_after_exit($exits[$child_id], $year_ids[$date], $date) ? self::closed_day() : $open_map[$date];
            // Enfant « cantine sans repas » : l'écran montre ce qui est
            // facturé. Sa cantine (rythme ou exception) vaut midi sans
            // repas ; sans la conversion, la case cantine restait fermée et
            // la case midi sans repas vide, alors que le midi était facturé.
            $csr = self::cantine_sans_repas_on($child_id, $date);
            list($declared_day, $pats_wd, $exc_d) = self::resolve_day(
                $child_id, $date,
                isset($pats[$weekday]) ? $pats[$weekday] : array(),
                isset($excs[$date]) ? $excs[$date] : array(),
                $open, $csr, psc_allowed_services()
            );
            $locked   = psc_is_locked($date);

            $per_service = array();
            foreach ($declared_day as $svc => $declared) {
                if ($declared === null) {
                    $per_service[$svc] = array(
                        'declared' => false,
                        'origin' => 'none',
                        'exception_value' => null,
                        'locked' => $locked,
                        'closed' => true,
                    );
                    continue;
                }
                $exc = array_key_exists($svc, $exc_d) ? (bool) $exc_d[$svc] : null;
                // Origine lisible : l'EXCEPTION prime sur le pattern — un
                // retrait exceptionnel sur un jour du rythme doit rester
                // visible comme tel (glyphe –, bordure pointillée), sinon la
                // distinction rythme / exception est illisible.
                if ($exc !== null) {
                    $origin = 'exception';
                } elseif (!empty($pats_wd[$svc])) {
                    $origin = 'pattern';
                } else {
                    $origin = 'none';
                }

                // Jour au forfait : les prestations qu'il couvre (matin,
                // cantine, soir) restent VIDES à l'écran — le forfait est coché
                // dans sa colonne —, qu'elles viennent du repli du forfait ou
                // du rythme habituel (forfait ajouté sur un jour « matin +
                // cantine »). Un clic dessus la choisit (toggle_exception
                // retire alors le forfait). La facturation n'en dépend pas :
                // elle part de « declared ».
                $via_forfait = $declared && $svc !== $forf && $exc === null
                    && !empty($declared_day[$forf]) && in_array($svc, $covered, true);
                if ($via_forfait) $origin = 'none';

                $per_service[$svc] = array(
                    'declared' => (bool) $declared,
                    'pressed'  => $declared && !$via_forfait,
                    'origin'   => $origin,
                    'exception_value' => $exc,
                    'locked'   => $locked,
                    'closed'   => ($svc === 'CANT' && $csr) || ($svc === $forf ? !$open['forf_open'] : !$open['services'][$svc]),
                );
            }

            $cells[$date] = array(
                'weekday'  => $weekday,
                'locked'   => $locked,
                // Échéance propre au jour, pour l'infobulle des cases
                // redessinées par planning-2.js.
                'lock_message' => $locked ? '' : psc_lock_message($date),
                // Statut « cantine sans repas » CE jour-là : les colonnes
                // Cantine / Cantine sans repas de la grille du mois en
                // dépendent, pas du statut d'aujourd'hui.
                'sans_repas' => (bool) $csr,
                'services' => $per_service,
            );
        }

        return array('dates' => $dates, 'cells' => $cells);
    }

    /**
     * Estimation d'une journée, comme sur la facture : règle unique
     * (psc_billing_services), statut « sans repas » et tarifs EN VIGUEUR ce
     * jour-là (P1-16).
     *
     * @return array{0: bool, 1: int} [journée facturée ?, montant en centimes]
     */
    public static function billed_day($child_id, $date, array $declared) {
        $flag = self::cantine_sans_repas_on($child_id, $date);
        $billed = psc_billing_services($declared, $flag, null, $date);
        if (!$billed) return array(false, 0);
        $tariffs = psc_billing_tariffs($date);
        $cents = 0;
        foreach ($billed as $svc) $cents += (int) ($tariffs[$svc]['centimes'] ?? 0);
        return array(true, $cents);
    }

    /** Convertit en euros, une seule fois, les montants cumulés en centimes. */
    private static function to_euros(array $rows, array $keys) {
        foreach ($rows as $k => $row) {
            if (is_array($row)) {
                foreach ($keys as $key) if (array_key_exists($key, $row) && is_int($row[$key])) $rows[$k][$key] = $row[$key] / 100.0;
                if (isset($row['per_child'])) $rows[$k]['per_child'] = self::to_euros($row['per_child'], $keys);
            }
        }
        return $rows;
    }

    /**
     * Récapitulatif annuel de la fratrie, calculé d'UN lot de résolutions :
     * par enfant, jours et montant de chaque mois, plus les totaux année.
     * Alimente la frise de Planning - 2, les cartes de récapitulatif,
     * le bandeau de Planning - 1 et l'estimation annuelle de l'e-mail.
     *
     * Retour :
     *  'months'     => [ym => ['days' => n, 'amount' => f, 'per_child' => [cid => ['days','amount']]]]
     *  'year'       => ['days' => n, 'amount' => f, 'per_child' => [cid => ['days','amount']]]
     */
    public static function year_summary($children, $year_key = null) {
        return self::year_summary_with_map($children, $year_key)['summary'];
    }

    /**
     * year_summary() et la carte des déclarations de l'année dont il
     * découle ([child_id][date][service_code] = bool, jours d'école des mois
     * de l'année) : le portail en tire aussi les annulations possibles, sans
     * seconde résolution des mêmes jours.
     *
     * @return array{summary: array, map: array}
     */
    public static function year_summary_with_map($children, $year_key = null) {
        $year = $year_key !== null ? Psc_School_Year::get($year_key) : Psc_School_Year::active();
        if (!$year || empty($children)) {
            return array(
                'summary' => array('months' => array(), 'year' => array('days' => 0, 'amount' => 0.0, 'per_child' => array())),
                'map'     => array(),
            );
        }

        $child_ids = array();
        $child_names = array();
        foreach ($children as $c) {
            $cid = (int) $c->id;
            $child_ids[] = $cid;
            $child_names[$cid] = trim($c->prenom . ' ' . $c->nom);
        }

        $months = Psc_School_Year::months($year->year_key);
        // Fermetures de toute l'année en deux requêtes, pas deux par mois.
        Psc_School_Year::preload_months(wp_list_pluck($months, 'key'));
        $dates_by_month = array();
        $all_dates = array();
        foreach ($months as $m) {
            $dates_by_month[$m['key']] = Psc_School_Year::school_days_in_month($m['key']);
            foreach ($dates_by_month[$m['key']] as $d) $all_dates[$d] = $m['key'];
        }

        $map = self::declared_map($child_ids, array_keys($all_dates));

        $months_out = array();
        // Montants cumulés en centimes, convertis en euros une seule fois.
        $year_out = array('days' => 0, 'amount' => 0, 'per_child' => array());
        foreach ($child_ids as $cid) {
            $year_out['per_child'][$cid] = array('name' => $child_names[$cid], 'days' => 0, 'amount' => 0);
        }

        foreach ($months as $m) {
            $ym = $m['key'];
            $months_out[$ym] = array('days' => 0, 'amount' => 0, 'per_child' => array());
            foreach ($child_ids as $cid) {
                $months_out[$ym]['per_child'][$cid] = array('days' => 0, 'amount' => 0);
            }

            foreach ($dates_by_month[$ym] as $date) {
                foreach ($child_ids as $cid) {
                    $declared = isset($map[$cid][$date]) ? $map[$cid][$date] : array();
                    if (!in_array(true, $declared, true)) continue;

                    list(, $day_amount) = self::billed_day($cid, $date, $declared);

                    $months_out[$ym]['days']++;
                    $months_out[$ym]['amount'] += $day_amount;
                    $months_out[$ym]['per_child'][$cid]['days']++;
                    $months_out[$ym]['per_child'][$cid]['amount'] += $day_amount;

                    $year_out['days']++;
                    $year_out['amount'] += $day_amount;
                    $year_out['per_child'][$cid]['days']++;
                    $year_out['per_child'][$cid]['amount'] += $day_amount;
                }
            }
        }

        $converted = self::to_euros(array('year' => $year_out) + $months_out, array('amount'));
        $year_out = $converted['year'];
        unset($converted['year']);
        return array('summary' => array('months' => $converted, 'year' => $year_out), 'map' => $map);
    }

    /**
     * État « case cochée » du mois pour PLUSIEURS enfants (Planning - 1,
     * tableau jour × service) : une case est cochée ssi une ligne explicite
     * la porte (pattern du jour de semaine, exception) — la couverture par
     * le forfait ne coche pas les cases des prestations élémentaires, elle
     * coche la colonne FORF (convention d'affichage de la variante 1, la
     * facturation comptant alors le forfait seul).
     * Retour : [child_id][date][service_code] = ['explicit','declared','locked','closed'].
     */
    public static function month_explicit_map($child_ids, $ym) {
        $child_ids = array_values(array_unique(array_map('intval', (array) $child_ids)));
        $dates = Psc_School_Year::school_days_in_month($ym);
        if (!$child_ids || !$dates) return array();

        $year_key = Psc_School_Year::year_key_for_date($dates[0]);
        $forf = psc_forfait_code();

        $patterns   = self::load_patterns($child_ids);
        $exceptions = self::load_exceptions($child_ids, $dates);
        $open_map   = self::open_map($dates);
        $csr_periods = Psc_Sans_Repas::periods($child_ids);
        $exits      = self::exits_for($child_ids);
        $year_ids   = self::year_ids($dates);
        $closed_day = self::closed_day();

        $map = array();
        foreach ($child_ids as $cid) {
            foreach ($dates as $date) {
                $weekday = (int) date('N', strtotime($date));
                $pats = isset($patterns[$cid][$year_key][$weekday]) ? $patterns[$cid][$year_key][$weekday] : array();
                $exc  = isset($exceptions[$cid][$date]) ? $exceptions[$cid][$date] : array();
                $open = psc_after_exit($exits[$cid], $year_ids[$date], $date) ? $closed_day : $open_map[$date];
                // Même conversion que month_state() : l'écran montre ce qui est facturé.
                $csr = psc_period_contains($csr_periods[$cid] ?? array(), $date);
                list($declared_day, $pats, $exc) = self::resolve_day($cid, $date, $pats, $exc, $open, $csr, psc_allowed_services());

                foreach ($declared_day as $svc => $declared) {
                    if ($declared === null) {
                        $map[$cid][$date][$svc] = array(
                            'explicit' => false,
                            'declared' => false,
                            'locked' => psc_is_locked($date),
                            'closed' => true,
                        );
                        continue;
                    }
                    $exc_val = array_key_exists($svc, $exc) ? (bool) $exc[$svc] : null;
                    // L'exception GAGNE dans l'affichage comme dans la
                    // résolution : un retrait exceptionnel sur un jour du
                    // rythme doit décocher la case, sinon l'écran montrerait
                    // « déclaré » ce que la facturation ne compte pas.
                    $explicit = $exc_val !== null ? $exc_val : !empty($pats[$svc]);
                    $map[$cid][$date][$svc] = array(
                        'explicit' => (bool) $explicit,
                        'declared' => (bool) $declared,
                        'locked'   => psc_is_locked($date),
                        'closed'   => ($svc === 'CANT' && $csr) || ($svc === $forf ? !$open['forf_open'] : !$open['services'][$svc]),
                    );
                }
            }
        }
        return $map;
    }

    /* ================================================================
     * ÉCRITURES
     * ================================================================ */

    /**
     * Écrit ou retire une exception (un clic sur une case du planning).
     * Le serveur calcule l'état effectif et écrit OU SUPPRIME selon
     * l'invariant : jamais d'exception dont la valeur égale le rythme.
     * Un parent qui coche puis décoche un jour ne laisse aucune ligne.
     *
     * $ignore_lock : réservé à la mairie (elle doit pouvoir corriger une
     * erreur de dernière minute, comme elle pouvait supprimer une ligne
     * de l'ancienne table). Jamais vrai côté famille.
     *
     * $choose : clic d'une famille sur une case du Planning. Cocher une
     * prestation exclusive du forfait un jour au forfait la CHOISIT : le
     * forfait est retiré ce jour-là. Sans ce drapeau (correction de la
     * mairie, lots), un ajout d'une prestation couverte par le forfait
     * reste lu comme « couverte » — psc_correction_writes() en dépend.
     */
    public static function toggle_exception($child_id, $date, $service_code, $on, $ignore_lock = false, $choose = false) {
        $child_id = (int) $child_id;
        $date = psc_valid_date($date);
        $refusal = self::exception_refusal($child_id, $date, $service_code, $on, $ignore_lock);
        if ($refusal !== null) {
            return array('status' => $refusal);
        }

        // Les lectures qui fondent la décision se font sous le verrou.
        $refused = self::begin_child_write($child_id);
        if ($refused !== null) {
            return array('status' => $refused);
        }
        self::flush_cache();

        $patterns = self::load_patterns(array($child_id));
        $year_key = Psc_School_Year::year_key_for_date($date);
        $weekday  = (int) date('N', strtotime($date));
        $pats     = isset($patterns[$child_id][$year_key][$weekday]) ? $patterns[$child_id][$year_key][$weekday] : array();
        $forf     = psc_forfait_code();

        $exceptions = self::load_exceptions(array($child_id), array($date));
        $day_exceptions = $exceptions[$child_id][$date] ?? array();
        $forf_exception = array_key_exists($forf, $day_exceptions) ? (bool) $day_exceptions[$forf] : null;

        global $wpdb;
        $t_exc = psc_table('exception');

        // Choisir une prestation exclusive du forfait (matin, cantine, soir,
        // midi sans repas) un jour au forfait : le forfait est retiré ce
        // jour-là, la prestation choisie reste seule. Sans cela l'ajout
        // était du bruit (déjà couvert par le forfait) et la case, vide à
        // l'écran, ne pouvait pas être choisie. Même règle que la cascade
        // de Planning - 1, appliquée ici quel que soit l'écran.
        $forf_effective = $forf_exception !== null ? $forf_exception : !empty($pats[$forf]);
        if ($choose && $on && $service_code !== $forf && $forf_effective && in_array($forf, psc_conflicting_services($service_code), true)) {
            $written = !empty($pats[$forf])
                ? $wpdb->query($wpdb->prepare(
                    "INSERT INTO $t_exc (child_id, jour_date, service_code, `value`, created_at)
                     VALUES (%d, %s, %s, 0, %s)
                     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                    $child_id, $date, $forf, current_time('mysql')
                ))
                : $wpdb->delete($t_exc,
                    array('child_id' => $child_id, 'jour_date' => $date, 'service_code' => $forf),
                    array('%d', '%s', '%s')
                );
            if (false === $written) {
                return self::abort_write();
            }
            if (!empty($pats[$forf])) {
                $day_exceptions[$forf] = 0;
                $forf_exception = false;
            } else {
                unset($day_exceptions[$forf]);
                $forf_exception = null;
            }
            // Forfait ajouté sur un jour du rythme (ex. matin + cantine) :
            // l'écran montrait les autres prestations vides, sous le forfait.
            // La prestation choisie reste SEULE : les autres prestations du
            // rythme sont retirées ce jour-là, sinon elles réapparaîtraient.
            foreach (psc_unit_services() as $other) {
                if ($other === $service_code || empty($pats[$other]) || array_key_exists($other, $day_exceptions)) continue;
                $written = $wpdb->query($wpdb->prepare(
                    "INSERT INTO $t_exc (child_id, jour_date, service_code, `value`, created_at)
                     VALUES (%d, %s, %s, 0, %s)
                     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                    $child_id, $date, $other, current_time('mysql')
                ));
                if (false === $written) {
                    return self::abort_write();
                }
                $day_exceptions[$other] = 0;
            }
        }

        $decision = self::exception_decision($child_id, $date, $service_code, (bool) $on, $pats, $day_exceptions, $forf_exception);
        if ($decision === false) {
            return self::abort_write();
        }

        if ($decision === 'delete') {
            $written = $wpdb->delete($t_exc,
                array('child_id' => $child_id, 'jour_date' => $date, 'service_code' => $service_code),
                array('%d', '%s', '%s')
            );
            $status = 'removed';
        } else {
            $written = $wpdb->query($wpdb->prepare(
                "INSERT INTO $t_exc (child_id, jour_date, service_code, `value`, created_at)
                 VALUES (%d, %s, %s, %d, %s)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                $child_id, $date, $service_code, $on ? 1 : 0, current_time('mysql')
            ));
            $status = 'added';
        }
        if (false === $written) {
            return self::abort_write();
        }

        // Un ajout rend caduques les exceptions positives conflictuelles du
        // même jour (forfait contre unités, cantine contre « midi sans
        // repas ») : les retirer ici évite de facturer deux fois le même
        // créneau si le navigateur n'a pas envoyé la cascade de décochage.
        // Sur un clic de famille, y compris quand l'ajout revient au rythme
        // (décision « delete » : remettre le forfait du rythme après l'avoir
        // retiré ce jour-là, sans laisser l'ajout de la prestation choisie).
        if ($on && ($decision === 'upsert' || $choose)) {
            foreach (psc_conflicting_services($service_code) as $conf) {
                if (false === $wpdb->delete($t_exc,
                    array('child_id' => $child_id, 'jour_date' => $date, 'service_code' => $conf, 'value' => 1),
                    array('%d', '%s', '%s', '%d')
                )) {
                    return self::abort_write();
                }
            }
            // Une famille qui coche le forfait veut la journée complète : les
            // retraits du jour sur le matin, la cantine ou le soir (laissés
            // par un choix précédent) sont effacés, sinon le forfait serait
            // incomplet et facturé au détail.
            if ($choose && $service_code === $forf) {
                foreach (psc_unit_services() as $unit) {
                    if (false === $wpdb->delete($t_exc,
                        array('child_id' => $child_id, 'jour_date' => $date, 'service_code' => $unit),
                        array('%d', '%s', '%s')
                    )) {
                        return self::abort_write();
                    }
                }
            }
        }

        if (false === $wpdb->query('COMMIT')) {
            return self::abort_write();
        }
        self::flush_cache();
        return array('status' => $status, 'declared' => (bool) $on);
    }

    /**
     * Refus d'une exception AVANT toute prise de verrou : triplet
     * invalide, prestation interdite à l'enfant, jour fermé, jour
     * verrouillé (sauf mairie), prestation fermée ce jour-là pour un
     * ajout. Retourne le statut de refus, ou null si l'écriture peut
     * être tentée. $child_id et $date sont déjà normalisés.
     *
     * @return string|null
     */
    private static function exception_refusal($child_id, $date, $service_code, $on, $ignore_lock) {
        if (!$child_id || !$date || !psc_is_valid_service($service_code)) {
            return 'invalid';
        }

        if ($on && self::service_restricted_for_child($child_id, $service_code, $date)) {
            return 'invalid';
        }

        // Règle 1 du modèle : hors jour d'école, toujours false — une
        // exception sur un jour fermé n'a pas de sens, on refuse l'écriture.
        if (Psc_School_Year::day_status($date) !== 'school') {
            return 'day_closed';
        }

        // Verrou côté serveur : désactiver la case dans le navigateur
        // ne suffit pas, un utilisateur peut rejouer la requête.
        if (!$ignore_lock && psc_is_locked($date)) {
            return 'locked';
        }

        // Prestation fermée ce jour-là : la résolution l'ignorerait (règle 1),
        // l'ajout laisserait donc une ligne sans effet, qui reprendrait vie à
        // la réouverture. Le retrait reste permis — il ne fait que nettoyer.
        if ($on) {
            $open = self::open_map(array($date));
            $open = $open[$date];
            $closed = $service_code === psc_forfait_code()
                ? !$open['forf_open']
                : (isset($open['services'][$service_code]) && !$open['services'][$service_code]);
            if ($closed) {
                return 'service_closed';
            }
        }

        return null;
    }

    /**
     * Décision d'écriture d'une exception, sous le verrou : « delete »
     * (l'exception serait du bruit) ou « upsert ». Pour un enfant
     * « cantine sans repas » dont on touche le midi, une ancienne
     * exception d'ajout de cantine est retirée au passage : faux si ce
     * retrait échoue (l'appelant annule la transaction).
     *
     * @param array<string, bool>      $pats           Rythme du jour de semaine.
     * @param array<string, int|bool>  $day_exceptions Exceptions du jour.
     * @param bool|null                $forf_exception Exception forfait du jour.
     * @return string|false
     */
    private static function exception_decision($child_id, $date, $service_code, $on, array $pats, array $day_exceptions, $forf_exception) {
        global $wpdb;
        $t_exc = psc_table('exception');
        $msr   = psc_midi_sans_repas_code();
        $forf  = psc_forfait_code();

        if ($service_code === $msr && self::cantine_sans_repas_on($child_id, $date)) {
            // Enfant « cantine sans repas » : son midi se résout à travers
            // psc_cantine_sans_repas_convert(), où une ancienne exception
            // d'AJOUT de cantine l'emporte sur tout retrait du midi. Elle est
            // retirée quand la famille retire son midi : la cantine de cet
            // enfant n'est plus lue qu'à travers la conversion.
            if (!$on && array_key_exists('CANT', $day_exceptions) && $day_exceptions['CANT']) {
                if (false === $wpdb->delete($t_exc,
                    array('child_id' => $child_id, 'jour_date' => $date, 'service_code' => 'CANT'),
                    array('%d', '%s', '%s')
                )) {
                    return false;
                }
                unset($day_exceptions['CANT']);
            }
            // Base = état du midi SANS l'exception MSR du jour, calculé par
            // la même conversion que la facturation.
            $without = $day_exceptions;
            unset($without[$msr]);
            list($conv_pats, $conv_exc) = psc_cantine_sans_repas_convert($pats, $without);
            $base = psc_resolve_declaration(
                false,
                !empty($conv_pats[$msr]),
                array_key_exists($msr, $conv_exc) ? (bool) $conv_exc[$msr] : null,
                !empty($conv_pats[$forf]),
                $forf_exception,
                true, true, true,
                self::midi_slot($msr, $conv_pats, $conv_exc, true)
            );
            $decision = ((bool) $on === $base) ? 'delete' : 'upsert';
        } else {
            $decision = psc_exception_write_decision(
                $service_code === $forf,
                !empty($pats[$service_code]),
                !empty($pats[$forf]),
                (bool) $on,
                array(
                    'request'      => $service_code,
                    'cant_pattern' => !empty($pats['CANT']),
                    'msr_pattern'  => !empty($pats[$msr]),
                ),
                $forf_exception
            );
        }

        return $decision;
    }

    /**
     * Bouton « Tout / Aucun » par colonne : écrit les exceptions d'un lot de
     * dates. Les dates refusées (verrouillées, fermées, invalides) sont
     * ignorées silencieusement plutôt que de faire échouer tout le lot —
     * leur état a pu changer depuis le rendu de la page.
     */
    public static function toggle_exception_bulk($child_id, $dates, $service_code, $on) {
        $applied = array();
        foreach ((array) $dates as $date) {
            $r = self::toggle_exception($child_id, $date, $service_code, $on);
            if ($r['status'] === 'added' || $r['status'] === 'removed') {
                $applied[] = psc_valid_date($date);
            }
        }
        return array_values(array_filter($applied));
    }

    /**
     * Écrit (ou retire) une ligne de rythme habituel — un jour de semaine
     * entier de l'année scolaire. C'est le seul endroit qui écrit une ligne
     * de psc_pattern (hors purge d'un enfant, delete_for_child()) : il applique les exclusivités du forfait, gèle les jours
     * verrouillés et purge les exceptions devenues du bruit.
     */
    public static function toggle_pattern($child_id, $year_key, $weekday, $service_code, $on) {
        $child_id = (int) $child_id;
        $year_key = Psc_School_Year::sanitize_key($year_key);
        $weekday  = (int) $weekday;
        $on = (bool) $on;
        if (!$child_id || $year_key === '' || !in_array($weekday, self::WEEKDAYS, true) || !psc_is_valid_service($service_code)) {
            return array('status' => 'invalid');
        }
        if ($on && self::service_restricted_for_child($child_id, $service_code)) {
            return array('status' => 'invalid');
        }
        if (!Psc_School_Year::get($year_key)) {
            return array('status' => 'invalid');
        }

        global $wpdb;
        $t_pat = psc_table('pattern');

        // Toute l'écriture — exclusivités, rythme, gel des jours verrouillés,
        // purge — se fait sous le verrou de l'enfant et dans une transaction :
        // un échec à mi-course laissait un rythme partiellement détruit
        // (conflits déjà supprimés, nouvelle ligne absente).
        $refused = self::begin_child_write($child_id);
        if ($refused !== null) {
            return array('status' => $refused);
        }
        self::flush_cache();

        // Rien à faire si l'état demandé est déjà celui du rythme : pas de
        // gel ni de purge à déclencher pour un non-changement.
        $existing = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $t_pat WHERE child_id = %d AND school_year = %s AND weekday = %d AND service_code = %s",
            $child_id, $year_key, $weekday, $service_code
        ));
        if ($existing === $on) {
            $wpdb->query('COMMIT');
            return array('status' => 'unchanged');
        }

        $days = self::weekday_days($year_key, $weekday);

        // État effectif AVANT le changement (pour figer les jours verrouillés).
        $before = $days ? self::declared_map(array($child_id), $days) : array();
        $before = isset($before[$child_id]) ? $before[$child_id] : array();

        // 1. Exclusivités (même règle que l'ancien modèle : déclarer le
        //    forfait retire les composantes, déclarer une composante retire
        //    le forfait ; déclarer la cantine ou « midi sans repas » retire
        //    l'autre bout du créneau). psc_conflicting_services() porte la
        //    liste pour chaque prestation — y compris le forfait, qui
        //    entre aussi en conflit avec MSR.
        if ($on) {
            foreach (psc_conflicting_services($service_code) as $conf) {
                if (false === $wpdb->delete($t_pat, array(
                    'child_id' => $child_id, 'school_year' => $year_key, 'weekday' => $weekday, 'service_code' => $conf,
                ), array('%d', '%s', '%d', '%s'))) {
                    return self::abort_write();
                }
            }
        }

        // 2. Écriture du pattern (une ligne de pattern ne porte que du vrai :
        //    retirer = supprimer la ligne, l'absence vaut false).
        if ($on) {
            $written = $wpdb->query($wpdb->prepare(
                "INSERT INTO $t_pat (child_id, school_year, weekday, service_code, created_at, updated_at)
                 VALUES (%d, %s, %d, %s, %s, %s)
                 ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)",
                $child_id, $year_key, $weekday, $service_code, current_time('mysql'), current_time('mysql')
            ));
        } else {
            $written = $wpdb->delete($t_pat, array(
                'child_id' => $child_id, 'school_year' => $year_key, 'weekday' => $weekday, 'service_code' => $service_code,
            ), array('%d', '%s', '%d', '%s'));
        }
        if (false === $written) {
            return self::abort_write();
        }

        // 3. Gel des jours verrouillés + purge du bruit.
        self::flush_cache();
        $patterns_after = self::load_patterns(array($child_id));
        $pats_after     = isset($patterns_after[$child_id][$year_key][$weekday]) ? $patterns_after[$child_id][$year_key][$weekday] : array();
        $exceptions     = self::load_exceptions(array($child_id), $days);

        $frozen_purged = self::freeze_locked_and_purge($child_id, $days, $pats_after, $exceptions, $before);
        if ($frozen_purged === false) {
            return self::abort_write();
        }
        list($frozen, $purged) = $frozen_purged;

        if (false === $wpdb->query('COMMIT')) {
            return self::abort_write();
        }
        self::flush_cache();
        return array('status' => 'ok', 'frozen' => $frozen, 'purged' => $purged);
    }

    /**
     * Tarifs comparés d'une journée complète : somme des unités (matin,
     * cantine, soir) et forfait, en centimes, si le forfait est le moins
     * cher à cette date (même critère que psc_billing_services()), sinon
     * null.
     *
     * @return array{unites: int, forfait: int}|null
     */
    private static function forfait_saving($date) {
        $forf  = psc_forfait_code();
        $units = array_fill_keys(psc_unit_services(), true);
        if (psc_billing_services($units, false, null, $date) !== array($forf)) return null;
        $tariffs = psc_billing_tariffs($date);
        $sum = 0;
        foreach (array_keys($units) as $code) $sum += (int) $tariffs[$code]['centimes'];
        return array('unites' => $sum, 'forfait' => (int) $tariffs[$forf]['centimes']);
    }

    /**
     * Bascule automatique d'un JOUR au forfait (Planning, étape 2) : quand
     * le matin, la cantine et le soir sont tous déclarés ce jour-là sans
     * forfait, que le forfait est ouvert, que l'enfant n'est pas « cantine
     * sans repas » et que le forfait coûte moins cher, le forfait est coché
     * à leur place (même écriture qu'un clic de famille sur le forfait). La
     * facture n'en dépend pas — elle appliquait déjà le tarif forfait — :
     * l'écran montre ce qui sera facturé.
     *
     * @return array{unites: int, forfait: int}|null Tarifs si la bascule a eu lieu.
     */
    public static function switch_day_to_forfait($child_id, $date) {
        $child_id = (int) $child_id;
        $date = psc_valid_date($date);
        $forf = psc_forfait_code();
        if (!$child_id || !$date || self::cantine_sans_repas_on($child_id, $date)) return null;
        if (self::service_restricted_for_child($child_id, $forf, $date)) return null;

        self::flush_cache();
        $map = self::declared_map(array($child_id), array($date));
        $day = isset($map[$child_id][$date]) ? $map[$child_id][$date] : array();
        if (!empty($day[$forf])) return null;
        foreach (psc_unit_services() as $unit) {
            if (empty($day[$unit])) return null;
        }
        $open = self::open_map(array($date));
        if (empty($open[$date]['forf_open'])) return null;

        $saving = self::forfait_saving($date);
        if ($saving === null) return null;

        $r = self::toggle_exception($child_id, $date, $forf, true, false, true);
        return in_array($r['status'], array('added', 'removed'), true) ? $saving : null;
    }

    /**
     * Même bascule pour un jour de semaine du RYTHME (Planning, étape 1) :
     * matin, cantine et soir tous au rythme, sans forfait → le forfait les
     * remplace (toggle_pattern applique les exclusivités et fige les jours
     * verrouillés). Tarif comparé à la date du jour.
     *
     * @return array{unites: int, forfait: int}|null Tarifs si la bascule a eu lieu.
     */
    public static function switch_weekday_to_forfait($child_id, $year_key, $weekday) {
        $child_id = (int) $child_id;
        $forf = psc_forfait_code();
        if (!$child_id || self::service_restricted_for_child($child_id, $forf)) return null;

        self::flush_cache();
        $patterns = self::load_patterns(array($child_id));
        $pats = isset($patterns[$child_id][$year_key][(int) $weekday]) ? $patterns[$child_id][$year_key][(int) $weekday] : array();
        if (!empty($pats[$forf])) return null;
        foreach (psc_unit_services() as $unit) {
            if (empty($pats[$unit])) return null;
        }

        $saving = self::forfait_saving(psc_today());
        if ($saving === null) return null;

        $r = self::toggle_pattern($child_id, $year_key, $weekday, $forf, true);
        return $r['status'] === 'ok' ? $saving : null;
    }

    /**
     * Après un changement de rythme (étape 3 de toggle_pattern) : pour
     * chaque jour du jour de semaine, purge les exceptions devenues du
     * bruit (valeur égale au rythme) et fige en exception l'état d'avant
     * des jours verrouillés que le nouveau rythme aurait modifiés.
     * Retourne array(figés, purgés), ou faux si une écriture échoue
     * (l'appelant annule la transaction).
     *
     * @param string[] $days       Jours d'école concernés.
     * @param array    $pats_after Rythme du jour de semaine après écriture.
     * @param array    $exceptions Exceptions de l'enfant sur ces jours.
     * @param array    $before     État effectif avant le changement, par jour.
     * @return array{0: int, 1: int}|false
     */
    private static function freeze_locked_and_purge($child_id, array $days, array $pats_after, array $exceptions, array $before) {
        global $wpdb;
        $t_exc = psc_table('exception');
        $forf  = psc_forfait_code();

        $frozen = 0;
        $purged = 0;
        foreach ($days as $day) {
            $csr    = self::cantine_sans_repas_on($child_id, $day);
            $locked = psc_is_locked($day);
            $exc_d  = isset($exceptions[$child_id][$day]) ? $exceptions[$child_id][$day] : array();
            $forf_exc = array_key_exists($forf, $exc_d) ? (bool) $exc_d[$forf] : null;

            foreach (psc_allowed_services() as $svc) {
                // Service du midi interdit ce jour-là (CANT sous le statut
                // « cantine sans repas », MSR hors statut) : declared_map()
                // le lit toujours faux, la comparaison avec le rythme brut
                // figeait un retrait que la conversion relisait ensuite
                // comme l'absence du midi.
                if (self::service_restricted_for_child($child_id, $svc, $day)) {
                    continue;
                }
                $exc = array_key_exists($svc, $exc_d) ? (bool) $exc_d[$svc] : null;
                // État qui prévaudrait SANS l'exception de ce triplet :
                // pattern propre, sinon couverture par le forfait — avec
                // l'arbitrage du créneau du midi (l'activité CANT/MSR de
                // l'autre service masque le rythme).
                $base_pats = $pats_after;
                $base_exc  = $exc_d;
                unset($base_exc[$svc]);
                // Enfant « cantine sans repas » : même conversion que la
                // facturation, sinon le retrait de son midi, comparé au
                // rythme brut, passait pour du bruit et était purgé.
                if ($csr && $svc === psc_midi_sans_repas_code()) {
                    list($base_pats, $base_exc) = psc_cantine_sans_repas_convert($base_pats, $base_exc);
                }
                $base = psc_resolve_declaration(
                    $svc === $forf,
                    !empty($base_pats[$svc]),
                    $csr && array_key_exists($svc, $base_exc) ? (bool) $base_exc[$svc] : null,
                    !empty($base_pats[$forf]),
                    $forf_exc,
                    true,
                    true,
                    true,
                    self::midi_slot($svc, $base_pats, $base_exc, $csr)
                );

                if ($exc !== null) {
                    if ((bool) $exc === $base) {
                        // Invariant : cette exception est devenue du bruit —
                        // sa valeur égale le rythme. La supprimer ne change
                        // rien à l'état effectif, y compris sur un jour verrouillé.
                        if (false === $wpdb->delete($t_exc,
                            array('child_id' => $child_id, 'jour_date' => $day, 'service_code' => $svc),
                            array('%d', '%s', '%s')
                        )) {
                            return false;
                        }
                        $purged++;
                    }
                    // Sinon l'exception fige déjà son état : elle gagne sur
                    // le pattern, le jour verrouillé est préservé tel quel.
                } elseif ($locked) {
                    $was = isset($before[$day][$svc]) ? (bool) $before[$day][$svc] : false;
                    if ($was !== $base) {
                        // Verrou, écriture n°2 : le changement de rythme
                        // ne repropage pas sur ce jour déjà transmis — on
                        // matérialise son état d'avant en exception figée.
                        if (false === $wpdb->query($wpdb->prepare(
                            "INSERT INTO $t_exc (child_id, jour_date, service_code, `value`, created_at)
                             VALUES (%d, %s, %s, %d, %s)
                             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                            $child_id, $day, $svc, $was ? 1 : 0, current_time('mysql')
                        ))) {
                            return false;
                        }
                        $frozen++;
                    }
                }
            }
        }

        return array($frozen, $purged);
    }

    /**
     * « Appliquer ce rythme à toute la fratrie » : copie le pattern de
     * l'enfant source vers les autres. Les exceptions individuelles
     * préexistantes sont conservées — seuls les jours verrouillés dont
     * l'état change sont figés par toggle_pattern(), comme pour toute
     * écriture de rythme.
     */
    public static function apply_pattern_to_siblings($source_child_id, $target_ids) {
        $source_child_id = (int) $source_child_id;
        $year_key = Psc_School_Year::active();
        $year_key = $year_key ? $year_key->year_key : Psc_School_Year::current_key();

        $patterns = self::load_patterns(array($source_child_id));
        $source   = isset($patterns[$source_child_id][$year_key]) ? $patterns[$source_child_id][$year_key] : array();

        $results = array();
        foreach ((array) $target_ids as $tid) {
            $tid = (int) $tid;
            if (!$tid || $tid === $source_child_id) continue;

            $copied = 0;
            $removed = 0;
            foreach (self::WEEKDAYS as $weekday) {
                foreach (psc_allowed_services() as $svc) {
                    $want = !empty($source[$weekday][$svc]);
                    if (self::cantine_sans_repas_flag($tid)) {
                        if ($svc === 'CANT') $want = false;
                        if ($svc === psc_midi_sans_repas_code()) $want = $want || !empty($source[$weekday]['CANT']);
                    } else {
                        if ($svc === 'CANT') $want = $want || !empty($source[$weekday][psc_midi_sans_repas_code()]);
                        if ($svc === psc_midi_sans_repas_code()) $want = false;
                    }
                    $r = self::toggle_pattern($tid, $year_key, $weekday, $svc, $want);
                    if ($r['status'] === 'ok') {
                        if ($want) $copied++;
                        else $removed++;
                    }
                }
            }
            $results[$tid] = array('copied' => $copied, 'removed' => $removed);
        }

        self::flush_cache();
        return $results;
    }

    /**
     * « N exception(s) ce mois-ci — revenir au rythme » : purge les
     * exceptions du mois pour l'enfant actif. Les jours verrouillés sont
     * exclus : leurs exceptions figent un état déjà transmis à la cantine,
     * les supprimer modifierait rétroactivement des données transmises.
     * Même cadre que les autres écritures : verrou de l'enfant et
     * transaction, tout ou rien. Retourne le nombre d'exceptions
     * supprimées (0 si l'écriture est annulée).
     */
    public static function reset_month_exceptions($child_id, $ym) {
        global $wpdb;
        $child_id = (int) $child_id;
        if (!$child_id || !psc_valid_month($ym)) return 0;

        $start = $ym . '-01';
        $end   = gmdate('Y-m-t', strtotime($start));
        $t_exc = psc_table('exception');

        if (self::begin_child_write($child_id) !== null) return 0;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, jour_date FROM $t_exc WHERE child_id = %d AND jour_date BETWEEN %s AND %s",
            $child_id, $start, $end
        ));

        $deleted = 0;
        foreach ((array) $rows as $r) {
            if (psc_is_locked($r->jour_date)) continue;
            $n = $wpdb->delete($t_exc, array('id' => $r->id), array('%d'));
            if (false === $n) {
                self::abort_write();
                return 0;
            }
            $deleted += (int) $n;
        }

        if (false === $wpdb->query('COMMIT')) {
            self::abort_write();
            return 0;
        }
        self::flush_cache();
        return $deleted;
    }

    /**
     * Exceptions à venir (à partir de $from, jours non passés), pour le
     * récapitulatif annuel : le rythme ne suffit pas à le décrire — les
     * écarts déjà posés font partie de l'engagement de la famille.
     * Retour : [child_id => [[date, service_code, value], …]] trié par date.
     */
    public static function upcoming_exceptions($child_ids, $from) {
        global $wpdb;
        $child_ids = array_values(array_unique(array_map('intval', (array) $child_ids)));
        $from = psc_valid_date($from);
        if (!$child_ids || !$from) return array();

        $t = psc_table('exception');
        $placeholders = implode(',', array_fill(0, count($child_ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT child_id, jour_date, service_code, `value` FROM $t
             WHERE child_id IN ($placeholders) AND jour_date >= %s
             ORDER BY jour_date, service_code",
            array_merge($child_ids, array($from))
        ));

        $out = array();
        if ($rows) {
            foreach ($rows as $r) {
                $out[(int) $r->child_id][] = array(
                    'date'    => $r->jour_date,
                    'service' => $r->service_code,
                    'value'   => (bool) $r->value,
                );
            }
        }
        return $out;
    }

    /** Purge toutes les données de planning d'un enfant (suppression d'enfant). */
    public static function delete_for_child($child_id) {
        global $wpdb;
        $child_id = (int) $child_id;
        if (!$child_id) return;
        $wpdb->delete(psc_table('pattern'), array('child_id' => $child_id), array('%d'));
        $wpdb->delete(psc_table('exception'), array('child_id' => $child_id), array('%d'));
        self::flush_cache();
    }

    /** Jours d'école d'un jour de semaine donné sur l'année (lundi=1, mardi=2, jeudi=4, vendredi=5). */
    protected static function weekday_days($year_key, $weekday) {
        $key = $year_key . '|' . $weekday;
        if (isset(self::$weekday_days_cache[$key])) return self::$weekday_days_cache[$key];

        $year = Psc_School_Year::get($year_key);
        $days = array();
        if ($year) {
            $all = Psc_School_Year::school_days($year->date_start, $year->date_end);
            foreach ($all as $d) {
                if ((int) date('N', strtotime($d)) === $weekday) $days[] = $d;
            }
        }
        self::$weekday_days_cache[$key] = $days;
        return $days;
    }

    public static function flush_cache() {
        self::$single_cache = array();
        self::$svc_closed_cache = array();
        self::$exit_cache = array();
        if (class_exists('Psc_Sans_Repas')) Psc_Sans_Repas::flush_cache();
    }


    /**
     * Ouvre la transaction d'une écriture de planning et verrouille la ligne
     * de l'enfant jusqu'au commit : deux clics simultanés sur le planning
     * d'un même enfant (double clic, deux onglets, deux parents) lisaient
     * le même état avant d'écrire chacun le leur. Renvoie null quand la
     * transaction est ouverte, sinon le statut à renvoyer ('invalid' :
     * enfant inconnu ; 'error' : verrou non obtenu à temps) — la
     * transaction est alors déjà annulée.
     */
    protected static function begin_child_write($child_id) {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        $found = $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM ' . psc_table('children') . ' WHERE id = %d FOR UPDATE', $child_id
        ));
        if (!$found) {
            $failed = $wpdb->last_error !== '';
            $wpdb->query('ROLLBACK');
            return $failed ? 'error' : 'invalid';
        }
        return null;
    }

    /** Annule l'écriture en cours : rien de ce qu'elle a déjà fait ne reste. */
    protected static function abort_write() {
        global $wpdb;
        $wpdb->query('ROLLBACK');
        self::flush_cache();
        return array('status' => 'error');
    }

    /**
     * Enfant « cantine sans repas » à une date (P1-16 : statut daté,
     * table psc_sans_repas) — aujourd'hui par défaut.
     */
    protected static function cantine_sans_repas_on($child_id, $date = null) {
        return Psc_Sans_Repas::on((int) $child_id, $date);
    }

    /** Statut du jour : saisie du rythme habituel, copie entre frères et sœurs. */
    protected static function cantine_sans_repas_flag($child_id) {
        return self::cantine_sans_repas_on($child_id);
    }

    /**
     * Une famille ne peut choisir, un jour donné, que le service de midi
     * autorisé par le statut de la mairie ce jour-là (aujourd'hui pour le
     * rythme habituel, qui n'a pas de date).
     */
    protected static function service_restricted_for_child($child_id, $service_code, $date = null) {
        $without_meal = self::cantine_sans_repas_on($child_id, $date);
        if ($service_code === 'CANT') return $without_meal;
        if ($service_code === psc_midi_sans_repas_code()) return !$without_meal;
        return false;
    }

}
