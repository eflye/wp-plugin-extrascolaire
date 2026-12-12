# Audit du 11/12/2026 — Comptes, sessions et gestion des familles

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre lu en entier (11 fichiers), avec suivi des appels dans Psc_Parents, Psc_Audit, Psc_Invoices, Psc_Supplier_Orders, Psc_Sidscm, Psc_Frontend_\* et la documentation. Le socle est sain : jetons hachés, échéances en UTC via gmdate() et horodatages en heure du site partout dans le périmètre, montants de l'état des comptes en centimes, cookie de consultation signé et lié à la session WordPress, nonce et capacité sur chaque action, registre de lecture seule couvert par un test d'intégration. Les défauts se concentrent sur l'écran Fiches familles / Enfants : le statut « désactivé » n'a pas le même sens selon l'écran (accès, facturation, commande de repas, liste des intervenants), les fiches désactivées ou anonymisées gardent des actions sans effet ou dangereuses, le mode de paiement se change sans contrôle, et plusieurs retours d'erreur ou libellés disent le contraire de ce qui s'est passé. Deux points dépassent l'écran : le motif HTML des téléphones est invalide dans les navigateurs actuels, et la limitation par IP dépend d'une constante que ni le fichier de déploiement ni la documentation ne posent alors que le site est derrière un proxy inverse. Non couvert : le wp-config réel du serveur distant (le constat sur l'IP reste donc conditionnel), l'exécution des tests et de PHPStan (exclus par la consigne), et le détail de Psc_Parents au-delà des appels suivis (changement d'adresse e-mail notamment).

## Constats retenus (14)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [CPT-01](#cpt-01) | haute | incohérence | M | confirmé | « Désactiver l'accès » retire aussi la famille de la facturation et de la commande de repas, mais pas de la liste des intervenants |
| [CPT-03](#cpt-03) | moyenne | incohérence | M | confirmé | Mode de paiement d'une famille : le backoffice passe en prélèvement sans IBAN, sans mandat et sans l'habilitation Facturation |
| [CPT-09](#cpt-09) | moyenne | sécurité | S | confirmé | Désactiver puis réactiver une famille rend leur validité aux sessions et aux liens émis avant la désactivation |
| [CPT-04](#cpt-04) | basse | incohérence | M | confirmé | Fiches désactivées ou anonymisées : « Éditer » sans effet, « Réactiver » possible sur une fiche anonymisée, choix refusé à l'ajout d'un enfant |
| [CPT-05](#cpt-05) | basse | incohérence | M | confirmé | État des comptes : une facture est « payée par défaut » dès que la famille est en prélèvement, même si l'export SEPA l'écarte |
| [CPT-06](#cpt-06) | basse | incohérence | M | confirmé | Retours d'erreur faux dans Psc_Admin_Familles : échec annoncé comme réussite, ou message sans rapport |
| [CPT-07](#cpt-07) | basse | incohérence | S | confirmé | psc_tel_pattern() : motif invalide dans les navigateurs actuels, et plus strict que psc_valid_phone() dans les anciens |
| [CPT-08](#cpt-08) | basse | incohérence | S | confirmé | Deux textes des écrans Familles et Enfants affirment le contraire du comportement |
| [CPT-10](#cpt-10) | basse | incohérence | S | non vérifié | Journal d'audit : sortie, réinscription et statut « sans repas » d'un enfant écrits sans famille_id |
| [CPT-11](#cpt-11) | basse | redondance | S | non vérifié | Règle de lecture seule de la consultation mairie écrite trois fois, avec deux logiques différentes |
| [CPT-12](#cpt-12) | basse | redondance | M | non vérifié | Blocs dupliqués dans le périmètre (cookies, préambules, validateurs de date, lectures de famille, libellés) |
| [CPT-13](#cpt-13) | basse | code mort | S | non vérifié | Fonctions, paramètre, enveloppe et branches de compatibilité jamais atteints |
| [CPT-14](#cpt-14) | basse | incohérence | S | non vérifié | Lecture des entrées et validation de formulaire divergentes (tableaux, motif de consultation) |
| [CPT-15](#cpt-15) | basse | incohérence | S | non vérifié | Libellés résiduels, chaînes non traduisibles et documentation décalée |

<a id="cpt-01"></a>

### CPT-01 — « Désactiver l'accès » retire aussi la famille de la facturation et de la commande de repas, mais pas de la liste des intervenants

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-parents.php:15`, `templates/admin-parents.php:233`, `includes/class-psc-admin-familles.php:460-466`, `includes/class-psc-invoices.php:58-66`, `includes/class-psc-invoices.php:736`, `includes/class-psc-supplier-orders.php:89-93`, `includes/class-psc-sidscm.php:644`, `includes/class-psc-admin-calendar-v2.php:207-209`

**Constat.** Le bouton et ses messages ne parlent que d'accès (« Désactiver l'accès de cette famille ? », « Accès désactivé. »). Or le drapeau active = 0 est lu différemment selon l'écran : la génération des factures ignore la famille (y compris pour un mois déjà consommé mais pas encore généré), la commande fournisseur ne compte plus les repas de ses enfants et l'export SEPA l'écarte, alors que la liste des intervenants (SIDSCM) et les effectifs du calendrier continuent d'afficher ses enfants, dont le rythme habituel reste déclaré. Résultat possible : un enfant attendu à la cantine sans repas commandé, et des prestations consommées jamais facturées.

**Preuve.** admin-parents.php:233 « Désactiver l'accès de cette famille ? » ; class-psc-invoices.php:61-66 « Les familles désactivées ne reçoivent rien. […] WHERE p.active = 1 » ; class-psc-supplier-orders.php:93 « WHERE p.active = 1 AND … inscrit_sql » ; class-psc-sidscm.php:644 « SELECT c.\* FROM $t_child c WHERE … inscrit_sql(...) » (aucun filtre sur la famille) ; class-psc-admin-calendar-v2.php:208 idem.

**Correction proposée.** Faire trancher par la mairie ce que signifie « désactivé » (accès seul, ou sortie du service), puis appliquer une seule règle : soit la désactivation ne coupe que la connexion et les e-mails (retirer p.active = 1 de generate_month, compute_counts et sepa_rows), soit elle sort aussi les enfants des listes SIDSCM et du calendrier. Dans les deux cas, facturer les jours déjà déclarés avant la désactivation et aligner le libellé du bouton et de la confirmation sur l'effet réel.

**Contre-vérification (confirmé).** Les citations sont exactes : le bouton et ses messages ne parlent que d'accès (templates/admin-parents.php:15, :233) et handle_toggle_parent() ne modifie que le drapeau active (includes/class-psc-admin-familles.php:460-466), alors que ce drapeau exclut la famille de generate_month() (includes/class-psc-invoices.php:61-66, commentaire « Les familles désactivées ne reçoivent rien »), de l'export SEPA (:736), de la commande fournisseur (includes/class-psc-supplier-orders.php:93, :273) et de l'export des présences (includes/class-psc-admin-inscriptions.php:212). À l'inverse, la liste SIDSCM (includes/class-psc-sidscm.php:644) et les effectifs du calendrier (includes/class-psc-admin-calendar-v2.php:207-209) ne filtrent pas sur la famille, et rien ne retire le rythme déclaré. Aucune décision de la mairie sur le sens de « désactivé » ne figure dans docs/feuille-de-route.md §6, AGENTS.md ou documentation/, et le point n'est pas listé ouvert. La correction est incomplète sur un point : « facturer les jours déclarés avant la désactivation » suppose une date de désactivation qui n'existe pas en base (seulement dans le journal d'audit), donc un changement de schéma à valider (AGENTS §3.1).

<a id="cpt-03"></a>

### CPT-03 — Mode de paiement d'une famille : le backoffice passe en prélèvement sans IBAN, sans mandat et sans l'habilitation Facturation

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin-familles.php:512-521`, `templates/admin-parents.php:67-71`, `templates/admin-parents.php:121`, `includes/class-psc-frontend-profil.php:104-152`, `includes/class-psc-invoices.php:746-751`, `includes/class-psc-invoices.php:898`

**Constat.** Côté famille, activer le prélèvement exige l'acceptation du règlement SEPA, un titulaire, un IBAN et un BIC valides, et crée la référence de mandat. Côté mairie, le même champ payment_mode est un simple bouton radio, enregistré tel quel, y compris par un agent qui n'a que l'habilitation « Familles » (les champs bancaires, eux, exigent « Facturation », et l'écran l'affirme). Une famille peut donc se retrouver en prélèvement sans IBAN ni mandat : elle entre dans l'export SEPA avec la mention « ILLISIBLE — ressaisir (clé de chiffrement changée) » (diagnostic faux : il n'y a pas d'IBAN), et toutes ses factures passent « payées par défaut » dans l'État des comptes. À l'inverse, décocher le prélèvement la sort de l'export sans trace dédiée (pas de sepa.mandat_active ni d'équivalent).

**Preuve.** class-psc-admin-familles.php:517 « 'payment_mode' => psc_post('payment_mode'), » hors de bank_fields_from_request() ; admin-parents.php:70 radio « prelevement » affiché avant le test current_user_can('psc_manage_billing') de la ligne 80 ; class-psc-frontend-profil.php:111-124 « if (empty($_POST['sepa_reglement_accepted'])) … if (!$iban) … if (!$bic) » ; class-psc-invoices.php:746-750 « $iban = psc_decrypt($r->sepa_iban); … $iban !== null ? $iban : __('ILLISIBLE — ressaisir (clé de chiffrement changée)') ».

**Correction proposée.** Dans handle_edit_parent(), n'accepter payment_mode qu'avec psc_manage_billing et refuser « prelevement » si la fiche n'a pas, après enregistrement, un IBAN, un BIC et une référence de mandat (message dédié). Masquer ou griser les boutons radio sans l'habilitation. Dans sepa_rows(), distinguer « IBAN absent » de « IBAN illisible ».

**Contre-vérification (confirmé).** handle_edit_parent() est gardé par psc_manage_families (includes/helpers/core.php:90) et passe payment_mode tel quel à Psc_Parents::update() (includes/class-psc-admin-familles.php:517), hors de bank_fields_from_request() qui exige psc_manage_billing (:542-543) ; les boutons radio sont affichés avant le test d'habilitation (templates/admin-parents.php:69-70, :80), alors que le portail exige règlement, titulaire, IBAN et BIC et crée la RUM (includes/class-psc-frontend-profil.php:111-152). Avec sepa_iban NULL, psc_decrypt() renvoie null (includes/helpers/crypto.php:146) et sepa_rows() affiche bien « ILLISIBLE… clé de chiffrement changée » (includes/class-psc-invoices.php:746-750) ; la famille devient « payée par défaut » (:898). Deux nuances : l'export pain.008 refuse alors tout le lot en nommant la ligne (includes/class-psc-sepa-export.php:98-100), seuls les exports ODS/CSV laissent passer la mention ; et le changement de mode est tracé dans famille.modification (includes/helpers/audit.php:682), simplement sans code dédié. Correction à compléter : la mairie ne peut pas créer de RUM ni de date d'acceptation depuis le backoffice, donc exiger un mandat revient à réserver l'activation au portail, ce qui demande une décision (mandats papier) ; le BIC est par ailleurs facultatif dans l'EEE côté export.

<a id="cpt-09"></a>

### CPT-09 — Désactiver puis réactiver une famille rend leur validité aux sessions et aux liens émis avant la désactivation

**Gravité** : moyenne · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin-familles.php:450-478`, `includes/class-psc-parents.php:837-851`, `includes/class-psc-parents.php:794`, `includes/class-psc-login-tokens.php:63`, `includes/class-psc-login-tokens.php:28-30`

**Constat.** La désactivation ne fait que passer active à 0 : la coupure tient au seul filtre active = 1 de get_by_id(). Elle n'appelle pas Psc_Parents::revoke_access() (époque de session, lien de connexion, jetons de notification), contrairement au retrait du second parent ou au changement d'adresse. Si la mairie réactive la fiche, les cookies de session encore dans leur durée (12 h), le lien de connexion en cours et les boutons des e-mails de notification (72 h) refonctionnent tels quels. Une désactivation utilisée pour couper un accès compromis ne coupe donc rien durablement.

**Preuve.** class-psc-admin-familles.php:460-466 : seul « array('active' => $parent->active ? 0 : 1) » est écrit ; class-psc-parents.php:842-850 revoke_access() « psc_bump_session_epoch($parent_id); … 'token_hash' => null » n'est appelé que depuis class-psc-frontend-profil.php:209, :235 et class-psc-parents.php:514, :647 ; class-psc-login-tokens.php:63 « if (!$row || !Psc_Parents::get_by_id((int) $row->parent_id)) » (le jeton n'est pas supprimé).

**Correction proposée.** Appeler Psc_Parents::revoke_access($id) dans handle_toggle_parent() au moment de la désactivation, et le dire dans le message (« Accès désactivé, sessions et liens en cours révoqués »).

**Contre-vérification (confirmé).** handle_toggle_parent() n'écrit que la colonne active et journalise (includes/class-psc-admin-familles.php:450-478) ; la coupure repose sur le seul filtre « active = 1 » de get_by_id() (class-psc-parents.php:113-121), que current() appelle après le contrôle d'époque (:792-794). revoke_access() (:837-851) n'est appelé que depuis class-psc-frontend-profil.php:209, :235 et class-psc-parents.php:514, :647, et l'époque n'est incrémentée nulle part ailleurs ; consume() refuse le jeton d'une famille inactive sans le supprimer (class-psc-login-tokens.php:63). Après réactivation, les cookies (12 h, helpers/session.php:11-13), le lien de connexion (30 min par défaut, helpers/session.php:106-110) et les jetons de notification (72 h, class-psc-login-tokens.php:28-30) redeviennent donc valides. Aucune décision de la feuille de route ni d'AGENTS.md §7 ne couvre ce cas, et l'écran mairie n'offre aucune autre action de révocation, ce qui rend plausible le réflexe « désactiver puis réactiver » pour couper un accès : gravité moyenne maintenue, bien que la fenêtre soit bornée par les durées de vie. La correction proposée (revoke_access() à la désactivation, message adapté) est correcte et suffisante.

<a id="cpt-04"></a>

### CPT-04 — Fiches désactivées ou anonymisées : « Éditer » sans effet, « Réactiver » possible sur une fiche anonymisée, choix refusé à l'ajout d'un enfant

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-parents.php:113-121`, `includes/class-psc-admin-familles.php:575`, `templates/admin-parents.php:218-219`, `templates/admin-parents.php:39`, `templates/admin-parents.php:232-238`, `includes/class-psc-admin-familles.php:454-466`, `includes/class-psc-privacy.php:623-637`, `templates/admin-children.php:32-34`, `includes/class-psc-admin-familles.php:44-46`, `templates/admin-children.php:13`

**Constat.** Psc_Parents::get_by_id() ne renvoie que les familles actives, mais les écrans Fiches familles et Enfants listent toutes les fiches (Psc_Parents::all()). Trois effets : (1) le bouton « Éditer » est affiché pour une famille désactivée, mais la page se recharge sans formulaire ni message ; le test $edit_parent->active de la ligne 39 est donc toujours vrai. (2) Une fiche anonymisée après suppression (active = 0, e-mail famille-supprimee-N@invalide.local, conservée pour ses factures) garde le bouton « Réactiver » : handle_toggle_parent() la repasse active sans contrôle, elle redevient alors éligible au lien d'accès, aux échanges et aux diffusions. (3) Le menu déroulant « Famille » de l'ajout d'un enfant propose aussi les fiches désactivées et anonymisées ; en choisir une renvoie « Famille introuvable. Enregistrez-la d'abord dans l'onglet « Familles ». ».

**Preuve.** class-psc-parents.php:119 « SELECT \* FROM $t WHERE id = %d AND active = 1 » ; class-psc-admin-familles.php:575 « $edit_parent = $edit_id ? Psc_Parents::get_by_id($edit_id) : null; » ; admin-parents.php:218-219 lien « Éditer » placé avant « if ($p->active) » ; class-psc-admin-familles.php:460-462 « $wpdb->update(psc_table('parents'), array('active' => $parent->active ? 0 : 1) » sans autre test ; class-psc-privacy.php:623 et 637 « 'email' => 'famille-supprimee-' . (int) $parent_id . '@invalide.local' … 'active' => 0 » ; class-psc-admin-familles.php:44-45 « if (!Psc_Parents::get_by_id($parent_id)) { self::redirect('psc_children', 'nouser'); ».

**Correction proposée.** Donner à Psc_Parents un lecteur sans filtre (get_by_id($id, $inclure_inactives)) et l'utiliser pour la fiche d'édition ; refuser la réactivation d'une fiche anonymisée (reconnue à son adresse ou, mieux, à une colonne dédiée) et n'y laisser que la consultation ; filtrer le menu déroulant des enfants sur les familles actives. Remplace au passage quatre SELECT bruts sur psc_parents.

**Contre-vérification (confirmé).** Les trois effets sont exacts : get_by_id() filtre active = 1 (includes/class-psc-parents.php:119) et sert à la fiche d'édition (includes/class-psc-admin-familles.php:575) alors que le lien « Éditer » est affiché pour toutes les lignes de Psc_Parents::all() (templates/admin-parents.php:218-219), d'où un rechargement sans formulaire et un test ligne 39 toujours vrai. handle_toggle_parent() relit la fiche sans filtre et inverse le drapeau sans reconnaître une fiche anonymisée (includes/class-psc-admin-familles.php:455-466 ; includes/class-psc-privacy.php:623, :637), qui réapparaît alors dans les sélecteurs d'échanges et les diffusions (includes/class-psc-conversations-admin.php:41 ; includes/class-psc-messages-admin.php:220). Le menu déroulant des enfants vient aussi de all() (includes/class-psc-admin-familles.php:395 ; templates/admin-children.php:32-34) et handle_add_child() refuse les inactives par « nouser » (:44-46). Rien dans la feuille de route ne couvre ces points ; gravité abaissée car il s'agit d'impasses d'écran sans perte de données : une fiche anonymisée réactivée n'a ni enfant ni adresse valide, l'effet se limite à un envoi vers @invalide.local.

<a id="cpt-05"></a>

### CPT-05 — État des comptes : une facture est « payée par défaut » dès que la famille est en prélèvement, même si l'export SEPA l'écarte

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-comptes-familles.php:5`, `templates/admin-comptes-familles.php:33-34`, `includes/class-psc-invoices.php:898`, `includes/class-psc-invoices.php:736`, `includes/class-psc-invoices.php:872`, `includes/class-psc-privacy.php:621-650`

**Constat.** L'État des comptes considère payée toute facture d'une famille dont le mode de paiement actuel est le prélèvement. L'export des prélèvements, lui, ne retient que les familles actives. Une famille en prélèvement désactivée, ou supprimée puis anonymisée (l'anonymisation ne remet pas payment_mode à « autre » et vide l'IBAN), garde donc ses factures « payées (prélèvement, payé par défaut) » alors qu'elles ne figureront plus dans aucun export, et qu'on ne peut pas les pointer à la main (réservé au mode « autre »). Même effet rétroactif quand une famille passe du chèque au prélèvement : ses anciennes factures non réglées deviennent payées.

**Preuve.** class-psc-invoices.php:898 « $paid = $row->payment_mode === 'prelevement' || !empty($row->payment_received_at) || $cents === 0; » ; :736 « WHERE i.mois = %s AND p.payment_mode = 'prelevement' AND p.active = 1 » ; :872 « if (!$invoice || $invoice->payment_mode !== 'autre') { return new WP_Error('invalid', 'Seules les factures chèque ou espèces peuvent être pointées.' » ; anonymized_parent_fields() ne contient pas la clé payment_mode.

**Correction proposée.** Calculer « payé » avec la même condition que l'export (famille active, IBAN présent) ou, mieux, enregistrer sur la facture le mode de paiement au moment de l'émission ou de l'export ; remettre payment_mode à « autre » dans anonymized_parent_fields() ; signaler dans l'écran les factures de familles en prélèvement jamais exportées.

**Contre-vérification (confirmé).** Le calcul est bien celui cité (includes/class-psc-invoices.php:898) face à un export limité aux familles actives (:736) et à un pointage manuel réservé au mode « autre » (:872) ; anonymized_parent_fields() ne touche pas payment_mode (includes/class-psc-privacy.php:621-648). Une facture d'une famille en prélèvement désactivée ou supprimée avant l'export reste donc « payée » sans pouvoir être pointée. En revanche la règle « selon le mode de paiement actuel », effet rétroactif compris, est un choix affiché et testé, pas un oubli : texte de l'écran (templates/admin-comptes-familles.php:5), journal des versions (readme.txt:756-758) et tests/pain008.spec.ts:104 qui exige que le passage en prélèvement solde les anciennes factures ; elle n'a toutefois pas de décision de la mairie en §6. Deux des corrections proposées sont mauvaises : remettre payment_mode à « autre » à l'anonymisation, ou aligner « payé » sur la condition de l'export, ferait basculer en « non payé » tout l'historique réellement prélevé de ces familles (aucun payment_received_at) et gonflerait le total dû ; seule la mémorisation du mode ou de l'export sur la facture est juste, et c'est un changement de schéma à valider (AGENTS §3.1).

<a id="cpt-06"></a>

### CPT-06 — Retours d'erreur faux dans Psc_Admin_Familles : échec annoncé comme réussite, ou message sans rapport

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin-familles.php:521-529`, `includes/class-psc-admin-familles.php:506-510`, `includes/class-psc-admin-familles.php:51-74`, `includes/class-psc-admin-familles.php:80-91`, `includes/class-psc-admin-familles.php:261`, `includes/class-psc-admin-familles.php:287`, `includes/class-psc-admin-familles.php:306`, `includes/class-psc-admin-familles.php:443-446`, `templates/admin-children.php:14`, `templates/admin-parents.php:12`

**Constat.** (1) handle_edit_parent() ne teste que is_wp_error() : un retour false de Psc_Parents::update() (échec SQL) ou une fiche inexistante affiche « Informations de la famille mises à jour », alors que le portail teste « is_wp_error($result) || $result === false ». (2) Tout code d'erreur autre que psc_bad_country et psc_bad_iban est affiché « BIC invalide », y compris l'échec de chiffrement (psc_crypto_failed, psc_crypto_unavailable) dont le message « enregistrement refusé, contactez l'hébergeur » est perdu. (3) Un code postal invalide renvoie à la liste en fermant la fiche, un IBAN invalide revient sur la fiche. (4) handle_add_child() ne teste pas l'insertion : en cas d'échec, l'identifiant vaut 0, le journal écrit « Enfant #0 ajouté par la mairie » et l'écran affiche « Enfant ajouté », alors que l'ajout par la famille est transactionnel et vérifié. (5) handle_delete_child() répond « Enfant supprimé » et journalise une suppression pour un identifiant inexistant, alors que delete_family() renvoie « invalid ». (6) Le code « invalid » de l'écran Enfants (« Merci de choisir une famille et de renseigner le nom et le prénom ») sert aussi à l'échec d'une sortie, d'une réinscription et du statut « sans repas » ; celui de l'écran Familles (« Adresse e-mail invalide ou famille introuvable ») sert aussi à psc_identity_busy et psc_create_failed.

**Preuve.** class-psc-admin-familles.php:522-524 « if (is_wp_error($result)) { … $result->get_error_code() === 'psc_bad_country' ? 'bad_country' : (… === 'psc_bad_iban' ? 'bad_iban' : 'bad_bic') » puis :529 « self::redirect('psc_parents', 'updated'); » ; class-psc-frontend-profil.php:154 « if (is_wp_error($result) || $result === false) » ; class-psc-admin-familles.php:51-58 « $wpdb->insert(psc_table('children'), …); $child_id = (int) $wpdb->insert_id; » sans test ; :261 « if (!Psc_School_Years::get($year_id) || !Psc_School_Years::mark_sorti($id, $year_id)) self::redirect('psc_children', 'invalid'); » ; :287 « if (is_wp_error($result)) self::redirect('psc_children', 'invalid'); ».

**Correction proposée.** Tester false dans handle_edit_parent() et prévoir un message « enregistrement impossible » ; faire correspondre chaque code d'erreur à son message (dont le chiffrement) et toujours revenir sur la fiche ouverte ; vérifier l'insertion dans handle_add_child() (ou réutiliser une création transactionnelle commune avec le portail) ; vérifier l'existence de l'enfant avant suppression, sortie et réinscription ; ajouter des codes distincts (« child_not_found », « save_failed ») aux deux écrans.

**Contre-vérification (confirmé).** Les six points se vérifient : handle_edit_parent() ne teste que is_wp_error() (includes/class-psc-admin-familles.php:522-529) alors que write_update() renvoie false ou 0 (includes/class-psc-parents.php:1062, :1165-1167) ; tout code autre que psc_bad_country et psc_bad_iban devient « bad_bic » (:524), y compris les erreurs de chiffrement (includes/helpers/crypto.php:119, :124) ; le code postal invalide redirige sans « edit » (:508) contrairement aux erreurs bancaires (:523-526). handle_add_child() n'examine pas le retour de l'insertion (:51-58) alors que le portail est transactionnel (includes/class-psc-frontend-enfants.php:167-175), handle_delete_child() journalise et annonce une suppression sans vérifier l'existence (:80-91), et « invalid » est réutilisé pour sortie, réinscription, sans repas (:261, :287, :306) et pour psc_identity_busy / psc_create_failed (:443-446 ; includes/class-psc-parents.php:942, :1011). Gravité abaissée : presque tous ces chemins supposent un échec SQL, une primitive de chiffrement absente (sodium est fourni avec PHP ≥ 7.2) ou un identifiant périmé ; l'effet courant se limite à un message inadapté. Le point n'est pas déjà ouvert : P2-02 ne vise que la génération des factures (docs/feuille-de-route.md:71).

<a id="cpt-07"></a>

### CPT-07 — psc_tel_pattern() : motif invalide dans les navigateurs actuels, et plus strict que psc_valid_phone() dans les anciens

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/helpers/request.php:97-105`, `includes/helpers/request.php:81-84`, `templates/guest-request.php:64`, `templates/guest-request.php:112`, `templates/portal-habilitations.php:78`, `templates/portal-profil.php:39`, `templates/portal-profil.php:43`, `templates/portal-profil.php:251`

**Constat.** Le motif de l'attribut pattern contient la classe « [ .-] ». Les navigateurs compilent désormais pattern avec le drapeau v (Chrome 112, Firefox 116, Safari 17), où un tiret non échappé dans une classe est une erreur : le motif est alors ignoré et la validation côté client n'existe plus sur les six champs téléphone. Dans un navigateur plus ancien (drapeau u), le motif refuse « +33 6 12 34 56 78 », l'exemple même donné dans l'infobulle, ainsi que « 0033… » et les parenthèses, que le serveur accepte. Le commentaire « cohérent avec psc_valid_phone() » est donc faux dans les deux cas ; le serveur reste la seule validation effective.

**Preuve.** request.php:104 « return '(?:\+33|0)[1-9](?:[ .-]?[0-9]{2}){4}'; ». Vérifié avec Node 26 : new RegExp('^(?:…)$', 'v') lève « Invalid regular expression … Invalid character in character class » ; avec 'u', « +33 6 12 34 56 78 » → false, « 0033612345678 » → false, « (06) 12 34 56 78 » → false, alors que la règle de psc_valid_phone() (suppression de [\s.\-()] puis ^(?:(?:\+|00)33|0)[1-9]\d{8}$) les accepte toutes. Infobulle : guest-request.php:64 « Format attendu : 06 12 34 56 78 ou +33 6 12 34 56 78. ».

**Correction proposée.** Réécrire le motif en échappant le tiret et en couvrant les mêmes formes que le serveur, par exemple « (?:(?:\+|00)33[ .\-]?|0)[1-9](?:[ .\-]?[0-9]{2}){4} », et ajouter au jeu de tests unitaires une table de numéros passée à la fois au motif (drapeaux u et v) et à psc_valid_phone().

**Contre-vérification (confirmé).** Le motif est bien « (?:\+33|0)[1-9](?:[ .-]?[0-9]{2}){4} » (includes/helpers/request.php:103-105) et il est posé sur les six champs cités (templates/guest-request.php:64 et :112, portal-habilitations.php:78, portal-profil.php:39, :43, :251). Rejoué sous Node 26 : avec le drapeau v la compilation échoue (« Invalid character in character class »), donc le motif est ignoré par les navigateurs actuels ; avec le drapeau u il refuse « +33 6 12 34 56 78 » (l'exemple de l'infobulle), « 0033612345678 » et « (06) 12 34 56 78 », que psc_valid_phone() accepte (request.php:81-84). Aucun test ne couvre psc_tel_pattern() (tests/unit/run.php:186-196 ne teste que le serveur) et rien dans docs/feuille-de-route.md n'en fait un choix assumé. Gravité ramenée à basse : le serveur valide dans tous les cas (class-psc-requests.php:382, class-psc-frontend-profil.php:60), la perte se limite au contrôle côté client. La correction proposée compile sous u et v et accepte l'exemple de l'infobulle, mais reste plus stricte que le serveur (parenthèses, « 00 33 6… », groupements comme « 061 234 56 78 » refusés) : elle bloquerait donc en navigateur des numéros valides, il faut un motif réellement aligné ou plus lâche que le serveur.

<a id="cpt-08"></a>

### CPT-08 — Deux textes des écrans Familles et Enfants affirment le contraire du comportement

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-parents.php:240`, `templates/admin-parents.php:22-23`, `includes/class-psc-admin-familles.php:191-210`, `templates/admin-children.php:21`, `includes/class-psc-frontend-enfants.php:14-15`, `templates/portal-enfants.php:187-190`

**Constat.** (1) La confirmation de suppression d'une famille annonce la destruction de ses factures (« … personnes autorisées et factures ? Cette action est irréversible. »), alors que delete_family() ne supprime jamais une facture et anonymise la fiche s'il en reste (décision « Factures émises »). Les messages affichés après coup disent, eux, la vérité. La confirmation ne prévient pas non plus que les déclarations du mois en cours sont purgées avec les enfants, donc qu'une suppression avant la génération de la facture rend ce mois infacturable. (2) L'écran Enfants affirme « Les familles ne peuvent pas ajouter d'enfant elles-mêmes : c'est la mairie qui tient cette liste », alors que le portail propose le formulaire « Ajouter un enfant » (action psc_parent_add_child) et que la documentation des familles le décrit.

**Preuve.** admin-parents.php:240 « Supprimer définitivement cette famille : ses enfants, leurs inscriptions, justificatifs d'assurance, personnes autorisées et factures ? » ; class-psc-admin-familles.php:206-210 « if ($invoices > 0) { $wpdb->update($t_parent, Psc_Privacy::anonymized_parent_fields($id), …) } else { $wpdb->delete(…) } » ; admin-children.php:21 ; class-psc-frontend-enfants.php:14 « add_action('admin_post_nopriv_psc_parent_add_child', … 'handle_parent_add_child') » ; documentation/familles/enfants.md:7 « ## Ajouter un enfant ».

**Correction proposée.** Réécrire la confirmation (« … Ses factures sont conservées et sa fiche anonymisée s'il en existe ; générez d'abord la facture du mois en cours ») et le paragraphe de l'écran Enfants (« Les familles ajoutent leurs enfants depuis leur espace ; utilisez ce formulaire pour le faire à leur place »).

**Contre-vérification (confirmé).** Les deux textes existent tels que cités et contredisent le code. La confirmation de templates/admin-parents.php:240 annonce la suppression des factures, alors que delete_family() ne fait que les compter puis anonymise la fiche s'il en reste (includes/class-psc-admin-familles.php:191-210), conformément à la décision « Factures émises » (docs/feuille-de-route.md:126) et à documentation/rgpd.md:31 ; les messages d'après coup (admin-parents.php:22-23) sont justes. templates/admin-children.php:21 affirme que les familles ne peuvent pas ajouter d'enfant, alors que le portail propose le formulaire (templates/portal-enfants.php:187-190, handler enregistré en class-psc-frontend-enfants.php:14-15, documentation/familles/enfants.md:7) ; ce texte date de la version initiale 2.2.0 et n'a pas suivi. Le point sur le mois en cours est exact : purge_child() efface le planning de l'enfant (class-psc-admin-familles.php:122-126) sans aucun contrôle de déclarations non facturées. Gravité ramenée à basse : défaut de libellé uniquement, l'erreur de la confirmation va dans le sens de la prudence et la documentation dit vrai ; la correction proposée convient, mais l'avertissement sur le mois non facturé reste une simple consigne textuelle, pas un garde-fou.

<a id="cpt-10"></a>

### CPT-10 — Journal d'audit : sortie, réinscription et statut « sans repas » d'un enfant écrits sans famille_id

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-familles.php:262`, `includes/class-psc-admin-familles.php:289-297`, `includes/class-psc-admin-familles.php:307`, `includes/class-psc-admin-familles.php:67-69`, `includes/class-psc-audit.php:394`, `templates/admin-parents.php:46-47`

**Constat.** L'ajout et la suppression d'un enfant par la mairie, comme la correction de fiche par la famille, renseignent famille_id. La sortie, la réinscription et le changement de statut « cantine sans repas » ne le renseignent pas, alors que la famille est connue. Le bouton « Voir le journal de cette famille » filtre strictement sur famille_id : ces trois événements n'y apparaissent pas.

**Preuve.** class-psc-admin-familles.php:262 « Psc_Audit::log('enfant.sortie', array('objet_type' => 'enfant', 'objet_id' => $id, 'enfant_id' => $id, 'meta' => array('annee' => $year_id))); » ; :68 « 'famille_id' => $parent_id, 'enfant_id' => $child_id » pour enfant.creation ; class-psc-audit.php:394 « if (!empty($args['famille_id'])) { $where[] = 'famille_id = %d'; ».

**Correction proposée.** Lire parent_id de l'enfant dans les trois handlers (ce qui valide au passage son existence) et le passer en famille_id.

<a id="cpt-11"></a>

### CPT-11 — Règle de lecture seule de la consultation mairie écrite trois fois, avec deux logiques différentes

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-impersonation.php:162-167`, `includes/class-psc-frontend-base.php:28-34`, `includes/class-psc-frontend-inscriptions.php:67-76`, `includes/class-psc-frontend.php:142-144`

**Constat.** La garde centrale (admin_init, priorité 0) bloque les actions classées « ecriture » et les actions inconnues ayant une variante publique : elle laisse passer « lecture » et « hors_portail ». authed_parent() et ajax_parent() refont le contrôle avec la règle inverse (seule « lecture » passe), par deux blocs copiés-collés. Comme la garde centrale s'exécute avant eux, ces deux blocs ne se déclenchent jamais pour une action « ecriture » ; s'ils se déclenchaient, authed_parent() renverrait vers le message « auth » et non « impersonation_readonly ».

**Preuve.** class-psc-impersonation.php:167 « if ($policy !== 'ecriture' && !($policy === null && $family_hook)) return; » ; class-psc-frontend-base.php:31 et class-psc-frontend-inscriptions.php:70 « if (!isset($policies[$requested]) || $policies[$requested] !== 'lecture') ».

**Correction proposée.** Exposer une seule méthode Psc_Impersonation::allows($action) utilisée par la garde et par les deux socles (ou supprimer les deux copies si la garde centrale est jugée suffisante), et y faire lire aussi la liste read_actions passée au JavaScript.

<a id="cpt-12"></a>

### CPT-12 — Blocs dupliqués dans le périmètre (cookies, préambules, validateurs de date, lectures de famille, libellés)

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-impersonation.php:186-198`, `includes/class-psc-parents.php:714-725`, `includes/class-psc-parents.php:739-750`, `includes/class-psc-messages-frontend.php:106-112`, `includes/class-psc-impersonation.php:342-348`, `includes/class-psc-impersonation.php:403-409`, `includes/class-psc-impersonation.php:207-218`, `includes/class-psc-impersonation.php:370-374`, `includes/class-psc-impersonation.php:424-428`, `includes/helpers/request.php:38-51`, `includes/helpers/request.php:59-72`, `includes/helpers/request.php:121-130`, `includes/helpers/request.php:112-114`, `includes/helpers/request.php:142-143`, `includes/helpers/throttle.php:22-25`, `includes/helpers/throttle.php:64-67`, `includes/class-psc-admin-familles.php:179`, `includes/class-psc-admin-familles.php:430-432`, `includes/class-psc-admin-familles.php:455-457`, `templates/admin-parents.php:147-151`, `templates/admin-impersonate.php:37-39`, `templates/admin-children.php:46`

**Constat.** Même code répété sans enveloppe commune : le tableau d'options de setcookie (path, domain, secure, httponly, samesite) quatre fois ; le préambule méthode POST + nonce + capacité deux fois dans Psc_Impersonation (qui n'utilise pas Psc_Admin_Base::guard()) ; clear_cookie() identique à discard_cookie(true) ; la clôture en masse des consultations d'un agent écrite deux fois à côté de end() ; trois validateurs de date fondés sur la même expression régulière suivie d'un aller-retour DateTime ; la coupure d'âge enfant calculée deux fois ; le calcul « limitation activée » deux fois ; trois SELECT bruts sur psc_parents parce que get_by_id() filtre les inactives ; les libellés des motifs de consultation saisis dans deux gabarits ; Psc_School_Years::active_id() relu dans admin-children.php alors que $psc_active_year_id est fourni pour cela.

**Preuve.** class-psc-impersonation.php:207-218 « public static function clear_cookie() { self::set_cookie('', time() - HOUR_IN_SECONDS); self::$active_cache = null; self::$active_cache_set = true; } » puis « private static function discard_cookie($cache_negative) { self::set_cookie('', time() - HOUR_IN_SECONDS); self::$active_cache = null; self::$active_cache_set = (bool) $cache_negative; } » ; request.php:113 et :142-143 « (new DateTime(date('Y') . '-09-01'))->modify('-3 years') » ; class-psc-admin-familles.php:397 « Lu une fois pour toute la liste » contre admin-children.php:46 « if (!Psc_School_Years::active_id()) ».

**Correction proposée.** Introduire psc_set_cookie($nom, $valeur, $expire), une garde POST commune, un psc_parse_date($valeur, $format) dont dérivent les validateurs, faire appeler psc_child_birthdate_max() par psc_valid_child_birthdate(), un psc_rate_limit_enabled(), un lecteur de famille sans filtre, et une méthode Psc_Impersonation::admin_motif_labels().

<a id="cpt-13"></a>

### CPT-13 — Fonctions, paramètre, enveloppe et branches de compatibilité jamais atteints

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/request.php:59-72`, `includes/helpers/request.php:153-159`, `includes/class-psc-impersonation.php:48`, `includes/class-psc-impersonation.php:114-117`, `includes/class-psc-impersonation.php:29`, `templates/admin-parents.php:39`, `includes/class-psc-parents.php:882-900`, `includes/class-psc-parents.php:298-299`, `includes/helpers/session.php:67-69`

**Constat.** psc_valid_mysql_datetime() n'a aucun appelant dans le dépôt. psc_valid_adult_birthdate() n'est appelée que par les tests unitaires et se déclare elle-même « non câblée ». Le paramètre $months de history_for_family() n'est jamais passé. handle_cleanup() n'enveloppe cleanup() que pour en jeter le retour, que WP-Cron ignore de toute façon (Psc_Login_Tokens::purge_expired est, lui, branché directement). Le test $edit_parent->active est toujours vrai (get_by_id filtre). Les formats de cookie de session à 3, 4 et 5 champs et le jeton de 64 caractères ne peuvent plus exister : une session dure 12 h, un lien 30 min à 24 h, et toutes les familles ont été déconnectées au déploiement de SEC-07 (15/10/2026) ; AGENTS §1 exclut par ailleurs toute couche de compatibilité.

**Preuve.** grep « valid_mysql_datetime » sur tout le dépôt : seule la définition request.php:59. grep « psc_valid_adult_birthdate » : request.php:153 et tests/unit/run.php:227-230. grep « history_for_family » : class-psc-frontend.php:833 et tests/integration/impersonation-retention.php:59, un seul argument. class-psc-impersonation.php:115-117 « public static function handle_cleanup() { self::cleanup(); } ». class-psc-parents.php:882 « } elseif (count($parts) === 5) { // Cookies antérieurs à l'identité de connexion ».

**Correction proposée.** Supprimer les deux validateurs (et les quatre assertions de test), le paramètre $months, l'enveloppe handle_cleanup() (brancher cleanup() directement), la condition toujours vraie, puis les branches 3, 4 et 5 champs de read_session_cookie() et le cas du jeton de 64 caractères, avec la mise à jour des commentaires correspondants.

<a id="cpt-14"></a>

### CPT-14 — Lecture des entrées et validation de formulaire divergentes (tableaux, motif de consultation)

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/request.php:15-32`, `templates/admin-impersonate.php:44-46`, `includes/class-psc-impersonation.php:359-365`

**Constat.** (1) psc_get() rejette explicitement un paramètre tableau ; psc_post() s'en remet à sanitize_text_field() ; psc_get_int() et psc_post_int() passent le tableau à absint(), qui renvoie 1 pour un tableau non vide : « id[]=x » vise donc l'enregistrement n° 1 au lieu d'être refusé (71 appels de psc_post_int, 26 de psc_get_int ; chaque action reste protégée par nonce et capacité ou appartenance). (2) Le champ de détail du motif de consultation porte minlength="5" sans condition : un agent qui choisit « Problème signalé par la famille » et saisit trois caractères est bloqué par le navigateur, alors que l'aide dit « Obligatoire uniquement pour le motif « Autre » » et que le serveur ignore ce détail, et le jette, pour les deux autres motifs.

**Preuve.** request.php:22 « if (!isset($_GET[$key]) || !is_string($_GET[$key])) return $default; » contre :27 « return isset($_GET[$key]) ? absint($_GET[$key]) : $default; » et :31 idem pour $_POST ; admin-impersonate.php:44 « &lt;textarea … minlength="5" maxlength="255" » ; class-psc-impersonation.php:363-365 « $motif_detail = $motif_type === 'autre' ? mb_substr(sanitize_text_field($motif_detail), 0, 255) : null; ».

**Correction proposée.** Dans les quatre lecteurs, renvoyer la valeur par défaut si l'entrée n'est pas scalaire. Retirer minlength du champ (le serveur contrôle déjà) ou le poser par script quand « Autre » est coché.

<a id="cpt-15"></a>

### CPT-15 — Libellés résiduels, chaînes non traduisibles et documentation décalée

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-children.php:78`, `templates/admin-children.php:13`, `templates/admin-children.php:28`, `templates/admin-parents.php:32`, `templates/admin-children.php:142`, `includes/class-psc-admin-familles.php:625`, `documentation/gestion-quotidienne/menus-cantine.md:47`, `templates/admin-parents.php:219`, `documentation/familles/connexion.md:10`, `documentation/familles/aide.md:9`, `includes/class-psc-admin-config.php:172`

**Constat.** (1) La colonne « Allergies alimentaires » n'affiche plus qu'un signalement alimentaire (le texte libre des allergies a été supprimé, décision « Cantine sans repas »). (2) Trois textes renvoient à « l'onglet « Familles » » ou « l'onglet « Enfants » », alors que l'entrée de menu s'appelle « Fiches familles » et qu'il n'y a plus d'onglets. (3) « Examiner » (lien vers la revue d'assurance) et « Ce justificatif a été remplacé. Rechargez la page de revue. » sont écrits en dur, hors __() (AGENTS §4.2). (4) La documentation mairie demande de cliquer sur « Modifier » alors que le bouton s'appelle « Éditer ». (5) La documentation des familles donne le lien de connexion « valable 30 minutes », alors que la durée est un réglage de 5 à 1 440 minutes.

**Preuve.** admin-children.php:78 « esc_html_e('Allergies alimentaires', …) » contre :96 « Signalement alimentaire : échange à prévoir » ; admin-children.php:142 « …">Examiner&lt;/a> » ; class-psc-admin-familles.php:625 « wp_die('Ce justificatif a été remplacé. Rechargez la page de revue.', '', array('response' => 409)); » ; menus-cantine.md:47 « (\*\*Périscolaire › Fiches familles\*\*, \*\*Modifier\*\*, case \*\*Menus de la cantine\*\*) » ; class-psc-admin-config.php:172 « update_option('psc_login_link_ttl_minutes', max(5, min(1440, $login_ttl_minutes))); ».

**Correction proposée.** Renommer la colonne « Signalement alimentaire », remplacer « l'onglet » par le nom des entrées de menu, passer les deux chaînes par esc_html__(), aligner la documentation sur « Éditer » et écrire « 30 minutes par défaut ».

## Constats écartés par la contre-vérification (1)

<a id="cpt-02"></a>

### CPT-02 — Limitation par adresse IP : derrière le proxy inverse du déploiement, rien ne pose PSC_CLIENT_IP_HEADER et tout le monde partage le même quota

**Gravité** : haute · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : réfuté

**Déjà à la feuille de route** : Recoupe P1-18 (fiche de recette de l'hébergement) et SEC-05 (docker-compose.prod.yml), qui ne mentionnent ni l'un ni l'autre l'adresse IP du client.

**Emplacements** : `includes/helpers/throttle.php:81-87`, `includes/helpers/throttle.php:112-136`, `docker-compose.prod.yml:21-22`, `docker-compose.prod.yml:50-57`, `includes/class-psc-parents.php:199-217`, `includes/class-psc-requests.php:335-340`

**Constat.** psc_client_ip() renvoie REMOTE_ADDR tant que la constante PSC_CLIENT_IP_HEADER (ou le filtre psc_client_ip_header) n'est pas définie. Le fichier de déploiement décrit un WordPress en conteneur derrière Nginx Proxy Manager et ajoute au wp-config la seule prise en compte de X-Forwarded-Proto ; la constante n'apparaît ni là, ni dans documentation/installation, ni dans la fiche de recette (seule mention : le commentaire de throttle.php). Dans cette configuration, REMOTE_ADDR est l'adresse du proxy pour tous les visiteurs : les quotas par IP deviennent communs à toute la commune (10 demandes de lien de connexion par heure, 5 demandes d'inscription par heure), et le dépassement est silencieux par conception : la famille lit « lien envoyé » ou « demande envoyée » alors que rien n'est fait. L'adresse IP du journal d'audit et des consultations est de même celle du proxy. Point non vérifiable depuis le dépôt : le wp-config du serveur distant ; à contrôler en priorité.

**Preuve.** throttle.php:113-135 « $remote = … $_SERVER['REMOTE_ADDR'] … $header = defined('PSC_CLIENT_IP_HEADER') ? PSC_CLIENT_IP_HEADER : '' … return $remote ?: '' » ; docker-compose.prod.yml:50-57 « Derrière un reverse proxy … Nginx Proxy Manager … WORDPRESS_CONFIG_EXTRA: if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) …) » sans PSC_CLIENT_IP_HEADER ; class-psc-parents.php:200 « psc_rate_limit_by_ip('ip_', 10, HOUR_IN_SECONDS) » puis :216 « Message identique dans tous les cas » ; class-psc-requests.php:335-340 « psc_rate_limit_by_ip('req_ip_', 5, HOUR_IN_SECONDS) … return true; // Réponse identique ». grep de PSC_CLIENT_IP_HEADER et PSC_TRUSTED_PROXIES sur tout le dépôt : uniquement includes/helpers/throttle.php.

**Correction proposée.** Vérifier le wp-config du serveur distant ; y définir PSC_CLIENT_IP_HEADER (HTTP_X_FORWARDED_FOR) et PSC_TRUSTED_PROXIES, ajouter ces lignes à WORDPRESS_CONFIG_EXTRA de docker-compose.prod.yml, documenter les deux constantes dans documentation/installation et ajouter une ligne à la fiche de recette (deux postes distincts ne partagent pas le quota). Option : avis sur le tableau de bord quand toutes les requêtes récentes arrivent d'une seule adresse privée.

**Contre-vérification (réfuté).** Le code est bien tel que cité (includes/helpers/throttle.php:112-135 ; docker-compose.prod.yml:50-57 sans PSC_CLIENT_IP_HEADER), mais la prémisse « REMOTE_ADDR est l'adresse du proxy pour tous les visiteurs » est fausse pour ce déploiement : docker-compose.prod.yml:34 utilise l'image wordpress:latest, dont Apache active mod_remoteip avec « RemoteIPHeader X-Forwarded-For » et RemoteIPInternalProxy sur les plages privées (10/8, 172.16/12, 192.168/16, 127/8). Vérifié dans le conteneur local de la même image (/etc/apache2/conf-enabled/remoteip.conf) et par une requête portant X-Forwarded-For: 203.0.113.9, journalisée par Apache sous cette adresse ; PHP reçoit donc déjà l'adresse du visiteur dans REMOTE_ADDR dès que Nginx Proxy Manager, qui transmet X-Forwarded-For par défaut, joint le conteneur depuis une adresse privée. La correction proposée serait nuisible : mod_remoteip retire de l'en-tête l'adresse qu'il a consommée, si bien que HTTP_X_FORWARDED_FOR ne contiendrait plus que la partie fournie par le client, et définir PSC_CLIENT_IP_HEADER ferait lire à psc_client_ip() une adresse falsifiable (contournement du quota) ; ce second point découle du fonctionnement documenté de mod_remoteip, je ne l'ai pas rejoué. Reste à contrôler sur le serveur distant, non vérifiable depuis le dépôt : la colonne IP du journal d'audit doit montrer des adresses publiques distinctes, et le port 8085 ne doit pas être joignable hors du proxy (recoupe SEC-05, mis de côté, docs/feuille-de-route.md:22).
