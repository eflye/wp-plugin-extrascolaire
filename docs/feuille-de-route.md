# Feuille de route — ce qui reste ouvert

**Rôle de ce fichier :** la seule liste vivante de ce qui reste à faire sur le plugin. Elle reprend fidèlement les points restés ouverts, partiels, mis de côté ou en risque accepté des campagnes d'audit archivées dans [`docs/audits/`](audits/), plus les points de l'audit du 27/10/2026 et le backlog de l'audit du 11/12/2026.

**Date :** 13/12/2026 (plugin 5.53.0, schéma 4.26.0).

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

**Progression au 13/12/2026**

| Catégorie | Constats | Traités | Restants | Où |
|---|---|---|---|---|
| Incohérences fonctionnelles (dont le critique, RES-01) | 144 | 144 | 0 | — |
| Sécurité (dont SAU-13, commentaire relevé par l'audit sécurité) | 25 | 24 | 1 | 6.3, 6.5 |
| Données personnelles | 13 | 10 | 3 | 6.3, 6.5 |
| Redondances | 34 | 34 | 0 | — |
| Code mort | 17 | 17 | 0 | — |
| Outillage | 11 | 11 | 0 | — |
| Commentaires | 177 | 176 | 1 | 6.6 |
| **Total** | **421** | **416** | **5** | |

Restent sur le code 5 constats, aucun de gravité haute. Les factorisations transverses RED-09, RED-11 et RED-12 sont faites le 13/12/2026 ; restes assumés : le paramètre psc_msg des liens de lecture déjà envoyés par e-mail garde son nom, les redirections avec ancre et celles du portail ne passent pas par redirect(), syncAddress, svcLabel et le formatage des dates restent en double entre écrans aux sources différentes (INT-13, RED-08 et RED-15 corrigés, OUT-12 clos sans changement : le zip du thème garde son nom, arbitrages du 13/12/2026). Le 13/12/2026 au soir, neuf constats sont corrigés selon les arbitrages de l'utilisateur (SAU-02, SAU-10, SAC-02, SDO-09, ANN-17, COH-11, MEN-13, RGP-14, COM-10) ; SLI-08 est clos sans correction : l'historique git n'est pas réécrit, risque accepté. SAC-01 (gravité haute, avec ses doublons INT-01 et SAU-01) est corrigé le 13/12/2026 : hors déverrouillage, l'écran des intervenants n'accepte plus que la session. Le 13/12/2026, 77 constats de sécurité, de données personnelles, de redondance, de code mort et d'outillage sont aussi corrigés ; ceux qui restent attendent une décision (marqués « partiel, décision en attente » ou listés en 6.5), le DPO ou la mairie, ou un lot dédié après intégration (RED-09, RED-11, RED-12 : factorisations transverses).

**Incohérences, traitées les 12 et 13/12/2026** (PR #124 pour RES-01, publié en 5.46.1 ; PR #127 pour les 143 autres) : 120 corrigées directement, OUT-13 (P3-02, section 3) et les 22 qui demandaient un arbitrage, implémentées selon les décisions du 12/12/2026 (FAM-01 clos sans reprise de données, faute d'usage réel en production ; schéma 4.26.0).

**Ordre conseillé pour la suite.** La décision sur PHPCS (CME-27), le contraste du gabarit d'e-mail et le helper de connexion des tests (6.7) ; le reste attend le DPO ou la mairie.

**Après le correctif de RES-01** (5.46.1 ou suivante) : sur une installation passée par la 5.39.0 à 5.46.0, un enregistrement de l'écran « Présences déclarées » a pu écrire des retraits de garderie et de cantine sur des journées au forfait. Ils restent en base : à repérer (exceptions `GM`, `CANT`, `GS` à 0 sur un jour où le forfait est déclaré, créées à la date d'une correction de la mairie dans le journal d'audit) et à faire confirmer par la mairie avant suppression. Sans objet tant que la production n'a pas d'usage réel (constat du 12/12/2026). Qui débloque : exploitation, mairie.

### 6.2 Défauts de gravité haute

Aucun : SAC-01, le dernier, est corrigé (13/12/2026).

### 6.3 Sécurité et données personnelles, gravité moyenne

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [RGP-02](audits/2026-12-11/rgp.md#rgp-02) | Export RGPD incomplet : colonnes personnelles absentes (demandes d'inscription, profil, scolarité, journal d'audit) *(vu aussi en [SDO-07](audits/2026-12-11/sdo.md#sdo-07))* | M | confirmé | DPO, puis développement | ouvert |
| [SAC-04](audits/2026-12-11/sac.md#sac-04) | La validation d'une demande réécrit un foyer existant retrouvé par l'adresse de son second parent | M | confirmé | mairie, puis développement | ouvert |
| [SDO-01](audits/2026-12-11/sdo.md#sdo-01) | Pièces jointes des diffusions stockées dans la médiathèque publique, y compris pour un envoi ciblé sur des familles *(vu aussi en [SFI-04](audits/2026-12-11/sfi.md#sfi-04))* | M | confirmé | DPO, puis développement | ouvert |
| [SDO-02](audits/2026-12-11/sdo.md#sdo-02) | Accès de la mairie aux données d'enfants non journalisés : écrans de lecture et export CSV du planning | M | confirmé | DPO, puis développement | ouvert |

### 6.4 Incohérences fonctionnelles et dette, gravité moyenne

**Espace familles**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|

**E-mails, diffusions, échanges**

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|

### 6.5 Nettoyage, gravité basse

Un lot par domaine et par nature. Chaque référence renvoie au détail (emplacements, preuve, correction proposée). Les constats de qualité de ce lot n'ont pas été contre-vérifiés ; ceux de sécurité l'ont été.

| Domaine | Nature | Nombre | Effort (S / M / L) | Références |
|---|---|---|---|---|

### 6.6 Commentaires

Passage du 14/12/2026 sur les 177 constats : 151 commentaires corrigés ou supprimés, 23 déjà réglés par les versions 5.46.1 à 5.51.0, 1 infondé (CME-11). Restent deux constats qu'un commentaire ne peut pas régler ; CME-23 (code mort) est retiré le 15/12/2026 :

| Réf. | Constat | Effort | Vérification | Qui débloque | Statut |
|---|---|---|---|---|---|
| [CME-27](audits/2026-12-11/cme.md#cme-27) | 126 annotations `phpcs:ignore` (bin, includes, templates) alors qu'aucun PHPCS n'est installé ni lancé en CI : brancher PHPCS/WPCS ou retirer toutes les annotations | M | CI | décision d'outillage | ouvert |

### 6.7 Relevés du passage sur les commentaires

Défauts constatés en relisant le code, hors du périmètre des commentaires (non contre-vérifiés). Le 15/12/2026 sont corrigés : le ciblage des messages par service (règle du planning), les deux modales d'administration (PscDialog), l'erreur du lien de connexion (bandeau persistant), les commentaires restants, le texte de console et, avec FAM-14, la relecture des demandes antérieures. Restent :

| Sujet | Constat | Qui débloque |
|---|---|---|
| Contraste des e-mails | Le gabarit d'e-mail (aperçu du fournisseur) utilise #e08a5f et #8b8279 sur blanc, sous le seuil AA ; le test de la popin d'envoi l'exclut désormais de l'analyse axe | développement |
| Tests | `loginAsAdmin` recopié dans 19 specs perd parfois le mot de passe (échec aléatoire) : un helper commun qui attend une page de connexion stable | développement |
| Message « cantine » | Les enfants « cantine sans repas » sont exclus du ciblage d'un message « cantine », sur les jours restants de l'année : à confirmer par la mairie (une fermeture du midi les concerne aussi) | mairie |
| Valeurs non justifiées | Plafond de 100 000 centimes des tarifs et horizon de 8 semaines de l'écran des intervenants : raison à documenter | mairie |
| Schéma | Aucune contrainte en base sur `service` et `service_code` ; la validation repose sur les chemins d'écriture | décision de schéma |

### 6.8 Réactivité (mesures du 15/12/2026)

Mesures « avant » et « après » sur la stack `bin/perf-stack.sh` (500 foyers, serveur bridé à 2 CPU ; méthode dans `docs/performance.md`). Livrés en 5.53.0 : palette de commandes retirée des écrans de l'extension, police unique préchargée, planning optimiste, calculs du portail mutualisés, contrôle de schéma espacé, lectures groupées. Restent, mesurés mais non traités car peu sensibles à l'échelle de Montgeroult (~50 foyers) :

| Sujet | Mesure (500 foyers) | Piste |
|---|---|---|
| État des comptes | 148 ms, tout affiché d'un bloc | pagination, totaux calculés en SQL |
| Calendrier de la mairie | 129 ms, recalcul complet à chaque affichage | effectifs en cache invalidé à chaque écriture |
| Données de la semaine des intervenants | ~100 ms | réutiliser ce cache |
| Feuilles de style du portail | 9 feuilles bloquantes | regroupement (−0,5 s de premier affichage en 3G, HTTP/1.1) |
| Verrou du journal d'audit | sans effet à 100 familles, attente sous saturation | écriture différée |
| Portail | tous les onglets calculent encore le récapitulatif annuel | calcul limité à l'onglet affiché |
| Thème non mis à jour | thème 1.3.0 : police déclarée deux fois, pas de préchargement | déployer le thème 1.3.1 avec l'extension |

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
