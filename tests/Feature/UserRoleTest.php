<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_migration_defaults_existing_users_to_user(): void
    {
        $connection = 'user_role_migration_test';
        $previousConnection = DB::getDefaultConnection();

        config([
            "database.connections.{$connection}" => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge($connection);
        DB::setDefaultConnection($connection);

        try {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
            });
            DB::table('users')->insert([
                'name' => 'Existing User',
                'email' => 'existing@example.test',
            ]);

            $migration = require database_path(
                'migrations/2026_11_02_140000_add_role_to_users_table.php',
            );
            /** @var Migration $migration */
            $migration->up();

            $this->assertSame(
                'user',
                DB::table('users')
                    ->where('email', 'existing@example.test')
                    ->value('role'),
            );
            DB::table('users')->insert([
                'name' => 'New User',
                'email' => 'new@example.test',
            ]);
            $this->assertSame(
                'user',
                DB::table('users')
                    ->where('email', 'new@example.test')
                    ->value('role'),
            );
        } finally {
            DB::setDefaultConnection($previousConnection);
            DB::purge($connection);
            config()->offsetUnset("database.connections.{$connection}");
        }
    }

    public function test_moderator_gate_denies_users_and_allows_moderators(): void
    {
        $user = User::factory()->create();
        $moderator = User::factory()->create(['role' => UserRole::Moderator]);

        $this->assertSame(UserRole::User, $user->role);
        $this->assertFalse(Gate::forUser($user)->allows('moderator'));
        $this->assertTrue(Gate::forUser($moderator)->allows('moderator'));
    }

    public function test_moderator_gate_denies_unauthenticated_users(): void
    {
        $this->assertFalse(Gate::allows('moderator'));
    }

    public function test_admin_gate_allows_only_admins(): void
    {
        $user = User::factory()->create();
        $moderator = User::factory()->create(['role' => UserRole::Moderator]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->assertFalse(Gate::allows('admin'));
        $this->assertFalse(Gate::forUser($user)->allows('admin'));
        $this->assertFalse(Gate::forUser($moderator)->allows('admin'));
        $this->assertTrue(Gate::forUser($admin)->allows('admin'));
    }

    public function test_admin_route_is_restricted_to_verified_admins(): void
    {
        $route = route('admin.index');
        $this->assertStringStartsWith('/admin', parse_url($route, PHP_URL_PATH));

        $this->get($route)->assertRedirect(route('login'));

        $user = User::factory()->create();
        $moderator = User::factory()->create(['role' => UserRole::Moderator]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($user)->get($route)->assertForbidden();
        $this->actingAs($moderator)->get($route)->assertForbidden();
        $this->actingAs($admin)->get($route)->assertOk();
    }

    public function test_profile_and_settings_endpoints_cannot_change_a_users_role(): void
    {
        $user = User::factory()->create();
        $user->profile()->create($this->validProfile());

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Changed Name',
                'email' => $user->email,
                'role' => 'moderator',
                'user_id' => 999,
            ])
            ->assertRedirect(route('profile.edit'));

        $this->actingAs($user)
            ->patch(route('member-profile.update'), [
                ...$this->validProfile(),
                'role' => 'moderator',
                'user_id' => 999,
            ])
            ->assertRedirect(route('member-profile.show'));

        $this->assertSame(UserRole::User, $user->fresh()->role);
        $this->assertDatabaseMissing('users', ['id' => 999]);
    }

    public function test_users_and_moderators_cannot_promote_themselves_through_member_requests(): void
    {
        $user = User::factory()->create();
        $moderator = User::factory()->create(['role' => UserRole::Moderator]);
        $user->profile()->create($this->validProfile());
        $moderator->profile()->create($this->validProfile());

        foreach ([$user, $moderator] as $account) {
            $this->actingAs($account)
                ->patch(route('profile.update'), [
                    'name' => $account->name,
                    'email' => $account->email,
                    'role' => UserRole::Admin->value,
                ])
                ->assertRedirect(route('profile.edit'));

            $this->actingAs($account)
                ->patch(route('member-profile.update'), [
                    ...$this->validProfile(),
                    'role' => UserRole::Admin->value,
                ])
                ->assertRedirect(route('member-profile.show'));
        }

        $this->assertSame(UserRole::User, $user->fresh()->role);
        $this->assertSame(UserRole::Moderator, $moderator->fresh()->role);
    }

    public function test_no_existing_endpoint_promotes_another_user_from_client_supplied_role(): void
    {
        $ordinaryUser = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($ordinaryUser)
            ->patch(route('profile.update'), [
                'name' => $ordinaryUser->name,
                'email' => $ordinaryUser->email,
                'role' => 'moderator',
                'user_id' => $otherUser->id,
            ])
            ->assertRedirect(route('profile.edit'));

        $this->assertSame(UserRole::User, $ordinaryUser->fresh()->role);
        $this->assertSame(UserRole::User, $otherUser->fresh()->role);
    }

    public function test_role_is_not_mass_assignable(): void
    {
        $user = User::create([
            'name' => 'Mass Assignment Test',
            'email' => 'mass-assignment@example.test',
            'password' => 'password',
            'role' => UserRole::Admin->value,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'role' => UserRole::User->value,
        ]);
        $this->assertSame(UserRole::User, $user->fresh()->role);
    }

    /**
     * @return array<string, string|null>
     */
    private function validProfile(): array
    {
        return [
            'full_name' => 'Role Test',
            'gender' => 'female',
            'date_of_birth' => '1998-06-15',
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'education' => null,
            'occupation' => null,
            'marital_status' => 'never_married',
            'bio' => null,
        ];
    }
}
