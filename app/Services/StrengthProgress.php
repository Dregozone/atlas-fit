<?php

namespace App\Services;

use App\Models\CompletedWorkout;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Chart data for the progress page: the best estimated 1RM on each benchmark lift over time, and
 * weekly training volume and sessions. Only the user's own non-deleted workouts count. Values are
 * in the user's weight unit.
 */
class StrengthProgress
{
    /** Ranges longer than this many months plot one point per week instead of per day. */
    public const DAILY_RESOLUTION_MAX_MONTHS = 3;

    /** @var Collection<int, array{date: CarbonImmutable, equipment: string, e1rm: float|null, volume: float}>|null */
    private ?Collection $entries = null;

    private UserClock $clock;

    private WeightUnit $unit;

    public function __construct(public User $user)
    {
        $this->clock = new UserClock($user);
        $this->unit = $user->weightUnit();
    }

    /**
     * The selectable ranges, matching the weight chart.
     *
     * @return array<string, array{button_label: string, label: string, start: CarbonImmutable|null}>
     */
    public function ranges(): array
    {
        $today = $this->clock->today();

        return [
            '1m' => ['button_label' => '1M', 'label' => 'Last month', 'start' => $today->subMonth()],
            '3m' => ['button_label' => '3M', 'label' => 'Last 3 months', 'start' => $today->subMonths(3)],
            '6m' => ['button_label' => '6M', 'label' => 'Last 6 months', 'start' => $today->subMonths(6)],
            '1y' => ['button_label' => '1Y', 'label' => 'Last year', 'start' => $today->subYear()],
            'all' => ['button_label' => 'Since Joining', 'label' => 'Since joining', 'start' => null],
        ];
    }

    /**
     * Whether a range plots weekly points: ranges longer than 3 months, and "since joining" once
     * the first workout is more than 3 months ago.
     */
    public function isWeekly(string $range): bool
    {
        $start = $this->rangeStart($range) ?? $this->entries()->min('date');

        return $start !== null && $start->lt($this->clock->today()->subMonths(self::DAILY_RESOLUTION_MAX_MONTHS));
    }

    /**
     * The best estimated 1RM per day (or per week) for one lift in a range.
     *
     * @return list<array{date: string, label: string, e1rm: float}>
     */
    public function liftPoints(string $equipment, string $range): array
    {
        $weekly = $this->isWeekly($range);

        return $this->entriesIn($range)
            ->where('equipment', $equipment)
            ->filter(fn (array $entry) => $entry['e1rm'] !== null)
            ->groupBy(fn (array $entry) => $this->periodStart($entry['date'], $weekly)->toDateString())
            ->map(fn (Collection $entries, string $date) => [
                'date' => $date,
                'label' => $this->periodLabel($date, $weekly),
                'e1rm' => $this->unit->fromLbs((float) $entries->max('e1rm')),
            ])
            ->sortKeys()
            ->values()
            ->all();
    }

    /**
     * Total volume (reps × weight over every set) and training days for each week in a range,
     * including weeks with no training.
     *
     * @return list<array{date: string, label: string, volume: float, sessions: int}>
     */
    public function weeklyPoints(string $range): array
    {
        $entries = $this->entriesIn($range);

        if ($entries->isEmpty()) {
            return [];
        }

        $byWeek = $entries->groupBy(fn (array $entry) => $this->periodStart($entry['date'], true)->toDateString());
        $firstWeek = $this->periodStart($this->rangeStart($range) ?? $entries->min('date'), true);
        $lastWeek = $this->periodStart($this->clock->today(), true);

        $points = [];

        for ($week = $firstWeek; $week->lte($lastWeek); $week = $week->addWeek()) {
            $weekEntries = $byWeek->get($week->toDateString(), collect());

            $points[] = [
                'date' => $week->toDateString(),
                'label' => $this->periodLabel($week->toDateString(), true),
                'volume' => round($this->unit->fromLbs((float) $weekEntries->sum('volume'), 1)),
                'sessions' => $weekEntries->map(fn (array $entry) => $entry['date']->toDateString())->unique()->count(),
            ];
        }

        return $points;
    }

    /**
     * The change between the first and last points, and the highest point.
     *
     * @param  list<array{date: string, label: string, e1rm: float}>  $points
     * @return array{best: float, best_date: string, change: float}|null
     */
    public function summaryOf(array $points): ?array
    {
        if ($points === []) {
            return null;
        }

        $best = collect($points)->sortByDesc('e1rm')->first();

        return [
            'best' => $best['e1rm'],
            'best_date' => CarbonImmutable::parse($best['date'])->format('j M Y'),
            'change' => round(end($points)['e1rm'] - $points[0]['e1rm'], 1),
        ];
    }

    /**
     * Adds empty points at the start of the range and today so the timeline covers the whole period.
     *
     * @param  list<array<string, mixed>>  $points
     * @return list<array<string, mixed>>
     */
    public function spanWholeRange(array $points, string $range, string $field): array
    {
        if ($points === []) {
            return $points;
        }

        $firstDate = $this->rangeStart($range)?->toDateString() ?? $points[0]['date'];
        $today = $this->clock->today()->toDateString();

        if ($points[0]['date'] > $firstDate) {
            array_unshift($points, ['date' => $firstDate, 'label' => CarbonImmutable::parse($firstDate)->format('D j M Y'), $field => null]);
        }

        if (end($points)['date'] < $today) {
            $points[] = ['date' => $today, 'label' => CarbonImmutable::parse($today)->format('D j M Y'), $field => null];
        }

        return $points;
    }

    /**
     * @return Collection<int, array{date: CarbonImmutable, equipment: string, e1rm: float|null, volume: float}>
     */
    private function entriesIn(string $range): Collection
    {
        $start = $this->rangeStart($range);

        return $start ? $this->entries()->filter(fn (array $entry) => $entry['date']->gte($start))->values() : $this->entries();
    }

    /**
     * @return Collection<int, array{date: CarbonImmutable, equipment: string, e1rm: float|null, volume: float}>
     */
    private function entries(): Collection
    {
        return $this->entries ??= CompletedWorkout::where('user_id', $this->user->id)
            ->where('is_deleted', false)
            ->with('completedSets')
            ->orderBy('created_at')
            ->get()
            ->map(fn (CompletedWorkout $workout) => [
                'date' => $this->clock->local($workout->created_at)->startOfDay(),
                'equipment' => $workout->equipment,
                'e1rm' => $workout->bestSet()['e1rm'] ?? null,
                'volume' => $workout->volume(),
            ]);
    }

    private function rangeStart(string $range): ?CarbonImmutable
    {
        return ($this->ranges()[$range] ?? $this->ranges()['3m'])['start'];
    }

    private function periodStart(CarbonInterface $date, bool $weekly): CarbonImmutable
    {
        $day = CarbonImmutable::parse($date->toDateString());

        return $weekly ? $day->startOfWeek(CarbonInterface::MONDAY) : $day;
    }

    private function periodLabel(string $date, bool $weekly): string
    {
        $day = CarbonImmutable::parse($date);

        return $weekly ? 'Week of '.$day->format('j M Y') : $day->format('D j M Y');
    }
}
