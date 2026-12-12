# Audit du 11/12/2026 — Espace familles

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Le portail familles est sain sur ses fondamentaux : chaque écriture et chaque téléchargement contrôle la propriété côté serveur, les formulaires portent le double jeton (nonce WordPress + jeton famille) à une exception près, le stockage privé des justificatifs est confiné et validé sur le contenu, les sessions sont révocables par époque, et les horodatages suivent AGENTS §4.1. Les défauts relevés sont surtout des incohérences entre les deux portes d'entrée d'une même donnée (formulaire public / portail, création / mise à jour) : le téléphone du titulaire exigé à l'inscription n'arrive jamais sur la fiche du foyer, plusieurs retours de formulaire n'affichent aucun message (dont la confirmation du changement d'e-mail), et la fiche enfant, le profil et le second parent n'appliquent pas les mêmes règles selon l'écran. Le retrait du dépôt d'assurance et des personnes autorisées du formulaire public (commit 92c4a4b, 10/09/2026) a laissé une quantité notable de code, de chaînes et de documentation sans objet. Aucune faille exploitable grave n'a été rencontrée ; un seul point d'écriture sans jeton famille (annulation du changement d'e-mail) est signalé en gravité basse. Non couvert ou non vérifié : rien n'a été exécuté (lecture seule, ni tests ni PHPStan), Psc_Frontend_Inscriptions, les gabarits de planning, guest.js, Psc_Impersonation et Psc_Login_Tokens n'ont été lus que par extraits, et l'écran des factures du portail n'a été que survolé.

## Constats retenus (19)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [FAM-01](#fam-01) | haute | incohérence | M | confirmé | Le téléphone du titulaire, obligatoire à l'inscription, n'est jamais reporté sur la fiche du foyer |
| [FAM-02](#fam-02) | moyenne | incohérence | M | confirmé | Retours de formulaire sans aucun message : confirmation du changement d'e-mail, session expirée, codes non déclarés |
| [FAM-05](#fam-05) | moyenne | incohérence | M | confirmé | Fiche enfant : règles de validation différentes entre le formulaire public et le portail |
| [FAM-07](#fam-07) | moyenne | incohérence | M | confirmé | Personnes autorisées : ajout « pour tous vos enfants » non tenu dans le temps, succès annoncé sur échec partiel |
| [FAM-08](#fam-08) | moyenne | données personnelles | S | confirmé | Journal d'audit des personnes autorisées : nom et e-mail du titulaire écrits dans le résumé, même quand le second parent agit |
| [FAM-09](#fam-09) | moyenne | incohérence | M | confirmé | Assurance : un justificatif en attente ou refusé est annoncé « manquant », libellés et formats divergents, refus sans notification |
| [FAM-13](#fam-13) | moyenne | incohérence | S | non vérifié | Configuration à une seule variante de planning : données nulles lues et popin d'annulation toujours vide |
| [FAM-14](#fam-14) | moyenne | code mort | M | non vérifié | Vestiges du dépôt d'assurance et des personnes autorisées dans le formulaire public (retirés le 10/09/2026) |
| [FAM-03](#fam-03) | basse | incohérence | S | confirmé | Ajout d'un enfant depuis le portail : acceptation du règlement datée sans case à cocher ni version |
| [FAM-04](#fam-04) | basse | incohérence | M | confirmé | Second parent : erreurs mal libellées, retrait qui ignore l'échec, règles d'unicité différentes entre création et mise à jour |
| [FAM-06](#fam-06) | basse | incohérence | M | confirmé | Profil : coordonnées obligatoires à l'inscription mais effaçables ensuite, téléphones stockés bruts |
| [FAM-10](#fam-10) | basse | incohérence | S | confirmé | « Connecté avec » affiche toujours l'e-mail du titulaire, même pour le second parent |
| [FAM-11](#fam-11) | basse | incohérence | S | confirmé | Info-bulle « Modifiable jusqu'au … » calculée pour aujourd'hui et appliquée à toutes les cases redessinées en JavaScript |
| [FAM-12](#fam-12) | basse | incohérence | S | confirmé | Motif HTML des téléphones : ignoré par les navigateurs actuels et contradictoire avec le format annoncé et avec le contrôle serveur |
| [FAM-15](#fam-15) | basse | incohérence | S | non vérifié | Le même code d'erreur de dépôt donne des messages différents selon le formulaire |
| [FAM-16](#fam-16) | basse | sécurité | S | non vérifié | Annulation du changement d'e-mail : seul point d'écriture du portail sans jeton famille |
| [FAM-17](#fam-17) | basse | code mort | S | non vérifié | Code mort divers dans le portail (script en ligne, sélecteurs, options et fonctions jamais appelés) |
| [FAM-18](#fam-18) | basse | redondance | M | non vérifié | Contrôles et listes dupliqués : propriété d'un enfant, validation SEPA, formats de fichier, détection du shortcode |
| [FAM-19](#fam-19) | basse | incohérence | S | non vérifié | Prélèvement SEPA depuis le profil : message trompeur et documentation incomplète |

<a id="fam-01"></a>

### FAM-01 — Le téléphone du titulaire, obligatoire à l'inscription, n'est jamais reporté sur la fiche du foyer

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-requests.php:372-389`, `includes/class-psc-requests.php:570`, `includes/class-psc-requests.php:930-950`, `includes/class-psc-parents.php:1069-1070`, `includes/class-psc-sidscm.php:849-851`, `includes/class-psc-pickup-persons.php:47`, `templates/portal-profil.php:39`, `templates/portal-profil.php:43`

**Constat.** Le formulaire public exige le téléphone du demandeur et l'enregistre dans la demande (psc_requests.telephone). À l'approbation, approve_parent_fields() recopie l'adresse, le paiement et le second parent (téléphone compris), mais aucun champ téléphone du titulaire : les colonnes telephone_mobile / telephone_fixe du foyer ne sont écrites que par « Mon profil ». Tant que la famille ne ressaisit pas son numéro, les contacts d'urgence des intervenants (Psc_Sidscm::emergency_contacts) et la ligne « parent » de la liste des personnes autorisées n'affichent aucun numéro pour le titulaire, alors que celui du second parent, lui, est présent. Le back-office des familles n'affiche ni ne modifie ces deux colonnes : le numéro n'est visible de la mairie que sur la demande.

**Preuve.** requests.php:379 « if ($nom === '' || $prenom === '' || $telephone === '' ... » ; requests.php:949 « 'second_parent_telephone' => $req->second_parent_telephone ?? null, » sans équivalent pour le titulaire ; seules occurrences de telephone_mobile dans class-psc-parents.php : lignes 1069-1070 (longueurs de write_update) ; sidscm.php:850 « $phone(__('Mobile', ...), $parent->telephone_mobile) » ; pickup-persons.php:47 « 'telephone' => (string) ($parent->telephone_mobile ?: $parent->telephone_fixe) ».

**Correction proposée.** Reporter le téléphone de la demande sur telephone_mobile à l'approbation (normalisé par psc_valid_phone), et prévoir une reprise des foyers existants dont les deux colonnes sont vides à partir de la demande approuvée encore conservée (migration de données via Psc_Installer, schéma à valider avant). Ajouter un contrôle dans bin/verify-sessions-demandes.php.

**Contre-vérification (confirmé).** Vérifié : submit_contact() exige le téléphone (includes/class-psc-requests.php:379-389) et le stocke dans la demande (:570), mais approve_parent_fields() (:930-950) ne transmet que second_parent_telephone, et Psc_Parents::insert_family() (includes/class-psc-parents.php:973-1007) n'écrit aucune colonne telephone_\* ; un grep sur tout le dépôt ne trouve qu'un seul écrivain de telephone_mobile/telephone_fixe, « Mon profil » (includes/class-psc-frontend-profil.php:71-72). Les lecteurs sont bien emergency_contacts() (includes/class-psc-sidscm.php:849-851) et parent_entries() (includes/class-psc-pickup-persons.php:47), et templates/admin-parents.php n'a aucun champ téléphone. Aucune décision de docs/feuille-de-route.md §6 ni d'AGENTS.md ne couvre ce point (la piste du §4 point 5 ne concerne que le stockage brut du numéro du demandeur). Circonstance aggravante non relevée : la demande approuvée est purgée 90 jours après la décision (class-psc-requests.php:51, :98), donc le numéro obligatoire disparaît alors complètement. La reprise proposée ne couvrira par conséquent que les demandes décidées depuis moins de 90 jours ; il faut aussi normaliser via psc_valid_phone() car la demande stocke la saisie brute (:389), et les familles créées par la mairie (includes/class-psc-admin-familles.php:443) resteront sans numéro.

<a id="fam-02"></a>

### FAM-02 — Retours de formulaire sans aucun message : confirmation du changement d'e-mail, session expirée, codes non déclarés

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-parents.php:606`, `includes/class-psc-parents.php:610`, `includes/class-psc-parents.php:614`, `includes/class-psc-parents.php:622`, `includes/class-psc-parents.php:640`, `includes/class-psc-parents.php:647`, `includes/class-psc-parents.php:654`, `templates/frontend-guest.php:15-46`, `templates/frontend-portal.php:112-172`, `includes/class-psc-frontend-enfants.php:29`, `includes/class-psc-frontend-enfants.php:48`, `includes/class-psc-frontend-enfants.php:105`, `includes/class-psc-frontend-enfants.php:136`, `includes/class-psc-frontend-profil.php:38`, `includes/class-psc-frontend-documents.php:39`, `includes/class-psc-frontend.php:358-407`

**Constat.** Trois familles de retours n'affichent rien. (1) La confirmation d'une nouvelle adresse révoque toutes les sessions avant de rediriger avec email_changed : la page est donc toujours rendue en vue invité, dont la table de messages ne contient ni email_changed, ni bad_email_token, ni expired_email_token, ni email_taken ; la famille arrive sur le formulaire de connexion sans savoir si le changement a réussi, a expiré ou a été refusé. (2) Les codes « auth » (session expirée au moment d'un envoi, tous les gestionnaires du portail) et « invalid » (enfant introuvable, pas d'année active) n'existent dans aucun des deux gabarits. (3) child_add_failed, reinscription_retiree et reinscription_failed ont bien un message mais ne sont pas listés dans resolve_active_tab() : la famille est renvoyée sur le tableau de bord au lieu de l'onglet où elle agissait.

**Preuve.** parents.php:647 « self::revoke_access((int) $parent->id); » puis :654 « add_query_arg('psc_msg', 'email_changed', $redirect) » ; clés de frontend-guest.php : link_sent, bad_email, bad_token, expired_token, logged_out, request_sent, verified... (aucune clé email_\*) ; enfants.php:48 « if (!$existing) self::parent_form_redirect('invalid'); » ; profil.php:38 « if (!$parent) self::parent_form_redirect('auth'); » ; frontend.php (resolve_active_tab) « 'child_updated', 'child_added', 'child_invalid', 'child_limit', 'child_bad_birthdate', » et « 'reinscription_confirmee', 'reinscription_invalid', 'reinscription_required', ».

**Correction proposée.** Déclarer email_changed, bad_email_token, expired_email_token, email_taken et auth dans frontend-guest.php ; remplacer « invalid » par un code existant (child_invalid) ou le déclarer ; compléter les listes de resolve_active_tab(). Ajouter un test statique (verify ou unitaire) qui croise les codes émis par parent_form_redirect()/add_query_arg('psc_msg') avec les tables des deux gabarits.

**Contre-vérification (confirmé).** Les trois volets sont exacts. (1) maybe_consume_email_change() révoque les accès (includes/class-psc-parents.php:647, psc_bump_session_epoch dans includes/helpers/session.php:78) avant de rediriger avec email_changed (:654) ; shortcode() rend alors templates/frontend-guest.php (includes/class-psc-frontend.php:673-679), dont la table (lignes 15-46) ne contient ni email_changed, ni bad_email_token, ni expired_email_token, ni email_taken — ces clés n'existent que dans templates/frontend-portal.php:142-149, inatteignable après révocation. (2) « auth » et « invalid » (includes/class-psc-frontend-enfants.php:29, :48, :105, :136 ; class-psc-frontend-profil.php:38 ; class-psc-frontend-documents.php:39) ne figurent dans aucun des deux gabarits ; les tests ne vérifient que le code dans l'URL (tests/menu-emails.spec.ts:131, bin/verify-write-integrity.php:168), jamais un message. (3) child_add_failed, reinscription_retiree et reinscription_failed ont un texte (frontend-portal.php:117, :153-154) mais sont absents de resolve_active_tab() (class-psc-frontend.php:373-405), et form_page_url() ne porte pas d'onglet. Gravité ramenée à moyenne : aucune donnée n'est perdue ni exposée, c'est un défaut d'information sur des parcours rares ; la correction proposée est valable (penser aussi à retirer email_changed de la liste « profil », jamais atteinte).

<a id="fam-05"></a>

### FAM-05 — Fiche enfant : règles de validation différentes entre le formulaire public et le portail

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-requests.php:464-466`, `includes/class-psc-requests.php:21`, `includes/class-psc-frontend-enfants.php:62`, `includes/class-psc-frontend-enfants.php:132-133`, `includes/class-psc-frontend-enfants.php:143`, `includes/class-psc-school-years.php:675`, `includes/helpers/settings.php:23-24`

**Constat.** Le formulaire public exige prénom, nom, classe et date de naissance. Le portail accepte une classe vide (l'option « — Classe — » de classe_options() est une valeur valide) à l'ajout, et la modification d'identité remplace silencieusement une date de naissance absente ou invalide par NULL. Un enfant sans classe ni date de naissance est ensuite proposé en « sortie » par le plan de passage d'année. Le plafond d'enfants diffère aussi : 5 dans la demande (Psc_Requests::MAX_CHILDREN), 10 dans le portail (psc_max_children_per_user).

**Preuve.** enfants.php:62 « 'date_naissance' => $naissance ?: null » ; school-years.php:675 « '' => '— Classe —' » ; requests.php:21 « const MAX_CHILDREN = 5; » ; settings.php:24 « return apply_filters('psc_max_children_per_user', 10); ».

**Correction proposée.** Extraire une validation unique de la fiche enfant (prénom, nom, classe non vide, date valide) appelée par Psc_Requests::submit_children() et par les deux gestionnaires du portail ; refuser l'effacement de la date au lieu de l'annuler ; documenter ou aligner les deux plafonds.

**Contre-vérification (confirmé).** Le formulaire public exige prénom, nom, classe et date valide (includes/class-psc-requests.php:464-466) ; le portail n'exige que prénom et nom (includes/class-psc-frontend-enfants.php:36, :114), accepte la classe vide puisque '' est une clé de classe_options() (enfants.php:132-133, includes/class-psc-school-years.php:675) et que le select et la date n'ont pas « required » (templates/portal-enfants.php:202, :210), et la modification écrit NULL pour une date absente ou invalide (enfants.php:62). Conséquences vérifiées : un tel enfant est proposé en « sortie » par build_promotion_plan() (school-years.php:572-577), et il est aussi ignoré sans message par la réinscription des familles (includes/class-psc-frontend-reinscription.php:113-115), ce que le constat ne mentionne pas. Aucune décision de la feuille de route ne couvre ce choix ; l'ajout par le portail n'est pas modéré par la mairie, d'où la gravité maintenue. Réserve : l'écart de plafond 5/10 n'est pas un défaut — MAX_CHILDREN borne les lignes d'une demande (requests.php:21, :457), psc_max_children_per_user() est un garde-fou anti-remplissage par compte (includes/helpers/settings.php:19-24) ; noter aussi que la saisie par la mairie accepte elle-même une classe vide (includes/class-psc-admin-familles.php:34, :64), à inclure dans la validation unique proposée.

<a id="fam-07"></a>

### FAM-07 — Personnes autorisées : ajout « pour tous vos enfants » non tenu dans le temps, succès annoncé sur échec partiel

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-frontend-pickup.php:84-105`, `includes/class-psc-pickup-persons.php:225-247`, `includes/class-psc-frontend-enfants.php:103-158`, `templates/portal-habilitations.php:5-13`, `templates/portal-habilitations.php:68`, `templates/portal-habilitations.php:98-100`, `templates/frontend-portal.php:48-49`

**Constat.** Le portail n'offre que l'ajout pour toute la fratrie (boucle sur les enfants actifs, une ligne par enfant) et l'écran affirme « Une personne ajoutée l'est pour tous vos enfants ». Or un enfant ajouté plus tard n'hérite d'aucune personne déjà déclarée, rien ne dédoublonne un second ajout de la même personne, et l'ajout est déclaré réussi dès qu'un seul enfant l'a reçu (les autres peuvent avoir atteint le plafond de 8). Sans enfant actif l'onglet n'offre aucune action. Psc_Pickup_Persons::update() ne contrôle pas le retour SQL avant d'écrire l'historique. Le texte d'accueil (étape 3) situe encore ces personnes dans « Mes enfants ».

**Preuve.** pickup.php:100 « $result = Psc_Pickup_Persons::add($child->id, $fields, 'parent'); » dans la boucle, succès si au moins un ajout ; portal-habilitations.php:8 « Une personne ajoutée l'est pour tous vos enfants » ; champ caché child_id (:68) et JSON children (:98-100) jamais lus par le gestionnaire.

**Correction proposée.** Trancher avec la mairie : liste au niveau du foyer (schéma à valider) ou liste par enfant avec copie à l'ajout d'un enfant. À court terme : signaler l'échec partiel (code dédié), dédoublonner sur prénom+nom+téléphone, vérifier le retour de $wpdb->update() dans update(), corriger le texte d'accueil.

**Contre-vérification (confirmé).** Le gestionnaire boucle sur les enfants actifs et annonce le succès dès qu'un seul ajout passe (includes/class-psc-frontend-pickup.php:98-104) ; add() ne dédoublonne rien et refuse au plafond de 8 (includes/class-psc-pickup-persons.php:187-216), et handle_parent_add_child() ne recopie aucune personne (includes/class-psc-frontend-enfants.php:103-158), alors que l'écran et la doc promettent « pour tous vos enfants » (templates/portal-habilitations.php:8, documentation/familles/personnes-autorisees.md:14). update() ignore bien le retour de $wpdb->update() avant d'écrire l'historique (pickup-persons.php:237-246), l'onglet est vide sans enfant actif (portal-habilitations.php:5/114) et l'étape 3 de l'accueil situe encore ces personnes dans « Mes enfants » (templates/frontend-portal.php:48-49). Aucune décision de docs/feuille-de-route.md §6 ne couvre ce point (seule la suppression logique et l'historique append-only y figurent, ligne 146). Précisions : le champ caché child_id est renseigné par portal.js:383 en édition mais n'est lu par aucun gestionnaire, et quand tous les enfants sont au plafond le message renvoyé (« Nom, prénom et téléphone sont obligatoires… », frontend-portal.php:171) est lui aussi trompeur ; la correction proposée est pertinente, le volet schéma relevant du point d'arrêt AGENTS §3.1.

<a id="fam-08"></a>

### FAM-08 — Journal d'audit des personnes autorisées : nom et e-mail du titulaire écrits dans le résumé, même quand le second parent agit

**Gravité** : moyenne · **Catégorie** : données personnelles · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-pickup-persons.php:298-316`, `includes/class-psc-pickup-persons.php:355-358`, `includes/class-psc-parents.php:556-570`, `includes/class-psc-audit.php:833`

**Constat.** resolve_actor() compose le libellé « Prénom Nom (e-mail) » à partir de la fiche du foyer, donc toujours avec l'identité du titulaire, y compris lorsque la session est celle du second parent. Ce libellé est injecté dans le champ resume du journal d'audit, alors que la convention du plugin (Psc_Parents::actor_label, « sans nom ni e-mail (RGPD-04) ») est de n'y écrire aucune donnée nominative. L'effacement d'une famille ne nettoie ces résumés que par recherche d'aiguilles dans le texte.

**Preuve.** pickup-persons.php:305 « trim($parent->prenom . ' ' . $parent->nom) . ' (' . $parent->email . ')' » ; :355-358 résumé d'audit construit avec « $actor['label'] » ; parents.php:556-570 docblock « sans nom ni e-mail (RGPD-04) ».

**Correction proposée.** Utiliser Psc_Parents::actor_label() (ou session_login_role() pour distinguer titulaire et second parent) dans le résumé d'audit ; garder le libellé nominatif uniquement dans pickup_history si la mairie le souhaite, en nommant le bon responsable.

**Contre-vérification (confirmé).** resolve_actor() compose « Prénom Nom (e-mail) » à partir de la fiche foyer, donc du titulaire quelle que soit la session (includes/class-psc-pickup-persons.php:298-307), et ce libellé est injecté dans le resume du journal (pickup-persons.php:355-358) ainsi que dans pickup_history.acteur_label et retiree_par (:340, :270). Cela contredit la décision §6 « résumés par identifiant, jamais par nom ou e-mail » (docs/feuille-de-route.md:142) et la convention appliquée par Psc_Audit::resolve_actor() (includes/class-psc-audit.php:288-306) ; aucun contrôle amont ne filtre le résumé (log_unsafe ne fait que tronquer, audit.php:157-160). L'effacement ne rattrape ces lignes que par aiguilles (audit.php:833), ce qui échoue si le nom ou l'e-mail a changé entre-temps. Réserve sur la correction : Psc_Parents::actor_label() est private (includes/class-psc-parents.php:556) ; le plus simple est de retirer le libellé du résumé, l'acteur étant déjà porté par acteur_libelle, et de traiter séparément le libellé nominatif de pickup_history (mauvais responsable nommé quand le second parent agit).

<a id="fam-09"></a>

### FAM-09 — Assurance : un justificatif en attente ou refusé est annoncé « manquant », libellés et formats divergents, refus sans notification

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-frontend.php:155`, `includes/class-psc-frontend-inscriptions.php:114-118`, `templates/portal-planning-1.php:86`, `templates/portal-planning-1.php:105-110`, `templates/portal-enfants.php:16`, `templates/portal-enfants.php:41`, `templates/portal-enfants.php:138`, `templates/portal-enfants.php:154`, `templates/portal-enfants.php:213`, `templates/portal-assurance-gate.php:29`, `templates/admin-assurances.php:21`, `includes/class-psc-admin-assurances.php`, `includes/class-psc-assurances.php:53`, `templates/frontend-portal.php:124`, `includes/class-psc-pickup-persons.php:121`

**Constat.** En revue manuelle, le planning reste bloqué tant que le justificatif n'est pas approuvé, mais les messages disent « assurance manquante / non fournie » alors que la famille vient de déposer un fichier (statut pending) ou a été refusée. Le même état s'appelle « Manquante » dans Mes enfants et « À fournir » ailleurs ; les champs de dépôt sont libellés « (PDF) » avec accept=".pdf,.jpg,.jpeg,.png" alors que la barrière d'assurance annonce correctement « PDF, JPG ou PNG — 1 Mo maximum » ; la colonne s'intitule « Allergies alimentaires » et son data-label « Alimentation à signaler ». L'écran de modération demande un « Message à la famille (obligatoire en cas de refus) » mais handle_review() n'envoie aucun e-mail : la famille ne découvre le refus qu'en revenant sur le portail. Plusieurs chaînes affichées ne sont pas traduisibles (AGENTS §4.2).

**Preuve.** portal-enfants.php:154 label « (PDF) » avec « accept=".pdf,.jpg,.jpeg,.png" » ; portal-assurance-gate.php:29 « Justificatif d’assurance scolaire (PDF, JPG ou PNG — 1 Mo maximum) » ; admin-assurances.php:21 « Message à la famille (obligatoire en cas de refus) » ; pickup-persons.php:121 « 'Autre' » en dur.

**Correction proposée.** Distinguer dans les messages de blocage les statuts missing / pending / rejected (avec le motif du refus) ; unifier les libellés via une fonction unique (Psc_Assurances::status_label() traduite, libellé de formats généré depuis la liste des types) ; ajouter un modèle d'e-mail éditable « justificatif refusé » (AGENTS §8) ; passer les chaînes en dur par __().

**Contre-vérification (confirmé).** Les faits cités existent : message « n'a pas été fournie » pour tout statut non approuvé (includes/class-psc-frontend.php:155, includes/class-psc-frontend-inscriptions.php:114-118), « Assurance scolaire manquante » dans Planning - 1 pour pending/rejected (templates/portal-planning-1.php:86, 105-110, 186), « Manquante » (templates/portal-enfants.php:138) contre « À fournir » (includes/class-psc-assurances.php:53), libellé « (PDF) » avec accept jpg/png (portal-enfants.php:154/162 et 213/214), en-tête « Allergies alimentaires » contre data-label « Alimentation à signaler » (:16, :41), chaînes non traduisibles (assurances.php:53, templates/frontend-portal.php:124, includes/class-psc-pickup-persons.php:121). handle_review() n'envoie aucun e-mail (includes/class-psc-admin-assurances.php:9-27) et aucun modèle « assurance » n'existe dans Psc_Mailer, alors que le champ s'intitule « Message à la famille » (templates/admin-assurances.php:21). Nuance qui borne l'impact : l'écran principal Planning - 2 passe par la barrière qui affiche le bon statut et le motif du refus (templates/portal-assurance-gate.php:12-19, templates/portal-planning-2.php:171-176), et la revue manuelle n'est pas le mode par défaut (assurances.php:41-43) ; le constat sur les messages vaut donc surtout pour Planning - 1 et l'erreur AJAX. Aucune décision de la feuille de route ne tranche l'absence de notification ; la correction proposée est adaptée (modèle éditable, AGENTS §8).

<a id="fam-13"></a>

### FAM-13 — Configuration à une seule variante de planning : données nulles lues et popin d'annulation toujours vide

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : CM-02 (deux écrans de planning) dans la feuille de route ; nouveau : effet concret sur la popin d'annulation et lecture d'une variable nulle.

**Emplacements** : `includes/class-psc-frontend.php:723-724`, `includes/class-psc-frontend.php:759-785`, `includes/class-psc-frontend.php:797-800`, `includes/class-psc-frontend.php:809-812`, `includes/helpers/settings.php:133-152`

**Constat.** psc_planning_variants() ne renvoie plus que ['cantine2'], mais render() ne remplit $psc_planning_data que si l'onglet « cantine » existe. Le code qui suit lit pourtant $psc_planning_data['active_child'] (sur null) et construit les candidats à l'annulation à partir de year_declared, jamais renseigné dans cette configuration : la popin « Annulation prestations » du tableau de bord est donc toujours vide. $psc_planning_variant est affecté deux fois et jamais lu. Le docblock de psc_planning_variants() décrit un réglage de l'écran Réglages qui n'existe plus.

**Preuve.** frontend.php:724 « $psc_planning_data = null » ; :759 « if (!empty($psc_portal_tabs['cantine'])) » ; :797-800 lecture de « $psc_planning_data['active_child'] » ; settings.php:146-152 retour figé sur 'cantine2' sous un docblock (:133-145) décrivant une option.

**Correction proposée.** Soit calculer year_declared indépendamment de la variante affichée, soit retirer le chemin « cantine » et la popin ; supprimer $psc_planning_variant et réécrire le docblock.

<a id="fam-14"></a>

### FAM-14 — Vestiges du dépôt d'assurance et des personnes autorisées dans le formulaire public (retirés le 10/09/2026)

**Gravité** : moyenne · **Catégorie** : code mort · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend.php:141`, `includes/class-psc-frontend.php:166`, `includes/class-psc-frontend.php:173-183`, `includes/class-psc-frontend.php:198-199`, `includes/class-psc-frontend.php:202-208`, `includes/class-psc-frontend.php:236-238`, `includes/class-psc-frontend.php:571-576`, `templates/frontend-guest.php:15-46`, `templates/frontend-guest.php:56`, `includes/class-psc-assurances.php:128-142`, `includes/class-psc-assurances.php:257-387`, `includes/class-psc-assurances.php:194`, `includes/class-psc-assurances.php:265`, `includes/class-psc-requests.php:487`, `documentation/gestion-quotidienne/moderation-inscriptions.md:14`, `documentation/gestion-quotidienne/moderation-inscriptions.md:18`, `documentation/gestion-quotidienne/documents-assurance.md:19-20`, `templates/frontend-portal.php:48-49`

**Constat.** Depuis le commit 92c4a4b, Psc_Requests ne lit plus aucun fichier ($_FILES absent) et fixe personnes_autorisees à un tableau vide. Il reste pourtant : les messages et contextes d'erreur du wizard pour l'assurance et les personnes autorisées (assurance_\*, pickup_person_incomplete, child_allergy_\*), une vingtaine de clés PSC.i18n jamais lues par le JavaScript (summary_none, phone, insurance, insurance_unreadable, pickup_\*, link_placeholder, phone_pattern_title, postcode_pattern_title, day_0 à day_6, recap_month, recap_year) ainsi que la clé PSC.readonly, Psc_Assurances::pending_rel_path() (appelée seulement par bin/verify-document-writes.php) et toute la mécanique de zone d'attente et de promotion après approbation, qui ne sert plus qu'à d'éventuelles demandes antérieures au 10/09/2026. Cette mécanique porte de plus une incohérence d'année (année civile de rentrée via psc_rentree_year() à la promotion, date_debut de l'année scolaire au dépôt). La documentation de modération décrit encore « la présence de leur assurance » sur la demande.

**Preuve.** requests.php:487 « 'personnes_autorisees' => array(), » ; assurances.php:194 « $rentree_year = (int) date('Y', strtotime($year->date_debut)); » face à :265 « $rentree_year = psc_rentree_year(); » ; frontend.php:175 « 'insurance' => __('Justificatif d’assurance scolaire (PDF)', ...) » sans lecteur dans assets/js ; frontend.php:141 « 'readonly' => Psc_Parents::is_impersonated(), » alors que psc-ajax.js lit [data-psc-readonly="1"].

**Correction proposée.** Vérifier en base qu'aucune demande en attente ne porte de justificatif en zone d'attente, puis retirer la mécanique pending/promote, les clés i18n, les messages et contextes morts, et mettre à jour les deux pages de documentation et le texte d'accueil de l'étape 3.

<a id="fam-03"></a>

### FAM-03 — Ajout d'un enfant depuis le portail : acceptation du règlement datée sans case à cocher ni version

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Lié à P2-14 (feuille de route) ; nouveau : la date est écrite sans consentement recueilli ni version.

**Emplacements** : `includes/class-psc-frontend-enfants.php:180`, `includes/class-psc-school-years.php:386-407`, `templates/portal-enfants.php:188-229`, `includes/class-psc-privacy.php:717-718`

**Constat.** Le formulaire « Ajouter un enfant » du portail ne présente aucune case d'acceptation du règlement, mais l'inscription à l'année est créée avec reglement_accepted_at = maintenant et sans reglement_version_id. La base affirme donc une acceptation que la famille n'a pas donnée pour cet enfant, et enfreint l'invariant documenté dans enroll() (date et version « jamais l'une sans l'autre »). Cette date ressort dans l'export des données personnelles.

**Preuve.** enfants.php:180 « Psc_School_Years::enroll($child_id, $year_id, $classe, 'inscrit', current_time('mysql')) » ; signature school-years.php:386 « enroll($child_id, $school_year_id, $classe, $statut = 'inscrit', $reglement_accepted_at = null, $reglement_version_id = null) ».

**Correction proposée.** Soit ajouter la case d'acceptation au formulaire et passer Psc_Document_Versions::current_id(), soit ne rien horodater (null) et laisser la réinscription porter l'acceptation. Décision métier à poser en question fermée à la mairie.

**Contre-vérification (confirmé).** Le formulaire « Ajouter un enfant » (templates/portal-enfants.php:188-229) n'a aucune case de règlement, et create_child_with_document() appelle enroll(..., 'inscrit', current_time('mysql')) sans version (includes/class-psc-frontend-enfants.php:180), alors que l'approbation d'une demande (includes/class-psc-requests.php:1021) et la réinscription (includes/class-psc-frontend-reinscription.php:52, :131-133) passent une acceptation réelle et sa version. enroll() écrit alors reglement_version_id = NULL (includes/class-psc-school-years.php:402-407), et l'export affiche pour cet enfant « version antérieure au suivi des versions » (includes/class-psc-privacy.php:717-718, class-psc-document-versions.php:88), ce qui est faux pour un ajout récent. Aucune décision de la feuille de route ne l'assume (P2-14 y est « livré » sauf le circuit SEPA). Gravité abaissée : la colonne n'est lue que par l'export, rien n'en dépend fonctionnellement, et le foyer a déjà accepté le règlement à son inscription (parents.reglement_accepted_at) ; la correction en deux options avec question à la mairie est appropriée.

<a id="fam-04"></a>

### FAM-04 — Second parent : erreurs mal libellées, retrait qui ignore l'échec, règles d'unicité différentes entre création et mise à jour

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-frontend-profil.php:202`, `includes/class-psc-frontend-profil.php:224-241`, `includes/class-psc-parents.php:959`, `includes/class-psc-parents.php:1049`, `includes/class-psc-parents.php:1128`, `includes/class-psc-parents.php:377`, `includes/class-psc-parents.php:625`, `templates/portal-profil.php:229`, `includes/class-psc-pickup-persons.php:51`

**Constat.** Quatre écarts sur le même objet. (1) Tout code d'erreur non prévu de Psc_Parents::update() — notamment psc_identity_busy (verrou d'identité occupé) — est affiché « téléphone invalide ». (2) Le retrait du second parent ignore le résultat de l'écriture puis révoque les accès et annonce le succès, même si la ligne n'a pas été modifiée. (3) À la création, un e-mail de second parent égal à celui du titulaire est refusé ; en mise à jour, email_in_use() exclut le foyer courant et l'accepte donc. (4) Le pré-contrôle d'unicité de request_email_change() ne regarde que les foyers actifs (get_by_email) alors que la confirmation regarde tous les foyers (email_in_use) : la famille reçoit un lien de confirmation voué à l'échec « email_taken ». En outre un second parent sans prénom ni nom mais avec e-mail n'apparaît ni dans « Mon profil » ni dans les personnes autorisées alors que son adresse ouvre la session.

**Preuve.** profil.php:202 « $codes[...] ?? 'second_parent_bad_phone' » ; parents.php:959 rejet « $second_email === $email » ; parents.php:1128 « email_in_use($normalized_email, $parent_id) » ; portal-profil.php:229 « $psc_has_second_parent » calculé sur prénom/nom seuls ; pickup-persons.php:51 même test.

**Correction proposée.** Table de codes exhaustive avec repli générique (profil_error) ; tester le retour de update() avant de révoquer ; refuser en mise à jour l'e-mail du titulaire du même foyer ; utiliser email_in_use() dès la demande de changement ; fonder la présence du second parent sur un helper unique (prénom, nom ou e-mail).

**Contre-vérification (confirmé).** Tous les écarts existent : repli « second_parent_bad_phone » pour tout code inconnu, dont psc_identity_busy (includes/class-psc-frontend-profil.php:197-202, includes/class-psc-parents.php:1048-1049) ; retour de update() ignoré avant révocation et message de succès (profil.php:224-241) ; create refuse second_email === email (parents.php:959) alors que write_update appelle email_in_use() en excluant le foyer courant (parents.php:1128, :102-110) ; request_email_change() contrôle via get_by_email(), limité à active = 1 (parents.php:377, :67), quand la confirmation contrôle tous les foyers (parents.php:625) ; présence du second parent calculée sur prénom/nom seuls (templates/portal-profil.php:229, includes/class-psc-pickup-persons.php:51) alors que l'e-mail seul ouvre la session (parents.php:67) — et un troisième critère existe dans includes/class-psc-sidscm.php:854. Gravité abaissée : les deux premiers cas ne surviennent que sur échec d'écriture ou verrou occupé plus de 10 s (parents.php:81), très improbable sur une installation unique, et les autres sont des cas limites. Correction à ajuster : remplacer get_by_email() par email_in_use($new, $parent_id) dans la demande de changement lèverait le refus actuel de prendre l'adresse de son propre second parent (email_in_use exclut le foyer) — il faut cumuler les deux contrôles, sous identity_lock() ; et le test du retour de update() doit distinguer false/WP_Error de 0 (aucune ligne modifiée = succès).

<a id="fam-06"></a>

### FAM-06 — Profil : coordonnées obligatoires à l'inscription mais effaçables ensuite, téléphones stockés bruts

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Feuille de route §4 point 5 (pistes) : « téléphone du demandeur stocké brut, second parent normalisé ». Nouveau : les champs obligatoires à l'inscription sont effaçables depuis le profil.

**Emplacements** : `includes/class-psc-frontend-profil.php:58-66`, `includes/class-psc-frontend-profil.php:71-72`, `includes/class-psc-parents.php:1086`, `includes/class-psc-parents.php:1136-1140`, `includes/class-psc-frontend.php:479`, `templates/portal-profil.php:27`, `templates/portal-profil.php:31`, `templates/portal-profil.php:68`, `templates/portal-profil.php:72`, `templates/portal-profil.php:76`, `includes/class-psc-requests.php:379-384`

**Constat.** Nom, prénom, téléphone, adresse, code postal et ville sont exigés par le formulaire public, mais « Mon profil » ne porte aucun attribut required et le gestionnaire ne valide un champ que s'il est renseigné : une famille peut vider son nom et son adresse (écrits NULL), ce qui touche l'en-tête des factures à venir et le titre du tableau de bord. Les téléphones du titulaire sont enregistrés tels que saisis, alors que celui du second parent est normalisé en chiffres par la même classe.

**Preuve.** profil.php:71 « 'telephone_mobile' => psc_post('profil_tel_mobile'), » face à parents.php:1136-1140 (second parent normalisé via psc_valid_phone) ; frontend.php:479 « 'title' => $parent->nom !== '' ? sprintf(__('Famille %s'...), $parent->nom) : __('Bienvenue'...) » ; requests.php:379 contrôle de complétude absent de profil.php:58-66.

**Correction proposée.** Appliquer dans handle_parent_update_profile() la même complétude que submit_contact() (au minimum nom, prénom, adresse, code postal, ville), ajouter required aux champs, et enregistrer la valeur normalisée renvoyée par psc_valid_phone().

**Contre-vérification (confirmé).** Exact : aucun champ de « Mon profil » n'est « required » hormis l'e-mail (templates/portal-profil.php:27, :31, :68, :72, :76), le gestionnaire ne contrôle que les valeurs renseignées (includes/class-psc-frontend-profil.php:58-66) et write_update() écrit NULL pour une chaîne vide (includes/class-psc-parents.php:1085-1086) ; les téléphones du titulaire passent bruts (profil.php:71-72) quand celui du second parent est normalisé (parents.php:1134-1141). C'est toutefois un choix écrit dans le code (« Champs facultatifs », profil.php:53-57), cohérent avec les foyers créés par la mairie avec e-mail et nom seuls (includes/class-psc-admin-familles.php:443), et l'incohérence d'assainissement des téléphones est déjà notée comme piste dans docs/feuille-de-route.md §4 point 5 (pour le numéro du demandeur). Impact réel faible : la facture se replie sur l'e-mail et omet l'adresse (includes/class-psc-invoices.php:1313-1326), l'écran intervenants nettoie le numéro pour le lien tel: (includes/class-psc-sidscm.php:842), et la mairie peut corriger nom et adresse. Détail non relevé : un nom vidé est NULL, donc le test « $parent->nom !== '' » (includes/class-psc-frontend.php:479) affiche « Famille » suivi de rien au lieu de « Bienvenue ». La correction proposée bloquerait l'enregistrement du profil des foyers créés par la mairie tant qu'ils n'ont pas tout complété : à trancher avec elle avant de rendre ces champs obligatoires.

<a id="fam-10"></a>

### FAM-10 — « Connecté avec » affiche toujours l'e-mail du titulaire, même pour le second parent

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/frontend-portal.php:100-101`, `includes/class-psc-parents.php:806-821`

**Constat.** L'en-tête du portail affiche $parent->email, c'est-à-dire l'adresse du titulaire du foyer, alors que la session sait distinguer le second parent (session_login_role()). Le second parent connecté avec sa propre adresse voit donc celle de l'autre responsable présentée comme son identifiant de connexion.

**Preuve.** frontend-portal.php:100-101 « Connecté avec » suivi de « $parent->email » ; parents.php:806-821 session_login_role() renvoie titulaire ou second.

**Correction proposée.** Afficher second_parent_email quand session_login_role() vaut « second » ; couvrir par un test Playwright de connexion du second parent (data-testid account-email).

**Contre-vérification (confirmé).** templates/frontend-portal.php:100-101 affiche sans condition $parent->email sous « Connecté avec », alors que Psc_Parents::session_login_role() distingue titulaire et second parent (includes/class-psc-parents.php:806-821) et que le profil s'en sert déjà (templates/portal-profil.php:50-58). Le seul test (tests/parent-connu.spec.ts:248) couvre le titulaire ; la décision §6 « Second parent » (docs/feuille-de-route.md:138) ne porte que sur le changement d'adresse et le journal, pas sur cet affichage. Gravité abaissée : simple libellé erroné, sans fuite (le second parent voit déjà l'adresse du titulaire dans Mon profil) ni effet sur les droits. Correction valable, à condition de garder $parent->email en repli quand le rôle vaut '' (consultation mairie, cookie sans identité).

<a id="fam-11"></a>

### FAM-11 — Info-bulle « Modifiable jusqu'au … » calculée pour aujourd'hui et appliquée à toutes les cases redessinées en JavaScript

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-frontend.php:221`, `assets/js/planning-2.js:207`, `templates/portal-planning-2.php:314`, `includes/helpers/lock.php:96-106`

**Constat.** Le gabarit PHP calcule l'échéance de chaque jour (psc_lock_message($date)). La chaîne transmise au JavaScript est en revanche calculée une seule fois pour la date du jour ; dès que la grille est redessinée par renderExceptionTable() (changement d'enfant, de mois, enregistrement), toutes les cases non verrouillées portent la même info-bulle, dont l'échéance — aujourd'hui moins le délai de 48 h — est déjà passée.

**Preuve.** frontend.php:221 « 'modifiable_until' => psc_lock_message(current_time('Y-m-d')), » ; planning-2.js:207 « btn.title = day.locked ? t('locked_title') : t('modifiable_until'); » ; portal-planning-2.php:314 « ... : psc_lock_message($date) ».

**Correction proposée.** Renvoyer l'échéance par jour dans l'état JSON du planning (champ lock_message de chaque cellule) et l'utiliser dans buildRow() ; supprimer la clé i18n globale.

**Contre-vérification (confirmé).** Le gabarit calcule bien l'échéance par jour (templates/portal-planning-2.php:314) mais la clé i18n est figée sur la date du jour (includes/class-psc-frontend.php:221) et buildRow() l'applique à toute case non verrouillée (assets/js/planning-2.js:207), renderExceptionTable() reconstruisant tout le tbody (planning-2.js:231-241, appelé en :332) ; aucun autre usage de modifiable_until ni champ lock_message dans l'état JSON (grep sur assets/js, includes, templates). Avec le délai de 48 h, psc_lock_message() (includes/helpers/lock.php:96-105) rend alors une échéance antérieure à aujourd'hui sur des cases encore ouvertes. Gravité abaissée : il ne s'agit que d'un attribut title (invisible au tactile, absent du texte lecteur d'écran en :222), le verrou réel étant appliqué côté serveur et par day.locked. La correction proposée (échéance par jour dans l'état JSON) est la bonne.

<a id="fam-12"></a>

### FAM-12 — Motif HTML des téléphones : ignoré par les navigateurs actuels et contradictoire avec le format annoncé et avec le contrôle serveur

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : CPT-07.

**Emplacements** : `includes/helpers/request.php:97-105`, `includes/helpers/request.php:81-84`, `templates/portal-profil.php:39`, `templates/portal-profil.php:43`, `templates/portal-profil.php:251`, `templates/portal-habilitations.php:78`, `templates/guest-request.php:64`, `templates/guest-request.php:112`, `includes/class-psc-frontend.php:198`

**Constat.** psc_tel_pattern() contient la classe « [ .-] ». Les navigateurs compilent désormais l'attribut pattern avec le drapeau v (norme HTML), dans lequel un tiret non échappé est une erreur de syntaxe : le motif est alors ignoré et aucun contrôle n'a lieu côté client sur les six champs téléphone. Là où le motif s'applique encore (drapeau u), il refuse « +33 6 12 34 56 78 », pourtant donné en exemple dans le message d'aide, ainsi que les formes « 00 33 … » et avec parenthèses que psc_valid_phone() accepte. Le docblock le dit « cohérent avec psc_valid_phone() ».

**Preuve.** request.php:104 « return '(?:\+33|0)[1-9](?:[ .-]?[0-9]{2}){4}'; » ; vérification hors dépôt sous Node 26 : new RegExp('^(?:…)$','v') → « Invalid character in character class » ; avec 'u' : « +33 6 12 34 56 78 => false » ; frontend.php:198 « Format attendu : 06 12 34 56 78 ou +33 6 12 34 56 78. » ; request.php:82-83 « preg_replace('/[\s.\-()]/', ...) » puis « /^(?:(?:\+|00)33|0)[1-9]\d{8}$/ ».

**Correction proposée.** Réécrire le motif en échappant le tiret et en acceptant les mêmes formes que le serveur, par exemple (?:(?:\+|00) ?33 ?|0)[1-9](?:[ .\-]?[0-9]{2}){4}, et ajouter un test unitaire qui compile le motif avec le drapeau v et le confronte aux cas de psc_valid_phone().

**Contre-vérification (confirmé).** psc_tel_pattern() renvoie bien « (?:\+33|0)[1-9](?:[ .-]?[0-9]{2}){4} » (includes/helpers/request.php:103-105), posé sur six champs (templates/portal-profil.php:39, 43, 251 ; templates/portal-habilitations.php:78 ; templates/guest-request.php:64, 112). Revérifié sous Node 26 : compilation avec le drapeau v → « Invalid character in character class » (motif donc ignoré par les navigateurs conformes à la norme HTML) ; avec u, « +33 6 12 34 56 78 » → false alors que c'est l'exemple du title, et « 0033… » → false alors que psc_valid_phone() l'accepte (request.php:81-84). Gravité abaissée : le contrôle serveur existe partout (includes/class-psc-frontend-profil.php:60, includes/class-psc-requests.php:382 et 429, includes/class-psc-pickup-persons.php:172), l'effet se limite à l'absence de retour immédiat côté client, ou au refus du format annoncé sur d'anciens navigateurs. La correction proposée compile avec v et accepte l'exemple, mais reste incomplète : elle refuse encore « (06) 12 34 56 78 » et les regroupements autres que par paires que le serveur admet ; aucun test ne couvre ce motif (grep tests/ et bin/ vide).

<a id="fam-15"></a>

### FAM-15 — Le même code d'erreur de dépôt donne des messages différents selon le formulaire

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-enfants.php:128-129`, `includes/class-psc-frontend-documents.php:51-56`, `includes/class-psc-frontend-reinscription.php:119`, `includes/class-psc-assurances.php:151-174`, `templates/frontend-portal.php:127`

**Constat.** Psc_Assurances::validate_upload() renvoie required, too_large, partial, failed ou invalid_type. Chaque gestionnaire a sa propre table de correspondance : à l'ajout d'un enfant, un envoi partiel ou en échec devient « justificatif requis » ; au dépôt depuis les documents, les codes non prévus deviennent « échec de l'envoi » ; la réinscription a une troisième table. Le plafond « 1 Mo » est en outre écrit en dur dans le message alors qu'il provient d'une constante.

**Preuve.** enfants.php:128-129 repli sur « assurance_required » ; documents.php:51-56 repli sur « assurance_upload_failed » ; frontend-portal.php:127 « 1 Mo ».

**Correction proposée.** Une méthode unique Psc_Assurances::upload_error_notice($code) renvoyant le code psc_msg, utilisée par les trois gestionnaires ; message construit avec size_format() du plafond.

<a id="fam-16"></a>

### FAM-16 — Annulation du changement d'e-mail : seul point d'écriture du portail sans jeton famille

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : non faite

**Recoupe** : SAC-05.

**Emplacements** : `includes/class-psc-parents.php:658-686`, `templates/portal-profil.php:12`, `includes/helpers/session.php:142-176`, `includes/class-psc-frontend-base.php:23`

**Constat.** Tous les formulaires du portail passent par authed_parent(), qui exige le jeton lié au foyer (psc_parent_nonce) en plus du nonce WordPress, précisément parce que les familles ne sont pas des utilisateurs WordPress et partagent donc le même nonce d'utilisateur anonyme. handle_cancel_email_change() ne vérifie que check_admin_referer('psc_cancel_email_change') puis la session : une page tierce disposant de ce nonce anonyme (visible par n'importe quel foyer sur son propre profil) peut faire annuler le changement d'adresse en attente d'une famille connectée. L'impact se limite à une nuisance (le changement doit être redemandé).

**Preuve.** parents.php:659 « check_admin_referer('psc_cancel_email_change'); » sans appel à psc_parent_nonce ; portal-profil.php:12 formulaire avec le seul wp_nonce_field ; aucun filtre nonce_user_logged_out dans includes/.

**Correction proposée.** Ajouter psc_parent_nonce_field('psc_cancel_email_change') au formulaire et faire passer le gestionnaire par la même vérification que authed_parent().

<a id="fam-17"></a>

### FAM-17 — Code mort divers dans le portail (script en ligne, sélecteurs, options et fonctions jamais appelés)

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : PRA-13 (scripts en ligne, dont portal-enfants.php) ; nouveau : ce script ne cible plus aucun élément, il peut être supprimé au lieu d'être déplacé.

**Emplacements** : `templates/portal-enfants.php:231-257`, `assets/js/frontend.js:343`, `assets/js/portal.js:410`, `assets/js/portal.js:422-431`, `assets/js/psc-dialog.js:80`, `assets/js/psc-ajax.js:137`, `includes/class-psc-document-versions.php:78`, `includes/class-psc-pickup-persons.php:73-78`, `includes/helpers/request.php:59`, `includes/helpers/request.php:153`, `includes/class-psc-frontend.php:723`, `includes/class-psc-frontend.php:765`

**Constat.** Le script en ligne de portal-enfants.php cible des identifiants (psc-new-food-allergy-toggle, -field, psc-new-food-allergies, psc-new-food-allergy-consent) qui n'existent plus dans aucun gabarit. Le sélecteur .psc-child-update-form de frontend.js ne correspond à aucun élément. L'option cancelSelector de initToggleAddBlock (portal.js) et l'option returnFocus de psc-dialog.js ne sont jamais passées ; blocksAction est exporté par psc-ajax.js sans consommateur externe. Côté PHP : Psc_Document_Versions::all(), Psc_Pickup_Persons::authorized_for_child() et psc_valid_mysql_datetime() n'ont aucun appelant ; psc_valid_adult_birthdate() n'est appelée que par tests/unit/run.php ; $psc_planning_variant est affectée et jamais lue.

**Preuve.** Recherche de « Document_Versions::all », « authorized_for_child( » et « psc_valid_mysql_datetime » dans les .php et .ts du dépôt : seules les définitions et deux mentions en docblock (pickup-persons.php:36, :81) ressortent.

**Correction proposée.** Supprimer ces éléments ; pour le script en ligne, la suppression pure règle aussi l'occurrence correspondante de PRA-13.

<a id="fam-18"></a>

### FAM-18 — Contrôles et listes dupliqués : propriété d'un enfant, validation SEPA, formats de fichier, détection du shortcode

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-base.php:71-80`, `includes/class-psc-frontend-enfants.php:45-47`, `includes/class-psc-frontend-documents.php:44-46`, `includes/class-psc-frontend-documents.php:84-86`, `includes/class-psc-frontend-pickup.php:23-29`, `includes/class-psc-frontend-profil.php:111-127`, `includes/class-psc-requests.php:522-547`, `includes/class-psc-assurances.php:162-166`, `includes/class-psc-assurances.php:196-200`, `includes/class-psc-assurances.php:243`, `includes/helpers/files.php:262`, `includes/class-psc-frontend.php:93-95`, `includes/class-psc-frontend.php:122-124`, `includes/class-psc-frontend.php:629-633`, `templates/portal-enfants.php:103`, `templates/portal-habilitations.php:5`

**Constat.** owned_child() existe dans la classe de base mais la requête de propriété « enfant du foyer » est réécrite à la main à quatre endroits. La validation du mandat SEPA (IBAN, BIC, titulaire, adresse, acceptation) est dupliquée entre l'activation depuis le profil et Psc_Requests::submit_payment(). La liste des formats acceptés figure à quatre endroits en PHP et dans les attributs accept des gabarits. Le test « la page contient le shortcode » est répété trois fois dans Psc_Frontend. Enfin portal-habilitations.php dépend de $psc_active_children, variable définie par portal-enfants.php : l'ordre d'inclusion des gabarits est un couplage implicite.

**Preuve.** documents.php:44-46 et :84-86, enfants.php:45-47, pickup.php:23-29 : requêtes « WHERE id = %d AND parent_id = %d » équivalentes à owned_child() (base.php:71-80) ; portal-habilitations.php:5 lit « $psc_active_children » défini à portal-enfants.php:103.

**Correction proposée.** Appeler owned_child() partout ; extraire la validation SEPA dans une fonction partagée renvoyant un WP_Error ; exposer une constante/fonction unique des formats et en dériver accept et libellés ; factoriser le test du shortcode ; calculer $psc_active_children dans Psc_Frontend::render().

<a id="fam-19"></a>

### FAM-19 — Prélèvement SEPA depuis le profil : message trompeur et documentation incomplète

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-profil.php:107-109`, `includes/class-psc-frontend-profil.php:123-124`, `templates/portal-profil.php:84-115`, `documentation/familles/profil-paiement.md`

**Constat.** Une famille déjà en prélèvement qui renvoie le formulaire d'activation reçoit le message de succès « prélèvement activé, e-mail envoyé » sans qu'aucune écriture ni aucun envoi n'ait lieu. La documentation famille ne mentionne pas que le BIC est obligatoire alors que le gestionnaire le refuse vide, et situe le bloc « Consultations » en bas de page alors qu'il est le deuxième bloc du gabarit.

**Preuve.** profil.php:107-109 redirection « profil_sepa_enabled » lorsque le mode est déjà prélèvement ; profil.php:123-124 contrôle du BIC ; portal-profil.php:84-115 bloc consultations placé avant le second parent.

**Correction proposée.** Rediriger sans message (ou avec un message neutre « déjà actif ») dans le cas déjà activé ; corriger les deux phrases de profil-paiement.md.
