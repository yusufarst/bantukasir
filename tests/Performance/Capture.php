<?php

namespace Tests\Performance;

use Illuminate\Support\Facades\DB;

/**
 * What PostgreSQL has counted so far for the current transaction (pg_stat_xact_user_tables and
 * pg_stat_get_xact_blocks_fetched), for GrowthCheck: the blocks fetched from the tables and indexes of
 * the schema public, and the rows read from each table by its sequential and index scans. Two captures
 * around a read inside one transaction give that read's cost.
 */
final readonly class Capture
{
    /**
     * @param  array<string, int>  $rows
     */
    private function __construct(public int $blocks, public array $rows) {}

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
     * The cost between an earlier capture and this one: the blocks fetched, and the most rows read from
     * one table.
     *
     * @return array{blocks: int, examined: int}
     */
    public function since(self $earlier): array
    {
        $examined = 0;

        foreach ($this->rows as $table => $read) {
            $examined = max($examined, $read - ($earlier->rows[$table] ?? 0));
        }

        return ['blocks' => $this->blocks - $earlier->blocks, 'examined' => $examined];
    }
}
