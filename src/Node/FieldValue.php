<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A value of a field (<dd>); the children are inline nodes
 *
 * $unit and $note follow the value, in this order, each after a space. The note explains
 * the value (`719` with the note `(4.25 × the QL of the target)`): it is shown in italics,
 * never emphasised like the value, and the alignment of numeric values ignores it.
 *
 * The value's inline content is emphasised as a whole by the exporters, unless
 * $emphasised is false: then it is shown like the term before it, plain, and only the
 * own styles of its children show (for a mixed value, e.g. "1000-1086" with only the
 * numbers in <strong>).
 */
final class FieldValue extends Container {
	/**
	 * @param list<Node> $note       Inline content; empty for no note
	 * @param bool       $emphasised Whether the exporters wrap the value in their emphasis (default, false = plain)
	 */
	public function __construct(
		public readonly ?string $unit=null,
		public readonly array $note=[],
		public readonly bool $emphasised=true,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}
}
