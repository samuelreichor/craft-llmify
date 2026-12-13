<?php

namespace SamuelReichor\Llmify\Http\Controllers;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Http\Request;
use SamuelReichor\Llmify\Jobs\GenerateMarkdownJob;
use SamuelReichor\Llmify\Services\MarkdownCache;
use SamuelReichor\Llmify\Services\MarkdownService;
use Symfony\Component\HttpFoundation\Response;

class MarkdownController
{
    use RespondsWithFlash;

    public function __construct(
        private readonly MarkdownService $markdown,
        private readonly MarkdownCache $cache,
    ) {}

    public function generate(): Response
    {
        dispatch(new GenerateMarkdownJob);

        return $this->asSuccess('Cache warming started. A job has been added to the queue.');
    }

    public function clear(): Response
    {
        MarkdownCache::flush();

        return $this->asSuccess('Markdown cache cleared.');
    }

    public function generatePage(Request $request): Response
    {
        $element = $this->element($request);
        $this->cache->forgetPage($element);

        if ($this->markdown->generate([$element]) === 0) {
            $reason = $this->cache->failure($element)['reason'] ?? 'Check your template setup and the LLMify log.';

            return $this->asFailure("Markdown could not be cached. {$reason}");
        }

        return $this->asSuccess('Markdown cached.');
    }

    public function clearPage(Request $request): Response
    {
        $element = $this->element($request);
        $this->cache->forgetPage($element);
        $this->cache->forgetFailure($element);

        return $this->asSuccess('Markdown cache cleared.');
    }

    private function element(Request $request): ElementInterface
    {
        $element = Elements::getElementById($request->integer('elementId'), null, $request->integer('siteId'));
        abort_if($element === null, 404, 'Element not found.');

        return $element;
    }
}
