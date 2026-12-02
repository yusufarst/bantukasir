<?php

namespace Tests\Performance;

use App\Models\User;
use App\Queries\Audit\ActivityLog;
use App\Queries\Inventory\Keyset;
use App\Queries\Inventory\StockHistory;
use App\Queries\Sales\SaleRecords;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Harness\Fixtures\TokoContoh;

/**
 * The second item of PERF01 (ACCEPTANCE_SUITES PERF01; TECHNICAL_RULES section 13.2, the ten-year growth
 * dataset "proves that indexes and keyset paging stay bounded"; TASK-043 review R-08, TASK-048 B-4;
 * D-159): on a growth dataset, each keyset list of the largest tables is read by the application's own
 * query as the Owner reads it — its first page, a page at the middle of its history and one near its
 * oldest row. Each page is timed, and read once more inside a transaction that is rolled back, whose
 * statistics of PostgreSQL give the blocks it fetched from the tables and indexes of the schema and the
 * most rows it read from one table, by sequential and by index scans (pg_stat_xact_user_tables).
 *
 * A list is BOUNDED when no page read more than EXAMINED_LIMIT rows of one table, and each deeper page
 * fetched at most DEPTH_FACTOR times the first page's blocks plus DEPTH_SLACK: the work of a page does
 * not grow with the depth of the history or the size of the table. The record also gives the rows, the
 * table size and the index size of each large table, and the trigram indexes. It reads only; it runs
 * where the harness runs (TokoContoh::ENVIRONMENTS) and never judges PERF01 as a whole.
 */
final class GrowthCheck
{
    /** The rows of one table that a page may read: a page shows 25. */
    public const int EXAMINED_LIMIT = 10000;

    public const int DEPTH_FACTOR = 4;

    public const int DEPTH_SLACK = 64;

    /** The tables that the growth dataset makes large (TECHNICAL_RULES section 13.2). */
    public const array TABLES = ['sales', 'sale_lines', 'payments', 'stock_movements', 'audit_events'];

    /** The depths of a list's pages, as the share of its rows that lie before the page. */
    public const array DEPTHS = ['first' => 0, 'middle' => 50, 'deep' => 95];

    /** The timed reads of each page, of which the record keeps the median. */
    private const int REPEATS = 3;

    /**
     * @return array{verdict: string, lists: array<string, array{rows: int, pages: array<string, array{offset: int, medianMs: int, blocks: int, examined: int}>, verdict: string}>, tables: array<string, array{rows: int, tableBytes: int, indexBytes: int}>, trigramIndexes: list<array{index: string, table: string, bytes: int}>}
     */
    public static function run(): array
    {
        TokoContoh::build(DB::connection());

        $owner = User::query()->where('role_super_admin', true)->where('status', 'ACTIVE')->firstOrFail();
        $product = DB::table('stock_movements')->select('product_id')->groupBy('product_id')->orderByRaw('count(*) desc')->orderBy('product_id')->value('product_id');

        if (! is_int($product)) {
            throw new LogicException('The growth check needs a dataset with stock movements.');
        }

        $lists = [
            'sales' => [
                DB::table('sales')->count(),
                static fn (int $offset) => self::position('sales', $offset),
                static fn (?string $cursor): array => app(SaleRecords::class)->list($owner, ['from' => null, 'to' => null, 'number' => null, 'cashier' => null, 'register' => null, 'after' => $cursor, 'before' => null, 'perPage' => SaleRecords::PER_PAGE]),
            ],
            'activity' => [
                DB::table('audit_events')->count(),
                static fn (int $offset) => self::position('audit_events', $offset),
                static fn (?string $cursor): array => app(ActivityLog::class)->list(['from' => null, 'to' => null, 'user' => null, 'action' => null, 'product' => null, 'session' => null, 'reference' => null, 'after' => $cursor, 'before' => null, 'perPage' => ActivityLog::PER_PAGE], true),
            ],
            'movements' => [
                DB::table('stock_movements')->count(),
                static fn (int $offset) => self::position('stock_movements', $offset),
                static fn (?string $cursor): array => app(StockHistory::class)(['products' => [], 'type' => null, 'from' => null, 'to' => null, 'after' => $cursor, 'before' => null, 'perPage' => StockHistory::PER_PAGE]),
            ],
            'productMovements' => [
                DB::table('stock_movements')->where('product_id', $product)->count(),
                static fn (int $offset) => self::sequenceAt($product, $offset),
                static fn (?string $cursor): array => app(StockHistory::class)(['products' => [$product], 'type' => null, 'from' => null, 'to' => null, 'after' => $cursor, 'before' => null, 'perPage' => StockHistory::PER_PAGE]),
            ],
        ];

        $results = [];
        $bounded = true;

        foreach ($lists as $name => [$rows, $position, $read]) {
            $result = self::measure($rows, $position, $read);
            $results[$name] = $result;
            $bounded = $bounded && $result['verdict'] === 'BOUNDED';
        }

        return ['verdict' => $bounded ? 'BOUNDED' : 'UNBOUNDED', 'lists' => $results, 'tables' => self::tables(), 'trigramIndexes' => Recorder::trigramIndexes()];
    }

    /**
     * A list's verdict from its pages: none read more than the limit of one table, and no deeper page
     * fetched more blocks than the first page's allow.
     *
     * @param  array<string, array{blocks: int, examined: int}>  $pages
     */
    public static function verdict(array $pages): string
    {
        $first = $pages['first']['blocks'] ?? null;

        if ($first === null) {
            return 'UNBOUNDED';
        }

        foreach ($pages as $page) {
            if ($page['examined'] > self::EXAMINED_LIMIT || $page['blocks'] > self::DEPTH_FACTOR * $first + self::DEPTH_SLACK) {
                return 'UNBOUNDED';
            }
        }

        return 'BOUNDED';
    }

    /**
     * The record as the Markdown that the check prints, for the CI log and the evidence.
     *
     * @param  array{verdict: string, lists: array<string, array{rows: int, pages: array<string, array{offset: int, medianMs: int, blocks: int, examined: int}>, verdict: string}>, tables: array<string, array{rows: int, tableBytes: int, indexBytes: int}>, trigramIndexes: list<array{index: string, table: string, bytes: int}>}  $record
     */
    public static function markdown(array $record): string
    {
        $lines = [
            sprintf('**Growth check (PERF01 item 2): %s.** A list is BOUNDED when no page read more than %d rows of one table and no deeper page fetched more than %d times the first page\'s blocks plus %d.', $record['verdict'], self::EXAMINED_LIMIT, self::DEPTH_FACTOR, self::DEPTH_SLACK),
            '',
            '| List | Rows | Page | Rows before it | Median ms | Blocks fetched | Most rows read of one table | Verdict |',
            '| --- | --- | --- | --- | --- | --- | --- | --- |',
        ];

        foreach ($record['lists'] as $name => $list) {
            foreach ($list['pages'] as $depth => $page) {
                $lines[] = sprintf('| %s | %d | %s | %d | %d | %d | %d | %s |', $name, $list['rows'], $depth, $page['offset'], $page['medianMs'], $page['blocks'], $page['examined'], $list['verdict']);
            }
        }

        $lines[] = '';
        $lines[] = '| Table | Rows | Table bytes | Index bytes |';
        $lines[] = '| --- | --- | --- | --- |';

        foreach ($record['tables'] as $table => $size) {
            $lines[] = sprintf('| %s | %d | %d | %d |', $table, $size['rows'], $size['tableBytes'], $size['indexBytes']);
        }

        foreach ($record['trigramIndexes'] as $index) {
            $lines[] = '';
            $lines[] = sprintf('Trigram index %s on %s: %d bytes.', $index['index'], $index['table'], $index['bytes']);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  callable(int): (list<int|string>|null)  $position
     * @param  callable(string|null): array<mixed>  $read
     * @return array{rows: int, pages: array<string, array{offset: int, medianMs: int, blocks: int, examined: int}>, verdict: string}
     */
    private static function measure(int $rows, callable $position, callable $read): array
    {
        $pages = [];

        foreach (self::DEPTHS as $depth => $share) {
            $offset = intdiv($rows * $share, 100);
            $cursor = null;

            if ($offset > 0) {
                $at = $position($offset);

                if ($at === null) {
                    continue;
                }

                $cursor = Keyset::encode($at);
            }

            $times = [];

            for ($i = 0; $i < self::REPEATS; $i++) {
                $started = microtime(true);
                $read($cursor);
                $times[] = (int) round((microtime(true) - $started) * 1000);
            }

            sort($times);
            $cost = self::costOf(static fn () => $read($cursor));
            $pages[$depth] = ['offset' => $offset, 'medianMs' => $times[intdiv(count($times), 2)], 'blocks' => $cost['blocks'], 'examined' => $cost['examined']];
        }

        return ['rows' => $rows, 'pages' => $pages, 'verdict' => self::verdict($pages)];
    }

    /**
     * One read of a page inside a transaction that is rolled back, with what PostgreSQL counted for that
     * transaction: the blocks fetched from the tables and indexes of the schema public, and the most rows
     * read from one table by its sequential and index scans.
     *
     * @param  callable(): mixed  $read
     * @return array{blocks: int, examined: int}
     */
    private static function costOf(callable $read): array
    {
        DB::beginTransaction();

        try {
            $before = Capture::now();
            $read();

            return Capture::now()->since($before);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * The position of the row at this offset of a table read newest first by its time and key, as the
     * list's cursor names it.
     *
     * @return list<int|string>|null
     */
    private static function position(string $table, int $offset): ?array
    {
        $query = match ($table) {
            'sales' => DB::table('sales')->selectRaw("to_char(committed_at at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') as at, id")->orderByDesc('committed_at'),
            'audit_events' => DB::table('audit_events')->selectRaw("to_char(occurred_at at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') as at, id")->orderByDesc('occurred_at'),
            'stock_movements' => DB::table('stock_movements')->selectRaw("to_char(recorded_at at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') as at, id")->orderByDesc('recorded_at'),
            default => throw new LogicException('No keyset list of this table.'),
        };
        $row = $query->orderByDesc('id')->offset($offset)->first();
        $values = $row === null ? [] : (array) $row;

        return is_string($values['at'] ?? null) && is_int($values['id'] ?? null) ? [$values['at'], $values['id']] : null;
    }

    /**
     * The position of the movement at this offset of a product's history, newest first, as the list by
     * product names it: its sequence.
     *
     * @return list<int>|null
     */
    private static function sequenceAt(int $product, int $offset): ?array
    {
        $sequence = DB::table('stock_movements')->where('product_id', $product)->orderByDesc('product_sequence')->offset($offset)->value('product_sequence');

        return is_int($sequence) ? [$sequence] : null;
    }

    /**
     * @return array<string, array{rows: int, tableBytes: int, indexBytes: int}>
     */
    private static function tables(): array
    {
        $tables = [];

        foreach (self::TABLES as $table) {
            $size = (array) (DB::selectOne('select pg_catalog.pg_table_size(?::regclass) as t, pg_catalog.pg_indexes_size(?::regclass) as i', [$table, $table]) ?? []);
            $tables[$table] = [
                'rows' => DB::table($table)->count(),
                'tableBytes' => is_int($size['t'] ?? null) ? $size['t'] : 0,
                'indexBytes' => is_int($size['i'] ?? null) ? $size['i'] : 0,
            ];
        }

        return $tables;
    }
}
