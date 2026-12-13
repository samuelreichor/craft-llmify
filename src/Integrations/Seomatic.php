<?php

namespace SamuelReichor\Llmify\Integrations;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Facades\Plugins;
use Illuminate\Support\Facades\Log;
use nystudio107\seomatic\Seomatic as SeomaticPlugin;
use Throwable;

class Seomatic
{
    public static function installed(): bool
    {
        return class_exists(SeomaticPlugin::class) && (bool) Plugins::getPlugin('seomatic')?->isInstalled;
    }

    /**
     * SEOmatic's "Same As URLs" of a site, without the rows lacking a URL.
     *
     * @return array<int, array{siteName: string, url: string}>
     */
    public static function socialLinks(int $siteId): array
    {
        if (! self::installed()) {
            return [];
        }

        try {
            $sameAsLinks = SeomaticPlugin::$plugin->metaBundles->getGlobalMetaBundle($siteId)?->metaSiteVars->sameAsLinks;
        } catch (Throwable $e) {
            Log::channel('llmify')->warning('Could not load SEOmatic sameAs links: '.$e->getMessage());

            return [];
        }

        // SEOmatic stores an empty string when the table has no rows.
        return collect(is_array($sameAsLinks) ? $sameAsLinks : [])
            ->filter(fn ($link) => is_array($link))
            ->map(fn (array $link) => [
                'siteName' => trim((string) ($link['siteName'] ?? '')),
                'url' => trim((string) ($link['url'] ?? '')),
            ])
            ->filter(fn (array $link) => $link['url'] !== '')
            ->values()
            ->all();
    }

    /**
     * The parsed `seoTitle` or `seoDescription` SEOmatic renders for the page
     * of an element.
     */
    public static function value(ElementInterface $element, string $key): string
    {
        if (! self::installed() || $element->uri === null) {
            return '';
        }

        // SEOmatic only loads the meta of a page it renders when both are
        // unset, so they must not stay changed for the rest of the request.
        $previewing = SeomaticPlugin::$previewingMetaContainers;
        $variable = SeomaticPlugin::$seomaticVariable;

        try {
            SeomaticPlugin::$previewingMetaContainers = false;
            SeomaticPlugin::$plugin->metaContainers->previewMetaContainers($element->uri, (int) $element->siteId, true, true, $element);
            SeomaticPlugin::$plugin->metaContainers->parseGlobalVars();

            return strip_tags(SeomaticPlugin::$seomaticVariable?->meta?->parsedValue($key) ?? '');
        } finally {
            SeomaticPlugin::$previewingMetaContainers = $previewing;
            SeomaticPlugin::$seomaticVariable = $variable;
        }
    }
}
