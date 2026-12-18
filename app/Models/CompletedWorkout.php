<?php

namespace App\Models;

use App\Services\OneRepMax;
use Database\Factories\CompletedWorkoutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A logged exercise. `sets`, `reps` and `weight` (lbs) are the quick single-line entry; when the sets
 * were logged individually they are also stored as `completed_sets` rows, and `reps`/`weight` hold
 * the heaviest set so older reads (maximum weight, the recent list) keep working.
 */
#[Fillable(['user_id', 'equipment', 'sets', 'reps', 'weight', 'notes', 'rpe', 'is_deleted'])]
class CompletedWorkout extends Model
{
    /** @use HasFactory<CompletedWorkoutFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_deleted' => 'boolean',
            'rpe' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The individually logged sets, in order (none for a quick single-line entry).
     */
    public function completedSets(): HasMany
    {
        return $this->hasMany(CompletedSet::class)->orderBy('set_no');
    }

    public function scopeActive($query)
    {
        return $query->where('is_deleted', false);
    }

    public function scopeBarbell($query)
    {
        return $query->where('equipment', 'like', '(Ben.) %');
    }

    public function hasIndividualSets(): bool
    {
        return $this->completedSets->isNotEmpty();
    }

    /**
     * Every set of the workout. A workout logged on one line is `sets` identical sets of `reps × weight`.
     *
     * @return Collection<int, array{set_no: int, reps: int, weight: float}>
     */
    public function setsBreakdown(): Collection
    {
        if ($this->hasIndividualSets()) {
            return $this->completedSets
                ->map(fn (CompletedSet $set) => ['set_no' => $set->set_no, 'reps' => $set->reps, 'weight' => $set->weight])
                ->values();
        }

        return collect(range(1, max(1, (int) $this->sets)))
            ->map(fn (int $setNo) => ['set_no' => $setNo, 'reps' => (int) $this->reps, 'weight' => (float) $this->weight]);
    }

    /**
     * The set with the highest estimated one-rep max, with that estimate.
     *
     * @return array{e1rm: float, weight: float, reps: int}|null
     */
    public function bestSet(): ?array
    {
        return $this->setsBreakdown()
            ->filter(fn (array $set) => $set['weight'] > 0)
            ->map(fn (array $set) => [
                'e1rm' => OneRepMax::estimate($set['weight'], $set['reps']),
                'weight' => $set['weight'],
                'reps' => $set['reps'],
            ])
            ->sortByDesc('e1rm')
            ->first();
    }

    /**
     * Total weight moved: reps × weight summed over every set, in lbs.
     */
    public function volume(): float
    {
        return (float) $this->setsBreakdown()->sum(fn (array $set) => $set['reps'] * $set['weight']);
    }
}
