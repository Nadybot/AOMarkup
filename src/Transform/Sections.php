<?php declare(strict_types=1);

namespace AO\Markup\Transform;

use AO\Markup\Document;
use AO\Markup\Node\{Heading, Node, Section};

/**
 * The title of a <section> is a heading of its nesting level: an <h2> at the top level,
 * an <h3> in a section in a section (docs/AoXML.md §2)
 *
 * The parser gives every title the level of where the `<section>` is written. Documents built
 * in code can nest a `<section>` in another one after the fact, e.g. `B::section('Outer')`
 * with another document added to its content: relevel() gives every title the level of the
 * nesting it ended up in, so the tree keeps the invariant the serializer and the exporters
 * rely on. Deeper than 2 levels of nesting clamps the title to an `<h3>`.
 */
final class Sections {
	public static function relevel(Document $document): Document {
		return Tree::walkDocument($document, static function (Node $node, array $stack): Node {
			if (!$node instanceof Section) {
				return $node;
			}
			$depth = count(array_filter($stack, static fn (Node $n): bool => $n instanceof Section));
			$level = min(3, 2 + $depth);
			if ($level === $node->title->level) {
				return $node;
			}
			return (new Section(new Heading($level, ...$node->title->children), ...$node->children))->withIndent($node->isIndented());
		});
	}
}
