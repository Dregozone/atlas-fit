<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\BodyWeight;
use App\Models\BodyWeightGoal;
use App\Models\CompletedWorkout;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * How far a user is towards every achievement, worked out from their own non-deleted data.
 */
class AchievementProgress
{
    /** Training days a week that count towards a streak week. */
    public const STREAK_DAYS_PER_WEEK = 3;

    /** Where achievement images live, relative to the public folder. */
    public const IMAGE_DIRECTORY = 'images/achievements';

    /**
     * Every achievement with the user's progress, sorted by closest to unlocking (unlocked ones last).
     *
     * @return Collection<int, object{id: int, type: string, name: string, details: string, image_url: string|null, icon: string, measure: string, satisfied_by_item: string, satisfied_by_amount: float, current: float|null, pb: float|null, unlocked: bool, not_started: bool, percent: int}>
     */
    public function for(User $user): Collection
    {
        $clock = new UserClock($user);
        $trainingDays = CompletedWorkout::where('user_id', $user->id)
            ->where('is_deleted', false)
            ->pluck('created_at')
            ->map(fn ($createdAt) => $clock->local($createdAt)->startOfDay())
            ->unique(fn (CarbonImmutable $day) => $day->toDateString())
            ->values();

        $facts = [
            'max_weights' => app(PersonalBests::class)->maxWeights($user),
            'training_days' => $trainingDays->count(),
            'longest_streak' => $this->longestStreak($trainingDays),
            'weigh_ins' => BodyWeight::where('user_id', $user->id)->pluck('weight_in_lbs')->map(fn ($weight) => (float) $weight),
            'goal' => BodyWeightGoal::where('user_id', $user->id)->latest('id')->first(),
        ];

        return Achievement::query()
            ->orderBy('type')
            ->orderBy('satisfied_by_item')
            ->orderBy('satisfied_by_amount')
            ->get()
            ->map(fn (Achievement $achievement) => $this->progressFor($achievement, $facts))
            ->sortBy([
                fn (object $a, object $b) => $a->unlocked <=> $b->unlocked,
                fn (object $a, object $b) => $b->percent <=> $a->percent,
            ])
            ->values();
    }

    /**
     * The ids of the achievements the user has unlocked.
     *
     * @return list<int>
     */
    public function unlockedIds(User $user): array
    {
        return $this->for($user)->where('unlocked', true)->pluck('id')->all();
    }

    /**
     * The achievements unlocked since an earlier list of unlocked ids was taken.
     *
     * @param  list<int>  $previouslyUnlockedIds
     * @return Collection<int, object>
     */
    public function newlyUnlocked(User $user, array $previouslyUnlockedIds): Collection
    {
        return $this->for($user)
            ->where('unlocked', true)
            ->reject(fn (object $achievement) => in_array($achievement->id, $previouslyUnlockedIds, true))
            ->values();
    }

    /**
     * @param  array{max_weights: Collection<string, float>, training_days: int, longest_streak: int, weigh_ins: Collection<int, float>, goal: BodyWeightGoal|null}  $facts
     */
    private function progressFor(Achievement $achievement, array $facts): object
    {
        $target = (float) $achievement->satisfied_by_amount;

        [$current, $target, $unlocked, $percent, $measure] = match ($achievement->type) {
            Achievement::TYPE_WORKOUT_COUNT => $this->countProgress((float) $facts['training_days'], $target, 'sessions'),
            Achievement::TYPE_STREAK_WEEKS => $this->countProgress((float) $facts['longest_streak'], $target, 'weeks'),
            Achievement::TYPE_WEIGHT_GOAL => $this->weightGoalProgress($achievement->satisfied_by_item, $facts['weigh_ins'], $facts['goal']),
            default => $this->liftProgress($facts['max_weights'][$achievement->satisfied_by_item] ?? null, $target),
        };

        return (object) [
            'id' => $achievement->id,
            'type' => $achievement->type,
            'name' => $achievement->name,
            'details' => $achievement->details,
            'image_url' => $this->imageUrl($achievement->img),
            'icon' => $this->iconFor($achievement->type),
            'measure' => $measure,
            'satisfied_by_item' => $achievement->satisfied_by_item,
            'satisfied_by_amount' => $target,
            'current' => $current,
            'pb' => $achievement->type === Achievement::TYPE_LIFT_MAX ? $current : null,
            'unlocked' => $unlocked,
            'not_started' => $current === null || (! $unlocked && $current == 0.0),
            'percent' => $percent,
        ];
    }

    /**
     * @return array{0: float|null, 1: float, 2: bool, 3: int, 4: string}
     */
    private function liftProgress(?float $best, float $target): array
    {
        return [$best, $target, $best !== null && $best >= $target, $this->percent($best ?? 0, $target), 'weight'];
    }

    /**
     * @return array{0: float, 1: float, 2: bool, 3: int, 4: string}
     */
    private function countProgress(float $count, float $target, string $measure): array
    {
        return [$count, $target, $count >= $target, $this->percent($count, $target), $measure];
    }

    /**
     * Weigh-ins count from the first; goal weights are reached when any weigh-in is at (or beyond) the goal,
     * in the direction from the goal's start weight.
     *
     * @param  Collection<int, float>  $weighIns
     * @return array{0: float|null, 1: float, 2: bool, 3: int, 4: string}
     */
    private function weightGoalProgress(string $item, Collection $weighIns, ?BodyWeightGoal $goal): array
    {
        if ($item === 'first_weigh_in') {
            return $this->countProgress((float) $weighIns->count(), 1, 'weigh-ins');
        }

        if (! $goal) {
            return [null, 0, false, 0, 'weight'];
        }

        $target = (float) ($item === 'end_goal' ? $goal->end_goal_weight : $goal->milestone_goal_weight);
        $start = (float) $goal->start_weight;
        $isLosing = $target <= $start;

        if ($weighIns->isEmpty()) {
            return [null, $target, false, 0, 'weight'];
        }

        $best = $isLosing ? $weighIns->min() : $weighIns->max();
        $unlocked = $isLosing ? $best <= $target : $best >= $target;
        $distance = abs($start - $target);
        $percent = $unlocked ? 100 : ($distance > 0 ? $this->percent(max(0, $isLosing ? $start - $best : $best - $start), $distance) : 0);

        return [$best, $target, $unlocked, $percent, 'weight'];
    }

    /**
     * The most consecutive (Monday-start) weeks with at least STREAK_DAYS_PER_WEEK training days.
     *
     * @param  Collection<int, CarbonImmutable>  $trainingDays
     */
    private function longestStreak(Collection $trainingDays): int
    {
        $qualifyingWeeks = $trainingDays
            ->groupBy(fn (CarbonImmutable $day) => $day->startOfWeek(CarbonImmutable::MONDAY)->toDateString())
            ->filter(fn (Collection $days) => $days->count() >= self::STREAK_DAYS_PER_WEEK)
            ->keys()
            ->sort()
            ->values();

        $longest = 0;
        $current = 0;
        $previousWeek = null;

        foreach ($qualifyingWeeks as $week) {
            $weekStart = CarbonImmutable::parse($week);
            $current = $previousWeek && $previousWeek->addWeek()->isSameDay($weekStart) ? $current + 1 : 1;
            $longest = max($longest, $current);
            $previousWeek = $weekStart;
        }

        return $longest;
    }

    private function percent(float $value, float $target): int
    {
        return $target > 0 ? (int) min(100, round(($value / $target) * 100)) : 0;
    }

    private function imageUrl(?string $img): ?string
    {
        if (! $img || ! is_file(public_path(self::IMAGE_DIRECTORY.'/'.$img))) {
            return null;
        }

        return asset(self::IMAGE_DIRECTORY.'/'.$img);
    }

    private function iconFor(string $type): string
    {
        return match ($type) {
            Achievement::TYPE_WORKOUT_COUNT => 'bolt',
            Achievement::TYPE_STREAK_WEEKS => 'fire',
            Achievement::TYPE_WEIGHT_GOAL => 'scale',
            default => 'trophy',
        };
    }
}
