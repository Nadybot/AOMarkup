<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Context\RenderContext;
use AO\Markup\Widget\WidgetNode;

/**
 * Renders a widget natively in one specific exporter, instead of its fallback
 *
 * @template-covariant T of \AO\Markup\Widget\Widget
 */
interface NativeRenderer {
	/** @return class-string<T> */
	public function getWidgetClass(): string;

	/** @param ContentRenderer $content Renders the widget's children in this exporter's format */
	public function render(WidgetNode $node, RenderContext $context, ContentRenderer $content): string;
}
