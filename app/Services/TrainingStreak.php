<?php

namespace App\Services;

use App\Models\CompletedWorkout;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * How many weeks in a row a user has kept up their training, and how this week is going. Weeks run
 * Monday to Sunday in the user's timezone, and a session is any day with a logged workout, so rest
 * days (and training on a different day from planned) never break the streak.
 */
class TrainingStreak
{
    /** The most sessions a week ever needs to count, however many are planned. */
    public const MAX_REQUIRED_SESSIONS = 3;

    /**
     * The current week only adds to the streak once it has enough sessions; until then the streak
     * stands on the weeks before it. Past weeks are measured against the user's schedule as it is now.
     *
     * @return array{weeks: int, completed: int, planned: int, required: int}
     */
    public function for(User $user): array
    {
        $planned = $this->plannedSessions($user);
        $required = max(1, min(self::MAX_REQUIRED_SESSIONS, $planned));

        $sessionsByWeek = $this->trainingDays($user)
            ->countBy(fn (CarbonImmutable $day) => $day->startOfWeek(CarbonImmutable::MONDAY)->toDateString());

        $currentWeek = (new UserClock($user))->today()->startOfWeek(CarbonImmutable::MONDAY);
        $completed = $sessionsByWeek->get($currentWeek->toDateString(), 0);

        $weeks = $completed >= $required ? 1 : 0;
        $week = $currentWeek->subWeek();

        while ($sessionsByWeek->get($week->toDateString(), 0) >= $required) {
            $weeks++;
            $week = $week->subWeek();
        }

        return [
            'weeks' => $weeks,
            'completed' => $completed,
            'planned' => $planned,
            'required' => $required,
        ];
    }

    /**
     * Every local day on which the user logged a workout they have not deleted.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function trainingDays(User $user): Collection
    {
        $clock = new UserClock($user);

        return CompletedWorkout::where('user_id', $user->id)
            ->active()
            ->pluck('created_at')
            ->map(fn ($createdAt) => $clock->local($createdAt)->startOfDay())
            ->unique(fn (CarbonImmutable $day) => $day->toDateString())
            ->values();
    }

    /**
     * The number of training days in the user's week.
     */
    private function plannedSessions(User $user): int
    {
        $schedule = new UserSchedule($user);

        return collect(UserSchedule::WEEKDAYS)
            ->filter(fn (string $day) => $schedule->sessionKeyFor($day) !== null)
            ->count();
    }
}
