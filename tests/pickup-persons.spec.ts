/**
 * Personnes autorisées à récupérer un enfant — historique inviolable.
 *
 * Deux parcours indépendants, chacun avec sa propre moitié de la seed
 * dédiée (bin/seed-pickup-persons.php) — cf. son doc-block pour le détail
 * de la séparation "living" / "onboarding". Comme les autres specs à
 * seed dédiée, seed() est appelée indépendamment par chaque test
 * (purge-et-recrée à chaque fois), donc test.describe.serial.
 *
 * Couverture :
 *   1. Onboarding : une personne autorisée saisie dans le sous-répéteur
 *      de l'étape "Enfants" du wizard public, transmise via
 *      children_json, matérialisée à l'approbation de la mairie en une
 *      ligne wp_psc_pickup_persons + une entrée d'historique 'ajout'
 *      (source='parent', même si c'est le clic d'approbation de la
 *      mairie qui déclenche l'écriture).
 *   2. Fiche vivante (portail famille) : un second enfant est ajouté via
 *      le portail, puis dans "Habilitations" une personne autorisée est
 *      ajoutée via le bouton global — elle doit apparaître dans la liste
 *      des DEUX enfants — puis modifiée et retirée ligne par ligne
 *      (granularité par enfant). Chaque mouvement produit exactement une
 *      entrée d'historique par enfant ; consultation de la liste courante
 *      et de l'historique complet côté mairie, lecture seule.
 *   3. Reprise de la fratrie (FAM-07) : un enfant ajouté depuis le portail
 *      reprend les personnes autorisées de ses frères et sœurs, jamais
 *      celles d'une autre famille, sans date d'acceptation du règlement
 *      (FAM-03).
 */

import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { findLatestMessage } from '../helpers/mailpit';
import { readFormPageUrl } from '../playwright/seed-result';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';

/**
 * Page portant le formulaire, lue dans le résultat du peuplement : c'est
 * l'extension elle-même qui la résout, la même que celle de ses liens de
 * connexion. Un ?page_id= codé en dur ne valait que pour l'installation de
 * développement où ce numéro avait été relevé — sur un site fraîchement
 * installé la page en porte un autre, et le scénario ouvrait une page vide.
 */
const appPage = () => readFormPageUrl();
const ADMIN_BASE = `${APP_BASE}/wp-admin`;

const CONTAINER_WP_CLI = '/usr/local/bin/wp-cli.phar';
const CONTAINER_WP_PATH = '/var/www/html';
const CONTAINER_PLUGIN_PATH = `${CONTAINER_WP_PATH}/wp-content/plugins/periscolaire-registration`;

const ADMIN_USER = process.env.PSC_WP_ADMIN_USER ?? 'admin';
const ADMIN_PASS = process.env.PSC_WP_ADMIN_PASS ?? 'admin';

interface SeedResult {
  living_parent_email: string;
  living_parent_id: number;
  living_child_id: number;
  living_child_prenom: string;
  living_child_nom: string;
  onboarding_email: string;
}

/**
 * Exécute bin/seed-pickup-persons.php dans le conteneur via WP-CLI et
 * parse sa dernière ligne JSON — même contrat que les autres specs à
 * seed dédiée (le seed est LA source de vérité, jamais réimplémenté
 * côté Node).
 */
function seed(): SeedResult {
  const output = execFileSync(
    ENGINE,
    [
      'exec',
      CONTAINER,
      'php',
      CONTAINER_WP_CLI,
      `--require=${CONTAINER_PLUGIN_PATH}/bin/seed-pickup-persons.php`,
      'seed-pickup-persons',
      `--path=${CONTAINER_WP_PATH}`,
      '--allow-root',
    ],
    { encoding: 'utf8' }
  );

  const jsonLine = output
    .split('\n')
    .map((l) => l.trim())
    .filter(Boolean)
    .reverse()
    .find((l) => l.startsWith('{') && l.endsWith('}'));

  if (!jsonLine) {
    throw new Error(`seed-pickup-persons : aucune ligne JSON dans la sortie WP-CLI.\n--- sortie ---\n${output}`);
  }
  return JSON.parse(jsonLine) as SeedResult;
}

/** Requête WP-CLI eval en lecture seule, pour vérifier un invariant côté base. */
function wpCliEval(php: string): string {
  return execFileSync(
    ENGINE,
    ['exec', CONTAINER, 'php', CONTAINER_WP_CLI, 'eval', php, `--path=${CONTAINER_WP_PATH}`, '--allow-root'],
    { encoding: 'utf8' }
  ).trim();
}

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill(ADMIN_USER);
  await page.locator('#user_pass').fill(ADMIN_PASS);
  await page.locator('#wp-submit').click();
  await expect(page.locator('#wpadminbar')).toBeVisible();
}

/** Connexion famille sans mot de passe — même séquence que les autres specs. */
async function loginAsFamily(page: Page, email: string, parentId: number): Promise<void> {
  await page.goto(appPage());
  await page.getByTestId('login-email-input').fill(email);

  const anyNotice = page.locator('[data-testid^="notice-"]');
  await Promise.all([
    anyNotice.waitFor({ state: 'visible', timeout: 5_000 }),
    page.getByTestId('login-submit-button').click(),
  ]);
  await expect(page.getByTestId('notice-link_sent')).toBeVisible();

  const loginMail = await findLatestMessage(email, "Votre lien d'accès aux inscriptions périscolaires");
  const loginLinkMatch = loginMail.Text.match(/https?:\/\/\S*psc_pid=\d+&psc_token=[0-9a-f]+/);
  expect(loginLinkMatch, `lien de connexion introuvable :\n${loginMail.Text}`).toBeTruthy();
  const loginLink = loginLinkMatch![0];
  expect(loginLink).toContain(`psc_pid=${parentId}&`);

  await page.goto(loginLink);
  await expect(page.getByTestId('account-bar')).toBeVisible();
}

test.describe.serial('Personnes autorisées à récupérer un enfant', () => {

test('onboarding — les habilitations se renseignent après inscription', async ({ page }) => {
  const data = seed();

  /* ---------------- BAN mockée : la CI ne touche jamais le réseau externe ---------------- */
  const BAN_FIXTURE = {
    features: [
      {
        properties: {
          label: '1 rue de Test 95000 Testville',
          name: '1 rue de Test',
          postcode: '95000',
          city: 'Testville',
        },
      },
    ],
  };
  // Interception AVANT le premier goto : aucune requête sortante réelle.
  // Le glob finit en ** pour couvrir la chaîne de requête (search?q=…),
  // qu'un * final ne traverse pas.
  await page.route('**/data.geopf.fr/geocodage/search**', (route) =>
    route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(BAN_FIXTURE) })
  );

  /* ---------------- Wizard public : Coordonnées ---------------- */
  await page.goto(appPage());
  await page.locator('#psc-req-email').fill(data.onboarding_email);
  await page.locator('#psc-req-prenom').fill('Onboarding');
  await page.locator('#psc-req-nom').fill('E2E');
  await page.locator('#psc-req-tel').fill('06000');
  // Négatif : téléphone invalide (pattern natif) — l'étape 0 reste
  // active, le wizard ne passe pas à la suite.
  await page.getByTestId('wizard-next').click();
  await expect(page.getByTestId('wizard-step-0')).toHaveClass(/is-active/);
  await page.locator('#psc-req-tel').fill('0600000001');

  // Adresse via autocomplétion BAN (mockée ci-dessus) : le trio
  // adresse / code postal / ville est rempli par la sélection, pas à la
  // main — les inputs restent en type=hidden, la valeur est lisible.
  await page.getByTestId('address-search').fill('1 rue de');
  await page.getByTestId('address-option').first().click();
  await expect(page.locator('#psc-req-adresse')).toHaveValue('1 rue de Test');
  await expect(page.locator('#psc-req-cp')).toHaveValue('95000');
  await expect(page.locator('#psc-req-ville')).toHaveValue('Testville');
  await page.getByTestId('wizard-next').click();

  /* ---------------- Enfants : un enfant + une personne autorisée ---------------- */
  await page.locator('#psc-cp-0').fill('Timéo');
  await page.locator('#psc-cn-0').fill('Onboarding');
  await page.locator('#psc-cc-0').selectOption('CP');
  await page.locator('#psc-cb-0').fill('2019-03-10');
  await expect(page.locator('input[name^="child_assurance_"]')).toHaveCount(0);

  await expect(page.getByTestId('add-pickup-person-0')).toHaveCount(0);

  await page.getByTestId('wizard-next').click();

  /* ---------------- Paiement (chèque/espèces par défaut) ---------------- */
  await page.getByTestId('wizard-next').click();

  /* ---------------- Règlement + envoi ---------------- */
  await page.locator('input[name="reglement_accepted"]').check();
  await page.getByTestId('wizard-submit').click();
  await expect(page.getByTestId('notice-request_sent')).toBeVisible();

  /* ---------------- Confirmation d'adresse (lien reçu par e-mail) ---------------- */
  const verifyMail = await findLatestMessage(data.onboarding_email, 'Confirmez votre demande');
  const verifyLinkMatch = verifyMail.Text.match(/https?:\/\/\S*psc_req=\d+&psc_vtoken=[0-9a-f]+/);
  expect(verifyLinkMatch, `lien de vérification introuvable dans l'e-mail :\n${verifyMail.Text}`).toBeTruthy();
  await page.goto(verifyLinkMatch![0]);

  /* ---------------- La mairie approuve la demande ---------------- */
  await loginAsAdmin(page);
  await page.goto(`${ADMIN_BASE}/admin.php?page=psc_requests`);
  const requestBox = page.locator('.psc-request', { hasText: data.onboarding_email });
  await expect(requestBox).toBeVisible();

  page.once('dialog', (dialog) => dialog.accept());
  await requestBox.locator('.psc-approve-form button.button-primary').click();
  await expect(page.locator('.notice-success')).toContainText('validée');

  /* ---------------- Vérification base ---------------- */
  const childId = wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT c.id FROM {$wpdb->prefix}psc_children c
       JOIN {$wpdb->prefix}psc_parents p ON p.id = c.parent_id
       WHERE p.email = %s", '${data.onboarding_email}'
    ));`
  );
  expect(Number(childId), 'enfant créé à l\'approbation').toBeGreaterThan(0);

  const currentCount = wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_pickup_persons WHERE child_id = %d AND statut = 'active'", ${childId}
    ));`
  );
  expect(currentCount).toBe('0');
});

test('fiche vivante — ajout pour toute la fratrie, modification, retrait, puis consultation mairie', async ({ page }) => {
  const data = seed();

  await loginAsFamily(page, data.living_parent_email, data.living_parent_id);

  /* ---------------- Un second enfant d'abord : l'ajout d'une personne doit couvrir toute la fratrie ---------------- */
  await page.goto(`${APP_BASE}/?psc_tab=enfants`);
  await page.locator('input[name="new_prenom"]').fill('Jules');
  await page.locator('input[name="new_nom"]').fill(data.living_child_nom);
  await page.locator('select[name="new_classe"]').selectOption('CP');
  // FAM-05 : classe et date de naissance obligatoires, comme à l'inscription.
  await page.locator('input[name="new_naissance"]').fill('2019-03-01');
  await page.locator('input[name="new_assurance_file"]').setInputFiles({
    name: 'assurance-jules.pdf',
    mimeType: 'application/pdf',
    // PDF minimal mais complet : le contenu des justificatifs est contrôlé.
    buffer: Buffer.from('%PDF-1.4\n% e2e pickup-persons second child\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n'),
  });
  await page.locator('.psc-add-child-form').getByRole('button', { name: 'Ajouter' }).click();
  await expect(page.getByTestId('notice-child_added')).toBeVisible();

  const secondChildId = Number(
    wpCliEval(
      `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}psc_children
         WHERE parent_id = %d AND prenom = 'Jules'", ${data.living_parent_id}
      ));`
    )
  );
  expect(secondChildId, 'second enfant créé via le portail').toBeGreaterThan(0);
  // P1-13 : l'enfant n'existe jamais sans son justificatif.
  expect(
    wpCliEval(`$e = Psc_School_Years::enrollment(${secondChildId}); echo ($e && $e->assurance_file_path && is_file(psc_private_path($e->assurance_file_path))) ? 'ok' : 'absent';`),
    'justificatif du second enfant enregistré',
  ).toBe('ok');

  /* ---------------- Habilitations : l'ajout porte sur tous les enfants ---------------- */
  await page.getByTestId('portal-nav-habilitations').click();
  await expect(page.getByTestId('habilitations-title')).toBeVisible();
  await expect(page.getByTestId('portal-section-habilitations')).toHaveClass(/is-active/);

  await page.getByTestId('pickup-add-all').click();
  await expect(page.getByTestId('pickup-modal')).toBeVisible();
  await page.locator('#psc-pickup-prenom').fill('Sophie');
  await page.locator('#psc-pickup-nom').fill('Martin');
  await page.locator('#psc-pickup-telephone').fill('0600000002');
  await page.locator('#psc-pickup-lien').fill('Nounou');
  await page.getByTestId('pickup-submit').click();
  await expect(page.getByTestId('notice-household_pickup_added')).toBeVisible();

  const tableOf = (childId: number) => page.getByTestId(`pickup-table-${childId}`);
  await expect(tableOf(data.living_child_id)).toContainText('Sophie');
  await expect(tableOf(secondChildId)).toContainText('Sophie');

  // FAM-07 : la même personne déclarée une seconde fois n'est pas dupliquée.
  await page.getByTestId('pickup-add-all').click();
  await page.locator('#psc-pickup-prenom').fill('sophie');
  await page.locator('#psc-pickup-nom').fill('Martin');
  await page.locator('#psc-pickup-telephone').fill('06 00 00 00 02');
  await page.getByTestId('pickup-submit').click();
  await expect(page.getByTestId('notice-household_pickup_exists')).toBeVisible();
  await expect(tableOf(data.living_child_id).locator('tr', { hasText: 'Sophie' })).toHaveCount(1);

  /* ---------------- Modification (granulaire : une ligne = un enfant) ---------------- */
  await tableOf(data.living_child_id)
    .locator('tr', { hasText: 'Sophie' })
    .getByRole('button', { name: 'Modifier' })
    .click();
  await expect(page.getByTestId('pickup-modal')).toBeVisible();
  await expect(page.locator('#psc-pickup-prenom')).toHaveValue('Sophie');
  await page.locator('#psc-pickup-telephone').fill('0600000003');
  await page.getByTestId('pickup-submit').click();
  await expect(page.getByTestId('notice-pickup_updated')).toBeVisible();
  await expect(tableOf(data.living_child_id)).toContainText('0600000003');
  await expect(tableOf(secondChildId)).toContainText('0600000002');

  /* ---------------- Retrait (idem : ne retire que la ligne de cet enfant) ---------------- */
  page.once('dialog', (dialog) => dialog.accept());
  await tableOf(data.living_child_id)
    .locator('tr', { hasText: 'Sophie' })
    .getByRole('button', { name: 'Retirer' })
    .click();
  await expect(page.getByTestId('notice-pickup_removed')).toBeVisible();
  // Sophie a disparu de Nina mais reste habilitée pour Jules ; le(s)
  // parent(s) du foyer restent toujours affichés (non supprimables depuis
  // cette liste) — jamais de table vide.
  await expect(tableOf(data.living_child_id)).not.toContainText('Sophie');
  await expect(tableOf(secondChildId)).toContainText('Sophie');
  await expect(tableOf(data.living_child_id)).toContainText('PickupLiving');
  await expect(tableOf(data.living_child_id)).toContainText('Parent');

  /* ---------------- Consultation mairie : liste courante + historique (Nina) ---------------- */
  await loginAsAdmin(page);
  await page.goto(`${ADMIN_BASE}/admin.php?page=psc_pickup_persons&child_id=${data.living_child_id}`);
  await expect(page.locator('body')).not.toContainText('Aucune personne autorisée déclarée');
  await expect(page.locator('body')).toContainText('PickupLiving');

  const bodyText = await page.locator('body').innerText();
  expect(bodyText).toContain('Ajout');
  expect(bodyText).toContain('Modification');
  expect(bodyText).toContain('Retrait');
  expect(bodyText).toContain('Sophie Martin');

  /* ---------------- Vérifications base : historique par enfant ---------------- */
  // Nina : ajout foyer + modification + retrait = 3 entrées, jamais modifiées.
  const historyCount = wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_pickup_history WHERE child_id = %d", ${data.living_child_id}
    ));`
  );
  expect(historyCount).toBe('3');

  const actions = wpCliEval(
    `global $wpdb; echo implode(',', $wpdb->get_col($wpdb->prepare(
      "SELECT action FROM {$wpdb->prefix}psc_pickup_history WHERE child_id = %d ORDER BY id ASC", ${data.living_child_id}
    )));`
  );
  expect(actions).toBe('ajout,modification,retrait');

  // Jules : l'ajout foyer a créé sa propre entrée, Sophie y est toujours active.
  const julesActive = wpCliEval(
    `global $wpdb; echo $wpdb->get_var($wpdb->prepare(
      "SELECT prenom FROM {$wpdb->prefix}psc_pickup_persons
       WHERE child_id = %d AND statut = 'active'", ${secondChildId}
    ));`
  );
  expect(julesActive).toBe('Sophie');
});

test('ajout d’un enfant — reprise des personnes autorisées de la fratrie (FAM-07)', async ({ page }) => {
  const data = seed();
  const foreignEmail = 'pickup.foreign.e2e@example.test';
  // Droits : une autre famille déclare « Intrus » pour son propre enfant ;
  // la reprise ne doit jamais puiser hors du foyer connecté.
  const purgeForeign = () => wpCliEval(
    `global $wpdb; $p = Psc_Parents::get_by_email('${foreignEmail}'); if ($p) {
       $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id = %d", $p->id));
       foreach ($ids as $id) {
         $wpdb->delete($wpdb->prefix . 'psc_pickup_history', array('child_id' => $id));
         $wpdb->delete($wpdb->prefix . 'psc_pickup_persons', array('child_id' => $id));
         $wpdb->delete($wpdb->prefix . 'psc_child_school_years', array('child_id' => $id));
         $wpdb->delete($wpdb->prefix . 'psc_children', array('id' => $id));
       }
       $wpdb->delete($wpdb->prefix . 'psc_parents', array('id' => $p->id));
     } echo 'ok';`
  );
  purgeForeign();
  wpCliEval(
    `global $wpdb; $pid = Psc_Parents::create('${foreignEmail}', 'PickupForeign');
     $wpdb->insert($wpdb->prefix . 'psc_children', array('parent_id' => $pid, 'nom' => 'PickupForeign', 'prenom' => 'Autre', 'created_at' => current_time('mysql')));
     $cid = (int) $wpdb->insert_id;
     Psc_School_Years::enroll($cid, Psc_School_Years::active_id(), 'CP');
     Psc_Pickup_Persons::add($cid, array('prenom' => 'Intrus', 'nom' => 'Externe', 'telephone' => '0600000009', 'lien' => ''), 'mairie');
     echo $cid;`
  );

  try {
    await loginAsFamily(page, data.living_parent_email, data.living_parent_id);

    // Sans personne autorisée dans la fratrie, rien n'est proposé.
    await page.goto(`${APP_BASE}/?psc_tab=enfants`);
    await expect(page.getByTestId('add-child-copy-pickups')).toHaveCount(0);

    await page.getByTestId('portal-nav-habilitations').click();
    await page.getByTestId('pickup-add-all').click();
    await page.locator('#psc-pickup-prenom').fill('Sophie');
    await page.locator('#psc-pickup-nom').fill('Martin');
    await page.locator('#psc-pickup-telephone').fill('0600000002');
    await page.locator('#psc-pickup-lien').fill('Nounou');
    await page.getByTestId('pickup-submit').click();
    await expect(page.getByTestId('notice-household_pickup_added')).toBeVisible();

    await page.goto(`${APP_BASE}/?psc_tab=enfants`);
    const copy = page.getByTestId('add-child-copy-pickups');
    await expect(copy).toBeChecked();
    await expect(page.getByRole('checkbox', { name: 'Reprendre les personnes autorisées de la fratrie' })).toBeVisible();
    await expect(page.locator('#psc-new-copy-pickups-help')).toContainText('Sophie Martin');
    await expect(page.locator('#psc-new-copy-pickups-help')).not.toContainText('Intrus');

    const axe = await new AxeBuilder({ page }).include('.psc-add-child-form').analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);

    await page.locator('input[name="new_prenom"]').fill('Léa');
    await page.locator('input[name="new_nom"]').fill(data.living_child_nom);
    await page.locator('select[name="new_classe"]').selectOption('CP');
    await page.locator('input[name="new_naissance"]').fill('2019-05-01');
    await page.locator('input[name="new_assurance_file"]').setInputFiles({
      name: 'assurance-lea.pdf',
      mimeType: 'application/pdf',
      buffer: Buffer.from('%PDF-1.4\n% e2e pickup-persons copie fratrie\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n'),
    });
    await page.locator('.psc-add-child-form').getByRole('button', { name: 'Ajouter' }).click();
    await expect(page.getByTestId('notice-child_added_with_pickups')).toBeVisible();

    const leaId = Number(wpCliEval(
      `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id = %d AND prenom = 'Léa'", ${data.living_parent_id}
      ));`
    ));
    expect(leaId).toBeGreaterThan(0);

    await page.getByTestId('portal-nav-habilitations').click();
    await expect(page.getByTestId(`pickup-table-${leaId}`)).toContainText('Sophie');
    await expect(page.getByTestId(`pickup-table-${leaId}`)).not.toContainText('Intrus');

    // Une fiche propre à Léa, avec son entrée « ajout » ; celles de Nina intactes.
    expect(wpCliEval(
      `global $wpdb; echo implode(',', $wpdb->get_col($wpdb->prepare(
        "SELECT action FROM {$wpdb->prefix}psc_pickup_history WHERE child_id = %d ORDER BY id", ${leaId}
      )));`
    )).toBe('ajout');
    expect(wpCliEval(
      `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}psc_pickup_history WHERE child_id = %d", ${data.living_child_id}
      ));`
    )).toBe('1');

    // FAM-03 : aucun règlement n'est présenté à l'ajout, aucune acceptation n'est datée.
    expect(wpCliEval(
      `$e = Psc_School_Years::enrollment(${leaId}); echo $e && $e->reglement_accepted_at === null && $e->reglement_version_id === null ? 'null' : 'daté';`
    )).toBe('null');
  } finally {
    purgeForeign();
  }
});

test('retrait — un nom contenant une entité reste du texte dans la confirmation (SIN-01)', async ({ page }) => {
  const data = seed();
  // Charge du constat : avec esc_js() dans l'attribut onclick, l'entité
  // « &#92; » décodée par le navigateur refermait la chaîne et exécutait alert(1).
  const prenom = "\\'+alert(1));//";
  const nom = "&#92;'+alert(2));//";

  await loginAsFamily(page, data.living_parent_email, data.living_parent_id);
  await page.getByTestId('portal-nav-habilitations').click();
  await page.getByTestId('pickup-add-all').click();
  await page.locator('#psc-pickup-prenom').fill(prenom);
  await page.locator('#psc-pickup-nom').fill(nom);
  await page.locator('#psc-pickup-telephone').fill('0600000004');
  await page.getByTestId('pickup-submit').click();
  await expect(page.getByTestId('notice-household_pickup_added')).toBeVisible();

  const dialogs: { type: string; message: string }[] = [];
  page.on('dialog', (dialog) => {
    dialogs.push({ type: dialog.type(), message: dialog.message() });
    void dialog.dismiss();
  });
  const row = page.getByTestId(`pickup-table-${data.living_child_id}`).locator('tr', { hasText: 'alert(1)' });
  await row.getByRole('button', { name: 'Retirer' }).click();

  await expect.poll(() => dialogs.length).toBe(1);
  expect(dialogs[0].type).toBe('confirm');
  expect(dialogs[0].message).toContain(`${prenom} ${nom}`);
  // Confirmation refusée : la personne reste habilitée, aucun autre dialogue.
  await expect(row).toHaveCount(1);
  expect(dialogs.map((d) => d.type)).toEqual(['confirm']);
});

});
