/**
 * Lien de connexion invalide ou expiré (§6.6) : l'erreur s'affiche en
 * bandeau persistant annoncé aux technologies d'assistance (role="alert"),
 * comme les autres erreurs de l'accueil, et propose l'action utile —
 * redemander un lien, qui place le focus dans le champ e-mail. Elle ne
 * disparaît plus d'elle-même au bout de 3 s comme une confirmation.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { readFormPageUrl } from '../playwright/seed-result';
import { wp } from '../helpers/wp-cli';

const EMAIL = 'lien-invalide.e2e@example.test';
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

function php(code: string): string {
  return wp('eval', code).trim().split('\n').pop() ?? '';
}

function purge(): void {
  php(`global $wpdb; $wpdb->delete(psc_table('parents'), array('email' => '${EMAIL}')); echo 'ok';`);
}

/** Famille dont le dernier lien a expiré ; renvoie ce lien. */
function expiredLink(): string {
  purge();
  return php(`global $wpdb;
    $wpdb->insert(psc_table('parents'), array('email' => '${EMAIL}', 'nom' => 'LienE2E', 'prenom' => 'Famille', 'active' => 1,
      'onboarding_seen_at' => current_time('mysql'), 'created_at' => current_time('mysql')));
    $pid = (int) $wpdb->insert_id; $t = bin2hex(random_bytes(32));
    $wpdb->update(psc_table('parents'), array('token_hash' => psc_hash_token($t), 'token_expires' => gmdate('Y-m-d H:i:s', time() - 60)), array('id' => $pid));
    echo add_query_arg(array('psc_pid' => $pid, 'psc_token' => $t), Psc_Mailer::form_page_url());`);
}

function unknownLink(): string {
  const base = readFormPageUrl();
  return `${base}${base.includes('?') ? '&' : '?'}psc_pid=999999999&psc_token=${'0'.repeat(64)}`;
}

async function expectPersistentAlert(page: Page, code: string, text: RegExp): Promise<void> {
  await expect(page).toHaveURL(new RegExp(`psc_msg=${code}`));
  const notice = page.getByTestId(`notice-${code}`);
  await expect(notice).toBeVisible();
  await expect(notice).toHaveAttribute('role', 'alert');
  await expect(notice).toContainText(text);
  await expect(notice).not.toHaveClass(/psc-toast/);

  // L'ancienne popin disparaissait au bout de 3 s : le bandeau reste.
  await page.waitForTimeout(3500);
  await expect(notice).toBeVisible();
  await expect(page).toHaveURL(new RegExp(`psc_msg=${code}`));

  const axe = await new AxeBuilder({ page }).withTags(TAGS).exclude('#wpadminbar').analyze();
  expect(axe.violations.map((v) => `${v.id} : ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`)).toEqual([]);

  // Action utile, au clavier : redemander un lien depuis le champ e-mail.
  const relink = notice.getByRole('link', { name: 'Demander un nouveau lien' });
  await relink.focus();
  await page.keyboard.press('Enter');
  await expect(page.getByTestId('login-email-input')).toBeFocused();
}

test.describe('Lien de connexion invalide ou expiré', () => {
  test.afterAll(() => { purge(); });

  test('lien inconnu : bandeau persistant annoncé, avec « Demander un nouveau lien »', async ({ page }) => {
    await page.goto(unknownLink());
    await expectPersistentAlert(page, 'bad_token', /Ce lien n'est pas valide/);
    // Aucune session ouverte : on reste sur l'accueil visiteur.
    await expect(page.getByTestId('login-form')).toBeVisible();
  });

  test('lien expiré : bandeau persistant annoncé, puis nouvelle demande de lien', async ({ page }) => {
    await page.goto(expiredLink());
    await expectPersistentAlert(page, 'expired_token', /Ce lien a expiré/);
    await expect(page.getByTestId('login-form')).toBeVisible();

    await page.keyboard.type(EMAIL);
    await page.keyboard.press('Enter');
    await expect(page.getByTestId('notice-link_sent')).toBeVisible();
  });
});
