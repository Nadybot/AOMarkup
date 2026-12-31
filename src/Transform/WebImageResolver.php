<?php declare(strict_types=1);

namespace AO\Markup\Transform;

use AO\Markup\Context\RenderContext;
use AO\Markup\Document;
use AO\Markup\Node\{
	CharLink,
	ClientCommandLink,
	CommandLink,
	Image,
	ItemLink,
	NanoLink,
	Node,
	PopupLink,
	SkillLink,
	Text,
	UrlLink,
	WaypointLink,
};

/**
 * Replaces every web image with its link, for targets that cannot show it
 *
 * A web image becomes "[" label "]", the label linking to its URL (Image::link()). Inside a
 * link it becomes the text "[label]" only, part of the outer link: never a link in a link.
 * Game images (rdb:, tdb:) stay. Also useful to keep web images from foreign sources out of
 * a web page: their host would see the address of everyone who views it.
 */
final class WebImageResolver implements Transformer {
	public function transform(Document $document, RenderContext $context): Document {
		$resolve = static function (Node $node, bool $inLink) use (&$resolve): Node {
			if ($node instanceof Image) {
				return !$node->isWeb() ? $node : ($inLink ? new Text("[{$node->label()}]") : $node->link());
			}
			$inLink = $inLink || self::isLink($node);
			return Tree::mapChildren($node, static fn (Node $child): Node => $resolve($child, $inLink));
		};
		return Tree::mapDocument($document, static fn (Node $node): Node => $resolve($node, false));
	}

	private static function isLink(Node $node): bool {
		return $node instanceof UrlLink || $node instanceof PopupLink || $node instanceof CommandLink
			|| $node instanceof ClientCommandLink || $node instanceof ItemLink || $node instanceof NanoLink
			|| $node instanceof SkillLink || $node instanceof CharLink || $node instanceof WaypointLink;
	}
}
