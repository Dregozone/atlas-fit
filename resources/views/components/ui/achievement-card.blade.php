@props([
    'achievement',
    'unit',
])

@php
    $target = $achievement->satisfied_by_amount;
    $current = $achievement->current;
    $progressText = match ($achievement->measure) {
        'sessions' => $achievement->unlocked ? (int) $current.' training days so far' : (int) $current.' / '.(int) $target.' training days',
        'weeks' => $achievement->unlocked ? 'Best run: '.(int) $current.' weeks' : (int) $current.' / '.(int) $target.' weeks',
        'weigh-ins' => $achievement->unlocked ? (int) $current.' '.\Illuminate\Support\Str::plural('weigh-in', (int) $current).' so far' : '0 / 1 weigh-in',
        default => $current !== null ? 'Your best: '.$unit->number((float) $current).' / '.$unit->format($target) : null,
    };
    $emptyText = $achievement->type === \App\Models\Achievement::TYPE_WEIGHT_GOAL && $target <= 0
        ? 'Set a body weight goal to start'
        : 'Not started';
    $barColor = match (true) {
        $achievement->percent >= 75 => 'bg-emerald-500',
        $achievement->percent >= 50 => 'bg-amber-500',
        default => 'bg-violet-500',
    };
@endphp

<li {{ $attributes->class([
    'relative flex items-start gap-3 overflow-hidden rounded-xl border p-3',
    'border-emerald-200 bg-emerald-50 dark:border-emerald-500/30 dark:bg-emerald-500/10' => $achievement->unlocked,
    'border-zinc-200 dark:border-white/10' => ! $achievement->unlocked,
]) }} data-test="achievement">
    @if($achievement->unlocked)
        <div class="af-shine pointer-events-none absolute inset-0" aria-hidden="true"></div>
    @endif

    @if($achievement->image_url)
        <img src="{{ $achievement->image_url }}" alt="" class="relative size-12 shrink-0 rounded-xl object-cover {{ $achievement->unlocked ? '' : 'grayscale opacity-60' }}" loading="lazy">
    @else
        <div class="relative flex size-12 shrink-0 items-center justify-center rounded-xl {{ $achievement->unlocked ? 'bg-linear-to-br from-emerald-400 to-cyan-500 text-white shadow-md shadow-emerald-500/30' : 'bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-400' }}" aria-hidden="true">
            <flux:icon :icon="$achievement->icon" variant="solid" class="size-6" />
            @unless($achievement->unlocked)
                <span class="absolute -right-1 -bottom-1 flex size-5 items-center justify-center rounded-full bg-white ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-white/10">
                    <flux:icon.lock-closed variant="micro" class="size-3" />
                </span>
            @endunless
        </div>
    @endif

    <div class="relative min-w-0 flex-1">
        <div class="flex items-start justify-between gap-2">
            <p class="font-medium {{ $achievement->unlocked ? 'text-emerald-800 dark:text-emerald-300' : 'text-zinc-900 dark:text-zinc-100' }}">{{ $achievement->name }}</p>
            @if($achievement->unlocked)
                <flux:badge color="emerald" size="sm">Unlocked</flux:badge>
            @else
                <span class="sr-only">Locked</span>
            @endif
        </div>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $achievement->details }}</p>

        @if($achievement->not_started && ! $achievement->unlocked && $progressText === null)
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $emptyText }}</p>
        @else
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $progressText.($achievement->unlocked ? '' : " ({$achievement->percent}%)") }}</p>
        @endif

        @unless($achievement->unlocked)
            <x-ui.progress-bar :percent="$achievement->percent" :color="$barColor" height="h-1.5" class="mt-2" :label="$achievement->name.' progress'" />
        @endunless
    </div>
</li>
