<?php

namespace Tests\Unit\Performance;

use PHPUnit\Framework\TestCase;
use Tests\Harness\Fixtures\TokoContoh;
use Tests\Performance\Recorder;
use Tests\Unit\StaticChecks\RunsChecks;

/**
 * The temporary performance target of D-159 (ENVIRONMENTS section 2 and 17.2; TASK-048 B-1 to B-3): the
 * harness accepts the environment performance beside test and local and never drill, staging or
 * production; ENV-30's setup script gives that marker; the performance image starts only there and is
 * the release stage plus the harness; its Compose file limits every container, publishes nothing and
 * reaches nothing outside its internal network; the runner removes data only on its explicit
 * confirmation and only what is labelled as the performance environment's; and the workflow that builds
 * the bundle pins its actions and publishes no image. With D-161 (TASK-048 R-3, R-4): the target at
 * staging's limits, compared before the run; staging and the proxy only read; the completeness gate; the
 * growth job at both scales, failing on UNBOUNDED, with the index's rehearsal on populated data.
 */
final class PerformanceTargetTest extends TestCase
{
    use RunsChecks;

    public function test_the_harness_accepts_the_performance_target_and_never_another_real_environment(): void
    {
        $this->assertSame(['test', 'local', 'performance'], TokoContoh::ENVIRONMENTS);
        $this->assertSame('performance', Recorder::TARGET);

        $perf = $this->file('tests/Performance/perf.php');
        $this->assertStringContainsString("\$app->environment(['local', 'testing', Recorder::TARGET])", $perf);

        foreach (['database/setup/setup.sql', 'database/setup/verify.sql'] as $file) {
            $this->assertStringContainsString("NOT IN ('local', 'test', 'drill', 'performance', 'staging', 'production')", $this->file($file), $file);
        }

        // performance is no marker that may go without passwords or share its roles (setup.sql).
        $setup = $this->file('database/setup/setup.sql');
        $this->assertStringContainsString("WHEN :'bk_marker' NOT IN ('local', 'test')\n     AND '' IN (", $setup);
    }

    public function test_the_performance_image_is_the_release_stage_plus_the_harness_and_starts_only_there(): void
    {
        $dockerfile = $this->file('docker/perf/Dockerfile');
        $this->assertMatchesRegularExpression('/^FROM \$\{RELEASE_IMAGE\}$/m', $dockerfile);
        $this->assertStringContainsString('COPY tests/Harness ./tests/Harness', $dockerfile);
        $this->assertStringContainsString('COPY tests/Performance ./tests/Performance', $dockerfile);
        $this->assertStringContainsString('--no-dev', $dockerfile);
        $this->assertMatchesRegularExpression('/^USER www-data$/m', $dockerfile);

        $ignore = $this->file('docker/perf/Dockerfile.dockerignore');
        $this->assertDoesNotMatchRegularExpression('/^tests$/m', $ignore);
        $this->assertMatchesRegularExpression('/^\.env$/m', $ignore);
        $this->assertMatchesRegularExpression('/^storage$/m', $ignore);

        $entrypoint = $this->file('docker/perf/entrypoint.sh');
        $this->assertStringContainsString('if [ "${APP_ENV:-}" != performance ] || [ "${APP_ENVIRONMENT_NAME:-}" != performance ]; then', $entrypoint);
        $this->assertStringNotContainsString('migrate', (string) preg_replace('/^#.*$/m', '', $entrypoint));
    }

    public function test_every_container_of_the_target_is_limited_and_nothing_is_published(): void
    {
        $compose = $this->file('docker/perf/compose.yaml');
        $root = $this->file('compose.yaml');
        $body = (string) strstr((string) strstr($compose, "\nservices:\n"), "\nvolumes:\n", true);
        preg_match_all('/^    ([a-z0-9-]+):\n(.*?)(?=^    [a-z0-9-]+:\n|\z)/sm', $body, $blocks, PREG_SET_ORDER);

        $this->assertSame(['perf-db', 'perf-db-setup', 'perf-app', 'k6'], array_column($blocks, 1));

        foreach ($blocks as [, $name, $block]) {
            $this->assertMatchesRegularExpression('/^        cpus: /m', $block, $name);
            $this->assertMatchesRegularExpression('/^        mem_limit: /m', $block, $name);
            $this->assertStringContainsString('oom_score_adj: 500', $block, $name);
            $this->assertStringContainsString('labels: *perf-labels', $block, $name);
            $this->assertStringNotContainsString('ports:', $block, $name);
            $this->assertMatchesRegularExpression('/^        networks:\n            - perf$/m', $block, $name);
        }

        $this->assertMatchesRegularExpression('/^name: bantukasir-perf$/m', $compose);
        $this->assertMatchesRegularExpression('/^    perf:\n        internal: true$/m', $compose);
        $this->assertStringContainsString('com.bantukasir.perf: temporary', $compose);
        $this->assertStringContainsString('BANTUKASIR_SETUP_MARKER: performance', $compose);
        $this->assertStringContainsString('APP_ENV: performance', $compose);
        $this->assertStringContainsString('APP_ENVIRONMENT_NAME: performance', $compose);
        $this->assertStringContainsString('APP_DEBUG: "false"', $compose);

        // The same pinned images as the local environment.
        preg_match_all('/image: ((?:postgres|grafana\/k6):[^@\s]+@sha256:[0-9a-f]{64})/', $compose, $images);
        $this->assertNotEmpty($images[1]);

        foreach ($images[1] as $image) {
            $this->assertStringContainsString($image, $root);
        }
    }

    public function test_the_runner_removes_data_only_on_its_confirmation_and_never_touches_another_project(): void
    {
        $runner = $this->file('tests/Performance/operator/perf01-runner.sh');
        $code = (string) preg_replace('/^\s*#.*$/m', '', $runner);

        $this->assertStringContainsString('set -euo pipefail', $code);
        $this->assertStringContainsString('PROJECT=bantukasir-perf', $code);
        $this->assertSame(1, substr_count($code, '--volumes'), 'Only the teardown removes volumes.');
        $this->assertMatchesRegularExpression('/teardown\)\n\s+\[ "\$\{2:-\}" = "--confirm-remove-perf-data" \] \|\| \{/', $code);
        $this->assertMatchesRegularExpression('/\$2 != "temporary"/', $code);

        foreach (['prune', 'volume rm', 'docker rm ', 'docker kill', 'rm -rf /', 'docker push', 'docker login', 'docker build', 'systemctl'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $code, $forbidden);
        }

        // Every Compose call goes through the project of the performance target.
        $this->assertStringContainsString('docker compose -p "$PROJECT" -f "$COMPOSE_FILE_PATH" "$@"', $code);
        $this->assertSame(1, substr_count($code, 'docker compose -p'));

        // Every docker stop is of the target's own k6, by the project's labels.
        preg_match_all('/[^\n]*docker stop[^\n]*/', $code, $stops);

        foreach ($stops[0] as $stop) {
            $this->assertStringContainsString('xargs -r docker stop', $stop);
        }

        $this->assertSame(substr_count($code, 'xargs -r docker stop'), substr_count($code, '--filter "label=com.docker.compose.project=$PROJECT" --filter "label=com.docker.compose.service=k6" | xargs -r docker stop'));

        // The memory guard and the headroom check of ENVIRONMENTS section 17.2.
        $this->assertStringContainsString('if [ "$available" -lt "$PERF_MEMORY_FLOOR_MIB" ]; then', $code);
        $this->assertStringContainsString('never a change of memory', $code);
    }

    public function test_the_target_defaults_to_staging_limits_and_the_runner_compares_them_before_it_starts(): void
    {
        // D-161 Q-3: 1,024 MiB each for the application and PostgreSQL, staging's limits.
        $compose = $this->file('docker/perf/compose.yaml');
        $this->assertSame(2, substr_count($compose, '${PERF_APP_MEMORY:-1024m}'));
        $this->assertSame(2, substr_count($compose, '${PERF_DB_MEMORY:-1024m}'));
        $this->assertStringNotContainsString('1536m', $compose);

        $code = $this->runnerCode();
        $this->assertStringContainsString(': "${PERF_APP_MEMORY:=1024m}"', $code);
        $this->assertStringContainsString(': "${PERF_DB_MEMORY:=1024m}"', $code);
        $this->assertStringContainsString('fail 3 "the target\'s memory limits differ from staging\'s: give the reason in PERF_LIMITS_DIFFERENCE', $code);
        $this->assertMatchesRegularExpression('/^    discover\n    limits\n\n    line ""\n    line "\*\*PREFLIGHT: PASS\*\*"$/m', $code);
    }

    public function test_the_runner_reads_staging_and_the_proxy_only_and_resolves_the_effective_timeouts(): void
    {
        $code = $this->runnerCode();

        // Inside another service's container only the cat of BantuKasir's ingress files and a GET of the
        // proxy's own API; inside the target, the monitor's reading of its processes.
        preg_match_all('/docker exec [^\n]*/', $code, $execs);
        $this->assertSame([
            'docker exec "$app" sh -c \'cat /proc/[0-9]*/status 2>/dev/null\' 2>/dev/null | awk \'/^Name:/ { n = $2 } /^VmRSS:/ { if (n == "php-fpm") { c++; s += $2; if ($2 > m) m = $2 } } END { printf "%d;%d;%d", c, int(s / 1024), int(m / 1024) }\')"',
            'docker exec "$PROXY" wget -qO- -T 5 "$PERF_PROXY_API" 2>/dev/null || true',
            'docker exec "$PROXY" cat "$PERF_INGRESS_DIR/$file" 2>/dev/null || true)"',
        ], $execs[0]);

        // Every other command on staging's containers or the proxy reads: inspect, stats or ps.
        foreach (explode("\n", $code) as $line) {
            if (preg_match('/\$(\{)?(STAGING_APP|STAGING_DB|PROXY)\b/', $line) === 1 && preg_match_all('/\bdocker ([a-z]+)/', $line, $verbs) > 0) {
                foreach ($verbs[1] as $verb) {
                    $this->assertContains($verb, ['inspect', 'stats', 'ps', 'exec'], $line);
                }
            }
        }

        foreach (['php-fpm -tt', 'nginx -T', 'pg_catalog.pg_db_role_setting', 'harness timeouts < "$PERF_STATE_DIR/p3.in"', 'rm -f "$PERF_STATE_DIR/p3.in"'] as $part) {
            $this->assertStringContainsString($part, $code);
        }

        // The arguments, variables and labels pass the inspection only by the keys of a timeout.
        $this->assertStringContainsString("grep -iE '^--?(entrypoints\\.[a-z0-9_-]+\\.transport\\.respondingtimeouts\\.|serverstransport\\.forwardingtimeouts\\.)[a-z]+='", $code);
        $this->assertStringContainsString("grep -E '^TRAEFIK_(ENTRYPOINTS_[A-Z0-9_]+_TRANSPORT_RESPONDINGTIMEOUTS|SERVERSTRANSPORT_FORWARDINGTIMEOUTS)_[A-Z]+='", $code);
        $this->assertStringContainsString("grep -vE '\\\$2[aby]\\\$'", $code);
    }

    public function test_the_completeness_gate_ends_incomplete_with_status_7_when_a_measurement_is_missing(): void
    {
        $code = $this->runnerCode();

        $this->assertSame(1, substr_count($code, '**RESULT: COMPLETE**'));
        $this->assertStringContainsString('line "**RESULT: INCOMPLETE** — missing: ', $code);
        $this->assertStringContainsString('line "COMPLETENESS missing=${#MISSING[@]} server_only=$SERVER_ONLY_MISSING"', $code);
        $this->assertMatchesRegularExpression('/^        completeness \|\| exit 7$/m', $code);

        foreach (['missing "P-1\'s hashes"', 'missing "a sample of every budget in run $run"', 'missing "P-2\'s pool and footprint"', 'missing "discovery of staging and the shared proxy" server-only', 'missing "staging\'s limits beside the target\'s" server-only', 'missing "P-3\'s timeouts of the shared proxy" server-only'] as $missing) {
            $this->assertStringContainsString($missing, $code);
        }

        // The sanitizer fails a report that still holds a pattern, and the runner prints the report's SHA-256.
        $this->assertStringContainsString('# Whatever is left of a pattern fails the report.', $this->file('tests/Performance/operator/perf01-runner.sh'));
        $this->assertStringContainsString('report SHA-256: $(sha256sum "$REPORT" | cut -d\' \' -f1)', $code);
        $this->assertMatchesRegularExpression('/^    status\)$/m', $code);
    }

    public function test_the_growth_job_runs_at_both_scales_rehearses_the_index_and_fails_on_unbounded(): void
    {
        $workflow = $this->file('.github/workflows/performance.yml');

        $this->assertStringContainsString("            matrix:\n                scale: [50000, 100000]\n", $workflow);
        $this->assertStringContainsString('php tests/Performance/perf.php growth-check --scale="$GROWTH_SCALE" | tee "$RUNNER_TEMP/growth.md"', $workflow);
        $this->assertStringNotContainsString('[ "$status" -le 1 ]', $workflow);
        $this->assertStringContainsString('php artisan release:migrate --environment=local --migrations="$MIGRATION" --backup-schedule-paused', $workflow);
        $this->assertStringContainsString("grep -qx 'JOB_PASSED'", $workflow);
        $this->assertStringContainsString('[ "$status" -eq 7 ]', $workflow);
        $this->assertStringContainsString("grep -qE '^COMPLETENESS missing=([0-9]+) server_only=\\1\$' perf01-output/report.md", $workflow);
    }

    public function test_the_workflow_pins_its_actions_and_publishes_no_image(): void
    {
        $workflow = $this->file('.github/workflows/performance.yml');

        preg_match_all('/uses: (\S+)/', $workflow, $uses);
        $this->assertNotEmpty($uses[1]);

        foreach ($uses[1] as $action) {
            $this->assertMatchesRegularExpression('/^[a-z-]+\/[a-z-]+@[0-9a-f]{40}$/', $action);
        }

        $this->assertMatchesRegularExpression('/^permissions:\n    contents: read$/m', $workflow);
        $this->assertStringNotContainsString('packages: write', $workflow);
        $this->assertStringNotContainsString('docker push', $workflow);
        $this->assertStringNotContainsString('docker login', $workflow);
        $this->assertStringNotContainsString('secrets.', $workflow);
        $this->assertStringContainsString('retention-days: 14', $workflow);
        $this->assertStringContainsString('PERF_REHEARSAL: "1"', $workflow);

        $bundle = $this->file('tests/Performance/operator/build-bundle.sh');
        $this->assertStringNotContainsString('docker push', $bundle);
        $this->assertStringNotContainsString('docker tag', $bundle);
    }

    private function file(string $path): string
    {
        return (string) file_get_contents(self::projectRoot().'/'.$path);
    }

    /**
     * The runner without its comment lines.
     */
    private function runnerCode(): string
    {
        return (string) preg_replace('/^\s*#.*$/m', '', $this->file('tests/Performance/operator/perf01-runner.sh'));
    }
}
