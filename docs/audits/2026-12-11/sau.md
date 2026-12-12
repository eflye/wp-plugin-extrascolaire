# Audit du 11/12/2026 — Sécurité — authentification, sessions et cryptographie

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Périmètre lu en entier (session.php, throttle.php, crypto.php, class-psc-parents.php, class-psc-login-tokens.php, class-psc-sidscm.php et sidscm.js, class-psc-impersonation.php, class-psc-key-rotation.php, parcours de confirmation de class-psc-requests.php, liens de désinscription et de lecture de message, effaceur RGPD), avec inventaire par grep de tous les générateurs d'aléa, hachages, points d'entrée « nopriv » et appels au limiteur. Les chemins cités sont relatifs à la racine du dépôt.

Les fondamentaux sont sains : tous les jetons viennent de random_bytes(32) ou wp_generate_password, sont stockés hachés (HMAC) et comparés par hash_equals ; le cookie famille est HttpOnly, SameSite=Lax, signé HMAC-SHA256 avec une clé hors base, expire côté serveur, se révoque par session et par foyer (époque), et le changement d'adresse du titulaire révoque sessions et liens. La consultation par la mairie est liée à la session WordPress, bornée à 30 minutes, en POST avec nonce et capacité, journalisée et en lecture seule. Le chiffrement des IBAN est authentifié (secretbox ou AES-256-GCM, nonce aléatoire), échoue explicitement plutôt que d'écrire en clair, et la rotation écrit sous condition. Les écritures du portail exigent un jeton propre au foyer en plus du nonce WordPress, et X-Forwarded-For n'est pas cru par défaut.

Le défaut le plus sérieux est sur l'écran des intervenants : la correction SEC-03 ne verrouille que le déverrouillage, les six autres appels testent encore un code sans verrou par intervenant. Viennent ensuite une énumération des adresses des familles par le formulaire public, un effacement RGPD du second parent qui ne ferme pas ses sessions, et des liens de confirmation à usage unique appliqués dès le GET.

Non couvert : la configuration réelle du serveur (wp-config.php, proxy inverse, TLS, cache objet), donc le constat sur l'adresse IP cliente reste à confirmer sur place ; aucune attaque active n'a été menée ; le contrôle d'accès des téléchargements et des conversations relève d'un autre axe.

## Constats retenus (13)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [SAU-01](#sau-01) | haute | sécurité | S | confirmé | Écran intervenants : le verrou anti-force brute ne couvre que le déverrouillage, pas les six autres appels |
| [SAU-02](#sau-02) | moyenne | sécurité | M | confirmé | Énumération des adresses e-mail des familles par le formulaire public et par le profil |
| [SAU-05](#sau-05) | moyenne | incohérence | M | confirmé | Deux liens de confirmation à usage unique agissent dès le GET |
| [SAU-03](#sau-03) | basse | outillage | S | incertain | Adresse IP cliente derrière le proxy inverse : PSC_CLIENT_IP_HEADER ni documenté ni recetté |
| [SAU-04](#sau-04) | basse | sécurité | S | confirmé | Effacement RGPD du second parent : ses sessions et le lien commun restent valables |
| [SAU-06](#sau-06) | basse | sécurité | S | confirmé | Journal d'audit et table des options alimentés sans borne par un visiteur anonyme |
| [SAU-07](#sau-07) | basse | sécurité | M | confirmé | Limiteur de débit non atomique, et clé par adresse IPv6 complète |
| [SAU-08](#sau-08) | basse | sécurité | S | confirmé | Trois actions famille sans jeton propre au foyer, dont une annulation déclenchable par un lien |
| [SAU-09](#sau-09) | basse | sécurité | S | confirmé | psc_sign() sans séparation de domaine : cookie famille et cookie de consultation interchangeables |
| [SAU-10](#sau-10) | basse | sécurité | M | confirmé | Intervenants : ancien code partagé en clair et réactivable, session glissante sans plafond ni fermeture côté serveur |
| [SAU-11](#sau-11) | basse | sécurité | M | confirmé | Époque de session : une option unique pour tous les foyers, mise à jour sans verrou |
| [SAU-12](#sau-12) | basse | code mort | S | confirmé | Trois anciens formats du cookie de session encore acceptés, dont un non révocable |
| [SAU-13](#sau-13) | basse | commentaire | S | confirmé | Commentaires de sécurité qui ne décrivent plus le code |

<a id="sau-01"></a>

### SAU-01 — Écran intervenants : le verrou anti-force brute ne couvre que le déverrouillage, pas les six autres appels

**Gravité** : haute · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : SAC-01.

**Déjà à la feuille de route** : SEC-03 (audit du 14/10/2026), classé corrigé : la correction est incomplète.

**Emplacements** : `includes/class-psc-sidscm.php:364-373`, `includes/class-psc-sidscm.php:381-385`, `includes/class-psc-sidscm.php:537-539`, `includes/class-psc-sidscm.php:573-576`, `includes/class-psc-sidscm.php:794-797`, `includes/class-psc-sidscm.php:884-887`, `includes/class-psc-sidscm.php:961-964`, `includes/class-psc-sidscm.php:1083-1086`, `includes/class-psc-sidscm.php:1120-1123`, `assets/js/sidscm.js:113`

**Constat.** require_code(), appelé par psc_sidscm_data, _toggle, _all_present, _arrival, _departure et _contacts, évalue le code posté AVANT tout contrôle de verrou. Les compteurs de mauvais codes ne sont incrémentés qu'après et ne changent que le code d'erreur (429 au lieu de 403). Le verrou « 10 échecs par heure et par intervenant » n'est testé que dans ajax_unlock().

Qui : un visiteur anonyme. Le nonce psc_sidscm_front est le même pour tous les visiteurs non connectés et la liste des identifiants d'intervenants est publiée dans la page (public_intervenants()).

Chemin : POST admin-ajax.php avec action=psc_sidscm_toggle, intervenant_id=&lt;id public>, code=&lt;essai>, session_token vide. Bon code : réponse 200 ou 400 « invalid ». Mauvais code : 403 ou 429. C'est un oracle.

Limites restantes : seulement les plafonds par IP de chaque appel (60 + 60 + 300 + 60 + 240 + 240 = 960 essais par heure et par IP), aucun plafond par intervenant ; en changeant d'adresse IP, le nombre d'essais est illimité. Le verrou par intervenant bloque donc l'intervenant légitime (qui passe par le déverrouillage) mais pas l'attaquant.

Gain avec un code deviné : noms, classes, régimes et signalement alimentaire des enfants, personnes autorisées et leurs téléphones, téléphones des parents, falsification des pointages.

Condition : code devinable. Les codes antérieurs à la règle des 8 caractères restent valides (décision SEC-03) et les codes sont choisis à la main.

**Preuve.** class-psc-sidscm.php:366-372 :
$actor = self::authenticate((string) psc_post('session_token'), $id, (string) psc_post('code'));
if ($actor) return $actor;
if (!self::count_bad_code($id)) { wp_send_json_error(array('code' => 'rate'), 429); }
wp_send_json_error(array('code' => 'auth'), 403);

Le seul contrôle préalable est dans ajax_unlock, lignes 537-539 : « if ($id !== '' && psc_rate_limit_reached('sidscm_bad_id_' . $id, self::BAD_CODES_PER_ID)) ».

Le navigateur n'envoie plus le code après le déverrouillage (sidscm.js:113 « state.code = ''; »), alors que le commentaire des lignes 359-362 affirme le contraire.

**Correction proposée.** Dans require_code(), n'authentifier que par session_token : le code n'est accepté que par ajax_unlock(). À défaut, tester psc_rate_limit_reached() (seau IP et seau intervenant) avant authenticate() et compter l'échec avant d'évaluer le code. Ajouter le cas à bin/verify-rate-limit.php : 11e essai sur psc_sidscm_data avec le bon code, refus attendu.

**Contre-vérification (confirmé).** Chemin retracé en entier et prouvé sur la stack de test (registre et seau simulés par filtres) : avec l'intervenant verrouillé (10 échecs), psc_sidscm_unlock + bon code répond « rate », alors que psc_sidscm_toggle + bon code, sans session_token, franchit l'authentification (réponse « invalid ») et qu'un mauvais code répond « rate » : l'oracle existe. Cause : includes/class-psc-sidscm.php:364-373 appelle authenticate() avant tout test de seau, count_bad_code() (381-385) ne fait que compter, et psc_rate_limit_reached() n'est appelé qu'en 537. Restent les plafonds par IP de chaque appel (573, 794, 884, 961, 1083, 1120, soit 960/h/IP) ; le nonce est celui des visiteurs anonymes et les identifiants sont publiés (143-147, 213). Le commentaire 359-362 est périmé (assets/js/sidscm.js:113). Gravité conditionnée à un code devinable (codes choisis à la main, anciens codes courts conservés, feuille de route §6 SEC-03) ; aucune décision n'assume ce contournement. La correction 1 (jeton seul dans require_code) est la bonne ; la variante « tester le seau avant authenticate() » ne doit porter que sur le chemin par code, sinon 10 mauvais essais anonymes couperaient aussi les sessions ouvertes. Effet de bord de ma preuve : quelques compteurs de débit pour 127.0.0.1 écrits sur la base de test (expiration sous 1 h, inertes en environnement local).

<a id="sau-02"></a>

### SAU-02 — Énumération des adresses e-mail des familles par le formulaire public et par le profil

**Gravité** : moyenne · **Catégorie** : sécurité · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-requests.php:255-267`, `includes/class-psc-requests.php:345-358`, `includes/class-psc-requests.php:421-423`, `templates/frontend-guest.php:45`, `includes/class-psc-parents.php:135-138`, `includes/class-psc-parents.php:173`, `includes/class-psc-mailer.php:81`, `includes/class-psc-parents.php:377-386`, `includes/class-psc-frontend-profil.php:81`, `includes/class-psc-parents.php:1128-1130`

**Constat.** Le code affirme une « réponse identique pour ne rien révéler à un tiers », mais quatre chemins distinguent une adresse inscrite.

1. Visiteur anonyme, par le message. handle_submit() teste l'adresse avant de valider le reste du formulaire. Un POST ne contenant que req_email renvoie psc_msg=request_sent si l'adresse est celle d'un foyer (titulaire ou second parent) ou d'une demande en attente, et coordonnees_incomplete sinon. Débit : 5 essais par heure et par IP. Effet de bord : le foyer visé reçoit un lien de connexion à chaque essai.

2. Visiteur anonyme, par le champ second parent. Une adresse déjà inscrite renvoie second_parent_email_taken, affiché « Cette adresse e-mail est déjà utilisée par un autre foyer ».

3. Visiteur anonyme, par le temps de réponse de la demande de lien. Adresse inconnue : retour immédiat. Adresse connue : écriture en base, wp_mail() synchrone vers le relais SMTP, puis journal. Débit : 10 essais par heure et par IP.

4. Famille connectée (titulaire). request_email_change() répond psc_email_taken avant la limite de débit. Une fois le quota de 3 par jour épuisé, une adresse prise donne toujours email_taken et une adresse libre email_change_rate : l'oracle est sans limite.

Gain : savoir qu'une adresse appartient à un parent inscrit au périscolaire de la commune.

**Preuve.** class-psc-requests.php:260-267 :
if (self::submit_silently_accepted($email)) { self::submit_redirect('request_sent', $back); }
$contact = self::submit_contact();
if (is_wp_error($contact)) { self::submit_redirect($contact->get_error_code(), $back); }

class-psc-requests.php:421-422 : « if (Psc_Parents::get_by_email($email)) { return new WP_Error('second_parent_email_taken'); »

class-psc-parents.php:136-137 : « if (!$parent) { return true; // réponse volontairement identique » alors que la ligne 173 fait « $sent = Psc_Mailer::send_login_link(...) », soit wp_mail() direct (class-psc-mailer.php:81).

class-psc-parents.php:377-384 : le test get_by_email() précède psc_rate_limit('email_change_' ...).

**Correction proposée.** handle_submit() : valider tout le formulaire d'abord, puis appliquer l'acceptation silencieuse (famille connue, demande en attente).

Second parent déjà inscrit : accepter la demande en apparence et laisser le contrôle d'unicité à l'approbation, ou renvoyer un message générique.

Demande de lien : envoyer l'e-mail après la réponse (file psc_envois ou action différée) pour égaliser les temps.

Changement d'adresse : compter la tentative avant le test d'unicité.

**Contre-vérification (confirmé).** Les quatre chemins existent à la lecture du code. (1) includes/class-psc-requests.php:260-267 : submit_silently_accepted() (345-358) répond request_sent pour un foyer connu avant submit_contact(), qui répond coordonnees_incomplete sinon ; plafond 5/h/IP et 3/jour par adresse, avec envoi d'un lien au foyer visé. (2) 421-423 renvoie second_parent_email_taken, affiché par templates/frontend-guest.php:45. (3) includes/class-psc-parents.php:135-138 retourne tout de suite pour une adresse inconnue, alors que 173 fait un wp_mail() synchrone (class-psc-mailer.php:81) : écart de temps plausible, non mesuré. (4) parents.php:377-386 teste l'unicité avant le quota, relayé par class-psc-frontend-profil.php:81, mais réservé à un titulaire connecté. Aucune décision de la feuille de route §6 n'assume ces fuites ; seul le message « déjà utilisée par un autre foyer » est un comportement documenté (documentation/familles/aide.md:23). Impact limité (appartenance d'une adresse au service, débit faible) : moyenne au plus, portée surtout par le chemin 1. Correction à préciser : garder la limite de débit en tête de handle_submit() et ne déplacer que le test « famille connue / demande en attente » ; pour le changement d'adresse, compter avant l'unicité laisse 3 essais par jour tant que le message reste distinct.

<a id="sau-05"></a>

### SAU-05 — Deux liens de confirmation à usage unique agissent dès le GET

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-requests.php:644-680`, `includes/class-psc-requests.php:701-712`, `includes/class-psc-parents.php:594-647`, `includes/class-psc-parents.php:228-236`, `includes/class-psc-parents.php:441-443`, `includes/class-psc-frontend-menus.php:22-27`

**Constat.** Le plugin documente lui-même que les passerelles de sécurité des messageries suivent les liens par un simple GET, et en tire deux règles : lien de connexion réutilisable, annulation et désinscription sans effet en GET. Deux liens échappent à ces règles : ils sont à usage unique et appliqués dès le GET.

1. Confirmation d'une demande d'inscription (maybe_verify). La passerelle consomme le jeton. Le parent qui clique ensuite lit « Ce lien de confirmation n'est pas valide ». En validation automatique, le compte est créé et la session est ouverte pour la passerelle ; l'e-mail « compte activé » n'est pas envoyé (send_login_email = false), la famille ne sait donc pas que son compte existe.

2. Confirmation d'un changement d'adresse (maybe_consume_email_change). Le GET bascule l'adresse de connexion et révoque toutes les sessions. Si l'adresse saisie est erronée mais existe chez un tiers dont la messagerie suit les liens, le changement est confirmé sans geste humain : l'identité de connexion du foyer passe à un inconnu, qui peut ensuite demander un lien. Seul le lien d'annulation envoyé à l'ancienne adresse rattrape le cas. Le commentaire de la ligne 364 dit vouloir éviter exactement cela (« au risque de verrouiller le compte sur une faute de frappe »).

**Preuve.** class-psc-requests.php:668-675 : update(... 'status' => 'pending', 'verify_hash' => null ...) exécuté sur un GET (add_action('init', 'maybe_verify')).

class-psc-parents.php:626-647 : update(... 'email' => $parent->pending_email ...) puis « self::revoke_access((int) $parent->id); », également sur un GET.

À comparer avec class-psc-parents.php:441-443 : « n'annule rien en GET (les passerelles de sécurité des messageries suivent les liens), affiche une page de confirmation dont le bouton envoie l'annulation en POST ».

**Correction proposée.** Changement d'adresse : page de confirmation en GET et bascule en POST, comme maybe_show_email_cancel_page().

Demande d'inscription : rendre le lien rejouable sans effet (garder l'empreinte jusqu'à l'échéance et répondre « demande déjà confirmée » avec le formulaire de connexion), ou envoyer l'e-mail « compte activé » en validation automatique.

La décision « connexion en un clic » (feuille de route §6) vise les liens de connexion. L'ouverture de session immédiate en validation automatique la touche de près : à faire arbitrer par la mairie avant d'ajouter une étape.

**Contre-vérification (confirmé).** Les deux liens agissent bien dès le GET, sur des hooks init : maybe_verify() efface verify_hash et passe la demande en pending (includes/class-psc-requests.php:26, 644-680), puis en validation automatique crée le compte avec send_login_email=false et ouvre la session (701-712, 1127-1129) ; maybe_consume_email_change() bascule l'adresse et révoque les accès (includes/class-psc-parents.php:34, 594-647). Un second passage renvoie « Ce lien de confirmation n'est pas valide » (templates/frontend-guest.php:24). Le code documente lui-même le suivi des liens par les passerelles et applique la règle inverse ailleurs (class-psc-parents.php:228-236, 441-443 ; includes/class-psc-frontend-menus.php:22-27). La décision §6 « Connexion » (docs/feuille-de-route.md:125) ne vise que les liens magiques de connexion, et la ligne « Second parent » (138) ne dit rien du GET : ce n'est pas un choix assumé. Nuances : hors validation automatique (désactivée par défaut, includes/helpers/settings.php:74-76) la demande est bien enregistrée et la mairie prévenue, l'impact se limite à un message d'erreur trompeur ; pour le changement d'adresse, le scénario du tiers est peu probable et la page de confirmation proposée n'arrête qu'un automate, pas un destinataire humain qui cliquerait, le lien d'annulation de l'ancienne adresse restant le vrai filet.

<a id="sau-03"></a>

### SAU-03 — Adresse IP cliente derrière le proxy inverse : PSC_CLIENT_IP_HEADER ni documenté ni recetté

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : outillage · **Effort** : S · **Contre-vérification** : incertain

**Déjà à la feuille de route** : Voisin de P1-18 (fiche de recette) et de SEC-05 (X-Forwarded-Proto) ; le point de l'adresse IP cliente n'y figure pas.

**Emplacements** : `includes/helpers/throttle.php:112-135`, `docker-compose.prod.yml:50-57`, `docs/self-hosting-docker.md:34`, `documentation/installation/fiche-recette-p1.md:22`, `includes/class-psc-parents.php:200`, `includes/class-psc-requests.php:335`, `includes/class-psc-audit.php:186`, `includes/class-psc-impersonation.php:387`

**Constat.** psc_client_ip() renvoie REMOTE_ADDR tant que la constante PSC_CLIENT_IP_HEADER n'est pas déclarée. Le déploiement documenté place WordPress en conteneur derrière Nginx Proxy Manager et ne règle que X-Forwarded-Proto. La constante n'apparaît que dans throttle.php et bin/verify-rate-limit.php : ni dans la documentation d'installation, ni dans les fichiers compose, ni dans la fiche de recette.

Dans cette configuration, tous les visiteurs ont l'adresse du proxy et les plafonds « par IP » deviennent des plafonds pour tout le site :
- 10 demandes de lien de connexion par heure pour toutes les familles ; au-delà, la demande est abandonnée en silence avec le message « lien envoyé » ;
- 5 demandes d'inscription par heure ; au-delà, « demande envoyée » s'affiche sans rien créer ;
- un visiteur anonyme bloque la connexion de toutes les familles avec 10 requêtes par heure ;
- la colonne ip du journal d'audit et des consultations mairie ne contient que l'adresse du proxy.

L'état réel du serveur n'est pas vérifiable depuis le dépôt. Si la constante y est absente, le défaut est de gravité haute (comportement faux visible par les familles).

**Preuve.** helpers/throttle.php:117 et 135 : « $header = defined('PSC_CLIENT_IP_HEADER') ? PSC_CLIENT_IP_HEADER : ''; » puis « return $remote ?: ''; ».

docker-compose.prod.yml:54-57 : WORDPRESS_CONFIG_EXTRA ne traite que « $_SERVER['HTTP_X_FORWARDED_PROTO'] ».

class-psc-parents.php:200 : « $ok_ip = psc_rate_limit_by_ip('ip_', 10, HOUR_IN_SECONDS); », puis lignes 215-216 « Message identique dans tous les cas ».

Un grep de PSC_CLIENT_IP_HEADER et PSC_TRUSTED_PROXIES sur le dépôt ne renvoie que throttle.php (commentaire et code) et bin/verify-rate-limit.php.

**Correction proposée.** Vérifier sur le serveur la valeur vue par PHP : colonne ip du journal d'audit, toutes les lignes portent-elles la même adresse ?

Documenter PSC_CLIENT_IP_HEADER et PSC_TRUSTED_PROXIES dans documentation/installation (prérequis, exemple compose) et ajouter une ligne « adresse IP cliente » à la fiche de recette.

Afficher une alerte dans Périscolaire › Maintenance quand REMOTE_ADDR est une adresse privée et que la constante est absente.

**Contre-vérification (incertain).** Le fait documentaire est exact : PSC_CLIENT_IP_HEADER et PSC_TRUSTED_PROXIES n'apparaissent que dans includes/helpers/throttle.php:112-135 et bin/verify-rate-limit.php, et documentation/installation/fiche-recette-p1.md n'a aucune ligne sur l'adresse IP cliente. Mais la prémisse d'impact est fausse pour la configuration citée : docker-compose.prod.yml:34 utilise wordpress:latest, dont Apache active mod_remoteip (RemoteIPHeader X-Forwarded-For, plages privées de confiance). Vérifié sur le conteneur de test de la même image : une requête portant « X-Forwarded-For: 198.51.100.200, 203.0.113.77 » est journalisée avec 203.0.113.77 (dernier maillon, non falsifiable par le client). Derrière Nginx Proxy Manager, REMOTE_ADDR est donc déjà l'adresse du visiteur sans la constante ; de plus docs/self-hosting-docker.md:3 précise que ce compose est une instance de test, pas la production. L'état du serveur réel (image, proxy) n'est pas vérifiable depuis le dépôt : le contrôle proposé (colonne ip du journal d'audit) reste le bon, et la documentation de la constante ne vaut que pour un hébergement sans mod_remoteip (nginx/php-fpm).

<a id="sau-04"></a>

### SAU-04 — Effacement RGPD du second parent : ses sessions et le lien commun restent valables

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : RGP-01.

**Emplacements** : `includes/class-psc-privacy.php:577-606`, `includes/class-psc-frontend-profil.php:231-235`, `includes/class-psc-parents.php:837-851`

**Constat.** erase_second_parent() vide les quatre champs du second parent et supprime les jetons de notification, mais n'appelle pas Psc_Parents::revoke_access(). L'époque de session du foyer n'est pas incrémentée et parents.token_hash n'est pas effacé.

Qui : la personne effacée (second parent retiré par la mairie via l'outil d'effacement de WordPress, typiquement après une séparation).

Ce qu'elle garde : sa session ouverte reste valable jusqu'à 12 heures (current() ne vérifie que la signature, l'époque et l'existence du foyer), et un lien de connexion déjà reçu ouvre encore une nouvelle session pendant sa durée de vie. Elle conserve donc l'accès complet au foyer : enfants, planning, factures, échanges.

Le retrait du second parent depuis le profil fait, lui, la révocation, précisément pour cette raison.

**Preuve.** class-psc-privacy.php:586-597 : $wpdb->update(... 'second_parent_email' => null ...) puis « if (class_exists('Psc_Login_Tokens')) Psc_Login_Tokens::forget_parent($parent->id); », sans autre appel.

class-psc-frontend-profil.php:231-235 : « la personne retirée peut détenir une session ouverte ou le lien commun encore valable — elles meurent immédiatement » suivi de « Psc_Parents::revoke_access((int) $parent->id); ».

Un grep de revoke_access ne trouve que class-psc-frontend-profil.php:209 et 235 et class-psc-parents.php:514 et 647.

**Correction proposée.** Appeler Psc_Parents::revoke_access((int) $parent->id) dans erase_second_parent() : il incrémente l'époque, efface token_hash et supprime déjà les jetons de notification. Ajouter le cas à bin/verify-rgpd.php : un cookie ouvert avant l'effacement est refusé après.

**Contre-vérification (confirmé).** Chemin retracé : l'effaceur WordPress route une demande portant l'adresse du second parent vers erase_second_parent() (includes/class-psc-privacy.php:562-569), qui vide les quatre champs et n'appelle que Psc_Login_Tokens::forget_parent() (577-597) ; ni psc_bump_session_epoch() ni l'effacement de parents.token_hash. resolve_current() ne contrôle que signature, révocation individuelle, époque et existence du foyer (includes/class-psc-parents.php:785-794) : un cookie ouvert par le second parent reste donc valable, et un lien commun de préfixe « 2 » encore vivant ouvre une session sans identité (296-300). Le retrait depuis le profil révoque bien (includes/class-psc-frontend-profil.php:231-235), et aucune décision de la feuille de route §6 ni point ouvert ne couvre cet écart ; bin/verify-rgpd.php ne teste pas le cas. Gravité ramenée à basse : la fenêtre est bornée à 12 h pour la session (includes/helpers/session.php:11-13) et à 30 min pour le lien, il faut une session ouverte juste avant l'effacement, par une personne légitimement autorisée jusque-là. La correction proposée est juste et suffisante (revoke_access incrémente l'époque, qui supprime déjà les jetons de notification, session.php:78-88) ; elle déconnecte aussi le titulaire, ce qui est le comportement déjà retenu ailleurs.

<a id="sau-06"></a>

### SAU-06 — Journal d'audit et table des options alimentés sans borne par un visiteur anonyme

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-parents.php:255-283`, `includes/class-psc-parents.php:330-342`, `includes/class-psc-parents.php:199-213`, `includes/class-psc-audit.php:196-197`

**Constat.** Aucune limite de débit ne précède l'écriture au journal sur trois chemins ouverts à un visiteur anonyme :
- un GET ?psc_pid=1&psc_token=x écrit une ligne famille.connexion_echouee à chaque appel ;
- un GET ?psc_lt=x fait de même ;
- une demande de lien refusée par la limite de débit écrit quand même une ligne « refus » par requête, et crée un transient par adresse e-mail soumise (le seau « mail_ » est évalué même quand le seau IP est plein).

Chaque ligne prend le verrou GET_LOCK('psc_audit_chain', 2) et met à jour une option. Une boucle de requêtes gonfle la table d'audit et wp_options, ralentit toutes les écritures journalisées et noie les vraies tentatives dans le bruit. L'écran des intervenants, lui, limite avant de journaliser.

**Preuve.** class-psc-parents.php:276-281 : « if (!hash_equals($parent->token_hash, psc_hash_token($token))) { Psc_Audit::log('famille.connexion_echouee', ...) », sans psc_rate_limit en amont dans maybe_consume_token().

class-psc-parents.php:199-200 : les deux seaux sont évalués l'un après l'autre, puis lignes 205-212 « Psc_Audit::log('famille.lien_envoye', array(... 'resultat' => 'refus' ...)) ».

**Correction proposée.** Poser psc_rate_limit_by_ip('login_fail_', 20, HOUR_IN_SECONDS) avant les Psc_Audit::log d'échec de maybe_consume_token() et de consume_notification_token() : au-delà, rediriger sans journaliser, ou n'écrire qu'une ligne de synthèse par fenêtre.

Dans handle_request_link(), tester le seau IP avant le seau e-mail et ne journaliser le refus qu'une fois par fenêtre.

**Contre-vérification (confirmé).** Aucun psc_rate_limit ne précède les Psc_Audit::log d'échec dans maybe_consume_token() (includes/class-psc-parents.php:255-283) ni dans consume_notification_token() (330-342), et Psc_Audit::log n'a ni dédoublonnage ni plafond avant le GET_LOCK et l'insertion (includes/class-psc-audit.php:132-197, 228-233). Preuve sur la stack de test : deux GET anonymes (?psc_pid=999999&psc_token=x et ?psc_lt=x) ont fait passer le nombre de lignes famille.connexion_echouee de 5 à 7. Dans handle_request_link(), les deux seaux sont évalués sans court-circuit puis le refus est journalisé à chaque requête (199-212) ; le nonce exigé (192) est celui des visiteurs anonymes, lisible sur la page publique. Deux nuances : le gonflement de wp_options est transitoire (un seau plein ne réécrit rien, includes/helpers/throttle.php:45-47, et WordPress purge chaque jour les transients expirés), seul le journal grossit durablement ; l'impact reste du bruit et de la charge, sans accès aux données, d'où la gravité basse. La correction proposée est valable ; la comparaison avec l'écran des intervenants est exacte (includes/class-psc-sidscm.php:526-545).

<a id="sau-07"></a>

### SAU-07 — Limiteur de débit non atomique, et clé par adresse IPv6 complète

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/helpers/throttle.php:29-55`, `includes/helpers/throttle.php:81-87`

**Constat.** psc_rate_limit() lit le compteur, le teste, puis le réécrit, sans verrou. N requêtes simultanées lisent la même valeur, passent toutes, et écrivent chacune « valeur + 1 » : la rafale ne compte que pour une. Le plafond effectif est donc multiplié par le niveau de parallélisme à chaque rafale, sur toute la fenêtre. Le commentaire des lignes 49-52 (« L'écart reste de l'ordre du nombre de requêtes concurrentes ») sous-estime l'effet.

Sont concernés les 3 liens par adresse et par quart d'heure (courriels en rafale vers une famille), les 5 demandes d'inscription par heure (envoi de courriels de confirmation à des adresses arbitraires) et les seaux de l'écran des intervenants.

Par ailleurs la clé « par IP » est l'adresse complète : un client IPv6 dispose de tout un préfixe /64 et change d'adresse à chaque requête.

**Preuve.** helpers/throttle.php:29 « $data = get_transient($transient); », ligne 45 « if ($data['count'] >= $max) { return false; } », lignes 53-54 « $data['count']++; set_transient($transient, $data, $data['expires'] - $now); ».

helpers/throttle.php:86 : « return psc_rate_limit($prefix . $ip, $max, $window); ».

**Correction proposée.** Incrément atomique : une petite table avec INSERT … ON DUPLICATE KEY UPDATE compteur = compteur + 1 puis relecture, ou GET_LOCK par clé autour de la lecture et de l'écriture ; wp_cache_incr() si un cache objet est présent.

Ramener une adresse IPv6 à son préfixe /64 avant de former la clé.

**Contre-vérification (confirmé).** Les citations sont exactes : includes/helpers/throttle.php:29 lit le transient, :45 teste, :53-54 réécrit, sans verrou, et le commentaire :49-52 reconnaît lui-même la course ; aucune décision de docs/feuille-de-route.md §6 ni point ouvert ne la couvre (seul P2-10, ligne 74, dit la limitation « couverte » par les tests). La clé par IP est bien l'adresse entière (throttle.php:86, psc_client_ip() :112-135 ne normalise rien), donc un client IPv6 qui change d'adresse dans son /64 échappe aux seaux par IP, sous réserve que le serveur soit joignable en IPv6 ; l'audit du 14/10 (docs/audits/2026-10-14-audit.md:122) l'avait déjà noté pour les intervenants, d'où la limite par intervenant (class-psc-sidscm.php:381-384). Nuance : « plafond multiplié par le parallélisme » est une borne haute théorique, car la fenêtre lecture-écriture ne dure qu'une requête SQL et le parallélisme est borné par les workers PHP ; les limites par adresse e-mail (class-psc-parents.php:199, class-psc-requests.php:336) restent le vrai frein au harcèlement d'une cible, et les codes intervenants font au moins 8 caractères (class-psc-sidscm.php:29). Non vérifié par exécution (aucune rafale lancée sur la stack de test) : verdict fondé sur la lecture du code. La correction est correcte ; GET_LOCK par clé ou wp_cache_incr évitent un changement de schéma, alors qu'une table dédiée passerait par la validation de schéma d'AGENTS §3.1.

<a id="sau-08"></a>

### SAU-08 — Trois actions famille sans jeton propre au foyer, dont une annulation déclenchable par un lien

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : SAC-05.

**Emplacements** : `includes/class-psc-parents.php:658-679`, `includes/class-psc-parents.php:917-930`, `includes/class-psc-messages-frontend.php:148-162`, `templates/portal-profil.php:12`, `templates/frontend-portal.php:103`, `templates/frontend-messages.php:76`, `includes/helpers/session.php:142-150`

**Constat.** Toutes les écritures du portail passent par authed_parent() ou ajax_parent(), qui exigent le jeton du foyer (psc_verify_parent_nonce), parce que le nonce WordPress d'un visiteur non connecté est identique pour tous. Trois gestionnaires ne vérifient que ce nonce commun : handle_cancel_email_change(), handle_logout() et handle_ack().

Les deux premiers ne lisent aucun champ POST et ne contrôlent pas la méthode. Un lien admin-post.php?action=psc_cancel_email_change&_wpnonce=&lt;nonce> ouvert par la victime (navigation de premier niveau, cookie SameSite=Lax envoyé) annule son changement d'adresse en attente ; le même lien avec psc_logout la déconnecte. Qui : toute famille inscrite, qui lit ces nonces dans son propre espace. Impact : nuisance.

handle_ack() lit $_POST : il n'est protégé que par SameSite=Lax.

Le jeton du foyer dépend de l'action, du foyer et de la tranche horaire, pas de la session : une personne dont l'accès vient d'être révoqué connaît encore des jetons valables jusqu'à 24 heures. Là aussi, seul SameSite=Lax s'y oppose.

**Preuve.** class-psc-parents.php:659 et 666 : « check_admin_referer('psc_cancel_email_change'); » puis « $parent = self::current(); », sans psc_verify_parent_nonce.

templates/portal-profil.php:12 : « &lt;?php wp_nonce_field('psc_cancel_email_change'); ?> » sans psc_parent_nonce_field, alors que la ligne 21 porte les deux.

helpers/session.php:146 : le message signé est « $tick . '|' . $action . '|' . (int) $parent_id ».

**Correction proposée.** Faire passer handle_cancel_email_change() et handle_ack() par authed_parent() et ajouter psc_parent_nonce_field() aux deux formulaires.

Refuser toute méthode autre que POST dans handle_logout() et handle_cancel_email_change().

En option, inclure l'époque de session du foyer dans psc_parent_nonce().

**Contre-vérification (confirmé).** Chemin retracé : handle_cancel_email_change() (includes/class-psc-parents.php:658-679) et handle_logout() (:917-930) ne font que check_admin_referer() puis current(), sans psc_verify_parent_nonce ni contrôle de méthode, et les formulaires n'émettent que le nonce WordPress (templates/portal-profil.php:12, templates/frontend-portal.php:103) ; aucun filtre nonce_user_logged_out n'existe, donc ce nonce est commun à tous les visiteurs non connectés. Vérifié sur la stack de test, sans session : un GET admin-post.php?action=psc_logout&_wpnonce=&lt;nonce uid 0> répond 302 vers ?psc_msg=logged_out et efface le cookie, un nonce faux répond 403, et le GET psc_cancel_email_change passe le contrôle du nonce (302) ; l'annulation effective sur une session ouverte découle du code (cookie SameSite=Lax envoyé en navigation de premier niveau, class-psc-parents.php:723), je ne l'ai pas rejouée. Conditions : l'attaquant est une famille inscrite qui lit ces nonces dans son espace, la victime ouvre le lien avec une session active (et un changement d'adresse en attente pour l'annulation) ; impact limité à une nuisance, moindre que le login CSRF déjà accepté (docs/feuille-de-route.md:24 et :125). Un GET échappe en plus au journal générique, qui n'écoute que POST (includes/class-psc-audit.php:51). handle_ack() (includes/class-psc-messages-frontend.php:148-162) lit $_POST et n'est donc exposé qu'à un POST intersite que Lax bloque, comme le rejeu d'un jeton de foyer après révocation (includes/helpers/session.php:142-150). Correction à ajuster : authed_parent() est protected dans Psc_Frontend_Base (includes/class-psc-frontend-base.php:25), dont ni Psc_Parents ni Psc_Messages_Frontend n'héritent ; il faut appeler psc_verify_parent_nonce() directement ou exposer un helper.

<a id="sau-09"></a>

### SAU-09 — psc_sign() sans séparation de domaine : cookie famille et cookie de consultation interchangeables

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/helpers/crypto.php:216-218`, `includes/class-psc-parents.php:711-712`, `includes/class-psc-parents.php:877-881`, `includes/class-psc-impersonation.php:230-238`, `includes/class-psc-impersonation.php:273-279`, `includes/class-psc-impersonation.php:393-394`, `includes/helpers/session.php:102`, `includes/class-psc-menus.php:486`

**Constat.** La même clé signe quatre types de messages sans préfixe de contexte : le cookie famille, le cookie de consultation mairie, l'empreinte de l'adresse de connexion et le jeton de désinscription. Les deux cookies ont la même forme (cinq champs puis la signature) : la signature de l'un est donc valable pour l'autre.

Aucune usurpation n'en découle aujourd'hui, mais seulement par l'ordre des champs : un cookie de consultation relu comme cookie famille place l'identifiant de l'agent à la position de l'échéance, donc il est expiré ; un cookie famille relu comme cookie de consultation place l'époque à la position de l'échéance, donc il est expiré aussi.

Un effet réel subsiste. La branche « expiré » de Psc_Impersonation::active() clôt la ligne de consultation dont l'identifiant vaut le premier champ du cookie, avant tout contrôle d'utilisateur. Une famille dont l'identifiant de session ne contient que des chiffres (environ une session sur 4 700, et le lien de connexion est rejouable) peut présenter son cookie famille sous le nom psc_impersonation et clore une consultation en cours dont l'identifiant égale celui de son foyer. C'est ce que le commentaire de la ligne 294 dit vouloir interdire. Impact : nuisance.

Les deux autres usages sont tronqués (20 et 40 caractères), ce qui est la seule raison pour laquelle ils ne donnent pas de signature complète sur un message choisi par l'utilisateur (une adresse e-mail peut contenir « | »).

**Preuve.** class-psc-parents.php:711 : « $payload = $parent_id . '|' . $expires . '|' . $sid . '|' . $epoch . '|' . $login; ».

class-psc-impersonation.php:393 : « $payload = $id . '|' . $wp_user_id . '|' . $family_id . '|' . $expires . '|' . $session_hash; ». Les deux sont signés par psc_sign($payload).

class-psc-impersonation.php:275-276 : « if ($expired) { if ($row && !$row->ended_at) self::end((int) $row->id, 'expiration'); ».

**Correction proposée.** Donner un contexte à psc_sign() : psc_sign($payload, 'session'), 'impersonation', 'login_fp', 'menu_unsub', inclus dans le message HMAC ou dans une sous-clé dérivée. Les sessions ouvertes sont invalidées une fois, comme pour SEC-07.

Dans active(), ne clore la ligne sur la branche « expiré » que si $row->expires_at est réellement dépassé.

**Contre-vérification (confirmé).** psc_sign() n'a aucun contexte (includes/helpers/crypto.php:216-218) et les deux cookies signent cinq champs séparés par « | » (includes/class-psc-parents.php:711-712, includes/class-psc-impersonation.php:393-394) : la signature de l'un est valable pour l'autre. L'absence d'usurpation est exacte dans les deux sens : relu comme cookie famille, l'identifiant de l'agent tombe à la place de l'échéance et class-psc-parents.php:906 le rejette ; relu comme cookie de consultation, l'époque tombe à la place de l'échéance. Les deux autres usages sont tronqués à 20 et 40 caractères (includes/helpers/session.php:102, includes/class-psc-menus.php:486). L'effet résiduel est réel d'après le code : read_cookie() (class-psc-impersonation.php:232-238) accepte un cookie famille dont le sid de 18 caractères hexadécimaux est tout en chiffres (0,625^18, soit environ 1 sur 4 700), puis active() clôt la ligne dont l'id vaut l'identifiant du foyer avant tout contrôle d'utilisateur (:273-277), atteint par tout visiteur via Psc_Parents::resolve_current() (class-psc-parents.php:773-774). Conditions très étroites : il faut que l'identifiant du foyer attaquant égale celui d'une consultation ouverte à cet instant (30 minutes, une seule occasion par foyer), pour une simple clôture marquée « expiration » ; c'est de la défense en profondeur, gravité basse au plus. Non rejoué sur la stack de test. La correction (contexte dans psc_sign, clôture seulement si expires_at est dépassé) est adaptée ; les jetons de désinscription déjà envoyés par e-mail seraient invalidés si le contexte s'applique aussi à menu_unsub, à garder inchangé ou à traiter à part.

<a id="sau-10"></a>

### SAU-10 — Intervenants : ancien code partagé en clair et réactivable, session glissante sans plafond ni fermeture côté serveur

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P1-01 (mis de côté) vise l'authentification renforcée et les postes partagés ; ces deux points n'y figurent pas.

**Emplacements** : `includes/class-psc-sidscm.php:319-325`, `includes/class-psc-sidscm.php:333-337`, `includes/class-psc-admin-config.php:179-180`, `templates/admin-settings.php:572-577`, `includes/class-psc-sidscm.php:300`, `assets/js/sidscm.js:125-128`

**Constat.** 1. L'ancien code partagé reste enregistré en clair dans l'option psc_sidscm_access_code, affiché en clair et modifiable dans les Réglages, comparé sans tenir compte de la casse et sans longueur minimale. Il redevient valide dès que le registre des intervenants est vide (dernier intervenant supprimé en vidant son nom), sans avertissement, et sans le plafond par intervenant puisque l'identifiant est vide. Exploitable seulement si la mairie vide le registre.

2. Le jeton de session d'un intervenant est renouvelé pour 8 heures à chaque appel, sans durée maximale : il ne s'éteint jamais tant qu'il sert. Le bouton de verrouillage n'efface que l'état du navigateur ; aucun appel ne supprime le transient côté serveur.

**Preuve.** class-psc-sidscm.php:321 : « if (!$rows && self::code_valid($code)) { ».

class-psc-admin-config.php:180 : « update_option('psc_sidscm_access_code', mb_substr(trim($sidscm_code), 0, 40)); ».

templates/admin-settings.php:574 : « value="&lt;?php echo esc_attr(get_option('psc_sidscm_access_code', '')); ?>" ».

class-psc-sidscm.php:300 : « set_transient(self::session_key($token), $actor, self::SESSION_TTL); ».

sidscm.js:125-127 : lock() ne fait que « state.code = ''; state.sessionToken = ''; ».

**Correction proposée.** Supprimer l'option et le champ du code partagé dès qu'un intervenant existe (migration), ou retirer ce repli.

Stocker l'heure d'ouverture dans le transient et refuser la session au-delà d'une durée absolue (8 à 12 heures).

Ajouter une action psc_sidscm_lock qui supprime le transient, appelée par lock().

**Contre-vérification (confirmé).** Chemin retracé : POST anonyme psc_sidscm_unlock (nonce public) avec intervenant_id vide -> ajax_unlock (includes/class-psc-sidscm.php:526-553) -> authenticate() dont le repli « if (!$rows && self::code_valid($code)) » (l.321) accepte le code de l'option psc_sidscm_access_code, comparé en majuscules (l.333-337), enregistré sans longueur minimale (includes/class-psc-admin-config.php:179-180) et affiché en type="text" (templates/admin-settings.php:573-574) ; avec un identifiant vide, seul le seau par IP de 20/h s'applique (l.384). La session est bien prolongée de 8 h à chaque appel (l.300, SESSION_TTL l.27) sans heure d'ouverture dans le transient (l.552-553), et aucune action de verrouillage n'existe côté serveur (hooks l.52-65 ; lock() de assets/js/sidscm.js:125-136 est purement local). Deux nuances que le constat manque : la condition est « registre vide », ce qui inclut un registre jamais rempli (le code partagé est alors le mode nominal, P1-01 étant mis de côté — docs/feuille-de-route.md:59, qui liste déjà ouvert le « verrouillage des postes partagés ») ; dans ce cas la gravité monte à moyenne, d'autant qu'une session ouverte avec le code partagé n'est jamais revérifiée contre le code (legacy_ok, l.294) et survit donc à son changement ou à sa suppression, contrairement à ce qu'affirme l'aide du champ. La correction est acceptable dans sa variante conditionnelle (supprimer l'option dès qu'un intervenant existe) ; « retirer ce repli » sans vérifier l'état de la production couperait l'accès des intervenants, et il faudrait aussi imposer MIN_CODE_LENGTH au code partagé et revérifier code_valid() pour les sessions sans identité.

<a id="sau-11"></a>

### SAU-11 — Époque de session : une option unique pour tous les foyers, mise à jour sans verrou

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/helpers/session.php:71-88`

**Constat.** psc_bump_session_epoch() lit le tableau de tous les foyers, incrémente une entrée et réécrit le tableau entier. Deux révocations simultanées de foyers différents (retrait d'un second parent, confirmation d'un changement d'adresse) se recouvrent : la seconde écriture efface l'incrément de la première. Les sessions qui devaient mourir restent alors valables jusqu'à 12 heures, sans trace.

La fenêtre est de quelques millisecondes : c'est improbable à l'échelle d'une commune, mais silencieux quand cela arrive.

Les entrées des foyers supprimés ne sont jamais retirées du tableau.

**Preuve.** helpers/session.php:81-84 : « $map = get_option('psc_session_epoch', array()); … $map[$parent_id] = psc_session_epoch($parent_id) + 1; update_option('psc_session_epoch', $map, false); ».

**Correction proposée.** Porter l'époque dans une colonne parents.session_epoch incrémentée par « UPDATE … SET session_epoch = session_epoch + 1 » : c'est atomique et supprimé avec le foyer. Changement de schéma, donc point d'arrêt AGENTS §3.1.

À défaut, encadrer la lecture et l'écriture par un GET_LOCK.

**Contre-vérification (confirmé).** psc_bump_session_epoch() fait bien lecture, modification puis réécriture du tableau entier dans une seule option (includes/helpers/session.php:81-84), sans verrou, et ses seuls appelants passent par Psc_Parents::revoke_access() (includes/class-psc-parents.php:842 ; déclencheurs class-psc-parents.php:514, 647 et class-psc-frontend-profil.php:209, 235) : deux révocations simultanées de foyers différents perdent un incrément, et la session visée reste valable jusqu'à 12 h puisque resolve_current() ne compare que l'époque (class-psc-parents.php:792) ; le lien de connexion, lui, est tout de même effacé (l.844-850). La fenêtre est plus large que « quelques millisecondes » : get_option() met le tableau en cache pour la requête dès le contrôle de session (l.792), donc la copie réécrite date du début de la requête, mais la probabilité reste négligeable à l'échelle d'une commune. Aucun nettoyage des foyers supprimés dans includes/ (seul bin/verify-sessions-demandes.php:151-154 le fait), sans conséquence autre que la taille de l'option. Le point n'est pas listé dans la feuille de route. Correction : la colonne atomique est la bonne solution mais doit reprendre les époques existantes par une migration ; le repli GET_LOCK est insuffisant tel quel, car il faut aussi purger le cache d'options (wp_cache_delete) avant de relire sous verrou, sinon la copie périmée est réécrite.

<a id="sau-12"></a>

### SAU-12 — Trois anciens formats du cookie de session encore acceptés, dont un non révocable

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-parents.php:882-903`, `includes/class-psc-parents.php:860-865`, `includes/helpers/session.php:67-69`

**Constat.** read_session_cookie() accepte encore les cookies à 5, 4 et 3 champs. Ils sont décrits comme une fenêtre de migration « qui se referme seule en moins de douze heures ». Or la clé de signature a changé au déploiement de SEC-07 (15/10/2026) et la durée de vie est de 12 heures : plus aucun cookie de ces formats ne peut être valide.

Ces branches sont mortes. Elles gardent en plus un format sans identifiant de session, donc non révocable à la déconnexion, et sans époque. Elles ne sont pas exploitables sans la clé, mais elles élargissent ce qu'un cookie signé peut vouloir dire (voir le constat sur psc_sign).

**Preuve.** class-psc-parents.php:896-900 : « } elseif (count($parts) === 3) { list($pid, $expires, $sig) = $parts; $payload = $pid . '|' . $expires; $sid = ''; $epoch = '0'; ».

docs/feuille-de-route.md:138 : « Toutes les familles ont été déconnectées une fois au déploiement (SEC-07) ».

**Correction proposée.** Ne garder que le format à 6 champs dans read_session_cookie(). Retirer les commentaires de migration correspondants, dont helpers/session.php:67-69.

**Contre-vérification (confirmé).** Les branches à 5, 4 et 3 champs existent bien (includes/class-psc-parents.php:882-901) et open_session() n'émet plus que le format à 6 champs (l.711-712, depuis v5.35.0) ; l'échéance étant dans la charge signée et le TTL de 12 h (includes/helpers/session.php:11-13), aucun ancien cookie ne peut plus être valide en production, où SEC-07 est déclaré déployé (docs/feuille-de-route.md:138). L'argument « la clé a changé » n'est vrai que si une clé hors base existe (includes/helpers/crypto.php:204-209), mais l'argument du TTL suffit seul. Le format à 3 champs échappe bien à la révocation individuelle (sid vide, psc_session_is_revoked l.786) ; je n'ai trouvé aucune autre charge signée par psc_sign() réutilisable sous ces formats (class-psc-impersonation.php:236-238 à 6 champs, signatures tronquées en class-psc-menus.php:486 et session.php:102), donc rien d'exploitable sans la clé. En revanche la branche à 5 champs n'est pas strictement morte : bin/verify-sessions-demandes.php:474-478 forge un cookie à 5 champs et exige qu'il soit accepté (« SEC-02 : cookie antérieur refusé »). La correction est donc incomplète : il faut retirer ou inverser cette vérification dans le même commit, en plus des commentaires de class-psc-parents.php:860-865 et session.php:67-69.

<a id="sau-13"></a>

### SAU-13 — Commentaires de sécurité qui ne décrivent plus le code

**Gravité** : basse · **Catégorie** : commentaire · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-messages-frontend.php:94-99`, `includes/class-psc-sidscm.php:359-362`, `assets/js/sidscm.js:78-81`, `includes/class-psc-sidscm.php:8-12`, `includes/helpers/audit.php:151`, `templates/frontend-portal.php:101`

**Constat.** 1. class-psc-messages-frontend.php:97-98 affirme que les journaux d'accès « ne gardent plus le jeton ». La première requête ?psc_msg=ID&t=JETON est pourtant journalisée par le serveur et par le proxy avant la redirection. Le risque est accepté (RGPD-09), mais l'affirmation est fausse.

2. class-psc-sidscm.php:359-362 et sidscm.js:78-81 disent que le code d'accès est renvoyé et revalidé à chaque appel. Depuis les sessions individuelles, le navigateur efface le code après le déverrouillage (sidscm.js:113) et n'envoie que le jeton de session. Ce commentaire a justifié de laisser le code accepté partout (voir le premier constat).

3. class-psc-sidscm.php:8-12 contient une phrase tronquée (« Protégée par un code d'accès unique configuré en Registre serveur d'identités individuelles ») et helpers/audit.php:151 parle encore de « code partagé ».

4. templates/frontend-portal.php:101 affiche « Connecté avec » suivi de l'adresse du titulaire, même quand la session a été ouverte par le second parent : le libellé est faux pour lui.

**Preuve.** class-psc-messages-frontend.php:97-98 : « l'historique du navigateur, les en-têtes Referer et les journaux d'accès ne gardent plus le jeton ».

class-psc-sidscm.php:359-360 : « Les appels légitimes portent toujours le bon code (sidscm.js le renvoie depuis son état à chaque requête) ».

templates/frontend-portal.php:101 : « &lt;?php echo esc_html($parent->email); ?> ».

**Correction proposée.** Corriger les quatre commentaires. Pour le point 4, afficher l'adresse correspondant à Psc_Parents::session_login_role() (second_parent_email quand le rôle est « second »).

**Contre-vérification (confirmé).** Les quatre points sont exacts à la relecture, et aucun n'ouvre de faille : ce sont des commentaires périmés et un libellé d'interface. (1) includes/class-psc-messages-frontend.php:94-99 affirme que les journaux d'accès « ne gardent plus le jeton », alors que la première requête GET ?psc_msg=ID&t=JETON atteint le serveur avant la redirection (l.103-116) et y est donc journalisée ; l'historique et le Referer sont en revanche bien couverts, et docs/feuille-de-route.md:25 et :136 n'acceptent que le stockage en clair, pas cette affirmation. (2) assets/js/sidscm.js:23, 113 et 126 ne mettent jamais state.code à autre chose que la chaîne vide et la l.823 précise qu'il n'est pas stocké : après déverrouillage seul le jeton de session part, ce qui rend faux sidscm.js:78-81 et includes/class-psc-sidscm.php:359-362 (« portent toujours le bon code », « code périmé dans un localStorage ») ; le code individuel reste bien accepté sur tout endpoint via require_code() puis authenticate() (l.364-366, 306-318), mais le lien de causalité avancé (« ce commentaire a justifié… ») n'est pas vérifiable dans le code. (3) La phrase tronquée de class-psc-sidscm.php:8-9 et le « code partagé » de includes/helpers/audit.php:151 existent tels que cités. (4) templates/frontend-portal.php:100-101 affiche toujours $parent->email sous « Connecté avec », alors que Psc_Parents::session_login_role() (includes/class-psc-parents.php:806-821) sait distinguer le second parent ; c'est un défaut d'affichage et non un commentaire, sans fuite puisque le foyer est partagé. La correction proposée est juste mais incomplète pour le point 4 : il faut prévoir le rôle vide (consultation mairie, cookie antérieur sans identité) avec repli sur l'adresse du titulaire ou un libellé neutre, et tests/parent-connu.spec.ts:248 ne couvre que le titulaire.
