<?php
/**
 * Coordonnées bancaires : validation, masquage, référence de mandat.
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/banking-uk.php';

/** Source unique pour les contrôles PHP et navigateur. */
function psc_banking_rules() {
    static $rules = null;
    if ($rules === null) {
        $rules = array(
            'patterns' => json_decode(file_get_contents(__DIR__ . '/../data/iban-patterns.json'), true),
            'uk' => json_decode(file_get_contents(__DIR__ . '/../data/uk-modulus.json'), true),
            'sepa' => psc_sepa_countries(),
        );
    }
    return $rules;
}

/**
 * Pays de la zone SEPA : seuls leurs IBAN peuvent être prélevés ou
 * crédités par le fichier pain.008 (Psc_Sepa_Export). Les formulaires
 * refusent dès la saisie un IBAN structurellement valide hors de cette
 * zone, que l'export rejetterait ensuite pour tout le lot. Périmètre EPC
 * v8.0, incluant la Serbie (mai 2026) ; GB couvre les dépendances.
 *
 * @return string[]
 */
function psc_sepa_countries() {
    static $countries = null;
    if ($countries === null) {
        $countries = (array) json_decode((string) file_get_contents(__DIR__ . '/../data/sepa-countries.json'), true);
    }
    return $countries;
}

/** L'IBAN (déjà validé par psc_valid_iban()) relève-t-il de la zone SEPA ? */
function psc_iban_in_sepa_zone($iban) {
    return is_string($iban) && in_array(strtoupper(substr($iban, 0, 2)), psc_sepa_countries(), true);
}

function psc_banking_assets() {
    wp_enqueue_script('psc-banking', PSC_URL . 'assets/js/banking.js', array(), PSC_VERSION, true);
    wp_localize_script('psc-banking', 'PSC_BANK', psc_banking_rules());
}

/**
 * Valide un IBAN : pays et structure ISO 13616 + clé mod-97 + contrôles nationaux FR/GB.
 * Renvoie l'IBAN normalisé (majuscules, sans espaces) ou false.
 */
function psc_valid_iban($iban) {
    if (!is_string($iban) || strlen($iban) > 128) return false;
    // Espaces de présentation uniquement : ne jamais effacer ponctuation,
    // caractères de contrôle ou caractères invisibles pour « réparer » un IBAN.
    $iban = strtoupper(str_replace(array(' ', "\xc2\xa0", "\xe2\x80\xaf"), '', $iban));
    if (!preg_match('/\A[A-Z]{2}[0-9]{2}[A-Z0-9]+\z/', $iban)) return false;
    // Clé ISO 13616 = 98 - (reste modulo 97) : 00, 01 et 99 sont impossibles.
    $key = (int) substr($iban, 2, 2);
    if ($key < 2 || $key > 98) return false;
    $rules = psc_banking_rules();
    $country = substr($iban, 0, 2);
    if (!isset($rules['patterns'][$country])) return false;
    if (!preg_match('/\A' . $country . $rules['patterns'][$country] . '\z/', $iban)) return false;

    // Les 4 premiers caractères passent à la fin, les lettres deviennent
    // des chiffres (A=10 .. Z=35), puis on vérifie que le nombre obtenu
    // est congru à 1 modulo 97 (ISO 7064 MOD 97-10).
    $rearranged = substr($iban, 4) . substr($iban, 0, 4);
    $numeric = '';
    for ($i = 0; $i < strlen($rearranged); $i++) {
        $ch = $rearranged[$i];
        $numeric .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
    }

    // Modulo 97 par blocs : le nombre dépasse la capacité d'un int.
    $checksum = 0;
    foreach (str_split($numeric, 7) as $block) {
        $checksum = ((int) ((string) $checksum . $block)) % 97;
    }
    if ($checksum !== 1) return false;
    if ($country === 'FR' && !psc_valid_french_rib($iban)) return false;
    if ($country === 'GB' && !psc_valid_uk_account(substr($iban, 8, 6), substr($iban, 14, 8), $rules['uk'])) return false;
    return $iban;
}

/** Clé RIB : conversion nationale des lettres, distincte de celle de l’IBAN. */
function psc_valid_french_rib($iban) {
    $account = strtr(substr($iban, 14, 11), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', '12345678912345678923456789');
    $remainder = 0;
    foreach (str_split($account) as $digit) $remainder = ($remainder * 10 + (int) $digit) % 97;
    // Banque (5) | guichet (5) | compte (11) | clé (2) doit être divisible
    // par 97 ; 89, 15 et 3 valent 10^18, 10^13 et 10^2 modulo 97.
    $key = 97 - ((89 * (int) substr($iban, 4, 5) + 15 * (int) substr($iban, 9, 5) + 3 * $remainder) % 97);
    return $key === (int) substr($iban, 25, 2);
}

/**
 * Mandat de prélèvement saisi par une famille (demande d'inscription,
 * activation depuis « Mon profil ») : règlement accepté, titulaire,
 * IBAN de la zone SEPA, BIC, code postal contrôlé s'il est renseigné.
 *
 * @return array|WP_Error Clés titulaire, adresse, code_postal, ville, iban,
 *                        bic ; ou 'sepa_reglement_required', 'sepa_missing',
 *                        'bad_iban', 'bad_bic', 'bad_code_postal'.
 */
function psc_validate_sepa_input() {
    if (empty($_POST['sepa_reglement_accepted'])) {
        return new WP_Error('sepa_reglement_required');
    }
    $input = array(
        'titulaire'   => psc_post('sepa_titulaire'),
        'adresse'     => psc_post('sepa_adresse'),
        'code_postal' => psc_post('sepa_code_postal'),
        'ville'       => psc_post('sepa_ville'),
    );
    if ($input['titulaire'] === '') {
        return new WP_Error('sepa_missing');
    }
    $input['iban'] = psc_valid_iban(wp_unslash($_POST['sepa_iban'] ?? ''));
    if (!$input['iban'] || !psc_iban_in_sepa_zone($input['iban'])) {
        return new WP_Error('bad_iban');
    }
    $input['bic'] = psc_valid_bic(psc_post('sepa_bic'));
    if (!$input['bic']) {
        return new WP_Error('bad_bic');
    }
    // Facultatif mais contrôlé s'il est renseigné : même convention que le
    // téléphone du second parent.
    if ($input['code_postal'] !== '' && !psc_valid_postcode($input['code_postal'])) {
        return new WP_Error('bad_code_postal');
    }
    return $input;
}

/**
 * Valide un BIC/SWIFT : 8 caractères (siège) ou 11 (agence).
 * Renvoie le BIC normalisé (majuscules, sans espaces) ou false.
 */
function psc_valid_bic($bic) {
    $bic = strtoupper(preg_replace('/\s+/', '', (string) $bic));
    return preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic) ? $bic : false;
}

/**
 * IBAN partiellement masqué pour l'affichage admin (garde le pays et les
 * 4 derniers caractères) : réduit l'exposition d'une donnée bancaire dans
 * une liste consultée régulièrement.
 */
function psc_mask_iban($iban) {
    $iban = (string) $iban;
    $len = strlen($iban);
    if ($len <= 8) return $iban;
    return substr($iban, 0, 4) . ' •••• •••• ' . substr($iban, -4);
}

/**
 * IBAN en clair d'un enregistrement (famille ou demande), quel que soit son
 * mode de stockage. Point de lecture unique : tout accès direct à la colonne
 * sepa_iban doit passer par ici.
 */
function psc_read_iban($record) {
    if (!$record) return '';
    $raw = is_object($record) ? ($record->sepa_iban ?? '') : ($record['sepa_iban'] ?? '');
    return (string) psc_decrypt($raw);
}

/**
 * Référence unique de mandat (RUM), dérivée de l'id de la demande —
 * stable et unique sans écriture supplémentaire. Utilisée à la fois
 * pour le PDF envoyé à la soumission (Psc_Requests::submit_store_and_notify())
 * et pour le compte famille créé à l'approbation
 * (Psc_Requests::approve_parent_fields()),
 * afin qu'un même formulaire ait toujours la même RUM.
 */
function psc_sepa_mandate_ref($request_id) {
    return 'RUM' . str_pad((string) (int) $request_id, 8, '0', STR_PAD_LEFT);
}

/** Référence distincte pour un mandat créé depuis le profil d'un foyer. */
function psc_parent_sepa_mandate_ref($parent_id) {
    return 'RUMP' . str_pad((string) (int) $parent_id, 8, '0', STR_PAD_LEFT);
}
