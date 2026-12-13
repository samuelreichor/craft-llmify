<?php

namespace SamuelReichor\Llmify\Http\Middleware;

use Closure;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use SamuelReichor\Llmify\Models\PluginSettings;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the headless API, which is only available in headless mode. When an
 * API token is configured, requests must send it in the `X-Llmify-Token`
 * header. The `site` parameter (handle or ID) selects the site, since a
 * front end on another domain calls the API.
 */
class EnsureHeadlessApiAccess
{
    public const TOKEN_HEADER = 'X-Llmify-Token';

    public function __construct(
        private readonly PluginSettings $settings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->settings->headlessMode, 403, 'The LLMify API is only available in headless mode.');

        $token = trim((string) Env::parse($this->settings->apiToken));
        abort_unless($token === '' || hash_equals($token, (string) $request->header(self::TOKEN_HEADER, '')), 403, 'Invalid or missing LLMify API token.');

        $site = $request->input('site');
        $resolved = null;

        if ($site !== null) {
            $resolved = is_numeric($site) ? Sites::getSiteById((int) $site) : Sites::getSiteByHandle((string) $site);
            abort_if($resolved === null, 400, "Unknown site: {$site}");
        }

        Sites::setCurrentSite($resolved ?? Sites::getPrimarySite());

        return $next($request);
    }
}
