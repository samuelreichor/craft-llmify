<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\enums\LlmRequestType;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\LlmsService;

/**
 * API Controller
 *
 * Host-independent endpoints (`/actions/llmify/api/...`) for headless front
 * ends to pull generated content from Craft. Unlike the site routes, the site
 * is selected explicitly via a `site` parameter (handle or id) instead of being
 * resolved from the request host, so the endpoints work when the front end
 * calls Craft cross-domain.
 */
class ApiController
{
    /**
     * Returns the `llms.txt` content for the requested site.
     */
    public function llmsTxt(Request $request): Response
    {
        $this->requireApiAccess($request);
        $this->resolveSite($request);

        return $this->respondWithMarkdown((new LlmsService())->getLlmsTxtContent(), 'llms.txt');
    }

    /**
     * Returns the markdown for a single page, identified by its `uri` within
     * the requested site. Includes front matter and only serves pages whose
     * section is enabled. The markdown is cached, so the front end is only
     * fetched again once the cache expires or gets cleared.
     */
    public function page(Request $request): Response
    {
        $this->requireApiAccess($request);
        $this->resolveSite($request);

        $uri = (string)$request->input('uri');
        abort_if($uri === '', 400, 'Request missing required param: uri');

        $markdown = Llmify::getInstance()->markdown->getMarkdownByUri($uri, Sites::getCurrentSite()->id);

        return $this->respondWithMarkdown($markdown, "Markdown for {$uri}");
    }

    /**
     * Fetches a front-end URL and returns its converted markdown without
     * caching it.
     *
     * The target URL must belong to one of the configured site Base URL hosts
     * (SSRF guard), so this cannot be used to fetch arbitrary internal hosts.
     */
    public function convert(Request $request): Response
    {
        $this->requireApiAccess($request);

        $url = (string)$request->input('url');
        abort_if($url === '', 400, 'Request missing required body param: url');
        $this->assertAllowedHost($url);

        $markdown = Llmify::getInstance()->request->fetchAndConvert($url);
        abort_if($markdown === null, 404, "URL could not be fetched: {$url}");

        return $this->markdownResponse($markdown);
    }

    /**
     * Guards the headless API. The endpoints are only available when headless
     * mode is enabled. If an API token is configured (in the plugin settings or
     * via an environment variable), requests must send it in the
     * `X-Llmify-Token` header; if no token is configured the endpoints are
     * reachable without one.
     */
    private function requireApiAccess(Request $request): void
    {
        abort_unless(Llmify::getInstance()->getSettings()->headlessMode, 403, 'The LLMify API is only available in headless mode.');

        $token = trim((string)Env::parse(Llmify::getInstance()->getSettings()->apiToken));

        // No token configured, so the endpoints are unprotected.
        if ($token === '') {
            return;
        }

        $provided = (string)$request->header(Constants::HEADER_API_TOKEN, '');

        abort_unless(hash_equals($token, $provided), 403, 'Invalid or missing LLMify API token.');
    }

    /**
     * Ensures the given URL uses http(s) and targets one of the configured
     * site Base URL hosts on an allowed port, the same URLs the plugin's HTTP
     * client accepts. Prevents the convert endpoint from being used as a
     * server-side request forgery vector.
     */
    private function assertAllowedHost(string $url): void
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        abort_if(!in_array($scheme, ['http', 'https'], true) || !is_string($host) || $host === '', 400, 'A valid http(s) URL is required.');

        if (!HelperService::isAllowedSiteUrl($url)) {
            $port = parse_url($url, PHP_URL_PORT);
            abort(403, $port !== null
                ? "URL host or port is not an allowed site target: {$host}:{$port}"
                : "URL host is not an allowed site host: {$host}");
        }
    }

    /**
     * Resolves the `site` parameter (handle or id) and makes it the current site
     * so `LlmsService` generates content for it. Falls back to the primary site.
     */
    private function resolveSite(Request $request): void
    {
        $param = $request->input('site');

        if ($param === null) {
            Sites::setCurrentSite(Sites::getPrimarySite());
            return;
        }

        $site = is_numeric($param)
            ? Sites::getSiteById((int)$param)
            : Sites::getSiteByHandle((string)$param);

        abort_if($site === null, 400, "Unknown site: {$param}");

        Sites::setCurrentSite($site);
    }

    private function respondWithMarkdown(string $content, string $label): Response
    {
        abort_if($content === '', 404, "{$label} could not be generated for this site.");

        Llmify::getInstance()->fireLlmRequest(LlmRequestType::Direct);

        return $this->markdownResponse($content);
    }

    private function markdownResponse(string $content): Response
    {
        return response($content, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
