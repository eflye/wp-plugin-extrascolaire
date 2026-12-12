# Audit du 11/12/2026 — Années scolaires, calendrier et inscriptions

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre lu en entier (8 classes, l'aide school-calendar, 6 gabarits, le JS du calendrier, la documentation du cycle annuel), avec suivi des appels dans Psc_Planning, Psc_Invoices, Psc_Supplier_Orders, Psc_Sidscm et les réglages. Le socle est sain sur plusieurs points : import iCal tout ou rien avec priorité aux corrections manuelles, activation d'année transactionnelle, passage d'année tout ou rien, nonces et capacités partout, horodatages en heure du site. Les défauts les plus graves viennent de règles appliquées différemment selon l'endroit : l'écran « Présences déclarées » compare deux états différents et retire les journées au forfait à chaque enregistrement (logique rejouée en lecture seule sur les fonctions pures, pas de bout en bout) ; un enfant « sorti » reste facturé ; les jours hors bornes d'année sont des jours d'école dès que des plages de vacances sont saisies ; le préavis peut tomber à 0 sans action volontaire ; la réinscription peut désinscrire un enfant que la famille n'a pas pu cocher. S'y ajoute une dette structurelle : deux classes d'année (Psc_School_Year / Psc_School_Years) avec deux définitions de l'année courante et deux calculs du jour d'école. Non couvert : aucune exécution de la suite de tests ni de PHPStan, pas de vérification sur les données réelles de production (plages de vacances saisies ou non, valeur de lock_hours de l'année en cours), CSS non lu.

## Constats retenus (26)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [ANN-01](#ann-01) | critique | incohérence | M | confirmé | Correction mairie des présences : enregistrer l'écran retire les journées au forfait |
| [ANN-03](#ann-03) | haute | incohérence | M | confirmé | Enfant « sorti » : retiré des commandes et des listes, mais toujours facturé selon son rythme ; le passage d'année sort les fins de cycle tout de suite |
| [ANN-04](#ann-04) | haute | incohérence | M | confirmé | Jours hors bornes de l'année : jours d'école déclarés et facturés dès que des plages de vacances sont saisies |
| [ANN-02](#ann-02) | moyenne | incohérence | M | confirmé | Réinscription : un enfant sans case à cocher est désinscrit de l'année cible à l'envoi du formulaire |
| [ANN-05](#ann-05) | moyenne | incohérence | S | confirmé | Préavis de modification : 0 affiché pour une année sans valeur, puis enregistré ; réglage général sans effet |
| [ANN-06](#ann-06) | moyenne | incohérence | M | confirmé | Passage d'année : réinscrit les enfants que la famille a décochés, sans croisement avec la campagne |
| [ANN-07](#ann-07) | moyenne | incohérence | M | confirmé | Deux calculs du jour d'école : menus, commande fournisseur et pointage ignorent les fériés et les plages de l'année |
| [ANN-08](#ann-08) | moyenne | incohérence | S | confirmé | Un jour férié retiré revient à chaque enregistrement de la configuration de l'année |
| [ANN-09](#ann-09) | moyenne | incohérence | L | confirmé | Deux définitions de l'année courante mêlées dans les mêmes écrans |
| [ANN-10](#ann-10) | moyenne | incohérence | S | confirmé | L'année active peut être archivée ; l'archivage ne met rien en lecture seule |
| [ANN-13](#ann-13) | moyenne | incohérence | S | confirmé | Effectifs de l'onglet Calendrier : les enfants en journée complète ne sont comptés dans aucune prestation |
| [ANN-14](#ann-14) | moyenne | incohérence | S | confirmé | Bouton « Préremplir le formulaire » cassé ; « Déjà créée » comparé sur les dates exactes |
| [ANN-15](#ann-15) | moyenne | incohérence | M | confirmé | Deux formulaires modifient les dates d'une même année avec des règles différentes |
| [ANN-11](#ann-11) | basse | incohérence | S | confirmé | « Réouvrir ce jour » proposé sur des jours qui ne peuvent pas rouvrir, avec message de succès |
| [ANN-12](#ann-12) | basse | incohérence | S | confirmé | Une fermeture manuelle s'affiche « Vacances » : son motif n'apparaît jamais dans la configuration par défaut |
| [ANN-16](#ann-16) | basse | incohérence | S | confirmé | Fermeture d'une prestation et réouvertures : résultat SQL ignoré, familles prévenues même si rien n'est écrit |
| [ANN-17](#ann-17) | basse | redondance | L | confirmé | Psc_School_Year et Psc_School_Years : mêmes lectures de la même table, en double et avec des sémantiques différentes |
| [ANN-18](#ann-18) | basse | incohérence | S | non vérifié | Correction mairie : « Planning mis à jour, e-mail envoyé » affiché même sans changement ni envoi |
| [ANN-19](#ann-19) | basse | incohérence | S | non vérifié | Import du calendrier : les messages d'erreur précis ne sont jamais affichés |
| [ANN-20](#ann-20) | basse | incohérence | S | non vérifié | Passage d'année et bascule en bloc : classe non validée, compteurs du journal inexacts |
| [ANN-21](#ann-21) | basse | incohérence | S | non vérifié | Jour férié ajouté sans contrôle d'appartenance à l'année |
| [ANN-22](#ann-22) | basse | incohérence | S | non vérifié | Cache des fermetures manuelles jamais vidé après une écriture |
| [ANN-23](#ann-23) | basse | code mort | S | non vérifié | Méthodes, données et enveloppes jamais utilisées dans le périmètre |
| [ANN-24](#ann-24) | basse | redondance | M | non vérifié | Petits blocs recopiés : mois par défaut, classe proposée, regroupement des jours fermés, décalages des jours de service |
| [ANN-25](#ann-25) | basse | incohérence | S | non vérifié | « Aujourd'hui » calculé en UTC dans l'onglet Calendrier et le nom de l'export |
| [ANN-26](#ann-26) | basse | incohérence | S | non vérifié | Libellés qui contredisent le comportement ou renvoient à un état ancien |

<a id="ann-01"></a>

### ANN-01 — Correction mairie des présences : enregistrer l'écran retire les journées au forfait

**Gravité** : critique · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-01.

**Déjà à la feuille de route** : Audit du 27/10/2026, point 8 (PR #92) : le correctif a rendu le diff effectif ; ce défaut est nouveau et non listé.

**Emplacements** : `templates/admin-inscriptions.php:90`, `includes/class-psc-admin-inscriptions.php:124`, `includes/class-psc-admin-inscriptions.php:139`, `includes/class-psc-admin-inscriptions.php:147`, `includes/class-psc-planning.php:669`, `includes/helpers/planning.php:128`

**Constat.** L'écran « Présences déclarées » coche les cases d'après l'état « explicite » (forfait coché, GM / CANT / GS décochés), mais le traitement compare les cases reçues à l'état « effectif » (declared_map), où une journée au forfait déclare aussi GM, CANT et GS. À chaque enregistrement, même sans rien modifier ou pour corriger un autre enfant de la fratrie, chaque journée au forfait du mois reçoit donc trois exceptions de retrait. Plus aucun créneau n'est alors compté ce jour-là (présence, repas commandé, facturation), alors que l'écran continue d'afficher FORF coché ; la famille reçoit un e-mail listant ces retraits. Même effet sur les créneaux restants d'un forfait dont une prestation est fermée. Le défaut est actif depuis que le diff s'applique réellement (5.39.0) ; le test existant ne couvre qu'une case CANT hors forfait.

**Preuve.** Gabarit : `$checked = !empty($cell['explicit']);`. Traitement : `$declared_before = Psc_Planning::declared_map($child_ids, $dates);` puis `$diff_removed = array_keys(array_diff_key($current, $submitted));` et `Psc_Planning::toggle_exception((int) $cid, $date, $svc, false, true);`. Résolution : « Sans pattern propre, la prestation peut être couverte par le forfait » → `return $forf_effectif;`. Simulation en lecture seule des fonctions pures (psc_resolve_declaration, psc_exception_write_decision, psc_day_slots) dans le conteneur de test, rythme {FORF} : avant, créneaux [GM, CANT, GS], cases cochées {FORF} ; diff_removed = [GM, CANT, GS], trois décisions « upsert » ; après, créneaux [] et cases cochées toujours {FORF}. Non rejoué de bout en bout dans l'écran.

**Correction proposée.** Comparer les cases reçues au même référentiel que l'affichage : construire `$current` à partir de `month_explicit_map()` (clé 'explicit') au lieu de `declared_map()`. Ajouter au scénario Playwright un enfant au forfait (enregistrer sans rien toucher, vérifier que rien ne change). Rechercher en base les exceptions GM / CANT / GS à 0 posées sur des jours au forfait depuis la 5.39.0 (journal d'audit `planning.correction_mairie`) et proposer leur retrait à la mairie.

**Contre-vérification (confirmé).** Le défaut existe tel que décrit : le gabarit coche d'après `explicit` (templates/admin-inscriptions.php:91) alors que le traitement compare à `declared_map()` (includes/class-psc-admin-inscriptions.php:124-139), où un forfait rend vrais GM, CANT et GS (includes/helpers/planning.php:128, « return $forf_effectif »). Pour chaque retrait, `psc_exception_write_decision()` prend pour base la couverture du forfait et renvoie « upsert » (includes/helpers/planning.php:159-171) ; l'exception à 0 gagne ensuite à la résolution, donc `psc_day_slots()` et `psc_billing_services()` ne renvoient plus rien alors que FORF reste coché. Aucun garde-fou en amont : le script du gabarit décoche même les unités quand FORF est coché (templates/admin-inscriptions.php:121-143), le test existant ne porte que sur une case CANT (tests/inscriptions-correction-mairie.spec.ts:52-73), et rien dans docs/feuille-de-route.md ne couvre ce point. Je n'ai pas rejoué l'écran ; verdict fondé sur la lecture du code. La correction proposée est incomplète : avec `month_explicit_map()`, une case `explicit` vraie mais `closed` (désactivée, donc jamais envoyée) produirait un retrait, par exemple une exception FORF à 0 un jour où une composante est fermée, ce qui retirerait aussi les garderies restantes ; il faut exclure les cases fermées de la comparaison.

<a id="ann-03"></a>

### ANN-03 — Enfant « sorti » : retiré des commandes et des listes, mais toujours facturé selon son rythme ; le passage d'année sort les fins de cycle tout de suite

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-years.php:477`, `includes/class-psc-school-years.php:622`, `includes/class-psc-school-years.php:430`, `includes/class-psc-invoices.php:57`, `includes/class-psc-planning.php:222`, `includes/class-psc-supplier-orders.php:93`, `includes/class-psc-sidscm.php:644`, `includes/class-psc-admin-familles.php:261`, `documentation/cycle-annuel/passage-de-classe.md:14`

**Constat.** Le statut « sorti » est lu par la commande fournisseur, les listes des intervenants, le calendrier et l'espace famille (condition « inscrit »), mais ni par la résolution du planning ni par la facturation : le rythme de l'enfant reste en base et continue de produire des jours déclarés. Un enfant sorti en cours d'année (bouton « Sortie » de l'écran Enfants, ou choix « Sortie » du passage d'année) n'a donc plus de repas commandé ni de ligne de pointage, mais reste facturé chaque mois selon son rythme, et la famille ne peut plus modifier ce planning puisque l'enfant a disparu de son espace. Le passage d'année aggrave le cas : « Sortie » marque l'enfant sorti de l'année de départ à l'instant de la confirmation, alors que la réinscription traite le même besoin (« ne continue pas l'an prochain ») par une simple absence de ligne sur l'année cible. Un passage confirmé avant le dernier jour d'école retire tous les enfants en fin de cycle des commandes et des listes pour les semaines restantes. La documentation ne dit pas quand lancer le passage.

**Preuve.** Passage : `$ok = self::mark_sorti($child_id, $from_year_id) !== false;` ; mark_sorti écrit `array('statut' => 'sorti', 'sorti_le' => current_time('mysql'))` sans toucher au planning (Psc_Planning::delete_for_child n'est appelé qu'à la purge, class-psc-admin-familles.php:126). Listes : `inscrit_sql` exige `cyi.statut = 'inscrit'` (commande : `WHERE p.active = 1 AND ` . inscrit_sql ; SIDSCM : même condition). Facturation : `SELECT c.id, c.parent_id FROM $t_child c JOIN … WHERE p.active = 1` puis `declared_map`, avec le commentaire « un enfant sorti depuis reste facturé sur son mois passé » ; aucune occurrence de « inscrit » ou de « sorti_le » dans le calcul. Réinscription : « L'enfant n'est pas « sorti » : il n'est simplement pas inscrit à cette année-là ».

**Correction proposée.** Décision à faire valider par la mairie, puis : borner la résolution à la période d'inscription (aucune déclaration après `sorti_le`), ou geler / purger rythme et exceptions postérieurs à la sortie. Pour le passage d'année, ne pas sortir l'enfant de l'année en cours avant sa date de fin (ne pas créer de ligne sur l'année cible suffit), ou refuser « Sortie » tant que l'année de départ n'est pas terminée. Préciser le moment du passage dans la documentation.

**Contre-vérification (confirmé).** `mark_sorti()` n'écrit que le statut et `sorti_le` (includes/class-psc-school-years.php:477-494) et le planning n'est supprimé qu'à la purge. La facturation sélectionne tous les enfants des foyers actifs sans condition d'inscription (includes/class-psc-invoices.php:61-66), puis `declared_map()`, qui ne lit ni statut ni `sorti_le` (aucune occurrence de « inscrit » ou « sorti » dans includes/class-psc-planning.php). La commande fournisseur et les listes des intervenants exigent au contraire `inscrit_sql` (includes/class-psc-supplier-orders.php:93 ; includes/class-psc-sidscm.php:644), et la famille ne peut plus écrire pour l'enfant (includes/class-psc-frontend-inscriptions.php:111). Le commentaire d'includes/class-psc-invoices.php:58-61 n'assume que la facturation du mois passé, pas celle des mois suivant la sortie ; aucune décision de la feuille de route §6 ne couvre ce cas. Le passage d'année sort bien l'enfant de l'année de départ à la confirmation (includes/class-psc-school-years.php:621-622), sans condition de date, et la documentation ne dit pas quand le lancer (documentation/cycle-annuel/passage-de-classe.md:14-22). Seule atténuation : l'écran « Présences déclarées » charge tous les enfants du foyer, la mairie peut donc corriger jour par jour. La correction proposée (décision mairie puis bornage à `sorti_le`) est adaptée.

<a id="ann-04"></a>

### ANN-04 — Jours hors bornes de l'année : jours d'école déclarés et facturés dès que des plages de vacances sont saisies

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-year.php:90`, `includes/class-psc-school-year.php:166`, `includes/class-psc-school-year.php:235`, `includes/class-psc-school-year.php:288`, `includes/class-psc-admin-calendar-v2.php:234`, `includes/class-psc-frontend-inscriptions.php:285`, `includes/class-psc-invoices.php:55`, `templates/partials/import-school-calendar.php:17`, `templates/admin-annees.php:98`

**Constat.** La notion « hors année scolaire » n'existe que dans l'onglet Calendrier (« aucune déclaration possible ») et dans les écritures AJAX des familles (date refusée hors bornes). Le calcul du jour d'école ne connaît pas les bornes : une date qu'aucune année ne couvre est rattachée à l'année courante (ou à la plus récente), dont elle prend le rythme. Tant que les plages de vacances sont vides, l'été est fermé par le calendrier importé. Dès que la mairie saisit ses plages (ce que la documentation demande à l'étape 7), le calendrier importé n'est plus lu : les lundis, mardis, jeudis et vendredis après la date de fin (juillet, août) deviennent des jours d'école, le rythme s'y applique, la famille les voit déclarés sans pouvoir les décocher, et la facture du mois les compte. Même effet sans plages si le calendrier officiel n'a jamais été importé.

**Preuve.** `for_date()` : `foreach (self::all() as $row) { if ($row->date_start &lt;= $date && $row->date_end >= $date) return $row; } return self::active();`. `is_vacation()` : `if ($ranges) { … return false; }` avant le repli sur le calendrier importé. `day_status()` ne teste ni date_start ni date_end ; `school_days_in_month()` balaie le mois entier (`$end = gmdate('Y-m-t', strtotime($start))`). Seul build_days() pose `'status' => 'out_of_term'` ; seule l'écriture famille fait `if ($date &lt; $year->date_start || $date > $year->date_end) wp_send_json_error(array('code' => 'invalid'), 400);`. Facture : `$dates = Psc_School_Year::school_days_in_month($mois);`. Texte de l'écran : « si la mairie configure ses propres plages […] ce calendrier ne ferme plus que les fermetures manuelles ».

**Correction proposée.** Porter la règle dans `Psc_School_Year::day_status()` : renvoyer un état « hors année » (jamais « school ») pour toute date qu'aucune année ne couvre, et supprimer le repli de `for_date()` sur l'année courante pour le calcul des jours. L'onglet Calendrier et les contrôles AJAX liront alors la même règle. Ajouter un cas à bin/verify-school-calendar.php (plages saisies, date après la fin d'année).

**Contre-vérification (confirmé).** `for_date()` retombe sur `active()` pour une date qu'aucune année ne couvre (includes/class-psc-school-year.php:90-97), `is_vacation()` renvoie false dès que des plages sont saisies sans lire le calendrier importé (lignes 166-176), et `day_status()` comme `school_days_in_month()` ignorent les bornes (lignes 235-256, 288-296). `open_map()` et `day_open()` ne s'appuient que sur `is_school_day()` (includes/class-psc-planning.php:99-103, 330-331) : aucun contrôle en amont. Seuls l'onglet Calendrier (includes/class-psc-admin-calendar-v2.php:234-243) et l'écriture AJAX des familles (includes/class-psc-frontend-inscriptions.php:285) connaissent les bornes, et la facture prend le mois entier (includes/class-psc-invoices.php:55). `save()` ne borne pas les plages : une plage d'été saisie à la main masquerait le défaut, mais l'écran ne suggère que « Toussaint, Noël, hiver, printemps, ponts » (templates/admin-annees.php:98) et la documentation demande de les remplir (documentation/configuration/annee-scolaire.md:31). Le défaut est conditionnel (plages saisies ou calendrier jamais importé) et ne se manifestera qu'en fin d'année, mais il touche alors factures et effectifs. Correction : poser le contrôle de bornes dans `day_status()` plutôt que retirer le repli de `for_date()`, dont dépendent `year_key_for_date()` et `id_for_date()` (rythme déclaré l'été pour la rentrée), et traiter le nouvel état dans les appelants qui libellent les statuts.

<a id="ann-02"></a>

### ANN-02 — Réinscription : un enfant sans case à cocher est désinscrit de l'année cible à l'envoi du formulaire

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `templates/portal-reinscription.php:27`, `includes/class-psc-frontend-reinscription.php:109`, `includes/class-psc-frontend-reinscription.php:122`, `includes/class-psc-frontend.php:820`, `includes/class-psc-frontend-base.php:58`, `includes/class-psc-school-years.php:509`, `includes/class-psc-school-years.php:571`

**Constat.** Le gabarit affiche « Fin de cycle périscolaire : cet enfant ne peut pas être réinscrit », sans case à cocher, dès que la classe proposée est nulle : enfant sans classe dans l'année active, ou enfant inscrit seulement à l'année en préparation (la liste inclut ces enfants). Or le traitement considère tout enfant absent des cases cochées comme « décoché » et supprime son inscription à l'année cible, avec son justificatif d'assurance. Un enfant que la mairie a inscrit pour la rentrée (écran Enfants, année en préparation) ou promu par le passage d'année avec une classe corrigée (redoublement en fin de cycle, classe déduite de la date de naissance) perd donc cette inscription dès que la famille envoie le formulaire pour un frère ou une sœur ; le journal et l'e-mail à la mairie indiquent « retirée par la famille ». Le passage d'année, lui, déduit la classe de la date de naissance quand elle manque : la même règle est écrite trois fois, avec deux résultats. Accessoirement, une famille qui décoche tous ses enfants (ou n'a que des fins de cycle) reçoit le message « Merci de confirmer le règlement intérieur et de fournir un justificatif… ».

**Preuve.** Gabarit : `$psc_sortie = $c['classe_proposee'] === null || $c['classe_proposee'] === 'sortie';`. Traitement : `if (!array_key_exists((int) $child->id, $files)) { if (Psc_School_Years::enrollment($child->id, $target_year_id)) $to_remove[] = $child; continue; }` puis `Psc_School_Years::unenroll(...)`. Liste : `children_of($parent->id, true)` s'appuie sur `inscrit_ouvert_sql` (« yi.statut IN ('active', 'preparation') »). Classe proposée : `$classe_actuelle !== '' ? Psc_School_Years::classe_superieure($classe_actuelle) : null`, alors que build_promotion_plan() fait `self::classe_for_birthdate($c->date_naissance, $rentree_year)`. Inscription sans classe par la mairie : `if (!$row) return self::enroll($child_id, $school_year_id, null, 'inscrit');`. Cas vide : `if (!$plan && !$to_remove) return 'required';`.

**Correction proposée.** Ne retirer que les enfants pour lesquels une case était réellement proposée (champ caché listant les enfants proposés, ou même calcul de classe côté serveur avant de décider du retrait). Calculer la classe proposée dans une seule méthode de Psc_School_Years, partagée par l'écran, le traitement et le passage d'année, et distinguer « classe inconnue » de « fin de cycle » à l'affichage. Renvoyer un message propre quand aucun enfant n'est confirmé.

**Contre-vérification (confirmé).** Le mécanisme est exact : le gabarit n'affiche aucune case quand la classe proposée est nulle ou « sortie » (templates/portal-reinscription.php:27-34), le traitement n'ajoute à `$files` que les enfants cochés (includes/class-psc-frontend-reinscription.php:57-61) et `apply_reinscription()` retire toute ligne de l'année cible d'un enfant absent de `$files` (lignes 108-111, 124-127). La liste inclut bien les enfants inscrits à la seule année en préparation (includes/class-psc-frontend-base.php:55-63 ; includes/class-psc-school-years.php:442-448), `mark_actif()` inscrit sans classe (ligne 509) et le passage d'année déduit la classe de la date de naissance là où la réinscription renvoie null (lignes 573-579 contre includes/class-psc-frontend.php:820-821). Le message « required » pour un formulaire sans enfant confirmé est confirmé aussi (ligne 122 ; templates/frontend-portal.php:155). La décision du 25/09/2026 (feuille de route §6, « Années scolaires ») ne vise que l'enfant décoché par la famille, pas l'enfant sans case. Je baisse la gravité : il faut qu'une ligne existe déjà sur l'année cible (inscription mairie ou passage antérieur à l'envoi du formulaire), la mairie reçoit l'e-mail de retrait et peut réinscrire, et dans ces cas il n'y a généralement pas de justificatif de l'année cible à perdre. L'affichage « Fin de cycle » pour un enfant simplement sans classe reste en revanche un blocage direct de la réinscription.

<a id="ann-05"></a>

### ANN-05 — Préavis de modification : 0 affiché pour une année sans valeur, puis enregistré ; réglage général sans effet

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : RES-04.

**Emplacements** : `templates/admin-annees.php:91`, `includes/class-psc-school-years.php:179`, `includes/migrations/schema.php:75`, `includes/class-psc-admin-school-years.php:167`, `includes/helpers/lock.php:49`, `includes/helpers/lock.php:89`, `includes/class-psc-admin-config.php:154`, `templates/admin-settings.php:137`

**Constat.** Le préavis a deux sources : la colonne lock_hours de l'année et l'option psc_lock_hours des Réglages. Une année créée par le formulaire « Créer une année scolaire » a lock_hours à NULL (le délai effectif vient alors de l'option, 48 h). Le bloc « Planning — année scolaire courante » affiche pourtant 0 dans ce cas ; le premier enregistrement de ce bloc (pour saisir des plages de vacances, par exemple) écrit donc 0, et le verrou est désactivé pour toutes les familles sans que personne l'ait demandé. À l'inverse, dès que l'année porte une valeur, le champ « Préavis minimum » des Réglages affiche la valeur de l'année mais enregistre l'option, qui n'est plus lue : la modification est sans effet et le champ revient à l'ancienne valeur. L'aide des Réglages renvoie à un menu qui n'existe plus (« Périscolaire > Années scolaires »).

**Preuve.** Gabarit : `value="&lt;?php echo esc_attr((int) $planning_year->lock_hours); ?>"`. Création : l'insert de `Psc_School_Years::create()` ne porte pas lock_hours ; schéma : `lock_hours SMALLINT UNSIGNED NULL`. Enregistrement : `$lock = psc_post_int('lock_hours', psc_lock_hours());` puis `Psc_School_Year::save(…, $lock)`. Lecture : `if ($year && $year->lock_hours !== null) { $h = (int) $year->lock_hours; }` avant l'option ; `if (psc_lock_hours() === 0) return false;` dans psc_is_locked(). Réglages : `value="&lt;?php echo esc_attr(psc_lock_hours()); ?>"` mais `update_option('psc_lock_hours', max(0, min(720, $hours)));`.

**Correction proposée.** Afficher dans le bloc de l'année la valeur effective (`psc_lock_hours()`) quand la colonne est NULL, et renseigner lock_hours à la création. Choisir une seule source : soit la colonne de l'année (retirer le champ des Réglages ou en faire explicitement la valeur par défaut des nouvelles années), soit l'option. Corriger le renvoi de menu.

**Contre-vérification (confirmé).** `Psc_School_Years::create()` n'écrit pas `lock_hours` (includes/class-psc-school-years.php:179-186) et la colonne est NULL par défaut (includes/migrations/schema.php:75). Le gabarit affiche `(int) $planning_year->lock_hours`, soit 0 (templates/admin-annees.php:91), le traitement reprend la valeur envoyée (includes/class-psc-admin-school-years.php:167) et `save()` l'écrit toujours (includes/class-psc-school-year.php:380-391) ; `psc_is_locked()` renvoie alors false (includes/helpers/lock.php:89). Dans l'autre sens, les Réglages affichent `psc_lock_hours()` mais n'enregistrent que l'option (templates/admin-settings.php:137 ; includes/class-psc-admin-config.php:154-155), qui n'est plus lue dès que la colonne est renseignée (includes/helpers/lock.php:49-54). Le menu cité dans l'aide n'existe plus : la page s'appelle « Année scolaire » (includes/class-psc-admin.php:223, 377-378). Seule `ensure_default()` renseigne la colonne (includes/class-psc-school-year.php:489), pas le formulaire de création. Je baisse la gravité : la valeur 0 est visible dans le champ, la documentation demande de renseigner le préavis à cette étape, aucune donnée n'est altérée et le réglage se corrige en un enregistrement. La correction proposée est correcte.

<a id="ann-06"></a>

### ANN-06 — Passage d'année : réinscrit les enfants que la famille a décochés, sans croisement avec la campagne

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Décision « Années scolaires » du 25/09/2026 (P2-08) : non remise en cause, c'est le passage d'année qui la contourne.

**Emplacements** : `includes/class-psc-school-years.php:560`, `includes/class-psc-school-years.php:624`, `templates/admin-passage-annee.php:24`, `documentation/cycle-annuel/reinscription.md:20`, `documentation/cycle-annuel/passage-de-classe.md:14`

**Constat.** Le plan de passage prend tous les enfants inscrits à l'année de départ et les inscrit à l'année cible, sans lire le résultat de la campagne de réinscription. Lancé après la campagne, il recrée l'inscription d'un enfant que la famille a décoché (décision du 25/09/2026 : il perd son inscription) et inscrit les enfants des familles qui n'ont pas répondu, sans règlement accepté ni assurance pour l'année cible. Le récapitulatif ne montre pas qui a répondu. La seule façon d'écarter un enfant est « Sortie », qui le sort de l'année en cours. Les deux pages de documentation décrivent chacune leur procédure sans dire dans quel ordre les mener.

**Preuve.** Plan : `INNER JOIN $t_cy cy ON cy.child_id = c.id AND cy.school_year_id = %d WHERE cy.statut = 'inscrit'` (année de départ seulement). Application : `$ok = self::enroll($child_id, $to_year_id, $classe, 'inscrit');`, qui insère la ligne si elle manque. Documentation : « S'il avait déjà été réinscrit, il perd cette inscription » et « Si une famille ne fait rien […] la mairie retrouve simplement l'absence de réinscription dans le suivi de l'année cible ».

**Correction proposée.** Faire trancher l'ordre par la mairie, puis afficher dans le récapitulatif l'état de réinscription de chaque enfant (confirmé, retiré par la famille, sans réponse) et proposer un choix « ne pas inscrire » distinct de « Sortie ». Écrire l'ordre retenu dans les deux pages de documentation.

**Contre-vérification (confirmé).** `build_promotion_plan()` ne lit que les inscrits de l'année de départ (includes/class-psc-school-years.php:560-567) et `apply_promotion()` appelle `enroll()` sur l'année cible (ligne 624), qui insère la ligne absente sans règlement accepté ni assurance (lignes 386-424). Rien ne croise le résultat de la campagne. Le récapitulatif n'offre que les classes et « Sortie » (templates/admin-passage-annee.php:33-38), laquelle sort l'enfant de l'année de départ (ligne 622). Lancé après la campagne, le passage recrée donc l'inscription qu'un retrait par la famille avait supprimée, ce qui contredit la décision du 25/09/2026 (docs/feuille-de-route.md §6, « Années scolaires ») et l'étape 6 de documentation/cycle-annuel/reinscription.md:20. Aucune des deux pages ne fixe l'ordre des procédures et le point n'est pas ouvert dans la feuille de route. La correction proposée (arbitrage de la mairie, état de réinscription dans le récapitulatif, choix « ne pas inscrire ») est adaptée.

<a id="ann-07"></a>

### ANN-07 — Deux calculs du jour d'école : menus, commande fournisseur et pointage ignorent les fériés et les plages de l'année

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-06.

**Emplacements** : `includes/helpers/school-calendar.php:19`, `includes/class-psc-school-year.php:166`, `includes/class-psc-school-year.php:212`, `includes/class-psc-supplier-orders.php:80`, `includes/class-psc-sidscm.php:419`, `includes/class-psc-frontend-menus.php:89`, `includes/class-psc-menus.php:343`, `templates/admin-annees.php:116`

**Constat.** `psc_is_school_day()` (donc `psc_open_days()` et `psc_next_open_week()`) lit le calendrier importé et les fériés calculés de la métropole. `Psc_School_Year::is_school_day()`, utilisé par le planning et la facturation, lit les plages de vacances de l'année quand elles existent et la table des fériés de l'année. Les deux divergent dès que la mairie utilise les réglages de l'année. Un férié retiré (« Un jour retiré redevient un jour d'école ») devient déclarable et facturable, mais reste absent de la commande fournisseur, des menus et du pointage (refus « not_open »). Un pont ajouté ferme le planning mais reste un jour ouvert pour les menus et la commande. Des plages saisies sans import, ou différentes de l'import, donnent le même écart.

**Preuve.** Aide : `if (psc_is_school_vacation($date_str)) return false; if (psc_is_holiday($date_str)) return false;` (psc_is_holiday = `in_array($date_str, psc_french_holidays($year), true)`). Classe : `if ($ranges) { … return false; }` et `if (empty($holidays)) { return psc_is_holiday($date); } return in_array($date, $holidays, true);`. Appelants de l'aide : `$jours_dates = psc_open_days($semaine);` (commande), `if (!in_array($date, array_values(psc_open_days($monday)), true))` (pointage), `if (psc_is_school_day($day_date)) return true;` (menus).

**Correction proposée.** Faire de `psc_is_school_day()` un simple appel à `Psc_School_Year::is_school_day()` (une seule règle, déjà mise en cache par requête), puis vérifier les écrans menus, commande et SIDSCM sur une semaine avec pont ajouté et férié retiré.

**Contre-vérification (confirmé).** Les deux règles existent et divergent comme décrit : includes/helpers/school-calendar.php:19-24 lit Psc_School_Calendar::is_closed() (import et fermetures manuelles) puis les fériés calculés (includes/helpers/dates.php:104), alors que includes/class-psc-school-year.php:166-176 et :212-219 lisent les plages de l'année et la table psc_holidays. Les appelants cités utilisent bien l'aide : class-psc-supplier-orders.php:80, class-psc-sidscm.php:419 (refus « not_open »), class-psc-frontend-menus.php:89 et :110, class-psc-menus.php:343, tandis que le planning et la facturation passent par la classe (class-psc-planning.php:103, :327, :802). Aucune décision de docs/feuille-de-route.md §6 ni d'AGENTS.md ne couvre cet écart ; le commentaire « Ne dépend d'aucune configuration en base » de l'aide est d'ailleurs faux. Correction proposée incomplète : pour une date hors de toute année, Psc_School_Year::for_date() se replie sur l'année courante (class-psc-school-year.php:90-97) ; avec des plages saisies, les jours d'été deviendraient des jours d'école pour les menus et psc_next_open_week(), il faut donc aussi borner aux dates de l'année.

<a id="ann-08"></a>

### ANN-08 — Un jour férié retiré revient à chaque enregistrement de la configuration de l'année

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-year.php:410`, `includes/class-psc-school-year.php:436`, `includes/class-psc-school-year.php:459`, `includes/class-psc-admin-school-years.php:184`

**Constat.** `Psc_School_Year::save()` relance le pré-remplissage des fériés à chaque appel, y compris pour une année existante. Un férié que la mairie a retiré (le jour redevient un jour d'école, avec des déclarations possibles) est donc réinséré dès qu'elle enregistre le bloc « Planning — année scolaire courante » pour une autre raison (plage de vacances, préavis, dates). Le jour redevient fermé et les déclarations qui s'y trouvaient ne sont plus comptées, sans avertissement ni e-mail.

**Preuve.** `save()` : `self::seed_holidays($year_key, $date_start, $date_end);` exécuté dans les deux branches (mise à jour et création). `seed_holidays()` : `INSERT IGNORE INTO $t (year_key, jour_date) VALUES (%s, %s)` pour tous les fériés de la période (clé unique year_date). Retrait : `$wpdb->delete(psc_table('holidays'), array('year_key' => $year_key, 'jour_date' => $date), …)`.

**Correction proposée.** Ne pré-remplir les fériés qu'à la création de l'année (branche insert), ou seulement pour les dates nouvellement couvertes quand les bornes s'élargissent.

**Contre-vérification (confirmé).** save() appelle seed_holidays() sans condition après l'écriture, pour une mise à jour comme pour une création (includes/class-psc-school-year.php:385-412), et seed_holidays() réinsère par INSERT IGNORE tous les fériés métropole de la période (:426-439). Le seul appelant en production de save() pour une année existante est le formulaire « Planning — année scolaire courante » (includes/class-psc-admin-school-years.php:184), donc un férié retiré par remove_holiday() (:459-467) revient au premier enregistrement des plages, du préavis ou des dates, sans message ni e-mail. Aucun test ni décision ne présente ce comportement comme voulu ; le texte de l'écran promet l'inverse (templates/admin-annees.php:116). Correction : préférer la variante « dates nouvellement couvertes », car Psc_School_Years::update() (class-psc-school-years.php:216-237) ne pré-remplit rien quand les bornes changent depuis « Années existantes ».

<a id="ann-09"></a>

### ANN-09 — Deux définitions de l'année courante mêlées dans les mêmes écrans

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : L · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-year.php:80`, `includes/class-psc-school-years.php:86`, `includes/class-psc-admin-inscriptions.php:26`, `includes/class-psc-admin-inscriptions.php:50`, `includes/class-psc-admin-inscriptions.php:206`, `includes/class-psc-frontend-inscriptions.php:98`, `includes/class-psc-frontend-inscriptions.php:192`, `includes/class-psc-assurances.php:36`, `templates/admin-annees.php:10`

**Constat.** `Psc_School_Year::active()` désigne l'année qui couvre aujourd'hui (sinon la plus récente) ; `Psc_School_Years::active()` celle au statut « active ». Les deux portent le même nom et sont utilisées côte à côte. Effets constatés dans le code. (1) Écran « Présences déclarées » : les mois proposés sont ceux de l'année par dates, les classes celles de l'année par statut ; après la date de fin, si l'année suivante existe déjà, les mois de l'année écoulée ne sont plus accessibles (le mois demandé est remplacé), alors que les factures de juin et juillet se font à ce moment-là. L'export CSV, lui, a été corrigé pour lire l'année du mois. (2) Espace famille : le planning affiché suit les dates, la classe et l'assurance suivent le statut ; activer l'année suivante avant la fin des cours bloque la modification du planning en cours pour tout enfant sans assurance de la nouvelle année. (3) Le libellé « Active (visible sur le site) » et l'avis « c'est désormais celle visible par les familles » sont inexacts : l'année du planning des familles change par les dates, sans activation. (4) Le bloc de configuration ne permet de régler plages, fériés et préavis que pour l'année par dates, jamais à l'avance pour la suivante.

**Preuve.** `active()` par dates : `if ($row->date_start &lt;= $today && $row->date_end >= $today) return $row; } return $rows ? $rows[0] : null;` ; par statut : `WHERE statut = 'active' ORDER BY id DESC LIMIT 1`. Présences : `$annee = Psc_School_Year::active(); $months = Psc_School_Year::months();` puis `if (!preg_match(…) || !in_array($mois, $month_keys, true)) { … }` et `$year_id = Psc_School_Years::active_id();` pour les classes ; export : « Année du mois exporté, pas l'année active ». Famille : `$year = Psc_School_Year::active();` et, dans la même charge utile, `Psc_School_Years::enrollment($c->id, Psc_School_Years::active_id())` ; `has_valid()` : `$year_id = Psc_School_Years::active_id();`.

**Correction proposée.** Renommer pour lever l'ambiguïté (par exemple `current_by_date()` et `active()`), et faire lire à chaque écran la classe et l'assurance de l'année dont il affiche le planning. Dans « Présences déclarées », ajouter un sélecteur d'année ou accepter tout mois d'une année existante. Corriger les deux libellés.

**Contre-vérification (confirmé).** Les faits sont exacts, mais la coexistence des deux définitions est un choix documenté (« Deux règles de sélection, et deux seulement », includes/class-psc-school-year.php:24-31) : le renommage est donc cosmétique. Le défaut réel est l'effet (1) : class-psc-admin-inscriptions.php:26-34 tire les mois de l'année par dates ; après la date de fin, si l'année suivante existe, active() renvoie cette dernière (class-psc-school-year.php:83-86) et un mois de l'année écoulée est remplacé, sans sélecteur d'année dans templates/admin-inscriptions.php:28-36, alors que l'export a été corrigé (class-psc-admin-inscriptions.php:203-205). L'effet (2) est vérifié (class-psc-frontend-inscriptions.php:98, :114, :189 ; class-psc-assurances.php:35-36) mais découle d'une règle assumée dans le commentaire de has_valid() (class-psc-assurances.php:29-34). L'effet (4) est exagéré : après la date de fin, le bloc de configuration vise l'année la plus récente, donc la suivante est réglable avant la rentrée, seulement pas pendant l'année en cours (class-psc-admin-school-years.php:162, :259). L'effet (3) est une imprécision de libellé (templates/admin-annees.php:10, :271).

<a id="ann-10"></a>

### ANN-10 — L'année active peut être archivée ; l'archivage ne met rien en lecture seule

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-annees.php:291`, `includes/class-psc-school-years.php:322`, `includes/class-psc-school-years.php:253`, `documentation/configuration/annee-scolaire.md:20`

**Constat.** Le bouton « Archiver » est proposé sur l'année active et `archive()` ne la refuse pas, alors que `delete()` la refuse et que `activate()` a été réécrit pour ne jamais laisser le site sans année active. Après ce clic, plus aucun enfant n'est « inscrit à une année ouverte » : l'espace famille n'a plus d'enfant pour le planning et l'assurance est considérée manquante, jusqu'à une réactivation. Par ailleurs le statut « archivee » n'est lu nulle part : la confirmation (« Elle restera consultable en lecture seule ») et la documentation promettent une lecture seule qui n'existe pas ; `archive()` ne vérifie pas son écriture et ne vide pas le cache de Psc_School_Year.

**Preuve.** Gabarit : `&lt;?php if ($y->statut !== 'archivee'): ?>` autour du formulaire psc_archive_school_year. `archive()` : `$wpdb->update($t_years, array('statut' => 'archivee'), array('id' => $id), …); return true;`. `delete()` : `if ($year->statut === 'active') { return new WP_Error('active_year', …) }`. Recherche de « archivee » dans includes/ et templates/ : uniquement les deux écritures, la contrainte de l'installateur et ce test de gabarit. Documentation : « Une panne ne peut donc pas laisser le site sans année active ».

**Correction proposée.** Refuser l'archivage de l'année active (même message que la suppression) et masquer le bouton pour elle. Soit implémenter la lecture seule (refus des écritures de planning et d'inscription sur une année archivée), soit retirer la promesse du libellé et de la documentation.

**Contre-vérification (confirmé).** Le bouton « Archiver » est affiché pour tout statut autre que « archivee », année active comprise (templates/admin-annees.php:291-298), et archive() ne teste ni le statut ni le résultat de son écriture, et ne vide pas le cache (includes/class-psc-school-years.php:322-331), alors que delete() refuse l'année active (:253-255). Après ce clic, active_id() vaut 0 : has_valid() renvoie faux (class-psc-assurances.php:35-37) et les enfants inscrits à cette seule année sortent de inscrit_ouvert_sql() (class-psc-school-years.php:442-447), donc du planning des familles (class-psc-frontend-base.php:58) et des envois de menus (class-psc-menus.php:453). Nuance : le statut n'est pas « lu nulle part », il est lu en creux par cette condition et par la purge (class-psc-retention.php:404), mais aucun code ne refuse une écriture sur une année archivée ; la lecture seule promise par templates/admin-annees.php:296 et documentation/configuration/annee-scolaire.md:24 n'existe pas. Réversible par « Activer », et le clic passe par une confirmation, d'où une gravité moyenne.

<a id="ann-13"></a>

### ANN-13 — Effectifs de l'onglet Calendrier : les enfants en journée complète ne sont comptés dans aucune prestation

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin-calendar-v2.php:224`, `includes/class-psc-admin-calendar-v2.php:286`, `includes/class-psc-admin-calendar-v2.php:207`, `templates/admin-calendar-v2.php:76`

**Constat.** Les compteurs des pastilles (« Cantine (12) ») sont calculés par prestation facturée : un enfant dont la journée complète est facturée au forfait est compté dans FORF uniquement, pas dans GM, CANT ni GS. Le compteur FORF est calculé (`forf_count`) mais n'est affiché nulle part. L'effectif visible par la mairie est donc minoré de tous les enfants en journée complète, et ne correspond pas aux nombres de l'aperçu de fermeture (qui compte les créneaux de présence et les forfaits). La requête des enfants n'exclut pas non plus les familles désactivées, contrairement à l'aperçu et à l'export CSV (`p.active = 1`).

**Preuve.** `foreach (psc_billing_services($day, …) as $svc) { if ($svc === 'FSR') $svc = $forf; $counts[$date][$svc] = ($counts[$date][$svc] ?? 0) + 1; }` ; `'forf_count' => $counts[$date][$forf],` ; gabarit : seul `&lt;?php if ($svc['count']): ?> (&lt;?php echo (int) $svc['count']; ?>)` est rendu. Recherche de « forf_count » dans tout le dépôt (PHP, JS, TS, CSS) : cette seule ligne.

**Correction proposée.** Compter la présence par créneau avec `psc_day_slots()` pour les pastilles (c'est le rôle que lui donne docs/contrats-planning.md pour le pointage et les avis de fermeture), ou afficher le compteur de forfaits à côté ; ajouter `p.active = 1` à la requête. Mettre à jour la ligne « effectifs du calendrier mairie » de docs/contrats-planning.md en conséquence.

**Contre-vérification (confirmé).** Le calcul existe tel que décrit : includes/class-psc-admin-calendar-v2.php:216-228 compte par prestation facturée, `forf_count` (ligne 286) n'est lu nulle part (seule occurrence du dépôt) et templates/admin-calendar-v2.php:76 n'affiche que GM, CANT et GS. Avec les tarifs par défaut (includes/helpers/services.php:119, forfait 11,70 € pour 12,35 € de créneaux) toute journée complète est facturée FORF, donc absente des trois pastilles ; un midi « sans repas » (compté sous MSR) disparaît de la même façon. Le choix de `psc_billing_services()` pour ces effectifs est bien documenté (docs/contrats-planning.md:16), mais il supposait d'afficher le compteur de forfaits, ce qui n'est pas fait : ce n'est donc pas un choix assumé. La requête des enfants (lignes 207-210) n'a effectivement pas de `p.active = 1`, alors que `families_for()` l'applique (includes/class-psc-school-calendar.php:623) et qu'une famille peut être désactivée en gardant ses enfants inscrits (includes/class-psc-admin-familles.php:462). Correction à compléter : `psc_day_slots()` renvoie MSR pour le midi sans repas, qui n'a pas de pastille ; il faut décider s'il compte dans la pastille Cantine.

<a id="ann-14"></a>

### ANN-14 — Bouton « Préremplir le formulaire » cassé ; « Déjà créée » comparé sur les dates exactes

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : PRA-13 (scripts écrits dans les gabarits, mis de côté) : nouveau, ce script-ci est cassé.

**Emplacements** : `templates/admin-annees.php:411`, `templates/admin-annees.php:243`, `includes/class-psc-admin-school-years.php:230`, `includes/class-psc-school-calendar.php:554`

**Constat.** Le script en ligne des années candidates écrit dans un champ `psc-y-label` qui n'existe plus depuis que l'année est nommée d'après sa rentrée (le formulaire n'a que `psc-y-debut` et `psc-y-fin`). La première instruction lève une erreur et les dates ne sont jamais préremplies : le bouton ne fait rien. Aucun test ne couvre ce bouton. De plus une année candidate est dite « Déjà créée » seulement si ses deux dates sont identiques à une année existante, alors que l'unicité porte sur la rentrée : une année existante aux dates légèrement différentes reste proposée, et sa création échoue avec « Une année existe déjà pour cette rentrée ».

**Preuve.** `document.getElementById('psc-y-label').value = btn.getAttribute('data-label');` (lignes 411, 414, 415) ; recherche de « psc-y-label » dans le dépôt : ces trois lignes seulement. Contrôleur : `$existing_ranges[$y->date_debut . '|' . $y->date_fin] = true;` et `$c['exists'] = isset($existing_ranges[$c['date_debut'] . '|' . $c['date_fin']]);`. Recherche de « year-candidate » dans tests/ et bin/ : aucune occurrence.

**Correction proposée.** Retirer les trois lignes `psc-y-label` et l'attribut `data-label`, donner le focus à `psc-y-debut`. Marquer « Déjà créée » d'après `Psc_School_Years::key_for_start($c['date_debut'])`. Déplacer le script dans un fichier d'assets et ajouter un scénario Playwright.

**Contre-vérification (confirmé).** templates/admin-annees.php:411 écrit dans `psc-y-label`, identifiant absent du dépôt hors des lignes 411, 414 et 415 ; le formulaire n'a que `psc-y-debut` et `psc-y-fin` (lignes 243-245). La première instruction lève donc une erreur sur `null` et les deux dates ne sont jamais remplies ; aucun autre script n'écoute `.psc-year-candidate-btn` et aucun test ne référence `year-candidate`. La comparaison « Déjà créée » porte bien sur le couple de dates exactes (includes/class-psc-admin-school-years.php:228-234) alors que `checked_key()` refuse sur la clé de rentrée (includes/class-psc-school-years.php:158-165, avis `year_exists` de templates/admin-annees.php:16). Le déplacement du script hors du gabarit est déjà listé « mis de côté » sous PRA-13 (docs/feuille-de-route.md:26), mais ce point ne couvre pas le bouton cassé ; la correction proposée est juste.

<a id="ann-15"></a>

### ANN-15 — Deux formulaires modifient les dates d'une même année avec des règles différentes

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-year.php:351`, `includes/class-psc-school-years.php:216`, `includes/class-psc-admin-school-years.php:184`, `templates/admin-annees.php:31`, `documentation/configuration/annee-scolaire.md:31`

**Constat.** Les dates d'une année se modifient dans « Années existantes » (`Psc_School_Years::update()`) et dans « Planning — année scolaire courante » (`Psc_School_Year::save()`). La documentation dit que cela « revient au même », mais : update() laisse la clé suivre la rentrée, save() refuse ce cas ; save() réécrit aussi plages, préavis et fériés, update() non ; les validations (dates, ordre) sont écrites deux fois. Toutes les erreurs de save() sont ramenées au seul message « vérifiez les dates (la fin doit suivre le début) », y compris le changement de rentrée et l'échec d'écriture. Les codes `psc_year_create` et `psc_year_update` (échec SQL) n'ont pas d'entrée dans la carte des avis : l'écran se recharge sans aucun message.

**Preuve.** save() : `if (Psc_School_Years::key_for_start($date_start) !== $year_key) { return new WP_Error('year_key_mismatch', …) }` ; update() : « Si la rentrée change, la clé suit ». Contrôleur : `if (is_wp_error($result)) { self::redirect_years('year_config_invalid'); }`. Carte des avis du gabarit : pas de clé `psc_year_create`, `psc_year_update`, `year_key_mismatch` ni `psc_year_save` ; `psc_admin_notice_map()` : « Rien si le code est vide ou inconnu ».

**Correction proposée.** Garder un seul chemin d'écriture des dates (update() avec sa validation) et faire du bloc de configuration un enregistrement des seuls plages, préavis et fériés. Ajouter les avis manquants et transmettre le code d'erreur réel.

**Contre-vérification (confirmé).** Les deux chemins existent et divergent : `Psc_School_Year::save()` refuse un changement de rentrée (includes/class-psc-school-year.php:364-366) alors que `Psc_School_Years::update()` fait suivre la clé (includes/class-psc-school-years.php:211-237), et seul save() relance `seed_holidays()` (ligne 410). Le contrôleur ramène toute erreur de save() à `year_config_invalid` (includes/class-psc-admin-school-years.php:184-187), dont le texte ne parle que de l'ordre des dates (templates/admin-annees.php:31), ce qui masque `year_key_mismatch` et `psc_year_save`. Les codes `psc_year_create` et `psc_year_update` (includes/class-psc-school-years.php:188 et 234) sont transmis tels quels par les gestionnaires mais absents de la carte des avis, et `psc_admin_notice_map()` n'affiche rien pour un code inconnu (includes/helpers/admin-ui.php:49). La documentation affirme bien que les deux formulaires « reviennent au même » (documentation/configuration/annee-scolaire.md:31). Rien dans la feuille de route ne fait de cette dualité un choix arrêté ; l'impact reste limité à des messages trompeurs ou absents, sans perte de données.

<a id="ann-11"></a>

### ANN-11 — « Réouvrir ce jour » proposé sur des jours qui ne peuvent pas rouvrir, avec message de succès

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/js/admin-calendar-v2.js:64`, `includes/class-psc-admin-calendar-v2.php:264`, `includes/class-psc-school-calendar.php:886`, `includes/class-psc-school-year.php:240`, `includes/class-psc-admin-school-years.php:382`, `templates/admin-annees.php:26`

**Constat.** L'onglet Calendrier propose « Réouvrir ce jour » sur tout jour fermé : week-end, mercredi, férié, vacances d'une plage saisie, fermeture manuelle. `open_day()` écrit une ligne « ouvert » dans le calendrier, mais l'état du jour teste d'abord le week-end, le mercredi, les plages de l'année puis la table des fériés : seuls une fermeture manuelle et un jour de vacances importé (plages vides) rouvrent réellement. Dans les autres cas l'appel répond « succès », la page se recharge et rien ne change ; le formulaire « Réouvrir le » de l'onglet Historique affiche « Jour réouvert. » dans les mêmes conditions. La documentation mentionne l'exception pour les vacances et les fériés, pas l'interface. Chaque clic laisse en outre une ligne manuelle qui protège ensuite ce jour d'un futur import.

**Preuve.** JS : `if (status === 'closed_day') { addMenuItem(items, t('reopen_day'), …ajax('psc_cal_v2_open_day', { date: date }) …`. PHP : tout état différent de « school » donne `'status' => 'closed_day'`. `open_day()` : `ON DUPLICATE KEY UPDATE label = NULL, is_closed = 0, source = 'manual'` puis `return true;`. `day_status()` : `if ($dow >= 6) … elseif ($dow === 3) … elseif (self::is_vacation($date)) … elseif (self::is_holiday($date)) … elseif (self::is_manually_closed($date))`. Historique : `Psc_School_Calendar::open_day($date); self::redirect_years('opened');`.

**Correction proposée.** Transmettre la catégorie du jour au navigateur (elle est déjà calculée) et ne proposer la réouverture que pour « closed » et pour « vacation » issue de l'import ; pour un férié, renvoyer vers « Jours fériés à exclure ». Côté serveur, faire renvoyer par `open_day()` l'état obtenu et afficher un message explicite quand le jour reste fermé.

**Contre-vérification (confirmé).** Le menu propose la réouverture pour tout jour « closed_day » (assets/js/admin-calendar-v2.js:64-69) et le serveur donne ce statut à tout jour non scolaire (includes/class-psc-admin-calendar-v2.php:248-270) ; la catégorie est calculée (:250, :267) mais ni le gabarit ni le script ne la lisent. open_day() écrit toujours une ligne manuelle ouverte et renvoie true (includes/class-psc-school-calendar.php:886-903), alors que day_status() teste d'abord week-end, mercredi, plages et fériés (includes/class-psc-school-year.php:242-252) : seuls une fermeture manuelle et un jour de vacances importé sans plages rouvrent. Le message « Jour réouvert. » part sans contrôle (class-psc-admin-school-years.php:382-383 ; templates/admin-annees.php:26). Gravité ramenée à basse : aucun effet sur la facturation, l'onglet Calendrier montre que rien n'a changé et documentation/configuration/calendrier-vacances.md:30 signale l'exception ; reste la ligne manuelle parasite, que l'import ne réécrit plus (class-psc-school-calendar.php:386).

<a id="ann-12"></a>

### ANN-12 — Une fermeture manuelle s'affiche « Vacances » : son motif n'apparaît jamais dans la configuration par défaut

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-year.php:166`, `includes/class-psc-school-year.php:246`, `includes/helpers/school-calendar.php:11`, `includes/class-psc-admin-calendar-v2.php:257`

**Constat.** Quand l'année n'a pas de plages de vacances (cas par défaut), `is_vacation()` se replie sur `psc_is_school_vacation()`, qui renvoie vrai pour tout jour fermé du calendrier, fermetures manuelles comprises. L'état « closed » de `day_status()` n'est donc atteint que si des plages sont saisies. Dans l'onglet Calendrier, une fermeture « Formation des enseignants » s'affiche « Vacances » et le motif saisi dans la fenêtre n'est jamais montré ; le libellé des vacances importées (« Vacances de la Toussaint ») ne l'est pas non plus, alors que les lignes du calendrier sont chargées « pour les libellés affichés ».

**Preuve.** `psc_is_school_vacation($date_str) { return Psc_School_Calendar::is_closed($date_str); }` (is_closed lit `is_closed` sans filtre de source). `day_status()` : `elseif (self::is_vacation($date)) { $status = 'vacation'; } … elseif (self::is_manually_closed($date)) { $status = 'closed'; }`. Affichage : `elseif ($status === 'vacation') { $label = __('Vacances', …); } elseif ($status === 'closed') { $row = … $school_calendar[$date] …; $label = $row && $row->label ? $row->label : … }`.

**Correction proposée.** Tester la fermeture manuelle avant les vacances dans `day_status()`, et afficher le libellé de la ligne du calendrier pour « vacation » comme pour « closed ».

**Contre-vérification (confirmé).** Sans plages saisies, is_vacation() se replie sur psc_is_school_vacation() (includes/class-psc-school-year.php:166-176), qui renvoie Psc_School_Calendar::is_closed() sans filtre de source (includes/helpers/school-calendar.php:11-13 ; class-psc-school-calendar.php:40-50). Une fermeture manuelle sort donc en « vacation » avant d'atteindre le test de fermeture manuelle (class-psc-school-year.php:246-251), et l'écran affiche « Vacances » (includes/class-psc-admin-calendar-v2.php:257-258) ; le libellé de la ligne n'est lu que pour « closed » (:259-262), si bien que ni le motif saisi ni le libellé importé n'apparaissent. Aucun test ne couvre ce libellé. Gravité ramenée à basse : défaut d'affichage côté mairie uniquement, le jour est bien fermé et l'e-mail aux familles porte le motif (class-psc-school-calendar.php:744-746). La correction proposée est valable : les autres lecteurs de day_status() ne distinguent que « school » (class-psc-planning.php:802).

<a id="ann-16"></a>

### ANN-16 — Fermeture d'une prestation et réouvertures : résultat SQL ignoré, familles prévenues même si rien n'est écrit

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-calendar.php:975`, `includes/class-psc-school-calendar.php:726`, `includes/class-psc-school-calendar.php:893`, `includes/class-psc-school-calendar.php:1015`, `includes/class-psc-admin-calendar-v2.php:333`

**Constat.** `close_range()` vérifie chaque écriture, annule la transaction et renvoie une erreur avant toute notification. `close_service()`, `open_day()` et `open_service()` ignorent le résultat de leur requête : la fermeture d'une prestation lance les e-mails « prestation fermée » et « forfait déclassé » même si l'insertion a échoué, et les réouvertures répondent toujours « succès ». `open_service()` ne valide pas non plus le code de prestation (seul l'appelant AJAX le fait).

**Preuve.** close_range() : `if ($ok === false) { $wpdb->query('ROLLBACK'); return new WP_Error('db_error', …); }`. close_service() : `$wpdb->query($wpdb->prepare("INSERT INTO $t_svc …"));` suivi directement de `Psc_Envois::lancer('fermeture_service', …)`. open_day() : `$wpdb->query(…); self::flush_closed_cache(); … return true;`. AJAX : `Psc_School_Calendar::open_day($date); wp_send_json_success();`.

**Correction proposée.** Tester le retour des trois requêtes, renvoyer un WP_Error comme close_range() et ne lancer les envois qu'après une écriture réussie ; valider le code de prestation dans open_service().

**Contre-vérification (confirmé).** Le contraste est exact : `close_range()` teste chaque écriture et annule (includes/class-psc-school-calendar.php:721-729), alors que `close_service()` (lignes 972-977), `open_day()` (889-894) et `open_service()` (1014-1017) ignorent le retour de `$wpdb->query()` ; close_service() enchaîne sur `store_closure()` et `Psc_Envois::lancer()`, et les appels AJAX répondent toujours succès (includes/class-psc-admin-calendar-v2.php:333-334 et 377-378). Le reliquat P2-02 de la feuille de route (docs/feuille-de-route.md:71) ne vise que la génération des factures : ce point n'y figure pas. Je baisse la gravité : il faut un échec SQL sur une écriture d'une ligne, cas rare où l'enregistrement de la fermeture à notifier échouerait le plus souvent aussi, et le code de prestation de `open_service()` est validé par son seul appelant (ligne 373) dans une requête préparée, donc sans effet exploitable. La correction proposée est bonne ; y ajouter le vidage des caches de planning après réouverture d'une prestation mériterait vérification.

<a id="ann-17"></a>

### ANN-17 — Psc_School_Year et Psc_School_Years : mêmes lectures de la même table, en double et avec des sémantiques différentes

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : redondance · **Effort** : L · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-year.php:52`, `includes/class-psc-school-years.php:73`, `includes/class-psc-school-year.php:64`, `includes/class-psc-school-years.php:138`, `includes/class-psc-school-year.php:494`, `includes/class-psc-school-years.php:78`, `includes/class-psc-school-year.php:90`, `includes/class-psc-school-years.php:110`, `includes/class-psc-school-year.php:108`, `includes/class-psc-school-years.php:129`, `includes/helpers/school-calendar.php:75`

**Constat.** Depuis le schéma 4.15.0 l'année est une seule ligne, mais deux classes la lisent chacune à leur façon : `all()` en double (l'une mise en cache avec alias date_start / date_end, l'autre non) ; `get($clé)` et `get_by_key()` ; `get_by_id()` et `get()` ; deux `for_date()` dont le repli diffère (année par dates d'un côté, année au statut actif de l'autre — la commande fournisseur utilise les deux, lignes 93 et 257) ; deux `active()` de sens différents ; deux écritures (`save()` et `create()` / `update()`) aux validations recopiées. La clé d'une rentrée est calculée à trois endroits avec deux seuils : août pour `year_key_for_date()` et `key_for_start()` (code identique), septembre pour `current_key()` et `psc_rentree_year()`. Le commentaire de `id_for_date()` annonce « ou 0 », ce qui n'arrive jamais dès qu'une année existe, à cause du repli.

**Preuve.** `year_key_for_date()` et `key_for_start()` : `$y = (int) substr($d, 0, 4); if ((int) substr($d, 5, 2) &lt; 8) $y--; return $y . '-' . ($y + 1);` dans les deux fichiers. `psc_rentree_year()` : `return $month >= 9 ? $year : $year - 1;`. `Psc_School_Years::for_date()` : `return $row ?: self::active();` (statut) ; `Psc_School_Year::for_date()` : `return self::active();` (dates). `get_by_id()` : `'SELECT \*, date_debut AS date_start, date_fin AS date_end FROM … WHERE id = %d'` contre `'SELECT \* FROM … WHERE id = %d'`.

**Correction proposée.** Réunir les lectures et écritures de la ligne d'année dans une seule classe (une lecture mise en cache, un seul `for_date()` sans repli implicite, une seule fonction de clé de rentrée), l'autre ne gardant que les inscriptions enfant × année. À mener avec les scripts bin/verify-school-year-\*.php comme filet.

**Contre-vérification (confirmé).** Les doublons sont réels : deux `all()` (includes/class-psc-school-year.php:52, includes/class-psc-school-years.php:73), `get()`/`get_by_key()`, `get_by_id()`/`get()`, deux `for_date()` au repli différent (school-year.php:90-97 vers l'année courante par dates, school-years.php:110-120 vers l'année au statut actif), et la commande fournisseur emploie bien les deux (includes/class-psc-supplier-orders.php:93 et 257). Le seuil de rentrée diffère aussi : août dans `year_key_for_date()` et `key_for_start()` (code identique), septembre dans `psc_rentree_year()` (includes/helpers/school-calendar.php:75-82). En revanche les deux `active()` de sens différents et le maintien de l'interface de `Psc_School_Year` sont un choix écrit lors de P2-08 (en-tête de school-year.php:24-31 ; docs/audits/2026-09-06-audit-protection-des-donnees.md:569 ; docs/feuille-de-route.md:140) : cette partie n'est pas un défaut. Aucun écart visible n'est démontré, les replis ne divergeant que pour une date hors de toute année ; c'est une dette de maintenance, d'où la gravité basse. La fusion proposée touche un modèle validé par la mairie et doit passer par une proposition préalable (AGENTS §3.1), pas par un simple refactoring.

<a id="ann-18"></a>

### ANN-18 — Correction mairie : « Planning mis à jour, e-mail envoyé » affiché même sans changement ni envoi

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-inscriptions.php:7`, `templates/admin-inscriptions.php:13`, `includes/class-psc-admin-inscriptions.php:99`, `includes/class-psc-admin-inscriptions.php:145`, `includes/class-psc-admin-inscriptions.php:152`

**Constat.** Le message de retour est toujours « Planning mis à jour. Un récapitulatif a été envoyé par e-mail à la famille. », y compris quand la famille n'a aucun enfant ou quand rien n'a changé (aucun e-mail n'est alors envoyé). Le texte d'aide annonce un e-mail « à chaque enregistrement ». Le résultat de chaque `toggle_exception()` est ignoré : une écriture refusée ou en échec figure quand même dans l'e-mail à la famille et dans les compteurs du journal.

**Preuve.** `if (empty($children)) { self::redirect_to_inscriptions($parent_id, $mois, 'saved'); }` ; `Psc_Planning::toggle_exception((int) $cid, $date, $svc, true, true);` sans lecture du statut ; `if ($diff_added || $diff_removed) { Psc_Mailer::send_admin_correction(…) }` puis `self::redirect_to_inscriptions($parent_id, $mois, 'saved');` dans tous les cas.

**Correction proposée.** Ne garder dans le diff notifié et journalisé que les triplets dont le statut est « added » ou « removed » ; distinguer les messages « aucune modification » et « modifications enregistrées et notifiées ».

<a id="ann-19"></a>

### ANN-19 — Import du calendrier : les messages d'erreur précis ne sont jamais affichés

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-school-years.php:286`, `includes/class-psc-admin-school-years.php:314`, `templates/admin-annees.php:20`, `includes/class-psc-school-calendar.php:322`

**Constat.** `Psc_School_Calendar` produit une douzaine de messages traduisibles (adresse refusée, trop de redirections, calendrier trop volumineux, dates aberrantes, fermeture continue de plus de 100 jours, aucun jour de zone C, échec d'enregistrement). Les deux contrôleurs les remplacent par un code unique : « Le calendrier officiel n'a pas pu être téléchargé. Réessayez plus tard » même quand il a été téléchargé puis refusé, et « Le fichier n'a pas pu être lu » même quand il a été lu puis refusé. La secrétaire ne peut pas savoir pourquoi l'import échoue, alors que la documentation décrit ces refus. La limite de 2 Mo est écrite deux fois (constante ICS_MAX_BYTES et `2 \* MB_IN_BYTES`).

**Preuve.** `$result = Psc_School_Calendar::import(); if (is_wp_error($result)) { self::redirect_years('import_failed'); }` et `if (is_wp_error($result)) { self::redirect_years('upload_failed'); }`. Aucune occurrence de `get_error_message` dans class-psc-admin-school-years.php ni class-psc-admin-calendar-v2.php.

**Correction proposée.** Transmettre le code du WP_Error (psc_ics_url, psc_ics_aberrant, psc_ics_too_large, psc_ics_parse, psc_ics_db…) et ajouter les avis correspondants, ou stocker le message dans un transient affiché une fois. Utiliser la constante ICS_MAX_BYTES dans le contrôleur.

<a id="ann-20"></a>

### ANN-20 — Passage d'année et bascule en bloc : classe non validée, compteurs du journal inexacts

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-school-years.php:118`, `includes/class-psc-admin-school-years.php:135`, `includes/class-psc-admin-familles.php:48`, `includes/class-psc-frontend-inscriptions.php:371`

**Constat.** La classe corrigée dans le récapitulatif du passage d'année est seulement assainie, sans contrôle par rapport à la liste des classes, alors que la création d'un enfant par la mairie la contrôle ; un code inconnu serait enregistré tel quel, puis traité comme « classe inconnue » au passage suivant et comme « fin de cycle » à la réinscription. Le journal compte comme « corrections manuelles » toutes les lignes du plan (chaque ligne poste sa liste déroulante), pas les lignes réellement modifiées ; les années de départ et d'arrivée ne sont pas vérifiées à la préparation. Côté famille, le journal de la bascule en bloc compte les dates envoyées, pas celles réellement appliquées (`$applied`).

**Preuve.** `if (isset($_POST[$key])) { $overrides[$row['child_id']] = sanitize_text_field(wp_unslash($_POST[$key])); }` puis `'corrections_manuelles' => count($overrides)`. Familles : `$allowed = array_keys(Psc_School_Years::classe_options()); if (!in_array($classe, $allowed, true)) $classe = '';`. Bascule : `'meta' => array('jours' => count($dates), …)` alors que `$applied = Psc_Planning::toggle_exception_bulk(…)` est disponible.

**Correction proposée.** Refuser toute valeur hors `classe_options()` et « sortie » ; ne compter que les lignes dont la valeur diffère de `classe_proposee` ; journaliser `count($applied)`.

<a id="ann-21"></a>

### ANN-21 — Jour férié ajouté sans contrôle d'appartenance à l'année

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-school-years.php:202`, `includes/class-psc-school-year.php:212`, `templates/admin-annees.php:144`

**Constat.** « Ajouter un jour férié » enregistre la date sous la clé de l'année courante sans vérifier qu'elle tombe entre ses bornes (le champ n'a ni min ni max). La lecture cherche les fériés sous la clé de l'année qui couvre la date : un pont saisi pour l'année suivante est donc listé dans l'année courante mais n'a aucun effet le jour venu. Les plages de vacances ne sont pas bornées non plus.

**Preuve.** Écriture : `$year = Psc_School_Year::active(); … Psc_School_Year::add_holiday($year->year_key, $date, $label);` après le seul test `psc_valid_date($date)`. Lecture : `$year_key = self::year_key_for_date($date); $holidays = self::holidays($year_key);`. Gabarit : `&lt;input type="date" name="jour_date" required>`.

**Correction proposée.** Refuser une date hors `date_start` / `date_end` de l'année (ou l'enregistrer sous la clé de l'année qui la couvre) et poser min / max sur le champ.

<a id="ann-22"></a>

### ANN-22 — Cache des fermetures manuelles jamais vidé après une écriture

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-calendar.php:57`, `includes/class-psc-school-calendar.php:67`, `includes/class-psc-school-calendar.php:708`, `includes/class-psc-school-calendar.php:733`

**Constat.** `flush_closed_cache()` promet qu'un même traitement ne lit jamais l'état périmé d'un jour qu'il vient de fermer ou de rouvrir, mais ne vide que `$closed_cache`. `$manual_cache`, rempli par `is_manually_closed()` et `preload_manual_closed()`, n'est vidé nulle part. `close_range()` le remplit avant d'écrire (calcul des familles concernées), puis ferme les jours : dans la suite de la même requête, `is_manually_closed()` répond encore « ouvert ». Aucun effet démontré dans les parcours actuels (rien ne recalcule après la fermeture), mais le défaut toucherait tout traitement ou script qui ferme puis relit, quand l'année a des plages de vacances.

**Preuve.** `public static function flush_closed_cache() { self::$closed_cache = array(); }`. Recherche de « manual_cache » dans includes/ : sept occurrences, toutes en lecture ou en remplissage. close_range() : `$affected = self::affected_families_range($date_debut, $date_fin);` (qui appelle school_days() et preload_manual_closed()) avant l'INSERT, puis `self::flush_closed_cache(); Psc_School_Year::flush_cache();`.

**Correction proposée.** Vider aussi `$manual_cache` dans `flush_closed_cache()`.

<a id="ann-23"></a>

### ANN-23 — Méthodes, données et enveloppes jamais utilisées dans le périmètre

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-school-calendar.php:150`, `includes/class-psc-school-year.php:325`, `includes/class-psc-school-years.php:457`, `includes/class-psc-school-year.php:227`, `includes/class-psc-admin-calendar-v2.php:106`, `templates/admin-annees.php:228`

**Constat.** Jamais appelées (recherche sur tout le dépôt, gabarits, JS, bin et tests compris) : `Psc_School_Calendar::label()` ; `Psc_School_Year::lock_hours()`, doublon de `psc_lock_hours()` qui est seule utilisée. Appelée seulement par un script de vérification : `Psc_School_Years::is_inscrit()` (bin/verify-school-year-model.php). Enveloppes sans valeur ajoutée : `Psc_School_Year::is_manually_closed()` (une ligne qui délègue, un seul appelant interne), `psc_is_school_vacation()` (délègue à `is_closed()` sous un nom trompeur, puisqu'elle répond vrai aussi pour une fermeture manuelle), `Psc_School_Year::get_by_id()` (un seul appelant interne). Données calculées et jamais lues : la variable `$week_start` de render_calendrier_tab() (absente du gabarit), l'attribut `data-label` et la clé 'label' des années candidates depuis la disparition du champ libellé.

**Preuve.** Recherches sans résultat hors définition : « School_Calendar::label( », « ::lock_hours( ». « School_Years::is_inscrit( » : deux occurrences, dans bin/verify-school-year-model.php. « week_start » dans templates/admin-calendar-v2.php : aucune occurrence. `public static function is_manually_closed($date) { return Psc_School_Calendar::is_manually_closed($date); }`.

**Correction proposée.** Supprimer `label()`, `Psc_School_Year::lock_hours()`, `$week_start`, `data-label` ; appeler directement `Psc_School_Calendar::is_manually_closed()` et `is_closed()` ; garder `is_inscrit()` seulement si le script de vérification en a besoin.

<a id="ann-24"></a>

### ANN-24 — Petits blocs recopiés : mois par défaut, classe proposée, regroupement des jours fermés, décalages des jours de service

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-inscriptions.php:241`, `includes/class-psc-frontend-inscriptions.php:255`, `includes/class-psc-admin-inscriptions.php:32`, `includes/class-psc-frontend.php:820`, `includes/class-psc-frontend-reinscription.php:115`, `includes/class-psc-school-calendar.php:506`, `includes/class-psc-admin-school-years.php:390`, `includes/helpers/school-calendar.php:32`, `includes/class-psc-school-calendar.php:696`

**Constat.** (1) « Mois courant s'il est dans l'année, sinon le premier » est écrit dans `ajax_month()`, `default_month()` (même classe), `page_inscriptions()` et class-psc-frontend.php:701. (2) La classe proposée à la réinscription est calculée par la même ligne dans le portail (affichage) et dans le traitement. (3) Le regroupement des jours fermés consécutifs existe dans `candidate_school_years()` et dans `group_closed_days()` ; le commentaire reconnaît la copie et cite une méthode `Psc_Admin::group_closed_days()` qui a changé de classe. (4) `psc_service_jour_offsets()` est dite « partagée par les menus de cantine et les commandes fournisseur », qui gardent chacun leur constante `JOUR_OFFSETS` identique. (5) Le libellé par défaut « Fermeture exceptionnelle » est écrit trois fois, traduisible une seule fois. (6) `affected_families_for_service()` lance deux fois la même résolution complète (enfants et carte des déclarations) pour ses deux groupes.

**Preuve.** `$today = current_time('Y-m'); return in_array($today, $months, true) ? $today : $months[0];` et `… : (string) reset($months);` ; `$classe_proposee = $classe_actuelle !== '' ? Psc_School_Years::classe_superieure($classe_actuelle) : null;` aux deux endroits ; « réimplémenté ici pour ne pas créer de dépendance entre les deux classes » ; `const JOUR_OFFSETS = array('lundi' => 0, 'mardi' => 1, 'jeudi' => 3, 'vendredi' => 4);` dans class-psc-menus.php:17 et class-psc-supplier-orders.php:17 ; `: 'Fermeture exceptionnelle';` (lignes 696 et 968) contre `__('Fermeture exceptionnelle', …)` (class-psc-admin-calendar-v2.php:262).

**Correction proposée.** Une méthode `Psc_School_Year::default_month($year_key)`, une méthode de classe proposée dans Psc_School_Years, une fonction de regroupement dans les aides de dates, les constantes JOUR_OFFSETS remplacées par l'aide, un libellé par défaut unique et traduisible, une seule résolution dans affected_families_for_service().

<a id="ann-25"></a>

### ANN-25 — « Aujourd'hui » calculé en UTC dans l'onglet Calendrier et le nom de l'export

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Recoupe** : COH-09.

**Emplacements** : `includes/class-psc-admin-calendar-v2.php:106`, `includes/class-psc-admin-calendar-v2.php:111`, `templates/admin-calendar-v2.php:24`, `templates/admin-calendar-v2.php:32`, `templates/admin-calendar-v2.php:36`, `includes/class-psc-admin-inscriptions.php:223`

**Constat.** La date du jour utilisée pour le mois ou la semaine affichés par défaut, les boutons « Aujourd'hui » et « Cette semaine » et le nom du fichier CSV vient de `gmdate()` sans argument, donc de l'heure UTC, alors que le reste du périmètre utilise `current_time('Y-m-d')`. Écart d'une à deux heures après minuit, visible seulement en fin de mois ou de semaine ; contraire à AGENTS.md §4.1 (affichage au fuseau Europe/Paris). Les autres `gmdate()` du périmètre, appliqués à une date déjà fixée, sont corrects.

**Preuve.** `$week_start = $week_param ?: gmdate('Y-m-d');`, `… : gmdate('Y-m');`, `add_query_arg(array('view' => 'month', 'month' => gmdate('Y-m')))`, `'inscriptions-periscolaire-' . $mois . '-' . gmdate('Ymd') . '.csv'`.

**Correction proposée.** Remplacer ces six appels par `current_time('Y-m-d')`, `current_time('Y-m')` et `current_time('Ymd')`.

<a id="ann-26"></a>

### ANN-26 — Libellés qui contredisent le comportement ou renvoient à un état ancien

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-annees.php:163`, `templates/admin-annees.php:28`, `templates/admin-annees.php:27`, `templates/admin-annees.php:92`, `templates/admin-inscriptions.php:13`, `templates/admin-settings.php:138`, `templates/admin-annees.php:353`

**Constat.** (1) La confirmation de fermeture de l'onglet Historique annonce que la fermeture « supprimera N inscription(s) » et l'avis parle d'« inscriptions [qui] existent déjà », alors que rien n'est supprimé (le planning est calculé) et que l'onglet Calendrier dit pour la même action « passeront à non déclaré ». (2) « Fermeture annulée. » est affiché en erreur, « Passage d'année annulé. » en succès. (3) Les aides citent « 48 h » en dur à côté d'un préavis réglable (bloc de l'année, écran Présences). (4) L'aide des Réglages renvoie à « Périscolaire > Années scolaires », devenu « Année scolaire › Historique ». (5) « Résultat du dernier chargement du calendrier officiel » coiffe une liste qui contient aussi les fermetures manuelles.

**Preuve.** `esc_html_e('supprimera', …)` … `esc_html_e('inscription(s)', …)` ; `'cancelled' => array('error', __('Fermeture annulée.', …))` contre `'promotion_cancelled' => array('success', …)` ; « une exception à moins de 48 h est refusée côté serveur » ; « La mairie n'est pas soumise au délai de 48 h. » ; `$groups = self::group_closed_days(Psc_School_Calendar::all());` (toutes sources, la colonne « Origine » affiche d'ailleurs « Manuel »).

**Correction proposée.** Aligner le vocabulaire de l'onglet Historique sur celui du Calendrier (« ne seront plus déclarées »), passer « Fermeture annulée » en information, remplacer « 48 h » par la valeur de `psc_lock_hours()`, corriger le chemin de menu et le titre de la liste.
