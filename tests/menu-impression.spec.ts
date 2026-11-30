/**
 * Impression des menus de cantine (Menus › Imprimer).
 *
 *  - nominal : une période choisie, une page A4 paysage par semaine dont le
 *    menu est enregistré, l'impression part d'elle-même ; les semaines sans
 *    menu ou sans cantine sont nommées et non imprimées ; à l'impression,
 *    le menu et les réglages de l'administration disparaissent ; axe sans
 *    violation ;
 *  - erreurs : fin avant le début, période de plus d'un an, période sans
 *    aucun menu — rien ne s'imprime ;
 *  - droits : sans l'habilitation « présences », l'onglet est refusé par le
 *    serveur.
 *
 * L'écran ne fait que lire les menus : rien n'est enregistré ni envoyé.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const ADMIN_BASE = `${APP_BASE}/wp-admin`;
const TAB_URL = `${ADMIN_BASE}/admin.php?page=psc_menus&tab=imprimer`;
const S1 = '2092-03-03'; // menu saisi par type, jeudi fermé
const S2 = '2092-03-10'; // semaine ouverte, sans menu
const S3 = '2092-03-17'; // semaine entièrement fermée
const S4 = '2092-03-24'; // menu en texte seul
const FERMES = ['2092-03-06', '2092-03-17', '2092-03-18', '2092-03-20', '2092-03-21'];
const AGENT_LOGIN = 'psc-e2e-menu-impression-facturation';
const AGENT_PASSWORD = 'Menu-Impression-E2E-2026';

function php(code: string): string {
  return execFileSync(ENGINE, ['exec', CONTAINER, 'php', '/usr/local/bin/wp-cli.phar', '--allow-root', '--path=/var/www/html', 'eval', code], { encoding: 'utf8' })
    .trim().split('\n').pop() ?? '';
}

function cleanup(): void {
  php(`global $wpdb;
    $wpdb->query("DELETE FROM ".psc_table('menus')." WHERE semaine_debut BETWEEN '2092-03-01' AND '2092-03-31'");
    $wpdb->delete(psc_table('school_calendar'), array('label' => 'e2e-menu-impression'));
    require_once ABSPATH.'wp-admin/includes/user.php';
    $u = get_user_by('login', '${AGENT_LOGIN}'); if ($u) wp_delete_user((int) $u->ID);
    echo 'ok';`);
}

async function login(page: Page, user: string, pass: string): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(pass);
  await page.locator('#wp-submit').click();
  await page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'));
}

/** Compte les appels à window.print() au lieu d'ouvrir la fenêtre d'impression. */
async function stubPrint(page: Page): Promise<void> {
  await page.addInitScript(() => {
    (window as unknown as { pscPrints: number }).pscPrints = 0;
    window.print = () => { (window as unknown as { pscPrints: number }).pscPrints += 1; };
  });
}
const prints = (page: Page): Promise<number> => page.evaluate(() => (window as unknown as { pscPrints: number }).pscPrints);

async function preparer(page: Page, debut: string, fin: string): Promise<void> {
  await page.locator('#psc-print-debut').fill(debut);
  await page.locator('#psc-print-fin').fill(fin);
  await page.getByTestId('print-preparer').click();
  await page.waitForLoadState('load');
}

test.describe.serial('Impression des menus (backoffice)', () => {
  test.beforeAll(() => {
    cleanup();
    php(`global $wpdb;
      foreach (array('${FERMES.join("','")}') as $d) {
        $wpdb->insert(psc_table('school_calendar'), array('jour_date' => $d, 'label' => 'e2e-menu-impression', 'is_closed' => 1, 'source' => 'manual', 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')));
      }
      Psc_Menus::save(0, '${S1}', array(
        'lundi' => array('entree' => 'Carottes râpées*', 'plat' => 'Poulet rôti**', 'accompagnement' => 'Riz', 'fromage' => 'Yaourt', 'dessert' => 'Pomme'),
        'mardi' => array('entree' => 'Taboulé', 'plat' => 'Lasagnes', 'dessert' => 'Compote'),
        'jeudi' => array('plat' => 'Plat du jeudi fermé'),
        'vendredi' => array('plat' => 'Poisson pané', 'accompagnement' => 'Purée'),
      ));
      Psc_Menus::save(0, '${S4}', array('lundi' => "Salade verte\\nOmelette\\nFlan", 'mardi' => '', 'jeudi' => 'Couscous', 'vendredi' => 'Pizza'));
      $id = wp_insert_user(array('user_login' => '${AGENT_LOGIN}', 'user_pass' => '${AGENT_PASSWORD}', 'user_email' => '${AGENT_LOGIN}@example.test', 'role' => 'subscriber'));
      get_user_by('id', $id)->add_cap('psc_manage_billing'); echo 'ok';`);
  });

  test.afterAll(() => cleanup());

  test('une période imprime un menu par page, en paysage, et lance l\'impression', async ({ page }) => {
    await stubPrint(page);
    await login(page, 'admin', 'admin');
    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_menus`);
    await page.getByRole('link', { name: 'Imprimer', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Imprimer les menus' })).toBeVisible();
    // Une période est proposée d'office, mais rien ne s'affiche ni ne s'imprime avant la demande.
    await expect(page.locator('#psc-print-debut')).not.toHaveValue('');
    await expect(page.getByTestId('print-pages')).toHaveCount(0);
    expect(await prints(page)).toBe(0);

    await preparer(page, S1, '2092-03-28');
    await expect(page.getByTestId('print-bilan')).toContainText('2 menus à imprimer, un par page.');
    await expect(page.getByTestId('print-sans-menu')).toContainText('10/03/2092');
    await expect(page.getByTestId('print-fermees')).toContainText('17/03/2092');
    await expect(page.locator('.psc-menu-print-page')).toHaveCount(2);
    await expect.poll(() => prints(page)).toBe(1);

    // Première page : types devant les plats, logos, jour fermé, origine de la viande.
    const p1 = page.getByTestId(`print-page-${S1}`);
    await expect(p1.getByRole('heading', { level: 3 })).toContainText('Semaine du 3 au 7');
    const lundi = page.getByTestId(`print-jour-${S1}-lundi`);
    await expect(lundi.locator('.psc-menu-type[data-type="entree"]')).toContainText('Carottes râpées');
    await expect(lundi.locator('.psc-menu-type[data-type="dessert"]')).toContainText('Pomme');
    await expect(lundi.locator('img')).toHaveCount(2);
    await expect(page.getByTestId(`print-jour-${S1}-jeudi`)).toHaveText(/Pas de cantine/);
    await expect(page.getByTestId(`print-jour-${S1}-jeudi`)).not.toContainText('Plat du jeudi fermé');
    await expect(p1.locator('.psc-menu-print-origine')).toContainText('Origine de la viande');
    // Seconde page : menu sans type, jour vide signalé.
    await expect(page.getByTestId(`print-jour-${S4}-lundi`)).toContainText('Omelette');
    await expect(page.getByTestId(`print-jour-${S4}-lundi`).locator('.psc-menu-type')).toHaveCount(0);
    await expect(page.getByTestId(`print-jour-${S4}-mardi`)).toHaveText(/Menu non renseigné/);

    const results = await new AxeBuilder({ page }).withTags(TAGS).include('#wpbody-content .wrap').analyze();
    expect(results.violations.map((v) => `${v.id} : ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`)).toEqual([]);

    // Le bouton relance l'impression.
    await page.getByTestId('print-lancer').click();
    expect(await prints(page)).toBe(2);

    // À l'impression : l'administration et le formulaire disparaissent.
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('#adminmenumain')).toBeHidden();
    await expect(page.getByTestId('print-controls')).toBeHidden();
    await expect(p1).toBeVisible();
    // Le document imprimé : deux pages A4, plus larges que hautes.
    const pdf = (await page.pdf({ preferCSSPageSize: true, printBackground: true })).toString('latin1');
    expect((pdf.match(/\/Type\s*\/Page\b(?!s)/g) ?? []).length).toBe(2);
    const box = pdf.match(/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]/);
    expect(box).not.toBeNull();
    expect(Number(box![1])).toBeGreaterThan(Number(box![2]));
    expect(Math.round(Number(box![1]))).toBe(842);
    await page.emulateMedia({ media: 'screen' });
  });

  test('période invalide ou sans menu : un message, aucune impression', async ({ page }) => {
    await stubPrint(page);
    await login(page, 'admin', 'admin');

    await page.goto(TAB_URL);
    await preparer(page, '2092-03-28', S1);
    await expect(page.getByTestId('print-erreur')).toContainText('antérieure à la date de début');
    await expect(page.locator('#psc-print-debut')).toHaveAttribute('aria-describedby', 'psc-print-erreur');
    await expect(page.getByTestId('print-pages')).toHaveCount(0);

    await preparer(page, S1, '2094-03-28');
    await expect(page.getByTestId('print-erreur')).toContainText('trop longue');
    await expect(page.getByTestId('print-pages')).toHaveCount(0);

    // Dates forgées dans l'adresse : refusées sans erreur PHP.
    await page.goto(`${TAB_URL}&debut=nimporte&fin=2092-03-28&imprimer=1`);
    await expect(page.getByTestId('print-erreur')).toContainText('date de début et une date de fin');

    await page.goto(TAB_URL);
    await preparer(page, S2, '2092-03-21');
    await expect(page.getByTestId('print-aucun')).toBeVisible();
    await expect(page.getByTestId('print-sans-menu')).toContainText('10/03/2092');
    await expect(page.getByTestId('print-lancer')).toHaveCount(0);
    await expect(page.getByTestId('print-pages')).toHaveCount(0);
    expect(await prints(page)).toBe(0);
  });

  test('sans l\'habilitation « présences », l\'onglet est refusé', async ({ page }) => {
    await login(page, AGENT_LOGIN, AGENT_PASSWORD);
    const response = await page.goto(`${TAB_URL}&debut=${S1}&fin=2092-03-28&imprimer=1`);
    expect(response?.status()).toBe(403);
    await expect(page.getByTestId('print-controls')).toHaveCount(0);
    await expect(page.locator('.psc-menu-print-page')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('Carottes râpées');
  });
});
