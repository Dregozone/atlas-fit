<?php

use App\Models\MealItem;
use App\Models\SavedMeal;
use App\Services\DailyIntake;
use App\Services\FoodSuggestions;
use App\Services\HealthGuardrails;
use App\Services\MacroTargets;
use App\Services\UserClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Title('Nutrition')] class extends Component {
    /** Smallest and largest servings that can be logged at once. */
    public const QUICK_ADD_MIN = 0.25;

    public const QUICK_ADD_MAX = 10;

    /** How far back the diary can be viewed and logged. */
    public const MAX_DAYS_BACK = 7;

    // Add / edit food form
    public bool $showAddItemForm = false;

    /** The user's own food being edited, or null when adding a new one. */
    public ?int $editingItemId = null;

    #[Validate('required|string|max:255')]
    public string $newItemName = '';

    #[Validate('required|numeric|min:0|max:500')]
    public float $newItemCarbs = 0;

    #[Validate('required|numeric|min:0|max:500')]
    public float $newItemProtein = 0;

    #[Validate('required|numeric|min:0|max:500')]
    public float $newItemFat = 0;

    public bool $itemAddedSuccess = false;
    public bool $quickAddSuccess = false;
    public string $quickAddName = '';
    public float $quickAddQuantity = 1;
    public array $quickAddQuantities = [];

    /** The diary day being viewed and logged to (the user's local date), today when empty. */
    #[Url(as: 'day', except: '')]
    public string $day = '';

    public bool $showSaveMealForm = false;

    public string $savedMealName = '';

    #[Computed]
    public function macroGoals(): array
    {
        $user = auth()->user();
        $targets = app(MacroTargets::class)->for($user);

        if (! $targets) {
            return ['carbs' => null, 'protein' => null, 'fat' => null, 'calories' => null, 'goal' => null, 'weight_lbs' => null, 'weight_source' => null, 'method' => null, 'tdee' => null, 'goal_adjustment_percent' => null, 'is_rest_day' => false];
        }

        return [...$targets, 'goal' => $user->fitness_goal];
    }

    /**
     * Warnings about an unsafe calorie target or weight-loss pace.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function healthWarnings(): array
    {
        return app(HealthGuardrails::class)->warningsFor(auth()->user());
    }

    private function today(): CarbonImmutable
    {
        return (new UserClock(auth()->user()))->today();
    }

    /**
     * The diary day being viewed: the chosen day when it is within the last week, otherwise today.
     */
    #[Computed]
    public function selectedDay(): CarbonImmutable
    {
        $today = $this->today();

        if ($this->day === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->day)) {
            return $today;
        }

        $chosen = CarbonImmutable::parse($this->day, $today->getTimezone())->startOfDay();

        if ($chosen->greaterThan($today) || $chosen->lessThan($today->subDays(self::MAX_DAYS_BACK))) {
            return $today;
        }

        return $chosen;
    }

    #[Computed]
    public function isViewingToday(): bool
    {
        return $this->selectedDay->isSameDay($this->today());
    }

    /**
     * Move the diary by the given number of days, staying within the last week.
     */
    public function moveDay(int $days): void
    {
        $today = $this->today();
        $earliest = $today->subDays(self::MAX_DAYS_BACK);
        $target = $this->selectedDay->addDays($days);

        if ($target->greaterThan($today)) {
            $target = $today;
        } elseif ($target->lessThan($earliest)) {
            $target = $earliest;
        }

        $this->day = $target->isSameDay($today) ? '' : $target->toDateString();
        $this->quickAddSuccess = false;
        unset($this->selectedDay, $this->isViewingToday);
        $this->forgetDiary();
    }

    /**
     * Shared foods and the user's own, alphabetically.
     */
    #[Computed]
    public function foodItems()
    {
        $items = MealItem::active()->visibleTo(auth()->user())->orderBy('name')->get();

        foreach ($items as $item) {
            if (! array_key_exists($item->id, $this->quickAddQuantities)) {
                $this->quickAddQuantities[$item->id] = 1;
            }
        }

        return $items;
    }

    /**
     * @return array<int, int>
     */
    #[Computed]
    public function favouriteIds(): array
    {
        return auth()->user()->favouriteMealItems()->pluck('meal_items.id')->map(fn ($id) => (int) $id)->all();
    }

    #[Computed]
    public function favouriteFoods(): Collection
    {
        return $this->foodItems->whereIn('id', $this->favouriteIds)->values();
    }

    #[Computed]
    public function recentFoods(): Collection
    {
        return app(DailyIntake::class)->recentFoodsFor(auth()->user());
    }

    #[Computed]
    public function remainingMacros(): array
    {
        $goals = $this->macroGoals;
        $totals = $this->todayTotals;

        return [
            'protein'  => $goals['protein']  !== null ? (float) $goals['protein']  - (float) $totals->protein  : null,
            'carbs'    => $goals['carbs']    !== null ? (float) $goals['carbs']    - (float) $totals->carbs    : null,
            'fat'      => $goals['fat']      !== null ? (float) $goals['fat']      - (float) $totals->fat      : null,
            'calories' => $goals['calories'] !== null ? (float) $goals['calories'] - (float) $totals->calories : null,
        ];
    }

    /**
     * The catalogue, best fit for what is left of the day's targets first, with a traffic light per macro.
     */
    #[Computed]
    public function catalogData()
    {
        $trafficClass = static fn (string $state): string => match ($state) {
            FoodSuggestions::GREEN => 'text-green-700 dark:text-green-400 font-semibold',
            FoodSuggestions::AMBER => 'text-amber-700 dark:text-amber-400 font-semibold',
            FoodSuggestions::RED   => 'text-red-600 dark:text-red-400 font-semibold',
            default => '',
        };

        return app(FoodSuggestions::class)
            ->rank($this->foodItems, $this->todayTotals, $this->macroGoals)
            ->map(fn (object $ranked) => (object) [
                'id'            => $ranked->food->id,
                'name'          => $ranked->food->name,
                'protein'       => $ranked->food->protein,
                'carbs'         => $ranked->food->carbs,
                'fat'           => $ranked->food->fat,
                'calories'      => $ranked->food->calories,
                'proteinClass'  => $trafficClass($ranked->states['protein']),
                'carbsClass'    => $trafficClass($ranked->states['carbs']),
                'fatClass'      => $trafficClass($ranked->states['fat']),
                'caloriesClass' => $trafficClass($ranked->states['calories']),
                'score'         => $ranked->score,
                'isMine'        => $ranked->food->isOwnedBy(auth()->user()),
                'isFavourite'   => in_array($ranked->food->id, $this->favouriteIds, true),
            ]);
    }

    /**
     * "Best fits right now": the three best-scoring foods, only for today and only with macro targets.
     */
    #[Computed]
    public function suggestions(): Collection
    {
        if (! $this->isViewingToday || ! $this->macroGoals['calories']) {
            return collect();
        }

        return $this->catalogData->filter(fn ($item) => $item->score > 0)->take(3)->values();
    }

    /**
     * The selected day's diary (today unless the user switched day).
     */
    #[Computed]
    public function todayConsumed()
    {
        return app(DailyIntake::class)->itemsFor(auth()->user(), $this->selectedDay);
    }

    /**
     * The selected day's totals (today unless the user switched day).
     */
    #[Computed]
    public function todayTotals(): object
    {
        return app(DailyIntake::class)->totalsFor(auth()->user(), $this->selectedDay);
    }

    #[Computed]
    public function savedMeals(): Collection
    {
        return auth()->user()->savedMeals()->with('mealItems')->orderBy('name')->get();
    }

    /**
     * Other users' personal foods, for admins to share with everyone.
     */
    #[Computed]
    public function personalFoodsToReview(): Collection
    {
        if (! Gate::allows('manage-foods')) {
            return collect();
        }

        return MealItem::active()
            ->whereNotNull('user_id')
            ->where('user_id', '!=', auth()->id())
            ->with('owner:id,name')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function calculatedCalories(): float
    {
        return round((($this->newItemProtein ?? 0) * 4) + (($this->newItemCarbs ?? 0) * 4) + (($this->newItemFat ?? 0) * 9), 1);
    }

    public function openAddItemForm(): void
    {
        $this->reset(['editingItemId', 'newItemName', 'newItemCarbs', 'newItemProtein', 'newItemFat', 'itemAddedSuccess']);
        $this->resetValidation();
        $this->showAddItemForm = true;
    }

    /**
     * Adds a food for the user (only they see it), or saves changes to one of their own foods.
     */
    public function addMealItem(): void
    {
        $this->validateOnly('newItemName');
        $this->validateOnly('newItemCarbs');
        $this->validateOnly('newItemProtein');
        $this->validateOnly('newItemFat');

        $values = [
            'name' => $this->newItemName,
            'carbs' => round($this->newItemCarbs, 1),
            'protein' => round($this->newItemProtein, 1),
            'fat' => round($this->newItemFat, 1),
            'calories' => $this->calculatedCalories,
        ];

        if ($this->editingItemId) {
            $item = MealItem::findOrFail($this->editingItemId);
            $this->authorize('update', $item);
            $item->update($values);

            $this->reset(['editingItemId', 'newItemName', 'newItemCarbs', 'newItemProtein', 'newItemFat']);
            $this->showAddItemForm = false;
            $this->forgetCatalogue();
            $this->dispatch('celebrate', message: 'Food updated.');

            return;
        }

        MealItem::create([...$values, 'user_id' => auth()->id(), 'is_active' => true]);

        $this->reset(['newItemName', 'newItemCarbs', 'newItemProtein', 'newItemFat']);
        $this->itemAddedSuccess = true;
        $this->forgetCatalogue();

        $this->dispatch('celebrate', message: 'New food added to your catalogue!');
    }

    public function editMealItem(int $itemId): void
    {
        $item = MealItem::findOrFail($itemId);
        $this->authorize('update', $item);

        $this->resetValidation();
        $this->editingItemId = $item->id;
        $this->newItemName = $item->name;
        $this->newItemCarbs = (float) $item->carbs;
        $this->newItemProtein = (float) $item->protein;
        $this->newItemFat = (float) $item->fat;
        $this->itemAddedSuccess = false;
        $this->showAddItemForm = true;
    }

    /**
     * Removes one of the user's own foods: hidden if it has been eaten (to keep the diary history),
     * otherwise deleted.
     */
    public function deleteMealItem(int $itemId): void
    {
        $item = MealItem::findOrFail($itemId);
        $this->authorize('delete', $item);

        if ($item->consumeds()->exists()) {
            $item->update(['is_active' => false]);
        } else {
            $item->delete();
        }

        $this->forgetCatalogue();
    }

    /**
     * Admins only: share a user's personal food with everyone.
     */
    public function promoteMealItem(int $itemId): void
    {
        $item = MealItem::findOrFail($itemId);
        $this->authorize('promote', $item);

        $item->update(['user_id' => null]);

        $this->forgetCatalogue();
        unset($this->personalFoodsToReview);
        $this->dispatch('celebrate', message: "{$item->name} is now shared with everyone.");
    }

    public function toggleFavourite(int $itemId): void
    {
        $item = MealItem::findOrFail($itemId);
        $this->authorize('view', $item);

        auth()->user()->favouriteMealItems()->toggle($item->id);

        unset($this->favouriteIds, $this->favouriteFoods, $this->catalogData, $this->suggestions);
    }

    public function quickAdd(int $itemId): void
    {
        $item = MealItem::active()->findOrFail($itemId);
        $this->authorize('view', $item);

        $requested = $this->quickAddQuantities[$itemId] ?? 1;
        $quantity = round(max(self::QUICK_ADD_MIN, min(self::QUICK_ADD_MAX, is_numeric($requested) ? (float) $requested : 1)), 2);

        app(DailyIntake::class)->log(auth()->user(), $item, $quantity, $this->selectedDay);

        $this->quickAddSuccess = true;
        $this->quickAddName = $item->name;
        $this->quickAddQuantity = $quantity;
        $this->quickAddQuantities[$itemId] = 1;
        $this->forgetDiary();
        unset($this->recentFoods);

        $this->dispatch('celebrate', message: "{$item->name} logged — nicely fuelled!");
    }

    /**
     * Remove all of the selected day's diary entries for the given food item.
     */
    public function removeConsumed(int $mealItemId): void
    {
        app(DailyIntake::class)->removeItem(auth()->user(), $this->selectedDay, $mealItemId);

        $this->quickAddSuccess = false;
        $this->forgetDiary();
    }

    public function openSaveMealForm(): void
    {
        $this->reset('savedMealName');
        $this->resetValidation();
        $this->showSaveMealForm = true;
    }

    /**
     * Saves the selected day's diary as a named meal.
     */
    public function saveMeal(): void
    {
        $this->validate(['savedMealName' => 'required|string|max:100'], attributes: ['savedMealName' => 'meal name']);

        $entries = $this->todayConsumed;

        if ($entries->isEmpty()) {
            $this->addError('savedMealName', 'Log some food first: a saved meal is made from the diary.');

            return;
        }

        $meal = SavedMeal::create(['user_id' => auth()->id(), 'name' => $this->savedMealName]);
        $meal->mealItems()->attach(
            $entries->mapWithKeys(fn ($entry) => [$entry->meal_item_id => ['quantity' => round((float) $entry->quantity, 2)]])->all()
        );

        $this->showSaveMealForm = false;
        $this->reset('savedMealName');
        unset($this->savedMeals);

        $this->dispatch('celebrate', message: "Saved \"{$meal->name}\" — log it again in one tap.");
    }

    /**
     * Logs every food in one of the user's saved meals to the selected day.
     */
    public function logSavedMeal(int $savedMealId): void
    {
        $user = auth()->user();
        $meal = $user->savedMeals()->with('mealItems')->findOrFail($savedMealId);

        foreach ($meal->mealItems as $item) {
            if ($item->is_active && $user->can('view', $item)) {
                app(DailyIntake::class)->log($user, $item, (float) $item->pivot->quantity, $this->selectedDay);
            }
        }

        $this->quickAddSuccess = false;
        $this->forgetDiary();
        unset($this->recentFoods);

        $this->dispatch('celebrate', message: "{$meal->name} logged — nicely fuelled!");
    }

    public function deleteSavedMeal(int $savedMealId): void
    {
        auth()->user()->savedMeals()->findOrFail($savedMealId)->delete();

        unset($this->savedMeals);
    }

    private function forgetDiary(): void
    {
        unset($this->todayConsumed, $this->todayTotals, $this->remainingMacros, $this->catalogData, $this->suggestions);
    }

    private function forgetCatalogue(): void
    {
        unset($this->foodItems, $this->favouriteFoods, $this->recentFoods, $this->catalogData, $this->suggestions);
    }
};
?>

<div class="af-stagger flex flex-col gap-6">
    @php
        $goals = $this->macroGoals;
        $totals = $this->todayTotals;
        $isToday = $this->isViewingToday;
        $selectedDay = $this->selectedDay;
        $localToday = (new \App\Services\UserClock(auth()->user()))->today();
        $dayLabel = $isToday ? 'Today' : ($selectedDay->isSameDay($localToday->subDay()) ? 'Yesterday' : $selectedDay->format('D j M'));
        $canGoBack = $selectedDay->greaterThan($localToday->subDays(self::MAX_DAYS_BACK));
        $formatServings = fn ($quantity) => rtrim(rtrim(number_format((float) $quantity, 2), '0'), '.');
        $macroMeta = [
            'calories' => ['label' => 'Calories', 'unit' => 'kcal', 'ring' => 'text-emerald-500'],
            'protein' => ['label' => 'Protein', 'unit' => 'g', 'ring' => 'text-sky-500'],
            'carbs' => ['label' => 'Carbs', 'unit' => 'g', 'ring' => 'text-amber-500'],
            'fat' => ['label' => 'Fat', 'unit' => 'g', 'ring' => 'text-rose-500'],
        ];
    @endphp

    <x-ui.page-header icon="fire" eyebrow="Fuel" title="Nutrition" subtitle="Track your daily food intake and hit your macro targets.">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="openAddItemForm">New food</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Day switcher --}}
    <nav class="flex items-center justify-between gap-2 rounded-2xl border border-zinc-200 bg-white/70 p-1.5 dark:border-white/10 dark:bg-white/5" aria-label="Diary day">
        <flux:button wire:click="moveDay(-1)" variant="ghost" icon="chevron-left" class="min-h-11" :disabled="! $canGoBack" aria-label="Previous day">
            <span class="hidden sm:inline">Previous day</span>
        </flux:button>
        <p class="text-center text-sm font-semibold" data-test="diary-day" aria-live="polite">
            {{ $dayLabel }}
            @unless($isToday)
                <span class="block text-xs font-normal text-zinc-600 dark:text-zinc-400">{{ $selectedDay->format('l j F') }}</span>
            @endunless
        </p>
        <flux:button wire:click="moveDay(1)" variant="ghost" icon-trailing="chevron-right" class="min-h-11" :disabled="$isToday" aria-label="Next day">
            <span class="hidden sm:inline">Next day</span>
        </flux:button>
    </nav>

    @unless($isToday)
        <flux:callout icon="calendar-days" color="sky">
            <flux:callout.text>You're viewing {{ $selectedDay->format('l j F') }}. Food you add now is logged on that day.</flux:callout.text>
        </flux:callout>
    @endunless

    {{-- Macro Goals Summary --}}
    @if($goals['calories'])
        <flux:card class="!rounded-2xl">
            <div class="mb-5 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:heading size="lg" level="2">Daily Targets — {{ $goals['goal'] }}</flux:heading>
                    @if($goals['is_rest_day'])
                        <flux:badge size="sm" color="sky" icon="moon">Rest-day targets</flux:badge>
                    @endif
                </div>
                <flux:text class="text-sm">
                    Based on {{ rtrim(rtrim(number_format($goals['weight_lbs'], 1), '0'), '.') }} lbs
                    ({{ match ($goals['weight_source']) {
                        \App\Services\MacroTargets::SOURCE_AVERAGE => '7-day average of your weigh-ins',
                        \App\Services\MacroTargets::SOURCE_LATEST => 'your latest weigh-in',
                        default => 'your profile weight',
                    } }})
                    · <flux:link :href="route('weight')" wire:navigate>Weight</flux:link>
                </flux:text>
            </div>
            <flux:text class="-mt-3 mb-5 text-sm" data-test="targets-explanation">
                @if($goals['method'] === \App\Services\MacroTargets::METHOD_TDEE)
                    Based on your profile: TDEE {{ number_format($goals['tdee']) }} kcal{{ $goals['goal_adjustment_percent'] ? ' '.($goals['goal_adjustment_percent'] > 0 ? '+' : '−').' '.abs($goals['goal_adjustment_percent']).'%' : '' }}{{ $goals['is_rest_day'] ? ', with 15% fewer carbs on rest days' : '' }}.
                @else
                    Based on body weight alone{{ $goals['is_rest_day'] ? ', with 15% fewer carbs on rest days' : '' }}.
                    <flux:link :href="route('profile.edit').'#detailed-profile'" wire:navigate>Complete your profile</flux:link> (sex, height, age and activity) for targets based on your energy needs.
                @endif
            </flux:text>
            <div class="grid grid-cols-2 gap-6 sm:grid-cols-4">
                @foreach($macroMeta as $key => $meta)
                    @php
                        $remaining = $goals[$key] - $totals->$key;
                        $percent = $goals[$key] > 0 ? ($totals->$key / $goals[$key]) * 100 : 0;
                    @endphp
                    <div class="flex flex-col items-center text-center">
                        <x-ui.ring :percent="$percent" :size="104" :stroke="9" :color="$percent > 100 ? 'text-rose-500' : $meta['ring']" :label="$meta['label'].' eaten '.($isToday ? 'today' : 'on '.$selectedDay->format('l'))">
                            <span class="text-lg font-bold tabular-nums">{{ round($totals->$key) }}</span>
                            <span class="text-[11px] text-zinc-600 dark:text-zinc-400">/ {{ $goals[$key] }}{{ $meta['unit'] }}</span>
                        </x-ui.ring>
                        <p class="mt-2 text-sm font-semibold">{{ $meta['label'] }}</p>
                        <p class="text-xs {{ $remaining >= 0 ? 'text-zinc-600 dark:text-zinc-400' : 'font-semibold text-rose-600 dark:text-rose-400' }}">
                            {{ $remaining > 0 ? round($remaining) . ' remaining' : abs(round($remaining)) . ' over' }}
                        </p>
                    </div>
                @endforeach
            </div>
        </flux:card>
    @else
        <flux:callout icon="information-circle" color="sky">
            <flux:callout.text>
                Set your body weight and fitness goal in <flux:link href="{{ route('profile.edit') }}" wire:navigate>Profile settings</flux:link> to see personalised macro targets.
            </flux:callout.text>
        </flux:callout>
    @endif

    @foreach($this->healthWarnings as $kind => $warning)
        <flux:callout icon="exclamation-triangle" color="amber" wire:key="warning-{{ $kind }}" data-test="health-warning">
            <flux:callout.text>{{ $warning }}</flux:callout.text>
        </flux:callout>
    @endforeach

    {{-- Best fits right now --}}
    @if($this->suggestions->isNotEmpty())
        <flux:card class="!rounded-2xl" data-test="best-fits">
            <div class="mb-1 flex items-center gap-2">
                <flux:icon.sparkles class="size-5 text-emerald-500" aria-hidden="true" />
                <flux:heading size="lg" level="2">Best fits right now</flux:heading>
            </div>
            <flux:text class="mb-4 text-sm">The foods that fit what's left of today's targets best.</flux:text>
            <ul class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach($this->suggestions as $item)
                    <li wire:key="suggestion-{{ $item->id }}" class="flex items-center gap-3 rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium" title="{{ $item->name }}">{{ $item->name }}</p>
                            <p class="text-xs tabular-nums text-zinc-600 dark:text-zinc-400">P {{ $item->protein }}g · {{ $item->calories }} kcal</p>
                        </div>
                        <flux:button wire:click="quickAdd({{ $item->id }})" variant="primary" icon="plus" class="min-h-11 shrink-0" aria-label="Log 1 serving of {{ $item->name }}">Log</flux:button>
                    </li>
                @endforeach
            </ul>
        </flux:card>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-5">

        {{-- Food Catalogue --}}
        <flux:card class="min-w-0 !rounded-2xl lg:col-span-3" x-data="{
            search: '',
            names: {!! \Illuminate\Support\Js::from($this->catalogData->pluck('name')->map(fn($n) => strtolower($n))->values()) !!},
            limit: 10,
            isVisible(index) {
                const q = this.search.toLowerCase();
                if (q) {
                    return this.names[index].includes(q);
                }
                return index < this.limit;
            },
            get hasResults() {
                const q = this.search.toLowerCase();
                return !q || this.names.some(n => n.includes(q));
            },
            get hiddenCount() {
                return Math.max(0, this.names.length - this.limit);
            },
            step(id, amount) {
                const current = Number($wire.quickAddQuantities[id] ?? 1);
                const next = Math.round((current + amount) * 4) / 4;
                $wire.quickAddQuantities[id] = Math.min({{ self::QUICK_ADD_MAX }}, Math.max({{ self::QUICK_ADD_MIN }}, next));
            },
        }">
            <div class="mb-4 flex items-center justify-between gap-3">
                <flux:heading size="lg" level="2">Food Catalogue</flux:heading>
                <flux:text class="text-sm tabular-nums">{{ $this->catalogData->count() }} items</flux:text>
            </div>

            @if($quickAddSuccess)
                <x-ui.success-banner class="mb-4" wire:key="quick-add-{{ $this->todayConsumed->sum('quantity') }}">
                    {{ $formatServings($quickAddQuantity) }} {{ \Illuminate\Support\Str::plural('serving', $quickAddQuantity == 1 ? 1 : 2) }} of <strong>{{ $quickAddName }}</strong> added to {{ $isToday ? "today's" : $dayLabel."'s" }} diary!
                </x-ui.success-banner>
            @endif

            {{-- Favourites and recents: one tap logs a serving --}}
            @foreach(['Favourites' => [$this->favouriteFoods, 'star'], 'Recent' => [$this->recentFoods, 'clock']] as $shortcutLabel => [$shortcutFoods, $shortcutIcon])
                @if($shortcutFoods->isNotEmpty())
                    <div class="mb-4" data-test="shortcut-{{ strtolower($shortcutLabel) }}">
                        <p class="mb-2 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                            <flux:icon :icon="$shortcutIcon" variant="micro" class="size-3.5" aria-hidden="true" /> {{ $shortcutLabel }}
                        </p>
                        <div class="flex flex-wrap gap-2">
                            @foreach($shortcutFoods as $food)
                                <button type="button" wire:click="quickAdd({{ $food->id }})" wire:key="{{ strtolower($shortcutLabel) }}-{{ $food->id }}"
                                    class="flex min-h-11 max-w-full items-center gap-1.5 rounded-full border border-zinc-200 px-3 py-2 text-sm font-medium text-zinc-700 transition hover:border-emerald-400 hover:bg-emerald-50 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-emerald-500 active:scale-95 dark:border-white/10 dark:text-zinc-300 dark:hover:bg-emerald-500/10 dark:hover:text-emerald-300"
                                    aria-label="Log 1 serving of {{ $food->name }}"
                                >
                                    <flux:icon.plus variant="micro" class="size-4 shrink-0" aria-hidden="true" />
                                    <span class="truncate">{{ $food->name }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach

            <flux:input x-model="search" icon="magnifying-glass" clearable placeholder="Start typing a food or drink..." aria-label="Search food catalogue" class="mb-3" />
            <flux:text class="mb-3 text-xs md:hidden">Tap an item name to view its full text.</flux:text>

            @if($goals['calories'])
                <details class="group mb-4 rounded-xl bg-zinc-50 px-4 py-3 text-xs dark:bg-white/5">
                    <summary class="flex cursor-pointer list-none items-center gap-2 font-medium text-zinc-700 dark:text-zinc-300">
                        <span class="flex gap-1" aria-hidden="true">
                            <span class="size-2.5 rounded-full bg-emerald-500"></span>
                            <span class="size-2.5 rounded-full bg-amber-500"></span>
                            <span class="size-2.5 rounded-full bg-rose-500"></span>
                        </span>
                        What do the colours mean?
                        <flux:icon.chevron-down variant="micro" class="ms-auto size-4 transition group-open:rotate-180" aria-hidden="true" />
                    </summary>
                    <p class="mt-2 text-zinc-600 dark:text-zinc-400">
                        Colours show how close to your daily target eating this item would take you:
                        <span class="font-semibold text-green-700 dark:text-green-400">Green</span> = projected total stays under 80% of daily goal,
                        <span class="font-semibold text-amber-700 dark:text-amber-400">Amber</span> = would push past 80%,
                        <span class="font-semibold text-red-600 dark:text-red-400">Red</span> = would exceed the daily goal.
                        Items are ordered with the best overall fit at the top.
                    </p>
                </details>
            @endif

            <ul class="divide-y divide-zinc-100 dark:divide-white/5">
                @foreach($this->catalogData as $item)
                    <li wire:key="catalog-{{ $item->id }}" x-show="isVisible({{ $loop->index }})" class="flex flex-col gap-3 py-3 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1">
                            <div class="flex min-w-0 items-center gap-2">
                                <button type="button" wire:click="toggleFavourite({{ $item->id }})"
                                    class="-m-2 flex size-11 shrink-0 items-center justify-center rounded-full transition hover:text-amber-500 focus-visible:outline-2 focus-visible:outline-emerald-500 {{ $item->isFavourite ? 'text-amber-500' : 'text-zinc-400' }}"
                                    aria-pressed="{{ $item->isFavourite ? 'true' : 'false' }}"
                                    aria-label="{{ $item->isFavourite ? 'Remove '.$item->name.' from favourites' : 'Add '.$item->name.' to favourites' }}"
                                >
                                    <flux:icon.star :variant="$item->isFavourite ? 'solid' : 'outline'" class="size-5" />
                                </button>
                                <flux:tooltip :content="$item->name" position="top" class="min-w-0">
                                    <button type="button" class="block min-w-0 max-w-full truncate text-start font-medium focus-visible:outline-2 focus-visible:outline-emerald-500">
                                        {{ $item->name }}
                                    </button>
                                </flux:tooltip>
                                @if($item->isMine)
                                    <flux:badge size="sm" color="violet" class="shrink-0" data-test="mine-badge">Mine</flux:badge>
                                @endif
                                @if($goals['calories'] && $item->score === \App\Services\FoodSuggestions::BEST_SCORE)
                                    <flux:badge size="sm" color="emerald" icon="sparkles" class="shrink-0">Great fit</flux:badge>
                                @endif
                            </div>
                            <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 ps-7 text-xs tabular-nums text-zinc-600 dark:text-zinc-400">
                                <span class="{{ $item->proteinClass }}">P {{ $item->protein }}g</span>
                                <span class="{{ $item->carbsClass }}">C {{ $item->carbs }}g</span>
                                <span class="{{ $item->fatClass }}">F {{ $item->fat }}g</span>
                                <span class="{{ $item->caloriesClass }}">{{ $item->calories }} kcal</span>
                                @if($item->isMine)
                                    <span class="flex gap-3">
                                        <button type="button" wire:click="editMealItem({{ $item->id }})" class="font-medium text-zinc-700 underline underline-offset-2 hover:text-emerald-700 dark:text-zinc-300">Edit</button>
                                        <button type="button" wire:click="deleteMealItem({{ $item->id }})" wire:confirm="Delete {{ $item->name }}? Past diary days keep it." class="font-medium text-rose-600 underline underline-offset-2 dark:text-rose-400">Delete</button>
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <flux:button type="button" variant="subtle" icon="minus" class="!size-11 shrink-0" x-on:click="step({{ $item->id }}, -0.5)" aria-label="Fewer servings of {{ $item->name }}" />
                            <flux:input
                                wire:model="quickAddQuantities.{{ $item->id }}"
                                type="number"
                                inputmode="decimal"
                                min="{{ self::QUICK_ADD_MIN }}"
                                max="{{ self::QUICK_ADD_MAX }}"
                                step="0.25"
                                aria-label="Servings of {{ $item->name }}"
                                class="!w-16 shrink-0 [&_input]:h-11 [&_input]:text-center"
                            />
                            <flux:button type="button" variant="subtle" icon="plus" class="!size-11 shrink-0" x-on:click="step({{ $item->id }}, 0.5)" aria-label="More servings of {{ $item->name }}" />
                            <flux:button wire:click="quickAdd({{ $item->id }})" variant="primary" icon="plus-circle" class="ms-auto min-h-11 sm:ms-2" aria-label="Add {{ $item->name }} to the diary">
                                Add
                            </flux:button>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div x-show="!hasResults" x-cloak>
                <x-ui.empty-state icon="magnifying-glass" title="No food items match your search." description="Can't find it? Add it to the catalogue with the New food button.">
                    <flux:button size="sm" icon="plus" wire:click="openAddItemForm">New food</flux:button>
                </x-ui.empty-state>
            </div>

            <div x-show="!search && hiddenCount > 0" class="mt-3 text-center">
                <flux:button variant="ghost" size="sm" icon="chevron-down" x-on:click="limit = names.length">
                    Show <span x-text="hiddenCount"></span> more items
                </flux:button>
            </div>
        </flux:card>

        <div class="flex min-w-0 flex-col gap-6 lg:sticky lg:top-6 lg:col-span-2">
            {{-- Food Diary --}}
            <flux:card class="!rounded-2xl">
                <div class="mb-4 flex items-center gap-2">
                    <flux:icon.book-open class="size-5 text-emerald-500" aria-hidden="true" />
                    <flux:heading size="lg" level="2">{{ $isToday ? "Today's" : $dayLabel."'s" }} Food Diary</flux:heading>
                </div>

                @if($this->todayConsumed->isEmpty())
                    <x-ui.empty-state icon="sparkles" :title="$isToday ? 'Nothing logged today yet.' : 'Nothing logged on this day yet.'" description="Add your first meal from the catalogue to start filling your rings." />
                @else
                    <ul class="space-y-2">
                        @foreach($this->todayConsumed as $item)
                            <li class="rounded-xl bg-zinc-50 p-3 dark:bg-white/5" wire:key="consumed-{{ $item->meal_item_id }}">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="min-w-0 truncate text-sm font-medium" title="{{ $item->name }}">{{ $item->name }}</p>
                                    <div class="flex shrink-0 items-center gap-1">
                                        <flux:badge size="sm" color="zinc">× {{ $formatServings($item->quantity) }}</flux:badge>
                                        <flux:button
                                            wire:click="removeConsumed({{ $item->meal_item_id }})"
                                            wire:confirm="Remove {{ $item->name }} from this diary?"
                                            variant="ghost"
                                            icon="trash"
                                            class="!size-11"
                                            aria-label="Remove {{ $item->name }} from the diary"
                                        />
                                    </div>
                                </div>
                                <p class="mt-1 flex flex-wrap gap-x-3 text-xs tabular-nums text-zinc-600 dark:text-zinc-400">
                                    <span>P {{ round($item->protein) }}g</span>
                                    <span>C {{ round($item->carbs) }}g</span>
                                    <span>F {{ round($item->fat) }}g</span>
                                    <span class="font-semibold text-zinc-900 dark:text-white">{{ round($item->calories) }} kcal</span>
                                </p>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-4 rounded-xl bg-linear-to-br from-emerald-700 to-cyan-800 p-4 text-white">
                        <p class="text-xs font-semibold uppercase tracking-widest text-white/80">Daily total</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums">{{ round($totals->calories) }} kcal</p>
                        <p class="mt-1 flex flex-wrap gap-x-3 text-sm tabular-nums text-white/90">
                            <span>P {{ round($totals->protein) }}g</span>
                            <span>C {{ round($totals->carbs) }}g</span>
                            <span>F {{ round($totals->fat) }}g</span>
                        </p>
                    </div>
                    <flux:button wire:click="openSaveMealForm" variant="filled" icon="bookmark" class="mt-3 min-h-11 w-full">Save as a meal</flux:button>
                @endif
            </flux:card>

            {{-- Saved meals --}}
            <flux:card class="!rounded-2xl" data-test="saved-meals">
                <div class="mb-3 flex items-center gap-2">
                    <flux:icon.bookmark class="size-5 text-emerald-500" aria-hidden="true" />
                    <flux:heading size="lg" level="2">Saved meals</flux:heading>
                </div>
                @if($this->savedMeals->isEmpty())
                    <flux:text class="text-sm">Save a day's diary as a meal (say, "Usual breakfast") to log it again in one tap.</flux:text>
                @else
                    <ul class="space-y-2">
                        @foreach($this->savedMeals as $meal)
                            <li wire:key="saved-meal-{{ $meal->id }}" class="flex items-center gap-2 rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium">{{ $meal->name }}</p>
                                    <p class="truncate text-xs text-zinc-600 dark:text-zinc-400">
                                        {{ $meal->mealItems->map(fn ($food) => $formatServings($food->pivot->quantity).' × '.$food->name)->join(', ') }}
                                    </p>
                                </div>
                                <flux:button wire:click="deleteSavedMeal({{ $meal->id }})" wire:confirm="Delete the saved meal {{ $meal->name }}?" variant="ghost" icon="trash" class="!size-11 shrink-0" aria-label="Delete saved meal {{ $meal->name }}" />
                                <flux:button wire:click="logSavedMeal({{ $meal->id }})" variant="primary" icon="plus" class="min-h-11 shrink-0" aria-label="Log {{ $meal->name }}">Log</flux:button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </flux:card>

            {{-- Admin: share users' personal foods --}}
            @if($this->personalFoodsToReview->isNotEmpty())
                <flux:card class="!rounded-2xl" data-test="personal-foods-review">
                    <flux:heading size="lg" level="2" class="mb-1">Users' personal foods</flux:heading>
                    <flux:text class="mb-3 text-sm">Admins only. Share a food to add it to everyone's catalogue.</flux:text>
                    <ul class="divide-y divide-zinc-100 dark:divide-white/5">
                        @foreach($this->personalFoodsToReview as $food)
                            <li wire:key="review-{{ $food->id }}" class="flex items-center gap-3 py-2">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium">{{ $food->name }}</p>
                                    <p class="text-xs text-zinc-600 dark:text-zinc-400">{{ $food->owner?->name }} · {{ $food->calories }} kcal</p>
                                </div>
                                <flux:button wire:click="promoteMealItem({{ $food->id }})" icon="globe-alt" class="min-h-11 shrink-0">Share</flux:button>
                            </li>
                        @endforeach
                    </ul>
                </flux:card>
            @endif
        </div>
    </div>

    {{-- Add / edit a food --}}
    <flux:modal wire:model="showAddItemForm" class="w-full max-w-lg">
        <flux:heading size="lg" class="mb-1">{{ $editingItemId ? 'Edit food' : 'Add to Catalogue' }}</flux:heading>
        <flux:subheading class="mb-5">{{ $editingItemId ? 'Changes apply to past diary days too.' : 'Create a food once and quick-add it any day. Only you will see it.' }}</flux:subheading>

        @if($itemAddedSuccess)
            <x-ui.success-banner class="mb-4" wire:key="item-added-{{ $this->foodItems->count() }}">Food item added!</x-ui.success-banner>
        @endif

        <form wire:submit="addMealItem" class="space-y-4">
            <flux:field>
                <flux:label>Name</flux:label>
                <flux:input wire:model="newItemName" placeholder="e.g. Chicken breast (100g)" />
                <flux:error name="newItemName" />
            </flux:field>

            <div class="grid grid-cols-3 gap-3">
                <flux:field>
                    <flux:label>Carbs (g)</flux:label>
                    <flux:input wire:model.live.debounce.300ms="newItemCarbs" type="number" inputmode="decimal" min="0" step="0.1" />
                    <flux:error name="newItemCarbs" />
                </flux:field>
                <flux:field>
                    <flux:label>Protein (g)</flux:label>
                    <flux:input wire:model.live.debounce.300ms="newItemProtein" type="number" inputmode="decimal" min="0" step="0.1" />
                    <flux:error name="newItemProtein" />
                </flux:field>
                <flux:field>
                    <flux:label>Fat (g)</flux:label>
                    <flux:input wire:model.live.debounce.300ms="newItemFat" type="number" inputmode="decimal" min="0" step="0.1" />
                    <flux:error name="newItemFat" />
                </flux:field>
            </div>

            <div class="flex items-center justify-between rounded-xl bg-emerald-50 px-4 py-3 dark:bg-emerald-500/10">
                <div>
                    <p class="text-sm font-medium text-emerald-900 dark:text-emerald-100">Calories (auto-calculated)</p>
                    <p class="text-xs text-emerald-800/80 dark:text-emerald-200/80">Calculated as protein × 4 + carbs × 4 + fat × 9 kcal/g</p>
                </div>
                <p class="text-2xl font-bold tabular-nums text-emerald-800 dark:text-emerald-200" aria-live="polite">{{ $this->calculatedCalories }}</p>
            </div>

            <div class="flex gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="flex-1">Close</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" :icon="$editingItemId ? 'check' : 'plus'" class="flex-1">{{ $editingItemId ? 'Save changes' : 'Add to Catalogue' }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Save the diary as a meal --}}
    <flux:modal wire:model="showSaveMealForm" class="w-full max-w-md">
        <flux:heading size="lg" class="mb-1">Save as a meal</flux:heading>
        <flux:subheading class="mb-5">Saves the {{ $this->todayConsumed->count() }} {{ \Illuminate\Support\Str::plural('food', $this->todayConsumed->count()) }} in this diary with their servings.</flux:subheading>
        <form wire:submit="saveMeal" class="space-y-4">
            <flux:field>
                <flux:label>Meal name</flux:label>
                <flux:input wire:model="savedMealName" placeholder="e.g. Usual breakfast" />
                <flux:error name="savedMealName" />
            </flux:field>
            <div class="flex gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="flex-1">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" icon="bookmark" class="flex-1">Save meal</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.medical-disclaimer />
</div>
