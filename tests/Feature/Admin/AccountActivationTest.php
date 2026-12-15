<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountActivationTest extends TestCase
{
    use RefreshDatabase;

    private function pending(): User
    {
        return User::factory()->instructor()->create(['email_verified_at' => null]);
    }

    public function test_admin_sees_pending_accounts_with_activate_button(): void
    {
        $pending = $this->pending();
        $active = User::factory()->instructor()->create(['email_verified_at' => now()]);

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.accounts.index'))
            ->assertOk()
            ->assertSee($pending->email)
            ->assertSee($active->email)
            ->assertSee(route('admin.accounts.activate', $pending))
            ->assertDontSee(route('admin.accounts.activate', $active));
    }

    public function test_admin_activates_a_pending_account_and_it_is_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $pending = $this->pending();
        $this->actingAs($pending)->get(route('instructor.home'))->assertRedirect(route('verification.notice'));

        $this->actingAs($admin)->post(route('admin.accounts.activate', $pending))
            ->assertRedirect(route('admin.accounts.index'));

        $this->assertTrue($pending->fresh()->hasVerifiedEmail());
        $this->assertSame(1, AuditLog::where('action', 'activate_account')->where('user_id', $admin->id)->where('subject_id', $pending->id)->count());

        $location = $this->actingAs($pending->fresh())->get(route('instructor.home'))->headers->get('Location');
        $this->assertNotSame(route('verification.notice'), $location);
    }

    public function test_activating_an_active_account_changes_nothing(): void
    {
        $at = now()->subDays(3)->startOfSecond();
        $active = User::factory()->instructor()->create(['email_verified_at' => $at]);

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.accounts.activate', $active))
            ->assertRedirect(route('admin.accounts.index'));

        $this->assertTrue($at->equalTo($active->fresh()->email_verified_at));
        $this->assertSame(0, AuditLog::where('action', 'activate_account')->count());
    }

    public function test_instructor_cannot_open_the_page_or_activate(): void
    {
        $pending = $this->pending();
        $instructor = User::factory()->instructor()->create(['email_verified_at' => now()]);

        $this->actingAs($instructor)->get(route('admin.accounts.index'))->assertForbidden();
        $this->actingAs($instructor)->post(route('admin.accounts.activate', $pending))->assertForbidden();
        $this->assertFalse($pending->fresh()->hasVerifiedEmail());
    }

    public function test_admin_accounts_cannot_be_targeted(): void
    {
        $other = User::factory()->admin()->create(['email_verified_at' => null]);

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.accounts.activate', $other))->assertNotFound();
    }
}
