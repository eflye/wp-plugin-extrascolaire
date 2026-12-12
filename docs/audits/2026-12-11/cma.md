# Audit du 11/12/2026 — Commentaires — includes (admin à frontend)

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Les 33 fichiers du périmètre (10 964 lignes) ont été lus en entier ; l'extraction par script donne 637 commentaires (313 blocs PHPDoc, 241 groupes « // », 83 blocs « /\* \*/ ») sur environ 2 425 lignes, soit 22 % du code. 64 sont de l'outillage à conserver (37 « translators: », 27 « phpcs:ignore »). Le fond est sain : la grande majorité explique un pourquoi (décision de la mairie, piège WordPress, référence d'audit SEC/RGPD/PRA), il n'y a ni code désactivé ni TODO/FIXME, et les fichiers récents (menus fournisseur, maintenance, envois, versions de documents, profil) sont exemplaires. Deux dérives ressortent : environ 30 commentaires (5 %) sont faux ou périmés, presque tous hérités du découpage de Psc_Admin / Psc_Frontend et de la réorganisation du menu, dont deux qui contredisent une règle métier (suppression des factures envoyées, revue des assurances) ; et environ 90 commentaires (14 %) sont superflus (26 bannières de section, paraphrases, mentions d'historique, renvois à des documents de conception absents du dépôt). Les cinq fichiers les plus chargés sont class-psc-admin.php (66 commentaires, 287 lignes), class-psc-frontend.php (64, 223), class-psc-conversations.php (58, 160), class-psc-audit.php (49, 232) et class-psc-admin-familles.php (40, 132). Non couvert : les gabarits, le JS et le CSS appelés par ces classes (hors périmètre), et aucun test ni PHPStan n'a été lancé ; les constats reposent sur la lecture et sur des grep dans tout le dépôt.

## Constats retenus (33)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [CMA-01](#cma-01) | haute | commentaire | S | non vérifié | Le PHPDoc de handle_delete_invoices() affirme qu'un mois déjà envoyé peut être effacé |
| [CMA-02](#cma-02) | haute | commentaire | S | non vérifié | handle_download_assurance() : « aucune validation/rejet n'existe pour l'instant » alors que la revue manuelle est en service |
| [CMA-03](#cma-03) | moyenne | commentaire | S | non vérifié | PHPDoc de Psc_Admin::menu() : décrit le menu d'avant le 24/10/2026 (6 sections, « À traiter », « Configuration », CSS dans admin.css) |
| [CMA-04](#cma-04) | moyenne | commentaire | S | non vérifié | Trois PHPDoc orphelins, détachés de la fonction qu'ils décrivent |
| [CMA-05](#cma-05) | moyenne | commentaire | S | non vérifié | notice_db_constraints() et constraint_label() : types de contrainte annoncés « fk \| check », le type « unique » est aussi traité |
| [CMA-06](#cma-06) | moyenne | commentaire | S | non vérifié | Journal d'audit dit réservé aux « administrateurs seulement » alors que psc_view_audit s'attribue à tout agent |
| [CMA-07](#cma-07) | moyenne | commentaire | S | non vérifié | Commentaire « translators » faux sur le message de dépassement de l'export ODS |
| [CMA-08](#cma-08) | moyenne | commentaire | S | non vérifié | handle_close_school_day() : le PHPDoc annonce « la suppression des inscriptions », rien n'est supprimé |
| [CMA-09](#cma-09) | moyenne | commentaire | S | non vérifié | Renvois vers Psc_Admin et Psc_Frontend pour des méthodes parties dans les classes de domaine |
| [CMA-10](#cma-10) | moyenne | commentaire | S | non vérifié | Psc_Assurances::has_valid() renvoie à ajax_toggle(), qui est le pointage des intervenants |
| [CMA-11](#cma-11) | moyenne | commentaire | S | non vérifié | Psc_Assurances::map_for() cite « reg_map() ci-dessus » et « l'ancienne table child_assurances », qui n'existent plus |
| [CMA-12](#cma-12) | moyenne | commentaire | S | non vérifié | upsert_row() : « N'écrit QUE les colonnes assurance_\* […] ne touche jamais […] statut », alors que la branche INSERT crée une inscription |
| [CMA-13](#cma-13) | moyenne | commentaire | S | non vérifié | En-tête de Psc_Audit : la classe ne porterait « pas encore l'instrumentation » |
| [CMA-14](#cma-14) | moyenne | commentaire | S | non vérifié | store_attachment() : « seul Psc_Conversations_Frontend::handle_download_attachment() y donne accès » |
| [CMA-15](#cma-15) | moyenne | commentaire | S | non vérifié | Bannière « Pièce jointe (un document par message, famille ou mairie) » : la mairie ne peut pas joindre de document |
| [CMA-16](#cma-16) | moyenne | commentaire | S | non vérifié | Psc_Envois : la liste des types d'envoi du @param et de l'en-tête est incomplète |
| [CMA-17](#cma-17) | moyenne | commentaire | S | non vérifié | Ajout d'une personne autorisée : « Même nonce que modification/retrait », le retrait a son propre nonce |
| [CMA-18](#cma-18) | moyenne | commentaire | S | non vérifié | Réinscription : état « non_reinscrit » lu par « Psc_Admin », ni l'un ni l'autre n'existent |
| [CMA-19](#cma-19) | moyenne | commentaire | S | non vérifié | « Verrou de 48 h » écrit en dur dans trois commentaires alors que le délai est un réglage |
| [CMA-20](#cma-20) | moyenne | commentaire | S | non vérifié | Alerte alimentaire : le commentaire dit « signal minimal (nouveau ou modifié) », le code ne notifie qu'à la première activation |
| [CMA-21](#cma-21) | moyenne | commentaire | S | non vérifié | Modèle « Signalement alimentation » : l'aide affichée à la mairie annonce « la description saisie par la famille », qui n'existe plus |
| [CMA-22](#cma-22) | basse | commentaire | S | non vérifié | Renvois à des documents de conception absents du dépôt (« réorganisation du menu, §N », « tâche de refonte messagerie », « cahier des charges », « étape N », « handoff », « cf. README ») |
| [CMA-23](#cma-23) | basse | commentaire | S | non vérifié | class-psc-admin.php : environ 10 commentaires superflus sur 66 (15 %) — bannières de section et récits d'historique |
| [CMA-24](#cma-24) | basse | commentaire | S | non vérifié | class-psc-conversations.php : environ 11 commentaires superflus sur 58 (19 %) — sept bannières et des PHPDoc qui répètent le nom de la méthode |
| [CMA-25](#cma-25) | basse | commentaire | S | non vérifié | class-psc-audit.php : environ 8 commentaires superflus sur 49 (16 %) — bannières, numéros d'étape, renvoi sans objet |
| [CMA-26](#cma-26) | basse | commentaire | S | non vérifié | class-psc-frontend.php : environ 7 commentaires superflus sur 64 (11 %) — bannières « v2 », doublons, mentions « inchangé » |
| [CMA-27](#cma-27) | basse | commentaire | S | non vérifié | class-psc-frontend-inscriptions.php : environ 7 commentaires superflus sur 35 (20 %) — bannières (dont une faute), paraphrases |
| [CMA-28](#cma-28) | basse | commentaire | S | non vérifié | class-psc-admin-config.php : 6 commentaires superflus sur 22 (27 %) — PHPDoc qui énumèrent les champs, doublon, pierre tombale |
| [CMA-29](#cma-29) | basse | commentaire | S | non vérifié | class-psc-admin-calendar-v2.php : environ 7 commentaires superflus sur 18 (39 %) — bannières, « Idem » sans antécédent, en-tête historique |
| [CMA-30](#cma-30) | basse | commentaire | S | non vérifié | class-psc-email-templates.php : 6 commentaires superflus sur 16 (38 %) — PHPDoc « Retourne… » qui répètent la signature |
| [CMA-31](#cma-31) | basse | commentaire | S | non vérifié | Export « facturation » : fputcsv() avec un caractère d'échappement vide et un BOM, sans explication, à l'inverse des deux autres exports CSV |
| [CMA-32](#cma-32) | basse | commentaire | S | non vérifié | sweep_orphan_attachments() : l'exclusion des fichiers cachés et des .php n'est pas expliquée |
| [CMA-33](#cma-33) | basse | commentaire | S | non vérifié | Seuils de limitation de débit posés sans justification |

<a id="cma-01"></a>

### CMA-01 — Le PHPDoc de handle_delete_invoices() affirme qu'un mois déjà envoyé peut être effacé

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-invoices.php:63-66`, `includes/class-psc-invoices.php:651-658`

**Constat.** Le commentaire décrit une suppression totale du mois, « y compris un mois déjà envoyé », avec la confirmation navigateur pour seul garde-fou. Le code fait l'inverse : hors mode debug, Psc_Invoices::delete_month() ne supprime que les factures non envoyées et sans version archivée, et le handler journalise d'ailleurs « supprimées / conservées ». Le commentaire contredit la décision « une facture émise n'est jamais réécrite ni supprimée ».

**Preuve.** admin-invoices.php:64-66 « Supprime toutes les factures d'un mois (lignes et PDF) — la mairie efface un mois pour le regénérer quand elle veut, y compris un mois déjà envoyé. La confirmation navigateur est le garde-fou côté UI. » ; invoices.php:652-656 « // Ni envoyée, ni porteuse d'une version déjà reçue par la famille. […] WHERE i.mois = %s AND i.sent_at IS NULL AND NOT EXISTS (…) » ; admin-invoices.php:79 « 'supprimees' => $result['deleted'], 'conservees' => $result['kept'] ».

**Correction proposée.** Réécrire le PHPDoc : seules les factures jamais envoyées sont supprimées, les autres sont conservées (bilan deleted/kept) ; la suppression d'une facture envoyée n'existe qu'en mode debug WP-CLI (psc_invoice_debug_delete).

<a id="cma-02"></a>

### CMA-02 — handle_download_assurance() : « aucune validation/rejet n'existe pour l'instant » alors que la revue manuelle est en service

**Gravité** : haute · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-familles.php:606-609`, `includes/class-psc-assurances.php:41-43`, `includes/class-psc-assurances.php:65`, `includes/class-psc-admin-assurances.php:9-27`

**Constat.** Le PHPDoc nie l'existence du circuit de validation des justificatifs. Or le mode « manual » existe (Psc_Assurances::manual_review()), la mairie valide ou refuse (Psc_Admin_Assurances::handle_review() → Psc_Assurances::review()), et la fonction commentée contrôle elle-même la révision du document pour cet écran de revue.

**Preuve.** admin-familles.php:608-609 « Lecture seule : aucune validation/rejet n'existe pour l'instant (auto-validation à l'upload, cf. Psc_Frontend_Documents::handle_parent_upload_assurance()). » ; même fichier, ligne 624-625 « if (isset($_GET['revision']) && psc_get('revision') !== (string) $doc->assurance_revision) { wp_die('Ce justificatif a été remplacé. Rechargez la page de revue.' » ; assurances.php:409 « 'assurance_status' => self::manual_review() ? 'pending' : 'approved' ».

**Correction proposée.** Remplacer la seconde phrase par : la validation ou le refus passent par Psc_Admin_Assurances::handle_review() ; le paramètre revision garantit que le document servi est bien celui en cours de revue.

<a id="cma-03"></a>

### CMA-03 — PHPDoc de Psc_Admin::menu() : décrit le menu d'avant le 24/10/2026 (6 sections, « À traiter », « Configuration », CSS dans admin.css)

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin.php:123-140`

**Constat.** Le bloc de 18 lignes décrit une organisation qui n'existe plus : il y a 5 sections (SECTION_TARGETS), « À traiter » a été retiré (LEGACY_PAGES le redirige), la dernière section s'appelle « Administration », les compteurs sont portés par « Échanges familles » et « Demandes d'inscription », l'ordre est « du plus fréquent au plus rare » et le style des intitulés n'est plus dans assets/css/admin.css mais injecté par menu_styles(). Le commentaire en ligne des lignes 153-157 dit l'état réel et contredit le PHPDoc juste au-dessus.

**Preuve.** Lignes 124-128 « les 17 entrées à plat d'origine sont regroupées en 6 sections […] ce qui attend une action humaine d'abord (À traiter, seul endroit à porter des compteurs), ce qui se consulte ponctuellement en dernier (Configuration) » ; 136-137 « rendues non cliquables par CSS (cf. .psc-menu-section dans assets/css/admin.css) » ; ligne 14 « Slugs des 5 intitulés de section » ; ligne 31-32 « « À traiter » a disparu avec le classement par domaine du 24/10/2026 » ; grep « psc-menu-section » dans assets/css : aucune occurrence.

**Correction proposée.** Supprimer le PHPDoc et ne garder que deux phrases : les intitulés de section sont de vraies entrées de sous-menu (WordPress n'a pas de troisième niveau), stylées par menu_styles() et redirigées par redirect_section_slugs().

<a id="cma-04"></a>

### CMA-04 — Trois PHPDoc orphelins, détachés de la fonction qu'ils décrivent

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin.php:317-322`, `includes/class-psc-admin-calendar-v2.php:164-170`, `includes/class-psc-audit.php:524-551`

**Constat.** Trois blocs sont suivis d'un second PHPDoc : seul le dernier est rattaché à la fonction. (1) Le bloc « Callback d'un intitulé de section » décrit section_redirect() (ligne 341, sans doc) mais est posé au-dessus de section_label() ; il affirme en outre que le callback « redirige immédiatement », alors que init() explique que cette redirection échoue en « headers already sent ». (2) Le bloc « Catégorisation intégrée à build_days() » documente une fonction disparue. (3) Le long PHPDoc de purge_expired() (avec son @return int) est collé à run_daily_purge(), qui ne renvoie rien ; purge_expired() n'a plus de documentation.

**Preuve.** admin.php:317-322 « /\*\* Callback d'un intitulé de section : redirige immédiatement […] \*/ /\*\* Intitulé de section : balisage non cliquable stylé par menu_styles(). \*/ protected static function section_label( » ; admin.php:56-58 « leur rediriger depuis leur propre $callback (section_redirect()) échoue avec "headers already sent" » ; audit.php:544-547 « @return int Nombre de lignes purgées (vidées) par ce passage. \*/ /\*\* Tâche quotidienne psc_purge_audit_log (cf. purge_expired()). \*/ public static function run_daily_purge() ».

**Correction proposée.** Déplacer le bloc d'audit au-dessus de purge_expired() (ligne 551) ; déplacer celui de admin.php au-dessus de section_redirect() en le reformulant en « filet de repli, la redirection réelle a lieu dans redirect_section_slugs() » ; supprimer le bloc résiduel de calendar-v2.

<a id="cma-05"></a>

### CMA-05 — notice_db_constraints() et constraint_label() : types de contrainte annoncés « fk | check », le type « unique » est aussi traité

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin.php:659-660`, `includes/class-psc-admin.php:739-741`, `includes/class-psc-admin.php:758-762`

**Constat.** Les deux commentaires limitent les contraintes à la clé étrangère et au CHECK. Psc_Installer publie aussi un type « unique » (e-mail du second parent), que constraint_label() traite quinze lignes plus bas.

**Preuve.** Ligne 740 « Les entrées viennent de Psc_Installer (clé 'type' = 'fk' | 'check'). » ; ligne 758 « if ($type === 'unique') { » ; includes/class-psc-installer.php:737 « array('type' => 'unique', 'table' => 'parents', 'column' => 'second_parent_email', 'reason' => 'dirty') ».

**Correction proposée.** Écrire « 'fk' | 'check' | 'unique' » et « (clé étrangère, CHECK, unicité) », ou retirer l'énumération.

<a id="cma-06"></a>

### CMA-06 — Journal d'audit dit réservé aux « administrateurs seulement » alors que psc_view_audit s'attribue à tout agent

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-audit.php:5-8`, `includes/class-psc-admin.php:231-234`, `includes/helpers/core.php:64`, `includes/class-psc-admin.php:98-107`

**Constat.** Les deux commentaires présentent l'accès au journal comme limité aux administrateurs et parlent encore du « périmètre courant d'un éditeur ». psc_view_audit fait partie de psc_domain_capabilities() : c'est une case à cocher du profil de n'importe quel utilisateur (user_capabilities_fields()), et les éditeurs n'ont plus aucune capacité du plugin depuis ROLES_VERSION 1.5.0. Les deux commentaires se contredisent aussi entre eux (« plus restreinte que $cap » contre « plus large que psc_manage_periscolaire »).

**Preuve.** admin-audit.php:5-8 « réservé à psc_view_audit (administrateurs seulement, cf. Psc_Installer::sync_roles()) : […] une capacité plus large que psc_manage_periscolaire » ; admin.php:231-234 « capacité dédiée, plus restreinte que $cap […] pas seulement le périmètre courant d'un éditeur » ; core.php:64 « 'psc_view_audit' => __('Journal d’audit', …) » ; admin.php:103-104 « foreach ($caps as $cap => $label) { printf('&lt;tr>…&lt;input type="checkbox" … name="psc_caps[]" ».

**Correction proposée.** Écrire : habilitation dédiée psc_view_audit, donnée par défaut aux seuls administrateurs et attribuable agent par agent sur le profil ; retirer la mention de l'éditeur.

<a id="cma-07"></a>

### CMA-07 — Commentaire « translators » faux sur le message de dépassement de l'export ODS

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-audit.php:324-325`

**Constat.** Le commentaire destiné aux traducteurs décrit un seul paramètre %d (le maximum) ; la chaîne en porte deux, %1$d (nombre de lignes demandé) et %2$d (maximum). Le fichier .pot généré embarque donc une consigne erronée.

**Preuve.** Ligne 324 « /\* translators: %d: maximum number of rows for the ODS export \*/ » ; ligne 325 « __('Trop de lignes (%1$d) pour un export ODS, limité à %2$d pour préserver la mémoire du serveur. […]' ».

**Correction proposée.** « /\* translators: 1: nombre de lignes demandé, 2: nombre maximal de lignes de l'export ODS \*/ », puis régénérer le .pot (bin/make-pot.sh).

<a id="cma-08"></a>

### CMA-08 — handle_close_school_day() : le PHPDoc annonce « la suppression des inscriptions », rien n'est supprimé

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-school-years.php:322-330`, `includes/class-psc-admin-calendar-v2.php:65-67`, `includes/class-psc-school-calendar.php:713-731`

**Constat.** Le commentaire date de l'ancienne table des inscriptions. Aujourd'hui Psc_School_Calendar::close_range() se borne à marquer les jours fermés dans school_calendar : le planning est calculé, les déclarations restent en base et redeviennent effectives si le jour est rouvert. Un autre commentaire du périmètre dit explicitement le contraire.

**Preuve.** admin-school-years.php:327-329 « Ce n'est qu'après confirmation explicite (confirm=1) que la fermeture, la suppression des inscriptions et l'e-mail aux familles ont lieu. » ; admin-calendar-v2.php:65-67 « Le planning étant calculé (rythme + exceptions), rien n'est supprimé en base : la fermeture soustrait le jour au calcul » ; close_range() ne contient qu'un « INSERT INTO $t (jour_date, label, is_closed, source, …) … ON DUPLICATE KEY UPDATE ».

**Correction proposée.** Remplacer par « la fermeture (les jours sortent du calcul du planning, rien n'est supprimé) et l'e-mail aux familles ont lieu ».

<a id="cma-09"></a>

### CMA-09 — Renvois vers Psc_Admin et Psc_Frontend pour des méthodes parties dans les classes de domaine

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-cantine.php:234-235`, `includes/class-psc-admin-familles.php:405-406`

**Constat.** Deux commentaires pointent vers les classes d'avant le découpage. Psc_Admin::handle_close_school_day() n'existe pas (la méthode est dans Psc_Admin_School_Years) ; l'édition des personnes autorisées par la famille n'est plus dans Psc_Frontend mais dans Psc_Frontend_Pickup.

**Preuve.** admin-cantine.php:234-235 « Même logique avertissement -> confirmation que Psc_Admin::handle_close_school_day() » ; grep « function handle_close_school_day » : seule occurrence includes/class-psc-admin-school-years.php:331 ; admin-familles.php:405-406 « seule la famille édite cette liste, cf. Psc_Frontend. » ; grep « pickup » dans class-psc-frontend.php : uniquement des libellés i18n, les handlers sont dans class-psc-frontend-pickup.php:45-105.

**Correction proposée.** Écrire Psc_Admin_School_Years::handle_close_school_day() et Psc_Frontend_Pickup.

<a id="cma-10"></a>

### CMA-10 — Psc_Assurances::has_valid() renvoie à ajax_toggle(), qui est le pointage des intervenants

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-assurances.php:29-33`, `includes/class-psc-frontend-inscriptions.php:114`, `includes/class-psc-sidscm.php:879`

**Constat.** Le commentaire situe le contrôle d'assurance « à chaque tentative de déclaration d'un jour (cf. ajax_toggle()) ». La seule méthode ajax_toggle() du dépôt est Psc_Sidscm::ajax_toggle() (pointage présent/absent), qui ne vérifie aucune assurance. Le contrôle est fait par Psc_Frontend_Inscriptions::ajax_owned_child().

**Preuve.** assurances.php:32-33 « la vérification se fait à la volée à chaque tentative de déclaration d'un jour (cf. ajax_toggle()). » ; frontend-inscriptions.php:114 « if (!Psc_Assurances::has_valid((int) $child->id)) { » ; grep « function ajax_toggle » : uniquement includes/class-psc-sidscm.php:879.

**Correction proposée.** Remplacer par « cf. Psc_Frontend_Inscriptions::ajax_owned_child() ».

<a id="cma-11"></a>

### CMA-11 — Psc_Assurances::map_for() cite « reg_map() ci-dessus » et « l'ancienne table child_assurances », qui n'existent plus

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-assurances.php:76-82`

**Constat.** Le PHPDoc a été déplacé tel quel depuis Psc_Frontend : reg_map() n'existe nulle part dans le dépôt, encore moins « ci-dessus », et la justification des alias de colonnes renvoie à une table supprimée (schéma 4.15.0).

**Preuve.** Lignes 78-81 « en une seule requête groupée — même principe que reg_map() ci-dessus. […] Renvoie des objets avec les mêmes propriétés que l'ancienne table child_assurances (file_path, original_filename, uploaded_at), pour ne pas changer les templates qui les lisent. » ; grep « reg_map » sur tout le dépôt : cette seule ligne.

**Correction proposée.** Garder « Statut d'assurance (année active) d'une liste d'enfants, en une requête ; clé child_id ; alias file_path / original_filename / uploaded_at lus par les gabarits ».

<a id="cma-12"></a>

### CMA-12 — upsert_row() : « N'écrit QUE les colonnes assurance_\* […] ne touche jamais […] statut », alors que la branche INSERT crée une inscription

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-assurances.php:389-393`, `includes/class-psc-assurances.php:397`, `includes/class-psc-assurances.php:418-423`

**Constat.** Le commentaire garantit que la méthode ne touche ni au statut ni à une autre année que l'année active. Quand la ligne enfant × année n'existe pas, elle l'insère avec statut « inscrit » et une date d'inscription ; elle accepte aussi une année explicite (réinscription sur l'année en préparation). L'effet de bord est d'ailleurs reconnu ailleurs dans le même fichier.

**Preuve.** Lignes 390-391 « N'écrit QUE les colonnes assurance_\* de la ligne enfant x année active — ne touche jamais classe/statut/règlement » ; lignes 419-422 « $data['child_id'] = $child_id; $data['school_year_id'] = $year_id; $data['statut'] = 'inscrit'; $data['date_inscription'] = current_time('mysql'); » ; ligne 397 « $year_id = $school_year_id ? absint($school_year_id) : Psc_School_Years::active_id(); » ; lignes 346-347 « on attend, sans créer d'inscription par effet de bord ».

**Correction proposée.** Préciser : sur une ligne existante, seules les colonnes assurance_\* sont écrites ; à défaut de ligne, l'inscription est créée (statut « inscrit ») pour l'année demandée.

<a id="cma-13"></a>

### CMA-13 — En-tête de Psc_Audit : la classe ne porterait « pas encore l'instrumentation »

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-audit.php:4-8`, `includes/class-psc-audit.php:50`, `includes/class-psc-audit.php:84`

**Constat.** L'en-tête date du développement par étapes (« étape 3.1 », « étape 3.2 ») et affirme que la classe ne contient que l'écriture et la lecture. Elle porte la capture générique (capture_generic(), finalize_generic()), la purge, l'oubli RGPD, et l'instrumentation sémantique est en place dans tout le plugin.

**Preuve.** Lignes 5-7 « deux niveaux de capture (générique à l'étape 3.1, sémantique à l'étape 3.2 — cette classe ne porte que l'écriture et la lecture, pas encore l'instrumentation). » ; ligne 32 « add_action('admin_init', array(__CLASS__, 'capture_generic'), 0); ».

**Correction proposée.** Réécrire l'en-tête : écriture chaînée, capture générique des POST psc_\*, lecture, purge par niveau et anonymisation ; supprimer les numéros d'étape.

<a id="cma-14"></a>

### CMA-14 — store_attachment() : « seul Psc_Conversations_Frontend::handle_download_attachment() y donne accès »

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-conversations.php:660-664`, `includes/class-psc-conversations-admin.php:72-93`

**Constat.** Le commentaire décrit un point d'accès unique aux pièces jointes, protégé par l'appartenance au foyer. Depuis PRA-04, la mairie les télécharge aussi par Psc_Conversations_Admin::handle_download_attachment(), sous l'habilitation psc_manage_messages. Un lecteur qui se fie au commentaire croit qu'aucun chemin d'administration n'existe.

**Preuve.** conversations.php:661-664 « jamais servi en direct, seul Psc_Conversations_Frontend::handle_download_attachment() y donne accès, après vérification que la conversation appartient au foyer qui la demande » ; conversations-admin.php:72-73 « public static function handle_download_attachment() { if (!current_user_can('psc_manage_messages')) wp_die( ».

**Correction proposée.** Citer les deux contrôleurs (famille : appartenance du foyer ; mairie : psc_manage_messages et nonce par message) ; même correction dans le PHPDoc de stream_attachment() (lignes 698-702).

<a id="cma-15"></a>

### CMA-15 — Bannière « Pièce jointe (un document par message, famille ou mairie) » : la mairie ne peut pas joindre de document

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-conversations.php:627-629`, `includes/class-psc-conversations-admin.php:103`, `includes/class-psc-conversations-admin.php:136`

**Constat.** Aucun chemin ne permet à la mairie de joindre un fichier : ses deux handlers appellent reply() et create_by_mairie() sans pièce jointe, et les gabarits d'administration n'ont ni champ fichier ni enctype. Seules les familles déposent des documents.

**Preuve.** conversations.php:628 « /\* Pièce jointe (un document par message, famille ou mairie) \*/ » ; conversations-admin.php:103 « Psc_Conversations::reply($id, 'mairie', $corps, get_current_user_id()); » ; grep « enctype|type="file" » dans templates/admin-conversation\*.php : aucune occurrence (présent seulement dans templates/frontend-conversations.php:102,115,173,222).

**Correction proposée.** Écrire « un document par message, déposé par la famille » (ou supprimer la bannière, cf. constat de nettoyage du fichier).

<a id="cma-16"></a>

### CMA-16 — Psc_Envois : la liste des types d'envoi du @param et de l'en-tête est incomplète

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-envois.php:97`, `includes/class-psc-envois.php:5-6`, `includes/class-psc-envois.php:412-420`

**Constat.** Le @param de lancer() et l'en-tête de classe énumèrent cinq types. Le registre des expéditeurs en compte sept : « fermeture_service » et « forfait_declasse » manquent, et l'en-tête oublie aussi la réponse au fournisseur.

**Preuve.** Ligne 97 « @param string $type 'menu' | 'facture' | 'commande_fournisseur' | 'reponse_menus' | 'fermeture' » ; lignes 418-419 « 'fermeture_service' => array('Psc_School_Calendar', 'deliver_service_closure'), 'forfait_declasse' => array('Psc_School_Calendar', 'deliver_forfait_downgrade'), ».

**Correction proposée.** Remplacer l'énumération par « clé de sender() » dans le @param et par une formule générique dans l'en-tête, pour ne plus avoir à la tenir à jour.

<a id="cma-17"></a>

### CMA-17 — Ajout d'une personne autorisée : « Même nonce que modification/retrait », le retrait a son propre nonce

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-pickup.php:85-87`, `includes/class-psc-frontend-pickup.php:63`, `templates/portal-habilitations.php:44`

**Constat.** Le commentaire affirme que l'ajout, la modification et le retrait partagent un nonce. Seules l'ajout et la modification utilisent « psc_parent_pickup_person » ; le retrait vérifie « psc_parent_remove_pickup_person », dans un formulaire distinct.

**Preuve.** frontend-pickup.php:85-87 « // Même nonce que modification/retrait : la popin unique bascule l'action soumise, le nonce famille reste le même. $parent = self::authed_parent('psc_parent_pickup_person'); » ; ligne 63 « $parent = self::authed_parent('psc_parent_remove_pickup_person'); » ; portal-habilitations.php:44 « wp_nonce_field('psc_parent_remove_pickup_person'); ».

**Correction proposée.** « Même nonce que la modification : la popin unique bascule l'action soumise. »

<a id="cma-18"></a>

### CMA-18 — Réinscription : état « non_reinscrit » lu par « Psc_Admin », ni l'un ni l'autre n'existent

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-reinscription.php:39-41`, `includes/class-psc-admin-familles.php:366-372`

**Constat.** Le PHPDoc dit qu'un enfant décoché est lu comme « non_reinscrit » par Psc_Admin. Le filtre réel s'appelle « non_inscrit » et se trouve dans Psc_Admin_Familles::page_children().

**Preuve.** frontend-reinscription.php:40-41 « lu comme "non_reinscrit" par le backoffice (Psc_Admin) une fois la fenêtre refermée » ; admin-familles.php:366 « $etats = array('inscrit', 'sorti', 'non_inscrit', 'tous'); » ; grep « non_reinscrit » sur le dépôt : cette seule ligne.

**Correction proposée.** « lu comme non_inscrit par l'écran Enfants (Psc_Admin_Familles::page_children()) ».

<a id="cma-19"></a>

### CMA-19 — « Verrou de 48 h » écrit en dur dans trois commentaires alors que le délai est un réglage

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-inscriptions.php:28-29`, `includes/class-psc-admin-inscriptions.php:9`, `includes/class-psc-admin-inscriptions.php:142`, `includes/class-psc-admin-config.php:154-155`, `includes/class-psc-admin-school-years.php:167`

**Constat.** Les commentaires nomment le délai de prévenance « verrou de 48 h ». 48 n'est que la valeur par défaut : le délai se règle de 0 à 720 heures dans les réglages et par année scolaire, et le message d'erreur affiche d'ailleurs la valeur réelle.

**Preuve.** frontend-inscriptions.php:28-29 « Le verrou de 48 h est revérifié côté serveur sur chaque écriture. » ; admin-config.php:154-155 « $hours = psc_post_int('lock_hours', 48); update_option('psc_lock_hours', max(0, min(720, $hours))); » ; frontend-inscriptions.php:297-298 « (délai de %d h dépassé) […] psc_lock_hours() ».

**Correction proposée.** Remplacer « verrou de 48 h » par « délai de prévenance (psc_lock_hours()) » aux trois endroits.

<a id="cma-20"></a>

### CMA-20 — Alerte alimentaire : le commentaire dit « signal minimal (nouveau ou modifié) », le code ne notifie qu'à la première activation

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-enfants.php:91-98`

**Constat.** Reste de l'époque du texte libre des allergies. Le signalement est devenu un booléen : la notification ne part que lorsqu'il passe de décoché à coché, il n'y a plus de « modification » possible.

**Preuve.** Lignes 91-92 « // Alerte mairie : à l'enregistrement d'un signal minimal (nouveau ou modifié), notifier le service périscolaire » ; ligne 96 « if ($food_signal && !$previous_signal) { ».

**Correction proposée.** « Alerte mairie quand le signalement vient d'être coché (pas à chaque enregistrement) ».

<a id="cma-21"></a>

### CMA-21 — Modèle « Signalement alimentation » : l'aide affichée à la mairie annonce « la description saisie par la famille », qui n'existe plus

**Gravité** : moyenne · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-email-templates.php:118`, `includes/class-psc-frontend-enfants.php:97`, `includes/class-psc-mailer.php:425-430`

**Constat.** Il ne s'agit pas d'un commentaire de code mais de la note documentaire du modèle, affichée dans l'écran « Modèles d'e-mails ». Elle promet l'ajout automatique d'une description saisie par la famille. Depuis RGPD-10 le signalement est un booléen : l'appelant passe une chaîne vide et le mailer n'ajoute que l'enfant, la famille et la classe. La note contredit aussi le corps du même modèle (« Aucun détail médical n'est transmis »).

**Preuve.** email-templates.php:118 « 'note' => __('La description saisie par la famille et les coordonnées de contact sont ajoutées automatiquement.', …) » ; ligne 116 « Aucun détail médical n'est transmis par cet e-mail. » ; frontend-enfants.php:97 « Psc_Mailer::notify_food_allergy($parent, $child_id, '', null); ».

**Correction proposée.** Note : « L'enfant, sa classe, les coordonnées de la famille et le bouton vers la fiche enfant sont ajoutés automatiquement. » Régénérer le .pot. À signaler à qui audite Psc_Mailer : la ligne 429 du mailer parle encore d'un « détail » à lire dans la fiche.

<a id="cma-22"></a>

### CMA-22 — Renvois à des documents de conception absents du dépôt (« réorganisation du menu, §N », « tâche de refonte messagerie », « cahier des charges », « étape N », « handoff », « cf. README »)

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin.php:131`, `includes/class-psc-admin.php:221`, `includes/class-psc-admin.php:349`, `includes/class-psc-admin.php:376-378`, `includes/class-psc-admin-calendar-v2.php:6`, `includes/class-psc-admin-cantine.php:22`, `includes/class-psc-admin-cantine.php:288-289`, `includes/class-psc-admin-config.php:216`, `includes/class-psc-admin-school-years.php:16-17`, `includes/class-psc-conversations-frontend.php:182`, `includes/class-psc-conversations-frontend.php:285`, `includes/class-psc-conversations-frontend.php:330`, `includes/class-psc-audit.php:6`, `includes/class-psc-audit.php:24`, `includes/class-psc-audit.php:247`, `includes/class-psc-audit.php:454`, `includes/class-psc-audit.php:521`, `includes/class-psc-frontend-inscriptions.php:368`, `includes/class-psc-frontend-menus.php:121`, `includes/class-psc-admin-familles.php:130`

**Constat.** Une vingtaine de commentaires citent des paragraphes de cahiers des charges ou de consignes de développement qui ne sont pas versionnés : le lecteur ne peut rien vérifier. Le « cf. README » de purge_child() renvoie à un README qui ne dit rien de la conservation des personnes autorisées. Contrairement aux références SEC-/RGPD-/PRA-/P1-, qui mènent à docs/audits/, celles-ci ne mènent nulle part.

**Preuve.** admin.php:349 « Compteur mis en cache 60 secondes (réorganisation du menu, §7) » ; conversations-frontend.php:285 « tâche de refonte messagerie, §6.1 » ; frontend-inscriptions.php:368 « (cf. cahier des charges) » ; audit.php:454 « Utilisé par l'export (étape 5). » ; grep -rl « réorganisation du menu|refonte messagerie|cahier des charges » sur les .md du dépôt : aucun fichier ; README.md ne mentionne les personnes autorisées qu'aux lignes 39 et 69, sans durée.

**Correction proposée.** Supprimer ces renvois ; quand la raison compte (ordre des objets imposé par la maquette, une ligne d'audit par lot), la garder en une phrase autonome.

<a id="cma-23"></a>

### CMA-23 — class-psc-admin.php : environ 10 commentaires superflus sur 66 (15 %) — bannières de section et récits d'historique

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin.php:174`, `includes/class-psc-admin.php:180`, `includes/class-psc-admin.php:191`, `includes/class-psc-admin.php:196`, `includes/class-psc-admin.php:214`, `includes/class-psc-admin.php:220-222`, `includes/class-psc-admin.php:375-382`, `includes/class-psc-admin.php:662-667`

**Constat.** Cinq bannières répètent l'intitulé que l'appel add_submenu_page() de la ligne suivante porte déjà. Plusieurs PHPDoc racontent l'évolution du code plutôt que sa raison : redirect_legacy_urls() consacre cinq lignes à des slugs qui « n'ont jamais existé » et ne cite pas la seconde entrée de LEGACY_PAGES ; notice_db_constraints() décrit l'état d'avant (« étaient jusqu'ici silencieux […] publie désormais »). Le reste du fichier (pièges de wp-admin, RGAA 6.2, capacités) est à garder.

**Preuve.** Ligne 174 « /\* ---------------- CANTINE & GARDERIE ---------------- \*/ » suivie de « add_submenu_page('psc_dashboard', __('Cantine & garderie', …) » ; lignes 378-381 « Aucun ancien slug de réglages fournisseur n'a jamais existé en tant que page à part entière […] donc rien à rediriger pour eux. » ; lignes 662-664 « Ces échecs étaient jusqu'ici silencieux : psc_db_version avançait ».

**Correction proposée.** Supprimer les cinq bannières ; ramener redirect_legacy_urls() à « anciens slugs de LEGACY_PAGES, redirigés pendant admin_menu » ; retirer le paragraphe historique de notice_db_constraints().

<a id="cma-24"></a>

### CMA-24 — class-psc-conversations.php : environ 11 commentaires superflus sur 58 (19 %) — sept bannières et des PHPDoc qui répètent le nom de la méthode

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-conversations.php:20-22`, `includes/class-psc-conversations.php:147-149`, `includes/class-psc-conversations.php:221-223`, `includes/class-psc-conversations.php:395-397`, `includes/class-psc-conversations.php:504-506`, `includes/class-psc-conversations.php:571-573`, `includes/class-psc-conversations.php:250`, `includes/class-psc-conversations.php:332`, `includes/class-psc-conversations.php:558`

**Constat.** Sept bannières de trois lignes découpent la classe (Création, Réponses et statut, Lecture, Suppression, Notifications, Validation, Pièce jointe). Trois PHPDoc d'une ligne reformulent la signature. Les commentaires de fond (sanitize_body(), mark_read(), get_for_family(), notify()) sont exemplaires et à conserver.

**Preuve.** Lignes 221-223 « /\* --- \*/ /\* Lecture \*/ /\* --- \*/ » ; ligne 250 « /\*\* Conversation déjà ouverte pour cette famille et cette diffusion, s'il y en a une. \*/ public static function find_by_family_message($family_id, $message_id) » ; ligne 558 « /\*\* Vrai s'il existe, dans cette conversation, un message de l'autre côté que $side n'a pas encore lu. \*/ private static function has_unread( ».

**Correction proposée.** Supprimer les bannières et les trois PHPDoc paraphrases.

<a id="cma-25"></a>

### CMA-25 — class-psc-audit.php : environ 8 commentaires superflus sur 49 (16 %) — bannières, numéros d'étape, renvoi sans objet

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-audit.php:379-381`, `includes/class-psc-audit.php:520-522`, `includes/class-psc-audit.php:24`, `includes/class-psc-audit.php:82`, `includes/class-psc-audit.php:454`, `includes/class-psc-audit.php:546`

**Constat.** Deux bannières de section, quatre mentions d'étapes de développement, un « cf. note de classe » qui renvoie à une note ne disant rien du code HTTP 302, et un PHPDoc qui paraphrase le nom de run_daily_purge(). Les explications du verrou GET_LOCK, du chaînage v2 et de l'anonymisation sont à garder telles quelles.

**Preuve.** Ligne 521 « /\* Conservation, suppression, oubli (étape 6) \*/ » ; ligne 82 « sur ré-affichage d'un formulaire en erreur, cf. note de classe. » alors que l'en-tête (lignes 4-13) ne traite pas du 302 ; ligne 546 « /\*\* Tâche quotidienne psc_purge_audit_log (cf. purge_expired()). \*/ ».

**Correction proposée.** Supprimer bannières et numéros d'étape ; retirer « cf. note de classe » de finalize_generic().

<a id="cma-26"></a>

### CMA-26 — class-psc-frontend.php : environ 7 commentaires superflus sur 64 (11 %) — bannières « v2 », doublons, mentions « inchangé »

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend.php:264`, `includes/class-psc-frontend.php:550`, `includes/class-psc-frontend.php:594`, `includes/class-psc-frontend.php:669`, `includes/class-psc-frontend.php:787`, `includes/class-psc-frontend.php:794`, `includes/class-psc-frontend.php:429`, `includes/class-psc-frontend.php:730`

**Constat.** Trois bannières dont deux portent un numéro de version de maquette, un PHPDoc qui paraphrase render(), le même commentaire écrit deux fois à sept lignes d'écart, et des mentions d'historique. Le reste (en-têtes anti-cache, mémoïsation du shortcode, rendu des deux variantes de planning) justifie de vrais pièges.

**Preuve.** Ligne 264 « /\* ---------------- Espace famille v2 ("Family Portal") ---------------- \*/ » ; ligne 787 « // Écran Planning - 2 (rythme + exceptions) : enfant affiché (onglets). » puis ligne 794 « // Enfant affiché (onglets) : ?psc_child= ou le premier. » ; ligne 429 « plus aucune notion de trimestre » ; ligne 730 « (comportement historique, inchangé) ».

**Correction proposée.** Supprimer les bannières, le doublon de la ligne 787 (première phrase) et les incises historiques.

<a id="cma-27"></a>

### CMA-27 — class-psc-frontend-inscriptions.php : environ 7 commentaires superflus sur 35 (20 %) — bannières (dont une faute), paraphrases

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend-inscriptions.php:59-61`, `includes/class-psc-frontend-inscriptions.php:123-125`, `includes/class-psc-frontend-inscriptions.php:261-263`, `includes/class-psc-frontend-inscriptions.php:241`, `includes/class-psc-frontend-inscriptions.php:246`, `includes/class-psc-frontend-inscriptions.php:616`

**Constat.** Trois bannières, dont « SOCHE COMMUN » (coquille pour « socle »). Le commentaire de la ligne 241 répète mot pour mot le PHPDoc de default_month() treize lignes plus bas ; deux autres disent ce que le nom ou la condition disent déjà. L'en-tête de classe (points d'entrée, double nonce) et les PHPDoc des endpoints sont utiles.

**Preuve.** Ligne 60 « \* SOCHE COMMUN DES APPELS AJAX » ; ligne 241 « // Mois courant s'il est dans l'année, sinon le premier. » et ligne 254 « /\*\* Mois par défaut (courant s'il est dans l'année, sinon le premier). \*/ » ; ligne 616 « // Déjà effectivement non déclaré ? Rien à écrire. » devant « if (!Psc_Planning::is_declared(…)) continue; ».

**Correction proposée.** Supprimer les bannières et les trois paraphrases ; faire appeler default_month() par ajax_month() retire aussi le doublon de code.

<a id="cma-28"></a>

### CMA-28 — class-psc-admin-config.php : 6 commentaires superflus sur 22 (27 %) — PHPDoc qui énumèrent les champs, doublon, pierre tombale

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-config.php:151-153`, `includes/class-psc-admin-config.php:177`, `includes/class-psc-admin-config.php:196`, `includes/class-psc-admin-config.php:215-218`, `includes/class-psc-admin-config.php:295`, `includes/class-psc-admin-config.php:301-304`

**Constat.** Les méthodes save_\*() issues du découpage de handle_save_settings() portent chacune un PHPDoc qui liste les options écrites, déjà lisibles dans les update_option() ; celui de save_sidscm() est d'ailleurs incomplet (psc_form_page_id). Un commentaire en ligne répète le PHPDoc deux lignes plus haut, et un bloc documente du code qui n'est plus là.

**Preuve.** Lignes 151-153 « /\*\* Délai de prévenance (borné) et interrupteurs généraux. \*/ […] // Délai de prévenance, borné pour éviter une valeur absurde. » ; ligne 196 « /\*\* Adresses de la mairie, échanges, conservation des factures, délai et téléphone d'urgence. \*/ » ; lignes 215-218 « // psc_supplier_email : déplacé vers Commande fournisseur > Réglages […] qui seul écrit désormais cette option. ».

**Correction proposée.** Supprimer ces six commentaires ; garder ceux qui portent une règle (RGPD-08, SEC-03, bornes des durées de lien, @return).

<a id="cma-29"></a>

### CMA-29 — class-psc-admin-calendar-v2.php : environ 7 commentaires superflus sur 18 (39 %) — bannières, « Idem » sans antécédent, en-tête historique

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-calendar-v2.php:76-78`, `includes/class-psc-admin-calendar-v2.php:122-124`, `includes/class-psc-admin-calendar-v2.php:293-295`, `includes/class-psc-admin-calendar-v2.php:51`, `includes/class-psc-admin-calendar-v2.php:245-246`, `includes/class-psc-admin-calendar-v2.php:260`, `includes/class-psc-admin-calendar-v2.php:4-25`

**Constat.** Trois bannières (« Page », « Construction de la grille », « AJAX »), un commentaire « Idem » dont l'antécédent a disparu, deux paraphrases d'une condition, et un en-tête de 22 lignes qui raconte la fusion de deux « écrans historiques » (« l'ancien écran », « contenu inchangé », « simplement privés de leur wrap »).

**Preuve.** Ligne 51 « // Idem : la liste des prestations élémentaires vient du serveur. » (aucun commentaire au-dessus dans le tableau) ; lignes 245-246 « // Week-end, mercredi, vacances […] : affiché comme tel. » devant « if ($status !== 'school') { » ; lignes 20-22 « Le contenu de chaque onglet est inchangé […] simplement privés de leur wrap/&lt;h1> propre ».

**Correction proposée.** Réduire l'en-tête à la description des deux onglets et à la raison du slug conservé ; supprimer bannières, « Idem » et paraphrases.

<a id="cma-30"></a>

### CMA-30 — class-psc-email-templates.php : 6 commentaires superflus sur 16 (38 %) — PHPDoc « Retourne… » qui répètent la signature

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-email-templates.php:253-255`, `includes/class-psc-email-templates.php:261-263`, `includes/class-psc-email-templates.php:269-271`, `includes/class-psc-email-templates.php:278`, `includes/class-psc-email-templates.php:338-340`, `includes/class-psc-email-templates.php:351`

**Constat.** Quatre PHPDoc de trois lignes reformulent le nom de la méthode, un commentaire en ligne décrit nl2br(esc_html()), et une bannière vide sépare la dernière méthode. Les commentaires sur les fins de ligne (normalize()), les anciens défauts (retired_bodies) et le pied de mail vide sont de vrais pourquoi.

**Preuve.** Lignes 253-256 « /\*\* Retourne un seul modèle (avec override éventuel). \*/ public static function get($key) » ; ligne 278-279 « // Échappement puis conversion des sauts de ligne. return nl2br(esc_html($text)); » ; ligne 351 « /\* ------------------------------------------------------------------ \*/ ».

**Correction proposée.** Supprimer ces six commentaires.

<a id="cma-31"></a>

### CMA-31 — Export « facturation » : fputcsv() avec un caractère d'échappement vide et un BOM, sans explication, à l'inverse des deux autres exports CSV

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-invoices.php:45-49`, `includes/class-psc-admin-audit.php:298-299`, `includes/class-psc-admin-inscriptions.php:231-240`

**Constat.** handle_download_general() passe explicitement « '"', '' » à fputcsv() et écrit un BOM sans commentaire. Les deux autres exports du périmètre n'utilisent que le séparateur et commentent leur BOM. Rien ne dit pourquoi l'échappement propriétaire de PHP est désactivé ici et pas ailleurs (un antislash dans un nom de famille ne produit pas le même fichier selon l'export).

**Preuve.** admin-invoices.php:45-46 « fwrite($stream, "\xEF\xBB\xBF"); fputcsv($stream, array('Année', 'Mois', 'Nom', 'Moyen de paiement', 'Montant'), ';', '"', ''); » ; admin-audit.php:298-299 « fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel » puis « fputcsv($out, self::export_headers(), ';'); ».

**Correction proposée.** Ajouter une ligne : échappement vide = CSV conforme RFC 4180 (pas d'antislash interprété), BOM pour Excel ; aligner les deux autres exports ou dire pourquoi ils diffèrent.

<a id="cma-32"></a>

### CMA-32 — sweep_orphan_attachments() : l'exclusion des fichiers cachés et des .php n'est pas expliquée

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-conversations.php:488`

**Constat.** La purge des pièces jointes orphelines saute les fichiers dont le nom commence par un point et ceux d'extension php. C'est ce qui protège les fichiers de garde du répertoire privé (.htaccess, index.php), mais rien ne le dit : la condition ressemble à une exception arbitraire qu'un nettoyage pourrait retirer.

**Preuve.** Ligne 488 « if (isset($known[$rel]) || $file->getFilename()[0] === '.' || $file->getExtension() === 'php') continue; ».

**Correction proposée.** Commenter : « fichiers de protection du répertoire privé (.htaccess, index.php) : jamais des pièces jointes ».

<a id="cma-33"></a>

### CMA-33 — Seuils de limitation de débit posés sans justification

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-conversations-frontend.php:353`, `includes/class-psc-conversations-frontend.php:387`, `includes/class-psc-admin-audit.php:273`, `includes/class-psc-frontend-menus.php:34`

**Constat.** Quatre plafonds sont des nombres nus : 5 nouveaux échanges par jour et par foyer, 10 réponses par heure, 5 exports du journal par heure, 30 désinscriptions par heure et par adresse IP. Ce sont des choix fonctionnels visibles des familles (message « trop de demandes »), sans trace de leur origine. Les deux seuils commentés du dépôt montrent la forme attendue.

**Preuve.** conversations-frontend.php:353 « if (!psc_rate_limit('conv_new_' . $parent->id, 5, DAY_IN_SECONDS)) { » ; ligne 387 « psc_rate_limit('conv_msg_' . $parent->id, 10, HOUR_IN_SECONDS) » ; à comparer à frontend-inscriptions.php:532 « // Évite l'envoi répété de récapitulatifs (clics multiples). » et class-psc-sidscm.php (« 300/heure laisse toute la marge au pointage complet d'une cantine »).

**Correction proposée.** Une ligne par seuil indiquant ce qu'il protège et pourquoi cette valeur, ou des constantes nommées.
