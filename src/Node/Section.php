<?php declare(strict_types=1);

namespace AO\Markup\Node;

/** A titled block, preferred position for page breaks in windows without PageBreak */
final class Section extends Container implements BlockNode {
	/** @param Heading $title A level-2 heading; `title="T"` is the equivalent if it is only text */
	public function __construct(
		public readonly Heading $title,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}
}
