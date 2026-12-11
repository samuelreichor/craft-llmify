<?php

namespace samuelreichor\llmify\jobs;

use CraftCms\Cms\Queue\Job;
use CraftCms\Cms\Support\Facades\Sites;
use samuelreichor\llmify\Llmify;

use function CraftCms\Cms\t;

class GenerateMarkdownJob extends Job
{
    public function handle(): void
    {
        $markdownService = Llmify::getInstance()->markdown;

        foreach (Llmify::getInstance()->settings->getAllActiveGlobalSettingsIds() as $siteId) {
            $site = Sites::getSiteById($siteId);

            if (!$site) {
                continue;
            }

            $markdownService->generate(
                $markdownService->getServableElements($siteId),
                fn(int $handled, int $total) => $this->setProgress(
                    $total > 0 ? (int)floor($handled / $total * 100) : 100,
                    t('{site}: {handled} of {total} pages', [
                        'site' => $site->name,
                        'handled' => $handled,
                        'total' => $total,
                    ], 'llmify'),
                ),
            );
        }
    }

    protected function defaultDescription(): string
    {
        return t('Warming the LLMify markdown cache', category: 'llmify');
    }
}
