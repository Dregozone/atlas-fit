<?php

namespace App\Models;

use Database\Factories\CompletedSetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One set of a logged workout, when the sets were logged individually. Weight is in lbs.
 */
#[Fillable(['completed_workout_id', 'set_no', 'reps', 'weight'])]
class CompletedSet extends Model
{
    /** @use HasFactory<CompletedSetFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'set_no' => 'integer',
            'reps' => 'integer',
            'weight' => 'float',
        ];
    }

    public function completedWorkout(): BelongsTo
    {
        return $this->belongsTo(CompletedWorkout::class);
    }
}
