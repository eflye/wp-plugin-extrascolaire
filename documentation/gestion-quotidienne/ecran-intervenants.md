# Écran des intervenants

## Objectif

Donnez aux agents de la garderie et de la cantine une liste des enfants attendus, consultable sur téléphone, où ils pointent les présents et les absents, notent les heures d'arrivée et de départ et retrouvent, en cas d'urgence, les numéros des parents.

## Avant de commencer

Connectez-vous avec un rôle autorisé à gérer les réglages. Créez une page WordPress dédiée contenant le shortcode `[periscolaire_sidscm]` : c'est elle que les intervenants ouvrent. Aucun compte WordPress n'est nécessaire pour eux.

## Donner l'accès aux intervenants

1. Ouvrez **Périscolaire › Réglages**, rubrique **Listes intervenantes SIDSCM**.
2. Dans **Page "Accès intervenants"**, laissez **Détection automatique** si une seule page porte le shortcode, ou choisissez la page. Le lien **Espace intervenants**, en haut de l'espace familles (avant comme après connexion), pointe vers elle ; l'écran des intervenants propose en retour le lien **Espace familles**. Chaque lien n'apparaît que si sa page existe.
3. Dans **Identités intervenantes**, créez une ligne par agent : son prénom puis son nom (avant connexion, la page n'affiche que le prénom et l'initiale du nom, par exemple « Marie D. » ; deux agents homonymes sont départagés par une lettre de plus ou un numéro), son **Code individuel**, une date d'**Expiration** facultative et la case **Actif**. Pour changer un code, saisissez-le dans **Nouveau code (facultatif)** ; laissé vide, le code existant est conservé. Pour couper l'accès d'un agent, même en urgence, décochez **Actif** et enregistrez : sa session ouverte tombe aussitôt. Communiquez à chaque agent son code directement, jamais par un e-mail aux familles.
4. Seuls les intervenants nommés et actifs ouvrent l'écran : il n'existe plus de code partagé. Sans aucun intervenant actif, la page l'indique (« L'accès n'est pas encore ouvert : aucun intervenant n'est enregistré. Prévenez la mairie. ») et personne ne peut la déverrouiller ; la rubrique affiche alors l'avertissement **Aucun intervenant actif**, et **Périscolaire › Maintenance** le signale à l'étape des réglages.

Sur la page, l'intervenant choisit son identité dans **Choisir votre identité**, saisit son **Code d'accès**, puis clique sur **Accéder à la liste**. Un code faux affiche « Code incorrect. Réessayez. » ; après trop d'essais, l'écran indique que l'accès est bloqué pendant une heure (voir [Débloquer un intervenant](#debloquer-un-intervenant)), et une page restée ouverte depuis la veille demande d'être rechargée. La session est gardée dans l'onglet ouvert, jamais sur l'appareil : recharger la page, fermer l'onglet ou laisser le téléphone le décharger redemande le code. Elle se ferme d'elle-même après 8 heures sans action, et dans tous les cas 12 heures après le déverrouillage, même utilisée sans interruption : le code est alors redemandé. Le bouton **Verrouiller** la ferme avant, par exemple sur une tablette partagée.

## Débloquer un intervenant

Pour qu'un code ne puisse pas être deviné, les codes erronés sont limités, par heure :

- **10 pour un même intervenant depuis une même connexion** : l'intervenant est bloqué depuis cette connexion (le téléphone ou le réseau de l'école) ; il peut encore se connecter depuis une autre ;
- **50 pour un même intervenant, toutes connexions confondues** : il est bloqué partout ;
- **20 depuis une même connexion, tous intervenants confondus** : la connexion est bloquée pour tout le monde.

Chaque blocage d'un intervenant est inscrit au **Journal d'audit** (« Intervenant … bloqué une heure ») et se lève de lui-même au bout d'une heure. Pour le lever plus tôt, après avoir vérifié avec l'intervenant que c'est bien lui qui s'est trompé :

1. Ouvrez **Périscolaire › Réglages**, rubrique **Listes intervenantes SIDSCM**.
2. La ligne de l'intervenant porte la mention « Bloqué jusqu'à … », avec la portée du blocage.
3. Cliquez sur **Lever le blocage** : l'intervenant peut de nouveau saisir son code, depuis toute connexion. La levée est inscrite au journal d'audit.

Le blocage d'une connexion pour tous les intervenants (20 erreurs) ne se lève pas depuis cet écran : il cesse au bout d'une heure. Des blocages répétés sans erreur de l'intervenant signalent une tentative d'intrusion : changez son code.

## Lire la liste

1. L'écran **Listes des enfants attendus** s'ouvre en vue **Jour** sur la semaine en cours, à l'onglet du jour (marqué « aujourd'hui »), ou au prochain jour d'école s'il n'y en a pas aujourd'hui : un onglet par jour d'école (lundi, mardi, jeudi, vendredi ; jamais un jour de vacances, un jour férié, un jour fermé ni une date en dehors de l'année scolaire), puis un onglet par service, **Garderie Matin**, **Cantine** et **Garderie Soir**, avec le nombre d'enfants attendus.
2. Chaque ligne donne le prénom, le nom et la classe de l'enfant ; sur l'onglet **Cantine**, elle porte aussi son régime (**Standard**, **Sans porc**, **Sans viande**). Un enfant en cantine sans repas porte la mention **Midi sans repas — à ne pas compter dans les couverts** : il apporte son plat.
3. En **Garderie Soir**, le bouton **Autorisés** affiche les personnes autorisées à récupérer l'enfant, avec leur téléphone. Cette liste n'est consultable que pour la semaine en cours.
4. La vue **Semaine** donne les enfants attendus par jour et par service pour la semaine choisie dans **Semaine à consulter** : la semaine en cours et les huit suivantes. Elle sert à anticiper les effectifs ; le pointage se fait en vue **Jour**.

Les listes viennent du planning déclaré par les familles, corrigé par la mairie : un enfant dont la prestation a été annulée n'y figure plus.

## Pointer les présences

1. Chaque enfant part **à pointer**. Touchez **Présent** ou **Absent** ; toucher de nouveau le bouton actif annule le pointage, l'enfant repasse « à pointer ».
2. Au-dessus de la liste, les compteurs indiquent les présents, les absents et les enfants restant à pointer. Quand plus personne n'est à pointer, l'onglet du service et le bas de la liste affichent **pointage terminé**.
3. **Tous présents** marque présents, en un geste, tous les enfants encore à pointer. Les enfants déjà marqués absents ne sont pas touchés.
4. En **Garderie Matin**, l'heure d'**Arrivée** se remplit à l'heure courante au passage en Présent ; en **Garderie Soir**, c'est l'heure de **Départ**. L'heure reste modifiable. Elle s'efface si l'enfant est marqué absent, et n'existe pas pour la cantine.
5. Si l'enregistrement échoue, la ligne revient à son état précédent et un message en donne la cause : « Enregistrement impossible : le pointage de … n'a pas été modifié. » suivi de « Vérifiez la connexion et réessayez. » (connexion coupée), d'une invitation à verrouiller puis rouvrir l'écran quand la liste n'est plus à jour (jour fermé ou inscription modifiée entre-temps), ou à recharger la page quand elle a expiré.

Le pointage ne sert qu'aux intervenants : il n'entre ni dans la facturation, ni dans la commande fournisseur, ni dans les exports. Il figure dans l'export des données d'une famille, cf. [Données personnelles (RGPD)](../rgpd.md).

## Joindre les parents en urgence

Sur chaque ligne de la vue **Jour**, pour les trois services, le bouton **Contact d'urgence** affiche à la demande le nom et le rôle de chaque parent (titulaire, second parent) et ses numéros, cliquables pour appeler. Si aucun parent n'a de numéro renseigné, l'écran affiche « Aucun numéro renseigné : contactez la mairie. » ; un parent sans numéro, à côté d'un autre qui en a, est signalé « aucun numéro ».

Les numéros ne sont pas chargés avec la liste : ils ne s'affichent qu'au clic, et chaque consultation est inscrite au **Journal d'audit** avec l'intervenant, l'enfant et la famille. Relisez ce journal périodiquement : une consultation sans urgence se voit.

## Résultat attendu

Les intervenants disposent chaque jour de la liste exacte des enfants attendus par service, pointent les présences sans papier, et joignent les parents sans passer par la mairie. La mairie retrouve les consultations de contacts dans le journal d'audit.

## Pour aller plus loin

- [Personnes autorisées](personnes-autorisees.md)
- [Annulations et absences](annulations-absences.md)
- [Régimes alimentaires](../configuration/regimes-alimentaires.md)
- [Données personnelles (RGPD)](../rgpd.md)
