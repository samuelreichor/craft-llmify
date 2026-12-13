<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Support\Str;
use CraftCms\Cms\Support\Url;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Models\ContentSetting;
use SamuelReichor\Llmify\Models\PluginSettings;

/**
 * The data of the dashboard screen.
 */
class DashboardService
{
    public function __construct(
        private readonly PluginSettings $pluginSettings,
        private readonly SettingsService $settings,
        private readonly ContentGroups $groups,
        private readonly MarkdownService $markdown,
    ) {}

    /**
     * @return array{checks: array<int, array{label: string, ok: bool, detail: string}>, score: float}
     */
    public function getSiteSetupData(int $siteId): array
    {
        $setting = $this->settings->getGlobalSetting($siteId);
        $enabledFrontMatter = array_filter($setting->frontMatterFields, fn (array $field) => ! empty($field['enabled']));

        $checks = [
            ['label' => 'LLMify enabled', 'ok' => $setting->enabled, 'detail' => ''],
            ['label' => 'LLM Title', 'ok' => $setting->llmTitle !== '', 'detail' => Str::limit($setting->llmTitle, 50)],
            ['label' => 'LLM Description', 'ok' => $setting->llmDescription !== '', 'detail' => Str::limit($setting->llmDescription, 50)],
            ['label' => 'LLM Note', 'ok' => $setting->llmNote !== '', 'detail' => Str::limit($setting->llmNote, 50)],
            [
                'label' => 'Front Matter Fields',
                'ok' => $enabledFrontMatter !== [],
                'detail' => count($enabledFrontMatter).'/'.count($setting->frontMatterFields).' active',
            ],
        ];

        return ['checks' => $checks, 'score' => self::percent(count(array_filter(array_column($checks, 'ok'))), count($checks))];
    }

    /**
     * The checks of the sections with URLs. Only enabled sections count
     * towards the score.
     *
     * @return array{sections: array<int, array{groupName: string, groupType: string, elementCount: int, editUrl: string, checks: array<string, bool>}>, score: float}
     */
    public function getContentSetupData(int $siteId): array
    {
        $sections = [];
        $total = 0;
        $passed = 0;

        foreach ($this->settings->getContentSettings($siteId) as $setting) {
            $type = $this->groups->for($setting->elementType);
            $name = $type?->name($setting->groupId);

            if ($name === null || ! $type->hasUrlsInSite($setting->groupId, $siteId)) {
                continue;
            }

            $checks = [
                'enabled' => $setting->enabled,
                'hasTitle' => $setting->hasTitle(),
                'hasDescription' => $setting->hasDescription(),
                'hasSectionTitle' => $setting->llmSectionTitle !== '',
                'hasSectionDescription' => $setting->llmSectionDescription !== '',
            ];

            if ($setting->enabled) {
                $total += 4;
                $passed += count(array_filter($checks)) - 1;
            }

            $sections[] = [
                'groupName' => $name,
                'groupType' => $type->typeLabel($setting->groupId),
                'elementCount' => $setting->enabled ? (int) $type->query($setting->groupId, $siteId)->status('enabled')->count() : 0,
                'editUrl' => self::editUrl($setting),
                'checks' => $checks,
            ];
        }

        return ['sections' => $sections, 'score' => self::percent($passed, $total)];
    }

    /**
     * @return array{cacheStats: array, cachedPercent: float, healthyPercent: float}
     */
    public function getMarkdownStats(int $siteId): array
    {
        $stats = $this->markdown->getCacheStats($siteId);

        return [
            'cacheStats' => $stats,
            'cachedPercent' => self::percent($stats['cached'], $stats['total'], 1),
            'healthyPercent' => self::percent($stats['total'] - count($stats['failures']), $stats['total'], 1),
        ];
    }

    /**
     * @return array{isEnabled: bool, markdownUrlPrefix: string, botDetection: bool, discoveryTag: bool, autoServe: bool, excludeClasses: string[]}
     */
    public function getPluginSettingsChecks(): array
    {
        return [
            'isEnabled' => $this->pluginSettings->isEnabled,
            'markdownUrlPrefix' => $this->pluginSettings->markdownUrlPrefix,
            'botDetection' => $this->pluginSettings->enableBotDetection,
            'discoveryTag' => $this->pluginSettings->autoInjectDiscoveryTag,
            'autoServe' => $this->pluginSettings->autoServeMarkdown,
            'excludeClasses' => array_values(array_filter(array_column($this->pluginSettings->excludeClasses, 'classes'))),
        ];
    }

    public static function editUrl(ContentSetting $setting): string
    {
        return Url::cpUrl("llmify/content/{$setting->groupId}", ['elementType' => $setting->elementType]);
    }

    private static function percent(int $part, int $total, int $precision = 0): float
    {
        return $total > 0 ? round($part / $total * 100, $precision) : 0;
    }
}
