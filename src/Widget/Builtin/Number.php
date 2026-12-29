<?php declare(strict_types=1);

namespace AO\Markup\Widget\Builtin;

use AO\Markup\Export\TextContent;
use AO\Markup\Metric\TextMetric;
use AO\Markup\Node\{Align, Fragment, Node, Style, StyleName, Text};
use AO\Markup\Widget\{AsWidget, ExpansionContext, Widget};
use Psr\Log\LoggerInterface;

/**
 * An inline number padded to a width, e.g. <number width="3">98</number>
 *
 * Tables and field values align their numbers, but a number inside running text has
 * nothing to align to. A <number> carries its own width in digits, so rows that live in
 * separate <dl>s or <section>s still align, the way Nadybot's old Text::alignNumber() did.
 *
 * The padding is chosen at export time, in the target's metric: black zeros like a table
 * cell (as many whole digits as fit, the rest in spaces). Content that already fills the
 * width is kept as it is. Only numbers ("98", "1,200") are padded: anything else
 * ("98-103") is kept as it is, with a warning.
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
		if (!$this->pads($ctx->render->logger, ...$children)) {
			return new Fragment(...$children);
		}
		$metric = $ctx->metric;
		$gap = max(0, $this->width * $metric->width('0') - $metric->width(TextContent::of(...$children)));
		[$left, $right] = $this->split($gap);
		$paddingLeft = $this->pad($left, $metric, true);
		$paddingRight = $this->pad($right, $metric, false);
		return match ($this->align) {
			Align::Left => new Fragment(...[...$children, ...$paddingRight]),
			Align::Center => new Fragment(...[...$paddingLeft, ...$children, ...$paddingRight]),
			Align::Right => new Fragment(...[...$paddingLeft, ...$children]),
		};
	}

	/**
	 * Is $children padded? Only with a width, and only if it is a number; anything else is
	 * kept as it is, with a warning
	 *
	 * @phpstan-assert-if-true !null $this->width
	 */
	public function pads(LoggerInterface $logger, Node ...$children): bool {
		if ($this->width === null || $this->width < 1) {
			return false;
		}
		if (!TextContent::isNumeric(...$children)) {
			$content = TextContent::of(...$children);
			$logger->warning("<number>: \"{$content}\" is not a number, shown without padding");
			return false;
		}
		return true;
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
	 * The padding for $px pixels: black digits ($zeros) and the pixels that they leave over
	 * in spaces (rounded), or only spaces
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
		// Rounded to the nearest space, like the padding of table cells
		$spaces = $metric->spacesBetween(0, $rest);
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
