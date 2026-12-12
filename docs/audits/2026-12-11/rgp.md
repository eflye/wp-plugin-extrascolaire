# Audit du 11/12/2026 — Protection des données, journal et chiffrement

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre lu en entier (journal d'audit, écran et gabarit, Psc_Privacy, Psc_Retention et son registre, rotation de clé, crypto, documentation/rgpd.md), avec suivi des appels dans Psc_Admin_Familles, Psc_Parents, Psc_Requests, Psc_Conversations, Psc_Envois et l'installateur ; rien n'a été exécuté (ni tests ni scripts verify), et l'instrumentation sémantique de chaque handler métier n'a pas été relue une à une. Le socle est sain : les 136 hooks admin_post / wp_ajax figurent tous au registre d'audit et tous les codes passés à Psc_Audit::log() sont déclarés ; les trois emplacements chiffrés (parents.sepa_iban, requests.sepa_iban, option psc_billing_org_iban) sont bien les seuls et tous couverts par la rotation ; les critères de la simulation de rétention sont identiques à ceux des purges réelles, avec des horloges cohérentes (wp_date pour les colonnes en heure du site, gmdate pour le journal et les échéances) ; la désinstallation procède par préfixe et n'oublie aucune table. Les ajouts récents (menu_propositions, menu_notes, copies à la mairie, envois) ne stockent aucune donnée de famille : seulement l'adresse du fournisseur, des identifiants et des codes. Les défauts sont de gravité moyenne ou basse, sans faille critique : l'effacement du seul second parent ne révoque pas ses accès alors que le retrait depuis le portail le fait, l'export RGPD omet plusieurs colonnes personnelles (surtout dans les demandes d'inscription et le journal), l'écran du journal perd le filtre « Code d'action » à la pagination et à l'export, et un champ de rétention vidé ramène la conservation à 30 jours. Le rapport de rétention annoncé par la documentation n'a aucun point d'entrée en production et son registre ne décrit pas toutes les purges réellement exécutées. Chemins relatifs à la racine du dépôt.

## Constats retenus (15)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [RGP-01](#rgp-01) | moyenne | incohérence | S | confirmé | L'effacement RGPD du second parent ne révoque ni ses sessions ni son lien de connexion, contrairement au retrait depuis le portail |
| [RGP-02](#rgp-02) | moyenne | données personnelles | M | confirmé | Export RGPD incomplet : colonnes personnelles absentes (demandes d'inscription, profil, scolarité, journal d'audit) |
| [RGP-04](#rgp-04) | moyenne | incohérence | S | confirmé | Durées de rétention du journal : un champ vidé enregistre 30 jours au lieu de la valeur par défaut |
| [RGP-03](#rgp-03) | basse | incohérence | S | confirmé | Journal d'audit : le filtre « Code d'action » est perdu à la pagination et ignoré par les exports CSV / ODS |
| [RGP-05](#rgp-05) | basse | incohérence | M | confirmé | Rapport de rétention : aucun point d'entrée en production, documentation erronée, registre incomplet |
| [RGP-06](#rgp-06) | basse | incohérence | S | confirmé | Export RGPD : statut d'assurance restitué brut, « approved » même sans aucun document |
| [RGP-07](#rgp-07) | basse | incohérence | S | non vérifié | Suppression d'un foyer : la demande d'un autre parent qui le cite comme second parent est supprimée en entier |
| [RGP-08](#rgp-08) | basse | incohérence | S | non vérifié | Journal d'audit : bornes de dates filtrées en UTC alors que l'écran affiche l'heure locale ; attribut datetime décalé |
| [RGP-09](#rgp-09) | basse | incohérence | S | non vérifié | Libellés qui contredisent le comportement : niveaux de rétention, « journal filtré », « (10 ans) » |
| [RGP-10](#rgp-10) | basse | incohérence | S | non vérifié | Politique des champs auditables : entrées jamais alimentées, et diffs « après » jetés pour les objets assurance et facture |
| [RGP-11](#rgp-11) | basse | incohérence | S | non vérifié | Oubli d'un enfant : la recherche par sous-chaîne sur-anonymise des lignes du reste de la famille |
| [RGP-12](#rgp-12) | basse | incohérence | S | non vérifié | Exports du journal : le CSV trace la tentative avant l'envoi, l'ODS seulement après la construction en mémoire, et pas du tout en cas de refus |
| [RGP-13](#rgp-13) | basse | données personnelles | S | non vérifié | Suppression d'un foyer : le suivi des envois n'est pas supprimé explicitement et survit quand la fiche est anonymisée |
| [RGP-14](#rgp-14) | basse | code mort | S | non vérifié | Journal d'audit : variables calculées jamais affichées, compteur jamais lu, enveloppes réservées aux scripts de vérification |
| [RGP-15](#rgp-15) | basse | redondance | S | non vérifié | Psc_Privacy : masquage d'IBAN en double et inatteignable, lecture de l'IBAN et des enfants d'une demande refaites à la main, gardes toujours vraies |

<a id="rgp-01"></a>

### RGP-01 — L'effacement RGPD du second parent ne révoque ni ses sessions ni son lien de connexion, contrairement au retrait depuis le portail

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-privacy.php:577`, `includes/class-psc-frontend-profil.php:235`, `includes/class-psc-parents.php:837`

**Constat.** La même règle (« le second parent retiré perd immédiatement tout accès ») est appliquée de deux façons. Le portail appelle Psc_Parents::revoke_access() : incrément de l'époque de session, effacement de parents.token_hash et des jetons de notification. L'effaceur RGPD vide les quatre champs second_parent_\* et ne supprime que les jetons de notification. Une session déjà ouverte par le second parent reste donc valable jusqu'à son expiration (12 h), et un lien magique qu'il vient de demander reste utilisable pendant sa durée de vie : la personne « effacée » continue de voir les enfants, le planning et les factures du foyer.

**Preuve.** class-psc-privacy.php:585-597 : `$wpdb->update(psc_table('parents'), array('second_parent_prenom' => null, …))` puis seulement `Psc_Login_Tokens::forget_parent($parent->id);`. class-psc-frontend-profil.php:232-235 : « elles meurent immédiatement (et durablement), pas « jusqu'à 12 h » » suivi de `Psc_Parents::revoke_access((int) $parent->id);`. class-psc-parents.php:841-846 : revoke_access() = `psc_bump_session_epoch($parent_id);` + `array('token_hash' => null, 'token_expires' => null)`. class-psc-parents.php:786-792 : current() ne rejette un cookie que sur la révocation individuelle ou l'époque, jamais sur l'adresse de connexion.

**Correction proposée.** Dans Psc_Privacy::erase_second_parent(), remplacer l'appel à Psc_Login_Tokens::forget_parent() par Psc_Parents::revoke_access((int) $parent->id), qui purge déjà ces jetons. Ajouter le cas à tests/integration/privacy-rights.php (session du second parent refusée après effacement).

**Contre-vérification (confirmé).** Le défaut existe tel que décrit. includes/class-psc-privacy.php:585-597 vide les quatre champs second_parent_\* par un $wpdb->update direct puis n'appelle que Psc_Login_Tokens::forget_parent() ; ni l'époque de session ni parents.token_hash ne sont touchés, alors que le retrait depuis le portail (includes/class-psc-frontend-profil.php:235) passe par Psc_Parents::revoke_access() (includes/class-psc-parents.php:837-850 : psc_bump_session_epoch + token_hash/token_expires à NULL). resolve_current() (class-psc-parents.php:784-794) ne rejette un cookie que sur révocation individuelle ou époque, jamais sur l'empreinte d'adresse : la session du second parent effacé reste valable jusqu'à 12 h (includes/helpers/session.php:11-13) et un lien « 2… » déjà émis ouvre encore une session (class-psc-parents.php:298-300, sans identité de connexion). Aucun contrôle amont, aucune décision de docs/feuille-de-route.md §6 ne couvre ce cas, et tests/integration/privacy-rights.php ne le teste pas. La correction proposée est juste : psc_bump_session_epoch() appelle déjà forget_parent() (includes/helpers/session.php:87) ; à noter qu'elle déconnecte aussi le titulaire, comme le fait déjà le portail.

<a id="rgp-02"></a>

### RGP-02 — Export RGPD incomplet : colonnes personnelles absentes (demandes d'inscription, profil, scolarité, journal d'audit)

**Gravité** : moyenne · **Catégorie** : données personnelles · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P1-09 (partiel) : la validation du périmètre de l'export par la mairie est ouverte ; la liste des colonnes absentes est nouvelle.

**Emplacements** : `includes/class-psc-privacy.php:501`, `includes/class-psc-privacy.php:470`, `includes/class-psc-privacy.php:778`, `includes/class-psc-privacy.php:703`, `includes/class-psc-privacy.php:253`, `includes/class-psc-requests.php:172`

**Constat.** AGENTS §7 demande que tout champ personnel entre dans l'export. Plusieurs ne sont jamais restitués. (1) Demandes d'inscription, seul contenu exporté pour une famille pas encore validée : de children_json ne sortent que prénom, nom, date de naissance et classe, alors que la demande porte aussi sans_porc, vegan, food_allergy_signal, le nom du justificatif d'assurance et les personnes autorisées déclarées ; requests.note, sepa_bic et sepa_adresse / sepa_code_postal / sepa_ville manquent également. (2) Profil : parents.pending_email et sepa_adresse / sepa_code_postal / sepa_ville ne figurent que dans l'anonymisation, jamais dans l'export. (3) Scolarité : assurance_review_note (motif de refus adressé à la famille) et assurance_reviewed_at. (4) Journal d'audit : aucune ligne de psc_audit_log n'est exportée alors qu'elles portent famille_id, l'adresse IP et, dans details, les valeurs avant / après des coordonnées. (5) Factures : seuls mois, montant et dates, sans le détail par enfant (lines_json) ni les versions archivées.

**Preuve.** class-psc-privacy.php:510 : `'value' => trim(($c['prenom'] ?? '') . ' ' . ($c['nom'] ?? '') . ' ' . ($c['date_naissance'] ?? '') . ' ' . ($c['classe'] ?? ''))`, à comparer à class-psc-requests.php:177-186 (`'sans_porc'`, `'vegan'`, `'food_allergy_signal'`, `'assurance_original_filename'`, `'personnes_autorisees'`). Comptage des occurrences dans class-psc-privacy.php : assurance_review_note 0, audit_log 0, lines_json 0, invoice_versions 0, personnes_autorisees 0 ; pending_email et sepa_adresse uniquement aux lignes 631-642 (anonymized_parent_fields). documentation/rgpd.md:24 énumère le contenu de l'archive sans ces éléments.

**Correction proposée.** Compléter request_fields() et request_children_fields() en s'appuyant sur Psc_Requests::children_of() (régimes, signalement, justificatif, personnes autorisées, note, BIC, adresse SEPA) ; ajouter pending_email et l'adresse SEPA à profile_fields(), la note et la date de revue à enrollments_of_child() ; ajouter un groupe « Journal » (lignes famille_id = foyer, non purgées). Décider avec le DPO pour le détail des factures. Étendre tests/integration/privacy-rights.php.

**Contre-vérification (confirmé).** Les omissions sont vérifiées : request_children_fields() (includes/class-psc-privacy.php:501-515) ne restitue que prénom, nom, date de naissance et classe alors que children_json porte sans_porc, vegan, food_allergy_signal, le nom du justificatif et personnes_autorisees (includes/class-psc-requests.php:172-187) ; request_fields() (privacy.php:470-499) ignore note, sepa_bic et sepa_adresse/code_postal/ville présents au schéma (includes/migrations/schema.php:211-223) ; profile_fields() (privacy.php:778-816) n'exporte ni pending_email ni l'adresse SEPA ; enrollments_of_child() (privacy.php:703-726) omet assurance_review_note et assurance_reviewed_at ; aucune lecture de psc_audit_log, lines_json ni invoice_versions dans la classe (invoice_fields, privacy.php:857-864). Nuance : la feuille de route laisse ouverte la « validation du périmètre par la mairie » (docs/feuille-de-route.md:65, P1-09) et l'audit du 14/10 citait déjà les lignes d'audit comme absentes (docs/audits/2026-10-14-audit.md:356) sans que la correction RGPD-05 les ajoute : le périmètre est connu comme à valider, mais ces champs précis ne sont listés nulle part. L'export du journal et du détail des factures relève d'un arbitrage DPO (requests.note est une note interne de la mairie, class-psc-requests.php:1144) ; le reste (régimes, signalement, personnes autorisées d'une demande non validée) est un manque net au regard d'AGENTS §7.

<a id="rgp-04"></a>

### RGP-04 — Durées de rétention du journal : un champ vidé enregistre 30 jours au lieu de la valeur par défaut

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-admin-audit.php:171`, `includes/helpers/audit.php:635`, `templates/admin-audit.php:97`

**Constat.** Deux validations divergentes du même réglage. La lecture traite une valeur nulle ou invalide comme « revenir au défaut » (1 095, 365 ou 180 jours). L'enregistrement transforme une saisie vide ou non numérique en 0, puis la borne au minimum : 30 jours sont stockés. Les champs ne sont pas obligatoires, donc un champ vidé est soumis tel quel. La purge quotidienne suivante vide alors définitivement le contenu de toutes les lignes de ce niveau âgées de plus de 30 jours, y compris au niveau critique (suppressions, exports, effacements RGPD).

**Preuve.** class-psc-admin-audit.php:171-172 : `$days = isset($_POST['retention_' . $niveau]) ? absint(wp_unslash($_POST['retention_' . $niveau])) : $before[$niveau]; update_option('psc_audit_retention_' . $niveau, max(30, min(3650, $days)));`. helpers/audit.php:638-639 : `return max(30, min(3650, $days > 0 ? $days : $default));`. templates/admin-audit.php:97, 104, 111 : `&lt;input type="number" … min="30" max="3650"` sans attribut required.

**Correction proposée.** Dans handle_save_retention(), ignorer une valeur vide ou inférieure à 30 (conserver la valeur précédente et afficher un message d'erreur) et ajouter required aux trois champs.

**Contre-vérification (confirmé).** includes/class-psc-admin-audit.php:171-172 applique absint() à la saisie puis max(30, min(3650, $days)) : un champ vide (présent dans $_POST, donc isset vrai) donne 0 puis 30 jours enregistrés, alors que psc_audit_retention_days() (includes/helpers/audit.php:635-640) traite 0 comme « défaut ». Les trois champs (templates/admin-audit.php:97, 104, 111) ont min/max mais pas required, et la contrainte min ne s'applique pas à une valeur vide. La purge quotidienne (includes/class-psc-audit.php:551-590) vide alors irréversiblement le contenu des lignes de ce niveau de plus de 30 jours. Probabilité faible (il faut vider un champ et enregistrer ; la valeur 30 est ensuite visible à l'écran et la modification est journalisée avec avant/après), mais effet irréversible sur le journal critique : moyenne maintenue. La correction proposée est adaptée ; conserver la valeur précédente côté serveur est l'essentiel, required n'étant qu'un garde-fou navigateur.

<a id="rgp-03"></a>

### RGP-03 — Journal d'audit : le filtre « Code d'action » est perdu à la pagination et ignoré par les exports CSV / ODS

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-audit.php:32`, `templates/admin-audit.php:34`, `templates/admin-audit.php:295`, `includes/class-psc-admin-audit.php:63`

**Constat.** Le filtre est lu dans $_GET['action_code'] mais rangé sous la clé 'action' du tableau de filtres, et le gabarit reconstruit ses URL à partir de ce tableau. Pour les exports, la clé 'action' est écrasée par le nom du hook admin-post : l'URL ne contient jamais action_code et le fichier exporté contient toutes les actions de la période, alors que l'écran affirme que l'export porte sur les filtres appliqués. Pour la pagination, l'URL porte action=&lt;code> au lieu de action_code=&lt;code> : dès la page 2, le filtre disparaît et le total change. Aucun test ne couvre ce filtre (aucune occurrence de action_code dans tests/audit.spec.ts).

**Preuve.** class-psc-admin-audit.php:63 : `'action' => isset($_GET['action_code']) ? sanitize_text_field(wp_unslash($_GET['action_code'])) : ''`. templates/admin-audit.php:32-34 : `$export_query_args = array_filter($filters, …)` puis `array_merge($export_query_args, array('action' => 'psc_audit_export_csv'))`. templates/admin-audit.php:295-297 : `$page_args = array_filter($filters, …); $page_args['page'] = 'psc_audit'; $page_args['paged'] = $p;`. templates/admin-audit.php:76 : « L'export porte sur les filtres actuellement appliqués ci-dessous. »

**Correction proposée.** Dans le gabarit, renommer la clé avant de construire les URL (action devient action_code) pour l'export et la pagination, ou factoriser une méthode Psc_Admin_Audit::filters_to_query($filters) utilisée aux deux endroits. Ajouter un scénario à tests/audit.spec.ts (filtre par code, page 2, export).

**Contre-vérification (confirmé).** Le champ est bien nommé action_code (templates/admin-audit.php:180) et rangé sous la clé 'action' (includes/class-psc-admin-audit.php:63). Pour l'export, array_merge écrase cette clé par le nom du hook admin-post (templates/admin-audit.php:32-35) et les deux handlers relisent filters_from_request() (class-psc-admin-audit.php:286 et :318), donc sans action_code : le fichier contient toutes les actions de la période malgré la phrase de templates/admin-audit.php:76. Pour la pagination, $page_args conserve 'action' => code (templates/admin-audit.php:295-297), que filters_from_request() ne lit pas : le filtre tombe dès la page 2. Aucune occurrence de action_code dans tests/. Gravité ramenée à basse : écran réservé à l'administrateur, aucun accès indu ni perte de donnée, mais export plus large qu'annoncé et total trompeur. La correction proposée (renommer la clé avant de construire les URL, ou factoriser) est correcte.

<a id="rgp-05"></a>

### RGP-05 — Rapport de rétention : aucun point d'entrée en production, documentation erronée, registre incomplet

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P1-08 (partiel) : le tableau de conservation reste à valider avec le DPO ; l'absence de point d'entrée et les purges manquantes au registre sont nouvelles.

**Emplacements** : `documentation/rgpd.md:40`, `includes/class-psc-retention.php:29`, `includes/helpers/retention.php:17`, `includes/class-psc-impersonation.php:91`, `includes/class-psc-messages.php:226`, `includes/class-psc-envois.php:288`, `includes/class-psc-login-tokens.php:99`

**Constat.** (1) La documentation annonce un rapport de rétention « en WP-CLI », mais aucune commande n'est enregistrée pour lui (la seule commande du plugin est « psc chiffrement ») et aucun écran ne l'appelle : Psc_Retention::run() et psc_retention_policies() ne sont utilisés que par bin/ et tests/. La méthode de déploiement documentée est par ailleurs « sans ligne de commande ». (2) Le registre dit décrire les purges réellement exécutées, mais il omet quatre purges actives : consultations « en tant que » (365 jours, pourtant dans le tableau de la documentation), accusés de lecture (un an après la fin de l'année scolaire), suivi des envois (13 mois) et jetons de connexion expirés. Les trois dernières manquent aussi au tableau « Durées de conservation appliquées » de documentation/rgpd.md. (3) Le paramètre $mode de run() est ignoré ; les clés removed et retained valent toujours 0 ; next_run est inventé (maintenant + 24 h) au lieu de lire l'échéance planifiée.

**Preuve.** documentation/rgpd.md:40 : « l'administrateur peut produire le rapport de rétention (`Psc_Retention::run()`, en WP-CLI) ». Recherche de WP_CLI::add_command hors bin/ : seule occurrence includes/class-psc-key-rotation.php:196. documentation/installation/notes-mise-a-jour.md:5 : « sans ligne de commande : c'est la méthode adaptée à un WordPress en conteneur ». helpers/retention.php:5-6 : « il décrit les purges RÉELLEMENT exécutées ». class-psc-retention.php:29-31 : `public static function run($mode = 'simulation', $now = null)` puis `'mode' => 'simulation', … 'removed' => 0, 'retained' => 0, … 'next_run' => gmdate('c', $now + DAY_IN_SECONDS)`. class-psc-impersonation.php:91 : `apply_filters('psc_impersonation_retention_days', 365)`. class-psc-envois.php:45 : `const CONSERVATION_MOIS = 13;`.

**Correction proposée.** Soit exposer le rapport dans Périscolaire › Maintenance (tableau catégorie, durée, lignes concernées, prochaine exécution lue par wp_next_scheduled) et corriger la documentation ; soit retirer l'étape 6 de documentation/rgpd.md et assumer un outil de test. Dans les deux cas, ajouter au registre et au tableau de la documentation les quatre purges manquantes, et supprimer $mode, removed, retained et next_run s'ils restent sans objet.

**Contre-vérification (confirmé).** Aucun appelant de Psc_Retention::run() ni de psc_retention_policies() hors bin/ et la classe elle-même (grep : includes/class-psc-retention.php:33, bin/verify-invoice-retention.php:122, bin/verify-insurance-retention.php:101) ; la seule commande WP-CLI du plugin est « psc chiffrement » (includes/class-psc-key-rotation.php:196). Nuance sur « documentation erronée » : documentation/rgpd.md:40 reste techniquement exact via « wp eval », mais sans commande dédiée et inapplicable sur l'installation en conteneur sans ligne de commande (documentation/installation/notes-mise-a-jour.md:5). Le registre (includes/helpers/retention.php:17-84) omet bien les consultations « en tant que » (includes/class-psc-impersonation.php:91), les accusés de lecture (includes/class-psc-messages.php:226-232), le suivi des envois (includes/class-psc-envois.php:45, :288-294) et les jetons expirés (includes/class-psc-login-tokens.php:99) ; $mode est ignoré, removed/retained restent à 0 et next_run est calculé (includes/class-psc-retention.php:29-31). Le constat antérieur RGPD-14 était classé « Faible » et clos en « simulation seule » (docs/audits/2026-10-14-audit.md:453-459) : aucune donnée n'est conservée ou supprimée à tort, c'est un écart d'outillage et de documentation, d'où la gravité basse.

<a id="rgp-06"></a>

### RGP-06 — Export RGPD : statut d'assurance restitué brut, « approved » même sans aucun document

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-privacy.php:721`, `includes/class-psc-assurances.php:45`, `includes/migrations/schema.php:186`

**Constat.** Le statut d'un justificatif est calculé partout par Psc_Assurances::status(), qui renvoie « missing » en l'absence de fichier, puis libellé par status_label(). L'export lit directement la colonne, dont la valeur par défaut est 'approved'. Une inscription sans aucun document, ou dont l'attestation a été purgée (purge_past_year_insurance() ne remet pas assurance_status à zéro), sort donc avec « Justificatif d'assurance déposé : Aucun » et « Statut de l'assurance : approved ». Les statuts d'inscription, de demande et de conversation sont restitués de la même façon, en codes techniques (inscrit, pending, ouverte).

**Preuve.** class-psc-privacy.php:719-721 : `'value' => $enrollment->assurance_original_filename ? … : __('Aucun', …)` puis `array('name' => __('Statut de l’assurance', …), 'value' => (string) $enrollment->assurance_status)`. class-psc-assurances.php:45-46 : `if (!$doc || empty($doc->assurance_file_path)) return 'missing';`. schema.php:186 : `assurance_status VARCHAR(20) NOT NULL DEFAULT 'approved'`. class-psc-retention.php:157-165 : la purge vide sept colonnes assurance_\* sans toucher assurance_status.

**Correction proposée.** Dans enrollments_of_child(), utiliser Psc_Assurances::status_label(Psc_Assurances::status($enrollment)). Traduire de même les autres statuts exportés par leurs libellés existants.

**Contre-vérification (confirmé).** includes/class-psc-privacy.php:721 exporte (string) $enrollment->assurance_status brut, alors que Psc_Assurances::status() (includes/class-psc-assurances.php:45-50) renvoie 'missing' sans fichier et que la colonne vaut 'approved' par défaut (includes/migrations/schema.php:186). purge_past_year_insurance() (includes/class-psc-retention.php:157-165) vide sept colonnes assurance_\* sans remettre assurance_status : l'export affiche donc « Aucun » justificatif et « approved ». Les statuts d'inscription, de demande et de conversation sortent aussi en codes (privacy.php:715, :473, :869). Gravité ramenée à basse : restitution inexacte et peu lisible dans une archive d'accès, sans effet sur les droits ni sur les données. La correction proposée est correcte ; status_label() renvoie des libellés français non passés par __(), à garder en tête si l'on veut des libellés traduisibles.

<a id="rgp-07"></a>

### RGP-07 — Suppression d'un foyer : la demande d'un autre parent qui le cite comme second parent est supprimée en entier

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-privacy.php:406`, `includes/class-psc-admin-familles.php:203`, `includes/class-psc-retention.php:347`

**Constat.** forget_requests() protège la demande déposée par l'autre parent seulement en portée « second » : ses champs second_parent_\* sont vidés et la demande reste. En portée « foyer », utilisée par delete_family() (suppression manuelle, effaceur RGPD et purge automatique des foyers sans enfant), toute demande où l'une des deux adresses du foyer apparaît est supprimée, justificatifs en attente compris, y compris quand cette adresse n'y figure que comme second parent d'un demandeur tiers. La règle écrite pour l'effaceur n'est donc pas appliquée par le chemin le plus fréquent.

**Preuve.** class-psc-privacy.php:411-421 : `if ($scope === 'second' && !$is_requester) { $wpdb->update(… 'second_parent_email' => null …); continue; }` puis, sans autre condition, `Psc_Assurances::delete_pending_files((int) $request->id); $count += (int) $wpdb->delete(psc_table('requests'), array('id' => (int) $request->id), …)`. class-psc-admin-familles.php:203 : `Psc_Privacy::forget_requests(array($family_row->email, $family_row->second_parent_email));` (portée par défaut 'foyer'). class-psc-privacy.php:392 : la sélection couvre `LOWER(email) IN (…) OR LOWER(second_parent_email) IN (…)`.

**Correction proposée.** Dans forget_requests(), ne supprimer une demande que si le demandeur (requests.email) fait partie des adresses visées ; dans tous les autres cas, vider seulement second_parent_\*, quelle que soit la portée.

<a id="rgp-08"></a>

### RGP-08 — Journal d'audit : bornes de dates filtrées en UTC alors que l'écran affiche l'heure locale ; attribut datetime décalé

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-audit.php:391`, `includes/class-psc-admin-audit.php:38`, `templates/admin-audit.php:211`, `templates/admin-audit.php:217`

**Constat.** Les lignes sont horodatées en UTC et affichées en heure de Paris, mais les champs « Du » et « Au » sont comparés tels quels à la colonne UTC. Filtrer sur une journée renvoie donc la plage 01:00 à 00:59 le lendemain en hiver (02:00 à 01:59 en été) : des lignes affichées à la date du lendemain apparaissent, et celles du début de journée manquent. Les exports héritent du même décalage. Par ailleurs l'attribut datetime de la balise time passe la valeur UTC à mysql2date(), qui l'interprète en heure du site : l'ISO produit est faux d'une à deux heures.

**Preuve.** class-psc-audit.php:199 : `$horodatage = gmdate('Y-m-d H:i:s');`. class-psc-audit.php:391-392 : `'horodatage >= %s'; $values[] = $args['du'] . ' 00:00:00';` et `$args['au'] . ' 23:59:59'`. templates/admin-audit.php:211 : `$local_time = get_date_from_gmt($item->horodatage, 'd/m/Y H:i:s');`. templates/admin-audit.php:217 : `datetime="&lt;?php echo esc_attr(mysql2date('c', $item->horodatage)); ?>"`.

**Correction proposée.** Dans build_where(), convertir les bornes locales en UTC avec get_gmt_from_date($du . ' 00:00:00') et get_gmt_from_date($au . ' 23:59:59') ; calculer les valeurs par défaut avec wp_date('Y-m-d') ; produire l'attribut datetime avec get_date_from_gmt($item->horodatage, 'c').

<a id="rgp-09"></a>

### RGP-09 — Libellés qui contredisent le comportement : niveaux de rétention, « journal filtré », « (10 ans) »

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `templates/admin-audit.php:98`, `templates/admin-audit.php:105`, `includes/helpers/audit.php:559`, `includes/class-psc-admin.php:727`, `includes/class-psc-privacy.php:666`

**Constat.** (1) L'aide du niveau « Critique » annonce « connexions » et « Suppressions », alors que famille.connexion et famille.connexion_echouee sont au niveau normal (365 jours et non 1 095), de même que demande.suppression, message.suppression et menu.suppression. L'aide du niveau « Normal » annonce « factures », alors que facture.generation, facture.export, facture.suppression et facture.paiement_enregistre sont critiques. (2) Le bouton « Voir le journal filtré » de l'alerte de santé ouvre le journal sans aucun filtre. (3) Le message de l'effaceur écrit « (10 ans) » en dur, alors que la durée se règle de 10 à 30 ans et que la purge est désactivée par défaut.

**Preuve.** templates/admin-audit.php:98 : « Suppressions, désactivations, connexions, bancaire, sécurité du journal lui-même. » ; helpers/audit.php:559-560 : `'famille.connexion' => array('categorie' => 'authentification', 'niveau' => 'normal')` ; helpers/audit.php:65-66 : `'psc_delete_request' … 'niveau' => 'normal'` ; helpers/audit.php:424-425 : `'facture.generation' … 'niveau' => 'critique'`. class-psc-admin.php:727 : `add_query_arg(array('page' => 'psc_audit'), admin_url('admin.php'))` avec le libellé 'Voir le journal filtré'. class-psc-privacy.php:666 : « …conservation des pièces comptables (10 ans). » ; class-psc-admin-config.php:208 : `max(10, min(30, psc_post_int('invoice_retention_years', 10)))`.

**Correction proposée.** Réécrire les deux aides d'après psc_audit_actions_by_niveau(), ou reclasser les connexions si l'intention était critique. Ajouter au lien de l'alerte le filtre action_code=inconnu.action ou resultat=erreur. Injecter Psc_Retention::invoice_retention_years() dans le message de l'effaceur.

<a id="rgp-10"></a>

### RGP-10 — Politique des champs auditables : entrées jamais alimentées, et diffs « après » jetés pour les objets assurance et facture

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/audit.php:692`, `includes/class-psc-admin-assurances.php:21`, `includes/class-psc-admin-invoices.php:30`

**Constat.** La liste blanche « enfant » déclare statut, cantine_sans_repas (colonne supprimée en 4.17.0), allergies, regime et remarques, qu'aucun appelant ne transmet : les deux seuls appels avec diff pour un enfant passent nom, prenom, date_naissance, classe et food_signal. À l'inverse, deux appelants passent un tableau apres pour des types d'objet absents de la politique (assurance, facture) : psc_audit_redact_diff() renvoie alors un tableau vide et la valeur n'est jamais consignée. Seul le résumé porte l'information.

**Preuve.** helpers/audit.php:693-694 : `'enregistres' => array('nom', 'prenom', 'date_naissance', 'statut', 'classe', 'cantine_sans_repas'), 'exclus' => array('allergies', 'food_signal', 'regime', 'remarques')`. helpers/audit.php:710 : `if (!isset($policy[$objet_type])) return array();`. class-psc-admin-assurances.php:20-21 : `'objet_type' => 'assurance', … 'apres' => array('statut' => $status)`. class-psc-admin-invoices.php:29-30 : `'objet_type' => 'facture', … 'apres' => array('paiement_recu' => $received === '1')`. Recherche de 'avant' / 'apres' sur includes/ : class-psc-frontend-enfants.php:76-87 et class-psc-admin-familles.php:69 sont les seuls diffs d'objet enfant.

**Correction proposée.** Retirer les cinq entrées mortes de la politique « enfant ». Pour assurance et facture, soit déclarer les types dans la politique (statut, paiement_recu), soit passer ces valeurs dans meta.

<a id="rgp-11"></a>

### RGP-11 — Oubli d'un enfant : la recherche par sous-chaîne sur-anonymise des lignes du reste de la famille

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/helpers/audit.php:650`, `includes/class-psc-audit.php:692`, `includes/class-psc-audit.php:833`

**Constat.** Depuis RGPD-04 les résumés ne citent plus que des identifiants, mais forget_child() parcourt toujours toutes les lignes de la famille et teste chaque résumé contre le prénom et le nom de l'enfant, par sous-chaîne insensible à la casse dès deux caractères, sans limite de mot. Un prénom court contenu dans un mot du résumé déclenche la réécriture : résumé générique, famille_id, enfant_id, IP et détails vidés, sur une ligne qui concerne un frère, une sœur ou le foyer encore actif. Exemple : pour un enfant prénommé Tom, la ligne « Fiche enfant #10 purgée automatiquement… » écrite pour un autre enfant de la fratrie purgé au même passage contient « tom » et perd son résumé et ses identifiants de famille et d'enfant.

**Preuve.** helpers/audit.php:655-656 : `if (mb_strlen($needle) &lt; 2) continue; if (mb_stripos($resume, $needle) !== false) return true;`. class-psc-audit.php:692-697 : `$where = "(enfant_id = %d OR (objet_type = 'enfant' AND objet_id = %d)"; … $where .= ' OR famille_id = %d';`. class-psc-audit.php:833-838 : `if (psc_audit_resume_needs_redaction($row->resume, $needles)) { $changes['resume'] = psc_audit_default_resume($row->action); … $changes['famille_id'] = null; $changes['enfant_id'] = null;`. class-psc-retention.php:317 : résumé « Fiche enfant #%1$d purgée automatiquement (… ».

**Correction proposée.** Comparer sur des limites de mot (expression régulière Unicode avec \b autour de l'aiguille échappée) et porter la longueur minimale à 3 ; ou restreindre la réécriture du résumé aux lignes antérieures à la convention RGPD-04, les résumés récents ne contenant plus d'identité.

<a id="rgp-12"></a>

### RGP-12 — Exports du journal : le CSV trace la tentative avant l'envoi, l'ODS seulement après la construction en mémoire, et pas du tout en cas de refus

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-audit.php:288`, `includes/class-psc-admin-audit.php:321`, `includes/class-psc-admin-audit.php:346`

**Constat.** Le principe écrit (« journalisé avant l'envoi du flux… la trace de sa tentative reste ») n'est tenu que pour le CSV. L'export ODS charge d'abord toutes les lignes en mémoire, l'étape précisément exposée à l'épuisement mémoire, et ne journalise qu'ensuite. Un refus pour dépassement de ODS_MAX_ROWS ou pour absence de ZipArchive ne laisse aucune ligne audit.export. Comme les exports sont des liens GET, la capture générique (POST uniquement) ne rattrape rien.

**Preuve.** class-psc-admin-audit.php:249-252 : « Un export est journalisé avant l'envoi du flux (et non après) : s'il échoue en cours de route (mémoire, client qui coupe), la trace de sa tentative reste ». class-psc-admin-audit.php:287-288 (CSV) : `$count = Psc_Audit::count($filters); self::log_export('csv', $filters, $count);` avant tout envoi. class-psc-admin-audit.php:321-346 (ODS) : `if ($count > self::ODS_MAX_ROWS) { wp_die(…` puis `Psc_Audit::stream($filters, function ($row) use (&$data) {…});` et seulement après `self::log_export('ods', $filters, $count);`. class-psc-audit.php:51 : capture_generic() sort si la méthode n'est pas POST.

**Correction proposée.** Appeler log_export('ods', …) juste après le calcul de $count, avant les contrôles et le chargement, avec resultat 'refus' quand la limite est dépassée.

<a id="rgp-13"></a>

### RGP-13 — Suppression d'un foyer : le suivi des envois n'est pas supprimé explicitement et survit quand la fiche est anonymisée

**Gravité** : basse · **Catégorie** : données personnelles · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-familles.php:196`, `includes/class-psc-installer.php:540`, `includes/class-psc-envois.php:288`

**Constat.** delete_family() énonce le principe de ne pas dépendre des clés étrangères et supprime explicitement consultations, jetons, échanges, demandes et accusés de lecture, mais pas les lignes de psc_envois du foyer, qui ne reposent que sur la cascade envois.famille_id. Cette cascade ne se déclenche pas quand la fiche est anonymisée (cas d'un foyer avec factures), ni sur un hébergement qui a refusé la contrainte. Les lignes restent jusqu'à la purge à 13 mois. Elles ne contiennent que des identifiants et des codes d'erreur, d'où la gravité basse ; elles ne figurent pas non plus dans l'export.

**Preuve.** class-psc-admin-familles.php:196-204 : « Ne pas dépendre uniquement de la contrainte étrangère » suivi de `Psc_Impersonation::delete_for_family($id); Psc_Login_Tokens::forget_parent($id); Psc_Conversations::delete_for_family($id); … Psc_Privacy::delete_message_receipts($id);`, sans aucun appel à Psc_Envois. class-psc-admin-familles.php:206-207 : `if ($invoices > 0) { $wpdb->update($t_parent, Psc_Privacy::anonymized_parent_fields($id), …` (pas de DELETE, donc pas de cascade). class-psc-installer.php:540 : `array('envois', 'famille_id', 'parents', 'CASCADE')`.

**Correction proposée.** Ajouter Psc_Envois::delete_for_family($id) (DELETE … WHERE famille_id = %d) et l'appeler dans delete_family() avec les autres suppressions explicites.

<a id="rgp-14"></a>

### RGP-14 — Journal d'audit : variables calculées jamais affichées, compteur jamais lu, enveloppes réservées aux scripts de vérification

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : SEC-06 (partiel) pour le verrou de chaînage : le compteur de délais non affiché est nouveau.

**Emplacements** : `includes/class-psc-admin-audit.php:81`, `includes/class-psc-audit.php:197`, `includes/class-psc-audit.php:488`, `includes/helpers/audit.php:1060`, `includes/class-psc-audit.php:547`

**Constat.** (1) page_list() calcule $failures et $unknown_actions, mais templates/admin-audit.php ne les utilise nulle part : l'alerte est rendue par Psc_Admin::notice_audit_health(), qui refait le même calcul. La ligne 84 est en outre inatteignable. (2) L'option psc_audit_lock_timeouts est incrémentée à chaque verrou manqué mais n'est lue que par bin/verify-rgpd.php : l'alerte de santé ne l'affiche pas, donc un chaînage dégradé reste invisible. (3) Psc_Audit::verify_chain() n'est appelée que par bin/verify-migrations.php, et psc_audit_verify_chain_rows() que par bin/ et tests/ ; le code de production passe par les variantes _report. (4) run_daily_purge() ne fait qu'appeler purge_expired(), alors que le hook est déjà enregistré avec zéro argument accepté.

**Preuve.** class-psc-admin-audit.php:81-84 : `$failures = (int) get_option('psc_audit_failures', 0); … if (!is_array($unknown_actions)) $unknown_actions = array();` ; aucune occurrence de $failures ni de $unknown_actions dans templates/admin-audit.php (fichier lu en entier) ; class-psc-admin.php:710-715 refait le calcul. Recherche de psc_audit_lock_timeouts : class-psc-audit.php:197 (écriture) et bin/verify-rgpd.php:394-400 uniquement. Recherche de verify_chain( : bin/verify-migrations.php:165 ; recherche de psc_audit_verify_chain_rows : bin/verify-rgpd.php:74, bin/verify-audit-retention.php:61, tests/unit/audit-redaction.php. class-psc-audit.php:34 : `add_action('psc_purge_audit_log', array(__CLASS__, 'run_daily_purge'), 10, 0);`.

**Correction proposée.** Supprimer les lignes 81-84 de page_list(). Afficher psc_audit_lock_timeouts dans notice_audit_health() et le remettre à zéro avec le compteur, ou supprimer le compteur. Faire appeler les variantes _report par les scripts puis retirer les deux enveloppes ; brancher le hook directement sur purge_expired().

<a id="rgp-15"></a>

### RGP-15 — Psc_Privacy : masquage d'IBAN en double et inatteignable, lecture de l'IBAN et des enfants d'une demande refaites à la main, gardes toujours vraies

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : Audit du 27/10/2026, point 8 : les method_exists() toujours vrais sont figés dans phpstan-baseline.neon ; les gardes class_exists / function_exists et le doublon mask_iban n'y figurent pas.

**Emplacements** : `includes/class-psc-privacy.php:882`, `includes/class-psc-privacy.php:493`, `includes/class-psc-privacy.php:807`, `includes/class-psc-privacy.php:503`, `includes/helpers/banking.php:90`, `includes/helpers/banking.php:101`

**Constat.** (1) Psc_Privacy::mask_iban() double psc_mask_iban() avec un format différent, et n'est jamais atteinte : elle sert de repli derrière function_exists('psc_mask_iban'), toujours vrai puisque les helpers sont chargés en premier ; seul un test par réflexion l'exécute. (2) psc_read_iban() se déclare « point de lecture unique » de sepa_iban, mais l'export appelle psc_decrypt() directement à deux endroits. (3) request_children_fields() redécode children_json à la main au lieu d'utiliser Psc_Requests::children_of(), qui revalide et normalise ; c'est l'origine des champs manquants signalés dans le constat sur l'export. (4) Les gardes class_exists('Psc_Audit'), class_exists('Psc_Invoices'), class_exists('Psc_Admin_Familles') et function_exists('psc_decrypt') sont toujours vraies, toutes les classes étant chargées sans condition ; la branche de repli d'erase_household() afficherait d'ailleurs « ont été supprimées » sans rien avoir supprimé.

**Preuve.** class-psc-privacy.php:493 et 807 : `function_exists('psc_mask_iban') ? psc_mask_iban($iban) : self::mask_iban($iban)`. class-psc-privacy.php:885 : `return substr($iban, 0, 4) . str_repeat('•', max(0, strlen($iban) - 8)) . substr($iban, -4);` ; helpers/banking.php:94 : `return substr($iban, 0, 4) . ' •••• •••• ' . substr($iban, -4);`. tests/unit/privacy-contract.php:41 : `new ReflectionMethod('Psc_Privacy', 'mask_iban')`. helpers/banking.php:98-99 : « Point de lecture unique : tout accès direct à la colonne sepa_iban doit passer par ici » ; class-psc-privacy.php:492 et 806 : `(string) psc_decrypt($request->sepa_iban)`. periscolaire-registration.php:21-91 : require_once de toutes les classes sans condition. class-psc-privacy.php:659 : `$result = class_exists('Psc_Admin_Familles') ? Psc_Admin_Familles::delete_family((int) $parent->id) : null;`.

**Correction proposée.** Supprimer Psc_Privacy::mask_iban() et son test par réflexion, appeler psc_mask_iban(psc_read_iban($row)) ; utiliser Psc_Requests::children_of() dans l'export ; retirer les gardes class_exists / function_exists du fichier.
