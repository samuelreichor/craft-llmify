<?php

namespace samuelreichor\llmify\console;

use Illuminate\Console\Command;
use samuelreichor\llmify\services\BotDetectionService;

/**
 * Manages the bundled list of known AI bot user agents.
 */
class BotsSyncCommand extends Command
{
    protected $signature = 'llmify:bots:sync {--source=https://raw.githubusercontent.com/ai-robots-txt/ai.robots.txt/main/robots.json}';

    protected $description = 'Refreshes src/data/ai-bots.json from ai-robots-txt.';

    public function handle(): int
    {
        $source = (string)$this->option('source');
        $this->line("Fetching AI bot list from {$source}");

        $context = stream_context_create([
            'http' => [
                'timeout' => 15,
                'header' => "User-Agent: craft-llmify bots-sync\r\n",
            ],
        ]);

        $raw = @file_get_contents($source, false, $context);

        if ($raw === false) {
            $this->error('Failed to fetch source.');
            return self::FAILURE;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || $decoded === []) {
            $this->error('Invalid JSON payload.');
            return self::FAILURE;
        }

        $written = file_put_contents(
            BotDetectionService::DATA_FILE,
            json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        if ($written === false) {
            $this->error('Failed to write ' . BotDetectionService::DATA_FILE);
            return self::FAILURE;
        }

        $this->line(sprintf('Synced %d bots.', count($decoded)));
        return self::SUCCESS;
    }
}
