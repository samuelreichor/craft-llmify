<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Callout;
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
use Illuminate\Validation\ValidationException;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\cp\CpUi;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\models\ContentSettings;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\PermissionService;
use Symfony\Component\HttpFoundation\Response;

use function CraftCms\Cms\currentUser;

class ContentController
{
    use RespondsWithFlash;

    public function __construct(
        private readonly UiResolver $uiResolver,
    ) {
    }

    public function index(): CpScreenResponse
    {
        PermissionService::requireEditContentSettings();

        $site = CpUi::scopeToSite();
        $rows = [];

        foreach (Llmify::getInstance()->settings->getContentSettingsBySiteId($site->id) as $setting) {
            if (!HelperService::groupHasUrlsInSite($setting->groupId, $site->id, $setting->elementType)) {
                continue;
            }

            $group = $this->group($setting->groupId, $setting->elementType);
            if ($group === null) {
                continue;
            }

            $rows[] = [
                'id' => $setting->id,
                '_status' => $setting->enabled,
                'name' => [
                    'label' => $group['name'],
                    'url' => Url::cpUrl("llmify/content/{$setting->groupId}", ['elementType' => $setting->elementType, 'site' => $site->handle]),
                ],
                'elements' => $group['count'],
                'type' => $group['type'],
                'llmTitle' => self::yesNo($setting->llmTitleSource !== 'custom' || $setting->llmTitle !== ''),
                'llmDescription' => self::yesNo($setting->llmDescriptionSource !== 'custom' || $setting->llmDescription !== ''),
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
        PermissionService::requireEditContentSettings();

        $site = CpUi::scopeToSite();
        $elementType = (string)$request->query('elementType', Entry::class);
        $group = $this->group($sectionId, $elementType);
        abort_if($group === null, 404, 'Section not found');

        $settingsService = Llmify::getInstance()->settings;
        $settings = $settingsService->getContentSetting($sectionId, $site->id, $elementType);
        $copiedFrom = null;

        $copyFromSiteId = $request->integer('copyFrom');
        if ($copyFromSiteId && Sites::getEditableSiteIds()->contains($copyFromSiteId)) {
            $copy = $settingsService->getContentSetting($sectionId, $copyFromSiteId, $elementType);
            $copy->id = $settings->id;
            $copy->siteId = $site->id;
            $settings = $copy;
            $copiedFrom = Sites::getSiteById($copyFromSiteId)?->name;
        }

        $values = [
            'contentId' => $settings->id,
            'groupId' => $sectionId,
            'siteId' => $site->id,
            'elementType' => $elementType,
            'enabled' => $settings->enabled,
            'llmSectionTitle' => $settings->llmSectionTitle,
            'llmSectionDescription' => $settings->llmSectionDescription,
            'llmTitleSource' => $settings->llmTitleSource ?: 'custom',
            'llmTitle' => $settings->llmTitle,
            'llmDescriptionSource' => $settings->llmDescriptionSource ?: 'custom',
            'llmDescription' => $settings->llmDescription,
            'overrideFrontMatter' => $settings->overrideFrontMatter,
            'frontMatterFields' => array_values($settings->overrideFrontMatter && $settings->frontMatterFields
                ? $settings->frontMatterFields
                : $settingsService->getGlobalSetting($site->id)->frontMatterFields),
        ];

        $formActions = CpUi::copyFromMenuItems("llmify/content/{$sectionId}", $site, ['elementType' => $elementType]);
        if (currentUser()?->can(Constants::PERMISSION_EDIT_SITE)) {
            array_unshift($formActions, ['label' => 'Site Settings', 'href' => Url::cpUrl('llmify/globals', ['site' => $site->handle])]);
        }

        return new CpScreenResponse()
            ->title("Edit LLM Settings for: {$group['name']}")
            ->selectedSubnavItem('content')
            ->addCrumb('LLMify', 'llmify')
            ->addCrumb('Content', "llmify/content?site={$site->handle}")
            ->ui($this->sectionUi($values, $copiedFrom), props: [
                'formActions' => $formActions,
                'submit' => ['method' => 'post', 'url' => Url::actionUrl('llmify/content/save-section-settings')],
                'refreshUrl' => Url::actionUrl('llmify/content/render-section-ui'),
            ]);
    }

    public function renderSectionUi(Request $request): JsonResponse
    {
        PermissionService::requireEditContentSettings();

        return new JsonResponse(['ui' => $this->sectionUi($request->array('values'))]);
    }

    public function saveSectionSettings(Request $request): Response
    {
        PermissionService::requireEditContentSettings();

        $settingService = Llmify::getInstance()->settings;
        $groupId = $request->integer('groupId');
        $siteId = $request->integer('siteId');
        $elementType = (string)$request->input('elementType', Entry::class);

        if ($request->input('contentId')) {
            $content = $settingService->getContentSetting($groupId, $siteId, $elementType);
        } else {
            $content = new ContentSettings();
            $content->siteId = $siteId;
        }

        $content->enabled = $request->boolean('enabled');
        $content->llmTitleSource = (string)$request->input('llmTitleSource');
        $content->llmTitle = $content->llmTitleSource === 'custom' ? (string)$request->input('llmTitle') : '';
        $content->llmDescriptionSource = (string)$request->input('llmDescriptionSource');
        $content->llmDescription = $content->llmDescriptionSource === 'custom' ? (string)$request->input('llmDescription') : '';
        $content->llmSectionTitle = (string)$request->input('llmSectionTitle');
        $content->llmSectionDescription = (string)$request->input('llmSectionDescription');
        $content->overrideFrontMatter = $request->boolean('overrideFrontMatter');
        $content->frontMatterFields = array_values($request->array('frontMatterFields'));
        $content->groupId = $groupId;
        $content->elementType = $elementType;

        if (!$settingService->saveContentSettings($content)) {
            throw ValidationException::withMessages($content->errors()->getMessages());
        }

        return $this->asSuccess('Content Setting saved.');
    }

    public function reorder(Request $request): Response
    {
        PermissionService::requireEditContentSettings();

        $ids = $request->input('ids');
        if (is_string($ids)) {
            $ids = Json::decode($ids);
        }
        abort_if(!is_array($ids), 400, 'Invalid reorder payload.');

        Llmify::getInstance()->settings->reorderContentSettings($ids, Llmify::getInstance()->helper->getCurrentCpSiteId());

        return $this->asSuccess('Content settings reordered.');
    }

    public function redirect(): RedirectResponse
    {
        return redirect(Url::cpUrl(currentUser()?->can(Constants::PERMISSION_VIEW_DASHBOARD)
            ? 'llmify/dashboard'
            : 'llmify/content'));
    }

    private function sectionUi(array $values, ?string $copiedFrom = null): UiPayload
    {
        $groupId = (int)($values['groupId'] ?? 0);
        $elementType = (string)($values['elementType'] ?? Entry::class);
        [$sourceOptions, $frontMatterOptions] = $this->fieldOptions($groupId, $elementType);

        $nodes = [
            CpUi::disabledNotice(),
            $copiedFrom ? Callout::make('llmify-copied', "Settings copied from {$copiedFrom}. Review and save to apply.") : null,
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
                ->visible((bool)($values['overrideFrontMatter'] ?? false)),
        ];

        return $this->uiResolver->resolve(Ui::make(array_values(array_filter($nodes))), new UiContext(values: $values, refreshable: true));
    }

    /**
     * @return array{name: string, type: string, count: int}|null
     */
    private function group(int $groupId, string $elementType): ?array
    {
        if ($elementType === Entry::class) {
            $section = Sections::getSectionById($groupId);

            return $section ? [
                'name' => $section->name,
                'type' => ucfirst($section->type->value),
                'count' => Entry::find()->sectionId($groupId)->status('enabled')->count(),
            ] : null;
        }

        if (HelperService::isCommerceInstalled() && $elementType === \craft\commerce\elements\Product::class) {
            $productType = \craft\commerce\Plugin::getInstance()->getProductTypes()->getProductTypeById($groupId);

            return $productType ? [
                'name' => $productType->name,
                'type' => 'Product',
                'count' => \craft\commerce\elements\Product::find()->typeId($groupId)->status('enabled')->count(),
            ] : null;
        }

        return null;
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function fieldOptions(int $groupId, string $elementType): array
    {
        $fieldDiscovery = Llmify::getInstance()->fieldDiscovery;

        if ($elementType === Entry::class && $section = Sections::getSectionById($groupId)) {
            return [
                CpUi::choiceOptions($fieldDiscovery->getSourceOptions($section)),
                $fieldDiscovery->getFrontMatterOptions($section),
            ];
        }

        if (HelperService::isCommerceInstalled() && $elementType === \craft\commerce\elements\Product::class) {
            $productType = \craft\commerce\Plugin::getInstance()->getProductTypes()->getProductTypeById($groupId);
            if ($productType) {
                return [
                    CpUi::choiceOptions($fieldDiscovery->getSourceOptions($productType)),
                    $fieldDiscovery->getFrontMatterOptions(null, null, $productType),
                ];
            }
        }

        return [[], []];
    }

    private static function yesNo(bool $value): array
    {
        return $value ? ['icon' => 'check', 'label' => 'Yes'] : ['icon' => 'xmark', 'label' => 'No'];
    }
}
