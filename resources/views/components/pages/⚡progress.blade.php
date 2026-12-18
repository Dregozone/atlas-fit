<?php

use App\Services\StrengthProgress;
use App\Services\TrainingMaxes;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Progress')] class extends Component {

    #[Url]
    public string $range = '3m';

    #[Computed]
    public function progress(): StrengthProgress
    {
        return new StrengthProgress(auth()->user());
    }

    /**
     * One chart per benchmark lift: the best estimated 1RM per period in the selected range.
     *
     * @return list<array{name: string, equipment: string, points: list<array{date: string, label: string, e1rm: float}>, plotted: list<array<string, mixed>>, summary: array{best: float, best_date: string, change: float}|null}>
     */
    #[Computed]
    public function liftCharts(): array
    {
        return collect(TrainingMaxes::BENCHMARK_LIFTS)
            ->map(function (string $equipment, string $name) {
                $points = $this->progress->liftPoints($equipment, $this->range);

                return [
                    'name' => $name,
                    'equipment' => $equipment,
                    'points' => $points,
                    'plotted' => $this->progress->spanWholeRange($points, $this->range, 'e1rm'),
                    'summary' => $this->progress->summaryOf($points),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{date: string, label: string, volume: float, sessions: int}>
     */
    #[Computed]
    public function weeklyPoints(): array
    {
        return $this->progress->weeklyPoints($this->range);
    }

    public function setRange(string $range): void
    {
        $this->range = array_key_exists($range, $this->progress->ranges()) ? $range : '3m';
        unset($this->liftCharts, $this->weeklyPoints);
    }

    public function updatedRange(): void
    {
        $this->setRange($this->range);
    }
};
?>

<div class="af-stagger flex flex-col gap-6">
    @php
        $unitLabel = auth()->user()->weightUnit()->label();
        $isWeekly = $this->progress->isWeekly($range);
        $axisFormat = in_array($range, ['1y', 'all'], true) ? ['month' => 'short', 'year' => '2-digit'] : ['day' => 'numeric', 'month' => 'short'];
        $weeks = $this->weeklyPoints;
        $trainedWeeks = collect($weeks)->where('sessions', '>', 0);
    @endphp

    <x-ui.page-header icon="chart-bar" eyebrow="Progress" title="Strength progress" subtitle="Your estimated one-rep max on the big four lifts, and how much you train each week.">
        <x-slot:actions>
            <flux:button :href="route('workouts.history')" wire:navigate variant="ghost" icon="clock">Workout history</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex flex-wrap gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-white/5" role="group" aria-label="Chart range">
            @foreach($this->progress->ranges() as $value => $config)
                <button type="button" wire:click="setRange('{{ $value }}')"
                    aria-pressed="{{ $range === $value ? 'true' : 'false' }}"
                    @if($range === $value) data-selected="true" @endif
                    class="rounded-lg px-3 py-1.5 text-sm font-medium text-zinc-600 transition focus-visible:outline-2 focus-visible:outline-emerald-500 hover:text-zinc-900 data-[selected=true]:bg-white data-[selected=true]:text-zinc-900 data-[selected=true]:shadow-sm dark:text-zinc-400 dark:hover:text-white dark:data-[selected=true]:bg-white/15 dark:data-[selected=true]:text-white"
                >{{ $config['button_label'] }}</button>
            @endforeach
        </div>
        <flux:text class="text-sm">{{ $isWeekly ? 'Best estimated 1RM each week' : 'Best estimated 1RM each training day' }}</flux:text>
    </div>

    <section class="grid gap-6 lg:grid-cols-2" aria-label="Benchmark lifts">
        @foreach($this->liftCharts as $chart)
            <flux:card class="!rounded-2xl" wire:key="lift-chart-{{ $chart['equipment'] }}-{{ $range }}">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <flux:heading size="lg" level="2">{{ $chart['name'] }}</flux:heading>
                        <flux:text class="text-sm">Estimated 1RM ({{ $unitLabel }})</flux:text>
                    </div>
                    @if($chart['summary'])
                        <dl class="flex gap-4 text-end">
                            <div>
                                <dt class="text-xs text-zinc-600 dark:text-zinc-400">Best</dt>
                                <dd class="font-bold tabular-nums">{{ $chart['summary']['best'] }} {{ $unitLabel }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-zinc-600 dark:text-zinc-400">Change</dt>
                                <dd class="font-bold tabular-nums {{ $chart['summary']['change'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : ($chart['summary']['change'] < 0 ? 'text-rose-600 dark:text-rose-400' : '') }}">{{ $chart['summary']['change'] > 0 ? '+' : '' }}{{ $chart['summary']['change'] }} {{ $unitLabel }}</dd>
                            </div>
                        </dl>
                    @endif
                </div>

                @if($chart['points'] === [])
                    <x-ui.empty-state icon="chart-bar" :title="'No '.strtolower($chart['name']).' logged in this period.'" description="Log it on the Workouts page and your estimated 1RM will show here." />
                @else
                    <flux:chart :value="$chart['plotted']" data-test="lift-chart">
                        <flux:chart.viewport class="aspect-[2/1]">
                            <flux:chart.svg>
                                <flux:chart.line field="e1rm" class="text-emerald-500 dark:text-emerald-400" curve="none" />
                                <flux:chart.point field="e1rm" class="text-emerald-500 dark:text-emerald-400" r="3" />
                                <flux:chart.axis axis="x" field="date" :format="$axisFormat" tick-count="4">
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
                                <flux:chart.tooltip.value field="e1rm" label="e1RM ({{ $unitLabel }})" />
                            </flux:chart.tooltip>
                        </flux:chart.viewport>
                    </flux:chart>
                @endif
            </flux:card>
        @endforeach
    </section>

    <section class="grid gap-6 lg:grid-cols-2" aria-label="Weekly training">
        @foreach([
            ['field' => 'volume', 'title' => 'Weekly volume', 'subtitle' => 'Sets × reps × weight ('.$unitLabel.')', 'color' => 'text-sky-500 dark:text-sky-400', 'label' => 'Volume ('.$unitLabel.')', 'stat' => $trainedWeeks->isNotEmpty() ? number_format($trainedWeeks->avg('volume')).' '.$unitLabel : null, 'stat_label' => 'Average per training week'],
            ['field' => 'sessions', 'title' => 'Sessions per week', 'subtitle' => 'Days with a logged workout', 'color' => 'text-violet-500 dark:text-violet-400', 'label' => 'Sessions', 'stat' => $trainedWeeks->isNotEmpty() ? round(collect($weeks)->avg('sessions'), 1) : null, 'stat_label' => 'Average per week'],
        ] as $weekly)
            <flux:card class="!rounded-2xl" wire:key="weekly-{{ $weekly['field'] }}-{{ $range }}">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <flux:heading size="lg" level="2">{{ $weekly['title'] }}</flux:heading>
                        <flux:text class="text-sm">{{ $weekly['subtitle'] }}</flux:text>
                    </div>
                    @if($weekly['stat'] !== null)
                        <div class="text-end">
                            <p class="text-xs text-zinc-600 dark:text-zinc-400">{{ $weekly['stat_label'] }}</p>
                            <p class="font-bold tabular-nums">{{ $weekly['stat'] }}</p>
                        </div>
                    @endif
                </div>
                @if($trainedWeeks->isEmpty())
                    <x-ui.empty-state icon="bolt" title="No workouts in this period." description="Your weekly training will show here once you log workouts." />
                @else
                    <flux:chart :value="$weeks" data-test="weekly-{{ $weekly['field'] }}-chart">
                        <flux:chart.viewport class="aspect-[2/1]">
                            <flux:chart.svg>
                                <flux:chart.bar field="{{ $weekly['field'] }}" class="{{ $weekly['color'] }}" />
                                <flux:chart.axis axis="x" field="date" :format="$axisFormat" tick-count="4">
                                    <flux:chart.axis.tick />
                                    <flux:chart.axis.line />
                                </flux:chart.axis>
                                <flux:chart.axis axis="y" tick-count="4">
                                    <flux:chart.axis.grid />
                                    <flux:chart.axis.tick />
                                </flux:chart.axis>
                                <flux:chart.cursor />
                            </flux:chart.svg>
                            <flux:chart.tooltip>
                                <flux:chart.tooltip.heading field="label" />
                                <flux:chart.tooltip.value field="{{ $weekly['field'] }}" label="{{ $weekly['label'] }}" />
                            </flux:chart.tooltip>
                        </flux:chart.viewport>
                    </flux:chart>
                @endif
            </flux:card>
        @endforeach
    </section>
</div>
