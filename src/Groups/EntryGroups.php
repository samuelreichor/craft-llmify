<?php

namespace SamuelReichor\Llmify\Groups;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Support\Facades\Sections;

class EntryGroups implements ContentGroupType
{
    public function elementType(): string
    {
        return Entry::class;
    }

    public function handle(): string
    {
        return 'entries';
    }

    public function supports(ElementInterface $element): bool
    {
        return $element instanceof Entry;
    }

    public function groupId(ElementInterface $element): ?int
    {
        return $element instanceof Entry ? $element->sectionId : null;
    }

    public function groupIds(): array
    {
        return array_map(fn (Section $section) => $section->id, Sections::getAllSections()->all());
    }

    public function name(int $groupId): ?string
    {
        return $this->group($groupId)?->name;
    }

    public function typeLabel(int $groupId): ?string
    {
        $section = $this->group($groupId);

        return $section ? ucfirst($section->type->value) : null;
    }

    public function group(int $groupId): ?Section
    {
        return Sections::getSectionById($groupId);
    }

    public function hasUrlsInSite(int $groupId, int $siteId): bool
    {
        return $this->group($groupId)?->getSiteSettings()[$siteId]->hasUrls ?? false;
    }

    public function fieldLayouts(int $groupId): array
    {
        return array_map(fn ($entryType) => $entryType->getFieldLayout(), $this->group($groupId)?->getEntryTypes() ?? []);
    }

    public function query(int|array $groupId, int $siteId): mixed
    {
        return Entry::find()->sectionId($groupId)->siteId($siteId);
    }

    public function findByUri(string $uri, int $siteId): ?ElementInterface
    {
        return Entry::find()->uri($uri)->siteId($siteId)->one();
    }
}
