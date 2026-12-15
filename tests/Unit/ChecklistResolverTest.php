<?php

namespace Tests\Unit;

use App\Models\Instructor;
use App\Models\User;
use App\Services\ChecklistResolver;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChecklistResolverTest extends TestCase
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

    public function test_seeds_twenty_one_items_idempotently(): void
    {
        $this->seed(ChecklistItemSeeder::class);
        $this->assertDatabaseCount('checklist_items', 21);
    }

    public function test_local_master_government_requires_only_unconditional_applicant_items(): void
    {
        $i = Instructor::factory()->for(User::factory()->instructor())->create();
        $plan = app(ChecklistResolver::class)->for($i);

        $this->assertSame(
            ['civil_id', 'cv', 'degree_bachelor', 'degree_master', 'transcript_bachelor', 'transcript_master', 'salary_cert', 'iban', 'undertaking'],
            $this->codes($plan->required)
        );
        $this->assertSame(['assignment_letter', 'attestation'], $this->codes($plan->department));
        // Fix 2: `timetable` (condition `assigned`) is pending until sections are assigned, not "not
        // applicable" — it is simply absent here. Fix 3: `degree_phd`/`transcript_phd`/`equivalency_phd`
        // (phd not held) are per-level noise, hidden entirely rather than listed as "not applicable";
        // `equivalency_bachelor`/`equivalency_master` stay listed because bachelor/master are held
        // (just locally, not foreign).
        $this->assertSame(
            ['equivalency_bachelor', 'equivalency_master', 'social_insurance', 'experience'],
            $this->codes($plan->notApplicable)
        );
        $this->assertSame([], $this->codes($plan->optional));
    }

    public function test_not_applicable_hides_unheld_levels_and_keeps_local_equivalency(): void
    {
        $bachelorOnly = Instructor::factory()->bachelor()->for(User::factory()->instructor())->create();
        $plan = app(ChecklistResolver::class)->for($bachelorOnly);
        foreach (['degree_master', 'transcript_master', 'equivalency_master', 'degree_phd', 'transcript_phd', 'equivalency_phd'] as $code) {
            $this->assertNotContains($code, $this->codes($plan->notApplicable), $code);
        }

        $localMaster = Instructor::factory()->for(User::factory()->instructor())->create(); // bachelor + master, both KW (local)
        $plan = app(ChecklistResolver::class)->for($localMaster);
        $this->assertContains('equivalency_master', $this->codes($plan->notApplicable));
        $this->assertContains('equivalency_bachelor', $this->codes($plan->notApplicable));
        foreach (['degree_phd', 'transcript_phd', 'equivalency_phd'] as $code) {
            $this->assertNotContains($code, $this->codes($plan->notApplicable), $code);
        }
    }

    public function test_foreign_degree_adds_equivalency(): void
    {
        $i = Instructor::factory()->foreignDegree()->for(User::factory()->instructor())->create();
        $this->assertTrue(app(ChecklistResolver::class)->for($i)->isRequired('equivalency_master'));
    }

    public function test_private_sector_adds_social_insurance(): void
    {
        $i = Instructor::factory()->privateSector()->for(User::factory()->instructor())->create();
        $this->assertTrue(app(ChecklistResolver::class)->for($i)->isRequired('social_insurance'));
    }

    public function test_non_kuwaiti_in_private_sector_is_not_asked_for_social_insurance(): void
    {
        $i = Instructor::factory()->privateSector()->for(User::factory()->instructor())->create(['nationality' => 'EG']);
        $this->assertFalse(app(ChecklistResolver::class)->for($i)->isRequired('social_insurance'));
    }

    public function test_legacy_text_kuwaiti_in_private_sector_is_asked_for_social_insurance(): void
    {
        $i = Instructor::factory()->privateSector()->for(User::factory()->instructor())->create(['nationality' => 'كويتي']);
        $this->assertTrue(app(ChecklistResolver::class)->for($i)->isRequired('social_insurance'));
    }

    public function test_bachelor_adds_experience_certificate(): void
    {
        $i = Instructor::factory()->bachelor()->for(User::factory()->instructor())->create();
        $plan = app(ChecklistResolver::class)->for($i);
        $this->assertTrue($plan->isRequired('experience'));
        $this->assertFalse($plan->isRequired('equivalency_bachelor'));
    }

    public function test_all_three_conditions_together(): void
    {
        $i = Instructor::factory()->foreignDegree()->privateSector()->bachelor()->for(User::factory()->instructor())->create();
        $plan = app(ChecklistResolver::class)->for($i);
        $this->assertTrue($plan->isRequired('equivalency_bachelor'));
        $this->assertTrue($plan->isRequired('social_insurance'));
        $this->assertTrue($plan->isRequired('experience'));
        $this->assertSame(
            ['civil_id', 'cv', 'degree_bachelor', 'transcript_bachelor', 'equivalency_bachelor', 'experience', 'social_insurance', 'salary_cert', 'iban', 'undertaking'],
            $this->codes($plan->required)
        );
    }
}
