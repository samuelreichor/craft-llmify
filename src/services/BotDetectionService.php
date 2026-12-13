<?php

namespace SamuelReichor\Llmify\Services;

use SamuelReichor\Llmify\Models\PluginSettings;

class BotDetectionService
{
    public const DATA_FILE = __DIR__.'/../../resources/data/ai-bots.json';

    public function __construct(
        private readonly PluginSettings $settings,
    ) {}

    public function isAiBot(string $userAgent): bool
    {
        return $this->getDetectedBotName($userAgent) !== null;
    }

    public function getDetectedBotName(string $userAgent): ?string
    {
        if ($userAgent === '') {
            return null;
        }

        $customBots = array_filter(array_column($this->settings->additionalBotUserAgents, 'userAgent'));

        foreach ([...$this->getKnownBots(), ...$customBots] as $bot) {
            if (stripos($userAgent, $bot) !== false) {
                return $bot;
            }
        }

        return null;
    }

    /**
     * @return string[]
     */
    public function getKnownBots(): array
    {
        return once(function () {
            $bots = is_file(self::DATA_FILE) ? json_decode((string) file_get_contents(self::DATA_FILE), true) : null;

            return is_array($bots) ? array_map('strval', array_keys($bots)) : [];
        });
    }
}
