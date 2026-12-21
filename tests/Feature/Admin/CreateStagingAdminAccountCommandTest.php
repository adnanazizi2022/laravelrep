<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateStagingAdminAccountCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_refuses_a_non_staging_database_without_modifying_users(): void
    {
        $this->artisan('admin:create-staging-account')
            ->assertFailed();

        $this->assertDatabaseMissing('users', [
            'email' => 'adnanazizi2022@gmail.com',
        ]);
    }
}
