<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ChecklistItem;
use App\Models\Instructor;

class ChecklistResolver
{
    public function for(Instructor $instructor, ?Application $application = null): ChecklistPlan
    {
        $items = ChecklistItem::orderBy('sort_order')->get()->reject(fn ($i) => $i->isRetired())->values();

        $applicable = $items->filter(fn ($i) => ! $i->isDepartment() && $i->appliesTo($instructor, $application));
        $required = $applicable->reject(fn ($i) => $i->optional);

        return new ChecklistPlan(
            required: $required->sortBy([['stage', 'asc'], ['sort_order', 'asc']])->values(),
            department: $items->filter(fn ($i) => $i->isDepartment())->values(),
            notApplicable: $items->filter(fn ($i) => ! $i->isDepartment() && ! $i->appliesTo($instructor, $application))->values(),
            optional: $applicable->filter(fn ($i) => $i->optional)->values(),
            stage1: $required->where('stage', ChecklistItem::STAGE_COMMITTEE)->values(),
            stage2: $required->where('stage', ChecklistItem::STAGE_AFTER_APPROVAL)->values(),
        );
    }
}
