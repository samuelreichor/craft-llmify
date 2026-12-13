<?php

namespace SamuelReichor\Llmify\Support;

use Illuminate\Support\Facades\Log;
use stdClass;
use Throwable;

use function CraftCms\Cms\renderObjectTemplate;

class ObjectTemplate
{
    /**
     * Renders a setting as an object template, with the `{name}` shorthand
     * Craft uses for URI formats. A broken template is logged and returned
     * as is, so it can never break the public llms.txt.
     */
    public static function render(?string $template, mixed $object = null, bool $stripTags = true): string
    {
        if ($template === null || $template === '') {
            return '';
        }

        $rendered = $template;

        if (str_contains($template, '{')) {
            try {
                $rendered = renderObjectTemplate($template, $object ?? new stdClass);
            } catch (Throwable $e) {
                Log::channel('llmify')->warning('LLMify Twig render failed: '.$e->getMessage());
            }
        }

        return $stripTags ? trim(strip_tags($rendered)) : $rendered;
    }
}
