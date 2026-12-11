<?php

namespace samuelreichor\llmify\console;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Console\Command;
use samuelreichor\llmify\Llmify;

class MarkdownGenerateCommand extends Command
{
    protected $signature = 'llmify:markdown:generate';

    protected $description = 'Warms the LLMify markdown cache for every enabled site.';

    public function handle(): int
    {
        $markdownService = Llmify::getInstance()->markdown;

        foreach (Llmify::getInstance()->settings->getAllActiveGlobalSettingsIds() as $siteId) {
            $site = Sites::getSiteById($siteId);

            if (!$site) {
                continue;
            }

            $elements = $markdownService->getServableElements($siteId);
            $generated = $markdownService->generate($elements);
            $this->line("{$site->name}: {$generated} of " . count($elements) . ' pages cached.');
        }

        return self::SUCCESS;
    }
}
