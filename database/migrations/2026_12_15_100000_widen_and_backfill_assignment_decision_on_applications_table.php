<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The assignment decision is now filled from the committee reference (60 characters).
        Schema::table('applications', function (Blueprint $table) {
            $table->string('assignment_decision_number', 60)->nullable()->change();
        });

        // Approved applications still missing the decision take it from their year's approval.
        // Values entered by hand are left alone.
        $rows = DB::table('applications')
            ->join('committee_approvals', 'committee_approvals.id', '=', 'applications.approval_id')
            ->where('applications.status', 'approved')
            ->where(fn ($q) => $q->whereNull('applications.assignment_decision_number')->orWhere('applications.assignment_decision_number', '')
                ->orWhereNull('applications.assignment_decision_date'))
            ->get(['applications.id', 'applications.assignment_decision_number as number', 'applications.assignment_decision_date as date',
                'committee_approvals.committee_reference as reference', 'committee_approvals.committee_met_on as met_on']);
        foreach ($rows as $row) {
            DB::table('applications')->where('id', $row->id)->update([
                'assignment_decision_number' => $row->number ?: $row->reference,
                'assignment_decision_date' => $row->date ?? $row->met_on,
            ]);
        }
    }

    public function down(): void
    {
        // The backfilled values are indistinguishable from entered ones and stay. The column is
        // not narrowed back, since longer references would be cut.
    }
};
