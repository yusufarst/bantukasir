#!/usr/bin/env bash
# The operator runner of PERF01 (TASK-048; DECISIONS D-159, D-161; ACCEPTANCE_SUITES PERF01; TECHNICAL_RULES
# section 13; ENVIRONMENTS sections 2 and 17.2). One script, run by the operator on the intended server
# from the bundle that CI built and checked (.github/workflows/performance.yml), never by an agent
# (ENVIRONMENTS ENV-03). It builds nothing: the performance image comes from the bundle, and PostgreSQL and
# k6 are the images pinned by digest in compose.yaml. One run gives one report.
#
#   bash perf01-runner.sh preflight      the checks of the server, the bundle and staging's limits; changes
#                                        nothing
#   bash perf01-runner.sh run            preflight, then the whole run, then the report; stops the
#                                        environment's containers at the end and keeps its volumes
#   bash perf01-runner.sh status         the progress of a run: its phase, the target's containers, the
#                                        report's last lines; reads only
#   bash perf01-runner.sh stop           stops and removes the environment's containers and network;
#                                        its volumes and image stay
#   bash perf01-runner.sh teardown --confirm-remove-perf-data
#                                        removes the environment's volumes and image and the runner's
#                                        secrets; only with the Owner's approval of that exact operation
#                                        (PRODUCTION_DATA_SAFETY section 1)
#
# What `run` does, each step recorded in the report:
#   1. preflight: the bundle's checksums; Docker and Compose; no earlier performance environment; the
#      processors, the memory available beside the other services as they run, the disk, the load and
#      the clock; the memory limits of every container must fit the measured headroom with
#      PERF_MEMORY_RESERVE_MIB left over, otherwise it stops (ENVIRONMENTS section 17.2: never a change
#      of memory, never another service stopped);
#   2. discovery, automatic and read only (docker ps and docker inspect): staging's application container
#      (the one running BantuKasir's release image with routers of the proxy), its PostgreSQL (the
#      PostgreSQL container on its networks) and the shared proxy (the Traefik container on its networks),
#      each reported by alias, never by name; none or more than one stops the preflight, and the operator
#      names it in PERF_STAGING_APP, PERF_STAGING_DB or PERF_PROXY_CONTAINER;
#   3. the limits: staging's application and PostgreSQL limits, read only, beside the target's; a
#      difference stops the preflight unless PERF_LIMITS_DIFFERENCE gives its reason, which the report
#      prints for the Owner's acceptance (D-161 Q-3);
#   4. the image loaded from the bundle and checked by its identifier; the temporary environment: its own
#      PostgreSQL, the setup script of ENV-30 with the marker performance, the migrations as its own
#      migration role, the application; every password and the application key made here, kept in
#      PERF_STATE_DIR (mode 0700), never printed;
#   5. the resource monitor in the background, every PERF_MONITOR_SECONDS: the host's available memory
#      and load, each container's memory and processor, the PHP-FPM workers; when the host's available
#      memory falls below PERF_MEMORY_FLOOR_MIB it stops the load and the environment at once, so that
#      the server's other services keep their memory;
#   6. P-1 (ADR-004 item 7): Argon2id timed in the application container;
#   7. the provisional base dataset (TECHNICAL_RULES section 13.2) through the Actions, at PERF_SCALE;
#   8. PERF_RUNS runs of PERF_SECONDS seconds: each with its plan, k6 and its record, every budget of
#      section 13.1 WITHIN, MISS or NO_SAMPLE, a reconciliation before and after;
#   9. P-2: the worker pool's footprint against the application's limit, at rest and at its peak, and
#      each Argon2id set's fit with the pool full (perf.php argon2-fit);
#  10. P-3 (TR-TIME-03): the effective timeouts of the path, each with its source (perf.php timeouts), from
#      read-only commands: php-fpm -tt and nginx -T in the target's application container, the runtime
#      role's settings in the target's database, the proxy's version label, arguments and variables, the
#      application's labels, and in the proxy only the cat of BantuKasir's own ingress files and a GET of
#      its own API on its loopback;
#  11. the completeness gate: RESULT: COMPLETE only when every mandatory measurement is present, otherwise
#      RESULT: INCOMPLETE with what is missing (D-161 Q-5): an incomplete report is never PERF01's evidence;
#  12. the report, sanitized: sizes, durations, versions and results only; no host name (those of the
#      ingress files' rules included), address, container name of another service, path of the server or
#      credential; a report that still holds one fails. The runner prints its SHA-256. The operator sends
#      PERF_OUTPUT_DIR/report.md and that SHA-256 to the Owner; nothing else leaves the server.
#
# The settings below have their defaults; the operator may set any of them before the command. Exit
# status: 0 done and complete; 2 usage; 3 preflight refused; 4 stopped by the memory guard; 5 a step
# failed; 6 the report could not be sanitized: do not send it; 7 done but incomplete.
set -euo pipefail
umask 077

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT=bantukasir-perf

: "${PERF_BUNDLE:=$HERE}"
: "${PERF_OUTPUT_DIR:=$PWD/perf01-output}"
: "${PERF_STATE_DIR:=$PERF_OUTPUT_DIR/.state}"
: "${PERF_SCALE:=1000000}"
: "${PERF_SEED:=43}"
: "${PERF_RUNS:=3}"
: "${PERF_SECONDS:=300}"
: "${PERF_ARGON_HASHES:=20}"
: "${PERF_MONITOR_SECONDS:=5}"
: "${PERF_MEMORY_RESERVE_MIB:=2048}"
: "${PERF_MEMORY_FLOOR_MIB:=1024}"
: "${PERF_DISK_MIN_GIB:=10}"
: "${PERF_LOAD_MAX:=$(nproc 2>/dev/null || echo 1)}"
: "${PERF_APP_CPUS:=2.0}"
: "${PERF_APP_MEMORY:=1024m}"
: "${PERF_DB_CPUS:=1.0}"
: "${PERF_DB_MEMORY:=1024m}"
: "${PERF_K6_CPUS:=0.5}"
: "${PERF_K6_MEMORY:=512m}"
: "${PERF_STAGING_APP:=}"
: "${PERF_STAGING_DB:=}"
: "${PERF_PROXY_CONTAINER:=}"
: "${PERF_INGRESS_DIR:=/traefik/dynamic}"
: "${PERF_INGRESS_FILES:=bantukasir-ingress-common.yaml bantukasir-ingress-staging.yaml}"
: "${PERF_PROXY_API:=http://127.0.0.1:8080/api/entrypoints}"
: "${PERF_LIMITS_DIFFERENCE:=}"
: "${PERF_REHEARSAL:=}"
: "${PERF_HOST_KIND:=the intended server, the containers of the performance target}"
export PERF_APP_CPUS PERF_APP_MEMORY PERF_DB_CPUS PERF_DB_MEMORY PERF_K6_CPUS PERF_K6_MEMORY PERF_REHEARSAL PERF_HOST_KIND

COMPOSE_FILE_PATH="$PERF_BUNDLE/compose.yaml"
export PERF_SETUP_SQL="$PERF_BUNDLE/setup.sql"
export PERF_SCENARIO="$PERF_BUNDLE/perf01.js"
REPORT="$PERF_OUTPUT_DIR/report.md"
MONITOR="$PERF_OUTPUT_DIR/monitor.csv"
SETUP_MIB=128

# What the run found on the server, by container identifier; never written to the report.
STAGING_APP=""
STAGING_DB=""
PROXY=""
INGRESS_HOSTS=""

# The completeness gate: each mandatory measurement that is missing, and those that only the intended
# server can give (staging and the shared proxy), which CI's rehearsal cannot.
declare -a MISSING=()
SERVER_ONLY_MISSING=0

log() {
    printf '[%s] %s\n' "$(date -u +%H:%M:%SZ)" "$*" >&2
}

section() {
    printf '\n## %s\n\n' "$1" >> "$REPORT"
}

line() {
    printf '%s\n' "$*" >> "$REPORT"
}

fail() {
    local status="$1"
    shift
    log "STOP: $*"
    if [ -f "$REPORT" ]; then
        line ""
        line "**RESULT: STOPPED** — $*"
    fi
    exit "$status"
}

missing() {
    MISSING+=("$1")
    if [ "${2:-}" = server-only ]; then
        SERVER_ONLY_MISSING=$((SERVER_ONLY_MISSING + 1))
    fi
}

compose() {
    docker compose -p "$PROJECT" -f "$COMPOSE_FILE_PATH" "$@"
}

rehearsal() {
    [ "$PERF_REHEARSAL" = 1 ]
}

# A size of Compose (512m, 2g) in MiB.
to_mib() {
    local value="${1,,}"
    case "$value" in
        *[0-9]g) echo $(( ${value%g} * 1024 )) ;;
        *[0-9]m) echo "${value%m}" ;;
        *) echo "invalid" ;;
    esac
}

check_sizes() {
    local name size
    for name in PERF_APP_MEMORY PERF_DB_MEMORY PERF_K6_MEMORY; do
        size="${!name}"
        if ! [[ "$size" =~ ^[0-9]+[mMgG]$ ]]; then
            echo "$name must be a whole number of MiB or GiB, such as 1024m or 2g" >&2
            exit 2
        fi
    done
    for name in PERF_APP_CPUS PERF_DB_CPUS PERF_K6_CPUS; do
        if ! [[ "${!name}" =~ ^[0-9]+(\.[0-9]+)?$ ]]; then
            echo "$name must be a number of processors, such as 1.5" >&2
            exit 2
        fi
    done
    for name in PERF_SCALE PERF_SEED PERF_RUNS PERF_SECONDS PERF_ARGON_HASHES PERF_MONITOR_SECONDS PERF_MEMORY_RESERVE_MIB PERF_MEMORY_FLOOR_MIB PERF_DISK_MIN_GIB PERF_LOAD_MAX; do
        if ! [[ "${!name}" =~ ^[0-9]+$ ]] || [ "${!name}" -lt 1 ]; then
            echo "$name must be a whole number of at least 1" >&2
            exit 2
        fi
    done
}

# The secrets of this environment only, made once and kept for its life (ENVIRONMENTS ENV-02).
load_secrets() {
    local file="$PERF_STATE_DIR/secrets.env"
    mkdir -p "$PERF_STATE_DIR"
    chmod 0700 "$PERF_STATE_DIR"
    if [ ! -f "$file" ]; then
        {
            printf 'PERF_DB_SUPERUSER_PASSWORD=%s\n' "$(head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 40)"
            printf 'PERF_DB_MIGRATION_PASSWORD=%s\n' "$(head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 40)"
            printf 'PERF_DB_RUNTIME_PASSWORD=%s\n' "$(head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 40)"
            printf 'PERF_DB_BACKUP_PASSWORD=%s\n' "$(head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 40)"
            printf 'PERF_APP_KEY=base64:%s\n' "$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
        } > "$file"
        chmod 0600 "$file"
    fi
    set -a
    # shellcheck disable=SC1090
    . "$file"
    set +a
}

# Compose reads every variable of the file, also to stop it; without the secrets, placeholders do.
placeholder_secrets() {
    if [ -f "$PERF_STATE_DIR/secrets.env" ]; then
        load_secrets
        return
    fi
    export PERF_DB_SUPERUSER_PASSWORD=unused PERF_DB_MIGRATION_PASSWORD=unused PERF_DB_RUNTIME_PASSWORD=unused PERF_DB_BACKUP_PASSWORD=unused PERF_APP_KEY=unused
}

load_bundle() {
    local file="$PERF_BUNDLE/bundle.env"
    [ -f "$file" ] || fail 3 "the bundle holds no bundle.env"
    set -a
    # shellcheck disable=SC1090
    . "$file"
    set +a
    [ -n "${PERF_IMAGE:-}" ] && [ -n "${PERF_IMAGE_ID:-}" ] && [ -n "${PERF_REVISION:-}" ] || fail 3 "bundle.env names no image, image identifier or revision"
    export PERF_IMAGE PERF_REVISION PERF_HEAD="${PERF_HEAD:-}"
}

mem_available_mib() {
    awk '/^MemAvailable:/ { print int($2 / 1024) }' /proc/meminfo
}

# ---------------------------------------------------------------- 1. to 3. preflight, discovery, limits

# The networks of a container, one a line.
networks_of() {
    docker inspect --format '{{range $name, $settings := .NetworkSettings.Networks}}{{println $name}}{{end}}' "$1" 2>/dev/null | sed '/^$/d'
}

# The running containers whose image matches the pattern and that share a network with the container.
beside() {
    local pattern="$1" container="$2" id image net
    local -a mine=()
    mapfile -t mine < <(networks_of "$container")
    while read -r id image; do
        [ -n "$id" ] || continue
        [[ "$image" =~ $pattern ]] || continue
        while read -r net; do
            if printf '%s\n' "${mine[@]}" | grep -xF "$net" > /dev/null; then
                echo "$id"
                break
            fi
        done < <(networks_of "$id")
    done < <(docker ps --filter status=running --format '{{.ID}} {{.Image}}')
}

discover() {
    local id image count
    section "2. Discovery (read only)"
    if rehearsal; then
        line "Not applicable in CI's rehearsal: no staging and no shared proxy run there."
        missing "discovery of staging and the shared proxy" server-only
        return
    fi

    if [ -n "$PERF_STAGING_APP" ]; then
        STAGING_APP="$(docker inspect --format '{{.Id}}' "$PERF_STAGING_APP" 2>/dev/null || true)"
        [ -n "$STAGING_APP" ] || fail 3 "the container named in PERF_STAGING_APP does not exist"
    else
        count=0
        while read -r id image; do
            [ -n "$id" ] || continue
            [[ "$image" =~ (^|/)bantukasir([:@]|$) ]] || continue
            # grep reads the whole list (no -q), so that pipefail never sees an early close as a failure.
            if docker inspect --format '{{range $key, $value := .Config.Labels}}{{println $key}}{{end}}' "$id" 2>/dev/null | grep '^traefik\.http\.routers\.' > /dev/null; then
                STAGING_APP="$id"
                count=$((count + 1))
            fi
        done < <(docker ps --filter status=running --format '{{.ID}} {{.Image}}')
        [ "$count" -eq 1 ] || fail 3 "found $count running containers of BantuKasir's release image with routers of the proxy, not one: name staging's application container in PERF_STAGING_APP"
    fi

    if [ -n "$PERF_STAGING_DB" ]; then
        STAGING_DB="$(docker inspect --format '{{.Id}}' "$PERF_STAGING_DB" 2>/dev/null || true)"
        [ -n "$STAGING_DB" ] || fail 3 "the container named in PERF_STAGING_DB does not exist"
    else
        mapfile -t found < <(beside '(^|/)postgres([:@]|$)' "$STAGING_APP")
        [ "${#found[@]}" -eq 1 ] || fail 3 "found ${#found[@]} PostgreSQL containers on staging's networks, not one: name staging's PostgreSQL container in PERF_STAGING_DB"
        STAGING_DB="${found[0]}"
    fi

    if [ -n "$PERF_PROXY_CONTAINER" ]; then
        PROXY="$(docker inspect --format '{{.Id}}' "$PERF_PROXY_CONTAINER" 2>/dev/null || true)"
        [ -n "$PROXY" ] || fail 3 "the container named in PERF_PROXY_CONTAINER does not exist"
    else
        mapfile -t found < <(beside '(^|/)traefik([:@]|$)' "$STAGING_APP")
        [ "${#found[@]}" -eq 1 ] || fail 3 "found ${#found[@]} Traefik containers on staging's networks, not one: name the shared proxy's container in PERF_PROXY_CONTAINER"
        PROXY="${found[0]}"
    fi

    line "- staging-app: the running container of BantuKasir's release image with routers of the proxy$( [ -n "$PERF_STAGING_APP" ] && echo ', named by the operator')."
    line "- staging-db: the PostgreSQL container on its networks$( [ -n "$PERF_STAGING_DB" ] && echo ', named by the operator')."
    line "- proxy: the Traefik container on its networks$( [ -n "$PERF_PROXY_CONTAINER" ] && echo ', named by the operator')."
    line "- Nothing is written to them; only the cat of BantuKasir's own ingress files and a GET of the proxy's own API run inside the proxy."
}

# The memory limit of a container in MiB (0: none) and its processors (0: none).
limit_of() {
    docker inspect --format '{{.HostConfig.Memory}} {{.HostConfig.NanoCpus}}' "$1" 2>/dev/null | awk '{ printf "%d %s", $1 / 1048576, ($2 == 0) ? "0" : $2 / 1000000000 }'
}

limits() {
    local app db app_mib app_cpus db_mib db_cpus target_app target_db differ=0
    section "3. The limits beside staging's (D-161 Q-3)"
    target_app="$(to_mib "$PERF_APP_MEMORY")"
    target_db="$(to_mib "$PERF_DB_MEMORY")"
    if rehearsal; then
        line "The target: application $target_app MiB and $PERF_APP_CPUS processors, PostgreSQL $target_db MiB and $PERF_DB_CPUS. Staging's are not applicable in CI's rehearsal."
        missing "staging's limits beside the target's" server-only
        return
    fi
    app="$(limit_of "$STAGING_APP")"
    db="$(limit_of "$STAGING_DB")"
    read -r app_mib app_cpus <<< "$app"
    read -r db_mib db_cpus <<< "$db"
    line "| Container | Memory limit | Processor limit |"
    line "| --- | --- | --- |"
    line "| staging-app | $( [ "${app_mib:-0}" -eq 0 ] && echo none || echo "$app_mib MiB") | $( [ "${app_cpus:-0}" = 0 ] && echo none || echo "$app_cpus") |"
    line "| target application | $target_app MiB | $PERF_APP_CPUS |"
    line "| staging-db | $( [ "${db_mib:-0}" -eq 0 ] && echo none || echo "$db_mib MiB") | $( [ "${db_cpus:-0}" = 0 ] && echo none || echo "$db_cpus") |"
    line "| target PostgreSQL | $target_db MiB | $PERF_DB_CPUS |"
    [ "${app_mib:-0}" -eq "$target_app" ] || differ=1
    [ "${db_mib:-0}" -eq "$target_db" ] || differ=1
    if [ "${app_cpus:-0}" = 0 ] || [ "${db_cpus:-0}" = 0 ]; then
        line ""
        line "Staging has no processor limit where it says none; the target's are explicit (D-159 Q-3)."
    fi
    if [ "$differ" -eq 1 ]; then
        if [ -z "$PERF_LIMITS_DIFFERENCE" ]; then
            fail 3 "the target's memory limits differ from staging's: give the reason in PERF_LIMITS_DIFFERENCE for the Owner's acceptance, or set PERF_APP_MEMORY and PERF_DB_MEMORY to staging's limits within the headroom"
        fi
        line ""
        line "**The limits differ.** The operator's reason, for the Owner's acceptance: $PERF_LIMITS_DIFFERENCE"
    else
        line ""
        line "The memory limits are equal: the benchmark measures staging's configuration."
    fi
}

preflight() {
    local tool missing_tools="" cpus total available load1 root free_gib limits cpu_limits ntp="unknown"

    section "1. Preflight"
    for tool in docker sha256sum gzip awk df nproc head base64 tr grep sed; do
        command -v "$tool" > /dev/null 2>&1 || missing_tools="$missing_tools $tool"
    done
    [ -z "$missing_tools" ] || fail 3 "missing tools:$missing_tools"
    docker compose version > /dev/null 2>&1 || fail 3 "Docker Compose v2 is not available"
    (cd "$PERF_BUNDLE" && sha256sum --quiet -c SHA256SUMS) || fail 3 "the bundle's checksums do not match"
    line "- Bundle: every checksum matches; revision \`$PERF_REVISION\`, image \`$PERF_IMAGE_ID\`."
    line "- Docker $(docker version --format '{{.Server.Version}}' 2>/dev/null || echo unknown), $(docker compose version --short 2>/dev/null | sed 's/^/Compose /')."

    if [ -n "$(docker ps -aq --filter "label=com.docker.compose.project=$PROJECT")" ]; then
        fail 3 "containers of an earlier performance environment exist: run 'stop', then 'teardown' with the Owner's approval"
    fi
    if [ -n "$(docker volume ls -q --filter "label=com.docker.compose.project=$PROJECT")" ]; then
        fail 3 "volumes of an earlier performance environment exist: a dataset needs an empty database; 'teardown' with the Owner's approval first"
    fi

    cpus="$(nproc)"
    total="$(awk '/^MemTotal:/ { print int($2 / 1024) }' /proc/meminfo)"
    available="$(mem_available_mib)"
    load1="$(cut -d' ' -f1 /proc/loadavg)"
    root="$(docker info --format '{{.DockerRootDir}}' 2>/dev/null || echo /)"
    free_gib="$(df -Pk "$root" 2>/dev/null | awk 'NR == 2 { print int($4 / 1048576) }')"
    limits=$(( $(to_mib "$PERF_APP_MEMORY") + $(to_mib "$PERF_DB_MEMORY") + $(to_mib "$PERF_K6_MEMORY") + SETUP_MIB ))
    cpu_limits="$(awk -v a="$PERF_APP_CPUS" -v b="$PERF_DB_CPUS" -v c="$PERF_K6_CPUS" 'BEGIN { printf "%.1f", a + b + c }')"
    if command -v timedatectl > /dev/null 2>&1; then
        ntp="$(timedatectl show -p NTPSynchronized --value 2>/dev/null || echo unknown)"
    fi

    line ""
    line "| Item | Measured | Required | Result |"
    line "| --- | --- | --- | --- |"
    line "| Processors | $cpus | at least 2; the limits' sum $cpu_limits at most $cpus | $( [ "$cpus" -ge 2 ] && awk -v s="$cpu_limits" -v n="$cpus" 'BEGIN { exit !(s <= n) }' && echo PASS || echo FAIL) |"
    line "| Memory | total $total MiB, available $available MiB with the other services running | the limits' sum $limits MiB plus a reserve of $PERF_MEMORY_RESERVE_MIB MiB | $( [ $(( available - limits )) -ge "$PERF_MEMORY_RESERVE_MIB" ] && echo PASS || echo FAIL) |"
    line "| Disk free for Docker | $free_gib GiB | at least $PERF_DISK_MIN_GIB GiB | $( [ "${free_gib:-0}" -ge "$PERF_DISK_MIN_GIB" ] && echo PASS || echo FAIL) |"
    line "| Load (1 minute) | $load1 | below $PERF_LOAD_MAX | $(awk -v l="$load1" -v n="$PERF_LOAD_MAX" 'BEGIN { print (l < n) ? "PASS" : "FAIL" }') |"
    line "| Clock synchronized | $ntp | yes | $( [ "$ntp" = yes ] && echo PASS || echo NOTE) |"
    line ""
    line "Limits: application $PERF_APP_MEMORY and $PERF_APP_CPUS processors; PostgreSQL $PERF_DB_MEMORY and $PERF_DB_CPUS; k6 $PERF_K6_MEMORY and $PERF_K6_CPUS; the setup ${SETUP_MIB}m and 0.5."

    [ "$cpus" -ge 2 ] || fail 3 "fewer than 2 processors"
    awk -v s="$cpu_limits" -v n="$cpus" 'BEGIN { exit !(s <= n) }' || fail 3 "the processor limits exceed the processors"
    [ $(( available - limits )) -ge "$PERF_MEMORY_RESERVE_MIB" ] || fail 3 "the measured headroom cannot hold the limits and the reserve: a stop for the Owner, never a change of memory (ENVIRONMENTS section 17.2)"
    [ "${free_gib:-0}" -ge "$PERF_DISK_MIN_GIB" ] || fail 3 "not enough free disk for Docker"
    awk -v l="$load1" -v n="$PERF_LOAD_MAX" 'BEGIN { exit !(l < n) }' || fail 3 "the server is busy now (load at or above $PERF_LOAD_MAX): choose another window"

    discover
    limits

    line ""
    line "**PREFLIGHT: PASS**"
    log "PREFLIGHT PASS"
}

# ---------------------------------------------------------------- 4. the image and the environment

load_image() {
    local present
    present="$(docker image inspect --format '{{.Id}}' "$PERF_IMAGE" 2>/dev/null || true)"
    if [ "$present" != "$PERF_IMAGE_ID" ]; then
        log "loading the performance image from the bundle"
        gzip -dc "$PERF_BUNDLE/bantukasir-perf-image.tar.gz" | docker load > /dev/null
        present="$(docker image inspect --format '{{.Id}}' "$PERF_IMAGE" 2>/dev/null || true)"
    fi
    [ "$present" = "$PERF_IMAGE_ID" ] || fail 5 "the loaded image is not the bundle's image"
}

start_environment() {
    section "4. The temporary environment"
    compose up -d --wait perf-db > /dev/null
    compose run --rm --no-deps perf-db-setup > "$PERF_STATE_DIR/setup.log" 2>&1 || fail 5 "the setup script of ENV-30 refused (its output is in the state folder)"
    DB_MIGRATION_USERNAME=bk_perf_migration DB_MIGRATION_PASSWORD="$PERF_DB_MIGRATION_PASSWORD" \
        compose run --rm --no-deps -e DB_MIGRATION_USERNAME -e DB_MIGRATION_PASSWORD perf-app php artisan migrate --database=pgsql_migration --force --no-interaction > "$PERF_STATE_DIR/migrate.log" 2>&1 \
        || fail 5 "the migrations failed (their output is in the state folder)"
    compose up -d --wait perf-app > /dev/null || fail 5 "the application did not become healthy"
    line "- PostgreSQL by the pinned digest, the database made by ENV-30's script with the marker performance; $(grep -c 'DONE' "$PERF_STATE_DIR/migrate.log" || true) migrations applied as the migration role; the application healthy (RH-01)."
}

# ---------------------------------------------------------------- 5. the monitor

container_of() {
    compose ps -q "$1" 2>/dev/null | head -n 1
}

monitor_loop() {
    local app db stamp available load1 phase k6 workers
    # The monitor's own subshell keeps sampling when one reading fails (a container that just ended).
    set +e +o pipefail
    app="$(container_of perf-app)"
    db="$(container_of perf-db)"
    echo "time;phase;host_available_mib;load1;container;memory_mib;cpu_percent;fpm_processes;fpm_rss_sum_mib;fpm_rss_max_mib" > "$MONITOR"
    while [ ! -f "$PERF_STATE_DIR/monitor.stop" ]; do
        stamp="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
        available="$(mem_available_mib)"
        load1="$(cut -d' ' -f1 /proc/loadavg)"
        phase="$(cat "$PERF_STATE_DIR/phase" 2>/dev/null || echo unknown)"
        k6="$(docker ps -q --filter "label=com.docker.compose.project=$PROJECT" --filter "label=com.docker.compose.service=k6" | head -n 1)"
        workers="$(docker exec "$app" sh -c 'cat /proc/[0-9]*/status 2>/dev/null' 2>/dev/null | awk '/^Name:/ { n = $2 } /^VmRSS:/ { if (n == "php-fpm") { c++; s += $2; if ($2 > m) m = $2 } } END { printf "%d;%d;%d", c, int(s / 1024), int(m / 1024) }')"
        docker stats --no-stream --format '{{.ID}};{{.MemUsage}};{{.CPUPerc}}' "$app" "$db" ${k6:+"$k6"} ${STAGING_APP:+"$STAGING_APP"} ${STAGING_DB:+"$STAGING_DB"} 2>/dev/null \
            | while IFS=';' read -r id usage cpu; do
                [ -n "$id" ] || continue
                local label=k6 mib
                # docker stats names each container by the first 12 characters of its identifier.
                if [ "${id:0:12}" = "${app:0:12}" ]; then
                    label=perf-app
                elif [ "${id:0:12}" = "${db:0:12}" ]; then
                    label=perf-db
                elif [ -n "$STAGING_APP" ] && [ "${id:0:12}" = "${STAGING_APP:0:12}" ]; then
                    label=staging-app
                elif [ -n "$STAGING_DB" ] && [ "${id:0:12}" = "${STAGING_DB:0:12}" ]; then
                    label=staging-db
                fi
                mib="$(echo "$usage" | awk '{ v = $1; u = v; gsub(/[0-9.]/, "", u); gsub(/[^0-9.]/, "", v); f = (u == "GiB") ? 1024 : (u == "MiB") ? 1 : (u == "KiB") ? 1 / 1024 : 1 / 1048576; printf "%d", v * f }')"
                if [ "$label" = perf-app ]; then
                    echo "$stamp;$phase;$available;$load1;$label;$mib;${cpu%\%};$workers"
                else
                    echo "$stamp;$phase;$available;$load1;$label;$mib;${cpu%\%};;;"
                fi
            done >> "$MONITOR"
        if [ "$available" -lt "$PERF_MEMORY_FLOOR_MIB" ]; then
            echo "$stamp $available" > "$PERF_STATE_DIR/abort"
            docker ps -q --filter "label=com.docker.compose.project=$PROJECT" --filter "label=com.docker.compose.service=k6" | xargs -r docker stop -t 5 > /dev/null 2>&1 || true
            compose stop -t 10 perf-app perf-db > /dev/null 2>&1 || true
            return 0
        fi
        sleep "$PERF_MONITOR_SECONDS"
    done
}

start_monitor() {
    rm -f "$PERF_STATE_DIR/monitor.stop" "$PERF_STATE_DIR/abort"
    echo rest > "$PERF_STATE_DIR/phase"
    monitor_loop &
    MONITOR_PID=$!
}

stop_monitor() {
    if [ -n "${MONITOR_PID:-}" ]; then
        touch "$PERF_STATE_DIR/monitor.stop"
        wait "$MONITOR_PID" 2>/dev/null || true
        MONITOR_PID=
    fi
}

phase() {
    echo "$1" > "$PERF_STATE_DIR/phase"
}

check_abort() {
    if [ -f "$PERF_STATE_DIR/abort" ]; then
        fail 4 "the host's available memory fell below $PERF_MEMORY_FLOOR_MIB MiB ($(cut -d' ' -f2 "$PERF_STATE_DIR/abort") MiB): the load and the environment were stopped at once; a stop for the Owner"
    fi
}

harness() {
    compose exec -T perf-app php tests/Performance/perf.php "$@"
}

copy_out() {
    compose exec -T perf-app cat "storage/app/perf/$1" > "$PERF_OUTPUT_DIR/$1"
}

# ---------------------------------------------------------------- 6. to 8. P-1, the dataset and the runs

p1_argon() {
    section "5. P-1 — Argon2id (ADR-004 item 7)"
    # Its hashes are no rest: P-2's footprint at rest is read before them.
    phase p1
    if harness argon2 --hashes="$PERF_ARGON_HASHES" >> "$REPORT" && copy_out argon2.json; then
        line ""
        line "The application container's limits: $PERF_APP_MEMORY, $PERF_APP_CPUS processors; the server ran its other services as usual. Each set's fit with the pool full is in P-2."
    else
        line "P-1 could not run."
        missing "P-1's hashes"
    fi
}

build_dataset() {
    local started
    section "6. The provisional base dataset (TECHNICAL_RULES section 13.2; G2 OPEN)"
    phase dataset
    started=$(date +%s)
    harness dataset --dataset=base --scale="$PERF_SCALE" --seed="$PERF_SEED" > "$PERF_OUTPUT_DIR/dataset-summary.json" || { check_abort; fail 5 "the dataset's build failed or its reconciliation is not clean"; }
    copy_out dataset.json
    line "Built through the Actions at scale $PERF_SCALE millionths, seed $PERF_SEED, in $(( $(date +%s) - started )) s; the reconciliation of every product after it CLEAN."
    line ""
    line '```json'
    cat "$PERF_OUTPUT_DIR/dataset-summary.json" >> "$REPORT"
    line '```'
}

runs() {
    local run started status record
    section "7. PERF01 runs (TECHNICAL_RULES section 13.1)"
    line "Load: two cashiers checking out while the Owner runs reports, plus the Owner's commands; $PERF_RUNS runs of $PERF_SECONDS s, measured at the application's port on the environment's internal network (server time, without Cloudflare and the shared proxy)."
    for run in $(seq 1 "$PERF_RUNS"); do
        check_abort
        phase "run-$run"
        started=$(date +%s)
        log "run $run of $PERF_RUNS"
        harness plan --run="$run" --runs="$PERF_RUNS" --seconds="$PERF_SECONDS" > /dev/null || { check_abort; fail 5 "the plan of run $run failed, or the reconciliation before it is not clean"; }
        compose --profile load run --rm -e PERF_RUN="$run" -e PERF_SECONDS="$PERF_SECONDS" k6 run --quiet /scenarios/perf01.js > "$PERF_STATE_DIR/k6-$run.log" 2>&1 || true
        check_abort
        line ""
        line "### Run $run ($(( $(date +%s) - started )) s)"
        line ""
        record="$PERF_STATE_DIR/record-$run.md"
        status=0
        harness record --run="$run" > "$record" || status=$?
        cat "$record" >> "$REPORT"
        copy_out "record-$run.json"
        # perf.php record: 3 when a metric has no sample, a missing measurement; any other failure, a
        # reconciliation that is not clean among them, stops.
        case "$status" in
            0) ;;
            3) missing "a sample of every budget in run $run" ;;
            *) fail 5 "run $run's reconciliation is not clean, or its record failed (its table above)" ;;
        esac
    done
    phase after
}

# ---------------------------------------------------------------- 9. and 10. P-2 and P-3

p2_pool() {
    local children rest peak workers_peak worker_max floor app_limit
    section "8. P-2 — the worker pool and the memory"
    phase p2
    # The first pool of the file is the application's ([www]); the second only times the workers.
    children="$(compose exec -T perf-app sh -c "grep -m1 -E '^pm\\.max_children' /usr/local/etc/php-fpm.d/zzz-bantukasir.conf | tr -dc '0-9'" 2>/dev/null || echo unknown)"
    [ -n "$children" ] || children=unknown
    rest="$(awk -F';' '$2 == "rest" && $5 == "perf-app" { if ($6 > m) m = $6 } END { print m + 0 }' "$MONITOR")"
    peak="$(awk -F';' '$2 ~ /^run-/ && $5 == "perf-app" { if ($6 > m) m = $6 } END { print m + 0 }' "$MONITOR")"
    workers_peak="$(awk -F';' '$2 ~ /^run-/ && $5 == "perf-app" { if ($8 > m) m = $8 } END { print m + 0 }' "$MONITOR")"
    worker_max="$(awk -F';' '$2 ~ /^run-/ && $5 == "perf-app" { if ($10 > m) m = $10 } END { print m + 0 }' "$MONITOR")"
    floor="$(awk -F';' 'NR > 1 { if (m == "" || $3 < m) m = $3 } END { print m + 0 }' "$MONITOR")"
    app_limit="$(to_mib "$PERF_APP_MEMORY")"
    line "| Item | Value |"
    line "| --- | --- |"
    line "| \`pm.max_children\` (docker/app/php-fpm.conf) | $children |"
    line "| Application container at rest | $rest MiB |"
    line "| Application container at its peak during the runs | $peak MiB of its limit of $app_limit MiB |"
    line "| PHP-FPM processes at their peak (the master included) | $workers_peak |"
    line "| The largest PHP-FPM process during the runs | $worker_max MiB |"
    line "| The pool full: \`pm.max_children\` × the largest process | $( [ "$children" != unknown ] && echo "$(( children * worker_max )) MiB" || echo unknown) |"
    line "| PostgreSQL at its peak | $(awk -F';' '$5 == "perf-db" { if ($6 > m) m = $6 } END { print m + 0 }' "$MONITOR") MiB of $(to_mib "$PERF_DB_MEMORY") MiB |"
    line "| k6 at its peak | $(awk -F';' '$5 == "k6" { if ($6 > m) m = $6 } END { print m + 0 }' "$MONITOR") MiB of $(to_mib "$PERF_K6_MEMORY") MiB |"
    line "| The host's least available memory during the whole run | $floor MiB (the guard's floor $PERF_MEMORY_FLOOR_MIB MiB) |"
    awk -F';' 'NR > 1 && $5 ~ /^staging-/ { if ($6 > m[$5]) m[$5] = $6 } END { for (k in m) printf "| %s at its peak | %d MiB |\n", k, m[k] }' "$MONITOR" >> "$REPORT"
    line ""
    if [ "$children" = unknown ] || [ "$worker_max" -lt 1 ] || [ "$peak" -lt 1 ]; then
        line "P-2's pool or footprint could not be read."
        missing "P-2's pool and footprint"
        return
    fi
    if [ -f "$PERF_OUTPUT_DIR/argon2.json" ]; then
        # The configured parameters not fitting is a finding for AC-048-02, never a change here.
        harness argon2-fit --children="$children" --worker="$worker_max" --limit="$app_limit" >> "$REPORT" || line "**The configured Argon2id parameters do not fit the application's limit with the pool full: a finding for AC-048-02.**"
    else
        missing "P-2's fit of the Argon2id parameters (no P-1)"
    fi
}

# The sections of P-3's resolver (tests/Performance/TimeoutResolver.php), each read by a read-only command.
p3_inputs() {
    local file content hosts
    echo "@@@PERF-SECTION fpm@@@"
    compose exec -T perf-app php-fpm -tt 2>&1 || true
    echo "@@@PERF-SECTION nginx@@@"
    compose exec -T perf-app nginx -T 2>&1 || true
    echo "@@@PERF-SECTION db@@@"
    compose exec -T perf-db psql -X -At -U postgres -d bantukasir_perf -c "select pg_catalog.unnest(s.setconfig) from pg_catalog.pg_db_role_setting s join pg_catalog.pg_roles r on r.oid = s.setrole join pg_catalog.pg_database d on d.oid = s.setdatabase where r.rolname = 'bk_perf_runtime' and d.datname = 'bantukasir_perf'" 2>/dev/null || true
    [ -n "$PROXY" ] || return 0
    echo "@@@PERF-SECTION proxy-version@@@"
    echo "Version: $(docker inspect --format '{{index .Config.Labels "org.opencontainers.image.version"}}' "$PROXY" 2>/dev/null || true)"
    echo "@@@PERF-SECTION proxy-api@@@"
    docker exec "$PROXY" wget -qO- -T 5 "$PERF_PROXY_API" 2>/dev/null || true
    echo ""
    # Only the keys that set a timeout, a servers transport or a static file: no other argument or variable
    # (an e-mail of the certificates, a token) leaves the inspection.
    echo "@@@PERF-SECTION proxy-args@@@"
    docker inspect --format '{{range .Args}}{{println .}}{{end}}' "$PROXY" 2>/dev/null | grep -iE '^--?(entrypoints\.[a-z0-9_-]+\.transport\.respondingtimeouts\.|serverstransport\.forwardingtimeouts\.)[a-z]+=' || true
    echo "@@@PERF-SECTION proxy-env@@@"
    docker inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$PROXY" 2>/dev/null | grep -E '^TRAEFIK_(ENTRYPOINTS_[A-Z0-9_]+_TRANSPORT_RESPONDINGTIMEOUTS|SERVERSTRANSPORT_FORWARDINGTIMEOUTS)_[A-Z]+=' || true
    echo "@@@PERF-SECTION proxy-static@@@"
    docker inspect --format '{{range .Args}}{{println .}}{{end}}' "$PROXY" 2>/dev/null | grep -iE '^--?configfile' | sed -E 's/=.*$/ configfile set/' || true
    echo "@@@PERF-SECTION labels@@@"
    docker inspect --format '{{range $key, $value := .Config.Labels}}{{$key}}={{$value}}{{println}}{{end}}' "$STAGING_APP" 2>/dev/null | grep -iE '^traefik\.http\.services\.[^.=]+\.loadbalancer\.serverstransport=' || true
    for file in $PERF_INGRESS_FILES; do
        content="$(docker exec "$PROXY" cat "$PERF_INGRESS_DIR/$file" 2>/dev/null || true)"
        [ -n "$content" ] || continue
        # The hostnames of the rules, for the sanitizer only; the credential and the hostnames never reach
        # the resolver.
        hosts="$(printf '%s\n' "$content" | grep -oE 'Host\(`[^`]+`\)' | sed -E 's/^Host\(`//; s/`\)$//' || true)"
        INGRESS_HOSTS="$INGRESS_HOSTS $hosts"
        echo "@@@PERF-SECTION ingress:$file@@@"
        printf '%s\n' "$content" | grep -vE '\$2[aby]\$' | sed -E 's/"users"[[:space:]]*:[[:space:]]*\[[^]]*\]/"users": []/; s/Host\(`[^`]*`\)/Host(`redacted`)/g' || true
    done
}

p3_timeouts() {
    local output missing_rows other_rows
    section "9. P-3 — the effective timeouts of TR-TIME-03 (D-161 Q-5)"
    phase p3
    output="$PERF_STATE_DIR/p3.md"
    # The inputs pass through a file of the state folder (mode 0700) and are removed at once.
    p3_inputs > "$PERF_STATE_DIR/p3.in"
    harness timeouts < "$PERF_STATE_DIR/p3.in" > "$output" || true
    rm -f "$PERF_STATE_DIR/p3.in"
    cat "$output" >> "$REPORT"
    line ""
    line "Traefik reads one static source: arguments, variables or a file. A file at its default path, which the runner does not read, would take precedence over the arguments; the proxy's API, where it answers, gives the effective values."
    missing_rows="$(grep -cE '^\|[^|]*\|[^|]*\|[^|]*\| MISSING \|' "$output" || true)"
    other_rows="$(grep -E '^\|[^|]*\|[^|]*\|[^|]*\| MISSING \|' "$output" | grep -cvE "^\| (The shared proxy|BantuKasir's ingress) \|" || true)"
    if ! grep -qx 'P3_MISSING 0' "$output"; then
        if rehearsal && [ "${other_rows:-0}" -eq 0 ] && [ "${missing_rows:-0}" -gt 0 ]; then
            missing "P-3's timeouts of the shared proxy" server-only
        else
            missing "P-3's timeouts ($(grep -E '^P3_MISSING ' "$output" | cut -d' ' -f2 || echo unknown) not resolved)"
        fi
    fi
}

# ---------------------------------------------------------------- 11. and 12. the gate and the report

completeness() {
    local item
    section "10. Completeness (D-161 Q-5)"
    line "| Mandatory measurement | Result |"
    line "| --- | --- |"
    line "| Preflight | PRESENT |"
    for item in "${MISSING[@]}"; do
        line "| $item | MISSING |"
    done
    line ""
    line "COMPLETENESS missing=${#MISSING[@]} server_only=$SERVER_ONLY_MISSING"
    section "11. Result"
    if [ "${#MISSING[@]}" -eq 0 ]; then
        line "**RESULT: COMPLETE** — every mandatory measurement is present; each budget's verdict is in its run's table. The verdicts are measurements, never FINAL_PASS: the Owner accepts the budgets (AC-048-01)."
        return 0
    fi
    line "**RESULT: INCOMPLETE** — missing: $(IFS=';'; echo "${MISSING[*]}"). An incomplete report is never PERF01's evidence."
    return 7
}

sanitize() {
    local file pattern count=0 name escaped
    local -a patterns=() names=()
    patterns+=('\b([0-9]{1,3}\.){3}[0-9]{1,3}\b')
    patterns+=('[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}')
    patterns+=('https?://[^ |)]*')
    names+=("$(hostname 2>/dev/null || true)" "$(hostname -f 2>/dev/null || true)" "$PERF_OUTPUT_DIR" "$PERF_BUNDLE" "$HOME" "$PERF_INGRESS_DIR")
    for name in $INGRESS_HOSTS $PERF_STAGING_APP $PERF_STAGING_DB $PERF_PROXY_CONTAINER; do
        names+=("$name")
    done
    for name in "$STAGING_APP" "$STAGING_DB" "$PROXY"; do
        if [ -n "$name" ]; then
            names+=("$(docker inspect --format '{{.Name}}' "$name" 2>/dev/null | sed 's#^/##' || true)" "${name:0:12}")
        fi
    done
    for name in "${names[@]}"; do
        if [ -n "$name" ] && [ "${#name}" -ge 3 ]; then
            escaped="$(printf '%s' "$name" | sed -E 's/[][\.*^$/+?(){}|#]/\\&/g')"
            # A path is matched as written; a name only as a whole word.
            case "$name" in
                */*) patterns+=("$escaped") ;;
                *) patterns+=("\\b${escaped}\\b") ;;
            esac
        fi
    done
    for file in "$REPORT" "$MONITOR"; do
        [ -f "$file" ] || continue
        for pattern in "${patterns[@]}"; do
            if grep -qE "$pattern" "$file" 2>/dev/null; then
                # The application's own address on the internal network is no identity of the server.
                if [ "$pattern" = 'https?://[^ |)]*' ] && ! grep -E "$pattern" "$file" | grep -vE 'https?://perf-app:8080' > /dev/null; then
                    continue
                fi
                count=$(( count + $(grep -cE "$pattern" "$file" || true) ))
                sed -E -i "s#$pattern#[REDACTED]#g" "$file" 2>/dev/null || return 1
            fi
        done
        # Whatever is left of a pattern fails the report.
        for pattern in "${patterns[@]}"; do
            if [ "$pattern" != 'https?://[^ |)]*' ] && grep -qE "$pattern" "$file" 2>/dev/null; then
                return 1
            fi
        done
    done
    line ""
    line "Sanitized: $count line(s) redacted; the report holds no host name, address, e-mail address, path of the server or name of another container."
}

report_header() {
    mkdir -p "$PERF_OUTPUT_DIR"
    chmod 0700 "$PERF_OUTPUT_DIR"
    {
        if rehearsal; then
            echo "# PERF01 — REHEARSAL of the operator runner on CI (not PERF01 evidence)"
        else
            echo "# PERF01 — the operator's run on the intended server (TASK-048, D-159, D-161)"
        fi
        echo ""
        echo "- Revision \`$PERF_REVISION\` of the branch, built by CI run ${PERF_BUILD_RUN:-unknown}; performance image \`$PERF_IMAGE_ID\`."
        echo "- Started $(date -u +%Y-%m-%dT%H:%M:%SZ) (UTC); $(TZ=Asia/Jakarta date +'%d %B %Y %H:%M') WIB."
        echo "- Dataset: the provisional base dataset (gate G2 OPEN, OPEN_ITEMS T-09), scale $PERF_SCALE millionths, seed $PERF_SEED. The growth dataset's check (PERF01 item 2) runs in CI at two scales (D-159, D-161), not here."
    } > "$REPORT"
}

finish() {
    local status=$?
    stop_monitor
    if [ "${RUN_STARTED:-0}" = 1 ]; then
        compose --profile load down --remove-orphans > /dev/null 2>&1 || true
        rm -f "$PERF_STATE_DIR/p3.in"
        if [ -f "$REPORT" ]; then
            line ""
            line "- Ended $(date -u +%Y-%m-%dT%H:%M:%SZ) (UTC), exit status $status; the environment's containers and network removed, its volumes and image kept for the teardown."
            if sanitize; then
                log "report: $REPORT"
                log "report SHA-256: $(sha256sum "$REPORT" | cut -d' ' -f1) — send it with the report"
            else
                log "the report could not be sanitized: do not send it"
                status=6
            fi
        fi
    fi
    exit "$status"
}

# ---------------------------------------------------------------- commands

command="${1:-}"
check_sizes

case "$command" in
    preflight)
        load_bundle
        report_header
        preflight
        ;;
    run)
        load_bundle
        report_header
        preflight
        trap finish EXIT
        RUN_STARTED=1
        load_secrets
        load_image
        start_environment
        start_monitor
        sleep $(( PERF_MONITOR_SECONDS * 3 ))
        p1_argon
        build_dataset
        runs
        stop_monitor
        check_abort
        p2_pool
        p3_timeouts
        phase done
        completeness || exit 7
        ;;
    status)
        echo "phase: $(cat "$PERF_STATE_DIR/phase" 2>/dev/null || echo none)"
        placeholder_secrets
        export PERF_IMAGE="${PERF_IMAGE:-unused}"
        compose ps --format '{{.Service}} {{.State}} {{.Status}}' 2>/dev/null || true
        if [ -f "$REPORT" ]; then
            tail -n 5 "$REPORT"
        fi
        ;;
    stop)
        placeholder_secrets
        export PERF_IMAGE="${PERF_IMAGE:-unused}"
        compose --profile load down --remove-orphans
        log "stopped: containers and network removed; volumes and image kept"
        ;;
    teardown)
        [ "${2:-}" = "--confirm-remove-perf-data" ] || { echo "teardown removes the environment's volumes and image: only with --confirm-remove-perf-data, after the Owner's approval of that exact operation" >&2; exit 2; }
        load_bundle
        placeholder_secrets
        unlabelled="$(docker volume ls --filter "label=com.docker.compose.project=$PROJECT" --format '{{.Name}} {{.Label "com.bantukasir.perf"}}' | awk '$2 != "temporary" { print $1 }')"
        [ -z "$unlabelled" ] || { echo "a volume of the project is not labelled as the performance environment's: nothing removed" >&2; exit 5; }
        log "removing the performance environment: its containers, network and volumes, the image $PERF_IMAGE, and the runner's secrets"
        compose --profile load down --volumes --remove-orphans
        docker image rm "$PERF_IMAGE" > /dev/null 2>&1 || true
        rm -rf "$PERF_STATE_DIR"
        log "removed"
        ;;
    *)
        echo "usage: bash perf01-runner.sh preflight|run|status|stop|teardown --confirm-remove-perf-data" >&2
        exit 2
        ;;
esac
