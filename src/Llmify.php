<?php

namespace samuelreichor\llmify;

use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Element\Events\ElementPreviewTargetsResolving;
use CraftCms\Cms\Element\Events\SetRoute;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Entry\Events\EntryMetaFieldsResolving;
use CraftCms\Cms\Plugin\Plugin;
use CraftCms\Cms\Plugin\PluginSettings as BasePluginSettings;
use CraftCms\Cms\Route\ControllerRoute;
use CraftCms\Cms\Route\MatchedElement;
use CraftCms\Cms\Route\Routes;
use CraftCms\Cms\Section\Events\SectionDeleted;
use CraftCms\Cms\Section\Events\SectionSaved;
use CraftCms\Cms\Site\Events\SiteDeleted;
use CraftCms\Cms\Site\Events\SiteSaved;
use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Ui\Contracts\Node;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Facades\Twig;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\User\Data\Permission;
use CraftCms\Cms\View\Events\TemplateRendering;
use CraftCms\Cms\View\TemplateMode;
use DateTime;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use samuelreichor\llmify\console\BotsSyncCommand;
use samuelreichor\llmify\console\MarkdownClearCommand;
use samuelreichor\llmify\console\MarkdownGenerateCommand;
use samuelreichor\llmify\controllers\FileController;
use samuelreichor\llmify\enums\LlmRequestType;
use samuelreichor\llmify\events\LlmRequestEvent;
use samuelreichor\llmify\fields\LlmifySettingsField;
use samuelreichor\llmify\models\PluginSettings;
use samuelreichor\llmify\services\BotDetectionService;
use samuelreichor\llmify\services\DashboardService;
use samuelreichor\llmify\services\FieldDiscoveryService;
use samuelreichor\llmify\services\FrontMatterService;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\LlmsService;
use samuelreichor\llmify\services\MarkdownService;
use samuelreichor\llmify\services\RequestService;
use samuelreichor\llmify\services\SettingsService;
use samuelreichor\llmify\services\SidebarService;
use samuelreichor\llmify\services\WebMcpService;
use samuelreichor\llmify\twig\LlmifyExtension;
use samuelreichor\llmify\utilities\Utils;
use Throwable;

use function CraftCms\Cms\cp_redirect;
use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\t;

/**
 * llmify plugin
 *
 * @method static Llmify getInstance()
 * @author Samuel Reichör <samuelreichor@gmail.com>
 * @copyright Samuel Reichör
 * @license https://craftcms.github.io/license/ Craft License
 */
class Llmify extends Plugin
{
    public string $schemaVersion = '3.0.0';
    public string $minVersionRequired = '2.0.0';
    public bool $hasCpSettings = true;
    public bool $hasReadOnlyCpSettings = true;
    public bool $hasCpSection = true;

    protected array $fieldTypes = [LlmifySettingsField::class];
    protected array $utilities = [Utils::class];
    protected array $commands = [
        MarkdownGenerateCommand::class,
        MarkdownClearCommand::class,
        BotsSyncCommand::class,
    ];

    public array $singletons = [
        MarkdownService::class => MarkdownService::class,
        SettingsService::class => SettingsService::class,
        HelperService::class => HelperService::class,
        FieldDiscoveryService::class => FieldDiscoveryService::class,
        RequestService::class => RequestService::class,
        SidebarService::class => SidebarService::class,
        FrontMatterService::class => FrontMatterService::class,
        BotDetectionService::class => BotDetectionService::class,
        DashboardService::class => DashboardService::class,
        WebMcpService::class => WebMcpService::class,
    ];

    public MarkdownService $markdown {
        get => app(MarkdownService::class);
    }

    public LlmsService $llms {
        get => new LlmsService();
    }

    public SettingsService $settings {
        get => app(SettingsService::class);
    }

    public HelperService $helper {
        get => app(HelperService::class);
    }

    public FieldDiscoveryService $fieldDiscovery {
        get => app(FieldDiscoveryService::class);
    }

    public RequestService $request {
        get => app(RequestService::class);
    }

    public SidebarService $sidebar {
        get => app(SidebarService::class);
    }

    public FrontMatterService $frontMatter {
        get => app(FrontMatterService::class);
    }

    public BotDetectionService $botDetection {
        get => app(BotDetectionService::class);
    }

    public DashboardService $dashboard {
        get => app(DashboardService::class);
    }

    public WebMcpService $webMcp {
        get => app(WebMcpService::class);
    }

    protected static function createSettings(): ?BasePluginSettings
    {
        return new PluginSettings();
    }

    public function getSettings(): ?PluginSettings
    {
        $settings = parent::getSettings();

        $overrides = self::getTestOverrides();
        if ($settings instanceof PluginSettings && !empty($overrides['pluginSettings'])) {
            $settings->setAttributes($overrides['pluginSettings']);
        }

        return $settings;
    }

    public function register(): void
    {
        config(['logging.channels.llmify' => [
            'driver' => 'single',
            'path' => storage_path('logs/llmify.log'),
            'level' => 'debug',
            'replace_placeholders' => true,
        ]]);
    }

    public function boot(): void
    {
        Twig::registerExtension(new LlmifyExtension());

        $routes = app(Routes::class);
        PreventRequestForgery::except([
            $routes->actionTriggerUriPrefix() . '/llmify/api/*',
            $routes->cpActionTriggerUriPrefix() . '/llmify/api/*',
        ]);

        Event::listen(SectionSaved::class, function(SectionSaved $event) {
            foreach ($event->section->getSiteSettings() as $siteId => $siteSetting) {
                if ($siteSetting->hasUrls) {
                    $this->settings->setContentSetting($event->section->id, $siteId, Entry::class);
                }
            }
        });

        Event::listen(SectionDeleted::class, function(SectionDeleted $event) {
            foreach ($event->section->getSiteIds() as $siteId) {
                $this->settings->delContentSetting($event->section->id, $siteId, Entry::class);
            }
        });

        Event::listen(SiteSaved::class, fn(SiteSaved $event) => $this->settings->setGlobalSetting($event->site->id));
        Event::listen(SiteDeleted::class, fn(SiteDeleted $event) => $this->settings->delGlobalSetting($event->site->id));

        Event::listen(EntryMetaFieldsResolving::class, function(EntryMetaFieldsResolving $event) {
            // The event also fires for the legacy HTML sidebar, which takes strings.
            if ($event->fields && !$event->fields[array_key_first($event->fields)] instanceof Node) {
                return;
            }

            $event->fields['llmify'] = $this->sidebar->getSidebarNode($event->entry);
        });

        Event::listen(ElementPreviewTargetsResolving::class, function(ElementPreviewTargetsResolving $event) {
            $element = $event->element;
            if (HelperService::isEntryOrProduct($element) && $element->uri !== null) {
                $event->previewTargets[] = [
                    'label' => '📄 ' . t('Markdown Preview', category: 'llmify'),
                    'url' => HelperService::getMarkdownUrl($element->uri, $element->siteId),
                ];
            }
        });

        if (!app()->runningInConsole() && request()->isSiteRequest()) {
            $this->registerSiteEvents();
        }
    }

    /**
     * @throws Throwable
     */
    public function getCpNavItem(): NavItem|array|null
    {
        $user = currentUser();
        $subnav = [];

        if ($user?->can(Constants::PERMISSION_VIEW_DASHBOARD)) {
            $subnav[] = new NavItem()->id('dashboard')->label('Dashboard')->href('llmify/dashboard');
        }

        if ($user?->can(Constants::PERMISSION_EDIT_CONTENT)) {
            $subnav[] = new NavItem()->id('content')->label('Content')->href('llmify/content');
        }

        if ($user?->can(Constants::PERMISSION_EDIT_SITE)) {
            $subnav[] = new NavItem()->id('globals')->label('Site')->href('llmify/globals');
        }

        if ($user?->isAdmin()) {
            $subnav[] = new NavItem()->id('settings')->label('Settings')->href('llmify/settings');
        }

        if ($subnav === []) {
            return null;
        }

        return parent::getCpNavItem()->subnav($subnav);
    }

    protected function getPermissions(): array
    {
        if (!Edition::isAtLeast(Edition::Pro)) {
            return [];
        }

        return [
            new Permission(key: Constants::PERMISSION_VIEW_DASHBOARD, label: 'View Dashboard'),
            new Permission(key: Constants::PERMISSION_EDIT_CONTENT, label: 'Edit Content Settings'),
            new Permission(key: Constants::PERMISSION_EDIT_SITE, label: 'Edit Site Settings'),
            new Permission(key: Constants::PERMISSION_GENERATE, label: 'Warm Markdown Cache'),
            new Permission(key: Constants::PERMISSION_CLEAR, label: 'Clear Markdown Cache'),
            new Permission(key: Constants::PERMISSION_VIEW_SIDEBAR_PANEL, label: 'View sidebar panel on element edit pages'),
        ];
    }

    protected function getCacheOptions(): array
    {
        return [
            'llmify' => [
                'label' => t('LLMify markdown', category: 'llmify'),
                'action' => [HelperService::class, 'invalidateCaches'],
            ],
        ];
    }

    /**
     * Read test settings overrides from temp file (used by the llmify-testing module).
     * Only active when opted in via the `LLMIFY_ALLOW_TEST_OVERRIDES` environment
     * variable, so a file planted in the shared temp directory can never change
     * settings in production. Returns null when no override file exists.
     */
    public static function getTestOverrides(): ?array
    {
        if (!env('LLMIFY_ALLOW_TEST_OVERRIDES')) {
            return null;
        }

        static $loaded = false;
        static $data = null;

        if (!$loaded) {
            $loaded = true;
            $path = sys_get_temp_dir() . '/llmify-test-overrides.json';
            if (file_exists($path)) {
                $content = file_get_contents($path);
                $data = $content ? json_decode($content, true) : null;
            }
        }

        return $data;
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
        HelperService::invalidateCaches();
    }

    /**
     * Dispatches `LlmRequestEvent`. Skips listenerless calls so the request path
     * stays free when no consumer (e.g. Insights) is wired up.
     */
    public function fireLlmRequest(
        LlmRequestType $requestType,
        ?int $siteId = null,
        ?int $elementId = null,
        ?string $elementType = null,
        ?string $url = null,
        ?string $uri = null,
    ): void {
        if (app()->runningInConsole() || !Event::hasListeners(LlmRequestEvent::class)) {
            return;
        }

        $request = request();
        $userAgent = (string)$request->userAgent();
        $botName = $userAgent !== '' ? $this->botDetection->getDetectedBotName($userAgent) : null;
        $resolvedSiteId = $siteId ?? Sites::getCurrentSite()->id;

        $event = new LlmRequestEvent();
        $event->requestType = $requestType;
        $event->url = $url ?? $request->fullUrl();
        $event->markdownPath = $this->resolveMarkdownPath($requestType, $uri, $resolvedSiteId);
        $event->userAgent = $userAgent;
        $event->botName = $botName;
        $event->isBot = $botName !== null;
        $event->siteId = $resolvedSiteId;
        $event->elementId = $elementId;
        $event->elementType = $elementType;
        $event->timestamp = new DateTime();

        event($event);
    }

    /**
     * Direct requests already hit the markdown URL (e.g. `/llms.txt`,
     * `/raw/news/news-1-2.md`), so the request path is used. Negotiated requests
     * hit the canonical page URL, so the markdown path is derived from the
     * element URI via `HelperService::getMarkdownPath()`.
     *
     * Returns null when negotiated context is incomplete; consumers should
     * fall back to `$event->url`.
     */
    private function resolveMarkdownPath(LlmRequestType $requestType, ?string $uri, int $siteId): ?string
    {
        if ($requestType === LlmRequestType::Direct) {
            return '/' . ltrim(request()->getPathInfo(), '/');
        }

        if ($uri === null) {
            return null;
        }

        try {
            return HelperService::getMarkdownPath($uri, $siteId);
        } catch (Throwable $e) {
            Log::channel('llmify')->warning('Failed to resolve markdownPath: ' . $e->getMessage());
            return null;
        }
    }

    private function registerSiteEvents(): void
    {
        $settings = $this->getSettings();

        // Auto-serve and the discovery tags depend on Craft rendering the
        // front end. In headless mode it does not.
        if (!HelperService::isMarkdownCreationEnabled() || $settings->headlessMode) {
            return;
        }

        if ($this->isAutoServeAble()) {
            Event::listen(SetRoute::class, function(SetRoute $event) {
                if ($this->markdown->isResolvingRoute || !$this->markdown->isServable($event->element)) {
                    return;
                }

                $event->route = new ControllerRoute([FileController::class, 'negotiatedMd']);
                $event->handled = true;
            });
        }

        if (!$settings->autoInjectDiscoveryTag && !$settings->enableWebMcp) {
            return;
        }

        $registered = false;

        Event::listen(TemplateRendering::class, function(TemplateRendering $event) use (&$registered, $settings) {
            if ($registered || $event->templateMode !== TemplateMode::Site || $this->markdown->isRendering) {
                return;
            }

            $registered = true;

            if ($settings->enableWebMcp) {
                HtmlStack::jsFile(Url::siteUrl('webmcp.js'), ['type' => 'module'], 'llmify-webmcp');
            }

            if ($settings->autoInjectDiscoveryTag) {
                $this->registerDiscoveryLinkTags();
            }
        });
    }

    private function registerDiscoveryLinkTags(): void
    {
        // Points every page of the site to the llms.txt that covers it.
        $llmsTxtUrl = HelperService::getLlmsTxtUrl(Sites::getCurrentSite()->id);
        if ($llmsTxtUrl) {
            HtmlStack::linkTag(['rel' => 'describedby', 'href' => $llmsTxtUrl], 'llmify-describedby');
        }

        $element = MatchedElement::get();

        if (!$element || !$element->uri) {
            return;
        }

        if ($this->markdown->isServable($element) && $this->markdown->getPageFailure($element) === null) {
            HtmlStack::linkTag([
                'rel' => 'alternate',
                'type' => 'text/markdown',
                'href' => HelperService::getMarkdownUrl($element->uri, $element->siteId),
            ], 'llmify-alternate');
        }
    }

    private function isAutoServeAble(): bool
    {
        $settings = $this->getSettings();
        $request = request();

        if ($settings->autoServeMarkdown && str_contains((string)$request->header('Accept', ''), 'text/markdown')) {
            return true;
        }

        return $settings->enableBotDetection && $this->botDetection->isAiBot((string)$request->userAgent());
    }
}
