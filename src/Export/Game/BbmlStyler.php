<?php declare(strict_types=1);

namespace AO\Markup\Export\Game;

use AO\Markup\Node\StyleName;

/** Budabot markup: named colours closed with <end>, so the receiving bot applies its theme */
final class BbmlStyler implements GameStyler {
	public function style(StyleName $style, string $inner, ?string $color=null): string {
		$tag = match ($style) {
			StyleName::Strong, StyleName::Code, StyleName::Syntax, StyleName::Kbd => 'highlight',
			// BBML has no tag for the deepest heading level; it looks like Strong
			StyleName::Header3 => 'highlight',
			StyleName::Match => 'red',
			StyleName::Selected => 'yellow',
			default => $style->value,
		};
		return "<{$tag}>{$inner}<end>";
	}

	public function indent(): string {
		return '<tab>';
	}

	/** A raw colour: the receiving bot has no theme colour for it */
	public function quoteBar(): string {
		return '<grey>|<end>';
	}
}
