<?php

namespace SamuelReichor\Llmify\Console\Commands;

use Illuminate\Console\Command;
use SamuelReichor\Llmify\Services\MarkdownService;

class MarkdownGenerateCommand extends Command
{
    protected $signature = 'llmify:markdown:generate';

    protected $description = 'Warms the LLMify markdown cache for every enabled site.';

    public function handle(MarkdownService $markdown): int
    {
        foreach ($markdown->warmAllSites() as $site => $result) {
            $this->line("{$site}: {$result['generated']} of {$result['total']} pages cached.");
        }

        return self::SUCCESS;
    }
}
