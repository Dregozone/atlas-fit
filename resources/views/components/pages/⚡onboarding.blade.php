<?php

use App\Models\BodyWeight;
use App\Models\BodyWeightGoal;
use App\Services\UserSchedule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Welcome')] class extends Component {

    public const GOALS = [
        'Bulking' => 'Build muscle and size. Your calorie target is 10% above maintenance.',
        'Maintaining' => 'Get stronger and fitter at the weight you are now.',
        'Cutting' => 'Lose fat while keeping your strength. Your calorie target is 10% below maintenance.',
    ];

    /** Lightest and heaviest weights accepted, in lbs (matching the weight page). */
    public const MIN_WEIGHT_LBS = 50;

    public const MAX_WEIGHT_LBS = 600;

    public string $step = 'goal';

    public string $fitnessGoal = '';

    public ?float $bodyWeightLbs = null;

    public ?float $endGoalWeight = null;

    public ?float $milestoneGoalWeight = null;

    public string $milestoneDate = '';

    public function mount(): void
    {
        $user = auth()->user();

        if ($user->hasOnboarded()) {
            $this->redirectRoute('dashboard', navigate: true);

            return;
        }

        $this->fitnessGoal = $user->fitness_goal ?? '';
        $this->bodyWeightLbs = $user->body_weight_lbs;
        $this->milestoneDate = now()->addMonths(3)->format('Y-m-d');
    }

    /**
     * The steps in order. The weight goal step is left out for users maintaining their weight.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function steps(): array
    {
        return array_values(array_filter([
            'goal',
            'weight',
            $this->fitnessGoal === 'Maintaining' ? null : 'weight-goal',
            'training',
        ]));
    }

    #[Computed]
    public function stepNumber(): int
    {
        return array_search($this->step, $this->steps, true) + 1;
    }

    /**
     * The user's week: each weekday with its session, or null on a rest day.
     *
     * @return array<string, \App\Models\WorkoutSession|null>
     */
    #[Computed]
    public function week(): array
    {
        $schedule = new UserSchedule(auth()->user());

        return collect(UserSchedule::WEEKDAYS)
            ->mapWithKeys(fn (string $dayName) => [$dayName => $schedule->sessionFor($dayName)])
            ->all();
    }

    /**
     * Saves the current step and moves to the next one.
     */
    public function next(): void
    {
        match ($this->step) {
            'goal' => $this->saveGoal(),
            'weight' => $this->saveBodyWeight(),
            'weight-goal' => $this->saveWeightGoal(),
            default => null,
        };

        $this->goToNextStep();
    }

    /**
     * Moves on without saving the current step.
     */
    public function skip(): void
    {
        $this->resetValidation();
        $this->goToNextStep();
    }

    public function back(): void
    {
        $this->resetValidation();
        $index = array_search($this->step, $this->steps, true);
        $this->step = $this->steps[max(0, $index - 1)];
    }

    /**
     * Finishes onboarding (or skips the rest of it) and goes to the dashboard.
     */
    public function finish(): void
    {
        auth()->user()->forceFill(['onboarded_at' => now()])->save();

        session()->flash('onboarded', true);

        $this->redirectRoute('dashboard', navigate: true);
    }

    private function goToNextStep(): void
    {
        unset($this->steps);
        $index = array_search($this->step, $this->steps, true);

        if ($index === false || $index >= count($this->steps) - 1) {
            $this->finish();

            return;
        }

        $this->step = $this->steps[$index + 1];
    }

    private function saveGoal(): void
    {
        $this->validate(
            ['fitnessGoal' => ['required', 'in:'.implode(',', array_keys(self::GOALS))]],
            ['fitnessGoal.required' => 'Choose a goal, or skip this step.'],
        );

        auth()->user()->update(['fitness_goal' => $this->fitnessGoal]);
    }

    private function saveBodyWeight(): void
    {
        $this->validate(
            ['bodyWeightLbs' => ['required', 'numeric', 'min:'.self::MIN_WEIGHT_LBS, 'max:'.self::MAX_WEIGHT_LBS]],
            [
                'bodyWeightLbs.required' => 'Enter your weight in lbs, or skip this step.',
                'bodyWeightLbs.min' => 'Weight must be between '.self::MIN_WEIGHT_LBS.' and '.self::MAX_WEIGHT_LBS.' lbs.',
                'bodyWeightLbs.max' => 'Weight must be between '.self::MIN_WEIGHT_LBS.' and '.self::MAX_WEIGHT_LBS.' lbs.',
            ],
        );

        $user = auth()->user();
        $user->update(['body_weight_lbs' => $this->bodyWeightLbs]);

        BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => $this->bodyWeightLbs]);
    }

    private function saveWeightGoal(): void
    {
        $weightRule = ['required', 'numeric', 'min:'.self::MIN_WEIGHT_LBS, 'max:'.self::MAX_WEIGHT_LBS];

        $this->validate([
            'endGoalWeight' => $weightRule,
            'milestoneGoalWeight' => $weightRule,
            'milestoneDate' => ['required', 'date', 'after:today'],
        ], [
            'endGoalWeight.required' => 'Enter your goal weight, or skip this step.',
            'milestoneGoalWeight.required' => 'Enter a milestone weight, or skip this step.',
            'milestoneDate.after' => 'Choose a date in the future.',
        ]);

        $user = auth()->user();

        BodyWeightGoal::updateOrCreate(
            ['user_id' => $user->id],
            [
                'start_weight' => $user->body_weight_lbs ?? $this->milestoneGoalWeight,
                'end_goal_weight' => $this->endGoalWeight,
                'milestone_goal_weight' => $this->milestoneGoalWeight,
                'milestone_date' => $this->milestoneDate,
            ],
        );
    }
};
?>

<div class="mx-auto flex w-full max-w-xl flex-col gap-6">
    @php
        $steps = $this->steps;
        $stepNumber = $this->stepNumber;
        $progress = ($stepNumber / count($steps)) * 100;
    @endphp

    <div>
        <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700 dark:text-emerald-400">Welcome to Atlas Fit</p>
        <flux:heading size="xl" level="1" class="mt-1 !text-2xl font-bold sm:!text-3xl">Let's set you up</flux:heading>
        <div class="mt-4 flex items-center justify-between text-sm text-zinc-600 dark:text-zinc-400">
            <span>Step {{ $stepNumber }} of {{ count($steps) }}</span>
            <flux:button size="sm" variant="ghost" wire:click="finish" data-test="skip-onboarding">Skip setup</flux:button>
        </div>
        <x-ui.progress-bar :percent="$progress" class="mt-2" label="Setup progress" />
    </div>

    <flux:card class="!rounded-2xl">
        <form wire:submit="next" class="space-y-6">
            @if($step === 'goal')
                <div>
                    <flux:heading size="lg" level="2">What's your goal?</flux:heading>
                    <flux:text class="mt-1">This sets your daily calorie and macro targets. You can change it later in your profile.</flux:text>
                </div>
                <flux:radio.group wire:model="fitnessGoal" variant="cards" class="flex-col">
                    @foreach($this::GOALS as $goal => $explanation)
                        <flux:radio :value="$goal" :label="$goal" :description="$explanation" />
                    @endforeach
                </flux:radio.group>
                <flux:error name="fitnessGoal" />
            @elseif($step === 'weight')
                <div>
                    <flux:heading size="lg" level="2">What do you weigh?</flux:heading>
                    <flux:text class="mt-1">Used with your goal to work out your macros. It's also saved as your first weigh-in, so your weight chart starts today.</flux:text>
                </div>
                <flux:field>
                    <flux:label>Body weight (lbs)</flux:label>
                    <flux:input wire:model="bodyWeightLbs" type="number" step="0.1" inputmode="decimal" placeholder="e.g. 185.5" class="[&_input]:!h-14 [&_input]:!text-2xl [&_input]:font-bold [&_input]:tabular-nums" />
                    <flux:error name="bodyWeightLbs" />
                </flux:field>
            @elseif($step === 'weight-goal')
                <div>
                    <flux:heading size="lg" level="2">Set a weight goal <span class="text-sm font-normal text-zinc-500 dark:text-zinc-400">(optional)</span></flux:heading>
                    <flux:text class="mt-1">A goal weight, plus a milestone to hit by a date along the way. The weight page tracks your progress towards both.</flux:text>
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>Goal weight (lbs)</flux:label>
                        <flux:input wire:model="endGoalWeight" type="number" step="0.1" inputmode="decimal" />
                        <flux:error name="endGoalWeight" />
                    </flux:field>
                    <flux:field>
                        <flux:label>Milestone weight (lbs)</flux:label>
                        <flux:input wire:model="milestoneGoalWeight" type="number" step="0.1" inputmode="decimal" />
                        <flux:error name="milestoneGoalWeight" />
                    </flux:field>
                    <flux:field class="sm:col-span-2">
                        <flux:label>Milestone date</flux:label>
                        <flux:input wire:model="milestoneDate" type="date" />
                        <flux:error name="milestoneDate" />
                    </flux:field>
                </div>
            @else
                <div>
                    <flux:heading size="lg" level="2">Your training week</flux:heading>
                    <flux:text class="mt-1">Atlas Fit follows a weekly split with a 3-week rotation of sets and reps. Here's your week:</flux:text>
                </div>
                <ul class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 dark:divide-white/5 dark:border-white/10">
                    @foreach($this->week as $dayName => $session)
                        <li class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                            <span class="font-medium">{{ $dayName }}</span>
                            @if($session)
                                <span class="text-right text-zinc-700 dark:text-zinc-300">{{ $session->primary_muscle_group }} &amp; {{ $session->secondary_muscle_group }}</span>
                            @else
                                <flux:badge size="sm" color="zinc" icon="moon">Rest</flux:badge>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <flux:text class="text-sm">
                    Want different days or to drop some exercises?
                    <flux:link :href="route('schedule')" wire:navigate>Customise it later on Schedule</flux:link>.
                </flux:text>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-5 dark:border-white/10">
                <div>
                    @if($stepNumber > 1)
                        <flux:button type="button" variant="ghost" icon="arrow-left" wire:click="back">Back</flux:button>
                    @endif
                </div>
                <div class="flex gap-2">
                    @if($step !== 'training')
                        <flux:button type="button" variant="ghost" wire:click="skip">Skip</flux:button>
                        <flux:button type="submit" variant="primary" icon-trailing="arrow-right">Next</flux:button>
                    @else
                        <flux:button type="submit" variant="primary" icon-trailing="check">Finish</flux:button>
                    @endif
                </div>
            </div>
        </form>
    </flux:card>
</div>
