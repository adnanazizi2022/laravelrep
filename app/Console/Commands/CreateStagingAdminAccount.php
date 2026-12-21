<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

class CreateStagingAdminAccount extends Command
{
    private const EMAIL = 'adnanazizi2022@gmail.com';

    private const DATABASE = 'nikah_connect_staging';

    private const HOST = '127.0.0.1';

    private const PORT = '3307';

    private const USERNAME = 'nikah_connect_staging_migrator';

    protected $signature = 'admin:create-staging-account';

    protected $description = 'Create the approved staging Admin account if the email is unused';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->components->error('Run this command from an interactive terminal so the password can be entered securely.');

            return self::FAILURE;
        }

        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== self::DATABASE
            || $connection->getConfig('host') !== self::HOST
            || (string) $connection->getConfig('port') !== self::PORT
            || $connection->getConfig('username') !== self::USERNAME) {
            $this->components->error('The active database is not the approved staging database. No account was created.');

            return self::FAILURE;
        }

        if (User::query()->where('email', self::EMAIL)->exists()) {
            $this->components->warn('That email is already registered. No account was created or changed.');

            return self::SUCCESS;
        }

        $name = trim((string) $this->ask('Name for the Admin account'));

        if ($name === '') {
            $this->components->error('A non-empty name is required. No account was created.');

            return self::FAILURE;
        }

        $password = $this->secret('Enter a password (minimum 12 characters)');
        $confirmation = $this->secret('Confirm the password');

        if (! is_string($password) || strlen($password) < 12 || $password !== $confirmation) {
            $this->components->error('The password was empty, too short, or did not match. No account was created.');

            return self::FAILURE;
        }

        try {
            $user = DB::transaction(function () use ($name, $password): ?User {
                if (User::query()->where('email', self::EMAIL)->exists()) {
                    return null;
                }

                $user = new User;
                $user->name = $name;
                $user->email = self::EMAIL;
                $user->password = Hash::make($password);
                $user->role = UserRole::Admin;
                $user->email_verified_at = Carbon::now();
                $user->save();

                return $user;
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->components->error('Account creation failed. Check the Laravel logs; no success is reported.');

            return self::FAILURE;
        } finally {
            unset($password, $confirmation);
        }

        if (! $user instanceof User) {
            $this->components->warn('That email became registered before creation. No existing account was changed.');

            return self::SUCCESS;
        }

        $this->components->info('Staging Admin account created for '.self::EMAIL.'.');

        return self::SUCCESS;
    }
}
