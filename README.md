# Périscolaire — inscriptions, planning et facturation dans WordPress

**Le périscolaire, sans tableaux à recroiser.**

Périscolaire centralise les inscriptions, le planning annuel, la cantine, les garderies, les présences et la facturation. Les familles gèrent leurs besoins en ligne ; la mairie, les intervenants et le fournisseur travaillent à partir des mêmes données.

[![Dernière version publiée](https://img.shields.io/github/v/release/eflye/wp-plugin-extrascolaire?label=version&color=24405C)](https://github.com/eflye/wp-plugin-extrascolaire/releases)
![WordPress 5.8+](https://img.shields.io/badge/WordPress-5.8%2B-21759B?logo=wordpress&logoColor=white)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)
[![Licence GPLv2+](https://img.shields.io/badge/licence-GPLv2%2B-E08A5F)](LICENSE)

![Planning annuel dans l’espace famille](docs/images/planning-famille.png)

## Un seul planning, cinq usages

La famille renseigne une fois le rythme habituel de chaque enfant, puis seulement les exceptions. Ce planning alimente ensuite :

- les listes d’enfants attendus ;
- le pointage des présences ;
- les commandes de repas et de goûters ;
- les exports du secrétariat ;
- les factures mensuelles.

Moins de fichiers à maintenir, moins de doubles saisies et une information cohérente du portail famille jusqu’à la facturation.

## Pensé pour chaque utilisateur

### Pour les familles

- Première inscription guidée en quatre étapes.
- Connexion par lien reçu par e-mail, sans compte WordPress ni mot de passe à retenir.
- Planning annuel par enfant, rythme récurrent et ajustements mois par mois.
- Estimation des montants pour le mois et l’année.
- Dépôt de l’assurance scolaire et suivi de sa validation.
- Menus, messages de la mairie, factures PDF, profil et documents au même endroit.
- Menu de la cantine reçu par e-mail, avec désinscription depuis le profil ou depuis l’e-mail.
- Thème encre ou thème clair, au choix, mémorisé sur l’appareil.
- Historique anonymisé des consultations de l’espace effectuées par la mairie.
- Gestion du second parent et des personnes autorisées à récupérer les enfants.
- Réinscription annuelle simplifiée pendant la campagne municipale.

Le menu de la cantine peut aussi être publié sur la page d’accueil du service et consulté sans connexion.

### Pour la mairie

- Tableau de bord avec les actions à traiter.
- Validation des demandes, des familles, des enfants et des assurances.
- Consultation temporaire du portail exact d’une famille, strictement en lecture seule.
- Années scolaires, vacances, jours fériés, fermetures et délai de modification configurables.
- Tarifs datés : un nouveau prix, ou le statut « cantine sans repas » d’un enfant, s’applique à partir d’une date, sans jamais modifier les jours précédents.
- Menus de cantine et commandes fournisseur calculées depuis le planning.
- Messages ciblés ou programmés, avec suivi de la première consultation.
- Factures PDF calculées jour par jour en centimes, rectifications versionnées (la version remise à la famille reste archivée), état des comptes et exports CSV ou ODS.
- Préparation des prélèvements SEPA au format bancaire `pain.008`.
- Passage d’année, proposition des nouvelles classes et campagne de réinscription.
- Journal d’audit des opérations sensibles : chaîne d’intégrité vérifiable, durées de conservation par niveau, export.
- Mises à jour conduites depuis le back office (**Périscolaire > Maintenance**), sans ligne de commande : adapté à un WordPress en conteneur.
- Menu d’administration classé par domaine (Cantine & garderie, Communication, Facturation, Familles, Administration), chaque agent ne voyant que ses habilitations.

![Tableau de bord de la mairie dans WordPress](docs/images/tableau-de-bord-mairie.png)

### Pour les intervenants

Un écran dédié, protégé par code et adapté au mobile, affiche les enfants attendus en garderie ou à la cantine. Les agents peuvent :

- pointer chaque enfant présent ou absent (il reste « à pointer » tant que rien n’est touché), ou toute la liste d’un geste avec « Tous présents » ;
- renseigner les heures d’arrivée et de départ ;
- consulter les régimes et les repas apportés (« midi sans repas ») ;
- vérifier les personnes autorisées à récupérer un enfant ;
- afficher à la demande les numéros des parents (« Contact d’urgence »), chaque consultation étant journalisée ;
- consulter la semaine courante et les huit suivantes.

<p align="center">
  <img src="docs/images/pointage-intervenants.png" alt="Pointage des présences sur mobile" width="430">
</p>

## Comment se déroule une année ?

1. **La mairie prépare le service** : année scolaire, calendrier, tarifs, documents et règles de validation.
2. **La famille s’inscrit** : elle confirme son adresse e-mail, puis la mairie accepte ou refuse sa demande.
3. **Chaque enfant complète son dossier** : l’assurance est déposée dans le portail, puis validée automatiquement ou par la mairie selon le réglage choisi.
4. **La famille construit son planning** : un rythme pour l’année, puis des exceptions en cas d’imprévu. Chaque modification est enregistrée immédiatement.
5. **La mairie exploite les mêmes données** : listes terrain, commande fournisseur, factures, exports et prélèvements.

Le service couvre aussi les fratries, les régimes alimentaires, les allergies, le « midi sans repas », les fermetures ponctuelles et les corrections faites par la mairie.

## Installation rapide

### Prérequis

- WordPress 5.8 ou plus récent ;
- PHP 7.4 ou plus récent, avec les extensions `mbstring` et `iconv` (l’activation est refusée sans elles) ;
- HTTPS et un transport d’e-mails fiable en production ;
- `ZipArchive` pour les exports ODS ;
- DOM/libxml pour l’export bancaire `pain.008` ;
- des tâches planifiées qui tournent : sur un site peu visité ou en conteneur, faire appeler `wp-cron.php` par l’hébergement (un avis du tableau de bord signale tout retard).

### Mise en route

1. Télécharger `periscolaire-registration-X.Y.Z.zip` et `SHA256SUMS` depuis les [versions publiées](https://github.com/eflye/wp-plugin-extrascolaire/releases), vérifier l’archive, puis l’installer depuis **Extensions > Ajouter une extension > Téléverser une extension**. Le serveur ne reçoit que cette archive, jamais le dépôt : voir [Déployer une nouvelle version](https://eflye.github.io/wp-plugin-extrascolaire/installation/deploiement-zip/).
2. Activer **Périscolaire — Inscriptions** dans WordPress.
3. Créer et activer l’année dans **Périscolaire > Année scolaire**, puis vérifier vacances, jours fériés, fermetures et préavis.
4. Compléter les tarifs (datés), coordonnées, e-mails, documents et informations SEPA dans **Périscolaire > Réglages**, et déclarer la clé de chiffrement des IBAN hors de la base (variable d’environnement ou `wp-config.php`) : voir [Clé de chiffrement des IBAN](https://eflye.github.io/wp-plugin-extrascolaire/installation/cle-chiffrement/).
5. Créer une page WordPress contenant le shortcode `[periscolaire_form]` et communiquer son URL aux familles.
6. Pour l’espace terrain, créer une seconde page avec `[periscolaire_sidscm]`, la sélectionner dans les réglages et créer une identité par intervenant, chacune avec son code individuel (8 caractères minimum).
7. Tester la réception des e-mails et la protection des documents avant d’ouvrir le service, en déroulant la [fiche de recette de l’hébergement](https://eflye.github.io/wp-plugin-extrascolaire/installation/fiche-recette-p1/).

## Confidentialité et sécurité

Le plugin conserve les données sur le site WordPress de la collectivité. Il comprend notamment :

- des liens de connexion temporaires dont les jetons sont stockés sous forme hachée ;
- des sessions révocables et des contrôles d’accès côté serveur ;
- un mode de consultation mairie lié à la session de l’agent, limité à 30 minutes et journalisé ;
- le chiffrement des IBAN au repos avec libsodium ou OpenSSL, avec une clé tenue hors de la base et une commande de rechiffrement ;
- le stockage des assurances et factures hors de la médiathèque publique ;
- la limitation des tentatives sur les formulaires publics ;
- un journal d’audit des opérations sensibles, sans donnée personnelle dans son fichier de secours, et purgé selon les durées choisies ;
- aucune ressource tierce chargée par les pages publiques et le portail (polices servies localement) ;
- des protections WordPress contre les requêtes non autorisées et les injections.

Ces mécanismes techniques ne remplacent pas le travail de la collectivité sur l’hébergement, l’information des familles, les durées de conservation et son registre de traitements.

Pendant une consultation mairie, les contrôles restent visibles mais sont désactivés et toute écriture est aussi refusée côté serveur. Ouvrir un message ne le marque pas comme lu par la famille. Les traces sont purgées après 365 jours ; la famille peut voir pendant douze mois une mention générique « La mairie », sans nom d’agent ni détail technique, si la transparence est activée.

## À savoir avant de l’adopter

Ce projet a été conçu pour le service de **Montgeroult–Courcelles**. Son fonctionnement actuel suit la semaine scolaire du lundi, mardi, jeudi et vendredi, importe le calendrier de la zone C et conserve encore quelques libellés propres au SIDSCM. Une adaptation est donc à prévoir pour un autre territoire ou une autre organisation scolaire.

L’interface est en français. Toutes les chaînes passent par le text domain `periscolaire-registration`, et l’archive embarque leur catalogue (`languages/periscolaire-registration.pot`) : une traduction compilée déposée dans `languages/` serait chargée.

Le plugin ne propose pas de paiement en ligne. Il génère les factures et prépare les fichiers de prélèvement, mais ne transmet aucun ordre à la banque. L’acceptation du règlement se fait par case à cocher horodatée, et la version exacte du texte approuvé (avec le PDF en ligne ce jour-là) est conservée ; ce n’est pas une signature électronique qualifiée.

## Documentation

- [Guide de la mairie (back office)](https://eflye.github.io/wp-plugin-extrascolaire/mairie/)
- [Guide des familles (espace familles)](https://eflye.github.io/wp-plugin-extrascolaire/familles/)
- [Déployer une nouvelle version (serveur de production)](https://eflye.github.io/wp-plugin-extrascolaire/installation/deploiement-zip/)
- [Notes de mise à jour (depuis une version antérieure)](https://eflye.github.io/wp-plugin-extrascolaire/installation/notes-mise-a-jour/)
- [Historique des versions](readme.txt)
- [Export des ordres de prélèvement SEPA](docs/export-pain008.md)
- [Développement local et tests](docs/developpement-local.md)
- [Instance de test auto-hébergée avec Docker](docs/self-hosting-docker.md) (pas pour la production)
- [Inventaire du schéma de données](docs/schema-inventory-2026-09-10.md) (état figé au 10/09/2026, schéma 4.5.0 ; le schéma courant est `Psc_Installer::DB_VERSION`, 4.25.0 au 21/11/2026, et chaque migration vit dans `includes/migrations/`)
- [Contrats d’une journée : présence, repas, facturation](docs/contrats-planning.md)
- [Filet de sécurité du refactoring](docs/refactoring-safety-net.md)
- [Feuille de route : ce qui reste ouvert](docs/feuille-de-route.md) (seule liste vivante) et [audits archivés](docs/audits/) (états figés)

<details>
<summary>Développer et tester localement</summary>

L’environnement de développement utilise WordPress, MySQL 8 et Mailpit avec Podman ; PHP et WP-CLI s’exécutent dans le conteneur (Composer n’y est pas installé : voir `docs/developpement-local.md`).

```bash
podman machine start
MAILPIT_ENABLED=true podman compose --profile mailpit up -d   # stack de travail, :8080
npm ci
npm run test:local:up    # stack de test jetable, :8081
npm run test:local       # suite Playwright sur la stack de test
```

Les tests de bout en bout écrasent la base qu’ils visent : `npm run test:local` les joue sur la stack de test, jamais sur la stack de travail. Vérifications, scripts `bin/verify-*.php` (nommés par domaine), catalogue de traduction (`bin/make-pot.sh`), PHPStan niveau 5 et publication d’une version : voir [Développement local et tests](docs/developpement-local.md).

</details>

## Licence

Périscolaire est distribué sous licence [GNU General Public License v2 ou ultérieure](LICENSE).
