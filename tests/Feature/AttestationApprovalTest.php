<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\Attestation;
use App\Models\AuditLog;
use App\Models\Instructor;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use App\Services\Attestations\AttestationGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttestationApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private Term $term;

    private Attestation $a;

    protected function setUp(): void
    {
        parent::setUp();
        chmod(base_path('tests/Fixtures/fake-soffice.sh'), 0755);
        config(['services.soffice.path' => base_path('tests/Fixtures/fake-soffice.sh')]);
        $this->admin = User::factory()->admin()->create();
        $this->owner = User::factory()->instructor()->create(['email_verified_at' => now()]);
        $this->term = Term::factory()->open()->create(['type' => 'summer', 'academic_year' => '2025-2026', 'teaching_starts_on' => '2026-06-07', 'teaching_ends_on' => '2026-07-23']);
        $application = Application::factory()->approved()->for($this->term)->for(Instructor::factory()->for($this->owner)->create(['full_name' => 'أحمد سالم']))->create();
        Assignment::factory()->for($application)->for(Section::factory()->for($this->term)->withMeetings()->create())->create();
        $this->a = app(AttestationGenerator::class)->generate($application, 2026, 6, $this->admin);
    }

    /** @return array<string, mixed> the form as the page would post it, with one week's note changed */
    private function payload(string $note): array
    {
        $weeks = [];
        foreach ($this->a->weeks as $w) {
            $weeks[$w->id] = ['courses_text' => $w->courses_text, 'student_count' => $w->student_count,
                'theory_hours' => Section::hoursForForm((int) $w->theory_minutes), 'practical_hours' => Section::hoursForForm((int) $w->practical_minutes),
                'field_hours' => Section::hoursForForm((int) $w->field_minutes), 'note_ar' => $w->note_ar];
        }
        $weeks[$this->a->weeks[0]->id]['note_ar'] = $note;

        return ['weeks' => $weeks, 'student_total' => $this->a->student_total];
    }

    public function test_instructor_sees_and_edits_their_attestation_before_approval(): void
    {
        $this->actingAs($this->owner)->get(route('instructor.home'))->assertOk()
            ->assertSee(route('instructor.attestations.show', $this->a))
            ->assertDontSee(route('instructor.attestations.download', $this->a));
        $this->actingAs($this->owner)->get(route('instructor.attestations.show', $this->a))->assertOk()
            ->assertSee(route('instructor.attestations.update', $this->a));

        $this->actingAs($this->owner)->put(route('instructor.attestations.update', $this->a), $this->payload('حضرت بديلا يوم الأحد'))
            ->assertRedirect(route('instructor.attestations.show', $this->a));

        $this->assertSame('حضرت بديلا يوم الأحد', $this->a->weeks()->first()->note_ar);
        $this->assertNotNull($this->a->fresh()->instructor_edited_at);
        $this->assertSame(1, AuditLog::where('action', 'update_attestation')->where('user_id', $this->owner->id)->count());
        $this->actingAs($this->admin)->get(route('admin.attestations.index', ['term' => $this->term->id, 'month' => 1]))
            ->assertSee(__('app.attestations.edited_by_instructor'));
        // not approved yet: no download
        $this->actingAs($this->owner)->get(route('instructor.attestations.download', $this->a))->assertForbidden();
    }

    public function test_after_approval_the_instructor_downloads_the_pdf_and_can_no_longer_edit(): void
    {
        $this->actingAs($this->admin)->post(route('admin.attestations.approve', $this->a))->assertRedirect();

        $this->assertTrue($this->a->fresh()->isApproved());
        $this->assertSame(1, AuditLog::where('action', 'approve_attestation')->count());
        $r = $this->actingAs($this->owner)->get(route('instructor.attestations.download', $this->a));
        $r->assertOk()->assertDownload('kh3-2026-6.pdf');
        ob_start();
        $r->baseResponse->sendContent();
        ob_end_clean();
        // a download by the instructor does not lock the attestation as exported
        $this->assertSame(Attestation::STATUS_GENERATED, $this->a->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'download_attestation')->where('user_id', $this->owner->id)->count());
        $this->actingAs($this->owner)->put(route('instructor.attestations.update', $this->a), $this->payload('تعديل بعد الاعتماد'))->assertForbidden();
        $this->assertNotSame('تعديل بعد الاعتماد', $this->a->weeks()->first()->note_ar);
    }

    public function test_another_instructor_cannot_see_edit_or_download(): void
    {
        $other = User::factory()->instructor()->create(['email_verified_at' => now()]);
        Instructor::factory()->for($other)->create();
        $this->a->update(['approved_at' => now()]);

        $this->actingAs($other)->get(route('instructor.attestations.show', $this->a))->assertForbidden();
        $this->actingAs($other)->put(route('instructor.attestations.update', $this->a), $this->payload('x'))->assertForbidden();
        $this->actingAs($other)->get(route('instructor.attestations.download', $this->a))->assertForbidden();
        $this->actingAs($other)->get(route('instructor.home'))->assertDontSee(route('instructor.attestations.show', $this->a));
        $this->actingAs($this->owner)->post(route('admin.attestations.approve', $this->a))->assertForbidden();
    }

    public function test_admin_changes_and_regeneration_withdraw_the_approval(): void
    {
        $this->actingAs($this->admin)->post(route('admin.attestations.approve', $this->a));
        $this->actingAs($this->admin)->put(route('admin.attestations.update', $this->a), $this->payload('تعديل القسم'))->assertRedirect();
        $this->assertFalse($this->a->fresh()->isApproved());

        $this->actingAs($this->admin)->post(route('admin.attestations.approve', $this->a));
        $this->actingAs($this->admin)->post(route('admin.attestations.regenerate', $this->a));
        $this->assertFalse($this->a->fresh()->isApproved());

        $this->actingAs($this->admin)->post(route('admin.attestations.approve', $this->a));
        $this->actingAs($this->admin)->post(route('admin.attestations.unapprove', $this->a));
        $this->assertFalse($this->a->fresh()->isApproved());
    }

    public function test_approve_month_approves_every_attestation_of_that_month_only(): void
    {
        $july = app(AttestationGenerator::class)->generate($this->a->application, 2026, 7, $this->admin);

        $this->actingAs($this->admin)->post(route('admin.attestations.approve_month'), ['term' => $this->term->id, 'month' => 1])
            ->assertRedirect()->assertSessionHas('status');

        $this->assertTrue($this->a->fresh()->isApproved());
        $this->assertFalse($july->fresh()->isApproved());
    }

    public function test_exported_attestation_is_locked_for_the_instructor(): void
    {
        $this->a->update(['status' => Attestation::STATUS_EXPORTED, 'exported_at' => now()]);

        $this->actingAs($this->owner)->get(route('instructor.attestations.show', $this->a))->assertOk()
            ->assertSee(__('app.attestations.my_locked_notice'));
        $this->actingAs($this->owner)->put(route('instructor.attestations.update', $this->a), $this->payload('x'))->assertForbidden();
    }
}
