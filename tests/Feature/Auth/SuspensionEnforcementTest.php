<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

class SuspensionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspended_user_cannot_log_in_with_a_password(): void
    {
        $user = User::factory()->create([
            'suspended_at' => now(),
            'suspension_reason' => 'private moderation reason',
        ]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
        $this->assertStringNotContainsString('private moderation reason', $response->getContent());
    }

    public function test_active_and_expired_suspension_users_can_log_in(): void
    {
        $activeUser = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $activeUser->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->post(route('logout'));

        $expiredSuspension = User::factory()->create([
            'suspended_at' => now()->subDay(),
            'suspension_expires_at' => now()->subSecond(),
            'suspension_reason' => 'expired reason',
        ]);

        $this->post(route('login.store'), [
            'email' => $expiredSuspension->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($expiredSuspension);
    }

    public function test_suspended_two_factor_user_is_rejected_before_challenge(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]);

        $user = User::factory()->withTwoFactor()->create([
            'suspended_at' => now(),
        ]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionMissing('login.id');
    }

    public function test_suspension_during_two_factor_challenge_clears_the_pending_login(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->create([
            'suspended_at' => now(),
            'suspension_reason' => 'private moderation reason',
        ]);

        $response = $this->withSession(['login.id' => $user->id])
            ->get(route('two-factor.login'));

        $response->assertRedirect(route('login'));
        $response->assertSessionMissing('login.id');
        $this->assertStringNotContainsString('private moderation reason', $response->getContent());
    }

    public function test_passkey_authorization_rejects_suspended_users_and_allows_expired_suspensions(): void
    {
        $this->skipUnlessFortifyHas(Features::passkeys());

        $user = User::factory()->create([
            'suspended_at' => now(),
        ]);
        $passkey = new Passkey;
        $passkey->setRelation('user', $user);

        $this->assertFalse(Passkeys::allowsLogin(Request::create('/passkeys/login'), $passkey));

        $user->forceFill([
            'suspension_expires_at' => now()->subSecond(),
        ])->save();
        $passkey->setRelation('user', $user->fresh());

        $this->assertTrue(Passkeys::allowsLogin(Request::create('/passkeys/login'), $passkey));
    }

    public function test_suspension_blocks_the_next_authenticated_web_request(): void
    {
        $user = User::factory()->create([
            'suspension_reason' => 'private moderation reason',
        ]);

        $this->actingAs($user);
        $user->forceFill(['suspended_at' => now()])->save();

        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', 'Your account cannot access this service.');
        $this->assertGuest();
        $this->assertStringNotContainsString('private moderation reason', $response->getContent());
    }

    public function test_suspension_blocks_api_group_requests_with_a_generic_forbidden_response(): void
    {
        $this->registerApiProbeRoute();

        $user = User::factory()->create([
            'suspended_at' => now(),
            'suspension_reason' => 'private moderation reason',
        ]);

        $response = $this->actingAs($user)->getJson('/api/suspension-enforcement-test');

        $response->assertForbidden()
            ->assertExactJson(['message' => 'Your account cannot access this service.']);
        $this->assertGuest();
    }

    public function test_active_web_api_admin_and_moderator_access_is_unchanged(): void
    {
        $this->registerApiProbeRoute();

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->getJson('/api/suspension-enforcement-test')->assertOk();

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->get(route('admin.index'))->assertOk();

        $moderator = User::factory()->create(['role' => UserRole::Moderator]);
        $this->actingAs($moderator)->get(route('moderation.reports.index'))->assertOk();
    }

    public function test_guest_redirects_do_not_loop_and_active_login_throttling_remains_enabled(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk();

        $user = User::factory()->create();
        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }

    private function registerApiProbeRoute(): void
    {
        Route::middleware('api')->get(
            '/api/suspension-enforcement-test',
            static fn () => response()->json(['ok' => true]),
        );
    }
}
