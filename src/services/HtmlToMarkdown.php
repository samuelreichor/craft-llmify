<?php

namespace SamuelReichor\Llmify\Services;

use Dom\HTMLDocument;
use League\HTMLToMarkdown\HtmlConverter;
use SamuelReichor\Llmify\Models\PluginSettings;

class HtmlToMarkdown
{
    public function __construct(
        private readonly PluginSettings $settings,
    ) {}

    /**
     * Converts a full HTML document, e.g. a fetched front-end page in headless
     * mode. Only the `<body>` is converted.
     */
    public function convertDocument(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');

        return $this->convertBody($document);
    }

    /**
     * Converts an HTML fragment, e.g. what the `{% llmify %}` tags captured.
     */
    public function convert(string $html): string
    {
        $document = HTMLDocument::createFromString("<!DOCTYPE html><html><body>{$html}</body></html>", LIBXML_NOERROR, 'UTF-8');

        return $this->convertBody($document);
    }

    private function convertBody(HTMLDocument $document): string
    {
        $body = $document->body;

        if ($body === null) {
            return '';
        }

        $selector = $this->excludeSelector();
        if ($selector !== '') {
            foreach ($body->querySelectorAll($selector) as $node) {
                $node->remove();
            }
        }

        return $this->toMarkdown($body->innerHTML);
    }

    private function toMarkdown(string $html): string
    {
        $markdown = new HtmlConverter($this->settings->markdownConfig)->convert($html);

        // Strip leftover tags and whitespace from link texts, and drop empty links.
        $markdown = preg_replace_callback('/\[((?:[^\[\]]|\[[^\]]*\])*)\]\(([^)]+)\)/', function (array $match) {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags($match[1])));

            return $text === '' ? '' : "[{$text}]({$match[2]})";
        }, $markdown);

        // Removed nodes leave empty list items behind.
        $markdown = preg_replace('/^[ \t]*-[ \t]*$/m', '', $markdown);
        $markdown = html_entity_decode($markdown, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/(\n[ \t]*){2,}/', "\n\n", $markdown);
    }

    private function excludeSelector(): string
    {
        return collect($this->settings->excludeClasses)
            ->flatMap(fn (array $row) => preg_split('/[\s,]+/', trim($row['classes'] ?? ''), flags: PREG_SPLIT_NO_EMPTY))
            ->map(fn (string $class) => '.'.ltrim($class, '.'))
            ->implode(',');
    }
}
