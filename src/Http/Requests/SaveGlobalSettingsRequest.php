<?php

namespace SamuelReichor\Llmify\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use SamuelReichor\Llmify\Integrations\Seomatic;

class SaveGlobalSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'siteId' => ['required', 'integer'],
            'llmTitle' => ['nullable', 'string'],
            'llmDescription' => ['nullable', 'string'],
            'llmNote' => ['nullable', 'string'],
            'socialLinks' => ['nullable', 'array'],
            'frontMatterFields' => ['nullable', 'array'],
        ];
    }

    public function settings(): array
    {
        return [
            'enabled' => $this->boolean('enabled'),
            'enableLlmsTxt' => $this->boolean('enableLlmsTxt'),
            'llmTitle' => $this->validated('llmTitle'),
            'llmDescription' => $this->validated('llmDescription'),
            'llmNote' => $this->validated('llmNote'),
            'includeSocialLinks' => $this->boolean('includeSocialLinks'),
            'socialLinks' => $this->socialLinks(),
            'frontMatterFields' => $this->validated('frontMatterFields', []),
        ];
    }

    /**
     * Rows that still match SEOmatic's "Same As URLs" are not stored, so the
     * table keeps following SEOmatic until the user changes something.
     */
    private function socialLinks(): array
    {
        $links = collect($this->validated('socialLinks', []))
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => ['siteName' => trim((string) ($row['siteName'] ?? '')), 'url' => trim((string) ($row['url'] ?? ''))])
            ->reject(fn (array $link) => $link['siteName'] === '' && $link['url'] === '')
            ->values()
            ->all();

        return $links === Seomatic::socialLinks($this->integer('siteId')) ? [] : $links;
    }
}
