/**
 * Planning : affichage optimiste des cases (chantier de réactivité, P1).
 *
 * Une case cliquée change tout de suite, avant la réponse du serveur ;
 * l'écriture part ensuite dans une file (une requête à la fois). Les
 * réponses sont retenues par page.route() pour observer l'écran pendant
 * l'attente, comme sur un réseau mobile lent :
 *  - la bascule est visible (classe, glyphe, aria-pressed) avant la
 *    réponse, la case garde le focus et reste utilisable ;
 *  - un refus du serveur remet la case dans son état et l'annonce
 *    (role="alert", texte du serveur), la base est inchangée ;
 *  - des clics rapides sur la même case ne produisent ni double envoi ni
 *    état incohérent ;
 *  - Planning - 1 : la case cochée reste utilisable pendant l'envoi, et
 *    un refus la décoche avec le même message (data-testid toggle-error) ;
 *  - axe sans violation, message d'erreur affiché.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { APP_BASE } from '../helpers/env';
import { wp, runSeed } from '../helpers/wp-cli';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

interface Seed { parent_id: number; alice_id: number; bob_id: number; chloe_id: number; month: string; pattern_date: string; free_date: string }

function php(code: string): string {
  return wp('eval', code).trim().split('\n').pop() ?? '';
}

function declared(childId: number, date: string, service: string): string {
  return php(`Psc_Planning::flush_cache(); echo Psc_Planning::is_declared(${childId}, '${date}', '${service}') ? '1' : '0';`);
}

function exceptionRows(childId: number, date: string): string {
  return php(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}psc_exception WHERE child_id = %d AND jour_date = %s", ${childId}, '${date}'));`);
}

function patternRows(childId: number): string {
  return php(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}psc_pattern WHERE child_id = %d", ${childId}));`);
}

/** Connexion par un lien de connexion fabriqué en base (sans e-mail). */
async function login(page: Page, data: Seed): Promise<void> {
  const link = php(`global $wpdb; $t=bin2hex(random_bytes(32)); $wpdb->update(psc_table('parents'),array('token_hash'=>psc_hash_token($t),'token_expires'=>gmdate('Y-m-d H:i:s',time()+600)),array('id'=>${data.parent_id})); echo add_query_arg(array('psc_pid'=>${data.parent_id},'psc_token'=>$t),Psc_Mailer::form_page_url());`);
  await page.goto(link);
  await expect(page.getByTestId('portal-root')).toBeVisible();
}

/**
 * Retient les appels AJAX d'une action jusqu'à release() ; reply, s'il
 * est fourni, remplace la réponse du serveur (refus simulé).
 */
async function hold(page: Page, action: string, reply?: { status: number; body: string }) {
  let release!: () => void;
  const gate = new Promise<void>((resolve) => { release = resolve; });
  const sent: URLSearchParams[] = [];
  await page.route('**/admin-ajax.php', async (route: Route) => {
    const params = new URLSearchParams(route.request().postData() || '');
    if (params.get('action') !== action) return route.continue();
    sent.push(params);
    await gate;
    if (reply) return route.fulfill({ status: reply.status, contentType: 'application/json', body: reply.body });
    return route.continue();
  });
  return { release: () => release(), sent };
}

/** Plus aucune écriture en attente (repère posé par PscPortail.writeQueue). */
async function settled(page: Page): Promise<void> {
  await expect(page.getByTestId('portal-root')).not.toHaveAttribute('data-psc-saving', '1');
}

test.describe('Planning : affichage optimiste des cases', () => {
  let data: Seed;

  test.beforeEach(async ({ page }) => {
    data = runSeed<Seed>('seed-planning-2');
    php(`Psc_Assurances::upsert_row(${data.chloe_id}, 'test/assurance.pdf', 'assurance.pdf');`);
    await login(page, data);
    await page.goto(`${APP_BASE}/?psc_tab=cantine2&psc_mois=${data.month}&psc_child=${data.alice_id}`);
    await expect(page.getByTestId('exception-grid')).toBeVisible();
  });

  test('la case bascule avant la réponse, garde le focus et se réaligne sur le serveur', async ({ page }) => {
    const gate = await hold(page, 'psc_toggle_exception');
    const cell = page.getByTestId(`exc-${data.free_date}-GM`);
    await expect(cell).toHaveClass(/psc-exc-none/);

    await cell.focus();
    await page.keyboard.press('Space');

    // Réponse retenue : l'écran a déjà changé, la case reste active et focalisée.
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    await expect(cell).toHaveClass(/psc-exc-add/);
    await expect(cell.locator('.psc-exc-glyph')).toHaveText('✓');
    await expect(cell.locator('.screen-reader-text')).toHaveText('Ajout exceptionnel');
    await expect(cell).toBeEnabled();
    await expect(cell).toBeFocused();
    await expect(page.getByTestId('portal-root')).toHaveAttribute('data-psc-saving', '1');
    expect(gate.sent).toHaveLength(1);
    expect(gate.sent[0].get('checked')).toBe('1');
    expect(exceptionRows(data.alice_id, data.free_date)).toBe('0');

    gate.release();
    await settled(page);
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    await expect(cell).toHaveClass(/psc-exc-add/);
    // Réalignement en place : la case n'a pas été recréée, le focus y est resté.
    await expect(cell).toBeFocused();
    expect(declared(data.alice_id, data.free_date, 'GM')).toBe('1');
    // Les totaux suivent la réponse du serveur.
    await expect(page.locator('[data-exc-bar-summary]')).not.toHaveText('');
  });

  test('un refus du serveur remet la case et annonce le message', async ({ page }) => {
    const message = 'Ce jour n\'est plus modifiable en ligne (délai de 48 h dépassé). Contactez la mairie.';
    const gate = await hold(page, 'psc_toggle_exception', {
      status: 403,
      body: JSON.stringify({ success: false, data: { code: 'locked', message } }),
    });
    const cell = page.getByTestId(`exc-${data.pattern_date}-CANT`);
    await expect(cell).toHaveClass(/psc-exc-pattern/);

    await cell.click();
    await expect(cell).toHaveAttribute('aria-pressed', 'false');
    await expect(cell).toHaveClass(/psc-exc-remove/);
    await expect(cell.locator('.psc-exc-glyph')).toHaveText('–');

    gate.release();
    await settled(page);
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    await expect(cell).toHaveClass(/psc-exc-pattern/);
    await expect(cell.locator('.psc-exc-glyph')).toHaveText('✓');
    await expect(cell.locator('.screen-reader-text')).toHaveText('Rythme habituel');
    const alert = page.locator(`td:has([data-testid="exc-${data.pattern_date}-CANT"]) [role="alert"]`);
    await expect(alert).toHaveText(message);
    expect(exceptionRows(data.alice_id, data.pattern_date)).toBe('0');
    expect(declared(data.alice_id, data.pattern_date, 'CANT')).toBe('1');

    // Écran avec le message affiché : aucune violation axe.
    const results = await new AxeBuilder({ page }).withTags(TAGS).exclude('#wpadminbar').analyze();
    expect(results.violations.map((v) => v.id)).toEqual([]);
  });

  test('un refus sur la grille du rythme remet le bouton et l’annonce dans la zone de statut', async ({ page }) => {
    const gate = await hold(page, 'psc_toggle_pattern', {
      status: 500,
      body: JSON.stringify({ success: false, data: { code: 'generic' } }),
    });
    const before = patternRows(data.alice_id);
    const gm = page.getByTestId('pattern-1-GM');
    await expect(gm).toHaveAttribute('aria-pressed', 'false');

    await gm.click();
    await expect(gm).toHaveAttribute('aria-pressed', 'true');
    await expect(gm).toHaveClass(/is-on/);

    gate.release();
    await settled(page);
    await expect(gm).toHaveAttribute('aria-pressed', 'false');
    await expect(gm).not.toHaveClass(/is-on/);
    await expect(page.locator('#psc-apply-siblings-feedback')).toHaveText('Une erreur est survenue. Merci de réessayer.');
    expect(patternRows(data.alice_id)).toBe(before);
  });

  test('clics rapides : pas de double envoi, état final cohérent avec la base', async ({ page }) => {
    const sent: string[] = [];
    page.on('request', (request) => {
      const params = new URLSearchParams(request.postData() || '');
      if (params.get('action') === 'psc_toggle_exception') sent.push(`${params.get('date')}|${params.get('service_code')}|${params.get('checked')}`);
    });
    const gate = await hold(page, 'psc_toggle_exception');
    const a = page.getByTestId(`exc-${data.free_date}-GM`);
    const b = page.getByTestId(`exc-${data.free_date}-GS`);

    // A : premier clic envoyé (retenu), puis deux clics en attente qui se
    // fusionnent — le dernier veut le même état que le premier.
    await a.click();
    await a.click();
    await a.click();
    // B : double clic pendant que A attend — aller-retour sans écriture.
    await b.dblclick();
    await expect(a).toHaveAttribute('aria-pressed', 'true');
    await expect(b).toHaveAttribute('aria-pressed', 'false');
    await expect(b).toHaveClass(/psc-exc-none/);

    gate.release();
    await settled(page);
    expect(sent).toEqual([`${data.free_date}|GM|1`]);
    await expect(a).toHaveAttribute('aria-pressed', 'true');
    await expect(a).toHaveClass(/psc-exc-add/);
    await expect(b).toHaveAttribute('aria-pressed', 'false');
    expect(declared(data.alice_id, data.free_date, 'GM')).toBe('1');
    expect(declared(data.alice_id, data.free_date, 'GS')).toBe('0');

    // File au repos : un double clic envoie l'aller puis le retour, dans
    // l'ordre, sans laisser de ligne.
    await page.unrouteAll({ behavior: 'wait' });
    sent.length = 0;
    await a.dblclick();
    await settled(page);
    expect(sent).toEqual([`${data.free_date}|GM|0`, `${data.free_date}|GM|1`]);
    await expect(a).toHaveAttribute('aria-pressed', 'true');
    expect(declared(data.alice_id, data.free_date, 'GM')).toBe('1');
  });

  test('un lien suivi pendant l’envoi attend la fin de l’écriture', async ({ page }) => {
    const gate = await hold(page, 'psc_toggle_exception');
    const cell = page.getByTestId(`exc-${data.free_date}-GM`);
    await cell.click();
    await expect(cell).toHaveAttribute('aria-pressed', 'true');

    const next = page.locator('.psc-frieze-btn:not(.is-current)').first();
    const month = await next.getAttribute('data-month');
    await next.click();
    // La navigation attend : la page est toujours là, l'écriture aussi.
    await page.waitForTimeout(300);
    expect(page.url()).not.toContain(`psc_mois=${month}`);
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    gate.release();
    await page.waitForURL((url) => url.searchParams.get('psc_mois') === month);
    await expect(page.getByTestId('exception-grid')).toBeVisible();
    expect(declared(data.alice_id, data.free_date, 'GM')).toBe('1');
  });

  test('jour au forfait : choisir un service retire le forfait, le recocher le remet', async ({ page }) => {
    php(`$y = Psc_School_Year::administrative(); Psc_Planning::toggle_pattern(${data.alice_id}, $y->year_key, (int) date('N', strtotime('${data.free_date}')), 'FORF', true);`);
    await page.reload();
    const gm = page.getByTestId(`exc-${data.free_date}-GM`);
    const cant = page.getByTestId(`exc-${data.free_date}-CANT`);
    const forf = page.getByTestId(`exc-${data.free_date}-FORF`);
    // Les services couverts par le forfait sont affichés vides et non cochés.
    await expect(forf).toHaveAttribute('aria-pressed', 'true');
    await expect(gm).toHaveAttribute('aria-pressed', 'false');
    await expect(gm).toHaveClass(/psc-exc-none/);

    // Choisir le matin : il est ajouté seul, le forfait est retiré ce jour-là.
    await gm.click();
    await expect(gm).toHaveAttribute('aria-pressed', 'true');
    await expect(gm).toHaveClass(/psc-exc-add/);
    await settled(page);
    await expect(forf).toHaveAttribute('aria-pressed', 'false');
    await expect(forf).toHaveClass(/psc-exc-remove/);
    await expect(cant).toHaveAttribute('aria-pressed', 'false');
    expect(declared(data.alice_id, data.free_date, 'GM')).toBe('1');
    expect(declared(data.alice_id, data.free_date, 'CANT')).toBe('0');
    expect(declared(data.alice_id, data.free_date, 'FORF')).toBe('0');

    // Recocher le forfait : retour au rythme, sans ajout du matin résiduel.
    await forf.click();
    await settled(page);
    await expect(forf).toHaveAttribute('aria-pressed', 'true');
    await expect(gm).toHaveAttribute('aria-pressed', 'false');
    await expect(gm).toHaveClass(/psc-exc-none/);
    expect(exceptionRows(data.alice_id, data.free_date)).toBe('0');

    const results = await new AxeBuilder({ page }).withTags(TAGS).exclude('#wpadminbar').analyze();
    expect(results.violations.map((v) => v.id)).toEqual([]);
  });

  test('forfait coché sur un jour « matin + cantine + soir » : les trois se vident, puis un service choisi reste seul', async ({ page }) => {
    const wd = `(int) date('N', strtotime('${data.free_date}'))`;
    php(`$y = Psc_School_Year::administrative(); foreach (array('GM', 'CANT', 'GS') as $s) Psc_Planning::toggle_pattern(${data.alice_id}, $y->year_key, ${wd}, $s, true);`);
    await page.reload();
    const cell = (s: string) => page.getByTestId(`exc-${data.free_date}-${s}`);
    for (const s of ['GM', 'CANT', 'GS']) await expect(cell(s)).toHaveAttribute('aria-pressed', 'true');

    // Forfait coché : matin, cantine et soir se vident (couverts par le forfait).
    await cell('FORF').click();
    await settled(page);
    await expect(cell('FORF')).toHaveAttribute('aria-pressed', 'true');
    for (const s of ['GM', 'CANT', 'GS']) {
      await expect(cell(s)).toHaveAttribute('aria-pressed', 'false');
      await expect(cell(s)).toHaveClass(/psc-exc-none/);
      expect(declared(data.alice_id, data.free_date, s), `${s} couvert par le forfait`).toBe('1');
    }
    // Rechargé : même affichage (rendu serveur).
    await page.reload();
    for (const s of ['GM', 'CANT', 'GS']) await expect(cell(s)).toHaveAttribute('aria-pressed', 'false');

    // Le matin choisi reste seul : forfait, cantine et soir retirés ce jour-là.
    await cell('GM').click();
    await settled(page);
    await expect(cell('GM')).toHaveAttribute('aria-pressed', 'true');
    for (const s of ['CANT', 'GS', 'FORF']) {
      await expect(cell(s)).toHaveAttribute('aria-pressed', 'false');
      expect(declared(data.alice_id, data.free_date, s), `${s} retiré`).toBe('0');
    }

    // Retour au forfait : journée complète, plus aucun retrait résiduel.
    await cell('FORF').click();
    await settled(page);
    for (const s of ['GM', 'CANT', 'GS', 'FORF']) expect(declared(data.alice_id, data.free_date, s), `${s} au forfait`).toBe('1');
    expect(exceptionRows(data.alice_id, data.free_date)).toBe('1');
  });

  test('étape 2 : matin, cantine et soir cochés un même jour basculent au forfait, avec annonce', async ({ page }) => {
    const cell = (s: string) => page.getByTestId(`exc-${data.free_date}-${s}`);
    const note = page.getByTestId('forfait-switch-exc');
    // La cantine du lundi est au rythme du seed : seuls les manquants sont cochés.
    for (const s of ['GM', 'CANT']) {
      if ((await cell(s).getAttribute('aria-pressed')) === 'true') continue;
      await cell(s).click();
      await settled(page);
    }
    await expect(note).toHaveText('');
    expect(declared(data.alice_id, data.free_date, 'FORF')).toBe('0');

    await cell('GS').click();
    await settled(page);
    await expect(cell('FORF')).toHaveAttribute('aria-pressed', 'true');
    for (const s of ['GM', 'CANT', 'GS']) await expect(cell(s)).toHaveAttribute('aria-pressed', 'false');
    await expect(note).toHaveText(/^Matin, cantine et soir : ce jour passe au forfait \(\d+,\d{2}\u00a0€ au lieu de \d+,\d{2}\u00a0€\)\.$/);
    for (const s of ['FORF', 'GM', 'CANT', 'GS']) expect(declared(data.alice_id, data.free_date, s), s).toBe('1');
    // Plus d'ajouts unitaires résiduels : seul l'ajout du forfait porte la journée.
    expect(exceptionRows(data.alice_id, data.free_date)).toBe('1');

    const results = await new AxeBuilder({ page }).withTags(TAGS).exclude('#wpadminbar').analyze();
    expect(results.violations.map((v) => v.id)).toEqual([]);
  });

  test('étape 1 : matin, cantine et soir cochés au rythme d’un jour basculent au forfait, avec annonce', async ({ page }) => {
    const wd = 2;
    const btn = (s: string) => page.getByTestId(`pattern-${wd}-${s}`);
    const note = page.getByTestId('forfait-switch-pattern');
    for (const s of ['GM', 'CANT', 'GS']) {
      if ((await btn(s).getAttribute('aria-pressed')) === 'true') continue;
      await btn(s).click();
      await settled(page);
    }
    await expect(btn('FORF')).toHaveAttribute('aria-pressed', 'true');
    for (const s of ['GM', 'CANT', 'GS']) await expect(btn(s)).toHaveAttribute('aria-pressed', 'false');
    await expect(note).toHaveText(/^Matin, cantine et soir : ce jour de la semaine passe au forfait \(.+ au lieu de .+\)\.$/);
    const rows = php(`$y = Psc_School_Year::administrative(); global $wpdb; echo implode(',', $wpdb->get_col($wpdb->prepare("SELECT service_code FROM {$wpdb->prefix}psc_pattern WHERE child_id = %d AND school_year = %s AND weekday = %d ORDER BY service_code", ${data.alice_id}, $y->year_key, ${wd})));`);
    expect(rows).toBe('FORF');
  });

  test('pas de bascule tant qu’un des trois manque, ni quand le forfait est retiré à la main', async ({ page }) => {
    const cell = (s: string) => page.getByTestId(`exc-${data.free_date}-${s}`);
    // Journée au forfait obtenue par la bascule, puis le soir choisi seul.
    for (const s of ['GM', 'CANT', 'GS']) {
      if ((await cell(s).getAttribute('aria-pressed')) === 'true') continue;
      await cell(s).click();
      await settled(page);
    }
    await expect(cell('FORF')).toHaveAttribute('aria-pressed', 'true');
    await cell('GS').click();
    await settled(page);
    await expect(cell('FORF')).toHaveAttribute('aria-pressed', 'false');
    await expect(cell('GS')).toHaveAttribute('aria-pressed', 'true');
    // Matin ajouté : deux services seulement, pas de bascule.
    await cell('GM').click();
    await settled(page);
    await expect(cell('FORF')).toHaveAttribute('aria-pressed', 'false');
    expect(declared(data.alice_id, data.free_date, 'CANT')).toBe('0');
  });

  test('page quittée pendant l’envoi : les écritures en file partent quand même', async ({ page }) => {
    const gate = await hold(page, 'psc_toggle_exception');
    const a = page.getByTestId(`exc-${data.free_date}-GM`);
    const b = page.getByTestId(`exc-${data.free_date}-GS`);
    await a.click();
    await b.click();
    // A est en vol (retenu), B attend son tour dans la file.
    await expect(b).toHaveAttribute('aria-pressed', 'true');
    expect(gate.sent).toHaveLength(1);

    // Rechargement, retour arrière ou fermeture : le navigateur émet
    // pagehide, qui doit envoyer B sans attendre la réponse de A (une
    // page qui se ferme n'attend plus rien). L'événement est émis à la
    // main : une vraie navigation abandonne aussi A, ce qui relancerait la
    // file et masquerait l'absence de vidage.
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pagehide')));
    await expect.poll(() => gate.sent.map((p) => p.get('service_code'))).toEqual(['GM', 'GS']);
    gate.release();
    // Page restée affichée (cas du cache arrière) : plus rien en attente.
    await settled(page);
    expect(declared(data.alice_id, data.free_date, 'GS')).toBe('1');
    expect(declared(data.alice_id, data.free_date, 'GM')).toBe('1');
  });

  test('Planning - 1 : case utilisable pendant l’envoi, refus annoncé et case remise', async ({ page }) => {
    await page.goto(`${APP_BASE}/?psc_tab=cantine&psc_mois=${data.month}`);
    const block = page.locator(`.psc-portal-child-block[data-child-id="${data.alice_id}"]`);
    const gm = block.locator(`.psc-check[data-date="${data.free_date}"][data-service="GM"]`);
    const gs = block.locator(`.psc-check[data-date="${data.free_date}"][data-service="GS"]`);
    await expect(gm).not.toBeChecked();

    // Envoi retenu : la case est cochée et reste active.
    const gate = await hold(page, 'psc_toggle_exception');
    await gm.check();
    await expect(gm).toBeChecked();
    await expect(gm).toBeEnabled();
    gate.release();
    await settled(page);
    expect(declared(data.alice_id, data.free_date, 'GM')).toBe('1');
    await page.unrouteAll({ behavior: 'wait' });

    // Refus simulé : la case revient décochée, message dans la cellule.
    const refused = await hold(page, 'psc_toggle_exception', {
      status: 403,
      body: JSON.stringify({ success: false, data: { code: 'day_closed' } }),
    });
    await gs.check();
    await expect(gs).toBeChecked();
    refused.release();
    await settled(page);
    await expect(gs).not.toBeChecked();
    await expect(page.locator(`td:has(.psc-check[data-date="${data.free_date}"][data-service="GS"][data-child="${data.alice_id}"]) [data-testid="toggle-error"]`))
      .toHaveText('Ce jour n\'est pas ouvert aux inscriptions.');
    expect(declared(data.alice_id, data.free_date, 'GS')).toBe('0');

    // Grille de l'enfant, message d'erreur affiché.
    const results = await new AxeBuilder({ page }).withTags(TAGS)
      .include(`.psc-portal-child-block[data-child-id="${data.alice_id}"]`).analyze();
    expect(results.violations.map((v) => v.id)).toEqual([]);
  });
});
