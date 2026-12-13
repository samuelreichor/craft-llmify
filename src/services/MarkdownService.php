<?php

namespace SamuelReichor\Llmify\Services;

use Closure;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Facades\ElementCaches;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\Log;
use SamuelReichor\Llmify\Fields\LlmifySettingsField;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Models\ContentSetting;
use SamuelReichor\Llmify\Models\Page;
use SamuelReichor\Llmify\Models\PluginSettings;
use Throwable;

class MarkdownService
{
    public function __construct(
        private readonly PluginSettings $pluginSettings,
        private readonly SettingsService $settings,
        private readonly ContentGroups $groups,
        private readonly MarkdownCache $cache,
        private readonly MarkdownUrls $urls,
        private readonly PageRenderer $renderer,
        private readonly HtmlToMarkdown $converter,
        private readonly PageMetadata $metadata,
        private readonly FrontMatterService $frontMatter,
        private readonly RequestService $requests,
    ) {}

    /**
     * Converts a full HTML document into markdown, without front matter.
     */
    public function convertHtml(string $html): string
    {
        return $this->converter->convertDocument($html);
    }

    public function getMarkdownByUri(string $uri, int $siteId): string
    {
        $element = $this->groups->findByUri($uri, $siteId);

        return $element ? $this->getPageMarkdown($element) : '';
    }

    public function getPageMarkdown(ElementInterface $element): string
    {
        if (! $this->isServable($element)) {
            return '';
        }

        return $this->cache->remember(MarkdownCache::pageKey($element), fn () => $this->buildPageMarkdown($element));
    }

    public function isServable(ElementInterface $element): bool
    {
        $type = $this->groups->forElement($element);
        $groupId = $type?->groupId($element);

        return $groupId !== null
            && $element->uri !== null
            && $this->isGroupServable($groupId, $element->siteId, $type->elementType())
            && ! self::isExcluded($element);
    }

    public function isGroupServable(int $groupId, int $siteId, string $elementType): bool
    {
        return $this->settings->getGlobalSetting($siteId)->enabled
            && $this->settings->getContentSetting($groupId, $siteId, $elementType)->enabled;
    }

    /**
     * Whether the entry's LLMify Settings field excludes it. Entries without
     * a value are included.
     */
    public static function isExcluded(ElementInterface $element): bool
    {
        $value = LlmifySettingsField::valueFor($element);

        return is_array($value) && array_key_exists('enabled', $value) && empty($value['enabled']);
    }

    /**
     * The content settings of a site whose group is enabled, in their sort order.
     *
     * @return ContentSetting[]
     */
    public function getServableContentSettings(int $siteId): array
    {
        return $this->settings->getContentSettings($siteId)
            ->filter(fn (ContentSetting $setting) => $this->groups->for($setting->elementType)
                && $this->isGroupServable($setting->groupId, $siteId, $setting->elementType))
            ->values()
            ->all();
    }

    /**
     * @return ElementInterface[]
     */
    public function findElements(ContentSetting $setting): array
    {
        return $this->groups->for($setting->elementType)?->query($setting->groupId, $setting->siteId)->all() ?? [];
    }

    /**
     * @return ElementInterface[]
     */
    public function getServableElements(int $siteId): array
    {
        return collect($this->getServableContentSettings($siteId))
            ->flatMap(fn (ContentSetting $setting) => $this->findElements($setting))
            ->filter(fn (ElementInterface $element) => $this->isServable($element))
            ->values()
            ->all();
    }

    /**
     * Caches the markdown of every page of every enabled site.
     *
     * @param  Closure(string $siteName, int $handled, int $total): void|null  $onProgress
     * @return array<string, array{generated: int, total: int}> Per site name.
     */
    public function warmAllSites(?Closure $onProgress = null): array
    {
        $onProgress ??= fn () => null;
        $results = [];

        foreach ($this->settings->getEnabledSiteIds() as $siteId) {
            $siteName = Sites::getSiteById($siteId)->name ?? (string) $siteId;
            $elements = $this->getServableElements($siteId);
            $generated = $this->generate($elements, fn (int $handled, int $total) => $onProgress($siteName, $handled, $total));

            $results[$siteName] = ['generated' => $generated, 'total' => count($elements)];
        }

        return $results;
    }

    /**
     * Site templates can only be rendered reliably in a web request, so the
     * `.md` URLs are requested instead of rendering in-process.
     *
     * @param  ElementInterface[]  $elements  Pages of a single site.
     * @param  Closure(int $handled, int $total): void|null  $onProgress
     * @return int The number of pages that are cached afterwards.
     */
    public function generate(array $elements, ?Closure $onProgress = null): int
    {
        $onProgress ??= fn () => null;
        $total = count($elements);
        $generated = 0;
        $handled = 0;

        if ($this->pluginSettings->headlessMode) {
            foreach ($elements as $element) {
                $generated += (int) ($this->getPageMarkdown($element) !== '');
                $onProgress(++$handled, $total);
            }

            return $generated;
        }

        foreach (array_chunk($elements, 10) as $chunk) {
            $urls = array_map(fn (ElementInterface $element) => $this->urls->forUri($element->uri, $element->siteId), $chunk);
            $bodies = $this->requests->fetchAll($urls, $chunk[0]->siteId);
            $generated += count(array_filter($bodies, fn (?string $body) => $body !== null));
            $onProgress($handled += count($chunk), $total);
        }

        return $generated;
    }

    /**
     * @return array{total: int, cached: int, avgTokens: int, oldestCached: int|null, failures: array<int, array{element: ElementInterface, reason: string, date: int}>}
     */
    public function getCacheStats(int $siteId): array
    {
        $elements = $this->getServableElements($siteId);
        $cached = [];
        $failures = [];

        foreach ($elements as $element) {
            if ($entry = $this->cache->page($element)) {
                $cached[] = $entry;
            } elseif ($failure = $this->cache->failure($element)) {
                $failures[] = ['element' => $element] + $failure;
            }
        }

        $cached = collect($cached);

        return [
            'total' => count($elements),
            'cached' => $cached->count(),
            'avgTokens' => (int) round($cached->avg(fn (array $entry) => self::estimateTokens($entry['value'])) ?? 0),
            'oldestCached' => $cached->min('dateCached'),
            'failures' => $failures,
        ];
    }

    public static function estimateTokens(string $markdown): int
    {
        return (int) ceil(mb_strlen($markdown) / 4);
    }

    private function buildPageMarkdown(ElementInterface $element): string
    {
        // The element itself was loaded before the cache info got collected.
        ElementCaches::collectCacheInfoForElement($element);

        try {
            $markdown = $this->pluginSettings->headlessMode ? $this->fetchMarkdown($element) : $this->renderMarkdown($element);
        } catch (Throwable $e) {
            $this->cache->rememberFailure($element, $e->getMessage());
            throw $e;
        }

        if ($markdown === null) {
            return '';
        }

        $page = new Page(
            title: $this->metadata->title($element),
            description: $this->metadata->description($element),
            uri: (string) $element->uri,
            url: (string) $element->getUrl(),
        );

        $markdown = $this->frontMatter->prepend($markdown, $page, $element);

        if (trim($markdown) === '') {
            $this->cache->rememberFailure($element, 'The markdown is empty. The {% llmify %} blocks contain nothing that converts to markdown.');

            return '';
        }

        $this->cache->forgetFailure($element);

        return $markdown;
    }

    private function renderMarkdown(ElementInterface $element): ?string
    {
        $route = $this->renderer->templateRoute($element);

        if ($route === null) {
            Log::channel('llmify')->warning("No template to render markdown for element {$element->id} in site {$element->siteId}.");
            $this->cache->rememberFailure($element, 'The page is not rendered by a template.');

            return null;
        }

        $html = $this->renderer->render($element, ...$route);

        if ($html === '') {
            $this->cache->rememberFailure($element, 'The template has no {% llmify %} blocks, or they are empty.');

            return null;
        }

        return $this->converter->convert($html);
    }

    private function fetchMarkdown(ElementInterface $element): ?string
    {
        $url = $element->getUrl();

        if (! $url) {
            return null;
        }

        $html = $this->requests->fetch($url);

        if ($html === null) {
            $this->cache->rememberFailure($element, 'The front end did not respond with a 200. See the LLMify log.');

            return null;
        }

        return $this->converter->convertDocument($html);
    }
}
