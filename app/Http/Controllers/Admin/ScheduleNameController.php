<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ScheduleName;
use App\Models\Section;
use App\Models\Term;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScheduleNameController extends Controller
{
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

        return view('admin.schedule_names.index', [
            'names' => ScheduleName::query()->orderByRaw('kind is not null')->orderBy('name')->get(),
            'counts' => $counts, 'term' => $term,
        ]);
    }

    public function update(Request $request, ScheduleName $scheduleName): RedirectResponse
    {
        $this->authorize('import', Section::class);
        $data = $request->validate(['kind' => ['required', Rule::in(ScheduleName::KINDS)]]);
        if ($scheduleName->kind !== $data['kind']) {
            $scheduleName->update($data);
            AuditLog::record($request->user()->id, 'classify_schedule_name', $scheduleName, null, $data['kind']);
        }

        return redirect()->route('admin.schedule_names.index')->with('status', __('app.schedule_names.saved', ['name' => $scheduleName->name]));
    }
}
