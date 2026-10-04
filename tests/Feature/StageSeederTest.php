<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ChecklistItem;
use App\Models\Document;
use Database\Seeders\ChecklistItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StageSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_items_carry_stage_exemptable_and_official_line(): void
    {
        $this->seed(ChecklistItemSeeder::class);
        $this->seed(ChecklistItemSeeder::class); // idempotent
        $this->assertDatabaseCount('checklist_items', 21);

        $expected = [
            'assignment_letter' => [0, false, 2], 'attestation' => [0, false, 3],
            'civil_id' => [1, false, 4], 'cv' => [1, false, null],
            'degree_bachelor' => [1, false, 5], 'degree_master' => [1, false, 5], 'degree_phd' => [1, false, 5],
            'transcript_bachelor' => [1, true, null], 'transcript_master' => [1, true, null], 'transcript_phd' => [1, true, null],
            'equivalency_bachelor' => [1, false, 6], 'equivalency_master' => [1, false, 6], 'equivalency_phd' => [1, false, 6],
            'social_insurance' => [2, false, 7], 'experience' => [1, false, 8],
            'salary_cert' => [2, false, 9], 'iban' => [2, false, 10],
            'employer_approval' => [2, false, 11], 'undertaking' => [2, false, 12],
            'timetable' => [2, false, 1], 'schedule' => [0, false, null],
        ];
        foreach ($expected as $code => [$stage, $exemptable, $line]) {
            $item = ChecklistItem::where('code', $code)->firstOrFail();
            $this->assertSame($stage, (int) $item->stage, $code);
            $this->assertSame($exemptable, (bool) $item->exemptable, $code);
            $this->assertSame($line, $item->official_line, $code);
            $this->assertFalse((bool) $item->optional, "$code must not be optional any more");
        }
        $this->assertSame(
            ['civil_id', 'cv', 'degree_bachelor', 'degree_master', 'degree_phd',
                'transcript_bachelor', 'transcript_master', 'transcript_phd',
                'equivalency_bachelor', 'equivalency_master', 'equivalency_phd', 'experience'],
            ChecklistItem::where('stage', 1)->orderBy('sort_order')->pluck('code')->all()
        );
        $this->assertSame(
            ['social_insurance', 'salary_cert', 'iban', 'employer_approval', 'undertaking', 'timetable'],
            ChecklistItem::where('stage', 2)->orderBy('sort_order')->pluck('code')->all()
        );
    }

    public function test_items_carry_condition_never_for_retired_rows(): void
    {
        $this->seed(ChecklistItemSeeder::class);
        $this->assertSame('never', ChecklistItem::where('code', 'employer_approval')->value('condition'));
        $this->assertSame('never', ChecklistItem::where('code', 'schedule')->value('condition'));
        $this->assertFalse(Schema::hasColumn('checklist_items', 'official'));
    }

    public function test_documents_unique_key_includes_part(): void
    {
        $this->seed(ChecklistItemSeeder::class);
        $app = Application::factory()->create();
        Document::factory()->for($app)->forItem('degree_master')->create(['version' => 1, 'part' => 1]);
        Document::factory()->for($app)->forItem('degree_master')->create(['version' => 1, 'part' => 2]);
        $this->assertDatabaseCount('documents', 2);
    }
}
