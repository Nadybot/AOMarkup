<?php declare(strict_types=1);

namespace AO\Markup\Export\Text;

use function Safe\preg_replace;

use Closure;

/**
 * 24-bit ANSI colours and OSC 8 hyperlinks
 *
 * Colours are a stack: closing one restores the enclosing colour, and resets
 * at the outermost level.
 */
final class AnsiStyler implements TextStyler {
	/** @var list<string> */
	private array $stack = [];

	/**
	 * @param bool $colors          false for no foreground colours at all
	 * @param bool $blackBackground true renders on a black background, for
	 *                              terminals with a light one
	 */
	public function __construct(
		private bool $colors=true,
		private bool $blackBackground=false,
	) {
	}

	public function color(string $hex, Closure $inner): string {
		if (!$this->colors) {
			return $inner();
		}
		$this->stack []= $hex;
		$result = self::fg($hex) . $inner();
		array_pop($this->stack);
		$previous = $this->stack[count($this->stack) - 1] ?? null;
		return $result . (isset($previous) ? self::fg($previous) : $this->restore());
	}

	public function underline(Closure $inner): string {
		return "\e[4m" . $inner() . "\e[24m";
	}

	public function italic(Closure $inner): string {
		return "\e[3m" . $inner() . "\e[23m";
	}

	public function link(?string $url, string $color, Closure $inner): string {
		$text = $this->underline(
			$this->colors ? fn (): string => $this->color($color, $inner) : $inner
		);
		return isset($url) ? self::hyperlink($url, $text) : $text;
	}

	public function url(string $url, string $text, bool $textIsUrl): string {
		return $text;
	}

	/** A reset, so the line is not filled with the black background */
	public function pause(): string {
		return $this->blackBackground ? "\e[0m" : '';
	}

	/** The black background and the current colour again */
	public function resume(): string {
		if (!$this->blackBackground) {
			return '';
		}
		$current = $this->stack[count($this->stack) - 1] ?? null;
		return "\e[40m" . (isset($current) ? self::fg($current) : '');
	}

	public function visible(string $text): string {
		return preg_replace(["/\e\\]8;;[^\e]*\e\\\\/", "/\e\\[[0-9;]*m/"], '', $text);
	}

	/**
	 * The sequence to leave the outermost colour with
	 *
	 * The black background we set has to survive it until the exporter resets
	 * the terminal, and a full reset would also wipe underline and italic.
	 */
	private function restore(): string {
		return $this->blackBackground ? "\e[39;40m" : "\e[0m";
	}

	private static function hyperlink(string $url, string $text): string {
		return "\e]8;;{$url}\e\\{$text}\e]8;;\e\\";
	}

	private static function fg(string $hex): string {
		$rgb = array_map(static fn (string $c): int => (int)hexdec($c), str_split(substr($hex, 1), 2));
		return "\e[38;2;" . implode(';', $rgb) . 'm';
	}
}
