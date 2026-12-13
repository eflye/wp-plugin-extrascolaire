/**
 * Coordonnées bancaires d'une famille (IBAN) et habilitation Facturation :
 * l'IBAN est masqué et non modifiable pour l'habilitation « Familles »
 * seule, même par POST forgé ; avec « Facturation », un champ vide le
 * conserve et un nouvel IBAN est enregistré. Le passage en prélèvement
 * exige un mandat accepté par la famille (CPT-03). Écran passé au contrôle
 * axe.
 *
 * bin/verify-rgpd.php (RGPD-07) couvre la logique de suppression ; ici,
 * l'écran d'édition d'une famille et les contrôles d'habilitation servis
 * par WordPress.
 *
 * Origine : audit du 14/10/2026, lot 2 (spec scindée par domaine). Données
 * créées et supprimées par la spec (préfixe « iban-e2e »).
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';

const WP = '/usr/local/bin/wp-cli.phar';
const PASSWORD = 'Iban-E2E-2026';
const EMAIL = 'iban-e2e@example.test';
const IBAN = 'FR7630006000011234567890189';
const USERS = {
  familles: { role: 'subscriber', caps: ['psc_manage_families'] },
  complet: { role: 'subscriber', caps: ['psc_manage_families', 'psc_manage_billing'] },
};

function wpEval(php: string): string {
  return execFileSync(
    ENGINE,
    ['exec', CONTAINER, 'php', WP, 'eval', php, '--path=/var/www/html', '--allow-root'],
    { encoding: 'utf8' }
  ).trim().split('\n').pop() ?? '';
}

function login(name: string): string {
  return `psc-iban-e2e-${name}`;
}

function familyId(): number {
  return Number(wpEval(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email=%s",'${EMAIL}'));`));
}

function storedIban(): string {
  return wpEval(`global $wpdb; $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}psc_parents WHERE email=%s",'${EMAIL}')); echo psc_read_iban($r);`);
}

function storedMode(): string {
  return wpEval(`global $wpdb; echo (string) $wpdb->get_var($wpdb->prepare("SELECT payment_mode FROM {$wpdb->prefix}psc_parents WHERE email=%s",'${EMAIL}'));`);
}

function cleanup(): void {
  const logins = Object.keys(USERS).map((name) => `'${login(name)}'`).join(',');
  wpEval(`global $wpdb; require_once ABSPATH.'wp-admin/includes/user.php';
    foreach(array(${logins}) as $l){ $u=get_user_by('login',$l); if($u) wp_delete_user((int)$u->ID); }
    $wpdb->delete($wpdb->prefix.'psc_parents',array('email'=>'${EMAIL}'));
    echo 'ok';`);
}

async function loginAs(page: Page, user: string): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(PASSWORD);
  await page.locator('#wp-submit').click();
  await page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'));
}

test.describe('IBAN et habilitation Facturation (RGPD-07)', () => {
  test.beforeAll(() => {
    cleanup();
    for (const [name, { role, caps }] of Object.entries(USERS)) {
      const grants = caps.map((cap) => `$u->add_cap('${cap}');`).join('');
      wpEval(`$id=wp_insert_user(array('user_login'=>'${login(name)}','user_pass'=>'${PASSWORD}','user_email'=>'${login(name)}@example.test','role'=>'${role}'));
        $u=get_user_by('id',$id); ${grants} echo 'ok';`);
    }
    wpEval(`global $wpdb; $wpdb->insert($wpdb->prefix.'psc_parents',array('email'=>'${EMAIL}','nom'=>'IbanE2E','prenom'=>'Famille','active'=>1,
      'payment_mode'=>'prelevement','sepa_iban'=>psc_encrypt('${IBAN}'),'sepa_bic'=>'AGRIFRPP882','sepa_titulaire'=>'Titulaire Iban','created_at'=>current_time('mysql'))); echo 'ok';`);
  });

  test.afterAll(() => cleanup());

  test('« Familles » seule : IBAN masqué, données bancaires non modifiables, même par POST forgé', async ({ page }) => {
    await loginAs(page, login('familles'));
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${familyId()}`);
    await expect(page.locator('#psc-edit-sepa-iban')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText(IBAN);
    await expect(page.locator('.psc-readonly-sepa')).toContainText('FR76');
    // Le mode de paiement relève lui aussi de « Facturation » (CPT-03, FAC-07).
    await expect(page.locator('input[name="payment_mode"]')).toHaveCount(0);
    await expect(page.getByTestId('edit-parent-payment-mode-readonly')).toContainText('Prélèvement automatique (SEPA)');
    const axe = await new AxeBuilder({ page }).include('form').analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);

    // Contrôle serveur : un champ sepa_iban ou payment_mode ajouté au
    // formulaire est ignoré.
    await page.evaluate(() => {
      const form = document.querySelector('input[name="action"][value="psc_edit_parent"]')?.closest('form');
      for (const [name, value] of [['sepa_iban', 'DE89370400440532013000'], ['payment_mode', 'autre']]) {
        const input = document.createElement('input');
        input.type = 'hidden'; input.name = name; input.value = value;
        form?.appendChild(input);
      }
    });
    await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
    await page.waitForURL(/psc_msg=updated/);
    expect(storedIban()).toBe(IBAN);
    expect(storedMode()).toBe('prelevement');
  });

  test('« Facturation » : un IBAN valide hors zone SEPA est refusé (FAC-05)', async ({ page }) => {
    await loginAs(page, login('complet'));
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${familyId()}`);
    const field = page.locator('#psc-edit-sepa-iban');
    await field.fill('TN59 1000 6035 1835 9847 8831');
    expect(await field.evaluate((el: HTMLInputElement) => el.checkValidity())).toBe(false);
    // POST direct, sans le contrôle du navigateur : refus côté serveur.
    // (copie du champ sans ses écouteurs ; l'original, vidé, ne bloque plus l'envoi).
    await field.evaluate((el: HTMLInputElement) => {
      const copy = el.cloneNode() as HTMLInputElement;
      copy.value = el.value;
      el.value = '';
      el.replaceWith(copy);
    });
    await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
    await page.waitForURL(/psc_msg=bad_iban/);
    await expect(page.locator('.notice-error')).toContainText('hors zone SEPA');
    expect(storedIban()).toBe(IBAN);
  });

  test('« Familles » + « Facturation » : champ vide = IBAN conservé, nouvel IBAN enregistré', async ({ page }) => {
    await loginAs(page, login('complet'));
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${familyId()}`);
    const field = page.locator('#psc-edit-sepa-iban');
    await expect(field).toHaveValue('');
    await expect(page.locator('body')).not.toContainText(IBAN);
    await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
    await page.waitForURL(/psc_msg=updated/);
    expect(storedIban()).toBe(IBAN);

    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${familyId()}`);
    await page.locator('#psc-edit-sepa-iban').fill('FR14 2004 1010 0505 0001 3M02 606');
    await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
    await page.waitForURL(/psc_msg=updated/);
    expect(storedIban()).toBe('FR1420041010050500013M02606');
  });

  test('« Facturation » : pas de passage en prélèvement sans mandat accepté par la famille (CPT-03)', async ({ page }) => {
    const setMandate = (ref: string | null, at: string | null) => wpEval(`global $wpdb;
      $wpdb->update($wpdb->prefix.'psc_parents', array('payment_mode'=>'autre','sepa_mandate_ref'=>${ref === null ? 'null' : `'${ref}'`},'sepa_reglement_accepted_at'=>${at === null ? 'null' : `'${at}'`}), array('email'=>'${EMAIL}'));
      echo 'ok';`);
    setMandate(null, null);
    try {
      await loginAs(page, login('complet'));
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${familyId()}`);
      await expect(page.locator('#psc-edit-payment-mode-help')).toContainText('Aucun mandat SEPA accepté');

      // Erreur : IBAN présent mais ni référence de mandat ni date d'acceptation.
      await page.locator('#psc-edit-adresse').fill('3 rue refusée');
      await page.locator('input[name="payment_mode"][value="prelevement"]').check();
      await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
      await page.waitForURL(/psc_msg=no_mandate/);
      expect(page.url()).toContain(`edit=${familyId()}`);
      expect(storedMode()).toBe('autre');
      expect(wpEval(`global $wpdb; echo (string) $wpdb->get_var($wpdb->prepare("SELECT adresse FROM {$wpdb->prefix}psc_parents WHERE email=%s",'${EMAIL}'));`)).not.toBe('3 rue refusée');
      const error = page.getByTestId('edit-parent-no-mandate');
      await expect(error).toContainText('Mon profil');
      await expect(page.getByTestId('edit-parent-payment-mode')).toHaveAttribute('aria-describedby', /psc-edit-payment-mode-error/);
      await expect(page.locator('input[name="payment_mode"][value="prelevement"]')).toHaveAttribute('aria-invalid', 'true');
      const axe = await new AxeBuilder({ page }).include('form').analyze();
      expect(axe.violations).toEqual([]);

      // Nominal : mandat accepté par la famille, le passage est permis.
      setMandate('PSC-IBAN-E2E-0001', '2026-11-02 10:00:00');
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${familyId()}`);
      await expect(page.locator('#psc-edit-payment-mode-help')).toContainText('Mandat SEPA accepté par la famille le 02/11/2026');
      await page.locator('input[name="payment_mode"][value="prelevement"]').check();
      await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
      await page.waitForURL(/psc_msg=updated/);
      expect(storedMode()).toBe('prelevement');
    } finally {
      wpEval(`global $wpdb; $wpdb->update($wpdb->prefix.'psc_parents', array('payment_mode'=>'prelevement','sepa_mandate_ref'=>null,'sepa_reglement_accepted_at'=>null), array('email'=>'${EMAIL}')); echo 'ok';`);
    }
  });

  test('« Familles » seule : un passage en prélèvement forgé est ignoré (CPT-03)', async ({ page }) => {
    wpEval(`global $wpdb; $wpdb->update($wpdb->prefix.'psc_parents', array('payment_mode'=>'autre'), array('email'=>'${EMAIL}')); echo 'ok';`);
    try {
      await loginAs(page, login('familles'));
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${familyId()}`);
      await page.evaluate(() => {
        const form = document.querySelector('input[name="action"][value="psc_edit_parent"]')?.closest('form');
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'payment_mode';
        input.value = 'prelevement';
        form?.appendChild(input);
      });
      await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
      await page.waitForURL(/psc_msg=updated/);
      expect(storedMode()).toBe('autre');
    } finally {
      wpEval(`global $wpdb; $wpdb->update($wpdb->prefix.'psc_parents', array('payment_mode'=>'prelevement'), array('email'=>'${EMAIL}')); echo 'ok';`);
    }
  });
});
