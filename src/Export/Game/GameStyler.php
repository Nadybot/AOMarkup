<?php declare(strict_types=1);

namespace AO\Markup\Export\Game;

use AO\Markup\Node\StyleName;

/** How AOML and BBML differ: colours of named styles and indentation */
interface GameStyler {
	/**
	 * $inner in the colour of $style; $style is never Underline, Italic, Error or Success
	 *
	 * $color is a per-instance colour set on the Style node (typically by a transformer);
	 * when there is one, it is used instead of the theme colour. BBML ignores it, as the
	 * receiving bot applies its own theme to the named style.
	 */
	public function style(StyleName $style, string $inner, ?string $color=null): string;

	/** One level of indentation */
	public function indent(): string;

	/** The bar in front of every line of a quote */
	public function quoteBar(): string;
}
