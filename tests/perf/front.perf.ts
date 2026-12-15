import { test, type Page, type CDPSession, type BrowserContext } from '@playwright/test';
import * as fs from 'node:fs';
import * as path from 'node:path';

/**
 * Mesure front de la stack de performance (:8082), profils « bureau » et
 * « mobile » (tests/perf/playwright.perf.config.ts). Lancée par
 * bin/perf-stack.sh front, jamais par la suite normale.
 *
 * Pour chaque écran : TTFB, FCP, LCP, CLS, TBT (tâches longues après le
 * FCP, jusqu'à la fin de la mesure), DOMContentLoaded, load, nombre et
 * poids transféré des requêtes par type de ressource. Pour chaque geste :
 * latence clic → mise à jour visible, mesurée DANS la page
 * (performance.now() autour du clic, MutationObserver jusqu'à l'état
 * attendu), aller-retour AJAX compris.
 *
 * Chaque mesure est répétée PERF_REPEAT fois (3) après un passage de
 * chauffe non compté ; le rapport retient la médiane. Cache du navigateur
 * coupé par défaut (visite « à froid ») ; PERF_CACHE=1 le garde.
 *
 * Mobile : processeur ralenti ×4 et réseau « Fast 3G » de Lighthouse
 * (562,5 ms de latence, 1,6 Mbit/s descendant, 750 kbit/s montant, ×0,9),
 * appliqués par CDP.
 *
 * Les gestes mesurés écrivent puis défont : une case du planning est
 * retirée puis remise, la popin d'annulation est refermée sans envoi, la
 * fermeture d'un jour au calendrier est annulée avant confirmation, un
 * pointage « présent » est remis « à pointer ».
 *
 * Sortie : <PERF_OUT>/front-<profil>.json.
 */

type Seed = {
  form_page_url: string;
  sidscm_url: string;
  admin: { login: string; password: string };
  current_month: string;
  planning_tab: string;
  front_family: { id: number; token: string; children: { id: number; prenom: string }[] } | null;
  intervenants: { id: string; nom: string; code: string }[];
};

type PageMetrics = {
  ttfb: number | null;
  fcp: number | null;
  lcp: number | null;
  cls: number;
  tbt: number;
  dcl: number | null;
  load: number | null;
  requests: number;
  kb: number;
  byType: Record<string, { count: number; kb: number }>;
};

type Result = { kind: 'page' | 'geste'; name: string; runs: (PageMetrics | { ms: number })[]; median: Record<string, number | null>; note?: string };

const SEED_FILE = process.env.PSC_PERF_SEED || path.resolve(__dirname, '../../.cache/perf/seed/perf-seed.json');
const OUT_DIR = process.env.PERF_OUT || path.resolve(__dirname, '../../.cache/perf/results/courant');
const REPEAT = Math.max(1, Number(process.env.PERF_REPEAT || 3));
const KEEP_CACHE = process.env.PERF_CACHE === '1';

function readSeed(): Seed {
  if (!fs.existsSync(SEED_FILE)) {
    throw new Error(`Export du peuplement introuvable (${SEED_FILE}) : bin/perf-stack.sh seed`);
  }
  return JSON.parse(fs.readFileSync(SEED_FILE, 'utf8')) as Seed;
}

/* ------------------------------------------------------------------ */
/* Observateurs installés dans chaque page                            */
/* ------------------------------------------------------------------ */

const OBSERVERS = `(() => {
  const m = window.__pscPerf = { fcp: null, lcp: null, shifts: [], longtasks: [] };
  const obs = (type, cb) => { try { new PerformanceObserver((l) => l.getEntries().forEach(cb)).observe({ type, buffered: true }); } catch (e) {} };
  obs('paint', (e) => { if (e.name === 'first-contentful-paint') m.fcp = e.startTime; });
  obs('largest-contentful-paint', (e) => { m.lcp = e.renderTime || e.loadTime || e.startTime; });
  obs('layout-shift', (e) => { if (!e.hadRecentInput) m.shifts.push([e.startTime, e.value]); });
  obs('longtask', (e) => { m.longtasks.push([e.startTime, e.duration]); });
})();`;

/** Lecture des observateurs : CLS en fenêtres de session (1 s d'écart, 5 s max), TBT après le FCP. */
async function readVitals(page: Page): Promise<Omit<PageMetrics, 'requests' | 'kb' | 'byType'>> {
  return page.evaluate(() => {
    const w = window as unknown as { __pscPerf?: { fcp: number | null; lcp: number | null; shifts: [number, number][]; longtasks: [number, number][] } };
    const m = w.__pscPerf || { fcp: null, lcp: null, shifts: [], longtasks: [] };
    let cls = 0;
    let win = 0;
    let first = -1;
    let last = -1;
    for (const [t, v] of m.shifts) {
      if (first < 0 || t - last > 1000 || t - first > 5000) { first = t; win = 0; }
      win += v;
      last = t;
      cls = Math.max(cls, win);
    }
    const from = m.fcp || 0;
    let tbt = 0;
    for (const [start, duration] of m.longtasks) {
      if (start + duration <= from) continue;
      const counted = start < from ? duration - (from - start) : duration;
      tbt += Math.max(0, counted - 50);
    }
    const nav = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined;
    return {
      ttfb: nav ? Math.round(nav.responseStart) : null,
      fcp: m.fcp !== null ? Math.round(m.fcp) : null,
      lcp: m.lcp !== null ? Math.round(m.lcp) : null,
      cls: Math.round(cls * 10000) / 10000,
      tbt: Math.round(tbt),
      dcl: nav ? Math.round(nav.domContentLoadedEventEnd) : null,
      load: nav ? Math.round(nav.loadEventEnd) : null,
    };
  });
}

/* ------------------------------------------------------------------ */
/* Réseau : requêtes et octets transférés par type (CDP)              */
/* ------------------------------------------------------------------ */

class NetworkLog {
  private types = new Map<string, string>();
  private bytes = new Map<string, number>();

  constructor(cdp: CDPSession) {
    cdp.on('Network.responseReceived', (e: { requestId: string; type?: string }) => {
      this.types.set(e.requestId, (e.type || 'Other').toLowerCase());
    });
    cdp.on('Network.loadingFinished', (e: { requestId: string; encodedDataLength: number }) => {
      this.bytes.set(e.requestId, e.encodedDataLength || 0);
    });
  }

  reset(): void {
    this.types.clear();
    this.bytes.clear();
  }

  summary(): Pick<PageMetrics, 'requests' | 'kb' | 'byType'> {
    const byType: Record<string, { count: number; kb: number }> = {};
    let total = 0;
    for (const [id, type] of this.types) {
      const b = this.bytes.get(id) || 0;
      total += b;
      byType[type] = byType[type] || { count: 0, kb: 0 };
      byType[type].count++;
      byType[type].kb = Math.round((byType[type].kb + b / 1024) * 10) / 10;
    }
    return { requests: this.types.size, kb: Math.round(total / 102.4) / 10, byType };
  }
}

/* ------------------------------------------------------------------ */
/* Mesures                                                            */
/* ------------------------------------------------------------------ */

function median(values: (number | null)[]): number | null {
  const v = values.filter((x): x is number => typeof x === 'number').sort((a, b) => a - b);
  if (!v.length) return null;
  const mid = Math.floor(v.length / 2);
  return v.length % 2 ? v[mid] : Math.round(((v[mid - 1] + v[mid]) / 2) * 100) / 100;
}

class Bench {
  readonly results: Result[] = [];
  private net: NetworkLog;

  constructor(private page: Page, cdp: CDPSession) {
    this.net = new NetworkLog(cdp);
  }

  /** Chargement complet d'une URL : chauffe, puis REPEAT mesures. */
  async load(name: string, url: string, ready?: string): Promise<void> {
    const runs: PageMetrics[] = [];
    for (let i = 0; i <= REPEAT; i++) {
      this.net.reset();
      await this.page.goto(url, { waitUntil: 'load' });
      if (ready) await this.page.locator(ready).first().waitFor({ state: 'attached' });
      await this.page.waitForLoadState('networkidle').catch(() => undefined);
      await this.page.waitForTimeout(500); // LCP / décalages tardifs
      const vitals = await readVitals(this.page);
      if (i > 0) runs.push({ ...vitals, ...this.net.summary() });
    }
    this.push('page', name, runs, ['ttfb', 'fcp', 'lcp', 'cls', 'tbt', 'dcl', 'load', 'requests', 'kb']);
  }

  /**
   * Geste mesuré dans la page : clic sur `click`, attente de `done`
   * (sélecteur CSS qui doit correspondre à un élément visible). `undo`
   * remet l'écran dans son état initial entre deux mesures.
   */
  async gesture(name: string, prepare: () => Promise<{ click: string; done: string } | null>, undo: () => Promise<void>): Promise<void> {
    const runs: { ms: number }[] = [];
    let note: string | undefined;
    for (let i = 0; i <= REPEAT; i++) {
      const target = await prepare();
      if (!target) { note = 'aucun élément à mesurer sur cet écran (données du peuplement ?)'; break; }
      const ms = await this.page.evaluate(({ click, done }) => new Promise<number>((resolve, reject) => {
        const el = document.querySelector(click) as HTMLElement | null;
        if (!el) { reject(new Error(`introuvable : ${click}`)); return; }
        const visible = () => {
          const d = document.querySelector(done) as HTMLElement | null;
          return !!d && !d.hidden && d.getClientRects().length > 0;
        };
        const t0 = performance.now();
        const timer = setTimeout(() => { mo.disconnect(); reject(new Error(`délai dépassé : ${done}`)); }, 30000);
        const mo = new MutationObserver(() => {
          if (visible()) { clearTimeout(timer); mo.disconnect(); requestAnimationFrame(() => resolve(performance.now() - t0)); }
        });
        mo.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
        el.click();
        if (visible()) { clearTimeout(timer); mo.disconnect(); requestAnimationFrame(() => resolve(performance.now() - t0)); }
      }), target);
      if (i > 0) runs.push({ ms: Math.round(ms * 10) / 10 });
      await undo();
    }
    this.push('geste', name, runs, ['ms'], note);
  }

  push(kind: Result['kind'], name: string, runs: Result['runs'], keys: string[], note?: string): void {
    const med: Record<string, number | null> = {};
    for (const k of keys) med[k] = median(runs.map((r) => (r as Record<string, unknown>)[k] as number | null));
    this.results.push({ kind, name, runs, median: med, note });
    console.log(`  ${kind === 'page' ? 'écran' : 'geste'} ${name.padEnd(32)} ${keys.map((k) => `${k}=${med[k] ?? '—'}`).join('  ')}${note ? `  (${note})` : ''}`);
  }
}

async function setupProfile(context: BrowserContext, page: Page, profile: string): Promise<CDPSession> {
  await context.addInitScript(OBSERVERS);
  const cdp = await context.newCDPSession(page);
  await cdp.send('Network.enable');
  if (!KEEP_CACHE) await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
  if (profile === 'mobile') {
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
    await cdp.send('Network.emulateNetworkConditions', {
      offline: false,
      latency: 562.5,
      downloadThroughput: (1.6 * 1024 * 1024 / 8) * 0.9,
      uploadThroughput: (750 * 1024 / 8) * 0.9,
    });
  }
  return cdp;
}

function previousMonth(ym: string): string {
  const [y, m] = ym.split('-').map(Number);
  const d = new Date(Date.UTC(y, m - 2, 1));
  return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
}

function withQuery(base: string, query: string): string {
  return base + (base.includes('?') ? '&' : '?') + query;
}

/* ------------------------------------------------------------------ */
/* Parcours                                                           */
/* ------------------------------------------------------------------ */

test('mesures front', async ({ page, context }, testInfo) => {
  const seed = readSeed();
  const profile = testInfo.project.name;
  const cdp = await setupProfile(context, page, profile);
  const bench = new Bench(page, cdp);
  const family = seed.front_family;
  if (!family) throw new Error('Aucun foyer de mesure dans l’export (front_family).');
  const portal = seed.form_page_url;
  const tab = seed.planning_tab || 'cantine2';

  await test.step('famille', async () => {
    // Le lien de connexion reste valable jusqu'à expiration : rejoué à
    // chaque mesure (redirection et ouverture de session comprises).
    await bench.load('connexion (lien)', withQuery(portal, `psc_pid=${family.id}&psc_token=${family.token}`), '#psc-absence-trigger');
    await bench.load('portail', portal, '#psc-absence-trigger');
    await bench.gesture('ouvrir la popin d’annulation',
      async () => ({ click: '#psc-absence-trigger', done: '#psc-absence-modal:not([hidden])' }),
      async () => {
        await page.keyboard.press('Escape');
        await page.locator('#psc-absence-modal').waitFor({ state: 'hidden', timeout: 3000 }).catch(async () => {
          await page.evaluate(() => { const m = document.getElementById('psc-absence-modal'); if (m) m.hidden = true; });
        });
      });

    await bench.load('planning', withQuery(portal, `psc_tab=${tab}`), '.psc-exc-cell, .psc-pat-btn');
    let current: { testid: string; pressed: string } | null = null;
    await bench.gesture('basculer une case du planning',
      async () => {
        current = await page.evaluate(() => {
          const el = document.querySelector('button.psc-exc-cell:not([disabled])[aria-pressed="true"]') as HTMLElement | null;
          return el ? { testid: el.getAttribute('data-testid') || '', pressed: 'true' } : null;
        });
        if (!current || !current.testid) return null;
        return { click: `[data-testid="${current.testid}"]`, done: `[data-testid="${current.testid}"][aria-pressed="false"]:not([disabled])` };
      },
      async () => {
        if (!current) return;
        const sel = `[data-testid="${current.testid}"]`;
        await page.locator(`${sel}:not([disabled])`).click();
        await page.locator(`${sel}[aria-pressed="true"]:not([disabled])`).waitFor();
      });

    await bench.load('factures (portail)', withQuery(portal, 'psc_tab=factures'));
  });

  await test.step('mairie', async () => {
    await page.goto('/wp-login.php');
    await page.fill('#user_login', seed.admin.login);
    await page.fill('#user_pass', seed.admin.password);
    await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);

    await bench.load('admin : tableau de bord', '/wp-admin/admin.php?page=psc_dashboard', '#wpbody-content');
    await bench.load('admin : calendrier', `/wp-admin/admin.php?page=psc_school_calendar_v2&month=${seed.current_month}`, '.psc-cal2-day');
    await bench.gesture('calendrier : aperçu de fermeture',
      async () => {
        const day = page.locator('.psc-cal2-day[data-status="open"]').first();
        if (!(await day.count())) return null;
        await day.click();
        await page.locator('.psc-cal2-menu .psc-cal2-menu-item').first().waitFor();
        return { click: '.psc-cal2-menu .psc-cal2-menu-item', done: '#psc-cal2-modal:not([hidden])' };
      },
      async () => {
        await page.locator('#psc-cal2-modal-cancel').click().catch(() => undefined);
        await page.locator('#psc-cal2-modal').waitFor({ state: 'hidden', timeout: 5000 }).catch(() => undefined);
      });
    await bench.load('admin : factures du mois', `/wp-admin/admin.php?page=psc_factures&mois=${previousMonth(seed.current_month)}`, '#wpbody-content');
    await bench.load('admin : familles', '/wp-admin/admin.php?page=psc_comptes_familles', '#wpbody-content');
  });

  await test.step('intervenants', async () => {
    const who = seed.intervenants[0];
    if (!who) return;
    await bench.load('intervenants (verrouillé)', seed.sidscm_url, '[data-testid="sidscm-root"]');
    await page.selectOption('[data-testid="sidscm-intervenant-id"]', who.id);
    await page.fill('[data-testid="sidscm-code-input"]', who.code);
    const t0 = Date.now();
    await page.click('[data-testid="sidscm-code-submit"]');
    await page.locator('[data-testid="sidscm-app"]').waitFor({ state: 'visible' });
    // Une seule mesure : le déverrouillage est limité (60 par heure et par
    // adresse) et ne se défait pas sans recharger l'écran.
    bench.push('geste', 'déverrouillage (une fois)', [{ ms: Date.now() - t0 }], ['ms'], 'une seule mesure, aller-retour AJAX compris');

    // L'écran est optimiste : la case change avant la réponse du serveur.
    // La latence mesurée est donc celle du rendu ; le temps serveur de
    // psc_sidscm_toggle se lit dans back-front.json.
    let child = '';
    await bench.gesture('pointer un enfant présent (rendu)',
      async () => {
        const id = await page.evaluate(() => {
          const el = document.querySelector('[data-testid^="sidscm-present-"][aria-pressed="false"]') as HTMLElement | null;
          return el ? el.getAttribute('data-child-id') : null;
        });
        if (!id) return null;
        child = id;
        return { click: `[data-testid="sidscm-present-${id}"]`, done: `[data-testid="sidscm-present-${id}"][aria-pressed="true"]` };
      },
      async () => {
        // Un second appui sur « Présent » remet l'enfant « à pointer »,
        // après la réponse du premier (pas de requêtes croisées).
        await page.waitForLoadState('networkidle').catch(() => undefined);
        await page.locator(`[data-testid="sidscm-present-${child}"]`).click();
        await page.locator(`[data-testid="sidscm-present-${child}"][aria-pressed="false"]`).waitFor({ timeout: 5000 }).catch(() => undefined);
        await page.waitForLoadState('networkidle').catch(() => undefined);
      });
  });

  fs.mkdirSync(OUT_DIR, { recursive: true });
  const out = {
    profile,
    generated_at: new Date().toISOString(),
    repeat: REPEAT,
    cache: KEEP_CACHE ? 'conservé' : 'désactivé',
    throttling: profile === 'mobile' ? { cpu: 4, network: 'Fast 3G' } : null,
    results: bench.results,
  };
  fs.writeFileSync(path.join(OUT_DIR, `front-${profile}.json`), JSON.stringify(out, null, 2));
});
