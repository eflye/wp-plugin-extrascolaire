<?php
if (!defined('ABSPATH')) exit;

/**
 * Gestion des modèles d'e-mails personnalisables.
 *
 * Chaque modèle possède un sujet et un corps (texte brut avec variables
 * {{placeholder}}). Le rendu HTML (layout, boutons, tableaux) est assuré
 * par Psc_Mailer ; seul le texte rédactionnel est ici personnalisable.
 */
class Psc_Email_Templates {

    const OPTION = 'psc_email_templates';

    /**
     * Définitions par défaut de tous les modèles.
     * 'vars' : liste des {{placeholders}} disponibles pour le rédacteur.
     * 'note' : ce qui est ajouté automatiquement (non modifiable).
     */
    public static function defaults() {
        return array(
            'login_link' => array(
                'label'   => __('Lien de connexion', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Votre lien d\'accès aux inscriptions périscolaires', 'periscolaire-registration'),
                'body'    => __("Voici votre lien d'accès au formulaire d'inscription périscolaire. Cliquez sur le bouton ci-dessous pour vous connecter.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{minutes}}'),
                'note'    => __('Le bouton de connexion et la durée de validité sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'login_approved' => array(
                'label'   => __('Compte activé (après approbation)', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Votre accès aux inscriptions périscolaires est activé', 'periscolaire-registration'),
                'body'    => __("Votre demande d'inscription a été validée par la mairie. Vous pouvez dès maintenant accéder à votre espace et planifier vos inscriptions.", 'periscolaire-registration'),
                'vars'    => array('{{site}}'),
                'note'    => __('Le bouton d\'accès est ajouté automatiquement.', 'periscolaire-registration'),
            ),
            'email_change_old' => array(
                'label'   => __('Changement d\'adresse e-mail — avis à l\'ancienne adresse', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Demande de changement de votre adresse de connexion', 'periscolaire-registration'),
                'body'    => __("Une demande de changement de l'adresse de connexion de votre espace famille vient d'être faite depuis votre espace. La nouvelle adresse demandée est : {{nouvelle_adresse}}.\n\nVotre adresse actuelle reste active tant que la nouvelle n'a pas été confirmée.\n\nSi vous n'êtes pas à l'origine de cette demande, annulez-la avec le bouton ci-dessous, puis contactez la mairie.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{nouvelle_adresse}}'),
                'note'    => __('Envoyé à l\'ANCIENNE adresse lors d\'un changement d\'e-mail. Le bouton d\'annulation de la demande est ajouté automatiquement.', 'periscolaire-registration'),
            ),
            'day_closed' => array(
                'label'   => __('Fermeture du service (jour ou période)', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Fermeture du service périscolaire {{periode}}', 'periscolaire-registration'),
                'body'    => __("La mairie a fermé le service périscolaire {{periode}} ({{motif}}). Il n'y a ni périscolaire ni cantine ces jours-là.\n\nLes inscriptions de votre famille sur cette période sont retirées et ne seront pas facturées.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{periode}}', '{{motif}}'),
                'note'    => __('Un seul e-mail par famille et par fermeture. La liste des inscriptions retirées (jour, enfant, prestation) et le bouton vers le planning sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'email_change' => array(
                'label'   => __('Changement d\'adresse e-mail — confirmation à la nouvelle adresse', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Confirmez votre nouvelle adresse e-mail', 'periscolaire-registration'),
                'body'    => __("Vous avez demandé à utiliser {{nouvelle_adresse}} comme nouvelle adresse de connexion à votre espace famille.\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre adresse actuelle reste inchangée et pleinement fonctionnelle.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{nouvelle_adresse}}', '{{jours}}'),
                'note'    => __('Le bouton de confirmation et la durée de validité du lien sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'sepa_enabled' => array(
                'label'   => __('Prélèvement automatique activé', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Prélèvement automatique activé', 'periscolaire-registration'),
                'body'    => __('Votre mode de paiement est désormais le prélèvement automatique SEPA.', 'periscolaire-registration'),
                'vars'    => array('{{site}}'),
                'note'    => __('Le mandat SEPA à signer est joint et signalé automatiquement.', 'periscolaire-registration'),
            ),
            'recap_mairie' => array(
                'label'   => __('Planning validé — copie à la mairie', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Planning validé — {{children}}', 'periscolaire-registration'),
                'body'    => __('Une famille vient de valider son planning. Le récapitulatif qu\'elle a reçu figure ci-dessous.', 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{children}}', '{{annee}}'),
                'note'    => __('Envoyé à la mairie si « Copie à la mairie » est cochée dans Réglages. L\'adresse de la famille, les enfants et la copie du récapitulatif sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'admin_correction' => array(
                'label'   => __('Planning corrigé par la mairie', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Votre planning périscolaire a été mis à jour — {{annee}}', 'periscolaire-registration'),
                'body'    => __("Le reste de l'année suit le rythme habituel déjà déclaré. Vous pouvez consulter votre planning complet depuis votre espace famille.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{annee}}'),
                'note'    => __('Le tableau des modifications (ajouts et retraits) et le bouton vers le planning sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'service_closed' => array(
                'label'   => __('Fermeture d\'une prestation', 'periscolaire-registration'),
                'subject' => __('[{{site}}] {{prestation}} fermée le {{date}}', 'periscolaire-registration'),
                'body'    => __('La mairie vient de fermer {{prestation}} le {{date}} ({{motif}}).', 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{prestation}}', '{{date}}', '{{motif}}'),
                'note'    => __('La liste des enfants concernés, la mention « pas facturée » et le bouton vers le planning sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'forfait_downgraded' => array(
                'label'   => __('Forfait journée modifié (prestation fermée)', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Forfait journée modifié le {{date}}', 'periscolaire-registration'),
                'body'    => __("La mairie a fermé {{prestation}} le {{date}}. Ce jour-là, le forfait journée ne s'applique pas : chaque prestation qui reste à votre enfant est facturée à son tarif.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{prestation}}', '{{date}}'),
                'note'    => __('Les prestations maintenues pour chaque enfant et le bouton vers le planning sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'cantine_cancelled' => array(
                'label'   => __('Cantine annulée pour une classe', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Cantine annulée le {{date}} ({{classe}})', 'periscolaire-registration'),
                'body'    => __("La cantine est annulée le {{date}} pour la classe {{classe}}.\nMotif : {{motif}}", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{date}}', '{{classe}}', '{{motif}}'),
                'note'    => __('La liste des enfants concernés, la mention « pas facturée » et le bouton vers le planning sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'absence_cancelled' => array(
                'label'   => __('Absence signalée par une famille (mairie)', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Absence signalée : {{child}} le {{date}}', 'periscolaire-registration'),
                'body'    => __('Une famille a signalé une absence depuis son espace.', 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{child}}', '{{date}}'),
                'note'    => __('Envoyé à la mairie. La famille, l\'enfant, le jour, les prestations annulées et le lien vers la liste des enfants sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'recap' => array(
                'label'   => __('Récapitulatif du planning', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Votre planning périscolaire — {{annee}}', 'periscolaire-registration'),
                'body'    => __("Voici le récapitulatif de vos déclarations pour l'année scolaire : {{annee}}.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{annee}}'),
                'note'    => __('Le rythme habituel de chaque enfant, les écarts à venir, l\'estimation annuelle et le lien de modification sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'food_allergy' => array(
                'label'   => __('Signalement alimentation — échange à prévoir', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Échange à prévoir sur l’alimentation — {{child}}', 'periscolaire-registration'),
                'body'    => __("La famille de {{child}} demande un échange oral avec le service périscolaire au sujet de l'alimentation. Merci de la contacter ; si nécessaire, activez ensuite le statut « cantine sans repas ». Aucun détail médical n'est transmis par cet e-mail.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{child}}'),
                'note'    => __('Le nom de l’enfant, sa classe et les coordonnées de la famille sont ajoutés automatiquement. Aucun détail médical n’est saisi par la famille.', 'periscolaire-registration'),
            ),
            'reinscription_retrait' => array(
                'label'   => __('Réinscription retirée par la famille', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Réinscription retirée — {{children}} ({{annee}})', 'periscolaire-registration'),
                'body'    => __("La famille a modifié sa réinscription pour l'année {{annee}} : {{children}} n'y est plus inscrit(e). La classe et le justificatif d'assurance déposés pour cette année ont été retirés.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{children}}', '{{annee}}'),
                'note'    => __('Envoyé à la mairie. Les coordonnées de la famille et le lien vers la liste des enfants sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'request_verify' => array(
                'label'   => __('Vérification de demande d\'inscription', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Confirmez votre demande d\'inscription périscolaire', 'periscolaire-registration'),
                'body'    => __("Une demande d'inscription au service périscolaire vient d'être déposée avec cette adresse e-mail.\n\nPour la transmettre à la mairie, confirmez votre adresse en cliquant sur le bouton ci-dessous.", 'periscolaire-registration'),
                'vars'    => array('{{site}}'),
                'note'    => __('Le bouton de confirmation et la durée de validité sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'assurance_rejected' => array(
                'label'   => __('Justificatif d\'assurance refusé', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Justificatif d\'assurance à remplacer — {{child}}', 'periscolaire-registration'),
                'body'    => __("La mairie n'a pas pu accepter le justificatif d'assurance scolaire déposé pour {{child}} pour l'année {{annee}}.\n\nDéposez un nouveau justificatif depuis « Mes enfants » dans votre espace famille. Les inscriptions de {{child}} restent bloquées jusqu'à son acceptation.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{child}}', '{{annee}}'),
                'note'    => __('Envoyé au titulaire du foyer quand la mairie refuse un justificatif (jamais à une famille désactivée). Le motif du refus et le bouton vers « Mes enfants » sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'request_rejected' => array(
                'label'   => __('Rejet de demande d\'inscription', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Suite à votre demande d\'inscription périscolaire', 'periscolaire-registration'),
                'body'    => __("Votre demande d'inscription au service périscolaire n'a pas pu être validée en l'état.\n\nPour toute précision, contactez directement la mairie.", 'periscolaire-registration'),
                'vars'    => array('{{site}}'),
                'note'    => __('Le motif de rejet est ajouté automatiquement s\'il est renseigné.', 'periscolaire-registration'),
            ),
            'notify_mairie' => array(
                'label'   => __('Notification mairie (nouvelle demande)', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Nouvelle demande d\'inscription périscolaire', 'periscolaire-registration'),
                'body'    => __("Une nouvelle demande d'inscription vient d'être confirmée et attend votre validation.", 'periscolaire-registration'),
                'vars'    => array('{{site}}'),
                'note'    => __('Les coordonnées de la famille, la liste des enfants et le lien vers le backoffice sont ajoutés automatiquement.', 'periscolaire-registration'),
            ),
            'weekly_menu' => array(
                'label'   => __('Menu de cantine hebdomadaire', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Menu de la cantine — semaine du {{semaine}}', 'periscolaire-registration'),
                'body'    => __("Voici le menu de la cantine pour la semaine du {{semaine}}.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{semaine}}'),
                'note'    => __('Le détail des repas jour par jour est ajouté automatiquement.', 'periscolaire-registration'),
            ),
            'supplier_order' => array(
                'label'   => __('Commande fournisseur (cantine & goûters)', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Commande cantine & goûters — semaine du {{semaine}} ({{total}} repas)', 'periscolaire-registration'),
                'body'    => __("Merci de prévoir les quantités suivantes, par jour de service. Chaque enfant inscrit au déjeuner compte pour un seul des trois types de repas.", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{semaine}}', '{{total}}', '{{gouters}}', '{{standard}}', '{{sans_porc}}', '{{vegetarien}}'),
                'note'    => __('Le tableau des quantités par jour est ajouté automatiquement.', 'periscolaire-registration'),
                // Pied de mail propre à cette commande (rendu sous le
                // tableau, séparé par un filet). Vide → aucun bloc rendu.
                'has_footer' => true,
                'footer'  => __('Service périscolaire — Montgeroult Courcelles', 'periscolaire-registration'),
            ),
            'menu_choices' => array(
                'label'   => __('Réponse au fournisseur (choix des menus)', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Choix des menus — {{periode}}', 'periscolaire-registration'),
                'body'    => __("Bonjour,\n\nVeuillez trouver ci-joint nos choix de menus pour la période du {{periode}}.\n\nCordialement,\n{{etablissement}}", 'periscolaire-registration'),
                'vars'    => array('{{site}}', '{{periode}}', '{{etablissement}}'),
                'note'    => __('Le fichier du fournisseur, rempli avec les choix de la mairie, est joint automatiquement.', 'periscolaire-registration'),
            ),
            'conversation_famille' => array(
                'label'   => __('Échange famille — nouveau message de la mairie', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Nouveau message de la mairie', 'periscolaire-registration'),
                'body'    => __('La mairie vous a répondu dans votre espace famille.', 'periscolaire-registration'),
                // Défaut antérieur à la 5.34.0 (cf. get_all()).
                'retired_bodies' => array("La mairie vous a répondu dans votre espace famille.\n\nAucun contenu n'est reproduit ici : consultez le message directement dans votre espace."),
                'vars'    => array('{{site}}'),
                'note'    => sprintf(
                    /* translators: %d: durée de validité du bouton, en heures. */
                    _n('Ajoutés automatiquement sous ce texte : le sujet et le texte des messages non lus (si « Texte des messages dans les e-mails » est coché dans Réglages ; jamais les pièces jointes), puis le bouton « Répondre dans mon espace famille » (« Voir l’échange » si l’échange est clos), qui connecte la famille pendant %d heure.', 'Ajoutés automatiquement sous ce texte : le sujet et le texte des messages non lus (si « Texte des messages dans les e-mails » est coché dans Réglages ; jamais les pièces jointes), puis le bouton « Répondre dans mon espace famille » (« Voir l’échange » si l’échange est clos), qui connecte la famille pendant %d heures.', max(1, (int) round(Psc_Login_Tokens::ttl() / HOUR_IN_SECONDS)), 'periscolaire-registration'),
                    max(1, (int) round(Psc_Login_Tokens::ttl() / HOUR_IN_SECONDS))
                ),
            ),
            'conversation_mairie' => array(
                'label'   => __('Échange famille — nouveau message d’une famille', 'periscolaire-registration'),
                'subject' => __('[{{site}}] Nouveau message d’une famille', 'periscolaire-registration'),
                'body'    => __("{{famille}} vient d'écrire dans un échange.", 'periscolaire-registration'),
                'retired_bodies' => array("{{famille}} vient d'écrire dans un échange.\n\nAucun contenu n'est reproduit ici : ouvrez la conversation dans le backoffice."),
                'vars'    => array('{{site}}', '{{famille}}'),
                'note'    => __('Ajoutés automatiquement sous ce texte : le sujet et le texte des messages non lus (si « Inclure le texte des messages » est coché dans Réglages ; jamais les pièces jointes), puis le bouton vers la conversation dans le backoffice.', 'periscolaire-registration'),
            ),
            'invoice' => array(
                'label'   => __('Envoi de facture', 'periscolaire-registration'),
                'subject' => __('Facture périscolaire — {{mois}}', 'periscolaire-registration'),
                'body'    => __("Veuillez trouver en pièce jointe votre facture de services périscolaires pour le mois de {{mois}}.\n\nPour toute question, n'hésitez pas à contacter le secrétariat de {{commune}}.", 'periscolaire-registration'),
                'vars'    => array('{{mois}}', '{{nom}}', '{{commune}}', '{{total}}'),
                'note'    => __('Le montant total est affiché dans un encadré. La facture PDF est jointe au message.', 'periscolaire-registration'),
            ),
        );
    }

    /**
     * Retourne tous les modèles, avec les valeurs personnalisées si elles existent.
     *
     * Une valeur enregistrée identique au défaut (aux fins de ligne près)
     * n'est pas une personnalisation : le défaut s'applique, et suivra donc
     * ses évolutions d'une version à l'autre. Il en va de même d'un corps
     * identique à un ancien défaut ('retired_bodies') : figé par un simple
     * enregistrement de la page, il masquerait le nouveau texte.
     */
    public static function get_all() {
        $defaults = self::defaults();
        $saved    = get_option(self::OPTION, array());
        if (!is_array($saved)) {
            $saved = array();
        }
        foreach ($defaults as $key => &$tpl) {
            $customized = false;
            $retired = isset($tpl['retired_bodies']) ? $tpl['retired_bodies'] : array();
            unset($tpl['retired_bodies']);
            foreach (array('subject', 'body') as $field) {
                if (!empty($saved[$key][$field]) && is_string($saved[$key][$field])
                    && self::normalize($saved[$key][$field]) !== $tpl[$field]
                    && !($field === 'body' && in_array(self::normalize($saved[$key][$field]), $retired, true))) {
                    $tpl[$field] = self::normalize($saved[$key][$field]);
                    $customized  = true;
                }
            }
            if (!empty($tpl['has_footer'])) {
                // Pied de mail : '' (vide personnalisé) est un état valide —
                // il supprime le bloc du rendu. Seule l'ABSENCE d'entrée
                // retombe sur le défaut.
                $footer_def = isset($tpl['footer']) ? $tpl['footer'] : '';
                if (isset($saved[$key]['footer']) && is_string($saved[$key]['footer'])
                    && self::normalize($saved[$key]['footer']) !== $footer_def) {
                    $tpl['footer'] = self::normalize($saved[$key]['footer']);
                    $customized    = true;
                }
            }
            $tpl['customized'] = $customized;
        }
        return $defaults;
    }

    /**
     * Fins de ligne unifiées : un navigateur soumet les zones de texte en
     * CRLF, les défauts sont en LF. Sans cela, enregistrer la page sans rien
     * modifier figeait les modèles de plusieurs lignes dans leur texte du
     * moment, masquant ensuite les nouveaux défauts.
     */
    private static function normalize($text) {
        return str_replace(array("\r\n", "\r"), "\n", (string) $text);
    }

    /**
     * Retourne un seul modèle (avec override éventuel).
     */
    public static function get($key) {
        $all = self::get_all();
        return isset($all[$key]) ? $all[$key] : null;
    }

    /**
     * Retourne le sujet interpolé avec les variables fournies.
     */
    public static function subject($key, $vars = array()) {
        $tpl = self::get($key);
        return $tpl ? self::interpolate($tpl['subject'], $vars) : '';
    }

    /**
     * Retourne le corps interpolé, converti en HTML (sauts de ligne → <br>).
     */
    public static function body_html($key, $vars = array()) {
        $tpl = self::get($key);
        if (!$tpl) {
            return '';
        }
        $text = self::interpolate($tpl['body'], $vars);
        // Échappement puis conversion des sauts de ligne.
        return nl2br(esc_html($text));
    }

    /**
     * Retourne le pied de mail interpolé (modèles qui en déclarent un),
     * converti en HTML — ou '' si le champ est vide : aucun bloc rendu,
     * pas de filet orphelin.
     */
    public static function footer_html($key, $vars = array()) {
        $tpl = self::get($key);
        if (!$tpl || empty($tpl['has_footer'])) {
            return '';
        }
        $text = isset($tpl['footer']) ? self::interpolate((string) $tpl['footer'], $vars) : '';
        $text = trim($text);
        return $text !== '' ? nl2br(esc_html($text)) : '';
    }

    /**
     * Sauvegarde tous les modèles envoyés depuis le formulaire admin. Seuls
     * les champs qui diffèrent du défaut sont stockés.
     */
    public static function save(array $input) {
        $defaults = self::defaults();
        $clean    = array();
        foreach ($defaults as $key => $def) {
            if (!isset($input[$key])) {
                continue;
            }
            $entry = array();
            foreach (array('subject', 'body') as $field) {
                if (!isset($input[$key][$field])) {
                    continue;
                }
                $value = $field === 'subject'
                    ? sanitize_text_field(wp_unslash($input[$key][$field]))
                    : self::normalize(sanitize_textarea_field(wp_unslash($input[$key][$field])));
                if ($value !== $def[$field]) {
                    $entry[$field] = $value;
                }
            }

            // Pied de mail (modèles qui en déclarent un) : '' est une valeur
            // personnalisée valide (supprime le bloc du rendu) — on la
            // stocke telle quelle, même vide, dès qu'elle diffère du défaut.
            if (!empty($def['has_footer']) && isset($input[$key]['footer'])) {
                $footer     = self::normalize(sanitize_textarea_field(wp_unslash($input[$key]['footer'])));
                $footer_def = isset($def['footer']) ? $def['footer'] : '';
                if ($footer !== $footer_def) {
                    $entry['footer'] = $footer;
                }
            }
            if ($entry) {
                $clean[$key] = $entry;
            }
        }
        update_option(self::OPTION, $clean);
    }

    /**
     * Remet un modèle (ou tous) aux valeurs par défaut.
     */
    public static function reset($key = null) {
        if ($key) {
            $saved = get_option(self::OPTION, array());
            unset($saved[$key]);
            update_option(self::OPTION, $saved);
        } else {
            delete_option(self::OPTION);
        }
    }

    /* ------------------------------------------------------------------ */

    private static function interpolate($text, array $vars) {
        foreach ($vars as $placeholder => $value) {
            $text = str_replace('{{' . $placeholder . '}}', (string) $value, $text);
        }
        return $text;
    }
}
