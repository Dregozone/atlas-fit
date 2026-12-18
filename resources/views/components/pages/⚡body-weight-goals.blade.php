<?php

use App\Models\BodyWeightGoal;
use App\Services\HealthGuardrails;
use App\Services\WeightUnit;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Title('Body Weight Goals')] class extends Component {

    /** Lightest and heaviest goal weights accepted, in lbs. */
    public const MIN_WEIGHT_LBS = 50;

    public const MAX_WEIGHT_LBS = 1000;

    /** Goal weights are in the user's chosen unit (lbs unless they chose kg) and stored in lbs. */
    public float $startWeight = 0;

    public float $endGoalWeight = 0;

    public float $milestoneGoalWeight = 0;

    #[Validate('required|date|after:today')]
    public string $milestoneDate = '';

    public bool $showSuccess = false;
    public bool $isEdit = false;

    public function mount(): void
    {
        $goal = BodyWeightGoal::where('user_id', auth()->id())->first();

        if ($goal) {
            $this->isEdit = true;
            $this->startWeight = $this->unit->fromLbs($goal->start_weight);
            $this->endGoalWeight = $this->unit->fromLbs($goal->end_goal_weight);
            $this->milestoneGoalWeight = $this->unit->fromLbs($goal->milestone_goal_weight);
            $this->milestoneDate = $goal->milestone_date;
        } else {
            $this->milestoneDate = now()->addMonths(3)->format('Y-m-d');
        }
    }

    #[Computed]
    public function unit(): WeightUnit
    {
        return auth()->user()->weightUnit();
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        $weightRule = ['required', 'numeric', 'min:'.$this->unit->fromLbs(self::MIN_WEIGHT_LBS), 'max:'.$this->unit->fromLbs(self::MAX_WEIGHT_LBS)];

        return [
            'startWeight' => $weightRule,
            'endGoalWeight' => $weightRule,
            'milestoneGoalWeight' => $weightRule,
            'milestoneDate' => ['required', 'date', 'after:today'],
        ];
    }

    /**
     * Warnings about an unsafe calorie target or weight-loss pace.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function healthWarnings(): array
    {
        return app(HealthGuardrails::class)->warningsFor(auth()->user()->fresh());
    }

    public function saveGoals(): void
    {
        $this->validate();

        BodyWeightGoal::updateOrCreate(
            ['user_id' => auth()->id()],
            [
                'start_weight' => $this->unit->toLbs($this->startWeight),
                'end_goal_weight' => $this->unit->toLbs($this->endGoalWeight),
                'milestone_goal_weight' => $this->unit->toLbs($this->milestoneGoalWeight),
                'milestone_date' => $this->milestoneDate,
            ]
        );

        $this->isEdit = true;
        $this->showSuccess = true;
        unset($this->healthWarnings);

        $this->dispatch('celebrate', message: 'Goals locked in — time to make it happen!', big: true);
    }
};
?>

<div class="af-stagger flex flex-col gap-6">

    <x-ui.page-header icon="flag" eyebrow="Progress" title="Body Weight Goals" subtitle="Define your start weight, milestone target, and end goal.">
        <x-slot:actions>
            <flux:button :href="route('weight')" wire:navigate variant="ghost" icon="arrow-left">
                Back to Weight
            </flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @foreach($this->healthWarnings as $kind => $warning)
        <flux:callout icon="exclamation-triangle" color="amber" wire:key="warning-{{ $kind }}" data-test="health-warning">
            <flux:callout.text>{{ $warning }}</flux:callout.text>
        </flux:callout>
    @endforeach

    <div class="grid items-start gap-6 lg:grid-cols-5">
        <flux:card class="!rounded-2xl lg:col-span-3">
            <flux:heading size="lg" level="2" class="mb-5">{{ $isEdit ? 'Update' : 'Set' }} Goals</flux:heading>

            @if($showSuccess)
                <x-ui.success-banner class="mb-5" title="Goals saved successfully!">Your new targets are live on the weight page.</x-ui.success-banner>
            @endif

            <form wire:submit="saveGoals" class="space-y-6">
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>Start Weight ({{ $this->unit->label() }})</flux:label>
                        <flux:description>Your current / starting weight in {{ $this->unit->isKg() ? 'kilograms' : 'pounds' }}.</flux:description>
                        <flux:input wire:model="startWeight" type="number" step="0.1" inputmode="decimal" />
                        <flux:error name="startWeight" />
                    </flux:field>

                    <flux:field>
                        <flux:label>End Goal Weight ({{ $this->unit->label() }})</flux:label>
                        <flux:description>Your long-term target weight.</flux:description>
                        <flux:input wire:model="endGoalWeight" type="number" step="0.1" inputmode="decimal" />
                        <flux:error name="endGoalWeight" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Milestone Target Weight ({{ $this->unit->label() }})</flux:label>
                        <flux:description>An intermediate milestone to hit by the date below.</flux:description>
                        <flux:input wire:model="milestoneGoalWeight" type="number" step="0.1" inputmode="decimal" />
                        <flux:error name="milestoneGoalWeight" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Milestone Date</flux:label>
                        <flux:description>The date you want to hit your milestone weight by.</flux:description>
                        <flux:input wire:model="milestoneDate" type="date" />
                        <flux:error name="milestoneDate" />
                    </flux:field>
                </div>

                <flux:button type="submit" variant="primary" icon="flag" class="w-full">
                    {{ $isEdit ? 'Update Goals' : 'Save Goals' }}
                </flux:button>
            </form>
        </flux:card>

        <flux:card class="!rounded-2xl lg:col-span-2">
            <flux:heading size="lg" level="2" class="mb-4">How it works</flux:heading>
            <ol class="space-y-4">
                @foreach([
                    ['flag', 'Start', 'Where you are today — your baseline.'],
                    ['map-pin', 'Milestone', 'A realistic checkpoint with a deadline keeps you accountable.'],
                    ['trophy', 'End goal', 'The long-term destination. Celebrate every milestone on the way.'],
                ] as [$icon, $title, $copy])
                    <li class="flex gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300" aria-hidden="true">
                            <flux:icon :icon="$icon" variant="solid" class="size-5" />
                        </span>
                        <div>
                            <p class="font-semibold">{{ $title }}</p>
                            <flux:text class="text-sm">{{ $copy }}</flux:text>
                        </div>
                    </li>
                @endforeach
            </ol>
        </flux:card>
    </div>

    <x-ui.medical-disclaimer />
</div>
