<?php
/**
 * Rapport markdown d'une mesure de la stack de performance, éventuellement
 * comparée à une mesure précédente.
 *
 *   php bin/perf-report.php --run=.cache/perf/results/apres [--avant=.cache/perf/results/avant]
 *
 * Lancé par bin/perf-stack.sh report [avant] (PHP en conteneur jetable).
 * Lit dans chaque dossier :
 *   k6-<scénario>.json    résumé k6 (tests/perf/k6/lib.js, summary())
 *   back-<nom>.json       sonde serveur et journal lent (bin/perf-collect.php)
 *   front-<profil>.json   mesures Playwright (tests/perf/front.perf.ts)
 * Écrit <run>/rapport.md et l'affiche.
 *
 * Avec --avant, chaque valeur est suivie de son écart à la mesure de
 * référence (« 412 (−18 %) ») ; un écart de moins de 5 % est affiché « ≈ ».
 */

if (PHP_SAPI !== 'cli') exit(1);

$opts = getopt('', array('run:', 'avant:'));
if (empty($opts['run']) || !is_dir($opts['run'])) {
    fwrite(STDERR, "Usage : php bin/perf-report.php --run=<dossier> [--avant=<dossier>]\n");
    exit(2);
}
$run = rtrim($opts['run'], '/');
$before = !empty($opts['avant']) && is_dir($opts['avant']) ? rtrim($opts['avant'], '/') : null;

/** @return array<string, array> fichiers JSON d'un dossier, par nom sans préfixe ni extension. */
function psc_report_load($dir, $prefix) {
    $out = array();
    foreach (glob($dir . '/' . $prefix . '-*.json') ?: array() as $file) {
        $data = json_decode((string) file_get_contents($file), true);
        if (is_array($data)) $out[substr(basename($file, '.json'), strlen($prefix) + 1)] = $data;
    }
    ksort($out);
    return $out;
}

function psc_report_num($v, $digits = 0) {
    if ($v === null || $v === '') return '—';
    return number_format((float) $v, $digits, ',', "\u{202F}");
}

/** Valeur et écart relatif à la référence (plus bas = mieux). */
function psc_report_cell($now, $ref, $digits = 0) {
    $txt = psc_report_num($now, $digits);
    if ($ref === null || $now === null || $ref === '' || $now === '') return $txt;
    $ref = (float) $ref;
    $now = (float) $now;
    if ($ref == 0.0) return $now == 0.0 ? "$txt (≈)" : $txt;
    $delta = ($now - $ref) / $ref * 100;
    if (abs($delta) < 5) return "$txt (≈)";
    return sprintf('%s (%s%d %%)', $txt, $delta > 0 ? '+' : '−', (int) round(abs($delta)));
}

function psc_report_get(array $a, array $path) {
    foreach ($path as $k) {
        if (!is_array($a) || !array_key_exists($k, $a)) return null;
        $a = $a[$k];
    }
    return $a;
}

function psc_report_table(array $head, array $rows) {
    if (!$rows) return "_Aucune donnée._\n";
    $out = '| ' . implode(' | ', $head) . " |\n";
    $out .= '|' . implode('|', array_map(function ($h, $i) { return $i === 0 ? ' --- ' : ' ---: '; }, $head, array_keys($head))) . "|\n";
    foreach ($rows as $r) {
        $out .= '| ' . implode(' | ', array_map(function ($c) { return str_replace('|', '\\|', (string) $c); }, $r)) . " |\n";
    }
    return $out;
}

$k6 = psc_report_load($run, 'k6');
$back = psc_report_load($run, 'back');
$front = psc_report_load($run, 'front');
$k6_ref = $before ? psc_report_load($before, 'k6') : array();
$back_ref = $before ? psc_report_load($before, 'back') : array();
$front_ref = $before ? psc_report_load($before, 'front') : array();

$md = '# Mesure de performance — ' . basename($run) . "\n\n";
$md .= '_Généré le ' . gmdate('d/m/Y H:i') . ' UTC' . ($before ? ', comparé à « ' . basename($before) . ' » (écart entre parenthèses, négatif = plus rapide)' : '') . "._\n\n";

/* ------------------------------------------------------------------ */
/* Charge (k6) et serveur, par étiquette                              */
/* ------------------------------------------------------------------ */

foreach ($k6 as $scenario => $data) {
    $ref = $k6_ref[$scenario] ?? null;
    $srv = $back[$scenario]['probe'] ?? array();
    $srv_ref = $back_ref[$scenario]['probe'] ?? array();
    $md .= "## Charge : $scenario\n\n";
    $vus = psc_report_get($data, array('metrics', 'vus_max', 'max'));
    $reqs = psc_report_get($data, array('metrics', 'http_reqs', 'count'));
    $rate = psc_report_get($data, array('metrics', 'http_reqs', 'rate'));
    $failed = psc_report_get($data, array('metrics', 'http_req_failed', 'rate'));
    $refus = psc_report_get($data, array('metrics', 'psc_refus_metier', 'count'));
    $md .= sprintf("%s utilisateurs virtuels au plus, %s requêtes (%s/s), %s %% d'échecs HTTP, %s refus métier.\n\n",
        psc_report_num($vus), psc_report_num($reqs), psc_report_num($rate, 1), psc_report_num($failed !== null ? $failed * 100 : null, 2), psc_report_num($refus ?? 0));

    $rows = array();
    foreach ($data['endpoints'] ?? array() as $ep => $m) {
        $d = $m['http_req_duration'] ?? null;
        $n = $m['http_reqs']['count'] ?? ($d['count'] ?? 0);
        if (!$d || !$n) continue;
        $r = $ref['endpoints'][$ep]['http_req_duration'] ?? null;
        $s = $srv[$ep] ?? null;
        $sr = $srv_ref[$ep] ?? null;
        $rows[] = array(
            "`$ep`", psc_report_num($n),
            psc_report_cell($d['med'] ?? null, $r['med'] ?? null),
            psc_report_cell($d['p(95)'] ?? null, $r['p(95)'] ?? null),
            psc_report_cell($d['p(99)'] ?? null, $r['p(99)'] ?? null),
            psc_report_num($d['max'] ?? null),
            psc_report_cell($s['ms']['p95'] ?? null, $sr['ms']['p95'] ?? null),
            psc_report_cell($s['queries']['avg'] ?? null, $sr['queries']['avg'] ?? null, 1),
            psc_report_num($s['queries']['max'] ?? null),
            psc_report_num(isset($s['mem_kb']['max']) ? $s['mem_kb']['max'] / 1024 : null, 1),
        );
    }
    $md .= psc_report_table(array('Étiquette', 'Requêtes', 'Médiane (ms)', 'p95 (ms)', 'p99 (ms)', 'Max (ms)', 'PHP p95 (ms)', 'SQL moy.', 'SQL max', 'Mém. max (Mo)'), $rows);
    $franchis = array_keys(array_filter($data['thresholds'] ?? array(), function ($v) { return $v === 'franchi'; }));
    if ($franchis) $md .= "\nSeuils franchis : " . implode(', ', array_map(function ($t) { return "`$t`"; }, $franchis)) . "\n";
    $md .= "\n";
}

/* ------------------------------------------------------------------ */
/* Serveur seul (mesures sans k6 : front, ou étiquettes non taggées)  */
/* ------------------------------------------------------------------ */

foreach ($back as $name => $data) {
    $probe = $data['probe'] ?? array();
    $ref = $back_ref[$name]['probe'] ?? array();
    if (isset($k6[$name]) || !$probe) continue;
    $md .= "## Serveur : $name\n\n";
    $rows = array();
    foreach ($probe as $label => $p) {
        $r = $ref[$label] ?? null;
        $rows[] = array("`$label`", psc_report_num($p['count'] ?? 0),
            psc_report_cell($p['ms']['p50'] ?? null, $r['ms']['p50'] ?? null),
            psc_report_cell($p['ms']['p95'] ?? null, $r['ms']['p95'] ?? null),
            psc_report_cell($p['queries']['avg'] ?? null, $r['queries']['avg'] ?? null, 1),
            psc_report_num($p['queries']['max'] ?? null),
            psc_report_num($p['db_ms']['p95'] ?? null, 1),
            psc_report_num(isset($p['mem_kb']['max']) ? $p['mem_kb']['max'] / 1024 : null, 1));
    }
    $md .= psc_report_table(array('Étiquette', 'Requêtes', 'PHP médiane (ms)', 'PHP p95 (ms)', 'SQL moy.', 'SQL max', 'Base p95 (ms)', 'Mém. max (Mo)'), $rows) . "\n";
}

/* ------------------------------------------------------------------ */
/* Front (Playwright)                                                 */
/* ------------------------------------------------------------------ */

foreach ($front as $profile => $data) {
    $ref = array();
    foreach ($front_ref[$profile]['results'] ?? array() as $r) $ref[$r['kind'] . '|' . $r['name']] = $r['median'];
    $md .= "## Front : $profile\n\n";
    $md .= sprintf("Médiane de %d mesures, cache %s%s.\n\n", (int) ($data['repeat'] ?? 0), $data['cache'] ?? '?',
        !empty($data['throttling']) ? ', processeur ×' . $data['throttling']['cpu'] . ' et réseau ' . $data['throttling']['network'] : '');
    $pages = array();
    $gestes = array();
    foreach ($data['results'] ?? array() as $r) {
        $m = $r['median'];
        $o = $ref[$r['kind'] . '|' . $r['name']] ?? array();
        if ($r['kind'] === 'page') {
            $pages[] = array($r['name'],
                psc_report_cell($m['ttfb'] ?? null, $o['ttfb'] ?? null), psc_report_cell($m['fcp'] ?? null, $o['fcp'] ?? null),
                psc_report_cell($m['lcp'] ?? null, $o['lcp'] ?? null), psc_report_num($m['cls'] ?? null, 3),
                psc_report_cell($m['tbt'] ?? null, $o['tbt'] ?? null), psc_report_cell($m['load'] ?? null, $o['load'] ?? null),
                psc_report_num($m['requests'] ?? null), psc_report_cell($m['kb'] ?? null, $o['kb'] ?? null));
        } else {
            $gestes[] = array($r['name'], psc_report_cell($m['ms'] ?? null, $o['ms'] ?? null, 1), $r['note'] ?? '');
        }
    }
    $md .= psc_report_table(array('Écran', 'TTFB (ms)', 'FCP (ms)', 'LCP (ms)', 'CLS', 'TBT (ms)', 'load (ms)', 'Requêtes', 'Poids (Ko)'), $pages) . "\n";
    if ($gestes) $md .= psc_report_table(array('Geste', 'Clic → affichage (ms)', 'Note'), $gestes) . "\n";

    // Poids par type, premier écran de chaque profil où il est disponible.
    $types = array();
    foreach ($data['results'] ?? array() as $r) {
        if ($r['kind'] !== 'page' || empty($r['runs'][0]['byType'])) continue;
        foreach ($r['runs'][0]['byType'] as $type => $t) {
            $types[$r['name']][$type] = sprintf('%d / %s Ko', $t['count'], psc_report_num($t['kb'], 1));
        }
    }
    if ($types) {
        $cols = array();
        foreach ($types as $t) $cols = array_unique(array_merge($cols, array_keys($t)));
        sort($cols);
        $rows = array();
        foreach ($types as $name => $t) {
            $row = array($name);
            foreach ($cols as $c) $row[] = $t[$c] ?? '—';
            $rows[] = $row;
        }
        $md .= "Requêtes et poids par type (première mesure) :\n\n" . psc_report_table(array_merge(array('Écran'), $cols), $rows) . "\n";
    }
}

/* ------------------------------------------------------------------ */
/* Étapes de la requête PHP (médianes)                                */
/* ------------------------------------------------------------------ */

foreach ($back as $name => $data) {
    $rows = array();
    $cols = array('mu', 'plugins', 'init', 'loaded', 'route', 'traitement');
    foreach ($data['probe'] ?? array() as $label => $p) {
        if (empty($p['phases'])) continue;
        $row = array("`$label`");
        foreach ($cols as $c) $row[] = isset($p['phases'][$c]) ? psc_report_num($p['phases'][$c], 1) : '—';
        $rows[] = $row;
    }
    if ($rows) {
        $md .= "## Étapes de la requête : $name\n\nMédiane de la durée de chaque étape (ms) : amorçage jusqu'à la sonde (mu), extensions chargées, init, wp_loaded, routage (admin_init ou template_redirect), puis traitement propre à l'écran.\n\n";
        $md .= psc_report_table(array('Étiquette', 'mu', 'plugins', 'init', 'loaded', 'route', 'traitement'), $rows) . "\n";
    }
}

/* ------------------------------------------------------------------ */
/* Requêtes répétées et temps en base (SAVEQUERIES)                   */
/* ------------------------------------------------------------------ */

foreach ($back as $name => $data) {
    $rows = array();
    $callers = array();
    foreach ($data['probe'] ?? array() as $label => $p) {
        foreach ($p['repeats'] ?? array() as $r) {
            $sql = strlen($r['sql']) > 120 ? substr($r['sql'], 0, 117) . '…' : $r['sql'];
            $rows[] = array("`$label`", '`' . str_replace('`', '', $sql) . '`', psc_report_num($r['n_avg'], 1), psc_report_num($r['n_max']), psc_report_num($r['ms_avg'], 1), $r['caller']);
        }
        foreach ($p['callers'] ?? array() as $c) {
            $callers[] = array("`$label`", $c['caller'], psc_report_num($c['n_avg'], 1), psc_report_num($c['ms_avg'], 1));
        }
    }
    if ($rows) {
        $md .= "## Requêtes répétées : $name\n\nFormes SQL exécutées au moins trois fois dans une même requête PHP (moyenne par requête) :\n\n";
        $md .= psc_report_table(array('Étiquette', 'Forme', 'Exécutions', 'Max', 'Durée (ms)', 'Appelant'), $rows) . "\n";
    }
    if ($callers) {
        $md .= "## Temps en base par fonction : $name\n\n";
        $md .= psc_report_table(array('Étiquette', 'Fonction', 'Requêtes', 'Durée (ms)'), $callers) . "\n";
    }
}

/* ------------------------------------------------------------------ */
/* Requêtes SQL lentes                                                */
/* ------------------------------------------------------------------ */

foreach ($back as $name => $data) {
    if (empty($data['slow'])) continue;
    $md .= "## Requêtes SQL lentes : $name\n\n";
    $md .= sprintf("%s requêtes au-dessus du seuil ; les 15 formes les plus coûteuses (temps cumulé) :\n\n", psc_report_num($data['slow_total'] ?? 0));
    $rows = array();
    foreach (array_slice($data['slow'], 0, 15) as $s) {
        $sql = strlen($s['sql']) > 160 ? substr($s['sql'], 0, 157) . '…' : $s['sql'];
        $rows[] = array('`' . str_replace('`', '', $sql) . '`', psc_report_num($s['count']), psc_report_num($s['total_s'], 2),
            psc_report_num($s['avg_ms'], 1), psc_report_num($s['max_s'] * 1000, 1), psc_report_num($s['rows_examined']));
    }
    $md .= psc_report_table(array('Forme', 'Nombre', 'Total (s)', 'Moy. (ms)', 'Max (ms)', 'Lignes examinées max'), $rows) . "\n";
}

if (!$k6 && !$back && !$front) {
    $md .= "_Aucun résultat dans ce dossier : bin/perf-stack.sh run <scénario> ou front d'abord._\n";
}

file_put_contents($run . '/rapport.md', $md);
fwrite(STDOUT, $md);
fwrite(STDERR, "Rapport écrit : $run/rapport.md\n");
