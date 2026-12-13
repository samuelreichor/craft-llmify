<?php

namespace SamuelReichor\Llmify\Listeners;

use CraftCms\Cms\Element\Events\SetRoute;
use CraftCms\Cms\Route\ControllerRoute;
use SamuelReichor\Llmify\Http\Controllers\FileController;
use SamuelReichor\Llmify\Models\PluginSettings;
use SamuelReichor\Llmify\Services\BotDetectionService;
use SamuelReichor\Llmify\Services\MarkdownService;
use SamuelReichor\Llmify\Services\PageRenderer;

/**
 * Routes a page request to its markdown when the request accepts
 * `text/markdown` or comes from an AI crawler.
 */
class ServeMarkdown
{
    public function __construct(
        private readonly PluginSettings $settings,
        private readonly BotDetectionService $botDetection,
        private readonly MarkdownService $markdown,
        private readonly PageRenderer $renderer,
    ) {}

    public function handle(SetRoute $event): void
    {
        if (! $this->wantsMarkdown() || $this->renderer->isResolvingRoute || ! $this->markdown->isServable($event->element)) {
            return;
        }

        $event->route = new ControllerRoute([FileController::class, 'negotiatedMd']);
        $event->handled = true;
    }

    private function wantsMarkdown(): bool
    {
        $request = request();

        if ($this->settings->autoServeMarkdown && str_contains((string) $request->header('Accept', ''), 'text/markdown')) {
            return true;
        }

        return $this->settings->enableBotDetection && $this->botDetection->isAiBot((string) $request->userAgent());
    }
}
