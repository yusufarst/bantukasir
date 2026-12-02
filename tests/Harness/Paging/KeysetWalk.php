<?php

namespace Tests\Harness\Paging;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The walk of a keyset list (TECHNICAL_RULES TR-PAGE-01 to TR-PAGE-03) for the regression tests of TASK-048
 * R-2 (D-161): one row a page, forward from the first page to the last and backward from the last to the
 * first, each page holding exactly its row and each cursor present exactly when a row that the scope and
 * the filters keep lies beyond that end; and every neighbour check of the walk an ordered read of one row
 * of the list's table, never an `exists`, whose plan reads the rows on the other side of the position (the
 * growth findings G-1 and G-2).
 */
trait KeysetWalk
{
    /**
     * The identifiers of a query's rows, in its order.
     *
     * @param  iterable<mixed>  $values
     * @return list<int>
     */
    protected static function keysetIdentifiers(iterable $values): array
    {
        $ids = [];

        foreach ($values as $value) {
            if (is_int($value)) {
                $ids[] = $value;
            }
        }

        return $ids;
    }

    /**
     * @param  Closure(string|null, string|null): array{rows: list<array<string, mixed>>, nextCursor: string|null, previousCursor: string|null}  $read  one page of one row, given `after` and `before`
     * @param  list<int>  $expected  the identifiers of the list's rows, newest first
     */
    protected function assertKeysetWalk(Closure $read, array $expected, string $table, string $label): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $queries = [];

        try {
            $this->walk($read, $expected, $label);
            $queries = array_values(array_map(static fn (array $entry): string => is_string($entry['query'] ?? null) ? $entry['query'] : '', DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        foreach ($queries as $query) {
            $this->assertStringNotContainsString('exists(', strtolower($query), $label);
        }

        $probes = array_filter($queries, static fn (string $query): bool => preg_match('/^select "[a-z]+"\."id" from "'.$table.'" as "[a-z]+".* order by .* limit 1$/s', $query) === 1);

        if (count($expected) > 1) {
            // A walk of two rows or more asks at least once whether a row lies beyond a page.
            $this->assertNotSame([], $probes, $label.': no ordered neighbour check of one row');
        }
    }

    /**
     * @param  Closure(string|null, string|null): array{rows: list<array<string, mixed>>, nextCursor: string|null, previousCursor: string|null}  $read
     * @param  list<int>  $expected
     */
    private function walk(Closure $read, array $expected, string $label): void
    {
        $count = count($expected);
        $page = $read(null, null);

        if ($count === 0) {
            $this->assertSame([[], null, null], [$this->keysetIds($page), $page['nextCursor'], $page['previousCursor']], $label);

            return;
        }

        for ($index = 0; $index < $count; $index++) {
            $this->assertSame([$expected[$index]], $this->keysetIds($page), sprintf('%s: forward page %d', $label, $index));
            $this->assertSame($index < $count - 1, $page['nextCursor'] !== null, sprintf('%s: forward page %d, nextCursor', $label, $index));
            $this->assertSame($index > 0, $page['previousCursor'] !== null, sprintf('%s: forward page %d, previousCursor', $label, $index));

            if ($index < $count - 1) {
                $page = $read($page['nextCursor'], null);
            }
        }

        for ($index = $count - 2; $index >= 0; $index--) {
            $previous = $page['previousCursor'];
            $this->assertIsString($previous, $label);
            $page = $read(null, $previous);
            $this->assertSame([$expected[$index]], $this->keysetIds($page), sprintf('%s: backward page %d', $label, $index));
            $this->assertNotNull($page['nextCursor'], sprintf('%s: backward page %d, nextCursor', $label, $index));
            $this->assertSame($index > 0, $page['previousCursor'] !== null, sprintf('%s: backward page %d, previousCursor', $label, $index));
        }
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, nextCursor: string|null, previousCursor: string|null}  $page
     * @return list<int|null>
     */
    private function keysetIds(array $page): array
    {
        return array_map(static fn (array $row): ?int => is_int($row['id'] ?? null) ? $row['id'] : null, $page['rows']);
    }
}
