<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\Instructor;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use App\Services\Sections\AssignmentService;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AutoAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Term $term;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(ChecklistItemSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->term = Term::factory()->open()->create();
    }

    private function application(string $name, string $state = 'approved'): Application
    {
        $instructor = Instructor::factory()->for(User::factory()->instructor())->create(['full_name' => $name]);

        return Application::factory()->{$state}()->for($this->term)->for($instructor)->create();
    }

    private function section(?string $scheduled): Section
    {
        return Section::factory()->for($this->term)->withMeetings()->create(['scheduled_instructor' => $scheduled]);
    }

    public function test_assigns_sections_naming_one_approved_instructor_and_audits_as_auto(): void
    {
        $app = $this->application('محمد أحمد علي الفهد');
        $named = $this->section('محمد احمد علي  الفهد'); // hamza and spacing differ
        $unnamed = $this->section(null);
        $stranger = $this->section('اسم غير مسجل');

        $this->assertSame(1, app(AssignmentService::class)->autoAssign($this->term, $this->admin));

        $this->assertDatabaseHas('assignments', ['section_id' => $named->id, 'application_id' => $app->id]);
        $this->assertDatabaseMissing('assignments', ['section_id' => $unnamed->id]);
        $this->assertDatabaseMissing('assignments', ['section_id' => $stranger->id]);
        $this->assertDatabaseHas('audit_log', ['action' => 'assign_section', 'subject_id' => $named->id, 'details' => 'auto']);
        $this->assertGreaterThan(0, $app->fresh()->weekly_minutes);
    }

    public function test_skips_unapproved_applicants_ambiguous_names_and_assigned_sections(): void
    {
        $this->application('سالم خالد العلي', 'complete');
        $pending = $this->section('سالم خالد العلي');

        $this->application('فهد ناصر الحمد');
        $this->application('فهد ناصر الحمد');
        $ambiguous = $this->section('فهد ناصر الحمد');

        $other = $this->application('علي حسن الصالح');
        $named = $this->application('يوسف جاسم الكندري');
        $taken = $this->section('يوسف جاسم الكندري');
        app(AssignmentService::class)->assign($taken, $other, $this->admin);

        $this->assertSame(0, app(AssignmentService::class)->autoAssign($this->term, $this->admin));
        $this->assertDatabaseMissing('assignments', ['section_id' => $pending->id]);
        $this->assertDatabaseMissing('assignments', ['section_id' => $ambiguous->id]);
        $this->assertDatabaseHas('assignments', ['section_id' => $taken->id, 'application_id' => $other->id]);
        $this->assertSame(0, $named->fresh()->weekly_minutes);
    }

    public function test_nothing_is_assigned_in_a_closed_term(): void
    {
        $this->application('محمد أحمد علي الفهد');
        $section = $this->section('محمد أحمد علي الفهد');
        $this->term->update(['status' => 'closed']);

        $this->assertSame(0, app(AssignmentService::class)->autoAssign($this->term->fresh(), $this->admin));
        $this->assertDatabaseMissing('assignments', ['section_id' => $section->id]);
    }

    public function test_committee_approval_assigns_the_named_sections_and_fills_the_decision(): void
    {
        $app = $this->application('محمد أحمد علي الفهد', 'complete');
        $bystander = $this->application('علي حسن الصالح');
        $mine = $this->section('محمد أحمد علي الفهد');
        $theirs = $this->section('علي حسن الصالح');

        $this->actingAs($this->admin)->post(route('admin.applications.committee', $app), [
            'outcome' => 'approved', 'committee_met_on' => '2026-09-17', 'committee_reference' => 'محضر لجنة التعيينات والانتدابات الطارئ الثاني', 'committee_note' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $fresh = $app->fresh();
        $this->assertSame(Application::STATUS_APPROVED, $fresh->status);
        $this->assertDatabaseHas('assignments', ['section_id' => $mine->id, 'application_id' => $app->id]);
        // Only the newly approved application's sections: others wait for the import or the page.
        $this->assertDatabaseMissing('assignments', ['section_id' => $theirs->id]);
        $this->assertSame(0, $bystander->fresh()->weekly_minutes);
        $this->assertSame('محضر لجنة التعيينات والانتدابات الطارئ الثاني', $fresh->assignment_decision_number);
        $this->assertSame('2026-09-17', $fresh->assignment_decision_date->toDateString());
    }

    public function test_rejection_assigns_nothing_and_leaves_the_decision_empty(): void
    {
        $app = $this->application('محمد أحمد علي الفهد', 'complete');
        $section = $this->section('محمد أحمد علي الفهد');

        $this->actingAs($this->admin)->post(route('admin.applications.committee', $app), [
            'outcome' => 'rejected', 'committee_met_on' => '2026-09-17', 'committee_reference' => 'م 1', 'committee_note' => 'سبب',
        ])->assertRedirect();

        $this->assertDatabaseMissing('assignments', ['section_id' => $section->id]);
        $this->assertNull($app->fresh()->assignment_decision_number);
    }

    public function test_decision_form_accepts_sixty_characters(): void
    {
        $app = $this->application('محمد أحمد علي الفهد');
        $number = str_repeat('م', 60);

        $this->actingAs($this->admin)->post(route('admin.applications.decision', $app), [
            'assignment_decision_number' => $number, 'assignment_decision_date' => '2026-09-17',
        ])->assertSessionHasNoErrors();

        $this->assertSame($number, $app->fresh()->assignment_decision_number);
    }
}
