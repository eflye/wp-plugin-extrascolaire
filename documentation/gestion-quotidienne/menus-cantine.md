# Menus de cantine

## Objectif

Saisissez le menu de chaque jour ouvert, vérifiez son aperçu, puis envoyez-le aux familles.

## Avant de commencer

Connectez-vous avec un rôle autorisé à gérer la cantine. Préparez les plats de la prochaine semaine ouverte et, si besoin, le texte sur l'origine de la viande. Si le fournisseur vous a envoyé son fichier de propositions, commencez par le [choix des menus du fournisseur](choix-menus-fournisseur.md) : les menus sont alors déjà remplis, il reste à les relire et à les envoyer.

## Étapes

1. Ouvrez **Périscolaire › Menus**, onglet **Menus de la semaine**, et choisissez la semaine dans **Semaine du**. Les jours de vacances ou de fermeture ne sont pas proposés.
2. Chaque jour propose cinq champs, toujours affichés : **Entrée**, **Plat**, **Accompagnement**, **Fromage / Laitage** et **Dessert**. Rangez chaque plat dans son type ; pour plusieurs plats du même type (deux desserts, par exemple), saisissez un plat par ligne dans le même champ. Laissez vide un type qui n'est pas servi ce jour-là, par exemple l'accompagnement d'un plat complet : les familles voient le type devant chaque plat, et un type vide ne leur est pas affiché. Pour afficher un label qualité, ajoutez une étoile `*` après le nom du plat pour le label Bio, ou deux étoiles `**` pour le label Label Rouge. Sans étoile, aucun label n'est affiché.

    !!! note
        Un menu enregistré avant l'arrivée des types s'affiche aux familles comme avant, sans type. Quand vous le rouvrez, ses lignes sont réparties dans l'ordre dans les cinq champs (la première en entrée, la deuxième en plat, et ainsi de suite) : vérifiez la répartition, corrigez-la, puis enregistrez pour que les types apparaissent côté familles.

3. Contrôlez l'aperçu qui se met à jour sous chaque champ : les étoiles disparaissent du texte et le logo correspondant apparaît. Ajoutez l'**Origine de la viande** si cette information doit être communiquée.

   ![Formulaire de saisie d'un menu avec un plat par jour, l'aperçu des labels qualité et le champ Origine de la viande](../assets/screenshots/menus-cantine-saisie.png)

4. Cliquez sur **Enregistrer le menu** pour une nouvelle semaine, ou sur **Enregistrer les modifications** pour un menu existant. L'enregistrement reste un brouillon : il n'envoie aucun e-mail.
5. Dans **Menus enregistrés**, vérifiez que les jours sont renseignés et que la colonne **Envoi** indique **Non envoyé**. Cliquez sur **Envoyer aux familles**, puis confirmez l'envoi. Il part aux familles actives qui ont un enfant inscrit, sauf celles qui ont choisi de ne pas recevoir le menu par e-mail : au-dessus de la liste, la page indique combien de familles le recevront et combien l'ont refusé.
6. Contrôlez la colonne **Envoi**. Le menu n'est marqué envoyé (✔ et date) que si **toutes** les familles l'ont reçu. Si certains e-mails ont échoué, la ligne affiche le bilan du dernier envoi, par exemple « 42/45 accepté(s), 3 échec(s), 0 en attente ».
7. En cas d'échec, vérifiez la messagerie du site, puis cliquez sur **Relancer les échecs**. Seules les familles qui n'ont pas reçu le menu sont relancées : les autres ne le reçoivent pas une seconde fois.
8. Pour corriger un menu déjà enregistré, cliquez sur **Modifier**, enregistrez les modifications, puis utilisez **Renvoyer** si un nouvel e-mail doit partir. **Renvoyer** envoie volontairement une nouvelle fois à toutes les familles ; un double clic, lui, n'envoie rien en double.

   !!! note
       Une famille choisit de recevoir ou non le menu par e-mail depuis **Mon profil**, ou en cliquant sur **Ne plus recevoir les menus par e-mail** en bas de l'e-mail. Si elle vous le demande, modifiez ce choix dans sa fiche (**Périscolaire › Fiches familles**, **Modifier**, case **Menus de la cantine**). Elle garde l'accès au menu dans l'onglet **Menu** de son espace.

   !!! note
       « Accepté » signifie que l'e-mail a été confié au serveur d'envoi, pas qu'il est arrivé dans la boîte de la famille. Les envois restés en attente (coupure de la messagerie) sont repris automatiquement, cf. [Tâches planifiées](../installation/taches-planifiees.md).

## Imprimer les menus

Pour afficher les menus à l'école ou à la cantine :

1. Ouvrez **Périscolaire › Menus**, onglet **Imprimer**.
2. Indiquez le **Début** et la **Fin de la période**. Toute semaine entamée par la période est prise en compte ; la période ne peut pas dépasser une année.
3. Cliquez sur **Préparer et imprimer**. La fenêtre d'impression du navigateur s'ouvre : chaque semaine dont le menu est enregistré occupe une page, au format A4 paysage, avec le type devant chaque plat, les logos Bio et Label Rouge et l'origine de la viande.
4. Dans la fenêtre d'impression, gardez l'orientation **Paysage** et cochez **Graphiques d'arrière-plan** pour conserver les couleurs des jours. Vous pouvez aussi choisir **Enregistrer au format PDF**.

Les semaines sans menu enregistré et les semaines sans cantine (vacances, fermeture) sont nommées à l'écran et ne s'impriment pas. Un jour fermé porte la mention « Pas de cantine ». Le bouton **Imprimer** rouvre la fenêtre d'impression sans changer la période. Rien n'est envoyé aux familles depuis cet onglet.

## Résultat attendu

Le menu de la semaine est lisible dans le portail famille et l'e-mail, chaque plat précédé de son type, les labels Bio ou Label Rouge sont correctement signalés, et l'envoi n'est daté que lorsqu'il a été accepté pour toutes les familles.

## Pour aller plus loin

- Côté famille : [Tableau de bord](../familles/tableau-de-bord.md) (guide des familles)
- [Calendrier et vacances](../configuration/calendrier-vacances.md)
- [Annulations et absences](annulations-absences.md)
- [Choix des menus du fournisseur](choix-menus-fournisseur.md)
- [Notes de changement du fournisseur](notes-changement-fournisseur.md)
- [Commande fournisseur](commande-fournisseur.md)
- [Tableau de bord](tableau-de-bord.md)
