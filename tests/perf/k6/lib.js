// Outils communs des scénarios k6 de la stack de performance.
//
// Lancés par bin/perf-stack.sh run <scénario>, dans l'image grafana/k6 :
//   /scripts  ce dossier (lecture seule)
//   /seed     export de bin/seed-perf.php (families.json, perf-seed.json)
//   /out      dossier des résultats du libellé (k6-<scénario>.json)
//
// Étiquettes : chaque requête porte un tag `endpoint` identique à
// l'étiquette de la sonde serveur (tests/perf/stack/mu-plugins/
// psc-perf-probe.php) — ajax:<action>, admin:<page>, front:<onglet>… —
// et l'envoie dans l'en-tête X-Psc-Perf, pour que bin/perf-report.php
// rapproche durée vue du client et travail du serveur.

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter, Rate } from 'k6/metrics';

export const BASE = (__ENV.BASE_URL || 'http://localhost:8082').replace(/\/$/, '');
export const OUT = __ENV.PERF_OUT || '/out';
export const AJAX = `${BASE}/wp-admin/admin-ajax.php`;

/** Refus métier attendus (jour verrouillé, prestation fermée…) : comptés à part, pas en erreur. */
export const refusals = new Counter('psc_refus_metier');
/** Requêtes en échec réel (5xx, réponse illisible, 429 imprévu). */
export const failures = new Rate('psc_echecs');

export function readJson(path) {
  return JSON.parse(open(path));
}

/** Pause « humaine » entre deux gestes (THINK=0 pour la supprimer). */
export function think(min = 1, max = 3) {
  const factor = __ENV.THINK !== undefined ? Number(__ENV.THINK) : 1;
  if (factor <= 0) return;
  sleep((min + Math.random() * (max - min)) * factor);
}

/**
 * Adresse IP propre à l'utilisateur virtuel, transmise en X-Forwarded-For
 * (lue par psc_client_ip() via PSC_CLIENT_IP_HEADER dans la stack de
 * performance) : chaque famille a ses propres seaux de limitation, comme
 * en production. Le deuxième octet change à chaque lancement pour ne pas
 * hériter des compteurs (transients d'une heure) du lancement précédent.
 */
const RUN_OCTET = Math.floor(Date.now() / 1000 / 60) % 250;
export function vuIp(offset = 0) {
  const n = __VU + offset;
  return `10.${RUN_OCTET}.${Math.floor(n / 250) % 250}.${(n % 250) + 1}`;
}

/** Paramètres d'une requête étiquetée. */
export function params(endpoint, extra = {}) {
  const headers = Object.assign({ 'X-Psc-Perf': endpoint, 'X-Forwarded-For': vuIp() }, extra.headers || {});
  return Object.assign({}, extra, { headers, tags: Object.assign({ endpoint }, extra.tags || {}) });
}

/**
 * Codes HTTP attendus d'une écriture : 200, et les refus métier
 * (400 invalide / hors jour, 403 verrouillé / session, 404 introuvable)
 * qui ne sont pas des erreurs de performance. 429 et 5xx restent des
 * échecs (http_req_failed).
 */
export const WRITE_STATUSES = http.expectedStatuses(200, 400, 403, 404);

export function get(url, endpoint, extra = {}) {
  const res = http.get(url, params(endpoint, extra));
  track(res, endpoint);
  return res;
}

export function post(url, body, endpoint, extra = {}) {
  const res = http.post(url, body, params(endpoint, extra));
  track(res, endpoint);
  return res;
}

/** Appel admin-ajax.php ; renvoie le JSON (ou null). */
export function ajax(action, body, extra = {}) {
  const endpoint = `ajax:${action}`;
  const res = post(AJAX, Object.assign({ action }, body), endpoint,
    Object.assign({ responseCallback: WRITE_STATUSES }, extra));
  let json = null;
  try { json = res.json(); } catch (e) { json = null; }
  if (res.status !== 200 && res.status < 500 && res.status !== 429) {
    refusals.add(1, { endpoint, code: json && json.data && json.data.code ? String(json.data.code) : String(res.status) });
  }
  return { res, json };
}

function track(res, endpoint) {
  const bad = res.status === 0 || res.status >= 500 || res.status === 429;
  failures.add(bad, { endpoint });
  check(res, { [`${endpoint} répond`]: () => !bad }, { endpoint });
}

/** Nonces du portail famille (wp_localize_script 'PSC'). */
export function portalNonces(html) {
  const block = /var PSC = (\{.*?\});\s*\n/s.exec(html || '');
  if (!block) return null;
  const nonce = /"nonce":"([0-9a-f]+)"/.exec(block[1]);
  const parent = /"parent_nonce":"([0-9a-f]*)"/.exec(block[1]);
  if (!nonce || !parent || parent[1] === '') return null;
  return { nonce: nonce[1], parent_nonce: parent[1] };
}

/** Nonce d'un objet localisé (PSC_SIDSCM, PSC_CAL_V2…). */
export function localizedNonce(html, objectName) {
  const re = new RegExp(`var ${objectName} = \\{[^\\n]*?"nonce":"([0-9a-f]+)"`);
  const m = re.exec(html || '');
  return m ? m[1] : null;
}

/** Durées récapitulées : p(99) et count servent au rapport. */
export const TREND_STATS = ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max', 'count'];

/**
 * Seuils par étiquette : un seuil sur un sous-ensemble taggé force k6 à
 * calculer la métrique de ce sous-ensemble, que le résumé JSON reprend.
 */
export function thresholdsFor(endpoints, p95ms) {
  const t = {
    http_req_failed: ['rate<0.01'],
    psc_echecs: ['rate<0.01'],
  };
  for (const ep of endpoints) {
    const limit = typeof p95ms === 'object' ? (p95ms[ep] || p95ms.default) : p95ms;
    t[`http_req_duration{endpoint:${ep}}`] = [`p(95)<${limit}`];
    t[`http_reqs{endpoint:${ep}}`] = ['count>=0'];
  }
  return t;
}

/**
 * Résumé JSON maison (sans jslib distante) : métriques globales et sous-
 * métriques par étiquette, seuils franchis ou non.
 */
export function summary(scenario) {
  // PERF_RUN nomme la mesure (reservations-50vu…) : plusieurs passages
  // d'un même scénario coexistent sous un libellé.
  const name = __ENV.PERF_RUN || scenario;
  return function (data) {
    const out = { scenario, run: name, label: __ENV.PERF_LABEL || '', generated_at: new Date().toISOString(),
      state: data.state, endpoints: {}, metrics: {}, thresholds: {} };
    for (const [key, m] of Object.entries(data.metrics)) {
      const sub = /^(\w+)\{endpoint:([^}]+)\}$/.exec(key);
      if (sub) {
        const ep = sub[2];
        out.endpoints[ep] = out.endpoints[ep] || {};
        out.endpoints[ep][sub[1]] = m.values;
      } else {
        out.metrics[key] = m.values;
      }
      if (m.thresholds) {
        for (const [expr, t] of Object.entries(m.thresholds)) out.thresholds[`${key} ${expr}`] = !t.ok ? 'franchi' : 'ok';
      }
    }
    const lines = [`Scénario ${name} — ${Object.keys(out.endpoints).length} étiquettes`];
    for (const [ep, v] of Object.entries(out.endpoints).sort()) {
      const d = v.http_req_duration;
      if (!d) continue;
      lines.push(`  ${ep.padEnd(42)} n=${String((v.http_reqs && v.http_reqs.count) || d.count || 0).padStart(6)}  med=${d.med.toFixed(0).padStart(5)} ms  p95=${d['p(95)'].toFixed(0).padStart(5)} ms  max=${d.max.toFixed(0).padStart(6)} ms`);
    }
    const franchis = Object.entries(out.thresholds).filter(([, v]) => v === 'franchi').map(([k]) => k);
    if (franchis.length) lines.push(`Seuils franchis : ${franchis.join(', ')}`);
    return {
      [`${OUT}/k6-${name}.json`]: JSON.stringify(out, null, 2),
      stdout: lines.join('\n') + '\n',
    };
  };
}
