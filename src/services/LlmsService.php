<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Support\Facades\Sites;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Integrations\Seomatic;
use SamuelReichor\Llmify\Models\ContentSetting;
use SamuelReichor\Llmify\Models\GlobalSetting;
use SamuelReichor\Llmify\Models\PluginSettings;
use SamuelReichor\Llmify\Support\ObjectTemplate;

/**
 * Builds the llms.txt of a site.
 */
class LlmsService
{
    public function __construct(
        private readonly PluginSettings $pluginSettings,
        private readonly SettingsService $settings,
        private readonly ContentGroups $groups,
        private readonly MarkdownService $markdown,
        private readonly MarkdownCache $cache,
        private readonly MarkdownUrls $urls,
        private readonly PageMetadata $metadata,
    ) {}

    public function getLlmsTxtContent(int $siteId): string
    {
        $globalSetting = $this->settings->getGlobalSetting($siteId);

        if (! $globalSetting->servesLlmsTxt()) {
            return '';
        }

        return $this->cache->remember([MarkdownCache::TAG, 'llms-txt', $siteId], fn () => implode('', [
            $this->intro($globalSetting),
            ...array_map(fn (ContentSetting $setting) => $this->section($setting), $this->markdown->getServableContentSettings($siteId)),
            $this->socialLinks($globalSetting),
            $this->notes($globalSetting),
        ]));
    }

    private function intro(GlobalSetting $globalSetting): string
    {
        $site = Sites::getSiteById($globalSetting->siteId);
        $title = ObjectTemplate::render($globalSetting->llmTitle, $site);
        $description = ObjectTemplate::render($globalSetting->llmDescription, $site);

        return ($title ? "# {$title}\n\n" : '').($description ? "> {$description}\n\n" : '');
    }

    private function section(ContentSetting $setting): string
    {
        $elements = $this->markdown->findElements($setting);

        if ($elements === []) {
            return '';
        }

        $links = '';

        foreach ($elements as $element) {
            if ($element->uri === null || MarkdownService::isExcluded($element)) {
                continue;
            }

            $title = $this->metadata->title($element);
            $url = $this->pluginSettings->isRealUrlLlm ? $element->getUrl() : $this->urls->forUri($element->uri, $element->siteId);

            if ($title === '' || ! $url) {
                continue;
            }

            $description = $this->metadata->description($element);
            $links .= "- [{$title}]({$url})".($description !== '' ? ": {$description}" : '')."\n";
        }

        $context = $this->groups->for($setting->elementType)?->group($setting->groupId) ?? Sites::getSiteById($setting->siteId);
        $title = ObjectTemplate::render($setting->llmSectionTitle, $context);
        $description = ObjectTemplate::render($setting->llmSectionDescription, $context);

        return ($title ? "\n## {$title}\n\n" : '').($description ? "{$description}\n\n" : '').$links;
    }

    /**
     * While no custom links are stored, SEOmatic's "Same As URLs" are used.
     */
    private function socialLinks(GlobalSetting $globalSetting): string
    {
        if (! $globalSetting->includeSocialLinks) {
            return '';
        }

        $links = collect($globalSetting->socialLinks ?: Seomatic::socialLinks($globalSetting->siteId))
            ->map(fn (array $link) => [trim($link['siteName']), trim($link['url'])])
            ->filter(fn (array $link) => $link[0] !== '' && $link[1] !== '')
            ->map(fn (array $link) => "- [{$link[0]}]({$link[1]})\n");

        return $links->isEmpty() ? '' : "\n## Social\n\n".$links->implode('');
    }

    private function notes(GlobalSetting $globalSetting): string
    {
        $note = ObjectTemplate::render($globalSetting->llmNote, Sites::getSiteById($globalSetting->siteId));

        return $note ? "\n## Notes\n\n{$note}" : '';
    }
}
