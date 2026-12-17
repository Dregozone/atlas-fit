<?php

use App\Models\CompletedWorkout;
use App\Models\Rotation;
use App\Models\Workout;
use App\Services\TrainingMaxes;
use App\Services\UserClock;
use App\Services\UserSchedule;
use App\Services\WeightUnit;
use App\Services\WorkoutLogger;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title("Today's session")] class extends Component {

    /** Sets and reps used when there is no rotation to take them from. */
    public const DEFAULT_SETS = 3;

    public const DEFAULT_REPS = 5;

    /** Heaviest weight that can be logged, in lbs. */
    public const MAX_WEIGHT_LBS = 2000;

    /**
     * The values each exercise is logged with, in plan order. Weight is in the user's unit (null = none).
     *
     * @var array<int, array{sets: int, reps: int, weight: float|null}>
     */
    public array $entries = [];

    /**
     * Equipment the user has skipped today.
     *
     * @var list<string>
     */
    public array $skipped = [];

    public function mount(): void
    {
        $logger = app(WorkoutLogger::class);
        $trainingMaxes = new TrainingMaxes(auth()->user());

        foreach ($this->plan as $index => $workout) {
            $targetLbs = $trainingMaxes->targetWeightFor($workout, $this->rotation);
            $lastSet = $targetLbs === null ? $logger->lastSetFor(auth()->user(), $workout->equipment) : null;
            $weightLbs = $targetLbs ?? ($lastSet ? (float) $lastSet->weight : null);

            $this->entries[$index] = [
                'sets' => (int) ($this->rotation?->sets ?? self::DEFAULT_SETS),
                'reps' => (int) ($this->rotation?->reps ?? self::DEFAULT_REPS),
                'weight' => $weightLbs !== null ? $this->unit->fromLbs($weightLbs) : null,
            ];
        }
    }

    #[Computed]
    public function clock(): UserClock
    {
        return new UserClock(auth()->user());
    }

    #[Computed]
    public function unit(): WeightUnit
    {
        return auth()->user()->weightUnit();
    }

    #[Computed]
    public function schedule(): UserSchedule
    {
        return new UserSchedule(auth()->user());
    }

    #[Computed]
    public function rotation(): ?Rotation
    {
        return $this->schedule->rotationFor($this->clock->now());
    }

    /**
     * Today's exercises, primary muscle group then secondary, leaving out any the user switched off.
     *
     * @return Collection<int, Workout>
     */
    #[Computed]
    public function plan(): Collection
    {
        return $this->schedule->workoutsFor($this->clock->now()->format('l'));
    }

    /**
     * The user's sets logged today (their local day), keyed by equipment.
     *
     * @return Collection<string, Collection<int, CompletedWorkout>>
     */
    #[Computed]
    public function loggedToday(): Collection
    {
        return CompletedWorkout::where('user_id', auth()->id())
            ->active()
            ->whereBetween('created_at', $this->clock->utcBoundsFor($this->clock->today()))
            ->get()
            ->groupBy('equipment');
    }

    public function isDone(Workout $workout): bool
    {
        return $this->loggedToday->has($workout->equipment);
    }

    public function isSkipped(Workout $workout): bool
    {
        return ! $this->isDone($workout) && in_array($workout->equipment, $this->skipped, true);
    }

    /**
     * @return array{done: int, skipped: int, total: int, finished: bool, next: int|null}
     */
    #[Computed]
    public function progress(): array
    {
        $done = $this->plan->filter(fn (Workout $workout): bool => $this->isDone($workout))->count();
        $skipped = $this->plan->filter(fn (Workout $workout): bool => $this->isSkipped($workout))->count();
        $next = $this->plan->search(fn (Workout $workout): bool => ! $this->isDone($workout) && ! $this->isSkipped($workout));

        return [
            'done' => $done,
            'skipped' => $skipped,
            'total' => $this->plan->count(),
            'finished' => $this->plan->isNotEmpty() && $done + $skipped === $this->plan->count(),
            'next' => $next === false ? null : $next,
        ];
    }

    /**
     * Logs the exercise at the given position with its pre-filled (or adjusted) values.
     */
    public function done(int $index): void
    {
        $workout = $this->plan->get($index);

        abort_if($workout === null, 404);

        $this->validate([
            "entries.$index.sets" => 'required|integer|min:1|max:100',
            "entries.$index.reps" => 'required|integer|min:1|max:100',
            "entries.$index.weight" => 'nullable|numeric|min:0|max:'.$this->unit->fromLbs(self::MAX_WEIGHT_LBS),
        ], attributes: [
            "entries.$index.sets" => 'sets',
            "entries.$index.reps" => 'reps',
            "entries.$index.weight" => 'weight',
        ]);

        $entry = $this->entries[$index];

        $logged = app(WorkoutLogger::class)->log(
            auth()->user(),
            $workout->equipment,
            (int) $entry['sets'],
            (int) $entry['reps'],
            $this->unit->toLbs((float) ($entry['weight'] ?? 0)),
        );

        $this->skipped = array_values(array_diff($this->skipped, [$workout->equipment]));
        unset($this->loggedToday, $this->progress);

        if ($this->progress['finished']) {
            $this->dispatch('celebrate', message: 'Session complete — outstanding work!', big: true);
        } else {
            $this->dispatch('celebrate', message: $logged['personal_best'] ?? $workout->displayName().' done!', big: $logged['personal_best'] !== null);
            $this->dispatch('set-done');
        }

        foreach ($logged['achievements'] as $message) {
            $this->dispatch('celebrate', message: $message, big: true);
        }
    }

    public function skip(int $index): void
    {
        $workout = $this->plan->get($index);

        abort_if($workout === null, 404);

        $this->skipped = array_values(array_unique([...$this->skipped, $workout->equipment]));
        unset($this->progress);
    }

    public function unskip(int $index): void
    {
        $workout = $this->plan->get($index);

        abort_if($workout === null, 404);

        $this->skipped = array_values(array_diff($this->skipped, [$workout->equipment]));
        unset($this->progress);
    }
};
?>

<div class="af-stagger flex flex-col gap-6"
    x-data="{
        step(index, field, amount, min, max) {
            const next = Math.round((Number($wire.entries[index][field] ?? 0) + amount) * 10) / 10;
            $wire.$set('entries.' + index + '.' + field, Math.min(max, Math.max(min, next)), false);
        },
    }"
>
    @php
        $progress = $this->progress;
        $rotation = $this->rotation;
        $unitLabel = $this->unit->label();
        $weightStep = $this->unit->step();
        $maxWeight = $this->unit->fromLbs($this::MAX_WEIGHT_LBS);
        $session = $this->schedule->sessionFor($this->clock->now()->format('l'));
    @endphp

    <x-ui.page-header icon="bolt" eyebrow="Train · {{ $this->clock->now()->format('l') }}" title="Today's session"
        :subtitle="$session ? 'Session '.strtoupper($session->session).' — '.$session->primary_muscle_group.' & '.$session->secondary_muscle_group.($rotation ? ' · '.$rotation->program.' week' : '') : 'Rest day'">
        <x-slot:actions>
            <flux:button :href="route('dashboard')" wire:navigate variant="ghost" icon="arrow-left">Dashboard</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @if($this->plan->isEmpty())
        <flux:card class="!rounded-2xl">
            <x-ui.empty-state icon="moon" title="Rest day — nothing on the plan today." description="Recovery is part of the programme. You can still log anything you do on the Workouts page.">
                <flux:button :href="route('workouts')" wire:navigate size="sm" icon="bolt">Log a workout</flux:button>
            </x-ui.empty-state>
        </flux:card>
    @else
        @if($progress['finished'])
            <flux:card class="!rounded-2xl" data-test="session-summary">
                <div class="flex items-start gap-4">
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300" aria-hidden="true">
                        <flux:icon.trophy variant="solid" class="size-6" />
                    </span>
                    <div>
                        <flux:heading size="lg" level="2">Session complete!</flux:heading>
                        <flux:text class="mt-1">
                            {{ $progress['done'] }} {{ \Illuminate\Support\Str::plural('exercise', $progress['done']) }} done{{ $progress['skipped'] ? ', '.$progress['skipped'].' skipped' : '' }}.
                            @php
                                $volumeLbs = $this->plan->sum(fn ($workout) => $this->loggedToday->get($workout->equipment, collect())->sum(fn ($set) => $set->sets * $set->reps * $set->weight));
                            @endphp
                            @if($volumeLbs > 0)
                                Total volume {{ $this->unit->format($volumeLbs, 0) }}.
                            @endif
                            Refuel, rest and come back stronger.
                        </flux:text>
                    </div>
                </div>
            </flux:card>
        @endif

        <flux:card class="!rounded-2xl">
            <div class="mb-4 flex items-center justify-between gap-3">
                <flux:heading size="lg" level="2">Checklist</flux:heading>
                <span class="text-sm font-semibold tabular-nums" data-test="session-progress">{{ $progress['done'] }} of {{ $progress['total'] }} done</span>
            </div>
            <x-ui.progress-bar :percent="$progress['total'] ? ($progress['done'] / $progress['total']) * 100 : 0" color="bg-emerald-500" class="mb-5" label="Exercises done today" />

            <ol class="space-y-3">
                @foreach($this->plan as $index => $workout)
                    @php
                        $isDone = $this->isDone($workout);
                        $isSkipped = $this->isSkipped($workout);
                        $loggedSet = $isDone ? $this->loggedToday->get($workout->equipment)->sortByDesc('id')->first() : null;
                    @endphp
                    <li wire:key="session-{{ $workout->id }}-{{ $index }}" x-data="{ adjusting: false }"
                        @class([
                            'rounded-2xl border p-3 transition sm:p-4',
                            'border-emerald-300 bg-emerald-50/60 dark:border-emerald-500/30 dark:bg-emerald-500/5' => $isDone,
                            'border-zinc-200 opacity-60 dark:border-white/10' => $isSkipped,
                            'border-zinc-200 dark:border-white/10' => ! $isDone && ! $isSkipped,
                        ])
                        data-test="session-row" data-status="{{ $isDone ? 'done' : ($isSkipped ? 'skipped' : 'todo') }}"
                    >
                        <div class="flex items-start gap-3">
                            <span @class([
                                'mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg text-xs font-bold',
                                'bg-emerald-500 text-white' => $isDone,
                                'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' => ! $isDone,
                            ]) aria-hidden="true">
                                @if($isDone)
                                    <flux:icon.check variant="micro" class="size-4" />
                                @else
                                    {{ $loop->iteration }}
                                @endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="font-medium"><x-ui.exercise-name :workout="$workout" /></p>
                                <p class="text-sm tabular-nums text-zinc-600 dark:text-zinc-400">
                                    @if($isDone)
                                        Done: {{ $loggedSet->sets }} × {{ $loggedSet->reps }}{{ (float) $loggedSet->weight > 0 ? ' · '.$this->unit->format((float) $loggedSet->weight) : '' }}
                                    @elseif($isSkipped)
                                        Skipped
                                    @else
                                        <span x-text="$wire.entries[{{ $index }}].sets + ' × ' + $wire.entries[{{ $index }}].reps + (Number($wire.entries[{{ $index }}].weight) > 0 ? ' · ' + $wire.entries[{{ $index }}].weight + ' {{ $unitLabel }}' : '')">
                                            {{ $entries[$index]['sets'] }} × {{ $entries[$index]['reps'] }}{{ $entries[$index]['weight'] ? ' · '.$entries[$index]['weight'].' '.$unitLabel : '' }}
                                        </span>
                                    @endif
                                </p>
                            </div>
                        </div>

                        @unless($isDone)
                            @if($isSkipped)
                                <div class="mt-3 flex justify-end">
                                    <flux:button wire:click="unskip({{ $index }})" variant="ghost" icon="arrow-uturn-left" class="min-h-11">Undo skip</flux:button>
                                </div>
                            @else
                                <div x-show="adjusting" x-cloak class="mt-3 grid gap-3 sm:grid-cols-3">
                                    @foreach(['sets' => ['Sets', 1, 1, 100, 'numeric'], 'reps' => ['Reps', 1, 1, 100, 'numeric'], 'weight' => ["Weight ($unitLabel)", $weightStep, 0, $maxWeight, 'decimal']] as $field => [$label, $stepBy, $min, $max, $inputMode])
                                        <flux:field>
                                            <flux:label>{{ $label }}</flux:label>
                                            <div class="flex items-center gap-1.5">
                                                <flux:button type="button" variant="filled" icon="minus" class="!size-11 shrink-0" x-on:click="step({{ $index }}, '{{ $field }}', -{{ $stepBy }}, {{ $min }}, {{ $max }})" aria-label="Decrease {{ strtolower($label) }} for {{ $workout->displayName() }}" />
                                                <flux:input wire:model="entries.{{ $index }}.{{ $field }}" type="number" inputmode="{{ $inputMode }}" min="{{ $min }}" max="{{ $max }}" step="{{ $stepBy }}" class="min-w-0 [&_input]:h-11 [&_input]:text-center" aria-label="{{ $label }} for {{ $workout->displayName() }}" />
                                                <flux:button type="button" variant="filled" icon="plus" class="!size-11 shrink-0" x-on:click="step({{ $index }}, '{{ $field }}', {{ $stepBy }}, {{ $min }}, {{ $max }})" aria-label="Increase {{ strtolower($label) }} for {{ $workout->displayName() }}" />
                                            </div>
                                            <flux:error name="entries.{{ $index }}.{{ $field }}" />
                                        </flux:field>
                                    @endforeach
                                    @if($this->unit->plates())
                                        <div class="flex flex-wrap gap-2 sm:col-span-3" role="group" aria-label="Add plates">
                                            @foreach($this->unit->plates() as $plate)
                                                <button type="button" x-on:click="step({{ $index }}, 'weight', {{ $plate * 2 }}, 0, {{ $maxWeight }})"
                                                    class="min-h-11 rounded-full border border-zinc-200 px-4 py-2 text-sm font-medium text-zinc-700 transition hover:border-emerald-400 hover:bg-emerald-50 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-emerald-500 active:scale-95 dark:border-white/10 dark:text-zinc-300 dark:hover:bg-emerald-500/10 dark:hover:text-emerald-300"
                                                >+{{ $plate }} × 2</button>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>

                                <div class="mt-3 grid grid-cols-3 gap-2 sm:flex sm:justify-end">
                                    <flux:button wire:click="skip({{ $index }})" variant="ghost" class="min-h-11">Skip</flux:button>
                                    <flux:button type="button" variant="filled" icon="adjustments-horizontal" class="min-h-11" x-on:click="adjusting = ! adjusting" x-bind:aria-expanded="adjusting">Adjust</flux:button>
                                    <flux:button wire:click="done({{ $index }})" variant="primary" icon="check" class="min-h-11" aria-label="Done: {{ $workout->displayName() }}">Done</flux:button>
                                </div>
                            @endif
                        @endunless
                    </li>
                @endforeach
            </ol>
        </flux:card>

        {{-- Sticky primary action: log the next exercise on the list --}}
        @if($progress['next'] !== null)
            <div class="sticky bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-20 lg:bottom-6">
                <div class="flex items-center gap-3 rounded-2xl border border-zinc-200 bg-white/95 p-2 pl-4 shadow-lg backdrop-blur dark:border-white/10 dark:bg-zinc-900/95">
                    <span class="min-w-0 flex-1 truncate text-sm">
                        <span class="font-semibold tabular-nums">{{ $progress['done'] }}/{{ $progress['total'] }}</span>
                        · Next: {{ $this->plan[$progress['next']]->displayName() }}
                    </span>
                    <flux:button wire:click="done({{ $progress['next'] }})" variant="primary" icon="check" class="h-12 shrink-0">Done</flux:button>
                </div>
            </div>
        @endif
    @endif

    {{-- Rest timer: client-side only, started after each Done --}}
    <div wire:ignore
        x-data="{
            open: false,
            duration: 120,
            remaining: 0,
            timer: null,
            start(seconds = null) {
                if (seconds) { this.duration = seconds; }
                this.remaining = this.duration;
                this.open = true;
                clearInterval(this.timer);
                this.timer = setInterval(() => {
                    this.remaining = Math.max(0, this.remaining - 1);
                    if (this.remaining === 0) {
                        clearInterval(this.timer);
                        if (navigator.vibrate) { navigator.vibrate([200, 100, 200]); }
                    }
                }, 1000);
            },
            dismiss() {
                clearInterval(this.timer);
                this.open = false;
            },
            get display() {
                return Math.floor(this.remaining / 60) + ':' + String(this.remaining % 60).padStart(2, '0');
            },
        }"
        x-on:set-done.window="start()"
        x-show="open" x-cloak x-transition
        class="fixed inset-x-4 bottom-[calc(9rem+env(safe-area-inset-bottom))] z-40 mx-auto max-w-sm lg:bottom-24"
        role="timer" aria-label="Rest timer" data-test="rest-timer"
    >
        <div class="rounded-2xl bg-zinc-900 p-4 text-white shadow-2xl ring-1 ring-white/10">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-emerald-300">Rest</p>
                    <p class="text-3xl font-bold tabular-nums" x-text="remaining === 0 ? 'Go!' : display" aria-live="polite"></p>
                </div>
                <button type="button" x-on:click="dismiss()" class="flex size-11 items-center justify-center rounded-full bg-white/10 hover:bg-white/20" aria-label="Dismiss rest timer">
                    <flux:icon.x-mark class="size-5" />
                </button>
            </div>
            <div class="mt-3 grid grid-cols-3 gap-2" role="group" aria-label="Rest length">
                @foreach([90 => '90s', 120 => '2m', 180 => '3m'] as $seconds => $label)
                    <button type="button" x-on:click="start({{ $seconds }})"
                        class="min-h-11 rounded-xl text-sm font-semibold transition"
                        x-bind:class="duration === {{ $seconds }} ? 'bg-emerald-500 text-zinc-950' : 'bg-white/10 hover:bg-white/20'"
                    >{{ $label }}</button>
                @endforeach
            </div>
        </div>
    </div>
</div>
