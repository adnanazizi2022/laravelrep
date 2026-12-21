<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            throw new RuntimeException('Unsupported database driver for conversation constraints.');
        }

        $createdTriggers = [];

        try {
            Schema::create('conversations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('participant_low_user_id')
                    ->constrained('users')
                    ->restrictOnDelete();
                $table->foreignId('participant_high_user_id')
                    ->constrained('users')
                    ->restrictOnDelete();
                $table->timestamps();

                $table->unique(
                    ['participant_low_user_id', 'participant_high_user_id'],
                    'conversations_participant_pair_unique',
                );
                $table->index(
                    ['participant_low_user_id', 'created_at'],
                    'conversations_low_participant_created_index',
                );
                $table->index(
                    ['participant_high_user_id', 'created_at'],
                    'conversations_high_participant_created_index',
                );
            });

            if ($driver === 'sqlite') {
                DB::unprepared(<<<'SQL'
                CREATE TRIGGER conversations_participant_order_insert
                BEFORE INSERT ON conversations
                FOR EACH ROW
                WHEN NEW.participant_low_user_id >= NEW.participant_high_user_id
                BEGIN
                    SELECT RAISE(ABORT, 'conversation participant IDs must be ordered');
                END
                SQL);
                $createdTriggers[] = 'conversations_participant_order_insert';
                DB::unprepared(<<<'SQL'
                    CREATE TRIGGER conversations_participant_order_update
                    BEFORE UPDATE OF participant_low_user_id, participant_high_user_id ON conversations
                    FOR EACH ROW
                    WHEN NEW.participant_low_user_id >= NEW.participant_high_user_id
                    BEGIN
                        SELECT RAISE(ABORT, 'conversation participant IDs must be ordered');
                    END
                    SQL);
                $createdTriggers[] = 'conversations_participant_order_update';

                return;
            }

            DB::statement(
                'ALTER TABLE conversations ADD CONSTRAINT conversations_participant_order_check '
                .'CHECK (participant_low_user_id < participant_high_user_id)',
            );

            // The migration connection must have the MariaDB/MySQL TRIGGER privilege.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER conversations_participant_order_insert
                BEFORE INSERT ON conversations
                FOR EACH ROW
                BEGIN
                    IF NEW.participant_low_user_id >= NEW.participant_high_user_id THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Conversation participant IDs must be ordered';
                    END IF;
                END
                SQL);
            $createdTriggers[] = 'conversations_participant_order_insert';
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER conversations_participant_order_update
                BEFORE UPDATE ON conversations
                FOR EACH ROW
                BEGIN
                    IF NEW.participant_low_user_id >= NEW.participant_high_user_id THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Conversation participant IDs must be ordered';
                    END IF;
                END
                SQL);
            $createdTriggers[] = 'conversations_participant_order_update';
        } catch (Throwable $exception) {
            $cleanupError = null;

            foreach (array_reverse($createdTriggers) as $trigger) {
                try {
                    DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
                } catch (Throwable $error) {
                    $cleanupError ??= $error;
                }
            }

            try {
                Schema::dropIfExists('conversations');
            } catch (Throwable $error) {
                $cleanupError ??= $error;
            }

            if ($cleanupError !== null) {
                throw new RuntimeException(
                    'Conversation migration failed and cleanup was incomplete: '
                    .$cleanupError->getMessage()
                    .' Original migration error: '.$exception->getMessage(),
                    previous: $cleanupError,
                );
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS conversations_participant_order_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS conversations_participant_order_update');
        Schema::dropIfExists('conversations');
    }
};
