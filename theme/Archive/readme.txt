=== Montgeroult Familles ===
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
License: GPLv2 or later

Thème institutionnel pour le site de la commune de Montgeroult, conçu pour
habiller le portail familles du plugin "Périscolaire - Inscriptions"
(inscriptions cantine/garderie, factures, enfants, menu) avec la charte
graphique de la commune (bleu encre/abricot terracotta, Public Sans).

== Installation ==

1. Décompresser l'archive `montgeroult-familles-X.Y.Z.zip` et copier le
   dossier `Archive` qu'elle contient dans `wp-content/themes/` (ou la
   téléverser depuis Apparence > Thèmes > Ajouter).
2. Activer le thème depuis Apparence > Thèmes.
3. Apparence > Menus : assigner un menu à l'emplacement "Menu principal"
   (optionnel — un lien "Accueil" s'affiche par défaut sinon).
4. Sur la page qui contient le shortcode [periscolaire_form], ouvrir
   l'éditeur de page > Attributs de page > Modèle, et choisir
   "Espace Familles" pour afficher le bandeau dédié au-dessus du
   texte de la page (optionnel — avec le modèle par défaut, le plugin
   affiche ce bandeau en haut du formulaire). Le bandeau est rendu par
   le plugin via l'action montgeroult_espaces_switch.
5. Aucune configuration côté plugin n'est nécessaire : le thème détecte
   automatiquement la feuille de style du plugin (assets/css/frontend.css,
   handle "psc-frontend") et charge par-dessus assets/css/psc-theme.css,
   qui redéfinit son apparence sans toucher au code du plugin.

== Notes ==

- La police (Public Sans) est servie par le thème lui-même
  (assets/fonts, déclarée dans assets/css/fonts.css) : aucune requête vers
  un service tiers. Licence : assets/fonts/LICENSE-PublicSans.md (OFL 1.1
  et CC0). Sur les pages où le plugin déclare déjà la même police (portail
  familles, écran intervenants : feuille "psc-fonts"), le thème s'appuie
  sur celle du plugin au lieu de charger la sienne : une seule déclaration
  par page, que le plugin précharge.
- Le blason utilisé dans l'en-tête est un espace réservé (SVG stylisé,
  bouclier abricot à deux formes sombres) : remplacer par le blason officiel
  de la commune si un fichier vectoriel est disponible.
- Publié avec le plugin "Périscolaire - Inscriptions"
  (eflye/wp-plugin-extrascolaire) : l'archive du thème porte le numéro de
  la version du plugin avec laquelle elle a été testée ; la version du
  thème lui-même est celle de l'en-tête de style.css.
- Les feuilles du thème sont servies avec la version de style.css :
  la monter à chaque modification d'une feuille.
