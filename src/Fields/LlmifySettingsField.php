<?php

namespace SamuelReichor\Llmify\Fields;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Field\Field;
use CraftCms\Cms\Field\FieldContext;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\ContentBlock;
use CraftCms\Cms\Ui\Controls\Control;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field as FieldNode;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\MarkdownContent;
use CraftCms\Cms\Ui\Nodes\Separator;
use CraftCms\Cms\Ui\Ui;
use SamuelReichor\Llmify\Cp\CpUi;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Services\DashboardService;
use SamuelReichor\Llmify\Services\FieldDiscoveryService;
use SamuelReichor\Llmify\Services\PageMetadata;
use SamuelReichor\Llmify\Services\SettingsService;

class LlmifySettingsField extends Field
{
    public static function displayName(): string
    {
        return 'LLMify Settings';
    }

    public static function icon(): string
    {
        return dirname(__DIR__, 2).'/resources/icon-mask.svg';
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if (is_string($value)) {
            $value = Json::decodeIfJson($value);
        }

        return $value;
    }

    /**
     * The value of the element's LLMify Settings field, or null when its
     * layout has none.
     */
    public static function valueFor(ElementInterface $element): ?array
    {
        foreach ($element->getFieldLayout()?->getCustomFields() ?? [] as $field) {
            if ($field instanceof self) {
                $value = $element->getFieldValue($field->handle);

                return is_array($value) ? $value : null;
            }
        }

        return null;
    }

    public function uiControl(FieldContext $context): Control
    {
        $element = $context->element;
        $type = $element ? app(ContentGroups::class)->forElement($element) : null;
        $control = ContentBlock::make($context->path)->viewMode('inline')->clearable(false);

        if ($type === null) {
            return $control
                ->ui(Ui::make([MarkdownContent::make('llmify-unsupported', 'Only available for Entries and Products.')]))
                ->value([]);
        }

        $value = is_array($context->value) ? $context->value : [];
        $layouts = [$element->getFieldLayout()];
        $fieldDiscovery = app(FieldDiscoveryService::class);
        $sourceOptions = $fieldDiscovery->getSourceOptions($layouts);
        $contentSetting = app(PageMetadata::class)->contentSetting($element);
        $defaultFrontMatterFields = $contentSetting?->overrideFrontMatter && $contentSetting->frontMatterFields
            ? $contentSetting->frontMatterFields
            : app(SettingsService::class)->getGlobalSetting($element->siteId)->frontMatterFields;

        $overrideFrontMatter = (bool) ($value['overrideFrontMatterSettings'] ?? false);
        // Values saved before the override flags existed only carry a source.
        $overrideTitle = (bool) ($value['overrideTitleSettings'] ?? ! empty($value['llmTitleSource']));
        $overrideDescription = (bool) ($value['overrideDescriptionSettings'] ?? ! empty($value['llmDescriptionSource']));
        $titleSource = $value['llmTitleSource'] ?? $contentSetting?->llmTitleSource;
        $descriptionSource = $value['llmDescriptionSource'] ?? $contentSetting?->llmDescriptionSource;
        $sectionSettingsUrl = $contentSetting ? DashboardService::editUrl($contentSetting) : '';

        $nodes = array_values(array_filter([
            CpUi::disabledNotice(),
            FieldNode::make('Include in LLMify', Lightswitch::make('enabled')->value((bool) ($value['enabled'] ?? true)))
                ->instructions('When disabled, this entry will be excluded from markdown generation and llms.txt.'),
            Separator::make('llmify-title-separator'),
            FieldNode::make('Override Title Settings', Lightswitch::make('overrideTitleSettings')->value($overrideTitle)->reactive())
                ->instructions("Enable to override the [section-level title settings]({$sectionSettingsUrl}) for this entry."),
            FieldNode::make('LLM Title Source', Choice::make('llmTitleSource')->options($sourceOptions)->value($titleSource)->reactive())
                ->instructions('Field to use as the title, or `Custom` for a manual value.')
                ->visible($overrideTitle),
            FieldNode::make('LLM Title', Text::make('llmTitle')->value($value['llmTitle'] ?? ''))
                ->instructions('Supports Twig, e.g. `{title}` or `{author.fullName}`.')
                ->visible($overrideTitle && $titleSource === 'custom'),
            Separator::make('llmify-description-separator'),
            FieldNode::make('Override Description Settings', Lightswitch::make('overrideDescriptionSettings')->value($overrideDescription)->reactive())
                ->instructions("Enable to override the [section-level description settings]({$sectionSettingsUrl}) for this entry."),
            FieldNode::make('LLM Description Source', Choice::make('llmDescriptionSource')->options($sourceOptions)->value($descriptionSource)->reactive())
                ->instructions('Field to use as the description, or `Custom` for a manual value.')
                ->visible($overrideDescription),
            FieldNode::make('LLM Description', Text::make('llmDescription')->value($value['llmDescription'] ?? ''))
                ->instructions('Supports Twig, e.g. `{title}` or `{author.fullName}`.')
                ->visible($overrideDescription && $descriptionSource === 'custom'),
            Separator::make('llmify-front-matter-separator'),
            FieldNode::make('Override Front Matter Settings', Lightswitch::make('overrideFrontMatterSettings')->value($overrideFrontMatter)->reactive())
                ->instructions('Enable to override the section or site-level front matter settings for this entry.'),
            FieldNode::make('Front Matter Fields', CpUi::frontMatterTable('frontMatterFields', $fieldDiscovery->getFrontMatterOptions($layouts))
                ->value(array_values($overrideFrontMatter && ! empty($value['frontMatterFields']) ? $value['frontMatterFields'] : $defaultFrontMatterFields)))
                ->instructions('Configure which fields to include in the YAML front matter for this entry.')
                ->visible($overrideFrontMatter),
        ]));

        return $control->ui(Ui::make([Group::make('llmify-settings', $nodes)]))->value([]);
    }
}
