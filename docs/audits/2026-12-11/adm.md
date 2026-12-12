# Audit du 11/12/2026 — Socle, réglages et installation

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre lu en entier (dépôt : la racine du dépôt), en lecture seule et sans exécution : les constats sur le menu et les habilitations reposent sur la lecture du code et sur le comportement connu de WordPress, pas sur un essai. Le socle est sain sur les trois contrôles demandés : toutes les options psc_\* écrites sont lues et uninstall.php les supprime par préfixe ; les 8 tâches récurrentes et les 3 tâches ponctuelles sont reprogrammées à l'init et déplanifiées par préfixe ; les 30 tables utilisées par le code figurent toutes dans schema.php. La table psc_capability_map() correspond exactement aux appels guard(), et les bornes numériques des réglages sont identiques côté formulaire et côté serveur. Trois défauts sont graves : l'activation qui marque le schéma à jour sans jouer les migrations 4.20.0 et 4.22.0, le préavis de modification dont les deux écrans de saisie se contredisent (jusqu'à désactiver le verrou sans le dire), et le tableau de bord qui affiche « envoyée » pour une commande fournisseur en échec. Le reste est de gravité moyenne ou basse : atterrissage en 403 de certains agents, habilitations figées sur les administrateurs, erreurs de saisie traitées de quatre façons dans le même formulaire, libellés périmés, doublons et code mort. Non couvert : la concordance colonne par colonne de chaque requête avec le schéma (vérifiée au niveau des tables et sur les requêtes du périmètre seulement), et les classes métier voisines, lues uniquement là où le périmètre les appelle.

## Constats retenus (17)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [ADM-02](#adm-02) | haute | incohérence | M | confirmé | Préavis de modification : le réglage général est ignoré dès que l'année porte une valeur, et l'écran de l'année peut le remettre à 0 |
| [ADM-01](#adm-01) | moyenne | incohérence | M | confirmé | L'activation marque le schéma à jour sans jouer les migrations 4.20.0 et 4.22.0 |
| [ADM-03](#adm-03) | moyenne | incohérence | S | confirmé | Tableau de bord : une commande fournisseur en échec ou en attente est affichée « envoyée » |
| [ADM-05](#adm-05) | moyenne | sécurité | S | confirmé | Habilitations : enregistrer le profil d'un administrateur lui fixe les sept capacités à titre individuel |
| [ADM-04](#adm-04) | basse | incohérence | S | confirmé | Un agent habilité à la seule configuration (ou au seul journal d'audit) arrive sur une page refusée |
| [ADM-06](#adm-06) | basse | incohérence | M | confirmé | Réglages : une saisie invalide est traitée de quatre façons selon le champ, dont deux sans message |
| [ADM-07](#adm-07) | basse | incohérence | S | confirmé | Réglages des intervenants : aides contredites par le code, état « révoqué » jamais atteignable |
| [ADM-08](#adm-08) | basse | incohérence | S | confirmé | Tableau de bord : l'année affichée et le nombre d'« enfants actifs » reposent sur deux définitions de l'année |
| [ADM-09](#adm-09) | basse | incohérence | S | non vérifié | Alerte des contraintes : une clé RESTRICT est annoncée « suppression en cascade », et deux branches sont mortes |
| [ADM-10](#adm-10) | basse | redondance | S | non vérifié | Doublons dans l'installateur, les helpers de réglages et les alertes d'administration |
| [ADM-11](#adm-11) | basse | incohérence | S | non vérifié | Maintenance : étape 4 figée sur un modèle de la 5.28.0, paramètre « il » jamais affiché, relance qui rejoue et ignore le stockage |
| [ADM-12](#adm-12) | basse | code mort | S | non vérifié | Code mort : redirection par callback des intitulés de section, anciens transients de détection de page |
| [ADM-13](#adm-13) | basse | incohérence | S | non vérifié | Libellés de navigation périmés dans Réglages, intitulé de menu non traduisible |
| [ADM-14](#adm-14) | basse | données personnelles | S | non vérifié | uninstall.php : l'emplacement par défaut des documents n'est couvert que par l'option mémorisée |
| [ADM-15](#adm-15) | basse | incohérence | S | non vérifié | Nom du créancier : deux valeurs par défaut selon l'endroit, et un repli neutralisé au premier enregistrement des réglages |
| [ADM-16](#adm-16) | basse | outillage | S | non vérifié | AGENTS.md et documentation des tâches planifiées en décalage avec le code de l'installateur et des crons |
| [ADM-17](#adm-17) | basse | incohérence | S | non vérifié | « Semaine prochaine » du tableau de bord calculée en UTC (écart à AGENTS §4.1) |

<a id="adm-02"></a>

### ADM-02 — Préavis de modification : le réglage général est ignoré dès que l'année porte une valeur, et l'écran de l'année peut le remettre à 0

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-04.

**Emplacements** : `includes/helpers/lock.php:44-54`, `templates/admin-settings.php:136-138`, `includes/class-psc-admin-config.php:154-155`, `includes/class-psc-school-year.php:380-400`, `includes/class-psc-school-years.php:179-186`, `templates/admin-annees.php:91`, `includes/class-psc-admin-school-years.php:167`, `documentation/configuration/services-tarifs.md:32-36`

**Constat.** Deux défauts liés. (1) psc_lock_hours() lit d'abord school_years.lock_hours et ne retombe sur l'option psc_lock_hours que si la colonne est NULL. Or Psc_School_Year::save() écrit toujours une valeur, donc dès que la mairie a enregistré une fois la configuration de l'année, le champ « Préavis minimum » de Réglages n'a plus d'effet : il affiche la valeur de l'année, enregistre dans l'option, répond « Réglages enregistrés », puis réaffiche l'ancienne valeur. La documentation présente pourtant ce champ comme le réglage général. (2) Une année créée par Psc_School_Years::create() (bouton d'ajout d'année) a lock_hours NULL. Le formulaire « Planning — année scolaire courante » affiche alors (int) NULL, soit 0. Le premier enregistrement de ce formulaire (par exemple pour saisir des vacances) écrit donc 0 : le verrou est désactivé pour toutes les familles, sans message.

**Preuve.** lock.php:49-53 « if ($year && $year->lock_hours !== null) { $h = (int) $year->lock_hours; } if ($h === null) { $h = (int) get_option('psc_lock_hours', 48); } » ; admin-settings.php:137 « value="&lt;?php echo esc_attr(psc_lock_hours()); ?>" » ; admin-annees.php:91 « value="&lt;?php echo esc_attr((int) $planning_year->lock_hours); ?>" » ; school-years.php:179-186 insère l'année sans lock_hours.

**Correction proposée.** Choisir une seule source. Soit le champ de l'année accepte « vide = réglage général » (NULL conservé, affichage de la valeur héritée en aide), soit le champ de Réglages est retiré au profit de celui de l'année. Dans les deux cas, préremplir admin-annees.php avec Psc_School_Year::lock_hours() au lieu de (int) NULL, et aligner la documentation.

**Contre-vérification (confirmé).** Les deux volets sont exacts. (1) psc_lock_hours() ne lit l'option que si school_years.lock_hours est NULL (includes/helpers/lock.php:49-54), or Psc_School_Year::save() écrit toujours un entier (includes/class-psc-school-year.php:380-400), y compris pour l'année créée d'office par ensure_default() (l.489) : le champ de Réglages (templates/admin-settings.php:136-137, enregistré par includes/class-psc-admin-config.php:154-155) est donc sans effet et réaffiche la valeur de l'année ; le docblock de lock.php:33-37 qualifie d'ailleurs l'option de « repli historique », mais ni l'écran ni documentation/configuration/services-tarifs.md:32-36 ne le disent. (2) Psc_School_Years::create() insère sans lock_hours (includes/class-psc-school-years.php:179-186, seul appelant de production : includes/class-psc-admin-school-years.php:50), le gabarit affiche (int) NULL = 0 (templates/admin-annees.php:91) et handle_save_school_year_config() renvoie ce 0 à save() (includes/class-psc-admin-school-years.php:167, 184) ; aucune autre écriture de lock_hours n'existe (grep sur includes/, templates/, bin/). Le scénario se produit à chaque rentrée, dès que l'année ajoutée devient l'année courante (Psc_School_Year::active(), l.80-87) et que la mairie y saisit des vacances : le verrou passe à 0 pour toutes les familles sans message. Aucune décision de la feuille de route §6 ni d'AGENTS.md n'en fait un choix assumé ; la correction proposée est adaptée (préremplir avec Psc_School_Year::lock_hours() et n'avoir qu'une source).

<a id="adm-01"></a>

### ADM-01 — L'activation marque le schéma à jour sans jouer les migrations 4.20.0 et 4.22.0

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-installer.php:9-16`, `includes/class-psc-installer.php:73-77`, `includes/class-psc-installer.php:212-226`, `periscolaire-registration.php:93-94`, `includes/migrations/4-20-0.php:30-34`, `includes/migrations/4-22-0.php:32-33`, `bin/verify-migrations.php:231`

**Constat.** Psc_Installer::activate() enchaîne create_tables(), ensure_audit_chain_v2() et migrate_4_17_0(), puis écrit psc_db_version = DB_VERSION. Il ne parcourt pas STEPS, ne passe pas par run_step() (erreurs SQL ignorées), ne contrôle pas MIN_UPGRADE_FROM et ne prend pas le verrou. Sur un site existant en schéma antérieur à 4.20.0, désactivé avant le remplacement des fichiers puis réactivé, les étapes 4.20.0 et 4.22.0 ne sont jamais jouées : maybe_upgrade() voit ensuite une version à jour. Conséquences silencieuses : les colonnes food_allergies et food_allergy_consent_at restent en base et le texte n'est pas converti en signalement (décision RGPD-10), attendance.present reste NOT NULL alors que le pointage à trois états écrit NULL, et Maintenance affiche « Fait ». Les en-têtes des migrations annoncent pourtant « pendant une montée de version ou une activation ». Le chemin documenté (téléversement sans désactivation) n'est pas touché. bin/verify-migrations.php n'exerce activate() que sur un schéma vierge.

**Preuve.** installer:14-16 « self::migrate_4_17_0(); self::store_constraints_state(); update_option('psc_db_version', self::DB_VERSION); » alors que STEPS (l.73-77) déclare aussi '4.20.0' => 'migrate_4_20_0' et '4.22.0' => 'migrate_4_22_0', parcourus seulement par run_migrations() (l.212).

**Correction proposée.** Dans activate(), si psc_db_version existe et diffère de DB_VERSION, déléguer à run_migrations() sous verrou (ou ne pas écrire la version et laisser maybe_upgrade() faire le travail) ; n'écrire DB_VERSION directement que sur une installation vierge. Ajouter à bin/verify-migrations.php le scénario « activation sur un schéma 4.15.0 ».

**Contre-vérification (confirmé).** Le défaut existe tel que décrit : includes/class-psc-installer.php:9-16 enchaîne create_tables(), ensure_audit_chain_v2(), migrate_4_17_0() puis écrit DB_VERSION, sans parcourir STEPS (l.73-77, lus seulement par run_migrations() l.212), sans run_step(), sans MIN_UPGRADE_FROM ni verrou ; has_pending_work() (l.141-147) ne voit ensuite plus rien à faire et Maintenance juge « Fait » sur la seule égalité de version (includes/class-psc-admin-maintenance.php:146). Sur un schéma &lt; 4.20.0, create_tables() garde même les colonnes d'époque (upgrade_before(), l.870-877), et rien ne rejoue 4-20-0.php:30-39 ni 4-22-0.php:32-33 alors que Psc_Sidscm écrit present = NULL (includes/class-psc-sidscm.php:917). Aucun garde-fou en amont : le hook d'activation appelle activate() directement (periscolaire-registration.php:93-94), plugins_loaded étant déjà passé. Gravité ramenée à moyenne : le chemin documenté et testé (téléversement avec remplacement, documentation/installation/deploiement-zip.md étape 6 ; .github/workflows/release.yml:214-218 « install --force » sans désactivation) ne passe pas par activate() — j'ai vérifié dans le cœur WordPress que Plugin_Upgrader::install() ne désactive pas l'extension ; il faut une désactivation manuelle avant remplacement, non documentée mais non déconseillée, avec un effet silencieux et sans reprise. La correction proposée est correcte (déléguer à run_migrations() sous verrou convient aussi à une base vierge, $current vide sautant les étapes) ; rien dans docs/feuille-de-route.md ne couvre ce point.

<a id="adm-03"></a>

### ADM-03 — Tableau de bord : une commande fournisseur en échec ou en attente est affichée « envoyée »

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : MEN-01.

**Emplacements** : `includes/class-psc-admin.php:853-864`, `includes/class-psc-supplier-orders.php:197-205`, `includes/class-psc-supplier-orders.php:219-222`, `includes/class-psc-supplier-orders.php:236`, `includes/class-psc-admin.php:842-849`

**Constat.** La ligne « Commande fournisseur — semaine du … » du tableau de bord considère la commande envoyée dès qu'une ligne existe pour la semaine. Or Psc_Supplier_Orders::send() enregistre la commande avec sent_at NULL avant l'envoi, et la ligne reste en base si le courriel échoue (« en échec et relançable »). La mairie voit alors une coche et « envoyée » alors que le fournisseur n'a rien reçu. La ligne voisine du menu teste bien $menu->sent_at : la même règle « envoyé » est codée de deux façons dans la même méthode.

**Preuve.** admin.php:853-855 « $order_sent = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . psc_table('supplier_orders') . ' WHERE semaine_debut = %s', $next_week)); » ; supplier-orders.php:204 « 'sent_at' => null, » ; supplier-orders.php:236 : sent_at n'est daté que dans deliver(), après un envoi accepté.

**Correction proposée.** Ajouter « AND sent_at IS NOT NULL » à la requête, et distinguer un troisième état « en échec, à relancer » quand une ligne existe sans sent_at (lien vers l'écran de commande).

**Contre-vérification (confirmé).** includes/class-psc-admin.php:853-864 teste la seule existence d'une ligne pour la semaine, alors que Psc_Supplier_Orders::send() insère avec sent_at NULL avant l'envoi (includes/class-psc-supplier-orders.php:197-205) et que sent_at n'est daté que dans deliver() après un envoi accepté (l.236) ; la ligne du menu, quinze lignes plus haut, teste bien $menu->sent_at (class-psc-admin.php:842-849). Une commande en échec ou en attente s'affiche donc cochée « envoyée » au tableau de bord. Gravité ramenée à moyenne : l'écran de commande signale l'échec au moment de l'envoi (includes/class-psc-admin-cantine.php:197-203, code psc_mail_failed) et son historique affiche « Échec de l’envoi » avec le bouton de relance (templates/admin-supplier-orders.php:241-253) ; seul le rappel du tableau de bord est faux, mais c'est lui qui est censé relancer la mairie. La correction (AND sent_at IS NOT NULL, plus un état « en échec, à relancer ») est juste ; la clé sur semaine_debut n'étant pas unique, la condition doit bien porter sur l'existence d'une ligne envoyée.

<a id="adm-05"></a>

### ADM-05 — Habilitations : enregistrer le profil d'un administrateur lui fixe les sept capacités à titre individuel

**Gravité** : moyenne · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin.php:104`, `includes/class-psc-admin.php:114-119`, `includes/class-psc-admin.php:76-79`

**Constat.** Les cases du profil sont cochées d'après has_cap(), donc cochées pour un administrateur par son rôle. À l'enregistrement, chaque case cochée devient une capacité individuelle (add_cap sur l'utilisateur). Le hook edit_user_profile_update s'exécute avant le changement de rôle : rétrograder un administrateur depuis son profil, cases laissées telles quelles, lui laisse les sept habilitations (dont psc_manage_config, psc_view_health et psc_view_audit) malgré son nouveau rôle. Le même effet se produit à chaque enregistrement de son propre profil (changement de mot de passe). À l'inverse, décocher une case pour un administrateur est sans effet : remove_cap ne retire que le niveau utilisateur, et la case revient cochée.

**Preuve.** admin.php:104 « checked($user->has_cap($cap), true, false) » ; l.117-118 « if (in_array($cap, $selected, true)) $user->add_cap($cap); else $user->remove_cap($cap); ».

**Correction proposée.** Afficher et enregistrer uniquement les capacités individuelles (isset($user->caps[$cap])) ; pour une capacité héritée du rôle, case désactivée avec la mention « accordée par le rôle ». Ne pas appeler add_cap quand le rôle l'accorde déjà.

**Contre-vérification (confirmé).** Les cases sont cochées d'après has_cap(), rôle compris (includes/class-psc-admin.php:104), et chaque case cochée devient une capacité individuelle par add_cap() (l.116-118) ; le rôle administrateur porte les sept capacités de psc_domain_capability_keys() (includes/helpers/core.php:51-53, accordées par sync_roles(), includes/class-psc-installer.php:40-52). J'ai vérifié dans le cœur que edit_user_profile_update et personal_options_update sont déclenchés avant edit_user() (wp-admin/user-edit.php), et que WP_User::set_role() ne retire que la clé du rôle dans caps : les capacités individuelles survivent à une rétrogradation, y compris faite plus tard depuis la liste des utilisateurs une fois le profil enregistré une première fois (l.78-79 couvrent aussi son propre profil). remove_cap() ne touchant que le niveau utilisateur, décocher une case d'un administrateur est effectivement sans effet. Aucune garde en amont hormis edit_user, psc_manage_config et le nonce (l.110-111), tous satisfaits par un administrateur ; la feuille de route (P1-02) ne prévoit qu'une revue périodique, pas ce défaut. Gravité moyenne maintenue : maintien d'accès à des données d'enfants (psc_view_health, psc_view_audit) après retrait du rôle, mais déclenché seulement par une action d'administrateur et visible ensuite sur le profil ; la correction proposée (n'afficher et n'écrire que les capacités individuelles) est correcte.

<a id="adm-04"></a>

### ADM-04 — Un agent habilité à la seule configuration (ou au seul journal d'audit) arrive sur une page refusée

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin.php:21-27`, `includes/class-psc-admin.php:184-185`, `includes/class-psc-admin.php:219-223`, `includes/class-psc-admin.php:308-315`, `includes/class-psc-admin.php:334-339`, `documentation/installation/acces-agents.md:27`

**Constat.** Les intitulés « Communication » et « Administration » sont visibles pour deux habilitations au choix (section_cap() renvoie 'read'), mais leur redirection vise toujours la première entrée, qui n'en exige qu'une. Avec psc_manage_config seul, le premier sous-menu accessible est psc-section-communication : WordPress en fait la cible du menu « Périscolaire », redirect_section_slugs() renvoie vers psc_conversations (psc_manage_messages requis), d'où un refus d'accès. Même mécanique pour psc_view_audit seul : psc-section-configuration renvoie vers psc_school_calendar_v2 (psc_manage_config requis). La documentation promet que l'agent « arrive directement sur son premier écran autorisé ». Constat tiré de la lecture du code, non rejoué ; aucun test ne couvre ces deux profils.

**Preuve.** admin.php:23 « 'psc-section-communication' => 'psc_conversations', » ; l.184 « self::section_cap(array('psc_manage_messages', 'psc_manage_config')) » ; l.185 : psc_conversations exige 'psc_manage_messages' ; l.313 « wp_safe_redirect(admin_url('admin.php?page=' . self::SECTION_TARGETS[$page])); » sans contrôle de capacité.

**Correction proposée.** Dans redirect_section_slugs(), choisir la première page de la section que l'utilisateur peut ouvrir (liste ordonnée de couples page/capacité par section) au lieu d'une cible unique. Ajouter un test Playwright par profil mono-habilitation.

**Contre-vérification (confirmé).** La mécanique est exacte à la lecture du plugin et du cœur WordPress (relu dans le conteneur de test, sans rejouer le parcours) : add_submenu_page() n'enregistre pas une entrée dont la capacité manque, et le lien du menu parent pointe vers la première entrée restante. Avec psc_manage_config seul, cette première entrée est psc-section-communication (capacité 'read' via section_cap(), includes/class-psc-admin.php:184, 334-339), que redirect_section_slugs() renvoie sans contrôle vers psc_conversations (l.23, 313), page réservée à psc_manage_messages (l.185) : refus 403. Même chose pour psc_view_audit seul : psc-section-configuration (l.219) vers psc_school_calendar_v2, réservé à psc_manage_config (l.223). documentation/installation/acces-agents.md:27 promet l'inverse et tests/capabilities.spec.ts ne couvre que « facturation seule » (l.89). Gravité ramenée à basse : aucun accès indu, les entrées réelles du sous-menu restent cliquables, et seuls deux profils mono-habilitation rares sont touchés. La correction proposée est bonne, à appliquer aussi au callback section_redirect() (l.341-346) qui porte la même cible unique.

<a id="adm-06"></a>

### ADM-06 — Réglages : une saisie invalide est traitée de quatre façons selon le champ, dont deux sans message

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : PRA-17 (partiel, feuille de route §1) : la migration vers la Settings API reste ouverte ; l'écart de traitement des erreurs n'y est pas décrit.

**Emplacements** : `includes/class-psc-admin-config.php:97`, `includes/class-psc-admin-config.php:142-144`, `includes/class-psc-admin-config.php:198-202`, `includes/class-psc-admin-config.php:231-239`, `includes/class-psc-admin-config.php:257-263`, `includes/class-psc-admin-config.php:279`, `includes/class-psc-admin-config.php:308-311`, `templates/admin-settings.php:184`

**Constat.** Dans le même formulaire : (a) IBAN, BIC ou ICS invalide : wp_die(), rien n'est enregistré ; (b) e-mails de confidentialité et adresse du calendrier invalides : ancienne valeur conservée et message d'erreur ; (c) adresse de la mairie, adresse des échanges et e-mail de contact invalides : valeur vidée sans message, avec « Réglages enregistrés », les notifications repartant vers l'adresse d'administration du site ; (d) fenêtre de réinscription : dates enregistrées sans contrôle d'ordre, une fenêtre inversée ou à une seule date n'ouvre jamais l'onglet, sans message. Le cas (c) est atteignable : type="email" accepte « mairie@serveur », que is_email() refuse. Enfin, si le calendrier et la confidentialité sont refusés ensemble, seul le premier message s'affiche.

**Preuve.** l.199 « update_option('psc_mairie_email', is_email($mairie_mail) ? $mairie_mail : ''); » face à l.235-238 « elseif (is_email($raw)) { update_option(...) } else { $privacy_refused = true; } » ; l.97 « $ics_refused ? 'ics_url_refused' : ($privacy_refused ? 'privacy_refused' : 'saved') ».

**Correction proposée.** Appliquer la règle (b) à tous les champs : valeur invalide refusée, précédente conservée, liste des champs refusés transmise à l'écran (un seul message qui les énumère). Valider début ≤ fin pour la réinscription.

**Contre-vérification (confirmé).** Les quatre traitements coexistent bien dans handle_save_settings() : wp_die() pour IBAN/BIC/ICS (includes/class-psc-admin-config.php:142-144), refus avec conservation et message pour la confidentialité et le calendrier (l.231-248, 257-263), vidage silencieux pour l'adresse de la mairie, celle des échanges et l'e-mail de facturation (l.198-202, 279) suivi de « Réglages enregistrés », et dates de réinscription écrites sans contrôle d'ordre (l.308-311) alors que reinscription_window_open() exige début ≤ aujourd'hui ≤ fin (includes/class-psc-frontend-reinscription.php:26-32). La ligne 97 n'affiche qu'un message quand calendrier et confidentialité sont refusés ensemble, et le champ type="email" (templates/admin-settings.php:184) laisse passer une adresse sans point que is_email() rejette. Gravité ramenée à basse : il faut une saisie invalide, les adresses vidées retombent sur l'adresse d'administration du site (includes/helpers/settings.php:78-84, repli annoncé sous le champ), et aucune donnée n'est perdue ni exposée ; le risque réel est une notification partant vers une autre boîte ou une fenêtre de réinscription qui ne s'ouvre pas, sans message. Le point voisin PRA-17 de docs/feuille-de-route.md (l.28, statut partiel, priorité faible) ne porte que sur la Settings API et ne couvre pas cette incohérence ; la correction proposée (règle unique « refus, valeur conservée, message qui énumère » et contrôle début ≤ fin) est adaptée.

<a id="adm-07"></a>

### ADM-07 — Réglages des intervenants : aides contredites par le code, état « révoqué » jamais atteignable

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P1-01 (mis de côté, feuille de route §3) pour les permissions par fonction ; les aides fausses et l'état mort n'y figurent pas.

**Emplacements** : `templates/admin-settings.php:547`, `templates/admin-settings.php:573-577`, `templates/admin-settings.php:584`, `includes/class-psc-sidscm.php:306-321`, `includes/class-psc-sidscm.php:217`, `includes/class-psc-sidscm.php:232`, `includes/class-psc-sidscm.php:275`, `includes/class-psc-sidscm.php:308`

**Constat.** L'aide du code partagé affirme : « Laisser vide désactive complètement l'accès à cette page (personne ne peut la déverrouiller) ». C'est faux dès qu'une identité individuelle existe : authenticate() accepte les codes individuels sans lire le code partagé, et celui-ci n'est plus lu du tout (le champ reste pourtant affiché en clair et modifiable). L'introduction parle encore d'« un simple code d'accès — pas de compte à créer ». Une mairie qui vide le champ pour couper l'accès en urgence ne coupe rien. Par ailleurs, revoked_at est testé à trois endroits mais ne peut jamais être renseigné : le formulaire ne l'envoie pas et sanitize_intervenants() le relit dans la ligne postée, pas dans l'ancienne.

**Preuve.** sidscm.php:321 « if (!$rows && self::code_valid($code)) { » (code partagé accepté seulement sans identité) ; sidscm.php:275 « 'revoked_at' => !empty($row['revoked_at']) ? sanitize_text_field($row['revoked_at']) : '', » où $row vient de $_POST et aucun champ revoked_at n'existe dans admin-settings.php:589-603.

**Correction proposée.** Réécrire les deux aides ; masquer ou désactiver le code partagé quand des identités existent, en disant comment couper l'accès (décocher « Actif »). Supprimer revoked_at ou l'alimenter réellement (bouton « Révoquer » qui date le retrait).

**Contre-vérification (confirmé).** Les citations sont exactes : l'aide de templates/admin-settings.php:577 affirme que vider le code partagé « désactive complètement l'accès », alors que includes/class-psc-sidscm.php:306-318 authentifie les codes individuels sans lire ce code, et que code_valid() n'est appelé qu'en :321 sous « !$rows ». revoked_at n'existe que dans class-psc-sidscm.php (:217, :232, :275, :308), aucun champ du formulaire (admin-settings.php:589-603) ne le poste, et sanitize_intervenants() le lit dans la ligne postée (:275) et non dans $old : il vaut toujours ''. Rien ne l'invalide : P1-01 et P3-02 de la feuille de route (l.59, l.79) portent sur les permissions par fonction et la documentation, pas sur ces aides. Je baisse la gravité à basse : l'aide voisine (admin-settings.php:584) dit déjà que « décocher désactive l'accès » et que l'ancien code partagé n'est plus accepté dès qu'une identité existe, et revoked_at est un état mort sans effet fonctionnel. La correction est incomplète : masquer le champ ne suffit pas, car supprimer toutes les identités (nom vidé, :257) réactive silencieusement le code partagé resté en base (:321) ; il faut le vider ou le neutraliser une fois des identités créées.

<a id="adm-08"></a>

### ADM-08 — Tableau de bord : l'année affichée et le nombre d'« enfants actifs » reposent sur deux définitions de l'année

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : ANN-09.

**Emplacements** : `includes/class-psc-admin.php:789-794`, `includes/class-psc-admin.php:866-884`, `includes/class-psc-admin-maintenance.php:99`, `includes/class-psc-school-year.php:80-87`, `includes/class-psc-school-years.php:86-95`, `templates/admin-dashboard.php:8-13`

**Constat.** La carte « Année scolaire » et l'alerte de fin d'année utilisent Psc_School_Year::active() : l'année qui couvre aujourd'hui, sinon la plus récente. La carte « Enfants actifs » et le contrôle « Une année scolaire est active » de Maintenance utilisent Psc_School_Years::active_id() : l'année au statut 'active'. L'été, ou entre la rentrée et le passage d'année, le tableau de bord affiche donc l'année suivante (souvent en préparation) à côté d'un effectif compté sur l'année précédente. L'alerte « L'année scolaire se termine dans N jours » ne se déclenche pas non plus pour l'année réellement active dès qu'une année plus récente existe.

**Preuve.** admin.php:789 « $annee = Psc_School_Year::active(); » puis l.793 « Psc_School_Years::inscrit_sql('c.id', Psc_School_Years::active_id()) » ; school-year.php:86 « return $rows ? $rows[0] : null; » ; school-years.php:91 « WHERE statut = 'active' ».

**Correction proposée.** Afficher sur le tableau de bord l'année administrative (statut 'active') pour la carte, l'effectif et l'alerte de fin d'année, et signaler à part l'année en préparation quand elle existe.

**Contre-vérification (confirmé).** Le mélange existe : includes/class-psc-admin.php:789 alimente la carte « Année scolaire » (templates/admin-dashboard.php:8-13) avec Psc_School_Year::active() (année couvrant aujourd'hui, sinon la plus récente, class-psc-school-year.php:80-87), alors que :793 compte les enfants sur Psc_School_Years::active_id() (statut 'active', class-psc-school-years.php:86-100). Les deux définitions sont un choix documenté (class-psc-school-year.php:24-31) et l'activation reste un geste manuel de la mairie (class-psc-school-year.php:347, class-psc-admin-school-years.php:57), donc la fenêtre de divergence est réelle entre la fin d'une année et l'activation de la suivante, dès que celle-ci est créée ; aucune décision de la feuille de route ne couvre ce mélange sur le tableau de bord. En revanche la partie sur l'alerte est fausse : pendant les 30 derniers jours, l'année active couvre aujourd'hui et est donc renvoyée en premier (class-psc-school-year.php:83-85), l'alerte de class-psc-admin.php:874-878 se déclenche même si une année plus récente existe ; seul le message « terminée — configurez la suivante » (:879) disparaît, à juste titre puisque la suivante est configurée. Gravité ramenée à basse : écart d'affichage transitoire, sans effet sur les données. La correction reste valable pour la carte et l'effectif, mais n'a pas à toucher l'alerte ; un rappel « année suivante à activer » serait plus utile.

<a id="adm-09"></a>

### ADM-09 — Alerte des contraintes : une clé RESTRICT est annoncée « suppression en cascade », et deux branches sont mortes

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin.php:746-748`, `includes/class-psc-admin.php:776-780`, `includes/class-psc-installer.php:545-549`, `includes/class-psc-installer.php:662`, `includes/class-psc-installer.php:690`

**Constat.** constraint_label() ne distingue que SET NULL ; toute autre action est libellée « suppression en cascade ». Les cinq clés RESTRICT vers document_versions seraient donc présentées à tort comme des cascades. Les deux derniers retours (CHECK sur registrations.service, « dirty » ou par défaut) ne correspondent à aucune entrée produite par Psc_Installer, qui n'émet que des CHECK sur school_years, child_school_years et envois. Ils servent seulement de libellé erroné pour tout type inconnu.

**Preuve.** admin.php:746-748 « $constraint['action'] === 'SET NULL' ? __('mise à null à la suppression', …) : __('suppression en cascade', …) » ; installer.php:545 « array('parents', 'reglement_version_id', 'document_versions', 'RESTRICT'), » ; admin.php:780 « return __('Contrainte CHECK sur registrations.service (codes de prestation autorisés).', …); ».

**Correction proposée.** Ajouter le libellé RESTRICT (« suppression refusée tant que la ligne est citée »), supprimer les deux branches registrations.service et terminer par un libellé générique (table.colonne).

<a id="adm-10"></a>

### ADM-10 — Doublons dans l'installateur, les helpers de réglages et les alertes d'administration

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-installer.php:644-665`, `includes/class-psc-installer.php:672-693`, `includes/class-psc-installer.php:778-783`, `includes/migrations/4-22-0.php:28-31`, `includes/helpers/settings.php:78-93`, `includes/class-psc-admin.php:440-444`, `includes/class-psc-admin.php:590-593`, `includes/class-psc-admin.php:628-631`, `includes/class-psc-admin.php:670-674`, `includes/class-psc-admin.php:704-708`

**Constat.** (1) ensure_envois_status_constraint() est la copie ligne pour ligne de ensure_status_constraint() avec la table et les valeurs en dur. (2) La sonde IS_NULLABLE est écrite deux fois (clear_orphans() et migration 4.22.0) à côté de column_exists(), présentée comme la sonde partagée. (3) psc_mairie_email() et psc_conversations_email() ont le même corps à l'option près. (4) Cinq alertes répètent le même préambule de trois lignes (capacité, écran courant, écran psc_ ou tableau de bord WordPress).

**Preuve.** installer.php:687 « $wpdb->query("ALTER TABLE $t ADD CONSTRAINT `$name` CHECK (statut IN ('a_envoyer','accepte','echec'))"); » face à l.659 « CHECK (statut IN ($values)) » ; settings.php:79-82 et 88-91 : « if (!$mail || !is_email($mail)) { $mail = get_option('admin_email'); } » deux fois.

**Correction proposée.** Appeler ensure_status_constraint('envois', "'a_envoyer','accepte','echec'") et supprimer la copie ; ajouter Psc_Installer::column_nullable() ; factoriser une lecture d'option e-mail avec repli ; extraire le préambule des alertes dans une méthode privée.

<a id="adm-11"></a>

### ADM-11 — Maintenance : étape 4 figée sur un modèle de la 5.28.0, paramètre « il » jamais affiché, relance qui rejoue et ignore le stockage

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-maintenance.php:176`, `includes/class-psc-admin-maintenance.php:51-52`, `includes/class-psc-admin-maintenance.php:128`, `includes/class-psc-admin-maintenance.php:157`, `includes/class-psc-admin-maintenance.php:145-147`, `includes/class-psc-admin-maintenance.php:79`

**Constat.** (1) L'état déclaratif est remis à zéro à chaque PSC_VERSION, mais le libellé de l'étape 4 demande toujours de relire les « nouveaux » modèles « dont Réinscription retirée par la famille », écrit en 5.28.0 (25/09/2026). En 5.46.0 la mairie est invitée à relire un modèle vieux de dix-huit versions, et le rappel du tableau de bord revient à chaque correctif. (2) Le nombre de valeurs illisibles est passé dans l'URL et relu dans page(), mais aucun message ne l'utilise. (3) handle_relancer() rappelle maybe_upgrade(), déjà exécuté dans la même requête sur plugins_loaded. Il répond « La base de données est à jour » sans regarder psc_storage_move_failed, alors que l'étape reste « Bloquant » pour ce motif.

**Preuve.** admin-maintenance.php:176 « __('Nouveaux modèles d’e-mails relus (dont « Réinscription retirée par la famille »).', …) » ; maintenance.php:146 « $ok = get_option('psc_db_version') === Psc_Installer::DB_VERSION && !get_option('psc_migration_failed'); » face à l.79 « … && !is_array($failed) && empty($storage); ».

**Correction proposée.** Tenir la liste des modèles nouveaux par version (ou retirer la citation) et ne réinitialiser l'état que sur changement de version mineure ; supprimer « il » ou l'afficher ; faire répondre handle_relancer() d'après steps()['base']['status'].

<a id="adm-12"></a>

### ADM-12 — Code mort : redirection par callback des intitulés de section, anciens transients de détection de page

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin.php:341-346`, `includes/class-psc-admin.php:175`, `includes/class-psc-admin.php:184`, `includes/class-psc-admin.php:192`, `includes/class-psc-admin.php:197`, `includes/class-psc-admin.php:219`, `includes/helpers/settings.php:262-264`

**Constat.** (1) La fermeture renvoyée par section_redirect() ne s'exécute jamais : redirect_section_slugs() intercepte les cinq slugs sur admin_init et termine la requête avant tout callback (le docblock de cette méthode le dit). Ses cibles sont en outre recopiées en dur dans menu(), alors que SECTION_TARGETS se présente comme la seule source de vérité. (2) psc_shortcode_page_id_flush() supprime encore psc_form_page_lookup et psc_sidscm_page_lookup, que plus aucun code n'écrit (grep : seules occurrences) et qui expiraient d'eux-mêmes en 24 h.

**Preuve.** admin.php:175 « …, 'psc-section-cantine', self::section_redirect('psc_inscriptions')); » face à l.22 « 'psc-section-cantine' => 'psc_inscriptions', » ; settings.php:263-264 « delete_transient('psc_form_page_lookup'); delete_transient('psc_sidscm_page_lookup'); ».

**Correction proposée.** Passer '__return_null' (ou un callback commun minimal) aux cinq intitulés et supprimer section_redirect() ; retirer les deux delete_transient hérités.

<a id="adm-13"></a>

### ADM-13 — Libellés de navigation périmés dans Réglages, intitulé de menu non traduisible

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-settings.php:138`, `templates/admin-settings.php:237-238`, `templates/admin-settings.php:282-283`, `templates/admin-settings.php:515`, `includes/class-psc-admin.php:203`

**Constat.** Quatre aides renvoient à des entrées de menu qui n'existent plus depuis la réorganisation du 24/10/2026 : « Périscolaire > Années scolaires » (deux fois), « Périscolaire > Calendrier scolaire », « Périscolaire > Demandes ». Les écrans s'appellent « Année scolaire » (section Administration) et « Demandes d'inscription » (section Familles). L'entrée « Assurances scolaires » est la seule du menu écrite sans __() (AGENTS §4.2).

**Preuve.** admin-settings.php:138 « Ce délai peut aussi être ajusté par année scolaire (Périscolaire > Années scolaires). » ; admin.php:203 « add_submenu_page('psc_dashboard', 'Assurances scolaires', 'Assurances scolaires', 'psc_manage_families', 'psc_assurances', … ».

**Correction proposée.** Reprendre les intitulés réels (« Administration › Année scolaire », « Familles › Demandes d'inscription ») et envelopper « Assurances scolaires » dans __().

<a id="adm-14"></a>

### ADM-14 — uninstall.php : l'emplacement par défaut des documents n'est couvert que par l'option mémorisée

**Gravité** : basse · **Catégorie** : données personnelles · **Effort** : S · **Contre-vérification** : non faite

**Recoupe** : SDO-12.

**Emplacements** : `uninstall.php:71`, `uninstall.php:129-144`, `includes/helpers/files.php:59`, `includes/class-psc-installer.php:382-384`, `includes/class-psc-installer.php:445`

**Constat.** La liste en dur des dossiers à purger cite wp-content/psc-private (que psc_private_dir() ne renvoie plus), uploads/psc-private et uploads/periscolaire, mais pas l'emplacement par défaut actuel, dirname(ABSPATH)/psc-private. Celui-ci n'est effacé que si l'option psc_private_dir_path a été enregistrée, ce que sync_private_dir() ne fait pas quand PHP tourne en root. De même, le dossier source d'un déménagement inachevé (psc_storage_move_failed[...]['depuis']) n'est pas purgé, alors qu'il contient encore des documents nominatifs.

**Preuve.** uninstall.php:130-134 « $targets = array(WP_CONTENT_DIR . '/psc-private', trailingslashit($upload['basedir']) . 'psc-private', trailingslashit($upload['basedir']) . 'periscolaire'); » ; files.php:59 « $dir = dirname(rtrim(ABSPATH, '/\\')) . '/psc-private'; ».

**Correction proposée.** Ajouter dirname(ABSPATH) . '/psc-private' à $targets et y verser les chemins « depuis » lus dans psc_storage_move_failed avant la purge des options.

<a id="adm-15"></a>

### ADM-15 — Nom du créancier : deux valeurs par défaut selon l'endroit, et un repli neutralisé au premier enregistrement des réglages

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Recoupe** : FAC-13.

**Emplacements** : `includes/class-psc-invoices.php:1220`, `includes/class-psc-invoices.php:489-492`, `includes/class-psc-sepa-export.php:31`, `includes/class-psc-sepa-mandate.php:38`, `templates/guest-request.php:156`, `templates/portal-profil.php:151`, `includes/class-psc-admin-config.php:283-287`

**Constat.** psc_billing_org_name est lu à six endroits : quatre replient sur le nom du site, deux (export pain.008 et empreinte du PDF) sur la chaîne vide. Le repli ne joue que tant que l'option n'existe pas. save_billing() écrit toujours l'option, même vide : après un premier enregistrement des réglages avec le champ vide, la ligne « Créancier : » du mandat SEPA montré aux familles et l'en-tête des factures sont vides partout.

**Preuve.** invoices.php:1220 « 'name' => get_option('psc_billing_org_name', get_bloginfo('name')), » ; sepa-export.php:31 « 'name' => get_option('psc_billing_org_name', ''), » ; admin-config.php:285-286 « $val = isset($_POST[$post_key]) ? call_user_func($sanitizer, wp_unslash($_POST[$post_key])) : ''; update_option($option, $val); ».

**Correction proposée.** Créer un accesseur unique (par exemple psc_billing_org_name()) qui applique le repli sur le nom du site quand la valeur est vide, et l'utiliser aux six endroits.

<a id="adm-16"></a>

### ADM-16 — AGENTS.md et documentation des tâches planifiées en décalage avec le code de l'installateur et des crons

**Gravité** : basse · **Catégorie** : outillage · **Effort** : S · **Contre-vérification** : non faite

**Recoupe** : COH-10.

**Emplacements** : `AGENTS.md:22`, `includes/class-psc-installer.php:73`, `documentation/installation/taches-planifiees.md:20-21`, `documentation/installation/taches-planifiees.md:38`, `includes/class-psc-envois.php:128`, `includes/class-psc-retention.php:107-112`, `includes/class-psc-login-tokens.php:33`, `includes/class-psc-installer.php:317`, `includes/class-psc-admin.php:597-602`

**Constat.** (1) AGENTS.md demande de déclarer une migration « dans Psc_Installer::MIGRATIONS » : la constante s'appelle STEPS, MIGRATIONS n'existe nulle part. (2) La page des tâches planifiées annonce « deux événements » ponctuels alors que psc_envois_lot en est un troisième. Elle décrit psc_cleanup_requests sans la purge des demandes en attente à 180 jours ni celle des jetons de connexion expirés, et psc_purge_departed_children sans les trois autres purges qu'il lance (foyers sans enfant, factures, attestations). (3) Pour un schéma trop ancien (étape « version »), le journal d'audit écrit « elle reprendra à cette étape », alors que l'alerte affichée dit à raison que rien ne se débloquera seul.

**Preuve.** AGENTS.md:22 « déclaré dans `Psc_Installer::MIGRATIONS` » face à installer.php:73 « const STEPS = array( » ; taches-planifiees.md:38 « Deux événements sont déclenchés à l'usage » face à envois.php:128 « wp_schedule_single_event(time() + max(0, (int) $delai), 'psc_envois_lot', $args); ».

**Correction proposée.** Corriger AGENTS.md (STEPS) ; compléter le tableau et la liste des tâches ponctuelles ; donner à l'étape « version » un résumé d'audit distinct.

<a id="adm-17"></a>

### ADM-17 — « Semaine prochaine » du tableau de bord calculée en UTC (écart à AGENTS §4.1)

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Recoupe** : COH-09.

**Emplacements** : `includes/class-psc-admin.php:832`, `includes/class-psc-admin.php:874`, `includes/class-psc-admin-cantine.php:168`, `includes/class-psc-admin-cantine.php:321`, `includes/class-psc-admin-menu-print.php:24`

**Constat.** Le point de départ de la « semaine prochaine » est gmdate('Y-m-d', strtotime('+7 days')), donc la date UTC, alors que la même méthode utilise current_time('Y-m-d') quarante lignes plus bas et que l'onglet Imprimer part lui aussi de l'heure du site. Le lundi entre minuit et 1 h ou 2 h (heure de Paris), le tableau de bord et les écrans Menus et Commande fournisseur visent encore la semaine qui vient de commencer. Effet limité à ce créneau.

**Preuve.** admin.php:832 « $next_week = psc_next_open_week(gmdate('Y-m-d', strtotime('+7 days'))); » face à l.874 « strtotime(current_time('Y-m-d')) » et menu-print.php:24 « psc_next_open_week(current_time('Y-m-d')) ».

**Correction proposée.** Remplacer par wp_date('Y-m-d', time() + 7 \* DAY_IN_SECONDS) aux trois endroits, idéalement dans un helper psc_next_week_start().
