// Pic de réservations : les familles ouvrent leur lien de connexion et
// modifient le planning (soir d'ouverture des inscriptions, veille de
// rentrée). Un utilisateur virtuel = un foyer de l'export du peuplement.
//
//   bin/perf-stack.sh run reservations
//   VUS=100 DURATION=10m bin/perf-stack.sh run reservations
//
// Parcours d'une itération (un foyer) :
//   1. lien de connexion (une fois par utilisateur virtuel, puis à chaque
//      session perdue) — GET /?psc_pid=…&psc_token=…, redirection, cookie ;
//   2. onglet Planning (cantine2) : HTML + nonces du portail ;
//   3. psc_load_month sur deux mois de l'année ;
//   4. bascule d'une case déclarée, ouverte et non verrouillée : retrait
//      puis remise (psc_toggle_exception), données inchangées au final ;
//   5. une fois sur cinq : retrait et remise d'un jour du rythme
//      (psc_toggle_pattern) ;
//   6. une fois sur dix : tableau de bord, Factures ; une fois sur trente :
//      « Valider et recevoir mon planning » (psc_confirm, e-mail coupé).
//
// Variables : VUS (75), DURATION (5m), RAMP (1m), THINK (1 = pauses de 1 à
// 3 s ; 0 = aucune).

import { fail, sleep } from 'k6';
import exec from 'k6/execution';
import { BASE, readJson, get, ajax, think, portalNonces, thresholdsFor, TREND_STATS, summary } from './lib.js';

const FAMILIES = readJson('/seed/families.json');
const META = readJson('/seed/perf-seed.json');
const VUS = Number(__ENV.VUS || 75);
const PORTAL_RAW = META.form_page_url || `${BASE}/`;
const PORTAL = PORTAL_RAW.endsWith('/') ? PORTAL_RAW : `${PORTAL_RAW}/`;
const TAB = META.planning_tab || 'cantine2';

const ENDPOINTS = ['front:lien_magique', `front:${TAB}`, 'front:dashboard', 'front:factures', 'ajax:psc_load_month',
  'ajax:psc_toggle_exception', 'ajax:psc_toggle_pattern', 'ajax:psc_confirm'];

export const options = {
  scenarios: {
    reservations: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: __ENV.RAMP || '1m', target: VUS },
        { duration: __ENV.DURATION || '5m', target: VUS },
        { duration: '30s', target: 0 },
      ],
      gracefulRampDown: '30s',
    },
  },
  noCookiesReset: true,
  summaryTrendStats: TREND_STATS,
  thresholds: thresholdsFor(ENDPOINTS, {
    default: 800,
    'front:lien_magique': 1500,
    'ajax:psc_confirm': 2000,
  }),
};

export function setup() {
  if (!FAMILIES.length) fail('Aucun foyer exporté : bin/perf-stack.sh seed.');
  if (FAMILIES.length < VUS) console.warn(`${FAMILIES.length} foyers pour ${VUS} utilisateurs virtuels : des foyers seront partagés.`);
}

let session = null; // { family, nonces }

function family() {
  return FAMILIES[(exec.vu.idInTest - 1) % FAMILIES.length];
}

function login() {
  const f = family();
  const url = `${PORTAL}?psc_pid=${f.id}&psc_token=${f.token}`;
  const res = get(url, 'front:lien_magique', { redirects: 5 });
  if (res.status !== 200 || /psc_msg=(bad|expired)_token/.test(res.url)) {
    sleep(5); // pas de boucle serrée sur un lien refusé
    fail(`Lien de connexion refusé pour le foyer ${f.id} (${res.url}) : bin/perf-stack.sh tokens`);
  }
  session = { family: f, nonces: null };
}

function openPlanning() {
  const res = get(`${PORTAL}?psc_tab=${TAB}`, `front:${TAB}`);
  const nonces = portalNonces(res.body);
  if (!nonces) return false;
  session.nonces = nonces;
  return true;
}

function call(action, body) {
  const r = ajax(action, Object.assign({}, session.nonces, body));
  if (r.res.status === 403 && r.json && r.json.data && r.json.data.code === 'auth') {
    session = null; // session perdue : nouveau lien à l'itération suivante
    return null;
  }
  return r.json && r.json.success ? r.json.data : null;
}

/** Une case (date, prestation) déclarée, ouverte, non verrouillée. */
function pickCell(state, kinds) {
  const cells = state && state.cells ? state.cells : {};
  const candidates = [];
  for (const [date, day] of Object.entries(cells)) {
    if (!day || day.locked || !day.services) continue;
    for (const [svc, c] of Object.entries(day.services)) {
      if (!c.declared || c.closed || c.locked) continue;
      if (kinds && !kinds.includes(c.origin)) continue;
      candidates.push({ date, svc, weekday: day.weekday });
    }
  }
  return candidates.length ? candidates[Math.floor(Math.random() * candidates.length)] : null;
}

export default function () {
  if (!session) login();
  if (!session.nonces && !openPlanning()) { session = null; return; }
  think(1, 3);

  const child = session.family.children[Math.floor(Math.random() * session.family.children.length)];
  const months = META.months || [];
  const current = META.current_month;
  const idx = Math.max(0, months.indexOf(current));
  const month = months.length ? months[Math.min(months.length - 1, idx + Math.floor(Math.random() * 2))] : current;

  let data = call('psc_load_month', { child_id: child.id, month });
  if (!session) return;
  think(1, 3);
  if (months.length > idx + 2) {
    call('psc_load_month', { child_id: child.id, month: months[idx + 2] });
    if (!session) return;
    think(1, 2);
  }

  const cell = data ? pickCell(data.state) : null;
  if (cell) {
    data = call('psc_toggle_exception', { child_id: child.id, date: cell.date, service_code: cell.svc, checked: '0' });
    if (!session) return;
    think(1, 2);
    call('psc_toggle_exception', { child_id: child.id, date: cell.date, service_code: cell.svc, checked: '1' });
    if (!session) return;
    think(1, 2);
  }

  if (Math.random() < 0.2 && data) {
    const p = pickCell(data.state, ['pattern']);
    if (p) {
      call('psc_toggle_pattern', { child_id: child.id, weekday: p.weekday, service_code: p.svc, checked: '0' });
      if (!session) return;
      think(1, 2);
      call('psc_toggle_pattern', { child_id: child.id, weekday: p.weekday, service_code: p.svc, checked: '1' });
      if (!session) return;
      think(1, 2);
    }
  }

  if (Math.random() < 0.1) {
    get(`${PORTAL}?psc_tab=dashboard`, 'front:dashboard');
    think(1, 3);
    get(`${PORTAL}?psc_tab=factures`, 'front:factures');
    think(1, 3);
  }
  if (Math.random() < 1 / 30) {
    call('psc_confirm', {});
    think(1, 2);
  }
}

export const handleSummary = summary('reservations');
