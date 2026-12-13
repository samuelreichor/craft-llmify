<?php

use CraftCms\Cms\Http\Middleware\RequireAdmin;
use Illuminate\Support\Facades\Route;
use SamuelReichor\Llmify\Enums\Permission;
use SamuelReichor\Llmify\Http\Controllers\ContentController;
use SamuelReichor\Llmify\Http\Controllers\DashboardController;
use SamuelReichor\Llmify\Http\Controllers\GlobalsController;
use SamuelReichor\Llmify\Http\Controllers\SettingsController;

Route::prefix('llmify')->name('llmify.')->group(function () {
    Route::get('/', [ContentController::class, 'redirect'])->name('index');
    Route::get('dashboard', [DashboardController::class, 'index'])->middleware(Permission::ViewDashboard->middleware())->name('dashboard');

    Route::middleware(Permission::EditContent->middleware())->group(function () {
        Route::get('content', [ContentController::class, 'index'])->name('content');
        Route::get('content/{sectionId}', [ContentController::class, 'editSection'])->whereNumber('sectionId')->name('content.edit');
    });

    Route::get('globals', [GlobalsController::class, 'index'])->middleware(Permission::EditSite->middleware())->name('globals');
    Route::get('settings', [SettingsController::class, 'index'])->middleware(RequireAdmin::class)->name('settings');
});
