<?php

namespace SamuelReichor\Llmify\Http\Controllers;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use SamuelReichor\Llmify\Enums\LlmRequestType;
use SamuelReichor\Llmify\Services\LlmRequestReporter;
use SamuelReichor\Llmify\Services\LlmsService;
use SamuelReichor\Llmify\Services\MarkdownService;
use SamuelReichor\Llmify\Services\RequestService;
use SamuelReichor\Llmify\Services\SiteUrlGuard;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoints (`/actions/llmify/api/...`) a headless front end pulls the
 * generated content from.
 */
class ApiController
{
    public function __construct(
        private readonly LlmsService $llms,
        private readonly MarkdownService $markdown,
        private readonly LlmRequestReporter $reporter,
    ) {}

    public function llmsTxt(): Response
    {
        return $this->respond($this->llms->getLlmsTxtContent(Sites::getCurrentSite()->id), 'llms.txt');
    }

    /**
     * The cached markdown of the page with the `uri` param, with front matter.
     */
    public function page(Request $request): Response
    {
        $uri = (string) $request->input('uri');
        abort_if($uri === '', 400, 'Request missing required param: uri');

        return $this->respond($this->markdown->getMarkdownByUri($uri, Sites::getCurrentSite()->id), "Markdown for {$uri}");
    }

    /**
     * Fetches a page of one of the sites and returns its markdown, uncached.
     */
    public function convert(Request $request, SiteUrlGuard $guard, RequestService $requests): Response
    {
        $url = (string) $request->input('url');
        abort_if($url === '', 400, 'Request missing required body param: url');

        abort_unless(SiteUrlGuard::isHttpUrl($url), 400, 'A valid http(s) URL is required.');
        abort_unless($guard->allows($url), 403, SiteUrlGuard::refusal($url));

        $markdown = $requests->fetchAndConvert($url);
        abort_if($markdown === null, 404, "URL could not be fetched: {$url}");

        return MarkdownResponse::make($markdown);
    }

    private function respond(string $content, string $label): Response
    {
        abort_if($content === '', 404, "{$label} could not be generated for this site.");

        $this->reporter->report(LlmRequestType::Direct);

        return MarkdownResponse::make($content);
    }
}
