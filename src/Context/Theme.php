<?php declare(strict_types=1);

namespace AO\Markup\Context;

use AO\Markup\Node\StyleName;

/** Maps styles to colours */
interface Theme {
	/**
	 * Colour (#RRGGBB) of a style, or null if the style is not a colour (u, i) or the theme
	 * has none for it
	 *
	 * This is what a theme implements; to resolve the colour of a style, use
	 * StyleName::colorOf(), which adds the fallbacks (header3 without a colour of its own
	 * looks like strong).
	 */
	public function colorOf(StyleName $style): ?string;

	/** Default text colour of window content in the game, and of the whole text output (ANSI) */
	public function windowColor(): string;

	/** Colour of links in targets that colour them themselves (ANSI, HTML) */
	public function linkColor(): string;

	/** Colour of the bar in front of every line of a <quote> (game, ANSI) */
	public function quoteColor(): string;
}
