<?php declare(strict_types=1);

namespace AO\Markup\Node;

/** All named styles of AoXML, semantic ones first */
enum StyleName: string {
	/** Is this a semantic style, or just a raw colour? */
	public function isSemantic(): bool {
		return match ($this) {
			self::Black, self::White, self::Yellow, self::Blue, self::Green,
			self::Red, self::Orange, self::Grey, self::Cyan, self::Violet => false,
			default => true,
		};
	}

	case Header = 'header';
	case Header2 = 'header2';

	/** Emphasis; the theme shows it in its highlight colour */
	case Strong = 'strong';

	/** Code: a command, a formula, a code block's lines; looks like Strong */
	case Code = 'code';

	case On = 'on';
	case Off = 'off';
	case Neutral = 'neutral';
	case Omni = 'omni';
	case Clan = 'clan';
	case Unknown = 'unknown';

	/** Content of an Alien Invasion perk or item; the theme shows it in its green */
	case AiColor = 'aicolor';

	/** Content of a Shadowlands perk or item (and base-game content that used this convention); the theme shows it in its Light Red */
	case SlColor = 'slcolor';

	case Match = 'match';
	case Selected = 'selected';
	case Syntax = 'syntax';

	/** What the user typed, echoed back (a search term, a name); the exporter adds quotes */
	case Kbd = 'kbd';

	/** An error message; no look of its own, a bot styles it with a Transformer */
	case Error = 'error';

	/** The confirmation that something was changed; no look of its own, like Error */
	case Success = 'success';

	case Underline = 'u';
	case Italic = 'i';
	case Black = 'black';
	case White = 'white';
	case Yellow = 'yellow';
	case Blue = 'blue';
	case Green = 'green';
	case Red = 'red';
	case Orange = 'orange';
	case Grey = 'grey';
	case Cyan = 'cyan';
	case Violet = 'violet';
}
