<?php

use Illuminate\Support\Facades\Route;
use samuelreichor\llmify\controllers\ContentController;
use samuelreichor\llmify\controllers\DashboardController;
use samuelreichor\llmify\controllers\GlobalsController;
use samuelreichor\llmify\controllers\SettingsController;

Route::prefix('llmify')->name('llmify.')->group(function() {
    Route::get('/', [ContentController::class, 'redirect'])->name('index');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('content', [ContentController::class, 'index'])->name('content');
    Route::get('content/{sectionId}', [ContentController::class, 'editSection'])->whereNumber('sectionId')->name('content.edit');
    Route::get('globals', [GlobalsController::class, 'index'])->name('globals');
    Route::get('settings', [SettingsController::class, 'index'])->name('settings');
});
