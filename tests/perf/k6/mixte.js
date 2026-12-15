// Matinée chargée : pic de réservations des familles, secrétaire au
// backoffice et intervenants au pointage, en même temps. Les trois
// parcours sont ceux des scénarios séparés (même code, mêmes étiquettes).
//
//   bin/perf-stack.sh run mixte
//   VUS=100 SECRETAIRES=2 INTERVENANTS=6 DURATION=10m bin/perf-stack.sh run mixte

import familles from './reservations.js';
import secretaire from './mairie.js';
import intervenant from './pointage.js';
import { readJson, thresholdsFor, TREND_STATS, summary } from './lib.js';

const META = readJson('/seed/perf-seed.json');
const VUS = Number(__ENV.VUS || 75);
const DURATION = __ENV.DURATION || '5m';
const TAB = META.planning_tab || 'cantine2';

const ENDPOINTS = [
  'front:lien_magique', `front:${TAB}`, 'front:dashboard', 'front:factures', 'ajax:psc_load_month',
  'ajax:psc_toggle_exception', 'ajax:psc_toggle_pattern', 'ajax:psc_confirm',
  'wp-login', 'admin:psc_dashboard', 'admin:psc_inscriptions', 'admin:psc_school_calendar_v2',
  'admin:psc_comptes_familles', 'admin:psc_parents', 'admin:psc_parents_fiche', 'admin:psc_factures',
  'admin:psc_conversations', 'admin:psc_supplier_orders', 'admin:psc_audit', 'ajax:psc_cal_v2_preview_close_day',
  'front:sidscm', 'ajax:psc_sidscm_unlock', 'ajax:psc_sidscm_data', 'ajax:psc_sidscm_toggle', 'ajax:psc_sidscm_contacts',
];

export const options = {
  scenarios: {
    familles: {
      executor: 'ramping-vus',
      exec: 'famillesExec',
      startVUs: 0,
      stages: [
        { duration: __ENV.RAMP || '1m', target: VUS },
        { duration: DURATION, target: VUS },
        { duration: '30s', target: 0 },
      ],
      gracefulRampDown: '30s',
    },
    mairie: {
      executor: 'constant-vus',
      exec: 'mairieExec',
      vus: Number(__ENV.SECRETAIRES || 2),
      duration: DURATION,
      startTime: __ENV.RAMP || '1m',
    },
    pointage: {
      executor: 'constant-vus',
      exec: 'pointageExec',
      vus: Number(__ENV.INTERVENANTS || Math.max(1, (META.intervenants || []).length)),
      duration: DURATION,
      startTime: __ENV.RAMP || '1m',
    },
  },
  noCookiesReset: true,
  summaryTrendStats: TREND_STATS,
  thresholds: thresholdsFor(ENDPOINTS, {
    default: 1000,
    'front:lien_magique': 1500,
    'ajax:psc_confirm': 2000,
    'wp-login': 1500,
    'admin:psc_audit': 2500,
    'ajax:psc_sidscm_unlock': 1500,
  }),
};

// Les identifiants de VU de k6 sont globaux au test : un intervenant ou
// une secrétaire réutilise un foyer ou un code « décalé », sans effet sur
// la mesure (chaque parcours choisit son élément modulo sa liste).
export function famillesExec() { familles(); }
export function mairieExec() { secretaire(); }
export function pointageExec() { intervenant(); }

export const handleSummary = summary('mixte');
