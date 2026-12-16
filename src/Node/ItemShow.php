<?php declare(strict_types=1);

namespace AO\Markup\Node;

/** What an item link with an icon shows where the target can show images; elsewhere it shows the name */
enum ItemShow: string {
	/** The icon, then the name */
	case Both = 'both';

	/** Only the icon */
	case Icon = 'icon';

	/** Only the name */
	case Text = 'text';
}
