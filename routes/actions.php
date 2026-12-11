<?php

use Illuminate\Support\Facades\Route;
use samuelreichor\llmify\controllers\ApiController;
use samuelreichor\llmify\controllers\ContentController;
use samuelreichor\llmify\controllers\GlobalsController;
use samuelreichor\llmify\controllers\MarkdownController;
use samuelreichor\llmify\controllers\SettingsController;
use samuelreichor\llmify\controllers\WebMcpController;

Route::post('content/save-section-settings', [ContentController::class, 'saveSectionSettings']);
Route::post('content/reorder', [ContentController::class, 'reorder']);
Route::post('content/render-section-ui', [ContentController::class, 'renderSectionUi']);
Route::post('globals/save-settings', [GlobalsController::class, 'saveSettings']);
Route::post('globals/render-ui', [GlobalsController::class, 'renderUi']);
Route::post('settings/save-settings', [SettingsController::class, 'saveSettings']);
Route::post('settings/render-ui', [SettingsController::class, 'renderUi']);

Route::post('markdown/generate', [MarkdownController::class, 'generate']);
Route::post('markdown/clear', [MarkdownController::class, 'clear']);
Route::post('markdown/generate-page', [MarkdownController::class, 'generatePage']);
Route::post('markdown/clear-page', [MarkdownController::class, 'clearPage']);

Route::match(['get', 'post'], 'api/llms-txt', [ApiController::class, 'llmsTxt']);
Route::match(['get', 'post'], 'api/page', [ApiController::class, 'page']);
Route::post('api/convert', [ApiController::class, 'convert']);

Route::get('web-mcp/search', [WebMcpController::class, 'search']);
Route::get('web-mcp/page', [WebMcpController::class, 'page']);
Route::get('web-mcp/sections', [WebMcpController::class, 'sections']);
