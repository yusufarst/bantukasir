# The performance image of TASK-048 (DECISIONS D-159; ENVIRONMENTS section 2, the
# performance target): the release stage of docker/app/Dockerfile, built from the
# same commit just before, plus the performance harness — tests/Harness and
# tests/Performance with an autoloader that knows them — and an entrypoint that
# starts only in the environment performance. It is built and checked by GitHub
# Actions (.github/workflows/performance.yml), never on the server, and handed to
# the operator as a workflow artifact: it is never pushed to a registry, never
# tagged as a release and never deployed to staging or production (REL-10).
#
#   docker build -f docker/app/Dockerfile --target release -t bantukasir-release:perf .
#   docker build -f docker/perf/Dockerfile --build-arg RELEASE_IMAGE=bantukasir-release:perf -t bantukasir-perf:<commit> .
#
# docker/perf/Dockerfile.dockerignore, beside this file, replaces the root
# .dockerignore for this build only, so that the harness is in its context while
# the release's build keeps the root one.

ARG RELEASE_IMAGE

FROM composer:2.10.3@sha256:af98f42dfff7c68ba8d53c2164fd9fde1087b7d449514baa38c418b1f6bc4bac AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# The release's own production dependencies, from the same composer.lock, with the
# release's retries (docker/app/Dockerfile, stage vendor).
RUN for attempt in 1 2 3; do \
        composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs && exit 0; \
        echo "composer install failed (attempt $attempt of 3)" >&2; \
        if [ "$attempt" -lt 3 ]; then sleep $((attempt * 30)); fi; \
    done; \
    exit 1
COPY app ./app
COPY tests/Harness ./tests/Harness
COPY tests/Performance ./tests/Performance
# The root package's autoload-dev (Tests\ => tests/) beside the production packages:
# no development package is installed.
RUN composer dump-autoload --dev --no-interaction --no-scripts --optimize --ignore-platform-reqs

FROM ${RELEASE_IMAGE}
USER root
COPY --from=vendor /app/vendor ./vendor
COPY tests/Harness ./tests/Harness
COPY tests/Performance ./tests/Performance
COPY --chmod=0755 docker/perf/entrypoint.sh /usr/local/bin/bantukasir-entrypoint
# The harness's folder, which the Compose file of the performance target mounts as
# its results volume: an empty volume takes this owner and mode.
RUN set -eux; \
    mkdir -p storage/app/perf; \
    chown www-data:www-data storage/app/perf; \
    chmod 0700 storage/app/perf; \
    php -r 'require "vendor/autoload.php"; exit(class_exists(Tests\Performance\Recorder::class) && class_exists(Tests\Harness\Fixtures\TokoContoh::class) ? 0 : 1);'
LABEL org.opencontainers.image.title="BantuKasir performance image" \
      org.opencontainers.image.description="Release stage plus the performance harness, for the temporary performance target only; never a release"
USER www-data
ENTRYPOINT ["/usr/local/bin/bantukasir-entrypoint"]
