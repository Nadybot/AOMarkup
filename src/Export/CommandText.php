<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Context\PlaceholderProvider;
use AO\Markup\Node\{CommandChannel, CommandDisplay, CommandLink};
use Closure;

/**
 * The texts of a bot command that every exporter needs
 *
 * @internal
 */
final class CommandText {
	/**
	 * The link text: the label, or the command as the user would type it
	 *
	 * @param Closure(string):string $placeholder The value of a placeholder
	 */
	public static function label(CommandLink $node, Closure $placeholder): string {
		if (is_string($node->label)) {
			return $node->label;
		}
		$command = $placeholder(PlaceholderProvider::SYMBOL) . $node->text();
		return $node->label === CommandDisplay::Command ? $command : self::channel($node->via, $command, $placeholder);
	}

	/**
	 * The chat command that sends $command (with prefix) to the bot: "/tell Bot !help"
	 *
	 * @param Closure(string):string $placeholder The value of a placeholder
	 */
	public static function channel(CommandChannel $via, string $command, Closure $placeholder): string {
		return match ($via) {
			CommandChannel::Tell => '/tell ' . $placeholder(PlaceholderProvider::MY_NAME) . " {$command}",
			CommandChannel::Priv => '/g ' . $placeholder(PlaceholderProvider::MY_NAME) . " {$command}",
			CommandChannel::Org => "/o {$command}",
		};
	}
}
