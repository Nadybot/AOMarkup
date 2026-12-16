<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A value of a field (<dd>); the children are inline nodes
 *
 * $unit and $note follow the value, in this order, each after a space. The note explains
 * the value (`719` with the note `(4.25 × the QL of the target)`): it is shown in italics,
 * never emphasised like the value, and the alignment of numeric values ignores it.
 */
final class FieldValue extends Container {
	/** @param list<Node> $note Inline content; empty for no note */
	public function __construct(
		public readonly ?string $unit=null,
		public readonly array $note=[],
		Node ...$children,
	) {
		parent::__construct(...$children);
	}
}
