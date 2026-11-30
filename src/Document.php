<?php declare(strict_types=1);

namespace AO\Markup;

use AO\Markup\Node\Fragment;

/**
 * A message: its body plus all windows referenced from it
 *
 * A document is content, too: in Build::document() and the block builders, its body is
 * spliced in where it is placed, and its windows are added (renamed if their ids collide).
 */
final class Document implements Content {
	/** @param array<string,Window> $windows Windows by id */
	public function __construct(
		public readonly Fragment $body=new Fragment(),
		public readonly array $windows=[],
	) {
	}

	public function getWindow(string $id): ?Window {
		return $this->windows[$id] ?? null;
	}

	public function withBody(Fragment $body): self {
		return new self($body, $this->windows);
	}

	public function withWindow(Window $window): self {
		$windows = $this->windows;
		$windows[$window->id] = $window;
		return new self($this->body, $windows);
	}
}
