<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Old code → official Check List line (spec §3.2 Task 2 brief), used once here to preserve
     * each currently-official item's line before the boolean `official` flag is dropped. The
     * seeder that runs right after this migration re-asserts `official_line` for every row
     * (including the new per-degree codes) from the spec's own table, so this map only has to be
     * correct for the rows that exist today.
     */
    private const LINES = [
        'schedule' => 1, 'assignment_letter' => 2, 'attestation' => 3, 'civil_id' => 4,
        'degree' => 5, 'equivalency' => 6, 'social_insurance' => 7, 'experience' => 8,
        'salary_cert' => 9, 'iban' => 10, 'employer_approval' => 11, 'undertaking' => 12,
    ];

    public function up(): void
    {
        Schema::table('checklist_items', function (Blueprint $table) {
            $table->unsignedTinyInteger('official_line')->nullable()->after('exemptable');
        });

        foreach (self::LINES as $code => $line) {
            DB::table('checklist_items')->where('code', $code)->update(['official_line' => $line]);
        }

        Schema::table('checklist_items', function (Blueprint $table) {
            $table->dropColumn('official');
        });
    }

    public function down(): void
    {
        Schema::table('checklist_items', function (Blueprint $table) {
            $table->boolean('official')->default(true)->after('exemptable');
        });

        DB::table('checklist_items')->update(['official' => DB::raw('(official_line is not null)')]);

        Schema::table('checklist_items', function (Blueprint $table) {
            $table->dropColumn('official_line');
        });
    }
};
