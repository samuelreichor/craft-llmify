<?php

namespace samuelreichor\llmify\cp;

use CraftCms\Cms\Cp\SiteSwitcher;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Table;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Callout;
use samuelreichor\llmify\Llmify;

use function CraftCms\Cms\currentUser;

class CpUi
{
    /**
     * Puts the site switcher crumb on the screen and returns the site it selects.
     */
    public static function scopeToSite(): Site
    {
        app(SiteSwitcher::class)->scopeToSite();

        return Sites::getSiteById(Llmify::getInstance()->helper->getCurrentCpSiteId());
    }

    public static function disabledNotice(): ?Callout
    {
        if (Llmify::getInstance()->getSettings()->isEnabled) {
            return null;
        }

        $message = 'LLMify is disabled. No markdown or llms.txt will be generated or served until it is enabled.';
        if (currentUser()?->admin) {
            $message .= ' [Enable it in the plugin settings](' . Url::cpUrl('llmify/settings') . ').';
        }

        return Callout::make('llmify-disabled', $message)->variant('warning');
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
            ->reject(fn(Site $other) => $other->id === $site->id)
            ->map(fn(Site $other) => [
                'label' => "Copy settings from {$other->name}",
                'href' => Url::cpUrl($path, [...$params, 'site' => $site->handle, 'copyFrom' => $other->id]),
            ])
            ->values()
            ->all();
    }

    /**
     * Turns the `--- Group ---` separators of the select options into option
     * groups.
     */
    public static function choiceOptions(array $options): array
    {
        $choices = [];
        $group = null;

        foreach ($options as $option) {
            if (!array_key_exists('value', $option)) {
                $group = trim($option['label'], ' -');
                continue;
            }

            $choices[] = ['label' => $option['label'], 'value' => $option['value'], 'group' => $group];
        }

        return $choices;
    }

    public static function frontMatterTable(string $name, array $fieldOptions): Table
    {
        return Table::make($name)
            ->columns([
                'handle' => ['heading' => 'Field', 'control' => Choice::make('value')->options(self::choiceOptions($fieldOptions))],
                'enabled' => ['heading' => 'Enabled', 'control' => Lightswitch::make('value')],
                'label' => ['heading' => 'Output Label', 'control' => Text::make('value')->placeholder('e.g., title')],
            ])
            ->allowAdd()
            ->allowDelete()
            ->allowReorder()
            ->addRowLabel('Add a field');
    }
}
