<?php

namespace SamuelReichor\Llmify\Twig;

use SamuelReichor\Llmify\Services\PageRenderer;
use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\CaptureNode;
use Twig\Node\Node;

/**
 * Outputs its body, and hands it to the `PageRenderer` method named by the
 * `method` attribute while a page renders for its markdown.
 */
#[YieldReady]
class LlmifyNode extends Node
{
    public function __construct(Node $body, string $method, int $lineno, string $tag)
    {
        $capture = new CaptureNode($body, $lineno);
        $capture->setAttribute('raw', true);
        parent::__construct(['body' => $capture], ['method' => $method], $lineno, $tag);
    }

    public function compile(Compiler $compiler): void
    {
        $compiler
            ->addDebugInfo($this)
            ->write('$llmifyBody = ')
            ->subcompile($this->getNode('body'))
            ->raw("\n")
            ->write('\\'.PageRenderer::class."::current()->{$this->getAttribute('method')}(\$llmifyBody);\n")
            ->write($compiler->getEnvironment()->useYield() ? "yield \$llmifyBody;\n" : "echo \$llmifyBody;\n");
    }
}
