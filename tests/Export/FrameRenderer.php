<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Context\RenderContext;
use AO\Markup\Export\{ContentRenderer, NativeRenderer};
use AO\Markup\Widget\Builtin\Optional;
use AO\Markup\Widget\WidgetNode;

/**
 * A test renderer: the children of <optional> between rule lines, like Nadybot's <frame>
 *
 * @implements NativeRenderer<Optional>
 */
final class FrameRenderer implements NativeRenderer {
	public function getWidgetClass(): string {
		return Optional::class;
	}

	public function render(WidgetNode $node, RenderContext $context, ContentRenderer $content): string {
		return "---\n" . $content->inline(...$node->children) . "\n---";
	}
}
