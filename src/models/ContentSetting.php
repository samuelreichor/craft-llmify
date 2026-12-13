<?php

namespace SamuelReichor\Llmify\Models;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Shared\BaseModel;
use SamuelReichor\Llmify\Models\Casts\JsonList;
use SamuelReichor\Llmify\Models\Casts\NonNullString;
use SamuelReichor\Llmify\Services\MarkdownCache;

/**
 * LLMify settings of a section or product type in one site.
 *
 * @property int $id
 * @property int $groupId Section ID for entries, product type ID for products.
 * @property int $siteId
 * @property string $elementType
 * @property bool $enabled
 * @property int|null $sortOrder
 * @property string $llmTitleSource A field handle, or `custom` for `$llmTitle`.
 * @property string $llmTitle
 * @property string $llmDescriptionSource A field handle, or `custom` for `$llmDescription`.
 * @property string $llmDescription
 * @property string $llmSectionTitle
 * @property string $llmSectionDescription
 * @property bool $overrideFrontMatter
 * @property array $frontMatterFields
 */
class ContentSetting extends BaseModel
{
    protected $table = 'llmify_metadata';

    protected $attributes = [
        'enabled' => false,
        'elementType' => Entry::class,
        'llmTitleSource' => 'title',
        'llmTitle' => '',
        'llmDescriptionSource' => 'custom',
        'llmDescription' => '',
        'llmSectionTitle' => '',
        'llmSectionDescription' => '',
        'overrideFrontMatter' => false,
    ];

    protected function casts(): array
    {
        return [
            'groupId' => 'integer',
            'siteId' => 'integer',
            'sortOrder' => 'integer',
            'enabled' => 'boolean',
            'overrideFrontMatter' => 'boolean',
            'llmTitleSource' => NonNullString::class,
            'llmTitle' => NonNullString::class,
            'llmDescriptionSource' => NonNullString::class,
            'llmDescription' => NonNullString::class,
            'llmSectionTitle' => NonNullString::class,
            'llmSectionDescription' => NonNullString::class,
            'frontMatterFields' => JsonList::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $setting) {
            $setting->sortOrder ??= (int) static::where('siteId', $setting->siteId)->max('sortOrder') + 1;
        });

        static::saved(fn () => MarkdownCache::flush());
    }

    public function hasTitle(): bool
    {
        return $this->llmTitleSource !== 'custom' || $this->llmTitle !== '';
    }

    public function hasDescription(): bool
    {
        return $this->llmDescriptionSource !== 'custom' || $this->llmDescription !== '';
    }
}
