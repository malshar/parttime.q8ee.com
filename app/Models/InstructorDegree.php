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
}
