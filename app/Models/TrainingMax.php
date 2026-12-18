<?php

namespace App\Models;

use Database\Factories\TrainingMaxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's one-rep max for an exercise, entered by them (manual) or estimated from a logged set.
 */
#[Fillable(['user_id', 'equipment', 'one_rep_max_lbs', 'source', 'suggestion_based_on_id'])]
class TrainingMax extends Model
{
    /** @use HasFactory<TrainingMaxFactory> */
    use HasFactory;

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_ESTIMATED = 'estimated';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'one_rep_max_lbs' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isEstimated(): bool
    {
        return $this->source === self::SOURCE_ESTIMATED;
    }
}
