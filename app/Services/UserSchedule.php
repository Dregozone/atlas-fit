<?php

namespace App\Services;

use App\Models\Day;
use App\Models\Rotation;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The shared programme as one user sees it, with their own changes applied: weekdays they
 * have moved to another session or a rest day, and exercises they have switched off.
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

    public function __construct(public User $user) {}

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

        return $sessionKey ? WorkoutSession::where('session', $sessionKey)->first() : null;
    }

    /**
     * The exercises the user has left switched on for a muscle group, in programme order.
     *
     * @return Collection<int, Workout>
     */
    public function includedWorkoutsFor(string $muscleGroup): Collection
    {
        return Workout::where('session', $muscleGroup)
            ->whereNotIn('id', $this->excludedWorkoutIds())
            ->orderBy('exercise_no')
            ->get();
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
        $this->rotations ??= Rotation::all()->keyBy('week');

        return $this->rotations->get($this->rotationWeekFor($localDate));
    }

    public function hasCustomisations(): bool
    {
        return $this->customDays()->isNotEmpty() || $this->excludedWorkoutIds() !== [];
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
        return $this->programmeDays ??= Day::pluck('session', 'day');
    }
}
