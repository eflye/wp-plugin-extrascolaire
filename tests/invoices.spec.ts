/**
 * Facturation libre (v5.5.0) — la mairie génère quand elle veut, efface
 * et régénère, pour n'importe quel mois (passé, présent, FUTUR), et
 * récupère l'export des prélèvements SEPA du mois (fichier .ods).
 *
 * Vérifications en base via WP-CLI : le rendu peut mentir, pas la table
 * psc_invoices ni les fichiers du répertoire privé.
 *
 * Terrain : une famille en prélèvement (IBAN chiffré, mandat), un enfant
 * au forfait le jeudi — les jeudis d'école du mois choisi produisent la
 * facture sans aucune saisie. Le mois est pris dans l'année active du
 * seed, quel que soit le jour où celui-ci a figé l'horloge : depuis
 * ANN-04, un jour qu'aucune année ne couvre n'est plus un jour d'école,
 * il n'est donc ni déclaré ni facturé.
 */

import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { readFileSync, unlinkSync } from 'node:fs';
import { inflateSync } from 'node:zlib';
import { readFormPageUrl } from '../playwright/seed-result';
import { clearMessages, findLatestMessage } from '../helpers/mailpit';
import { APP_BASE } from '../helpers/env';
import { wp } from '../helpers/wp-cli';


const EMAIL = 'factures.e2e@example.test';
const IBAN = 'FR7630006000011234567890189';
const FORFAIT_CENTIMES = 1170;

/**
 * Mois facturé, clé de l'année active et nombre de jeudis d'école du mois
 * (fixés par beforeAll) : le mois de l'année active qui compte le plus de
 * jeudis d'école et au moins un mardi (le scénario FAC-02 en ajoute un).
 */
let MOIS = '';
let YEAR_KEY = '';
let JEUDIS = 0;

function wpCli(args: string[]): string {
  return wp(...args).trim();
}

function wpCliEval(php: string): string {
  return wpCli(['eval', php]);
}

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**', { timeout: 30_000 });
}

async function loginAsFamily(page: Page): Promise<void> {
  await page.goto(readFormPageUrl());
  await page.getByTestId('login-email-input').fill(EMAIL);
  // Le lien part après la réponse (SAU-02) : écarter celui d'un test précédent.
  await clearMessages(EMAIL, "Votre lien d'accès");
  await page.getByTestId('login-submit-button').click();
  const mail = await findLatestMessage(EMAIL, 'Votre lien d\'accès aux inscriptions périscolaires');
  const link = mail.Text.match(/https?:\/\/\S*psc_pid=\d+&psc_token=[0-9a-f]+/);
  expect(link, 'lien de connexion famille introuvable').toBeTruthy();
  await page.goto(link![0]);
  await expect(page.getByTestId('portal-root')).toBeVisible();
}

function facturesUrl(): string {
  return `${APP_BASE}/wp-admin/admin.php?page=psc_factures&mois=${MOIS}`;
}

/** Terrain : famille prélèvement + enfant forfait le jeudi. Idempotent. */
function seedFamily(): number {
  return Number(wpCliEval(
    `global $wpdb;
     $email = '${EMAIL}';
     $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", $email));
     if (!$pid) {
       $wpdb->insert($wpdb->prefix.'psc_parents', array(
         'email' => $email, 'nom' => 'FacturesE2E', 'prenom' => 'Famille', 'active' => 1,
         'payment_mode' => 'prelevement',
         'sepa_iban' => psc_encrypt('${IBAN}'), 'sepa_bic' => 'AGRIFRPP882',
         'sepa_titulaire' => 'Famille FacturesE2E', 'sepa_mandate_ref' => 'E2E-0001',
         'created_at' => current_time('mysql'),
       ), array('%s','%s','%s','%d','%s','%s','%s','%s','%s','%s'));
       $pid = (int) $wpdb->insert_id;
     }
     $cid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id = %d AND prenom = 'Jules'", $pid));
     if (!$cid) {
       $wpdb->insert($wpdb->prefix.'psc_children', array('parent_id' => $pid, 'nom' => 'FacturesE2E', 'prenom' => 'Jules', 'created_at' => current_time('mysql')), array('%d','%s','%s','%s','%s'));
       $cid = (int) $wpdb->insert_id;
       Psc_School_Years::enroll($cid, Psc_School_Year::administrative_id(), 'CE2', 'inscrit', current_time('mysql'));
       // Rythme posé en base, sans passer par toggle_pattern() : celui-ci
       // gèle les jours déjà verrouillés, or l'horloge est figée par le seed
       // sur un jour d'école qui dépend de la date réelle d'exécution. Ancrée
       // au premier jeudi du mois, elle retirait ce jeudi de la facture.
       $wpdb->insert($wpdb->prefix.'psc_pattern', array('child_id' => $cid, 'school_year' => '${YEAR_KEY}', 'weekday' => 4, 'service_code' => 'FORF', 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')), array('%d','%s','%d','%s','%s','%s'));
       Psc_Planning::flush_cache();
     }
     echo (string) $cid;`
  ).trim().split('\n').pop() ?? '0');
}

function cleanupFamily(): void {
  wpCliEval(
    `global $wpdb;
     $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
     if ($pid) {
       foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id = %d", $pid)) as $cid) {
         Psc_Planning::delete_for_child((int) $cid);
         $wpdb->delete($wpdb->prefix.'psc_pattern', array('child_id' => (int) $cid), array('%d'));
         $wpdb->delete($wpdb->prefix.'psc_children', array('id' => (int) $cid), array('%d'));
       }
       $wpdb->delete($wpdb->prefix.'psc_parents', array('id' => $pid), array('%d'));
     }
     $wpdb->delete($wpdb->prefix.'psc_invoices', array('mois' => '${MOIS}'), array('%s'));
     foreach ($wpdb->get_col($wpdb->prepare("SELECT pdf_path FROM {$wpdb->prefix}psc_invoice_versions WHERE mois = %s AND pdf_path IS NOT NULL", '${MOIS}')) as $rel) {
       @unlink(psc_private_path($rel));
     }
     $wpdb->delete($wpdb->prefix.'psc_invoice_versions', array('mois' => '${MOIS}'), array('%s'));`
  );
}

/** Retire toutes les déclarations de l'enfant semé (rythme du jeudi). */
function clearDeclarations(): void {
  wpCliEval(
    `global $wpdb;
     $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
     foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id = %d", $pid)) as $cid) {
       $wpdb->delete($wpdb->prefix.'psc_pattern', array('child_id' => (int) $cid), array('%d'));
     }
     Psc_Planning::flush_cache();`
  );
}

/** Version, total et état d'envoi de la facture du mois, plus le nombre de versions archivées. */
function invoiceState(): { version: number; total: string; sent: boolean; archived: number } {
  return JSON.parse(wpCliEval(
    `global $wpdb;
     $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
     $inv = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}psc_invoices WHERE parent_id = %d AND mois = %s", $pid, '${MOIS}'));
     $n = $inv ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}psc_invoice_versions WHERE invoice_id = %d", $inv->id)) : 0;
     echo wp_json_encode(array('version' => $inv ? (int) $inv->version : 0, 'total' => $inv ? (string) $inv->total : '', 'sent' => $inv && !empty($inv->sent_at), 'archived' => $n));`
  ).trim().split('\n').pop() ?? '{}');
}

function setFamilyActive(active: 0 | 1): void {
  wpCliEval(`global $wpdb; $wpdb->update($wpdb->prefix.'psc_parents', array('active' => ${active}), array('email' => '${EMAIL}'));`);
}

function invoiceCount(): string {
  return wpCliEval(
    `global $wpdb;
     $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
     echo (string) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}psc_invoices WHERE parent_id = %d AND mois = %s", $pid, '${MOIS}'));`
  ).trim().split('\n').pop() ?? '0';
}

/** Décompresse les flux du PDF et rend le texte/contenu brut (ISO-8859-1). */
function pdfContent(path: string): string {
  const buf = readFileSync(path);
  const text = buf.toString();
  const parts: Buffer[] = [];
  const re = /stream\r?\n/g;
  let m: RegExpExecArray | null;
  while ((m = re.exec(text)) !== null) {
    const start = m.index + m[0].length;
    const end = buf.indexOf('endstream', start);
    if (end === -1) continue;
    try {
      parts.push(inflateSync(buf.subarray(start, end)));
    } catch {
      // flux non compressé (dictionnaires, xref…) : ignoré
    }
  }
  return Buffer.concat(parts).toString('latin1');
}

test.describe('Facturation libre + export prélèvements', () => {
  test.beforeAll(() => {
    const picked = JSON.parse(wpCliEval(
      `$y = Psc_School_Year::active();
       $best = null;
       foreach (Psc_School_Year::months($y->year_key) as $m) {
         $n = array(2 => 0, 4 => 0);
         foreach (Psc_School_Year::school_days_in_month($m['key']) as $d) {
           $w = (int) date('N', strtotime($d));
           if (isset($n[$w])) $n[$w]++;
         }
         if ($n[2] > 0 && $n[4] > 0 && (!$best || $n[4] > $best['jeudis'])) {
           $best = array('mois' => $m['key'], 'jeudis' => $n[4]);
         }
       }
       echo wp_json_encode(array('year_key' => $y->year_key, 'mois' => $best ? $best['mois'] : '', 'jeudis' => $best ? $best['jeudis'] : 0));`
    ).trim().split('\n').pop() ?? '{}') as { year_key: string; mois: string; jeudis: number };
    expect(picked.mois, 'aucun mois de l’année active avec un jeudi et un mardi d’école').toMatch(/^\d{4}-\d{2}$/);
    MOIS = picked.mois;
    YEAR_KEY = picked.year_key;
    JEUDIS = picked.jeudis;
  });

  test.beforeEach(async () => {
    cleanupFamily();
    seedFamily();
  });

  test.afterEach(async () => {
    cleanupFamily();
  });

  test('génération d\'un mois futur, régénération sans perte d\'envoi, suppression', async ({ page }) => {
    page.on('dialog', (d) => d.accept());
    const cid = seedFamily();
    // Le terrain doit être en place AVANT toute action : rythme forfait
    // du jeudi posé pour l'enfant semé.
    expect(
      wpCliEval(
        `global $wpdb; echo (string) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}psc_pattern WHERE child_id = %d AND service_code = 'FORF'", ${cid}));`
      ).trim().split('\n').pop()
    ).toBe('1');

    await loginAsAdmin(page);
    await page.goto(facturesUrl());

    // 1. Génération du mois FUTUR — notice + ligne facture.
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();
    expect(invoiceCount()).toBe('1');
    await expect(page.locator('td:has-text("FacturesE2E")')).toBeVisible();

    // 2. Décorrélation : envoi simulé en base, puis régénération — le
    // statut d'envoi est conservé (l'UI montre toujours ✔ Envoyée le).
    wpCliEval(
      `global $wpdb;
       $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
       $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}psc_invoices SET sent_at = %s WHERE parent_id = %d AND mois = %s", '2026-09-06 10:00:00', $pid, '${MOIS}'));`
    );
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();
    await expect(page.locator('span:has-text("✔")').first()).toBeVisible();
    expect(
      wpCliEval(
        `global $wpdb;
         $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
         echo (string) ($wpdb->get_var($wpdb->prepare("SELECT sent_at IS NOT NULL FROM {$wpdb->prefix}psc_invoices WHERE parent_id = %d AND mois = %s", $pid, '${MOIS}')) ?? '0');`
      ).trim().split('\n').pop()
    ).toBe('1');

    // 3. Suppression du mois, mode production : la facture envoyée est conservée.
    await page.locator('button:has-text("Supprimer les factures non envoyées du mois")').click();
    await expect(page.getByText(/facture\(s\) conservée\(s\) : une facture déjà envoyée/)).toBeVisible();
    expect(invoiceCount()).toBe('1');

    // 4. Mode debug (activé par WP-CLI) : tout le mois est supprimé.
    wpCliEval(`update_option('psc_invoice_debug_delete', 1);`);
    try {
      await page.goto(facturesUrl());
      await expect(page.getByTestId('notice-invoice-debug-delete')).toBeVisible();
      await page.locator('button:has-text("Supprimer les factures du mois (mode debug)")').click();
      await expect(page.locator('.notice-updated:has-text("Factures du mois supprimées")')).toBeVisible();
      expect(invoiceCount()).toBe('0');
      await expect(page.locator('td:has-text("FacturesE2E")')).toHaveCount(0);
    } finally {
      wpCliEval(`delete_option('psc_invoice_debug_delete');`);
    }
  });

  test('régénération : déclarations retombées à zéro (FAC-01)', async ({ page }) => {
    page.on('dialog', (d) => d.accept());
    await loginAsAdmin(page);

    // Brouillon : supprimé, la notice le dit.
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();
    expect(invoiceCount()).toBe('1');
    clearDeclarations();
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toContainText('1 facture(s) non envoyée(s) supprimée(s)');
    expect(invoiceCount()).toBe('0');

    // Facture déjà envoyée : la version reçue est archivée, une version
    // rectifiée à 0 € est à renvoyer ; rien n'est supprimé ni réécrit.
    cleanupFamily();
    seedFamily();
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();
    wpCliEval(
      `global $wpdb;
       $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
       $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}psc_invoices SET sent_at = %s WHERE parent_id = %d AND mois = %s", '2026-09-06 10:00:00', $pid, '${MOIS}'));`
    );
    const sent = invoiceState();
    expect(Number(sent.total)).toBeGreaterThan(0);
    clearDeclarations();
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation-sans-declaration')).toContainText('rectifiée à 0 €');
    expect(invoiceCount()).toBe('1');
    expect(invoiceState()).toEqual({ version: 2, total: '0.00', sent: false, archived: 1 });
    const row = page.locator('tr:has-text("FacturesE2E")');
    await expect(row).toContainText('Rectifiée — version 2');
    await expect(row).toContainText(/0,00\u00a0€/); // RED-15 : format des factures
    const axe = await new AxeBuilder({ page }).include('#wpbody-content .wrap').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);

    // Seconde régénération : la version à 0 € n'est pas rectifiée à nouveau.
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();
    await expect(page.getByTestId('notice-generation-sans-declaration')).toHaveCount(0);
    expect(invoiceState()).toEqual({ version: 2, total: '0.00', sent: false, archived: 1 });
  });


  test('famille désactivée : facturée et prélevée, jamais envoyée par e-mail (CPT-01, FAC-01)', async ({ page }) => {
    page.on('dialog', (d) => d.accept());
    setFamilyActive(0);
    await loginAsAdmin(page);
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();
    expect(invoiceCount()).toBe('1');

    // Export des prélèvements : la famille désactivée y figure.
    const inSepa = wpCliEval(
      `$rows = Psc_Invoices::sepa_rows('${MOIS}');
       echo is_wp_error($rows) ? 'erreur' : (in_array('${EMAIL}', wp_list_pluck($rows, 'email'), true) ? 'oui' : 'non');`
    ).trim().split('\n').pop();
    expect(inSepa).toBe('oui');

    const row = page.locator('tr:has-text("FacturesE2E")');
    await expect(row.getByText('Famille désactivée : pas d’envoi par e-mail')).toBeVisible();
    await expect(row.getByRole('button', { name: /Envoyer/ })).toHaveCount(0);
    await expect(page.getByTestId('factures-familles-desactivees')).toBeVisible();
    const axe = await new AxeBuilder({ page }).include('#wpbody-content .wrap').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);

    // Envoi groupé : la facture reste non envoyée. D'autres foyers actifs
    // du mois peuvent exister sur le banc : le bouton n'est cliqué que
    // s'il est proposé, et le bilan signale alors la famille écartée.
    const sendAll = page.locator('button:has-text("Envoyer toutes les factures non envoyées")');
    if (await sendAll.count()) {
      await sendAll.click();
      await expect(page.getByTestId('notice-sent-all-inactive')).toBeVisible();
    }
    expect(invoiceState().sent).toBe(false);

    // Envoi unitaire forcé : refusé côté serveur.
    const invoiceId = wpCliEval(
      `global $wpdb;
       $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
       echo (string) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_invoices WHERE parent_id = %d AND mois = %s", $pid, '${MOIS}'));`
    ).trim().split('\n').pop();
    const refused = wpCliEval(`$r = Psc_Invoices::send(${invoiceId}, 'e2e-famille-desactivee'); echo is_wp_error($r) ? $r->get_error_code() : 'envoyee';`).trim().split('\n').pop();
    expect(refused).toBe('family_inactive');
    expect(invoiceState().sent).toBe(false);
  });

  test('portail famille : facture invisible avant envoi, visible et téléchargeable après', async ({ page }) => {
    page.on('dialog', (d) => d.accept());
    await loginAsAdmin(page);
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();

    expect(wpCliEval(
      `global $wpdb;
       $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
       echo count(Psc_Invoices::get_for_parent($pid));`
    ).trim().split('\n').pop()).toBe('0');

    await loginAsFamily(page);
    await page.goto(`${readFormPageUrl()}${readFormPageUrl().includes('?') ? '&' : '?'}psc_tab=factures`);
    await expect(page.getByTestId('portal-invoices-empty')).toBeVisible();
    await expect(page.getByTestId('portal-invoices-table')).toHaveCount(0);

    await page.goto(facturesUrl());
    await page.locator('button:has-text("Envoyer toutes les factures non envoyées")').click();
    await expect(page.locator('.notice-updated:has-text("Toutes les factures ont été envoyées")')).toBeVisible();

    await page.goto(`${readFormPageUrl()}${readFormPageUrl().includes('?') ? '&' : '?'}psc_tab=factures`);
    await expect(page.getByTestId('portal-invoices-table')).toBeVisible();
    const download = page.getByRole('link', { name: 'Télécharger' });
    const href = await download.getAttribute('href');
    expect(href).toBeTruthy();

    // Même une ancienne URL signée ne donne plus accès au PDF si l'envoi
    // est retiré : l'autorisation est contrôlée à chaque téléchargement.
    wpCliEval(
      `global $wpdb;
       $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
       $wpdb->update($wpdb->prefix.'psc_invoices', array('sent_at' => null), array('parent_id' => $pid, 'mois' => '${MOIS}'), array('%s'), array('%d','%s'));`
    );
    const blocked = await page.request.get(href!);
    expect(blocked.status()).toBe(404);
  });

  test('rectification : la version reçue reste consultable par la famille et la mairie (FAC-02)', async ({ page }) => {
    page.on('dialog', (d) => d.accept());
    await loginAsAdmin(page);
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();
    await page.locator('button:has-text("Envoyer toutes les factures non envoyées")').click();
    await expect(page.locator('.notice-updated:has-text("Toutes les factures ont été envoyées")')).toBeVisible();

    // Déclarations modifiées après l'envoi : un mardi au forfait en plus.
    wpCliEval(
      `global $wpdb;
       $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${EMAIL}'));
       $cid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id = %d", $pid));
       $wpdb->insert($wpdb->prefix.'psc_pattern', array('child_id' => $cid, 'school_year' => '${YEAR_KEY}', 'weekday' => 2, 'service_code' => 'FORF', 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')), array('%d','%s','%d','%s','%s','%s'));
       Psc_Planning::flush_cache();`
    );
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();
    const row = page.locator('tr:has-text("FacturesE2E")');
    await expect(row).toContainText('Rectifiée — version 2');
    const adminLink = row.locator('a[data-testid^="facture-version-"]');
    await expect(adminLink).toHaveCount(1);
    const adminPdf = await page.request.get((await adminLink.getAttribute('href'))!);
    expect((await adminPdf.body()).subarray(0, 5).toString()).toBe('%PDF-');

    // Côté famille : la version 2 n'est pas encore envoyée, la version 1
    // reçue reste dans « Mes factures ».
    await loginAsFamily(page);
    await page.goto(`${readFormPageUrl()}${readFormPageUrl().includes('?') ? '&' : '?'}psc_tab=factures`);
    const versions = page.getByTestId('portal-invoice-versions-table');
    await expect(versions).toBeVisible();
    await expect(page.getByTestId('portal-invoices-empty')).toHaveCount(0);
    const href = await versions.getByRole('link', { name: /Télécharger/ }).getAttribute('href');
    const familyPdf = await page.request.get(href!);
    expect(familyPdf.status()).toBe(200);
    expect((await familyPdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
  });

  test('PDF : seules les prestations dues figurent, logos bornés', async ({ page }) => {
    page.on('dialog', (d) => d.accept());
    await loginAsAdmin(page);

    // 1. Sans logo : la famille n'a QUE le forfait — les autres types de
    // prestation n'apparaissent pas du tout (ni bloc, ni zéros).
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();

    const row = page.locator('tr:has-text("FacturesE2E")');
    const href = await row.locator('a:has-text("Télécharger")').getAttribute('href');
    expect(href, 'lien de téléchargement du PDF introuvable').toBeTruthy();
    const pdf = await page.request.get(href!.startsWith('http') ? href! : `${APP_BASE}${href}`);
    expect(pdf.status()).toBe(200);
    const pdfPath = `${MOIS}-facture.pdf`;
    const body = Buffer.from(await pdf.body());
    const { writeFileSync } = await import('node:fs');
    writeFileSync(pdfPath, body);

    const content = pdfContent(pdfPath);
    expect(content).toContain('Forfait');   // la prestation due
    expect(content).toContain('TOTAL');
    expect(content).not.toContain('Garderie'); // GM/GS absents du mois
    expect(content).not.toContain('Cantine');  // CANT absente du mois
    unlinkSync(pdfPath);

    // 2. Avec un logo PORTRAIT (300×1200 px) : la matrice de placement
    // du PDF doit rester dans la boîte 35×25 mm — jamais sous le bloc
    // d'adresse de la famille.
    wpCliEval(
      `$im = imagecreatetruecolor(300, 1200);
       $w = imagecolorallocate($im, 255, 255, 255);
       imagefill($im, 0, 0, $w);
       imagepng($im, '/tmp/logo-tall.png');`
    );
    const logoId = wpCli(['media', 'import', '/tmp/logo-tall.png', '--porcelain']).trim().split('\n').pop() ?? '';
    wpCli(['option', 'update', 'psc_billing_logo_left_id', logoId]);
    try {
      await page.goto(facturesUrl());
      await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
      await expect(page.getByTestId('notice-generation')).toBeVisible();

      const href2 = await page.locator('tr:has-text("FacturesE2E") a:has-text("Télécharger")').getAttribute('href');
      const pdf2 = await page.request.get(href2!.startsWith('http') ? href2! : `${APP_BASE}${href2}`);
      writeFileSync(pdfPath, Buffer.from(await pdf2.body()));
      const content2 = pdfContent(pdfPath);

      const matrices = [...content2.matchAll(/q ([\d.]+) 0 0 ([\d.]+) [-\d.]+ [-\d.]+ cm \/I\d+ Do Q/g)];
      expect(matrices.length, 'au moins une image dans le PDF').toBeGreaterThan(0);
      // Le flux PDF de FPDF est en points (1 mm = 72/25.4 pt) : la boîte
      // 35 × 25 mm devient ~99,2 × 70,9 pt.
      const pt = (mm: number) => (mm * 72) / 25.4;
      for (const [, w, h] of matrices) {
        expect(parseFloat(w), 'largeur du logo ≤ 35 mm').toBeLessThanOrEqual(pt(35) + 0.01);
        expect(parseFloat(h), 'hauteur du logo ≤ 25 mm').toBeLessThanOrEqual(pt(25) + 0.01);
      }
      unlinkSync(pdfPath);
    } finally {
      wpCli(['option', 'delete', 'psc_billing_logo_left_id']);
      wpCli(['post', 'delete', logoId, '--force']);
    }
  });

  test('PDF : le pied de prélèvement est réservé au paiement SEPA', async ({ page }) => {
    page.on('dialog', (dialog) => dialog.accept());
    const footer = 'Cette somme sera prélevée le 5 du mois suivant.';
    const previousFooter = wpCliEval(
      `echo wp_json_encode(get_option('psc_billing_footer', null));`
    ).trim().split('\n').pop() ?? 'null';

    try {
      wpCli(['option', 'update', 'psc_billing_footer', footer]);
      await loginAsAdmin(page);
      await page.goto(facturesUrl());
      await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
      await expect(page.getByTestId('notice-generation')).toBeVisible();

      const readInvoice = async (): Promise<string> => {
        const href = await page.locator('tr:has-text("FacturesE2E") a:has-text("Télécharger")').getAttribute('href');
        expect(href, 'lien de téléchargement du PDF introuvable').toBeTruthy();
        const response = await page.request.get(href!.startsWith('http') ? href! : `${APP_BASE}${href}`);
        expect(response.status()).toBe(200);
        const path = `${MOIS}-footer-facture.pdf`;
        const { writeFileSync } = await import('node:fs');
        writeFileSync(path, Buffer.from(await response.body()));
        const content = pdfContent(path);
        unlinkSync(path);
        return content;
      };

      expect(await readInvoice()).toContain('Cette somme sera pr');

      wpCliEval(
        `global $wpdb;
         $wpdb->update($wpdb->prefix.'psc_parents', array('payment_mode' => 'autre'), array('email' => '${EMAIL}'), array('%s'), array('%s'));`
      );
      await page.goto(facturesUrl());
      await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
      await expect(page.getByTestId('notice-generation')).toBeVisible();
      expect(await readInvoice()).not.toContain('Cette somme sera pr');
    } finally {
      wpCliEval(
        `global $wpdb;
         $wpdb->update($wpdb->prefix.'psc_parents', array('payment_mode' => 'prelevement'), array('email' => '${EMAIL}'), array('%s'), array('%s'));
         $previous = json_decode('${previousFooter.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}', true);
         if ($previous === null) delete_option('psc_billing_footer'); else update_option('psc_billing_footer', $previous);`
      );
    }
  });

  test('export prélèvements : .ods OpenDocument avec IBAN, mandat et montant', async ({ page }) => {
    page.on('dialog', (d) => d.accept());
    await loginAsAdmin(page);

    // Sans factures générées : notice d'abord.
    await page.goto(facturesUrl());
    await page.locator('button:has-text("Export prélèvements (SEPA, .ods)")').click();
    await expect(page.locator('.notice-warning:has-text("Générez d\'abord les factures")')).toBeVisible();

    // Génération puis export : le fichier téléchargé est un ZIP ODF.
    await page.locator('button:has-text("Générer / Regénérer les factures de")').click();
    await expect(page.getByTestId('notice-generation')).toBeVisible();

    const downloadPromise = page.waitForEvent('download');
    await page.locator('button:has-text("Export prélèvements (SEPA, .ods)")').click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toBe(`prelevements-${MOIS}.ods`);

    const path = await download.path();
    const mimetype = execFileSync('unzip', ['-p', path!, 'mimetype'], { encoding: 'utf8' });
    expect(mimetype).toBe('application/vnd.oasis.opendocument.spreadsheet');

    const content = execFileSync('unzip', ['-p', path!, 'content.xml'], { encoding: 'utf8' });
    expect(content).toContain(IBAN);          // IBAN déchiffré, en clair pour la banque
    expect(content).toContain('E2E-0001');    // référence de mandat
    expect(content).toMatch(new RegExp(`>${MOIS.slice(2, 4)}-${MOIS.slice(5, 7)}-\\d{3,}<`));  // même numéro que le PDF
    expect(content).toContain('office:value="'); // montant typé numériquement
    expect(content).toContain((JEUDIS * FORFAIT_CENTIMES / 100).toFixed(2)); // jeudis d'école du mois × 11,70 €

    // Le fichier est temporaire : téléchargé, jamais stocké côté serveur
    // (aucune trace attendue dans le répertoire privé des factures).
    const listing = wpCliEval(
      `echo (string) count(glob(psc_private_path('periscolaire/factures/${MOIS}/prelevements-*')) ?: array());`
    ).trim().split('\n').pop();
    expect(listing).toBe('0');

    unlinkSync(path!);
  });
});
