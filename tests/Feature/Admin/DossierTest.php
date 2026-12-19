<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\Document;
use App\Models\Instructor;
use App\Models\Term;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DossierTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        chmod(base_path('tests/Fixtures/fake-soffice.sh'), 0755);
        chmod(base_path('tests/Fixtures/fake-gs.sh'), 0755);
        config(['services.soffice.path' => base_path('tests/Fixtures/fake-soffice.sh'),
            'services.ghostscript.path' => base_path('tests/Fixtures/fake-gs.sh')]);
        $this->seed(ChecklistItemSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $instructor = Instructor::factory()->for(User::factory()->instructor())->create();
        $this->application = Application::factory()->approved()->for(Term::factory()->open())->for($instructor)->create();
        foreach ([['civil_id', 'id.pdf', 'accepted', 1], ['cv', 'cv.jpg', 'pending', 1], ['cv', 'cv2.docx', 'pending', 2], ['degree_bachelor', 'deg.pdf', 'rejected', 1]] as [$code, $name, $status, $part]) {
            $path = "applications/{$this->application->id}/".$name;
            Storage::disk('local')->put($path, str_ends_with($name, '.jpg') ? base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAAA//EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AN//Z') : 'content '.$name);
            Document::factory()->for($this->application)->forItem($code)->create(['path' => $path, 'original_name' => $name, 'part' => $part,
                'status' => $status, 'reviewed_at' => $status === 'pending' ? null : now()]);
        }
    }

    private function leftovers(): array
    {
        return Storage::disk('local')->allFiles('generated');
    }

    public function test_the_whole_file_downloads_as_one_pdf_in_checklist_order_without_rejected_copies(): void
    {
        $r = $this->actingAs($this->admin)->get(route('admin.applications.dossier', $this->application));

        $r->assertOk();
        $this->assertStringContainsString("filename*=utf-8''".rawurlencode("{$this->application->instructor->full_name} - ملف المنتدب.pdf"), $r->headers->get('Content-Disposition'));
        $merged = file_get_contents($r->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith('%PDF', $merged);
        $names = array_values(array_filter(array_slice(explode("\n", $merged), 1)));
        $this->assertSame(['01-checklist.pdf', '02-civil_id-1.pdf', '03-cv-1.pdf', '04-cv-2.pdf'], $names);
        $this->assertDatabaseHas('audit_log', ['action' => 'export_dossier', 'subject_id' => $this->application->id, 'details' => 'pdf', 'user_id' => $this->admin->id]);

        ob_start();
        $r->baseResponse->sendContent();
        ob_end_clean();
        $this->assertSame([], $this->leftovers());
    }

    public function test_without_ghostscript_the_same_files_come_as_a_zip(): void
    {
        config(['services.ghostscript.path' => '/nonexistent/gs']);

        $r = $this->actingAs($this->admin)->get(route('admin.applications.dossier', $this->application));

        $r->assertOk();
        $this->assertStringContainsString("filename*=utf-8''".rawurlencode("{$this->application->instructor->full_name} - ملف المنتدب.zip"), $r->headers->get('Content-Disposition'));
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($r->baseResponse->getFile()->getPathname()) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        $this->assertSame(['01-checklist.pdf', '02-civil_id-1.pdf', '03-cv-1.pdf', '04-cv-2.pdf'], $names);
        $this->assertDatabaseHas('audit_log', ['action' => 'export_dossier', 'details' => 'zip']);
    }

    public function test_a_file_that_cannot_be_converted_is_kept_as_it_is_in_a_zip(): void
    {
        config(['services.soffice.path' => '/nonexistent/soffice']);

        $r = $this->actingAs($this->admin)->get(route('admin.applications.dossier', $this->application));

        $r->assertOk();
        $this->assertStringContainsString("filename*=utf-8''".rawurlencode("{$this->application->instructor->full_name} - ملف المنتدب.zip"), $r->headers->get('Content-Disposition'));
        $zip = new \ZipArchive;
        $zip->open($r->baseResponse->getFile()->getPathname());
        $this->assertNotFalse($zip->locateName('03-cv-1.jpg'));
        $this->assertNotFalse($zip->locateName('01-checklist.docx'));
        $zip->close();
    }

    public function test_an_instructor_cannot_download_it(): void
    {
        $this->actingAs($this->application->instructor->user)->get(route('admin.applications.dossier', $this->application))->assertForbidden();
    }

    public function test_the_applications_list_shows_where_each_stage_stands(): void
    {
        $instructor = Instructor::factory()->for(User::factory()->instructor())->create(['full_name' => 'سالم خالد ناصر العلي']);
        $submitted = Application::factory()->submitted()->for($this->application->term)->for($instructor)->create();
        $summary = app(ApplicationWorkflow::class)->stageSummary($submitted);
        $this->assertSame('incomplete', $summary[1]['state']);
        $this->assertSame('not_due', $summary[2]['state']);

        foreach (app(ApplicationWorkflow::class)->plan($submitted)->stage1 as $item) {
            Document::factory()->for($submitted)->forItem($item->code)->create();
        }
        $summary = app(ApplicationWorkflow::class)->stageSummary($submitted);
        $this->assertSame('review', $summary[1]['state']);
        $this->assertSame(0, $summary[1]['missing']);

        $this->actingAs($this->admin)->get(route('admin.applications.index', ['docs' => 'review']))
            ->assertOk()
            ->assertSee('سالم خالد ناصر العلي')
            ->assertDontSee($this->application->instructor->full_name);

        $submitted->documents()->update(['status' => Document::STATUS_ACCEPTED, 'reviewed_at' => now()]);
        $this->assertSame('accepted', app(ApplicationWorkflow::class)->stageSummary($submitted)[1]['state']);
        $this->actingAs($this->admin)->get(route('admin.applications.index'))->assertOk()->assertSee(__('app.review.stage_states.accepted'));
    }

    public function test_the_dashboard_reports_the_last_backup(): void
    {
        $file = storage_path('framework/testing/backup-status-'.uniqid().'.json');
        @mkdir(dirname($file), 0777, true);
        config(['services.backup.status_file' => $file]);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee(__('app.backup.none'));

        file_put_contents($file, json_encode(['at' => now()->subHours(3)->toIso8601String(), 'ok' => true, 'db_bytes' => 5000, 'files_bytes' => 9000, 'error' => '']));
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(__('app.backup.last', ['at' => now()->subHours(3)->format('Y-m-d H:i')]));

        file_put_contents($file, json_encode(['at' => now()->subDays(3)->toIso8601String(), 'ok' => true]));
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(__('app.backup.stale', ['at' => now()->subDays(3)->format('Y-m-d H:i')]));

        file_put_contents($file, json_encode(['at' => now()->toIso8601String(), 'ok' => false, 'error' => 'database dump']));
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('text-danger');
        @unlink($file);
    }
}
