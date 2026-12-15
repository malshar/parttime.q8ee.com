<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Instructor extends Model
{
    use HasFactory;

    public const SECTORS = ['government', 'private'];

    public const DEGREES = ['bachelor', 'master', 'phd'];

    protected $fillable = [
        'full_name', 'civil_id', 'civil_id_expires_on', 'nationality', 'mobile', 'work_phone', 'home_phone',
        'employer', 'employer_sector', 'job_title', 'highest_degree',
        'experience_years', 'bank_name', 'bank_branch', 'iban', 'basic_salary', 'total_salary',
    ];

    protected $hidden = ['civil_id', 'civil_id_hash', 'iban', 'basic_salary', 'total_salary'];

    protected function casts(): array
    {
        return [
            'civil_id' => 'encrypted', 'iban' => 'encrypted', 'basic_salary' => 'encrypted', 'total_salary' => 'encrypted',
            'civil_id_expires_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Instructor $i) {
            if ($i->isDirty('civil_id')) {
                $i->civil_id_hash = self::hashCivilId($i->civil_id);
            }
        });
    }

    public static function hashCivilId(string $civilId): string
    {
        return hash_hmac('sha256', $civilId, config('app.key'));
    }

    public static function findByCivilId(string $civilId): ?self
    {
        return self::where('civil_id_hash', self::hashCivilId($civilId))->first();
    }

    /** The nationality for display: the country name for a 2-letter code, or the stored legacy text as-is. */
    public function nationalityLabel(): string
    {
        return strlen((string) $this->nationality) === 2 ? __('app.countries.'.$this->nationality) : (string) $this->nationality;
    }

    public function maskedCivilId(): string
    {
        return mask_middle($this->civil_id);
    }

    public function maskedIban(): string
    {
        return mask_middle($this->iban);
    }

    /** @return HasMany<InstructorDegree> ordered bachelor, master, phd (the LEVELS happen to also sort that way alphabetically). */
    public function degrees(): HasMany
    {
        return $this->hasMany(InstructorDegree::class)->orderBy('level');
    }

    public function degree(string $level): ?InstructorDegree
    {
        return $this->degrees->firstWhere('level', $level);
    }

    public function holds(string $level): bool
    {
        return $this->degree($level) !== null;
    }

    public function highestDegreeRow(): ?InstructorDegree
    {
        foreach (array_reverse(InstructorDegree::LEVELS) as $level) {
            if ($row = $this->degree($level)) {
                return $row;
            }
        }

        return null;
    }

    /** Sets highest_degree to the highest level currently held and saves it. */
    public function syncHighestDegree(): void
    {
        $this->unsetRelation('degrees');
        $this->highest_degree = $this->highestDegreeRow()?->level;
        $this->save();
    }

    /** No argument: the highest degree held (old meaning, kept so ChecklistItem::appliesTo('foreign_degree') still works). */
    public function isForeignDegree(?string $level = null): bool
    {
        $row = $level === null ? $this->highestDegreeRow() : $this->degree($level);

        return $row !== null && $row->isForeign();
    }

    public function isPrivateSector(): bool
    {
        return $this->employer_sector === 'private';
    }

    /** Kuwaiti by country code, or by a legacy free-text nationality that names Kuwait. */
    public function isKuwaiti(): bool
    {
        $nationality = trim((string) $this->nationality);

        return strtoupper($nationality) === 'KW' || str_contains($nationality, 'كويت');
    }

    /** The social-insurance (PIFSS) certificate covers Kuwaitis working in the private sector only. */
    public function needsSocialInsuranceCertificate(): bool
    {
        return $this->isPrivateSector() && $this->isKuwaiti();
    }

    public function isBachelorOnly(): bool
    {
        return $this->highest_degree === 'bachelor';
    }

    public function isComplete(): bool
    {
        return $this->exists;
    }

    public function civilIdExpired(): bool
    {
        return $this->civil_id_expires_on->isPast();
    }

    /** Profile is frozen while an application on an open term is submitted, under review, complete or approved. */
    public function hasLockedApplication(): bool
    {
        return $this->applications()
            ->whereIn('status', [Application::STATUS_SUBMITTED, Application::STATUS_UNDER_REVIEW, Application::STATUS_COMPLETE, Application::STATUS_APPROVED])
            ->whereHas('term', fn ($q) => $q->open())
            ->exists();
    }

    public function hasApprovedApplicationInOpenTerm(): bool
    {
        return $this->applications()->where('status', Application::STATUS_APPROVED)
            ->whereHas('term', fn ($q) => $q->open())->exists();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(CommitteeApproval::class);
    }

    public function approvalFor(string $academicYear): ?CommitteeApproval
    {
        return $this->approvals()->where('academic_year', $academicYear)->first();
    }

    /** Spec M6 §4.1: an approved row for the year (initial or renewal). */
    public function hasApprovalFor(string $academicYear): bool
    {
        return $this->approvals()->where('academic_year', $academicYear)->where('outcome', CommitteeApproval::OUTCOME_APPROVED)->exists();
    }
}
