<?php declare(strict_types=1);

namespace AO\Markup;

use AO\Markup\Node\{Container, Node};

/** The content of a popup window */
final class Window extends Container {
	/**
	 * @param string $id      Id referenced by PopupLink::$window
	 * @param string $title   Window title; empty for a literal window
	 * @param bool   $literal Rendered by someone else (another bot): already sized and
	 *                        coloured, so exporters add no title or window colour, and
	 *                        the Paginator never splits it
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $title,
		public readonly bool $literal=false,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}
}
