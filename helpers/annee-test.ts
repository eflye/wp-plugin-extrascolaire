/**
 * Année scolaire de test couvrant une date lointaine (RES-06).
 *
 * Un jour n'est ouvert (menus, commande fournisseur, pointage, planning)
 * que dans les dates d'une année scolaire. Les scénarios qui travaillent
 * sur une semaine réservée (2090, 2093…) créent donc l'année qui la
 * couvre, du 1er septembre au 5 juillet, archivée : jamais cible de la
 * réinscription ni du passage d'année. Fériés pré-remplis et vacances du
 * calendrier importé : les mêmes jours ouverts qu'auparavant.
 *
 * Les deux fonctions renvoient du PHP pour `wp eval`.
 */

/** PHP : crée l'année qui couvre `date` si aucune ne la couvre encore. */
export function anneeDeTestPhp(date: string): string {
  return `(function () {
    global $wpdb;
    $k = Psc_School_Years::key_for_start('${date}');
    if (Psc_School_Year::get($k)) return;
    $y = (int) substr($k, 0, 4);
    Psc_School_Year::save($k, $y . '-09-01', ($y + 1) . '-07-05', '[]', 48);
    $wpdb->update(psc_table('school_years'), array('statut' => 'archivee'), array('year_key' => $k));
    Psc_School_Year::flush_cache();
  })();`;
}

/**
 * PHP : supprime l'année de test couvrant `date`, seulement si elle est
 * archivée et sans enfant inscrit (une année d'un autre scénario reste).
 */
export function purgeAnneeDeTestPhp(date: string): string {
  return `(function () {
    global $wpdb;
    $k = Psc_School_Years::key_for_start('${date}');
    $year = Psc_School_Years::get_by_key($k);
    if (!$year || $year->statut !== 'archivee') return;
    if ($wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . psc_table('child_school_years') . ' WHERE school_year_id = %d', (int) $year->id))) return;
    Psc_School_Years::delete((int) $year->id);
    $wpdb->delete(psc_table('holidays'), array('year_key' => $k));
  })();`;
}
