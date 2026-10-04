<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Milestone 7a Task 1: one degree row per level held, instead of a single highest-degree set of
// columns on instructors. The legacy columns are copied into a row here and dropped in the next
// migration, so this one must run first.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instructor_degrees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_id')->constrained()->cascadeOnDelete();
            $table->string('level', 10);
            $table->string('title', 150);
            $table->char('country', 2);
            $table->date('obtained_on');
            $table->timestamps();
            $table->unique(['instructor_id', 'level']);
        });

        // Query-builder only (no models): copy each instructor's single legacy degree into its
        // highest-level row. Never touches documents or files.
        DB::table('instructors')
            ->select('id', 'highest_degree', 'degree_title', 'degree_country', 'degree_obtained_on')
            ->whereNotNull('degree_title')
            ->orderBy('id')
            ->chunk(200, function ($instructors) {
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
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_degrees');
    }
};
