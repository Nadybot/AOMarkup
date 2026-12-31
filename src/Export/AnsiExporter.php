<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Context\RenderContext;
use AO\Markup\Document;
use AO\Markup\Export\Text\{AnsiStyler, MonospaceRenderer, WindowLayout};
use AO\Markup\Metric\{MonospaceMetric, TextMetric};
use AO\Markup\Transform\{PlaceholderResolver, WebImageResolver, WidgetExpander};

/** Terminal output with optional 24-bit colours, OSC 8 hyperlinks and monospace tables */
final class AnsiExporter extends BaseExporter {
	/**
	 * @param string  $bullet          Prefix of unordered list items, followed by a space
	 * @param bool    $colors          False for no colours, keeping underline, italic and hyperlinks
	 * @param bool    $blackBackground True renders on a black background, for terminals with a light one
	 * @param bool    $windowSeparator The empty line between the message and its windows is printed
	 *                                 without the black background, as a visible separator
	 * @param string  $windowIndent    Prefix of every line of a window, title included
	 * @param ?string $windowDivider   A line between two windows, e.g. str_repeat('-', 75)
	 */
	public function __construct(
		public readonly string $bullet='•',
		public readonly bool $colors=true,
		public readonly bool $blackBackground=false,
		public readonly bool $windowSeparator=false,
		public readonly string $windowIndent='',
		public readonly ?string $windowDivider=null,
	) {
	}

	public function export(Document $document, RenderContext $context): string {
		$document = (new PlaceholderResolver())->transform($document, $context);
		$document = (new WidgetExpander($this->getMetric()))->transform($document, $context);
		$document = (new WebImageResolver())->transform($document, $context);
		$styler = new AnsiStyler($this->colors, $this->blackBackground);
		$layout = new WindowLayout($this->windowSeparator, $this->windowIndent, $this->windowDivider);
		$result = (new MonospaceRenderer($context, $this->getMetric(), $styler, $this->bullet, $layout))->render($document);
		if ($this->blackBackground && $result !== '') {
			/* $result always ends in "\n"; the reset has to come before it, so the newline is printed without the black background (background colour erase) */
			return "\e[40m" . substr($result, 0, -1) . "\e[0m\n";
		}
		return $result;
	}

	public function getMetric(): TextMetric {
		return new MonospaceMetric();
	}

	public function getFormat(): string {
		return 'ansi';
	}
}
