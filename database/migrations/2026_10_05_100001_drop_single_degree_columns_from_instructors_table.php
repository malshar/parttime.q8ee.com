<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Separate Schema::table calls per column: SQLite's column drop (used by tests) is
        // happier dropping one column at a time than several in the same blueprint.
        Schema::table('instructors', function (Blueprint $table) {
            $table->dropColumn('degree_title');
        });
        Schema::table('instructors', function (Blueprint $table) {
            $table->dropColumn('degree_country');
        });
        Schema::table('instructors', function (Blueprint $table) {
            $table->dropColumn('degree_obtained_on');
        });
    }

    public function down(): void
    {
        Schema::table('instructors', function (Blueprint $table) {
            $table->string('degree_title', 150)->nullable();
        });
        Schema::table('instructors', function (Blueprint $table) {
            $table->char('degree_country', 2)->nullable();
        });
        Schema::table('instructors', function (Blueprint $table) {
            $table->date('degree_obtained_on')->nullable();
        });

        DB::table('instructors')
            ->select('id', 'highest_degree')
            ->orderBy('id')
            ->chunk(200, function ($instructors) {
                foreach ($instructors as $instructor) {
                    $degree = DB::table('instructor_degrees')
                        ->where('instructor_id', $instructor->id)
                        ->where('level', $instructor->highest_degree)
                        ->first();
                    if ($degree === null) {
                        continue;
                    }
                    DB::table('instructors')->where('id', $instructor->id)->update([
                        'degree_title' => $degree->title,
                        'degree_country' => $degree->country,
                        'degree_obtained_on' => $degree->obtained_on,
                    ]);
                }
            });
    }
};
