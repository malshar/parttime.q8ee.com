<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Instructor;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Spec §6: the blank college undertaking form, hosted behind login for both roles. */
class FormDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('forms.undertaking'))->assertRedirect(route('login'));
    }

    public function test_instructor_can_view_the_form_inline(): void
    {
        $user = User::factory()->instructor()->create();

        $r = $this->actingAs($user)->get(route('forms.undertaking'))->assertOk();

        $r->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('inline', $r->headers->get('content-disposition'));
    }

    public function test_admin_can_view_the_form_inline(): void
    {
        $admin = User::factory()->admin()->create();

        $r = $this->actingAs($admin)->get(route('forms.undertaking'))->assertOk();

        $r->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('inline', $r->headers->get('content-disposition'));
    }

    public function test_undertaking_row_links_to_the_form_on_the_instructor_and_admin_pages(): void
    {
        $this->seed(ChecklistItemSeeder::class);
        $user = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();
        $application = Application::factory()->for(Term::factory()->open())->for(Instructor::factory()->for($user))->create();

        $this->actingAs($user)->get(route('instructor.applications.show', $application))->assertOk()
            ->assertSee(route('forms.undertaking'));
        $this->actingAs($admin)->get(route('admin.applications.show', $application))->assertOk()
            ->assertSee(route('forms.undertaking'));
    }
}
