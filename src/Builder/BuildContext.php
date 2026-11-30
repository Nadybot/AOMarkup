<?php declare(strict_types=1);

namespace AO\Markup\Builder;

use AO\Markup\Document;

/**
 * State of one build: the ids of the windows that popup links open
 *
 * Every window a link is built for is recorded, in order, and so are the windows of every
 * document that is merged. A window keeps its own id, or gets the next free "window1",
 * "window2", … if it has none or its id is taken.
 *
 * @internal
 */
final class BuildContext {
	/** @var array<string,WindowBuilder|DocumentWindow> The windows in order, by key() */
	private array $windows = [];

	/** @var array<string,string> Window id by key() */
	private array $ids = [];

	/** @var array<string,true> */
	private array $taken = [];

	private int $next = 1;

	/**
	 * A context with the ids of these windows assigned in this order
	 *
	 * Own ids are reserved first, so a generated id never takes the id of a window
	 * that comes later.
	 *
	 * @param list<WindowBuilder|DocumentWindow> $windows
	 */
	public static function for(array $windows): self {
		$context = new self();
		foreach ($windows as $window) {
			$id = self::ownId($window);
			if (isset($id) && !isset($context->taken[$id])) {
				$context->ids[self::key($window)] = $id;
				$context->taken[$id] = true;
			}
		}
		foreach ($windows as $window) {
			$context->idOf($window);
		}
		return $context;
	}

	/** The id of a window; records the window if it is new */
	public function idOf(WindowBuilder|DocumentWindow $window): string {
		$key = self::key($window);
		$this->windows[$key] ??= $window;
		if (isset($this->ids[$key])) {
			return $this->ids[$key];
		}
		$id = self::ownId($window);
		if ($id === null || isset($this->taken[$id])) {
			do {
				$id = 'window' . $this->next++;
			} while (isset($this->taken[$id]));
		}
		$this->taken[$id] = true;
		return $this->ids[$key] = $id;
	}

	/** Record all windows of a document that is merged, in its order */
	public function addDocument(Document $document): void {
		foreach ($document->windows as $window) {
			$this->idOf(new DocumentWindow($document, $window));
		}
	}

	/** The id that the window $id of a merged document has now */
	public function idInDocument(Document $document, string $id): ?string {
		$window = $document->getWindow($id);
		return $window === null ? null : $this->idOf(new DocumentWindow($document, $window));
	}

	/** @return list<WindowBuilder|DocumentWindow> The windows links were built for, in order */
	public function windows(): array {
		return array_values($this->windows);
	}

	private static function key(WindowBuilder|DocumentWindow $window): string {
		return $window instanceof DocumentWindow ? $window->key() : 'b' . spl_object_id($window);
	}

	private static function ownId(WindowBuilder|DocumentWindow $window): ?string {
		return $window instanceof DocumentWindow ? $window->window->id : $window->id;
	}
}
