<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\Event;
use SamuelReichor\Llmify\Enums\LlmRequestType;
use SamuelReichor\Llmify\Events\LlmRequestEvent;

/**
 * Tells listeners, e.g. Insights, about requests for markdown.
 */
class LlmRequestReporter
{
    public function __construct(
        private readonly BotDetectionService $botDetection,
        private readonly MarkdownUrls $urls,
    ) {}

    /**
     * Direct requests ask for a markdown URL (`/llms.txt`, `/news/x.md`).
     * Negotiated requests ask for the page URL and get its markdown.
     */
    public function report(LlmRequestType $type, ?ElementInterface $element = null): void
    {
        if (app()->runningInConsole() || ! Event::hasListeners(LlmRequestEvent::class)) {
            return;
        }

        $request = request();
        $userAgent = (string) $request->userAgent();
        $botName = $this->botDetection->getDetectedBotName($userAgent);
        $negotiated = $type === LlmRequestType::Negotiated;

        LlmRequestEvent::dispatch(
            requestType: $type,
            url: (! $negotiated ? $element?->getUrl() : null) ?? $request->fullUrl(),
            markdownPath: $negotiated
                ? ($element?->uri !== null ? $this->urls->pathForUri($element->uri, $element->siteId) : null)
                : '/'.ltrim($request->getPathInfo(), '/'),
            userAgent: $userAgent,
            botName: $botName,
            isBot: $botName !== null,
            siteId: $element->siteId ?? Sites::getCurrentSite()->id,
            elementId: $element?->id,
            elementType: $element ? $element::class : null,
        );
    }
}
