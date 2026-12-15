/**
 * Commande fournisseur — e-mail de quantités (refonte).
 *
 * Un seul tableau, une ligne par jour de service, ventilation par régime
 * (Standard / Sans porc / Végétarien — les trois mutuellement exclusifs,
 * Total midi = somme des trois), Goûters détachés, ligne Total semaine.
 * Plus aucun découpage par classe : le fournisseur livre pour
 * l'établissement. Les zéros s'affichent — un zéro est une information de
 * commande, un tiret est une ambiguïté.
 *
 * Cas couverts par le jeu de données du seed :
 *   Aline    standard, signalement alimentaire seul (CANT lun+mar, GM lun
 *            hors comptage, GS lun → goûter) : toujours comptée
 *   Baptiste sans porc, « cantine sans repas » (CANT jeu, GS jeu) : rien
 *   Chloé    sans viande → Végétarien (CANT mar)
 *   Théo     allergique, « cantine sans repas » posé par la mairie → compté
 *            dans AUCUNE colonne (ni repas ni goûter)
 *
 * Le pied de mail est configurable (Modèles e-mails) : le test vérifie le
 * défaut rendu, puis la personnalisation (variables interpolées) et le
 * pied vide (aucun filet résiduel).
 */

import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { findLatestMessage } from '../helpers/mailpit';
import { APP_BASE } from '../helpers/env';
import { wp, runSeed } from '../helpers/wp-cli';

const ADMIN_BASE = `${APP_BASE}/wp-admin`;
const ADMIN_USER = 'admin';
const ADMIN_PASS = 'admin';

// Adresse dédiée à ce spec : ne pas polluer/dépendre d'une adresse
// fournisseur réelle déjà configurée.
const SUPPLIER_EMAIL = 'e2e-fournisseur@example.test';

type Jour = 'lundi' | 'mardi' | 'jeudi' | 'vendredi';

interface SeedResult {
  semaine_debut: string;
  jours: Record<Jour, string>;
  year_id: number;
  parent_id: number;
  child_ids: number[];
  expected: {
    rows: Record<Jour, { standard: number; sans_porc: number; vegetarien: number; midi: number; gouter: number }>;
    totaux: { standard: number; sans_porc: number; vegetarien: number; midi: number; gouter: number };
    total: number;
    total_standard: number;
    total_sans_porc: number;
    total_vegetarien: number;
    total_gouters: number;
  };
}

function seed(): SeedResult {
  return runSeed<SeedResult>('seed-supplier-order');
}

function wpCliEval(php: string): string {
  return wp('eval', php).trim();
}

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill(ADMIN_USER);
  await page.locator('#user_pass').fill(ADMIN_PASS);
  await page.locator('#wp-submit').click();
  await expect(page.locator('#wpadminbar')).toBeVisible();
}

/** Texte brut du HTML de l'e-mail : la ventilation se vérifie sur le texte. */
function emailText(html: string): string {
  return html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
}

// serial : les deux tests partagent la même identité de seed (adresse
// e-mail fixe du parent) — seed() purge-et-recrée à chaque appel, une
// exécution en parallèle des deux tests provoquerait une course entre la
// purge de l'un et la lecture de l'autre.
test.describe.serial('Commande fournisseur (backoffice)', () => {

  test('configuration, quantités par jour et régime, envoi et historique', async ({ page }) => {
    const data = seed();
    const { semaine_debut, expected } = data;

    await loginAsAdmin(page);

    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_supplier_orders&tab=reglages`);
    await page.locator('#psc-supplier-mail').fill(SUPPLIER_EMAIL);
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.locator('.notice-success')).toBeVisible();
    await expect(page.locator('#psc-supplier-mail')).toHaveValue(SUPPLIER_EMAIL);

    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_supplier_orders&semaine_debut=${semaine_debut}`);

    const COLS = ['standard', 'sansporc', 'vegetarien', 'midi', 'gouter'] as const;
    const KEYS = { standard: 'standard', sansporc: 'sans_porc', vegetarien: 'vegetarien', midi: 'midi', gouter: 'gouter' } as const;
    for (const [jour, row] of Object.entries(expected.rows)) {
      for (const col of COLS) {
        await expect(page.getByTestId(`supplier-cell-${jour}-${col}`)).toHaveText(String(row[KEYS[col]]));
      }
    }
    await expect(page.getByTestId('supplier-total-standard')).toHaveText(String(expected.totaux.standard));
    await expect(page.getByTestId('supplier-total-sansporc')).toHaveText(String(expected.totaux.sans_porc));
    await expect(page.getByTestId('supplier-total-vegetarien')).toHaveText(String(expected.totaux.vegetarien));
    await expect(page.getByTestId('supplier-total-midi')).toHaveText(String(expected.totaux.midi));
    await expect(page.getByTestId('supplier-total-gouter')).toHaveText(String(expected.totaux.gouter));

    await page.getByTestId('supplier-send-button').click();

    // La popin montre l'e-mail EXACT qui partira (sujet + rendu autonome),
    // rendu dans une iframe srcdoc.
    const modal = page.getByTestId('supplier-send-modal');
    await expect(modal).toBeVisible();
    await expect(page.getByTestId('supplier-modal-subject')).toContainText(`${expected.total} repas`);
    // SIN-04 : aperçu isolé de l'origine wp-admin (pas d'allow-same-origin).
    await expect(page.getByTestId('supplier-modal-iframe')).toHaveAttribute('sandbox', 'allow-scripts');
    const previewFrame = page.frameLocator('[data-testid="supplier-modal-iframe"]');
    await expect(previewFrame.locator('body')).toContainText(`Total semaine ${expected.totaux.standard} ${expected.totaux.sans_porc} ${expected.totaux.vegetarien} ${expected.totaux.midi} ${expected.totaux.gouter}`);
    await expect(previewFrame.locator('body')).toContainText('Végétarien');

    // « Retour » referme sans envoyer : aucune commande, aucun mail.
    await page.getByTestId('supplier-modal-cancel').click();
    await expect(modal).toBeHidden();
    await expect(page.getByTestId('supplier-history-table')).toBeHidden();

    // Réouverture puis confirmation : l'e-mail part.
    await page.getByTestId('supplier-send-button').click();
    await expect(modal).toBeVisible();
    await page.getByTestId('supplier-modal-confirm').click();

    await expect(page.getByTestId('notice-sent')).toBeVisible();
    await expect(page.getByTestId('notice-sent')).toContainText('Commande envoyée au fournisseur');
    // Notice de succès native de WordPress (liseré vert), pas « notice-updated » (MEN-16).
    await expect(page.getByTestId('notice-sent')).toHaveClass(/\bnotice-success\b/);

    const mail = await findLatestMessage(SUPPLIER_EMAIL, 'Commande cantine');
    expect(mail.Subject).toContain(`${expected.total} repas`);

    const text = emailText(mail.HTML);

    // Ventilation par régime, jour par jour : Standard / Sans porc /
    // Végétarien / Total midi / Goûters. Un enfant « sans viande »
    // apparaît en Végétarien, jamais en Standard ; un enfant en « cantine
    // sans repas » n'est compté dans aucune colonne.
    for (const [jour, row] of Object.entries(expected.rows)) {
      // Le libellé du mail porte le jour + la date grise (d/m) : "Lundi 27/08 1 0 0 1 1".
      const dayLabel = jour.charAt(0).toUpperCase() + jour.slice(1);
      const date = data.jours[jour as Jour].split('-').slice(1).reverse().join('/');
      const rowText = `${dayLabel} ${date} ${row.standard} ${row.sans_porc} ${row.vegetarien} ${row.midi} ${row.gouter}`;
      expect(text, `ligne du ${jour} incorrecte : "${rowText}" attendu`).toContain(rowText);
    }

    // Ligne Total semaine (somme des lignes) : le libellé tient lieu de
    // première colonne, puis les cinq totaux dans l'ordre des colonnes.
    expect(text).toContain(`Total semaine ${expected.totaux.standard} ${expected.totaux.sans_porc} ${expected.totaux.vegetarien} ${expected.totaux.midi} ${expected.totaux.gouter}`);

    // Le piège du seed (Garderie Matin le même jour que la première Cantine)
    // ne doit jamais faire gonfler un total : vérifié sur le sujet, qui porte
    // le nombre suivi de « repas ».
    expect(mail.Subject).not.toContain(`${expected.total + 1} repas`);

    // Le pied de mail configurable par défaut est rendu.
    expect(text).toContain('Service périscolaire — Montgeroult Courcelles');

    await page.reload();
    const historyRow = page.locator('[data-testid^="supplier-history-row-"]').first();
    await expect(historyRow).toBeVisible();
    await expect(historyRow.locator('[data-testid^="supplier-history-total-"]')).toHaveText(String(expected.total));
    await expect(historyRow.locator('[data-testid^="supplier-history-email-"]')).toHaveText(SUPPLIER_EMAIL);

    await historyRow.locator('summary').click();
    await expect(historyRow.locator('[data-testid^="supplier-history-subject-"]')).toContainText(`${expected.total} repas`);
    await expect(page.locator('[data-testid^="supplier-history-iframe-"]').first()).toHaveAttribute('sandbox', 'allow-scripts');
    const frame = page.frameLocator('[data-testid^="supplier-history-iframe-"]').first();
    // Le contenu archivé est le rendu autonome : ligne Total semaine
    // complète (ventilation par régime + goûters).
    await expect(frame.locator('body')).toContainText(`Total semaine ${expected.totaux.standard} ${expected.totaux.sans_porc} ${expected.totaux.vegetarien} ${expected.totaux.midi} ${expected.totaux.gouter}`);
    await expect(frame.locator('body')).toContainText('Végétarien');
  });

  test('popin « Confirmer l’envoi » : dialogue au clavier (focus piégé, Échap, retour au bouton)', async ({ page }) => {
    const data = seed();
    await loginAsAdmin(page);
    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_supplier_orders&tab=reglages`);
    await page.locator('#psc-supplier-mail').fill(SUPPLIER_EMAIL);
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.locator('.notice-success')).toBeVisible();

    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_supplier_orders&semaine_debut=${data.semaine_debut}`);
    const openBtn = page.getByTestId('supplier-send-button');
    const confirm = page.getByTestId('supplier-modal-confirm');
    const cancel = page.getByTestId('supplier-modal-cancel');

    await openBtn.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Confirmer l’envoi au fournisseur' });
    await expect(dialog).toBeVisible();
    await expect(dialog).toHaveAttribute('aria-modal', 'true');
    await expect(confirm).toBeFocused();

    // L'aperçu (iframe) est l'e-mail destiné au fournisseur, pas l'écran
    // d'administration : exclu comme dans menu-choix-fournisseur.spec.ts.
    // Le contraste de ce gabarit d'e-mail ne relève pas de la popin.
    const axe = await new AxeBuilder({ page })
      .include('#psc-sup-send-modal')
      .exclude('[data-testid="supplier-modal-iframe"]')
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
      .analyze();
    expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

    // Tab reste dans la popin : du dernier bouton au premier, et retour.
    await page.keyboard.press('Tab');
    await expect(cancel).toBeFocused();
    await page.keyboard.press('Shift+Tab');
    await expect(confirm).toBeFocused();

    // Échap referme sans envoyer et rend le focus au bouton d'envoi.
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(openBtn).toBeFocused();

    // « Retour » au clavier : même retour du focus.
    await page.keyboard.press('Enter');
    await expect(confirm).toBeFocused();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(dialog).toBeHidden();
    await expect(openBtn).toBeFocused();
    await expect(page.getByTestId('notice-sent')).toHaveCount(0);
  });

  test('pied de mail configurable : variables interpolées, vide → aucun filet résiduel', async ({ page }) => {
    const data = seed();

    await loginAsAdmin(page);

    // Sans {{site}} : l'assertion ne doit pas dépendre du titre du site,
    // qui diffère entre l'installation de CI et le poste de développement.
    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_email_templates`);
    const footerField = page.locator('#tpl_supplier_order_footer');
    await footerField.fill('Pied de test — semaine du {{semaine}} : {{gouters}} goûters, {{standard}} repas standard.');
    // Deux boutons identiques existent (un dans un bloc replié) : le dernier
    // est celui du formulaire principal, toujours visible.
    await page.getByRole('button', { name: 'Enregistrer tous les modèles' }).last().click();
    await expect(page.locator('.notice-success, .updated').first()).toBeVisible();

    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_supplier_orders&tab=reglages`);
    await page.locator('#psc-supplier-mail').fill(SUPPLIER_EMAIL);
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.locator('.notice-success')).toBeVisible();

    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_supplier_orders&semaine_debut=${data.semaine_debut}`);
    await page.getByTestId('supplier-send-button').click();
    await expect(page.getByTestId('supplier-send-modal')).toBeVisible();
    await page.getByTestId('supplier-modal-confirm').click();
    await expect(page.getByTestId('notice-sent')).toBeVisible();

    const mail = await findLatestMessage(SUPPLIER_EMAIL, 'Commande cantine');
    const text = emailText(mail.HTML);
    expect(text).toContain(`Pied de test — semaine du ${data.semaine_debut.split('-').reverse().join('/')} : ${data.expected.total_gouters} goûters, ${data.expected.total_standard} repas standard.`);
    // Toutes les variables ont été interpolées (aucun {{ }} résiduel).
    expect(text).not.toContain('{{');

    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_email_templates`);
    await page.locator('#tpl_supplier_order_footer').fill('');
    await page.getByRole('button', { name: 'Enregistrer tous les modèles' }).last().click();
    await expect(page.locator('.notice-success, .updated').first()).toBeVisible();

    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_supplier_orders&semaine_debut=${data.semaine_debut}`);
    await page.getByTestId('supplier-send-button').click();
    await expect(page.getByTestId('supplier-send-modal')).toBeVisible();
    await page.getByTestId('supplier-modal-confirm').click();
    await expect(page.getByTestId('notice-sent')).toBeVisible();

    const mail2 = await findLatestMessage(SUPPLIER_EMAIL, 'Commande cantine');
    const text2 = emailText(mail2.HTML);
    expect(text2).not.toContain('Pied de test');
    // Aucun filet orphelin : le HTML ne contient plus la bordure du pied
    // (border-top EDEAE4 suivie du padding du pied) après la table.
    const afterTable = mail2.HTML.slice(mail2.HTML.lastIndexOf('Total semaine'));
    expect(afterTable).not.toContain('border-top:1px solid #EDEAE4;padding-top:14px');

    await page.goto(`${ADMIN_BASE}/admin.php?page=psc_email_templates`);
    await page.locator('#tpl_supplier_order_footer').fill('Service périscolaire — Montgeroult Courcelles');
    await page.getByRole('button', { name: 'Enregistrer tous les modèles' }).last().click();
    await expect(page.locator('.notice-success, .updated').first()).toBeVisible();
  });
  test('tableau de bord : une commande enregistrée sans date d’envoi n’est pas « envoyée » (MEN-01)', async ({ page }) => {
    // Semaine visée par le tableau de bord ; les commandes existantes de
    // cette semaine sont mises de côté le temps du test, puis restaurées.
    const prep = JSON.parse(wpCliEval(`
      global $wpdb; $t = psc_table('supplier_orders');
      $w = psc_next_open_week(gmdate('Y-m-d', strtotime('+7 days')));
      $ids = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE semaine_debut = %s", $w)));
      foreach ($ids as $id) { $wpdb->update($t, array('semaine_debut' => '1970-01-05'), array('id' => $id)); }
      $wpdb->insert($t, array('semaine_debut' => $w, 'counts_json' => '{}', 'total_repas' => 0, 'supplier_email' => 'e2e-fournisseur@example.test', 'email_subject' => 'e2e', 'email_body' => '', 'sent_at' => null));
      echo wp_json_encode(array('week' => $w, 'saved' => $ids, 'id' => (int) $wpdb->insert_id));
    `)) as { week: string; saved: number[]; id: number };

    try {
      await loginAsAdmin(page);
      await page.goto(`${ADMIN_BASE}/admin.php?page=psc_dashboard`);
      const todo = page.locator('.psc-dash-todo', { hasText: 'Commande fournisseur' });
      await expect(todo).toContainText('enregistrée mais pas envoyée, à vérifier');
      await expect(todo).toHaveClass(/psc-dash-todo-pending/);

      wpCliEval(`global $wpdb; $wpdb->update(psc_table('supplier_orders'), array('sent_at' => current_time('mysql')), array('id' => ${prep.id}));`);
      await page.reload();
      await expect(todo).toContainText(': envoyée');
      await expect(todo).toHaveClass(/psc-dash-todo-done/);
    } finally {
      wpCliEval(`
        global $wpdb; $t = psc_table('supplier_orders');
        $wpdb->delete($t, array('id' => ${prep.id}));
        foreach (array(${prep.saved.join(',')}) as $id) { $wpdb->update($t, array('semaine_debut' => '${prep.week}'), array('id' => $id)); }
      `);
    }
  });
});
