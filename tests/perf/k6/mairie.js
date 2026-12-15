// Matinée de la mairie : la secrétaire (et un ou deux collègues) ouvre le
// backoffice et enchaîne les écrans du quotidien, pendant que les familles
// réservent (scénario mixte) ou seule (ce scénario).
//
//   bin/perf-stack.sh run mairie
//   SECRETAIRES=3 DURATION=10m bin/perf-stack.sh run mairie
//
// Connexion WordPress (cookie) une fois par utilisateur virtuel, puis en
// boucle : tableau de bord, présences déclarées, calendrier du mois (et
// l'aperçu AJAX de fermeture d'un jour ouvert, en lecture seule), familles,
// fiche d'une famille, factures du mois précédent, échanges, commande
// fournisseur, journal d'audit. Lecture seule : aucune donnée modifiée.
//
// Variables : SECRETAIRES (2), DURATION (5m), THINK (1).

import { fail, sleep } from 'k6';
import { BASE, readJson, get, post, ajax, think, localizedNonce, thresholdsFor, TREND_STATS, summary } from './lib.js';

const META = readJson('/seed/perf-seed.json');
const FAMILIES = readJson('/seed/families.json');
const ADMIN = `${BASE}/wp-admin/admin.php`;

const PAGES = ['psc_dashboard', 'psc_inscriptions', 'psc_school_calendar_v2', 'psc_comptes_familles', 'psc_parents',
  'psc_factures', 'psc_conversations', 'psc_supplier_orders', 'psc_audit'];
const ENDPOINTS = ['wp-login'].concat(PAGES.map((p) => `admin:${p}`), ['admin:psc_parents_fiche', 'ajax:psc_cal_v2_preview_close_day']);

export const options = {
  scenarios: {
    mairie: {
      executor: 'constant-vus',
      vus: Number(__ENV.SECRETAIRES || 2),
      duration: __ENV.DURATION || '5m',
    },
  },
  noCookiesReset: true,
  summaryTrendStats: TREND_STATS,
  thresholds: thresholdsFor(ENDPOINTS, { default: 1500, 'admin:psc_audit': 2500, 'wp-login': 1500 }),
};

let logged = false;

function login() {
  // Premier passage : cookie de test posé par wp-login.php.
  get(`${BASE}/wp-login.php`, 'wp-login');
  const res = post(`${BASE}/wp-login.php`, {
    log: (META.admin && META.admin.login) || 'admin',
    pwd: (META.admin && META.admin.password) || 'admin',
    'wp-submit': 'Se connecter',
    redirect_to: `${ADMIN}?page=psc_dashboard`,
    testcookie: '1',
  }, 'wp-login', { redirects: 0 });
  if (res.status !== 302) {
    sleep(5);
    fail(`Connexion administrateur refusée (HTTP ${res.status}).`);
  }
  logged = true;
}

function page(slug, query = '', endpoint = `admin:${slug}`) {
  const res = get(`${ADMIN}?page=${slug}${query}`, endpoint);
  if (res.status === 200 && /id="loginform"|wp-login\.php\?redirect_to/.test(res.url + (res.body || '').slice(0, 2000))) {
    logged = false; // cookie perdu
  }
  return res;
}

function previousMonth() {
  const [y, m] = META.current_month.split('-').map(Number);
  const d = new Date(Date.UTC(y, m - 2, 1));
  return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
}

export default function () {
  if (!logged) login();

  page('psc_dashboard');
  think(3, 8);
  page('psc_inscriptions');
  think(3, 8);

  const cal = page('psc_school_calendar_v2', `&month=${META.current_month}`);
  const nonce = localizedNonce(cal.body, 'PSC_CAL_V2');
  // Jours ouverts du mois affiché : attribut data-date des cases ouvertes.
  const open = [];
  const re = /data-date="(\d{4}-\d{2}-\d{2})" data-status="open"/g;
  let m;
  while ((m = re.exec(cal.body || '')) !== null) open.push(m[1]);
  if (nonce && open.length) {
    think(2, 4);
    ajax('psc_cal_v2_preview_close_day', { nonce, date: open[Math.floor(Math.random() * open.length)] });
  }
  think(3, 8);

  page('psc_comptes_familles');
  think(2, 5);
  page('psc_parents');
  think(2, 5);
  const f = FAMILIES[Math.floor(Math.random() * FAMILIES.length)];
  page('psc_parents', `&edit=${f.id}`, 'admin:psc_parents_fiche');
  think(5, 10);

  page('psc_factures', `&mois=${previousMonth()}`);
  think(5, 10);
  page('psc_conversations');
  think(3, 6);
  page('psc_supplier_orders');
  think(3, 6);
  page('psc_audit');
  think(5, 10);

}

export const handleSummary = summary('mairie');
