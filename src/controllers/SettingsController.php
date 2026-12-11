<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Cp\SelectOptions;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Controls\Table;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Enums\ControlMode;
use CraftCms\Cms\Ui\Enums\FieldWidth;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\Tab;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\Ui\UiPayload;
use CraftCms\Cms\Ui\UiResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use samuelreichor\llmify\cp\CpUi;
use samuelreichor\llmify\Llmify;
use Symfony\Component\HttpFoundation\Response;

use function CraftCms\Cms\currentUser;

class SettingsController
{
    use RespondsWithFlash;

    public function __construct(
        private readonly UiResolver $uiResolver,
    ) {
    }

    public function index(): CpScreenResponse
    {
        abort_unless(currentUser()?->isAdmin(), 403);

        $readOnly = !Cms::config()->allowAdminChanges;

        return new CpScreenResponse()
            ->title('LLMify Settings')
            ->selectedSubnavItem('settings')
            ->addCrumb('LLMify', 'llmify')
            ->ui($this->settingsUi(Llmify::getInstance()->getSettings()->configData(), $readOnly), props: [
                'submit' => $readOnly ? null : ['method' => 'post', 'url' => Url::actionUrl('llmify/settings/save-settings')],
                'refreshUrl' => Url::actionUrl('llmify/settings/render-ui'),
            ]);
    }

    public function renderUi(Request $request): JsonResponse
    {
        abort_unless(currentUser()?->isAdmin(), 403);

        return new JsonResponse(['ui' => $this->settingsUi($request->array('values'), !Cms::config()->allowAdminChanges)]);
    }

    public function saveSettings(Request $request): Response
    {
        abort_unless(currentUser()?->isAdmin() && Cms::config()->allowAdminChanges, 403);

        $plugin = Llmify::getInstance();
        $current = $plugin->getSettings()->configData();
        $posted = $request->has('settings') ? $request->array('settings') : $request->all();
        $settings = array_merge($current, array_intersect_key($posted, $current));

        foreach (['excludeClasses', 'additionalBotUserAgents'] as $table) {
            $settings[$table] = array_values((array)($settings[$table] ?? []));
        }

        if (!Plugins::savePluginSettings($plugin, $settings)) {
            throw ValidationException::withMessages($plugin->getSettings()->errors()->getMessages());
        }

        return $this->asSuccess('Plugin settings saved.');
    }

    private function settingsUi(array $values, bool $readOnly): UiPayload
    {
        $envTriggers = SelectOptions::getEnvTextExpanderTriggers();

        $general = [
            Field::make('Enable LLMify', Lightswitch::make('isEnabled'))
                ->instructions('Whether Markdown creation should be enabled.'),
            Heading::make('delivery-heading', 'Delivery'),
            Field::make('Content Negotiation', Lightswitch::make('autoServeMarkdown'))
                ->instructions('Serve markdown when the request contains an `Accept: text/markdown` header.')
                ->width(FieldWidth::Half),
            Field::make('AI Crawler Detection', Lightswitch::make('enableBotDetection'))
                ->instructions('Serve markdown to known AI crawlers like GPTBot, ClaudeBot, and ChatGPT-User based on their user agent.')
                ->width(FieldWidth::Half),
            Field::make('Discovery Link Tag', Lightswitch::make('autoInjectDiscoveryTag'))
                ->instructions('Inject discovery links into the HTML head: `<link rel="describedby">` pointing to `llms.txt` on every page (when `llms.txt` is enabled), and `<link rel="alternate" type="text/markdown">` on pages that have markdown available.'),
            Heading::make('agents-heading', 'AI Agents'),
            Field::make('WebMCP', Lightswitch::make('enableWebMcp'))
                ->instructions('Expose your content to in-browser AI agents (e.g. Gemini in Chrome) via the experimental [WebMCP](https://github.com/webmachinelearning/webmcp) standard. Injects a small script that registers read-only tools (search content, fetch a page, list sections, navigate) backed by your enabled content.')
                ->warning('WebMCP is an experimental, pre-standard browser API (Chrome only). Enabling this publishes a public, machine-callable search/content API over your already-public content.'),
            Heading::make('output-heading', 'Output'),
            Field::make('Use Real URLs in llms.txt', Lightswitch::make('isRealUrlLlm'))
                ->instructions('Whether real page URLs or the markdown URLs should be used in the llms.txt file.'),
        ];

        $advanced = [
            Heading::make('url-heading', 'URL Configuration'),
            Field::make('Markdown URL Prefix', Text::make('markdownUrlPrefix'))
                ->instructions('Leave empty to serve markdown at the original URL with `.md` appended (eg. https://example.com/about.md, https://example.com/index.md), as the llms.txt spec expects. Set a prefix only if `.md` URLs conflict with existing routes (eg. `raw` results in https://example.com/raw/about.md).'),
            Heading::make('generation-heading', 'Markdown Generation'),
            Field::make('Headless Mode', Lightswitch::make('headlessMode')->reactive())
                ->instructions('Enable when Craft does not render your front end (e.g. a separate Nuxt/Next/Astro app). Markdown is generated by fetching your front-end URLs instead of via Twig. The Delivery options do not apply in this mode.')
                ->width(FieldWidth::Half),
            Field::make('API Token', Text::make('apiToken')->textExpanderTriggers($envTriggers))
                ->instructions('Protects the API endpoints. Requests must send the value in the `X-Llmify-Token` header. Use an environment variable holding a long random string, e.g. generated with `openssl rand -hex 32`.')
                ->tip('Type <kbd>$</kbd> to choose an environment variable.')
                ->width(FieldWidth::Half)
                ->visible((bool)($values['headlessMode'] ?? false)),
            Field::make('Concurrent Requests', Number::make('concurrentRequests')->size(4))
                ->instructions('The max number of concurrent requests to use when generating the markdown.')
                ->required()
                ->width(FieldWidth::Half),
            Field::make('Request Timeout', Number::make('requestTimeout')->size(4))
                ->instructions('The max amount of seconds requests can take.')
                ->required()
                ->width(FieldWidth::Half),
            Field::make('Basic Auth Username', Text::make('basicAuthUsername')->textExpanderTriggers($envTriggers))
                ->instructions('Sent with the internal page requests when the site is protected with HTTP Basic Auth (e.g. on staging).')
                ->width(FieldWidth::Half),
            Field::make('Basic Auth Password', Text::make('basicAuthPassword')->textExpanderTriggers($envTriggers))
                ->instructions('Use an environment variable so the password is not stored in project config.')
                ->tip('Type <kbd>$</kbd> to choose an environment variable.')
                ->width(FieldWidth::Half),
            Heading::make('filtering-heading', 'Content Filtering'),
            Field::make('Exclude Classes', Table::make('excludeClasses')
                ->columns(['classes' => ['heading' => 'Classes', 'control' => Text::make('value')]])
                ->allowAdd()
                ->allowDelete()
                ->allowReorder()
                ->addRowLabel('Add a class'))
                ->instructions('CSS classes to exclude from the markdown output. Elements with these classes will be removed before conversion.'),
            Heading::make('bots-heading', 'Bot Detection'),
            Field::make('Additional Bot User Agents', Table::make('additionalBotUserAgents')
                ->columns(['userAgent' => ['heading' => 'User Agent', 'control' => Text::make('value')->placeholder('e.g. MyCustomBot')]])
                ->allowAdd()
                ->allowDelete()
                ->allowReorder()
                ->addRowLabel('Add a user agent'))
                ->instructions('Add custom bot identifiers to detect in addition to the built-in list. The built-in list is bundled from [ai-robots-txt](https://github.com/ai-robots-txt/ai.robots.txt).'),
        ];

        $ui = Ui::make(array_values(array_filter([
            CpUi::disabledNotice(),
            Tab::make('general', 'General', $general),
            Tab::make('advanced', 'Advanced', $advanced),
        ])));

        return $this->uiResolver->resolve($ui, new UiContext(
            values: [
                ...$values,
                'excludeClasses' => array_values($values['excludeClasses'] ?? []),
                'additionalBotUserAgents' => array_values($values['additionalBotUserAgents'] ?? []),
            ],
            mode: $readOnly ? ControlMode::ReadOnly : ControlMode::Editable,
            refreshable: !$readOnly,
        ));
    }
}
