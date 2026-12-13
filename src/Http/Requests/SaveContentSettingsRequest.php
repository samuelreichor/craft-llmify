<?php

namespace SamuelReichor\Llmify\Http\Requests;

use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Foundation\Http\FormRequest;

class SaveContentSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'groupId' => ['required', 'integer'],
            'siteId' => ['required', 'integer'],
            'elementType' => ['nullable', 'string'],
            'llmTitleSource' => ['nullable', 'string'],
            'llmTitle' => ['nullable', 'string'],
            'llmDescriptionSource' => ['nullable', 'string'],
            'llmDescription' => ['nullable', 'string'],
            'llmSectionTitle' => ['nullable', 'string'],
            'llmSectionDescription' => ['nullable', 'string'],
            'frontMatterFields' => ['nullable', 'array'],
        ];
    }

    public function elementType(): string
    {
        return $this->string('elementType', Entry::class)->toString() ?: Entry::class;
    }

    /**
     * The settings to save. A custom title or description is only kept while
     * its source is `custom`.
     */
    public function settings(): array
    {
        $titleSource = (string) $this->validated('llmTitleSource');
        $descriptionSource = (string) $this->validated('llmDescriptionSource');

        return [
            'enabled' => $this->boolean('enabled'),
            'llmTitleSource' => $titleSource,
            'llmTitle' => $titleSource === 'custom' ? $this->validated('llmTitle') : '',
            'llmDescriptionSource' => $descriptionSource,
            'llmDescription' => $descriptionSource === 'custom' ? $this->validated('llmDescription') : '',
            'llmSectionTitle' => $this->validated('llmSectionTitle'),
            'llmSectionDescription' => $this->validated('llmSectionDescription'),
            'overrideFrontMatter' => $this->boolean('overrideFrontMatter'),
            'frontMatterFields' => $this->validated('frontMatterFields', []),
        ];
    }
}
