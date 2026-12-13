<?php
/**
 * Plugin Name: Périscolaire - Inscriptions
 * Description: Formulaire d'inscription en ligne aux services périscolaires (garderie matin, cantine, garderie soir, forfait) avec backoffice de centralisation pour la mairie. Remplace le fichier calendrier rempli à la main.
 * Version: 5.49.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Mairie
 * License: GPLv2 or later
 * Text Domain: periscolaire-registration
 */

// Empêche l'exécution directe du fichier via son URL.
if (!defined('ABSPATH')) exit;

define('PSC_VERSION', '5.49.0');
define('PSC_PATH', plugin_dir_path(__FILE__));
define('PSC_URL', plugin_dir_url(__FILE__));
define('PSC_FILE', __FILE__);

require_once PSC_PATH . 'includes/helpers.php';
require_once PSC_PATH . 'includes/class-psc-installer.php';
require_once PSC_PATH . 'includes/class-psc-audit.php';
require_once PSC_PATH . 'includes/class-psc-privacy.php';
require_once PSC_PATH . 'includes/class-psc-mailer.php';
require_once PSC_PATH . 'includes/class-psc-assurances.php';
require_once PSC_PATH . 'includes/class-psc-parents.php';
require_once PSC_PATH . 'includes/class-psc-impersonation.php';
require_once PSC_PATH . 'includes/class-psc-requests.php';
require_once PSC_PATH . 'includes/class-psc-email-templates.php';
// Administration : un socle commun, un noyau (menu, tableau de bord) et
// une classe par domaine métier. Psc_Admin::init() déclare les siennes.
require_once PSC_PATH . 'includes/class-psc-admin-base.php';
require_once PSC_PATH . 'includes/class-psc-admin.php';
require_once PSC_PATH . 'includes/class-psc-admin-school-years.php';
require_once PSC_PATH . 'includes/class-psc-admin-familles.php';
require_once PSC_PATH . 'includes/class-psc-admin-assurances.php';
require_once PSC_PATH . 'includes/class-psc-admin-inscriptions.php';
require_once PSC_PATH . 'includes/class-psc-admin-cantine.php';
require_once PSC_PATH . 'includes/class-psc-admin-menu-propositions.php';
require_once PSC_PATH . 'includes/class-psc-admin-menu-notes.php';
require_once PSC_PATH . 'includes/class-psc-admin-menu-print.php';
require_once PSC_PATH . 'includes/class-psc-menu-affiche.php';
require_once PSC_PATH . 'includes/class-psc-admin-invoices.php';
require_once PSC_PATH . 'includes/class-psc-admin-config.php';
require_once PSC_PATH . 'includes/class-psc-admin-maintenance.php';
require_once PSC_PATH . 'includes/class-psc-admin-audit.php';
require_once PSC_PATH . 'includes/class-psc-admin-requests.php';
require_once PSC_PATH . 'includes/class-psc-invoices.php';
require_once PSC_PATH . 'includes/class-psc-sepa-export.php';
require_once PSC_PATH . 'includes/class-psc-sepa-mandate.php';
require_once PSC_PATH . 'includes/class-psc-menus.php';
require_once PSC_PATH . 'includes/class-psc-ooxml.php';
require_once PSC_PATH . 'includes/class-psc-menu-xlsx.php';
require_once PSC_PATH . 'includes/class-psc-menu-propositions.php';
require_once PSC_PATH . 'includes/class-psc-menu-docx.php';
require_once PSC_PATH . 'includes/class-psc-menu-notes.php';
require_once PSC_PATH . 'includes/class-psc-messages.php';
require_once PSC_PATH . 'includes/class-psc-messages-admin.php';
require_once PSC_PATH . 'includes/class-psc-messages-frontend.php';
require_once PSC_PATH . 'includes/class-psc-conversations.php';
require_once PSC_PATH . 'includes/class-psc-conversations-admin.php';
require_once PSC_PATH . 'includes/class-psc-supplier-orders.php';
require_once PSC_PATH . 'includes/class-psc-school-calendar.php';
require_once PSC_PATH . 'includes/class-psc-admin-calendar-v2.php';
require_once PSC_PATH . 'includes/class-psc-school-year.php';
require_once PSC_PATH . 'includes/class-psc-tarifs.php';
require_once PSC_PATH . 'includes/class-psc-sans-repas.php';
require_once PSC_PATH . 'includes/class-psc-document-versions.php';
require_once PSC_PATH . 'includes/class-psc-login-tokens.php';
require_once PSC_PATH . 'includes/class-psc-planning.php';
require_once PSC_PATH . 'includes/class-psc-school-years.php';
require_once PSC_PATH . 'includes/class-psc-retention.php';
require_once PSC_PATH . 'includes/class-psc-key-rotation.php';
require_once PSC_PATH . 'includes/class-psc-pickup-persons.php';
// Portail famille : même modèle que l'administration — un socle commun,
// un noyau (prise de contrôle de la page, shortcode, tableau de bord) et
// une classe par domaine métier. Psc_Frontend::init() déclare les siennes.
require_once PSC_PATH . 'includes/class-psc-frontend-base.php';
require_once PSC_PATH . 'includes/class-psc-frontend.php';
require_once PSC_PATH . 'includes/class-psc-conversations-frontend.php';
require_once PSC_PATH . 'includes/class-psc-frontend-inscriptions.php';
require_once PSC_PATH . 'includes/class-psc-frontend-enfants.php';
require_once PSC_PATH . 'includes/class-psc-frontend-documents.php';
require_once PSC_PATH . 'includes/class-psc-frontend-pickup.php';
require_once PSC_PATH . 'includes/class-psc-frontend-profil.php';
require_once PSC_PATH . 'includes/class-psc-frontend-reinscription.php';
require_once PSC_PATH . 'includes/class-psc-frontend-menus.php';
require_once PSC_PATH . 'includes/class-psc-sidscm.php';
require_once PSC_PATH . 'includes/class-psc-theme-toggle.php';
require_once PSC_PATH . 'includes/class-psc-espaces.php';
require_once PSC_PATH . 'includes/class-psc-envois.php';

register_activation_hook(__FILE__, function () {
    // mbstring et iconv servent aux factures, au mandat SEPA, aux menus et
    // à l'import du calendrier, sans repli : refuser l'activation plutôt
    // qu'une erreur fatale au premier usage.
    $psc_missing = array_keys(array_filter(array(
        'mbstring' => !function_exists('mb_strtolower'),
        'iconv'    => !function_exists('iconv'),
    )));
    if ($psc_missing) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(esc_html(sprintf(
            /* translators: %s: extensions PHP manquantes, séparées par des virgules */
            __('Périscolaire — Inscriptions requiert les extensions PHP suivantes, absentes de ce serveur : %s. Demandez à l’hébergeur de les activer, puis réactivez l’extension.', 'periscolaire-registration'),
            implode(', ', $psc_missing)
        )), '', array('back_link' => true));
    }
    Psc_Installer::activate();
    Psc_Requests::schedule_cleanup();
    Psc_Messages::ensure_crons();
    Psc_Impersonation::ensure_crons();
    Psc_Conversations::ensure_crons();
    Psc_Audit::ensure_crons();
    Psc_Retention::ensure_crons();
    Psc_Envois::ensure_crons();
});

register_deactivation_hook(__FILE__, 'psc_unschedule_all_crons');

add_action('plugins_loaded', function () {
    // Text Domain déclaré en en-tête : chargé ici pour que toutes les
    // chaînes enveloppées (__() / esc_html__()) soient traduisibles — les
    // fichiers .mo sont cherchés d'abord dans wp-content/languages/plugins/
    // (emplacement WordPress), puis dans languages/ de l'extension — qui
    // n'embarque que le catalogue source languages/*.pot (bin/make-pot.sh,
    // tenu à jour par la CI) ; une traduction compilée peut y être déposée.
    load_plugin_textdomain('periscolaire-registration', false, dirname(plugin_basename(PSC_FILE)) . '/languages');

    Psc_Installer::maybe_upgrade();
    Psc_Audit::init();
    Psc_Privacy::init();
    Psc_Admin::init();
    Psc_Admin_Audit::init();
    Psc_Admin_Maintenance::init();
    Psc_Admin_Calendar_V2::init();
    Psc_Impersonation::init();
    Psc_Retention::init();
    Psc_Login_Tokens::init();
    Psc_Parents::init();
    Psc_Requests::init();
    Psc_Messages_Admin::init();
    Psc_Messages_Frontend::init();
    Psc_Conversations_Admin::init();
    Psc_Conversations_Frontend::init();
    Psc_Frontend::init();
    Psc_Sidscm::init();
    Psc_Theme_Toggle::init();
    Psc_Espaces::init();
    Psc_Envois::init();
});
