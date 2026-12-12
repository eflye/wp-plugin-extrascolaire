# Audit du 11/12/2026 — Redondances transverses

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Le socle transverse est globalement sain : la table des capacités (psc_capability_map) et les appels à guard() concordent dans les deux sens, les codes de notice envoyés par les redirections existent tous dans les cartes des gabarits, les codes de service sont centralisés dans helpers/services.php, la règle d'âge de l'enfant passe par le même validateur dans les cinq formulaires, et uninstall.php découvre tables, options et crons par préfixe. Le défaut le plus lourd est structurel : deux définitions concurrentes du « jour d'école » (helpers psc_is_school_day/psc_open_days d'un côté, Psc_School_Year::is_school_day de l'autre) alimentent des domaines différents (planning et facturation contre menus, commande fournisseur, pointage intervenants), et le préavis de modification se règle sur deux écrans dont l'un n'est plus lu. Viennent ensuite des incohérences de validation entre formulaires d'un même objet (téléphone, classe, index des enfants de la demande publique) et un écran des échanges qui affiche « Action effectuée. » sur un code d'erreur. L'inventaire de 1 423 fonctions, méthodes et constantes fait ressortir peu de code réellement mort (sept éléments) et une douzaine de méthodes qui ne vivent que par bin/ ou tests/ ; les redondances sont surtout des copies manuelles d'utilitaires existants (garde, redirection, lecture de superglobales, libellés de jours, utilitaires JS). Non couvert en profondeur : la pagination, le détail des exports ODS, et la lecture intégrale de class-psc-invoices.php, class-psc-mailer.php, class-psc-privacy.php, class-psc-installer.php, class-psc-audit.php, des modules xlsx/propositions/notes de menus et de la plupart des gabarits (examinés par recherche ciblée seulement) ; rien n'a été exécuté (audit en lecture seule), les scénarios sont donc déduits du code.

## Constats retenus (17)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [RED-02](#red-02) | haute | incohérence | M | confirmé | Préavis de modification : deux écrans de réglage, celui de Réglages n'est plus lu dès que l'année porte une valeur ; une année créée sans valeur s'affiche à 0 |
| [RED-01](#red-01) | moyenne | incohérence | M | confirmé | Deux définitions concurrentes du « jour d'école » selon le domaine (planning/facturation contre menus, commande fournisseur, pointage) |
| [RED-03](#red-03) | moyenne | incohérence | S | confirmé | Échanges (backoffice) : un code d'erreur est affiché comme un succès « Action effectuée. » |
| [RED-04](#red-04) | basse | incohérence | S | confirmé | Téléphone : le motif HTML refuse le format que son propre message d'aide annonce, et diverge du validateur serveur |
| [RED-05](#red-05) | basse | incohérence | S | confirmé | Demande publique : l'index des lignes d'enfant du JS n'est jamais réutilisé, le serveur ne lit que les index 0 à 4 |
| [RED-06](#red-06) | basse | incohérence | S | confirmé | La classe d'un enfant est contrôlée contre la liste dans deux formulaires et acceptée en texte libre dans deux autres |
| [RED-07](#red-07) | basse | code mort | S | non vérifié | Fonctions, méthodes et constantes sans aucun appelant dans le dépôt |
| [RED-08](#red-08) | basse | code mort | M | non vérifié | Code livré appelé uniquement depuis bin/ ou tests/ (à signaler à part) |
| [RED-09](#red-09) | basse | redondance | M | non vérifié | Contrôle nonce + capacité : la garde centrale est doublée par une quinzaine de copies manuelles |
| [RED-10](#red-10) | basse | redondance | M | non vérifié | Listes de jours, de mois et libellés de semaine recopiés dans une dizaine d'endroits |
| [RED-11](#red-11) | basse | redondance | M | non vérifié | JavaScript : utilitaires dupliqués entre scripts et listes métier recopiées côté navigateur |
| [RED-12](#red-12) | basse | redondance | M | non vérifié | Redirection avec message et lecture des superglobales réécrites à la main malgré les utilitaires existants |
| [RED-13](#red-13) | basse | redondance | M | non vérifié | Envoi de fichiers et exports CSV : quatre + quatre implémentations aux en-têtes divergents |
| [RED-14](#red-14) | basse | redondance | S | non vérifié | Validation du mois « AAAA-MM » recopiée une vingtaine de fois, avec deux variantes |
| [RED-15](#red-15) | basse | redondance | S | non vérifié | Montants : deux idiomes de formatage sans utilitaire commun |
| [RED-16](#red-16) | basse | incohérence | S | non vérifié | Écarts mineurs de valeur par défaut et de fuseau entre domaines |
| [RED-17](#red-17) | basse | redondance | S | non vérifié | Enveloppes sans valeur ajoutée et dérivations réécrites |

<a id="red-02"></a>

### RED-02 — Préavis de modification : deux écrans de réglage, celui de Réglages n'est plus lu dès que l'année porte une valeur ; une année créée sans valeur s'affiche à 0

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-04.

**Emplacements** : `includes/helpers/lock.php:45`, `includes/class-psc-admin-config.php:154`, `templates/admin-settings.php:136`, `templates/admin-annees.php:91`, `includes/class-psc-admin-school-years.php:167`, `includes/class-psc-school-year.php:380`, `includes/class-psc-school-years.php:176`, `includes/migrations/schema.php:75`, `includes/class-psc-school-year.php:325`

**Constat.** psc_lock_hours() lit d'abord la colonne lock_hours de l'année scolaire active et ne retombe sur l'option psc_lock_hours que si la colonne est NULL. Or l'écran Réglages affiche psc_lock_hours() (donc la valeur de l'année) mais enregistre l'option : dès qu'une année porte une valeur — toujours le cas après Psc_School_Year::save() ou ensure_default(), qui écrivent un entier — la secrétaire modifie « Préavis minimum », obtient « enregistré », et le champ réaffiche l'ancienne valeur, sans effet sur les familles. À l'inverse, une année créée par « Ajouter une année » (Psc_School_Years::create()) n'écrit pas lock_hours (colonne NULL) : le délai effectif est alors l'option (48 h), mais le formulaire de l'année affiche « (int) NULL », soit 0 ; enregistrer ce formulaire pour corriger des dates ou des plages de vacances écrit 0 et supprime tout verrouillage. Une troisième lecture, Psc_School_Year::lock_hours(), n'a aucun appelant.

**Preuve.** includes/helpers/lock.php:49-54 : « if ($year && $year->lock_hours !== null) { $h = (int) $year->lock_hours; } if ($h === null) { $h = (int) get_option('psc_lock_hours', 48); } » — includes/class-psc-admin-config.php:154-155 : « $hours = psc_post_int('lock_hours', 48); update_option('psc_lock_hours', max(0, min(720, $hours))); » — templates/admin-settings.php:137 : « value="&lt;?php echo esc_attr(psc_lock_hours()); ?>" » — templates/admin-annees.php:91 : « value="&lt;?php echo esc_attr((int) $planning_year->lock_hours); ?>" » — includes/migrations/schema.php:75 : « lock_hours SMALLINT UNSIGNED NULL, » ; l'insertion de Psc_School_Years::create() (school-years.php:176-183) ne liste pas lock_hours.

**Correction proposée.** Choisir une seule source : soit le réglage général est la valeur par défaut et l'année ne porte qu'une dérogation facultative (champ vide = NULL, affichage du défaut hérité dans le formulaire de l'année), soit le champ de Réglages disparaît au profit de celui de l'année. Dans les deux cas, afficher la valeur effective (psc_lock_hours()) plutôt que (int) NULL dans templates/admin-annees.php, faire écrire la valeur par create(), et supprimer Psc_School_Year::lock_hours().

**Contre-vérification (confirmé).** psc_lock_hours() lit la colonne de l'année puis l'option seulement si elle est NULL (includes/helpers/lock.php:48-54) ; l'écran Réglages affiche cette valeur effective (templates/admin-settings.php:137) mais n'écrit que l'option (includes/class-psc-admin-config.php:154-155), sans aucun report vers l'année, alors que save() et ensure_default() écrivent toujours un entier (includes/class-psc-school-year.php:380-400 et 489). À l'inverse Psc_School_Years::create() (includes/class-psc-school-years.php:176-183), appelé par « Ajouter une année » (includes/class-psc-admin-school-years.php:50), laisse lock_hours à NULL (includes/migrations/schema.php:75) et le formulaire affiche (int) NULL = 0 (templates/admin-annees.php:91), valeur que handle_save_school_year_config() enregistre telle quelle (admin-school-years.php:167 et 185), ce qui désactive le verrou (lock.php:89). Ce second cas se produira à la première correction de dates ou de plages de l'année créée pour la rentrée suivante, d'où la gravité maintenue. Psc_School_Year::lock_hours() (school-year.php:325) n'a aucun appelant dans includes/, templates/, bin/, tests/ ni assets/. La correction proposée est correcte.

<a id="red-01"></a>

### RED-01 — Deux définitions concurrentes du « jour d'école » selon le domaine (planning/facturation contre menus, commande fournisseur, pointage)

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-06.

**Emplacements** : `includes/helpers/school-calendar.php:19`, `includes/helpers/school-calendar.php:42`, `includes/class-psc-school-year.php:166`, `includes/class-psc-school-year.php:212`, `includes/class-psc-school-year.php:235`, `includes/class-psc-planning.php:103`, `includes/class-psc-planning.php:327`, `includes/class-psc-planning.php:802`, `includes/class-psc-frontend.php:513`, `includes/class-psc-frontend-inscriptions.php:613`, `includes/class-psc-admin-calendar-v2.php:247`, `includes/class-psc-supplier-orders.php:80`, `includes/class-psc-sidscm.php:419`, `includes/class-psc-sidscm.php:591`, `includes/class-psc-sidscm.php:822`, `includes/class-psc-menus.php:343`, `includes/class-psc-menu-propositions.php:189`, `includes/class-psc-menu-notes.php:211`, `includes/class-psc-menu-affiche.php:67`, `includes/class-psc-frontend-menus.php:89`, `includes/class-psc-admin.php:832`, `includes/class-psc-admin-cantine.php:321`, `includes/class-psc-admin-menu-print.php:24`, `templates/admin-annees.php:116`

**Constat.** psc_is_school_day() (et psc_open_days()/psc_next_open_week() bâtis dessus) ferme un jour d'après le calendrier importé (Psc_School_Calendar::is_closed) et les fériés légaux CALCULÉS. Psc_School_Year::is_school_day() ferme un jour d'après les plages de vacances de l'année (repli sur l'import seulement si aucune plage n'est saisie), la table psc_holidays de l'année (repli sur le calcul seulement si la table est vide pour l'année) et les fermetures manuelles. Le planning des familles, les réservations et donc la facturation utilisent la seconde ; la commande fournisseur, l'écran des intervenants (pointage), les menus, l'affiche, les propositions/notes du fournisseur et le « à faire » du tableau de bord utilisent la première. Dès que la mairie se sert de l'écran Années scolaires comme il le lui propose (retirer un férié : « Un jour retiré redevient un jour d'école », ajouter un pont, saisir des plages qui diffèrent de l'iCal), les deux mondes divergent : jour ouvert au planning et facturé, mais absent de la commande fournisseur, sans colonne de menu, et refusé au pointage (code not_open) ; inversement, un pont ajouté dans les fériés de l'année ferme le planning mais reste un jour ouvert pour les menus, la commande et les intervenants. Absent de la feuille de route.

**Preuve.** includes/helpers/school-calendar.php:19-24 : « if (psc_is_school_vacation($date_str)) return false; if (psc_is_holiday($date_str)) return false; return true; » — includes/class-psc-school-year.php:245-250 : « } elseif (self::is_vacation($date)) { $status = 'vacation'; } elseif (self::is_holiday($date)) { $status = 'holiday'; } elseif (self::is_manually_closed($date)) { » — includes/class-psc-planning.php:103 : « $day_open = Psc_School_Year::is_school_day($date); » — includes/class-psc-supplier-orders.php:80 : « $jours_dates = psc_open_days($semaine); » — includes/class-psc-sidscm.php:419 : « if (!in_array($date, array_values(psc_open_days($monday)), true)) { » — templates/admin-annees.php:116 : « Pré-remplis avec les fériés métropole : retirez ou complétez (ponts, fêtes locales). Un jour retiré redevient un jour d'école. »

**Correction proposée.** Garder une seule règle : faire de psc_is_school_day() un simple délégué de Psc_School_Year::is_school_day() (ou l'inverse), de sorte que psc_open_days()/psc_next_open_week() en héritent, puis ajouter à bin/verify-\*.php un contrôle d'équivalence sur une année comportant un férié retiré, un pont ajouté et une plage de vacances différente de l'import. Vérifier au passage le cas des dates hors de toute année configurée (repli attendu sur l'import).

**Contre-vérification (confirmé).** Les deux règles existent et divergent comme décrit : includes/helpers/school-calendar.php:19-24 ne lit que l'import (Psc_School_Calendar::is_closed) et les fériés calculés (includes/helpers/dates.php:104), alors que includes/class-psc-school-year.php:166-176, 212-219 et 235-256 lisent d'abord les plages de l'année et la table psc_holidays, que l'écran Années scolaires fait modifier (templates/admin-annees.php:97-98 et 116, includes/class-psc-admin-school-years.php:197-224) sans rien reporter dans psc_school_calendar. Tous les appelants cités sont exacts (planning.php:103, 327, 802 d'un côté ; supplier-orders.php:80, sidscm.php:419, 591, 822, menus.php:343, frontend-menus.php:89 et 110 de l'autre) ; aucun script bin/verify-\* ne compare les deux et rien dans docs/feuille-de-route.md ni AGENTS §2.7 n'en fait un choix assumé. Gravité ramenée à moyenne : le cas le plus probable (pont ajouté aux fériés) est presque sans effet, car la commande passe par Psc_Planning::declared_map() (planning.php:327) et affiche donc un jour à zéro ; le cas grave (jour facturé mais absent de la commande et refusé au pointage) suppose un férié retiré ou des plages plus étroites que l'import. La correction proposée est la bonne direction mais incomplète : pour une date hors de toute année, for_date() retombe sur l'année active (school-year.php:90-97) et, si celle-ci a des plages, is_vacation() renvoie false sans repli sur l'import, ce qui ouvrirait l'été dans psc_next_open_week().

<a id="red-03"></a>

### RED-03 — Échanges (backoffice) : un code d'erreur est affiché comme un succès « Action effectuée. »

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : COM-05.

**Emplacements** : `includes/class-psc-conversations-admin.php:105`, `includes/class-psc-conversations-admin.php:138`, `templates/admin-conversation.php:7`, `templates/admin-conversations-list.php:6`, `includes/class-psc-conversations.php:593`, `includes/class-psc-conversations.php:166`, `includes/class-psc-conversations.php:142`

**Constat.** Partout ailleurs dans l'administration, psc_msg est un code traduit par psc_admin_notice_map() en notice de succès ou d'erreur. Les deux écrans des échanges affichent une notice de succès dès que psc_msg est non vide, alors que les gestionnaires y placent aussi le code du WP_Error (psc_conversation_body pour un message composé d'espaces — l'attribut required du champ ne l'empêche pas —, psc_conversation_db en cas d'échec d'écriture, psc_conversation_family, psc_conversation_duplicate). La secrétaire lit « Action effectuée. » alors que rien n'a été envoyé à la famille.

**Preuve.** includes/class-psc-conversations-admin.php:105 : « wp_safe_redirect(add_query_arg(array('page' => 'psc_conversation', 'id' => $id, 'psc_msg' => $result->get_error_code()), admin_url('admin.php'))); » — templates/admin-conversation.php:7 : « &lt;?php if (!empty($_GET['psc_msg'])): ?>&lt;div class="notice notice-success is-dismissible">&lt;p>&lt;?php esc_html_e('Action effectuée.', … »

**Correction proposée.** Utiliser psc_admin_notice_map() dans les deux gabarits, avec une entrée de type erreur par code psc_conversation_\* (libellés déjà présents dans les WP_Error) et une entrée de succès par action.

**Contre-vérification (confirmé).** Les deux gabarits affichent une notice de succès dès que psc_msg est non vide (templates/admin-conversation.php:7, templates/admin-conversations-list.php:6), alors que handle_reply() et handle_create() y placent le code du WP_Error (includes/class-psc-conversations-admin.php:105 et 138). Les codes d'erreur existent bien : psc_conversation_body après trim() (includes/class-psc-conversations.php:590-594, donc atteignable malgré l'attribut required), psc_conversation_duplicate (:166), psc_conversation_db (:108, :142, :193), psc_conversation_family (:34, :76), plus psc_conversation_sujet (:608) que le constat ne cite pas. Aucun autre rendu ne rattrape l'erreur : psc_admin_notice_map() n'est pas appelé dans ces deux gabarits, et tests/conversations.spec.ts:340 et 347 ne vérifient que le code dans l'URL, pas le texte affiché. La correction proposée convient, en ajoutant psc_conversation_sujet, psc_conversation_missing et psc_conversation_auteur à la carte.

<a id="red-04"></a>

### RED-04 — Téléphone : le motif HTML refuse le format que son propre message d'aide annonce, et diverge du validateur serveur

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : CPT-07.

**Déjà à la feuille de route** : Feuille de route §4, point 5 des pistes (téléphone du demandeur stocké brut, second parent normalisé) pour le volet stockage ; la divergence motif HTML / validateur est nouvelle.

**Emplacements** : `includes/helpers/request.php:81`, `includes/helpers/request.php:103`, `templates/guest-request.php:64`, `templates/guest-request.php:112`, `templates/portal-habilitations.php:78`, `templates/portal-profil.php:39`, `templates/portal-profil.php:43`, `templates/portal-profil.php:251`, `includes/class-psc-parents.php:1134`, `includes/class-psc-frontend-profil.php:59`, `includes/class-psc-pickup-persons.php:160`

**Constat.** psc_tel_pattern() (attribut pattern de six champs) n'admet aucun séparateur entre l'indicatif et le premier chiffre : « +33 6 12 34 56 78 » est rejeté par le navigateur, alors que l'infobulle des mêmes champs donne précisément ce format en exemple et que psc_valid_phone() l'accepte côté serveur (de même que « 0033612345678 » et « 0612 345 678 »). Le commentaire de psc_tel_pattern() se dit pourtant « cohérent avec psc_valid_phone() ». Vérifié en rejouant les deux expressions hors dépôt. S'y ajoute la différence de stockage déjà connue : second parent normalisé en chiffres, profil, demande et personnes habilitées stockés tels que saisis.

**Preuve.** includes/helpers/request.php:103-105 : « return '(?:\+33|0)[1-9](?:[ .-]?[0-9]{2}){4}'; » contre :81-84 : suppression de « [\s.\-()] » puis « ^(?:(?:\+|00)33|0)[1-9]\d{8}$ » — templates/guest-request.php:64 : « title="&lt;?php esc_attr_e('Format attendu : 06 12 34 56 78 ou +33 6 12 34 56 78.', … » avec « pattern="&lt;?php echo esc_attr(psc_tel_pattern()); ?>" ».

**Correction proposée.** Aligner le motif sur le validateur (par exemple « (?:(?:\+|00)33|0)[ .-]?[1-9](?:[ .-]?[0-9]{2}){4} »), ajouter un test unitaire qui vérifie que tout exemple cité dans l'aide passe les deux, et trancher le format de stockage unique (normaliser à l'écriture dans les quatre formulaires).

**Contre-vérification (confirmé).** L'écart entre le motif (includes/helpers/request.php:103-105) et le validateur (:81-84) est réel, et l'infobulle annonce bien « +33 6 12 34 56 78 » (templates/guest-request.php:64, portal-habilitations.php:78, includes/class-psc-frontend.php:198). En revanche l'effet décrit est inexact pour les navigateurs actuels : l'attribut pattern est compilé avec le drapeau v, sous lequel « [ .-] » est une erreur de syntaxe (rejoué sous Node : « Invalid character in character class »), donc le motif est ignoré et aucun contrôle navigateur n'a lieu ; le rejet de « +33 6 12 34 56 78 », « 0033612345678 » et « 0612 345 678 » n'apparaît qu'avec le drapeau u des anciens navigateurs. Le défaut réel est donc un motif inopérant, le serveur restant seul juge, d'où la gravité basse. La correction proposée est mauvaise en l'état : elle reprend « [ .-] » et échoue de la même façon sous le drapeau v (vérifié), il faut écrire « [ .\-] ». L'écart de stockage (demandeur brut, second parent normalisé : includes/class-psc-requests.php:389 et 429, class-psc-parents.php:1134-1140) est déjà une piste ouverte de docs/feuille-de-route.md:92.

<a id="red-05"></a>

### RED-05 — Demande publique : l'index des lignes d'enfant du JS n'est jamais réutilisé, le serveur ne lit que les index 0 à 4

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/js/guest.js:4`, `assets/js/guest.js:191`, `assets/js/guest.js:222`, `includes/class-psc-requests.php:21`, `includes/class-psc-requests.php:457`, `includes/class-psc-requests.php:788`

**Constat.** guest.js plafonne le NOMBRE de lignes à 5 mais numérote chaque ligne ajoutée avec un compteur croissant qui ne redescend pas quand une ligne est retirée. Après quelques ajouts et suppressions, une ligne reçoit l'index 5 ou plus ; le serveur parcourt les champs child_nom_0 à child_nom_4 uniquement. L'enfant de cette ligne est ignoré sans message, ce que le commentaire du traitement dit vouloir éviter (« le disparaître silencieusement de la demande serait trompeur »). MAX_CHILDREN est par ailleurs écrit deux fois (JS et PHP) sans lien.

**Preuve.** assets/js/guest.js:191 : « var next = 1; » et :222 : « var idx = next++; » — includes/class-psc-requests.php:457-458 : « for ($i = 0; $i &lt; self::MAX_CHILDREN; $i++) { $cn = psc_post('child_nom_' . $i); »

**Correction proposée.** Renuméroter les lignes à chaque ajout/suppression (ou réutiliser le plus petit index libre), ou bien faire lire au serveur tous les champs child_nom_N présents en bornant le nombre retenu ; transmettre MAX_CHILDREN au script par wp_localize_script au lieu de le recopier.

**Contre-vérification (confirmé).** guest.js borne le nombre de lignes (assets/js/guest.js:4, 202, 221) mais attribue l'index par un compteur qui ne redescend jamais (:191 « var next = 1 », :223 « var idx = next++ »), et la suppression ne renumérote rien (:209-213). Le serveur ne lit que child_nom_0 à child_nom_4 (includes/class-psc-requests.php:21 et 457-458) : une ligne d'index 5 ou plus est donc ignorée sans message, et si toutes les lignes restantes sont dans ce cas la soumission échoue en need_child (:495). La page ne rend qu'une ligne initiale d'index 0 (templates/guest-request.php:126), donc aucun autre chemin ne corrige l'index. Gravité abaissée : il faut cinq clics sur « Ajouter un enfant » et au moins une suppression dans la même saisie, ce qui reste rare. La correction proposée (renumérotation ou plus petit index libre, constante transmise au script) est correcte ; la variante « lire tous les child_nom_N » demanderait aussi d'adapter la relecture par index de l'écran de modération (requests.php:788-812).

<a id="red-06"></a>

### RED-06 — La classe d'un enfant est contrôlée contre la liste dans deux formulaires et acceptée en texte libre dans deux autres

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-requests.php:460`, `includes/class-psc-requests.php:476`, `includes/class-psc-requests.php:790`, `includes/class-psc-requests.php:802`, `templates/admin-requests.php:106`, `templates/partials/guest-child-row.php:35`, `includes/class-psc-frontend-enfants.php:131`, `includes/class-psc-admin-familles.php:47`, `includes/class-psc-school-years.php:739`, `templates/admin-supplier-orders.php:202`

**Constat.** L'ajout d'enfant depuis le portail et depuis la fiche famille refuse toute classe absente de Psc_School_Years::classe_options(). La demande publique (liste déroulante côté navigateur, mais aucune vérification serveur) et l'écran de modération (champ texte libre) enregistrent n'importe quelle chaîne tronquée à 100 caractères, qui devient la classe de l'inscription à la validation. Une classe hors liste (faute de frappe à la modération, « cm2 », « CE1/CE2 ») n'a pas de classe supérieure dans le passage d'année (classe_superieure() renvoie null) et n'apparaît pas dans la liste « annulation cantine d'une classe », bâtie sur classe_options(). Écart voisin : la date de naissance est obligatoire dans la demande publique mais facultative dans les ajouts portail/mairie et à la validation.

**Preuve.** includes/class-psc-frontend-enfants.php:131-132 et includes/class-psc-admin-familles.php:47-48 : « $allowed = array_keys(Psc_School_Years::classe_options()); if (!in_array($classe, $allowed, true)) $classe = ''; » — includes/class-psc-requests.php:476 : « 'classe' => mb_substr($cc, 0, 100) » — templates/admin-requests.php:106 : « &lt;input type="text" name="child_classe_… maxlength="100" »

**Correction proposée.** Un seul assainisseur de classe (par exemple psc_valid_classe(), qui renvoie '' hors liste) appelé par les quatre points d'entrée, et une liste déroulante à la place du champ texte de la modération. Prévoir un contrôle des classes hors liste déjà en base avant de durcir.

**Contre-vérification (confirmé).** Les deux ajouts contrôlent la classe contre classe_options() (includes/class-psc-frontend-enfants.php:131-132, includes/class-psc-admin-familles.php:47-48), mais en la vidant silencieusement plutôt qu'en refusant la saisie, nuance que le constat ne fait pas. La demande publique et la modération ne font qu'une troncature (includes/class-psc-requests.php:476 et 802), le champ de modération est un texte libre (templates/admin-requests.php:106), et la valeur part telle quelle dans enroll() (requests.php:1021), qui ne tronque qu'à 100 caractères. Les conséquences citées sont exactes mais atténuées : classe_superieure() renvoie null (includes/class-psc-school-years.php:739-742), puis build_promotion_plan() se replie sur la date de naissance (:572-578) dans un plan relu par la mairie ; la liste d'annulation cantine par classe est bien bâtie sur classe_options() (templates/admin-supplier-orders.php:202-206). Comme le formulaire public est une liste déroulante (templates/partials/guest-child-row.php:35), le seul chemin réaliste est une retouche de la secrétaire à la modération, d'où la gravité basse. La correction proposée est correcte, y compris le contrôle préalable des classes hors liste déjà en base.

<a id="red-07"></a>

### RED-07 — Fonctions, méthodes et constantes sans aucun appelant dans le dépôt

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/request.php:59`, `includes/helpers/planning.php:238`, `includes/class-psc-pickup-persons.php:73`, `includes/class-psc-supplier-orders.php:14`, `includes/class-psc-supplier-orders.php:19`, `includes/class-psc-conversations.php:13`, `includes/class-psc-document-versions.php:78`, `includes/class-psc-school-year.php:325`

**Constat.** Recherche sur tout le dépôt (includes/, templates/, assets/, bin/, tests/, callbacks en chaîne ou en tableau, add_action/add_filter, commentaires exclus) : aucune référence à psc_valid_mysql_datetime(), psc_is_declared() (présentée comme « source de vérité unique » mais citée seulement dans des commentaires et la documentation, tous les appelants passant par Psc_Planning::is_declared()/declared_map()), Psc_Pickup_Persons::authorized_for_child() (seule authorized_for_children() sert), Psc_Supplier_Orders::JOURS et ::jour_labels() (copies de celles de Psc_Menus), Psc_Conversations::STATUSES, Psc_Document_Versions::all() et Psc_School_Year::lock_hours() (doublon de psc_lock_hours()). Faux positifs écartés : actions AJAX enregistrées dynamiquement, sous-commandes WP-CLI, migrations déclarées dans Psc_Installer.

**Preuve.** grep -rnE sur le dépôt entier : « psc_is_declared\( » ne renvoie que includes/helpers/planning.php:238 (sa définition) ; « authorized_for_child\( » que includes/class-psc-pickup-persons.php:73 ; « Psc_Conversations::STATUSES », « Psc_Document_Versions::all\( » et « Psc_Supplier_Orders::(JOURS|jour_labels) » ne renvoient rien.

**Correction proposée.** Supprimer ces huit éléments (et la mention de psc_is_declared() dans docs/contrats-planning.md si elle y figure comme point d'entrée), après un dernier contrôle PHPStan.

<a id="red-08"></a>

### RED-08 — Code livré appelé uniquement depuis bin/ ou tests/ (à signaler à part)

**Gravité** : basse · **Catégorie** : code mort · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/services.php:60`, `includes/helpers/request.php:153`, `includes/class-psc-invoices.php:605`, `includes/class-psc-sidscm.php:83`, `includes/class-psc-planning.php:486`, `includes/class-psc-school-years.php:204`, `includes/class-psc-school-years.php:457`, `includes/class-psc-assurances.php:128`, `includes/class-psc-audit.php:488`, `includes/class-psc-document-versions.php:26`, `includes/class-psc-supplier-orders.php:17`, `includes/helpers/audit.php:1060`

**Constat.** Appelés seulement par tests/ : psc_forfait_covers() (tests/unit/run.php:353), psc_valid_adult_birthdate() (sa documentation dit « Non câblée à ce jour »), Psc_Invoices::versions_for_invoice() (tests/integration/invoice-snapshot.php:165), Psc_Sidscm::page_url() (tests/sessions-demandes.spec.ts:167). Appelés seulement par bin/ : Psc_Planning::sibling_summary() (bin/verify-dated-tariffs.php:115, bin/verify-billing-rule.php:133 — c'est une seconde version de year_summary(), seule utilisée par le portail, si bien que ces scripts vérifient un calcul que les familles ne voient pas), Psc_School_Years::ensure() et ::is_inscrit(), Psc_Assurances::pending_rel_path(), Psc_Audit::verify_chain() (bin/verify-migrations.php:165 ; le plugin utilise verify_chain_report), Psc_Document_Versions::flush_cache(), Psc_Supplier_Orders::JOUR_OFFSETS (bin/seed-supplier-order.php:72), psc_audit_verify_chain_rows().

**Preuve.** includes/class-psc-planning.php:486 : « public static function sibling_summary($children, $months) { » — grep « sibling_summary » dans includes/ et templates/ : seule la définition ; includes/class-psc-frontend.php:722 : « $psc_year_summary = Psc_Planning::year_summary($children); »

**Correction proposée.** Trancher au cas par cas : retirer sibling_summary() et faire porter les deux scripts de vérification sur year_summary()/billed_day() (le calcul réellement affiché) ; supprimer psc_forfait_covers() et psc_valid_adult_birthdate() avec leurs tests s'ils ne sont pas câblés ; garder les utilitaires de peuplement et de vidage de cache (ensure(), flush_cache()) en les annotant comme réservés aux scripts.

<a id="red-09"></a>

### RED-09 — Contrôle nonce + capacité : la garde centrale est doublée par une quinzaine de copies manuelles

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-base.php:21`, `includes/helpers/core.php:79`, `includes/class-psc-messages-admin.php:23`, `includes/class-psc-conversations-admin.php:20`, `includes/class-psc-admin-audit.php:24`, `includes/class-psc-admin-calendar-v2.php:297`, `includes/class-psc-requests.php:771`, `includes/class-psc-requests.php:1133`, `includes/class-psc-requests.php:1177`, `includes/class-psc-admin-config.php:359`, `includes/class-psc-admin-config.php:375`, `includes/class-psc-admin-inscriptions.php:186`, `includes/class-psc-admin-invoices.php:288`, `includes/class-psc-admin-familles.php:339`, `includes/class-psc-admin-familles.php:612`, `includes/class-psc-admin-assurances.php:10`, `includes/class-psc-admin-requests.php:41`, `includes/class-psc-impersonation.php:345`

**Constat.** Psc_Admin_Base::guard($action) tire la capacité de psc_capability_map() : la table et les appels concordent exactement. Mais quatre gardes privées (guard_messages, guard_conversations, guard_audit, ajax_guard) et une douzaine de couples current_user_can() + check_admin_referer() écrits à la main fixent la capacité en dur, hors de la table ; la chaîne « Accès refusé. » est répétée 41 fois. Une action ajoutée par copie d'un de ces blocs échappe à la table censée décrire qui peut faire quoi.

**Preuve.** includes/class-psc-admin-familles.php:339-340 : « if (!current_user_can('psc_manage_families')) wp_die(esc_html__('Accès refusé.', 'periscolaire-registration'), '', array('response' => 403)); check_admin_referer('psc_family_reglement_pdf'); » alors que includes/class-psc-admin-base.php:21-27 offre « guard($nonce_action) ».

**Correction proposée.** Déclarer ces actions dans psc_capability_map() et remplacer les copies par guard() (variante AJAX pour le calendrier), en supprimant les quatre gardes privées.

<a id="red-10"></a>

### RED-10 — Listes de jours, de mois et libellés de semaine recopiés dans une dizaine d'endroits

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menus.php:14`, `includes/class-psc-menus.php:300`, `includes/class-psc-supplier-orders.php:14`, `includes/helpers/school-calendar.php:32`, `includes/class-psc-menu-notes.php:35`, `includes/class-psc-mailer.php:269`, `templates/portal-planning-2.php:198`, `includes/class-psc-admin-menu-propositions.php:198`, `templates/admin-menu-note-detail.php:17`, `includes/helpers/dates.php:38`, `includes/class-psc-privacy.php:742`, `includes/class-psc-invoices.php:1069`, `includes/class-psc-invoices.php:1126`, `includes/class-psc-menu-affiche.php:31`, `includes/class-psc-frontend-menus.php:123`, `includes/class-psc-sidscm.php:584`

**Constat.** Les jours de service (lundi, mardi, jeudi, vendredi), leurs décalages et leurs libellés existent sous forme de constantes dans Psc_Menus, copiées à l'identique dans Psc_Supplier_Orders, puis à nouveau dans psc_service_jour_offsets(), Psc_Menu_Notes::JOURS_ISO, psc_day_label() et quatre tableaux écrits en ligne. La copie de l'export RGPD n'est pas traduisible (pas de __()), contrairement aux autres. Les noms de mois sont réécrits deux fois dans Psc_Invoices (douze chaînes à traduire chacune) alors que le reste du plugin utilise date_i18n('F Y') ; le libellé « Semaine du … au … » a trois implémentations.

**Preuve.** includes/class-psc-privacy.php:742 : « $jours = array(1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 0 => 'Dimanche'); » — includes/helpers/school-calendar.php:32-34 se décrit comme « Partagé par les menus de cantine et les commandes fournisseur » alors que Psc_Menus::JOUR_OFFSETS (:17) et Psc_Supplier_Orders::JOUR_OFFSETS (:17) subsistent.

**Correction proposée.** Une seule source dans helpers/dates.php (jours de service : clé, décalage, numéro ISO, libellé traduit ; libellé de mois ; libellé de semaine) et suppression des copies, à commencer par celles de Psc_Supplier_Orders, déjà sans appelant.

<a id="red-11"></a>

### RED-11 — JavaScript : utilitaires dupliqués entre scripts et listes métier recopiées côté navigateur

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `assets/js/guest.js:8`, `assets/js/planning-2.js:18`, `assets/js/portal.js:6`, `assets/js/admin-calendar-v2.js:12`, `assets/js/sidscm.js:8`, `assets/js/frontend.js:9`, `assets/js/planning-2.js:55`, `assets/js/frontend.js:15`, `assets/js/planning-2.js:41`, `assets/js/frontend.js:84`, `assets/js/planning-2.js:395`, `assets/js/frontend.js:306`, `assets/js/planning-2.js:657`, `assets/js/sidscm.js:67`, `assets/js/admin-calendar-v2.js:20`, `assets/js/guest.js:166`, `assets/js/portal.js:461`, `assets/js/planning-2.js:15`, `assets/js/frontend.js:208`, `assets/js/psc-ajax.js:52`, `includes/helpers/services.php:88`

**Constat.** La fonction de traduction t() est écrite cinq fois avec deux comportements (seule celle de sidscm.js gère « %1$s »). frontend.js et planning-2.js portent quatre fonctions quasi identiques (messageFor, post, btnNotice, onConfirm) ; svcLabel, le formatage de date, l'enveloppe AJAX et syncAddress existent en double. Surtout, des règles métier sont recopiées dans le navigateur alors que sidscm.js et admin-calendar-v2.js les reçoivent du serveur : la liste des services dans planning-2.js et la table des conflits entre services dans frontend.js (copie de psc_conflicting_services()). Le commentaire de helpers/services.php affirme pourtant que la liste n'a plus qu'une source depuis le retrait de « deux tableaux JavaScript ». Un service ajouté ou une règle de conflit modifiée côté PHP ne se propagera pas à ces écrans.

**Preuve.** assets/js/planning-2.js:15 : « var SERVICES = ['GM', 'CANT', 'GS', 'FORF', 'MSR']; » — assets/js/frontend.js:208 : « function pscConflicts(a, b) { » face à includes/helpers/services.php:88-104 (psc_conflicting_services()).

**Correction proposée.** Exposer dans psc-ajax.js (déjà chargé partout) un petit module commun (t, post, notice, confirmation) et transmettre la liste des services et la table des conflits par wp_localize_script, comme le font déjà sidscm.js et admin-calendar-v2.js.

<a id="red-12"></a>

### RED-12 — Redirection avec message et lecture des superglobales réécrites à la main malgré les utilitaires existants

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-base.php:33`, `includes/class-psc-admin-invoices.php:33`, `includes/class-psc-admin-invoices.php:83`, `includes/class-psc-admin-invoices.php:110`, `includes/class-psc-admin-invoices.php:191`, `includes/class-psc-admin-cantine.php:115`, `includes/class-psc-admin-cantine.php:200`, `includes/class-psc-admin-audit.php:141`, `includes/class-psc-conversations-admin.php:111`, `includes/class-psc-messages-admin.php:116`, `includes/class-psc-admin-inscriptions.php:169`, `includes/class-psc-admin-familles.php:523`, `includes/class-psc-impersonation.php:334`, `includes/class-psc-parents.php:921`, `includes/helpers/request.php:15`, `includes/class-psc-admin-invoices.php:71`, `includes/class-psc-admin-school-years.php:165`, `includes/class-psc-admin-audit.php:38`, `includes/class-psc-admin-inscriptions.php:31`, `includes/class-psc-messages-admin.php:250`

**Constat.** Psc_Admin_Base::redirect($page, $msg, $extra) existe, mais environ 35 redirections recomposent wp_safe_redirect(add_query_arg(… 'psc_msg' …)) ; exit à la main, y compris dans des classes qui héritent de la base et l'utilisent quelques lignes plus loin ; six assistants privés (redirect_to_inscriptions, redirect_to_menu, back ×2, redirect_years, redirect_edit) la doublent. De même, psc_post()/psc_get()/psc_post_int()/psc_get_int() coexistent avec une cinquantaine de lectures brutes sanitize_text_field(wp_unslash($_POST[…])) et une quarantaine de absint($_GET/$_POST…) ; la ligne de lecture de psc_msg est copiée une vingtaine de fois. À noter : psc_msg désigne un code de notice partout, mais un identifiant de message dans le lien de lecture des messages (class-psc-messages-frontend.php:101).

**Preuve.** includes/class-psc-admin-invoices.php:33 : « wp_safe_redirect(add_query_arg(array('page' => 'psc_factures', 'mois' => $month, 'psc_msg' => 'payment_saved'), admin_url('admin.php'))); » alors que la même classe écrit « self::redirect('psc_factures', 'invalid'); » en :40 — includes/class-psc-messages-admin.php:250 : « $id = isset($_POST['id']) ? absint($_POST['id']) : 0; » au lieu de psc_post_int('id').

**Correction proposée.** Remplacer mécaniquement par self::redirect() et par les quatre lecteurs de helpers/request.php, ajouter un psc_notice_code() pour la lecture de psc_msg, et renommer le paramètre du lien de message pour lever l'homonymie.

<a id="red-13"></a>

### RED-13 — Envoi de fichiers et exports CSV : quatre + quatre implémentations aux en-têtes divergents

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-assurances.php:433`, `includes/class-psc-conversations.php:704`, `includes/class-psc-admin-familles.php:338`, `includes/class-psc-invoices.php:1038`, `includes/class-psc-admin-invoices.php:44`, `includes/class-psc-admin-audit.php:294`, `includes/class-psc-admin-inscriptions.php:227`, `includes/class-psc-messages-admin.php:252`, `includes/class-psc-invoices.php:794`

**Constat.** Le même bloc « chemin privé, journalisation, nocache, Content-Type, Content-Disposition, Content-Length, nosniff, readfile, exit » est écrit quatre fois (assurance, pièce jointe d'échange, PDF de règlement, facture) ; les deux premiers sont identiques ligne pour ligne. Les exports CSV sont écrits quatre fois avec des écarts : la facturation passe par un flux temporaire et précise l'échappement de fputcsv (« ';', '"', '' »), les trois autres écrivent directement avec fputcsv(…, ';') — l'échappement par défaut que PHP 8.4 déprécie — ; l'export du suivi d'un message n'envoie ni nosniff ni nom de fichier entre guillemets.

**Preuve.** includes/class-psc-admin-invoices.php:46 : « fputcsv($stream, array('Année', 'Mois', 'Nom', 'Moyen de paiement', 'Montant'), ';', '"', ''); » contre includes/class-psc-messages-admin.php:252-254 : « header('Content-Disposition: attachment; filename=suivi-message-' . $id . '.csv'); … fputcsv($out, array('famille', 'e-mail', …), ';'); »

**Correction proposée.** Deux utilitaires dans helpers/files.php : psc_stream_private_file($rel_path, $filename, $kind, $disposition) et psc_send_csv($filename, $headers, $rows) (BOM, échappement psc_csv_escape, paramètres fputcsv explicites, en-têtes complets), appelés par les huit points d'envoi.

<a id="red-14"></a>

### RED-14 — Validation du mois « AAAA-MM » recopiée une vingtaine de fois, avec deux variantes

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-invoices.php:40`, `includes/class-psc-admin-invoices.php:101`, `includes/class-psc-admin-invoices.php:177`, `includes/class-psc-admin-invoices.php:230`, `includes/class-psc-invoices.php:43`, `includes/class-psc-invoices.php:641`, `includes/class-psc-invoices.php:715`, `includes/class-psc-planning.php:488`, `includes/class-psc-planning.php:1165`, `includes/class-psc-frontend.php:709`, `includes/class-psc-school-year.php:289`, `includes/class-psc-admin-inscriptions.php:32`, `includes/class-psc-admin-inscriptions.php:82`, `includes/class-psc-admin-inscriptions.php:192`, `includes/class-psc-admin-calendar-v2.php:111`, `includes/class-psc-frontend-inscriptions.php:143`, `includes/class-psc-frontend-inscriptions.php:238`

**Constat.** Il existe psc_valid_date() pour les dates mais rien pour les mois : l'expression « /^\d{4}-\d{2}$/ » est répétée dans seize endroits et accepte « 2026-13 » ou « 2026-00 », tandis qu'un seul point (export de facturation) applique la forme stricte. Le même paramètre « mois » est donc validé différemment selon l'action de l'écran Factures.

**Preuve.** includes/class-psc-admin-invoices.php:40 : « if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) self::redirect('psc_factures', 'invalid'); » contre includes/class-psc-admin-calendar-v2.php:111 : « $month = preg_match('/^\d{4}-\d{2}$/', $month_raw) ? $month_raw : gmdate('Y-m'); »

**Correction proposée.** Ajouter psc_valid_month() (forme stricte) dans helpers/request.php à côté de psc_valid_date() et y renvoyer les dix-sept occurrences.

<a id="red-15"></a>

### RED-15 — Montants : deux idiomes de formatage sans utilitaire commun

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:998`, `includes/class-psc-invoices.php:1107`, `includes/class-psc-mailer.php:337`, `templates/admin-factures.php:170`, `templates/admin-comptes-familles.php:9`, `includes/class-psc-frontend.php:462`, `includes/class-psc-privacy.php:860`, `templates/portal-factures.php:18`, `templates/portal-planning-2.php:348`, `templates/admin-settings.php:43`, `assets/js/planning-2.js:51`, `assets/js/frontend.js:41`

**Constat.** Les factures, les e-mails et les écrans de facturation écrivent number_format(…, 2, ',', ' ') . ' €' ; le portail, l'export RGPD et les réglages écrivent number_format_i18n(…, 2), dont le séparateur dépend de la langue du site ; le JavaScript a ses deux propres fonctions (euro(), totalText()). Le même montant peut donc s'afficher sous deux formes entre le portail et la facture.

**Preuve.** Douze occurrences de « number_format(…, 2, ',', ' ') » (par exemple includes/class-psc-invoices.php:998, includes/class-psc-mailer.php:337) contre une dizaine de « number_format_i18n(…, 2) » (par exemple includes/class-psc-frontend.php:462, templates/portal-factures.php:18).

**Correction proposée.** Un psc_format_euros($montant) unique (et son pendant JS alimenté par la même convention) appelé partout, factures PDF comprises pour les nouvelles émissions seulement.

<a id="red-16"></a>

### RED-16 — Écarts mineurs de valeur par défaut et de fuseau entre domaines

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sepa-export.php:31`, `templates/admin-settings.php:308`, `includes/class-psc-invoices.php:1220`, `includes/class-psc-sepa-mandate.php:38`, `templates/admin-calendar-v2.php:24`, `templates/admin-calendar-v2.php:32`, `includes/class-psc-admin-calendar-v2.php:106`, `includes/class-psc-admin-calendar-v2.php:111`, `includes/class-psc-admin-cantine.php:168`, `includes/class-psc-admin-cantine.php:321`, `includes/class-psc-admin.php:832`, `includes/class-psc-envois.php:339`, `includes/class-psc-envois.php:391`, `templates/sidscm.php:45`

**Constat.** Trois écarts sans effet tant que les réglages sont saisis, mais contraires aux conventions du dépôt. (1) Le nom de la collectivité vaut le nom du site par défaut sur la facture, le mandat et les gabarits famille, mais une chaîne vide pour l'export SEPA et l'écran Réglages. (2) « Aujourd'hui » est calculé en UTC (gmdate) dans le calendrier admin, la commande fournisseur et le « à faire » du tableau de bord, alors que le reste du plugin passe par psc_today()/current_time('Y-m-d') : entre minuit et 1 h ou 2 h, heure de Paris, ces écrans visent la veille. (3) La file d'envoi écrit created_at/updated_at/accepte_at en UTC alors qu'AGENTS.md §4.1 demande l'heure du site pour ces horodatages (cohérent en interne, non affiché) ; templates/sidscm.php utilise encore current_time('timestamp').

**Preuve.** includes/class-psc-sepa-export.php:31 : « 'name' => get_option('psc_billing_org_name', ''), » contre includes/class-psc-invoices.php:1220 : « 'name' => get_option('psc_billing_org_name', get_bloginfo('name')), » — includes/class-psc-admin-calendar-v2.php:106 : « $week_start = $week_param ?: gmdate('Y-m-d'); » — includes/class-psc-envois.php:391 : « 'accepte_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s') ».

**Correction proposée.** Un accesseur psc_billing_org_name() avec un défaut unique ; psc_today() à la place de gmdate() pour les dates du jour ; pour la file d'envoi, soit passer à current_time('mysql'), soit documenter l'exception dans AGENTS.md §4.1.

<a id="red-17"></a>

### RED-17 — Enveloppes sans valeur ajoutée et dérivations réécrites

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-menus.php:341`, `includes/class-psc-admin-base.php:29`, `includes/helpers/settings.php:78`, `includes/class-psc-school-years.php:129`, `includes/class-psc-school-year.php:105`, `includes/class-psc-school-calendar.php:505`, `includes/class-psc-admin-school-years.php:390`

**Constat.** Psc_Menus::open_days() et ::next_open_week() ne font qu'appeler psc_open_days()/psc_next_open_week() (les deux écritures cohabitent chez les appelants, voir class-psc-admin-cantine.php:168 et :321) ; Psc_Admin_Base::redirect_public() ne sert qu'à exposer redirect() ; psc_mairie_email() et psc_conversations_email() ont le même corps ; Psc_School_Years::key_for_start() refait la dérivation de Psc_School_Year::year_key_for_date() ; Psc_School_Calendar::candidate_school_years() réimplémente le regroupement de group_closed_days(), ce que son propre commentaire reconnaît.

**Preuve.** includes/class-psc-admin-cantine.php:168 : « : Psc_Menus::next_open_week(gmdate('Y-m-d', strtotime('+7 days'))); » et :321 : « $semaine_debut = psc_week_start($requested) ?: psc_next_open_week(gmdate('Y-m-d', strtotime('+7 days'))); » — deux écritures du même appel dans le même fichier.

**Correction proposée.** Supprimer les deux méthodes de Psc_Menus au profit des helpers, rendre redirect() publique, factoriser la lecture d'adresse et le regroupement de jours consécutifs.
