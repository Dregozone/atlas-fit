<?php

use App\Models\Workout;
use App\Models\CompletedWorkout;
use App\Services\TrainingMaxes;
use App\Services\UserClock;
use App\Services\UserSchedule;
use App\Services\WeightUnit;
use App\Services\WorkoutLog;
use App\Services\WorkoutLogger;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Workouts')] class extends Component {

    public string $equipment = '';

    public int $sets = 3;

    public int $reps = 5;

    /**
     * The weight lifted, in the user's chosen unit. Stored in lbs.
     */
    public float $weight = 0;

    /** Whether the sets are logged one row each instead of as one line. */
    public bool $logIndividually = false;

    /** @var list<array{reps: int|string, weight: float|string}> One row per set, weights in the user's unit. */
    public array $setRows = [];

    public string $notes = '';

    /** How hard it felt, 1–10 (optional). */
    public ?int $rpe = null;

    /** Heaviest weight that can be logged, in lbs. */
    public const MAX_WEIGHT_LBS = WorkoutLog::MAX_WEIGHT_LBS;

    public bool $showSuccess = false;

    /** When the form was pre-filled from the user's last set of the chosen exercise, that set's local date. */
    public ?string $prefilledFrom = null;

    /**
     * "Repeat last time": picking an exercise fills in the sets, reps and weight the user last logged for it.
     */
    public function updatedEquipment(string $equipment): void
    {
        $lastSet = $equipment !== '' ? app(WorkoutLogger::class)->lastSetFor(auth()->user(), $equipment) : null;

        if (! $lastSet) {
            $this->prefilledFrom = null;

            return;
        }

        $this->sets = (int) $lastSet->sets;
        $this->reps = (int) $lastSet->reps;
        $this->weight = $this->unit->fromLbs((float) $lastSet->weight);
        $this->prefilledFrom = $this->clock->local($lastSet->created_at)->format('D j M');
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
    public function availableExercises()
    {
        return Workout::orderBy('is_alternative')->orderBy('id')->get()
            ->unique('equipment')
            ->sortBy(fn (Workout $workout) => $workout->displayName())
            ->values();
    }

    #[Computed]
    public function recentWorkouts()
    {
        return CompletedWorkout::where('user_id', auth()->id())
            ->where('is_deleted', false)
            ->with('completedSets')
            ->orderByDesc('created_at')
            ->take(10)
            ->get();
    }

    /**
     * Expands the quick entry into one row per set, pre-filled with today's plan for the exercise
     * when there is one, otherwise with the sets, reps and weight already entered.
     */
    public function updatedLogIndividually(bool $logIndividually): void
    {
        if (! $logIndividually || $this->setRows !== []) {
            return;
        }

        [$sets, $reps, $weight] = $this->plannedSetFor($this->equipment) ?? [$this->sets, $this->reps, $this->weight];

        $this->setRows = array_fill(0, max(1, min($sets, WorkoutLog::MAX_INDIVIDUAL_SETS)), ['reps' => $reps, 'weight' => $weight]);
    }

    public function addSetRow(): void
    {
        if (count($this->setRows) >= WorkoutLog::MAX_INDIVIDUAL_SETS) {
            return;
        }

        $this->setRows[] = end($this->setRows) ?: ['reps' => $this->reps, 'weight' => $this->weight];
    }

    public function removeSetRow(int $index): void
    {
        unset($this->setRows[$index]);
        $this->setRows = array_values($this->setRows);
    }

    /**
     * Today's planned sets, reps and target weight (in the user's unit) for an exercise, when the
     * user has a rotation this week and the exercise is in the programme.
     *
     * @return array{0: int, 1: int, 2: float}|null
     */
    private function plannedSetFor(string $equipment): ?array
    {
        $workout = Workout::where('equipment', $equipment)->first();
        $rotation = (new UserSchedule(auth()->user()))->rotationFor($this->clock->today());

        if (! $workout || ! $rotation) {
            return null;
        }

        $target = (new TrainingMaxes(auth()->user()))->targetWeightFor($workout, $rotation);

        return [(int) $rotation->sets, (int) $rotation->reps, $target !== null ? $this->unit->fromLbs($target) : $this->weight];
    }

    public function logWorkout(): void
    {
        $this->validate(WorkoutLog::rules($this->unit, $this->logIndividually), [], WorkoutLog::attributes());

        $logged = app(WorkoutLogger::class)->logEntry(auth()->user(), [
            'equipment' => $this->equipment,
            'sets' => $this->sets,
            'reps' => $this->reps,
            'weight' => $this->unit->toLbs($this->weight),
            'notes' => $this->notes,
            'rpe' => $this->rpe,
            'set_rows' => $this->logIndividually
                ? array_map(fn (array $row) => ['reps' => (int) $row['reps'], 'weight' => $this->unit->toLbs((float) $row['weight'])], $this->setRows)
                : null,
        ]);

        $this->reset(['equipment', 'sets', 'reps', 'weight', 'prefilledFrom', 'logIndividually', 'setRows', 'notes', 'rpe']);
        $this->sets = 3;
        $this->reps = 5;
        $this->showSuccess = true;
        unset($this->recentWorkouts);

        $this->dispatch('celebrate', message: $logged['personal_best'] ?? 'Workout logged — great work!', big: $logged['personal_best'] !== null);

        foreach ($logged['achievements'] as $message) {
            $this->dispatch('celebrate', message: $message, big: true);
        }
    }

    public function deleteWorkout(int $id): void
    {
        $workout = CompletedWorkout::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $workout->update(['is_deleted' => true]);
        unset($this->recentWorkouts);
    }
};
?>

<div class="af-stagger flex flex-col gap-6">

    <x-ui.page-header icon="bolt" eyebrow="Train" title="Workouts" subtitle="Log your workout sets and track your progress." />

    <div class="grid gap-6 lg:grid-cols-5">

        {{-- Log Workout Form --}}
        <flux:card class="!rounded-2xl lg:col-span-2">
            <flux:heading size="lg" level="2" class="mb-1">Log a Workout</flux:heading>
            <flux:text class="mb-5">Every set counts. Pick an exercise and record what you lifted, or <flux:link :href="route('session')" wire:navigate>work through today's session</flux:link>.</flux:text>

            @if($showSuccess)
                <x-ui.success-banner title="Workout logged successfully!" class="mb-5" wire:key="workout-success-{{ $this->recentWorkouts->first()?->id }}">
                    Another one in the books — keep that momentum going.
                </x-ui.success-banner>
            @endif

            <form wire:submit="logWorkout" class="space-y-5"
                x-data="{
                    step(field, amount, min, max) {
                        const next = Math.round((Number($wire[field]) + amount) * 10) / 10;
                        $wire[field] = Math.min(max, Math.max(min, next));
                    },
                }"
            >
                <flux:field>
                    <flux:label>Exercise</flux:label>
                    <flux:select variant="listbox" searchable wire:model.live="equipment" placeholder="Select an exercise...">
                        @foreach($this->availableExercises as $ex)
                            <flux:select.option :value="$ex->equipment">
                                <x-ui.exercise-name :workout="$ex" :info="false" />
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="equipment" />
                    @if($prefilledFrom)
                        <flux:text class="text-xs" data-test="prefilled-from">
                            <flux:icon.arrow-path variant="micro" class="inline size-3.5" aria-hidden="true" /> Repeating last time ({{ $prefilledFrom }}). Adjust if needed.
                        </flux:text>
                    @endif
                </flux:field>

                @php
                    $unitLabel = $this->unit->label();
                    $weightStep = $this->unit->step();
                    $maxWeight = $this->unit->fromLbs($this::MAX_WEIGHT_LBS);
                @endphp

                <flux:switch wire:model.live="logIndividually" label="Log sets individually" description="One row per set, for when reps or weight change between sets." align="left" />

                @if($logIndividually)
                    <div class="space-y-2" role="group" aria-label="Sets">
                        <div class="grid grid-cols-[2rem_1fr_1fr_2rem] items-center gap-2 px-1 text-xs font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-400">
                            <span>Set</span><span>Reps</span><span>Weight ({{ $unitLabel }})</span><span class="sr-only">Remove</span>
                        </div>
                        @foreach($setRows as $index => $row)
                            <div wire:key="set-row-{{ $index }}" class="grid grid-cols-[2rem_1fr_1fr_2rem] items-start gap-2">
                                <span class="pt-2 text-center text-sm font-semibold tabular-nums text-zinc-600 dark:text-zinc-400">{{ $index + 1 }}</span>
                                <flux:field>
                                    <flux:input wire:model="setRows.{{ $index }}.reps" type="number" min="1" max="100" :aria-label="'Set '.($index + 1).' reps'" class="[&_input]:text-center" />
                                    <flux:error name="setRows.{{ $index }}.reps" />
                                </flux:field>
                                <flux:field>
                                    <flux:input wire:model="setRows.{{ $index }}.weight" type="number" min="0" step="{{ $weightStep }}" :aria-label="'Set '.($index + 1).' weight'" class="[&_input]:text-center" />
                                    <flux:error name="setRows.{{ $index }}.weight" />
                                </flux:field>
                                @if(count($setRows) > 1)
                                    <flux:button type="button" size="sm" variant="ghost" icon="x-mark" wire:click="removeSetRow({{ $index }})" :aria-label="'Remove set '.($index + 1)" />
                                @endif
                            </div>
                        @endforeach
                        <flux:error name="setRows" />
                        @if(count($setRows) < \App\Services\WorkoutLog::MAX_INDIVIDUAL_SETS)
                            <flux:button type="button" size="sm" variant="subtle" icon="plus" wire:click="addSetRow">Add set</flux:button>
                        @endif
                    </div>
                @else
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach(['sets' => ['Sets', 1, 1, 100], 'reps' => ['Reps', 1, 1, 100]] as $field => [$label, $stepBy, $min, $max])
                        <flux:field>
                            <flux:label>{{ $label }}</flux:label>
                            <div class="flex items-center gap-1.5">
                                <flux:button type="button" variant="filled" icon="minus" class="!size-11 shrink-0" x-on:click="step('{{ $field }}', -{{ $stepBy }}, {{ $min }}, {{ $max }})" aria-label="Decrease {{ strtolower($label) }}" />
                                <flux:input wire:model="{{ $field }}" type="number" inputmode="numeric" min="{{ $min }}" max="{{ $max }}" class="min-w-0 text-center [&_input]:h-11 [&_input]:text-center" />
                                <flux:button type="button" variant="filled" icon="plus" class="!size-11 shrink-0" x-on:click="step('{{ $field }}', {{ $stepBy }}, {{ $min }}, {{ $max }})" aria-label="Increase {{ strtolower($label) }}" />
                            </div>
                            <flux:error name="{{ $field }}" />
                        </flux:field>
                    @endforeach
                </div>

                <flux:field>
                    <flux:label>Weight ({{ $unitLabel }})</flux:label>
                    <div class="flex items-center gap-1.5">
                        <flux:button type="button" variant="filled" icon="minus" class="!size-11 shrink-0" x-on:click="step('weight', -{{ $weightStep }}, 0, {{ $maxWeight }})" aria-label="Decrease weight by {{ $weightStep }} {{ $unitLabel }}" />
                        <flux:input wire:model="weight" type="number" inputmode="decimal" min="0" step="{{ $weightStep }}" class="min-w-0 [&_input]:h-11 [&_input]:text-center" />
                        <flux:button type="button" variant="filled" icon="plus" class="!size-11 shrink-0" x-on:click="step('weight', {{ $weightStep }}, 0, {{ $maxWeight }})" aria-label="Increase weight by {{ $weightStep }} {{ $unitLabel }}" />
                    </div>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Add plates">
                        @foreach($this->unit->plates() as $plate)
                            <button type="button" x-on:click="step('weight', {{ $plate * 2 }}, 0, {{ $maxWeight }})"
                                class="min-h-11 rounded-full border border-zinc-200 px-4 py-2 text-sm font-medium text-zinc-700 transition hover:border-emerald-400 hover:bg-emerald-50 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-emerald-500 active:scale-95 dark:border-white/10 dark:text-zinc-300 dark:hover:bg-emerald-500/10 dark:hover:text-emerald-300"
                            >+{{ $plate }} × 2</button>
                        @endforeach
                    </div>
                    <flux:error name="weight" />
                </flux:field>

                @endif

                <div class="grid grid-cols-[1fr_7rem] gap-4">
                    <flux:input wire:model="notes" label="Notes" placeholder="Optional, e.g. felt strong" maxlength="1000" />
                    <flux:select wire:model="rpe" label="Effort (RPE)" placeholder="—">
                        <flux:select.option value="">—</flux:select.option>
                        @foreach(range(10, 1) as $effort)
                            <flux:select.option :value="$effort">{{ $effort }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <div class="flex items-center justify-between rounded-xl bg-zinc-50 px-4 py-3 text-sm dark:bg-white/5" aria-live="polite">
                    <span class="text-zinc-600 dark:text-zinc-400">Total volume</span>
                    <span class="font-bold tabular-nums" x-text="($wire.logIndividually
                        ? $wire.setRows.reduce((total, row) => total + Number(row.reps) * Number(row.weight), 0)
                        : Number($wire.sets) * Number($wire.reps) * Number($wire.weight)).toLocaleString() + ' {{ $unitLabel }}'"></span>
                </div>

                <div class="sticky bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-20 -mx-2 rounded-2xl bg-white/90 p-2 backdrop-blur lg:static lg:mx-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none dark:bg-zinc-900/90 lg:dark:bg-transparent">
                    <flux:button type="submit" variant="primary" icon="check" class="h-12 w-full">
                        <span wire:loading.remove wire:target="logWorkout">Log Workout</span>
                        <span wire:loading wire:target="logWorkout">Saving…</span>
                    </flux:button>
                </div>
            </form>
        </flux:card>

        {{-- Recent Workouts --}}
        <flux:card class="!rounded-2xl lg:col-span-3">
            <div class="mb-5 flex items-center justify-between gap-3">
                <flux:heading size="lg" level="2">Recent Workouts (Last 10)</flux:heading>
                <div class="flex flex-wrap gap-1">
                    <flux:button :href="route('workouts.history')" wire:navigate size="sm" variant="ghost" icon="clock">See all history</flux:button>
                    <flux:button :href="route('progress')" wire:navigate size="sm" variant="ghost" icon="chart-bar">Progress</flux:button>
                </div>
            </div>

            @if($this->recentWorkouts->isEmpty())
                <x-ui.empty-state icon="bolt" title="No workouts logged yet. Get after it!" description="Your training history will appear here as soon as you log your first set." />
            @else
                <div class="space-y-5">
                    @php $localToday = $this->clock->today(); @endphp
                    @foreach($this->recentWorkouts->groupBy(fn ($workout) => $this->clock->local($workout->created_at)->toDateString()) as $date => $workouts)
                        @php $day = \Carbon\CarbonImmutable::parse($date, $this->clock->timezone()); @endphp
                        <section aria-label="{{ $day->format('l j F') }}">
                            <h3 class="mb-2 text-xs font-semibold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                                {{ $day->isSameDay($localToday) ? 'Today' : ($day->isSameDay($localToday->subDay()) ? 'Yesterday' : $day->format('D j M')) }}
                            </h3>
                            <ul class="space-y-2">
                                @foreach($workouts as $workout)
                                    <li wire:key="workout-{{ $workout->id }}" class="group flex items-center gap-3 rounded-xl border border-zinc-200 p-3 transition hover:border-emerald-300 dark:border-white/10 dark:hover:border-emerald-500/40">
                                        <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300" aria-hidden="true">
                                            <flux:icon.bolt variant="solid" class="size-5" />
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="font-medium"><x-ui.exercise-name :equipment="$workout->equipment" /></p>
                                            <x-ui.workout-summary :workout="$workout" :unit="$this->unit" />
                                        </div>
                                        <span class="hidden text-xs text-zinc-500 sm:inline dark:text-zinc-400">{{ $this->clock->local($workout->created_at)->format('d M') }}</span>
                                        <flux:button
                                            wire:click="deleteWorkout({{ $workout->id }})"
                                            wire:confirm="Remove this workout entry?"
                                            variant="ghost"
                                            icon="trash"
                                            class="!size-11 shrink-0"
                                            aria-label="Remove {{ \App\Models\Workout::nameFromEquipment($workout->equipment) }} entry"
                                        />
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
            @endif
        </flux:card>

    </div>
</div>
