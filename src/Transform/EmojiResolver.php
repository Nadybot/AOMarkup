<?php declare(strict_types=1);

namespace AO\Markup\Transform;

use AO\Markup\Context\RenderContext;
use AO\Markup\Document;
use AO\Markup\Node\{Emoji, Node, Text};

/** Replaces every <emoji> with text: the emoji itself, or its alt text for clients that cannot show it */
final class EmojiResolver implements Transformer {
	public function __construct(
		private bool $emoji,
	) {
	}

	public function transform(Document $document, RenderContext $context): Document {
		$resolve = function (Node $node) use (&$resolve): Node {
			if (!$node instanceof Emoji) {
				return Tree::mapChildren($node, $resolve);
			}
			return new Text($this->emoji ? $node->emoji : $node->alt);
		};
		return Tree::mapDocument($document, $resolve);
	}
}
