<?php declare(strict_types=1);

namespace AO\Markup\Export\Game;

use function Safe\preg_replace;

use AO\Markup\Context\{PlaceholderProvider, RenderContext};
use AO\Markup\{Document, Window};
use AO\Markup\Export\{Blocks, CommandText, TextContent, Unavailable};
use AO\Markup\Metric\TextMetric;
use AO\Markup\Node\{
	Align,
	Center,
	CharLink,
	ClientCommandLink,
	Color,
	CommandLink,
	Container,
	Emoji,
	Field,
	FieldList,
	FieldValue,
	Footer,
	Fragment,
	Heading,
	HorizontalRule,
	Icon,
	Image,
	ImageSource,
	Indent,
	ItemLink,
	ItemShow,
	LineBreak,
	ListBlock,
	NanoLink,
	Node,
	Paragraph,
	Placeholder,
	PopupLink,
	Preformatted,
	Quote,
	Right,
	Section,
	SkillLink,
	Style,
	StyleName,
	Table,
	TableCell,
	Text,
	UrlLink,
	WaypointLink,
};
use WeakMap;

/**
 * Renders a document for the game client, as AOML or BBML
 *
 * Windows become text:// popups. Alignment uses the pixel widths of the
 * metric: padding is rounded to whole spaces, numbers are padded with black
 * zeros. One instance renders one document; placeholders must be resolved
 * and widgets expanded.
 */
final class GameRenderer {
	/** Image used for <hr/>, AOML has no rule */
	private const RULE = '<img src=tdb://id:GFX_GUI_FRIENDLIST_SPLITTER>';

	/** Space between the pairs of a horizontal field list (<dl flow="horizontal">) */
	private const FLOW_GAP = '    ';

	/** Are we inside a popup? Popups cannot be nested. */
	private bool $inWindow = false;

	/** The document being rendered, for its windows */
	private ?Document $document = null;

	/**
	 * @param WeakMap<Table,array{array<int,int>,array<int,bool>}> $columns Column widths and numeric columns of
	 *                                                                      whole tables, kept by the exporter: the
	 *                                                                      Paginator renders parts of the same table
	 *                                                                      many times
	 */
	public function __construct(
		private RenderContext $context,
		private TextMetric $metric,
		private GameStyler $styler,
		private string $bullet,
		private WeakMap $columns,
	) {
	}

	public function render(Document $document): string {
		$this->document = $document;
		return implode("\n", $this->blocks($document->body->children));
	}

	/** The popup content of a window, ready to be put into href="text://…" */
	private function window(Window $window): string {
		$this->inWindow = true;
		// A literal window was rendered by someone else: its colours and title are in the content
		$content = $window->literal
			? implode("\n", $this->blocks($window->children))
			: '<font color=' . $this->context->theme->windowColor() . '>'
				. $this->styler->style(StyleName::Header, self::escape($window->title))
				. "\n\n"
				. implode("\n", $this->blocks($window->children));
		$this->inWindow = false;
		return str_replace('"', '&quot;', $content);
	}

	/**
	 * @param list<Node> $nodes
	 * @param bool       $compact No empty lines between the blocks
	 *
	 * @return list<string>
	 */
	private function blocks(array $nodes, bool $compact=false): array {
		$lines = [];
		$previous = null;
		foreach (Blocks::flatten($nodes) as $block) {
			$rendered = $this->block($block);
			if (count($rendered) === 0) {
				continue;
			}
			if (!$compact && Blocks::separated($previous, $block)) {
				$lines []= '';
			}
			array_push($lines, ...$rendered);
			$previous = $block;
		}
		return $lines;
	}

	/** @return list<string> */
	private function block(Node $node): array {
		return match (true) {
			$node instanceof Paragraph, $node instanceof Preformatted => $this->paragraph($node->children),
			$node instanceof Section => [
				...$this->paragraph([new Style(StyleName::headerOf($node->title->level), ...$node->title->children)]),
				// indent="false": the content stays at the section's own level
				...(!$node->isIndented() ? $this->blocks($node->children) : $this->indent($this->blocks($node->children))),
			],
			$node instanceof Heading => $this->paragraph([
				new Style(StyleName::headerOf($node->level), ...$node->children),
			]),
			$node instanceof Indent => $this->indent($this->blocks($node->children)),
			$node instanceof Quote => $this->quote($this->blocks($node->children)),
			$node instanceof Center => self::wrap('<center>', $this->blocks($node->children), '</center>'),
			$node instanceof Right => self::wrap('<div align=right>', $this->blocks($node->children), '</div>'),
			$node instanceof Footer => $this->blocks(Blocks::italic($node->children)),
			$node instanceof HorizontalRule => [self::RULE],
			$node instanceof ListBlock => $this->list($node),
			$node instanceof FieldList => $this->fieldList($node),
			$node instanceof Table => $this->table($node),
			default => $this->unsupported($node),
		};
	}

	/**
	 * @param list<Node> $children
	 *
	 * @return list<string>
	 */
	private function paragraph(array $children): array {
		$text = $this->inline($children);
		return $text === '' ? [] : explode("\n", $text);
	}

	/** @return list<string> */
	private function unsupported(Node $node): array {
		$this->context->logger->warning('Cannot render {class} for the game', ['class' => $node::class]);
		return $node instanceof Container ? $this->blocks($node->children) : [];
	}

	/**
	 * @param list<string> $lines
	 *
	 * @return list<string>
	 */
	private function indent(array $lines, ?string $prefix=null): array {
		$prefix ??= $this->styler->indent();
		return array_map(static fn (string $line): string => $line === '' ? '' : $prefix . $line, $lines);
	}

	/**
	 * A bar in front of every line, empty lines included
	 *
	 * @param list<string> $lines
	 *
	 * @return list<string>
	 */
	private function quote(array $lines): array {
		$bar = $this->styler->quoteBar();
		return array_map(static fn (string $line): string => $line === '' ? $bar : "{$bar} {$line}", $lines);
	}

	/**
	 * Put $open before the first and $close after the last line
	 *
	 * @param list<string> $lines
	 *
	 * @return list<string>
	 */
	private static function wrap(string $open, array $lines, string $close): array {
		if (count($lines) === 0) {
			return [];
		}
		$lines[0] = $open . $lines[0];
		$lines[count($lines) - 1] .= $close;
		return $lines;
	}

	/** @return list<string> */
	private function list(ListBlock $list): array {
		$lines = [];
		$number = $list->start;
		foreach ($list->items as $item) {
			$bullet = self::escape($list->ordered ? ($number++) . '.' : $this->bullet);
			if (isset($item->icon)) {
				$bullet = $this->inlineNode($item->icon);
			}
			$itemLines = $this->blocks($item->children, compact: true);
			if (count($itemLines) === 0) {
				$lines []= $bullet;
				continue;
			}
			$prefix = "{$bullet} ";
			$lines []= $prefix . array_shift($itemLines);
			array_push($lines, ...$this->indent($itemLines, $this->spaces(0, $this->width($prefix))));
		}
		return $lines;
	}

	/** @return list<string> */
	private function fieldList(FieldList $list): array {
		if ($list->isHorizontal()) {
			return $this->flowingList($list);
		}
		if ($list->isDdFirst()) {
			return $this->ddFirstList($list);
		}
		$labels = [];
		$labelWidth = 0;
		$numeric = true;
		$valueWidth = 0;
		foreach ($list->fields as $i => $field) {
			$labels[$i] = $this->inline($field->name) . ':';
		}
		foreach ($list->layout()->fields as $field) {
			$labelWidth = max($labelWidth, $this->width($this->inline($field->name) . ':'));
			foreach ($field->values as $value) {
				$numeric = $numeric && TextContent::isNumeric(...$value->children);
				$valueWidth = max($valueWidth, $this->metric->width(TextContent::of(...$value->children)));
			}
		}
		$labelWidth += $this->metric->spaceWidth();

		$lines = [];
		foreach ($list->fields as $i => $field) {
			if (count($field->values) === 0) {
				$lines []= $labels[$i];
				continue;
			}
			foreach ($field->values as $j => $value) {
				$text = $this->value($value);
				$from = $j === 0 ? $this->width($labels[$i]) : 0;
				$to = $labelWidth;
				if ($numeric) {
					[$zeros, $rest] = $this->zeros($valueWidth - $this->width($text));
					$text = $zeros . $text;
					$to += $rest;
				}
				if (isset($value->unit)) {
					$text .= ' ' . self::escape($value->unit);
				}
				$text .= $this->note($value);
				$head = ($j === 0 ? $labels[$i] : '') . $this->spaces($from, $to, $j === 0 ? 1 : 0);
				$valueLines = explode("\n", $text);
				$lines []= $head . array_shift($valueLines);
				array_push($lines, ...$this->indent($valueLines, $this->spaces(0, $labelWidth)));
			}
		}
		return $lines;
	}

	/**
	 * A field value, emphasised unless one colour already spans all of it
	 *
	 * The inner colour would win anyway; the highlight around it is dead markup. A value
	 * that is not emphasised (`<dd emphasised="false">`) is shown like the term before it:
	 * only its children's own styles show.
	 */
	private function value(FieldValue $value): string {
		$content = array_values(array_filter(
			$value->children,
			static fn (Node $node): bool => !$node instanceof Text || trim($node->text) !== ''
		));
		if (!$value->emphasised) {
			return $this->inline($value->children);
		}
		$only = count($content) === 1 ? $content[0] : null;
		$coloured = $only instanceof Color
			|| ($only instanceof Style && $only->style !== StyleName::Match
				&& (isset($only->color) || $this->context->theme->colorOf($only->style) !== null));
		return $this->inline($coloured ? $value->children : [new Style(StyleName::Strong, ...$value->children)]);
	}

	/**
	 * Values first, right-aligned (numbers with black zeros), units after them, then the terms
	 *
	 * @return list<string>
	 */
	private function ddFirstList(FieldList $list): array {
		$numeric = true;
		$valueWidth = 0;
		$unitWidth = 0;
		foreach ($list->layout()->fields as $field) {
			foreach ($field->values as $value) {
				$numeric = $numeric && TextContent::isNumeric(...$value->children);
				$valueWidth = max($valueWidth, $this->metric->width(TextContent::of(...$value->children)));
				if (isset($value->unit)) {
					$unitWidth = max($unitWidth, $this->width(' ' . self::escape($value->unit)));
				}
			}
		}
		$termAt = $valueWidth + $unitWidth + $this->metric->spaceWidth();

		$lines = [];
		foreach ($list->fields as $field) {
			$term = $this->inline($field->name);
			if (count($field->values) === 0) {
				$lines []= $this->spaces(0, $termAt) . $term;
				continue;
			}
			foreach ($field->values as $j => $value) {
				$text = $this->value($value);
				$gap = $valueWidth - $this->width($text);
				if ($numeric) {
					[$zeros, $rest] = $this->zeros($gap);
					$line = $zeros . $text;
					$x = $valueWidth - $rest;
				} else {
					$line = $this->spaces(0, $gap) . $text;
					$x = $this->width($line);
				}
				if (isset($value->unit)) {
					$unit = ' ' . self::escape($value->unit);
					$line .= $unit;
					$x += $this->width($unit);
				}
				$lines []= $j === 0 ? $line . $this->spaces($x, $termAt, 1) . $term . $this->note($value) : rtrim($line) . $this->note($value);
			}
		}
		return $lines;
	}

	/**
	 * The pairs of a horizontal list, next to each other, four spaces apart
	 *
	 * One pair per unit: key, colon, value, unit, note, without any padding. Further values of
	 * a key are stacked on their own lines, and the line ends there; the next pair starts on a
	 * new line. Nothing wraps: a too-wide flow runs over, like any too-long line.
	 *
	 * @return list<string>
	 */
	private function flowingList(FieldList $list): array {
		$lines = [];
		$flow = '';
		foreach ($list->fields as $field) {
			$pairLines = $list->isDdFirst() ? $this->flowingDdFirst($field) : $this->flowingPairs($field);
			$flow = ($flow === '' ? $flow : $flow . self::FLOW_GAP) . $pairLines[0];
			if (count($pairLines) > 1) {
				$lines []= rtrim($flow);
				array_push($lines, ...array_slice($pairLines, 1));
				$flow = '';
			}
		}
		return $flow === '' ? $lines : [...$lines, rtrim($flow)];
	}

	/** The pairs "key: value" of one field, the first value next to the key, others on their own lines
	 *
	 * @return list<string>
	 */
	private function flowingPairs(Field $field): array {
		$name = $this->inline($field->name);
		$lines = [];
		foreach ($field->values as $j => $value) {
			$text = $this->value($value);
			if (isset($value->unit)) {
				$text .= ' ' . self::escape($value->unit);
			}
			$text .= $this->note($value);
			foreach (explode("\n", $text) as $k => $fragment) {
				$lines []= $j === 0 && $k === 0 ? $name . ': ' . $fragment : $fragment;
			}
		}
		return count($lines) === 0 ? [$name . ':'] : $lines;
	}

	/** The pairs "value key" of one dd-first field, the key after the first value
	 *
	 * @return list<string>
	 */
	private function flowingDdFirst(Field $field): array {
		$term = $this->inline($field->name);
		$lines = [];
		foreach ($field->values as $j => $value) {
			$line = rtrim($this->value($value) . (isset($value->unit) ? ' ' . self::escape($value->unit) : '') . $this->note($value));
			$lines []= $j === 0 ? $line . ' ' . $term : $line;
		}
		return count($lines) === 0 ? [$term] : $lines;
	}

	/** The note of a value, after a space, in italics; never emphasised like the value */
	private function note(FieldValue $value): string {
		return $value->note === [] ? '' : ' ' . $this->inline([new Style(StyleName::Italic, ...$value->note)]);
	}

	/** @return list<string> */
	private function table(Table $table): array {
		$separator = $table->border ? ' | ' : '  ';
		$separatorWidth = $this->metric->width($separator);

		// Render all cells; measure the columns and find the numeric ones on the whole table
		[$cells, $widths, $numeric] = $this->cells($table);
		if ($table->layout() === $table) {
			[$widths, $numeric] = $this->columns($cells, $widths, $numeric, $separatorWidth);
		} else {
			$whole = $table->layout();
			$this->columns[$whole] ??= $this->columns(...[...$this->cells($whole), $separatorWidth]);
			[$widths, $numeric] = $this->columns[$whole];
		}

		// Where each column starts, in pixels
		$starts = [];
		$x = 0;
		foreach ($widths as $column => $width) {
			$starts[$column] = $x;
			$x += $width + $separatorWidth;
		}

		$lines = [];
		foreach ($table->rows as $r => $row) {
			$height = max([1, ...array_map(static fn (array $cell): int => count($cell[2]), $cells[$r] ?? [])]);
			for ($l = 0; $l < $height; $l++) {
				$line = '';
				$x = 0;
				foreach ($cells[$r] ?? [] as $c => [$column, $span, $cellLines, $align]) {
					$start = $starts[$column];
					$end = $start + $separatorWidth * ($span - 1);
					for ($i = $column; $i < $column + $span; $i++) {
						$end += $widths[$i];
					}
					$text = $cellLines[$l] ?? '';
					$zeros = '';
					$width = $this->width($text);
					if ($span === 1 && $text !== '' && !$row->cells[$c]->header && ($numeric[$column] ?? false)) {
						[$zeros] = $this->zeros($end - $start - $width);
						$width += $this->width($zeros);
					}
					$target = match ($align) {
						Align::Left => $start,
						Align::Right => $end - $width,
						Align::Center => $start + intdiv($end - $start - $width, 2),
					};
					$line .= $this->advance($x, $target);
					$line .= $align === Align::Left ? $text . $zeros : $zeros . $text;
					$x += $width;
					if ($c < count($row->cells) - 1) {
						$line .= $this->advance($x, $end) . $separator;
						$x += $separatorWidth;
					}
				}
				$line = rtrim($line, ' ');
				$lines []= $table->border && $row->isHeader() ? "<u>{$line}</u>" : $line;
			}
		}
		return $lines;
	}

	/**
	 * The final widths of the columns, widened for cells spanning several columns
	 *
	 * @param array<int,array<int,array{int,int,list<string>,Align}>> $cells
	 * @param array<int,int>                                          $widths
	 * @param array<int,bool>                                         $numeric
	 *
	 * @return array{array<int,int>,array<int,bool>}
	 */
	private function columns(array $cells, array $widths, array $numeric, int $separatorWidth): array {
		foreach ($cells as $row) {
			foreach ($row as [$column, $span, $lines]) {
				if ($span === 1) {
					continue;
				}
				$available = $separatorWidth * ($span - 1);
				for ($i = $column; $i < $column + $span; $i++) {
					$available += $widths[$i] ??= 0;
				}
				$needed = max([0, ...array_map($this->width(...), $lines)]);
				if ($needed > $available) {
					$widths[$column + $span - 1] += $needed - $available;
				}
			}
		}
		ksort($widths);
		return [$widths, $numeric];
	}

	/**
	 * Render the cells of a table, measure its columns and find the numeric ones
	 *
	 * @return array{array<int,array<int,array{int,int,list<string>,Align}>>,array<int,int>,array<int,bool>}
	 */
	private function cells(Table $table): array {
		$cells = [];
		$widths = [];
		$numeric = [];
		foreach ($table->rows as $r => $row) {
			$column = 0;
			foreach ($row->cells as $c => $cell) {
				$lines = $this->blocks(self::cellContent($cell), compact: true);
				$span = max(1, $cell->colspan);
				$cells[$r][$c] = [$column, $span, $lines, $table->alignmentOf($r, $c)];
				$widths[$column] ??= 0;
				if ($span === 1) {
					$widths[$column] = max([$widths[$column], ...array_map($this->width(...), $lines)]);
					if (!$cell->header) {
						$numeric[$column] = ($numeric[$column] ?? true) && TextContent::isNumeric(...$cell->children);
					}
				}
				$column += $span;
			}
		}
		return [$cells, $widths, $numeric];
	}

	/**
	 * The blocks of a cell; header cells are emphasised
	 *
	 * @return list<Node>
	 */
	private static function cellContent(TableCell $cell): array {
		if (!$cell->header) {
			return $cell->children;
		}
		return array_map(
			static fn (Node $node): Node => $node instanceof Paragraph
				? new Paragraph(new Style(StyleName::Strong, ...$node->children))
				: $node,
			Blocks::flatten($cell->children)
		);
	}

	/**
	 * Black zeros that fill most of $gap pixels, and the pixels they leave
	 *
	 * @return array{string,int}
	 */
	private function zeros(int $gap): array {
		$digit = $this->metric->width('0');
		$count = $digit > 0 ? intdiv(max(0, $gap), $digit) : 0;
		$zeros = $count > 0 ? $this->styler->style(StyleName::Black, str_repeat('0', $count)) : '';
		return [$zeros, max(0, $gap) - $count * $digit];
	}

	/** Spaces from pixel $x to $to, rounded; moves $x to where they end */
	private function advance(int &$x, int $to): string {
		$count = $this->metric->spacesBetween($x, $to);
		$x += $count * $this->metric->spaceWidth();
		return str_repeat(' ', $count);
	}

	/** Spaces that get from pixel $from to $to, rounded, at least $min */
	private function spaces(int $from, int $to, int $min=0): string {
		return str_repeat(' ', max($min, $this->metric->spacesBetween($from, $to)));
	}

	/**
	 * Width of rendered markup in pixels
	 *
	 * An rdb image is as wide as an item icon: icons are what rdb images are used for, and
	 * an <icon> is rendered exactly like an <img src="rdb:…">.
	 */
	private function width(string $markup): int {
		$images = \Safe\preg_match_all('/<img src=rdb:\/\/\d+>/', $markup);
		$text = preg_replace(['/<tab>/', '/<[^>]*>/'], ['    ', ''], $markup);
		return $this->metric->width(html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')) + $images * Icon::SIZE;
	}

	/** @param list<Node> $nodes */
	private function inline(array $nodes): string {
		$result = '';
		foreach ($nodes as $node) {
			$result .= $this->inlineNode($node);
		}
		return $result;
	}

	private function inlineNode(Node $node): string {
		$children = fn (Container $node, string $default=''): string => count($node->children) > 0
			? $this->inline($node->children)
			: self::escape($default);
		return match (true) {
			$node instanceof Text => self::escape($node->text),
			$node instanceof LineBreak => "\n",
			$node instanceof Fragment => $this->inline($node->children),
			$node instanceof Style => $this->style($node),
			$node instanceof Color => "<font color={$node->hex}>" . $this->inline($node->children) . '</font>',
			$node instanceof ItemLink => self::link(
				"itemref://{$node->lowId}/{$node->highId}/{$node->ql}",
				self::itemContent($node, $children($node, "QL {$node->ql}"))
			),
			$node instanceof NanoLink => self::link("itemid://53019/{$node->id}", $children($node)),
			$node instanceof SkillLink => self::link("skillid://{$node->id}", $children($node)),
			$node instanceof CharLink => self::link("user://{$node->name}", $children($node, $node->name)),
			$node instanceof CommandLink && $node->unavailable => $this->style(Unavailable::of($this->commandLabel($node))),
			$node instanceof CommandLink => self::link('chatcmd://' . $this->chatCommand($node), self::escape($this->commandLabel($node))),
			$node instanceof ClientCommandLink => self::link("chatcmd://{$node->command}", $children($node, $node->command)),
			$node instanceof WaypointLink => self::link(
				"chatcmd:///waypoint {$node->x} {$node->y} {$node->playfield}",
				$children($node, "{$node->x}x{$node->y}")
			),
			$node instanceof UrlLink => self::link("chatcmd:///start {$node->href}", $children($node, $node->href)),
			$node instanceof PopupLink => $this->popup($node),
			$node instanceof Icon => "<img src=rdb://{$node->id}>",
			$node instanceof Image => $node->source === ImageSource::Rdb
				? "<img src=rdb://{$node->id}>"
				: "<img src=tdb://id:{$node->id}>",
			$node instanceof Placeholder => self::escape($this->placeholder($node->name)),
			// The exporters resolve emojis first (EmojiResolver), this is for direct use
			$node instanceof Emoji => self::escape($node->alt),
			default => $this->unsupportedInline($node),
		};
	}

	private function popup(PopupLink $node): string {
		$label = $this->inline($node->children);
		$window = $this->document?->getWindow($node->window);
		if ($this->inWindow || $window === null) {
			return $label;
		}
		return '<a href="text://' . $this->window($window) . "\">{$label}</a>";
	}

	private function style(Style $node): string {
		$inner = $this->inline($node->children);
		$color = $node->color;
		return match ($node->style) {
			StyleName::Underline => "<u>{$inner}</u>",
			StyleName::Italic => "<i>{$inner}</i>",
			StyleName::Match, StyleName::Selected => $this->styler->style($node->style, '[', $color)
				. $inner
				. $this->styler->style($node->style, ']', $color),
			StyleName::Kbd => "'" . $this->styler->style($node->style, $inner, $color) . "'",
			StyleName::Error, StyleName::Success => $inner,
			StyleName::Syntax => $this->styler->style(
				$node->style,
				self::escape($this->placeholder(PlaceholderProvider::SYMBOL)) . $inner,
				$color
			),
			default => $this->styler->style($node->style, $inner, $color),
		};
	}

	/**
	 * The chat command that sends $node to the bot, as it goes into the link
	 *
	 * A chatcmd link sends its href exactly as written, so the text of the command is escaped
	 * (& < > " \') like the client escapes typed text: the bot gets the same command whether it
	 * was typed or clicked. An item is dragged into the chat, never typed, so it stays an item
	 * link, without quotes so that it fits into href=\'…\'.
	 */
	private function chatCommand(CommandLink $node): string {
		$command = self::typed($this->placeholder(PlaceholderProvider::SYMBOL));
		foreach ($node->command as $part) {
			$command .= $part instanceof ItemLink
				? "<a href=itemref://{$part->lowId}/{$part->highId}/{$part->ql}>" . self::typed(CommandLink::itemName($part)) . '</a>'
				: self::typed($part->text);
		}
		return CommandText::channel($node->via, $command, $this->placeholder(...));
	}

	/** Text as the client sends it when it is typed */
	private static function typed(string $text): string {
		return strtr($text, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;']);
	}

	/** The link text of a command, not escaped */
	private function commandLabel(CommandLink $node): string {
		return CommandText::label($node, $this->placeholder(...));
	}

	/** The content of an item link: its name, its icon, or the icon and the name */
	private static function itemContent(ItemLink $node, string $name): string {
		return match (true) {
			$node->icon === null || $node->show === ItemShow::Text => $name,
			$node->show === ItemShow::Icon => "<img src=rdb://{$node->icon}>",
			default => "<img src=rdb://{$node->icon}> {$name}",
		};
	}

	private static function link(string $href, string $text): string {
		$href = str_replace("'", '&#39;', $href);
		return "<a href='{$href}'>{$text}</a>";
	}

	private static function escape(string $text): string {
		return htmlspecialchars($text, \ENT_NOQUOTES | \ENT_HTML5, 'UTF-8');
	}

	private function placeholder(string $name): string {
		$value = $this->context->placeholders->get($name);
		if ($value === null) {
			$this->context->logger->warning('No value for the placeholder "{name}"', ['name' => $name]);
		}
		return $value ?? '';
	}

	private function unsupportedInline(Node $node): string {
		$this->context->logger->warning('Cannot render {class} for the game', ['class' => $node::class]);
		return $node instanceof Container ? $this->inline($node->children) : '';
	}
}
