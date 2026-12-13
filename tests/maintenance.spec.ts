/**
 * Périscolaire › Maintenance : la mise à jour conduite depuis le backoffice,
 * sans ligne de commande. Parcours des cinq étapes, refus côté serveur,
 * droits, et une clé générée qui n'est jamais enregistrée.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { APP_BASE } from '../helpers/env';
import { wp } from '../helpers/wp-cli';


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

test.describe.serial('Maintenance du backoffice', () => {
  test.beforeEach(() => { php(`delete_option('psc_maintenance'); echo 'ok';`); });
  test.afterAll(() => { php(`delete_option('psc_maintenance'); echo 'ok';`); });

  test('parcours des étapes : sauvegarde, clé, réglages, recette', async ({ page }) => {
    await loginAsAdmin(page);

    // Rappel sur le tableau de bord tant qu'il reste des étapes.
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_dashboard`);
    await expect(page.getByTestId('notice-maintenance')).toContainText('Maintenance');

    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_maintenance`);
    await expect(page.getByRole('heading', { level: 1, name: 'Maintenance' })).toBeVisible();
    await expect(page.getByTestId('maintenance-status-sauvegarde')).toHaveText('À faire');

    const axe = await new AxeBuilder({ page }).include('#wpbody-content').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

    // 1. Sauvegarde.
    await page.getByTestId('maintenance-sauvegarde-check').check();
    await page.getByTestId('maintenance-sauvegarde-submit').click();
    await expect(page.getByTestId('maintenance-status-sauvegarde')).toHaveText('Fait');
    await expect(page.getByTestId('maintenance-sauvegarde')).toContainText('Sauvegarde confirmée par');

    // 2. Base : à jour sur l'instance de test.
    await expect(page.getByTestId('maintenance-status-base')).toHaveText('Fait');

    // 3. Clé : tirée de la base ici ; la clé générée est affichée une fois,
    //    au format attendu, et n'est enregistrée nulle part.
    await expect(page.getByTestId('maintenance-cle-source')).toContainText('tirée de la base');
    await page.getByTestId('maintenance-generer-cle').click();
    const shown = page.getByTestId('maintenance-cle-generee');
    await expect(shown).toContainText('PSC_ENCRYPTION_KEY: "');
    const key = ((await shown.textContent()) ?? '').match(/PSC_ENCRYPTION_KEY: "([0-9a-f]{64})"/)?.[1];
    expect(key, 'clé de 64 caractères hexadécimaux').toBeTruthy();
    await expect(shown).toContainText(`define( 'PSC_ENCRYPTION_KEY', '${key}' );`);
    expect(php(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", '%${key}%'));`), 'clé enregistrée dans les options').toBe('0');
    expect(php(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . psc_table('audit_log') . " WHERE CONCAT_WS(' ', resume, details) LIKE %s", '%${key}%'));`), 'clé dans le journal').toBe('0');
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_maintenance`);
    await expect(page.getByTestId('maintenance-cle-generee')).toHaveCount(0);

    // 4. Modèles relus.
    await page.getByTestId('maintenance-modeles').click();
    await expect(page.getByTestId('maintenance-reglage-modeles')).toContainText('Fait :');
    // SLI-05 : la stack de test tourne en type « local », limitation coupée : signalé.
    await expect(page.getByTestId('maintenance-reglage-limitation')).toContainText('À faire :');
    await expect(page.getByTestId('maintenance-reglage-limitation')).toContainText('WP_ENVIRONMENT_TYPE');

    // 5. Recette : chaque point garde son auteur et sa date.
    for (const item of ['tableau_de_bord', 'connexion', 'documents', 'planning', 'iban', 'journal']) {
      await page.getByTestId(`maintenance-recette-${item}`).check();
    }
    await page.getByTestId('maintenance-recette-submit').click();
    await expect(page.getByTestId('maintenance-status-recette')).toHaveText('Fait');
    await expect(page.getByTestId('maintenance-recette')).toContainText('— par');
    await page.getByTestId('maintenance-recette-iban').uncheck();
    await page.getByTestId('maintenance-recette-submit').click();
    await expect(page.getByTestId('maintenance-status-recette')).toHaveText('À faire');
  });

  test('refus côté serveur : sauvegarde non cochée, rechiffrement avec la clé en base', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_maintenance`);

    // Formulaire forgé sans la case : refusé, rien d'enregistré.
    const r1 = await page.request.post(`${APP_BASE}/wp-admin/admin-post.php`, {
      form: { action: 'psc_config_maintenance_sauvegarde', _wpnonce: await page.locator('#maintenance-sauvegarde form, [data-testid=maintenance-sauvegarde] form').locator('input[name=_wpnonce]').inputValue() },
      maxRedirects: 0,
    });
    expect(r1.headers()['location']).toContain('psc_msg=sauvegarde_requise');
    expect(php(`echo (int) !empty(Psc_Admin_Maintenance::state()['sauvegarde']);`)).toBe('0');

    // Rechiffrement demandé alors que la clé est dans la base : refusé
    // par le contrôleur lui-même (appelé avec un nonce valide, la
    // redirection interceptée), sauvegarde confirmée ou non.
    const refus = (confirmed: boolean) => php(`
      wp_set_current_user(1);
      ${confirmed ? "update_option('psc_maintenance', array('version' => PSC_VERSION, 'sauvegarde' => array('user' => 1, 'at' => current_time('mysql')), 'modeles' => null, 'recette' => array()));" : ''}
      $_POST = $_REQUEST = array('_wpnonce' => wp_create_nonce('psc_config_maintenance_rechiffrer'));
      add_filter('wp_redirect', function ($l) { echo $l; exit; }, 99);
      Psc_Admin_Maintenance::handle_rechiffrer();`);
    const rechiffrements = () => php(`global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM " . psc_table('audit_log') . " WHERE action = 'systeme.rechiffrement'");`);
    const avant = rechiffrements();
    expect(refus(true)).toContain('psc_msg=cle_en_base');
    expect(rechiffrements(), 'rechiffrement lancé malgré la clé en base').toBe(avant);
  });

  test('rapport de rétention : tableau en lecture seule, simulation sans suppression (RGP-05)', async ({ page }) => {
    // Une demande non confirmée vieille de 30 jours : comptée, jamais supprimée par la page.
    const requestId = php(`global $wpdb; $old = wp_date('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS);
      $wpdb->insert(psc_table('requests'), array('email' => 'maintenance-retention.e2e@example.test', 'status' => 'unverified', 'created_at' => $old));
      echo (int) $wpdb->insert_id;`);
    try {
      const attendu = php(`foreach (Psc_Retention::run()['categories'] as $c) if ($c['key'] === 'requests_unconfirmed') echo (int) $c['examined'];`);
      expect(Number(attendu)).toBeGreaterThanOrEqual(1);

      await loginAsAdmin(page);
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_maintenance`);
      const table = page.getByTestId('maintenance-retention').getByRole('table', { name: 'Durées de conservation et prochaines purges' });
      await expect(table).toBeVisible();
      await expect(table.getByRole('columnheader')).toHaveText(['Catégorie', 'Durée', 'Lignes concernées', 'Prochaine exécution']);
      const ligne = page.getByTestId('maintenance-retention-requests_unconfirmed');
      await expect(ligne.getByRole('rowheader')).toHaveText('Demandes d’inscription non confirmées');
      await expect(ligne.locator('td').nth(0)).toContainText('7 jours');
      await expect(ligne.locator('td').nth(1)).toHaveText(attendu);
      await expect(ligne.locator('td').nth(2)).toHaveText(/^\d{2}\/\d{2}\/\d{4} à \d{2}:\d{2}$|^Non planifiée$/);
      await expect(page.getByTestId('maintenance-retention-allergies').locator('td').nth(1)).toHaveText('Sans purge propre');
      // Aucun formulaire : la section ne déclenche rien.
      await expect(page.getByTestId('maintenance-retention').locator('form, button')).toHaveCount(0);
      expect(php(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . psc_table('requests') . " WHERE id = %d", ${requestId}));`), 'la page a supprimé une demande').toBe('1');

      const axe = await new AxeBuilder({ page }).include('[data-testid=maintenance-retention]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);
    } finally {
      php(`global $wpdb; $wpdb->delete(psc_table('requests'), array('id' => ${requestId})); echo 'ok';`);
    }
  });

  // SAU-10 : l'ancien code partagé a disparu ; l'étape des réglages
  // signale l'absence d'intervenant nommé actif, et ne la signale plus
  // dès qu'il y en a un.
  test('réglages : absence d’intervenant actif signalée (SAU-10)', async ({ page }) => {
    const saved = php(`echo base64_encode(serialize(get_option('psc_sidscm_intervenants', null)));`);
    try {
      php(`update_option('psc_sidscm_intervenants', array(array('id' => 'e2emaint', 'nom' => 'Inactif Maintenance', 'code_hash' => wp_hash_password('Code-Maint-2026'), 'active' => 0, 'expires_at' => '', 'created_at' => current_time('mysql')))); echo 'ok';`);
      await loginAsAdmin(page);
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_maintenance`);
      const row = page.getByTestId('maintenance-reglage-intervenants');
      await expect(row).toContainText('À faire :');
      await expect(row).toContainText('personne ne peut pointer');
      await expect(row.getByRole('link', { name: 'Ouvrir' })).toHaveAttribute('href', /page=psc_settings#psc-sidscm$/);
      await expect(page.getByTestId('maintenance-status-reglages')).toHaveText('À faire');

      php(`update_option('psc_sidscm_intervenants', array(array('id' => 'e2emaint', 'nom' => 'Actif Maintenance', 'code_hash' => wp_hash_password('Code-Maint-2026'), 'active' => 1, 'expires_at' => '', 'created_at' => current_time('mysql')))); echo 'ok';`);
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_maintenance`);
      await expect(page.getByTestId('maintenance-reglage-intervenants')).toContainText('Fait :');
      await expect(page.getByTestId('maintenance-reglage-intervenants').getByRole('link')).toHaveCount(0);
    } finally {
      php(`$v = unserialize(base64_decode('${saved}')); if ($v === null) delete_option('psc_sidscm_intervenants'); else update_option('psc_sidscm_intervenants', $v); echo 'ok';`);
    }
  });

  test('droits : réservée à la configuration', async ({ page }) => {
    try {
      php(`$u = get_user_by('login', 'admin'); $u->add_cap('psc_manage_config', false); echo 'ok';`);
      await loginAsAdmin(page);
      const res = await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_maintenance`);
      expect(res?.status()).toBe(403);
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_dashboard`);
      await expect(page.getByTestId('notice-maintenance')).toHaveCount(0);
    } finally {
      php(`$u = get_user_by('login', 'admin'); $u->remove_cap('psc_manage_config'); echo 'ok';`);
    }
  });
});
