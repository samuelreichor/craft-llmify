<?php

namespace SamuelReichor\Llmify\Jobs;

use CraftCms\Cms\Queue\Job;
use SamuelReichor\Llmify\Services\MarkdownService;

use function CraftCms\Cms\t;

class GenerateMarkdownJob extends Job
{
    public function handle(MarkdownService $markdown): void
    {
        $markdown->warmAllSites(fn (string $site, int $handled, int $total) => $this->setProgress(
            $total > 0 ? (int) floor($handled / $total * 100) : 100,
            t('{site}: {handled} of {total} pages', ['site' => $site, 'handled' => $handled, 'total' => $total], 'llmify'),
        ));
    }

    protected function defaultDescription(): string
    {
        return t('Warming the LLMify markdown cache', category: 'llmify');
    }
}
