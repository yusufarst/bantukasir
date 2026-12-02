<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * TASK-048 R-1 (D-161; the growth finding G-1): the index stock_movements (recorded_at, id), the order of
 * the stock history of every product (TECHNICAL_RULES TR-PAGE-01, TR-PAGE-02; SCHEMA section 11). Without
 * it each page of that history, and its neighbour check, sorts the whole table.
 *
 * It is built concurrently, in its own step outside a transaction (RELEASE_PROCESS REL-22), the first
 * migration of the repository to do so, and it is safe to run again: a valid index is left as it is; an
 * index that an earlier concurrent build left invalid, which holds no data, is removed concurrently and
 * built again. No row is written, moved or removed.
 *
 * Class: additive (RELEASE_PROCESS section 5, a new index built concurrently). Expected duration: under a
 * second on an empty table; on the populated base dataset of TECHNICAL_RULES section 13.2 (100,000
 * movements) and on the growth datasets measured by the rehearsals and recorded in TASK-048's evidence
 * and in the release record (REL-21). Lock impact: SHARE UPDATE EXCLUSIVE on stock_movements only, which
 * lets every read and every command's movement insert continue; the build waits for the transactions that
 * write the table, each wait bounded by the migration role's lock_timeout of 5 seconds (ENVIRONMENTS
 * ENV-31); past it the migration fails and leaves an invalid index, which the verification reports
 * (INDEX_NOT_VALID) and the next run of the job replaces (RB-22). Verification (REL-20): the migration
 * job's queries, among them no invalid index (App\Domain\Operations\Release\Verification); db:check-privileges
 * unchanged, an index having no grant; tests/Feature/Inventory/RecordedAtIndexMigrationTest.php.
 */
return new class extends Migration
{
    protected $connection = 'pgsql_migration';

    /** CREATE INDEX CONCURRENTLY cannot run inside a transaction block. */
    public $withinTransaction = false;

    public function up(): void
    {
        $database = DB::connection($this->connection);
        $valid = $database->scalar(<<<'SQL'
            select i.indisvalid
            from pg_catalog.pg_index i
            join pg_catalog.pg_class c on c.oid operator(pg_catalog.=) i.indexrelid
            join pg_catalog.pg_namespace n on n.oid operator(pg_catalog.=) c.relnamespace
            where n.nspname operator(pg_catalog.=) 'public'
              and c.relname operator(pg_catalog.=) 'stock_movements_recorded_at_id_index'
            SQL);

        if ($valid === true) {
            return;
        }

        // An earlier concurrent build that failed left the index invalid: no query uses it, and it holds
        // no data of its own.
        // Each statement alone, by the simple protocol: neither runs inside a transaction block.
        if ($valid === false) {
            $database->unprepared('DROP INDEX CONCURRENTLY public.stock_movements_recorded_at_id_index');
        }

        $database->unprepared('CREATE INDEX CONCURRENTLY stock_movements_recorded_at_id_index ON public.stock_movements (recorded_at, id)');
    }
};
