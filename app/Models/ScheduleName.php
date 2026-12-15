<?php

namespace App\Models;

use App\Support\ArabicNameNormaliser;
use Illuminate\Database\Eloquent\Model;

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

    protected $fillable = ['name_key', 'name', 'kind'];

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
        foreach (Instructor::query()->pluck('full_name') as $fullName) {
            $applicants[self::keyFor($fullName)] = true;
        }
        foreach ($new as $key => $name) {
            self::create(['name_key' => $key, 'name' => $name, 'kind' => isset($applicants[$key]) ? self::KIND_PART_TIME : null]);
        }
    }
}
