<?php

namespace samuelreichor\llmify\http;

use Amp\Cancellation;
use Amp\Http\Client\ApplicationInterceptor;
use Amp\Http\Client\DelegateHttpClient;
use Amp\Http\Client\HttpException;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use samuelreichor\llmify\services\HelperService;

/**
 * Refuses to request any URL that does not target one of the sites' Base URL
 * hosts and ports. Redirects are re-requested through the interceptor chain,
 * so the check also covers every hop a redirect leads to.
 */
class AllowedSiteUrlInterceptor implements ApplicationInterceptor
{
    public function request(
        Request $request,
        Cancellation $cancellation,
        DelegateHttpClient $httpClient,
    ): Response {
        $uri = (string)$request->getUri();

        if (!HelperService::isAllowedSiteUrl($uri)) {
            throw new HttpException("LLMify only fetches the sites' own URLs, refused: {$uri}");
        }

        return $httpClient->request($request, $cancellation);
    }
}
