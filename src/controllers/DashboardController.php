<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Nodes\Callout;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\View\TemplateMode;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\cp\CpUi;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\PermissionService;

use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\template;

class DashboardController
{
    public function index(): CpScreenResponse
    {
        PermissionService::requireViewDashboard();

        $site = CpUi::scopeToSite();
        $dashboard = Llmify::getInstance()->dashboard;
        $user = currentUser();
        $pluginChecks = $dashboard->getPluginSettingsChecks();

        $html = template('llmify/dashboard/index', [
            'pluginChecks' => $pluginChecks,
            'siteSetup' => $dashboard->getSiteSetupData($site->id),
            'contentSetup' => $dashboard->getContentSetupData($site->id),
            'markdownStats' => $dashboard->getMarkdownStats($site->id),
            'pluginSettingsUrl' => $user?->admin ? Url::cpUrl('llmify/settings') : null,
            'siteSettingsUrl' => $user?->can(Constants::PERMISSION_EDIT_SITE) ? Url::cpUrl('llmify/globals', ['site' => $site->handle]) : null,
            'utilitiesUrl' => PermissionService::canGenerate() || PermissionService::canClear() ? Url::cpUrl('utilities/llmify') : null,
        ], TemplateMode::Cp);

        $prefixNotice = null;
        if ($pluginChecks['markdownUrlPrefix'] !== '') {
            $prefixNotice = Callout::make('llmify-prefix', "The Markdown URL Prefix is set to `{$pluginChecks['markdownUrlPrefix']}`. The llms.txt spec expects the markdown version of a page at the same URL with `.md` appended (eg. `/about.md`). Leave the prefix empty to follow the spec.")
                ->variant('warning');
        }

        return new CpScreenResponse()
            ->title('Dashboard')
            ->selectedSubnavItem('dashboard')
            ->addCrumb('LLMify', 'llmify')
            ->ui(Ui::make(array_values(array_filter([
                CpUi::disabledNotice(),
                $prefixNotice,
                TemplateContent::make('llmify-dashboard', $html)->trusted(),
            ]))), props: ['contentMaxWidth' => false]);
    }
}
