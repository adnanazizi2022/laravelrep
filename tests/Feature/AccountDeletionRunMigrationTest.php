<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class AccountDeletionRunMigrationTest extends TestCase
{
    private const OUTBOX_MIGRATION = '2026_11_09_090200_create_account_deletion_file_cleanups_table.php';

    private const TARGET_MIGRATION = '2026_11_14_090000_create_account_deletion_runs_and_extend_file_cleanups.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        DB::statement('PRAGMA foreign_keys = ON');
        $foreignKeys = DB::selectOne('PRAGMA foreign_keys');
        $this->assertSame(1, (int) $foreignKeys->foreign_keys);

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });

        $this->migration(self::OUTBOX_MIGRATION)->up();
    }

    public function test_migration_builds_run_and_outbox_schema_with_original_checks_and_indexes(): void
    {
        $this->migration(self::TARGET_MIGRATION)->up();

        $this->assertTrue(Schema::hasColumns('account_deletion_runs', [
            'id', 'user_id', 'status', 'cleanup_tasks_remaining', 'attempt_count',
            'next_attempt_at', 'last_error_code', 'relational_deleted_at', 'completed_at',
            'expires_at', 'created_at', 'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('account_deletion_file_cleanups', [
            'id', 'disk', 'relative_path', 'status', 'attempt_count', 'next_attempt_at',
            'last_error_code', 'completed_at', 'created_at', 'updated_at', 'lease_token',
            'lease_expires_at', 'deletion_run_id',
        ]));

        $runColumns = collect(Schema::getColumns('account_deletion_runs'))->keyBy('name');
        $this->assertFalse($runColumns['id']['nullable']);
        $this->assertTrue($runColumns['user_id']['nullable']);
        $this->assertFalse($runColumns['status']['nullable']);
        $this->assertSame('0', trim((string) $runColumns['cleanup_tasks_remaining']['default'], "'\""));
        $this->assertSame('0', trim((string) $runColumns['attempt_count']['default'], "'\""));
        $this->assertTrue($runColumns['next_attempt_at']['nullable']);
        $this->assertTrue($runColumns['last_error_code']['nullable']);
        $this->assertTrue($runColumns['relational_deleted_at']['nullable']);
        $this->assertTrue($runColumns['completed_at']['nullable']);
        $this->assertTrue($runColumns['expires_at']['nullable']);
        $this->assertTrue($runColumns['created_at']['nullable']);
        $this->assertTrue($runColumns['updated_at']['nullable']);

        $outboxColumns = collect(Schema::getColumns('account_deletion_file_cleanups'))->keyBy('name');
        $this->assertTrue($outboxColumns['lease_token']['nullable']);
        $this->assertTrue($outboxColumns['lease_expires_at']['nullable']);
        $this->assertFalse($outboxColumns['deletion_run_id']['nullable']);

        $runIndexes = Schema::getIndexes('account_deletion_runs');
        $this->assertTrue(collect($runIndexes)->contains(
            fn (array $index): bool => $index['columns'] === ['user_id'] && $index['unique'],
        ));
        $this->assertContains(['status', 'next_attempt_at'], array_column($runIndexes, 'columns'));
        $this->assertContains(['expires_at'], array_column($runIndexes, 'columns'));

        $outboxIndexes = Schema::getIndexes('account_deletion_file_cleanups');
        $this->assertTrue(collect($outboxIndexes)->contains(
            fn (array $index): bool => $index['name'] === 'account_deletion_file_cleanups_disk_path_unique'
                && $index['columns'] === ['disk', 'relative_path']
                && $index['unique'],
        ));
        $this->assertTrue(collect($outboxIndexes)->contains(
            fn (array $index): bool => $index['name'] === 'account_deletion_file_cleanups_retry_index'
                && $index['columns'] === ['status', 'next_attempt_at'],
        ));
        $this->assertTrue(collect($outboxIndexes)->contains(
            fn (array $index): bool => $index['name'] === 'account_deletion_file_cleanups_run_index'
                && $index['columns'] === ['deletion_run_id'],
        ));

        $foreignKeys = Schema::getForeignKeys('account_deletion_runs');
        $userForeignKey = collect($foreignKeys)->first(
            fn (array $foreignKey): bool => $foreignKey['columns'] === ['user_id'],
        );
        $this->assertNotNull($userForeignKey);
        $this->assertSame('users', $userForeignKey['foreign_table']);
        $this->assertSame('set null', $userForeignKey['on_delete']);

        $outboxForeignKeys = Schema::getForeignKeys('account_deletion_file_cleanups');
        $runForeignKey = collect($outboxForeignKeys)->first(
            fn (array $foreignKey): bool => $foreignKey['columns'] === ['deletion_run_id'],
        );
        $this->assertNotNull($runForeignKey);
        $this->assertSame('account_deletion_runs', $runForeignKey['foreign_table']);
        $this->assertSame(['id'], $runForeignKey['foreign_columns']);
        $this->assertSame('restrict', $runForeignKey['on_delete']);

        $this->assertOriginalOutboxChecksRejectInvalidValues();
        $this->assertForeignKeyCheckIsClean();
    }

    public function test_run_status_checks_defaults_uniqueness_and_foreign_key_delete_behaviors(): void
    {
        $this->migration(self::TARGET_MIGRATION)->up();

        foreach ([
            'requested', 'relational_pending', 'cleanup_pending', 'manual_review', 'completed',
        ] as $status) {
            $this->insertRun(['status' => $status]);
        }

        $defaultRunId = $this->insertRun();
        $defaultRun = DB::table('account_deletion_runs')->where('id', $defaultRunId)->first();
        $this->assertSame(0, (int) $defaultRun->cleanup_tasks_remaining);
        $this->assertSame(0, (int) $defaultRun->attempt_count);
        $this->assertSame('requested', $defaultRun->status);
        $this->assertRejected(fn () => $this->insertRun(['status' => 'unknown']));

        $userId = (int) DB::table('users')->insertGetId([]);
        $ownedRunId = $this->insertRun(['user_id' => $userId]);
        $this->assertRejected(fn () => $this->insertRun(['user_id' => $userId]));

        DB::table('users')->where('id', $userId)->delete();
        $this->assertNull(
            DB::table('account_deletion_runs')->where('id', $ownedRunId)->value('user_id'),
        );

        $this->insertCleanup($defaultRunId);
        $this->assertRejected(fn () => DB::table('account_deletion_runs')
            ->where('id', $defaultRunId)
            ->delete());

        $this->assertForeignKeyCheckIsClean();
    }

    public function test_migration_refuses_nonempty_outbox_without_changing_schema_or_data(): void
    {
        $this->insertCleanup(null);
        $beforeColumns = array_column(Schema::getColumns('account_deletion_file_cleanups'), 'name');
        $beforeCount = DB::table('account_deletion_file_cleanups')->count();

        try {
            $this->migration(self::TARGET_MIGRATION)->up();
            $this->fail('The migration should reject cleanup rows without a run association.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('without an approved backfill', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasTable('account_deletion_runs'));
        $this->assertSame($beforeColumns, array_column(
            Schema::getColumns('account_deletion_file_cleanups'),
            'name',
        ));
        $this->assertSame($beforeCount, DB::table('account_deletion_file_cleanups')->count());
        $this->assertFalse(Schema::hasColumn('account_deletion_file_cleanups', 'deletion_run_id'));
        $this->assertForeignKeyCheckIsClean();
    }

    public function test_down_restores_original_outbox_schema_and_checks_when_tables_are_empty(): void
    {
        $migration = $this->migration(self::TARGET_MIGRATION);
        $migration->up();
        $migration->down();

        $this->assertFalse(Schema::hasTable('account_deletion_runs'));
        $this->assertTrue(Schema::hasColumns('account_deletion_file_cleanups', [
            'id', 'disk', 'relative_path', 'status', 'attempt_count', 'next_attempt_at',
            'last_error_code', 'completed_at', 'created_at', 'updated_at',
        ]));
        $this->assertFalse(Schema::hasColumn('account_deletion_file_cleanups', 'lease_token'));
        $this->assertFalse(Schema::hasColumn('account_deletion_file_cleanups', 'lease_expires_at'));
        $this->assertFalse(Schema::hasColumn('account_deletion_file_cleanups', 'deletion_run_id'));

        $indexes = Schema::getIndexes('account_deletion_file_cleanups');
        $this->assertTrue(collect($indexes)->contains(
            fn (array $index): bool => $index['name'] === 'account_deletion_file_cleanups_disk_path_unique'
                && $index['columns'] === ['disk', 'relative_path']
                && $index['unique'],
        ));
        $this->assertTrue(collect($indexes)->contains(
            fn (array $index): bool => $index['name'] === 'account_deletion_file_cleanups_retry_index'
                && $index['columns'] === ['status', 'next_attempt_at'],
        ));

        $this->assertRejected(fn () => $this->insertCleanup(null, ['disk' => 'public']));
        $this->assertRejected(fn () => $this->insertCleanup(null, ['status' => 'unknown']));
        $this->assertRejected(fn () => $this->insertCleanup(null, ['last_error_code' => 'unknown']));
        $this->assertForeignKeyCheckIsClean();
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    /** @param array<string, mixed> $overrides */
    private function insertRun(array $overrides = []): int
    {
        return (int) DB::table('account_deletion_runs')->insertGetId(array_merge([
            'user_id' => null,
            'status' => 'requested',
            'cleanup_tasks_remaining' => 0,
            'attempt_count' => 0,
            'next_attempt_at' => null,
            'last_error_code' => null,
            'relational_deleted_at' => null,
            'completed_at' => null,
            'expires_at' => null,
            'created_at' => null,
            'updated_at' => null,
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function insertCleanup(?int $runId, array $overrides = []): int
    {
        $values = array_merge([
            'disk' => 'profile_photos',
            'relative_path' => 'v2/00000000-0000-4000-8000-000000000001.webp',
            'status' => 'pending',
            'attempt_count' => 0,
            'next_attempt_at' => '2026-11-16 12:00:00',
            'last_error_code' => null,
            'completed_at' => null,
            'created_at' => null,
            'updated_at' => null,
        ], $overrides);

        if (Schema::hasColumn('account_deletion_file_cleanups', 'lease_token')) {
            $values['lease_token'] = null;
            $values['lease_expires_at'] = null;
            $values['deletion_run_id'] = $runId;
        }

        return (int) DB::table('account_deletion_file_cleanups')->insertGetId($values);
    }

    private function assertOriginalOutboxChecksRejectInvalidValues(): void
    {
        $runId = $this->insertRun();
        $this->assertRejected(fn () => $this->insertCleanup($runId, ['disk' => 'public']));
        $this->assertRejected(fn () => $this->insertCleanup($runId, ['status' => 'unknown']));
        $this->assertRejected(fn () => $this->insertCleanup($runId, ['last_error_code' => 'unknown']));
    }

    private function assertForeignKeyCheckIsClean(): void
    {
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    private function assertRejected(callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException) {
            $this->assertTrue(true);

            return;
        }

        $this->fail('SQLite accepted a row that violates a schema constraint.');
    }
}
