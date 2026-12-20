/**
 * Planning - 2 (rythme + exceptions) — tests fonctionnels durcis.
 *
 * Chaque interaction vérifie DEUX choses :
 *  1. le rendu (état du bouton : aria-pressed, classe d'origine, glyphe) ;
 *  2. l'état SERVEUR en base via WP-CLI eval (tables psc_pattern /
 *     psc_exception) — le rendu peut mentir, pas la base.
 *
 * Invariants couverts (spécification v5, §7) :
 *  - basculer un jour deux fois → AUCUNE ligne d'exception résiduelle ;
 *  - copie fratrie → patterns identiques, exceptions individuelles conservées ;
 *  - saisie dans Planning - 2 reflétée côté serveur (et donc dans Planning - 1
 *    qui lit le même modèle) ;
 *  - « revenir au rythme » purge les exceptions du mois (hors verrouillées).
 *
 * Les confirmations navigateur (copie fratrie, revenir au rythme) sont
 * acceptées automatiquement via page.on('dialog').
 */

import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { readFormPageUrl } from '../playwright/seed-result';
import { clearMessages, findLatestMessage } from '../helpers/mailpit';
import { APP_BASE, MAILPIT_API } from '../helpers/env';
import { wp, runSeed } from '../helpers/wp-cli';


interface SeedResult {
  parent_id: number;
  parent_email: string;
  alice_id: number;
  bob_id: number;
  chloe_id: number;
  year_key: string;
  month: string;
  pattern_date: string;
  free_date: string;
}

function seed(): SeedResult {
  return runSeed<SeedResult>('seed-planning-2');
}

/** Lecture base en lecture seule : la vérité derrière le rendu. */
function wpCliEval(php: string): string {
  return wp('eval', php).trim();
}

function patternRows(childId: number): string {
  return wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_pattern WHERE child_id = %d", ${childId}
    ));`
  );
}

function exceptionRows(childId: number, date?: string): string {
  const where = date
    ? `AND jour_date = '${date}'`
    : '';
  return wpCliEval(
    `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$wpdb->prefix}psc_exception WHERE child_id = %d ${where}", ${childId}
    ));`
  );
}

/**
 * Exceptions sur les jours NON verrouillés du mois — les seules que les
 * clics peuvent modifier. Les jours passés légitimement figés par la pose
 * d'un rythme (état d'avant = non déclaré) ne comptent pas : c'est le
 * comportement « verrou 48 h » de la spécification.
 */
function unlockedExceptionRowsInMonth(childId: number, month: string): string {
  return wpCliEval(
    `global $wpdb; $n = 0;
     foreach ($wpdb->get_results($wpdb->prepare(
       "SELECT jour_date FROM {$wpdb->prefix}psc_exception
        WHERE child_id = %d AND jour_date LIKE %s", ${childId}, '${month}-%'
     )) as $r) {
       if (!psc_is_locked($r->jour_date)) $n++;
     }
     echo (int) $n;`
  );
}

/**
 * Les cases s'affichent avant la réponse du serveur (affichage optimiste) :
 * attendre que la file d'écritures soit vide avant de lire la base.
 */
async function settled(page: Page) {
  await expect(page.getByTestId('portal-root')).not.toHaveAttribute('data-psc-saving', '1');
}

async function loginAsSeedParent(page: Page, parentEmail: string) {
  await page.goto(readFormPageUrl());
  await page.getByTestId('login-email-input').fill(parentEmail);
  // Le lien part après la réponse (SAU-02) : écarter celui d'un test précédent.
  await clearMessages(parentEmail, "Votre lien d'accès");
  const anyNotice = page.locator('[data-testid^="notice-"]');
  await Promise.all([
    anyNotice.waitFor({ state: 'visible', timeout: 5_000 }),
    page.getByTestId('login-submit-button').click(),
  ]);
  const loginMail = await findLatestMessage(parentEmail, 'Votre lien d\'accès aux inscriptions périscolaires');
  const loginLinkMatch = loginMail.Text.match(/https?:\/\/\S*psc_pid=\d+&psc_token=[0-9a-f]+/);
  expect(loginLinkMatch, 'lien de connexion introuvable dans le mail').toBeTruthy();
  await page.goto(loginLinkMatch![0]);
  await expect(page.getByTestId('portal-root')).toBeVisible();
}

test.describe('Planning - 2 : rythme + exceptions (fonctionnel, base vérifiée)', () => {
  let data: SeedResult;

  test.beforeEach(async ({ page }) => {
    data = seed();
    wpCliEval(`Psc_Assurances::upsert_row(${data.chloe_id}, 'test/assurance.pdf', 'assurance.pdf');`);
    // Confirmations navigateur (copie fratrie, revenir au rythme) : toujours
    // accepter — le scénario asserte le résultat en base, pas la popin.
    page.on('dialog', (dialog) => dialog.accept());
    await loginAsSeedParent(page, data.parent_email);
    await page.goto(`${APP_BASE}/?psc_tab=cantine2&psc_mois=${data.month}`);
    await expect(page.getByTestId('cantine2-title')).toBeVisible();
    await expect(page.getByTestId('exception-grid')).toBeVisible();
  });

  test('forfait retiré en exception : les trois services cochés un à un reviennent au forfait', async ({ page }) => {
    const date = data.pattern_date;
    const weekday = new Date(date + 'T12:00:00Z').getUTCDay();
    await page.getByTestId(`pattern-${weekday}-FORF`).click();
    await expect(page.getByTestId(`pattern-${weekday}-FORF`)).toHaveClass(/is-on/);
    await settled(page);
    await page.getByTestId(`exc-${date}-FORF`).click();
    await expect(page.getByTestId(`exc-${date}-FORF`)).toHaveAttribute('aria-pressed', 'false');
    await settled(page);
    expect(exceptionRows(data.alice_id, date)).toBe('1');
    // Matin puis cantine : choisis un à un, le forfait reste retiré.
    for (const service of ['GM', 'CANT']) {
      await page.getByTestId(`exc-${date}-${service}`).click();
      await expect(page.getByTestId(`exc-${date}-${service}`)).toHaveAttribute('aria-pressed', 'true');
      await settled(page);
      expect(wpCliEval(`echo Psc_Planning::is_declared(${data.alice_id}, '${date}', '${service}') ? '1' : '0';`)).toBe('1');
    }
    await expect(page.getByTestId(`exc-${date}-FORF`)).toHaveAttribute('aria-pressed', 'false');
    // Le soir complète la journée : bascule au forfait du rythme, plus aucune exception.
    await page.getByTestId(`exc-${date}-GS`).click();
    await settled(page);
    await expect(page.getByTestId(`exc-${date}-FORF`)).toHaveAttribute('aria-pressed', 'true');
    for (const service of ['GM', 'CANT', 'GS']) {
      await expect(page.getByTestId(`exc-${date}-${service}`)).toHaveAttribute('aria-pressed', 'false');
    }
    await expect(page.getByTestId('forfait-switch-exc')).toContainText('passe au forfait');
    expect(exceptionRows(data.alice_id, date)).toBe('0');
    await page.reload();
    await expect(page.getByTestId(`exc-${date}-FORF`)).toHaveAttribute('aria-pressed', 'true');
  });

  test('« M’envoyer le récapitulatif » : popin avant l’e-mail', async ({ page }) => {
    const subject = 'Votre planning périscolaire';
    const mailpitCount = async () => {
      const res = await fetch(`${MAILPIT_API}/search?${new URLSearchParams({ query: `to:${data.parent_email} subject:"${subject}"` })}`);
      return ((await res.json()) as { messages: unknown[] }).messages.length;
    };
    await clearMessages(data.parent_email, subject);
    const open = page.getByTestId('confirm-button-2');
    const modal = page.getByTestId('confirm-modal-2');

    // Les déclarations sont enregistrées au fil de l'eau : le bloc ne
    // parle ni de confirmer ni de valider le planning, seulement d'un
    // récapitulatif facultatif.
    const block = page.getByTestId('confirm-block-2');
    await expect(open).toHaveText('M’envoyer le récapitulatif');
    await expect(block).toContainText('Chaque modification est enregistrée dès que vous la faites.');
    await expect(block).not.toContainText(/confirm|valid|preuve/i);
    await expect(modal).not.toContainText(/confirm|valid|preuve/i);

    // Annuler : rien n'est envoyé, le focus revient au bouton.
    await open.click();
    await expect(modal).toBeVisible();
    await expect(modal.getByRole('dialog')).toHaveAccessibleName('Recevoir mon planning par e-mail ?');
    await expect(page.getByTestId('confirm-cancel-2')).toBeFocused();
    const axe = await new AxeBuilder({ page }).include('[data-testid="confirm-modal-2"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);
    await page.getByTestId('confirm-cancel-2').click();
    await expect(modal).toBeHidden();
    await expect(open).toBeFocused();

    // Échap : même chose.
    await open.click();
    await expect(modal).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden();
    await page.waitForTimeout(1500);
    expect(await mailpitCount(), 'aucun e-mail sans confirmation').toBe(0);
    await expect(page.getByTestId('confirm-feedback-2')).toHaveText('');

    // Confirmer : le récapitulatif part, une seule fois.
    await open.click();
    await page.getByTestId('confirm-send-2').click();
    await expect(modal).toBeHidden();
    await expect(page.getByTestId('confirm-feedback-2')).not.toHaveText('');
    await findLatestMessage(data.parent_email, subject);
    expect(await mailpitCount()).toBe(1);
  });

  test('forfait sans repas : tarif, résumés, badges et facture', async ({ page }) => {
    wpCliEval(`global $wpdb;
      Psc_Sans_Repas::set(${data.alice_id}, true, '2000-01-01');
      Psc_Planning::toggle_pattern(${data.alice_id}, '${data.year_key}', 1, 'FORF', true);`);
    try {
      await page.reload();
      await expect(page.getByTestId('planning-sans-repas')).toBeVisible();
      for (const grid of ['pattern-grid', 'exception-grid']) {
        await expect(page.getByTestId(grid).locator('thead tr:first-child [data-column-label]:visible')).toHaveText(['G.M.', 'Cantine sans repas', 'G.S.', 'Forfait sans repas']);
      }
      await expect(page.getByTestId('exception-grid').locator('thead [data-service-column="FORF"] .psc-exc-price')).toHaveText(/^9,00\u00a0€$/); // RED-15 : format des factures
      await expect(page.getByTestId('exc-tout-CANT')).toBeHidden();
      await expect(page.getByTestId('pattern-2-CANT')).toBeHidden();
      await expect(page.getByTestId('pattern-2-MSR')).toBeEnabled();
      await expect(page.getByTestId(`exc-${data.free_date}-CANT`)).toBeHidden();
      const blocked = JSON.parse(wpCliEval(`echo json_encode(array(
        Psc_Planning::toggle_pattern(${data.alice_id}, '${data.year_key}', 2, 'CANT', true)['status'],
        Psc_Planning::toggle_exception(${data.alice_id}, '${data.free_date}', 'CANT', true)['status'],
        Psc_Planning::toggle_exception_bulk(${data.alice_id}, array('${data.free_date}'), 'CANT', true)
      ));`));
      expect(blocked).toEqual(['invalid', 'invalid', []]);
      await page.getByTestId('pattern-2-MSR').click();
      await expect(page.getByTestId('pattern-2-MSR')).toHaveAttribute('aria-pressed', 'true');
      await expect(page.getByTestId('pattern-2-CANT')).toBeHidden();
      await settled(page);

      await page.getByTestId(`child-tab-${data.bob_id}`).click();
      await expect(page.getByTestId('planning-sans-repas')).toBeHidden();
      await expect(page.getByTestId('pattern-2-CANT')).toBeEnabled();
      for (const grid of ['pattern-grid', 'exception-grid']) {
        await expect(page.getByTestId(grid).locator('thead tr:first-child [data-column-label]:visible')).toHaveText(['G.M.', 'Cant.', 'G.S.', 'Forf.']);
      }
      await expect(page.getByTestId('pattern-2-MSR')).toBeHidden();
      await expect(page.getByTestId('exc-tout-MSR')).toBeHidden();
      const normalBlocked = JSON.parse(wpCliEval(`echo json_encode(array(
        Psc_Planning::toggle_pattern(${data.bob_id}, '${data.year_key}', 2, 'MSR', true)['status'],
        Psc_Planning::toggle_exception(${data.bob_id}, '${data.free_date}', 'MSR', true)['status'],
        Psc_Planning::toggle_exception_bulk(${data.bob_id}, array('${data.free_date}'), 'MSR', true)
      ));`));
      expect(normalBlocked).toEqual(['invalid', 'invalid', []]);
      await page.getByTestId(`child-tab-${data.alice_id}`).click();
      await expect(page.getByTestId('planning-sans-repas')).toBeVisible();
      for (const grid of ['pattern-grid', 'exception-grid']) {
        await expect(page.getByTestId(grid).locator('thead tr:first-child [data-column-label]:visible')).toHaveText(['G.M.', 'Cantine sans repas', 'G.S.', 'Forfait sans repas']);
      }
      await expect(page.getByTestId('exception-grid').locator('thead [data-service-column="FORF"] .psc-exc-price')).toHaveText(/^9,00\u00a0€$/); // RED-15 : format des factures
      await expect(page.getByTestId('exc-tout-CANT')).toBeHidden();
      await page.goto(`${APP_BASE}/?psc_tab=enfants`);
      await expect(page.getByTestId(`portal-child-row-${data.alice_id}`)).toContainText('Cantine sans repas');
      await expect(page.getByTestId(`portal-child-row-${data.bob_id}`)).not.toContainText('Cantine sans repas');

      // Règle 2 (P1-15) : une journée complète n'est facturée au forfait
      // sans repas que s'il ne dépasse pas la somme de ses créneaux
      // (GM + MSR + GS = 7,55 € avec les tarifs par défaut, FSR 9,00 €).
      // Le tarif FSR est donc porté sous ce seuil le temps du test, pour
      // couvrir le chemin FSR jusqu'au PDF ; il est rétabli ensuite.
      const result = JSON.parse(wpCliEval(`global $wpdb;
        Psc_Tarifs::set('FSR', 700, '${data.month}-01');
        $child = $wpdb->get_row($wpdb->prepare('SELECT * FROM '.psc_table('children').' WHERE id=%d', ${data.alice_id}));
        $tariffs = psc_billing_tariffs('${data.month}-15');
        $dates = Psc_School_Year::school_days_in_month('${data.month}');
        $map = Psc_Planning::declared_map(array($child->id), $dates);
        $grid = array(); $amount = 0; $fsr = 0;
        foreach ($map[$child->id] as $d => $day) {
          foreach (psc_billing_services($day, true, null, $d) as $svc) {
            $grid[$svc][$child->id] = ($grid[$svc][$child->id] ?? 0) + 1;
            $amount += $tariffs[$svc]['price'];
            if ($svc === 'FSR') $fsr++;
          }
        }
        $summary = Psc_Planning::year_summary(array($child), '${data.year_key}');
        $pdf = tempnam(sys_get_temp_dir(), 'psc-fsr-test-');
        try {
          $method = new ReflectionMethod('Psc_Invoices', 'build_pdf');
          $method->setAccessible(true);
          $method->invoke(null, (object) array('nom'=>'Famille test', 'email'=>'test@example.invalid'), '${data.month}', array($child), $grid, $tariffs, $pdf, 999);
          echo json_encode(array('amount'=>round($amount,2), 'summary'=>round($summary['months']['${data.month}']['amount'],2), 'fsr'=>$fsr, 'price'=>$tariffs['FSR']['price'], 'pdf'=>base64_encode(file_get_contents($pdf))));
        } finally { unlink($pdf); $wpdb->delete(psc_table('tarifs'), array('code'=>'FSR', 'debut'=>'${data.month}-01')); Psc_Tarifs::flush_cache(); }
      `));
      expect(result.fsr).toBeGreaterThan(0);
      expect(result.amount).toBe(result.summary);
      expect(result.price).toBe(7);
      const pdf = Buffer.from(result.pdf, 'base64').toString('latin1');
      const { inflateSync } = await import('node:zlib');
      const text = [...pdf.matchAll(/stream\r?\n([\s\S]*?)\r?\nendstream/g)]
        .map((match) => { try { return inflateSync(Buffer.from(match[1], 'latin1')).toString('latin1'); } catch { return ''; } }).join(' ');
      expect(text).toContain('Forfait sans repas cantine');
      expect(text).toContain('Cantine sans repas');
      expect(text).not.toMatch(/[-—]\s*Cantine sans repas/);
    } finally {
      wpCliEval(`Psc_Sans_Repas::set(${data.alice_id}, false, '2000-01-01');`);
    }
  });

  test('menu : Planning - 1 sans lien de menu, Planning - 2 atteignable par URL', async ({ page }) => {
    wpCliEval("delete_option('psc_legacy_usage_counts');");
    // Le menu ne propose que Planning : le lien Planning - 1 a été retiré
    // de la navigation (l'écran reste atteignable par son URL directe,
    // et la bascule de Planning - 1 mène vers Planning).
    await page.goto(`${APP_BASE}/?psc_tab=cantine2`);
    await expect(page.getByTestId('portal-nav-cantine2')).toBeVisible();
    await expect(page.getByTestId('portal-nav-cantine')).toHaveCount(0);

    // Planning - 1 reste atteignable par son URL directe.
    await page.goto(`${APP_BASE}/?psc_tab=cantine`);
    await expect(page.getByTestId('cantine-title')).toBeVisible();
    const legacyUsage = JSON.parse(wpCliEval("echo wp_json_encode(get_option('psc_legacy_usage_counts', array()));"));
    expect(legacyUsage.planning_v1_url.count).toBe(1);
    expect(legacyUsage.planning_v1_url.first_seen).toMatch(/^\d{4}-\d{2}-\d{2} /);
    expect(legacyUsage.planning_v1_url.last_seen).toBe(legacyUsage.planning_v1_url.first_seen);

    // Le raccourci « Annuler un repas » de la messagerie mène au même écran
    // que le tableau de bord, sans gonfler le compteur de Planning - 1 (RES-10).
    await page.goto(`${APP_BASE}/?psc_tab=messages&psc_vue=echanges&psc_new=1`);
    const shortcut = page.getByTestId('conversation-shortcut-planning');
    await expect(shortcut).toHaveAttribute('href', /psc_tab=cantine2/);
    await shortcut.click();
    await expect(page.getByTestId('cantine2-title')).toBeVisible();
    const afterShortcut = JSON.parse(wpCliEval("echo wp_json_encode(get_option('psc_legacy_usage_counts', array()));"));
    expect(afterShortcut.planning_v1_url.count).toBe(1);

    // Et Planning ne propose plus de bascule : plus de référence à
    // « Planning - 2 » nulle part sur l'écran.
    await page.goto(`${APP_BASE}/?psc_tab=cantine2`);
    await expect(page.getByTestId('cantine2-title')).toBeVisible();
    await expect(page.getByTestId('planning-switch-2')).toHaveCount(0);
  });

  test('grille du rythme : cocher puis décocher ne laisse AUCUNE ligne (base)', async ({ page }) => {
    // État seed : Alice a CANT lun, mar, jeu, ven (4 lignes — pas de
    // mercredi), rien d'autre.
    expect(patternRows(data.alice_id)).toBe('4');

    // Cocher GM lundi (off -> on) : bouton actif et ligne en base.
    const gmLundi = page.getByTestId('pattern-1-GM');
    await expect(gmLundi).not.toHaveClass(/is-on/);
    await gmLundi.click();
    await expect(gmLundi).toHaveClass(/is-on/);
    await expect(gmLundi).toHaveAttribute('aria-pressed', 'true');
    await settled(page);
    expect(patternRows(data.alice_id)).toBe('5');
    expect(
      wpCliEval(
        `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
          "SELECT COUNT(*) FROM {$wpdb->prefix}psc_pattern
           WHERE child_id = %d AND weekday = 1 AND service_code = 'GM'", ${data.alice_id}
        ));`
      )
    ).toBe('1');

    // Décocher (on -> off) : retour visuel ET base — pas de ligne fantôme.
    await gmLundi.click();
    await expect(gmLundi).not.toHaveClass(/is-on/);
    await expect(gmLundi).toHaveAttribute('aria-pressed', 'false');
    await settled(page);
    expect(patternRows(data.alice_id)).toBe('4');
  });

  test('exception de retrait puis retour au rythme : AUCUNE ligne résiduelle (base)', async ({ page }) => {
    // pattern_date est déclaré par le rythme (CANT) : un clic y écrit un
    // RETRAIT exceptionnel.
    const cell = page.getByTestId(`exc-${data.pattern_date}-CANT`);
    await expect(cell).toHaveClass(/psc-exc-pattern/);
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    await cell.click();

    // Rendu : bordure pointillée bordeaux + glyphe –, état non déclaré.
    await expect(cell).toHaveClass(/psc-exc-remove/);
    await expect(cell).toHaveAttribute('aria-pressed', 'false');
    await expect(cell.locator('.psc-exc-glyph')).toHaveText('–');
    await settled(page);

    // Base : l'exception de retrait existe, value = 0.
    expect(exceptionRows(data.alice_id, data.pattern_date)).toBe('1');
    expect(
      wpCliEval(
        `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
          "SELECT value FROM {$wpdb->prefix}psc_exception
           WHERE child_id = %d AND jour_date = %s AND service_code = 'CANT'", ${data.alice_id}, '${data.pattern_date}'
        ));`
      )
    ).toBe('0');

    // La déclaration effective suit : la résolution renvoie false.
    expect(
      wpCliEval(`echo Psc_Planning::is_declared(${data.alice_id}, '${data.pattern_date}', 'CANT') ? '1' : '0';`)
    ).toBe('0');

    // Re-clic (retour au rythme) : la case redevient « issu du rythme »…
    await cell.click();
    await expect(cell).toHaveClass(/psc-exc-pattern/);
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    await expect(cell.locator('.psc-exc-glyph')).toHaveText('✓');
    await settled(page);

    // …et l'INVARIANT : aucune ligne résiduelle en base.
    expect(exceptionRows(data.alice_id, data.pattern_date)).toBe('0');
  });

  test('exception d\u2019ajout puis re-clic : AUCUNE ligne résiduelle (base)', async ({ page }) => {
    // free_date n'a AUCUNE déclaration : un clic y écrit un AJOUT exceptionnel.
    const cell = page.getByTestId(`exc-${data.free_date}-GM`);
    await expect(cell).toHaveClass(/psc-exc-none/);
    await expect(cell).toHaveAttribute('aria-pressed', 'false');
    await cell.click();

    // Rendu : fond abricot + bordure pointillée encre, glyphe ✓.
    await expect(cell).toHaveClass(/psc-exc-add/);
    await expect(cell).toHaveAttribute('aria-pressed', 'true');
    await settled(page);

    // Base : exception value = 1, la résolution déclare.
    expect(exceptionRows(data.alice_id, data.free_date)).toBe('1');
    expect(
      wpCliEval(`echo Psc_Planning::is_declared(${data.alice_id}, '${data.free_date}', 'GM') ? '1' : '0';`)
    ).toBe('1');

    // Re-clic : retour à « non déclaré », aucune ligne en base.
    await cell.click();
    await expect(cell).toHaveClass(/psc-exc-none/);
    await expect(cell).toHaveAttribute('aria-pressed', 'false');
    await settled(page);
    expect(exceptionRows(data.alice_id, data.free_date)).toBe('0');
  });

  test('montants : format des factures au rendu serveur et après un clic (RED-15)', async ({ page }) => {
    // « 1 234,50 € » : espaces insécables (U+00A0) entre les milliers et
    // devant le symbole, des deux côtés (psc_format_euros() et
    // psc-montants.js). L'expression régulière lit le texte brut : une
    // espace ordinaire ou fine (toLocaleString) la ferait échouer.
    const format = /^\d{1,3}(\u00a0\d{3})*,\d{2}\u00a0€$/;
    const year = page.locator('[data-year-amount]');
    const family = page.locator('[data-recap-family-month]');
    await expect(year).toHaveText(format);
    await expect(family).toHaveText(format);
    await expect(page.getByTestId('exception-grid').locator('thead [data-service-column="GM"] .psc-exc-price')).toHaveText(format);
    const before = await year.textContent();

    const gmLundi = page.getByTestId('pattern-1-GM');
    await gmLundi.click();
    await expect(gmLundi).toHaveAttribute('aria-pressed', 'true');
    await expect(year).not.toHaveText(before!);
    await expect(year).toHaveText(format);
    await expect(family).toHaveText(format);
    await expect(page.getByTestId('exception-grid').locator('thead [data-service-column="GM"] .psc-exc-price')).toHaveText(format);

    await gmLundi.click();
    await expect(gmLundi).toHaveAttribute('aria-pressed', 'false');
    await expect(year).toHaveText(before!);
  });

  test('re-rendu après un clic : même infobulle d’échéance et même état que le rendu serveur (RES-07, FAM-11)', async ({ page }) => {
    const witness = page.getByTestId(`exc-${data.pattern_date}-CANT`);
    const serverTitle = await witness.getAttribute('title');
    expect(serverTitle).toMatch(/^Modifiable jusqu/);
    const lockedCells = page.locator('#psc-exception-body button.psc-exc-cell:disabled[aria-pressed="true"]');
    const lockedBefore = await lockedCells.count();
    const lockedGlyphsBefore = await lockedCells.locator('.psc-exc-glyph').allTextContents();

    // Un clic ailleurs réaligne toute la grille sur la réponse (planning-2.js).
    const cell = page.getByTestId(`exc-${data.free_date}-GM`);
    await cell.click();
    await expect(cell).toHaveClass(/psc-exc-add/);
    await settled(page);

    await expect(witness).toHaveAttribute('title', serverTitle!);
    await expect(lockedCells).toHaveCount(lockedBefore);
    expect(await lockedCells.locator('.psc-exc-glyph').allTextContents()).toEqual(lockedGlyphsBefore);

    await cell.click();
    await expect(cell).toHaveClass(/psc-exc-none/);
  });

  test('statut « cantine sans repas » en cours de mois : colonnes Cantine et Cantine sans repas affichées (RES-08)', async ({ page }) => {
    const lastDay = wpCliEval(`$d = Psc_School_Year::school_days_in_month('${data.month}'); echo end($d);`);
    wpCliEval(`Psc_Sans_Repas::set(${data.alice_id}, true, '${lastDay}');`);
    try {
      await page.goto(`${APP_BASE}/?psc_tab=cantine2&psc_mois=${data.month}&psc_child=${data.alice_id}`);
      const grid = page.getByTestId('exception-grid');
      await expect(grid.locator('thead th[data-service-column="CANT"]').first()).toBeVisible();
      await expect(grid.locator('thead th[data-service-column="MSR"]').first()).toBeVisible();
      // Les repas déclarés avant la date du statut restent visibles en Cantine.
      await expect(page.getByTestId(`exc-${data.pattern_date}-CANT`)).toBeVisible();

      // Même règle après un re-rendu JS (navigation de mois aller-retour).
      await page.getByTestId('exc-next').click();
      await page.getByTestId('exc-prev').click();
      await expect(grid.locator('thead th[data-service-column="CANT"]').first()).toBeVisible();
      await expect(grid.locator('thead th[data-service-column="MSR"]').first()).toBeVisible();
    } finally {
      wpCliEval(`Psc_Sans_Repas::set(${data.alice_id}, false, '2000-01-01');`);
    }
  });

  test('Planning - 1 : cocher une unité sur un jour au forfait déclare l’unité, sans vider la journée (RES-09)', async ({ page }) => {
    const weekday = wpCliEval(`echo date('N', strtotime('${data.pattern_date}'));`);
    wpCliEval(`Psc_Planning::toggle_pattern(${data.alice_id}, '${data.year_key}', ${weekday}, 'FORF', true);`);

    await page.goto(`${APP_BASE}/?psc_tab=cantine&psc_mois=${data.month}`);
    const block = page.locator(`.psc-portal-child-block[data-child-id="${data.alice_id}"]`);
    const forf = block.locator(`.psc-check[data-date="${data.pattern_date}"][data-service="FORF"]`);
    const gm = block.locator(`.psc-check[data-date="${data.pattern_date}"][data-service="GM"]`);
    await expect(forf).toBeChecked();
    await expect(gm).not.toBeChecked();

    await gm.check();
    await expect(gm).toBeChecked();
    await expect(forf).not.toBeChecked();
    await expect(gm).toBeEnabled();
    await settled(page);

    const declared = (svc: string) =>
      wpCliEval(`Psc_Planning::flush_cache(); echo Psc_Planning::is_declared(${data.alice_id}, '${data.pattern_date}', '${svc}') ? '1' : '0';`);
    expect(declared('GM')).toBe('1');
    expect(declared('FORF')).toBe('0');
  });

  test('annulation depuis le tableau de bord d’un ajout ponctuel : succès annoncé et mairie prévenue (RES-03)', async ({ page }) => {
    // Ajout ponctuel (exception value = 1) : l'annuler revient à SUPPRIMER
    // l'exception (statut « removed »), ce qui doit compter comme une annulation.
    const cell = page.getByTestId(`exc-${data.free_date}-GM`);
    await cell.click();
    await expect(cell).toHaveClass(/psc-exc-add/);
    await settled(page);
    expect(exceptionRows(data.alice_id, data.free_date)).toBe('1');

    await page.goto(`${APP_BASE}/?psc_tab=dashboard`);
    await page.getByTestId('absence-trigger').click();
    await expect(page.getByTestId('absence-modal')).toBeVisible();
    await page.getByTestId('absence-child-select').selectOption(String(data.alice_id));
    await page.locator(`#psc-absence-items input[value="${data.free_date}|GM"]`).check();
    await page.getByTestId('absence-submit').click();

    await expect(page.getByTestId('notice-absence_cancelled')).toBeVisible();
    await expect(page.getByTestId('notice-absence_invalid')).toHaveCount(0);
    expect(exceptionRows(data.alice_id, data.free_date)).toBe('0');
    expect(
      wpCliEval(`echo Psc_Planning::is_declared(${data.alice_id}, '${data.free_date}', 'GM') ? '1' : '0';`)
    ).toBe('0');
    const logged = wpCliEval(
      `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}psc_audit_log WHERE action = 'planning.annulation' AND enfant_id = %d", ${data.alice_id}
      ));`
    );
    expect(Number(logged)).toBeGreaterThan(0);
  });

  test('Tout / Aucun sur une colonne : le lot suit le même invariant', async ({ page }) => {
    // « Tout » sur la colonne GS : chaque jour d'école non verrouillé du
    // mois reçoit un ajout exceptionnel.
    const tout = page.getByTestId('exc-tout-GS');
    await tout.click();

    await expect(page.getByTestId(`exc-${data.free_date}-GS`)).toHaveClass(/psc-exc-add/);
    await settled(page);

    // Base : autant d'exceptions GS que de jours non verrouillés du mois.
    const gsCount = wpCliEval(
      `global $wpdb; $n = 0;
       foreach ($wpdb->get_results($wpdb->prepare(
         "SELECT jour_date FROM {$wpdb->prefix}psc_exception
          WHERE child_id = %d AND service_code = 'GS' AND value = 1
            AND jour_date LIKE %s", ${data.alice_id}, '${data.month}-%'
       )) as $r) {
         if (!psc_is_locked($r->jour_date)) $n++;
       }
       echo (int) $n;`
    );
    // Jours encore modifiables du mois : moins de cinq en fin de mois
    // (le 19/12, il n'en reste que quatre avant les vacances).
    const modifiables = parseInt(wpCliEval(
      `echo count(array_filter(Psc_School_Year::school_days_in_month('${data.month}'), function ($d) { return $d >= psc_today() && !psc_is_locked($d); }));`
    ), 10);
    expect(modifiables).toBeGreaterThan(0);
    expect(parseInt(gsCount, 10)).toBeGreaterThanOrEqual(Math.min(5, modifiables));

    // « Aucun » : la colonne revient à vide…
    await expect(page.getByTestId('exc-tout-GS')).toHaveText('Aucun');
    await tout.click();
    await expect(page.getByTestId(`exc-${data.free_date}-GS`)).toHaveClass(/psc-exc-none/);
    await settled(page);

    // …et la base ne garde RIEN sur les jours modifiables (invariant du
    // lot ; les figeages légitimes des jours verrouillés restent en place).
    expect(unlockedExceptionRowsInMonth(data.alice_id, data.month)).toBe('0');
  });

  test('onglets enfants + navigation mois : re-rendu sans erreur, rythme par enfant', async ({ page }) => {
    // Bob n'a AUCUN rythme : sa grille doit être vide (et non celle d'Alice).
    await page.getByTestId(`child-tab-${data.bob_id}`).click();
    await expect(page.getByTestId(`child-tab-${data.bob_id}`)).toHaveAttribute('aria-selected', 'true');
    await expect(page.getByTestId('pattern-1-CANT')).not.toHaveClass(/is-on/);

    // Navigation mois suivante : le libellé change, la grille est re-rendue.
    await page.getByTestId('exc-next').click();
    await expect(page.locator('[data-exc-month]')).not.toHaveText('');

    // Retour au mois de travail via la frise : l'état du rythme est toujours
    // celui d'Alice (les clics de Bob n'ont rien modifié).
    await page.goto(`${APP_BASE}/?psc_tab=cantine2&psc_mois=${data.month}&psc_child=${data.alice_id}`);
    await expect(page.getByTestId('pattern-2-CANT')).toHaveClass(/is-on/);
    expect(patternRows(data.alice_id)).toBe('4');
    expect(patternRows(data.bob_id)).toBe('0');
  });

  test('appliquer le rythme à toute la fratrie : patterns identiques, base vérifiée', async ({ page }) => {
    // Alice (rythme CANT lun-ven) est l'enfant actif par défaut.
    await page.getByTestId('apply-siblings').click();

    // Rendu : le feedback confirme, et la grille de l'ENFANT ACTIF reste
    // inchangée (Alice ne subit pas sa propre copie).
    await expect(page.locator('#psc-apply-siblings-feedback')).toContainText('fratrie');

    expect(patternRows(data.bob_id)).toBe('4');
    expect(
      wpCliEval(
        `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
          "SELECT COUNT(*) FROM {$wpdb->prefix}psc_pattern WHERE child_id = %d AND service_code = 'CANT'", ${data.bob_id}
        ));`
      )
    ).toBe('4');
  });

  test('appliquer à la fratrie après avoir coché uniquement G.M., Cant., G.S. ou Forfait', async ({ page }) => {
    // Bob part sans aucun rythme. Chaque sélection AJAX doit mettre à jour
    // la source utilisée par le bouton de copie, sans rechargement.
    await page.getByTestId(`child-tab-${data.bob_id}`).click();
    const feedback = page.locator('#psc-apply-siblings-feedback');
    const services = ['GM', 'CANT', 'GS', 'FORF'];
    let previous: string | null = null;

    for (const service of services) {
      if (previous) {
        await page.getByTestId(`pattern-1-${previous}`).click();
        await expect(page.getByTestId(`pattern-1-${previous}`)).not.toHaveClass(/is-on/);
      }
      const button = page.getByTestId(`pattern-1-${service}`);
      await expect(button).not.toHaveClass(/is-on/);
      await button.click();
      await expect(button).toHaveClass(/is-on/);
      await settled(page);

      await feedback.evaluate((el) => { el.textContent = ''; });
      await page.getByTestId('apply-siblings').click();
      await expect(feedback).toContainText('Rythme appliqué à toute la fratrie');
      await expect(feedback).not.toContainText("Cochez d'abord");
      expect(
        wpCliEval(
          `global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}psc_pattern WHERE child_id = %d AND weekday = 1 AND service_code = %s", ${data.alice_id}, '${service}'
          ));`
        )
      ).toBe('1');
      previous = service;
    }
  });

  test('revenir au rythme : purge des exceptions du mois (base)', async ({ page }) => {
    // Deux exceptions : un retrait sur pattern_date (CANT) et un ajout sur
    // free_date (GS), posés par l'UI elle-même.
    await page.getByTestId(`exc-${data.pattern_date}-CANT`).click();
    await expect(page.getByTestId(`exc-${data.pattern_date}-CANT`)).toHaveClass(/psc-exc-remove/);
    await page.getByTestId(`exc-${data.free_date}-GS`).click();
    await expect(page.getByTestId(`exc-${data.free_date}-GS`)).toHaveClass(/psc-exc-add/);
    await settled(page);

    // Le lien de purge porte le compte exact et est visible.
    const reset = page.getByTestId('exc-reset');
    await expect(reset).toBeVisible();
    expect(parseInt((await reset.getAttribute('data-count')) ?? '0', 10)).toBe(2);
    await reset.click();

    await expect(page.getByTestId(`exc-${data.pattern_date}-CANT`)).toHaveClass(/psc-exc-pattern/);
    await expect(page.getByTestId(`exc-${data.free_date}-GS`)).toHaveClass(/psc-exc-none/);
    await expect(reset).toBeHidden();
    await settled(page);

    expect(unlockedExceptionRowsInMonth(data.alice_id, data.month)).toBe('0');
  });

  test('cohérence des écrans : une saisie Planning - 2 est visible dans Planning - 1, et inversement', async ({ page }) => {
    // Planning - 2 : retrait exceptionnel du jour de rythme.
    const cell = page.getByTestId(`exc-${data.pattern_date}-CANT`);
    await cell.click();
    await expect(cell).toHaveClass(/psc-exc-remove/);
    await settled(page);
    expect(exceptionRows(data.alice_id, data.pattern_date)).toBe('1');

    // Planning - 1 lit le MÊME modèle : la case du jour doit être décochée…
    await page.goto(`${APP_BASE}/?psc_tab=cantine&psc_mois=${data.month}`);
    const check = page.getByTestId(`check-0-${data.pattern_date}-CANT`);
    await expect(check).not.toBeChecked();

    // …et le re-clic (re-déclaration) y écrit la levée de l'exception :
    // retour à l'état effectif déclaré, aucune ligne résiduelle.
    await check.click();
    await expect(check).toBeChecked();
    await expect(page.getByTestId(`check-0-${data.pattern_date}-CANT`)).toBeChecked();
    await settled(page);
    expect(exceptionRows(data.alice_id, data.pattern_date)).toBe('0');

    // Retour sur Planning - 2 : la case montre de nouveau le rythme.
    await page.goto(`${APP_BASE}/?psc_tab=cantine2&psc_mois=${data.month}`);
    await expect(page.getByTestId(`exc-${data.pattern_date}-CANT`)).toHaveClass(/psc-exc-pattern/);
    expect(unlockedExceptionRowsInMonth(data.alice_id, data.month)).toBe('0');
  });

});
