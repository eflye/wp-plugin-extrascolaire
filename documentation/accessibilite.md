# Accessibilité

## Objectif

Savoir ce qui a été vérifié sur l'accessibilité du portail des familles, de l'écran des intervenants et des écrans de la mairie, ce qui a été corrigé, et ce qui reste à contrôler par une personne.

## Ce qui est vérifié automatiquement à chaque modification

La suite `tests/a11y-parcours.spec.ts` tourne dans l'intégration continue. Une régression bloque donc la publication :

- **Contrôle automatique axe (WCAG 2.1 niveaux A et AA)** : l'accueil visiteur (connexion, demande d'inscription) et chacun des écrans du portail (tableau de bord, planning, menus, messages, enfants, personnes autorisées, factures, profil, documents, réinscription) doivent passer sans aucune violation.
- **Zoom à 400 %** : chaque page est affichée sur 320 pixels de large, et aucune ne doit défiler horizontalement (critère 1.4.10).
- **Clavier seul** : corriger le planning d'un enfant en n'utilisant que le clavier. On atteint l'onglet de l'enfant et une case avec Tab, on les active avec Entrée et Espace, puis l'écriture est vérifiée en base. On demande aussi un lien de connexion au clavier.
- **Écrans de la mairie** : les écrans d'envoi (menus, factures, commande fournisseur) et les réglages ont leur propre contrôle axe. Les fenêtres de confirmation (fermeture d'un jour du calendrier, envoi de la commande fournisseur) sont aussi parcourues au clavier : le focus y reste enfermé, Échap les referme et le focus revient à l'élément qui les a ouvertes.
- **Tableaux** (critères RGAA 5.4, 5.6 et 5.7, que axe ne vérifie pas) : un contrôle statique des gabarits (`tests/unit/run.php`) exige une légende `<caption>` sur chaque tableau de données et un attribut `scope` sur chaque cellule d'en-tête, côté familles comme côté mairie.

## Contrôle du 27/10/2026 : corrections apportées

| Défaut relevé | Écrans | Correction |
|---|---|---|
| Tableaux sans légende ni en-têtes explicites (RGAA 5.4, 5.6, 5.7) | 29 tableaux, portail des familles, écrans de la mairie et tableaux des e-mails | légende lue par les lecteurs d'écran sur chaque tableau de données, attribut `scope` sur les 235 cellules d'en-tête, libellé « Actions » masqué sur les colonnes d'actions |
| Nom lu différent du texte affiché (WCAG 2.5.3) | frise des mois du planning, liens d'appel de l'écran des intervenants, boutons **Modifier**, **Remplacer** et **Retirer** | le nom accessible commence par le texte visible |
| Texte masqué d'un tableau large qui faisait déborder la page | portail des familles à 320 px | le texte masqué reste dans le cadre du tableau |

## Thème Clair et écran des intervenants

- Le bouton **Thème clair** du portail (5.36.0) est utilisable au clavier, annoncé « Thème clair, activé / désactivé » par les lecteurs d'écran, avec un contour de focus contrasté dans les deux thèmes.
- Sur l'écran des intervenants (5.37.0, 5.38.0), les boutons **Présent** et **Absent** mesurent 48 px de haut, l'état est indiqué par une icône et un texte, le contour de focus est contrasté et l'ensemble s'utilise au clavier. Le contraste du sur-titre du bandeau a été renforcé.

## Contrôle du 24/09/2026 : corrections apportées

| Défaut relevé | Écrans | Correction |
|---|---|---|
| Texte secondaire gris à 3,3–3,8:1 | presque tous | teinte assombrie, même couleur : au moins 4,9:1 sur tous les fonds |
| Orange utilisé comme texte (2,6:1) | accueil, planning | variante « encre » de l'orange (au moins 4,6:1) |
| Libellés de la barre latérale (3,0–3,4:1) | tout le portail | éclaircis, au moins 4,5:1 sur le fond bleu |
| Slogan du site (4,1:1 en 10 px) | en-tête du thème | orange éclairci, au moins 4,5:1 |
| Champs sans libellé associé | ajout d'un enfant, profil | vrais libellés reliés à leur champ (17 champs) |
| Lien vide « revenir au rythme » | planning | masqué tant qu'il n'y a rien à réinitialiser |

## Ce qui reste à contrôler par une personne

Les outils automatiques ne détectent qu'une partie des défauts. À faire par le référent accessibilité de la commune, ou par un prestataire :

1. **Lecteur d'écran** : dérouler l'inscription et la correction du planning avec NVDA (Windows) et VoiceOver (iPhone ou Mac). Vérifier que l'état de chaque case (déclarée, retirée, verrouillée) et les messages d'erreur sont bien annoncés.
2. **Parcours d'inscription complet au clavier** : l'assistant en plusieurs étapes, jusqu'à l'envoi de la demande, pièces jointes comprises.
3. **Mobile réel** : l'inscription et le planning sur un téléphone, avec un grand corps de texte.
4. **Obligations de la commune** : confirmer avec son responsable le niveau d'obligation, puis établir la déclaration d'accessibilité du site, qui est à la charge de la commune.

## Pour aller plus loin

- [Données personnelles (RGPD)](rgpd.md)
