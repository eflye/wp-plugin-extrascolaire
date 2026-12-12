# Audit du 11/12/2026 — Commentaires — includes (requests à tarifs), helpers, migrations

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre « commentaires-includes-3 » (41 fichiers, 11 418 lignes ; chemins relatifs à la racine du dépôt) : 1 157 commentaires extraits par token_get_all() (768 blocs, 3 440 lignes, soit 30 % du code), dont environ 140 superflus par estimation (≈ 12 % : 55 bannières de section, une quarantaine de PHPDoc d'une ligne qui redisent le nom de la fonction, une trentaine de mentions d'historique et de renvois à des étapes de plan). Les cinq fichiers les plus chargés sont includes/class-psc-sidscm.php (173), includes/class-psc-requests.php (172), includes/helpers/audit.php (110), includes/class-psc-school-calendar.php (78) et includes/helpers/files.php (62). Le vrai problème n'est pas le volume mais la dérive : 26 constats portent sur des commentaires faux ou périmés, laissés en place après RGPD-10 (texte d'allergies), les accès individuels SIDSCM, le planning calculé, le découpage de Psc_Admin et la suppression des migrations d'avant 4.15.0 ; trois induisent en erreur sur une règle métier ou une garantie de sécurité. Aucun code désactivé en commentaire n'a été trouvé. Sont sains : helpers/crypto.php, session.php, throttle.php, lock.php, dates.php, ods.php, pdf.php, reglements.php, class-psc-sans-repas.php, class-psc-tarifs.php, class-psc-theme-toggle.php, class-psc-sepa-export.php, les quatre migrations, uninstall.php et le fichier principal, dont les commentaires expliquent bien des pourquoi. Limites : includes/migrations/schema.php n'a été lu qu'en tête (lignes 1 à 75) et à travers ses 9 commentaires, pas son DDL ligne à ligne ; les classes hors périmètre citées par les commentaires n'ont été vérifiées que par grep.

## Constats retenus (38)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [CMC-01](#cmc-01) | haute | commentaire | S | non vérifié | open_service() : le commentaire parle d'inscriptions supprimées et non restaurées, alors que rien n'est supprimé |
| [CMC-02](#cmc-02) | haute | commentaire | S | non vérifié | require_code() et is_authenticated_request() décrivent encore l'ancien code partagé comme seule barrière |
| [CMC-03](#cmc-03) | haute | commentaire | S | non vérifié | psc_is_valid_service() : contrainte de base annoncée qui n'existe pas |
| [CMC-04](#cmc-04) | moyenne | commentaire | S | non vérifié | children_for_week() : minimisation RGPD décrite avec un texte d'allergies et une mention « apporte son repas » qui ne sont plus émis |
| [CMC-05](#cmc-05) | moyenne | commentaire | S | non vérifié | En-tête de Psc_Sidscm : table wp_psc_registrations disparue et phrases tronquées sur le code d'accès |
| [CMC-06](#cmc-06) | moyenne | commentaire | S | non vérifié | ajax_data() : « semaine réellement en cours » alors que l'écran sert neuf semaines |
| [CMC-07](#cmc-07) | moyenne | commentaire | S | non vérifié | Registre d'audit : « code partagé », « rafraîchie en continu » et bannière « Années scolaires » au-dessus de la maintenance |
| [CMC-08](#cmc-08) | moyenne | commentaire | S | non vérifié | PHPDoc orphelin d'une fonction supprimée (revalidation du texte d'allergie) |
| [CMC-09](#cmc-09) | moyenne | commentaire | S | non vérifié | « Personnes autorisées déclarées à l'onboarding » : le formulaire public n'en collecte plus |
| [CMC-10](#cmc-10) | moyenne | commentaire | S | non vérifié | Justificatif d'assurance « en zone d'attente » décrit comme un parcours courant |
| [CMC-11](#cmc-11) | moyenne | commentaire | S | non vérifié | psc_is_declared() : numérotation des règles contraire à l'en-tête du fichier et aux renvois |
| [CMC-12](#cmc-12) | moyenne | commentaire | S | non vérifié | psc_cantine_sans_repas_convert() : colonne children.cantine_sans_repas supprimée en 4.17.0 |
| [CMC-13](#cmc-13) | moyenne | commentaire | S | non vérifié | « Les deux fonctions ci-dessous sont PURES » : le fichier en contient neuf, dont deux qui lisent la base |
| [CMC-14](#cmc-14) | moyenne | commentaire | S | non vérifié | handle_purge_cron() : le PHPDoc omet deux des quatre purges |
| [CMC-15](#cmc-15) | moyenne | commentaire | S | non vérifié | psc_log_download() : « les deux seuls points de service » alors que sept appels journalisent ici |
| [CMC-16](#cmc-16) | moyenne | commentaire | S | non vérifié | Registre de consultation « en tant que » : garde présentée comme future alors qu'elle est en service |
| [CMC-17](#cmc-17) | moyenne | commentaire | S | non vérifié | psc_planning_variants() : le PHPDoc décrit un réglage d'administration supprimé |
| [CMC-18](#cmc-18) | moyenne | commentaire | S | non vérifié | psc_valid_mysql_datetime() : usage décrit qui n'existe plus (fonction sans appelant) |
| [CMC-19](#cmc-19) | moyenne | commentaire | S | non vérifié | Renvois à des classes, fonctions et tables renommées ou disparues |
| [CMC-20](#cmc-20) | moyenne | commentaire | S | non vérifié | Docblocks orphelin et en double dans Psc_School_Years |
| [CMC-21](#cmc-21) | moyenne | commentaire | S | non vérifié | for_date() : fragment de phrase incohérent sur les scripts de seed E2E |
| [CMC-22](#cmc-22) | moyenne | commentaire | S | non vérifié | Commande fournisseur : l'en-tête annonce un comptage « par classe » abandonné |
| [CMC-23](#cmc-23) | moyenne | commentaire | S | non vérifié | year_key_for_date() : renvoi à une migration qui n'existe plus |
| [CMC-24](#cmc-24) | moyenne | commentaire | S | non vérifié | psc_is_school_day() : « ne dépend d'aucune configuration en base », alors qu'elle lit le calendrier importé |
| [CMC-25](#cmc-25) | basse | commentaire | S | non vérifié | Renvois à handle_submit / handle_approve devenus imprécis depuis le découpage |
| [CMC-26](#cmc-26) | basse | commentaire | S | non vérifié | Renvois à des paragraphes et étapes de documents de travail absents du dépôt |
| [CMC-27](#cmc-27) | basse | commentaire | M | non vérifié | helpers/audit.php : environ 24 commentaires superflus sur 110 (≈ 22 %) |
| [CMC-28](#cmc-28) | basse | commentaire | S | non vérifié | class-psc-sidscm.php : environ 18 commentaires superflus sur 173 (≈ 10 %) |
| [CMC-29](#cmc-29) | basse | commentaire | S | non vérifié | class-psc-school-years.php : environ 17 commentaires superflus sur 59 (≈ 29 %) |
| [CMC-30](#cmc-30) | basse | commentaire | S | non vérifié | class-psc-school-year.php : environ 11 commentaires superflus sur 38 (≈ 29 %) |
| [CMC-31](#cmc-31) | basse | commentaire | M | non vérifié | class-psc-sepa-mandate.php : 9 commentaires superflus sur 12 (75 %) |
| [CMC-32](#cmc-32) | basse | commentaire | S | non vérifié | class-psc-requests.php : environ 10 commentaires superflus sur 172 (≈ 6 %) |
| [CMC-33](#cmc-33) | basse | commentaire | S | non vérifié | class-psc-school-calendar.php : environ 8 commentaires superflus sur 78 (≈ 10 %) |
| [CMC-34](#cmc-34) | basse | commentaire | S | non vérifié | Année de rentrée : deux seuils de mois différents (août / septembre) sans explication, et fin d'année au 6 juillet |
| [CMC-35](#cmc-35) | basse | commentaire | S | non vérifié | Compteur de fermetures : astuce LAST_INSERT_ID / rows_affected non expliquée |
| [CMC-36](#cmc-36) | basse | commentaire | S | non vérifié | psc_decrypt_raw() : décalages 28 / 12 / 16 du format AES-GCM sans commentaire |
| [CMC-37](#cmc-37) | basse | commentaire | S | non vérifié | Contrôles bancaires : formules et exceptions sans source ni explication |
| [CMC-38](#cmc-38) | basse | commentaire | S | non vérifié | Valeurs littérales sans justification : 8 semaines, plafond de 100 000 centimes, durée factice d'un jour |

<a id="cmc-01"></a>

### CMC-01 — open_service() : le commentaire parle d'inscriptions supprimées et non restaurées, alors que rien n'est supprimé

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-calendar.php:1008`

**Constat.** Le PHPDoc de open_service() affirme que la réouverture d'une prestation « ne restaure pas les inscriptions supprimées ». Depuis le planning calculé, la fermeture d'une prestation ne supprime rien : la résolution l'ignore tant que la ligne service_closures existe. Rouvrir fait donc réapparaître les déclarations (listes intervenants, effectifs, facturation). Le commentaire dit l'inverse de la règle métier.

**Preuve.** l.1008 : « Réouvre une prestation (annule sa fermeture ; ne restaure pas les inscriptions supprimées, même logique que open_day()) ». Contredit dans le même fichier par l.930 « Rien n'est supprimé : la résolution ignore la prestation fermée » et l.953-954 « il n'y a plus rien à supprimer ni à convertir en base ».

**Correction proposée.** Réécrire : la réouverture retire la fermeture, les déclarations des familles redeviennent effectives et facturables ; aucun e-mail n'annonce la réouverture (si c'est bien le cas). Vérifier le commentaire jumeau de open_day() (l.885).

<a id="cmc-02"></a>

### CMC-02 — require_code() et is_authenticated_request() décrivent encore l'ancien code partagé comme seule barrière

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sidscm.php:349`, `includes/class-psc-sidscm.php:340`

**Constat.** Le PHPDoc de require_code() présente « le code » comme l'unique barrière, renvoyé à chaque requête, avec un « code périmé dans un localStorage ». L'authentification passe aujourd'hui par un jeton de session en transient et une identité individuelle revérifiée à chaque appel ; le code partagé n'est qu'un repli tant qu'aucun intervenant n'est configuré, et il n'est jamais stocké côté navigateur. Le PHPDoc de is_authenticated_request() parle de même de « la comparaison hash_equals() de code_valid() ». Un relecteur sécurité est trompé sur le modèle d'accès.

**Preuve.** l.350 « Le code est la seule barrière des endpoints anonymes » ; l.359-361 « Les appels légitimes portent toujours le bon code (sidscm.js le renvoie depuis son état à chaque requête), donc seul un attaquant ou un code périmé dans un localStorage consomme ce seau ». Code réel : l.287-303 (jeton, find_active_intervenant), l.319-321 « the legacy shared code is accepted only until the first individual identity is configured » ; assets/js/sidscm.js:823 « Le code n'est conservé ni dans localStorage ni dans sessionStorage ».

**Correction proposée.** Réécrire les deux PHPDoc autour du modèle actuel (jeton de session + identité désignée, code individuel au déverrouillage, repli sur le code partagé) et ne garder que le pourquoi du seau commun à tous les endpoints.

<a id="cmc-03"></a>

### CMC-03 — psc_is_valid_service() : contrainte de base annoncée qui n'existe pas

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/services.php:72`

**Constat.** Le PHPDoc affirme que la colonne est contrainte côté base et que « la base l'aurait de toute façon rejetée ». Aucune fonction ensure_service_enum n'existe dans le dépôt et le schéma cible déclare des VARCHAR(10) sans ENUM. psc_is_valid_service() est donc le seul filet : un chemin d'écriture qui l'oublie écrit un code arbitraire, lu ensuite par la facturation.

**Preuve.** l.72-74 : « La colonne correspondante est par ailleurs contrainte côté base (cf. Psc_Installer::ensure_service_enum()) : cette fonction refuse la valeur proprement, la base l'aurait de toute façon rejetée ». grep ensure_service_enum sur tout le dépôt : seule occurrence, ce commentaire. includes/migrations/schema.php:97 et :109 « service_code VARCHAR(10) NOT NULL », :405 et :418 « service VARCHAR(10) NOT NULL ».

**Correction proposée.** Supprimer le paragraphe et dire que ce contrôle est l'unique garde (aucune contrainte en base).

<a id="cmc-04"></a>

### CMC-04 — children_for_week() : minimisation RGPD décrite avec un texte d'allergies et une mention « apporte son repas » qui ne sont plus émis

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sidscm.php:626`

**Constat.** Le PHPDoc dit que le texte des allergies et la mention « apporte son repas » sont transmis aux intervenants pour un enfant attendu le midi. Depuis RGPD-10, seul un signalement générique part, et aucune mention « apporte son repas » n'est produite.

**Preuve.** l.626-628 : « Minimisation (RGPD-06) : le texte des allergies et la mention « apporte son repas » ne partent que pour un enfant attendu au créneau du midi ». Code l.728-733 : « Plus de texte d'allergies (RGPD-10) : le signalement suffit » puis __('Signalement alimentaire : voir la mairie (PAI)').

**Correction proposée.** Remplacer par : le signalement alimentaire (sans détail) ne part que pour un enfant attendu le midi.

<a id="cmc-05"></a>

### CMC-05 — En-tête de Psc_Sidscm : table wp_psc_registrations disparue et phrases tronquées sur le code d'accès

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sidscm.php:5`

**Constat.** Le docblock de classe cite comme source « wp_psc_registrations », table d'avant 4.0 absente du schéma, alors que le code lit Psc_Planning::declared_map(). Deux phrases sont le résidu d'une réécriture inachevée : « Protégée par un code d'accès unique configuré en Registre serveur d'identités individuelles » et « Sur l'onglet Garderie matin porte l'heure d'arrivée réelle ».

**Preuve.** l.8-10 : « Protégée par un code d'accès unique configuré en Registre serveur d'identités individuelles (psc_sidscm_intervenants) — pas d'authentification WordPress, mais un code propre à chaque personne » ; l.14-15 : « inscriptions réelles déjà enregistrées (wp_psc_registrations) » ; l.20-21 : « Sur l'onglet Garderie matin porte l'heure d'arrivée réelle ». Code l.652-654 : « source de vérité unique (psc_is_declared), jamais l'ancienne table » / Psc_Planning::declared_map().

**Correction proposée.** Réécrire l'en-tête : registre d'intervenants individuels (code propre, révocable, expirant), enfants attendus issus du planning calculé, et corriger les deux phrases bancales.

<a id="cmc-06"></a>

### CMC-06 — ajax_data() : « semaine réellement en cours » alors que l'écran sert neuf semaines

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sidscm.php:560`, `includes/class-psc-sidscm.php:558`

**Constat.** La bannière et le PHPDoc disent que l'endpoint renvoie la semaine en cours. Il accepte un paramètre week parmi la semaine courante et les huit suivantes.

**Preuve.** l.558 « Données : semaine en cours » ; l.561-562 « Enfants attendus pour la semaine réellement en cours (lundi de aujourd'hui) ». Code l.581 « for ($offset = 0; $offset &lt;= 8; $offset++) » et l.586 « $monday = psc_post('week') ?: $current_week; ».

**Correction proposée.** Écrire « semaine demandée (courante par défaut, jusqu'à 8 semaines d'avance) » et dire pourquoi 8.

<a id="cmc-07"></a>

### CMC-07 — Registre d'audit : « code partagé », « rafraîchie en continu » et bannière « Années scolaires » au-dessus de la maintenance

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/audit.php:151`, `includes/helpers/audit.php:155`, `includes/helpers/audit.php:348`

**Constat.** Trois commentaires du registre sont faux : les intervenants n'utilisent plus un code partagé ; psc_sidscm_data n'est pas rafraîchie en continu (sidscm.js n'a ni setInterval ni setTimeout, l'appel part au déverrouillage et au changement de semaine) ; la bannière « Années scolaires » coiffe les actions de maintenance. Le second justifie le niveau « ignore » de la lecture des données d'enfants par un argument inexact.

**Preuve.** l.151 « Intervenants (écran de pointage, code partagé) » ; l.155 « Lecture de l'état du jour pour l'écran de pointage, rafraîchie en continu. » ; l.348-349 « Années scolaires » suivi de « Périscolaire › Maintenance (Psc_Admin_Maintenance) ». includes/class-psc-sidscm.php:570-571 : « un appel par chargement d'écran ».

**Correction proposée.** Corriger les trois libellés ; pour psc_sidscm_data, écrire la vraie raison du niveau « ignore » ou la réexaminer.

<a id="cmc-08"></a>

### CMC-08 — PHPDoc orphelin d'une fonction supprimée (revalidation du texte d'allergie)

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-requests.php:193`

**Constat.** Un docblock entier décrit une fonction qui n'existe plus (retirée avec RGPD-10) ; il est suivi directement du docblock de pickup_persons_of().

**Preuve.** l.193-198 : « Revalide une description d'allergie issue d'une source stockée (children_json) — même pipeline que la saisie publique : nettoyage, troncature… » puis l.200 nouveau « /\*\* » et l.208 « protected static function pickup_persons_of($child) ».

**Correction proposée.** Supprimer le docblock orphelin.

<a id="cmc-09"></a>

### CMC-09 — « Personnes autorisées déclarées à l'onboarding » : le formulaire public n'en collecte plus

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-requests.php:201`, `includes/class-psc-requests.php:1032`

**Constat.** Deux commentaires présentent les personnes autorisées comme saisies à la demande d'inscription. submit_children() écrit toujours un tableau vide : le code d'approbation ne sert qu'à d'éventuelles anciennes demandes.

**Preuve.** l.201-202 « sous-tableau personnes_autorisees d'un enfant (issu de children_json, donc d'une saisie publique) » ; l.1032 « Personnes autorisées déclarées à l'onboarding : l'auteur réel de l'information est la famille ». Code l.487 : « 'personnes_autorisees'    => array(), ».

**Correction proposée.** Dire que la demande n'en porte plus et que ce bloc ne traite que les demandes antérieures, ou retirer le code avec ses commentaires une fois ces demandes purgées (180 jours).

<a id="cmc-10"></a>

### CMC-10 — Justificatif d'assurance « en zone d'attente » décrit comme un parcours courant

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-requests.php:57`, `includes/class-psc-requests.php:782`, `includes/class-psc-requests.php:996`, `includes/class-psc-requests.php:1046`

**Constat.** Quatre commentaires décrivent le dépôt d'un justificatif à la demande d'inscription puis sa promotion à l'approbation. Plus aucun code n'écrit assurance_rel_path dans children_json : il n'est que relu (l.184, l.807, l.1050). Rien ne dit que ce chemin ne subsiste que pour d'anciennes demandes.

**Preuve.** l.57-58 « tout justificatif d'assurance resté en zone d'attente (jamais promu si la demande n'a jamais été approuvée) » ; l.996 « Justificatifs d'assurance à déplacer hors de la zone d'attente » ; l.1046 « Rattache le justificatif déposé en zone d'attente au nouvel enfant ». grep assurance_rel_path sur includes et templates : uniquement des lectures.

**Correction proposée.** Préciser que le dépôt à l'inscription a été retiré et que ces branches ne servent qu'aux demandes antérieures ; planifier leur retrait.

<a id="cmc-11"></a>

### CMC-11 — psc_is_declared() : numérotation des règles contraire à l'en-tête du fichier et aux renvois

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/planning.php:234`

**Constat.** Le docblock de la « source de vérité unique » numérote exception = 1, pattern = 2, hors jour d'école = 3. L'en-tête du même fichier pose l'ordre inverse (hors jour d'école = règle 1, exception = 2, pattern = 3), c'est celui du code, et d'autres fichiers renvoient à « la règle 1 de psc_is_declared() : hors jour d'école ».

**Preuve.** l.234-236 : « 1. exception sur ce triplet ? elle gagne… ; 2. sinon : le pattern… ; 3. hors jour d'école / vacances / férié : toujours false. » contre l.11-16 : « 1. hors jour d'école (…) : toujours false… 2. une exception sur le triplet gagne… 3. sinon le pattern ».

**Correction proposée.** Aligner la liste sur l'en-tête, ou la remplacer par un renvoi à celui-ci.

<a id="cmc-12"></a>

### CMC-12 — psc_cantine_sans_repas_convert() : colonne children.cantine_sans_repas supprimée en 4.17.0

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/planning.php:174`

**Constat.** Le PHPDoc situe le statut « cantine sans repas » dans une colonne de la fiche enfant. Cette colonne a été supprimée ; le statut est une période datée de la table psc_sans_repas.

**Preuve.** l.174-175 : « Enfant flagué « cantine sans repas » (colonne children.cantine_sans_repas, posée par la mairie sur la fiche enfant) ». includes/migrations/4-17-0.php:65 : « ALTER TABLE $t_child DROP COLUMN cantine_sans_repas ».

**Correction proposée.** Écrire « statut daté (psc_sans_repas, Psc_Sans_Repas) ».

<a id="cmc-13"></a>

### CMC-13 — « Les deux fonctions ci-dessous sont PURES » : le fichier en contient neuf, dont deux qui lisent la base

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/planning.php:35`

**Constat.** L'en-tête garantit que les fonctions qui suivent n'utilisent ni WordPress ni la base. Le fichier en déclare neuf ; psc_is_declared() délègue à Psc_Planning et psc_billing_services() lit la grille tarifaire.

**Preuve.** l.35-36 : « Les deux fonctions ci-dessous sont PURES : pas de WordPress, pas de base. Elles sont couvertes par tests/unit/run.php. » ; l.238-239 : « function psc_is_declared(…) { return Psc_Planning::is_declared(…); } ».

**Correction proposée.** Nommer les fonctions pures ou déplacer la mention sur chacune d'elles.

<a id="cmc-14"></a>

### CMC-14 — handle_purge_cron() : le PHPDoc omet deux des quatre purges

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-retention.php:103`

**Constat.** Le commentaire annonce deux purges ; la tâche en exécute quatre, dont celle des factures expirées et celle des justificatifs d'assurance des années passées.

**Preuve.** l.103 : « Tâche quotidienne : enfants sortis, puis foyers sans enfant » ; l.110-111 : « self::purge_expired_invoices(); self::purge_past_year_insurance(); ».

**Correction proposée.** Ne garder que le pourquoi de l'ordre (le foyer vidé suit l'horloge de son dernier enfant) ou compléter la liste.

<a id="cmc-15"></a>

### CMC-15 — psc_log_download() : « les deux seuls points de service » alors que sept appels journalisent ici

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/files.php:309`, `includes/helpers/files.php:321`

**Constat.** Le PHPDoc fonde la traçabilité sur deux points de service uniques. La fonction a sept sites d'appel dans six fichiers, et le @param omet le type « reglement ».

**Preuve.** l.309-310 : « Les deux seuls points de service du répertoire privé (Psc_Assurances::stream(), Psc_Invoices::download()) journalisent ici ». Appels : class-psc-invoices.php:1052, class-psc-assurances.php:442, class-psc-admin-familles.php:345 ('reglement'), class-psc-conversations.php:710, class-psc-admin-invoices.php:52, :137 et :162.

**Correction proposée.** Remplacer par la règle (tout contrôleur qui sert un fichier privé journalise ici) et compléter le @param.

<a id="cmc-16"></a>

### CMC-16 — Registre de consultation « en tant que » : garde présentée comme future alors qu'elle est en service

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/impersonation.php:7`, `includes/helpers/impersonation.php:51`

**Constat.** Deux commentaires parlent d'une « future consultation en lecture seule » et d'une « garde future ». La garde existe et applique ce registre.

**Preuve.** l.7-8 : « ce qu'une future consultation en lecture seule pourra laisser passer » ; l.51 : « Cas spécial : la garde future terminera la consultation ». Appels réels : includes/class-psc-impersonation.php:162, includes/class-psc-frontend-base.php:29, includes/class-psc-frontend-inscriptions.php:68 (« $policies = psc_impersonation_action_policy(); »).

**Correction proposée.** Passer au présent et nommer la garde qui lit le registre.

<a id="cmc-17"></a>

### CMC-17 — psc_planning_variants() : le PHPDoc décrit un réglage d'administration supprimé

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : docs/feuille-de-route.md:46 (CM-02 / STEP-02 : faut-il garder deux écrans de planning) ; nouveau : le PHPDoc contredit le corps de la fonction

**Emplacements** : `includes/helpers/settings.php:136`

**Constat.** Le docblock décrit un réglage à trois valeurs ('both', '1', '2') dans Réglages > Périscolaire. Le corps de la fonction dit qu'il n'y a plus de réglage : seul un filtre subsiste, avec d'autres valeurs.

**Preuve.** l.138-142 : « Le réglage (Réglages > Périscolaire) permet de retirer l'écran non retenu sans redéploiement : 'both' (défaut)… '1'… '2' » ; l.147 : « Décision de CODE, plus de réglage admin ».

**Correction proposée.** Réduire le PHPDoc au contrat (slugs exposés, filtre psc_planning_variants) et y remonter la phrase de la l.147.

<a id="cmc-18"></a>

### CMC-18 — psc_valid_mysql_datetime() : usage décrit qui n'existe plus (fonction sans appelant)

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/request.php:54`

**Constat.** Le PHPDoc dit la fonction « utilisée pour relire un consentement (ex : allergie alimentaire) ». Le consentement a été retiré en 4.20.0 et la fonction n'a plus aucun appelant.

**Preuve.** l.54-55 : « Utilisé pour relire un consentement (ex : allergie alimentaire) stocké dans une source non fiable ». grep psc_valid_mysql_datetime sur includes, templates, bin et tests : seule occurrence, la définition (request.php:59). includes/migrations/4-20-0.php:21 : « colonne food_allergy_consent_at supprimée ».

**Correction proposée.** Supprimer la fonction et son commentaire, ou retirer la phrase d'usage.

<a id="cmc-19"></a>

### CMC-19 — Renvois à des classes, fonctions et tables renommées ou disparues

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-calendar.php:21`, `includes/class-psc-school-calendar.php:504`, `includes/class-psc-school-years.php:245`, `includes/class-psc-school-years.php:640`, `includes/helpers/files.php:32`, `includes/helpers/settings.php:37`, `includes/helpers/lock.php:35`

**Constat.** Sept commentaires renvoient à un symbole qui n'existe pas sous ce nom : classify_closed_day() (introuvable dans le dépôt) ; Psc_Admin::group_closed_days() et Psc_Admin::pending_close_key() (dans Psc_Admin_School_Years) ; Psc_Admin::purge_child() (dans Psc_Admin_Familles) ; Psc_Admin::private_dir_exposed() (la méthode s'appelle notice_private_dir_exposed()) ; psc_pickup_lien_options() (la fonction commentée s'appelle psc_pickup_lien_suggestions()) ; table « psc_school_year » (psc_school_years).

**Preuve.** school-calendar.php:21 « cf. classify_closed_day(), qui pré-charge sa propre grille » ; :504 « même principe que Psc_Admin::group_closed_days() » ; school-years.php:245 « Psc_Admin::purge_child() » ; :640 « Même mécanique que Psc_Admin::pending_close_key() » ; files.php:32 « cf. Psc_Admin::private_dir_exposed() » ; settings.php:37 « psc_pickup_lien_options() n'est qu'une aide à la saisie » au-dessus de « function psc_pickup_lien_suggestions() » (l.40) ; lock.php:35 « psc_school_year.lock_hours ».

**Correction proposée.** Corriger chaque nom ; supprimer le renvoi à classify_closed_day().

<a id="cmc-20"></a>

### CMC-20 — Docblocks orphelin et en double dans Psc_School_Years

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-years.php:353`, `includes/class-psc-school-years.php:590`

**Constat.** Le docblock de classe_for() est resté collé devant celui de classes_for() : classe_for() (l.376) n'a plus de documentation. apply_promotion() porte deux docblocks successifs, l'ancien n'ayant pas été retiré.

**Preuve.** l.353-354 : « /\*\* Classe d'un enfant pour une année (année active par défaut), ou ''. \*/ » suivi de « /\*\* Classes d'une liste d'enfants… » ; l.590-595 « Applique le plan (éventuellement corrigé ligne par ligne…) \*/ » suivi l.596 de « /\*\* Applique un plan de passage d'année, tout ou rien ».

**Correction proposée.** Replacer le premier devant classe_for() ; fusionner les deux docblocks d'apply_promotion() (garder la mention de $overrides).

<a id="cmc-21"></a>

### CMC-21 — for_date() : fragment de phrase incohérent sur les scripts de seed E2E

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-years.php:107`

**Constat.** La parenthèse finale du PHPDoc est un reste de phrase sans lien grammatical avec ce qui précède ; elle n'explique rien.

**Preuve.** l.105-109 : « elle raisonne sur "la semaine demandée", pas forcément la semaine en cours ni l'année active du site (mêmes scripts de seed E2E, isolés sans jamais toucher à l'année active réelle). »

**Correction proposée.** Supprimer la parenthèse ou la réécrire en phrase complète.

<a id="cmc-22"></a>

### CMC-22 — Commande fournisseur : l'en-tête annonce un comptage « par classe » abandonné

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-supplier-orders.php:5`

**Constat.** Le docblock de classe décrit une commande par classe ; le même fichier précise plus bas que ce découpage n'existe plus.

**Preuve.** l.5-6 : « nombre de repas de cantine par classe » ; l.64-65 : « Plus aucun découpage par classe : le fournisseur livre pour l'établissement. »

**Correction proposée.** Écrire « nombre de repas de cantine pour l'établissement ».

<a id="cmc-23"></a>

### CMC-23 — year_key_for_date() : renvoi à une migration qui n'existe plus

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-year.php:103`

**Constat.** Le PHPDoc justifie la dérivation de la clé par une migration qui créerait une configuration par année historisée. Les seules migrations restantes sont 4-16-0, 4-17-0, 4-20-0 et 4-22-0 ; aucune ne le fait.

**Preuve.** l.102-103 : « La dérivation garantit qu'une date hors config retrouve quand même ses patterns (la migration crée une config par année historisée). »

**Correction proposée.** Retirer la parenthèse.

<a id="cmc-24"></a>

### CMC-24 — psc_is_school_day() : « ne dépend d'aucune configuration en base », alors qu'elle lit le calendrier importé

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/school-calendar.php:17`

**Constat.** Le PHPDoc affirme l'indépendance vis-à-vis de la base ; la fonction appelle psc_is_school_vacation(), donc Psc_School_Calendar::is_closed(), et l'en-tête du même fichier dit le contraire.

**Preuve.** l.17 : « Ne dépend d'aucune configuration en base (ex : widget menu public). » ; l.4 : « Dépend des données importées (wp_psc_school_calendar). » ; l.11-12 : « return Psc_School_Calendar::is_closed($date_str); ».

**Correction proposée.** Préciser ce dont elle ne dépend pas (la configuration d'année, Psc_School_Year) ou supprimer la phrase.

<a id="cmc-25"></a>

### CMC-25 — Renvois à handle_submit / handle_approve devenus imprécis depuis le découpage

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sepa-mandate.php:7`, `includes/helpers/banking.php:111`

**Constat.** Les deux commentaires renvoient aux points d'entrée, alors que le code visé a été extrait : la génération et la suppression du mandat sont dans submit_store_and_notify(), la référence du mandat à l'approbation dans approve_parent_fields().

**Preuve.** sepa-mandate.php:7 « supprimé (cf. Psc_Requests::handle_submit) » ; banking.php:111-112 « (Psc_Requests::handle_submit)… (Psc_Requests::handle_approve) ». Code : includes/class-psc-requests.php:622 et :639 (submit_store_and_notify, l.604), :952 (approve_parent_fields, l.930).

**Correction proposée.** Pointer vers les deux méthodes extraites.

<a id="cmc-26"></a>

### CMC-26 — Renvois à des paragraphes et étapes de documents de travail absents du dépôt

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/settings.php:118`, `includes/helpers/admin-ui.php:57`, `includes/helpers/audit.php:481`, `includes/helpers/audit.php:502`, `includes/helpers/audit.php:783`, `includes/helpers/audit.php:795`

**Constat.** Six commentaires renvoient à un « § » ou à une « étape » d'un plan de travail qui n'est pas dans le dépôt : le lecteur ne peut pas suivre le renvoi, et c'est de l'historique de chantier.

**Preuve.** settings.php:118 « (cf. tâche de refonte messagerie, §4.2 et §6.1) » ; audit.php:481 « (réorganisation du menu, §6) » ; audit.php:502 « Journal d'audit lui-même (étape 4) » ; audit.php:781-784 « (capture générique, étape 3.1)… (étape 3.2) ». grep « refonte messagerie » et « réorganisation du menu » dans docs/ : aucun résultat.

**Correction proposée.** Supprimer ces renvois, ou les remplacer par un chemin de fichier existant.

<a id="cmc-27"></a>

### CMC-27 — helpers/audit.php : environ 24 commentaires superflus sur 110 (≈ 22 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/audit.php:31`, `includes/helpers/audit.php:118`, `includes/helpers/audit.php:233`, `includes/helpers/audit.php:273`, `includes/helpers/audit.php:480`, `includes/helpers/audit.php:502`

**Constat.** 18 bannières de section « /\* ---------------- … ---------------- \*/ » découpent le registre (l.31, 47, 55, 69, 118, 142, 151, 175, 210, 233, 260, 331, 348, 417, 446, 454, 462, 502), auxquelles s'ajoutent des mentions d'historique et des numéros d'étape. Deux de ces bannières sont en plus fausses (constat distinct).

**Preuve.** l.273 « Relance des seuls envois en échec (Psc_Envois, depuis 5.22.0). » ; l.480 « Déplacé depuis Réglages vers Commande fournisseur > » ; l.502 « /\* ---------------- Journal d'audit lui-même (étape 4) ---------------- \*/ ».

**Correction proposée.** Scinder le registre en sous-tableaux nommés par domaine (le nom remplace la bannière) et retirer les mentions de version et de déplacement.

<a id="cmc-28"></a>

### CMC-28 — class-psc-sidscm.php : environ 18 commentaires superflus sur 173 (≈ 10 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sidscm.php:204`, `includes/class-psc-sidscm.php:387`, `includes/class-psc-sidscm.php:522`, `includes/class-psc-sidscm.php:820`, `includes/class-psc-sidscm.php:867`, `includes/class-psc-sidscm.php:1106`

**Constat.** 8 bannières de section (l.204, 387, 558, 777, 867, 947, 1075, 1106), des PHPDoc d'une ligne qui redisent le nom de la méthode et quelques mentions d'historique (« jamais l'ancienne table », l.653 ; « Lectures groupées (P2-09) », l.690).

**Preuve.** l.522 « /\*\* Heure saisie valide (HH:MM, 00:00 à 23:59) ? \*/ » ; l.820 « /\*\* L'enfant est-il attendu à au moins un service cette semaine (jours ouverts) ? \*/ » ; l.867 « /\* ---------------- Pointage de présence ---------------- \*/ ».

**Correction proposée.** Retirer bannières et paraphrases ; garder les blocs qui justifient la minimisation, les limites de débit et la revérification du registre.

<a id="cmc-29"></a>

### CMC-29 — class-psc-school-years.php : environ 17 commentaires superflus sur 59 (≈ 29 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-years.php:17`, `includes/class-psc-school-years.php:28`, `includes/class-psc-school-years.php:137`, `includes/class-psc-school-years.php:279`, `includes/class-psc-school-years.php:456`, `includes/class-psc-school-years.php:664`

**Constat.** 8 bannières (l.17, 71, 122, 333, 423, 535, 639, 661), des PHPDoc qui paraphrasent la signature et de l'historique (« se faisait en deux… », « appelaient classe_for() enfant par enfant », « depuis 4.15.0 », « Déplacées depuis helpers.php »).

**Preuve.** l.28 « /\*\* Vide les lectures mémorisées de cette classe. \*/ » ; l.137 « /\*\* Année par sa clé ('2026-2027'), ou null. \*/ » ; l.456 « /\*\* Vrai si l'enfant est inscrit à l'année donnée (l'année active par défaut). \*/ » ; l.664 « Déplacées depuis helpers.php ».

**Correction proposée.** Supprimer bannières, paraphrases et historique ; conserver les blocs sur l'atomicité du passage d'année et l'invalidation des lectures.

<a id="cmc-30"></a>

### CMC-30 — class-psc-school-year.php : environ 11 commentaires superflus sur 38 (≈ 29 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-year.php:7`, `includes/class-psc-school-year.php:50`, `includes/class-psc-school-year.php:63`, `includes/class-psc-school-year.php:115`, `includes/class-psc-school-year.php:258`, `includes/class-psc-school-year.php:263`

**Constat.** 3 bannières (l.50, 127, 342), de l'historique dans l'en-tête (« plus aucune notion de trimestre », « Depuis 4.15.0 ») et des PHPDoc d'une ligne qui redisent le nom de la méthode.

**Preuve.** l.63 « /\*\* Configuration d'une année par sa clé ('2026-2027'), ou null. \*/ » ; l.258 « /\*\* Un jour est-il un jour d'école (donc de service potentiel) ? \*/ » ; l.263 « /\*\* Jours d'école d'une plage inclusive, triés. \*/ » ; l.7-8 « plus aucune notion de trimestre. Depuis 4.15.0, l'année est une seule ligne ».

**Correction proposée.** Retirer ces commentaires ; mettre l'en-tête au présent sans référence de version.

<a id="cmc-31"></a>

### CMC-31 — class-psc-sepa-mandate.php : 9 commentaires superflus sur 12 (75 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sepa-mandate.php:51`, `includes/class-psc-sepa-mandate.php:76`, `includes/class-psc-sepa-mandate.php:100`, `includes/class-psc-sepa-mandate.php:119`, `includes/class-psc-sepa-mandate.php:150`, `includes/class-psc-sepa-mandate.php:155`

**Constat.** Sept marqueurs « // ---- … ---- » découpent la fonction de construction du PDF (l.51, 56, 76, 86, 100, 119, 129) et deux PHPDoc d'une ligne paraphrasent leur fonction.

**Preuve.** l.51 « // ---- Titre ---- » ; l.100 « // ---- Débiteur ---- » ; l.150 « /\*\* Regroupe l'IBAN en blocs de 4 caractères pour la lisibilité. \*/ » ; l.155 « /\*\* Encode une chaîne UTF-8 en ISO-8859-1 pour FPDF. \*/ ».

**Correction proposée.** Extraire une méthode privée par section du mandat (le nom remplace le marqueur) ; garder seulement la mention « formulation officielle CFONB/EPC » (l.56), qui est un pourquoi.

<a id="cmc-32"></a>

### CMC-32 — class-psc-requests.php : environ 10 commentaires superflus sur 172 (≈ 6 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-requests.php:115`, `includes/class-psc-requests.php:230`, `includes/class-psc-requests.php:642`, `includes/class-psc-requests.php:768`, `includes/class-psc-requests.php:868`, `includes/class-psc-requests.php:890`

**Constat.** 4 bannières (l.115, 230, 642, 768), des mentions d'historique (« laissait auparavant », « désormais ») et le PHPDoc de la purge (l.53-56) qui répète les durées 7 / 90 / 180 jours déjà portées par le code.

**Preuve.** l.868 « d'écriture à mi-course laissait auparavant une famille sans » ; l.890 « désormais la première, puis constate que la demande est traitée » ; l.230 « /\* ---------------- Soumission publique ---------------- \*/ ».

**Correction proposée.** Retirer les bannières et reformuler au présent les deux blocs d'historique (garder la raison de la transaction et du verrou).

<a id="cmc-33"></a>

### CMC-33 — class-psc-school-calendar.php : environ 8 commentaires superflus sur 78 (≈ 10 %)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-calendar.php:34`, `includes/class-psc-school-calendar.php:563`, `includes/class-psc-school-calendar.php:784`, `includes/class-psc-school-calendar.php:790`, `includes/class-psc-school-calendar.php:842`, `includes/class-psc-school-calendar.php:905`

**Constat.** Deux bannières encadrées (l.563-565, l.905-909) et des PHPDoc d'une ligne qui redisent le nom de la méthode ; le bloc l.953-954 raconte l'état antérieur (« il n'y a plus rien à supprimer »).

**Preuve.** l.34 « /\*\* Tous les jours enregistrés (fermés ou réouverts manuellement), triés. \*/ » ; l.784 « /\*\* Fermeture à notifier, ou null si inconnue ou purgée. \*/ » ; l.790 « /\*\* Purge des fermetures notifiées depuis plus de FERMETURE_TTL. \*/ ».

**Correction proposée.** Retirer bannières et paraphrases ; reformuler le bloc de close_service() au présent.

<a id="cmc-34"></a>

### CMC-34 — Année de rentrée : deux seuils de mois différents (août / septembre) sans explication, et fin d'année au 6 juillet

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-year.php:111`, `includes/class-psc-school-years.php:133`, `includes/helpers/school-calendar.php:81`, `includes/class-psc-school-year.php:489`

**Constat.** La clé d'année d'une date bascule en août (mois &lt; 8) dans deux classes, alors que psc_rentree_year() bascule en septembre (mois >= 9) : une date d'août n'appartient pas à la même année selon la fonction, et aucun commentaire ne dit si c'est voulu. La date de fin par défaut « 07-06 » n'est pas expliquée non plus.

**Preuve.** school-year.php:111 et school-years.php:133 : « if ((int) substr($d, 5, 2) &lt; 8) $y--; » ; school-calendar.php:81 : « return $month >= 9 ? $year : $year - 1; » ; school-year.php:489 : « sprintf('%d-07-06', $y + 1) ».

**Correction proposée.** Commenter la raison de chaque seuil, ou les unifier si l'écart n'est pas voulu ; nommer la date de fin par défaut.

<a id="cmc-35"></a>

### CMC-35 — Compteur de fermetures : astuce LAST_INSERT_ID / rows_affected non expliquée

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-calendar.php:777`

**Constat.** Le commentaire dit pourquoi le compteur est atomique mais pas pourquoi l'identifiant vaut 1 quand rows_affected vaut 1 (insertion : insert_id n'est pas renseigné par LAST_INSERT_ID(expr) ; mise à jour : rows_affected vaut 2).

**Preuve.** l.777 : « $id = (int) $wpdb->rows_affected === 1 ? 1 : (int) $wpdb->insert_id; » après « ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(option_value + 1) » (l.774).

**Correction proposée.** Ajouter une ligne sur la sémantique MySQL (1 ligne = insertion, 2 = mise à jour).

<a id="cmc-36"></a>

### CMC-36 — psc_decrypt_raw() : décalages 28 / 12 / 16 du format AES-GCM sans commentaire

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/crypto.php:170`

**Constat.** La branche sodium nomme sa constante ; la branche OpenSSL découpe le message avec trois littéraux (IV de 12 octets, étiquette de 16, donc en-tête de 28) que rien n'explique.

**Preuve.** l.170-173 : « strlen($raw) > 28 … substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16) ».

**Correction proposée.** Nommer les deux longueurs ou documenter le format « IV (12) | tag (16) | chiffré ».

<a id="cmc-37"></a>

### CMC-37 — Contrôles bancaires : formules et exceptions sans source ni explication

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/banking.php:72`, `includes/helpers/banking.php:40`, `includes/helpers/banking-uk.php:14`, `includes/class-psc-sepa-export.php:45`

**Constat.** La clé RIB utilise les poids 89 / 15 / 3 et la clé IBAN est bornée à 2..98 sans justification ; les exceptions VocaLink (paires de contrôles, tables de poids de remplacement) sont appliquées sans numéro d'exception ; reference() n'a pas de PHPDoc alors qu'elle encode les règles EPC sur les barres obliques.

**Preuve.** banking.php:72 « 97 - ((89 \* (int) substr($iban, 4, 5) + 15 \* (int) substr($iban, 9, 5) + 3 \* $remainder) % 97) » ; banking.php:40 « if ($key &lt; 2 || $key > 98) return false; » ; banking-uk.php:14 « if (count($checks) === 2 && $checks[0][4] === 2 && $checks[1][4] === 9 && $account[0] !== '0') » ; sepa-export.php:48 « $value[0] !== '/' && substr($value, -1) !== '/' && strpos($value, '//') === false ».

**Correction proposée.** Une ligne par règle citant la norme (clé RIB, ISO 13616, numéro d'exception VocaLink, règle EPC sur les « / »).

<a id="cmc-38"></a>

### CMC-38 — Valeurs littérales sans justification : 8 semaines, plafond de 100 000 centimes, durée factice d'un jour

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sidscm.php:581`, `includes/class-psc-tarifs.php:70`, `includes/helpers/retention.php:72`

**Constat.** Trois littéraux portent une décision non écrite : l'horizon de 8 semaines de l'écran intervenants, le plafond de 1 000 euros d'un tarif, et « days => 1 » pour les justificatifs d'assurance alors que leur purge suit une date (1er octobre) et non une durée.

**Preuve.** sidscm.php:581 « for ($offset = 0; $offset &lt;= 8; $offset++) » ; tarifs.php:70 « $centimes = max(0, min(100000, (int) $centimes)); » ; retention.php:72 « 'enabled' => true, 'days' => 1, 'hook' => 'psc_purge_departed_children' » à côté de la raison « Supprimé à partir du 1er octobre qui suit la fin de son année scolaire ».

**Correction proposée.** Constante nommée ou commentaire d'une ligne donnant la raison de chaque valeur.
