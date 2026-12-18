<?php

use App\Models\Day;
use App\Models\Programme;
use App\Models\Rotation;
use App\Models\WorkoutSession;
use App\Models\Workout;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Title('Manage Schedule')] class extends Component {

    // Active tab
    public string $activeTab = 'rotations';

    /** The programme being edited. */
    public ?int $programmeId = null;

    /** Name for a new programme copied from the one being edited. */
    public string $copyName = '';

    // Rotation editing
    public ?int $editingRotationId = null;

    #[Validate('required|integer|min:1|max:3')]
    public int $rotationWeek = 1;

    #[Validate('required|string|max:100')]
    public string $rotationProgram = '';

    #[Validate('required|string|max:50')]
    public string $rotationSets = '';

    #[Validate('required|string|max:50')]
    public string $rotationReps = '';

    #[Validate('required|integer|min:1|max:100')]
    public int $rotationWeightPercent = 100;

    // Workout session editing
    public ?int $editingSessionId = null;

    #[Validate('required|string|max:50')]
    public string $sessionKey = '';

    #[Validate('required|string|max:100')]
    public string $sessionPrimary = '';

    #[Validate('required|string|max:100')]
    public string $sessionSecondary = '';

    // Day editing
    public ?int $editingDayId = null;

    #[Validate('required|string|max:20')]
    public string $dayName = '';

    #[Validate('nullable|string|max:50')]
    public string $daySession = '';

    // Workout exercise editing
    public ?int $editingWorkoutId = null;

    #[Validate('required|string|max:100')]
    public string $workoutSession = '';

    #[Validate('required|string|max:255')]
    public string $workoutEquipment = '';

    #[Validate('required|integer|min:1')]
    public int $workoutExerciseNo = 1;

    #[Validate('nullable|integer|min:1|max:100')]
    public ?int $workoutWeight1rm = null;

    #[Validate('nullable|string|max:100')]
    public string $workoutDisplayName = '';

    #[Validate('boolean')]
    public bool $workoutIsBenchmark = false;

    #[Validate('nullable|string|max:500')]
    public string $workoutDescription = '';

    #[Validate('nullable|url:http,https|max:255')]
    public string $workoutVideoUrl = '';

    #[Validate('boolean')]
    public bool $workoutIsAlternative = false;

    /** The exercise form's fields, reset together. */
    private const WORKOUT_FIELDS = ['workoutSession', 'workoutEquipment', 'workoutExerciseNo', 'workoutWeight1rm', 'workoutDisplayName', 'workoutIsBenchmark', 'workoutDescription', 'workoutVideoUrl', 'workoutIsAlternative'];

    public string $successMessage = '';

    public function mount(): void
    {
        $this->authorize('manage-schedule');

        $this->programmeId = Programme::default()->id;
    }

    #[Computed]
    public function programmes()
    {
        return Programme::orderByDesc('is_default')->orderBy('name')->get();
    }

    #[Computed]
    public function programme(): Programme
    {
        return $this->programmes->firstWhere('id', $this->programmeId) ?? Programme::default();
    }

    /**
     * Switching programme closes any open edit.
     */
    public function updatedProgrammeId(): void
    {
        $this->authorize('manage-schedule');

        $this->reset(['editingRotationId', 'editingDayId', 'editingWorkoutId', 'successMessage']);
        unset($this->programme, $this->rotations, $this->sessions, $this->days, $this->workouts);
    }

    #[Computed]
    public function rotations()
    {
        return Rotation::where('programme_id', $this->programme->id)->orderBy('week')->get();
    }

    #[Computed]
    public function sessions()
    {
        return WorkoutSession::where('programme_id', $this->programme->id)->orderBy('session')->get();
    }

    #[Computed]
    public function days()
    {
        $order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

        return Day::where('programme_id', $this->programme->id)->get()->sortBy(fn ($d) => array_search($d->day, $order));
    }

    #[Computed]
    public function workouts()
    {
        return Workout::where('programme_id', $this->programme->id)->orderBy('session')->orderBy('exercise_no')->get();
    }

    /**
     * Creates a new programme as a copy of the one being edited, and switches to editing it.
     */
    public function copyProgramme(): void
    {
        $this->authorize('manage-schedule');

        $this->validate(['copyName' => ['required', 'string', 'max:100', 'unique:programmes,name']], attributes: ['copyName' => 'programme name']);

        $copy = $this->programme->copyAs($this->copyName);

        $this->reset('copyName');
        unset($this->programmes);
        $this->programmeId = $copy->id;
        $this->updatedProgrammeId();
        $this->successMessage = "Created {$copy->name}. You're now editing it.";
    }

    // ── Rotation CRUD ─────────────────────────────────────────────────────────

    public function editRotation(int $id): void
    {
        $this->authorize('manage-schedule');

        $rotation = $this->programme->rotations()->findOrFail($id);
        $this->editingRotationId = $id;
        $this->rotationWeek = $rotation->week;
        $this->rotationProgram = $rotation->program;
        $this->rotationSets = $rotation->sets;
        $this->rotationReps = $rotation->reps;
        $this->rotationWeightPercent = $rotation->weight_percent;
    }

    public function saveRotation(): void
    {
        $this->authorize('manage-schedule');

        $this->validateOnly('rotationWeek');
        $this->validateOnly('rotationProgram');
        $this->validateOnly('rotationSets');
        $this->validateOnly('rotationReps');
        $this->validateOnly('rotationWeightPercent');

        $this->programme->rotations()->findOrFail($this->editingRotationId)->update([
            'week' => $this->rotationWeek,
            'program' => $this->rotationProgram,
            'sets' => $this->rotationSets,
            'reps' => $this->rotationReps,
            'weight_percent' => $this->rotationWeightPercent,
        ]);

        $this->reset(['editingRotationId', 'rotationWeek', 'rotationProgram', 'rotationSets', 'rotationReps', 'rotationWeightPercent']);
        $this->successMessage = 'Rotation updated.';
        unset($this->rotations);
    }

    public function cancelRotationEdit(): void
    {
        $this->reset(['editingRotationId', 'rotationWeek', 'rotationProgram', 'rotationSets', 'rotationReps', 'rotationWeightPercent']);
    }

    // ── Day CRUD ──────────────────────────────────────────────────────────────

    public function editDay(int $id): void
    {
        $this->authorize('manage-schedule');

        $day = $this->programme->days()->findOrFail($id);
        $this->editingDayId = $id;
        $this->dayName = $day->day;
        $this->daySession = $day->session ?? '';
    }

    public function saveDay(): void
    {
        $this->authorize('manage-schedule');

        $this->validateOnly('dayName');

        $this->programme->days()->findOrFail($this->editingDayId)->update([
            'day' => $this->dayName,
            'session' => $this->daySession ?: null,
        ]);

        $this->reset(['editingDayId', 'dayName', 'daySession']);
        $this->successMessage = 'Day updated.';
        unset($this->days);
    }

    public function cancelDayEdit(): void
    {
        $this->reset(['editingDayId', 'dayName', 'daySession']);
    }

    // ── Workout Exercise CRUD ─────────────────────────────────────────────────

    public function editWorkout(int $id): void
    {
        $this->authorize('manage-schedule');

        $workout = $this->programme->workouts()->findOrFail($id);
        $this->editingWorkoutId = $id;
        $this->workoutSession = $workout->session;
        $this->workoutEquipment = $workout->equipment;
        $this->workoutExerciseNo = $workout->exercise_no;
        $this->workoutWeight1rm = $workout->weight_1rm;
        $this->workoutDisplayName = $workout->display_name ?? '';
        $this->workoutIsBenchmark = $workout->is_benchmark;
        $this->workoutDescription = $workout->description ?? '';
        $this->workoutVideoUrl = $workout->video_url ?? '';
        $this->workoutIsAlternative = $workout->is_alternative;
    }

    public function saveWorkout(): void
    {
        $this->authorize('manage-schedule');

        $this->validateOnly('workoutSession');
        $this->validateOnly('workoutEquipment');
        $this->validateOnly('workoutExerciseNo');
        $this->validateOnly('workoutWeight1rm');
        $this->validateOnly('workoutDisplayName');
        $this->validateOnly('workoutIsBenchmark');
        $this->validateOnly('workoutDescription');
        $this->validateOnly('workoutVideoUrl');
        $this->validateOnly('workoutIsAlternative');

        $this->programme->workouts()->findOrFail($this->editingWorkoutId)->update([
            'session' => $this->workoutSession,
            'equipment' => $this->workoutEquipment,
            'exercise_no' => $this->workoutExerciseNo,
            'weight_1rm' => $this->workoutWeight1rm,
            'display_name' => $this->workoutDisplayName ?: null,
            'is_benchmark' => $this->workoutIsBenchmark,
            'description' => $this->workoutDescription ?: null,
            'video_url' => $this->workoutVideoUrl ?: null,
            'is_alternative' => $this->workoutIsAlternative,
        ]);

        $this->reset(['editingWorkoutId', ...self::WORKOUT_FIELDS]);
        $this->successMessage = 'Exercise updated.';
        unset($this->workouts);
    }

    public function cancelWorkoutEdit(): void
    {
        $this->reset(['editingWorkoutId', ...self::WORKOUT_FIELDS]);
    }
};
?>

    <div class="af-stagger flex flex-col gap-6">

        <x-ui.page-header icon="adjustments-horizontal" eyebrow="Admin" title="Manage Schedule" subtitle="Edit the workout programme, sessions, day assignments, and exercises." />

        @if($successMessage)
            <x-ui.success-banner wire:key="admin-success-{{ md5($successMessage.$editingRotationId.$editingDayId.$editingWorkoutId) }}">{{ $successMessage }}</x-ui.success-banner>
        @endif

        <flux:card class="!rounded-2xl">
            <div class="flex flex-col gap-4 md:flex-row md:items-end">
                <flux:field class="md:w-72">
                    <flux:label>Programme</flux:label>
                    <flux:select wire:model.live="programmeId" data-test="programme-selector">
                        @foreach($this->programmes as $programmeOption)
                            <flux:select.option :value="$programmeOption->id">{{ $programmeOption->name }}{{ $programmeOption->is_default ? ' (default)' : '' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </flux:field>
                <form wire:submit="copyProgramme" class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-end">
                    <flux:field class="flex-1">
                        <flux:label>Copy {{ $this->programme->name }} as a new programme</flux:label>
                        <flux:input wire:model="copyName" placeholder="New programme name" />
                        <flux:error name="copyName" />
                    </flux:field>
                    <flux:button type="submit" icon="document-duplicate">Copy</flux:button>
                </form>
            </div>
            <flux:text class="mt-3 text-sm">{{ $this->programme->level }} · {{ $this->programme->days_per_week }} days a week. {{ $this->programme->description }}</flux:text>
        </flux:card>

        <flux:tab.group>
            <flux:tabs wire:model="activeTab">
                <flux:tab name="rotations">Rotations</flux:tab>
                <flux:tab name="days">Days</flux:tab>
                <flux:tab name="exercises">Exercises</flux:tab>
            </flux:tabs>

            <flux:tab.panel name="rotations">
                <flux:card class="mt-4 !rounded-2xl">
                    <flux:heading size="lg" level="2" class="mb-4">3-Week Rotation Programme</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Week</flux:table.column>
                            <flux:table.column>Programme</flux:table.column>
                            <flux:table.column>Sets</flux:table.column>
                            <flux:table.column>Reps</flux:table.column>
                            <flux:table.column>Weight %</flux:table.column>
                            <flux:table.column></flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach($this->rotations as $rotation)
                                <flux:table.row>
                                    @if($editingRotationId === $rotation->id)
                                        <flux:table.cell><flux:input wire:model="rotationWeek" aria-label="Week" type="number" min="1" max="3" class="w-16" /></flux:table.cell>
                                        <flux:table.cell><flux:input wire:model="rotationProgram" aria-label="Programme" /></flux:table.cell>
                                        <flux:table.cell><flux:input wire:model="rotationSets" aria-label="Sets" /></flux:table.cell>
                                        <flux:table.cell><flux:input wire:model="rotationReps" aria-label="Reps" /></flux:table.cell>
                                        <flux:table.cell><flux:input wire:model="rotationWeightPercent" aria-label="Weight percent" type="number" class="w-20" /></flux:table.cell>
                                        <flux:table.cell>
                                            <div class="flex gap-2">
                                                <flux:button wire:click="saveRotation" size="sm" variant="primary">Save</flux:button>
                                                <flux:button wire:click="cancelRotationEdit" size="sm" variant="ghost">Cancel</flux:button>
                                            </div>
                                        </flux:table.cell>
                                    @else
                                        <flux:table.cell>{{ $rotation->week }}</flux:table.cell>
                                        <flux:table.cell>{{ $rotation->program }}</flux:table.cell>
                                        <flux:table.cell>{{ $rotation->sets }}</flux:table.cell>
                                        <flux:table.cell>{{ $rotation->reps }}</flux:table.cell>
                                        <flux:table.cell>{{ $rotation->weight_percent }}%</flux:table.cell>
                                        <flux:table.cell>
                                            <flux:button wire:click="editRotation({{ $rotation->id }})" size="sm" icon="pencil" variant="ghost" aria-label="Edit week {{ $rotation->week }}" />
                                        </flux:table.cell>
                                    @endif
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </flux:card>
            </flux:tab.panel>

            <flux:tab.panel name="days">
                <flux:card class="mt-4 !rounded-2xl">
                    <flux:heading size="lg" level="2" class="mb-4">Day → Session Assignments</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Day</flux:table.column>
                            <flux:table.column>Session</flux:table.column>
                            <flux:table.column></flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach($this->days as $day)
                                <flux:table.row>
                                    @if($editingDayId === $day->id)
                                        <flux:table.cell>
                                            <flux:input wire:model="dayName" aria-label="Day" />
                                        </flux:table.cell>
                                        <flux:table.cell>
                                            <flux:select wire:model="daySession" aria-label="Session">
                                                <flux:select.option value="">— Rest day —</flux:select.option>
                                                @foreach($this->sessions as $session)
                                                    <flux:select.option :value="$session->session">{{ $session->session }}</flux:select.option>
                                                @endforeach
                                            </flux:select>
                                        </flux:table.cell>
                                        <flux:table.cell>
                                            <div class="flex gap-2">
                                                <flux:button wire:click="saveDay" size="sm" variant="primary">Save</flux:button>
                                                <flux:button wire:click="cancelDayEdit" size="sm" variant="ghost">Cancel</flux:button>
                                            </div>
                                        </flux:table.cell>
                                    @else
                                        <flux:table.cell class="font-medium">{{ $day->day }}</flux:table.cell>
                                        <flux:table.cell>
                                            @if($day->session)
                                                <flux:badge color="emerald">{{ $day->session }}</flux:badge>
                                            @else
                                                <flux:badge color="zinc">Rest</flux:badge>
                                            @endif
                                        </flux:table.cell>
                                        <flux:table.cell>
                                            <flux:button wire:click="editDay({{ $day->id }})" size="sm" icon="pencil" variant="ghost" aria-label="Edit {{ $day->day }}" />
                                        </flux:table.cell>
                                    @endif
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </flux:card>
            </flux:tab.panel>

            <flux:tab.panel name="exercises">
                <flux:card class="mt-4 !rounded-2xl">
                    <flux:heading size="lg" level="2" class="mb-4">Exercises</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Session</flux:table.column>
                            <flux:table.column>#</flux:table.column>
                            <flux:table.column>Exercise</flux:table.column>
                            <flux:table.column>Shown as</flux:table.column>
                            <flux:table.column>1RM %</flux:table.column>
                            <flux:table.column></flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach($this->workouts as $workout)
                                <flux:table.row>
                                    @if($editingWorkoutId === $workout->id)
                                        <flux:table.cell><flux:input wire:model="workoutSession" aria-label="Session" /></flux:table.cell>
                                        <flux:table.cell><flux:input wire:model="workoutExerciseNo" aria-label="Exercise number" type="number" class="w-16" /></flux:table.cell>
                                        <flux:table.cell><flux:input wire:model="workoutEquipment" aria-label="Exercise" /></flux:table.cell>
                                        <flux:table.cell><flux:input wire:model="workoutDisplayName" aria-label="Display name" placeholder="{{ \App\Models\Workout::nameFromEquipment($workout->equipment) }}" /></flux:table.cell>
                                        <flux:table.cell><flux:input wire:model="workoutWeight1rm" aria-label="1RM percent" type="number" class="w-20" /></flux:table.cell>
                                        <flux:table.cell>
                                            <div class="flex gap-2">
                                                <flux:button wire:click="saveWorkout" size="sm" variant="primary">Save</flux:button>
                                                <flux:button wire:click="cancelWorkoutEdit" size="sm" variant="ghost">Cancel</flux:button>
                                            </div>
                                        </flux:table.cell>
                                    @else
                                        <flux:table.cell>{{ $workout->session }}</flux:table.cell>
                                        <flux:table.cell>{{ $workout->is_alternative ? 'Alt.' : $workout->exercise_no }}</flux:table.cell>
                                        <flux:table.cell class="font-medium">{{ $workout->equipment }}</flux:table.cell>
                                        <flux:table.cell><x-ui.exercise-name :workout="$workout" /></flux:table.cell>
                                        <flux:table.cell>{{ $workout->weight_1rm ? $workout->weight_1rm . '%' : '—' }}</flux:table.cell>
                                        <flux:table.cell>
                                            <flux:button wire:click="editWorkout({{ $workout->id }})" size="sm" icon="pencil" variant="ghost" aria-label="Edit {{ $workout->equipment }}" />
                                        </flux:table.cell>
                                    @endif
                                </flux:table.row>
                                @if($editingWorkoutId === $workout->id)
                                    <flux:table.row>
                                        <flux:table.cell colspan="6" class="!whitespace-normal">
                                            <div class="grid gap-4 py-2 md:grid-cols-2">
                                                <flux:textarea wire:model="workoutDescription" label="How-to cues" rows="3" placeholder="1–3 short lines on how to do it" />
                                                <div class="space-y-4">
                                                    <flux:input wire:model="workoutVideoUrl" label="Video link" type="url" placeholder="https://…" />
                                                    <flux:switch wire:model="workoutIsBenchmark" label="Benchmark lift" />
                                                    <flux:switch wire:model="workoutIsAlternative" label="Alternative only (offered as a swap, not in the programme)" />
                                                </div>
                                            </div>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endif
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </flux:card>
            </flux:tab.panel>
        </flux:tab.group>

    </div>