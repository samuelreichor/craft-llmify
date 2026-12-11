<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\DependencyAwareCache\Facades\DependencyCache;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use samuelreichor\llmify\Constants;
use samuelreichor\llmify\jobs\GenerateMarkdownJob;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;

use function CraftCms\Cms\currentUser;

class MarkdownController
{
    use RespondsWithFlash;

    public function generate(): Response
    {
        abort_unless(currentUser()?->can(Constants::PERMISSION_GENERATE), 403);

        dispatch(new GenerateMarkdownJob());

        return $this->asSuccess('Cache warming started. A job has been added to the queue.');
    }

    public function clear(): Response
    {
        abort_unless(currentUser()?->can(Constants::PERMISSION_CLEAR), 403);

        HelperService::invalidateCaches();

        return $this->asSuccess('Markdown cache cleared.');
    }

    public function generatePage(Request $request): Response
    {
        abort_unless(currentUser()?->can(Constants::PERMISSION_GENERATE), 403);

        $element = $this->getElement($request);
        $markdownService = Llmify::getInstance()->markdown;
        DependencyCache::forget(HelperService::cacheKey($markdownService->getPageCacheKey($element)));

        if ($markdownService->generate([$element]) === 0) {
            $reason = $markdownService->getPageFailure($element)['reason'] ?? 'Check your template setup and the LLMify log.';
            return $this->asFailure("Markdown could not be cached. {$reason}");
        }

        return $this->asSuccess('Markdown cached.');
    }

    public function clearPage(Request $request): Response
    {
        abort_unless(currentUser()?->can(Constants::PERMISSION_CLEAR), 403);

        $element = $this->getElement($request);
        $markdownService = Llmify::getInstance()->markdown;
        DependencyCache::forget(HelperService::cacheKey($markdownService->getPageCacheKey($element)));
        DependencyCache::forget(HelperService::cacheKey($markdownService->getFailureCacheKey($element)));

        return $this->asSuccess('Markdown cache cleared.');
    }

    private function getElement(Request $request): ElementInterface
    {
        $element = Elements::getElementById($request->integer('elementId'), null, $request->integer('siteId'));

        abort_if(!$element, 404, 'Element not found.');

        return $element;
    }
}
