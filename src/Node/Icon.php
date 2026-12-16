<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * An item icon (<icon id>): an image from the resource database, always 48×48 pixels
 *
 * Targets without images show nothing; HTML needs LinkResolver::iconUrl().
 */
final class Icon implements InlineNode {
	/** The size of every item icon in pixels, wide and high */
	public const SIZE = 48;

	/** @param int $id The rdb id, as `icon` in the item database */
	public function __construct(
		public readonly int $id,
	) {
	}
}
