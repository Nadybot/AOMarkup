<?php declare(strict_types=1);

namespace AO\Markup\Node;

/** A heading; sections nest, so the title of a section in a section is level 3 */
final class Heading extends Container implements BlockNode {
	/** The deepest heading: a `<section>` in a section has an `<h3>` title, and sections nest no deeper */
	public const MAX_LEVEL = 3;

	/**
	 * A level-3 heading has no style tag of its own beyond `header3`; deeper levels are
	 * clamped to it, because `<section>`s nest at most 2 levels deep
	 *
	 * @param 1|2|3 $level
	 */
	public readonly int $level;

	public function __construct(int $level, Node ...$children) {
		parent::__construct(...$children);
		$this->level = max(1, min(self::MAX_LEVEL, $level));
	}
}
