<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages.dashboard')->name('dashboard');
    Route::livewire('onboarding', 'pages.onboarding')->name('onboarding');
    Route::livewire('schedule', 'pages.schedule')->name('schedule');
    Route::livewire('workouts', 'pages.workouts')->name('workouts');
    Route::livewire('workouts/history', 'pages.workout-history')->name('workouts.history');
    Route::livewire('progress', 'pages.progress')->name('progress');
    Route::livewire('session', 'pages.session')->name('session');
    Route::livewire('nutrition', 'pages.nutrition')->name('nutrition');
    Route::livewire('weight', 'pages.weight-tracking')->name('weight');
    Route::livewire('weight/goals', 'pages.body-weight-goals')->name('weight.goals');
    Route::livewire('achievements', 'pages.achievements')->name('achievements');
    Route::livewire('admin/schedule', 'admin.manage-schedule')
        ->can('manage-schedule')
        ->name('admin.schedule');

    Route::livewire('settings/api', 'pages.settings.api')->name('settings.api');
    Route::livewire('settings/training-maxes', 'pages.settings.training-maxes')->name('settings.training-maxes');
});

require __DIR__.'/settings.php';
