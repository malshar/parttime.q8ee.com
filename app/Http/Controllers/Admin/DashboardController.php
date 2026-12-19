<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Attestation;
use App\Models\ScheduleName;
use App\Models\Term;
use App\Services\ApplicationWorkflow;
use App\Services\Attestations\AttestationService;
use Carbon\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private AttestationService $attestations, private ApplicationWorkflow $workflow) {}

    public function index(): View
    {
        $term = Term::current();
        $base = Application::with(['instructor', 'term'])->when($term, fn ($q) => $q->where('term_id', $term->id));

        $department = (clone $base)->whereIn('status', [Application::STATUS_SUBMITTED, Application::STATUS_UNDER_REVIEW])->orderBy('submitted_at')->get();
        $committee = (clone $base)->where('status', Application::STATUS_COMPLETE)->orderBy('complete_at')->get();

        $awaitingDocuments = collect();
        if ($term) {
            $awaitingDocuments = (clone $base)->where('status', Application::STATUS_APPROVED)->get()
                ->reject(fn ($a) => $this->workflow->stageTwoComplete($a))
                ->each(fn ($a) => $a->missing = $this->workflow->stageTwoMissing($a))->values();
        }

        $alerts = collect();
        if ($term) {
            $toConfirm = (clone $base)->get()
                ->filter(fn ($a) => in_array('review', array_column($this->workflow->stageSummary($a), 'state'), true))->count();
            if ($toConfirm > 0) {
                $alerts->push(['text' => __('app.review.alert_to_confirm', ['n' => $toConfirm]), 'url' => route('admin.applications.index', ['term' => $term->id, 'docs' => 'review'])]);
            }
            foreach ($term->applications()->where('status', Application::STATUS_APPROVED)->doesntHave('assignments')->with('instructor')->get() as $a) {
                $alerts->push(['text' => __('app.review.alert_unassigned', ['name' => $a->instructor->full_name]), 'url' => route('admin.assignments.index', ['term' => $term->id])]);
            }
            $kinds = ScheduleName::kinds();
            $unclassified = $term->sections()->whereNotNull('scheduled_instructor')->pluck('scheduled_instructor')
                ->map(fn ($name) => ScheduleName::keyFor($name))->unique()
                ->filter(fn ($key) => $key !== '' && ($kinds[$key] ?? null) === null)->count();
            if ($unclassified > 0) {
                $alerts->push(['text' => __('app.schedule_names.alert_unclassified', ['n' => $unclassified]), 'url' => route('admin.schedule_names.index')]);
            }
            foreach ($term->sections()->where('missing_since_import', true)->get() as $s) {
                $alerts->push(['text' => __('app.review.alert_missing_section', ['section' => $s->course_code.' / '.$s->section_number]), 'url' => route('admin.sections.index', ['term' => $term->id])]);
            }

            $listedIds = $this->attestations->listed($term)->pluck('id');
            $today = Carbon::today();
            foreach ($term->months() as $m) {
                $start = Carbon::create($m['year'], $m['month'], 1);
                $url = route('admin.attestations.index', ['term' => $term->id, 'month' => $m['index']]);
                if ($start->lte($today) && $listedIds->isNotEmpty()) {
                    // "missing" is about listed applications only: they are the ones "generate missing" would create.
                    $missing = $listedIds->count() - Attestation::whereIn('application_id', $listedIds)->where(['year' => $m['year'], 'month' => $m['month']])->count();
                    if ($missing > 0) {
                        $alerts->push(['text' => __('app.attestations.alert_missing', ['n' => $missing, 'month' => $m['label']]), 'url' => $url]);
                    }
                }
                if ($start->copy()->endOfMonth()->lt($today)) {
                    // "unexported" covers every attestation of the month, listed or not.
                    $pending = $this->attestations->monthAttestations($term, $m['year'], $m['month'])->where('status', Attestation::STATUS_GENERATED)->count();
                    if ($pending > 0) {
                        $alerts->push(['text' => __('app.attestations.alert_unexported', ['n' => $pending, 'month' => $m['label']]), 'url' => $url]);
                    }
                }
            }
        }

        $counts = Application::whereHas('term', fn ($q) => $q->open())
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $backup = $this->backupStatus();

        return view('admin.dashboard', compact('department', 'committee', 'awaitingDocuments', 'alerts', 'counts', 'term', 'backup'));
    }

    /**
     * The last nightly backup as recorded by deploy/parttime-q8ee-backup.sh.
     *
     * @return array{at: ?Carbon, healthy: bool}
     */
    private function backupStatus(): array
    {
        $file = (string) config('services.backup.status_file');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data) || empty($data['at'])) {
            return ['at' => null, 'healthy' => false];
        }
        try {
            $at = Carbon::parse($data['at']);
        } catch (\Throwable) {
            return ['at' => null, 'healthy' => false];
        }

        return ['at' => $at, 'healthy' => ($data['ok'] ?? false) === true && $at->gt(now()->subHours(36))];
    }
}
