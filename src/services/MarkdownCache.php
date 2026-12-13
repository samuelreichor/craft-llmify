<?php

namespace SamuelReichor\Llmify\Services;

use Closure;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Facades\ElementCaches;
use CraftCms\DependencyAwareCache\Dependency\TagDependency;
use CraftCms\DependencyAwareCache\Facades\DependencyCache;
use SamuelReichor\Llmify\Models\PluginSettings;

class MarkdownCache
{
    public const TAG = 'llmify';

    public function __construct(
        private readonly PluginSettings $settings,
    ) {}

    public static function flush(): void
    {
        TagDependency::invalidate(self::TAG);
    }

    /**
     * Previews may show unpublished content, and Craft appends tokens and site
     * tokens to every URL, so such markdown must never be cached.
     */
    public static function bypassed(): bool
    {
        if (app()->runningInConsole()) {
            return false;
        }

        $request = request();

        return $request->isPreview() || $request->getToken() !== null || $request->siteToken() !== null;
    }

    /**
     * Returns the cached result for `$key`, or runs `$callback` and caches its
     * result. The entry depends on every element queried inside the callback,
     * and expires after the `cacheDuration` setting, or earlier when a queried
     * element gets published or expires. Empty results are never cached.
     */
    public function remember(array $key, Closure $callback): string
    {
        if (self::bypassed()) {
            return $callback();
        }

        if ($cached = $this->get($key)) {
            return $cached['value'];
        }

        ElementCaches::startCollectingCacheInfo();
        $result = $callback();
        [$dependency, $duration] = ElementCaches::stopCollectingCacheInfo();

        if ($result !== '') {
            $this->put($key, ['value' => $result, 'dateCached' => time()], $dependency, $duration);
        }

        return $result;
    }

    /**
     * @return array{value: string, dateCached: int}|null
     */
    public function get(array $key): ?array
    {
        $cached = DependencyCache::get(self::key($key));

        return is_array($cached) && isset($cached['value'], $cached['dateCached']) ? $cached : null;
    }

    /**
     * @return array{value: string, dateCached: int}|null
     */
    public function page(ElementInterface $element): ?array
    {
        return $this->get(self::pageKey($element));
    }

    /**
     * @return array{reason: string, date: int}|null
     *
     * @phpstan-impure
     */
    public function failure(ElementInterface $element): ?array
    {
        $failure = DependencyCache::get(self::key(self::failureKey($element)));

        return is_array($failure) ? $failure : null;
    }

    /**
     * Remembers why the markdown of a page could not be generated, until the
     * page changes or the cache expires.
     */
    public function rememberFailure(ElementInterface $element, string $reason): void
    {
        if (self::bypassed()) {
            return;
        }

        ElementCaches::startCollectingCacheInfo();
        ElementCaches::collectCacheInfoForElement($element);
        [$dependency] = ElementCaches::stopCollectingCacheInfo();

        $this->put(self::failureKey($element), ['reason' => $reason, 'date' => time()], $dependency);
    }

    public function forgetPage(ElementInterface $element): void
    {
        DependencyCache::forget(self::key(self::pageKey($element)));
    }

    public function forgetFailure(ElementInterface $element): void
    {
        DependencyCache::forget(self::key(self::failureKey($element)));
    }

    public static function pageKey(ElementInterface $element): array
    {
        return [self::TAG, 'page', $element->id, $element->siteId];
    }

    private static function failureKey(ElementInterface $element): array
    {
        return [self::TAG, 'page-failure', $element->id, $element->siteId];
    }

    private static function key(array $parts): string
    {
        return implode(':', $parts);
    }

    private function put(array $key, array $value, ?TagDependency $dependency, ?int $duration = null): void
    {
        $dependency ??= new TagDependency;
        $dependency->tags[] = self::TAG;

        $maxDuration = $this->settings->cacheDuration;
        if ($duration === null || ($maxDuration > 0 && $maxDuration < $duration)) {
            $duration = $maxDuration;
        }

        DependencyCache::put(self::key($key), $value, $duration > 0 ? $duration : null, $dependency);
    }
}
