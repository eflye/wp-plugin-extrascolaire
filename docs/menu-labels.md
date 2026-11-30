# Labels qualité des menus

Le texte d’un jour reste stocké un plat par ligne (colonnes `lundi`…`vendredi`). Depuis le schéma 4.25.0, la saisie se fait par type de plat (cinq champs par jour) et le type de chaque ligne est enregistré à côté, dans `<jour>_types` (`entree,plat,fromage,dessert`) : `Psc_Menus::compose()` assemble un jour, `par_type()` le redistribue dans les champs, `types_of()` ne rend les types que s’ils comptent autant d’éléments que le texte de lignes — sinon l’affichage retombe sur la liste sans type.

- `Carottes râpées*` : logo AB.
- `Poulet fermier rôti**` : logo Label Rouge.
- Sans suffixe : aucun logo.
- `***` est actuellement traité comme Label Rouge ; le cumul des labels n’est pas activé.

Les étoiles au milieu des libellés sont retirées à l’affichage. Les lignes vides ou composées uniquement d’étoiles ne produisent pas de plat. L’aperçu local et le compteur permettent de vérifier la saisie avant enregistrement. Les logos et la légende apparaissent dans les menus invités, le portail, le tableau de bord et l’e-mail. L’origine de la viande reste après la légende.

`Psc_Menus::parse_menu_lines()` centralise le parsing PHP. Les expressions et leur ordre sont définis une fois par `label_rules()` et transmis à l’aperçu JavaScript, sans appel serveur à la frappe. Les deux exécutent les mêmes fixtures. Les logos fournis sont copiés sans transformation dans `assets/img/` et utilisés avec leur ratio original.

Il n’existe pas d’export PDF dédié aux menus dans ce dépôt : l’affiche A4 paysage d’une semaine (`Psc_Menu_Affiche`, gabarit `templates/affiche-menu.php`) est une page HTML autonome, sans thème ni barre d’administration, servie par `admin-post.php?action=psc_menu_affiche` sous `psc_manage_presence` et nonce, puis imprimée depuis le navigateur. Elle s’ouvre depuis l’onglet « Imprimer » de la page « Menus » (`Psc_Admin_Menu_Print`, pour une période) ou depuis le bouton « Imprimer l’affiche » d’un menu enregistré. `Psc_Menu_Affiche::data()` en fournit la grille catégories × jours de cantine ouverts à partir de `par_type()` et `parse_menu_lines()` : labels par plat, case vide en tiret ou en « plat complet » (`bin/verify-menu-affiche.php`, `tests/menu-impression.spec.ts`). L’impression du rendu familles conserve aussi les logos et les libellés nettoyés. Les e-mails utilisent des images hébergées en URL absolue avec texte alternatif.

Vérifications :

- `php tests/unit/menu-labels.php`
- WP-CLI `eval-file tests/integration/menu-label-rendering.php` : rendus PHP et e-mail intercepté, aucun envoi réel.
- `playwright test tests/menu-labels.spec.ts --project=test` : aperçu, compteur, images, mobile et impression.
