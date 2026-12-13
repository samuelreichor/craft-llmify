<?php

namespace SamuelReichor\Llmify\Models;

/**
 * The page data the front matter of a markdown page is built from.
 */
final readonly class Page
{
    public function __construct(
        public string $title = '',
        public string $description = '',
        public string $uri = '',
        public string $url = '',
    ) {}
}
