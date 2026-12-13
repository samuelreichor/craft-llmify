<?php

namespace SamuelReichor\Llmify\Http\Controllers;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Nodes\Callout;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\View\TemplateMode;
use SamuelReichor\Llmify\Cp\CpUi;
use SamuelReichor\Llmify\Enums\Permission;
use SamuelReichor\Llmify\Services\DashboardService;

use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\template;

class DashboardController
{
    public function index(DashboardService $dashboard): CpScreenResponse
    {
        $site = CpUi::scopeToSite();
        $pluginChecks = $dashboard->getPluginSettingsChecks();

        $html = template('llmify/dashboard/index', [
            'pluginChecks' => $pluginChecks,
            'siteSetup' => $dashboard->getSiteSetupData($site->id),
            'contentSetup' => $dashboard->getContentSetupData($site->id),
            'markdownStats' => $dashboard->getMarkdownStats($site->id),
            'pluginSettingsUrl' => currentUser()?->isAdmin() ? Url::cpUrl('llmify/settings') : null,
            'siteSettingsUrl' => Permission::EditSite->allowed() ? Url::cpUrl('llmify/globals', ['site' => $site->handle]) : null,
            'utilitiesUrl' => Permission::Generate->allowed() || Permission::Clear->allowed() ? Url::cpUrl('utilities/llmify') : null,
        ], TemplateMode::Cp);

        $prefix = $pluginChecks['markdownUrlPrefix'];
        $prefixNotice = $prefix !== ''
            ? Callout::make('llmify-prefix', "The Markdown URL Prefix is set to `{$prefix}`. The llms.txt spec expects the markdown version of a page at the same URL with `.md` appended (eg. `/about.md`). Leave the prefix empty to follow the spec.")->variant('warning')
            : null;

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
