<?php

use App\Models\Section;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Meetings on the hourly grid were stored with their 10-minute breaks (18:00-19:50 as 110
        // minutes, printed as 2.2 hours). Store the teaching time instead: 100 minutes, 2 hours.
        foreach (DB::table('section_meetings')->get(['id', 'starts_at', 'ends_at', 'minutes']) as $m) {
            [$fh, $fm] = array_map('intval', explode(':', $m->starts_at));
            [$th, $tm] = array_map('intval', explode(':', $m->ends_at));
            $minutes = Section::teachingMinutes(($th * 60 + $tm) - ($fh * 60 + $fm));
            if ($minutes > 0 && $minutes !== (int) $m->minutes) {
                DB::table('section_meetings')->where('id', $m->id)->update(['minutes' => $minutes]);
            }
        }

        // Weekly load of every application with assigned sections follows the corrected minutes.
        $totals = DB::table('assignments')
            ->join('section_meetings', 'section_meetings.section_id', '=', 'assignments.section_id')
            ->groupBy('assignments.application_id')
            ->select('assignments.application_id', DB::raw('SUM(section_meetings.minutes) as minutes'))
            ->get();
        foreach ($totals as $row) {
            DB::table('applications')->where('id', $row->application_id)->update(['weekly_minutes' => (int) $row->minutes]);
        }
    }

    public function down(): void
    {
        // The clock length can be rebuilt from the start and end times on the next import.
    }
};
