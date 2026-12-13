<?php
/**
 * Migration de schéma 4.26.0.
 *
 * Chargée à la demande par Psc_Installer::run_migration() pendant une
 * montée de version ou une activation — jamais à chaque requête. Son
 * exécution est jugée par Psc_Installer::run_step() : retour false ou
 * erreur SQL = étape en échec, reprise à la prochaine occasion.
 */
if (!defined('ABSPATH')) exit;

class Psc_Migration_4_26_0 {

    /**
     * 4.26.0 — paiement des factures (FAC-03, FAC-07, CPT-05) : montant
     * pointé, mode de paiement figé à l'envoi, date d'export pain.008.
     * Les colonnes sont ajoutées par dbDelta() ; cette étape reprend
     * l'existant :
     *  - facture déjà pointée « paiement reçu » : montant reçu = son total
     *    actuel, seul montant connu ;
     *  - facture envoyée : mode de paiement = mode actuel du foyer, le mode
     *    en vigueur à l'envoi n'ayant jamais été enregistré.
     * sepa_exported_at n'a pas de reprise : aucun export pain.008 n'a été
     * daté jusqu'ici. Idempotente : seules les valeurs encore vides sont
     * renseignées.
     *
     * @return bool Faux : étape en échec (run_step() juge aussi les erreurs SQL).
     */
    public static function run() {
        global $wpdb;
        $t_inv = psc_table('invoices');
        $t_par = psc_table('parents');

        $received = $wpdb->query(
            "UPDATE $t_inv SET payment_received_amount = total
             WHERE payment_received_at IS NOT NULL AND payment_received_amount IS NULL"
        );
        $modes = $wpdb->query(
            "UPDATE $t_inv i JOIN $t_par p ON p.id = i.parent_id
             SET i.payment_mode = CASE WHEN p.payment_mode = 'prelevement' THEN 'prelevement' ELSE 'autre' END
             WHERE i.sent_at IS NOT NULL AND i.payment_mode IS NULL"
        );
        return $received !== false && $modes !== false;
    }
}
