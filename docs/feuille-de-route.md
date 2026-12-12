# Feuille de route — ce qui reste ouvert

**Rôle de ce fichier :** la seule liste vivante de ce qui reste à faire sur le plugin. Elle reprend fidèlement les points restés ouverts, partiels, mis de côté ou en risque accepté des campagnes d'audit archivées dans [`docs/audits/`](audits/), plus les points de l'audit du 27/10/2026 et le backlog de l'audit du 11/12/2026.

**Date :** 12/12/2026 (plugin 5.46.1, schéma 4.25.0).

**Règle :** on met à jour **ici**, jamais dans les archives. Un point traité est retiré de ce fichier (ou déplacé dans « Décisions à ne pas rouvrir » si c'est un arbitrage) ; les archives gardent leur état figé et ne sont pas réécrites.

**Statuts :** `ouvert` (rien n'est fait, ou la partie restante est entière), `partiel` (volet technique livré, reste nommé), `mis de côté` (décision explicite de ne pas traiter maintenant), `risque accepté` (décision explicite de ne pas corriger ; listé pour mémoire, afin de ne pas le rouvrir sans nouvelle décision).

**Qui débloque :** développement · exploitation (serveur distant, hébergeur, poste de travail) · DPO · mairie (décision métier, référent accessibilité) · facturation.

---

## 1. Audit sécurité, RGPD, performance et qualité du 14/10/2026

Origine : [2026-10-14-audit.md](audits/2026-10-14-audit.md) (55 constats, 48 corrigés sur la branche `audit-fixes`, v5.35.0) et son [plan de correction](audits/2026-10-14-plan-de-correction.md). Les 58 tâches du plan sont validées ; il ne reste que les constats ci-dessous.

| Id | Constat (ce qui reste) | Qui débloque | Statut | Origine |
|---|---|---|---|---|
| SEC-04 | Liens magiques réutilisables pendant leur durée de vie ; jeton des e-mails de notification valable 72 h. Décision du 15/10/2026 : connexion en un seul clic, sans page de confirmation. | — | risque accepté | [SEC-04](audits/2026-10-14-audit.md#sec-04--liens-magiques-réutilisables-jetons-de-notification-valables-72-h) |
| SEC-05 | `docker-compose.prod.yml` : Mailpit publié sans authentification sur toutes les interfaces, `mu-plugins/` de développement montés (dont `psc-offline-updates.php`), `X-Forwarded-Proto` accepté de tout client. Fichier d'infrastructure de pré-production, à valider avec l'exploitant (lier les ports à `127.0.0.1` peut couper le proxy inverse). Rien n'entre dans le zip de release. | exploitation | mis de côté | [SEC-05](audits/2026-10-14-audit.md#sec-05--déploiement-docker-composeprodyml--mailpit-exposé-et-mu-plugins-de-développement-montés) |
| SEC-06 | Journal d'audit : le verrou `GET_LOCK` est posé ; reste la signature HMAC des empreintes avec une clé hors base (`PSC_AUDIT_KEY`) couvrant toutes les colonnes. Exige une nouvelle constante en production et une version 3 de la chaîne. | développement, exploitation | partiel | [SEC-06](audits/2026-10-14-audit.md#sec-06--journal-daudit--empreintes-sans-clé-champs-non-couverts-chaîne-qui-peut-bifurquer) |
| SEC-08 | Login CSRF par lien magique (une victime qui clique un lien valide de l'attaquant est connectée au foyer de celui-ci). Conséquence de la décision SEC-04. | — | risque accepté | [SEC-08](audits/2026-10-14-audit.md#sec-08--login-csrf-par-lien-magique) |
| RGPD-09 | Jeton des diffusions retiré de l'URL et borné à 90 jours (corrigé) ; son stockage en clair dans `message_destinataires.token` est un risque accepté : le jeton n'ouvre aucune session et n'affiche que ce message ; le hacher obligerait à invalider le lien de l'e-mail précédent à chaque relance. | — | risque accepté | [RGPD-09](audits/2026-10-14-audit.md#rgpd-09--diffusions--jeton-en-clair-sans-expiration-présent-dans-lurl) |
| PRA-13 | Environ 230 lignes de JS et de CSS écrites directement dans les gabarits (`templates/admin-inscriptions.php`, `admin-supplier-orders.php`, `portal-enfants.php`, `frontend-conversations.php`, `admin-email-templates.php`, `admin-audit.php`, `admin-annees.php`, `admin-settings.php`, `admin-maintenance.php`, `class-psc-admin.php`) : ni versionnées, ni lintées, incompatibles avec une CSP. À déplacer dans `assets/js/*.js` chargés conditionnellement, données passées par `wp_localize_script()`. Refactorisation large sans couverture dédiée. | développement | mis de côté | [PRA-13](audits/2026-10-14-audit.md#pra-13--scripts-et-styles-écrits-directement-dans-les-gabarits) |
| PRA-16 | Fonctions trop longues sur les chemins critiques (`handle_submit`, `approve_request`, `build_pdf`, `generate_one`, `Psc_Frontend::shortcode`, `toggle_pattern`). Repris par le point 5 de l'audit du 27/10/2026 (section 4) et par FA-02 / FA-03 (section 2). | développement | mis de côté | [PRA-16](audits/2026-10-14-audit.md#pra-16--fonctions-trop-longues-sur-les-chemins-critiques) |
| PRA-17 | Réglages : validation de `psc_classe_progression` et journal des seules options modifiées livrés ; reste la migration des 42 options vers la Settings API (`register_setting()` avec `sanitize_callback`). Choix d'architecture. | développement | partiel | [PRA-17](audits/2026-10-14-audit.md#pra-17--réglages-hors-settings-api-journal--champs-modifiés--trompeur) |
| Consolidation 15/10 | 6 échecs Playwright constatés, identiques à ceux de `main` avant les corrections (`audit.spec.ts:272` et `:331`, `family-isolation.spec.ts:148`, `parent-connu.spec.ts:54`), attribués aux données de test (assurance manquante, e-mail Mailpit). À confirmer sur la stack de test jetable (PR #85). | développement | ouvert | [Suivi des corrections](audits/2026-10-14-audit.md#suivi-des-corrections-14-15102026) |

Constats de cet audit **sans reste** : SEC-01, 02, 03, 07, 09, 10, 11 · RGPD-01 à 08, 10 à 14 · PERF-01 à 12 · PRA-01 à 12, 14, 15, 18 (voir le tableau récapitulatif de l'archive).

## 2. Plan de refactoring du 10/09/2026 (état au 26/09/2026)

Origine : [2026-09-10-plan-de-refactoring.md](audits/2026-09-10-plan-de-refactoring.md). Fait depuis : STEP-01, STEP-03 (CM-01), STEP-04 (FA-01), DB-01, DB-05.

| Id | Constat (ce qui reste) | Qui débloque | Statut | Origine |
|---|---|---|---|---|
| DB-02 / STEP-09 (2/2) | `requests` n'a que `KEY status` et `KEY email` ; le cron de nettoyage filtre par `(status, created_at)` puis `(status, decided_at)`. Poser `KEY status_created` et `KEY status_decided` (changement de schéma : point d'arrêt AGENTS §3.1, `EXPLAIN` avant/après). Petit et sans risque, première suite recommandée. | développement | ouvert | [DB-02](audits/2026-09-10-plan-de-refactoring.md#état-au-26-septembre-2026-version-5321-schéma-4180) |
| DB-03 / STEP-10 | `attendance.child_id` et `pickup_history.pickup_person_id` absents de `foreign_key_map()`. Décision à prendre : l'historique des personnes autorisées doit-il survivre à la suppression de la personne ou de l'enfant, et pendant quelle durée (question ouverte 4) ? Préférer `RESTRICT` ou `SET NULL` à une cascade non validée ; compter les orphelins d'abord. | mairie, puis développement | ouvert | [DB-03](audits/2026-09-10-plan-de-refactoring.md#état-au-26-septembre-2026-version-5321-schéma-4180) |
| DB-04 / STEP-11 | Unicité croisée entre `parents.email` et `parents.second_parent_email` garantie seulement par verrou applicatif (`Psc_Parents::identity_lock()`, `LOCK IN SHARE MODE`), pas en base. Décision à prendre : une adresse peut-elle appartenir à plusieurs foyers (question ouverte 5) ? Si non, table `psc_parent_emails(parent_id, email, role)` avec `UNIQUE(email)`, migration expand/contract. | mairie, puis développement | ouvert | [DB-04](audits/2026-09-10-plan-de-refactoring.md#état-au-26-septembre-2026-version-5321-schéma-4180) |
| FA-02 / STEP-05 | `Psc_Requests::handle_submit()` (285 lignes au 26/09, 289 au 27/10) mélange routage HTTP, validation, uploads, chiffrement, persistance et e-mail. Extraire validation et normalisation en fonctions pures, puis persistance et envoi ; garder un orchestrateur mince. À faire quand le code doit de toute façon évoluer. | développement | ouvert | [FA-02](audits/2026-09-10-plan-de-refactoring.md#état-au-26-septembre-2026-version-5321-schéma-4180) |
| FA-03 / STEP-06 | `Psc_Invoices::build_pdf()` : le calcul est sorti du rendu (lignes par tarif et centimes dans `generate_one()`), mais la mise en page reste un bloc de 218 lignes (224 au 27/10). Extraire les sections FPDF sans changer les coordonnées, comparer des PDF de référence. | développement | partiel | [FA-03](audits/2026-09-10-plan-de-refactoring.md#état-au-26-septembre-2026-version-5321-schéma-4180) |
| FA-04 / STEP-07 | CSS du portail : 2 937 lignes (`portal.css` 2 270, `frontend.css` 667), en hausse depuis l'audit (2 826). Inventaire des sélecteurs puis découpage par composant sans changer l'ordre de cascade, captures avant/après. | développement | ouvert, en hausse | [FA-04](audits/2026-09-10-plan-de-refactoring.md#état-au-26-septembre-2026-version-5321-schéma-4180) |
| FA-05 / STEP-08 | Registre de migrations `Psc_Installer::STEPS` en place (verrou, reprise, alerte) ; reste l'extraction des migrations hors de l'installateur, qui fait 1 523 lignes au 27/10. Piste retenue : `includes/migrations/`, un fichier par version (point 5 de l'audit du 27/10). | développement | partiel | [FA-05](audits/2026-09-10-plan-de-refactoring.md#état-au-26-septembre-2026-version-5321-schéma-4180) |
| CM-02 / STEP-02 | Planning - 1 n'est plus une compatibilité d'URL : c'est un écran en service, accessible depuis la bascule de Planning - 2 et corrigé (totaux fournis par le serveur, 5.30.0). La question devient « faut-il garder deux écrans de planning ? » (question ouverte 8). Les compteurs d'usage existent mais ne sont pas consultables sans WP-CLI. | mairie | ouvert (à requalifier) | [CM-02](audits/2026-09-10-plan-de-refactoring.md#état-au-26-septembre-2026-version-5321-schéma-4180) |
| Question 2 | Volumes, moteur et version MySQL/MariaDB, fenêtres de maintenance et contraintes d'`ALTER` en production : inconnus du dépôt. Prérequis de DB-02 à DB-04. | exploitation | ouvert | [Questions ouvertes](audits/2026-09-10-plan-de-refactoring.md#5-questions-ouvertes) |
| Question 3 | Durée d'observation d'un cycle de facturation avant retrait de la compatibilité legacy : devenue sans objet, le retrait a été fait le 26/09 (CM-01, installation unique). Listée pour mémoire. | — | sans objet | [Questions ouvertes](audits/2026-09-10-plan-de-refactoring.md#5-questions-ouvertes) |
| Question 6 | Quelle référence visuelle fait foi pour les factures et le portail, et peut-elle entrer dans les tests de non-régression (prérequis de FA-03 et FA-04) ? | mairie, développement | ouvert | [Questions ouvertes](audits/2026-09-10-plan-de-refactoring.md#5-questions-ouvertes) |
| Question 7 | Quelle couverture minimale et quels workflows doivent bloquer une release ? La release rejoue déjà lint et E2E sur le commit du tag (P2-11) ; la couverture est suivie par matrice de scénarios, pas par pourcentage ([docs/refactoring-safety-net.md](refactoring-safety-net.md)). | développement | ouvert | [Questions ouvertes](audits/2026-09-10-plan-de-refactoring.md#5-questions-ouvertes) |
| Observation post-déploiement (messages) | Points à observer sur l'instance réelle : un cron système appelle bien WP-Cron ; mesurer volumes et plans de requêtes avant d'ajouter des index ; surveiller les erreurs `wp_mail`, les adresses invalides et `journal-messages.log` ; si `Psc_Messages` continue de croître, séparer ciblage, diffusion, statistiques et rétention. | exploitation | ouvert | [Points à observer](audits/2026-09-10-plan-de-refactoring.md#points-à-observer-après-déploiement) |

## 3. Audit technique et protection des données du 06/09/2026 (état au 27/09/2026)

Origine : [2026-09-06-audit-protection-des-donnees.md](audits/2026-09-06-audit-protection-des-donnees.md) (ancien `TODO.md`). P0 traités ; P1 techniques, P2 et P3 traités côté développement. Restent les validations d'exploitation, du DPO, de la mairie et de la facturation, plus quelques restes techniques nommés.

| Id | Constat (ce qui reste) | Qui débloque | Statut | Origine |
|---|---|---|---|---|
| P1-01 | Accès individuels des intervenants SIDSCM livrés (registre, session expirante, auteur d'audit). Restent : permissions par fonction ou périmètre, verrouillage des postes partagés, besoin d'une authentification renforcée selon l'AIPD. Mis de côté à la demande le 24/09/2026. | mairie, DPO | mis de côté | [P1-01](audits/2026-09-06-audit-protection-des-donnees.md#p1-01--partiellement-avancé--mis-de-côté-24092026--remplacer-le-secret-partagé-des-intervenants-sidscm) |
| P1-02 | Habilitations par domaine livrées (ROLES_VERSION 1.5.0). Reste côté administration : inventaire des comptes éditeurs qui utilisent le back-office (ils perdent l'accès et doivent recevoir leurs habilitations), puis revue périodique des habilitations. | exploitation (administrateur WordPress) | partiel | [P1-02](audits/2026-09-06-audit-protection-des-donnees.md#p1-02--traité-techniquement-après-v5190--revue-des-comptes-encore-ouverte--réduire-les-droits-accordés-par-défaut-aux-éditeurs-wordpress) |
| P1-04 | Stockage privé confiné et prouvé localement ; reste la validation HTTP sur l'hébergement distant : fichier témoin inaccessible anonymement dans chaque emplacement (répertoire privé, anciens emplacements, journaux), documents toujours téléchargeables après contrôle. Fiche de recette `documentation/installation/fiche-recette-p1.md`, toutes lignes « à vérifier ». | exploitation (hébergeur) | ouvert | [P1-04](audits/2026-09-06-audit-protection-des-donnees.md#p1-04--vérifier-et-fiabiliser-le-stockage-privé-sur-le-serveur-distant) |
| P1-06 | Signalement alimentaire minimal livré ; le texte libre des allergies a été supprimé depuis (RGPD-10, migration 4.20.0). Reste à valider avec le DPO : la notice, les destinataires, la durée de conservation ; confirmer la procédure orale et les responsabilités de la mairie. | DPO, mairie | partiel | [P1-06](audits/2026-09-06-audit-protection-des-donnees.md#p1-06--partiellement-avancé--remplacer-la-collecte-dallergies-par-un-signalement-alimentaire-minimal) |
| P1-07 | Mention aux points de collecte paramétrable (Réglages › Confidentialité) et texte suggéré pour la politique de confidentialité livrés. Restent : relecture du texte par le DPO, coordonnées réelles renseignées, information des tiers (second parent, personnes autorisées, article 14). | DPO, mairie | partiel | [P1-07](audits/2026-09-06-audit-protection-des-donnees.md#p1-07--partiellement-avancé--compléter-linformation-des-familles-et-des-tiers) |
| P1-08 | Purges en place : enfants sortis (400 j), foyers sans enfant, demandes `pending` (180 j), échanges (395 j), journal par niveau, attestations, factures (10 ans, désactivée par défaut). Reste : tableau de conservation validé avec le DPO et le service d'archives (finalité, point de départ, durée active, archivage intermédiaire, sort final), sauvegardes et années scolaires hors politique, fichiers orphelins, réapplication des suppressions après restauration. Le volet horloges signalé par P1-14 a été traité (PRA-14). | DPO, archives | partiel | [P1-08](audits/2026-09-06-audit-protection-des-donnees.md#p1-08--partiellement-avancé--définir-puis-appliquer-une-politique-complète-de-conservation) |
| P1-09 | Export et effacement WordPress intégrés, suppression manuelle alignée (factures conservées, ligne parent anonymisée). Restent : procédure de vérification d'identité, réponse suivie et tracée, validation du périmètre par la mairie ; la conservation de l'identité dans le PDF d'une facture doit être écrite dans la réponse faite à la famille et dans le registre. | DPO, mairie | partiel | [P1-09](audits/2026-09-06-audit-protection-des-donnees.md#p1-09--partiellement-avancé--outiller-lexercice-des-droits-sans-destruction-comptable-aveugle) |
| P1-10 | Dossier de conformité : responsable du traitement, DPO, registre, habilitations, contrats hébergement/messagerie/maintenance, localisation, procédure d'incident (72 h) ; analyse de nécessité d'une AIPD (données de santé, personnes vulnérables) et AIPD si requise. | mairie, DPO | ouvert | [P1-10](audits/2026-09-06-audit-protection-des-donnees.md#p1-10--constituer-le-dossier-de-conformité-et-évaluer-laipd) |
| P1-11 | Journal d'audit unifié, fichier de repli expurgé et archivé, alerte de retard des tâches planifiées, purge par niveau livrés. Restent : validation des durées de conservation du journal par le DPO, couverture métier fine et surveillance des échecs à valider. | DPO | partiel | [P1-11](audits/2026-09-06-audit-protection-des-donnees.md#p1-11--partiellement-avancé--étendre-et-maîtriser-la-journalisation) |
| P1-12 | Clé des IBAN sortie de la base sur le serveur distant (25/09/2026), rechiffrement fait. Reste : tester une restauration avec la clé conservée au coffre. | exploitation | partiel | [P1-12](audits/2026-09-06-audit-protection-des-donnees.md#p1-12--traité-techniquement-v542v543-rotation-en-v5270v5280--validation-opérationnelle-encore-ouverte--interdire-le-repli-bancaire-silencieux-en-clair) |
| P1-15 | Règle unique de facturation livrée et validée. Reste : revoir le tarif du forfait sans repas (FSR), qui avec les valeurs par défaut (9,00 €) dépasse ses créneaux (7,55 €) et ne s'applique donc jamais. | facturation | partiel | [P1-15](audits/2026-09-06-audit-protection-des-donnees.md#p1-15--traité-après-v5281--supprimer-les-cumuls-restants-et-aligner-csv-courriels-et-forfait-sans-repas) |
| P1-18 | Fiche de recette de l'hébergement entièrement à dérouler et dater : socle technique, TLS et cookies `Secure`, cache (contrôle P1-03 : deux familles et un anonyme derrière le cache réel ne partagent rien), stockage privé (P1-04), e-mails, cron, sauvegardes (base, fichiers privés, clé) et restauration isolée à e-mails neutralisés ; rejouer une montée de version sur une copie du serveur distant (P1-17) ; vérifier l'absence d'avis « tâches planifiées » sur le tableau de bord (sinon faire appeler `wp-cron.php` par l'hôte). | exploitation (hébergeur, administrateur), DPO | ouvert | [P1-18](audits/2026-09-06-audit-protection-des-donnees.md#p1-18--valider-les-prérequis-du-serveur-distant-et-sa-restauration) |
| P2-02 | Transactions et verrous livrés pour la validation des demandes et le planning ; passage d'année traité par P2-08. Reste, au fil de l'eau : même discipline (transaction, retours SQL vérifiés, transition conditionnelle) pour la génération des factures. | développement | partiel | [P2-02](audits/2026-09-06-audit-protection-des-donnees.md#p2-02--traité-après-v5200--gérer-concurrence-et-échecs-des-écritures-métier) |
| P2-04 | File d'envoi `psc_envois` livrée pour factures, menus, commande fournisseur, et depuis le 15/10 pour les fermetures (PERF-01/02). Reste : l'annulation de la cantine d'une classe (`Psc_Supplier_Orders::cancel_class_meals()`) envoie encore famille par famille via `Psc_Mailer::send_cantine_cancelled()`, hors file. | développement | partiel | [P2-04](audits/2026-09-06-audit-protection-des-donnees.md#p2-04--traité-après-v5210--rendre-fiables-les-envois-et-leur-statut) |
| P2-06 | Géoplateforme et polices locales livrées ; `tests/ressources-externes.spec.ts` en CI. Restent : le test réseau du site réellement déployé (extensions, widgets, mesure d'audience ajoutés hors plugin : onglet Réseau sur l'accueil et le portail), puis la validation par le DPO du flux de saisie d'adresse vers l'IGN (le nom du destinataire est à corriger dans la notice). | exploitation, puis DPO | partiel | [P2-06](audits/2026-09-06-audit-protection-des-donnees.md#p2-06--traité-côté-développement-après-v5280--test-réseau-du-site-réel-encore-ouvert--maîtriser-les-ressources-externes-et-migrer-lancienne-api-adresse) |
| P2-10 | Matrice inter-familles, limitation de fréquence, droits RGPD et rétention couverts. Restent : une stack de CI en `WP_ENVIRONMENT_TYPE=production` avec cache et TLS représentatifs ; la révocation vue depuis un cache objet externe (Redis ou Memcached absents de la stack de test). | développement | partiel | [P2-10](audits/2026-09-06-audit-protection-des-donnees.md#p2-10--traité-pour-lessentiel-après-v5220--ajouter-une-suite-de-sécurité-et-de-régression-métier-représentative) |
| P2-12 | Politique de versions documentée, `composer audit` et `npm audit` en CI. Restent : relever les versions réelles du serveur distant (PHP, WordPress, MySQL) et les comparer au tableau (voir aussi le point 6 de l'audit du 27/10) ; revue semestrielle de FPDF, sans flux d'avis automatisé ; option : épingler les actions GitHub par empreinte. | exploitation | partiel | [P2-12](audits/2026-09-06-audit-protection-des-donnees.md#p2-12--traité-côté-projet-après-v5220--définir-une-politique-de-versions-et-de-dépendances-supportées) |
| P2-13 | Ports liés à `127.0.0.1` et `.htaccess` de développement livrés. Reste, hors code : chiffrement et verrouillage du poste, données synthétiques seulement dans Mailpit, exports et archives (`claude-export.zip`, anciennes archives) rangés hors du dépôt, rotation éventuelle des secrets consultables avant le correctif. | exploitation (poste de travail) | partiel | [P2-13](audits/2026-09-06-audit-protection-des-donnees.md#p2-13--traité-côté-dépôt-après-v5220--isoler-le-développement-sur-le-laptop) |
| P2-14 | Versions des règlements et preuves d'acceptation livrées (schéma 4.18.0). Reste : valider le circuit réel de signature et d'archivage du mandat SEPA (le PDF généré ne démontre pas à lui seul un mandat valablement signé). | facturation, mairie, DPO | partiel | [P2-14](audits/2026-09-06-audit-protection-des-donnees.md#p2-14--versionner-les-règlements-et-les-preuves-dacceptation) |
| P2-15 | Contrôle axe sur 12 écrans, zoom 400 %, clavier seul couverts en CI ; tableaux RGAA en cours (audit du 27/10, point 2). Restent, pour le référent accessibilité : lecteur d'écran réel (NVDA, VoiceOver), inscription complète au clavier, mobile réel, obligations et déclaration d'accessibilité de la commune. | mairie (référent accessibilité) | partiel | [P2-15](audits/2026-09-06-audit-protection-des-donnees.md#p2-15--traité-côté-développement-après-v5220--auditer-laccessibilité-des-parcours-essentiels) |
| Piste | Faire passer les liens de connexion ordinaires (`parents.token_hash`, un seul lien valable à la fois) par la table `psc_login_tokens`. | développement | piste | [Reste à faire](audits/2026-09-06-audit-protection-des-donnees.md#reste-à-faire) |

Sans reste dans cet audit : P0-01, P0-02, P1-03, P1-05, P1-13, P1-14, P1-16, P1-17, P2-01, P2-03, P2-05, P2-07, P2-08, P2-09, P2-11, P3-01, P3-02. La ligne « Échanges par e-mail » (schéma 4.19.0, recopie du texte dans l'e-mail) est publiée et son réglage a été tranché par RGPD-12 (voir section 5).

## 4. Audit du 27/10/2026

| Point | Constat (ce qui reste) | Qui débloque | Statut |
|---|---|---|---|
| 1 | Stack de test jetable : traité (PR #85 fusionnée, `bin/test-stack.sh`). | — | fait |
| 2 | Tableaux RGAA : traité (PR #87 — 29 légendes, 235 `scope`, contrôle statique dans `tests/unit/run.php`). Les `form-table` restent dispensées de légende, comme dans WP admin ; un `role="presentation"` serait l'alternative si un audit RGAA complet le demande. | — | fait |
| 3 | Scripts nommés par domaine : traité (PR #88). Trois fichiers restent multi-domaines faute de scission mécanique (`verify-sessions-demandes`, `verify-rgpd`, `verify-performance`, annoncé dans leurs en-têtes). Les sondes `tests/integration/data-protection-probe.php` et `data-protection-contracts.php` ne sont pas lancées par la CI (déjà le cas avant). | développement | partiel |
| 5 | Traité : installateur et demandes (PR #89), puis réglages, planning et factures (PR #101) — `handle_save_settings` 165 → 28 l., `toggle_exception` 143 → 74, `toggle_pattern` 163 → 99, `generate_one` 201 → 44, `build_pdf` 224 → 37, chacun prouvé équivalent par harnais (réglages : 17 POST ; factures : PDF octet pour octet) ou par les scripts de vérification du planning (1 163 vérifications). Plus aucune méthode de plus de 100 lignes hors `Psc_Schema::sql()` (DDL) et le registre d'audit (données). Recoupe PRA-16, FA-02, FA-03, FA-05. | — | fait |
| 5 (pistes) | Transformer le harnais de 31 scénarios en `bin/verify-request-submit.php` pour figer en CI l'ordre des messages du formulaire public. Faire pointer `Psc_Installer::STEPS` directement sur les classes `Psc_Migration_*` une fois `bin/verify-dated-tariffs.php` affranchi de sa réflexion sur `migrate_4_17_0`. Deux incohérences d'assainissement à trancher (téléphone du demandeur stocké brut, second parent normalisé ; e-mail du second parent validé avant assainissement) : les corriger change le comportement. | développement | piste |
| 6 | Plancher PHP 7.4 (`Requires PHP: 7.4`, CI de 7.4 à 8.3) : vérifier la version PHP du serveur distant avant d'envisager `Requires PHP: 8.1`. Recoupe P2-12. | exploitation, puis développement | ouvert |
| 7 | Traité (PR #93) : `languages/periscolaire-registration.pot` (2 274 entrées) généré par `bin/make-pot.sh`, contrôlé en CI, livré dans l'archive ; `load_plugin_textdomain` reçoit le chemin `languages/`. Aucune traduction compilée n'est embarquée : décision d'en produire une à prendre si le besoin apparaît. | — | fait |
| 8 | Traité (PR #92) : Playwright 1.64.1, axe 4.14.0 (règle « étiquette dans le nom » → six noms accessibles corrigés), ESLint 10.13, PHPStan **niveau 5** avec `phpstan-baseline.neon` (37 constats figés, à réduire : la moitié sont des `method_exists()` toujours vrais et des `add_submenu_page(…, null, …)` de pages masquées). La montée a révélé et corrigé un défaut de la 5.0.0 : la correction manuelle des inscriptions par la mairie ne s'appliquait jamais (scénario `tests/inscriptions-correction-mairie.spec.ts`). | — | fait |
| Piste | Faire appeler `bin/test-stack.sh up` par `.github/workflows/e2e.yml` pour supprimer la duplication des étapes d'installation entre la CI et le poste. | développement | piste |
| Piste | Rejouer le contrôle de complétude du paquet (`release.yml`) dans `lint.yml` à chaque PR : le 27/10/2026, `phpstan-baseline.neon` ajouté à la racine (PR #92) n'a été refusé qu'au tag `v5.39.0`, obligeant à déplacer le tag (PR #99). Factoriser la comparaison dans `bin/check-package.sh`. | développement | piste |
| Piste | `tests/assurance-review.spec.ts` : la connexion admin (`wp-login.php` → `wp-admin`) a dépassé 30 s une fois sur le runner (release v5.39.0, test joué en dernier) ; à observer, et à durcir (`waitForURL` après une attente explicite de la page de connexion) si cela se reproduit. | développement | piste |
| Piste | `bin/verify-performance.php` (PRA-17) vérifie par recherche de texte dans la source que le journal des réglages ne liste que les options modifiées ; un contrôle comportemental (rejouer un enregistrement sans changement, vérifier un journal vide) résisterait aux refactorings. Même idée pour les harnais d'équivalence de la PR #101 (réglages, factures, demandes) : les transformer en `bin/verify-*.php`. | développement | piste |
| Piste | Fait (PR #91) : navigateur Playwright en cache par version (`actions/cache` sur `~/.cache/ms-playwright`, clé = version de `@playwright/test`). Le 27/10/2026, 4 exécutions E2E ont été annulées au délai de 15 min parce que le téléchargement de Chromium a pris 600 à 700 s au lieu de 25 s ; les scénarios eux-mêmes étaient verts. | développement | piste |

## 5. Choix des menus du fournisseur (21/11/2026)

Fonctionnalité développée le 21/11/2026 (schéma 4.23.0, table `psc_menu_propositions`) : dépôt du classeur du fournisseur, choix d'un plat par catégorie et par jour, réponse par e-mail avec le classeur rempli, remplissage des menus après l'envoi. Vérifié par `bin/verify-menu-choix.php` et `tests/menu-choix-fournisseur.spec.ts`. Restent les pistes ci-dessous.

| Point | Constat (ce qui reste) | Qui débloque | Statut |
|---|---|---|---|
| Piste | Rouvrir les choix après l'envoi (réponse rectificative au fournisseur) : aujourd'hui les choix sont figés dès que la réponse est partie, une correction passe par un échange direct avec le fournisseur et par la saisie du menu. | mairie, puis développement | piste |
| Piste | Reprendre dans les menus des familles les autres pictogrammes du fournisseur (local, HVE / MSC, élaboré en cuisine, contient du porc) : seule la mention « BIO » est convertie en logo, faute d'autres labels connus du plugin (`Psc_Menus::quality_labels()`). | mairie, puis développement | piste |
| Piste | Durée de conservation des classeurs reçus : ils restent dans le répertoire privé jusqu'à leur suppression à la main (aucune donnée personnelle). Une purge au-delà d'une année scolaire les ajouterait à `psc_retention_policies()`. | développement | piste |
| Piste | Pied de page du gabarit commun des e-mails (`templates/email/layout.php`) : texte `#8B8279` sur `#FAF6F1` en 11 px, contraste 3,5:1 (4,5:1 attendu). Relevé par axe dans l'aperçu de la réponse au fournisseur, exclu du contrôle de cet écran ; concerne tous les e-mails. | développement | piste |
| Piste | Captures d'écran des onglets pour `documentation/gestion-quotidienne/choix-menus-fournisseur.md` et `notes-changement-fournisseur.md` (`npm run docs:screenshots`). | développement | piste |
| Piste | Notes de changement (schéma 4.24.0, table `psc_menu_notes`, `bin/verify-menu-notes.php`, `tests/menu-notes-fournisseur.spec.ts`) : seules les tournures « X est remplacé par Y » et « Remplacement de X par Y » sont reconnues, calibrées sur **une seule note réelle** (09/11/2026). À étendre quand d'autres notes arrivent : produit supprimé sans remplacement, note couvrant plusieurs jours (un seul jour par note aujourd'hui), note en PDF ou en `.doc`. | mairie (autres exemples), puis développement | piste |
| Piste | Signaler aux familles qu'un menu a été corrigé après son envoi (mention « modifié le… » dans leur espace) : aujourd'hui la correction est visible sans être signalée, et le renvoi par e-mail reste manuel. | mairie, puis développement | piste |
| Piste | Types de plat (schéma 4.25.0, colonnes `<jour>_types`, `bin/verify-menu-types.php`, `tests/menu-types-de-plats.spec.ts`) : les menus saisis avant les types restent affichés sans type tant que la mairie ne les a pas rouverts et enregistrés ; aucune reprise automatique n'est faite. Sur mobile, le type passe au-dessus du plat quand la largeur manque. | mairie | piste |
| Piste | « Menu actuel » de l'écran d'une note du fournisseur : liste simple, sans les types (seul le menu corrigé est présenté par type). | développement | piste |

## 6. Audit du 11/12/2026 — backlog

Audit complet en lecture seule de la 5.46.0 : incohérences fonctionnelles, redondances, commentaires, sécurité. Synthèse, méthode et limites dans [l'audit archivé](audits/2026-12-11-audit.md) ; détail de chaque constat (emplacements, preuve, correction proposée, verdict de contre-vérification) dans [`audits/2026-12-11/`](audits/2026-12-11/), un fichier par périmètre.

**421 constats distincts** : 244 sur le code (1 critique, 10 hauts, 60 moyens, 173 bas ; le critique, RES-01, est corrigé) et 177 sur les commentaires. Aucune faille de sécurité critique.

**Lecture des tableaux.** La référence renvoie à la fiche du constat. Effort : S (moins d'une heure), M (une demi-journée), L (plus). Vérification : « confirmé » = relu et confirmé par un second agent ; « non contre-vérifié » = constat du seul lecteur, à relire avant de corriger. Un point traité est retiré d'ici.

**Ordre conseillé.** D'abord 6.2, en partant des quatre points qui demandent une décision de la mairie. 6.3 et 6.4 par domaine, au fil des évolutions. 6.5 et 6.6 par lots de nettoyage, un domaine à la fois.

**Après le correctif de RES-01** (5.46.1 ou suivante) : sur une installation passée par la 5.39.0 à 5.46.0, un enregistrement de l'écran « Présences déclarées » a pu écrire des retraits de garderie et de cantine sur des journées au forfait. Ils restent en base : à repérer (exceptions `GM`, `CANT`, `GS` à 0 sur un jour où le forfait est déclaré, créées à la date d'une correction de la mairie dans le journal d'audit) et à faire confirmer par la mairie avant suppression. Qui débloque : exploitation, mairie.

**Incohérences traitées le 12/12/2026** : sur les 143 constats de catégorie incohérence, 120 sont corrigés et retirés d'ici, ainsi que OUT-13 (P3-02, section 3). Les 22 autres demandent une décision de la mairie (17) ou un schéma à valider (5) ; ceux qui ont reçu une correction partielle sont marqués « partiel ». Les autres catégories (sécurité, redondances, code mort, commentaires) restent entières.

### 6.2 Défauts de gravité haute

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [FAC-01](audits/2026-12-11/fac.md#fac-01) | La régénération ne corrige jamais une facture dont les déclarations sont retombées à zéro | M | confirmé | mairie (facture retombée à zéro : rectification à 0 € ou avoir), puis développement | partiel, décision en attente |
| [ANN-03](audits/2026-12-11/ann.md#ann-03) | Enfant « sorti » : retiré des commandes et des listes, mais toujours facturé selon son rythme ; le passage d'année sort les fins de cycle tout de suite *(vu aussi en [COH-01](audits/2026-12-11/coh.md#coh-01))* | M | confirmé | mairie (jusqu'à quelle date facturer un enfant sorti), puis développement | ouvert |
| [CPT-01](audits/2026-12-11/cpt.md#cpt-01) | « Désactiver l'accès » retire aussi la famille de la facturation et de la commande de repas, mais pas de la liste des intervenants | M | confirmé | mairie (ce que « désactiver » doit couper), puis développement | partiel, décision en attente |
| [FAM-01](audits/2026-12-11/fam.md#fam-01) | Le téléphone du titulaire, obligatoire à l'inscription, n'est jamais reporté sur la fiche du foyer | M | confirmé | développement | partiel, reprise des foyers existants à valider (migration) |
| [SAC-01](audits/2026-12-11/sac.md#sac-01) | Écran intervenants : les limites anti-force brute du code ne bloquent rien hors du déverrouillage *(vu aussi en [INT-01](audits/2026-12-11/int.md#int-01), [SAU-01](audits/2026-12-11/sau.md#sau-01))* | S | confirmé | développement | ouvert |

### 6.3 Sécurité et données personnelles, gravité moyenne

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [FAM-08](audits/2026-12-11/fam.md#fam-08) | Journal d'audit des personnes autorisées : nom et e-mail du titulaire écrits dans le résumé, même quand le second parent agit *(vu aussi en [SDO-04](audits/2026-12-11/sdo.md#sdo-04))* | S | confirmé | développement | ouvert |
| [CPT-09](audits/2026-12-11/cpt.md#cpt-09) | Désactiver puis réactiver une famille rend leur validité aux sessions et aux liens émis avant la désactivation | S | confirmé | développement | ouvert |
| [ADM-05](audits/2026-12-11/adm.md#adm-05) | Habilitations : enregistrer le profil d'un administrateur lui fixe les sept capacités à titre individuel | S | confirmé | développement | ouvert |
| [RGP-02](audits/2026-12-11/rgp.md#rgp-02) | Export RGPD incomplet : colonnes personnelles absentes (demandes d'inscription, profil, scolarité, journal d'audit) *(vu aussi en [SDO-07](audits/2026-12-11/sdo.md#sdo-07))* | M | confirmé | DPO, puis développement | ouvert |
| [SAC-02](audits/2026-12-11/sac.md#sac-02) | Un visiteur anonyme peut empêcher un intervenant de déverrouiller son écran | M | confirmé | développement | ouvert |
| [SAC-03](audits/2026-12-11/sac.md#sac-03) | Un agent habilité « Configuration » peut s'attribuer toutes les autres habilitations depuis son propre profil | S | confirmé | développement | ouvert |
| [SAC-04](audits/2026-12-11/sac.md#sac-04) | La validation d'une demande réécrit un foyer existant retrouvé par l'adresse de son second parent | M | confirmé | mairie, puis développement | ouvert |
| [SIN-01](audits/2026-12-11/sin.md#sin-01) | XSS stocké : esc_js() dans un attribut onclick avec le nom d'une personne autorisée | S | confirmé | développement | ouvert |
| [SAU-02](audits/2026-12-11/sau.md#sau-02) | Énumération des adresses e-mail des familles par le formulaire public et par le profil | M | confirmé | développement | ouvert |
| [SAU-05](audits/2026-12-11/sau.md#sau-05) | Deux liens de confirmation à usage unique agissent dès le GET | M | confirmé | développement | partiel, décision en attente |
| [SDO-01](audits/2026-12-11/sdo.md#sdo-01) | Pièces jointes des diffusions stockées dans la médiathèque publique, y compris pour un envoi ciblé sur des familles *(vu aussi en [SFI-04](audits/2026-12-11/sfi.md#sfi-04))* | M | confirmé | DPO, puis développement | ouvert |
| [SDO-02](audits/2026-12-11/sdo.md#sdo-02) | Accès de la mairie aux données d'enfants non journalisés : écrans de lecture et export CSV du planning | M | confirmé | DPO, puis développement | ouvert |

### 6.4 Incohérences fonctionnelles et dette, gravité moyenne

**Facturation**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [FAC-03](audits/2026-12-11/fac.md#fac-03) | Le pointage « paiement reçu » survit à une rectification : le nouveau montant est compté comme payé | M | confirmé | développement (changement de schéma : point d'arrêt AGENTS §3.1) | ouvert |
| [FAC-07](audits/2026-12-11/fac.md#fac-07) | État des comptes : « payé » dépend du mode de paiement du jour, modifiable sans habilitation Facturation | M | confirmé | développement | partiel, schéma à valider |

**Réservations et planning**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [RES-06](audits/2026-12-11/res.md#res-06) | Deux définitions du « jour ouvert » : planning et facturation d'un côté, menus, commande fournisseur et pointage de l'autre *(vu aussi en [ANN-07](audits/2026-12-11/ann.md#ann-07), [COH-04](audits/2026-12-11/coh.md#coh-04), [RED-01](audits/2026-12-11/red.md#red-01))* | M | confirmé | développement | ouvert |
| [RES-15](audits/2026-12-11/res.md#res-15) | Règle de résolution du planning recopiée dans six fonctions et deux lectures du calendrier d'ouverture | L | confirmé | développement | ouvert |

**Espace familles**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [FAM-07](audits/2026-12-11/fam.md#fam-07) | Personnes autorisées : ajout « pour tous vos enfants » non tenu dans le temps, succès annoncé sur échec partiel | M | confirmé | développement | partiel, décision en attente |
| [FAM-09](audits/2026-12-11/fam.md#fam-09) | Assurance : un justificatif en attente ou refusé est annoncé « manquant », libellés et formats divergents, refus sans notification | M | confirmé | développement | partiel, décision en attente |
| [FAM-14](audits/2026-12-11/fam.md#fam-14) | Vestiges du dépôt d'assurance et des personnes autorisées dans le formulaire public (retirés le 10/09/2026) *(vu aussi en [RES-17](audits/2026-12-11/res.md#res-17), [SFI-11](audits/2026-12-11/sfi.md#sfi-11))* | M | non contre-vérifié | développement | ouvert |

**Comptes et gestion des familles**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [CPT-03](audits/2026-12-11/cpt.md#cpt-03) | Mode de paiement d'une famille : le backoffice passe en prélèvement sans IBAN, sans mandat et sans l'habilitation Facturation | M | confirmé | développement | partiel, décision en attente |

**Années et calendrier**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [ANN-06](audits/2026-12-11/ann.md#ann-06) | Passage d'année : réinscrit les enfants que la famille a décochés, sans croisement avec la campagne | M | confirmé | mairie, puis développement | ouvert |
| [ANN-13](audits/2026-12-11/ann.md#ann-13) | Effectifs de l'onglet Calendrier : les enfants en journée complète ne sont comptés dans aucune prestation | S | confirmé | développement | partiel, décision en attente |

**Cantine et menus**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|

**E-mails, diffusions, échanges**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [COM-02](audits/2026-12-11/com.md#com-02) | Le nettoyage des accusés de lecture remet les anciennes diffusions en « non lu » (badge et alerte « Urgent ») ; les diffusions ne sont jamais purgées | M | confirmé | développement | ouvert |
| [COM-09](audits/2026-12-11/com.md#com-09) | Destinataires des e-mails aux familles : le second parent ne reçoit que les notifications d'échange | M | confirmé | mairie (le second parent reçoit-il tout ?), puis développement | ouvert |
| [COM-10](audits/2026-12-11/com.md#com-10) | Deux files d'envoi : les diffusions restent hors Psc_Envois, sans reprise ni relance des seuls échecs | L | confirmé | développement | ouvert |

**Socle et réglages**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|

**RGPD et journal**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|

**Intervenants et thème**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|

**Feuilles de style**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|

**Outillage et dépôt**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [OUT-01](audits/2026-12-11/out.md#out-01) | Quatorze scripts de test ne sont lancés par aucun workflow ni aucune spec | M | confirmé | développement | ouvert |

### 6.5 Nettoyage, gravité basse

Un lot par domaine et par nature. Chaque référence renvoie au détail (emplacements, preuve, correction proposée). Les constats de qualité de ce lot n'ont pas été contre-vérifiés ; ceux de sécurité l'ont été.

| Domaine | Nature | Nombre | Effort (S / M / L) | Références |
|---|---|---|---|---|
| Facturation | redondances | 1 | 0 / 1 / 0 | [FAC-15](audits/2026-12-11/fac.md#fac-15) |
| Facturation | code mort | 1 | 1 / 0 / 0 | [FAC-16](audits/2026-12-11/fac.md#fac-16) |
| Réservations et planning | code mort | 2 | 1 / 1 / 0 | [RES-16](audits/2026-12-11/res.md#res-16), [RES-18](audits/2026-12-11/res.md#res-18) |
| Espace familles | incohérences mineures, libellés et documentation | 2 | 1 / 1 / 0 | [FAM-03](audits/2026-12-11/fam.md#fam-03), [FAM-06](audits/2026-12-11/fam.md#fam-06) |
| Espace familles | redondances | 1 | 0 / 1 / 0 | [FAM-18](audits/2026-12-11/fam.md#fam-18) |
| Espace familles | code mort | 1 | 1 / 0 / 0 | [FAM-17](audits/2026-12-11/fam.md#fam-17) |
| Comptes et gestion des familles | incohérences mineures, libellés et documentation | 1 | 0 / 1 / 0 | [CPT-05](audits/2026-12-11/cpt.md#cpt-05) |
| Comptes et gestion des familles | redondances | 2 | 1 / 1 / 0 | [CPT-11](audits/2026-12-11/cpt.md#cpt-11), [CPT-12](audits/2026-12-11/cpt.md#cpt-12) |
| Comptes et gestion des familles | code mort | 1 | 1 / 0 / 0 | [CPT-13](audits/2026-12-11/cpt.md#cpt-13) |
| Années et calendrier | redondances | 2 | 0 / 1 / 1 | [ANN-17](audits/2026-12-11/ann.md#ann-17), [ANN-24](audits/2026-12-11/ann.md#ann-24) |
| Années et calendrier | code mort | 1 | 1 / 0 / 0 | [ANN-23](audits/2026-12-11/ann.md#ann-23) |
| Cantine et menus | incohérences mineures, libellés et documentation | 1 | 0 / 1 / 0 | [MEN-06](audits/2026-12-11/men.md#men-06) |
| Cantine et menus | redondances | 5 | 2 / 3 / 0 | [MEN-07](audits/2026-12-11/men.md#men-07), [MEN-08](audits/2026-12-11/men.md#men-08), [MEN-12](audits/2026-12-11/men.md#men-12), [MEN-13](audits/2026-12-11/men.md#men-13), [MEN-14](audits/2026-12-11/men.md#men-14) |
| E-mails, diffusions, échanges | incohérences mineures, libellés et documentation | 2 | 2 / 0 / 0 | [COM-13](audits/2026-12-11/com.md#com-13), [COM-18](audits/2026-12-11/com.md#com-18) |
| E-mails, diffusions, échanges | redondances | 1 | 0 / 1 / 0 | [COM-15](audits/2026-12-11/com.md#com-15) |
| E-mails, diffusions, échanges | code mort | 1 | 1 / 0 / 0 | [COM-16](audits/2026-12-11/com.md#com-16) |
| Socle et réglages | redondances | 1 | 1 / 0 / 0 | [ADM-10](audits/2026-12-11/adm.md#adm-10) |
| Socle et réglages | code mort | 1 | 1 / 0 / 0 | [ADM-12](audits/2026-12-11/adm.md#adm-12) |
| RGPD et journal | incohérences mineures, libellés et documentation | 1 | 0 / 1 / 0 | [RGP-05](audits/2026-12-11/rgp.md#rgp-05) |
| RGPD et journal | redondances | 1 | 1 / 0 / 0 | [RGP-15](audits/2026-12-11/rgp.md#rgp-15) |
| RGPD et journal | code mort | 1 | 1 / 0 / 0 | [RGP-14](audits/2026-12-11/rgp.md#rgp-14) |
| RGPD et journal | données personnelles | 1 | 1 / 0 / 0 | [RGP-13](audits/2026-12-11/rgp.md#rgp-13) |
| Intervenants et thème | redondances | 3 | 1 / 2 / 0 | [INT-11](audits/2026-12-11/int.md#int-11), [INT-12](audits/2026-12-11/int.md#int-12), [INT-13](audits/2026-12-11/int.md#int-13) |
| Intervenants et thème | code mort | 2 | 2 / 0 / 0 | [INT-08](audits/2026-12-11/int.md#int-08), [INT-14](audits/2026-12-11/int.md#int-14) |
| Intervenants et thème | données personnelles | 2 | 2 / 0 / 0 | [INT-05](audits/2026-12-11/int.md#int-05), [INT-07](audits/2026-12-11/int.md#int-07) |
| Redondances transverses | redondances | 8 | 3 / 5 / 0 | [RED-09](audits/2026-12-11/red.md#red-09), [RED-10](audits/2026-12-11/red.md#red-10), [RED-11](audits/2026-12-11/red.md#red-11), [RED-12](audits/2026-12-11/red.md#red-12), [RED-13](audits/2026-12-11/red.md#red-13), [RED-14](audits/2026-12-11/red.md#red-14), [RED-15](audits/2026-12-11/red.md#red-15), [RED-17](audits/2026-12-11/red.md#red-17) |
| Redondances transverses | code mort | 2 | 1 / 1 / 0 | [RED-07](audits/2026-12-11/red.md#red-07), [RED-08](audits/2026-12-11/red.md#red-08) |
| Cohérence transverse | redondances | 1 | 1 / 0 / 0 | [COH-11](audits/2026-12-11/coh.md#coh-11) |
| Feuilles de style | redondances | 4 | 1 / 3 / 0 | [CSS-10](audits/2026-12-11/css.md#css-10), [CSS-11](audits/2026-12-11/css.md#css-11), [CSS-14](audits/2026-12-11/css.md#css-14), [CSS-15](audits/2026-12-11/css.md#css-15) |
| Feuilles de style | code mort | 2 | 1 / 1 / 0 | [CSS-06](audits/2026-12-11/css.md#css-06), [CSS-12](audits/2026-12-11/css.md#css-12) |
| Outillage et dépôt | redondances | 2 | 0 / 1 / 1 | [OUT-03](audits/2026-12-11/out.md#out-03), [OUT-08](audits/2026-12-11/out.md#out-08) |
| Outillage et dépôt | outillage | 6 | 5 / 1 / 0 | [OUT-02](audits/2026-12-11/out.md#out-02), [OUT-04](audits/2026-12-11/out.md#out-04), [OUT-05](audits/2026-12-11/out.md#out-05), [OUT-07](audits/2026-12-11/out.md#out-07), [OUT-11](audits/2026-12-11/out.md#out-11), [OUT-12](audits/2026-12-11/out.md#out-12) |
| Sécurité : accès | défense en profondeur | 1 | 1 / 0 / 0 | [SAC-05](audits/2026-12-11/sac.md#sac-05) |
| Sécurité : injections | défense en profondeur | 4 | 4 / 0 / 0 | [SIN-02](audits/2026-12-11/sin.md#sin-02), [SIN-03](audits/2026-12-11/sin.md#sin-03), [SIN-04](audits/2026-12-11/sin.md#sin-04), [SIN-05](audits/2026-12-11/sin.md#sin-05) |
| Sécurité : fichiers | défense en profondeur | 4 | 4 / 0 / 0 | [SFI-03](audits/2026-12-11/sfi.md#sfi-03), [SFI-06](audits/2026-12-11/sfi.md#sfi-06), [SFI-07](audits/2026-12-11/sfi.md#sfi-07), [SFI-10](audits/2026-12-11/sfi.md#sfi-10) |
| Sécurité : authentification | code mort | 1 | 1 / 0 / 0 | [SAU-12](audits/2026-12-11/sau.md#sau-12) |
| Sécurité : authentification | défense en profondeur | 5 | 2 / 3 / 0 | [SAU-06](audits/2026-12-11/sau.md#sau-06), [SAU-07](audits/2026-12-11/sau.md#sau-07), [SAU-09](audits/2026-12-11/sau.md#sau-09), [SAU-10](audits/2026-12-11/sau.md#sau-10), [SAU-11](audits/2026-12-11/sau.md#sau-11) |
| Sécurité : authentification | outillage | 1 | 1 / 0 / 0 | [SAU-03](audits/2026-12-11/sau.md#sau-03) |
| Sécurité : authentification | commentaires | 1 | 1 / 0 / 0 | [SAU-13](audits/2026-12-11/sau.md#sau-13) |
| Sécurité : données | données personnelles | 5 | 5 / 0 / 0 | [SDO-03](audits/2026-12-11/sdo.md#sdo-03), [SDO-08](audits/2026-12-11/sdo.md#sdo-08), [SDO-09](audits/2026-12-11/sdo.md#sdo-09), [SDO-11](audits/2026-12-11/sdo.md#sdo-11), [SDO-12](audits/2026-12-11/sdo.md#sdo-12) |
| Sécurité : livraison | défense en profondeur | 2 | 2 / 0 / 0 | [SLI-05](audits/2026-12-11/sli.md#sli-05), [SLI-11](audits/2026-12-11/sli.md#sli-11) |
| Sécurité : livraison | données personnelles | 1 | 0 / 1 / 0 | [SLI-08](audits/2026-12-11/sli.md#sli-08) |
| Sécurité : livraison | outillage | 3 | 3 / 0 / 0 | [SLI-03](audits/2026-12-11/sli.md#sli-03), [SLI-06](audits/2026-12-11/sli.md#sli-06), [SLI-07](audits/2026-12-11/sli.md#sli-07) |

### 6.6 Commentaires

Règle retenue : un commentaire n'a sa place que s'il explique un pourquoi que le code ne dit pas. Constats non contre-vérifiés (jugement de lecture).

| Périmètre | Nature | Nombre | Références |
|---|---|---|---|
| includes 1 | faux ou périmés, sur une règle métier ou de sécurité | 2 | [CMA-01](audits/2026-12-11/cma.md#cma-01), [CMA-02](audits/2026-12-11/cma.md#cma-02) |
| includes 1 | faux ou périmés | 19 | [CMA-03](audits/2026-12-11/cma.md#cma-03), [CMA-04](audits/2026-12-11/cma.md#cma-04), [CMA-05](audits/2026-12-11/cma.md#cma-05), [CMA-06](audits/2026-12-11/cma.md#cma-06), [CMA-07](audits/2026-12-11/cma.md#cma-07), [CMA-08](audits/2026-12-11/cma.md#cma-08), [CMA-09](audits/2026-12-11/cma.md#cma-09), [CMA-10](audits/2026-12-11/cma.md#cma-10), [CMA-11](audits/2026-12-11/cma.md#cma-11), [CMA-12](audits/2026-12-11/cma.md#cma-12), [CMA-13](audits/2026-12-11/cma.md#cma-13), [CMA-14](audits/2026-12-11/cma.md#cma-14), [CMA-15](audits/2026-12-11/cma.md#cma-15), [CMA-16](audits/2026-12-11/cma.md#cma-16), [CMA-17](audits/2026-12-11/cma.md#cma-17), [CMA-18](audits/2026-12-11/cma.md#cma-18), [CMA-19](audits/2026-12-11/cma.md#cma-19), [CMA-20](audits/2026-12-11/cma.md#cma-20), [CMA-21](audits/2026-12-11/cma.md#cma-21) |
| includes 1 | superflus (par fichier) ou manquants | 12 | [CMA-22](audits/2026-12-11/cma.md#cma-22), [CMA-23](audits/2026-12-11/cma.md#cma-23), [CMA-24](audits/2026-12-11/cma.md#cma-24), [CMA-25](audits/2026-12-11/cma.md#cma-25), [CMA-26](audits/2026-12-11/cma.md#cma-26), [CMA-27](audits/2026-12-11/cma.md#cma-27), [CMA-28](audits/2026-12-11/cma.md#cma-28), [CMA-29](audits/2026-12-11/cma.md#cma-29), [CMA-30](audits/2026-12-11/cma.md#cma-30), [CMA-31](audits/2026-12-11/cma.md#cma-31), [CMA-32](audits/2026-12-11/cma.md#cma-32), [CMA-33](audits/2026-12-11/cma.md#cma-33) |
| includes 2 | faux ou périmés, sur une règle métier ou de sécurité | 2 | [CMB-01](audits/2026-12-11/cmb.md#cmb-01), [CMB-02](audits/2026-12-11/cmb.md#cmb-02) |
| includes 2 | faux ou périmés | 17 | [CMB-03](audits/2026-12-11/cmb.md#cmb-03), [CMB-04](audits/2026-12-11/cmb.md#cmb-04), [CMB-05](audits/2026-12-11/cmb.md#cmb-05), [CMB-06](audits/2026-12-11/cmb.md#cmb-06), [CMB-07](audits/2026-12-11/cmb.md#cmb-07), [CMB-08](audits/2026-12-11/cmb.md#cmb-08), [CMB-09](audits/2026-12-11/cmb.md#cmb-09), [CMB-10](audits/2026-12-11/cmb.md#cmb-10), [CMB-11](audits/2026-12-11/cmb.md#cmb-11), [CMB-12](audits/2026-12-11/cmb.md#cmb-12), [CMB-13](audits/2026-12-11/cmb.md#cmb-13), [CMB-14](audits/2026-12-11/cmb.md#cmb-14), [CMB-15](audits/2026-12-11/cmb.md#cmb-15), [CMB-16](audits/2026-12-11/cmb.md#cmb-16), [CMB-17](audits/2026-12-11/cmb.md#cmb-17), [CMB-18](audits/2026-12-11/cmb.md#cmb-18), [CMB-19](audits/2026-12-11/cmb.md#cmb-19) |
| includes 2 | superflus (par fichier) ou manquants | 7 | [CMB-20](audits/2026-12-11/cmb.md#cmb-20), [CMB-21](audits/2026-12-11/cmb.md#cmb-21), [CMB-22](audits/2026-12-11/cmb.md#cmb-22), [CMB-23](audits/2026-12-11/cmb.md#cmb-23), [CMB-24](audits/2026-12-11/cmb.md#cmb-24), [CMB-25](audits/2026-12-11/cmb.md#cmb-25), [CMB-26](audits/2026-12-11/cmb.md#cmb-26) |
| includes 3 | faux ou périmés, sur une règle métier ou de sécurité | 3 | [CMC-01](audits/2026-12-11/cmc.md#cmc-01), [CMC-02](audits/2026-12-11/cmc.md#cmc-02), [CMC-03](audits/2026-12-11/cmc.md#cmc-03) |
| includes 3 | faux ou périmés | 21 | [CMC-04](audits/2026-12-11/cmc.md#cmc-04), [CMC-05](audits/2026-12-11/cmc.md#cmc-05), [CMC-06](audits/2026-12-11/cmc.md#cmc-06), [CMC-07](audits/2026-12-11/cmc.md#cmc-07), [CMC-08](audits/2026-12-11/cmc.md#cmc-08), [CMC-09](audits/2026-12-11/cmc.md#cmc-09), [CMC-10](audits/2026-12-11/cmc.md#cmc-10), [CMC-11](audits/2026-12-11/cmc.md#cmc-11), [CMC-12](audits/2026-12-11/cmc.md#cmc-12), [CMC-13](audits/2026-12-11/cmc.md#cmc-13), [CMC-14](audits/2026-12-11/cmc.md#cmc-14), [CMC-15](audits/2026-12-11/cmc.md#cmc-15), [CMC-16](audits/2026-12-11/cmc.md#cmc-16), [CMC-17](audits/2026-12-11/cmc.md#cmc-17), [CMC-18](audits/2026-12-11/cmc.md#cmc-18), [CMC-19](audits/2026-12-11/cmc.md#cmc-19), [CMC-20](audits/2026-12-11/cmc.md#cmc-20), [CMC-21](audits/2026-12-11/cmc.md#cmc-21), [CMC-22](audits/2026-12-11/cmc.md#cmc-22), [CMC-23](audits/2026-12-11/cmc.md#cmc-23), [CMC-24](audits/2026-12-11/cmc.md#cmc-24) |
| includes 3 | superflus (par fichier) ou manquants | 14 | [CMC-25](audits/2026-12-11/cmc.md#cmc-25), [CMC-26](audits/2026-12-11/cmc.md#cmc-26), [CMC-27](audits/2026-12-11/cmc.md#cmc-27), [CMC-28](audits/2026-12-11/cmc.md#cmc-28), [CMC-29](audits/2026-12-11/cmc.md#cmc-29), [CMC-30](audits/2026-12-11/cmc.md#cmc-30), [CMC-31](audits/2026-12-11/cmc.md#cmc-31), [CMC-32](audits/2026-12-11/cmc.md#cmc-32), [CMC-33](audits/2026-12-11/cmc.md#cmc-33), [CMC-34](audits/2026-12-11/cmc.md#cmc-34), [CMC-35](audits/2026-12-11/cmc.md#cmc-35), [CMC-36](audits/2026-12-11/cmc.md#cmc-36), [CMC-37](audits/2026-12-11/cmc.md#cmc-37), [CMC-38](audits/2026-12-11/cmc.md#cmc-38) |
| templates, JS, CSS | faux ou périmés, sur une règle métier ou de sécurité | 1 | [CMD-01](audits/2026-12-11/cmd.md#cmd-01) |
| templates, JS, CSS | faux ou périmés | 13 | [CMD-02](audits/2026-12-11/cmd.md#cmd-02), [CMD-03](audits/2026-12-11/cmd.md#cmd-03), [CMD-04](audits/2026-12-11/cmd.md#cmd-04), [CMD-05](audits/2026-12-11/cmd.md#cmd-05), [CMD-06](audits/2026-12-11/cmd.md#cmd-06), [CMD-07](audits/2026-12-11/cmd.md#cmd-07), [CMD-08](audits/2026-12-11/cmd.md#cmd-08), [CMD-09](audits/2026-12-11/cmd.md#cmd-09), [CMD-10](audits/2026-12-11/cmd.md#cmd-10), [CMD-11](audits/2026-12-11/cmd.md#cmd-11), [CMD-12](audits/2026-12-11/cmd.md#cmd-12), [CMD-13](audits/2026-12-11/cmd.md#cmd-13), [CMD-14](audits/2026-12-11/cmd.md#cmd-14) |
| templates, JS, CSS | superflus (par fichier) ou manquants | 17 | [CMD-15](audits/2026-12-11/cmd.md#cmd-15), [CMD-16](audits/2026-12-11/cmd.md#cmd-16), [CMD-17](audits/2026-12-11/cmd.md#cmd-17), [CMD-18](audits/2026-12-11/cmd.md#cmd-18), [CMD-19](audits/2026-12-11/cmd.md#cmd-19), [CMD-20](audits/2026-12-11/cmd.md#cmd-20), [CMD-21](audits/2026-12-11/cmd.md#cmd-21), [CMD-22](audits/2026-12-11/cmd.md#cmd-22), [CMD-23](audits/2026-12-11/cmd.md#cmd-23), [CMD-24](audits/2026-12-11/cmd.md#cmd-24), [CMD-25](audits/2026-12-11/cmd.md#cmd-25), [CMD-26](audits/2026-12-11/cmd.md#cmd-26), [CMD-27](audits/2026-12-11/cmd.md#cmd-27), [CMD-28](audits/2026-12-11/cmd.md#cmd-28), [CMD-29](audits/2026-12-11/cmd.md#cmd-29), [CMD-30](audits/2026-12-11/cmd.md#cmd-30), [CMD-31](audits/2026-12-11/cmd.md#cmd-31) |
| bin, tests, CI | faux ou périmés, sur une règle métier ou de sécurité | 2 | [CME-01](audits/2026-12-11/cme.md#cme-01), [CME-02](audits/2026-12-11/cme.md#cme-02) |
| bin, tests, CI | faux ou périmés | 18 | [CME-03](audits/2026-12-11/cme.md#cme-03), [CME-04](audits/2026-12-11/cme.md#cme-04), [CME-05](audits/2026-12-11/cme.md#cme-05), [CME-06](audits/2026-12-11/cme.md#cme-06), [CME-07](audits/2026-12-11/cme.md#cme-07), [CME-08](audits/2026-12-11/cme.md#cme-08), [CME-09](audits/2026-12-11/cme.md#cme-09), [CME-10](audits/2026-12-11/cme.md#cme-10), [CME-11](audits/2026-12-11/cme.md#cme-11), [CME-12](audits/2026-12-11/cme.md#cme-12), [CME-13](audits/2026-12-11/cme.md#cme-13), [CME-14](audits/2026-12-11/cme.md#cme-14), [CME-15](audits/2026-12-11/cme.md#cme-15), [CME-16](audits/2026-12-11/cme.md#cme-16), [CME-17](audits/2026-12-11/cme.md#cme-17), [CME-18](audits/2026-12-11/cme.md#cme-18), [CME-19](audits/2026-12-11/cme.md#cme-19), [CME-20](audits/2026-12-11/cme.md#cme-20) |
| bin, tests, CI | superflus (par fichier) ou manquants | 29 | [CME-21](audits/2026-12-11/cme.md#cme-21), [CME-22](audits/2026-12-11/cme.md#cme-22), [CME-23](audits/2026-12-11/cme.md#cme-23), [CME-24](audits/2026-12-11/cme.md#cme-24), [CME-25](audits/2026-12-11/cme.md#cme-25), [CME-26](audits/2026-12-11/cme.md#cme-26), [CME-27](audits/2026-12-11/cme.md#cme-27), [CME-28](audits/2026-12-11/cme.md#cme-28), [CME-29](audits/2026-12-11/cme.md#cme-29), [CME-30](audits/2026-12-11/cme.md#cme-30), [CME-31](audits/2026-12-11/cme.md#cme-31), [CME-32](audits/2026-12-11/cme.md#cme-32), [CME-33](audits/2026-12-11/cme.md#cme-33), [CME-34](audits/2026-12-11/cme.md#cme-34), [CME-35](audits/2026-12-11/cme.md#cme-35), [CME-36](audits/2026-12-11/cme.md#cme-36), [CME-37](audits/2026-12-11/cme.md#cme-37), [CME-38](audits/2026-12-11/cme.md#cme-38), [CME-39](audits/2026-12-11/cme.md#cme-39), [CME-40](audits/2026-12-11/cme.md#cme-40), [CME-41](audits/2026-12-11/cme.md#cme-41), [CME-42](audits/2026-12-11/cme.md#cme-42), [CME-43](audits/2026-12-11/cme.md#cme-43), [CME-44](audits/2026-12-11/cme.md#cme-44), [CME-45](audits/2026-12-11/cme.md#cme-45), [CME-46](audits/2026-12-11/cme.md#cme-46), [CME-47](audits/2026-12-11/cme.md#cme-47), [CME-48](audits/2026-12-11/cme.md#cme-48), [CME-49](audits/2026-12-11/cme.md#cme-49) |

## 7. Décisions à ne pas rouvrir

Arbitrages explicites, repris tels qu'écrits dans les archives et dans [AGENTS.md](../AGENTS.md). Une nouvelle décision de la mairie ou du DPO est nécessaire pour en changer.

| Sujet | Décision | Date, origine |
|---|---|---|
| Facturation | **Une facture par foyer et par mois** (`psc_invoices`, clé unique `parent_id, mois`), détail ventilé par enfant dans les lignes ; AGENTS.md est aligné sur le modèle réel. Aucun chantier de schéma ouvert : les règles §2.3 (auteur d'une réservation) et §2.4 (table de liaison responsable ↔ enfant) restent des cibles documentées, non implémentées. | 15/10/2026, PRA-01 ; AGENTS §2.1, §2.3, §2.4 |
| Connexion | **Les liens magiques ouvrent la session en un seul clic, sans page de confirmation**, et restent donc réutilisables pendant leur durée de vie (30 min par défaut, notifications 72 h) : fluidité sur mobile, mécanique sans mot de passe. Ne pas ajouter d'étape de confirmation ni d'usage unique sans nouvelle décision. Le login CSRF qui en découle est accepté. | 15/10/2026, SEC-04, SEC-08 ; AGENTS §7 |
| Factures émises | **Une facture émise n'est jamais réécrite ni supprimée**, même lors d'un effacement RGPD. Une rectification crée une nouvelle version (`-R2`…), l'ancienne reste archivée avec son PDF ; elle n'est déclenchée que par un changement de déclarations ou un tarif / statut daté dans le mois. Le PDF conservé garde l'identité sous laquelle il a été émis ; la ligne parent est anonymisée sur place. | 26/09/2026, P1-16 (validé par la facturation et la mairie), P1-09 ; AUDIT §2 |
| Conservation des factures | 10 ans révolus après la fin de l'année de facturation (10 ans minimum) ; purge quotidienne **désactivée par défaut**, activable dans Réglages › Confidentialité. | 15/10/2026, RGPD-08 |
| Règle de facturation d'une journée | Une journée complète (matin, midi, soir) est facturée au forfait ou au forfait sans repas, sans jamais dépasser la somme de ses créneaux ; sinon chaque créneau au tarif unitaire. S'applique aux factures non envoyées ; une facture envoyée n'est jamais rectifiée par le seul changement de règle (`psc_billing_rule_version` dans l'instantané). Montants calculés en **centimes entiers**. | 26/09/2026, P1-15, P1-16 ; AGENTS §4.1 |
| Choix des menus du fournisseur | La réponse au fournisseur est **son propre classeur, renvoyé rempli** : une croix dans la colonne « Enf » en face du plat retenu, un seul plat par catégorie et par jour (options et végétarien compris), rien dans la colonne « Ad », aucun accompagnement pour un plat complet, nom de l'établissement inscrit sur chaque feuille. **Les menus ne sont remplis qu'après l'envoi de la réponse** ; un menu déjà envoyé aux familles n'est jamais remplacé sans confirmation. Les menus des familles reprennent les cinq lignes telles quelles, avec le seul logo Bio. | 21/11/2026, mairie (photos des feuilles remplies à la main) |
| Types de plat des menus | Chaque plat d'un menu porte son type : **Entrée, Plat, Accompagnement, Fromage / Laitage, Dessert**. Le backoffice affiche **toujours les cinq champs** ; les familles (espace, page publique, tableau de bord, e-mail) voient le type à gauche du plat, **seulement pour les types renseignés**. Un champ accepte plusieurs plats, un par ligne. **Rien n'est deviné en base** pour les menus saisis avant les types : ils restent affichés sans type, et leurs lignes sont réparties dans l'ordre à la réouverture, à corriger par la mairie. Un classeur du fournisseur réinjecté sur un menu existant y écrit les types (menu non envoyé remplacé ; menu de même texte complété de ses types, envoyé ou non) ; un menu **déjà envoyé dont le texte diffère** reste soumis à la confirmation de la mairie. | 21/11/2026, mairie |
| Notes de changement du fournisseur | Le jour de repas concerné est **la date du nom du fichier** de la note. La lecture automatique n'est qu'une aide : les remplacements reconnus préremplissent le **menu du jour, que la mairie relit et corrige librement** à côté du texte de la note ; **rien n'est modifié sans son enregistrement**. **Aucun envoi automatique** aux familles quand la note corrige un menu déjà envoyé : la mairie renvoie le menu elle-même si elle le juge utile. Le fichier de la note n'est pas conservé, seul son texte l'est. | 21/11/2026, mairie |
| Cantine sans repas | **Seul mécanisme pour l'enfant allergique** : le statut « cantine sans repas » posé par la mairie, daté. Le texte libre des allergies est supprimé partout (migration 4.20.0 : tout texte converti en signalement, colonne supprimée), le rapprochement des allergies retiré ; la commande fournisseur ne dépend que de ce statut (ni repas ni goûter). La famille ne fournit qu'un signalement booléen, sans détail médical ; la mairie décide après échange oral. | 15/10/2026, RGPD-10 ; 24/09/2026, P1-06 |
| Purges RGPD | Un foyer sans enfant et sans activité depuis la durée de conservation des enfants est supprimé via `delete_family()` (anonymisé s'il reste des factures) ; une demande `pending` est purgée au bout de **180 jours** ; un enfant sans ligne d'année est purgé d'après sa date de création ; enfants sortis purgés 400 jours après la sortie ; échanges 395 jours ; journal d'audit 180, 365 ou 1 095 jours selon le niveau ; consultations mairie 365 jours. | 15/10/2026, RGPD-01 ; P2-08, P1-11 |
| Attestations d'assurance | Conservées jusqu'au 30 septembre qui suit la fin de leur année scolaire, puis supprimées (fichier et colonnes `assurance_*`) ; l'année active est toujours conservée. | 15/10/2026, RGPD-11 |
| Échanges par e-mail | Le texte des messages famille ↔ mairie n'est **pas recopié par défaut** dans les e-mails ; la mairie peut l'activer (Réglages › Notifications). | 15/10/2026, RGPD-12 |
| Diffusions | Lien de lecture d'un message valable 90 jours après l'envoi ; jeton retiré de l'URL ; stockage en clair accepté (n'ouvre aucune session). | 15/10/2026, RGPD-09 |
| Demandes d'inscription | Une nouvelle soumission ne modifie **jamais** une demande `pending` (réponse identique, la famille contacte la mairie) ; une demande `unverified` n'est plus réécrite, les anciennes ne sont supprimées qu'à la confirmation de la nouvelle. | 15/10/2026, SEC-01 |
| Second parent | Seule une session ouverte par l'adresse du titulaire peut changer l'e-mail du titulaire ; l'ancienne adresse reçoit un avis avec lien d'annulation ; l'identité de connexion est reportée dans le journal. Toutes les familles ont été déconnectées une fois au déploiement (SEC-07). | 15/10/2026, SEC-02, SEC-07 |
| Intervenants | Code d'accès d'au moins 8 caractères pour les codes créés ou modifiés ; les codes existants restent valides. Accès individuels et session expirante livrés ; les permissions par fonction sont mises de côté (P1-01). | 15/10/2026, SEC-03 ; 24/09/2026, P1-01 |
| Années scolaires | Une seule table d'année (schéma 4.15.0) ; un enfant décoché après une réinscription déjà envoyée **perd son inscription** à l'année suivante ; le statut de l'enfant est **porté par année**. | 25/09/2026, P2-08 |
| Mises à jour | Installation unique : la montée n'est garantie que depuis le schéma 4.15.0 (`MIN_UPGRADE_FROM`), aucune couche de compatibilité en deçà, aucune table supprimée. | 26/09/2026, CM-01 ; AGENTS §1 |
| Journal d'audit | `forget_family()` ne réécrit plus `resume` (résumés par identifiant, jamais par nom ou e-mail) ; seules `details`, `famille_id`, `enfant_id`, `ip` sont vidées, donc pas de rechaînage. `impersonations.expires_at` en UTC, comparé à `gmdate()`. | 15/10/2026, RGPD-04, PERF-05, PRA-14 |
| Documents déposés | Pas d'antivirus embarqué (filtre `psc_document_scan` pour en brancher un) ; les documents restent affichés dans le navigateur, pas forcés en téléchargement ; les PDF avec JavaScript, action de lancement ou fichier embarqué sont refusés, les formulaires XFA admis. | 24/09/2026, P2-03 |
| Performance | La génération des factures reste linéaire par famille (coût dominé par le PDF, régénération idempotente) ; l'écran Enfants n'est pas paginé à l'effectif d'une commune. | 24/09/2026, P2-09 |
| Courrier entrant | La réponse à un message par simple retour d'e-mail n'est pas envisagée. | 27/09/2026, pistes de l'audit du 06/09 |
| Règles métier | Confidentialité stricte entre responsables contrôlée côté serveur ; classes rattachées à une année scolaire avec promotion par mapping configurable ; personnes autorisées avec suppression logique et historique append-only ; calendrier zone C importé, corrections manuelles prioritaires. | AGENTS §2 |
