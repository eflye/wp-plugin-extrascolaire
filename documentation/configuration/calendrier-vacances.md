# Calendrier et vacances

## Objectif

Consultez les jours ouverts et fermés, importez le calendrier officiel de la zone C et corrigez les fermetures propres à votre commune.

## Avant de commencer

Ouvrez **Périscolaire › Année scolaire** avec un rôle de gestion. Activez et configurez l'année scolaire avant d'importer le calendrier ; vérifiez que le serveur peut accéder à Internet ou préparez un fichier `.ics` téléchargé depuis le ministère.

## Étapes

1. Sélectionnez l'onglet **Calendrier** pour afficher la vue **Mois** ou **Semaine**. Utilisez les flèches et les boutons **Aujourd'hui** ou **Cette semaine** pour vous déplacer dans le temps.
2. Lisez la légende en toutes lettres : **Ouvert** signifie que le jour accepte des prestations ; **Fermé (jour)** indique une fermeture complète ; **Prestation fermée** indique qu'un seul service est indisponible ; **Hors année scolaire** signifie que la date ne relève d'aucune année configurée : aucune prestation n'y est déclarée ni facturée, même si le rythme de l'enfant couvre ce jour de la semaine. Un jour fermé affiche son motif : celui de la fermeture manuelle, ou le nom des vacances importées. Cliquez sur un jour ouvert pour fermer ou rouvrir tout ou partie de ses prestations ; un jour fermé manuellement ou par les vacances importées propose **Réouvrir ce jour**. Au clavier, atteignez le jour avec Tab et ouvrez son menu avec Entrée ou Espace. Une fermeture s'ouvre dans une fenêtre de confirmation, avec le nombre d'inscriptions concernées et un **Motif (optionnel)** ; **Annuler** ou Échap la referme sans rien changer. Les jours d'un autre mois apparaissent avec une bordure en pointillés.

   Le nombre entre parenthèses sur chaque prestation d'un jour ouvert compte les enfants attendus sur ce créneau, familles actives seulement. Un enfant au **forfait journée** compte dans la garderie du matin, la cantine et la garderie du soir. La cantine compte aussi les enfants qui déjeunent sans repas fourni, précisés à part : « Cantine (12, dont 2 sans repas) ».

   Quand vous fermez une seule prestation, l'aperçu distingue les enfants qui l'avaient déclarée seule de ceux qui sont au **forfait journée**. Pour ces derniers, le forfait ne s'applique pas ce jour-là : leurs prestations restantes sont facturées à leur tarif, et chaque famille reçoit un e-mail qui liste, enfant par enfant, les prestations maintenues.

   ![Vue mensuelle du calendrier avec les jours ouverts, les jours fermés, les prestations fermées et les dates hors année scolaire](../assets/screenshots/calendrier-vue-mois.png)

3. Passez à l'onglet **Historique**, puis repérez **Calendrier officiel (zone C)**. Cliquez sur **Charger le calendrier officiel** pour récupérer les vacances du ministère de l'Éducation nationale. Un rechargement actualise uniquement les fermetures importées ; il ne remplace jamais une correction manuelle.

   ![Bloc « Calendrier officiel (zone C) » avec le bouton « Charger le calendrier officiel » et les informations de source](../assets/screenshots/calendrier-import-officiel.png)

   L'import est tout ou rien : un calendrier trop volumineux (plus de 2 Mo), sans jour de zone C, aux dates aberrantes ou avec une fermeture continue de plus de 100 jours est refusé, et le calendrier en place reste intact.

   Si vous remplacez l'adresse du calendrier officiel dans **Périscolaire › Réglages**, elle doit être une adresse web publique (`http` ou `https`). Une adresse qui désigne le serveur lui-même ou un réseau interne est refusée : les autres réglages sont enregistrés, mais l'adresse précédente est conservée.

4. Si le serveur n'a pas d'accès Internet sortant, téléchargez le fichier `.ics` depuis le lien du ministère sur votre ordinateur, sélectionnez-le dans le formulaire, puis cliquez sur **Importer le fichier**. Les mêmes règles de conservation des corrections manuelles s'appliquent.
5. Pour fermer exceptionnellement un jour ou une période, restez dans **Historique** et utilisez **Corriger un jour manuellement**. Renseignez **Fermer du**, laissez **Au (optionnel)** vide pour un seul jour ou indiquez une date de fin, ajoutez un **Motif**, puis cliquez sur **Fermer**.

   !!! warning
       Si des familles ont déclaré des prestations sur la période, elles passeront à « non déclaré » : elles ne seront ni assurées ni facturées, et les familles concernées recevront un e-mail listant les prestations de leur enfant. Vérifiez la liste proposée dans **Confirmation nécessaire** avant de cliquer sur **Confirmer la fermeture**.

6. Pour annuler une fermeture ponctuelle ou ouvrir un jour de vacances, renseignez la date dans **Réouvrir le**, puis cliquez sur **Réouvrir ce jour**. Une fermeture manuelle et un jour de vacances se rouvrent ainsi, que les vacances viennent du calendrier importé ou des plages de vacances de l'année : la réouverture l'emporte toujours sur les vacances. Un jour férié de l'année se rouvre en le retirant des **Jours fériés à exclure** ; un mercredi, un week-end ou une date hors année scolaire ne se rouvrent pas. Dans ces cas, un message explique le refus et rien n'est enregistré.

!!! note "Un seul calendrier pour tous les écrans"
    Le planning des familles, les factures, les menus, la commande au fournisseur et l'écran des intervenants lisent les mêmes jours ouverts : jours de service compris dans les dates de l'année scolaire, moins les vacances (plages de l'année, sinon calendrier importé), les jours fériés de l'année et les fermetures manuelles, plus les jours rouverts. Une date en dehors de l'année scolaire n'apparaît sur aucun de ces écrans.

## Résultat attendu

Le calendrier affiche des états compréhensibles pour chaque date, les vacances officielles sont importées et vos fermetures locales sont conservées sans supprimer une inscription par inadvertance.

## Pour aller plus loin

- [Année scolaire](annee-scolaire.md)
- [Services et tarifs](services-tarifs.md)
- [Démarrage rapide](../demarrage-rapide.md)
