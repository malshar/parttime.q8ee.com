<?php

namespace App\Models;

use App\Support\ArabicDate;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One (خ-3) form: an application's month, with its week rows (spec §3). */
class Attestation extends Model
{
    use HasFactory;

    public const STATUS_GENERATED = 'generated';

    public const STATUS_EXPORTED = 'exported';

    protected $fillable = ['application_id', 'year', 'month', 'status', 'generated_at', 'generated_by', 'exported_at', 'admin_note', 'student_total', 'generated_student_total', 'approved_at', 'approved_by', 'instructor_edited_at'];

    protected function casts(): array
    {
        return ['generated_at' => 'datetime', 'exported_at' => 'datetime', 'approved_at' => 'datetime', 'instructor_edited_at' => 'datetime'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function weeks(): HasMany
    {
        return $this->hasMany(AttestationWeek::class)->orderBy('week_number');
    }

    /** The instructor edits until approval; after it they can only download. Any later change withdraws the approval. */
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function isExported(): bool
    {
        return $this->status === self::STATUS_EXPORTED;
    }

    public function monthIndex(): ?int
    {
        return $this->application->term->monthIndex((int) $this->year, (int) $this->month);
    }

    public function monthTitle(): string
    {
        return ArabicDate::monthTitle($this->monthIndex() ?? 1, (int) $this->month);
    }

    /**
     * `student_count` is the stored per-course total (spec §7: sum of `seats_registered` over the
     * distinct sections appearing in any week, not the weeks' own per-week counts summed again).
     *
     * @return array{student_count:int, theory_minutes:int, practical_minutes:int, field_minutes:int, total_minutes:int}
     */
    public function totals(): array
    {
        $t = ['student_count' => (int) $this->student_total, 'theory_minutes' => 0, 'practical_minutes' => 0, 'field_minutes' => 0];
        foreach ($this->weeks as $w) {
            foreach (['theory_minutes', 'practical_minutes', 'field_minutes'] as $k) {
                $t[$k] += (int) $w->$k;
            }
        }
        $t['total_minutes'] = $t['theory_minutes'] + $t['practical_minutes'] + $t['field_minutes'];

        return $t;
    }
}
