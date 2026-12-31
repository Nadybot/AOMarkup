<?php declare(strict_types=1);

namespace AO\Markup\Export\Discord;

use function Safe\preg_replace_callback;

use AO\Markup\Context\{PlaceholderProvider, RenderContext};
use AO\Markup\{Document, Window};
use AO\Markup\Export\{Blocks, CallbackContentRenderer, CommandText, NativeRenderer, TextContent};
use AO\Markup\Export\Text\{MonospaceRenderer, PlainStyler};
use AO\Markup\Metric\MonospaceMetric;
use AO\Markup\Node\{
	Center,
	CharLink,
	ClientCommandLink,
	Color,
	CommandLink,
	Container,
	Emoji,
	FieldList,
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
	Text,
	UrlLink,
	WaypointLink,
};
use AO\Markup\Transform\{Tree, WidgetExpander};
use AO\Markup\Widget\Builtin\Choice;
use AO\Markup\Widget\{Widget, WidgetNode};
use Closure;

/**
 * Renders a document as a Discord message: content, one embed per window, components
 *
 * One instance renders one document; placeholders must be resolved, and widgets
 * without a native renderer expanded.
 */
final class DiscordRenderer {
	private const RULE = '────────────────────';

	/** @var list<array<string,mixed>> Message components (select menus of choices) */
	private array $components = [];

	/**
	 * @param Closure(Widget):?NativeRenderer<Widget> $native
	 * @param bool                                    $headings Markdown headings (## / ###) instead of bold lines
	 */
	public function __construct(
		private RenderContext $context,
		private Closure $native,
		private bool $headings=true,
	) {
	}

	/** @return array<string,mixed> The message as Discord expects it */
	public function render(Document $document): array {
		$message = ['content' => self::isSinglePopup($document) ? '' : $this->blocks(self::withoutRepeatedTitle($document))];
		$embeds = [];
		foreach ($document->windows as $window) {
			$embeds []= $this->embed($window);
		}
		if (count($embeds) > 0) {
			$message['embeds'] = $embeds;
		}
		if (count($this->components) > 0) {
			$message['components'] = $this->components;
		}
		return $message;
	}

	/** Is the message only a link to a window, which then is shown instead? */
	private static function isSinglePopup(Document $document): bool {
		$blocks = Blocks::flatten($document->body->children);
		if (count($blocks) !== 1 || !$blocks[0] instanceof Paragraph) {
			return false;
		}
		$links = array_values(array_filter(
			self::unwrap($blocks[0]->children),
			static fn (Node $node): bool => !$node instanceof Text || trim($node->text) !== ''
		));
		return count($links) === 1 && $links[0] instanceof PopupLink && $document->getWindow($links[0]->window) !== null;
	}

	/**
	 * Inline nodes with colours and fragments around them removed, which Discord does not show anyway
	 *
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	private static function unwrap(array $nodes): array {
		$result = [];
		foreach ($nodes as $node) {
			if ($node instanceof Color || $node instanceof Fragment) {
				array_push($result, ...self::unwrap($node->children));
			} else {
				$result []= $node;
			}
		}
		return $result;
	}

	/**
	 * The body, without a popup link at its end whose text is the title of its embed
	 *
	 * A routed message that is only a link ("[Org] Nady: [Results]") would show the title
	 * twice: in the content and as the title of the embed right below it. Only a body of
	 * one line is shortened.
	 *
	 * @return list<Node>
	 */
	private static function withoutRepeatedTitle(Document $document): array {
		$blocks = Blocks::flatten($document->body->children);
		if (count($blocks) !== 1 || !$blocks[0] instanceof Paragraph) {
			return $document->body->children;
		}
		$nodes = self::unwrap($blocks[0]->children);
		while (count($nodes) > 0 && $nodes[count($nodes) - 1] instanceof Text && trim($nodes[count($nodes) - 1]->text) === '') {
			array_pop($nodes);
		}
		$last = array_pop($nodes);
		if (
			!$last instanceof PopupLink
			|| count(array_filter($nodes, static fn (Node $n): bool => $n instanceof LineBreak)) > 0
		) {
			return $document->body->children;
		}
		$window = $document->getWindow($last->window);
		if ($window === null || $window->literal || trim(TextContent::of(...$last->children)) !== trim($window->title)) {
			return $document->body->children;
		}
		$end = count($nodes) - 1;
		if ($end >= 0 && $nodes[$end] instanceof Text) {
			$nodes[$end] = new Text(rtrim($nodes[$end]->text));
		}
		return [new Paragraph(...$nodes)];
	}

	/** @return array<string,mixed> */
	private function embed(Window $window): array {
		// A literal window has no title of its own; its first lines are part of the content
		$embed = $window->literal ? [] : ['title' => $window->title];
		$blocks = Blocks::flatten($window->children);
		$footer = null;
		if (count($blocks) > 0 && $blocks[count($blocks) - 1] instanceof Footer) {
			$footer = array_pop($blocks);
		}

		// Sections become fields if the window is only an intro followed by sections
		$intro = [];
		while (count($blocks) > 0 && !$blocks[0] instanceof Section) {
			$intro []= array_shift($blocks);
		}
		$onlySections = count($blocks) > 0 && count(array_filter($blocks, static fn (Node $b): bool => !$b instanceof Section)) === 0;
		if ($onlySections) {
			if (count($intro) > 0) {
				$embed['description'] = $this->blocks($intro);
			}
			$embed['fields'] = [];
			foreach ($blocks as $section) {
				if ($section instanceof Section) {
					array_push($embed['fields'], ...$this->fields($section));
				}
			}
		} else {
			$description = $this->blocks([...$intro, ...$blocks]);
			if ($description !== '') {
				$embed['description'] = $description;
			}
		}
		if ($footer instanceof Footer) {
			$embed['footer'] = ['text' => $this->plain($footer->children)];
		}
		return $embed;
	}

	/**
	 * A section as embed field; values that are too long continue in further fields, like Nadybot does
	 *
	 * @return list<array{name:string,value:string}>
	 */
	private function fields(Section $section): array {
		$value = $this->blocks($section->children);
		$fields = [];
		foreach (Markdown::chunks($value === '' ? '_ _' : $value, Limits::FIELD_VALUE) as $i => $chunk) {
			$fields []= ['name' => TextContent::of(...$section->title->children) . ($i > 0 ? ' (continued)' : ''), 'value' => $chunk];
		}
		return $fields;
	}

	/**
	 * Render blocks; empty lines between them, except after code blocks and before
	 * an indent that continues a paragraph
	 *
	 * @param list<Node> $nodes
	 */
	private function blocks(array $nodes, bool $compact=false): string {
		$result = '';
		$previous = null;
		$previousIsCode = false;
		foreach (Blocks::flatten($nodes) as $block) {
			$markdown = $this->block($block);
			if ($markdown === '') {
				continue;
			}
			if ($previous !== null) {
				$result .= ($compact || $previousIsCode || !Blocks::separated($previous, $block)) ? "\n" : "\n\n";
			}
			$result .= $markdown;
			$previous = $block;
			$previousIsCode = str_ends_with($markdown, '```');
		}
		return $this->headings ? self::tightenHeadings($result) : $result;
	}

	/**
	 * Without the empty lines around heading lines: Discord gives headings their own spacing
	 *
	 * Lines in code blocks are left alone; a line of only (no-break) spaces counts as empty.
	 */
	private static function tightenHeadings(string $markdown): string {
		$lines = explode("\n", $markdown);
		$heading = [];
		$code = false;
		foreach ($lines as $i => $line) {
			if (str_starts_with($line, '```')) {
				$code = !$code;
			}
			$heading[$i] = !$code && \Safe\preg_match('/^#{1,3} \S/', $line) === 1;
		}
		$blank = static fn (string $line): bool => trim(str_replace("\u{A0}", ' ', $line)) === '';
		$keep = array_fill(0, count($lines), true);
		foreach ($heading as $i => $isHeading) {
			if (!$isHeading) {
				continue;
			}
			for ($j = $i - 1; $j >= 0 && !$heading[$j] && $blank($lines[$j]); $j--) {
				$keep[$j] = false;
			}
			for ($j = $i + 1; $j < count($lines) && !$heading[$j] && $blank($lines[$j]); $j++) {
				$keep[$j] = false;
			}
		}
		return implode("\n", array_values(array_filter($lines, static fn (int $i): bool => $keep[$i], \ARRAY_FILTER_USE_KEY)));
	}

	private function block(Node $node): string {
		return match (true) {
			$node instanceof Paragraph => $this->lines(Blocks::withoutImageLines($node->children), false),
			$node instanceof Section => $this->heading($node->title->level, $this->inline($node->title->children)) . "\n" . $this->blocks($node->children),
			$node instanceof Heading => $this->heading($node->level, $this->inline($node->children)),
			$node instanceof Indent, $node instanceof Quote => self::quote($this->blocks($node->children)),
			$node instanceof Preformatted => $this->lines(Blocks::withoutImageLines($node->children), true),
			$node instanceof Center, $node instanceof Right => $this->blocks($node->children),
			$node instanceof Footer => $this->blocks(Blocks::italic($node->children)),
			$node instanceof HorizontalRule => self::RULE,
			$node instanceof ListBlock => $this->list($node),
			$node instanceof FieldList => $this->fieldList($node),
			$node instanceof Table => Markdown::codeBlock($this->monospace([$node])),
			$node instanceof WidgetNode => $this->widget($node),
			default => $this->unsupported($node),
		};
	}

	/**
	 * A heading line: h1 is ##, h2 is ###, h3 is ####, because the embed title is the top level
	 *
	 * Discord shows # headings only at the start of a line. With $headings off, a bold line.
	 */
	private function heading(int $level, string $markdown): string {
		if ($markdown === '') {
			return '';
		}
		if (!$this->headings) {
			return "**{$markdown}**";
		}
		return str_repeat('#', min($level, 3) + 1) . ' ' . $markdown;
	}

	/**
	 * The lines of a paragraph or <pre>; a line that is only a header style is a heading
	 *
	 * Legacy BBML has its titles as lines in the header colours, not as headings.
	 *
	 * @param list<Node> $nodes
	 */
	private function lines(array $nodes, bool $pre): string {
		if (!$this->headings) {
			return $this->text($nodes, $pre);
		}
		$lines = [[]];
		foreach (self::unwrapFragments($nodes) as $node) {
			if ($node instanceof LineBreak) {
				$lines []= [];
			} else {
				$lines[count($lines) - 1] []= $node;
			}
		}
		$parts = [];
		$run = [];
		foreach ($lines as $line) {
			$style = self::headerLine($line);
			if ($style === null) {
				$run []= $line;
				continue;
			}
			if (count($run) > 0) {
				$parts []= $this->text(self::join($run), $pre);
				$run = [];
			}
			$parts []= $this->heading($style->style === StyleName::Header ? 1 : 2, $this->inline($style->children));
		}
		if (count($parts) === 0) {
			return $this->text($nodes, $pre);
		}
		if (count($run) > 0) {
			$parts []= $this->text(self::join($run), $pre);
		}
		return implode("\n", $parts);
	}

	/**
	 * Lines of inline nodes; spaces kept for <pre>
	 *
	 * @param list<Node> $nodes
	 */
	private function text(array $nodes, bool $pre): string {
		return $this->inline($pre ? self::keepSpaces($nodes) : $nodes);
	}

	/**
	 * The header style that is the whole line, whitespace and colours around it ignored
	 *
	 * @param list<Node> $line
	 */
	private static function headerLine(array $line): ?Style {
		$content = array_values(array_filter(
			self::unwrap($line),
			static fn (Node $node): bool => !$node instanceof Text || trim($node->text) !== ''
		));
		$style = $content[0] ?? null;
		if (count($content) !== 1 || !$style instanceof Style || !in_array($style->style, [StyleName::Header, StyleName::Header2], true)) {
			return null;
		}
		return trim(TextContent::of(...$style->children)) === '' ? null : $style;
	}

	/**
	 * @param list<list<Node>> $lines
	 *
	 * @return list<Node>
	 */
	private static function join(array $lines): array {
		$nodes = [];
		foreach ($lines as $i => $line) {
			if ($i > 0) {
				$nodes []= new LineBreak();
			}
			array_push($nodes, ...$line);
		}
		return $nodes;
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
	 * Discord collapses runs of spaces and drops spaces at the start of a line: those
	 * become no-break spaces, the last space of a run stays a normal one
	 *
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	private static function keepSpaces(array $nodes, bool &$lineStart=true): array {
		$result = [];
		foreach ($nodes as $node) {
			if ($node instanceof LineBreak) {
				$lineStart = true;
				$result []= $node;
				continue;
			}
			if ($node instanceof Text) {
				$text = $node->text;
				if ($lineStart) {
					$text = preg_replace_callback('/^ +/', static fn (array $m): string => str_repeat("\u{A0}", strlen($m[0])), $text);
				}
				$text = preg_replace_callback('/ {2,}/', static fn (array $m): string => str_repeat("\u{A0}", strlen($m[0]) - 1) . ' ', $text);
				$lineStart = $lineStart && $text === '';
				$result []= new Text($text);
				continue;
			}
			if ($node instanceof Container) {
				$result []= Tree::mapChildren($node, static function (Node $child) use (&$lineStart): Node {
					return self::keepSpaces([$child], $lineStart)[0] ?? $child;
				});
				continue;
			}
			$lineStart = false;
			$result []= $node;
		}
		return $result;
	}

	/** Every line as a quote; Discord does not nest quotes, so quoted lines stay as they are */
	private static function quote(string $markdown): string {
		return implode("\n", array_map(
			static fn (string $line): string => str_starts_with($line, '> ') ? $line : "> {$line}",
			explode("\n", $markdown)
		));
	}

	private function unsupported(Node $node): string {
		$this->context->logger->warning('Cannot render {class} for Discord', ['class' => $node::class]);
		return $node instanceof Container ? $this->blocks($node->children) : '';
	}

	private function widget(WidgetNode $node): string {
		$renderer = ($this->native)($node->widget);
		if ($renderer === null) {
			return $this->unsupported($node);
		}
		if ($node->widget instanceof Choice) {
			$this->components []= ChoiceRenderer::component($node, $this->context);
		}
		return $renderer->render($node, $this->context, new CallbackContentRenderer(
			fn (array $nodes): string => $this->inline($nodes),
			fn (array $nodes): string => $this->blocks($nodes),
		));
	}

	private function list(ListBlock $list): string {
		$lines = [];
		$number = $list->start;
		foreach ($list->items as $item) {
			$prefix = $list->ordered ? ($number++) . '. ' : '- ';
			$itemLines = explode("\n", $this->blocks($item->children, compact: true));
			$lines []= $prefix . array_shift($itemLines);
			foreach ($itemLines as $line) {
				$lines []= str_repeat(' ', strlen($prefix)) . $line;
			}
		}
		return implode("\n", $lines);
	}

	private function fieldList(FieldList $list): string {
		// flow="horizontal" renders vertically: chat text flows anyway, a measured gap would not
		$lines = [];
		foreach ($list->fields as $field) {
			$values = [];
			$notes = [];
			foreach ($field->values as $value) {
				$text = $this->inline($value->children);
				$values []= ($text === '' ? '' : ($value->emphasised ? "**{$text}**" : $text))
					. (isset($value->unit) ? ' ' . Markdown::escape($value->unit) : '');
				$notes []= $value->note === [] ? '' : ' ' . $this->inline([new Style(StyleName::Italic, ...$value->note)]);
			}
			if ($list->ddFirst) {
				// The note follows the term, which follows the first value
				$lines []= ltrim((array_shift($values) ?? '') . ' ' . $this->inline($field->name) . (array_shift($notes) ?? ''));
				foreach ($values as $i => $value) {
					$lines []= $value . $notes[$i];
				}
				continue;
			}
			foreach ($values as $i => $value) {
				$values[$i] = $value . $notes[$i];
			}
			$name = $this->inline($field->name) . ($list->colon ? ':' : '');
			$lines []= rtrim($name . ' ' . (array_shift($values) ?? ''));
			array_push($lines, ...$values);
		}
		return implode("\n", $lines);
	}

	/**
	 * Monospace layout of blocks, for code blocks
	 *
	 * @param list<Node> $nodes
	 */
	private function monospace(array $nodes): string {
		$metric = new MonospaceMetric();
		$document = (new WidgetExpander($metric))->transform(new Document(new Fragment(...$nodes)), $this->context);
		return (new MonospaceRenderer($this->context, $metric, new PlainStyler(), '•'))->render($document);
	}

	/**
	 * Plain text without markdown, e.g. for the embed footer
	 *
	 * @param list<Node> $nodes
	 */
	private function plain(array $nodes): string {
		return rtrim($this->monospace($nodes), "\n");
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
		$links = $this->context->links;
		$children = fn (Container $node, string $default=''): string => count($node->children) > 0
			? $this->inline($node->children)
			: Markdown::escape($default);
		$plain = static fn (Container $node, string $default=''): string => count($node->children) > 0
			? TextContent::of(...$node->children)
			: $default;
		return match (true) {
			$node instanceof Text => Markdown::escape($node->text),
			$node instanceof LineBreak => "\n",
			$node instanceof Fragment, $node instanceof Color => $this->inline($node->children),
			$node instanceof Style => $this->style($node),
			$node instanceof ItemLink => self::link(
				$children($node, "QL {$node->ql}"),
				$links->itemUrl($node->lowId, $node->highId, $node->ql)
			),
			$node instanceof NanoLink => self::link($children($node), $links->nanoUrl($node->id)),
			$node instanceof SkillLink, $node instanceof PopupLink => $children($node),
			$node instanceof CharLink => $children($node, $node->name),
			$node instanceof WaypointLink => $children($node, "{$node->x}x{$node->y}"),
			$node instanceof CommandLink && $node->unavailable => '',
			$node instanceof CommandLink => Markdown::code(CommandText::label($node, $this->placeholder(...))),
			$node instanceof ClientCommandLink => Markdown::code($plain($node, $node->command)),
			$node instanceof UrlLink => count($node->children) === 0 || TextContent::of(...$node->children) === $node->href
				? $node->href
				: self::link($this->inline($node->children), $node->href),
			// A web image is normally replaced by WebImageResolver before
			$node instanceof Image && $node->isWeb() => $this->inline([$node->link()]),
			$node instanceof Image, $node instanceof Icon => '',
			$node instanceof Placeholder => Markdown::escape($this->placeholder($node->name)),
			$node instanceof Emoji => $node->emoji,
			$node instanceof WidgetNode => $this->widget($node),
			default => $this->unsupportedInline($node),
		};
	}

	private function style(Style $node): string {
		$inner = $this->inline($node->children);
		if ($inner === '') {
			return '';
		}
		return match ($node->style) {
			StyleName::Strong, StyleName::Code, StyleName::Selected => "**{$inner}**",
			StyleName::Match, StyleName::Underline => "__{$inner}__",
			StyleName::Italic => "*{$inner}*",
			// Black text is invisible and keeps no space in a proportional font
			StyleName::Black => '',
			// Inline code: mentions and Markdown in what the user typed stay text
			StyleName::Kbd => Markdown::code(TextContent::of(...$node->children)),
			StyleName::Syntax => Markdown::code($this->placeholder(PlaceholderProvider::SYMBOL) . TextContent::of(...$node->children)),
			default => $inner,
		};
	}

	private static function link(string $text, ?string $url): string {
		return isset($url) ? "[{$text}]({$url})" : $text;
	}

	private function placeholder(string $name): string {
		$value = $this->context->placeholders->get($name);
		if ($value === null) {
			$this->context->logger->warning('No value for the placeholder "{name}"', ['name' => $name]);
		}
		return $value ?? '';
	}

	private function unsupportedInline(Node $node): string {
		$this->context->logger->warning('Cannot render {class} for Discord', ['class' => $node::class]);
		return $node instanceof Container ? $this->inline($node->children) : '';
	}
}
