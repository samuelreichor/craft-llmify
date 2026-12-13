<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Field\Elements\ContentBlock;
use SamuelReichor\Llmify\Fields\LlmifySettingsField;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Integrations\Seomatic;
use SamuelReichor\Llmify\Models\ContentSetting;
use SamuelReichor\Llmify\Support\ObjectTemplate;

/**
 * The LLM title and description of a page: the entry's own override from the
 * LLMify Settings field, or else its section's content settings.
 */
class PageMetadata
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly ContentGroups $groups,
    ) {}

    public function title(ElementInterface $element): string
    {
        return $this->resolve($element, 'Title') ?? (string) $element->title;
    }

    public function description(ElementInterface $element): string
    {
        return $this->resolve($element, 'Description') ?? '';
    }

    public function contentSetting(ElementInterface $element): ?ContentSetting
    {
        $type = $this->groups->forElement($element);
        $groupId = $type?->groupId($element);

        return $groupId !== null ? $this->settings->getContentSetting($groupId, $element->siteId, $type->elementType()) : null;
    }

    /**
     * Reads a field or attribute of the element. `block.field` reads a field
     * of a Content Block field.
     */
    public static function fieldValue(ElementInterface $element, string $handle): mixed
    {
        [$handle, $nestedHandle] = array_pad(explode('.', $handle, 2), 2, null);
        $value = isset($element->$handle) ? $element->$handle : null;

        if ($nestedHandle === null) {
            return $value;
        }

        return $value instanceof ContentBlock ? $value->getFieldValue($nestedHandle) : null;
    }

    /**
     * @param  'Title'|'Description'  $kind
     */
    private function resolve(ElementInterface $element, string $kind): ?string
    {
        $source = null;
        $custom = null;
        $override = LlmifySettingsField::valueFor($element) ?? [];

        if ($override["override{$kind}Settings"] ?? false) {
            $source = $override["llm{$kind}Source"] ?? null;
            $custom = $override["llm{$kind}"] ?? null;
        }

        if (! $source && $setting = $this->contentSetting($element)) {
            $source = $setting->{"llm{$kind}Source"};
            $custom = $setting->{"llm{$kind}"};
        }

        return match (true) {
            $source === 'custom' => ObjectTemplate::render($custom, $element),
            str_starts_with((string) $source, 'seomatic:') => Seomatic::value($element, substr($source, 9)),
            (bool) $source => strip_tags((string) (self::fieldValue($element, $source) ?? '')),
            default => null,
        };
    }
}
