<?php

namespace App\Models;

use Database\Factories\WorkoutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * An exercise in the programme library. `session` is its muscle group and `equipment` is the key
 * that logged workouts, training maxes and achievements match on, so it is never shown as-is.
 * Alternatives are not in the programme; they are offered as swaps for exercises a user switches off.
 */
#[Fillable(['programme_id', 'session', 'exercise_no', 'equipment', 'display_name', 'is_benchmark', 'description', 'video_url', 'is_alternative', 'weight_1rm'])]
class Workout extends Model
{
    /** @use HasFactory<WorkoutFactory> */
    use HasFactory;

    /** The prefix that marks a benchmark lift in `equipment`. */
    public const BENCHMARK_PREFIX = '(Ben.) ';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_benchmark' => 'boolean',
            'is_alternative' => 'boolean',
        ];
    }

    /**
     * The muscle group the exercise trains (the programme groups exercises by it).
     */
    public function muscleGroup(): string
    {
        return $this->session;
    }

    /**
     * The name to show people: the display name, or the equipment without the benchmark prefix.
     */
    public function displayName(): string
    {
        return $this->display_name ?: self::nameFromEquipment($this->equipment);
    }

    public function isBenchmark(): bool
    {
        return $this->is_benchmark || str_starts_with($this->equipment, self::BENCHMARK_PREFIX);
    }

    /**
     * A readable name for equipment as stored against logged workouts, without the benchmark prefix.
     */
    public static function nameFromEquipment(string $equipment): string
    {
        return str_starts_with($equipment, self::BENCHMARK_PREFIX)
            ? substr($equipment, strlen(self::BENCHMARK_PREFIX))
            : $equipment;
    }

    /**
     * The library exercise for some equipment (the first one, when it is listed under several muscle
     * groups), looked up once per request.
     */
    public static function forEquipment(string $equipment): ?self
    {
        return once(fn (): Collection => self::orderBy('is_alternative')->orderBy('id')->get()->unique('equipment')->keyBy('equipment'))
            ->get($equipment);
    }

    /**
     * Programme exercises only (not the alternatives offered as swaps).
     */
    public function scopeInProgramme($query)
    {
        return $query->where('is_alternative', false);
    }
}
