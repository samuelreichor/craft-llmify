<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Field\ContentBlock;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\FieldLayout\FieldLayout;
use SamuelReichor\Llmify\Integrations\Seomatic;

/**
 * The fields the title, description and front matter can be read from. With
 * several layouts, only the fields all of them share are offered.
 */
class FieldDiscoveryService
{
    /**
     * @param  FieldLayout[]  $layouts
     * @return array<int, array{label: string, value: string, group: string|null}>
     */
    public function getSourceOptions(array $layouts): array
    {
        return [
            ['label' => 'Custom', 'value' => 'custom', 'group' => null],
            ['label' => 'Title', 'value' => 'title', 'group' => 'Fields'],
            ...self::group('Fields', $this->textFields($layouts)),
            ...self::group('Content Blocks', $this->contentBlockFields($layouts)),
            ...self::group('SEOmatic Fields', $this->seoFields()),
        ];
    }

    /**
     * @param  FieldLayout[]  $layouts
     * @return array<int, array{label: string, value: string, group: string|null}>
     */
    public function getFrontMatterOptions(array $layouts = []): array
    {
        $prefix = fn (array $fields) => array_map(fn (array $field) => ['label' => $field['label'], 'value' => "field:{$field['value']}"], $fields);
        $builtIn = array_map(
            fn (string $handle, string $label) => ['label' => $label, 'value' => "builtin:{$handle}"],
            array_keys(FrontMatterService::BUILT_IN_FIELDS),
            FrontMatterService::BUILT_IN_FIELDS,
        );

        return [
            ...self::group('Built-in Fields', $builtIn),
            ...self::group('Fields', $prefix($this->textFields($layouts))),
            ...self::group('Content Blocks', $prefix($this->contentBlockFields($layouts))),
            ...self::group('SEOmatic Fields', $this->seoFields()),
        ];
    }

    /**
     * @param  FieldLayout[]  $layouts
     * @return array<int, array{label: string, value: string}>
     */
    private function textFields(array $layouts): array
    {
        return self::shared($layouts, function (FieldLayout $layout) {
            $fields = [];
            foreach ($layout->getCustomFieldElements() as $element) {
                if (self::isTextField($element->getField())) {
                    $fields[$element->attribute()] = ['label' => $element->label(), 'value' => $element->attribute()];
                }
            }

            return $fields;
        });
    }

    /**
     * @param  FieldLayout[]  $layouts
     * @return array<int, array{label: string, value: string}>
     */
    private function contentBlockFields(array $layouts): array
    {
        return self::shared($layouts, function (FieldLayout $layout) {
            $fields = [];
            foreach ($layout->getCustomFieldElements() as $element) {
                $field = $element->getField();
                if (! $field instanceof ContentBlock) {
                    continue;
                }

                foreach ($field->getFieldLayout()->getCustomFieldElements() as $nested) {
                    if (self::isTextField($nested->getField())) {
                        $handle = "{$element->attribute()}.{$nested->attribute()}";
                        $fields[$handle] = ['label' => "{$element->label()} › {$nested->label()}", 'value' => $handle];
                    }
                }
            }

            return $fields;
        });
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    private function seoFields(): array
    {
        return Seomatic::installed() ? [
            ['label' => 'SEO Title', 'value' => 'seomatic:seoTitle'],
            ['label' => 'SEO Description', 'value' => 'seomatic:seoDescription'],
        ] : [];
    }

    /**
     * The fields every layout has, keyed by handle in each.
     *
     * @param  FieldLayout[]  $layouts
     * @param  callable(FieldLayout): array<string, array>  $fields
     */
    private static function shared(array $layouts, callable $fields): array
    {
        if ($layouts === []) {
            return [];
        }

        $perLayout = array_map($fields, $layouts);

        return array_values(count($perLayout) === 1 ? $perLayout[0] : array_intersect_key(...$perLayout));
    }

    private static function group(string $group, array $options): array
    {
        return array_map(fn (array $option) => $option + ['group' => $group], $options);
    }

    private static function isTextField(mixed $field): bool
    {
        return $field instanceof PlainText || is_a($field, 'craft\ckeditor\Field');
    }
}
