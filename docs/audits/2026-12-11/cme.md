# Audit du 11/12/2026 — Commentaires — bin, tests, CI

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre « commentaires-outillage » (dépôt la racine du dépôt : bin/, tests/, helpers/\*.ts, scripts/, mu-plugins/, .github/workflows/) : 4 307 lignes de commentaire en 1 349 blocs sur 142 fichiers, extraites par script puis relues avec leur contexte. J'en juge environ 13 % superflues (≈ 550 lignes, soit à peu près un bloc sur cinq) : surtout des bannières de section, des étiquettes d'étape qui redisent l'assertion suivante, des mentions d'historique et quelques blocs recopiés. Les cinq fichiers les plus chargés sont bin/seed-journey.php (162 lignes sur 481), tests/unit/run.php (161/634), tests/parent-connu.spec.ts (125/448), .github/workflows/e2e.yml (99/341) et bin/verify-sessions-demandes.php (96/692). Le vrai problème n'est pas le volume mais la vingtaine de commentaires faux ou périmés (vocabulaire « trimestre / libellé » d'avant le schéma 4.15.0, fichiers cités qui n'existent plus, en-têtes jamais remis à jour), dont deux touchent une règle métier ou de sécurité. Ce qui est sain : les commentaires des workflows expliquent presque tous un incident ou une contrainte réelle, les en-têtes des scripts verify-\* disent ce qui est verrouillé et comment les données sont isolées, les sondes d'intégration et les helpers sont sobres, et je n'ai trouvé aucun code commenté. Limites : rien n'a été exécuté (lecture seule) ; les specs ont été relues à partir des commentaires extraits avec deux lignes de contexte, pas ligne à ligne, et les décomptes par fichier sont approximatifs ; journeys/ et playwright/ sont hors périmètre.

## Constats retenus (49)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [CME-01](#cme-01) | haute | commentaire | S | non vérifié | Seed de la documentation : « allergie signalée — l'enfant apporte son repas » contredit la règle « cantine sans repas » |
| [CME-02](#cme-02) | haute | commentaire | S | non vérifié | mu-plugins de dev annoncés « jamais déployés » alors que docker-compose.prod.yml les monte |
| [CME-03](#cme-03) | moyenne | commentaire | S | non vérifié | release.yml : négation manquante sur les droits du dossier privé créé par root |
| [CME-04](#cme-04) | moyenne | commentaire | S | non vérifié | e2e.yml : le commentaire de l'étape « Vérifications PHP autonomes » décrit deux scripts et des garanties qui n'existent plus |
| [CME-05](#cme-05) | moyenne | commentaire | S | non vérifié | tests/unit/run.php : en-tête figé sur « trois seuls fichiers » et « l'unique fonction WordPress » |
| [CME-06](#cme-06) | moyenne | commentaire | S | non vérifié | tests/unit/run.php renvoie à bin/verify-planning-migration.php, qui n'existe pas |
| [CME-07](#cme-07) | moyenne | commentaire | S | non vérifié | seed-supplier-order.php : en-tête qui décrit trimestres, wp_psc_calendar_days et wp_psc_registrations.trimestre_id |
| [CME-08](#cme-08) | moyenne | commentaire | S | non vérifié | seed-sidscm.php : l'en-tête annonce des PATTERNS de rythme, le code écrit des exceptions et explique pourquoi un pattern serait faux |
| [CME-09](#cme-09) | moyenne | commentaire | S | non vérifié | seed-planning-2.php : critère du « mois de travail » faux dans l'en-tête |
| [CME-10](#cme-10) | moyenne | commentaire | S | non vérifié | Vocabulaire « libellé d'année » et « trimestre » d'avant le schéma 4.15.0 resté dans cinq commentaires |
| [CME-11](#cme-11) | moyenne | commentaire | S | non vérifié | verify-promotion-logic.php annonce cinq enfants de test, il y en a quatre |
| [CME-12](#cme-12) | moyenne | commentaire | S | non vérifié | verify-migrations.php : « base jetable psc_scratch » introuvable ailleurs dans le dépôt |
| [CME-13](#cme-13) | moyenne | commentaire | S | non vérifié | Cinq scripts renvoient à AUDIT.md, qui n'existe plus à la racine |
| [CME-14](#cme-14) | moyenne | commentaire | S | non vérifié | Renvois à docs-plan/PLAN.md, dossier absent du dépôt |
| [CME-15](#cme-15) | moyenne | commentaire | S | non vérifié | helpers/env.ts cite docker-compose.test.yml, qui n'existe pas |
| [CME-16](#cme-16) | moyenne | commentaire | S | non vérifié | helpers/mailpit.ts se dit partagé entre deux specs, seize fichiers l'importent |
| [CME-17](#cme-17) | moyenne | commentaire | S | non vérifié | parent-connu.spec.ts : renvois à includes/helpers.php, à l'option psc_service_prices et à fixtures.md, tous périmés |
| [CME-18](#cme-18) | moyenne | commentaire | S | non vérifié | request-approval.spec.ts : l'en-tête promet un « rapprochement contrôlé » qu'aucun test ne couvre, et un commentaire orphelin en parle encore |
| [CME-19](#cme-19) | moyenne | commentaire | S | non vérifié | planning-overflow.spec.ts : « Mes enfants : 7 colonnes dont un champ libre (allergies) » |
| [CME-20](#cme-20) | moyenne | commentaire | S | non vérifié | school-year-promotion.spec.ts : « Camille redouble » alors que le test la fait passer de CP en CE2 |
| [CME-21](#cme-21) | basse | commentaire | S | non vérifié | Années de test dites « réservées » mais partagées par deux scripts qui les purgent chacun |
| [CME-22](#cme-22) | basse | commentaire | S | non vérifié | Trois commentaires détachés du code qu'ils décrivent |
| [CME-23](#cme-23) | basse | commentaire | S | non vérifié | Deux lignes mortes dont le commentaire est la seule raison d'être |
| [CME-24](#cme-24) | basse | commentaire | S | non vérifié | test-stack.sh : l'aide affiche les lignes 2 à 20 d'un en-tête qui en fait 24 |
| [CME-25](#cme-25) | basse | commentaire | S | non vérifié | verify-envois.php : numérotation des étapes incohérente (5 bis, 7, 6, 7) |
| [CME-26](#cme-26) | basse | commentaire | S | non vérifié | verify-migrations.php : la liste « Ce que le scénario verrouille » oublie 4.20.0 |
| [CME-27](#cme-27) | basse | commentaire | M | non vérifié | 45 annotations « phpcs:ignore » dans bin/ pour un outil absent de l'outillage |
| [CME-28](#cme-28) | basse | commentaire | S | non vérifié | Blocs de commentaire recopiés mot pour mot d'un fichier à l'autre |
| [CME-29](#cme-29) | basse | commentaire | S | non vérifié | Mentions d'historique « Origine : audit du 14/10/2026, lot N (scindé par domaine) » dans douze en-têtes |
| [CME-30](#cme-30) | basse | commentaire | S | non vérifié | Coquilles qui changent ou brouillent le sens de trois commentaires |
| [CME-31](#cme-31) | basse | commentaire | S | non vérifié | bin/seed-docs-screenshots.php : la moitié des commentaires sont des bannières de section |
| [CME-32](#cme-32) | basse | commentaire | S | non vérifié | tests/unit/run.php : bannières, paraphrases et mentions d'historique (≈ 25 % des commentaires) |
| [CME-33](#cme-33) | basse | commentaire | S | non vérifié | bin/seed-journey.php : bannières, paraphrases et historique (≈ 23 % des commentaires) |
| [CME-34](#cme-34) | basse | commentaire | S | non vérifié | tests/parent-connu.spec.ts : bannières de scène redondantes avec l'identifiant passé à playScene() |
| [CME-35](#cme-35) | basse | commentaire | S | non vérifié | tests/planning-2.spec.ts : étiquettes « Rendu : / Base : » qui redisent l'assertion suivante |
| [CME-36](#cme-36) | basse | commentaire | S | non vérifié | bin/verify-sessions-demandes.php : 17 bannières de section sur 37 blocs |
| [CME-37](#cme-37) | basse | commentaire | S | non vérifié | bin/verify-rgpd.php : 11 bannières de section sur 25 blocs |
| [CME-38](#cme-38) | basse | commentaire | S | non vérifié | tests/pickup-persons.spec.ts : 14 bannières d'étape sur 26 blocs |
| [CME-39](#cme-39) | basse | commentaire | S | non vérifié | tests/supplier-order.spec.ts : bannières numérotées et explications redites |
| [CME-40](#cme-40) | basse | commentaire | S | non vérifié | bin/verify-promotion-logic.php : cinq bannières encadrées (28 % des lignes de commentaire) |
| [CME-41](#cme-41) | basse | commentaire | S | non vérifié | bin/seed-sidscm.php : cinq bannières encadrées (27 % des lignes de commentaire) |
| [CME-42](#cme-42) | basse | commentaire | S | non vérifié | tests/unit/audit-redaction.php : 12 bannières sur 18 blocs |
| [CME-43](#cme-43) | basse | commentaire | S | non vérifié | tests/integration/data-protection-contracts.php : 9 bannières sur 10 blocs |
| [CME-44](#cme-44) | basse | commentaire | S | non vérifié | bin/verify-menu-choix.php : 9 bannières numérotées sur 20 blocs |
| [CME-45](#cme-45) | basse | commentaire | S | non vérifié | bin/verify-menu-notes.php : 8 bannières numérotées sur 15 blocs |
| [CME-46](#cme-46) | basse | commentaire | S | non vérifié | bin/verify-menu-affiche.php : 7 bannières numérotées sur 16 blocs |
| [CME-47](#cme-47) | basse | commentaire | S | non vérifié | bin/verify-menu-types.php : 6 bannières numérotées sur 10 blocs |
| [CME-48](#cme-48) | basse | commentaire | S | non vérifié | tests/menu-choix-fournisseur.spec.ts : 6 bannières d'étape |
| [CME-49](#cme-49) | basse | commentaire | S | non vérifié | tests/menu-notes-fournisseur.spec.ts : 5 bannières d'étape |

<a id="cme-01"></a>

### CME-01 — Seed de la documentation : « allergie signalée — l'enfant apporte son repas » contredit la règle « cantine sans repas »

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-docs-screenshots.php:160`, `bin/seed-docs-screenshots.php:329`

**Constat.** Le commentaire affirme qu'un signalement alimentaire de la famille fait que l'enfant apporte son repas. Le code ne pose que le signalement (aucun Psc_Sans_Repas::set dans le fichier) ; or la décision de la mairie est que le signalement seul ne change rien tant que la mairie n'a pas posé « cantine sans repas ». Le message de fin parle en plus d'« allergie arachides consentie », alors que texte libre et consentement ont été supprimés en 4.20.0 (ce que le même commentaire rappelle).

**Preuve.** seed-docs-screenshots.php:160-163 « // Alma (CE2) : allergie alimentaire signalée — l'enfant apporte son repas (garderie cantine). » puis `'food_allergy_signal' => 1,` ; :329 « — allergie arachides consentie ». À l'inverse bin/seed-supplier-order.php:84-85 : « Le signalement de la famille seul (Aline, Théo) ne change rien tant que la mairie n'a pas posé ce flag. »

**Correction proposée.** Réécrire le commentaire (« signalement alimentaire seul : toujours comptée à la cantine, échange mairie à prévoir ») et le message de fin (« signalement alimentaire »), ou poser réellement le statut par Psc_Sans_Repas::set si la capture doit montrer un enfant sans repas.

<a id="cme-02"></a>

### CME-02 — mu-plugins de dev annoncés « jamais déployés » alors que docker-compose.prod.yml les monte

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : SEC-05 (feuille de route, mis de côté)

**Emplacements** : `mu-plugins/psc-frozen-clock.php:6`, `mu-plugins/psc-offline-updates.php:5`, `docker-compose.prod.yml:60`

**Constat.** Deux en-têtes garantissent que le dossier mu-plugins/ n'existe qu'en développement. Le fichier de production monte ce même dossier : l'horloge figée, le SMTP Mailpit et la coupure des mises à jour seraient chargés en production. Le point SEC-05 est connu et mis de côté ; l'élément nouveau est que les commentaires affirment la garantie inverse et rassurent à tort le lecteur.

**Preuve.** psc-frozen-clock.php:6-7 « Ce dossier n'est monté que dans l'environnement de développement (docker-compose.yml) » ; psc-offline-updates.php:5 « (dossier mu-plugins/, jamais déployé) » ; docker-compose.prod.yml:60 « - ./mu-plugins:/var/www/html/wp-content/mu-plugins ».

**Correction proposée.** Tant que SEC-05 n'est pas traité, écrire dans les deux en-têtes que docker-compose.prod.yml monte encore ce dossier (renvoi SEC-05) ; une fois le montage retiré, les commentaires redeviennent exacts.

<a id="cme-03"></a>

### CME-03 — release.yml : négation manquante sur les droits du dossier privé créé par root

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `.github/workflows/release.yml:161`

**Constat.** Le commentaire dit que le dossier privé créé par root serait « inscriptible » pour le serveur web ; c'est l'inverse, et c'est précisément la raison d'exécuter sous www-data.

**Preuve.** release.yml:161-163 « créé par root, il serait ensuite inscriptible pour le serveur web. » contre e2e.yml:137 « Créé par root, il reste inaccessible en écriture au serveur web, et les dépôts de justificatifs échouent ensuite en silence ».

**Correction proposée.** Remplacer par « il ne serait plus inscriptible par le serveur web ».

<a id="cme-04"></a>

### CME-04 — e2e.yml : le commentaire de l'étape « Vérifications PHP autonomes » décrit deux scripts et des garanties qui n'existent plus

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `.github/workflows/e2e.yml:207`

**Constat.** Écrit quand l'étape ne lançait que la promotion des classes et l'historique des personnes autorisées, le bloc affirme que chaque script isole ses données par un « préfixe de libellé » et « n'active jamais l'année scolaire réelle ». L'étape lance aujourd'hui une quarantaine de scripts ; les années n'ont plus de libellé depuis 4.15.0 et plusieurs scripts activent une année de test puis réactivent celle d'origine. La phrase « Jusqu'ici… » est en outre de l'historique.

**Preuve.** e2e.yml:212-214 « Chaque script purge ses données avant et après (préfixe de libellé dédié) et n'active jamais l'année scolaire réelle » ; bin/verify-document-writes.php:27 « Crée deux années de test (2093-2094, 2094-2095), active la première le temps du test » ; bin/verify-school-year-integrity.php:18-19 « les active le temps du test puis RÉACTIVE toujours l'année active d'origine ».

**Correction proposée.** Réduire à la contrainte réelle : chaque script purge ses données avant et après et rend la main à l'année active d'origine ; WP_CLI::error() fait échouer l'étape.

<a id="cme-05"></a>

### CME-05 — tests/unit/run.php : en-tête figé sur « trois seuls fichiers » et « l'unique fonction WordPress »

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/unit/run.php:7`, `tests/unit/run.php:22`

**Constat.** L'en-tête annonce que le fichier teste trois helpers (banking, crypto, request) avec wp_salt() pour seul stub et « aucune autre dépendance ». Le fichier charge aujourd'hui aussi services, planning, session, ods, pdf, reglements et audit, et bouchonne __(), get_option(), apply_filters() et update_option().

**Preuve.** run.php:7-8 « sur les trois seuls fichiers qui n'ont besoin de rien d'autre qu'eux-mêmes » ; :22-24 « wp_salt() — l'unique fonction WordPress encore utilisée par ces helpers […] Aucune autre dépendance. »

**Correction proposée.** Remplacer la liste par la règle (« helpers purs chargés sans WordPress ; tout stub ajouté ici se justifie ») sans énumérer les fichiers, ou mettre la liste à jour.

<a id="cme-06"></a>

### CME-06 — tests/unit/run.php renvoie à bin/verify-planning-migration.php, qui n'existe pas

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/unit/run.php:237`

**Constat.** Le commentaire dit que la partie WordPress du modèle de déclaration est couverte par un script absent du dépôt : le lecteur croit à une couverture qu'il ne peut pas retrouver.

**Preuve.** run.php:235-237 « la partie WordPress (lectures en base, verrous, migration) est couverte par bin/verify-planning-migration.php et les specs E2E » ; `ls bin/verify-planning-migration.php` : No such file or directory.

**Correction proposée.** Citer les scripts réels qui couvrent verrous et lectures en base (bin/verify-billing-rule.php, tests/planning-2.spec.ts…) ou retirer le renvoi.

<a id="cme-07"></a>

### CME-07 — seed-supplier-order.php : en-tête qui décrit trimestres, wp_psc_calendar_days et wp_psc_registrations.trimestre_id

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-supplier-order.php:9`

**Constat.** L'en-tête justifie la seed par un « trimestre figurant scopé par label » et une contrainte NOT NULL sur une table qui n'existent plus dans le schéma (includes/migrations/schema.php). Le code, lui, crée une année scolaire archivée par year_key, et son propre commentaire plus bas décrit le bon modèle.

**Preuve.** seed-supplier-order.php:9-15 « le libellé du trimestre de test […] jamais wp_psc_calendar_days ni le trimestre actif — un trimestre "figurant" scopé par label suffit à satisfaire la contrainte NOT NULL de wp_psc_registrations.trimestre_id » contre :146-151 « Année scolaire "figurante", jamais activée […] Une seule ligne porte l'année et son calendrier (4.15.0) ».

**Correction proposée.** Réécrire l'en-tête d'après le commentaire des lignes 146-153 (année archivée couvrant la semaine cible, jamais « en préparation »).

<a id="cme-08"></a>

### CME-08 — seed-sidscm.php : l'en-tête annonce des PATTERNS de rythme, le code écrit des exceptions et explique pourquoi un pattern serait faux

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-sidscm.php:20`

**Constat.** L'en-tête décrit un rythme posé pour chaque lundi/mardi/jeudi/vendredi de l'année. Le code pose des ajouts exceptionnels sur les seuls jours ouverts de la semaine en cours, et son commentaire dit expressément qu'un rythme casserait le scénario.

**Preuve.** seed-sidscm.php:20-22 « des PATTERNS de rythme (v4) pour la semaine réellement en cours […] chaque lundi/mardi/jeudi/vendredi de l'année » contre :146-149 « Une seed par PATTERN serait faux ici […] La seed écrit donc des exceptions AJOUT par jour ouvert » et :153 `Psc_Planning::toggle_exception($enfant_a_id, $date, $service, true, true);`.

**Correction proposée.** Aligner l'en-tête : « des ajouts exceptionnels sur chaque jour ouvert de la semaine en cours (verrou passé), cf. plus bas ».

<a id="cme-09"></a>

### CME-09 — seed-planning-2.php : critère du « mois de travail » faux dans l'en-tête

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-planning-2.php:16`

**Constat.** L'en-tête dit que le mois retenu est le premier qui compte au moins cinq jours d'école. Le code retient le premier mois offrant un lundi non verrouillé à venir et un jour d'école postérieur ; le commentaire en ligne 76 décrit correctement ce critère.

**Preuve.** seed-planning-2.php:16-17 « le premier mois de l'année qui compte au moins cinq jours d'école » contre :76-80 « Premier mois offrant, parmi les jours d'école non verrouillés à venir : - un LUNDI (pattern_date) […] - un jour d'école POSTÉRIEUR (free_date). »

**Correction proposée.** Reprendre dans l'en-tête la formulation des lignes 76-80.

<a id="cme-10"></a>

### CME-10 — Vocabulaire « libellé d'année » et « trimestre » d'avant le schéma 4.15.0 resté dans cinq commentaires

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-school-year-promotion.php:9`, `bin/seed-school-year-promotion.php:25`, `bin/seed-school-year-promotion.php:156`, `bin/verify-school-year-integrity.php:18`, `bin/verify-promotion-logic.php:15`

**Constat.** Depuis P2-08 une année scolaire est une ligne identifiée par sa clé (year_key) : elle n'a plus de libellé et les trimestres ont disparu. Ces commentaires décrivent encore un isolement « par libellé » et comparent à des « fenêtres de trimestre », alors que le code purge et crée par clé ou par dates.

**Preuve.** seed-school-year-promotion.php:9 « le libellé des deux années scolaires de test » ; :25 « comme un seul trimestre/année actif » ; :156-157 « comme les fenêtres de trimestre des autres seeds » ; verify-school-year-integrity.php:18 « (libellés 2091-2092 et 2092-2093) » avec `Psc_School_Years::create('2091-09-01', '2092-07-04')` en :73 ; verify-promotion-logic.php:14-15 « scopées par un préfixe de libellé dédié ».

**Correction proposée.** Écrire « clé d'année » partout et supprimer les deux comparaisons aux trimestres.

<a id="cme-11"></a>

### CME-11 — verify-promotion-logic.php annonce cinq enfants de test, il y en a quatre

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-promotion-logic.php:84`

**Constat.** La bannière des fixtures parle de cinq enfants couvrant les cas limites ; le tableau n'en déclare que quatre (cp_vers_ce1, cm2_vers_sortie, sans_classe, enfant_sorti). Le lecteur cherche un cas limite qui n'est plus testé.

**Preuve.** verify-promotion-logic.php:83-84 « /\* Fixtures : deux années (ni l'une ni l'autre activée), un parent fictif, cinq enfants couvrant les cas limites. \*/ »

**Correction proposée.** Retirer le nombre (« un enfant par cas limite ») ou rétablir le cinquième cas s'il a été perdu par erreur.

<a id="cme-12"></a>

### CME-12 — verify-migrations.php : « base jetable psc_scratch » introuvable ailleurs dans le dépôt

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-migrations.php:8`

**Constat.** L'avertissement d'un script destructif renvoie, pour l'usage local, à une base qui n'est définie nulle part. La stack jetable réelle est celle de bin/test-stack.sh (npm run verify:local migrations, cf. AGENTS.md §9). Sur un script qui détruit le schéma, une consigne locale fausse est un piège.

**Preuve.** verify-migrations.php:8 « en local, sur la base jetable psc_scratch » ; seule occurrence de « psc_scratch » dans tout le dépôt.

**Correction proposée.** Remplacer par « en local, sur la stack de test jetable : npm run verify:local migrations ».

<a id="cme-13"></a>

### CME-13 — Cinq scripts renvoient à AUDIT.md, qui n'existe plus à la racine

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-rgpd.php:9`, `bin/verify-sessions-demandes.php:10`, `bin/verify-performance.php:13`, `bin/verify-notifications.php:10`, `bin/verify-school-calendar.php:11`

**Constat.** Les identifiants SEC-\*, RGPD-\*, PERF-\*, PRA-\* utilisés dans ces scripts sont censés se résoudre dans AUDIT.md ; le fichier a été archivé sous docs/audits/. Les références ne se résolvent plus.

**Preuve.** verify-rgpd.php:9 « Les références RGPD-\*, SEC-\*, PERF-\* renvoient à AUDIT.md. » ; `ls AUDIT.md` : No such file or directory (archive : docs/audits/2026-10-14-audit.md).

**Correction proposée.** Remplacer « AUDIT.md » par « docs/audits/2026-10-14-audit.md » dans les cinq en-têtes.

<a id="cme-14"></a>

### CME-14 — Renvois à docs-plan/PLAN.md, dossier absent du dépôt

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `.github/workflows/docs.yml:1`, `bin/seed-docs-screenshots.php:4`, `bin/seed-docs-screenshots.php:9`

**Constat.** Le workflow de documentation et la seed des captures s'appuient sur un plan (« étape 04 », « section C du plan ») qui n'est ni présent ni suivi par git.

**Preuve.** docs.yml:1 « # Documentation administrateur (MkDocs Material), cf. docs-plan/PLAN.md » ; seed-docs-screenshots.php:4 « (cf. docs-plan/PLAN.md, étape 04 et scripts/screenshots/) » ; :9-10 « cf. section C du plan » ; `ls docs-plan` : No such file or directory.

**Correction proposée.** Supprimer les trois renvois, en gardant dans la seed la seule contrainte utile (jeu de données entièrement fictif).

<a id="cme-15"></a>

### CME-15 — helpers/env.ts cite docker-compose.test.yml, qui n'existe pas

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `helpers/env.ts:9`

**Constat.** La stack de test n'a pas de fichier compose propre : elle est montée depuis docker-compose.yml sous un autre nom de projet, comme le dit bin/test-stack.sh.

**Preuve.** env.ts:9 « La stack de test locale (bin/test-stack.sh, docker-compose.test.yml) » ; `ls docker-compose.test.yml` : No such file or directory.

**Correction proposée.** Écrire « (bin/test-stack.sh, même docker-compose.yml sous un autre nom de projet) ».

<a id="cme-16"></a>

### CME-16 — helpers/mailpit.ts se dit partagé entre deux specs, seize fichiers l'importent

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `helpers/mailpit.ts:3`

**Constat.** La liste d'utilisateurs en commentaire est périmée et laisse croire qu'un changement de signature ne touche que deux specs.

**Preuve.** mailpit.ts:3-4 « Partagé entre tests/parent-connu.spec.ts et tests/supplier-order.spec.ts. » ; `grep -rln "helpers/mailpit" tests scripts playwright | wc -l` : 16.

**Correction proposée.** Supprimer la phrase (les imports font foi) ; garder « jamais via l'UI/iframe de prévisualisation », qui est la vraie contrainte.

<a id="cme-17"></a>

### CME-17 — parent-connu.spec.ts : renvois à includes/helpers.php, à l'option psc_service_prices et à fixtures.md, tous périmés

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/parent-connu.spec.ts:35`, `tests/parent-connu.spec.ts:42`, `tests/parent-connu.spec.ts:66`

**Constat.** includes/helpers.php n'est plus qu'un chargeur de 43 lignes sans aucune fonction : psc_services() est dans includes/helpers/services.php:176 et psc_day_label() dans includes/helpers/dates.php:38. L'option psc_service_prices a été supprimée par la migration 4.17.0 (tarifs datés, table psc_tarifs) : la consigne « à faire évoluer ensemble si psc_service_prices est un jour surchargé » vise un mécanisme disparu, alors que les prix en dur du spec dépendent désormais de la grille datée. Enfin « fixtures.md » n'existe pas : la section « ## fixtures » est dans journeys/parent-connu.md:48.

**Preuve.** parent-connu.spec.ts:35-38 « // includes/helpers.php:psc_services() — valeurs par défaut. […] si psc_service_prices est un jour surchargé en base. » ; :42 « Reproduit includes/helpers.php:psc_day_label() » ; :66 « // fixtures.md : le parcours ne déclare que le premier enfant » ; includes/migrations/4-17-0.php:67 `delete_option('psc_service_prices');`.

**Correction proposée.** Pointer vers includes/helpers/services.php et dates.php, remplacer la consigne par « à revoir si la grille Psc_Tarifs en vigueur diffère des tarifs par défaut », et écrire « journeys/parent-connu.md, § fixtures ».

<a id="cme-18"></a>

### CME-18 — request-approval.spec.ts : l'en-tête promet un « rapprochement contrôlé » qu'aucun test ne couvre, et un commentaire orphelin en parle encore

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/request-approval.spec.ts:11`, `tests/request-approval.spec.ts:28`

**Constat.** Le point 5 de l'en-tête annonce la couverture du rapprochement des demandes approuvées avant le correctif. Le fichier ne contient aucun test de ce nom (six tests : approbation manuelle, automatique, SEPA, ajout et retrait du second parent, en-têtes de cache) et aucun code de rapprochement d'allergies n'existe plus dans includes/. Le commentaire des lignes 28-29 décrit une constante supprimée (texte libre d'allergie) : il ne précède plus rien.

**Preuve.** request-approval.spec.ts:11-13 « 5. le rapprochement contrôlé complète les fiches des demandes approuvées AVANT le correctif » ; :27-30 `const FOOD_SIGNAL = true;` puis « // Texte libre d'avant le signalement alimentaire : seules les demandes anciennes en portent encore, et le rapprochement doit toujours les reporter. » suivi d'une ligne vide.

**Correction proposée.** Supprimer le point 5 et le commentaire orphelin ; remplacer « stocke l'allergie » par « stocke le signalement alimentaire » dans les points 1 à 4.

<a id="cme-19"></a>

### CME-19 — planning-overflow.spec.ts : « Mes enfants : 7 colonnes dont un champ libre (allergies) »

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/planning-overflow.spec.ts:78`

**Constat.** Le tableau « Mes enfants » compte huit colonnes et la colonne des allergies n'est plus un champ libre depuis 4.20.0 (RGPD-10) : elle affiche un simple badge. Le commentaire entretient l'idée qu'un texte médical libre est encore affiché.

**Preuve.** planning-overflow.spec.ts:78 « // Mes enfants : 7 colonnes dont un champ libre (allergies). » ; templates/portal-enfants.php:16 porte huit `&lt;th scope="col">` (Prénom, Nom, Classe, Naissance, Régime, Allergies alimentaires, Actif, Actions) et :42 affiche le badge « Échange mairie à prévoir ».

**Correction proposée.** Écrire « Mes enfants : tableau le plus large du portail » sans nombre de colonnes ni mention de champ libre.

<a id="cme-20"></a>

### CME-20 — school-year-promotion.spec.ts : « Camille redouble » alors que le test la fait passer de CP en CE2

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/school-year-promotion.spec.ts:286`

**Constat.** Camille est en CP et la progression propose CE1 ; choisir CE2 est un saut de classe, pas un redoublement (qui la laisserait en CP). Le commentaire décrit mal le cas métier que la correction manuelle est censée illustrer.

**Preuve.** school-year-promotion.spec.ts:286-288 « // Correction manuelle : la mairie sait que Camille redouble, CE2 plutôt que le CE1 proposé. » puis `.selectOption('CE2');` ; :270 « // CP -> CE1 proposé par défaut ».

**Correction proposée.** Écrire « la mairie sait que Camille saute une classe » (ou choisir CP si c'est bien le redoublement qu'on veut couvrir).

<a id="cme-21"></a>

### CME-21 — Années de test dites « réservées » mais partagées par deux scripts qui les purgent chacun

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-billing-rule.php:8`, `bin/verify-school-year-model.php:26`, `bin/verify-dated-tariffs.php:5`, `bin/verify-school-year-integrity.php:18`

**Constat.** 2085-2086 est annoncée « réservée » par verify-billing-rule et utilisée (créée, activée, purgée) par verify-school-year-model ; 2091-2092 l'est par verify-dated-tariffs et par verify-school-year-integrity. Rien ne casse tant que les scripts tournent l'un après l'autre, mais le mot « réservée » est faux et aucun commentaire ne signale le partage.

**Preuve.** verify-billing-rule.php:8 « une année réservée (2085-2086) » et verify-school-year-model.php:45 `$keys = array('2014-2015', '2015-2016', '2016-2017', '2085-2086', '2086-2087');` ; verify-dated-tariffs.php:5 « une famille et une année réservées (2091-2092) » et verify-school-year-integrity.php:38 `$labels = array('2091-2092', '2092-2093');`.

**Correction proposée.** Donner une année distincte à chaque script, ou tenir en tête de bin/ la liste des années de test attribuées.

<a id="cme-22"></a>

### CME-22 — Trois commentaires détachés du code qu'ils décrivent

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-sidscm.php:135`, `bin/verify-school-calendar.php:145`, `tests/supplier-order.spec.ts:30`

**Constat.** Dans seed-sidscm, le début d'un commentaire de bloc est resté collé en fin de ligne d'un enroll() sans rapport. Dans verify-school-calendar, « Correction manuelle prioritaire » coiffe le code de relance d'un envoi. Dans supplier-order.spec, l'explication sur le nom du conteneur (importé de helpers/env) surmonte la constante du chemin de wp-cli.

**Preuve.** seed-sidscm.php:135 `Psc_School_Years::enroll($enfant_b_id, $week_year_id, 'CM1');    // Le même calcul que Psc_Sidscm::ajax_data() : la seed et l'écran` ; verify-school-calendar.php:145-147 « // Correction manuelle prioritaire : la plage fermée est marquée manual. » suivi de `$wpdb->update($t_env, array('statut' => Psc_Envois::ECHEC), …)` ; supplier-order.spec.ts:30-34 « // Le nom du conteneur vient de l'environnement CI (PSC_WP_CONTAINER…) » puis `const CONTAINER_WP_CLI = '/usr/local/bin/wp-cli.phar';`.

**Correction proposée.** Remettre le commentaire de seed-sidscm sur sa propre ligne avant le calcul des jours ouverts, déplacer celui de verify-school-calendar au-dessus du contrôle « manual », supprimer celui de supplier-order.spec (l'explication vit dans helpers/env.ts).

<a id="cme-23"></a>

### CME-23 — Deux lignes mortes dont le commentaire est la seule raison d'être

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-planning-2.php:45`, `tests/unit/run.php:241`

**Constat.** Aucun code commenté dans le périmètre, mais deux restes : une clé de configuration déclarée « non utilisée » (et lue nulle part dans seed-planning-2), et une variable $forf affectée puis jamais relue.

**Preuve.** seed-planning-2.php:45 `'page_slug'       => null, // non utilisé ; le parcours passe par le portail du site` ; run.php:241 `$forf = psc_forfait_code(); // 'FORF'` (seule occurrence de $forf dans le fichier).

**Correction proposée.** Supprimer les deux lignes.

<a id="cme-24"></a>

### CME-24 — test-stack.sh : l'aide affiche les lignes 2 à 20 d'un en-tête qui en fait 24

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/test-stack.sh:188`

**Constat.** L'usage est produit en imprimant une plage fixe de l'en-tête. L'en-tête a grandi : l'aide s'arrête au milieu d'une phrase. Le nombre 20 est couplé au commentaire sans que rien ne le dise.

**Preuve.** test-stack.sh:188 `sed -n '2,20p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'` ; la ligne 20 est « # idempotent — relancé sur une stack déjà installée, il ne fait que » et la phrase continue jusqu'à la ligne 24.

**Correction proposée.** Imprimer jusqu'à la première ligne qui ne commence pas par « # » (awk 'NR>1 && /^#/ {print; next} NR>1 {exit}') au lieu d'une plage fixe.

<a id="cme-25"></a>

### CME-25 — verify-envois.php : numérotation des étapes incohérente (5 bis, 7, 6, 7)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-envois.php:190`, `bin/verify-envois.php:203`, `bin/verify-envois.php:231`, `bin/verify-envois.php:238`

**Constat.** L'étape ajoutée pour l'exemplaire de la mairie a pris le numéro 7 avant le 6, et le 7 existe deux fois : un échec signalé « à l'étape 7 » est ambigu.

**Preuve.** verify-envois.php:190 « // 5 bis. Famille désinscrite… » ; :203 « // 7. Exemplaire de la mairie : un seul par envoi » ; :231 « // 6. Double soumission : un seul mail. » ; :238 « // 7. Renvoi volontaire ».

**Correction proposée.** Retirer les numéros (le libellé suffit), ou renuméroter d'un trait.

<a id="cme-26"></a>

### CME-26 — verify-migrations.php : la liste « Ce que le scénario verrouille » oublie 4.20.0

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-migrations.php:16`, `bin/verify-migrations.php:187`

**Constat.** L'en-tête énumère les montées contrôlées (4.16.0, 4.17.0, 4.18.0, 4.22.0) mais pas la conversion du texte libre d'allergie en signalement, pourtant vérifiée par trois assertions : c'est la migration la plus sensible côté données personnelles.

**Preuve.** verify-migrations.php:19-26 liste « 4.16.0 […] 4.17.0 […] 4.18.0 […] 4.22.0 » ; :187-188 « // 4.20.0 : texte libre des allergies supprimé, converti en signalement (RGPD-10). » `$assert('4.20.0 : colonne children.food_allergies supprimée', …)`.

**Correction proposée.** Ajouter la ligne 4.20.0 à l'en-tête, ou remplacer l'énumération par « une assertion par montée, cf. les libellés ».

<a id="cme-27"></a>

### CME-27 — 45 annotations « phpcs:ignore » dans bin/ pour un outil absent de l'outillage

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-document-writes.php`, `bin/verify-migration-resume.php`, `bin/verify-document-validation.php`, `bin/verify-invoice-retention.php`, `bin/verify-invoice-deletion.php`, `bin/verify-envois.php`, `bin/verify-performance.php`, `bin/seed-journey.php`

**Constat.** Les annotations d'outillage sont à conserver quand l'outil tourne. Ici PHP_CodeSniffer n'est ni dans composer.json (PHPStan seul), ni configuré (aucun phpcs.xml), ni appelé en CI : ces 45 annotations (13 dans verify-document-writes, 5 dans verify-migration-resume et verify-document-validation, 4 dans verify-invoice-retention, etc.) ne suppriment rien.

**Preuve.** `grep -rc "phpcs:" bin` : 45 au total ; `ls phpcs.xml phpcs.xml.dist .phpcs.xml` : aucun fichier ; aucune occurrence de phpcs, squizlabs ou wpcs dans composer.json ni dans .github/workflows/\*.yml.

**Correction proposée.** Soit brancher PHPCS/WPCS (décision à prendre avec les 81 annotations de includes/ et templates/, hors périmètre), soit retirer celles de bin/.

<a id="cme-28"></a>

### CME-28 — Blocs de commentaire recopiés mot pour mot d'un fichier à l'autre

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/parent-connu.spec.ts:26`, `tests/pickup-persons.spec.ts:32`, `tests/school-year-promotion.spec.ts:33`, `bin/seed-journey.php:471`, `tests/conversations.spec.ts:199`, `tests/conversations.spec.ts:290`, `.github/workflows/lint.yml:117`, `.github/workflows/e2e.yml:278`

**Constat.** Le docblock de appPage() (sept lignes d'historique sur l'ancien ?page_id= codé en dur) est identique dans trois specs et redit dans la seed ; l'explication de waitForURL est dupliquée dans conversations.spec ; le récit de l'incident du 27/10/2026 sur le cache Playwright est copié dans deux workflows. Chaque copie dérivera séparément.

**Preuve.** parent-connu.spec.ts:29 = pickup-persons.spec.ts:35 = school-year-promotion.spec.ts:36 « connexion. Un ?page_id= codé en dur ne valait que pour l'installation de » ; lint.yml:117-119 = e2e.yml:278-280 « le 27/10/2026, quatre exécutions ont été annulées au délai du job ».

**Correction proposée.** Porter l'explication une seule fois sur readFormPageUrl() (playwright/seed-result) et supprimer les trois docblocks ; garder l'incident dans e2e.yml et y renvoyer depuis lint.yml en une ligne ; factoriser l'attente de conversations.spec dans un helper commenté une fois.

<a id="cme-29"></a>

### CME-29 — Mentions d'historique « Origine : audit du 14/10/2026, lot N (scindé par domaine) » dans douze en-têtes

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-rgpd.php:8`, `bin/verify-sessions-demandes.php:9`, `bin/verify-performance.php:11`, `bin/verify-notifications.php:8`, `bin/verify-school-calendar.php:9`, `tests/iban-habilitation.spec.ts:11`, `tests/ecrans-mairie.spec.ts:11`, `tests/assurances-a11y.spec.ts:6`, `tests/sessions-demandes.spec.ts:11`, `tests/messages-echanges-securite.spec.ts:14`, `tests/integration/data-protection-contracts.php:11`, `tests/integration/data-protection-probe.php:10`

**Constat.** Ces lignes racontent d'où vient le fichier et comment il a été découpé : c'est de l'historique, que git et docs/audits/ portent déjà, pas une contrainte du code.

**Preuve.** verify-performance.php:11 « Origine : audit du 14/10/2026, lot 3 (script scindé par domaine avec » ; messages-echanges-securite.spec.ts:14 « Origine : audit du 14/10/2026, lot 2 (spec scindée par domaine). »

**Correction proposée.** Supprimer les douze lignes ; ne garder que le renvoi à l'archive d'audit là où des identifiants SEC-\*/RGPD-\* sont utilisés.

<a id="cme-30"></a>

### CME-30 — Coquilles qui changent ou brouillent le sens de trois commentaires

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-journey.php:311`, `tests/request-approval.spec.ts:15`, `tests/planning-2.spec.ts:93`

**Constat.** « vacations » pour « vacances » dans un commentaire sur le calendrier ; une phrase incompréhensible dans l'en-tête de request-approval ; « seilles » pour « seules ».

**Preuve.** seed-journey.php:311 « Les vacations restent celles du calendrier importé. » ; request-approval.spec.ts:15 « Chaque vérification coute la base (wp-cli) au rendu » ; planning-2.spec.ts:93 « Exceptions sur les jours NON verrouillés du mois — les seilles que les clics peuvent modifier. »

**Correction proposée.** Corriger : « vacances », « Chaque vérification confronte la base (wp-cli) au rendu », « les seules ».

<a id="cme-31"></a>

### CME-31 — bin/seed-docs-screenshots.php : la moitié des commentaires sont des bannières de section

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-docs-screenshots.php:71`, `bin/seed-docs-screenshots.php:100`, `bin/seed-docs-screenshots.php:123`, `bin/seed-docs-screenshots.php:166`, `bin/seed-docs-screenshots.php:192`, `bin/seed-docs-screenshots.php:301`

**Constat.** Environ 13 bannières (cadres de tirets autour d'un titre), soit 43 des 89 lignes de commentaire du fichier (48 %). Elles nomment la section qui suit sans rien expliquer.

**Preuve.** Lignes 71-73, 100-102, 123-125, 166-170, 178-183, 192-194, 206-208, 222-224, 255-257, 270-272, 301-303, 314-316, 321-323 : `/\* ---------------------------------------------------------------- \*/` autour d'un intitulé.

**Correction proposée.** Supprimer les cadres ; si le découpage aide, extraire chaque section dans une closure nommée.

<a id="cme-32"></a>

### CME-32 — tests/unit/run.php : bannières, paraphrases et mentions d'historique (≈ 25 % des commentaires)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/unit/run.php:103`, `tests/unit/run.php:140`, `tests/unit/run.php:517`, `tests/unit/run.php:82`, `tests/unit/run.php:557`, `tests/unit/run.php:258`

**Constat.** Environ 19 blocs sur 54 (≈ 40 lignes sur 161) : dix bannières de section (103-105, 140-142, 182-184, 232-234, 517-519, 533-535, 554-556, 574-576, 581-583, 621), six paraphrases de l'assertion suivante (82, 85, 557, 562, 567, 571) et trois mentions d'historique (258-259, 265, 470).

**Preuve.** run.php:103-105 et 517-519 : `/\* ---------------------------------------------------------------- \*/` autour d'un titre ; le libellé de chaque assertion redit déjà ce que disent les commentaires des lignes 557 à 571.

**Correction proposée.** Supprimer bannières et paraphrases ; déplacer l'historique dans les messages de commit.

<a id="cme-33"></a>

### CME-33 — bin/seed-journey.php : bannières, paraphrases et historique (≈ 23 % des commentaires)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-journey.php:160`, `bin/seed-journey.php:207`, `bin/seed-journey.php:343`, `bin/seed-journey.php:233`, `bin/seed-journey.php:377`, `bin/seed-journey.php:471`

**Constat.** Fichier le plus commenté du périmètre (162 lignes sur 481). Environ 17 blocs sur 33 sont superflus (≈ 35 à 40 lignes) : au moins huit bannières (160-162, 175-177, 207-209, 259-261, 297-299, 343-345, 393-395, 427-429), cinq paraphrases (233, 377, 407, 413, 418) et quatre récits d'historique (179-186, 309-311, 347-349, 471-476).

**Preuve.** seed-journey.php:309-310 « plus de trimestre ni de calendrier stocké » ; :473 « visaient auparavant un ?page_id= codé en dur, qui ne valait que » : ce sont des récits de ce que le code faisait avant.

**Correction proposée.** Supprimer bannières et paraphrases ; ne garder des blocs d'historique que la contrainte actuelle (une phrase chacun).

<a id="cme-34"></a>

### CME-34 — tests/parent-connu.spec.ts : bannières de scène redondantes avec l'identifiant passé à playScene()

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/parent-connu.spec.ts:153`, `tests/parent-connu.spec.ts:218`, `tests/parent-connu.spec.ts:298`, `tests/parent-connu.spec.ts:386`, `tests/parent-connu.spec.ts:255`, `tests/parent-connu.spec.ts:276`

**Constat.** Environ 17 blocs sur 39 (≈ 28 lignes sur 125, 22 %) : quatorze bannières (52, 153, 160, 179, 218, 254, 275, 298, 326, 349, 386, 401, 432, 439) qui répètent l'identifiant de scène donné à la ligne suivante, plus trois mentions d'historique (26-32, 255-258, 276-278 : « Depuis la refonte en portail », « Depuis la v5 »).

**Preuve.** parent-connu.spec.ts:218-220 « /\* ---------------- 05-ouverture-lien-de-connexion ---------------- \*/ » puis `await playScene(` `'05-ouverture-lien-connexion',` ; :386-388 idem pour « 10-valider-planning ».

**Correction proposée.** Supprimer les bannières (l'identifiant de scène suffit) et réduire les « Depuis… » à l'état actuel.

<a id="cme-35"></a>

### CME-35 — tests/planning-2.spec.ts : étiquettes « Rendu : / Base : » qui redisent l'assertion suivante

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/planning-2.spec.ts:287`, `tests/planning-2.spec.ts:293`, `tests/planning-2.spec.ts:324`, `tests/planning-2.spec.ts:361`, `tests/planning-2.spec.ts:413`, `tests/planning-2.spec.ts:519`

**Constat.** Environ 17 blocs sur 42 (≈ 20 lignes sur 81, 25 %) décrivent ce que la ligne suivante fait ou vérifie. La règle « le rendu peut mentir, pas la base » est déjà posée une fois dans l'en-tête.

**Preuve.** planning-2.spec.ts:293-294 « // …et la base porte la ligne. » `expect(patternRows(data.alice_id)).toBe('5');` ; :324-325 « // Base : l'exception de retrait existe, value = 0. » `expect(exceptionRows(data.alice_id, data.pattern_date)).toBe('1');`.

**Correction proposée.** Supprimer ces étiquettes ; garder les commentaires qui portent un invariant ou un piège (215-219, 402-403, 445-446).

<a id="cme-36"></a>

### CME-36 — bin/verify-sessions-demandes.php : 17 bannières de section sur 37 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-sessions-demandes.php:298`, `bin/verify-sessions-demandes.php:333`, `bin/verify-sessions-demandes.php:374`, `bin/verify-sessions-demandes.php:420`, `bin/verify-sessions-demandes.php:505`, `bin/verify-sessions-demandes.php:648`

**Constat.** 17 bannières `/\* ---------- REF : titre ---------- \*/` (46 % des blocs, 17 lignes sur 96). Elles ne portent que l'identifiant d'audit et un titre.

**Preuve.** verify-sessions-demandes.php:298 « /\* ---------- SEC-01 : demandes d'inscription ---------- \*/ » ; :374 « /\* ---------- RGPD-01/L1 : demandes en attente purgées à 180 jours ---------- \*/ ».

**Correction proposée.** Porter l'identifiant dans le libellé des assertions (comme le fait déjà verify-school-calendar avec « PERF-01 : … ») et supprimer les bannières.

<a id="cme-37"></a>

### CME-37 — bin/verify-rgpd.php : 11 bannières de section sur 25 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-rgpd.php:107`, `bin/verify-rgpd.php:185`, `bin/verify-rgpd.php:221`, `bin/verify-rgpd.php:251`, `bin/verify-rgpd.php:293`, `bin/verify-rgpd.php:436`

**Constat.** 11 bannières `/\* ---------------- REF : titre ---------------- \*/` (44 % des blocs, 11 lignes sur 72), même forme que dans verify-sessions-demandes.

**Preuve.** verify-rgpd.php:107 « /\* ---------------- RGPD-04 : oubli d'un enfant, d'une famille ---------------- \*/ » ; :221 « /\* ---------------- RGPD-02 : pièces jointes des échanges ---------------- \*/ ».

**Correction proposée.** Même traitement : identifiant dans le libellé des assertions, bannières supprimées.

<a id="cme-38"></a>

### CME-38 — tests/pickup-persons.spec.ts : 14 bannières d'étape sur 26 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/pickup-persons.spec.ts:157`, `tests/pickup-persons.spec.ts:179`, `tests/pickup-persons.spec.ts:190`, `tests/pickup-persons.spec.ts:193`, `tests/pickup-persons.spec.ts:204`, `tests/pickup-persons.spec.ts:214`

**Constat.** 14 bannières `/\* ---------------- étape ---------------- \*/` (54 % des blocs, 14 lignes sur 68) qui nomment l'étape que le code suivant rend évidente.

**Preuve.** pickup-persons.spec.ts:193-195 « /\* ---------------- Règlement + envoi ---------------- \*/ » puis `…input[name="reglement_accepted"]').check();` et `…getByTestId('wizard-submit').click();` ; :214 « /\* ---------------- Vérification base ---------------- \*/ ».

**Correction proposée.** Remplacer par des test.step('…') si le découpage doit apparaître au rapport, sinon supprimer.

<a id="cme-39"></a>

### CME-39 — tests/supplier-order.spec.ts : bannières numérotées et explications redites

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/supplier-order.spec.ts:122`, `tests/supplier-order.spec.ts:129`, `tests/supplier-order.spec.ts:147`, `tests/supplier-order.spec.ts:132`, `tests/supplier-order.spec.ts:190`, `tests/supplier-order.spec.ts:205`

**Constat.** Environ 11 blocs sur 28 (≈ 16 lignes sur 72, 22 %) : neuf bannières numérotées (122, 129, 147, 172, 205, 226, 237, 255, 275) et deux redites : 132-133 répète mot pour mot l'en-tête (8-9), 190-194 dit deux fois que le total midi est la somme des trois régimes.

**Preuve.** supplier-order.spec.ts:8-9 et :132-133 « Les zéros s'affichent : un zéro est une information de commande, un tiret est une ambiguïté. » ; :190-194 « Total midi de chaque ligne = somme des trois régimes […] (Total midi = somme des trois régimes). »

**Correction proposée.** Supprimer bannières et redites ; la décision sur les zéros reste une seule fois, dans l'en-tête.

<a id="cme-40"></a>

### CME-40 — bin/verify-promotion-logic.php : cinq bannières encadrées (28 % des lignes de commentaire)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-promotion-logic.php:57`, `bin/verify-promotion-logic.php:82`, `bin/verify-promotion-logic.php:140`, `bin/verify-promotion-logic.php:177`, `bin/verify-promotion-logic.php:218`

**Constat.** Cinq bannières de trois ou quatre lignes (15 lignes sur 54, 5 blocs sur 12) ; l'une porte en plus le décompte faux « cinq enfants » signalé plus haut.

**Preuve.** verify-promotion-logic.php:57-59, 82-85, 140-142, 177-179, 218-220 : `/\* ---------------------------------------------------------------- \*/` autour d'un intitulé.

**Correction proposée.** Supprimer les cadres.

<a id="cme-41"></a>

### CME-41 — bin/seed-sidscm.php : cinq bannières encadrées (27 % des lignes de commentaire)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/seed-sidscm.php:53`, `bin/seed-sidscm.php:72`, `bin/seed-sidscm.php:97`, `bin/seed-sidscm.php:122`, `bin/seed-sidscm.php:160`

**Constat.** Cinq bannières de trois lignes (15 lignes sur 55, 5 blocs sur 9) qui nomment la section suivante.

**Preuve.** seed-sidscm.php:53-55, 72-74, 97-99, 122-124, 160-162 : `/\* ---------------------------------------------------------------- \*/` autour d'un intitulé.

**Correction proposée.** Supprimer les cadres.

<a id="cme-42"></a>

### CME-42 — tests/unit/audit-redaction.php : 12 bannières sur 18 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/unit/audit-redaction.php:10`, `tests/unit/audit-redaction.php:35`, `tests/unit/audit-redaction.php:47`, `tests/unit/audit-redaction.php:51`, `tests/unit/audit-redaction.php:63`, `tests/unit/audit-redaction.php:66`

**Constat.** 12 bannières `/\* ---- titre ---- \*/` (67 % des blocs, 12 lignes sur 22) qui servent de noms de cas de test.

**Preuve.** audit-redaction.php:10 « /\* ---- Objet famille complet : aucune chaîne interdite ne fuit ---- \*/ » ; :47 « /\* ---- Type d'objet inconnu : liste blanche fail-closed ---- \*/ ».

**Correction proposée.** Faire porter ce titre par le libellé de l'assertion du cas et supprimer la bannière.

<a id="cme-43"></a>

### CME-43 — tests/integration/data-protection-contracts.php : 9 bannières sur 10 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/integration/data-protection-contracts.php:42`, `tests/integration/data-protection-contracts.php:49`, `tests/integration/data-protection-contracts.php:55`, `tests/integration/data-protection-contracts.php:62`, `tests/integration/data-protection-contracts.php:77`, `tests/integration/data-protection-contracts.php:85`

**Constat.** Hors en-tête, tous les commentaires du fichier sont des bannières de rubrique (9 lignes sur 25, 36 %).

**Preuve.** data-protection-contracts.php:42 « /\* ---- Accès et habilitations ---- \*/ » ; :55 « /\* ---- Données sensibles ---- \*/ ».

**Correction proposée.** Supprimer, ou préfixer la clé des résultats par la rubrique.

<a id="cme-44"></a>

### CME-44 — bin/verify-menu-choix.php : 9 bannières numérotées sur 20 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-menu-choix.php:133`, `bin/verify-menu-choix.php:194`, `bin/verify-menu-choix.php:226`, `bin/verify-menu-choix.php:266`, `bin/verify-menu-choix.php:296`, `bin/verify-menu-choix.php:331`

**Constat.** 9 bannières `/\* ---------------- n. titre ---------------- \*/` (9 lignes sur 57, 16 %) alors que chaque assertion est déjà préfixée par sa rubrique.

**Preuve.** verify-menu-choix.php:226 « /\* ---------------- 3. Dépôt et choix ---------------- \*/ » suivi d'assertions libellées « dépôt : … » et « choix : … » (lignes 237-246).

**Correction proposée.** Supprimer les bannières ; le préfixe des assertions fait le découpage.

<a id="cme-45"></a>

### CME-45 — bin/verify-menu-notes.php : 8 bannières numérotées sur 15 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-menu-notes.php:88`, `bin/verify-menu-notes.php:129`, `bin/verify-menu-notes.php:145`, `bin/verify-menu-notes.php:167`, `bin/verify-menu-notes.php:185`, `bin/verify-menu-notes.php:195`

**Constat.** 8 bannières numérotées (8 lignes sur 52, 15 %), même forme que dans verify-menu-choix.

**Preuve.** verify-menu-notes.php:88 « /\* ---------------- 1. Lecture du document ---------------- \*/ » ; :145 « /\* ---------------- 3. Remplacements reconnus ---------------- \*/ ».

**Correction proposée.** Supprimer les bannières.

<a id="cme-46"></a>

### CME-46 — bin/verify-menu-affiche.php : 7 bannières numérotées sur 16 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-menu-affiche.php:66`, `bin/verify-menu-affiche.php:74`, `bin/verify-menu-affiche.php:94`, `bin/verify-menu-affiche.php:139`, `bin/verify-menu-affiche.php:151`, `bin/verify-menu-affiche.php:157`

**Constat.** 7 bannières numérotées (7 lignes sur 46, 15 %).

**Preuve.** verify-menu-affiche.php:66 « /\* ---------------- 1. Titre ---------------- \*/ » ; :94 « /\* ---------------- 3. Grille d'une semaine ---------------- \*/ ».

**Correction proposée.** Supprimer les bannières.

<a id="cme-47"></a>

### CME-47 — bin/verify-menu-types.php : 6 bannières numérotées sur 10 blocs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-menu-types.php:65`, `bin/verify-menu-types.php:75`, `bin/verify-menu-types.php:97`, `bin/verify-menu-types.php:124`, `bin/verify-menu-types.php:143`, `bin/verify-menu-types.php:151`

**Constat.** 6 bannières numérotées (6 lignes sur 33, 18 %).

**Preuve.** verify-menu-types.php:65 « /\* ---------------- 1. Schéma et référentiel ---------------- \*/ » ; :97 « /\* ---------------- 3. Enregistrement ---------------- \*/ ».

**Correction proposée.** Supprimer les bannières.

<a id="cme-48"></a>

### CME-48 — tests/menu-choix-fournisseur.spec.ts : 6 bannières d'étape

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/menu-choix-fournisseur.spec.ts:120`, `tests/menu-choix-fournisseur.spec.ts:138`, `tests/menu-choix-fournisseur.spec.ts:153`, `tests/menu-choix-fournisseur.spec.ts:190`, `tests/menu-choix-fournisseur.spec.ts:213`, `tests/menu-choix-fournisseur.spec.ts:241`

**Constat.** 6 bannières `/\* ---------------- n. étape ---------------- \*/` sur 27 blocs (6 lignes sur 47, 13 %).

**Preuve.** Lignes 120, 138, 153, 190, 213 et 241 : intitulé d'étape numéroté entre deux séries de tirets.

**Correction proposée.** Passer en test.step('…') ou supprimer.

<a id="cme-49"></a>

### CME-49 — tests/menu-notes-fournisseur.spec.ts : 5 bannières d'étape

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `tests/menu-notes-fournisseur.spec.ts:91`, `tests/menu-notes-fournisseur.spec.ts:109`, `tests/menu-notes-fournisseur.spec.ts:128`, `tests/menu-notes-fournisseur.spec.ts:151`, `tests/menu-notes-fournisseur.spec.ts:165`

**Constat.** 5 bannières numérotées sur 18 blocs (5 lignes sur 34, 15 %).

**Preuve.** menu-notes-fournisseur.spec.ts:91 « /\* ---------------- 1. Dépôt ---------------- \*/ » ; :128 « /\* ---------------- 3. Menu corrigé proposé ---------------- \*/ ».

**Correction proposée.** Passer en test.step('…') ou supprimer.
