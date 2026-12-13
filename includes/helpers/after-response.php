<?php
/**
 * Travail repoussé après l'envoi de la réponse HTTP.
 *
 * Critère : ce qui doit s'exécuter dans la requête courante, mais sans
 * que le visiteur l'attende — en pratique, un e-mail dont la durée
 * d'envoi trahirait une information (SAU-02 : un lien de connexion ne
 * part que pour une adresse inscrite ; mesurer le temps de réponse de
 * « Recevoir mon lien » suffisait à savoir si une adresse appartient à
 * une famille).
 *
 * Pourquoi pas la file psc_envois (Psc_Envois) : sa partie asynchrone est
 * une tâche WP-Cron ponctuelle, déclenchée par la visite suivante et une
 * requête de bouclage vers le site lui-même — ou par le cron système quand
 * DISABLE_WP_CRON est posé. Sur un site peu fréquenté, ou dans un
 * conteneur qui ne se joint pas lui-même, un lien de connexion y
 * attendrait de quelques minutes à un passage de cron : trop pour un lien
 * qu'on attend devant l'écran. La file suit aussi des envois par foyer
 * et par objet, l'adresse relue à l'envoi ; un lien de connexion part vers
 * l'adresse saisie (titulaire ou second parent) avec un jeton tiré au
 * moment de l'envoi, qu'aucune table ne doit conserver en clair. Enfin,
 * réserver une ligne pour une adresse connue seulement referait, en plus
 * petit, l'écart de temps qu'on cherche à supprimer.
 *
 * Mécanisme retenu : la tâche est mise en attente dans la requête, puis
 * exécutée au crochet 'shutdown' de WordPress, une fois la réponse rendue
 * au navigateur (psc_finish_response()). Le délai d'arrivée du message ne
 * change pas — celui du serveur d'envoi —, seule la réponse n'attend plus.
 * Si le serveur ne sait pas clore la réponse plus tôt, la tâche s'exécute
 * quand même : on retombe sur le comportement d'avant, jamais sur un
 * message perdu.
 *
 * Chargé par includes/helpers.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * File des tâches de la requête courante.
 *
 * @return array<int,callable>
 */
function &psc_after_response_queue() {
    static $queue = array();
    return $queue;
}

/**
 * Met une tâche en attente jusqu'à la fin de la réponse HTTP.
 *
 * Une requête qui s'arrête par exit (redirection) exécute quand même le
 * crochet 'shutdown'. Une tâche ne doit rien afficher : sa sortie
 * n'atteint plus le navigateur.
 */
function psc_after_response(callable $task) {
    $queue = &psc_after_response_queue();
    $queue[] = $task;
    // Priorité 0 : avant wp_ob_end_flush_all() (priorité 1), pour pouvoir
    // encore fixer les en-têtes de fin de réponse (cf. psc_finish_response()).
    if (function_exists('add_action') && !has_action('shutdown', 'psc_after_response_shutdown')) {
        add_action('shutdown', 'psc_after_response_shutdown', 0);
    }
}

/** Nombre de tâches en attente (scripts de vérification). */
function psc_after_response_pending() {
    return count(psc_after_response_queue());
}

/**
 * Exécute et vide la file. Une tâche en échec n'empêche pas les
 * suivantes ; l'erreur est journalisée sans donnée personnelle.
 *
 * @return int Nombre de tâches exécutées.
 */
function psc_after_response_run() {
    $queue = &psc_after_response_queue();
    $done = 0;
    while ($queue) {
        $task = array_shift($queue);
        try {
            $task();
        } catch (\Throwable $e) {
            error_log('[periscolaire-registration] tâche après réponse en échec : ' . get_class($e));
        }
        $done++;
    }
    return $done;
}

/** Crochet 'shutdown' : rend la réponse au navigateur, puis exécute la file. */
function psc_after_response_shutdown() {
    if (!psc_after_response_queue()) return;
    psc_finish_response();
    psc_after_response_run();
}

/**
 * Termine la réponse HTTP côté navigateur, le script continuant ensuite.
 *
 * - PHP-FPM : fastcgi_finish_request() ; LiteSpeed : son équivalent.
 * - Apache mod_php (image wordpress officielle) : la sortie en attente est
 *   envoyée avec sa longueur exacte et « Connection: close » ; le
 *   navigateur, qui a reçu toute la réponse, suit la redirection sans
 *   attendre la fin du script.
 * - Ligne de commande (WP-CLI) : rien.
 *
 * @return string Méthode employée : 'fastcgi', 'litespeed', 'flush', 'cli'
 *                ou 'aucune' (en-têtes déjà partis).
 */
function psc_finish_response() {
    if (PHP_SAPI === 'cli') return 'cli';
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) {
        while (ob_get_level() > 0) { @ob_end_flush(); }
        fastcgi_finish_request();
        return 'fastcgi';
    }
    if (function_exists('litespeed_finish_request')) {
        while (ob_get_level() > 0) { @ob_end_flush(); }
        litespeed_finish_request();
        return 'litespeed';
    }
    if (headers_sent()) {
        flush();
        return 'aucune';
    }
    // Tampons imbriqués : le plus profond a été écrit en dernier.
    $body = '';
    while (ob_get_level() > 0) {
        $chunk = ob_get_clean();
        $body = (is_string($chunk) ? $chunk : '') . $body;
    }
    header('Connection: close');
    header('Content-Length: ' . strlen($body));
    echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- sortie déjà produite par la requête, renvoyée telle quelle
    flush();
    return 'flush';
}
