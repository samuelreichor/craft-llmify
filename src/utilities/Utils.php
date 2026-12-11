<?php

namespace samuelreichor\llmify\utilities;

use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Utility\Utility;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\PermissionService;

use function CraftCms\Cms\t;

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
        $sites = '';
        foreach (Llmify::getInstance()->settings->getAllActiveGlobalSettingsIds() as $siteId) {
            $site = Sites::getSiteById($siteId);
            if (!$site) {
                continue;
            }

            $cache = Llmify::getInstance()->dashboard->getMarkdownStats($siteId)['cacheStats'];
            $oldest = $cache['oldestCached'] ? date('M j, Y H:i', $cache['oldestCached']) : 'none';
            $sites .= Html::tag('p',
                Html::tag('strong', Html::encode($site->name)) . ': ' .
                number_format($cache['cached']) . ' / ' . number_format($cache['total']) . ' pages cached, oldest cache ' . $oldest,
            );
        }

        $html = Html::tag('craft-pane', Html::tag('h2', 'Markdown Cache') . ($sites ?: Html::tag('p', 'No sites have LLMify enabled.')));

        if (!HelperService::isMarkdownCreationEnabled()) {
            return $html . Html::tag('craft-callout', 'Markdown creation is disabled. Enable it in the plugin settings to see the actions.', ['variant' => 'warning']);
        }

        if (PermissionService::canGenerate()) {
            $html .= self::actionPane('llmify/markdown/generate', 'Cache all pages that are not cached yet.', 'Warm Cache');
        }
        if (PermissionService::canClear()) {
            $html .= self::actionPane('llmify/markdown/clear', 'Clear the markdown cache of all pages.', 'Clear Cache');
        }

        return $html;
    }

    private static function actionPane(string $action, string $description, string $label): string
    {
        return Html::tag('craft-pane', Html::tag('form',
            Html::actionInput($action) .
            Html::redirectInput('utilities/llmify') .
            Html::csrfInput() .
            Html::tag('h2', $label) .
            Html::tag('p', Html::encode($description)) .
            Html::tag('craft-button', Html::encode($label), ['type' => 'submit', 'variant' => 'primary']),
            ['method' => 'post', 'accept-charset' => 'UTF-8'],
        ));
    }
}
