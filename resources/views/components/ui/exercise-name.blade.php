@props([
    'equipment' => null,
    'workout' => null,
    'info' => true,
])

@php
    $workout ??= $equipment !== null ? \App\Models\Workout::forEquipment($equipment) : null;
    $name = $workout?->displayName() ?? \App\Models\Workout::nameFromEquipment((string) $equipment);
    $isBenchmark = $workout?->isBenchmark() ?? str_starts_with((string) $equipment, \App\Models\Workout::BENCHMARK_PREFIX);
    $hasInfo = $info && $workout && ($workout->description || $workout->video_url);
@endphp

<span {{ $attributes->class('inline-flex min-w-0 max-w-full flex-wrap items-center gap-x-1.5 gap-y-0.5') }}>
    <span class="break-words">{{ $name }}</span>
    @if($isBenchmark)
        <flux:badge size="sm" color="amber" class="shrink-0 !px-1.5 !py-0 !text-[10px] uppercase tracking-wide">Benchmark</flux:badge>
    @endif
    @if($hasInfo)
        <flux:dropdown position="bottom" align="start" class="shrink-0">
            <flux:button size="xs" variant="subtle" icon="information-circle" inset class="!size-6" :aria-label="'How to do '.$name" />
            <flux:popover class="max-w-xs space-y-2 text-sm font-normal">
                <p class="font-semibold text-zinc-900 dark:text-white">{{ $name }}</p>
                <p class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Muscle group: {{ $workout->muscleGroup() }}</p>
                @if($workout->description)
                    <p class="whitespace-normal text-zinc-700 dark:text-zinc-300">{{ $workout->description }}</p>
                @endif
                @if($workout->video_url)
                    <flux:link :href="$workout->video_url" external class="text-sm">Watch how it's done</flux:link>
                @endif
            </flux:popover>
        </flux:dropdown>
    @endif
</span>
