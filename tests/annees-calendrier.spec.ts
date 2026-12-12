/**
 * Année scolaire › Calendrier et Historique — corrections de l'audit du
 * 11/12/2026 (domaine « Années scolaires ») :
 *
 *   - ANN-11 / ANN-12 : un jour fermé affiche son motif ; « Réouvrir ce
 *     jour » n'est proposé que pour une fermeture manuelle ou des
 *     vacances, jamais pour un mercredi ou un férié ;
 *   - RES-06 : un jour des plages de vacances rouvert devient ouvert pour
 *     le planning comme pour les menus (une seule règle) ;
 *   - ANN-14 : « Préremplir le formulaire » remplit les deux dates, et une
 *     rentrée qui a déjà une année est « Déjà créée » ;
 *   - ANN-10 : l'année active ne propose pas « Archiver » et le serveur
 *     refuse de l'archiver ;
 *   - ANN-19 : un fichier .ics refusé affiche le motif précis ;
 *   - ANN-21 : un jour férié hors des dates de l'année est refusé ;
 *   - ANN-26 : « Fermeture annulée » s'affiche en information.
 *
 * Les données vivent sur des années réservées (2079-2080, 2081-2082), loin
 * des années que les autres peuplements font vivre ; elles sont créées et
 * supprimées par la spec. Les règles elles-mêmes (jours hors année,
 * fériés conservés, réouvertures sans écriture) sont couvertes par
 * bin/verify-school-calendar.php, section ANN.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';

const ADMIN_USER = process.env.PSC_WP_ADMIN_USER ?? 'admin';
const ADMIN_PASS = process.env.PSC_WP_ADMIN_PASS ?? 'admin';
const HISTORIQUE = `${APP_BASE}/wp-admin/admin.php?page=psc_school_calendar_v2&tab=historique`;
const CALENDRIER = `${APP_BASE}/wp-admin/admin.php?page=psc_school_calendar_v2&tab=calendrier`;

function wpEval(php: string): string {
  return execFileSync(
    ENGINE,
    ['exec', CONTAINER, 'php', '/usr/local/bin/wp-cli.phar', '--allow-root', '--path=/var/www/html', 'eval', php],
    { encoding: 'utf8' }
  ).trim();
}

const CLEANUP = `
  global $wpdb;
  $wpdb->query("DELETE FROM {$wpdb->prefix}psc_school_calendar WHERE jour_date BETWEEN '2079-06-01' AND '2082-08-31'");
  foreach (array('2079-2080', '2081-2082') as $k) {
    $y = Psc_School_Years::get_by_key($k);
    if ($y && $y->statut !== 'active') Psc_School_Years::delete((int) $y->id);
    $wpdb->delete($wpdb->prefix . 'psc_holidays', array('year_key' => $k));
  }`;

const SEED = `
  ${CLEANUP}
  Psc_School_Years::ensure('2081-09-01', '2082-07-03');
  Psc_School_Year::save('2081-2082', '2081-09-01', '2082-07-03', wp_json_encode(array(array('2081-10-20', '2081-11-02'))), 48);
  Psc_School_Calendar::close_range('2081-10-06', '2081-10-06', 'Formation E2E');
  // Deux étés importés : une année candidate 2079-2080 entre les deux.
  $now = current_time('mysql');
  foreach (array(array('2079-07-05', '2079-08-31'), array('2080-07-04', '2080-08-31')) as $ete) {
    for ($d = $ete[0]; $d <= $ete[1]; $d = gmdate('Y-m-d', strtotime($d . ' +1 day'))) {
      $wpdb->insert($wpdb->prefix . 'psc_school_calendar', array('jour_date' => $d, 'label' => 'Vacances d’Été', 'is_closed' => 1, 'source' => 'import', 'created_at' => $now, 'updated_at' => $now));
    }
  }`;

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill(ADMIN_USER);
  await page.locator('#user_pass').fill(ADMIN_PASS);
  await page.locator('#wp-submit').click();
  await expect(page.locator('#wpadminbar')).toBeVisible();
}

async function expectNoAxeViolation(page: Page): Promise<void> {
  const results = await new AxeBuilder({ page })
    .include('#wpbody-content .wrap')
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze();
  expect(results.violations.map((v) => `${v.id} : ${v.nodes.length} élément(s)`)).toEqual([]);
}

test.describe.serial('année scolaire : calendrier et historique', () => {
  test.beforeAll(() => { wpEval(SEED); });
  test.afterAll(() => { wpEval(CLEANUP); });

  test('calendrier : motif affiché, réouverture proposée seulement quand elle est possible', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${CALENDRIER}&view=week&week=2081-10-06`);

    const formation = page.locator('.psc-cal2-day[data-date="2081-10-06"]');
    await expect(formation).toContainText('Formation E2E');
    await expect(formation).toHaveAttribute('data-reopenable', '1');
    await formation.click();
    await expect(page.locator('.psc-cal2-menu')).toContainText('Réouvrir ce jour');
    await page.locator('.psc-cal2-legend').click();
    await expect(page.locator('.psc-cal2-menu')).toHaveCount(0);

    const mercredi = page.locator('.psc-cal2-day[data-date="2081-10-08"]');
    await expect(mercredi).toHaveAttribute('data-reopenable', '0');
    await mercredi.click();
    await expect(page.locator('.psc-cal2-menu')).toHaveCount(0);

    await page.goto(`${CALENDRIER}&view=week&week=2081-11-10`);
    const ferie = page.locator('.psc-cal2-day[data-date="2081-11-11"]');
    await expect(ferie).toContainText('Férié');
    await expect(ferie).toHaveAttribute('data-reopenable', '0');

    // Après la fin de l'année, les jours sont hors année scolaire.
    await page.goto(`${CALENDRIER}&view=week&week=2082-07-06`);
    await expect(page.locator('.psc-cal2-day--out_of_term')).toHaveCount(7);

    await expectNoAxeViolation(page);
  });

  test('calendrier : un jour des plages de vacances se rouvre et devient ouvert partout (RES-06)', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${CALENDRIER}&view=week&week=2081-10-20`);
    const vacances = page.locator('.psc-cal2-day[data-date="2081-10-21"]');
    await expect(vacances).toContainText('Vacances');
    await expect(vacances).toHaveAttribute('data-reopenable', '1');

    page.once('dialog', (dialog) => dialog.accept());
    await vacances.click();
    await page.locator('.psc-cal2-menu-item', { hasText: 'Réouvrir ce jour' }).click();
    await expect(page.locator('.psc-cal2-day[data-date="2081-10-21"]')).toHaveAttribute('data-status', 'open');
    // Le reste de la plage reste en vacances.
    await expect(page.locator('.psc-cal2-day[data-date="2081-10-23"]')).toHaveAttribute('data-category', 'vacation');

    // Même jour ouvert pour le planning, les menus, la commande et le pointage.
    expect(wpEval("Psc_School_Calendar::flush_closed_cache(); Psc_School_Year::flush_cache(); echo (Psc_School_Year::is_school_day('2081-10-21') ? 'planning' : '') . '|' . (in_array('2081-10-21', psc_open_days('2081-10-20'), true) ? 'menus' : '');")).toBe('planning|menus');

    await expectNoAxeViolation(page);
  });

  test('droits : un visiteur non connecté ne peut pas rouvrir un jour', async ({ request }) => {
    const res = await request.post(`${APP_BASE}/wp-admin/admin-ajax.php`, {
      form: { action: 'psc_cal_v2_open_day', date: '2081-10-06', nonce: 'x' },
    });
    expect(res.ok()).toBe(false);
    expect(wpEval("Psc_School_Calendar::flush_closed_cache(); echo Psc_School_Calendar::is_manually_closed('2081-10-06') ? '1' : '0';")).toBe('1');
  });

  test('historique : réouverture d’un férié refusée avec son motif', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(HISTORIQUE);
    await page.locator('#psc-open-date').fill('2081-11-11');
    await page.getByRole('button', { name: 'Réouvrir ce jour' }).click();
    await expect(page.locator('.notice-error:not([hidden])')).toContainText('Jours fériés à exclure');
    expect(wpEval("global $wpdb; echo (int) $wpdb->get_var(\"SELECT COUNT(*) FROM {$wpdb->prefix}psc_school_calendar WHERE jour_date = '2081-11-11'\");")).toBe('0');
  });

  test('historique : préremplir une année candidate, « Déjà créée » d’après la rentrée', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(HISTORIQUE);
    const candidate = page.locator('tr[data-testid^="year-candidate-"]', { hasText: '2079-2080' });
    await candidate.getByRole('button', { name: 'Préremplir le formulaire' }).click();
    await expect(page.getByTestId('year-debut-input')).toHaveValue('2079-09-01');
    await expect(page.getByTestId('year-fin-input')).toHaveValue('2080-07-03');
    await expect(page.getByTestId('year-debut-input')).toBeFocused();

    // Même rentrée, dates différentes : la candidate n'est plus proposée.
    wpEval("Psc_School_Years::create('2079-09-03', '2080-07-03');");
    await page.reload();
    const again = page.locator('tr[data-testid^="year-candidate-"]', { hasText: '2079-2080' });
    await expect(again).toContainText('Déjà créée');
    await expect(again.getByRole('button')).toHaveCount(0);
  });

  test('historique : l’année active ne s’archive pas', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(HISTORIQUE);
    const activeId = wpEval('echo Psc_School_Years::active_id();');
    const preparationId = wpEval("echo (int) Psc_School_Years::get_by_key('2081-2082')->id;");
    await expect(page.getByTestId(`year-archive-${activeId}`)).toHaveCount(0);
    await expect(page.getByTestId(`year-archive-${preparationId}`)).toBeVisible();
    expect(wpEval('$r = Psc_School_Years::archive(Psc_School_Years::active_id()); echo is_wp_error($r) ? $r->get_error_code() : "ok";')).toBe('active_year_archive');
  });

  test('historique : jour férié hors de l’année refusé, fichier .ics refusé avec son motif', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(HISTORIQUE);

    const holiday = page.locator('#psc-holiday-date');
    await expect(holiday).toHaveAttribute('min', /\d{4}-\d{2}-\d{2}/);
    await holiday.evaluate((el) => { el.removeAttribute('min'); el.removeAttribute('max'); });
    await holiday.fill('2099-01-05');
    await page.getByRole('button', { name: 'Ajouter un jour férié' }).click();
    await expect(page.locator('.notice-error:not([hidden])')).toContainText('en dehors des dates de l’année scolaire courante');

    page.once('dialog', (dialog) => dialog.accept());
    await page.locator('input[name="ics_file"]').setInputFiles({
      name: 'calendrier.ics', mimeType: 'text/calendar', buffer: Buffer.from('BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n'),
    });
    await page.getByRole('button', { name: 'Importer le fichier' }).click();
    await expect(page.locator('.notice-error:not([hidden])')).toContainText('Aucun événement trouvé dans le flux.');

    await expectNoAxeViolation(page);
  });

  test('historique : « Fermeture annulée » est une information', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${HISTORIQUE}&psc_msg=cancelled`);
    await expect(page.locator('.notice-info')).toContainText('Fermeture annulée.');
  });
});
