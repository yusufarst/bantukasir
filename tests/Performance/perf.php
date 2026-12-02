<?php

/*
 * The performance harness of TASK-043 (TECHNICAL_RULES section 13; ACCEPTANCE_SUITES PERF01; TEST_STRATEGY
 * section 2, L7), in the application container of the local environment or of the temporary performance
 * target (ENVIRONMENTS section 2; D-159), on its database, whose marker and configured environment name
 * must both be local, test or performance (ENVIRONMENTS ENV-04); it refuses any other environment before
 * it reads anything. It lives in the test harness, which the release build does not contain, and it
 * writes its files only to storage/app/perf, which Git ignores.
 *
 *   php tests/Performance/perf.php dataset --dataset=base|growth [--seed=43] [--scale=1000000] [--until=YYYY-MM-DD]
 *       Builds the dataset, at its scale in millionths (DatasetSize), through the Actions on an
 *       installation without products (Datasets), then
 *       prints its summary, with the reconciliation after it, and keeps it in storage/app/perf/dataset.json.
 *   php tests/Performance/perf.php plan --run=N --runs=M --seconds=S
 *       Writes the plan of run N for the load tool (Plan), after a reconciliation, which it prints.
 *   php tests/Performance/perf.php record --run=N
 *       Reads the summary that the load tool exported for run N, runs the reconciliation again, writes
 *       the record (Recorder) and prints it as a table. A dry run: PERF01 stays NOT_RUN; on the
 *       performance target the record is PERF01's measurement, each budget WITHIN, MISS or NO_SAMPLE.
 *   php tests/Performance/perf.php growth-check [--scale=N]
 *       On a growth dataset, the paging and indexes of the largest tables (GrowthCheck, PERF01 item 2),
 *       kept in storage/app/perf/growth.json and printed with the dataset's scale and the limits of a
 *       scaled result; exit 1 when a list is UNBOUNDED.
 *   php tests/Performance/perf.php argon2 [--hashes=20]
 *       ADR-004 item 7: the time of one Argon2id hash at the configured parameters of config/hashing.php
 *       and at two stronger candidates, in this container, kept in storage/app/perf/argon2.json.
 *   php tests/Performance/perf.php argon2-fit --children=N --worker=MiB --limit=MiB
 *       P-2's check of each set of argon2.json: the pool full, each worker holding its largest measured
 *       size plus the set's memory cost, within the application container's limit (Argon2Timing::fit).
 *   php tests/Performance/perf.php timeouts < sections
 *       P-3: the effective timeouts of the path from what the runner read on the server (TimeoutResolver),
 *       printed as a table with the relations of TECHNICAL_RULES section 9; exit 0 when every setting is
 *       resolved or documented and every relation holds, 1 otherwise.
 *
 * The last day of a dataset defaults to yesterday in Asia/Jakarta, so that its history ends before the
 * real clock that the server reads.
 */

use App\Actions\Operations\RunReconciliation;
use App\Domain\Operations\Reconciliation\ReconciliationRuns;
use Illuminate\Contracts\Console\Kernel;
use Tests\Performance\Argon2Timing;
use Tests\Performance\Dataset\Datasets;
use Tests\Performance\Dataset\DatasetSize;
use Tests\Performance\GrowthCheck;
use Tests\Performance\Plan;
use Tests\Performance\Recorder;
use Tests\Performance\TimeoutResolver;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$argv = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];
$command = is_string($argv[1] ?? null) ? $argv[1] : '';
$options = [];

foreach (array_slice($argv, 2) as $argument) {
    if (is_string($argument) && preg_match('/^--([a-z]+)=(.*)$/D', $argument, $match) === 1) {
        $options[$match[1]] = $match[2];
    }
}

$option = static fn (string $name, string $default): string => $options[$name] ?? $default;
$number = static function (string $name, int $default) use ($option): int {
    $value = $option($name, (string) $default);

    return preg_match('/^[0-9]{1,9}$/D', $value) === 1 ? (int) $value : throw new InvalidArgumentException(sprintf('--%s is a whole number.', $name));
};
$folder = storage_path('app/perf');
$write = static function (string $file, mixed $data) use ($folder): void {
    if (! is_dir($folder) && ! mkdir($folder, 0700, true) && ! is_dir($folder)) {
        throw new RuntimeException('The folder of the harness cannot be made.');
    }

    file_put_contents($folder.'/'.$file, json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
};
/** @return array<mixed> */
$read = static function (string $file) use ($folder): array {
    $data = json_decode((string) file_get_contents($folder.'/'.$file), true, 64, JSON_THROW_ON_ERROR);

    return is_array($data) ? $data : throw new RuntimeException(sprintf('%s holds no object.', $file));
};

try {
    if (! $app->environment(['local', 'testing', Recorder::TARGET])) {
        throw new RuntimeException('The performance harness runs only in the local, testing and performance environments.');
    }

    switch ($command) {
        case 'dataset':
            $until = $option('until', now('Asia/Jakarta')->subDay()->toDateString());
            $summary = Datasets::build($option('dataset', Datasets::BASE), $number('seed', Datasets::SEED), $number('scale', DatasetSize::FULL), $until);
            $write('dataset.json', $summary);
            echo json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
            exit($summary['reconciliation'] === ReconciliationRuns::CLEAN ? 0 : 1);

        case 'plan':
            $run = $number('run', 1);
            $plan = Plan::make($run, $number('runs', 1), $number('seconds', 120), $read('dataset.json'));
            $write('plan.json', $plan);
            echo sprintf("PLAN run=%d reconciliation_before=%s till_products=%d tokens=%d refunds=%d\n", $run, is_string($plan['reconciliationBefore']) ? $plan['reconciliationBefore'] : '-', is_array($plan['till']) ? count($plan['till']) : 0, is_array($plan['tokens']) ? count($plan['tokens']) : 0, is_array($plan['refunds']) ? count($plan['refunds']) : 0);
            exit($plan['reconciliationBefore'] === ReconciliationRuns::CLEAN ? 0 : 1);

        case 'record':
            $run = $number('run', 1);
            $started = microtime(true);
            $after = app(RunReconciliation::class)(null, ReconciliationRuns::SCHEDULE)->outcome;
            $record = Recorder::record($read('plan.json'), $read(sprintf('summary-%d.json', $run)), $after, (int) round((microtime(true) - $started) * 1000));
            $write(sprintf('record-%d.json', $run), $record);
            echo Recorder::markdown($record);
            $missing = Recorder::unmeasured($record);

            if ($missing !== []) {
                echo 'PERF_DRY_RUN_INCOMPLETE no sample of '.implode(', ', $missing)."\n";
            }

            // 1: the reconciliation after the run is not clean; 3: a metric has no sample (the runner's
            // completeness gate reads it as a missing measurement, D-161 Q-5).
            exit($after !== ReconciliationRuns::CLEAN ? 1 : ($missing !== [] ? 3 : 0));

        case 'growth-check':
            $growth = GrowthCheck::run();
            $write('growth.json', $growth);
            echo GrowthCheck::markdown($growth, isset($options['scale']) ? $number('scale', 0) : null);

            exit($growth['verdict'] === 'BOUNDED' ? 0 : 1);

        case 'argon2':
            $argon = Argon2Timing::measure($number('hashes', 20));
            $write('argon2.json', $argon);
            echo Argon2Timing::markdown($argon);

            exit(0);

        case 'argon2-fit':
            $fit = Argon2Timing::fit($read('argon2.json'), $number('children', 0), $number('worker', 0), $number('limit', 0));
            echo $fit['markdown'];

            exit($fit['configuredFits'] ? 0 : 1);

        case 'timeouts':
            $timeouts = TimeoutResolver::resolve((string) stream_get_contents(STDIN));
            $write('timeouts.json', $timeouts);
            echo TimeoutResolver::markdown($timeouts);

            exit($timeouts['missing'] === 0 && $timeouts['failed'] === 0 ? 0 : 1);

        default:
            throw new InvalidArgumentException('Usage: perf.php dataset|plan|record|growth-check|argon2|argon2-fit|timeouts [options]');
    }
} catch (Throwable $failure) {
    fwrite(STDERR, sprintf("PERF_FAILED %s %s\n", $failure::class, $failure->getMessage()));
    exit(2);
}
