<?php

namespace samuelreichor\llmify\utilities;

use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Utility\Utility;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\PermissionService;

use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

/**
 * LlMify utility
 */
class Utils extends Utility
{
    public static function displayName(): string
    {
        return t('LLMify', category: 'llmify');
    }

    public static function id(): string
    {
        return 'llmify';
    }

    public static function icon(): ?string
    {
        return dirname(__DIR__, 2) . '/resources/icon-mask.svg';
    }

    public static function contentHtml(): string
    {
        $siteTable = [];
        foreach (Llmify::getInstance()->settings->getAllActiveGlobalSettingsIds() as $siteId) {
            $site = Sites::getSiteById($siteId);
            if ($site) {
                $siteTable[] = ['name' => $site->name] + Llmify::getInstance()->dashboard->getMarkdownStats($siteId);
            }
        }

        return template('llmify/utilities/actions.twig', [
            'siteTable' => $siteTable,
            'isEnabled' => HelperService::isMarkdownCreationEnabled(),
            'canGenerate' => PermissionService::canGenerate(),
            'canClear' => PermissionService::canClear(),
        ]);
    }
}
