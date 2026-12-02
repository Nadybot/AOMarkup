<?php declare(strict_types=1);

namespace AO\Markup\Node;

use AO\Markup\Export\TextContent;

/**
 * A command for this bot, without command prefix
 *
 * The command is text and items: an item in a command is dragged into the chat, never
 * typed, so the game exporters write it as an item link. The label is the link text,
 * or how to generate it from the command.
 *
 * An unavailable command is not a link: its label is invisible and keeps its width,
 * like <black>, so state items such as [ON] next to [OFF] stay aligned. Only an
 * unavailable command may have an empty command.
 */
final class CommandLink implements InlineNode {
	/**
	 * @param list<Text|ItemLink>   $command The command, without prefix
	 * @param string|CommandDisplay $label   The link text, or how to generate it
	 */
	public function __construct(
		public readonly array $command,
		public readonly string|CommandDisplay $label=CommandDisplay::Command,
		public readonly CommandChannel $via=CommandChannel::Tell,
		public readonly bool $unavailable=false,
	) {
	}

	/** A command that is only text */
	public static function of(string $command, string|CommandDisplay $label=CommandDisplay::Command, CommandChannel $via=CommandChannel::Tell, bool $unavailable=false): self {
		return new self($command === '' ? [] : [new Text($command)], $label, $via, $unavailable);
	}

	/**
	 * The command from inline content: text and items stay, any other node becomes its text
	 *
	 * @return list<Text|ItemLink>
	 */
	public static function commandOf(Node ...$content): array {
		$command = [];
		$text = '';
		foreach ($content as $node) {
			if ($node instanceof ItemLink) {
				if ($text !== '') {
					$command []= new Text($text);
					$text = '';
				}
				$command []= $node;
				continue;
			}
			$text .= $node instanceof LineBreak ? ' ' : TextContent::of($node);
		}
		if ($text !== '') {
			$command []= new Text($text);
		}
		return $command;
	}

	/** The command as text, without prefix: an item by its name */
	public function text(): string {
		return implode('', array_map(
			static fn (Text|ItemLink $part): string => $part instanceof Text ? $part->text : self::itemName($part),
			$this->command
		));
	}

	/** The name of an item in a command; "QL 200" if the item has no content */
	public static function itemName(ItemLink $item): string {
		$name = TextContent::of(...$item->children);
		return $name === '' ? "QL {$item->ql}" : $name;
	}
}
