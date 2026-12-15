<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\Instructor;
use App\Models\ScheduleName;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use App\Services\Sections\AssignmentService;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleNamesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Term $term;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChecklistItemSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->term = Term::factory()->open()->create();
    }

    private function section(?string $scheduled, ?Term $term = null): Section
    {
        return Section::factory()->for($term ?? $this->term)->withMeetings()->create(['scheduled_instructor' => $scheduled]);
    }

    private function approved(string $name): Application
    {
        $instructor = Instructor::factory()->for(User::factory()->instructor())->create(['full_name' => $name]);

        return Application::factory()->approved()->for($this->term)->for($instructor)->create();
    }

    public function test_record_keeps_new_names_once_and_recognises_registered_applicants(): void
    {
        $this->approved('محمد أحمد علي الفهد');

        ScheduleName::record(['محمد احمد علي الفهد', 'د. سالم خالد العلي', ' د. سالم  خالد العلي ', null, '']);
        ScheduleName::record(['د. سالم خالد العلي']);

        $this->assertSame(2, ScheduleName::count());
        $this->assertSame(ScheduleName::KIND_PART_TIME, ScheduleName::where('name_key', ScheduleName::keyFor('محمد أحمد علي الفهد'))->value('kind'));
        $this->assertNull(ScheduleName::where('name_key', ScheduleName::keyFor('د. سالم خالد العلي'))->value('kind'));
    }

    public function test_record_never_changes_an_existing_classification(): void
    {
        ScheduleName::record(['د. سالم خالد العلي']);
        ScheduleName::query()->update(['kind' => ScheduleName::KIND_FACULTY]);
        $this->approved('د. سالم خالد العلي');

        ScheduleName::record(['د. سالم خالد العلي']);

        $this->assertSame(ScheduleName::KIND_FACULTY, ScheduleName::sole()->kind);
    }

    public function test_admin_classifies_a_name_and_it_is_audited(): void
    {
        ScheduleName::record(['د. سالم خالد العلي']);
        $name = ScheduleName::sole();
        $this->section('د. سالم خالد العلي');

        $this->actingAs($this->admin)->get(route('admin.schedule_names.index'))->assertOk()
            ->assertSee('د. سالم خالد العلي')->assertSee(__('app.schedule_names.unclassified'));

        $this->actingAs($this->admin)->put(route('admin.schedule_names.update', $name), ['kind' => 'faculty'])
            ->assertRedirect(route('admin.schedule_names.index'));

        $this->assertSame(ScheduleName::KIND_FACULTY, $name->fresh()->kind);
        $this->assertDatabaseHas('audit_log', ['action' => 'classify_schedule_name', 'subject_id' => $name->id, 'details' => 'faculty']);
        $this->actingAs($this->admin)->put(route('admin.schedule_names.update', $name), ['kind' => 'dean'])->assertSessionHasErrors('kind');
    }

    public function test_classification_holds_for_other_terms(): void
    {
        ScheduleName::record(['د. سالم خالد العلي']);
        ScheduleName::query()->update(['kind' => ScheduleName::KIND_FACULTY]);
        $later = Term::factory()->open()->create(['academic_year' => '2027-2028']);
        $section = $this->section('د. سالم خالد العلي', $later);

        $this->assertSame(ScheduleName::KIND_FACULTY, $section->scheduleKind(ScheduleName::kinds()));
    }

    public function test_faculty_sections_leave_the_assignments_page_and_are_never_suggested(): void
    {
        $this->approved('محمد أحمد علي الفهد');
        $faculty = $this->section('د. سالم خالد العلي');
        $faculty->update(['course_code' => '7299901']);
        $open = $this->section('اسم آخر');
        $open->update(['course_code' => '7299902']);
        ScheduleName::record(['د. سالم خالد العلي', 'اسم آخر']);
        ScheduleName::where('name_key', ScheduleName::keyFor('د. سالم خالد العلي'))->update(['kind' => ScheduleName::KIND_FACULTY]);

        $this->actingAs($this->admin)->get(route('admin.assignments.index'))->assertOk()
            ->assertSee('7299902')->assertDontSee('7299901');
        $this->actingAs($this->admin)->get(route('admin.sections.index'))->assertOk()
            ->assertSee('7299901')->assertSee(__('app.schedule_names.faculty'));
        $this->actingAs($this->admin)->get(route('admin.sections.index', ['unassigned' => 1]))->assertOk()
            ->assertSee('7299902')->assertDontSee('7299901');
        $this->actingAs($this->admin)->get(route('admin.sections.index', ['kind' => 'faculty']))->assertOk()
            ->assertSee('7299901')->assertDontSee('7299902');
        $this->actingAs($this->admin)->get(route('admin.sections.index', ['kind' => 'unclassified']))->assertOk()
            ->assertSee('7299902')->assertDontSee('7299901');
    }

    public function test_a_faculty_name_is_not_auto_assigned_even_if_it_matches_an_applicant(): void
    {
        $this->approved('محمد أحمد علي الفهد');
        $section = $this->section('محمد أحمد علي الفهد');
        ScheduleName::create(['name_key' => ScheduleName::keyFor('محمد أحمد علي الفهد'), 'name' => 'محمد أحمد علي الفهد', 'kind' => ScheduleName::KIND_FACULTY]);

        $this->assertSame(0, app(AssignmentService::class)->autoAssign($this->term, $this->admin));
        $this->assertDatabaseMissing('assignments', ['section_id' => $section->id]);
    }

    public function test_an_assigned_faculty_section_stays_on_the_assignments_page(): void
    {
        $app = $this->approved('محمد أحمد علي الفهد');
        $section = $this->section('د. سالم خالد العلي');
        $section->update(['course_code' => '7299903']);
        app(AssignmentService::class)->assign($section, $app, $this->admin);
        ScheduleName::create(['name_key' => ScheduleName::keyFor('د. سالم خالد العلي'), 'name' => 'د. سالم خالد العلي', 'kind' => ScheduleName::KIND_FACULTY]);

        $this->actingAs($this->admin)->get(route('admin.assignments.index'))->assertOk()->assertSee('7299903');
    }

    public function test_dashboard_alerts_about_unclassified_names_of_the_current_term(): void
    {
        $this->section('د. سالم خالد العلي');
        $this->section('د. سالم خالد العلي');
        $this->section('اسم آخر');
        ScheduleName::record(['د. سالم خالد العلي', 'اسم آخر']);
        $alert = fn (int $n) => __('app.schedule_names.alert_unclassified', ['n' => $n]);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee($alert(2));

        ScheduleName::where('name_key', ScheduleName::keyFor('اسم آخر'))->update(['kind' => ScheduleName::KIND_PART_TIME]);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee($alert(1));

        ScheduleName::query()->update(['kind' => ScheduleName::KIND_FACULTY]);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertDontSee(__('app.schedule_names.unclassified'));
    }

    public function test_instructor_cannot_open_or_change_the_classification(): void
    {
        ScheduleName::record(['د. سالم خالد العلي']);
        $instructor = User::factory()->instructor()->create(['email_verified_at' => now()]);

        $this->actingAs($instructor)->get(route('admin.schedule_names.index'))->assertForbidden();
        $this->actingAs($instructor)->put(route('admin.schedule_names.update', ScheduleName::sole()), ['kind' => 'faculty'])->assertForbidden();
        $this->assertNull(ScheduleName::sole()->kind);
    }
}
