<?php

namespace App\Models;

use App\Support\ArabicNameNormaliser;
use App\Support\NameMatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An instructor name as it appears in the imported schedules, classified once as a faculty
 * member or a part-time instructor. The classification is global: it applies to every term,
 * past and future. A name not classified yet has a null kind.
 */
class ScheduleName extends Model
{
    public const KIND_FACULTY = 'faculty';

    public const KIND_PART_TIME = 'part_time';

    public const KINDS = [self::KIND_FACULTY, self::KIND_PART_TIME];

    protected $fillable = ['name_key', 'name', 'kind', 'instructor_id'];

    /** The registered applicant this name was confirmed to be, if any. */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    /**
     * Applicants whose name resembles this one (first and last name agree), for the admin to
     * confirm. Empty once the name is linked or classified as faculty.
     *
     * @param  iterable<Instructor>  $instructors
     * @return list<Instructor>
     */
    public function candidates(iterable $instructors): array
    {
        if ($this->instructor_id !== null || $this->kind === self::KIND_FACULTY) {
            return [];
        }
        $out = [];
        foreach ($instructors as $instructor) {
            if (NameMatcher::alike($this->name, $instructor->full_name)) {
                $out[] = $instructor;
            }
        }

        return $out;
    }

    /**
     * Links every unlinked, non-faculty name that confidently matches exactly one applicant.
     * A name that fits two applicants is left for the admin to decide.
     *
     * @return list<array{name: string, applicant: string}> the links made
     */
    public static function autoLink(): array
    {
        $instructors = Instructor::query()->get(['id', 'full_name']);
        $made = [];
        $names = self::query()->whereNull('instructor_id')
            ->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', self::KIND_FACULTY))->get();
        foreach ($names as $scheduleName) {
            $matches = $instructors->filter(fn (Instructor $i) => NameMatcher::confident($scheduleName->name, $i->full_name))->values();
            if ($matches->count() !== 1) {
                continue;
            }
            $scheduleName->update(['instructor_id' => $matches[0]->id, 'kind' => self::KIND_PART_TIME]);
            $made[] = ['name' => $scheduleName->name, 'applicant' => $matches[0]->full_name];
        }

        return $made;
    }

    public static function keyFor(?string $name): string
    {
        return ArabicNameNormaliser::normalise($name);
    }

    /** @return array<string, ?string> name key => kind */
    public static function kinds(): array
    {
        return self::query()->pluck('kind', 'name_key')->all();
    }

    /**
     * Remember every new name. A new name that is the full name of a registered part-time
     * applicant is classified as part-time; any other new name waits for the admin.
     *
     * @param  iterable<?string>  $names
     */
    public static function record(iterable $names): void
    {
        $seen = [];
        foreach ($names as $name) {
            $key = self::keyFor($name);
            if ($key !== '') {
                $seen[$key] ??= trim((string) $name);
            }
        }
        if ($seen === []) {
            return;
        }
        $known = self::query()->whereIn('name_key', array_keys($seen))->pluck('name_key')->flip();
        $new = array_diff_key($seen, $known->all());
        if ($new === []) {
            return;
        }
        $applicants = [];
        foreach (Instructor::query()->pluck('full_name', 'id') as $id => $fullName) {
            $applicants[self::keyFor($fullName)][] = $id;
        }
        foreach ($new as $key => $name) {
            $ids = $applicants[$key] ?? [];
            self::create([
                'name_key' => $key, 'name' => $name, 'kind' => $ids === [] ? null : self::KIND_PART_TIME,
                'instructor_id' => count($ids) === 1 ? $ids[0] : null,
            ]);
        }
    }
}
