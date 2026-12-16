<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\CommitteeApproval;
use App\Models\Instructor;
use App\Models\Term;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(ChecklistItemSeeder::class);
        $this->admin = User::factory()->admin()->create();
    }

    private function instructorWith(?string $state): User
    {
        $user = User::factory()->instructor()->create(['email_verified_at' => now()]);
        $instructor = Instructor::factory()->for($user)->create();
        $factory = Application::factory()->for(Term::factory()->open())->for($instructor);
        ($state ? $factory->{$state}() : $factory)->create();

        return $user;
    }

    public function test_admin_creates_an_active_account_and_the_owner_gets_a_password_link(): void
    {
        $this->actingAs($this->admin)->get(route('admin.accounts.create'))->assertOk();

        $this->actingAs($this->admin)->post(route('admin.accounts.store'), ['name' => 'سالم خالد العلي', 'email' => ' Salem@Example.com ', 'role' => 'instructor'])
            ->assertRedirect(route('admin.accounts.index'))->assertSessionHasNoErrors();

        $user = User::where('email', 'salem@example.com')->sole();
        $this->assertSame('instructor', $user->role);
        $this->assertTrue($user->hasVerifiedEmail());
        Notification::assertSentTo($user, ResetPasswordNotification::class);
        $this->assertDatabaseHas('audit_log', ['action' => 'create_account', 'subject_id' => $user->id, 'details' => 'instructor']);
    }

    public function test_admin_creates_another_admin_and_duplicates_are_refused(): void
    {
        $this->actingAs($this->admin)->post(route('admin.accounts.store'), ['name' => 'مسؤول ثان', 'email' => 'second@example.com', 'role' => 'admin'])->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'second@example.com')->sole()->isAdmin());

        $this->actingAs($this->admin)->post(route('admin.accounts.store'), ['name' => 'x', 'email' => 'second@example.com', 'role' => 'admin'])->assertSessionHasErrors('email');
        $this->actingAs($this->admin)->post(route('admin.accounts.store'), ['name' => 'x', 'email' => 'third@example.com', 'role' => 'dean'])->assertSessionHasErrors('role');
    }

    public function test_admin_edits_name_and_email_but_not_the_role(): void
    {
        $user = User::factory()->instructor()->create(['email_verified_at' => now()]);

        $this->actingAs($this->admin)->get(route('admin.accounts.edit', $user))->assertOk()->assertSee($user->email);
        $this->actingAs($this->admin)->put(route('admin.accounts.update', $user), ['name' => 'اسم جديد', 'email' => 'new@example.com'])
            ->assertRedirect(route('admin.accounts.index'));

        $fresh = $user->fresh();
        $this->assertSame(['اسم جديد', 'new@example.com', 'instructor'], [$fresh->name, $fresh->email, $fresh->role]);
        $this->assertTrue($fresh->hasVerifiedEmail());
        $this->assertDatabaseHas('audit_log', ['action' => 'update_account', 'subject_id' => $user->id, 'details' => 'name,email']);

        $this->actingAs($this->admin)->put(route('admin.accounts.update', $user), ['name' => 'اسم جديد', 'email' => 'new@example.com', 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->actingAs($this->admin)->put(route('admin.accounts.update', $user), ['name' => 'اسم جديد', 'email' => $this->admin->email])->assertSessionHasErrors('email');
        $this->assertSame('instructor', $user->fresh()->role);
    }

    public function test_account_with_drafts_only_is_deleted_with_its_files(): void
    {
        Storage::fake('local');
        $user = $this->instructorWith(null);
        $application = $user->instructor->applications()->sole();
        Storage::disk('local')->put("applications/{$application->id}/cv/file.pdf", 'x');

        $this->actingAs($this->admin)->delete(route('admin.accounts.destroy', $user))->assertRedirect(route('admin.accounts.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('applications', ['id' => $application->id]);
        $this->assertSame([], Storage::disk('local')->allFiles("applications/{$application->id}"));
        $this->assertDatabaseHas('audit_log', ['action' => 'delete_account', 'details' => "instructor #{$user->id}"]);
    }

    public function test_account_with_a_submitted_application_or_an_approval_cannot_be_deleted(): void
    {
        $submitted = $this->instructorWith('approved');
        $this->actingAs($this->admin)->delete(route('admin.accounts.destroy', $submitted))->assertSessionHasErrors('account');
        $this->assertDatabaseHas('users', ['id' => $submitted->id]);

        $renewed = User::factory()->instructor()->create();
        $instructor = Instructor::factory()->for($renewed)->create();
        CommitteeApproval::create(['instructor_id' => $instructor->id, 'academic_year' => '2026-2027', 'kind' => CommitteeApproval::KIND_RENEWAL,
            'outcome' => CommitteeApproval::OUTCOME_APPROVED, 'committee_met_on' => '2026-09-17', 'committee_reference' => 'م 1', 'decided_by' => $this->admin->id]);
        $this->actingAs($this->admin)->delete(route('admin.accounts.destroy', $renewed))->assertSessionHasErrors('account');
        $this->assertDatabaseHas('users', ['id' => $renewed->id]);

        $this->actingAs($this->admin)->get(route('admin.accounts.index'))->assertOk()
            ->assertDontSee(route('admin.accounts.destroy', $submitted).'"', false);
    }

    public function test_disabled_account_cannot_sign_in_or_keep_working_until_enabled(): void
    {
        $user = User::factory()->instructor()->create(['email_verified_at' => now(), 'password' => 'Secret-pass-2026']);

        $this->actingAs($this->admin)->post(route('admin.accounts.disable', $user))->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->isDisabled());
        $this->assertDatabaseHas('audit_log', ['action' => 'disable_account', 'subject_id' => $user->id]);

        $this->actingAs($user->fresh())->get(route('instructor.home'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->fakeTurnstile();
        $this->post(route('login.attempt'), ['email' => $user->email, 'password' => 'Secret-pass-2026', 'cf-turnstile-response' => 'ok'])
            ->assertSessionHasErrors(['email' => __('app.accounts.disabled_login')]);
        $this->assertGuest();

        $this->actingAs($this->admin)->post(route('admin.accounts.enable', $user))->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->isDisabled());
        $this->actingAs($user->fresh())->get(route('instructor.home'))->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_cannot_remove_themselves_or_the_last_admin(): void
    {
        $this->actingAs($this->admin)->post(route('admin.accounts.disable', $this->admin))->assertSessionHasErrors('account');
        $this->actingAs($this->admin)->delete(route('admin.accounts.destroy', $this->admin))->assertSessionHasErrors('account');
        $this->assertFalse($this->admin->fresh()->isDisabled());

        // Another admin can be removed while one working admin remains.
        $second = User::factory()->admin()->create();
        $this->actingAs($this->admin)->delete(route('admin.accounts.destroy', $second))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('users', ['id' => $second->id]);
    }

    public function test_password_link_is_sent_on_request(): void
    {
        $user = User::factory()->instructor()->create(['email_verified_at' => now()]);

        $this->actingAs($this->admin)->post(route('admin.accounts.password_link', $user))->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        $this->assertDatabaseHas('audit_log', ['action' => 'send_password_link', 'subject_id' => $user->id]);
    }

    public function test_instructor_cannot_manage_accounts(): void
    {
        $instructor = User::factory()->instructor()->create(['email_verified_at' => now()]);
        $other = User::factory()->instructor()->create();

        $this->actingAs($instructor)->get(route('admin.accounts.create'))->assertForbidden();
        $this->actingAs($instructor)->post(route('admin.accounts.store'), ['name' => 'x', 'email' => 'x@example.com', 'role' => 'admin'])->assertForbidden();
        $this->actingAs($instructor)->put(route('admin.accounts.update', $other), ['name' => 'x', 'email' => 'x@example.com'])->assertForbidden();
        $this->actingAs($instructor)->delete(route('admin.accounts.destroy', $other))->assertForbidden();
        $this->actingAs($instructor)->post(route('admin.accounts.disable', $other))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $other->id, 'disabled_at' => null]);
    }
}
