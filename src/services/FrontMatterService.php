<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use DateTimeInterface;
use SamuelReichor\Llmify\Fields\LlmifySettingsField;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Integrations\Seomatic;
use SamuelReichor\Llmify\Models\Page;

class FrontMatterService
{
    public const BUILT_IN_FIELDS = [
        'title' => 'Title',
        'description' => 'Description',
        'url' => 'URL',
        'uri' => 'URI',
        'date_modified' => 'Date Modified',
        'date_created' => 'Date Created',
        'section' => 'Section',
        'entry_type' => 'Entry Type',
        'author' => 'Author',
    ];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ContentGroups $groups,
        private readonly PageMetadata $metadata,
    ) {}

    public function prepend(string $markdown, Page $page, ElementInterface $element): string
    {
        return $this->generate($page, $element).$markdown;
    }

    public function generate(Page $page, ElementInterface $element): string
    {
        $data = [];

        foreach ($this->resolveFields($element) as $field) {
            $handle = $field['handle'] ?? '';
            $label = $field['label'] ?? '';

            // Lightswitches post `'1'`, so a loose check is needed.
            if (! ($field['enabled'] ?? false) || $handle === '' || $label === '') {
                continue;
            }

            [$kind, $key] = array_pad(explode(':', $handle, 2), 2, '');

            $value = match ($kind) {
                'builtin' => $this->builtInValue($key, $page, $element),
                'seomatic' => Seomatic::value($element, $key),
                'field' => self::format(PageMetadata::fieldValue($element, $key)),
                default => null,
            };

            if ($value !== null && $value !== '') {
                $data[$label] = $value;
            }
        }

        return $data ? self::toYaml($data) : '';
    }

    /**
     * The fields of the site, overridden by the section, overridden by the
     * entry's LLMify Settings field.
     */
    public function resolveFields(ElementInterface $element): array
    {
        $override = LlmifySettingsField::valueFor($element) ?? [];
        if ($override['overrideFrontMatterSettings'] ?? false) {
            return $override['frontMatterFields'] ?? [];
        }

        $contentSetting = $this->metadata->contentSetting($element);
        if ($contentSetting?->overrideFrontMatter && $contentSetting->frontMatterFields) {
            return $contentSetting->frontMatterFields;
        }

        return $this->settings->getGlobalSetting($element->siteId)->frontMatterFields;
    }

    private function builtInValue(string $key, Page $page, ElementInterface $element): ?string
    {
        return match ($key) {
            'title' => $page->title,
            'description' => $page->description,
            'url' => $page->url,
            'uri' => $page->uri,
            'date_modified' => $element->dateUpdated?->format('c'),
            'date_created' => $element->dateCreated?->format('c'),
            'section' => $this->groupName($element),
            'entry_type' => $element instanceof Entry ? $element->type->name : $this->groupName($element),
            'author' => $this->authorName($element),
            default => null,
        };
    }

    private function groupName(ElementInterface $element): ?string
    {
        $type = $this->groups->forElement($element);
        $groupId = $type?->groupId($element);

        return $groupId !== null ? $type->name($groupId) : null;
    }

    private function authorName(ElementInterface $element): ?string
    {
        $author = method_exists($element, 'getAuthor') ? $element->getAuthor() : null;

        return $author ? ($author->fullName ?: $author->username) : null;
    }

    private static function format(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('c'),
            $value instanceof \Stringable => (string) $value,
            is_scalar($value), is_array($value) => $value,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function toYaml(array $data): string
    {
        $lines = array_map(fn (string $key, mixed $value) => "{$key}: ".self::yamlValue($value), array_keys($data), $data);

        return "---\n".implode("\n", $lines)."\n---\n\n";
    }

    private static function yamlValue(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => (string) $value,
            is_array($value) => self::yamlString(json_encode($value)),
            default => self::yamlString((string) $value),
        };
    }

    private static function yamlString(string $value): string
    {
        $needsQuoting = $value === ''
            || preg_match('/[:{}\[\],&*#?|\-<>=!%@`]/', $value)
            || str_contains($value, "\n")
            || trim($value) !== $value
            || is_numeric($value)
            || in_array(strtolower($value), ['true', 'false', 'null', 'yes', 'no', 'on', 'off'], true);

        return $needsQuoting ? '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"' : $value;
    }
}
