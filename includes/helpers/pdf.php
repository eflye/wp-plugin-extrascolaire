<?php
/**
 * PDF du plugin (FPDF) : document A4, encodage du texte, géométrie
 * d'insertion des images.
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * Dimensions DESSINÉES d'un logo : il tient dans la boîte max_w × max_h
 * en conservant strictement ses proportions.
 *
 * FPDF placé avec une largeur seule ($h = 0) dessine à hauteur
 * proportionnelle : un logo portrait (blason, armoiries) dépasse alors
 * largement la hauteur d'un en-tête et recouvre le bloc d'adresse de la
 * famille. Le ratio vient des pixels réels de l'image (getimagesize) —
 * seule leur PROPORTION compte, jamais leur définition.
 *
 * @param int    $w_px  Largeur en pixels de l'image source.
 * @param int    $h_px  Hauteur en pixels de l'image source.
 * @param float  $max_w Largeur maximale de la boîte, en mm.
 * @param float  $max_h Hauteur maximale de la boîte, en mm.
 * @return array{0:float,1:float} [largeur, hauteur] en mm.
 */
function psc_logo_fit_dimensions($w_px, $h_px, $max_w, $max_h) {
    $w_px = (float) $w_px;
    $h_px = (float) $h_px;
    if ($w_px <= 0 || $h_px <= 0) {
        // Image indéterminable : la boîte entière — mieux vaut un logo
        // carré légèrement déformé qu'un débordement imprévisible.
        return array((float) $max_w, (float) $max_h);
    }
    $h = min($max_h, $max_w * $h_px / $w_px);
    $w = $h * $w_px / $h_px;
    return array(round($w, 2), round($h, 2));
}

/**
 * FPDF saura-t-il dessiner cette image ? Il choisit son lecteur d'après
 * l'extension et lève une exception sur un PNG entrelacé ou en 16 bits,
 * un GIF sans GD ou un fichier dont le contenu ne correspond pas à
 * l'extension : une telle image ferait échouer chaque facture.
 *
 * @param mixed $path Chemin absolu de l'image (get_attached_file() peut rendre false).
 * @return bool
 */
function psc_pdf_image_supported($path) {
    if (!is_string($path) || $path === '' || !is_file($path) || !is_readable($path)) return false;
    $info = @getimagesize($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors
    if (!is_array($info) || empty($info[2])) return false;
    switch (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        case 'jpg':
        case 'jpeg':
            return $info[2] === IMAGETYPE_JPEG;
        case 'gif':
            return $info[2] === IMAGETYPE_GIF && function_exists('imagecreatefromgif') && function_exists('imagepng');
        case 'png':
            if ($info[2] !== IMAGETYPE_PNG) return false;
            // En-tête IHDR : profondeur (octet 24), compression (26),
            // filtre (27) et entrelacement (28).
            $head = @file_get_contents($path, false, null, 0, 29); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            if (!is_string($head) || strlen($head) < 29 || substr($head, 12, 4) !== 'IHDR') return false;
            return ord($head[24]) <= 8 && ord($head[26]) === 0 && ord($head[27]) === 0 && ord($head[28]) === 0;
    }
    return false;
}

/** Texte UTF-8 encodé pour FPDF (ISO-8859-1, caractères absents translittérés). */
function psc_pdf_text($str) {
    return iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string) $str);
}

/**
 * Document A4 portrait ouvert sur sa première page : marges latérales
 * données, 15 mm en haut, saut de page automatique à 20 mm du bas.
 *
 * @return FPDF
 */
function psc_pdf_a4_document($ml, $mr) {
    require_once PSC_PATH . 'includes/fpdf/fpdf.php';
    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetMargins($ml, 15, $mr);
    $pdf->SetAutoPageBreak(true, 20);
    $pdf->AddPage();
    return $pdf;
}
