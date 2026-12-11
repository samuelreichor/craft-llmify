<?php

namespace samuelreichor\llmify\services;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Support\Facades\ElementCaches;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use CraftCms\DependencyAwareCache\Dependency\TagDependency;
use CraftCms\DependencyAwareCache\Facades\DependencyCache;
use Illuminate\Support\Facades\Log;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\fields\LlmifySettingsField;
use samuelreichor\llmify\Llmify;
use function CraftCms\Cms\renderObjectTemplate;

class HelperService
{
    public function getCurrentCpSiteId(): ?int
    {
        $site = null;
        $siteHandle = app()->runningInConsole() ? null : request()->query('site');

        if (is_string($siteHandle) && $siteHandle !== '') {
            $site = Sites::getSiteByHandle($siteHandle);
        }

        return ($site ?? Sites::getCurrentSite())->id;
    }

    /**
     * Checks if a plugin is installed
     *
     * @param string $pluginHandle
     * @return bool
     */
    public static function isPluginInstalledAndEnabled(string $pluginHandle): bool
    {
        return Plugins::getPlugin($pluginHandle)?->isInstalled ?? false;
    }

    /**
     * Previews may show unpublished content, and Craft appends tokens and site
     * tokens to every URL, so such markdown must never be cached.
     */
    public static function isUncacheableRequest(): bool
    {
        if (app()->runningInConsole()) {
            return false;
        }

        $request = request();

        return $request->isPreview() || $request->getToken() !== null || $request->siteToken() !== null;
    }

    /**
     * Returns the cached result for `$key`, or runs `$callback` and caches its
     * result. Craft collects the cache tags of every element queried inside the
     * callback, so the entry is invalidated as soon as one of them changes. It
     * also expires after the `cacheDuration` setting, or earlier when a queried
     * element gets published or expires. Previews and empty results are never
     * cached.
     */
    public static function cached(array $key, callable $callback): string
    {
        if (self::isUncacheableRequest()) {
            return $callback();
        }

        $cached = self::getCached($key);

        if ($cached !== null) {
            return $cached['value'];
        }

        ElementCaches::startCollectingCacheInfo();
        $result = $callback();
        [$dependency, $duration] = ElementCaches::stopCollectingCacheInfo();

        $dependency ??= new TagDependency();
        $dependency->tags[] = Constants::CACHE_TAG;

        $maxDuration = Llmify::getInstance()->getSettings()->cacheDuration;
        if ($duration === null || ($maxDuration > 0 && $maxDuration < $duration)) {
            $duration = $maxDuration;
        }

        if ($result !== '') {
            DependencyCache::put(self::cacheKey($key), [
                'value' => $result,
                'dateCached' => time(),
            ], $duration > 0 ? $duration : null, $dependency);
        }

        return $result;
    }

    /**
     * @return array{value: string, dateCached: int}|null
     */
    public static function getCached(array $key): ?array
    {
        $cached = DependencyCache::get(self::cacheKey($key));

        return is_array($cached) && isset($cached['value'], $cached['dateCached']) ? $cached : null;
    }

    public static function cacheKey(array $key): string
    {
        return implode(':', $key);
    }

    public static function invalidateCaches(): void
    {
        TagDependency::invalidate(Constants::CACHE_TAG);
    }

    /**
     * Checks if Craft Commerce is installed and enabled
     */
    public static function isCommerceInstalled(): bool
    {
        return self::isPluginInstalledAndEnabled('commerce');
    }

    /**
     * Returns SEOmatic's "Same As URLs" for a site as rows of
     * `['siteName' => ..., 'url' => ...]`, skipping entries without a URL.
     * Empty array when SEOmatic is not installed.
     */
    public static function getSeomaticSocialLinks(int $siteId): array
    {
        if (!self::isPluginInstalledAndEnabled('seomatic')) {
            return [];
        }

        $sameAsLinks = [];
        try {
            $metaBundle = \nystudio107\seomatic\Seomatic::$plugin->metaBundles->getGlobalMetaBundle($siteId);
            $sameAsLinks = $metaBundle?->metaSiteVars->sameAsLinks ?? [];
        } catch (\Throwable $e) {
            Log::channel('llmify')->warning('Could not load SEOmatic sameAs links: ' . $e->getMessage());
        }

        // SEOmatic stores an empty string when the "Same As URLs" table has no rows.
        if (!is_array($sameAsLinks)) {
            $sameAsLinks = [];
        }

        $links = [];
        foreach ($sameAsLinks as $link) {
            if (!is_array($link)) {
                continue;
            }

            $siteName = trim((string)($link['siteName'] ?? ''));
            $url = trim((string)($link['url'] ?? ''));

            if ($url === '') {
                continue;
            }

            $links[] = ['siteName' => $siteName, 'url' => $url];
        }

        return $links;
    }

    /**
     * Normalizes posted social links rows. Returns an empty array when the
     * rows still match SEOmatic's "Same As URLs" preset, so the table keeps
     * following SEOmatic until the user actually changes something.
     */
    public static function normalizeSocialLinks(mixed $rows, int $siteId): array
    {
        if (!is_array($rows)) {
            $rows = [];
        }

        $links = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $siteName = trim($row['siteName'] ?? '');
            $url = trim($row['url'] ?? '');

            if ($siteName === '' && $url === '') {
                continue;
            }

            $links[] = ['siteName' => $siteName, 'url' => $url];
        }

        if ($links === self::getSeomaticSocialLinks($siteId)) {
            return [];
        }

        return $links;
    }

    public static function isEntryOrProduct(ElementInterface $element): bool
    {
        return $element instanceof Entry
            || (self::isCommerceInstalled() && $element instanceof \craft\commerce\elements\Product);
    }

    /**
     * Get the groupId for an element (sectionId for entries, productTypeId for products)
     */
    public static function getGroupIdForElement(ElementInterface $element): ?int
    {
        if ($element instanceof Entry) {
            return $element->sectionId;
        }

        if (self::isCommerceInstalled() && $element instanceof \craft\commerce\elements\Product) {
            return $element->typeId;
        }

        return null;
    }

    /**
     * Get the element type class for an element, as content settings store it.
     */
    public static function getElementTypeForElement(ElementInterface $element): string
    {
        return $element instanceof Entry ? Entry::class : $element::class;
    }

    /**
     * Whether the group (section or product type) referenced by a content setting
     * still has URLs in the given site. Returns false if the group was deleted
     * or no longer has URLs in that site, in which case its content settings
     * should be hidden from the CP, but the DB row is kept.
     */
    public static function groupHasUrlsInSite(int $groupId, int $siteId, string $elementType): bool
    {
        if ($elementType === Entry::class) {
            $section = Sections::getSectionById($groupId);
            return ($section?->getSiteSettings()[$siteId] ?? null)?->hasUrls ?? false;
        }

        if (self::isCommerceInstalled() && $elementType === \craft\commerce\elements\Product::class) {
            $productType = \craft\commerce\Plugin::getInstance()->getProductTypes()->getProductTypeById($groupId);
            return ($productType?->getSiteSettings()[$siteId] ?? null)?->hasUrls ?? false;
        }

        return false;
    }

    public function getFieldOfTypeFromElement(ElementInterface $element, string $fieldClass): ?FieldInterface
    {
        $layout = $element->getFieldLayout();

        if (!$layout) {
            return null;
        }

        $fields = $layout->getCustomFields();
        foreach ($fields as $field) {
            if ($field instanceof $fieldClass) {
                return $field;
            }
        }

        return null;
    }

    public static function isMarkdownCreationEnabled(): bool
    {
        return Llmify::getInstance()->getSettings()->isEnabled;
    }

    /**
     * Hosts and ports of every site's Base URL, the only URLs the plugin's
     * HTTP client may request.
     *
     * @return array<string, int[]> Ports per lowercase host.
     */
    public static function getAllowedSiteHosts(): array
    {
        $allowed = [];

        foreach (Sites::getAllSites() as $site) {
            $baseUrl = $site->getBaseUrl();
            if ($baseUrl === null) {
                continue;
            }

            $host = parse_url($baseUrl, PHP_URL_HOST);
            if (!is_string($host) || $host === '') {
                continue;
            }

            $scheme = parse_url($baseUrl, PHP_URL_SCHEME);
            $port = parse_url($baseUrl, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80);

            $allowed[strtolower($host)][] = (int)$port;
        }

        return $allowed;
    }

    /**
     * Whether the URL uses http(s) and targets one of the sites' Base URL
     * hosts on an allowed port.
     */
    public static function isAllowedSiteUrl(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (!in_array($scheme, ['http', 'https'], true) || !is_string($host) || $host === '') {
            return false;
        }

        $allowedPorts = self::getAllowedSiteHosts()[strtolower($host)] ?? null;
        if ($allowedPorts === null) {
            return false;
        }

        $port = (int)(parse_url($url, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80));

        return in_array($port, $allowedPorts, true);
    }

    /**
     * Check if an element is excluded from LLMify via the LlmifySettingsField.
     */
    public static function isElementExcluded(ElementInterface $element): bool
    {
        $field = Llmify::getInstance()->helper->getFieldOfTypeFromElement($element, LlmifySettingsField::class);
        if (!$field) {
            return false;
        }

        $fieldData = $element->getFieldValue($field->handle);
        if (!is_array($fieldData)) {
            return false;
        }

        // Lightswitch stores '1' when on, '' when off
        // Default to enabled (not excluded) when the key doesn't exist
        if (!array_key_exists('enabled', $fieldData)) {
            return false;
        }

        return empty($fieldData['enabled']);
    }

    /**
     * Render a user-supplied string as a Twig object template. Supports the
     * shorthand `{name}` syntax that Craft uses for URI/title formats and
     * Generated Fields. Plain strings without `{` skip Twig but still pass
     * through the strip/trim sanitisation when `$stripTags` is true.
     *
     * Failures are logged and the original template is returned so a broken
     * snippet in a CP setting can never crash the public llms.txt output.
     */
    public static function renderTwig(?string $template, mixed $object = null, bool $stripTags = true): string
    {
        if ($template === null || $template === '') {
            return '';
        }

        if (!str_contains($template, '{')) {
            return $stripTags ? trim(strip_tags($template)) : $template;
        }

        try {
            $rendered = renderObjectTemplate($template, $object ?? new \stdClass());
        } catch (\Throwable $e) {
            Log::channel('llmify')->warning('LLMify Twig render failed: ' . $e->getMessage());
            $rendered = $template;
        }

        return $stripTags ? trim(strip_tags($rendered)) : $rendered;
    }

    public static function getMarkdownUrl(string $uri, ?int $siteId = null): string
    {
        // The llms.txt spec expects URLs without a file name to use `index.md`.
        if ($uri === Element::HOMEPAGE_URI) {
            $uri = 'index';
        }

        $mdPrefix = Llmify::getInstance()->getSettings()->markdownUrlPrefix;
        if ($mdPrefix !== '') {
            return Url::siteUrl("{$mdPrefix}/{$uri}.md", null, null, $siteId);
        }

        return Url::siteUrl("{$uri}.md", null, null, $siteId);
    }

    /**
     * Path-only counterpart to `getMarkdownUrl()` — returns `/raw/news/news-1-2.md`
     * rather than an absolute URL. Useful for consumers (e.g. analytics) that
     * key off paths and don't want to re-parse a site URL.
     */
    public static function getMarkdownPath(string $uri, ?int $siteId = null): string
    {
        return (string)parse_url(self::getMarkdownUrl($uri, $siteId), PHP_URL_PATH);
    }

    /**
     * URL of the llms.txt file covering the given site, or null when the file
     * is disabled for that site. Used for `rel="describedby"` discovery links.
     */
    public static function getLlmsTxtUrl(int $siteId): ?string
    {
        $globalSettings = Llmify::getInstance()->settings->getGlobalSetting($siteId);
        if (!$globalSettings->isEnabled() || !$globalSettings->enableLlmsTxt) {
            return null;
        }

        return Url::siteUrl('llms.txt', null, null, $siteId);
    }
}
