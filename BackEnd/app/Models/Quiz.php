<?php

namespace App\Models;

use App\Enums\QuizStatus;
use App\Enums\QuizVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany};
class Quiz extends Model
{
    use HasFactory;

    protected $fillable = [
        'teacher_id',
        'title',
        'description',
        'duration',
        'start_date',
        'end_date',
        'max_attempts',
        'status',
        'show_corrections',
        'visibility',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'show_corrections' => 'boolean',
            'status' => QuizStatus::class,
            'visibility' => QuizVisibility::class,
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }
    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class)->withPivot('assigned_at');
    }

    public function scopeVisibleToStudent(Builder $query, User $student): Builder
    {
        return $query->where(function (Builder $visibility) use ($student): void {
            $visibility->where('visibility', QuizVisibility::AllStudents->value)
                ->orWhereHas('classrooms', fn (Builder $classes) => $classes
                    ->whereNull('classrooms.archived_at')
                    ->whereHas('students', fn (Builder $members) => $members->where('users.id', $student->id)));
        });
    }
}
