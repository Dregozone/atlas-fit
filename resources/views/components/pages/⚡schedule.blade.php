<?php

use App\Models\Programme;
use App\Models\UserDay;
use App\Models\UserWorkoutSubstitution;
use App\Models\Workout;
use App\Services\TrainingMaxes;
use App\Services\UserClock;
use App\Services\UserSchedule;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Schedule')] class extends Component {

    /** Sentinel select value for a rest day (an empty value would read as "not chosen"). */
    public const REST_DAY = 'rest';

    public bool $isEditing = false;

    /** @var array<string, string> The session key (or "rest") chosen for each weekday while editing. */
    public array $dayPlan = [];

    public bool $showResetConfirmation = false;

    public bool $showRestartConfirmation = false;

    /** The programme the user is being asked to confirm switching to. */
    public ?int $pendingProgrammeId = null;

    public bool $showProgrammeConfirmation = false;

    #[Computed]
    public function schedule(): UserSchedule
    {
        return new UserSchedule(auth()->user());
    }

    #[Computed]
    public function trainingMaxes(): TrainingMaxes
    {
        return new TrainingMaxes(auth()->user());
    }

    #[Computed]
    public function clock(): UserClock
    {
        return new UserClock(auth()->user());
    }

    #[Computed]
    public function rotations()
    {
        return $this->schedule->rotations()->values();
    }

    #[Computed]
    public function sessions()
    {
        return $this->schedule->sessions();
    }

    /**
     * Every programme, the default first, for the user to choose between.
     */
    #[Computed]
    public function programmes()
    {
        return Programme::orderByDesc('is_default')->orderBy('days_per_week')->orderBy('name')->get();
    }

    #[Computed]
    public function workoutsBySession(): array
    {
        $indexed = [];
        foreach (Workout::where('programme_id', $this->schedule->programme()->id)->inProgramme()->orderBy('exercise_no')->get() as $workout) {
            $indexed[$workout->session][] = $workout;
        }

        return $indexed;
    }

    public function startEditing(): void
    {
        $this->dayPlan = collect(UserSchedule::WEEKDAYS)
            ->mapWithKeys(fn (string $dayName) => [$dayName => $this->schedule->sessionKeyFor($dayName) ?? self::REST_DAY])
            ->all();

        $this->isEditing = true;
    }

    public function stopEditing(): void
    {
        $this->isEditing = false;
    }

    /**
     * Saves the session chosen for a weekday. Choosing the programme's own session removes the change.
     */
    public function updatedDayPlan(mixed $value, string $dayName): void
    {
        if (! in_array($dayName, UserSchedule::WEEKDAYS, true)) {
            unset($this->dayPlan[$dayName]);

            return;
        }

        $this->validate([
            'dayPlan.'.$dayName => ['required', Rule::in([self::REST_DAY, ...$this->sessions->keys()->all()])],
        ]);

        $sessionKey = $value === self::REST_DAY ? null : $value;

        if ($sessionKey === $this->schedule->programmeSessionKeyFor($dayName)) {
            UserDay::where('user_id', auth()->id())->where('day', $dayName)->delete();
        } else {
            UserDay::updateOrCreate(
                ['user_id' => auth()->id(), 'day' => $dayName],
                ['session' => $sessionKey],
            );
        }

        unset($this->schedule);
    }

    /**
     * Switches a programme exercise on or off for the signed-in user only.
     */
    public function toggleExercise(int $workoutId): void
    {
        $workout = $this->programmeWorkout($workoutId);

        auth()->user()->excludedWorkouts()->toggle($workout->id);
        auth()->user()->workoutSubstitutions()->where('workout_id', $workout->id)->delete();

        unset($this->schedule);
    }

    /**
     * Replaces a programme exercise with an alternative from the same muscle group, for the signed-in user only.
     */
    public function swapExercise(int $workoutId, int $substituteWorkoutId): void
    {
        $workout = $this->programmeWorkout($workoutId);
        $substitute = $this->schedule->swapOptionsFor($workout)->firstWhere('id', $substituteWorkoutId);

        if (! $substitute) {
            abort(404);
        }

        auth()->user()->excludedWorkouts()->syncWithoutDetaching([$workout->id]);
        UserWorkoutSubstitution::updateOrCreate(
            ['user_id' => auth()->id(), 'workout_id' => $workout->id],
            ['substitute_workout_id' => $substitute->id],
        );

        unset($this->schedule);

        $this->dispatch('celebrate', message: "Swapped {$workout->displayName()} for {$substitute->displayName()}.");
    }

    /**
     * Removes a swap, putting the programme's own exercise back.
     */
    public function removeSwap(int $workoutId): void
    {
        auth()->user()->workoutSubstitutions()->where('workout_id', $workoutId)->delete();
        auth()->user()->excludedWorkouts()->detach($workoutId);

        unset($this->schedule);
    }

    /**
     * One of the exercises in the user's own programme; anything else is not found.
     */
    private function programmeWorkout(int $workoutId): Workout
    {
        $workout = Workout::findOrFail($workoutId);

        abort_unless($this->schedule->isInProgramme($workout), 404);

        return $workout;
    }

    public function confirmProgrammeSwitch(int $programmeId): void
    {
        $this->pendingProgrammeId = Programme::findOrFail($programmeId)->id;
        $this->showProgrammeConfirmation = true;
    }

    /**
     * Moves the user onto another programme: their day and exercise changes are cleared (they belong
     * to the old programme) and the rotation starts again from week 1 this week.
     */
    public function switchProgramme(): void
    {
        $programme = Programme::findOrFail($this->pendingProgrammeId);
        $user = auth()->user();

        $user->excludedWorkouts()->detach();
        $user->workoutSubstitutions()->delete();
        $user->scheduleDays()->delete();
        $user->update([
            'programme_id' => $programme->is_default ? null : $programme->id,
            'programme_started_on' => $this->clock->today()->toDateString(),
        ]);

        $this->pendingProgrammeId = null;
        $this->showProgrammeConfirmation = false;
        $this->isEditing = false;
        unset($this->schedule, $this->sessions, $this->rotations, $this->workoutsBySession);

        $this->dispatch('celebrate', message: "You're on {$programme->name} — this is week 1.", big: true);
    }

    /**
     * Starts the 3-week rotation again from week 1 this week.
     */
    public function restartProgramme(): void
    {
        $user = auth()->user();
        $user->update(['programme_started_on' => $this->clock->today()->toDateString()]);

        unset($this->schedule);
        $this->showRestartConfirmation = false;

        $this->dispatch('celebrate', message: 'Programme restarted — this is week 1.');
    }

    /**
     * Removes all of the user's changes so they follow the shared programme again.
     */
    public function resetToProgramme(): void
    {
        $user = auth()->user();
        $user->excludedWorkouts()->detach();
        $user->workoutSubstitutions()->delete();
        $user->scheduleDays()->delete();

        unset($this->schedule);
        $this->showResetConfirmation = false;

        if ($this->isEditing) {
            $this->startEditing();
        }

        $this->dispatch('celebrate', message: 'Schedule reset to the programme.');
    }
};
?>

<div class="af-stagger flex flex-col gap-6">
    @php
        $localToday = $this->clock->today();
        $currentRotationWeek = $this->schedule->rotationWeekFor($localToday);
        $currentRotation = $this->rotations->firstWhere('week', $currentRotationWeek);
        $todayName = $localToday->format('l');
        $rotationStyles = [
            1 => 'from-rose-600 to-orange-600',
            2 => 'from-sky-600 to-indigo-600',
            3 => 'from-emerald-600 to-teal-700',
        ];
    @endphp

    <x-ui.page-header icon="calendar-days" eyebrow="Plan" title="Programme Schedule" :subtitle="$this->schedule->programme()->name.': a 3-week rotating programme. Each week has a different intensity.'">
        <x-slot:actions>
            <flux:button variant="ghost" icon="arrow-path" wire:click="$set('showRestartConfirmation', true)">Restart from week 1</flux:button>
            @if($this->schedule->hasCustomisations())
                <flux:button variant="ghost" icon="arrow-uturn-left" wire:click="$set('showResetConfirmation', true)">Reset to programme</flux:button>
            @endif
            @if($isEditing)
                <flux:button variant="primary" icon="check" wire:click="stopEditing">Done</flux:button>
            @else
                <flux:button variant="primary" icon="pencil-square" wire:click="startEditing">Edit my schedule</flux:button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if($isEditing)
        <flux:callout icon="adjustments-horizontal" color="emerald">
            <flux:callout.heading>Make the programme yours</flux:callout.heading>
            <flux:callout.text>Choose the session (or a rest day) for each day, and switch off exercises you can't do, for example ones that need gym equipment when you train at home. When you switch one off you can swap in another exercise for the same muscle group. Changes save straight away and only affect you. They show on your dashboard too.</flux:callout.text>
        </flux:callout>
    @endif

    {{-- Programmes --}}
    <section aria-labelledby="programmes-heading" data-test="programmes">
        <div class="mb-3 flex items-baseline justify-between gap-3">
            <h2 id="programmes-heading" class="text-lg font-semibold">Programmes</h2>
            <flux:text class="text-sm">You're on <strong>{{ $this->schedule->programme()->name }}</strong></flux:text>
        </div>
        <div class="grid gap-4 md:grid-cols-3">
            @foreach($this->programmes as $programme)
                @php $isCurrentProgramme = $programme->id === $this->schedule->programme()->id; @endphp
                <div wire:key="programme-{{ $programme->id }}" @class([
                    'flex flex-col gap-3 rounded-2xl border p-5',
                    'border-emerald-400 bg-emerald-50 dark:border-emerald-500/50 dark:bg-emerald-500/10' => $isCurrentProgramme,
                    'border-zinc-200 bg-white/70 dark:border-white/10 dark:bg-white/5' => ! $isCurrentProgramme,
                ])>
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-lg font-bold">{{ $programme->name }}</p>
                        @if($isCurrentProgramme)
                            <flux:badge color="emerald" size="sm" icon="check" class="shrink-0">Current</flux:badge>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <flux:badge size="sm" color="zinc">{{ $programme->level }}</flux:badge>
                        <flux:badge size="sm" color="zinc" icon="calendar-days">{{ $programme->days_per_week }} days a week</flux:badge>
                    </div>
                    <flux:text class="flex-1 text-sm">{{ $programme->description }}</flux:text>
                    @unless($isCurrentProgramme)
                        <flux:button wire:click="confirmProgrammeSwitch({{ $programme->id }})" icon="arrows-right-left" class="min-h-11 self-start">Switch</flux:button>
                    @endunless
                </div>
            @endforeach
        </div>
    </section>

    {{-- 3-Week Rotation Overview --}}
    <section aria-labelledby="rotation-heading">
        <h2 id="rotation-heading" class="sr-only">3-week rotation</h2>
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach($this->rotations as $rotation)
                @php $isCurrent = $rotation->week === $currentRotationWeek; @endphp
                <div class="relative overflow-hidden rounded-2xl bg-linear-to-br p-5 text-white shadow-lg {{ $rotationStyles[$rotation->week] ?? 'from-zinc-600 to-zinc-800' }} {{ $isCurrent ? 'ring-4 ring-emerald-300/70 dark:ring-emerald-400/40' : '' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-widest text-white/90">Week {{ $rotation->week }}</p>
                            <p class="text-2xl font-bold">{{ $rotation->program }}</p>
                        </div>
                        @if($isCurrent)
                            <span class="rounded-full bg-white/25 px-2.5 py-1 text-xs font-semibold backdrop-blur">This week</span>
                        @endif
                    </div>
                    <dl class="mt-5 grid grid-cols-3 gap-2 text-center">
                        @foreach(['Sets' => $rotation->sets, 'Reps' => $rotation->reps, '1RM' => $rotation->weight_percent.'%'] as $label => $value)
                            <div class="flex flex-col-reverse rounded-xl bg-black/20 p-2">
                                <dt class="text-[11px] uppercase tracking-wide text-white/90">{{ $label }}</dt>
                                <dd class="text-xl font-bold tabular-nums">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Weekly Day Breakdown --}}
    <flux:card class="!rounded-2xl">
        <flux:heading size="lg" level="2" class="mb-4">{{ $this->schedule->hasCustomisations() ? 'Your Weekly Day Plan' : 'Weekly Day Plan' }}</flux:heading>
        <ol class="relative -mx-2 flex snap-x gap-3 overflow-x-auto px-2 pb-2 lg:grid lg:grid-cols-7 lg:overflow-visible">
            @foreach(\App\Services\UserSchedule::WEEKDAYS as $dayName)
                @php
                    $sessionKey = $this->schedule->sessionKeyFor($dayName) ?? '';
                    $session = $sessionKey ? $this->sessions->get($sessionKey) : null;
                    $isToday = $dayName === $todayName;
                    $isCustomDay = $this->schedule->hasCustomDay($dayName);
                @endphp
                <li class="flex min-w-36 snap-start flex-col gap-2 rounded-2xl border p-4 lg:min-w-0 {{ $isToday ? 'border-emerald-400 bg-emerald-50 dark:border-emerald-500/50 dark:bg-emerald-500/10' : 'border-zinc-200 dark:border-white/10' }}"
                    @if($isToday) aria-current="date" @endif>
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-semibold">{{ $dayName }}</p>
                        @if($isToday)
                            <span class="size-2 animate-pulse rounded-full bg-emerald-500" aria-hidden="true"></span>
                            <span class="sr-only">(today)</span>
                        @endif
                    </div>
                    @if($isEditing)
                        <flux:select size="sm" wire:model.live="dayPlan.{{ $dayName }}" :aria-label="'Session for '.$dayName">
                            <flux:select.option value="{{ $this::REST_DAY }}">Rest</flux:select.option>
                            @foreach($this->sessions as $optionKey => $optionSession)
                                <flux:select.option value="{{ $optionKey }}">{{ strtoupper($optionKey) }}: {{ $optionSession->primary_muscle_group }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                    @if($isCustomDay)
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-400">Changed by you</span>
                    @endif
                    @if($sessionKey)
                        <flux:badge color="emerald" size="sm" class="self-start">Session {{ strtoupper($sessionKey) }}</flux:badge>
                        <p class="text-sm font-medium">{{ $session?->primary_muscle_group ?? '—' }}</p>
                        <p class="text-xs text-zinc-600 dark:text-zinc-400">+ {{ $session?->secondary_muscle_group ?? '—' }}</p>
                    @else
                        <flux:badge color="zinc" size="sm" icon="moon" class="self-start">Rest</flux:badge>
                        <p class="text-xs text-zinc-600 dark:text-zinc-400">Recover &amp; recharge</p>
                    @endif
                </li>
            @endforeach
        </ol>
    </flux:card>

    {{-- Session Details --}}
    <div class="grid gap-6 xl:grid-cols-3">
        @foreach($this->sessions as $sessionKey => $session)
            @php
                $primaryExercises = $this->workoutsBySession[$session->primary_muscle_group] ?? [];
                $secondaryExercises = $this->workoutsBySession[$session->secondary_muscle_group] ?? [];
            @endphp
            <flux:card class="!rounded-2xl">
                <div class="mb-4 flex items-center gap-3">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-linear-to-br from-emerald-400 to-cyan-500 text-lg font-bold uppercase text-white shadow-md shadow-emerald-500/25" aria-hidden="true">{{ $sessionKey }}</span>
                    <div>
                        <flux:heading size="lg" level="2">Session {{ strtoupper($sessionKey) }}</flux:heading>
                        <flux:text class="text-sm">Primary: {{ $session->primary_muscle_group }} · Secondary: {{ $session->secondary_muscle_group }}</flux:text>
                    </div>
                </div>

                <div class="space-y-4">
                    @foreach(['Primary Exercises' => $primaryExercises, 'Secondary Exercises' => $secondaryExercises] as $listLabel => $exercises)
                        @if(count($exercises))
                            @php
                                $muscleGroup = $exercises[0]->session;
                                $includedExercises = $this->schedule->includedWorkoutsFor($muscleGroup)->all();
                                $swappedCount = count(array_filter($includedExercises, fn ($ex) => $ex->substitutes_for_workout_id));
                                $switchedOffCount = count($exercises) - count($includedExercises);
                                $listedExercises = $isEditing ? $exercises : $includedExercises;
                            @endphp
                            <div>
                                <h3 class="mb-2 text-xs font-semibold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">{{ $listLabel }}</h3>
                                @if(count($listedExercises))
                                    <ol class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 dark:divide-white/5 dark:border-white/10">
                                        @foreach($listedExercises as $ex)
                                            @php
                                                $substitute = $isEditing ? $this->schedule->substituteFor($ex) : null;
                                                $isIncluded = $isEditing ? ! $this->schedule->isExcluded($ex) : true;
                                                $exerciseForTarget = $substitute ?? $ex;
                                                $targetWeight = $this->trainingMaxes->targetWeightFor($exerciseForTarget, $currentRotation);
                                            @endphp
                                            <li wire:key="exercise-{{ $sessionKey }}-{{ $ex->id }}-{{ $ex->substitutes_for_workout_id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-sm">
                                                <span class="w-5 text-center text-xs font-semibold tabular-nums text-zinc-500 dark:text-zinc-400">{{ $loop->iteration }}</span>
                                                <span class="flex min-w-0 flex-1 flex-col">
                                                    <x-ui.exercise-name :workout="$ex" :info="! $isEditing || $isIncluded" @class(['text-zinc-400 line-through dark:text-zinc-500' => ! $isIncluded]) />
                                                    @if($ex->substitutes_for_workout_id)
                                                        <span class="text-xs text-zinc-500 dark:text-zinc-400">Swapped in by you</span>
                                                    @elseif($substitute)
                                                        <span class="flex flex-wrap items-center gap-x-1 text-xs text-emerald-700 dark:text-emerald-400">
                                                            <flux:icon.arrows-right-left variant="micro" class="size-3" aria-hidden="true" />
                                                            <span class="whitespace-nowrap">Swapped for</span>
                                                            <x-ui.exercise-name :workout="$substitute" class="font-medium" />
                                                        </span>
                                                    @endif
                                                    @if($targetWeight !== null && ($isIncluded || $substitute))
                                                        <span class="text-xs font-semibold tabular-nums text-emerald-700 dark:text-emerald-400" title="This week's target: {{ $currentRotation->weight_percent }}% of your 1RM">{{ auth()->user()->weightUnit()->format((float) $targetWeight) }}</span>
                                                    @elseif($currentRotation && $this->trainingMaxes->isLoaded($exerciseForTarget) && ($isIncluded || $substitute))
                                                        <span class="text-xs tabular-nums text-zinc-600 dark:text-zinc-400">{{ $currentRotation->weight_percent }}% 1RM · <flux:link :href="route('settings.training-maxes')" wire:navigate class="text-xs">Set your max</flux:link></span>
                                                    @endif
                                                </span>
                                                @if($isEditing)
                                                    @if($substitute)
                                                        <flux:button size="xs" variant="ghost" icon="arrow-uturn-left" wire:click="removeSwap({{ $ex->id }})">Undo swap</flux:button>
                                                    @elseif(! $isIncluded)
                                                        @php $swapOptions = $this->schedule->swapOptionsFor($ex); @endphp
                                                        @if($swapOptions->isNotEmpty())
                                                            <flux:dropdown position="bottom" align="end">
                                                                <flux:button size="xs" variant="ghost" icon="arrows-right-left">Swap</flux:button>
                                                                <flux:menu>
                                                                    <flux:menu.heading>Instead of {{ $ex->displayName() }}</flux:menu.heading>
                                                                    @foreach($swapOptions as $option)
                                                                        <flux:menu.item wire:click="swapExercise({{ $ex->id }}, {{ $option->id }})">{{ $option->displayName() }}</flux:menu.item>
                                                                    @endforeach
                                                                </flux:menu>
                                                            </flux:dropdown>
                                                        @endif
                                                    @endif
                                                    <flux:switch :checked="$isIncluded" wire:click="toggleExercise({{ $ex->id }})" :aria-label="'Include '.$ex->displayName()" />
                                                @endif
                                            </li>
                                        @endforeach
                                    </ol>
                                @else
                                    <p class="rounded-xl border border-dashed border-zinc-200 px-3 py-2 text-sm text-zinc-600 dark:border-white/10 dark:text-zinc-400">All exercises switched off.</p>
                                @endif
                                @if(! $isEditing && ($switchedOffCount > 0 || $swappedCount > 0))
                                    <p class="mt-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                                        {{ collect([
                                            $switchedOffCount > 0 ? $switchedOffCount.' '.Str::plural('exercise', $switchedOffCount).' switched off by you' : null,
                                            $swappedCount > 0 ? $swappedCount.' swapped' : null,
                                        ])->filter()->implode(' · ') }}
                                    </p>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>
            </flux:card>
        @endforeach
    </div>

    @php $pendingProgramme = $pendingProgrammeId ? $this->programmes->firstWhere('id', $pendingProgrammeId) : null; @endphp
    <flux:modal wire:model="showProgrammeConfirmation" class="w-full max-w-md">
        @if($pendingProgramme)
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">Switch to {{ $pendingProgramme->name }}?</flux:heading>
                    <flux:text class="mt-2">
                        Your schedule becomes {{ $pendingProgramme->name }} ({{ $pendingProgramme->days_per_week }} days a week), starting at week 1 this week.
                        @if($this->schedule->hasCustomisations())
                            Your day and exercise changes are cleared, because they belong to your current programme.
                        @endif
                        Your logged workouts and training maxes are kept.
                    </flux:text>
                </div>
                <div class="flex gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" class="flex-1">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" icon="arrows-right-left" class="flex-1" wire:click="switchProgramme">Switch</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal wire:model="showRestartConfirmation" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Restart the programme from week 1?</flux:heading>
                <flux:text class="mt-2">This week becomes week 1 ({{ $this->rotations->firstWhere('week', 1)?->program }}) of the 3-week rotation. Your logged workouts and schedule changes are kept.</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="flex-1">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" icon="arrow-path" class="flex-1" wire:click="restartProgramme">Restart</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model="showResetConfirmation" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Reset to the programme?</flux:heading>
                <flux:text class="mt-2">This switches every exercise back on and puts every day back to the programme's session.</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="flex-1">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" icon="arrow-uturn-left" class="flex-1" wire:click="resetToProgramme">Reset</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
