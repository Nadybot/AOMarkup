<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Node\Node;

/**
 * Renders nodes in the format of the exporter that calls a NativeRenderer
 *
 * A native renderer uses it for the children of its widget, so links, styles and colours in
 * them come out as everywhere else in that target.
 */
interface ContentRenderer {
	/** Inline nodes in the target format (Discord: Markdown, HTML: HTML) */
	public function inline(Node ...$nodes): string;

	/** Blocks, with the target's separation between them */
	public function blocks(Node ...$nodes): string;
}
