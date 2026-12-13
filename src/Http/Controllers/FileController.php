<?php

namespace SamuelReichor\Llmify\Http\Controllers;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Http\ResponseHeaders;
use CraftCms\Cms\Route\ControllerRoute;
use CraftCms\Cms\Route\ElementRoute;
use CraftCms\Cms\Route\TemplateRoute;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use SamuelReichor\Llmify\Enums\LlmRequestType;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Services\LlmRequestReporter;
use SamuelReichor\Llmify\Services\LlmsService;
use SamuelReichor\Llmify\Services\MarkdownCache;
use SamuelReichor\Llmify\Services\MarkdownService;
use SamuelReichor\Llmify\Services\MarkdownUrls;
use SamuelReichor\Llmify\Services\PageRenderer;
use Symfony\Component\HttpFoundation\Response;

class FileController
{
    public function __construct(
        private readonly MarkdownService $markdown,
        private readonly MarkdownCache $cache,
        private readonly MarkdownUrls $urls,
        private readonly LlmRequestReporter $reporter,
    ) {}

    public function llmsTxt(LlmsService $llms): Response
    {
        $content = $llms->getLlmsTxtContent(Sites::getCurrentSite()->id);

        if ($content === '') {
            Log::channel('llmify')->error('The `llms.txt` file could not be found. Please review the plugin settings to ensure that at least one site is enabled and that content is available to be displayed.');
            abort(404, 'llms.txt file not found.');
        }

        $this->reporter->report(LlmRequestType::Direct);

        return MarkdownResponse::make($content, headers: ['Vary' => 'Accept']);
    }

    public function pageMd(string $path, ContentGroups $groups): Response
    {
        $uri = $this->urls->uriFromPath($path);
        abort_if($uri === null, 404);

        $siteId = Sites::getCurrentSite()->id;
        $element = $groups->findByUri($uri, $siteId);
        $content = $element ? $this->markdown->getPageMarkdown($element) : '';
        abort_if($content === '', 404, "Markdown not found for URI: {$uri}");

        $this->reporter->report(LlmRequestType::Direct, $element);

        $canonicalUrl = Url::siteUrl($uri === Element::HOMEPAGE_URI ? '' : $uri);

        return $this->respond($content, "<{$canonicalUrl}>; rel=\"canonical\"", $siteId);
    }

    public function negotiatedMd(Request $request, ElementInterface $element, PageRenderer $renderer): Response
    {
        if ($this->cache->failure($element) !== null) {
            return $this->runOriginalRoute($request, $element, $renderer);
        }

        $content = $this->markdown->getPageMarkdown($element);

        if ($content === '') {
            // Rendering the markdown already ran the page template, so plugins
            // like Formie consider their assets registered and would leave them
            // out of the page. Once the failure is remembered, a fresh request
            // serves the page without rendering the markdown first.
            if ($this->cache->failure($element) !== null) {
                $response = redirect($request->fullUrl(), 302, ['Vary' => 'Accept, User-Agent']);
                ResponseHeaders::setNoCacheHeaders($response);

                return $response;
            }

            return $this->runOriginalRoute($request, $element, $renderer);
        }

        $this->reporter->report(LlmRequestType::Negotiated, $element);

        $markdownUrl = $this->urls->forUri($element->uri, $element->siteId);

        return $this->respond($content, "<{$markdownUrl}>; rel=\"alternate\"; type=\"text/markdown\"", $element->siteId, [
            'Vary' => 'Accept, User-Agent',
            // CDNs like Cloudflare ignore Vary and would serve the markdown to browsers.
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function runOriginalRoute(Request $request, ElementInterface $element, PageRenderer $renderer): Response
    {
        $route = $renderer->originalRoute($element);

        if ($route instanceof ControllerRoute || $route instanceof ElementRoute) {
            return $route->handle($request, $element);
        }

        $templateRoute = $renderer->templateRoute($element, $route);
        abort_if($templateRoute === null, 404);

        return new TemplateRoute(...$templateRoute, publicOnly: false)->handle($request);
    }

    private function respond(string $content, string $link, int $siteId, array $headers = []): Response
    {
        $llmsTxtUrl = $this->urls->llmsTxt($siteId);
        $links = array_filter([$link, $llmsTxtUrl ? "<{$llmsTxtUrl}>; rel=\"describedby\"" : null]);

        return MarkdownResponse::make($content, $links, ['Vary' => 'Accept', ...$headers]);
    }
}
