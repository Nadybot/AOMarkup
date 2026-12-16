<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A link to an item; the children are its name (the link text)
 *
 * With an $icon, targets that can show images show the icon in the link, before the name or
 * instead of it ($show); the others show the name.
 */
final class ItemLink extends Container implements InlineNode {
	/** @param ?int $icon The rdb id of the item's icon (see Icon) */
	public function __construct(
		public readonly int $lowId,
		public readonly int $highId,
		public readonly int $ql,
		public readonly ?int $icon=null,
		public readonly ItemShow $show=ItemShow::Both,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}
}
