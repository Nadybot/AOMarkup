<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A symbol some clients cannot show: the emoji, and the plain text for those
 *
 * $emoji is any Unicode sequence (variation selectors, ZWJ sequences, skin tones,
 * flags). The game exporters show $alt unless told the client renders emojis.
 * Whitespace around the emoji in $emoji belongs to it: it is shown with the emoji and
 * dropped with it where $alt is shown, so `new Emoji('🌈 ', '')` leaves no stray space.
 */
final class Emoji implements InlineNode {
	public function __construct(
		public readonly string $emoji,
		public readonly string $alt,
	) {
	}
}
