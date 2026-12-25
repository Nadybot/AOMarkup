<?php declare(strict_types=1);

namespace AO\Markup\Widget\Builtin;

use AO\Markup\Export\TextContent;
use AO\Markup\Metric\TextMetric;
use AO\Markup\Node\{Align, Fragment, Node, Style, StyleName, Text};
use AO\Markup\Widget\{AsWidget, ExpansionContext, Widget};

/**
 * An inline number padded to a width, e.g. <number width="3">98</number>
 *
 * Tables and field values align their numbers, but a number inside running text has
 * nothing to align to. A <number> carries its own width, so rows that live in separate
 * <dl>s or <section>s still align, the way Nadybot's old Text::alignNumber() did.
 *
 * The padding is chosen at export time, in the target's metric: numeric content ("98",
 * "1,200") pads with black zeros like a table cell (as many whole digits as fit, the
 * rest in space widths), anything else ("98-103") with spaces. Content that already
 * fills the width is kept as it is.
 *
 * align="right" (the default) pads on the left, align="left" pads on the right. HTML
 * aligns it natively (min-width in ch). The fallback loses in a proportional font
 * (Discord): the black zeros are invisible there, so the content is kept as it is.
 */
#[AsWidget('number', void: false)]
final class Number implements Widget {
	public function __construct(
		public readonly ?int $width=null,
		public readonly Align $align=Align::Right,
	) {
	}

	public function fallback(ExpansionContext $ctx, Node ...$children): Node {
		if ($this->width === null || $this->width < 1) {
			return new Fragment(...$children);
		}
		$metric = $ctx->metric;
		$numeric = TextContent::isNumeric(...$children);
		$unitWidth = $numeric ? $metric->width('0') : $metric->spaceWidth();
		$gap = max(0, $this->width * $unitWidth - $metric->width(TextContent::of(...$children)));
		[$left, $right] = $this->split($gap);
		$paddingLeft = $this->pad($left, $metric, $numeric);
		$paddingRight = $this->pad($right, $metric, false);
		return match ($this->align) {
			Align::Left => new Fragment(...[...$children, ...$paddingRight]),
			Align::Center => new Fragment(...[...$paddingLeft, ...$children, ...$paddingRight]),
			Align::Right => new Fragment(...[...$paddingLeft, ...$children]),
		};
	}

	/**
	 * Split the padding into what goes before and after the content
	 *
	 * @return array{int,int} The pixel widths of the left and right padding
	 */
	private function split(int $gap): array {
		return match (true) {
			$this->align === Align::Left => [0, $gap],
			$this->align === Align::Center => [intdiv($gap, 2), $gap - intdiv($gap, 2)],
			default => [$gap, 0],
		};
	}

	/**
	 * The padding for $px pixels: black digits for numbers, the pixels that the digits
	 * leave over in space widths, spaces for anything else
	 *
	 * @return list<Node>
	 */
	private function pad(int $px, TextMetric $metric, bool $zeros): array {
		if ($px <= 0) {
			return [];
		}
		$digit = $metric->width('0');
		$count = ($zeros && $digit > 0) ? intdiv($px, $digit) : 0;
		$rest = $px - $count * $digit;
		$spaces = $metric->spaceWidth() > 0 ? (int)ceil($rest / $metric->spaceWidth()) : 0;
		$padding = [];
		if ($count > 0) {
			$padding []= new Style(StyleName::Black, new Text(str_repeat('0', $count)));
		}
		if ($spaces > 0) {
			$padding []= new Text(str_repeat(' ', $spaces));
		}
		return $padding;
	}
}
