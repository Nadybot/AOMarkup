<?php declare(strict_types=1);

namespace AO\Markup\Builder;

use AO\Markup\Node\{BlockNode, Color, FieldValue, Heading, InlineNode, LineBreak, Node, TableCell, Text};
use AO\Markup\Transform\Tree;
use AO\Markup\Widget\WidgetNode;

/**
 * A default text colour for blocks: every line of text is put into a Color
 *
 * Each line gets its own Color, so the colour survives splitting between lines,
 * and inline content put in front of a line (B::prepend()) stays outside of it.
 * Headings, header cells and field values keep their own colour; explicit colours and styles
 * inside a line win, because they are nested in the Color.
 *
 * @internal
 */
final class Tint {
	/**
	 * @param list<Node> $blocks
	 *
	 * @return list<Node>
	 */
	public static function blocks(string $hex, array $blocks): array {
		return self::children($hex, $blocks);
	}

	/**
	 * The content children of $owner, tinted unless the owner has its own colour
	 *
	 * @param list<Node> $children
	 *
	 * @return list<Node>
	 */
	private static function content(string $hex, array $children, Node $owner): array {
		if ($owner instanceof Heading
			|| ($owner instanceof FieldValue && $owner->emphasised)
			|| ($owner instanceof TableCell && $owner->header)) {
			return $children;
		}
		return self::children($hex, $children);
	}

	/**
	 * @param list<Node> $children
	 *
	 * @return list<Node>
	 */
	private static function children(string $hex, array $children): array {
		$blocky = count(array_filter($children, static fn (Node $n): bool => $n instanceof BlockNode)) > 0;
		$result = [];
		$run = [];
		foreach ($children as $child) {
			if (($child instanceof InlineNode && !$child instanceof LineBreak) || ($child instanceof WidgetNode && !$blocky)) {
				$run []= $child;
				continue;
			}
			array_push($result, ...self::line($hex, $run));
			$run = [];
			$result []= $child instanceof LineBreak ? $child : Tree::mapContent(
				$child,
				static fn (array $nodes, Node $owner): array => self::content($hex, $nodes, $owner)
			);
		}
		array_push($result, ...self::line($hex, $run));
		return $result === $children ? $children : $result;
	}

	/**
	 * A run of inline nodes in the colour, unless it is only whitespace
	 *
	 * @param list<Node> $run
	 *
	 * @return list<Node>
	 */
	private static function line(string $hex, array $run): array {
		foreach ($run as $node) {
			if (!$node instanceof Text || trim($node->text) !== '') {
				return [new Color($hex, ...$run)];
			}
		}
		return $run;
	}
}
