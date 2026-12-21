<?php

namespace Tests\Unit;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class AccountDeletionRunMariaDbRetryTest extends TestCase
{
    private mixed $originalDb;

    private mixed $originalSchema;

    protected function setUp(): void
    {
        parent::setUp();

        // TestCase has already enforced the app's :memory: SQLite connection.
        $this->originalDb = DB::getFacadeRoot();
        $this->originalSchema = Schema::getFacadeRoot();
    }

    protected function tearDown(): void
    {
        DB::swap($this->originalDb);
        Schema::swap($this->originalSchema);

        parent::tearDown();
    }

    public function test_pristine_state_creates_run_schema_and_finishes_outbox_changes(): void
    {
        $schema = new AccountDeletionMigrationSchemaFake;
        $this->installFakes($schema);

        $this->migration()->up();

        $this->assertTrue($schema->runTableExists);
        $this->assertSame(1, $schema->createCalls);
        $this->assertSame(5, $schema->tableCalls);
        $this->assertTrue($schema->isComplete());
    }

    public function test_partial_state_resumes_missing_parts_without_recreating_runs(): void
    {
        $schema = new AccountDeletionMigrationSchemaFake(
            runTableExists: true,
            outboxColumns: ['lease_token'],
        );
        $this->installFakes($schema);

        $this->migration()->up();

        $this->assertSame(0, $schema->createCalls);
        $this->assertSame(4, $schema->tableCalls);
        $this->assertTrue($schema->isComplete());
    }

    public function test_complete_state_succeeds_without_issuing_ddl(): void
    {
        $schema = new AccountDeletionMigrationSchemaFake(
            runTableExists: true,
            outboxColumns: ['lease_token', 'lease_expires_at', 'deletion_run_id'],
            runIndexExists: true,
            runForeignKeyExists: true,
        );
        $this->installFakes($schema);

        $this->migration()->up();

        $this->assertSame(0, $schema->createCalls);
        $this->assertSame(0, $schema->tableCalls);
    }

    public function test_invalid_state_fails_before_any_ddl(): void
    {
        $schema = new AccountDeletionMigrationSchemaFake(
            runTableExists: false,
            outboxColumns: ['lease_token'],
        );
        $this->installFakes($schema);

        try {
            $this->migration()->up();
            $this->fail('An outbox change without the runs table must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('without the account deletion runs table', $exception->getMessage());
        }

        $this->assertSame(0, $schema->createCalls);
        $this->assertSame(0, $schema->tableCalls);
    }

    private function installFakes(AccountDeletionMigrationSchemaFake $schema): void
    {
        DB::swap(new AccountDeletionMigrationDbFake($schema));
        Schema::swap($schema);
    }

    private function migration(): object
    {
        return require database_path(
            'migrations/2026_11_14_090000_create_account_deletion_runs_and_extend_file_cleanups.php',
        );
    }
}

final class AccountDeletionMigrationDbFake
{
    public function __construct(private readonly AccountDeletionMigrationSchemaFake $schema) {}

    public function selectOne(string $query, array $bindings = [], bool $useReadPdo = true): ?object
    {
        if (strtolower(trim($query)) !== 'select @@global.read_only as migration_read_only' || $bindings !== []) {
            throw new RuntimeException('Unexpected query in account deletion migration DB fake.');
        }

        return (object) ['migration_read_only' => 1];
    }

    public function connection(?string $name = null): AccountDeletionMigrationConnectionFake
    {
        return new AccountDeletionMigrationConnectionFake($this->schema, $name ?? (string) config('database.default'));
    }

    public function table(string $table): AccountDeletionMigrationQueryFake
    {
        return new AccountDeletionMigrationQueryFake;
    }
}

final class AccountDeletionMigrationConnectionFake
{
    public function __construct(
        private readonly AccountDeletionMigrationSchemaFake $schema,
        private readonly string $name,
    ) {}

    public function getDriverName(): string
    {
        return 'mysql';
    }

    public function getDatabaseName(): string
    {
        $connection = config('database.default');

        return (string) config("database.connections.{$connection}.database");
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSchemaBuilder(): AccountDeletionMigrationSchemaFake
    {
        return $this->schema;
    }
}

final class AccountDeletionMigrationQueryFake
{
    public function whereNull(string $column): self
    {
        return $this;
    }

    public function leftJoin(string $table, string $first, string $operator, string $second): self
    {
        return $this;
    }

    public function where(string $column, mixed $operator = null, mixed $value = null): self
    {
        return $this;
    }

    public function exists(): bool
    {
        return false;
    }
}

final class AccountDeletionMigrationSchemaFake
{
    private const BASE_CLEANUP_COLUMNS = [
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

    private const RUN_COLUMNS = [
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

    public bool $runTableExists;

    public int $createCalls = 0;

    public int $tableCalls = 0;

    private array $outboxColumns;

    private bool $runIndexExists;

    private bool $runForeignKeyExists;

    public function __construct(
        bool $runTableExists = false,
        array $outboxColumns = [],
        bool $runIndexExists = false,
        bool $runForeignKeyExists = false,
    ) {
        $this->runTableExists = $runTableExists;
        $this->outboxColumns = array_fill_keys($outboxColumns, true);
        $this->runIndexExists = $runIndexExists;
        $this->runForeignKeyExists = $runForeignKeyExists;
    }

    public function hasTable(string $table): bool
    {
        return match ($table) {
            'users', 'account_deletion_file_cleanups' => true,
            'account_deletion_runs' => $this->runTableExists,
            default => false,
        };
    }

    public function hasColumn(string $table, string $column): bool
    {
        return isset($this->getColumnMap($table)[$column]);
    }

    public function getColumns(string $table): array
    {
        return array_map(
            fn (string $name, array $definition): array => [
                'name' => $name,
                'type' => $definition[0],
                'nullable' => $definition[1],
                'default' => $definition[2],
                'auto_increment' => $definition[3],
            ],
            array_keys($this->getColumnMap($table)),
            array_values($this->getColumnMap($table)),
        );
    }

    public function getIndexes(string $table): array
    {
        if ($table === 'account_deletion_runs' && $this->runTableExists) {
            return [
                $this->index('PRIMARY', ['id'], true, true),
                $this->index('account_deletion_runs_user_id_unique', ['user_id'], true),
                $this->index('account_deletion_runs_status_retry_index', ['status', 'next_attempt_at']),
                $this->index('account_deletion_runs_expiry_index', ['expires_at']),
            ];
        }

        $indexes = [
            $this->index('PRIMARY', ['id'], true, true),
            $this->index('account_deletion_file_cleanups_disk_path_unique', ['disk', 'relative_path'], true),
            $this->index('account_deletion_file_cleanups_retry_index', ['status', 'next_attempt_at']),
        ];

        if ($this->runIndexExists) {
            $indexes[] = $this->index('account_deletion_file_cleanups_run_index', ['deletion_run_id']);
        }

        return $indexes;
    }

    public function getForeignKeys(string $table): array
    {
        if ($table === 'account_deletion_runs' && $this->runTableExists) {
            return [[
                'name' => 'account_deletion_runs_user_id_foreign',
                'columns' => ['user_id'],
                'foreign_schema' => null,
                'foreign_table' => 'users',
                'foreign_columns' => ['id'],
                'on_update' => 'restrict',
                'on_delete' => 'set null',
            ]];
        }

        if ($table === 'account_deletion_file_cleanups' && $this->runForeignKeyExists) {
            return [[
                'name' => 'account_deletion_file_cleanups_run_foreign',
                'columns' => ['deletion_run_id'],
                'foreign_schema' => null,
                'foreign_table' => 'account_deletion_runs',
                'foreign_columns' => ['id'],
                'on_update' => 'restrict',
                'on_delete' => 'restrict',
            ]];
        }

        return [];
    }

    public function getTables(?string $database = null): array
    {
        $tables = [
            ['name' => 'users', 'engine' => 'InnoDB'],
            ['name' => 'account_deletion_file_cleanups', 'engine' => 'InnoDB'],
        ];

        if ($this->runTableExists) {
            $tables[] = ['name' => 'account_deletion_runs', 'engine' => 'InnoDB'];
        }

        return array_map(
            static fn (array $table): array => [...$table, 'schema' => $database],
            $tables,
        );
    }

    public function create(string $table, Closure $callback): void
    {
        if ($table !== 'account_deletion_runs' || $this->runTableExists) {
            throw new RuntimeException('Unexpected create operation in MariaDB migration fake.');
        }

        $this->createCalls++;
        $this->runTableExists = true;
    }

    public function table(string $table, Closure $callback): void
    {
        if ($table !== 'account_deletion_file_cleanups') {
            throw new RuntimeException('Unexpected alter operation in MariaDB migration fake.');
        }

        $this->tableCalls++;

        if (! isset($this->outboxColumns['lease_token'])) {
            $this->outboxColumns['lease_token'] = true;
        } elseif (! isset($this->outboxColumns['lease_expires_at'])) {
            $this->outboxColumns['lease_expires_at'] = true;
        } elseif (! isset($this->outboxColumns['deletion_run_id'])) {
            $this->outboxColumns['deletion_run_id'] = true;
        } elseif (! $this->runIndexExists) {
            $this->runIndexExists = true;
        } elseif (! $this->runForeignKeyExists) {
            $this->runForeignKeyExists = true;
        }
    }

    public function isComplete(): bool
    {
        return $this->runTableExists
            && count($this->outboxColumns) === 3
            && $this->runIndexExists
            && $this->runForeignKeyExists;
    }

    private function getColumnMap(string $table): array
    {
        if ($table === 'users') {
            return ['id' => ['bigint unsigned', false, null, true]];
        }

        if ($table === 'account_deletion_runs' && $this->runTableExists) {
            return self::RUN_COLUMNS;
        }

        $columns = self::BASE_CLEANUP_COLUMNS;

        foreach (array_keys($this->outboxColumns) as $name) {
            $columns[$name] = match ($name) {
                'lease_token' => ['char(36)', true, null, false],
                'lease_expires_at' => ['timestamp', true, null, false],
                'deletion_run_id' => ['bigint unsigned', false, null, false],
            };
        }

        return $columns;
    }

    private function index(string $name, array $columns, bool $unique = false, bool $primary = false): array
    {
        return [
            'name' => $name,
            'columns' => $columns,
            'type' => 'BTREE',
            'unique' => $unique,
            'primary' => $primary,
        ];
    }
}
