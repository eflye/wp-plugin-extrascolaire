/**
 * Entité "année scolaire" — passage d'année (backoffice) et réinscription
 * annuelle (portail famille).
 *
 * Deux parcours indépendants, chacun avec sa propre moitié de la seed
 * dédiée (bin/seed-school-year-promotion.php) : "promo" (Camille en CP,
 * Hugo en CM2) pour le passage d'année admin, "reinscription" (Léa en
 * CE1) pour la réinscription famille — cf. le doc-block du seed pour le
 * détail de cette séparation. Comme tests/supplier-order.spec.ts, seed()
 * est appelée indépendamment par chaque test (purge-et-recrée à chaque
 * fois), donc test.describe.serial pour éviter toute course entre eux.
 *
 * Couverture :
 *   1. Réinscription (famille) : l'onglet n'apparaît que pendant la
 *      fenêtre ouverte, propose la bonne année cible et la bonne classe
 *      proposée, exige le justificatif d'assurance et l'acceptation du
 *      règlement, et n'écrase jamais la classe historisée de l'année en
 *      cours.
 *   2. Passage d'année (admin) : récapitulatif avant toute écriture, avec
 *      l'état de chaque enfant dans la campagne (confirmé, retiré, sans
 *      réponse, fin de cycle), refus tant qu'un enfant sans réponse n'est
 *      pas tranché, correction manuelle d'une ligne réellement appliquée,
 *      « Sortie » et « Ne pas inscrire » sans effet sur l'année en cours,
 *      classe de l'année précédente toujours consultable après coup, et
 *      l'année cible ne devient pas automatiquement active (action
 *      distincte et explicite). Accès refusé sans session de la mairie.
 */

import AxeBuilder from '@axe-core/playwright';
import { test, expect, type Page } from '@playwright/test';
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
  year_a_id: number;
  year_a_label: string;
  year_b_id: number;
  year_b_label: string;
  promo_parent_email: string;
  promo_parent_id: number;
  camille_id: number;
  hugo_id: number;
  nina_id: number;
  tom_id: number;
  reins_parent_email: string;
  reins_parent_id: number;
  lea_id: number;
}

/**
 * Exécute bin/seed-school-year-promotion.php dans le conteneur via WP-CLI
 * et parse sa dernière ligne JSON — même contrat que
 * tests/supplier-order.spec.ts (le seed est LA source de vérité, jamais
 * réimplémenté côté Node).
 */
function seed(): SeedResult {
  const output = execFileSync(
    ENGINE,
    [
      'exec',
      CONTAINER,
      'php',
      CONTAINER_WP_CLI,
      `--require=${CONTAINER_PLUGIN_PATH}/bin/seed-school-year-promotion.php`,
      'seed-school-year-promotion',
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
    throw new Error(`seed-school-year-promotion : aucune ligne JSON dans la sortie WP-CLI.\n--- sortie ---\n${output}`);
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

/** Connexion famille sans mot de passe — même séquence que parent-connu.spec.ts. */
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
  expect(loginLinkMatch, `lien de connexion introuvable dans l'e-mail :\n${loginMail.Text}`).toBeTruthy();
  const loginLink = loginLinkMatch![0];
  expect(loginLink).toContain(`psc_pid=${parentId}&`);

  await page.goto(loginLink);
  await expect(page.getByTestId('account-bar')).toBeVisible();
}

test.describe.serial('Entité année scolaire', () => {

test('réinscription — famille confirme un enfant pour l\'année suivante', async ({ page }) => {
  const data = seed();

  await loginAsFamily(page, data.reins_parent_email, data.reins_parent_id);

  // L'onglet n'existe que pendant la fenêtre ouverte par la mairie (le
  // seed la configure toujours large autour d'aujourd'hui).
  const reinsTab = page.getByTestId('portal-nav-reinscription');
  await expect(reinsTab).toBeVisible();
  await reinsTab.click();

  const section = page.getByTestId('portal-section-reinscription');
  await expect(section.getByTestId('reinscription-intro')).toContainText(data.year_b_label);

  const childBlock = section.getByTestId(`reinscription-child-${data.lea_id}`);
  await expect(childBlock).toBeVisible();
  // CE1 (classe actuelle du seed, cf. bin/seed-school-year-promotion.php)
  // -> CE2 par la progression par défaut.
  await expect(childBlock.getByTestId(`reinscription-confirm-${data.lea_id}`)).toBeChecked();
  await expect(childBlock).toContainText('CE1');
  await expect(childBlock).toContainText('CE2');

  // Soumission sans justificatif (règlement coché pour ne pas être bloqué
  // par la validation HTML5 native de la case, et exercer réellement la
  // validation serveur du fichier) : rejetée, rien n'est écrit.
  await section.getByTestId('reinscription-reglement').check();
  await section.getByTestId('reinscription-submit').click();
  await expect(page.getByTestId('notice-reinscription_required')).toBeVisible();

  const beforeAny = wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.lea_id}, ${data.year_b_id}
    ));`
  );
  expect(beforeAny, "un justificatif/règlement manquant ne doit rien écrire").toBe('0');

  // Nouveau passage sur l'onglet (le formulaire a été rechargé par la
  // redirection ci-dessus) : cette fois avec justificatif + règlement.
  await page.getByTestId('portal-nav-reinscription').click();
  const section2 = page.getByTestId('portal-section-reinscription');
  const childBlock2 = section2.getByTestId(`reinscription-child-${data.lea_id}`);

  await childBlock2.getByTestId(`reinscription-assurance-${data.lea_id}`).setInputFiles({
    name: 'assurance-lea.pdf',
    mimeType: 'application/pdf',
    // PDF minimal mais complet : le contenu des justificatifs est contrôlé.
    buffer: Buffer.from('%PDF-1.4\n% e2e school-year-promotion spec\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n'),
  });
  // P2-14 : le règlement approuvé est affiché au-dessus de la case.
  await expect(section2.getByTestId('reinscription-reglement-texte')).toContainText('1 – Préambule');
  const axe = await new AxeBuilder({ page }).include('[data-testid="portal-section-reinscription"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);
  await section2.getByTestId('reinscription-reglement').check();
  await section2.getByTestId('reinscription-submit').click();

  await expect(page.getByTestId('notice-reinscription_confirmee')).toBeVisible();

  /* ---------------- Vérification base : upsert correct, rien écrasé ---------------- */
  const row = wpCliEval(
    `global $wpdb; $r = $wpdb->get_row($wpdb->prepare(
      "SELECT classe, statut, reglement_accepted_at, assurance_original_filename, reglement_version_id
       FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.lea_id}, ${data.year_b_id}
    )); echo json_encode($r);`
  );
  const parsed = JSON.parse(row);
  expect(parsed.classe).toBe('CE2');
  expect(parsed.statut).toBe('inscrit');
  expect(parsed.reglement_accepted_at).not.toBeNull();
  expect(Number(parsed.reglement_version_id)).toBe(Number(wpCliEval(`echo (int) Psc_Document_Versions::current_id('reglement_interieur');`)));
  expect(parsed.assurance_original_filename).toBe('assurance-lea.pdf');

  // La classe de l'année en cours (A) n'a jamais été touchée par la
  // réinscription (qui écrit exclusivement dans l'année cible B).
  const classeA = wpCliEval(
    `global $wpdb; echo $wpdb->get_var($wpdb->prepare(
      "SELECT classe FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.lea_id}, ${data.year_a_id}
    ));`
  );
  expect(classeA).toBe('CE1');

  /* ---------------- Retrait : Léa décochée après envoi ---------------- */
  // Décision de la mairie : l'enfant perd son inscription à l'année
  // suivante (ligne et justificatif de B), c'est journalisé et la mairie
  // est prévenue par e-mail.
  await page.getByTestId('portal-nav-reinscription').click();
  const section3 = page.getByTestId('portal-section-reinscription');
  await section3.getByTestId(`reinscription-confirm-${data.lea_id}`).uncheck();
  await section3.getByTestId('reinscription-reglement').check();
  await section3.getByTestId('reinscription-submit').click();
  await expect(page.getByTestId('notice-reinscription_retiree')).toBeVisible();

  const afterRetrait = wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.lea_id}, ${data.year_b_id}
    ));`
  );
  expect(afterRetrait, "l'enfant décoché perd son inscription à l'année suivante").toBe('0');
  const audit = wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_audit_log WHERE action = 'enfant.reinscription_retiree' AND enfant_id = %d", ${data.lea_id}
    ));`
  );
  expect(Number(audit), 'retrait journalisé').toBeGreaterThan(0);
  const mairie = wpCliEval('echo psc_mairie_email();');
  const mail = await findLatestMessage(mairie, 'Réinscription retirée');
  expect(mail.Subject).toContain(data.year_b_label);

  /* ---------------- ANN-02 : enfant sans case, jamais retiré ---------------- */
  // Classe inconnue dans l'année en cours, inscription à l'année suivante
  // faite par la mairie : la famille n'a pas de case pour cet enfant, et
  // l'envoi du formulaire ne touche pas à son inscription.
  wpCliEval(
    `global $wpdb; $wpdb->update($wpdb->prefix . 'psc_child_school_years', array('classe' => null), array('child_id' => ${data.lea_id}, 'school_year_id' => ${data.year_a_id}));
     Psc_School_Years::enroll(${data.lea_id}, ${data.year_b_id}, null, 'inscrit');`
  );
  // Rechargement réel de l'onglet : la base vient d'être modifiée hors de
  // la page, que le seul clic sur la navigation ne relit pas.
  await page.goto(new URL('/?psc_tab=reinscription', page.url()).toString());
  const section4 = page.getByTestId('portal-section-reinscription');
  await expect(section4.getByTestId(`reinscription-classe-inconnue-${data.lea_id}`)).toBeVisible();
  await expect(section4.getByTestId(`reinscription-confirm-${data.lea_id}`)).toHaveCount(0);
  await section4.getByTestId('reinscription-reglement').check();
  await section4.getByTestId('reinscription-submit').click();
  await expect(page.getByTestId('notice-reinscription_none')).toBeVisible();
  const kept = wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.lea_id}, ${data.year_b_id}
    ));`
  );
  expect(kept, "l'inscription faite par la mairie reste en place").toBe('1');
});

test('passage d\'année — admin prépare, corrige et confirme', async ({ page }) => {
  const data = seed();

  await loginAsAdmin(page);
  await page.goto(`${ADMIN_BASE}/admin.php?page=psc_school_calendar_v2&tab=historique`);

  await expect(page.getByTestId(`year-row-${data.year_a_id}`)).toContainText('Active');
  await expect(page.getByTestId(`year-row-${data.year_b_id}`)).toContainText('préparation');

  await page.getByTestId('promotion-from-select').selectOption(String(data.year_a_id));
  await page.getByTestId('promotion-to-select').selectOption(String(data.year_b_id));
  await page.getByTestId('promotion-stage-submit').click();

  /* ---------------- Récapitulatif : rien écrit, corrigible ---------------- */
  await expect(page).toHaveURL(/page=psc_passage_annee/);

  // ANN-06 : l'état de chaque enfant dans la campagne de réinscription.
  const camilleRow = page.getByTestId(`promotion-row-${data.camille_id}`);
  await expect(camilleRow).toContainText('Camille');
  await expect(page.getByTestId(`promotion-etat-${data.camille_id}`)).toHaveText('Confirmé par la famille');
  // Confirmée en CE1 par sa famille : sa classe de réinscription.
  await expect(camilleRow.getByTestId(`promotion-classe-select-${data.camille_id}`)).toHaveValue('CE1');

  const hugoRow = page.getByTestId(`promotion-row-${data.hugo_id}`);
  await expect(hugoRow).toContainText('Hugo');
  await expect(page.getByTestId(`promotion-etat-${data.hugo_id}`)).toHaveText('Fin de cycle');
  // CM2 -> fin de cycle, proposé "sortie".
  await expect(hugoRow.getByTestId(`promotion-classe-select-${data.hugo_id}`)).toHaveValue('sortie');

  // Retirée par sa famille : « Ne pas inscrire », distinct de « Sortie ».
  await expect(page.getByTestId(`promotion-etat-${data.nina_id}`)).toHaveText('Retiré par la famille');
  await expect(page.getByTestId(`promotion-classe-select-${data.nina_id}`)).toHaveValue('non_inscrit');

  // Sans réponse : aucun choix par défaut, la mairie décide.
  const tomSelect = page.getByTestId(`promotion-classe-select-${data.tom_id}`);
  await expect(page.getByTestId(`promotion-etat-${data.tom_id}`)).toHaveText('Sans réponse');
  await expect(tomSelect).toHaveValue('');
  await expect(tomSelect).toHaveAttribute('required', '');

  const axe = await new AxeBuilder({ page }).include('.wrap.psc-admin').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  expect(axe.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

  const countB = (childId: number) => wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${childId}, ${data.year_b_id}
    ));`
  );
  expect(countB(data.tom_id), "le récapitulatif ne doit rien écrire avant confirmation").toBe('0');

  /* ---------------- Erreur : enfant sans réponse non tranché ---------------- */
  // Le champ est obligatoire dans le navigateur ; on retire l'attribut
  // pour exercer le refus du serveur.
  // Léa (moitié « réinscription » du peuplement) est aussi sans réponse
  // ici : son champ est obligatoire de la même façon (ANN-06).
  const leaSelect = page.getByTestId(`promotion-classe-select-${data.lea_id}`);
  await expect(page.getByTestId(`promotion-etat-${data.lea_id}`)).toHaveText('Sans réponse');
  await expect(leaSelect).toHaveAttribute('required', '');
  await tomSelect.evaluate((el) => el.removeAttribute('required'));
  await leaSelect.evaluate((el) => el.removeAttribute('required'));
  await page.getByTestId('promotion-confirm-submit').click();
  await expect(page).toHaveURL(/page=psc_passage_annee.*psc_msg=promotion_choix_requis/);
  await expect(page.getByTestId('notice-promotion_choix_requis')).toBeVisible();
  const tomAfterError = page.getByTestId(`promotion-classe-select-${data.tom_id}`);
  await expect(tomAfterError).toHaveAttribute('aria-invalid', 'true');
  await expect(tomAfterError).toHaveAttribute('aria-describedby', 'psc-promotion-choix-requis');
  expect(countB(data.tom_id), 'un choix manquant ne doit rien écrire').toBe('0');
  expect(countB(data.camille_id), 'un choix manquant ne doit rien écrire').toBe('1');
  const axeErreur = await new AxeBuilder({ page }).include('.wrap.psc-admin').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  expect(axeErreur.violations.map((v) => `${v.id} : ${v.nodes.length}`)).toEqual([]);

  // Correction manuelle : la mairie sait que Camille redouble, CE2 plutôt
  // que le CE1 confirmé ; elle inscrit Tom en CM1 et n'inscrit pas Léa.
  await camilleRow.getByTestId(`promotion-classe-select-${data.camille_id}`).selectOption('CE2');
  await tomAfterError.selectOption('CM1');
  await page.getByTestId(`promotion-classe-select-${data.lea_id}`).selectOption('non_inscrit');

  await page.getByTestId('promotion-confirm-submit').click();
  await expect(page).toHaveURL(/psc_msg=promoted/);

  /* ---------------- Vérification base ---------------- */
  const camilleB = wpCliEval(
    `global $wpdb; echo $wpdb->get_var($wpdb->prepare(
      "SELECT classe FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.camille_id}, ${data.year_b_id}
    ));`
  );
  expect(camilleB, "l'override manuel (CE2) doit être appliqué, pas la proposition (CE1)").toBe('CE2');

  // La classe de l'année A reste consultable telle quelle : le passage
  // d'année historise, il ne remplace jamais l'ancienne ligne.
  const camilleA = wpCliEval(
    `global $wpdb; echo $wpdb->get_var($wpdb->prepare(
      "SELECT classe FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.camille_id}, ${data.year_a_id}
    ));`
  );
  expect(camilleA).toBe('CP');

  // ANN-03 : « Sortie » et « Ne pas inscrire » ne touchent pas l'année A,
  // que Hugo et Nina terminent ; aucune inscription pour B.
  const statutA = (childId: number) => wpCliEval(
    `global $wpdb; echo $wpdb->get_var($wpdb->prepare(
      "SELECT CONCAT(statut, '|', IFNULL(sorti_le, '')) FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d", ${childId}, ${data.year_a_id}
    ));`
  );
  expect(statutA(data.hugo_id), "la sortie de fin de cycle ne modifie pas l'année en cours").toBe('inscrit|');
  expect(statutA(data.nina_id), "« Ne pas inscrire » ne modifie pas l'année en cours").toBe('inscrit|');
  expect(countB(data.hugo_id), "un enfant sorti ne doit avoir aucune inscription dans l'année cible").toBe('0');
  expect(countB(data.nina_id), "un enfant retiré ne doit avoir aucune inscription dans l'année cible").toBe('0');

  const tomB = wpCliEval(
    `global $wpdb; echo $wpdb->get_var($wpdb->prepare(
      "SELECT classe FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.tom_id}, ${data.year_b_id}
    ));`
  );
  expect(tomB, 'la décision de la mairie pour un enfant sans réponse est appliquée').toBe('CM1');
  expect(countB(data.lea_id), '« Ne pas inscrire » choisi par la mairie : aucune inscription dans l\'année cible').toBe('0');

  // Le passage d'année ne rend pas B active tout seul : ça reste une
  // action manuelle distincte ("Activer").
  const yearBStatut = wpCliEval(
    `global $wpdb; echo $wpdb->get_var($wpdb->prepare(
      "SELECT statut FROM {$wpdb->prefix}psc_school_years WHERE id = %d", ${data.year_b_id}
    ));`
  );
  expect(yearBStatut, "le passage d'année n'active jamais l'année cible automatiquement").toBe('preparation');
});

test('passage d\'année — réservé à la mairie', async ({ page, request }) => {
  const data = seed();
  // Sans session d'administration : renvoi vers la connexion, rien d'appliqué.
  await page.goto(`${ADMIN_BASE}/admin.php?page=psc_passage_annee`);
  await expect(page).toHaveURL(/wp-login\.php/);
  const response = await request.post(`${APP_BASE}/wp-admin/admin-post.php`, {
    form: { action: 'psc_confirm_promotion' },
    maxRedirects: 0,
  });
  expect(response.status()).toBeGreaterThanOrEqual(300);
  const tomB = wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_child_school_years WHERE child_id = %d AND school_year_id = %d",
      ${data.tom_id}, ${data.year_b_id}
    ));`
  );
  expect(tomB, 'aucune inscription sans session de la mairie').toBe('0');
});

test('l\'ancienne URL "Années scolaires" redirige vers l\'onglet Historique', async ({ page }) => {
  await loginAsAdmin(page);
  await page.goto(`${ADMIN_BASE}/admin.php?page=psc_school_years`);
  await expect(page).toHaveURL(/page=psc_school_calendar_v2.*tab=historique/);
  await expect(page.getByRole('heading', { name: 'Année scolaire', exact: true })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Historique' })).toHaveClass(/nav-tab-active/);
});

});
