<?php declare(strict_types=1);

namespace AO\Markup\Context;

/** Creates URLs for game objects, for targets outside the game client */
interface LinkResolver {
	public function itemUrl(int $lowId, int $highId, int $ql): ?string;

	public function nanoUrl(int $id): ?string;

	/**
	 * The image of an item icon (rdb id), for targets that show images from URLs
	 *
	 * @return ?string Null if no icon URL is known: the target shows the item's name only
	 */
	public function iconUrl(int $icon): ?string;
}
