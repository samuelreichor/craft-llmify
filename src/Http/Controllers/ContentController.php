<?php

namespace SamuelReichor\Llmify\Http\Controllers;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\HiddenField;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\Ui\UiPayload;
use CraftCms\Cms\Ui\UiResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use SamuelReichor\Llmify\Cp\CpUi;
use SamuelReichor\Llmify\Enums\Permission;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Http\Requests\SaveContentSettingsRequest;
use SamuelReichor\Llmify\Services\FieldDiscoveryService;
use SamuelReichor\Llmify\Services\SettingsService;
use Symfony\Component\HttpFoundation\Response;

class ContentController
{
    use RespondsWithFlash;

    public function __construct(
        private readonly UiResolver $uiResolver,
        private readonly SettingsService $settings,
        private readonly ContentGroups $groups,
        private readonly FieldDiscoveryService $fieldDiscovery,
    ) {}

    public function index(): CpScreenResponse
    {
        $site = CpUi::scopeToSite();
        $rows = [];

        foreach ($this->settings->getContentSettings($site->id) as $setting) {
            $type = $this->groups->for($setting->elementType);
            $name = $type?->name($setting->groupId);

            if ($name === null || ! $type->hasUrlsInSite($setting->groupId, $site->id)) {
                continue;
            }

            $rows[] = [
                'id' => $setting->id,
                '_status' => $setting->enabled,
                'name' => [
                    'label' => $name,
                    'url' => Url::cpUrl("llmify/content/{$setting->groupId}", ['elementType' => $setting->elementType, 'site' => $site->handle]),
                ],
                'elements' => $type->query($setting->groupId, $site->id)->status('enabled')->count(),
                'type' => $type->typeLabel($setting->groupId),
                'llmTitle' => self::yesNo($setting->hasTitle()),
                'llmDescription' => self::yesNo($setting->hasDescription()),
            ];
        }

        $table = Table::make('llmify-content')
            ->columns([
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'elements', 'label' => 'Elements', 'thin' => true],
                ['key' => 'type', 'label' => 'Type', 'thin' => true],
                ['key' => 'llmTitle', 'label' => 'LLM Title', 'thin' => true],
                ['key' => 'llmDescription', 'label' => 'LLM Description', 'thin' => true],
            ])
            ->rows($rows)
            ->emptyMessage('No content settings exist yet.')
            ->reorderable(Url::actionUrl('llmify/content/reorder', ['site' => $site->handle]));

        return new CpScreenResponse()
            ->title('Content Settings')
            ->selectedSubnavItem('content')
            ->addCrumb('LLMify', 'llmify')
            ->ui(Ui::make(array_values(array_filter([CpUi::disabledNotice(), $table]))));
    }

    public function editSection(Request $request, int $sectionId): CpScreenResponse
    {
        $site = CpUi::scopeToSite();
        $elementType = (string) $request->query('elementType', Entry::class);
        $name = $this->groups->for($elementType)?->name($sectionId);
        abort_if($name === null, 404, 'Section not found');

        $settings = $this->settings->getContentSetting($sectionId, $site->id, $elementType);
        $copyFrom = CpUi::copyFromSite($request->integer('copyFrom'));
        $source = $copyFrom ? $this->settings->getContentSetting($sectionId, $copyFrom->id, $elementType) : $settings;

        $values = [
            ...$source->only([
                'enabled', 'llmSectionTitle', 'llmSectionDescription', 'llmTitle', 'llmDescription', 'overrideFrontMatter',
            ]),
            'contentId' => $settings->id,
            'groupId' => $sectionId,
            'siteId' => $site->id,
            'elementType' => $elementType,
            'llmTitleSource' => $source->llmTitleSource ?: 'custom',
            'llmDescriptionSource' => $source->llmDescriptionSource ?: 'custom',
            'frontMatterFields' => $source->overrideFrontMatter && $source->frontMatterFields
                ? $source->frontMatterFields
                : $this->settings->getGlobalSetting($site->id)->frontMatterFields,
        ];

        $formActions = CpUi::copyFromMenuItems("llmify/content/{$sectionId}", $site, ['elementType' => $elementType]);
        if (Permission::EditSite->allowed()) {
            array_unshift($formActions, ['label' => 'Site Settings', 'href' => Url::cpUrl('llmify/globals', ['site' => $site->handle])]);
        }

        return new CpScreenResponse()
            ->title("Edit LLM Settings for: {$name}")
            ->selectedSubnavItem('content')
            ->addCrumb('LLMify', 'llmify')
            ->addCrumb('Content', "llmify/content?site={$site->handle}")
            ->ui($this->sectionUi($values, $copyFrom?->name), props: [
                'formActions' => $formActions,
                'submit' => ['method' => 'post', 'url' => Url::actionUrl('llmify/content/save-section-settings')],
                'refreshUrl' => Url::actionUrl('llmify/content/render-section-ui'),
            ]);
    }

    public function renderSectionUi(Request $request): JsonResponse
    {
        return new JsonResponse(['ui' => $this->sectionUi($request->array('values'))]);
    }

    public function saveSectionSettings(SaveContentSettingsRequest $request): Response
    {
        $this->settings
            ->getContentSetting($request->integer('groupId'), $request->integer('siteId'), $request->elementType())
            ->fill($request->settings())
            ->save();

        return $this->asSuccess('Content Setting saved.');
    }

    public function reorder(Request $request): Response
    {
        $ids = $request->input('ids');
        if (is_string($ids)) {
            $ids = Json::decode($ids);
        }
        abort_if(! is_array($ids), 400, 'Invalid reorder payload.');

        $this->settings->reorderContentSettings($ids, CpUi::requestedSite()->id);

        return $this->asSuccess('Content settings reordered.');
    }

    public function redirect(): RedirectResponse
    {
        return redirect(Url::cpUrl(Permission::ViewDashboard->allowed() ? 'llmify/dashboard' : 'llmify/content'));
    }

    private function sectionUi(array $values, ?string $copiedFrom = null): UiPayload
    {
        $layouts = $this->groups->for((string) ($values['elementType'] ?? Entry::class))?->fieldLayouts((int) ($values['groupId'] ?? 0)) ?? [];
        $sourceOptions = $this->fieldDiscovery->getSourceOptions($layouts);
        $frontMatterOptions = $this->fieldDiscovery->getFrontMatterOptions($layouts);

        $nodes = [
            CpUi::disabledNotice(),
            CpUi::copiedNotice($copiedFrom),
            HiddenField::make('contentId'),
            HiddenField::make('groupId'),
            HiddenField::make('siteId'),
            HiddenField::make('elementType'),
            Heading::make('section-heading', 'Section Settings'),
            Field::make('Enable for Section', Lightswitch::make('enabled'))
                ->instructions('Activates or deactivates LLM processing for all elements within this group for the current site. If turned off, no content from this group will be processed.'),
            Field::make('Section Title', Text::make('llmSectionTitle'))
                ->instructions('Section heading in `llms.txt`. Supports Twig, e.g. `{name}` for the section name.'),
            Field::make('Section Description', Text::make('llmSectionDescription'))
                ->instructions('Short section description. Supports Twig, e.g. `{name}`.'),
            Heading::make('element-heading', 'Default Element Settings'),
            Field::make('Default Title Source', Choice::make('llmTitleSource')->options($sourceOptions)->reactive())
                ->instructions('Field to use as the element title, or `Custom` for a manual value.'),
            Field::make('Default Title', Text::make('llmTitle'))
                ->instructions('Supports Twig, e.g. `{title}` or `{author.fullName}`.')
                ->visible(($values['llmTitleSource'] ?? 'custom') === 'custom'),
            Field::make('Default Description Source', Choice::make('llmDescriptionSource')->options($sourceOptions)->reactive())
                ->instructions('Field to use as the element description, or `Custom` for a manual value.'),
            Field::make('Default Description', Text::make('llmDescription'))
                ->instructions('Supports Twig, e.g. `{title}` or `{author.fullName}`.')
                ->visible(($values['llmDescriptionSource'] ?? 'custom') === 'custom'),
            Heading::make('front-matter-heading', 'Front Matter Settings'),
            Field::make('Override Front Matter', Lightswitch::make('overrideFrontMatter')->reactive())
                ->instructions('Enable to override the site-level front matter settings for all elements in this group.'),
            Field::make('Front Matter Fields', CpUi::frontMatterTable('frontMatterFields', $frontMatterOptions))
                ->instructions('Which fields to include in the YAML front matter for markdown pages in this group.')
                ->visible((bool) ($values['overrideFrontMatter'] ?? false)),
        ];

        return $this->uiResolver->resolve(Ui::make(array_values(array_filter($nodes))), new UiContext(values: $values, refreshable: true));
    }

    private static function yesNo(bool $value): array
    {
        return $value ? ['icon' => 'check', 'label' => 'Yes'] : ['icon' => 'xmark', 'label' => 'No'];
    }
}
