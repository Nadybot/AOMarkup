<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A titled block, preferred position for page breaks in windows without PageBreak
 *
 * The content is indented by one level (`indent="false"`), unless the section opts out:
 * a section with `withIndent(false)` shows its content at the level of its title, while a
 * section in it still indents its own one level.
 */
final class Section extends Container implements BlockNode {
	/** A flag with a copy setter, like FieldList::$horizontal: a promoted constructor parameter
	 * would clash with the variadic children */
	private bool $indent = true;

	/**
	 * @param Heading $title A heading of the section's nesting level; `title="T"` is the
	 *                       equivalent if it is only text
	 */
	public function __construct(
		public readonly Heading $title,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}

	/** The section with (or without) its own indent level, like `indent` */
	public function withIndent(bool $indent=true): self {
		$section = clone $this;
		$section->indent = $indent;
		return $section;
	}

	/** Does the content of this section get the indent level of it? */
	public function isIndented(): bool {
		return $this->indent;
	}
}
