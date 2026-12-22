<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class Question extends Model
{
    protected $fillable = ['quiz_id', 'question_text', 'points'];

    protected function casts(): array
    {
        return ['points' => 'decimal:2'];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
    public function options(): HasMany
    {
        return $this->hasMany(Option::class);
    }
    public function studentAnswers(): HasMany
    {
        return $this->hasMany(StudentAnswer::class);
    }
}