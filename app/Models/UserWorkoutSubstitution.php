<?php

namespace App\Models;

use Database\Factories\UserWorkoutSubstitutionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A programme exercise the user has swapped for another from the same muscle group.
 */
#[Fillable(['user_id', 'workout_id', 'substitute_workout_id'])]
class UserWorkoutSubstitution extends Model
{
    /** @use HasFactory<UserWorkoutSubstitutionFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class);
    }

    public function substitute(): BelongsTo
    {
        return $this->belongsTo(Workout::class, 'substitute_workout_id');
    }
}
