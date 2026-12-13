<?php

namespace SamuelReichor\Llmify;

use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Element\Events\SetRoute;
use CraftCms\Cms\Plugin\Plugin;
use CraftCms\Cms\Plugin\PluginSettings as BasePluginSettings;
use CraftCms\Cms\Route\Routes;
use CraftCms\Cms\Support\Facades\Twig;
use CraftCms\Cms\User\Data\Permission as PermissionData;
use CraftCms\Cms\View\Events\TemplateRendering;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Event;
use SamuelReichor\Llmify\Console\Commands\BotsSyncCommand;
use SamuelReichor\Llmify\Console\Commands\MarkdownClearCommand;
use SamuelReichor\Llmify\Console\Commands\MarkdownGenerateCommand;
use SamuelReichor\Llmify\Enums\Permission;
use SamuelReichor\Llmify\Fields\LlmifySettingsField;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Listeners\AddEntryEditorUi;
use SamuelReichor\Llmify\Listeners\InjectDiscoveryTags;
use SamuelReichor\Llmify\Listeners\ServeMarkdown;
use SamuelReichor\Llmify\Listeners\SyncSectionSettings;
use SamuelReichor\Llmify\Models\PluginSettings;
use SamuelReichor\Llmify\Services\BotDetectionService;
use SamuelReichor\Llmify\Services\DashboardService;
use SamuelReichor\Llmify\Services\FieldDiscoveryService;
use SamuelReichor\Llmify\Services\FrontMatterService;
use SamuelReichor\Llmify\Services\HtmlToMarkdown;
use SamuelReichor\Llmify\Services\LlmRequestReporter;
use SamuelReichor\Llmify\Services\LlmsService;
use SamuelReichor\Llmify\Services\MarkdownCache;
use SamuelReichor\Llmify\Services\MarkdownService;
use SamuelReichor\Llmify\Services\MarkdownUrls;
use SamuelReichor\Llmify\Services\PageMetadata;
use SamuelReichor\Llmify\Services\PageRenderer;
use SamuelReichor\Llmify\Services\RequestService;
use SamuelReichor\Llmify\Services\SettingsService;
use SamuelReichor\Llmify\Services\SidebarService;
use SamuelReichor\Llmify\Services\SiteUrlGuard;
use SamuelReichor\Llmify\Services\WebMcpService;
use SamuelReichor\Llmify\Twig\LlmifyExtension;
use SamuelReichor\Llmify\Utilities\LlmifyUtility;

use function CraftCms\Cms\cp_redirect;
use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\t;

/**
 * llmify plugin
 *
 * @method static Llmify getInstance()
 *
 * @author Samuel Reichör <samuelreichor@gmail.com>
 * @copyright Samuel Reichör
 * @license https://craftcms.github.io/license/ Craft License
 */
class Llmify extends Plugin
{
    public string $schemaVersion = '3.0.1';

    public string $minVersionRequired = '2.0.0';

    public bool $hasCpSettings = true;

    public bool $hasReadOnlyCpSettings = true;

    public bool $hasCpSection = true;

    protected array $fieldTypes = [LlmifySettingsField::class];

    protected array $utilities = [LlmifyUtility::class];

    protected array $commands = [
        MarkdownGenerateCommand::class,
        MarkdownClearCommand::class,
        BotsSyncCommand::class,
    ];

    public array $singletons = [
        ContentGroups::class => ContentGroups::class,
        SettingsService::class => SettingsService::class,
        MarkdownCache::class => MarkdownCache::class,
        MarkdownUrls::class => MarkdownUrls::class,
        MarkdownService::class => MarkdownService::class,
        PageRenderer::class => PageRenderer::class,
        PageMetadata::class => PageMetadata::class,
        HtmlToMarkdown::class => HtmlToMarkdown::class,
        FrontMatterService::class => FrontMatterService::class,
        FieldDiscoveryService::class => FieldDiscoveryService::class,
        RequestService::class => RequestService::class,
        SiteUrlGuard::class => SiteUrlGuard::class,
        LlmsService::class => LlmsService::class,
        SidebarService::class => SidebarService::class,
        BotDetectionService::class => BotDetectionService::class,
        DashboardService::class => DashboardService::class,
        WebMcpService::class => WebMcpService::class,
        LlmRequestReporter::class => LlmRequestReporter::class,
        InjectDiscoveryTags::class => InjectDiscoveryTags::class,
    ];

    public MarkdownService $markdown {
        get => app(MarkdownService::class);
    }

    public SettingsService $settings {
        get => app(SettingsService::class);
    }

    public RequestService $request {
        get => app(RequestService::class);
    }

    public WebMcpService $webMcp {
        get => app(WebMcpService::class);
    }

    protected static function createSettings(): ?BasePluginSettings
    {
        return new PluginSettings;
    }

    public function getSettings(): ?PluginSettings
    {
        $settings = parent::getSettings();

        return $settings instanceof PluginSettings ? $settings : null;
    }

    public function register(): void
    {
        $this->app->bind(PluginSettings::class, fn () => $this->getSettings());

        if (! config()->has('logging.channels.llmify')) {
            config(['logging.channels.llmify' => [
                'driver' => 'single',
                'path' => storage_path('logs/llmify.log'),
                'level' => 'debug',
                'replace_placeholders' => true,
            ]]);
        }
    }

    public function boot(): void
    {
        Twig::registerExtension(app(LlmifyExtension::class));
        Event::subscribe(SyncSectionSettings::class);
        Event::subscribe(AddEntryEditorUi::class);

        $routes = app(Routes::class);
        PreventRequestForgery::except([
            $routes->actionTriggerUriPrefix().'/llmify/api/*',
            $routes->cpActionTriggerUriPrefix().'/llmify/api/*',
        ]);

        // Auto-serve and the discovery tags depend on Craft rendering the
        // front end. In headless mode it does not.
        $settings = $this->getSettings();
        if (! app()->runningInConsole() && request()->isSiteRequest() && $settings->isEnabled && ! $settings->headlessMode) {
            Event::listen(SetRoute::class, ServeMarkdown::class);
            Event::listen(TemplateRendering::class, InjectDiscoveryTags::class);
        }
    }

    public function getCpNavItem(): NavItem|array|null
    {
        $subnav = array_values(array_filter([
            Permission::ViewDashboard->allowed() ? new NavItem()->id('dashboard')->label('Dashboard')->href('llmify/dashboard') : null,
            Permission::EditContent->allowed() ? new NavItem()->id('content')->label('Content')->href('llmify/content') : null,
            Permission::EditSite->allowed() ? new NavItem()->id('globals')->label('Site')->href('llmify/globals') : null,
            currentUser()?->isAdmin() ? new NavItem()->id('settings')->label('Settings')->href('llmify/settings') : null,
        ]));

        return $subnav ? parent::getCpNavItem()->subnav($subnav) : null;
    }

    protected function getPermissions(): array
    {
        if (! Edition::isAtLeast(Edition::Pro)) {
            return [];
        }

        return array_map(
            fn (Permission $permission) => new PermissionData(key: $permission->value, label: $permission->label()),
            Permission::cases(),
        );
    }

    protected function getCacheOptions(): array
    {
        return [
            'llmify' => [
                'label' => t('LLMify markdown', category: 'llmify'),
                'action' => MarkdownCache::flush(...),
            ],
        ];
    }

    public function getSettingsResponse(): mixed
    {
        return cp_redirect('llmify/settings');
    }

    /**
     * Craft calls this instead of `getSettingsResponse()` when `allowAdminChanges`
     * is off. The settings page renders itself read-only in that case.
     */
    public function getReadOnlySettingsResponse(): mixed
    {
        return $this->getSettingsResponse();
    }

    /**
     * Cached markdown depends on the plugin settings (e.g. excluded classes or
     * headless mode), so it is invalidated whenever they change.
     */
    public function afterSaveSettings(): void
    {
        parent::afterSaveSettings();
        MarkdownCache::flush();
    }
}
