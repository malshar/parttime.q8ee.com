<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstructorDegree extends Model
{
    use HasFactory;

    public const LEVELS = ['bachelor', 'master', 'phd'];

    protected $fillable = ['instructor_id', 'level', 'title', 'country', 'obtained_on'];

    protected function casts(): array
    {
        return ['obtained_on' => 'date'];
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    public function isForeign(): bool
    {
        return strtoupper((string) $this->country) !== 'KW';
    }

    /** Used by the create-table migration and by tests exercising that copy directly (no legacy row left behind to copy from otherwise). */
    public static function copyFromLegacy(int $instructorId, string $level, string $title, string $country, string $date): self
    {
        $degree = self::updateOrCreate(
            ['instructor_id' => $instructorId, 'level' => $level],
            ['title' => $title, 'country' => $country, 'obtained_on' => $date],
        );

        Instructor::where('id', $instructorId)->update(['highest_degree' => $level]);

        return $degree;
    }
}
