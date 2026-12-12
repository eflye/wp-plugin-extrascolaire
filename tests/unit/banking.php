<?php
// Jeux SWIFT, VocaLink et régressions des saisies françaises.
foreach (json_decode(file_get_contents(__DIR__ . '/iban-cases.json'), true) as $case) {
    $assert($case['label'], psc_valid_iban($case['value']) !== false, $case['valid']);
}
foreach (array(null, false, 123, array('FR7630006000011234567890189'), new stdClass()) as $value) {
    $assert('IBAN : type non textuel refusé', psc_valid_iban($value), false);
}

// Zone SEPA : seule source des formulaires et de l'export pain.008.
$assert('zone SEPA : IBAN français', psc_iban_in_sepa_zone('FR7630006000011234567890189'), true);
$assert('zone SEPA : IBAN britannique', psc_iban_in_sepa_zone('GB82WEST12345698765432'), true);
$assert('zone SEPA : IBAN tunisien valide mais hors zone', psc_iban_in_sepa_zone('TN5910006035183598478831'), false);
$assert('zone SEPA : IBAN brésilien valide mais hors zone', psc_iban_in_sepa_zone('BR1800360305000010009795493C1'), false);
$assert('zone SEPA : valeur non textuelle', psc_iban_in_sepa_zone(false), false);
$assert('zone SEPA : règles du navigateur', in_array('FR', psc_banking_rules()['sepa'], true) && !in_array('TR', psc_banking_rules()['sepa'], true), true);
