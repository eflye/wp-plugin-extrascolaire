# Audit du 11/12/2026 — E-mails, diffusions et échanges

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre lu en entier (9 classes, 10 gabarits, 2 scripts) et recoupé avec les helpers, la documentation et les scripts de vérification ; aucun test ni outil d'analyse n'a été lancé, tous les constats viennent de la lecture du code. Le socle est sain : contrôle de propriété dans la clause WHERE côté famille, consultation mairie en lecture seule, file Psc_Envois idempotente, horloges cohérentes (heure du site pour diffusions et échanges, UTC interne pour les envois), réglages de communication tous lus et enregistrés, modèles d'e-mails tous utilisés. Les défauts se concentrent sur les chemins d'erreur et les effets de bord : saisie perdue sur l'écran d'édition d'un message (« M'envoyer un test », erreurs de validation), pièce jointe d'une réponse écartée sans message, codes d'erreur sans libellé (limite de fréquence), notice de succès affichée sur une erreur côté échanges mairie, et nettoyage des accusés de lecture qui remettra d'anciens messages en « non lu » à partir de l'été 2028. S'y ajoutent des libellés et pages de documentation qui contredisent le comportement réel (signalement alimentaire, « veille 9 h », recopie du texte par défaut), une seconde file d'envoi propre aux diffusions sans reprise, et de la duplication dans Psc_Mailer. Non couvert : templates/email/supplier-order.php, les expéditeurs hors périmètre (Psc_Menus, Psc_Invoices, Psc_School_Calendar, lus seulement aux points d'appel), psc-messages.css, et la vérification à l'exécution des scénarios décrits. Aucune page de documentation mairie ne décrit les écrans « Messages aux familles » et « Échanges familles ».

## Constats retenus (18)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [COM-01](#com-01) | haute | incohérence | M | confirmé | Édition d'un message : la saisie est perdue après « M'envoyer un test » et après toute erreur de validation |
| [COM-03](#com-03) | haute | incohérence | M | confirmé | Pièce jointe d'un échange : refus ou échec de stockage silencieux à la réponse, traité différemment à la création |
| [COM-02](#com-02) | moyenne | incohérence | M | confirmé | Le nettoyage des accusés de lecture remet les anciennes diffusions en « non lu » (badge et alerte « Urgent ») ; les diffusions ne sont jamais purgées |
| [COM-04](#com-04) | moyenne | incohérence | S | confirmé | Échanges côté famille : codes d'erreur sans libellé (limite de fréquence, session expirée) et brouillon perdu |
| [COM-05](#com-05) | moyenne | incohérence | S | confirmé | Échanges côté mairie : notice de succès « Action effectuée. » affichée aussi pour les erreurs, saisie perdue |
| [COM-06](#com-06) | moyenne | incohérence | S | confirmé | Notification d'échange : un message écrit dans les 15 minutes qui suivent une notification n'est jamais annoncé |
| [COM-07](#com-07) | moyenne | incohérence | S | confirmé | Message envoyé : libellés d'édition et de relance qui contredisent le comportement |
| [COM-08](#com-08) | moyenne | incohérence | S | confirmé | Une diffusion sans destinataire passe à « envoyé » et devient non modifiable |
| [COM-09](#com-09) | moyenne | incohérence | M | confirmé | Destinataires des e-mails aux familles : le second parent ne reçoit que les notifications d'échange |
| [COM-10](#com-10) | moyenne | redondance | L | confirmé | Deux files d'envoi : les diffusions restent hors Psc_Envois, sans reprise ni relance des seuls échecs |
| [COM-12](#com-12) | moyenne | incohérence | S | confirmé | « Annuler un repas — modifiable jusqu'à la veille 9 h » : délai écrit en dur, contredit par le délai réglable |
| [COM-11](#com-11) | basse | incohérence | S | confirmé | Signalement alimentaire : l'e-mail à la mairie et la note du modèle annoncent un détail qui n'existe plus |
| [COM-13](#com-13) | basse | incohérence | S | confirmé | Échange clos : le serveur rouvre sur réponse de la famille, l'écran et la documentation disent l'inverse |
| [COM-14](#com-14) | basse | incohérence | S | confirmé | Documentation contredite par le code : recopie du texte des échanges, liste des modèles, tâches ponctuelles |
| [COM-15](#com-15) | basse | redondance | M | non vérifié | Psc_Mailer : fragments HTML recopiés au lieu des aides existantes |
| [COM-16](#com-16) | basse | code mort | S | non vérifié | Constantes, paramètres et valeurs de retour jamais utilisés ; requêtes et blocs en double |
| [COM-17](#com-17) | basse | incohérence | S | non vérifié | Écarts à la convention d'horodatage d'AGENTS §4.1 : suivi des envois en UTC, année du pied d'e-mail par date() |
| [COM-18](#com-18) | basse | incohérence | S | non vérifié | Petites contradictions de libellés : compteur de titre, « 72 heures », « ne pas répondre », nom de l'expéditeur |

<a id="com-01"></a>

### COM-01 — Édition d'un message : la saisie est perdue après « M'envoyer un test » et après toute erreur de validation

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-messages-admin.php:119-127`, `includes/class-psc-messages-admin.php:142-149`, `includes/class-psc-messages-admin.php:115`, `templates/admin-messages-edit.php:3`, `assets/js/psc-messages-admin.js:45-57`

**Constat.** handle_test() envoie l'essai à partir du POST sans rien enregistrer, puis redirige vers l'écran d'édition avec l'identifiant posté. Pour un nouveau message (id 0), le formulaire se recharge vide ; pour un brouillon existant, les modifications non enregistrées disparaissent. Même effet pour toute erreur de validation à l'enregistrement, à la programmation ou à l'envoi d'un nouveau message (titre vide, date de programmation absente, pièce jointe refusée) : finish_save() et handle_send() redirigent vers id=0 sans conserver le texte. Côté famille, les échanges conservent au contraire un brouillon par transient (Psc_Conversations_Frontend::redirect_conversation_error).

**Preuve.** class-psc-messages-admin.php:121-126 « $data = self::posted_data('brouillon'); $message = (object) $data; … $ok = Psc_Mailer::send_family_message($message, $recipient, true); self::redirect_edit($data['id'], $ok ? 'test_sent' : 'test_failed'); » ; :143 « if (is_wp_error($result)) self::redirect_edit(isset($_POST['id']) ? absint($_POST['id']) : 0, $result->get_error_code()); » ; admin-messages-edit.php:3 « $m = $message ?: (object) array('id'=>0,'titre'=>'','corps'=>'' … ». Le script ne valide rien avant l'envoi (psc-messages-admin.js:54-57).

**Correction proposée.** Dans handle_test(), enregistrer d'abord le brouillon (Psc_Messages::save) et rediriger vers son identifiant ; sur erreur de validation, conserver la saisie (transient par utilisateur, comme les échanges) et la réinjecter dans le gabarit. Ajouter un scénario Playwright « test puis contenu toujours présent ».

**Contre-vérification (confirmé).** Le défaut existe tel que décrit : handle_test() (includes/class-psc-messages-admin.php:119-127) construit l'essai à partir du POST sans appeler Psc_Messages::save(), puis redirect_edit($data['id'], ...) ; pour un nouveau message l'id vaut 0, page_edit() (:229) relit Psc_Messages::get(0) = null et le gabarit retombe sur l'objet vide (templates/admin-messages-edit.php:3). finish_save() (:142-145) et handle_send() (:115) redirigent de même sans rien conserver, et le script soumet par $form[0].submit() sans aucune validation (assets/js/psc-messages-admin.js:54-57), ce qui contourne aussi la validation HTML5 ; le champ titre n'a d'ailleurs pas d'attribut required. Aucun contrôle amont, aucune décision de la feuille de route ni aucun test ne couvre ce cas (tests/messages-echanges-securite.spec.ts:151 ne vérifie que l'affichage de la notice test_sent). Gravité haute maintenue : « écrire puis M'envoyer un test » est le parcours naturel de la secrétaire et il efface tout le texte d'un nouveau message. La correction proposée est correcte ; attention toutefois, enregistrer le brouillon dans handle_test() échouera sur titre ou corps vide (psc_message_required, class-psc-messages.php:75), d'où la nécessité de la conservation de saisie par transient dans tous les cas.

<a id="com-03"></a>

### COM-03 — Pièce jointe d'un échange : refus ou échec de stockage silencieux à la réponse, traité différemment à la création

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-conversations-frontend.php:348-361`, `includes/class-psc-conversations-frontend.php:394-401`, `includes/class-psc-conversations.php:55-58`, `includes/class-psc-conversations-frontend.php:363-366`

**Constat.** À la création, un fichier refusé (type, taille, contenu) renvoie la famille au formulaire avec un message d'erreur. À la réponse, le même fichier refusé est simplement ignoré : le message part sans pièce jointe et l'écran affiche « Message envoyé. ». Dans les deux formulaires, un échec de store_attachment() ('failed') est ignoré de la même façon. Trois cas voisins : (1) create_by_family() appelle reply() sans transmettre $attachment quand un échange existe déjà pour la diffusion, le fichier déjà déplacé est perdu ; (2) le fichier est stocké avant la validation du texte, donc une erreur de corps, de sujet ou de doublon laisse un orphelin sur disque jusqu'au balayage à 395 jours ; (3) la mairie reçoit « ci-joint mon attestation » sans document.

**Preuve.** class-psc-conversations-frontend.php:396-400 « $check = Psc_Conversations::validate_attachment($_FILES['piece_jointe']); if ($check === true) { $stored = Psc_Conversations::store_attachment(...); if (is_array($stored)) $attachment = $stored; } » (aucune branche d'erreur), à comparer à :348-351 « if ($attachment_check !== true) { self::redirect_conversation_error(... 'conversation_attachment_' . $attachment_check ...); } » ; class-psc-conversations.php:57 « $result = self::reply((int) $existing->id, 'famille', $corps); ».

**Correction proposée.** Factoriser le traitement de la pièce jointe (validation, stockage, erreur) dans une méthode commune aux deux handlers ; rediriger avec conversation_attachment_\* quand la validation ou le stockage échoue ; passer $attachment à reply() ligne 57 ; ne stocker le fichier qu'après validation du texte, ou le supprimer si l'écriture échoue.

**Contre-vérification (confirmé).** Confirmé à la lecture : handle_reply() ignore sans branche d'erreur un fichier refusé ou un échec de stockage (includes/class-psc-conversations-frontend.php:394-401) puis redirige avec conversation_sent (:407), alors que handle_create() renvoie conversation_attachment_\* (:348-351) ; dans les deux handlers un retour 'failed' de store_attachment() (includes/class-psc-conversations.php:683,687) est avalé par le seul test is_array() (:360, :399). Aucun contrôle côté client ne compense : le script du gabarit se borne à afficher le nom du fichier (templates/frontend-conversations.php:140-146). Les trois cas voisins sont exacts : reply() appelé sans $attachment (class-psc-conversations.php:57), fichier déplacé avant sanitize_body()/is_duplicate() (:163-165) donc orphelin jusqu'au balayage sweep_orphan_attachments(). Le cas (1) est toutefois marginal, data_for_family() redirigeant déjà vers l'échange existant (class-psc-conversations-frontend.php:69-74) : il ne survient qu'avec un onglet resté ouvert. Gravité haute maintenue : une photo de téléphone de plus de 5 Mo jointe à une réponse part sans document avec « Message envoyé. ». La correction proposée est correcte et complète.

<a id="com-02"></a>

### COM-02 — Le nettoyage des accusés de lecture remet les anciennes diffusions en « non lu » (badge et alerte « Urgent ») ; les diffusions ne sont jamais purgées

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-messages.php:226-238`, `includes/class-psc-messages.php:266-274`, `includes/class-psc-messages-frontend.php:82-89`, `includes/class-psc-frontend.php:738-743`, `templates/frontend-messages.php:12`, `documentation/familles/messages.md:9`, `includes/helpers/retention.php:23-84`

**Constat.** cleanup_receipts() remet vu_le à NULL pour les messages des années closes depuis plus d'un an. Or « non lu » se déduit partout de vu_le IS NULL sans borne de date : unread_count_for_family(), for_family() et urgent_for_family() relisent tous les messages envoyés, toutes années confondues. Après le nettoyage, chaque famille encore présente retrouvera donc ses anciens messages en non lu (pastille de l'onglet Messages, compteur du tableau de bord) et le dernier message « Urgent » de l'époque réapparaîtra en role="alert". La relecture recrée ensuite un accusé qui ne sera plus jamais nettoyé, le marqueur psc_receipts_cleaned_until ayant dépassé l'année. Par ailleurs aucune purge ne supprime les diffusions elles-mêmes (absentes de psc_retention_policies()), alors que l'écran et la documentation annoncent « conservées toute l'année scolaire ». Les messages envoyés entre deux années scolaires échappent au nettoyage (BETWEEN date_debut AND date_fin). Défaut latent : la fonctionnalité date du 10/09/2026, premier effet à l'été 2028.

**Preuve.** class-psc-messages.php:234 « SET d.vu_le=NULL,d.vu_canal=NULL,d.accuse_le=NULL WHERE m.date_envoi BETWEEN %s AND %s » ; :268 « WHERE d.family_id=%d AND m.statut='envoye' AND d.vu_le IS NULL » (aucun filtre d'année) ; class-psc-messages-frontend.php:85 « if ($message->categorie !== 'urgent' || $message->vu_le) continue; » ; frontend-messages.php:12 « Les annonces du service périscolaire, conservées toute l’année scolaire. » ; bin/verify-rgpd.php:434-452 ne contrôle que le nombre de requêtes, pas l'effet côté famille.

**Correction proposée.** Borner l'affichage et les compteurs côté famille à l'année scolaire active (ou à date_envoi >= début de l'année active), ou distinguer « accusé effacé » de « non lu » (colonne ou exclusion des messages antérieurs au marqueur). Décider avec la mairie d'une purge des diffusions anciennes et l'inscrire dans psc_retention_policies() (point d'arrêt schéma si une colonne est ajoutée).

**Contre-vérification (confirmé).** Vérifié : cleanup_receipts() remet vu_le, vu_canal et accuse_le à NULL (includes/class-psc-messages.php:234) alors que unread_count_for_family() (:268), for_family() (:273), push_for_family() (:286-287) et urgent_for_family() (includes/class-psc-messages-frontend.php:82-89) déduisent « non lu » de vu_le IS NULL sans aucune borne de date ; le badge (includes/class-psc-frontend.php:738-743) et l'alerte role="alert" (templates/partials/dashboard-messages.php:26) en découlent, et les notifications navigateur (ajax_notifications, class-psc-messages-frontend.php:54) seraient aussi concernées, ce que le constat ne mentionne pas. mark_seen() (:243) recrée ensuite un accusé que le marqueur psc_receipts_cleaned_until (:236) empêche de renettoyer, et bin/verify-rgpd.php:437-452 neutralise les UPDATE et ne compte que les requêtes. L'absence de purge des diffusions est exacte (seuls delete() manuel :339-343 et l'effacement par famille class-psc-privacy.php:429 suppriment) mais elle était déjà relevée (docs/audits/2026-10-14-audit.md:251, conservation « illimitée ») et recoupe le point ouvert P1-08 de docs/feuille-de-route.md:64 ; ce n'est pas un choix assumé inscrit en section 6. Gravité ramenée à moyenne : l'effet est certain mais ne se produira qu'un an après la fin de l'année 2026-2027 (été 2028), sans perte de données ; il reste gênant (ancien message « Urgent » réaffiché en alerte). La correction proposée est pertinente ; borner à l'année active doit aussi couvrir push_for_family() et le cas des messages envoyés hors bornes d'année.

<a id="com-04"></a>

### COM-04 — Échanges côté famille : codes d'erreur sans libellé (limite de fréquence, session expirée) et brouillon perdu

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-conversations-frontend.php:354`, `includes/class-psc-conversations-frontend.php:387-392`, `includes/class-psc-conversations-frontend.php:339`, `includes/class-psc-conversations-frontend.php:377`, `templates/frontend-conversations.php:15`, `templates/frontend-conversations.php:24`

**Constat.** Les deux handlers émettent le code « conversation_rate_limited », mais la table des messages du gabarit ne connaît que « psc_conversation_rate_limited ». Une famille qui atteint la limite (5 nouveaux échanges par jour, 10 messages par heure) revient donc sur l'écran sans aucun message : rien n'est envoyé et rien ne l'indique. À la réponse, le texte saisi est en plus perdu, le brouillon n'étant mémorisé que pour les WP_Error. Le code « conversation_auth » (session ou nonce invalide) n'a de libellé nulle part : il n'apparaît que dans ces deux lignes sur tout le dépôt.

**Preuve.** class-psc-conversations-frontend.php:354 « redirect_conversation_error(..., 'conversation_rate_limited', ...) » et :389 « 'psc_msg' => 'conversation_rate_limited' » ; frontend-conversations.php:15 « 'psc_conversation_rate_limited' => __('Trop de messages envoyés récemment : réessayez un peu plus tard.' ...) » ; grep « conversation_auth » : seulement class-psc-conversations-frontend.php:339 et :377.

**Correction proposée.** Aligner les codes (émettre psc_conversation_rate_limited ou renommer la clé), ajouter un libellé pour conversation_auth dans la table du portail, mémoriser le brouillon de réponse aussi sur le refus de fréquence. Couvrir par un test Playwright du cas « limite atteinte ».

**Contre-vérification (confirmé).** Les deux handlers émettent bien 'conversation_rate_limited' (includes/class-psc-conversations-frontend.php:354 et :389) alors que la table du gabarit ne connaît que 'psc_conversation_rate_limited' (templates/frontend-conversations.php:15) ; $error_message reste vide (:24) et ni le bloc de réponse (:58) ni celui de création (:169) n'affichent quoi que ce soit, la table du portail (templates/frontend-portal.php:112-175) ne contenant pas non plus ce code. À la réponse le brouillon n'est mémorisé que pour un WP_Error (:404-406), donc perdu sur le refus de fréquence ; à la création il est en revanche conservé par redirect_conversation_error() (:443), nuance que le constat formule correctement. 'conversation_auth' n'a effectivement aucun libellé, mais ce n'est pas propre aux échanges : tous les autres handlers famille émettent 'auth' (class-psc-frontend-profil.php:38, class-psc-frontend-pickup.php:47, class-psc-frontend-reinscription.php:45) qui n'a pas davantage de libellé dans frontend-portal.php ni frontend-guest.php ; le sous-point est donc un défaut transversal plutôt qu'une incohérence des échanges. Gravité moyenne maintenue (limites rarement atteintes, mais non-envoi totalement silencieux) ; pour le test Playwright proposé, psc_rate_limit() est désactivé en environnement local/development (includes/helpers/throttle.php:22-25) et devra être forcé par le filtre psc_rate_limit_enabled.

<a id="com-05"></a>

### COM-05 — Échanges côté mairie : notice de succès « Action effectuée. » affichée aussi pour les erreurs, saisie perdue

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-conversation.php:7`, `templates/admin-conversations-list.php:6`, `includes/class-psc-conversations-admin.php:104-107`, `includes/class-psc-conversations-admin.php:137-140`

**Constat.** Les deux gabarits affichent une notice verte dès que psc_msg est présent, quel que soit son contenu. Or handle_reply() et handle_create() y placent le code de l'erreur (psc_conversation_body, _sujet, _duplicate, _db, _family). Sur la liste, psc_msg n'est posé que par le chemin d'erreur de handle_create() : la notice de succès n'y apparaît donc que lorsque la création a échoué. Le texte saisi n'est pas réaffiché. Les écrans Messages utilisent, eux, une table code vers notice (Psc_Messages_Admin::notices(), PRA-05).

**Preuve.** admin-conversation.php:7 et admin-conversations-list.php:6 « &lt;?php if (!empty($_GET['psc_msg'])): ?>&lt;div class="notice notice-success is-dismissible">&lt;p>&lt;?php esc_html_e('Action effectuée.' ...) » ; class-psc-conversations-admin.php:105 « 'psc_msg' => $result->get_error_code() » ; :138 « array('page' => 'psc_conversations', 'psc_new_family' => $family_id, 'psc_msg' => $result->get_error_code()) ».

**Correction proposée.** Créer Psc_Conversations_Admin::notices() (conversation_sent, conversation_closed, conversation_reopened en succès ; codes psc_conversation_\* en erreur) et l'afficher par psc_admin_notice_map() ; conserver sujet et texte sur erreur.

**Contre-vérification (confirmé).** Les deux gabarits affichent la notice verte « Action effectuée. » dès que psc_msg est non vide (templates/admin-conversation.php:7, templates/admin-conversations-list.php:6), et handle_reply() comme handle_create() y placent le code d'erreur (includes/class-psc-conversations-admin.php:105 et :138). La recherche sur tout le dépôt confirme que :138 est le seul endroit qui pose psc_msg sur la page psc_conversations : la notice de succès de la liste n'apparaît donc que sur un échec de création. Atténuation réelle : les champs portent required et maxlength (admin-conversation.php:65, admin-conversations-list.php:25,37,41), si bien que les erreurs de corps et de sujet sont presque toujours arrêtées par le navigateur ; restent surtout le doublon sous 30 secondes (class-psc-conversations.php:614-625, où le premier envoi a en réalité réussi), la famille inactive et l'erreur de base. Gravité moyenne conservée, plutôt dans le bas de la fourchette : un message non enregistré peut être annoncé comme effectué, sans réaffichage de la saisie. La correction proposée (table de notices via psc_admin_notice_map(), comme Psc_Messages_Admin::notices()) est adaptée.

<a id="com-06"></a>

### COM-06 — Notification d'échange : un message écrit dans les 15 minutes qui suivent une notification n'est jamais annoncé

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-conversations.php:509-513`, `includes/class-psc-conversations.php:525-539`

**Constat.** notify() abandonne sans se reprogrammer quand la dernière notification date de moins de 15 minutes. Le regroupement annoncé ne vaut que pour les messages écrits avant le premier e-mail (T+60 s). Exemple : la mairie répond à 10 h 00 (e-mail à 10 h 01), la famille lit à 10 h 05, la mairie complète à 10 h 08 ; l'événement de 10 h 09 sort sans rien envoyer et plus rien n'est planifié. La famille n'est jamais prévenue du second message, et si la recopie du texte est activée son e-mail ne contient que le premier. Le test tests/conversations.spec.ts:389-400 vérifie l'absence de second e-mail, pas son rattrapage.

**Preuve.** class-psc-conversations.php:535 « if ($notified_at && $notified_at > wp_date('Y-m-d H:i:s', time() - $interval)) return; » (aucun wp_schedule_single_event dans cette branche) ; :510-511 planification unique à time() + MINUTE_IN_SECONDS.

**Correction proposée.** Dans la branche « trop tôt », reprogrammer psc_conversation_notify à l'échéance (dernière notification + intervalle) au lieu de sortir ; has_unread() évitera l'envoi si le destinataire a lu entre-temps.

**Contre-vérification (confirmé).** notify() sort sans rien replanifier quand la dernière notification date de moins de l'intervalle (includes/class-psc-conversations.php:535), et schedule_notify() ne pose qu'un événement unique à T+60 s (:509-513) ; la recherche de psc_conversation_notify et de \*_notifie_le sur tout le dépôt ne montre aucun autre déclencheur, ni remise à zéro de la date à la lecture, ni tâche de rattrapage (seul le hook includes/class-psc-conversations-admin.php:13). Un message écrit entre T+1 min et T+15 min après une notification n'est donc jamais annoncé si le destinataire a déjà lu le premier ; s'il ne l'a pas lu, il le découvrira en ouvrant l'échange, mais l'e-mail avec recopie du texte ne contient que le premier message. Le test tests/conversations.spec.ts:389-403 fige l'absence de second e-mail sans vérifier de rattrapage, et rien dans la feuille de route n'en fait un choix assumé (le commentaire :515-524 parle seulement de regroupement). Le défaut vaut aussi côté mairie (famille qui complète sa demande), où la liste des échanges non lus dans l'administration limite l'impact. Gravité moyenne maintenue ; la correction proposée (replanifier à dernière notification + intervalle, has_unread() filtrant ensuite) est correcte.

<a id="com-07"></a>

### COM-07 — Message envoyé : libellés d'édition et de relance qui contredisent le comportement

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-messages-edit.php:7`, `templates/admin-messages-edit.php:19`, `templates/admin-messages-edit.php:22`, `includes/class-psc-messages-admin.php:88-95`, `includes/class-psc-messages-admin.php:178`, `includes/class-psc-messages-admin.php:135-140`, `includes/class-psc-messages-admin.php:182`, `includes/class-psc-messages.php:325-334`, `templates/admin-messages-stats.php:9`, `templates/admin-messages-stats.php:12`

**Constat.** (1) Pour un message envoyé, l'écran annonce « seul son épinglage peut encore être modifié » et le bouton s'appelle « Enregistrer l'épinglage », mais la case « Autoriser les familles à répondre » reste active et handle_save() l'enregistre. (2) Après cet enregistrement, la notice affichée est « Brouillon enregistré. ». (3) « Relancer les N non-lecteurs » est proposé pour tous les messages ; resend_unread() ne fait rien si le canal e-mail n'était pas coché, et handle_resend() affiche pourtant toujours « Relance envoyée aux familles qui n'ont pas lu le message ». (4) Le suivi affiche « E-mail délivré » pour email_statut = 'envoye', alors que le glossaire précise qu'un envoi accepté n'est pas un envoi délivré, et il affiche le code brut de vu_canal.

**Preuve.** admin-messages-edit.php:7 « Ce message a été envoyé : seul son épinglage peut encore être modifié. » contre :19 « name="reponses_autorisees" … &lt;?php checked($m->reponses_autorisees); ?> » (sans disabled) et class-psc-messages-admin.php:92 « 'reponses_autorisees' => !empty($_POST['reponses_autorisees']) » puis :94 « self::finish_save($result, 'saved'); » avec :178 « 'saved' => array('success', __('Brouillon enregistré.' ...)) » ; class-psc-messages.php:329 « if (!$message || empty($channels['email'])) return 0; » contre class-psc-messages-admin.php:138-139 (redirection inconditionnelle psc_msg=resent).

**Correction proposée.** Renommer la notice et le bouton (« Options enregistrées »), mentionner la réponse des familles dans l'avertissement ; masquer « Relancer » quand le canal e-mail est absent ou qu'il n'y a aucun non-lecteur, et choisir la notice d'après le retour de resend_unread() ; remplacer « E-mail délivré » par « E-mail accepté » et traduire vu_canal.

**Contre-vérification (confirmé).** Les quatre points sont exacts. (1) templates/admin-messages-edit.php:7 annonce « seul son épinglage » et :22 « Enregistrer l'épinglage », alors que la case reponses_autorisees (:19) n'a pas de disabled et que handle_save() l'enregistre (class-psc-messages-admin.php:88-94 ; Psc_Messages::save() l'accepte explicitement, class-psc-messages.php:62-66). (2) finish_save($result, 'saved') renvoie « Brouillon enregistré. » (:178) pour un message envoyé. (3) Le bouton de relance est affiché sans condition (admin-messages-stats.php:9-11, y compris « Relancer 0 non-lecteur »), resend_unread() rend 0 sans e-mail (class-psc-messages.php:329) et handle_resend() ignore ce retour (:138-139) : la notice de succès est fausse pour un message « portail seul » (cas couvert par tests/messages.spec.ts:170). (4) admin-messages-stats.php:12 affiche « E-mail délivré » pour email_statut='envoye', contraire à documentation/glossaire.md:75-77, et esc_html($r->vu_canal) sort le code brut (portail/email/push). Aucune décision de la feuille de route ne couvre ces libellés ; la correction proposée est adaptée (l'export CSV, class-psc-messages-admin.php:255, sort aussi vu_canal brut).

<a id="com-08"></a>

### COM-08 — Une diffusion sans destinataire passe à « envoyé » et devient non modifiable

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-messages.php:157-179`, `includes/class-psc-messages.php:128-129`, `includes/class-psc-messages.php:141`, `assets/js/psc-messages-admin.js:46-60`

**Constat.** send() ne vérifie pas que le ciblage produit au moins une famille. « Familles précises » sans sélection, une école ou un service sans inscrit, ou l'absence d'année active donnent zéro destinataire : le message passe quand même à « envoye », l'écran affiche « Message envoyé. » et il ne peut plus être corrigé. Le bouton « Envoyer à 0 famille » et la boîte de confirmation ne bloquent pas non plus.

**Preuve.** class-psc-messages.php:163-167 « $targets = self::resolve_targets(...); foreach ($targets as $family_id) { ... } $updated = $wpdb->update(psc_table('messages'), array('statut' => 'envoye', ... » sans test de $targets ; :129 « if (!$year) return array(); » ; :141 « $ids = $value['family_ids']; if (!$ids) return array(); » ; :63 « Un message envoyé ne peut plus être modifié. ».

**Correction proposée.** Dans send(), ROLLBACK et WP_Error « psc_message_no_target » quand $targets est vide, avec sa notice dans Psc_Messages_Admin::notices() ; désactiver le bouton d'envoi côté JS quand le compteur vaut 0.

**Contre-vérification (confirmé).** send() n'a aucun test sur $targets avant de passer le message à « envoye » (class-psc-messages.php:163-169) ; resolve_targets() rend bien un tableau vide sans année active (:129), sans famille sélectionnée (:141) ou si les familles choisies n'ont aucun enfant inscrit (:130) ; handle_send() redirige alors vers « Message envoyé. » (class-psc-messages-admin.php:114-116) et ni le bouton ni la boîte de confirmation ne bloquent (assets/js/psc-messages-admin.js:30, 46-60). Aucun garde-fou en amont ni décision assumée trouvés. Atténuation : le résumé de confirmation affiche « 0 famille » et le message reste supprimable. La correction est incomplète sur deux points : send_scheduled() (class-psc-messages.php:205-209) ignore le retour de send(), donc un message programmé sans destinataire resterait « programme » et serait retenté chaque heure sans que personne ne le voie ; et handle_send() redirige avec $data['id'] (0 pour un nouveau message, :115) alors que le brouillon vient d'être créé, ce qui afficherait l'erreur sur un formulaire vide.

<a id="com-09"></a>

### COM-09 — Destinataires des e-mails aux familles : le second parent ne reçoit que les notifications d'échange

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-mailer.php:988-991`, `includes/class-psc-messages.php:184-189`, `includes/class-psc-menus.php:573-579`, `includes/class-psc-invoices.php:911`, `includes/class-psc-messages-admin.php:220-221`

**Constat.** send_conversation_notification() écrit au titulaire et au second parent, chacun avec son jeton de connexion. Tous les autres envois aux familles (diffusions, y compris « Urgent », menus, fermetures, factures) ne visent que parents.email : la recherche de second_parent_email dans les expéditeurs ne renvoie que class-psc-mailer.php:989-990. Un second parent habilité à se connecter reçoit donc « la mairie vous a répondu » mais pas le message urgent. La tuile « Sans e-mail valide » ne compte elle aussi que le titulaire. La documentation ne l'énonce que pour les menus (profil-paiement.md:23).

**Preuve.** class-psc-mailer.php:989-990 « if (!empty($family->second_parent_email) && is_email($family->second_parent_email) ...) { $emails[] = $family->second_parent_email; } » ; class-psc-messages.php:184 « SELECT d.\*,p.email FROM … message_destinataires d LEFT JOIN … parents p ON p.id=d.family_id » ; class-psc-menus.php:575 « if (!is_email($parent->email)) return new WP_Error('adresse_invalide' ...) ».

**Correction proposée.** Faire trancher la règle par la mairie (qui reçoit quoi), puis la porter par une fonction unique des adresses d'un foyer selon le type d'envoi, utilisée par Psc_Mailer et les expéditeurs ; documenter le choix dans documentation/familles/messages.md.

**Contre-vérification (confirmé).** Le fait est exact : dans les expéditeurs, second_parent_email n'est lu qu'en class-psc-mailer.php:989-990 (send_conversation_notification) ; les diffusions joignent seulement p.email (class-psc-messages.php:184), les menus testent $parent->email (class-psc-menus.php:575), et la tuile « sans e-mail valide » ne lit que parents.email (class-psc-messages-admin.php:220-221). Aucune décision de docs/feuille-de-route.md §6 ni d'AGENTS.md ne fixe qui reçoit quoi ; seul le cas des menus est documenté comme envoyé « à l'adresse de connexion du titulaire » (documentation/familles/profil-paiement.md:23), donc assumé pour ce seul type d'envoi. L'impact est borné : le second parent voit les diffusions dans le portail (session au niveau du foyer), seul le canal e-mail lui manque, ce qui compte surtout pour la catégorie urgente. Faire trancher la mairie avant de coder est la bonne correction, d'autant que la règle de confidentialité entre responsables (AGENTS §2.2) et la facture par foyer (§2.1) rendent le choix non trivial pour les factures.

<a id="com-10"></a>

### COM-10 — Deux files d'envoi : les diffusions restent hors Psc_Envois, sans reprise ni relance des seuls échecs

**Gravité** : moyenne · **Catégorie** : redondance · **Effort** : L · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P2-04 (section 3) liste les envois passés par la file sans citer les diffusions ; « Observation post-déploiement (messages) » (section 2) demande seulement de surveiller les erreurs wp_mail

**Emplacements** : `includes/class-psc-messages.php:171`, `includes/class-psc-messages.php:181-203`, `includes/class-psc-messages.php:325-334`, `includes/class-psc-envois.php:196-212`, `includes/class-psc-envois.php:264-276`, `documentation/installation/taches-planifiees.md:22`

**Constat.** Psc_Messages garde sa propre mécanique (message_destinataires.email_statut : non_envoye, envoye, echec ; événement psc_send_message_emails), redondante avec Psc_Envois (a_envoyer, accepte, echec) et moins sûre. Il n'y a pas de réclamation atomique de ligne. Il n'y a pas de reprise : le lot ne se reprogramme qu'en fin de process_email_batch(), donc un processus interrompu laisse des lignes non_envoye qu'aucune tâche ne reprend (psc_envois_reprise ignore cette table). Il n'y a pas de relance des seuls échecs : resend_unread() remet à non_envoye toutes les familles qui n'ont pas lu, y compris celles dont l'e-mail est déjà parti, qui le reçoivent une seconde fois. La documentation ne décrit la reprise que pour menus, factures et commandes.

**Preuve.** class-psc-messages.php:201-202 « $remaining = ... email_statut=%s', $message_id, 'non_envoye')); if ($remaining) wp_schedule_single_event(time() + 30, 'psc_send_message_emails', ...) » (seul point de reprogrammation) ; :330 « SET email_statut='non_envoye',email_erreur=NULL WHERE message_id=%d AND vu_le IS NULL » ; à comparer à class-psc-envois.php:205-208 (seules les lignes ECHEC sont remises en file) et :267-272 (reprise des a_envoyer anciens).

**Correction proposée.** Enregistrer un expéditeur « message » dans Psc_Envois::sender() (deliver relit le destinataire et son jeton) et remplacer process_email_batch() et resend_unread() par lancer() et relancer_echecs() ; conserver vu_le dans message_destinataires. À défaut, ajouter une reprise des non_envoye anciens et une relance limitée à email_statut = 'echec'.

**Contre-vérification (confirmé).** La double mécanique existe : process_email_batch() lit les lignes non_envoye sans réclamation et ne se reprogramme qu'en fin de lot (class-psc-messages.php:184-202), aucune autre tâche ne reprend ces lignes (seules occurrences de non_envoye : :184, :201, :330 ; Psc_Envois::reprendre() ne lit que psc_envois, class-psc-envois.php:264-276), et documentation/installation/taches-planifiees.md:22 ne couvre que menus, factures et commandes. La feuille de route (P2-04, ligne 72) ne liste comme reste hors file que l'annulation de cantine d'une classe : les diffusions ne sont pas déjà suivies. Nuance : le renvoi aux familles dont l'e-mail est déjà parti n'est pas un défaut mais l'objet même de « Relancer les non-lecteurs » (rappel) ; le vrai manque est l'absence de relance limitée aux échecs et de reprise des lignes abandonnées, que seul ce rappel global rattrape aujourd'hui. La correction principale est donc erronée sur un point : remplacer resend_unread() par relancer_echecs() supprimerait le rappel des non-lecteurs ; il faut garder les deux (nouveau lot pour le rappel, relance des échecs à part), et l'ajout d'un type « message » à psc_envois touche au schéma (validation préalable, AGENTS §3.1).

<a id="com-12"></a>

### COM-12 — « Annuler un repas — modifiable jusqu'à la veille 9 h » : délai écrit en dur, contredit par le délai réglable

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : RES-04.

**Emplacements** : `templates/frontend-conversations.php:292`, `includes/helpers/lock.php:44-58`, `includes/helpers/lock.php:75-79`, `includes/class-psc-mailer.php:353-358`

**Constat.** L'encart « Plus rapide sans écrire » du formulaire « Écrire à la mairie » annonce une modification possible « jusqu'à la veille 9 h ». Le verrou réel est psc_lock_hours() : réglable par année scolaire, 48 heures par défaut, compté depuis 00 h 00 du jour de service (soit l'avant-veille à minuit par défaut). Aucune règle « veille 9 h » n'existe ailleurs dans le code. L'e-mail récapitulatif utilise, lui, la valeur réelle.

**Preuve.** frontend-conversations.php:292 « esc_html_e('modifiable jusqu’à la veille 9 h dans Planning' ...) » ; lock.php:53 « $h = (int) get_option('psc_lock_hours', 48); » et :78 « return $day->getTimestamp() - (psc_lock_hours() \* HOUR_IN_SECONDS); » ; class-psc-mailer.php:356 « Vous pouvez modifier votre planning jusqu'à %d heures avant chaque jour concerné. ».

**Correction proposée.** Construire le libellé à partir de psc_lock_hours() (même formulation que l'e-mail récapitulatif) ou retirer la mention du délai.

**Contre-vérification (confirmé).** templates/frontend-conversations.php:292 est la seule occurrence de « veille 9 h » dans includes/, templates/, assets/js/ et documentation/ ; le verrou réel est psc_lock_hours() (includes/helpers/lock.php:44-58, réglable par année dans templates/admin-annees.php:91, 48 h par défaut) compté depuis 00 h 00 du jour de service (lock.php:75-79). « Veille 9 h » ne serait juste que pour un délai réglé à 15 heures ; avec la valeur par défaut, l'échéance tombe deux jours plus tôt. L'e-mail récapitulatif (class-psc-mailer.php:353-358) et documentation/familles/planning.md:34 utilisent bien le délai réel. L'impact est concret : une famille qui se fie à cet encart tente d'annuler un repas déjà verrouillé et reste facturée. La correction proposée (libellé construit sur psc_lock_hours(), ou retrait de la mention quand le délai vaut 0) est adaptée.

<a id="com-11"></a>

### COM-11 — Signalement alimentaire : l'e-mail à la mairie et la note du modèle annoncent un détail qui n'existe plus

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-mailer.php:410-437`, `includes/class-psc-email-templates.php:118`, `documentation/configuration/modeles-emails.md:22`, `templates/admin-children.php:96`, `includes/class-psc-frontend-enfants.php:97`, `includes/class-psc-frontend-enfants.php:155`, `includes/class-psc-requests.php:1103`

**Constat.** Depuis la décision « cantine sans repas » (RGPD-10), la famille ne transmet qu'un signalement booléen et la fiche enfant n'affiche que « Signalement alimentaire : échange à prévoir ». L'e-mail envoyé à la mairie dit pourtant « Une information de santé a été ajoutée ou modifiée. Consultez la fiche enfant dans le backoffice pour lire le détail ». La note du modèle affirme que « la description saisie par la famille » est ajoutée automatiquement. La documentation nomme encore le modèle « Alerte mairie — allergies alimentaires (PAI) », alors que son libellé est « Signalement alimentation — échange à prévoir ». Les paramètres $allergies et $previous de notify_food_allergy() ne sont plus lus : les trois appelants passent '' et null.

**Preuve.** class-psc-mailer.php:429 « esc_html(__('Une information de santé a été ajoutée ou modifiée. Consultez la fiche enfant dans le backoffice pour lire le détail après authentification.' ...)) » ; class-psc-email-templates.php:118 « 'note' => __('La description saisie par la famille et les coordonnées de contact sont ajoutées automatiquement.' ...) » ; admin-children.php:96 n'affiche que « Signalement alimentaire : échange à prévoir » ; class-psc-frontend-enfants.php:155 « Psc_Mailer::notify_food_allergy($parent, $child_id, '', null); ».

**Correction proposée.** Réécrire l'encadré (« La famille demande un échange : aucun détail n'est enregistré ») et la note du modèle, corriger le libellé dans la documentation, ramener la signature à notify_food_allergy($parent, $child_id) et mettre à jour les trois appels.

**Contre-vérification (confirmé).** Les textes cités existent : class-psc-mailer.php:429 renvoie à un « détail » à lire dans la fiche enfant, alors que templates/admin-children.php:96 n'affiche que « Signalement alimentaire : échange à prévoir » et que le texte libre a été supprimé (décision « Cantine sans repas », feuille de route §6, RGPD-10) ; la note du modèle (class-psc-email-templates.php:118) parle d'une « description saisie par la famille » qui n'existe plus ; documentation/configuration/modeles-emails.md:22 garde l'ancien libellé « allergies alimentaires (PAI) » contre « Signalement alimentation — échange à prévoir » (:114). Les paramètres $allergies et $previous de notify_food_allergy() (class-psc-mailer.php:410) ne sont jamais lus et les trois appelants passent '' et null (class-psc-frontend-enfants.php:97, :155 ; class-psc-requests.php:1103). Gravité abaissée : e-mail interne à la mairie et texte d'aide, sans donnée erronée ni fuite, seulement une recherche inutile d'un détail absent. La correction est correcte ; le commentaire class-psc-mailer.php:910-912 (« détail éventuel des fiches anciennes consultable dans le backoffice ») est à corriger dans le même geste.

<a id="com-13"></a>

### COM-13 — Échange clos : le serveur rouvre sur réponse de la famille, l'écran et la documentation disent l'inverse

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-conversations.php:185-189`, `includes/class-psc-conversations-frontend.php:375-403`, `templates/frontend-conversations.php:95-99`, `documentation/familles/messages.md:18`, `templates/admin-conversation.php:68`, `includes/class-psc-mailer.php:1006`

**Constat.** reply() rouvre automatiquement un échange clos quand la famille écrit, et handle_reply() ne contrôle pas le statut. Le gabarit famille retire pourtant le formulaire d'un échange clos et la documentation affirme qu'« un échange clos par la mairie ne reçoit plus de réponse ». La réouverture n'est donc atteignable que depuis un onglet resté ouvert avant la clôture, ou par une requête forgée. À l'inverse, la mairie peut « Répondre » sur un échange clos sans le rouvrir : la famille reçoit un e-mail avec le bouton « Répondre dans mon espace famille » qui mène à un fil sans formulaire (« Cet échange est clos »).

**Preuve.** class-psc-conversations.php:185-186 « if ($auteur_type === 'famille' && $conversation->statut === 'close') { $update['statut'] = 'ouverte'; » ; frontend-conversations.php:95-97 « &lt;?php if ($c->statut === 'close'): ?> … Cet échange est clos. » ; admin-conversation.php:68 bouton « Répondre » affiché quel que soit le statut ; class-psc-mailer.php:1006 « self::btn($url, __('Répondre dans mon espace famille' ...)) ».

**Correction proposée.** Choisir une règle unique. Soit la famille peut répondre à un échange clos (afficher le formulaire, corriger la documentation), soit elle ne le peut pas (refuser dans handle_reply() et retirer la réouverture automatique). Dans le second cas, imposer « Répondre et rouvrir » à la mairie sur un échange clos, ou adapter le bouton de l'e-mail.

**Contre-vérification (confirmé).** Les citations sont exactes : includes/class-psc-conversations.php:185-189 rouvre l'échange clos sur réponse de la famille, includes/class-psc-conversations-frontend.php:375-403 ne teste jamais le statut, templates/frontend-conversations.php:95-99 retire le formulaire et documentation/familles/messages.md:18 dit qu'un échange clos « ne reçoit plus de réponse ». Rien ne l'invalide : aucune décision en docs/feuille-de-route.md §6 ni dans AGENTS.md, aucun point ouvert ; au contraire le docblock (class-psc-conversations.php:150-155) et le test tests/conversations.spec.ts:313-353 actent ce reliquat (« hors périmètre de cette refonte front ») et vérifient la réouverture par requête forgée. Gravité ramenée à basse : la réouverture ne touche que le propre fil du foyer (contrôle get_for_family, frontend.php:380) et le fil clos propose « Ouvrir une nouvelle demande » ; l'effet réel est un bouton d'e-mail trompeur, sans perte de donnée ni fuite. La correction proposée est incomplète : le cas nominal « Répondre et clore » (templates/admin-conversation.php:70, includes/class-psc-conversations-admin.php:108) produit le même e-mail « Répondre dans mon espace famille » (includes/class-psc-mailer.php:1006, envoyé une minute plus tard par notify(), class-psc-conversations.php:509-538) vers un fil sans formulaire ; il faut donc adapter le bouton selon le statut au moment de l'envoi, pas seulement imposer « Répondre et rouvrir », et mettre à jour le test conversations.spec.ts:349-353 si la réouverture automatique est retirée. Le choix de la règle relève d'une question fermée à la mairie (AGENTS §3.2).

<a id="com-14"></a>

### COM-14 — Documentation contredite par le code : recopie du texte des échanges, liste des modèles, tâches ponctuelles

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `documentation/familles/messages.md:22`, `documentation/configuration/modeles-emails.md:34`, `documentation/configuration/modeles-emails.md:17-32`, `documentation/installation/taches-planifiees.md:38`, `documentation/installation/taches-planifiees.md:22`, `includes/helpers/settings.php:101-103`, `includes/class-psc-email-templates.php:22-196`, `includes/class-psc-envois.php:411-420`

**Constat.** (1) Deux pages présentent la recopie du texte des messages dans les e-mails comme le comportement par défaut, à désactiver. Le réglage vaut 0 par défaut (décision RGPD-12) et documentation/rgpd.md:67 dit bien l'inverse. (2) Le tableau des variables de modeles-emails.md liste 14 modèles alors que Psc_Email_Templates::defaults() en déclare 24. Manquent email_change, email_change_old, day_closed, service_closed, forfait_downgraded, cantine_cancelled, absence_cancelled, admin_correction, recap_mairie, sepa_enabled. (3) taches-planifiees.md annonce « deux événements » ponctuels : le code en planifie trois (psc_envois_lot en plus). La même page limite la reprise aux « menus, factures et commandes fournisseur », alors que la file porte aussi les fermetures, les fermetures de prestation, les forfaits déclassés et les réponses au fournisseur.

**Preuve.** messages.md:22 « Il reprend le sujet et le texte du message, sauf si la mairie a choisi de ne pas les recopier » ; modeles-emails.md:34 « Pour ne pas recopier le texte des messages dans les e-mails, décochez \*\*Texte des messages dans les e-mails\*\* » ; settings.php:102 « return (bool) get_option('psc_conversations_contenu_email', 0); » ; taches-planifiees.md:38 « Deux événements sont déclenchés à l'usage » contre class-psc-envois.php:128 « wp_schedule_single_event(..., 'psc_envois_lot', $args) ».

**Correction proposée.** Corriger les deux phrases sur la recopie (désactivée par défaut, activable), compléter le tableau des modèles (idéalement généré depuis defaults() par un contrôle dans bin/verify-email-templates.php), ajouter psc_envois_lot et les autres types d'envoi à la page des tâches planifiées.

**Contre-vérification (confirmé).** Les trois volets sont exacts. (1) documentation/familles/messages.md:22 et documentation/configuration/modeles-emails.md:34 présentent la recopie comme le comportement par défaut (« décochez »), alors que includes/helpers/settings.php:101-103 vaut 0 par défaut, que includes/class-psc-mailer.php:954 ne renvoie alors ni sujet ni texte, que l'écran dit « Désactivé par défaut » (templates/admin-settings.php:205) et que la décision RGPD-12 (docs/feuille-de-route.md:135) et documentation/rgpd.md:67 disent l'inverse. (2) Psc_Email_Templates::defaults() déclare bien 24 modèles (includes/class-psc-email-templates.php:22-196) contre 14 lignes au tableau (modeles-emails.md:19-32), les dix manquants cités sont justes ; s'y ajoute un libellé périmé non relevé : « Alerte mairie — allergies alimentaires (PAI) » (modeles-emails.md:22) alors que le code dit « Signalement alimentation — échange à prévoir » (class-psc-email-templates.php:114). (3) Trois événements ponctuels existent (includes/class-psc-envois.php:128, includes/class-psc-messages.php:171, includes/class-psc-conversations.php:511) contre « Deux » en taches-planifiees.md:38, et reprendre() traite tous les types sans filtre (class-psc-envois.php:263-275, sept expéditeurs en 412-420) contre trois cités en taches-planifiees.md:22. Aucun de ces écarts n'est suivi dans la feuille de route (P3-02, ligne 79, ne vise que l'écran des intervenants). Gravité ramenée à basse : écarts purement documentaires, sans effet sur le comportement, et l'écran des modèles affiche lui-même variables et notes de chaque carte (templates/admin-email-templates.php:54-103) ; la correction proposée est adaptée.

<a id="com-15"></a>

### COM-15 — Psc_Mailer : fragments HTML recopiés au lieu des aides existantes

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-mailer.php:44-47`, `includes/class-psc-mailer.php:188`, `includes/class-psc-mailer.php:243`, `includes/class-psc-mailer.php:267`, `includes/class-psc-mailer.php:424`, `includes/class-psc-mailer.php:453`, `includes/class-psc-mailer.php:569`, `includes/class-psc-mailer.php:710`, `includes/class-psc-mailer.php:866`, `includes/class-psc-mailer.php:923`, `includes/class-psc-mailer.php:1004`, `includes/class-psc-mailer.php:1023`, `includes/class-psc-mailer.php:1036`, `includes/class-psc-mailer.php:738-748`, `includes/class-psc-mailer.php:769-779`, `includes/class-psc-mailer.php:869-872`, `includes/class-psc-mailer.php:886-889`

**Constat.** (1) Le paragraphe d'introduction d'un modèle est recopié 12 fois à la main, alors que self::intro($key, $vars) produit exactement ce HTML et sert déjà 9 fois. (2) Le libellé de jour « psc_day_label($d) . ' ' . date_i18n('d/m/Y', strtotime($d)) » est réécrit 7 fois (lignes 317, 494, 686, 731, 761, 794, 830) et encore dans class-psc-frontend.php:515, sans helper dans includes/helpers/dates.php. (3) send_cantine_cancelled() et send_service_closed() ont un corps identique (liste des enfants, « Enfant concerné », encadré « pas facturée », bouton). (4) L'encadré « Mandat de prélèvement SEPA joint » existe deux fois. (5) send_family_message() reconstruit les en-têtes Content-Type et From et appelle wp_mail() directement au lieu de self::send(..., $extra_headers). (6) La cellule d'en-tête de tableau est répétée 12 fois.

**Preuve.** class-psc-mailer.php:100-103 « protected static function intro($key, array $vars) { return '&lt;p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . Psc_Email_Templates::body_html($key, $vars) . '&lt;/p>'; } » contre :188 « '&lt;p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '&lt;/p>' » ; :44 « $headers = array('Content-Type: text/html; charset=UTF-8', 'From: ' . self::site_name() . ' &lt;' . get_option('admin_email') . '>'); » identique à :77-80.

**Correction proposée.** Remplacer les 12 paragraphes par self::intro() ; ajouter psc_day_date_label($date) dans helpers/dates.php ; extraire children_list($items) et th($label) ; faire passer send_family_message() par self::send() avec l'en-tête Reply-To en $extra_headers. Chaque étape est vérifiable par bin/verify-notifications.php.

<a id="com-16"></a>

### COM-16 — Constantes, paramètres et valeurs de retour jamais utilisés ; requêtes et blocs en double

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-conversations.php:13`, `includes/class-psc-messages.php:9`, `includes/class-psc-messages.php:178`, `includes/class-psc-mailer.php:207`, `includes/class-psc-messages-admin.php:66-70`, `includes/class-psc-messages-admin.php:198-202`, `includes/class-psc-envois.php:178-190`, `includes/class-psc-envois.php:218-232`, `includes/class-psc-messages-frontend.php:82-89`, `includes/class-psc-conversations-frontend.php:115-125`, `includes/class-psc-conversations.php:494-496`

**Constat.** (1) Psc_Conversations::STATUSES n'est lu nulle part : la seule occurrence du dépôt est sa définition. (2) La valeur 'push' de Psc_Messages::SEEN_CHANNELS n'est jamais passée à mark_seen(), appelé seulement avec 'portail' et 'email'. (3) Les clés 'emails' et 'echecs' du retour de Psc_Messages::send() valent toujours 0 et ne sont lues par aucun appelant. (4) Le paramètre $parent de send_email_change_confirmation() n'est pas utilisé dans le corps. (5) Le décodage du ciblage est écrit deux fois (posted_data() et ajax_count_targets()). (6) bilan_lot() et bilan() ne diffèrent que par le filtre objet_id. (7) urgent_for_family() relance Psc_Messages::for_family() alors que data_for_family() vient de charger la même liste dans la même requête (class-psc-frontend.php:737-741). (8) prepare_conversations() calcule last_message_ids() en lot puis relit le dernier message de chaque échange avec last_message_row(), qui contient déjà cet identifiant. (9) handle_purge_cron() ne fait qu'appeler purge_old(). (10) Les messages des WP_Error de Psc_Conversations et Psc_Messages ne sont jamais affichés, seuls les codes sont transmis, et leurs textes divergent de ceux des tables de notices (« ne sont pas autorisées » contre « ne sont plus autorisées »).

**Preuve.** grep « STATUSES » sur class-psc-conversations\*.php et templates/\*conversation\* : seulement class-psc-conversations.php:13 ; class-psc-messages.php:178 « return array('destinataires' => count($targets), 'emails' => 0, 'echecs' => 0); » ; grep « mark_seen » : class-psc-messages-frontend.php:76 ('portail') et :128 ('email') ; class-psc-conversations.php:494-496 « public static function handle_purge_cron() { self::purge_old(); } ».

**Correction proposée.** Supprimer la constante, la valeur 'push', les clés mortes et le paramètre inutile ; extraire target_from_request() ; faire de bilan() un cas de bilan_lot() avec filtre optionnel ; passer la liste déjà chargée à urgent_for_family() ; déduire last_id de last_message_row() ; brancher le cron directement sur purge_old().

<a id="com-17"></a>

### COM-17 — Écarts à la convention d'horodatage d'AGENTS §4.1 : suivi des envois en UTC, année du pied d'e-mail par date()

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-envois.php:200`, `includes/class-psc-envois.php:207`, `includes/class-psc-envois.php:339`, `includes/class-psc-envois.php:379`, `includes/class-psc-envois.php:391`, `includes/class-psc-envois.php:401`, `templates/email/layout.php:51`

**Constat.** La table psc_envois écrit created_at, updated_at et accepte_at avec gmdate(), alors qu'AGENTS §4.1 réserve l'UTC aux échéances et demande l'heure du site (current_time('mysql')) pour created_at et updated_at. L'usage est cohérent en interne (seuils de reprise et de purge calculés eux aussi en gmdate()) et aucune de ces colonnes n'est affichée aujourd'hui : accepte_at n'apparaît que dans le schéma. L'écart deviendra un décalage d'une à deux heures le jour où un écran les affichera, alors que messages et conversations sont en heure du site. Le pied du gabarit commun calcule l'année avec date('Y') (fuseau PHP) au lieu de wp_date('Y').

**Preuve.** class-psc-envois.php:339 « $now = gmdate('Y-m-d H:i:s'); » puis INSERT « created_at, updated_at » ; :391 « 'accepte_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s') » ; layout.php:51 « © &lt;?php echo date('Y'); ?> ».

**Correction proposée.** Soit documenter l'exception dans AGENTS §4.1 et l'en-tête de Psc_Envois (colonnes techniques en UTC, à convertir avant tout affichage), soit passer ces colonnes en heure du site avec leurs seuils ; remplacer date('Y') par wp_date('Y').

<a id="com-18"></a>

### COM-18 — Petites contradictions de libellés : compteur de titre, « 72 heures », « ne pas répondre », nom de l'expéditeur

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-messages-admin.php:47`, `templates/admin-messages-edit.php:16`, `includes/class-psc-messages.php:70`, `includes/class-psc-mailer.php:1008`, `includes/class-psc-email-templates.php:180`, `includes/class-psc-login-tokens.php:28-29`, `includes/class-psc-mailer.php:45-46`, `templates/email/layout.php:50`, `templates/email/layout.php:22`, `templates/frontend-messages.php:64`, `templates/frontend-messages.php:66`, `includes/class-psc-messages-admin.php:254-255`

**Constat.** (1) Le compteur du titre affiche « n / 80 caractères » alors que le champ accepte 160 caractères (maxlength) et que le serveur tronque à 160. (2) L'e-mail d'échange et la note du modèle écrivent « 72 heures » en dur, alors que la durée vient de Psc_Login_Tokens::ttl(), filtrable ; le lien de connexion ordinaire calcule, lui, ses minutes. (3) L'e-mail d'une diffusion porte un Reply-To vers la mairie et un pied « merci de ne pas y répondre directement ». (4) L'émetteur change de nom selon l'écran : « Syndicat Intercommunal d'Intérêt Scolaire de Montgeroult – Courcelles » en tête des e-mails, « Mairie de Montgeroult » sur un message du portail, « Service périscolaire » dans les échanges. (5) Le corps d'une diffusion est filtré par wp_kses_post() côté famille et par Psc_Messages::allowed_html() côté mairie. (6) Les en-têtes et valeurs de l'export CSV (« famille », « A vu », « Non lu ») ne sont pas traduisibles.

**Preuve.** class-psc-messages-admin.php:47 « 'titleCount' => __('%d / 80 caractères' ...) » contre admin-messages-edit.php:16 « maxlength="160" » et class-psc-messages.php:70 « mb_substr(sanitize_text_field(...), 0, 160) » ; class-psc-mailer.php:1008 « Ce bouton vous connecte directement pendant 72 heures. » contre class-psc-login-tokens.php:29 « apply_filters('psc_notification_login_ttl', 72 \* HOUR_IN_SECONDS) » ; class-psc-mailer.php:46 « $headers[] = 'Reply-To: ' . $reply; » contre layout.php:50 « — merci de ne pas y répondre directement. ».

**Correction proposée.** Aligner le compteur sur 160 (ou le présenter comme une recommandation), calculer les heures depuis Psc_Login_Tokens::ttl(), retirer le Reply-To ou adapter le pied pour les diffusions, centraliser le nom de l'émetteur, utiliser le même filtre des deux côtés et passer les libellés du CSV par __().
