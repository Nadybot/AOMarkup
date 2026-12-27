<?php declare(strict_types=1);

namespace AO\Markup\Builder;

use AO\Markup\Content;
use AO\Markup\Node\{Heading, Node, Section};
use Stringable;

/**
 * A section: its title is one line of inline content, the add() content are its blocks
 *
 * indent() opts the section out of its own indent level (`<section indent="false">`);
 * a section in it still indents its own one level.
 */
final class SectionBuilder extends BlockBuilder {
	use HasBlocks;

	public function __construct(
		private null|string|int|float|Stringable|Content $title,
		private bool $indent=true,
	) {
	}

	/** The section without (or with) its own indent level, like AoXML's `indent="false"` */
	public function indent(bool $indent=true): static {
		$this->indent = $indent;
		return $this;
	}

	public function node(BuildContext $context): Node {
		return (new Section(new Heading(2, ...ContentConverter::inline([$this->title], $context)), ...$this->blocks($context)))
			->withIndent($this->indent);
	}
}
