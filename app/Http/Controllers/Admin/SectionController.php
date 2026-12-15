<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScheduleName;
use App\Models\Section;
use App\Models\Term;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SectionController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Section::class);
        $term = $request->filled('term') ? Term::findOrFail($request->term) : Term::current();
        $filters = $request->only(['reference', 'course', 'name', 'instructor']);
        $kinds = ScheduleName::kinds();
        $kind = in_array($request->query('kind'), [...ScheduleName::KINDS, 'unclassified'], true) ? $request->query('kind') : null;
        $sections = $term
            ? $term->sections()->with(['meetings', 'assignment.application.instructor'])
                ->filter($filters)
                ->when($request->boolean('unassigned'), fn ($q) => $q->doesntHave('assignment'))
                ->orderedByReference()->get()
                // "Unassigned" means waiting for a part-timer: a faculty member's section never is.
                ->when($request->boolean('unassigned'), fn ($c) => $c->reject(fn (Section $s) => $s->isFacultyOnly($kinds)))
                ->when($kind, fn ($c) => $c->filter(fn (Section $s) => $kind === 'unclassified'
                    ? filled($s->scheduled_instructor) && $s->scheduleKind($kinds) === null
                    : $s->scheduleKind($kinds) === $kind))
                ->values()
            : collect();

        return view('admin.sections.index', [
            'term' => $term, 'sections' => $sections, 'filters' => $filters, 'kinds' => $kinds, 'kind' => $kind,
            'terms' => Term::orderByDesc('teaching_starts_on')->get(),
        ]);
    }
}
