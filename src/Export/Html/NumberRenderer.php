<?php declare(strict_types=1);

namespace AO\Markup\Export\Html;

use AO\Markup\Context\RenderContext;
use AO\Markup\Export\{ContentRenderer, NativeRenderer};
use AO\Markup\Widget\Builtin\Number;
use AO\Markup\Widget\WidgetNode;

/**
 * <number> as an inline-block span, aligned in a min-width box in ch
 *
 * A proportional font cannot pad a number into alignment; a box of
 * min-width: <width>ch with text-align can.
 *
 * @implements NativeRenderer<Number>
 */
final class NumberRenderer implements NativeRenderer {
	public function getWidgetClass(): string {
		return Number::class;
	}

	public function render(WidgetNode $node, RenderContext $context, ContentRenderer $content): string {
		$number = $node->widget;
		if (!$number instanceof Number) {
			return '';
		}
		$inner = $content->inline(...$node->children);
		if (!$number->pads($context->logger, ...$node->children)) {
			return $inner;
		}
		$align = $number->align->value;
		return '<span class="aom-number" style="min-width:' . Html::number($number->width)
			. "ch;text-align:{$align}\">{$inner}</span>";
	}
}
