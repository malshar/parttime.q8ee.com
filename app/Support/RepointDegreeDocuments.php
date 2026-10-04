<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Spec §3.3 / Task 2 brief: re-points documents, checklist_exemptions and checklist_renewals
 * rows that still reference the old generic `degree`/`equivalency` checklist items to the
 * per-level item (`degree_<highest>` / `equivalency_<highest>`) matching each instructor's
 * highest degree — the only level the old single-row profile described. The old items are then
 * deleted. Runs in one transaction, never deletes a document or its file, is a no-op once the
 * old items are already gone (idempotent), and never overwrites a per-level item that already
 * exists (e.g. because the seeder already ran) — it only inserts the minimal rows that are
 * missing.
 */
class RepointDegreeDocuments
{
    public static function run(): void
    {
        DB::transaction(function () {
            $old = DB::table('checklist_items')->whereIn('code', ['degree', 'equivalency'])->pluck('id', 'code');
            if ($old->isEmpty()) {
                return;
            }

            // Ensure the per-level items exist (the seeder may not have run yet on a fresh
            // deploy): insert minimal rows only when missing — never overwrite an item the
            // seeder has already correctly populated. The seeder that follows fixes these
            // minimal rows' labels/sort order/condition.
            foreach (['bachelor', 'master', 'phd'] as $level) {
                foreach (['degree', 'equivalency'] as $kind) {
                    $code = "{$kind}_{$level}";
                    if (DB::table('checklist_items')->where('code', $code)->exists()) {
                        continue;
                    }
                    DB::table('checklist_items')->insert([
                        'code' => $code, 'label_ar' => $code, 'sort_order' => 99, 'provided_by' => 'applicant',
                        'condition' => 'never', 'stage' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            $new = DB::table('checklist_items')->where('code', 'like', 'degree_%')
                ->orWhere('code', 'like', 'equivalency_%')->pluck('id', 'code');

            foreach (['documents', 'checklist_exemptions', 'checklist_renewals'] as $table) {
                $rows = DB::table($table)->join('applications', "{$table}.application_id", '=', 'applications.id')
                    ->join('instructors', 'applications.instructor_id', '=', 'instructors.id')
                    ->whereIn("{$table}.checklist_item_id", $old->values())
                    ->select("{$table}.id", "{$table}.checklist_item_id", 'instructors.highest_degree')->get();
                foreach ($rows as $r) {
                    $kind = $r->checklist_item_id === $old['degree'] ? 'degree' : 'equivalency';
                    DB::table($table)->where('id', $r->id)->update(['checklist_item_id' => $new["{$kind}_{$r->highest_degree}"]]);
                }
            }

            DB::table('checklist_items')->whereIn('id', $old->values())->delete();
        });
    }
}
