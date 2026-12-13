<?php

namespace SamuelReichor\Llmify\Listeners;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Events\SectionDeleted;
use CraftCms\Cms\Section\Events\SectionSaved;
use CraftCms\Cms\Site\Events\SiteDeleted;
use CraftCms\Cms\Site\Events\SiteSaved;
use SamuelReichor\Llmify\Services\SettingsService;

/**
 * Keeps a content setting for every section and site with URLs, and a site
 * setting for every site.
 */
class SyncSectionSettings
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function subscribe(): array
    {
        return [
            SectionSaved::class => 'sectionSaved',
            SectionDeleted::class => 'sectionDeleted',
            SiteSaved::class => 'siteSaved',
            SiteDeleted::class => 'siteDeleted',
        ];
    }

    public function sectionSaved(SectionSaved $event): void
    {
        foreach ($event->section->getSiteSettings() as $siteId => $siteSetting) {
            if ($siteSetting->hasUrls) {
                $this->settings->ensureContentSetting($event->section->id, $siteId, Entry::class);
            }
        }
    }

    public function sectionDeleted(SectionDeleted $event): void
    {
        foreach ($event->section->getSiteIds() as $siteId) {
            $this->settings->deleteContentSetting($event->section->id, $siteId, Entry::class);
        }
    }

    public function siteSaved(SiteSaved $event): void
    {
        $this->settings->ensureGlobalSetting($event->site->id);
    }

    public function siteDeleted(SiteDeleted $event): void
    {
        $this->settings->deleteGlobalSetting($event->site->id);
    }
}
