<?php

namespace samuelreichor\llmify\controllers;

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
use Symfony\Component\HttpFoundation\Response;
use samuelreichor\llmify\enums\LlmRequestType;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;

class FileController
{
    public function llmsTxt(): Response
    {
        abort_unless(HelperService::isMarkdownCreationEnabled(), 404);

        $fileContent = Llmify::getInstance()->llms->getLlmsTxtContent();
        if (!$fileContent) {
            Log::channel('llmify')->error('The `llms.txt` file could not be found. Please review the plugin settings to ensure that at least one site is enabled and that content is available to be displayed.');
            abort(404, 'llms.txt file not found.');
        }

        Llmify::getInstance()->fireLlmRequest(LlmRequestType::Direct);

        return $this->markdownResponse($fileContent);
    }

    public function pageMd(string $path): Response
    {
        abort_unless(HelperService::isMarkdownCreationEnabled(), 404);

        $prefix = Llmify::getInstance()->getSettings()->markdownUrlPrefix;
        if ($prefix !== '') {
            abort_unless(str_starts_with($path, "$prefix/"), 404);
            $path = substr($path, strlen($prefix) + 1);
        }

        $uri = substr($path, 0, -3);
        if ($uri === 'index') {
            $uri = Element::HOMEPAGE_URI;
        }

        $siteId = Sites::getCurrentSite()->id;
        $markdownService = Llmify::getInstance()->markdown;
        $element = $markdownService->findElementByUri($uri, $siteId);
        $fileContent = $element ? $markdownService->getPageMarkdown($element) : '';

        abort_if(!$fileContent, 404, 'Markdown not found for URI: ' . $uri);

        $canonicalUrl = Url::siteUrl($uri === Element::HOMEPAGE_URI ? '' : $uri);

        Llmify::getInstance()->fireLlmRequest(
            LlmRequestType::Direct,
            elementId: $element->id,
            elementType: get_class($element),
            url: $element->getUrl(),
        );

        return $this->markdownResponse($fileContent, '<' . $canonicalUrl . '>; rel="canonical"', $siteId);
    }

    public function negotiatedMd(Request $request, ElementInterface $element): Response
    {
        $markdownService = Llmify::getInstance()->markdown;

        if ($markdownService->getPageFailure($element) !== null) {
            return $this->runOriginalRoute($request, $element);
        }

        $fileContent = $markdownService->getPageMarkdown($element);

        if (!$fileContent) {
            // Rendering the markdown already ran the page template, so plugins
            // like Formie consider their assets registered and would leave them
            // out of the page. Once the failure is remembered, a fresh request
            // serves the page without rendering the markdown first.
            if ($markdownService->getPageFailure($element) !== null) {
                $response = redirect($request->fullUrl(), 302, ['Vary' => 'Accept, User-Agent']);
                ResponseHeaders::setNoCacheHeaders($response);

                return $response;
            }

            return $this->runOriginalRoute($request, $element);
        }

        Llmify::getInstance()->fireLlmRequest(
            LlmRequestType::Negotiated,
            elementId: $element->id,
            elementType: get_class($element),
            uri: $element->uri,
        );

        $markdownUrl = HelperService::getMarkdownUrl($element->uri, $element->siteId);
        $response = $this->markdownResponse($fileContent, '<' . $markdownUrl . '>; rel="alternate"; type="text/markdown"', $element->siteId);
        $response->headers->set('Vary', 'Accept, User-Agent');
        // CDNs like Cloudflare ignore Vary and would serve the markdown to browsers.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function runOriginalRoute(Request $request, ElementInterface $element): Response
    {
        $route = Llmify::getInstance()->markdown->getOriginalRoute($element);

        if ($route instanceof ControllerRoute || $route instanceof ElementRoute) {
            return $route->handle($request, $element);
        }

        if (is_string($route)) {
            $route = [$route, []];
        }

        $template = is_array($route) && ($route[0] ?? null) === 'templates/render' ? ($route[1]['template'] ?? null) : null;
        abort_if(!is_string($template) || $template === '', 404);

        return new TemplateRoute($template, $route[1]['variables'] ?? [], publicOnly: false)->handle($request);
    }

    private function markdownResponse(string $content, ?string $link = null, ?int $siteId = null): Response
    {
        $links = $link !== null ? [$link] : [];
        $llmsTxtUrl = $siteId !== null ? HelperService::getLlmsTxtUrl($siteId) : null;
        if ($llmsTxtUrl) {
            $links[] = '<' . $llmsTxtUrl . '>; rel="describedby"';
        }

        return response($content, 200, array_filter([
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Vary' => 'Accept',
            'Link' => $links ? implode(', ', $links) : null,
        ]));
    }
}
