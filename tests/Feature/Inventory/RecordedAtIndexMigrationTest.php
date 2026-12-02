<?php

namespace Tests\Feature\Inventory;

use App\Domain\Operations\Release\Verification;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Tests\Harness\DatabaseTestCase;

/**
 * TASK-048 R-1 (D-161; the growth finding G-1; RELEASE_PROCESS REL-20 to REL-22): the migration of the index
 * stock_movements (recorded_at, id) runs outside a transaction and builds the index concurrently; a second run
 * on a valid index changes nothing; a build that a writing transaction holds past the migration role's
 * lock_timeout fails, leaves an invalid index that the migration job's verification reports, and the next run
 * removes that index concurrently and builds it valid. The index holds no data of its own, so no row is ever
 * at stake. The writer is a second session of the runtime role, which holds the table's ROW EXCLUSIVE lock as
 * a command's movement insert does.
 */
final class RecordedAtIndexMigrationTest extends DatabaseTestCase
{
    private const string FILE = 'migrations/2026_12_03_000001_add_stock_movements_recorded_at_id_index.php';

    private const string INDEX = 'stock_movements_recorded_at_id_index';

    public function test_the_index_is_built_concurrently_once_and_a_failed_build_is_replaced_by_the_next_run(): void
    {
        $migration = $this->migrationFile();
        $this->assertFalse($migration->withinTransaction);
        $this->assertSame('pgsql_migration', $migration->getConnection());

        $code = (string) file_get_contents(database_path(self::FILE));
        $this->assertStringContainsString("'CREATE INDEX CONCURRENTLY stock_movements_recorded_at_id_index ON public.stock_movements (recorded_at, id)'", $code);
        $this->assertStringContainsString("'DROP INDEX CONCURRENTLY public.stock_movements_recorded_at_id_index'", $code);

        // Migrated with the others: valid, and a second run leaves the same index.
        $original = $this->index();
        $this->assertNotNull($original);
        $this->assertTrue($original['valid']);
        $this->assertSame('CREATE INDEX stock_movements_recorded_at_id_index ON public.stock_movements USING btree (recorded_at, id)', $original['definition']);
        $this->up($migration);
        $this->assertSame($original, $this->index());

        try {
            $this->migration()->statement('DROP INDEX public.'.self::INDEX);
            $this->assertNull($this->index());

            // A writer's open transaction outlasts the migration role's lock_timeout of 5 seconds (ENV-31).
            $writer = $this->observer();
            $writer->beginTransaction();
            $writer->statement('LOCK TABLE stock_movements IN ROW EXCLUSIVE MODE');

            try {
                $this->up($migration);
                $this->fail('The concurrent build finished while a writer held the table.');
            } catch (QueryException $timeout) {
                $this->assertSame('55P03', (string) $timeout->getCode(), $timeout->getMessage());
            } finally {
                $writer->rollBack();
            }

            $failed = $this->index();
            $this->assertNotNull($failed);
            $this->assertFalse($failed['valid']);
            $this->assertContains('INDEX_NOT_VALID stock_movements.'.self::INDEX, app(Verification::class)->findings($this->migration(), [], [], false));

            // The next run removes the invalid index and builds it valid.
            $this->up($migration);
        } finally {
            // Whatever failed above, the test database keeps its valid index for the other tests.
            $now = $this->index();

            if ($now === null || ! $now['valid']) {
                $this->up($migration);
            }
        }

        $rebuilt = $this->index();
        $this->assertNotNull($rebuilt);
        $this->assertTrue($rebuilt['valid']);
        $this->assertSame($original['definition'], $rebuilt['definition']);
        $this->assertNotSame($original['oid'], $rebuilt['oid']);
        $this->assertSame([], app(Verification::class)->findings($this->migration(), [], [], false));
    }

    private function migrationFile(): Migration
    {
        $migration = require database_path(self::FILE);
        $this->assertInstanceOf(Migration::class, $migration);

        return $migration;
    }

    private function up(Migration $migration): void
    {
        if (! method_exists($migration, 'up')) {
            $this->fail('The migration has no up().');
        }

        $migration->up();
    }

    /**
     * The index as the catalog holds it, read by an independent session; null when it does not exist.
     *
     * @return array{oid: int, valid: bool, definition: string}|null
     */
    private function index(): ?array
    {
        $row = $this->observer()->selectOne(<<<'SQL'
            select c.oid::bigint as oid, i.indisvalid as valid, pg_catalog.pg_get_indexdef(c.oid) as definition
            from pg_catalog.pg_index i
            join pg_catalog.pg_class c on c.oid = i.indexrelid
            join pg_catalog.pg_namespace n on n.oid = c.relnamespace
            where n.nspname = 'public' and c.relname = ?
            SQL, [self::INDEX]);

        if ($row === null) {
            return null;
        }

        $values = (array) $row;
        $this->assertIsInt($values['oid'] ?? null);
        $this->assertIsBool($values['valid'] ?? null);
        $this->assertIsString($values['definition'] ?? null);

        return ['oid' => $values['oid'], 'valid' => $values['valid'], 'definition' => $values['definition']];
    }
}
