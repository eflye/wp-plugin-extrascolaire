# Factures PDF

## Objectif

Générez les factures mensuelles, envoyez-les aux familles et exportez les données nécessaires au suivi des règlements.

## Avant de commencer

Connectez-vous avec un rôle autorisé à gérer la facturation. Vérifiez que les inscriptions du mois sont finalisées et que les coordonnées e-mail des familles sont à jour.

## Étapes

1. Ouvrez **Périscolaire › Factures**, puis choisissez le **Mois :** à traiter dans la liste.
2. Cliquez sur **Générer / Regénérer les factures de** suivi du mois choisi.

   !!! note
       Une facture déjà envoyée n'est jamais réécrite en silence. Si son calcul n'a pas changé, la régénération ne la touche pas. S'il a changé (tarif modifié, statut « cantine sans repas »…), la version reçue par la famille est archivée telle quelle, PDF compris, et une nouvelle version repart « à envoyer » sous un numéro distinct (suffixe -R2). Elle est signalée « Rectifiée — version 2 » dans la liste, avec un lien vers chaque version archivée ; la famille garde la version reçue dans son espace.

       Une facture non envoyée dont la famille n'a plus aucune déclaration ce mois-ci est supprimée à la régénération. Une facture déjà envoyée dans ce cas n'est ni supprimée ni réécrite : la version reçue est archivée et une version rectifiée à 0 € (« Aucune prestation due ce mois-ci ») repart « à envoyer », signalée par un avertissement. Si une facture ne peut pas être générée, l'écran l'indique et le journal d'audit en garde la cause.

       Un enfant marqué sorti (**Marquer sorti** dans **Périscolaire › Enfants**) est facturé jusqu'au jour de sa sortie inclus, jamais après : ses jours suivants disparaissent du planning, des effectifs et des factures, même si son rythme hebdomadaire reste enregistré. S'il est réinscrit, son rythme s'applique de nouveau.

   ![Écran Factures avec le choix du mois et le bouton Générer / Regénérer les factures de](../assets/screenshots/factures-generer.png)

   Les montants s'écrivent partout comme sur la facture : virgule décimale, espace entre les milliers et symbole après le montant (« 1 234,50 € »), dans les écrans de la mairie, l'espace des familles, les e-mails et l'export des données personnelles. Les exports destinés à un tableur ou à la banque (CSV, ODS, pain.008) gardent leurs montants en nombres.

3. Dans la liste des factures, utilisez **Télécharger** pour contrôler un PDF, puis **Envoyer** ou **Renvoyer** pour une famille précise. Le bouton **Envoyer toutes les factures non envoyées (…)** traite en une fois les factures qui ne sont pas encore parties.

   Le message qui suit donne le bilan exact : « Toutes les factures ont été envoyées (n) », ou « n facture(s) envoyée(s), m échec(s) ». Une facture en échec reste **Non envoyée**, avec la mention **Échec du dernier envoi**. Une fois la messagerie vérifiée, cliquez de nouveau sur **Envoyer toutes les factures non envoyées** : seules les factures en échec repartent. Un double clic n'envoie jamais une facture deux fois.

   Une famille désactivée reste facturée (sa facture est générée et entre dans l'export des prélèvements), mais elle ne reçoit plus d'e-mail : sa ligne porte la mention **Famille désactivée : pas d'envoi par e-mail** et l'envoi groupé la laisse de côté, en le signalant. Téléchargez sa facture pour la lui remettre.

4. Ouvrez **Exports par mois**, choisissez le **Mois à exporter**, puis cliquez sur **Choisir** si nécessaire. Utilisez **Export général (.csv)** pour le suivi complet, ou **Export prélèvements (SEPA, .csv/.ods)** pour les familles en prélèvement.

   ![Bloc « Exports par mois » avec les boutons Export général et Export prélèvements aux formats CSV et ODS](../assets/screenshots/factures-exports.png)

5. Suivez les règlements dans la colonne **Paiement**. Chaque facture garde le mode de paiement de la famille au moment de son envoi : changer ensuite le mode d'une famille ne modifie pas ses factures déjà envoyées.

   - **Chèque ou espèces** : cliquez sur **Marquer reçu** à réception du règlement ; le montant de la facture à cet instant est enregistré comme reçu. Si la facture est ensuite rectifiée, la ligne indique l'écart (« reste dû » ou « trop-perçu ») ; à réception du complément, cliquez sur **Marquer le nouveau total reçu**.
   - **Prélèvement** : la facture est indiquée **Transmis à la banque le …** une fois comprise dans un export pain.008 (voir [Mandats SEPA](mandats-sepa.md)), et **Pas encore transmis à la banque** avant.

   L'écran **Périscolaire › État des comptes** reprend ces règles pour chaque famille : un prélèvement n'y est compté payé qu'après l'export pain.008, un chèque ou des espèces à hauteur du montant marqué reçu, et l'écart d'une facture rectifiée après pointage reste dû.

6. Pour supprimer les factures du mois qui n'ont pas encore été envoyées, par exemple après une erreur de génération, cliquez sur **Supprimer les factures non envoyées du mois** et confirmez.

   Une facture **déjà envoyée** à une famille est une pièce qu'elle a reçue : elle n'est jamais supprimée, pas plus qu'une facture rectifiée après envoi ou les versions archivées. Le message indique combien de factures ont été supprimées et combien ont été conservées.

   !!! warning
       La suppression des factures non envoyées est irréversible : leurs PDF sont effacés.

   ???+ note "Mode debug (environnements de test uniquement)"
       Pour les besoins de test, un administrateur ayant accès à WP-CLI peut autoriser la suppression de **toutes** les factures du mois, envoyées comprises. Activez le mode avec :

       ```
       wp option update psc_invoice_debug_delete 1
       ```

       Vérifiez à tout moment s'il est actif (`1` : actif ; message d'erreur « Could not get 'psc_invoice_debug_delete' option » : inactif) :

       ```
       wp option get psc_invoice_debug_delete
       ```

       Tant que ce mode est actif, une alerte rouge est affichée sur les écrans du plugin et le bouton devient **Supprimer les factures du mois (mode debug)**. Chaque suppression est notée dans le journal d'audit avec son mode. Désactivez-le dès la fin des tests, et ne l'activez jamais sur le site de production :

       ```
       wp option delete psc_invoice_debug_delete
       ```

## Résultat attendu

Chaque famille dispose d'une facture PDF correspondant au mois choisi, l'état d'envoi est visible et les exports mensuels sont disponibles dans le format adapté.

## Pour aller plus loin

- Côté famille : [Factures et documents](../familles/factures-documents.md) (guide des familles)
- [Mandats SEPA](mandats-sepa.md)
- [Services et tarifs](../configuration/services-tarifs.md)
- [Démarrage rapide](../demarrage-rapide.md)
