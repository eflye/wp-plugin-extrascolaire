# Notes de mise à jour

## Objectif

Passer d'une version antérieure à la version courante (schéma de base 4.26.0), en une seule fois depuis la **5.28.0 ou plus récente** : inutile d'installer les versions intermédiaires. Depuis une version plus ancienne (schéma antérieur à 4.15.0), installez d'abord la **5.32.1**, la dernière à porter ces migrations, puis la version courante ; sinon la page **Maintenance** signale que la base est trop ancienne et rien n'est modifié. Depuis 5.28.0, tout se fait **depuis le backoffice**, dans **Périscolaire › Maintenance**, sans ligne de commande : c'est la méthode adaptée à un WordPress en conteneur. Les commandes WP-CLI restent possibles ; elles sont indiquées en encadré.

## Ce qui change entre 5.33 et 5.55.1

- **E-mails plus lisibles** (5.55.1) : pas de changement de schéma ni de manipulation ; le thème reste en 1.3.1. Les textes gris et orange des e-mails sont plus contrastés.
- **Confirmation du récapitulatif** (5.55.0) : pas de changement de schéma ni de manipulation ; le thème reste en 1.3.1. Le bouton « Valider et recevoir mon planning » demande confirmation avant d'envoyer l'e-mail.
- **Bascule automatique au forfait** (5.54.0) : pas de changement de schéma ni de manipulation ; le thème reste en 1.3.1. Matin, cantine et soir cochés ensemble sur le Planning passent au forfait, avec un message.
- **Planning, forfait sur un jour du rythme** (5.53.2) : pas de changement de schéma ni de manipulation ; le thème reste en 1.3.1. Cocher le forfait vide le matin, la cantine et le soir du jour, même s'ils viennent du rythme habituel.
- **Planning, jour au forfait** (5.53.1) : pas de changement de schéma ni de manipulation ; le thème reste en 1.3.1. Cocher un service un jour au forfait le choisit seul et retire le forfait ce jour-là.
- **Réactivité** (5.53.0) : pas de changement de schéma. **Installez le thème Montgeroult Familles 1.3.1 en même temps que l'extension** : sans lui, la police reste déclarée deux fois et la page du portail continue de « sauter » au chargement sur téléphone. Sur les écrans de l'extension, la palette de commandes de WordPress (Ctrl+K) n'apparaît plus ; c'est voulu.
- **Ciblage des messages, accessibilité et dépôt d'assurance hérité** (5.52.0) : pas de changement de schéma. Un message adressé à « Un service » ne part qu'aux familles dont un enfant est réellement attendu à ce service d'ici la fin de l'année ; pour la cantine, les enfants « cantine sans repas » ne sont plus comptés. Après la première nuit, une entrée « Purge » peut apparaître au journal si des justificatifs de l'ancienne zone d'attente restaient sur le serveur : c'est attendu.
- **Factorisations internes** (5.51.0) : pas de changement de schéma ni de manipulation particulière ; le thème reste en 1.3.0. Seul changement visible : une action d'administration refusée faute de droits affiche « Vous n'avez pas les droits nécessaires. ».
- **Bascule des espaces et format des montants** (5.50.0) : pas de changement de schéma. **Installez le thème Montgeroult Familles 1.3.0 en même temps que l'extension** : la bascule Espace familles / Espace intervenants est désormais affichée par l'extension, et l'ancien thème afficherait le bandeau des visiteurs en double. Sans le modèle de page « Espace Familles », le bandeau s'affiche en haut du formulaire. Tous les montants s'écrivent « 1 234,50 € » ; les factures déjà émises ne changent pas. Après la mise à jour, ouvrez la page famille sans être connecté et vérifiez qu'un seul bandeau apparaît.
- **Arbitrages de l'audit du 11/12/2026** (5.49.0) : pas de changement de schéma.
    - **Écran des intervenants, fin du code partagé** : **Avant d'installer cette version, créez un intervenant nommé pour chaque agent** dans **Périscolaire › Réglages**, rubrique **Listes intervenantes SIDSCM**, et communiquez-lui son code : l'ancien code partagé n'ouvre plus l'écran, et sans intervenant actif personne ne peut pointer les présences. **Périscolaire › Maintenance** signale à l'étape des réglages l'absence d'intervenant actif. Une session d'intervenant dure désormais au plus 12 heures depuis le déverrouillage : les agents ressaisissent leur code une fois après la mise à jour. Les codes erronés bloquent désormais un intervenant depuis une connexion (10 par heure) avant de le bloquer partout (50 par heure) ; chaque blocage est inscrit au journal d'audit et se lève depuis la même rubrique (**Lever le blocage**), cf. [Écran des intervenants](../gestion-quotidienne/ecran-intervenants.md#debloquer-un-intervenant).
    - **Inscription et lien de connexion** : le lien de connexion et l'e-mail de confirmation d'une demande partent juste après la réponse affichée, sans tâche planifiée. Après la mise à jour, demandez un lien depuis la page d'accueil : il doit arriver en quelques secondes, sans que la page l'attende. Une adresse de second parent déjà utilisée par un autre foyer n'est plus refusée au formulaire : la demande arrive à la mairie, qui voit le conflit sur l'écran **Demandes d'inscription** ; la validation reste refusée tant qu'il dure (contactez la famille, puis refusez la demande ou créez le foyer depuis **Familles** avec une autre adresse).
    - **Années scolaires** : le mois d'août appartient partout à l'année qui commence. Aucune action : les années existantes, leurs dates et les inscriptions ne changent pas.
    - **Messages aux familles** : les e-mails passent par la file d'envoi suivie ; un message en cours d'envoi au moment de la mise à jour est repris par la tâche `psc_envois_reprise` (toutes les 15 minutes), sans doublon. Comme pour les menus, l'envoi dépend des tâches planifiées de WordPress.
    - **Journal d'audit** : l'alerte de santé peut apparaître juste après la mise à jour si des écritures ont eu lieu sans verrou de chaînage : vérifiez la chaîne (section Intégrité), puis cliquez sur **Remettre le compteur à zéro**.
- **Sécurité et nettoyage de l'audit du 11/12/2026** (5.48.0) : pas de changement de schéma. Désactiver une famille ferme désormais ses sessions et ses liens de connexion ; la déconnexion du portail passe par un bouton. Après la mise à jour, vérifiez dans **Périscolaire › Maintenance** que l'étape des réglages ne signale pas de limitation de fréquence coupée. Détail dans le journal de `readme.txt`.
- **Incohérences de l'audit du 11/12/2026** (5.47.0) : schéma **4.26.0**, mise à jour automatique à l'installation. Après la mise à jour, contrôlez dans **Réglages › Général** le titre du site, désormais affiché en tête des e-mails. Changements visibles : une famille désactivée reste facturée et ses repas commandés ; une facture en prélèvement n'est « payée » dans l'état des comptes qu'après son export pain.008 ; un foyer ne passe plus en prélèvement sans mandat ; le passage d'année n'inscrit que les enfants confirmés pendant la campagne de réinscription, à lancer avant ; le second parent reçoit les diffusions et les avis de fermeture. Détail dans le journal de `readme.txt`.
- **Correction des présences par la mairie** (5.46.1) : aucun changement de schéma ni de données, aucun réglage à faire. Enregistrer l'écran **Périscolaire › Présences déclarées** ne retire plus la garderie et la cantine des journées au forfait. Si cet écran a été enregistré depuis la 5.39.0 pour une famille qui a des journées au forfait, contrôlez ces journées dans le même écran après la mise à jour : si la garderie du matin, la cantine et la garderie du soir y sont décochées alors que la famille ne les avait pas retirées, cochez-les et enregistrez, elles redeviennent couvertes par le forfait.
- **Copies à la mairie** (5.46.0) : aucun changement de schéma ni de données. Rien ne change tant que vous ne réglez rien. Pour mettre la mairie en copie de la réponse aux choix de menus, indiquez une adresse dans **Périscolaire › Commande fournisseur**, onglet **Réglages**, champ **Copie à la mairie**. Pour recevoir un exemplaire du menu de la semaine et des messages aux familles, cochez les deux cases correspondantes dans **Périscolaire › Réglages**, rubrique **Notifications**, et vérifiez l'**Adresse de la mairie** juste en dessous.
- **Mots du fournisseur remplacés par leur icône, mention VBF** (5.45.0) : aucun changement de schéma ni de données, aucun réglage à faire. Les mots génériques du fichier du fournisseur (« HVE », « MSC », « COMMERCE EQUITABLE », « LOCAL »…) sont retirés du nom des plats et remplacés par l'icône de leur mention ; « VBF » porte le logo Viande Bovine Française, cf. [Choix des menus du fournisseur](../gestion-quotidienne/choix-menus-fournisseur.md). **Remplissez à nouveau les menus des semaines à venir depuis Choix fournisseur** pour qu'ils en profitent. Vérifiez auprès du fournisseur que la mairie peut reproduire le logo Viande Bovine Française sur ses menus.
- **Affiche du menu sans « Bon appétit ! »** (5.44.1) : aucun changement de schéma ni de données, aucun réglage à faire. Le bas de l'affiche ne porte plus que la légende des mentions.
- **Mentions du fournisseur sur les plats** (5.44.0) : aucun changement de schéma ni de données, aucun réglage à faire. Les plats peuvent porter sept mentions cumulables (bio, durable et de qualité, local, élaboré en cuisine, cru de saison, végétarien, contient du porc), lues sur les pictogrammes du fichier du fournisseur ou saisies par mot-clé, cf. [Menus de cantine](../gestion-quotidienne/menus-cantine.md). Le logo Label Rouge est remplacé par l'icône « Produit durable et de qualité » sur les plats saisis avec deux étoiles. Les menus déjà remplis depuis un fichier du fournisseur ne gagnent pas leurs mentions seuls : **redéposez le fichier dans Choix fournisseur, puis remplissez à nouveau les menus des semaines à venir**.
- **Affiche A4 du menu de la semaine** (5.43.0) : aucun changement de schéma ni de données, aucun réglage à faire. Sur **Périscolaire › Menus**, chaque menu enregistré porte un bouton **Imprimer l'affiche**, et un nouvel onglet **Imprimer** ouvre les affiches d'une période, cf. [Menus de cantine](../gestion-quotidienne/menus-cantine.md). Faites un essai sur l'imprimante de la mairie : le cadre de l'affiche est à 3 mm du bord de la feuille, et certaines imprimantes ne l'impriment pas en entier sans l'option « Ajuster à la page ».
- **Choix des menus du fournisseur en grille** (5.42.1) : aucun changement de schéma ni de données, aucun réglage à faire. L'onglet **Choix fournisseur** de **Périscolaire › Menus** reprend la présentation du fichier du fournisseur (une couleur par jour, une case par plat à cliquer), cf. [Choix des menus du fournisseur](../gestion-quotidienne/choix-menus-fournisseur.md). Les choix déjà enregistrés sont conservés.
- **Types de plat des menus, schéma 4.25.0** (5.42.0) : quatre colonnes ajoutées à la table des menus, aucune donnée existante modifiée. Sur **Périscolaire › Menus**, chaque jour se saisit désormais en cinq champs (**Entrée**, **Plat**, **Accompagnement**, **Fromage / Laitage**, **Dessert**) et les familles voient le type devant chaque plat, cf. [Menus de cantine](../gestion-quotidienne/menus-cantine.md). Les menus déjà enregistrés restent affichés sans type : **rouvrez les menus des semaines à venir, vérifiez la répartition des plats dans les cinq champs et enregistrez-les** pour que les types apparaissent. Aucun réglage à faire.
- **Notes de changement du fournisseur, schéma 4.24.0** (5.41.0) : une table ajoutée, aucune donnée existante modifiée. La page **Périscolaire › Menus** gagne un troisième onglet, **Notes du fournisseur**, cf. [Notes de changement du fournisseur](../gestion-quotidienne/notes-changement-fournisseur.md) : vous y déposez la note Word (`.docx`) du fournisseur, sans la renommer, puis vous relisez et enregistrez le menu corrigé proposé. Aucun réglage à faire et aucun e-mail envoyé aux familles par cet écran. Les extensions PHP Zip et DOM sont nécessaires à la lecture du fichier, comme pour le choix des menus.
- **Choix des menus du fournisseur, schéma 4.23.0** (5.40.0) : une table ajoutée, aucune donnée existante modifiée. La page **Périscolaire › Menus** a désormais deux onglets : **Menus de la semaine** (l'écran habituel) et **Choix fournisseur**, cf. [Choix des menus du fournisseur](../gestion-quotidienne/choix-menus-fournisseur.md). Avant le premier usage, vérifiez dans **Commande fournisseur › Réglages** l'**Adresse du fournisseur** et le **Nom de l'établissement** (« Montgeroult / Courcelles 95 » par défaut), et relisez le modèle d'e-mail **Réponse au fournisseur (choix des menus)**. Les extensions PHP Zip et DOM sont nécessaires à la lecture du fichier ; à défaut, l'onglet le signale au dépôt.
- **Correction manuelle des présences rétablie** (5.39.0) : sur **Périscolaire › Présences déclarées** (l'écran que le journal des modifications nomme « Inscriptions »), cocher ou décocher une prestation pour un enfant puis **Enregistrer et notifier la famille** n'enregistrait rien depuis la 5.0.0, sans message d'erreur. **Après la mise à jour, vérifiez les corrections faites par cet écran depuis la rentrée** : elles n'ont pas été enregistrées, et sont donc absentes du planning, des listes des intervenants, de la commande fournisseur et des factures. Refaites-les ; une facture déjà envoyée dont le calcul change est rectifiée à sa prochaine génération, avec archivage de la version remise à la famille (voir [Factures PDF](../facturation/factures-pdf.md)).
- **Aucun changement de schéma** en 5.39.0 : l'étape **2. Base de données** de **Périscolaire › Maintenance** reste à **4.22.0**. Si la version installée est la 5.38.1, réinstaller l'archive précédente suffit pour revenir en arrière.
- **Catalogue de traduction** (5.39.0) : l'archive contient désormais `languages/periscolaire-registration.pot`, le catalogue des chaînes de l'extension. Rien à faire ; une traduction compilée (`.mo`) déposée dans `languages/` serait chargée.
- **Accessibilité** (5.39.0) : légendes et en-têtes sur tous les tableaux, noms accessibles alignés sur le texte visible. Aucun réglage.
- **Menu Périscolaire classé par domaine** (5.38.1) : Tableau de bord, puis les sections **Cantine & garderie**, **Communication**, **Facturation**, **Familles** et **Administration**. La section « À traiter » disparaît (son ancien lien mène au tableau de bord) et **Familles** devient **Fiches familles**. Les adresses des écrans et les habilitations ne changent pas : les favoris restent valables.
- **Pointage à trois états, schéma 4.22.0** (5.38.0) : la présence pointée par les intervenants accepte l'état « à pointer » ; les pointages existants sont conservés tels quels. Chaque enfant part désormais « à pointer » au lieu d'être présent par défaut : prévenez les intervenants, cf. [Écran des intervenants](../gestion-quotidienne/ecran-intervenants.md).
- **Menus par e-mail et contact d'urgence, schéma 4.21.0** (5.37.0) : une colonne ajoutée à la table des familles. Toutes les familles restent abonnées au menu par e-mail ; elles se désabonnent depuis **Mon profil** ou par le lien en bas de l'e-mail, et la page **Menus** indique combien de familles recevront l'envoi. Sur l'écran des intervenants, le bouton **Contact d'urgence** affiche les numéros des parents et inscrit chaque consultation au **Journal d'audit**.
- **Thème Clair du portail famille** (5.36.0) : bouton soleil/lune dans le bandeau. **Mettez à jour le thème du site** (archive `montgeroult-familles-X.Y.Z.zip`, version 1.2.0 ou plus récente) : sans lui, le bouton s'affiche en haut du contenu au lieu du bandeau.
- **Jetons de connexion et habilitations par domaine, schéma 4.19.0 puis 4.20.0** (5.34.0, 5.35.0) : voir ci-dessous, et le journal des modifications de `readme.txt`. Après la 5.35.0, toutes les familles se reconnectent une fois.

## Ce qui change entre 5.28 et 5.32

- **Polices** (5.28.1) : servies par le site lui-même, plus aucun appel à Google Fonts.
- **Facturation d'une journée** (5.29.0) : une journée complète est facturée au prix du forfait, sans jamais dépasser la somme de ses prestations ; plus de cumul forfait + garderies. Les factures déjà envoyées ne changent pas. **Vérifiez le tarif du forfait sans repas** : avec la valeur par défaut, il coûte plus que ses prestations et ne s'applique jamais (voir [Services et tarifs](../configuration/services-tarifs.md)).
- **Annulation de la cantine d'une classe** (5.30.0) : les enfants au forfait sont concernés comme les autres. Les avis de fermeture listent les prestations de chaque enfant (5.30.0, 5.31.0).
- **Montants calculés en centimes** (5.32.1) : pas de migration, les factures existantes ne changent pas.

- **Journal d'audit, schéma 4.16.0 :** deux colonnes ajoutées au journal, calculées automatiquement à la mise à jour, sans toucher aux lignes existantes. Une ligne dont la durée de conservation est dépassée voit désormais son contenu effacé même si des lignes plus anciennes sont conservées plus longtemps.
- **Tâches planifiées :** un avis rouge sur le tableau de bord signale un WP-Cron à l'arrêt. S'il apparaît, suivez [Tâches planifiées](taches-planifiees.md#alerte-de-retard).
- **Tarifs et statut « cantine sans repas » datés, schéma 4.17.0 :** la grille de tarifs en place devient le premier tarif de chaque prestation, à compter de la première rentrée enregistrée, et chaque enfant signalé « cantine sans repas » l'est depuis cette même date. Les montants des factures existantes ne changent pas. Ensuite, un changement de prix ou de statut se fait **à partir d'une date** : voir [Services et tarifs](../configuration/services-tarifs.md) et [Régimes alimentaires](../configuration/regimes-alimentaires.md).
- **Versions des règlements approuvés, schéma 4.18.0 :** chaque acceptation enregistre désormais la version du règlement affichée (texte et PDF). Les acceptations antérieures apparaissent « antérieures au suivi des versions ». Le texte du règlement de prélèvement est désormais le même à l'inscription et dans **Mon profil**, et la réinscription affiche le règlement intérieur.
- **Texte des allergies supprimé, schéma 4.20.0 :** chaque enfant dont la fiche portait une description d'allergie reçoit d'abord le signalement alimentaire, puis la description et la date de consentement associée sont supprimées (aussi dans les demandes d'inscription conservées). Un index est ajouté au journal d'audit. Après la mise à jour, activez **Cantine sans repas** pour les enfants qui apportent leur plat. Les nouvelles purges (attestations d'assurance des années terminées, foyers sans enfant, demandes en attente) s'exécutent dès la première nuit : consultez d'abord leur volume en simulation.
- **Réponse directe aux échanges, schéma 4.19.0 :** une table de jetons de connexion est ajoutée, vide. L'e-mail « nouveau message de la mairie » contient désormais le texte du message et un bouton qui connecte la famille sur la conversation pendant 72 heures ; l'e-mail à la mairie contient le texte de la famille. Si vous aviez personnalisé les deux modèles **Échange famille**, relisez-les dans **Modèles d'e-mails** : le texte et le bouton sont ajoutés sous votre introduction, qui ne doit plus inviter à se connecter. Pour ne pas recopier le texte, décochez **Texte des messages dans les e-mails** dans **Réglages**.

## Avant de commencer

- Un compte administrateur WordPress (capacité de configuration du périscolaire).
- Un accès à l'hôte des conteneurs pour la sauvegarde et, à l'étape 5, pour déclarer une variable d'environnement.
- Un créneau calme : hors réinscription et hors facturation.
- Un coffre de mots de passe pour la clé de chiffrement.

## Étapes

1. **Sauvegardez**, depuis l'hôte des conteneurs :

    - la base de données, par exemple `docker exec <conteneur-mysql> sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction <base>' > avant-mise-a-jour.sql` (`podman` à la place de `docker` selon votre installation) ;
    - le dossier privé des documents : son chemin est affiché à l'étape 1 de **Périscolaire › Maintenance** ; dans un conteneur, il se trouve en général dans le volume de WordPress ;
    - le fichier `wp-config.php` et le `docker-compose.yml`.

    Vérifiez que le dump s'ouvre.

2. **Téléchargez et vérifiez l'archive.** Sur la page de la Release, téléchargez `periscolaire-registration-X.Y.Z.zip` et `SHA256SUMS`, puis sur votre poste : `sha256sum -c SHA256SUMS --ignore-missing` (sous macOS : `shasum -a 256 -c SHA256SUMS`). Le résultat doit être `OK`.

3. **Installez** depuis **Extensions › Ajouter une extension › Téléverser une extension**, puis confirmez le remplacement de la version installée. Ne supprimez pas l'extension avant.

4. **Ouvrez Périscolaire › Maintenance.** La mise à jour de la base se fait au premier affichage du backoffice. La page présente cinq étapes, chacune avec son état (**Fait**, **À faire** ou **Bloquant**) :

    - **1. Sauvegarde** : cochez la case une fois l'étape 1 ci-dessus réalisée, puis cliquez sur **Confirmer la sauvegarde**.
    - **2. Base de données** : l'état doit être **Fait**, avec le schéma **4.26.0** (versions 5.47.0 à 5.55.1 ; 4.25.0 de 5.42.0 à 5.46.1, 4.24.0 en 5.41.0, 4.23.0 en 5.40.0, 4.22.0 de 5.38.0 à 5.39.1, 4.18.0 en 5.32, 4.20.0 en 5.35). Les migrations s'enchaînent seules, dans l'ordre. S'il est **Bloquant**, le motif est affiché : cliquez sur **Relancer la mise à jour de la base** une fois la cause levée ; les étapes réussies sont conservées, rien n'est perdu.

5. **Sortez la clé de chiffrement de la base** (étape **3. Clé de chiffrement des IBAN** de la page) :

    1. Cliquez sur **Générer une clé**. Copiez-la immédiatement dans votre coffre : elle n'est affichée qu'une fois et n'est enregistrée nulle part.
    2. Ajoutez-la au service WordPress de votre `docker-compose.yml`, puis recréez le conteneur (`docker compose up -d`) :

        ```yaml
        environment:
          PSC_ENCRYPTION_KEY: "la-clé-générée"
        ```

        Sans conteneur, ajoutez plutôt la ligne `define( 'PSC_ENCRYPTION_KEY', '…' );` affichée dans `wp-config.php`.

    3. Revenez sur **Maintenance** : l'étape indique que la clé est la variable d'environnement. Cliquez sur **Rechiffrer avec la nouvelle clé**. L'état passe à **Fait** quand plus aucun IBAN n'utilise l'ancienne clé.

6. **Renseignez les nouveautés** (étape **4. Nouveaux réglages**) : chaque point à faire porte un lien **Ouvrir**. Le responsable du traitement se renseigne dans **Réglages › Confidentialité**, les intervenants dans **Réglages › Listes intervenantes SIDSCM**. Après relecture des modèles d'e-mails, cliquez sur **J'ai relu les modèles d'e-mails**.

7. **Recettez** (étape **5. Recette**) : cochez chaque point après l'avoir constaté sur une famille de test, puis **Enregistrer la recette**. L'auteur et la date de chaque point sont conservés.

8. **Terminez.** Quand les cinq étapes sont **Fait**, le rappel disparaît du tableau de bord. Faites une nouvelle sauvegarde, puis protégez ou supprimez les dumps antérieurs : ils contiennent l'ancienne clé.

!!! note "Avec WP-CLI"
    Les étapes de la clé existent aussi en ligne de commande : `wp psc chiffrement statut`, `generer-cle`, `rechiffrer`. Voir [Clé de chiffrement des IBAN](cle-chiffrement.md).

!!! warning "Retour arrière"
    Le schéma de la base ayant changé, réinstaller l'ancienne archive ne suffit pas. Restaurez le dump de l'étape 1 et le dossier privé, retirez la variable `PSC_ENCRYPTION_KEY` si vous l'aviez ajoutée après ce dump, puis réinstallez l'ancienne archive. Les saisies faites depuis la sauvegarde sont perdues.

## Résultat attendu

Les cinq étapes de **Périscolaire › Maintenance** sont **Fait** : base au schéma 4.25.0, clé des IBAN hors de la base, nouveaux réglages renseignés, recette signée. Aucun avis « tâches planifiées » ne s'affiche sur le tableau de bord. Dans **Réglages › Tarifs**, chaque prestation a un tarif du jour ; dans **Enfants**, les enfants « cantine sans repas » le sont toujours. Les corrections de présences faites par la mairie depuis la rentrée ont été vérifiées et refaites si nécessaire.

## Pour aller plus loin

- [Déployer une nouvelle version](deploiement-zip.md)
- [Sauvegarde et mise à jour](sauvegarde-mise-a-jour.md)
- [Clé de chiffrement des IBAN](cle-chiffrement.md)
- [Dépannage et FAQ](depannage-faq.md)
