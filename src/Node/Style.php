<?php declare(strict_types=1);

namespace AO\Markup\Node;

/** Content with a named (semantic or colour) style */
final class Style extends Container implements InlineNode {
	/**
	 * The style's own colour (#RRGGBB), e.g. a light tint of the enclosing colour that a
	 * transformer set through withColor(); the colour-resolving renderers use it instead
	 * of the theme colour. Dropped by the AoXML serializer: it never enters a document
	 * through parsing.
	 */
	public readonly ?string $color;

	/**
	 * @param null|string|Node $color A colour (#RRGGBB) sets the style's own colour;
	 *                                anything else is a child, so that
	 *                                `new Style($style, ...$children)` needs no hole for
	 *                                the colour. The copying way to one is withColor().
	 */
	public function __construct(
		public readonly StyleName $style,
		null|string|Node $color=null,
		Node ...$children,
	) {
		if ($color instanceof Node) {
			$children = [$color, ...$children];
			$color = null;
		}
		parent::__construct(...$children);
		$this->color = $color;
	}

	/** A copy of this style with $color (or without, if $color is null), keeping the children and their identity */
	public function withColor(?string $color): self {
		if ($color === $this->color) {
			return $this;
		}
		return new self($this->style, $color, ...$this->children);
	}
}
