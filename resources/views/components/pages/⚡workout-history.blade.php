<?php

use App\Models\CompletedWorkout;
use App\Models\Workout;
use App\Services\TrainingMaxes;
use App\Services\UserClock;
use App\Services\WeightUnit;
use App\Services\WorkoutLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Workout history')] class extends Component {
    use WithPagination;

    public const PER_PAGE = 25;

    /** Filter: only this exercise (equipment). */
    #[Url]
    public string $exercise = '';

    /** Filter: from this local date (Y-m-d), inclusive. */
    #[Url]
    public string $from = '';

    /** Filter: up to this local date (Y-m-d), inclusive. */
    #[Url]
    public string $to = '';

    public ?int $editingId = null;

    public bool $showEditModal = false;

    public string $equipment = '';

    public int $sets = 3;

    public int $reps = 5;

    /** In the user's unit. */
    public float $weight = 0;

    public bool $logIndividually = false;

    /** @var list<array{reps: int|string, weight: float|string}> Weights in the user's unit. */
    public array $setRows = [];

    public string $notes = '';

    public ?int $rpe = null;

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
        return Workout::orderBy('equipment')->pluck('equipment')
            ->merge(CompletedWorkout::where('user_id', auth()->id())->distinct()->pluck('equipment'))
            ->unique()
            ->sortBy(fn (string $equipment) => Workout::nameFromEquipment($equipment))
            ->values();
    }

    /**
     * The user's logged workouts, newest first, filtered and paginated.
     */
    #[Computed]
    public function workouts(): LengthAwarePaginator
    {
        $fromDate = $this->validDate($this->from);
        $toDate = $this->validDate($this->to);

        return CompletedWorkout::where('user_id', auth()->id())
            ->where('is_deleted', false)
            ->when($this->exercise !== '', fn ($query) => $query->where('equipment', $this->exercise))
            ->when($fromDate, fn ($query) => $query->where('created_at', '>=', $this->clock->utcBoundsFor($fromDate)[0]))
            ->when($toDate, fn ($query) => $query->where('created_at', '<', $this->clock->utcBoundsFor($toDate)[1]))
            ->with('completedSets')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['exercise', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('exercise', 'from', 'to');
        $this->resetPage();
    }

    public function editWorkout(int $id): void
    {
        $workout = $this->findOwnWorkout($id);

        $this->resetValidation();
        $this->editingId = $workout->id;
        $this->equipment = $workout->equipment;
        $this->sets = (int) $workout->sets;
        $this->reps = (int) $workout->reps;
        $this->weight = $this->unit->fromLbs((float) $workout->weight);
        $this->logIndividually = $workout->hasIndividualSets();
        $this->setRows = $workout->completedSets
            ->map(fn ($set) => ['reps' => $set->reps, 'weight' => $this->unit->fromLbs($set->weight)])
            ->all();
        $this->notes = $workout->notes ?? '';
        $this->rpe = $workout->rpe;
        $this->showEditModal = true;
    }

    public function updatedLogIndividually(bool $logIndividually): void
    {
        if ($logIndividually && $this->setRows === []) {
            $this->setRows = array_fill(0, max(1, min($this->sets, WorkoutLog::MAX_INDIVIDUAL_SETS)), ['reps' => $this->reps, 'weight' => $this->weight]);
        }
    }

    public function addSetRow(): void
    {
        if (count($this->setRows) < WorkoutLog::MAX_INDIVIDUAL_SETS) {
            $this->setRows[] = end($this->setRows) ?: ['reps' => $this->reps, 'weight' => $this->weight];
        }
    }

    public function removeSetRow(int $index): void
    {
        unset($this->setRows[$index]);
        $this->setRows = array_values($this->setRows);
    }

    /**
     * Saves the corrected entry, with the same rules as logging one.
     */
    public function updateWorkout(): void
    {
        $workout = $this->findOwnWorkout((int) $this->editingId);

        $this->validate(WorkoutLog::rules($this->unit, $this->logIndividually), [], WorkoutLog::attributes());

        $workout = app(WorkoutLog::class)->save(auth()->user(), [
            'equipment' => $this->equipment,
            'sets' => $this->sets,
            'reps' => $this->reps,
            'weight' => $this->unit->toLbs($this->weight),
            'notes' => $this->notes,
            'rpe' => $this->rpe,
            'set_rows' => $this->logIndividually
                ? array_map(fn (array $row) => ['reps' => (int) $row['reps'], 'weight' => $this->unit->toLbs((float) $row['weight'])], $this->setRows)
                : null,
        ], $workout);

        if ($bestSet = $workout->bestSet()) {
            (new TrainingMaxes(auth()->user()))->recordSet($workout->equipment, $bestSet['weight'], $bestSet['reps']);
        }

        $this->cancelEdit();
        unset($this->workouts);

        $this->dispatch('celebrate', message: 'Workout updated.');
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'showEditModal', 'equipment', 'sets', 'reps', 'weight', 'logIndividually', 'setRows', 'notes', 'rpe');
        $this->resetValidation();
    }

    public function deleteWorkout(int $id): void
    {
        $this->findOwnWorkout($id)->update(['is_deleted' => true]);
        unset($this->workouts);
    }

    private function findOwnWorkout(int $id): CompletedWorkout
    {
        return CompletedWorkout::where('user_id', auth()->id())
            ->where('is_deleted', false)
            ->with('completedSets')
            ->findOrFail($id);
    }

    private function validDate(string $date): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $date, $this->clock->timezone())->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
};
?>

<div class="af-stagger flex flex-col gap-6">
    @php
        $unitLabel = $this->unit->label();
        $localToday = $this->clock->today();
        $hasFilters = $exercise !== '' || $from !== '' || $to !== '';
    @endphp

    <x-ui.page-header icon="clock" eyebrow="Train" title="Workout history" subtitle="Every workout you've logged, newest first. Fix a wrong entry or remove it.">
        <x-slot:actions>
            <flux:button :href="route('workouts')" wire:navigate variant="ghost" icon="arrow-left">Back to workouts</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <flux:card class="!rounded-2xl">
        <div class="grid gap-4 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-end">
            <flux:select wire:model.live="exercise" label="Exercise" variant="listbox" searchable placeholder="All exercises">
                <flux:select.option value="">All exercises</flux:select.option>
                @foreach($this->availableExercises as $option)
                    <flux:select.option :value="$option">{{ Workout::nameFromEquipment($option) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model.live="from" type="date" label="From" :max="$localToday->toDateString()" />
            <flux:input wire:model.live="to" type="date" label="To" :max="$localToday->toDateString()" />
            @if($hasFilters)
                <flux:button variant="ghost" icon="x-mark" wire:click="clearFilters">Clear</flux:button>
            @endif
        </div>
    </flux:card>

    <flux:card class="!rounded-2xl">
        @if($this->workouts->isEmpty())
            <x-ui.empty-state icon="bolt"
                :title="$hasFilters ? 'No workouts match these filters.' : 'No workouts logged yet.'"
                :description="$hasFilters ? 'Try another exercise or a wider date range.' : 'Your full training history will appear here.'" />
        @else
            <div class="space-y-5">
                @foreach($this->workouts->getCollection()->groupBy(fn ($workout) => $this->clock->local($workout->created_at)->toDateString()) as $date => $workouts)
                    @php $day = \Carbon\CarbonImmutable::parse($date, $this->clock->timezone()); @endphp
                    <section aria-label="{{ $day->format('l j F Y') }}" wire:key="history-day-{{ $date }}">
                        <h2 class="mb-2 text-xs font-semibold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                            {{ $day->isSameDay($localToday) ? 'Today' : ($day->isSameDay($localToday->subDay()) ? 'Yesterday' : $day->format('D j M Y')) }}
                        </h2>
                        <ul class="space-y-2">
                            @foreach($workouts as $workout)
                                <li wire:key="history-workout-{{ $workout->id }}" class="flex items-center gap-3 rounded-xl border border-zinc-200 p-3 dark:border-white/10">
                                    <div class="min-w-0 flex-1">
                                        <p class="font-medium"><x-ui.exercise-name :equipment="$workout->equipment" /></p>
                                        <x-ui.workout-summary :workout="$workout" :unit="$this->unit" />
                                    </div>
                                    <span class="hidden text-xs text-zinc-500 sm:inline dark:text-zinc-400">{{ $this->clock->local($workout->created_at)->format('H:i') }}</span>
                                    <flux:button wire:click="editWorkout({{ $workout->id }})" variant="ghost" size="sm" icon="pencil-square" aria-label="Edit {{ Workout::nameFromEquipment($workout->equipment) }} entry" />
                                    <flux:button wire:click="deleteWorkout({{ $workout->id }})" wire:confirm="Remove this workout entry?" variant="ghost" size="sm" icon="trash" aria-label="Remove {{ Workout::nameFromEquipment($workout->equipment) }} entry" />
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            <div class="mt-6">
                <flux:pagination :paginator="$this->workouts" />
            </div>
        @endif
    </flux:card>

    <flux:modal wire:model.self="showEditModal" class="w-full max-w-lg">
        <form wire:submit="updateWorkout" class="space-y-5">
            <flux:heading size="lg">Edit workout</flux:heading>

            <flux:select wire:model="equipment" label="Exercise" variant="listbox" searchable>
                @foreach($this->availableExercises as $option)
                    <flux:select.option :value="$option">{{ Workout::nameFromEquipment($option) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:switch wire:model.live="logIndividually" label="Sets logged individually" align="left" />

            @if($logIndividually)
                <div class="space-y-2" role="group" aria-label="Sets">
                    <div class="grid grid-cols-[2rem_1fr_1fr_2rem] items-center gap-2 px-1 text-xs font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-400">
                        <span>Set</span><span>Reps</span><span>Weight ({{ $unitLabel }})</span><span class="sr-only">Remove</span>
                    </div>
                    @foreach($setRows as $index => $row)
                        <div wire:key="edit-set-row-{{ $index }}" class="grid grid-cols-[2rem_1fr_1fr_2rem] items-start gap-2">
                            <span class="pt-2 text-center text-sm font-semibold tabular-nums text-zinc-600 dark:text-zinc-400">{{ $index + 1 }}</span>
                            <flux:field>
                                <flux:input wire:model="setRows.{{ $index }}.reps" type="number" min="1" max="100" :aria-label="'Set '.($index + 1).' reps'" />
                                <flux:error name="setRows.{{ $index }}.reps" />
                            </flux:field>
                            <flux:field>
                                <flux:input wire:model="setRows.{{ $index }}.weight" type="number" min="0" step="{{ $this->unit->step() }}" :aria-label="'Set '.($index + 1).' weight ('.$unitLabel.')'" />
                                <flux:error name="setRows.{{ $index }}.weight" />
                            </flux:field>
                            @if(count($setRows) > 1)
                                <flux:button type="button" size="sm" variant="ghost" icon="x-mark" wire:click="removeSetRow({{ $index }})" :aria-label="'Remove set '.($index + 1)" />
                            @endif
                        </div>
                    @endforeach
                    <flux:error name="setRows" />
                    <flux:button type="button" size="sm" variant="subtle" icon="plus" wire:click="addSetRow">Add set</flux:button>
                </div>
            @else
                <div class="grid grid-cols-3 gap-3">
                    <flux:input wire:model="sets" type="number" min="1" max="100" label="Sets" />
                    <flux:input wire:model="reps" type="number" min="1" max="100" label="Reps" />
                    <flux:input wire:model="weight" type="number" min="0" step="{{ $this->unit->step() }}" label="Weight ({{ $unitLabel }})" />
                </div>
            @endif

            <div class="grid grid-cols-[1fr_7rem] gap-3">
                <flux:input wire:model="notes" label="Notes" maxlength="1000" />
                <flux:select wire:model="rpe" label="Effort (RPE)" placeholder="—">
                    <flux:select.option value="">—</flux:select.option>
                    @foreach(range(10, 1) as $effort)
                        <flux:select.option :value="$effort">{{ $effort }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="cancelEdit">Cancel</flux:button>
                <flux:button type="submit" variant="primary">Save changes</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
