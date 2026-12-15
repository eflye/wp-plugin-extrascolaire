<?php
/**
 * Agrège les journaux d'une mesure de la stack de performance en un JSON
 * (back-<nom>.json), lu par bin/perf-report.php.
 *
 * PHP seul, sans WordPress : lancé par bin/perf-stack.sh dans un conteneur
 * jetable (image WordPress, dépôt monté sur /app).
 *
 *   php bin/perf-collect.php --probe=probe.jsonl --slow=slow.log
 *       [--apache=access.log] [--name=reservations] --out=back.json
 *
 * Sources :
 *  - probe.jsonl : une ligne par requête PHP (sonde
 *    tests/perf/stack/mu-plugins/psc-perf-probe.php) ;
 *  - slow.log : journal des requêtes lentes de MySQL 8 (format FILE,
 *    log_slow_extra) ;
 *  - access.log : journal Apache psc_perf (tests/perf/stack/apache).
 *
 * Sortie : par étiquette (ajax:psc_toggle_exception, admin:psc_dashboard…)
 * le nombre de requêtes, les codes HTTP, les durées PHP (moyenne, p50,
 * p95, p99, max), les requêtes SQL (moyenne, p95, max), le temps en base
 * (avec SAVEQUERIES), la mémoire ; les 30 formes de requêtes SQL les plus
 * coûteuses du journal lent ; le résumé Apache par étiquette k6.
 */

if (PHP_SAPI !== 'cli') exit(1);

$opts = getopt('', array('probe:', 'slow:', 'apache:', 'name:', 'out:'));
$name = isset($opts['name']) ? (string) $opts['name'] : 'mesure';

function psc_perf_pct(array $values, $p) {
    if (!$values) return null;
    sort($values);
    $idx = (int) ceil($p / 100 * count($values)) - 1;
    return $values[max(0, min(count($values) - 1, $idx))];
}

function psc_perf_stats(array $values, $digits = 1) {
    $values = array_values(array_filter($values, function ($v) { return $v !== null; }));
    if (!$values) return null;
    return array(
        'avg' => round(array_sum($values) / count($values), $digits),
        'p50' => round((float) psc_perf_pct($values, 50), $digits),
        'p95' => round((float) psc_perf_pct($values, 95), $digits),
        'p99' => round((float) psc_perf_pct($values, 99), $digits),
        'max' => round((float) max($values), $digits),
    );
}

/** SQL réduit à sa forme (même règle que la sonde). */
function psc_perf_fingerprint($sql) {
    $sql = (string) $sql;
    $sql = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/s", '?', $sql);
    $sql = preg_replace('/"(?:[^"\\\\]|\\\\.)*"/s', '?', $sql);
    $sql = preg_replace('/\b\d+(?:\.\d+)?\b/', '?', $sql);
    $sql = preg_replace('/\(\s*\?(?:\s*,\s*\?)+\s*\)/', '(?+)', $sql);
    $sql = preg_replace('/\s+/', ' ', $sql);
    return substr(trim($sql), 0, 400);
}

/* ------------------------------------------------------------------ */
/* Sonde PHP                                                          */
/* ------------------------------------------------------------------ */

$probe = array();
$probe_lines = 0;
if (!empty($opts['probe']) && is_readable($opts['probe'])) {
    $fh = fopen($opts['probe'], 'r');
    $acc = array();
    while (($line = fgets($fh)) !== false) {
        $row = json_decode($line, true);
        if (!is_array($row) || empty($row['label'])) continue;
        $probe_lines++;
        // L'étiquette posée par k6 l'emporte quand elle existe : elle
        // distingue deux usages d'un même écran (ex. chargement / bascule).
        $label = !empty($row['header']) ? (string) $row['header'] : (string) $row['label'];
        if (!isset($acc[$label])) {
            $acc[$label] = array('ms' => array(), 'queries' => array(), 'db_ms' => array(), 'mem_kb' => array(), 'status' => array(), 'slowest' => array(), 'repeats' => array(), 'callers' => array(), 'phases' => array(), 'n' => 0);
        }
        $acc[$label]['n']++;
        // Durée de chaque étape (écart entre deux instants de la sonde),
        // « traitement » = de la dernière étape à la fin de la requête.
        if (!empty($row['phases']) && is_array($row['phases'])) {
            $prev = 0.0;
            foreach (array('mu', 'plugins', 'init', 'loaded', 'route') as $ph) {
                if (!isset($row['phases'][$ph])) continue;
                $acc[$label]['phases'][$ph][] = max(0, (float) $row['phases'][$ph] - $prev);
                $prev = (float) $row['phases'][$ph];
            }
            $acc[$label]['phases']['traitement'][] = max(0, (float) ($row['ms'] ?? 0) - $prev);
        }
        $acc[$label]['ms'][] = (float) ($row['ms'] ?? 0);
        // Avec SAVEQUERIES : formes répétées (N+1) et temps en base par
        // fonction de l'extension, cumulés puis ramenés à une requête PHP.
        foreach (array('repeats' => 'sql', 'callers' => 'caller') as $kind => $key) {
            foreach ((array) ($row[$kind] ?? array()) as $q) {
                if (empty($q[$key])) continue;
                $k = $q[$key];
                if (!isset($acc[$label][$kind][$k])) $acc[$label][$kind][$k] = array($key => $k, 'caller' => $q['caller'] ?? '', 'seen' => 0, 'n' => 0, 'n_max' => 0, 'ms' => 0.0);
                $acc[$label][$kind][$k]['seen']++;
                $acc[$label][$kind][$k]['n'] += (int) ($q['n'] ?? 0);
                $acc[$label][$kind][$k]['n_max'] = max($acc[$label][$kind][$k]['n_max'], (int) ($q['n'] ?? 0));
                $acc[$label][$kind][$k]['ms'] += (float) ($q['ms'] ?? 0);
            }
        }
        $acc[$label]['queries'][] = (int) ($row['queries'] ?? 0);
        $acc[$label]['db_ms'][] = isset($row['db_ms']) ? (float) $row['db_ms'] : null;
        $acc[$label]['mem_kb'][] = (int) ($row['mem_kb'] ?? 0);
        $status = (string) ($row['status'] ?? 0);
        $acc[$label]['status'][$status] = ($acc[$label]['status'][$status] ?? 0) + 1;
        foreach ((array) ($row['slowest'] ?? array()) as $q) {
            if (empty($q['sql'])) continue;
            $k = $q['sql'];
            if (!isset($acc[$label]['slowest'][$k])) $acc[$label]['slowest'][$k] = array('sql' => $k, 'caller' => $q['caller'] ?? '', 'count' => 0, 'max_ms' => 0.0);
            $acc[$label]['slowest'][$k]['count']++;
            $acc[$label]['slowest'][$k]['max_ms'] = max($acc[$label]['slowest'][$k]['max_ms'], (float) ($q['ms'] ?? 0));
        }
    }
    fclose($fh);
    foreach ($acc as $label => $a) {
        ksort($a['status']);
        $slowest = array_values($a['slowest']);
        usort($slowest, function ($x, $y) { return $y['max_ms'] <=> $x['max_ms']; });
        $per_request = function (array $list) use ($a) {
            $list = array_values($list);
            foreach ($list as &$x) {
                $x['n_avg'] = round($x['n'] / max(1, $a['n']), 1);
                $x['ms_avg'] = round($x['ms'] / max(1, $a['n']), 2);
                unset($x['n'], $x['ms']);
            }
            unset($x);
            usort($list, function ($x, $y) { return $y['ms_avg'] <=> $x['ms_avg']; });
            return array_slice($list, 0, 5);
        };
        $probe[$label] = array(
            'count'   => count($a['ms']),
            'status'  => $a['status'],
            'ms'      => psc_perf_stats($a['ms']),
            'queries' => psc_perf_stats($a['queries'], 0),
            'db_ms'   => psc_perf_stats($a['db_ms']),
            'mem_kb'  => psc_perf_stats($a['mem_kb'], 0),
            'slowest' => array_slice($slowest, 0, 3),
            'phases'  => array_map(function ($v) { return psc_perf_pct($v, 50); }, $a['phases']),
            'repeats' => $per_request($a['repeats']),
            'callers' => $per_request($a['callers']),
        );
    }
    ksort($probe);
}

/* ------------------------------------------------------------------ */
/* Journal des requêtes lentes (MySQL 8, format FILE)                 */
/* ------------------------------------------------------------------ */

$slow = array();
$slow_total = 0;
if (!empty($opts['slow']) && is_readable($opts['slow'])) {
    $fh = fopen($opts['slow'], 'r');
    $entry = null;
    $flush = function ($entry) use (&$slow, &$slow_total) {
        if (!$entry || trim($entry['sql']) === '') return;
        $sql = trim($entry['sql']);
        // Lignes techniques de MySQL : changement de base, horodatage.
        $sql = preg_replace('/^(use \w+;\s*)?SET timestamp=\d+;\s*/i', '', $sql);
        if ($sql === '' || stripos($sql, 'administrator command') !== false) return;
        if (preg_match('/^(FLUSH|SET GLOBAL)/i', $sql)) return;
        $slow_total++;
        $k = psc_perf_fingerprint(rtrim($sql, ';'));
        if (!isset($slow[$k])) {
            $slow[$k] = array('sql' => $k, 'count' => 0, 'total_s' => 0.0, 'max_s' => 0.0, 'lock_s' => 0.0,
                'rows_examined' => 0, 'rows_sent' => 0, 'example' => substr($sql, 0, 600));
        }
        $slow[$k]['count']++;
        $slow[$k]['total_s'] += $entry['time'];
        $slow[$k]['max_s'] = max($slow[$k]['max_s'], $entry['time']);
        $slow[$k]['lock_s'] += $entry['lock'];
        $slow[$k]['rows_examined'] = max($slow[$k]['rows_examined'], $entry['examined']);
        $slow[$k]['rows_sent'] = max($slow[$k]['rows_sent'], $entry['sent']);
    };
    while (($line = fgets($fh)) !== false) {
        if (strpos($line, '# Time:') === 0) {
            $flush($entry);
            $entry = array('time' => 0.0, 'lock' => 0.0, 'examined' => 0, 'sent' => 0, 'sql' => '');
            continue;
        }
        if ($entry === null) continue;
        if (strpos($line, '# Query_time:') === 0) {
            if (preg_match('/Query_time:\s*([\d.]+)/', $line, $m)) $entry['time'] = (float) $m[1];
            if (preg_match('/Lock_time:\s*([\d.]+)/', $line, $m)) $entry['lock'] = (float) $m[1];
            if (preg_match('/Rows_sent:\s*(\d+)/', $line, $m)) $entry['sent'] = (int) $m[1];
            if (preg_match('/Rows_examined:\s*(\d+)/', $line, $m)) $entry['examined'] = (int) $m[1];
            continue;
        }
        if ($line !== '' && $line[0] === '#') continue;
        $entry['sql'] .= $line;
    }
    $flush($entry);
    fclose($fh);
    foreach ($slow as &$s) {
        $s['total_s'] = round($s['total_s'], 4);
        $s['max_s'] = round($s['max_s'], 4);
        $s['lock_s'] = round($s['lock_s'], 4);
        $s['avg_ms'] = round($s['total_s'] / max(1, $s['count']) * 1000, 2);
    }
    unset($s);
    $slow = array_values($slow);
    usort($slow, function ($a, $b) { return $b['total_s'] <=> $a['total_s']; });
    $slow = array_slice($slow, 0, 30);
}

/* ------------------------------------------------------------------ */
/* Journal Apache (format psc_perf)                                   */
/* ------------------------------------------------------------------ */

$apache = array();
if (!empty($opts['apache']) && is_readable($opts['apache'])) {
    $fh = fopen($opts['apache'], 'r');
    $acc = array();
    while (($line = fgets($fh)) !== false) {
        // 2026-12-15T09:00:00 200 1234 56789 "GET /path" "label"
        if (!preg_match('/^\S+ (\d{3}) (\S+) (\d+) "(\S+) ([^"]*)" "([^"]*)"/', $line, $m)) continue;
        $path = $m[5];
        $label = $m[6] !== '' && $m[6] !== '-' ? $m[6] : (preg_match('/\.(css|js|png|jpe?g|svg|woff2?|ico|gif|webp)$/i', $path, $x) ? 'statique:' . strtolower($x[1]) : 'php');
        if (!isset($acc[$label])) $acc[$label] = array('ms' => array(), 'bytes' => 0, 'status' => array());
        $acc[$label]['ms'][] = (int) $m[3] / 1000;
        $acc[$label]['bytes'] += $m[2] === '-' ? 0 : (int) $m[2];
        $acc[$label]['status'][$m[1]] = ($acc[$label]['status'][$m[1]] ?? 0) + 1;
    }
    fclose($fh);
    foreach ($acc as $label => $a) {
        ksort($a['status']);
        $apache[$label] = array('count' => count($a['ms']), 'status' => $a['status'], 'ms' => psc_perf_stats($a['ms']), 'kb' => round($a['bytes'] / 1024, 1));
    }
    ksort($apache);
}

$out = array(
    'name'         => $name,
    'generated_at' => gmdate('c'),
    'probe_lines'  => $probe_lines,
    'probe'        => $probe,
    'slow_total'   => $slow_total,
    'slow'         => $slow,
    'apache'       => $apache,
);
$json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
if (!empty($opts['out'])) {
    if (!is_dir(dirname($opts['out']))) mkdir(dirname($opts['out']), 0775, true);
    file_put_contents($opts['out'], $json . "\n");
    fwrite(STDOUT, sprintf("%s : %d requêtes PHP, %d étiquettes, %d requêtes SQL lentes → %s\n", $name, $probe_lines, count($probe), $slow_total, $opts['out']));
} else {
    fwrite(STDOUT, $json . "\n");
}
