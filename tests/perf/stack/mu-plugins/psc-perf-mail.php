<?php
/**
 * Stack de performance — aucun e-mail ne part : wp_mail() répond « envoyé »
 * sans rien transmettre (filtre pre_wp_mail). La stack n'a ni Mailpit ni
 * relais SMTP ; sans ce court-circuit, chaque envoi (récapitulatif du
 * planning, avis de fermeture, diffusion) échouerait après le délai de
 * PHPMailer et la mesure porterait ce délai au lieu du travail du plugin.
 *
 * Conséquence à garder en tête : le temps de transmission au relais
 * (OVH Exchange en production) n'est jamais mesuré ici.
 */

if (!defined('ABSPATH')) exit;
if (!defined('PSC_PERF_STACK') || !PSC_PERF_STACK) return;

add_filter('pre_wp_mail', '__return_true', 1);
