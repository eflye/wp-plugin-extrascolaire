#!/usr/bin/env bash
#
# Stack de performance — WordPress + MySQL dimensionnés comme un petit
# serveur (tests/perf/stack/docker-compose.perf.yml, projet psc-perf, :8082),
# jeu de données volumineux, charge k6 et mesure front. Ne touche ni à la
# stack de travail (:8080) ni à la stack de test (:8081).
#
#   bin/perf-stack.sh up                   démarre, installe WordPress, active l'extension
#   bin/perf-stack.sh seed [args]          peuple la base (bin/seed-perf.php, FOYERS=500)
#   bin/perf-stack.sh tokens               renouvelle les liens de connexion exportés
#   bin/perf-stack.sh snapshot | restore   sauvegarde / recharge la base peuplée
#   bin/perf-stack.sh run <scénario>       charge k6 : reservations, mairie, pointage, mixte
#                                          (PERF_RUN=<nom> pour garder plusieurs passages)
#   bin/perf-stack.sh front [args]         mesure front Playwright (bureau, mobile)
#   bin/perf-stack.sh report [avant]       rapport markdown du libellé PERF_LABEL
#   bin/perf-stack.sh wp <args>            WP-CLI sous www-data
#   bin/perf-stack.sh status               conteneurs, site, volumes
#   bin/perf-stack.sh down                 détruit conteneurs ET volumes
#   bin/perf-stack.sh reset                down puis up : base neuve
#
# Résultats : .cache/perf/results/<PERF_LABEL>/ (libellé par défaut :
# « courant »). Deux libellés se comparent : PERF_LABEL=apres
# bin/perf-stack.sh report avant. Variables de réglage : docs/performance.md.
#
# L'aide (commande inconnue) affiche les lignes 2 à 24 ci-dessus.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENGINE="${PSC_CONTAINER_ENGINE:-podman}"
PROJECT="${PSC_PERF_PROJECT:-psc-perf}"
COMPOSE_FILE="$ROOT/tests/perf/stack/docker-compose.perf.yml"
export COMPOSE_PROJECT_NAME="$PROJECT"

APP_BASE="http://localhost:8082"
K6_IMAGE="${PSC_PERF_K6_IMAGE:-docker.io/grafana/k6:latest}"
PHP_IMAGE="${PSC_PERF_PHP_IMAGE:-docker.io/library/wordpress:latest}"
WP_CLI_URL='https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar'
CONTAINER_WP_CLI=/usr/local/bin/wp-cli.phar
CONTAINER_WP_PATH=/var/www/html
CONTAINER_PLUGIN_PATH="$CONTAINER_WP_PATH/wp-content/plugins/periscolaire-registration"
CONTAINER_PERF_DIR="$CONTAINER_WP_PATH/wp-content/uploads/psc-perf"
PROBE_LOG="$CONTAINER_PERF_DIR/probe.jsonl"
APACHE_LOG=/var/log/apache2/psc-perf-access.log
SLOW_LOG=/var/lib/mysql/psc-slow.log

PERF_DIR="$ROOT/.cache/perf"
SEED_DIR="$PERF_DIR/seed"
SNAPSHOT="$PERF_DIR/snapshot.sql.gz"
LABEL="${PERF_LABEL:-courant}"
RUN_DIR="$PERF_DIR/results/$LABEL"

compose() { "$ENGINE" compose -p "$PROJECT" -f "$COMPOSE_FILE" "$@"; }

container_of() {
    local service="$1" id
    id="$(compose ps -q "$service" 2>/dev/null || true)"
    [ -n "$id" ] || { echo "La stack de performance n'est pas démarrée : bin/perf-stack.sh up" >&2; return 1; }
    "$ENGINE" inspect --format '{{.Name}}' "$id" | sed 's|^/||'
}

wp_container() { container_of wordpress; }
db_container() { container_of db; }

wp() {
    "$ENGINE" exec -u www-data -e WP_CLI_CACHE_DIR=/tmp/wp-cli-cache \
        "$(wp_container)" php -d memory_limit=1024M "$CONTAINER_WP_CLI" --path="$CONTAINER_WP_PATH" "$@"
}

mysql_root() {
    "$ENGINE" exec -i "$(db_container)" mysql -uroot -prootpassword "$@" 2>/dev/null
}

wait_for() {
    local label="$1" url="$2" i probe="$PERF_DIR/probe.html"
    mkdir -p "$PERF_DIR"
    for i in $(seq 1 120); do
        if curl -fsS "$url" -o "$probe" 2>/dev/null \
           && ! grep -q 'Error establishing a database connection' "$probe"; then
            echo "$label prêt après ${i}s."
            return 0
        fi
        sleep 1
    done
    echo "$label n'a pas répondu en 120 s." >&2
    compose logs --tail=50 wordpress db >&2 || true
    return 1
}

ensure_wp_cli() {
    local name="$1"
    if "$ENGINE" exec "$name" test -f "$CONTAINER_WP_CLI" 2>/dev/null; then return 0; fi
    mkdir -p "$ROOT/.cache"
    if [ ! -f "$ROOT/.cache/wp-cli.phar" ]; then
        echo "Téléchargement de wp-cli.phar (empreinte vérifiée)…"
        curl -fsSL -o "$ROOT/.cache/wp-cli.phar" "$WP_CLI_URL"
        curl -fsSL -o "$ROOT/.cache/wp-cli.phar.sha512" "$WP_CLI_URL.sha512"
        (cd "$ROOT/.cache" && echo "$(cat wp-cli.phar.sha512)  wp-cli.phar" | shasum -a 512 -c -)
    fi
    "$ENGINE" cp "$ROOT/.cache/wp-cli.phar" "$name:$CONTAINER_WP_CLI"
    "$ENGINE" exec "$name" chmod +x "$CONTAINER_WP_CLI"
}

# Limites CPU et mémoire lues dans le cgroup du conteneur. podman compose
# délègue à docker-compose quand il est installé (limites appliquées) ;
# podman-compose a longtemps ignoré cpus / mem_limit : on les impose alors
# avec podman update.
check_limits() {
    local service cpus mem name cpu_max mem_max
    for service in wordpress db; do
        if [ "$service" = wordpress ]; then cpus="${PSC_PERF_WP_CPUS:-2}"; mem="${PSC_PERF_WP_MEM:-2g}"; else cpus="${PSC_PERF_DB_CPUS:-1}"; mem="${PSC_PERF_DB_MEM:-1g}"; fi
        name="$(container_of "$service")"
        cpu_max="$("$ENGINE" exec "$name" cat /sys/fs/cgroup/cpu.max 2>/dev/null || echo '?')"
        mem_max="$("$ENGINE" exec "$name" cat /sys/fs/cgroup/memory.max 2>/dev/null || echo '?')"
        if [ "${cpu_max%% *}" = max ] || [ "$mem_max" = max ]; then
            echo "Limites absentes sur $name (cpu.max=$cpu_max, memory.max=$mem_max) : podman update --cpus=$cpus --memory=$mem"
            "$ENGINE" update --cpus="$cpus" --memory="$mem" "$name" >/dev/null
            cpu_max="$("$ENGINE" exec "$name" cat /sys/fs/cgroup/cpu.max 2>/dev/null || echo '?')"
            mem_max="$("$ENGINE" exec "$name" cat /sys/fs/cgroup/memory.max 2>/dev/null || echo '?')"
        fi
        echo "Limites $service : cpu.max=$cpu_max, memory.max=$mem_max"
    done
}

cmd_up() {
    compose up -d db wordpress

    local i
    for i in $(seq 1 120); do
        if compose exec -T db mysqladmin ping -uroot -prootpassword --silent >/dev/null 2>&1; then
            echo "MySQL prêt après ${i}s."
            break
        fi
        [ "$i" -eq 120 ] && { echo "MySQL n'a pas démarré en 120 s." >&2; compose logs --tail=50 db >&2; exit 1; }
        sleep 1
    done
    wait_for WordPress "$APP_BASE/"
    check_limits

    local name
    name="$(wp_container)"
    ensure_wp_cli "$name"

    if wp core is-installed >/dev/null 2>&1; then
        echo "Site déjà installé sur ${APP_BASE}."
    else
        echo "Installation de WordPress sur ${APP_BASE}…"
        wp core install \
            --url="$APP_BASE" \
            --title='Périscolaire — stack de performance' \
            --admin_user='admin' \
            --admin_password='admin' \
            --admin_email='admin@example.invalid' \
            --skip-email
        # WP_ENVIRONMENT_TYPE vient du wp-config (WORDPRESS_CONFIG_EXTRA) :
        # production, limitation de fréquence active.
        wp option update timezone_string 'Europe/Paris'
        wp option update blog_public 0
        wp theme activate Archive
        wp plugin activate periscolaire-registration
        local page_id sidscm_id
        page_id="$(wp post create --post_type=page --post_status=publish \
            --post_title='Espace familles' --post_content='[periscolaire_form]' --porcelain)"
        wp option update show_on_front page
        wp option update page_on_front "$page_id"
        sidscm_id="$(wp post create --post_type=page --post_status=publish \
            --post_title='Accès intervenants' --post_content='[periscolaire_sidscm]' --porcelain)"
        wp option update psc_sidscm_page_id "$sidscm_id"
        wp option update psc_supplier_email 'fournisseur@example.invalid'
    fi

    echo
    echo "Stack de performance prête : $APP_BASE (admin / admin)"
    echo "Suite : bin/perf-stack.sh seed, puis run / front / report (docs/performance.md)."
}

cmd_seed() {
    local name
    name="$(wp_container)"
    wp --require="$CONTAINER_PLUGIN_PATH/bin/seed-perf.php" seed-perf \
        --foyers="${FOYERS:-500}" --graine="${GRAINE:-20261215}" \
        --out-dir="$CONTAINER_PERF_DIR/seed" "$@"
    pull_seed "$name"
}

cmd_tokens() {
    local name
    name="$(wp_container)"
    wp --require="$CONTAINER_PLUGIN_PATH/bin/seed-perf.php" seed-perf \
        --graine="${GRAINE:-20261215}" --tokens-only --out-dir="$CONTAINER_PERF_DIR/seed" "$@"
    pull_seed "$name"
}

# Export du peuplement (liens de connexion, codes des intervenants), lu
# par k6 et Playwright depuis .cache/perf/seed/.
pull_seed() {
    local name="$1"
    mkdir -p "$SEED_DIR"
    "$ENGINE" cp "$name:$CONTAINER_PERF_DIR/seed/." "$SEED_DIR/"
    echo "Export du peuplement : $SEED_DIR"
}

cmd_snapshot() {
    mkdir -p "$PERF_DIR"
    "$ENGINE" exec "$(db_container)" sh -c \
        'mysqldump -uroot -prootpassword --single-transaction --quick --routines wordpress 2>/dev/null' \
        | gzip > "$SNAPSHOT"
    echo "Base sauvegardée : $SNAPSHOT ($(du -h "$SNAPSHOT" | cut -f1))"
}

cmd_restore() {
    [ -f "$SNAPSHOT" ] || { echo "Aucune sauvegarde : bin/perf-stack.sh snapshot après le peuplement." >&2; exit 1; }
    echo "Rechargement de ${SNAPSHOT}…"
    gunzip -c "$SNAPSHOT" | mysql_root wordpress
    echo "Base rechargée. Liens de connexion périmés ? bin/perf-stack.sh tokens"
}

# Remet à zéro les journaux lus après une mesure : sonde PHP, accès Apache,
# requêtes lentes (seuil PSC_PERF_LONG_QUERY_TIME, 0 = toutes).
reset_logs() {
    local wpc dbc threshold="${PSC_PERF_LONG_QUERY_TIME:-0.05}"
    wpc="$(wp_container)"
    dbc="$(db_container)"
    "$ENGINE" exec -u www-data "$wpc" sh -c "mkdir -p '$CONTAINER_PERF_DIR' && : > '$PROBE_LOG'"
    "$ENGINE" exec "$wpc" sh -c ": > '$APACHE_LOG'" || true
    "$ENGINE" exec "$dbc" sh -c ": > '$SLOW_LOG'"
    echo "SET GLOBAL long_query_time = $threshold; FLUSH SLOW LOGS;" | mysql_root
}

# Copie les journaux dans le dossier du libellé et les agrège
# (bin/perf-collect.php) en back-<nom>.json.
collect_logs() {
    local name="$1" wpc dbc
    wpc="$(wp_container)"
    dbc="$(db_container)"
    mkdir -p "$RUN_DIR/raw"
    "$ENGINE" exec "$wpc" sh -c "cat '$PROBE_LOG' 2>/dev/null || true" > "$RUN_DIR/raw/probe-$name.jsonl"
    "$ENGINE" exec "$wpc" sh -c "cat '$APACHE_LOG' 2>/dev/null || true" > "$RUN_DIR/raw/apache-$name.log"
    "$ENGINE" exec "$dbc" sh -c "cat '$SLOW_LOG' 2>/dev/null || true" > "$RUN_DIR/raw/slow-$name.log"
    run_php bin/perf-collect.php \
        --probe="/app/.cache/perf/results/$LABEL/raw/probe-$name.jsonl" \
        --slow="/app/.cache/perf/results/$LABEL/raw/slow-$name.log" \
        --apache="/app/.cache/perf/results/$LABEL/raw/apache-$name.log" \
        --name="$name" \
        --out="/app/.cache/perf/results/$LABEL/back-$name.json"
}

# PHP en conteneur jetable (image WordPress déjà présente), dépôt monté
# sur /app : rien d'installé sur le poste.
run_php() {
    "$ENGINE" run --rm -v "$ROOT:/app" -w /app "$PHP_IMAGE" php "$@"
}

cmd_run() {
    local scenario="${1:?scénario : reservations, mairie, pointage ou mixte}"
    shift
    local script="$ROOT/tests/perf/k6/$scenario.js"
    [ -f "$script" ] || { echo "Scénario inconnu : $scenario (tests/perf/k6/*.js)" >&2; exit 2; }
    [ -f "$SEED_DIR/families.json" ] || { echo "Peuplement absent : bin/perf-stack.sh seed" >&2; exit 1; }

    # Nom de la mesure : PERF_RUN (reservations-50vu…), sinon le scénario.
    local name="${PERF_RUN:-$scenario}"
    mkdir -p "$RUN_DIR"
    reset_logs
    echo "Scénario $scenario ($name) → $RUN_DIR"

    # k6 dans l'espace réseau du conteneur WordPress : http://localhost:8082
    # y désigne Apache, comme depuis le poste (cf. docker-compose.perf.yml).
    # Utilisateur 0 : écriture du résumé dans le dossier monté du poste
    # (podman sans privilèges : root du conteneur = utilisateur du poste).
    # Réglages du scénario transmis tels quels (cf. docs/performance.md).
    local envs=() key
    while IFS='=' read -r key _; do
        case "$key" in PERF_OUT|PERF_LABEL) continue ;; esac
        envs+=(-e "$key")
    done < <(env | grep -E '^(VUS|DURATION|RAMP|THINK|SECRETAIRES|INTERVENANTS|PERF_[A-Z0-9_]+)=' || true)

    local status=0
    "$ENGINE" run --rm -u 0 --network "container:$(wp_container)" \
        -v "$ROOT/tests/perf/k6:/scripts:ro" \
        -v "$SEED_DIR:/seed:ro" \
        -v "$RUN_DIR:/out" \
        -e BASE_URL="$APP_BASE" \
        -e PERF_OUT=/out \
        -e PERF_LABEL="$LABEL" \
        ${envs[@]+"${envs[@]}"} \
        "$K6_IMAGE" run "$@" "/scripts/$scenario.js" || status=$?

    collect_logs "$name"
    echo "Résumé k6 : $RUN_DIR/k6-$name.json ; serveur : $RUN_DIR/back-$name.json"
    [ "$status" -eq 0 ] || echo "k6 a signalé un dépassement de seuil (code $status)." >&2
    return "$status"
}

cmd_front() {
    [ -f "$SEED_DIR/perf-seed.json" ] || { echo "Peuplement absent : bin/perf-stack.sh seed" >&2; exit 1; }
    mkdir -p "$RUN_DIR"
    reset_logs
    local status=0
    (cd "$ROOT" && PSC_PERF_BASE="$APP_BASE" PERF_OUT="$RUN_DIR" PSC_PERF_SEED="$SEED_DIR/perf-seed.json" \
        npx playwright test -c tests/perf/playwright.perf.config.ts "$@") || status=$?
    collect_logs front
    echo "Mesures front : $RUN_DIR/front-*.json ; serveur : $RUN_DIR/back-front.json"
    return "$status"
}

cmd_report() {
    local before="${1:-}"
    [ -d "$RUN_DIR" ] || { echo "Aucun résultat pour le libellé « $LABEL » (PERF_LABEL)." >&2; exit 1; }
    local args=("--run=/app/.cache/perf/results/$LABEL")
    if [ -n "$before" ]; then
        [ -d "$PERF_DIR/results/$before" ] || { echo "Libellé de comparaison inconnu : $before" >&2; exit 1; }
        args+=("--avant=/app/.cache/perf/results/$before")
    fi
    run_php bin/perf-report.php "${args[@]}"
}

cmd_status() {
    compose ps
    check_limits
    if curl -fsS "$APP_BASE/" -o /dev/null 2>/dev/null; then
        echo "Site : $APP_BASE répond."
    else
        echo "Site : $APP_BASE ne répond pas."
    fi
    [ -f "$SEED_DIR/perf-seed.json" ] && echo "Peuplement exporté : $SEED_DIR" || echo "Peuplement : aucun export (bin/perf-stack.sh seed)."
    [ -f "$SNAPSHOT" ] && echo "Sauvegarde : $SNAPSHOT" || true
    if [ -d "$PERF_DIR/results" ]; then
        echo "Résultats : $(ls "$PERF_DIR/results" | tr '\n' ' ')"
    fi
}

cmd_down() {
    compose down -v
    echo "Stack de performance détruite (conteneurs et volumes du projet $PROJECT)."
}

case "${1:-}" in
    up)       cmd_up ;;
    down)     cmd_down ;;
    reset)    cmd_down; cmd_up ;;
    seed)     shift; cmd_seed "$@" ;;
    tokens)   shift; cmd_tokens "$@" ;;
    snapshot) cmd_snapshot ;;
    restore)  cmd_restore ;;
    run)      shift; cmd_run "$@" ;;
    front)    shift; cmd_front "$@" ;;
    report)   shift; cmd_report "$@" ;;
    status)   cmd_status ;;
    wp)       shift; wp "$@" ;;
    *)
        sed -n '2,24p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
        exit 2
        ;;
esac
