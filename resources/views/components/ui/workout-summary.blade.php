@props([
    'workout',
    'unit',
])

@php
    $sets = $workout->setsBreakdown();
    $weights = $sets->pluck('weight')->unique();
@endphp

<div {{ $attributes->class('text-sm tabular-nums text-zinc-600 dark:text-zinc-400') }}>
    @if(! $workout->hasIndividualSets())
        <p>{{ $workout->sets }} sets × {{ $workout->reps }} reps · <span class="font-semibold text-zinc-900 dark:text-white">{{ $unit->format((float) $workout->weight) }}</span></p>
    @elseif($weights->count() === 1)
        <p>{{ $sets->count() }} sets: {{ $sets->pluck('reps')->implode(', ') }} reps · <span class="font-semibold text-zinc-900 dark:text-white">{{ $unit->format((float) $weights->first()) }}</span></p>
    @else
        <p>{{ $sets->map(fn (array $set) => $set['reps'].' × '.$unit->number($set['weight']))->implode(', ') }} <span class="text-zinc-500">{{ $unit->label() }}</span></p>
    @endif
    @if($workout->rpe || $workout->notes)
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            @if($workout->rpe)<span class="font-medium">RPE {{ $workout->rpe }}</span>@endif
            @if($workout->rpe && $workout->notes) · @endif
            @if($workout->notes)<span class="italic">{{ $workout->notes }}</span>@endif
        </p>
    @endif
</div>
