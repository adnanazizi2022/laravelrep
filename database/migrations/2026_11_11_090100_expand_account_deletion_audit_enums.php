<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->rebuildSqliteAuditTable(
                eventCategories: [
                    'admin_action',
                    'moderation_report',
                    'identity_verification',
                    'account_deletion',
                ],
                actionCodes: [
                    'user.updated',
                    'user.role_changed',
                    'user.suspended',
                    'user.reactivated',
                    'report.status_changed',
                    'verification.submitted',
                    'verification.decided',
                    'account.deleted',
                ],
                outcomeCodes: [
                    'pending',
                    'under_review',
                    'resolved',
                    'rejected',
                    'submitted',
                    'approved',
                    'completed',
                ],
            );

            return;
        }

        $this->changeAuditEnums(
            eventCategories: [
                'admin_action',
                'moderation_report',
                'identity_verification',
                'account_deletion',
            ],
            actionCodes: [
                'user.updated',
                'user.role_changed',
                'user.suspended',
                'user.reactivated',
                'report.status_changed',
                'verification.submitted',
                'verification.decided',
                'account.deleted',
            ],
            outcomeCodes: [
                'pending',
                'under_review',
                'resolved',
                'rejected',
                'submitted',
                'approved',
                'completed',
            ],
        );
    }

    public function down(): void
    {
        $hasNewEnumValues = DB::table('account_deletion_audits')
            ->where('event_category', 'account_deletion')
            ->orWhere('action_code', 'account.deleted')
            ->orWhere('outcome_code', 'completed')
            ->exists();

        if ($hasNewEnumValues) {
            throw new \RuntimeException(
                'Cannot roll back audit enum expansion while rows use the added enum values.',
            );
        }

        $eventCategories = [
            'admin_action',
            'moderation_report',
            'identity_verification',
        ];
        $actionCodes = [
            'user.updated',
            'user.role_changed',
            'user.suspended',
            'user.reactivated',
            'report.status_changed',
            'verification.submitted',
            'verification.decided',
        ];
        $outcomeCodes = [
            'pending',
            'under_review',
            'resolved',
            'rejected',
            'submitted',
            'approved',
        ];

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->rebuildSqliteAuditTable($eventCategories, $actionCodes, $outcomeCodes);

            return;
        }

        $this->changeAuditEnums($eventCategories, $actionCodes, $outcomeCodes);
    }

    /**
     * Change the audit enum definitions using Laravel's native schema alteration.
     * MariaDB compiles these changes to ALTER TABLE ... MODIFY COLUMN statements.
     *
     * @param  array<int, string>  $eventCategories
     * @param  array<int, string>  $actionCodes
     * @param  array<int, string>  $outcomeCodes
     */
    private function changeAuditEnums(array $eventCategories, array $actionCodes, array $outcomeCodes): void
    {
        Schema::table('account_deletion_audits', function (Blueprint $table) use (
            $eventCategories,
            $actionCodes,
            $outcomeCodes,
        ): void {
            $table->enum('event_category', $eventCategories)->change();
            $table->enum('action_code', $actionCodes)->change();
            $table->enum('outcome_code', $outcomeCodes)->nullable()->change();
        });
    }

    /**
     * Rebuild the SQLite table explicitly because Laravel's SQLite BlueprintState
     * reads column types via PRAGMA and cannot recover existing inline enum CHECKs.
     *
     * @param  array<int, string>  $eventCategories
     * @param  array<int, string>  $actionCodes
     * @param  array<int, string>  $outcomeCodes
     */
    private function rebuildSqliteAuditTable(array $eventCategories, array $actionCodes, array $outcomeCodes): void
    {
        $temporaryTable = 'account_deletion_audits_enum_expansion';
        $columns = [
            'id',
            'event_category',
            'action_code',
            'outcome_code',
            'previous_state',
            'occurred_at',
            'expires_at',
        ];

        DB::transaction(function () use ($temporaryTable, $columns, $eventCategories, $actionCodes, $outcomeCodes): void {
            Schema::create($temporaryTable, function (Blueprint $table) use (
                $eventCategories,
                $actionCodes,
                $outcomeCodes,
            ): void {
                $table->id();
                $table->enum('event_category', $eventCategories);
                $table->enum('action_code', $actionCodes);
                $table->enum('outcome_code', $outcomeCodes)->nullable();
                $table->enum('previous_state', [
                    'pending',
                    'under_review',
                    'submitted',
                ])->nullable();
                $table->dateTime('occurred_at');
                $table->dateTime('expires_at');
            });

            DB::table($temporaryTable)->insertUsing(
                $columns,
                DB::table('account_deletion_audits')->select($columns),
            );

            Schema::drop('account_deletion_audits');
            Schema::rename($temporaryTable, 'account_deletion_audits');

            Schema::table('account_deletion_audits', function (Blueprint $table): void {
                $table->index('expires_at', 'account_deletion_audits_expiry_index');
                $table->index(
                    ['event_category', 'action_code', 'occurred_at'],
                    'account_deletion_audits_event_lookup_index',
                );
            });
        });
    }
};
