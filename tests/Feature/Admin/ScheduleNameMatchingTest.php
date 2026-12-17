<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\Instructor;
use App\Models\ScheduleName;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use App\Services\Sections\AssignmentService;
use App\Support\NameMatcher;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ScheduleNameMatchingTest extends TestCase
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

    private function section(string $scheduled): Section
    {
        return Section::factory()->for($this->term)->withMeetings()->create(['scheduled_instructor' => $scheduled]);
    }

    public function test_names_are_alike_when_first_and_last_words_agree(): void
    {
        $this->assertTrue(NameMatcher::alike('محمد الفهد', 'محمد أحمد علي الفهد'));
        $this->assertTrue(NameMatcher::alike('م. محمد علي فهد', 'محمد أحمد علي الفهد'));
        $this->assertTrue(NameMatcher::alike('د.عبد الله سالم العنزي', 'عبدالله خالد سالم العنزي'));
        $this->assertFalse(NameMatcher::alike('أحمد الفهد', 'محمد أحمد علي الفهد'));
        $this->assertFalse(NameMatcher::alike('محمد العلي', 'محمد أحمد علي الفهد'));
        $this->assertFalse(NameMatcher::alike('محمد', 'محمد أحمد علي الفهد'));
        // the hamza does not matter, in any of its forms
        $this->assertTrue(NameMatcher::alike('عادل محمد أحمد مصطفى', 'عادل محمد احمد'));
        $this->assertTrue(NameMatcher::alike('مؤمن فائز العنزي', 'مومن فايز العنزي'));
        $this->assertTrue(NameMatcher::alike('علاء سالم الفهد', 'علا سالم الفهد'));
        // one wrong letter in the family name, with first and father's names agreeing
        $this->assertTrue(NameMatcher::alike('وسام زياد عبدالرحيم قسوع', 'وسام زياد قشوع'));
        $this->assertFalse(NameMatcher::alike('وسام خالد عبدالرحيم قسوع', 'وسام زياد قشوع'));
        $this->assertFalse(NameMatcher::alike('وسام زياد عبدالرحيم العنزي', 'وسام زياد قشوع'));
        // a name cut short by the schedule still opens the full name
        $this->assertTrue(NameMatcher::alike('انس عبد الغني محمد عبد الق', 'أنس عبدالغني محمد'));
        $this->assertFalse(NameMatcher::alike('انس عبد الغني سالم عبد الق', 'أنس عبدالغني محمد'));
        $this->assertFalse(NameMatcher::alike(null, 'محمد أحمد علي الفهد'));
    }

    public function test_a_similar_name_is_only_suggested_until_the_admin_confirms(): void
    {
        $app = $this->application('محمد أحمد علي الفهد');
        $section = $this->section('محمد الفهد');
        ScheduleName::record(['محمد الفهد']);
        $name = ScheduleName::sole();

        $this->assertNull($name->kind);
        $this->assertSame(0, app(AssignmentService::class)->autoAssign($this->term, $this->admin));
        $this->actingAs($this->admin)->get(route('admin.schedule_names.index'))->assertOk()
            ->assertSee('محمد أحمد علي الفهد')->assertSee(__('app.schedule_names.confirm'));

        $this->actingAs($this->admin)->post(route('admin.schedule_names.link', $name), ['instructor_id' => $app->instructor_id])
            ->assertRedirect(route('admin.schedule_names.index'))
            ->assertSessionHas('status', fn (string $s) => str_contains($s, __('app.sections.auto_assigned', ['count' => 1])));

        $this->assertSame($app->instructor_id, $name->fresh()->instructor_id);
        $this->assertSame(ScheduleName::KIND_PART_TIME, $name->fresh()->kind);
        $this->assertDatabaseHas('assignments', ['section_id' => $section->id, 'application_id' => $app->id]);
        $this->assertDatabaseHas('audit_log', ['action' => 'link_schedule_name', 'subject_id' => $name->id, 'details' => (string) $app->instructor_id]);
    }

    public function test_a_confirmed_name_is_assigned_when_its_applicant_is_approved_later(): void
    {
        $app = $this->application('محمد أحمد علي الفهد', 'complete');
        $section = $this->section('محمد الفهد');
        ScheduleName::record(['محمد الفهد']);
        $this->actingAs($this->admin)->post(route('admin.schedule_names.link', ScheduleName::sole()), ['instructor_id' => $app->instructor_id]);
        $this->assertDatabaseMissing('assignments', ['section_id' => $section->id]);

        $this->actingAs($this->admin)->post(route('admin.applications.committee', $app), [
            'outcome' => 'approved', 'committee_met_on' => '2026-09-17', 'committee_reference' => 'م 1', 'committee_note' => '',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assignments', ['section_id' => $section->id, 'application_id' => $app->id]);
    }

    public function test_unlinking_and_faculty_classification_drop_the_link(): void
    {
        $app = $this->application('محمد أحمد علي الفهد');
        ScheduleName::record(['محمد الفهد']);
        $name = ScheduleName::sole();
        $name->update(['instructor_id' => $app->instructor_id, 'kind' => ScheduleName::KIND_PART_TIME]);

        $this->actingAs($this->admin)->delete(route('admin.schedule_names.unlink', $name))->assertRedirect();
        $this->assertNull($name->fresh()->instructor_id);
        $this->assertDatabaseHas('audit_log', ['action' => 'unlink_schedule_name', 'subject_id' => $name->id]);

        $name->update(['instructor_id' => $app->instructor_id]);
        $this->actingAs($this->admin)->put(route('admin.schedule_names.update', $name), ['kind' => 'faculty'])->assertRedirect();
        $this->assertNull($name->fresh()->instructor_id);
        $this->assertSame([], $name->fresh()->candidates(Instructor::all()));
    }

    public function test_an_exact_single_name_is_linked_when_first_recorded(): void
    {
        $app = $this->application('محمد أحمد علي الفهد');

        ScheduleName::record(['محمد احمد علي الفهد']);

        $this->assertSame($app->instructor_id, ScheduleName::sole()->instructor_id);
    }

    public function test_instructor_cannot_link_names(): void
    {
        $app = $this->application('محمد أحمد علي الفهد');
        ScheduleName::record(['محمد الفهد']);
        $instructor = User::factory()->instructor()->create(['email_verified_at' => now()]);

        $this->actingAs($instructor)->post(route('admin.schedule_names.link', ScheduleName::sole()), ['instructor_id' => $app->instructor_id])->assertForbidden();
        $this->assertNull(ScheduleName::sole()->instructor_id);
    }

    public function test_admin_matches_a_name_to_any_account_by_hand_and_its_sections_are_assigned(): void
    {
        $application = $this->application('خالد يوسف المطيري');
        $section = $this->section('م. ابو يوسف خ. مطيري');   // nothing the matcher would suggest
        ScheduleName::record(['م. ابو يوسف خ. مطيري']);
        $name = ScheduleName::firstOrFail();

        $this->actingAs($this->admin)->get(route('admin.schedule_names.index'))->assertOk()
            ->assertSee(__('app.schedule_names.choose_applicant'))
            ->assertSee('خالد يوسف المطيري');

        $this->actingAs($this->admin)->post(route('admin.schedule_names.link', $name), ['instructor_id' => $application->instructor_id])
            ->assertRedirect(route('admin.schedule_names.index'));

        $this->assertSame($application->instructor_id, $name->fresh()->instructor_id);
        $this->assertSame(ScheduleName::KIND_PART_TIME, $name->fresh()->kind);
        $this->assertTrue($application->sections()->whereKey($section->id)->exists());
    }

    public function test_confident_matches_are_linked_automatically_and_weak_ones_wait(): void
    {
        $this->assertTrue(NameMatcher::confident('عثمان عفان حسين الكندري', 'عثمان عفان الكندري'));
        $this->assertTrue(NameMatcher::confident('انس عبد الغني محمد عبد الق', 'أنس عبدالغني محمد'));
        $this->assertTrue(NameMatcher::confident('وسام زياد عبدالرحيم قسوع', 'وسام زياد قشوع'));
        $this->assertFalse(NameMatcher::confident('محمد الفهد', 'محمد أحمد علي الفهد'));       // first and family only
        $this->assertFalse(NameMatcher::confident('محمد سالم علي الفهد', 'محمد أحمد علي الفهد')); // father differs

        $sure = $this->application('عثمان عفان الكندري');
        $weak = $this->application('محمد أحمد علي الفهد');
        $section = $this->section('عثمان عفان حسين الكندري');
        $this->section('محمد الفهد');
        $this->section('هبه كامل الصالح');
        ScheduleName::record(['عثمان عفان حسين الكندري', 'محمد الفهد', 'هبه كامل الصالح']);

        $this->actingAs($this->admin)->post(route('admin.schedule_names.auto_match'))
            ->assertRedirect(route('admin.schedule_names.index'))->assertSessionHas('status');

        $this->assertSame($sure->instructor_id, ScheduleName::where('name', 'عثمان عفان حسين الكندري')->value('instructor_id'));
        $this->assertNull(ScheduleName::where('name', 'محمد الفهد')->value('instructor_id'));
        $this->assertNull(ScheduleName::where('name', 'هبه كامل الصالح')->value('instructor_id'));
        $this->assertTrue($sure->sections()->whereKey($section->id)->exists());
        $this->assertSame(0, $weak->sections()->count());
    }

    public function test_a_name_that_fits_two_applicants_or_is_faculty_is_not_linked_automatically(): void
    {
        $this->application('خالد سالم محمد العنزي');
        $this->application('خالد سالم فهد العنزي');
        $this->application('سعد ناصر العتيبي');
        ScheduleName::record(['خالد سالم العنزي', 'سعد ناصر حمد العتيبي']);
        ScheduleName::where('name', 'سعد ناصر حمد العتيبي')->update(['kind' => ScheduleName::KIND_FACULTY]);

        $this->assertSame([], ScheduleName::autoLink());
    }
}
