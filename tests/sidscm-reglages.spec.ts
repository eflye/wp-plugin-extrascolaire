/**
 * Réglages › Listes intervenantes SIDSCM (INT-06, ADM-07) : l'aide du code
 * partagé dit qu'il n'est accepté que tant qu'aucune identité n'existe, le
 * champ disparaît dès la première, et un code partagé
 * modifié respecte la longueur minimale (SEC-03) sans invalider un ancien
 * code court renvoyé tel quel par le formulaire.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';

const OPTIONS = ['psc_sidscm_access_code', 'psc_sidscm_intervenants'];

function php(code: string): string {
  return execFileSync(ENGINE, ['exec', CONTAINER, 'php', '/usr/local/bin/wp-cli.phar', '--allow-root', '--path=/var/www/html', 'eval', code], { encoding: 'utf8' })
    .trim().split('\n').pop() ?? '';
}

async function loginAsAdmin(page: Page) {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**');
}

test('Réglages › code partagé des intervenants : aide exacte et longueur minimale d’un code modifié', async ({ page }) => {
  const phpList = `json_decode(base64_decode('${Buffer.from(JSON.stringify(OPTIONS)).toString('base64')}'), true)`;
  const saved = php(`echo base64_encode(serialize(array_map(function($o){ return get_option($o, ''); }, ${phpList})));`);
  try {
    php(`update_option('psc_sidscm_access_code', 'ABC'); update_option('psc_sidscm_intervenants', array()); echo 'ok';`);
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);

    const field = page.locator('#psc-sidscm-code');
    const help = page.locator('#psc-sidscm-code-help');
    await expect(help).toContainText('accepté uniquement tant qu\'aucune identité');
    await expect(help).not.toContainText('Ignoré');
    await expect(help).not.toContainText('désactive complètement');

    // Ancien code court renvoyé tel quel : conservé, aucun refus.
    await page.getByRole('button', { name: 'Enregistrer' }).last().click();
    await expect(page.getByTestId('notice-sidscm-shared-code-refused')).toHaveCount(0);
    expect(php(`echo get_option('psc_sidscm_access_code');`)).toBe('ABC');

    // Code modifié trop court : refusé, l'ancien est conservé.
    await field.fill('XYZ');
    await page.getByRole('button', { name: 'Enregistrer' }).last().click();
    await expect(page.getByTestId('notice-sidscm-shared-code-refused')).toBeVisible();
    expect(php(`echo get_option('psc_sidscm_access_code');`)).toBe('ABC');

    // Code modifié assez long : enregistré.
    await page.locator('#psc-sidscm-code').fill('NOUVEAU-CODE-2026');
    await page.getByRole('button', { name: 'Enregistrer' }).last().click();
    expect(php(`echo get_option('psc_sidscm_access_code');`)).toBe('NOUVEAU-CODE-2026');

    // Une identité enregistrée : le code partagé, qui n'ouvre plus rien,
    // n'est plus proposé (ADM-07, qui remplace l'aide « Ignoré » d'INT-06).
    php(`update_option('psc_sidscm_intervenants', array(array('id' => 'e2eint', 'nom' => 'Intervenant E2E', 'code_hash' => wp_hash_password('CODE-INDIV-2026'), 'active' => 1, 'expires_at' => '', 'revoked_at' => ''))); echo 'ok';`);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);
    await expect(page.locator('#psc-sidscm-code')).toHaveCount(0);
    await expect(page.locator('#psc-sidscm-code-min')).toContainText('caractères minimum');

    const axe = await new AxeBuilder({ page }).include('#wpbody-content .wrap').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);
  } finally {
    php(`$v = unserialize(base64_decode('${saved}')); foreach (${phpList} as $i => $o) update_option($o, $v[$i]); echo 'ok';`);
  }
});
