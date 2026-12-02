<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Node\{Style, StyleName, Text};

/** How exporters render an unavailable command: its label as <black>, invisible but keeping its width */
final class Unavailable {
	public static function of(string $label): Style {
		return new Style(StyleName::Black, new Text($label));
	}
}
