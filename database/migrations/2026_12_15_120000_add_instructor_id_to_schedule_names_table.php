<?php

use App\Models\ScheduleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A schedule name confirmed to be a registered applicant: the link is kept for every term.
        Schema::table('schedule_names', function (Blueprint $table) {
            $table->foreignId('instructor_id')->nullable()->after('kind')->constrained()->nullOnDelete();
        });

        // Names already identical to exactly one applicant's full name are linked straight away.
        $byKey = [];
        foreach (DB::table('instructors')->get(['id', 'full_name']) as $instructor) {
            $byKey[ScheduleName::keyFor($instructor->full_name)][] = $instructor->id;
        }
        foreach (DB::table('schedule_names')->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', ScheduleName::KIND_PART_TIME))->get() as $row) {
            if (count($byKey[$row->name_key] ?? []) === 1) {
                DB::table('schedule_names')->where('id', $row->id)->update(['instructor_id' => $byKey[$row->name_key][0], 'kind' => ScheduleName::KIND_PART_TIME]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('schedule_names', function (Blueprint $table) {
            $table->dropConstrainedForeignId('instructor_id');
        });
    }
};
