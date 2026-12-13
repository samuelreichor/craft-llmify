<?php

namespace SamuelReichor\Llmify\Http\Controllers;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use SamuelReichor\Llmify\Services\MarkdownService;
use SamuelReichor\Llmify\Services\WebMcpService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public, read-only endpoints behind the browser WebMCP tools. The agent runs
 * in the visitor's browser, so they are unauthenticated and only expose what
 * the markdown routes already serve.
 */
class WebMcpController
{
    public function __construct(
        private readonly WebMcpService $webMcp,
    ) {}

    public function script(): Response
    {
        return response($this->webMcp->getScript(), 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            // The tool set changes with settings and content.
            'Cache-Control' => 'no-cache',
        ]);
    }

    /**
     * Results are cached briefly, and the query length and result count are
     * capped, so the unauthenticated endpoint cannot be driven to hit the
     * search index with many unique queries.
     */
    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('q'));
        $length = mb_strlen($query);

        abort_if($length < WebMcpService::MIN_QUERY_LENGTH, 400, 'The search query must be at least '.WebMcpService::MIN_QUERY_LENGTH.' characters long.');
        abort_if($length > WebMcpService::MAX_QUERY_LENGTH, 400, 'The search query must be at most '.WebMcpService::MAX_QUERY_LENGTH.' characters long.');

        $limit = max(1, min((int) $request->input('limit', WebMcpService::DEFAULT_SEARCH_LIMIT), WebMcpService::MAX_SEARCH_LIMIT));
        $siteId = Sites::getCurrentSite()->id;
        $cacheKey = "llmify-webmcp-search:{$siteId}:{$limit}:".md5(mb_strtolower($query));

        return $this->json(['results' => Cache::remember($cacheKey, 60, fn () => $this->webMcp->search($query, $siteId, $limit))]);
    }

    public function page(Request $request, MarkdownService $markdown): JsonResponse
    {
        $uri = (string) $request->input('uri');
        abort_if($uri === '', 400, 'Request missing required param: uri');

        $content = $markdown->getMarkdownByUri($uri, Sites::getCurrentSite()->id);
        abort_if($content === '', 404, "No content found for URI: {$uri}");

        return $this->json(['uri' => $uri, 'markdown' => $content]);
    }

    public function sections(): JsonResponse
    {
        return $this->json(['sections' => $this->webMcp->getSections(Sites::getCurrentSite()->id)]);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, ['X-Robots-Tag' => 'noindex, nofollow']);
    }
}
