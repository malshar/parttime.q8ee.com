<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Milestone 7a Task 5: attestations generated before the student_total/generated_student_total
 * columns existed default to 0, which would print as the student total on their (خ-3) PDF until
 * regenerated. Backfills both columns from MAX(student_count) over each attestation's weeks —
 * each week's student_count already sums that week's sections, so the maximum over the weeks
 * approximates the per-course sum used by the new totals() (see AttestationGenerator). Query
 * builder only (no models); used by the student_total migration. An attestation with no weeks is
 * left untouched (its default of 0 is already correct).
 */
class BackfillStudentTotals
{
    /** @return int the number of attestations updated */
    public static function run(): int
    {
        $count = 0;

        DB::table('attestation_weeks')
            ->select('attestation_id', DB::raw('MAX(student_count) as m'))
            ->groupBy('attestation_id')
            ->orderBy('attestation_id')
            ->chunk(200, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    DB::table('attestations')->where('id', $row->attestation_id)->update([
                        'student_total' => $row->m,
                        'generated_student_total' => $row->m,
                    ]);
                    $count++;
                }
            });

        return $count;
    }
}
