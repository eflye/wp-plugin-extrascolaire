<?php
if (!defined('ABSPATH')) exit;

class Psc_Mailer {

    /**
     * Exemplaire de la mairie d'un message envoyé aux familles par e-mail :
     * un seul par envoi, sans lien personnel de famille.
     *
     * @param int $familles Nombre de familles destinataires.
     */
    public static function send_family_message_copy($message, $familles) {
        $mairie = psc_mairie_email();
        if (!is_email($mairie)) return false;
        return self::send_family_message($message, (object) array('email' => $mairie, 'token' => ''), true, self::copy_note((int) $familles));
    }

    /** Encart qui ouvre l'exemplaire de la mairie d'un envoi général aux familles. */
    private static function copy_note($familles) {
        return self::info_box(esc_html(sprintf(
            /* translators: %d: nombre de familles destinataires. */
            _n('Exemplaire de la mairie : cet e-mail vient d’être envoyé à %d famille.', 'Exemplaire de la mairie : cet e-mail vient d’être envoyé à %d familles.', $familles, 'periscolaire-registration'),
            $familles
        )));
    }

    /**
     * @param bool   $test Sans lien personnel (essai, exemplaire de la mairie).
     * @param string $note HTML placé en tête du message (exemplaire de la mairie).
     */
    public static function send_family_message($message, $recipient, $test = false, $note = '') {
        $categories = Psc_Messages::get_categories();
        $category = isset($categories[$message->categorie]) ? $categories[$message->categorie] : $categories['information'];
        $plain = wp_strip_all_tags($message->corps, true);
        $excerpt = mb_strlen($plain) > 600 ? mb_substr($plain, 0, 597) . '…' : $plain;
        $url = $test ? Psc_Mailer::form_page_url() : add_query_arg(array('psc_msg' => (int) $message->id, 't' => $recipient->token), home_url('/'));
        $body = '<p style="display:inline-block;margin:0 0 18px;padding:4px 9px;background:' . esc_attr($category['bg']) . ';color:' . esc_attr($category['fg']) . ';font-size:11px;font-weight:bold;letter-spacing:.12em;text-transform:uppercase">' . esc_html($category['label']) . '</p>';
        $body = $note . $body;
        $body .= self::p($excerpt) . self::btn($url, __('Lire dans mon espace famille', 'periscolaire-registration'));
        if (!empty($message->piece_jointe_id)) {
            $attachment = wp_get_attachment_url((int) $message->piece_jointe_id);
            if ($attachment) $body .= self::info_box('<a href="' . esc_url($attachment) . '">' . esc_html(get_the_title((int) $message->piece_jointe_id) ?: basename(get_attached_file((int) $message->piece_jointe_id))) . '</a>');
        }
        $headers = array('Content-Type: text/html; charset=UTF-8', 'From: ' . self::site_name() . ' <' . get_option('admin_email') . '>');
        $reply = psc_mairie_email();
        if (is_email($reply)) $headers[] = 'Reply-To: ' . $reply;
        return wp_mail($recipient->email, $message->titre, self::layout($body, $message->titre, is_email($reply)), $headers);
    }

    /**
     * URL de la page famille (shortcode [periscolaire_form]) : page choisie
     * en Réglages, sinon détectée (psc_shortcode_page_id), sinon l'accueil.
     */
    public static function form_page_url() {
        $id = psc_shortcode_page_id('periscolaire_form', 'psc_form_page_id');
        return $id ? get_permalink($id) : home_url('/');
    }

    protected static function site_name() {
        return psc_emetteur_label();
    }

    /**
     * Enveloppe un fragment HTML dans le layout e-mail commun.
     *
     * @param bool $replies_reach_mairie Le pied annonce que les réponses
     *                                   parviennent à la mairie (Reply-To) au
     *                                   lieu de demander de ne pas répondre.
     */
    protected static function layout($body_html, $title = '', $replies_reach_mairie = false) {
        $site_name = self::site_name();
        ob_start();
        include PSC_PATH . 'templates/email/layout.php';
        return ob_get_clean();
    }

    /**
     * Envoi HTML avec repli texte brut dans les en-têtes.
     */
    protected static function send($to, $subject, $html, $attachments = array(), $extra_headers = array()) {
        $headers = array_merge(array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . self::site_name() . ' <' . get_option('admin_email') . '>',
        ), $extra_headers);
        return wp_mail($to, $subject, $html, $headers, $attachments);
    }

    /**
     * Avis de fermeture : un e-mail distinct par adresse du foyer
     * ($fam['emails'], cf. psc_family_emails(…, 'fermeture')), pour que
     * chaque parent ne voie que sa propre adresse. Réussi dès qu'une
     * adresse l'a accepté.
     */
    private static function send_to_family(array $fam, $subject, $html) {
        $emails = isset($fam['emails']) ? (array) $fam['emails'] : array($fam['email']);
        $sent = false;
        foreach ($emails as $email) {
            $sent = self::send($email, $subject, $html) || $sent;
        }
        return $sent;
    }

    /**
     * Envoi d'un fragment HTML dans le layout commun, avec l'en-tête From
     * du plugin : point d'envoi unique des modules qui composent leur
     * propre corps (facture, cf. Psc_Invoices::deliver()).
     *
     * @param string   $to
     * @param string   $subject
     * @param string   $body_html   Fragment déjà échappé.
     * @param string[] $attachments Chemins de pièces jointes.
     * @return bool
     */
    public static function send_html($to, $subject, $body_html, $attachments = array()) {
        return (bool) self::send($to, $subject, self::layout($body_html, $subject), $attachments);
    }

    /** Corps éditable d'un modèle, en paragraphe du layout commun. */
    protected static function intro($key, array $vars) {
        return '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">'
            . Psc_Email_Templates::body_html($key, $vars) . '</p>';
    }

    /** « A, B et C » : énumération traduisible (sans dépendre du paquet de langue de WordPress). */
    protected static function join_list(array $items) {
        $items = array_values($items);
        if (count($items) < 2) return (string) ($items[0] ?? '');
        $last = array_pop($items);
        /* translators: 1: éléments séparés par des virgules, 2: dernier élément. */
        return sprintf(__('%1$s et %2$s', 'periscolaire-registration'), implode(', ', $items), $last);
    }

    /** Libellé en gras suivi d'une valeur échappée, pour les encadrés. */
    protected static function field($label, $value_html) {
        return '<strong>' . esc_html($label) . '</strong> ' . $value_html;
    }

    /** Durée de validité « N jour(s) » du lien de confirmation, au pluriel correct. */
    protected static function validity_days_box($days, $extra_html = '') {
        return self::info_box(
            '<strong>' . esc_html(sprintf(
                /* translators: %d: nombre de jours de validité du lien. */
                _n('⏱ Ce lien est valable %d jour.', '⏱ Ce lien est valable %d jours.', $days, 'periscolaire-registration'),
                $days
            )) . '</strong>' . ($extra_html !== '' ? '<br>' . $extra_html : '')
        );
    }

    /* ------------------------------------------------------------------ */
    /* Styles réutilisables (inline CSS)                                   */
    /* ------------------------------------------------------------------ */

    protected static function btn($url, $label) {
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;">'
            . '<tr><td style="background-color:#E08A5F;padding:14px 32px;">'
            . '<a href="' . esc_url($url) . '" '
            . 'style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:12px;font-weight:bold;'
            . 'letter-spacing:0.06em;text-transform:uppercase;text-decoration:none;display:inline-block;">'
            . esc_html($label) . '</a>'
            . '</td></tr></table>';
    }

    protected static function info_box($html) {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0;">'
            . '<tr><td style="background-color:#F5E7DC;border:1px solid #E5DCC3;padding:16px 18px;'
            . 'font-family:Helvetica,Arial,sans-serif;font-size:14px;color:#1A1A1A;line-height:1.5;">'
            . $html . '</td></tr></table>';
    }

    /**
     * Même charte que info_box (pas de couleur d'alerte hors palette du
     * site) : seul un accent doré à gauche le distingue visuellement.
     */
    protected static function warning_box($html) {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0;">'
            . '<tr><td style="background-color:#F5E7DC;border:1px solid #E5DCC3;border-left:4px solid #E08A5F;'
            . 'padding:16px 18px 16px 14px;font-family:Helvetica,Arial,sans-serif;font-size:14px;color:#1A1A1A;line-height:1.5;">'
            . $html . '</td></tr></table>';
    }

    protected static function h2($text) {
        return '<h2 style="color:#24405C;font-family:Georgia,\'Times New Roman\',serif;font-weight:bold;font-size:17px;'
            . 'margin:0 0 14px;padding-bottom:8px;border-bottom:1px solid #E5DCC3;">' . esc_html($text) . '</h2>';
    }

    protected static function p($text, $style = '') {
        return '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;' . $style . '">'
            . nl2br(esc_html($text)) . '</p>';
    }

    /* ------------------------------------------------------------------ */
    /* Lien de connexion parent                                             */
    /* ------------------------------------------------------------------ */

    public static function send_login_link($to_email, $url, $context = 'login') {
        $site    = self::site_name();
        $minutes = (int) (psc_login_link_ttl() / MINUTE_IN_SECONDS);

        $tpl_key   = ($context === 'approved') ? 'login_approved' : 'login_link';
        $btn_label = ($context === 'approved') ? __('Accéder à mon espace', 'periscolaire-registration') : __('Me connecter', 'periscolaire-registration');
        $h2_label  = ($context === 'approved') ? __('Votre compte est activé ✓', 'periscolaire-registration') : __('Votre lien de connexion', 'periscolaire-registration');

        $subject = Psc_Email_Templates::subject($tpl_key, array('site' => $site));
        $intro   = Psc_Email_Templates::body_html($tpl_key, array('site' => $site, 'minutes' => $minutes));

        $body = self::h2($h2_label)
            . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>'
            . self::btn($url, $btn_label)
            . self::info_box(
                self::field(__('⏱ Durée de validité :', 'periscolaire-registration'), esc_html(sprintf(
                    /* translators: %d: durée de validité du lien, en minutes. */
                    _n('ce lien expire dans %d minute.', 'ce lien expire dans %d minutes.', $minutes, 'periscolaire-registration'),
                    $minutes
                )))
            )
            . self::p(__('Si vous n\'êtes pas à l\'origine de cette demande, vous pouvez ignorer ce message en toute sécurité.', 'periscolaire-registration'));

        return self::send($to_email, $subject, self::layout($body, $subject));
    }

    /**
     * Confirmation envoyée à la NOUVELLE adresse lors d'une demande de
     * changement d'e-mail depuis "Mon profil" (cf. Psc_Parents::request_email_change) —
     * l'ancienne adresse reste active tant que ce lien n'a pas été cliqué.
     */
    public static function send_email_change_confirmation($parent, $new_email, $url) {
        $site    = self::site_name();
        $days    = (int) round(psc_email_confirmation_ttl() / DAY_IN_SECONDS);
        $vars    = array('site' => $site, 'nouvelle_adresse' => $new_email, 'jours' => $days);
        $subject = Psc_Email_Templates::subject('email_change', $vars);

        $body = self::h2(__('Confirmez votre nouvelle adresse e-mail', 'periscolaire-registration'))
            . self::intro('email_change', $vars)
            . self::btn($url, __('Confirmer cette adresse', 'periscolaire-registration'))
            . self::validity_days_box($days);

        return self::send($new_email, $subject, self::layout($body, $subject));
    }

    /**
     * Avis envoyé à l'ANCIENNE adresse lors d'une demande de changement
     * d'e-mail (SEC-02) : le titulaire est prévenu et peut annuler la
     * demande tant qu'elle n'est pas confirmée. Le lien d'annulation est
     * construit et validé par l'appelant (Psc_Parents) ; ce message ne fait
     * que le transmettre. Texte éditable : modèle « email_change_old ».
     *
     * @param string $old_email  Adresse actuelle (destinataire).
     * @param string $new_email  Adresse demandée.
     * @param string $cancel_url Lien d'annulation de la demande.
     * @return bool Résultat de wp_mail().
     */
    public static function send_email_change_notice_old($old_email, $new_email, $cancel_url) {
        if (!is_email($old_email)) {
            return false;
        }
        $site    = self::site_name();
        $vars    = array('site' => $site, 'nouvelle_adresse' => $new_email);
        $subject = Psc_Email_Templates::subject('email_change_old', $vars);
        $intro   = Psc_Email_Templates::body_html('email_change_old', $vars);

        $body = self::h2(__('Changement d\'adresse de connexion demandé', 'periscolaire-registration'))
            . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>'
            . self::btn($cancel_url, __('Annuler cette demande', 'periscolaire-registration'));

        return self::send($old_email, $subject, self::layout($body, $subject));
    }

    /* ------------------------------------------------------------------ */
    /* Récapitulatif planning                                               */
    /* ------------------------------------------------------------------ */

    /**
     * « Valider et recevoir mon planning » : récapitulatif ANNUEL.
     * Contenu : rythme habituel de chaque enfant (la grille posée pour
     * l'année), écarts à venir (exceptions) et estimation annuelle — la
     * facturation étant mensuelle, l'estimation annuelle reste indicative.
     */
    public static function send_recap($parent, $year, $children, $summary, $patterns, $upcoming, $services) {
        $site    = self::site_name();
        $subject = Psc_Email_Templates::subject('recap', array('site' => $site, 'annee' => $year->year_key));
        $intro   = Psc_Email_Templates::body_html('recap', array('site' => $site, 'annee' => $year->year_key));
        $year_key = $year->year_key;

        /* translators: %s: année scolaire, ex. « 2026-2027 » */
        $body = self::h2(sprintf(__('Votre planning — année scolaire %s', 'periscolaire-registration'), $year_key));
        $body .= '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>';

        $jours = array(1 => __('Lundi', 'periscolaire-registration'), 2 => __('Mardi', 'periscolaire-registration'), 4 => __('Jeudi', 'periscolaire-registration'), 5 => __('Vendredi', 'periscolaire-registration'));

        foreach ($children as $child) {
            $cid = (int) $child->id;
            $child_classe = Psc_School_Years::classe_for($cid);
            $child_label = esc_html(mb_strtoupper($child->prenom . ' ' . $child->nom, 'UTF-8'))
                . ($child_classe ? ' <span style="color:#8B8279;font-weight:normal;font-size:13px;">(' . esc_html($child_classe) . ')</span>' : '');

            $body .= '<div style="margin:24px 0;">';
            $body .= '<h3 style="font-size:15px;font-family:Georgia,\'Times New Roman\',serif;font-weight:bold;color:#24405C;margin:0 0 10px;padding:8px 12px;background-color:#F5E7DC;">' . $child_label . '</h3>';

            // Rythme habituel.
            $pats = isset($patterns[$cid][$year_key]) ? $patterns[$cid][$year_key] : array();
            $has_pattern = false;
            $rhythm_rows = '';
            foreach ($jours as $wd => $jour_label) {
                $labels = array();
                foreach (psc_allowed_services() as $code) {
                    if (!empty($pats[$wd][$code])) $labels[] = $services[$code]['label'];
                }
                if (!$labels) continue;
                $has_pattern = true;
                $rhythm_rows .= '<tr>'
                    . '<td style="padding:6px 10px;border:1px solid #E5DCC3;white-space:nowrap;">' . esc_html($jour_label) . '</td>'
                    . '<td style="padding:6px 10px;border:1px solid #E5DCC3;">' . esc_html(implode(', ', $labels)) . '</td>'
                    . '</tr>';
            }

            $body .= '<p style="font-size:13px;font-weight:bold;color:#1A1A1A;margin:0 0 6px;">' . esc_html(__('Rythme habituel', 'periscolaire-registration')) . '</p>';
            if ($has_pattern) {
                $body .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin-bottom:12px;font-size:13px;">'
                    . '<thead><tr>'
                    . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . __('Jour', 'periscolaire-registration') . '</th>'
                    . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . __('Prestations', 'periscolaire-registration') . '</th>'
                    . '</tr></thead><tbody>' . $rhythm_rows . '</tbody></table>';
            } else {
                $body .= '<p style="color:#8B8279;font-size:13px;font-style:italic;margin:0 0 12px;">' . __('Aucun rythme habituel déclaré : chaque jour est déclaré à l\'unité.', 'periscolaire-registration') . '</p>';
            }

            // Écarts à venir pour cet enfant.
            $child_exceptions = isset($upcoming[$cid]) ? $upcoming[$cid] : array();
            $body .= '<p style="font-size:13px;font-weight:bold;color:#1A1A1A;margin:0 0 6px;">' . esc_html(__('Écarts à venir', 'periscolaire-registration')) . '</p>';
            if ($child_exceptions) {
                $exc_rows = '';
                foreach ($child_exceptions as $exc) {
                    $svc_lbl = isset($services[$exc['service']]) ? $services[$exc['service']]['label'] : $exc['service'];
                    $type = $exc['value'] ? __('Ajout exceptionnel', 'periscolaire-registration') : __('Retrait exceptionnel', 'periscolaire-registration');
                    $exc_rows .= '<tr>'
                        . '<td style="padding:6px 10px;border:1px solid #E5DCC3;white-space:nowrap;">' . esc_html(psc_day_label($exc['date']) . ' ' . date_i18n('d/m/Y', strtotime($exc['date']))) . '</td>'
                        . '<td style="padding:6px 10px;border:1px solid #E5DCC3;">' . esc_html($svc_lbl) . '</td>'
                        . '<td style="padding:6px 10px;border:1px solid #E5DCC3;">' . esc_html($type) . '</td>'
                        . '</tr>';
                }
                $body .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin-bottom:12px;font-size:13px;">'
                    . '<thead><tr>'
                    . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . __('Date', 'periscolaire-registration') . '</th>'
                    . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . __('Prestation', 'periscolaire-registration') . '</th>'
                    . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . __('Type', 'periscolaire-registration') . '</th>'
                    . '</tr></thead><tbody>' . $exc_rows . '</tbody></table>';
            } else {
                $body .= '<p style="color:#8B8279;font-size:13px;font-style:italic;margin:0 0 12px;">' . __('Aucun écart à venir : les mois à venir suivent le rythme habituel.', 'periscolaire-registration') . '</p>';
            }

            // Estimation annuelle de cet enfant.
            $year_child = isset($summary['year']['per_child'][$cid]) ? $summary['year']['per_child'][$cid] : array('days' => 0, 'amount' => 0.0);
            $body .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;font-size:13px;margin-bottom:8px;">'
                . '<tr style="border-top:2px solid #24405C;">'
                . '<td style="padding:7px 10px;font-weight:bold;color:#24405C;">' . esc_html(__('Estimation annuelle', 'periscolaire-registration')) . ' — ' . (int) $year_child['days'] . ' ' . esc_html(_n('jour', 'jours', (int) $year_child['days'], 'periscolaire-registration')) . '</td>'
                . '<td style="padding:7px 10px;font-weight:bold;color:#24405C;text-align:right;">' . number_format((float) $year_child['amount'], 2, ',', ' ') . ' €</td>'
                . '</tr></table>';
            $body .= '</div>';
        }

        // Total famille.
        $body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:16px 0;"><tr><td style="background-color:#24405C;padding:14px 20px;">'
            . '<p style="margin:0;color:#ffffff;font-size:16px;font-weight:bold;">'
            /* translators: %s: montant en euros */
            . esc_html(sprintf(__('Estimation annuelle de la famille : %s €', 'periscolaire-registration'), number_format((float) $summary['year']['amount'], 2, ',', ' ')))
            . '</p></td></tr></table>';

        $body .= self::warning_box(
            esc_html__('Ce montant est donné à titre indicatif. La facturation définitive est établie par la mairie, mois par mois, d\'après les déclarations effectives.', 'periscolaire-registration')
        );

        if (psc_lock_hours() > 0) {
            $body .= self::p(sprintf(
                /* translators: %d: délai de modification, en heures. */
                _n('Vous pouvez modifier votre planning jusqu\'à %d heure avant chaque jour concerné.', 'Vous pouvez modifier votre planning jusqu\'à %d heures avant chaque jour concerné.', psc_lock_hours(), 'periscolaire-registration'),
                psc_lock_hours()
            ));
        }

        $body .= self::btn(self::form_page_url(), __('Modifier mon planning', 'periscolaire-registration'));

        $html = self::layout($body, $subject);
        $sent = self::send($parent->email, $subject, $html);

        if ($sent && psc_notify_mairie_enabled()) {
            $names = array();
            foreach ($children as $c) $names[] = $c->prenom . ' ' . $c->nom;
            $m_vars = array('site' => $site, 'children' => implode(', ', $names), 'annee' => $year_key);
            $m_subject = Psc_Email_Templates::subject('recap_mairie', $m_vars);
            $mairie_body = self::h2(__('Planning validé', 'periscolaire-registration'))
                . self::intro('recap_mairie', $m_vars)
                . self::info_box(
                    '<strong>' . esc_html__('Famille :', 'periscolaire-registration') . '</strong> ' . esc_html($parent->email) . '<br>'
                    . '<strong>' . esc_html(_n('Enfant :', 'Enfants :', count($names), 'periscolaire-registration')) . '</strong> ' . esc_html(implode(', ', $names))
                )
                . $body;
            self::send(psc_mairie_email(), $m_subject, self::layout($mairie_body, $m_subject));
        }

        return $sent;
    }

    /**
     * Correction apportée par la mairie : tableau des modifications, le
     * reste de l'année suit le rythme habituel déjà en place.
     */
    public static function send_admin_correction($parent, $year_key, $children, $services, $diff_added = array(), $diff_removed = array()) {
        $site    = self::site_name();
        $vars    = array('site' => $site, 'annee' => $year_key);
        $subject = Psc_Email_Templates::subject('admin_correction', $vars);

        $child_index = array();
        foreach ($children as $c) $child_index[(int) $c->id] = $c;

        $body  = self::h2(__('Modifications apportées par la mairie', 'periscolaire-registration'));
        $body .= self::_build_diff_table($diff_added, $diff_removed, $child_index, $services);
        $body .= self::intro('admin_correction', $vars);
        $body .= self::btn(self::form_page_url(), __('Consulter mon planning', 'periscolaire-registration'));

        return self::send($parent->email, $subject, self::layout($body, $subject));
    }

    /**
     * Alerte mairie : la famille demande un échange oral sur l'alimentation
     * (aucun détail médical n'est transmis ni stocké par ce parcours).
     */
    public static function notify_food_allergy($parent, $child_id) {
        $site = self::site_name();

        $child = null;
        global $wpdb;
        $child = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . psc_table('children') . ' WHERE id = %d', (int) $child_id
        ));
        $child_name = $child ? trim($child->prenom . ' ' . $child->nom) : ('#' . (int) $child_id);

        $subject = Psc_Email_Templates::subject('food_allergy', array('site' => $site, 'child' => $child_name));
        $intro   = Psc_Email_Templates::body_html('food_allergy', array('site' => $site, 'child' => $child_name));

        $body = self::h2(__('Échange à prévoir sur l’alimentation', 'periscolaire-registration'));
        $body .= '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>';
        $body .= self::info_box(
            '<strong>' . esc_html(__('Enfant :', 'periscolaire-registration')) . '</strong> ' . esc_html($child_name) . '<br>'
            . '<strong>' . esc_html(__('Famille :', 'periscolaire-registration')) . '</strong> ' . esc_html(trim($parent->prenom . ' ' . $parent->nom)) . ' — ' . esc_html($parent->email) . '<br>'
            . '<strong>' . esc_html(__('Classe :', 'periscolaire-registration')) . '</strong> ' . esc_html($child ? Psc_School_Years::classe_for($child->id) : '—') . '<br>'
            . esc_html(__('La famille demande un échange : aucun détail n’est enregistré dans son dossier.', 'periscolaire-registration'))
        );
        $body .= self::warning_box(
            esc_html__('Rappel de la promesse de service : la mairie prend l\'initiative du contact, et aucun menu différencié n\'est proposé — l\'enfant déjeune à la cantine avec son propre repas fourni par la famille.', 'periscolaire-registration')
        );
        $body .= self::btn(admin_url('admin.php?page=psc_children'), __('Ouvrir la fiche enfant', 'periscolaire-registration'));

        return self::send(psc_mairie_email(), $subject, self::layout($body, $subject));
    }

    /**
     * Informe la mairie qu'une famille a décoché, après l'avoir envoyée, la
     * réinscription d'un ou plusieurs enfants pour l'année $year_key.
     *
     * @param object   $parent
     * @param string[] $child_names
     */
    public static function notify_reinscription_retrait($parent, array $child_names, $year_key) {
        $site = self::site_name();
        $vars = array('site' => $site, 'children' => implode(', ', $child_names), 'annee' => $year_key);
        $subject = Psc_Email_Templates::subject('reinscription_retrait', $vars);
        $intro   = Psc_Email_Templates::body_html('reinscription_retrait', $vars);

        $body = self::h2(__('Réinscription retirée', 'periscolaire-registration'));
        $body .= '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>';
        $body .= self::info_box(
            '<strong>' . esc_html(__('Famille :', 'periscolaire-registration')) . '</strong> ' . esc_html(trim($parent->prenom . ' ' . $parent->nom)) . ' — ' . esc_html($parent->email)
        );
        $body .= self::btn(admin_url('admin.php?page=psc_children&etat=non_inscrit'), __('Voir les enfants non inscrits', 'periscolaire-registration'));

        return self::send(psc_mairie_email(), $subject, self::layout($body, $subject));
    }

    /**
     * Rendu HTML du tableau de diff (ajouts / suppressions).
     * Partagé entre le récap parent et la correction admin.
     */
    private static function _build_diff_table($diff_added, $diff_removed, $child_index, $services) {
        if (empty($diff_added) && empty($diff_removed)) {
            return '<p style="color:#8B8279;font-size:14px;font-style:italic;margin:0 0 24px;">' . __('Aucune modification.', 'periscolaire-registration') . '</p>';
        }

        $diff_rows = array();
        foreach ($diff_added   as $key) $diff_rows[] = array('key' => $key, 'type' => 'add');
        foreach ($diff_removed as $key) $diff_rows[] = array('key' => $key, 'type' => 'remove');

        usort($diff_rows, function ($a, $b) {
            list($ca, $da) = explode('|', $a['key']);
            list($cb, $db) = explode('|', $b['key']);
            return ($da . $ca) <=> ($db . $cb);
        });

        $html  = '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;font-size:13px;margin-bottom:24px;">';
        $html .= '<thead><tr>'
               . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . __('Date', 'periscolaire-registration') . '</th>'
               . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . __('Enfant', 'periscolaire-registration') . '</th>'
               . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . __('Prestation', 'periscolaire-registration') . '</th>'
               . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:center;border:1px solid #E5DCC3;">' . __('Modification', 'periscolaire-registration') . '</th>'
               . '</tr></thead><tbody>';

        foreach ($diff_rows as $row) {
            list($cid, $date, $svc) = explode('|', $row['key']);
            $child     = isset($child_index[(int) $cid]) ? $child_index[(int) $cid] : null;
            $child_lbl = $child ? esc_html($child->prenom . ' ' . $child->nom) : '';
            $svc_lbl   = isset($services[$svc]) ? esc_html($services[$svc]['label']) : esc_html($svc);
            $date_lbl  = esc_html(psc_day_label($date) . ' ' . date_i18n('d/m/Y', strtotime($date)));

            if ($row['type'] === 'add') {
                $badge = '<span style="background-color:#EAF1EA;color:#4E6C8D;padding:2px 8px;font-weight:bold;font-size:12px;">' . __('+ Ajout', 'periscolaire-registration') . '</span>';
                $bg    = '#F7FAF7';
            } else {
                $badge = '<span style="background-color:#F5E7E7;color:#9E4A4A;padding:2px 8px;font-weight:bold;font-size:12px;">' . __('− Suppression', 'periscolaire-registration') . '</span>';
                $bg    = '#FBF6F6';
            }

            $html .= '<tr style="background:' . $bg . ';">'
                   . '<td style="padding:6px 10px;border:1px solid #E5DCC3;white-space:nowrap;">' . $date_lbl . '</td>'
                   . '<td style="padding:6px 10px;border:1px solid #E5DCC3;">' . $child_lbl . '</td>'
                   . '<td style="padding:6px 10px;border:1px solid #E5DCC3;">' . $svc_lbl . '</td>'
                   . '<td style="padding:6px 10px;border:1px solid #E5DCC3;text-align:center;">' . $badge . '</td>'
                   . '</tr>';
        }

        return $html . '</tbody></table>';
    }

    /* ------------------------------------------------------------------ */
    /* Menu de cantine hebdomadaire                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Un seul menu, identique pour toutes les familles (les préférences
     * sans_porc/vegan ne changent pas ce message — cf. Psc_Menus::send()).
     */
    public static function send_weekly_menu($parent, $menu) {
        $built = self::weekly_menu_parts($menu);
        $subject = $built['subject'];
        $body    = $built['body'];

        // Désinscription en un clic (RFC 8058) pour les messageries qui la
        // proposent, et lien visible en pied de message pour les autres.
        $unsubscribe = Psc_Menus::unsubscribe_url($parent);
        $body .= '<p style="color:#665F58;font-family:Helvetica,Arial,sans-serif;font-size:12px;line-height:1.5;margin:24px 0 0;">'
            . esc_html__('Vous recevez ce menu parce que votre enfant est inscrit au service périscolaire. Il reste consultable à tout moment dans l’onglet « Menu » de votre espace famille.', 'periscolaire-registration')
            . ' <a href="' . esc_url($unsubscribe) . '" style="color:#24405C;">' . esc_html__('Ne plus recevoir les menus par e-mail', 'periscolaire-registration') . '</a></p>';

        return self::send($parent->email, $subject, self::layout($body, $subject), array(), array(
            'List-Unsubscribe: <' . esc_url_raw($unsubscribe) . '>',
            'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
        ));
    }

    /**
     * Exemplaire de la mairie du menu de la semaine : le même menu, sans
     * lien de désinscription (il est propre à chaque famille).
     *
     * @param int $familles Nombre de familles destinataires.
     */
    public static function send_weekly_menu_copy($menu, $familles) {
        $mairie = psc_mairie_email();
        if (!is_email($mairie)) return false;
        $built = self::weekly_menu_parts($menu);
        return (bool) self::send($mairie, $built['subject'], self::layout(self::copy_note((int) $familles) . $built['body'], $built['subject']));
    }

    /**
     * Sujet et corps du menu de la semaine, communs aux familles et à
     * l'exemplaire de la mairie.
     *
     * @return array array('subject' => string, 'body' => HTML avant mise en page)
     */
    private static function weekly_menu_parts($menu) {
        $site          = self::site_name();
        $semaine_label = date_i18n('d/m/Y', strtotime($menu->semaine_debut));

        $subject = Psc_Email_Templates::subject('weekly_menu', array('site' => $site, 'semaine' => $semaine_label));
        $intro   = Psc_Email_Templates::body_html('weekly_menu', array('site' => $site, 'semaine' => $semaine_label));

        /* translators: %s: date du lundi de la semaine (jj/mm/aaaa) */
        $body = self::h2(sprintf(__('Menu de la semaine du %s', 'periscolaire-registration'), $semaine_label))
            . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>';

        $body .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;font-size:14px;margin:16px 0;">';
        $has_content = false;
        $menu_days = array();
        $served = Psc_Menus::served_days($menu);
        foreach (Psc_Menus::jour_labels() as $key => $label) {
            if (!isset($served[$key])) continue;
            $content = $served[$key];
            $has_content = true;
            $menu_days[] = array('dish' => $content);
            $body .= '<tr>'
                . '<td style="background-color:#F5E7DC;color:#24405C;font-weight:bold;padding:8px 12px;'
                . 'border:1px solid #E5DCC3;width:110px;vertical-align:top;white-space:nowrap;">' . esc_html($label) . '</td>'
                . '<td style="padding:8px 12px;border:1px solid #E5DCC3;">' . Psc_Menus::render_dishes($content, 'email', isset($menu->{$key . '_types'}) ? (string) $menu->{$key . '_types'} : '') . '</td>'
                . '</tr>';
        }
        $body .= '</table>' . Psc_Menus::render_legend($menu_days);
        $origin = Psc_Menus::meat_origin($menu);
        if ($has_content && $origin !== '') {
            $body .= '<div style="border-left:3px solid #E08A5F;background:#FAF6F1;padding:12px 16px;margin:16px 0;color:#24405C;">'
                . '<h3 style="margin:0 0 6px;font-size:14px;">' . esc_html__('Origine de la viande', 'periscolaire-registration') . '</h3>'
                . '<p style="margin:0;font-size:13px;line-height:1.6;">' . nl2br(esc_html($origin)) . '</p></div>';
        }
        if (!$has_content) {
            $body .= '<p style="color:#8B8279;font-size:14px;font-style:italic;">' . __('Menu non encore renseigné pour cette semaine.', 'periscolaire-registration') . '</p>';
        }

        return array('subject' => $subject, 'body' => $body);
    }

    /* ------------------------------------------------------------------ */
    /* Commande fournisseur (cantine)                                        */
    /* ------------------------------------------------------------------ */

    /**
     * Envoie un sujet et un HTML déjà construits (commande fournisseur
     * enregistrée avant son envoi, cf. Psc_Supplier_Orders::deliver() ; réponse
     * au fournisseur avec son fichier joint, cf. Psc_Menu_Propositions::deliver()).
     */
    public static function send_raw($to, $subject, $html, $attachments = array(), $extra_headers = array()) {
        return (bool) self::send($to, $subject, $html, $attachments, $extra_headers);
    }

    /**
     * Construit le sujet et le HTML de la réponse au fournisseur (choix des
     * menus) SANS l'envoyer : utilisé par l'aperçu avant envoi et par
     * l'envoi, qui enregistre ce rendu (cf. Psc_Menu_Propositions::send()).
     * Le fichier rempli part en pièce jointe.
     */
    public static function build_menu_choices($proposition) {
        $vars = array(
            'site'          => self::site_name(),
            'periode'       => Psc_Menu_Propositions::periode_label($proposition),
            'etablissement' => Psc_Menu_Propositions::etablissement(),
        );
        $subject = Psc_Email_Templates::subject('menu_choices', $vars);
        /* translators: %s: nom du fichier joint. */
        $piece = sprintf(__('Pièce jointe : %s', 'periscolaire-registration'), Psc_Menu_Propositions::response_name($proposition));
        $body  = self::intro('menu_choices', $vars) . self::info_box(esc_html($piece));

        return array('subject' => $subject, 'html' => self::layout($body, $subject));
    }

    /**
     * Construit le sujet et le HTML de l'e-mail « Commande fournisseur »
     * SANS l'envoyer : utilisé à la fois par l'envoi et par l'aperçu
     * backoffice (le bouton « Envoyer au fournisseur » affiche d'abord
     * l'e-mail qui va partir).
     *
     * Rendu autonome (maquette Email Commande Fournisseur.dc.html) : carte
     * blanche 600px, un seul tableau une ligne par jour de service,
     * ventilation par régime sous un chapeau « Repas de midi », Total midi
     * accentué, goûters détachés, total semaine, pied de mail configurable.
     */
    public static function build_supplier_order($data) {
        $site          = self::site_name();
        $semaine_label = date_i18n('d/m/Y', strtotime($data['semaine_debut']));

        $vars = array(
            'site'       => $site,
            'semaine'    => $semaine_label,
            'total'      => (int) $data['total'],
            'gouters'    => (int) ($data['total_gouters'] ?? 0),
            'standard'   => (int) ($data['total_standard'] ?? 0),
            'sans_porc'  => (int) ($data['total_sans_porc'] ?? 0),
            'vegetarien' => (int) ($data['total_vegetarien'] ?? 0),
        );

        $subject = Psc_Email_Templates::subject('supplier_order', $vars);
        $intro   = Psc_Email_Templates::body_html('supplier_order', $vars);
        $footer  = Psc_Email_Templates::footer_html('supplier_order', $vars);

        $site_name = $site;
        $rows      = $data['rows'];
        $jours     = $data['jours'];
        $totaux    = $data['totaux'];

        ob_start();
        include PSC_PATH . 'templates/email/supplier-order.php';
        $html = ob_get_clean();

        return array('subject' => $subject, 'html' => $html);
    }

    /**
     * Récapitulatif d'une fermeture (un jour ou une plage) : UN e-mail par
     * famille, listant jour par jour les inscriptions retirées. Texte
     * éditable : modèle « day_closed ». Envoyé par Psc_Envois (type
     * « fermeture », cf. Psc_School_Calendar::deliver_closure()).
     *
     * @param array  $fam   array('email', 'emails', 'nom', 'items' => objets child_prenom, child_nom, jour_date, service)
     * @param string $debut Premier jour fermé (Y-m-d).
     * @param string $fin   Dernier jour fermé (Y-m-d).
     * @param string $label Motif de la fermeture.
     */
    public static function send_closure_recap($fam, $debut, $fin, $label) {
        $site = self::site_name();
        $day  = function ($d) { return psc_day_label($d) . ' ' . date_i18n('d/m/Y', strtotime($d)); };
        $periode = $debut === $fin
            /* translators: %s: jour, ex. « lundi 05/01/2026 » */
            ? sprintf(__('le %s', 'periscolaire-registration'), $day($debut))
            /* translators: 1: premier jour fermé, 2: dernier jour fermé */
            : sprintf(__('du %1$s au %2$s', 'periscolaire-registration'), $day($debut), $day($fin));
        $vars    = array('site' => $site, 'periode' => $periode, 'motif' => $label);
        $subject = Psc_Email_Templates::subject('day_closed', $vars);
        $intro   = Psc_Email_Templates::body_html('day_closed', $vars);
        $services = psc_services();

        $items = $fam['items'];
        usort($items, function ($a, $b) { return strcmp($a->jour_date . $a->child_prenom, $b->jour_date . $b->child_prenom); });
        $rows = '';
        foreach ($items as $item) {
            $svc_lbl = isset($services[$item->service]) ? $services[$item->service]['label'] : $item->service;
            $rows .= '<tr>'
                . '<td style="padding:6px 10px;border:1px solid #E5DCC3;white-space:nowrap;">' . esc_html($day($item->jour_date)) . '</td>'
                . '<td style="padding:6px 10px;border:1px solid #E5DCC3;">' . esc_html($item->child_prenom . ' ' . $item->child_nom) . '</td>'
                . '<td style="padding:6px 10px;border:1px solid #E5DCC3;">' . esc_html($svc_lbl) . '</td>'
                . '</tr>';
        }

        $body = self::h2(__('Fermeture du service périscolaire', 'periscolaire-registration'))
            . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>'
            . '<p style="color:#1A1A1A;font-size:14px;font-weight:bold;margin:16px 0 6px;">' . esc_html__('Inscriptions retirées :', 'periscolaire-registration') . '</p>'
            . '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin-bottom:12px;font-size:13px;">'
            . '<thead><tr>'
            . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . esc_html__('Jour', 'periscolaire-registration') . '</th>'
            . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . esc_html__('Enfant', 'periscolaire-registration') . '</th>'
            . '<th scope="col" style="background-color:#F5E7DC;color:#24405C;padding:7px 10px;text-align:left;border:1px solid #E5DCC3;">' . esc_html__('Prestation', 'periscolaire-registration') . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . self::btn(self::form_page_url(), __('Consulter mon planning', 'periscolaire-registration'));

        return self::send_to_family($fam, $subject, self::layout($body, $subject));
    }

    /**
     * Prévient une famille que la cantine de son/ses enfant(s) a été
     * annulée pour un jour précis, à l'échelle d'une classe entière
     * (sortie scolaire, fermeture ponctuelle...). $fam : array('email'=>,
     * 'nom'=>, 'items'=> [objets avec child_nom, child_prenom]).
     */
    public static function send_cantine_cancelled($fam, $date_str, $classe_label, $reason) {
        $site     = self::site_name();
        $date_lbl = psc_day_label($date_str) . ' ' . date_i18n('d/m/Y', strtotime($date_str));
        $vars     = array('site' => $site, 'date' => $date_lbl, 'classe' => $classe_label, 'motif' => $reason);
        $subject  = Psc_Email_Templates::subject('cantine_cancelled', $vars);

        $body = self::h2(__('Cantine annulée', 'periscolaire-registration'))
            . self::intro('cantine_cancelled', $vars);

        $items_list = '<ul style="margin:8px 0;padding-left:20px;">';
        foreach ($fam['items'] as $item) {
            $items_list .= '<li style="color:#1A1A1A;font-size:14px;margin-bottom:4px;">'
                . esc_html($item->child_prenom . ' ' . $item->child_nom) . '</li>';
        }
        $items_list .= '</ul>';

        $body .= '<p style="color:#1A1A1A;font-size:14px;font-weight:bold;margin:16px 0 6px;">' . esc_html(_n('Enfant concerné :', 'Enfants concernés :', count($fam['items']), 'periscolaire-registration')) . '</p>'
            . $items_list
            . self::warning_box(esc_html__('Cette prestation ne sera pas facturée.', 'periscolaire-registration'))
            . self::btn(self::form_page_url(), __('Consulter mon planning', 'periscolaire-registration'));

        return self::send_to_family($fam, $subject, self::layout($body, $subject));
    }

    /**
     * Prévient une famille qu'une seule prestation (garderie matin, cantine
     * ou garderie soir — pas une classe entière) a été fermée pour un jour
     * précis, à l'échelle de toute la structure (calendrier scolaire v2).
     * $fam : array('email'=>, 'nom'=>, 'items'=> [objets avec child_nom, child_prenom]).
     */
    public static function send_service_closed($fam, $date_str, $service_label, $label) {
        $site     = self::site_name();
        $date_lbl = psc_day_label($date_str) . ' ' . date_i18n('d/m/Y', strtotime($date_str));
        $vars     = array('site' => $site, 'prestation' => $service_label, 'date' => $date_lbl, 'motif' => $label);
        $subject  = Psc_Email_Templates::subject('service_closed', $vars);

        /* translators: %s: nom de la prestation, ex. « Garderie du soir » */
        $body = self::h2(sprintf(__('%s fermée', 'periscolaire-registration'), $service_label))
            . self::intro('service_closed', $vars);

        $items_list = '<ul style="margin:8px 0;padding-left:20px;">';
        foreach ($fam['items'] as $item) {
            $items_list .= '<li style="color:#1A1A1A;font-size:14px;margin-bottom:4px;">'
                . esc_html($item->child_prenom . ' ' . $item->child_nom) . '</li>';
        }
        $items_list .= '</ul>';

        $body .= '<p style="color:#1A1A1A;font-size:14px;font-weight:bold;margin:16px 0 6px;">' . esc_html(_n('Enfant concerné :', 'Enfants concernés :', count($fam['items']), 'periscolaire-registration')) . '</p>'
            . $items_list
            . self::warning_box(esc_html__('Cette prestation ne sera pas facturée.', 'periscolaire-registration'))
            . self::btn(self::form_page_url(), __('Consulter mon planning', 'periscolaire-registration'));

        return self::send_to_family($fam, $subject, self::layout($body, $subject));
    }

    /**
     * Prévient une famille dont un enfant est au forfait journée qu'une des
     * prestations du forfait est fermée ce jour-là : la journée n'est plus
     * complète, les créneaux restants sont facturés au tarif unitaire
     * (psc_billing_services). Chaque ligne de $fam['items'] porte
     * 'remaining', les créneaux qui restent à CET enfant — ses retraits et
     * les autres fermetures compris (cf. affected_families_for_service()).
     */
    public static function send_forfait_downgraded($fam, $date_str, $closed_service_label) {
        $site     = self::site_name();
        $date_lbl = psc_day_label($date_str) . ' ' . date_i18n('d/m/Y', strtotime($date_str));
        $vars     = array('site' => $site, 'prestation' => $closed_service_label, 'date' => $date_lbl);
        $subject  = Psc_Email_Templates::subject('forfait_downgraded', $vars);
        $services = psc_services();

        $body = self::h2(__('Forfait journée modifié', 'periscolaire-registration'))
            . self::intro('forfait_downgraded', $vars);

        $items_list = '<ul style="margin:8px 0;padding-left:20px;">';
        foreach ($fam['items'] as $item) {
            $labels = array();
            foreach ((array) ($item->remaining ?? array()) as $code) {
                $labels[] = isset($services[$code]) ? $services[$code]['label'] : $code;
            }
            $items_list .= '<li style="color:#1A1A1A;font-size:14px;margin-bottom:4px;">'
                . esc_html($item->child_prenom . ' ' . $item->child_nom) . ' : '
                . esc_html($labels ? self::join_list($labels) : __('aucune prestation restante', 'periscolaire-registration'))
                . '</li>';
        }
        $items_list .= '</ul>';

        $body .= '<p style="color:#1A1A1A;font-size:14px;font-weight:bold;margin:16px 0 6px;">' . __('Prestations maintenues ce jour-là :', 'periscolaire-registration') . '</p>'
            . $items_list
            . self::btn(self::form_page_url(), __('Consulter mon planning', 'periscolaire-registration'));

        return self::send_to_family($fam, $subject, self::layout($body, $subject));
    }

    /**
     * Prévient la mairie qu'une famille a signalé une absence depuis son
     * espace (bouton "Annulation / signalement d'absence" du tableau de
     * bord) — $services : tableau des codes de prestation retirés (GM,
     * CANT, GS, FORF).
     */
    public static function notify_absence_cancelled($parent, $child, $date, $services) {
        $site     = self::site_name();
        $date_lbl = psc_day_label($date) . ' ' . date_i18n('d/m/Y', strtotime($date));
        $child_name = trim($child->prenom . ' ' . $child->nom);
        $vars     = array('site' => $site, 'child' => $child_name, 'date' => $date_lbl);
        $subject  = Psc_Email_Templates::subject('absence_cancelled', $vars);

        $svc_labels = psc_services();
        $svc_list = implode(', ', array_map(
            function ($s) use ($svc_labels) { return isset($svc_labels[$s]) ? $svc_labels[$s]['label'] : $s; },
            $services
        ));

        $body = self::h2(__('Absence signalée par une famille', 'periscolaire-registration'))
            . self::intro('absence_cancelled', $vars)
            . self::info_box(
                self::field(__('Famille :', 'periscolaire-registration'), esc_html($parent->nom ?: $parent->email) . ' (' . esc_html($parent->email) . ')') . '<br>'
                . self::field(__('Enfant :', 'periscolaire-registration'), esc_html($child_name)) . '<br>'
                . self::field(__('Jour :', 'periscolaire-registration'), esc_html($date_lbl)) . '<br>'
                . self::field(_n('Prestation annulée :', 'Prestations annulées :', count($services), 'periscolaire-registration'), esc_html($svc_list))
            )
            . self::warning_box(esc_html(_n('Cette prestation ne sera pas facturée.', 'Ces prestations ne seront pas facturées.', count($services), 'periscolaire-registration')))
            . self::btn(admin_url('admin.php?page=psc_children'), __('Voir les enfants', 'periscolaire-registration'));

        return self::send(psc_mairie_email(), $subject, self::layout($body, $subject));
    }

    /* ------------------------------------------------------------------ */
    /* Demandes d'inscription                                               */
    /* ------------------------------------------------------------------ */

    public static function send_request_verification($email, $url, $attachments = array()) {
        $site    = self::site_name();
        $subject = Psc_Email_Templates::subject('request_verify', array('site' => $site));
        $intro   = Psc_Email_Templates::body_html('request_verify', array('site' => $site));
        $days    = (int) round(psc_email_confirmation_ttl() / DAY_IN_SECONDS);

        $body = self::h2(__('Confirmez votre demande d\'inscription', 'periscolaire-registration'))
            . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>'
            . self::btn($url, __('Confirmer ma demande', 'periscolaire-registration'))
            . self::validity_days_box($days, esc_html__('Votre demande sera ensuite examinée par la mairie, qui vous contactera par e-mail.', 'periscolaire-registration'))
            . ($attachments ? self::info_box(
                '<strong>' . esc_html__('📎 Mandat de prélèvement SEPA joint.', 'periscolaire-registration') . '</strong><br>'
                . esc_html__('Merci de l\'imprimer, de le signer, puis de l\'adresser à votre banque.', 'periscolaire-registration')
            ) : '')
            . self::p(
                __('Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : aucune donnée ne sera transmise.', 'periscolaire-registration')
            );

        return self::send($email, $subject, self::layout($body, $subject), $attachments);
    }

    /** Confirme l'activation du prélèvement depuis le profil famille. */
    public static function send_sepa_enabled($parent, $attachments = array()) {
        $vars    = array('site' => self::site_name());
        $subject = Psc_Email_Templates::subject('sepa_enabled', $vars);
        $body = self::h2(__('Prélèvement automatique activé', 'periscolaire-registration'))
            . self::intro('sepa_enabled', $vars)
            . ($attachments ? self::info_box(
                '<strong>' . esc_html__('📎 Mandat de prélèvement SEPA joint.', 'periscolaire-registration') . '</strong><br>'
                . esc_html__('Merci de l’imprimer, de le signer, puis de l’adresser à votre banque. Conservez-en une copie.', 'periscolaire-registration')
            ) : '');
        return self::send($parent->email, $subject, self::layout($body, $subject), $attachments);
    }

    public static function notify_mairie_new_request($req, $children) {
        $site    = self::site_name();
        $subject = Psc_Email_Templates::subject('notify_mairie', array('site' => $site));
        $intro   = Psc_Email_Templates::body_html('notify_mairie', array('site' => $site));

        $req_family_name = trim(($req->prenom ?? '') . ' ' . ($req->nom ?? ''));

        $contact = self::field(__('E-mail :', 'periscolaire-registration'), esc_html($req->email)) . '<br>';
        if ($req_family_name !== '') $contact .= self::field(__('Famille :', 'periscolaire-registration'), esc_html($req_family_name)) . '<br>';
        if ($req->telephone)         $contact .= self::field(__('Téléphone :', 'periscolaire-registration'), esc_html($req->telephone)) . '<br>';

        $children_list = '<ul style="margin:8px 0;padding-left:20px;">';
        foreach ($children as $c) {
            $badges = array();
            if (!empty($c['sans_porc'])) $badges[] = __('sans porc', 'periscolaire-registration');
            if (!empty($c['vegan']))     $badges[] = __('sans viande', 'periscolaire-registration');
            // Alimentation : un simple badge, jamais le détail médical
            // (RGPD-10) — le service prend contact avec la famille, comme
            // pour notify_food_allergy().
            if (!empty($c['food_allergy_signal'])) $badges[] = __('échange alimentation à prévoir', 'periscolaire-registration');
            $children_list .= '<li style="color:#1A1A1A;font-size:14px;margin-bottom:4px;">'
                . esc_html($c['prenom'] . ' ' . $c['nom'])
                . (!empty($c['classe']) ? ' <span style="color:#8B8279;">(' . esc_html($c['classe']) . ')</span>' : '')
                . ($badges ? ' <span style="color:#8B8279;">— ' . esc_html(implode(', ', $badges)) . '</span>' : '')
                . '</li>';
        }
        $children_list .= '</ul>';

        $body = self::h2(__('Nouvelle demande d\'inscription', 'periscolaire-registration'))
            . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>'
            . self::info_box($contact)
            . '<p style="color:#1A1A1A;font-size:14px;font-weight:bold;margin:16px 0 6px;">' . esc_html(_n('Enfant déclaré :', 'Enfants déclarés :', count($children), 'periscolaire-registration')) . '</p>'
            . $children_list;

        if ($req->message) {
            $body .= '<p style="color:#1A1A1A;font-size:14px;font-weight:bold;margin:16px 0 6px;">' . __('Message du parent :', 'periscolaire-registration') . '</p>'
                   . '<blockquote style="margin:0;padding:12px 16px;border:1px solid #E5DCC3;'
                   . 'background-color:#F5E7DC;color:#1A1A1A;font-size:14px;line-height:1.5;">'
                   . nl2br(esc_html($req->message))
                   . '</blockquote>';
        }

        $body .= self::warning_box(
            __('Les informations ci-dessus sont déclaratives et doivent être vérifiées avant validation.', 'periscolaire-registration')
        )
        . self::btn(admin_url('admin.php?page=psc_requests'), __('Traiter la demande', 'periscolaire-registration'));

        return self::send(psc_mairie_email(), $subject, self::layout($body, $subject));
    }

    /* ------------------------------------------------------------------ */
    /* Conversations privées famille ↔ mairie                               */
    /* ------------------------------------------------------------------ */

    /**
     * Texte des messages non lus, pour l'e-mail de notification d'un
     * échange (réglage psc_conversations_contenu_email) : date, texte, nom
     * de la pièce jointe — jamais le fichier lui-même.
     */
    private static function conversation_messages_html($conversation, $side) {
        if (!psc_conversations_contenu_email()) return '';
        $html = '';
        foreach (Psc_Conversations::unread_messages($conversation, $side) as $m) {
            $html .= '<div style="border-left:3px solid #D8D2C4;padding:6px 12px;margin:0 0 12px;">'
                . '<p style="color:#5A5A5A;font-family:Helvetica,Arial,sans-serif;font-size:12px;margin:0 0 4px;">'
                . esc_html(date_i18n('d/m/Y à H:i', strtotime($m->created_at))) . '</p>'
                . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0;">'
                . nl2br(esc_html((string) $m->corps)) . '</p>';
            if (!empty($m->piece_jointe_nom)) {
                $html .= '<p style="color:#5A5A5A;font-family:Helvetica,Arial,sans-serif;font-size:12px;margin:6px 0 0;">'
                    . esc_html(sprintf(__('Pièce jointe : %s (à ouvrir dans l’espace)', 'periscolaire-registration'), $m->piece_jointe_nom)) . '</p>';
            }
            $html .= '</div>';
        }
        if ($html === '') return '';
        return '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;font-weight:bold;margin:16px 0 8px;">'
            . esc_html($conversation->sujet) . '</p>' . $html;
    }

    /**
     * Notification d'un nouveau message dans un échange. $side : le côté
     * qui vient de recevoir un message non lu ('famille' ou 'mairie'). Le
     * texte des messages est recopié dans le corps si le réglage le permet,
     * jamais dans l'objet. Côté famille, chaque destinataire reçoit son
     * propre jeton de connexion directe (Psc_Login_Tokens).
     */
    public static function send_conversation_notification($conversation, $side) {
        global $wpdb;
        $site = self::site_name();
        $args = array('psc_tab' => 'messages', 'psc_vue' => 'echanges', 'conversation_id' => (int) $conversation->id);

        if ($side === 'famille') {
            $family = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . psc_table('parents') . ' WHERE id=%d', (int) $conversation->family_id));
            $emails = $family ? psc_family_emails($family, 'echange') : array();
            if (!$emails) return false;

            $subject = Psc_Email_Templates::subject('conversation_famille', array('site' => $site));
            $intro = Psc_Email_Templates::body_html('conversation_famille', array('site' => $site));
            $messages = self::conversation_messages_html($conversation, 'famille');
            $hours = max(1, (int) round(Psc_Login_Tokens::ttl() / HOUR_IN_SECONDS));
            // Statut relu à l'envoi : un échange clos ne se répond plus (COM-13).
            $button = $conversation->statut === 'close'
                ? __('Voir l’échange', 'periscolaire-registration')
                : __('Répondre dans mon espace famille', 'periscolaire-registration');

            $sent = false;
            foreach ($emails as $email) {
                // Un lien de connexion par destinataire : le bouton ouvre
                // la conversation sans demander de lien.
                $token = Psc_Login_Tokens::issue((int) $family->id, $email, Psc_Login_Tokens::MOTIF_ECHANGE, 'conversation:' . (int) $conversation->id);
                $url = add_query_arg($token ? $args + array('psc_lt' => $token) : $args, self::form_page_url());
                $body = self::h2(__('Nouveau message de la mairie', 'periscolaire-registration'))
                    . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>'
                    . $messages
                    . self::btn($url, $button)
                    . '<p style="color:#5A5A5A;font-family:Helvetica,Arial,sans-serif;font-size:12px;line-height:1.5;margin:12px 0 0;">'
                    . esc_html(sprintf(
                        /* translators: %d: durée de validité du bouton, en heures. */
                        _n('Ce bouton vous connecte directement pendant %d heure. Ne transférez pas cet e-mail.', 'Ce bouton vous connecte directement pendant %d heures. Ne transférez pas cet e-mail.', $hours, 'periscolaire-registration'),
                        $hours
                    )) . '</p>';
                $sent = self::send($email, $subject, self::layout($body, $subject)) || $sent;
            }
            return $sent;
        }

        $email = psc_conversations_email();
        if (!is_email($email)) return false;
        $family = $wpdb->get_row($wpdb->prepare('SELECT nom,prenom,email FROM ' . psc_table('parents') . ' WHERE id=%d', (int) $conversation->family_id));
        $family_label = $family ? (trim($family->prenom . ' ' . $family->nom) ?: $family->email) : ('#' . (int) $conversation->family_id);
        $admin_link = add_query_arg(array('page' => 'psc_conversation', 'id' => (int) $conversation->id), admin_url('admin.php'));

        $subject = Psc_Email_Templates::subject('conversation_mairie', array('site' => $site, 'famille' => $family_label));
        $intro = Psc_Email_Templates::body_html('conversation_mairie', array('site' => $site, 'famille' => $family_label));
        $body = self::h2(__('Nouveau message d’une famille', 'periscolaire-registration'))
            . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>'
            . self::conversation_messages_html($conversation, 'mairie')
            . self::btn($admin_link, __('Répondre dans le backoffice', 'periscolaire-registration'));

        return self::send($email, $subject, self::layout($body, $subject));
    }

    /**
     * Refus d'un justificatif d'assurance par la mairie : avis au titulaire
     * du foyer, avec le motif saisi à la revue.
     *
     * @param object $parent   Foyer de l'enfant.
     * @param object $child    Ligne wp_psc_children.
     * @param string $year_key Année scolaire du justificatif (ex. 2026-2027).
     * @param string $note     Motif du refus, texte brut.
     */
    public static function send_assurance_rejected($parent, $child, $year_key, $note) {
        $vars = array(
            'site'  => self::site_name(),
            'child' => trim($child->prenom . ' ' . $child->nom),
            'annee' => str_replace('-', '–', (string) $year_key),
        );
        $subject = Psc_Email_Templates::subject('assurance_rejected', $vars);

        $body = self::h2(__('Justificatif d’assurance à remplacer', 'periscolaire-registration'))
            . self::intro('assurance_rejected', $vars)
            . self::warning_box(self::field(__('Motif du refus :', 'periscolaire-registration'), nl2br(esc_html($note))))
            . self::btn(add_query_arg('psc_tab', 'enfants', self::form_page_url()), __('Déposer un nouveau justificatif', 'periscolaire-registration'));

        return self::send($parent->email, $subject, self::layout($body, $subject));
    }

    public static function send_request_rejected($email, $note = '') {
        $site    = self::site_name();
        $subject = Psc_Email_Templates::subject('request_rejected', array('site' => $site));
        $intro   = Psc_Email_Templates::body_html('request_rejected', array('site' => $site));

        $body = self::h2(__('Votre demande d\'inscription', 'periscolaire-registration'))
            . '<p style="color:#1A1A1A;font-family:Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;margin:0 0 12px;">' . $intro . '</p>';

        if ($note !== '') {
            $body .= '<p style="color:#1A1A1A;font-size:14px;font-weight:bold;margin:16px 0 6px;">' . __('Motif communiqué :', 'periscolaire-registration') . '</p>'
                   . '<blockquote style="margin:0;padding:12px 16px;border:1px solid #E5DCC3;'
                   . 'background-color:#F5E7DC;color:#1A1A1A;font-size:14px;line-height:1.5;">'
                   . nl2br(esc_html($note))
                   . '</blockquote>';
        }

        return self::send($email, $subject, self::layout($body, $subject));
    }
}
