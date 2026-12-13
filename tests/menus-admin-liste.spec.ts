/**
 * Onglet « Menus de la semaine » (backoffice) : liste des menus enregistrés.
 *
 *  - la semaine affichée dans le formulaire figure toujours dans la liste,
 *    donc reste envoyable, même quand plus de douze menus plus lointains
 *    ont été saisis d'avance (MEN-02) ;
 *  - un jour fermé après l'enregistrement du menu disparaît de l'aperçu de
 *    la liste et de l'e-mail aux familles, comme du portail (MEN-03) ;
 *  - axe sans violation sur l'écran.
 *
 * Les menus sont posés directement en base, sur des semaines de 2092 qu'aucun
 * autre scénario n'utilise, puis supprimés.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';
import { anneeDeTestPhp, purgeAnneeDeTestPhp } from '../helpers/annee-test';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const FIRST_WEEK = '2092-01-07'; // lundi

function php(code: string): string {
  const out = execFileSync(
    ENGINE,
    ['exec', CONTAINER, 'php', '/usr/local/bin/wp-cli.phar', '--allow-root', '--path=/var/www/html', 'eval', code],
    { encoding: 'utf8' }
  );
  return out.trim().split('\n').pop() ?? '';
}

const CLOSED_DAY = '2092-01-10'; // jeudi de FIRST_WEEK
const CALENDAR_LABEL = 'e2e-menus-admin-liste';

function cleanup(): void {
  php(`global $wpdb; $wpdb->query("DELETE FROM " . psc_table('menus') . " WHERE semaine_debut BETWEEN '2092-01-01' AND '2092-12-31'"); $wpdb->delete(psc_table('school_calendar'), array('label' => '${CALENDAR_LABEL}')); Psc_School_Calendar::flush_closed_cache(); ${purgeAnneeDeTestPhp(FIRST_WEEK)} echo 'ok';`);
}

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**');
}

test.describe.serial('Menus enregistrés (backoffice)', () => {
  test.beforeAll(() => {
    cleanup();
    // Quatorze semaines consécutives : la première sort des douze plus lointaines.
    php(`
      global $wpdb;
      ${anneeDeTestPhp(FIRST_WEEK)}
      for ($i = 0; $i < 14; $i++) {
        $w = gmdate('Y-m-d', strtotime('${FIRST_WEEK} +' . (7 * $i) . ' days'));
        $wpdb->insert(psc_table('menus'), array('semaine_debut' => $w, 'lundi' => 'Plat e2e', 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')));
      }
      echo 'ok';
    `);
  });

  test.afterAll(() => cleanup());

  test('la semaine affichée reste envoyable hors des douze menus les plus lointains (MEN-02)', async ({ page }) => {
    await loginAsAdmin(page);

    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_menus&semaine_debut=${FIRST_WEEK}`);
    await expect(page.getByTestId(`menu-envoyer-${FIRST_WEEK}`)).toBeVisible();

    // Une autre semaine affichée : la liste reste bornée aux douze menus
    // les plus lointains.
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_menus&semaine_debut=2092-04-07`);
    await expect(page.getByTestId(`menu-envoyer-${FIRST_WEEK}`)).toHaveCount(0);

    const results = await new AxeBuilder({ page }).withTags(TAGS).exclude('#wpadminbar').include('.wrap').analyze();
    expect(results.violations.map((v) => v.id)).toEqual([]);
  });
  test('un jour fermé après l’enregistrement n’est plus annoncé (MEN-03)', async ({ page }) => {
    php(`global $wpdb; $wpdb->update(psc_table('menus'), array('jeudi' => 'Gratin fermé e2e'), array('semaine_debut' => '${FIRST_WEEK}')); echo 'ok';`);

    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_menus&semaine_debut=${FIRST_WEEK}`);
    await expect(page.getByTestId(`menu-apercu-${FIRST_WEEK}`)).toContainText('Lundi, Jeudi');

    php(`global $wpdb; $wpdb->insert(psc_table('school_calendar'), array('jour_date' => '${CLOSED_DAY}', 'label' => '${CALENDAR_LABEL}', 'is_closed' => 1, 'source' => 'manual', 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql'))); echo 'ok';`);

    await page.reload();
    await expect(page.getByTestId(`menu-apercu-${FIRST_WEEK}`)).toHaveText(/^\s*Lundi renseigné\(s\)\s*$/);

    // E-mail aux familles : capté avant envoi, le jour fermé n'y figure plus.
    const body = php(`
      $body = '';
      add_filter('wp_mail', function ($args) use (&$body) { $body = (string) $args['message']; return $args; });
      Psc_Mailer::send_weekly_menu((object) array('id' => 0, 'email' => 'menus-admin-liste@example.invalid', 'prenom' => 'Test', 'nom' => 'Test'), Psc_Menus::get_by_week('${FIRST_WEEK}'));
      echo (strpos($body, 'Plat e2e') !== false ? 'lundi' : '') . '|' . (strpos($body, 'Gratin fermé e2e') !== false ? 'jeudi' : '');
    `);
    expect(body).toBe('lundi|');
  });
});
