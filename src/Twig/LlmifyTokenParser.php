<?php

namespace SamuelReichor\Llmify\Twig;

use Twig\Node\Node;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;

/**
 * Parses `{% llmify %}`, which marks content for the markdown, and
 * `{% excludeLlmify %}`, which keeps content out of it.
 */
class LlmifyTokenParser extends AbstractTokenParser
{
    public function __construct(
        private readonly string $tag,
        private readonly string $method,
    ) {}

    public function getTag(): string
    {
        return $this->tag;
    }

    public function parse(Token $token): Node
    {
        $stream = $this->parser->getStream();
        $stream->expect(Token::BLOCK_END_TYPE);
        $body = $this->parser->subparse(fn (Token $token) => $token->test("end{$this->tag}"), true);
        $stream->expect(Token::BLOCK_END_TYPE);

        return new LlmifyNode($body, $this->method, $token->getLine(), $this->tag);
    }
}
