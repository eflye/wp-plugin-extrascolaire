# Audit du 11/12/2026 — Commentaires — includes (impersonation à privacy)

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre : 20 fichiers de includes (11 779 lignes ; chemins des constats relatifs à la racine du dépôt), soit 777 blocs de commentaires (2 757 lignes, 23 % du code), dont 69 annotations d'outillage (58 « translators: », 11 « phpcs: ») à conserver. Environ 115 blocs (15 %) sont superflus : 83 sont des lignes de bannières de section (36 bannières, la plupart sur trois lignes), le reste des paraphrases concentrées dans le rendu PDF de class-psc-invoices.php, class-psc-mailer.php et class-psc-parents.php ; aucun code désactivé en commentaire, aucun TODO/FIXME. Les cinq fichiers les plus chargés sont class-psc-invoices.php (104 blocs), class-psc-parents.php (84), class-psc-mailer.php (73), class-psc-menu-xlsx.php (71) et class-psc-planning.php (71). Le vrai sujet n'est pas le volume mais l'exactitude : 19 commentaires faux ou périmés, dont deux touchent une règle de la mairie (statut d'envoi d'une facture régénérée ; « détail » des allergies supprimé depuis le schéma 4.20.0). Sain : installer, impersonation, key-rotation, login-tokens, ooxml, menu-docx, menu-affiche, menu-notes, menu-xlsx, pickup-persons, privacy et messages-\* portent presque uniquement des « pourquoi » (décisions, pièges, RGPD, concurrence), et les bannières de menu-xlsx (4), pickup-persons (4), menu-notes (3), privacy (3), planning (2) restent sous le seuil de signalement. Non couvert : les renvois vers le code hors périmètre n'ont été vérifiés que par grep (existence des symboles, pas leur comportement) ; includes/helpers/session.php:66-68 porte le même commentaire de transition périmé que class-psc-parents.php ; hors mission, relevé au passage et non instruit : la chaîne d'e-mail includes/class-psc-mailer.php:429 promet encore de « lire le détail » d'une information de santé qui n'existe plus, le résumé d'audit des personnes autorisées porte « Prénom Nom (e-mail) » (includes/class-psc-pickup-persons.php:304-305 et 355-357, réécrit à l'effacement par Psc_Audit::forget_rows), et AGENTS.md cite Psc_Installer::MIGRATIONS alors que la constante est STEPS (includes/class-psc-installer.php:73).

## Constats retenus (26)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [CMB-01](#cmb-01) | haute | commentaire | S | non vérifié | Facture : le docblock de generate_one() affirme que régénérer « conserve le statut d'envoi », le code fait l'inverse |
| [CMB-02](#cmb-02) | haute | commentaire | S | non vérifié | Allergies : le commentaire dit que « le détail (fiches anciennes) reste consultable dans le backoffice », il a été supprimé en 4.20.0 |
| [CMB-03](#cmb-03) | moyenne | commentaire | S | non vérifié | Planning : deux affirmations d'exclusivité fausses (« aucun autre code ne lit psc_pattern ou psc_exception », « seul endroit qui touche psc_pattern ») |
| [CMB-04](#cmb-04) | moyenne | commentaire | S | non vérifié | get_by_email() : « second_parent_email ne porte pas de contrainte UNIQUE » alors que l'installateur pose cet index |
| [CMB-05](#cmb-05) | moyenne | commentaire | S | non vérifié | Cookie de session : commentaires de transition (« le temps qu'ils s'éteignent d'eux-mêmes, 12 h ») sur des formats disparus depuis octobre |
| [CMB-06](#cmb-06) | moyenne | commentaire | S | non vérifié | current() : « la validité est recalculée à chaque appel » alors que le résultat est mémorisé pour la requête |
| [CMB-07](#cmb-07) | moyenne | commentaire | S | non vérifié | send_login_link() : « renvoie toujours true » alors que la fonction renvoie le résultat de l'envoi |
| [CMB-08](#cmb-08) | moyenne | commentaire | S | non vérifié | En-tête de Psc_Menus : « jamais de cron » et « routage dans Psc_Admin, comme Psc_Invoices et Psc_Requests », tous deux périmés |
| [CMB-09](#cmb-09) | moyenne | commentaire | S | non vérifié | Docblocks orphelins empilés : Psc_Menus::send() annonce « renvoie le nombre d'e-mails » juste au-dessus du vrai docblock (bilan de lot) |
| [CMB-10](#cmb-10) | moyenne | commentaire | S | non vérifié | Psc_Mailer::send() : « repli texte brut dans les en-têtes » qui n'existe pas |
| [CMB-11](#cmb-11) | moyenne | commentaire | S | non vérifié | notify_food_allergy() : le docblock documente un paramètre $previous qui n'est plus lu |
| [CMB-12](#cmb-12) | moyenne | commentaire | S | non vérifié | _build_diff_table() : « partagé entre le récap parent et la correction admin », un seul appelant |
| [CMB-13](#cmb-13) | moyenne | commentaire | S | non vérifié | Docblock « liste des factures pour un mois » posé sur set_payment_received() |
| [CMB-14](#cmb-14) | moyenne | commentaire | S | non vérifié | PHPDoc de build_pdf() périmé : clé de $grid, nature de $services, $version absent |
| [CMB-15](#cmb-15) | moyenne | commentaire | S | non vérifié | declared_for() : le docblock annonce l'application de la règle de facturation, la fonction ne fait que lire les déclarations |
| [CMB-16](#cmb-16) | moyenne | commentaire | S | non vérifié | download() : « téléchargement admin » alors que le portail famille passe par la même méthode, sans contrôle interne |
| [CMB-17](#cmb-17) | moyenne | commentaire | S | non vérifié | month_state() : valeurs d'origine documentées (exception_add \| exception_remove) que le code ne produit pas |
| [CMB-18](#cmb-18) | moyenne | commentaire | S | non vérifié | « Verrou 48 h » écrit en dur dans les commentaires alors que le délai est un réglage de l'année scolaire |
| [CMB-19](#cmb-19) | moyenne | commentaire | S | non vérifié | Consultation mairie : « futur écran de confirmation » alors que l'écran existe |
| [CMB-20](#cmb-20) | basse | commentaire | S | non vérifié | class-psc-mailer.php : bannières de section (dont deux mal bornées) et marqueurs de paragraphe |
| [CMB-21](#cmb-21) | basse | commentaire | S | non vérifié | class-psc-invoices.php : paraphrases du rendu PDF, restes en anglais et PHPDoc qui répètent la signature |
| [CMB-22](#cmb-22) | basse | commentaire | S | non vérifié | class-psc-parents.php : six bannières de section et quelques paraphrases d'attributs |
| [CMB-23](#cmb-23) | basse | commentaire | S | non vérifié | class-psc-menu-propositions.php : cinq bannières de section de trois lignes |
| [CMB-24](#cmb-24) | basse | commentaire | S | non vérifié | Lecture xlsx : seuil `$fond_vege > 1` non expliqué (identifiants de fond réservés d'Excel) |
| [CMB-25](#cmb-25) | basse | commentaire | S | non vérifié | Lecture xlsx : valeurs par défaut et bornes de boucle sans justification (15.0, 8.43, +200, 50) |
| [CMB-26](#cmb-26) | basse | commentaire | S | non vérifié | Diffusions : cadence d'envoi (lot de 50, +5 s, +30 s) et test strlen === 16 sans commentaire |

<a id="cmb-01"></a>

### CMB-01 — Facture : le docblock de generate_one() affirme que régénérer « conserve le statut d'envoi », le code fait l'inverse

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:104-105`, `includes/class-psc-invoices.php:316-321`, `includes/class-psc-invoices.php:343-345`

**Constat.** Le docblock décrit un comportement antérieur au versionnement des factures. Aujourd'hui, une facture émise dont le calcul est inchangé n'est pas réécrite du tout (ni calcul ni PDF), et une facture émise dont le calcul change est archivée puis repasse en « non envoyée ». Le commentaire contredit donc la règle « une facture envoyée n'est jamais recalculée » (AGENTS.md §4.1, feuille de route §6).

**Preuve.** L104-105 : « régénérer remplace le calcul et le PDF mais conserve le statut d'envoi existant ». L316-319 : « Facture émise et calcul inchangé : on ne réécrit RIEN, pas même le PDF » / `if ($issued && !$changed) { return ... }`. L343-345 : « La nouvelle version n'a pas été envoyée » / `'sent_at' => null`.

**Correction proposée.** Réécrire la phrase : brouillon recalculé en place ; facture émise inchangée laissée intacte ; facture émise modifiée archivée (psc_invoice_versions), version incrémentée et sent_at remis à null.

<a id="cmb-02"></a>

### CMB-02 — Allergies : le commentaire dit que « le détail (fiches anciennes) reste consultable dans le backoffice », il a été supprimé en 4.20.0

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-mailer.php:911-912`, `includes/migrations/4-20-0.php:31-33`

**Constat.** Depuis la migration 4.20.0 (RGPD-10), tout texte d'allergie a été converti en signalement booléen et la colonne supprimée ; aucun détail médical n'existe plus nulle part (décision §6 « Cantine sans repas »). Le commentaire laisse croire qu'une donnée de santé subsiste en base et reste lisible.

**Preuve.** mailer L911-912 : « Le détail éventuel (fiches anciennes) reste consultable dans le backoffice. » ; migration 4-20-0.php L33 : `ALTER TABLE $t_child DROP COLUMN food_allergies`. Un grep de `food_allergies` hors includes/migrations ne renvoie rien.

**Correction proposée.** Supprimer la seconde phrase du commentaire (garder « un simple badge, jamais le détail médical (RGPD-10) »). À traiter dans le même geste, bien que ce ne soit pas un commentaire : la chaîne de l'e-mail L429 (« Consultez la fiche enfant dans le backoffice pour lire le détail »).

<a id="cmb-03"></a>

### CMB-03 — Planning : deux affirmations d'exclusivité fausses (« aucun autre code ne lit psc_pattern ou psc_exception », « seul endroit qui touche psc_pattern »)

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-planning.php:12`, `includes/class-psc-planning.php:914-915`, `includes/class-psc-messages.php:137-138`, `includes/class-psc-privacy.php:739`, `includes/class-psc-privacy.php:752`, `includes/class-psc-planning.php:1225`

**Constat.** L'en-tête « ARCHITECTURE — source de vérité unique » garantit qu'aucun code ne lit les deux tables hors du moteur. Or le ciblage « par service » des diffusions les interroge en SQL direct (sans fermetures ni conversion « cantine sans repas »), et l'export RGPD les lit aussi. De même, toggle_pattern() n'est pas le seul code qui écrit psc_pattern : delete_for_child() y supprime des lignes.

**Preuve.** planning L12 : « Aucun autre code ne lit psc_pattern ou psc_exception. » ; messages L137-138 : `$pat = psc_table('pattern'); $exc = psc_table('exception');` puis `EXISTS (SELECT 1 FROM $pat pt ...) OR EXISTS (SELECT 1 FROM $exc ex ...)` ; privacy L739 : `'SELECT \* FROM ' . psc_table('pattern')`. planning L914-915 : « C'est le seul endroit qui touche psc_pattern » ; L1225 : `$wpdb->delete(psc_table('pattern'), ...)`.

**Correction proposée.** Soit borner la promesse (« aucun autre code ne RÉSOUT une déclaration ; lectures brutes admises : ciblage des diffusions, export RGPD ») et écrire « seul endroit qui écrit une ligne de rythme, hors purge d'un enfant », soit faire passer Psc_Messages::resolve_targets() par declared_map() pour que la phrase redevienne vraie.

<a id="cmb-04"></a>

### CMB-04 — get_by_email() : « second_parent_email ne porte pas de contrainte UNIQUE » alors que l'installateur pose cet index

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-parents.php:53-55`, `includes/class-psc-installer.php:741`

**Constat.** La justification donnée à la revérification d'unicité est périmée : l'index unique existe désormais. La vraie raison qui subsiste (l'unicité croisée entre la colonne email d'un foyer et second_parent_email d'un autre, qu'aucun index ne couvre) n'est pas dite. Le renvoi « cf. Psc_Parents::init() » ne mène à rien : init() ne fait qu'enregistrer des hooks.

**Preuve.** parents L54-55 : « `email` porte une contrainte UNIQUE en base, mais pas `second_parent_email` » ; installer L741 : `ALTER TABLE $t ADD UNIQUE KEY second_parent_email (second_parent_email)`.

**Correction proposée.** Reformuler : chaque colonne est unique, mais rien en base n'interdit qu'une même adresse soit titulaire d'un foyer et second parent d'un autre ; d'où la revérification applicative. Retirer le renvoi à init().

<a id="cmb-05"></a>

### CMB-05 — Cookie de session : commentaires de transition (« le temps qu'ils s'éteignent d'eux-mêmes, 12 h ») sur des formats disparus depuis octobre

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-parents.php:860-865`, `includes/class-psc-parents.php:883-885`, `includes/class-psc-parents.php:889-892`, `includes/class-psc-parents.php:882-900`

**Constat.** Trois commentaires justifient l'acceptation de cookies à 3, 4 et 5 champs par une fenêtre de migration « qui se referme seule en moins de douze heures ». Le format à 6 champs date du 14/10/2026 (commit 5382aea), la clé de signature a changé le même jour (SEC-07, commit 46421fe : « toutes les familles ont été déconnectées une fois », feuille de route §6) et la session dure 12 h (includes/helpers/session.php:12). Ces fenêtres sont closes depuis près de deux mois : les commentaires sont périmés et les trois branches qu'ils justifient ne peuvent plus être atteintes par un cookie légitime.

**Preuve.** L862-865 : « le temps qu'ils s'éteignent d'eux-mêmes : les refuser déconnecterait toutes les familles à la mise à jour, pour une fenêtre qui se referme seule en moins de douze heures » ; L890-891 : « Ils restent acceptés le temps qu'ils s'éteignent d'eux-mêmes (12 h) » ; branches `elseif (count($parts) === 5)` L882, `=== 4` L888, `=== 3` L896.

**Correction proposée.** Supprimer les trois branches de compatibilité et leurs commentaires ; ne garder que le format courant (L877-881). Même nettoyage à prévoir pour le paragraphe jumeau d'includes/helpers/session.php:66-68 (hors périmètre de ce lot).

<a id="cmb-06"></a>

### CMB-06 — current() : « la validité est recalculée à chaque appel » alors que le résultat est mémorisé pour la requête

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-parents.php:757`, `includes/class-psc-parents.php:762`

**Constat.** Le docblock promet une revérification (signature, expiration, existence en base) à chaque appel ; le corps renvoie un cache statique dès le deuxième appel. Un lecteur en déduit à tort qu'une désactivation faite en cours de requête est vue immédiatement.

**Preuve.** L757 : « La validité est recalculée à chaque appel » ; L762 : `if (self::$current_cache !== false) return self::$current_cache;`.

**Correction proposée.** Écrire « recalculée à chaque requête HTTP, mémorisée ensuite (cf. reset_current_cache() après ouverture ou fermeture de session) ».

<a id="cmb-07"></a>

### CMB-07 — send_login_link() : « renvoie toujours true » alors que la fonction renvoie le résultat de l'envoi

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-parents.php:128`, `includes/class-psc-parents.php:183`, `includes/class-psc-admin-familles.php:491-492`

**Constat.** Le docblock présente le retour constant comme la protection contre l'énumération. En réalité seule l'adresse inconnue renvoie true ; pour une adresse connue, la fonction renvoie le booléen de wp_mail, et l'écran mairie s'en sert. La protection tient au fait que handle_request_link() ignore ce retour, ce que le commentaire ne dit pas.

**Preuve.** L128 : « Renvoie toujours true côté appelant, même si l'adresse est inconnue » ; L183 : `return $sent;` ; admin-familles L491-492 : `$ok = Psc_Parents::send_login_link($parent->email);` puis `$ok ? 'link_sent' : 'mail_failed'`.

**Correction proposée.** Écrire : « renvoie true pour une adresse inconnue, sinon le résultat de l'envoi ; le formulaire public n'exploite jamais ce retour (message identique), seule la mairie le lit ».

<a id="cmb-08"></a>

### CMB-08 — En-tête de Psc_Menus : « jamais de cron » et « routage dans Psc_Admin, comme Psc_Invoices et Psc_Requests », tous deux périmés

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menus.php:7-9`, `includes/class-psc-menus.php:542`, `includes/class-psc-envois.php:127-128`, `includes/class-psc-admin-cantine.php:50`, `includes/class-psc-requests.php:770`

**Constat.** L'envoi du menu reste déclenché à la main, mais il passe par la file Psc_Envois : au-delà des premiers envois, le reste du lot part par la tâche planifiée psc_envois_lot. Le routage HTTP ne vit plus dans Psc_Admin mais dans Psc_Admin_Cantine, et Psc_Requests porte lui-même ses handlers.

**Preuve.** menus L7-9 : « jamais automatique, jamais de cron. Le routage HTTP (nonces, permissions, redirections) vit dans Psc_Admin, comme pour Psc_Invoices et Psc_Requests » ; menus L542 : `Psc_Envois::lancer('menu', ...)` ; envois L128 : `wp_schedule_single_event(..., 'psc_envois_lot', $args)` ; admin-cantine L50 : `handle_save_menu()` ; requests L770 : `handle_approve()`.

**Correction proposée.** Écrire : « déclenché uniquement par la mairie ; l'acheminement suit la file Psc_Envois (suite du lot par tâche planifiée). Routage HTTP : Psc_Admin_Cantine. »

<a id="cmb-09"></a>

### CMB-09 — Docblocks orphelins empilés : Psc_Menus::send() annonce « renvoie le nombre d'e-mails » juste au-dessus du vrai docblock (bilan de lot)

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menus.php:517-520`, `includes/class-psc-menus.php:529`, `includes/class-psc-messages.php:220`

**Constat.** L'ancien docblock de send() n'a pas été retiré quand le nouveau a été écrit : deux blocs /\*\* \*/ se suivent et se contredisent sur la valeur de retour. Même empilement, sans contradiction, au-dessus de Psc_Messages::cleanup_receipts(). Les outils (PHPStan, IDE) ne retiennent que le dernier bloc ; l'autre trompe le lecteur.

**Preuve.** menus L518-519 : « Envoie le menu à toutes les familles concernées et marque sent_at. Renvoie le nombre d'e-mails effectivement envoyés. » puis L529 : « @return array Bilan du lot (cf. Psc_Envois::bilan()) ». messages L220 : « /\*\* Efface les traces de lecture un an après la fin de leur année scolaire. \*/ » immédiatement suivi d'un second « /\*\* » L221.

**Correction proposée.** Supprimer le premier bloc dans les deux fichiers.

<a id="cmb-10"></a>

### CMB-10 — Psc_Mailer::send() : « repli texte brut dans les en-têtes » qui n'existe pas

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-mailer.php:74`, `includes/class-psc-mailer.php:77-80`

**Constat.** La méthode ne pose que Content-Type text/html et From ; aucune partie texte, aucun AltBody. Le commentaire laisse croire à un e-mail multipart.

**Preuve.** L74 : « Envoi HTML avec repli texte brut dans les en-têtes. » ; L78-79 : `'Content-Type: text/html; charset=UTF-8'`, `'From: ' . self::site_name() ...`. Un grep de `AltBody|phpmailer_init|text/plain` sur includes/ et templates/ ne renvoie rien.

**Correction proposée.** Remplacer par « Envoi HTML seul, expéditeur au nom du site (adresse admin_email) », ou supprimer le bloc.

<a id="cmb-11"></a>

### CMB-11 — notify_food_allergy() : le docblock documente un paramètre $previous qui n'est plus lu

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-mailer.php:407-410`, `includes/class-psc-frontend-enfants.php:97`, `includes/class-psc-frontend-enfants.php:155`, `includes/class-psc-requests.php:1103`

**Constat.** Depuis la fin du texte libre, ni $allergies ni $previous n'apparaissent dans le corps de la fonction, et les trois appelants passent '' et null. La règle « jamais sur une saisie inchangée » est en fait appliquée chez l'appelant, pas ici.

**Preuve.** L407-408 : « $previous : valeur précédente (null si aucune) — l'alerte part sur un contenu nouveau ou modifié, jamais sur une saisie inchangée. » ; L410 : `notify_food_allergy($parent, $child_id, $allergies, $previous = null)` (aucune autre occurrence des deux variables L411-460) ; frontend-enfants L96-97 : `if ($food_signal && !$previous_signal) { Psc_Mailer::notify_food_allergy($parent, $child_id, '', null);`.

**Correction proposée.** Retirer les deux paramètres morts et la phrase ; indiquer que le filtrage « nouveau signalement » incombe à l'appelant.

<a id="cmb-12"></a>

### CMB-12 — _build_diff_table() : « partagé entre le récap parent et la correction admin », un seul appelant

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-mailer.php:464`, `includes/class-psc-mailer.php:397`

**Constat.** Le récapitulatif parent (send_recap, L259) n'utilise plus ce tableau ; seul send_admin_correction() l'appelle.

**Preuve.** L464 : « Partagé entre le récap parent et la correction admin. » ; unique appel du dépôt, L397 : `$body .= self::_build_diff_table($diff_added, $diff_removed, $child_index, $services);`.

**Correction proposée.** Supprimer la phrase (ou fondre la méthode dans send_admin_correction()).

<a id="cmb-13"></a>

### CMB-13 — Docblock « liste des factures pour un mois » posé sur set_payment_received()

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:864-867`, `includes/class-psc-invoices.php:906`

**Constat.** Le docblock est resté sur place quand une méthode a été insérée : il décrit get_for_month() (40 lignes plus bas, désormais sans documentation) et coiffe la méthode qui enregistre un paiement.

**Preuve.** L865 : « Retourne la liste des factures pour un mois (avec nom et email famille). » ; L867 : `public static function set_payment_received($invoice_id, $received) {` ; L906 : `public static function get_for_month($mois) {` sans docblock.

**Correction proposée.** Déplacer le bloc au-dessus de get_for_month() ; ne documenter set_payment_received() que s'il y a un « pourquoi » à dire.

<a id="cmb-14"></a>

### CMB-14 — PHPDoc de build_pdf() périmé : clé de $grid, nature de $services, $version absent

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:1168-1169`, `includes/class-psc-invoices.php:1174`, `includes/class-psc-invoices.php:234`

**Constat.** Depuis la tarification datée (P1-16), la grille est indexée par clé de ligne « code|prix » et $services reçoit les lignes ordonnées de la facture, pas la sortie de psc_billing_tariffs(). Le huitième paramètre $version n'est pas documenté. Le bloc est par ailleurs le seul PHPDoc en anglais du fichier.

**Preuve.** L1168-1169 : « @param array $grid $grid[service_code][child_id] = count » / « @param array $services psc_billing_tariffs() output » ; L234 : « grid[clé de ligne][child_id] = nombre » ; L1174 : `build_pdf($parent, $mois, $children, $grid, $services, $path, $invoice_id, $version = 1)`.

**Correction proposée.** Réécrire les deux @param (« lignes de facture indexées par clé code|prix ») et ajouter `@param int $version`.

<a id="cmb-15"></a>

### CMB-15 — declared_for() : le docblock annonce l'application de la règle de facturation, la fonction ne fait que lire les déclarations

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:190-193`, `includes/class-psc-invoices.php:199-209`, `includes/class-psc-invoices.php:250`

**Constat.** Vestige du découpage de generate_one() : la phrase décrit l'ancien bloc entier. psc_billing_services() est appelée dans compute_lines(), et la lecture passe par Psc_Planning::declared_map(), pas par psc_is_declared().

**Preuve.** L190-192 : « source de vérité unique : psc_is_declared (...), puis règle de facturation unique (psc_billing_services) » ; L208-209 : `return $dates ? Psc_Planning::declared_map($child_ids, $dates) : array();` ; L250 : `foreach (psc_billing_services($day, $flag, $regle, $date) as $svc)`.

**Correction proposée.** Réduire à : « Déclarations du mois (Psc_Planning::declared_map) ; réutilise la résolution de generate_month() quand elle est fournie ».

<a id="cmb-16"></a>

### CMB-16 — download() : « téléchargement admin » alors que le portail famille passe par la même méthode, sans contrôle interne

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:1036`, `includes/class-psc-frontend-documents.php:121`, `includes/class-psc-admin-invoices.php:294`

**Constat.** La méthode sert le PDF aux deux publics et ne vérifie elle-même aucun droit : tout le contrôle (session, appartenance, facture envoyée) est chez l'appelant. Le commentaire masque cette répartition, qui est précisément le piège à signaler.

**Preuve.** L1036 : « Streame le PDF pour téléchargement admin. » ; frontend-documents L116-121 : `if (!$invoice || (int) $invoice->parent_id !== (int) $parent->id || empty($invoice->sent_at)) { wp_die(...) }` puis `Psc_Invoices::download($invoice_id);`.

**Correction proposée.** Remplacer par : « Sert le PDF (mairie et portail famille). Ne contrôle AUCUN droit : l'appelant doit avoir vérifié capability ou appartenance au foyer. »

<a id="cmb-17"></a>

### CMB-17 — month_state() : valeurs d'origine documentées (exception_add | exception_remove) que le code ne produit pas

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-planning.php:347`, `includes/class-psc-planning.php:415-429`

**Constat.** Le code ne produit que 'exception', 'pattern' ou 'none' ; les valeurs exception_add / exception_remove n'existent nulle part dans le dépôt (PHP ni JS). Au passage, les deux branches `if ($svc === $forf) ... else ...` L410-430 sont identiques : le commentaire « Origine lisible » ne vaut que pour la première alors que la règle est la même pour toutes.

**Preuve.** L347 : « origine lisible (pattern | exception_add | exception_remove | none) » ; L416 : `$origin = 'exception';`, L418 : `'pattern'`, L420 : `'none'`. Un grep de `exception_add|exception_remove` sur includes/, templates/ et assets/ ne renvoie que la ligne 347.

**Correction proposée.** Corriger en « (exception | pattern | none) » et fusionner les deux branches identiques.

<a id="cmb-18"></a>

### CMB-18 — « Verrou 48 h » écrit en dur dans les commentaires alors que le délai est un réglage de l'année scolaire

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-planning.php:6`, `includes/class-psc-planning.php:20-21`, `includes/class-psc-planning.php:806`, `includes/class-psc-planning.php:1090`, `includes/helpers/lock.php:44-61`

**Constat.** Quatre commentaires du moteur présentent 48 h comme la règle. Le délai vient de psc_lock_hours() : colonne lock_hours de l'année active, 48 par défaut, borné de 0 à 720 h et filtrable. Un lecteur peut croire la valeur figée dans le code.

**Preuve.** planning L21 : « une exception à moins de 48 h est refusée côté serveur » ; L806 : « Verrou 48 h côté serveur » ; lock.php L50 : `$h = (int) $year->lock_hours;`, L53 : `get_option('psc_lock_hours', 48)`, L56 : `if ($h > 720) $h = 720;`.

**Correction proposée.** Parler du « délai de modification (psc_lock_hours(), 48 h par défaut) » dans l'en-tête, et de « verrou » sans chiffre aux lignes 806 et 1090.

<a id="cmb-19"></a>

### CMB-19 — Consultation mairie : « futur écran de confirmation » alors que l'écran existe

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-impersonation.php:332`, `includes/class-psc-admin.php:209`, `includes/class-psc-admin-familles.php:589`

**Constat.** Le commentaire date de la pose du socle (commit e28a83c, 14/09/2026) ; la page psc_impersonate est enregistrée et rendue depuis.

**Preuve.** impersonation L332 : « Redirection PRG vers le futur écran de confirmation. » ; admin L209 : `add_submenu_page(..., 'psc_impersonate', array('Psc_Admin_Familles', 'page_impersonate'))`.

**Correction proposée.** Retirer « futur » (ou nommer la cible : Psc_Admin_Familles::page_impersonate()).

<a id="cmb-20"></a>

### CMB-20 — class-psc-mailer.php : bannières de section (dont deux mal bornées) et marqueurs de paragraphe

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-mailer.php:130-132`, `includes/class-psc-mailer.php:599-601`, `includes/class-psc-mailer.php:944-946`, `includes/class-psc-mailer.php:64`, `includes/class-psc-mailer.php:280`, `includes/class-psc-mailer.php:342`

**Constat.** Environ 28 blocs sur 73 (38 %) n'expliquent aucun « pourquoi » : 7 bannières de trois lignes (21 blocs : L130, 172, 249, 515, 599, 855, 944) et 7 paraphrases ou mentions d'historique (L64, 280, 308, 332, 342, 638 « maquette Email Commande Fournisseur.dc.html » absente du dépôt, 757 « calendrier scolaire v2 »). Deux bannières sont devenues fausses par dérive : « Commande fournisseur (cantine) » coiffe aussi send_closure_recap (L684), send_service_closed (L759), send_forfait_downgraded (L792) et notify_absence_cancelled (L828) ; send_request_rejected (L1030) se trouve sous « Conversations privées famille ↔ mairie ».

**Preuve.** L599-601 : « /\* Commande fournisseur (cantine) \*/ » ; L280 : « // Rythme habituel. » ; L308 : « // Écarts à venir pour cet enfant. » ; L342 : « // Total famille. » ; L64 : « Enveloppe un fragment HTML dans le layout e-mail commun. » au-dessus de `layout($body_html, $title = '')`.

**Correction proposée.** Supprimer les bannières et les marqueurs ; regrouper physiquement les méthodes par domaine (ou scinder le fichier) plutôt que de l'annoncer par des bannières qui dérivent.

<a id="cmb-21"></a>

### CMB-21 — class-psc-invoices.php : paraphrases du rendu PDF, restes en anglais et PHPDoc qui répètent la signature

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:178`, `includes/class-psc-invoices.php:395`, `includes/class-psc-invoices.php:1192`, `includes/class-psc-invoices.php:1299`, `includes/class-psc-invoices.php:1347`, `includes/class-psc-invoices.php:1402`

**Constat.** Environ 16 commentaires sur 104 (15 %) décrivent le « quoi », presque tous dans le rendu FPDF (L1190-1430) : étiquettes de zone et couleurs (L1299, 1331, 1372, 1381, 1402, 1410, 1428), doublons du docblock juste au-dessus (L1347 répète L1339-1340), arithmétique recopiée (L1192, 1195, 1370), restes en anglais (L178, 395, 1192), PHPDoc qui répètent le nom de la méthode (L934-936, 1066), bannière vide L1087 et mention d'historique L54 (« jamais de l'ancienne table »).

**Preuve.** L395 : « // Store relative path » ; L1192 : « // Margins: left=20, right=20 → usable = 170mm » puis L1195 : `$pw = 210 - $ml - $mr; // 170` ; L1299 : « // Séparateur horizontal » ; L1402 : « // Ligne service : #E4E4E4 » au-dessus de `SetFillColor(228, 228, 228)` ; L935 : « Retourne une facture par son ID » au-dessus de `get($invoice_id)`.

**Correction proposée.** Supprimer ces lignes ; si les teintes doivent rester lisibles, les nommer en constantes (GRIS_ENTETE, GRIS_SERVICE) plutôt qu'en commentaire.

<a id="cmb-22"></a>

### CMB-22 — class-psc-parents.php : six bannières de section et quelques paraphrases d'attributs

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-parents.php:48`, `includes/class-psc-parents.php:123`, `includes/class-psc-parents.php:220`, `includes/class-psc-parents.php:688`, `includes/class-psc-parents.php:722-723`, `includes/class-psc-parents.php:932`

**Constat.** Environ 9 commentaires sur 84 (11 %) : 6 bannières (L48, 123, 220, 361, 688, 932) dans un fichier de 1 200 lignes qui gagnerait à être scindé plutôt que balisé, et des gloses d'options standard (L722-723, L487 « usage unique »). Le reste du fichier est exemplaire (SEC-02, époque de session, verrou d'identité).

**Preuve.** L48 : « /\* ---------------- Accès aux données ---------------- \*/ » ; L688 : « /\* ---------------- Session ---------------- \*/ » ; L722-723 : `'httponly' => true,   // inaccessible au JavaScript` / `'samesite' => 'Lax',  // limite les requêtes inter-sites`.

**Correction proposée.** Supprimer bannières et gloses ; à terme, sortir « changement d'adresse e-mail » et « session » dans leurs propres classes.

<a id="cmb-23"></a>

### CMB-23 — class-psc-menu-propositions.php : cinq bannières de section de trois lignes

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menu-propositions.php:87-89`, `includes/class-psc-menu-propositions.php:154-156`, `includes/class-psc-menu-propositions.php:343-345`, `includes/class-psc-menu-propositions.php:425-427`, `includes/class-psc-menu-propositions.php:574-576`

**Constat.** 15 blocs sur 55 (27 %) sont des lignes de bannière (5 bannières). Les 40 autres commentaires sont des « pourquoi » ou des contrats de retour utiles. Même convention, sous le seuil, dans class-psc-menu-xlsx.php (4 bannières), class-psc-menu-notes.php (3), class-psc-privacy.php (3) et class-psc-menus.php (1).

**Preuve.** L87-89 : « /\* ---- \*/ », « /\* Dépôt du fichier \*/ », « /\* ---- \*/ » ; L574-576 : « /\* Réponse au fournisseur \*/ ».

**Correction proposée.** Supprimer les bannières (à traiter en une passe avec les fichiers voisins de la famille « menus »).

<a id="cmb-24"></a>

### CMB-24 — Lecture xlsx : seuil `$fond_vege > 1` non expliqué (identifiants de fond réservés d'Excel)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menu-xlsx.php:709`, `includes/class-psc-menu-xlsx.php:621`, `includes/class-psc-menu-xlsx.php:683-684`

**Constat.** Le fond comparé est le fillId du style de cellule. Le test « > 1 » écarte silencieusement 0 (valeur de repli : fonds divergents ou cellule sans style) et 1 ; dans un classeur OOXML, les fonds 0 et 1 sont les deux motifs réservés (« none » et « gray125 »), donc jamais une couleur. Rien ne le dit : le prochain lecteur prendra 1 pour une coquille de « > 0 ».

**Preuve.** L709 : `if ($label === 'vege' && $fond_vege > 1) {` ; L621 : `$out[] = (int) $xf->getAttribute('fillId');` ; L684 : `elseif ($fond_vege !== $fond) $fond_vege = 0;`.

**Correction proposée.** Ajouter une ligne : « fillId 0 et 1 sont les fonds réservés d'Excel (aucun, gris 12,5 %) : seul un fond ≥ 2 est une vraie couleur, donc une preuve », ou nommer la constante (PREMIER_FOND_COLORE = 2).

<a id="cmb-25"></a>

### CMB-25 — Lecture xlsx : valeurs par défaut et bornes de boucle sans justification (15.0, 8.43, +200, 50)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menu-xlsx.php:545`, `includes/class-psc-menu-xlsx.php:555`, `includes/class-psc-menu-xlsx.php:560`, `includes/class-psc-menu-xlsx.php:586`, `includes/class-psc-menu-xlsx.php:594`

**Constat.** La conversion largeur → pixels est commentée (L595), mais pas les constantes voisines : 15.0 et 8.43 sont la hauteur de ligne (points) et la largeur de colonne (caractères) par défaut d'Excel quand sheetFormatPr ne les donne pas ; « $min + 200 » borne une plage &lt;col> qui peut couvrir 16 384 colonnes ; « 50 » borne la marche d'un pictogramme vers la cellule qui porte son centre. Les autres bornes du fichier sont, elles, des constantes nommées et documentées (L28-46).

**Preuve.** L545 : `$default = 15.0;` ; L555 : `$default_width = 8.43;` ; L560 : `$max = min((int) $col->getAttribute('max'), $min + 200);` ; L586 et L594 : `for ($i = 0; $i &lt; 50; $i++) {`.

**Correction proposée.** En faire des constantes de classe commentées comme leurs voisines (DEFAULT_ROW_HEIGHT, DEFAULT_COL_WIDTH, MAX_COL_SPAN, MAX_ANCHOR_WALK).

<a id="cmb-26"></a>

### CMB-26 — Diffusions : cadence d'envoi (lot de 50, +5 s, +30 s) et test strlen === 16 sans commentaire

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-messages.php:79`, `includes/class-psc-messages.php:171`, `includes/class-psc-messages.php:184`, `includes/class-psc-messages.php:202`, `includes/class-psc-messages.php:331`

**Constat.** Le rythme d'envoi des diffusions (50 destinataires par passage, premier passage à +5 s, suivants à +30 s) est une contrainte de débit du relais SMTP ou une prudence, mais rien ne dit laquelle ni pourquoi ces valeurs ; la file Psc_Envois, elle, nomme et documente les siennes (LOT_TAILLE, INLINE_MAX, includes/class-psc-envois.php:46-50). Le test de longueur 16 reconnaît un champ datetime-local sans secondes, sans le dire.

**Preuve.** L184 : `... ORDER BY d.id LIMIT 50` ; L171 : `wp_schedule_single_event(time() + 5, 'psc_send_message_emails', ...)` ; L202 : `wp_schedule_single_event(time() + 30, ...)` ; L79 : `if ($scheduled && strlen($scheduled) === 16) $scheduled .= ':00';`.

**Correction proposée.** Nommer les trois valeurs en constantes avec leur raison (comme Psc_Envois) et annoter L79 : « datetime-local : AAAA-MM-JJTHH:MM, sans secondes ».
