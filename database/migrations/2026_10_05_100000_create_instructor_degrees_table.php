<?php

use App\Support\LegacyDegrees;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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

        LegacyDegrees::copy();
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_degrees');
    }
};
