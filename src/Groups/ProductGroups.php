<?php

namespace SamuelReichor\Llmify\Groups;

use craft\commerce\elements\Product;
use craft\commerce\Plugin as Commerce;
use CraftCms\Cms\Element\Contracts\ElementInterface;

/**
 * Only registered while Craft Commerce is installed.
 */
class ProductGroups implements ContentGroupType
{
    public function elementType(): string
    {
        return Product::class;
    }

    public function handle(): string
    {
        return 'products';
    }

    public function supports(ElementInterface $element): bool
    {
        return $element instanceof Product;
    }

    public function groupId(ElementInterface $element): ?int
    {
        return $element instanceof Product ? $element->typeId : null;
    }

    public function groupIds(): array
    {
        return array_map(fn ($productType) => $productType->id, Commerce::getInstance()->getProductTypes()->getAllProductTypes());
    }

    public function name(int $groupId): ?string
    {
        return $this->group($groupId)?->name;
    }

    public function typeLabel(int $groupId): ?string
    {
        return $this->group($groupId) ? 'Product' : null;
    }

    public function group(int $groupId): ?object
    {
        return Commerce::getInstance()->getProductTypes()->getProductTypeById($groupId);
    }

    public function hasUrlsInSite(int $groupId, int $siteId): bool
    {
        return $this->group($groupId)?->getSiteSettings()[$siteId]->hasUrls ?? false;
    }

    public function fieldLayouts(int $groupId): array
    {
        $layout = $this->group($groupId)?->getFieldLayout();

        return $layout ? [$layout] : [];
    }

    public function query(int|array $groupId, int $siteId): mixed
    {
        return Product::find()->typeId($groupId)->siteId($siteId);
    }

    public function findByUri(string $uri, int $siteId): ?ElementInterface
    {
        return Product::find()->uri($uri)->siteId($siteId)->one();
    }
}
