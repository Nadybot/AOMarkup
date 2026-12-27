<?php declare(strict_types=1);

namespace AO\Markup\Node;

use AO\Markup\Context\Theme;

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

	/** The style of a heading: `<h1>`, `<h2>`, `<h3>` */
	public static function headerOf(int $level): self {
		return match (true) {
			$level <= 1 => self::Header,
			$level === 2 => self::Header2,
			default => self::Header3,
		};
	}

	/**
	 * The colour of this style in a theme, like Theme::colorOf()
	 *
	 * A heading level the theme has no colour for falls back to the Strong colour: the
	 * heading keeps an emphasis look everywhere, even from a theme that only knows levels 1 and 2.
	 */
	public function colorOf(Theme $theme): ?string {
		return $theme->colorOf($this) ?? match ($this) {
			self::Header3 => $theme->colorOf(self::Strong),
			default => null,
		};
	}

	case Header = 'header';
	case Header2 = 'header2';

	/**
	 * The colour of the deepest heading: a section in a section. A theme may give it its own
	 * colour; without one it looks like Strong (`headerOf()` gives it for every level without
	 * the theme colour of a `header` style of its own)
	 */
	case Header3 = 'header3';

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
