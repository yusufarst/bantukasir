<?php

namespace Tests\Performance;

use InvalidArgumentException;

/**
 * Step P-1 of TASK-048 (ADR-004 item 7; AC-048-02): the time of one Argon2id hash in this container, at
 * the parameters that config/hashing.php sets and at two stronger candidates — the same memory with two
 * more passes, and twice the memory with the same passes. Each set hashes a password made at run time,
 * never kept or printed. The parameters are never set below the configured ones: a change is a change
 * of config/hashing.php and of the decoy hash with its test, proposed with these measurements.
 */
final class Argon2Timing
{
    /**
     * @return array{hashes: int, sets: list<array{name: string, memoryKiB: int, time: int, threads: int, medianMs: int, p95Ms: int, maxMs: int}>}
     */
    public static function measure(int $hashes): array
    {
        if ($hashes < 1 || $hashes > 200) {
            throw new InvalidArgumentException('--hashes is 1 to 200.');
        }

        $memory = self::setting('memory');
        $time = self::setting('time');
        $threads = self::setting('threads');
        $sets = [
            ['name' => 'configured', 'memoryKiB' => $memory, 'time' => $time, 'threads' => $threads],
            ['name' => 'more passes', 'memoryKiB' => $memory, 'time' => $time + 2, 'threads' => $threads],
            ['name' => 'more memory', 'memoryKiB' => $memory * 2, 'time' => $time, 'threads' => $threads],
        ];
        $measured = [];

        foreach ($sets as $set) {
            $times = [];

            for ($i = 0; $i < $hashes; $i++) {
                $password = bin2hex(random_bytes(12));
                $started = microtime(true);
                password_hash($password, PASSWORD_ARGON2ID, ['memory_cost' => $set['memoryKiB'], 'time_cost' => $set['time'], 'threads' => $set['threads']]);
                $times[] = (int) round((microtime(true) - $started) * 1000);
            }

            sort($times);
            $measured[] = $set + [
                'medianMs' => $times[intdiv(count($times), 2)],
                'p95Ms' => $times[max(0, (int) ceil(count($times) * 0.95) - 1)],
                'maxMs' => $times[count($times) - 1],
            ];
        }

        return ['hashes' => $hashes, 'sets' => $measured];
    }

    /**
     * @param  array{hashes: int, sets: list<array{name: string, memoryKiB: int, time: int, threads: int, medianMs: int, p95Ms: int, maxMs: int}>}  $result
     */
    public static function markdown(array $result): string
    {
        $lines = [
            sprintf('**P-1, Argon2id (ADR-004 item 7): %d hashes per set in the application container.**', $result['hashes']),
            '',
            '| Set | Memory (KiB) | Passes | Threads | Median ms | p95 ms | Longest ms |',
            '| --- | --- | --- | --- | --- | --- | --- |',
        ];

        foreach ($result['sets'] as $set) {
            $lines[] = sprintf('| %s | %d | %d | %d | %d | %d | %d |', $set['name'], $set['memoryKiB'], $set['time'], $set['threads'], $set['medianMs'], $set['p95Ms'], $set['maxMs']);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * P-2's check of the parameters against the application container's limit (TASK-048 R-4, D-161 Q-3):
     * Argon2id holds its memory cost for each hash, so with the pool full, every worker at the largest size
     * measured during the runs and hashing at once, the pool needs children × (worker + the set's memory
     * cost). A set whose need exceeds the limit is no candidate for AC-048-02; the configured set must fit.
     * The security parameters are never lowered here: a set that does not fit is reported, never replaced.
     *
     * @param  array<mixed>  $result  the content of argon2.json
     * @return array{markdown: string, configuredFits: bool}
     */
    public static function fit(array $result, int $children, int $workerMib, int $limitMib): array
    {
        if ($children < 1 || $workerMib < 1 || $limitMib < 1) {
            throw new InvalidArgumentException('--children, --worker and --limit are whole numbers of at least 1.');
        }

        $lines = [
            sprintf('**P-2, the parameters within the limit:** %d workers × (the largest worker of %d MiB + the set\'s memory cost), within the application\'s limit of %d MiB.', $children, $workerMib, $limitMib),
            '',
            '| Set | Memory cost (MiB) | The pool full, hashing at once | Within the limit |',
            '| --- | --- | --- | --- |',
        ];
        $configuredFits = false;

        foreach (is_array($result['sets'] ?? null) ? $result['sets'] : [] as $set) {
            $name = is_array($set) && is_string($set['name'] ?? null) ? $set['name'] : null;
            $memory = is_array($set) && is_int($set['memoryKiB'] ?? null) ? $set['memoryKiB'] : null;

            if ($name === null || $memory === null) {
                throw new InvalidArgumentException('argon2.json holds a set without its name or memory cost.');
            }

            $need = $children * ($workerMib + (int) ceil($memory / 1024));
            $fits = $need <= $limitMib;
            $configuredFits = $name === 'configured' ? $fits : $configuredFits;
            $lines[] = sprintf('| %s | %d | %d MiB | %s |', $name, (int) ceil($memory / 1024), $need, $fits ? 'yes: a candidate' : 'no: not a candidate at this limit');
        }

        return ['markdown' => implode("\n", $lines)."\n", 'configuredFits' => $configuredFits];
    }

    private static function setting(string $name): int
    {
        $value = config('hashing.argon.'.$name);

        return is_int($value) && $value > 0 ? $value : throw new InvalidArgumentException(sprintf('config/hashing.php sets no argon.%s.', $name));
    }
}
