<?php declare(strict_types=1);

namespace AO\Markup\Export\Text;

/** How a monospace exporter lays out windows below the message */
final class WindowLayout {
	/**
	 * @param bool    $separator The empty line between the message and its windows is printed
	 *                           outside of any background (ANSI with a black background)
	 * @param string  $indent    Prefix of every non-empty line of a window, title included
	 * @param ?string $divider   A line between two windows instead of an empty one
	 */
	public function __construct(
		public readonly bool $separator=false,
		public readonly string $indent='',
		public readonly ?string $divider=null,
	) {
	}
}
