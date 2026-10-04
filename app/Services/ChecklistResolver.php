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
        $notApplicable = $items->filter(fn ($i) => ! $i->isDepartment() && ! $i->appliesTo($instructor, $application)
            && ! $this->isPendingAssignment($i) && ! $this->isHiddenPerLevelNoise($i, $instructor));

        return new ChecklistPlan(
            required: $required->sortBy([['stage', 'asc'], ['sort_order', 'asc']])->values(),
            department: $items->filter(fn ($i) => $i->isDepartment())->values(),
            notApplicable: $notApplicable->values(),
            optional: $applicable->filter(fn ($i) => $i->optional)->values(),
            stage1: $required->where('stage', ChecklistItem::STAGE_COMMITTEE)->values(),
            stage2: $required->where('stage', ChecklistItem::STAGE_AFTER_APPROVAL)->values(),
        );
    }

    /** Fix 2: an `assigned` item that does not (yet) apply is pending, not "not applicable" — it is simply absent until assignment. */
    private function isPendingAssignment(ChecklistItem $item): bool
    {
        return $item->condition === 'assigned';
    }

    /**
     * Fix 3: a `holds_<level>`/`foreign_<level>` item is noise once that level is not held at all —
     * it never becomes relevant, so it is hidden rather than listed as "not applicable". A held
     * level with a local (Kuwaiti) degree still lists its equivalency item as not applicable.
     */
    private function isHiddenPerLevelNoise(ChecklistItem $item, Instructor $instructor): bool
    {
        if (! preg_match('/^(?:holds|foreign)_(bachelor|master|phd)$/', $item->condition, $m)) {
            return false;
        }

        return ! $instructor->holds($m[1]);
    }
}
