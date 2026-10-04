<?php

namespace Tests\Unit;

use App\Models\Application;
use App\Models\Attestation;
use App\Models\AttestationWeek;
use App\Models\Term;
use App\Support\BackfillStudentTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackfillStudentTotalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfills_student_total_from_the_max_weekly_count(): void
    {
        $termA = Term::factory()->open()->create(['type' => 'first']);
        $withWeeks = Attestation::factory()->for(Application::factory()->approved()->for($termA))
            ->create(['student_total' => 0, 'generated_student_total' => 0]);
        AttestationWeek::factory()->for($withWeeks)->create(['week_number' => 1, 'student_count' => 35]);
        AttestationWeek::factory()->for($withWeeks)->create(['week_number' => 2, 'student_count' => 35]);
        AttestationWeek::factory()->for($withWeeks)->create(['week_number' => 3, 'student_count' => 20]);

        $termB = Term::factory()->open()->create(['type' => 'second']);
        $empty = Attestation::factory()->for(Application::factory()->approved()->for($termB))
            ->create(['student_total' => 0, 'generated_student_total' => 0]);

        $updated = BackfillStudentTotals::run();

        $this->assertSame(1, $updated);

        $withWeeks->refresh();
        $this->assertSame(35, $withWeeks->student_total);
        $this->assertSame(35, $withWeeks->generated_student_total);

        $empty->refresh();
        $this->assertSame(0, $empty->student_total);
        $this->assertSame(0, $empty->generated_student_total);
    }
}
