# Mandats SEPA

## Objectif

Gérez l'autorisation de prélèvement de chaque foyer et produisez le fichier mensuel à remettre à la banque.

## Avant de commencer

Connectez-vous avec un rôle autorisé à gérer la facturation. Demandez à la collectivité son identité créancier, son IBAN, son BIC et son identifiant ICS, ainsi que la date de prélèvement convenue avec la banque.

## Étapes

1. Avant d'ouvrir le prélèvement aux familles, dans **Périscolaire › Réglages**, renseignez une fois **Identifiant créancier SEPA (ICS)**, **IBAN du compte créancier** et, de préférence, **BIC de la banque du créancier**. L'IBAN de la collectivité est enregistré chiffré. Sans ICS, aucun mandat n'est généré : l'écran **Factures** le signale tant qu'une famille est en prélèvement, et le journal d'audit garde chaque mandat non généré.
2. Côté famille, le responsable accepte le [mandat SEPA](../glossaire.md#mandat-sepa) lors de son inscription ou depuis **Mon profil** et renseigne ses coordonnées bancaires (titulaire, IBAN et BIC). Le mandat généré lui est envoyé en pièce jointe de l'e-mail de confirmation ; il n'est pas conservé sur le serveur. Cette étape est réalisée par la famille ; la mairie ne la saisit pas à sa place. Dans **Périscolaire › Familles**, la fiche d'une famille indique sous **Mode de paiement** si son mandat est accepté : tant qu'il manque l'IBAN, la référence unique de mandat (RUM) ou la date d'acceptation, choisir **Prélèvement automatique (SEPA)** est refusé et rien n'est enregistré. Envoyez-lui son lien d'accès pour qu'elle accepte le mandat depuis **Mon profil**.
3. Dans **Périscolaire › Factures**, sélectionnez le mois et ouvrez **Exports par mois**. Vérifiez d'abord que les factures du mois ont été générées et que les familles en prélèvement disposent d'un mandat accepté.
4. Choisissez la **Date de prélèvement :** convenue avec votre banque, puis cliquez sur **Export fichier pain.008**.

   ![Bloc d'export des factures avec le champ Date de prélèvement et le bouton Export fichier pain.008](../assets/screenshots/sepa-export-pain008.png)

5. Téléchargez le fichier et déposez-le vous-même dans l'espace bancaire de la collectivité. Conservez le suivi de la remise et des éventuels rejets dans l'outil de la banque.

   !!! tip
       Le téléchargement du fichier pain.008 ne transmet aucun ordre à la banque. Le plugin prépare le fichier ; vous restez responsable de son dépôt et de sa validation bancaire.

## Résultat attendu

Le fichier pain.008 contient les factures positives de tous les foyers en prélèvement, y compris les familles désactivées (la désactivation ne coupe que la connexion et les e-mails), avec la date de prélèvement choisie, sans modifier les montants des factures ni leur statut d'envoi. Chaque facture du fichier est notée **Transmis à la banque le …** sur l'écran **Factures** : c'est à partir de cet export qu'elle est comptée payée dans l'**État des comptes**. Les exports prélèvements .csv et .ods, eux, ne notent rien.

!!! warning
    Il n'y a jamais de fichier partiel : si un seul foyer en prélèvement n'a pas d'IBAN de la zone SEPA, de référence de mandat ou de date d'acceptation, aucun fichier n'est produit. L'écran **Factures** liste alors chaque facture à régulariser. Les formulaires refusent dès la saisie un IBAN hors zone SEPA.

## Pour aller plus loin

- [Factures PDF](factures-pdf.md)
- [Services et tarifs](../configuration/services-tarifs.md)
- [Démarrage rapide](../demarrage-rapide.md)
