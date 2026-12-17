<?php

namespace App\Models;

use Database\Factories\ProgrammeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A training programme: a weekly split of sessions (`days` → `workout_sessions` → `workouts`) with a
 * 3-week rotation. Users follow the default programme unless they choose another.
 */
#[Fillable(['name', 'slug', 'description', 'level', 'days_per_week', 'is_default'])]
class Programme extends Model
{
    /** @use HasFactory<ProgrammeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'days_per_week' => 'integer',
        ];
    }

    /**
     * The programme users follow when they haven't chosen one.
     */
    public static function default(): self
    {
        return once(fn (): self => self::where('is_default', true)->orderBy('id')->firstOrFail());
    }

    public function days(): HasMany
    {
        return $this->hasMany(Day::class);
    }

    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class);
    }

    public function rotations(): HasMany
    {
        return $this->hasMany(Rotation::class);
    }

    /**
     * A new, non-default programme with the given name and a copy of this one's weekdays, sessions,
     * exercises and rotation, for admins to edit.
     */
    public function copyAs(string $name): self
    {
        return DB::transaction(function () use ($name): self {
            $copy = $this->replicate(['slug', 'is_default']);
            $copy->name = $name;
            $copy->slug = $this->uniqueSlugFor($name);
            $copy->is_default = false;
            $copy->save();

            foreach ([$this->days, $this->workoutSessions, $this->workouts, $this->rotations] as $rows) {
                foreach ($rows as $row) {
                    $row->replicate()->fill(['programme_id' => $copy->id])->save();
                }
            }

            return $copy;
        });
    }

    private function uniqueSlugFor(string $name): string
    {
        $base = Str::slug($name) ?: 'programme';
        $slug = $base;
        $suffix = 2;

        while (self::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
