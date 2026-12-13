<?php

namespace SamuelReichor\Llmify\Http\Controllers;

use Illuminate\Http\Response;

class MarkdownResponse
{
    /**
     * @param  string[]  $links  `Link` header values.
     */
    public static function make(string $content, array $links = [], array $headers = []): Response
    {
        return response($content, 200, array_filter([
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Link' => $links ? implode(', ', $links) : null,
            ...$headers,
        ]));
    }
}
