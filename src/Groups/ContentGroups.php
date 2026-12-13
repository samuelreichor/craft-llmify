<?php

namespace SamuelReichor\Llmify\Groups;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Facades\Plugins;

/**
 * The element types LLMify serves in this installation.
 */
class ContentGroups
{
    /**
     * @var ContentGroupType[]
     */
    private array $types;

    public function __construct()
    {
        $this->types = [new EntryGroups];

        if (Plugins::getPlugin('commerce')?->isInstalled) {
            $this->types[] = new ProductGroups;
        }
    }

    /**
     * @return ContentGroupType[]
     */
    public function all(): array
    {
        return $this->types;
    }

    public function for(string $elementType): ?ContentGroupType
    {
        foreach ($this->types as $type) {
            if ($type->elementType() === $elementType) {
                return $type;
            }
        }

        return null;
    }

    public function forElement(ElementInterface $element): ?ContentGroupType
    {
        foreach ($this->types as $type) {
            if ($type->supports($element)) {
                return $type;
            }
        }

        return null;
    }

    public function supports(ElementInterface $element): bool
    {
        return $this->forElement($element) !== null;
    }

    public function findByUri(string $uri, int $siteId): ?ElementInterface
    {
        foreach ($this->types as $type) {
            if ($element = $type->findByUri($uri, $siteId)) {
                return $element;
            }
        }

        return null;
    }
}
