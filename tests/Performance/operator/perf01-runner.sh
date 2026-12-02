#!/usr/bin/env bash
# The operator runner of PERF01 (TASK-048; DECISIONS D-159; ACCEPTANCE_SUITES PERF01; TECHNICAL_RULES
# section 13; ENVIRONMENTS sections 2 and 17.2). One script, run by the operator on the intended
# server from the bundle that CI built and checked (.github/workflows/performance.yml), never by an
# agent (ENVIRONMENTS ENV-03). It builds nothing: the performance image comes from the bundle, and
# PostgreSQL and k6 are the images pinned by digest in compose.yaml.
#
#   bash perf01-runner.sh preflight      the checks of the server and the bundle; changes nothing
#   bash perf01-runner.sh run            preflight, then the whole run, then the report; stops the
#                                        environment's containers at the end and keeps its volumes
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
#   2. the image loaded from the bundle and checked by its identifier;
#   3. the temporary environment: its own PostgreSQL, the setup script of ENV-30 with the marker
#      performance, the migrations as its own migration role, the application; every password and the
#      application key made here, kept in PERF_STATE_DIR (mode 0700), never printed;
#   4. the resource monitor in the background, every PERF_MONITOR_SECONDS: the host's available memory
#      and load, each container's memory and processor, the PHP-FPM workers; when the host's available
#      memory falls below PERF_MEMORY_FLOOR_MIB it stops the load and the environment at once, so that
#      the server's other services keep their memory;
#   5. P-1 (ADR-004 item 7): Argon2id timed in the application container;
#   6. the provisional base dataset (TECHNICAL_RULES section 13.2) through the Actions, at PERF_SCALE;
#   7. PERF_RUNS runs of PERF_SECONDS seconds: each with its plan, k6 and its record, every budget of
#      section 13.1 WITHIN, MISS or NO_SAMPLE, a reconciliation before and after;
#   8. P-2: the worker pool's footprint against the application's limit, at rest and at its peak;
#   9. P-3 (TR-TIME-03): the timeouts of the image and, read only, of the shared proxy when the
#      operator names its container (PERF_PROXY_CONTAINER) and of BantuKasir's ingress file
#      (PERF_INGRESS_FILE);
#  10. the report, sanitized: sizes, durations, versions and results only; no host name, address,
#      container name of another service, path of the server or credential. The operator sends
#      PERF_OUTPUT_DIR/report.md to the Owner; nothing else leaves the server.
#
# The settings below have their defaults; the operator may set any of them before the command. Exit
# status: 0 done; 2 usage; 3 preflight refused; 4 stopped by the memory guard; 5 a step failed; 6 the
# report could not be sanitized.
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
: "${PERF_APP_MEMORY:=1536m}"
: "${PERF_DB_CPUS:=1.0}"
: "${PERF_DB_MEMORY:=1536m}"
: "${PERF_K6_CPUS:=0.5}"
: "${PERF_K6_MEMORY:=512m}"
: "${PERF_OBSERVE:=}"
: "${PERF_PROXY_CONTAINER:=}"
: "${PERF_INGRESS_FILE:=}"
: "${PERF_REHEARSAL:=}"
: "${PERF_HOST_KIND:=the intended server, the containers of the performance target}"
export PERF_APP_CPUS PERF_APP_MEMORY PERF_DB_CPUS PERF_DB_MEMORY PERF_K6_CPUS PERF_K6_MEMORY PERF_REHEARSAL PERF_HOST_KIND

COMPOSE_FILE_PATH="$PERF_BUNDLE/compose.yaml"
export PERF_SETUP_SQL="$PERF_BUNDLE/setup.sql"
export PERF_SCENARIO="$PERF_BUNDLE/perf01.js"
REPORT="$PERF_OUTPUT_DIR/report.md"
MONITOR="$PERF_OUTPUT_DIR/monitor.csv"
SETUP_MIB=128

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

compose() {
    docker compose -p "$PROJECT" -f "$COMPOSE_FILE_PATH" "$@"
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
            echo "$name must be a whole number of MiB or GiB, such as 1536m or 2g" >&2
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

# ---------------------------------------------------------------- 1. preflight

preflight() {
    local tool missing="" cpus total available load1 root free_gib limits cpu_limits ntp="unknown" alias=0 name state

    section "1. Preflight"
    for tool in docker sha256sum gzip awk df nproc head base64 tr; do
        command -v "$tool" > /dev/null 2>&1 || missing="$missing $tool"
    done
    [ -z "$missing" ] || fail 3 "missing tools:$missing"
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

    for name in $PERF_OBSERVE; do
        alias=$((alias + 1))
        state="$(docker inspect --format '{{.State.Running}} {{.HostConfig.Memory}} {{.HostConfig.NanoCpus}}' "$name" 2>/dev/null || echo "missing 0 0")"
        line "- Observed container observed-$alias (named by the operator, read only): running $(echo "$state" | awk '{ print $1 }'), memory limit $(echo "$state" | awk '{ print ($2 == 0) ? "none" : int($2 / 1048576) " MiB" }'), processor limit $(echo "$state" | awk '{ print ($3 == 0) ? "none" : $3 / 1000000000 }')."
    done

    [ "$cpus" -ge 2 ] || fail 3 "fewer than 2 processors"
    awk -v s="$cpu_limits" -v n="$cpus" 'BEGIN { exit !(s <= n) }' || fail 3 "the processor limits exceed the processors"
    [ $(( available - limits )) -ge "$PERF_MEMORY_RESERVE_MIB" ] || fail 3 "the measured headroom cannot hold the limits and the reserve: a stop for the Owner, never a change of memory (ENVIRONMENTS section 17.2)"
    [ "${free_gib:-0}" -ge "$PERF_DISK_MIN_GIB" ] || fail 3 "not enough free disk for Docker"
    awk -v l="$load1" -v n="$PERF_LOAD_MAX" 'BEGIN { exit !(l < n) }' || fail 3 "the server is busy now (load at or above $PERF_LOAD_MAX): choose another window"
    line ""
    line "**PREFLIGHT: PASS**"
    log "PREFLIGHT PASS"
}

# ---------------------------------------------------------------- 2. and 3. the image and the environment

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
    section "2. The temporary environment"
    compose up -d --wait perf-db > /dev/null
    compose run --rm --no-deps perf-db-setup > "$PERF_STATE_DIR/setup.log" 2>&1 || fail 5 "the setup script of ENV-30 refused (its output is in the state folder)"
    DB_MIGRATION_USERNAME=bk_perf_migration DB_MIGRATION_PASSWORD="$PERF_DB_MIGRATION_PASSWORD" \
        compose run --rm --no-deps -e DB_MIGRATION_USERNAME -e DB_MIGRATION_PASSWORD perf-app php artisan migrate --database=pgsql_migration --force --no-interaction > "$PERF_STATE_DIR/migrate.log" 2>&1 \
        || fail 5 "the migrations failed (their output is in the state folder)"
    compose up -d --wait perf-app > /dev/null || fail 5 "the application did not become healthy"
    line "- PostgreSQL by the pinned digest, the database made by ENV-30's script with the marker performance; $(grep -c 'DONE' "$PERF_STATE_DIR/migrate.log" || true) migrations applied as the migration role; the application healthy (RH-01)."
}

# ---------------------------------------------------------------- 4. the monitor

container_of() {
    compose ps -q "$1" 2>/dev/null | head -n 1
}

monitor_loop() {
    local app db stamp available load1 phase k6 workers alias name
    declare -A aliases=()
    # The monitor's own subshell keeps sampling when one reading fails (a container that just ended).
    set +e +o pipefail
    app="$(container_of perf-app)"
    db="$(container_of perf-db)"
    alias=0
    for name in $PERF_OBSERVE; do
        alias=$((alias + 1))
        aliases["$name"]="observed-$alias"
    done
    echo "time;phase;host_available_mib;load1;container;memory_mib;cpu_percent;fpm_processes;fpm_rss_sum_mib;fpm_rss_max_mib" > "$MONITOR"
    while [ ! -f "$PERF_STATE_DIR/monitor.stop" ]; do
        stamp="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
        available="$(mem_available_mib)"
        load1="$(cut -d' ' -f1 /proc/loadavg)"
        phase="$(cat "$PERF_STATE_DIR/phase" 2>/dev/null || echo unknown)"
        k6="$(docker ps -q --filter "label=com.docker.compose.project=$PROJECT" --filter "label=com.docker.compose.service=k6" | head -n 1)"
        workers="$(docker exec "$app" sh -c 'cat /proc/[0-9]*/status 2>/dev/null' 2>/dev/null | awk '/^Name:/ { n = $2 } /^VmRSS:/ { if (n == "php-fpm") { c++; s += $2; if ($2 > m) m = $2 } } END { printf "%d;%d;%d", c, int(s / 1024), int(m / 1024) }')"
        docker stats --no-stream --format '{{.ID}};{{.Name}};{{.MemUsage}};{{.CPUPerc}}' "$app" "$db" ${k6:+"$k6"} $PERF_OBSERVE 2>/dev/null \
            | while IFS=';' read -r id cname usage cpu; do
                [ -n "$cname" ] || continue
                local label="${aliases[$cname]:-}"
                if [ -z "$label" ]; then
                    case "$id" in
                        "${app:0:12}"*) label=perf-app ;;
                        "${db:0:12}"*) label=perf-db ;;
                        *) label=k6 ;;
                    esac
                fi
                local mib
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

# ---------------------------------------------------------------- 5. to 7. P-1, the dataset and the runs

p1_argon() {
    section "3. P-1 — Argon2id (ADR-004 item 7)"
    # Its hashes are no rest: P-2's footprint at rest is read before them.
    phase p1
    harness argon2 --hashes="$PERF_ARGON_HASHES" >> "$REPORT" || fail 5 "P-1 failed"
    copy_out argon2.json
    line ""
    line "The application container's limits: $PERF_APP_MEMORY, $PERF_APP_CPUS processors; the server ran its other services as usual."
}

build_dataset() {
    local started
    section "4. The provisional base dataset (TECHNICAL_RULES section 13.2; G2 OPEN)"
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
    local run started status=0
    section "5. PERF01 runs (TECHNICAL_RULES section 13.1)"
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
        harness record --run="$run" >> "$REPORT" || status=1
        copy_out "record-$run.json"
        if [ "$status" -ne 0 ]; then
            fail 5 "run $run's record names a metric without a sample or a reconciliation that is not clean (its table above)"
        fi
    done
    phase after
}

# ---------------------------------------------------------------- 8. and 9. P-2 and P-3

p2_pool() {
    local children rest peak workers_peak worker_max floor app_limit
    section "6. P-2 — the worker pool and the memory"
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
    awk -F';' 'NR > 1 && $5 ~ /^observed-/ { if ($6 > m[$5]) m[$5] = $6 } END { for (k in m) printf "| %s at its peak | %d MiB |\n", k, m[k] }' "$MONITOR" >> "$REPORT"
}

p3_timeouts() {
    local args
    section "7. P-3 — the timeouts of TR-TIME-03"
    line "| Where | Setting | Value |"
    line "| --- | --- | --- |"
    compose exec -T perf-app sh -c "grep -m1 -hE '^request_terminate_timeout' /usr/local/etc/php-fpm.d/zzz-bantukasir.conf; grep -rhoE '(fastcgi|proxy|client|send|keepalive)_[a-z_]*timeout[[:space:]]+[^;]+' /etc/nginx/ 2>/dev/null" 2>/dev/null \
        | sed -E 's/[[:space:]]*=[[:space:]]*/ /; s/[[:space:]]+/ /g' \
        | awk '{ printf "| The image | %s | %s |\n", $1, $2 }' >> "$REPORT" || true
    if [ -n "$PERF_PROXY_CONTAINER" ]; then
        line "| The shared proxy | image | $(docker inspect --format '{{.Config.Image}}' "$PERF_PROXY_CONTAINER" 2>/dev/null | sed -E 's/@.*//; s/^.*\///') |"
        args="$(docker inspect --format '{{range .Args}}{{println .}}{{end}}' "$PERF_PROXY_CONTAINER" 2>/dev/null | grep -iE 'timeout' | sed -E 's/^--//' || true)"
        if [ -n "$args" ]; then
            echo "$args" | awk -F'=' '{ printf "| The shared proxy | %s | %s |\n", $1, $2 }' >> "$REPORT"
        else
            line "| The shared proxy | its timeouts | none set in its arguments: Traefik's defaults apply (entry points: read 60 s, write none, idle 180 s; to the service: no response timeout) |"
        fi
    else
        line "| The shared proxy | — | \`NOT_RUN\`: PERF_PROXY_CONTAINER not given; the operator reports its timeouts |"
    fi
    if [ -n "$PERF_INGRESS_FILE" ] && [ -r "$PERF_INGRESS_FILE" ]; then
        if grep -qiE 'timeout' "$PERF_INGRESS_FILE"; then
            grep -iE 'timeout' "$PERF_INGRESS_FILE" | sed -E 's/[",]//g; s/^[[:space:]]+//' | awk -F':' '{ printf "| BantuKasir ingress file | %s | %s |\n", $1, $2 }' >> "$REPORT"
        else
            line "| BantuKasir ingress file | its timeouts | none set (section 9.1's templates set none) |"
        fi
    else
        line "| BantuKasir ingress file | — | \`NOT_RUN\`: PERF_INGRESS_FILE not given |"
    fi
    line "| Cloudflare | origin timeout | not readable from the server: 125 s on the Free plan (ENVIRONMENTS section 7) unless the operator reports a rule that changes it |"
}

# ---------------------------------------------------------------- 10. the report

sanitize() {
    local file pattern count=0 name escaped
    local -a patterns=()
    patterns+=('\b([0-9]{1,3}\.){3}[0-9]{1,3}\b')
    patterns+=('[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}')
    patterns+=('https?://[^ |)]*')
    for name in "$(hostname 2>/dev/null || true)" "$(hostname -f 2>/dev/null || true)" $PERF_OBSERVE "$PERF_PROXY_CONTAINER" "$PERF_INGRESS_FILE" "$PERF_OUTPUT_DIR" "$PERF_BUNDLE" "$HOME"; do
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
        for pattern in "${patterns[@]}"; do
            if grep -qE "$pattern" "$file" 2>/dev/null; then
                # The application's own address on the internal network is no identity of the server.
                if [ "$pattern" = 'https?://[^ |)]*' ] && ! grep -E "$pattern" "$file" | grep -vqE 'https?://perf-app:8080'; then
                    continue
                fi
                count=$(( count + $(grep -cE "$pattern" "$file" || true) ))
                sed -E -i "s#$pattern#[REDACTED]#g" "$file" 2>/dev/null || return 1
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
        if [ "$PERF_REHEARSAL" = 1 ]; then
            echo "# PERF01 — REHEARSAL of the operator runner on CI (not PERF01 evidence)"
        else
            echo "# PERF01 — the operator's run on the intended server (TASK-048, D-159)"
        fi
        echo ""
        echo "- Revision \`$PERF_REVISION\` of the branch, built by CI run ${PERF_BUILD_RUN:-unknown}; performance image \`$PERF_IMAGE_ID\`."
        echo "- Started $(date -u +%Y-%m-%dT%H:%M:%SZ) (UTC); $(TZ=Asia/Jakarta date +'%d %B %Y %H:%M') WIB."
        echo "- Dataset: the provisional base dataset (gate G2 OPEN, OPEN_ITEMS T-09), scale $PERF_SCALE millionths, seed $PERF_SEED. The growth dataset's check (PERF01 item 2) runs in CI (D-159), not here."
    } > "$REPORT"
}

finish() {
    local status=$?
    stop_monitor
    if [ "${RUN_STARTED:-0}" = 1 ]; then
        compose --profile load down --remove-orphans > /dev/null 2>&1 || true
        if [ -f "$REPORT" ]; then
            line ""
            line "- Ended $(date -u +%Y-%m-%dT%H:%M:%SZ) (UTC), exit status $status; the environment's containers and network removed, its volumes and image kept for the teardown."
            sanitize || { log "the report could not be sanitized: do not send it"; status=6; }
        fi
        log "report: $REPORT"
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
        section "8. Result"
        line "**RESULT: COMPLETE** — every step ran; each budget's verdict is in its run's table. The verdicts are measurements, never FINAL_PASS: the Owner accepts the budgets (AC-048-01)."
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
        echo "usage: bash perf01-runner.sh preflight|run|stop|teardown --confirm-remove-perf-data" >&2
        exit 2
        ;;
esac
