# Audit du 11/12/2026 — Cohérence fonctionnelle transverse

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Passe transverse en lecture seule sur la 5.46.0 (commit 1ed34b3) : aucune faille critique relevée, mais quatre incohérences de gravité haute, toutes dues à une même règle appliquée différemment selon la surface (sortie d'un enfant ignorée par la facturation, annulation d'absence d'un ajout exceptionnel, délai de modification à deux sources, deux définitions du « jour d'ouverture »). Ces constats sont établis par lecture croisée du code et grep, sans exécution (suite de tests, PHPStan et stack de test non lancés, conformément à la consigne) ; deux d'entre eux (enfant sorti, sections de menu) mériteraient d'être rejoués sur la stack de test avant correction. Sont sains : le cron (chaque hook planifié a son rappel, registre cohérent, déplanification par préfixe à la désactivation et à la désinstallation), la désinstallation (options, tables, transients, capacités), la table des capacités par action avec refus par défaut, les montants en centimes entiers jusqu'au fichier SEPA, les échéances en UTC et les seuils de purge en heure du site, le text domain unique (3152 appels), la désinscription des menus (même colonne lue et écrite sur les quatre surfaces) et les chemins de menu de `documentation/`. Les options psc_\* (66 options, 196 accès) n'ont rien révélé de neuf au-delà de PRA-17 et CM-02. Non couvert ou partiel : balayage i18n exhaustif des gabarits et du JavaScript, forfait journée comparé surface par surface, modèles d'e-mails inutilisés, journal des versions de readme.txt (seules les sections descriptives ont été confrontées au code), et l'écart de seuil d'août entre les deux dérivations de l'année de rentrée, signalé sans en avoir mesuré l'effet.

## Constats retenus (11)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [COH-01](#coh-01) | haute | incohérence | M | confirmé | Un enfant marqué « sorti » en cours d'année reste facturé d'après son rythme habituel, alors que commande, pointage et effectifs l'excluent |
| [COH-03](#coh-03) | haute | incohérence | M | confirmé | Délai de modification : deux écrans, deux sources — valeur fausse affichée, réglage sans effet et verrou désactivable par mégarde |
| [COH-02](#coh-02) | moyenne | incohérence | S | confirmé | Annulation d'absence : une prestation ajoutée par exception est retirée mais ni comptée ni notifiée, et la famille voit une erreur |
| [COH-04](#coh-04) | moyenne | incohérence | M | confirmé | Deux règles de « jour d'ouverture » : planning et facturation d'un côté, commande fournisseur, intervenants et menus de l'autre |
| [COH-05](#coh-05) | moyenne | incohérence | M | confirmé | « Cantine sans repas » daté dans le futur : le portail choisit ses colonnes d'après le statut du jour, le serveur d'après le statut à la date |
| [COH-06](#coh-06) | basse | incohérence | S | confirmé | Sections de menu partagées entre deux habilitations qui redirigent vers un écran réservé à une seule |
| [COH-07](#coh-07) | basse | incohérence | S | confirmé | readme.txt : sections descriptives contredites par le code (trimestre, manage_options, absence d'export SEPA, chemins de menu) |
| [COH-08](#coh-08) | basse | incohérence | S | non vérifié | Écran Réglages : aides citant des menus disparus, aide du code intervenants inexacte, phrases découpées et libellés non traduisibles |
| [COH-09](#coh-09) | basse | incohérence | S | non vérifié | « Aujourd'hui » calculé en UTC ou à l'heure du serveur au lieu de l'heure du site (AGENTS §4.1) |
| [COH-10](#coh-10) | basse | incohérence | S | non vérifié | Documentation des tâches planifiées incomplète au regard du code |
| [COH-11](#coh-11) | basse | redondance | S | non vérifié | Constantes, enveloppes et fonctions en double ou sans appelant |

<a id="coh-01"></a>

### COH-01 — Un enfant marqué « sorti » en cours d'année reste facturé d'après son rythme habituel, alors que commande, pointage et effectifs l'excluent

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : ANN-03.

**Emplacements** : `includes/class-psc-admin-familles.php:257`, `includes/class-psc-invoices.php:63`, `includes/class-psc-planning.php:152`, `includes/class-psc-planning.php:222`, `includes/class-psc-supplier-orders.php:93`, `includes/class-psc-sidscm.php:643`, `includes/class-psc-admin-calendar-v2.php:208`, `templates/admin-children.php:161`, `includes/class-psc-frontend.php:746`

**Constat.** « Marquer sorti » ne fait que changer le statut de l'inscription annuelle (mark_sorti + ligne d'audit) : le rythme habituel et les exceptions de l'enfant restent en base. La résolution du planning (load_patterns, declared_map) ne consulte jamais l'inscription (aucune référence à Psc_School_Years ni à child_school_years dans class-psc-planning.php), et la facturation mensuelle retient tous les enfants des familles actives qui ont une déclaration dans le mois. Les jours postérieurs à la sortie continuent donc d'être résolus comme déclarés et facturés. À l'inverse, la commande fournisseur, la liste et le pointage des intervenants et les effectifs du calendrier filtrent sur inscrit_sql() : aucun repas n'est commandé et l'enfant n'est pas attendu. La famille ne peut pas corriger : le portail ne lui montre plus le planning d'un enfant sorti, et la confirmation promet à la mairie qu'il « disparaîtra du planning ». Établi par lecture du code, non rejoué à l'exécution ; aucun test ni script verify ne couvre la facturation après sortie.

**Preuve.** class-psc-invoices.php:58-66 « Sélection par déclarations réelles du mois, pas par statut actuel » … `JOIN … parents p ON p.id = c.parent_id WHERE p.active = 1` ; class-psc-planning.php:160 `SELECT child_id, school_year, weekday, service_code FROM $t WHERE child_id IN (…)` ; class-psc-supplier-orders.php:93 `WHERE p.active = 1 AND " . Psc_School_Years::inscrit_sql('c.id', Psc_School_Years::id_for_date($semaine))` ; admin-children.php:161 « Il disparaîtra des listes actives et du planning »

**Correction proposée.** Borner la résolution à la date de sortie : dans declared_map() (ou à défaut dans generate_month() et les estimations), ignorer pour un enfant « sorti » de l'année les dates postérieures à sorti_le ; ou, à la sortie, retirer le rythme et les exceptions futures de l'enfant en conservant le passé. Ajouter un cas au script verify de facturation (enfant sorti le 10, facture du mois limitée aux jours antérieurs). Touche la règle de facturation : à valider avec la mairie avant implémentation.

**Contre-vérification (confirmé).** Confirmé à la lecture : handle_mark_child_sorti() (includes/class-psc-admin-familles.php:257-264) n'appelle que Psc_School_Years::mark_sorti(), qui ne touche qu'à child_school_years (includes/class-psc-school-years.php:477-495) ; class-psc-planning.php ne contient aucune référence à l'inscription (grep vide), et generate_month() retient tous les enfants des familles actives (includes/class-psc-invoices.php:62-66) puis generate_one() tous les enfants du foyer (:163-180), alors que la commande (class-psc-supplier-orders.php:93), les intervenants (class-psc-sidscm.php:644) et les effectifs (class-psc-admin-calendar-v2.php:208) filtrent sur inscrit_sql(). Le commentaire de invoices.php:58-61 (« un enfant sorti depuis reste facturé sur son mois passé ») et l'audit P1-16 ne visent que les mois antérieurs à la sortie : aucune décision de docs/feuille-de-route.md §6 n'assume la facturation des jours postérieurs, et le point n'y est pas listé ouvert. L'effet est borné à l'année scolaire de la sortie (le rythme est indexé par year_key) et aux factures non encore envoyées, mais il est silencieux, surtout si le foyer garde d'autres enfants. Correction : seule la première option (borner la résolution à sorti_le) tient ; « retirer le rythme en conservant le passé » est impossible tel quel, le rythme n'étant pas daté (il faudrait matérialiser les jours passés en exceptions). À valider par la mairie, comme indiqué.

<a id="coh-03"></a>

### COH-03 — Délai de modification : deux écrans, deux sources — valeur fausse affichée, réglage sans effet et verrou désactivable par mégarde

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-04.

**Emplacements** : `includes/class-psc-school-years.php:173`, `templates/admin-annees.php:91`, `includes/class-psc-admin-school-years.php:167`, `includes/class-psc-school-year.php:380`, `includes/helpers/lock.php:49`, `includes/helpers/lock.php:89`, `templates/admin-settings.php:137`, `includes/class-psc-admin-config.php:155`, `includes/class-psc-school-year.php:325`, `readme.txt:270`

**Constat.** Le délai est porté par l'année (school_years.lock_hours, nullable) avec repli sur l'option psc_lock_hours. (1) Une année créée par Psc_School_Years::create() a lock_hours NULL ; l'écran Année scolaire affiche alors `(int) NULL` = 0 au lieu du délai effectif (48 h), et tout enregistrement de ce formulaire — par exemple pour saisir des plages de vacances — écrit 0, ce qui désactive le verrou des familles (psc_is_locked() renvoie false quand le délai vaut 0). (2) À l'inverse, Réglages › Délai de modification affiche la valeur de l'année mais écrit l'option, qui n'est lue que si la valeur de l'année est NULL : dès que l'année porte une valeur, la mairie voit « Réglages enregistrés » et le champ réaffiche l'ancienne valeur, sans effet. L'aide du champ et readme.txt renvoient à des écrans qui ne correspondent pas (« Périscolaire > Années scolaires », « réglable dans Périscolaire > Réglages »). Psc_School_Year::lock_hours() double psc_lock_hours() sans aucun appelant.

**Preuve.** admin-annees.php:91 `value="&lt;?php echo esc_attr((int) $planning_year->lock_hours); ?>"` ; class-psc-admin-school-years.php:167 `$lock = psc_post_int('lock_hours', psc_lock_hours());` ; class-psc-school-year.php:380 `max(0, min(720, (int) $lock_hours))` ; helpers/lock.php:89 `if (psc_lock_hours() === 0) return false;` ; class-psc-admin-config.php:155 `update_option('psc_lock_hours', …)`

**Correction proposée.** Une seule source : afficher dans admin-annees.php le délai effectif (psc_lock_hours() de l'année) et non la colonne brute ; faire écrire à l'écran Réglages la valeur de l'année active (ou retirer ce champ des Réglages et y laisser un lien vers Année scolaire) ; renseigner lock_hours à la création d'une année. Supprimer Psc_School_Year::lock_hours(). Corriger l'aide et readme.txt.

**Contre-vérification (confirmé).** Les trois volets sont vérifiés. (1) Psc_School_Years::create() n'écrit pas lock_hours (includes/class-psc-school-years.php:179-186, colonne « SMALLINT UNSIGNED NULL » dans includes/migrations/schema.php:75) et c'est le chemin de création par l'écran (includes/class-psc-admin-school-years.php:50) ; templates/admin-annees.php:91 affiche alors (int) NULL = 0, le champ est toujours posté, donc le repli de psc_post_int() (:167) ne joue pas et save() écrit 0 (includes/class-psc-school-year.php:380-390), ce qui désactive le verrou (includes/helpers/lock.php:89). (2) Réglages affiche psc_lock_hours() (templates/admin-settings.php:137) mais écrit l'option (includes/class-psc-admin-config.php:154-155), lue seulement si la valeur de l'année est NULL (lock.php:49-54). (3) Psc_School_Year::lock_hours() (class-psc-school-year.php:325) n'a aucun appelant dans le dépôt (grep « ::lock_hours » vide) ; l'aide renvoie à « Périscolaire > Années scolaires », écran fusionné dans « Année scolaire ». Rien dans la feuille de route ni dans AGENTS.md n'en fait un choix assumé. La correction proposée est cohérente ; le renseignement de lock_hours à la création ne dispense pas de corriger l'affichage pour les années déjà créées à NULL.

<a id="coh-02"></a>

### COH-02 — Annulation d'absence : une prestation ajoutée par exception est retirée mais ni comptée ni notifiée, et la famille voit une erreur

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : RES-03.

**Emplacements** : `includes/class-psc-frontend-inscriptions.php:619`, `includes/class-psc-frontend-inscriptions.php:605`, `includes/class-psc-planning.php:741`, `includes/helpers/planning.php:170`, `includes/class-psc-frontend.php:501`, `templates/frontend-portal.php:121`, `documentation/gestion-quotidienne/annulations-absences.md:1`

**Constat.** handle_cancel_absence() ne retient comme annulée qu'une écriture de statut 'added'. Or, pour un jour déclaré par ajout exceptionnel (hors rythme habituel — c'est le seul mode d'écriture du Planning 1), le retrait ramène l'état au rythme : l'invariant « jamais d'exception égale au rythme » supprime la ligne et renvoie 'removed'. La prestation est bien retirée en base, mais elle n'entre pas dans $cancelled_by_date : si toutes les prestations cochées sont de ce type, la famille est redirigée vers « Impossible d'annuler ces prestations », la mairie ne reçoit pas la notification promise par la documentation et aucune ligne d'audit n'est écrite ; si elles sont mêlées, la notification est incomplète. La popin propose pourtant ces jours (absence_candidates() s'appuie sur declared_map). Accessoirement, ce chemin n'applique que owned_child() alors que l'écriture AJAX exige en plus l'inscription ouverte, l'assurance valide et la borne de l'année, malgré le docblock « Même ordre de vérification que l'écriture unitaire ». Aucun test ne couvre psc_cancel_absence.

**Preuve.** class-psc-frontend-inscriptions.php:619-625 `$r = Psc_Planning::toggle_exception($child_id, $date, $service, false); if ($r['status'] === 'added') { $cancelled_by_date[$date][] = $service; }` … `if (!$cancelled_by_date) self::parent_form_redirect('absence_invalid');` ; class-psc-planning.php:741-746 `if ($decision === 'delete') { … $status = 'removed'; }` ; helpers/planning.php:170 `return ((bool) $target === $base) ? 'delete' : 'upsert';`

**Correction proposée.** Accepter les deux statuts d'écriture réussie : `in_array($r['status'], array('added', 'removed'), true)`. Faire passer ce chemin par la même garde que l'écriture unitaire (ajax_owned_child ou équivalent). Ajouter un test Playwright : annulation d'un jour ajouté par exception, notification mairie attendue.

**Contre-vérification (confirmé).** Le défaut existe : handle_cancel_absence() ne compte que le statut 'added' (includes/class-psc-frontend-inscriptions.php:619-622), alors que le retrait d'un jour posé par exception d'ajout renvoie 'removed' (psc_exception_write_decision, includes/helpers/planning.php:170 ; includes/class-psc-planning.php:741-746) ; l'écriture unitaire accepte d'ailleurs les deux statuts (class-psc-frontend-inscriptions.php:308). La famille est alors redirigée vers 'absence_invalid' (:625, message templates/frontend-portal.php:121), sans notification mairie ni ligne d'audit, alors que absence_candidates() propose ces jours (includes/class-psc-frontend.php:530-537) ; aucun test ne référence psc_cancel_absence (grep sur tests/ et bin/). Je ramène la gravité à moyenne : la prestation est bien retirée, donc ni facturée ni commandée (tout se résout par declared_map) ; restent un message d'erreur trompeur et une notification manquante. Le point annexe est exact (owned_child() seul, includes/class-psc-frontend-base.php:71-80, contre ajax_owned_child() :107-121), mais ajax_owned_child() répond en JSON et ne convient pas à ce flux admin-post ; exiger une assurance valide pour signaler une absence est en outre un choix à arbitrer, pas une évidence.

<a id="coh-04"></a>

### COH-04 — Deux règles de « jour d'ouverture » : planning et facturation d'un côté, commande fournisseur, intervenants et menus de l'autre

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-06.

**Emplacements** : `includes/helpers/school-calendar.php:19`, `includes/class-psc-school-year.php:232`, `includes/class-psc-school-year.php:165`, `includes/class-psc-school-year.php:211`, `includes/class-psc-supplier-orders.php:80`, `includes/class-psc-sidscm.php:419`, `includes/class-psc-menus.php:343`, `includes/class-psc-admin.php:832`, `includes/class-psc-planning.php:103`, `includes/class-psc-admin-school-years.php:213`

**Constat.** psc_is_school_day() (utilisée par psc_open_days() et psc_next_open_week()) s'appuie sur le calendrier importé et sur les jours fériés calculés en dur. Psc_School_Year::day_status() s'appuie sur les plages de vacances saisies pour l'année (le calendrier importé n'est plus qu'un repli), sur la table psc_holidays éditable par la mairie (fériés calculés seulement si la table est vide) et sur les fermetures manuelles. La première règle pilote la commande fournisseur, l'écran des intervenants, les menus, l'affiche et le tableau de bord ; la seconde pilote le planning des familles, la facturation, le calendrier admin et les absences. Quand la mairie retire un férié (« le jour redevient scolaire ») ou ajoute un pont, les deux groupes divergent : jour déclarable et facturé mais sans ligne dans la commande fournisseur et refusé au pointage, ou l'inverse. Avec des plages de vacances saisies, une réouverture manuelle d'un jour importé n'est pas vue par le planning, ce qui s'écarte de la règle métier 7 d'AGENTS.md (corrections manuelles prioritaires).

**Preuve.** helpers/school-calendar.php:19-24 `if (psc_is_weekend($date_str) || psc_is_wednesday($date_str)) return false;` puis `Psc_School_Calendar::is_closed()` et `psc_is_holiday()` ; class-psc-school-year.php:232-256 `day_status()` (plages `vacation_ranges`, table `psc_holidays`, fermetures) ; class-psc-supplier-orders.php:80 et class-psc-sidscm.php:419 appellent `psc_open_days()`

**Correction proposée.** Faire reposer psc_is_school_day() sur Psc_School_Year::is_school_day() (une seule définition), puis vérifier commande fournisseur, pointage et menus sur un férié retiré et sur un pont ajouté. Ajouter un script verify qui compare les deux règles sur une année complète.

**Contre-vérification (confirmé).** Les deux définitions coexistent bien : psc_is_school_day() lit school_calendar (toutes sources) et les fériés calculés (includes/helpers/school-calendar.php:19-24, includes/helpers/dates.php:104-107), tandis que day_status() lit les plages saisies, la table psc_holidays et les fermetures manuelles (includes/class-psc-school-year.php:165-256). La première pilote la commande (class-psc-supplier-orders.php:80), le pointage (class-psc-sidscm.php:419, 591), les menus (class-psc-menus.php:343) et le tableau de bord (class-psc-admin.php:832) ; la seconde le planning et la facturation (class-psc-planning.php:103, class-psc-invoices.php:55). Je ramène la gravité à moyenne : par défaut les deux règles concordent (fériés pré-remplis par seed_holidays, pas de plages), et un pont ajouté ne produit qu'une ligne à zéro dans la commande ; le cas nocif (férié retiré, ou plages plus étroites que l'import : jour déclarable et facturé sans repas commandé ni pointage possible) suppose une action rare, même si l'écran y invite (templates/admin-annees.php:116). L'argument sur la règle métier 7 est discutable, les plages saisies étant elles-mêmes une correction manuelle. Non listé dans la feuille de route ; la correction (une seule définition, plus un script de comparaison) est la bonne.

<a id="coh-05"></a>

### COH-05 — « Cantine sans repas » daté dans le futur : le portail choisit ses colonnes d'après le statut du jour, le serveur d'après le statut à la date

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-08.

**Emplacements** : `templates/admin-children.php:121`, `includes/class-psc-frontend-base.php:60`, `templates/portal-planning-2.php:75`, `templates/portal-planning-2.php:204`, `assets/js/planning-2.js:90`, `includes/class-psc-planning.php:1303`, `includes/class-psc-planning.php:387`

**Constat.** La mairie peut poser le statut « à partir du » d'une date future. Le portail annote l'enfant avec le statut d'aujourd'hui (Psc_Sans_Repas::annotate) et en déduit l'ordre et la visibilité des colonnes pour tout le planning, alors que le serveur restreint les prestations d'après le statut à chaque date. Pour les jours postérieurs au début du statut, la case Cantine est fermée par le serveur et la colonne « sans repas » reste masquée par le gabarit : le midi n'est plus déclarable depuis l'écran, et un midi déjà déclaré, facturé au tarif sans repas, n'est pas montré comme tel. Situation symétrique lors d'une levée programmée.

**Preuve.** portal-planning-2.php:75-78 `$psc_column_order = $psc_active_sans_repas ? array('GM','MSR','GS','FORF','CANT') : …` ; class-psc-planning.php:1303-1308 `service_restricted_for_child($child_id, $service_code, $date)`

**Correction proposée.** Transmettre au gabarit et au JavaScript les périodes « sans repas » (Psc_Sans_Repas::periods) et décider cellule par cellule, comme le fait déjà month_state() ; afficher les deux colonnes de midi quand le mois chevauche un changement de statut.

**Contre-vérification (confirmé).** Confirmé : le statut accepte une date future (Psc_Sans_Repas::set, includes/class-psc-sans-repas.php:62-67 ; l'écran l'annonce même, templates/admin-children.php:106-107 ; tests/tarifs-dates.spec.ts:105 le pose). Le portail annote l'enfant au statut du jour (annotate(), class-psc-sans-repas.php:96-104, via includes/class-psc-frontend-base.php:60) et en tire l'ordre et le masquage des colonnes pour tout le mois (templates/portal-planning-2.php:74-78, 259, 278 ; assets/js/planning-2.js:88-97), alors que month_state() et declared_map() ferment la prestation date par date (includes/class-psc-planning.php:387, 265, 1303-1308). Après la date d'effet, la case Cantine est donc désactivée et la colonne « sans repas » masquée ; le cas symétrique vaut pour une levée programmée. La facturation reste juste (conversion à la résolution) : le défaut est d'affichage et de saisie, limité à quelques enfants et à la fenêtre qui précède la date d'effet, ce qui justifie « moyenne ». Aucune décision du §6 de la feuille de route ne couvre ce comportement.

<a id="coh-06"></a>

### COH-06 — Sections de menu partagées entre deux habilitations qui redirigent vers un écran réservé à une seule

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin.php:184`, `includes/class-psc-admin.php:219`, `includes/class-psc-admin.php:21`, `includes/class-psc-admin.php:308`, `includes/class-psc-admin.php:185`, `includes/class-psc-admin.php:223`

**Constat.** Les intitulés de section « Communication » et « Administration » sont accessibles à deux habilitations (messages ou configuration ; configuration ou journal d'audit), mais SECTION_TARGETS les redirige vers un écran unique qui n'en accepte qu'une (psc_conversations exige psc_manage_messages, psc_school_calendar_v2 exige psc_manage_config). Un agent qui n'a que la seconde habilitation (par exemple « Journal d'audit » seul) clique sur la section, ou sur « Périscolaire » si c'est sa première entrée accessible, et tombe sur un refus d'accès alors que son écran existe plus bas. Raisonnement établi sur le code du menu, non rejoué avec un compte restreint.

**Preuve.** class-psc-admin.php:184 `section_cap(array('psc_manage_messages', 'psc_manage_config'))` ; :219 `array('psc_manage_config', 'psc_view_audit')` ; :21-27 `SECTION_TARGETS` (cible unique par section)

**Correction proposée.** Dans redirect_section_slugs(), choisir la première page de la section que l'utilisateur courant peut ouvrir (current_user_can sur la capacité de chaque sous-page) au lieu d'une cible fixe. Ajouter un test de droits avec un compte n'ayant que psc_view_audit.

**Contre-vérification (confirmé).** Le raisonnement tient à la lecture : les intitulés « Communication » et « Administration » sont ouverts par section_cap() dès qu'une des deux habilitations est détenue (includes/class-psc-admin.php:184, 219, 334-339), mais redirect_section_slugs() envoie vers une cible fixe (:21-27, :308-315) qui exige psc_manage_messages (:185) ou psc_manage_config (:223). Le tableau de bord exigeant la capacité globale (:171), WordPress fait pointer « Périscolaire » vers la première entrée accessible, soit l'intitulé de section : un compte « configuration seule » aboutit à psc_conversations et un compte « journal d'audit seul » à psc_school_calendar_v2, donc à un refus. tests/capabilities.spec.ts ne couvre que la facturation seule (ligne 89), section à habilitation unique. Je ramène la gravité à basse : le refus est du bon côté (aucune fuite), l'écran autorisé reste accessible par son entrée de sous-menu, et le cas suppose un compte restreint sur une installation à une seule secrétaire. Non rejoué à l'exécution, comme le constat d'origine ; la correction doit s'appliquer aussi au callback section_redirect() (:341-346), qui porte la même cible fixe.

<a id="coh-07"></a>

### COH-07 — readme.txt : sections descriptives contredites par le code (trimestre, manage_options, absence d'export SEPA, chemins de menu)

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `readme.txt:71`, `readme.txt:75`, `readme.txt:80`, `readme.txt:90`, `readme.txt:107`, `readme.txt:240`, `readme.txt:270`, `readme.txt:309`

**Constat.** Les sections « Notes importantes », « Points ouverts » et « Sécurité » décrivent encore la version 1.x : un « trimestre actif » (le code ne connaît plus que l'année scolaire), un backoffice réservé à manage_options (alors que la section « Accès pour un agent non-administrateur » du même fichier, ligne 202, et le code décrivent sept habilitations dédiées), une facturation « via l'export CSV » et « aucun export bancaire SEPA (fichier pain.008) » alors que le plugin produit des factures PDF et une remise pain.008.001.02. Les chemins « Périscolaire > Familles », « > Enfants », « > Demandes » et « > Réglages » ne correspondent plus au menu par domaine (v5.38.1).

**Preuve.** readme.txt:90 « Aucun export bancaire SEPA (fichier pain.008) » contre includes/class-psc-sepa-export.php:6 `const NS = 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.02';` ; readme.txt:75 « nécessite la capacité WordPress "manage_options" » contre includes/helpers/core.php:35 « dédiée (pas manage_options) » ; readme.txt:71 « Un seul trimestre peut être "actif" » contre includes/class-psc-school-year.php:7 « plus aucune notion de trimestre »

**Correction proposée.** Réécrire ou supprimer les sections historiques (lignes 69 à 126 et 234 à 348) : garder la description, l'installation, l'accès des agents et le journal des versions, et renvoyer à `documentation/` pour le reste.

**Contre-vérification (confirmé).** Les citations existent telles quelles et sont contredites par le code. readme.txt:71 et :107 parlent d'un « trimestre actif » alors que includes/class-psc-school-year.php:7 indique « plus aucune notion de trimestre » (documentation/glossaire.md:33 dit la notion retirée). readme.txt:74-78 exige manage_options, alors que includes/helpers/core.php:34-43 définit psc_manage_periscolaire, que le menu est enregistré avec des capacités par domaine (includes/class-psc-admin.php:175-235) et que readme.txt:202-222 dit l'inverse dans le même fichier. readme.txt:90 nie l'export pain.008, pourtant produit par includes/class-psc-admin-invoices.php:157 et annoncé dans le changelog du même fichier (readme.txt:761). Les chemins des lignes 240, 270 et 309 ne suivent plus le menu par domaine (Familles > Fiches familles / Enfants / Demandes d'inscription, Administration > Réglages : class-psc-admin.php:198-202 et :229). Rien dans docs/feuille-de-route.md ni AGENTS.md n'en fait un choix assumé ; P3-02 (feuille-de-route.md:79) ne porte que sur la documentation de déploiement et l'écran des intervenants. Gravité ramenée à basse : défaut purement documentaire, sans effet à l'exécution, même si le fichier est livré dans l'archive (.github/workflows/release.yml:70) et que la ligne 76 peut pousser à créer un compte Administrateur inutile. Correction proposée trop large et incomplète : supprimer les lignes 69-126 et 234-348 ferait disparaître des passages encore exacts (cloisonnement, nonces, session de 12 h conforme à includes/helpers/session.php:12, délai de 48 h réglable dans templates/admin-settings.php:136, bouton « Valider et recevoir mon planning » dans templates/portal-planning-1.php:213), et elle oublie les mêmes chemins périmés dans la Description (readme.txt:21-22) ; une réécriture ciblée des passages faux est préférable.

<a id="coh-08"></a>

### COH-08 — Écran Réglages : aides citant des menus disparus, aide du code intervenants inexacte, phrases découpées et libellés non traduisibles

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-settings.php:138`, `templates/admin-settings.php:237`, `templates/admin-settings.php:282`, `templates/admin-settings.php:577`, `includes/class-psc-sidscm.php:321`, `templates/admin-menus.php:46`, `includes/class-psc-admin.php:458`, `includes/class-psc-admin.php:203`, `includes/class-psc-envois.php:68`, `includes/class-psc-admin-familles.php:625`

**Constat.** Plusieurs aides renvoient à « Périscolaire > Années scolaires », « Périscolaire > Demandes » ou « Périscolaire > Calendrier scolaire », alors que les entrées réelles sont « Année scolaire » et « Demandes d'inscription » sous des sections par domaine. L'aide du code d'accès partagé des intervenants affirme que le laisser vide « désactive complètement l'accès », alors que ce code n'est plus accepté dès qu'une identité individuelle existe et que les codes individuels restent valides. Des phrases sont coupées en plusieurs chaînes traduisibles autour d'un `>` ou d'un `&lt;code>` (intraduisibles proprement). Quelques libellés affichés échappent à la traduction.

**Preuve.** admin-settings.php:138 « (Périscolaire > Années scolaires) » ; class-psc-sidscm.php:321 `if (!$rows && self::code_valid($code))` ; class-psc-admin.php:203 `add_submenu_page('psc_dashboard', 'Assurances scolaires', 'Assurances scolaires', …)` ; class-psc-envois.php:68 `'display' => 'Toutes les 15 minutes'` ; class-psc-admin-familles.php:625 `wp_die('Ce justificatif a été remplacé. Rechargez la page de revue.', …)`

**Correction proposée.** Aligner les chemins sur le menu réel (idéalement par un lien admin_url vers l'écran), corriger l'aide du code partagé, regrouper chaque phrase en une seule chaîne avec sprintf et marqueurs, et passer les trois libellés par __().

<a id="coh-09"></a>

### COH-09 — « Aujourd'hui » calculé en UTC ou à l'heure du serveur au lieu de l'heure du site (AGENTS §4.1)

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin.php:832`, `includes/class-psc-admin-cantine.php:168`, `includes/class-psc-admin-cantine.php:321`, `includes/class-psc-admin-calendar-v2.php:106`, `templates/admin-calendar-v2.php:24`, `includes/helpers/request.php:113`, `templates/email/layout.php:51`, `includes/class-psc-audit.php:391`, `templates/admin-audit.php:211`

**Constat.** Le plugin dispose de psc_today() et de current_time('Y-m-d'), mais plusieurs écrans admin calculent le jour ou le mois courant avec gmdate() ou date() : entre minuit et 1 h ou 2 h (heure de Paris), le tableau de bord, la cantine et le calendrier affichent encore la veille ou le mois précédent. Dans le journal d'audit, les filtres « du / au » sont comparés à l'horodatage UTC alors que la colonne est affichée en heure locale : une ligne affichée à 00 h 30 le jour J n'est pas retrouvée avec « du = J ».

**Preuve.** class-psc-admin.php:832 `psc_next_open_week(gmdate('Y-m-d', strtotime('+7 days')))` ; templates/admin-calendar-v2.php:24 `gmdate('Y-m')` ; helpers/request.php:113 `date('Y')` ; admin-audit.php:211 `get_date_from_gmt(…)`

**Correction proposée.** Remplacer ces appels par psc_today() / current_time() ; convertir les bornes du filtre d'audit en UTC (get_gmt_from_date) avant la comparaison.

<a id="coh-10"></a>

### COH-10 — Documentation des tâches planifiées incomplète au regard du code

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : P3-02 (documentation de l'écran des intervenants) : la feuille de route est en retard sur le dépôt

**Emplacements** : `documentation/installation/taches-planifiees.md:20`, `includes/class-psc-requests.php:47`, `includes/class-psc-login-tokens.php:33`, `includes/class-psc-retention.php:105`, `includes/class-psc-envois.php:127`

**Constat.** La page décrit psc_cleanup_requests comme la purge des demandes non confirmées (7 jours) ou traitées (90 jours), alors que la tâche purge aussi les demandes en attente depuis 180 jours et les jetons de connexion expirés. psc_purge_departed_children est décrite comme l'anonymisation des enfants sortis, alors que la même tâche purge les foyers sans enfant, les attestations et, si l'option est cochée, les factures. Les événements ponctuels listés omettent psc_envois_lot. Par ailleurs, la feuille de route (P3-02) indique qu'aucune page ne documente l'écran des intervenants alors que documentation/gestion-quotidienne/ecran-intervenants.md existe.

**Preuve.** taches-planifiees.md:20 « anonymise les enfants sortis depuis plus de 400 jours (RGPD) » ; class-psc-requests.php:47 `PENDING_RETENTION_DAYS = 180`

**Correction proposée.** Compléter les trois lignes du tableau et la liste des événements ponctuels ; mettre à jour P3-02 dans docs/feuille-de-route.md.

<a id="coh-11"></a>

### COH-11 — Constantes, enveloppes et fonctions en double ou sans appelant

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-supplier-orders.php:14`, `includes/class-psc-supplier-orders.php:17`, `includes/class-psc-menus.php:17`, `includes/class-psc-menus.php:341`, `includes/helpers/school-calendar.php:32`, `includes/helpers/request.php:59`, `includes/class-psc-school-year.php:325`, `includes/class-psc-school-years.php:118`, `includes/class-psc-school-year.php:107`, `includes/helpers/school-calendar.php:76`

**Constat.** Psc_Supplier_Orders::JOURS n'a aucun usage et JOUR_OFFSETS n'est lu que par un script de seed ; Psc_Menus::JOUR_OFFSETS double psc_service_jour_offsets() ; Psc_Menus::open_days() et next_open_week() sont de simples renvois vers les fonctions globales. psc_valid_mysql_datetime() et Psc_School_Year::lock_hours() n'ont aucun appelant (grep sur includes, templates, bin, tests). L'année de rentrée d'une date est dérivée à trois endroits avec deux seuils : mois &lt; 8 dans key_for_start() et year_key_for_date(), mois >= 9 dans psc_rentree_year() ; pour une date d'août, les deux règles désignent des années différentes (effet non mesuré).

**Preuve.** class-psc-supplier-orders.php:14 `const JOURS` ; class-psc-menus.php:341-349 renvois vers `psc_open_days()` / `psc_next_open_week()` ; helpers/school-calendar.php:76-82 `$month >= 9` contre class-psc-school-year.php:107-113 (mois &lt; 8)

**Correction proposée.** Supprimer les constantes et fonctions sans appelant, faire pointer le seed vers psc_service_jour_offsets(), et ramener la dérivation de l'année de rentrée à une seule fonction après avoir tranché le cas du mois d'août.
