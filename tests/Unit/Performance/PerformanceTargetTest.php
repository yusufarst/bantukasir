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
 * the bundle pins its actions and publishes no image.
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
}
