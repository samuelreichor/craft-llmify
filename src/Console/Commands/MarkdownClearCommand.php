<?php

namespace SamuelReichor\Llmify\Console\Commands;

use Illuminate\Console\Command;
use SamuelReichor\Llmify\Services\MarkdownCache;

class MarkdownClearCommand extends Command
{
    protected $signature = 'llmify:markdown:clear';

    protected $description = 'Clears the LLMify markdown cache.';

    public function handle(): int
    {
        MarkdownCache::flush();
        $this->line('Markdown cache cleared.');

        return self::SUCCESS;
    }
}
