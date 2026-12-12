<?php
if (!defined('ABSPATH')) exit;

/**
 * Fiches enfants gérées par la famille depuis "Mes enfants" : correction
 * de l'état civil d'un enfant déjà onboardé et ajout d'un enfant (dont le
 * justificatif d'assurance scolaire, obligatoire dès la création).
 */
class Psc_Frontend_Enfants extends Psc_Frontend_Base {

    public static function init() {
        add_action('admin_post_nopriv_psc_parent_update_child_identity', array(__CLASS__, 'handle_parent_update_child_identity'));
        add_action('admin_post_psc_parent_update_child_identity', array(__CLASS__, 'handle_parent_update_child_identity'));
        add_action('admin_post_nopriv_psc_parent_add_child', array(__CLASS__, 'handle_parent_add_child'));
        add_action('admin_post_psc_parent_add_child', array(__CLASS__, 'handle_parent_add_child'));
    }

    /**
     * Correction par le parent d'une faute de frappe sur l'état civil
     * (prénom / nom / date de naissance) d'un enfant déjà onboardé, et des
     * signalement alimentaire minimal (sans détail médical). La
     * classe (désormais par année scolaire, cf. wp_psc_child_school_years)
     * et le statut actif/sorti ne sont plus modifiables par la famille :
     * la classe se pose à l'inscription / au passage d'année, le statut
     * relève de la mairie.
     */
    public static function handle_parent_update_child_identity() {
        $parent = self::authed_parent('psc_parent_update_child_identity');
        if (!$parent) self::parent_form_redirect('auth');

        $child_id  = psc_post_int('child_id');

        // Mêmes règles que la demande publique (psc_validate_child_identity()) :
        // une date absente ou invalide est refusée, jamais effacée en silence.
        $identity = psc_validate_child_identity(psc_post('prenom'), psc_post('nom'), psc_post('naissance'));
        if (!is_array($identity)) {
            self::parent_form_redirect($identity === 'child_bad_birthdate' ? 'child_bad_birthdate' : 'child_invalid');
        }
        $prenom    = $identity['prenom'];
        $nom       = $identity['nom'];
        $naissance = $identity['date_naissance'];

        global $wpdb;
        $t_child = psc_table('children');
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $t_child WHERE id = %d AND parent_id = %d", $child_id, $parent->id
        ));
        if (!$existing) self::parent_form_redirect('child_not_found');

        $food_signal = !empty($_POST['food_allergy_signal']) ? 1 : 0;

        // Le signalement est une demande de contact ; il ne constitue pas
        // une collecte de détail médical et ne modifie pas la décision
        // métier « cantine sans repas », réservée à la mairie.
        $previous_signal = !empty($existing->food_allergy_signal);

        $updated = $wpdb->update(
            $t_child,
            array(
                'prenom'                  => mb_substr($prenom, 0, 190),
                'nom'                     => mb_substr($nom, 0, 190),
                'date_naissance'          => $naissance ?: null,
                'food_allergy_signal'     => $food_signal,
            ),
            array('id' => $child_id),
            array('%s', '%s', '%s', '%d'),
            array('%d')
        );

        if ($updated !== false) {
            Psc_Audit::log('enfant.modification', array(
                'objet_type' => 'enfant',
                'objet_id'   => $child_id,
                'famille_id' => (int) $parent->id,
                'enfant_id'  => $child_id,
                'avant'      => array(
                    'prenom'        => $existing->prenom,
                    'nom'           => $existing->nom,
                    'date_naissance' => $existing->date_naissance,
                    'food_signal'  => $previous_signal,
                ),
                'apres'      => array(
                    'prenom'        => mb_substr($prenom, 0, 190),
                    'nom'           => mb_substr($nom, 0, 190),
                    'date_naissance' => $naissance ?: null,
                    'food_signal'  => $food_signal,
                ),
            ));
        }

        // Alerte mairie : à l'enregistrement d'un signal minimal
        // (nouveau ou modifié), notifier le service périscolaire pour
        // déclencher la prise de contact. Sans ce déclencheur, la
        // promesse faite au parent ("la mairie vous contactera") n'est
        // tenue par personne.
        if ($food_signal && !$previous_signal) {
            Psc_Mailer::notify_food_allergy($parent, $child_id);
        }

        self::parent_form_redirect('child_updated');
    }

    public static function handle_parent_add_child() {
        $parent = self::authed_parent('psc_parent_add_child');
        if (!$parent) self::parent_form_redirect('auth');

        $identity = psc_validate_child_identity(psc_post('new_prenom'), psc_post('new_nom'), psc_post('new_naissance'), psc_post('new_classe'));
        if (!is_array($identity)) self::parent_form_redirect($identity);
        $prenom    = $identity['prenom'];
        $nom       = $identity['nom'];
        $classe    = $identity['classe'];
        $naissance = $identity['date_naissance'];
        $sans_porc = isset($_POST['new_sans_porc']) ? 1 : 0;
        $vegan     = isset($_POST['new_vegan']) ? 1 : 0;

        $food_signal = !empty($_POST['new_food_signal']) ? 1 : 0;

        // Le justificatif d'assurance scolaire est obligatoire dès la
        // création de la fiche enfant, quel que soit le point d'entrée
        // (ici le portail connecté ; cf. Psc_Requests::handle_submit()
        // pour le wizard public). Validé AVANT toute écriture en base : pas
        // de fiche enfant orpheline si le fichier est absent/invalide.
        $file_check = Psc_Assurances::validate_upload(isset($_FILES['new_assurance_file']) ? $_FILES['new_assurance_file'] : null);
        if ($file_check !== true) {
            self::parent_form_redirect(Psc_Assurances::upload_error_notice($file_check));
        }

        $year_id = Psc_School_Years::active_id();
        if (!$year_id) self::parent_form_redirect('child_no_year');

        global $wpdb;
        $t_child = psc_table('children');
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $t_child WHERE parent_id = %d", $parent->id
        ));
        if ($count >= psc_max_children_per_user()) self::parent_form_redirect('child_limit');

        $child_id = self::create_child_with_document((int) $parent->id, array(
            'nom'                 => $nom,
            'prenom'              => $prenom,
            'date_naissance'      => $naissance,
            'sans_porc'           => $sans_porc,
            'vegan'               => $vegan,
            'food_allergy_signal' => $food_signal,
        ), $classe, $year_id, $_FILES['new_assurance_file']);
        if (!$child_id) self::parent_form_redirect('child_add_failed');

        if ($food_signal) Psc_Mailer::notify_food_allergy($parent, $child_id);

        if (!empty($_POST['new_copy_pickups'])) {
            $siblings = array_map(function ($c) { return (int) $c->id; }, self::children_of($parent->id, true));
            $copy = Psc_Pickup_Persons::copy_from_siblings($child_id, $siblings, 'parent');
            if ($copy['skipped']) self::parent_form_redirect('child_added_pickups_partial');
            if ($copy['added']) self::parent_form_redirect('child_added_with_pickups');
        }

        self::parent_form_redirect('child_added');
    }

    /**
     * Fiche enfant, inscription à l'année et justificatif : tout ou rien
     * (P1-13). Un échec d'écriture du fichier ou de la base ne laisse ni
     * enfant sans justificatif, ni fichier orphelin, et la famille ne lit
     * jamais « Enfant ajouté » pour un ajout incomplet.
     *
     * @return int Identifiant de l'enfant créé, 0 en cas d'échec.
     */
    public static function create_child_with_document($parent_id, array $fields, $classe, $year_id, $file) {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        $inserted = $wpdb->insert(psc_table('children'), array_merge($fields, array(
            'parent_id'  => (int) $parent_id,
            'created_at' => current_time('mysql'),
        )));
        $child_id = false === $inserted ? 0 : (int) $wpdb->insert_id;

        // Le fichier en dernier : store_upload() se défait seul en cas
        // d'échec, et seul un COMMIT refusé peut encore l'orpheliner.
        $ok = $child_id
            && Psc_School_Years::enroll($child_id, $year_id, $classe, 'inscrit')
            && Psc_Assurances::store_upload($child_id, $file, $year_id) === true;
        if ($ok && false !== $wpdb->query('COMMIT')) {
            return $child_id;
        }
        $wpdb->query('ROLLBACK');
        return 0;
    }
}
