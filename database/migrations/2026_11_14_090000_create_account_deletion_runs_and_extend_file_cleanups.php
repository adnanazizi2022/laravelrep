<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CLEANUPS = 'account_deletion_file_cleanups';

    private const RUNS = 'account_deletion_runs';

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported database driver for account deletion runs.');
        }

        if ($driver === 'sqlite') {
            $this->upSqlite();

            return;
        }

        $this->upMariaDb();
    }

    private function upSqlite(): void
    {
        // Keep the table creation and rebuild atomic. SQLite DDL is transactional;
        // an interrupted migration must roll back to the pristine schema rather
        // than leave a state that would require guessing which constraints survived.
        DB::transaction(function (): void {
            $this->upSqliteTransaction();
        });
    }

    private function upSqliteTransaction(): void
    {
        if (! Schema::hasTable(self::CLEANUPS)) {
            throw new RuntimeException('The account deletion cleanup table must exist first.');
        }

        if (Schema::hasTable('account_deletion_file_cleanups_migration_tmp')) {
            throw new RuntimeException('A temporary cleanup table exists; SQLite schema is partial and requires manual review.');
        }

        if (Schema::hasTable(self::RUNS)) {
            throw new RuntimeException('SQLite schema is partial or already applied; refusing an unverified rebuild.');
        }

        $this->assertSqliteCleanupSchemaIsPristine();
        $this->assertCleanupTableIsEmpty();

        Schema::create(self::RUNS, function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->unique('account_deletion_runs_user_id_unique')
                ->constrained('users', 'id', 'account_deletion_runs_user_id_foreign')
                ->nullOnDelete()
                ->restrictOnUpdate();
            $table->enum('status', [
                'requested',
                'relational_pending',
                'cleanup_pending',
                'manual_review',
                'completed',
            ]);
            $table->unsignedInteger('cleanup_tasks_remaining')->default(0);
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('last_error_code', 50)->nullable();
            $table->timestamp('relational_deleted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(
                ['status', 'next_attempt_at'],
                'account_deletion_runs_status_retry_index',
            );
            $table->index('expires_at', 'account_deletion_runs_expiry_index');
        });

        $this->assertSqliteRunsSchemaIsExpected();

        $this->rebuildSqliteCleanupTable(includeRunAndLeaseColumns: true);

        $this->assertSqliteCleanupSchemaIsComplete();
    }

    private function assertSqliteCleanupSchemaIsPristine(): void
    {
        $columns = DB::select('pragma table_info("'.self::CLEANUPS.'")');
        $actualColumns = array_map(fn (object $column): array => [
            strtolower((string) $column->name),
            strtolower((string) $column->type),
            (int) $column->notnull,
            $column->dflt_value === null ? null : strtolower(trim((string) $column->dflt_value, "'\"")),
            (int) $column->pk,
        ], $columns);
        $expectedColumns = [
            ['id', 'integer', 1, null, 1],
            ['disk', 'varchar', 1, null, 0],
            ['relative_path', 'varchar', 1, null, 0],
            ['status', 'varchar', 1, 'pending', 0],
            ['attempt_count', 'integer', 1, '0', 0],
            ['next_attempt_at', 'datetime', 1, null, 0],
            ['last_error_code', 'varchar', 0, null, 0],
            ['completed_at', 'datetime', 0, null, 0],
            ['created_at', 'datetime', 0, null, 0],
            ['updated_at', 'datetime', 0, null, 0],
        ];

        $actualIndexes = collect(Schema::getIndexes(self::CLEANUPS))->mapWithKeys(
            fn (array $index): array => [strtolower($index['name']) => [
                array_map('strtolower', $index['columns']),
                (bool) $index['unique'],
                (bool) ($index['primary'] ?? false),
            ]],
        )->all();
        $expectedIndexes = [
            'account_deletion_file_cleanups_disk_path_unique' => [['disk', 'relative_path'], true, false],
            'account_deletion_file_cleanups_retry_index' => [['status', 'next_attempt_at'], false, false],
            'primary' => [['id'], true, true],
        ];
        ksort($actualIndexes);
        ksort($expectedIndexes);

        $expectedChecks = [
            '"disk" IN (\'profile_photos\', \'identity_documents\')',
            '"status" IN (\'pending\', \'processing\', \'completed\', \'failed\')',
            '"last_error_code" IN (\'invalid_disk\', \'invalid_path\', \'storage_unavailable\', \'delete_failed\')',
        ];

        if ($actualColumns !== $expectedColumns
            || $actualIndexes !== $expectedIndexes
            || Schema::getForeignKeys(self::CLEANUPS) !== []) {
            throw new RuntimeException('Invalid SQLite cleanup schema; refusing to rebuild an unrecognized table.');
        }

        $this->assertSqliteCheckConstraints(self::CLEANUPS, $expectedChecks);
    }

    private function assertSqliteCleanupSchemaIsComplete(): void
    {
        $columns = DB::select('pragma table_info("'.self::CLEANUPS.'")');
        $actualColumns = array_map(fn (object $column): array => [
            strtolower((string) $column->name), strtolower((string) $column->type),
            (int) $column->notnull,
            $column->dflt_value === null ? null : strtolower(trim((string) $column->dflt_value, "'\"")),
            (int) $column->pk,
        ], $columns);
        $expectedColumns = [
            ['id', 'integer', 1, null, 1],
            ['disk', 'varchar', 1, null, 0],
            ['relative_path', 'varchar(255)', 1, null, 0],
            ['status', 'varchar', 1, 'pending', 0],
            ['attempt_count', 'integer', 1, '0', 0],
            ['next_attempt_at', 'datetime', 1, null, 0],
            ['last_error_code', 'varchar', 0, null, 0],
            ['completed_at', 'datetime', 0, null, 0],
            ['created_at', 'datetime', 0, null, 0],
            ['updated_at', 'datetime', 0, null, 0],
            ['lease_token', 'varchar', 0, null, 0],
            ['lease_expires_at', 'datetime', 0, null, 0],
            ['deletion_run_id', 'integer', 1, null, 0],
        ];

        $indexes = collect(Schema::getIndexes(self::CLEANUPS))->mapWithKeys(
            fn (array $index): array => [strtolower($index['name']) => [
                array_map('strtolower', $index['columns']), (bool) $index['unique'],
            ]],
        )->all();
        $expectedIndexes = [
            'account_deletion_file_cleanups_disk_path_unique' => [['disk', 'relative_path'], true],
            'account_deletion_file_cleanups_retry_index' => [['status', 'next_attempt_at'], false],
            'account_deletion_file_cleanups_run_index' => [['deletion_run_id'], false],
            'primary' => [['id'], true],
        ];
        ksort($indexes);
        ksort($expectedIndexes);

        if ($actualColumns !== $expectedColumns || $indexes !== $expectedIndexes) {
            throw new RuntimeException('Invalid SQLite cleanup schema; refusing to rebuild an unrecognized table.');
        }

        $expectedChecks = [
            '"disk" IN (\'profile_photos\', \'identity_documents\')',
            '"status" IN (\'pending\', \'processing\', \'completed\', \'failed\')',
            '"last_error_code" IN (\'invalid_disk\', \'invalid_path\', \'storage_unavailable\', \'delete_failed\')',
        ];
        $this->assertSqliteCheckConstraints(self::CLEANUPS, $expectedChecks);

        $this->assertForeignKeysMatch(self::CLEANUPS, [
            'account_deletion_file_cleanups_run_foreign' => [
                ['deletion_run_id'], self::RUNS, ['id'], 'restrict', 'restrict',
            ],
        ]);
    }

    private function assertSqliteRunsSchemaIsExpected(): void
    {
        $expectedColumns = [
            ['id', 'integer', 1, null, 1],
            ['user_id', 'integer', 0, null, 0],
            ['status', 'varchar', 1, null, 0],
            ['cleanup_tasks_remaining', 'integer', 1, '0', 0],
            ['attempt_count', 'integer', 1, '0', 0],
            ['next_attempt_at', 'datetime', 0, null, 0],
            ['last_error_code', 'varchar', 0, null, 0],
            ['relational_deleted_at', 'datetime', 0, null, 0],
            ['completed_at', 'datetime', 0, null, 0],
            ['expires_at', 'datetime', 0, null, 0],
            ['created_at', 'datetime', 0, null, 0],
            ['updated_at', 'datetime', 0, null, 0],
        ];
        $columns = DB::select('pragma table_info("'.self::RUNS.'")');
        $actualColumns = array_map(fn (object $column): array => [
            strtolower((string) $column->name),
            strtolower((string) $column->type),
            (int) $column->notnull,
            $column->dflt_value === null ? null : strtolower(trim((string) $column->dflt_value, "'\"")),
            (int) $column->pk,
        ], $columns);

        $indexes = collect(Schema::getIndexes(self::RUNS))->mapWithKeys(
            fn (array $index): array => [strtolower($index['name']) => [
                array_map('strtolower', $index['columns']), (bool) $index['unique'],
            ]],
        )->all();
        $expectedIndexes = [
            'account_deletion_runs_user_id_unique' => [['user_id'], true],
            'account_deletion_runs_status_retry_index' => [['status', 'next_attempt_at'], false],
            'account_deletion_runs_expiry_index' => [['expires_at'], false],
            'primary' => [['id'], true],
        ];
        ksort($indexes);
        ksort($expectedIndexes);

        if ($actualColumns !== $expectedColumns || $indexes !== $expectedIndexes) {
            throw new RuntimeException('Invalid SQLite runs schema; refusing to drop an unrecognized table.');
        }

        $this->assertSqliteCheckConstraints(self::RUNS, [
            '"status" IN (\'requested\', \'relational_pending\', \'cleanup_pending\', \'manual_review\', \'completed\')',
        ]);

        $this->assertForeignKeysMatch(self::RUNS, [
            'account_deletion_runs_user_id_foreign' => [
                ['user_id'], 'users', ['id'], 'set null', 'restrict',
            ],
        ]);
    }

    private function assertSqliteCheckConstraints(string $table, array $expectedExpressions): void
    {
        $definition = DB::selectOne(
            "select sql from sqlite_master where type = 'table' and name = ?",
            [$table],
        );

        if ($definition === null || ! is_string($definition->sql)) {
            throw new RuntimeException("Invalid SQLite schema: table definition for [{$table}] is unavailable.");
        }

        $actual = $this->extractSqliteCheckExpressions($definition->sql);
        $expected = array_map(fn (string $expression): string => $this->normalizeSqliteExpression($expression), $expectedExpressions);
        sort($actual);
        sort($expected);

        if ($actual !== $expected) {
            throw new RuntimeException("Invalid SQLite schema: unexpected CHECK constraints on [{$table}].");
        }
    }

    private function extractSqliteCheckExpressions(string $sql): array
    {
        $checks = [];
        $length = strlen($sql);
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($quote !== null) {
                if ($char === $quote) {
                    if ($i + 1 < $length && $sql[$i + 1] === $quote && $quote !== ']') {
                        $i++;
                    } else {
                        $quote = null;
                    }
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`' || $char === '[') {
                $quote = $char === '[' ? ']' : $char;
                continue;
            }

            if (strncasecmp(substr($sql, $i, 5), 'check', 5) !== 0
                || ($i > 0 && preg_match('/[A-Za-z0-9_]/', $sql[$i - 1]) === 1)
                || ($i + 5 < $length && preg_match('/[A-Za-z0-9_]/', $sql[$i + 5]) === 1)) {
                continue;
            }

            $open = $i + 5;
            while ($open < $length && ctype_space($sql[$open])) {
                $open++;
            }

            if ($open >= $length || $sql[$open] !== '(') {
                continue;
            }

            $depth = 0;
            $innerQuote = null;
            for ($j = $open; $j < $length; $j++) {
                $current = $sql[$j];

                if ($innerQuote !== null) {
                    if ($current === $innerQuote) {
                        if ($j + 1 < $length && $sql[$j + 1] === $innerQuote && $innerQuote !== ']') {
                            $j++;
                        } else {
                            $innerQuote = null;
                        }
                    }
                    continue;
                }

                if ($current === "'" || $current === '"' || $current === '`' || $current === '[') {
                    $innerQuote = $current === '[' ? ']' : $current;
                } elseif ($current === '(') {
                    $depth++;
                } elseif ($current === ')' && --$depth === 0) {
                    $checks[] = $this->normalizeSqliteExpression(substr($sql, $open, $j - $open + 1));
                    $i = $j;
                    break;
                }
            }
        }

        return $checks;
    }

    private function normalizeSqliteExpression(string $expression): string
    {
        $expression = $this->stripSqliteOuterParentheses(trim($expression));

        preg_match_all(
            '/\s+|\'(?:\'\'|[^\'])*\'|"(?:""|[^"])*"|`(?:``|[^`])*`|\[(?:\]\]|[^\]])*\]|[A-Za-z_][A-Za-z0-9_]*|[0-9]+(?:\.[0-9]+)?|./s',
            $expression,
            $matches,
        );

        $tokens = [];
        foreach ($matches[0] as $token) {
            if (ctype_space($token)) {
                continue;
            }

            if ($token[0] === "'") {
                $tokens[] = 'S:'.$token;
            } elseif ($token[0] === '"' || $token[0] === '`' || $token[0] === '[') {
                $identifier = substr($token, 1, -1);
                $closing = $token[0] === '[' ? ']' : $token[0];
                $tokens[] = 'I:'.strtolower(str_replace($closing.$closing, $closing, $identifier));
            } elseif (preg_match('/^[A-Za-z_]/', $token) === 1) {
                $tokens[] = 'I:'.strtolower($token);
            } else {
                $tokens[] = 'P:'.$token;
            }
        }

        return implode("\x1F", $tokens);
    }

    private function stripSqliteOuterParentheses(string $expression): string
    {
        while (strlen($expression) >= 2 && $expression[0] === '(') {
            $depth = 0;
            $quote = null;
            $closesAtEnd = false;
            $length = strlen($expression);

            for ($i = 0; $i < $length; $i++) {
                $char = $expression[$i];

                if ($quote !== null) {
                    if ($char === $quote) {
                        if ($i + 1 < $length && $expression[$i + 1] === $quote && $quote !== ']') {
                            $i++;
                        } else {
                            $quote = null;
                        }
                    }
                    continue;
                }

                if ($char === "'" || $char === '"' || $char === '`' || $char === '[') {
                    $quote = $char === '[' ? ']' : $char;
                } elseif ($char === '(') {
                    $depth++;
                } elseif ($char === ')') {
                    $depth--;
                    if ($depth < 0) {
                        return $expression;
                    }
                    if ($depth === 0) {
                        $closesAtEnd = $i === $length - 1;
                        break;
                    }
                }
            }

            if (! $closesAtEnd || $depth !== 0 || $quote !== null) {
                break;
            }

            $expression = trim(substr($expression, 1, -1));
        }

        return $expression;
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported database driver for account deletion runs.');
        }

        if ($driver !== 'sqlite') {
            $this->downMariaDb();

            return;
        }

        DB::transaction(function (): void {
            if (! Schema::hasTable(self::RUNS) || ! Schema::hasTable(self::CLEANUPS)) {
                throw new RuntimeException('The account deletion tables are not in the expected state.');
            }

            $this->assertSqliteCleanupSchemaIsComplete();
            $this->assertSqliteRunsSchemaIsExpected();
            $this->assertCleanupTableIsEmpty();

            if (DB::table(self::RUNS)->exists()) {
                throw new RuntimeException('Account deletion runs exist; refusing to discard run records.');
            }

            $this->rebuildSqliteCleanupTable(includeRunAndLeaseColumns: false);
            Schema::drop(self::RUNS);
        });
    }

    /**
     * Resume only schema states produced by this migration. MariaDB commits each DDL
     * statement independently, so every step is inspected again before it is added.
     */
    private function upMariaDb(): void
    {
        $state = $this->classifyMariaDbSchema();

        if ($state === 'complete') {
            return;
        }

        // MariaDB implicitly commits DDL, so this migration cannot retain a write
        // lock across its phases. Require GLOBAL read_only and operationally pause
        // all cleanup producers/workers, including privileged sessions that bypass
        // read_only, for the full migration window.
        $this->assertMariaDbWritersQuiesced();

        if ($state === 'pristine') {
            if (DB::table(self::CLEANUPS)->exists()) {
                throw new RuntimeException(
                    'Cannot add the required cleanup run link while cleanup tasks exist; no backfill was approved.',
                );
            }

            $this->assertTableEngine(self::CLEANUPS);
            $this->assertTableEngine('users');
            $this->assertUserIdColumn();
            $this->assertForeignKeyNameAvailable('account_deletion_runs_user_id_foreign');
            $this->assertForeignKeyNameAvailable('account_deletion_file_cleanups_run_foreign');

            Schema::create(self::RUNS, function (Blueprint $table): void {
                $this->defineRunsTable($table);
            });

            $state = $this->classifyMariaDbSchema();
        }

        if ($state !== 'partial') {
            throw new RuntimeException('The MariaDB account deletion schema is not resumable.');
        }

        $this->assertTableEngine(self::CLEANUPS);
        $this->assertTableEngine(self::RUNS);

        foreach (['lease_token', 'lease_expires_at'] as $column) {
            if (! Schema::hasColumn(self::CLEANUPS, $column)) {
                $this->assertMariaDbPartialStateIsStillValid();

                Schema::table(self::CLEANUPS, function (Blueprint $table) use ($column): void {
                    if ($column === 'lease_token') {
                        $table->uuid('lease_token')->nullable();
                    } else {
                        $table->timestamp('lease_expires_at')->nullable();
                    }
                });

                if ($this->classifyMariaDbSchema() !== 'partial') {
                    throw new RuntimeException('Unexpected MariaDB schema after adding a cleanup lease column.');
                }
            }
        }

        if (! Schema::hasColumn(self::CLEANUPS, 'deletion_run_id')) {
            if (DB::table(self::CLEANUPS)->exists()) {
                throw new RuntimeException(
                    'Cannot add deletion_run_id while cleanup tasks exist; refusing to backfill or alter data.',
                );
            }

            $this->assertMariaDbPartialStateIsStillValid();

            Schema::table(self::CLEANUPS, function (Blueprint $table): void {
                $table->unsignedBigInteger('deletion_run_id');
            });

            if ($this->classifyMariaDbSchema() !== 'partial') {
                throw new RuntimeException('Unexpected MariaDB schema after adding deletion_run_id.');
            }
        }

        if (! $this->hasExpectedIndex(
            self::CLEANUPS,
            'account_deletion_file_cleanups_run_index',
            ['deletion_run_id'],
            unique: false,
        )) {
            $this->assertMariaDbPartialStateIsStillValid();

            Schema::table(self::CLEANUPS, function (Blueprint $table): void {
                $table->index('deletion_run_id', 'account_deletion_file_cleanups_run_index');
            });

            if ($this->classifyMariaDbSchema() !== 'partial') {
                throw new RuntimeException('Unexpected MariaDB schema after adding the cleanup run index.');
            }
        }

        if (! $this->hasExpectedForeignKey(
            self::CLEANUPS,
            'account_deletion_file_cleanups_run_foreign',
            ['deletion_run_id'],
            self::RUNS,
            ['id'],
            'restrict',
            'restrict',
        )) {
            $this->assertMariaDbPartialStateIsStillValid();
            $this->assertForeignKeyNameAvailable('account_deletion_file_cleanups_run_foreign');
            $this->assertCleanupRunReferencesAreValid();

            Schema::table(self::CLEANUPS, function (Blueprint $table): void {
                $table->foreign(
                    'deletion_run_id',
                    'account_deletion_file_cleanups_run_foreign',
                )->references('id')->on(self::RUNS)->restrictOnDelete()->restrictOnUpdate();
            });
            if ($this->classifyMariaDbSchema() !== 'complete') {
                throw new RuntimeException('Unexpected MariaDB schema after adding the cleanup run foreign key.');
            }
        }

        if ($this->classifyMariaDbSchema() !== 'complete') {
            throw new RuntimeException('The MariaDB account deletion schema remains incomplete after retry.');
        }
    }

    private function downMariaDb(): void
    {
        $state = $this->classifyMariaDbSchema();

        if ($state === 'pristine') {
            return;
        }

        // GLOBAL read_only blocks ordinary writers only. Operators must stop every
        // cleanup producer/worker, including privileged writers, for the rollback.
        $this->assertMariaDbWritersQuiesced();

        if (DB::table(self::CLEANUPS)->exists()
            || (Schema::hasTable(self::RUNS) && DB::table(self::RUNS)->exists())) {
            throw new RuntimeException('Cannot roll back account deletion schema while its records exist.');
        }

        if ($state !== 'partial' && $state !== 'complete') {
            throw new RuntimeException('The MariaDB account deletion schema is not safe to roll back.');
        }

        if ($this->hasExpectedForeignKey(
            self::CLEANUPS,
            'account_deletion_file_cleanups_run_foreign',
            ['deletion_run_id'],
            self::RUNS,
            ['id'],
            'restrict',
            'restrict',
        )) {
            $this->assertMariaDbWritersQuiesced();
            Schema::table(self::CLEANUPS, function (Blueprint $table): void {
                $table->dropForeign('account_deletion_file_cleanups_run_foreign');
            });
            $this->assertMariaDbRollbackState(['partial']);
        }

        if ($this->hasExpectedIndex(
            self::CLEANUPS,
            'account_deletion_file_cleanups_run_index',
            ['deletion_run_id'],
            unique: false,
        )) {
            $this->assertMariaDbWritersQuiesced();
            Schema::table(self::CLEANUPS, function (Blueprint $table): void {
                $table->dropIndex('account_deletion_file_cleanups_run_index');
            });
            $this->assertMariaDbRollbackState(['partial']);
        }

        foreach (['deletion_run_id', 'lease_expires_at', 'lease_token'] as $column) {
            if (Schema::hasColumn(self::CLEANUPS, $column)) {
                $this->assertMariaDbRollbackState(['partial']);
                $this->assertMariaDbWritersQuiesced();
                Schema::table(self::CLEANUPS, function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
                $this->assertMariaDbRollbackState(['partial']);
            }
        }

        if (Schema::hasTable(self::RUNS)) {
            $this->assertMariaDbRollbackState(['partial']);
            $this->assertMariaDbWritersQuiesced();
            Schema::drop(self::RUNS);
            $this->assertMariaDbRollbackState(['pristine']);
        }
    }

    private function classifyMariaDbSchema(): string
    {
        if (! Schema::hasTable(self::CLEANUPS)) {
            throw new RuntimeException('The account deletion cleanup table is missing.');
        }

        $runsExist = Schema::hasTable(self::RUNS);
        $cleanupColumns = array_column(Schema::getColumns(self::CLEANUPS), 'name');
        $newOutboxColumns = ['lease_token', 'lease_expires_at', 'deletion_run_id'];
        $presentOutboxColumns = array_values(array_intersect($newOutboxColumns, $cleanupColumns));
        $runIndexPresent = $this->hasIndexNamed(
            self::CLEANUPS,
            'account_deletion_file_cleanups_run_index',
        );
        $runForeignKeyPresent = $this->hasForeignKeyNamed(
            self::CLEANUPS,
            'account_deletion_file_cleanups_run_foreign',
        );

        if (! $runsExist && ($presentOutboxColumns !== [] || $runIndexPresent || $runForeignKeyPresent)) {
            throw new RuntimeException(
                'Invalid MariaDB schema: outbox changes exist without the account deletion runs table.',
            );
        }

        $this->assertCleanupTableDefinition($presentOutboxColumns, $runsExist);

        if (! $runsExist) {
            return 'pristine';
        }

        $this->assertRunsTableDefinition();
        $this->assertTableEngine('users');
        $this->assertUserIdColumn();

        if (in_array('deletion_run_id', $presentOutboxColumns, true)) {
            $this->assertCleanupRunReferencesAreValid();
        } elseif (DB::table(self::CLEANUPS)->exists()) {
            throw new RuntimeException(
                'Invalid MariaDB partial schema: cleanup tasks exist but have no deletion_run_id; refusing to backfill.',
            );
        }

        $allOutboxPartsPresent = count($presentOutboxColumns) === count($newOutboxColumns)
            && $runIndexPresent
            && $runForeignKeyPresent;

        if ($allOutboxPartsPresent) {
            $this->assertExpectedForeignKey(
                self::CLEANUPS,
                'account_deletion_file_cleanups_run_foreign',
                ['deletion_run_id'],
                self::RUNS,
                ['id'],
                'restrict',
                'restrict',
            );

            return 'complete';
        }

        if ($runIndexPresent && ! in_array('deletion_run_id', $presentOutboxColumns, true)) {
            throw new RuntimeException('Invalid MariaDB schema: cleanup run index has no matching column.');
        }

        if ($runForeignKeyPresent && ! in_array('deletion_run_id', $presentOutboxColumns, true)) {
            throw new RuntimeException('Invalid MariaDB schema: cleanup run FK has no matching column.');
        }

        if (! $runForeignKeyPresent) {
            $this->assertForeignKeyNameAvailable('account_deletion_file_cleanups_run_foreign');
        }

        if (! $this->hasExpectedForeignKey(
            self::RUNS,
            'account_deletion_runs_user_id_foreign',
            ['user_id'],
            'users',
            ['id'],
            'set null',
            'restrict',
        )) {
            throw new RuntimeException('Invalid MariaDB schema: the runs-to-users FK is missing or incompatible.');
        }

        return 'partial';
    }

    private function assertCleanupTableDefinition(array $presentNewColumns, bool $runsExist): void
    {
        $expected = $this->cleanupColumnDefinitions();

        foreach ($presentNewColumns as $column) {
            $expected[$column] = match ($column) {
                'lease_token' => ['char(36)', true, null, false],
                'lease_expires_at' => ['timestamp', true, null, false],
                'deletion_run_id' => ['bigint unsigned', false, null, false],
            };
        }

        $this->assertColumnsMatch(self::CLEANUPS, $expected);

        $expectedIndexes = [
            'primary' => [['id'], true, true],
            'account_deletion_file_cleanups_disk_path_unique' => [['disk', 'relative_path'], true, false],
            'account_deletion_file_cleanups_retry_index' => [['status', 'next_attempt_at'], false, false],
        ];

        if (in_array('deletion_run_id', $presentNewColumns, true)
            && $this->hasIndexNamed(self::CLEANUPS, 'account_deletion_file_cleanups_run_index')) {
            $expectedIndexes['account_deletion_file_cleanups_run_index'] = [['deletion_run_id'], false, false];
        }

        $this->assertIndexesMatch(self::CLEANUPS, $expectedIndexes);

        $expectedForeignKeys = [];

        if ($runsExist && in_array('deletion_run_id', $presentNewColumns, true)
            && $this->hasForeignKeyNamed(self::CLEANUPS, 'account_deletion_file_cleanups_run_foreign')) {
            $expectedForeignKeys['account_deletion_file_cleanups_run_foreign'] = [
                ['deletion_run_id'], self::RUNS, ['id'], 'restrict', 'restrict',
            ];
        }

        $this->assertForeignKeysMatch(self::CLEANUPS, $expectedForeignKeys);
    }

    private function assertRunsTableDefinition(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null, true],
            'user_id' => ['bigint unsigned', true, null, false],
            'status' => ["enum('requested','relational_pending','cleanup_pending','manual_review','completed')", false, null, false],
            'cleanup_tasks_remaining' => ['int unsigned', false, '0', false],
            'attempt_count' => ['int unsigned', false, '0', false],
            'next_attempt_at' => ['timestamp', true, null, false],
            'last_error_code' => ['varchar(50)', true, null, false],
            'relational_deleted_at' => ['timestamp', true, null, false],
            'completed_at' => ['timestamp', true, null, false],
            'expires_at' => ['timestamp', true, null, false],
            'created_at' => ['timestamp', true, null, false],
            'updated_at' => ['timestamp', true, null, false],
        ];

        $this->assertColumnsMatch(self::RUNS, $expected);
        $this->assertIndexesMatch(self::RUNS, [
            'primary' => [['id'], true, true],
            'account_deletion_runs_user_id_unique' => [['user_id'], true, false],
            'account_deletion_runs_status_retry_index' => [['status', 'next_attempt_at'], false, false],
            'account_deletion_runs_expiry_index' => [['expires_at'], false, false],
        ]);
        $this->assertForeignKeysMatch(self::RUNS, [
            'account_deletion_runs_user_id_foreign' => [['user_id'], 'users', ['id'], 'set null', 'restrict'],
        ]);
    }

    private function cleanupColumnDefinitions(): array
    {
        return [
            'id' => ['bigint unsigned', false, null, true],
            'disk' => ["enum('profile_photos','identity_documents')", false, null, false],
            'relative_path' => ['varchar(255)', false, null, false],
            'status' => ["enum('pending','processing','completed','failed')", false, 'pending', false],
            'attempt_count' => ['int unsigned', false, '0', false],
            'next_attempt_at' => ['datetime', false, null, false],
            'last_error_code' => ["enum('invalid_disk','invalid_path','storage_unavailable','delete_failed')", true, null, false],
            'completed_at' => ['timestamp', true, null, false],
            'created_at' => ['timestamp', true, null, false],
            'updated_at' => ['timestamp', true, null, false],
        ];
    }

    private function assertColumnsMatch(string $table, array $expected): void
    {
        $actual = collect(Schema::getColumns($table))->keyBy('name');

        if ($actual->keys()->sort()->values()->all() !== collect(array_keys($expected))->sort()->values()->all()) {
            throw new RuntimeException("Invalid MariaDB schema: unexpected columns in [{$table}].");
        }

        foreach ($expected as $name => [$type, $nullable, $default, $autoIncrement]) {
            $column = $actual->get($name);
            $actualDefault = $column['default'];

            if ((bool) $column['nullable']
                && $default === null
                && is_string($actualDefault)
                && strtoupper(trim($actualDefault)) === 'NULL') {
                $actualDefault = null;
            }

            if ($this->normalizeType($column['type']) !== $this->normalizeType($type)
                || (bool) $column['nullable'] !== $nullable
                || $this->normalizeDefault($actualDefault) !== $this->normalizeDefault($default)
                || (bool) ($column['auto_increment'] ?? false) !== $autoIncrement) {
                throw new RuntimeException("Invalid MariaDB schema: incompatible column [{$table}.{$name}].");
            }
        }
    }

    private function assertIndexesMatch(string $table, array $expected): void
    {
        $actual = collect(Schema::getIndexes($table))->keyBy(fn (array $index): string => strtolower($index['name']));
        $expectedNames = array_map('strtolower', array_keys($expected));

        if ($actual->keys()->sort()->values()->all() !== collect($expectedNames)->sort()->values()->all()) {
            throw new RuntimeException("Invalid MariaDB schema: unexpected indexes in [{$table}].");
        }

        foreach ($expected as $name => [$columns, $unique, $primary]) {
            $index = $actual->get(strtolower($name));

            if ($index['columns'] !== $columns
                || (bool) $index['unique'] !== $unique
                || (bool) $index['primary'] !== $primary) {
                throw new RuntimeException("Invalid MariaDB schema: incompatible index [{$table}.{$name}].");
            }
        }
    }

    private function assertForeignKeysMatch(string $table, array $expected): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $actual = collect(Schema::getForeignKeys($table))->map(
                fn (array $foreignKey): array => [
                    $foreignKey['columns'],
                    strtolower($foreignKey['foreign_table']),
                    $foreignKey['foreign_columns'],
                    strtolower((string) $foreignKey['on_delete']),
                    strtolower((string) $foreignKey['on_update']),
                ],
            )->all();
            $expectedDefinitions = collect($expected)->map(
                fn (array $foreignKey): array => [
                    $foreignKey[0],
                    strtolower($foreignKey[1]),
                    $foreignKey[2],
                    strtolower($foreignKey[3]),
                    strtolower($foreignKey[4]),
                ],
            )->all();
            sort($actual);
            sort($expectedDefinitions);

            if ($actual !== $expectedDefinitions) {
                throw new RuntimeException("Invalid SQLite schema: incompatible foreign keys in [{$table}].");
            }

            return;
        }

        $actual = collect(Schema::getForeignKeys($table))->keyBy(fn (array $foreignKey): string => strtolower($foreignKey['name']));
        $expectedNames = array_map('strtolower', array_keys($expected));

        if ($actual->keys()->sort()->values()->all() !== collect($expectedNames)->sort()->values()->all()) {
            throw new RuntimeException("Invalid MariaDB schema: unexpected foreign keys in [{$table}].");
        }

        foreach ($expected as $name => [$columns, $foreignTable, $foreignColumns, $onDelete, $onUpdate]) {
            $foreignKey = $actual->get(strtolower($name));

            if ($foreignKey['columns'] !== $columns
                || strtolower($foreignKey['foreign_table']) !== strtolower($foreignTable)
                || $foreignKey['foreign_columns'] !== $foreignColumns
                || strtolower((string) $foreignKey['on_delete']) !== strtolower($onDelete)
                || strtolower((string) $foreignKey['on_update']) !== strtolower($onUpdate)) {
                throw new RuntimeException("Invalid MariaDB schema: incompatible foreign key [{$table}.{$name}].");
            }
        }
    }

    private function hasIndexNamed(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(
            fn (array $index): bool => strtolower($index['name']) === strtolower($name),
        );
    }

    private function hasExpectedIndex(string $table, string $name, array $columns, bool $unique): bool
    {
        $index = collect(Schema::getIndexes($table))->first(
            fn (array $candidate): bool => strtolower($candidate['name']) === strtolower($name),
        );

        if ($index === null) {
            return false;
        }

        if ($index['columns'] !== $columns || (bool) $index['unique'] !== $unique) {
            throw new RuntimeException("Invalid MariaDB schema: incompatible index [{$table}.{$name}].");
        }

        return true;
    }

    private function hasForeignKeyNamed(string $table, string $name): bool
    {
        return collect(Schema::getForeignKeys($table))->contains(
            fn (array $foreignKey): bool => strtolower((string) $foreignKey['name']) === strtolower($name),
        );
    }

    private function hasExpectedForeignKey(
        string $table,
        string $name,
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $onDelete,
        string $onUpdate,
    ): bool {
        $foreignKey = collect(Schema::getForeignKeys($table))->first(
            fn (array $candidate): bool => strtolower((string) $candidate['name']) === strtolower($name),
        );

        if ($foreignKey === null) {
            return false;
        }

        if ($foreignKey['columns'] !== $columns
            || strtolower($foreignKey['foreign_table']) !== strtolower($foreignTable)
            || $foreignKey['foreign_columns'] !== $foreignColumns
            || strtolower((string) $foreignKey['on_delete']) !== strtolower($onDelete)
            || strtolower((string) $foreignKey['on_update']) !== strtolower($onUpdate)) {
            throw new RuntimeException("Invalid MariaDB schema: incompatible foreign key [{$table}.{$name}].");
        }

        return true;
    }

    private function assertExpectedForeignKey(
        string $table,
        string $name,
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $onDelete,
        string $onUpdate,
    ): void {
        if (! $this->hasExpectedForeignKey($table, $name, $columns, $foreignTable, $foreignColumns, $onDelete, $onUpdate)) {
            throw new RuntimeException("Invalid MariaDB schema: required foreign key [{$table}.{$name}] is missing.");
        }
    }

    private function assertMariaDbPartialStateIsStillValid(): void
    {
        $this->assertMariaDbWritersQuiesced();
        if ($this->classifyMariaDbSchema() !== 'partial') {
            throw new RuntimeException('MariaDB schema changed unexpectedly while resuming the migration.');
        }
    }

    private function assertMariaDbRollbackState(array $allowed): void
    {
        $state = $this->classifyMariaDbSchema();

        if (! in_array($state, $allowed, true)) {
            throw new RuntimeException('MariaDB schema changed unexpectedly while rolling back the migration.');
        }
    }

    private function assertMariaDbWritersQuiesced(): void
    {
        $row = DB::selectOne('select @@global.read_only as migration_read_only');

        if (! $row || ! (bool) $row->migration_read_only) {
            throw new RuntimeException(
                'Fail-closed: set MariaDB GLOBAL read_only=ON and pause all cleanup producers/workers. '
                .'Privileged writers bypass read_only and must remain quiesced until migration completes.',
            );
        }
    }

    private function assertTableEngine(string $table): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        $tableInfo = collect(Schema::connection($connection->getName())->getTables($database))->first(
            fn (array $item): bool => strtolower((string) $item['name']) === strtolower($table)
                && strtolower((string) ($item['schema'] ?? '')) === strtolower($database),
        );

        if ($tableInfo === null || strtolower((string) $tableInfo['engine']) !== 'innodb') {
            throw new RuntimeException("Invalid MariaDB schema: [{$table}] must use InnoDB.");
        }
    }

    private function assertUserIdColumn(): void
    {
        if (! Schema::hasTable('users')) {
            throw new RuntimeException('The users table must exist before account deletion runs.');
        }

        $id = collect(Schema::getColumns('users'))->firstWhere('name', 'id');

        if ($id === null || $this->normalizeType($id['type']) !== 'bigintunsigned' || ! $id['auto_increment']) {
            throw new RuntimeException('Invalid MariaDB schema: users.id must be an auto-increment unsigned BIGINT.');
        }
    }

    private function assertForeignKeyNameAvailable(string $name): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        $schema = Schema::connection($connection->getName());

        foreach ($schema->getTables($database) as $table) {
            if (strtolower((string) ($table['schema'] ?? '')) !== strtolower($database)) {
                continue;
            }

            foreach ($schema->getForeignKeys($database.'.'.$table['name']) as $foreignKey) {
                if (strtolower((string) $foreignKey['name']) === strtolower($name)) {
                    throw new RuntimeException("Invalid MariaDB schema: foreign key name [{$name}] is already in use.");
                }
            }
        }
    }

    private function assertCleanupRunReferencesAreValid(): void
    {
        if (DB::table(self::CLEANUPS)->whereNull('deletion_run_id')->exists()) {
            throw new RuntimeException('Invalid MariaDB schema: cleanup tasks have no deletion run.');
        }

        $hasOrphan = DB::table(self::CLEANUPS.' as cleanup')
            ->leftJoin(self::RUNS.' as run', 'run.id', '=', 'cleanup.deletion_run_id')
            ->whereNull('run.id')
            ->exists();

        if ($hasOrphan) {
            throw new RuntimeException('Invalid MariaDB schema: cleanup tasks reference a missing deletion run.');
        }
    }

    private function normalizeType(string $type): string
    {
        $normalized = strtolower(preg_replace('/\s+/', '', $type) ?? $type);

        return preg_replace('/\b(tinyint|smallint|mediumint|int|integer|bigint)\(\d+\)/', '$1', $normalized) ?? $normalized;
    }

    private function normalizeDefault(mixed $default): ?string
    {
        if ($default === null) {
            return null;
        }

        return strtolower(trim((string) $default, "'\"`"));
    }

    private function defineRunsTable(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('user_id')
            ->nullable()
            ->unique('account_deletion_runs_user_id_unique')
            ->constrained('users', 'id', 'account_deletion_runs_user_id_foreign')
            ->nullOnDelete()
            ->restrictOnUpdate();
        $table->enum('status', [
            'requested',
            'relational_pending',
            'cleanup_pending',
            'manual_review',
            'completed',
        ]);
        $table->unsignedInteger('cleanup_tasks_remaining')->default(0);
        $table->unsignedInteger('attempt_count')->default(0);
        $table->timestamp('next_attempt_at')->nullable();
        $table->string('last_error_code', 50)->nullable();
        $table->timestamp('relational_deleted_at')->nullable();
        $table->timestamp('completed_at')->nullable();
        $table->timestamp('expires_at')->nullable();
        $table->timestamps();

        $table->index(['status', 'next_attempt_at'], 'account_deletion_runs_status_retry_index');
        $table->index('expires_at', 'account_deletion_runs_expiry_index');
    }

    private function assertCleanupTableIsEmpty(): void
    {
        if (DB::table(self::CLEANUPS)->exists()) {
            throw new RuntimeException(
                'Cleanup tasks already exist; refusing to add a required run link without an approved backfill.',
            );
        }
    }

    private function rebuildSqliteCleanupTable(bool $includeRunAndLeaseColumns): void
    {
        $temporaryTable = 'account_deletion_file_cleanups_migration_tmp';

        if (Schema::hasTable($temporaryTable)) {
            throw new RuntimeException('A temporary cleanup table already exists; manual review is required.');
        }

        $extraColumns = $includeRunAndLeaseColumns
            ? ', "lease_token" varchar, "lease_expires_at" datetime, "deletion_run_id" integer not null'
            : '';
        $runForeignKey = $includeRunAndLeaseColumns
            ? ', foreign key("deletion_run_id") references "account_deletion_runs"("id") on delete restrict on update restrict'
            : '';

        DB::statement(<<<SQL
            create table "{$temporaryTable}" (
                "id" integer primary key autoincrement not null,
                "disk" varchar check ("disk" in ('profile_photos', 'identity_documents')) not null,
                "relative_path" varchar(255) not null,
                "status" varchar check ("status" in ('pending', 'processing', 'completed', 'failed')) not null default 'pending',
                "attempt_count" integer not null default 0,
                "next_attempt_at" datetime not null,
                "last_error_code" varchar check ("last_error_code" in ('invalid_disk', 'invalid_path', 'storage_unavailable', 'delete_failed')),
                "completed_at" datetime,
                "created_at" datetime,
                "updated_at" datetime{$extraColumns}{$runForeignKey}
            )
            SQL);

        // The table was verified empty before this rebuild, so there are no legacy rows to backfill.
        Schema::drop(self::CLEANUPS);
        Schema::rename($temporaryTable, self::CLEANUPS);

        DB::statement(
            'create unique index "account_deletion_file_cleanups_disk_path_unique" '
            .'on "account_deletion_file_cleanups" ("disk", "relative_path")',
        );
        DB::statement(
            'create index "account_deletion_file_cleanups_retry_index" '
            .'on "account_deletion_file_cleanups" ("status", "next_attempt_at")',
        );

        if ($includeRunAndLeaseColumns) {
            DB::statement(
                'create index "account_deletion_file_cleanups_run_index" '
                .'on "account_deletion_file_cleanups" ("deletion_run_id")',
            );
        }
    }
};
