<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Models\ContentSetting;
use SamuelReichor\Llmify\Models\GlobalSetting;

/**
 * Site and content settings, loaded once per site and request.
 */
class SettingsService
{
    /**
     * @var array<int, Collection<string, ContentSetting>>
     */
    private array $contentSettings = [];

    /**
     * @var array<int, GlobalSetting>
     */
    private array $globalSettings = [];

    public function __construct(
        private readonly ContentGroups $groups,
    ) {}

    public function getContentSetting(int $groupId, int $siteId, string $elementType = Entry::class): ContentSetting
    {
        $key = self::key($groupId, $elementType);
        $settings = $this->getContentSettings($siteId);

        if (! $settings->has($key)) {
            $settings->put($key, ContentSetting::firstOrCreate([
                'groupId' => $groupId,
                'siteId' => $siteId,
                'elementType' => $elementType,
            ]));
        }

        return $settings->get($key);
    }

    /**
     * @return Collection<string, ContentSetting> In their sort order.
     */
    public function getContentSettings(int $siteId): Collection
    {
        return $this->contentSettings[$siteId] ??= ContentSetting::where('siteId', $siteId)
            ->orderBy('sortOrder')
            ->orderBy('id')
            ->get()
            ->keyBy(fn (ContentSetting $setting) => self::key($setting->groupId, $setting->elementType));
    }

    public function ensureContentSetting(int $groupId, int $siteId, string $elementType = Entry::class): void
    {
        $this->getContentSetting($groupId, $siteId, $elementType);
    }

    public function deleteContentSetting(int $groupId, int $siteId, string $elementType = Entry::class): void
    {
        ContentSetting::where(['groupId' => $groupId, 'siteId' => $siteId, 'elementType' => $elementType])->delete();
        unset($this->contentSettings[$siteId]);
    }

    /**
     * Creates the content settings of every group that has URLs in a site.
     */
    public function ensureAllContentSettings(): void
    {
        $siteIds = Sites::getAllSiteIds();

        foreach ($this->groups->all() as $type) {
            foreach ($type->groupIds() as $groupId) {
                foreach ($siteIds as $siteId) {
                    if ($type->hasUrlsInSite($groupId, $siteId)) {
                        $this->ensureContentSetting($groupId, $siteId, $type->elementType());
                    }
                }
            }
        }
    }

    /**
     * Unknown IDs and IDs of other sites are skipped.
     *
     * @param  int[]  $ids  Content setting IDs in the desired order.
     */
    public function reorderContentSettings(array $ids, int $siteId): void
    {
        DB::transaction(function () use ($ids, $siteId) {
            foreach (array_values($ids) as $index => $id) {
                ContentSetting::where(['id' => (int) $id, 'siteId' => $siteId])->update(['sortOrder' => $index + 1]);
            }
        });

        unset($this->contentSettings[$siteId]);
        MarkdownCache::flush();
    }

    public function getGlobalSetting(int $siteId): GlobalSetting
    {
        return $this->globalSettings[$siteId] ??= GlobalSetting::firstOrCreate(['siteId' => $siteId]);
    }

    /**
     * @return int[]
     */
    public function getEnabledSiteIds(): array
    {
        return GlobalSetting::where('enabled', true)
            ->whereIn('siteId', Sites::getAllSiteIds())
            ->pluck('siteId')
            ->all();
    }

    public function ensureGlobalSetting(int $siteId): void
    {
        $this->getGlobalSetting($siteId);
    }

    public function deleteGlobalSetting(int $siteId): void
    {
        GlobalSetting::where('siteId', $siteId)->delete();
        unset($this->globalSettings[$siteId]);
    }

    public function ensureAllGlobalSettings(): void
    {
        foreach (Sites::getAllSiteIds() as $siteId) {
            $this->ensureGlobalSetting($siteId);
        }
    }

    private static function key(int $groupId, string $elementType): string
    {
        return "{$elementType}:{$groupId}";
    }
}
