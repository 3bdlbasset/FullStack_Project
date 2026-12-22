<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class StudentAnswer extends Model
{
    protected $fillable = ['attempt_id', 'question_id', 'option_id'];

    protected function casts(): array
    {
        return ['option_id' => 'integer', 'question_id' => 'integer', 'attempt_id' => 'integer'];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class);
    }
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
    public function option(): BelongsTo
    {
        return $this->belongsTo(Option::class);
    }
}
