<?php

use App\Models\User;

test('the web manifest describes an installable app', function () {
    $path = public_path('manifest.webmanifest');

    expect($path)->toBeFile();

    $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)
        ->name->toBe('Atlas Fit')
        ->short_name->toBe('Atlas Fit')
        ->start_url->toBe('/dashboard')
        ->display->toBe('standalone');

    $icons = collect($manifest['icons']);

    expect($icons->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and($icons->where('purpose', 'maskable'))->not->toBeEmpty();

    $icons->each(fn (array $icon) => expect(public_path(ltrim($icon['src'], '/')))->toBeFile());
});

test('the service worker and offline page exist', function () {
    expect(public_path('sw.js'))->toBeFile()
        ->and(public_path('offline.html'))->toBeFile();
});

test('the landing page head links the manifest', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
        ->assertSee('<meta name="theme-color" content="#0a0a0a">', false)
        ->assertSee('apple-mobile-web-app-capable', false);
});

test('app pages link the manifest and offer an install button', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
        ->assertSee('data-install-app', false)
        ->assertSee('Install app');
});
