<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Node\{BlockNode, Fragment, Indent, Keep, LineBreak, Node, PageBreak, Paragraph, Repeat};
use AO\Markup\Widget\WidgetNode;

/** Block layout rules shared by the line based exporters */
final class Blocks {
	/**
	 * Unwrap fragments and pagination hints, and collect inline runs into paragraphs
	 *
	 * A dropped page break keeps rendering nothing, also layout-wise: the blocks around it
	 * continue where it stood, without a separating empty line. Two paragraphs joined this way
	 * become one paragraph with a line break.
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
			if ($break && count($blocks) > 0 && $blocks[count($blocks) - 1] instanceof Paragraph) {
				$previous = $blocks[count($blocks) - 1];
				array_pop($blocks);
				$broken = [...$previous->children, new LineBreak(), ...$inline];
				$blocks []= new Paragraph(...$broken);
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
		if ($previous instanceof Paragraph && $first instanceof Paragraph) {
			array_pop($blocks);
			$broken = [...$previous->children, new LineBreak(), ...$first->children];
			$children[0] = new Paragraph(...$broken);
		}
		$break = false;
		array_push($blocks, ...$children);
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
