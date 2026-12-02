<?php

namespace Tests\Feature\Performance;

use App\Models\User;
use App\Queries\Inventory\StockHistory;
use App\Queries\Sales\SaleRecords;
use Illuminate\Support\Facades\DB;
use Tests\Harness\DatabaseTestCase;
use Tests\Performance\Dataset\Datasets;
use Tests\Performance\GrowthCheck;

/**
 * The growth check of PERF01's second item (TASK-048 B-4; D-159, D-161 R-3; TECHNICAL_RULES section 13.2), on
 * the growth dataset at a small scale of its shape, on the test database: every keyset list of the largest
 * tables — the Owner's Sales, a cashier's own Sales, the activity log, the stock history of every product and
 * of one product — read by the application's own query at its first, middle and deep page, each page's cost
 * from PostgreSQL's counts of one serial read in its transaction, with the table of its most rows read, the
 * sizes of the tables and the trigram indexes; the limits of a scaled result printed with it; two captures of
 * one page equal (TASK-048 F-5); and the verdict that a page reading too many rows, or a deep page costing
 * more than the first allows, is UNBOUNDED.
 */
final class GrowthCheckTest extends DatabaseTestCase
{
    public function test_every_list_of_the_largest_tables_is_read_at_its_depths_and_bounded(): void
    {
        Datasets::build(Datasets::GROWTH, Datasets::SEED, 100, '2026-10-20');

        $record = GrowthCheck::run();

        $this->assertSame(GrowthCheck::LISTS, array_keys($record['lists']));

        foreach ($record['lists'] as $name => $list) {
            $this->assertGreaterThan(0, $list['rows'], $name);
            $this->assertSame(['first', 'middle', 'deep'], array_keys($list['pages']), $name);

            foreach ($list['pages'] as $depth => $page) {
                // Each page fetched blocks of the schema; the deep page of a small history may be empty,
                // read by an index alone, so only the first page surely read rows of its tables.
                $this->assertGreaterThan(0, $page['blocks'], $name.' '.$depth);
            }

            // The first page read rows, and its record names the table of the most rows read.
            $this->assertGreaterThan(0, $list['pages']['first']['examined'], $name);
            $this->assertIsString($list['pages']['first']['table'], $name);

            $this->assertSame(0, $list['pages']['first']['offset']);
            $this->assertGreaterThan($list['pages']['middle']['offset'], $list['pages']['deep']['offset']);
            $this->assertSame('BOUNDED', $list['verdict'], $name);

            // The plans of its deepest page, the page's statement first, each with its actual rows.
            $this->assertNotSame([], $list['plans'], $name);

            foreach ($list['plans'] as $plan) {
                $this->assertMatchesRegularExpression('/^[A-Z][A-Za-z ]+.* rows=\d+.* blocks=\d+/', $plan, $name);
            }
        }

        // The cashier's list is her own Sales only, fewer than all.
        $this->assertLessThan($record['lists']['sales']['rows'], $record['lists']['cashierSales']['rows']);

        $this->assertSame('BOUNDED', $record['verdict']);
        $this->assertSame(GrowthCheck::TABLES, array_keys($record['tables']));
        $this->assertSame(60, $record['tables']['sales']['rows']);
        $this->assertGreaterThan(0, $record['tables']['audit_events']['indexBytes']);
        $this->assertNotEmpty($record['trigramIndexes']);

        $table = GrowthCheck::markdown($record, 100);
        $this->assertStringContainsString('**Growth check (PERF01 item 2) at scale 100 millionths of the ten-year volume: BOUNDED.**', $table);
        $this->assertMatchesRegularExpression('/^\| sales \| 60 \| first \| 0 \| \d+ \| \d+ \| \d+ \| [a-z_]+ \| BOUNDED \|$/m', $table);
        $this->assertStringContainsString('| cashierSales |', $table);
        $this->assertStringContainsString('never ten-year compliance and never FINAL_PASS', $table);
        $this->assertMatchesRegularExpression('/^- movements, statement 1: `[A-Z].* on stock_movements .*`$/m', $table);
        $this->assertStringContainsString('8. '.GrowthCheck::LIMITATIONS[7], $table);

        // Two captures of one page give the same counts (F-5): serial, so no parallel worker's reads are
        // missed; after VACUUM (ANALYZE), so that no background vacuum changes the plan between them.
        $this->migration()->unprepared('VACUUM (ANALYZE) sales, stock_movements, audit_events');
        $owner = User::query()->where('role_super_admin', true)->where('status', 'ACTIVE')->firstOrFail();
        $pages = [
            'sales' => static fn () => app(SaleRecords::class)->list($owner, ['from' => null, 'to' => null, 'number' => null, 'cashier' => null, 'register' => null, 'after' => null, 'before' => null, 'perPage' => SaleRecords::PER_PAGE]),
            'movements' => static fn () => app(StockHistory::class)(['products' => [], 'type' => null, 'from' => null, 'to' => null, 'after' => null, 'before' => null, 'perPage' => StockHistory::PER_PAGE]),
        ];

        foreach ($pages as $name => $read) {
            $first = GrowthCheck::cost($read);
            $this->assertSame($first, GrowthCheck::cost($read), $name);
            $this->assertNotNull($first['table'], $name);
        }

        // The capture's own transaction plans without parallel workers, and leaves the session's setting.
        $before = DB::scalar('show max_parallel_workers_per_gather');
        GrowthCheck::cost(function (): void {
            $this->assertSame('0', DB::scalar('show max_parallel_workers_per_gather'));
        });
        $this->assertSame($before, DB::scalar('show max_parallel_workers_per_gather'));
    }

    public function test_a_page_that_reads_too_many_rows_or_grows_with_its_depth_is_unbounded(): void
    {
        $bounded = ['first' => ['blocks' => 40, 'examined' => 26], 'middle' => ['blocks' => 52, 'examined' => 26], 'deep' => ['blocks' => 224, 'examined' => 26]];
        $this->assertSame('BOUNDED', GrowthCheck::verdict($bounded));

        $deep = $bounded;
        $deep['deep']['blocks'] = 4 * 40 + 64 + 1;
        $this->assertSame('UNBOUNDED', GrowthCheck::verdict($deep));

        $scan = $bounded;
        $scan['middle']['examined'] = GrowthCheck::EXAMINED_LIMIT + 1;
        $this->assertSame('UNBOUNDED', GrowthCheck::verdict($scan));

        $this->assertSame('UNBOUNDED', GrowthCheck::verdict(['deep' => ['blocks' => 1, 'examined' => 1]]));
    }
}
