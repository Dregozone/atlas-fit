<?php

use App\Services\AchievementProgress;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Achievements')] class extends Component {

    /**
     * Every achievement with the user's progress, closest to unlocking first.
     */
    #[Computed]
    public function achievements(): Collection
    {
        return app(AchievementProgress::class)->for(auth()->user());
    }
};
?>

<div class="af-stagger flex flex-col gap-6">
@php
    $unit = auth()->user()->weightUnit();
    $unlocked = $this->achievements->where('unlocked', true);
    $locked = $this->achievements->where('unlocked', false);
@endphp

    <x-ui.page-header icon="trophy" eyebrow="Progress" title="Achievements"
        :subtitle="$unlocked->count().' of '.$this->achievements->count().' unlocked. Lift heavier, train consistently and hit your weight goals to unlock the rest.'">
        <x-slot:actions>
            <flux:button :href="route('dashboard')" icon="arrow-left" variant="ghost" wire:navigate>Back to today</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @if($locked->isNotEmpty())
        <flux:card class="!rounded-2xl">
            <div class="mb-4 flex items-center gap-2">
                <flux:icon.lock-closed class="size-5 text-violet-500" aria-hidden="true" />
                <flux:heading size="lg" level="2">Up next</flux:heading>
                <flux:badge size="sm" color="violet">{{ $locked->count() }}</flux:badge>
            </div>
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($locked as $achievement)
                    <x-ui.achievement-card :achievement="$achievement" :unit="$unit" wire:key="achievement-{{ $achievement->id }}" />
                @endforeach
            </ul>
        </flux:card>
    @endif

    <flux:card class="!rounded-2xl">
        <div class="mb-4 flex items-center gap-2">
            <flux:icon.trophy class="size-5 text-emerald-500" aria-hidden="true" />
            <flux:heading size="lg" level="2">Unlocked</flux:heading>
            <flux:badge size="sm" color="emerald">{{ $unlocked->count() }}</flux:badge>
        </div>
        @if($unlocked->isEmpty())
            <x-ui.empty-state icon="trophy" title="Nothing unlocked yet." description="Log your first workout or weigh-in to earn your first achievement." />
        @else
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($unlocked as $achievement)
                    <x-ui.achievement-card :achievement="$achievement" :unit="$unit" wire:key="achievement-{{ $achievement->id }}" />
                @endforeach
            </ul>
        @endif
    </flux:card>
</div>
