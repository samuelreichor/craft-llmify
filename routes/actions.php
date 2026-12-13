<?php

use CraftCms\Cms\Http\Middleware\RequireAdmin;
use CraftCms\Cms\Http\Middleware\RequireAdminChanges;
use Illuminate\Support\Facades\Route;
use SamuelReichor\Llmify\Enums\Permission;
use SamuelReichor\Llmify\Http\Controllers\ApiController;
use SamuelReichor\Llmify\Http\Controllers\ContentController;
use SamuelReichor\Llmify\Http\Controllers\GlobalsController;
use SamuelReichor\Llmify\Http\Controllers\MarkdownController;
use SamuelReichor\Llmify\Http\Controllers\SettingsController;
use SamuelReichor\Llmify\Http\Controllers\WebMcpController;
use SamuelReichor\Llmify\Http\Middleware\EnsureHeadlessApiAccess;
use SamuelReichor\Llmify\Http\Middleware\EnsureLlmifyEnabled;

Route::middleware(Permission::EditContent->middleware())->prefix('content')->group(function () {
    Route::post('save-section-settings', [ContentController::class, 'saveSectionSettings']);
    Route::post('reorder', [ContentController::class, 'reorder']);
    Route::post('render-section-ui', [ContentController::class, 'renderSectionUi']);
});

Route::middleware(Permission::EditSite->middleware())->prefix('globals')->group(function () {
    Route::post('save-settings', [GlobalsController::class, 'saveSettings']);
    Route::post('render-ui', [GlobalsController::class, 'renderUi']);
});

Route::post('settings/save-settings', [SettingsController::class, 'saveSettings'])->middleware(RequireAdminChanges::class);
Route::post('settings/render-ui', [SettingsController::class, 'renderUi'])->middleware(RequireAdmin::class);

Route::middleware(Permission::Generate->middleware())->group(function () {
    Route::post('markdown/generate', [MarkdownController::class, 'generate']);
    Route::post('markdown/generate-page', [MarkdownController::class, 'generatePage']);
});

Route::middleware(Permission::Clear->middleware())->group(function () {
    Route::post('markdown/clear', [MarkdownController::class, 'clear']);
    Route::post('markdown/clear-page', [MarkdownController::class, 'clearPage']);
});

Route::middleware(EnsureHeadlessApiAccess::class)->prefix('api')->group(function () {
    Route::match(['get', 'post'], 'llms-txt', [ApiController::class, 'llmsTxt']);
    Route::match(['get', 'post'], 'page', [ApiController::class, 'page']);
    Route::post('convert', [ApiController::class, 'convert']);
});

Route::middleware(EnsureLlmifyEnabled::class.':webMcp')->prefix('web-mcp')->group(function () {
    Route::get('search', [WebMcpController::class, 'search']);
    Route::get('page', [WebMcpController::class, 'page']);
    Route::get('sections', [WebMcpController::class, 'sections']);
});
