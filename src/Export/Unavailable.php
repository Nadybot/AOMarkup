<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Node\{CommandLink, Style, StyleName, Text};

/** How exporters render an unavailable command: its text as <black>, invisible but keeping its width */
final class Unavailable {
	/** @param string $text The text of the command, if it has no label */
	public static function of(CommandLink $node, string $text): Style {
		return count($node->children) > 0
			? new Style(StyleName::Black, ...$node->children)
			: new Style(StyleName::Black, new Text($text));
	}
}
