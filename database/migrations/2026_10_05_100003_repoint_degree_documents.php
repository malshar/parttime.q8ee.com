<?php

use App\Support\RepointDegreeDocuments;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        RepointDegreeDocuments::run();
    }

    public function down(): void
    {
        // Irreversible by design (spec §3.3): once the old `degree`/`equivalency` rows are deleted
        // and documents/exemptions/renewals point at per-level items, there is no information left
        // to reconstruct the original generic rows. No-op so a rollback does not error.
    }
};
