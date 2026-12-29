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
	private ?string $color = null;

	public function __construct(
		public readonly StyleName $style,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}

	/**
	 * A copy of this style with its own colour (#RRGGBB), or without one if $color is null;
	 * the children and their identity are kept
	 *
	 * Anything but #RRGGBB is ignored and gives this style back unchanged: the colour is
	 * written into the markup of the colour-resolving exporters as it is.
	 */
	public function withColor(?string $color): self {
		if ($color !== null) {
			if (\Safe\preg_match('/^#[0-9A-F]{6}$/i', $color) !== 1) {
				return $this;
			}
			$color = strtoupper($color);
		}
		if ($color === $this->color) {
			return $this;
		}
		$copy = clone $this;
		$copy->color = $color;
		return $copy;
	}

	/** The style's own colour (#RRGGBB) instead of the theme's, if a transformer set one */
	public function color(): ?string {
		return $this->color;
	}
}
