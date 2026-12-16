<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Section extends Model
{
    use HasFactory;

    protected $fillable = ['term_id', 'course_code', 'course_name_ar', 'section_number', 'reference_number',
        'seats_capacity', 'seats_registered', 'seats_remaining', 'scheduled_instructor', 'imported_at', 'missing_since_import'];

    protected function casts(): array
    {
        return ['imported_at' => 'datetime', 'missing_since_import' => 'boolean'];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(SectionMeeting::class)->orderBy('day_of_week')->orderBy('starts_at');
    }

    /**
     * Faculty, part-time or null (not classified, or no name in the schedule).
     *
     * @param  array<string, ?string>  $kinds  from ScheduleName::kinds()
     */
    public function scheduleKind(array $kinds): ?string
    {
        return $kinds[ScheduleName::keyFor($this->scheduled_instructor)] ?? null;
    }

    /**
     * A faculty member's section is not part of part-timer assignment, unless it was assigned.
     *
     * @param  array<string, ?string>  $kinds  from ScheduleName::kinds()
     */
    public function isFacultyOnly(array $kinds): bool
    {
        return $this->scheduleKind($kinds) === ScheduleName::KIND_FACULTY && ! $this->assignment;
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(Assignment::class);
    }

    /**
     * Admin search. LIKE wildcards (% and _) are stripped from the inputs rather than escaped:
     * the escape character differs between SQLite and MySQL, and none of the searched values use them.
     *
     * @param  array{reference?: ?string, course?: ?string, name?: ?string, instructor?: ?string}  $f
     */
    public function scopeFilter(Builder $q, array $f): Builder
    {
        $f = array_map(fn ($v) => is_string($v) ? str_replace(['%', '_'], '', $v) : $v, $f);

        return $q
            ->when($f['reference'] ?? null, fn ($q, $v) => $q->where('reference_number', 'like', $v.'%'))
            ->when($f['course'] ?? null, fn ($q, $v) => $q->where('course_code', 'like', $v.'%'))
            ->when($f['name'] ?? null, fn ($q, $v) => $q->where('course_name_ar', 'like', '%'.$v.'%'))
            ->when($f['instructor'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('scheduled_instructor', 'like', '%'.$v.'%')
                ->orWhereHas('assignment.application.instructor', fn ($i) => $i->where('full_name', 'like', '%'.$v.'%'))));
    }

    public function scopeOrderedByReference(Builder $q): Builder
    {
        return $q->orderByRaw('reference_number is null')->orderBy('reference_number')->orderBy('course_code')->orderBy('section_number');
    }

    /** @return array{theory:int, practical:int, field:int} */
    public function weeklyMinutesByType(): array
    {
        $out = ['theory' => 0, 'practical' => 0, 'field' => 0];
        foreach ($this->meetings as $m) {
            $out[$m->type] += $m->minutes;
        }

        return $out;
    }

    public function weeklyMinutes(): int
    {
        return array_sum($this->weeklyMinutesByType());
    }

    /** One teaching hour is a 50-minute period: 8:00-9:15 is 1.5 hours, 9:30-11:10 is 2 hours. */
    public const MINUTES_PER_TEACHING_HOUR = 50;

    /**
     * Teaching minutes of a meeting that runs for $span minutes on the clock. Every hour on the
     * timetable is a 50-minute period, and time is counted in half periods. Breaks and the odd
     * minutes around them are not teaching time: 18:00-18:50 is 1 hour, 18:00-19:20 is 1.5,
     * 18:00-19:50 and 18:00-20:00 are 2, 17:00-19:50 is 3; 8:00-9:15 is 1.5 and 9:30-11:10 is 2.
     */
    public static function teachingMinutes(int $span): int
    {
        if ($span <= 0) {
            return 0;
        }

        return max(1, (int) round(($span + 10) / 30)) * intdiv(self::MINUTES_PER_TEACHING_HOUR, 2);
    }

    public static function hoursFromMinutes(int $minutes): string
    {
        return number_format($minutes / self::MINUTES_PER_TEACHING_HOUR, 1, '.', '');
    }

    /** Hours as printed on the (خ-3) form: "2", "1.5", "2.4" — never a trailing ".0". */
    public static function hoursForForm(int $minutes): string
    {
        return rtrim(rtrim(number_format($minutes / self::MINUTES_PER_TEACHING_HOUR, 2, '.', ''), '0'), '.');
    }

    /** Groups meetings by activity + time: "محاضرة: الأحد/الثلاثاء 8:00-9:15؛ مختبر: الاثنين 9:30-11:10" */
    public function meetingSummary(): string
    {
        $groups = [];
        foreach ($this->meetings as $m) {
            $key = $m->activity_ar.'|'.$m->timeRange();
            $groups[$key]['activity'] = $m->activity_ar;
            $groups[$key]['time'] = $m->timeRange();
            $groups[$key]['days'][] = SectionMeeting::DAY_NAMES_AR[$m->day_of_week];
        }

        return implode('؛ ', array_map(fn ($g) => $g['activity'].': '.implode('/', $g['days']).' '.$g['time'], $groups));
    }

    public function label(): string
    {
        return $this->course_code.' / '.$this->section_number.' — '.$this->course_name_ar;
    }
}
