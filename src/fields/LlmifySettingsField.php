<?php

namespace samuelreichor\llmify\fields;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\Field;
use CraftCms\Cms\Field\FieldContext;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\ContentBlock;
use CraftCms\Cms\Ui\Controls\Control;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Table;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Callout;
use CraftCms\Cms\Ui\Nodes\Field as FieldNode;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\MarkdownContent;
use CraftCms\Cms\Ui\Nodes\Separator;
use CraftCms\Cms\Ui\Ui;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\MetadataService;

class LlmifySettingsField extends Field
{
    public static function displayName(): string
    {
        return 'LLMify Settings';
    }

    public static function icon(): string
    {
        return dirname(__DIR__, 2) . '/resources/icon-mask.svg';
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if (is_string($value)) {
            $value = Json::decodeIfJson($value);
        }

        return $value;
    }

    public function uiControl(FieldContext $context): Control
    {
        $element = $context->element;
        $isEntry = $element instanceof Entry;
        $isProduct = HelperService::isCommerceInstalled() && $element instanceof \craft\commerce\elements\Product;
        $control = ContentBlock::make($context->path)->viewMode('inline')->clearable(false);

        if (!$isEntry && !$isProduct) {
            return $control
                ->ui(Ui::make([MarkdownContent::make('llmify-unsupported', 'Only available for Entries and Products.')]))
                ->value([]);
        }

        $value = is_array($context->value) ? $context->value : [];
        $fieldDiscovery = Llmify::getInstance()->fieldDiscovery;
        $textFieldOptions = self::choiceOptions($fieldDiscovery->getSourceOptions($isEntry ? $element : $element->getType()));
        $frontMatterFieldOptions = self::choiceOptions($isEntry
            ? $fieldDiscovery->getFrontMatterOptions(null, $element)
            : $fieldDiscovery->getFrontMatterOptions(null, null, $element->getType()));

        $metadata = new MetadataService($element);
        $siteId = $element->siteId;
        $groupId = HelperService::getGroupIdForElement($element);
        $elementType = HelperService::getElementTypeForElement($element);
        $settings = Llmify::getInstance()->settings;

        $defaultFrontMatterFields = $settings->getGlobalSetting($siteId)->frontMatterFields;
        $contentSettings = $settings->getContentSetting($groupId, $siteId, $elementType);
        if ($contentSettings->overrideFrontMatter && !empty($contentSettings->frontMatterFields)) {
            $defaultFrontMatterFields = $contentSettings->frontMatterFields;
        }

        $overrideFrontMatter = (bool)($value['overrideFrontMatterSettings'] ?? false);
        // Values saved before the override flags existed only carry a source.
        $overrideTitle = array_key_exists('overrideTitleSettings', $value) ? (bool)$value['overrideTitleSettings'] : !empty($value['llmTitleSource']);
        $overrideDescription = array_key_exists('overrideDescriptionSettings', $value) ? (bool)$value['overrideDescriptionSettings'] : !empty($value['llmDescriptionSource']);
        $titleSource = $value['llmTitleSource'] ?? $metadata->getContentTitleSource();
        $descriptionSource = $value['llmDescriptionSource'] ?? $metadata->getContentDescriptionSource();
        $sectionSettingsUrl = Url::cpUrl("llmify/content/{$groupId}", ['elementType' => $elementType]);

        $nodes = [];

        if (!Llmify::getInstance()->getSettings()->isEnabled) {
            $nodes[] = Callout::make('llmify-disabled', 'LLMify is disabled. No markdown or llms.txt will be generated or served until it is enabled.')
                ->variant('warning');
        }

        array_push($nodes,
            FieldNode::make('Include in LLMify', Lightswitch::make('enabled')->value((bool)($value['enabled'] ?? true)))
                ->instructions('When disabled, this entry will be excluded from markdown generation and llms.txt.'),
            Separator::make('llmify-title-separator'),
            FieldNode::make('Override Title Settings', Lightswitch::make('overrideTitleSettings')->value($overrideTitle)->reactive())
                ->instructions("Enable to override the [section-level title settings]({$sectionSettingsUrl}) for this entry."),
            FieldNode::make('LLM Title Source', Choice::make('llmTitleSource')
                ->options($textFieldOptions)
                ->value($titleSource)
                ->reactive())
                ->instructions('Field to use as the title, or `Custom` for a manual value.')
                ->visible($overrideTitle),
            FieldNode::make('LLM Title', Text::make('llmTitle')->value($value['llmTitle'] ?? ''))
                ->instructions('Supports Twig, e.g. `{title}` or `{author.fullName}`.')
                ->visible($overrideTitle && $titleSource === 'custom'),
            Separator::make('llmify-description-separator'),
            FieldNode::make('Override Description Settings', Lightswitch::make('overrideDescriptionSettings')->value($overrideDescription)->reactive())
                ->instructions("Enable to override the [section-level description settings]({$sectionSettingsUrl}) for this entry."),
            FieldNode::make('LLM Description Source', Choice::make('llmDescriptionSource')
                ->options($textFieldOptions)
                ->value($descriptionSource)
                ->reactive())
                ->instructions('Field to use as the description, or `Custom` for a manual value.')
                ->visible($overrideDescription),
            FieldNode::make('LLM Description', Text::make('llmDescription')->value($value['llmDescription'] ?? ''))
                ->instructions('Supports Twig, e.g. `{title}` or `{author.fullName}`.')
                ->visible($overrideDescription && $descriptionSource === 'custom'),
            Separator::make('llmify-front-matter-separator'),
            FieldNode::make('Override Front Matter Settings', Lightswitch::make('overrideFrontMatterSettings')->value($overrideFrontMatter)->reactive())
                ->instructions('Enable to override the section or site-level front matter settings for this entry.'),
            FieldNode::make('Front Matter Fields', Table::make('frontMatterFields')
                ->columns([
                    'handle' => ['heading' => 'Field', 'control' => Choice::make('value')->options($frontMatterFieldOptions)],
                    'enabled' => ['heading' => 'Enabled', 'control' => Lightswitch::make('value')],
                    'label' => ['heading' => 'Output Label', 'control' => Text::make('value')->placeholder('e.g., title')],
                ])
                ->allowAdd()
                ->allowDelete()
                ->allowReorder()
                ->addRowLabel('Add a field')
                ->value(array_values($overrideFrontMatter && !empty($value['frontMatterFields']) ? $value['frontMatterFields'] : $defaultFrontMatterFields)))
                ->instructions('Configure which fields to include in the YAML front matter for this entry.')
                ->visible($overrideFrontMatter),
        );

        return $control->ui(Ui::make([Group::make('llmify-settings', $nodes)]))->value([]);
    }

    /**
     * Turns the `--- Group ---` separators of the select options into option
     * groups.
     */
    private static function choiceOptions(array $options): array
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
}
