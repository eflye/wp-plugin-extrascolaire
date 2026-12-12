# Audit du 11/12/2026 — Outillage, tests et dépôt

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre outillage globalement sain : les 39 scripts bin/verify-\* sont tous lancés par .github/workflows/e2e.yml (aucun orphelin dans un sens ou dans l'autre), aucune fixture ni capture d'écran n'est orpheline, aucun fichier non suivi non ignoré, aucun .only/.fixme, le paquet de release ne référence aucun chemin non livré et phpstan-baseline.neon (29 entrées, 37 constats) ne peut pas contenir d'entrée périmée puisque PHPStan échoue sur une entrée non appariée. Les défauts réels sont de la dette de banc de test : 14 scripts de test nouveaux jamais lancés (au-delà des 2 déjà connus), un scénario toujours ignoré en CI par un skip conditionnel, des utilitaires recopiés dans 26 à 35 specs avec des variantes divergentes, un profil Playwright « demo » qui rejoue 47 fichiers, et 60 fichiers TypeScript sans aucun contrôle statique. S'y ajoutent des écarts de documentation (AGENTS.md cite une constante et des commandes qui n'existent pas sur ce poste, feuille de route P3-02 périmée, journeys/parent-connu.md encore au modèle « trimestre »). Les archives locales (claude-export.zip, periscolaire-registration-4.12.0.zip, demo-perisco.mp4, rapport-audit-extrascolaire.html) sont toujours dans le dossier de travail mais ignorées par git : rien de nouveau par rapport à P2-13. Non couvert : je n'ai lancé ni tests, ni PHPStan, ni audits de dépendances ; les 48 specs et les 39 scripts verify ont été analysés par recherche ciblée et lecture partielle, pas ligne à ligne ; .design-sync/ (kit React du design system, 63 fichiers) n'a pas été audité ; PHPStan ne couvre que includes/ (templates/, fichier principal et uninstall.php hors analyse), constat de périmètre et non défaut.

## Constats retenus (13)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [OUT-01](#out-01) | moyenne | outillage | M | confirmé | Quatorze scripts de test ne sont lancés par aucun workflow ni aucune spec |
| [OUT-02](#out-02) | basse | outillage | S | confirmé | Le scénario des en-têtes de cache de l'écran intervenants est toujours ignoré en CI |
| [OUT-03](#out-03) | basse | redondance | L | confirmé | Utilitaires de test recopiés dans chaque spec, avec des variantes divergentes |
| [OUT-04](#out-04) | basse | outillage | S | non vérifié | Le profil Playwright « demo » rejoue 47 fichiers de scénarios au lieu du seul parcours vidéo |
| [OUT-05](#out-05) | basse | outillage | M | non vérifié | Aucun contrôle statique sur les 60 fichiers TypeScript du banc de test |
| [OUT-06](#out-06) | basse | incohérence | M | non vérifié | Contrôles axe : trois écrans mairie vérifiés en WCAG 2.0 seulement |
| [OUT-07](#out-07) | basse | outillage | S | non vérifié | Contrôle d'accessibilité de la documentation : 21 pages sur 50 hors liste, et jamais lancé en CI |
| [OUT-08](#out-08) | basse | redondance | M | non vérifié | Dépôt de WP-CLI dans le conteneur écrit cinq fois, dont deux sans vérification d'empreinte |
| [OUT-09](#out-09) | basse | incohérence | S | non vérifié | AGENTS.md et docs/developpement-local.md décrivent une constante et des commandes qui ne correspondent pas au dépôt |
| [OUT-10](#out-10) | basse | incohérence | S | non vérifié | bin/verify-database-backup.sh ne suit pas les conventions des autres scripts |
| [OUT-11](#out-11) | basse | outillage | S | non vérifié | Références mortes dans l'outillage : docs-plan/, docker-compose.test.yml, parcours décrit au modèle « trimestre » |
| [OUT-12](#out-12) | basse | outillage | S | non vérifié | Paquets de release : thème numéroté comme le plugin et sans contrôle de complétude, README de développement livré |
| [OUT-13](#out-13) | basse | incohérence | S | non vérifié | Feuille de route : le reste de P3-02 est déjà livré |

<a id="out-01"></a>

### OUT-01 — Quatorze scripts de test ne sont lancés par aucun workflow ni aucune spec

**Gravité** : moyenne · **Catégorie** : outillage · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Audit du 27/10/2026, point 3 (section 4) : ne cite que data-protection-probe.php et data-protection-contracts.php ; les 14 autres sont nouveaux.

**Emplacements** : `tests/integration/conversations-ownership.php:1`, `tests/integration/impersonation-admin-screens.php:2`, `tests/integration/impersonation-readonly-display.php:2`, `tests/integration/impersonation-registry.php:2`, `tests/integration/impersonation-retention.php:2`, `tests/integration/installer-move-tree.php:2`, `tests/integration/intervenants-capacites.php:1`, `tests/integration/menu-origin.php:2`, `tests/integration/privacy-rights.php:3`, `tests/integration/private-storage-receipt.php:3`, `tests/integration/sidscm-registry.php:2`, `tests/unit/privacy-contract.php:2`, `tests/unit/retention-policy.php:1`, `tests/unit/assurance-upload-browser.cjs:1`, `.github/workflows/lint.yml:54`, `.github/workflows/e2e.yml:255`, `package.json:17`, `docs/developpement-local.md:94`

**Constat.** Sur 19 sondes de tests/integration/, la CI n'en joue que 3 (invoice-snapshot, audit-registry, sidscm-pointage) et les specs 3 autres (capabilities-matrix, pain008-fixture, menu-label-rendering). Les 13 restantes ne sont appelées nulle part ; la feuille de route n'en cite que 2 (data-protection-probe et data-protection-contracts). Côté tests/unit/, lint.yml joue run.php, sepa-export.php et menu-labels.php, mais ni privacy-contract.php ni retention-policy.php (purs, sans WordPress), et « npm run test:banking » ne lance que banking-browser.cjs, pas assurance-upload-browser.cjs. Ces scripts couvrent des invariants sensibles (propriété des conversations, confinement du répertoire privé, droits RGPD, registre de consultation mairie, masquage d'IBAN) qui ne sont donc régressifs que par discipline manuelle. Vérification statique : tous les symboles qu'ils appellent existent encore, ils sont donc vraisemblablement jouables tels quels. docs/developpement-local.md ne documente que run.php.

**Preuve.** lint.yml:54-56 : « php tests/unit/run.php / php tests/unit/sepa-export.php / php tests/unit/menu-labels.php ». e2e.yml:255-259 : seuls trois « wp eval-file …/tests/integration/ ». package.json:17 : « "test:banking": "node tests/unit/banking-browser.cjs" ». grep sur tout le dépôt (ts, php, yml, json, sh, cjs, mjs) de « integration/ », « tests/unit/ » et « eval-file » : aucune autre référence exécutable ; par exemple « sidscm-registry » et « assurance-upload-browser » n'apparaissent dans aucun autre fichier.

**Correction proposée.** Ajouter les 11 sondes d'intégration à l'étape « Vérifications PHP autonomes » d'e2e.yml (ou les renommer en bin/verify-\*.php), ajouter privacy-contract.php et retention-policy.php à l'étape « Tests unitaires des helpers purs » de lint.yml, et chaîner assurance-upload-browser.cjs dans le script test:banking. Supprimer celles qui font double emploi avec un bin/verify-\* existant.

**Contre-vérification (confirmé).** Le décompte est exact : tests/integration/ contient 19 fichiers, .github/workflows/e2e.yml:255-259 n'en lance que trois (invoice-snapshot, audit-registry, sidscm-pointage), et les specs trois autres (tests/capabilities.spec.ts:119, tests/pain008.spec.ts:7, tests/menu-labels.spec.ts:9). Un grep sur tout le dépôt ne trouve aucun appelant exécutable pour les 11 autres sondes, ni pour tests/unit/privacy-contract.php, retention-policy.php et assurance-upload-browser.cjs (lint.yml:54-56, package.json:17, tests/unit/run.php ne les inclut pas) ; bin/test-stack.sh:156-159 ne sait jouer que bin/verify-\*.php. La feuille de route ne suit que deux sondes (docs/feuille-de-route.md:90, data-protection-probe et data-protection-contracts, statut « partiel ») et aucune décision n'en fait un choix assumé. J'ai joué les deux scripts unitaires purs dans le conteneur de test : ils passent tous les deux ; les sondes d'intégration n'ont pas été jouées (elles écrivent en base), leur état réel reste donc à constater. La correction est incomplète : tests/unit/retention-policy.php:20-32 signale ses échecs par exit("message"), qui sort en code 0, donc l'ajouter tel quel à lint.yml ne ferait jamais échouer l'étape ; et plusieurs sondes écrivent sans transaction (conversations-ownership.php:5-9, sidscm-registry.php:16-24), à valider sur la stack de test avant branchement.

<a id="out-02"></a>

### OUT-02 — Le scénario des en-têtes de cache de l'écran intervenants est toujours ignoré en CI

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : outillage · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `tests/sessions-demandes.spec.ts:165`, `tests/sessions-demandes.spec.ts:168`, `bin/seed-sidscm.php:83`, `tests/theme-clair.spec.ts:141`, `.github/workflows/e2e.yml:166`

**Constat.** Le test « PRA-09/L1 et PRA-12/L1 : écran intervenants… servi en no-store/private » se saute lui-même quand aucune page [periscolaire_sidscm] n'est publiée. Or cette page n'est créée que par bin/seed-sidscm.php (appelé par tests/sidscm.spec.ts) et par tests/theme-clair.spec.ts, deux fichiers joués APRÈS sessions-demandes.spec.ts dans l'ordre alphabétique de Playwright (43e, 44e et 48e sur 48). La CI part d'une instance neuve par lot et n'y crée que la page [periscolaire_form] : le test est donc ignoré à chaque exécution, et l'en-tête Cache-Control de l'écran des intervenants (données d'enfants) n'est vérifié nulle part ailleurs (les autres contrôles no-store portent sur le portail, l'export pain.008 et une demande). C'est le seul test.skip du dépôt.

**Preuve.** tests/sessions-demandes.spec.ts:168 : « test.skip(url === '', 'aucune page [periscolaire_sidscm] publiée'); ». e2e.yml:166-171 : seule page créée, « --post_content='[periscolaire_form]' ». grep « periscolaire_sidscm » sur bin, tests, playwright, scripts, .github : uniquement bin/seed-sidscm.php, tests/theme-clair.spec.ts et tests/sessions-demandes.spec.ts.

**Correction proposée.** Créer la page dans le test lui-même (même appel que theme-clair.spec.ts:141) ou appeler bin/seed-sidscm.php en beforeAll, puis remplacer le skip par une assertion : un prérequis absent doit faire échouer, pas ignorer.

**Contre-vérification (confirmé).** Le saut existe tel que décrit (tests/sessions-demandes.spec.ts:168) et c'est le seul test.skip du dépôt. La page [periscolaire_sidscm] n'est créée que par bin/seed-sidscm.php:83-88 (appelé uniquement par tests/sidscm.spec.ts) et tests/theme-clair.spec.ts:141, deux fichiers joués après sessions-demandes (43e, 44e et 48e sur 48, exécution séquentielle : playwright.config.ts workers 1) ; la CI ne crée que la page [periscolaire_form] (e2e.yml:166-171). Le journal de la dernière exécution E2E sur main (01/12/2026, lot 4/4) le prouve : le test PRA-09/L1 y figure ignoré, avec « 1 skipped, 44 passed ». Gravité abaissée : l'accrochage du hook reste vérifié avant le saut (sessions-demandes.spec.ts:166), le test se joue en local dès que la stack de test persistante a déjà la page, et seul l'en-tête HTTP réel échappe à la CI (les autres contrôles no-store visent le portail, tests/ecrans-mairie.spec.ts:33, pain008.spec.ts:43 et request-approval.spec.ts:357). Pour la correction, préférer l'appel de bin/seed-sidscm.php en beforeAll : il retrouve la page par son slug (seed-sidscm.php:79-82), donc une page créée à la main par le test risquerait d'être doublée lors du passage de sidscm.spec.ts.

<a id="out-03"></a>

### OUT-03 — Utilitaires de test recopiés dans chaque spec, avec des variantes divergentes

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : redondance · **Effort** : L · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Feuille de route section 4, piste « tests/assurance-review.spec.ts : la connexion admin a dépassé 30 s » : symptôme isolé ; la duplication elle-même n'y figure pas.

**Emplacements** : `tests/a11y-parcours.spec.ts:24`, `tests/audit.spec.ts:34`, `tests/audit.spec.ts:84`, `tests/audit.spec.ts:100`, `tests/invoices.spec.ts:28`, `tests/invoices.spec.ts:40`, `tests/pickup-persons.spec.ts:102`, `tests/menu-affiche.spec.ts:55`, `tests/assurance-review.spec.ts:6`, `tests/pain008.spec.ts:6`, `tests/contrats-canaux.spec.ts:26`, `tests/family-isolation.spec.ts:50`, `tests/messages-echanges-securite.spec.ts:101`, `playwright/global-setup.ts:104`, `helpers/mailpit.ts:21`, `scripts/screenshots/capture.spec.ts:33`

**Constat.** helpers/ ne mutualise que l'environnement et la lecture de Mailpit. Tout le reste est copié : la connexion à wp-login.php est réécrite dans 35 fichiers (16 « loginAsAdmin », 11 « login », 4 « loginAs »…), l'enveloppe WP-CLI « execFileSync(ENGINE, ['exec', CONTAINER, 'php', …wp-cli.phar…]) » dans 26 fichiers sous cinq noms (wp, php, wpEval, wpCliEval, wpCli), la connexion famille par lien magique lu dans Mailpit dans 12 fichiers, l'extraction de la ligne JSON d'un seed dans 11 fichiers. Les copies ont divergé : (1) quatre conditions d'attente après connexion (waitForURL('\*\*/wp-admin/\*\*') à 15 s, la même à 30 s dans invoices et request-approval, toBeVisible('#wpadminbar'), « n'est plus wp-login.php »), alors que la feuille de route note déjà un dépassement de délai sur cette étape ; (2) trois traitements de la sortie (brute, trim, trim + dernière ligne) ; (3) toutes les specs exécutent WP-CLI en root (« --allow-root », sans « -u www-data »), y compris bin/seed-planning-2.php (12 specs) et des écritures directes dans le répertoire privé, alors que playwright/global-setup.ts, bin/test-stack.sh et e2e.yml imposent www-data et expliquent qu'un dossier créé par root fait échouer en silence les dépôts ultérieurs ; (4) deux specs relisent Mailpit à la main au lieu de findLatestMessage.

**Preuve.** tests/invoices.spec.ts:45 : « await page.waitForURL('\*\*/wp-admin/\*\*', { timeout: 30_000 }); » contre tests/audit.spec.ts:89 : « await page.waitForURL('\*\*/wp-admin/\*\*'); » et tests/pickup-persons.spec.ts:107 : « await expect(page.locator('#wpadminbar')).toBeVisible(); ». playwright/global-setup.ts:104-113 : « exécuté en root, il crée un dossier privé appartenant à root, et les dépôts ultérieurs des familles échouent en silence » contre tests/messages-echanges-securite.spec.ts:101 (exécuté en root) : « wp_mkdir_p(dirname(psc_private_path($rel))); file_put_contents(… ». tests/menu-choix-fournisseur.spec.ts:228 : « fetch(`${MAILPIT_API}/search?… ».

**Correction proposée.** Créer helpers/wp-cli.ts (wp(), wpEval(), runSeed() sous www-data, extraction de la ligne JSON) et helpers/login.ts (loginAsAdmin, loginAsWordPressUser, loginAsFamily), puis remplacer les copies fichier par fichier. Retenir une seule condition d'attente après connexion.

**Contre-vérification (confirmé).** La duplication est réelle et aucune décision de la feuille de route ne la couvre : helpers/ n'exporte que env.ts et findLatestMessage (helpers/mailpit.ts:21), plus readFormPageUrl/readSeedResult dans playwright/seed-result.ts, que le constat omet. wp-login.php est bien réécrit dans 35 fichiers, avec quatre conditions d'attente (24 waitForURL wp-admin par défaut, 4 à 30 s dont tests/invoices.spec.ts:45, 11 « n'est plus wp-login.php », 3 sur #wpadminbar dont tests/pickup-persons.spec.ts:107). Deux chiffres sont sous-estimés : l'enveloppe WP-CLI figure dans 45 specs sur 48 (pas 26), toutes en « --allow-root » sans « -u www-data », et trois specs relisent Mailpit à la main (tests/conversations.spec.ts:80, menu-emails.spec.ts:153, menu-choix-fournisseur.spec.ts:228), pas deux. Le point root est exact : playwright/global-setup.ts:104-113 impose www-data et en explique la raison, alors que messages-echanges-securite.spec.ts:101, family-isolation.spec.ts:48-50 et envois.spec.ts:87 créent des dossiers du répertoire privé en root. Gravité abaissée car c'est une dette d'outillage sans défaut observé (la CI est verte) ; la correction est bonne, mais le passage à www-data demande aussi WP_CLI_CACHE_DIR=/tmp/wp-cli-cache comme dans e2e.yml:204 et une remise à zéro de la stack locale, où subsistent des dossiers déjà créés par root.

<a id="out-04"></a>

### OUT-04 — Le profil Playwright « demo » rejoue 47 fichiers de scénarios au lieu du seul parcours vidéo

**Gravité** : basse · **Catégorie** : outillage · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `playwright.config.ts:64`, `package.json:15`, `playwright/global-setup.ts:178`, `tests/planning-overflow.spec.ts:29`, `docs/developpement-local.md:91`

**Constat.** Le projet « demo » (vidéo, slowMo 250 ms, délais triplés) n'exclut que supplier-order.spec.ts, exclusion écrite quand la suite comptait deux fichiers. Elle en compte 48 : « npm run demo:e2e » enregistre donc 47 fichiers au ralenti au lieu du seul parcours parent-connu. De plus global-setup ne peuple que le profil demandé : planning-overflow.spec.ts, qui lit le résultat du profil « test », échoue ou lit un fichier périmé. docs/developpement-local.md présente « npx playwright test » nu comme jouant « projets test et demo » : dans ce cas seul « test » est peuplé, et parent-connu en profil demo ne trouve pas seed.demo.json.

**Preuve.** playwright.config.ts:60-64 : « sans cette exclusion, le profil demo l'exécute aussi et produit des .webm parasites en plus de parent-connu.spec.ts » puis « testIgnore: /supplier-order\.spec\.ts$/ ». playwright/global-setup.ts:178 : « return profiles.size > 0 ? [...profiles] : ['test']; ». tests/planning-overflow.spec.ts:29 : « const seed = readSeedResult('test'); ».

**Correction proposée.** Remplacer testIgnore par « testMatch: /parent-connu\.spec\.ts$/ » dans le projet demo, et corriger la ligne du tableau de docs/developpement-local.md.

<a id="out-05"></a>

### OUT-05 — Aucun contrôle statique sur les 60 fichiers TypeScript du banc de test

**Gravité** : basse · **Catégorie** : outillage · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `eslint.config.js:22`, `package.json:21`, `tests/parent-connu.spec.ts:24`, `tests/supplier-order.spec.ts:44`, `tests/supplier-order.spec.ts:89`

**Constat.** eslint.config.js limite le lint à assets/js en affirmant que les specs « ont leurs propres garanties de type via TypeScript ». Or le dépôt n'a ni tsconfig.json, ni dépendance typescript, ni étape tsc dans les workflows : Playwright retire les types sans les vérifier. Les 9 560 lignes de tests/ plus helpers/, playwright/ et scripts/ ne passent donc ni par un vérificateur de types ni par ESLint. Conséquence visible : du code mort y subsiste sans alerte.

**Preuve.** eslint.config.js:20-22 : « Ne concerne que assets/js — les specs Playwright de tests/ ont leurs propres garanties de type via TypeScript. » ; « ls tsconfig\*.json » : aucun fichier ; package.json devDependencies : @axe-core/playwright, @eslint/js, @playwright/test, eslint. Code mort : tests/parent-connu.spec.ts:24 « import { APP_BASE } from '../helpers/env'; » (seule occurrence du fichier), tests/supplier-order.spec.ts:44 « const PARENT_EMAIL = 'fournisseur.e2e@example.test'; » et :89 « function wpCliEval(php: string): string { » (jamais lus ni appelés).

**Correction proposée.** Ajouter typescript et un tsconfig.json minimal (noEmit, strict), une étape « npx tsc --noEmit » dans le job eslint de lint.yml, et retirer les trois symboles morts. Corriger le commentaire d'eslint.config.js.

<a id="out-06"></a>

### OUT-06 — Contrôles axe : trois écrans mairie vérifiés en WCAG 2.0 seulement

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `tests/ecrans-mairie.spec.ts:100`, `tests/menu-choix-fournisseur.spec.ts:80`, `tests/menu-notes-fournisseur.spec.ts:65`, `tests/a11y-parcours.spec.ts:22`, `documentation/accessibilite.md:11`

**Constat.** Le jeu de règles axe est redéfini dans chaque spec (26 fichiers). 24 contrôles visent WCAG 2.0 et 2.1 A/AA, mais trois écrans du backoffice (écrans mairie, choix des menus du fournisseur, notes du fournisseur) ne demandent que 'wcag2a' et 'wcag2aa' : les critères ajoutés par WCAG 2.1 (reflow, espacement du texte, contraste des éléments d'interface…) n'y sont pas contrôlés, alors qu'AGENTS.md §5 exige le RGAA 4.1 sur chaque écran et que la documentation publiée annonce un contrôle « WCAG 2.1 niveaux A et AA ».

**Preuve.** tests/menu-notes-fournisseur.spec.ts:65 : « new AxeBuilder({ page }).include('#wpbody-content .wrap').withTags(['wcag2a', 'wcag2aa']).analyze(); » contre tests/a11y-parcours.spec.ts:22 : « const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']; ».

**Correction proposée.** Exporter une fonction unique helpers/axe.ts (balises 2.0 + 2.1, exclusion de #wpadminbar, format du message d'échec) et l'utiliser partout ; aligner les trois écrans, corriger les éventuelles violations révélées.

<a id="out-07"></a>

### OUT-07 — Contrôle d'accessibilité de la documentation : 21 pages sur 50 hors liste, et jamais lancé en CI

**Gravité** : basse · **Catégorie** : outillage · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `scripts/docs-a11y/check.mjs:8`, `package.json:8`, `.github/workflows/docs.yml:48`

**Constat.** scripts/docs-a11y/check.mjs parcourt une liste de 29 pages écrite en dur. La documentation publiée en compte 50 : tout le guide des familles (12 pages : familles/, connexion, planning, profil-paiement…), l'accueil du guide mairie, quatre pages de gestion quotidienne (choix-menus-fournisseur, commande-fournisseur, ecran-intervenants, notes-changement-fournisseur), trois pages d'installation (acces-agents, fiche-recette-p1, versions-dependances) et la page accessibilite elle-même ne sont pas contrôlées. Le script n'est appelé que par « npm run docs:a11y », absent de docs.yml qui ne fait que « mkdocs build --strict ».

**Preuve.** check.mjs:8-20 : « const pages = [ '', 'demarrage-rapide', 'configuration/annee-scolaire', … 'glossaire', 'contribuer', ]; ». Comparaison avec « git ls-files documentation » : 21 pages absentes de la liste. docs.yml:48 : « run: mkdocs build --strict » (aucun appel à check.mjs).

**Correction proposée.** Dériver la liste des pages du dossier site/ construit (ou du sitemap généré) au lieu de la tenir à la main, et ajouter l'étape au job build de docs.yml.

<a id="out-08"></a>

### OUT-08 — Dépôt de WP-CLI dans le conteneur écrit cinq fois, dont deux sans vérification d'empreinte

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Déjà à la feuille de route** : Feuille de route section 4, piste « faire appeler bin/test-stack.sh up par e2e.yml » : ne couvre que la duplication CI / poste, pas les deux globalSetup ni l'absence d'empreinte.

**Emplacements** : `playwright/global-setup.ts:55`, `playwright/global-setup.ts:68`, `scripts/screenshots/global-setup.ts:45`, `scripts/screenshots/global-setup.ts:58`, `bin/test-stack.sh:82`, `.github/workflows/e2e.yml:109`, `.github/workflows/release.yml:147`

**Constat.** scripts/screenshots/global-setup.ts recopie une soixantaine de lignes de playwright/global-setup.ts (sh, containerHasWpCli, downloadWpCli, ensureWpCli, extraction de la ligne JSON). Le téléchargement de wp-cli.phar existe en cinq exemplaires : les trois versions shell vérifient l'empreinte SHA-512 publiée avant d'exécuter l'outil (mesure P2-12), les deux versions TypeScript non. Sur un poste où .cache/wp-cli.phar n'existe pas encore et où les tests sont lancés sans passer par bin/test-stack.sh, le binaire est exécuté dans le conteneur sans contrôle.

**Preuve.** bin/test-stack.sh:89-90 : « curl -fsSL -o "$ROOT/.cache/wp-cli.phar.sha512" … shasum -a 512 -c - ». playwright/global-setup.ts:68-92 : downloadWpCli() écrit le fichier puis « file.on('finish', () => file.close(() => resolve())); » sans aucune comparaison d'empreinte ; même corps dans scripts/screenshots/global-setup.ts:58-82.

**Correction proposée.** Extraire helpers/wp-cli.ts (ensureWpCli avec vérification SHA-512, exécution sous www-data, lecture de la ligne JSON) et l'importer dans les deux globalSetup ; ou faire de bin/test-stack.sh le seul point de dépôt et faire échouer globalSetup si WP-CLI est absent du conteneur.

<a id="out-09"></a>

### OUT-09 — AGENTS.md et docs/developpement-local.md décrivent une constante et des commandes qui ne correspondent pas au dépôt

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `AGENTS.md:22`, `AGENTS.md:110`, `AGENTS.md:137`, `AGENTS.md:138`, `AGENTS.md:147`, `includes/class-psc-installer.php:73`, `docker-compose.yml:14`, `docs/developpement-local.md:34`, `docs/developpement-local.md:45`, `docs/developpement-local.md:76`, `README.md:152`, `docker-compose.prod.yml:60`

**Constat.** Cinq écarts vérifiés. (1) AGENTS.md §1 demande de déclarer une migration dans « Psc_Installer::MIGRATIONS » : la constante s'appelle STEPS, MIGRATIONS n'existe nulle part. (2) AGENTS.md §9 donne « composer phpstan » ; README et docs/developpement-local.md affirment que « PHP, Composer et WP-CLI s'exécutent dans le conteneur » : Composer n'est installé ni sur l'hôte ni dans l'image WordPress (vérifié dans le conteneur psc-test-wordpress-1) ; la commande réelle est celle du tableau de docs/developpement-local.md (php vendor/bin/phpstan). (3) AGENTS.md §9 annonce « podman compose up -d » pour une stack « WordPress, MySQL, Mailpit » : Mailpit est sous profil et la redirection des e-mails est désactivée par défaut, il faut la commande du README. (4) AGENTS.md §6 pose « données de test créées et nettoyées par les tests eux-mêmes » ; docs/developpement-local.md et bin/test-stack.sh disent l'inverse : la suite complète exige une base neuve. (5) docs/developpement-local.md liste deux mu-plugins « montés uniquement par docker-compose.yml » : il y en a trois (psc-offline-updates.php n'est documenté que dans les audits) et docker-compose.prod.yml les monte aussi.

**Preuve.** AGENTS.md:22 : « déclaré dans `Psc_Installer::MIGRATIONS` » contre includes/class-psc-installer.php:73 : « const STEPS = array( » (grep MIGRATIONS : seule occurrence dans AGENTS.md). « command -v composer » : absent sur l'hôte et dans le conteneur, alors que docs/developpement-local.md:34 dit « PHP, Composer et WP-CLI s'exécutent dans le conteneur ». docker-compose.yml:14 : « profiles: ["mailpit"] » et :39 : « MAILPIT_ENABLED: "${MAILPIT_ENABLED:-false}" ». docs/developpement-local.md:76 : « certains laissent des traces (passage d'année, factures du mois déjà générées) qui font échouer le passage suivant ».

**Correction proposée.** Corriger AGENTS.md (STEPS ; commande PHPStan via podman exec ; commande de démarrage avec le profil mailpit ; règle §6 reformulée ou nettoyage des deux scénarios fautifs) et compléter la liste des mu-plugins dans docs/developpement-local.md.

<a id="out-10"></a>

### OUT-10 — bin/verify-database-backup.sh ne suit pas les conventions des autres scripts

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `bin/verify-database-backup.sh:8`, `bin/verify-database-backup.sh:23`, `bin/test-stack.sh:28`, `bin/test-stack.sh:159`, `bin/make-pot.sh:24`, `helpers/env.ts:22`

**Constat.** Le moteur de conteneurs par défaut est « docker » dans ce script et « podman » dans tous les autres (bin/test-stack.sh, bin/make-pot.sh, helpers/env.ts), d'où le préfixe PSC_CONTAINER_ENGINE=podman imposé dans la documentation. Le script appelle « compose » sans nom de projet : sur le poste il vise donc la stack de travail, jamais la stack de test, et « npm run verify:local » ne peut pas le lancer puisqu'il ne sait jouer que bin/verify-&lt;nom>.php. C'est le seul contrôle de la CI qui ne peut pas être rejoué sur la stack de test jetable.

**Preuve.** bin/verify-database-backup.sh:8 : « engine="${PSC_CONTAINER_ENGINE:-docker}" » contre bin/test-stack.sh:28 : « ENGINE="${PSC_CONTAINER_ENGINE:-podman}" ». bin/verify-database-backup.sh:23 : « compose=("$engine" compose) ». bin/test-stack.sh:159 : « wp --require="$CONTAINER_PLUGIN_PATH/bin/verify-$name.php" "verify-$name" "$@" ».

**Correction proposée.** Aligner le défaut sur podman (la CI pose déjà PSC_CONTAINER_ENGINE=docker) et ajouter une sous-commande « bin/test-stack.sh backup » qui exporte COMPOSE_PROJECT_NAME avant d'appeler le script.

<a id="out-11"></a>

### OUT-11 — Références mortes dans l'outillage : docs-plan/, docker-compose.test.yml, parcours décrit au modèle « trimestre »

**Gravité** : basse · **Catégorie** : outillage · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `.github/workflows/release.yml:93`, `.github/workflows/docs.yml:1`, `.gitignore:49`, `playwright.screenshots.config.ts:5`, `bin/seed-docs-screenshots.php:4`, `helpers/env.ts:9`, `journeys/parent-connu.md:11`, `journeys/parent-connu.md:64`, `tests/.gitkeep:1`

**Constat.** (1) Le dossier docs-plan/ n'existe plus : il reste dans la liste d'exclusion du paquet de release et « docs-plan/PLAN.md » est cité comme référence dans quatre fichiers. (2) helpers/env.ts renvoie à « docker-compose.test.yml », qui n'existe pas : la stack de test réutilise docker-compose.yml sous un autre nom de projet. (3) journeys/parent-connu.md, que playwright.config.ts et tests/parent-connu.spec.ts présentent comme la source du parcours, décrit encore des fixtures « trimestre » et cite templates/frontend-login.php et templates/portal-cantine.php, deux gabarits supprimés ; le seed et la spec sont passés à l'année scolaire. (4) tests/.gitkeep subsiste dans un dossier de 87 fichiers.

**Preuve.** release.yml:93 : « …|docs|docs-plan|documentation|… » ; « ls docs-plan » : No such file or directory. helpers/env.ts:9 : « La stack de test locale (bin/test-stack.sh, docker-compose.test.yml) ». journeys/parent-connu.md:64-65 : « trimestre: / label: Trimestre de test » contre playwright/global-setup.ts:45 : « Clé de l'année scolaire du planning (v5 : plus de trimestre) » ; « ls templates/frontend-login.php templates/portal-cantine.php » : introuvables.

**Correction proposée.** Retirer docs-plan de EXCLUSIONS et des quatre renvois, corriger helpers/env.ts, mettre journeys/parent-connu.md à jour (année scolaire, gabarits actuels) ou le marquer comme archive, supprimer tests/.gitkeep.

<a id="out-12"></a>

### OUT-12 — Paquets de release : thème numéroté comme le plugin et sans contrôle de complétude, README de développement livré

**Gravité** : basse · **Catégorie** : outillage · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : Feuille de route section 4, piste « rejouer le contrôle de complétude du paquet dans lint.yml » : porte sur le moment du contrôle du plugin, pas sur le thème ni sur README.md.

**Emplacements** : `.github/workflows/release.yml:70`, `.github/workflows/release.yml:236`, `.github/workflows/release.yml:243`, `theme/Archive/style.css:7`, `theme/Archive/readme.txt:3`, `theme/Archive/readme.txt:10`, `theme/Archive/readme.txt:14`, `README.md:14`

**Constat.** (1) Le zip du thème est nommé d'après la version du plugin (montgeroult-familles-5.46.0.zip) alors que le thème porte sa propre version (1.2.0) : chaque release publie un « nouveau » zip de thème même inchangé, et rien ne relie le nom du fichier à la version réellement contenue. (2) La liste des fichiers du thème est tenue à la main et n'a pas de contrôle de complétude, contrairement au plugin : un nouveau gabarit de thème (template-part, 404.php…) serait absent du zip sans alerte ; à ce jour les 14 fichiers suivis sont bien tous copiés. (3) Le readme.txt livré dans le thème se contredit et contredit le paquet : dossier à copier « montgeroult-familles » alors que le zip contient « Archive », polices « Fraunces + Work Sans » ligne 10 puis « Public Sans » ligne 30 (seule police réellement embarquée), « Tested up to: 6.6 » contre 7.1 pour le plugin. (4) Le zip du plugin embarque README.md, document de dépôt dont les images et liens relatifs (docs/images/\*.png, docs/\*.md) pointent vers des fichiers absents de l'archive et qui contient la section « Développer et tester localement ».

**Preuve.** release.yml:243 : « zip -rq -X "../montgeroult-familles-${PLUGIN_VERSION}.zip" Archive » contre theme/Archive/style.css:7 : « Version: 1.2.0 ». theme/Archive/readme.txt:14 : « Copier le dossier `montgeroult-familles` dans `wp-content/themes/`. ». release.yml:70 : « cp periscolaire-registration.php index.php uninstall.php LICENSE readme.txt README.md build/periscolaire-registration/ » ; README.md:14 : « ![Planning annuel dans l’espace famille](docs/images/planning-famille.png) ».

**Correction proposée.** Nommer le zip du thème d'après la version lue dans style.css, appliquer au thème la même boucle « git ls-files theme/Archive » que pour le plugin, corriger le readme.txt du thème, et retirer README.md du cp (en l'ajoutant à EXCLUSIONS) puisque readme.txt est le fichier attendu par WordPress.

<a id="out-13"></a>

### OUT-13 — Feuille de route : le reste de P3-02 est déjà livré

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : P3-02 (section 3) : le point est listé comme partiel alors que son reste est livré.

**Emplacements** : `docs/feuille-de-route.md:79`, `documentation/gestion-quotidienne/ecran-intervenants.md:1`, `mkdocs.yml:83`

**Constat.** La feuille de route, datée du 30/11/2026 et présentée comme seule liste vivante, indique pour P3-02 qu'il reste à documenter l'écran des intervenants. La page existe depuis le 27/10/2026 (commit 3316ff0) et figure dans la navigation du site de documentation. La ligne devrait être retirée, selon la règle du fichier lui-même (« un point traité est retiré »).

**Preuve.** docs/feuille-de-route.md:79 : « Reste : aucune page ne documente l'écran des intervenants (SIDSCM), lié à P1-01. » contre mkdocs.yml:83 : « - Écran des intervenants: gestion-quotidienne/ecran-intervenants.md » et documentation/gestion-quotidienne/ecran-intervenants.md:1 : « # Écran des intervenants ».

**Correction proposée.** Retirer la ligne P3-02 de docs/feuille-de-route.md et l'ajouter à la liste « sans reste » de la section 3.
