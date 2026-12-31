<?php declare(strict_types=1);

namespace AO\Markup\Parser;

use function Safe\{preg_match, preg_split};

use AO\Markup\{Document, Window};
use AO\Markup\Import\Importer;
use AO\Markup\Node\{
	Align,
	Center,
	CharLink,
	ClientCommandLink,
	Color,
	CommandChannel,
	CommandDisplay,
	CommandLink,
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
	ItemShow,
	Keep,
	LineBreak,
	ListBlock,
	ListItem,
	NanoLink,
	Node,
	PageBreak,
	Paragraph,
	Placeholder,
	PopupLink,
	Preformatted,
	Quote,
	Repeat,
	Right,
	Section,
	SkillLink,
	Style,
	StyleName,
	Table,
	TableCell,
	TableRow,
	Text,
	UrlLink,
	WaypointLink,
};
use AO\Markup\Widget\{WidgetNode, WidgetRegistry};
use Psr\Log\{LoggerInterface, NullLogger};

/**
 * Parser for AoXML, see docs/AoXML.md
 *
 * Never throws on bad input: it recovers and reports problems as warnings.
 * <window>s end up in Document::$windows, <popup>s link to them.
 *
 * Every block container (the body, windows, sections, list items, table cells, …)
 * contains block nodes only; inline content in it is wrapped in Paragraphs.
 */
final class AoXmlParser implements Importer {
	/** Elements that never have content; they may be written without the slash */
	private const VOID = ['br', 'hr', 'pagebreak', 'myname', 'myguild', 'symbol', 'var', 'img', 'icon'];

	/** Elements that start on their own line */
	private const BLOCK = [
		'section', 'dl', 'dt', 'dd', 'table', 'tr', 'th', 'td', 'ul', 'ol', 'li', 'indent', 'quote',
		'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'center', 'right', 'pre', 'hr', 'pagebreak', 'keep',
		'repeat', 'footer', 'window',
	];

	/** Elements that flow within a line, apart from the named styles */
	private const INLINE = [
		'color', 'item', 'nano', 'skill', 'char', 'waypoint', 'cmd', 'client', 'url', 'img', 'br',
		'myname', 'myguild', 'symbol', 'var', 'popup', 'emoji', 'note', 'icon',
	];

	/** Hints for elements people bring along from BBML or HTML */
	private const HINTS = [
		'a' => 'AoXML has no <a>, use <popup>, <cmd>, <client>, <url>, <item>, … instead',
		'highlight' => 'use <strong>',
		'end' => 'close the element instead, e.g. </strong>',
		'tab' => 'use <indent>, <section>, <dl> or <table>',
		'font' => 'use <color value="#RRGGBB">',
		'b' => 'use <strong>',
	];

	/** @var array<string,Window> Windows by id, in document order */
	private array $windows = [];

	/** @var array<string,int> Referenced window ids and the line of the first reference */
	private array $refs = [];

	/** Currently parsing the content of a window */
	private bool $inWindow = false;

	/** The number of `<section>`s the content being parsed is nested in */
	private int $sectionDepth = 0;

	/** @var list<Node> Content of the <footer>s of the window being parsed */
	private array $footer = [];

	public function __construct(
		private WidgetRegistry $widgets=new WidgetRegistry(),
		private LoggerInterface $logger=new NullLogger(),
	) {
	}

	public function parse(string $input): Document {
		$this->windows = [];
		$this->refs = [];
		$this->inWindow = false;

		$root = $this->buildTree((new Tokenizer($this->logger))->tokenize($input));
		$body = $this->blocks($root->children, true);

		$this->reportMissingWindows();
		return new Document(new Fragment(...$body), $this->windows);
	}

	public function import(string $input): Document {
		return $this->parse($input);
	}

	private function reportMissingWindows(): void {
		foreach ($this->refs as $ref => $line) {
			if (!isset($this->windows[$ref])) {
				$this->warn($line, "<popup window=\"{$ref}\"> refers to a window that does not exist");
			}
		}
	}

	// ------------------------------------------------------------------
	// Raw tree
	// ------------------------------------------------------------------

	/** @param list<Token> $tokens */
	private function buildTree(array $tokens): RawElement {
		$root = new RawElement('#root', [], 1);

		/** @var list<RawElement> */
		$stack = [$root];
		foreach ($tokens as $token) {
			$parent = $stack[count($stack)-1];
			if ($token->type === TokenType::Text) {
				$parent->children []= $token->text;
				continue;
			}
			if (!$this->isKnown($token->name)) {
				$hint = isset(self::HINTS[$token->name]) ? '; ' . self::HINTS[$token->name] : '';
				$this->warn($token->line, "Unknown element <{$token->name}> taken as text{$hint}");
				$parent->children []= $token->text;
				continue;
			}
			if ($token->type === TokenType::Open) {
				$element = new RawElement($token->name, $token->attributes, $token->line);
				$parent->children []= $element;
				if (!$token->selfClosing && !$this->isVoid($token->name)) {
					$stack []= $element;
				}
				continue;
			}

			// Closing tag
			if ($this->isVoid($token->name)) {
				$this->warn($token->line, "</{$token->name}> ignored, <{$token->name}> has no content");
				continue;
			}
			$depth = null;
			for ($i = count($stack) - 1; $i > 0; $i--) {
				if ($stack[$i]->name === $token->name) {
					$depth = $i;
					break;
				}
			}
			if ($depth === null) {
				$this->warn($token->line, "</{$token->name}> ignored, there is no open <{$token->name}>");
				continue;
			}
			for ($i = count($stack) - 1; $i > $depth; $i--) {
				$this->warn($stack[$i]->line, "<{$stack[$i]->name}> is not closed, closing it at </{$token->name}> on line {$token->line}");
			}
			$stack = array_slice($stack, 0, $depth);
		}
		for ($i = count($stack) - 1; $i > 0; $i--) {
			$this->warn($stack[$i]->line, "<{$stack[$i]->name}> is not closed");
		}
		return $root;
	}

	private function isKnown(string $name): bool {
		return in_array($name, self::BLOCK, true)
			|| in_array($name, self::INLINE, true)
			|| StyleName::tryFrom($name) !== null
			|| $this->widgets->has($name);
	}

	private function isVoid(string $name): bool {
		return in_array($name, self::VOID, true) || ($this->widgets->definition($name)->void ?? false);
	}

	private function isBlock(string $name): bool {
		return in_array($name, self::BLOCK, true) || ($this->widgets->definition($name)->block ?? false);
	}

	// ------------------------------------------------------------------
	// Block content
	// ------------------------------------------------------------------

	/**
	 * Convert the content of a block container
	 *
	 * @param list<RawElement|string> $items
	 * @param bool                    $root  True for the top level of the message
	 *
	 * @return list<Node>
	 */
	private function blocks(array $items, bool $root=false): array {
		$result = [];
		$run = [];
		foreach ($items as $item) {
			if ($item instanceof RawElement && $this->isBlock($item->name)) {
				array_push($result, ...$this->paragraphs($run));
				$run = [];
				array_push($result, ...$this->block($item, $root));
				continue;
			}
			$run []= $item;
		}
		array_push($result, ...$this->paragraphs($run));
		return $result;
	}

	/**
	 * Turn one run of inline content into paragraphs, split at empty lines
	 *
	 * @param list<RawElement|string> $run
	 *
	 * @return list<Paragraph>
	 */
	private function paragraphs(array $run): array {
		if (count($run) === 0) {
			return [];
		}
		$paragraphs = [];
		$current = [];
		foreach ($this->flow($run, new FlowState(), true) as $node) {
			if ($node instanceof ParagraphBreak) {
				if (count($current) > 0) {
					$paragraphs []= new Paragraph(...$current);
				}
				$current = [];
				continue;
			}
			$current []= $node;
		}
		if (count($current) > 0) {
			$paragraphs []= new Paragraph(...$current);
		}
		return $paragraphs;
	}

	/** @return list<Node> */
	private function block(RawElement $element, bool $root=false): array {
		$nodes = match ($element->name) {
			'section' => $this->sectionElement($element),
			'dl' => [$this->fieldList($element)],
			'h1' => [new Heading(1, ...$this->inline($element->children))],
			'h2' => [new Heading(2, ...$this->inline($element->children))],
			'h3' => [new Heading(3, ...$this->inline($element->children))],
			'h4', 'h5', 'h6' => $this->deepHeading($element),
			'table' => [$this->table($element)],
			'ul', 'ol' => [$this->list($element)],
			'indent' => [new Indent(...$this->blocks($element->children))],
			'quote' => [new Quote(...$this->blocks($element->children))],
			'center' => [new Center(...$this->blocks($element->children))],
			'right' => [new Right(...$this->blocks($element->children))],
			'pre' => $this->preformatted($element),
			'keep' => [new Keep(...$this->blocks($element->children))],
			'repeat' => [new Repeat(...$this->blocks($element->children))],
			'hr' => [new HorizontalRule()],
			'pagebreak' => [new PageBreak()],
			'window' => $this->window($element, $root),
			'footer' => $this->footer($element),
			'tr', 'th', 'td', 'li', 'dt', 'dd' => $this->misplaced($element),
			default => $this->widget($element, true),
		};
		$this->checkAttributes($element);
		return $nodes;
	}

	/**
	 * A section: its title is its first child if that is a heading of its own level, or the
	 * `title` attribute
	 *
	 * The attribute form is the short form of a text-only title: at the top level,
	 * `<section title="T">` is the same as `<section><h2>T</h2>`; in a section in a section,
	 * `title="T"` is the same as `<section><h3>T</h3>` (§2 of docs/AoXML.md: the title of a
	 * section is a heading of its nesting level, one above that of the section around it).
	 * Both together are a semantic error (they cannot both be the title): the attribute is
	 * used, the heading is a normal heading inside.
	 *
	 * @return list<Node>
	 */
	private function sectionElement(RawElement $element): array {
		// indent="false" opts the section out of its own indent level; an absent indent is true
		$indent = $this->bool($element, 'indent', default: true);
		$level = 2 + $this->sectionDepth;
		if ($level > Heading::MAX_LEVEL) {
			$this->warn($element->line, '<section>s nest at most 2 levels deep, this title shown as <h3>');
			$level = Heading::MAX_LEVEL;
		}
		$title = null;
		if ($element->has('title')) {
			$title = new Heading($level, new Text($this->optionalString($element, 'title') ?? ''));
		}
		[$this->sectionDepth, $outer] = [$this->sectionDepth + 1, $this->sectionDepth];
		$children = $this->blocks($element->children);
		$this->sectionDepth = $outer;
		$leading = $children[0] ?? null;
		if ($leading instanceof Heading && $leading->level === $level) {
			if ($title === null) {
				$title = $leading;
				array_shift($children);
			} else {
				$this->warn($element->line, "A <section> cannot have a title attribute and an <h{$level}> as title; using the title attribute");
			}
		}
		if ($title === null) {
			$this->warn($element->line, "<section> needs a title: the attribute \"title\" or an <h{$level}> as its first child");
			$title = new Heading($level);
		}
		return [new Section($title, $indent, ...$children)];
	}

	/**
	 * An `<h4>`, `<h5>` or `<h6>`: `<section>`s nest at most 2 levels deep, so `<h3>` is the
	 * deepest heading; anything below is shown as one
	 *
	 * @return list<Node>
	 */
	private function deepHeading(RawElement $element): array {
		$this->warn($element->line, "A heading must not be deeper than <h3>, <{$element->name}> shown as <h3>");
		return [new Heading(3, ...$this->inline($element->children))];
	}

	/** @return list<Node> */
	private function misplaced(RawElement $element): array {
		$parent = match ($element->name) {
			'th', 'td', 'tr' => 'table',
			'dt', 'dd' => 'dl',
			default => 'ul> or <ol',
		};
		$this->warn($element->line, "<{$element->name}> outside of <{$parent}>, using its content only");
		foreach (array_keys($element->attributes) as $attribute) {
			$element->get($attribute);
		}
		return $this->blocks($element->children);
	}

	/** @return list<Node> Always empty: the window goes into Document::$windows */
	private function window(RawElement $element, bool $root): array {
		if (!$root) {
			$this->warn($element->line, '<window> is only allowed at the top level, not inside another element');
		}
		$id = $this->optionalString($element, 'id');
		$literal = $this->bool($element, 'literal');
		$title = $literal ? ($this->optionalString($element, 'title') ?? '') : $this->string($element, 'title', '');
		if ($literal && $title !== '') {
			$this->warn($element->line, 'A literal <window> has no title, ignoring it');
			$title = '';
		}
		if ($id === null) {
			$this->warn($element->line, '<window> without id cannot be opened, ignoring it');
			return [];
		}
		if (isset($this->windows[$id])) {
			$this->warn($element->line, "Duplicate window id \"{$id}\", ignoring this window");
			return [];
		}
		[$inWindow, $footer, $sectionDepth] = [$this->inWindow, $this->footer, $this->sectionDepth];
		// A window is top-level content: its sections are not nested in any around it
		[$this->inWindow, $this->footer, $this->sectionDepth] = [true, [], 0];
		$children = $this->blocks($element->children);
		array_push($children, ...$this->collectedFooter());
		[$this->inWindow, $this->footer, $this->sectionDepth] = [$inWindow, $footer, $sectionDepth];
		$this->windows[$id] = new Window($id, $title, $literal, ...$children);
		return [];
	}

	/**
	 * <pre>: whitespace is kept; a line break right after <pre> and the last line break
	 * before </pre> (with the indentation after it) are not part of the content
	 *
	 * @return list<Node>
	 */
	private function preformatted(RawElement $element): array {
		$children = $element->children;
		$first = 0;
		$last = count($children) - 1;
		if (isset($children[$first]) && is_string($children[$first])) {
			$children[$first] = \Safe\preg_replace('/\A\n/', '', $children[$first]);
		}
		if ($last >= 0 && is_string($children[$last])) {
			$children[$last] = \Safe\preg_replace('/\n[ \t]*\z/', '', $children[$last]);
		}
		$state = new FlowState();
		$state->preserve = true;
		$nodes = [];
		foreach ($this->flow($children, $state, false) as $node) {
			$nodes []= $node instanceof ParagraphBreak ? new LineBreak() : $node;
		}
		return count($nodes) === 0 ? [] : [new Preformatted(...$nodes)];
	}

	/** @return list<Footer> The footer collected for the current window, if any */
	private function collectedFooter(): array {
		return count($this->footer) > 0 ? [new Footer(...$this->footer)] : [];
	}

	/**
	 * Collect a <footer>; the window adds it at its end
	 *
	 * @return list<Node> Empty in a window, a paragraph outside of one
	 */
	private function footer(RawElement $element): array {
		$content = $this->inline($element->children);
		if (!$this->inWindow) {
			$this->warn($element->line, '<footer> is only allowed inside a <window>, showing it as a paragraph');
			return count($content) > 0 ? [new Paragraph(...$content)] : [];
		}
		if (count($this->footer) > 0 && count($content) > 0) {
			$this->footer []= new LineBreak();
		}
		array_push($this->footer, ...$content);
		return [];
	}

	/** A <dl>: every <dt> starts a field, the following <dd>s are its values */
	private function fieldList(RawElement $element): FieldList {
		$ddFirst = $this->bool($element, 'dd-first');
		$horizontal = $this->dlFlow($element);
		$colon = $this->bool($element, 'colon', true);

		/** @var list<list<Node>> */
		$names = [];

		/** @var list<list<FieldValue>> */
		$values = [];

		/** @var list<int> */
		$lines = [];
		foreach ($this->elementOnly($element) as $child) {
			if ($child instanceof RawElement && $child->name === 'dt') {
				$names []= $this->inline($child->children);
				$values []= [];
				$lines []= $child->line;
				$this->checkAttributes($child);
				continue;
			}
			if (count($names) === 0) {
				$this->warn($element->line, '<dl> must start with a <dt>, using a field without name');
				$names []= [];
				$values []= [];
				$lines []= $element->line;
			}
			$last = count($values) - 1;
			if ($child instanceof RawElement && $child->name === 'dd') {
				$values[$last] []= $this->fieldValue($child);
				$this->checkAttributes($child);
				continue;
			}
			$this->warn($element->line, 'Content of <dl> outside of <dt> or <dd>, using it as a value');
			$values[$last] []= new FieldValue(null, [], true, ...$this->inline([$child]));
		}
		$fields = [];
		foreach ($names as $i => $name) {
			if (count($values[$i]) === 0) {
				$this->warn($lines[$i], '<dt> without <dd>');
			}
			$fields []= new Field($name, ...$values[$i]);
		}
		return new FieldList($ddFirst, $horizontal, $colon, ...$fields);
	}

	/**
	 * A <dd>: its value, and the note from the `note` attribute or a <note> at its end
	 *
	 * The attribute is the short form of a text-only note. Both together are a semantic
	 * error: the attribute is used. A <note> anywhere else in the value is still the note.
	 */
	private function fieldValue(RawElement $element): FieldValue {
		$unit = $this->optionalString($element, 'unit');
		$attribute = $this->optionalString($element, 'note');
		$emphasised = $this->bool($element, 'emphasised', default: true);
		$value = [];
		$notes = [];
		$late = false;
		foreach ($element->children as $item) {
			if ($item instanceof RawElement && $item->name === 'note') {
				$notes []= $item;
				continue;
			}
			$late = $late || (count($notes) > 0 && !(is_string($item) && trim($item) === ''));
			$value []= $item;
		}
		if ($late) {
			$this->warn($element->line, '<note> belongs at the end of <dd>, showing it after the value');
		}
		if (count($notes) > 1) {
			$this->warn($element->line, '<dd> with more than one <note>, joining them');
		}
		$note = [];
		foreach ($notes as $i => $item) {
			$this->checkAttributes($item);
			if ($i > 0) {
				$note []= new Text(' ');
			}
			array_push($note, ...$this->inline($item->children));
		}
		if ($attribute !== null && count($notes) > 0) {
			$this->warn($element->line, 'A <dd> cannot have a note attribute and a <note>; using the note attribute');
		}
		if ($attribute !== null) {
			$note = $attribute === '' ? [] : [new Text($attribute)];
		}
		if (count(array_filter($note, static fn (Node $n): bool => !$n instanceof Text || trim($n->text) !== '')) === 0) {
			$note = [];
		}
		return new FieldValue($unit, $note, $emphasised, ...$this->inline($value));
	}

	private function table(RawElement $element): Table {
		$border = $this->bool($element, 'border');
		$spacing = $this->tableSpacing($element);
		$rows = [];
		$stray = [];
		foreach ($this->elementOnly($element) as $child) {
			if ($child instanceof RawElement && $child->name === 'tr') {
				if (count($stray) > 0) {
					$rows []= $this->row($stray, $element->line);
					$stray = [];
				}
				$rows []= $this->row($child->children, $child->line);
				$this->checkAttributes($child);
				continue;
			}
			$stray []= $child;
		}
		if (count($stray) > 0) {
			$this->warn($element->line, 'Content of <table> outside of <tr>, wrapping it in a row');
			$rows []= $this->row($stray, $element->line);
		}
		return new Table($border, $spacing, ...$rows);
	}

	/** @param list<RawElement|string> $items */
	private function row(array $items, int $line): TableRow {
		$cells = [];
		$stray = [];
		foreach ($items as $item) {
			if (is_string($item) && trim($item) === '') {
				continue;
			}
			if ($item instanceof RawElement && ($item->name === 'td' || $item->name === 'th')) {
				array_push($cells, ...$this->strayCell($stray, $line));
				$stray = [];
				$cells []= $this->cell($item);
				continue;
			}
			$stray []= $item;
		}
		array_push($cells, ...$this->strayCell($stray, $line));
		return new TableRow(...$cells);
	}

	/**
	 * Wrap content of a row that is not in a cell into a cell
	 *
	 * @param list<RawElement|string> $stray
	 *
	 * @return list<TableCell>
	 */
	private function strayCell(array $stray, int $line): array {
		if (count($stray) === 0) {
			return [];
		}
		$this->warn($line, 'Content of <tr> outside of <td> or <th>, wrapping it in a cell');
		return [new TableCell(false, null, 1, ...$this->blocks($stray))];
	}

	private function cell(RawElement $element): TableCell {
		$align = null;
		$value = $this->optionalString($element, 'align');
		if ($value !== null) {
			$align = Align::tryFrom($value);
			if ($align === null) {
				$this->warn($element->line, "Invalid align=\"{$value}\" on <{$element->name}>, use left, right or center");
			}
		}
		$colspan = $this->int($element, 'colspan') ?? 1;
		if ($colspan < 1) {
			$this->warn($element->line, "Invalid colspan=\"{$colspan}\" on <{$element->name}>");
			$colspan = 1;
		}
		$cell = new TableCell($element->name === 'th', $align, $colspan, ...$this->blocks($element->children));
		$this->checkAttributes($element);
		return $cell;
	}

	private function list(RawElement $element): ListBlock {
		$ordered = $element->name === 'ol';
		$start = $ordered ? ($this->int($element, 'start') ?? 1) : 1;
		$items = [];
		$stray = [];
		foreach ($this->elementOnly($element) as $child) {
			if ($child instanceof RawElement && $child->name === 'li') {
				if (count($stray) > 0) {
					$items []= new ListItem(null, ...$this->blocks($stray));
					$stray = [];
				}
				$icon = null;
				$src = $this->optionalString($child, 'icon');
				if ($src !== null) {
					$icon = $this->image($src, $child->line, false);
				}
				$items []= new ListItem($icon, ...$this->blocks($child->children));
				$this->checkAttributes($child);
				continue;
			}
			$this->warn($element->line, "Content of <{$element->name}> outside of <li>, wrapping it in a list item");
			$stray []= $child;
		}
		if (count($stray) > 0) {
			$items []= new ListItem(null, ...$this->blocks($stray));
		}
		return new ListBlock($ordered, $start, ...$items);
	}

	/**
	 * Children of an element-only container, without the whitespace between them
	 *
	 * @return list<RawElement|string>
	 */
	private function elementOnly(RawElement $element): array {
		return array_values(array_filter(
			$element->children,
			static fn (RawElement|string $child): bool => !is_string($child) || trim($child) !== ''
		));
	}

	// ------------------------------------------------------------------
	// Inline content
	// ------------------------------------------------------------------

	/**
	 * Convert content that is inline only, like the value of a field
	 *
	 * @param list<RawElement|string> $items
	 *
	 * @return list<Node>
	 */
	private function inline(array $items): array {
		$nodes = [];
		foreach ($this->flow($items, new FlowState(), false) as $node) {
			$nodes []= $node instanceof ParagraphBreak ? new LineBreak() : $node;
		}
		return $nodes;
	}

	/**
	 * Apply the whitespace rules to inline content and convert its elements
	 *
	 * @param list<RawElement|string> $items
	 * @param bool                    $top   True at the top of a run, where an empty line is a paragraph break
	 *
	 * @return list<Node|ParagraphBreak>
	 */
	private function flow(array $items, FlowState $state, bool $top): array {
		$out = [];
		$buffer = '';
		foreach ($items as $item) {
			if (is_string($item) && $state->preserve) {
				foreach (preg_split('/(\n)/', $item, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY) as $piece) {
					if ($piece === "\n") {
						if ($buffer !== '') {
							$out []= new Text($buffer);
							$buffer = '';
						}
						$out []= new LineBreak();
					} else {
						$buffer .= $piece;
					}
				}
				continue;
			}
			if (is_string($item)) {
				$pieces = preg_split('/(\n|[ \t]+)/', $item, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY);
				foreach ($pieces as $piece) {
					if ($piece === "\n") {
						$state->newlines++;
						$state->space = false;
						$state->lineStart = true;
					} elseif (trim($piece, " \t") === '') {
						if (!$state->lineStart) {
							$state->space = true;
						}
					} else {
						$this->emitPending($state, $top, $out, $buffer);
						$buffer .= $piece;
						$state->lineStart = false;
						$state->hasContent = true;
					}
				}
				continue;
			}
			$saved = [$state->newlines, $state->space, $buffer, count($out)];
			$this->emitPending($state, $top, $out, $buffer);
			if ($buffer !== '') {
				$out []= new Text($buffer);
				$buffer = '';
			}
			$nodes = $this->inlineElement($item, $state);
			$this->checkAttributes($item);
			if (count($nodes) === 0) {
				// The element shows nothing: the whitespace before it is still pending
				[$state->newlines, $state->space, $buffer] = $saved;
				array_splice($out, $saved[3]);
				continue;
			}
			array_push($out, ...$nodes);
			$state->lineStart = false;
			$state->hasContent = true;
		}
		if ($buffer !== '') {
			$out []= new Text($buffer);
		}
		return self::mergeTexts($out);
	}

	/**
	 * Merge adjacent Text nodes, e.g. after an invalid element was replaced by its content
	 *
	 * @param list<Node|ParagraphBreak> $nodes
	 *
	 * @return list<Node|ParagraphBreak>
	 */
	private static function mergeTexts(array $nodes): array {
		$result = [];
		$last = null;
		foreach ($nodes as $node) {
			if ($node instanceof Text && $last instanceof Text) {
				$node = new Text($last->text . $node->text);
				array_pop($result);
			}
			$result []= $node;
			$last = $node;
		}
		return $result;
	}

	/**
	 * Emit the whitespace that is due before the next content
	 *
	 * @param list<Node|ParagraphBreak> $out
	 */
	private function emitPending(FlowState $state, bool $top, array &$out, string &$buffer): void {
		if ($state->hasContent) {
			if ($state->newlines > 0) {
				if ($buffer !== '') {
					$out []= new Text($buffer);
					$buffer = '';
				}
				if ($state->newlines === 1) {
					$out []= new LineBreak();
				} elseif ($top) {
					$out []= new ParagraphBreak();
				} else {
					$out []= new LineBreak();
					$out []= new LineBreak();
				}
			} elseif ($state->space) {
				$buffer .= ' ';
			}
		}
		$state->newlines = 0;
		$state->space = false;
	}

	/** @return list<Node> */
	private function inlineElement(RawElement $element, FlowState $state): array {
		$style = StyleName::tryFrom($element->name);
		if ($style !== null) {
			return [new Style($style, ...$this->content($element, $state))];
		}
		if ($element->name === 'window') {
			return $this->window($element, false);
		}
		if ($this->isBlock($element->name) && $this->widgets->has($element->name)) {
			$this->warn($element->line, "Block widget <{$element->name}> inside a line, using its content only");
			foreach (array_keys($element->attributes) as $attribute) {
				$element->get($attribute);
			}
			$definition = $this->widgets->definition($element->name);
			return $definition !== null && $definition->only !== null
				? $this->onlyChildren($element, $definition->only)
				: $this->content($element, $state);
		}
		if ($this->isBlock($element->name) && !$this->widgets->has($element->name)) {
			$this->warn($element->line, "Block element <{$element->name}> inside a line, using its content only");
			foreach (array_keys($element->attributes) as $attribute) {
				$element->get($attribute);
			}
			return $this->content($element, $state);
		}
		return match ($element->name) {
			'br' => [new LineBreak()],
			'myname', 'myguild', 'symbol' => [new Placeholder($element->name)],
			'var' => $this->variable($element),
			'color' => $this->color($element, $state),
			'item' => $this->item($element, $state),
			'nano', 'skill' => $this->idLink($element, $state),
			'char' => $this->char($element, $state),
			'waypoint' => $this->waypoint($element, $state),
			'cmd' => $this->command($element, $state),
			'client' => $this->client($element, $state),
			'url' => $this->url($element, $state),
			'img' => $this->img($element),
			'icon' => $this->icon($element),
			'popup' => $this->popup($element, $state),
			'emoji' => $this->emoji($element),
			'note' => $this->strayNote($element, $state),
			default => $this->widget($element, false, $state),
		};
	}

	/**
	 * Content of an inline element, continuing the flow of its parent
	 *
	 * @return list<Node>
	 */
	private function content(RawElement $element, FlowState $state): array {
		$nodes = [];
		foreach ($this->flow($element->children, $state, false) as $node) {
			$nodes []= $node instanceof ParagraphBreak ? new LineBreak() : $node;
		}
		return $nodes;
	}

	/**
	 * A <note> outside of <dd>: its content in italics, as a note looks
	 *
	 * @return list<Node>
	 */
	private function strayNote(RawElement $element, FlowState $state): array {
		$this->warn($element->line, '<note> only belongs in <dd>, showing its content in italics');
		return [new Style(StyleName::Italic, ...$this->content($element, $state))];
	}

	/** @return list<Node> */
	private function emoji(RawElement $element): array {
		$alt = $this->optionalString($element, 'alt');
		if ($element->hasElementChildren()) {
			$this->warn($element->line, '<emoji> contains only the emoji, elements in it are ignored');
		}
		// Whitespace at the edges belongs to the emoji: shown with it, dropped with it where alt is shown
		$emoji = \Safe\preg_replace('/\s+/', ' ', $element->textContent());
		if (trim($emoji) === '') {
			$emoji = '';
		}
		if ($alt === null) {
			$this->warn($element->line, '<emoji> without alt, using the emoji where it cannot be shown');
			$alt = $emoji;
		}
		if ($emoji === '') {
			$this->warn($element->line, '<emoji> without an emoji, using its alt text');
			return $alt === '' ? [] : [new Text($alt)];
		}
		return [new Emoji($emoji, $alt)];
	}

	/** @return list<Node> */
	private function variable(RawElement $element): array {
		$name = $this->string($element, 'name', '');
		return $name === '' ? [] : [new Placeholder($name)];
	}

	/** @return list<Node> */
	private function color(RawElement $element, FlowState $state): array {
		$value = $this->string($element, 'value', '');
		$children = $this->content($element, $state);
		$m = self::match('/^#?([0-9A-Fa-f]{6})$/', $value);
		if ($m === null) {
			$this->warn($element->line, "Invalid colour \"{$value}\" on <color>, use #RRGGBB");
			return $children;
		}
		return [new Color('#' . strtoupper($m[1]), ...$children)];
	}

	/** @return list<Node> */
	private function item(RawElement $element, FlowState $state): array {
		$id = $this->string($element, 'id', '');
		$children = $this->content($element, $state);
		$m = self::match('/^(\d+)(?:\/(\d+))?$/', $id);
		if ($m === null) {
			$this->warn($element->line, "Invalid id=\"{$id}\" on <item>, use id=\"lowid/highid\" or id=\"id\"");
			return $children;
		}
		$ql = $this->int($element, 'ql');
		if ($ql === null) {
			$this->warn($element->line, '<item> without ql, using QL 1');
			$ql = 1;
		}
		$low = (int)$m[1];
		$high = isset($m[2]) ? (int)$m[2] : $low;
		$icon = $this->iconId($element, 'icon');
		$show = $this->optionalString($element, 'show');
		$shown = $show === null ? ItemShow::Both : ItemShow::tryFrom($show);
		if ($shown === null) {
			$this->warn($element->line, "Invalid show=\"{$show}\" on <item>, use both, icon or text");
			$shown = ItemShow::Both;
		}
		if ($show !== null && $icon === null) {
			$this->warn($element->line, '<item> with show but without icon, show is ignored');
			$shown = ItemShow::Both;
		}
		return [new ItemLink($low, $high, $ql, $icon, $shown, ...$children)];
	}

	/**
	 * An item icon: the rdb id, a positive integer
	 *
	 * @return list<Node>
	 */
	private function icon(RawElement $element): array {
		if (!$element->has('id')) {
			$this->warn($element->line, '<icon> without id, ignored');
			return [];
		}
		$id = $this->iconId($element, 'id');
		return $id === null ? [] : [new Icon($id)];
	}

	private function iconId(RawElement $element, string $attribute): ?int {
		$value = $this->optionalString($element, $attribute);
		if ($value === null) {
			return null;
		}
		if (preg_match('/^[1-9]\d*$/', $value) !== 1) {
			$this->warn($element->line, "Attribute \"{$attribute}\" of <{$element->name}> must be the positive number of an rdb icon, not \"{$value}\"; ignored");
			return null;
		}
		return (int)$value;
	}

	/** @return list<Node> */
	private function idLink(RawElement $element, FlowState $state): array {
		$id = $this->int($element, 'id');
		$children = $this->content($element, $state);
		if ($id === null) {
			$this->warn($element->line, "<{$element->name}> needs a numeric id");
			return $children;
		}
		return [$element->name === 'nano' ? new NanoLink($id, ...$children) : new SkillLink($id, ...$children)];
	}

	/** @return list<Node> */
	private function char(RawElement $element, FlowState $state): array {
		$name = $this->optionalString($element, 'name');
		if ($name !== null) {
			return [new CharLink($name, ...$this->content($element, $state))];
		}
		$name = $this->plainText($element);
		if ($name === '') {
			$this->warn($element->line, '<char> without name');
			return [];
		}
		return [new CharLink($name)];
	}

	/** @return list<Node> */
	private function command(RawElement $element, FlowState $state): array {
		$show = CommandDisplay::Command;
		$value = $this->optionalString($element, 'show');
		if ($value !== null) {
			$show = CommandDisplay::tryFrom($value) ?? CommandDisplay::Command;
			if (CommandDisplay::tryFrom($value) === null) {
				$this->warn($element->line, "Invalid show=\"{$value}\" on <cmd>, use command or tell");
			}
		}
		$via = CommandChannel::Tell;
		$value = $this->optionalString($element, 'via');
		if ($value !== null) {
			$via = CommandChannel::tryFrom($value) ?? CommandChannel::Tell;
			if (CommandChannel::tryFrom($value) === null) {
				$this->warn($element->line, "Invalid via=\"{$value}\" on <cmd>, use tell, priv or org");
			}
		}
		$unavailable = $this->bool($element, 'unavailable');
		$label = $this->optionalString($element, 'label');
		if ($label !== null && $element->has('show')) {
			$this->warn($element->line, '<cmd> with label and show, show is ignored');
		}
		$legacy = $this->optionalString($element, 'command');
		if ($legacy !== null) {
			// The old form: the attribute is the command, the content is the label
			$this->warn($element->line, '<cmd command> is the old form, write <cmd label="…">command</cmd>');
			$text = trim(\Safe\preg_replace('/\s+/', ' ', $element->textContent()));
			$command = $legacy === '' ? [] : [new Text($legacy)];
			$label ??= $text === '' ? null : $text;
		} else {
			$command = $this->commandContent($element, $state);
		}
		if (count($command) === 0 && !$unavailable) {
			$this->warn($element->line, '<cmd> without command');
			return [];
		}
		if (count($command) === 0 && $label === null) {
			$this->warn($element->line, '<cmd unavailable> without command or label');
			return [];
		}
		return [new CommandLink($command, $label ?? $show, $via, $unavailable)];
	}

	/**
	 * The command in <cmd>: text and items, with whitespace collapsed
	 *
	 * @return list<Text|ItemLink>
	 */
	private function commandContent(RawElement $element, FlowState $state): array {
		$content = $this->content($element, $state);
		foreach ($content as $node) {
			if (!$node instanceof Text && !$node instanceof ItemLink && !$node instanceof LineBreak) {
				$this->warn($element->line, '<cmd> may only contain text and <item>, keeping only the text of the rest');
				break;
			}
		}
		$command = [];
		foreach (CommandLink::commandOf(...$content) as $part) {
			if ($part instanceof Text) {
				$text = \Safe\preg_replace('/\s+/', ' ', $part->text);
				$part = $text === '' ? null : new Text($text);
			}
			if ($part !== null) {
				$command []= $part;
			}
		}
		$last = count($command) - 1;
		if ($last >= 0 && $command[0] instanceof Text) {
			$command[0] = new Text(ltrim($command[0]->text));
		}
		if ($last >= 0 && $command[$last] instanceof Text) {
			$command[$last] = new Text(rtrim($command[$last]->text));
		}
		return array_values(array_filter($command, static fn (Text|ItemLink $part): bool => !$part instanceof Text || $part->text !== ''));
	}

	/** @return list<Node> */
	private function client(RawElement $element, FlowState $state): array {
		$command = $this->optionalString($element, 'command');
		if ($command !== null) {
			return [new ClientCommandLink($command, ...$this->content($element, $state))];
		}
		$command = $this->plainText($element);
		if ($command === '') {
			$this->warn($element->line, '<client> without command');
			return [];
		}
		return [new ClientCommandLink($command)];
	}

	/** @return list<Node> */
	private function waypoint(RawElement $element, FlowState $state): array {
		$x = $this->int($element, 'x');
		$y = $this->int($element, 'y');
		$playfield = $this->int($element, 'pf');
		$children = $this->content($element, $state);
		if ($x === null || $y === null || $playfield === null) {
			$this->warn($element->line, '<waypoint> needs numeric x, y and pf');
			return $children;
		}
		return [new WaypointLink($x, $y, $playfield, ...$children)];
	}

	/** @return list<Node> */
	private function url(RawElement $element, FlowState $state): array {
		$href = $this->string($element, 'href', '');
		$children = $this->content($element, $state);
		if ($href === '') {
			$this->warn($element->line, '<url> without href');
			return $children;
		}
		return [new UrlLink($href, ...$children)];
	}

	/** @return list<Node> */
	private function img(RawElement $element): array {
		$image = $this->image($this->string($element, 'src', ''), $element->line, $this->optionalString($element, 'alt'));
		return $image === null ? [] : [$image];
	}

	/** An image by its reference; a web image only if $alt is not false (not for <li icon>) */
	private function image(string $src, int $line, null|false|string $alt=null): ?Image {
		$image = Image::fromSource($src, $alt === false ? null : $alt);
		if ($image === null || ($alt === false && $image->isWeb())) {
			$this->warn($line, $alt === false
				? "Invalid icon \"{$src}\", use rdb:<number> or tdb:<name>"
				: "Invalid image \"{$src}\", use rdb:<number>, tdb:<name> or an https URL");
			return null;
		}
		return $image;
	}

	/** @return list<Node> */
	private function popup(RawElement $element, FlowState $state): array {
		$window = $this->string($element, 'window', '');
		$children = $this->content($element, $state);
		if ($this->inWindow) {
			$this->warn($element->line, 'Windows cannot be nested, <popup> inside a <window> is shown as text');
			return $children;
		}
		if ($window === '') {
			return $children;
		}
		$this->refs[$window] ??= $element->line;
		return [new PopupLink($window, ...$children)];
	}

	/** @return list<Node> */
	private function widget(RawElement $element, bool $block, ?FlowState $state=null): array {
		$definition = $this->widgets->definition($element->name);
		$children = [];
		if ($definition !== null && $definition->only !== null) {
			$children = $this->onlyChildren($element, $definition->only);
		} elseif ($definition !== null && !$definition->void) {
			$children = ($block || $state === null)
				? $this->blocks($element->children)
				: $this->content($element, $state);
		}
		$attributes = [];
		foreach (array_keys($element->attributes) as $attribute) {
			$value = $element->get($attribute);
			if (is_string($value) || $value === true) {
				$attributes[$attribute] = $value;
			}
		}
		$logger = new LinePrefixLogger($this->logger, $element->line);
		$node = $this->widgets->create($element->name, $attributes, $logger, ...$children);
		if ($node === null) {
			$this->warn($element->line, "<{$element->name}> dropped");
			// The children of an element-only widget are inline; in a block container they need a paragraph
			if ($block && $definition !== null && $definition->only !== null && count($children) > 0) {
				return [new Paragraph(...$children)];
			}
			return $children;
		}
		return [$node];
	}

	/**
	 * Children of a widget that only allows certain child elements
	 *
	 * @param list<string> $allowed
	 *
	 * @return list<Node>
	 */
	private function onlyChildren(RawElement $element, array $allowed): array {
		$children = [];
		foreach ($this->elementOnly($element) as $child) {
			if (!($child instanceof RawElement) || !in_array($child->name, $allowed, true)) {
				$allowedTags = implode(', ', array_map(static fn (string $name): string => "<{$name}>", $allowed));
				$this->warn($element->line, "<{$element->name}> may only contain {$allowedTags}, dropping the rest");
				continue;
			}
			$converted = $this->widgets->has($child->name)
				? $this->widget($child, false, new FlowState())
				: $this->inlineElement($child, new FlowState());
			foreach ($converted as $node) {
				if ($node instanceof WidgetNode) {
					$children []= $node;
				}
			}
		}
		return $children;
	}

	/** The text content of an element whose content must be plain text */
	private function plainText(RawElement $element): string {
		if ($element->hasElementChildren()) {
			$this->warn($element->line, "<{$element->name}> may only contain text, ignoring the tags in it");
		}
		return trim(\Safe\preg_replace('/\s+/', ' ', $element->textContent()));
	}

	// ------------------------------------------------------------------
	// Attributes
	// ------------------------------------------------------------------

	private function optionalString(RawElement $element, string $attribute): ?string {
		$value = $element->get($attribute);
		if ($value === true) {
			$this->warn($element->line, "Attribute \"{$attribute}\" of <{$element->name}> needs a value");
			return null;
		}
		return $value;
	}

	/** The flow attribute of a <dl>: "horizontal" shows the pairs next to each other, anything else is vertical */
	private function dlFlow(RawElement $element): bool {
		$value = $element->get('flow');
		if ($value === null || $value === 'vertical') {
			return false;
		}
		if ($value === 'horizontal') {
			return true;
		}
		if ($value === true) {
			$this->warn($element->line, "Attribute \"flow\" of <{$element->name}> needs a value, using the default \"vertical\"");
		} else {
			$this->warn($element->line, "Attribute \"flow\" of <{$element->name}> must be \"horizontal\" or \"vertical\", not \"{$value}\", using the default \"vertical\"");
		}
		return false;
	}

	/** The spacing level of a <table>: 0 to Table::MAX_SPACING, anything else the nearest level */
	private function tableSpacing(RawElement $element): int {
		$value = $element->get('spacing');
		if ($value === null) {
			return 0;
		}
		if ($value === true || \Safe\preg_match('/^[+-]?\d+$/', $value) !== 1) {
			$shown = $value === true ? 'no value' : "\"{$value}\"";
			$this->warn($element->line, "Attribute \"spacing\" of <{$element->name}> must be a level from 0 to " . Table::MAX_SPACING . ", not {$shown}, using 0");
			return 0;
		}
		$level = (int)$value;
		$nearest = max(0, min(Table::MAX_SPACING, $level));
		if ($nearest !== $level) {
			$this->warn($element->line, "Attribute \"spacing\" of <{$element->name}> must be a level from 0 to " . Table::MAX_SPACING . ", not \"{$value}\", using {$nearest}");
		}
		return $nearest;
	}

	private function string(RawElement $element, string $attribute, string $default): string {
		$value = $this->optionalString($element, $attribute);
		if ($value === null && !$element->has($attribute)) {
			$this->warn($element->line, "<{$element->name}> needs the attribute \"{$attribute}\"");
		}
		return $value ?? $default;
	}

	private function int(RawElement $element, string $attribute): ?int {
		$value = $this->optionalString($element, $attribute);
		if ($value === null) {
			return null;
		}
		if (preg_match('/^[+-]?\d+$/', trim($value)) !== 1) {
			$this->warn($element->line, "Attribute \"{$attribute}\" of <{$element->name}> must be a number, not \"{$value}\"");
			return null;
		}
		return (int)$value;
	}

	/** A boolean attribute; $default where it is left out, true where it is given without a value */
	private function bool(RawElement $element, string $attribute, bool $default=false): bool {
		$value = $element->get($attribute);
		if ($value === null) {
			return $default;
		}
		if (is_bool($value)) {
			return $value;
		}
		return match ($value) {
			'false' => false,
			'true' => true,
			default => $this->invalidBool($element, $attribute, $value),
		};
	}

	private function invalidBool(RawElement $element, string $attribute, string $value): bool {
		$this->warn($element->line, "Attribute \"{$attribute}\" of <{$element->name}> must be true or false, not \"{$value}\"");
		return true;
	}

	private function checkAttributes(RawElement $element): void {
		foreach ($element->unusedAttributes() as $attribute) {
			$this->warn($element->line, "Unknown attribute \"{$attribute}\" on <{$element->name}> ignored");
		}
	}

	// ------------------------------------------------------------------

	/**
	 * Match a regular expression
	 *
	 * @return ?array<int,string> The groups, or null if it does not match
	 */
	private static function match(string $pattern, string $subject): ?array {
		return preg_match($pattern, $subject, $m) === 1 ? $m : null;
	}

	private function warn(int $line, string $message): void {
		$this->logger->warning("AoXML line {$line}: {$message}", ['line' => $line]);
	}
}
