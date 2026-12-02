<?php

namespace Tests\Performance;

use App\Domain\Access\Capabilities;
use App\Domain\Access\Capability;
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
 * D-159, D-161): on a growth dataset, each keyset list of the largest tables is read by the application's
 * own query — the Sales as the Owner reads them and as a cashier reads her own (CAP-21), the activity log,
 * the stock history of every product and that of the product with the most movements — at its first page,
 * a page at the middle of its history and one near its oldest row. Each page is timed, and read once more
 * inside a transaction that is rolled back and planned without parallel workers (Capture::serial), whose
 * statistics of PostgreSQL give the blocks it fetched from the tables and indexes of the schema and the
 * most rows it read from one table, named, by sequential and by index scans (pg_stat_xact_user_tables).
 *
 * A list is BOUNDED when no page read more than EXAMINED_LIMIT rows of one table, and each deeper page
 * fetched at most DEPTH_FACTOR times the first page's blocks plus DEPTH_SLACK: the work of a page does
 * not grow with the depth of the history or the size of the table. The record also gives the rows, the
 * table size and the index size of each large table, and the trigram indexes, and its Markdown states the
 * limits of a scaled dataset (LIMITATIONS; D-161 Q-4): a BOUNDED result is a measurement at its scale,
 * never ten-year compliance and never FINAL_PASS. It reads only; it runs where the harness runs
 * (TokoContoh::ENVIRONMENTS) and never judges PERF01 as a whole.
 *
 * @phpstan-type Page array{offset: int, medianMs: int, blocks: int, examined: int, table: string|null}
 * @phpstan-type ListRecord array{rows: int, pages: array<string, Page>, verdict: string, plans: list<string>}
 * @phpstan-type GrowthRecord array{verdict: string, lists: array<string, ListRecord>, tables: array<string, array{rows: int, tableBytes: int, indexBytes: int}>, trigramIndexes: list<array{index: string, table: string, bytes: int}>}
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

    /** The lists that the check reads, in its order. */
    public const array LISTS = ['sales', 'cashierSales', 'activity', 'movements', 'productMovements'];

    /** What a BOUNDED result at a scale does not prove, printed with every record (D-161 Q-4). */
    public const array LIMITATIONS = [
        'The full ten-year volume (600,000 Sales, 1,500,000 lines and movements, 3,000,000 audit events) is not built; it stays an extrapolation.',
        'A B-tree gains a level as its table grows, about one more block per descent: bounded, not constant.',
        'The planner may choose another plan at the full size; an ordered read of one row on a matching index is the plan whose alternative grows with the table, which is an argument, not a measurement.',
        'CI\'s dataset fits in memory; blocks fetched count reads from the cache and the disk alike, so the work compares and the time does not.',
        'The data are synthetic (seed 43, spread evenly over the period); a shop\'s seasons and catalogue (gate G2 OPEN) differ.',
        'The filtered views (dates, type, number, register, several products) are not measured; only the unfiltered lists, a cashier\'s own Sales and one product\'s history are.',
        'Six other keyset lists use the same kind of neighbour check (sessions, receiving documents, manual issues, the cost worklist, unresolved requests, the security log) and the onboarding checklist a similar one; the growth dataset does not make them large, and they are not measured.',
        'GitHub\'s runner is not the intended server.',
    ];

    /** The timed reads of each page, of which the record keeps the median. */
    private const int REPEATS = 3;

    /**
     * @return GrowthRecord
     */
    public static function run(): array
    {
        TokoContoh::build(DB::connection());

        $owner = User::query()->where('role_super_admin', true)->where('status', 'ACTIVE')->firstOrFail();
        $cashier = self::cashier();
        $product = DB::table('stock_movements')->select('product_id')->groupBy('product_id')->orderByRaw('count(*) desc')->orderBy('product_id')->value('product_id');

        if (! is_int($product)) {
            throw new LogicException('The growth check needs a dataset with stock movements.');
        }

        $lists = [
            'sales' => [
                DB::table('sales')->count(),
                static fn (int $offset) => self::position('sales', $offset),
                static fn (?string $cursor): array => self::sales($owner, $cursor),
            ],
            'cashierSales' => [
                DB::table('sales')->where('actor_user_id', $cashier->id)->count(),
                static fn (int $offset) => self::position('sales', $offset, $cashier->id),
                static fn (?string $cursor): array => self::sales($cashier, $cursor),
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
     * One read of a page inside a transaction that is rolled back and plans without parallel workers, with
     * what PostgreSQL counted for that transaction: the blocks fetched from the tables and indexes of the
     * schema public, and the most rows read from one table by its sequential and index scans, with that
     * table.
     *
     * @param  callable(): mixed  $read
     * @return array{blocks: int, examined: int, table: string|null}
     */
    public static function cost(callable $read): array
    {
        DB::beginTransaction();

        try {
            Capture::serial();
            $before = Capture::now();
            $read();

            return Capture::now()->since($before);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * The record as the Markdown that the check prints, for the CI log and the evidence.
     *
     * @param  GrowthRecord  $record
     */
    public static function markdown(array $record, ?int $scale = null): string
    {
        $lines = [
            sprintf(
                '**Growth check (PERF01 item 2)%s: %s.** A list is BOUNDED when no page read more than %d rows of one table and no deeper page fetched more than %d times the first page\'s blocks plus %d. Each page\'s counts come from one serial read (no parallel worker) in a transaction rolled back.',
                $scale === null ? '' : sprintf(' at scale %d millionths of the ten-year volume', $scale),
                $record['verdict'],
                self::EXAMINED_LIMIT,
                self::DEPTH_FACTOR,
                self::DEPTH_SLACK,
            ),
            '',
            '| List | Rows | Page | Rows before it | Median ms | Blocks fetched | Most rows read of one table | That table | Verdict |',
            '| --- | --- | --- | --- | --- | --- | --- | --- | --- |',
        ];

        foreach ($record['lists'] as $name => $list) {
            foreach ($list['pages'] as $depth => $page) {
                $lines[] = sprintf('| %s | %d | %s | %d | %d | %d | %d | %s | %s |', $name, $list['rows'], $depth, $page['offset'], $page['medianMs'], $page['blocks'], $page['examined'], $page['table'] ?? '—', $list['verdict']);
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

        $lines[] = '';
        $lines[] = 'Plans of the deepest page of each list, each statement in its order (EXPLAIN ANALYZE, serial; actual rows, × loops):';
        $lines[] = '';

        foreach ($record['lists'] as $name => $list) {
            foreach ($list['plans'] as $number => $plan) {
                $lines[] = sprintf('- %s, statement %d: `%s`', $name, $number + 1, $plan);
            }
        }

        $lines[] = '';
        $lines[] = 'A BOUNDED result is a measurement at this scale, never ten-year compliance and never FINAL_PASS by itself (D-161). What it does not prove:';
        $lines[] = '';

        foreach (self::LIMITATIONS as $number => $limitation) {
            $lines[] = sprintf('%d. %s', $number + 1, $limitation);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * One page of the Sales in the viewer's scope, unfiltered (RP-201).
     *
     * @return array<mixed>
     */
    private static function sales(User $viewer, ?string $cursor): array
    {
        return app(SaleRecords::class)->list($viewer, ['from' => null, 'to' => null, 'number' => null, 'cashier' => null, 'register' => null, 'after' => $cursor, 'before' => null, 'perPage' => SaleRecords::PER_PAGE]);
    }

    /**
     * The cashier whose own Sales the check reads: of the people who made Sales, the one with the most who
     * holds CAP-21 and not CAP-22, so that the read is scoped to her own Sales (SEC-AZ-03).
     */
    private static function cashier(): User
    {
        $actors = DB::table('sales')->select('actor_user_id')->groupBy('actor_user_id')->orderByRaw('count(*) desc')->orderBy('actor_user_id')->pluck('actor_user_id')->all();

        foreach ($actors as $actor) {
            $user = is_int($actor) ? User::query()->find($actor) : null;

            if ($user instanceof User && Capabilities::allows($user, Capability::Cap21) && ! Capabilities::allows($user, Capability::Cap22)) {
                return $user;
            }
        }

        throw new LogicException('The growth check needs a cashier\'s Sales.');
    }

    /**
     * @param  callable(int): (list<int|string>|null)  $position
     * @param  callable(string|null): array<mixed>  $read
     * @return ListRecord
     */
    private static function measure(int $rows, callable $position, callable $read): array
    {
        $pages = [];
        $deepest = null;
        $measured = false;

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
            $cost = self::cost(static fn () => $read($cursor));
            $pages[$depth] = ['offset' => $offset, 'medianMs' => $times[intdiv(count($times), 2)], 'blocks' => $cost['blocks'], 'examined' => $cost['examined'], 'table' => $cost['table']];
            $deepest = $cursor;
            $measured = true;
        }

        // The plans of the deepest page measured, where the work would grow if it grew (D-161 Q-4).
        $plans = $measured ? self::plans(static fn () => $read($deepest)) : [];

        return ['rows' => $rows, 'pages' => $pages, 'verdict' => self::verdict($pages), 'plans' => $plans];
    }

    /**
     * The plan of each statement that one read of a page runs, with PostgreSQL's actual rows and loops per
     * node (EXPLAIN ANALYZE, without parallel workers, in a transaction that is rolled back), one line each.
     * The statements are the query builder's own text, read from the query log, with their values bound as
     * parameters, never written into the text (TR-VAL-07); each is a read, run again only to be explained.
     *
     * @param  callable(): mixed  $read
     * @return list<string>
     */
    public static function plans(callable $read): array
    {
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            $read();
            $statements = $connection->getQueryLog();
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }

        $plans = [];
        $connection->beginTransaction();

        try {
            Capture::serial();

            foreach ($statements as $statement) {
                $sql = $statement['query'];
                $bindings = array_values($statement['bindings']);

                if (preg_match('/^select\s/i', $sql) !== 1) {
                    continue;
                }

                // The text is the query builder's own, never a value; Laravel's raw-SQL methods take a constant
                // text only (RawSqlRule), so it is prepared on the connection's own PDO and bound by Laravel's
                // own binding of these values, exactly as the read ran (TR-VAL-07).
                $explain = $connection->getPdo()->prepare('explain (analyze, buffers, timing off, summary off, format json) '.$sql);

                if ($explain === false) {
                    $plans[] = 'no plan';

                    continue;
                }

                $connection->bindValues($explain, $connection->prepareBindings($bindings));
                $explain->execute();
                $json = $explain->fetchColumn();
                $decoded = is_string($json) ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : null;
                $plan = is_array($decoded) && is_array($decoded[0] ?? null) && is_array($decoded[0]['Plan'] ?? null) ? $decoded[0]['Plan'] : null;
                $plans[] = $plan === null ? 'no plan' : self::node($plan);
            }
        } finally {
            $connection->rollBack();
        }

        return $plans;
    }

    /**
     * One node of a plan and its children, as one line: its type, its direction, its index and its table,
     * its actual rows (× its loops when more than one), and for the top node the blocks it read.
     *
     * @param  array<array-key, mixed>  $node
     */
    private static function node(array $node, bool $top = true): string
    {
        $text = self::field($node, 'Node Type');
        $direction = self::field($node, 'Scan Direction');
        $index = self::field($node, 'Index Name');
        $relation = self::field($node, 'Relation Name');
        $rows = is_int($node['Actual Rows'] ?? null) ? $node['Actual Rows'] : 0;
        $loops = is_int($node['Actual Loops'] ?? null) ? $node['Actual Loops'] : 1;

        $text .= $direction === 'Backward' ? ' Backward' : '';
        $text .= $index === '' ? '' : ' using '.$index;
        $text .= $relation === '' ? '' : ' on '.$relation;
        $text .= ' rows='.$rows.($loops > 1 ? '×'.$loops : '');

        if ($top) {
            $hit = is_int($node['Shared Hit Blocks'] ?? null) ? $node['Shared Hit Blocks'] : 0;
            $read = is_int($node['Shared Read Blocks'] ?? null) ? $node['Shared Read Blocks'] : 0;
            $text .= ' blocks='.($hit + $read);
        }

        $children = [];

        foreach (is_array($node['Plans'] ?? null) ? $node['Plans'] : [] as $child) {
            if (is_array($child)) {
                $children[] = self::node($child, false);
            }
        }

        return $children === [] ? $text : $text.' { '.implode('; ', $children).' }';
    }

    /**
     * @param  array<array-key, mixed>  $node
     */
    private static function field(array $node, string $name): string
    {
        return is_string($node[$name] ?? null) ? $node[$name] : '';
    }

    /**
     * The position of the row at this offset of a table read newest first by its time and key, as the
     * list's cursor names it; for the Sales, of one actor's Sales when one is given.
     *
     * @return list<int|string>|null
     */
    private static function position(string $table, int $offset, ?int $actor = null): ?array
    {
        $query = match ($table) {
            'sales' => DB::table('sales')->selectRaw("to_char(committed_at at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') as at, id")->orderByDesc('committed_at'),
            'audit_events' => DB::table('audit_events')->selectRaw("to_char(occurred_at at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') as at, id")->orderByDesc('occurred_at'),
            'stock_movements' => DB::table('stock_movements')->selectRaw("to_char(recorded_at at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') as at, id")->orderByDesc('recorded_at'),
            default => throw new LogicException('No keyset list of this table.'),
        };

        if ($actor !== null) {
            $query->where('actor_user_id', $actor);
        }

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
