<?php declare(strict_types=1);

namespace AO\Markup\Node;

/** Content in an explicit colour, e.g. from <font color=#123456> */
final class Color extends Container implements InlineNode {
	/** @param string $hex Colour in the form #RRGGBB */
	public function __construct(
		public readonly string $hex,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}

	/**
	 * Mix a colour toward another one
	 *
	 * Returns the colour $percent of the way from $from to $to: 0 gives $from,
	 * 100 gives $to. Each channel is rounded half up and clamped to 0-255; the
	 * result is uppercase #RRGGBB. The input is assumed to be well-formed #RRGGBB.
	 *
	 * @param string $from    Colour in the form #RRGGBB
	 * @param string $to      Colour in the form #RRGGBB
	 * @param int    $percent Share of $to, 0-100
	 */
	public static function mix(string $from, string $to, int $percent): string {
		$channel = static fn (int $offset): int => max(
			0,
			min(255, (int)round(hexdec(substr($from, $offset, 2)) + (hexdec(substr($to, $offset, 2)) - hexdec(substr($from, $offset, 2))) * $percent / 100))
		);
		return sprintf('#%02X%02X%02X', $channel(1), $channel(3), $channel(5));
	}
}
