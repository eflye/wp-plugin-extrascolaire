/**
 * P3-01 — contrats d'une journée : l'annulation de la cantine d'une classe
 * suit la même lecture que la facturation. Un enfant au forfait journée
 * est concerné comme les autres : sa cantine est retirée, ses garderies
 * restent. Contrôle des droits : sans session d'administration, l'action
 * est refusée et rien ne change.
 *
 * Les autres canaux (commande fournisseur, avis de fermeture, facture) sont
 * confrontés à la table de décision par bin/verify-channel-contracts.php.
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { APP_BASE } from '../helpers/env';
import { wp, runSeed } from '../helpers/wp-cli';


type Famille = { parent_id: number; child_id: number };
type Seed = { date: string; forfait: Famille; cantine: Famille; sansrepas: Famille };


function seed(purge = false): Seed {
  return runSeed<Seed>('seed-channel-contracts', ...(purge ? ['--purge'] : []));
}

/** Carte résolue d'un enfant ce jour-là, pour les codes demandés. */
function declared(childId: number, date: string): Record<string, boolean> {
  const out = wp('eval', `Psc_Planning::flush_cache(); $m = Psc_Planning::declared_map(array(${childId}), array('${date}')); $d = $m[${childId}]['${date}'] ?? array(); echo wp_json_encode(array('FORF' => !empty($d['FORF']), 'GM' => !empty($d['GM']), 'CANT' => !empty($d['CANT']), 'GS' => !empty($d['GS'])));`);
  return JSON.parse(out.trim().split('\n').pop()!);
}

async function loginAsAdmin(page: Page) {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**');
}

test.describe.serial('Contrats d’une journée : annulation de la cantine d’une classe', () => {
  test.afterAll(() => { seed(true); });

  test('un enfant au forfait perd sa cantine et garde ses garderies', async ({ page }) => {
    const data = seed();
    expect(declared(data.forfait.child_id, data.date)).toEqual({ FORF: true, GM: true, CANT: true, GS: true });

    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_supplier_orders`);
    await page.getByTestId('cantine-date-input').fill(data.date);
    await page.getByTestId('cantine-classe-select').selectOption('CE1');
    await page.getByTestId('cantine-reason-input').fill('Sortie scolaire');
    await page.getByTestId('cantine-cancel-submit').click();

    // Confirmation : les deux enfants, le forfait signalé en toutes lettres.
    const table = page.getByTestId('cantine-pending-table');
    await expect(page.getByTestId('cantine-pending-warning')).toContainText('retirera la cantine de 2 enfant(s)');
    await expect(table.getByRole('row', { name: /Forfait Contrat/ })).toContainText('Oui : garderies conservées');
    await expect(table.getByRole('row', { name: /Cantine Contrat/ })).toContainText('Non');

    const axe = await new AxeBuilder({ page }).include('#wpbody-content').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

    await page.getByTestId('cantine-confirm-button').click();
    await expect(page.getByTestId('notice-cantine_cancelled')).toContainText('2 enfant(s) sans cantine ce jour-là');

    expect(declared(data.forfait.child_id, data.date)).toEqual({ FORF: true, GM: true, CANT: false, GS: true });
    expect(declared(data.cantine.child_id, data.date).CANT).toBe(false);
  });

  test('effectifs du calendrier : présence par créneau, forfait compris, midi sans repas précisé (ANN-13)', async ({ page }) => {
    const data = seed();
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_school_calendar_v2&view=week&week=${data.date}`);
    const pills = page.locator(`.psc-cal2-day[data-date="${data.date}"] .psc-cal2-pill`);
    // Forfait : garderies et cantine ; cantine seule ; midi sans repas.
    await expect(pills.filter({ hasText: /Matin/ })).toHaveText(/\(1\)/);
    await expect(pills.filter({ hasText: /Cantine/ })).toHaveText(/\(3, dont 1 sans repas\)/);
    await expect(pills.filter({ hasText: /Soir/ })).toHaveText(/\(1\)/);

    const axe = await new AxeBuilder({ page }).include('#wpbody-content').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);
  });

  test('effectifs du calendrier : illisibles sans session d’administration', async ({ request }) => {
    const data = seed();
    const res = await request.get(`${APP_BASE}/wp-admin/admin.php?page=psc_school_calendar_v2&view=week&week=${data.date}`, { maxRedirects: 0 });
    expect(res.status()).toBe(302);
    expect(res.headers()['location'] ?? '').toContain('wp-login.php');
  });

  test('fermeture de la garderie du soir : l’enfant au forfait annoncé à part', async ({ page }) => {
    const data = seed();
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_school_calendar_v2&month=${data.date.slice(0, 7)}`);
    await page.locator(`.psc-cal2-day[data-date="${data.date}"]`).click();
    await page.locator('.psc-cal2-menu-item', { hasText: /^Fermer Garderie Soir$/ }).click();

    // Aperçu : un enfant au forfait, aucune inscription directe (l'autre
    // enfant ne vient qu'à la cantine) — le forfait n'est pas compté deux fois.
    const body = page.locator('#psc-cal2-modal-body');
    await expect(body).toHaveText(/^1 enfant\(s\) au forfait journée \(1 famille\(s\)\) : ce jour-là, leurs prestations restantes/);

    const axe = await new AxeBuilder({ page }).include('#wpbody-content').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

    await page.locator('#psc-cal2-modal-cancel').click();
    await expect(page.locator('#psc-cal2-modal')).toBeHidden();
  });

  test('popin de fermeture du calendrier : dialogue au clavier (focus piégé, Échap, retour au jour)', async ({ page }) => {
    const data = seed();
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_school_calendar_v2&month=${data.date.slice(0, 7)}`);
    const cell = page.locator(`.psc-cal2-day[data-date="${data.date}"]`);
    const isFocused = (sel: string) => page.evaluate((s) => document.activeElement?.matches(s) ?? false, sel);

    // Le jour s'atteint par Tab et s'active par Entrée ; Échap referme le
    // menu et rend le focus au jour.
    await page.locator('body').focus();
    for (let i = 0; i < 400 && !(await cell.evaluate((el) => el === document.activeElement)); i++) {
      await page.keyboard.press('Tab');
    }
    await expect(cell).toBeFocused();
    await expect(cell).toHaveAttribute('role', 'button');
    await page.keyboard.press('Enter');
    await expect(page.locator('.psc-cal2-menu-item').first()).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(page.locator('.psc-cal2-menu')).toHaveCount(0);
    await expect(cell).toBeFocused();

    // « Fermer tout le jour » : boîte de dialogue nommée par son titre,
    // focus sur le motif.
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: /^Fermer le / });
    await expect(dialog).toBeVisible();
    await expect(dialog).toHaveAttribute('aria-modal', 'true');
    await expect(page.locator('#psc-cal2-modal-label')).toBeFocused();
    await expect(page.getByLabel('Motif (optionnel)')).toBeVisible();

    const axe = await new AxeBuilder({ page }).include('#psc-cal2-modal').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

    // Tab reste dans la popin, dans les deux sens.
    await page.keyboard.press('Tab');
    expect(await isFocused('#psc-cal2-modal-cancel')).toBe(true);
    await page.keyboard.press('Tab');
    expect(await isFocused('#psc-cal2-modal-confirm')).toBe(true);
    await page.keyboard.press('Tab');
    expect(await isFocused('#psc-cal2-modal-label')).toBe(true);
    await page.keyboard.press('Shift+Tab');
    expect(await isFocused('#psc-cal2-modal-confirm')).toBe(true);

    // Échap annule : popin et fond masqués, focus rendu au jour, rien fermé.
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(page.locator('#psc-cal2-modal-backdrop')).toBeHidden();
    await expect(cell).toBeFocused();

    // « Annuler » rend aussi le focus au jour.
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter');
    await expect(dialog).toBeVisible();
    await page.locator('#psc-cal2-modal-cancel').click();
    await expect(dialog).toBeHidden();
    await expect(cell).toBeFocused();

    await page.reload();
    await expect(cell).toHaveAttribute('data-status', 'open');
  });

  test('sans session d’administration, l’annulation est refusée', async ({ page, request }) => {
    const data = seed();
    // Formulaire rejoué hors session : le nonce et la capacité manquent.
    const res = await request.post(`${APP_BASE}/wp-admin/admin-post.php`, {
      form: { action: 'psc_cancel_class_meals', date: data.date, classe: 'CE1', reason: 'Intrusion', confirm: '1' },
      maxRedirects: 0,
    });
    expect([302, 400, 403]).toContain(res.status());
    expect(declared(data.forfait.child_id, data.date).CANT).toBe(true);

    // Une famille connectée au portail n'est pas un compte d'administration.
    const login = wp('eval', `global $wpdb; $t=bin2hex(random_bytes(32)); $wpdb->update(psc_table('parents'),array('token_hash'=>psc_hash_token($t),'token_expires'=>gmdate('Y-m-d H:i:s',time()+600)),array('id'=>${data.forfait.parent_id})); echo add_query_arg(array('psc_pid'=>${data.forfait.parent_id},'psc_token'=>$t),Psc_Mailer::form_page_url());`).trim().split('\n').pop()!;
    await page.goto(login);
    const asFamily = await page.request.post(`${APP_BASE}/wp-admin/admin-post.php`, {
      form: { action: 'psc_cancel_class_meals', date: data.date, classe: 'CE1', reason: 'Intrusion', confirm: '1' },
      maxRedirects: 0,
    });
    expect([302, 400, 403]).toContain(asFamily.status());
    expect(declared(data.forfait.child_id, data.date).CANT).toBe(true);

    // L'aperçu d'une fermeture (liste des familles concernées) n'est pas
    // lisible depuis une session famille.
    const preview = await page.request.post(`${APP_BASE}/wp-admin/admin-ajax.php`, {
      form: { action: 'psc_cal_v2_preview_close_service', date: data.date, service: 'GS', nonce: 'x' },
    });
    expect(await preview.text()).not.toContain('forf_registrations');
  });
});
