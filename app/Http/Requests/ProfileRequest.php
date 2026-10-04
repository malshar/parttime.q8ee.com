<?php

namespace App\Http\Requests;

use App\Models\Instructor;
use App\Models\InstructorDegree;
use App\Rules\Iban;
use App\Rules\KuwaitCivilId;
use App\Support\KuwaitLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class ProfileRequest extends FormRequest
{
    /** Nationality option that keeps a stored legacy free-text value (not a 2-letter code) unchanged. */
    public const KEEP = '__keep';

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'civil_id' => ['required', new KuwaitCivilId],
            'civil_id_expires_on' => ['required', 'date', 'after:today'],
            'nationality' => ['required', 'string', Rule::in([...array_keys(__('app.countries')), self::KEEP])],
            'mobile' => ['required', 'regex:/^[569]\d{7}$/'],
            'work_phone' => ['nullable', 'regex:/^\d{8}$/'],
            'home_phone' => ['nullable', 'regex:/^\d{8}$/'],
            'employer_choice' => ['required', 'string', 'max:150', Rule::in([...KuwaitLists::EMPLOYERS, 'private', 'other'])],
            'employer_other' => ['nullable', 'string', 'max:150', Rule::requiredIf(fn () => in_array($this->employer_choice, ['private', 'other'], true))],
            'employer_sector' => ['nullable', Rule::in(Instructor::SECTORS), Rule::requiredIf(fn () => $this->employer_choice === 'other')],
            'job_title' => ['required', 'string', 'max:120'],
            'degrees' => ['required', 'array'],
            'degrees.bachelor.title' => ['required', 'string', 'max:150'],
            'degrees.bachelor.country' => ['required', Rule::in(array_keys(__('app.countries')))],
            'degrees.bachelor.obtained_on' => ['required', 'date', 'before_or_equal:today'],
            // exclude_unless drops the field from validated() entirely when its level isn't held, so a
            // stale/invalid value left in a hidden master/phd block can never block the save.
            'degrees.master.held' => ['nullable', 'boolean'],
            'degrees.master.title' => ['exclude_unless:degrees.master.held,1', 'required', 'string', 'max:150'],
            'degrees.master.country' => ['exclude_unless:degrees.master.held,1', 'required', Rule::in(array_keys(__('app.countries')))],
            'degrees.master.obtained_on' => ['exclude_unless:degrees.master.held,1', 'required', 'date', 'before_or_equal:today'],
            'degrees.phd.held' => ['nullable', 'boolean'],
            'degrees.phd.title' => ['exclude_unless:degrees.phd.held,1', 'required', 'string', 'max:150'],
            'degrees.phd.country' => ['exclude_unless:degrees.phd.held,1', 'required', Rule::in(array_keys(__('app.countries')))],
            'degrees.phd.obtained_on' => ['exclude_unless:degrees.phd.held,1', 'required', 'date', 'before_or_equal:today'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60', Rule::requiredIf(fn () => ! $this->boolean('degrees.master.held') && ! $this->boolean('degrees.phd.held'))],
            'bank_choice' => ['required', 'string', 'max:120', Rule::in([...array_keys(KuwaitLists::BANKS), 'other'])],
            'bank_other' => ['nullable', 'string', 'max:120', Rule::requiredIf(fn () => $this->bank_choice === 'other')],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'iban' => ['required', new Iban],
            'basic_salary' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'total_salary' => ['nullable', 'numeric', 'min:0', 'max:99999', Rule::when($this->filled('basic_salary'), ['gte:basic_salary'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $degrees = (array) $this->input('degrees', []);
        foreach (InstructorDegree::LEVELS as $level) {
            if (isset($degrees[$level]['country'])) {
                $degrees[$level]['country'] = strtoupper((string) $degrees[$level]['country']);
            }
        }

        $this->merge([
            'civil_id' => preg_replace('/\s+/', '', (string) $this->civil_id),
            'iban' => Iban::normalize($this->iban),
            'degrees' => $degrees,
        ]);
    }

    /** Field names in error messages, from the form's own labels. */
    public function attributes(): array
    {
        $labels = [
            'full_name' => 'full_name', 'civil_id' => 'civil_id', 'civil_id_expires_on' => 'civil_id_expires_on',
            'nationality' => 'nationality', 'mobile' => 'mobile', 'work_phone' => 'work_phone', 'home_phone' => 'home_phone',
            'employer_choice' => 'employer', 'employer_other' => 'employer_name', 'employer_sector' => 'employer_sector',
            'job_title' => 'job_title', 'experience_years' => 'experience_years',
            'bank_choice' => 'bank_name', 'bank_other' => 'bank_other_name', 'bank_branch' => 'bank_branch', 'iban' => 'iban',
            'basic_salary' => 'basic_salary', 'total_salary' => 'total_salary',
        ];

        $attributes = array_map(fn ($key) => __('app.profile.'.$key), $labels);

        foreach (InstructorDegree::LEVELS as $level) {
            $levelLabel = __('app.profile.degrees.'.$level);
            $attributes['degrees.'.$level.'.title'] = __('app.profile.degree_title_of', ['level' => $levelLabel]);
            $attributes['degrees.'.$level.'.country'] = __('app.profile.degree_country_of', ['level' => $levelLabel]);
            $attributes['degrees.'.$level.'.obtained_on'] = __('app.profile.degree_obtained_on_of', ['level' => $levelLabel]);
        }

        return $attributes;
    }

    /** The submitted rows, keyed by level, for the bachelor row and any checked master/phd row. */
    public function degreeRows(): array
    {
        $v = $this->validated();
        $rows = ['bachelor' => [
            'title' => $v['degrees']['bachelor']['title'],
            'country' => $v['degrees']['bachelor']['country'],
            'obtained_on' => $v['degrees']['bachelor']['obtained_on'],
        ]];

        foreach (['master', 'phd'] as $level) {
            if ($this->boolean('degrees.'.$level.'.held')) {
                $rows[$level] = [
                    'title' => $v['degrees'][$level]['title'],
                    'country' => $v['degrees'][$level]['country'],
                    'obtained_on' => $v['degrees'][$level]['obtained_on'],
                ];
            }
        }

        return $rows;
    }

    public function withValidator(Validator $v): void
    {
        $v->after(function (Validator $v) {
            if ($this->nationality === self::KEEP && ! $this->hasLegacyNationality()) {
                $v->errors()->add('nationality', __('validation.in', ['attribute' => __('app.profile.nationality')]));
            }
            $existing = Instructor::findByCivilId((string) $this->civil_id);
            if ($existing && $existing->user_id !== $this->ownerUserId()) {
                $v->errors()->add('civil_id', __('app.profile.civil_id_taken'));
            }
        });
    }

    /** The user who owns the profile being edited; overridden by the admin request. */
    protected function ownerUserId(): ?int
    {
        return $this->user()?->id;
    }

    /** The stored profile being edited (null for a new one); overridden by the admin request. */
    protected function editedInstructor(): ?Instructor
    {
        return $this->user()?->instructor;
    }

    /** Whether the edited profile holds a free-text nationality that the KEEP option can keep. */
    private function hasLegacyNationality(): bool
    {
        $stored = (string) $this->editedInstructor()?->nationality;

        return $stored !== '' && strlen($stored) !== 2;
    }

    /** The attributes to store, derived from the choice fields (spec of the 5a design, section B). */
    public function profileAttributes(): array
    {
        $v = $this->validated();
        $choice = $v['employer_choice'];
        if ($choice === 'private') {
            $employer = $v['employer_other'];
            $sector = 'private';
        } elseif ($choice === 'other') {
            $employer = $v['employer_other'];
            $sector = $v['employer_sector'];
        } elseif (KuwaitLists::isEmployer($choice)) {
            $employer = $choice;
            $sector = 'government';
        } else {
            throw ValidationException::withMessages(['employer_choice' => __('app.profile.employer_choice_invalid')]);
        }
        $bank = $v['bank_choice'] === 'other' ? $v['bank_other'] : (KuwaitLists::BANKS[$v['bank_choice']] ?? null);
        if ($bank === null) {
            throw ValidationException::withMessages(['bank_choice' => __('app.profile.bank_choice_invalid')]);
        }
        unset($v['employer_choice'], $v['employer_other'], $v['bank_choice'], $v['bank_other'], $v['degrees']);
        if ($v['nationality'] === self::KEEP) {
            $v['nationality'] = $this->editedInstructor()->nationality;
        }

        $levels = array_keys($this->degreeRows());
        usort($levels, fn ($a, $b) => array_search($a, InstructorDegree::LEVELS) <=> array_search($b, InstructorDegree::LEVELS));
        $v['highest_degree'] = end($levels);

        // Union with the computed values first: array union keeps the left side's value on key collisions,
        // and $v may still carry a submitted (possibly empty) employer_sector from the request.
        return ['employer' => $employer, 'employer_sector' => $sector, 'bank_name' => $bank] + $v;
    }
}
