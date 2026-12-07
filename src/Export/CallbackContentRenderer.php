<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Node\Node;
use Closure;

/** @internal A ContentRenderer on the private methods of an exporter's renderer */
final class CallbackContentRenderer implements ContentRenderer {
	/**
	 * @param Closure(list<Node>):string $inline
	 * @param Closure(list<Node>):string $blocks
	 */
	public function __construct(
		private Closure $inline,
		private Closure $blocks,
	) {
	}

	public function inline(Node ...$nodes): string {
		return ($this->inline)(array_values($nodes));
	}

	public function blocks(Node ...$nodes): string {
		return ($this->blocks)(array_values($nodes));
	}
}
