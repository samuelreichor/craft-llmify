<?php

namespace samuelreichor\llmify\services;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Support\Query;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\models\ContentSettings;
use samuelreichor\llmify\models\GlobalSettings;

class SettingsService
{
    private array $contentSettings = [];
    private array $allEnabledContentSettings = [];
    private array $contentSettingsBySiteId = [];
    private array $globalSettings = [];
    private array $allEnabledSiteIds = [];

    public function saveContentSettings(ContentSettings $contentSettings, bool $runValidation = true): bool
    {
        $isNewSetting = !$contentSettings->id;

        if ($runValidation && !$contentSettings->validate()) {
            return false;
        }

        if ($isNewSetting && $contentSettings->sortOrder === null) {
            $maxSortOrder = (int)DB::table(Constants::TABLE_META)
                ->where('siteId', $contentSettings->siteId)
                ->max('sortOrder');
            $contentSettings->sortOrder = $maxSortOrder + 1;
        }

        $now = Query::prepareDateForDb(now());
        $values = [
            'enabled' => $contentSettings->enabled,
            'siteId' => $contentSettings->siteId,
            'llmTitleSource' => $contentSettings->llmTitleSource,
            'llmTitle' => $contentSettings->llmTitle,
            'llmDescription' => $contentSettings->llmDescription,
            'llmDescriptionSource' => $contentSettings->llmDescriptionSource,
            'llmSectionTitle' => $contentSettings->llmSectionTitle,
            'llmSectionDescription' => $contentSettings->llmSectionDescription,
            'frontMatterFields' => !empty($contentSettings->frontMatterFields)
                ? Json::encode($contentSettings->frontMatterFields)
                : null,
            'overrideFrontMatter' => $contentSettings->overrideFrontMatter,
            'groupId' => $contentSettings->groupId,
            'elementType' => $contentSettings->elementType,
            'sortOrder' => $contentSettings->sortOrder,
            'dateUpdated' => $now,
        ];

        $exists = !$isNewSetting && DB::table(Constants::TABLE_META)
            ->where('id', $contentSettings->id)
            ->exists();

        if ($exists) {
            DB::table(Constants::TABLE_META)->where('id', $contentSettings->id)->update($values);
        } else {
            $contentSettings->id = DB::table(Constants::TABLE_META)->insertGetId($values + ['dateCreated' => $now]);
        }

        HelperService::invalidateCaches();

        return true;
    }

    public function getContentSetting(int $groupId, int $siteId, string $elementType = Entry::class): ContentSettings
    {
        $cacheKey = $this->createContentCacheKey($groupId, $siteId, $elementType);

        if (isset($this->contentSettings[$cacheKey])) {
            return $this->contentSettings[$cacheKey];
        }

        $result = $this->createContentMetaQuery()
            ->where(['groupId' => $groupId, 'siteId' => $siteId, 'elementType' => $elementType])
            ->first();

        if ($result) {
            $settings = new ContentSettings($this->decodeContentSettingsJson((array)$result));
        } else {
            $settings = new ContentSettings();
            $settings->groupId = $groupId;
            $settings->siteId = $siteId;
            $settings->elementType = $elementType;
            $this->saveContentSettings($settings);
        }

        $this->applyContentSettingsOverrides($settings, $groupId, $siteId);
        $this->contentSettings[$cacheKey] = $settings;

        return $settings;
    }

    public function getAllActiveContentSettings(): array
    {
        if ($this->allEnabledContentSettings) {
            return $this->allEnabledContentSettings;
        }

        foreach ($this->getAllActiveGlobalSettingsIds() as $siteId) {
            $results = $this->createContentMetaQuery()
                ->where(['siteId' => $siteId, 'enabled' => true])
                ->get();

            foreach ($results as $result) {
                $settings = new ContentSettings($this->decodeContentSettingsJson((array)$result));
                $this->allEnabledContentSettings[] = $settings;

                $cacheKey = $this->createContentCacheKey($settings->groupId, $settings->siteId, $settings->elementType);
                $this->contentSettings[$cacheKey] = $settings;
            }
        }

        return $this->allEnabledContentSettings;
    }

    public function getContentSettingsBySiteId(int $siteId): array
    {
        if (isset($this->contentSettingsBySiteId[$siteId])) {
            return $this->contentSettingsBySiteId[$siteId];
        }

        $results = $this->createContentMetaQuery()
            ->where('siteId', $siteId)
            ->get();

        foreach ($results as $result) {
            $settings = new ContentSettings($this->decodeContentSettingsJson((array)$result));
            $this->applyContentSettingsOverrides($settings, $settings->groupId, $siteId);

            $this->contentSettingsBySiteId[$siteId][] = $settings;
            $cacheKey = $this->createContentCacheKey($settings->groupId, $settings->siteId, $settings->elementType);
            $this->contentSettings[$cacheKey] = $settings;
        }

        return $this->contentSettingsBySiteId[$siteId] ?? [];
    }

    public function setContentSetting(int $groupId, int $siteId, string $elementType = Entry::class): void
    {
        $this->getContentSetting($groupId, $siteId, $elementType);
    }

    /**
     * Reorder content settings within a site. Only IDs belonging to the given
     * site are updated; unknown IDs are skipped silently.
     *
     * @param int[] $ids Content setting IDs in the desired order.
     */
    public function reorderContentSettings(array $ids, int $siteId): void
    {
        DB::transaction(function() use ($ids, $siteId) {
            $sortOrder = 1;
            foreach ($ids as $id) {
                DB::table(Constants::TABLE_META)
                    ->where(['id' => (int)$id, 'siteId' => $siteId])
                    ->update(['sortOrder' => $sortOrder]);
                $sortOrder++;
            }
        });

        // Drop cache so next read returns new order
        unset($this->contentSettingsBySiteId[$siteId]);
        $this->allEnabledContentSettings = [];
        HelperService::invalidateCaches();
    }

    public function delContentSetting(int $groupId, int $siteId, string $elementType = Entry::class): void
    {
        DB::table(Constants::TABLE_META)
            ->where(['groupId' => $groupId, 'siteId' => $siteId, 'elementType' => $elementType])
            ->delete();
    }

    public function setAllContentSettings(): void
    {
        $allSiteIds = Sites::getAllSiteIds();

        $sectionIdsWithUrls = [];
        foreach (Sections::getAllSections() as $section) {
            foreach ($section->getSiteSettings() as $siteSetting) {
                if ($siteSetting->hasUrls) {
                    $sectionIdsWithUrls[] = $section->id;
                    break;
                }
            }
        }

        foreach ($allSiteIds as $siteId) {
            foreach ($sectionIdsWithUrls as $sectionId) {
                $this->setContentSetting($sectionId, $siteId, Entry::class);
            }
        }

        if (HelperService::isCommerceInstalled()) {
            $productTypes = \craft\commerce\Plugin::getInstance()->getProductTypes()->getAllProductTypes();
            foreach ($allSiteIds as $siteId) {
                foreach ($productTypes as $productType) {
                    $this->setContentSetting($productType->id, $siteId, \craft\commerce\elements\Product::class);
                }
            }
        }
    }

    public function saveGlobalSettings(GlobalSettings $globalSettings, bool $runValidation = true): bool
    {
        if ($runValidation && !$globalSettings->validate()) {
            return false;
        }

        $now = Query::prepareDateForDb(now());
        $values = [
            'enabled' => $globalSettings->enabled,
            'enableLlmsTxt' => $globalSettings->enableLlmsTxt,
            'llmTitle' => $globalSettings->llmTitle,
            'llmDescription' => $globalSettings->llmDescription,
            'llmNote' => $globalSettings->llmNote,
            'includeSocialLinks' => $globalSettings->includeSocialLinks,
            'socialLinks' => !empty($globalSettings->socialLinks)
                ? Json::encode($globalSettings->socialLinks)
                : null,
            'frontMatterFields' => !empty($globalSettings->frontMatterFields)
                ? Json::encode($globalSettings->frontMatterFields)
                : null,
            'dateUpdated' => $now,
        ];

        $query = DB::table(Constants::TABLE_GLOBALS)->where('siteId', $globalSettings->siteId);

        if ($query->exists()) {
            $query->update($values);
        } else {
            DB::table(Constants::TABLE_GLOBALS)->insert($values + [
                'siteId' => $globalSettings->siteId,
                'dateCreated' => $now,
            ]);
        }

        HelperService::invalidateCaches();

        return true;
    }

    public function getGlobalSetting(int $siteId): GlobalSettings
    {
        if (isset($this->globalSettings[$siteId])) {
            return $this->globalSettings[$siteId];
        }

        $result = $this->createGlobalSettingsQuery()
            ->where('siteId', $siteId)
            ->first();

        if ($result) {
            $settings = new GlobalSettings($this->decodeGlobalSettingsJson((array)$result));
        } else {
            $settings = new GlobalSettings();
            $settings->siteId = $siteId;
            $this->saveGlobalSettings($settings);
        }

        $this->applyGlobalSettingsOverrides($settings);
        $this->globalSettings[$siteId] = $settings;

        return $settings;
    }

    public function getAllActiveGlobalSettingsIds(): array
    {
        if ($this->allEnabledSiteIds) {
            return $this->allEnabledSiteIds;
        }

        $results = $this->createGlobalSettingsQuery()
            ->where('enabled', true)
            ->get();

        foreach ($results as $result) {
            $settings = new GlobalSettings($this->decodeGlobalSettingsJson((array)$result));
            $this->applyGlobalSettingsOverrides($settings);
            $this->globalSettings[$settings->siteId] = $settings;
            $this->allEnabledSiteIds[] = $settings->siteId;
        }

        return $this->allEnabledSiteIds;
    }

    public function setGlobalSetting(int $siteId): void
    {
        $this->getGlobalSetting($siteId);
    }

    public function delGlobalSetting(int $siteId): void
    {
        DB::table(Constants::TABLE_GLOBALS)->where('siteId', $siteId)->delete();
    }

    public function setAllGlobalSettings(): void
    {
        foreach (Sites::getAllSiteIds() as $siteId) {
            $this->setGlobalSetting($siteId);
        }
    }

    private function applyContentSettingsOverrides(ContentSettings $settings, int $groupId, int $siteId): void
    {
        $overrides = Llmify::getTestOverrides()['contentSettings']["{$groupId}-{$siteId}"] ?? null;
        if ($overrides !== null) {
            $settings->setAttributes($overrides);
        }
    }

    private function applyGlobalSettingsOverrides(GlobalSettings $settings): void
    {
        $overrides = Llmify::getTestOverrides()['globalSettings'][(string)$settings->siteId] ?? null;
        if ($overrides !== null) {
            $settings->setAttributes($overrides);
        }
    }

    private function createContentMetaQuery(): Builder
    {
        return DB::table(Constants::TABLE_META)
            ->select([
                'id',
                'enabled',
                'llmTitleSource',
                'llmTitle',
                'llmDescriptionSource',
                'llmDescription',
                'llmSectionTitle',
                'llmSectionDescription',
                'frontMatterFields',
                'overrideFrontMatter',
                'groupId',
                'elementType',
                'siteId',
                'sortOrder',
            ])
            ->orderBy('sortOrder')
            ->orderBy('id');
    }

    private function createGlobalSettingsQuery(): Builder
    {
        return DB::table(Constants::TABLE_GLOBALS)
            ->select([
                'siteId',
                'llmTitle',
                'llmDescription',
                'llmNote',
                'includeSocialLinks',
                'socialLinks',
                'frontMatterFields',
                'enabled',
                'enableLlmsTxt',
            ]);
    }

    private function createContentCacheKey(string $groupId, string $siteId, string $elementType = Entry::class): string
    {
        return $groupId . '-' . $siteId . '-' . $elementType;
    }

    /**
     * Decode JSON fields in content settings result
     */
    private function decodeContentSettingsJson(array $result): array
    {
        if (isset($result['frontMatterFields']) && is_string($result['frontMatterFields'])) {
            $result['frontMatterFields'] = Json::decode($result['frontMatterFields']) ?? [];
        } else {
            $result['frontMatterFields'] = [];
        }

        $result['overrideFrontMatter'] = (bool)($result['overrideFrontMatter'] ?? false);

        // Empty columns fall back to the model defaults.
        return array_filter($result, fn($value) => $value !== null);
    }

    /**
     * Decode JSON fields in global settings result
     */
    private function decodeGlobalSettingsJson(array $result): array
    {
        if (isset($result['frontMatterFields']) && is_string($result['frontMatterFields']) && $result['frontMatterFields'] !== '') {
            $result['frontMatterFields'] = Json::decode($result['frontMatterFields']) ?? [];
        } else {
            // Remove from result so the model uses its default value
            unset($result['frontMatterFields']);
        }

        if (isset($result['socialLinks']) && is_string($result['socialLinks']) && $result['socialLinks'] !== '') {
            $result['socialLinks'] = Json::decode($result['socialLinks']) ?? [];
        } else {
            unset($result['socialLinks']);
        }

        return array_filter($result, fn($value) => $value !== null);
    }
}
