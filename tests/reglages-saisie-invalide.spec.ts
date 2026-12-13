/**
 * Réglages (ADM-06) — une seule règle pour une saisie invalide : le champ
 * est refusé, sa valeur précédente conservée, le reste enregistré, et
 * l'écran énumère les champs refusés. Couvre les cas autrefois vidés en
 * silence (adresse de la mairie), bloquants (IBAN) ou acceptés sans
 * contrôle (fenêtre de réinscription inversée).
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';

const OPTIONS = ['psc_mairie_email', 'psc_billing_org_iban', 'psc_billing_org_city', 'psc_reinscription_debut', 'psc_reinscription_fin'];

function php(code: string): string {
  return execFileSync(
    ENGINE,
    ['exec', CONTAINER, 'php', '/usr/local/bin/wp-cli.phar', 'eval', code, '--path=/var/www/html', '--allow-root'],
    { encoding: 'utf8' }
  ).trim().split('\n').pop() ?? '';
}

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**');
}

test('réglages : les champs invalides sont refusés et énumérés, le reste est enregistré', async ({ page }) => {
  const saved = php(`echo base64_encode(wp_json_encode(array_map('get_option', array('${OPTIONS.join("','")}'))));`);
  try {
    php(`update_option('psc_mairie_email','mairie.e2e@example.test');
      update_option('psc_billing_org_iban', psc_encrypt('FR7630006000011234567890189'), false);
      update_option('psc_reinscription_debut','2027-05-01'); update_option('psc_reinscription_fin','2027-05-31'); echo 'ok';`);
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);

    // Adresse sans point : acceptée par le navigateur, refusée par is_email().
    await page.locator('#psc-mairie-mail').fill('mairie@serveur');
    await page.locator('#psc-org-city').fill('Ville-E2E');
    await page.locator('#psc-reins-debut').fill('2027-06-30');
    await page.locator('#psc-reins-fin').fill('2027-06-01');
    // Un IBAN invalide ne retient pas le focus (piège clavier) : l'erreur
    // est posée sur le champ et reliée par aria-describedby.
    await page.locator('#psc-org-iban').fill('FR00 0000 0000 0000');
    await page.locator('#psc-org-iban').press('Tab');
    await expect(page.locator('#psc-org-bic')).toBeFocused();
    await expect(page.locator('#psc-org-iban')).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#psc-org-iban-bank-error')).toContainText('IBAN invalide');
    await expect(page.locator('#psc-org-iban')).toHaveAttribute('aria-describedby', /psc-org-iban-bank-error/);
    // form.submit() contourne les contrôles du navigateur (IBAN) pour
    // éprouver ceux du serveur. Appelé par le prototype : le bouton
    // name="submit" de submit_button() masque la méthode sur le formulaire.
    await Promise.all([
      page.waitForURL(/psc_msg=refused/),
      page.locator('#psc-org-iban').evaluate((el) => HTMLFormElement.prototype.submit.call((el as HTMLInputElement).form!)),
    ]);

    const notice = page.getByTestId('notice-settings-refused');
    await expect(notice).toContainText('Adresse de la mairie');
    await expect(notice).toContainText('IBAN du compte créancier');
    await expect(notice).toContainText('Fenêtre de réinscription');

    expect(php(`echo get_option('psc_mairie_email');`)).toBe('mairie.e2e@example.test');
    expect(php(`echo psc_decrypt(get_option('psc_billing_org_iban'));`)).toBe('FR7630006000011234567890189');
    expect(php(`echo get_option('psc_reinscription_debut').'|'.get_option('psc_reinscription_fin');`)).toBe('2027-05-01|2027-05-31');
    expect(php(`echo get_option('psc_billing_org_city');`)).toBe('Ville-E2E');

    const axe = await new AxeBuilder({ page }).include('#wpbody-content .wrap').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);
  } finally {
    php(`foreach (array_combine(array('${OPTIONS.join("','")}'), json_decode(base64_decode('${saved}'), true)) as $o => $v) update_option($o, $v); echo 'ok';`);
  }
});

test('réglages : un visiteur non connecté ne peut rien enregistrer', async ({ request }) => {
  const before = php(`echo get_option('psc_mairie_email');`);
  await request.post(`${APP_BASE}/wp-admin/admin-post.php`, {
    form: { action: 'psc_save_settings', mairie_email: 'pirate@example.test' },
    maxRedirects: 0,
  });
  expect(php(`echo get_option('psc_mairie_email');`)).toBe(before);
});

test('réglages des intervenants : l’ancien code partagé disparaît dès qu’une identité existe (ADM-07)', async ({ page }) => {
  const saved = php(`echo base64_encode(wp_json_encode(array(get_option('psc_sidscm_access_code'), get_option('psc_sidscm_intervenants'))));`);
  try {
    php(`update_option('psc_sidscm_access_code','CODEPARTAGE-E2E');
      update_option('psc_sidscm_intervenants', array(array('id'=>'e2eadm07','nom'=>'Intervenant E2E','code_hash'=>wp_hash_password('code-e2e-adm07'),'active'=>1,'expires_at'=>'','created_at'=>current_time('mysql'))));
      echo 'ok';`);
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);
    await expect(page.locator('#psc-sidscm-code')).toHaveCount(0);
    await page.getByRole('button', { name: 'Enregistrer' }).last().click();
    await expect(page).toHaveURL(/psc_msg=saved/);
    expect(php(`echo get_option('psc_sidscm_access_code');`)).toBe('');
    expect(php(`echo count(Psc_Sidscm::intervenants());`)).toBe('1');
  } finally {
    php(`$v = json_decode(base64_decode('${saved}'), true); update_option('psc_sidscm_access_code', $v[0]); update_option('psc_sidscm_intervenants', $v[1] ?: array()); echo 'ok';`);
  }
});
