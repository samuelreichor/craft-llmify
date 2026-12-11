<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\LegacyAssets\AdminTableAsset;
use CraftCms\Cms\View\LegacyAssets\InternalAssetRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\models\ContentSettings;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\PermissionService;

use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

class ContentController
{
    use RespondsWithFlash;

    public function index(): Response
    {
        PermissionService::requireEditContentSettings();

        $currentSiteId = Llmify::getInstance()->helper->getCurrentCpSiteId();
        $contentSettings = Llmify::getInstance()->settings->getContentSettingsBySiteId($currentSiteId);

        $settings = [];
        foreach ($contentSettings as $setting) {
            $groupName = null;
            $groupType = null;
            $elementCount = 0;

            if (!HelperService::groupHasUrlsInSite($setting->groupId, $currentSiteId, $setting->elementType)) {
                continue;
            }

            if ($setting->elementType === Entry::class) {
                $section = Sections::getSectionById($setting->groupId);
                if ($section) {
                    $groupName = $section->name;
                    $groupType = ucfirst($section->type->value);
                    $elementCount = Entry::find()->sectionId($setting->groupId)->status('enabled')->count();
                }
            } elseif (HelperService::isCommerceInstalled() && $setting->elementType === \craft\commerce\elements\Product::class) {
                $productType = \craft\commerce\Plugin::getInstance()->getProductTypes()->getProductTypeById($setting->groupId);
                if ($productType) {
                    $groupName = $productType->name;
                    $groupType = 'Product';
                    $elementCount = \craft\commerce\elements\Product::find()->typeId($setting->groupId)->status('enabled')->count();
                }
            }

            if ($groupName) {
                $settings[] = [
                    'id' => $setting->id,
                    'status' => $setting->enabled,
                    'url' => Url::cpUrl("llmify/content/{$setting->groupId}", ['elementType' => $setting->elementType]),
                    'title' => $groupName,
                    'type' => $groupType,
                    'entries' => $elementCount,
                    'llmTitle' => $setting->llmTitleSource !== 'custom' || $setting->llmTitle,
                    'llmDescription' => $setting->llmDescriptionSource !== 'custom' || $setting->llmDescription,
                ];
            }
        }

        // The reorderable section table is built with Craft's Vue admin table.
        app(InternalAssetRegistry::class)->register(AdminTableAsset::class);

        return response(template('llmify/settings/content/index', [
            'settings' => $settings,
        ]));
    }

    public function editSection(Request $request, int $sectionId): Response
    {
        PermissionService::requireEditContentSettings();

        $elementType = (string)$request->query('elementType', Entry::class);
        $contentSettings = Llmify::getInstance()->settings;
        $currentSiteId = Llmify::getInstance()->helper->getCurrentCpSiteId();
        $fieldDiscovery = Llmify::getInstance()->fieldDiscovery;

        $sectionSettings = $contentSettings->getContentSetting($sectionId, $currentSiteId, $elementType);

        $copyFromSiteId = $request->integer('copyFrom');
        if ($copyFromSiteId && Sites::getEditableSiteIds()->contains($copyFromSiteId)) {
            $sectionSettings = $contentSettings->getContentSetting($sectionId, $copyFromSiteId, $elementType);
            Flash::notice(t('Settings copied. Review and save to apply.'));
        }

        $groupName = '';
        $textFieldOptions = [];
        $frontMatterFieldOptions = [];

        if ($elementType === Entry::class) {
            $section = Sections::getSectionById($sectionId);
            $groupName = $section ? $section->name : '';
            $textFieldOptions = $section ? $fieldDiscovery->getSourceOptions($section) : [];
            $frontMatterFieldOptions = $section ? $fieldDiscovery->getFrontMatterOptions($section) : [];
        } elseif (HelperService::isCommerceInstalled() && $elementType === \craft\commerce\elements\Product::class) {
            $productType = \craft\commerce\Plugin::getInstance()->getProductTypes()->getProductTypeById($sectionId);
            $groupName = $productType ? $productType->name : '';
            $textFieldOptions = $productType ? $fieldDiscovery->getSourceOptions($productType) : [];
            $frontMatterFieldOptions = $productType ? $fieldDiscovery->getFrontMatterOptions(null, null, $productType) : [];
        }

        // Get inherited front matter fields from site settings
        $globalSettings = Llmify::getInstance()->settings->getGlobalSetting($currentSiteId);
        $inheritedFrontMatterFields = $globalSettings->frontMatterFields;

        return response(template('llmify/settings/content/edit', [
            'groupName' => $groupName,
            'elementType' => $elementType,
            'textFieldOptions' => $textFieldOptions,
            'frontMatterFieldOptions' => $frontMatterFieldOptions,
            'settings' => $sectionSettings,
            'siteId' => $currentSiteId,
            'inheritedFrontMatterFields' => $inheritedFrontMatterFields,
        ]));
    }

    public function saveSectionSettings(Request $request): Response
    {
        PermissionService::requireEditContentSettings();

        $settingService = Llmify::getInstance()->settings;
        $groupId = (int)$request->input('groupId');
        $siteId = (int)$request->input('siteId');
        $elementType = (string)$request->input('elementType', Entry::class);

        if ($request->input('contentId')) {
            $content = $settingService->getContentSetting($groupId, $siteId, $elementType);
        } else {
            $content = new ContentSettings();
            $content->siteId = $siteId;
        }

        $content->enabled = (bool)$request->input('enabled');
        $content->llmTitleSource = (string)$request->input('llmTitleSource');
        $content->llmTitle = (string)$request->input('llmTitle');
        $content->llmDescription = (string)$request->input('llmDescription');
        $content->llmDescriptionSource = (string)$request->input('llmDescriptionSource');
        $content->llmSectionTitle = (string)$request->input('llmSectionTitle');
        $content->llmSectionDescription = (string)$request->input('llmSectionDescription');
        $content->overrideFrontMatter = (bool)$request->input('overrideFrontMatter');
        $content->frontMatterFields = $request->input('frontMatterFields') ?? [];
        $content->groupId = $groupId;
        $content->elementType = $elementType;

        if (!$settingService->saveContentSettings($content)) {
            return $this->asFailure(t("Couldn't save Content Setting."));
        }

        return $this->asSuccess(t('Content Setting saved.'));
    }

    public function reorder(Request $request): Response
    {
        PermissionService::requireEditContentSettings();

        $ids = Json::decode((string)$request->input('ids'));
        abort_if(!is_array($ids), 400, 'Invalid reorder payload.');

        $siteId = Llmify::getInstance()->helper->getCurrentCpSiteId();
        Llmify::getInstance()->settings->reorderContentSettings($ids, $siteId);

        return $this->asJsonSuccess();
    }

    public function redirect(): RedirectResponse
    {
        return redirect(Url::cpUrl(currentUser()?->can(Constants::PERMISSION_VIEW_DASHBOARD)
            ? 'llmify/dashboard'
            : 'llmify/content'));
    }
}
