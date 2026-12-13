/**
 * Réglages › Listes intervenantes SIDSCM (SAU-10) : l'ancien code partagé
 * a disparu — ni champ, ni aide, et sa valeur restée en base est effacée
 * au premier enregistrement. Sans intervenant actif, l'écran le signale ;
 * un code individuel garde sa longueur minimale (SEC-03).
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { APP_BASE } from '../helpers/env';
import { wp } from '../helpers/wp-cli';

const OPTIONS = ['psc_sidscm_access_code', 'psc_sidscm_intervenants'];

function php(code: string): string {
  return wp('eval', code)
    .trim().split('\n').pop() ?? '';
}

async function loginAsAdmin(page: Page) {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**');
}

// SAC-02 : un intervenant bloqué après trop de codes erronés est signalé
// sur sa ligne ; la mairie lève le blocage (nonce, capacité, journal).
// La limitation est coupée sur la stack de test : le blocage est posé
// directement dans l'option que lit l'écran.
test('Réglages › intervenants : blocage affiché et levé par la mairie (SAC-02)', async ({ page }) => {
  const all = [...OPTIONS, 'psc_sidscm_blocages'];
  const phpList = `json_decode(base64_decode('${Buffer.from(JSON.stringify(all)).toString('base64')}'), true)`;
  const saved = php(`echo base64_encode(serialize(array_map(function($o){ return get_option($o, null); }, ${phpList})));`);
  const deblocages = () => Number(php(`global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM " . psc_table('audit_log') . " WHERE action = 'intervenant.deblocage'");`));
  try {
    php(`update_option('psc_sidscm_intervenants', array(array('id' => 'e2ebloc', 'nom' => 'Bloqué Essai', 'code_hash' => wp_hash_password('CODE-BLOC-2026'), 'active' => 1, 'expires_at' => '', 'created_at' => current_time('mysql'))));
      update_option('psc_sidscm_blocages', array('e2ebloc' => array('gen' => 3, 'until' => time() + 1800, 'portee' => 'toutes_adresses')), false); echo 'ok';`);
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);
    await expect(page.getByTestId('sidscm-blocage-e2ebloc')).toContainText('toutes connexions confondues');
    const button = page.getByTestId('sidscm-debloquer-e2ebloc');
    await expect(button).toHaveAccessibleName('Lever le blocage de Bloqué Essai');
    const axe = await new AxeBuilder({ page }).include('#wpbody-content .wrap').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

    // Droits : sans nonce valide, rien n'est levé.
    const forged = await page.request.post(`${APP_BASE}/wp-admin/admin-post.php`, {
      form: { action: 'psc_sidscm_unblock', intervenant_id: 'e2ebloc', _wpnonce: 'invalide' },
      maxRedirects: 0,
    });
    expect(forged.status()).toBe(403);
    expect(php(`echo (int) get_option('psc_sidscm_blocages')['e2ebloc']['gen'];`)).toBe('3');

    const avant = deblocages();
    await button.click();
    await expect(page.locator('.notice-success', { hasText: 'Blocage de l’intervenant levé' })).toBeVisible();
    await expect(page.getByTestId('sidscm-blocage-e2ebloc')).toHaveCount(0);
    await expect(page.getByTestId('sidscm-debloquer-e2ebloc')).toHaveCount(0);
    // Nouvelle génération de compteurs : toutes les adresses repartent à zéro.
    expect(php(`$b = get_option('psc_sidscm_blocages')['e2ebloc']; echo (int) $b['gen'] . '|' . (int) isset($b['until']);`)).toBe('4|0');
    expect(deblocages()).toBe(avant + 1);
  } finally {
    php(`$v = unserialize(base64_decode('${saved}')); foreach (${phpList} as $i => $o) { if ($v[$i] === null) delete_option($o); else update_option($o, $v[$i]); } echo 'ok';`);
  }
});

test('Réglages › intervenants : plus de code partagé, absence d’intervenant actif signalée (SAU-10)', async ({ page }) => {
  const phpList = `json_decode(base64_decode('${Buffer.from(JSON.stringify(OPTIONS)).toString('base64')}'), true)`;
  const saved = php(`echo base64_encode(serialize(array_map(function($o){ return get_option($o, null); }, ${phpList})));`);
  try {
    php(`update_option('psc_sidscm_access_code', 'ANCIEN-CODE-2025'); update_option('psc_sidscm_intervenants', array()); echo 'ok';`);
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);

    // Ni champ ni aide du code partagé, même registre vide.
    await expect(page.locator('#psc-sidscm-code')).toHaveCount(0);
    await expect(page.locator('#psc-sidscm-code-help')).toHaveCount(0);
    await expect(page.locator('#wpbody-content')).not.toContainText('code partagé');
    await expect(page.getByTestId('sidscm-aucun-intervenant')).toContainText('Aucun intervenant actif');

    // Le premier enregistrement efface la valeur restée en base.
    await page.getByRole('button', { name: 'Enregistrer' }).last().click();
    await expect(page).toHaveURL(/psc_msg=saved/);
    expect(php(`echo get_option('psc_sidscm_access_code', 'absente');`)).toBe('absente');

    // Un intervenant actif : l'avertissement disparaît.
    php(`update_option('psc_sidscm_intervenants', array(array('id' => 'e2eint', 'nom' => 'Intervenant E2E', 'code_hash' => wp_hash_password('CODE-INDIV-2026'), 'active' => 1, 'expires_at' => '', 'created_at' => current_time('mysql')))); echo 'ok';`);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);
    await expect(page.getByTestId('sidscm-aucun-intervenant')).toHaveCount(0);
    await expect(page.locator('#psc-sidscm-code-min')).toContainText('caractères minimum');

    const axe = await new AxeBuilder({ page }).include('#wpbody-content .wrap').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);
  } finally {
    php(`$v = unserialize(base64_decode('${saved}')); foreach (${phpList} as $i => $o) { if ($v[$i] === null) delete_option($o); else update_option($o, $v[$i]); } echo 'ok';`);
  }
});
