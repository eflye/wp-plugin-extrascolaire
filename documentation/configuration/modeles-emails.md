# Modèles d'e-mails

## Objectif

Personnalisez les sujets et les textes des e-mails envoyés automatiquement aux familles et à la mairie.

## Avant de commencer

Connectez-vous à WordPress avec un rôle autorisé à gérer les réglages. Les tableaux, boutons, pièces jointes et liens sont ajoutés automatiquement : vous modifiez uniquement le sujet, le corps et, pour la commande fournisseur, le pied de mail.

Le nom de l'émetteur est le même partout : nom de l'expéditeur, en-tête et pied des e-mails, variable `{{site}}`, messages de la mairie dans l'espace famille et interlocuteur des échanges. C'est le **Titre du site** de **Réglages › Général** de WordPress. Le pied des e-mails demande de ne pas y répondre, sauf pour les messages de la mairie (**Périscolaire › Messages aux familles**) : leurs réponses parviennent à l'adresse de la mairie, et le pied l'indique.

## Étapes

1. Ouvrez **Périscolaire › Modèles d'e-mails**. Chaque carte correspond à un modèle réellement utilisé par le plugin.
2. Modifiez le **Sujet** et le **Corps** du modèle choisi. Conservez les variables entre doubles accolades : elles sont remplacées au moment de l'envoi.
3. Utilisez les variables disponibles pour chaque modèle :

   | Modèle | Variables |
   | --- | --- |
   | **Lien de connexion** | `{{site}}`, `{{minutes}}` |
   | **Compte activé (après approbation)** | `{{site}}` |
   | **Changement d'adresse e-mail — avis à l'ancienne adresse** | `{{site}}`, `{{nouvelle_adresse}}` |
   | **Fermeture du service (jour ou période)** | `{{site}}`, `{{periode}}`, `{{motif}}` |
   | **Changement d'adresse e-mail — confirmation à la nouvelle adresse** | `{{site}}`, `{{nouvelle_adresse}}`, `{{jours}}` |
   | **Prélèvement automatique activé** | `{{site}}` |
   | **Planning validé — copie à la mairie** | `{{site}}`, `{{children}}`, `{{annee}}` |
   | **Planning corrigé par la mairie** | `{{site}}`, `{{annee}}` |
   | **Fermeture d'une prestation** | `{{site}}`, `{{prestation}}`, `{{date}}`, `{{motif}}` |
   | **Forfait journée modifié (prestation fermée)** | `{{site}}`, `{{prestation}}`, `{{date}}` |
   | **Cantine annulée pour une classe** | `{{site}}`, `{{date}}`, `{{classe}}`, `{{motif}}` |
   | **Absence signalée par une famille (mairie)** | `{{site}}`, `{{child}}`, `{{date}}` |
   | **Récapitulatif du planning** | `{{site}}`, `{{annee}}` |
   | **Signalement alimentation — échange à prévoir** (envoyé à la mairie) | `{{site}}`, `{{child}}` |
   | **Réinscription retirée par la famille** (envoyé à la mairie) | `{{site}}`, `{{children}}`, `{{annee}}` |
   | **Justificatif d'assurance refusé** (envoyé au titulaire du foyer) | `{{site}}`, `{{child}}`, `{{annee}}` |
   | **Vérification de demande d'inscription** | `{{site}}` |
   | **Rejet de demande d'inscription** | `{{site}}` |
   | **Notification mairie (nouvelle demande)** | `{{site}}` |
   | **Menu de cantine hebdomadaire** | `{{site}}`, `{{semaine}}` |
   | **Commande fournisseur (cantine & goûters)** | `{{site}}`, `{{semaine}}`, `{{total}}`, `{{gouters}}`, `{{standard}}`, `{{sans_porc}}`, `{{vegetarien}}` |
   | **Réponse au fournisseur (choix des menus)** | `{{site}}`, `{{periode}}`, `{{etablissement}}` |
   | **Échange famille — nouveau message de la mairie** | `{{site}}` |
   | **Échange famille — nouveau message d’une famille** | `{{site}}`, `{{famille}}` |
   | **Envoi de facture** | `{{mois}}`, `{{nom}}`, `{{commune}}`, `{{total}}` |

   Les deux modèles **Échange famille** n'écrivent que l'introduction. Le plugin ajoute ensuite un bouton : **Répondre dans mon espace famille** pour la famille, qui la connecte pendant 72 heures directement sur la conversation, et **Répondre dans le backoffice** pour la mairie. Par défaut, l'e-mail signale seulement un nouveau message, sans en recopier le texte ; pour y ajouter le sujet et le texte des nouveaux messages, cochez **Texte des messages dans les e-mails** dans **Périscolaire › Réglages**. Les pièces jointes ne partent jamais par e-mail, seul leur nom est indiqué.

   ![Liste des cartes de modèles d'e-mails avec les champs Sujet, Corps, variables et actions de réinitialisation](../assets/screenshots/modeles-emails-liste.png)

4. Pour le modèle **Commande fournisseur (cantine & goûters)**, renseignez aussi le **Pied de mail** si vous souhaitez afficher une signature sous le tableau des quantités. Laissez-le vide pour supprimer ce bloc.
5. Cliquez sur **Enregistrer tous les modèles** en haut ou en bas de la page. Les changements sont appliqués aux prochains e-mails.
6. Pour revenir au texte par défaut, cliquez sur **Réinitialiser** sur une carte personnalisée. Pour tout restaurer en une fois, cliquez sur **Tout réinitialiser** et confirmez.

## Résultat attendu

Les prochains e-mails reprennent vos sujets et textes, avec les informations dynamiques remplacées automatiquement et les éléments techniques ajoutés au bon endroit.

## Pour aller plus loin

- [Services et tarifs](services-tarifs.md)
- [Tableau de bord](../gestion-quotidienne/tableau-de-bord.md)
- [Démarrage rapide](../demarrage-rapide.md)
