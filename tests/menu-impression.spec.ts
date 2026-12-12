/**
 * Impression des menus de cantine : affiches A4 paysage (Menus › Imprimer,
 * et bouton « Imprimer l’affiche » des menus enregistrés).
 *
 *  - nominal : une période choisie, le bilan nomme les affiches, les
 *    semaines sans menu et les semaines sans cantine ; « Ouvrir les
 *    affiches » et « affiche seule » ouvrent, dans un nouvel onglet, une page
 *    autonome (ni barre ni menu d'administration) qui porte les plats ; le
 *    même lien figure sur chaque menu enregistré imprimable ; axe sans
 *    violation sur les deux onglets de l'administration ;
 *  - erreurs : fin avant le début, période de plus d'un an, dates forgées,
 *    période ou semaine sans affiche — un message, aucune affiche ;
 *  - droits : sans l'habilitation « présences », l'onglet et l'adresse de
 *    l'affiche sont refusés par le serveur ; avec l'habilitation mais sans
 *    nonce valide, l'affiche est refusée aussi ; rien du menu ne fuit.
 *
 * Rien n'est enregistré ni envoyé. Le contenu de la grille (colonnes,
 * catégories, plat complet, labels) est vérifié par
 * bin/verify-menu-affiche.php ; le rendu de l'affiche a son propre test.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';
import { anneeDeTestPhp, purgeAnneeDeTestPhp } from '../helpers/annee-test';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const ADMIN_BASE = `${APP_BASE}/wp-admin`;
const MENUS_URL = `${ADMIN_BASE}/admin.php?page=psc_menus`;
const TAB_URL = `${MENUS_URL}&tab=imprimer`;
const AFFICHE_URL = `${ADMIN_BASE}/admin-post.php?action=psc_menu_affiche`;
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
    ${purgeAnneeDeTestPhp(S1)}
    echo 'ok';`);
}

async function login(page: Page, user: string, pass: string): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(pass);
  await page.locator('#wp-submit').click();
  await page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'));
}

async function preparer(page: Page, debut: string, fin: string): Promise<void> {
  await page.locator('#psc-print-debut').fill(debut);
  await page.locator('#psc-print-fin').fill(fin);
  await page.getByTestId('print-preparer').click();
  await page.waitForLoadState('load');
}

async function axeViolations(page: Page): Promise<string[]> {
  const results = await new AxeBuilder({ page }).withTags(TAGS).include('#wpbody-content .wrap').analyze();
  return results.violations.map((v) => `${v.id} : ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`);
}

/** Adresse absolue d'un lien d'affiche, telle que le navigateur la suivrait. */
async function href(page: Page, testId: string): Promise<URL> {
  const value = await page.getByTestId(testId).getAttribute('href');
  expect(value, testId).toBeTruthy();
  return new URL(value!, page.url());
}

test.describe.serial('Impression des menus (backoffice)', () => {
  test.beforeAll(() => {
    cleanup();
    php(`global $wpdb;
      ${anneeDeTestPhp(S1)}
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

  test('une période donne une affiche par menu enregistré, ouverte hors de l\'administration', async ({ page }) => {
    await login(page, 'admin', 'admin');
    await page.goto(MENUS_URL);
    await page.getByRole('link', { name: 'Imprimer', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Imprimer les menus' })).toBeVisible();
    // Une période est proposée d'office, mais rien n'est préparé avant la demande.
    await expect(page.locator('#psc-print-debut')).not.toHaveValue('');
    await expect(page.getByTestId('print-preparer')).toHaveText('Préparer les affiches');
    await expect(page.getByTestId('print-bilan')).toHaveCount(0);
    await expect(page.getByTestId('print-ouvrir')).toHaveCount(0);

    await preparer(page, S1, '2092-03-28');
    expect(page.url()).not.toContain('imprimer=');
    await expect(page.getByTestId('print-bilan')).toContainText('2 affiches à imprimer, une par page.');
    await expect(page.getByTestId('print-sans-menu')).toContainText('10/03/2092');
    await expect(page.getByTestId('print-fermees')).toContainText('17/03/2092');
    // L'aperçu dans l'administration et l'impression automatique ont disparu.
    await expect(page.locator('.psc-menu-print-page')).toHaveCount(0);
    await expect(page.locator('body')).not.toHaveClass(/psc-menus-imprimer/);

    // Bouton principal : toutes les affiches de la période, dans un nouvel onglet.
    const ouvrir = page.getByTestId('print-ouvrir');
    await expect(ouvrir).toHaveText(/Ouvrir les affiches/);
    await expect(ouvrir).toHaveAccessibleName('Ouvrir les affiches (nouvel onglet)');
    await expect(ouvrir).toHaveAttribute('target', '_blank');
    await expect(ouvrir).toHaveAttribute('rel', /noopener/);
    const toutes = await href(page, 'print-ouvrir');
    expect(toutes.pathname.endsWith('/wp-admin/admin-post.php')).toBe(true);
    expect(toutes.searchParams.get('action')).toBe('psc_menu_affiche');
    expect(toutes.searchParams.get('debut')).toBe(S1);
    expect(toutes.searchParams.get('fin')).toBe('2092-03-28');
    expect(toutes.searchParams.get('_wpnonce')).toBeTruthy();

    // Une ligne par semaine imprimable, avec son affiche seule ; pas les autres.
    await expect(page.getByTestId('print-semaines').getByRole('listitem')).toHaveCount(2);
    await expect(page.getByTestId(`print-semaine-${S1}`)).toHaveAccessibleName('affiche seule de la semaine du 03/03/2092 (nouvel onglet)');
    await expect(page.getByTestId(`print-semaine-${S4}`)).toHaveAccessibleName('affiche seule de la semaine du 24/03/2092 (nouvel onglet)');
    await expect(page.getByTestId(`print-semaine-${S2}`)).toHaveCount(0);
    await expect(page.getByTestId(`print-semaine-${S3}`)).toHaveCount(0);
    expect((await href(page, `print-semaine-${S1}`)).searchParams.get('semaine')).toBe(S1);

    expect(await axeViolations(page)).toEqual([]);

    // Les affiches de la période : un document HTML autonome, avec les plats des deux menus.
    const reponse = await page.request.get(toutes.toString());
    expect(reponse.status()).toBe(200);
    expect(reponse.headers()['content-type']).toContain('text/html');
    const html = await reponse.text();
    expect(html).toMatch(/<html[\s>]/i);
    expect(html).not.toContain('wpadminbar');
    for (const plat of ['Carottes râpées', 'Poulet rôti', 'Poisson pané', 'Omelette', 'Couscous']) expect(html, plat).toContain(plat);
    // Le plat d'un jour fermé après coup reste en base, pas sur l'affiche.
    expect(html).not.toContain('Plat du jeudi fermé');

    // L'affiche seule s'ouvre dans un nouvel onglet, sans l'habillage de l'administration.
    const [affiche] = await Promise.all([
      page.waitForEvent('popup'),
      page.getByTestId(`print-semaine-${S1}`).click(),
    ]);
    await affiche.waitForLoadState('load');
    await expect(affiche.locator('#wpadminbar')).toHaveCount(0);
    await expect(affiche.locator('#adminmenumain')).toHaveCount(0);
    await expect(affiche.locator('body')).toContainText('Carottes râpées');
    await expect(affiche.locator('body')).toContainText('Lasagnes');
    await expect(affiche.locator('body')).not.toContainText('Omelette');
    await affiche.close();
  });

  test('chaque menu enregistré imprimable porte son bouton « Imprimer l’affiche »', async ({ page }) => {
    await login(page, 'admin', 'admin');
    await page.goto(`${MENUS_URL}&semaine_debut=${S1}`);

    // Dans la liste : un lien par menu, au nom propre à sa semaine.
    const ligne = page.getByTestId(`menu-affiche-${S1}`);
    await expect(ligne).toHaveText(/Imprimer l’affiche/);
    await expect(ligne).toHaveAccessibleName('Imprimer l’affiche de la semaine du 03/03/2092 (nouvel onglet)');
    await expect(ligne).toHaveAttribute('target', '_blank');
    await expect(ligne).toHaveAttribute('rel', /noopener/);
    await expect(page.getByTestId(`menu-affiche-${S4}`)).toHaveAccessibleName('Imprimer l’affiche de la semaine du 24/03/2092 (nouvel onglet)');
    const adresse = await href(page, `menu-affiche-${S1}`);
    expect(adresse.searchParams.get('action')).toBe('psc_menu_affiche');
    expect(adresse.searchParams.get('semaine')).toBe(S1);

    // Près du formulaire de la semaine en cours d'édition, quand son menu existe.
    const edition = page.getByTestId('menu-affiche-edition');
    await expect(edition).toHaveAccessibleName('Imprimer l’affiche de la semaine du 03/03/2092 (nouvel onglet)');
    expect((await href(page, 'menu-affiche-edition')).searchParams.get('semaine')).toBe(S1);

    expect(await axeViolations(page)).toEqual([]);

    const reponse = await page.request.get(adresse.toString());
    expect(reponse.status()).toBe(200);
    const html = await reponse.text();
    expect(html).not.toContain('wpadminbar');
    expect(html).toContain('Carottes râpées');
    expect(html).not.toContain('Omelette');

    // Semaine sans menu : rien à imprimer, pas de bouton.
    await page.goto(`${MENUS_URL}&semaine_debut=${S2}`);
    await expect(page.getByTestId('menu-affiche-edition')).toHaveCount(0);
    await expect(page.getByTestId(`menu-affiche-${S2}`)).toHaveCount(0);
  });

  test('la fin de la période démarre au début choisi', async ({ page }) => {
    await login(page, 'admin', 'admin');
    await page.goto(TAB_URL);
    const debut = page.locator('#psc-print-debut');
    const fin = page.locator('#psc-print-fin');
    // Dès l'affichage, la fin est bornée au début proposé.
    await expect(fin).toHaveAttribute('min', await debut.inputValue());

    // Début repoussé après la fin : la fin suit, le calendrier s'ouvrira là.
    await debut.fill(S4);
    await expect(fin).toHaveAttribute('min', S4);
    await expect(fin).toHaveValue(S4);

    // Début avancé : la borne suit, la fin déjà valable est conservée.
    await debut.fill(S1);
    await expect(fin).toHaveAttribute('min', S1);
    await expect(fin).toHaveValue(S4);

    // Une fin antérieure au début est refusée par le navigateur, sans envoi.
    await fin.fill('2092-03-01');
    expect(await fin.evaluate((el: HTMLInputElement) => el.validity.rangeUnderflow)).toBe(true);
    await page.getByTestId('print-preparer').click();
    expect(page.url()).not.toContain('debut=');

    // La borne est reposée par le serveur après l'envoi.
    await preparer(page, S1, S4);
    await expect(fin).toHaveAttribute('min', S1);
    await expect(page.getByTestId('print-bilan')).toBeVisible();
  });

  test('période invalide ou sans menu : un message, aucune affiche', async ({ page }) => {
    await login(page, 'admin', 'admin');

    // Le formulaire borne la fin au début : le contrôle du serveur se vérifie par l'adresse.
    await page.goto(`${TAB_URL}&debut=2092-03-28&fin=${S1}`);
    await expect(page.getByTestId('print-erreur')).toContainText('antérieure à la date de début');
    await expect(page.locator('#psc-print-debut')).toHaveAttribute('aria-describedby', 'psc-print-erreur');
    await expect(page.getByTestId('print-bilan')).toHaveCount(0);
    await expect(page.getByTestId('print-ouvrir')).toHaveCount(0);

    await preparer(page, S1, '2094-03-28');
    await expect(page.getByTestId('print-erreur')).toContainText('trop longue');
    await expect(page.getByTestId('print-ouvrir')).toHaveCount(0);

    // Dates forgées dans l'adresse : refusées sans erreur PHP.
    await page.goto(`${TAB_URL}&debut=nimporte&fin=2092-03-28`);
    await expect(page.getByTestId('print-erreur')).toContainText('date de début et une date de fin');
    await expect(page.getByTestId('print-ouvrir')).toHaveCount(0);

    await page.goto(TAB_URL);
    await preparer(page, S2, '2092-03-21');
    await expect(page.getByTestId('print-aucun')).toBeVisible();
    await expect(page.getByTestId('print-sans-menu')).toContainText('10/03/2092');
    await expect(page.getByTestId('print-fermees')).toContainText('17/03/2092');
    await expect(page.getByTestId('print-ouvrir')).toHaveCount(0);
    await expect(page.getByTestId('print-semaines')).toHaveCount(0);

    // La route de l'affiche applique les mêmes règles, avec un nonce valide.
    await preparer(page, S1, '2092-03-28');
    const nonce = (await href(page, 'print-ouvrir')).searchParams.get('_wpnonce');
    expect(nonce).toBeTruthy();
    const cas: Array<[string, number, string]> = [
      ['semaine=nimporte', 400, 'Semaine invalide'],
      [`semaine=${S2}`, 404, 'Aucune affiche'],
      [`semaine=${S3}`, 404, 'Aucune affiche'],
      ['', 400, 'date de début et une date de fin'],
      [`debut=${S1}`, 400, 'date de début et une date de fin'],
      [`debut=2092-03-28&fin=${S1}`, 400, 'antérieure à la date de début'],
      [`debut=${S1}&fin=2094-03-28`, 400, 'trop longue'],
      [`debut=${S2}&fin=2092-03-21`, 404, 'Aucune affiche'],
    ];
    for (const [query, status, message] of cas) {
      const reponse = await page.request.get(`${AFFICHE_URL}&${query}${query ? '&' : ''}_wpnonce=${nonce}`);
      expect(reponse.status(), query).toBe(status);
      const html = await reponse.text();
      expect(html, query).toContain(message);
      expect(html, query).not.toContain('Carottes râpées');
    }
  });

  test('sans l\'habilitation « présences », l\'onglet et l\'affiche sont refusés', async ({ page, request }) => {
    // Visiteur non connecté : aucune affiche, rien du menu.
    const anonyme = await request.get(`${AFFICHE_URL}&semaine=${S1}&_wpnonce=x`, { maxRedirects: 0 });
    expect(anonyme.status()).not.toBe(500);
    expect(await anonyme.text()).not.toContain('Carottes râpées');

    await login(page, AGENT_LOGIN, AGENT_PASSWORD);
    const response = await page.goto(`${TAB_URL}&debut=${S1}&fin=2092-03-28`);
    expect(response?.status()).toBe(403);
    await expect(page.getByTestId('print-controls')).toHaveCount(0);
    await expect(page.getByTestId('print-ouvrir')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('Carottes râpées');

    // Contrôle serveur : l'adresse de l'affiche est refusée pour défaut de droit.
    for (const query of [`semaine=${S1}`, `debut=${S1}&fin=2092-03-28`]) {
      const reponse = await page.request.get(`${AFFICHE_URL}&${query}&_wpnonce=x`, { maxRedirects: 0 });
      expect(reponse.status(), query).toBe(403);
      const html = await reponse.text();
      expect(html, query).toContain('droits nécessaires');
      expect(html, query).not.toContain('Carottes râpées');
      expect(html, query).not.toContain('Omelette');
    }
  });

  test('avec l\'habilitation mais sans nonce valide, l\'affiche est refusée', async ({ page }) => {
    await login(page, 'admin', 'admin');
    for (const query of [`semaine=${S1}&_wpnonce=invalide`, `semaine=${S1}`, `debut=${S1}&fin=2092-03-28&_wpnonce=invalide`]) {
      const reponse = await page.request.get(`${AFFICHE_URL}&${query}`, { maxRedirects: 0 });
      expect(reponse.status(), query).toBe(403);
      const html = await reponse.text();
      expect(html, query).not.toContain('Carottes râpées');
      expect(html, query).not.toContain('Omelette');
    }
  });
});
