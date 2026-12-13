/**
 * Bascule « Espace familles / Espace intervenants » (INT-13) : un seul
 * gabarit partiel du plugin (templates/partials/espaces-switch.php).
 *
 *  - visiteur de la page famille : bandeau rendu une seule fois (thème ou
 *    repli du plugin), espace courant non cliquable (aria-current), lien
 *    vers l'écran des intervenants suivi au clavier ;
 *  - famille connectée : même bascule, sans sur-titre ni filet, en haut
 *    du portail ;
 *  - écran de code des intervenants : lien retour vers l'espace familles,
 *    suivi au clavier ;
 *  - lien masqué quand la page de l'autre espace n'existe pas (plus de
 *    repli sur l'accueil du site) ;
 *  - axe (WCAG 2.1 A et AA) sans violation sur chacun de ces écrans.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { readFormPageUrl } from '../playwright/seed-result';
import { wp, runSeed } from '../helpers/wp-cli';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

function php(code: string): string {
  return wp('eval', code).trim().split('\n').pop() ?? '';
}

interface PlanningSeed { parent_id: number; chloe_id: number }
interface SidscmSeed { page_url: string }

function familyLogin(): string {
  const data = runSeed<PlanningSeed>('seed-planning-2');
  php(`Psc_Assurances::upsert_row(${data.chloe_id}, 'test/assurance.pdf', 'assurance.pdf');`);
  return php(`global $wpdb; $t=bin2hex(random_bytes(32)); $wpdb->update(psc_table('parents'),array('token_hash'=>psc_hash_token($t),'token_expires'=>gmdate('Y-m-d H:i:s',time()+600)),array('id'=>${data.parent_id})); echo add_query_arg(array('psc_pid'=>${data.parent_id},'psc_token'=>$t),Psc_Mailer::form_page_url());`);
}

async function axeViolations(page: Page): Promise<string[]> {
  const results = await new AxeBuilder({ page }).withTags(TAGS).exclude('#wpadminbar').analyze();
  return results.violations.map((v) => `${v.id} : ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`);
}

/** Appuie sur Tab jusqu'à ce que le focus atteigne l'élément visé. */
async function tabTo(page: Page, selector: string, max = 120): Promise<void> {
  for (let i = 0; i < max; i++) {
    if (await page.evaluate((sel) => document.activeElement?.matches(sel) ?? false, selector)) return;
    await page.keyboard.press('Tab');
  }
  throw new Error(`Élément jamais atteint au clavier : ${selector}`);
}

/** Même adresse, au slash final près. */
function samePage(a: string, b: string): boolean {
  return a.replace(/\/$/, '') === b.replace(/\/$/, '');
}

test.describe.serial('Bascule Espace familles / Espace intervenants', () => {
  let sidscmUrl = '';
  let formUrl = '';

  test.beforeAll(() => {
    sidscmUrl = runSeed<SidscmSeed>('seed-sidscm').page_url;
    formUrl = readFormPageUrl();
  });

  test('visiteur : bandeau unique, espace courant marqué, lien intervenants au clavier, axe', async ({ browser }) => {
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(formUrl);
    await expect(page.getByTestId('guest-root')).toBeVisible();

    // Une seule bascule, que le thème fournisse l'emplacement ou non.
    await expect(page.getByTestId('espaces')).toHaveCount(1);
    await expect(page.getByTestId('espaces')).toHaveClass(/psc-espaces--bandeau/);
    await expect(page.getByTestId('espaces')).toContainText('Service périscolaire');

    const nav = page.getByRole('navigation', { name: 'Changer d\'espace' });
    await expect(nav).toBeVisible();
    const current = nav.getByTestId('espaces-familles');
    await expect(current).toHaveAttribute('aria-current', 'page');
    await expect(nav.getByRole('link', { name: 'Espace familles' })).toHaveCount(0);
    const link = nav.getByRole('link', { name: 'Espace intervenants' });
    expect(samePage(String(await link.getAttribute('href')), sidscmUrl)).toBe(true);

    expect(await axeViolations(page), 'accueil visiteur').toEqual([]);

    await tabTo(page, '[data-testid="espaces-intervenants"]');
    await page.keyboard.press('Enter');
    await page.waitForURL((u) => samePage(u.toString(), sidscmUrl));
    await expect(page.getByTestId('sidscm-lock')).toBeVisible();
    await context.close();
  });

  test('famille connectée : bascule compacte en haut du portail, axe', async ({ browser }) => {
    const login = familyLogin();
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(login);
    await expect(page.getByTestId('portal-root')).toBeVisible();

    const switcher = page.getByTestId('espaces');
    await expect(switcher).toHaveCount(1);
    await expect(switcher).toHaveClass(/psc-espaces--compact/);
    // Ni sur-titre ni filet dans le portail.
    await expect(page.locator('.psc-espaces-brand, .psc-espaces-hairline')).toHaveCount(0);
    await expect(switcher.getByTestId('espaces-familles')).toHaveAttribute('aria-current', 'page');
    const link = switcher.getByRole('link', { name: 'Espace intervenants' });
    expect(samePage(String(await link.getAttribute('href')), sidscmUrl)).toBe(true);

    expect(await axeViolations(page), 'portail connecté').toEqual([]);
    await context.close();
  });

  test('écran de code des intervenants : lien retour vers l’espace familles au clavier, axe', async ({ browser }) => {
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(sidscmUrl);
    await expect(page.getByTestId('sidscm-lock')).toBeVisible();

    const switcher = page.getByTestId('espaces');
    await expect(switcher).toHaveCount(1);
    await expect(switcher).toContainText('Service périscolaire');
    await expect(switcher.getByTestId('espaces-intervenants')).toHaveAttribute('aria-current', 'page');
    await expect(switcher.getByRole('link', { name: 'Espace intervenants' })).toHaveCount(0);
    const link = switcher.getByRole('link', { name: 'Espace familles' });
    expect(samePage(String(await link.getAttribute('href')), formUrl)).toBe(true);

    expect(await axeViolations(page), 'écran de code intervenants').toEqual([]);

    await tabTo(page, '[data-testid="espaces-familles"]');
    await page.keyboard.press('Enter');
    await page.waitForURL((u) => samePage(u.toString(), formUrl));
    await expect(page.getByTestId('guest-root')).toBeVisible();
    await context.close();
  });

  test('page intervenants absente : aucun lien vers l’accueil, bandeau conservé', async ({ browser }) => {
    // Dépublier une page vide le cache de détection (save_post_page).
    const pageId = php(`echo (int) Psc_Sidscm::page_id();`);
    expect(Number(pageId)).toBeGreaterThan(0);
    const others = php(`echo implode(',', get_posts(array('post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 's' => 'periscolaire_sidscm')));`);
    const ids = [pageId, ...others.split(',').filter((id) => id && id !== pageId)];
    try {
      php(`foreach (array(${ids.join(',')}) as $id) wp_update_post(array('ID' => $id, 'post_status' => 'draft')); echo Psc_Sidscm::page_id();`);
      expect(php(`echo (int) Psc_Sidscm::page_id();`)).toBe('0');

      const context = await browser.newContext();
      const page = await context.newPage();
      await page.goto(formUrl);
      await expect(page.getByTestId('guest-root')).toBeVisible();
      await expect(page.getByTestId('espaces')).toHaveCount(1);
      await expect(page.getByTestId('espaces')).toContainText('Service périscolaire');
      await expect(page.getByTestId('espaces-switch')).toHaveCount(0);
      await expect(page.getByRole('link', { name: 'Espace intervenants' })).toHaveCount(0);
      await context.close();

      const familyContext = await browser.newContext();
      const portal = await familyContext.newPage();
      await portal.goto(familyLogin());
      await expect(portal.getByTestId('portal-root')).toBeVisible();
      await expect(portal.getByTestId('espaces')).toHaveCount(0);
      await familyContext.close();
    } finally {
      php(`foreach (array(${ids.join(',')}) as $id) wp_update_post(array('ID' => $id, 'post_status' => 'publish')); update_option('psc_sidscm_page_id', ${pageId}); echo 'ok';`);
    }
    expect(php(`echo (int) Psc_Sidscm::page_id();`)).toBe(pageId);
  });
});
