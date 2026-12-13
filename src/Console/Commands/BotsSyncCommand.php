<?php

namespace SamuelReichor\Llmify\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use SamuelReichor\Llmify\Services\BotDetectionService;
use Throwable;

/**
 * Refreshes the bundled list of known AI bot user agents.
 */
class BotsSyncCommand extends Command
{
    protected $signature = 'llmify:bots:sync {--source=https://raw.githubusercontent.com/ai-robots-txt/ai.robots.txt/main/robots.json}';

    protected $description = 'Refreshes resources/data/ai-bots.json from ai-robots-txt.';

    public function handle(): int
    {
        $source = (string) $this->option('source');
        $this->line("Fetching AI bot list from {$source}");

        try {
            $bots = Http::timeout(15)->withUserAgent('craft-llmify bots-sync')->get($source)->throw()->json();
        } catch (Throwable $e) {
            $this->error("Failed to fetch source. {$e->getMessage()}");

            return self::FAILURE;
        }

        if (! is_array($bots) || $bots === []) {
            $this->error('Invalid JSON payload.');

            return self::FAILURE;
        }

        if (file_put_contents(BotDetectionService::DATA_FILE, json_encode($bots, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
            $this->error('Failed to write '.BotDetectionService::DATA_FILE);

            return self::FAILURE;
        }

        $this->line(sprintf('Synced %d bots.', count($bots)));

        return self::SUCCESS;
    }
}
