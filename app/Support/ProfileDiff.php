<?php

namespace App\Support;

use App\Models\Instructor;
use App\Models\InstructorDegree;

class ProfileDiff
{
    /** Date fields whose cast original must be formatted before comparing to the submitted string. */
    private const DATE_FIELDS = ['civil_id_expires_on'];

    /** Degree row fields compared level by level (never the title/country/date values themselves). */
    private const DEGREE_FIELDS = ['title', 'country', 'obtained_on'];

    /**
     * Names (sorted) of the validated fields whose value differs from the stored one. Never values.
     * Encrypted attributes always report dirty (ciphertext differs per set), so the list is computed
     * from the decrypted originals before fill(), never from getDirty() after.
     *
     * $degrees is the submitted degreeRows(): level => ['title' => ..., 'country' => ..., 'obtained_on' => ...],
     * only for levels held. A removed or added level emits all three of its keys (degree_<level>_<field>).
     *
     * @return list<string>
     */
    public static function changedFields(Instructor $instructor, array $validated, array $degrees = []): array
    {
        $changed = [];
        foreach ($validated as $field => $value) {
            $original = $instructor->getOriginal($field);
            $originalValue = in_array($field, self::DATE_FIELDS, true) ? optional($original)->format('Y-m-d') : $original;
            if ((string) ($originalValue ?? '') !== (string) ($value ?? '')) {
                $changed[] = $field;
            }
        }

        $stored = $instructor->exists ? $instructor->degrees->keyBy('level') : collect();
        foreach (InstructorDegree::LEVELS as $level) {
            $storedRow = $stored->get($level);
            $submittedRow = $degrees[$level] ?? null;
            if ($storedRow === null && $submittedRow === null) {
                continue;
            }
            foreach (self::DEGREE_FIELDS as $field) {
                $storedValue = $storedRow === null
                    ? null
                    : ($field === 'obtained_on' ? optional($storedRow->obtained_on)->format('Y-m-d') : $storedRow->$field);
                $submittedValue = $submittedRow[$field] ?? null;
                if ((string) ($storedValue ?? '') !== (string) ($submittedValue ?? '')) {
                    $changed[] = 'degree_'.$level.'_'.$field;
                }
            }
        }

        sort($changed);

        return $changed;
    }
}
