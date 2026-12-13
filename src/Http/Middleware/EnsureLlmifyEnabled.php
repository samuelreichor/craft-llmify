<?php

namespace SamuelReichor\Llmify\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use SamuelReichor\Llmify\Models\PluginSettings;
use Symfony\Component\HttpFoundation\Response;

/**
 * 404s while LLMify, or the feature named by the parameter, is turned off.
 */
class EnsureLlmifyEnabled
{
    public function __construct(
        private readonly PluginSettings $settings,
    ) {}

    public function handle(Request $request, Closure $next, ?string $feature = null): Response
    {
        abort_unless($this->settings->isEnabled, 404);
        abort_if($feature === 'webMcp' && ! $this->settings->enableWebMcp, 404, 'WebMCP support is not enabled.');

        return $next($request);
    }
}
