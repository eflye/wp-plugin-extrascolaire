/**
 * Affiche A4 paysage du menu de la cantine (templates/affiche-menu.php,
 * assets/css/affiche-menu.css), ouverte depuis Menus › Menus de la semaine
 * ou depuis l'onglet « Imprimer ».
 *
 *  - document autonome : ni barre d'administration, ni menu de WordPress ;
 *    un seul <h1> par feuille, titre de la semaine, <title>, noindex ;
 *  - grille : quatre colonnes, trois quand un jour est fermé au calendrier ;
 *    une catégorie sans aucun plat disparaît ; « Plat complet » et tiret
 *    (« Aucun plat » pour les lecteurs d'écran) dans les cases vides ;
 *  - pastille BIO en toutes lettres, légende seulement si le label figure
 *    sur la feuille ;
 *  - tenue sur une page : pas de débordement, libellés très longs réduits
 *    sans passer sous 18 px ; deux semaines → deux pages A4 paysage ;
 *  - polices servies par le plugin (Fredoka chargée), aucune requête hors
 *    du site ; axe sans violation ; bouton « Imprimer » masqué à l'impression ;
 *  - droits : sans session, l'adresse de l'affiche ne livre aucun menu.
 *
 * Le menu n'est pas une donnée de famille : pas de cloisonnement entre
 * responsables à contrôler ici, seulement l'accès réservé aux agents.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';
import { anneeDeTestPhp, purgeAnneeDeTestPhp } from '../helpers/annee-test';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const ADMIN_BASE = `${APP_BASE}/wp-admin`;
const ORIGIN = new URL(APP_BASE).origin;
// Trois lundis de mars 2093.
const WEEK = '2093-03-02';        // semaine complète : bio, plat complet, tiret, pas de dessert
const WEEK_CLOSED = '2093-03-09'; // jeudi fermé, aucun label
const WEEK_LONG = '2093-03-23';   // libellés très longs (hors de la période WEEK → WEEK_CLOSED)
const CLOSED_DAY = '2093-03-12';  // jeudi de WEEK_CLOSED
const CALENDAR_LABEL = 'e2e-menu-affiche';
const LONG = 'Émincé de volaille fermière aux petits légumes de saison, sauce crémeuse à l’estragon';

function wp(...args: string[]): string {
  return execFileSync(ENGINE, ['exec', CONTAINER, 'php', '/usr/local/bin/wp-cli.phar', '--allow-root', '--path=/var/www/html', ...args], { encoding: 'utf8' });
}
function php(code: string): string {
  return wp('eval', code).trim().split('\n').pop() ?? '';
}

function cleanup(): void {
  php(`global $wpdb;
    foreach ($wpdb->get_col($wpdb->prepare('SELECT id FROM '.psc_table('menus').' WHERE semaine_debut IN (%s, %s, %s)', '${WEEK}', '${WEEK_CLOSED}', '${WEEK_LONG}')) as $id) {
      $wpdb->delete(psc_table('envois'), array('objet_type' => 'menu', 'objet_id' => (int) $id));
      $wpdb->delete(psc_table('menus'), array('id' => (int) $id));
    }
    $wpdb->delete(psc_table('school_calendar'), array('label' => '${CALENDAR_LABEL}'));
    ${purgeAnneeDeTestPhp(WEEK)}
    echo 'ok';`);
}

async function login(page: Page, user: string, pass: string): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(pass);
  await page.locator('#wp-submit').click();
  await page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'));
}

/** Adresse de l'affiche d'une semaine, lue sur le bouton de l'écran des menus (le nonce est lié à la session). */
async function afficheUrl(page: Page, week: string): Promise<string> {
  const lien = page.getByTestId(`menu-affiche-${week}`).first();
  await page.goto(`${ADMIN_BASE}/admin.php?page=psc_menus`);
  if ((await lien.count()) === 0) {
    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_menus&semaine_debut=${week}`);
  }
  const href = await lien.getAttribute('href');
  expect(href, `bouton de l'affiche de la semaine ${week}`).toBeTruthy();
  return new URL(href!, page.url()).toString();
}

/** Adresse de l'affiche d'une période, depuis l'onglet « Imprimer ». */
async function affichePeriodeUrl(page: Page, debut: string, fin: string): Promise<string> {
  await page.goto(`${ADMIN_BASE}/admin.php?page=psc_menus&tab=imprimer`);
  for (const [selector, value] of [['#psc-print-debut', debut], ['#psc-print-fin', fin]]) {
    const champ = page.locator(selector);
    if ((await champ.evaluate((el) => el.tagName)) === 'SELECT') await champ.selectOption(value);
    else await champ.fill(value);
  }
  await page.getByTestId('print-preparer').click();
  const href = await page.getByTestId('print-ouvrir').getAttribute('href');
  expect(href, "lien d'ouverture de l'affiche de la période").toBeTruthy();
  return new URL(href!, page.url()).toString();
}

/** Ouvre l'affiche et attend la fin de l'ajustement (polices chargées, tailles réglées). */
async function ouvrir(page: Page, url: string): Promise<void> {
  await page.goto(url);
  await page.locator('html[data-affiche-prete]').waitFor({ state: 'attached' });
}

/** Taille des plats (--dish, en px) et tenue de chaque feuille dans sa page. */
async function feuilles(page: Page): Promise<{ dish: number; tient: boolean }[]> {
  return page.getByTestId('affiche-feuille').evaluateAll((els) => els.map((el) => ({
    dish: parseFloat(getComputedStyle(el).getPropertyValue('--dish')),
    tient: el.scrollHeight <= el.clientHeight && el.scrollWidth <= el.clientWidth
      && el.querySelector('.foot')!.getBoundingClientRect().bottom <= el.getBoundingClientRect().bottom - parseFloat(getComputedStyle(el).paddingBottom) + 0.5,
  })));
}

const cell = (page: Page, categorie: string, jour: string) => page.locator(`[role="cell"][data-categorie="${categorie}"][data-jour="${jour}"]`);

test.describe.serial('Affiche A4 du menu de la cantine', () => {
  test.beforeAll(() => {
    cleanup();
    php(`global $wpdb;
      ${anneeDeTestPhp(WEEK)}
      // Semaine complète : entrée bio, plat complet le lundi, pas de fromage le mardi, aucun dessert.
      Psc_Menus::save(0, '${WEEK}', array(
        'lundi'    => array('entree' => 'Carottes râpées*', 'plat' => 'Lasagnes bolognaises (plat complet)', 'fromage' => 'Mimolette'),
        'mardi'    => array('entree' => 'Velouté de potiron', 'plat' => 'Poisson pané #durable', 'accompagnement' => 'Petits pois'),
        'jeudi'    => array('entree' => 'Pamplemousse', 'plat' => 'Fricassée de volaille', 'accompagnement' => 'Riz pilaf', 'fromage' => 'Brie'),
        'vendredi' => array('entree' => 'Salade verte', 'plat' => 'Beignets de calamar #cru #vege #porc', 'accompagnement' => 'Épinards béchamel #maison #local', 'fromage' => 'Vache qui rit'),
      ));
      // Jeudi fermé : trois colonnes ; aucun label : pas de légende bio.
      $wpdb->insert(psc_table('school_calendar'), array('jour_date' => '${CLOSED_DAY}', 'label' => '${CALENDAR_LABEL}', 'is_closed' => 1, 'source' => 'manual', 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')));
      $jour = array('entree' => 'Salade verte', 'plat' => 'Gratin de pâtes', 'dessert' => 'Compote de pommes');
      Psc_Menus::save(0, '${WEEK_CLOSED}', array('lundi' => $jour, 'mardi' => $jour, 'jeudi' => $jour, 'vendredi' => $jour));
      // Libellés très longs dans les cinq catégories des quatre jours.
      $long = array('entree' => '${LONG}', 'plat' => '${LONG}*', 'accompagnement' => '${LONG}', 'fromage' => 'Fromage blanc fermier au coulis de fruits rouges', 'dessert' => "${LONG}\\nBiscuit sablé pur beurre");
      Psc_Menus::save(0, '${WEEK_LONG}', array('lundi' => $long, 'mardi' => $long, 'jeudi' => $long, 'vendredi' => $long));
      echo 'ok';`);
  });

  test.afterAll(() => { cleanup(); });

  test('document autonome : une feuille, le menu et les dates, rien de WordPress', async ({ page }) => {
    await login(page, 'admin', 'admin');
    const requetes: string[] = [];
    page.on('request', (request) => requetes.push(request.url()));
    await ouvrir(page, await afficheUrl(page, WEEK));
    const depuisAffiche = requetes.slice(requetes.findIndex((u) => u.includes('psc_menu_affiche')));

    // Ni barre d'administration, ni menu, ni feuille de styles de WordPress.
    await expect(page.locator('#wpadminbar')).toHaveCount(0);
    await expect(page.locator('#adminmenumain')).toHaveCount(0);
    await expect(page.locator('link[rel="stylesheet"]')).toHaveCount(1);
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/);
    // Le nom du mois et la langue du document suivent la langue du site
    // (anglais sur la stack de test, français en production).
    await expect(page).toHaveTitle(/^Menu de la cantine — Semaine du 2 au 6 (mars|March)$/);
    await expect(page.locator('html')).toHaveAttribute('lang', /^(fr|en)/);

    const feuille = page.getByTestId('affiche-feuille');
    await expect(feuille).toHaveCount(1);
    await expect(feuille).toHaveAttribute('data-semaine', WEEK);
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Menu de la cantine');
    await expect(feuille.locator('.week')).toHaveText(/^Semaine du 2 au 6 (mars|March)$/);
    await expect(page.getByRole('table', { name: /Menu de la cantine Semaine du 2\b/ })).toBeVisible();

    // Polices du plugin, aucune requête hors du site.
    expect(await page.evaluate(() => document.fonts.check('700 44px Fredoka') && document.fonts.check("500 23px 'Public Sans'"))).toBe(true);
    expect(await page.evaluate(() => Array.from(document.fonts).filter((f) => f.status === 'loaded').map((f) => f.family.replace(/['"]/g, '')).sort())).toEqual(['Fredoka', 'Public Sans']);
    expect(depuisAffiche.some((u) => u.includes('fredoka'))).toBe(true);
    expect(depuisAffiche.filter((u) => !u.startsWith('data:') && new URL(u).origin !== ORIGIN), 'requêtes hors du site').toEqual([]);

    // La feuille tient dans sa page à la taille nominale.
    expect(await feuilles(page)).toEqual([{ dish: 23, tient: true }]);

    const results = await new AxeBuilder({ page }).withTags(TAGS).analyze();
    expect(results.violations.map((v) => `${v.id} : ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`), 'Affiche du menu').toEqual([]);
  });

  test('grille : jours ouverts, catégories remplies, cases vides, labels', async ({ page }) => {
    await login(page, 'admin', 'admin');
    await ouvrir(page, await afficheUrl(page, WEEK));

    // Quatre jours, dans l'ordre ; le coin porte un intitulé pour les lecteurs d'écran.
    await expect(page.getByRole('columnheader')).toHaveText(['Catégorie', 'Lundi', 'Mardi', 'Jeudi', 'Vendredi']);
    // Aucun dessert de la semaine : la catégorie n'apparaît pas.
    await expect(page.getByRole('rowheader')).toHaveText(['Entrée', 'Plat', 'Accompagnement', 'Fromage / Laitage']);
    await expect(page.getByRole('row')).toHaveCount(5);
    await expect(page.getByRole('cell')).toHaveCount(16);
    // Les icônes des catégories sont décoratives.
    await expect(page.locator('.cat svg[aria-hidden="true"]')).toHaveCount(4);

    // Pastille BIO en toutes lettres, sans l'astérisque de la saisie.
    await expect(cell(page, 'entree', 'lundi').locator('.nom')).toHaveText('Carottes râpées');
    await expect(cell(page, 'entree', 'lundi').locator('.bio')).toHaveText('BIO');
    await expect(cell(page, 'entree', 'mardi').locator('.bio')).toHaveCount(0);
    expect(await page.getByTestId('affiche-feuille').innerText()).not.toContain('*');
    // Autres mentions : une icône par mention, nommée par son texte alternatif ; les mots-clés ne s'affichent pas.
    await expect(cell(page, 'plat', 'mardi').locator('.nom')).toHaveText('Poisson pané');
    await expect(cell(page, 'plat', 'mardi').getByRole('img', { name: 'Produit durable et de qualité' })).toBeVisible();
    const cumul = cell(page, 'accompagnement', 'vendredi').locator('img.picto');
    await expect(cumul).toHaveCount(2);
    await expect(cumul.nth(0)).toHaveAttribute('alt', 'Fournisseur local');
    await expect(cumul.nth(1)).toHaveAttribute('alt', 'Élaboré en cuisine');
    expect(await cumul.nth(0).evaluate((img: HTMLImageElement) => img.complete && img.naturalWidth > 0)).toBe(true);
    await expect(cell(page, 'plat', 'jeudi').locator('img')).toHaveCount(0);
    expect(await page.getByTestId('affiche-feuille').innerText()).not.toContain('#');

    // Plat complet : pas d'accompagnement ce jour-là.
    await expect(cell(page, 'accompagnement', 'lundi')).toHaveText('Plat complet');
    await expect(cell(page, 'accompagnement', 'lundi')).toHaveClass(/\bnone\b/);
    // Pas de fromage le mardi : tiret, avec un équivalent texte.
    await expect(cell(page, 'fromage', 'mardi').locator('[aria-hidden="true"]')).toHaveText('—');
    await expect(cell(page, 'fromage', 'mardi').locator('.sr-only')).toHaveText('Aucun plat');

    // Légende : les mentions de la semaine, dans l'ordre, et elles seules.
    const pied = page.locator('.foot');
    await expect(pied.locator('[data-legende="bio"]')).toHaveText(/BIO\s*Produit issu de l’agriculture biologique/);
    expect(await pied.locator('[data-legende]').evaluateAll((items) => items.map((item) => item.getAttribute('data-legende')))).toEqual(['bio', 'durable', 'local', 'maison', 'cru', 'vege', 'porc']);
    // Les sept mentions à la fois : la légende, plus longue, tient encore dans la page.
    expect((await feuilles(page))[0].tient, 'la feuille tient avec une légende de sept mentions').toBe(true);
    await expect(pied.locator('[data-legende="local"]')).toHaveText('Fournisseur local');
    // Dans la légende l'icône est décorative : son texte la suit.
    await expect(pied.locator('[data-legende="local"] img')).toHaveAttribute('alt', '');
    await expect(pied.locator('[data-legende="porc"]')).toHaveText('Contient du porc');
    // Le pied ne porte que la légende.
    await expect(pied).not.toContainText('Bon appétit');
  });

  test('jour fermé : trois colonnes ; semaine sans label : pas de légende', async ({ page }) => {
    await login(page, 'admin', 'admin');
    await ouvrir(page, await afficheUrl(page, WEEK_CLOSED));

    await expect(page.getByRole('columnheader')).toHaveText(['Catégorie', 'Lundi', 'Mardi', 'Vendredi']);
    await expect(page.getByRole('rowheader')).toHaveText(['Entrée', 'Plat', 'Dessert']);
    await expect(page.getByRole('cell')).toHaveCount(9);
    expect(await page.locator('.grid').evaluate((el) => getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(4);

    await expect(page.locator('.bio, .picto')).toHaveCount(0);
    await expect(page.locator('.foot [data-legende]')).toHaveCount(0);
    await expect(page.locator('.foot')).toHaveText(/^\s*$/);
    expect(await feuilles(page)).toEqual([{ dish: 23, tient: true }]);
  });

  test('libellés très longs : la taille des plats baisse sans passer sous 18 px', async ({ page }) => {
    await login(page, 'admin', 'admin');
    await ouvrir(page, await afficheUrl(page, WEEK_LONG));

    const [feuille] = await feuilles(page);
    expect(feuille.dish).toBeLessThan(23);
    expect(feuille.dish).toBeGreaterThanOrEqual(18);
    expect(feuille.tient, 'la feuille tient dans sa page').toBe(true);
    // Deux plats dans une case : un par ligne.
    await expect(cell(page, 'dessert', 'lundi').locator('.plat')).toHaveCount(2);
    // Jours et catégories gardent une taille lisible.
    expect(await page.locator('.day').first().evaluate((el) => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(15);

    const results = await new AxeBuilder({ page }).withTags(TAGS).analyze();
    expect(results.violations.map((v) => v.id), 'Affiche du menu (libellés longs)').toEqual([]);

    // Tant que la feuille tient, aucune alerte. Un menu qu'aucun palier ne
    // rattrape est signalé à l'écran au moment d'imprimer, pas coupé en silence.
    const alerte = page.getByTestId('affiche-alerte');
    await expect(alerte).toBeHidden();
    await page.evaluate(() => {
      document.querySelectorAll('.plat').forEach((el) => { el.textContent = 'Très long libellé de plat répété '.repeat(8); });
      window.dispatchEvent(new Event('beforeprint'));
    });
    await expect(alerte).toBeVisible();
    await expect(alerte).toContainText('trop long pour tenir sur une page');
    await page.emulateMedia({ media: 'print' });
    await expect(alerte).toBeHidden();
    await page.emulateMedia({ media: 'screen' });
  });

  test('deux semaines : deux pages A4 paysage, une feuille par page', async ({ page }) => {
    await login(page, 'admin', 'admin');
    await ouvrir(page, await affichePeriodeUrl(page, WEEK, WEEK_CLOSED));

    const feuille = page.getByTestId('affiche-feuille');
    await expect(feuille).toHaveCount(2);
    await expect(feuille.nth(0)).toHaveAttribute('data-semaine', WEEK);
    await expect(feuille.nth(1)).toHaveAttribute('data-semaine', WEEK_CLOSED);
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(2);
    await expect(page.getByRole('table')).toHaveCount(2);
    expect((await feuilles(page)).map((f) => f.tient)).toEqual([true, true]);

    const pdf = (await page.pdf({ preferCSSPageSize: true, printBackground: true })).toString('latin1');
    expect(pdf.match(/\/Type\s*\/Page(?![s\w])/g) ?? []).toHaveLength(2);
    const boites = Array.from(pdf.matchAll(/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]/g)).map((m) => [parseFloat(m[1]), parseFloat(m[2])]);
    expect(boites.length).toBeGreaterThan(0);
    for (const [largeur, hauteur] of boites) {
      expect(largeur).toBeGreaterThan(hauteur);
      expect(Math.abs(largeur - 842)).toBeLessThan(2);
      expect(Math.abs(hauteur - 595)).toBeLessThan(2);
    }
  });

  test('bouton « Imprimer » : visible à l’écran, masqué à l’impression', async ({ page }) => {
    await login(page, 'admin', 'admin');
    await ouvrir(page, await afficheUrl(page, WEEK));

    const bouton = page.getByRole('button', { name: 'Imprimer' });
    await expect(bouton).toBeVisible();
    await page.evaluate(() => { (window as unknown as { imprime: number }).imprime = 0; window.print = () => { (window as unknown as { imprime: number }).imprime += 1; }; });
    await bouton.focus();
    await page.keyboard.press('Enter');
    expect(await page.evaluate(() => (window as unknown as { imprime: number }).imprime)).toBe(1);

    await page.emulateMedia({ media: 'print' });
    await expect(bouton).toBeHidden();
    // À l'impression : ni fond gris, ni ombre, ni marge autour de la feuille.
    const feuille = page.getByTestId('affiche-feuille');
    expect(await feuille.evaluate((el) => { const s = getComputedStyle(el); return [s.boxShadow, s.marginTop, getComputedStyle(document.body).backgroundColor]; })).toEqual(['none', '0px', 'rgb(255, 255, 255)']);
    await page.emulateMedia({ media: 'screen' });
  });

  test('droits : sans session, l’adresse de l’affiche ne livre aucun menu', async ({ page, browser }) => {
    await login(page, 'admin', 'admin');
    const url = await afficheUrl(page, WEEK);

    const anonyme = await browser.newContext();
    const visiteur = await anonyme.newPage();
    await visiteur.goto(url);
    await expect(visiteur.getByTestId('affiche-feuille')).toHaveCount(0);
    expect(await visiteur.content()).not.toContain('Carottes râpées');
    await anonyme.close();
  });
});
