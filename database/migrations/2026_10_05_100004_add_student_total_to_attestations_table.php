<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attestations', function (Blueprint $table) {
            $table->unsignedInteger('student_total')->default(0)->after('admin_note');
            $table->unsignedInteger('generated_student_total')->default(0)->after('student_total');
        });
    }

    public function down(): void
    {
        Schema::table('attestations', function (Blueprint $table) {
            $table->dropColumn(['student_total', 'generated_student_total']);
        });
    }
};
