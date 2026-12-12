# Audit du 11/12/2026 — Commentaires — templates, JS, CSS, thème

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre : 90 fichiers texte (18 113 lignes), dont 70 commentés, pour 609 commentaires (1 518 lignes) relevés par script puis relus dans leur contexte. Environ 90 sont des annotations d'outillage à conserver (62 « translators: », une trentaine de phpcs:ignore, @var et en-têtes WordPress). L'ensemble est sain : la grande majorité explique un pourquoi (ratios de contraste RGAA, contournements CSS, décisions RGPD, courses AJAX), aucun code désactivé n'est laissé en commentaire, et les renvois vers des classes ou méthodes PHP vérifiés par grep existent tous. Je juge superflus environ 150 commentaires (25 %), presque tous des bannières de section CSS/JS, et faux ou périmés 14 commentaires (2 %), dont un qui décrit à tort le modèle d'authentification de l'écran intervenants. Les 5 fichiers les plus chargés sont assets/css/portal.css (84 commentaires, 241 lignes), assets/css/portal-light.css (57), assets/js/sidscm.js (48), assets/css/sidscm.css (33) et assets/js/planning-2.js (26). Non couvert : les gabarits d'administration ont été relus autour de chaque commentaire et dans leurs scripts en ligne, pas ligne à ligne ; theme/Archive/Archive.zip et les binaires n'ont pas été ouverts. Hors mission, à transmettre : templates/portal-planning-2.php:338 affiche « Verrouillé (48 h) » en dur alors que le délai est réglable (psc_lock_hours()), et templates/portal-enfants.php:231-258 garde un script en ligne visant des éléments psc-new-food-allerg\* qui n'existent plus.

## Constats retenus (31)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [CMD-01](#cmd-01) | haute | commentaire | S | non vérifié | sidscm.js : le commentaire décrit une authentification par code renvoyé à chaque appel, qui n'existe plus |
| [CMD-02](#cmd-02) | moyenne | commentaire | S | non vérifié | frontend-guest.php : « erreurs de connexion en bandeau classique » alors que deux d'entre elles partent en popin auto-masquée |
| [CMD-03](#cmd-03) | moyenne | commentaire | S | non vérifié | portal.css : « chaque écran porte le lien vers l'autre » alors que la bascule a été retirée de Planning - 2 |
| [CMD-04](#cmd-04) | moyenne | commentaire | S | non vérifié | portal.css : l'en-tête dit ne jamais toucher aux pages de connexion et de demande, que le même fichier habille plus bas |
| [CMD-05](#cmd-05) | moyenne | commentaire | S | non vérifié | portal.css : « Mes enfants : 7 colonnes dont un champ libre (allergies alimentaires) » — champ supprimé, 8 colonnes |
| [CMD-06](#cmd-06) | moyenne | commentaire | S | non vérifié | psc-ajax.js : en-tête « mécanique commune à tous les écrans » fausse, et surtout composée d'historique |
| [CMD-07](#cmd-07) | moyenne | commentaire | S | non vérifié | psc-dialog.js : « popins du plugin », « chaque écran » — les modales de l'administration n'y passent pas |
| [CMD-08](#cmd-08) | moyenne | commentaire | S | non vérifié | sidscm.js : « la gestion reste dans "Mon profil" » — les personnes autorisées se gèrent dans l'onglet Habilitations |
| [CMD-09](#cmd-09) | moyenne | commentaire | S | non vérifié | sidscm.js : la forme documentée de state.children omet trois champs lus par le code |
| [CMD-10](#cmd-10) | moyenne | commentaire | S | non vérifié | Écran intervenants : des commentaires parlent encore de cases à cocher, disparues avec le pointage à trois états |
| [CMD-11](#cmd-11) | moyenne | commentaire | S | non vérifié | admin-supplier-settings.php : en-tête périmé (« champ déplacé tel quel », une seule option) et mention d'historique |
| [CMD-12](#cmd-12) | moyenne | commentaire | S | non vérifié | portal-planning-2.php : l'en-tête annonce « Quatre zones » et en énumère cinq |
| [CMD-13](#cmd-13) | moyenne | commentaire | S | non vérifié | portal-habilitations.php : « requête unique » pour un appel qui ne fait aucune requête |
| [CMD-14](#cmd-14) | moyenne | commentaire | S | non vérifié | theme/Archive/readme.txt : polices, version testée et nom de dossier périmés |
| [CMD-15](#cmd-15) | basse | commentaire | S | non vérifié | Renvois vers des documents absents du dépôt, ou mal orientés |
| [CMD-16](#cmd-16) | basse | commentaire | M | non vérifié | portal.css : environ 25 commentaires superflus sur 84 (30 %) — bannières de section et paraphrases |
| [CMD-17](#cmd-17) | basse | commentaire | S | non vérifié | portal-light.css : environ 15 commentaires superflus sur 57 (26 %), dont un double en-tête |
| [CMD-18](#cmd-18) | basse | commentaire | S | non vérifié | frontend.css : 12 bannières de section sur 21 commentaires (57 %) |
| [CMD-19](#cmd-19) | basse | commentaire | S | non vérifié | theme/Archive/assets/css/psc-theme.css : 11 bannières de section sur 12 commentaires |
| [CMD-20](#cmd-20) | basse | commentaire | S | non vérifié | portal.js : environ 11 commentaires superflus sur 24 (46 %) |
| [CMD-21](#cmd-21) | basse | commentaire | S | non vérifié | planning-2.js : environ 9 commentaires superflus sur 26 (35 %) |
| [CMD-22](#cmd-22) | basse | commentaire | S | non vérifié | sidscm.css : environ 7 commentaires superflus sur 33 (21 %) |
| [CMD-23](#cmd-23) | basse | commentaire | S | non vérifié | sidscm.js : environ 7 commentaires superflus sur 48 (15 %) — bannières de section |
| [CMD-24](#cmd-24) | basse | commentaire | S | non vérifié | guest.js : 5 bannières et 2 mentions d'historique sur 21 commentaires |
| [CMD-25](#cmd-25) | basse | commentaire | S | non vérifié | frontend.js : environ 6 commentaires superflus sur 23 (26 %) |
| [CMD-26](#cmd-26) | basse | commentaire | S | non vérifié | email/layout.php : 5 commentaires HTML sur 6 sont des bannières, expédiées dans chaque e-mail |
| [CMD-27](#cmd-27) | basse | commentaire | S | non vérifié | menu-preview.js : expression régulière faite de caractères combinants invisibles, sans commentaire |
| [CMD-28](#cmd-28) | basse | commentaire | S | non vérifié | banking.js : contrôle de la clé RIB sans aucune explication (table de conversion et coefficients magiques) |
| [CMD-29](#cmd-29) | basse | commentaire | S | non vérifié | planning-2.js : deux astuces non évidentes sans commentaire (réordonnancement par appendChild, date forcée à midi) |
| [CMD-30](#cmd-30) | basse | commentaire | S | non vérifié | guest.js : MAX_CHILDREN = 5 recopie une constante serveur sans le dire |
| [CMD-31](#cmd-31) | basse | commentaire | S | non vérifié | email/layout.php : expression régulière qui ampute le titre, sans explication |

<a id="cmd-01"></a>

### CMD-01 — sidscm.js : le commentaire décrit une authentification par code renvoyé à chaque appel, qui n'existe plus

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/sidscm.js:78`, `assets/js/sidscm.js:113`, `assets/js/sidscm.js:126`, `includes/class-psc-sidscm.php:286`

**Constat.** Le commentaire affirme que le code d'accès est revalidé côté serveur à chaque appel et « toujours envoyé depuis l'état courant ». Dans le code, state.code n'est jamais renseigné : il est remis à '' dès le déverrouillage et au verrouillage. Les appels suivants sont authentifiés par le jeton de session et le registre des intervenants ; Psc_Sidscm::code_valid() ne sert plus que de repli pour l'ancien code partagé. Le commentaire induit en erreur sur la règle de sécurité de l'écran intervenants.

**Preuve.** sidscm.js:78-81 « Le code d'accès est revalidé côté serveur à chaque appel (voir Psc_Sidscm::code_valid) : toujours envoyé depuis l'état courant » ; sidscm.js:113 « state.code = ''; » puis :114 « state.sessionToken = data.session_token || ''; » ; class-psc-sidscm.php:287-288 « if ($token !== '') { $actor = get_transient(self::session_key($token)); ».

**Correction proposée.** Réécrire le commentaire : après le déverrouillage, seuls session_token et intervenant_id authentifient les appels (registre revérifié à chaque requête, SEC-03) ; le champ code n'est rempli que par unlock(). Retirer au passage state.code, devenu inutile.

<a id="cmd-02"></a>

### CMD-02 — frontend-guest.php : « erreurs de connexion en bandeau classique » alors que deux d'entre elles partent en popin auto-masquée

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/frontend-guest.php:47`, `templates/frontend-guest.php:54`, `assets/js/frontend.js:393`

**Constat.** Le commentaire annonce que les confirmations vont en popin auto-masquée et les erreurs de connexion en bandeau classique. La liste des popins contient pourtant bad_token et expired_token, deux erreurs de connexion (lien invalide, lien expiré), qui disparaissent donc seules au bout de 3 s. Seule bad_email reste en bandeau.

**Preuve.** frontend-guest.php:47-48 « // Confirmations : popin auto-masquée (cf. assets/js/frontend.js). // Erreurs de connexion : bandeau classique en haut de page. » ; :54 « $psc_toast_messages = array('link_sent', 'logged_out', 'bad_token', 'expired_token', 'request_sent'); » ; frontend.js:393 « setTimeout(function () { hideToast(toast); }, 3000); ».

**Correction proposée.** Trancher : soit retirer bad_token et expired_token de $psc_toast_messages (le commentaire redevient vrai et l'erreur reste lisible), soit corriger le commentaire. La première option est la plus cohérente avec frontend-portal.php:174 (« Erreurs à corriger : bandeau classique, le temps de lire et d'agir »).

<a id="cmd-03"></a>

### CMD-03 — portal.css : « chaque écran porte le lien vers l'autre » alors que la bascule a été retirée de Planning - 2

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : CM-02 (feuille de route §2) — nouveau : la bascule de Planning - 2 que CM-02 décrit n'existe plus depuis la 5.1.1.

**Emplacements** : `assets/css/portal.css:1776`, `templates/portal-planning-2.php:29`, `templates/portal-planning-1.php:29`

**Constat.** Le commentaire présente la bascule entre les deux plannings comme une exigence portée par chaque écran. Depuis la 5.1.1 (commit e911cac, « bascule retirée de son écran »), seul Planning - 1 rend .psc-planning-switch. Dans Planning - 2, la variable $psc_show_both est encore calculée mais plus jamais lue. Les deux variantes étant exposées par défaut, Planning - 1 n'est joignable que par son URL directe.

**Preuve.** portal.css:1776-1777 « Bandeau de bascule entre les deux variantes (exigence fonctionnelle : la mairie tranche sur pièces ; chaque écran porte le lien vers l'autre). » ; portal-planning-2.php:29 « $psc_show_both  = !empty($psc_portal_tabs['cantine']); » (seule occurrence dans le fichier) ; grep « psc-planning-switch » dans templates/ : portal-planning-1.php:30 uniquement.

**Correction proposée.** Corriger le commentaire (« bascule portée par Planning - 1 seulement ») et supprimer la variable morte de portal-planning-2.php:29. Aligner aussi la ligne CM-02 de la feuille de route et le PHPDoc de Psc_Frontend::planning_tab_defs(), qui parlent encore de « la bascule de Planning - 2 ».

<a id="cmd-04"></a>

### CMD-04 — portal.css : l'en-tête dit ne jamais toucher aux pages de connexion et de demande, que le même fichier habille plus bas

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : FA-04 (découpage du CSS du portail) — le découpage par composant réglerait aussi ce point.

**Emplacements** : `assets/css/portal.css:1`, `assets/css/portal.css:1303`

**Constat.** L'en-tête du fichier affirme que tout est scopé sous .psc-portal et que la connexion et la demande d'inscription gardent frontend.css. Le même fichier contient à partir de la ligne 1303 toute la « Vue invité v2 », scopée sous .psc-guest, qui habille précisément ces deux pages.

**Preuve.** portal.css:3-4 « Scopé sous .psc-portal : ne touche jamais aux pages non redessinées (connexion, demande d'inscription) qui gardent frontend.css. » ; portal.css:1304-1305 « Vue invité v2 ("Vue visiteur") — menu public + connexion + demande d'inscription en 4 étapes. Scopé sous .psc-guest ».

**Correction proposée.** Réécrire l'en-tête : le fichier couvre le portail connecté (.psc-portal), la vue invité (.psc-guest) et les écrans Planning ; retirer la phrase sur les pages non redessinées.

<a id="cmd-05"></a>

### CMD-05 — portal.css : « Mes enfants : 7 colonnes dont un champ libre (allergies alimentaires) » — champ supprimé, 8 colonnes

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/css/portal.css:986`, `templates/portal-enfants.php:23`

**Constat.** Le commentaire justifie la largeur minimale du tableau par un champ libre d'allergies. Ce texte libre a été supprimé (RGPD-10, migration 4.20.0) et remplacé par un badge booléen. Le tableau compte aujourd'hui 8 colonnes : Prénom, Nom, Classe, Naissance, Régime, Alimentation à signaler, Actif, action.

**Preuve.** portal.css:986 « /\* Mes enfants : 7 colonnes dont un champ libre (allergies alimentaires) — » ; portal-enfants.php:41-42 « &lt;td data-label="&lt;?php esc_attr_e('Alimentation à signaler', …); ?>"> … &lt;span class="psc-badge-warn">&lt;?php esc_html_e('Échange mairie à prévoir', …); ?> ».

**Correction proposée.** Mettre le commentaire à jour (« 8 colonnes : la largeur min-content déborde… ») sans mention d'un champ libre d'allergies, et revérifier que min-width: 760px reste la bonne valeur.

<a id="cmd-06"></a>

### CMD-06 — psc-ajax.js : en-tête « mécanique commune à tous les écrans » fausse, et surtout composée d'historique

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/psc-ajax.js:1`, `assets/js/psc-ajax.js:90`, `assets/js/psc-message-notifications.js:47`, `assets/js/psc-messages-admin.js:30`

**Constat.** L'en-tête de 25 lignes présente le fichier comme la mécanique AJAX commune à tous les écrans. Deux scripts du périmètre n'y passent pas : les notifications de messages font leur propre fetch(), sans l'en-tête X-Requested-With ni le code « network », et l'éditeur de messages utilise $.post. Le reste de l'en-tête et le commentaire de la ligne 90 racontent l'état antérieur du code, ce qui relève de git.

**Preuve.** psc-ajax.js:2 « Appels AJAX WordPress — mécanique commune à tous les écrans. » ; :4 « Chacun des quatre écrans portait son propre enrobage de fetch() » ; :90-91 « deux des quatre écrans l'omettaient » ; psc-message-notifications.js:47 « window.fetch(config.ajaxUrl, { » ; psc-messages-admin.js:30 « $.post(PSC_MESSAGES.ajaxUrl, targetData()) ».

**Correction proposée.** Réduire l'en-tête aux deux garanties et à la différence envelope() / data(), en nommant les scripts qui l'utilisent (frontend, portal, planning-2, sidscm, admin-calendar-v2). Supprimer le récit historique. Faire passer psc-message-notifications.js par PscAjax.envelope(), ou dire qu'il en est exclu.

<a id="cmd-07"></a>

### CMD-07 — psc-dialog.js : « popins du plugin », « chaque écran » — les modales de l'administration n'y passent pas

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/psc-dialog.js:1`, `assets/js/admin-calendar-v2.js:113`, `templates/admin-calendar-v2.php:88`, `templates/admin-supplier-orders.php:121`

**Constat.** L'en-tête annonce que tout ce qu'une popin modale doit faire est concentré ici pour les popins du plugin. PscDialog n'est chargé et appelé que par portal.js. La modale de fermeture du calendrier et celle de la commande fournisseur gèrent elles-mêmes hidden, sans piège de focus ; la première n'a pas non plus role="dialog". L'en-tête contient en outre un paragraphe d'historique (« Les popins étaient de simples blocs… »).

**Preuve.** psc-dialog.js:2 « Sémantique de dialogue pour les popins du plugin — RGAA 7.1 / 7.3. » ; :7-8 « Tout ce qu'une popin modale doit faire est concentré ici ; chaque écran se contente de deux appels » ; admin-calendar-v2.js:120-121 « modal.hidden = false; backdrop.hidden = false; » ; admin-calendar-v2.php:88 « &lt;div id="psc-cal2-modal" class="psc-cal2-modal" hidden> » ; class-psc-frontend.php:251 « psc-dialog : sémantique de dialogue des popins du portail ».

**Correction proposée.** Restreindre l'en-tête aux popins du portail famille et retirer l'historique. À signaler au lot accessibilité : brancher les deux modales d'administration sur PscDialog.

<a id="cmd-08"></a>

### CMD-08 — sidscm.js : « la gestion reste dans "Mon profil" » — les personnes autorisées se gèrent dans l'onglet Habilitations

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/sidscm.js:428`, `includes/class-psc-frontend.php:316`, `templates/portal-habilitations.php:10`

**Constat.** Le JSDoc de renderAuthPanel() renvoie la gestion des personnes autorisées vers « Mon profil ». Côté famille, cette gestion se fait dans l'onglet « Habilitations » ; portal-profil.php ne contient aucun formulaire de personne autorisée.

**Preuve.** sidscm.js:427-428 « (parents + éventuel second parent + tiers ajoutés côté famille) — la gestion reste dans "Mon profil". » ; class-psc-frontend.php:316-317 « $tabs['habilitations'] = array('label' => __('Habilitations', …) » ; portal-habilitations.php:10 « data-pickup-add-all-trigger ».

**Correction proposée.** Remplacer « Mon profil » par « l'onglet Habilitations du portail famille ».

<a id="cmd-09"></a>

### CMD-09 — sidscm.js : la forme documentée de state.children omet trois champs lus par le code

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/sidscm.js:34`, `assets/js/sidscm.js:437`, `assets/js/sidscm.js:545`, `assets/js/sidscm.js:551`

**Constat.** Le commentaire donne la forme d'un enfant reçu du serveur avec huit clés. Le code lit aussi c.authorized, c.allergies et c.MSR, que le serveur envoie bien (class-psc-sidscm.php:743-751). Une forme documentée incomplète est plus trompeuse qu'une absence de forme.

**Preuve.** sidscm.js:34 « children: [],  // { id, prenom, nom, classe, diet, GM: [jours], CANT: [jours], GS: [jours] } » ; :437 « var persons = c.authorized || []; » ; :545 « (svc === 'CANT' && c.allergies) » ; :551 « (c.MSR || []).indexOf(day) ».

**Correction proposée.** Compléter : « { id, prenom, nom, classe, diet, allergies, GM, CANT, MSR, GS: [jours], authorized: [...] } », ou renvoyer à Psc_Sidscm::ajax_data() comme source unique.

<a id="cmd-10"></a>

### CMD-10 — Écran intervenants : des commentaires parlent encore de cases à cocher, disparues avec le pointage à trois états

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/sidscm.js:38`, `assets/css/sidscm.css:3`

**Constat.** Depuis le pointage Présent / Absent (5.38.0), l'écran n'a plus aucune case à cocher : ni le JS ni le CSS n'en contiennent. Deux commentaires la mentionnent encore, alors que sidscm.css:673 dit lui-même « plus de case à cocher ».

**Preuve.** sidscm.js:38 « // childId => bool, replié par défaut, survit aux re-rendus (checkbox, départ...) » ; sidscm.css:3-4 « densité "outil de travail" : texte et cases à cocher plus grands que côté famille » ; grep « checkbox » dans sidscm.js et sidscm.css : seule occurrence, le commentaire de la ligne 38.

**Correction proposée.** sidscm.js:38 : « survit aux re-rendus (pointage, heure) ». sidscm.css:3 : « texte et boutons de pointage plus grands ».

<a id="cmd-11"></a>

### CMD-11 — admin-supplier-settings.php : en-tête périmé (« champ déplacé tel quel », une seule option) et mention d'historique

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-supplier-settings.php:5`, `templates/admin-supplier-settings.php:18`, `templates/admin-supplier-settings.php:52`

**Constat.** L'en-tête décrit un champ unique déplacé depuis Réglages, avec la même option psc_supplier_email. L'onglet enregistre aujourd'hui trois options : adresse du fournisseur, copie à la mairie (5.46.0) et nom de l'établissement. Le commentaire de la ligne 18 (« voit l'adresse ») est dépassé de la même façon. Le récit du déplacement et le renvoi « §6 » relèvent de git.

**Preuve.** admin-supplier-settings.php:5-7 « Champ déplacé tel quel depuis Réglages (réorganisation du menu, §6) — même option (psc_supplier_email), même validation, seule l'action d'enregistrement change » ; :52 « name="supplier_email" », :61 « name="supplier_cc_email" », :69 « name="supplier_etablissement" ».

**Correction proposée.** Ne garder que : « Rendu comme onglet « Réglages »… : ni wrap ni &lt;h1> ici. Trois options du fournisseur, enregistrées par Psc_Admin_Cantine::handle_save_supplier_settings() ». Ligne 18 : « voit les réglages sans formulaire voué au refus ».

<a id="cmd-12"></a>

### CMD-12 — portal-planning-2.php : l'en-tête annonce « Quatre zones » et en énumère cinq

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/portal-planning-2.php:7`, `templates/portal-planning-2.php:344`

**Constat.** Le PHPDoc d'en-tête annonce quatre zones de haut en bas puis liste a, b, c, d et e. Le gabarit porte bien cinq repères, le récapitulatif fratrie (e) ayant été ajouté sans mettre le décompte à jour.

**Preuve.** portal-planning-2.php:7 « \* Quatre zones de haut en bas : » ; :19 « \*  e. Récapitulatif fratrie (mois et année, blocs à filet abricot). » ; :344 « &lt;?php /\* e. Récapitulatif fratrie \*/ ?> ».

**Correction proposée.** Écrire « Cinq zones », ou supprimer le décompte.

<a id="cmd-13"></a>

### CMD-13 — portal-habilitations.php : « requête unique » pour un appel qui ne fait aucune requête

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/portal-habilitations.php:12`, `includes/class-psc-pickup-persons.php:42`

**Constat.** Le commentaire justifie l'appel hors boucle par une « requête unique ». Psc_Pickup_Persons::parent_entries() ne lit pas la base : elle construit un tableau à partir de l'objet $parent déjà chargé.

**Preuve.** portal-habilitations.php:12 « $psc_parent_rows = Psc_Pickup_Persons::parent_entries($parent); // requête unique : les deux parents sont les mêmes pour chaque enfant » ; class-psc-pickup-persons.php:42-47 « public static function parent_entries($parent) { $list = array(array('role' => …, 'prenom' => (string) $parent->prenom, ».

**Correction proposée.** Supprimer le commentaire (le calcul hors boucle se lit seul) ou écrire « calculé une fois : les deux parents valent pour tous les enfants ».

<a id="cmd-14"></a>

### CMD-14 — theme/Archive/readme.txt : polices, version testée et nom de dossier périmés

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `theme/Archive/readme.txt:10`, `theme/Archive/readme.txt:14`, `theme/Archive/readme.txt:37`, `theme/Archive/style.css:30`

**Constat.** Le readme du thème annonce les polices Fraunces + Work Sans, alors que le thème ne charge et n'utilise que Public Sans, ce que le même readme dit d'ailleurs ligne 30. Il se dit testé avec le plugin v2.1.0 (le plugin est en 5.46.0) et demande de copier un dossier « montgeroult-familles » alors que le dossier du dépôt s'appelle theme/Archive.

**Preuve.** readme.txt:10 « (bleu encre/abricot terracotta, Fraunces + Work Sans). » ; :30 « La police (Public Sans) est servie par le thème lui-même » ; :37 « Testé avec le plugin "Périscolaire - Inscriptions" v2.1.0 » ; style.css:30 « font-family: 'Public Sans', -apple-system, sans-serif; ».

**Correction proposée.** Remplacer « Fraunces + Work Sans » par « Public Sans », retirer ou actualiser la version testée (thème 1.2.0, plugin 5.36.0 ou plus pour la bascule de thème), préciser le nom du dossier à déployer.

<a id="cmd-15"></a>

### CMD-15 — Renvois vers des documents absents du dépôt, ou mal orientés

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/guest.js:69`, `assets/css/portal.css:2`, `assets/css/portal.css:6`, `assets/css/portal.css:1174`, `assets/css/portal.css:1770`, `assets/css/portal.css:545`, `templates/email/supplier-order.php:4`, `templates/frontend-portal.php:200`, `templates/portal-planning-2.php:4`, `theme/Archive/assets/css/fonts.css:3`

**Constat.** Plusieurs commentaires s'appuient sur un « handoff » ou des maquettes (« Family Portal v2 / v3.dc », « Email Commande Fournisseur.dc.html ») dont aucun fichier n'existe dans le dépôt (find -iname '\*handoff\*' ne trouve rien ; ces noms n'apparaissent que dans les commentaires). Le pourquoi qu'ils invoquent est invérifiable. fonts.css cite « TODO P2-06 » alors que TODO.md est devenu docs/audits/2026-09-06-audit-protection-des-donnees.md. portal.css:545 renvoie « plus haut » à une règle située plus bas, ligne 1711.

**Preuve.** guest.js:69 « // choisi, etc.), cf. handoff. » ; portal.css:6 « cf. handoff "ne pas changer la logique serveur" » ; portal.css:1174 « cf. handoff "Open Items" » ; supplier-order.php:4-5 « (maquette Email Commande Fournisseur.dc.html) » ; fonts.css:3 « (TODO P2-06) » ; portal.css:545 « (même défaut que .psc-wizard-nav [hidden], cf. plus haut) » alors que portal.css:1711 « .psc-wizard-nav [hidden] { display: none !important; } ».

**Correction proposée.** Remplacer chaque renvoi par la raison elle-même, ou par un chemin réel (DESIGN.md, docs/audits/…) ; supprimer les mentions de maquette qui n'expliquent rien ; corriger « plus haut » en « plus bas ».

<a id="cmd-16"></a>

### CMD-16 — portal.css : environ 25 commentaires superflus sur 84 (30 %) — bannières de section et paraphrases

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : M · **Contre-vérification** : non faite

**Déjà à la feuille de route** : FA-04 / STEP-07 (découpage du CSS du portail) — le nettoyage des bannières en découle.

**Emplacements** : `assets/css/portal.css:198`, `assets/css/portal.css:284`, `assets/css/portal.css:422`, `assets/css/portal.css:1930`, `assets/css/portal.css:1986`, `assets/css/portal.css:835`

**Constat.** Le fichier porte 84 commentaires, dont une soixantaine sont de vrais pourquoi (contrastes, contournements du thème, [hidden], min-width: 0). Restent 18 bannières de section pures, environ 7 paraphrases des déclarations qui suivent, et quelques mentions d'historique (« frontend.js inchangé », « depuis l'ajout de la date de naissance », « avant le fix de la colonne naissance », « Charte v2 inchangée »).

**Preuve.** portal.css:198 « /\* ---- Sidebar ---- \*/ » ; :284 « /\* ---- Main ---- \*/ » ; :422 « /\* ---- Tableau de bord ---- \*/ » ; :1930 « /\* Grille du rythme : boutons carrés 30×30, ✓ abricot. \*/ » ; :1986 « /\* Bouton fratrie : pleine largeur, bordure pointillée encre. \*/ » ; :834-835 « même comportement JS (assets/js/frontend.js inchangé) ».

**Correction proposée.** Supprimer les bannières et les paraphrases au moment du découpage par composant (FA-04) : le nom du fichier remplacera la bannière. Retirer les mentions d'historique en gardant la contrainte qu'elles accompagnent.

<a id="cmd-17"></a>

### CMD-17 — portal-light.css : environ 15 commentaires superflus sur 57 (26 %), dont un double en-tête

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/css/portal-light.css:18`, `assets/css/portal-light.css:295`, `assets/css/portal-light.css:408`, `assets/css/portal-light.css:430`, `assets/css/portal-light.css:346`, `assets/css/portal-light.css:70`

**Constat.** Deux en-têtes se suivent (lignes 1-16 et 18-29) et redisent la même chose : préfixe data-psc-theme, exception du bouton de bascule, Encre inchangée. Le second qualifie en plus le bouton de « nouveau composant ». Onze bannières de section pures et quelques paraphrases s'y ajoutent ; le reste (ratios de contraste, raisons des !important) est utile.

**Preuve.** portal-light.css:8-9 « Seule exception : le bouton de bascule soleil/lune, composant présent dans les deux thèmes » puis :23-24 « Seul le bouton de bascule (nouveau composant, présent dans les deux thèmes) est stylé sans le préfixe. » ; :295 « /\* ---- Tableau de bord ---- \*/ » ; :408 « /\* ---- Planning : frise de l'année ---- \*/ » ; :346 « /\* Les actions secondaires de la carte : contour bleu encre sur blanc. \*/ ».

**Correction proposée.** Fusionner les deux en-têtes en gardant les deux informations propres au second (jetons --psc-\* absents hors .psc-portal, body:not(.psc-sidscm-active)). Supprimer les bannières pures et les paraphrases.

<a id="cmd-18"></a>

### CMD-18 — frontend.css : 12 bannières de section sur 21 commentaires (57 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : FA-04 / STEP-07 (découpage du CSS du portail).

**Emplacements** : `assets/css/frontend.css:172`, `assets/css/frontend.css:295`, `assets/css/frontend.css:307`, `assets/css/frontend.css:391`, `assets/css/frontend.css:537`, `assets/css/frontend.css:586`

**Constat.** Plus de la moitié des commentaires du fichier sont des intitulés de section que les noms de classes disent déjà (.psc-account, .psc-login, .psc-month-block…). Les neuf autres (débordement des tableaux, champ piège, mouvement réduit) sont à garder.

**Preuve.** frontend.css:172 « /\* Compte / déconnexion \*/ » ; :295 « /\* Connexion \*/ » ; :307 « /\* Mois repliables \*/ » ; :391 « /\* Jours verrouillés \*/ » ; :537 « /\* ---- Factures ---- \*/ » ; :586 « /\* Ajouter un enfant \*/ ».

**Correction proposée.** Supprimer les douze bannières, de préférence lors du découpage FA-04.

<a id="cmd-19"></a>

### CMD-19 — theme/Archive/assets/css/psc-theme.css : 11 bannières de section sur 12 commentaires

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `theme/Archive/assets/css/psc-theme.css:16`, `theme/Archive/assets/css/psc-theme.css:30`, `theme/Archive/assets/css/psc-theme.css:38`, `theme/Archive/assets/css/psc-theme.css:60`, `theme/Archive/assets/css/psc-theme.css:99`, `theme/Archive/assets/css/psc-theme.css:117`

**Constat.** Hormis l'en-tête, qui explique le rôle du fichier et son ordre de chargement, tous les commentaires de ce fichier de 125 lignes sont des intitulés de bloc redondants avec les sélecteurs.

**Preuve.** psc-theme.css:16 « /\* Cartes communes (login, première inscription) \*/ » ; :30 « /\* Bandeau compte connecté \*/ » ; :38 « /\* Boutons \*/ » ; :60 « /\* Calendrier de déclaration \*/ » ; :99 « /\* Demande de première inscription \*/ » ; :117 « /\* Gestion des enfants / factures \*/ ».

**Correction proposée.** Supprimer les onze bannières et garder l'en-tête.

<a id="cmd-20"></a>

### CMD-20 — portal.js : environ 11 commentaires superflus sur 24 (46 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/portal.js:115`, `assets/js/portal.js:182`, `assets/js/portal.js:250`, `assets/js/portal.js:341`, `assets/js/portal.js:201`, `assets/js/portal.js:206`

**Constat.** Huit bannières précèdent chacune une fonction dont le nom dit déjà la même chose (initMenuNav, initAbsenceModal, initChildEditModal…). Trois commentaires paraphrasent la ligne qui suit. Les autres (pointerdown en lecture seule, lien Messages sans data-portal-tab, PSC_DATA_STALE, tour de découverte) sont utiles.

**Preuve.** portal.js:182 « /\* ---------- Popin "Annulation prestations" ---------- \*/ » suivi de « function initAbsenceModal() » ; :250 « /\* ---------- Popin "Corriger les informations" (Mes enfants) ---------- \*/ » ; :201 « // Clic sur le fond (pas sur le contenu de la popin) : ferme aussi. » devant « if (e.target === overlay) close(); » ; :206 « // Liste des prestations annulables dépend de l'enfant choisi. » ; :144 « // requête déjà en cours ».

**Correction proposée.** Supprimer les bannières et les trois paraphrases.

<a id="cmd-21"></a>

### CMD-21 — planning-2.js : environ 9 commentaires superflus sur 26 (35 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/planning-2.js:86`, `assets/js/planning-2.js:386`, `assets/js/planning-2.js:287`, `assets/js/planning-2.js:297`, `assets/js/planning-2.js:478`, `assets/js/planning-2.js:565`

**Constat.** Trois bannières (Rendu, Interactions, Navigation), des libellés de bloc qui paraphrasent le code, et un commentaire répété (ligne 478, déjà dit ligne 245). Le reste (navSeq, shownChild, mois joint à chaque requête, setBusy) explique de vrais pièges.

**Preuve.** planning-2.js:86 « /\* ---------- Rendu ---------- \*/ » ; :287 « // Onglets : classe + jours du mois par enfant. » ; :297 « // Blocs récapitulatifs : mois et année par enfant. » ; :478 « // Tout / Aucun : portée = mois affiché, jours non verrouillés. » (déjà en :245-246) ; :565 « // Les patterns de TOUS les enfants ont changé. » devant « boot.patterns = res.data.state.all_patterns ».

**Correction proposée.** Supprimer les bannières, les libellés de bloc et le doublon de la ligne 478.

<a id="cmd-22"></a>

### CMD-22 — sidscm.css : environ 7 commentaires superflus sur 33 (21 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/css/sidscm.css:78`, `assets/css/sidscm.css:206`, `assets/css/sidscm.css:417`, `assets/css/sidscm.css:491`, `assets/css/sidscm.css:659`, `assets/css/sidscm.css:726`

**Constat.** Deux bannières et cinq intitulés décrivent ce que les sélecteurs disent déjà. Les 26 autres commentaires (contrastes, [hidden], retours à la ligne en tablette) sont à garder.

**Preuve.** sidscm.css:78 « /\* ---- Écran verrouillé ---- \*/ » devant « .psc-sidscm-lock-screen » ; :206 « /\* ---- Écran principal ---- \*/ » ; :417 « /\* Contact d'urgence : numéros des parents, cliquables (tel:). \*/ » devant « .psc-sidscm-contacts-list » ; :491 « /\* Compteurs : chiffre en gras + libellé en capitales. \*/ » ; :659 « /\* Pied : affiché quand plus aucun enfant n'est à pointer. \*/ ».

**Correction proposée.** Supprimer ces sept commentaires.

<a id="cmd-23"></a>

### CMD-23 — sidscm.js : environ 7 commentaires superflus sur 48 (15 %) — bannières de section

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/sidscm.js:72`, `assets/js/sidscm.js:99`, `assets/js/sidscm.js:138`, `assets/js/sidscm.js:341`, `assets/js/sidscm.js:782`, `assets/js/sidscm.js:43`

**Constat.** Six bannières découpent un fichier dont les fonctions sont déjà nommées (ajax, unlock, fetchData, render\*). Le fichier est par ailleurs le mieux commenté du périmètre : courses entre appels, focus après re-rendu, minimisation RGPD.

**Preuve.** sidscm.js:72 « /\* ---------------- AJAX ---------------- \*/ » devant « function ajax(action, params) » ; :99 « /\* ---------------- Déverrouillage ---------------- \*/ » ; :138 « /\* ---------------- Données ---------------- \*/ » ; :782 « /\* ---------------- Initialisation ---------------- \*/ » ; :43 « // message d'échec d'enregistrement affiché en vue Jour » pour « notice: '' ».

**Correction proposée.** Supprimer les six bannières ; le commentaire de la ligne 43 peut disparaître en renommant notice en saveError.

<a id="cmd-24"></a>

### CMD-24 — guest.js : 5 bannières et 2 mentions d'historique sur 21 commentaires

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/guest.js:28`, `assets/js/guest.js:134`, `assets/js/guest.js:184`, `assets/js/guest.js:238`, `assets/js/guest.js:474`, `assets/js/guest.js:120`

**Constat.** Cinq bannières répètent le nom des fonctions init\* qu'elles précèdent. Deux formulations relèvent de l'historique : « comme avant cette refonte » et « remplace les radios par des cartes ». Les commentaires sur la validation, le mode type=hidden et la Géoplateforme sont précieux.

**Preuve.** guest.js:28 « /\* ---------- Stepper "Première inscription" ---------- \*/ » devant « function initWizard() » ; :134 « /\* ---------- Mode de paiement (remplace les radios par des cartes) ---------- \*/ » ; :184 « /\* ---------- Ajout / suppression d'un enfant ---------- \*/ » ; :120-121 « le formulaire reste utilisable d'une seule traite comme avant cette refonte. ».

**Correction proposée.** Supprimer les bannières ; ligne 120, garder « sans JS, aucune étape n'est masquée » et retirer « comme avant cette refonte ».

<a id="cmd-25"></a>

### CMD-25 — frontend.js : environ 6 commentaires superflus sur 23 (26 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/frontend.js:21`, `assets/js/frontend.js:82`, `assets/js/frontend.js:304`, `assets/js/frontend.js:174`, `assets/js/frontend.js:219`, `assets/js/frontend.js:274`

**Constat.** Trois bannières et trois paraphrases. Le reste (règle de facturation unique côté serveur, exclusivités de créneau, restauration du défilement, filet animationend) explique bien le pourquoi.

**Preuve.** frontend.js:21 « /\* ---------- Cases à cocher ---------- \*/ » ; :304 « /\* ---------- Bouton de confirmation ---------- \*/ » devant « function onConfirm » ; :174-175 « // L'état complet du mois (cases explicites, verrous) est réaligné sur la réponse du serveur. » devant « applyServerState(res.data && res.data.state); » ; :219 « // compatible » ; :274 « // Erreur : annuler le changement d'UI ».

**Correction proposée.** Supprimer ces six commentaires.

<a id="cmd-26"></a>

### CMD-26 — email/layout.php : 5 commentaires HTML sur 6 sont des bannières, expédiées dans chaque e-mail

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/email/layout.php:15`, `templates/email/layout.php:18`, `templates/email/layout.php:27`, `templates/email/layout.php:39`, `templates/email/layout.php:46`, `templates/email/layout.php:42`

**Constat.** Les repères « En-tête », « Titre », « Corps », « Pied de page » et la note de conception de la ligne 15 sont des commentaires HTML : ils partent dans le corps de tous les e-mails envoyés aux familles. Le sixième commentaire est en anglais et tient lieu de justification d'une sortie non échappée, sans annotation phpcs.

**Preuve.** layout.php:15 « &lt;!-- Conteneur principal : coins droits partout, pas d'ombre ni de dégradé --> » ; :18 « &lt;!-- En-tête --> » ; :39 « &lt;!-- Corps --> » ; :46 « &lt;!-- Pied de page --> » ; :42 « &lt;?php echo $body_html; // Already escaped in each template ?> ».

**Correction proposée.** Supprimer les cinq commentaires HTML, ou les passer en commentaires PHP s'ils doivent rester. Ligne 42 : « // phpcs:ignore WordPress.Security.EscapeOutput -- échappé par chaque modèle », comme dans les autres gabarits.

<a id="cmd-27"></a>

### CMD-27 — menu-preview.js : expression régulière faite de caractères combinants invisibles, sans commentaire

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/menu-preview.js:7`

**Constat.** La classe de caractères de tagKey() contient littéralement U+0300 et U+036F (octets cc 80 et cd af), des diacritiques combinants que la plupart des éditeurs n'affichent pas ou collent au crochet. La ligne se lit comme une classe vide ou cassée, et rien n'explique qu'elle retire les accents après normalize('NFD').

**Preuve.** menu-preview.js:7 « return word.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); » ; xxd de la ligne : « 2f5b cc80 2d cdaf 5d2f 67 ».

**Correction proposée.** Écrire la plage en échappements, /[̀-ͯ]/g, avec un commentaire court : « retire les accents (diacritiques combinants) pour comparer les mots-clés #… ».

<a id="cmd-28"></a>

### CMD-28 — banking.js : contrôle de la clé RIB sans aucune explication (table de conversion et coefficients magiques)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/banking.js:29`, `assets/js/banking.js:17`

**Constat.** validFrenchRib() repose sur une chaîne de conversion des lettres et sur la formule 97 − ((89 × banque + 15 × guichet + 3 × compte) mod 97), sans commentaire ni référence. La fonction voisine validUkAccount() cite sa source (VocaLink V900). Ligne 17, « charCodeAt(0) - 55 » (A = 10 dans la norme IBAN) n'est pas expliqué non plus.

**Preuve.** banking.js:31 « return '12345678912345678923456789'.charAt(letter.charCodeAt(0) - 65); » ; :35 « return Number(iban.slice(25)) === 97 - ((89 \* Number(iban.slice(4, 9)) + 15 \* Number(iban.slice(9, 14)) + 3 \* remainder) % 97); ».

**Correction proposée.** Ajouter deux lignes : « Clé RIB : 97 − ((89 × banque + 15 × guichet + 3 × compte) mod 97) ; lettres du compte converties selon la table A-I = 1-9, J-R = 1-9, S-Z = 2-9 », et « A = 10 … Z = 35 (ISO 13616) » ligne 17.

<a id="cmd-29"></a>

### CMD-29 — planning-2.js : deux astuces non évidentes sans commentaire (réordonnancement par appendChild, date forcée à midi)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/planning-2.js:105`, `assets/js/planning-2.js:167`

**Constat.** Ligne 105, row.appendChild(cell) sur une cellule déjà présente sert à la déplacer pour réordonner les colonnes selon l'enfant (« cantine sans repas » : MSR prend la place de CANT). Sans commentaire, l'appel semble inutile et serait supprimé par un nettoyage. Ligne 167, « T12:00:00 » évite qu'une date AAAA-MM-JJ, lue en UTC, bascule sur la veille ou le lendemain selon le fuseau ; rien ne le dit.

**Preuve.** planning-2.js:91 « var order = withoutMeal ? ['GM', 'MSR', 'GS', 'FORF', 'CANT'] : SERVICES; » … :105 « row.appendChild(cell); » ; :167 « var d = new Date(date + 'T12:00:00'); ».

**Correction proposée.** Ligne 105 : « // appendChild déplace la cellule : les colonnes suivent l'ordre de `order` ». Ligne 167 : « // midi local : une date seule serait lue en UTC et pourrait changer de jour ».

<a id="cmd-30"></a>

### CMD-30 — guest.js : MAX_CHILDREN = 5 recopie une constante serveur sans le dire

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/js/guest.js:4`, `includes/class-psc-requests.php:21`

**Constat.** La limite de cinq enfants du formulaire public est écrite en dur dans le JS alors qu'elle doit rester égale à Psc_Requests::MAX_CHILDREN. Aucun commentaire ne lie les deux et la valeur n'est pas transmise par PSC, contrairement à ce qui est fait pour psc_unit_services().

**Preuve.** guest.js:4 « var MAX_CHILDREN = 5; » ; class-psc-requests.php:21 « const MAX_CHILDREN = 5; ».

**Correction proposée.** Transmettre la valeur par wp_localize_script (PSC.max_children). À défaut, commenter : « doit rester égal à Psc_Requests::MAX_CHILDREN ».

<a id="cmd-31"></a>

### CMD-31 — email/layout.php : expression régulière qui ampute le titre, sans explication

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/email/layout.php:28`

**Constat.** Le titre affiché dans l'e-mail est obtenu en retirant un préfixe entre crochets en tête de chaîne, vraisemblablement le « [Nom du site] » des objets. Rien n'indique d'où vient ce préfixe ni pourquoi on le retire ; la ligne est précédée du seul repère « &lt;!-- Titre --> ».

**Preuve.** layout.php:28 « &lt;?php $psc_email_title = preg_replace('/^\[[^\]]+\]\s\*/', '', (string) $title); ?> ».

**Correction proposée.** Commenter en PHP : « // L'objet commence par « [Nom du site] » : inutile dans le corps, le bandeau le porte déjà ».
