#!/usr/bin/env bash
# The operator's bundle of PERF01 (TASK-048; DECISIONS D-159), built by CI's job Performance bundle
# (.github/workflows/performance.yml), never on the server: the release stage of docker/app/Dockerfile
# at this commit, the performance image on it (docker/perf/Dockerfile), saved and compressed, with the
# runner, the Compose file of the performance target, ENV-30's setup script, the k6 scenarios, the
# bundle's facts and the SHA-256 of every file. The image is never pushed to a registry or tagged as a
# release (REL-10); the operator receives the bundle as the run's artifact.
#
#   bash tests/Performance/operator/build-bundle.sh <folder>
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
cd "$ROOT"

OUT="${1:?the folder of the bundle}"
REVISION="$(git rev-parse HEAD)"
SHORT="${REVISION:0:12}"
RELEASE="bantukasir-release:perf-$SHORT"
IMAGE="bantukasir-perf:$SHORT"

docker build -f docker/app/Dockerfile --target release -t "$RELEASE" .
docker build -f docker/perf/Dockerfile --build-arg RELEASE_IMAGE="$RELEASE" -t "$IMAGE" .

# The image starts only in the environment performance (docker/perf/entrypoint.sh).
if docker run --rm -e APP_ENV=production -e APP_ENVIRONMENT_NAME=production "$IMAGE" true; then
    echo "The performance image started outside the environment performance." >&2
    exit 1
fi
docker run --rm -e APP_ENV=performance -e APP_ENVIRONMENT_NAME=performance "$IMAGE" php -r 'require "vendor/autoload.php"; exit(class_exists(Tests\Performance\GrowthCheck::class) ? 0 : 1);'

mkdir -p "$OUT"
docker save "$IMAGE" | gzip -6 > "$OUT/bantukasir-perf-image.tar.gz"
cp tests/Performance/operator/perf01-runner.sh docker/perf/compose.yaml database/setup/setup.sql tests/Performance/scenarios/perf01.js "$OUT/"

{
    echo "PERF_REVISION=$REVISION"
    echo "PERF_HEAD=${PERF_HEAD:-}"
    echo "PERF_IMAGE=$IMAGE"
    echo "PERF_IMAGE_ID=$(docker image inspect --format '{{.Id}}' "$IMAGE")"
    echo "PERF_BUILD_RUN=${GITHUB_RUN_ID:-local}"
} > "$OUT/bundle.env"

(cd "$OUT" && sha256sum bantukasir-perf-image.tar.gz perf01-runner.sh compose.yaml setup.sql perf01.js bundle.env > SHA256SUMS)
cat "$OUT/bundle.env" "$OUT/SHA256SUMS"

# The image leaves this machine's store, so that the rehearsal loads it from the bundle's archive,
# as the operator's run does.
docker image rm "$IMAGE" > /dev/null
