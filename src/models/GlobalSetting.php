<?php

namespace SamuelReichor\Llmify\Models;

use CraftCms\Cms\Shared\BaseModel;
use SamuelReichor\Llmify\Models\Casts\JsonList;
use SamuelReichor\Llmify\Models\Casts\NonNullString;
use SamuelReichor\Llmify\Services\MarkdownCache;

/**
 * LLMify settings of a site.
 *
 * @property int $siteId
 * @property bool $enabled
 * @property bool $enableLlmsTxt
 * @property string $llmTitle
 * @property string $llmDescription
 * @property string $llmNote
 * @property bool $includeSocialLinks
 * @property array<int, array{siteName: string, url: string}> $socialLinks
 * @property array<int, array{handle: string, enabled: bool, label: string}> $frontMatterFields
 */
class GlobalSetting extends BaseModel
{
    public const DEFAULT_FRONT_MATTER_FIELDS = [
        ['handle' => 'builtin:title', 'enabled' => false, 'label' => 'title'],
        ['handle' => 'builtin:description', 'enabled' => false, 'label' => 'description'],
        ['handle' => 'builtin:url', 'enabled' => false, 'label' => 'url'],
        ['handle' => 'builtin:date_modified', 'enabled' => false, 'label' => 'date_modified'],
    ];

    protected $table = 'llmify_globals';

    protected $primaryKey = 'siteId';

    public $incrementing = false;

    protected $attributes = [
        'enabled' => true,
        'enableLlmsTxt' => true,
        'llmTitle' => '',
        'llmDescription' => '',
        'llmNote' => '',
        'includeSocialLinks' => false,
    ];

    protected function casts(): array
    {
        return [
            'siteId' => 'integer',
            'enabled' => 'boolean',
            'enableLlmsTxt' => 'boolean',
            'includeSocialLinks' => 'boolean',
            'llmTitle' => NonNullString::class,
            'llmDescription' => NonNullString::class,
            'llmNote' => NonNullString::class,
            'socialLinks' => JsonList::class,
            'frontMatterFields' => JsonList::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $setting) {
            if ($setting->getAttributes()['frontMatterFields'] ?? null) {
                return;
            }

            $setting->frontMatterFields = self::DEFAULT_FRONT_MATTER_FIELDS;
        });

        static::saved(fn () => MarkdownCache::flush());
    }

    public function servesLlmsTxt(): bool
    {
        return $this->enabled && $this->enableLlmsTxt;
    }
}
