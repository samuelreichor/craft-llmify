<?php

namespace SamuelReichor\Llmify\Events;

use DateTimeImmutable;
use Illuminate\Foundation\Events\Dispatchable;
use SamuelReichor\Llmify\Enums\LlmRequestType;

/**
 * Fired when markdown is served for a request.
 */
class LlmRequestEvent
{
    use Dispatchable;

    public readonly DateTimeImmutable $timestamp;

    /**
     * @param  string|null  $markdownPath  The path of the markdown URL. Null when a negotiated request has no element URI.
     */
    public function __construct(
        public readonly LlmRequestType $requestType,
        public readonly string $url,
        public readonly ?string $markdownPath = null,
        public readonly string $userAgent = '',
        public readonly ?string $botName = null,
        public readonly bool $isBot = false,
        public readonly ?int $siteId = null,
        public readonly ?int $elementId = null,
        public readonly ?string $elementType = null,
    ) {
        $this->timestamp = new DateTimeImmutable;
    }
}
