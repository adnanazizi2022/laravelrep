<?php

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class AccountDeletionMigrationTest extends TestCase
{
    private const MIGRATIONS = [
        '2026_11_09_090000_add_deletion_started_at_to_users_table.php',
        '2026_11_09_090100_create_account_deletion_audits_table.php',
        '2026_11_09_090200_create_account_deletion_file_cleanups_table.php',
        '2026_11_11_090000_create_profile_photo_normalization_runs_table.php',
        '2026_11_11_090100_expand_account_deletion_audit_enums.php',
    ];

    public function test_all_five_migrations_create_expected_schema_in_order(): void
    {
        $this->createFixtures();
        $this->runMigrationsBeforeAuditExpansion();
        $this->migration(self::MIGRATIONS[4])->up();

        $this->assertTrue(Schema::hasColumns('users', ['deletion_started_at']));
        $this->assertTrue(Schema::hasColumns('account_deletion_audits', [
            'id', 'event_category', 'action_code', 'outcome_code', 'previous_state',
            'occurred_at', 'expires_at',
        ]));
        $this->assertTrue(Schema::hasColumns('account_deletion_file_cleanups', [
            'id', 'disk', 'relative_path', 'status', 'attempt_count', 'next_attempt_at',
            'last_error_code', 'completed_at', 'created_at', 'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('profile_photo_normalization_runs', [
            'id', 'profile_photo_id', 'generation', 'owner_token', 'lease_expires_at',
            'staged_path', 'legacy_filename', 'status', 'attempt_count', 'last_error_code',
            'completed_at', 'created_at', 'updated_at',
        ]));

        $photoForeignKey = collect(Schema::getForeignKeys('profile_photo_normalization_runs'))
            ->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['profile_photo_id']);
        $this->assertNotNull($photoForeignKey);
        $this->assertSame('profile_photos', $photoForeignKey['foreign_table']);
        $this->assertSame(['id'], $photoForeignKey['foreign_columns']);
        $this->assertSame('restrict', $photoForeignKey['on_delete']);

        $photoIndexes = Schema::getIndexes('profile_photo_normalization_runs');
        $this->assertTrue(collect($photoIndexes)->contains(
            fn (array $index): bool => $index['columns'] === ['profile_photo_id'] && $index['unique'],
        ));
        $this->assertContains(
            ['profile_photo_id', 'generation'],
            array_column($photoIndexes, 'columns'),
        );
        $this->assertContains(
            ['status', 'lease_expires_at'],
            array_column($photoIndexes, 'columns'),
        );

        $cleanupIndexes = Schema::getIndexes('account_deletion_file_cleanups');
        $this->assertTrue(collect($cleanupIndexes)->contains(
            fn (array $index): bool => $index['columns'] === ['disk', 'relative_path'] && $index['unique'],
        ));
        $this->assertContains(
            ['status', 'next_attempt_at'],
            array_column($cleanupIndexes, 'columns'),
        );

        $auditIndexes = Schema::getIndexes('account_deletion_audits');
        $this->assertContains(['expires_at'], array_column($auditIndexes, 'columns'));
        $this->assertContains(
            ['event_category', 'action_code', 'occurred_at'],
            array_column($auditIndexes, 'columns'),
        );
    }

    public function test_audit_enum_constraints_accept_allowed_values_and_reject_other_values(): void
    {
        $this->createFixtures();
        $this->runMigrationsBeforeAuditExpansion();
        $this->migration(self::MIGRATIONS[4])->up();

        foreach ([
            'admin_action', 'moderation_report', 'identity_verification', 'account_deletion',
        ] as $eventCategory) {
            $this->insertAudit(['event_category' => $eventCategory]);
        }

        foreach ([
            'user.updated', 'user.role_changed', 'user.suspended', 'user.reactivated',
            'report.status_changed', 'verification.submitted', 'verification.decided',
            'account.deleted',
        ] as $actionCode) {
            $this->insertAudit(['action_code' => $actionCode]);
        }

        foreach ([
            'pending', 'under_review', 'resolved', 'rejected', 'submitted', 'approved', 'completed',
        ] as $outcomeCode) {
            $this->insertAudit(['outcome_code' => $outcomeCode]);
        }

        foreach (['pending', 'under_review', 'submitted'] as $previousState) {
            $this->insertAudit(['previous_state' => $previousState]);
        }

        $this->insertAudit(['outcome_code' => null, 'previous_state' => null]);

        $this->assertAuditValueRejected('event_category', 'not_an_event');
        $this->assertAuditValueRejected('action_code', 'not.an.action');
        $this->assertAuditValueRejected('outcome_code', 'not_an_outcome');
        $this->assertAuditValueRejected('previous_state', 'completed');
        $this->assertAuditValueRejected('previous_state', 'not_a_previous_state');
    }

    public function test_enum_expansion_preserves_existing_audit_rows_keys_timestamps_and_indexes(): void
    {
        $this->createFixtures();
        $this->runMigrationsBeforeAuditExpansion();

        DB::table('account_deletion_audits')->insert([
            'id' => 41,
            'event_category' => 'moderation_report',
            'action_code' => 'report.status_changed',
            'outcome_code' => 'resolved',
            'previous_state' => 'under_review',
            'occurred_at' => '2026-11-10 12:30:00',
            'expires_at' => '2027-11-10 12:30:00',
        ]);

        $this->migration(self::MIGRATIONS[4])->up();

        $this->assertDatabaseHas('account_deletion_audits', [
            'id' => 41,
            'event_category' => 'moderation_report',
            'action_code' => 'report.status_changed',
            'outcome_code' => 'resolved',
            'previous_state' => 'under_review',
            'occurred_at' => '2026-11-10 12:30:00',
            'expires_at' => '2027-11-10 12:30:00',
        ]);
        $this->assertTrue(Schema::hasIndex('account_deletion_audits', ['expires_at']));
        $this->assertTrue(Schema::hasIndex(
            'account_deletion_audits',
            ['event_category', 'action_code', 'occurred_at'],
        ));
        $this->assertAuditValueRejected('previous_state', 'completed');
    }

    public function test_audit_enum_rollback_is_blocked_when_new_values_are_in_use(): void
    {
        $this->createFixtures();
        $this->runMigrationsBeforeAuditExpansion();
        $expansion = $this->migration(self::MIGRATIONS[4]);
        $expansion->up();
        $id = $this->insertAudit([
            'event_category' => 'account_deletion',
            'action_code' => 'account.deleted',
            'outcome_code' => 'completed',
        ]);

        try {
            $expansion->down();
            $this->fail('Rollback should be rejected while an added enum value is in use.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Cannot roll back audit enum expansion', $exception->getMessage());
        }

        $this->assertDatabaseHas('account_deletion_audits', [
            'id' => $id,
            'event_category' => 'account_deletion',
            'action_code' => 'account.deleted',
            'outcome_code' => 'completed',
        ]);
    }

    public function test_audit_enum_rollback_restores_old_checks_without_changing_existing_rows(): void
    {
        $this->createFixtures();
        $this->runMigrationsBeforeAuditExpansion();
        $id = $this->insertAudit([
            'event_category' => 'admin_action',
            'action_code' => 'user.updated',
            'outcome_code' => 'approved',
            'previous_state' => 'submitted',
        ]);
        $expansion = $this->migration(self::MIGRATIONS[4]);
        $expansion->up();
        $expansion->down();

        $this->assertDatabaseHas('account_deletion_audits', [
            'id' => $id,
            'event_category' => 'admin_action',
            'action_code' => 'user.updated',
            'outcome_code' => 'approved',
            'previous_state' => 'submitted',
        ]);
        $this->assertAuditValueRejected('event_category', 'account_deletion');
        $this->assertAuditValueRejected('action_code', 'account.deleted');
        $this->assertAuditValueRejected('outcome_code', 'completed');
        $this->assertAuditValueRejected('previous_state', 'completed');
    }

    public function test_normalization_run_foreign_key_and_unique_constraints_are_enforced(): void
    {
        $this->createFixtures();
        $this->runAllMigrations();
        $firstPhotoId = DB::table('profile_photos')->insertGetId([]);
        $secondPhotoId = DB::table('profile_photos')->insertGetId([]);

        $this->insertNormalizationRun($firstPhotoId, [
            'staged_path' => 'staged/first.webp',
        ]);
        $this->assertNormalizationRunRejected(999999, ['staged_path' => 'staged/orphan.webp']);
        $this->assertNormalizationRunRejected($firstPhotoId, ['staged_path' => 'staged/duplicate-photo.webp']);
        $this->assertNormalizationRunRejected($secondPhotoId, ['staged_path' => 'staged/first.webp']);

        $this->expectException(QueryException::class);
        DB::table('profile_photos')->where('id', $firstPhotoId)->delete();
    }

    public function test_normalization_run_status_and_error_codes_are_constrained(): void
    {
        $this->createFixtures();
        $this->runAllMigrations();
        $photoId = DB::table('profile_photos')->insertGetId([]);

        foreach ([
            'copying', 'staged_copy', 'legacy_cleanup_pending', 'stale_cleanup_pending',
            'failed_manual_review', 'completed', 'cancelled',
        ] as $status) {
            $this->insertNormalizationRun($photoId, ['status' => $status]);
            $photoId = DB::table('profile_photos')->insertGetId([]);
        }

        foreach ([
            'source_missing', 'invalid_path', 'copy_failed', 'content_mismatch',
            'database_update_failed', 'legacy_delete_failed', 'storage_unavailable',
        ] as $errorCode) {
            $this->insertNormalizationRun($photoId, ['last_error_code' => $errorCode]);
            $photoId = DB::table('profile_photos')->insertGetId([]);
        }

        $this->assertNormalizationRunRejected($photoId, ['status' => 'unknown_status']);
        $this->assertNormalizationRunRejected($photoId, ['last_error_code' => 'unknown_error']);
    }

    public function test_creation_migrations_can_be_rolled_back_in_reverse_order(): void
    {
        $this->createFixtures();
        $this->runAllMigrations();

        $this->migration(self::MIGRATIONS[4])->down();
        $this->migration(self::MIGRATIONS[3])->down();
        $this->migration(self::MIGRATIONS[2])->down();
        $this->migration(self::MIGRATIONS[1])->down();
        $this->migration(self::MIGRATIONS[0])->down();

        $this->assertFalse(Schema::hasTable('profile_photo_normalization_runs'));
        $this->assertFalse(Schema::hasTable('account_deletion_file_cleanups'));
        $this->assertFalse(Schema::hasTable('account_deletion_audits'));
        $this->assertFalse(Schema::hasColumn('users', 'deletion_started_at'));
    }

    private function createFixtures(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('profile_photos', function (Blueprint $table): void {
            $table->id();
        });
    }

    private function runMigrationsBeforeAuditExpansion(): void
    {
        foreach (array_slice(self::MIGRATIONS, 0, 4) as $file) {
            $this->migration($file)->up();
        }
    }

    private function runAllMigrations(): void
    {
        $this->runMigrationsBeforeAuditExpansion();
        $this->migration(self::MIGRATIONS[4])->up();
    }

    private function migration(string $file): Migration
    {
        return require database_path('migrations/'.$file);
    }

    /** @param array<string, mixed> $overrides */
    private function insertAudit(array $overrides = []): int
    {
        return (int) DB::table('account_deletion_audits')->insertGetId(array_merge([
            'event_category' => 'admin_action',
            'action_code' => 'user.updated',
            'outcome_code' => null,
            'previous_state' => null,
            'occurred_at' => '2026-11-10 12:30:00',
            'expires_at' => '2027-11-10 12:30:00',
        ], $overrides));
    }

    private function assertAuditValueRejected(string $column, string $value): void
    {
        try {
            $this->insertAudit([$column => $value]);
        } catch (QueryException) {
            $this->assertTrue(true);

            return;
        }

        $this->fail("SQLite accepted invalid {$column} value [{$value}].");
    }

    /** @param array<string, mixed> $overrides */
    private function insertNormalizationRun(int $photoId, array $overrides = []): void
    {
        DB::table('profile_photo_normalization_runs')->insert(array_merge([
            'profile_photo_id' => $photoId,
            'generation' => 1,
            'owner_token' => null,
            'lease_expires_at' => null,
            'staged_path' => null,
            'legacy_filename' => null,
            'status' => 'copying',
            'attempt_count' => 0,
            'last_error_code' => null,
            'completed_at' => null,
            'created_at' => '2026-11-10 12:30:00',
            'updated_at' => '2026-11-10 12:30:00',
        ], $overrides, ['profile_photo_id' => $photoId]));
    }

    /** @param array<string, mixed> $overrides */
    private function assertNormalizationRunRejected(int $photoId, array $overrides): void
    {
        try {
            $this->insertNormalizationRun($photoId, $overrides);
        } catch (QueryException) {
            $this->assertTrue(true);

            return;
        }

        $this->fail('SQLite accepted an invalid or duplicate normalization run.');
    }
}
