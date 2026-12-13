<?php

namespace SamuelReichor\Llmify\Groups;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\FieldLayout\FieldLayout;

/**
 * An element type LLMify serves, and the groups its content settings belong
 * to: sections for entries, product types for products.
 */
interface ContentGroupType
{
    /**
     * The element class content settings of this type store.
     */
    public function elementType(): string;

    /**
     * `entries` or `products`, as WebMCP reports it.
     */
    public function handle(): string;

    public function supports(ElementInterface $element): bool;

    public function groupId(ElementInterface $element): ?int;

    /**
     * @return int[]
     */
    public function groupIds(): array;

    public function name(int $groupId): ?string;

    /**
     * Shown in the type column of the content settings, e.g. `Channel`.
     */
    public function typeLabel(int $groupId): ?string;

    /**
     * The group itself, the object section titles are rendered with.
     */
    public function group(int $groupId): ?object;

    public function hasUrlsInSite(int $groupId, int $siteId): bool;

    /**
     * @return FieldLayout[] The layouts of the group's element types.
     */
    public function fieldLayouts(int $groupId): array;

    /**
     * @param  int|int[]  $groupId
     */
    public function query(int|array $groupId, int $siteId): mixed;

    public function findByUri(string $uri, int $siteId): ?ElementInterface;
}
