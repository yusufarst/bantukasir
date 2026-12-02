<?php

namespace Tests\Performance;

use Illuminate\Support\Facades\DB;

/**
 * What PostgreSQL has counted so far for the current transaction (pg_stat_xact_user_tables and
 * pg_stat_get_xact_blocks_fetched), for GrowthCheck: the blocks fetched from the tables and indexes of
 * the schema public, and the rows read from each table by its sequential and index scans. Two captures
 * around a read inside one transaction give that read's cost.
 *
 * These counters are the session's own: a parallel worker's reads are not in them (TASK-048 F-5). The
 * transaction of a capture therefore plans without parallel workers (serial()), so that its counts are
 * the whole plan's and two captures of one read are equal (TASK-048 R-3 (a), D-161).
 */
final readonly class Capture
{
    /**
     * @param  array<string, int>  $rows
     */
    private function __construct(public int $blocks, public array $rows) {}

    /**
     * No parallel worker for the rest of the current transaction (SET LOCAL), whose reads the session's
     * counters would miss; the timed reads outside it keep the server's settings.
     */
    public static function serial(): void
    {
        DB::statement('set local max_parallel_workers_per_gather = 0');
    }

    public static function now(): self
    {
        $blocks = DB::scalar("select coalesce(sum(pg_catalog.pg_stat_get_xact_blocks_fetched(c.oid)), 0)::bigint from pg_catalog.pg_class c join pg_catalog.pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind in ('r', 'i')");
        $rows = [];

        foreach (DB::select("select relname, (coalesce(seq_tup_read, 0) + coalesce(idx_tup_fetch, 0))::bigint as read from pg_catalog.pg_stat_xact_user_tables where schemaname = 'public'") as $row) {
            $values = (array) $row;

            if (is_string($values['relname'] ?? null) && is_int($values['read'] ?? null)) {
                $rows[$values['relname']] = $values['read'];
            }
        }

        return new self(is_int($blocks) ? $blocks : 0, $rows);
    }

    /**
     * The cost between an earlier capture and this one: the blocks fetched, the most rows read from one
     * table, and that table (the first by name when two read as many, as a page's joined tables may; null
     * when no row was read).
     *
     * @return array{blocks: int, examined: int, table: string|null}
     */
    public function since(self $earlier): array
    {
        $examined = 0;
        $table = null;
        $tables = array_keys($this->rows);
        sort($tables);

        foreach ($tables as $name) {
            $read = $this->rows[$name] - ($earlier->rows[$name] ?? 0);

            if ($read > $examined) {
                $examined = $read;
                $table = $name;
            }
        }

        return ['blocks' => $this->blocks - $earlier->blocks, 'examined' => $examined, 'table' => $table];
    }
}
