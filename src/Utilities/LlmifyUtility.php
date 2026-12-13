<?php

namespace SamuelReichor\Llmify\Utilities;

use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Utility\Utility;
use SamuelReichor\Llmify\Enums\Permission;
use SamuelReichor\Llmify\Models\PluginSettings;
use SamuelReichor\Llmify\Services\MarkdownService;
use SamuelReichor\Llmify\Services\SettingsService;

use function CraftCms\Cms\t;

class LlmifyUtility extends Utility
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
        return dirname(__DIR__, 2).'/resources/icon-mask.svg';
    }

    public static function contentHtml(): string
    {
        $rows = '';

        foreach (app(SettingsService::class)->getEnabledSiteIds() as $siteId) {
            $stats = app(MarkdownService::class)->getCacheStats($siteId);

            $rows .= Html::tag('tr',
                Html::tag('td', Html::encode(Sites::getSiteById($siteId)?->name)).
                Html::tag('td', number_format($stats['cached']).' / '.number_format($stats['total'])).
                Html::tag('td', $stats['oldestCached'] ? date('M j, Y H:i', $stats['oldestCached']) : '-'),
            );
        }

        $html = self::heading('Markdown Cache').($rows
            ? Html::tag('table',
                Html::tag('thead', Html::tag('tr', Html::tag('th', 'Site').Html::tag('th', 'Cached Pages').Html::tag('th', 'Oldest Cache'))).
                Html::tag('tbody', $rows),
                ['class' => 'cp-table cp-table--editable cp-table--ruled w-full'],
            )
            : Html::tag('p', 'No sites have LLMify enabled.'));

        if (! app(PluginSettings::class)->isEnabled) {
            return $html.Html::tag('craft-callout', 'Markdown creation is disabled. Enable it in the plugin settings to see the actions.', ['variant' => 'warning', 'class' => 'mt-4']);
        }

        $actions = '';

        if (Permission::Generate->allowed()) {
            $actions .= self::actionForm('llmify/markdown/generate', 'Warm Cache', 'Cache all pages that are not cached yet.');
        }

        if (Permission::Clear->allowed()) {
            $actions .= self::actionForm('llmify/markdown/clear', 'Clear Cache', 'Clear the markdown cache of all pages.');
        }

        return $actions ? $html.self::heading('Actions', 'mt-6').$actions : $html;
    }

    private static function heading(string $text, string $class = ''): string
    {
        return Html::tag('h2', Html::encode($text), ['class' => trim("cp-h2 mb-3 {$class}")]);
    }

    private static function actionForm(string $action, string $label, string $description): string
    {
        return Html::tag('form',
            Html::actionInput($action).
            Html::redirectInput('utilities/llmify').
            Html::csrfInput().
            Html::tag('p', Html::encode($description)).
            Html::tag('div', Html::tag('craft-button', Html::encode($label), ['type' => 'submit', 'variant' => 'accent']), ['class' => 'mt-2 mb-4 flex gap-2 items-center']),
            ['method' => 'post', 'accept-charset' => 'UTF-8'],
        );
    }
}
