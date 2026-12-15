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
        // One row per instructor name seen in an imported schedule, classified once as faculty
        // or part-time. Not tied to a term: the classification holds for every term.
        Schema::create('schedule_names', function (Blueprint $table) {
            $table->id();
            $table->string('name_key')->unique();
            $table->string('name');
            $table->string('kind', 20)->nullable();
            $table->timestamps();
        });

        ScheduleName::record(DB::table('sections')->whereNotNull('scheduled_instructor')->distinct()->pluck('scheduled_instructor')->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_names');
    }
};
