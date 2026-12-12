# Passage de classe

## Objectif

Faites progresser vers l'année scolaire suivante les enfants confirmés par leur famille, après vérification de leur [classe](../glossaire.md#classe).

## Avant de commencer

Menez d'abord la [campagne de réinscription](reinscription.md) : le passage d'année s'appuie sur la réponse de chaque famille et n'inscrit d'office que les enfants confirmés. Lancez-le une fois la fenêtre de réinscription refermée.

Créez l'année cible et vérifiez que l'année de départ contient les inscriptions à traiter. Connectez-vous à WordPress avec un rôle autorisé à gérer les années scolaires.

## Étapes

1. Depuis **Périscolaire › Année scolaire**, ouvrez **Passage à l'année suivante**, choisissez **Depuis l'année** et **Vers l'année**, puis cliquez sur **Préparer le passage d'année**.
2. Examinez le récapitulatif : chaque enfant actif inscrit dans l'année de départ apparaît avec sa classe actuelle, sa **Réinscription** et le **Choix** proposé pour l'année cible. À ce stade, aucune écriture n'a encore eu lieu.

   | Réinscription | Choix proposé |
   |---|---|
   | **Confirmé par la famille** | la classe confirmée pendant la campagne |
   | **Inscrit par la mairie** | la classe de cette inscription |
   | **Retiré par la famille** | **Ne pas inscrire** |
   | **Fin de cycle** | **Sortie (fin de cycle périscolaire)** |
   | **Sans réponse** | **— À décider —** : la mairie choisit |

   ![Récapitulatif du passage d'année avec la classe actuelle, la classe proposée et les listes déroulantes de correction](../assets/screenshots/passage-classe-recapitulatif.png)

3. Corrigez ligne par ligne un choix si nécessaire. Pour un enfant **Sans réponse**, choisissez une classe (la classe suivante est signalée dans la liste) ou **Ne pas inscrire** : le passage est refusé tant qu'un de ces enfants reste à décider. **Ne pas inscrire** et **Sortie (fin de cycle périscolaire)** ont le même effet : aucune inscription n'est créée pour l'enfant dans l'année cible (une inscription existante y est retirée).
4. Cliquez sur **Confirmer le passage d'année** (bouton **Confirmer**) après votre contrôle.

   !!! warning
       La confirmation écrit réellement les nouvelles inscriptions en base. Le récapitulatif seul ne modifie aucune donnée.

   Le passage ne modifie jamais l'année en cours : un enfant en **Sortie** ou **Ne pas inscrire** y reste inscrit jusqu'à la fin de l'année et garde son planning. Pour arrêter le service d'un enfant en cours d'année, utilisez **Marquer sorti** dans **Périscolaire › Enfants** : plus rien ne lui est déclaré ni facturé après le jour de sa sortie, et son rythme reste enregistré s'il est réinscrit.

   Le passage est tout ou rien : si une écriture échoue, aucun enfant n'est promu et le message « Le passage d'année n'a pas pu être enregistré : rien n'a été modifié » s'affiche. Le récapitulatif reste disponible : relancez **Confirmer le passage d'année** une fois le problème réglé. Rejouer un passage déjà appliqué ne crée aucun doublon.

5. Pour adapter les classes suggérées, ouvrez **Périscolaire › Réglages**, puis **Passage d'année : progression des classes**. Modifiez la classe suivante proposée pour chaque niveau ; la mairie pourra toujours corriger une ligne dans le récapitulatif.

## Résultat attendu

Les enfants confirmés, et ceux que la mairie a décidé d'inscrire, disposent d'une inscription dans l'année cible avec la classe vérifiée. Les enfants retirés, sans inscription décidée ou en fin de cycle n'ont aucune inscription dans l'année cible et terminent normalement l'année en cours.

## Pour aller plus loin

- [Campagne de réinscription](reinscription.md)
- [Année scolaire](../configuration/annee-scolaire.md)
- [Démarrage rapide](../demarrage-rapide.md)
