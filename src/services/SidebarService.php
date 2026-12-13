<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Element\ElementHelper;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Nodes\ActionMenu;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\MarkdownContent;
use SamuelReichor\Llmify\Enums\Permission;
use SamuelReichor\Llmify\Models\PluginSettings;

/**
 * The LLMify panel in the sidebar of the entry editor.
 */
class SidebarService
{
    public function __construct(
        private readonly PluginSettings $pluginSettings,
        private readonly SettingsService $settings,
        private readonly MarkdownCache $cache,
        private readonly MarkdownUrls $urls,
        private readonly PageMetadata $metadata,
    ) {}

    public function getSidebarNode(Entry $entry): ?Group
    {
        if (
            ! Permission::ViewSidebarPanel->allowed()
            || ! $this->pluginSettings->isEnabled
            || ElementHelper::isDraftOrRevision($entry)
            || $entry->getOwnerId()
            || $entry->uri === null
        ) {
            return null;
        }

        $disabledReason = $this->disabledReason($entry);

        return Group::make('llmify-sidebar', array_values(array_filter([
            Heading::make('llmify-heading', 'LLMify')->level(5),
            MarkdownContent::make('llmify-status', $disabledReason ?? $this->status($entry))->displayInPane(false),
            $disabledReason === null ? $this->actions($entry) : null,
        ])));
    }

    private function status(Entry $entry): string
    {
        $url = $this->urls->forUri($entry->uri, $entry->siteId);

        if ($cached = $this->cache->page($entry)) {
            $tokens = number_format(MarkdownService::estimateTokens($cached['value']));

            return "[Cached]({$url}), ~{$tokens} tokens, updated ".date('M j, Y H:i', $cached['dateCached']);
        }

        if ($failure = $this->cache->failure($entry)) {
            return "[Not cached]({$url}). Last attempt ".date('M j, Y H:i', $failure['date']).": {$failure['reason']}";
        }

        return "[Not cached]({$url})";
    }

    private function actions(Entry $entry): ?ActionMenu
    {
        $params = ['elementId' => $entry->id, 'siteId' => $entry->siteId];
        $redirect = $entry->getCpEditUrl();

        $actions = array_values(array_filter([
            Permission::Generate->allowed()
                ? ['label' => 'Refresh markdown', 'icon' => 'arrows-rotate', 'action' => 'llmify/markdown/generate-page', 'params' => $params, 'redirect' => $redirect]
                : null,
            Permission::Clear->allowed()
                ? ['label' => 'Clear markdown cache', 'icon' => 'trash', 'action' => 'llmify/markdown/clear-page', 'params' => $params, 'redirect' => $redirect]
                : null,
        ]));

        return $actions ? ActionMenu::make('llmify-actions', $actions)->label('LLMify actions') : null;
    }

    /**
     * Why LLMify is off for the entry, as markdown, or null when it is on.
     */
    private function disabledReason(Entry $entry): ?string
    {
        if (! $this->settings->getGlobalSetting($entry->siteId)->enabled) {
            return Permission::EditSite->allowed()
                ? 'Disabled through [Site Settings]('.Url::cpUrl('llmify/globals', ['site' => $entry->getSite()->handle]).')'
                : 'Disabled through Site Settings';
        }

        $contentSetting = $this->metadata->contentSetting($entry);
        if ($contentSetting && ! $contentSetting->enabled) {
            return Permission::EditContent->allowed()
                ? 'Disabled through [Content Settings]('.DashboardService::editUrl($contentSetting).')'
                : 'Disabled through Content Settings';
        }

        return MarkdownService::isExcluded($entry) ? 'Disabled through Entry Settings' : null;
    }
}
