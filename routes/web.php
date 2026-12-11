<?php

use CraftCms\Cms\Http\Middleware\AuthenticateCraftSession;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use samuelreichor\llmify\controllers\FileController;
use samuelreichor\llmify\controllers\WebMcpController;

// The markdown is the same for every visitor, so these routes start no
// session and set no cookies.
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    AuthenticateCraftSession::class,
])->group(function() {
    Route::get('llms.txt', [FileController::class, 'llmsTxt'])->name('llmify.llms-txt');
    Route::get('.well-known/llms.txt', [FileController::class, 'llmsTxt'])->name('llmify.well-known-llms-txt');
    Route::get('webmcp.js', [WebMcpController::class, 'script'])->name('llmify.webmcp');
    Route::get('{path}', [FileController::class, 'pageMd'])->where('path', '.+\.md')->name('llmify.page-md');
});
