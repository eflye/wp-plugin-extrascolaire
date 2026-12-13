<?php
if (!defined('ABSPATH')) exit;

/**
 * Commande fournisseur hebdomadaire : nombre de repas de cantine par
 * classe, poussée par e-mail au prestataire sur action manuelle de
 * l'admin — jamais automatique, jamais de cron (même principe que
 * Psc_Menus). Chaque envoi archive un instantané figé (comptage et
 * e-mail effectivement envoyés) : l'historique doit rester exact même si
 * des inscriptions changent après coup.
 */
class Psc_Supplier_Orders {

    const JOURS = array('lundi', 'mardi', 'jeudi', 'vendredi');

    /** Décalage en jours depuis le lundi de la semaine. */
    const JOUR_OFFSETS = array('lundi' => 0, 'mardi' => 1, 'jeudi' => 3, 'vendredi' => 4);

    public static function jour_labels() {
        return array(
            'lundi'    => __('Lundi', 'periscolaire-registration'),
            'mardi'    => __('Mardi', 'periscolaire-registration'),
            'jeudi'    => __('Jeudi', 'periscolaire-registration'),
            'vendredi' => __('Vendredi', 'periscolaire-registration'),
        );
    }

    /**
     * Prestations qui ouvrent droit au goûter, par enfant et par jour.
     * Le goûter est servi à la garderie du soir — un enfant attendu ce
     * jour-là (déclaration directe ou forfait réalisable, cf.
     * Psc_Planning::is_declared) en reçoit un. Filtrable : une structure qui sert
     * aussi (ou seulement) un goûter le matin ajuste la liste ici, sans
     * toucher au reste du comptage.
     */
    public static function gouter_services() {
        return (array) apply_filters('psc_gouter_services', array('GS'));
    }

    /**
     * Calcule les quantités à commander pour la semaine donnée (n'importe
     * quelle date de la semaine, ramenée au lundi), via la source de vérité
     * unique (Psc_Planning::is_declared). Une ligne par jour de service, ventilation
     * par régime :
     *
     *   - sans régime particulier → Standard ;
     *   - régime « sans porc » → Sans porc ;
     *   - régime « sans viande » (colonne vegan, libellé côté famille) →
     *     Végétarien — le vocabulaire du fournisseur s'applique à la
     *     génération ;
     *   - statut « cantine sans repas » (posé par la mairie après l'échange
     *     sur l'alimentation) → compté dans AUCUNE colonne repas ni goûter :
     *     l'enfant apporte les siens (« garderie cantine ») et reste sur les
     *     listes de présence. Le signalement de la famille ne change rien
     *     tant que la mairie n'a pas posé ce statut.
     *
     * Les trois régimes sont mutuellement exclusifs : chaque enfant inscrit
     * au déjeuner compte pour exactement un des trois, Total midi = somme
     * des trois. Le goûter suit la garderie du soir (gouter_services()).
     * Seuls les jours d'école ouverts figurent en ligne — un jour férié
     * n'est pas une ligne, et un jour sans inscrit affiche 0 (une
     * information de commande, pas un tiret).
     *
     * Plus aucun découpage par classe : le fournisseur livre pour
     * l'établissement.
     */
    public static function compute_counts($semaine_debut) {
        $semaine = psc_week_start($semaine_debut);
        if (!$semaine) {
            return new WP_Error('psc_invalid_week', __('Date de semaine invalide.', 'periscolaire-registration'));
        }

        global $wpdb;
        $t_child = psc_table('children');
        $t_par   = psc_table('parents');

        // Seuls les jours d'école réellement ouverts (vacances, jours fériés
        // et fermetures ponctuelles exclus) : pas de ligne à commander pour
        // un jour sans service.
        $jours_dates = psc_open_days($semaine);
        $jours       = array_keys($jours_dates);

        $rows = array();
        foreach ($jours as $j) {
            $rows[$j] = array('standard' => 0, 'sans_porc' => 0, 'vegetarien' => 0, 'midi' => 0, 'gouter' => 0);
        }

        if (!empty($jours_dates)) {
            // Familles désactivées comprises : leurs enfants restent
            // attendus et facturés, seuls la connexion et les e-mails sont
            // coupés. L'année est celle du premier jour ouvert et non du
            // lundi : la semaine de la rentrée commence souvent avant la
            // date de début de l'année (RES-06).
            $children = $wpdb->get_results(
                "SELECT c.id, c.sans_porc, c.vegan
                 FROM $t_child c
                 JOIN $t_par p ON p.id = c.parent_id
                 WHERE " . Psc_School_Years::inscrit_sql('c.id', Psc_School_Years::id_for_date(reset($jours_dates)))
            );
            if ($children) {
                $child_ids = array_map(function ($c) { return (int) $c->id; }, $children);
                $declared = Psc_Planning::declared_map($child_ids, array_values($jours_dates));
                Psc_Sans_Repas::periods($child_ids); // préchargé : un seul aller-retour pour on()

                foreach ($children as $child) {
                    // Les trois régimes sont mutuellement exclusifs. Sans
                    // viande (vegan) est la restriction la plus large : elle
                    // l'emporte si un jeu de données incohérent cumule les
                    // deux cases.
                    $kind = ((int) $child->vegan === 1)
                        ? 'vegetarien'
                        : (((int) $child->sans_porc === 1) ? 'sans_porc' : 'standard');

                    foreach ($jours_dates as $jour => $date) {
                        $day = isset($declared[$child->id][$date]) ? $declared[$child->id][$date] : array();
                        if (psc_day_meal($day)) {
                            $rows[$jour][$kind]++;
                            $rows[$jour]['midi']++;
                        }
                        // « Cantine sans repas » : ni repas (déjà converti en
                        // MSR) ni goûter, apportés par la famille.
                        if (Psc_Sans_Repas::on((int) $child->id, $date)) continue;
                        foreach (self::gouter_services() as $svc) {
                            if (!empty($day[$svc])) {
                                $rows[$jour]['gouter']++;
                                break; // un seul goûter par enfant et par jour
                            }
                        }
                    }
                }
            }
        }

        // Total semaine, colonne par colonne.
        $totaux = array('standard' => 0, 'sans_porc' => 0, 'vegetarien' => 0, 'midi' => 0, 'gouter' => 0);
        foreach ($rows as $row) {
            foreach ($totaux as $k => $v) $totaux[$k] += $row[$k];
        }

        return array(
            'semaine_debut'   => $semaine,
            'jours'           => $jours_dates,
            'rows'            => $rows,
            'totaux'          => $totaux,
            'total'           => $totaux['midi'],
            'total_standard'  => $totaux['standard'],
            'total_sans_porc' => $totaux['sans_porc'],
            'total_vegetarien' => $totaux['vegetarien'],
            'total_gouters'   => $totaux['gouter'],
        );
    }

    public static function get($id) {
        global $wpdb;
        $id = absint($id);
        if (!$id) return null;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . psc_table('supplier_orders') . ' WHERE id = %d', $id));
    }

    public static function recent($limit = 20) {
        global $wpdb;
        $limit = max(1, min(100, (int) $limit));
        // Par id : une commande en attente ou en échec (sent_at NULL) reste
        // à sa place dans l'historique au lieu de tomber en fin de liste.
        return $wpdb->get_results('SELECT * FROM ' . psc_table('supplier_orders') . " ORDER BY id DESC LIMIT $limit");
    }

    /**
     * Calcule la commande de la semaine, l'ENREGISTRE (instantané des
     * quantités et du mail, sent_at NULL), puis l'envoie par Psc_Envois.
     * Enregistrer d'abord : si l'écriture échoue, rien n'est parti ; si le
     * mail échoue, la commande reste dans l'historique, en échec et
     * relançable, sans nouveau calcul. Le même formulaire soumis deux fois
     * (même $lot) ne crée ni ne renvoie une seconde commande.
     *
     * Renvoie l'id de la commande, ou WP_Error.
     */
    public static function send($semaine_debut, $lot = '') {
        global $wpdb;
        $lot = Psc_Envois::lot($lot);

        $existing = $wpdb->get_var($wpdb->prepare(
            'SELECT objet_id FROM ' . psc_table('envois') . ' WHERE objet_type = %s AND lot = %s LIMIT 1',
            'commande_fournisseur', $lot
        ));
        if ($existing) {
            return self::finish((int) $existing, Psc_Envois::bilan('commande_fournisseur', (int) $existing, $lot));
        }

        $data = self::compute_counts($semaine_debut);
        if (is_wp_error($data)) return $data;

        $supplier_email = get_option('psc_supplier_email', '');
        if (!$supplier_email || !is_email($supplier_email)) {
            return new WP_Error(
                'psc_no_supplier_email',
                __("Aucune adresse e-mail fournisseur n'est configurée (Cantine & garderie › Commande fournisseur › Réglages).", 'periscolaire-registration')
            );
        }

        $built = Psc_Mailer::build_supplier_order($data);
        $inserted = $wpdb->insert(psc_table('supplier_orders'), array(
            'semaine_debut'  => $data['semaine_debut'],
            'counts_json'    => wp_json_encode($data),
            'total_repas'    => $data['total'],
            'supplier_email' => $supplier_email,
            'email_subject'  => $built['subject'],
            'email_body'     => $built['html'],
            'sent_at'        => null,
        ), array('%s', '%s', '%d', '%s', '%s', '%s', '%s'));
        if (false === $inserted) {
            return new WP_Error('psc_order_not_saved', __('La commande n’a pas pu être enregistrée : rien n’a été envoyé.', 'periscolaire-registration'));
        }
        $order_id = (int) $wpdb->insert_id;

        return self::finish($order_id, Psc_Envois::lancer('commande_fournisseur', $order_id, $lot, null));
    }

    /** Relance l'envoi d'une commande en échec (même contenu, même lot). */
    public static function relancer($order_id) {
        return self::finish((int) $order_id, Psc_Envois::relancer_echecs('commande_fournisseur', (int) $order_id));
    }

    private static function finish($order_id, $bilan) {
        if ($bilan['total'] > 0 && $bilan[Psc_Envois::ACCEPTE] === $bilan['total']) return $order_id;
        return new WP_Error('psc_mail_failed', __("L'envoi du mail a échoué.", 'periscolaire-registration'));
    }

    /**
     * Expéditeur d'une commande (cf. Psc_Envois::sender()) : renvoie le
     * contenu enregistré, puis date l'envoi.
     */
    public static function deliver($order_id, $famille_id = null) {
        global $wpdb;
        $order = self::get($order_id);
        if (!$order) return new WP_Error('commande_introuvable', 'Commande introuvable');
        if (!is_email($order->supplier_email)) return new WP_Error('adresse_invalide', 'Adresse invalide');
        if (!Psc_Mailer::send_raw($order->supplier_email, $order->email_subject, $order->email_body)) {
            return new WP_Error('mail_refuse', 'Envoi refusé');
        }
        $wpdb->update(psc_table('supplier_orders'), array('sent_at' => current_time('mysql')), array('id' => (int) $order_id), array('%s'), array('%d'));
        return true;
    }

    /* ------------------------------------------------------------------
     * Annulation de la cantine pour une classe entière (sortie scolaire,
     * fermeture ponctuelle...)
     * ------------------------------------------------------------------ */

    /**
     * Enfants de la classe attendus au midi pour un jour donné, à la cantine
     * ou en midi sans repas (source de vérité unique : Psc_Planning::is_declared) —
     * utilisé pour avertir l'admin avant annulation. ->service : créneau du
     * midi à retirer (CANT, ou MSR pour un enfant « cantine sans repas »,
     * absent lui aussi le jour d'une sortie). ->forfait : l'enfant est au
     * forfait ce jour-là (il garde ses garderies, facturées au tarif
     * unitaire).
     */
    public static function cantine_registrations_for_class_day($date, $classe) {
        $date = psc_valid_date($date);
        if (!$date) return array();
        $year = Psc_School_Years::for_date($date);
        $year_id = $year ? (int) $year->id : 0;
        if (!$year_id) return array();

        global $wpdb;
        $t_child = psc_table('children');
        $t_par   = psc_table('parents');
        $t_cy    = psc_table('child_school_years');

        $children = $wpdb->get_results($wpdb->prepare(
            "SELECT c.id AS child_id, c.nom AS child_nom, c.prenom AS child_prenom,
                    p.id AS parent_id, p.email, p.second_parent_email, p.nom AS parent_nom, p.active AS parent_active
             FROM $t_child c
             JOIN $t_par p ON p.id = c.parent_id
             JOIN $t_cy cy ON cy.child_id = c.id AND cy.school_year_id = %d
             WHERE cy.classe = %s
               AND cy.statut = 'inscrit'
             ORDER BY p.email, c.nom",
            $year_id, $classe
        ));
        if (!$children) return array();

        $out = array();
        foreach ($children as $child) {
            // Un enfant au forfait est concerné comme les autres : son
            // forfait couvre la cantine, qui est retirée ; la journée est
            // alors facturée garderies seules (psc_billing_services).
            if (Psc_Planning::is_declared((int) $child->child_id, $date, 'CANT')) {
                $child->service = 'CANT';
            } elseif (Psc_Planning::is_declared((int) $child->child_id, $date, psc_midi_sans_repas_code())) {
                $child->service = psc_midi_sans_repas_code();
            } else {
                continue;
            }
            $child->forfait = Psc_Planning::is_declared((int) $child->child_id, $date, psc_forfait_code());
            $out[] = $child;
        }
        return $out;
    }

    /**
     * Annule la cantine pour toute une classe un jour donné : écrit une
     * exception de RETRAIT pour chaque enfant concerné (elles ne seront
     * jamais facturées) et notifie chaque famille par e-mail avec le motif
     * indiqué. La mairie n'est pas soumise au verrou de 48 h — elle annule
     * au dernier moment. Seules les familles dont l'enfant a bien perdu sa
     * cantine sont prévenues. Renvoie array('annules' => enfants retirés,
     * 'refus' => retraits non enregistrés, 'mails_echoues' => e-mails
     * refusés), ou WP_Error si la date ou le motif manque.
     */
    public static function cancel_class_meals($date, $classe, $reason) {
        $date = psc_valid_date($date);
        if (!$date) {
            return new WP_Error('psc_invalid_date', __('Date invalide.', 'periscolaire-registration'));
        }
        $reason = trim((string) $reason);
        if ($reason === '') {
            return new WP_Error('psc_reason_required', __('Merci d\'indiquer un motif.', 'periscolaire-registration'));
        }

        $rows = self::cantine_registrations_for_class_day($date, $classe);
        $result = array('annules' => 0, 'refus' => 0, 'mails_echoues' => 0);

        // Une exception de retrait par (enfant, date), sur le créneau du midi
        // de l'enfant (cantine ou midi sans repas) : la résolution repasse à
        // false, la facturation et les listes s'ajustent seules.
        $by_family = array();
        foreach ($rows as $r) {
            $written = Psc_Planning::toggle_exception((int) $r->child_id, $date, $r->service, false, true);
            if (!in_array($written['status'] ?? '', array('added', 'removed'), true)) {
                $result['refus']++;
                continue;
            }
            $result['annules']++;
            // Repas retiré aussi pour une famille désactivée (il était
            // commandé), sans e-mail.
            if (empty($r->parent_active)) continue;
            if (!isset($by_family[$r->parent_id])) {
                $by_family[$r->parent_id] = array(
                    'email'  => $r->email,
                    'emails' => psc_family_emails($r, 'fermeture'),
                    'nom'    => $r->parent_nom,
                    'items' => array(),
                );
            }
            $by_family[$r->parent_id]['items'][] = $r;
        }

        $classe_labels = Psc_School_Years::classe_options();
        $classe_label  = ($classe === '') ? __('Non renseignée', 'periscolaire-registration') : ($classe_labels[$classe] ?? $classe);

        foreach ($by_family as $fam) {
            if (!Psc_Mailer::send_cantine_cancelled($fam, $date, $classe_label, $reason)) $result['mails_echoues']++;
        }

        return $result;
    }
}
