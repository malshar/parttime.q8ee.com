<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The instructor reviews and edits their attestation, then an admin approves it. Once
        // approved, the instructor can download it and can no longer change it.
        Schema::table('attestations', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable()->after('exported_at');
            // set when the instructor changes their own attestation, so the admin sees it before approving
            $table->timestamp('instructor_edited_at')->nullable()->after('approved_at');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attestations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approved_at', 'instructor_edited_at']);
        });
    }
};
