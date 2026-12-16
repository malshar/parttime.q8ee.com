<?php

namespace App\Services\Attestations;

use App\Models\Application;
use App\Models\Attestation;
use App\Models\AttestationWeek;
use App\Models\AuditLog;
use App\Models\Term;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Admin-facing operations around AttestationGenerator, each audited (spec §5, §7). */
final class AttestationService
{
    public function __construct(private AttestationGenerator $generator, private ApplicationWorkflow $workflow) {}

    /** Approved applications with at least one assignment and stage 2 complete (spec 5b §6), by instructor name. */
    public function listed(Term $term): Collection
    {
        return $this->approvedAssigned($term)->filter(fn ($a) => $this->workflow->stageTwoComplete($a))->values();
    }

    /** Approved and assigned but not yet listed; each application gets a `missing` attribute (labels). */
    public function awaitingDocuments(Term $term): Collection
    {
        return $this->approvedAssigned($term)->reject(fn ($a) => $this->workflow->stageTwoComplete($a))
            ->each(fn ($a) => $a->missing = $this->workflow->stageTwoMissing($a))->values();
    }

    private function approvedAssigned(Term $term): Collection
    {
        return $term->applications()->where('status', Application::STATUS_APPROVED)->has('assignments')->with('instructor')->get()
            ->sortBy(fn ($a) => $a->instructor->full_name)->values();
    }

    /**
     * Every attestation of the term for that month, whether or not its application is still listed (spec §5.1).
     *
     * @return Builder<Attestation>
     */
    public function monthAttestations(Term $term, int $year, int $month)
    {
        return Attestation::whereHas('application', fn ($q) => $q->where('term_id', $term->id))
            ->where(['year' => $year, 'month' => $month]);
    }

    /** @return array{year:int, month:int, index:int, label:string}|null */
    public function resolveMonth(Term $term, ?int $index): ?array
    {
        $months = $term->months();
        if ($months === []) {
            return null;
        }
        if ($index !== null) {
            foreach ($months as $m) {
                if ($m['index'] === $index) {
                    return $m;
                }
            }

            return null;
        }
        $today = Carbon::today();
        foreach ($months as $m) {
            if ($m['year'] === $today->year && $m['month'] === $today->month) {
                return $m;
            }
        }

        return $months[0];
    }

    public function generateMissing(Term $term, int $year, int $month, User $by): int
    {
        if (! $term->isOpen()) {
            throw new DomainException(__('app.attestations.term_closed'));
        }
        $n = 0;
        foreach ($this->listed($term) as $application) {
            if ($application->attestations()->where(['year' => $year, 'month' => $month])->exists()) {
                continue;
            }
            $attestation = $this->generator->generate($application, $year, $month, $by);
            AuditLog::record($by->id, 'generate_attestation', $attestation, null, 'new');
            $n++;
        }

        return $n;
    }

    public function regenerate(Attestation $attestation, User $by): Attestation
    {
        $this->assertEditable($attestation);
        if ($attestation->application->assignments()->doesntExist()) {
            throw new DomainException(__('app.attestations.no_assignments'));
        }
        $fresh = $this->generator->generate($attestation->application, (int) $attestation->year, (int) $attestation->month, $by);
        AuditLog::record($by->id, 'generate_attestation', $fresh, null, 'regenerated');

        return $fresh;
    }

    /**
     * Regenerates every generated month of every instructor in the term. An instructor whose
     * sections were all removed is left as is and counted as skipped.
     *
     * @return array{months:int, skipped:int, removed:int}
     */
    public function regenerateTerm(Term $term, User $by): array
    {
        if (! $term->isOpen()) {
            throw new DomainException(__('app.attestations.term_closed'));
        }

        return DB::transaction(function () use ($term, $by) {
            $out = ['months' => 0, 'skipped' => 0, 'removed' => 0];
            foreach (Application::where('term_id', $term->id)->whereHas('attestations')->get() as $application) {
                if ($application->assignments()->doesntExist()) {
                    $out['skipped']++;

                    continue;
                }
                $done = $this->regenerateAll($application, $by);
                $out['months'] += $done['months'];
                $out['removed'] += $done['removed'];
            }

            return $out;
        });
    }

    /**
     * Regenerates every month already generated for the application, from the current schedule.
     * Exported months are unlocked first. Manual edits on those months are lost. A month that now
     * falls after the term's last teaching day has no teaching in it and is removed.
     *
     * @return array{months:int, removed:int}
     */
    public function regenerateAll(Application $application, User $by): array
    {
        if (! $application->term->isOpen()) {
            throw new DomainException(__('app.attestations.term_closed'));
        }
        if ($application->assignments()->doesntExist()) {
            throw new DomainException(__('app.attestations.no_assignments'));
        }

        return DB::transaction(function () use ($application, $by) {
            $out = ['months' => 0, 'removed' => 0];
            foreach ($application->attestations()->orderBy('year')->orderBy('month')->get() as $attestation) {
                if ($application->term->monthIndex((int) $attestation->year, (int) $attestation->month) === null) {
                    AuditLog::record($by->id, 'delete_attestation', $attestation, null, "{$attestation->year}-{$attestation->month} outside term");
                    $attestation->delete();
                    $out['removed']++;

                    continue;
                }
                if ($attestation->isExported()) {
                    $this->unlock($attestation, $by);
                }
                $this->regenerate($attestation->refresh(), $by);
                $out['months']++;
            }

            return $out;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $weeks  week id => editable columns (minutes already converted)
     * @return list<string> changed column names, sorted
     */
    public function update(Attestation $attestation, array $weeks, User $by, ?int $studentTotal = null): array
    {
        return DB::transaction(function () use ($attestation, $weeks, $by, $studentTotal) {
            $attestation = Attestation::whereKey($attestation->id)->lockForUpdate()->with(['weeks', 'application.term'])->firstOrFail();
            $this->assertEditable($attestation);
            $matched = false;
            $changed = [];
            foreach ($attestation->weeks as $week) {
                if (! isset($weeks[$week->id])) {
                    continue;
                }
                $matched = true;
                $data = array_intersect_key($weeks[$week->id], array_flip(AttestationWeek::EDITABLE));
                foreach ($data as $col => $value) {
                    if ((string) $week->$col !== (string) $value) {
                        $changed[] = $col;
                    }
                }
                $week->fill($data)->save();
            }
            if (! $matched) {
                throw new DomainException(__('app.attestations.stale_form'));
            }
            // Fix 6: an empty/null posted total is not "leave it alone" but "reset to the generated
            // value" — otherwise clearing the field could never be used to undo a previous edit.
            $targetTotal = $studentTotal ?? (int) $attestation->generated_student_total;
            if ((int) $attestation->student_total !== $targetTotal) {
                $attestation->update(['student_total' => $targetTotal]);
                $changed[] = 'student_total';
            }
            $changed = array_values(array_unique($changed));
            sort($changed);
            if ($changed !== []) {
                // the instructor must not download a file that differs from the one approved
                $attestation->update(['approved_at' => null, 'approved_by' => null]);
                AuditLog::record($by->id, 'update_attestation', $attestation, null, implode(',', $changed));
            }

            return $changed;
        });
    }

    public function approve(Attestation $attestation, User $by): void
    {
        if ($attestation->isApproved()) {
            return;
        }
        $attestation->update(['approved_at' => now(), 'approved_by' => $by->id]);
        AuditLog::record($by->id, 'approve_attestation', $attestation);
    }

    public function withdrawApproval(Attestation $attestation, User $by): void
    {
        if (! $attestation->isApproved()) {
            return;
        }
        $attestation->update(['approved_at' => null, 'approved_by' => null]);
        AuditLog::record($by->id, 'unapprove_attestation', $attestation);
    }

    /** Approves every attestation of the month that is not approved yet. */
    public function approveMonth(Term $term, int $year, int $month, User $by): int
    {
        return DB::transaction(function () use ($term, $year, $month, $by) {
            $n = 0;
            foreach ($this->monthAttestations($term, $year, $month)->whereNull('approved_at')->get() as $attestation) {
                $this->approve($attestation, $by);
                $n++;
            }

            return $n;
        });
    }

    public function unlock(Attestation $attestation, User $by): void
    {
        if (! $attestation->application->term->isOpen()) {
            throw new DomainException(__('app.attestations.term_closed'));
        }
        if (! $attestation->isExported()) {
            throw new DomainException(__('app.attestations.not_exported'));
        }
        $attestation->update(['status' => Attestation::STATUS_GENERATED]);
        AuditLog::record($by->id, 'unlock_attestation', $attestation);
    }

    /** Called by every download; $format is docx | pdf | combined_pdf | combined_docx. */
    public function markExported(Attestation $attestation, User $by, string $format): void
    {
        $attestation->update(['status' => Attestation::STATUS_EXPORTED, 'exported_at' => now()]);
        AuditLog::record($by->id, 'export_attestation', $attestation, null, $format);
    }

    private function assertEditable(Attestation $attestation): void
    {
        if (! $attestation->application->term->isOpen()) {
            throw new DomainException(__('app.attestations.term_closed'));
        }
        if ($attestation->isExported()) {
            throw new DomainException(__('app.attestations.locked'));
        }
    }
}
