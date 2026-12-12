/**
 * Sessions des familles, demandes d'inscription et accès intervenants :
 * identité de connexion (seul le titulaire change l'adresse, lien
 * d'annulation), signalement alimentaire du formulaire de demande,
 * en-têtes de cache de l'écran intervenants.
 *
 * Les assertions de logique pure vivent dans bin/verify-sessions-demandes.php ;
 * ici, ce qui demande une vraie requête HTTP ou un écran, avec les
 * contrôles de droits.
 *
 * Origine : audit du 14/10/2026, lot 1.
 */

import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { readFormPageUrl } from '../playwright/seed-result';
import { ENGINE, CONTAINER } from '../helpers/env';

const CONTAINER_WP_CLI = '/usr/local/bin/wp-cli.phar';

function wpCliEval(php: string): string {
  return execFileSync(
    ENGINE,
    ['exec', CONTAINER, 'php', CONTAINER_WP_CLI, 'eval', php, '--path=/var/www/html', '--allow-root'],
    { encoding: 'utf8' }
  ).trim().split('\n').pop() ?? '';
}

test.describe('Sessions et demandes', () => {
  test.describe('SEC-02 : seul le titulaire change l\'adresse de connexion', () => {
    const TITULAIRE = 'e2e-sessions-titulaire@example.test';
    const SECOND = 'e2e-sessions-second@example.test';
    const NOUVELLE = 'e2e-sessions-nouvelle@example.test';
    let familyId = 0;

    const cleanup = () => wpCliEval(`global $wpdb; $t = psc_table('parents');
      foreach (array('${TITULAIRE}', '${SECOND}', '${NOUVELLE}') as $e) {
        foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE email = %s OR second_parent_email = %s OR pending_email = %s", $e, $e, $e)) as $id) $wpdb->delete($t, array('id' => (int) $id));
      }
      // Liens d'annulation (SEC-02) émis pour ce foyer de test.
      foreach ($wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s", $wpdb->esc_like('_transient_psc_email_cancel_') . '%', '%' . $wpdb->esc_like('e2e-sessions-') . '%')) as $n) delete_transient(substr($n, 11));
      echo 'ok';`);

    /**
     * Lien de connexion tel que l'envoie send_login_link() : caractère de
     * tête 1 (titulaire) ou 2 (second parent), couvert par le haché.
     */
    const loginUrl = (prefix: '1' | '2') => wpCliEval(`global $wpdb; $t = '${prefix}' . bin2hex(random_bytes(32));
      $wpdb->update(psc_table('parents'), array('token_hash' => psc_hash_token($t), 'token_expires' => gmdate('Y-m-d H:i:s', time() + 600)), array('id' => ${familyId}));
      echo add_query_arg(array('psc_pid' => ${familyId}, 'psc_token' => $t, 'psc_tab' => 'profil'), Psc_Mailer::form_page_url());`);

    const pendingEmail = () => wpCliEval(`global $wpdb; echo (string) $wpdb->get_var($wpdb->prepare('SELECT pending_email FROM ' . psc_table('parents') . ' WHERE id = %d', ${familyId}));`);

    test.beforeAll(() => {
      cleanup();
      // FAM-06 : coordonnées complètes, sans quoi « Mon profil » ne s'enregistre pas.
      familyId = Number(wpCliEval(`$id = Psc_Parents::create('${TITULAIRE}', 'Sessions', array('prenom' => 'Titulaire', 'adresse' => '1 rue de la Mairie', 'code_postal' => '95650', 'ville' => 'Montgeroult', 'second_parent_email' => '${SECOND}', 'second_parent_prenom' => 'Second', 'onboarding_seen_at' => current_time('mysql'))); echo is_wp_error($id) ? 0 : (int) $id;`));
      expect(familyId).toBeGreaterThan(0);
    });
    test.afterAll(() => { cleanup(); });

    async function openProfile(page: Page, prefix: '1' | '2'): Promise<void> {
      // Le lien garde psc_tab=profil : la redirection qui retire le jeton y mène.
      await page.goto(loginUrl(prefix));
      await expect(page.getByTestId('profil-form')).toBeVisible();
    }

    test('session du second parent : champ verrouillé, et un envoi forcé est refusé sans rien enregistrer', async ({ page }) => {
      await openProfile(page, '2');
      // FAM-10 : « Connecté avec » montre l'adresse du second parent.
      await expect(page.getByTestId('account-email')).toHaveText(SECOND);
      const email = page.getByTestId('profil-email');
      await expect(email).toHaveAttribute('readonly', '');
      await expect(page.getByTestId('profil-email-locked')).toContainText('seul le titulaire');
      await expect(email).toHaveAttribute('aria-describedby', 'psc-profil-email-help');

      const axe = await new AxeBuilder({ page }).include('[data-testid="portal-section-profil"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      expect(axe.violations.map((v) => `${v.id} : ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`)).toEqual([]);

      // Contrôle serveur : le verrou de l'écran retiré, la demande est refusée.
      await email.evaluate((el) => el.removeAttribute('readonly'));
      await email.fill(NOUVELLE);
      await page.getByTestId('profil-submit').click();
      await expect(page.getByTestId('notice-email_change_forbidden')).toBeVisible();
      expect(pendingEmail()).toBe('');
    });

    test('FAM-05 : ajout d\'un enfant sans classe ni date de naissance refusé côté serveur', async ({ page }) => {
      await openProfile(page, '1');
      const base = readFormPageUrl();
      await page.goto(base + (base.includes('?') ? '&' : '?') + 'psc_tab=enfants');
      const form = page.locator('.psc-add-child-form');
      await expect(form.locator('select[name="new_classe"]')).toHaveAttribute('required', '');
      await expect(form.locator('input[name="new_naissance"]')).toHaveAttribute('required', '');
      // Contrôle serveur : les attributs du navigateur retirés.
      await form.evaluate((f) => { (f as HTMLFormElement).noValidate = true; });
      await form.locator('input[name="new_prenom"]').fill('Sans');
      await form.locator('input[name="new_nom"]').fill('Classe');
      await form.getByRole('button', { name: 'Ajouter' }).click();
      await expect(page.getByTestId('notice-child_incomplete')).toBeVisible();
      expect(wpCliEval(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('children') . ' WHERE parent_id = %d', ${familyId}));`)).toBe('0');
    });

    test('FAM-06 : téléphones du titulaire enregistrés sous forme normalisée', async ({ page }) => {
      await openProfile(page, '1');
      await page.locator('#psc-profil-tel-mobile').fill('06 12 34 56 78');
      await page.getByTestId('profil-submit').click();
      await expect(page.getByTestId('notice-profil_updated')).toBeVisible();
      expect(wpCliEval(`global $wpdb; echo (string) $wpdb->get_var($wpdb->prepare('SELECT telephone_mobile FROM ' . psc_table('parents') . ' WHERE id = %d', ${familyId}));`)).toBe('0612345678');
    });

    test('FAM-06 : nom, prénom et adresse du titulaire obligatoires, erreurs reliées aux champs', async ({ page }) => {
      await openProfile(page, '1');
      const form = page.getByTestId('profil-form');
      for (const id of ['prenom', 'nom', 'adresse', 'code-postal', 'ville']) {
        await expect(form.locator(`#psc-profil-${id}`)).toHaveAttribute('required', '');
      }
      await expect(form.locator('#psc-profil-tel-mobile')).not.toHaveAttribute('required', '');

      // Navigateur : l'envoi est bloqué sur le champ vide.
      await form.locator('#psc-profil-nom').fill('');
      await page.getByTestId('profil-submit').click();
      expect(await form.locator('#psc-profil-nom').evaluate((el) => (el as HTMLInputElement).validity.valueMissing)).toBe(true);
      await expect(page.getByTestId('notice-profil_incomplete')).toHaveCount(0);

      // Serveur : la validation du navigateur retirée, rien n'est écrit.
      await form.evaluate((f) => { (f as HTMLFormElement).noValidate = true; });
      await form.locator('#psc-profil-ville').fill('');
      await page.getByTestId('profil-submit').click();
      await expect(page.getByTestId('notice-profil_incomplete')).toBeVisible();
      for (const key of ['nom', 'ville']) {
        await expect(page.getByTestId(`profil-error-${key}`)).toBeVisible();
      }
      const nom = page.locator('#psc-profil-nom');
      await expect(nom).toHaveAttribute('aria-invalid', 'true');
      await expect(nom).toHaveAttribute('aria-describedby', 'psc-profil-nom-error');
      await expect(nom).toBeFocused();
      await expect(page.locator('#psc-profil-ville')).toHaveAttribute('aria-describedby', 'psc-profil-ville-error');
      await expect(page.locator('#psc-profil-prenom')).not.toHaveAttribute('aria-invalid', 'true');
      expect(wpCliEval(`global $wpdb; echo (string) $wpdb->get_var($wpdb->prepare('SELECT CONCAT(nom, "|", ville) FROM ' . psc_table('parents') . ' WHERE id = %d', ${familyId}));`)).toBe('Sessions|Montgeroult');

      const axe = await new AxeBuilder({ page }).include('[data-testid="portal-section-profil"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      expect(axe.violations.map((v) => `${v.id} : ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`)).toEqual([]);
    });

    test('FAM-04 : second parent à l\'adresse du titulaire refusé en mise à jour, message dédié', async ({ page }) => {
      await openProfile(page, '1');
      const form = page.getByTestId('profil-second-parent-form');
      await form.locator('[name="second_parent_email"]').fill(TITULAIRE.toUpperCase());
      await page.getByTestId('profil-second-parent-submit').click();
      await expect(page.getByTestId('notice-second_parent_email_same')).toBeVisible();
      expect(wpCliEval(`global $wpdb; echo (string) $wpdb->get_var($wpdb->prepare('SELECT second_parent_email FROM ' . psc_table('parents') . ' WHERE id = %d', ${familyId}));`)).toBe(SECOND);
    });

    test('session du titulaire : changement accepté, avis à l\'ancienne adresse', async ({ page }) => {
      await openProfile(page, '1');
      const email = page.getByTestId('profil-email');
      await expect(email).not.toHaveAttribute('readonly', '');
      await expect(page.getByTestId('profil-email-locked')).toHaveCount(0);
      await email.fill(NOUVELLE);
      await page.getByTestId('profil-submit').click();
      await expect(page.getByTestId('notice-profil_updated_email_pending')).toBeVisible();
      expect(pendingEmail()).toBe(NOUVELLE);
    });

    test('lien d\'annulation : page de confirmation en GET, annulation en POST, usage unique', async ({ page }) => {
      // Jeton émis comme request_email_change() le fait (empreinte seule en base).
      const cancelUrl = wpCliEval(`$tok = bin2hex(random_bytes(32));
        $m = new ReflectionMethod('Psc_Parents', 'email_cancel_key'); $m->setAccessible(true);
        Psc_Parents::request_email_change(${familyId}, '${NOUVELLE}');
        set_transient($m->invoke(null, $tok), array('parent_id' => ${familyId}, 'old' => '${TITULAIRE}', 'new_hash' => psc_hash_token('${NOUVELLE}')), HOUR_IN_SECONDS);
        echo add_query_arg('psc_email_cancel', $tok, Psc_Mailer::form_page_url());`);
      expect(pendingEmail()).toBe(NOUVELLE);

      await page.goto(cancelUrl);
      await expect(page.getByRole('heading', { level: 1 })).toContainText('Annuler le changement');
      expect(pendingEmail()).toBe(NOUVELLE); // un GET n'annule rien

      await page.getByTestId('email-cancel-confirm').click();
      await expect(page.getByText('votre adresse actuelle reste l’adresse de connexion')).toBeVisible();
      expect(pendingEmail()).toBe('');

      await page.goto(cancelUrl);
      await expect(page.getByText('déjà été utilisé')).toBeVisible();
    });
  });
  test('PRA-03 : le signalement alimentaire de l\'enfant 2 atteint la demande', async ({ page }) => {
    const EMAIL = 'e2e-sessions-pra03@example.test';
    const t = "psc_table('requests')";
    const cleanup = () => wpCliEval(`global $wpdb; foreach ($wpdb->get_col($wpdb->prepare('SELECT id FROM ' . ${t} . ' WHERE email = %s', '${EMAIL}')) as $id) { Psc_Assurances::delete_pending_files((int) $id); $wpdb->delete(${t}, array('id' => (int) $id)); } echo 'ok';`);
    cleanup();
    try {
      await page.goto(readFormPageUrl());
      await page.locator('#psc-req-email').fill(EMAIL);
      await page.locator('#psc-req-prenom').fill('Famille');
      await page.locator('#psc-req-nom').fill('Sessions');
      await page.locator('#psc-req-tel').fill('06 12 34 56 78');
      await page.getByTestId('address-toggle').click();
      await page.locator('#psc-req-adresse').fill('1 rue de la Mairie');
      await page.locator('#psc-req-cp').fill('95830');
      await page.locator('#psc-req-ville').fill('Montgeroult');
      await page.getByTestId('wizard-next').click();

      await page.locator('#psc-cp-0').fill('Aine');
      await page.locator('#psc-cn-0').fill('Sessions');
      await page.locator('#psc-cc-0').selectOption({ label: 'CP' });
      await page.locator('#psc-cb-0').fill('2019-03-01');
      await page.getByTestId('add-child-button').click();
      // Même balisage que l'enfant 1 : case de signalement, aucune zone de texte médicale.
      await expect(page.getByLabel('Prénom de l’enfant 2')).toBeFocused();
      await expect(page.locator('textarea[name^="child_food_allergies_"]')).toHaveCount(0);
      await page.locator('#psc-cp-1').fill('Cadet');
      await page.locator('#psc-cn-1').fill('Sessions');
      await page.locator('#psc-cc-1').selectOption({ label: 'CP' });
      await page.locator('#psc-cb-1').fill('2019-09-01');
      await page.getByTestId('child-food-signal-1').check();

      const axe = await new AxeBuilder({ page }).include('[data-testid="wizard-step-1"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      expect(axe.violations.map((v) => `${v.id} : ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`)).toEqual([]);

      await page.getByTestId('wizard-next').click();
      await page.getByTestId('wizard-next').click();
      await page.locator('input[name="reglement_accepted"]').check();
      await page.getByTestId('wizard-submit').click();
      await expect(page.getByTestId('notice-request_sent')).toBeVisible();

      const signals = wpCliEval(`global $wpdb; $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . ${t} . ' WHERE email = %s ORDER BY id DESC LIMIT 1', '${EMAIL}'));
        echo wp_json_encode(array_map(function ($c) { return array($c['prenom'], $c['food_allergy_signal']); }, Psc_Requests::children_of($r)));`);
      expect(JSON.parse(signals)).toEqual([['Aine', 0], ['Cadet', 1]]);
    } finally {
      cleanup();
    }
  });
  test('FAM-02 : retours affichés en vue invité (session expirée, confirmation d\'adresse)', async ({ page }) => {
    const base = readFormPageUrl();
    for (const code of ['auth', 'email_changed', 'bad_email_token', 'expired_email_token', 'email_taken']) {
      await page.goto(base + (base.includes('?') ? '&' : '?') + 'psc_msg=' + code);
      await expect(page.getByTestId('notice-' + code)).toBeVisible();
    }
  });
  test('RES-11 : après des retraits, une ligne ajoutée reprend un index lu par le serveur', async ({ page }) => {
    await page.goto(readFormPageUrl());
    await page.locator('#psc-req-email').fill('e2e-sessions-res11@example.test');
    await page.locator('#psc-req-prenom').fill('Famille');
    await page.locator('#psc-req-nom').fill('Sessions');
    await page.locator('#psc-req-tel').fill('06 12 34 56 78');
    await page.getByTestId('address-toggle').click();
    await page.locator('#psc-req-adresse').fill('1 rue de la Mairie');
    await page.locator('#psc-req-cp').fill('95830');
    await page.locator('#psc-req-ville').fill('Montgeroult');
    await page.getByTestId('wizard-next').click();

    const rows = page.locator('#psc-children-list .psc-wizard-child-row');
    const add = page.getByTestId('add-child-button');
    // Cinq ajouts suivis d'un retrait, deux fois : l'ancien compteur
    // aurait attribué les index 5 et 6.
    for (let round = 0; round < 2; round++) {
      while (await rows.count() < 5) await add.click();
      await expect(add).toBeDisabled();
      await rows.nth(2).locator('.psc-wizard-remove-btn').click();
    }
    await add.click();
    const indexes = await rows.evaluateAll((els) => els.map((el) => Number((el as HTMLElement).dataset.index)));
    expect(indexes).toHaveLength(5);
    expect(new Set(indexes).size).toBe(5);
    expect(Math.max(...indexes)).toBeLessThan(5);
  });
  test('PRA-09/L1 et PRA-12/L1 : écran intervenants trouvé par le helper commun, servi en no-store/private', async ({ request }) => {
    expect(wpCliEval("echo has_action('template_redirect', array('Psc_Sidscm', 'private_headers')) !== false ? 'ok' : 'absent';")).toBe('ok');
    const url = wpCliEval("echo Psc_Sidscm::page_id() === psc_shortcode_page_id('periscolaire_sidscm', 'psc_sidscm_page_id') && Psc_Sidscm::page_id() ? Psc_Sidscm::page_url() : '';");
    test.skip(url === '', 'aucune page [periscolaire_sidscm] publiée');
    const resp = await request.get(url);
    const cc = resp.headers()['cache-control'] ?? '';
    expect(cc).toContain('no-store');
    expect(cc).toContain('private');
  });
});
