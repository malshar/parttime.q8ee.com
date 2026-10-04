<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Milestone 7a Task 1: copies each instructor's single legacy degree (the old
 * highest_degree/degree_title/degree_country/degree_obtained_on columns) into its highest-level
 * row of instructor_degrees. Query builder only (no models); used by the instructor_degrees
 * create-table migration while the legacy columns still exist, just before the next migration
 * drops them.
 */
class LegacyDegrees
{
    /** @return int the number of degree rows inserted */
    public static function copy(): int
    {
        $count = 0;

        DB::table('instructors')
            ->select('id', 'highest_degree', 'degree_title', 'degree_country', 'degree_obtained_on')
            ->whereNotNull('degree_title')
            ->orderBy('id')
            ->chunk(200, function ($instructors) use (&$count) {
                $now = now();
                foreach ($instructors as $instructor) {
                    DB::table('instructor_degrees')->insert([
                        'instructor_id' => $instructor->id,
                        'level' => $instructor->highest_degree,
                        'title' => $instructor->degree_title,
                        'country' => $instructor->degree_country,
                        'obtained_on' => $instructor->degree_obtained_on,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $count++;
                }
            });

        return $count;
    }
}
