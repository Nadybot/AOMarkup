<?php declare(strict_types=1);

namespace AO\Markup\Builder;

use AO\Markup\Node\{Heading, Keep, Node, Paragraph, Preformatted, Style, StyleName, Text};

/**
 * Inline content put in front of the first line or after the last line of blocks
 *
 * @internal
 */
final class Compose {
	/**
	 * @param list<Node> $prefix Inline nodes
	 * @param list<Node> $blocks
	 *
	 * @return list<Node>
	 */
	public static function prepend(array $prefix, array $blocks): array {
		$first = $blocks[0] ?? null;
		$joined = match (true) {
			$first instanceof Paragraph => new Paragraph(...self::joinTexts($prefix, $first->children)),
			$first instanceof Preformatted => new Preformatted(...self::joinTexts($prefix, $first->children)),
			$first instanceof Heading => new Paragraph(...[...$prefix, self::headingLine($first)]),
			$first instanceof Keep && count($first->children) > 0 => new Keep(...self::prepend($prefix, $first->children)),
			default => null,
		};
		if ($joined === null) {
			return [new Paragraph(...$prefix), ...$blocks];
		}
		$blocks[0] = $joined;
		return $blocks;
	}

	/**
	 * @param list<Node> $blocks
	 * @param list<Node> $suffix Inline nodes
	 *
	 * @return list<Node>
	 */
	public static function append(array $blocks, array $suffix): array {
		$index = count($blocks) - 1;
		$last = $blocks[$index] ?? null;
		$joined = match (true) {
			$last instanceof Paragraph => new Paragraph(...self::joinTexts($last->children, $suffix)),
			$last instanceof Preformatted => new Preformatted(...self::joinTexts($last->children, $suffix)),
			$last instanceof Heading => new Paragraph(self::headingLine($last), ...$suffix),
			$last instanceof Keep && count($last->children) > 0 => new Keep(...self::append($last->children, $suffix)),
			default => null,
		};
		if ($joined === null) {
			return [...$blocks, new Paragraph(...$suffix)];
		}
		$blocks[$index] = $joined;
		return $blocks;
	}

	/**
	 * Two runs of inline nodes as one, with the texts where they meet joined
	 *
	 * @param list<Node> $first
	 * @param list<Node> $second
	 *
	 * @return list<Node>
	 */
	private static function joinTexts(array $first, array $second): array {
		$last = $first[count($first) - 1] ?? null;
		if ($last instanceof Text && ($second[0] ?? null) instanceof Text) {
			$first[count($first) - 1] = new Text($last->text . $second[0]->text);
			array_shift($second);
		}
		return [...$first, ...$second];
	}

	/** A heading as the line it is in the game: its text in the heading colour */
	private static function headingLine(Heading $heading): Style {
		return new Style($heading->level === 1 ? StyleName::Header : StyleName::Header2, ...$heading->children);
	}
}
