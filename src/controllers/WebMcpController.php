<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\WebMcpService;
use Symfony\Component\HttpFoundation\Response;

/**
 * WebMCP Controller
 *
 * Public, read-only endpoints that back the browser WebMCP tools:
 *
 *  - `script()`   serves `/webmcp.js`, the script that registers the tools.
 *  - `search()`   the `search_content` tool backend.
 *  - `page()`     the `get_page` tool backend.
 *  - `sections()` the `list_sections` tool backend.
 *
 * The endpoints are unauthenticated by design (the agent runs in the visitor's
 * browser), so they only ever expose content that is already public via the
 * markdown routes. All actions are GET/idempotent, the search query is length-
 * and limit-capped and cached, and the whole controller 404s unless the plugin
 * is enabled and WebMCP support is turned on in the plugin settings.
 *
 * @author Samuel Reichör <samuelreichor@gmail.com>
 */
class WebMcpController
{
    /**
     * Serves the client-side script that registers the WebMCP tools.
     */
    public function script(): Response
    {
        $this->requireEnabled();

        return response(Llmify::getInstance()->webMcp->getScript(), 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            // The tool set changes with settings/content, so always revalidate
            // rather than letting the browser serve a stale registration script.
            'Cache-Control' => 'no-cache',
        ]);
    }

    /**
     * Backend for the `search_content` tool. Enforces a minimum query length and
     * caps the result count; responses are briefly cached to blunt abuse of the
     * unauthenticated endpoint.
     */
    public function search(Request $request): JsonResponse
    {
        $this->requireEnabled();

        $query = trim((string)$request->input('q'));
        $queryLength = mb_strlen($query);

        abort_if($queryLength < WebMcpService::MIN_QUERY_LENGTH, 400, 'The search query must be at least ' . WebMcpService::MIN_QUERY_LENGTH . ' characters long.');

        // Cap the length so the unauthenticated endpoint can't be driven with
        // huge unique queries that each miss the cache and hit the search index.
        abort_if($queryLength > WebMcpService::MAX_QUERY_LENGTH, 400, 'The search query must be at most ' . WebMcpService::MAX_QUERY_LENGTH . ' characters long.');

        // Clamp before building the cache key so out-of-range limits can't
        // flood the cache with duplicate entries.
        $limit = (int)$request->input('limit', WebMcpService::DEFAULT_SEARCH_LIMIT);
        $limit = max(1, min($limit, WebMcpService::MAX_SEARCH_LIMIT));
        $siteId = Sites::getCurrentSite()->id;

        $cacheKey = 'llmify-webmcp-search:' . $siteId . ':' . $limit . ':' . md5(mb_strtolower($query));
        $results = Cache::remember($cacheKey, 60, fn() => Llmify::getInstance()->webMcp->search($query, $siteId, $limit));

        return $this->json(['results' => $results]);
    }

    /**
     * Backend for the `get_page` tool. Serves the same cached markdown as the
     * public `.md` routes, with the same gating.
     */
    public function page(Request $request): JsonResponse
    {
        $this->requireEnabled();

        $uri = (string)$request->input('uri');
        abort_if($uri === '', 400, 'Request missing required param: uri');

        $markdown = Llmify::getInstance()->markdown->getMarkdownByUri($uri, Sites::getCurrentSite()->id);
        abort_if($markdown === '', 404, 'No content found for URI: ' . $uri);

        return $this->json(['uri' => $uri, 'markdown' => $markdown]);
    }

    /**
     * Backend for the `list_sections` tool.
     */
    public function sections(): JsonResponse
    {
        $this->requireEnabled();

        return $this->json(['sections' => Llmify::getInstance()->webMcp->getSections(Sites::getCurrentSite()->id)]);
    }

    private function requireEnabled(): void
    {
        abort_unless(HelperService::isMarkdownCreationEnabled() && Llmify::getInstance()->getSettings()->enableWebMcp, 404, 'WebMCP support is not enabled.');
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, ['X-Robots-Tag' => 'noindex, nofollow']);
    }
}
