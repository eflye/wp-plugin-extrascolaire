/**
 * Connexion à WordPress par l'écran wp-login.php — source unique pour les
 * scénarios Playwright (elle était recopiée dans une trentaine de specs).
 *
 * Les copies remplissaient les champs dès le chargement : le script de la
 * page de connexion (focus et sélection de l'identifiant, bouton
 * d'affichage du mot de passe) pouvait encore tourner et le mot de passe
 * se perdait de temps en temps — échec aléatoire « attente de wp-admin
 * dépassée ». Ici on attend que la page soit prête (identifiant
 * focalisé), on vérifie les valeurs saisies avant d'envoyer, et un envoi
 * resté sur wp-login.php est retenté (deux fois au plus) ; un vrai refus
 * finit en erreur explicite, avec le message de WordPress.
 */
import { expect, type Page } from '@playwright/test';
import { APP_BASE } from './env';

const ATTEMPTS = 3;

function onLoginScreen(page: Page): boolean {
  return new URL(page.url()).pathname.endsWith('/wp-login.php');
}

export async function loginWordPress(page: Page, login: string, password: string): Promise<void> {
  let lastError = '';
  for (let attempt = 1; attempt <= ATTEMPTS; attempt++) {
    await page.goto(`${APP_BASE}/wp-login.php`);
    const user = page.locator('#user_login');
    const pass = page.locator('#user_pass');
    // Le script de la page focalise l'identifiant une fois prêt : on
    // l'attend (sans en faire une condition : il peut ne pas tourner).
    await expect(user).toBeFocused({ timeout: 2_000 }).catch(() => undefined);
    await user.fill(login);
    await pass.fill(password);
    await expect(user).toHaveValue(login);
    await expect(pass).toHaveValue(password);
    await Promise.all([
      page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'), { timeout: 15_000 }).catch(() => undefined),
      page.locator('#wp-submit').click(),
    ]);
    if (!onLoginScreen(page)) {
      await page.waitForLoadState('domcontentloaded');
      return;
    }
    lastError = ((await page.locator('#login_error').textContent().catch(() => '')) || '').trim();
  }
  throw new Error(`Connexion WordPress impossible pour « ${login} » après ${ATTEMPTS} essais${lastError ? ` : ${lastError}` : ''}.`);
}

/**
 * Compte administrateur de la stack de test : admin / admin, sauf
 * surcharge par PSC_WP_ADMIN_USER / PSC_WP_ADMIN_PASS.
 */
export async function loginAsAdmin(page: Page): Promise<void> {
  await loginWordPress(page, process.env.PSC_WP_ADMIN_USER ?? 'admin', process.env.PSC_WP_ADMIN_PASS ?? 'admin');
}
