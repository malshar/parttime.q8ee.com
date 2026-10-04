<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\ChecklistExemption;
use App\Models\ChecklistItem;
use App\Models\ChecklistRenewal;
use App\Models\CommitteeApproval;
use App\Models\Document;
use App\Models\Instructor;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use App\Services\ChecklistDocument;
use App\Services\ChecklistResolver;
use App\Support\RepointDegreeDocuments;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChecklistRound2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChecklistItemSeeder::class);
    }

    private function codes($items): array
    {
        return $items->pluck('code')->values()->all();
    }

    public function test_seeder_items_stages_conditions_and_lines(): void
    {
        $this->assertDatabaseCount('checklist_items', 21);

        $cv = ChecklistItem::where('code', 'cv')->firstOrFail();
        $this->assertSame(1, $cv->stage);
        $this->assertSame('always', $cv->condition);
        $this->assertNull($cv->official_line);

        $degreeMaster = ChecklistItem::where('code', 'degree_master')->firstOrFail();
        $this->assertSame('holds_master', $degreeMaster->condition);
        $this->assertSame(5, $degreeMaster->official_line);

        $equivalencyPhd = ChecklistItem::where('code', 'equivalency_phd')->firstOrFail();
        $this->assertSame('foreign_phd', $equivalencyPhd->condition);
        $this->assertSame(6, $equivalencyPhd->official_line);

        $timetable = ChecklistItem::where('code', 'timetable')->firstOrFail();
        $this->assertSame(2, $timetable->stage);
        $this->assertTrue((bool) $timetable->renews_each_term);
        $this->assertSame('assigned', $timetable->condition);
        $this->assertSame(1, $timetable->official_line);

        $employerApproval = ChecklistItem::where('code', 'employer_approval')->firstOrFail();
        $this->assertTrue($employerApproval->isRetired());
        $schedule = ChecklistItem::where('code', 'schedule')->firstOrFail();
        $this->assertTrue($schedule->isRetired());

        $this->assertFalse(Schema::hasColumn('checklist_items', 'official'));
    }

    public function test_plan_for_bachelor_only_local(): void
    {
        $i = Instructor::factory()->bachelor()->for(User::factory()->instructor())->create();
        $plan = app(ChecklistResolver::class)->for($i);

        $this->assertSame(
            ['civil_id', 'cv', 'degree_bachelor', 'transcript_bachelor', 'experience', 'salary_cert', 'iban', 'undertaking'],
            $this->codes($plan->required)
        );
        $this->assertSame(['assignment_letter', 'attestation'], $this->codes($plan->department));

        foreach (['employer_approval', 'schedule'] as $retired) {
            $this->assertNotContains($retired, $this->codes($plan->required));
            $this->assertNotContains($retired, $this->codes($plan->department));
            $this->assertNotContains($retired, $this->codes($plan->notApplicable));
            $this->assertNotContains($retired, $this->codes($plan->optional));
        }
    }

    public function test_plan_for_phd_with_foreign_master(): void
    {
        $i = Instructor::factory()->withDegrees(['bachelor', 'master', 'phd'])->foreignDegree('master')
            ->for(User::factory()->instructor())->create();
        $plan = app(ChecklistResolver::class)->for($i);

        $this->assertTrue($plan->isRequired('equivalency_master'));
        $this->assertFalse($plan->isRequired('equivalency_phd'));
        $this->assertFalse($plan->isRequired('equivalency_bachelor'));

        foreach (['degree_bachelor', 'degree_master', 'degree_phd', 'transcript_bachelor', 'transcript_master', 'transcript_phd'] as $code) {
            $this->assertTrue($plan->isRequired($code), $code);
        }
    }

    public function test_timetable_appears_only_after_assignment_and_gates_stage_two(): void
    {
        $instructor = Instructor::factory()->for(User::factory()->instructor())->create();
        $application = Application::factory()->approved()->for(Term::factory()->open())->for($instructor)->create();
        foreach (['salary_cert', 'iban', 'undertaking'] as $code) {
            Document::factory()->for($application)->forItem($code)->accepted()->create();
        }
        $instructor->update(['basic_salary' => '900', 'total_salary' => '1200']);
        $workflow = app(ApplicationWorkflow::class);

        $this->assertTrue($workflow->stageTwoComplete($application->fresh()));

        $section = Section::factory()->for($application->term)->create();
        Assignment::factory()->for($application)->for($section)->create();

        $checklist = $workflow->checklist($application->fresh());
        $this->assertArrayHasKey('timetable', $checklist);
        $this->assertSame('missing', $checklist['timetable']['state']);
        $this->assertFalse($workflow->stageTwoComplete($application->fresh()));
        $this->assertContains(ChecklistItem::where('code', 'timetable')->value('label_ar'), $workflow->stageTwoMissing($application->fresh()));

        $user = $instructor->user;
        $item = ChecklistItem::where('code', 'timetable')->first();
        $this->assertTrue($user->can('create', [Document::class, $application->fresh(), $item]));

        Document::factory()->for($application)->forItem('timetable')->accepted()->create();
        $this->assertTrue($workflow->stageTwoComplete($application->fresh()));
    }

    public function test_continuation_term_papers_include_timetable_once_assigned(): void
    {
        $instructor = Instructor::factory()->for(User::factory()->instructor())->create(['basic_salary' => '900', 'total_salary' => '1200']);
        $first = Term::factory()->create(['academic_year' => '2026-2027', 'type' => 'first', 'teaching_starts_on' => '2026-09-13', 'teaching_ends_on' => '2026-12-24', 'status' => 'closed']);
        $second = Term::factory()->open()->create(['academic_year' => '2026-2027', 'type' => 'second', 'teaching_starts_on' => '2027-02-07', 'teaching_ends_on' => '2027-05-27']);
        $initial = Application::factory()->approved()->for($first)->for($instructor)->create();
        foreach (['civil_id', 'cv', 'degree_bachelor', 'degree_master', 'transcript_bachelor', 'transcript_master', 'salary_cert', 'iban', 'undertaking'] as $code) {
            Document::factory()->for($initial)->forItem($code)->accepted()->create();
        }
        $approval = CommitteeApproval::factory()->for($instructor)->create(['academic_year' => '2026-2027']);
        $initial->update(['approval_id' => $approval->id]);

        $workflow = app(ApplicationWorkflow::class);
        $app = $workflow->start($instructor, $second);

        $section = Section::factory()->for($second)->create();
        Assignment::factory()->for($app)->for($section)->create();

        $this->assertContains(ChecklistItem::where('code', 'timetable')->value('label_ar'), $workflow->requiredMissing($app->fresh()));
    }

    public function test_document_migration_repoints_degree_and_equivalency_to_the_highest_level(): void
    {
        $old = ChecklistItem::create(['code' => 'degree', 'label_ar' => 'degree', 'sort_order' => 90, 'provided_by' => 'applicant', 'condition' => 'always', 'stage' => 1]);
        $oldEquivalency = ChecklistItem::create(['code' => 'equivalency', 'label_ar' => 'equivalency', 'sort_order' => 91, 'provided_by' => 'applicant', 'condition' => 'always', 'stage' => 1]);

        $instructor = Instructor::factory()->for(User::factory()->instructor())->create();
        $this->assertSame('master', $instructor->highest_degree);
        $application = Application::factory()->for($instructor)->create();

        $doc = Document::factory()->for($application)->create(['checklist_item_id' => $old->id]);
        $equivDoc = Document::factory()->for($application)->create(['checklist_item_id' => $oldEquivalency->id]);
        $exemption = ChecklistExemption::factory()->for($application)->create(['checklist_item_id' => $old->id]);
        $renewal = ChecklistRenewal::factory()->for($application)->create(['checklist_item_id' => $oldEquivalency->id]);

        $countsBefore = [
            'documents' => Document::count(),
            'checklist_exemptions' => ChecklistExemption::count(),
            'checklist_renewals' => ChecklistRenewal::count(),
        ];

        RepointDegreeDocuments::run();

        $this->assertDatabaseMissing('checklist_items', ['code' => 'degree']);
        $this->assertDatabaseMissing('checklist_items', ['code' => 'equivalency']);

        $degreeMasterId = ChecklistItem::where('code', 'degree_master')->value('id');
        $equivalencyMasterId = ChecklistItem::where('code', 'equivalency_master')->value('id');

        // The already-seeded degree_master row must not be clobbered by the "ensure minimal rows" step.
        $degreeMaster = ChecklistItem::find($degreeMasterId);
        $this->assertSame('holds_master', $degreeMaster->condition);
        $this->assertSame('صورة شهادة الماجستير', $degreeMaster->label_ar);

        $this->assertSame($degreeMasterId, $doc->fresh()->checklist_item_id);
        $this->assertSame($equivalencyMasterId, $equivDoc->fresh()->checklist_item_id);
        $this->assertSame($degreeMasterId, $exemption->fresh()->checklist_item_id);
        $this->assertSame($equivalencyMasterId, $renewal->fresh()->checklist_item_id);

        $this->assertSame($countsBefore, [
            'documents' => Document::count(),
            'checklist_exemptions' => ChecklistExemption::count(),
            'checklist_renewals' => ChecklistRenewal::count(),
        ]);

        // Idempotent: running again with the old items already gone is a no-op.
        RepointDegreeDocuments::run();
        $this->assertSame($degreeMasterId, $doc->fresh()->checklist_item_id);
    }

    public function test_document_migration_throws_a_clear_error_for_an_instructor_with_no_matching_level_item(): void
    {
        $old = ChecklistItem::create(['code' => 'degree', 'label_ar' => 'degree', 'sort_order' => 90, 'provided_by' => 'applicant', 'condition' => 'always', 'stage' => 1]);

        $instructor = Instructor::factory()->for(User::factory()->instructor())->create();
        // Simulate corrupt/legacy data: a highest_degree value with no corresponding degree_<level> item.
        $instructor->update(['highest_degree' => 'associate']);
        $application = Application::factory()->for($instructor)->create();
        Document::factory()->for($application)->create(['checklist_item_id' => $old->id]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/degree_associate/');

        RepointDegreeDocuments::run();
    }

    public function test_printed_check_list_prints_twelve_lines_with_marks(): void
    {
        $admin = User::factory()->admin()->create();
        $instructor = Instructor::factory()->withDegrees(['bachelor', 'master'])->foreignDegree('master')
            ->for(User::factory()->instructor())->create();
        $application = Application::factory()->for(Term::factory()->open())->for($instructor)->create();
        foreach (['degree_bachelor', 'degree_master', 'equivalency_master'] as $code) {
            Document::factory()->for($application)->forItem($code)->accepted()->create();
        }
        Document::factory()->for($application)->forItem('civil_id')->create(); // pending

        $path = app(ChecklistDocument::class)->build($application, $admin);
        $zip = new \ZipArchive;
        $zip->open($path);
        $text = html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $zip->getFromName('word/document.xml'))));
        $zip->close();
        @unlink($path);

        $this->assertSame(12, substr_count($text, ' .'));
        $this->assertStringContainsString('☑ صورة من المؤهل العلمي', $text);               // line 5
        $this->assertStringContainsString('☑ صورة من معادلة المؤهل العلمي', $text);         // line 6
        $this->assertStringContainsString('☐ صورة البطاقة المدنية سارية المفعول', $text);   // line 4
        $this->assertStringContainsString('— موافقة جهة العمل', $text);                     // line 11, retired
        $this->assertStringContainsString('لا ينطبق', $text);
        $this->assertStringContainsString('☐ الجدول الدراسي', $text);                       // line 1, pending assignment (fix 2), not "لا ينطبق"
        $this->assertStringContainsString('☐ كشف التكليف للمنتدب', $text);                  // line 2, department
        $this->assertStringContainsString('☐ كشف المزاولة للمنتدب', $text);                 // line 3, department
        $this->assertStringNotContainsString('السيرة الذاتية', $text);
        $this->assertStringNotContainsString('كشف درجات', $text);
    }
}
