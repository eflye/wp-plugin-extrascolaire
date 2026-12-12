<?php
/**
 * Lecture et validation des entrées d'une requête HTTP.
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Récupère et nettoie une valeur de $_POST.
 * wp_unslash() est indispensable : WordPress applique addslashes() sur les
 * superglobales, sans quoi "O'Brien" est enregistré "O\'Brien".
 */
function psc_post($key, $default = '') {
    if (!isset($_POST[$key]) || !is_scalar($_POST[$key])) return $default;
    return sanitize_text_field(wp_unslash($_POST[$key]));
}

/** Lecture d'une chaîne de requête, en rejetant les tableaux. */
function psc_get($key, $default = '') {
    if (!isset($_GET[$key]) || !is_string($_GET[$key])) return $default;
    return sanitize_text_field(wp_unslash($_GET[$key]));
}

/**
 * Entier positif de la requête. Un tableau (« id[]=x ») renvoie la valeur
 * par défaut : absint() le convertirait en 1 et viserait l'enregistrement
 * n° 1.
 */
function psc_get_int($key, $default = 0) {
    return isset($_GET[$key]) && is_scalar($_GET[$key]) ? absint($_GET[$key]) : $default;
}

function psc_post_int($key, $default = 0) {
    return isset($_POST[$key]) && is_scalar($_POST[$key]) ? absint($_POST[$key]) : $default;
}

/**
 * Valide strictement une date au format Y-m-d.
 * Empêche à la fois les injections et les erreurs fatales de DateTime.
 */
function psc_valid_date($date) {
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        return false;
    }
    $year = (int) substr($date, 0, 4);
    if ($year < 2000 || $year > 2100) {
        return false;
    }
    return $date;
}

/**
 * Valide un mois au format AAAA-MM (mois 01 à 12, années 2000 à 2100,
 * comme psc_valid_date()). Renvoie le mois ou false.
 */
function psc_valid_month($month) {
    if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        return false;
    }
    return psc_valid_date($month . '-01') ? $month : false;
}

/**
 * Valide strictement un horodatage au format MySQL Y-m-d H:i:s. Utilisé
 * pour relire un consentement (ex : allergie alimentaire) stocké dans une
 * source non fiable (children_json d'une demande) sans jamais faire
 * confiance à une chaîne arbitraire.
 */
function psc_valid_mysql_datetime($value) {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
        return null;
    }
    $d = DateTime::createFromFormat('Y-m-d H:i:s', $value);
    if (!$d || $d->format('Y-m-d H:i:s') !== $value) {
        return null;
    }
    $year = (int) substr($value, 0, 4);
    if ($year < 2000 || $year > 2100) {
        return null;
    }
    return $value;
}

/**
 * Valide un numéro de téléphone FRANÇAIS : mobile ou fixe, avec
 * séparateurs (espaces, points, tirets, parenthèses) ou indicatif
 * (+33 / 00 33). Renvoie le numéro normalisé (chiffres seuls) ou false.
 * N'est jamais appelée sur une valeur vide : le champ reste facultatif,
 * c'est à l'appelant de ne valider que si une valeur a été saisie.
 */
function psc_valid_phone($phone) {
    $digits = preg_replace('/[\s.\-()]/', '', (string) $phone);
    return preg_match('/^(?:(?:\+|00)33|0)[1-9]\d{8}$/', $digits) ? $digits : false;
}

/**
 * Coordonnées du titulaire exigées quand la famille enregistre son profil
 * (mêmes champs que la demande d'inscription, téléphone excepté).
 *
 * @param array $values Valeurs saisies, indexées par les clés ci-dessous.
 * @return string[] Clés absentes ou vides, dans l'ordre du formulaire.
 */
function psc_profile_missing_fields(array $values) {
    $missing = array();
    foreach (array('prenom', 'nom', 'adresse', 'code_postal', 'ville') as $key) {
        if (trim((string) ($values[$key] ?? '')) === '') $missing[] = $key;
    }
    return $missing;
}

/**
 * Clé d'identité d'une personne autorisée : prénom et nom sans casse ni
 * espaces de bord, téléphone normalisé. Deux fiches de même clé désignent
 * la même personne (dédoublonnage de l'ajout foyer et de la reprise de la
 * fratrie).
 */
function psc_pickup_person_key($prenom, $nom, $telephone) {
    $phone = psc_valid_phone($telephone);
    return mb_strtolower(trim((string) $prenom)) . '|' . mb_strtolower(trim((string) $nom)) . '|'
        . ($phone !== false ? $phone : trim((string) $telephone));
}

/**
 * Valide un code postal français (5 chiffres) : métropole, DOM-TOM et
 * Monaco (980xx). Booléen, à la différence des validateurs qui
 * renvoient une valeur : il n'y a rien à normaliser.
 * N'est jamais appelée sur une valeur vide : même convention que
 * psc_valid_phone().
 */
function psc_valid_postcode($cp) {
    return (bool) preg_match('/^\d{5}$/', (string) $cp);
}

/**
 * Fiche d'un enfant saisie par une famille (demande publique, ajout ou
 * correction depuis le portail) : seule règle de complétude. Prénom, nom
 * et date de naissance cohérente sont obligatoires, la classe aussi quand
 * le formulaire la propose ($classe non null), contrôlée contre
 * Psc_School_Years::classe_options().
 *
 * @return array|string Champs assainis (prenom, nom, date_naissance, classe),
 *                      ou 'child_incomplete' / 'child_bad_birthdate'.
 */
function psc_validate_child_identity($prenom, $nom, $naissance, $classe = null) {
    $prenom = trim((string) $prenom);
    $nom    = trim((string) $nom);
    $date   = psc_valid_date((string) $naissance);
    $valid_classe = $classe === null ? null : Psc_School_Years::valid_classe($classe);
    if ($prenom === '' || $nom === '' || !$date || $valid_classe === '') {
        return 'child_incomplete';
    }
    if (!psc_valid_child_birthdate($date)) {
        return 'child_bad_birthdate';
    }
    return array(
        'prenom'         => mb_substr($prenom, 0, 190),
        'nom'            => mb_substr($nom, 0, 190),
        'date_naissance' => $date,
        'classe'         => $valid_classe,
    );
}

/**
 * Motif natif HTML5 (attribut pattern) des téléphones français : accepte
 * exactement ce qu'accepte psc_valid_phone() (espaces, points, tirets et
 * parenthèses n'importe où ; 0, +33 ou 0033 en tête). Les navigateurs
 * compilent pattern avec le drapeau v, où tiret et parenthèses doivent
 * être échappés dans une classe ; le motif reste valide avec le drapeau u.
 * Ne s'applique qu'aux champs non vides — sans effet sur un champ
 * facultatif laissé vide.
 */
function psc_tel_pattern() {
    $sep = '[ .\(\)\-]*';
    return $sep . '(?:\+' . $sep . '3' . $sep . '3|0' . $sep . '0' . $sep . '3' . $sep . '3|0)'
        . $sep . '[1-9](?:' . $sep . '[0-9]){8}' . $sep;
}

/**
 * Coupure d'âge enfant (attribut max des input type="date" côté client) :
 * le 1er septembre de l'année en cours moins 3 ans — même règle que
 * psc_valid_child_birthdate(), cf. son docblock pour la logique d'été.
 */
function psc_child_birthdate_max() {
    return (new DateTime(substr(psc_today(), 0, 4) . '-09-01'))->modify('-3 years')->format('Y-m-d');
}

/**
 * Analyse strictement une date Y-m-d (aller-retour DateTime) sans le
 * plancher d'année de psc_valid_date() : une date de naissance légitime
 * précède souvent 2000 (un parent peut avoir 45 ans).
 */
function psc_parse_birthdate($date) {
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        return false;
    }
    return $d;
}

/**
 * Naissance d'un ENFANT : jamais dans le futur, et au moins 3 ans au
 * 1er septembre de l'année en cours — c'est la date de référence des
 * inscriptions, y compris pendant l'été : une famille qui s'inscrit en
 * juillet pour la rentrée doit pouvoir déclarer un enfant qui fêtera
 * ses 3 ans fin août. Renvoie la date Y-m-d ou false.
 */
function psc_valid_child_birthdate($date) {
    $d = psc_parse_birthdate($date);
    if (!$d) return false;
    $cutoff = new DateTime(substr(psc_today(), 0, 4) . '-09-01');
    $cutoff->modify('-3 years');
    return $d->format('Y-m-d') <= $cutoff->format('Y-m-d') ? $d->format('Y-m-d') : false;
}

/**
 * Naissance d'un ADULTE (parent, second parent, personne autorisée) :
 * jamais dans le futur, au moins 18 ans aujourd'hui. Non câblée à ce
 * jour (aucun champ naissance adulte dans le plugin) — prête pour le
 * jour où un tel champ apparaît. Renvoie la date Y-m-d ou false.
 */
function psc_valid_adult_birthdate($date) {
    $d = psc_parse_birthdate($date);
    if (!$d) return false;
    $cutoff = new DateTime(psc_today());
    $cutoff->modify('-18 years');
    return $d->format('Y-m-d') <= $cutoff->format('Y-m-d') ? $d->format('Y-m-d') : false;
}
