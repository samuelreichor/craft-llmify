<?php

namespace SamuelReichor\Llmify\Listeners;

use CraftCms\Cms\Element\Events\ElementPreviewTargetsResolving;
use CraftCms\Cms\Entry\Events\EntryMetaFieldsResolving;
use CraftCms\Cms\Ui\Contracts\Node;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Services\MarkdownUrls;
use SamuelReichor\Llmify\Services\SidebarService;

use function CraftCms\Cms\t;

class AddEntryEditorUi
{
    public function __construct(
        private readonly SidebarService $sidebar,
        private readonly ContentGroups $groups,
        private readonly MarkdownUrls $urls,
    ) {}

    public function subscribe(): array
    {
        return [
            EntryMetaFieldsResolving::class => 'sidebar',
            ElementPreviewTargetsResolving::class => 'previewTarget',
        ];
    }

    public function sidebar(EntryMetaFieldsResolving $event): void
    {
        // The event also fires for the legacy HTML sidebar, which takes strings.
        if ($event->fields && ! $event->fields[array_key_first($event->fields)] instanceof Node) {
            return;
        }

        $event->fields['llmify'] = $this->sidebar->getSidebarNode($event->entry);
    }

    public function previewTarget(ElementPreviewTargetsResolving $event): void
    {
        $element = $event->element;

        if ($element->uri !== null && $this->groups->supports($element)) {
            $event->previewTargets[] = [
                'label' => '📄 '.t('Markdown Preview', category: 'llmify'),
                'url' => $this->urls->forUri($element->uri, $element->siteId),
            ];
        }
    }
}
