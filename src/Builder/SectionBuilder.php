<?php declare(strict_types=1);

namespace AO\Markup\Builder;

use AO\Markup\Content;
use AO\Markup\Node\{Heading, Node, Section};
use Stringable;

/** A section: its title is one line of inline content, the add() content are its blocks */
final class SectionBuilder extends BlockBuilder {
	use HasBlocks;

	public function __construct(
		private readonly null|string|int|float|Stringable|Content $title,
	) {
	}

	public function node(BuildContext $context): Node {
		return new Section(new Heading(2, ...ContentConverter::inline([$this->title], $context)), ...$this->blocks($context));
	}
}
