<?php
/**
 * Tests unitaires des helpers purs — SANS WordPress.
 *
 * Pas de harnais PHPUnit dans ce projet (Playwright seul pour les tests
 * E2E, verify-*.php pour la logique en conditions WP-CLI) : ceux-ci
 * jouent le rôle du test unitaire classique sur les trois seuls fichiers
 * qui n'ont besoin de rien d'autre qu'eux-mêmes :
 *
 *   - includes/helpers/banking.php : validation IBAN (mod-97) et BIC,
 *     masquage, référence de mandat ;
 *   - includes/helpers/crypto.php : chiffrement au repos
 *     (encrypt/decrypt, préfixe "psc1:", idempotence, altération
 *     détectée) et empreinte de jeton ;
 *   - includes/helpers/request.php : validation téléphone (français,
 *     indicatif +33/00 33), code postal (5 chiffres) et dates de
 *     naissance (enfant ≥ 3 ans au 1er septembre, adulte ≥ 18 ans,
 *     jamais dans le futur).
 *
 * WordPress n'est PAS amorcé : ABSPATH est posé pour passer les
 * garde-fous, PSC_ENCRYPTION_KEY rend la clé de chiffrement
 * déterministe, et wp_salt() — l'unique fonction WordPress encore
 * utilisée par ces helpers (hash du jeton) — est un stub de trois
 * lignes. Aucune autre dépendance.
 *
 * Branché dans lint.yml sur la matrice PHP 7.4 → 8.3 : les chemins de
 * chiffrement varient selon la build de PHP (sodium, openssl, repli) —
 * le scénario doit tenir sur chacun.
 *
 * Usage :
 *   php tests/unit/run.php          # exit 0 si tout passe, 1 sinon
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', '/wp/');
}
if (!defined('PSC_ENCRYPTION_KEY')) {
    define('PSC_ENCRYPTION_KEY', 'cle-de-test-unitaire-0123456789abcdef');
}
if (!function_exists('wp_salt')) {
    function wp_salt($scheme = 'auth') {
        return 'sel-de-test-' . $scheme;
    }
}

require __DIR__ . '/../../includes/helpers/crypto.php';
require __DIR__ . '/../../includes/helpers/banking.php';
require __DIR__ . '/../../includes/helpers/request.php';

// Le résolveur du planning (helpers/planning.php) dépend de helpers/services.php
// pour les codes de prestation — qui eux-mêmes utilisent trois fonctions
// WordPress de base. Des stubs minimaux suffisent (aucune base, aucun
// filtre réellement abonné dans ces helpers) : même mécanique que wp_salt()
// ci-dessus.
if (!function_exists('__')) {
    function __($text, $domain = null) { return $text; }
}
if (!function_exists('get_option')) {
    function get_option($name, $default = false) { return $GLOBALS['psc_test_options'][$name] ?? $default; }
}
if (!function_exists('apply_filters')) {
    function apply_filters($tag, $value) { return $value; }
}

require __DIR__ . '/../../includes/helpers/services.php';
require __DIR__ . '/../../includes/helpers/planning.php';

// Sessions familles : époques de révocation (P1-05). session.php n'écrit
// que via get_option/update_option — le stub ci-dessus tient le même
// registre, les durées WordPress sont définies localement.
if (!defined('MINUTE_IN_SECONDS')) define('MINUTE_IN_SECONDS', 60);
if (!defined('HOUR_IN_SECONDS')) define('HOUR_IN_SECONDS', 3600);
if (!defined('DAY_IN_SECONDS')) define('DAY_IN_SECONDS', 86400);
if (!function_exists('update_option')) {
    function update_option($name, $value, $autoload = null) {
        $GLOBALS['psc_test_options'][$name] = $value;
        return true;
    }
}
// Incrément d'époque sous verrou (SAU-11) : verrou toujours obtenu, aucun
// cache objet.
if (!function_exists('wp_using_ext_object_cache')) {
    function wp_using_ext_object_cache() { return false; }
}
if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete($key, $group = '') { return true; }
}
if (!isset($GLOBALS['wpdb'])) {
    $GLOBALS['wpdb'] = new class {
        /** @param string $query */
        public function get_var($query) { return '1'; }
        /** @param string $query */
        public function query($query) { return 1; }
    };
}
require __DIR__ . '/../../includes/helpers/session.php';

// Export ODS (OpenDocument) — fonctions XML pures.
require __DIR__ . '/../../includes/helpers/ods.php';

// Géométrie des logos PDF (proportions bornées à la boîte).
require __DIR__ . '/../../includes/helpers/pdf.php';

// Montants lisibles (RED-15) — cas partagés avec le pendant JS.
require __DIR__ . '/../../includes/helpers/montants.php';

$failures = array();
$checks   = 0;

$assert = function ($label, $actual, $expected) use (&$failures, &$checks) {
    $checks++;
    if ($actual !== $expected) {
        $failures[] = sprintf(
            "%s : attendu %s, obtenu %s",
            $label,
            var_export($expected, true),
            var_export($actual, true)
        );
    }
};

/* ---------------------------------------------------------------- */
/* crypto.php — chiffrement au repos                                  */
/* ---------------------------------------------------------------- */

$iban_sepa = 'FR7630006000011234567890189';

$assert('encrypt : chaîne vide inchangée', psc_encrypt(''), '');
$assert('encrypt : null inchangé', psc_encrypt(null), null);
$assert('encrypt : valeur déjà chiffrée jamais re-chiffrée', psc_encrypt('psc1:DEJA'), 'psc1:DEJA');

$cipher = psc_encrypt($iban_sepa);
$assert('encrypt : préfixe psc1:', strpos($cipher, 'psc1:') === 0, true);
$assert('decrypt : aller-retour chiffré', psc_decrypt($cipher), $iban_sepa);
$assert('encrypt : idempotent', psc_encrypt($cipher), $cipher);
$assert('encrypt : nonce aléatoire (deux chiffrements diffèrent)', psc_encrypt($iban_sepa) !== $cipher, true);
$assert('decrypt : donnée héritée en clair rendue telle quelle', psc_decrypt($iban_sepa), $iban_sepa);
$assert('decrypt : null inchangé', psc_decrypt(null), null);

$assert('decrypt : base64 invalide -> null', psc_decrypt('psc1:!!!pas-du-base64!!'), null);
$assert('decrypt : charge trop courte -> null', psc_decrypt('psc1:' . base64_encode('court')), null);

// Altération garantie différente : le dernier caractère est remplacé par
// un autre, quel que soit le chiffrement produit.
$last     = substr($cipher, -1);
$tampered = substr($cipher, 0, -1) . ($last === 'A' ? 'B' : 'A');
$assert('decrypt : charge altérée -> null', psc_decrypt($tampered), null);

// Quelle primitive a réellement servi : sodium (préférée), sinon
// openssl. Si aucune n'est disponible, encrypt est un repli transparent
// et le round-trip ci-dessus reste vrai (la donnée n'est jamais perdue).
$primitive = function_exists('sodium_crypto_secretbox') ? 'sodium' : (function_exists('openssl_encrypt') ? 'openssl' : 'repli');
$assert('crypto : une primitive de chiffrement disponible', $primitive !== 'repli', true);

$assert('hash_token : 64 caractères hexadécimaux', (bool) preg_match('/^[0-9a-f]{64}$/', psc_hash_token('jeton-connexion')), true);
$assert('hash_token : déterministe', psc_hash_token('jeton-connexion'), psc_hash_token('jeton-connexion'));
$assert('hash_token : deux jetons, deux empreintes', psc_hash_token('jeton-connexion') !== psc_hash_token('autre-jeton'), true);

/* ---------------------------------------------------------------- */
/* banking.php — IBAN / BIC                                           */
/* ---------------------------------------------------------------- */

$assert('IBAN : FR valide, espaces et bas de casse normalisés', psc_valid_iban('FR76 3000 6000 0112 3456 7890 189'), 'FR7630006000011234567890189');
$assert('IBAN : DE valide', psc_valid_iban('DE89 3704 0044 0532 0130 00'), 'DE89370400440532013000');
$assert('IBAN : GB valide', psc_valid_iban('GB82 WEST 1234 5698 7654 32'), 'GB82WEST12345698765432');
$assert('IBAN : clé de contrôle erronée -> false', psc_valid_iban('FR76 3000 6000 0112 3456 7890 188'), false);
$assert('IBAN : trop court -> false', psc_valid_iban('FR76 1234 567'), false);
$assert('IBAN : trop long (> 34) -> false', psc_valid_iban('FR763000600001123456789018900000000000000000'), false);
$assert('IBAN : séparateurs non standards refusés', psc_valid_iban('FR76-3000.6000-0112.3456-7890-189'), false);
$assert('IBAN : texte sans structure -> false', psc_valid_iban('bonjour le monde'), false);
$assert('IBAN : pays en bas de casse accepté', psc_valid_iban('fr7630006000011234567890189'), 'FR7630006000011234567890189');

require __DIR__ . '/banking.php';

$assert('BIC : 8 caractères (siège)', psc_valid_bic('AGRIFRPP'), 'AGRIFRPP');
$assert('BIC : 11 caractères (agence)', psc_valid_bic('AGRIFRPPXXX'), 'AGRIFRPPXXX');
$assert('BIC : 9 caractères -> false', psc_valid_bic('AGRIFRPP8'), false);
$assert('BIC : bas de casse normalisé', psc_valid_bic('agrifRppxxx'), 'AGRIFRPPXXX');
$assert('BIC : espaces supprimés', psc_valid_bic('AGRIF RPP XXX'), 'AGRIFRPPXXX');
$assert('BIC : caractère interdit -> false', psc_valid_bic('AGRIFRPP8X!'), false);

$assert('masquage : chaîne courte inchangée', psc_mask_iban('FR763000'), 'FR763000');
$assert('masquage : pays + 4 derniers', psc_mask_iban('FR7630006000011234567890189'), 'FR76 •••• •••• 0189');

$assert('mandat : identifiant à 8 chiffres', psc_sepa_mandate_ref(42), 'RUM00000042');
$assert('mandat : identifiant nul', psc_sepa_mandate_ref(0), 'RUM00000000');
$assert('mandat profil : espace de référence distinct', psc_parent_sepa_mandate_ref(42), 'RUMP00000042');

$assert(
    'lecture : foyer chiffré déchiffré',
    psc_read_iban((object) array('sepa_iban' => $cipher)),
    $iban_sepa
);
$assert(
    'lecture : donnée héritée en clair dans un tableau',
    psc_read_iban(array('sepa_iban' => $iban_sepa)),
    $iban_sepa
);
$assert('lecture : enregistrement vide', psc_read_iban(false), '');

/* ---------------------------------------------------------------- */
/* request.php — téléphone, code postal, naissances                   */
/* ---------------------------------------------------------------- */

$assert('téléphone : mobile collé', psc_valid_phone('0612345678'), '0612345678');
$assert('téléphone : mobile espacé normalisé', psc_valid_phone('06 12 34 56 78'), '0612345678');
$assert('téléphone : points et tirets', psc_valid_phone('06.12-34 56 78'), '0612345678');
$assert('téléphone : indicatif +33', psc_valid_phone('+33612345678'), '+33612345678');
$assert('téléphone : indicatif 0033', psc_valid_phone('0033612345678'), '0033612345678');
$assert('téléphone : fixe', psc_valid_phone('01 45 67 89 01'), '0145678901');
$assert('téléphone : numéro étranger (+32) -> false', psc_valid_phone('+3212345678'), false);
$assert('téléphone : trop court -> false', psc_valid_phone('123456'), false);
$assert('téléphone : trop long -> false', psc_valid_phone('06 12 34 56 78 90'), false);
$assert('téléphone : lettres -> false', psc_valid_phone('06 12 34 56 AB'), false);
$assert('téléphone : vide -> false', psc_valid_phone(''), false);

// CPT-07 : le motif HTML accepte exactement ce qu'accepte le serveur.
// Mêmes cas pour les drapeaux u et v des navigateurs dans
// tests/unit/tel-pattern-browser.cjs.
$psc_tel_cases = json_decode((string) file_get_contents(__DIR__ . '/tel-pattern-cases.json'), true);
$assert('motif téléphone : identique au jeu de cas partagé', psc_tel_pattern(), $psc_tel_cases['pattern']);
foreach (array('valid' => true, 'invalid' => false) as $psc_kind => $psc_expected) {
    foreach ($psc_tel_cases[$psc_kind] as $psc_number) {
        $assert("motif téléphone « $psc_number »", (bool) preg_match('/^(?:' . psc_tel_pattern() . ')$/u', $psc_number), $psc_expected);
        $assert("serveur téléphone « $psc_number »", psc_valid_phone($psc_number) !== false, $psc_expected);
    }
}

// FAM-06 : coordonnées du titulaire obligatoires à l'enregistrement du profil.
$assert('profil : complet', psc_profile_missing_fields(array(
    'prenom' => 'Anne', 'nom' => 'Roy', 'adresse' => '1 rue Haute', 'code_postal' => '95000', 'ville' => 'Montgeroult',
)), array());
$assert('profil : espaces seuls = vide, ordre du formulaire', psc_profile_missing_fields(array(
    'prenom' => 'Anne', 'nom' => '  ', 'adresse' => '1 rue Haute', 'ville' => '',
)), array('nom', 'code_postal', 'ville'));
$assert('profil : téléphone non exigé', in_array('telephone_mobile', psc_profile_missing_fields(array()), true), false);

// FAM-07 : même personne autorisée quelle que soit la saisie (casse,
// espaces de bord, séparateurs du téléphone).
$assert('personne autorisée : casse et séparateurs ignorés',
    psc_pickup_person_key(' Sophie ', 'MARTIN', '06 00 00 00 02') === psc_pickup_person_key('sophie', 'Martin', '0600000002'), true);
$assert('personne autorisée : autre téléphone = autre personne',
    psc_pickup_person_key('Sophie', 'Martin', '0600000002') === psc_pickup_person_key('Sophie', 'Martin', '0600000003'), false);
$assert('personne autorisée : prénom accentué sans casse',
    psc_pickup_person_key('ÉLODIE', 'Roy', '0600000004'), 'élodie|roy|0600000004');

$assert('code postal : 95000', psc_valid_postcode('95000'), true);
$assert('code postal : Monaco 98000', psc_valid_postcode('98000'), true);
$assert('code postal : espace -> false', psc_valid_postcode('95 000'), false);
$assert('code postal : 6 chiffres -> false', psc_valid_postcode('950000'), false);
$assert('code postal : 4 chiffres -> false', psc_valid_postcode('9500'), false);
$assert('code postal : vide -> false', psc_valid_postcode(''), false);

$assert('mois : 2026-10', psc_valid_month('2026-10'), '2026-10');
$assert('mois : 13 -> false', psc_valid_month('2026-13'), false);
$assert('mois : 00 -> false', psc_valid_month('2026-00'), false);
$assert('mois : un chiffre -> false', psc_valid_month('2026-9'), false);
$assert('mois : hors bornes -> false', psc_valid_month('1999-12'), false);
$assert('mois : non chaîne -> false', psc_valid_month(array('2026-10')), false);

// Noms de jours : une seule liste (RED-10), les jours de service en sont un extrait.
require_once __DIR__ . '/../../includes/helpers/dates.php';
require_once __DIR__ . '/../../includes/helpers/school-calendar.php';
$assert('jours de service : lundi, mardi, jeudi, vendredi (numéros ISO)', psc_service_weekday_labels(), array(1 => 'Lundi', 2 => 'Mardi', 4 => 'Jeudi', 5 => 'Vendredi'));
$assert('libellé du jour : dimanche', psc_day_label('2026-12-13'), 'Dimanche');
$assert('libellé du jour : lundi', psc_day_label('2026-12-14'), 'Lundi');

// Lecteurs d'entrées (CPT-14) : un tableau renvoie la valeur par défaut,
// jamais l'enregistrement n° 1. Stubs des trois fonctions WordPress lues.
if (!function_exists('absint')) {
    function absint($v) { return abs((int) $v); }
}
if (!function_exists('wp_unslash')) {
    function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($v) { return is_scalar($v) ? trim(strip_tags((string) $v)) : ''; }
}
$psc_saved_get = $_GET;
$psc_saved_post = $_POST;
$_GET = array('id' => '42', 'ids' => array('x'), 'neg' => '-7');
$_POST = array('id' => '12', 'ids' => array('x', 'y'), 'nom' => "O\\'Brien", 'liste' => array('a'));
$assert('psc_get_int : entier', psc_get_int('id'), 42);
$assert('psc_get_int : tableau -> défaut', psc_get_int('ids'), 0);
$assert('psc_get_int : tableau -> défaut explicite', psc_get_int('ids', 5), 5);
$assert('psc_get_int : absent -> défaut', psc_get_int('absent'), 0);
$assert('psc_get_int : négatif -> absolu', psc_get_int('neg'), 7);
$assert('psc_post_int : entier', psc_post_int('id'), 12);
$assert('psc_post_int : tableau -> défaut', psc_post_int('ids'), 0);
$assert('psc_post : texte déséchappé', psc_post('nom'), "O'Brien");
$assert('psc_post : tableau -> défaut', psc_post('liste', 'defaut'), 'defaut');
$_GET = $psc_saved_get;
$_POST = $psc_saved_post;

// Le 1er septembre de l'année en cours sert de référence : les cas de
// bordure sont calculés pour rester justes quelle que soit la date
// d'exécution (CI comprise, été inclus).
$ref_sept = new DateTime(date('Y') . '-09-01');
$ref_3ans = clone $ref_sept;
$ref_3ans->modify('-3 years');
$b3 = $ref_3ans->format('Y-m-d');
$b3_plus1 = (clone $ref_3ans)->modify('+1 day')->format('Y-m-d');
$b3_moins1 = (clone $ref_3ans)->modify('-1 day')->format('Y-m-d');

$assert('naissance enfant : 3 ans révolus ce 1er septembre', psc_valid_child_birthdate($b3), $b3);
$assert('naissance enfant : un jour de moins (3 ans et 1 jour)', psc_valid_child_birthdate($b3_moins1), $b3_moins1);
$assert('naissance enfant : 2 ans au 1er septembre -> false', psc_valid_child_birthdate($b3_plus1), false);
$assert('naissance enfant : dans le futur -> false', psc_valid_child_birthdate(date('Y-m-d', strtotime('+1 year'))), false);
$assert('naissance enfant : format invalide -> false', psc_valid_child_birthdate('10/03/2019'), false);
$assert('naissance enfant : mois impossible -> false', psc_valid_child_birthdate('2019-13-45'), false);

// FAM-05 : complétude commune de la fiche enfant (sans classe ici : la
// liste des classes demande WordPress).
$psc_kid_date = (date('Y') - 7) . '-03-15';
$assert('fiche enfant : complète', psc_validate_child_identity(' Léa ', 'Martin', $psc_kid_date), array('prenom' => 'Léa', 'nom' => 'Martin', 'date_naissance' => $psc_kid_date, 'classe' => null));
$assert('fiche enfant : prénom manquant', psc_validate_child_identity('', 'Martin', $psc_kid_date), 'child_incomplete');
$assert('fiche enfant : date absente (jamais effacée en silence)', psc_validate_child_identity('Léa', 'Martin', ''), 'child_incomplete');
$assert('fiche enfant : date mal formée', psc_validate_child_identity('Léa', 'Martin', '15/03/2019'), 'child_incomplete');
$assert('fiche enfant : date dans le futur', psc_validate_child_identity('Léa', 'Martin', date('Y-m-d', strtotime('+1 year'))), 'child_bad_birthdate');

/* ---------------------------------------------------------------- */
/* planning.php — résolution « rythme + exceptions » (Psc_Planning::is_declared) */
/* ---------------------------------------------------------------- */
/* Les règles PURES du modèle de déclaration (v4) — la partie WordPress
   (lectures en base, verrous, migration) est couverte par
   bin/verify-planning-migration.php et les specs E2E. Ici : la source de
   vérité elle-même, qui arbitre facturation, listes intervenants et
   effectifs cantine. */

$forf = psc_forfait_code(); // 'FORF'

// 1. Pattern seul : « cet enfant mange à la cantine tous les mardis ».
$assert('résolution : pattern seul -> déclaré', psc_resolve_declaration(false, true, null, false, null, true, true, true), true);
$assert('résolution : pas de pattern -> non déclaré', psc_resolve_declaration(false, false, null, false, null, true, true, true), false);

// 2-3. Exception sur le triplet : elle gagne, quelle que soit sa valeur.
$assert('résolution : ajout exceptionnel sans pattern -> déclaré', psc_resolve_declaration(false, false, true, false, null, true, true, true), true);
$assert('résolution : retrait exceptionnel malgré pattern -> non déclaré', psc_resolve_declaration(false, true, false, false, null, true, true, true), false);
$assert('résolution : ajout exceptionnel malgré pattern (redondant, jamais écrit) -> déclaré', psc_resolve_declaration(false, true, true, false, null, true, true, true), true);

// 4. Hors jour d'école (vacances, férié, mercredi, week-end, fermeture
//    manuelle) : TOUJOURS false, quelle que soit la donnée stockée.
$assert('résolution : jour fermé (vacances/férié/mercredi) -> false même avec pattern', psc_resolve_declaration(false, true, null, false, null, false, true, true), false);
$assert('résolution : jour fermé -> false même avec exception d\'ajout', psc_resolve_declaration(false, false, true, false, null, false, true, true), false);
$assert('résolution : jour fermé -> false même pour le forfait', psc_resolve_declaration(true, false, null, true, null, false, true, true), false);

// 5. Prestation fermée un jour d'école : jamais déclarée (l'ancien
//    modèle supprimait les lignes ; ici la fermeture est soustraite).
$assert('résolution : prestation fermée -> false malgré pattern', psc_resolve_declaration(false, true, null, false, null, true, false, true), false);

// 6. Forfait : couvre les prestations élémentaires ; s'il perd une
//    composante (fermée), il n'est pas réalisable — et la composante
//    fermée ne se déclare pas, les autres restent couvertes par le
//    forfait (équivalent calculé de l'ancienne conversion FORF -> unités).
$assert('résolution : forfait déclaré sans pattern unitaire -> unité couverte', psc_resolve_declaration(false, false, null, true, null, true, true, true), true);
$assert('résolution : forfait réalisé -> forfait déclaré', psc_resolve_declaration(true, false, null, true, null, true, true, true), true);
$assert('résolution : une composante fermée -> forfait non réalisé', psc_resolve_declaration(true, false, null, true, null, true, true, false), false);
$assert('résolution : une composante fermée -> les AUTRES restent couvertes', psc_resolve_declaration(false, false, null, true, null, true, true, false), true);
$assert('résolution : retrait exceptionnel du forfait -> non déclaré', psc_resolve_declaration(true, false, null, true, false, true, true, true), false);

// 7. Invariant d'écriture : jamais d'exception dont la valeur égale le
//    rythme. Un parent qui coche puis décoche un jour doit provoquer la
//    SUPPRESSION de la ligne, pas sa mise à jour — sinon la table se
//    remplit de bruit et un futur changement de rythme ne se propage
//    plus à ce jour. Bascule d'un jour deux fois : aucune ligne résiduelle.
$assert('invariant : cocher sans pattern -> exception posée', psc_exception_write_decision(false, false, false, true), 'upsert');
$assert('invariant : décocher (retour au rythme) -> exception supprimée', psc_exception_write_decision(false, false, false, false), 'delete');
// Sans exception au départ, une exception n'a jamais à exister : le double
// clic (posée puis supprimée) laisse la table inchangée.
$decisions = array(
    psc_exception_write_decision(false, false, false, true),  // clic 1 : upsert
    psc_exception_write_decision(false, false, false, false), // clic 2 : delete
);
$assert('invariant : cocher puis décocher -> plus aucune ligne d\'exception', $decisions === array('upsert', 'delete'), true);

// 8. Changement de pattern : les jours verrouillés conservent leur état.
//    Le jour verrouillé était déclaré (pattern on) ; le parent passe le
//    pattern off — l'état effectif d'avant (true) doit être matérialisé
//    en exception figée : l'écriture cible reste un UPSERT (jamais un
//    delete), sans quoi le mardi déjà transmis à la cantine disparaîtrait.
$assert('verrou : jour verrouillé déclaré, pattern passe à off -> exception figée posée', psc_exception_write_decision(false, false, false, true), 'upsert');
$assert('verrou : jour verrouillé non déclaré, pattern passe à on -> exception figée posée (valeur false)', psc_exception_write_decision(false, true, false, false), 'upsert');

// 9. Couverture par le forfait dans l'invariant : cocher une prestation
//    élémentaire sur un jour déjà couvert par un pattern de forfait est
//    un no-op (la base de comparaison inclut la couverture).
$assert('invariant : cocher une unité déjà couverte par le forfait -> delete (no-op)', psc_exception_write_decision(false, false, true, true), 'delete');
$assert('invariant : décocher une unité couverte par le forfait -> retrait écrit', psc_exception_write_decision(false, false, true, false), 'upsert');

// 10bis. Créneau du midi — arbitrage cantine (CANT) contre « midi sans
//        repas » (MSR). Le slot porte les données des DEUX services du
//        créneau ; la prestation résolue est identifiée par 'request'.
$slot_cant = array('request' => 'CANT', 'cant_pattern' => false, 'cant_exception' => null, 'msr_pattern' => false, 'msr_exception' => null);
$slot_msr  = array('request' => 'MSR',  'cant_pattern' => false, 'cant_exception' => null, 'msr_pattern' => false, 'msr_exception' => null);

// MSR suit son propre rythme, SANS repli forfait : le forfait couvre le
// déjeuner à la cantine, jamais l'inverse.
$assert('midi : pattern MSR -> déclaré', psc_resolve_declaration(false, true, null, false, null, true, true, true, $slot_msr + array('msr_pattern' => true)), true);
$assert('midi : forfait au rythme mais pas de MSR -> MSR non déclaré (pas de repli forfait)', psc_resolve_declaration(false, false, null, true, null, true, true, true, $slot_msr), false);
$assert('midi : MSR ajouté exceptionnellement -> déclaré', psc_resolve_declaration(false, false, true, false, null, true, true, true, $slot_msr), true);
$assert('midi : MSR retiré exceptionnellement malgré pattern -> non déclaré', psc_resolve_declaration(false, true, false, false, null, true, true, true, $slot_msr), false);

// Un MSR actif masque la cantine (rythme ET repli forfait).
$assert('midi : pattern MSR masque le pattern cantine', psc_resolve_declaration(false, true, null, false, null, true, true, true, array_merge($slot_cant, array('msr_pattern' => true))), false);
$assert('midi : pattern MSR masque aussi la couverture forfait de la cantine', psc_resolve_declaration(false, false, null, true, null, true, true, true, array_merge($slot_cant, array('msr_pattern' => true))), false);
$assert('midi : MSR retiré exceptionnellement -> le pattern cantine réapparaît', psc_resolve_declaration(false, true, null, false, null, true, true, true, array_merge($slot_cant, array('msr_pattern' => true, 'msr_exception' => false))), true);
$assert('midi : exception MSR posée sur un pattern cantine -> MSR gagne', psc_resolve_declaration(false, true, true, false, null, true, true, true, array_merge($slot_msr, array('cant_pattern' => true))), true);

// Une cantine active masque le pattern MSR ; l'exception CANT gagne sur le
// pattern MSR.
$assert('midi : pattern cantine masque le pattern MSR', psc_resolve_declaration(false, true, null, false, null, true, true, true, array_merge($slot_msr, array('cant_pattern' => true))), false);
$assert('midi : exception cantine posée sur un pattern MSR -> cantine gagne', psc_resolve_declaration(false, true, true, false, null, true, true, true, array_merge($slot_cant, array('msr_pattern' => true))), true);
$assert('midi : exception cantine (ajout) masque le pattern MSR côté MSR', psc_resolve_declaration(false, true, null, false, null, true, true, true, array_merge($slot_msr, array('cant_exception' => true))), false);
$assert('midi : exception cantine (retrait) laisse le pattern MSR s\'appliquer', psc_resolve_declaration(false, true, null, false, null, true, true, true, array_merge($slot_msr, array('cant_exception' => false))), true);

// Les garderies ne sont pas touchées par l'arbitrage du midi.
$assert('midi : garderie soir indépendante du MSR', psc_resolve_declaration(false, true, null, false, null, true, true, true, array('request' => 'GS', 'msr_pattern' => true)), true);

// Décision d'écriture : la base tient compte de l'autre service du créneau.
$assert('midi décision : cocher MSR sans pattern -> exception posée', psc_exception_write_decision(false, false, false, true, $slot_msr), 'upsert');
$assert('midi décision : cocher MSR alors que la cantine est au rythme -> exception posée (elle masquera la cantine)', psc_exception_write_decision(false, false, false, true, array_merge($slot_msr, array('cant_pattern' => true))), 'upsert');
$assert('midi décision : décocher MSR au rythme -> retrait écrit (il doit contrer le pattern)', psc_exception_write_decision(false, true, false, false, $slot_msr), 'upsert');
$assert('midi décision : décocher MSR couvert par la cantine -> suppression (no-op)', psc_exception_write_decision(false, false, false, false, array_merge($slot_msr, array('cant_pattern' => true))), 'delete');
$assert('midi décision : cocher CANT au rythme -> suppression', psc_exception_write_decision(false, true, false, true, $slot_cant), 'delete');
$assert('midi décision : cocher CANT masquée par un pattern MSR -> exception posée (elle gagne)', psc_exception_write_decision(false, false, false, true, array_merge($slot_cant, array('msr_pattern' => true))), 'upsert');
$assert('midi décision : décocher CANT masquée par un pattern MSR -> suppression (déjà masquée)', psc_exception_write_decision(false, false, false, false, array_merge($slot_cant, array('msr_pattern' => true))), 'delete');
foreach (array('GM', 'CANT', 'GS') as $service) {
    $slot = array('request' => $service);
    $assert($service . ' : forfait retiré, ajout individuel conservé', psc_exception_write_decision(false, false, true, true, $slot, false), 'upsert');
    $assert($service . ' : forfait retiré, retrait individuel nettoyé', psc_exception_write_decision(false, false, true, false, $slot, false), 'delete');
}
$assert('forfait retiré puis rétabli : retour au rythme', psc_exception_write_decision(true, true, true, true, array(), false), 'delete');
$assert('midi décision : forfait au rythme, décocher CANT sans MSR -> exception posée (retrait du repli)', psc_exception_write_decision(false, false, true, false, $slot_cant), 'upsert');
$assert('midi décision : forfait au rythme + pattern MSR, décocher CANT -> suppression (déjà masquée)', psc_exception_write_decision(false, false, true, false, array_merge($slot_cant, array('msr_pattern' => true))), 'delete');

// 10ter. Conflits déclarés par prestation (cascade UI + purges serveur).
$assert('conflits : FORF -> unités + MSR', psc_conflicting_services('FORF'), array('GM', 'CANT', 'GS', 'MSR'));
$assert('conflits : CANT -> FORF + MSR', psc_conflicting_services('CANT'), array('FORF', 'MSR'));
$assert('conflits : MSR -> CANT + FORF', psc_conflicting_services('MSR'), array('CANT', 'FORF'));
$assert('conflits : GM -> FORF seul', psc_conflicting_services('GM'), array('FORF'));
$assert('conflits : GS -> FORF seul', psc_conflicting_services('GS'), array('FORF'));

// 10quater. Enfant flagué « cantine sans repas » (children.cantine_sans_repas,
//          posée par la mairie) : ses déclarations de cantine valent MSR à la
//          résolution — facturation MSR, aucun repas compté, présent au créneau.
$conv = psc_cantine_sans_repas_convert(
    array('CANT' => true, 'MSR' => false, 'FORF' => false, 'GM' => true),
    array('CANT' => null, 'MSR' => null)
);
$assert('flag : le pattern cantine devient un pattern MSR', $conv[0]['MSR'], true);
$assert('flag : le pattern cantine est neutralisé', $conv[0]['CANT'], false);
$assert('flag : les garderies ne changent pas', $conv[0]['GM'], true);
$assert('flag : le forfait ne change pas', $conv[0]['FORF'], false);

$conv = psc_cantine_sans_repas_convert(array('CANT' => true), array('CANT' => true));
$assert('flag : exception d\'ajout de cantine -> MSR ajouté', $conv[1]['MSR'], true);

$conv = psc_cantine_sans_repas_convert(array('CANT' => true), array('CANT' => false));
$assert('flag : retrait exceptionnel de cantine -> MSR retiré (absence figée)', $conv[1]['MSR'], false);

$conv = psc_cantine_sans_repas_convert(array('MSR' => true), array('MSR' => true));
$assert('flag : exception MSR propre conservée', $conv[1]['MSR'], true);

$conv = psc_cantine_sans_repas_convert(array(), array('CANT' => false, 'MSR' => true));
$assert('flag : ajout MSR gagne sur un retrait cantine', $conv[1]['MSR'], true);

$conv = psc_cantine_sans_repas_convert(array(), array());
$assert('flag : rien de déclaré -> rien de converti', $conv[0]['MSR'], false);

// 10quinquies. Forfait + flag « cantine sans repas » : le midi du forfait
//          est une présence SANS repas (slot 'msr_forf_repli') — présence
//          décrite par MSR, cantine neutralisée, forfait inchangé.
list($fp, $fe) = psc_cantine_sans_repas_convert(array('FORF' => true), array());
$slot_repli = array('request' => 'MSR', 'cant_pattern' => false, 'cant_exception' => null, 'msr_pattern' => false, 'msr_exception' => null, 'msr_forf_repli' => true);
$slot_cant_repli = $slot_repli;
$slot_cant_repli['request'] = 'CANT';

$assert('flag forfait : MSR déclaré (repli forfait du midi sans repas)', psc_resolve_declaration(false, !empty($fp['MSR']), $fe['MSR'] ?? null, true, null, true, true, true, $slot_repli), true);
$assert('flag forfait : cantine non déclarée', psc_resolve_declaration(false, !empty($fp['CANT']), $fe['CANT'] ?? null, true, null, true, true, true, $slot_cant_repli), false);
$assert('flag forfait : garderie matin couverte par le forfait', psc_resolve_declaration(false, false, null, true, null, true, true, true), true);
// Règle 2 (P1-15) : journée complète au forfait, jamais au-dessus de ses
// créneaux. Tarifs par défaut : FSR 9,00 € > GM + MSR + GS 7,55 €.
$assert('flag forfait : journée complète, FSR plus cher que ses créneaux', psc_billing_services(array('FORF' => true, 'GM' => true, 'CANT' => false, 'GS' => true, 'MSR' => true), true), array('GM', 'MSR', 'GS'));

// Retrait du midi respecté malgré le repli : l'exception de retrait (false)
// fige l'absence du jour, même pour un enfant au forfait flégué.
list($fp2, $fe2) = psc_cantine_sans_repas_convert(array('FORF' => true), array('MSR' => false));
$assert('flag forfait : retrait MSR respecté malgré le repli', psc_resolve_declaration(false, !empty($fp2['MSR']), $fe2['MSR'], true, null, true, true, true, $slot_repli), false);

// Sans le flag, le forfait n'implique jamais MSR (règle générale inchangée).
$assert('sans flag : pas de repli forfait vers MSR', psc_resolve_declaration(false, false, null, true, null, true, true, true, array('request' => 'MSR', 'cant_pattern' => false, 'cant_exception' => null, 'msr_pattern' => false, 'msr_exception' => null, 'msr_forf_repli' => false)), false);

// 10. Facturation : un forfait déclaré (et réalisable) est facturé à lui
//     seul, jamais cumulé avec ses composantes ; MSR se facture à part.
$assert('facturation : forfait sans aucun créneau consommé', psc_billing_services(array('FORF' => true, 'GM' => false, 'CANT' => false, 'GS' => false, 'MSR' => false)), array());
$assert('facturation : forfait, cantine retirée, sans cumul', psc_billing_services(array('FORF' => true, 'GM' => true, 'CANT' => false, 'GS' => true, 'MSR' => false)), array('GM', 'GS'));
$assert('facturation : trois créneaux cochés séparément = forfait', psc_billing_services(array('FORF' => false, 'GM' => true, 'CANT' => true, 'GS' => true, 'MSR' => false)), array('FORF'));
$assert('règle 1 conservée (factures envoyées) : cumul d’origine', psc_billing_services(array('FORF' => true, 'GM' => true, 'CANT' => false, 'GS' => true, 'MSR' => false), false, 1), array('FORF', 'GM', 'GS'));
// Le résolveur rend aussi les unités couvertes présentes pour les listes
// intervenants : elles ne doivent pas devenir des lignes facturées en plus.
$forfait_repas = array();
foreach (psc_allowed_services() as $svc) {
    $forfait_repas[$svc] = psc_resolve_declaration(
        $svc === 'FORF', $svc === 'FORF', null, true, null, true, true, true,
        array('request' => $svc)
    );
}
$assert('forfait repas : les trois présences sont couvertes', array($forfait_repas['GM'], $forfait_repas['CANT'], $forfait_repas['GS']), array(true, true, true));
$assert('facturation : forfait repas résolu sans cumul des unités', psc_billing_services($forfait_repas), array('FORF'));
$forfait_total = 0.0;
foreach (psc_billing_services($forfait_repas) as $svc) {
    $forfait_total += psc_services()[$svc]['price'];
}
$assert('facturation : forfait repas à 11,70 euros', round($forfait_total, 2), 11.70);
$assert('facturation : forfait irréalisable, seules les unités restantes', psc_billing_services(array('FORF' => false, 'GM' => true, 'CANT' => true, 'GS' => false, 'MSR' => false)), array('GM', 'CANT'));
$assert('facturation : unités sans forfait', psc_billing_services(array('FORF' => false, 'GM' => true, 'CANT' => false, 'GS' => true, 'MSR' => false)), array('GM', 'GS'));
$assert('facturation : rien de déclaré', psc_billing_services(array('FORF' => false, 'GM' => false, 'CANT' => false, 'GS' => false, 'MSR' => false)), array());
$assert('facturation : MSR facturé à part', psc_billing_services(array('FORF' => false, 'GM' => false, 'CANT' => false, 'GS' => false, 'MSR' => true)), array('MSR'));
$assert('facturation : MSR + garderies, créneaux (FSR plus cher)', psc_billing_services(array('FORF' => false, 'GM' => true, 'CANT' => false, 'GS' => true, 'MSR' => true)), array('GM', 'MSR', 'GS'));

// Tarif dérivé du forfait pour les enfants signalés par la mairie.
$assert('FSR : tarif par défaut', psc_billing_tariffs()['FSR']['price'], 9.0);
$assert('FSR : pas de nouvelle case déclarable', psc_is_valid_service('FSR'), false);
$assert('forfait enfant flagué : midi sans repas, créneaux (FSR plus cher)', psc_billing_services($forfait_repas, true), array('GM', 'MSR', 'GS'));
$assert('FSR : forfait enfant non flagué inchangé', psc_billing_services($forfait_repas, false), array('FORF'));
$assert('FSR : midi seul reste MSR', psc_billing_services(array('MSR' => true), true), array('MSR'));
$assert('FSR : forfait non réalisable, facturation des unités', psc_billing_services(array('FORF' => false, 'GM' => true, 'MSR' => true), true), array('GM', 'MSR'));
$GLOBALS['psc_test_options']['psc_service_prices'] = array('FSR' => 8.50);
$assert('FSR : tarif mairie personnalisé', psc_billing_tariffs()['FSR']['price'], 8.5);
unset($GLOBALS['psc_test_options']);

/* Tarifs et statut « sans repas » datés (P1-16) : fonctions pures. */
$grille = array(
    array('code' => 'CANT', 'prix_centimes' => 580, 'debut' => '2026-09-01'),
    array('code' => 'CANT', 'prix_centimes' => 620, 'debut' => '2027-01-01'),
    array('code' => 'GM', 'prix_centimes' => 185, 'debut' => '2026-09-01'),
);
$assert('tarif daté : veille du changement', psc_tariffs_at($grille, '2026-12-31')['CANT'], 580);
$assert('tarif daté : jour du changement', psc_tariffs_at($grille, '2027-01-01')['CANT'], 620);
$assert('tarif daté : avant toute la grille, première ligne', psc_tariffs_at($grille, '2020-01-01')['CANT'], 580);
$assert('tarif daté : codes sans ligne absents', array_key_exists('FORF', psc_tariffs_at($grille, '2027-01-01')), false);
$assert('tarif daté : ordre des lignes indifférent', psc_tariffs_at(array_reverse($grille), '2027-02-01'), array('GM' => 185, 'CANT' => 620));

$periodes = array(array('debut' => '2026-10-15', 'fin' => null));
$assert('période : veille', psc_period_contains($periodes, '2026-10-14'), false);
$assert('période : premier jour', psc_period_contains($periodes, '2026-10-15'), true);
$assert('période bornée : dernier jour inclus', psc_period_contains(array(array('debut' => '2026-10-01', 'fin' => '2026-10-31')), '2026-10-31'), true);
$assert('période bornée : lendemain exclu', psc_period_contains(array(array('debut' => '2026-10-01', 'fin' => '2026-10-31')), '2026-11-01'), false);
$assert('périodes : activer', psc_periods_apply(array(), true, '2026-10-15'), array(array('debut' => '2026-10-15', 'fin' => null)));
$assert('périodes : lever coupe la veille', psc_periods_apply($periodes, false, '2026-11-02'), array(array('debut' => '2026-10-15', 'fin' => '2026-11-01')));
$assert('périodes : réactiver le lendemain fusionne', psc_periods_apply(array(array('debut' => '2026-10-15', 'fin' => '2026-11-01')), true, '2026-11-02'), array(array('debut' => '2026-10-15', 'fin' => null)));
$assert('périodes : réactiver plus tard, deux périodes', psc_periods_apply(array(array('debut' => '2026-10-15', 'fin' => '2026-11-01')), true, '2027-01-04'), array(array('debut' => '2026-10-15', 'fin' => '2026-11-01'), array('debut' => '2027-01-04', 'fin' => null)));
$assert('périodes : activer déjà actif, inchangé', psc_periods_apply($periodes, true, '2026-12-01'), $periodes);
$assert('périodes : lever avant le début efface la période future', psc_periods_apply($periodes, false, '2026-10-01'), array());
$assert('périodes : le passé n\'est jamais réécrit', psc_periods_apply(array(array('debut' => '2026-09-01', 'fin' => '2026-09-30')), false, '2026-10-15'), array(array('debut' => '2026-09-01', 'fin' => '2026-09-30')));

// Plafond du forfait comparé aux tarifs DU JOUR (ancienne option en test unitaire).
$GLOBALS['psc_test_options']['psc_service_prices'] = array('FORF' => 11.70);
$assert('facturation datée : le plafond lit les tarifs du jour', psc_billing_services(array('GM' => true, 'CANT' => true, 'GS' => true), false, null, '2027-01-01'), array('FORF'));
unset($GLOBALS['psc_test_options']);

/* Calcul en centimes (P1-16) : les instantanés des factures déjà émises
 * doivent rester identiques octet pour octet. Ancienne formule (flottants
 * arrondis) contre nouvelle (centimes entiers), pour tout prix jusqu'à
 * 50,00 € et toute quantité jusqu'à 25 : même JSON. */
$ecarts = 0;
for ($c = 0; $c <= 5000; $c++) {
    $ancien_prix = round((float) ($c / 100), 2);
    if (json_encode($ancien_prix) !== json_encode($c / 100.0)) $ecarts++;
    for ($n = 1; $n <= 25; $n++) {
        if (json_encode(round($ancien_prix * $n, 2)) !== json_encode(($c * $n) / 100.0)) $ecarts++;
    }
}
$assert('centimes : instantanés identiques à l\'ancien calcul (prix et totaux de ligne)', $ecarts, 0);
$assert('centimes : un tarif rond reste un flottant', is_float(psc_billing_tariffs('2030-01-01')['FSR']['price']), true);
$assert('centimes : le tarif porte aussi ses centimes entiers', psc_billing_tariffs('2030-01-01')['FSR']['centimes'], 900);

/* Versions des règlements (P2-14) : empreinte du texte et du PDF. */
require_once __DIR__ . '/../../includes/helpers/reglements.php';
$assert('version : même texte, même empreinte', psc_document_version_hash('<p>A</p>'), psc_document_version_hash('<p>A</p>', null));
$assert('version : texte modifié, autre empreinte', psc_document_version_hash('<p>A</p>') !== psc_document_version_hash('<p>B</p>'), true);
$assert('version : PDF ajouté, autre empreinte', psc_document_version_hash('<p>A</p>') !== psc_document_version_hash('<p>A</p>', str_repeat('a', 64)), true);

/* Contrats d'une journée (P3-01) : une table de décision partagée avec
 * bin/verify-channel-contracts.php — présence, repas fourni, facturation.
 * Rejouée avec les tarifs par défaut (FSR plus cher que ses créneaux) puis
 * avec un FSR sous ses créneaux, pour couvrir les deux branches du plafond. */
$contrats = require __DIR__ . '/contrats-journee.php';
foreach (array('tarifs par défaut' => null, 'FSR à 6,00' => array('FSR' => 6.00)) as $tarifs_label => $tarifs) {
    if ($tarifs) $GLOBALS['psc_test_options']['psc_service_prices'] = $tarifs;
    $tar = psc_billing_tariffs();
    foreach ($contrats as $label => $row) {
        $assert("contrat présence : $label", psc_day_slots($row['jour']), $row['presence']);
        $assert("contrat repas : $label", psc_day_meal($row['jour']), $row['repas']);
        $sum = 0.0;
        foreach ($row['unites'] as $code) $sum += $tar[$code]['price'];
        $attendu = ($row['complete'] && $tar[$row['complete']]['price'] <= $sum + 0.0001) ? array($row['complete']) : $row['unites'];
        $assert("contrat facturation ($tarifs_label) : $label", psc_billing_services($row['jour'], $row['sans_repas']), $attendu);
    }
    unset($GLOBALS['psc_test_options']);
}
/* Effectifs du calendrier (ANN-13) : la présence par créneau, forfait compris. */
$assert('effectifs : forfait, midi sans repas et garderies comptés par créneau',
    psc_slot_counts(array(
        array('FORF' => true, 'GM' => true, 'CANT' => true, 'GS' => true),
        array('GM' => true, 'MSR' => true, 'GS' => true),
        array('CANT' => true),
        array(),
    )),
    array('GM' => 2, 'CANT' => 2, 'MSR' => 1, 'GS' => 2));
$assert('effectifs : aucun enfant, aucun créneau', psc_slot_counts(array()), array('GM' => 0, 'CANT' => 0, 'MSR' => 0, 'GS' => 0));

/* Enfant sorti (ANN-03) : rien après le jour de la sortie, sauf réinscription à l'année de la date. */
$psc_sortie = array('sortie' => '2027-01-15', 'inscrit' => array(8 => true));
$assert('sortie : jamais sorti, rien de fermé', psc_after_exit(array('sortie' => null, 'inscrit' => array()), 7, '2027-03-01'), false);
$assert('sortie : le jour même reste déclaré', psc_after_exit($psc_sortie, 7, '2027-01-15'), false);
$assert('sortie : la veille reste déclarée', psc_after_exit($psc_sortie, 7, '2027-01-14'), false);
$assert('sortie : le lendemain est fermé', psc_after_exit($psc_sortie, 7, '2027-01-16'), true);
$assert('sortie : hors de toute année, fermé', psc_after_exit($psc_sortie, null, '2027-07-20'), true);
$assert('sortie : réinscrit à l’année suivante, déclaré de nouveau', psc_after_exit($psc_sortie, 8, '2027-09-02'), false);

$assert('contrat : la table couvre les deux forfaits',count(array_filter(array_column($contrats, 'complete'))) >= 2 && in_array('FSR', array_column($contrats, 'complete'), true), true);

/* ---------------------------------------------------------------- */
/* planning.php — écritures d'une correction de la mairie (RES-01)    */
/* ---------------------------------------------------------------- */
$psc_jour = function (array $coches, array $fermes = array()) {
    $out = array();
    foreach (array('GM', 'CANT', 'GS', 'MSR', 'FORF') as $s) {
        $out[$s] = array('explicit' => in_array($s, $coches, true), 'closed' => in_array($s, $fermes, true));
    }
    return array(7 => array('2026-12-14' => $out));
};
$psc_soumis = function (array $coches) {
    $out = array();
    foreach ($coches as $s) $out['7|2026-12-14|' . $s] = true;
    return $out;
};
$assert('correction : jour au forfait enregistré sans changement, aucune écriture',
    psc_correction_writes($psc_jour(array('FORF')), $psc_soumis(array('FORF'))), array());
$assert('correction : unités remplacées par le forfait, forfait écrit puis unités couvertes',
    psc_correction_writes($psc_jour(array('GM', 'CANT', 'GS')), $psc_soumis(array('FORF'))),
    array(array(7, '2026-12-14', 'FORF', true), array(7, '2026-12-14', 'GM', true),
          array(7, '2026-12-14', 'CANT', true), array(7, '2026-12-14', 'GS', true)));
$assert('correction : forfait remplacé par la cantine, forfait écrit avant l’unité',
    psc_correction_writes($psc_jour(array('FORF')), $psc_soumis(array('CANT'))),
    array(array(7, '2026-12-14', 'FORF', false), array(7, '2026-12-14', 'CANT', true)));
$assert('correction : unité décochée sur un jour déjà au forfait, retrait écrit',
    psc_correction_writes($psc_jour(array('FORF', 'CANT')), $psc_soumis(array('FORF'))),
    array(array(7, '2026-12-14', 'CANT', false)));
$assert('correction : case fermée ignorée',
    psc_correction_writes($psc_jour(array('GS'), array('GS')), $psc_soumis(array())), array());

/* ---------------------------------------------------------------- */
/* session.php — époques de session (révocation persistante, P1-05)   */
/* ---------------------------------------------------------------- */
$GLOBALS['psc_test_options'] = array();
$assert('session : époque initiale à 0 pour un foyer inconnu', psc_session_epoch(42), 0);
psc_bump_session_epoch(42);
$assert('session : premier bump -> époque 1', psc_session_epoch(42), 1);
psc_bump_session_epoch(42);
$assert('session : second bump -> époque 2 (cumul)', psc_session_epoch(42), 2);
$assert('session : un autre foyer reste à 0', psc_session_epoch(43), 0);
psc_bump_session_epoch(0);
$assert('session : bump sur id invalide -> aucun effet', psc_session_epoch(0), 0);
psc_bump_session_epoch(42);
$assert('session : les bumps du foyer A n\'affectent pas le foyer B', psc_session_epoch(43), 0);
unset($GLOBALS['psc_test_options']);

/* ---------------------------------------------------------------- */
/* ods.php — classeur OpenDocument (export prélèvements SEPA)         */
/* ---------------------------------------------------------------- */
$assert('ods : mimetype OpenDocument Spreadsheet', psc_ods_mimetype(), 'application/vnd.oasis.opendocument.spreadsheet');
$assert('ods : manifeste liste content.xml', strpos(psc_ods_manifest_xml(), 'content.xml') !== false, true);

$xml = psc_ods_content_xml('Prélèvements', array('Titulaire', 'Montant (€)'), array(
    array("Famille D'Argent", array('float' => 58.5)),
    array('Ligne <spéciale> & "quotée"', null),
    array('Sur deux lignes', ''),
));

$assert('ods : cellule numérique typée avec 2 décimales', strpos($xml, 'office:value-type="float" office:value="58.50"') !== false, true);
$assert('ods : apostrophe échappée (ENT_XML1/ENT_QUOTES)', strpos($xml, 'Famille D&apos;Argent') !== false, true);
$assert('ods : chevrons et esperluette échappés', strpos($xml, 'Ligne &lt;spéciale&gt; &amp; &quot;quotée&quot;') !== false, true);
$assert('ods : cellule vide -> table:table-cell nue', strpos($xml, '<table:table-cell/>') !== false, true);
$assert('ods : nom de feuille échappé', strpos($xml, 'table:name="Prélèvements"') !== false, true);
$assert('ods : racine document-content présente', strpos($xml, '<office:document-content') !== false, true);
$xml_lb = psc_ods_content_xml('Feuille', array('H'), array(array("ligne1\nligne2")));
$assert('ods : retour à la ligne -> text:line-break', strpos($xml_lb, '<text:line-break/>') !== false, true);
// SIN-02 : un caractère de contrôle saisi par une famille ne casse plus le XML.
$assert('ods : caractères de contrôle retirés', psc_ods_escape_text("Dup\x01ont\x0b\x1fé\tX"), "Duponté\tX");
$assert('ods : UTF-8 invalide -> vide', psc_ods_escape_text("Andr\xC3"), '');
$xml_ctrl = psc_ods_content_xml('Feuille', array('H'), array(array("Dup\x01ont\x0bX")));
$psc_dom = new DOMDocument();
$assert('ods : content.xml bien formé malgré une saisie de contrôle', @$psc_dom->loadXML($xml_ctrl), true);

/* ---------------------------------------------------------------- */
/* pdf.php — logos bornés (jamais sous le bloc d'adresse)             */
/* ---------------------------------------------------------------- */
// Texte des factures et mandats : ISO-8859-1, translittéré au besoin.
$assert('pdf : accents en ISO-8859-1', psc_pdf_text('Écoles été'), "\xC9coles \xE9t\xE9");
// Logo paysage : toute la largeur, hauteur proportionnelle.
list($lw, $lh) = psc_logo_fit_dimensions(600, 200, 35, 25);
$assert('logo paysage : largeur = max', $lw, 35.0);
$assert('logo paysage : hauteur proportionnelle', $lh, round(35 * 200 / 600, 2));

// Logo portrait (blason) : toute la hauteur, JAMAIS plus bas que la boîte.
list($pw2, $ph2) = psc_logo_fit_dimensions(200, 1200, 35, 25);
$assert('logo portrait : hauteur = max (bornée)', $ph2, 25.0);
$assert('logo portrait : largeur réduite', $pw2, round(25 * 200 / 1200, 2));

// Logo carré : tient dans les deux bornes.
list($sw, $sh) = psc_logo_fit_dimensions(500, 500, 35, 25);
$assert('logo carré : hauteur = max, largeur proportionnelle', array($sw, $sh), array(25.0, 25.0));

// Image indéterminable : la boîte entière (bornée par construction).
$assert('logo indéterminable : boîte entière', psc_logo_fit_dimensions(0, 0, 35, 25), array(35.0, 25.0));

// Logos que FPDF refuserait (exception qui ferait échouer chaque facture).
$psc_png = function ($depth, $interlace) {
    $ihdr = 'IHDR' . pack('NNCCCCC', 4, 4, $depth, 2, 0, 0, $interlace);
    return "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr)) . pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
};
$psc_tmp = sys_get_temp_dir() . '/psc-unit-' . getmypid();
@mkdir($psc_tmp);
file_put_contents("$psc_tmp/ok.png", $psc_png(8, 0));
file_put_contents("$psc_tmp/entrelace.png", $psc_png(8, 1));
file_put_contents("$psc_tmp/16bits.png", $psc_png(16, 0));
file_put_contents("$psc_tmp/faux.jpg", $psc_png(8, 0));
$assert('logo PNG 8 bits non entrelacé : accepté', psc_pdf_image_supported("$psc_tmp/ok.png"), true);
$assert('logo PNG entrelacé : ignoré', psc_pdf_image_supported("$psc_tmp/entrelace.png"), false);
$assert('logo PNG 16 bits : ignoré', psc_pdf_image_supported("$psc_tmp/16bits.png"), false);
$assert('logo dont le contenu contredit l’extension : ignoré', psc_pdf_image_supported("$psc_tmp/faux.jpg"), false);
$assert('logo absent : ignoré', psc_pdf_image_supported("$psc_tmp/absent.png"), false);
$assert('répertoire : ignoré', psc_pdf_image_supported($psc_tmp), false);
array_map('unlink', glob("$psc_tmp/*"));
@rmdir($psc_tmp);

/* ---------------------------------------------------------------- */
/* audit.php — journal d'audit : rédaction et chaînage d'intégrité     */
/* ---------------------------------------------------------------- */
// Dépend de psc_mask_iban() (banking.php, déjà chargé ci-dessus).
require __DIR__ . '/../../includes/helpers/audit.php';
require __DIR__ . '/audit-redaction.php';

// Dates relatives au jour du site (COH-09) : décalage en jours calendaires.
$assert('psc_today_plus(7) : une semaine après psc_today()', psc_today_plus(7), gmdate('Y-m-d', strtotime(psc_today() . ' +7 days')));
$assert('psc_today_plus(-1) : la veille', psc_today_plus(-1), gmdate('Y-m-d', strtotime(psc_today() . ' -1 day')));

/* ---------------------------------------------------------------- */
/* templates/*.php — tableaux RGAA (critères 5.4, 5.6, 5.7)           */
/* ---------------------------------------------------------------- */

// Contrôle statique, sans WordPress : chaque tableau de données porte une
// légende (<caption>) en premier enfant, et chaque <th> déclare son scope.
// Les form-table (mise en page des formulaires WP admin) sont dispensées
// de légende, comme dans le cœur de WordPress ; leurs <th> restent
// scope="row". axe ne vérifie ni l'un ni l'autre : seul ce test le fait.
$psc_templates = glob(__DIR__ . '/../../templates/*.php');
$assert('templates : au moins un gabarit trouvé', count($psc_templates) > 0, true);
foreach ($psc_templates as $psc_tpl) {
    // Les blocs PHP sont neutralisés (en conservant leurs sauts de ligne) :
    // la fin d'un bloc dans un attribut fermerait sinon la balise <table
    // trop tôt.
    $psc_html = (string) preg_replace_callback('/<\\?php.*?\\?>/s', function ($m) {
        return str_repeat("\n", substr_count($m[0], "\n"));
    }, (string) file_get_contents($psc_tpl));
    $psc_name = basename($psc_tpl);
    if (preg_match_all('/<table\b([^>]*)>/', $psc_html, $psc_tables, PREG_OFFSET_CAPTURE)) {
        foreach ($psc_tables[0] as $psc_i => $psc_open) {
            if (strpos($psc_tables[1][$psc_i][0], 'form-table') !== false) continue;
            $psc_after = substr($psc_html, $psc_open[1] + strlen($psc_open[0]), 400);
            $psc_line  = substr_count($psc_html, "\n", 0, $psc_open[1]) + 1;
            $assert(
                "$psc_name:$psc_line : <caption> en premier enfant du tableau",
                (bool) preg_match('/^\s*<caption\b/', $psc_after),
                true
            );
        }
    }
    if (preg_match_all('/<th\b[^>]*>/', $psc_html, $psc_ths, PREG_OFFSET_CAPTURE)) {
        foreach ($psc_ths[0] as $psc_th) {
            if (strpos($psc_th[0], 'scope=') !== false) continue;
            $psc_line = substr_count($psc_html, "\n", 0, $psc_th[1]) + 1;
            $assert("$psc_name:$psc_line : <th> avec scope", $psc_th[0], '<th scope="…">');
        }
    }
}

/* ---------------------------------------------------------------- */
/* Codes de retour de l'espace famille : chacun a son message (FAM-02) */
/* ---------------------------------------------------------------- */

require __DIR__ . '/messages-portail.php';

/* ---------------------------------------------------------------- */
/* Destinataires des e-mails d'un foyer (COM-09)                      */
/* ---------------------------------------------------------------- */

require __DIR__ . '/family-emails.php';

/* ---------------------------------------------------------------- */
/* PDF : marqueurs actifs cherchés hors des données des flux (SFI-01) */
/* ---------------------------------------------------------------- */

require_once __DIR__ . '/../../includes/helpers/files.php';

// Ligne CSV des exports (RED-13) : point-virgule, guillemets doublés, une
// barre oblique inverse n'échappe rien (sans paramètre d'échappement).
$csv = fopen('php://memory', 'w+');
psc_csv_put($csv, array('C:\\dossier\\', 'dit "oui"', 'a;b'));
rewind($csv);
$assert('csv : format des exports', stream_get_contents($csv), "C:\\dossier\\;\"dit \"\"oui\"\"\";\"a;b\"\n");
fclose($csv);

$pdf_obj = function ($n, $dict, $data = null) {
    $out = "$n 0 obj\n<<" . $dict;
    if ($data === null) return $out . ">>\nendobj\n";
    return $out . ' /Length ' . strlen($data) . ">>\nstream\n" . $data . "\nendstream\nendobj\n";
};
$pdf_doc = function ($objs) { return "%PDF-1.4\n" . implode('', $objs) . "trailer\n<< /Root 1 0 R >>\n%%EOF\n"; };
$catalog = $pdf_obj(1, ' /Type /Catalog /Pages 2 0 R ');
$pdf_cases = array(
    'flux binaire contenant /JS par hasard'   => array($pdf_doc(array($catalog, $pdf_obj(3, ' /Filter /FlateDecode', "x\x9c/JS\xff/Launch\x00"))), false),
    'flux CRLF contenant /JavaScript'         => array($pdf_doc(array($catalog, str_replace(">>\nstream\n", ">>\r\nstream\r\n", $pdf_obj(3, '', "/JavaScript ")))), false),
    'action JavaScript en clair'              => array($pdf_doc(array($pdf_obj(1, ' /Type /Catalog /OpenAction << /S /JavaScript /JS (x) >> '))), true),
    'action dans le dictionnaire d’un flux'   => array($pdf_doc(array($catalog, $pdf_obj(3, ' /AA << /O << /S /Launch >> >>', 'abc'))), true),
    'marqueur après un flux'                  => array($pdf_doc(array($pdf_obj(3, '', 'abc'), $pdf_obj(1, ' /Names << /EmbeddedFile 9 0 R >> '))), true),
    '/Length indirect : flux examiné'         => array($pdf_doc(array("3 0 obj\n<< /Length 4 0 R >>\nstream\n/JS \nendstream\nendobj\n")), true),
    '/Length faux : flux examiné'             => array($pdf_doc(array("3 0 obj\n<< /Length 2 >>\nstream\n/JS \nendstream\nendobj\n")), true),
    'endstream anticipé : flux examiné'       => array($pdf_doc(array("3 0 obj\n<< /Length 26 >>\nstream\nendstream\n/OpenAction /JS \nendstream\nendobj\n")), true),
    'faux flux dans une chaîne : examiné'     => array($pdf_doc(array("3 0 obj\n<< /Length 18 /T (>>\nstream\n) /JS (x) (\nendstream) >>\nendobj\n")), true),
    'faux flux après un commentaire : examiné' => array($pdf_doc(array("3 0 obj\n<< /Length 6 % >>\nstream\n/JS (\nendstream\nendobj\n")), true),
    'sans aucun flux ni marqueur'             => array($pdf_doc(array($catalog)), false),
    // SFI-03 : noms encodés #xx, décodés par les lecteurs.
    'JavaScript en nom encodé #xx'            => array($pdf_doc(array($pdf_obj(1, ' /Type /Catalog /OpenAction << /S /#4AavaScript /#4AS (x) >> '))), true),
    'Launch en nom encodé #xx'                => array($pdf_doc(array($pdf_obj(1, ' /Type /Catalog /OpenAction << /S /L#61unch /F (x) >> '))), true),
    'EmbeddedFile en nom encodé #xx'          => array($pdf_doc(array($pdf_obj(1, ' /Names << /Embedded#46ile 9 0 R >> '))), true),
    '# dans une chaîne, sans nom actif'       => array($pdf_doc(array($pdf_obj(1, ' /Type /Catalog /Title (Police #4AS) '))), false),
);
foreach ($pdf_cases as $label => list($body, $expected)) {
    $checks++;
    if (psc_pdf_declares_active_content($body) !== $expected) {
        $failures[] = "psc_pdf_declares_active_content : $label (attendu " . var_export($expected, true) . ')';
    }
}
// Un flux aléatoire de 2 Mo ne fait plus refuser le document.
mt_srand(20261211);
$noise = '';
for ($i = 0; $i < 2 * 1024 * 1024; $i++) $noise .= chr(mt_rand(0, 255));
$noise = str_replace('endstream', 'endstreaX', $noise);
$checks++;
if (psc_pdf_declares_active_content($pdf_doc(array($catalog, $pdf_obj(3, ' /Filter /FlateDecode', $noise))))) {
    $failures[] = 'psc_pdf_declares_active_content : flux aléatoire de 2 Mo refusé';
}

/* ---------------------------------------------------------------- */
/* montants.php — montants lisibles au format des factures (RED-15)    */
/* ---------------------------------------------------------------- */

// Mêmes cas que tests/unit/montants-browser.cjs : le portail écrit le
// montant en PHP au chargement, puis en JS après chaque clic.
$psc_montants = json_decode((string) file_get_contents(__DIR__ . '/montants-cases.json'), true);
$assert('montants : cas partagés lus', is_array($psc_montants) && count($psc_montants['cases']) > 0, true);
foreach ($psc_montants['cases'] as $psc_case) {
    $assert('montants : ' . var_export($psc_case[0], true), psc_format_euros($psc_case[0]), $psc_case[1]);
}

/* ---------------------------------------------------------------- */
/* Situation de paiement d'une facture (FAC-03, FAC-07, CPT-05)        */
/* ---------------------------------------------------------------- */

require_once __DIR__ . '/../../includes/class-psc-invoices.php';
$pay = function (array $row) {
    return Psc_Invoices::payment_status((object) array_merge(array(
        'mode_paiement' => 'autre', 'total' => '50.00', 'payment_received_at' => null,
        'payment_received_amount' => null, 'sepa_exported_at' => null,
    ), $row));
};
$assert('paiement : chèque non pointé, tout est dû', $pay(array()), array('cents' => 5000, 'paid' => 0, 'due' => 5000, 'received' => null, 'ecart' => 0));
$assert('paiement : chèque pointé au total, soldé', $pay(array('payment_received_at' => '2026-10-05 10:00:00', 'payment_received_amount' => '50.00')), array('cents' => 5000, 'paid' => 5000, 'due' => 0, 'received' => 5000, 'ecart' => 0));
$assert('paiement : pointé à 50 €, rectifié à 80 €, 30 € dus', $pay(array('total' => '80.00', 'payment_received_at' => '2026-10-05 10:00:00', 'payment_received_amount' => '50.00')), array('cents' => 8000, 'paid' => 5000, 'due' => 3000, 'received' => 5000, 'ecart' => 3000));
$assert('paiement : pointé à 50 €, rectifié à 0 €, trop-perçu', $pay(array('total' => '0.00', 'payment_received_at' => '2026-10-05 10:00:00', 'payment_received_amount' => '50.00')), array('cents' => 0, 'paid' => 0, 'due' => 0, 'received' => 5000, 'ecart' => -5000));
$assert('paiement : pointé à 50 €, rectifié à 20 €, trop-perçu de 30 €', $pay(array('total' => '20.00', 'payment_received_at' => '2026-10-05 10:00:00', 'payment_received_amount' => '50.00')), array('cents' => 2000, 'paid' => 2000, 'due' => 0, 'received' => 5000, 'ecart' => -3000));
$assert('paiement : pointage sans montant (avant 4.26.0), total reçu', $pay(array('payment_received_at' => '2026-10-05 10:00:00')), array('cents' => 5000, 'paid' => 5000, 'due' => 0, 'received' => 5000, 'ecart' => 0));
$assert('paiement : prélèvement non exporté, dû', $pay(array('mode_paiement' => 'prelevement')), array('cents' => 5000, 'paid' => 0, 'due' => 5000, 'received' => null, 'ecart' => 0));
$assert('paiement : prélèvement à 0 €, soldé sans export', $pay(array('mode_paiement' => 'prelevement', 'total' => '0.00')), array('cents' => 0, 'paid' => 0, 'due' => 0, 'received' => null, 'ecart' => 0));
$assert('paiement : prélèvement exporté, payé', $pay(array('mode_paiement' => 'prelevement', 'sepa_exported_at' => '2026-11-01 09:00:00')), array('cents' => 5000, 'paid' => 5000, 'due' => 0, 'received' => null, 'ecart' => 0));
$assert('paiement : facture à 0 €, soldée', $pay(array('total' => '0.00')), array('cents' => 0, 'paid' => 0, 'due' => 0, 'received' => null, 'ecart' => 0));

// Cellule de prix du PDF (RED-15) : la chaîne de psc_format_euros(),
// transcrite en CP1252 — U+00A0 en 0xA0, € en 0x80.
$psc_price_cell = new ReflectionMethod('Psc_Invoices', 'price_cell');
$psc_price_cell->setAccessible(true);
$assert('PDF : montant au format des factures, en CP1252', $psc_price_cell->invoke(null, 1234.5), "1\xA0234,50\xA0\x80");
$assert('PDF : petit montant', $psc_price_cell->invoke(null, '9.00'), "9,00\xA0\x80");

/* ---------------------------------------------------------------- */
/* FPDF — définitions de polices livrées (SLI-06)                     */
/* ---------------------------------------------------------------- */

// AddFont() charge famille + style + '.json' : chaque fichier doit porter
// ce nom-là et se décoder, sinon SetFont() lève une exception.
$psc_fonts = glob(__DIR__ . '/../../includes/fpdf/font/*.json');
$assert('polices FPDF : Helvetica livrée', in_array('helvetica.json', array_map('basename', $psc_fonts), true), true);
foreach ($psc_fonts as $psc_font) {
    $psc_def = json_decode((string) file_get_contents($psc_font), true);
    $assert(basename($psc_font) . ' : nom famille + style attendu', (bool) preg_match('/^(courier|helvetica|times|symbol|zapfdingbats)(b|i|bi)?\.json$/', basename($psc_font)), true);
    $assert(basename($psc_font) . ' : définition JSON avec un nom', is_array($psc_def) && !empty($psc_def['name']), true);
}

/* ---------------------------------------------------------------- */
/* mu-plugins — garde d'accès direct en première instruction (SLI-07) */
/* ---------------------------------------------------------------- */

foreach (glob(__DIR__ . '/../../mu-plugins/*.php') as $psc_mu) {
    $psc_code = '';
    foreach (token_get_all((string) file_get_contents($psc_mu)) as $psc_tok) {
        if (is_array($psc_tok) && in_array($psc_tok[0], array(T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT, T_WHITESPACE), true)) continue;
        $psc_code .= is_array($psc_tok) ? $psc_tok[1] : $psc_tok;
        if (strlen($psc_code) >= 32) break;
    }
    $assert('mu-plugins/' . basename($psc_mu) . ' : garde ABSPATH en tête', strpos($psc_code, "if(!defined('ABSPATH'))exit;") === 0, true);
}

/* ---------------------------------------------------------------- */
/* Paquet — chaque dossier livré porte un index.php (SLI-11)          */
/* ---------------------------------------------------------------- */

// Mêmes dossiers que le cp de release.yml : sur un serveur qui liste les
// répertoires, un index.php vide évite d'exposer les noms de fichiers.
$psc_root = realpath(__DIR__ . '/../..');
$psc_shipped = array($psc_root);
foreach (array('includes', 'templates', 'assets', 'languages') as $psc_top) {
    $psc_shipped[] = $psc_root . '/' . $psc_top;
    $psc_it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($psc_root . '/' . $psc_top, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($psc_it as $psc_entry) {
        if ($psc_entry->isDir()) $psc_shipped[] = $psc_entry->getPathname();
    }
}
foreach ($psc_shipped as $psc_dir) {
    $assert('index.php présent : ' . (substr($psc_dir, strlen($psc_root)) ?: '/'), is_file($psc_dir . '/index.php'), true);
}

/* ---------------------------------------------------------------- */
/* uninstall.php — l'emplacement privé par défaut est purgé (SDO-12)  */
/* ---------------------------------------------------------------- */

preg_match('~\$dir = (dirname\(rtrim\(ABSPATH[^;]*\)) \. \'/psc-private\';~', (string) file_get_contents(__DIR__ . '/../../includes/helpers/files.php'), $psc_default_dir);
$assert('désinstallation : emplacement privé par défaut repéré dans psc_private_dir()', isset($psc_default_dir[1]), true);
$assert('désinstallation : emplacement privé par défaut parmi les cibles', isset($psc_default_dir[1]) && strpos((string) file_get_contents(__DIR__ . '/../../uninstall.php'), $psc_default_dir[1] . " . '/psc-private',") !== false, true);

/* ---------------------------------------------------------------- */
/* core.php — confirmation dans un attribut onclick (SIN-01)          */
/* ---------------------------------------------------------------- */

require_once __DIR__ . '/../../includes/helpers/core.php';

$psc_onclick = psc_confirm_onclick("Retirer &#92;'+alert(1));// <b>\"x\"</b> ?");
// Seuls les guillemets qui délimitent la chaîne JSON subsistent ; esc_attr() les encode.
$assert('confirm onclick : aucun caractère réinterprétable dans la chaîne', (bool) preg_match('/[&<>\'"]/', substr($psc_onclick, strlen('return confirm("'), -3)), false);
$assert('confirm onclick : message restitué tel quel', json_decode(substr($psc_onclick, strlen('return confirm('), -2)), "Retirer &#92;'+alert(1));// <b>\"x\"</b> ?");
$assert('confirm onclick : UTF-8 invalide sans erreur', strpos(psc_confirm_onclick("Andr\xC3"), 'return confirm("Andr') === 0, true);

/* ---------------------------------------------------------------- */
/* Année de rentrée d'une date — une seule règle (COH-11)            */
/* ---------------------------------------------------------------- */

// Août appartient à l'année qui commence : même seuil pour la clé d'une
// année et l'année de rentrée courante (psc_rentree_year() s'y fie).
require_once __DIR__ . '/../../includes/class-psc-school-year.php';
foreach (array(
    '2026-07-31' => 2025,
    '2026-08-01' => 2026,
    '2026-08-31' => 2026,
    '2026-09-01' => 2026,
    '2027-01-15' => 2026,
    '2027-07-06' => 2026,
    'pas-une-date' => 0,
) as $psc_d => $psc_y) {
    $assert("rentrée du $psc_d", Psc_School_Year::rentree_year($psc_d), $psc_y);
}

/* ---------------------------------------------------------------- */
/* Écran des intervenants — durée de vie d'une session (SAU-10)       */
/* ---------------------------------------------------------------- */

require_once __DIR__ . '/../../includes/class-psc-sidscm.php';

$psc_now = 1765000000;
$assert('session intervenant : 8 h sans action après le déverrouillage', Psc_Sidscm::session_remaining(array('opened_at' => $psc_now), $psc_now), 8 * 3600);
$assert('session intervenant : bornée à 12 h depuis le déverrouillage', Psc_Sidscm::session_remaining(array('opened_at' => $psc_now - 11 * 3600), $psc_now), 3600);
$assert('session intervenant : échue à 12 h', Psc_Sidscm::session_remaining(array('opened_at' => $psc_now - 12 * 3600), $psc_now), 0);
$assert('session intervenant : échue au-delà de 12 h', Psc_Sidscm::session_remaining(array('opened_at' => $psc_now - 13 * 3600), $psc_now), 0);
$assert('session intervenant : sans instant d’ouverture, échue', Psc_Sidscm::session_remaining(array('id' => 'x', 'nom' => 'X'), $psc_now), 0);
$assert('session intervenant : ouverture dans le futur, échue', Psc_Sidscm::session_remaining(array('opened_at' => $psc_now + 60), $psc_now), 0);

/* Libellés des intervenants avant connexion : prénom et initiale (SDO-09) */
$assert('intervenants : prénom et initiale du nom', Psc_Sidscm::short_names(array('a' => 'Marie Dupont', 'b' => '  Jean-Pierre   martin ', 'c' => 'Camille')), array('a' => 'Marie D.', 'b' => 'Jean-Pierre M.', 'c' => 'Camille'));
$assert('intervenants : nom composé, initiale du premier mot', Psc_Sidscm::short_names(array('a' => 'Léa Éluard-Martin')), array('a' => 'Léa É.'));
$assert('intervenants : homonymes d’initiale départagés', Psc_Sidscm::short_names(array('a' => 'Marie Dupont', 'b' => 'Marie Durand', 'c' => 'Marie Lefèvre')), array('a' => 'Marie Dup.', 'b' => 'Marie Dur.', 'c' => 'Marie L.'));
$assert('intervenants : homonymes complets numérotés, sans le nom complet', Psc_Sidscm::short_names(array('a' => 'Marie Dupont', 'b' => 'Marie Dupont')), array('a' => 'Marie D.', 'b' => 'Marie D. (2)'));
$assert('intervenants : homonymes complets parmi d’autres', Psc_Sidscm::short_names(array('a' => 'Marie Dupont', 'b' => 'Marie Dupont', 'c' => 'Marie Durand')), array('a' => 'Marie Dup.', 'b' => 'Marie Dup. (2)', 'c' => 'Marie Dur.'));
$assert('intervenants : le nom complet n’apparaît jamais sans homonyme', Psc_Sidscm::short_names(array('x1' => 'Sophie Bernard', 'x2' => 'Paul Bernard')), array('x1' => 'Sophie B.', 'x2' => 'Paul B.'));

/* ---------------------------------------------------------------- */
/* after-response.php — e-mails repoussés après la réponse (SAU-02)   */
/* ---------------------------------------------------------------- */

require_once __DIR__ . '/../../includes/helpers/after-response.php';

$psc_trace = array();
psc_after_response(function () use (&$psc_trace) { $psc_trace[] = 'a'; });
psc_after_response(function () { throw new RuntimeException('échec simulé'); });
psc_after_response(function () use (&$psc_trace) {
    $psc_trace[] = 'b';
    // Une tâche ajoutée pendant l'exécution passe dans le même vidage.
    psc_after_response(function () use (&$psc_trace) { $psc_trace[] = 'c'; });
});
$assert('après réponse : rien n\'est exécuté à la mise en attente', $psc_trace, array());
$assert('après réponse : tâches en attente', psc_after_response_pending(), 3);
$psc_log = ini_set('error_log', '/dev/null');
$assert('après réponse : toutes exécutées, dans l\'ordre, malgré un échec', array(psc_after_response_run(), $psc_trace), array(4, array('a', 'b', 'c')));
ini_set('error_log', (string) $psc_log);
$assert('après réponse : file vidée', array(psc_after_response_pending(), psc_after_response_run()), array(0, 0));
$assert('après réponse : rien à clore en ligne de commande', psc_finish_response(), 'cli');

/* ---------------------------------------------------------------- */
/* Feuilles CSS — accolades équilibrées                               */
/* ---------------------------------------------------------------- */

// Une accolade orpheline invalide en silence le sélecteur suivant (CSS-02) :
// le navigateur l'absorbe sans erreur. Commentaires et chaînes neutralisés.
$psc_sheets = array_merge(
    glob(__DIR__ . '/../../assets/css/*.css'),
    glob(__DIR__ . '/../../theme/Archive/*.css'),
    glob(__DIR__ . '/../../theme/Archive/assets/css/*.css')
);
$assert('feuilles CSS : au moins une trouvée', count($psc_sheets) > 0, true);
foreach ($psc_sheets as $psc_sheet) {
    $psc_css = (string) preg_replace('#/\*.*?\*/|"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'#s', '', (string) file_get_contents($psc_sheet));
    $psc_depth = 0;
    $psc_negative = false;
    foreach (str_split($psc_css) as $psc_char) {
        if ($psc_char === '{') $psc_depth++;
        if ($psc_char === '}' && --$psc_depth < 0) $psc_negative = true;
    }
    $assert(basename($psc_sheet) . ' : accolades équilibrées', $psc_negative ? -1 : $psc_depth, 0);
}

/* ---------------------------------------------------------------- */

if ($failures) {
    foreach ($failures as $f) {
        echo "  ÉCHEC — $f\n";
    }
}
printf(
    "Tests unitaires des helpers purs : %d vérification(s), %d échec(s) (primitive : %s).\n",
    $checks,
    count($failures),
    $primitive
);
exit($failures ? 1 : 0);
