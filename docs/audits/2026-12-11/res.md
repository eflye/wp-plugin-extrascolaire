# Audit du 11/12/2026 — Réservations, demandes et planning

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre « réservations » lu en entier (planning, demandes d'inscription, statut cantine sans repas, helpers, écrans Planning-1/2, formulaire public), en lecture seule ; deux défauts ont été reproduits par simulation en mémoire des fonctions pures du plugin (aucune base, aucun test lancé), les autres sont établis par lecture. Le constat le plus grave est la correction mairie « Présences déclarées » : depuis sa remise en service (5.39.0), tout enregistrement, même sans modification, vide les journées au forfait du mois affiché (plus de facturation, de repas ni de présence) ; viennent ensuite le gel des jours verrouillés d'un enfant « cantine sans repas », l'annulation de prestation qui réussit en affichant une erreur sans prévenir la mairie, et le délai de modification porté par deux réglages concurrents. La cause commune est structurelle : la règle de résolution est recopiée dans six fonctions de Psc_Planning et les deux écrans de planning (plus le rendu serveur et le rendu JS de Planning-2) ne partagent pas le même état. Ce qui est sain : helpers purs de résolution et de facturation en centimes, tarifs datés, transactions et verrous sur les écritures de planning et sur la validation d'une demande, contrôle serveur du verrou et de l'appartenance de l'enfant, horodatages conformes au §4.1, décisions de la section 6 respectées. Non couvert : exécution réelle sur la stack de test, CSS, Psc_Mailer / Psc_Assurances / Psc_School_Calendar au-delà des appels suivis, export CSV en bas de class-psc-admin-inscriptions.php ; l'état des données de production (années sans préavis, plages de vacances configurées) n'a pas été consulté.

## Constats retenus (20)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [RES-01](#res-01) | critique | incohérence | M | confirmé | Correction mairie « Présences déclarées » : enregistrer sans rien changer vide les journées au forfait |
| [RES-02](#res-02) | haute | incohérence | M | confirmé | Enfant « cantine sans repas » : un changement de rythme retire son midi des jours verrouillés |
| [RES-04](#res-04) | haute | incohérence | M | confirmé | Délai de modification : deux réglages concurrents, et une année créée sans préavis se déverrouille au premier enregistrement du calendrier |
| [RES-03](#res-03) | moyenne | incohérence | S | confirmé | Annulation de prestation : réussie mais affichée en erreur, sans notification mairie ni journal, quand la prestation venait d'un ajout ponctuel |
| [RES-05](#res-05) | moyenne | incohérence | S | confirmé | Demande d'inscription : second parent avec l'e-mail du demandeur acceptée au dépôt, impossible à valider, erreur affichée trompeuse |
| [RES-06](#res-06) | moyenne | incohérence | M | confirmé | Deux définitions du « jour ouvert » : planning et facturation d'un côté, menus, commande fournisseur et pointage de l'autre |
| [RES-07](#res-07) | moyenne | incohérence | S | confirmé | Planning-2 : l'affichage change après le premier clic (jours verrouillés sans coche, infobulle d'échéance fausse) |
| [RES-08](#res-08) | moyenne | incohérence | M | confirmé | Planning-2 : colonnes Cantine / Cantine sans repas choisies d'après le statut du jour courant et non du mois affiché |
| [RES-09](#res-09) | moyenne | incohérence | S | confirmé | Planning-1 : cocher une unité sur un jour au forfait vide la journée ; cases actives alors que le serveur refuse |
| [RES-15](#res-15) | moyenne | redondance | L | confirmé | Règle de résolution du planning recopiée dans six fonctions et deux lectures du calendrier d'ouverture |
| [RES-10](#res-10) | basse | incohérence | S | confirmé | Planning-1 n'est atteint que par le raccourci de la messagerie, qui alimente le compteur censé mesurer son usage |
| [RES-11](#res-11) | basse | incohérence | S | confirmé | Formulaire public : un enfant ajouté après des retraits peut être ignoré sans message |
| [RES-12](#res-12) | basse | incohérence | S | confirmé | Téléphone : le contrôle du navigateur refuse le format annoncé dans l'aide et accepté par le serveur |
| [RES-13](#res-13) | basse | incohérence | S | confirmé | Dépôt d'une demande : échec d'enregistrement non détecté, e-mail de confirmation envoyé quand même |
| [RES-14](#res-14) | basse | incohérence | S | confirmé | Validation automatique d'une demande absente du journal d'audit |
| [RES-16](#res-16) | basse | code mort | S | confirmé | sibling_summary() n'a plus d'appelant en production : les scripts de vérification contrôlent un calcul que le portail n'utilise pas |
| [RES-17](#res-17) | basse | code mort | M | non vérifié | Justificatif d'assurance et personnes autorisées dans la demande : chaîne sans écrivain depuis septembre 2026 |
| [RES-18](#res-18) | basse | code mort | M | non vérifié | Fonctions, données d'état et variables calculées mais jamais lues |
| [RES-19](#res-19) | basse | incohérence | S | non vérifié | Journal du planning inexact et remise à zéro du mois hors transaction |
| [RES-20](#res-20) | basse | incohérence | S | non vérifié | Formulaire public et modération : textes d'aide et contrôles qui ne correspondent pas à ce qui est demandé |

<a id="res-01"></a>

### RES-01 — Correction mairie « Présences déclarées » : enregistrer sans rien changer vide les journées au forfait

**Gravité** : critique · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin-inscriptions.php:124`, `includes/class-psc-admin-inscriptions.php:138-139`, `includes/class-psc-admin-inscriptions.php:149`, `includes/class-psc-admin-inscriptions.php:153`, `templates/admin-inscriptions.php:91`, `includes/class-psc-planning.php:669`, `tests/inscriptions-correction-mairie.spec.ts`

**Constat.** L'écran coche les cases d'après l'état « explicite » (exception, sinon rythme propre du service) : sur un jour au forfait, seule FORF est cochée, GM/CANT/GS ne le sont pas. Le handler compare pourtant les cases soumises à l'état EFFECTIF (declared_map), où les unités couvertes par le forfait valent vrai. Tout enregistrement, même sans aucune modification, place donc GM, CANT et GS de chaque jour au forfait du mois dans diff_removed et écrit trois exceptions à 0 par jour : le forfait reste coché mais ne couvre plus rien (rien de facturé, pas de repas commandé, enfant absent des présences), et la famille reçoit un e-mail de correction listant ces retraits. Le chemin n'est actif que depuis la 5.39.0 (avant, le diff ne s'appliquait pas). Le test existant ne manipule qu'une case CANT d'un enfant sans forfait.

**Preuve.** templates/admin-inscriptions.php:91 « $checked = !empty($cell['explicit']); » ; class-psc-planning.php:669 « $explicit = $exc_val !== null ? $exc_val : !empty($pats[$svc]); » ; class-psc-admin-inscriptions.php:124 « $declared_before = Psc_Planning::declared_map($child_ids, $dates); », :139 « $diff_removed = array_keys(array_diff_key($current, $submitted)); », :149 « Psc_Planning::toggle_exception((int) $cid, $date, $svc, false, true); ». Simulation en mémoire des fonctions pures (rythme FORF, aucune exception) : cases cochées ["FORF"], état effectif ["GM","CANT","GS","FORF"], diff_removed ["GM","CANT","GS"], trois décisions « upsert », puis psc_billing_services() = [], psc_day_slots() = [], psc_day_meal() = false. Le handler lui-même n'a pas été exécuté sur la stack.

**Correction proposée.** Comparer des états de même nature : construire $current depuis month_explicit_map()['explicit'] (celui qui a servi à cocher les cases), ou cocher les cases d'après 'declared' et laisser le script de l'écran gérer forfait/unités. Ajouter un test Playwright « enregistrer sans modification sur un enfant au forfait ne change ni les exceptions ni le montant », et un contrôle des exceptions GM/CANT/GS à 0 déjà écrites en production sur des jours au forfait depuis le 27/10/2026.

**Contre-vérification (confirmé).** Le défaut existe tel que décrit : templates/admin-inscriptions.php:91 coche d'après 'explicit' (class-psc-planning.php:669, rythme propre ou exception), alors que includes/class-psc-admin-inscriptions.php:124-139 compare les cases soumises à declared_map(), où psc_resolve_declaration() rend vraies GM/CANT/GS couvertes par le forfait (helpers/planning.php:102, 123-128). Pour chaque retrait, psc_exception_write_decision() calcule base = forfait = vrai, donc 'upsert' d'une exception à 0 (helpers/planning.php:163-170), qui gagne ensuite sur la couverture du forfait : psc_billing_services() renvoie [] et psc_day_meal() faux. Aucun garde-fou en amont : le script de l'écran (admin-inscriptions.php:126-141) ne réagit qu'au changement de la case FORF, le test existant ne couvre pas le forfait et rien n'est listé dans docs/feuille-de-route.md. Le chemin est bien actif depuis cfd7e5a (v5.39.0). La correction proposée est incomplète : comparer à 'explicit' règle l'enregistrement sans modification, mais les bascules unités vers forfait (trois retraits à 0 qui neutralisent le forfait) et forfait vers unité (ajout jugé « bruit » tant que le forfait est encore effectif, puis perdu) restent fausses ; il faut développer l'état soumis par la couverture du forfait et appliquer les retraits avant les ajouts.

<a id="res-02"></a>

### RES-02 — Enfant « cantine sans repas » : un changement de rythme retire son midi des jours verrouillés

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-planning.php:1057-1059`, `includes/class-psc-planning.php:1088-1099`, `includes/class-psc-planning.php:962`, `bin/verify-planning-states.php:78-82`

**Constat.** Dans freeze_locked_and_purge(), la conversion « cantine → midi sans repas » n'est appliquée que pour le service MSR. Pour CANT, la base est calculée sur le rythme brut (vrai si un rythme CANT existe) alors que l'état d'avant vient de declared_map(), où CANT est interdit donc faux pour cet enfant. Les deux diffèrent sur chaque jour verrouillé : une exception CANT=0 est écrite, que psc_cantine_sans_repas_convert() relit ensuite comme un retrait du midi. Cas concret : rythme cantine posé avant que la mairie n'active le statut, puis la famille ajoute ou retire la garderie du même jour de semaine ; les jours déjà transmis (verrouillés) perdent leur « cantine sans repas » (présence et facturation). Le script de vérification des états exclut justement les jours verrouillés.

**Preuve.** class-psc-planning.php:1057 « if ($csr && $svc === psc_midi_sans_repas_code()) { list($base_pats, $base_exc) = psc_cantine_sans_repas_convert(...) » (rien pour CANT) ; :1089 « if ($was !== $base) { » suivi de l'INSERT de l'état d'avant. Simulation en mémoire (copie de la boucle, fonctions pures du plugin) : AVANT {"MSR":true} ; exceptions écrites {"GM":false,"CANT":false} ; APRÈS {"MSR":false}. Témoin sans statut : jour inchangé.

**Correction proposée.** Appliquer la même conversion et la même restriction (service_restricted_for_child) aux deux côtés de la comparaison : ignorer le service restreint du jour dans la boucle, ou calculer « base » par la même fonction que « before ». Étendre bin/verify-planning-states.php aux jours verrouillés d'un enfant au statut.

**Contre-vérification (confirmé).** Confirmé par lecture : dans freeze_locked_and_purge(), la conversion n'est faite que pour MSR (includes/class-psc-planning.php:1057-1059) ; pour CANT la base vient du rythme brut (vrai si un rythme CANT ou un forfait existe) alors que $before vient de declared_map() où CANT est forcé à faux pour l'enfant au statut (class-psc-planning.php:266-268, 1305). Sur chaque jour verrouillé, was (faux) diffère de base (vrai) et une exception CANT=0 est insérée (1088-1099) ; psc_cantine_sans_repas_convert() la relit comme un retrait du midi (helpers/planning.php:204-218), donc MSR passe à faux. Le statut ne réécrit pas les rythmes (Psc_Sans_Repas::set ne touche qu'à psc_sans_repas), le rythme CANT antérieur subsiste donc bien, et weekday_days() couvre toute l'année : tous les jours passés de ce jour de semaine sous statut sont touchés, pas seulement les 48 h à venir. bin/verify-planning-states.php:80-82 exclut effectivement les jours verrouillés. Population réduite (enfants allergiques) mais perte silencieuse de présence et de facturation ; ignorer le service restreint dans la boucle est une correction valable.

<a id="res-04"></a>

### RES-04 — Délai de modification : deux réglages concurrents, et une année créée sans préavis se déverrouille au premier enregistrement du calendrier

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-school-years.php:179-186`, `templates/admin-annees.php:91-92`, `includes/class-psc-admin-school-years.php:167`, `includes/helpers/lock.php:49-54`, `includes/class-psc-admin-config.php:154-155`, `templates/admin-settings.php:136-138`, `includes/class-psc-school-year.php:325-332`, `templates/portal-planning-2.php:338`, `templates/frontend-conversations.php:292`, `documentation/configuration/services-tarifs.md:32-36`

**Constat.** Trois incohérences autour du même réglage. (1) Psc_School_Years::create() insère l'année sans lock_hours ; tant que la valeur est nulle le repli (option, 48 h) s'applique, mais le formulaire du calendrier l'affiche « 0 » et l'enregistre tel quel : le verrou est alors désactivé pour toutes les familles, jours passés compris. (2) Le champ « préavis » des Réglages affiche la valeur de l'année mais écrit l'option psc_lock_hours, ignorée dès que l'année porte une valeur : la modification est sans effet, alors que la documentation mairie désigne cet écran. (3) Des libellés figent une durée : « Verrouillé (48 h) », « une exception à moins de 48 h », et « modifiable jusqu'à la veille 9 h » alors que l'échéance réelle est N heures avant 00:00 du jour. Psc_School_Year::lock_hours() double psc_lock_hours() et n'est appelée nulle part.

**Preuve.** class-psc-school-years.php:179-186 : colonnes insérées = year_key, date_debut, date_fin, statut, created_at, updated_at ; admin-annees.php:91 « value="&lt;?php echo esc_attr((int) $planning_year->lock_hours); ?>" » ; class-psc-admin-school-years.php:167 « $lock = psc_post_int('lock_hours', psc_lock_hours()); » ; lock.php « if ($year && $year->lock_hours !== null) { $h = (int) $year->lock_hours; } » et « if (psc_lock_hours() === 0) return false; » ; class-psc-admin-config.php:155 « update_option('psc_lock_hours', max(0, min(720, $hours))); » ; frontend-conversations.php:292 « modifiable jusqu’à la veille 9 h dans Planning ». Établi par lecture ; je n'ai pas vérifié si une année de production a déjà lock_hours nul.

**Correction proposée.** Une seule source : initialiser lock_hours à la création de l'année (valeur de l'année précédente ou 48), afficher psc_lock_hours() quand la colonne est nulle, retirer le champ des Réglages (ou le faire écrire dans l'année) et corriger la documentation. Remplacer les durées en dur par psc_lock_hours() / psc_lock_message() et supprimer Psc_School_Year::lock_hours().

**Contre-vérification (confirmé).** Les trois volets sont vérifiés. (1) Psc_School_Years::create() n'écrit pas lock_hours (includes/class-psc-school-years.php:179-186, colonne NULL dans migrations/schema.php:75), templates/admin-annees.php:91 affiche (int) NULL = 0, et handle_save_school_year_config() enregistre la valeur postée (class-psc-admin-school-years.php:167, psc_post_int renvoie 0 pour « 0 ») ; psc_is_locked() renvoie alors faux pour tout jour, passé compris (helpers/lock.php:89). Le formulaire porte sur Psc_School_Year::active(), qui retombe sur l'année la plus récente hors période : le cas se présentera à la préparation de la prochaine rentrée, atténué seulement par documentation/configuration/annee-scolaire.md:31 qui demande de renseigner le préavis. (2) Le champ des Réglages affiche psc_lock_hours() mais écrit l'option (templates/admin-settings.php:136-137, class-psc-admin-config.php:154-155), ignorée dès que l'année porte une valeur (lock.php:49-54). (3) Libellés figés présents (portal-planning-2.php:338, frontend-conversations.php:292, admin-annees.php:92) et Psc_School_Year::lock_hours() (class-psc-school-year.php:325) n'a aucun appelant dans le dépôt. Défaut latent mais à fort impact ; aucune décision de la feuille de route ne le couvre.

<a id="res-03"></a>

### RES-03 — Annulation de prestation : réussie mais affichée en erreur, sans notification mairie ni journal, quand la prestation venait d'un ajout ponctuel

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-frontend-inscriptions.php:619-625`, `includes/class-psc-planning.php:741-755`

**Constat.** toggle_exception() renvoie 'removed' quand l'annulation revient à supprimer une exception positive (prestation déclarée par ajout ponctuel : toutes les saisies de Planning-1, boutons « Tout ») et 'added' quand elle écrit un retrait sur un jour du rythme. handle_cancel_absence() ne retient que 'added'. Une prestation ponctuelle est donc bien annulée en base, mais la mairie ne reçoit pas l'e-mail d'absence, rien n'entre au journal d'audit et la famille lit un message d'échec ; si la demande mêle les deux cas, seule la partie « rythme » est notifiée. La documentation mairie annonce une notification systématique. Aucun test ne couvre psc_cancel_absence.

**Preuve.** class-psc-planning.php:741-746 « if ($decision === 'delete') { ... $status = 'removed'; » ; class-psc-frontend-inscriptions.php:620 « if ($r['status'] === 'added') { $cancelled_by_date[$date][] = $service; } » ; :625 « if (!$cancelled_by_date) self::parent_form_redirect('absence_invalid'); ».

**Correction proposée.** Compter l'annulation dès que le statut vaut 'added' ou 'removed' (ou revérifier is_declared() après écriture), puis ajouter un test Playwright sur une prestation ajoutée ponctuellement.

**Contre-vérification (confirmé).** Le cœur du constat est exact : pour une prestation issue d'un ajout ponctuel, psc_exception_write_decision() donne base = faux = cible, donc 'delete' et statut 'removed' (includes/class-psc-planning.php:741-746), que handle_cancel_absence() ignore (includes/class-psc-frontend-inscriptions.php:620) ; la famille est redirigée sur 'absence_invalid' (625, message d'échec dans templates/frontend-portal.php:121) et notify_absence_cancelled() n'est pas appelé, alors que documentation/gestion-quotidienne/annulations-absences.md:15 annonce la notification. Un point est inexact : le journal n'est pas vide, car la capture générique de Psc_Audit (class-psc-audit.php:50-60 et 84-107, registre helpers/audit.php:114) écrit au shutdown une ligne 'planning.annulation' en « succès », mais sans enfant ni dates. Les données restent justes (prestation retirée, non facturée, absente des listes), d'où une gravité ramenée à moyenne : message trompeur et notification manquante. La correction proposée (accepter 'added' ou 'removed', comme toggle_exception_bulk à la ligne 905) est correcte.

<a id="res-05"></a>

### RES-05 — Demande d'inscription : second parent avec l'e-mail du demandeur acceptée au dépôt, impossible à valider, erreur affichée trompeuse

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Feuille de route, pistes du point 5 de l'audit du 27/10/2026 : seul l'ordre validation/assainissement de l'e-mail du second parent y figure ; le blocage de la validation et le message trompeur sont nouveaux.

**Emplacements** : `includes/class-psc-requests.php:407-441`, `includes/class-psc-parents.php:958-961`, `includes/class-psc-requests.php:826-828`, `templates/admin-requests.php:10`

**Constat.** Le formulaire public ne compare pas l'e-mail du second parent à celui du demandeur, alors que la création de la famille le refuse. Une telle demande arrive en modération, mais chaque validation échoue ; handle_approve() écrase toute erreur typée de approve_request() en 'invalid', et la secrétaire lit « Demande introuvable ou déjà traitée. » sans pouvoir corriger le champ depuis l'écran. Elle ne peut que refuser la demande. Le même écrasement masque les autres causes d'échec de validation.

**Preuve.** class-psc-parents.php:958-961 « if ($second_email !== '' && ($second_email === $email || self::email_in_use($second_email))) return new WP_Error('psc_second_parent_email_taken', … » ; class-psc-requests.php:826-827 « if (is_wp_error($result)) { Psc_Admin::redirect_public('psc_requests', 'invalid'); » ; templates/admin-requests.php:10 « Demande introuvable ou déjà traitée. ».

**Correction proposée.** Refuser au dépôt un second e-mail égal à celui du demandeur (même code second_parent_email_taken) et faire remonter le code de l'erreur de approve_request() vers une notice explicite.

**Contre-vérification (confirmé).** Confirmé : submit_second_parent() ne vérifie que Psc_Parents::get_by_email() et ne compare jamais l'adresse à celle du demandeur (includes/class-psc-requests.php:412-424), alors que insert_family() refuse l'égalité (includes/class-psc-parents.php:958-961). handle_approve() réduit toute erreur de approve_request() à 'invalid' (class-psc-requests.php:825-827), affiché « Demande introuvable ou déjà traitée. » (templates/admin-requests.php:10), et l'écran ne propose aucun champ du second parent à corriger ; la validation automatique échoue de même et laisse la demande en attente (class-psc-requests.php:701-716). Le même écrasement masque aussi 'psc_exists' (foyer inactif de même adresse, email_in_use ne filtrant pas active) et 'psc_identity_busy'. La piste de la feuille de route (ligne 92) vise l'ordre d'assainissement, pas ce cas. Gravité ramenée à moyenne : blocage d'une demande avec message trompeur, contournable par refus puis nouvelle saisie, sans perte de données ni enjeu de sécurité ; la correction proposée est adaptée.

<a id="res-06"></a>

### RES-06 — Deux définitions du « jour ouvert » : planning et facturation d'un côté, menus, commande fournisseur et pointage de l'autre

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/helpers/school-calendar.php:19-24`, `includes/class-psc-school-year.php:166-176`, `includes/class-psc-school-year.php:212-219`, `includes/class-psc-school-year.php:235-254`, `includes/class-psc-invoices.php:55`, `includes/class-psc-supplier-orders.php:80`, `includes/class-psc-sidscm.php:419`

**Constat.** Psc_School_Year::is_school_day() (planning, factures) lit les plages de vacances de l'année, la table des jours fériés et les fermetures manuelles, avec repli sur le calendrier importé seulement si rien n'est configuré. psc_is_school_day() / psc_open_days() (menus, commande fournisseur, pointage des intervenants) lit toujours le calendrier importé et les fériés calculés, sans regarder ni les plages ni la table des fériés. Dès que la mairie configure des plages ou modifie un férié, un jour peut être réservable et facturé tout en étant absent de la commande fournisseur et refusé au pointage, ou l'inverse. Avec des plages configurées, une réouverture manuelle d'un jour de vacances n'est pas non plus honorée côté planning, contrairement à la règle métier 7.

**Preuve.** school-calendar.php:20-22 « if (psc_is_weekend($date_str) || psc_is_wednesday($date_str)) return false; if (psc_is_school_vacation($date_str)) return false; if (psc_is_holiday($date_str)) return false; » ; class-psc-school-year.php:167-175 « $ranges = self::vacation_ranges(...); if ($ranges) { ... return false; } // Repli : calendrier scolaire importé » ; :215-218 « if (empty($holidays)) { return psc_is_holiday($date); } return in_array($date, $holidays, true); » ; class-psc-sidscm.php:419 « if (!in_array($date, array_values(psc_open_days($monday)), true)) ». Divergence établie par lecture ; les données de production n'ont pas été consultées (school-calendar.php est hors du périmètre strict, suivi depuis dates.php).

**Correction proposée.** Faire reposer psc_is_school_day() sur Psc_School_Year::is_school_day() (une seule règle), et décider explicitement si une réouverture manuelle l'emporte sur une plage configurée.

**Contre-vérification (confirmé).** La divergence existe : psc_is_school_day() lit le calendrier importé et les fériés calculés (includes/helpers/school-calendar.php:19-24, helpers/dates.php:104-107), Psc_School_Year::day_status() lit les plages de l'année, la table psc_holidays puis les fermetures manuelles (includes/class-psc-school-year.php:166-176, 212-219, 235-254) ; factures et planning passent par la seconde (class-psc-invoices.php:55), commande fournisseur, menus et pointage par la première (class-psc-supplier-orders.php:80, class-psc-sidscm.php:419, 591, 822). Les deux coïncident tant que les plages sont vides et les fériés pré-remplis intacts ; l'écart n'apparaît que si la mairie saisit des plages ou modifie un férié, ce que l'écran et la documentation l'invitent à faire. La référence à la règle 7 est surévaluée : cette règle vise les corrections face à l'import, or les plages sont elles-mêmes une saisie de la mairie, et la réouverture reste honorée quand les plages sont vides. La correction proposée est à encadrer : day_status() ne borne pas aux dates de l'année, et avec des plages configurées une date hors année (été) serait vue ouverte par Psc_School_Year alors que le calendrier importé la ferme, ce qui ferait régresser menus et commandes.

<a id="res-07"></a>

### RES-07 — Planning-2 : l'affichage change après le premier clic (jours verrouillés sans coche, infobulle d'échéance fausse)

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/js/planning-2.js:199`, `assets/js/planning-2.js:207`, `assets/js/planning-2.js:214`, `includes/class-psc-frontend.php:221`, `templates/portal-planning-2.php:308`, `templates/portal-planning-2.php:314`, `templates/portal-planning-2.php:324`, `documentation/familles/planning.md`

**Constat.** Le rendu initial (PHP) et le rendu après chaque action (JS) ne suivent pas la même règle. Le serveur affiche les jours verrouillés avec leur état (coche) et donne à chaque case modifiable sa propre échéance. Le JS, lui, remplace l'état d'un jour verrouillé par 'locked' (glyphe vide : la coche disparaît alors que la prestation reste due) et pose sur toutes les cases modifiables une même infobulle calculée pour la date du jour, donc une échéance déjà dépassée. La documentation familles promet « l'heure limite exacte » en infobulle.

**Preuve.** planning-2.js:199 « if (day.locked) state = 'locked'; » ; :207 « btn.title = day.locked ? t('locked_title') : t('modifiable_until'); » ; class-psc-frontend.php:221 « 'modifiable_until' => psc_lock_message(current_time('Y-m-d')), » ; portal-planning-2.php:314 utilise psc_lock_message($date).

**Correction proposée.** Envoyer l'échéance par jour dans planning_state et conserver l'état déclaré d'un jour verrouillé dans le rendu JS (le verrou devient un attribut, pas un état).

**Contre-vérification (confirmé).** Les deux rendus divergent bien. Le gabarit calcule l'état d'après l'exception ou le rythme même pour un jour verrouillé (templates/portal-planning-2.php:299-303, coche en :324) et donne l'échéance du jour (:314, psc_lock_message($date)), alors que assets/js/planning-2.js:199 force l'état « locked » (glyphe vide en :214, texte lecteur d'écran réduit à « Verrouillé » en :219) et pose en :207 la chaîne unique 'modifiable_until', calculée pour la date du jour (includes/class-psc-frontend.php:221), soit une échéance passée de 48 h (includes/helpers/lock.php:78-82). Ce rendu JS s'applique après chaque clic, changement de mois ou d'enfant (applyState). Nuance : la case verrouillée déclarée garde un fond gris et aria-pressed (assets/css/portal.css:2143-2149), donc l'information ne passe plus que par la couleur, ce qui est aussi un écart RGAA. Rien dans docs/feuille-de-route.md ni AGENTS.md n'en fait un choix assumé, et documentation/familles/planning.md:34 promet l'heure limite exacte. La correction proposée est adaptée.

<a id="res-08"></a>

### RES-08 — Planning-2 : colonnes Cantine / Cantine sans repas choisies d'après le statut du jour courant et non du mois affiché

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `templates/portal-planning-2.php:192`, `templates/portal-planning-2.php:204`, `templates/portal-planning-2.php:259`, `templates/portal-planning-2.php:278`, `templates/portal-planning-2.php:306`, `assets/js/planning-2.js:90-97`, `assets/js/planning-2.js:150-152`, `includes/class-psc-planning.php:1303-1308`, `templates/admin-children.php:124`

**Constat.** Le statut « cantine sans repas » est daté (date de début libre côté mairie) et la restriction serveur s'applique jour par jour. L'écran, lui, masque la colonne Cantine ou la colonne Cantine sans repas selon le statut de l'enfant aujourd'hui. Pour un mois antérieur au statut, ou un statut à date future, les repas réellement déclarés (et facturés) sont dans une colonne masquée, et les cases de la colonne affichée apparaissent fermées. La documentation familles dit pourtant que « les jours précédents restent des repas de cantine ».

**Preuve.** class-psc-planning.php:1303-1308 : service_restricted_for_child($child_id, $svc, $date) décide par date ; portal-planning-2.php:192, 204, 259, 278, 306 conditionnent les colonnes à $psc_active_sans_repas ; planning-2.js:90-97 et 150-152 à child.cantine_sans_repas.

**Correction proposée.** Décider des colonnes d'après les jours du mois affiché (afficher les deux quand le mois est à cheval), à partir des indicateurs 'closed' déjà fournis par jour.

**Contre-vérification (confirmé).** Le statut porté par l'enfant est celui d'aujourd'hui (includes/class-psc-sans-repas.php:96-103, repris dans includes/class-psc-frontend-inscriptions.php:197), alors que month_state() ferme et convertit jour par jour (includes/class-psc-planning.php:377-393 et :437, service_restricted_for_child en :1303-1308). Le gabarit masque CANT ou MSR d'après ce seul statut du jour (templates/portal-planning-2.php:75, 259, 278, 306) et le JS fait de même (assets/js/planning-2.js:90-97). Pour un mois antérieur au statut, les repas déclarés sont donc dans la colonne masquée et la colonne affichée est fermée et vide ; pour un statut à date future (date libre, templates/admin-children.php:124), les jours après la date apparaissent fermés et la famille ne peut plus les ajuster avant la bascule. La documentation dit l'inverse (documentation/familles/planning.md:38) et aucune décision de la feuille de route ne couvre ce choix d'affichage. Réserve sur la correction : la grille du rythme (lignes 192, 204, 209 et planning-2.js:150-152) est cohérente avec le serveur, qui applique le statut du jour au rythme (class-psc-planning.php:1293-1296) ; seule la grille des exceptions est à revoir, libellé et prix « Forfait sans repas » de l'en-tête compris.

<a id="res-09"></a>

### RES-09 — Planning-1 : cocher une unité sur un jour au forfait vide la journée ; cases actives alors que le serveur refuse

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Feuille de route CM-02 (faut-il garder deux écrans de planning ?) : la question est ouverte, ce défaut de Planning-1 est un élément nouveau.

**Emplacements** : `assets/js/frontend.js:208`, `assets/js/frontend.js:255-261`, `templates/portal-planning-1.php:173`, `templates/portal-planning-1.php:177`, `includes/class-psc-frontend-inscriptions.php:114-119`

**Constat.** Sur un jour couvert par le rythme forfait, Planning-1 affiche les unités décochées. Cocher une unité (garderie matin par exemple) ne change rien côté serveur (l'unité est déjà couverte), mais la cascade JS de conflits décoche ensuite le forfait en écrivant FORF=0 : la journée entière est perdue alors que le parent voulait ajouter une prestation. Par ailleurs les cases cochées d'un enfant sans attestation d'assurance restent actives alors que le serveur refuse toute écriture pour cet enfant.

**Preuve.** portal-planning-1.php:173 « $checked = !empty($cell['explicit']); » ; :177 « $cell_disabled = $cell_locked || $service_closed || ($assurance_missing && !$checked); » ; frontend.js:255-261 : pour chaque service en conflit, envoi de « checked: '0' ». Scénario établi par lecture, non exécuté.

**Correction proposée.** Si Planning-1 est conservé : cocher les cases d'après l'état effectif ou ne pas déclencher la cascade quand le serveur répond sans changement ; aligner l'état désactivé sur le contrôle d'assurance.

**Contre-vérification (confirmé).** Établi par lecture, non exécuté. Sur un jour au rythme forfait, Planning-1 coche FORF et laisse les unités décochées et actives (templates/portal-planning-1.php:173, 177 ; convention de month_explicit_map, includes/class-psc-planning.php:620-626). Cocher GM place FORF dans siblingsToUncheck (assets/js/frontend.js:205-213) ; le serveur traite GM=1 comme un non-changement (includes/helpers/planning.php:165-170 : base vraie via le forfait, décision « delete », statut « removed » donc succès), puis la cascade envoie quand même FORF=0 (frontend.js:255-262), décision « upsert » d'un retrait du forfait : la journée entière n'est plus déclarée, GM compris. Second volet exact aussi : les cases cochées d'un enfant sans assurance restent actives (portal-planning-1.php:177) alors que toute écriture est refusée (includes/class-psc-frontend-inscriptions.php:114-119) ; en outre applyExplicitState réactive les cases sans tenir compte de l'assurance (frontend.js:76). La correction proposée convient ; le plus sûr est de ne lancer la cascade que si la réponse indique un changement, ou d'envoyer d'abord le retrait du forfait.

<a id="res-15"></a>

### RES-15 — Règle de résolution du planning recopiée dans six fonctions et deux lectures du calendrier d'ouverture

**Gravité** : moyenne · **Catégorie** : redondance · **Effort** : L · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Feuille de route PRA-16 et point 5 de l'audit du 27/10/2026 traitent la longueur de toggle_exception / toggle_pattern, pas cette duplication.

**Emplacements** : `includes/class-psc-planning.php:57`, `includes/class-psc-planning.php:222`, `includes/class-psc-planning.php:350`, `includes/class-psc-planning.php:628`, `includes/class-psc-planning.php:841`, `includes/class-psc-planning.php:1032`, `includes/class-psc-planning.php:99`, `includes/class-psc-planning.php:288`

**Constat.** is_declared(), declared_map(), month_state(), month_explicit_map(), exception_decision() et freeze_locked_and_purge() refont chacune la même séquence : conversion « cantine sans repas », restriction de service, appel de psc_resolve_declaration() avec le créneau du midi. Les copies ont déjà divergé : c'est l'origine du défaut de gel des jours verrouillés et de l'écart explicite/effectif de la correction mairie. day_open() et open_map() calculent en outre la même ouverture avec deux caches distincts.

**Preuve.** psc_cantine_sans_repas_convert() est appelée aux lignes 79, 261, 379, 650, 866 et 1058 de class-psc-planning.php, chaque fois suivie d'un appel propre à psc_resolve_declaration() ; la copie de la ligne 1057 ne convertit que pour MSR.

**Correction proposée.** Extraire une fonction interne unique « état d'un jour pour un enfant » (rythmes, exceptions, statut, ouverture en entrée ; explicite et effectif en sortie) et y ramener les six appelants ; unifier day_open() sur open_map().

**Contre-vérification (confirmé).** Les lignes citées sont exactes : psc_cantine_sans_repas_convert() est appelée en includes/class-psc-planning.php:79, 261, 379, 650, 866 et 1058, chaque fois suivie d'un psc_resolve_declaration() propre, et la copie de freeze_locked_and_purge() ne convertit que pour MSR (:1057) en ne lisant l'exception que si l'enfant est sans repas (:1063). Nuance : l'arbitrage lui-même est déjà unique (psc_resolve_declaration, helpers/planning.php) ; ce qui est recopié est la préparation (rythme, exceptions, conversion, restriction, créneau du midi). Seules quatre fonctions de lecture (is_declared, declared_map, month_state, month_explicit_map) font la séquence complète ; exception_decision() et freeze_locked_and_purge() calculent un état « sans l'exception du triplet », ouverture forcée à vrai (:872, :1066-1068), sans contrôle de restriction. day_open() (:99-123) et open_map() (:288-342) calculent bien la même ouverture avec deux caches, et ils divergent déjà : flush_cache() (:1247-1251) vide svc_closed_cache mais pas le cache statique de day_open() (:100). Je n'ai pas pu vérifier dans ce lot que ces copies sont l'origine des deux autres défauts cités ; rien dans docs/feuille-de-route.md ni docs/contrats-planning.md n'en fait un choix assumé. La correction est pertinente, mais la fonction unique devra accepter un mode « sans exception du triplet, ouverture ignorée » pour les deux écritures, et être prouvée par bin/verify-planning-states.php et bin/verify-channel-contracts.php.

<a id="res-10"></a>

### RES-10 — Planning-1 n'est atteint que par le raccourci de la messagerie, qui alimente le compteur censé mesurer son usage

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Feuille de route CM-02 : la décision reste ouverte ; le biais du compteur et l'absence de bascule depuis Planning-2 sont nouveaux.

**Emplacements** : `templates/frontend-conversations.php:28`, `templates/frontend-conversations.php:290`, `templates/portal-dashboard.php:30`, `includes/class-psc-frontend.php:369-371`, `templates/portal-planning-2.php:29`, `docs/feuille-de-route.md:46`

**Constat.** Le tableau de bord envoie vers Planning-2 dès qu'il existe, mais le raccourci « Annuler un repas » de la messagerie prend la première variante, soit Planning-1 (l'écran sans lien de menu). Chaque passage incrémente planning_v1_url, le compteur destiné à savoir si des familles utilisent encore l'ancien écran : la mesure est donc faussée par un lien du plugin. La feuille de route affirme que Planning-1 est accessible « depuis la bascule de Planning-2 » ; cette bascule n'existe que dans l'autre sens (la variable $psc_show_both de Planning-2 n'est pas utilisée).

**Preuve.** frontend-conversations.php:28 « $planning_tab = $planning_variants ? $planning_variants[0] : 'cantine'; » avec psc_planning_variants() = array('cantine', 'cantine2') ; portal-dashboard.php:30 « isset($psc_portal_tabs['cantine2']) ? 'cantine2' : 'cantine' » ; class-psc-frontend.php:369-370 « if ($requested === 'cantine' && $tab === 'cantine') { psc_record_legacy_usage('planning_v1_url'); ».

**Correction proposée.** Faire pointer le raccourci vers la même variante que le tableau de bord, remettre le compteur à zéro, puis trancher CM-02 sur une mesure propre.

**Contre-vérification (confirmé).** Le raccourci « Annuler un repas » prend $planning_variants[0], soit 'cantine' (templates/frontend-conversations.php:27-28, lien en :290 ; includes/helpers/settings.php:151), alors que le tableau de bord préfère 'cantine2' (templates/portal-dashboard.php:30). Chaque arrivée par ce lien passe par resolve_active_tab() et incrémente planning_v1_url (includes/class-psc-frontend.php:369-371). Une recherche sur tout le dépôt ne trouve aucun autre lien vers psc_tab=cantine hors la navigation interne de Planning-1 (templates/portal-planning-1.php:23-24), et $psc_show_both n'est jamais utilisé dans Planning-2 (templates/portal-planning-2.php:29) : la bascule n'existe que de Planning-1 vers Planning-2, contrairement à docs/feuille-de-route.md:46 et au commentaire de class-psc-frontend.php:274-276. Gravité ramenée à basse : aucune donnée n'est altérée, l'effet est une mesure faussée et une orientation des familles vers l'ancien écran (celui du défaut reservations-9). La correction proposée est correcte.

<a id="res-11"></a>

### RES-11 — Formulaire public : un enfant ajouté après des retraits peut être ignoré sans message

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/js/guest.js:4`, `assets/js/guest.js:191`, `assets/js/guest.js:222`, `includes/class-psc-requests.php:457`

**Constat.** Le script numérote chaque ligne d'enfant avec un compteur qui ne redescend jamais, alors que le serveur ne lit que les index 0 à 4. Après quelques ajouts et retraits de lignes, un enfant porte un index 5 ou plus : il est affiché et saisi, mais absent de la demande enregistrée, sans erreur.

**Preuve.** guest.js:4 « var MAX_CHILDREN = 5; », :191 « var next = 1; », :222 « var idx = next++; » ; class-psc-requests.php:457 « for ($i = 0; $i &lt; self::MAX_CHILDREN; $i++) { ».

**Correction proposée.** Réutiliser le premier index libre côté JS, ou parcourir côté serveur les clés reçues en les plafonnant à cinq enfants.

**Contre-vérification (confirmé).** Une seule ligne est rendue par le serveur, à l'index 0 (templates/guest-request.php:126) ; le JS numérote ensuite avec un compteur qui ne redescend jamais (assets/js/guest.js:191 et :222) et ne plafonne que le nombre de lignes présentes (:202, :220). Le serveur ne lit que les index 0 à 4 (includes/class-psc-requests.php:457) : un enfant à l'index 5 ou plus est ignoré, et la demande passe sans erreur dès qu'un autre enfant est lu (need_child seulement si aucun, :492). Gravité ramenée à basse : il faut cinq clics sur « Ajouter » dans la même session (famille de cinq enfants qui retire puis rajoute une ligne, ou plusieurs allers-retours), cas rare même si la perte est silencieuse. Les deux corrections proposées conviennent ; réutiliser le premier index libre côté JS est la plus simple.

<a id="res-12"></a>

### RES-12 — Téléphone : le contrôle du navigateur refuse le format annoncé dans l'aide et accepté par le serveur

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : CPT-07.

**Emplacements** : `includes/helpers/request.php:81-84`, `includes/helpers/request.php:103-105`, `templates/guest-request.php:64`, `templates/guest-request.php:112`, `templates/portal-habilitations.php:78`, `templates/portal-profil.php:39`, `templates/portal-profil.php:43`, `templates/portal-profil.php:251`

**Constat.** Le motif HTML des champs téléphone n'admet aucun espace après « +33 » : « +33 6 12 34 56 78 », donné en exemple dans l'aide du champ, est bloqué par le navigateur alors que psc_valid_phone() l'accepte (de même « 0033… » et les parenthèses).

**Preuve.** request.php:103-105 : psc_tel_pattern() renvoie « (?:\+33|0)[1-9](?:[ .-]?[0-9]{2}){4} » ; title des champs « Format attendu : 06 12 34 56 78 ou +33 6 12 34 56 78. ». Test du motif hors dépôt : « +33 6 12 34 56 78 » rejeté par le motif client, accepté par la règle serveur.

**Correction proposée.** Dériver le motif client de la règle serveur (séparateur facultatif après l'indicatif), ou normaliser avant validation.

**Contre-vérification (confirmé).** Confirmé en partie seulement : l'écart entre le motif client et la règle serveur existe, mais l'effet décrit est faux sur les navigateurs actuels. Le motif de includes/helpers/request.php:103-105 n'admet ni espace après « +33 », ni « 0033 », ni parenthèses, alors que psc_valid_phone() les accepte (:81-84) et que l'aide annonce « +33 6 12 34 56 78 » (templates/portal-habilitations.php:78, templates/guest-request.php:64 et :112, templates/portal-profil.php:39, 43, 251). Mais l'attribut pattern est compilé avec le drapeau « v » depuis 2023 (Chrome 112, Firefox 116, Safari 17), sous lequel « [ .-] » est une erreur de syntaxe : le motif est alors ignoré. Vérifié hors dépôt dans le Chromium 156 de Playwright : « +33 6 12 34 56 78 » et même « abc » passent le contrôle du navigateur, avec l'erreur console « Invalid character in character class ». Le blocage décrit ne survient donc que sur les navigateurs anciens (iOS 16 et antérieurs par exemple) ; ailleurs le défaut réel est un contrôle client inopérant, le serveur restant seul juge. La correction proposée est incomplète : il faut aussi échapper le tiret (« [ .\-] »), sinon le nouveau motif restera ignoré.

<a id="res-13"></a>

### RES-13 — Dépôt d'une demande : échec d'enregistrement non détecté, e-mail de confirmation envoyé quand même

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-requests.php:612-613`

**Constat.** Le résultat de l'insertion de la demande n'est pas contrôlé. Si elle échoue, le demandeur reçoit un lien de confirmation portant l'identifiant 0 et lit que sa demande est prise en compte, alors que rien n'est enregistré.

**Preuve.** class-psc-requests.php:612 « $wpdb->insert(psc_table('requests'), $data); » sans test du retour avant l'envoi de l'e-mail.

**Correction proposée.** Tester le retour de l'insertion ; en cas d'échec, rediriger vers une notice d'erreur sans envoyer d'e-mail.

**Contre-vérification (confirmé).** Le défaut existe tel que décrit : includes/class-psc-requests.php:612-613 appelle « $wpdb->insert(psc_table('requests'), $data); » puis lit insert_id sans tester le retour, et l'e-mail part à la ligne 637 ; l'appelant handle_submit() (:295-297) redirige ensuite sans condition vers « request_sent ». Aucun contrôle en amont ne compense : submit_record() ne valide que le chiffrement de l'IBAN, et la feuille de route (P2-02, docs/feuille-de-route.md:71) ne couvre que la validation des demandes et le planning, pas le dépôt. Conséquence aggravante non relevée : avec psc_req=0, maybe_verify() sort dès la ligne 645 (empty('0')), donc le lien ne produit même pas de message d'erreur, et un mandat SEPA portant la RUM de l'identifiant 0 est joint (:622-631). Je baisse la gravité à basse car le déclencheur est rare (panne SQL, ou valeur plus longue que sa colonne : l'e-mail n'est pas tronqué alors que la colonne est VARCHAR(191), schema.php:198 — rejet par wpdb supposé d'après le comportement connu de WordPress, non rejoué ici). La correction proposée est juste mais doit aussi sauter la génération du mandat et prévoir un code psc_msg d'erreur annoncé à l'écran.

<a id="res-14"></a>

### RES-14 — Validation automatique d'une demande absente du journal d'audit

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-requests.php:705-706`, `includes/class-psc-requests.php:830`

**Constat.** La validation manuelle écrit une entrée « demande.validation » au journal ; la validation automatique (après confirmation de l'e-mail, réglage activé) appelle le même traitement sans rien journaliser. Seule la création de famille apparaît, sans trace de la demande d'origine.

**Preuve.** class-psc-requests.php:830 « Psc_Audit::log('demande.validation', array( » dans handle_approve() ; aucun appel équivalent autour de :705-706 « if (!is_wp_error($result)) { » dans maybe_verify().

**Correction proposée.** Journaliser dans approve_request() (auteur « système » pour la validation automatique) plutôt que dans le seul handler manuel.

**Contre-vérification (confirmé).** Confirmé : le seul « Psc_Audit::log('demande.validation' » est dans handle_approve() (includes/class-psc-requests.php:830) ; approve_request() (:861-918) et la branche automatique de maybe_verify() (:701-712) n'écrivent rien. La capture générique ne rattrape pas ce cas : Psc_Audit::capture_generic() ne traite que les POST portant une action psc_\* sur admin_init (includes/class-psc-audit.php:50-53), alors que maybe_verify() est un GET accroché à init (class-psc-requests.php:26). Il ne reste que « famille.creation » (includes/class-psc-parents.php:1015), et seulement si le foyer est nouveau ; la création des enfants n'a alors aucune trace. Gravité ramenée à basse : la validation automatique est désactivée par défaut (includes/helpers/settings.php:74-76) et il s'agit d'un trou de traçabilité, sans perte ni exposition de données ; le point P1-11 de la feuille de route (ligne 67) n'évoque la couverture métier qu'en termes généraux. La correction est bonne à deux conditions : journaliser après le COMMIT (sinon la ligne suit un rollback) et passer un acteur explicite, car aucune session n'est ouverte au moment de l'appel (open_session vient après, :708).

<a id="res-16"></a>

### RES-16 — sibling_summary() n'a plus d'appelant en production : les scripts de vérification contrôlent un calcul que le portail n'utilise pas

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-planning.php:486`, `includes/class-psc-planning.php:520-521`, `includes/class-psc-planning.php:596`, `bin/verify-billing-rule.php:133`, `bin/verify-dated-tariffs.php:115`, `docs/contrats-planning.md`

**Constat.** Psc_Planning::sibling_summary() n'est appelée que par deux scripts de vérification ; le portail passe par year_summary(), qui compte un « jour » avec un prédicat différent. Les contrôles de règle de facturation et de tarifs datés valident donc une fonction morte, et docs/contrats-planning.md la présente encore comme le canal du portail.

**Preuve.** Recherche de « sibling_summary( » : seuls appelants bin/verify-billing-rule.php:133 et bin/verify-dated-tariffs.php:115. Prédicats : jour facturé (billed_day) aux lignes 520-521, « in_array(true, $declared, true) » à la ligne 596.

**Correction proposée.** Faire porter les deux scripts sur year_summary() (ou sur le calcul des factures), supprimer sibling_summary() et mettre à jour docs/contrats-planning.md.

**Contre-vérification (confirmé).** La recherche de « sibling_summary » sur tout le dépôt (PHP, JS, templates, tests, bin, docs) ne trouve que la définition (includes/class-psc-planning.php:486), bin/verify-billing-rule.php:133, bin/verify-dated-tariffs.php:115 et docs/contrats-planning.md:16 ; aucun appel dynamique ni chaîne de callback. Le portail passe par year_summary() (includes/class-psc-frontend.php:722, includes/class-psc-frontend-inscriptions.php:160 et 546). Les prédicats diffèrent bien : jour retenu si billed_day() facture quelque chose (:520-521) contre « in_array(true, $declared, true) » (:596). Je baisse la gravité à basse : les deux fonctions tirent leurs montants de la même chaîne declared_map() + billed_day(), les scripts ne comparent que le montant du mois, et year_summary() est exercée par tests/planning-2.spec.ts:234 ; l'écart ne porte que sur le compte de jours dans un cas limite (forfait déclaré dont tous les créneaux sont retirés, compté 0 € par year_summary). La correction proposée est correcte ; docs/contrats-planning.md:16 cite les deux fonctions et doit être mise à jour en même temps.

<a id="res-17"></a>

### RES-17 — Justificatif d'assurance et personnes autorisées dans la demande : chaîne sans écrivain depuis septembre 2026

**Gravité** : basse · **Catégorie** : code mort · **Effort** : M · **Contre-vérification** : non faite

**Recoupe** : FAM-14.

**Emplacements** : `includes/class-psc-requests.php:184-186`, `includes/class-psc-requests.php:193-198`, `includes/class-psc-requests.php:208-228`, `includes/class-psc-requests.php:487`, `includes/class-psc-requests.php:1040-1055`, `templates/admin-requests.php:126-131`, `templates/frontend-guest.php:23`, `templates/frontend-guest.php:30-35`, `templates/guest-request.php:37`, `includes/class-psc-frontend.php:571-576`, `documentation/gestion-quotidienne/moderation-inscriptions.md:14`, `documentation/gestion-quotidienne/moderation-inscriptions.md:21`

**Constat.** Le formulaire public ne collecte plus ni l'attestation d'assurance (commit 92c4a4b, 10/09/2026) ni les personnes autorisées (commit f4a7b16, 08/09/2026). Restent sans alimentation : lecture et promotion de ces données à la validation, téléchargement du justificatif en attente, colonne « Assurance » de la modération, sept notices jamais émises sur cette page, entrées mortes du contexte d'erreur, enctype multipart sans champ fichier, un bloc de commentaire orphelin. La documentation mairie décrit encore le contrôle de l'assurance et un bandeau « Reporter les allergies sur les fiches » introuvable dans le code.

**Preuve.** class-psc-requests.php:487 « 'personnes_autorisees' => array(), » ; recherche de « Reporter les allergies » dans includes/ et templates/ : aucun résultat ; templates/frontend-guest.php:30-35 : notices 'pickup_person_incomplete', 'assurance_partial', 'assurance_upload_failed', 'assurance_required', 'assurance_too_large', 'assurance_invalid_type'. Seules des demandes en attente antérieures au 10/09/2026 peuvent encore porter ces champs (purge au plus tard vers le 09/03/2027).

**Correction proposée.** Vérifier qu'aucune demande en attente ne porte encore ces champs, puis retirer la chaîne et corriger moderation-inscriptions.md.

<a id="res-18"></a>

### RES-18 — Fonctions, données d'état et variables calculées mais jamais lues

**Gravité** : basse · **Catégorie** : code mort · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/planning.php:238`, `tests/unit/run.php:353-354`, `includes/class-psc-planning.php:394`, `includes/class-psc-planning.php:410-430`, `includes/class-psc-planning.php:438`, `includes/class-psc-frontend.php:723`, `includes/class-psc-frontend.php:763-768`, `templates/portal-planning-2.php:38`, `templates/portal-planning-2.php:44-47`, `templates/portal-planning-2.php:62-70`, `templates/portal-planning-2.php:98`, `templates/portal-planning-2.php:100`, `templates/portal-planning-1.php:88`, `templates/portal-planning-1.php:191`

**Constat.** psc_is_declared() n'a aucun appelant ; psc_forfait_covers() n'est appelée que par les tests unitaires. Le prix par cellule de month_state(), les clés de démarrage de Planning-2 (year_end_label, per_child, month_days, month_amount, year_days), plusieurs variables de gabarit et l'attribut data-price ne sont lus par aucun script. Le portail calcule aussi un declared_map complet ($psc_planning_data['declared']) à chaque affichage sans l'utiliser, et deux branches if/else de month_state() sont identiques.

**Preuve.** Comptage des appels hors définition : psc_is_declared prod=0, bin/tests=0 ; psc_forfait_covers prod=0, seuls tests/unit/run.php:353-354 ; class-psc-planning.php:410-430 : deux branches au contenu identique.

**Correction proposée.** Supprimer ces éléments, en commençant par le declared_map inutile du portail (requêtes évitées à chaque affichage).

<a id="res-19"></a>

### RES-19 — Journal du planning inexact et remise à zéro du mois hors transaction

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-inscriptions.php:369-373`, `includes/class-psc-frontend-inscriptions.php:412`, `includes/class-psc-frontend-inscriptions.php:235-244`, `includes/class-psc-frontend-inscriptions.php:255-259`, `includes/class-psc-planning.php:1162-1185`

**Constat.** L'action groupée journalise le nombre de dates demandées et non celles réellement modifiées (jours verrouillés ou fermés compris) ; le changement de rythme est journalisé même quand le résultat vaut « inchangé ». ajax_month() et default_month() répètent le même repli de mois. reset_month_exceptions() supprime les exceptions sans la transaction ni le verrou enfant utilisés par les autres écritures du planning.

**Preuve.** class-psc-frontend-inscriptions.php:369-373 : meta construite sur count($dates) ; :412 : Psc_Audit::log('planning.rythme_modifie', …) sans test du statut ; class-psc-planning.php:956 « return array('status' => 'unchanged'); ».

**Correction proposée.** Journaliser le nombre de jours appliqués, ne rien journaliser sur « inchangé », factoriser le repli de mois, et passer reset_month_exceptions() par le même cadre transactionnel.

<a id="res-20"></a>

### RES-20 — Formulaire public et modération : textes d'aide et contrôles qui ne correspondent pas à ce qui est demandé

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/guest-request.php:121`, `templates/frontend-guest.php:57`, `templates/admin-requests.php:106`

**Constat.** L'aide de l'étape Enfants annonce « nom, prénom », des allergies et un rythme habituel, alors que quatre champs sont obligatoires et qu'aucune allergie ni aucun rythme ne se saisit à cette étape. Deux codes d'erreur d'allergie restent listés sans notice associée. En modération, la classe se corrige en texte libre alors que tous les autres écrans imposent la liste des classes.

**Preuve.** guest-request.php:121 « Renseignez au moins un enfant (nom, prénom). Vous pouvez préciser un régime alimentaire, des allergies et le rythme habituel prévu. » ; frontend-guest.php:57 : 'child_allergy_required', 'child_allergy_consent_required' ; class-psc-admin-familles.php:48-49 et class-psc-frontend-enfants.php:132-133 filtrent la classe par Psc_School_Years::classe_options().

**Correction proposée.** Réécrire l'aide d'après les champs réellement requis, retirer les codes sans notice, et remplacer le champ classe de la modération par la liste déroulante commune.
