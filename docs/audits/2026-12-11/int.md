# Audit du 11/12/2026 — Espace des intervenants et thème

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre lu en entier (class-psc-sidscm.php, templates/sidscm.php, sidscm.js, class-psc-theme-toggle.php, theme-toggle.js, les six gabarits de theme/Archive et son readme), avec les appels suivis dans Psc_Audit, les réglages, les helpers de limitation, la documentation et les tests. Le cœur du pointage est sain : écritures gardées en une requête, règle « attendu » partagée avec Psc_Planning, horodatages en heure du site, 30 clés i18n toutes utilisées ; la bascule de thème est cohérente entre PHP, JS et documentation. Les défauts sont en périphérie : le verrou anti-force brute de SEC-03 ne tient que sur le déverrouillage, le navigateur ignore les codes d'erreur du serveur (un intervenant bloqué lit « Code incorrect »), la vue Jour s'ouvre sur le lundi, et le journal peut attribuer un pointage à une famille ou à un agent. S'y ajoutent un régime alimentaire transmis hors du midi, un « Verrouiller » qui ne purge rien, un champ revoked_at mort et de la documentation décalée, dont la ligne P3-02 de la feuille de route. Rien n'a été exécuté (lecture seule) : les scénarios de limitation de fréquence et d'expiration du nonce sont établis par lecture du code, pas rejoués ; les CSS (sidscm.css, portal-light.css, psc-theme.css) n'ont été lues que pour les recoupements.

## Constats retenus (16)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [INT-01](#int-01) | moyenne | sécurité | S | confirmé | Le verrou anti-force brute des codes intervenants ne s'applique qu'au déverrouillage |
| [INT-02](#int-02) | moyenne | incohérence | M | confirmé | Le navigateur ignore les codes d'erreur du serveur : un intervenant bloqué lit « Code incorrect » |
| [INT-03](#int-03) | moyenne | incohérence | S | confirmé | La vue Jour s'ouvre sur le premier jour ouvert de la semaine, pas sur aujourd'hui |
| [INT-04](#int-04) | basse | incohérence | S | confirmé | Journal d'audit : pointages et consultations de contacts attribués à un agent ou à une famille si le navigateur porte une autre session |
| [INT-05](#int-05) | basse | données personnelles | S | confirmé | Le régime alimentaire est transmis pour les enfants qui ne déjeunent pas (minimisation RGPD-06 incomplète) |
| [INT-06](#int-06) | basse | incohérence | S | confirmé | Réglages : l'aide du code partagé contredit le comportement dès qu'une identité individuelle existe |
| [INT-07](#int-07) | basse | données personnelles | S | confirmé | « Verrouiller » masque l'écran sans rien purger : listes et numéros restent dans la page, la session serveur reste valide |
| [INT-08](#int-08) | basse | code mort | S | confirmé | Le champ revoked_at des intervenants est lu partout mais jamais alimenté, et effacé à chaque enregistrement |
| [INT-09](#int-09) | basse | incohérence | S | non vérifié | La page « Écran des intervenants » de la documentation décrit trois comportements que le code n'a pas |
| [INT-10](#int-10) | basse | incohérence | S | non vérifié | Feuille de route : P3-02 annonce qu'aucune page ne documente l'écran des intervenants, alors qu'elle existe |
| [INT-11](#int-11) | basse | redondance | S | non vérifié | Chaque requête des intervenants est authentifiée deux fois (une fois de plus par écriture au journal) |
| [INT-12](#int-12) | basse | redondance | M | non vérifié | Blocs dupliqués dans l'écran des intervenants et la bascule de thème |
| [INT-13](#int-13) | basse | redondance | M | non vérifié | La bascule « Espace familles / Espace intervenants » existe en trois implémentations aux conditions différentes |
| [INT-14](#int-14) | basse | code mort | S | non vérifié | Données et paramètres transmis mais jamais lus (écran des intervenants) |
| [INT-15](#int-15) | basse | incohérence | S | non vérifié | Thème : versions de cache figées et readme contredit par le thème livré |
| [INT-16](#int-16) | basse | incohérence | S | non vérifié | sidscm.js : échappement des libellés traduits incohérent, tableau de la vue Semaine sans légende ni scope sur sa première colonne |

<a id="int-01"></a>

### INT-01 — Le verrou anti-force brute des codes intervenants ne s'applique qu'au déverrouillage

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : SAC-01.

**Emplacements** : `includes/class-psc-sidscm.php:364-373`, `includes/class-psc-sidscm.php:306-318`, `includes/class-psc-sidscm.php:534-539`, `includes/class-psc-sidscm.php:573`, `includes/class-psc-sidscm.php:884`, `includes/class-psc-sidscm.php:1083`, `includes/class-psc-sidscm.php:1120`

**Constat.** ajax_unlock() refuse un intervenant verrouillé avant de tester son code. require_code(), appelé par les six autres endpoints, fait l'inverse : il teste d'abord le couple intervenant_id + code contre le registre, et ne consulte les compteurs d'échecs qu'après un échec. Un bon code passe donc toujours, même au-delà de 10 échecs sur l'intervenant ou de 20 sur l'IP ; le compteur plein ne change que le code d'erreur (429 au lieu de 403). Un attaquant qui vise psc_sidscm_data, _toggle, _arrival, _departure, _contacts ou _all_present avec le nonce public dispose d'environ 960 essais par heure et par IP (60 + 300 + 240 + 240 + 60 + 60), sans plafond par intervenant, alors que SEC-03 (classé corrigé) visait 10 essais par heure et par intervenant. Une réussite par cette voie n'ouvre pas de session et n'écrit aucun « intervenant.deverrouillage » au journal. Le navigateur légitime n'envoie plus jamais le code après le déverrouillage (state.code reste vide) : cette voie ne sert qu'aux tests et à l'attaquant.

**Preuve.** require_code() : « $actor = self::authenticate((string) psc_post('session_token'), $id, (string) psc_post('code')); if ($actor) return $actor; if (!self::count_bad_code($id)) {…429…} ». ajax_unlock() : « if ($id !== '' && psc_rate_limit_reached('sidscm_bad_id_' . $id, self::BAD_CODES_PER_ID)) { wp_send_json_error(array('code' => 'rate'), 429); } » avec le commentaire « refusé avant même de tester le code (sinon le bon code finirait par passer) ». tests/sidscm.spec.ts:432-434 et :580 appellent toggle et contacts avec « code: data.access_code », sans session.

**Correction proposée.** Dans require_code(), n'accepter que le jeton de session (authenticate($token, '', '')) ; à défaut, y reprendre la garde psc_rate_limit_reached() par intervenant et par IP avant tout test de code. Adapter les deux tests qui s'authentifient par code sur ces endpoints et ajouter le cas dans bin/verify-sessions-demandes.php.

**Contre-vérification (confirmé).** Le défaut existe tel que décrit : require_code() (includes/class-psc-sidscm.php:364-373) appelle authenticate() avant toute consultation des compteurs, et authenticate() teste le couple intervenant_id + code sans garde (306-318) ; count_bad_code() n'est atteint qu'après un échec, donc un bon code passe toujours, alors que ajax_unlock() refuse l'intervenant verrouillé avant le test (534-539). Les seuls plafonds réels sur ces six endpoints sont les seaux de volume par IP (573, 794, 884, 961, 1083, 1120 : 60+60+300+60+240+240 = 960/h), sans plafond par intervenant ; le nonce est public (141-143) et sidscm.js n'envoie plus le code après déverrouillage (state.code vidé en 113 et 126, jamais renseigné). Le docblock de require_code() (359-362) affirme encore l'inverse, et aucune décision de docs/feuille-de-route.md §6 ne couvre ce point (SEC-03 y est classé sans reste, ligne 31). Je ramène la gravité à moyenne : il s'agit d'un affaiblissement du frein anti-force brute et non d'un contournement direct, de même nature que le point (c) de SEC-03 classé Moyenne (docs/audits/2026-10-14-audit.md:114-131), exploitable seulement si le code est devinable. La correction « jeton seul » est la bonne ; il faut alors adapter tests/sidscm.spec.ts:433, :465, :496, :574 (et non :580), qui s'authentifient par code.

<a id="int-02"></a>

### INT-02 — Le navigateur ignore les codes d'erreur du serveur : un intervenant bloqué lit « Code incorrect »

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `assets/js/sidscm.js:87-96`, `assets/js/sidscm.js:111-123`, `assets/js/sidscm.js:287-293`, `assets/js/sidscm.js:307-312`, `assets/js/sidscm.js:335-338`, `templates/sidscm.php:31`, `includes/class-psc-sidscm.php:530-539`, `includes/class-psc-sidscm.php:178-181`

**Constat.** Le serveur renvoie neuf codes d'erreur (rate, bad_code, auth, not_open, not_expected, not_present, invalid, invalid_week, save) ; sidscm.js n'en lit qu'un, « auth ». Sur l'écran de code, tout échec affiche « Code incorrect. Réessayez. » : intervenant verrouillé après 10 échecs, quota de 20 déverrouillages par heure et par IP (qui compte aussi les réussites, pour toute l'équipe derrière l'IP de l'école), nonce expiré sur une page restée ouverte plus de 24 h (admin-ajax répond « -1 », traduit en « generic » par psc-ajax.js), panne réseau, ou échec du chargement des listes après un déverrouillage réussi. L'intervenant qui a le bon code réessaie, ce qui consomme le quota commun. Une fois dans la liste, tout refus de pointage affiche « Vérifiez la connexion et réessayez », y compris quand le serveur répond que le jour n'est pas ouvert, que l'enfant n'est plus attendu ou que le quota est atteint : réessayer ne peut pas aboutir.

**Preuve.** unlock() : « }).catch(function () { if (!silent) { els.codeError.hidden = false; } }); » pour tout rejet, y compris celui de « return fetchData().then(showApp); ». ajax() : « if (code === 'auth' && action !== 'psc_sidscm_unlock' && state.sessionToken) { lock(); } », seul code lu. ajax_unlock() : « if (!psc_rate_limit_by_ip('sidscm_unlock_', 20, HOUR_IN_SECONDS)) { wp_send_json_error(array('code' => 'rate'), 429); } », exécuté à chaque appel. documentation/gestion-quotidienne/ecran-intervenants.md:18 : « Un code faux affiche « Code incorrect. Réessayez. » ».

**Correction proposée.** Lire err.data.data.code dans unlock(), setAttendance(), setTime() et markAllPresent(), avec un message par cas : trop de tentatives (réessayer dans une heure ou prévenir la mairie), page expirée (recharger), liste périmée (recharger la liste), réseau. Ajouter les libellés dans PSC_SIDSCM.i18n. Ne compter dans sidscm_unlock_ que les échecs, ou relever ce plafond au niveau de celui de ajax_data (60).

**Contre-vérification (confirmé).** Confirmé : ajax() ne lit que « auth » (assets/js/sidscm.js:91-94) et le catch de unlock() (118-122) affiche le message fixe « Code incorrect. Réessayez. » (templates/sidscm.php:31) pour tout rejet, y compris l'échec de fetchData() après un déverrouillage réussi (117) ; côté serveur le seau sidscm_unlock_ compte chaque appel, réussites comprises (includes/class-psc-sidscm.php:530-532), et les trois messages de pointage disent tous « Vérifiez la connexion » (178-181). Le cas du nonce est même sous-estimé : un nonce WordPress expire entre 12 et 24 h, donc une tablette restée sur l'écran de code depuis la veille au soir peut afficher « Code incorrect » le matin avec le bon code. Je ramène la gravité à moyenne : aucune donnée n'est altérée et un rechargement débloque, mais l'agent ne peut pas le deviner. La correction est incomplète : un nonce expiré arrive en « generic » (assets/js/psc-ajax.js:96-98), indiscernable d'une page d'erreur PHP par err.data.data.code, il faut donc exposer le statut HTTP ou traiter « generic » comme « rechargez la page » ; et ne compter que les échecs dans sidscm_unlock_ le rendrait redondant avec sidscm_bad_, relever le plafond est plus cohérent.

<a id="int-03"></a>

### INT-03 — La vue Jour s'ouvre sur le premier jour ouvert de la semaine, pas sur aujourd'hui

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/js/sidscm.js:154-157`, `templates/sidscm.php:45`, `includes/class-psc-sidscm.php:593-603`, `includes/class-psc-sidscm.php:417-422`

**Constat.** L'en-tête affiche la date du jour, mais la liste ouverte après le déverrouillage est celle du premier jour ouvert (le lundi), quel que soit le jour réel : la réponse de ajax_data ne porte aucune indication « aujourd'hui » et le navigateur prend la première clé. Le jeton n'étant gardé qu'en mémoire, cela se reproduit à chaque rechargement. Du mardi au vendredi, l'intervenant doit penser à changer d'onglet ; sinon un « Tous présents » ou un pointage part sur le lundi avec l'heure courante comme heure d'arrivée ou de départ, ce que le serveur accepte pour tout jour ouvert de la semaine. Les tests cliquent toujours l'onglet du jour explicitement (tests/sidscm.spec.ts:138, :370, :539), ce qui masque le défaut.

**Preuve.** fetchData() : « if (dayKeys.indexOf(state.activeDay) === -1) { state.activeDay = dayKeys[0] || null; } ». Gabarit : « &lt;div class="psc-sidscm-today" …>&lt;?php echo esc_html(date_i18n('l j F Y', current_time('timestamp'))); ?> ». require_open_day() : « if (!in_array($date, array_values(psc_open_days($monday)), true)) » (toute la semaine, pas le seul jour courant). Docblock de la classe, lignes 7-8 : « qui est attendu aujourd'hui/cette semaine ».

**Correction proposée.** Ajouter « today » (current_time('Y-m-d')) à la réponse de ajax_data et choisir par défaut l'onglet dont la date vaut today, sinon le prochain jour ouvert. Marquer cet onglet en texte (« aujourd'hui »). Envisager de refuser ou de faire confirmer le pointage d'un jour à venir.

**Contre-vérification (confirmé).** Confirmé : fetchData() retient dayKeys[0] quand activeDay est nul (assets/js/sidscm.js:154-157), psc_open_days() rend les jours dans l'ordre lundi-vendredi (includes/helpers/school-calendar.php:42-51), la réponse de ajax_data ne porte aucun champ « aujourd'hui » (includes/class-psc-sidscm.php:593-603) et le jeton n'est gardé qu'en mémoire (sidscm.js:823-824), donc chaque rechargement rouvre le lundi. Le serveur accepte le pointage de tout jour ouvert de la semaine (417-422) et « Tous présents » pose l'heure courante (sidscm.js:323), d'où un risque réel de pointage sur le mauvais jour ; l'onglet actif et le titre « Service — Lundi » restent visibles, ce qui limite la gravité à moyenne. Aucune décision de la feuille de route ni d'AGENTS.md n'assume ce comportement. Une précision sur la preuve : les tests ne cliquent pas l'onglet d'aujourd'hui mais first_jour, qui est le premier jour ouvert (bin/seed-sidscm.php:179), soit le jour par défaut ; ils ne masquent pas le défaut, ils ne le couvrent simplement pas.

<a id="int-04"></a>

### INT-04 — Journal d'audit : pointages et consultations de contacts attribués à un agent ou à une famille si le navigateur porte une autre session

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-sidscm.php:554`, `includes/class-psc-sidscm.php:810`, `includes/class-psc-sidscm.php:939`, `includes/class-psc-sidscm.php:985`, `includes/class-psc-sidscm.php:1098`, `includes/class-psc-sidscm.php:1142`, `includes/class-psc-audit.php:283-312`

**Constat.** Seul le déverrouillage réussi force l'acteur « intervenant ». Les cinq autres écritures au journal (contacts consultés, pointage, pointage groupé, arrivée, départ) laissent Psc_Audit résoudre l'acteur dans son ordre général : utilisateur WordPress connecté, puis session famille, puis intervenant. Un intervenant qui est aussi parent et garde sa session famille sur le même téléphone, ou la secrétaire qui essaie l'écran depuis son navigateur d'administration, voit ses actions journalisées « Famille #N » ou sous le compte agent. La documentation promet que chaque consultation de contacts est inscrite « avec l'intervenant, l'enfant et la famille » ; une consultation attribuée à « Famille #N » sur l'enfant d'un autre foyer ressemble à une fuite entre familles.

**Preuve.** Ligne 554 : « Psc_Audit::log('intervenant.deverrouillage', array('acteur' => array('type' => 'intervenant', 'id' => $actor['id'], … » ; ligne 810 : « Psc_Audit::log('intervenant.contacts_consultes', array('objet_type' => 'enfant', … » sans clé acteur. resolve_actor() : « if (is_user_logged_in()) { … return array('type' => 'agent', … » (283), « $parent = Psc_Parents::current(); if ($parent) { … 'type' => 'famille' » (293), puis seulement « Psc_Sidscm::is_authenticated_request() » (312).

**Correction proposée.** Passer l'acteur dans chaque Psc_Audit::log() de Psc_Sidscm à partir du retour de require_code() (méthode privée audit_actor($actor) commune avec la ligne 554).

**Contre-vérification (confirmé).** Confirmé : seule la ligne 554 force l'acteur ; les appels des lignes 810, 939, 985, 1098 et 1142 de includes/class-psc-sidscm.php n'ont pas de clé « acteur », et resolve_actor() teste is_user_logged_in() puis Psc_Parents::current() avant Psc_Sidscm (includes/class-psc-audit.php:283-312). Le cookie famille est posé sur le chemin du site (includes/class-psc-parents.php:714-725) et psc-ajax.js envoie les cookies (credentials same-origin), donc une session famille ouverte dans le même navigateur l'emporte. Je baisse la gravité à basse : il faut une double session sur le même appareil, l'action, l'enfant et la famille consultée restent journalisés, et l'attribution au compte agent désigne bien la personne réelle ; seul le libellé « Famille #N » prête à confusion. Effet de bord non relevé : forget_family() vide les lignes dont l'acteur est cette famille (class-psc-audit.php:636), donc un pointage mal attribué disparaîtrait avec le foyer. La correction proposée est juste ; noter que acteur_id est converti en entier (class-psc-audit.php:174) alors que l'identifiant d'intervenant est une chaîne, seul le libellé identifie donc l'intervenant.

<a id="int-05"></a>

### INT-05 — Le régime alimentaire est transmis pour les enfants qui ne déjeunent pas (minimisation RGPD-06 incomplète)

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : données personnelles · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-sidscm.php:700-702`, `includes/class-psc-sidscm.php:740`, `includes/class-psc-sidscm.php:727-733`, `assets/js/sidscm.js:540-542`, `assets/js/sidscm.js:737-739`

**Constat.** week_children() ne transmet le signalement d'allergie que pour un enfant attendu au midi, au motif qu'« un intervenant de garderie n'en a pas l'usage ». Le régime (« Sans porc », « Sans viande »), lui, part pour tout enfant attendu à n'importe quel service, sur les neuf semaines consultables, alors que le navigateur ne l'affiche que sur l'onglet Cantine. « Sans porc » peut révéler une conviction religieuse. bin/verify-sessions-demandes.php (bloc RGPD-06, lignes 420-455) ne contrôle que les allergies et les personnes autorisées.

**Preuve.** PHP : « if ((int) $c->sans_porc === 1) $diet_bits[] = __('Sans porc', …); » puis « 'diet' => $diet_bits ? implode(', ', $diet_bits) : __('Standard', …), » sans condition, alors que « $allergies = ($at_lunch && !empty($c->food_allergy_signal)) ? … : ''; ». JS : « var dietHtml = (svc === 'CANT' && c.diet) ? … ».

**Correction proposée.** Conditionner « diet » à $at_lunch comme « allergies » (null sinon) et ajouter le contrôle correspondant au bloc RGPD-06 de bin/verify-sessions-demandes.php.

**Contre-vérification (confirmé).** Confirmé : « diet » est calculé pour tout enfant attendu à un service quelconque (includes/class-psc-sidscm.php:700-702, 740) alors que « allergies » est conditionné à $at_lunch (727-733), et le navigateur ne l'affiche que sur l'onglet Cantine (assets/js/sidscm.js:540-542, 737-739). RGPD-06 ne visait que les allergies et les téléphones (docs/audits/2026-10-14-audit.md:364-376) et le bloc de contrôle ne teste que cela (bin/verify-sessions-demandes.php:420-455) ; aucune décision n'assume l'envoi du régime. Je baisse la gravité à basse : la donnée va à un intervenant authentifié, n'est jamais affichée hors cantine et seul le régime des enfants qui ne déjeunent pas de la semaine est en excès. La correction proposée est correcte et sans effet sur le rendu (le JS teste déjà c.diet) ; au passage, documentation/gestion-quotidienne/ecran-intervenants.md:23 annonce le régime sur « chaque ligne », ce qui est faux hors cantine.

<a id="int-06"></a>

### INT-06 — Réglages : l'aide du code partagé contredit le comportement dès qu'une identité individuelle existe

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-settings.php:547`, `templates/admin-settings.php:573-577`, `templates/admin-settings.php:584`, `includes/class-psc-admin-config.php:179-180`, `includes/class-psc-sidscm.php:319-325`, `templates/sidscm.php:20-28`, `README.md:105`

**Constat.** Sous le champ « Code d'accès intervenantes SIDSCM », l'aide affirme que le laisser vide désactive complètement l'accès. C'est faux dès qu'une identité est enregistrée : le code partagé est alors ignoré et les codes individuels continuent d'ouvrir l'écran. Une secrétaire qui vide ce champ pour couper l'accès ne coupe rien. L'introduction de la rubrique (« protégée par un simple code d'accès ») et le README (« définir son code d'accès ») décrivent encore l'ancien mode. Ce code partagé s'enregistre sans longueur minimale (placeholder « ex : SIDSCM2026 »), alors que la décision SEC-03 impose 8 caractères aux codes créés ou modifiés. À l'inverse, l'écran de code dit toujours « Sélectionnez votre identité », même quand aucune liste n'est affichée (mode code partagé, ou identités toutes inactives).

**Preuve.** admin-settings.php:577 : « Laisser vide désactive complètement l'accès à cette page (personne ne peut la déverrouiller). » ; :584 : « Dès qu’une identité est enregistrée, l’ancien code partagé n’est plus accepté. ». authenticate() : « if (!$rows && self::code_valid($code)) { ». save_sidscm() : « update_option('psc_sidscm_access_code', mb_substr(trim($sidscm_code), 0, 40)); » sans contrôle de MIN_CODE_LENGTH. sidscm.php:20 affiche l'intro hors du « if (… Psc_Sidscm::public_intervenants()) » de la ligne 22.

**Correction proposée.** Réécrire l'aide (« ancien code partagé, ignoré dès qu'une identité existe ; pour couper un accès, décocher Actif ») et masquer ou griser le champ quand le registre n'est pas vide. Appliquer MIN_CODE_LENGTH au code partagé modifié. Adapter l'intro de l'écran de code selon qu'une liste est proposée, et mettre à jour l'étape 6 du README.

**Contre-vérification (confirmé).** Confirmé : templates/admin-settings.php:577 affirme que vider le code « désactive complètement l'accès », ce que contredisent la ligne 584 du même écran et authenticate() (includes/class-psc-sidscm.php:321, code partagé accepté seulement si le registre est vide) ; l'introduction (admin-settings.php:547) et README.md:105 décrivent encore le code unique ; save_sidscm() enregistre le code partagé sans longueur minimale (includes/class-psc-admin-config.php:179-180) ; l'intro « Sélectionnez votre identité » est hors du test de la ligne 22 (templates/sidscm.php:20-28). Je baisse la gravité à basse : c'est surtout un défaut de libellé, la phrase juste figure quelques lignes plus bas et dans documentation/gestion-quotidienne/ecran-intervenants.md:16, et le code partagé n'est qu'un mode hérité. La correction demande deux précautions : le champ est renvoyé à chaque enregistrement des réglages (save_sidscm appelé en class-psc-admin-config.php:79), donc MIN_CODE_LENGTH ne doit s'appliquer que si la valeur change, faute de quoi un ancien code court serait rejeté ou effacé à chaque sauvegarde, contre la décision « les codes existants restent valides » (docs/feuille-de-route.md:139) ; et un champ désactivé n'est pas posté, ce qui viderait l'option.

<a id="int-07"></a>

### INT-07 — « Verrouiller » masque l'écran sans rien purger : listes et numéros restent dans la page, la session serveur reste valide

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : données personnelles · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/js/sidscm.js:125-136`, `assets/js/sidscm.js:106-109`, `includes/class-psc-sidscm.php:52-65`, `includes/class-psc-sidscm.php:300`

**Constat.** lock() vide le jeton et state.contacts, mais ne vide ni els.content ni state.children : le DOM masqué par l'attribut hidden garde la liste rendue (noms, classes, régimes, personnes autorisées dépliées avec leurs téléphones, panneaux « Contact d'urgence » avec les numéros des parents), et state.children garde les téléphones des personnes autorisées jusqu'au rechargement. Aucun endpoint de verrouillage n'existe : le transient de session reste valide côté serveur pendant 8 h, renouvelées à chaque appel. Le commentaire de lock() et la documentation (« le bouton Verrouiller la ferme […] sur une tablette partagée ») affirment le contraire.

**Preuve.** lock() : « state.contacts = {}; state.contactsExpanded = {}; … els.codeInput.value = ''; showLock(); » avec le commentaire « Numéros des parents : jamais conservés au-delà de la session. » ; showLock() : « els.app.hidden = true; els.lock.hidden = false; ». init() n'enregistre que unlock, data, toggle, all_present, arrival, departure et contacts. authenticate() : « set_transient(self::session_key($token), $actor, self::SESSION_TTL); ».

**Correction proposée.** Dans lock() : vider els.content, els.days, els.services et remettre state.children, attendance, arrivals, departures, authExpanded à vide. Ajouter un endpoint psc_sidscm_lock qui supprime le transient, appelé avant d'effacer le jeton.

**Contre-vérification (confirmé).** Les faits sont exacts : lock() (assets/js/sidscm.js:125-136) ne vide que le jeton, state.contacts et contactsExpanded ; showLock() (106-109) pose seulement l'attribut hidden, donc els.content garde la liste rendue, les panneaux de personnes autorisées (téléphones venant du payload, includes/class-psc-sidscm.php:767) et les panneaux de contact d'urgence dépliés, et state.children n'est remplacé qu'au prochain fetchData (ligne 149). Aucun endpoint de verrouillage n'est enregistré (class-psc-sidscm.php:52-65) et le transient n'est supprimé que sur échec d'authentification (300, 304), alors que documentation/gestion-quotidienne/ecran-intervenants.md:18 dit que le bouton « ferme » la session. Aucune décision n'en fait un choix assumé : le « verrouillage des postes partagés » de P1-01 (docs/feuille-de-route.md:59, mis de côté) est une validation mairie/DPO restée ouverte, pas ce défaut du bouton. Gravité ramenée à basse : le jeton n'existe qu'en mémoire JavaScript et est effacé, donc la session serveur résiduelle n'est pas réutilisable depuis l'appareil, et lire le DOM masqué (display:none, assets/css/sidscm.css:67-68) suppose un accès physique à l'onglet resté ouvert plus les outils de développement ; un rechargement purge tout. Correction proposée valable mais incomplète : une réponse en vol (fetchData lignes 143-158, loadContacts lignes 490-493) re-remplit l'état et le DOM après lock(), il faut l'ignorer ; l'endpoint doit supprimer le transient sans passer par require_code() (sinon un jeton échu alimente le seau des mauvais codes) et ne pas être appelé quand lock() suit une erreur « auth » (ligne 92-93).

<a id="int-08"></a>

### INT-08 — Le champ revoked_at des intervenants est lu partout mais jamais alimenté, et effacé à chaque enregistrement

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-sidscm.php:217`, `includes/class-psc-sidscm.php:232`, `includes/class-psc-sidscm.php:275`, `includes/class-psc-sidscm.php:308`, `templates/admin-settings.php:588-594`

**Constat.** Trois contrôles d'accès testent revoked_at, et le docblock de la classe parle d'un code « révocable et expirant ». Aucun écran ne pose cette valeur : le formulaire des réglages ne poste que id, nom, code, expires_at et active. sanitize_intervenants() la reprend du POST et non de l'ancienne ligne, contrairement à created_at : une valeur posée en base serait effacée au premier enregistrement des réglages. La révocation réelle passe par la case « Actif », sans date ni trace.

**Preuve.** « 'revoked_at' => !empty($row['revoked_at']) ? sanitize_text_field($row['revoked_at']) : '', » face à « 'created_at' => !empty($old['created_at']) ? $old['created_at'] : current_time('mysql'), ». git grep revoked_at (hors docs/audits) : quatre occurrences, toutes dans class-psc-sidscm.php.

**Correction proposée.** Soit retirer revoked_at des trois tests et de sanitize_intervenants(), soit l'implémenter : le dater en current_time('mysql') quand « Actif » passe de coché à décoché, le conserver depuis $old et l'afficher dans les réglages.

**Contre-vérification (confirmé).** Un git grep hors docs/audits ne trouve revoked_at qu'aux quatre lignes citées (includes/class-psc-sidscm.php:217, 232, 275, 308) : aucun script bin/, test, template ni JS ne le pose. Le formulaire (templates/admin-settings.php:588-594) ne poste que id, nom, code, expires_at et active, et sanitize_intervenants() reprend revoked_at du POST (ligne 275) alors que created_at vient de $old (ligne 276) ; le seul appelant d'écriture est save_sidscm() (includes/class-psc-admin-config.php:183), donc une valeur posée en base serait bien effacée au premier enregistrement. Gravité ramenée à basse : la révocation fonctionne réellement par la case « Actif », revérifiée à chaque appel (class-psc-sidscm.php:297, test tests/integration/sidscm-registry.php:19-23), les trois tests sur revoked_at sont seulement des branches mortes. Nuance sur « sans date ni trace » : l'enregistrement des réglages est journalisé avec le nom de l'option modifiée (class-psc-admin-config.php:92-95), donc une trace datée existe, mais sans dire quel intervenant a été désactivé. Les deux corrections proposées sont cohérentes ; le retrait est la plus simple, l'implémentation suppose aussi de vider revoked_at à la réactivation.

<a id="int-09"></a>

### INT-09 — La page « Écran des intervenants » de la documentation décrit trois comportements que le code n'a pas

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `documentation/gestion-quotidienne/ecran-intervenants.md:41`, `documentation/gestion-quotidienne/ecran-intervenants.md:23`, `documentation/gestion-quotidienne/ecran-intervenants.md:18`, `includes/class-psc-sidscm.php:845-853`, `assets/js/sidscm.js:461-476`, `assets/js/sidscm.js:823-824`

**Constat.** (1) Ligne 41 : « Si aucun numéro n'est renseigné, l'écran affiche « Aucun numéro renseigné : contactez la mairie » ». emergency_contacts() renvoie toujours au moins le titulaire ; un foyer sans téléphone affiche donc « Titulaire, Prénom Nom, aucun numéro », sans renvoi vers la mairie. Le message annoncé n'apparaît que si la fiche du foyer est introuvable. (2) Ligne 23 : « Chaque ligne donne […] son régime » ; le régime n'est affiché que sur l'onglet Cantine. (3) Ligne 18 : « La session reste ouverte 8 heures sur l'appareil » ; le jeton n'est gardé qu'en mémoire, un rechargement ou un onglet déchargé par le téléphone redemande le code, et les 8 heures sont un délai d'inactivité renouvelé à chaque appel.

**Preuve.** PHP : « $contacts = array(array('role' => __('Titulaire', …), … 'phones' => array_values(array_filter(array(…))) )); » sans condition. JS : « } else if (!entry.list.length) { body = … t('emergency_none') … » et « : '&lt;span class="psc-sidscm-contact-none">' + t('emergency_no_phone') + '&lt;/span>' ». JS :823 : « Un rechargement de la page impose une nouvelle authentification. ».

**Correction proposée.** Afficher « emergency_none » quand aucun contact n'a de numéro (test sur p.phones dans renderContactsPanel) et corriger les trois phrases de la page.

<a id="int-10"></a>

### INT-10 — Feuille de route : P3-02 annonce qu'aucune page ne documente l'écran des intervenants, alors qu'elle existe

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Recoupe** : OUT-13.

**Déjà à la feuille de route** : P3-02 (feuille de route, section 3) : le reste annoncé est déjà livré

**Emplacements** : `docs/feuille-de-route.md:79`, `documentation/gestion-quotidienne/ecran-intervenants.md:1`, `mkdocs.yml:83`

**Constat.** La ligne P3-02 (statut « partiel ») donne pour seul reste l'absence de page sur l'écran des intervenants. La page existe depuis le commit 3316ff0 du 27/10/2026 et figure dans la navigation mkdocs. La feuille de route, datée du 30/11/2026 et modifiée le 01/12/2026, n'a pas été mise à jour : P3-02 n'a plus de reste, sauf les écarts du constat précédent.

**Preuve.** feuille-de-route.md:79 : « Reste : aucune page ne documente l'écran des intervenants (SIDSCM), lié à P1-01. ». git log : « 3316ff0 2026-10-27 docs(intervenants): page « Écran des intervenants » dans le guide de la mairie ». mkdocs.yml:83 : « - Écran des intervenants: gestion-quotidienne/ecran-intervenants.md ».

**Correction proposée.** Retirer P3-02 de la section 3 et l'ajouter à la liste « Sans reste ».

<a id="int-11"></a>

### INT-11 — Chaque requête des intervenants est authentifiée deux fois (une fois de plus par écriture au journal)

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-audit.php:312-313`, `includes/class-psc-sidscm.php:284`, `includes/class-psc-sidscm.php:345-347`, `includes/class-psc-sidscm.php:297-301`, `includes/class-psc-sidscm.php:548`

**Constat.** require_code() authentifie la requête et mémorise l'acteur dans self::$request_actor. Psc_Audit::resolve_actor() ne lit pas cette mémoire : il rappelle is_authenticated_request(), qui relance authenticate() en entier (get_transient, parcours du registre, set_transient de renouvellement). Chaque pointage coûte donc deux lectures et deux écritures de session. Sur un déverrouillage refusé, l'écriture « refus » au journal relance aussi wp_check_password() sur le mauvais code : le hachage coûteux est calculé deux fois par tentative ratée.

**Preuve.** audit.php:312 : « … && Psc_Sidscm::is_authenticated_request()) { $intervenant = … Psc_Sidscm::current_intervenant() … ». sidscm.php:346 : « return (bool) self::authenticate((string) psc_post('session_token'), sanitize_key((string) psc_post('intervenant_id')), (string) psc_post('code')); ». sidscm.php:284 : « public static function current_intervenant() { return self::$request_actor; } ».

**Correction proposée.** Dans is_authenticated_request(), retourner true si self::$request_actor est déjà posé, et mémoriser aussi l'échec pour la requête. Le constat sur l'acteur forcé rend de toute façon ce détour inutile pour les écritures de Psc_Sidscm.

<a id="int-12"></a>

### INT-12 — Blocs dupliqués dans l'écran des intervenants et la bascule de thème

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sidscm.php:217`, `includes/class-psc-sidscm.php:232`, `includes/class-psc-sidscm.php:308`, `includes/class-psc-sidscm.php:1081-1104`, `includes/class-psc-sidscm.php:1116-1148`, `includes/class-psc-sidscm.php:88-92`, `includes/class-psc-sidscm.php:127-130`, `includes/class-psc-sidscm.php:430-432`, `includes/class-psc-sidscm.php:402-410`, `includes/class-psc-sidscm.php:748`, `includes/class-psc-sidscm.php:1024`, `assets/js/sidscm.js:499-502`, `assets/js/sidscm.js:216-221`, `includes/class-psc-theme-toggle.php:82-86`, `assets/js/theme-toggle.js:19-22`, `assets/js/theme-toggle.js:49-50`

**Constat.** (1) Le test « intervenant actif » est écrit trois fois avec trois variantes ; celle de la ligne 308 lit $row['expires_at'] sans repli, les deux autres avec empty() ou ?? ''. authenticate() pourrait appeler find_active_intervenant($id). (2) ajax_set_arrival() et ajax_set_departure() sont le même gestionnaire à quatre littéraux près (service, colonne, paramètre, seau de limitation). (3) assets() recopie le corps de page_has_shortcode(). (4) is_expected() n'est qu'une enveloppe de Psc_Planning::is_declared(), que require_day_service() appelle aussi directement deux lignes plus bas. (5) La règle « attendu au midi = CANT ou MSR » est écrite trois fois, dont une avec le littéral 'MSR' au lieu de psc_midi_sans_repas_code(). (6) focusContactsToggle() refait focusTarget('sidscm-contacts-toggle-' + id). (7) Le nom du cookie, la clé localStorage, la durée d'un an et la chaîne d'écriture du cookie sont recopiés entre le script en ligne PHP et theme-toggle.js.

**Preuve.** Ligne 232 : « (($row['expires_at'] ?? '') !== '' && $row['expires_at'] &lt; current_time('Y-m-d')) » ; ligne 308 : « ($row['expires_at'] !== '' && $row['expires_at'] &lt; current_time('Y-m-d')) ». Lignes 430-432 : « protected static function is_expected($child_id, $date, $service) { return Psc_Planning::is_declared($child_id, $date, $service); } ». theme-toggle.js : « var COOKIE = 'psc_theme'; var STORAGE_KEY = 'psc-theme'; var ONE_YEAR = 31536000; » face à « const COOKIE = 'psc_theme'; const STORAGE_KEY = 'psc-theme'; » et « max-age=31536000 » en PHP.

**Correction proposée.** Factoriser : une méthode is_active($row) ; un gestionnaire ajax_set_time($service) ; assets() via page_has_shortcode() ; suppression de is_expected() ; une fonction « attendu au midi » ; focusTarget() partout ; constantes de la bascule passées au JS par attributs data- du bouton.

<a id="int-13"></a>

### INT-13 — La bascule « Espace familles / Espace intervenants » existe en trois implémentations aux conditions différentes

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `theme/Archive/page-espace-familles.php:19-31`, `templates/frontend-portal.php:203-210`, `templates/sidscm.php:7-14`, `includes/class-psc-sidscm.php:83-86`, `theme/Archive/style.css:91-99`, `assets/css/sidscm.css:99-144`

**Constat.** Le même bandeau (sur-titre « Service périscolaire », deux liens, filet à losange) est écrit dans le gabarit du thème pour les visiteurs, dans le gabarit de l'écran de code des intervenants (balisage et CSS recopiés sous d'autres classes), et sous une troisième forme dans le portail connecté. Les règles divergent. Pour un visiteur, le lien « Espace intervenants » n'existe que si la page utilise le modèle de thème « Espace Familles », que le readme dit optionnel ; le plugin ne l'affiche qu'aux familles connectées, alors que l'aide des réglages parle du lien « affiché sur la page famille ». Le lien vers les intervenants est masqué si la page est introuvable, alors que le lien inverse retombe sur l'accueil du site. Psc_Sidscm::page_url(), écrite pour cet usage, n'est appelée que par un test (tests/sessions-demandes.spec.ts:167) : les deux gabarits refont get_permalink(Psc_Sidscm::page_id()).

**Preuve.** Thème : « &lt;?php $psc_intervenants_id = class_exists('Psc_Sidscm') ? Psc_Sidscm::page_id() : 0; ?> &lt;?php if ($psc_intervenants_id): ?> &lt;a href="&lt;?php echo esc_url(get_permalink($psc_intervenants_id)); ?>" … ». Portail : « $psc_intervenants_id = class_exists('Psc_Sidscm') ? Psc_Sidscm::page_id() : 0; if ($psc_intervenants_id && $psc_intervenants_id !== get_queried_object_id()): ». sidscm.php:10 : « &lt;a href="&lt;?php echo esc_url(Psc_Mailer::form_page_url()); ?>" … ».

**Correction proposée.** Rendre la bascule par un seul gabarit partiel du plugin (visiteur, connecté, écran de code), le thème ne gardant qu'un emplacement, et utiliser page_url() ou la supprimer.

<a id="int-14"></a>

### INT-14 — Données et paramètres transmis mais jamais lus (écran des intervenants)

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-sidscm.php:147`, `assets/js/sidscm.js:23`, `assets/js/sidscm.js:82`, `assets/js/sidscm.js:111`, `assets/js/sidscm.js:805`, `includes/class-psc-sidscm.php:578`, `includes/class-psc-sidscm.php:598`, `templates/sidscm.php:22`, `includes/class-psc-sidscm.php:135`

**Constat.** (1) PSC_SIDSCM.intervenants est localisé mais sidscm.js ne le lit jamais : la liste est rendue côté serveur dans le &lt;select>, et public_intervenants() est appelée trois fois par page. (2) state.code ne reçoit jamais de valeur non vide ; il est pourtant envoyé à chaque requête. (3) Le paramètre silent de unlock() n'est jamais passé à true (seul appel : unlock(code, false)). (4) « global $wpdb; » est inutilisé dans ajax_data(). (5) 'services' => psc_services() envoie les tarifs en euros et en centimes des cinq prestations, forfait compris, alors que le navigateur n'en lit que le libellé. (6) class_exists('Psc_Sidscm') est testé dans un gabarit que seule Psc_Sidscm inclut. (7) portal.css (2 270 lignes) est chargée en entier, de l'aveu du commentaire, « uniquement pour réutiliser sa @font-face ».

**Preuve.** git grep « PSC_SIDSCM\.intervenants » : aucune occurrence. sidscm.js : « state.code = ''; » aux lignes 113 et 126, seules affectations. sidscm.js:67-70 : « var s = state.services[code]; return s && s.label ? s.label : code; », seule lecture de state.services. sidscm.php:135 : « wp_enqueue_style('psc-portal', PSC_URL . 'assets/css/portal.css', array(), PSC_VERSION); ».

**Correction proposée.** Supprimer la clé intervenants, state.code et le paramètre silent, et le global inutile. Ne renvoyer que les libellés des trois prestations élémentaires. Extraire la @font-face de Public Sans dans une feuille commune à portal.css et sidscm.css.

<a id="int-15"></a>

### INT-15 — Thème : versions de cache figées et readme contredit par le thème livré

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `theme/Archive/functions.php:44`, `theme/Archive/functions.php:46`, `theme/Archive/functions.php:57`, `theme/Archive/style.css:7`, `theme/Archive/readme.txt:10`, `theme/Archive/readme.txt:14`, `theme/Archive/readme.txt:30`, `theme/Archive/readme.txt:35`, `theme/Archive/readme.txt:37`, `.github/workflows/release.yml:229-243`

**Constat.** (1) psc-theme.css est servie avec la version '1.0.0' depuis le premier commit du thème (16/08/2026), alors que le fichier a été modifié quatre fois depuis (23/08, deux fois le 15/09, 24/09) : à la prochaine modification, les navigateurs garderont l'ancienne feuille. La version de style.css est écrite à la main à deux endroits (en-tête et functions.php:46). (2) Le readme, copié dans le zip du thème, annonce « Fraunces + Work Sans » à la ligne 10 et « Public Sans » à la ligne 30 (le thème n'utilise que Public Sans), fait copier un dossier « montgeroult-familles » alors que le zip contient « Archive », décrit un « bouclier or » alors que le blason est abricot (#E08A5F) et se dit « testé avec le plugin v2.1.0 ». (3) Le zip du thème porte la version du plugin (montgeroult-familles-5.46.0.zip) pour un thème en 1.2.0, alors que les notes de mise à jour demandent la « version 1.2.0 ou plus récente ».

**Preuve.** functions.php:53-58 : « wp_enqueue_style('montgeroult-psc-theme', get_template_directory_uri() . '/assets/css/psc-theme.css', array('psc-frontend'), '1.0.0'); ». git log de psc-theme.css : 157b020, fd6e185, f940eba, 25e5699, 906fa35. readme.txt:10 : « (bleu encre/abricot terracotta, Fraunces + Work Sans) ». release.yml:243 : « zip -rq -X "../montgeroult-familles-${PLUGIN_VERSION}.zip" Archive ».

**Correction proposée.** Passer wp_get_theme()->get('Version') aux trois wp_enqueue_style (ou filemtime), mettre à jour le readme (police, nom du dossier, couleur du blason, version testée) et nommer le zip d'après la version du thème.

<a id="int-16"></a>

### INT-16 — sidscm.js : échappement des libellés traduits incohérent, tableau de la vue Semaine sans légende ni scope sur sa première colonne

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Déjà à la feuille de route** : Audit du 27/10/2026, point 2 (tableaux RGAA, classé « fait ») : le tableau généré en JS échappe au contrôle statique

**Emplacements** : `assets/js/sidscm.js:435`, `assets/js/sidscm.js:446`, `assets/js/sidscm.js:458-462`, `assets/js/sidscm.js:476`, `assets/js/sidscm.js:552`, `assets/js/sidscm.js:573`, `assets/js/sidscm.js:582`, `assets/js/sidscm.js:606`, `assets/js/sidscm.js:719`, `assets/js/sidscm.js:735`, `assets/js/sidscm.js:750-752`

**Constat.** Treize insertions de t('…') dans innerHTML ne passent pas par escapeHtml(), alors que les autres le font dans le même fichier (lignes 358, 405, 560, 587, 633…). Le risque est faible (chaînes venues du fichier de traduction), mais la règle « échappe toute sortie » d'AGENTS §4.2 est appliquée une fois sur deux. Le tableau de la vue Semaine, généré en JS, a un premier &lt;th> sans scope et pas de &lt;caption>, et l'icône « + » du bouton Autorisés n'y a pas aria-hidden, contrairement à la vue Jour. Le contrôle statique des tableaux de tests/unit/run.php ne lit que les gabarits PHP et ne le voit pas.

**Preuve.** Ligne 606 : « '&lt;div class="psc-sidscm-empty" data-testid="sidscm-empty">' + t('empty_day') + '&lt;/div>' » face à la ligne 633 : « … + escapeHtml(t('all_present')) + '&lt;/button>' ». Ligne 751 : « '&lt;thead>&lt;tr>&lt;th class="psc-sidscm-table-child-head">' + t('child') + '&lt;/th>' + headHtml + '&lt;/tr>&lt;/thead>' » ; les colonnes de jours portent bien « &lt;th scope="col" … » (ligne 711).

**Correction proposée.** Envelopper les treize insertions dans escapeHtml(). Ajouter scope="col" au premier &lt;th>, un &lt;caption> masqué reprenant le titre du panneau, scope="row" sur la cellule de l'enfant et aria-hidden sur l'icône.
