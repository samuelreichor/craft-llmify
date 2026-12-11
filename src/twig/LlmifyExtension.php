<?php

namespace samuelreichor\llmify\twig;

use CraftCms\Cms\Cp\FormFields;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Route\MatchedElement;
use samuelreichor\llmify\Llmify;
use samuelreichor\llmify\services\HelperService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class LlmifyExtension extends AbstractExtension
{
    public function getTokenParsers(): array
    {
        return [
            new LlmifyTokenParser(),
            new ExcludeLlmifyTokenParser(),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('mdUrl', [$this, 'getMdUrl']),
            new TwigFunction('chatGptUrl', [$this, 'getChatGptUrl']),
            new TwigFunction('claudeUrl', [$this, 'getClaudeUrl']),
            new TwigFunction('llmifyFormField', fn(string $type, array $config) => FormFields::{$type . 'FieldHtml'}($config), ['is_safe' => ['html']]),
        ];
    }

    /**
     * Returns the markdown URL for the given element, or the currently
     * matched element when none is passed. Null when no element with a
     * URI can be resolved or the element is excluded from LLMify.
     */
    public function getMdUrl(?ElementInterface $element = null): ?string
    {
        if ($element === null) {
            $matched = MatchedElement::get();
            $element = $matched instanceof ElementInterface ? $matched : null;
        }

        if (!$element || !$element->uri) {
            return null;
        }

        if (!Llmify::getInstance()->markdown->isServable($element)) {
            return null;
        }

        return HelperService::getMarkdownUrl($element->uri, $element->siteId);
    }

    /**
     * Returns a link that opens ChatGPT with a prompt to read the
     * element's markdown URL.
     */
    public function getChatGptUrl(?ElementInterface $element = null): ?string
    {
        return $this->promptUrl('https://chatgpt.com/?hints=search&q=', $element);
    }

    /**
     * Returns a link that opens Claude with a prompt to read the
     * element's markdown URL.
     */
    public function getClaudeUrl(?ElementInterface $element = null): ?string
    {
        return $this->promptUrl('https://claude.ai/new?q=', $element);
    }

    /**
     * Builds a chat provider link that prompts the assistant to read the
     * element's markdown URL. Null when the element has no markdown URL.
     */
    private function promptUrl(string $base, ?ElementInterface $element): ?string
    {
        $mdUrl = $this->getMdUrl($element);

        if ($mdUrl === null) {
            return null;
        }

        return $base . rawurlencode("Read {$mdUrl} so I can ask questions about it.");
    }
}
