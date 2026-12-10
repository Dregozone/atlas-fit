<?php

use App\Models\Workout;
use App\Services\OneRepMax;
use App\Services\TrainingMaxes;
use App\Services\UserSchedule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Training maxes')] class extends Component
{
    /** @var array<int, array{equipment: string, lbs: string}> One row per exercise; keyed by position because equipment names contain dots. */
    public array $maxes = [];

    public function mount(): void
    {
        $this->fillFromStoredMaxes();
    }

    #[Computed]
    public function trainingMaxes(): TrainingMaxes
    {
        return new TrainingMaxes(auth()->user());
    }

    /**
     * The four benchmark lifts first, then the other loaded exercises in the user's own programme.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function exercises(): array
    {
        $schedule = new UserSchedule(auth()->user());

        $programmeExercises = collect(UserSchedule::WEEKDAYS)
            ->map(fn (string $dayName) => $schedule->sessionFor($dayName))
            ->filter()
            ->flatMap(fn ($session) => $schedule->includedWorkoutsFor($session->primary_muscle_group)
                ->concat($schedule->includedWorkoutsFor($session->secondary_muscle_group)))
            ->filter(fn (Workout $workout) => $this->trainingMaxes->isLoaded($workout))
            ->pluck('equipment');

        return collect(TrainingMaxes::BENCHMARK_LIFTS)
            ->values()
            ->concat($programmeExercises)
            ->unique()
            ->values()
            ->all();
    }

    public function save(): void
    {
        $this->validate([
            'maxes' => ['array'],
            'maxes.*.lbs' => ['nullable', 'numeric', 'min:1', 'max:2000'],
        ], [], ['maxes.*.lbs' => 'max']);

        foreach ($this->maxes as $row) {
            if (! in_array($row['equipment'], $this->exercises, true)) {
                continue;
            }

            $entered = $row['lbs'] === '' || $row['lbs'] === null ? null : round((float) $row['lbs'], 2);
            $stored = $this->trainingMaxes->maxFor($row['equipment']);

            if ($entered !== null && $stored && OneRepMax::formatLbs($stored->one_rep_max_lbs) === OneRepMax::formatLbs($entered)) {
                continue;
            }

            $this->trainingMaxes->setManual($row['equipment'], $entered);
        }

        unset($this->trainingMaxes);
        $this->fillFromStoredMaxes();

        $this->dispatch('training-maxes-saved');
    }

    private function fillFromStoredMaxes(): void
    {
        $this->maxes = collect($this->exercises)
            ->map(fn (string $equipment) => [
                'equipment' => $equipment,
                'lbs' => ($max = $this->trainingMaxes->maxFor($equipment)) ? OneRepMax::formatLbs($max->one_rep_max_lbs) : '',
            ])
            ->all();
    }
};
?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout :heading="__('Training maxes')" :subheading="__('Your one-rep max (1RM) for each lift, used to show the weight to lift for each session')">
        <form wire:submit="save" class="space-y-6">
            <flux:callout icon="light-bulb" color="sky">
                <flux:callout.text>
                    Enter a max you know, or leave it blank: logging a set estimates it for you (Epley: weight × (1 + reps ÷ 30)), and a heavier set raises it automatically. Target weights are rounded down to the nearest 5 lbs.
                </flux:callout.text>
            </flux:callout>

            <div class="space-y-4">
                @foreach ($maxes as $index => $row)
                    @php
                        $stored = $this->trainingMaxes->maxFor($row['equipment']);
                        $isBenchmark = in_array($row['equipment'], \App\Services\TrainingMaxes::BENCHMARK_LIFTS, true);
                    @endphp
                    @if ($index === count(\App\Services\TrainingMaxes::BENCHMARK_LIFTS))
                        <flux:separator text="Other exercises in your programme" />
                    @endif
                    <flux:field wire:key="max-{{ $index }}">
                        <div class="flex items-center justify-between gap-2">
                            <flux:label>{{ $isBenchmark ? str_replace('(Ben.) ', '', $row['equipment']) : $row['equipment'] }}</flux:label>
                            @if ($stored?->isEstimated())
                                <flux:badge size="sm" color="sky">Estimated</flux:badge>
                            @endif
                        </div>
                        <flux:input.group>
                            <flux:input wire:model="maxes.{{ $index }}.lbs" type="number" min="1" max="2000" step="0.5" inputmode="decimal" placeholder="Log a set to estimate it" :aria-label="$row['equipment'].' one-rep max in lbs'" />
                            <flux:input.group.suffix>lbs</flux:input.group.suffix>
                        </flux:input.group>
                        <flux:error name="maxes.{{ $index }}.lbs" />
                    </flux:field>
                @endforeach
            </div>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                <x-action-message class="me-3" on="training-maxes-saved">{{ __('Saved.') }}</x-action-message>
            </div>
        </form>
    </x-settings.layout>
</section>
