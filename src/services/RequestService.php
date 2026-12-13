<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use SamuelReichor\Llmify\Models\PluginSettings;
use Throwable;

/**
 * Requests the sites' own pages, never any other host.
 */
class RequestService
{
    public function __construct(
        private readonly PluginSettings $settings,
        private readonly SiteUrlGuard $guard,
        private readonly HtmlToMarkdown $converter,
    ) {}

    /**
     * Fetches a page and converts its body to markdown. Null when the page
     * does not respond with a 200.
     */
    public function fetchAndConvert(string $url): ?string
    {
        $html = $this->fetch($url);

        return $html !== null ? $this->converter->convertDocument($html) : null;
    }

    /**
     * The body of a page, or null when it does not respond with a 200.
     */
    public function fetch(string $url, ?int $siteId = null): ?string
    {
        try {
            $this->guardUrl($url);

            return $this->body($url, $this->request($siteId)->get($url));
        } catch (Throwable $e) {
            return $this->body($url, $e);
        }
    }

    /**
     * @param  string[]  $urls
     * @return array<string, string|null> The bodies by URL.
     */
    public function fetchAll(array $urls, int $siteId): array
    {
        $refused = array_filter($urls, fn (string $url) => ! $this->guard->allows($url));
        $allowed = array_diff($urls, $refused);

        $responses = Http::pool(
            fn (Pool $pool) => array_map(fn (string $url) => $this->request($siteId, $pool->as($url))->get($url), $allowed),
            concurrency: $this->settings->concurrentRequests,
        );

        foreach ($refused as $url) {
            $responses[$url] = new RuntimeException("LLMify only fetches the sites' own URLs, refused: {$url}");
        }

        return collect($urls)->mapWithKeys(fn (string $url) => [$url => $this->body($url, $responses[$url] ?? null)])->all();
    }

    /**
     * Sends what the site needs to let the request through: a site token
     * while the system is down for maintenance or the site is disabled, and
     * HTTP Basic Auth credentials. The site token is only sent when needed,
     * since Craft appends it to every URL in the response.
     */
    private function request(?int $siteId, ?PendingRequest $request = null): PendingRequest
    {
        $request ??= Http::createPendingRequest();
        $timeout = $this->settings->requestTimeout;

        $request
            ->timeout($timeout)
            ->connectTimeout($timeout)
            ->withOptions(['allow_redirects' => ['on_redirect' => $this->guardRedirect(...)]]);

        if ($siteId !== null && (app()->isDownForMaintenance() || ! Sites::getSiteById($siteId, true)?->getEnabled())) {
            $request->withHeader('X-Craft-Site-Token', Crypt::encrypt("{$siteId}:".time()));
        }

        $username = (string) Env::parse($this->settings->basicAuthUsername);
        if ($username !== '') {
            $request->withBasicAuth($username, (string) Env::parse($this->settings->basicAuthPassword));
        }

        return $request;
    }

    private function guardRedirect(mixed $request, mixed $response, UriInterface $uri): void
    {
        $this->guardUrl((string) $uri);
    }

    private function guardUrl(string $url): void
    {
        if (! $this->guard->allows($url)) {
            throw new RuntimeException("LLMify only fetches the sites' own URLs, refused: {$url}");
        }
    }

    private function body(string $url, mixed $response): ?string
    {
        if ($response instanceof Response && $response->status() === 200) {
            return $response->body();
        }

        if ($response instanceof Response) {
            $hint = match ($response->status()) {
                401 => 'The site requires HTTP Basic Auth. Set the credentials in the LLMify plugin settings.',
                503 => 'The site is offline or unavailable.',
                default => '',
            };
            Log::channel('llmify')->warning(trim("Skipped {$url}: the site responded with HTTP {$response->status()}. {$hint}"));
        } else {
            $message = $response instanceof Throwable ? $response->getMessage() : 'No response.';
            Log::channel('llmify')->warning("Failed fetching {$url}. {$message}");
        }

        return null;
    }
}
