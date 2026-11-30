<?php declare(strict_types=1);

namespace AO\Markup\Builder;

use AO\Markup\{Document, Window};

/**
 * A finished window of a document that is merged into another one
 *
 * @internal
 */
final class DocumentWindow {
	public function __construct(
		public readonly Document $document,
		public readonly Window $window,
	) {
	}

	/** Identifies the window across build passes: the same document and window id */
	public function key(): string {
		return 'd' . spl_object_id($this->document) . ':' . $this->window->id;
	}
}
