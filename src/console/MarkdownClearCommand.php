<?php

namespace samuelreichor\llmify\console;

use Illuminate\Console\Command;
use samuelreichor\llmify\services\HelperService;

class MarkdownClearCommand extends Command
{
    protected $signature = 'llmify:markdown:clear';

    protected $description = 'Clears the LLMify markdown cache.';

    public function handle(): int
    {
        HelperService::invalidateCaches();
        $this->line('Markdown cache cleared.');

        return self::SUCCESS;
    }
}
