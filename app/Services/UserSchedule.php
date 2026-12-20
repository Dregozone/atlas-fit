<?php

namespace App\Services;

use App\Models\Day;
use App\Models\Programme;
use App\Models\Rotation;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The user's programme (the default one unless they chose another) as they see it, with their own
 * changes applied: weekdays they have moved to another session or a rest day, and exercises they
 * have switched off or swapped.
 */
class UserSchedule
{
    public const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public const ROTATION_WEEKS = 3;

    /** @var Collection<string, ?string>|null */
    private ?Collection $customDays = null;

    /** @var Collection<string, ?string>|null */
    private ?Collection $programmeDays = null;

    /** @var array<int, int>|null */
    private ?array $excludedWorkoutIds = null;

    /** @var Collection<int, Rotation>|null */
    private ?Collection $rotations = null;

    private ?Programme $programme = null;

    /** @var Collection<string, WorkoutSession>|null */
    private ?Collection $sessions = null;

    public function __construct(public User $user) {}

    /**
     * The programme the user follows: the one they chose, otherwise the default.
     */
    public function programme(): Programme
    {
        return $this->programme ??= ($this->user->programme_id ? $this->user->programme : null) ?? Programme::default();
    }

    /**
     * The programme's sessions, keyed by session key.
     *
     * @return Collection<string, WorkoutSession>
     */
    public function sessions(): Collection
    {
        return $this->sessions ??= WorkoutSession::where('programme_id', $this->programme()->id)->orderBy('session')->get()->keyBy('session');
    }

    /**
     * The programme's 3-week rotation, week 1 first.
     *
     * @return Collection<int, Rotation>
     */
    public function rotations(): Collection
    {
        return $this->rotations ??= Rotation::where('programme_id', $this->programme()->id)->orderBy('week')->get()->keyBy('week');
    }

    /**
     * Whether the exercise is one of the programme's own (not an alternative, nor another programme's).
     */
    public function isInProgramme(Workout $workout): bool
    {
        return ! $workout->is_alternative && (int) $workout->programme_id === (int) $this->programme()->id;
    }

    /**
     * The session key the user trains on the given weekday, or null for a rest day.
     */
    public function sessionKeyFor(string $dayName): ?string
    {
        if ($this->customDays()->has($dayName)) {
            return $this->customDays()->get($dayName);
        }

        return $this->programmeSessionKeyFor($dayName);
    }

    /**
     * The session key the shared programme sets for the given weekday, or null for a rest day.
     */
    public function programmeSessionKeyFor(string $dayName): ?string
    {
        return $this->programmeDays()->get($dayName) ?: null;
    }

    public function hasCustomDay(string $dayName): bool
    {
        return $this->customDays()->has($dayName);
    }

    /**
     * The user's session for the given weekday, or null on a rest day.
     */
    public function sessionFor(string $dayName): ?WorkoutSession
    {
        $sessionKey = $this->sessionKeyFor($dayName);

        return $sessionKey ? $this->sessions()->get($sessionKey) : null;
    }

    /**
     * The exercises the user trains on the given weekday, primary muscle group first, then secondary.
     * Empty on a rest day.
     *
     * @return Collection<int, Workout>
     */
    public function workoutsFor(string $dayName): Collection
    {
        $session = $this->sessionFor($dayName);

        if (! $session) {
            return collect();
        }

        return $this->includedWorkoutsFor($session->primary_muscle_group)
            ->concat($this->includedWorkoutsFor($session->secondary_muscle_group))
            ->values();
    }

    /** @var Collection<int, int>|null Substitute workout id keyed by the programme workout id it replaces. */
    private ?Collection $substitutions = null;

    /**
     * The exercises the user trains for a muscle group, in programme order: the ones they have left
     * switched on, with any they have swapped replaced by the substitute (which carries the id of the
     * exercise it replaces in `substitutes_for_workout_id`).
     *
     * @return Collection<int, Workout>
     */
    public function includedWorkoutsFor(string $muscleGroup): Collection
    {
        $workouts = Workout::where('programme_id', $this->programme()->id)
            ->where('session', $muscleGroup)
            ->inProgramme()
            ->orderBy('exercise_no')
            ->get();

        $substitutes = Workout::whereIn('id', $this->substitutions()->only($workouts->modelKeys())->values())
            ->get()
            ->keyBy('id');

        return $workouts
            ->map(function (Workout $workout) use ($substitutes): ?Workout {
                $substitute = $substitutes->get($this->substitutions()->get($workout->id));

                if ($substitute) {
                    return (clone $substitute)->setAttribute('substitutes_for_workout_id', $workout->id);
                }

                return $this->isExcluded($workout) ? null : $workout;
            })
            ->filter()
            ->values();
    }

    /**
     * The exercise the user has swapped the given programme exercise for, if any.
     */
    public function substituteFor(Workout $workout): ?Workout
    {
        $substituteId = $this->substitutions()->get($workout->id);

        return $substituteId ? Workout::find($substituteId) : null;
    }

    /**
     * Exercises the user could swap the given programme exercise for: alternatives from the same
     * muscle group that are not already standing in for another exercise.
     *
     * @return Collection<int, Workout>
     */
    public function swapOptionsFor(Workout $workout): Collection
    {
        return Workout::where('programme_id', $workout->programme_id)
            ->where('session', $workout->session)
            ->where('is_alternative', true)
            ->whereNotIn('id', $this->substitutions()->except($workout->id)->values())
            ->orderBy('display_name')
            ->get();
    }

    /**
     * @return Collection<int, int>
     */
    public function substitutions(): Collection
    {
        return $this->substitutions ??= $this->user->workoutSubstitutions()
            ->pluck('substitute_workout_id', 'workout_id')
            ->map(fn ($id) => (int) $id);
    }

    public function isExcluded(Workout $workout): bool
    {
        return in_array($workout->id, $this->excludedWorkoutIds(), true);
    }

    /**
     * @return array<int, int>
     */
    public function excludedWorkoutIds(): array
    {
        return $this->excludedWorkoutIds ??= $this->user->excludedWorkouts()
            ->pluck('workouts.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * The Monday of the week the user's programme started, in their timezone. Users without a
     * start date started in the week they signed up.
     */
    public function programmeStartWeek(): CarbonImmutable
    {
        $clock = new UserClock($this->user);

        $startDate = $this->user->programme_started_on?->toDateString()
            ?? ($this->user->created_at ? $clock->local($this->user->created_at)->toDateString() : $clock->today()->toDateString());

        return CarbonImmutable::parse($startDate, 'UTC')->startOfWeek(CarbonInterface::MONDAY);
    }

    /**
     * Which week of the 3-week rotation (1, 2 or 3) the given local date falls in, counting whole
     * weeks (Monday to Sunday) since the programme started.
     */
    public function rotationWeekFor(CarbonInterface $localDate): int
    {
        $week = CarbonImmutable::parse($localDate->toDateString(), 'UTC')->startOfWeek(CarbonInterface::MONDAY);
        $weeksSinceStart = intdiv((int) round($this->programmeStartWeek()->diffInDays($week, false)), 7);

        return ((($weeksSinceStart % self::ROTATION_WEEKS) + self::ROTATION_WEEKS) % self::ROTATION_WEEKS) + 1;
    }

    /**
     * The sets, reps and load for the week of the rotation the given local date falls in.
     */
    public function rotationFor(CarbonInterface $localDate): ?Rotation
    {
        return $this->rotations()->get($this->rotationWeekFor($localDate));
    }

    public function hasCustomisations(): bool
    {
        return $this->customDays()->isNotEmpty() || $this->excludedWorkoutIds() !== [] || $this->substitutions()->isNotEmpty();
    }

    /**
     * @return Collection<string, ?string>
     */
    private function customDays(): Collection
    {
        return $this->customDays ??= $this->user->scheduleDays()->pluck('session', 'day');
    }

    /**
     * @return Collection<string, ?string>
     */
    private function programmeDays(): Collection
    {
        return $this->programmeDays ??= Day::where('programme_id', $this->programme()->id)->pluck('session', 'day');
    }
}
