<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A symbol some clients cannot show: the emoji, and the plain text for those
 *
 * $emoji is any Unicode sequence (variation selectors, ZWJ sequences, skin tones,
 * flags). The game exporters show $alt unless told the client renders emojis.
 */
final class Emoji implements InlineNode {
	public function __construct(
		public readonly string $emoji,
		public readonly string $alt,
	) {
	}
}
