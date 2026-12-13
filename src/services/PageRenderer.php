<?php

namespace SamuelReichor\Llmify\Services;

use Closure;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Http\ResponseHeaders;
use CraftCms\Cms\Route\MatchedElement;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Facade;

use function CraftCms\Cms\craftAuth;

/**
 * Renders the template of a page and collects what its `{% llmify %}` tags
 * capture.
 */
class PageRenderer
{
    /**
     * True while the route of an element is resolved for rendering its
     * markdown, so auto-serve does not reroute that lookup to itself.
     */
    public bool $isResolvingRoute = false;

    /**
     * True while a page template renders for its markdown, so the tags meant
     * for the HTML page are not registered.
     */
    public bool $isRendering = false;

    private array $blocks = [];

    private array $excludedBlocks = [];

    /**
     * The instance the `{% llmify %}` tags of compiled templates report to.
     */
    public static function current(): self
    {
        return app(self::class);
    }

    public function capture(string $html): void
    {
        if ($this->isRendering) {
            $this->blocks[] = $html;
        }
    }

    public function exclude(string $html): void
    {
        if ($this->isRendering) {
            $this->excludedBlocks[] = $html;
        }
    }

    public function originalRoute(ElementInterface $element): mixed
    {
        $this->isResolvingRoute = true;

        try {
            return $element->getRoute();
        } finally {
            $this->isResolvingRoute = false;
        }
    }

    /**
     * The template the element's route renders, or null when the page is not
     * rendered by a template.
     *
     * @param  mixed  $route  The element's original route, when already resolved.
     * @return array{0: string, 1: array}|null The template and its variables.
     */
    public function templateRoute(ElementInterface $element, mixed $route = null): ?array
    {
        $route ??= $this->originalRoute($element);

        if (is_string($route)) {
            $route = [$route, []];
        }

        $template = is_array($route) && ($route[0] ?? null) === 'templates/render' ? ($route[1]['template'] ?? null) : null;

        return is_string($template) && $template !== '' ? [$template, $route[1]['variables'] ?? []] : null;
    }

    /**
     * Renders the page template of the element and returns the HTML of its
     * `{% llmify %}` tags, without the `{% excludeLlmify %}` parts.
     */
    public function render(ElementInterface $element, string $template, array $variables): string
    {
        $this->blocks = $this->excludedBlocks = [];
        $restore = $this->isolate($element, ['templates/render', ['template' => $template, 'variables' => $variables]]);
        $this->isRendering = true;

        try {
            Template::renderPageTemplate($template, $variables, TemplateMode::Site);

            return str_replace($this->excludedBlocks, '', implode('', $this->blocks));
        } finally {
            $this->isRendering = false;
            $this->blocks = $this->excludedBlocks = [];
            $restore();
        }
    }

    /**
     * The cached markdown is shared by every visitor and every route that
     * serves it, so the template must see the public page: its own URL
     * instead of the .md, WebMCP or API path, no logged-in user, and none of
     * the visitor's query, cookies or headers. Headers and cookies the
     * template queues (e.g. SEOmatic's) must not leak into this response.
     *
     * @return Closure Restores the original state.
     */
    private function isolate(ElementInterface $element, array $route): Closure
    {
        $app = app();
        $originalRequest = $app->make('request');
        $originalSite = Sites::getCurrentSite();
        $originalMatched = $app->make(MatchedElement::class);
        $originalHeaders = $app->make(ResponseHeaders::class);
        $originalCookies = Cookie::getQueuedCookies();

        $request = MarkdownCache::bypassed() ? $originalRequest : $this->pageRequest($element, $originalRequest);

        self::swapInstance('request', $request);
        self::swapInstance(MatchedElement::class, new MatchedElement);
        self::swapInstance(ResponseHeaders::class, new ResponseHeaders);
        Sites::setCurrentSite($element->getSite());
        MatchedElement::set($element, $route);

        $guard = craftAuth();
        $guardState = $guard instanceof SessionGuard ? self::swapGuardState($guard, ['user' => null, 'loggedOut' => true]) : [];

        return function () use ($originalRequest, $originalSite, $originalMatched, $originalHeaders, $originalCookies, $guard, $guardState) {
            if ($guard instanceof SessionGuard) {
                self::swapGuardState($guard, $guardState);
            }

            Cookie::flushQueuedCookies();
            foreach ($originalCookies as $cookie) {
                Cookie::queue($cookie);
            }

            Sites::setCurrentSite($originalSite);
            self::swapInstance(ResponseHeaders::class, $originalHeaders);
            self::swapInstance(MatchedElement::class, $originalMatched);
            self::swapInstance('request', $originalRequest);
        };
    }

    /**
     * Previews and tokens are read from the query, so only requests whose
     * markdown gets cached are isolated. The session is kept, or a
     * csrfInput() in the template would replace the visitor's token.
     */
    private function pageRequest(ElementInterface $element, Request $original): Request
    {
        $basePath = trim((string) parse_url((string) $element->getSite()->getBaseUrl(), PHP_URL_PATH), '/');
        $scriptFilename = (string) $original->server->get('SCRIPT_FILENAME') ?: 'index.php';

        $request = Request::create(strtok((string) $element->getUrl(), '?'), 'GET', server: [
            ...array_intersect_key($original->server->all(), array_flip(['SCRIPT_FILENAME', 'DOCUMENT_ROOT', 'SERVER_SOFTWARE'])),
            'SCRIPT_NAME' => ($basePath !== '' ? "/$basePath" : '').'/'.basename($scriptFilename),
            'HTTP_ACCEPT' => 'text/html',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; LLMify)',
        ]);

        if ($original->hasSession()) {
            $request->setLaravelSession($original->session());
        }

        $request->setUserResolver(fn () => null);
        $request->setRouteResolver($original->getRouteResolver());

        return $request;
    }

    private static function swapInstance(string $abstract, object $instance): void
    {
        app()->instance($abstract, $instance);
        Facade::clearResolvedInstance($abstract);
    }

    /**
     * The guard has no public way to log out for a moment without touching
     * the session, so its state is swapped directly.
     *
     * @return array The previous values, to swap them back.
     */
    private static function swapGuardState(SessionGuard $guard, array $values): array
    {
        return (function (array $values): array {
            $previous = [];
            foreach ($values as $name => $value) {
                $previous[$name] = $this->$name;
                $this->$name = $value;
            }

            return $previous;
        })->call($guard, $values);
    }
}
