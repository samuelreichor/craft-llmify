<?php

namespace samuelreichor\llmify\controllers;

use Symfony\Component\HttpFoundation\Response;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\PermissionService;

use function CraftCms\Cms\template;

class DashboardController
{
    public function index(): Response
    {
        PermissionService::requireViewDashboard();

        $dashboard = Llmify::getInstance()->dashboard;
        $currentSiteId = Llmify::getInstance()->helper->getCurrentCpSiteId();

        return response(template('llmify/settings/dashboard/index', [
            'currentSiteId' => $currentSiteId,
            'pluginChecks' => $dashboard->getPluginSettingsChecks(),
            'siteSetup' => $dashboard->getSiteSetupData($currentSiteId),
            'contentSetup' => $dashboard->getContentSetupData($currentSiteId),
            'markdownStats' => $dashboard->getMarkdownStats($currentSiteId),
        ]));
    }
}
