/**
 * Poids des écrans (chantier de réactivité, mesure « avant » du
 * 15/12/2026) — garde-fous des deux corrections « ressources » :
 *
 *  1. Backoffice : la palette de commandes que WordPress 7.1 ajoute à
 *     toute l'administration (wp_enqueue_command_palette_assets :
 *     block-editor, components, core-data… ≈ 1 Mo de JavaScript) n'est
 *     plus chargée sur les écrans psc_* ; les autres écrans la gardent,
 *     et les scripts propres du plugin restent chargés.
 *  2. Portail : Public Sans déclarée une seule fois par page (plus de
 *     seconde copie servie par le thème), préchargée, et l'arrivée de la
 *     police ne fait plus sauter la page sur mobile (CLS < 0,1 ; 0,238
 *     avant correction).
 *
 * Les assertions de branchement pur vivent dans bin/verify-performance.php
 * (section PERF-ASSETS).
 */
import { test, expect, type Page, type Request } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { APP_BASE } from '../helpers/env';
import { wp, runSeed } from '../helpers/wp-cli';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

/** Scripts de la palette de commandes et de ses dépendances lourdes. */
const PALETTE_SCRIPTS = /\/wp-includes\/js\/dist\/(block-editor|components|commands|core-commands|core-data|blocks|editor|rich-text)(\.min)?\.js/;

function php(code: string): string {
  return wp('eval', code).trim().split('\n').pop() ?? '';
}

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**');
}

interface Loaded { scripts: string[]; scriptBytes: number; fonts: string[] }

/** Charge l'écran et relève les scripts et polices reçus (octets transférés). */
async function load(page: Page, url: string, options: { timeout?: number } = {}): Promise<Loaded> {
  const finished: Request[] = [];
  const listener = (req: Request) => { finished.push(req); };
  page.on('requestfinished', listener);
  await page.goto(url, { waitUntil: 'load', timeout: options.timeout });
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
  await page.waitForLoadState('networkidle');
  page.off('requestfinished', listener);
  const out: Loaded = { scripts: [], scriptBytes: 0, fonts: [] };
  for (const req of finished) {
    if (req.resourceType() === 'script') {
      out.scripts.push(req.url());
      out.scriptBytes += (await req.sizes()).responseBodySize;
    } else if (req.resourceType() === 'font') {
      out.fonts.push(new URL(req.url()).pathname);
    }
  }
  return out;
}

test.describe('Poids des écrans', () => {
  test('backoffice : pas de palette de commandes sur les écrans psc_*, scripts du plugin intacts', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await loginAsAdmin(page);

    // Témoin : hors du plugin, la palette reste chargée quand le cœur la fournit.
    await load(page, `${APP_BASE}/wp-admin/index.php`);
    const coreHasPalette = await page.locator('#wp-admin-bar-command-palette').count() > 0;
    errors.length = 0; // seules comptent les erreurs des écrans du plugin

    const dashboard = await load(page, `${APP_BASE}/wp-admin/admin.php?page=psc_dashboard`);
    expect(dashboard.scripts.filter((u) => PALETTE_SCRIPTS.test(u)), 'scripts de la palette sur psc_dashboard').toEqual([]);
    await expect(page.locator('#wp-admin-bar-command-palette'), 'bouton Ctrl+K sans palette').toHaveCount(0);
    // 1 054 Ko de scripts avant correction ; jQuery et les scripts communs
    // de l'administration tiennent largement sous ce plafond.
    expect(dashboard.scriptBytes, 'octets de scripts sur psc_dashboard').toBeLessThan(300 * 1024);
    if (coreHasPalette) {
      expect(await page.evaluate(() => typeof (window as unknown as { wp?: { coreCommands?: unknown } }).wp?.coreCommands)).toBe('undefined');
    }

    // Écran qui charge ses propres scripts (AJAX, popins) : toujours là.
    const calendar = await load(page, `${APP_BASE}/wp-admin/admin.php?page=psc_school_calendar_v2`);
    expect(calendar.scripts.filter((u) => PALETTE_SCRIPTS.test(u)), 'scripts de la palette sur le calendrier').toEqual([]);
    for (const own of ['psc-ajax.js', 'psc-dialog.js', 'admin-calendar-v2.js']) {
      expect(calendar.scripts.some((u) => u.includes(`/periscolaire-registration/assets/js/${own}`)), own).toBe(true);
    }
    expect(errors, 'erreurs JavaScript').toEqual([]);

    // Écran touché (barre d'administration allégée) : axe sur le contenu.
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_dashboard`);
    const axe = await new AxeBuilder({ page }).include('#wpbody-content').withTags(TAGS).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

    if (coreHasPalette) {
      await load(page, `${APP_BASE}/wp-admin/index.php`);
      await expect(page.locator('#wp-admin-bar-command-palette'), 'palette conservée hors du plugin').toHaveCount(1);
    }
  });

  test('portail : une seule Public Sans, préchargée, et pas de saut de page sur mobile', async ({ browser }) => {
    test.setTimeout(120_000);
    const data = runSeed<{ parent_id: number; alice_id: number; month: string }>('seed-planning-2');
    const login = php(`global $wpdb; $t=bin2hex(random_bytes(32)); $wpdb->update(psc_table('parents'),array('token_hash'=>psc_hash_token($t),'token_expires'=>gmdate('Y-m-d H:i:s',time()+600)),array('id'=>${data.parent_id})); echo add_query_arg(array('psc_pid'=>${data.parent_id},'psc_token'=>$t),Psc_Mailer::form_page_url());`);

    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(login);
    await expect(page.getByTestId('portal-root')).toBeVisible();
    const planning = `${new URL(login).origin}/?psc_tab=cantine2&psc_mois=${data.month}&psc_child=${data.alice_id}`;

    // Bureau : un seul fichier Public Sans (le Planning en téléchargeait
    // deux, plugin et thème), celui de l'extension, préchargé.
    for (const url of [page.url().split('?')[0], planning]) {
      const loaded = await load(page, url);
      const publicSans = loaded.fonts.filter((p) => /publicsans/i.test(p));
      expect(publicSans, `polices Public Sans : ${url}`).toHaveLength(1);
      expect(publicSans[0]).toMatch(/\/periscolaire-registration\/assets\/fonts\/publicsans-variable\.woff2$/);
      await expect(page.locator('link[href*="/assets/css/fonts.css"]'), 'une seule feuille @font-face').toHaveCount(1);
      const preload = page.locator('link[rel="preload"][as="font"]');
      await expect(preload).toHaveCount(1);
      await expect(preload).toHaveAttribute('href', /\/periscolaire-registration\/assets\/fonts\/publicsans-variable\.woff2$/);
      await expect(preload).toHaveAttribute('type', 'font/woff2');
      await expect(preload).toHaveAttribute('crossorigin', /.*/);
      expect(await page.evaluate(() => document.fonts.check('16px "Public Sans"'))).toBe(true);
    }
    await context.close();

    // Mobile : mêmes conditions que la mesure (processeur ×4, « Fast 3G »,
    // cache coupé). Session ouverte avant de brider le réseau.
    const mobile = await browser.newContext({ viewport: { width: 412, height: 915 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
    const phone = await mobile.newPage();
    await phone.goto(login);
    await expect(phone.getByTestId('portal-root')).toBeVisible();
    const cdp = await mobile.newCDPSession(phone);
    await cdp.send('Network.enable');
    await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
    await cdp.send('Network.emulateNetworkConditions', {
      offline: false, latency: 562.5, downloadThroughput: (1.44 * 1024 * 1024) / 8, uploadThroughput: (675 * 1024) / 8,
    });
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
    await phone.addInitScript(() => {
      const w = window as unknown as { __psc_cls: number };
      w.__psc_cls = 0;
      new PerformanceObserver((list) => {
        for (const e of list.getEntries() as unknown as Array<{ value: number; hadRecentInput: boolean }>) {
          if (!e.hadRecentInput) w.__psc_cls += e.value;
        }
      }).observe({ type: 'layout-shift', buffered: true });
    });
    for (const url of [phone.url().split('?')[0], planning]) {
      await phone.goto(url, { waitUntil: 'load', timeout: 60_000 });
      await phone.evaluate(() => document.fonts.ready.then(() => undefined));
      await phone.waitForTimeout(500);
      const cls = await phone.evaluate(() => (window as unknown as { __psc_cls: number }).__psc_cls);
      expect(cls, `CLS mobile : ${url}`).toBeLessThan(0.1);
    }
    await mobile.close();
  });
});
