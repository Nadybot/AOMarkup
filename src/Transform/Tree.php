<?php declare(strict_types=1);

namespace AO\Markup\Transform;

use AO\Markup\{Document, Window};
use AO\Markup\Node\{
	Center,
	CharLink,
	ClientCommandLink,
	Color,
	Container,
	Field,
	FieldList,
	FieldValue,
	Footer,
	Fragment,
	Heading,
	Indent,
	ItemLink,
	Keep,
	ListBlock,
	ListItem,
	NanoLink,
	Node,
	Paragraph,
	PopupLink,
	Preformatted,
	Quote,
	Repeat,
	Right,
	Section,
	SkillLink,
	Style,
	Table,
	TableCell,
	TableRow,
	UrlLink,
	WaypointLink,
};
use AO\Markup\Widget\WidgetNode;
use Closure;

/** Rebuilds immutable trees */
final class Tree {
	/**
	 * Apply $map to the body and every window of a document
	 *
	 * @param Closure(Node):Node $map
	 */
	public static function mapDocument(Document $document, Closure $map): Document {
		$changed = false;
		$windows = [];
		foreach ($document->windows as $id => $window) {
			$children = self::map($map, $window->children);
			$windows[$id] = $children === $window->children ? $window : new Window($window->id, $window->title, $window->literal, ...$children);
			$changed = $changed || $windows[$id] !== $window;
		}
		$children = self::map($map, $document->body->children);
		if (!$changed && $children === $document->body->children) {
			return $document;
		}
		$body = $children === $document->body->children ? $document->body : new Fragment(...$children);
		return new Document($body, $windows);
	}

	/**
	 * A copy of $document whose nodes are replaced by $map($node, $ancestors)
	 *
	 * Like mapDocument(), but $map also gets the chain of nodes from the body
	 * (or window) down to $node's parent. $map sees a node before its children,
	 * and the children of $map's return value are mapped with that node as their
	 * ancestor, so a mapping that replaces a node is what the descendants see.
	 * $map must not change the kind of a node; if nothing changes anywhere, the
	 * document itself is returned.
	 *
	 * @param Closure(Node, list<Node>):Node $map
	 */
	public static function walkDocument(Document $document, Closure $map): Document {
		$stack = [];
		$visit = static fn (Node $node): Node => self::walk($map, $node, $stack);
		$changed = false;
		$windows = [];
		foreach ($document->windows as $id => $window) {
			$children = self::map($visit, $window->children);
			$windows[$id] = $children === $window->children ? $window : new Window($window->id, $window->title, $window->literal, ...$children);
			$changed = $changed || $windows[$id] !== $window;
		}
		$children = self::map($visit, $document->body->children);
		if (!$changed && $children === $document->body->children) {
			return $document;
		}
		$body = $children === $document->body->children ? $document->body : new Fragment(...$children);
		return new Document($body, $windows);
	}

	/**
	 * A copy of $node whose content children are replaced by $map($child)
	 *
	 * Structural nodes (fields, field values, table rows and cells, list items)
	 * are not passed to $map, but descended into, so $map sees all content.
	 * If nothing changes, $node itself is returned, so unchanged subtrees keep
	 * their identity (renderers cache measurements of whole tables).
	 *
	 * @param Closure(Node):Node $map
	 */
	public static function mapChildren(Node $node, Closure $map): Node {
		return self::children($node, static fn (array $nodes): array => self::map($map, $nodes));
	}

	/**
	 * Like mapChildren(), but $map replaces a child by any number of nodes
	 *
	 * The caller is responsible for the result fitting the parent: blocks in block
	 * containers, inline nodes in inline ones.
	 *
	 * @param Closure(Node):list<Node> $map
	 */
	public static function flatMapChildren(Node $node, Closure $map): Node {
		return self::children($node, static fn (array $nodes): array => self::map($map, $nodes));
	}

	/**
	 * Like mapChildren(), but $map gets each list of content children as a whole, with its owner
	 *
	 * The owner is the container, or the structural node (table cell, list item, field for
	 * its name and the notes of its values, field value) the list belongs to. $map returns the list unchanged (===) to
	 * keep the node.
	 *
	 * @param Closure(list<Node>,Node):list<Node> $map
	 */
	public static function mapContent(Node $node, Closure $map): Node {
		return self::children($node, $map);
	}

	/** @param list<Node> $stack */
	private static function walk(Closure $map, Node $node, array $stack): Node {
		$result = $map($node, $stack);
		return self::mapChildren($result, static fn (Node $child): Node => self::walk($map, $child, [...$stack, $result]));
	}

	/** @param Closure(list<Node>,Node):list<Node> $lists */
	private static function children(Node $node, Closure $lists): Node {
		return match (true) {
			$node instanceof FieldList => self::fieldList($node, $lists),
			$node instanceof Field => self::field($node, $lists),
			$node instanceof ListBlock => self::list($node, $lists),
			$node instanceof Table => self::table($node, $lists),
			$node instanceof TableRow => self::row($node, $lists),
			$node instanceof Section => self::section($node, $lists),
			$node instanceof FieldValue => self::value($node, $lists, $node),
			$node instanceof Container => self::container($node, $lists),
			default => $node,
		};
	}

	/** @param Closure(list<Node>,Node):list<Node> $lists */
	private static function container(Container $node, Closure $lists): Node {
		$c = $lists($node->children, $node);
		if ($c === $node->children) {
			return $node;
		}
		return match (true) {
			$node instanceof Fragment => new Fragment(...$c),
			$node instanceof Paragraph => new Paragraph(...$c),
			$node instanceof Center => new Center(...$c),
			$node instanceof Right => new Right(...$c),
			$node instanceof Preformatted => new Preformatted(...$c),
			$node instanceof Footer => new Footer(...$c),
			$node instanceof Indent => new Indent(...$c),
			$node instanceof Quote => new Quote(...$c),
			$node instanceof Keep => new Keep(...$c),
			$node instanceof Repeat => new Repeat(...$c),
			$node instanceof Heading => new Heading($node->level, ...$c),
			$node instanceof Window => new Window($node->id, $node->title, $node->literal, ...$c),
			$node instanceof Style => new Style($node->style, $node->color, ...$c),
			$node instanceof Color => new Color($node->hex, ...$c),
			$node instanceof CharLink => new CharLink($node->name, ...$c),
			$node instanceof ClientCommandLink => new ClientCommandLink($node->command, ...$c),
			$node instanceof ItemLink => new ItemLink($node->lowId, $node->highId, $node->ql, $node->icon, $node->show, ...$c),
			$node instanceof NanoLink => new NanoLink($node->id, ...$c),
			$node instanceof SkillLink => new SkillLink($node->id, ...$c),
			$node instanceof PopupLink => new PopupLink($node->window, ...$c),
			$node instanceof UrlLink => new UrlLink($node->href, ...$c),
			$node instanceof WaypointLink => new WaypointLink($node->x, $node->y, $node->playfield, ...$c),
			$node instanceof WidgetNode => new WidgetNode($node->widget, ...$c),
			$node instanceof ListItem => new ListItem($node->icon, ...$c),
			$node instanceof TableCell => new TableCell($node->header, $node->align, $node->colspan, ...$c),
			default => $node,
		};
	}

	/**
	 * @param Closure(Node):(Node|list<Node>) $map
	 * @param list<Node>                      $nodes
	 *
	 * @return list<Node>
	 */
	private static function map(Closure $map, array $nodes): array {
		$mapped = [];
		$changed = false;
		foreach ($nodes as $node) {
			$result = $map($node);
			if ($result === $node || $result === [$node]) {
				$mapped []= $node;
				continue;
			}
			$changed = true;
			if ($result instanceof Node) {
				$mapped []= $result;
			} else {
				array_push($mapped, ...$result);
			}
		}
		return $changed ? $mapped : $nodes;
	}

	/**
	 * Map the elements of a typed list of structural nodes
	 *
	 * @template E of Node
	 *
	 * @param list<E>      $nodes
	 * @param Closure(E):E $map
	 *
	 * @return ?list<E> The new list, or null if nothing changed
	 */
	private static function changed(array $nodes, Closure $map): ?array {
		$mapped = array_map($map, $nodes);
		return $mapped === $nodes ? null : $mapped;
	}

	/** @param Closure(list<Node>,Node):list<Node> $lists */
	private static function list(ListBlock $list, Closure $lists): ListBlock {
		$items = self::changed($list->items, static fn (ListItem $i): ListItem => self::item($i, $lists));
		return $items === null ? $list : new ListBlock($list->ordered, $list->start, ...$items);
	}

	/** @param Closure(list<Node>,Node):list<Node> $lists */
	private static function item(ListItem $item, Closure $lists): ListItem {
		$c = $lists($item->children, $item);
		return $c === $item->children ? $item : new ListItem($item->icon, ...$c);
	}

	/**
	 * Parts of a table keep being parts of the (mapped) whole table
	 *
	 * @param Closure(list<Node>,Node):list<Node> $lists
	 */
	private static function table(Table $table, Closure $lists): Table {
		$rows = self::changed($table->rows, static fn (TableRow $r): TableRow => self::row($r, $lists));
		$whole = $table->layout();
		if ($whole === $table) {
			return $rows === null ? $table : new Table($table->border, ...$rows);
		}
		$mappedWhole = self::table($whole, $lists);
		if ($rows === null && $mappedWhole === $whole) {
			return $table;
		}
		return $mappedWhole->part(...$rows ?? $table->rows);
	}

	/** @param Closure(list<Node>,Node):list<Node> $lists */
	private static function fieldList(FieldList $list, Closure $lists): FieldList {
		$fields = self::changed($list->fields, static fn (Field $f): Field => self::field($f, $lists));
		$whole = $list->layout();
		if ($whole === $list) {
			return $fields === null ? $list : $list->withFields(...$fields);
		}
		$mappedWhole = self::fieldList($whole, $lists);
		if ($fields === null && $mappedWhole === $whole) {
			return $list;
		}
		return $mappedWhole->part(...$fields ?? $list->fields);
	}

	/** @param Closure(list<Node>,Node):list<Node> $lists */
	private static function field(Field $field, Closure $lists): Field {
		$name = $lists($field->name, $field);
		$values = self::changed($field->values, static fn (FieldValue $v): FieldValue => self::value($v, $lists, $field));
		if ($name === $field->name && $values === null) {
			return $field;
		}
		return new Field($name, ...$values ?? $field->values);
	}

	/** The title content is mapped like a field's name: it is content, not structure. Its owner is the heading, so tint keeps it in the colour of its level like every heading's line */
	private static function section(Section $section, Closure $lists): Section {
		$title = $lists($section->title->children, $section->title);
		$content = $lists($section->children, $section);
		if ($title === $section->title->children && $content === $section->children) {
			return $section;
		}
		$heading = $title === $section->title->children ? $section->title : new Heading($section->title->level, ...$title);
		return (new Section($heading, ...$content))->withIndent($section->isIndented());
	}

	/**
	 * The note is content of the field's line, not of the emphasised value: its owner is the field
	 * (like the name), so tint colours it
	 *
	 * @param Closure(list<Node>,Node):list<Node> $lists
	 */
	private static function value(FieldValue $value, Closure $lists, Node $noteOwner): FieldValue {
		$c = $lists($value->children, $value);
		$note = $value->note === [] ? [] : $lists($value->note, $noteOwner);
		return $c === $value->children && $note === $value->note
			? $value
			: new FieldValue($value->unit, $note, $value->emphasised, ...$c);
	}

	/** @param Closure(list<Node>,Node):list<Node> $lists */
	private static function row(TableRow $row, Closure $lists): TableRow {
		$cells = self::changed($row->cells, static fn (TableCell $c): TableCell => self::cell($c, $lists));
		return $cells === null ? $row : new TableRow(...$cells);
	}

	/** @param Closure(list<Node>,Node):list<Node> $lists */
	private static function cell(TableCell $cell, Closure $lists): TableCell {
		$c = $lists($cell->children, $cell);
		return $c === $cell->children ? $cell : new TableCell($cell->header, $cell->align, $cell->colspan, ...$c);
	}
}
