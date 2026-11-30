<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Node\{BlockNode, Container, Fragment, Indent, Keep, LineBreak, Node, PageBreak, Paragraph, Preformatted, Repeat};
use AO\Markup\Widget\WidgetNode;

/** Block layout rules shared by the line based exporters */
final class Blocks {
	/**
	 * Unwrap fragments and pagination hints, and collect inline runs into paragraphs
	 *
	 * A dropped page break keeps rendering nothing, also layout-wise: the blocks around it
	 * continue where it stood, without a separating empty line. Two paragraphs joined this way
	 * become one paragraph with a line break; if one of them is preformatted, the result is.
	 *
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	public static function flatten(array $nodes): array {
		$blocks = [];
		$inline = [];
		$break = false;
		foreach ($nodes as $node) {
			if ($node instanceof Fragment || $node instanceof Keep || $node instanceof Repeat) {
				$children = self::flatten($node->children);
				if ($node instanceof Fragment && !self::hasBlock($children)) {
					array_push($inline, ...$node->children);
					continue;
				}
				if (count($inline) > 0) {
					$blocks []= new Paragraph(...$inline);
					$inline = [];
				}
				self::pushBlocks($blocks, $children, $break);
				continue;
			}
			if ($node instanceof PageBreak) {
				$break = true;
				continue;
			}
			if ($node instanceof BlockNode || $node instanceof WidgetNode) {
				if (count($inline) > 0) {
					$blocks []= new Paragraph(...$inline);
					$inline = [];
				}
				self::pushBlocks($blocks, [$node], $break);
				continue;
			}
			$inline []= $node;
		}
		if (count($inline) > 0) {
			$previous = $blocks[count($blocks) - 1] ?? null;
			if ($break && $previous !== null && self::isText($previous)) {
				array_pop($blocks);
				$blocks []= self::join($previous, new Paragraph(...$inline));
			} else {
				$blocks []= new Paragraph(...$inline);
			}
		}
		return $blocks;
	}

	/** Is $block separated from the $previous one by an empty line? */
	public static function separated(?Node $previous, Node $block): bool {
		return $previous !== null && !($previous instanceof Paragraph && $block instanceof Indent);
	}

	/**
	 * Append the blocks; after a dropped page break, a leading paragraph continues the last one
	 *
	 * @param list<Node> $blocks
	 * @param list<Node> $children
	 *
	 * @param-out bool   $break
	 */
	private static function pushBlocks(array &$blocks, array $children, bool &$break): void {
		if (count($children) === 0) {
			return;
		}
		$previous = $break ? ($blocks[count($blocks) - 1] ?? null) : null;
		$first = $children[0];
		if ($previous !== null && self::isText($previous) && self::isText($first)) {
			array_pop($blocks);
			$children[0] = self::join($previous, $first);
		}
		$break = false;
		array_push($blocks, ...$children);
	}

	/** Is this a block of lines, which continues across a dropped page break? */
	private static function isText(Node $node): bool {
		return $node instanceof Paragraph || $node instanceof Preformatted;
	}

	/** Two blocks of lines as one, with a line break between them */
	private static function join(Node $first, Node $second): Node {
		$children = [
			...($first instanceof Container ? $first->children : []),
			new LineBreak(),
			...($second instanceof Container ? $second->children : []),
		];
		return $first instanceof Preformatted || $second instanceof Preformatted
			? new Preformatted(...$children)
			: new Paragraph(...$children);
	}

	/** @param list<Node> $nodes */
	private static function hasBlock(array $nodes): bool {
		foreach ($nodes as $node) {
			if ($node instanceof BlockNode) {
				return true;
			}
		}
		return false;
	}
}
