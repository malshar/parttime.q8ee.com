<?php

use App\Models\Section;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Meetings off the hourly grid kept odd minutes (18:00-19:20 as 80
        // minutes, printed as 1.6 hours). Teaching time is counted in half periods: 75 minutes, 1.5 hours.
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
