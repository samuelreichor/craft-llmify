<?php

namespace samuelreichor\llmify\twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\CaptureNode;
use Twig\Node\Node;

#[YieldReady]
class ExcludeLlmifyNode extends Node
{
    public function __construct(Node $body, int $lineno, string $tag)
    {
        $capture = new CaptureNode($body, $lineno);
        $capture->setAttribute('raw', true);
        parent::__construct(['body' => $capture], [], $lineno, $tag);
    }

    public function compile(Compiler $compiler): void
    {
        $compiler
            ->addDebugInfo($this)
            ->write("\$llmifyExcludedBody = ")
            ->subcompile($this->getNode('body'))
            ->raw("\n")
            ->write("\$llmifyElement = \$context['product'] ?? \$context['entry'] ?? null;\n")
            ->write("if (isset(\$llmifyElement, \$llmifyElement->id, \$llmifyElement->siteId)) {\n")
            ->write("    \$entryId = \$llmifyElement->id;\n")
            ->write("    \$siteId = \$llmifyElement->siteId;\n")
            ->write("    \\samuelreichor\\llmify\\Llmify::getInstance()->markdown->addExcludedContentBlock(\$llmifyExcludedBody, \$entryId, \$siteId);\n")
            ->write("}\n")
            ->write($compiler->getEnvironment()->useYield() ? "yield \$llmifyExcludedBody;\n" : "echo \$llmifyExcludedBody;\n");
    }
}
