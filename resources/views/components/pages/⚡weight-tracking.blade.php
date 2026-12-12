<?php

use App\Models\BodyWeight;
use App\Models\BodyWeightGoal;
use App\Services\AchievementProgress;
use App\Services\UserClock;
use App\Services\WeightUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Weight Tracking')] class extends Component {
    private const MAINTAINING_THRESHOLD_LBS = 0.3;

    /** Absolute limits that catch a misplaced decimal point (e.g. 18.5 or 1855 for 185.5). */
    public const MIN_WEIGHT_LBS = 50;

    public const MAX_WEIGHT_LBS = 600;

    /** A change from the last weigh-in above this percentage asks the user to confirm. */
    public const CONFIRM_CHANGE_PERCENT = 5;

    /** A change from a recent weigh-in above this percentage is blocked outright. */
    public const BLOCK_CHANGE_PERCENT = 20;

    /** Weigh-ins older than this are too old to block against: only a confirmation is asked. */
    private const BLOCK_LOOKBACK_DAYS = 90;

    /** Above this many weigh-in days the chart switches from daily to weekly points. */
    private const MAX_DAILY_CHART_POINTS = 366;

    /** Markers are drawn on each point only while the chart is not too dense. */
    private const MAX_CHART_MARKERS = 90;

    /**
     * The new weigh-in, in the user's chosen unit (lbs unless they chose kg). Stored in lbs.
     */
    public ?float $weightInLbs = null;

    public bool $showSuccess = false;
    public string $chartRange = '1m';

    public bool $showWeightConfirmation = false;
    public string $weightConfirmationMessage = '';

    public bool $showEditWeight = false;
    public ?int $editingWeightId = null;
    /**
     * The weigh-in being edited, in the user's chosen unit. Stored in lbs.
     */
    public ?float $editWeightInLbs = null;

    public bool $showDeleteWeight = false;
    public ?int $deletingWeightId = null;

    public function mount(): void
    {
        $this->ensureChartRangeIsAvailable();
    }

    #[Computed]
    public function unit(): WeightUnit
    {
        return auth()->user()->weightUnit();
    }

    #[Computed]
    public function clock(): UserClock
    {
        return new UserClock(auth()->user());
    }

    #[Computed]
    public function recentWeights()
    {
        return BodyWeight::where('user_id', auth()->id())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(10)
            ->get();
    }

    #[Computed]
    public function bodyWeightGoal(): ?object
    {
        return BodyWeightGoal::where('user_id', auth()->id())->first();
    }

    #[Computed]
    public function goalStats(): array
    {
        $goal = $this->bodyWeightGoal;

        if (! $goal) {
            return [
                'current_weight' => 0,
                'end_goal' => 0,
                'target_weight' => 0,
                'latest_weight' => 0,
                'milestone_date' => null,
                'days_remaining' => 0,
                'required_loss_per_day' => 0,
            ];
        }

        $timezone = $this->clock->timezone();
        $daysRemaining = (int) Carbon::now($timezone)->diffInDays(Carbon::parse(Carbon::parse($goal->milestone_date)->toDateString(), $timezone), false);

        // Measure the remaining distance from the most recent weigh-in, falling back to the start weight.
        $latestWeight = (float) ($this->recentWeights->first()?->weight_in_lbs ?? $goal->start_weight);

        $requiredLossPerDay = $daysRemaining > 0
            ? $this->unit->fromLbs(($latestWeight - $goal->milestone_goal_weight) / $daysRemaining, 2)
            : 0;

        return [
            'current_weight' => $this->unit->fromLbs($goal->start_weight),
            'end_goal' => $this->unit->fromLbs($goal->end_goal_weight),
            'target_weight' => $this->unit->fromLbs($goal->milestone_goal_weight),
            'latest_weight' => $this->unit->fromLbs($latestWeight),
            'milestone_date' => $goal->milestone_date,
            'days_remaining' => $daysRemaining,
            'required_loss_per_day' => $requiredLossPerDay,
        ];
    }

    #[Computed]
    public function recentLossPerDay(): float
    {
        $weights = $this->recentWeights;

        if ($weights->count() < 2) {
            return 0;
        }

        $totalDiff = 0;
        $count = 0;

        for ($i = 0; $i < $weights->count() - 1; $i++) {
            $totalDiff += $weights[$i]->weight_in_lbs - $weights[$i + 1]->weight_in_lbs;
            $count++;
        }

        return $this->unit->fromLbs($totalDiff / $count, 2);
    }

    /**
     * Every weigh-in day for the user, oldest first, with the day's average weight.
     *
     * @return Collection<int, array{date: string, weight: float, entries: int}>
     */
    #[Computed]
    public function dailyWeights(): Collection
    {
        return BodyWeight::query()
            ->where('user_id', auth()->id())
            ->orderBy('created_at')
            ->get(['weight_in_lbs', 'created_at'])
            ->groupBy(fn (BodyWeight $entry) => $this->clock->local($entry->created_at)->toDateString())
            ->map(fn (Collection $entries, string $date) => [
                'date' => $date,
                'weight' => $this->unit->fromLbs((float) $entries->avg('weight_in_lbs')),
                'entries' => $entries->count(),
            ])
            ->sortKeys()
            ->values();
    }

    /**
     * Everything the chart shows for each range that can draw a line. Every range is sent to the
     * browser at once so switching between them is instant.
     *
     * @return array<string, array{label: string, resolution: string, points: array<int, array{date: string, label: string, weight: float}>, plotted: array<int, array{date: string, label: string, weight: float|null}>, trend: array{direction: string, change: float|int, color: string}, high_low: array{high: array{weight: float, date: string}, low: array{weight: float, date: string}}|null, shows_markers: bool, axis_format: array<string, string>}>
     */
    #[Computed]
    public function chartViews(): array
    {
        return collect(array_keys($this->chartRanges()))
            ->filter(fn (string $range) => $this->rangeHasEnoughData($range))
            ->mapWithKeys(fn (string $range) => [$range => $this->buildChartView($range)])
            ->all();
    }

    /**
     * The weigh-ins plotted for the selected range.
     *
     * @return array<int, array{date: string, label: string, weight: float}>
     */
    #[Computed]
    public function chartData(): array
    {
        return $this->selectedChartView()['points'];
    }

    #[Computed]
    public function chartRangeResolution(): string
    {
        return $this->selectedChartView()['resolution'];
    }

    /**
     * The highest and lowest points plotted in the selected range.
     *
     * @return array{high: array{weight: float, date: string}, low: array{weight: float, date: string}}|null
     */
    #[Computed]
    public function chartHighLow(): ?array
    {
        return $this->selectedChartView()['high_low'];
    }

    /**
     * @return array{direction: string, change: float|int, color: string}
     */
    #[Computed]
    public function chartTrend(): array
    {
        return $this->selectedChartView()['trend'];
    }

    /**
     * @return array<int, array{value: string, button_label: string, is_available: bool}>
     */
    #[Computed]
    public function chartRangeButtons(): array
    {
        return collect($this->chartRanges())
            ->map(fn (array $range, string $value) => [
                'value' => $value,
                'button_label' => $range['button_label'],
                'is_available' => $this->rangeHasEnoughData($value),
            ])
            ->values()
            ->toArray();
    }

    public function setChartRange(string $range): void
    {
        if (! auth()->check()) {
            return;
        }

        if (! array_key_exists($range, $this->chartRanges()) || ! $this->rangeHasEnoughData($range)) {
            return;
        }

        $this->chartRange = $range;
        $this->resetChartComputedProperties();
    }

    /**
     * The range is switched in the browser and synced with the next request, so check it is one that can draw a line.
     */
    public function updatedChartRange(): void
    {
        if (! array_key_exists($this->chartRange, $this->chartRanges())) {
            $this->chartRange = '1m';
        }

        $this->ensureChartRangeIsAvailable();
        $this->resetChartComputedProperties();
    }

    /**
     * @return array{label: string, resolution: string, points: array<int, array{date: string, label: string, weight: float}>, plotted: array<int, array{date: string, label: string, weight: float|null}>, trend: array{direction: string, change: float|int, color: string}, high_low: array{high: array{weight: float, date: string}, low: array{weight: float, date: string}}|null, shows_markers: bool, axis_format: array<string, string>}
     */
    private function selectedChartView(): array
    {
        return $this->chartViews[$this->chartRange] ?? $this->buildChartView($this->chartRange);
    }

    /**
     * Builds the chart for one range: one point per weigh-in day, or one per week when there are
     * too many days to draw individually.
     *
     * @return array{label: string, resolution: string, points: array<int, array{date: string, label: string, weight: float}>, plotted: array<int, array{date: string, label: string, weight: float|null}>, trend: array{direction: string, change: float|int, color: string}, high_low: array{high: array{weight: float, date: string}, low: array{weight: float, date: string}}|null, shows_markers: bool, axis_format: array<string, string>}
     */
    private function buildChartView(string $range): array
    {
        $config = $this->chartRanges()[$range] ?? $this->chartRanges()['1m'];
        $days = $this->daysInRange($config['start']);
        $isWeekly = $days->count() > self::MAX_DAILY_CHART_POINTS;

        $points = $isWeekly
            ? $days
                ->groupBy(fn (array $day) => Carbon::parse($day['date'])->startOfWeek()->toDateString())
                ->map(fn (Collection $week, string $weekStart) => [
                    'date' => $weekStart,
                    'label' => 'Week of '.Carbon::parse($weekStart)->format('j M Y'),
                    'weight' => round($week->avg('weight'), 1),
                ])
                ->values()
                ->toArray()
            : $days
                ->map(fn (array $day) => [
                    'date' => $day['date'],
                    'label' => Carbon::parse($day['date'])->format('D j M Y')
                        .($day['entries'] > 1 ? ' (average of '.$day['entries'].' weigh-ins)' : ''),
                    'weight' => $day['weight'],
                ])
                ->values()
                ->toArray();

        $plotted = $this->spanWholeRange($points, $config['start']);

        return [
            'label' => $config['label'],
            'resolution' => $isWeekly ? 'one point per week (weekly average)' : 'one point per weigh-in day',
            'points' => $points,
            'plotted' => $plotted,
            'trend' => $this->trendFor($points),
            'high_low' => $this->highLowFor($points),
            'shows_markers' => count($points) <= self::MAX_CHART_MARKERS,
            'axis_format' => $this->axisFormatFor($plotted),
        ];
    }

    /**
     * Adds empty points at the start of the range and today, so the timeline always covers the whole
     * period selected even when there are no weigh-ins near either end. Empty points draw nothing.
     *
     * @param  array<int, array{date: string, label: string, weight: float}>  $points
     * @return array<int, array{date: string, label: string, weight: float|null}>
     */
    private function spanWholeRange(array $points, ?Carbon $start): array
    {
        if ($points === []) {
            return $points;
        }

        $firstDate = $start?->toDateString() ?? $points[0]['date'];
        $today = Carbon::now($this->clock->timezone())->toDateString();

        if ($points[0]['date'] > $firstDate) {
            array_unshift($points, $this->emptyChartPoint($firstDate));
        }

        if (end($points)['date'] < $today) {
            $points[] = $this->emptyChartPoint($today);
        }

        return $points;
    }

    /**
     * @return array{date: string, label: string, weight: null}
     */
    private function emptyChartPoint(string $date): array
    {
        return [
            'date' => $date,
            'label' => Carbon::parse($date)->format('D j M Y').' (no weigh-in)',
            'weight' => null,
        ];
    }

    /**
     * @param  array<int, array{date: string, label: string, weight: float}>  $points
     * @return array{direction: string, change: float|int, color: string}
     */
    private function trendFor(array $points): array
    {
        if (count($points) < 2) {
            return [
                'direction' => 'Not enough data yet',
                'change' => 0,
                'color' => 'zinc',
            ];
        }

        $change = round(end($points)['weight'] - $points[0]['weight'], 1);

        if (abs($change) <= self::MAINTAINING_THRESHOLD_LBS / ($this->unit->isKg() ? WeightUnit::LBS_PER_KG : 1)) {
            return [
                'direction' => 'Maintaining',
                'change' => $change,
                'color' => 'zinc',
            ];
        }

        if ($change > 0) {
            return [
                'direction' => 'Gaining',
                'change' => $change,
                'color' => 'red',
            ];
        }

        return [
            'direction' => 'Losing',
            'change' => $change,
            'color' => 'green',
        ];
    }

    /**
     * @param  array<int, array{date: string, label: string, weight: float}>  $points
     * @return array{high: array{weight: float, date: string}, low: array{weight: float, date: string}}|null
     */
    private function highLowFor(array $points): ?array
    {
        if (count($points) < 2) {
            return null;
        }

        $collection = collect($points);
        $high = $collection->sortByDesc('weight')->first();
        $low = $collection->sortBy('weight')->first();

        return [
            'high' => ['weight' => $high['weight'], 'date' => Carbon::parse($high['date'])->format('j M Y')],
            'low' => ['weight' => $low['weight'], 'date' => Carbon::parse($low['date'])->format('j M Y')],
        ];
    }

    /**
     * Intl date format for the x axis: day and month for short spans, month and year for long ones.
     *
     * @param  array<int, array{date: string, label: string, weight: float|null}>  $points
     * @return array<string, string>
     */
    private function axisFormatFor(array $points): array
    {
        if (count($points) >= 2 && Carbon::parse($points[0]['date'])->diffInDays(Carbon::parse(end($points)['date'])) > 200) {
            return ['month' => 'short', 'year' => '2-digit'];
        }

        return ['day' => 'numeric', 'month' => 'short'];
    }

    private function chartRanges(): array
    {
        $referenceNow = Carbon::now($this->clock->timezone());

        return [
            '1m' => [
                'button_label' => '1M',
                'label' => 'Last month',
                'start' => $referenceNow->copy()->subMonth()->startOfDay(),
            ],
            '3m' => [
                'button_label' => '3M',
                'label' => 'Last 3 months',
                'start' => $referenceNow->copy()->subMonths(3)->startOfDay(),
            ],
            '6m' => [
                'button_label' => '6M',
                'label' => 'Last 6 months',
                'start' => $referenceNow->copy()->subMonths(6)->startOfDay(),
            ],
            '1y' => [
                'button_label' => '1Y',
                'label' => 'Last year',
                'start' => $referenceNow->copy()->subYear()->startOfDay(),
            ],
            'all' => [
                'button_label' => 'Since Joining',
                'label' => 'Since joining',
                'start' => null,
            ],
        ];
    }

    /**
     * @return Collection<int, array{date: string, weight: float, entries: int}>
     */
    private function daysInRange(?Carbon $start): Collection
    {
        if ($start === null) {
            return $this->dailyWeights;
        }

        $startDate = $start->toDateString();

        return $this->dailyWeights->filter(fn (array $day) => $day['date'] >= $startDate)->values();
    }

    /**
     * A trend line needs weigh-ins on at least two different days in the range.
     */
    private function rangeHasEnoughData(string $range): bool
    {
        return $this->daysInRange($this->chartRanges()[$range]['start'])->count() >= 2;
    }

    /**
     * Keeps the selected range on one that can draw a line, preferring the shortest such range.
     */
    private function ensureChartRangeIsAvailable(): void
    {
        if ($this->rangeHasEnoughData($this->chartRange)) {
            return;
        }

        $this->chartRange = collect(array_keys($this->chartRanges()))
            ->first(fn (string $range) => $this->rangeHasEnoughData($range)) ?? '1m';
    }

    private function resetChartComputedProperties(): void
    {
        unset(
            $this->chartViews,
            $this->chartData,
            $this->chartRangeResolution,
            $this->chartHighLow,
            $this->chartTrend,
        );
    }

    /**
     * Clears everything derived from the user's weigh-ins after one is added, changed or removed.
     */
    private function refreshWeights(): void
    {
        unset($this->recentWeights, $this->recentLossPerDay, $this->goalStats, $this->dailyWeights, $this->chartRangeButtons);
        $this->ensureChartRangeIsAvailable();
        $this->resetChartComputedProperties();
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function weightRules(string $field): array
    {
        return [$field => ['required', 'numeric', 'min:'.$this->minWeight(), 'max:'.$this->maxWeight()]];
    }

    /**
     * @return array<string, string>
     */
    private function weightMessages(string $field): array
    {
        $outOfRange = 'Weight must be between '.$this->minWeight().' and '.$this->maxWeight().' '.$this->unit->label().'. Check for a misplaced decimal point.';

        return [
            $field.'.required' => 'Enter your weight in '.$this->unit->label().'.',
            $field.'.min' => $outOfRange,
            $field.'.max' => $outOfRange,
        ];
    }

    /**
     * The lightest weigh-in accepted, in the user's unit.
     */
    public function minWeight(): float
    {
        return $this->unit->fromLbs(self::MIN_WEIGHT_LBS);
    }

    /**
     * The heaviest weigh-in accepted, in the user's unit.
     */
    public function maxWeight(): float
    {
        return $this->unit->fromLbs(self::MAX_WEIGHT_LBS);
    }

    /**
     * Compares a new weigh-in with the user's last one to catch accidental entries.
     *
     * @return array{status: 'ok'|'confirm'|'blocked', message: string}
     */
    private function checkAgainstLastWeighIn(float $weight): array
    {
        $unitLabel = $this->unit->label();

        $lastEntry = $this->recentWeights->first();

        if (! $lastEntry || $lastEntry->weight_in_lbs <= 0) {
            return ['status' => 'ok', 'message' => ''];
        }

        $lastWeight = $this->unit->fromLbs((float) $lastEntry->weight_in_lbs);
        $difference = round($weight - $lastWeight, 1);
        $percent = round(abs($difference) / $lastWeight * 100, 1);

        if ($percent <= self::CONFIRM_CHANGE_PERCENT) {
            return ['status' => 'ok', 'message' => ''];
        }

        $lastDate = $this->clock->local($lastEntry->created_at)->format('j M Y');
        $isRecent = $lastEntry->created_at->greaterThanOrEqualTo(now()->subDays(self::BLOCK_LOOKBACK_DAYS));

        if ($percent > self::BLOCK_CHANGE_PERCENT && $isRecent) {
            return [
                'status' => 'blocked',
                'message' => "That's {$percent}% away from your last weigh-in ({$lastWeight} {$unitLabel} on {$lastDate}), which is too far to be right. "
                    .'If your last weigh-in was wrong, edit it in Recent History below.',
            ];
        }

        $direction = $difference > 0 ? 'heavier' : 'lighter';

        return [
            'status' => 'confirm',
            'message' => abs($difference)." {$unitLabel} ({$percent}%) {$direction} than your last weigh-in of {$lastWeight} {$unitLabel} on {$lastDate}.",
        ];
    }

    public function logWeight(): void
    {
        $this->validate($this->weightRules('weightInLbs'), $this->weightMessages('weightInLbs'));

        $check = $this->checkAgainstLastWeighIn((float) $this->weightInLbs);

        if ($check['status'] === 'blocked') {
            $this->addError('weightInLbs', $check['message']);

            return;
        }

        if ($check['status'] === 'confirm') {
            $this->weightConfirmationMessage = $check['message'];
            $this->showWeightConfirmation = true;

            return;
        }

        $this->storeWeight();
    }

    /**
     * Saves a weigh-in the user confirmed is correct. The block is checked again so it can't be skipped.
     */
    public function confirmLogWeight(): void
    {
        $this->showWeightConfirmation = false;

        $this->validate($this->weightRules('weightInLbs'), $this->weightMessages('weightInLbs'));

        $check = $this->checkAgainstLastWeighIn((float) $this->weightInLbs);

        if ($check['status'] === 'blocked') {
            $this->addError('weightInLbs', $check['message']);

            return;
        }

        $this->storeWeight();
    }

    private function storeWeight(): void
    {
        $previousWeight = $this->recentWeights->first()?->weight_in_lbs;
        $previousWeight = $previousWeight === null ? null : $this->unit->fromLbs((float) $previousWeight);
        $achievements = app(AchievementProgress::class);
        $unlockedBefore = $achievements->unlockedIds(auth()->user());

        BodyWeight::create([
            'user_id' => auth()->id(),
            'weight_in_lbs' => $this->unit->toLbs((float) $this->weightInLbs),
        ]);

        $loggedWeight = (float) $this->weightInLbs;
        $this->reset('weightInLbs', 'weightConfirmationMessage');
        $this->showSuccess = true;
        $this->refreshWeights();

        $this->dispatch('celebrate', message: $this->weighInMessage($previousWeight, $loggedWeight));

        foreach ($achievements->newlyUnlocked(auth()->user(), $unlockedBefore) as $achievement) {
            $this->dispatch('celebrate', message: "Achievement unlocked: {$achievement->name}!", big: true);
        }
    }

    public function editWeight(int $weightId): void
    {
        $entry = $this->findOwnWeight($weightId);

        $this->resetValidation('editWeightInLbs');
        $this->editingWeightId = $entry->id;
        $this->editWeightInLbs = $this->unit->fromLbs((float) $entry->weight_in_lbs);
        $this->showEditWeight = true;
    }

    public function updateWeight(): void
    {
        $this->validate($this->weightRules('editWeightInLbs'), $this->weightMessages('editWeightInLbs'));

        $this->findOwnWeight((int) $this->editingWeightId)->update([
            'weight_in_lbs' => $this->unit->toLbs((float) $this->editWeightInLbs),
        ]);

        $this->reset('showEditWeight', 'editingWeightId', 'editWeightInLbs');
        $this->showSuccess = false;
        $this->refreshWeights();

        $this->dispatch('celebrate', message: 'Weigh-in updated.');
    }

    public function confirmDeleteWeight(int $weightId): void
    {
        $this->deletingWeightId = $this->findOwnWeight($weightId)->id;
        $this->showDeleteWeight = true;
    }

    public function deleteWeight(): void
    {
        $this->findOwnWeight((int) $this->deletingWeightId)->delete();

        $this->reset('showDeleteWeight', 'deletingWeightId');
        $this->showSuccess = false;
        $this->refreshWeights();

        $this->dispatch('celebrate', message: 'Weigh-in deleted.');
    }

    /**
     * Finds one of the signed-in user's own weigh-ins, so nobody can change another user's entries.
     */
    private function findOwnWeight(int $weightId): BodyWeight
    {
        return BodyWeight::where('user_id', auth()->id())->findOrFail($weightId);
    }

    /**
     * Builds an encouraging message comparing the new weigh-in with the previous one.
     */
    private function weighInMessage(?float $previousWeight, float $loggedWeight): string
    {
        if ($previousWeight === null) {
            return 'First weigh-in logged — the journey starts here!';
        }

        $difference = round($loggedWeight - $previousWeight, 1);

        return match (true) {
            $difference < 0 => 'Down '.abs($difference).' '.$this->unit->label().' since your last weigh-in!',
            $difference > 0 => 'Weigh-in logged — consistency is what counts.',
            default => 'Holding steady — weigh-in logged!',
        };
    }
};
?>

<div class="af-stagger flex flex-col gap-6">
    @php
        $unitLabel = $this->unit->label();
        $latestWeight = $this->recentWeights->first()?->weight_in_lbs;
        $latestWeight = $latestWeight === null ? null : $this->unit->fromLbs((float) $latestWeight);
        $stats = $this->goalStats;
        $journeyPercent = null;

        if ($this->bodyWeightGoal && $latestWeight !== null && $stats['current_weight'] != $stats['end_goal']) {
            $journeyPercent = max(0, min(100, (($stats['current_weight'] - $latestWeight) / ($stats['current_weight'] - $stats['end_goal'])) * 100));
        }
    @endphp

    <x-ui.page-header icon="scale" eyebrow="Progress" title="Weight Tracking" subtitle="Log your weight and monitor progress towards your goals.">
        <x-slot:actions>
            <flux:button :href="route('weight.goals')" wire:navigate variant="ghost" icon="pencil-square">
                Edit Goals
            </flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid items-start gap-6 lg:grid-cols-3">

        {{-- Log Weight Form --}}
        <flux:card class="!rounded-2xl">
            <flux:heading size="lg" level="2" class="mb-1">Log Today's Weight</flux:heading>
            <flux:text class="mb-5">Weigh in at the same time each day for the most accurate trend.</flux:text>

            @if($showSuccess)
                <x-ui.success-banner class="mb-4" wire:key="weight-success-{{ $this->recentWeights->first()?->id }}">Weight recorded!</x-ui.success-banner>
            @endif

            <form wire:submit="logWeight" class="space-y-4">
                <flux:field>
                    <flux:label>Weight ({{ $unitLabel }})</flux:label>
                    <flux:input wire:model="weightInLbs" type="number" :min="$this->minWeight()" :max="$this->maxWeight()" step="0.1" :placeholder="$this->unit->isKg() ? 'e.g. 84.2' : 'e.g. 185.5'" inputmode="decimal" class="[&_input]:!h-14 [&_input]:!text-2xl [&_input]:font-bold [&_input]:tabular-nums" />
                    <flux:error name="weightInLbs" />
                </flux:field>
                <flux:button type="submit" variant="primary" icon="check" class="w-full">Record Weight</flux:button>
            </form>

            @if($latestWeight !== null)
                <div class="mt-5 flex items-center justify-between rounded-xl bg-zinc-50 px-4 py-3 text-sm dark:bg-white/5">
                    <span class="text-zinc-600 dark:text-zinc-400">Last weigh-in</span>
                    <span class="font-semibold tabular-nums">{{ round($latestWeight, 1) }} {{ $unitLabel }} · {{ $this->recentWeights->first()->created_at->diffForHumans() }}</span>
                </div>
            @endif
        </flux:card>

        {{-- Goal journey --}}
        <div class="flex flex-col gap-6 lg:col-span-2">
            @if($this->bodyWeightGoal)
                <flux:card class="!rounded-2xl">
                    <div class="flex flex-col gap-6 sm:flex-row sm:items-center">
                        <x-ui.ring :percent="$journeyPercent ?? 0" :size="128" :stroke="11" color="text-emerald-500" label="Progress towards end goal">
                            <span class="text-2xl font-bold tabular-nums">{{ $journeyPercent !== null ? round($journeyPercent) . '%' : '—' }}</span>
                            <span class="text-[11px] text-zinc-600 dark:text-zinc-400">to end goal</span>
                        </x-ui.ring>
                        <div class="min-w-0 flex-1">
                            <flux:heading size="lg" level="2">Your journey</flux:heading>
                            <flux:text class="mb-4">
                                @if($journeyPercent !== null && $journeyPercent >= 100)
                                    Goal smashed! Time to set a new one.
                                @elseif($journeyPercent !== null && $journeyPercent >= 50)
                                    Over halfway there — stay consistent.
                                @else
                                    Every weigh-in moves you closer.
                                @endif
                            </flux:text>
                            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                @foreach([
                                    ['Start weight ('.$unitLabel.')', $stats['current_weight']],
                                    ['Milestone target ('.$unitLabel.')', $stats['target_weight']],
                                    ['End goal ('.$unitLabel.')', $stats['end_goal']],
                                    ['Days to milestone', $stats['days_remaining']],
                                ] as [$label, $value])
                                    <div class="rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                                        <dd class="text-xl font-bold tabular-nums">{{ $value }}</dd>
                                        <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    </div>
                </flux:card>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.stat icon="flag" tone="sky"
                        :value="($stats['required_loss_per_day'] > 0 ? $stats['required_loss_per_day'] : '—').' '.$unitLabel.'/day'"
                        :label="'Required loss rate from your latest weigh-in to hit milestone by '.\Illuminate\Support\Carbon::parse($stats['milestone_date'])->format('j M Y')" />
                    <x-ui.stat icon="arrow-trending-down" :tone="$this->recentLossPerDay < 0 ? 'emerald' : 'amber'"
                        :value="$this->recentLossPerDay.' '.$unitLabel.'/entry'"
                        label="Average recent change (last 10 entries)" />
                </div>
            @else
                <x-ui.empty-state icon="flag" title="No goals set yet." description="Set your body weight goals to unlock journey tracking, milestones and countdowns.">
                    <flux:button :href="route('weight.goals')" wire:navigate variant="primary" icon="flag" size="sm">Set your body weight goals</flux:button>
                </x-ui.empty-state>
            @endif
        </div>
    </div>

    {{-- Trend chart: every available range is rendered up front and switched in the browser --}}
    <flux:card class="!rounded-2xl space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <flux:heading size="lg" level="2">Weight Trend</flux:heading>
                @foreach($this->chartViews as $range => $view)
                    <flux:text wire:key="weight-chart-caption-{{ $range }}" x-show="$wire.chartRange === '{{ $range }}'" @style(['display: none' => $range !== $chartRange])>
                        {{ $view['label'] }} · {{ $view['resolution'] }}
                    </flux:text>
                @endforeach
            </div>
            @foreach($this->chartViews as $range => $view)
                <div wire:key="weight-chart-trend-{{ $range }}" class="self-start" x-show="$wire.chartRange === '{{ $range }}'" @style(['display: none' => $range !== $chartRange])>
                    <flux:badge color="{{ $view['trend']['color'] }}" icon="{{ $view['trend']['direction'] === 'Gaining' ? 'arrow-trending-up' : ($view['trend']['direction'] === 'Losing' ? 'arrow-trending-down' : 'minus') }}">
                        {{ $view['trend']['direction'] }}
                        @if($view['trend']['change'] !== 0)
                            ({{ $view['trend']['change'] > 0 ? '+' : '' }}{{ $view['trend']['change'] }} {{ $unitLabel }})
                        @endif
                    </flux:badge>
                </div>
            @endforeach
        </div>

        <div class="inline-flex flex-wrap gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-white/5" role="group" aria-label="Chart range">
            @foreach($this->chartRangeButtons as $button)
                <button type="button"
                    @if($button['is_available'])
                        x-on:click="$wire.chartRange = '{{ $button['value'] }}'"
                        x-bind:aria-pressed="$wire.chartRange === '{{ $button['value'] }}' ? 'true' : 'false'"
                        x-bind:data-selected="$wire.chartRange === '{{ $button['value'] }}'"
                    @else
                        disabled
                        title="Needs weigh-ins on at least 2 different days in this period"
                    @endif
                    aria-pressed="{{ $chartRange === $button['value'] && $button['is_available'] ? 'true' : 'false' }}"
                    @if($chartRange === $button['value'] && $button['is_available']) data-selected="true" @endif
                    class="rounded-lg px-3 py-1.5 text-sm font-medium text-zinc-600 transition focus-visible:outline-2 focus-visible:outline-emerald-500 enabled:hover:text-zinc-900 disabled:cursor-not-allowed disabled:text-zinc-400 disabled:opacity-50 data-[selected=true]:bg-white data-[selected=true]:text-zinc-900 data-[selected=true]:shadow-sm dark:text-zinc-400 dark:enabled:hover:text-white dark:disabled:text-zinc-600 dark:data-[selected=true]:bg-white/15 dark:data-[selected=true]:text-white"
                >
                    {{ $button['button_label'] }}
                </button>
            @endforeach
        </div>

        @if($this->chartViews === [])
            <x-ui.empty-state icon="chart-bar" title="Not enough weigh-ins for a trend yet." description="Log your weight on at least 2 different days and your trend line will appear here." />
        @else
            @foreach($this->chartViews as $range => $view)
                <div wire:key="weight-chart-panel-{{ $range }}" class="space-y-4" x-show="$wire.chartRange === '{{ $range }}'" @style(['display: none' => $range !== $chartRange])>
                    @if($view['high_low'])
                        <dl class="grid grid-cols-3 gap-3">
                            <div class="rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                                <dt class="text-xs text-zinc-600 dark:text-zinc-400">High</dt>
                                <dd class="text-lg font-bold tabular-nums">{{ $view['high_low']['high']['weight'] }} {{ $unitLabel }}</dd>
                                <dd class="text-xs text-zinc-600 dark:text-zinc-400">{{ $view['high_low']['high']['date'] }}</dd>
                            </div>
                            <div class="rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                                <dt class="text-xs text-zinc-600 dark:text-zinc-400">Low</dt>
                                <dd class="text-lg font-bold tabular-nums">{{ $view['high_low']['low']['weight'] }} {{ $unitLabel }}</dd>
                                <dd class="text-xs text-zinc-600 dark:text-zinc-400">{{ $view['high_low']['low']['date'] }}</dd>
                            </div>
                            <div class="rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                                <dt class="text-xs text-zinc-600 dark:text-zinc-400">Points plotted</dt>
                                <dd class="text-lg font-bold tabular-nums">{{ count($view['points']) }}</dd>
                                <dd class="text-xs text-zinc-600 dark:text-zinc-400">{{ $view['resolution'] }}</dd>
                            </div>
                        </dl>
                    @endif

                    <flux:chart :value="$view['plotted']" wire:key="weight-chart-{{ $range }}" data-chart-range="{{ $range }}">
                        <flux:chart.viewport class="aspect-[2/1] sm:aspect-[3/1]">
                            <flux:chart.svg>
                                <flux:chart.line field="weight" class="text-emerald-500 dark:text-emerald-400" curve="none" />
                                <flux:chart.area field="weight" class="text-emerald-200/50 dark:text-emerald-400/15" curve="none" />
                                @if($view['shows_markers'])
                                    <flux:chart.point field="weight" class="text-emerald-500 dark:text-emerald-400" r="3" />
                                @endif
                                <flux:chart.axis axis="x" field="date" :format="$view['axis_format']" tick-count="5">
                                    <flux:chart.axis.tick />
                                    <flux:chart.axis.line />
                                </flux:chart.axis>
                                <flux:chart.axis axis="y" tick-start="min" tick-count="4">
                                    <flux:chart.axis.grid />
                                    <flux:chart.axis.tick />
                                </flux:chart.axis>
                                <flux:chart.cursor />
                            </flux:chart.svg>
                            <flux:chart.tooltip>
                                <flux:chart.tooltip.heading field="label" />
                                <flux:chart.tooltip.value field="weight" label="Weight ({{ $unitLabel }})" />
                            </flux:chart.tooltip>
                        </flux:chart.viewport>
                    </flux:chart>
                </div>
            @endforeach
        @endif
    </flux:card>

    {{-- History --}}
    <flux:card class="!rounded-2xl">
        <flux:heading size="lg" level="2" class="mb-4">Recent History (Last 10)</flux:heading>

        @if($this->recentWeights->isEmpty())
            <x-ui.empty-state icon="scale" title="No weight entries yet. Log your first one!" />
        @else
            <ul class="grid gap-2 sm:grid-cols-2">
                @foreach($this->recentWeights as $i => $entry)
                    @php
                        $prev = $this->recentWeights[$i + 1] ?? null;
                        $change = $prev ? $this->unit->fromLbs($entry->weight_in_lbs - $prev->weight_in_lbs) : null;
                    @endphp
                    <li wire:key="weight-{{ $entry->id }}" class="flex items-center gap-3 rounded-xl border border-zinc-200 p-3 dark:border-white/10">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-xs font-semibold text-zinc-600 dark:bg-white/10 dark:text-zinc-300" aria-hidden="true">{{ $i + 1 }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold tabular-nums">{{ $this->unit->format((float) $entry->weight_in_lbs) }}</p>
                            <p class="text-xs text-zinc-600 dark:text-zinc-400">{{ $this->clock->local($entry->created_at)->format('d M Y') }}</p>
                        </div>
                        @if($change !== null)
                            <flux:badge size="sm" color="{{ $change < 0 ? 'green' : ($change > 0 ? 'red' : 'zinc') }}">
                                {{ $change > 0 ? '+' : '' }}{{ $change }}
                            </flux:badge>
                        @else
                            <span class="text-zinc-500 dark:text-zinc-400" aria-label="No previous entry">—</span>
                        @endif
                        <div class="flex shrink-0 items-center">
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editWeight({{ $entry->id }})" aria-label="Edit weigh-in of {{ $this->unit->format((float) $entry->weight_in_lbs) }} on {{ $this->clock->local($entry->created_at)->format('d M Y') }}" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmDeleteWeight({{ $entry->id }})" aria-label="Delete weigh-in of {{ $this->unit->format((float) $entry->weight_in_lbs) }} on {{ $this->clock->local($entry->created_at)->format('d M Y') }}" />
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </flux:card>

    {{-- Unusual weigh-in confirmation --}}
    <flux:modal wire:model="showWeightConfirmation" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Is {{ $weightInLbs !== null ? round($weightInLbs, 1) : '' }} {{ $unitLabel }} right?</flux:heading>
                <flux:text class="mt-2">That's {{ $weightConfirmationMessage }}</flux:text>
                <flux:text class="mt-2">Check for a typo before saving.</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="flex-1">No, let me fix it</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" icon="check" class="flex-1" wire:click="confirmLogWeight">Yes, save it</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Edit a weigh-in --}}
    <flux:modal wire:model="showEditWeight" class="w-full max-w-md">
        <form wire:submit="updateWeight" class="space-y-5">
            <div>
                <flux:heading size="lg">Edit weigh-in</flux:heading>
                <flux:text class="mt-2">Correct a weigh-in you entered by mistake.</flux:text>
            </div>
            <flux:field>
                <flux:label>Weight ({{ $unitLabel }})</flux:label>
                <flux:input wire:model="editWeightInLbs" type="number" :min="$this->minWeight()" :max="$this->maxWeight()" step="0.1" inputmode="decimal" />
                <flux:error name="editWeightInLbs" />
            </flux:field>
            <div class="flex gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="flex-1">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check" class="flex-1">Save changes</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete a weigh-in --}}
    <flux:modal wire:model="showDeleteWeight" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Delete this weigh-in?</flux:heading>
                <flux:text class="mt-2">It will be removed from your history and charts. This can't be undone.</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="flex-1">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" icon="trash" class="flex-1" wire:click="deleteWeight">Delete</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
