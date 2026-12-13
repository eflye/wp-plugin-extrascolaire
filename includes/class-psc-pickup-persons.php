<?php
if (!defined('ABSPATH')) exit;

/**
 * Personnes autorisées à récupérer un enfant en fin de garderie.
 *
 * Deux tables : wp_psc_pickup_persons (liste courante, soft-delete via
 * statut) et wp_psc_pickup_history (journal append-only). Point d'entrée
 * UNIQUE pour toute écriture sur ces deux tables — famille (portail),
 * mairie (aucune écriture dans ce périmètre, lecture seule) et
 * approbation de demande (Psc_Requests) passent tous par add()/update()/
 * remove(), qui garantissent qu'aucune modification de la liste courante
 * n'existe sans son entrée d'historique correspondante. Aucune méthode
 * d'update/delete n'existe sur pickup_history : c'est ce qui la rend
 * inviolable, pas un verrou technique.
 */
class Psc_Pickup_Persons {

    /* ---------------- Lecture ---------------- */

    /** Liste courante (active) d'un enfant. */
    public static function for_child($child_id) {
        global $wpdb;
        $child_id = absint($child_id);
        if (!$child_id) return array();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM " . psc_table('pickup_persons') . "
             WHERE child_id = %d AND statut = 'active' ORDER BY nom, prenom",
            $child_id
        ));
    }

    /**
     * Synthétise les entrées "Parent" (le titulaire du compte, et le
     * second parent s'il est renseigné) d'une ligne wp_psc_parents — jamais
     * des lignes wp_psc_pickup_persons. Partagé par authorized_for_child()
     * (par enfant, ex. SIDSCM) et Psc_Frontend::shortcode() (vue foyer,
     * "Habilitations", qui a déjà $parent en main et n'a pas besoin de
     * repasser par un enfant particulier — un foyer sans enfant actif doit
     * quand même voir ses deux parents).
     */
    public static function parent_entries($parent) {
        $list = array(array(
            'role'      => __('Parent', 'periscolaire-registration'),
            'prenom'    => (string) $parent->prenom,
            'nom'       => (string) $parent->nom,
            'telephone' => (string) ($parent->telephone_mobile ?: $parent->telephone_fixe),
            'removable' => false,
            'id'        => null,
        ));
        if (Psc_Parents::has_second_parent($parent)) {
            $list[] = array(
                'role'      => __('Parent', 'periscolaire-registration'),
                'prenom'    => (string) $parent->second_parent_prenom,
                'nom'       => (string) $parent->second_parent_nom,
                'telephone' => (string) $parent->second_parent_telephone,
                'removable' => false,
                'id'        => null,
            );
        }
        return $list;
    }

    /**
     * Liste complète des personnes autorisées à récupérer un enfant :
     * le(s) parent(s) du foyer (synthétisés depuis wp_psc_parents — jamais
     * des lignes wp_psc_pickup_persons, jamais supprimables depuis cette
     * liste, jamais dans l'historique) suivis des tiers réellement
     * enregistrés via add()/update()/remove(). Source unique pour
     * "Habilitations" (vue foyer) et l'écran SIDSCM (vue par enfant) —
     * toujours lue à la demande, jamais une copie figée à l'inscription.
     */
    public static function authorized_for_child($child_id) {
        $child_id = absint($child_id);
        if (!$child_id) return array();
        $lists = self::authorized_for_children(array($child_id));
        return $lists[$child_id] ?? array();
    }

    /**
     * authorized_for_child() pour une liste d'enfants, en trois requêtes
     * quel que soit leur nombre (enfants, foyers, tiers) : l'écran SIDSCM
     * en faisait trois PAR enfant attendu à la garderie du soir.
     * Retour : [child_id => liste], même forme et même ordre.
     */
    public static function authorized_for_children(array $child_ids) {
        global $wpdb;
        $child_ids = array_values(array_unique(array_filter(array_map('intval', $child_ids))));
        $out = array_fill_keys($child_ids, array());
        if (!$child_ids) return $out;
        $ph = implode(',', array_fill(0, count($child_ids), '%d'));

        $children = $wpdb->get_results($wpdb->prepare(
            'SELECT id, parent_id FROM ' . psc_table('children') . " WHERE id IN ($ph)", $child_ids
        ));
        $parent_of = array();
        foreach ((array) $children as $c) $parent_of[(int) $c->id] = (int) $c->parent_id;

        $parent_ids = array_values(array_unique(array_filter($parent_of)));
        $parents = array();
        if ($parent_ids) {
            $pph = implode(',', array_fill(0, count($parent_ids), '%d'));
            foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . psc_table('parents') . " WHERE id IN ($pph)", $parent_ids)) as $p) {
                $parents[(int) $p->id] = $p;
            }
        }

        $thirds = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . psc_table('pickup_persons') . " WHERE child_id IN ($ph) AND statut = 'active' ORDER BY nom, prenom",
            $child_ids
        ));

        foreach ($child_ids as $cid) {
            $pid = $parent_of[$cid] ?? 0;
            if ($pid && isset($parents[$pid])) {
                $out[$cid] = self::parent_entries($parents[$pid]);
            }
        }
        foreach ((array) $thirds as $p) {
            $out[(int) $p->child_id][] = array(
                'role'      => $p->lien !== '' ? $p->lien : __('Autre', 'periscolaire-registration'),
                'prenom'    => $p->prenom,
                'nom'       => $p->nom,
                'telephone' => $p->telephone,
                'removable' => true,
                'id'        => (int) $p->id,
            );
        }
        return $out;
    }

    public static function get($id) {
        global $wpdb;
        $id = absint($id);
        if (!$id) return null;
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . psc_table('pickup_persons') . ' WHERE id = %d', $id
        ));
    }

    /** Historique complet d'un enfant, du plus récent au plus ancien. */
    public static function history_for_child($child_id) {
        global $wpdb;
        $child_id = absint($child_id);
        if (!$child_id) return array();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM " . psc_table('pickup_history') . "
             WHERE child_id = %d ORDER BY id DESC",
            $child_id
        ));
    }

    /* ---------------- Validation ---------------- */

    /**
     * Normalise un tableau de champs POST-controlled en valeurs sûres pour
     * écriture — jamais fait confiance à la forme d'entrée, que ce soit
     * depuis le portail famille ou depuis le sous-tableau
     * personnes_autorisees d'une demande d'inscription.
     */
    protected static function sanitize_fields($fields) {
        return array(
            'nom'            => mb_substr(sanitize_text_field($fields['nom'] ?? ''), 0, 191),
            'prenom'         => mb_substr(sanitize_text_field($fields['prenom'] ?? ''), 0, 191),
            'lien'           => mb_substr(sanitize_text_field($fields['lien'] ?? ''), 0, 100),
            'telephone'      => mb_substr(sanitize_text_field($fields['telephone'] ?? ''), 0, 40),
        );
    }

    protected static function is_valid($clean) {
        return $clean['nom'] !== '' && $clean['prenom'] !== '' && $clean['telephone'] !== ''
            && psc_valid_phone($clean['telephone']) !== false;
    }

    /**
     * La même personne (prénom, nom, téléphone normalisé) est-elle déjà
     * autorisée pour cet enfant ?
     */
    public static function is_already_authorized($child_id, $fields) {
        global $wpdb;
        $clean = self::sanitize_fields($fields);
        $key = psc_pickup_person_key($clean['prenom'], $clean['nom'], $clean['telephone']);
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT prenom, nom, telephone FROM ' . psc_table('pickup_persons') . " WHERE child_id = %d AND statut = 'active'",
            absint($child_id)
        ));
        foreach ((array) $rows as $row) {
            if (psc_pickup_person_key($row->prenom, $row->nom, $row->telephone) === $key) {
                return true;
            }
        }
        return false;
    }

    /**
     * Personnes autorisées actives d'un ensemble d'enfants, une fois chacune
     * (la même personne déclarée pour plusieurs enfants n'apparaît qu'une fois).
     *
     * @param int[] $child_ids Enfants du même foyer, contrôlés par l'appelant.
     * @return object[] Lignes pickup_persons, triées par nom puis prénom.
     */
    public static function distinct_for_children(array $child_ids) {
        global $wpdb;
        $child_ids = array_values(array_unique(array_filter(array_map('intval', $child_ids))));
        if (!$child_ids) return array();
        $ph = implode(',', array_fill(0, count($child_ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . psc_table('pickup_persons') . " WHERE child_id IN ($ph) AND statut = 'active' ORDER BY nom, prenom, id",
            $child_ids
        ));
        $out = array();
        foreach ((array) $rows as $row) {
            $key = psc_pickup_person_key($row->prenom, $row->nom, $row->telephone);
            if (!isset($out[$key])) $out[$key] = $row;
        }
        return array_values($out);
    }

    /**
     * Reprend pour un enfant les personnes autorisées de sa fratrie : une
     * nouvelle fiche par personne, chacune avec son entrée « ajout » dans
     * l'historique de cet enfant (via add()). Les fiches de la fratrie ne
     * sont pas modifiées.
     *
     * @param int[] $sibling_ids Enfants du même foyer, contrôlés par l'appelant.
     * @return array{added:int,skipped:int} skipped : plafond atteint ou échec d'écriture.
     */
    public static function copy_from_siblings($child_id, array $sibling_ids, $source = 'parent', $actor_parent_id = null) {
        $child_id = absint($child_id);
        $result = array('added' => 0, 'skipped' => 0);
        if (!$child_id) return $result;
        $sibling_ids = array_diff(array_map('intval', $sibling_ids), array($child_id));
        foreach (self::distinct_for_children($sibling_ids) as $person) {
            $fields = array(
                'prenom'    => $person->prenom,
                'nom'       => $person->nom,
                'lien'      => $person->lien,
                'telephone' => $person->telephone,
            );
            if (self::is_already_authorized($child_id, $fields)) continue;
            $added = self::add($child_id, $fields, $source, $actor_parent_id);
            if (is_wp_error($added)) {
                $result['skipped']++;
            } else {
                $result['added']++;
            }
        }
        return $result;
    }

    /* ---------------- Écriture (liste courante + historique) ---------------- */

    /**
     * Ajoute une personne autorisée. $source = 'parent' (portail famille)
     * ou 'mairie'. $actor_parent_id permet d'attribuer l'action à une
     * famille précise sans session live — cas de l'approbation d'une
     * demande (Psc_Requests::handle_approve()) : c'est la mairie qui
     * clique "Valider", mais l'information vient bien de la famille, dont
     * on connaît déjà l'identité à cet instant. Sans cet override,
     * resolve_actor() retombe sur Psc_Parents::current() (session live du
     * portail). Renvoie l'id créé, ou WP_Error.
     */
    public static function add($child_id, $fields, $source, $actor_parent_id = null) {
        global $wpdb;
        $child_id = absint($child_id);
        if (!$child_id) return new WP_Error('psc_invalid', __('Enfant invalide.', 'periscolaire-registration'));

        $clean = self::sanitize_fields($fields);
        if (!self::is_valid($clean)) {
            return new WP_Error('psc_invalid', __('Nom, prénom et téléphone sont obligatoires.', 'periscolaire-registration'));
        }

        $t_pickup = psc_table('pickup_persons');
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $t_pickup WHERE child_id = %d AND statut = 'active'", $child_id
        ));
        if ($count >= psc_max_pickup_persons_per_child()) {
            return new WP_Error('psc_limit', __('Nombre maximum de personnes autorisées atteint pour cet enfant.', 'periscolaire-registration'));
        }

        $now = current_time('mysql');
        $wpdb->insert($t_pickup, array_merge($clean, array(
            'child_id'   => $child_id,
            'statut'     => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        )), array('%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s'));

        $person_id = (int) $wpdb->insert_id;
        if (!$person_id) return new WP_Error('psc_failed', __("Échec de l'enregistrement.", 'periscolaire-registration'));

        self::log($child_id, $person_id, 'ajout', $clean, $source, $actor_parent_id);
        return $person_id;
    }

    /**
     * Modifie en place une personne active existante. Ne s'applique
     * jamais à une personne déjà retirée (pas de "réactivation" par ce
     * chemin — cf. hors périmètre du plan). $actor_parent_id : cf. add().
     */
    public static function update($person_id, $fields, $source, $actor_parent_id = null) {
        global $wpdb;
        $person = self::get($person_id);
        if (!$person || $person->statut !== 'active') {
            return new WP_Error('psc_invalid', __('Personne introuvable ou déjà retirée.', 'periscolaire-registration'));
        }

        $clean = self::sanitize_fields($fields);
        if (!self::is_valid($clean)) {
            return new WP_Error('psc_invalid', __('Nom, prénom et téléphone sont obligatoires.', 'periscolaire-registration'));
        }

        $updated = $wpdb->update(
            psc_table('pickup_persons'),
            array_merge($clean, array('updated_at' => current_time('mysql'))),
            array('id' => (int) $person->id),
            array('%s', '%s', '%s', '%s', '%s'),
            array('%d')
        );
        // L'historique ne décrit jamais une modification qui n'a pas eu lieu.
        if (false === $updated) {
            return new WP_Error('psc_failed', __("Échec de l'enregistrement.", 'periscolaire-registration'));
        }

        self::log((int) $person->child_id, (int) $person->id, 'modification', $clean, $source, $actor_parent_id);
        return true;
    }

    /**
     * Retrait = soft-delete. La ligne pickup_persons n'est jamais
     * supprimée physiquement, seulement basculée en statut 'retiree' —
     * elle reste la cible (pickup_person_id) de toutes ses entrées
     * d'historique passées et de celle générée ici. $actor_parent_id :
     * cf. add().
     */
    public static function remove($person_id, $source, $actor_parent_id = null) {
        global $wpdb;
        $person = self::get($person_id);
        if (!$person || $person->statut !== 'active') {
            return new WP_Error('psc_invalid', __('Personne introuvable ou déjà retirée.', 'periscolaire-registration'));
        }

        $actor = self::resolve_actor($source, $actor_parent_id);
        $now = current_time('mysql');
        $wpdb->update(
            psc_table('pickup_persons'),
            array(
                'statut'      => 'retiree',
                'retiree_le'  => $now,
                'retiree_par' => $actor['label'],
                'updated_at'  => $now,
            ),
            array('id' => (int) $person->id),
            array('%s', '%s', '%s', '%s'),
            array('%d')
        );

        $snapshot = array(
            'nom'            => $person->nom,
            'prenom'         => $person->prenom,
            'lien'           => $person->lien,
            'telephone'      => $person->telephone,
        );
        self::log((int) $person->child_id, (int) $person->id, 'retrait', $snapshot, $source, $actor_parent_id, $actor);
        return true;
    }

    /* ---------------- Historique (append-only — aucune autre méthode d'écriture) ---------------- */

    /**
     * Résout l'acteur d'une action : le parent connecté (portail famille),
     * ou — si $parent_id_override est fourni (cas de l'approbation d'une
     * demande, sans session live) — ce parent précis, ou à défaut
     * l'utilisateur WordPress connecté (mairie). Le libellé est figé dans
     * l'historique au moment de l'action : un changement de nom/e-mail
     * ultérieur du compte ne réécrit jamais une entrée passée. Il nomme le
     * responsable dont la session a agi, second parent compris ; il reste
     * propre à pickup_history et n'entre jamais dans le journal d'audit.
     */
    protected static function resolve_actor($source, $parent_id_override = null) {
        if ($source === 'parent') {
            $parent = $parent_id_override ? Psc_Parents::get_by_id($parent_id_override) : Psc_Parents::current();
            $label = 'Famille';
            if ($parent) {
                $label = !$parent_id_override && Psc_Parents::session_login_role() === 'second'
                    ? trim($parent->second_parent_prenom . ' ' . $parent->second_parent_nom) . ' (' . $parent->second_parent_email . ')'
                    : trim($parent->prenom . ' ' . $parent->nom) . ' (' . $parent->email . ')';
            }
            return array(
                'parent_id'  => $parent ? (int) $parent->id : null,
                'wp_user_id' => null,
                'label'      => $label,
            );
        }

        $user = wp_get_current_user();
        return array(
            'parent_id'  => null,
            'wp_user_id' => ($user && $user->ID) ? (int) $user->ID : null,
            'label'      => ($user && $user->ID) ? ($user->display_name ?: $user->user_login) : 'Mairie',
        );
    }

    /**
     * Seul point d'écriture sur wp_psc_pickup_history — volontairement
     * protected et jamais appelé en dehors de add()/update()/remove()
     * ci-dessus : impossible de modifier la liste courante sans que cette
     * méthode s'exécute dans la foulée. $actor déjà résolu est accepté en
     * option (remove() en a déjà besoin pour retiree_par) pour éviter de
     * résoudre l'acteur deux fois.
     */
    protected static function log($child_id, $person_id, $action, $snapshot_fields, $source, $parent_id_override = null, $actor = null) {
        global $wpdb;
        if ($actor === null) {
            $actor = self::resolve_actor($source, $parent_id_override);
        }

        $wpdb->insert(psc_table('pickup_history'), array(
            'child_id'          => $child_id,
            'pickup_person_id'  => $person_id,
            'action'            => $action,
            'person_snapshot'   => wp_json_encode($snapshot_fields),
            'source'            => $source,
            'acteur_parent_id'  => $actor['parent_id'],
            'acteur_wp_user_id' => $actor['wp_user_id'],
            'acteur_label'      => $actor['label'],
            'created_at'        => current_time('mysql'),
        ), array('%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s'));
        $history_id = (int) $wpdb->insert_id;

        // Pointeur vers l'historique dédié, jamais de doublon de l'instantané
        // (déjà en liste blanche stricte dans person_snapshot, hors du
        // périmètre de psc_audit_field_policy()) : l'audit dit QUE quelque
        // chose a changé sur cette personne, pickup_history dit QUOI.
        $action_codes = array('ajout' => 'personne_autorisee.creation', 'modification' => 'personne_autorisee.modification', 'retrait' => 'personne_autorisee.retrait');
        $child = $wpdb->get_row($wpdb->prepare('SELECT parent_id FROM ' . psc_table('children') . ' WHERE id = %d', $child_id));
        Psc_Audit::log(isset($action_codes[$action]) ? $action_codes[$action] : 'inconnu.action', array(
            'objet_type' => 'personne_autorisee', 'objet_id' => $person_id,
            'famille_id' => $child ? (int) $child->parent_id : null, 'enfant_id' => $child_id,
            'meta' => array('pickup_history_id' => $history_id),
            // Sans le libellé nominatif de l'acteur (RGPD-04) : le journal
            // identifie déjà la session qui agit dans acteur_libelle.
            'resume' => $action === 'ajout' ? __('Personne autorisée ajoutée.', 'periscolaire-registration') : ($action === 'retrait' ? __('Personne autorisée retirée.', 'periscolaire-registration') : __('Personne autorisée modifiée.', 'periscolaire-registration')),
        ));
    }
}
