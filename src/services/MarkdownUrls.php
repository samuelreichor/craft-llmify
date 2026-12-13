<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Support\Url;
use SamuelReichor\Llmify\Models\PluginSettings;

class MarkdownUrls
{
    public function __construct(
        private readonly PluginSettings $settings,
        private readonly SettingsService $siteSettings,
    ) {}

    public function forUri(string $uri, ?int $siteId = null): string
    {
        // The llms.txt spec expects URLs without a file name to use `index.md`.
        if ($uri === Element::HOMEPAGE_URI) {
            $uri = 'index';
        }

        $prefix = $this->settings->markdownUrlPrefix;

        return Url::siteUrl($prefix !== '' ? "{$prefix}/{$uri}.md" : "{$uri}.md", null, null, $siteId);
    }

    /**
     * The path of `forUri()`, e.g. `/raw/news/news-1-2.md`.
     */
    public function pathForUri(string $uri, ?int $siteId = null): string
    {
        return (string) parse_url($this->forUri($uri, $siteId), PHP_URL_PATH);
    }

    /**
     * The element URI a requested `.md` path stands for, or null when the path
     * lacks the markdown URL prefix.
     */
    public function uriFromPath(string $path): ?string
    {
        $prefix = $this->settings->markdownUrlPrefix;

        if ($prefix !== '') {
            if (! str_starts_with($path, "{$prefix}/")) {
                return null;
            }

            $path = substr($path, strlen($prefix) + 1);
        }

        $uri = substr($path, 0, -3);

        return $uri === 'index' ? Element::HOMEPAGE_URI : $uri;
    }

    /**
     * The llms.txt of the site, or null when the site does not serve one.
     */
    public function llmsTxt(int $siteId): ?string
    {
        if (! $this->siteSettings->getGlobalSetting($siteId)->servesLlmsTxt()) {
            return null;
        }

        return Url::siteUrl('llms.txt', null, null, $siteId);
    }
}
