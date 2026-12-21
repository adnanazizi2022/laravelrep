<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_locale_is_saved_in_the_session_and_applied_to_the_document(): void
    {
        $this->from(route('login'))
            ->post(route('locale.update'), ['locale' => 'ps'])
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'ps'))
            ->assertSee('lang="ps"', false)
            ->assertSee('dir="rtl"', false);
    }

    public function test_unsupported_locales_are_rejected(): void
    {
        $this->from(route('login'))
            ->post(route('locale.update'), ['locale' => 'ar'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('locale');

        $this->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'))
            ->assertSee('lang="en"', false)
            ->assertSee('dir="ltr"', false);
    }

    public function test_authenticated_locale_is_saved_to_the_user_account(): void
    {
        $user = User::factory()->create();
        $this->assertSame('en', $user->fresh()->locale);

        $this->actingAs($user->fresh())
            ->from(route('dashboard'))
            ->post(route('locale.update'), ['locale' => 'fa'])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'locale' => 'fa',
        ]);

        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fa'))
            ->assertSee('lang="fa"', false)
            ->assertSee('dir="rtl"', false);
    }

    public function test_account_locale_takes_precedence_after_login_and_is_restored_on_subsequent_login(): void
    {
        $user = User::factory()->create(['locale' => 'fa']);

        $this->from(route('login'))
            ->post(route('locale.update'), ['locale' => 'ps'])
            ->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fa'));

        $this->post(route('logout'))->assertRedirect(route('home'));

        $this->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fa'));
    }
}
