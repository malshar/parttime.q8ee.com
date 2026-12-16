<?php

namespace App\Http\Requests;

use App\Models\Section;
use Illuminate\Foundation\Http\FormRequest;

class AttestationUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        // an admin, or the instructor the attestation belongs to while it awaits approval
        return $user->isAdmin() || $user->can('editOwn', $this->route('attestation'));
    }

    public function rules(): array
    {
        $hours = ['required', 'regex:/^\d{1,3}(\.\d{1,3})?$/'];

        return [
            'student_total' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'weeks' => ['required', 'array'],
            'weeks.*.courses_text' => ['nullable', 'string', 'max:2000'],
            'weeks.*.student_count' => ['required', 'integer', 'min:0', 'max:9999'],
            'weeks.*.theory_hours' => $hours,
            'weeks.*.practical_hours' => $hours,
            'weeks.*.field_hours' => $hours,
            'weeks.*.note_ar' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        $msg = __('app.attestations.hours_format');

        return ['weeks.*.theory_hours.regex' => $msg, 'weeks.*.practical_hours.regex' => $msg, 'weeks.*.field_hours.regex' => $msg];
    }

    /** Browsers post textarea line breaks as CRLF; the generator stores LF, so normalise before comparing (else every multi-line cell looks edited). */
    protected function prepareForValidation(): void
    {
        $weeks = $this->input('weeks');
        if (! is_array($weeks)) {
            return;
        }
        foreach ($weeks as $id => $w) {
            foreach (['courses_text', 'note_ar'] as $field) {
                if (is_array($w) && is_string($w[$field] ?? null)) {
                    $weeks[$id][$field] = str_replace(["\r\n", "\r"], "\n", $w[$field]);
                }
            }
        }
        $this->merge(['weeks' => $weeks]);
    }

    /** @return array<int, array<string, mixed>> week id => editable columns, hours converted to minutes */
    public function weeks(): array
    {
        $out = [];
        foreach ($this->validated('weeks') as $id => $w) {
            $out[(int) $id] = [
                'courses_text' => (string) ($w['courses_text'] ?? ''),
                'student_count' => (int) $w['student_count'],
                'theory_minutes' => (int) round(((float) $w['theory_hours']) * Section::MINUTES_PER_TEACHING_HOUR),
                'practical_minutes' => (int) round(((float) $w['practical_hours']) * Section::MINUTES_PER_TEACHING_HOUR),
                'field_minutes' => (int) round(((float) $w['field_hours']) * Section::MINUTES_PER_TEACHING_HOUR),
                'note_ar' => (string) ($w['note_ar'] ?? ''),
            ];
        }

        return $out;
    }

    public function studentTotal(): ?int
    {
        $value = $this->validated('student_total');

        return $value === null ? null : (int) $value;
    }
}
