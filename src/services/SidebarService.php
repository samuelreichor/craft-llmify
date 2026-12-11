<?php

namespace samuelreichor\llmify\services;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\ElementHelper;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Nodes\ActionMenu;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\MarkdownContent;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\Llmify;

use function CraftCms\Cms\currentUser;

class SidebarService
{
    public function getSidebarNode(Entry $entry): ?Group
    {
        if (
            !PermissionService::canViewSidebarPanel()
            || !HelperService::isMarkdownCreationEnabled()
            || ElementHelper::isDraftOrRevision($entry)
            || $entry->getOwnerId()
            || $entry->uri === null
        ) {
            return null;
        }

        $disabledReason = $this->getDisabledReason($entry);
        if ($disabledReason !== null) {
            return Group::make('llmify-sidebar', [
                Heading::make('llmify-heading', 'LLMify')->level(5),
                MarkdownContent::make('llmify-status', $disabledReason)->displayInPane(false),
            ]);
        }

        $markdownService = Llmify::getInstance()->markdown;
        $cached = HelperService::getCached($markdownService->getPageCacheKey($entry));
        $markdownUrl = HelperService::getMarkdownUrl($entry->uri, $entry->siteId);

        if ($cached) {
            $status = "[Cached]({$markdownUrl}), ~" . number_format(MarkdownService::estimateTokens($cached['value'])) . ' tokens, updated ' . date('M j, Y H:i', $cached['dateCached']);
        } elseif ($failure = $markdownService->getPageFailure($entry)) {
            $status = "[Not cached]({$markdownUrl}). Last attempt " . date('M j, Y H:i', $failure['date']) . ": {$failure['reason']}";
        } else {
            $status = "[Not cached]({$markdownUrl})";
        }

        $params = ['elementId' => $entry->id, 'siteId' => $entry->siteId];
        $actions = array_values(array_filter([
            PermissionService::canGenerate() ? ['label' => 'Refresh markdown', 'icon' => 'arrows-rotate', 'action' => 'llmify/markdown/generate-page', 'params' => $params, 'redirect' => $entry->getCpEditUrl()] : null,
            PermissionService::canClear() ? ['label' => 'Clear markdown cache', 'icon' => 'trash', 'action' => 'llmify/markdown/clear-page', 'params' => $params, 'redirect' => $entry->getCpEditUrl()] : null,
        ]));

        return Group::make('llmify-sidebar', array_values(array_filter([
            Heading::make('llmify-heading', 'LLMify')->level(5),
            MarkdownContent::make('llmify-status', $status)->displayInPane(false),
            $actions ? ActionMenu::make('llmify-actions', $actions)->label('LLMify actions') : null,
        ])));
    }

    /**
     * Returns the reason LLMify is disabled for this element as markdown, or
     * null if it's active.
     */
    private function getDisabledReason(ElementInterface $element): ?string
    {
        $settingsService = Llmify::getInstance()->settings;
        $groupId = HelperService::getGroupIdForElement($element);

        if ($groupId === null) {
            return null;
        }

        $user = currentUser();

        if (!$settingsService->getGlobalSetting($element->siteId)->enabled) {
            if ($user?->can(Constants::PERMISSION_EDIT_SITE)) {
                $site = Sites::getSiteById($element->siteId);
                return 'Disabled through [Site Settings](' . Url::cpUrl('llmify/globals', $site ? ['site' => $site->handle] : []) . ')';
            }
            return 'Disabled through Site Settings';
        }

        $elementType = HelperService::getElementTypeForElement($element);
        if (!$settingsService->getContentSetting($groupId, $element->siteId, $elementType)->enabled) {
            if ($user?->can(Constants::PERMISSION_EDIT_CONTENT)) {
                return 'Disabled through [Content Settings](' . Url::cpUrl('llmify/content/' . $groupId, ['elementType' => $elementType]) . ')';
            }
            return 'Disabled through Content Settings';
        }

        if (HelperService::isElementExcluded($element)) {
            return 'Disabled through Entry Settings';
        }

        return null;
    }
}
