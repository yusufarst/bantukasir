<?php

namespace Tests\Performance;

use Illuminate\Support\Facades\DB;

/**
 * The record of a run of the PERF01 scenarios (TECHNICAL_RULES section 13.2, "Each run records the
 * versions, configuration, indexes, host, dataset, run count, measured p95 and a reconciliation before
 * and after"; TASK-043 scope item 2, AC-043-02): for each budget of section 13.1 the statistic it names
 * as measured, with its samples and failures, beside the proposed budget, which a dry run never judges.
 *
 * A run outside the intended server is a dry run, and its record says so: PERF01 stays NOT_RUN until
 * TASK-048 runs it there (AC-043-03; TEST_STRATEGY TS-01, TS-09). A run in the environment
 * `performance`, the temporary performance target of ENVIRONMENTS section 2 on the intended server
 * (D-159), is PERF01's measurement: its record sets each budget's observed statistic beside the
 * proposed budget as WITHIN, MISS or NO_SAMPLE, which the Owner accepts or sends to change control
 * (AC-048-01); it never says FINAL_PASS. The host is described by its kind, its processors and memory,
 * never by a name or an address (EXC-61, EXC-63).
 */
final class Recorder
{
    public const string LABEL = 'DRY RUN: not PERF01 evidence. PERF01 stays NOT_RUN until TASK-048 runs it on the intended server.';

    /** The environment of the performance target (ENVIRONMENTS section 2 and ENV-04; D-159). */
    public const string TARGET = 'performance';

    public const string TARGET_LABEL = 'PERF01 MEASUREMENT on the performance target (D-159): each budget is a proposal until the Owner accepts it; no verdict here is FINAL_PASS.';

    /** The label of CI's rehearsal of the operator runner (PERF_REHEARSAL=1), which judges but proves nothing. */
    public const string REHEARSAL_LABEL = 'REHEARSAL of the performance target on CI: not PERF01 evidence. PERF01 stays NOT_RUN until the operator runs it on the intended server.';

    /**
     * @param  array<mixed>  $plan  the plan of the run (perf.php plan)
     * @param  array<mixed>  $summary  the summary that the load tool exported
     * @return array<string, mixed>
     */
    public static function record(array $plan, array $summary, string $reconciliationAfter, ?int $reconciliationAfterMs = null): array
    {
        $metrics = is_array($summary['metrics'] ?? null) ? $summary['metrics'] : [];
        $target = app()->environment(self::TARGET);
        $results = [];

        foreach (Budgets::METRICS as $metric => $budget) {
            $values = self::values($metrics, $metric);
            $failures = self::values($metrics, 'fail_'.substr($metric, 3));
            $observed = $values[$budget['statistic']] ?? null;
            $samples = $values['count'] ?? 0;
            $failed = $failures['count'] ?? 0;
            $observedMs = is_int($observed) || is_float($observed) ? (int) round($observed) : null;
            $sampleCount = is_int($samples) || is_float($samples) ? (int) $samples : 0;

            $results[$metric] = [
                'operation' => $budget['operation'],
                'statistic' => $budget['statistic'],
                'budgetMs' => $budget['milliseconds'],
                'observedMs' => $observedMs,
                'samples' => $sampleCount,
                'failures' => is_int($failed) || is_float($failed) ? (int) $failed : 0,
                // A dry run never judges a budget (AC-043-03); the performance target's run does (D-159).
                'verdict' => $target ? self::verdict($observedMs, $budget['milliseconds'], $sampleCount) : null,
            ];
        }

        $rehearsal = $target && self::env('PERF_REHEARSAL') === '1';

        return [
            'label' => $target ? ($rehearsal ? self::REHEARSAL_LABEL : self::TARGET_LABEL) : self::LABEL,
            'perf01' => $target && ! $rehearsal ? 'MEASURED' : 'NOT_RUN',
            'run' => $plan['run'] ?? null,
            'runs' => $plan['runs'] ?? null,
            'startedAt' => $plan['startedAt'] ?? null,
            'finishedAt' => now('Asia/Jakarta')->toIso8601String(),
            'revision' => self::env('PERF_REVISION'),
            'head' => self::env('PERF_HEAD'),
            'versions' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'postgresql' => DB::scalar('select pg_catalog.current_setting(\'server_version\')'),
                'loadTool' => self::env('PERF_LOAD_TOOL'),
            ],
            'configuration' => [
                'environment' => app()->environment(),
                'fpmMaxChildren' => self::fpmMaxChildren(),
                // The CLI's own setting, which records the image's opcache configuration; PHP-FPM reads
                // the same ini files of the image (docker/app/php.ini).
                'opcacheCli' => ini_get('opcache.enable'),
                'databaseLimits' => config('database.limits'),
                'replay' => config('costing.replay'),
                'scenarioSeconds' => $plan['seconds'] ?? null,
            ],
            'indexes' => self::indexes(),
            'trigramIndexes' => self::trigramIndexes(),
            'host' => self::host(),
            'dataset' => $plan['dataset'] ?? null,
            'load' => Budgets::LOAD,
            'results' => $results,
            'reconciliation' => ['before' => $plan['reconciliationBefore'] ?? null, 'beforeMs' => $plan['reconciliationBeforeMs'] ?? null, 'after' => $reconciliationAfter, 'afterMs' => $reconciliationAfterMs],
        ];
    }

    /**
     * The record as the Markdown table that the run prints, for the CI log and the evidence.
     *
     * @param  array<string, mixed>  $record
     */
    public static function markdown(array $record): string
    {
        $reconciliation = is_array($record['reconciliation'] ?? null) ? $record['reconciliation'] : [];
        $results = is_array($record['results'] ?? null) ? $record['results'] : [];
        // The verdicts of the performance target's run and of its rehearsal; a dry run has none.
        $measured = array_filter($results, static fn (mixed $result): bool => is_array($result) && is_string($result['verdict'] ?? null)) !== [];
        $lines = [
            '**'.(is_string($record['label'] ?? null) ? $record['label'] : self::LABEL).'**',
            '',
            sprintf('Run %s of %s, revision %s (head %s), reconciliation of every product before %s (%s ms) and after %s (%s ms).', self::text($record['run'] ?? null), self::text($record['runs'] ?? null), self::text($record['revision'] ?? null), self::text($record['head'] ?? null), self::text($reconciliation['before'] ?? null), self::text($reconciliation['beforeMs'] ?? null), self::text($reconciliation['after'] ?? null), self::text($reconciliation['afterMs'] ?? null)),
            '',
            $measured ? '| Operation | Proposed budget | Statistic | Observed (ms) | Samples | Failures | Verdict |' : '| Operation | Proposed budget | Statistic | Observed (ms) | Samples | Failures |',
            $measured ? '| --- | --- | --- | --- | --- | --- | --- |' : '| --- | --- | --- | --- | --- | --- |',
        ];

        foreach ($results as $result) {
            if (! is_array($result)) {
                continue;
            }

            $row = sprintf('| %s | %s ms | %s | %s | %s | %s |', self::text($result['operation'] ?? null), self::text($result['budgetMs'] ?? null), self::text($result['statistic'] ?? null), self::text($result['observedMs'] ?? null), self::text($result['samples'] ?? null), self::text($result['failures'] ?? null));
            $lines[] = $measured ? $row.' '.self::text($result['verdict'] ?? null).' |' : $row;
        }

        if ($measured) {
            foreach (is_array($record['trigramIndexes'] ?? null) ? $record['trigramIndexes'] : [] as $index) {
                if (is_array($index)) {
                    $lines[] = '';
                    $lines[] = sprintf('Trigram index %s on %s: %s bytes.', self::text($index['index'] ?? null), self::text($index['table'] ?? null), self::text($index['bytes'] ?? null));
                }
            }
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * A budget's verdict on the performance target (D-159): WITHIN when the statistic its budget names
     * is at most the proposed budget, MISS when above it, NO_SAMPLE when the run measured nothing. A
     * MISS goes through change control (TASK-048 scope item 4); none of these is the Owner's acceptance.
     */
    public static function verdict(?int $observedMs, int $budgetMs, int $samples): string
    {
        if ($samples === 0 || $observedMs === null) {
            return 'NO_SAMPLE';
        }

        return $observedMs <= $budgetMs ? 'WITHIN' : 'MISS';
    }

    /**
     * Every trigram index of the schema public (pg_trgm; TASK-048 scope item 2, "measure the trigram
     * index"), with its table and its size on disk.
     *
     * @return list<array{index: string, table: string, bytes: int}>
     */
    public static function trigramIndexes(): array
    {
        $rows = DB::select("select i.indexname, i.tablename, pg_catalog.pg_relation_size(pg_catalog.format('%I.%I', i.schemaname, i.indexname)::regclass) as bytes from pg_catalog.pg_indexes i where i.schemaname = 'public' and i.indexdef like '%trgm_ops%' order by i.tablename, i.indexname");
        $indexes = [];

        foreach ($rows as $row) {
            $values = (array) $row;

            if (is_string($values['indexname'] ?? null) && is_string($values['tablename'] ?? null) && is_int($values['bytes'] ?? null)) {
                $indexes[] = ['index' => $values['indexname'], 'table' => $values['tablename'], 'bytes' => $values['bytes']];
            }
        }

        return $indexes;
    }

    /**
     * The metrics of the record without a successful sample, which a dry run of every scenario must not
     * leave (TASK-043 section 7, "The dry run of every scenario"). Every trend of perf01.js holds the
     * successful answers only, and its failure counter the others, so a trend's count is its successful
     * samples (review R-12).
     *
     * @param  array<string, mixed>  $record
     * @return list<string>
     */
    public static function unmeasured(array $record): array
    {
        $missing = [];

        foreach (is_array($record['results'] ?? null) ? $record['results'] : [] as $metric => $result) {
            $samples = is_array($result) && is_int($result['samples'] ?? null) ? $result['samples'] : 0;

            if ($samples === 0) {
                $missing[] = (string) $metric;
            }
        }

        return $missing;
    }

    /**
     * Every index of the schema public, counted, with one SHA-256 of their definitions in order.
     *
     * @return array{count: int, sha256: string}
     */
    private static function indexes(): array
    {
        $definitions = DB::table('pg_catalog.pg_indexes')->where('schemaname', 'public')->orderBy('tablename')->orderBy('indexname')->pluck('indexdef')->all();

        return ['count' => count($definitions), 'sha256' => hash('sha256', implode("\n", array_map(static fn (mixed $definition): string => is_string($definition) ? $definition : '', $definitions)))];
    }

    /**
     * @return array{kind: string|null, system: string, processors: int, memoryMiB: int|null}
     */
    private static function host(): array
    {
        $cpuinfo = is_readable('/proc/cpuinfo') ? (string) file_get_contents('/proc/cpuinfo') : '';
        $meminfo = is_readable('/proc/meminfo') ? (string) file_get_contents('/proc/meminfo') : '';

        return [
            'kind' => self::env('PERF_HOST'),
            'system' => php_uname('s').' '.php_uname('r').' '.php_uname('m'),
            'processors' => (int) preg_match_all('/^processor\s*:/m', $cpuinfo),
            'memoryMiB' => preg_match('/^MemTotal:\s+([0-9]+) kB$/m', $meminfo, $match) === 1 ? intdiv((int) $match[1], 1024) : null,
        ];
    }

    /**
     * The statistics of one metric of the summary, or none.
     *
     * @param  array<mixed>  $metrics
     * @return array<mixed>
     */
    private static function values(array $metrics, string $name): array
    {
        $metric = $metrics[$name] ?? null;
        $values = is_array($metric) ? ($metric['values'] ?? null) : null;

        return is_array($values) ? $values : [];
    }

    private static function fpmMaxChildren(): ?int
    {
        // The repository's file in the local environment; the image's copy of it in the performance image,
        // which holds no folder docker/ (docker/app/Dockerfile).
        $file = is_readable(base_path('docker/app/php-fpm.conf')) ? base_path('docker/app/php-fpm.conf') : '/usr/local/etc/php-fpm.d/zzz-bantukasir.conf';
        $conf = is_readable($file) ? (string) file_get_contents($file) : '';

        return preg_match('/^pm\.max_children\s*=\s*([0-9]+)$/m', $conf, $match) === 1 ? (int) $match[1] : null;
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '-';
    }
}
