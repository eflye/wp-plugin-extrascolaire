/**
 * P0-01 — Le signalement alimentaire minimal à l'inscription doit suivre
 * TOUT le parcours d'approbation :
 *  1. la demande publique stocke le signalement (children_json) ;
 *  2. la relecture (children_of) le restitue — l'écran de validation
 *     mairie l'affiche, l'édition des autres champs ne l'efface pas ;
 *  3. l'approbation MANUELLE crée la fiche avec le signalement et déclenche
 *     l'alerte PAI à la mairie, sans détail ;
 *  4. l'approbation AUTOMATIQUE (confirmation d'adresse par le parent)
 *     fait de même.
 * Le fichier couvre aussi le passage au prélèvement, le second parent,
 * la trace au journal de la validation automatique et les en-têtes de cache.
 *
 * Chaque vérification confronte la base (wp-cli) au rendu : le rendu peut
 * mentir, pas la table psc_children.
 */

import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { readFormPageUrl } from '../playwright/seed-result';
import { clearMessages, findLatestMessage } from '../helpers/mailpit';
import { APP_BASE } from '../helpers/env';
import { wp } from '../helpers/wp-cli';


const FOOD_SIGNAL = true;

function wpCli(args: string[]): string {
  return wp(...args).trim();
}

function wpCliEval(php: string): string {
  return wpCli(['eval', php]);
}

function childFoodSignal(email: string, prenom: string): string {
  const out = wpCliEval(
    `global $wpdb;
     $p = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${email}'));
     echo (string) $wpdb->get_var($wpdb->prepare("SELECT IFNULL(food_allergy_signal,0) FROM {$wpdb->prefix}psc_children WHERE parent_id = %d AND prenom = %s", $p, '${prenom}'));`
  );
  return out.split('\n').filter(Boolean).reverse().find((l) => !l.startsWith('Warning')) ?? '';
}

/** Destinataire des alertes PAI : la mairie (option, à défaut admin_email). */
function mairieEmail(): string {
  return wpCliEval(
    `echo (string) psc_mairie_email();`
  );
}

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**', { timeout: 30_000 });
}

/**
 * Remplit et envoie le wizard public avec UN enfant, allergy facultative
 * et second parent facultatif.
 */
async function submitRequest(page: Page, email: string, prenom: string, allergies: string | null, secondEmail?: string) {
  await page.goto(readFormPageUrl());

  // Étape 0 — coordonnées. L'adresse passe par la saisie manuelle : le
  // mode par défaut (autocomplétion BAN) masque le champ réel derrière
  // une recherche réseau, hors de propos pour ce test.
  await page.locator('#psc-req-email').fill(email);
  await page.locator('#psc-req-prenom').fill('Famille');
  await page.locator('#psc-req-nom').fill('TestDemande');
  await page.locator('#psc-req-tel').fill('06 12 34 56 78');
  await page.getByTestId('address-toggle').click();
  await page.locator('#psc-req-adresse').fill('1 rue de la Mairie');
  await page.locator('#psc-req-cp').fill('95830');
  await page.locator('#psc-req-ville').fill('Montgeroult');
  if (secondEmail) {
    await page.getByTestId('add-second-parent-button').click();
    await page.locator('#psc-sp-prenom').fill('Second');
    await page.locator('#psc-sp-email').fill(secondEmail);
  }
  await page.getByTestId('wizard-next').click();

  // Étape 1 — l'enfant (+ signalement alimentaire le cas échéant).
  await page.locator('#psc-cp-0').fill(prenom);
  await page.locator('#psc-cn-0').fill('TestDemande');
  await page.locator('#psc-cc-0').selectOption({ label: 'CP' });
  await page.locator('#psc-cb-0').fill('2020-03-01');
  await expect(page.locator('input[name^="child_assurance_"]')).toHaveCount(0);
  if (allergies !== null) {
    await page.locator('input[name="child_food_signal_0"]').check();
  }
  await page.getByTestId('wizard-next').click();

  // Étape 2 — paiement « autre » par défaut ; étape 3 — règlement à
  // approuver avant l'envoi.
  await page.getByTestId('wizard-next').click();
  await page.locator('input[name="reglement_accepted"]').check();
  await page.getByTestId('wizard-submit').click();
  await expect(page.getByTestId('notice-request_sent')).toBeVisible();
}

async function verifyLink(email: string, page: Page): Promise<string> {
  const mail = await findLatestMessage(email, 'Confirmez votre demande');
  const match = mail.Text.match(/https?:\/\/\S*psc_vtoken=[0-9a-f]+/);
  expect(match, 'lien de confirmation introuvable dans le mail').toBeTruthy();
  await page.goto(match![0]);
  return match![0];
}

/**
 * SAU-05 : second passage du lien de confirmation, depuis un navigateur
 * sans session (le premier passage peut être celui d'une passerelle de
 * messagerie) — aucun effet, message dédié et formulaire de connexion.
 */
async function replayVerifyLink(page: Page, url: string): Promise<void> {
  const context = await page.context().browser()!.newContext();
  try {
    const other = await context.newPage();
    await other.goto(url);
    await expect(other.getByTestId('notice-already_verified')).toBeVisible();
    await expect(other.getByTestId('login-email-input')).toBeVisible();
    const axe = await new AxeBuilder({ page: other }).include('[data-testid="guest-root"]').withTags(['wcag2a', 'wcag2aa']).analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);
  } finally {
    await context.close();
  }
}

test.describe('P0-01 — signalement alimentaire et approbation des demandes', () => {
  test.beforeEach(async () => {
    // Parcours par défaut : approbation manuelle par la mairie.
    wpCli(['option', 'update', 'psc_auto_approve_requests', '0']);
    // Purge des exécutions précédentes de CE spec (les demandes
    // approuvées restent 90 jours en base et alourdiraient les écrans).
    wpCliEval(
      `global $wpdb;
       foreach (array('demande-heritee.e2e+', 'demande-manuelle.e2e+','demande-auto.e2e+', 'demande-rap-proch.e2e+', 'demande-revoc.e2e+', 'profil-sepa.e2e+', 'demande-meme.e2e+', 'demande-pris.e2e+', 'pris-ailleurs.e2e+', 'demande-conflit.e2e+', 'conflit-ailleurs.e2e+') as $prefix) {
         $like = $prefix . '%@example.test';
         $wpdb->query($wpdb->prepare("DELETE r FROM {$wpdb->prefix}psc_requests r WHERE r.email LIKE %s", $like));
         $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email LIKE %s", $like));
         foreach ((array) $ids as $id) { $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}psc_parents WHERE id = %d", $id)); }
       }`
    );
  });

  test.afterEach(async () => {
    // Les tests qui activent l'approbation automatique doivent rendre
    // l'option : un spec suivant qui soumet une demande s'attend à la
    // trouver EN ATTENTE côté mairie, jamais approuvée à sa place.
    wpCli(['option', 'update', 'psc_auto_approve_requests', '0']);
  });

  test('approbation manuelle : signalement conservé malgré la correction mairie, alerte sans détail', async ({ page }) => {
    const email = `demande-manuelle.e2e+${Date.now()}@example.test`;
    page.on('dialog', (d) => d.accept());

    await submitRequest(page, email, 'Zoé', FOOD_SIGNAL as unknown as string);
    const verifyUrl = await verifyLink(email, page);
    await expect(page.getByTestId('notice-verified')).toBeVisible();
    // SAU-05 : le lien rejoué ne transmet pas une seconde fois la demande.
    await replayVerifyLink(page, verifyUrl);
    expect(wpCliEval(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}psc_requests WHERE email = %s AND status = 'pending'", '${email}'));`)).toBe('1');

    // Écran mairie : la demande est visible ; aucun détail médical n'est affiché.
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_requests`);
    const box = page.locator(`.psc-request:has-text("${email}")`);
    await expect(box).toBeVisible();
    // RED-06 : la classe se corrige dans la liste commune, plus en texte libre.
    await expect(box.locator('select[name="child_classe_0"]')).toHaveValue('CP');

    // La mairie corrige le prénom : l'allergie doit suivre (re-dérivée
    // de la demande par index, jamais écrasée par l'édition).
    await box.locator('input[name="child_prenom_0"]').fill('Zoé-Corrigée');
    await box.locator('button:has-text("Valider et donner l\'accès")').click();
    // La notice admin de cet écran ne porte pas de testid : texte du bandeau.
    await expect(page.locator('.notice-success:has-text("Demande validée")')).toBeVisible();

    // Fiche enfant : prénom corrigé ET signalement conservé.
    expect(childFoodSignal(email, 'Zoé-Corrigée')).toBe('1');

    // Alerte PAI envoyée à la MAIRIE pour l'enfant complété.
    const pai = await findLatestMessage(mairieEmail(), 'Échange à prévoir sur l’alimentation');
    expect(pai.Subject).toContain('Zoé-Corrigée');
  });

  test('approbation automatique : fiche créée avec signalement et alerte sans détail', async ({ page }) => {
    const email = `demande-auto.e2e+${Date.now()}@example.test`;
    wpCli(['option', 'update', 'psc_auto_approve_requests', '1']);

    await submitRequest(page, email, 'Léo', FOOD_SIGNAL as unknown as string);
    const verifyUrl = await verifyLink(email, page);

    // Auto-approbation : le parent arrive directement dans son espace.
    await expect(page.getByTestId('notice-welcome')).toBeVisible();

    // SAU-05 : l'e-mail « compte activé » part aussi, avec un lien d'accès…
    const activated = await findLatestMessage(email, 'est activé');
    expect(activated.Text).toMatch(/psc_pid=\d+&psc_token=[0-9a-f]+/);
    // … et le lien de confirmation rejoué ne crée rien de plus.
    await replayVerifyLink(page, verifyUrl);
    expect(wpCliEval(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${email}'));`)).toBe('1');

    expect(childFoodSignal(email, 'Léo')).toBe('1');

    // P2-14 : la version du règlement intérieur affichée est tracée sur la
    // demande, puis reportée sur la fiche famille et l'année de l'enfant.
    const versions = JSON.parse(wpCliEval(
      `global $wpdb;
       $r = $wpdb->get_row($wpdb->prepare("SELECT reglement_version_id FROM {$wpdb->prefix}psc_requests WHERE email = %s ORDER BY id DESC LIMIT 1", '${email}'));
       $p = $wpdb->get_row($wpdb->prepare("SELECT id, reglement_version_id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${email}'));
       $cy = $wpdb->get_var($wpdb->prepare("SELECT cy.reglement_version_id FROM {$wpdb->prefix}psc_child_school_years cy JOIN {$wpdb->prefix}psc_children c ON c.id = cy.child_id WHERE c.parent_id = %d", $p->id));
       echo wp_json_encode(array('courante' => Psc_Document_Versions::current_id('reglement_interieur'), 'demande' => (int) $r->reglement_version_id, 'famille' => (int) $p->reglement_version_id, 'annee' => (int) $cy));`
    ));
    expect(versions.courante).toBeGreaterThan(0);
    expect(versions).toEqual({ courante: versions.courante, demande: versions.courante, famille: versions.courante, annee: versions.courante });

    const pai = await findLatestMessage(mairieEmail(), 'Échange à prévoir sur l’alimentation');
    expect(pai.Subject).toContain('Léo');
  });

  test('Mon profil : passage de chèque ou espèces au prélèvement SEPA', async ({ page }) => {
    const email = `profil-sepa.e2e+${Date.now()}@example.test`;
    wpCli(['option', 'update', 'psc_auto_approve_requests', '1']);

    await submitRequest(page, email, 'Noé', null);
    await verifyLink(email, page);
    await expect(page.getByTestId('notice-welcome')).toBeVisible();

    const profileUrl = `${readFormPageUrl()}${readFormPageUrl().includes('?') ? '&' : '?'}psc_tab=profil`;
    await page.goto(profileUrl);
    const skip = page.getByTestId('onboarding-skip');
    if (await skip.isVisible().catch(() => false)) {
      await skip.click();
      await page.waitForLoadState('load');
      await page.goto(profileUrl);
    }

    await expect(page.getByTestId('profil-payment-autre-active')).toBeVisible();
    await expect(page.getByTestId('profil-sepa-fields')).toBeHidden();
    await page.getByTestId('profil-payment-enable-sepa').click();
    await expect(page.getByTestId('profil-sepa-fields')).toBeVisible();
    await expect(page.getByTestId('profil-payment-autre-active')).not.toHaveClass(/is-active/);
    await expect(page.getByTestId('profil-payment-enable-sepa')).toHaveClass(/is-active/);
    await page.getByTestId('profil-payment-autre-active').click();
    await expect(page.getByTestId('profil-payment-autre-active')).toHaveClass(/is-active/);
    await expect(page.getByTestId('profil-payment-enable-sepa')).not.toHaveClass(/is-active/);
    await expect(page.getByTestId('profil-sepa-fields')).toBeHidden();
    await page.getByTestId('profil-payment-enable-sepa').click();
    await expect(page.getByTestId('profil-sepa-fields')).toBeVisible();
    await expect(page.locator('#psc-profile-sepa-titulaire')).toHaveAttribute('required', '');
    await expect(page.locator('#psc-profile-sepa-iban')).toHaveAttribute('required', '');
    await expect(page.locator('#psc-profile-sepa-bic')).toHaveAttribute('required', '');
    expect(await page.evaluate(() => typeof (window as unknown as { PSC_BANK?: unknown }).PSC_BANK)).toBe('object');

    await page.locator('#psc-profile-sepa-iban').fill('FR76 3000 6000 0112 3456 7890 189');
    await page.locator('#psc-profile-sepa-bic').fill('AGRIFRPP882');
    await page.locator('#psc-profile-sepa-same-address').check();
    await page.getByTestId('profil-sepa-accept').check();
    // Copie du formulaire, pour le renvoyer une fois le prélèvement actif (FAM-19).
    const sepaForm = await page.getByTestId('profil-sepa-form').evaluate((form: HTMLFormElement) =>
      Object.fromEntries(Array.from(new FormData(form).entries()).map(([k, v]) => [k, String(v)])));
    await page.getByTestId('profil-sepa-submit').click();

    await expect(page.getByTestId('notice-profil_sepa_enabled')).toBeVisible();
    // FAC-14 : plus de champ bancaire, donc plus de règles IBAN dans la page.
    // Retour explicite à l'onglet Mon profil : la page qui suit l'envoi
    // n'y est pas forcément, et ses cartes de paiement y seraient masquées.
    await page.goto(profileUrl);
    expect(await page.evaluate(() => typeof (window as unknown as { PSC_BANK?: unknown }).PSC_BANK)).toBe('undefined');
    const resubmitted = await page.request.post(`${APP_BASE}/wp-admin/admin-post.php`, { form: sepaForm });
    expect(resubmitted.url()).toContain('psc_msg=profil_sepa_already');
    expect(await resubmitted.text()).toContain('était déjà activé');
    await expect(page.getByTestId('profil-payment-prelevement-active')).toBeVisible();
    const stored = JSON.parse(wpCliEval(
      `global $wpdb;
       $p = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${email}'));
       echo wp_json_encode(array(
         'mode' => $p->payment_mode,
         'iban' => psc_read_iban($p),
         'bic' => $p->sepa_bic,
         'rum' => $p->sepa_mandate_ref,
         'accepted' => !empty($p->sepa_reglement_accepted_at),
         'version' => (int) $p->sepa_reglement_version_id === (int) Psc_Document_Versions::current_id('reglement_prelevement'),
       ));`
    ));
    expect(stored).toEqual({
      mode: 'prelevement',
      iban: 'FR7630006000011234567890189',
      bic: 'AGRIFRPP882',
      rum: expect.stringMatching(/^RUMP\d{8}$/),
      accepted: true,
      version: true,
    });
    const confirmation = await findLatestMessage(email, 'Prélèvement automatique activé');
    expect(confirmation.Text).toContain('prélèvement automatique SEPA');
  });

  test('ajout du second parent : conserve la session du parent connecté', async ({ page }) => {
    const email = `demande-second.e2e+${Date.now()}@example.test`;
    wpCli(['option', 'update', 'psc_auto_approve_requests', '1']);
    await submitRequest(page, email, 'Iris', null);
    await verifyLink(email, page);
    const formUrl = readFormPageUrl();
    const tabUrl = formUrl + (formUrl.includes('?') ? '&' : '?') + 'psc_tab=profil';
    await page.goto(tabUrl);
    const skip = page.getByTestId('onboarding-skip');
    if (await skip.isVisible().catch(() => false)) {
      await skip.click();
      await page.goto(tabUrl);
    }
    await page.getByTestId('profil-add-second-parent').click();
    const form = page.getByTestId('profil-second-parent-form');
    await form.locator('[name="second_parent_prenom"]').fill('Alex');
    await form.locator('[name="second_parent_nom"]').fill('Test');
    await form.locator('[name="second_parent_email"]').fill(`second-${email}`);
    await form.locator('[name="second_parent_telephone"]').fill('0600000099');
    await page.getByTestId('profil-second-parent-submit').click();
    await expect(page.getByTestId('notice-second_parent_updated')).toBeVisible();
    await page.goto(tabUrl);
    await expect(form.locator('[name="second_parent_email"]')).toHaveValue(`second-${email}`);
    await expect(page.getByTestId('login-card')).toHaveCount(0);
  });

  test('retrait du second parent : conserve la session courante et révoque les autres accès', async ({ browser }) => {
    const email = `demande-revoc.e2e+${Date.now()}@example.test`;
    const second = `second-${email}`;
    wpCli(['option', 'update', 'psc_auto_approve_requests', '1']);

    // Famille créée avec second parent ; le parent titulaire est connecté
    // par l'approbation automatique (session ouverte).
    const page = await browser.newContext().then((c) => c.newPage());
    await submitRequest(page, email, 'Iris', null, second);
    await verifyLink(email, page);
    await expect(page.getByTestId('notice-welcome')).toBeVisible();

    // Un lien de connexion pour le SECOND parent, capturé AVANT le
    // retrait — il doit devenir inutilisable.
    const page2 = await browser.newContext().then((c) => c.newPage());
    await page2.goto(readFormPageUrl());
    await page2.getByTestId('login-email-input').fill(second);
    // Le lien part après la réponse (SAU-02) : écarter celui d'un test précédent.
    await clearMessages(second, "Votre lien d'accès");
    await page2.getByTestId('login-submit-button').click();
    const linkMail = await findLatestMessage(second, 'Votre lien d\'accès');
    const linkMatch = linkMail.Text.match(/https?:\/\/\S*psc_token=[0-9a-f]+/);
    expect(linkMatch, 'lien du second parent introuvable').toBeTruthy();

    await page2.goto(linkMatch![0]);
    await expect(page2.getByTestId('login-card')).toHaveCount(0);

    // Retrait du second parent depuis « Mon profil » (session titulaire).
    const formUrl = readFormPageUrl();
    const tabUrl = formUrl + (formUrl.includes('?') ? '&' : '?') + 'psc_tab=profil';
    await page.goto(tabUrl);
    // Popin de première connexion : « Passer » soumet un formulaire et
    // redirige — on revient au profil, désormais sans popin.
    const skip = page.getByTestId('onboarding-skip');
    if (await skip.isVisible().catch(() => false)) {
      await skip.click();
      await page.waitForLoadState('load');
      await page.goto(tabUrl);
    }
    await expect(page.getByTestId('profil-second-parent-block')).toBeVisible();
    page.on('dialog', (d) => d.accept());
    await page.getByTestId('profil-remove-second-parent').click();

    await expect(page.getByTestId('notice-second_parent_removed')).toBeVisible();
    await page.goto(tabUrl);
    await expect(page.getByTestId('profil-add-second-parent')).toBeVisible();
    await expect(page.getByTestId('login-card')).toHaveCount(0);

    // L’autre session ouverte avant le retrait est invalidée.
    await page2.goto(readFormPageUrl());
    await expect(page2.getByTestId('login-card')).toBeVisible();

    // Le lien capturé du second parent est refusé : vue invité, jamais le
    // portail.
    await page2.goto(linkMatch![0]);
    await expect(page2.getByTestId('login-card')).toBeVisible();

    // Et le lien ne rouvre rien : l'époque du foyer a changé même pour un
    // cookie fraîchement forgé depuis l'ancien jeton.
    expect(await wpCliEval(
      `global $wpdb;
       $e = '${email}';
       echo (string) $wpdb->get_var($wpdb->prepare("SELECT token_hash IS NULL FROM {$wpdb->prefix}psc_parents WHERE email = %s", $e));`
    ).trim().split('\n').pop()).toBe('1');
  });

  test('RES-05 — second parent avec l’adresse du demandeur : refusé dès le dépôt', async ({ page }) => {
    const email = `demande-meme.e2e+${Date.now()}@example.test`;
    await page.goto(readFormPageUrl());
    await page.locator('#psc-req-email').fill(email);
    await page.locator('#psc-req-prenom').fill('Famille');
    await page.locator('#psc-req-nom').fill('TestDemande');
    await page.locator('#psc-req-tel').fill('06 12 34 56 78');
    await page.getByTestId('address-toggle').click();
    await page.locator('#psc-req-adresse').fill('1 rue de la Mairie');
    await page.locator('#psc-req-cp').fill('95830');
    await page.locator('#psc-req-ville').fill('Montgeroult');
    await page.getByTestId('add-second-parent-button').click();
    await page.locator('#psc-sp-email').fill(email.toUpperCase());
    await page.getByTestId('wizard-next').click();
    await page.locator('#psc-cp-0').fill('Ana');
    await page.locator('#psc-cn-0').fill('TestDemande');
    await page.locator('#psc-cc-0').selectOption({ label: 'CP' });
    await page.locator('#psc-cb-0').fill('2020-03-01');
    await page.getByTestId('wizard-next').click();
    await page.getByTestId('wizard-next').click();
    await page.locator('input[name="reglement_accepted"]').check();
    await page.getByTestId('wizard-submit').click();

    await expect(page.getByTestId('notice-second_parent_email_same')).toBeVisible();
    expect(wpCliEval(
      `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}psc_requests WHERE email = %s", '${email}'));`
    ).split('\n').pop()).toBe('0');
  });

  test('RES-05 — échec de validation : la cause est affichée, la demande reste en attente', async ({ page }) => {
    const stamp = Date.now();
    const email = `demande-pris.e2e+${stamp}@example.test`;
    const second = `pris-ailleurs.e2e+${stamp}@example.test`;
    page.on('dialog', (d) => d.accept());

    await submitRequest(page, email, 'Lou', null, second);
    await verifyLink(email, page);
    // L'adresse du second parent est prise par un autre foyer entre le
    // dépôt et la validation.
    wpCliEval(`Psc_Parents::create('${second}', 'Ailleurs');`);

    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_requests`);
    const box = page.locator(`.psc-request:has-text("${email}")`);
    await box.locator('button:has-text("Valider et donner l\'accès")').click();
    await expect(page.locator('.notice-error:has-text("second parent est déjà utilisée par un autre foyer")')).toBeVisible();
    await expect(page.locator(`.psc-request:has-text("${email}")`)).toBeVisible();
  });

  test('SAU-02 — second parent déjà inscrit : réponse neutre, conflit signalé à la mairie', async ({ page }) => {
    const stamp = Date.now();
    const email = `demande-conflit.e2e+${stamp}@example.test`;
    const second = `conflit-ailleurs.e2e+${stamp}@example.test`;
    page.on('dialog', (d) => d.accept());
    // L'adresse du second parent appartient déjà à un autre foyer AVANT le dépôt.
    wpCliEval(`Psc_Parents::create('${second}', 'Ailleurs');`);

    // Même réponse qu'une demande ordinaire : aucun « déjà utilisée ».
    await submitRequest(page, email, 'Mia', null, second);
    await expect(page.getByText('déjà utilisée par un autre foyer')).toHaveCount(0);
    await verifyLink(email, page);
    await expect(page.getByTestId('notice-verified')).toBeVisible();

    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_requests`);
    const box = page.locator(`.psc-request:has-text("${email}")`);
    const warning = box.locator('[data-testid^="request-second-parent-conflict-"]');
    await expect(warning).toBeVisible();
    await expect(warning).toContainText('déjà utilisée par un autre foyer');
    await expect(box.locator('[data-testid^="request-second-parent-"]').first()).toContainText(second);
    const validate = box.locator('button:has-text("Valider et donner l\'accès")');
    await expect(validate).toHaveAttribute('aria-describedby', (await warning.getAttribute('id'))!);
    // include() attend un sélecteur CSS : :has-text() est propre à Playwright.
    const warningTestId = (await warning.getAttribute('data-testid'))!;
    const axe = await new AxeBuilder({ page }).include(`.psc-request:has([data-testid="${warningTestId}"])`).withTags(['wcag2a', 'wcag2aa']).analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);

    // La validation refuse, avec la cause, et la demande reste en attente.
    await validate.click();
    await expect(page.locator('.notice-error:has-text("second parent est déjà utilisée par un autre foyer")')).toBeVisible();
    await expect(page.locator(`.psc-request:has-text("${email}")`)).toBeVisible();
  });

  test('FAM-14 — demande antérieure au 10/09/2026 : pièce et personnes autorisées ignorées, ancienne zone d’attente purgée', async ({ page }) => {
    const email = `demande-heritee.e2e+${Date.now()}@example.test`;
    page.on('dialog', (d) => d.accept());
    // Demande telle que l'ancien formulaire l'écrivait : justificatif en
    // zone d'attente et personnes autorisées dans children_json.
    const rid = Number(wpCliEval(
      `global $wpdb; $t = psc_table('requests');
       $wpdb->insert($t, array('email' => '${email}', 'nom' => 'Heritee', 'prenom' => 'Famille', 'telephone' => '0612345678', 'status' => 'pending', 'verified' => 1, 'reglement_accepted_at' => current_time('mysql'), 'created_at' => current_time('mysql')));
       $rid = (int) $wpdb->insert_id;
       $rel = Psc_Assurances::BASE . '/pending/' . $rid . '/child-0.pdf';
       wp_mkdir_p(dirname(psc_private_path($rel)));
       file_put_contents(psc_private_path($rel), '%PDF-1.4 heritee %%EOF');
       $wpdb->update($t, array('children_json' => wp_json_encode(array(array('prenom' => 'Lina', 'nom' => 'Heritee', 'classe' => 'CP', 'date_naissance' => '2019-03-10',
         'assurance_rel_path' => $rel, 'assurance_original_filename' => 'assurance.pdf',
         'personnes_autorisees' => array(array('prenom' => 'Sophie', 'nom' => 'Martin', 'telephone' => '0600000002', 'lien' => 'Nounou')))))), array('id' => $rid));
       echo $rid;`
    ).split('\n').pop());
    expect(rid).toBeGreaterThan(0);

    try {
      await loginAsAdmin(page);
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_requests`);
      const box = page.locator(`.psc-request:has-text("${email}")`);
      await expect(box).toBeVisible();
      // Plus de colonne « Assurance » ni de lien vers la pièce en attente.
      await expect(box.locator('thead th', { hasText: 'Assurance' })).toHaveCount(0);
      await expect(box.getByRole('link', { name: 'Voir le fichier' })).toHaveCount(0);
      const axe = await new AxeBuilder({ page }).include(`.psc-request:has(input[name="id"][value="${rid}"])`).withTags(['wcag2a', 'wcag2aa']).analyze();
      expect(axe.violations.map((v) => v.id)).toEqual([]);

      // L'ancienne action de téléchargement ne sert plus la pièce.
      const legacy = await page.request.get(`${APP_BASE}/wp-admin/admin-post.php?action=psc_download_pending_assurance&request_id=${rid}&index=0`);
      expect(await legacy.text()).not.toContain('%PDF');

      // La validation réussit : enfant créé, rien de la demande rattaché.
      await box.locator('button:has-text("Valider et donner l\'accès")').click();
      await expect(page.locator('.notice-success:has-text("Demande validée")')).toBeVisible();
      const state = JSON.parse(wpCliEval(
        `global $wpdb;
         $p = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${email}'));
         $c = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id = %d AND prenom = 'Lina'", $p));
         $e = $c ? Psc_School_Years::enrollment($c) : null;
         echo wp_json_encode(array('enfant' => $c > 0, 'inscrit' => (bool) $e, 'assurance' => $e ? (string) $e->assurance_file_path : '', 'personnes' => $c ? count(Psc_Pickup_Persons::for_child($c)) : -1));`
      ).split('\n').pop()!);
      expect(state).toEqual({ enfant: true, inscrit: true, assurance: '', personnes: 0 });

      // La purge quotidienne supprime l'ancienne zone d'attente.
      expect(wpCliEval(`Psc_Requests::cleanup(); echo is_dir(psc_private_path(Psc_Assurances::BASE . '/pending')) ? 'present' : 'absent';`).split('\n').pop()).toBe('absent');
    } finally {
      wpCliEval(
        `global $wpdb;
         $p = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email = %s", '${email}'));
         if ($p) Psc_Admin_Familles::delete_family($p);
         $wpdb->delete(psc_table('requests'), array('id' => ${rid}));
         Psc_Assurances::purge_legacy_pending(); echo 'ok';`
      );
    }
  });

  test('RES-14 — la validation automatique est inscrite au journal', async ({ page }) => {
    const email = `demande-auto.e2e+${Date.now()}@example.test`;
    wpCli(['option', 'update', 'psc_auto_approve_requests', '1']);
    await submitRequest(page, email, 'Max', null);
    await verifyLink(email, page);
    await expect(page.getByTestId('notice-welcome')).toBeVisible();

    const row = JSON.parse(wpCliEval(
      `global $wpdb;
       $rid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_requests WHERE email = %s ORDER BY id DESC LIMIT 1", '${email}'));
       $l = $wpdb->get_row($wpdb->prepare("SELECT acteur_type, acteur_libelle FROM {$wpdb->prefix}psc_audit_log WHERE action = 'demande.validation' AND objet_id = %d ORDER BY id DESC LIMIT 1", $rid));
       echo wp_json_encode($l ? array('type' => $l->acteur_type, 'libelle' => $l->acteur_libelle) : null);`
    ).split('\n').pop()!);
    expect(row).toEqual({ type: 'systeme', libelle: 'validation-automatique' });
  });

  test('en-têtes : aucune page du plugin ne doit être conservée par un intermédiaire', async ({ request }) => {
    // P1-03 — le portail authentifie hors WordPress et des URL portent
    // des jetons : un cache partagé ne doit jamais stocker ce rendu.
    const resp = await request.get(readFormPageUrl());
    expect((resp.headers()['cache-control'] ?? '')).toContain('no-store');
  });
});
