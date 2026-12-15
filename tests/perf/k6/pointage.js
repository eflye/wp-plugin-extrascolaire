// Pointage des intervenants : chaque utilisateur virtuel est un
// intervenant (codes exportés par le peuplement) qui déverrouille l'écran
// « Accès intervenants » puis pointe sa liste du jour.
//
//   bin/perf-stack.sh run pointage
//   INTERVENANTS=6 DURATION=10m bin/perf-stack.sh run pointage
//
// Une itération ≈ une minute d'usage réel : rechargement des données de
// la semaine (psc_sidscm_data), deux enfants pointés présents puis remis
// « à pointer » (psc_sidscm_toggle, données inchangées au final), un
// contact parent consulté une fois sur cinq (psc_sidscm_contacts).
// « Tous présents » (psc_sidscm_all_present) n'est appelé, une fois sur
// dix, qu'avec PERF_ALL_PRESENT=1 : il écrit des présences réelles sur
// toute la liste du jour, que le scénario ne défait pas.
//
// Rythme borné par la limitation de fréquence de l'extension, par
// adresse IP et par heure : data 60, toggle 300, contacts 60,
// déverrouillage 60. Chaque intervenant a sa propre adresse simulée ;
// le pas d'une minute (PACE, secondes) reste sous ces plafonds.
//
// Les jours pointables sont ceux de la semaine RÉELLE en cours : l'écran
// ignore l'horloge figée des tests. Un lancement un week-end ou pendant
// des vacances ne trouve rien à pointer (refus not_open comptés à part).

import { fail, sleep } from 'k6';
import exec from 'k6/execution';
import { BASE, readJson, get, ajax, think, localizedNonce, thresholdsFor, TREND_STATS, summary } from './lib.js';

const META = readJson('/seed/perf-seed.json');
const INTERVENANTS = META.intervenants || [];
const PAGE = META.sidscm_url || `${BASE}/`;
const PACE = Number(__ENV.PACE || 60);

const ENDPOINTS = ['front:sidscm', 'ajax:psc_sidscm_unlock', 'ajax:psc_sidscm_data', 'ajax:psc_sidscm_toggle',
  'ajax:psc_sidscm_contacts', 'ajax:psc_sidscm_all_present'];

export const options = {
  scenarios: {
    pointage: {
      executor: 'constant-vus',
      vus: Number(__ENV.INTERVENANTS || Math.max(1, INTERVENANTS.length)),
      duration: __ENV.DURATION || '5m',
    },
  },
  noCookiesReset: true,
  summaryTrendStats: TREND_STATS,
  thresholds: thresholdsFor(ENDPOINTS, { default: 800, 'ajax:psc_sidscm_unlock': 1500 }),
};

export function setup() {
  if (!INTERVENANTS.length) fail('Aucun intervenant exporté : bin/perf-stack.sh seed.');
}

let s = null; // { nonce, token }

function unlock() {
  const who = INTERVENANTS[(exec.vu.idInTest - 1) % INTERVENANTS.length];
  const page = get(PAGE, 'front:sidscm');
  const nonce = localizedNonce(page.body, 'PSC_SIDSCM');
  if (!nonce) { sleep(5); fail('Nonce PSC_SIDSCM introuvable : la page « Accès intervenants » existe-t-elle ?'); }
  think(2, 5);
  const r = ajax('psc_sidscm_unlock', { nonce, intervenant_id: who.id, code: who.code });
  if (!r.json || !r.json.success) { sleep(PACE); fail(`Déverrouillage refusé pour ${who.id} (HTTP ${r.res.status}).`); }
  s = { nonce, token: r.json.data.session_token };
}

function call(action, body) {
  const r = ajax(action, Object.assign({ nonce: s.nonce, session_token: s.token }, body));
  if (r.res.status === 403 && r.json && r.json.data && r.json.data.code === 'auth') {
    s = null;
    return null;
  }
  return r.json && r.json.success ? r.json.data : null;
}

export default function () {
  const started = Date.now();
  if (!s) unlock();

  const data = call('psc_sidscm_data', {});
  if (!s || !data) { sleep(PACE); return; }
  const days = data.days || {};
  const jours = Object.keys(days);
  const todayJour = jours.find((j) => days[j] === data.today);
  const jour = todayJour || (jours.length ? jours[Math.floor(Math.random() * jours.length)] : null);
  think(3, 8);

  if (jour) {
    const svc = ['GM', 'CANT', 'GS'][Math.floor(Math.random() * 3)];
    const list = (data.children || []).filter((c) => Array.isArray(c[svc]) && c[svc].includes(jour));
    for (let i = 0; i < 2 && list.length; i++) {
      const c = list.splice(Math.floor(Math.random() * list.length), 1)[0];
      call('psc_sidscm_toggle', { child_id: c.id, jour_date: days[jour], service: svc, state: 'present', time: '' });
      if (!s) break;
      think(1, 3);
      call('psc_sidscm_toggle', { child_id: c.id, jour_date: days[jour], service: svc, state: 'none', time: '' });
      if (!s) break;
      think(1, 3);
      if (Math.random() < 0.2) {
        call('psc_sidscm_contacts', { child_id: c.id });
        think(2, 4);
      }
    }
    if (s && __ENV.PERF_ALL_PRESENT === '1' && Math.random() < 0.1) {
      call('psc_sidscm_all_present', { jour_date: days[jour], service: svc, time: '' });
    }
  }

  // Pas d'une minute par itération, pauses comprises.
  const left = PACE - (Date.now() - started) / 1000;
  if (left > 0) sleep(left);
}

export const handleSummary = summary('pointage');
