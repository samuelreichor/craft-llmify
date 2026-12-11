<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Table;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Callout;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\HiddenField;
use CraftCms\Cms\Ui\Nodes\Separator;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\Ui\UiPayload;
use CraftCms\Cms\Ui\UiResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use samuelreichor\llmify\cp\CpUi;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;
use samuelreichor\llmify\services\PermissionService;
use Symfony\Component\HttpFoundation\Response;

class GlobalsController
{
    use RespondsWithFlash;

    public function __construct(
        private readonly UiResolver $uiResolver,
    ) {
    }

    public function index(Request $request): CpScreenResponse
    {
        PermissionService::requireEditSiteSettings();

        $site = CpUi::scopeToSite();
        $settingsService = Llmify::getInstance()->settings;
        $settings = $settingsService->getGlobalSetting($site->id);
        $copiedFrom = null;

        $copyFromSiteId = $request->integer('copyFrom');
        if ($copyFromSiteId && Sites::getEditableSiteIds()->contains($copyFromSiteId)) {
            $settings = $settingsService->getGlobalSetting($copyFromSiteId);
            $copiedFrom = Sites::getSiteById($copyFromSiteId)?->name;
        }

        // While no custom links are stored, the table follows SEOmatic's
        // "Same As URLs".
        $socialLinks = $settings->socialLinks ?: HelperService::getSeomaticSocialLinks($site->id);

        $values = [
            'siteId' => $site->id,
            'enabled' => $settings->enabled,
            'enableLlmsTxt' => $settings->enableLlmsTxt,
            'llmTitle' => $settings->llmTitle,
            'llmDescription' => $settings->llmDescription,
            'includeSocialLinks' => $settings->includeSocialLinks,
            'socialLinks' => array_values($socialLinks),
            'llmNote' => $settings->llmNote,
            'frontMatterFields' => array_values($settings->frontMatterFields),
        ];

        return new CpScreenResponse()
            ->title('Site Settings')
            ->selectedSubnavItem('globals')
            ->addCrumb('LLMify', 'llmify')
            ->ui($this->siteUi($values, $copiedFrom), props: [
                'submit' => ['method' => 'post', 'url' => Url::actionUrl('llmify/globals/save-settings')],
                'refreshUrl' => Url::actionUrl('llmify/globals/render-ui'),
                'formActions' => CpUi::copyFromMenuItems('llmify/globals', $site),
            ]);
    }

    public function renderUi(Request $request): JsonResponse
    {
        PermissionService::requireEditSiteSettings();

        return new JsonResponse(['ui' => $this->siteUi($request->array('values'))]);
    }

    public function saveSettings(Request $request): Response
    {
        PermissionService::requireEditSiteSettings();

        $siteId = $request->integer('siteId');
        $settingService = Llmify::getInstance()->settings;
        $globalSetting = $settingService->getGlobalSetting($siteId);

        $globalSetting->enabled = $request->boolean('enabled');
        $globalSetting->enableLlmsTxt = $request->boolean('enableLlmsTxt');
        $globalSetting->llmTitle = (string)$request->input('llmTitle');
        $globalSetting->llmDescription = (string)$request->input('llmDescription');
        $globalSetting->llmNote = (string)$request->input('llmNote');
        $globalSetting->includeSocialLinks = $request->boolean('includeSocialLinks');
        $globalSetting->socialLinks = HelperService::normalizeSocialLinks($request->input('socialLinks'), $siteId);
        $globalSetting->frontMatterFields = array_values($request->array('frontMatterFields'));

        if (!$settingService->saveGlobalSettings($globalSetting)) {
            throw ValidationException::withMessages($globalSetting->errors()->getMessages());
        }

        return $this->asSuccess('Global Setting saved.');
    }

    private function siteUi(array $values, ?string $copiedFrom = null): UiPayload
    {
        $nodes = [
            CpUi::disabledNotice(),
            $copiedFrom ? Callout::make('llmify-copied', "Settings copied from {$copiedFrom}. Review and save to apply.") : null,
            HiddenField::make('siteId'),
            Field::make('Enable for Site', Lightswitch::make('enabled'))
                ->instructions("Activates LLM content generation for this entire site. If disabled, no llms.txt file will be created for this site's content."),
            Separator::make('enabled-separator'),
            Field::make('Enable llms.txt', Lightswitch::make('enableLlmsTxt'))
                ->instructions('Serves the `llms.txt` file for this site. If disabled, requests to `llms.txt` return a 404 while markdown pages stay available.'),
            Field::make('LLM Title', Text::make('llmTitle'))
                ->instructions('Primary heading in `llms.txt`. Supports Twig, e.g. `{name}` for the site name.'),
            Field::make('LLM Description', Text::make('llmDescription'))
                ->instructions('Short site description shown below the title. Supports Twig, e.g. `{name}`.'),
            Field::make('Include Social Links', Lightswitch::make('includeSocialLinks')->reactive())
                ->instructions('Adds a `## Social` section to `llms.txt` with the links below.'),
            Field::make('Social Links', Table::make('socialLinks')
                ->columns([
                    'siteName' => ['heading' => 'Site Name', 'width' => '25%', 'control' => Text::make('value')],
                    'url' => ['heading' => 'URL', 'control' => Text::make('value')],
                ])
                ->allowAdd()
                ->allowDelete()
                ->allowReorder()
                ->addRowLabel('Add a link'))
                ->instructions("The table follows SEOmatic's \"Same As URLs\" until you save changes that differ from it. From then on, your entries are used instead.")
                ->visible((bool)($values['includeSocialLinks'] ?? false)),
            Field::make('LLM Note', Text::make('llmNote'))
                ->instructions('Optional footer note appended to `llms.txt`. Supports Twig.'),
            Field::make('Front Matter Fields', CpUi::frontMatterTable('frontMatterFields', Llmify::getInstance()->fieldDiscovery->getFrontMatterOptions()))
                ->instructions('Which fields to include in the YAML front matter for markdown pages. These settings apply to all sections unless overridden at the section or entry level.'),
        ];

        return $this->uiResolver->resolve(Ui::make(array_values(array_filter($nodes))), new UiContext(values: $values, refreshable: true));
    }
}
