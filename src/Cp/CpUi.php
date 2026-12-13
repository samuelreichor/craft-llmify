<?php

namespace SamuelReichor\Llmify\Cp;

use CraftCms\Cms\Cp\RequestedSite;
use CraftCms\Cms\Cp\SiteSwitcher;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Table;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Callout;
use SamuelReichor\Llmify\Models\PluginSettings;

use function CraftCms\Cms\currentUser;

/**
 * Building blocks the control panel screens share.
 */
class CpUi
{
    /**
     * Puts the site switcher crumb on the screen and returns the site it selects.
     */
    public static function scopeToSite(): Site
    {
        app(SiteSwitcher::class)->scopeToSite();

        return self::requestedSite();
    }

    public static function requestedSite(): Site
    {
        return app(RequestedSite::class)->get() ?? Sites::getCurrentSite();
    }

    public static function disabledNotice(): ?Callout
    {
        if (app(PluginSettings::class)->isEnabled) {
            return null;
        }

        $message = 'LLMify is disabled. No markdown or llms.txt will be generated or served until it is enabled.';
        if (currentUser()?->isAdmin()) {
            $message .= ' [Enable it in the plugin settings]('.Url::cpUrl('llmify/settings').').';
        }

        return Callout::make('llmify-disabled', $message)->variant('warning');
    }

    public static function copiedNotice(?string $siteName): ?Callout
    {
        return $siteName ? Callout::make('llmify-copied', "Settings copied from {$siteName}. Review and save to apply.") : null;
    }

    /**
     * The site to copy settings from, when the screen was reloaded with one.
     */
    public static function copyFromSite(?int $siteId): ?Site
    {
        return $siteId && Sites::getEditableSiteIds()->contains($siteId) ? Sites::getSiteById($siteId) : null;
    }

    /**
     * Menu items that reload the screen with another site's settings, for the
     * user to review and save.
     *
     * @return list<array<string, mixed>>
     */
    public static function copyFromMenuItems(string $path, Site $site, array $params = []): array
    {
        return Sites::getEditableSites()
            ->reject(fn (Site $other) => $other->id === $site->id)
            ->map(fn (Site $other) => [
                'label' => "Copy settings from {$other->name}",
                'href' => Url::cpUrl($path, [...$params, 'site' => $site->handle, 'copyFrom' => $other->id]),
            ])
            ->values()
            ->all();
    }

    public static function frontMatterTable(string $name, array $fieldOptions): Table
    {
        return Table::make($name)
            ->columns([
                'handle' => ['heading' => 'Field', 'control' => Choice::make('value')->options($fieldOptions)],
                'enabled' => ['heading' => 'Enabled', 'control' => Lightswitch::make('value')],
                'label' => ['heading' => 'Output Label', 'control' => Text::make('value')->placeholder('e.g., title')],
            ])
            ->allowAdd()
            ->allowDelete()
            ->allowReorder()
            ->addRowLabel('Add a field');
    }
}
