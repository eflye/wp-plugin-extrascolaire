# Audit du 11/12/2026 — Cantine, menus et fournisseur

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre lu en entier (13 classes, 15 gabarits, 2 scripts, docs/menu-labels.md et les 4 pages de documentation concernées), avec suivi des appels dans Psc_Envois, Psc_Mailer, Psc_Planning, Psc_Admin et les helpers de calendrier. Le socle est sain : assainissement centralisé dans Psc_Menus::save(), règles de mentions partagées PHP/JS par label_rules(), envois idempotents par lot, instantanés des e-mails au fournisseur, horodatages en current_time('mysql'), lecture OOXML bornée et sans DOCTYPE, capacités et nonces sur toutes les actions ; aucune faille relevée en chemin. Les constats portent surtout sur des divergences entre canaux : le tableau de bord dit « envoyée » pour une commande fournisseur en échec, l'e-mail du menu n'applique pas le filtre des jours fermés que le portail et l'affiche appliquent, la liste des menus (seul endroit d'où part l'envoi) est bornée à 12 lignes, et plusieurs écritures ignorent leur code de retour. Côté redondances : les jours de service sont définis à sept endroits (dont du code mort dans Psc_Supplier_Orders), et des blocs entiers sont copiés entre commande, choix et notes du fournisseur. Non couvert : aucun test ni script de vérification lancé (audit en lecture seule), lecture du classeur non confrontée à un fichier réel du fournisseur, CSS et Psc_Envois / Psc_Mailer lus seulement là où le périmètre les appelle.

## Constats retenus (16)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [MEN-01](#men-01) | moyenne | incohérence | S | confirmé | Tableau de bord : une commande fournisseur en échec ou en attente est affichée « envoyée » |
| [MEN-02](#men-02) | basse | incohérence | M | confirmé | L'envoi d'un menu n'est possible que depuis une liste bornée aux 12 semaines les plus lointaines |
| [MEN-03](#men-03) | basse | incohérence | S | confirmé | L'e-mail du menu n'applique pas le filtre des jours fermés appliqué par le portail, la page publique et l'affiche |
| [MEN-04](#men-04) | basse | incohérence | S | confirmé | Psc_Menus::save() ne vérifie aucune écriture SQL : un échec est annoncé « Menu enregistré » |
| [MEN-05](#men-05) | basse | incohérence | M | confirmé | Annulation de la cantine d'une classe : familles prévenues et compteur affiché même si le retrait a été refusé |
| [MEN-06](#men-06) | basse | incohérence | M | confirmé | « Télécharger le fichier envoyé » régénère le classeur avec les réglages et le calendrier du jour |
| [MEN-07](#men-07) | basse | redondance | S | confirmé | Jours de service définis à sept endroits, dont du code mort dans Psc_Supplier_Orders |
| [MEN-08](#men-08) | basse | redondance | M | confirmé | Blocs copiés-collés entre commande fournisseur, choix des menus et notes |
| [MEN-09](#men-09) | basse | incohérence | S | non vérifié | Choix fournisseur : liste blanche d'erreurs qui a dérivé, messages WP_Error jamais affichés |
| [MEN-10](#men-10) | basse | incohérence | S | non vérifié | « Menus remplis » annoncé alors qu'un menu déjà envoyé a été conservé |
| [MEN-11](#men-11) | basse | incohérence | S | non vérifié | Libellés et documentation qui contredisent le comportement (commande fournisseur, affiche) |
| [MEN-12](#men-12) | basse | redondance | S | non vérifié | Enveloppes sans valeur ajoutée, alias et paramètres jamais passés |
| [MEN-13](#men-13) | basse | redondance | M | non vérifié | Découpage en lignes, normalisation et détection du bio réécrits à plusieurs endroits, avec des règles qui divergent |
| [MEN-14](#men-14) | basse | redondance | M | non vérifié | Rendu du menu des familles recopié dans trois gabarits |
| [MEN-15](#men-15) | basse | incohérence | S | non vérifié | « Aujourd'hui » pris en UTC dans le backoffice cantine, en heure du site ailleurs |
| [MEN-16](#men-16) | basse | incohérence | S | non vérifié | Notices de succès en type 'updated' (classe inexistante) dans Menus et Commande, 'success' dans Choix et Notes |

<a id="men-01"></a>

### MEN-01 — Tableau de bord : une commande fournisseur en échec ou en attente est affichée « envoyée »

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin.php:853`, `includes/class-psc-admin.php:860`, `includes/class-psc-supplier-orders.php:197`, `includes/class-psc-supplier-orders.php:219`, `templates/admin-supplier-orders.php:241`

**Constat.** Le bloc « À faire » du tableau de bord considère la commande de la semaine comme envoyée dès qu'une ligne existe dans psc_supplier_orders, sans regarder sent_at. Or Psc_Supplier_Orders::send() enregistre la commande AVANT l'envoi avec sent_at NULL, et la ligne reste telle quelle si le mail échoue. L'écran Commande fournisseur, lui, distingue bien « Échec de l'envoi » / « En attente d'envoi » d'après sent_at. Après un échec SMTP, le tableau de bord coche donc la tâche alors que le fournisseur n'a rien reçu.

**Preuve.** class-psc-admin.php:853 : `$order_sent = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . psc_table('supplier_orders') . ' WHERE semaine_debut = %s', $next_week));` puis `'done' => (bool) $order_sent`. class-psc-supplier-orders.php:204 : `'sent_at' => null,` ; :221 `return new WP_Error('psc_mail_failed', …)` sans supprimer la ligne. admin-supplier-orders.php:241 : `&lt;?php if ($h->sent_at): ?> … &lt;?php else: ?> … 'Échec de l’envoi'`.

**Correction proposée.** Ajouter `AND sent_at IS NOT NULL` à la requête du tableau de bord (ou exposer Psc_Supplier_Orders::sent_for_week()) et afficher un troisième état « en échec, à relancer » quand une ligne existe sans sent_at. Couvrir par un cas dans le scénario Playwright de la commande fournisseur.

**Contre-vérification (confirmé).** includes/class-psc-admin.php:853-862 teste la seule existence d'une ligne (`SELECT id … WHERE semaine_debut = %s`) et en déduit le libellé « envoyée » et `done`, sans lire `sent_at`. Or includes/class-psc-supplier-orders.php:197-205 insère la commande avec `sent_at => null` avant l'envoi, `finish()` (:219-222) renvoie `psc_mail_failed` sans toucher la ligne, et seul `deliver()` (:236) date l'envoi ; templates/admin-supplier-orders.php:241-246 distingue bien « Échec de l'envoi » / « En attente d'envoi ». Aucun contrôle amont ni décision de la feuille de route ne couvre ce cas, et la correction proposée (`AND sent_at IS NOT NULL` plus un état « en échec ») est juste. Gravité ramenée à moyenne : l'échec est annoncé immédiatement à l'écran d'envoi (notice `psc_mail_failed`, includes/class-psc-admin-cantine.php:198) et reste relançable dans l'historique ; le tableau de bord n'est qu'un indicateur secondaire, mais il coche à tort une tâche dont dépend la livraison des repas.

<a id="men-02"></a>

### MEN-02 — L'envoi d'un menu n'est possible que depuis une liste bornée aux 12 semaines les plus lointaines

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin-cantine.php:173`, `includes/class-psc-menus.php:335`, `templates/admin-menus.php:133`, `templates/admin-menus.php:179`, `includes/class-psc-menu-propositions.php:558`

**Constat.** Les boutons « Envoyer aux familles », « Relancer les échecs » et « Supprimer » n'existent que dans le tableau « Menus enregistrés », alimenté par Psc_Menus::recent(12), trié par semaine_debut décroissante. Depuis le choix des menus du fournisseur, remplir_menus() crée d'un coup les menus de toutes les semaines d'un classeur (plusieurs semaines d'avance). Dès que plus de 12 menus portent une date postérieure ou égale à la semaine à envoyer (deux classeurs traités d'avance, par exemple), le menu de la semaine prochaine sort de la liste : il reste modifiable par le sélecteur de semaine, mais ne peut plus être envoyé ni relancé. Le formulaire d'édition n'a aucun bouton d'envoi. Même troncature sans pagination pour l'historique des commandes (20), des classeurs (20) et des notes (30), sans conséquence bloquante.

**Preuve.** class-psc-admin-cantine.php:173 : `$recent  = Psc_Menus::recent(12);`. class-psc-menus.php:338 : `" ORDER BY semaine_debut DESC LIMIT $limit"`. admin-menus.php:180 : `&lt;input type="hidden" name="action" value="psc_send_menu">` uniquement dans la boucle `foreach ($recent as $m)`.

**Correction proposée.** Garantir que la semaine en cours d'édition figure toujours dans la liste (ou ajouter le bouton d'envoi sous le formulaire de la semaine affichée), et centrer la liste sur aujourd'hui (menus à venir en ordre croissant, puis historique paginé) plutôt que sur les 12 dates les plus lointaines.

**Contre-vérification (confirmé).** Les formulaires `psc_send_menu`, `psc_retry_menu` et `psc_delete_menu` n'existent que dans la boucle `foreach ($recent as $m)` de templates/admin-menus.php:179-205 (grep sur tout le dépôt : aucun autre point d'envoi), et `$recent` vient de `Psc_Menus::recent(12)` (includes/class-psc-admin-cantine.php:173), trié `semaine_debut DESC LIMIT` (includes/class-psc-menus.php:335-339). Le formulaire d'édition (templates/admin-menus.php:75-101) n'a qu'un bouton d'enregistrement, et `remplir_menus()` crée bien les menus de toutes les semaines d'un classeur (includes/class-psc-menu-propositions.php:536-560). Le défaut est donc réel, mais il ne se déclenche que si au moins 12 menus portent une date strictement postérieure à la semaine à envoyer, soit plus de trois mois de semaines ouvertes saisies d'avance : scénario plausible mais peu fréquent, d'où une gravité basse. La correction proposée (bouton d'envoi sous le formulaire de la semaine affichée, ou liste centrée sur aujourd'hui) est adaptée.

<a id="men-03"></a>

### MEN-03 — L'e-mail du menu n'applique pas le filtre des jours fermés appliqué par le portail, la page publique et l'affiche

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-mailer.php:574`, `includes/class-psc-frontend-menus.php:107`, `includes/class-psc-menu-affiche.php:72`, `includes/class-psc-menus.php:386`, `templates/admin-menus.php:139`, `includes/class-psc-admin.php:838`

**Constat.** Un jour fermé n'a jamais de menu : la règle est appliquée à l'enregistrement (Psc_Menus::save() vide le jour), à l'affichage familles (menu_days_for_week() saute les jours non scolaires) et sur l'affiche (data() ne garde que psc_open_days()). L'e-mail hebdomadaire, lui, parcourt jour_labels() et imprime tout jour non vide. Si la mairie pose une fermeture ponctuelle APRÈS avoir enregistré le menu (rien ne nettoie psc_menus à la fermeture : aucune référence à la table dans Psc_School_Calendar), le portail masque le jour mais l'e-mail envoyé aux familles l'annonce encore. La colonne « Aperçu » de la liste et le « saisi » du tableau de bord comptent aussi ces jours.

**Preuve.** class-psc-mailer.php:574-576 : `foreach (Psc_Menus::jour_labels() as $key => $label) { $content = trim((string) $menu->$key); if ($content === '') continue;` (aucun test d'ouverture). class-psc-frontend-menus.php:110 : `if (!psc_is_school_day($d_date)) continue;`. class-psc-menu-affiche.php:73 : `if (isset($open[$jour])) $jours[$jour] = $label;`.

**Correction proposée.** Créer un lecteur unique des jours servis d'un menu (par exemple Psc_Menus::days($menu) fondé sur psc_open_days()) et l'utiliser dans weekly_menu_parts(), menu_days_for_week(), la colonne « Aperçu » et le tableau de bord.

**Contre-vérification (confirmé).** `weekly_menu_parts()` (includes/class-psc-mailer.php:574-577) imprime tout jour non vide sans test d'ouverture, alors que `menu_days_for_week()` saute les jours non scolaires (includes/class-psc-frontend-menus.php:110) et que l'affiche ne garde que `psc_open_days()` (includes/class-psc-menu-affiche.php:67-74). `save()` ne vide un jour fermé qu'au moment de l'enregistrement (includes/class-psc-menus.php:378-386), et aucune classe hors du domaine des menus n'écrit dans `psc_menus` (grep : aucune référence dans le calendrier scolaire), donc une fermeture posée après l'enregistrement laisse le texte en base. La colonne « Aperçu » (templates/admin-menus.php:137-141) et le tableau de bord (includes/class-psc-admin.php:838-840) comptent aussi ces jours. Gravité abaissée : l'effet se limite à un plat annoncé par e-mail pour un jour fermé, sans conséquence sur la commande ni la facturation, les familles étant par ailleurs prévenues de la fermeture ; la correction par un lecteur unique des jours servis est pertinente.

<a id="men-04"></a>

### MEN-04 — Psc_Menus::save() ne vérifie aucune écriture SQL : un échec est annoncé « Menu enregistré »

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P2-02 (feuille de route §3) ne vise que la génération des factures ; les menus n'y figurent pas.

**Emplacements** : `includes/class-psc-menus.php:418`, `includes/class-psc-admin-cantine.php:66`, `includes/class-psc-menu-notes.php:410`, `includes/class-psc-menu-propositions.php:558`, `includes/class-psc-menu-notes.php:348`, `includes/class-psc-menu-notes.php:434`

**Constat.** save() ignore le retour de $wpdb->update() et de $wpdb->insert(). En mise à jour, l'id est renvoyé même si l'UPDATE a échoué ; en création, un INSERT refusé renvoie 0, que handle_save_menu() ne teste pas (seul is_wp_error() l'est). Dans les deux cas la mairie lit « Menu enregistré ». Les appelants en aval héritent du défaut : Psc_Menu_Notes::apply() passe la note à « appliquée » et remplir_menus() passe le classeur à « menus remplis » sur un UPDATE en échec. set_day() et ignore() des notes ne testent pas non plus leur écriture. À l'inverse, Psc_Supplier_Orders::send() et Psc_Menu_Propositions::save_choix() testent `false === …` : la discipline n'est pas la même dans le même domaine.

**Preuve.** class-psc-menus.php:418-427 : `if ($id) { $wpdb->update($t, $data, array('id' => $id), $format, array('%d')); } else { … $wpdb->insert($t, $data, $format); $id = (int) $wpdb->insert_id; } return $id;`. class-psc-admin-cantine.php:67-70 : `if (is_wp_error($result)) { self::redirect('psc_menus', 'invalid'); } self::redirect_to_menu(psc_week_start($semaine), 'saved');`.

**Correction proposée.** Faire renvoyer un WP_Error par save() quand update()/insert() renvoie false (ou quand insert_id vaut 0), afficher une notice d'échec dédiée dans handle_save_menu(), et tester le retour des update() de set_day(), ignore() et apply().

**Contre-vérification (confirmé).** `Psc_Menus::save()` n'examine ni le retour de `$wpdb->update()` ni celui de `$wpdb->insert()` et renvoie l'id tel quel (includes/class-psc-menus.php:418-427) ; `handle_save_menu()` ne teste que `is_wp_error()` avant de rediriger vers « saved » (includes/class-psc-admin-cantine.php:66-70). Les appelants `apply()` (includes/class-psc-menu-notes.php:410-413) et `remplir_menus()` (includes/class-psc-menu-propositions.php:558-559) testent `!$saved`, ce qui couvre un INSERT refusé (id 0) mais pas un UPDATE en échec ; `set_day()` (:348), l'UPDATE final d'`apply()` (:420-426) et `ignore()` (:438) ne lisent pas non plus leur retour. Le constat est exact, mais il ne se manifeste que sur une erreur SQL, rare sur cette installation unique : gravité basse. Précision sur la correction : il faut tester `false === $wpdb->update()` et non une valeur fausse, car `update()` renvoie 0 quand aucune ligne ne change.

<a id="men-05"></a>

### MEN-05 — Annulation de la cantine d'une classe : familles prévenues et compteur affiché même si le retrait a été refusé

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P2-04 (feuille de route §3) ne couvre que l'envoi hors file ; le résultat ignoré de toggle_exception() est nouveau.

**Emplacements** : `includes/class-psc-supplier-orders.php:335`, `includes/class-psc-supplier-orders.php:342`, `includes/class-psc-supplier-orders.php:346`, `includes/class-psc-admin-cantine.php:269`

**Constat.** cancel_class_meals() appelle Psc_Planning::toggle_exception() pour chaque enfant sans lire son résultat, alors que cette méthode renvoie un statut de refus ('invalid', 'day_closed', 'error' après ROLLBACK). Quel que soit le résultat, chaque famille reçoit l'e-mail « Cantine annulée… Cette prestation ne sera pas facturée » et l'écran annonce count($rows) enfants « sans cantine ce jour-là ». En cas d'erreur d'écriture, le repas reste déclaré, commandé et facturé, à l'inverse de ce qui a été écrit à la famille. Aucun des envois n'est non plus vérifié.

**Preuve.** class-psc-supplier-orders.php:335-337 : `foreach ($rows as $r) { Psc_Planning::toggle_exception((int) $r->child_id, $date, $r->service, false, true); }` ; :342-346 : `foreach ($by_family as $fam) { Psc_Mailer::send_cantine_cancelled($fam, $date, $classe_label, $reason); } return count($rows);`. class-psc-planning.php:756 : `if (false === $written) { return self::abort_write(); }` (renvoie `array('status' => 'error')`).

**Correction proposée.** Ne retenir que les enfants dont toggle_exception() renvoie 'added' ou 'removed', ne prévenir que leurs familles, renvoyer le nombre réel et signaler les refus à l'écran. À traiter avec le passage de cet envoi dans Psc_Envois.

**Contre-vérification (confirmé).** `cancel_class_meals()` appelle `Psc_Planning::toggle_exception()` sans lire son résultat (includes/class-psc-supplier-orders.php:335-337), envoie ensuite le mail à chaque famille (:342-344) et renvoie `count($rows)` (:346), que includes/class-psc-admin-cantine.php:269-276 affiche tel quel. `toggle_exception()` peut bien renvoyer un refus (includes/class-psc-planning.php:710-718, 737-739, 756-758, 775-777). En pratique les statuts `invalid` et `day_closed` sont inatteignables ici, puisque les lignes viennent de `cantine_registrations_for_class_day()` fondé sur `is_declared()` et que la mairie passe `ignore_lock = true` ; il reste le statut `error` (échec d'écriture, verrou `FOR UPDATE` expiré, COMMIT refusé), rare mais avec la conséquence décrite : repas toujours déclaré et facturé alors que la famille a reçu l'inverse. La feuille de route (docs/feuille-de-route.md:72, P2-04) ne liste que l'envoi hors file, pas ce retour ignoré ; la correction proposée est bonne.

<a id="men-06"></a>

### MEN-06 — « Télécharger le fichier envoyé » régénère le classeur avec les réglages et le calendrier du jour

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-menu-choix-detail.php:261`, `includes/class-psc-admin-menu-propositions.php:137`, `includes/class-psc-menu-propositions.php:355`, `includes/class-psc-menu-propositions.php:189`, `includes/class-psc-menu-propositions.php:627`

**Constat.** À l'envoi, le sujet, le corps et les choix sont figés en base (« les choix effectifs sont figés avec le mail »), mais le classeur joint ne l'est pas : build_file() le recompose à chaque appel depuis marks(), qui relit l'option psc_supplier_etablissement et recalcule les jours ouverts par psc_open_days(). Après l'envoi, une fermeture ajoutée au calendrier ou un nom d'établissement modifié changent donc le fichier proposé sous le libellé « Télécharger le fichier envoyé » (croix en moins, autre en-tête), ainsi que le récapitulatif et l'état des menus de l'écran de suivi. Une relance après échec joint de même un fichier qui peut différer du corps de mail figé.

**Preuve.** admin-menu-choix-detail.php:261 : `esc_html_e('Télécharger le fichier envoyé', …)`. class-psc-menu-propositions.php:355-357 : `$semaines = self::semaines($row); $choix = self::choix($row, $semaines); $etab = self::etablissement();` ; :189 : `foreach (psc_open_days($monday) as $jour => $date) {` ; :625-627 : `// Les choix effectifs (suggestions comprises) sont figés avec le mail … 'choix_json' => wp_json_encode(self::choix($row)),`.

**Correction proposée.** Figer à l'envoi ce dont dépend le fichier (cellules de marks() dans une colonne JSON, ou copie du fichier rempli dans le répertoire privé) et servir cet instantané après l'envoi ; à défaut, renommer le bouton « Régénérer le fichier d'après les choix ».

**Contre-vérification (confirmé).** Le bouton « Télécharger le fichier envoyé » (templates/admin-menu-choix-detail.php:261) appelle `handle_download()`, qui régénère le fichier par `build_file()` (includes/class-psc-admin-menu-propositions.php:137-143), lequel repasse par `marks()` : relecture de l'option d'établissement et de `semaines()`, filtré par `psc_open_days()` du jour (includes/class-psc-menu-propositions.php:355-357 et :189). À l'envoi, seuls le destinataire, le sujet, le corps et `choix_json` sont figés (:620-628) ; `deliver()` reconstruit aussi le fichier à chaque tentative (:681), donc une relance peut joindre un classeur différent du corps figé. Aucune décision du §6 de la feuille de route ne couvre ce point (elle impose seulement de renvoyer le classeur rempli). Gravité abaissée : l'écart n'apparaît que si une fermeture ou le nom de l'établissement change après l'envoi, et ne touche que la fidélité de l'archive téléchargée, le mail parti restant inchangé chez le fournisseur.

<a id="men-07"></a>

### MEN-07 — Jours de service définis à sept endroits, dont du code mort dans Psc_Supplier_Orders

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-supplier-orders.php:14`, `includes/class-psc-supplier-orders.php:17`, `includes/class-psc-supplier-orders.php:19`, `includes/class-psc-menus.php:14`, `includes/class-psc-menus.php:17`, `includes/helpers/school-calendar.php:32`, `includes/class-psc-menu-notes.php:35`, `includes/class-psc-admin-menu-propositions.php:200`, `templates/admin-menu-note-detail.php:17`, `templates/admin-supplier-orders.php:65`, `templates/email/supplier-order.php:66`

**Constat.** La liste lundi/mardi/jeudi/vendredi et ses décalages existent dans Psc_Menus::JOURS et JOUR_OFFSETS, Psc_Supplier_Orders::JOURS et JOUR_OFFSETS, psc_service_jour_offsets() (dont le commentaire dit « Partagé par les menus de cantine et les commandes fournisseur » alors qu'aucune de ces deux classes ne l'appelle), Psc_Menu_Notes::JOURS_ISO, une liste littérale dans grille_jours() et un tableau en dur dans le gabarit d'une note. Dans Psc_Supplier_Orders, JOURS et jour_labels() ne sont utilisés nulle part (grep sur le dépôt, tests et bin compris) et JOUR_OFFSETS ne sert qu'à bin/seed-supplier-order.php. Faute d'utiliser jour_labels(), l'aperçu et l'e-mail de commande fabriquent le libellé par ucfirst() de la clé, non traduisible.

**Preuve.** `grep -rnE "Psc_Supplier_Orders::(JOURS|JOUR_OFFSETS|jour_labels)"` : une seule occurrence, bin/seed-supplier-order.php:72 (JOUR_OFFSETS) ; aucun `self::JOURS`, `self::JOUR_OFFSETS` ni `self::jour_labels` dans la classe. admin-supplier-orders.php:65 et email/supplier-order.php:66 : `echo esc_html(ucfirst($jour));`. class-psc-frontend-menus.php:87 : `foreach (Psc_Menus::JOUR_OFFSETS as $offset)`.

**Correction proposée.** Garder une seule source (psc_service_jour_offsets() et Psc_Menus::jour_labels()), supprimer Psc_Supplier_Orders::JOURS, JOUR_OFFSETS et jour_labels() (adapter le script de seed), dériver JOURS_ISO et Psc_Menus::JOUR_OFFSETS du helper, et remplacer ucfirst($jour) par le libellé traduit.

**Contre-vérification (confirmé).** Le code mort est avéré : Psc_Supplier_Orders::JOURS (includes/class-psc-supplier-orders.php:14) et jour_labels() (:19) n'ont aucun appelant dans le dépôt (PHP, JS, tests, bin, gabarits, aucun accès dynamique), et JOUR_OFFSETS (:17) ne sert qu'à bin/seed-supplier-order.php:72 ; la classe tire ses jours de psc_open_days() (:80). Les doublons Psc_Menus::JOURS/JOUR_OFFSETS (includes/class-psc-menus.php:14,17), psc_service_jour_offsets() (includes/helpers/school-calendar.php:32) et JOURS_ISO (includes/class-psc-menu-notes.php:35) existent, ainsi que ucfirst($jour) dans templates/admin-supplier-orders.php:65 et templates/email/supplier-order.php:66. Deux nuances : le compte de « sept endroits » est gonflé, car grille_jours() (includes/class-psc-admin-menu-propositions.php:200, cinq jours avec le mercredi, grille du classeur) et templates/admin-menu-note-detail.php:17 (sept jours, comparaison avec jour_cite) ne sont pas des listes de jours de service ; et le commentaire du helper n'est pas faux, les deux classes le partagent indirectement via psc_open_days() (supplier-orders:80, menus:343). Gravité ramenée à basse : aucun bug, les clés étant françaises ucfirst() rend exactement le libellé français sur cette installation unique, et rien dans la feuille de route n'en fait un choix assumé ni un point déjà ouvert. Correction à préciser : une constante PHP ne peut pas être « dérivée » d'une fonction ; il faut soit faire renvoyer la constante par le helper, soit remplacer les deux usages de Psc_Menus::JOUR_OFFSETS (includes/class-psc-frontend-menus.php:87,108) par le helper, en conservant Psc_Menus::JOURS (utilisé par bin/verify-menu-types.php:67 et tests/integration/menu-origin.php:18).

<a id="men-08"></a>

### MEN-08 — Blocs copiés-collés entre commande fournisseur, choix des menus et notes

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-supplier-orders.php:173`, `includes/class-psc-supplier-orders.php:219`, `includes/class-psc-menu-propositions.php:585`, `includes/class-psc-menu-propositions.php:646`, `includes/class-psc-admin-menu-propositions.php:48`, `includes/class-psc-admin-menu-notes.php:36`, `includes/class-psc-menu-xlsx.php:181`, `includes/class-psc-menu-docx.php:72`

**Constat.** Trois paires quasi identiques. (1) L'envoi au fournisseur : même contrôle d'idempotence par lot, même test de l'adresse avec la même phrase, même instantané puis Psc_Envois::lancer(…, null), et une méthode finish() identique ligne pour ligne dans Psc_Supplier_Orders et Psc_Menu_Propositions. (2) Le contrôle du fichier déposé (présence, UPLOAD_ERR_\*, is_uploaded_file, nom) recopié dans les deux handle_import(). (3) La traduction des erreurs Psc_Ooxml, recopiée dans Psc_Menu_Xlsx::erreur() et Psc_Menu_Docx::erreur() au préfixe près. Une correction faite d'un côté ne sera pas reportée de l'autre.

**Preuve.** class-psc-supplier-orders.php:219-222 et class-psc-menu-propositions.php:646-649 : `if ($bilan['total'] > 0 && $bilan[Psc_Envois::ACCEPTE] === $bilan['total']) return …; return new WP_Error('psc_mail_failed', __("L'envoi du mail a échoué.", …));`. class-psc-admin-menu-propositions.php:48-58 et class-psc-admin-menu-notes.php:36-46 : même suite `$file = isset($_FILES['fichier']) … UPLOAD_ERR_NO_FILE … UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE … is_uploaded_file`.

**Correction proposée.** Extraire un envoi « objet sans foyer vers le fournisseur » (adresse, lot, bilan vers résultat) partagé par les deux classes, un helper psc_uploaded_file($champ) rendant le fichier ou un code d'erreur, et une méthode Psc_Ooxml::translate($error, $prefixe, $libelle_format).

**Contre-vérification (confirmé).** Les trois recopies existent aux lignes citées : test de l'adresse fournisseur avec la même phrase (includes/class-psc-supplier-orders.php:188-194 et includes/class-psc-menu-propositions.php:602-608), finish() identique au nom de variable près (:219-222 et :646-649), contrôle du fichier déposé identique aux codes de notice près (includes/class-psc-admin-menu-propositions.php:48-58 et includes/class-psc-admin-menu-notes.php:36-46), erreur() identique au préfixe et au dernier message près (includes/class-psc-menu-xlsx.php:181 et includes/class-psc-menu-docx.php:72). Le constat est toutefois surévalué : le contrôle d'idempotence n'est pas le même (recherche par type+lot d'un côté, par type+objet_id+lot de l'autre, supplier-orders:177-180 contre menu-propositions:591-594) et le cœur des deux send() diffère (insertion contre mise à jour, verrou de statut, croix, fichier source) ; la traduction par lecteur des erreurs Psc_Ooxml est un choix de conception documenté (includes/class-psc-ooxml.php:9-12), déjà en partie factorisé par Psc_Ooxml::reason() (:91). Une divergence existe déjà, ce qui étaye le risque : psc_docx_illisible a sa notice (class-psc-admin-menu-notes.php:105) alors que psc_xlsx_illisible n'est pas dans la liste connue (class-psc-admin-menu-propositions.php:38) et retombe sur le message générique. Gravité basse : une trentaine de lignes au total, aucun défaut fonctionnel, rien dans la feuille de route. La correction proposée est trop ambitieuse pour (1) : un helper rendant l'adresse fournisseur ou le WP_Error et une méthode Psc_Envois convertissant le bilan en résultat suffisent ; pour (3), il faut conserver les préfixes psc_xlsx_/psc_docx_ dont dépendent les notices et garder des chaînes littérales dans __() pour l'extraction i18n.

<a id="men-09"></a>

### MEN-09 — Choix fournisseur : liste blanche d'erreurs qui a dérivé, messages WP_Error jamais affichés

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-menu-propositions.php:37`, `includes/class-psc-menu-xlsx.php:186`, `includes/class-psc-menu-xlsx.php:828`, `includes/class-psc-menu-propositions.php:112`, `includes/class-psc-admin-menu-notes.php:29`, `includes/class-psc-admin-menu-notes.php:105`

**Constat.** Psc_Admin_Menu_Propositions::error_msg() tient à la main la liste des codes connus ; psc_xlsx_illisible, psc_xlsx_ecriture et psc_proposition_stockage n'y figurent pas et retombent sur « Une erreur est survenue. ». L'onglet Notes dérive au contraire sa liste de notices() et affiche « Le fichier n'a pas pu être lu. » pour le même défaut sur un .docx. Par ailleurs les messages traduisibles portés par les WP_Error de Psc_Menu_Xlsx, Psc_Menu_Docx, Psc_Menu_Propositions et Psc_Menu_Notes ne sont lus nulle part (aucun get_error_message() dans ces écrans : seul le code sert) et doublonnent ceux de notices(), parfois avec un autre texte.

**Preuve.** class-psc-admin-menu-propositions.php:37-42 : `$known = array('psc_xlsx_format', 'psc_xlsx_taille', 'psc_xlsx_aucune_semaine', 'psc_xlsx_extension', 'psc_no_supplier_email', …); return in_array($code, $known, true) ? $code : 'choix_erreur';`. class-psc-menu-xlsx.php:186 : `return new WP_Error('psc_xlsx_illisible', __('Le fichier n’a pas pu être lu.', …));`. class-psc-admin-menu-notes.php:29 : `$known = array_keys(self::notices());`.

**Correction proposée.** Dériver $known de array_keys(self::notices()) comme pour les notes, ajouter les trois notices manquantes, et ne garder qu'une source de texte (codes seuls dans les WP_Error internes, ou notices construites à partir de get_error_message()).

<a id="men-10"></a>

### MEN-10 — « Menus remplis » annoncé alors qu'un menu déjà envoyé a été conservé

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menu-propositions.php:551`, `includes/class-psc-menu-propositions.php:562`, `includes/class-psc-admin-menu-propositions.php:99`, `includes/class-psc-admin-menu-propositions.php:165`, `includes/class-psc-menu-propositions.php:46`

**Constat.** remplir_menus() ne refuse le statut « menus_remplis » qu'en présence d'une erreur. Une semaine dont le menu déjà envoyé aux familles diffère est marquée « conserve » (non remplacée, en attente de la confirmation de la mairie), ce qui n'empêche ni le passage au statut « Réponse envoyée, menus remplis » ni la notice de succès « Les menus des semaines choisies ont été remplis ». Seul le récapitulatif de la semaine, plus bas, dit que le menu n'a pas été remplacé.

**Preuve.** class-psc-menu-propositions.php:551-553 : `} elseif ($info['etat'] === 'envoye_different' && !in_array($semaine, $forcer, true)) { $out[$semaine] = 'conserve'; continue; }` ; :562 : `if (!in_array('erreur', $out, true) && $row->statut !== self::BROUILLON && empty($row->menus_remplis_at)) {` puis `'statut' => self::MENUS_REMPLIS`. class-psc-admin-menu-propositions.php:99 : `$row->statut === Psc_Menu_Propositions::MENUS_REMPLIS ? 'choix_envoyes' : 'choix_envoyes_menus_a_remplir'`.

**Correction proposée.** Faire remonter la présence de semaines conservées (retour de remplir_menus() ou etat_menus()) et afficher une notice dédiée « réponse envoyée ; N menu(s) déjà envoyé(s) aux familles non remplacé(s) : confirmez sous la semaine concernée ».

<a id="men-11"></a>

### MEN-11 — Libellés et documentation qui contredisent le comportement (commande fournisseur, affiche)

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-supplier-orders.php:27`, `templates/admin-supplier-orders.php:85`, `includes/class-psc-supplier-orders.php:64`, `includes/class-psc-supplier-orders.php:117`, `documentation/gestion-quotidienne/commande-fournisseur.md:29`, `documentation/gestion-quotidienne/menus-cantine.md:74`, `templates/email/supplier-order.php:38`

**Constat.** (1) L'écran Commande annonce des quantités « par classe » alors que le calcul et le tableau sont par jour et par régime (« Plus aucun découpage par classe »). (2) L'aide sous le tableau dit que « les enfants porteurs d'une allergie alimentaire » ne sont pas comptés pour le goûter ; le code n'exclut que le statut « cantine sans repas » posé par la mairie : un enfant simplement signalé allergique par sa famille reste compté, conformément à la décision du 15/10/2026 mais à l'inverse du libellé. (3) La documentation nomme le bouton « Annuler la cantine de la classe » ; l'écran porte « Annuler la cantine pour une classe » et « Annuler la cantine ». (4) La page Menus de cantine énumère les mentions de l'affiche sans la viande bovine française, que l'affiche rend pourtant. (5) « Semaine du » est écrit en dur dans l'e-mail de commande, hors __().

**Preuve.** admin-supplier-orders.php:27 : `"Nombre de repas de cantine et de goûters (garderie du soir) par classe, pour la semaine choisie. …"` ; :85 : `"… Les enfants porteurs d'une allergie alimentaire apportent le leur : ils ne sont pas comptés."`. class-psc-supplier-orders.php:117 : `if (Psc_Sans_Repas::on((int) $child->id, $date)) continue;`. menus-cantine.md:74 : « les autres mentions (durable, local, cuisine, cru de saison, végétarien, porc) leur icône ».

**Correction proposée.** Réécrire les deux phrases de l'écran (« par jour et par régime » ; « les enfants au statut cantine sans repas apportent leur goûter »), aligner le nom du bouton dans la documentation, ajouter la viande bovine française à la liste, passer « Semaine du » par esc_html__().

<a id="men-12"></a>

### MEN-12 — Enveloppes sans valeur ajoutée, alias et paramètres jamais passés

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menus.php:342`, `includes/class-psc-menus.php:347`, `includes/class-psc-menu-propositions.php:38`, `includes/class-psc-menu-xlsx.php:53`, `includes/class-psc-menu-xlsx.php:27`, `includes/class-psc-frontend-menus.php:86`, `includes/class-psc-frontend-menus.php:189`, `includes/class-psc-frontend-menus.php:123`, `includes/class-psc-menu-affiche.php:31`, `templates/affiche-menu.php:152`

**Constat.** Psc_Menus::open_days() et next_open_week() ne font que relayer psc_open_days() et psc_next_open_week(), que le reste du périmètre appelle directement. Psc_Menu_Propositions::categories() relaie Psc_Menus::type_labels(). Psc_Menu_Xlsx::CATEGORIES recopie Psc_Menus::TYPES (un script de vérification existe pour contrôler leur égalité) et Psc_Menu_Xlsx::MAX_FILE_SIZE est un alias de Psc_Ooxml::MAX_FILE_SIZE. Psc_Frontend_Menus::week_has_school_day() réécrit `!empty(psc_open_days())` et menu_days_for_week() refait la même boucle. guest_menu_data() déclare deux paramètres que son unique appelant ne passe jamais. week_range_label() et Psc_Menu_Affiche::titre_semaine() composent le même libellé de semaine à l'année près. Dans l'affiche, le test `$legende['label'] !== ''` est toujours vrai.

**Preuve.** class-psc-menus.php:342-344 : `public static function open_days($monday) { return psc_open_days($monday); }`. bin/verify-menu-types.php:71 : `$check(Psc_Menus::TYPES === Psc_Menu_Xlsx::CATEGORIES, …)`. class-psc-frontend.php:677 : `Psc_Frontend_Menus::guest_menu_data();` (seul appel). class-psc-frontend-menus.php:87-90 : `foreach (Psc_Menus::JOUR_OFFSETS as $offset) { … if (psc_is_school_day($day_date)) return true; }`.

**Correction proposée.** Supprimer les deux relais et l'alias, remplacer CATEGORIES par Psc_Menus::TYPES, réécrire week_has_school_day() et menu_days_for_week() sur psc_open_days(), retirer les paramètres inutiles de guest_menu_data(), donner à week_range_label() un paramètre « avec année » et supprimer titre_semaine().

<a id="men-13"></a>

### MEN-13 — Découpage en lignes, normalisation et détection du bio réécrits à plusieurs endroits, avec des règles qui divergent

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-menu-propositions.php:211`, `includes/class-psc-menu-notes.php:254`, `includes/class-psc-menu-notes.php:261`, `includes/class-psc-menu-xlsx.php:448`, `includes/class-psc-menu-notes.php:231`, `includes/class-psc-menus.php:57`, `includes/class-psc-menu-notes.php:219`, `includes/class-psc-menu-notes.php:376`, `includes/class-psc-menus.php:116`, `includes/class-psc-menus.php:74`, `includes/class-psc-menu-xlsx.php:921`

**Constat.** La regex `/\bbio\b/iu` existe trois fois (MOTS_MENTIONS, est_bio(), trouver()). est_bio() colore la grille d'après le seul texte alors que la mention 'bio' lue sur le pictogramme est déjà dans `$plat['m']` : un plat bio signalé par pictogramme sans le mot n'a pas le fond vert annoncé par la légende. trouver() juge « bio » une ligne de menu à la seule présence d'une étoile, ce qui prend `\*\*` (durable) pour du bio et ignore `#bio`, à l'inverse de parse_menu_lines(). mots() recopie la regex des mots-clés de label_rules(). Le découpage d'un jour en lignes existe en trois versions (Psc_Menus::lines(), lignes_du_jour(), la fermeture $clean d'apply()) qui ne retiennent pas les mêmes lignes (lines() écarte celles sans plat, les deux autres non). Deux normalisations sans accent coexistent (tag_key() par strtr, Psc_Menu_Xlsx::key() par remove_accents()).

**Preuve.** class-psc-menu-notes.php:261 : `$agree = ($bio === (strpos((string) $ligne, '\*') !== false)) ? 1 : 0;` face à class-psc-menus.php:68 : `'suffixes' => array('durable' => '\\*\\*\s\*$', 'bio' => '\\*\s\*$')`. class-psc-admin-menu-propositions.php:212 : `return (bool) preg_match('/\bbio\b/iu', (string) $texte);` face à admin-menu-choix-detail.php:159 : `if (!empty($psc_plat['m']) && is_array($psc_plat['m']))`.

**Correction proposée.** S'appuyer sur Psc_Menus::parse_menu_lines() pour savoir si une ligne de menu est bio, sur `in_array('bio', $plat['m'])` pour la grille, exposer Psc_Menus::lines() comme unique découpage, et faire appeler Psc_Menu_Xlsx::key() par tag_key().

<a id="men-14"></a>

### MEN-14 — Rendu du menu des familles recopié dans trois gabarits

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `templates/portal-menu-block.php:15`, `templates/guest-menu.php:16`, `templates/portal-dashboard.php:78`, `includes/class-psc-menus.php:446`, `includes/class-psc-menus.php:462`

**Constat.** Le bloc « tableau des jours, légende, origine de la viande, message vacances ou non renseigné » est écrit trois fois : portal-menu-block.php:15-36 et guest-menu.php:16-37 ne diffèrent que par le préfixe de classe et les data-testid, portal-dashboard.php:78-100 en est une troisième variante. Les deux phrases d'état sont répétées dans les trois fichiers (et une quatrième fois dans l'e-mail). Dans le même esprit, recipients() et opted_out_count() répètent la même requête au drapeau menu_emails près, et recipients() charge `p.\*` alors que ses deux appelants n'en tirent qu'un nombre ou la liste des id.

**Preuve.** portal-menu-block.php:33 et guest-menu.php:34 : `esc_html_e("Pas d'école cette semaine (vacances scolaires) : pas de périscolaire ni de cantine.", …)` ; même phrase portal-dashboard.php:87. class-psc-admin-cantine.php:177 : `count(Psc_Menus::recipients())` ; class-psc-menus.php:533 : `wp_list_pluck(self::recipients(), 'id')`.

**Correction proposée.** Un gabarit partiel templates/partials/menu-semaine.php paramétré (préfixe de classe, testid, table ou blocs) inclus par les trois écrans ; une requête unique paramétrée par menu_emails ne rendant que les id.

<a id="men-15"></a>

### MEN-15 — « Aujourd'hui » pris en UTC dans le backoffice cantine, en heure du site ailleurs

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Recoupe** : COH-09.

**Emplacements** : `includes/class-psc-admin-cantine.php:168`, `includes/class-psc-admin-cantine.php:321`, `includes/class-psc-admin.php:832`, `includes/class-psc-admin-menu-print.php:24`, `includes/class-psc-frontend-menus.php:161`

**Constat.** La semaine proposée par défaut dans « Menus de la semaine », dans « Commande fournisseur » et dans le bloc « À faire » du tableau de bord part de gmdate('Y-m-d', strtotime('+7 days')), donc de la date UTC. L'onglet « Imprimer » et le portail partent de current_time('Y-m-d') (heure du site, Europe/Paris), comme le demande AGENTS.md §4.1. Entre minuit et 1 h ou 2 h du matin le lundi, heure de Paris, les deux calculs ne désignent pas la même semaine. Les autres gmdate() du périmètre ne sont que de l'arithmétique sur une date donnée et ne posent pas de problème.

**Preuve.** class-psc-admin-cantine.php:168 : `: Psc_Menus::next_open_week(gmdate('Y-m-d', strtotime('+7 days')));` ; class-psc-admin-menu-print.php:24 : `$debut = psc_next_open_week(current_time('Y-m-d'));` ; class-psc-frontend-menus.php:161 : `$menu_week = psc_week_start(current_time('Y-m-d'));`.

**Correction proposée.** Remplacer les trois gmdate('Y-m-d', strtotime('+7 days')) par wp_date('Y-m-d', time() + WEEK_IN_SECONDS) ou un helper commun psc_today_plus(7).

<a id="men-16"></a>

### MEN-16 — Notices de succès en type 'updated' (classe inexistante) dans Menus et Commande, 'success' dans Choix et Notes

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-menus.php:7`, `templates/admin-menus.php:8`, `templates/admin-menus.php:11`, `templates/admin-supplier-orders.php:7`, `templates/admin-supplier-orders.php:19`, `templates/admin-supplier-orders.php:20`, `includes/helpers/admin-ui.php:31`

**Constat.** psc_admin_notice() documente les types « success | error | warning | info » et produit la classe `notice-&lt;type>`. Les onglets « Menus de la semaine » et « Commande » passent 'updated' : la classe rendue, `notice-updated`, n'existe pas dans WordPress (le succès se stylise par `.notice-success` ou `div.updated`), et la feuille assets/css/admin.css ne la définit pas. Ces confirmations (« Menu enregistré », « Commande envoyée au fournisseur »…) s'affichent donc sans le liseré vert, alors que celles des onglets Choix et Notes, du même écran, l'ont. Le même défaut existe dans templates/admin-factures.php et includes/class-psc-sidscm.php (12 occurrences au total, hors périmètre pour ces deux fichiers).

**Preuve.** admin-menus.php:7 : `'saved' => array('updated', __('Menu enregistré.', …)),` ; admin-ui.php:30-31 : `'&lt;div class="notice notice-%1$s%2$s"%3$s>…', esc_attr($type),` ; class-psc-admin-menu-notes.php:98 : `'note_appliquee' => array('success', …)`.

**Correction proposée.** Remplacer 'updated' par 'success' dans les cartes de notices (ou faire accepter 'updated' comme alias dans psc_admin_notice()).
