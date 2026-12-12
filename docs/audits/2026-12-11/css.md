# Audit du 11/12/2026 — Feuilles de style

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Les huit feuilles de assets/css (5 429 lignes) et le thème theme/Archive ont été lus en entier, puis croisés par script avec templates/, includes/, assets/js/ et les conditions d'enqueue ; trois points ont été vérifiés dans Chromium sur une page statique hors dépôt (focus des champs, accolade orpheline, couleur calculée d'un lien). Les défauts à corriger en premier : la feuille du thème (psc-theme.css) annule l'indicateur de focus du champ de connexion et des champs texte de la demande d'inscription ; une accolade orpheline dans admin.css fait ignorer une règle ; trois écrans d'administration (Échanges familles, Conversation, Journal d'audit) utilisent des classes dont la feuille n'est pas chargée. Côté dette, frontend.css est mort à environ 70 % (≈ 470 lignes sur 667) et psc-theme.css à environ 50 %, tandis que la section Planning de portal.css et psc-messages.css écrivent en dur environ 180 couleurs qui existent en jetons. Parties saines : admin-calendar-v2.css, affiche-menu.css et portal-light.css n'ont aucun sélecteur mort, les classes dynamiques (psc-exc-\*, psc-choix-\*, psc-status-\*, psc-conv-status-\*, psc-cal2-day--\*) correspondent toutes à des valeurs réellement émises, et les chargements sont bien conditionnés à la page, hormis les cas signalés. Non couvert : rendu réel sur la stack (aucun test lancé), CSS en ligne des gabarits (PRA-13), styles des e-mails et du PDF, contrastes au-delà des cas que les commentaires du code documentent eux-mêmes.

## Constats retenus (16)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [CSS-01](#css-01) | moyenne | incohérence | S | confirmé | Thème Montgeroult : focus clavier invisible sur le champ de connexion et les champs texte de la demande d'inscription |
| [CSS-04](#css-04) | moyenne | incohérence | M | confirmé | Planning - 2 : un jour verrouillé n'a pas le même rendu au chargement (PHP) et après une action (JS) |
| [CSS-08](#css-08) | moyenne | incohérence | S | confirmé | Abricot et sable employés comme couleur de texte ou de focus sur fond blanc, alors que les commentaires des mêmes feuilles l'interdisent |
| [CSS-02](#css-02) | basse | incohérence | S | confirmé | admin.css : accolade fermante orpheline, la règle .psc-note-texte est ignorée |
| [CSS-03](#css-03) | basse | incohérence | S | confirmé | Échanges familles, Conversation et Journal d'audit : classes utilisées sans que leur feuille s'applique |
| [CSS-05](#css-05) | basse | incohérence | S | confirmé | Légende « Verrouillé (48 h) » écrite en dur alors que le préavis est un réglage |
| [CSS-06](#css-06) | basse | code mort | M | confirmé | frontend.css (≈ 470 lignes sur 667) et psc-theme.css (≈ 65 lignes sur 124) : sélecteurs de l'interface v1 qui n'existent plus dans aucun gabarit |
| [CSS-07](#css-07) | basse | incohérence | S | confirmé | Couleurs de l'ancienne palette restées dans les feuilles : survols moutarde et vert, crème chaude, repli de jeton périmé |
| [CSS-09](#css-09) | basse | incohérence | S | confirmé | Jeton --psc-ink : deux valeurs selon la feuille ; jetons définis et jamais lus |
| [CSS-10](#css-10) | basse | redondance | M | confirmé | Feuilles chargées au-delà du besoin : portal.css entière sur l'écran intervenants, psc-messages.css mixte, enqueue en double |
| [CSS-11](#css-11) | basse | redondance | M | non vérifié | Couleurs écrites en dur là où un jeton existe : ≈ 80 dans portal.css (section Planning), ≈ 107 dans psc-messages.css |
| [CSS-12](#css-12) | basse | code mort | S | non vérifié | Règles mortes hors frontend.css : sidscm.css (≈ 35 lignes), portal.css (≈ 18 lignes) |
| [CSS-13](#css-13) | basse | incohérence | M | non vérifié | Classes posées dans les gabarits sans règle CSS ni crochet JS, dont la navigation et le bandeau de Planning - 1 |
| [CSS-14](#css-14) | basse | redondance | M | non vérifié | Blocs recopiés entre feuilles : masquage accessible sous huit noms, jetons, @font-face, menu invité / portail, infobulle |
| [CSS-15](#css-15) | basse | redondance | S | non vérifié | portal-light.css : une quinzaine de déclarations qui redisent la valeur du thème Encre |
| [CSS-16](#css-16) | basse | incohérence | S | non vérifié | Documents de référence du design et thème : polices et palette périmées, version de feuille jamais incrémentée |

<a id="css-01"></a>

### CSS-01 — Thème Montgeroult : focus clavier invisible sur le champ de connexion et les champs texte de la demande d'inscription

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P2-15 (partiel) : « clavier seul » est couvert en CI, mais aucun test ne contrôle la visibilité du focus de ces champs ; ce défaut n'y figure pas.

**Emplacements** : `theme/Archive/assets/css/psc-theme.css:24`, `theme/Archive/assets/css/psc-theme.css:103`, `assets/css/portal.css:1082`, `assets/css/frontend.css:426`, `templates/guest-login.php:21`, `templates/guest-request.php:52`

**Constat.** portal.css signale le focus des champs par la seule couleur du filet bas et supprime le contour natif. La feuille du thème (chargée après, activée en production comme sur la stack de test) repose le filet bas en encre avec un sélecteur plus spécifique (0,2,1 contre 0,2,0) : au focus, rien ne change plus sur le champ e-mail de connexion ni sur les champs text / email / tel de la demande d'inscription. Les champs date, select et textarea, non visés par le thème avec la même force, gardent leur indicateur. Effet secondaire de la même pile de règles : le padding d'un même champ vaut 6px 2px dans le portail, 7px sans thème et 7px 2px avec thème dans le formulaire invité (portal.css:1076, frontend.css:426-432, psc-theme.css:108).

**Preuve.** portal.css:1082 « .psc-portal-field-underline:focus { outline: none; border-bottom-color: var(--psc-gold); } » ; psc-theme.css:24-27 « .psc-login-form input[type="email"], … { border: none; border-bottom: 1px solid var(--forest); … } » et 103-108 « .psc-request-form input[type="text"], … input[type="email"], … input[type="tel"], … ». Mesure Chromium (page statique, feuilles dans l'ordre d'enqueue) : sans thème, borderBottomColor passe de rgb(36,64,92) à rgb(224,138,95) au focus ; avec thème, il reste rgb(36,64,92) et outlineStyle vaut none pour #login, text et tel, en Encre comme en Clair.

**Correction proposée.** Retirer de psc-theme.css les deux blocs 24-28 et 103-109 (portal.css habille déjà ces champs), ou y ajouter la règle :focus. Mieux : donner aux champs un vrai indicateur (outline ≥ 2 px en :focus-visible) dans portal.css, et ajouter au test clavier un contrôle de style calculé sur login-email-input comme celui de tests/audit.spec.ts:586-590.

**Contre-vérification (confirmé).** Les citations sont exactes : assets/css/portal.css:1082 supprime l'outline et ne change que border-bottom-color (spécificité 0,2,0), tandis que theme/Archive/assets/css/psc-theme.css:24-28 et 103-109 reposent « border-bottom: 1px solid var(--forest) » avec une spécificité 0,2,1 ; le thème est bien enfilé après psc-frontend (theme/Archive/functions.php:52-61) et activé sur les stacks (bin/test-stack.sh:130, .github/workflows/e2e.yml:162). J'ai rejoué la mesure dans Chromium (page statique, feuilles dans l'ordre d'enqueue) : sans thème le filet passe de rgb(36,64,92) à rgb(224,138,95) au focus ; avec thème il reste rgb(36,64,92), outline none, box-shadow none pour le champ e-mail de connexion et les champs text/tel de la demande, en Encre comme en Clair, alors que date, select, textarea et les champs du portail gardent le changement. Aucune règle :focus de portal-light.css, frontend.css ou style.css du thème ne compense, et rien dans docs/feuille-de-route.md n'en fait un choix assumé. Gravité ramenée à moyenne : écart RGAA réel (AGENTS §5) sur la porte d'entrée des familles, mais le curseur de saisie reste visible et rien n'est bloqué ; la correction durable est côté plugin (outline en :focus-visible dans portal.css), car retirer les blocs du thème impose une nouvelle version du thème et laisse un indicateur porté par la seule couleur d'un filet de 1 px.

<a id="css-04"></a>

### CSS-04 — Planning - 2 : un jour verrouillé n'a pas le même rendu au chargement (PHP) et après une action (JS)

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Recoupe** : RES-07.

**Emplacements** : `templates/portal-planning-2.php:301`, `templates/portal-planning-2.php:308`, `assets/js/planning-2.js:199`, `assets/js/planning-2.js:214`, `assets/js/planning-2.js:219`, `assets/css/portal.css:2143`, `assets/css/portal.css:2148`

**Constat.** Le gabarit ne pose jamais la classe psc-exc-locked sur une case : un jour verrouillé garde son état (aplat abricot et coche s'il est réservé) et n'est que désactivé. Le re-rendu JS, lancé après chaque écriture AJAX ou changement de mois, remplace l'état par « locked » : aplat sable, coche retirée, texte lecteur d'écran réduit à « Verrouillé ». La réservation n'est alors plus portée que par la différence aplat / transparent et par aria-pressed. La même journée change donc d'apparence dès le premier clic, et la pastille « Verrouillé » de la légende ne correspond à rien au chargement. Le sélecteur .psc-exc-cell.psc-exc-none.psc-exc-locked ne peut jamais correspondre, les deux écritures ne posant qu'une classe d'état. Constat hors feuilles de style au sens strict, à rapprocher du périmètre planning.

**Preuve.** portal-planning-2.php:301-304 « $state = 'none'; if ($cell['exception_value'] === true) $state = 'add'; elseif (… === false) $state = 'remove'; elseif ($cell['origin'] === 'pattern') $state = 'pattern'; » puis :308 « class="psc-exc-cell psc-exc-&lt;?php echo esc_attr($state); ?>" » ; planning-2.js:198-202 « var state = stateForCell(cell); if (day.locked) state = 'locked'; … btn.className = 'psc-exc-cell psc-exc-' + state; » et :214 « glyph.textContent = (state === 'pattern' || state === 'add') ? '✓' : … » ; portal.css:2148 « .psc-exc-cell.psc-exc-none.psc-exc-locked, ». Aucun applyState() au DOMContentLoaded (planning-2.js:694-712).

**Correction proposée.** Choisir un seul rendu et l'écrire des deux côtés : garder la classe d'état et ajouter psc-exc-locked en modificateur (class="psc-exc-cell psc-exc-pattern psc-exc-locked"), en conservant la coche et le libellé d'état suivi de « (verrouillé) ». Supprimer ensuite le sélecteur impossible.

**Contre-vérification (confirmé).** templates/portal-planning-2.php:301-308 ne calcule que none/add/remove/pattern et ne pose jamais psc-exc-locked sur une case (le jour verrouillé est seulement disabled, ligne 315, avec coche conservée ligne 324), alors que assets/js/planning-2.js:198-202 force state = 'locked', ce qui vide la coche (ligne 214) et remplace le texte lecteur d'écran par locked_title (ligne 219). Ce re-rendu part de applyState() après chaque écriture AJAX (planning-2.js:427, 460, 493, 521, 564, 613) et jamais au DOMContentLoaded (694-712) : le même jour change donc d'aspect au premier clic. Le sélecteur assets/css/portal.css:2148 (.psc-exc-none.psc-exc-locked) est effectivement impossible, les deux écritures ne posant qu'une classe d'état ; seule la pastille de légende (portal-planning-2.php:338, portal.css:2175) utilise la classe au chargement. Deux précisions : le texte lecteur d'écran devient « Verrouillé (délai de modification dépassé) » (includes/class-psc-frontend.php:220), pas « Verrouillé » seul, et après re-rendu la réservation d'un jour verrouillé n'est plus portée que par l'aplat et aria-pressed, ce qui contrevient à AGENTS §5 (information par le texte en plus de la couleur). La correction proposée (classe d'état + modificateur locked des deux côtés, coche conservée) est adaptée.

<a id="css-08"></a>

### CSS-08 — Abricot et sable employés comme couleur de texte ou de focus sur fond blanc, alors que les commentaires des mêmes feuilles l'interdisent

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/css/portal.css:1385`, `assets/css/portal.css:930`, `assets/css/portal.css:2002`, `assets/css/portal.css:1849`, `assets/css/sidscm.css:72`, `assets/css/sidscm.css:53`, `templates/guest-menu.php:9`

**Constat.** portal.css pose la règle : l'abricot en texte ne tient qu'environ 2,5:1, il faut --psc-gold-ink. Elle est appliquée au lien « Revenir à cette semaine » du portail mais pas à son jumeau du menu public, sur le même fond blanc. Elle ne l'est pas non plus au message de retour « Rythme appliqué à toute la fratrie » (11,5 px, abricot sur panneau blanc). Le compteur « 0 j » de la frise est en sable #DCD3C9 sur blanc (≈ 1,5:1), non corrigé en thème Clair. Dans sidscm.css, le commentaire du jeton --psc-sidscm-focus explique que l'or ne fait que 2,6:1 sur blanc, mais la règle générale de focus (boutons de jour, de service, « Autorisés », champ du code) utilise toujours l'or ; seuls les composants du pointage ont le focus corrigé.

**Preuve.** portal.css:105-110 « Or assombri pour l'or utilisé COMME TEXTE : #E08A5F sur crème ne tient que ~2,5:1 » ; :929-930 « /\* Sur le fond blanc de la barre : --psc-gold n'y atteint pas 4,5:1. \*/ color: var(--psc-gold-ink); » contre :1385 « .psc-guest-menu-today-link { … color: var(--psc-gold); » (couleur calculée dans Chromium, thème chargé : rgb(224, 138, 95), 11 px) ; :2002 « color: #E08A5F; » ; :1849 « .psc-frieze-btn.is-zero .psc-frieze-count { color: #DCD3C9; } » ; sidscm.css:53 « il ne fait qu'environ 2,6:1 sur blanc (sous le minimum RGAA) » contre :72-75 « .psc-sidscm input:focus, .psc-sidscm button:focus { outline: 2px solid var(--psc-gold); ».

**Correction proposée.** Passer .psc-guest-menu-today-link et .psc-apply-siblings-feedback à var(--psc-gold-ink), le compteur à zéro à var(--psc-stone) (la graisse peut porter la différence), et la règle générale de focus de sidscm.css à var(--psc-sidscm-focus).

**Contre-vérification (confirmé).** Confirmé à la lecture et au calcul : assets/css/portal.css:1385 met --psc-gold (2,63:1 sur le fond blanc de .psc-guest-menu-nav, portal.css:1324) alors que le jumeau portal.css:929-930 utilise --psc-gold-ink ; aucune surcharge ailleurs (le « a » du thème, theme/Archive/style.css:42, est moins spécifique ; rien dans portal-light.css). portal.css:2002 pose #E08A5F en 11,5 px sur le panneau blanc (portal.css:1903) pour un message role="status" (templates/portal-planning-2.php:227), et portal.css:1849 donne 1,48:1 au compteur à zéro, que portal-light.css:428 ne corrige que pour le mois courant. Précisions : .is-zero n'est posé que par assets/js/planning-2.js:124 (jamais au rendu serveur, templates/portal-planning-2.php:140), et en Encre un mois courant à zéro tombe à 1,78:1 (#DCD3C9 sur abricot). Pour assets/css/sidscm.css:72-75, le constat est exact (or 2,63:1 sur blanc, seuls les composants de :688-693 sont corrigés), mais la correction proposée est incomplète : --psc-sidscm-focus (#9A5B2E) ne fait que 1,99:1 sur le bandeau encre (sidscm.css:211) où vivent Jour / Semaine / Verrouiller (templates/sidscm.php:48-50), contre 4,06:1 pour l'or actuel ; il faut garder l'or (ou une teinte claire) pour les boutons du bandeau et ne basculer que les éléments sur fond clair. Les autres corrections (gold-ink, --psc-stone à 6,28:1) sont bonnes.

<a id="css-02"></a>

### CSS-02 — admin.css : accolade fermante orpheline, la règle .psc-note-texte est ignorée

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/css/admin.css:241`, `assets/css/admin.css:244`, `templates/admin-menu-note-detail.php:38`

**Constat.** Le bloc @media (max-width: 960px) ouvert ligne 229 est fermé ligne 240 ; la ligne 241 porte une seconde accolade. Le navigateur l'absorbe dans le prélude de la règle suivante, dont le sélecteur devient invalide : l'encart du texte de la note du fournisseur (Menus › Notes du fournisseur) n'a ni fond, ni filet, ni marge. Les règles suivantes (.psc-note-texte p, etc.) s'appliquent normalement. Aucune autre feuille n'a d'accolade déséquilibrée.

**Preuve.** admin.css:239-241 « .psc-choix-table td[data-label]::before { … } / } / } » puis 244 « .psc-note-texte { margin: 0 0 16px; padding: 10px 16px; background: #f6f7f7; border-left: 3px solid #8c8f94; } ». git blame : ligne 240 = 27a8fe6, ligne 241 = aa23ff02. Mesure Chromium avec admin.css seule : .psc-note-texte → paddingLeft 0px, backgroundColor transparent, borderLeftWidth 0px, alors que .psc-note-texte p reçoit bien margin-top 4px.

**Correction proposée.** Supprimer la ligne 241. Ajouter à lint.yml un contrôle d'équilibre des accolades ou stylelint sur assets/css.

**Contre-vérification (confirmé).** assets/css/admin.css:229 ouvre le @media, la ligne 240 le ferme et la ligne 241 porte bien une accolade en trop (git blame : 240 = 27a8fe6e, 241 = aa23ff02, introduite par la refonte de la grille de choix). Mesure Chromium avec admin.css seule : .psc-note-texte (templates/admin-menu-note-detail.php:38) a padding-left 0, fond transparent, bordure 0, alors que .psc-note-texte p reçoit margin-top 4px et que .psc-note-menus (plus bas) est bien en grid — seule la règle de la ligne 244 est perdue. .github/workflows/lint.yml ne contrôle que la syntaxe PHP, donc rien ne l'aurait détecté. Gravité ramenée à basse : un seul encart d'un écran d'administration perd son habillage, sans effet fonctionnel ; la correction proposée (supprimer la ligne 241, ajouter un contrôle CSS en CI) est correcte.

<a id="css-03"></a>

### CSS-03 — Échanges familles, Conversation et Journal d'audit : classes utilisées sans que leur feuille s'applique

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-messages-admin.php:36`, `templates/admin-conversations-list.php:2`, `templates/admin-conversations-list.php:16`, `templates/admin-conversations-list.php:48`, `templates/admin-conversations-list.php:78`, `templates/admin-conversation.php:2`, `templates/admin-conversation.php:9`, `templates/admin-audit.php:37`, `templates/admin-audit.php:63`, `assets/css/admin.css:1`, `assets/css/psc-messages.css:3`

**Constat.** Ces trois écrans s'enveloppent dans « wrap psc-messages-admin » et non « wrap psc-admin ». Or .psc-box n'est stylée que sous .psc-admin (admin.css:1) : leurs huit encarts n'ont ni fond, ni bordure, ni padding. De plus psc-messages.css n'est chargée que si le hook contient « psc_message », ce qui exclut psc_conversations, psc_conversation et psc_audit : le formulaire .psc-message-filters n'est pas en flex et la mention « Non lu » (.psc-message-danger) n'est pas en rouge. Aucune autre classe n'enfile psc-messages.css dans l'administration.

**Preuve.** class-psc-messages-admin.php:36-37 « if (strpos($hook, 'psc_message') === false) return; wp_enqueue_style('psc-messages', …) » ; admin-conversations-list.php:2 « &lt;div class="wrap psc-messages-admin"> », :48 « &lt;form method="get" class="psc-message-filters"> », :78 « &lt;small class="psc-message-danger"> » ; admin.css:1 « .psc-admin .psc-box { » ; admin-audit.php:63, 73, 87, 120 et admin-conversation.php:9, 30, 58 « class="psc-box" ».

**Correction proposée.** Passer les trois enveloppes en « wrap psc-admin psc-messages-admin » et élargir la condition de Psc_Messages_Admin::assets() aux écrans psc_conversation(s) ; ou déplacer .psc-message-filters et .psc-message-danger dans admin.css.

**Contre-vérification (confirmé).** Les trois gabarits s'enveloppent bien dans « wrap psc-messages-admin » (templates/admin-conversations-list.php:2, admin-conversation.php:2, admin-audit.php:37) et .psc-box n'est définie que sous .psc-admin (assets/css/admin.css:1 et 161) ; mesure Chromium : .psc-box hors .psc-admin → padding 0, fond transparent, bordure 0. psc-messages.css n'est enfilée côté admin que par Psc_Messages_Admin::assets() sous condition strpos($hook, 'psc_message') (includes/class-psc-messages-admin.php:36-37), ce qui exclut les pages psc_conversations, psc_conversation et psc_audit (includes/class-psc-admin.php:185, 235 ; class-psc-conversations-admin.php:27) ; Psc_Conversations_Admin et Psc_Admin_Audit n'enfilent aucune feuille, aucun admin_body_class ni style en ligne ne compense. Gravité ramenée à basse : défaut purement cosmétique (encarts sans fond, filtres non alignés, « Non lu » non coloré mais toujours écrit). Réserve sur la correction : élargir telle quelle la condition de Psc_Messages_Admin::assets() chargerait aussi psc-messages-admin.js et wp_enqueue_media() sur ces écrans ; il faut séparer l'enqueue de la feuille, ou déplacer les deux classes dans admin.css.

<a id="css-05"></a>

### CSS-05 — Légende « Verrouillé (48 h) » écrite en dur alors que le préavis est un réglage

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Recoupe** : RES-04.

**Emplacements** : `templates/portal-planning-2.php:338`, `includes/class-psc-admin-config.php:154`, `includes/class-psc-school-year.php:325`, `includes/class-psc-mailer.php:353`

**Constat.** Le préavis de modification se règle de 0 à 720 heures, globalement et par année scolaire. Les e-mails affichent la valeur réelle, la légende du planning annonce toujours 48 h. Elle contredit le comportement dès que la mairie choisit une autre durée.

**Preuve.** portal-planning-2.php:338 « esc_html_e('Verrouillé (48 h)', 'periscolaire-registration') » ; class-psc-admin-config.php:154-155 « $hours = psc_post_int('lock_hours', 48); update_option('psc_lock_hours', max(0, min(720, $hours))); » ; class-psc-mailer.php:353-357 « if (psc_lock_hours() > 0) { … jusqu'à %d heure avant chaque jour concerné … psc_lock_hours() ».

**Correction proposée.** Construire le libellé avec psc_lock_hours() (sprintf et _n), ou écrire « Verrouillé » sans durée.

**Contre-vérification (confirmé).** templates/portal-planning-2.php:338 écrit bien « Verrouillé (48 h) » en dur alors que le délai vient de psc_lock_hours() (includes/helpers/lock.php:44-62 : valeur de l'année active, sinon option, bornée 0-720), réglable dans includes/class-psc-admin-config.php:154-155 et par année (includes/class-psc-school-year.php:325), et que l'e-mail affiche la valeur réelle (includes/class-psc-mailer.php:353-357). Aucune décision de docs/feuille-de-route.md §6 ne fige 48 h. Cas non relevé par le constat : avec un délai à 0, psc_is_locked() renvoie toujours false (lock.php:89) et la légende annonce un verrou qui n'existe pas. Gravité ramenée à basse : le libellé n'est faux que si la mairie quitte la valeur par défaut, et l'échéance exacte reste donnée case par case par psc_lock_message() (portal-planning-2.php:314). La correction est bonne mais incomplète : le même « 48 h » en dur figure dans les aides d'administration templates/admin-annees.php:92 et templates/admin-inscriptions.php:13.

<a id="css-06"></a>

### CSS-06 — frontend.css (≈ 470 lignes sur 667) et psc-theme.css (≈ 65 lignes sur 124) : sélecteurs de l'interface v1 qui n'existent plus dans aucun gabarit

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : code mort · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : FA-04 / STEP-07 (ouvert, en hausse) : « inventaire des sélecteurs » à faire. Nouveau : l'inventaire chiffré, qui montre que 70 % de frontend.css se supprime sans découpage par composant.

**Emplacements** : `assets/css/frontend.css:1`, `assets/css/frontend.css:173`, `assets/css/frontend.css:231`, `assets/css/frontend.css:308`, `assets/css/frontend.css:398`, `assets/css/frontend.css:434`, `assets/css/frontend.css:490`, `assets/css/frontend.css:565`, `assets/css/frontend.css:600`, `theme/Archive/assets/css/psc-theme.css:12`, `theme/Archive/assets/css/psc-theme.css:76`, `theme/Archive/assets/css/psc-theme.css:118`, `templates/admin-inscriptions.php:75`, `templates/admin-requests.php:111`, `includes/class-psc-frontend.php:127`

**Constat.** 107 des 139 règles de frontend.css visent des classes absentes de templates/, includes/, assets/js/ et tests/, ou présentes seulement comme identifiant : .psc-wrap, .psc-period, .psc-help, .psc-glossary, .psc-child-name, .psc-month\*, .psc-btn, .psc-btn-sm, .psc-account, .psc-link-btn, .psc-card\*, .psc-lead, .psc-steps, .psc-menu-widget / -nav / -table / -empty, .psc-login-card, .psc-month-block et chevrons, .psc-confirm-block, .psc-request-block, .psc-child-row, .psc-rgpd, .psc-reglement-box, .psc-payment-choice, .psc-sepa-creditor, .psc-children-mgmt / -table, .psc-invoices-mgmt / -table, .psc-toggle\*, .psc-add-child-block, ainsi que .psc-add-child et .psc-sepa-block (identifiants seulement). La feuille est pourtant chargée sur chaque page du portail. psc-theme.css restyle ces mêmes sélecteurs : 54 de ses 71 règles sont mortes. Cas particulier : .psc-calendar, .psc-cell, .psc-classe et .psc-diet-options ne servent plus que dans deux gabarits d'administration, où frontend.css n'est pas chargée et où admin.css ne les définit pas ; ces classes y sont donc sans effet.

**Preuve.** Script d'inventaire (sélecteurs de chaque feuille recherchés en mot entier dans les .php et .js de templates/, includes/, assets/js/, theme/Archive et la racine, contextes id / for / getElementById exclus) : frontend.css → 107 règles mortes sur 139, 468 lignes ; psc-theme.css → 54 sur 71, 65 lignes. Contre-vérification : « git grep psc-wrap / psc-month-block / psc-card / psc-toggle / psc-children-table … -- . ':!assets/css' ':!theme/Archive/assets/css' ':!\*.md' » ne renvoie rien. Aucune classe de ces familles n'est construite dynamiquement (les seules concaténations portent sur psc-exc-, psc-choix-jour-, psc-choix-cat-, psc-status-, psc-conv-status-, psc-cal2-day--, psc-sidscm-at-chip--). admin-inscriptions.php:75 « &lt;table class="psc-calendar widefat"> », admin-requests.php:111 « &lt;td class="psc-diet-options"> ».

**Correction proposée.** Réduire frontend.css aux règles vivantes (≈ 200 lignes : .psc-daylabel, .psc-error, .psc-notice\*, .psc-toast\* et keyframes, .screen-reader-text, .psc-login-form, .psc-badge\*, .psc-row-locked, .psc-lock, .psc-confirm-feedback, .psc-ok-text, .psc-err-text, .psc-request-form, .psc-req, .psc-hp, bloc reduced-motion) et supprimer de psc-theme.css les règles correspondantes. Pour les quatre classes de l'administration, les définir dans admin.css ou les retirer des gabarits. Captures avant / après du portail et de la page invité.

**Contre-vérification (confirmé).** Inventaire refait indépendamment (classes de chaque règle cherchées en mot entier dans tous les fichiers suivis hors CSS, .md, docs, traductions ; contextes id/for/getElementById exclus) : frontend.css → 93 règles sur 139 dont tous les sélecteurs sont morts, 107 en comptant les règles .psc-calendar, .psc-cell, .psc-classe, .psc-diet-options et .psc-invoices-table .psc-active qui ne servent que dans l'administration ; psc-theme.css → 50 sur 71, 54 avec le même ajout : les chiffres avancés sont retrouvés. Ces quatre classes n'apparaissent que dans templates/admin-inscriptions.php:69, 75, 94 et templates/admin-requests.php:111, où frontend.css n'est pas chargée (includes/class-psc-frontend.php:121-127, réservé au shortcode) et où admin.css ne les définit pas, sans style en ligne compensatoire ; aucune concaténation ne produit les familles mortes (seul 'psc-menu-' . $key sert d'identifiant, templates/admin-menus.php:86). Ce n'est toutefois pas un point entièrement nouveau : docs/feuille-de-route.md:44 (FA-04 / STEP-07, ouvert) prévoit déjà « inventaire des sélecteurs puis découpage » de portal.css et frontend.css ; le constat en livre l'inventaire et y ajoute la feuille du thème, il doit être rattaché à FA-04 plutôt que compté à part. Gravité ramenée à basse (poids et lisibilité, aucun effet fonctionnel) ; la liste des règles à garder doit être vérifiée par captures, car .psc-cell.psc-ok (frontend.css:72, 648) est morte dans le portail — l'animation vivante est portal.css:863 — et les règles .psc-request-form de frontend.css:426-432 pèsent sur le padding des champs invités.

<a id="css-07"></a>

### CSS-07 — Couleurs de l'ancienne palette restées dans les feuilles : survols moutarde et vert, crème chaude, repli de jeton périmé

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/css/portal.css:386`, `assets/css/portal.css:1164`, `assets/css/portal.css:217`, `assets/css/portal.css:1457`, `assets/css/portal.css:1888`, `assets/css/portal.css:2262`, `assets/css/frontend.css:665`, `assets/css/sidscm.css:223`, `assets/css/sidscm.css:237`, `assets/css/sidscm.css:243`, `theme/Archive/assets/css/psc-theme.css:44`, `theme/Archive/assets/css/psc-theme.css:49`

**Constat.** La charte en vigueur est bleu encre / abricot avec une crème froide (--psc-cream #F2F3F5, --psc-paper #EAEFF4). Il reste : le survol du bouton principal .psc-portal-btn-gold (17 usages) qui vire au jaune moutarde #d19a1f ; le survol de .psc-portal-btn-sm en vert sombre #23392f sur un bouton bleu encre ; douze teintes dérivées de l'ancienne crème #FAF6F1 (rgba(250, 246, 241, …)) dans portal.css et sidscm.css ; le fond #F0EDE8 des champs en lecture seule ; le repli #F5E7DC (ancien « blush ») du jeton --psc-paper dans frontend.css.

**Preuve.** portal.css:386 « .psc-portal-btn-gold:hover { background: #d19a1f; } » ; :1164 « .psc-portal-btn-sm:hover { background: #23392f; } » ; :217, 221, 235, 256, 262, 276, 1451, 1888 « rgba(250, 246, 241, …) » et :1457 « color: #FAF6F1; » ; :2262 « background-color: #F0EDE8; » ; frontend.css:665 « background: var(--psc-paper, #F5E7DC); » ; sidscm.css:223, 237, 243 ; psc-theme.css:44 « .psc-btn:hover { background: #d59a1f; } », :49 « .psc-btn-sm:hover { background: #1f342b; } ». portal-light.css ne corrige que le survol de .psc-portal-btn-sm (538-542).

**Correction proposée.** Remplacer les deux survols par une teinte de la charte (abricot assombri pour le bouton principal, --psc-moss pour le petit bouton), dériver les voiles clairs de --psc-cream (rgba(242, 243, 245, …)), aligner le fond lecture seule sur --psc-paper et corriger le repli du jeton.

**Contre-vérification (confirmé).** Toutes les citations existent : assets/css/portal.css:386 (survol #d19a1f, classe émise 17 fois dans templates/includes/js), :1164 (#23392f), :217/221/235/256/262/276/1451/1888 + :1457 (dérivés de #FAF6F1), :2262 (#F0EDE8), assets/css/frontend.css:665, assets/css/sidscm.css:223/237/243, et portal-light.css:538-542 ne corrige bien que .psc-portal-btn-sm. Ces valeurs datent d'avant le commit fd6e185 (« Applique la nouvelle palette ») et ni DESIGN.md ni docs/feuille-de-route.md n'en font un choix assumé ou un point déjà ouvert. Trois nuances réduisent la portée : les règles theme/Archive/assets/css/psc-theme.css:44 et :49 visent .psc-btn / .psc-btn-sm, que plus aucun gabarit ni script n'émet (règles mortes, sans effet visible) ; le repli #F5E7DC de frontend.css:665 n'est jamais atteint, .is-autofilled n'étant posé que par assets/js/guest.js:447-450 sous .psc-guest où --psc-paper est défini (portal.css:101-113) ; l'écart entre rgba(250,246,241,…) et rgba(242,243,245,…) sur fond encre est quasi imperceptible. Aucun contraste n'est en défaut (encre sur #d19a1f = 6,9:1, blanc sur #23392f = 12,4:1) : seul le survol moutarde du bouton principal est réellement visible, d'où une gravité basse. La correction proposée est correcte.

<a id="css-09"></a>

### CSS-09 — Jeton --psc-ink : deux valeurs selon la feuille ; jetons définis et jamais lus

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `assets/css/psc-messages.css:1`, `assets/css/portal.css:111`, `assets/css/sidscm.css:44`, `assets/css/portal-light.css:562`, `assets/css/affiche-menu.css:71`

**Constat.** --psc-ink vaut #1A1A1A (noir de texte) dans portal.css et sidscm.css, mais psc-messages.css le redéfinit à #24405C (le bleu que les autres feuilles nomment --psc-forest) sur .psc-family-messages, qui vit à l'intérieur de .psc-portal. Tout composant du portail placé dans la messagerie verrait son texte et ses boutons « encre » passer au bleu ; portal-light.css contourne déjà ce piège par un commentaire dédié. Dans la même déclaration, --psc-black et --psc-soft ne sont lus nulle part, --psc-cream n'est lu par aucune règle de psc-messages.css, et --psc-apricot, --psc-blush, --psc-danger ne servent qu'une fois chacun, dans des règles d'administration. Dans affiche-menu.css, --ink est défini et jamais lu (#1A1A1A est écrit en dur lignes 46 et 455).

**Preuve.** psc-messages.css:1 « .psc-messages-admin,.psc-family-messages{--psc-ink:#24405C;--psc-soft:#4E6C8D;--psc-apricot:#E08A5F;--psc-cream:#F2F3F5;--psc-blush:#EAEFF4;--psc-danger:#9E4A4A;--psc-black:#1A1A1A} » ; portal.css:111 « --psc-ink: #1A1A1A; » ; portal-light.css:562 « .psc-family-messages redéfinit --psc-ink à #24405C (encre bleue) ». Comptage par script des var() : --psc-black 0, --psc-soft 0, --psc-cream 0 dans psc-messages.css, --ink 0 dans affiche-menu.css ; aucun var(--psc-black|soft) dans templates/, includes/ ni assets/js/.

**Correction proposée.** Supprimer la déclaration de jetons de psc-messages.css pour .psc-family-messages (la garder, renommée, pour .psc-messages-admin si besoin) et y lire les jetons du portail avec repli littéral pour la vue autonome ; retirer --psc-black, --psc-soft et --ink.

**Contre-vérification (confirmé).** La déclaration assets/css/psc-messages.css:1 existe telle que citée, face à --psc-ink: #1A1A1A dans portal.css:111 et sidscm.css:44, et portal-light.css:562-565 documente bien le piège. Le comptage se vérifie : dans psc-messages.css, var(--psc-ink) est lu 4 fois, --psc-apricot, --psc-blush et --psc-danger une fois chacun, tous aux lignes 3, 4 et 6 dans des règles utilisées uniquement par les gabarits templates/admin-messages-\*.php et admin-conversations-list.php ; --psc-black, --psc-soft et --psc-cream ne sont lus nulle part ; --ink d'assets/css/affiche-menu.css:71 n'est lu ni dans la feuille ni dans templates/affiche-menu.php. Le défaut reste toutefois latent : aucun composant placé aujourd'hui sous .psc-family-messages (templates/frontend-messages.php, frontend-conversations.php) ne lit var(--psc-ink) via portal.css, portal-light.css ou frontend.css, la couleur héritée de .psc-portal est déjà résolue en #1A1A1A, et --psc-cream y est redéfini à la même valeur que dans le portail. Aucun effet visible actuel, donc gravité basse (piège de maintenance et jetons morts). La correction est juste ; on peut aller plus loin en retirant purement .psc-family-messages du sélecteur, puisque la partie famille ne lit aucun de ces jetons.

<a id="css-10"></a>

### CSS-10 — Feuilles chargées au-delà du besoin : portal.css entière sur l'écran intervenants, psc-messages.css mixte, enqueue en double

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : FA-04 / STEP-07 ne couvre que le découpage de portal.css et frontend.css ; les conditions de chargement n'y figurent pas.

**Emplacements** : `includes/class-psc-sidscm.php:135`, `assets/css/portal.css:22`, `includes/class-psc-frontend.php:246`, `includes/class-psc-messages-frontend.php:19`, `includes/class-psc-admin-calendar-v2.php:41`, `includes/class-psc-admin.php:411`, `assets/css/sidscm.css:40`, `assets/css/sidscm.css:733`

**Constat.** L'écran intervenants charge les 2 270 lignes (70 Ko) de portal.css pour deux @font-face de 16 lignes : ni le gabarit ni sidscm.js n'utilisent une seule classe psc-portal-\*, psc-guest-\* ou psc-wizard-\*. Faute de charger aussi frontend.css, sidscm.css recopie les douze jetons et .screen-reader-text. Le handle psc-portal est enregistré avec deux listes de dépendances différentes. psc-messages.css mêle règles d'administration (lignes 1-7) et règles du portail (8-118) : chaque contexte charge celles de l'autre. Psc_Admin_Calendar_V2::assets() ré-enfile psc-admin, déjà enfilée par Psc_Admin::assets() pour tout hook contenant « psc_ ». Enfin frontend.css, morte à 70 %, part sur chaque page du portail (constat dédié).

**Preuve.** class-psc-sidscm.php:132-135 « // Dépend de psc-portal uniquement pour réutiliser sa @font-face … wp_enqueue_style('psc-portal', PSC_URL . 'assets/css/portal.css', array(), PSC_VERSION); » contre class-psc-frontend.php:246 « wp_enqueue_style('psc-portal', …, array('psc-frontend'), PSC_VERSION); » ; grep de psc-portal / psc-guest / psc-wizard / psc-notice dans templates/sidscm.php et assets/js/sidscm.js : aucune occurrence ; class-psc-admin-calendar-v2.php:41 et class-psc-admin.php:411 portent la même ligne « wp_enqueue_style('psc-admin', PSC_URL . 'assets/css/admin.css', array(), PSC_VERSION); ».

**Correction proposée.** Extraire les @font-face et le bloc de jetons dans une petite feuille commune (psc-base.css) dont dépendent psc-portal, psc-sidscm et psc-messages ; retirer portal.css de l'écran intervenants et l'enqueue en double du calendrier ; scinder psc-messages.css en deux fichiers lors d'une prochaine évolution.

**Contre-vérification (confirmé).** Les faits sont exacts : includes/class-psc-sidscm.php:132-136 charge portal.css (70 307 octets) pour ses seules @font-face (portal.css:22-37), et le recoupement des 248 classes de portal.css avec templates/sidscm.php et assets/js/sidscm.js ne trouve que les génériques is-active / is-zero, sans aucune règle applicable ; le handle psc-portal est déclaré avec array() là et array('psc-frontend') dans includes/class-psc-frontend.php:246 ; class-psc-admin-calendar-v2.php:41 répète l'enqueue de class-psc-admin.php:411 ; psc-messages.css est chargée par les deux contextes (class-psc-messages-frontend.php:19, class-psc-messages-admin.php:37), seule .psc-cat étant réellement partagée. Une explication est en revanche fausse : sidscm.css:40-54 ne recopie pas les jetons « faute de charger frontend.css » (frontend.css ne déclare aucun jeton --psc-\*) mais parce que ceux de portal.css sont limités à .psc-portal, .psc-guest (portal.css:101) ; seule la copie de .screen-reader-text (sidscm.css:733 contre frontend.css:163) tient à frontend.css. L'impact réel est faible : choix documenté en commentaire dans le code, feuille mise en cache, installation unique, les deux déclarations du handle ne se rencontrent jamais sur une même page (shortcodes distincts) et le second wp_enqueue_style du calendrier est idempotent ; d'où une gravité basse. À noter que le thème du site déclare déjà les mêmes @font-face (theme/Archive/assets/css/fonts.css:6-21). La feuille commune proposée est raisonnable, mais y déplacer les jetons suppose d'élargir leur portée à .psc-sidscm et ajoute une requête sur chaque page du portail ; l'affirmation « frontend.css morte à 70 % » relève d'un autre constat et n'a pas été vérifiée ici.

<a id="css-11"></a>

### CSS-11 — Couleurs écrites en dur là où un jeton existe : ≈ 80 dans portal.css (section Planning), ≈ 107 dans psc-messages.css

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Déjà à la feuille de route** : FA-04 / STEP-07 (découpage du CSS du portail) : le défaut de jetons n'y est pas décrit.

**Emplacements** : `assets/css/portal.css:1769`, `assets/css/portal.css:1789`, `assets/css/portal.css:1836`, `assets/css/portal.css:2040`, `assets/css/portal.css:2246`, `assets/css/portal.css:378`, `assets/css/psc-messages.css:8`, `assets/css/psc-messages.css:15`, `assets/css/sidscm.css:196`, `assets/css/sidscm.css:332`, `assets/css/sidscm.css:343`

**Constat.** portal.css définit onze jetons (lignes 102-120) et les utilise partout sauf dans la section Planning (1769-2251, ≈ 480 lignes), qui réécrit #24405C, #E08A5F, #4E6C8D, #1A1A1A, #F2F3F5, #EAEFF4 et les trois rgba de filet : 74 des 81 littéraux de la feuille s'y trouvent. S'y ajoutent #9A5B2E aux lignes 378 et 457 malgré --psc-gold-ink, puis #DCD3C9 (8 fois) et #9E4A4A (4 fois), que sidscm.css nomme --psc-line-light et --psc-error mais que portal.css n'a pas en jeton. psc-messages.css compte 107 littéraux égaux à une valeur de jeton (#24405C 39 fois). Conséquence visible dans portal-light.css, qui doit surcharger ces règles une à une (lignes 409-493). sidscm.css est propre, à trois littéraux près.

**Preuve.** Comptage par script des valeurs de déclaration égales à un jeton, hors définitions : portal.css 81 (forest 15, gold 18, ink 10, moss 9, filets 11, sable 8, erreur 4…), psc-messages.css 107, sidscm.css 3. Exemples : portal.css:1789 « color: #24405C; », :1836 « background: #E08A5F; », :2040 « background: #EAEFF4; », :378 « border-bottom: 3px solid #9A5B2E; » ; sidscm.css:332 « color: #9E4A4A; » alors que :49 définit « --psc-error: #9E4A4A; ».

**Correction proposée.** Remplacer mécaniquement les littéraux de la section Planning par var(--psc-…), ajouter --psc-error et --psc-line-light aux jetons de portal.css, puis supprimer de portal-light.css les surcharges devenues inutiles. Pour psc-messages.css, lire les jetons avec repli littéral (la vue autonome du message vit hors de .psc-portal).

<a id="css-12"></a>

### CSS-12 — Règles mortes hors frontend.css : sidscm.css (≈ 35 lignes), portal.css (≈ 18 lignes)

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/css/sidscm.css:307`, `assets/css/sidscm.css:309`, `assets/css/sidscm.css:316`, `assets/css/sidscm.css:351`, `assets/css/sidscm.css:361`, `assets/css/sidscm.css:722`, `assets/css/portal.css:97`, `assets/css/portal.css:1016`, `assets/css/portal.css:1017`, `assets/css/portal.css:1228`, `assets/css/portal.css:1630`

**Constat.** sidscm.css garde l'ancienne liste à cases à cocher, remplacée par le pointage à trois états (.psc-sidscm-at-\*) : .psc-sidscm-panel-count, .psc-sidscm-row, -row-label, -row-check, -row-name, -row-classe, -row-arrival, -row-departure et leurs -input ne sont plus émis par templates/sidscm.php ni par sidscm.js. Seul le kit React .design-sync/kit, hors paquet, les référence encore. portal.css : .psc-portal-pill--pending et --muted (seul .psc-portal-pill nu est utilisé), .psc-wizard-pickup-row, les deux règles .psc-month-block / .psc-month-summary du bloc responsive, et « main.site-main > .psc-portal », qui ne correspond à aucun gabarit du thème (le portail est toujours rendu dans .entry-content).

**Preuve.** « git grep psc-sidscm-row-check / psc-sidscm-row-arrival / psc-sidscm-panel-count -- templates includes assets/js tests » : aucune occurrence (seule .design-sync/kit/src/components/intervenants/Sidscm.tsx:108-114 en porte). sidscm.js n'émet que psc-sidscm-row-diet, -row-allergy et -row-brings-meal (lignes 546, 552, 738), qui restent vivantes. « git grep psc-portal-pill -- templates » ne renvoie que portal-factures.php:19 et portal-habilitations.php:30, sans modificateur. theme/Archive/page-espace-familles.php et page.php : « &lt;div class="entry-content">&lt;?php the_content(); ?>&lt;/div> ».

**Correction proposée.** Supprimer ces règles et aligner le kit .design-sync sur le pointage à trois états à la prochaine synchronisation.

<a id="css-13"></a>

### CSS-13 — Classes posées dans les gabarits sans règle CSS ni crochet JS, dont la navigation et le bandeau de Planning - 1

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : non faite

**Déjà à la feuille de route** : PRA-13 (mis de côté) couvre les styles en ligne des gabarits ; CM-02 pose la question du maintien de Planning - 1. Les classes sans règle n'y figurent pas.

**Emplacements** : `templates/portal-planning-1.php:59`, `templates/portal-planning-1.php:63`, `templates/portal-planning-1.php:73`, `templates/portal-planning-2.php:181`, `templates/portal-dashboard.php:20`, `templates/portal-enfants.php:225`, `templates/portal-profil.php:55`, `templates/frontend-portal.php:71`, `templates/admin-conversation.php:41`, `templates/admin-factures.php:2`

**Constat.** Vingt-cinq classes psc-\* n'existent dans aucune feuille, aucun &lt;style> en ligne, aucun sélecteur JS ni test. Les plus visibles : sur Planning - 1 (écran en service), .psc-planning-nav, .psc-planning-nav-btn (y compris son état .is-disabled) et .psc-planning-nav-label, ainsi que le bandeau .psc-sibling-banner, -label et -value, n'ont aucun style, alors que Planning - 2 a ses équivalents (.psc-month-nav, .psc-month-nav-btn, .psc-exc-bar). Autres cas : .psc-panel-step--gold, .psc-portal-card-value--empty et .psc-portal-field-help (compensées par un style en ligne), .psc-exc-month, .psc-onboarding-overlay, .psc-portal-text, .psc-portal-profile-form, .psc-assurance-gate, .psc-wizard-allergy-cell, .psc-child-allergy-help, .psc-file-input-label, .psc-menu-types, .psc-choix-cat (sans suffixe), .psc-conversation-attachment, .psc-factures-toolbar, .psc-print-controls, .psc-cal2-view-switch, .psc-menu-affiche-edition, .psc-privacy-preview, .psc-tpl-footer, .psc-reglement-pdf.

**Preuve.** Script inverse : classes des attributs class de templates/, includes/ et assets/js/ absentes de toutes les feuilles et des &lt;style> en ligne, puis recherche d'un sélecteur « .classe » ou d'un classList dans le JS et les tests. portal-planning-1.php:59-69 « &lt;div class="psc-planning-nav" …> … &lt;span class="psc-planning-nav-btn is-disabled" aria-hidden="true">←&lt;/span> » ; grep de psc-planning-nav et de psc-sibling-banner dans assets/css : aucune occurrence (frontend.js:53 ne lit que l'identifiant #psc-sibling-banner) ; portal-dashboard.php:20 « class="psc-portal-card-value psc-portal-card-value--empty" style="font-size:17px;color:#665F58;" ».

**Correction proposée.** Styler la navigation et le bandeau de Planning - 1 en réutilisant .psc-month-nav / .psc-month-nav-btn, déplacer en feuille les trois styles en ligne compensatoires, retirer les classes sans usage.

<a id="css-14"></a>

### CSS-14 — Blocs recopiés entre feuilles : masquage accessible sous huit noms, jetons, @font-face, menu invité / portail, infobulle

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Déjà à la feuille de route** : FA-04 / STEP-07 (découpage par composant) : les doublons n'y sont pas inventoriés.

**Emplacements** : `assets/css/frontend.css:163`, `assets/css/sidscm.css:733`, `theme/Archive/style.css:47`, `assets/css/portal.css:1430`, `assets/css/portal.css:642`, `assets/css/psc-messages.css:36`, `assets/css/admin.css:204`, `assets/css/affiche-menu.css:51`, `assets/css/portal.css:1720`, `assets/css/frontend.css:593`, `assets/css/portal.css:1168`, `assets/css/portal.css:1729`, `assets/css/portal.css:893`, `assets/css/portal.css:1319`, `assets/css/admin.css:17`, `assets/css/portal.css:743`, `assets/css/portal.css:1602`, `assets/css/portal.css:1647`, `theme/Archive/style.css:14`, `theme/Archive/assets/css/psc-theme.css:7`

**Constat.** (1) Le masquage « lecteur d'écran » existe à l'identique dans frontend.css, sidscm.css et le thème (.screen-reader-text), puis sous cinq autres noms : .psc-sr-only, .psc-portal-file-field-input, .psc-file-input-visually-hidden, .psc-choix-legend, .sr-only. (2) Le champ piège .psc-hp est défini deux fois à l'identique. (3) Les douze jetons de portal.css:102-120 sont recopiés dans sidscm.css:41-52, et les huit du thème dans style.css:14 et psc-theme.css:7. (4) Les @font-face de Public Sans figurent dans portal.css, affiche-menu.css et le thème, avec des fichiers woff2 identiques. (5) Le recolorage des notices est écrit deux fois (.psc-portal … lignes 1168-1170, .psc-guest … 1729-1731). (6) Le menu de la semaine a deux jeux de règles quasi identiques (.psc-portal-menu-\* 893-976, .psc-guest-menu-\* 1319-1392, ≈ 60 lignes) ; c'est d'ailleurs ce doublon qui a laissé le lien invité sans la correction de contraste. (7) L'infobulle d'abréviation est copiée entre admin.css:17-45 et portal.css:743-773. (8) .psc-wizard-remove-btn et -remove-pickup-btn sont identiques (8 déclarations), comme -add-btn et -add-pickup-btn à deux valeurs près, et .psc-conv-reply-zone>form>label avec .psc-conv-field-label (psc-messages.css:86, 99). (9) Le masthead de l'écran intervenants recopie .familles-\* du thème (sidscm.css:99-144), ce que son commentaire assume.

**Preuve.** Script de comparaison des blocs de déclarations normalisés : « 6 décl : frontend.css:163 .screen-reader-text | sidscm.css:733 | style.css:47 », « 5 décl : frontend.css:593 .psc-hp | portal.css:1720 .psc-guest .psc-hp », « 9 décl : portal.css:642 .psc-portal-file-field-input | psc-messages.css:36 .psc-file-input-visually-hidden », « 8 décl : portal.css:1602 | portal.css:1647 », « 8 décl : psc-theme.css:7 :root | style.css:14 :root », « 6 décl : sidscm.css:99 .psc-sidscm-lock-masthead | style.css:91 .familles-masthead ». « cmp assets/fonts/publicsans-variable.woff2 theme/Archive/assets/fonts/publicsans-variable.woff2 » : identiques.

**Correction proposée.** Une seule classe de masquage (screen-reader-text) dans la feuille commune ; un seul jeu de règles pour le menu (.psc-menu-nav, etc.) partagé par l'invité et le portail ; listes de sélecteurs groupées pour les notices et les boutons du wizard ; jetons du thème déclarés une seule fois.

<a id="css-15"></a>

### CSS-15 — portal-light.css : une quinzaine de déclarations qui redisent la valeur du thème Encre

**Gravité** : basse · **Catégorie** : redondance · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `assets/css/portal-light.css:301`, `assets/css/portal-light.css:370`, `assets/css/portal-light.css:380`, `assets/css/portal-light.css:391`, `assets/css/portal-light.css:455`, `assets/css/portal-light.css:479`, `assets/css/portal-light.css:488`, `assets/css/portal-light.css:522`, `assets/css/portal-light.css:621`

**Constat.** Plusieurs règles du thème Clair posent exactement ce que portal.css ou psc-messages.css posent déjà : border-color à --psc-rule-light sur .psc-portal-card, .psc-portal-dash-child-card, .psc-portal-menu-nav / -table / -empty, .psc-portal-table, .psc-planning-panel et .psc-sibling-recap (ces deux dernières deux fois dans le même fichier, lignes 454-457 et 488, puis 522-524) ; fond blanc de .psc-planning-panel ; couleur du lien « Revenir à cette semaine », dont le commentaire décrit une correction déjà faite dans l'Encre ; couleur des jours verrouillés ; bordure de .psc-message-open. Sans effet à l'écran, mais elles laissent croire que le Clair diffère sur ces points.

**Preuve.** portal-light.css:391 « .psc-portal-menu-today-link { color: var(--psc-gold-ink); } » = portal.css:930 ; :479 « .psc-exception-grid tbody .psc-exc-day.is-locked { color: var(--psc-stone); } » = portal.css:2109 ; :455-456 « background: #fff; border-color: var(--psc-rule-light); » = portal.css:1903-1904 « background: #fff; border: 1px solid rgba(36, 64, 92, 0.15); » ; :301 = portal.css:431 ; :370 = portal.css:510 ; :522-524 répète :456 et :488.

**Correction proposée.** Supprimer ces déclarations ; elles disparaissent d'elles-mêmes si la section Planning de portal.css passe aux jetons.

<a id="css-16"></a>

### CSS-16 — Documents de référence du design et thème : polices et palette périmées, version de feuille jamais incrémentée

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `PRODUCT.md:39`, `theme/Archive/readme.txt:10`, `theme/Archive/readme.txt:37`, `theme/Archive/functions.php:57`, `theme/Archive/assets/css/psc-theme.css:4`, `DESIGN.md:86`

**Constat.** PRODUCT.md présente comme « déjà en place » et « à respecter par tout nouvel écran » un système Fraunces / Work Sans / Cormorant Garamond italique, avec crème #FAF6F1 et blush #F5E7DC. DESIGN.md et les feuilles disent l'inverse : Public Sans seule, aucun italique, crème #F2F3F5 et papier #EAEFF4. Le readme du thème annonce « Fraunces + Work Sans » ligne 10 et « Public Sans » ligne 31, et se dit testé avec le plugin v2.1.0 (le plugin est en 5.46.0). psc-theme.css est servie avec la version figée « 1.0.0 » alors que le fichier a changé quatre fois depuis : un navigateur ou un cache peut garder l'ancienne. Son en-tête affirme qu'elle ne restyle que des sélecteurs de frontend.css, dont la moitié n'existent plus.

**Preuve.** PRODUCT.md:39 « Le design système existant (Fraunces pour les titres, Work Sans pour l'interface, Cormorant Garamond italique pour les sous-titres d'écran ; … crème `#FAF6F1`, blush `#F5E7DC` …) est déjà en place » ; DESIGN.md:86 « Une seule famille — Public Sans » et :133 « Aucun texte n'est mis en italique » ; readme.txt:10 « (bleu encre/abricot terracotta, Fraunces + Work Sans) » ; functions.php:53-58 « wp_enqueue_style('montgeroult-psc-theme', …, array('psc-frontend'), '1.0.0') » ; « git log -- theme/Archive/assets/css/psc-theme.css » : fd6e185, f940eba, 25e5699, 906fa35 après l'introduction de cette version (157b020).

**Correction proposée.** Mettre PRODUCT.md:39 et le readme du thème en accord avec DESIGN.md ; versionner psc-theme.css avec la version du thème (ou filemtime) et la monter à chaque modification.
