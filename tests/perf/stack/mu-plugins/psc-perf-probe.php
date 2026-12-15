<?php
/**
 * Stack de performance — sonde de mesure côté serveur.
 *
 * Monté UNIQUEMENT par tests/perf/stack/docker-compose.perf.yml, et inerte
 * hors de cette stack (constante PSC_PERF_STACK posée par son wp-config).
 *
 * Pour chaque requête PHP, une ligne JSON est ajoutée à
 * wp-content/uploads/psc-perf/probe.jsonl :
 *   ts       horodatage UTC de fin de requête
 *   label    étiquette de l'écran ou de l'action (cf. psc_perf_probe_label())
 *   header   étiquette reçue dans l'en-tête X-Psc-Perf (k6), sinon null
 *   method   GET / POST
 *   status   code HTTP final
 *   ms       durée PHP depuis REQUEST_TIME_FLOAT (amorçage compris)
 *   queries  requêtes SQL ($wpdb->num_queries)
 *   db_ms    temps cumulé en base — seulement avec SAVEQUERIES
 *            (PSC_PERF_SAVEQUERIES=1), sinon null
 *   mem_kb   pic mémoire PHP
 *   slowest  avec SAVEQUERIES : les 3 requêtes les plus lentes (SQL
 *            normalisé, durée, appelant)
 *   repeats  avec SAVEQUERIES : les 5 formes SQL exécutées au moins 3 fois
 *            dans la requête (nombre, durée cumulée, appelant) — repère
 *            les N+1
 *   phases   instants (ms depuis le début de la requête) où se terminent
 *            les étapes de WordPress : mu (sonde chargée), plugins
 *            (plugins_loaded), init, loaded (wp_loaded), route (admin_init
 *            ou template_redirect) ; le reste jusqu'à ms est le traitement
 *            propre à l'écran ou à l'action
 *   callers  avec SAVEQUERIES : les 5 fonctions de l'extension qui passent
 *            le plus de temps en base (nombre de requêtes, durée cumulée)
 *
 * SAVEQUERIES coûte cher (une pile d'appels par requête SQL) : le garder
 * coupé pendant une mesure de charge, l'activer pour une passe de
 * profilage à faible concurrence (cf. docs/performance.md).
 *
 * Avec PSC_PERF_HEADERS=1, la réponse porte en plus un en-tête
 * Server-Timing (psc-php, psc-db) lisible par le navigateur. La sortie est
 * alors mise en tampon jusqu'à la fin de la requête, ce qui retarde le
 * premier octet : coupé par défaut.
 *
 * Aucune donnée personnelle : l'URL n'est pas journalisée, seulement
 * l'étiquette dérivée (action AJAX, page d'administration, onglet du
 * portail).
 */

if (!defined('ABSPATH')) exit;
if (!defined('PSC_PERF_STACK') || !PSC_PERF_STACK) return;
if (defined('WP_CLI') && WP_CLI) return; // seed et WP-CLI : rien à mesurer

if (defined('PSC_PERF_HEADERS') && PSC_PERF_HEADERS) {
    ob_start();
}

/** Instant courant, en ms depuis le début de la requête. */
function psc_perf_probe_now() {
    $start = isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true);
    return round((microtime(true) - $start) * 1000, 1);
}

$GLOBALS['psc_perf_phases'] = array('mu' => psc_perf_probe_now());
foreach (array('plugins_loaded' => 'plugins', 'init' => 'init', 'wp_loaded' => 'loaded', 'admin_init' => 'route', 'template_redirect' => 'route') as $psc_perf_hook => $psc_perf_phase) {
    add_action($psc_perf_hook, function () use ($psc_perf_phase) {
        if (!isset($GLOBALS['psc_perf_phases'][$psc_perf_phase])) $GLOBALS['psc_perf_phases'][$psc_perf_phase] = psc_perf_probe_now();
    }, PHP_INT_MAX);
}
unset($psc_perf_hook, $psc_perf_phase);

/**
 * Étiquette stable d'une requête, identique aux tags `endpoint` des
 * scénarios k6 (tests/perf/k6/lib.js) pour que le rapport les rapproche :
 *   ajax:<action>      admin-ajax.php
 *   post:<action>      admin-post.php
 *   admin:<page>       écran d'administration (?page=, sinon le script)
 *   wp-login           connexion WordPress
 *   cron               wp-cron.php
 *   front:lien_magique ouverture de session par lien de connexion
 *   front:sidscm       écran des intervenants
 *   front:<onglet>     portail famille (?psc_tab=, tableau de bord sinon)
 *   front:autre        toute autre page publique
 */
function psc_perf_probe_label() {
    $script = isset($_SERVER['SCRIPT_NAME']) ? basename((string) $_SERVER['SCRIPT_NAME']) : '';
    $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';

    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) return 'ajax:' . ($action !== '' ? $action : '?');
    if ($script === 'admin-post.php') return 'post:' . ($action !== '' ? $action : '?');
    if ($script === 'wp-login.php') return 'wp-login';
    if ($script === 'wp-cron.php' || (function_exists('wp_doing_cron') && wp_doing_cron())) return 'cron';
    if (is_admin()) {
        $page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        return 'admin:' . ($page !== '' ? $page : preg_replace('/\.php$/', '', $script));
    }
    if (!empty($_GET['psc_token']) || !empty($_GET['psc_lt'])) return 'front:lien_magique';

    $post = function_exists('get_queried_object') ? get_queried_object() : null;
    if ($post instanceof WP_Post && has_shortcode((string) $post->post_content, 'periscolaire_sidscm')) {
        return 'front:sidscm';
    }
    if ($post instanceof WP_Post && has_shortcode((string) $post->post_content, 'periscolaire_form')) {
        $tab = isset($_GET['psc_tab']) && is_string($_GET['psc_tab']) ? sanitize_key(wp_unslash($_GET['psc_tab'])) : '';
        return 'front:' . ($tab !== '' ? $tab : 'portail');
    }
    return 'front:autre';
}

/** SQL réduit à sa forme : littéraux remplacés, listes IN repliées. */
function psc_perf_probe_fingerprint($sql) {
    $sql = (string) $sql;
    $sql = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/s", '?', $sql);
    $sql = preg_replace('/\b\d+(?:\.\d+)?\b/', '?', $sql);
    $sql = preg_replace('/\(\s*\?(?:\s*,\s*\?)+\s*\)/', '(?+)', $sql);
    $sql = preg_replace('/\s+/', ' ', $sql);
    return mb_substr(trim($sql), 0, 300);
}

/**
 * Appelant lisible d'une requête : les deux dernières fonctions de
 * l'extension dans la pile résumée par $wpdb (« A::b > C::d »), sinon la
 * dernière fonction tout court.
 */
function psc_perf_probe_caller($trace) {
    $frames = explode(', ', (string) $trace);
    $own = array_values(array_filter($frames, function ($f) { return preg_match('/^(Psc_|psc_)/', $f); }));
    $pick = $own ? array_slice($own, -2) : array_slice($frames, -1);
    return mb_substr(implode(' > ', $pick), 0, 160);
}

/** Mesures de la requête courante. */
function psc_perf_probe_measure() {
    global $wpdb;
    $start = isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true);
    $out = array(
        'ms'      => round((microtime(true) - $start) * 1000, 1),
        'queries' => isset($wpdb->num_queries) ? (int) $wpdb->num_queries : 0,
        'db_ms'   => null,
        'mem_kb'  => (int) round(memory_get_peak_usage(true) / 1024),
        'slowest' => null,
        'repeats' => null,
        'callers' => null,
        'phases'  => isset($GLOBALS['psc_perf_phases']) ? $GLOBALS['psc_perf_phases'] : null,
    );
    if (defined('SAVEQUERIES') && SAVEQUERIES && !empty($wpdb->queries) && is_array($wpdb->queries)) {
        $total = 0.0;
        $rows = array();
        foreach ($wpdb->queries as $q) {
            $t = isset($q[1]) ? (float) $q[1] : 0.0;
            $total += $t;
            $rows[] = array($t, isset($q[0]) ? $q[0] : '', isset($q[2]) ? $q[2] : '');
        }
        $forms = array();
        $callers = array();
        foreach ($rows as $r) {
            $f = psc_perf_probe_fingerprint($r[1]);
            $c = psc_perf_probe_caller($r[2]);
            if (!isset($forms[$f])) $forms[$f] = array('n' => 0, 'ms' => 0.0, 'sql' => $f, 'caller' => $c);
            $forms[$f]['n']++;
            $forms[$f]['ms'] += $r[0] * 1000;
            $inner = explode(' > ', $c);
            $inner = end($inner);
            if (!isset($callers[$inner])) $callers[$inner] = array('n' => 0, 'ms' => 0.0, 'caller' => $inner);
            $callers[$inner]['n']++;
            $callers[$inner]['ms'] += $r[0] * 1000;
        }
        $forms = array_values(array_filter($forms, function ($f) { return $f['n'] >= 3; }));
        usort($forms, function ($a, $b) { return $b['n'] <=> $a['n']; });
        $callers = array_values($callers);
        usort($callers, function ($a, $b) { return $b['ms'] <=> $a['ms']; });
        $round = function ($x) { $x['ms'] = round($x['ms'], 2); return $x; };
        $out['repeats'] = array_map($round, array_slice($forms, 0, 5));
        $out['callers'] = array_map($round, array_slice($callers, 0, 5));

        usort($rows, function ($a, $b) { return $b[0] <=> $a[0]; });
        $out['db_ms'] = round($total * 1000, 1);
        $out['slowest'] = array();
        foreach (array_slice($rows, 0, 3) as $r) {
            $callers = explode(', ', (string) $r[2]);
            $out['slowest'][] = array(
                'ms'     => round($r[0] * 1000, 2),
                'sql'    => psc_perf_probe_fingerprint($r[1]),
                'caller' => mb_substr((string) end($callers), 0, 120),
            );
        }
    }
    return $out;
}

/**
 * En-tête Server-Timing, posé à la fin de la requête tant que la sortie
 * est encore en tampon (PSC_PERF_HEADERS=1).
 */
add_action('shutdown', function () {
    if (!defined('PSC_PERF_HEADERS') || !PSC_PERF_HEADERS || headers_sent()) return;
    $m = psc_perf_probe_measure();
    $parts = array(sprintf('psc-php;dur=%.1f', $m['ms']), sprintf('psc-sql;desc="%d"', $m['queries']));
    if ($m['db_ms'] !== null) $parts[] = sprintf('psc-db;dur=%.1f', $m['db_ms']);
    header('Server-Timing: ' . implode(', ', $parts), false);
    header('X-Psc-Queries: ' . (int) $m['queries']);
}, 0);

/*
 * Écriture en fonction d'arrêt PHP plutôt qu'au crochet shutdown : la
 * mesure englobe ainsi les crochets shutdown de l'extension (travail
 * différé après la réponse), dans la limite de l'ordre d'enregistrement
 * des fonctions d'arrêt.
 */
register_shutdown_function(function () {
    if (!function_exists('wp_upload_dir')) return;
    $label = psc_perf_probe_label();
    $m = psc_perf_probe_measure();
    $header = isset($_SERVER['HTTP_X_PSC_PERF']) ? substr(preg_replace('/[^a-z0-9_:\-]/i', '', (string) $_SERVER['HTTP_X_PSC_PERF']), 0, 80) : null;

    $line = array(
        'ts'      => gmdate('Y-m-d\TH:i:s\Z'),
        'label'   => $label,
        'header'  => $header !== '' ? $header : null,
        'method'  => isset($_SERVER['REQUEST_METHOD']) ? substr((string) $_SERVER['REQUEST_METHOD'], 0, 8) : '',
        'status'  => (int) http_response_code(),
    ) + $m;

    $dir = WP_CONTENT_DIR . '/uploads/psc-perf';
    if (!is_dir($dir)) @mkdir($dir, 0775, true); // phpcs:ignore WordPress.PHP.NoSilencedErrors
    @file_put_contents($dir . '/probe.jsonl', wp_json_encode($line) . "\n", FILE_APPEND | LOCK_EX); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
});
