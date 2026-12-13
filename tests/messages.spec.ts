/**
 * Messages aux familles — contrats critiques de diffusion et de traçabilité.
 *
 * L'interface est couverte par Playwright, l'état réel par WP-CLI. Ces tests
 * ciblent surtout les garanties qui ne doivent jamais régresser : ciblage
 * figé, envoi idempotent, HTML filtré et première lecture immuable.
 */
import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { readFormPageUrl } from '../playwright/seed-result';
import { clearMessages, findLatestMessage } from '../helpers/mailpit';
import { APP_BASE } from '../helpers/env';
import { wp } from '../helpers/wp-cli';

const EMAIL = 'messages.e2e@example.test';

function wpEval(php: string): string {
  return wp('eval', php).trim().split('\n').pop() ?? '';
}

function cleanup(): void {
  wpEval(`global $wpdb;
    foreach($wpdb->get_col("SELECT id FROM {$wpdb->prefix}psc_messages WHERE titre LIKE 'MessagesFrontE2E%'") as $mid){Psc_Messages::delete((int)$mid);}
    $pid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_parents WHERE email=%s",'${EMAIL}'));
    if($pid){
      $mids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT message_id FROM {$wpdb->prefix}psc_message_destinataires WHERE family_id=%d",$pid));
      foreach($mids as $mid){Psc_Messages::delete((int)$mid);}
      foreach($wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}psc_children WHERE parent_id=%d",$pid)) as $cid){
        $wpdb->delete($wpdb->prefix.'psc_child_school_years',array('child_id'=>(int)$cid));
        $wpdb->delete($wpdb->prefix.'psc_children',array('id'=>(int)$cid));
      }
      $wpdb->delete($wpdb->prefix.'psc_parents',array('id'=>$pid));
    }
    $wpdb->delete($wpdb->prefix.'psc_parents',array('email'=>'messages-other.e2e@example.test'));
    echo 'ok';`);
}

function seedFamily(): number {
  return Number(wpEval(`global $wpdb;
    $wpdb->insert($wpdb->prefix.'psc_parents',array('email'=>'${EMAIL}','nom'=>'MessagesE2E','prenom'=>'Famille','active'=>1,'onboarding_seen_at'=>current_time('mysql'),'created_at'=>current_time('mysql')));
    $pid=(int)$wpdb->insert_id;
    $wpdb->insert($wpdb->prefix.'psc_children',array('parent_id'=>$pid,'nom'=>'MessagesE2E','prenom'=>'Lou','created_at'=>current_time('mysql')));
    Psc_School_Years::enroll((int)$wpdb->insert_id,Psc_School_Year::administrative_id(),'CE2','inscrit',current_time('mysql'));
    echo $pid;`));
}

function createAndSend(familyId: number, category = 'urgent', title = 'MessagesFrontE2E Alerte', ack = false, notify = false): { id: number; token: string } {
  return JSON.parse(wpEval(`$id=Psc_Messages::save(array(
      'titre'=>'${title}','corps'=>'<p>Texte sûr</p><script>alert(1)</script>',
      'categorie'=>'${category}','statut'=>'brouillon','cible_type'=>'familles',
      'cible_valeur'=>array('family_ids'=>array(${familyId})),
      'canaux'=>array('portail'=>true,'email'=>true,'push'=>${notify ? 'true' : 'false'}),'accuse_requis'=>${ack ? 'true' : 'false'},'auteur_id'=>1));
    Psc_Messages::send($id); global $wpdb;
    $token=$wpdb->get_var($wpdb->prepare("SELECT token FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=%d AND family_id=%d",$id,${familyId}));
    echo wp_json_encode(array('id'=>(int)$id,'token'=>$token));`));
}

async function loginAsFamily(page: import('@playwright/test').Page): Promise<void> {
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

async function loginAsAdmin(page: import('@playwright/test').Page): Promise<void> {
  await page.goto(`${APP_BASE}/wp-login.php`);
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('admin');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**');
}

test.describe('Messages aux familles', () => {
  test.beforeEach(() => cleanup());
  test.afterEach(() => cleanup());

  test('fige le ciblage, filtre le HTML et bloque un second envoi', () => {
    const familyId = seedFamily();
    const message = createAndSend(familyId);
    const state = JSON.parse(wpEval(`global $wpdb; $m=Psc_Messages::get(${message.id});
      $again=Psc_Messages::send(${message.id});
      echo wp_json_encode(array(
        'status'=>$m->statut,'body'=>$m->corps,
        'recipients'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=${message.id}"),
        'duplicate'=>is_wp_error($again)
      ));`));
    expect(state.status).toBe('envoye');
    expect(state.body).toContain('<p>Texte sûr</p>');
    expect(state.body).not.toContain('<script');
    expect(state.recipients).toBe(1);
    expect(state.duplicate).toBe(true);
  });

  test('un lien e-mail valide affiche uniquement le message et inscrit la première lecture', async ({ page }) => {
    const familyId = seedFamily();
    const message = createAndSend(familyId);
    await page.goto(`${APP_BASE}/?psc_msg=${message.id}&t=${message.token}`);
    await expect(page.getByRole('heading', { name: 'MessagesFrontE2E Alerte' })).toBeVisible();
    await expect(page.getByText('Texte sûr')).toBeVisible();
    await expect(page.locator('.psc-portal-sidebar')).toHaveCount(0);

    const first = wpEval(`global $wpdb; echo $wpdb->get_var("SELECT vu_le FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=${message.id}");`);
    expect(first).not.toBe('');
    await page.reload();
    const second = wpEval(`global $wpdb; echo $wpdb->get_var("SELECT vu_le FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=${message.id}");`);
    expect(second).toBe(first);
  });

  test('un jeton invalide ne modifie aucune preuve de lecture', async ({ page }) => {
    const familyId = seedFamily();
    const message = createAndSend(familyId, 'information');
    await page.goto(`${APP_BASE}/?psc_msg=${message.id}&t=jeton-invalide`);
    const seen = wpEval(`global $wpdb; echo (string)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=${message.id} AND vu_le IS NOT NULL");`);
    expect(seen).toBe('0');
  });

  test('exemplaire de la mairie : un seul par envoi, sans lien de famille, selon le réglage', async ({ page }) => {
    const familyId = seedFamily();
    // Réglage : deux cases, décochées d'office, enregistrées avec les autres réglages.
    wpEval("delete_option('psc_copie_mairie_menu'); delete_option('psc_copie_mairie_messages'); echo 'ok';");
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);
    const caseMessages = page.getByLabel('Recevoir un exemplaire des messages envoyés aux familles par e-mail (Communication)');
    const caseMenu = page.getByLabel('Recevoir un exemplaire du menu de la semaine envoyé aux familles');
    await expect(caseMessages).not.toBeChecked();
    await expect(caseMenu).not.toBeChecked();
    await caseMessages.check();
    await caseMessages.press('Enter');
    await page.waitForLoadState('load');
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_settings`);
    await expect(page.getByLabel('Recevoir un exemplaire des messages envoyés aux familles par e-mail (Communication)')).toBeChecked();
    await expect(page.getByLabel('Recevoir un exemplaire du menu de la semaine envoyé aux familles')).not.toBeChecked();
    expect(wpEval("echo (int) get_option('psc_copie_mairie_messages').'/'.(int) get_option('psc_copie_mairie_menu');")).toBe('1/0');

    const envoi = (canalEmail: boolean) => JSON.parse(wpEval(`$mails=array();
      add_filter('pre_wp_mail', function($n,$a) use (&$mails){ $mails[]=array('to'=>is_array($a['to'])?implode(',',$a['to']):$a['to'],'message'=>$a['message']); return true; }, 10, 2);
      $old=get_option('psc_mairie_email',''); update_option('psc_mairie_email','messages-mairie.e2e@example.test');
      $id=Psc_Messages::save(array('titre'=>'MessagesFrontE2E Copie','corps'=>'<p>Texte de la copie</p>','categorie'=>'information','statut'=>'brouillon','cible_type'=>'familles',
        'cible_valeur'=>array('family_ids'=>array(${familyId})),'canaux'=>array('portail'=>true,'email'=>${canalEmail ? 'true' : 'false'}),'auteur_id'=>1));
      Psc_Messages::send($id); $again=Psc_Messages::send($id);
      if (${canalEmail ? 'true' : 'false'}) { Psc_Messages::process_email_batch($id); Psc_Messages::resend_unread($id); Psc_Messages::process_email_batch($id); }
      update_option('psc_mairie_email',$old); global $wpdb;
      $token=(string)$wpdb->get_var($wpdb->prepare("SELECT token FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=%d",$id));
      $copies=array_values(array_filter($mails,function($m){ return $m['to']==='messages-mairie.e2e@example.test'; }));
      echo wp_json_encode(array('copies'=>count($copies),'familles'=>count($mails)-count($copies),'again'=>is_wp_error($again),
        'note'=>$copies && strpos($copies[0]['message'],'Exemplaire de la mairie')!==false && strpos($copies[0]['message'],'1 famille')!==false,
        'texte'=>$copies && strpos($copies[0]['message'],'Texte de la copie')!==false,
        'jeton'=>$copies && $token!=='' && strpos($copies[0]['message'],$token)!==false));`));

    // Réglage actif : un exemplaire, même après un second envoi refusé et une relance aux familles.
    expect(envoi(true)).toEqual({ copies: 1, familles: 2, again: true, note: true, texte: true, jeton: false });
    // Message diffusé au portail seulement : aucun e-mail, donc aucun exemplaire.
    expect(envoi(false)).toMatchObject({ copies: 0, familles: 0 });
    // Réglage coupé : les familles reçoivent leur mail, pas la mairie.
    wpEval("update_option('psc_copie_mairie_messages', 0); echo 'ok';");
    expect(envoi(true)).toMatchObject({ copies: 0, familles: 2 });
    wpEval("delete_option('psc_copie_mairie_messages'); delete_option('psc_copie_mairie_menu'); wp_clear_scheduled_hook('psc_send_message_emails'); echo 'ok';");
  });

  test('le second parent reçoit la diffusion par e-mail, à part, pas celui d’une autre famille (COM-09)', () => {
    const familyId = seedFamily();
    const result = JSON.parse(wpEval(`global $wpdb;
      $wpdb->update($wpdb->prefix.'psc_parents',array('second_parent_email'=>'messages-second.e2e@example.test'),array('id'=>${familyId}));
      $wpdb->insert($wpdb->prefix.'psc_parents',array('email'=>'messages-other.e2e@example.test','second_parent_email'=>'messages-other-second.e2e@example.test','nom'=>'Autre','prenom'=>'Famille','active'=>1,'created_at'=>current_time('mysql')));
      $other=(int)$wpdb->insert_id;
      update_option('psc_copie_mairie_messages', 0);
      $mails=array();
      add_filter('pre_wp_mail', function($n,$a) use (&$mails){ $mails[]=is_array($a['to'])?implode(',',$a['to']):$a['to']; return true; }, 10, 2);
      $id=Psc_Messages::save(array('titre'=>'MessagesFrontE2E Second parent','corps'=>'<p>Info</p>','categorie'=>'urgent','statut'=>'brouillon','cible_type'=>'familles',
        'cible_valeur'=>array('family_ids'=>array(${familyId})),'canaux'=>array('portail'=>true,'email'=>true),'auteur_id'=>1));
      Psc_Messages::send($id); Psc_Messages::process_email_batch($id);
      $statut=$wpdb->get_var($wpdb->prepare("SELECT email_statut FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=%d",$id));
      $wpdb->delete($wpdb->prefix.'psc_parents',array('id'=>$other));
      delete_option('psc_copie_mairie_messages'); wp_clear_scheduled_hook('psc_send_message_emails');
      sort($mails);
      echo wp_json_encode(array('mails'=>$mails,'statut'=>$statut));`));
    // Un e-mail par parent (aucun ne voit l'adresse de l'autre), rien pour l'autre foyer.
    expect(result.mails).toEqual([EMAIL, 'messages-second.e2e@example.test'].sort());
    expect(result.statut).toBe('envoye');
  });

  test('diffusion : réponses dirigées vers la mairie, pied et émetteur cohérents (COM-18)', async ({ page }) => {
    const familyId = seedFamily();
    const mail = JSON.parse(wpEval(`update_option('psc_copie_mairie_messages', 0);
      $old=get_option('psc_mairie_email',''); update_option('psc_mairie_email','messages-mairie.e2e@example.test');
      $mails=array();
      add_filter('pre_wp_mail', function($n,$a) use (&$mails){ $mails[]=$a; return true; }, 10, 2);
      $id=Psc_Messages::save(array('titre'=>'MessagesFrontE2E Pied','corps'=>'<p>Info</p>','categorie'=>'information','statut'=>'brouillon','cible_type'=>'familles',
        'cible_valeur'=>array('family_ids'=>array(${familyId})),'canaux'=>array('portail'=>true,'email'=>true),'auteur_id'=>1));
      Psc_Messages::send($id); Psc_Messages::process_email_batch($id);
      Psc_Mailer::send_login_link('${EMAIL}', home_url('/'));
      update_option('psc_mairie_email',$old); delete_option('psc_copie_mairie_messages'); wp_clear_scheduled_hook('psc_send_message_emails');
      $headers=implode("\\n",(array)$mails[0]['headers']);
      echo wp_json_encode(array('id'=>(int)$id,'emetteur'=>psc_emetteur_label(),
        'reply_to'=>strpos($headers,'Reply-To: messages-mairie.e2e@example.test')!==false,
        'from'=>strpos($headers,'From: '.psc_emetteur_label().' <')!==false,
        'pied_mairie'=>strpos($mails[0]['message'],'Vos réponses à cet e-mail parviennent à la mairie')!==false,
        'pied_ne_pas'=>strpos($mails[0]['message'],'ne pas y répondre')!==false,
        'autre_ne_pas'=>isset($mails[1]) && strpos($mails[1]['message'],'ne pas y répondre')!==false,
        'entete'=>strpos($mails[0]['message'],esc_html(psc_emetteur_label()))!==false));`));
    expect(mail).toMatchObject({ reply_to: true, from: true, pied_mairie: true, pied_ne_pas: false, autre_ne_pas: true, entete: true });

    // Même libellé dans l'espace famille, sur le message ouvert.
    await loginAsFamily(page);
    await page.goto(`${readFormPageUrl()}${readFormPageUrl().includes('?') ? '&' : '?'}psc_tab=messages&message_id=${mail.id}`);
    await expect(page.locator('.psc-message-open-meta small')).toContainText(`${mail.emetteur} · `);
  });

  test('ne relance pas par e-mail un message diffusé uniquement au portail', () => {
    const familyId = seedFamily();
    const count = wpEval(`$id=Psc_Messages::save(array('titre'=>'Portail seul','corps'=>'<p>Info</p>','categorie'=>'information','statut'=>'brouillon','cible_type'=>'familles','cible_valeur'=>array('family_ids'=>array(${familyId})),'canaux'=>array('portail'=>true,'email'=>false,'push'=>false),'auteur_id'=>1)); Psc_Messages::send($id); echo Psc_Messages::resend_unread($id);`);
    expect(count).toBe('0');
  });

  test('refuse une diffusion sans destinataire et rend la programmation au brouillon (COM-08)', () => {
    const state = JSON.parse(wpEval(`$data=array('titre'=>'MessagesFrontE2E Sans cible','corps'=>'<p>Info</p>','categorie'=>'information','statut'=>'brouillon','cible_type'=>'familles','cible_valeur'=>array('family_ids'=>array()),'canaux'=>array('portail'=>true,'email'=>true,'push'=>false),'auteur_id'=>1);
      $id=Psc_Messages::save($data); $r=Psc_Messages::send($id);
      $data['statut']='programme'; $data['date_envoi_prevue']=wp_date('Y-m-d H:i:s', time()-60); $data['titre']='MessagesFrontE2E Sans cible programmé';
      $sid=Psc_Messages::save($data); Psc_Messages::send_scheduled();
      echo wp_json_encode(array('code'=>is_wp_error($r)?$r->get_error_code():'', 'statut'=>Psc_Messages::get($id)->statut, 'programme'=>Psc_Messages::get($sid)->statut));`));
    expect(state).toEqual({ code: 'psc_message_no_target', statut: 'brouillon', programme: 'brouillon' });
  });

  test('message envoyé : options enregistrées et relance réservée à l’e-mail (COM-07)', async ({ page }) => {
    const familyId = seedFamily();
    const portalOnly = Number(wpEval(`$id=Psc_Messages::save(array('titre'=>'MessagesFrontE2E Portail seul','corps'=>'<p>Info</p>','categorie'=>'information','statut'=>'brouillon','cible_type'=>'familles','cible_valeur'=>array('family_ids'=>array(${familyId})),'canaux'=>array('portail'=>true,'email'=>false,'push'=>false),'auteur_id'=>1)); Psc_Messages::send($id); echo (int)$id;`));
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_edit&id=${portalOnly}`);
    await expect(page.locator('.notice-info')).toContainText('l’autorisation de réponse des familles');
    await page.locator('[data-testid="message-allow-replies"]').check();
    await page.locator('[data-message-action="pin"]').click();
    await page.waitForURL(/psc_msg=options_saved/);
    await expect(page.locator('.notice-success')).toContainText('Options enregistrées.');
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_stats&id=${portalOnly}`);
    await expect(page.locator('input[name="action"][value="psc_resend_message"]')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('E-mail délivré');

    const withEmail = createAndSend(familyId, 'information', 'MessagesFrontE2E Avec e-mail');
    wpEval(`global $wpdb; $wpdb->update($wpdb->prefix.'psc_message_destinataires',array('email_statut'=>'envoye'),array('message_id'=>${withEmail.id})); echo 'ok';`);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_stats&id=${withEmail.id}`);
    await expect(page.locator('table.wp-list-table')).toContainText('E-mail accepté');
    await page.getByRole('button', { name: /non-lecteur/ }).click();
    await page.waitForURL(/psc_msg=resent/);
    wpEval("wp_clear_scheduled_hook('psc_send_message_emails'); echo 'ok';");
  });

  test('suivi : « Relancer les échecs » ne renvoie qu’aux familles en échec, à côté du rappel aux non-lecteurs (COM-10)', async ({ page }) => {
    const familyId = seedFamily();
    const message = createAndSend(familyId, 'information', 'MessagesFrontE2E Échec');
    // Aucun échec : pas de bouton.
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_stats&id=${message.id}`);
    await expect(page.getByTestId('message-retry-failures')).toHaveCount(0);

    // E-mail refusé par le serveur d'envoi : le lot de la diffusion est
    // traité avec un wp_mail() en échec (sinon il resterait en file et
    // partirait en plus de la relance). Si WP-Cron l'a déjà envoyé,
    // l'échec est posé à la main : le bouton apparaît, avec le décompte.
    wpEval(`add_filter('pre_wp_mail', '__return_false'); update_option('psc_copie_mairie_messages', 0);
      Psc_Messages::process_email_batch(${message.id});
      delete_option('psc_copie_mairie_messages'); wp_clear_scheduled_hook('psc_send_message_emails');
      global $wpdb; $wpdb->update($wpdb->prefix.'psc_message_destinataires',array('email_statut'=>'echec','email_erreur'=>'Échec wp_mail'),array('message_id'=>${message.id})); echo 'ok';`);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_stats&id=${message.id}`);
    const retry = page.getByTestId('message-retry-failures');
    await expect(retry).toHaveText('Relancer 1 échec d’envoi');
    await expect(page.getByRole('button', { name: /non-lecteur/ })).toBeVisible();
    const axe = await new AxeBuilder({ page }).include('.psc-messages-admin').analyze();
    expect(axe.violations.map((v) => v.id)).toEqual([]);

    // Relance : seule la famille en échec repart ; l'écran le confirme.
    await retry.click();
    await page.waitForURL(/psc_msg=retried/);
    await expect(page.locator('.notice-success')).toContainText('Les e-mails en échec sont renvoyés.');
    const mails = JSON.parse(wpEval(`$mails=array(); add_filter('pre_wp_mail', function($n,$a) use (&$mails){ $mails[]=$a['to']; return true; }, 10, 2);
      update_option('psc_copie_mairie_messages', 0);
      Psc_Messages::process_email_batch(${message.id});
      delete_option('psc_copie_mairie_messages'); wp_clear_scheduled_hook('psc_send_message_emails');
      global $wpdb; echo wp_json_encode(array('mails'=>count($mails),'statut'=>$wpdb->get_var("SELECT email_statut FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=${message.id}")));`));
    // WP-Cron peut avoir déjà traité la relance pendant la navigation : au
    // plus un e-mail ici, et la famille est servie (l'exactitude du nombre
    // d'envois est vérifiée par bin/verify-message-emails.php).
    expect(mails.mails).toBeLessThanOrEqual(1);
    expect(mails.statut).toBe('envoye');

    // Plus d'échec : le bouton disparaît, une seconde soumission ne renvoie rien.
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_stats&id=${message.id}`);
    await expect(page.getByTestId('message-retry-failures')).toHaveCount(0);
    expect(wpEval(`echo Psc_Messages::relancer_echecs(${message.id});`)).toBe('0');
  });

  test('relance des échecs : refusée sans le droit de gérer les messages (COM-10)', async ({ request }) => {
    const familyId = seedFamily();
    const message = createAndSend(familyId, 'information', 'MessagesFrontE2E Échec droits');
    wpEval(`global $wpdb; $wpdb->update($wpdb->prefix.'psc_message_destinataires',array('email_statut'=>'echec'),array('message_id'=>${message.id})); echo 'ok';`);
    // Requête anonyme, sans nonce : rien ne repart.
    await request.post(`${APP_BASE}/wp-admin/admin-post.php`, { form: { action: 'psc_retry_message_failures', id: String(message.id) } });
    const statut = wpEval(`global $wpdb; echo $wpdb->get_var("SELECT email_statut FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=${message.id}"); wp_clear_scheduled_hook('psc_send_message_emails');`);
    expect(statut).toBe('echec');
  });

  test('respecte l’ordre demandé dans le menu du back-office (réorganisation par sections)', () => {
    // Slug + libellé (nettoyé du markup des intitulés de section) de
    // chaque entrée du sous-menu, dans l'ordre d'enregistrement — les
    // entrées cachées (menu_title vide : personnes autorisées, passage
    // d'année...) sont filtrées, elles ne font pas partie de la structure
    // demandée.
    const entries: Array<{ slug: string; label: string }> = JSON.parse(wpEval(`wp_set_current_user(1); do_action('admin_menu'); global $submenu;
      $out = array();
      foreach ($submenu['psc_dashboard'] as $item) {
        $label = trim(html_entity_decode(wp_strip_all_tags((string) $item[0]), ENT_QUOTES));
        if ($label === '') continue;
        $out[] = array('slug' => $item[2], 'label' => $label);
      }
      echo wp_json_encode(array_values($out));`));

    const slugs = entries.map((e) => e.slug);
    // La bulle de comptage (demandes en attente, échanges non lus) suit le
    // libellé et dépend de ce que les scénarios précédents ont laissé, à
    // 60 s de cache près : seule la structure du menu est contrôlée ici.
    const labels = entries.map((e) => e.label.replace(/\s+\d+$/, ''));

    expect(slugs).toEqual([
      'psc_dashboard',
      'psc-section-cantine', 'psc_inscriptions', 'psc_menus', 'psc_supplier_orders',
      'psc-section-communication', 'psc_conversations', 'psc_messages', 'psc_email_templates',
      'psc-section-facturation', 'psc_factures', 'psc_comptes_familles',
      'psc-section-familles', 'psc_requests', 'psc_parents', 'psc_children', 'psc_assurances',
      'psc-section-configuration', 'psc_school_calendar_v2', 'psc_settings', 'psc_maintenance', 'psc_audit',
    ]);
    expect(labels).toEqual([
      'Tableau de bord',
      'Cantine & garderie', 'Présences déclarées', 'Menus', 'Commande fournisseur',
      'Communication', 'Échanges familles', 'Messages aux familles', "Modèles d'e-mails",
      'Facturation', 'Factures', 'État des comptes',
      'Familles', "Demandes d'inscription", 'Fiches familles', 'Enfants', 'Assurances scolaires',
      'Administration', 'Année scolaire', 'Réglages', 'Maintenance', "Journal d'audit",
    ]);
  });

  test('laisse les canaux e-mail et navigateur décochés sur un nouveau message', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_edit`);
    await expect(page.locator('input[name="canal_email"]')).not.toBeChecked();
    await expect(page.locator('input[name="canal_push"]')).not.toBeChecked();
  });

  test('aperçu : une balise collée sans éditeur visuel n’est jamais exécutée (SIN-05)', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_edit`);
    // Sans TinyMCE (éditeur visuel désactivé dans le profil), l'aperçu lit la zone de texte brute.
    await page.locator('#psc_message_body-html').click();
    await page.evaluate(() => { (window as unknown as { tinymce?: unknown }).tinymce = undefined; });
    await page.locator('#psc_message_body').fill('<img src="x" onerror="window.__pscSin05 = 1">Bonjour <b>les familles</b>');
    await expect(page.locator('#psc-preview-body')).toHaveText('Bonjour les familles');
    await page.waitForTimeout(300);
    expect(await page.evaluate(() => (window as unknown as { __pscSin05?: number }).__pscSin05)).toBeUndefined();
  });

  test('publie deux messages consécutifs sans faux doublon', async ({ page }) => {
    await loginAsAdmin(page);
    for (const suffix of ['Premier', 'Deuxième']) {
      await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_edit`);
      await page.locator('#psc-message-title').fill(`MessagesFrontE2E ${suffix}`);
      await page.locator('#psc_message_body-html').click();
      await page.locator('#psc_message_body').fill('<p>Message successif</p>');
      await page.locator('[data-message-action="send"]').click();
      await expect(page.locator('#psc-send-confirm')).toBeVisible();
      await page.locator('#psc-send-confirm-button').click();
      await page.waitForURL('**/wp-admin/admin.php?page=psc_messages&psc_msg=sent');
    }
    expect(wpEval(`global $wpdb; echo (string)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}psc_messages WHERE titre IN ('MessagesFrontE2E Premier','MessagesFrontE2E Deuxième') AND statut='envoye'");`)).toBe('2');
  });

  test('« M’envoyer un test » enregistre le brouillon et garde la saisie (COM-01)', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_edit`);
    await page.locator('#psc-message-title').fill('MessagesFrontE2E Essai');
    await page.locator('#psc_message_body-html').click();
    await page.locator('#psc_message_body').fill('<p>Texte de l’essai</p>');
    await page.locator('[data-message-action="test"]').click();
    await page.waitForURL(/psc_msg=test_sent/);
    expect(new URL(page.url()).searchParams.get('id')).not.toBe('0');
    await expect(page.locator('#psc-message-title')).toHaveValue('MessagesFrontE2E Essai');
    expect(wpEval(`global $wpdb; echo (string)$wpdb->get_var("SELECT statut FROM {$wpdb->prefix}psc_messages WHERE titre='MessagesFrontE2E Essai'");`)).toBe('brouillon');
  });

  test('garde la saisie après une erreur de validation (COM-01)', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${APP_BASE}/wp-admin/admin.php?page=psc_message_edit`);
    await page.locator('#psc-message-title').fill('MessagesFrontE2E Sans texte');
    await page.locator('[data-message-action="draft"]').click();
    await page.waitForURL(/psc_msg=psc_message_required/);
    await expect(page.locator('.notice-error:not([hidden])')).toContainText('Le titre et le message sont obligatoires.');
    await expect(page.locator('#psc-message-title')).toHaveValue('MessagesFrontE2E Sans texte');
    // La saisie n'est réaffichée qu'une fois.
    await page.reload();
    await expect(page.locator('#psc-message-title')).toHaveValue('');
  });

  test('ne remonte au navigateur que les messages ayant ce canal activé', async ({ page }) => {
    const familyId = seedFamily();
    await loginAsFamily(page);
    await page.goto(`${readFormPageUrl()}${readFormPageUrl().includes('?') ? '&' : '?'}psc_tab=messages`);
    await expect(page.locator('.psc-browser-notification-toggle')).toBeVisible();
    createAndSend(familyId, 'information', 'MessagesFrontE2E Sans notification');
    createAndSend(familyId, 'information', 'MessagesFrontE2E Avec notification', false, true);
    const payload = await page.evaluate(async () => {
      const config = (window as typeof window & { PSC_MESSAGE_NOTIFICATIONS: { ajaxUrl: string; nonce: string; parentNonce: string } }).PSC_MESSAGE_NOTIFICATIONS;
      const body = new URLSearchParams({ action: 'psc_message_notifications', nonce: config.nonce, parent_nonce: config.parentNonce });
      const response = await fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() });
      return response.json();
    });
    expect(payload.success).toBe(true);
    expect(payload.data.messages.map((message: { title: string }) => message.title)).toEqual(['MessagesFrontE2E Avec notification']);
  });

  test('intègre le digest compact et décrémente le badge à l’ouverture', async ({ page }) => {
    const familyId = seedFamily();
    createAndSend(familyId, 'information', 'MessagesFrontE2E Information très longue qui doit rester sur une seule ligne sans casser la mise en page du tableau de bord');
    createAndSend(familyId, 'cantine', 'MessagesFrontE2E Cantine');
    createAndSend(familyId, 'evenement', 'MessagesFrontE2E Événement');
    await page.setViewportSize({ width: 1440, height: 900 });
    await loginAsFamily(page);

    const digest = page.getByTestId('dashboard-messages');
    await expect(digest).toBeVisible();
    expect((await digest.boundingBox())!.height).toBeLessThanOrEqual(160);
    await expect(digest.locator('.psc-dashboard-message-digest>a')).toHaveCount(3);
    await expect(page.getByTestId('portal-nav-messages').locator('.psc-message-nav-badge')).toHaveText('3');
    expect(await page.locator('.psc-portal-subtitle--messages').evaluate((el) => getComputedStyle(el).marginBottom)).toBe('18px');
    const cardsBox = await page.locator('.psc-portal-cards').boundingBox();
    expect(cardsBox!.y).toBeLessThan(900);

    const first = digest.locator('.psc-dashboard-message-digest>a').first();
    const href = await first.getAttribute('href');
    expect(href).toContain('psc_tab=messages');
    expect(href).toContain('message_id=');
    await first.click();
    await expect(page.getByTestId('portal-section-messages')).toBeVisible();
    await expect(page.getByTestId('portal-nav-messages').locator('.psc-message-nav-badge')).toHaveText('2');
    await expect(page.locator('.psc-message-transparency>div')).toHaveText(/Lu le \d{2}\/\d{2}/);

    for (const width of [900, 600]) {
      await page.setViewportSize({ width, height: 900 });
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    }
    const listBox = await page.locator('.psc-message-list').boundingBox();
    const articleBox = await page.locator('.psc-message-open').boundingBox();
    expect(articleBox!.y).toBeGreaterThan(listBox!.y);
  });

  test('masque le digest sans message et retire une urgence après lecture', async ({ page }) => {
    const familyId = seedFamily();
    await loginAsFamily(page);
    await expect(page.getByTestId('dashboard-messages')).toHaveCount(0);

    createAndSend(familyId, 'urgent', 'MessagesFrontE2E Fermeture urgente', true);
    await page.goto(readFormPageUrl());
    const block = page.getByTestId('dashboard-messages');
    await expect(block.locator('.psc-dashboard-message-urgent')).toBeVisible();
    expect((await block.boundingBox())!.height).toBeLessThanOrEqual(160);
    await block.locator('.psc-dashboard-message-urgent a').click();
    await expect(page.locator('.psc-message-ack')).toBeVisible();
    await page.locator('.psc-message-ack').click();
    await expect(page.locator('.psc-message-ack-sent')).toContainText('Accusé de lecture envoyé le');
    await page.goto(readFormPageUrl());
    await expect(page.locator('.psc-dashboard-message-urgent')).toHaveCount(0);
    await expect(page.getByTestId('portal-nav-messages').locator('.psc-message-nav-badge')).toHaveCount(0);
  });

  test('refuse en 403 le message d’une autre famille sans marquer sa lecture', async ({ page }) => {
    seedFamily();
    const otherId = Number(wpEval(`global $wpdb; $wpdb->insert($wpdb->prefix.'psc_parents',array('email'=>'messages-other.e2e@example.test','nom'=>'Autre','prenom'=>'Famille','active'=>1,'created_at'=>current_time('mysql'))); echo $wpdb->insert_id;`));
    const foreign = createAndSend(otherId, 'information', 'MessagesFrontE2E Étranger');
    await loginAsFamily(page);
    const response = await page.goto(`${readFormPageUrl()}${readFormPageUrl().includes('?') ? '&' : '?'}psc_tab=messages&message_id=${foreign.id}`);
    expect(response?.status()).toBe(403);
    expect(wpEval(`global $wpdb; echo (string)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}psc_message_destinataires WHERE message_id=${foreign.id} AND vu_le IS NOT NULL");`)).toBe('0');
    wpEval(`global $wpdb; Psc_Messages::delete(${foreign.id}); $wpdb->delete($wpdb->prefix.'psc_parents',array('id'=>${otherId})); echo 'ok';`);
  });
});
