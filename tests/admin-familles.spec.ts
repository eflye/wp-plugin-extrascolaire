/**
 * Écrans mairie « Fiches familles » et « Enfants » : incohérences relevées
 * par l'audit du 11/12/2026.
 *
 *  - CPT-04 : fiche d'une famille désactivée ouverte par « Éditer » ;
 *    fiche anonymisée ni modifiable ni réactivable, même par POST forgé ;
 *    ajout d'un enfant limité aux familles actives.
 *  - CPT-06 : retours d'erreur fidèles (famille ou enfant introuvable,
 *    code postal invalide qui garde la fiche ouverte).
 *  - CPT-10 : sortie d'un enfant journalisée avec sa famille.
 *  - Droits : un compte sans habilitation « Familles » est refusé.
 *  - Accessibilité : axe sur les deux écrans.
 *
 * Données créées et supprimées par la spec (préfixe « admfam-e2e »).
 */
import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { APP_BASE, ENGINE, CONTAINER } from '../helpers/env';

const WP = '/usr/local/bin/wp-cli.phar';
const PASSWORD = 'AdmFam-E2E-2026';
const ACTIVE = 'admfam-e2e-active@example.test';
const INACTIVE = 'admfam-e2e-inactive@example.test';
const USERS = {
  mairie: { role: 'subscriber', caps: ['psc_manage_families', 'psc_view_audit'] },
  sansdroit: { role: 'subscriber', caps: [] as string[] },
};

function wpEval(php: string): string {
  return execFileSync(
    ENGINE,
    ['exec', CONTAINER, 'php', WP, 'eval', php, '--path=/var/www/html', '--allow-root'],
    { encoding: 'utf8' }
  ).trim().split('\n').pop() ?? '';
}

const login = (name: string): string => `psc-admfam-e2e-${name}`;

function familyId(email: string): number {
  return Number(wpEval(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email=%s",'${email}'));`));
}

function cleanup(): void {
  const logins = Object.keys(USERS).map((name) => `'${login(name)}'`).join(',');
  wpEval(`global $wpdb; require_once ABSPATH.'wp-admin/includes/user.php';
    foreach(array(${logins}) as $l){ $u=get_user_by('login',$l); if($u) wp_delete_user((int)$u->ID); }
    $ids=$wpdb->get_col("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email LIKE 'admfam-e2e-%' OR (email LIKE 'famille-supprimee-%@invalide.local' AND nom IS NULL AND id IN (SELECT parent_id FROM {$wpdb->prefix}psc_invoices WHERE lines_json = 'ADMFAM-E2E'))");
    foreach($ids as $id){
      foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id=%d",$id)) as $cid){ Psc_Admin_Familles::purge_child((int)$cid); }
      $wpdb->delete($wpdb->prefix.'psc_invoices',array('parent_id'=>(int)$id));
      $wpdb->delete($wpdb->prefix.'psc_parents',array('id'=>(int)$id));
    }
    echo 'ok';`);
}

/** Fiche anonymisée telle que la laisse delete_family() quand il reste une facture. */
function seedAnonymized(): number {
  return Number(wpEval(`global $wpdb; $wpdb->insert($wpdb->prefix.'psc_parents',array('email'=>'admfam-e2e-anon@example.test','active'=>1,'created_at'=>current_time('mysql')));
    $id=(int)$wpdb->insert_id;
    $wpdb->insert($wpdb->prefix.'psc_invoices',array('parent_id'=>$id,'mois'=>'2001-01','total'=>0,'lines_json'=>'ADMFAM-E2E','created_at'=>current_time('mysql')));
    $wpdb->update($wpdb->prefix.'psc_parents',Psc_Privacy::anonymized_parent_fields($id),array('id'=>$id));
    echo $id;`));
}

async function loginAs(page: Page, user: string): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(PASSWORD);
  await page.locator('#wp-submit').click();
  await page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'));
}

/** Soumet un formulaire de la page en remplaçant l'identifiant visé (nonce de l'action conservé). */
async function forgeSubmit(page: Page, action: string, id: number, extra: Record<string, string> = {}): Promise<void> {
  await Promise.all([
    page.waitForNavigation(),
    page.evaluate(({ action, id, extra }) => {
      const form = document.querySelector(`input[name="action"][value="${action}"]`)?.closest('form') as HTMLFormElement | null;
      if (!form) throw new Error(`formulaire ${action} absent`);
      (form.querySelector('input[name="id"]') as HTMLInputElement).value = String(id);
      for (const [name, value] of Object.entries(extra)) {
        const input = form.querySelector(`[name="${name}"]`) as HTMLInputElement | null;
        if (input) input.value = value;
      }
      HTMLFormElement.prototype.submit.call(form);
    }, { action, id, extra }),
  ]);
}

test.describe('Écrans Fiches familles et Enfants (audit du 11/12/2026)', () => {
  test.beforeAll(() => {
    cleanup();
    for (const [name, { role, caps }] of Object.entries(USERS)) {
      const grants = caps.map((cap) => `$u->add_cap('${cap}');`).join('');
      wpEval(`$id=wp_insert_user(array('user_login'=>'${login(name)}','user_pass'=>'${PASSWORD}','user_email'=>'${login(name)}@example.test','role'=>'${role}'));
        $u=get_user_by('id',$id); ${grants} echo 'ok';`);
    }
    wpEval(`global $wpdb; $now=current_time('mysql');
      $wpdb->insert($wpdb->prefix.'psc_parents',array('email'=>'${ACTIVE}','nom'=>'AdmFamActive','active'=>1,'created_at'=>$now));
      $pid=(int)$wpdb->insert_id;
      $wpdb->insert($wpdb->prefix.'psc_parents',array('email'=>'${INACTIVE}','nom'=>'AdmFamInactive','active'=>0,'created_at'=>$now));
      $wpdb->insert($wpdb->prefix.'psc_children',array('parent_id'=>$pid,'nom'=>'AdmFamEnfant','prenom'=>'Lou','created_at'=>$now));
      $cid=(int)$wpdb->insert_id; $y=Psc_School_Years::active_id(); if($y) Psc_School_Years::enroll($cid,$y,null,'inscrit');
      echo 'ok';`);
  });

  test.afterAll(() => cleanup());

  test('famille désactivée : « Éditer » ouvre sa fiche, sans consultation de l’espace (CPT-04)', async ({ page }) => {
    await loginAs(page, login('mairie'));
    const id = familyId(INACTIVE);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${id}`);
    await expect(page.locator('#psc-edit-nom')).toHaveValue('AdmFamInactive');
    await expect(page.getByTestId(`impersonate-open-${id}`)).toHaveCount(0);
    const axe = await new AxeBuilder({ page }).include('.wrap').analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);
  });

  test('fiche anonymisée : ni éditable ni réactivable, même par POST forgé (CPT-04)', async ({ page }) => {
    const anonId = seedAnonymized();
    await loginAs(page, login('mairie'));
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents`);
    const row = page.locator('tr', { hasText: `famille-supprimee-${anonId}@invalide.local` });
    await expect(row).toContainText('anonymisée');
    await expect(row.getByRole('button', { name: 'Réactiver' })).toHaveCount(0);
    await expect(row.getByRole('link', { name: 'Éditer' })).toHaveCount(0);

    await forgeSubmit(page, 'psc_toggle_parent', anonId);
    await expect(page).toHaveURL(/psc_msg=anonymized_locked/);
    expect(wpEval(`global $wpdb; echo (int)$wpdb->get_var("SELECT active FROM {$wpdb->prefix}psc_parents WHERE id=${anonId}");`)).toBe('0');

    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${anonId}`);
    await expect(page.locator('#psc-edit-nom')).toHaveCount(0);
    await expect(page.locator('.notice-error')).toContainText('anonymisée');
  });

  test('erreurs : famille introuvable, code postal invalide sur la fiche ouverte (CPT-06)', async ({ page }) => {
    await loginAs(page, login('mairie'));
    const id = familyId(ACTIVE);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_parents&edit=${id}`);
    await page.locator('#psc-edit-cp').evaluate((el: HTMLInputElement) => { el.removeAttribute('pattern'); el.value = '12'; });
    await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
    await expect(page).toHaveURL(/psc_msg=bad_code_postal/);
    await expect(page).toHaveURL(new RegExp(`edit=${id}`));
    await expect(page.locator('#psc-edit-nom')).toBeVisible();

    await forgeSubmit(page, 'psc_edit_parent', 999999999);
    await expect(page).toHaveURL(/psc_msg=not_found/);
    await expect(page.locator('.notice-error')).toContainText('Famille introuvable');
  });

  test('Enfants : familles actives seules, enfant introuvable, sortie journalisée avec la famille (CPT-04, CPT-06, CPT-10)', async ({ page }) => {
    await loginAs(page, login('mairie'));
    const id = familyId(ACTIVE);
    const childId = Number(wpEval(`global $wpdb; echo (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id=%d",${id}));`));
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_children&etat=tous`);
    await expect(page.locator('#psc-parent option', { hasText: ACTIVE })).toHaveCount(1);
    await expect(page.locator('#psc-parent option', { hasText: INACTIVE })).toHaveCount(0);
    await expect(page.locator('thead')).toContainText('Signalement alimentaire');
    const axe = await new AxeBuilder({ page }).include('.wrap').analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);

    await forgeSubmit(page, 'psc_delete_child', 999999999);
    await expect(page).toHaveURL(/psc_msg=child_not_found/);

    test.skip(!wpEval('echo (int) Psc_School_Years::active_id();').match(/^[1-9]/), 'aucune année active sur la stack');
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_children`);
    await forgeSubmit(page, 'psc_mark_child_sorti', childId);
    await expect(page).toHaveURL(/psc_msg=marked_sorti/);
    expect(wpEval(`global $wpdb; echo (int)$wpdb->get_var("SELECT famille_id FROM {$wpdb->prefix}psc_audit_log WHERE action='enfant.sortie' AND enfant_id=${childId} ORDER BY id DESC LIMIT 1");`)).toBe(String(id));
  });

  test('droits : un compte sans habilitation « Familles » ne peut pas désactiver une famille', async ({ page }) => {
    await loginAs(page, login('sansdroit'));
    const id = familyId(ACTIVE);
    const response = await page.request.post(`${APP_BASE}/wp-admin/admin-post.php`, {
      form: { action: 'psc_toggle_parent', id: String(id) },
    });
    expect(response.status()).toBe(403);
    expect(wpEval(`global $wpdb; echo (int)$wpdb->get_var("SELECT active FROM {$wpdb->prefix}psc_parents WHERE id=${id}");`)).toBe('1');
  });
});
