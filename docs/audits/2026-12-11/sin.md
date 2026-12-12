# Audit du 11/12/2026 — Sécurité — injections et sorties

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Axe 2 (injections et sorties), par inventaire puis lecture de chaque occurrence dans includes/, templates/ et assets/js/ (racine : la racine du dépôt). Un seul défaut exploitable : un XSS stocké dans l'onglet « Habilitations » du portail, où esc_js() est utilisé dans un attribut onclick ; un responsable du foyer peut y faire exécuter du script dans la session de l'autre. Quatre écarts de défense en profondeur sont classés « basse » : export ODS, filtre DOCTYPE des classeurs et notes du fournisseur, aperçus d'e-mails en iframe, HTML concaténé dans deux scripts d'administration. Le reste est sain : aucune injection SQL (prepare() partout, identifiants ORDER BY / colonnes tirés de listes fermées, IN sur entiers castés, LIKE via esc_like), redirections uniquement par wp_safe_redirect, noms de fichiers des Content-Disposition validés, en-têtes d'e-mails issus d'options ou validés par is_email, CSV neutralisé par psc_csv_escape(), pain.008 et classeurs XLSX écrits par DOM avec liste blanche, modèles d'e-mails rendus par nl2br(esc_html()) après interpolation, libellés et noms de fichiers du fournisseur échappés à l'affichage, sidscm.js échappe tout ce qu'il injecte, aucun unserialize / eval / extract ni include dynamique sur donnée externe. Non couvert : bin/, la bibliothèque FPDF embarquée, et tout rejeu dans un navigateur (lecture seule) ; les comportements de sanitize_text_field(), esc_js(), htmlspecialchars() et DOMDocument ont seulement été évalués isolément en PHP 8.3, sans charger le plugin.

## Constats retenus (5)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [SIN-01](#sin-01) | moyenne | sécurité | S | confirmé | XSS stocké : esc_js() dans un attribut onclick avec le nom d'une personne autorisée |
| [SIN-02](#sin-02) | basse | sécurité | S | confirmé | Export ODS : caractères de contrôle non retirés, une saisie de famille rend le fichier illisible |
| [SIN-03](#sin-03) | basse | sécurité | S | confirmé | Classeurs et notes du fournisseur : le refus des DOCTYPE se contourne par un XML en UTF-16 |
| [SIN-04](#sin-04) | basse | sécurité | S | confirmé | Aperçus d'e-mails en iframe srcdoc sans attribut sandbox |
| [SIN-05](#sin-05) | basse | sécurité | S | confirmé | HTML assemblé par concaténation dans deux scripts d'administration |

<a id="sin-01"></a>

### SIN-01 — XSS stocké : esc_js() dans un attribut onclick avec le nom d'une personne autorisée

**Gravité** : moyenne · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : Nouveau. Voisin de PRA-13 (JS en ligne dans les gabarits), qui ne cite ni ce gabarit ni ce défaut.

**Emplacements** : `templates/portal-habilitations.php:47`, `includes/class-psc-pickup-persons.php:163-175`, `includes/class-psc-frontend-pickup.php:100`, `includes/class-psc-requests.php:1040-1042`, `templates/admin-factures.php:220`, `templates/admin-annees.php:304`

**Constat.** Chemin : champ POST « prenom » ou « nom » d'une personne autorisée (actions psc_parent_add_household_pickup_person / psc_parent_update_pickup_person, ou personnes_autorisees d'une demande d'inscription approuvée) -> psc_post() -> Psc_Pickup_Persons::sanitize_fields() (sanitize_text_field + mb_substr seulement) -> table psc_pickup_persons -> esc_js() dans l'attribut onclick du bouton « Retirer ». esc_js() conserve les entités numériques déjà formées : « \ » ressort « \ », que le navigateur décode en « \ » avant d'évaluer le JS ; l'antislash ajouté devant l'apostrophe est alors neutralisé et la chaîne se ferme. Un prénom tel que « \'+alert(1));// » donne, une fois l'attribut décodé, « return confirm('Retirer \\'+alert(1));// … ». Qui : toute session du foyer (titulaire ou second parent) ; la victime est l'autre responsable du même foyer, au clic sur « Retirer ». Gain : du script dans la session de l'autre responsable, sans CSP ; par exemple le second parent peut faire soumettre par le titulaire le formulaire de profil avec une nouvelle adresse de connexion, ce que le contrôle de rôle (class-psc-frontend-profil.php:47-51) lui interdit ; le lien de confirmation part à l'adresse qu'il a choisie (l'ancienne adresse reçoit toutefois un lien d'annulation). La mairie en consultation « Voir comme la famille » n'est pas atteinte tant que le JS du portail s'exécute : le bouton y est désactivé (assets/js/portal.js:27-36, assets/js/psc-ajax.js:60-65), protection uniquement côté client. Même motif, non exploitable aujourd'hui, dans admin-factures.php:220 (adresse e-mail : « ; » et parenthèses interdits) et admin-annees.php:304 (clé d'année saisie par l'administration). Non rejoué dans un navigateur.

**Preuve.** templates/portal-habilitations.php:47 : « onclick="return confirm('&lt;?php echo esc_js(__('Retirer', …)); ?> &lt;?php echo esc_js($p->prenom . ' ' . $p->nom); ?> … &lt;?php echo esc_js($c->prenom); ?> ?');" ». includes/class-psc-pickup-persons.php:165 : « 'nom' => mb_substr(sanitize_text_field($fields['nom'] ?? ''), 0, 191), ». Évaluation des fonctions du cœur WordPress sur la charge : sanitize_text_field() la rend inchangée (« \'+alert(1));// »), esc_js() rend « \\'+alert(1));// », soit après décodage des entités « \\'+alert(1));// ».

**Correction proposée.** Sortir le message de l'attribut d'événement : data-psc-confirm="&lt;?php echo esc_attr($message); ?>" lu par un écouteur délégué dans assets/js/portal.js (la valeur n'est alors jamais réanalysée comme du JS). Ne pas remplacer par esc_attr(wp_json_encode()) seul : esc_attr() conserve lui aussi les entités déjà formées (« " » refermerait la chaîne) ; à défaut d'écouteur, encoder avec JSON_HEX_AMP | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT. Appliquer le même traitement à admin-factures.php:220 et admin-annees.php:304, et ajouter un cas Playwright avec un prénom contenant « \' ».

**Contre-vérification (confirmé).** Chemin retracé de bout en bout sans contrôle bloquant : psc_post() (includes/helpers/request.php:15-18) puis Psc_Pickup_Persons::sanitize_fields() (includes/class-psc-pickup-persons.php:163-170) n'appliquent que sanitize_text_field + mb_substr, is_valid() (:172-175) ne contrôle que le téléphone, et la valeur ressort par esc_js() dans l'attribut onclick de templates/portal-habilitations.php:47, section incluse sans condition dans le portail (templates/frontend-portal.php:253) ; aucun filtre js_escape ni CSP dans le dépôt. Sur la stack de test (WP 7.1, PHP 8.3), sanitize_text_field() laisse « \'+alert(1));// » intact et esc_js() rend « \\'+alert(1));// » ; j'ai rejoué cette sortie exacte dans Chromium sans tête sur une page statique isolée : l'attribut décodé vaut « return confirm('Retirer \\'+alert(1));// … » et alert(1) s'exécute au clic (le constat d'origine ne l'avait pas rejoué). Conditions : attaquant avec une session du foyer, victime = l'autre responsable du même foyer qui clique « Retirer » ; le gain réel est le contournement du contrôle SEC-02 (includes/class-psc-frontend-profil.php:46-50, décision du 15/10/2026 dans docs/feuille-de-route.md:138), atténué par le lien d'annulation envoyé à l'ancienne adresse (includes/class-psc-parents.php:409-416) ; la mairie en consultation n'est protégée que par la désactivation côté client (assets/js/portal.js:23-36, assets/js/psc-ajax.js:60-65 ; un bouton disabled ne déclenche pas onclick, vérifié), d'où le maintien en « moyenne » et non plus. Les deux autres emplacements ne sont effectivement pas exploitables (sanitize_email retire « ; » et les parenthèses, et une entité sans point-virgule est ré-encodée par esc_js) ; la correction par data-psc-confirm + esc_attr est bonne, mais incomplète telle que rédigée : portal.js n'est pas chargé dans l'admin, il faut un écouteur équivalent côté admin pour admin-factures.php:220 et admin-annees.php:304.

<a id="sin-02"></a>

### SIN-02 — Export ODS : caractères de contrôle non retirés, une saisie de famille rend le fichier illisible

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/helpers/ods.php:39-46`, `includes/class-psc-invoices.php:820-861`, `includes/class-psc-admin-audit.php:363`, `includes/class-psc-frontend-profil.php:115`, `includes/class-psc-requests.php:526`

**Constat.** psc_ods_escape_text() échappe les cellules par htmlspecialchars(ENT_XML1) sans retirer les caractères interdits en XML 1.0 (U+0001 à U+0008, U+000B, U+000C, U+000E à U+001F). Chemin : champ « sepa_titulaire » du profil ou de la demande d'inscription -> psc_post() (sanitize_text_field, qui conserve ces caractères) -> colonne sepa_titulaire -> Psc_Invoices::build_sepa_ods() -> content.xml. Qui : une famille connectée en prélèvement (ou un demandeur anonyme dont la demande est approuvée). Effet : le content.xml de l'export ODS des prélèvements du mois n'est plus du XML bien formé, pour toutes les familles du fichier ; l'export CSV et le pain.008 (liste blanche de caractères) ne sont pas touchés. Pas de fuite ni d'exécution : écart de robustesse. L'ouverture dans LibreOffice n'a pas été essayée.

**Preuve.** includes/helpers/ods.php:43 : « return htmlspecialchars($p, ENT_XML1 | ENT_QUOTES, 'UTF-8'); ». includes/class-psc-frontend-profil.php:115 : « $titulaire   = psc_post('sepa_titulaire'); ». Évaluation en PHP 8.3 : sanitize_text_field("a\x01b\x0bc") rend les octets 61 01 62 0b 63 ; htmlspecialchars("Dup\x01ont\x0b", ENT_XML1 | ENT_QUOTES) les laisse passer ; DOMDocument::loadXML() du résultat renvoie false.

**Correction proposée.** Dans psc_ods_escape_text(), retirer avant l'échappement tout caractère hors de [\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}] (preg_replace avec le modificateur u), et couvrir le cas dans le script de vérification des exports.

**Contre-vérification (confirmé).** psc_ods_escape_text() (includes/helpers/ods.php:39-46) ne fait que htmlspecialchars(ENT_XML1 | ENT_QUOTES) ; sepa_titulaire arrive par psc_post() (includes/class-psc-frontend-profil.php:115, includes/class-psc-requests.php:526), n'est renettoyé que par sanitize_text_field + mb_substr (includes/class-psc-parents.php:984), puis part tel quel dans sepa_rows() (includes/class-psc-invoices.php:751) et build_sepa_ods() (:820-861) ; aucun contrôle de jeu de caractères en amont. Vérifié sur la stack de test : sanitize_text_field("Dup\x01ont\x0bX") conserve les octets 01 et 0b, psc_ods_escape_text() aussi, et DOMDocument::loadXML() du résultat renvoie false. Le test unitaire existant (tests/unit/run.php:539-551) ne couvre pas ce cas et rien dans docs/feuille-de-route.md ne le liste. Impact limité à un export ODS mal formé (CSV et pain.008 non touchés), le comportement de LibreOffice n'a pas été essayé : gravité basse maintenue. La correction proposée est juste, à un détail près : preg_replace avec le modificateur u renvoie null sur de l'UTF-8 invalide, il faut prévoir ce cas (repli sur chaîne vide ou wp_check_invalid_utf8 avant).

<a id="sin-03"></a>

### SIN-03 — Classeurs et notes du fournisseur : le refus des DOCTYPE se contourne par un XML en UTF-16

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-ooxml.php:76-81`

**Constat.** Le garde-fou contre les DOCTYPE et les entités cherche les chaînes ASCII dans les octets bruts de la partie XML. Une partie encodée en UTF-16 (admise par XML et par libxml) ne contient pas ces octets : elle passe le filtre, est analysée, et ses entités internes sont développées dans textContent. Source : le fichier .xlsx ou .docx du fournisseur que la secrétaire dépose. Impact borné : sans LIBXML_NOENT, les entités externes ne sont pas chargées (vérifié), et libxml plafonne le développement des entités internes ; il ne reste qu'un garde-fou qui ne tient pas sa promesse.

**Preuve.** includes/class-psc-ooxml.php:76 : « if (stripos($xml, '&lt;!DOCTYPE') !== false || stripos($xml, '&lt;!ENTITY') !== false) { » puis :81 « $ok = $doc->loadXML($xml, LIBXML_NONET); ». Évaluation en PHP 8.3 / libxml 2.9.14 sur un document UTF-16 avec DOCTYPE : les deux stripos() renvoient false, loadXML() renvoie true, l'entité interne est développée (« INJ »), l'entité externe file:// reste vide.

**Correction proposée.** Contrôler après l'analyse, indépendamment de l'encodage : refuser le document si $doc->doctype !== null (en conservant le filtre actuel comme premier barrage).

**Contre-vérification (confirmé).** Le garde de includes/class-psc-ooxml.php:76 cherche « &lt;!DOCTYPE » et « &lt;!ENTITY » dans les octets bruts avant loadXML($xml, LIBXML_NONET) (:81). Vérifié sur la stack de test (PHP 8.3.33, libxml 2.9.14) en appelant Psc_Ooxml::load() : le même document est refusé en ASCII, mais accepté en UTF-16 avec BOM, $doc->doctype est renseigné, l'entité interne est développée dans textContent (« INJ ») et l'entité externe file:// reste vide ; textContent est bien le point de lecture des appelants (includes/class-psc-menu-xlsx.php:249-252, includes/class-psc-menu-docx.php:52). Nuance sur l'affirmation « libxml plafonne » : l'imbrication est bien refusée (deux niveaux de 10 références rejetés), mais la répétition à plat d'une entité de moins de 1000 octets ne l'est pas (13 952 octets en entrée donnent 1 800 000 octets de texte, soit ×129, mesuré à petite échelle seulement) ; avec la limite de 8 Mo par partie (:20), le pire cas plausible est l'épuisement mémoire de la requête de la secrétaire qui dépose le fichier, sans fuite de données. Gravité basse maintenue (fichier déposé par un rôle de confiance, origine fournisseur). La correction proposée ($doc->doctype !== null après analyse, filtre actuel conservé) est correcte et indépendante de l'encodage.

<a id="sin-04"></a>

### SIN-04 — Aperçus d'e-mails en iframe srcdoc sans attribut sandbox

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-menu-choix-detail.php:237-240`, `templates/admin-supplier-orders.php:105-108`, `templates/admin-supplier-orders.php:262-265`

**Constat.** Trois iframes affichent le HTML d'un e-mail (aperçu avant envoi, et corps enregistré en base pour l'historique des commandes) par srcdoc, sans sandbox : le document hérite de l'origine de wp-admin. Le HTML produit aujourd'hui est échappé à la source (templates/email/supplier-order.php, Psc_Mailer), donc rien n'est exploitable ; mais le moindre oubli d'échappement dans un futur gabarit d'e-mail, ou un corps d'e-mail altéré en base, s'exécuterait dans la session de la secrétaire.

**Preuve.** templates/admin-supplier-orders.php:264 : « srcdoc="&lt;?php echo esc_attr($h->email_body); ?>" » ; templates/admin-menu-choix-detail.php:239 : « srcdoc="&lt;?php echo esc_attr($email_preview ? $email_preview['html'] : ''); ?>" ». Aucune occurrence de « sandbox » dans templates/, includes/ ni assets/js/.

**Correction proposée.** Ajouter sandbox="" aux trois iframes (aucun script ni formulaire n'est attendu dans un aperçu d'e-mail).

**Contre-vérification (confirmé).** Constat exact tel que formulé, c'est-à-dire un écart de durcissement et non une faille exploitable : les trois iframes srcdoc existent sans attribut sandbox (templates/admin-menu-choix-detail.php:237-240, templates/admin-supplier-orders.php:105-108 et 262-265) et aucune occurrence de « sandbox » n'existe dans templates/, includes/ ni assets/js/. Je n'ai trouvé aucun chemin d'attaque : le HTML vient uniquement de Psc_Mailer::build_supplier_order() et build_menu_choices() (includes/class-psc-mailer.php:618-670), dont toutes les parties variables sont échappées (Psc_Email_Templates::body_html() et footer_html() font nl2br(esc_html()) en includes/class-psc-email-templates.php:272-296 ; esc_html() ou (int) partout dans templates/email/supplier-order.php et layout.php ; nom de pièce jointe passé par sanitize_file_name() puis esc_html()). Le corps historisé email_body n'est écrit que depuis ce même rendu (includes/class-psc-supplier-orders.php:196-203, includes/class-psc-menu-propositions.php:624) ; l'altérer suppose un accès en écriture à la base, donc une compromission préalable. La correction sandbox="" est adaptée (aucun script, formulaire ni lien dans ces aperçus) ; à vérifier seulement que les tests qui lisent ces iframes (tests/supplier-order.spec.ts:155 et 214, frameLocator) et les contrôles axe des écrans concernés restent verts, axe ne pouvant pas s'injecter dans un cadre sans allow-scripts.

<a id="sin-05"></a>

### SIN-05 — HTML assemblé par concaténation dans deux scripts d'administration

**Gravité** : basse · **Catégorie** : sécurité · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : PRA-13 cite le JS en ligne de templates/admin-settings.php (versionnement, CSP), pas ces puits.

**Emplacements** : `templates/admin-settings.php:623-624`, `templates/admin-settings.php:636-637`, `assets/js/psc-messages-admin.js:17`

**Constat.** Deux puits DOM reçoivent des chaînes non échappées. (1) Le sélecteur de logo et de règlement PDF des réglages écrit l'URL et le nom de fichier de la pièce de la médiathèque dans innerHTML ; ces valeurs sont aujourd'hui assainies par WordPress au téléversement, donc non exploitables. (2) L'aperçu du message aux familles passe le contenu de la zone de texte à jQuery .html() pour en extraire le texte : une balise à gestionnaire d'événement saisie ou collée par la secrétaire elle-même s'y exécuterait (auto-XSS ; le brouillon rechargé depuis la base est déjà filtré par wp_kses). Aucun tiers ne peut alimenter ces puits à ce jour : écart de défense en profondeur.

**Preuve.** templates/admin-settings.php:636-637 : « document.getElementById(previewId).innerHTML = '&lt;a href="' + att.url + '" target="_blank" rel="noopener">' + att.filename + '&lt;/a>'; » ; :623-624 : « '&lt;img src="' + att.url + '" style="max-height:60px;max-width:120px;">' ». assets/js/psc-messages-admin.js:17 : « return $('&lt;div>').html($('#psc_message_body').val() || '').text(); ».

**Correction proposée.** Construire les nœuds par createElement / textContent / setAttribute dans admin-settings.php ; dans psc-messages-admin.js, extraire le texte par new DOMParser().parseFromString(valeur, 'text/html').body.textContent, qui n'exécute rien.

**Contre-vérification (confirmé).** Les deux puits existent et le constat se décrit correctement lui-même comme non exploitable par un tiers. (1) templates/admin-settings.php:622-623 (et non 623-624) et 636-637 concatènent att.url et att.filename dans innerHTML ; ces valeurs viennent de la médiathèque, où le nom est neutralisé au téléversement : vérifié sur la stack de test, sanitize_file_name('x">&lt;img src=x onerror=alert(1)>.pdf') rend « ximg-srcx-onerroralert1.pdf », et la méta _wp_attached_file est protégée, donc un auteur ou éditeur (upload_files) ne peut pas y injecter de balise. (2) assets/js/psc-messages-admin.js:17 passe bien la zone de texte à jQuery .html() : un &lt;img onerror> y serait exécuté même sur un nœud détaché, mais seulement si TinyMCE n'est pas instancié (page ouverte en onglet « Texte » ou éditeur visuel désactivé dans le profil, sinon la ligne 16 s'applique), et uniquement avec du HTML saisi ou collé par l'utilisateur lui-même ; le brouillon rechargé vient de la base, filtré à l'enregistrement par wp_kses avec une liste sans attribut d'événement (includes/class-psc-messages.php:21-27 et :71), et page_edit() ne préremplit rien depuis l'URL (includes/class-psc-messages-admin.php:226-234, capability psc_manage_messages). Les corrections proposées (createElement/textContent, DOMParser inerte) sont correctes ; à noter que le script en ligne de admin-settings.php relève déjà du point PRA-13 « mis de côté » de docs/feuille-de-route.md:26 (déplacement des scripts des gabarits vers assets/js), où cette réécriture trouverait naturellement sa place.
