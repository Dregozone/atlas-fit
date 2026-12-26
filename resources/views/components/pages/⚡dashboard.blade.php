<?php

use App\Models\Consumed;
use App\Models\CompletedWorkout;
use App\Models\Workout;
use App\Services\AchievementProgress;
use App\Models\MealItem;
use App\Services\DailyIntake;
use App\Services\FoodSuggestions;
use App\Services\MacroTargets;
use App\Services\OverloadSuggestions;
use App\Services\TrainingMaxes;
use App\Services\TrainingStreak;
use App\Services\UserClock;
use App\Services\UserSchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {

    /** True on the first visit after finishing onboarding, to welcome the user. */
    public bool $justOnboarded = false;

    public function mount(): void
    {
        if (! auth()->user()->hasOnboarded()) {
            $this->redirectRoute('onboarding', navigate: true);

            return;
        }

        if (session('onboarded')) {
            $this->justOnboarded = true;
            $this->dispatch('celebrate', message: 'You\'re all set — welcome to Atlas Fit!', big: true);
        }
    }

    #[Computed]
    public function clock(): UserClock
    {
        return new UserClock(auth()->user());
    }

    #[Computed]
    public function todaySchedule(): array
    {
        return $this->buildDaySchedule($this->clock->now());
    }

    #[Computed]
    public function tomorrowSchedule(): array
    {
        return $this->buildDaySchedule($this->clock->now()->addDay());
    }

    private function buildDaySchedule(CarbonInterface $date): array
    {
        $dayName = $date->format('l');
        $schedule = new UserSchedule(auth()->user());
        $rotation = $schedule->rotationFor($date);

        if (! $schedule->sessionKeyFor($dayName)) {
            return [
                'day' => $dayName,
                'rotation' => $rotation,
                'session' => null,
                'primary_exercises' => [],
                'secondary_exercises' => [],
                'is_rest_day' => true,
            ];
        }

        $session = $schedule->sessionFor($dayName);
        $primaryExercises = $session ? $schedule->includedWorkoutsFor($session->primary_muscle_group) : collect();
        $secondaryExercises = $session ? $schedule->includedWorkoutsFor($session->secondary_muscle_group) : collect();

        return [
            'day' => $dayName,
            'rotation' => $rotation,
            'session' => $session,
            'primary_exercises' => $primaryExercises,
            'secondary_exercises' => $secondaryExercises,
            'is_rest_day' => false,
        ];
    }

    #[Computed]
    public function trainingMaxes(): TrainingMaxes
    {
        return new TrainingMaxes(auth()->user());
    }

    /**
     * The best estimated 1RM for each benchmark lift, with the set it came from.
     */
    #[Computed]
    public function personalBests(): array
    {
        return $this->trainingMaxes->benchmarkBests();
    }

    /**
     * Progressive overload advice for today's exercises, keyed by workout id.
     *
     * @return array<int, array{type: string, equipment: string, based_on_id: int, last_weight: float, suggested_weight: float, sets: int, reps: int, message: string}>
     */
    #[Computed]
    public function overloadSuggestions(): array
    {
        $suggestions = new OverloadSuggestions(auth()->user());

        return collect($this->todaySchedule['primary_exercises'])
            ->concat($this->todaySchedule['secondary_exercises'])
            ->mapWithKeys(fn (Workout $workout) => [$workout->id => $suggestions->for($workout)])
            ->filter()
            ->all();
    }

    /**
     * Applies an overload suggestion to the user's training max for the exercise.
     */
    public function acceptSuggestion(int $workoutId): void
    {
        $workout = Workout::findOrFail($workoutId);
        $suggestion = $this->overloadSuggestions[$workout->id] ?? null;

        if (! $suggestion || ! (new OverloadSuggestions(auth()->user()))->accept($workout, $this->todaySchedule['rotation'])) {
            return;
        }

        unset($this->overloadSuggestions, $this->trainingMaxes, $this->personalBests);

        $this->dispatch('celebrate', message: $suggestion['type'] === OverloadSuggestions::TYPE_DELOAD
            ? 'Training max lowered — time to build back up.'
            : 'Training max raised — go get it!');
    }

    #[Computed]
    public function macroGoals(): array
    {
        return app(MacroTargets::class)->for(auth()->user())
            ?? ['carbs' => null, 'protein' => null, 'fat' => null, 'calories' => null];
    }

    /**
     * The three foods that best fit what is left of today's targets (none without targets).
     */
    #[Computed]
    public function bestFits(): Collection
    {
        return app(FoodSuggestions::class)->bestFor(auth()->user());
    }

    /**
     * Logs one serving of a suggested food to today's diary.
     */
    public function logSuggestion(int $mealItemId): void
    {
        $food = MealItem::active()->findOrFail($mealItemId);
        $this->authorize('view', $food);

        app(DailyIntake::class)->log(auth()->user(), $food, 1, $this->clock->today());

        unset($this->bestFits, $this->macrosUsedToday, $this->stats);
        $this->dispatch('celebrate', message: "{$food->name} logged — nicely fuelled!");
    }

    #[Computed]
    public function macrosUsedToday(): object
    {
        return app(DailyIntake::class)->totalsFor(auth()->user(), $this->clock->today());
    }

    /**
     * Every achievement with the user's progress, closest to unlocking first.
     */
    #[Computed]
    public function achievements(): Collection
    {
        return app(AchievementProgress::class)->for(auth()->user());
    }

    /**
     * The user's streak of training weeks and their progress this week.
     *
     * @return array{weeks: int, completed: int, planned: int, required: int}
     */
    #[Computed]
    public function trainingStreak(): array
    {
        return app(TrainingStreak::class)->for(auth()->user());
    }

    #[Computed]
    public function stats(): array
    {
        return [
            'meal_items_recorded' => Consumed::where('user_id', auth()->id())->count(),
            'workouts_recorded' => CompletedWorkout::where('user_id', auth()->id())->where('is_deleted', false)->count(),
        ];
    }
};
?>

<div class="af-stagger flex flex-col gap-6">
@php
    $localNow = $this->clock->now();
    $hour = $localNow->hour;
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::before(auth()->user()->name, ' ');
    $unit = auth()->user()->weightUnit();
    $today = $this->todaySchedule;
    $tomorrow = $this->tomorrowSchedule;
    $goals = $this->macroGoals;
    $used = $this->macrosUsedToday;
    $unlockedCount = $this->achievements->where('unlocked', true)->count();
    $macroMeta = [
        'protein' => ['label' => 'Protein', 'color' => 'text-sky-500', 'bar' => 'bg-sky-500', 'unit' => 'g'],
        'carbs' => ['label' => 'Carbs', 'color' => 'text-amber-500', 'bar' => 'bg-amber-500', 'unit' => 'g'],
        'fat' => ['label' => 'Fat', 'color' => 'text-rose-500', 'bar' => 'bg-rose-500', 'unit' => 'g'],
    ];
    $caloriePercent = $goals['calories'] ? ($used->calories / $goals['calories']) * 100 : 0;
    $caloriesLeft = $goals['calories'] ? round($goals['calories'] - $used->calories) : null;
@endphp

    @if($justOnboarded)
        <flux:callout icon="sparkles" color="emerald" data-test="welcome-callout">
            <flux:callout.heading>Welcome aboard, {{ $firstName }}!</flux:callout.heading>
            <flux:callout.text>
                @if($today['is_rest_day'])
                    Today's a rest day in your plan, so log your first workout whenever you're ready.
                @else
                    Your plan is ready. Start today's session and log your first set.
                @endif
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button :href="$today['is_rest_day'] ? route('workouts') : route('session')" wire:navigate variant="primary" size="sm" icon="bolt">
                    {{ $today['is_rest_day'] ? 'Log your first workout' : "Start today's session" }}
                </flux:button>
            </x-slot>
        </flux:callout>
    @endif

    {{-- Hero --}}
    <section class="relative overflow-hidden rounded-3xl bg-zinc-900 p-6 text-white shadow-xl shadow-emerald-900/10 sm:p-8 dark:bg-white/5 dark:ring-1 dark:ring-white/10" aria-labelledby="dashboard-greeting">
        <div class="af-hero absolute inset-0 opacity-90" aria-hidden="true"></div>
        <div class="relative grid gap-8 lg:grid-cols-[1fr_auto] lg:items-center">
            <div>
                <p class="text-sm font-medium text-emerald-300">{{ $localNow->format('l, j F') }}</p>
                <h1 id="dashboard-greeting" class="mt-1 text-3xl font-bold tracking-tight sm:text-4xl">
                    {{ $greeting }}, <span class="af-gradient-text">{{ $firstName }}</span>
                </h1>
                <p class="mt-3 max-w-xl text-zinc-300">
                    @if($today['is_rest_day'])
                        Rest day — recovery is part of the programme. Refuel, stretch and come back stronger.
                    @elseif($today['session'])
                        Today is <strong class="text-white">{{ $today['session']->primary_muscle_group }} &amp; {{ $today['session']->secondary_muscle_group }}</strong>.
                        @if($today['rotation'])
                            {{ $today['rotation']->program }} week: {{ $today['rotation']->sets }} × {{ $today['rotation']->reps }} at {{ $today['rotation']->weight_percent }}% of your 1RM.
                        @endif
                    @else
                        Training day — check your schedule for today's session.
                    @endif
                </p>

                <div class="mt-6 flex flex-wrap gap-3">
                    <flux:button :href="route('workouts')" wire:navigate variant="primary" icon="bolt" class="!rounded-full">
                        Log a workout
                    </flux:button>
                    <flux:button :href="route('nutrition')" wire:navigate icon="fire" class="!rounded-full !border-white/15 !bg-white/10 !text-white hover:!bg-white/20">
                        Log food
                    </flux:button>
                    <flux:button :href="route('weight')" wire:navigate icon="scale" class="!rounded-full !border-white/15 !bg-white/10 !text-white hover:!bg-white/20">
                        Weigh in
                    </flux:button>
                </div>
            </div>

            @if($goals['calories'])
                <div class="flex items-center gap-5 justify-self-start lg:justify-self-end">
                    <x-ui.ring :percent="$caloriePercent" :size="148" :stroke="12" :color="$caloriePercent > 100 ? 'text-rose-400' : 'text-emerald-400'" track="stroke-white/15" label="Calories eaten today">
                        <span class="text-3xl font-bold tabular-nums">{{ number_format(abs($caloriesLeft)) }}</span>
                        <span class="text-xs text-zinc-300">kcal {{ $caloriesLeft >= 0 ? 'left' : 'over' }}</span>
                    </x-ui.ring>
                    <ul class="space-y-3">
                        @foreach($macroMeta as $key => $meta)
                            @php $percent = $goals[$key] > 0 ? ($used->$key / $goals[$key]) * 100 : 0; @endphp
                            <li class="w-32">
                                <div class="flex items-baseline justify-between text-xs">
                                    <span class="text-zinc-300">{{ $meta['label'] }}</span>
                                    <span class="tabular-nums text-white">{{ round($used->$key) }}<span class="text-zinc-400">/{{ $goals[$key] }}g</span></span>
                                </div>
                                <x-ui.progress-bar :percent="$percent" :color="$meta['bar']" height="h-1.5" class="mt-1 !bg-white/15" :label="$meta['label'].' eaten today'" />
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </section>

    {{-- Training streak --}}
    @php
        $streak = $this->trainingStreak;
        $sessionsNeeded = max(0, $streak['required'] - $streak['completed']);
        $weekTarget = max($streak['planned'], $streak['required']);
    @endphp
    <flux:card class="flex items-center gap-5 !rounded-2xl" data-test="training-streak">
        <x-ui.ring :percent="($streak['completed'] / $weekTarget) * 100" :size="76" :stroke="8" color="text-amber-500" label="Sessions completed this week">
            <flux:icon.fire variant="solid" class="size-7 {{ $streak['weeks'] > 0 ? 'text-amber-500' : 'text-zinc-400' }}" aria-hidden="true" />
        </x-ui.ring>
        <div class="min-w-0">
            <flux:heading size="lg" level="2">{{ $streak['weeks'] > 0 ? $streak['weeks'].'-week training streak' : 'Start a training streak' }}</flux:heading>
            <p class="text-sm font-medium tabular-nums">
                @if($streak['completed'] > $weekTarget)
                    {{ $streak['completed'] }} sessions this week
                @else
                    {{ $streak['completed'] }} of {{ $weekTarget }} {{ Str::plural('session', $weekTarget) }} this week
                @endif
            </p>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                @if($sessionsNeeded === 0)
                    This week counts towards your streak. Nice work!
                @else
                    {{ $sessionsNeeded }} more {{ Str::plural('session', $sessionsNeeded) }} this week to {{ $streak['weeks'] > 0 ? 'keep your streak going' : 'start your streak' }}.
                @endif
            </p>
        </div>
    </flux:card>

    {{-- Stats --}}
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Your stats">
        <x-ui.stat icon="bolt" tone="emerald" :value="number_format($this->stats['workouts_recorded'])" label="Workouts logged" :href="route('workouts')" wire:navigate />
        <x-ui.stat icon="fire" tone="amber" :value="number_format($this->stats['meal_items_recorded'])" label="Food entries logged" :href="route('nutrition')" wire:navigate />
        <x-ui.stat icon="trophy" tone="violet" :value="$unlockedCount.' / '.$this->achievements->count()" label="Achievements unlocked" :href="route('achievements')" wire:navigate />
        @if($goals['calories'])
            <x-ui.stat icon="chart-pie" tone="sky" :value="number_format($goals['calories'] - $used->calories)" label="Calories remaining today" :hint="$goals['calories'].' kcal daily target'" />
        @else
            <x-ui.stat icon="chart-pie" tone="sky" value="—" label="Set your profile goals" :href="route('profile.edit')" wire:navigate />
        @endif
    </section>

    @if($this->bestFits->isNotEmpty())
        <flux:card class="!rounded-2xl" data-test="best-fits">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <flux:icon.sparkles class="size-5 text-emerald-500" aria-hidden="true" />
                    <flux:heading size="lg" level="2">Best fits right now</flux:heading>
                </div>
                <flux:link :href="route('nutrition')" wire:navigate class="text-sm">All foods</flux:link>
            </div>
            <ul class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach($this->bestFits as $fit)
                    <li wire:key="best-fit-{{ $fit->food->id }}" class="flex items-center gap-3 rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium" title="{{ $fit->food->name }}">{{ $fit->food->name }}</p>
                            <p class="text-xs tabular-nums text-zinc-600 dark:text-zinc-400">P {{ $fit->food->protein }}g · {{ $fit->food->calories }} kcal</p>
                        </div>
                        <flux:button wire:click="logSuggestion({{ $fit->food->id }})" variant="primary" icon="plus" class="min-h-11 shrink-0" aria-label="Log 1 serving of {{ $fit->food->name }}">Log</flux:button>
                    </li>
                @endforeach
            </ul>
        </flux:card>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">

        {{-- Today's workout --}}
        <flux:card class="!rounded-2xl lg:col-span-3">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700 dark:text-emerald-400">Today · {{ $today['day'] }}</p>
                    <flux:heading size="lg" level="2" class="!text-xl font-bold">
                        @if($today['is_rest_day'])
                            Recovery day
                        @elseif($today['session'])
                            Session {{ strtoupper($today['session']->session) }} — {{ $today['session']->primary_muscle_group }} &amp; {{ $today['session']->secondary_muscle_group }}
                        @else
                            Training day
                        @endif
                    </flux:heading>
                </div>
                @if($today['rotation'])
                    <flux:badge color="emerald" icon="fire">{{ $today['rotation']->program }} week</flux:badge>
                @endif
            </div>

            @if($today['is_rest_day'])
                <x-ui.empty-state icon="moon" title="Rest day — recovery is part of the programme." description="Muscles grow while you rest. Hydrate, hit your protein and get a good night's sleep." />
            @else
                <div class="grid gap-6 md:grid-cols-2">
                    @foreach(['primary_exercises' => 'Primary', 'secondary_exercises' => 'Secondary'] as $listKey => $listLabel)
                        @if(count($today[$listKey]) > 0)
                            <div>
                                <p class="mb-2 text-sm font-semibold text-zinc-700 dark:text-zinc-300">{{ $listLabel }}</p>
                                <ol class="space-y-2">
                                    @foreach($today[$listKey] as $ex)
                                        <li class="rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                                            <div class="flex items-center gap-3">
                                            <span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-xs font-bold text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300" aria-hidden="true">{{ $loop->iteration }}</span>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-sm font-medium"><x-ui.exercise-name :workout="$ex" /></p>
                                                @if($today['rotation'])
                                                    <p class="text-xs text-zinc-600 dark:text-zinc-400">{{ $today['rotation']->sets }} sets × {{ $today['rotation']->reps }} reps</p>
                                                @endif
                                            </div>
                                            @if($today['rotation'] && $this->trainingMaxes->isLoaded($ex))
                                                @php $targetWeight = $this->trainingMaxes->targetWeightFor($ex, $today['rotation']); @endphp
                                                @if($targetWeight !== null)
                                                    <flux:badge size="sm" color="emerald" data-test="target-weight">{{ $unit->format((float) $targetWeight) }}</flux:badge>
                                                @else
                                                    <span class="flex shrink-0 flex-col items-end text-xs">
                                                        <span class="tabular-nums text-zinc-600 dark:text-zinc-400">{{ $today['rotation']->weight_percent }}% 1RM</span>
                                                        <flux:link :href="route('settings.training-maxes')" wire:navigate class="text-xs">Set your max</flux:link>
                                                    </span>
                                                @endif
                                            @endif
                                            </div>
                                            @if($suggestion = $this->overloadSuggestions[$ex->id] ?? null)
                                                <div class="mt-2 flex items-start gap-2 rounded-lg border p-2 text-xs {{ $suggestion['type'] === 'deload' ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300' : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300' }}" data-test="overload-suggestion">
                                                    <flux:icon :icon="$suggestion['type'] === 'deload' ? 'arrow-trending-down' : 'arrow-trending-up'" variant="micro" class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                                                    <span class="min-w-0 flex-1">{{ $suggestion['message'] }}</span>
                                                    <flux:button size="xs" wire:click="acceptSuggestion({{ $ex->id }})" class="shrink-0">{{ $suggestion['type'] === 'deload' ? 'Deload' : 'Raise my max' }}</flux:button>
                                                </div>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        @endif
                    @endforeach
                </div>
                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <flux:button :href="route('workouts')" wire:navigate variant="ghost" class="min-h-11">Log something else</flux:button>
                    <flux:button :href="route('session')" wire:navigate variant="primary" icon="play" class="min-h-11" data-test="start-session">Start today's session</flux:button>
                </div>
            @endif
        </flux:card>

        {{-- Tomorrow --}}
        <flux:card class="!rounded-2xl lg:col-span-2">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">Up next · {{ $tomorrow['day'] }}</p>
                    <flux:heading size="lg" level="2" class="!text-xl font-bold">
                        @if($tomorrow['is_rest_day'])
                            Rest day tomorrow.
                        @elseif($tomorrow['session'])
                            {{ $tomorrow['session']->primary_muscle_group }} &amp; {{ $tomorrow['session']->secondary_muscle_group }}
                        @else
                            Training day
                        @endif
                    </flux:heading>
                </div>
                @if($tomorrow['rotation'])
                    <flux:badge color="zinc">{{ $tomorrow['rotation']->program }}</flux:badge>
                @endif
            </div>

            @if($tomorrow['is_rest_day'])
                <x-ui.empty-state icon="moon" title="Time to recharge" description="Enjoy the break — you've earned it." />
            @else
                <ul class="flex flex-wrap gap-2">
                    @foreach(collect($tomorrow['primary_exercises'])->concat($tomorrow['secondary_exercises']) as $ex)
                        @php $targetWeight = $this->trainingMaxes->targetWeightFor($ex, $tomorrow['rotation']); @endphp
                        <li class="rounded-full border border-zinc-200 px-3 py-1 text-sm dark:border-white/10">
                            <x-ui.exercise-name :workout="$ex" :info="false" />@if($targetWeight !== null)<span class="text-zinc-500 dark:text-zinc-400"> · {{ $unit->format((float) $targetWeight) }}</span>@endif
                        </li>
                    @endforeach
                </ul>
                <div class="mt-5">
                    <flux:link :href="route('schedule')" wire:navigate class="text-sm">See full schedule →</flux:link>
                </div>
            @endif
        </flux:card>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">

        {{-- Personal Bests --}}
        <flux:card class="!rounded-2xl">
            <div class="mb-4 flex items-center gap-2">
                <flux:icon.trophy class="size-5 text-amber-500" aria-hidden="true" />
                <flux:heading size="lg" level="2">Personal Bests (Big 4)</flux:heading>
            </div>
            <ul class="grid grid-cols-2 gap-3">
                @foreach($this->personalBests as $pb)
                    <li class="rounded-xl border p-4 {{ $pb['e1rm'] ? 'border-amber-200 bg-linear-to-br from-amber-50 to-white dark:border-amber-400/20 dark:from-amber-400/10 dark:to-transparent' : 'border-zinc-200 dark:border-white/10' }}">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $pb['name'] }}</p>
                        @if($pb['e1rm'])
                            <p class="mt-1 text-2xl font-bold tabular-nums"><span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">e1RM</span> {{ $unit->number((float) $pb['e1rm'], 0) }} <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">{{ $unit->label() }}</span></p>
                            <p class="text-xs tabular-nums text-zinc-600 dark:text-zinc-400">{{ $unit->number((float) $pb['lbs']) }} × {{ $pb['reps'] }}</p>
                        @else
                            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">No data yet</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </flux:card>

        {{-- Daily Macros --}}
        <flux:card class="!rounded-2xl">
            <div class="mb-4 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <flux:icon.chart-pie class="size-5 text-emerald-500" aria-hidden="true" />
                    <flux:heading size="lg" level="2">Today's Macros</flux:heading>
                </div>
                <flux:link :href="route('nutrition')" wire:navigate class="text-sm">Log food →</flux:link>
            </div>
            @if($goals['calories'])
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    @foreach(['protein' => 'Protein', 'carbs' => 'Carbs', 'fat' => 'Fat', 'calories' => 'Calories'] as $key => $label)
                        @php
                            $percent = $goals[$key] > 0 ? ($used->$key / $goals[$key]) * 100 : 0;
                            $colour = $key === 'calories' ? 'text-emerald-500' : $macroMeta[$key]['color'];
                        @endphp
                        <div class="flex flex-col items-center text-center">
                            <x-ui.ring :percent="$percent" :size="84" :stroke="8" :color="$percent > 100 ? 'text-rose-500' : $colour" :label="$label.' eaten today'">
                                <span class="text-sm font-bold tabular-nums">{{ round($percent) }}%</span>
                            </x-ui.ring>
                            <p class="mt-2 text-sm font-medium">{{ $label }}</p>
                            <p class="text-xs tabular-nums text-zinc-600 dark:text-zinc-400">{{ round($used->$key) }} / {{ $goals[$key] }}{{ $key === 'calories' ? 'kcal' : 'g' }}</p>
                        </div>
                    @endforeach
                </div>
            @else
                <flux:callout icon="information-circle" color="sky">
                    <flux:callout.text>
                        Set your body weight and fitness goal in <flux:link href="{{ route('profile.edit') }}" wire:navigate>Profile settings</flux:link> to see macro targets.
                    </flux:callout.text>
                </flux:callout>
            @endif
        </flux:card>
    </div>

    {{-- Achievements --}}
    @if($this->achievements->count())
        <flux:card class="!rounded-2xl">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <flux:icon.sparkles class="size-5 text-violet-500" aria-hidden="true" />
                    <flux:heading size="lg" level="2">Achievements</flux:heading>
                    <flux:badge size="sm" color="violet">{{ $unlockedCount }} / {{ $this->achievements->count() }}</flux:badge>
                </div>
                <flux:button size="sm" variant="ghost" icon-trailing="arrow-right" :href="route('achievements')" wire:navigate>See all</flux:button>
            </div>
            <flux:text class="mb-3 text-sm">Closest to unlocking</flux:text>
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach($this->achievements->take(4) as $achievement)
                    <x-ui.achievement-card :achievement="$achievement" :unit="$unit" wire:key="dashboard-achievement-{{ $achievement->id }}" />
                @endforeach
            </ul>
        </flux:card>
    @endif


</div>
