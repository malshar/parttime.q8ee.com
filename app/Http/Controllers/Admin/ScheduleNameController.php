<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Instructor;
use App\Models\ScheduleName;
use App\Models\Section;
use App\Models\Term;
use App\Services\Sections\AssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScheduleNameController extends Controller
{
    public function __construct(private AssignmentService $assignments) {}

    /** Every name seen in the imported schedules: the unclassified first, then by name. */
    public function index(): View
    {
        $this->authorize('viewAny', Section::class);
        $term = Term::current();
        $counts = [];
        foreach ($term ? $term->sections()->whereNotNull('scheduled_instructor')->pluck('scheduled_instructor') : [] as $name) {
            $key = ScheduleName::keyFor($name);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $names = ScheduleName::query()->with('instructor')->orderByRaw('kind is not null')->orderBy('name')->get();
        $instructors = Instructor::query()->orderBy('full_name')->get(['id', 'full_name']);

        return view('admin.schedule_names.index', [
            'names' => $names, 'counts' => $counts, 'term' => $term, 'instructors' => $instructors,
            'candidates' => $names->mapWithKeys(fn (ScheduleName $n) => [$n->id => $n->candidates($instructors)]),
        ]);
    }

    public function update(Request $request, ScheduleName $scheduleName): RedirectResponse
    {
        $this->authorize('import', Section::class);
        $data = $request->validate(['kind' => ['required', Rule::in(ScheduleName::KINDS)]]);
        if ($scheduleName->kind !== $data['kind']) {
            // A faculty member is not an applicant: classifying as faculty drops any confirmed link.
            $scheduleName->update($data + ($data['kind'] === ScheduleName::KIND_FACULTY ? ['instructor_id' => null] : []));
            AuditLog::record($request->user()->id, 'classify_schedule_name', $scheduleName, null, $data['kind']);
        }

        return redirect()->route('admin.schedule_names.index')->with('status', __('app.schedule_names.saved', ['name' => $scheduleName->name]));
    }

    /** Match every name that confidently fits one applicant, then assign their sections. */
    public function autoMatch(Request $request): RedirectResponse
    {
        $this->authorize('import', Section::class);
        $made = ScheduleName::autoLink();
        foreach ($made as $link) {
            AuditLog::record($request->user()->id, 'link_schedule_name', null, null, "auto: {$link['name']} = {$link['applicant']}");
        }
        $term = Term::current();
        $assigned = $term ? $this->assignments->autoAssign($term, $request->user()) : 0;
        $status = $made === []
            ? __('app.schedule_names.auto_none')
            : __('app.schedule_names.auto_done', ['n' => count($made), 'list' => implode('، ', array_map(fn ($l) => $l['name'].' = '.$l['applicant'], $made))]);
        if ($assigned > 0) {
            $status .= ' '.__('app.sections.auto_assigned', ['count' => $assigned]);
        }

        return redirect()->route('admin.schedule_names.index')->with('status', $status);
    }

    /** Confirm that a schedule name is this registered applicant; remembered for every term. */
    public function link(Request $request, ScheduleName $scheduleName): RedirectResponse
    {
        $this->authorize('import', Section::class);
        $data = $request->validate(['instructor_id' => ['required', 'integer', 'exists:instructors,id']]);
        $instructor = Instructor::findOrFail($data['instructor_id']);
        $scheduleName->update(['instructor_id' => $instructor->id, 'kind' => ScheduleName::KIND_PART_TIME]);
        AuditLog::record($request->user()->id, 'link_schedule_name', $scheduleName, null, (string) $instructor->id);

        $term = Term::current();
        $assigned = $term ? $this->assignments->autoAssign($term, $request->user()) : 0;
        $status = __('app.schedule_names.linked', ['name' => $scheduleName->name, 'applicant' => $instructor->full_name]);
        if ($assigned > 0) {
            $status .= ' '.__('app.sections.auto_assigned', ['count' => $assigned]);
        }

        return redirect()->route('admin.schedule_names.index')->with('status', $status);
    }

    /** Undo a confirmed link. Sections already assigned stay assigned. */
    public function unlink(Request $request, ScheduleName $scheduleName): RedirectResponse
    {
        $this->authorize('import', Section::class);
        if ($scheduleName->instructor_id !== null) {
            $scheduleName->update(['instructor_id' => null]);
            AuditLog::record($request->user()->id, 'unlink_schedule_name', $scheduleName);
        }

        return redirect()->route('admin.schedule_names.index')->with('status', __('app.schedule_names.unlinked', ['name' => $scheduleName->name]));
    }
}
