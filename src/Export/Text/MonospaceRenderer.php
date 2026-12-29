<?php declare(strict_types=1);

namespace AO\Markup\Export\Text;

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
	Indent,
	ItemLink,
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
use Closure;

/**
 * Lays out a document as lines of monospace text, for the plain text and ANSI exporters
 *
 * One instance renders one document. Expects placeholders to be resolved and
 * widgets to be expanded. The whole output is rendered in the theme's default
 * text colour, which a colourless styler simply ignores.
 */
final class MonospaceRenderer {
	private const INDENT = '    ';
	private const RULE_LENGTH = 40;

	/** Space between the pairs of a horizontal field list (<dl flow="horizontal">) */
	private const FLOW_GAP = '    ';

	public function __construct(
		private RenderContext $context,
		private TextMetric $metric,
		private TextStyler $styler,
		private string $bullet,
		private WindowLayout $windows=new WindowLayout(),
	) {
	}

	public function render(Document $document): string {
		$single = self::singlePopup($document);
		$inner = null;
		$styled = $this->styler->color(
			$this->context->theme->windowColor(),
			function () use ($single, $document, &$inner): string {
				$inner = $single !== null
					? implode("\n", $this->window($single))
					: implode("\n", $this->documentLines($document));
				return $inner;
			}
		);
		return $inner === '' ? '' : $styled . "\n";
	}

	/** @return list<string> */
	private function documentLines(Document $document): array {
		$lines = $this->blocks($document->body->children);
		$first = true;
		foreach ($document->windows as $window) {
			$windowLines = $this->window($window);
			if (!$first && isset($this->windows->divider)) {
				$lines []= $this->windows->divider;
			} elseif ($first && $this->windows->separator && count($lines) > 0 && count($windowLines) > 0) {
				$lines []= $this->styler->pause();
				$windowLines[0] = $this->styler->resume() . $windowLines[0];
			} elseif (count($lines) > 0) {
				$lines []= '';
			}
			array_push($lines, ...$windowLines);
			$first = false;
		}
		return $lines;
	}

	/** The window to show instead of a message that is only a link to it */
	private static function singlePopup(Document $document): ?Window {
		$blocks = $document->body->children;
		if (count($blocks) !== 1 || !$blocks[0] instanceof Paragraph) {
			return null;
		}
		$links = array_values(array_filter(
			$blocks[0]->children,
			static fn (Node $node): bool => !$node instanceof Text || trim($node->text) !== ''
		));
		if (count($links) !== 1 || !$links[0] instanceof PopupLink) {
			return null;
		}
		return $document->getWindow($links[0]->window);
	}

	/** @return list<string> */
	private function window(Window $window): array {
		$theme = $this->context->theme;
		$lines = $window->literal ? $this->blocks($window->children) : [
			$this->color($theme->colorOf(StyleName::Header), static fn (): string => $window->title),
			'',
			...$this->blocks($window->children),
		];
		$indent = $this->windows->indent;
		return $indent === '' ? $lines : array_map(static fn (string $line): string => $line === '' ? '' : $indent . $line, $lines);
	}

	/**
	 * Render a sequence of blocks; inline nodes in between form paragraphs
	 *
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
			$node instanceof Paragraph, $node instanceof Preformatted => $this->paragraph(Blocks::withoutImageLines($node->children)),
			$node instanceof Section => [
				...$this->title($node->title),
				// indent="false": the content stays at the section's own level
				...(!$node->isIndented() ? $this->blocks($node->children) : self::indent($this->blocks($node->children))),
			],
			$node instanceof Heading => $this->paragraph([
				new Style(StyleName::headerOf($node->level), ...$node->children),
			]),
			$node instanceof Indent => self::indent($this->blocks($node->children)),
			$node instanceof Quote => $this->quote($this->blocks($node->children)),
			$node instanceof Center, $node instanceof Right => $this->blocks($node->children),
			$node instanceof Footer => $this->blocks(Blocks::italic($node->children)),
			$node instanceof HorizontalRule => [str_repeat('─', self::RULE_LENGTH)],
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

	/**
	 * The title of a section: its content in the theme's colour for the title's heading level
	 *
	 * @return list<string>
	 */
	private function title(Heading $title): array {
		$theme = $this->context->theme;
		$color = StyleName::headerOf($title->level)->colorOf($theme);
		$text = $this->color($color, fn (): string => $this->inline($title->children));
		return $text === '' ? [] : explode("\n", $text);
	}

	/** @return list<string> */
	private function unsupported(Node $node): array {
		$this->context->logger->warning('Cannot render {class} as text', ['class' => $node::class]);
		return $node instanceof Container ? $this->blocks($node->children) : [];
	}

	/**
	 * @param list<string> $lines
	 *
	 * @return list<string>
	 */
	private static function indent(array $lines, string $prefix=self::INDENT): array {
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
		$bar = $this->color($this->context->theme->quoteColor(), static fn (): string => '|');
		return array_map(static fn (string $line): string => $line === '' ? $bar : "{$bar} {$line}", $lines);
	}

	/** @return list<string> */
	private function list(ListBlock $list): array {
		$lines = [];
		$number = $list->start;
		$numberWidth = strlen((string)($list->start + count($list->items) - 1));
		foreach ($list->items as $item) {
			$prefix = ($list->ordered ? str_pad(($number++) . '.', $numberWidth + 1, ' ', \STR_PAD_LEFT) : $this->bullet) . ' ';
			$itemLines = $this->blocks($item->children, compact: true);
			if (count($itemLines) === 0) {
				$lines []= rtrim($prefix);
				continue;
			}
			$lines []= $prefix . array_shift($itemLines);
			array_push($lines, ...self::indent($itemLines, str_repeat(' ', $this->width($prefix))));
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
				$valueWidth = max($valueWidth, $this->width(TextContent::of(...$value->children)));
			}
		}
		$labelWidth++;

		$lines = [];
		foreach ($list->fields as $i => $field) {
			if (count($field->values) === 0) {
				$lines []= $labels[$i];
				continue;
			}
			foreach ($field->values as $j => $value) {
				// The strong wrap of a plain value would be dead text here
				$text = $this->inline($value->emphasised ? [new Style(StyleName::Strong, ...$value->children)] : $value->children);
				if ($numeric) {
					$text = $this->pad($text, $valueWidth, Align::Right, false);
				}
				if (isset($value->unit)) {
					$text .= " {$value->unit}";
				}
				$text .= $this->note($value);
				$head = $j === 0 ? $this->pad($labels[$i], $labelWidth, Align::Left, false) : str_repeat(' ', $labelWidth);
				$valueLines = explode("\n", $text);
				$lines []= $head . array_shift($valueLines);
				array_push($lines, ...self::indent($valueLines, str_repeat(' ', $labelWidth)));
			}
		}
		return $lines;
	}

	/**
	 * Values first, right-aligned, units after them, then the terms
	 *
	 * @return list<string>
	 */
	private function ddFirstList(FieldList $list): array {
		$valueWidth = 0;
		$unitWidth = 0;
		foreach ($list->layout()->fields as $field) {
			foreach ($field->values as $value) {
				$valueWidth = max($valueWidth, $this->width(TextContent::of(...$value->children)));
				if (isset($value->unit)) {
					$unitWidth = max($unitWidth, $this->width(" {$value->unit}"));
				}
			}
		}
		$lines = [];
		foreach ($list->fields as $field) {
			$term = $this->inline($field->name);
			if (count($field->values) === 0) {
				$lines []= str_repeat(' ', $valueWidth + $unitWidth + 1) . $term;
				continue;
			}
			foreach ($field->values as $j => $value) {
				// The strong wrap of a plain value would be dead text here
				$text = $this->inline($value->emphasised ? [new Style(StyleName::Strong, ...$value->children)] : $value->children);
				$text = $this->pad($text, $valueWidth, Align::Right, false);
				$unit = isset($value->unit) ? " {$value->unit}" : '';
				$lines []= $j === 0
					? $this->pad($text . $unit, $valueWidth + $unitWidth, Align::Left, false) . ' ' . $term . $this->note($value)
					: $text . $unit . $this->note($value);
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
			$text = $this->inline($value->emphasised ? [new Style(StyleName::Strong, ...$value->children)] : $value->children);
			if (isset($value->unit)) {
				$text .= " {$value->unit}";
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
			$line = $this->inline($value->emphasised ? [new Style(StyleName::Strong, ...$value->children)] : $value->children)
				. (isset($value->unit) ? " {$value->unit}" : '')
				. $this->note($value);
			$lines []= rtrim($j === 0 ? $line . ' ' . $term : $line);
		}
		return count($lines) === 0 ? [$term] : $lines;
	}

	/** The note of a value, after a space, in italics; never emphasised like the value */
	private function note(FieldValue $value): string {
		return $value->note === [] ? '' : ' ' . $this->inline([new Style(StyleName::Italic, ...$value->note)]);
	}

	/** @return list<string> */
	private function table(Table $table): array {
		$separator = $table->border ? ' │ ' : '  ';
		$separatorWidth = $this->width($separator);

		// Render all cells, measure the columns on the whole table
		[$cells] = $this->cells($table);
		[$measured, $widths] = $table->layout() === $table ? [$cells, $this->widths($cells)] : $this->cells($table->layout());

		// Cells spanning several columns widen the last of them if needed
		foreach ($measured as $row) {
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

		$lines = [];
		foreach ($table->rows as $r => $row) {
			$height = max([1, ...array_map(static fn (array $cell): int => count($cell[2]), $cells[$r] ?? [])]);
			for ($l = 0; $l < $height; $l++) {
				$parts = [];
				foreach ($cells[$r] ?? [] as $c => [$column, $span, $cellLines, $align]) {
					$width = $separatorWidth * ($span - 1);
					for ($i = $column; $i < $column + $span; $i++) {
						$width += $widths[$i];
					}
					$last = $c === count($row->cells) - 1;
					$parts []= $this->pad($cellLines[$l] ?? '', $width, $align, $last);
				}
				$lines []= rtrim(implode($separator, $parts), ' ');
			}
			if ($table->border && $row->isHeader() && isset($table->rows[$r + 1]) && !$table->rows[$r + 1]->isHeader()) {
				$lines []= implode('─┼─', array_map(static fn (int $w): string => str_repeat('─', $w), $widths));
			}
		}
		return $lines;
	}

	/**
	 * Render the cells of a table
	 *
	 * @return array{array<int,array<int,array{int,int,list<string>,Align}>>,array<int,int>} Cells by row and
	 *                                                                                       index, and the widths of the columns
	 */
	private function cells(Table $table): array {
		$cells = [];
		foreach ($table->rows as $r => $row) {
			$column = 0;
			foreach ($row->cells as $c => $cell) {
				$span = max(1, $cell->colspan);
				$cells[$r][$c] = [$column, $span, $this->blocks(self::cellContent($cell), compact: true), $table->alignmentOf($r, $c)];
				$column += $span;
			}
		}
		return [$cells, $this->widths($cells)];
	}

	/**
	 * Widths of the columns, from the cells without colspan
	 *
	 * @param array<int,array<int,array{int,int,list<string>,Align}>> $cells
	 *
	 * @return array<int,int>
	 */
	private function widths(array $cells): array {
		$widths = [];
		foreach ($cells as $row) {
			foreach ($row as [$column, $span, $lines]) {
				$widths[$column] ??= 0;
				if ($span === 1) {
					$widths[$column] = max([$widths[$column], ...array_map($this->width(...), $lines)]);
				}
			}
		}
		return $widths;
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

	/** Pad already styled text to $width; the last cell of a line is not padded on the right */
	private function pad(string $text, int $width, Align $align, bool $last): string {
		$gap = max(0, $width - $this->width($text));
		$left = match ($align) {
			Align::Left => 0,
			Align::Right => $gap,
			Align::Center => intdiv($gap, 2),
		};
		return str_repeat(' ', $left) . $text . ($last ? '' : str_repeat(' ', $gap - $left));
	}

	private function width(string $text): int {
		return $this->metric->width($this->styler->visible($text));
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
		$theme = $this->context->theme;
		$link = $theme->linkColor();
		$children = fn (Container $node, string $default=''): Closure => fn (): string => count($node->children) > 0
			? $this->inline($node->children)
			: $default;
		return match (true) {
			$node instanceof Text => $node->text,
			$node instanceof LineBreak => "\n",
			$node instanceof Fragment => $this->inline($node->children),
			$node instanceof Style => $this->style($node),
			$node instanceof Color => $this->styler->color($node->hex, $children($node)),
			$node instanceof ItemLink => $this->styler->link(
				$this->context->links->itemUrl($node->lowId, $node->highId, $node->ql),
				$link,
				$children($node, "QL {$node->ql}")
			),
			$node instanceof NanoLink => $this->styler->link($this->context->links->nanoUrl($node->id), $link, $children($node)),
			$node instanceof SkillLink => $this->styler->link(null, $link, $children($node)),
			$node instanceof CharLink => $this->styler->link(null, $link, $children($node, $node->name)),
			$node instanceof CommandLink && $node->unavailable => $this->style(Unavailable::of($this->commandText($node))),
			$node instanceof CommandLink => $this->styler->link(null, $link, fn (): string => $this->commandText($node)),
			$node instanceof ClientCommandLink => $this->styler->link(null, $link, $children($node, $node->command)),
			$node instanceof WaypointLink => $this->styler->link(null, $link, $children($node, "{$node->x}x{$node->y}")),
			$node instanceof PopupLink => $this->styler->link(null, $link, $children($node)),
			$node instanceof UrlLink => $this->styler->url(
				$node->href,
				$this->styler->link($node->href, $link, $children($node, $node->href)),
				count($node->children) === 0 || TextContent::of(...$node->children) === $node->href
			),
			$node instanceof Placeholder => $this->placeholder($node->name),
			$node instanceof Emoji => $node->emoji,
			$node instanceof Image, $node instanceof Icon => '',
			default => $this->unsupportedInline($node),
		};
	}

	private function style(Style $node): string {
		$theme = $this->context->theme;
		$inner = fn (): string => $this->inline($node->children);
		$color = static fn (): ?string => $node->color ?? $node->style->colorOf($theme);
		return match ($node->style) {
			StyleName::Underline => $this->styler->underline($inner),
			// Black text is invisible; what it occupies stays as spaces
			StyleName::Black => $this->invisible($inner()),
			StyleName::Italic => $this->styler->italic($inner),
			StyleName::Match, StyleName::Selected => $this->color($color(), static fn (): string => '[')
				. $inner()
				. $this->color($color(), static fn (): string => ']'),
			StyleName::Kbd => "'" . $this->color($color(), $inner) . "'",
			StyleName::Syntax => $this->color(
				$color(),
				fn (): string => $this->placeholder(PlaceholderProvider::SYMBOL) . $inner()
			),
			default => $this->color($color(), $inner),
		};
	}

	/** The spaces an invisible (black) content occupies, one line at a time */
	private function invisible(string $text): string {
		return implode("\n", array_map(
			fn (string $line): string => str_repeat(' ', $this->width($line)),
			explode("\n", $text)
		));
	}

	/** @param Closure():string $inner */
	private function color(?string $hex, Closure $inner): string {
		return isset($hex) ? $this->styler->color($hex, $inner) : $inner();
	}

	/** The link text of a command */
	private function commandText(CommandLink $node): string {
		return CommandText::label($node, $this->placeholder(...));
	}

	private function placeholder(string $name): string {
		$value = $this->context->placeholders->get($name);
		if ($value === null) {
			$this->context->logger->warning('No value for the placeholder "{name}"', ['name' => $name]);
		}
		return $value ?? '';
	}

	private function unsupportedInline(Node $node): string {
		$this->context->logger->warning('Cannot render {class} as text', ['class' => $node::class]);
		return $node instanceof Container ? $this->inline($node->children) : '';
	}
}
