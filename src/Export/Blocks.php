<?php declare(strict_types=1);

namespace AO\Markup\Export;

use AO\Markup\Node\{BlockNode, Color, Container, Fragment, Icon, Image, Indent, Keep, LineBreak, Node, PageBreak, Paragraph, Preformatted, Repeat, Style, StyleName, Text};
use AO\Markup\Transform\Tree;
use AO\Markup\Widget\WidgetNode;

/** Block layout rules shared by the line based exporters */
final class Blocks {
	/**
	 * $nodes with every run of inline content in italics, also inside blocks (a footer)
	 *
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	public static function italic(array $nodes): array {
		$result = [];
		$run = [];
		foreach ($nodes as $node) {
			if (!$node instanceof BlockNode && !($node instanceof Fragment && self::hasBlock(self::flatten($node->children)))) {
				$run []= $node;
				continue;
			}
			if (count($run) > 0) {
				$result []= new Style(StyleName::Italic, ...$run);
				$run = [];
			}
			$result []= Tree::mapContent($node, static fn (array $children): array => self::italic($children));
		}
		if (count($run) > 0) {
			$result []= new Style(StyleName::Italic, ...$run);
		}
		return $result;
	}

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

	/**
	 * The lines of a paragraph without those that are only images, each with its line break
	 *
	 * For targets that show no images: such a line would only leave an empty line behind.
	 * An image inside a line of text is left to the renderer, the line stays.
	 *
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	public static function withoutImageLines(array $nodes): array {
		$lines = [[]];
		foreach (self::unwrapFragments($nodes) as $node) {
			if ($node instanceof LineBreak) {
				$lines []= [];
			} else {
				$lines[count($lines) - 1] []= $node;
			}
		}
		$kept = array_values(array_filter($lines, static fn (array $line): bool => !self::onlyImages($line)));
		if (count($kept) === count($lines)) {
			return $nodes;
		}
		$result = [];
		foreach ($kept as $i => $line) {
			if ($i > 0) {
				$result []= new LineBreak();
			}
			array_push($result, ...$line);
		}
		return $result;
	}

	/** Is $block separated from the $previous one by an empty line? */
	public static function separated(?Node $previous, Node $block): bool {
		return $previous !== null && !($previous instanceof Paragraph && $block instanceof Indent);
	}

	/**
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	private static function unwrapFragments(array $nodes): array {
		$result = [];
		foreach ($nodes as $node) {
			if ($node instanceof Fragment) {
				array_push($result, ...self::unwrapFragments($node->children));
			} else {
				$result []= $node;
			}
		}
		return $result;
	}

	/**
	 * Is the line images and whitespace only, also inside styles, with at least one image?
	 *
	 * @param list<Node> $line
	 */
	private static function onlyImages(array $line): bool {
		$images = 0;
		$check = static function (array $nodes) use (&$check, &$images): bool {
			foreach ($nodes as $node) {
				if ($node instanceof Image || $node instanceof Icon) {
					$images++;
				} elseif ($node instanceof Style || $node instanceof Color) {
					if (!$check($node->children)) {
						return false;
					}
				} elseif (!$node instanceof Text || trim($node->text) !== '') {
					return false;
				}
			}
			return true;
		};
		return $check($line) && $images > 0;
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
