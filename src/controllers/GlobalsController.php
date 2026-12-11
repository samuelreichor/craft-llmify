<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Flash;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\PermissionService;

use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

class GlobalsController
{
    use RespondsWithFlash;

    public function index(Request $request): Response
    {
        PermissionService::requireEditSiteSettings();

        $currentSiteId = Llmify::getInstance()->helper->getCurrentCpSiteId();
        $globalSettings = Llmify::getInstance()->settings;
        $settings = $globalSettings->getGlobalSetting($currentSiteId);
        $frontMatterFieldOptions = Llmify::getInstance()->fieldDiscovery->getFrontMatterOptions();

        $copyFromSiteId = $request->integer('copyFrom');
        if ($copyFromSiteId && Sites::getEditableSiteIds()->contains($copyFromSiteId)) {
            $settings = $globalSettings->getGlobalSetting($copyFromSiteId);
            Flash::notice(t('Settings copied. Review and save to apply.'));
        }

        // While no custom links are stored, the table follows SEOmatic's
        // "Same As URLs".
        if (empty($settings->socialLinks)) {
            $settings->socialLinks = HelperService::getSeomaticSocialLinks($currentSiteId);
        }

        return response(template('llmify/settings/globals/index', [
            'settings' => $settings,
            'siteId' => $currentSiteId,
            'frontMatterFieldOptions' => $frontMatterFieldOptions,
        ]));
    }

    public function saveSettings(Request $request): Response
    {
        PermissionService::requireEditSiteSettings();

        $siteId = (int)$request->input('siteId');
        $settingService = Llmify::getInstance()->settings;
        $globalSetting = $settingService->getGlobalSetting($siteId);

        $globalSetting->enabled = (bool)$request->input('enabled');
        $globalSetting->enableLlmsTxt = (bool)$request->input('enableLlmsTxt');
        $globalSetting->llmTitle = (string)$request->input('llmTitle');
        $globalSetting->llmDescription = (string)$request->input('llmDescription');
        $globalSetting->llmNote = (string)$request->input('llmNote');
        $globalSetting->includeSocialLinks = (bool)$request->input('includeSocialLinks', $globalSetting->includeSocialLinks);
        $globalSetting->socialLinks = HelperService::normalizeSocialLinks($request->input('socialLinks'), $siteId);
        $globalSetting->frontMatterFields = $request->input('frontMatterFields') ?? [];

        if (!$settingService->saveGlobalSettings($globalSetting)) {
            return $this->asFailure(t('Couldn’t save Global Setting.'));
        }

        return $this->asSuccess(t('Global Setting saved.'));
    }
}
