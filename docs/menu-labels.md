# Labels qualité des menus

Le texte d’un jour reste stocké un plat par ligne (colonnes `lundi`…`vendredi`). Depuis le schéma 4.25.0, la saisie se fait par type de plat (cinq champs par jour) et le type de chaque ligne est enregistré à côté, dans `<jour>_types` (`entree,plat,fromage,dessert`) : `Psc_Menus::compose()` assemble un jour, `par_type()` le redistribue dans les champs, `types_of()` ne rend les types que s’ils comptent autant d’éléments que le texte de lignes — sinon l’affichage retombe sur la liste sans type.

Un plat porte zéro, une ou plusieurs mentions, celles de la légende du fournisseur (`Psc_Menus::LABELS`, dans l’ordre d’affichage) : `bio`, `durable` (produits durables et de qualité : HVE, Label Rouge, Nouvelle Agriculture, AOP, AOC, pêche durable…), `local`, `maison` (élaboré dans la cuisine du fournisseur), `cru` (fruit ou légume cru de saison), `vege`, `porc`. Elles ne sont pas stockées à part : elles s’écrivent dans la ligne du plat, sans changement de schéma.

- `Jambon blanc #porc #durable` : un mot-clé par mention, précédé d’un croisillon, n’importe où dans la ligne ; casse et accents ignorés, quelques synonymes (`#végétarien`, `#cuisine`, `#saison`, `#qualité`). Un mot-clé inconnu reste dans le texte, pour être vu.
- `Carottes râpées*` : bio (logo AB). `Poulet fermier rôti**` : durable. Les étoiles sont des raccourcis de fin de ligne, cumulables avec les mots-clés (`Camembert* #local`) ; `***` vaut `**`.
- Sans mot-clé ni étoile : aucune icône.

Le logo Label Rouge a disparu (30/11/2026) : le fournisseur range ce label dans « Produits durables et de qualité », et `**` désigne désormais cette mention.

À l’import du classeur du fournisseur, `Psc_Menu_Xlsx::read()` lit les pictogrammes posés sur les plats (dessin de la feuille) et porte les mentions dans la clé `m` de chaque plat. L’image de chaque mention est apprise dans la légende de la feuille (pictogramme posé sur l’intitulé ou juste à sa droite), jamais d’après son nom de fichier ; un pictogramme est rattaché à la cellule que couvre son centre (certains sont posés au bord droit de la colonne voisine). Le plat de la ligne « Végétarien » est végétarien d’office ; un pictogramme « végétarien » resté sur un plat qui n’a pas le fond des plats végétariens est ignoré (reste de copie observé dans un fichier réel) ; les mots « BIO » et « porc » (hors « sans porc ») du libellé valent mention. `Psc_Menu_Propositions::menu_line()` écrit ensuite la ligne du menu (`Jambon blanc HVE #durable #porc`). Une note de changement remplace la ligne entière : les mentions du plat remplacé ne sont pas reportées sur le nouveau.

Les étoiles au milieu des libellés et les mots-clés reconnus sont retirés à l’affichage. Les lignes vides ou composées uniquement d’étoiles ne produisent pas de plat. L’aperçu local et le compteur permettent de vérifier la saisie avant enregistrement. Les icônes et la légende (limitée aux mentions présentes) apparaissent dans les menus invités, le portail, le tableau de bord, l’e-mail et l’affiche A4 (où le bio garde sa pastille de texte « BIO »). L’origine de la viande reste après la légende.

`Psc_Menus::parse_menu_lines()` centralise le parsing PHP. Les expressions et leur ordre sont définis une fois par `label_rules()` et transmis à l’aperçu JavaScript, sans appel serveur à la frappe. Les deux exécutent les mêmes fixtures. Le logo AB fourni est copié sans transformation dans `assets/img/` ; les six autres icônes (`menu-*.png`, 128 px) sont dessinées pour le plugin.

Il n’existe pas d’export PDF dédié aux menus dans ce dépôt : l’affiche A4 paysage d’une semaine (`Psc_Menu_Affiche`, gabarit `templates/affiche-menu.php`) est une page HTML autonome, sans thème ni barre d’administration, servie par `admin-post.php?action=psc_menu_affiche` sous `psc_manage_presence` et nonce, puis imprimée depuis le navigateur. Elle s’ouvre depuis l’onglet « Imprimer » de la page « Menus » (`Psc_Admin_Menu_Print`, pour une période) ou depuis le bouton « Imprimer l’affiche » d’un menu enregistré. `Psc_Menu_Affiche::data()` en fournit la grille catégories × jours de cantine ouverts à partir de `par_type()` et `parse_menu_lines()` : mentions par plat, case vide en tiret ou en « plat complet » (`bin/verify-menu-affiche.php`, `tests/menu-impression.spec.ts`). L’impression du rendu familles conserve aussi les logos et les libellés nettoyés. Les e-mails utilisent des images hébergées en URL absolue avec texte alternatif.

Vérifications :

- `php tests/unit/menu-labels.php`
- WP-CLI `eval-file tests/integration/menu-label-rendering.php` : rendus PHP et e-mail intercepté, aucun envoi réel.
- `playwright test tests/menu-labels.spec.ts --project=test` : aperçu, compteur, images, mobile et impression.
