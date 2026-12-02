<?php

namespace Tests\Feature\Performance;

use Tests\Harness\DatabaseTestCase;
use Tests\Performance\Dataset\Datasets;
use Tests\Performance\GrowthCheck;

/**
 * The growth check of PERF01's second item (TASK-048 B-4; D-159; TECHNICAL_RULES section 13.2), on the
 * growth dataset at a small scale of its shape, on the test database: every keyset list of the largest
 * tables read by the application's own query at its first, middle and deep page, each page's cost from
 * PostgreSQL's counts of its transaction, the sizes of the tables and the trigram indexes; and the verdict
 * that a page reading too many rows, or a deep page costing more than the first allows, is UNBOUNDED.
 */
final class GrowthCheckTest extends DatabaseTestCase
{
    public function test_every_list_of_the_largest_tables_is_read_at_its_depths_and_bounded(): void
    {
        Datasets::build(Datasets::GROWTH, Datasets::SEED, 100, '2026-10-20');

        $record = GrowthCheck::run();

        $this->assertSame(['sales', 'activity', 'movements', 'productMovements'], array_keys($record['lists']));

        foreach ($record['lists'] as $name => $list) {
            $this->assertGreaterThan(0, $list['rows'], $name);
            $this->assertSame(['first', 'middle', 'deep'], array_keys($list['pages']), $name);

            foreach ($list['pages'] as $depth => $page) {
                // Each page fetched blocks of the schema; the deep page of a small history may be empty,
                // read by an index alone, so only the first page surely read rows of its tables.
                $this->assertGreaterThan(0, $page['blocks'], $name.' '.$depth);
            }

            $this->assertGreaterThan(0, $list['pages']['first']['examined'], $name);

            $this->assertSame(0, $list['pages']['first']['offset']);
            $this->assertGreaterThan($list['pages']['middle']['offset'], $list['pages']['deep']['offset']);
            $this->assertSame('BOUNDED', $list['verdict'], $name);
        }

        $this->assertSame('BOUNDED', $record['verdict']);
        $this->assertSame(GrowthCheck::TABLES, array_keys($record['tables']));
        $this->assertSame(60, $record['tables']['sales']['rows']);
        $this->assertGreaterThan(0, $record['tables']['audit_events']['indexBytes']);
        $this->assertNotEmpty($record['trigramIndexes']);

        $table = GrowthCheck::markdown($record);
        $this->assertStringContainsString('**Growth check (PERF01 item 2): BOUNDED.**', $table);
        $this->assertStringContainsString('| sales | 60 | first | 0 |', $table);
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
