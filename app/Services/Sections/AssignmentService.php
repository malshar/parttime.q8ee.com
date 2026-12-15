<?php

namespace App\Services\Sections;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\ScheduleName;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use App\Support\ArabicNameNormaliser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AssignmentService
{
    public function assign(Section $section, Application $application, User $admin, ?string $auditDetails = null): Assignment
    {
        if ($application->status !== Application::STATUS_APPROVED) {
            throw new \DomainException(__('app.assignments.not_approved'));
        }
        if ($application->term_id !== $section->term_id) {
            throw new \DomainException(__('app.assignments.other_term'));
        }
        if (! $section->term->isOpen()) {
            throw new \DomainException(__('app.applications.term_closed'));
        }
        if ($section->assignment()->exists()) {
            throw new \DomainException(__('app.assignments.already_assigned'));
        }

        return DB::transaction(function () use ($section, $application, $admin, $auditDetails) {
            try {
                $a = Assignment::create(['application_id' => $application->id, 'section_id' => $section->id, 'created_by' => $admin->id]);
            } catch (UniqueConstraintViolationException) {
                throw new \DomainException(__('app.assignments.already_assigned'));
            }
            $this->recomputeHours($application);
            AuditLog::record($admin->id, 'assign_section', $section, null, $auditDetails);

            return $a;
        });
    }

    public function unassign(Section $section, User $admin): void
    {
        if (! $section->term->isOpen()) {
            throw new \DomainException(__('app.applications.term_closed'));
        }
        $assignment = $section->assignment;
        if (! $assignment) {
            throw new \DomainException(__('app.assignments.not_assigned'));
        }
        DB::transaction(function () use ($assignment, $section, $admin) {
            $application = $assignment->application;
            $assignment->delete();
            $this->recomputeHours($application);
            AuditLog::record($admin->id, 'unassign_section', $section);
        });
    }

    public function recomputeHours(Application $application): void
    {
        $minutes = 0;
        foreach ($application->sections()->with('meetings')->get() as $s) {
            $minutes += $s->weeklyMinutes();
        }
        $application->update(['weekly_minutes' => $minutes]);
    }

    /**
     * Unassigned sections whose schedule name is an approved instructor of the term: either the
     * name was confirmed by the admin to be that applicant, or it equals exactly one full name.
     *
     * @return array<int, int> section_id => application_id
     */
    public function suggestionsFor(Term $term): array
    {
        $byName = [];
        $byInstructor = [];
        foreach ($term->applications()->where('status', Application::STATUS_APPROVED)->with('instructor')->get() as $app) {
            $byName[ArabicNameNormaliser::normalise($app->instructor->full_name)][] = $app->id;
            $byInstructor[$app->instructor_id] = $app->id;
        }
        // A confirmed link wins over the spelling: the admin said who this name is.
        foreach (ScheduleName::query()->whereNotNull('instructor_id')->get(['name_key', 'instructor_id']) as $linked) {
            $byName[$linked->name_key] = isset($byInstructor[$linked->instructor_id]) ? [$byInstructor[$linked->instructor_id]] : [];
        }
        $out = [];
        $kinds = ScheduleName::kinds();
        foreach ($term->sections()->doesntHave('assignment')->whereNotNull('scheduled_instructor')->get() as $section) {
            if ($section->scheduleKind($kinds) === ScheduleName::KIND_FACULTY) {
                continue;
            }
            $ids = $byName[ArabicNameNormaliser::normalise($section->scheduled_instructor)] ?? [];
            if (count($ids) === 1) {
                $out[$section->id] = $ids[0];
            }
        }

        return $out;
    }

    /**
     * Assign every unassigned section whose schedule names exactly one approved instructor of
     * the term. The schedule is the official report, so a unique exact name match needs no
     * manual step; anything else stays for the assignments page. With $only, only that
     * application's sections are assigned (used when it has just been approved).
     *
     * @return int number of sections assigned
     */
    public function autoAssign(Term $term, User $admin, ?Application $only = null): int
    {
        if (! $term->isOpen()) {
            return 0;
        }
        $suggestions = $this->suggestionsFor($term);
        if ($only !== null) {
            $suggestions = array_filter($suggestions, fn (int $applicationId) => $applicationId === $only->id);
        }
        if ($suggestions === []) {
            return 0;
        }
        $sections = Section::with('term')->findMany(array_keys($suggestions))->keyBy('id');
        $applications = Application::findMany(array_unique($suggestions))->keyBy('id');
        $count = 0;
        foreach ($suggestions as $sectionId => $applicationId) {
            try {
                $this->assign($sections[$sectionId], $applications[$applicationId], $admin, 'auto');
                $count++;
            } catch (\DomainException) {
                // Taken or changed in the meantime: left for manual assignment.
            }
        }

        return $count;
    }
}
