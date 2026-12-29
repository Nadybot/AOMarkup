<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A titled block, preferred position for page breaks in windows without PageBreak
 *
 * The content is indented by one level, unless the section opts out (`indent="false"`,
 * $indented false): then it is shown at the level of its title, while a section in it
 * still indents its own one level.
 */
final class Section extends Container implements BlockNode {
	/**
	 * @param Heading $title    A heading of the section's nesting level; `title="T"` is the
	 *                          equivalent if it is only text
	 * @param bool    $indented Whether the content gets the section's own indent level
	 *                          (default, false = `indent="false"`)
	 */
	public function __construct(
		public readonly Heading $title,
		public readonly bool $indented=true,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}
}
