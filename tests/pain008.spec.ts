import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { APP_BASE as base, ENGINE as engine, CONTAINER as container } from '../helpers/env';

const wp = (args: string[]) => execFileSync(engine, ['exec', container, 'php', '/usr/local/bin/wp-cli.phar', '--allow-root', ...args], { encoding: 'utf8' });
const fixture = (mode: string) => wp(['eval-file', '/var/www/html/wp-content/plugins/periscolaire-registration/tests/integration/pain008-fixture.php', mode]);

test.describe('Export bancaire pain.008', () => {
  test.beforeAll(() => fixture('setup'));
  test.afterAll(() => fixture('cleanup'));

  test('refuse un téléchargement anonyme', async ({ request }) => {
    const response = await request.post(base + '/wp-admin/admin-post.php', { form: { action: 'psc_download_pain008', mois: '2099-11', collection_date: '2099-12-05' } });
    expect(response.status()).toBeGreaterThanOrEqual(400);
  });

  test('bouton, réglages, téléchargement privé et erreurs bloquantes', async ({ page }, testInfo) => {
    await page.goto(base + '/wp-login.php');
    await page.locator('#user_login').fill('admin');
    await page.locator('#user_pass').fill('admin');
    await page.locator('#wp-submit').click();
    await page.waitForURL('**/wp-admin/**');
    await page.goto(base + '/wp-admin/admin.php?page=psc_factures');
    const unauthorized = await page.request.post(base + '/wp-admin/admin-post.php', { form: { action: 'psc_download_pain008', mois: '2099-11', collection_date: '2099-12-05' } });
    expect(unauthorized.status()).toBe(403);
    await page.goto(base + '/wp-admin/admin.php?page=psc_settings');
    await expect(page.locator('#psc-org-iban')).toHaveValue('FR7630006000011234567890189');
    await page.locator('#psc-org-iban').fill('FR7630006000011234567890188');
    expect(await page.locator('#psc-org-iban').evaluate((el: HTMLInputElement) => el.checkValidity())).toBe(false);
    await page.goto(base + '/wp-admin/admin.php?page=psc_factures&mois=2099-11');
    await expect(page.getByRole('button', { name: 'Export fichier pain.008', exact: true })).toBeVisible();
    await page.locator('#psc-collection-date').fill('2099-12-05');
    await page.screenshot({ path: testInfo.outputPath('factures-pain008.png'), fullPage: true });
    const form = page.locator('form').filter({ has: page.locator('input[value="psc_download_pain008"]') });
    const nonce = await form.locator('input[name="_wpnonce"]').inputValue();
    const invalidDate = await page.request.post(base + '/wp-admin/admin-post.php', { form: { action: 'psc_download_pain008', mois: '2099-11', collection_date: '2026-02-30', _wpnonce: nonce } });
    // Erreur bloquante : retour à l'écran Factures, au mois exporté, avec la liste des erreurs.
    expect(invalidDate.url()).toContain('psc_msg=pain008_invalid');
    expect(invalidDate.url()).toContain('mois=2099-11');
    expect(await invalidDate.text()).toContain('Choisissez une date de prélèvement future');
    const responsePromise = page.waitForResponse(r => r.url().endsWith('/admin-post.php'));
    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Export fichier pain.008', exact: true }).click();
    const [response, download] = await Promise.all([responsePromise, downloadPromise]);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['content-type']).toContain('application/xml');
    expect(download.suggestedFilename()).toBe('prelevements-2099-11-2099-12-05-pain008.xml');
    const xml = readFileSync((await download.path())!, 'utf8');
    expect(xml).toContain('urn:iso:std:iso:20022:tech:xsd:pain.008.001.02');
    expect(xml).toContain('<CtrlSum>12.34</CtrlSum>');
    expect(xml).toContain('<DtOfSgntr>2026-01-01</DtOfSgntr>');
    expect(xml).toContain('<MndtId>PSC-PAIN008-TEST</MndtId>');
    expect(xml).toContain('<SeqTp>RCUR</SeqTp>');
    const state = wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;echo $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM ".psc_table("invoices")." WHERE parent_id=%d AND sent_at IS NOT NULL",$b["parent_id"]));']);
    expect(state.trim()).toBe('0');
    // CPT-05 : l'export date la transmission des factures prélevées.
    const exported = wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;echo $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM ".psc_table("invoices")." WHERE parent_id=%d AND mois=%s AND sepa_exported_at IS NOT NULL",$b["parent_id"],"2099-11"));']);
    expect(exported.trim()).toBe('1');
    await page.goto(base + '/wp-admin/admin.php?page=psc_factures&mois=2099-11');
    await expect(page.locator('tr:has-text("TestExport")')).toContainText('Transmis à la banque le');
    wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;$wpdb->update(psc_table("parents"),array("sepa_reglement_accepted_at"=>null),array("id"=>$b["parent_id"]));']);
    const rejected = await page.request.post(base + '/wp-admin/admin-post.php', { form: { action: 'psc_download_pain008', mois: '2099-11', collection_date: '2099-12-05', _wpnonce: nonce } });
    expect(rejected.url()).toContain('psc_msg=pain008_invalid');
    expect(await rejected.text()).toContain('date d’acceptation');

    // FAC-10 : familles en prélèvement sans ICS renseigné → avertissement.
    await expect(page.getByTestId('notice-ics-missing')).toHaveCount(0);
    const ics = wp(['eval', 'echo get_option("psc_billing_org_ics", "");']).trim();
    wp(['eval', 'update_option("psc_billing_org_ics", "");']);
    try {
      await page.goto(base + '/wp-admin/admin.php?page=psc_factures&mois=2099-11');
      await expect(page.getByTestId('notice-ics-missing')).toContainText('identifiant créancier SEPA (ICS)');
    } finally {
      wp(['eval', `update_option("psc_billing_org_ics", ${JSON.stringify(ics)});`]);
    }
  });
  test('exports mensuels et pointage indépendant des paiements', async ({ page }) => {
    wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;$wpdb->update(psc_table("parents"),array("payment_mode"=>"autre"),array("id"=>$b["parent_id"]));$wpdb->insert(psc_table("invoices"),array("parent_id"=>$b["parent_id"],"mois"=>"2099-10","total"=>"25.00","created_at"=>current_time("mysql")));']);
    await page.goto(base + '/wp-login.php');
    await page.locator('#user_login').fill('admin');
    await page.locator('#user_pass').fill('admin');
    await page.locator('#wp-submit').click();
    await page.waitForURL('**/wp-admin/**');
    await page.goto(base + '/wp-admin/admin.php?page=psc_factures&mois=2099-11');
    await expect(page.getByRole('heading', { name: 'Factures', exact: true })).toBeVisible();
    const block = page.getByRole('region', { name: 'Exports par mois' });
    await expect(block.getByRole('button', { name: 'Export prélèvements (SEPA, .csv)', exact: true })).toBeVisible();
    await expect(block.getByRole('button', { name: 'Export prélèvements (SEPA, .ods)', exact: true })).toBeVisible();
    const downloadPromise = page.waitForEvent('download');
    await block.getByRole('button', { name: 'Export général (.csv)', exact: true }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toBe('facturation-2099-11.csv');
    const csv = readFileSync((await download.path())!, 'utf8');
    expect(csv).toContain('Année;Mois;"N° facture";Nom;"Moyen de paiement";Montant');
    expect(csv).toMatch(/2099;11;99-11-\d{3,};TestExport;"chèque ou espèces";12,34/);
    const forbidden = await page.request.post(base + '/wp-admin/admin-post.php', { form: { action: 'psc_payment_received', invoice_id: '1', received: '1' } });
    expect(forbidden.status()).toBe(403);
    await page.getByRole('button', { name: 'Marquer reçu', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Marquer non reçu', exact: true })).toBeVisible();
    // FAC-03 : le pointage retient le montant reçu ; une rectification
    // ultérieure laisse un écart au lieu d'être comptée payée.
    const received = () => wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;echo $wpdb->get_var($wpdb->prepare("SELECT payment_received_amount FROM ".psc_table("invoices")." WHERE parent_id=%d AND mois=%s",$b["parent_id"],"2099-11"));']).trim();
    expect(received()).toBe('12.34');
    wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;$wpdb->update(psc_table("invoices"),array("total"=>"20.00","version"=>2),array("parent_id"=>$b["parent_id"],"mois"=>"2099-11"));']);
    try {
      await page.reload();
      const row = page.locator('tr:has-text("TestExport")');
      await expect(row.locator('[data-testid^="facture-ecart-"]')).toHaveText('12,34 € reçus avant rectification : reste dû 7,66 €.');
      await row.getByRole('button', { name: 'Marquer le nouveau total reçu', exact: true }).click();
      await expect(page.locator('tr:has-text("TestExport") [data-testid^="facture-ecart-"]')).toHaveCount(0);
      expect(received()).toBe('20.00');
    } finally {
      wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;$wpdb->update(psc_table("invoices"),array("total"=>"12.34","version"=>1,"payment_received_amount"=>"12.34"),array("parent_id"=>$b["parent_id"],"mois"=>"2099-11"));']);
    }
    await page.reload();
    await page.locator('#psc-export-month').selectOption('2099-10');
    await expect(page.getByRole('button', { name: 'Marquer reçu', exact: true })).toBeVisible();
    await page.locator('#psc-export-month').selectOption('2099-11');
    await page.getByRole('button', { name: 'Marquer non reçu', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Marquer reçu', exact: true })).toBeVisible();
  });

  test('comptes familles : soldes, paiements et exclusion des mois futurs', async ({ page }) => {
    wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;foreach(array("2026-08"=>"10.25","2026-09"=>"20.50") as $m=>$v){$wpdb->insert(psc_table("invoices"),array("parent_id"=>$b["parent_id"],"mois"=>$m,"total"=>$v,"created_at"=>current_time("mysql"),"payment_received_at"=>$m==="2026-08"?current_time("mysql"):null));}$a=Psc_Invoices::family_accounts("2026-09")[$b["parent_id"]];if($a["paid"]!==1025||$a["due"]!==2050||count($a["invoices"])!==2)throw new Exception("Soldes incorrects");']);
    await page.goto(base + '/wp-login.php');
    await page.locator('#user_login').fill('admin');
    await page.locator('#user_pass').fill('admin');
    await page.locator('#wp-submit').click();
    await page.waitForURL('**/wp-admin/**');
    await page.goto(base + '/wp-admin/admin.php?page=psc_comptes_familles');
    await expect(page.getByRole('heading', { name: 'État des comptes', exact: true })).toBeVisible();
    const row = page.getByRole('row').filter({ hasText: 'TestExport' });
    await expect(row).toContainText('1 payée(s), 1 non payée(s)');
    await expect(row.locator('td').last()).toHaveText('20,50 €');
    await row.locator('summary').click();
    await expect(row).toContainText('Non payée');
    await expect(row).not.toContainText('2099');

    // FAC-07 : envoyées en chèque, les factures gardent ce mode quand la
    // famille passe au prélèvement — ses impayés ne sont pas effacés.
    wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;$t=psc_table("invoices");$wpdb->query($wpdb->prepare("UPDATE $t SET payment_mode=%s, sent_at=%s WHERE parent_id=%d AND mois IN (%s,%s)","autre",current_time("mysql"),$b["parent_id"],"2026-08","2026-09"));$wpdb->update(psc_table("parents"),array("payment_mode"=>"prelevement"),array("id"=>$b["parent_id"]));$a=Psc_Invoices::family_accounts("2026-09")[$b["parent_id"]];if($a["due"]!==2050||$a["paid"]!==1025)throw new Exception("Historique réécrit par le changement de mode");']);
    // CPT-05 : une facture en prélèvement n'est payée qu'une fois exportée.
    wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;$wpdb->insert(psc_table("invoices"),array("parent_id"=>$b["parent_id"],"mois"=>"2026-07","total"=>"5.00","payment_mode"=>"prelevement","sent_at"=>current_time("mysql"),"created_at"=>current_time("mysql")));$a=Psc_Invoices::family_accounts("2026-09")[$b["parent_id"]];if($a["due"]!==2550)throw new Exception("Prélèvement non exporté compté payé");']);
    await page.reload();
    await expect(row).toContainText('1 payée(s), 2 non payée(s)');
    await row.locator('summary').click();
    await expect(row).toContainText('prélèvement pas encore transmis à la banque');
    wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;$wpdb->update(psc_table("invoices"),array("sepa_exported_at"=>"2026-08-05 09:00:00"),array("parent_id"=>$b["parent_id"],"mois"=>"2026-07"));']);
    // FAC-03 : la facture d'août, pointée à 10,25 €, est rectifiée à 15,25 €.
    wp(['eval', '$b=get_option("psc_test_pain008_backup");global $wpdb;$wpdb->update(psc_table("invoices"),array("total"=>"15.25","version"=>2,"payment_received_amount"=>"10.25"),array("parent_id"=>$b["parent_id"],"mois"=>"2026-08"));$a=Psc_Invoices::family_accounts("2026-09")[$b["parent_id"]];if($a["paid"]!==1525||$a["due"]!==2550)throw new Exception("Écart de rectification mal compté");']);
    await page.reload();
    await row.locator('summary').click();
    await expect(row).toContainText('prélèvement transmis à la banque le 05/08/2026');
    await expect(row).toContainText('10,25 € reçus le');
    await expect(row).toContainText('écart après rectification : 5,00 € restent dus');
    await expect(row.locator('td').last()).toHaveText('25,50 €');
    const axe = await new AxeBuilder({ page }).include('#wpbody-content .wrap').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);
  });

});
