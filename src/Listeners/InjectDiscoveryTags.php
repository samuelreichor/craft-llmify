<?php

namespace SamuelReichor\Llmify\Listeners;

use CraftCms\Cms\Route\MatchedElement;
use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\Events\TemplateRendering;
use CraftCms\Cms\View\TemplateMode;
use SamuelReichor\Llmify\Models\PluginSettings;
use SamuelReichor\Llmify\Services\MarkdownCache;
use SamuelReichor\Llmify\Services\MarkdownService;
use SamuelReichor\Llmify\Services\MarkdownUrls;
use SamuelReichor\Llmify\Services\PageRenderer;

/**
 * Adds the WebMCP script and the discovery links to the head of site pages.
 */
class InjectDiscoveryTags
{
    private bool $injected = false;

    public function __construct(
        private readonly PluginSettings $settings,
        private readonly MarkdownService $markdown,
        private readonly MarkdownCache $cache,
        private readonly MarkdownUrls $urls,
        private readonly PageRenderer $renderer,
    ) {}

    public function handle(TemplateRendering $event): void
    {
        if ($this->injected || $event->templateMode !== TemplateMode::Site || $this->renderer->isRendering) {
            return;
        }

        $this->injected = true;

        if ($this->settings->enableWebMcp) {
            HtmlStack::jsFile(Url::siteUrl('webmcp.js'), ['type' => 'module'], 'llmify-webmcp');
        }

        if ($this->settings->autoInjectDiscoveryTag) {
            $this->injectLinks();
        }
    }

    private function injectLinks(): void
    {
        if ($llmsTxtUrl = $this->urls->llmsTxt(Sites::getCurrentSite()->id)) {
            HtmlStack::linkTag(['rel' => 'describedby', 'href' => $llmsTxtUrl], 'llmify-describedby');
        }

        $element = MatchedElement::get();

        if ($element && $this->markdown->isServable($element) && $this->cache->failure($element) === null) {
            HtmlStack::linkTag([
                'rel' => 'alternate',
                'type' => 'text/markdown',
                'href' => $this->urls->forUri($element->uri, $element->siteId),
            ], 'llmify-alternate');
        }
    }
}
