<?php declare(strict_types=1);

namespace AO\Markup;

use AO\Markup\Builder\{
	AoXmlBuilder,
	BuildContext,
	CellBuilder,
	ChoiceBuilder,
	Compose,
	ContainerBuilder,
	ContentConverter,
	DdBuilder,
	DlBuilder,
	DocumentWindow,
	DtBuilder,
	ElementBuilder,
	FormatBuilder,
	InlineBlockBuilder,
	LiBuilder,
	ListBuilder,
	OptionBuilder,
	SectionBuilder,
	TableBuilder,
	TextBuilder,
	Tint,
	TrBuilder,
	WidgetBuilder,
	WindowBuilder,
};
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
	NanoLink,
	Node,
	PageBreak,
	Paragraph,
	Placeholder,
	Preformatted,
	Quote,
	Repeat,
	SkillLink,
	Style,
	StyleName,
	TableCell,
	UrlLink,
	WaypointLink,
};
use AO\Markup\Transform\Sections;
use AO\Markup\Widget\Builtin\{Date, Datetime, Duration, Number, Optional, Param, Slider, Time, Unavailable};
use AO\Markup\Widget\{Widget, WidgetNode};
use DateTimeInterface;
use Psr\Log\{LoggerInterface, NullLogger};
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Stringable;

/**
 * Builds documents in code, see docs/Builder.md
 *
 *     use AO\Markup\Build as B;
 *
 * B::xyz() creates the AoXML element <xyz>. Content is a string or number (text, "\n" is a
 * line break), a node, a builder, or null (nothing).
 */
final class Build {
	private static ?LoggerInterface $logger = null;

	/** Where B::format() and B::aoxml() report problems; nowhere by default */
	public static function setLogger(?LoggerInterface $logger): void {
		self::$logger = $logger;
	}

	// ------------------------------------------------------------------
	// AoXML with arguments
	// ------------------------------------------------------------------

	/**
	 * Inline AoXML whose {name} slots are filled by the named arguments
	 *
	 *     B::format('No one matching <strong>{search}</strong> is banned.', search: $search)
	 *     B::format($format, ...$params)
	 *
	 * The format is parsed first, then the arguments are put in place of their slots, so
	 * they are never parsed. "{{" is a literal "{". Slots only work in content, not in
	 * attribute values. See docs/Builder.md.
	 */
	public static function format(string $format, null|string|int|float|Stringable|InlineContent ...$args): FormatBuilder {
		return new FormatBuilder($format, $args, self::$logger ?? new NullLogger());
	}

	/**
	 * AoXML blocks whose {name} slots are filled by the named arguments, like format()
	 *
	 * As content of a block container, its blocks are added in place.
	 */
	public static function aoxml(string $format, null|string|int|float|Stringable|Content ...$args): AoXmlBuilder {
		return new AoXmlBuilder($format, $args, self::$logger ?? new NullLogger());
	}

	// ------------------------------------------------------------------
	// Messages and windows
	// ------------------------------------------------------------------

	/**
	 * A document: the content is the message, the windows of all links in it are added
	 *
	 * Blocks stay blocks, each run of inline content between them is one paragraph.
	 * Windows are added in the order of their first link, each once. A window without
	 * an id, or whose id another window has, gets the next free "window1", "window2", ….
	 *
	 * A Document in the content is merged: its body is spliced in where it stands (its
	 * blocks stay blocks), all its windows are added with their properties (literal),
	 * renamed by the same rule if their ids collide, and its popup links follow them.
	 */
	public static function document(null|string|int|float|Stringable|Content ...$content): Document {
		$content = array_values($content);
		$links = new BuildContext();
		ContentConverter::flow($content, $links);
		$context = BuildContext::for($links->windows());
		$body = ContentConverter::flow($content, $context);
		$windows = [];
		// Windows may add further windows (documents in their content), so the list can grow
		for ($i = 0; $i < count($context->windows()); $i++) {
			$window = $context->windows()[$i];
			$id = $context->idOf($window);
			$windows[$id] = $window instanceof DocumentWindow
				? new Window($id, $window->window->title, $window->window->literal, ...ContentConverter::relink($window->document, $window->window->children, $context))
				: $window->window($id, $context);
		}
		return Sections::relevel(new Document(new Fragment(...$body), $windows));
	}

	/**
	 * The document with inline content in front of its first line, like "[Org] Nady: " . $message
	 *
	 * The prefix goes into the first paragraph or <pre> (whose whitespace stays as it is), into
	 * the first block of a <keep>, and a heading becomes a line in the heading's colour with the
	 * prefix in front. Before any other block (table, list, section, <indent>, <center>, …) and in
	 * an empty document, the prefix is a paragraph of its own. Windows of links in the prefix are
	 * added as in document(). See docs/Builder.md.
	 */
	public static function prepend(Document $document, null|string|int|float|Stringable|InlineContent ...$content): Document {
		$merged = self::document(self::p(...$content), $document);
		$blocks = $merged->body->children;
		$prefix = array_shift($blocks);
		if (!$prefix instanceof Paragraph || count($prefix->children) === 0) {
			return $merged->withBody(new Fragment(...$blocks));
		}
		return $merged->withBody(new Fragment(...Compose::prepend($prefix->children, $blocks)));
	}

	/**
	 * The document with inline content after its last line, like $message . " [details]"
	 *
	 * The same rules as prepend(), at the end.
	 */
	public static function append(Document $document, null|string|int|float|Stringable|InlineContent ...$content): Document {
		$merged = self::document($document, self::p(...$content));
		$blocks = $merged->body->children;
		$suffix = array_pop($blocks);
		if (!$suffix instanceof Paragraph || count($suffix->children) === 0) {
			return $merged->withBody(new Fragment(...$blocks));
		}
		return $merged->withBody(new Fragment(...Compose::append($blocks, $suffix->children)));
	}

	/**
	 * The document with a default text colour for its body, like an unclosed <font> before it
	 *
	 * Every line of text without a colour of its own is shown in $hex (#RRGGBB): explicit colours,
	 * styles, headings and header cells keep theirs. Windows are not tinted. Each line gets its own
	 * colour, so it survives pagination, and a prefix added with prepend() afterwards is not
	 * tinted. An invalid colour leaves the document unchanged. See docs/Builder.md.
	 */
	public static function tint(Document $document, string $hex): Document {
		if (\Safe\preg_match('/^#?([0-9A-Fa-f]{6})$/', $hex, $m) !== 1 || !isset($m[1])) {
			return $document;
		}
		$blocks = Tint::blocks('#' . strtoupper($m[1]), $document->body->children);
		return $blocks === $document->body->children ? $document : $document->withBody(new Fragment(...$blocks));
	}

	/** A window; link() makes the popup link that opens it */
	public static function window(string $title, ?string $id=null): WindowBuilder {
		return new WindowBuilder($title, $id);
	}

	// ------------------------------------------------------------------
	// Blocks
	// ------------------------------------------------------------------

	/**
	 * A section; add() takes any blocks
	 *
	 * The title is one line of inline content: the `title` attribute of the AoXML form,
	 * which is the content of its leading `<h2>`. Text (also `null` for none) by default,
	 * or any inline builder for a rich title, e.g. `B::section(title: B::text('Overview ',
	 * B::cmd('time', 'Refresh')))`. Block builders are not title content.
	 */
	public static function section(
		null|string|int|float|Stringable|InlineContent $title=null,
		null|string|int|float|Stringable|Content ...$content,
	): SectionBuilder {
		return (new SectionBuilder($title))->add(...$content);
	}

	public static function indent(null|string|int|float|Stringable|Content ...$content): ContainerBuilder {
		return (new ContainerBuilder(static fn (Node ...$children): Node => new Indent(...$children)))->add(...$content);
	}

	/** A set-off quote or sample (<quote>): every target marks each of its lines, e.g. with a bar */
	public static function quote(null|string|int|float|Stringable|Content ...$content): ContainerBuilder {
		return (new ContainerBuilder(static fn (Node ...$children): Node => new Quote(...$children)))->add(...$content);
	}

	public static function center(null|string|int|float|Stringable|Content ...$content): ContainerBuilder {
		return (new ContainerBuilder(static fn (Node ...$children): Node => new Center(...$children)))->add(...$content);
	}

	public static function keep(null|string|int|float|Stringable|Content ...$content): ContainerBuilder {
		return (new ContainerBuilder(static fn (Node ...$children): Node => new Keep(...$children)))->add(...$content);
	}

	public static function repeat(null|string|int|float|Stringable|Content ...$content): ContainerBuilder {
		return (new ContainerBuilder(static fn (Node ...$children): Node => new Repeat(...$children)))->add(...$content);
	}

	/** A closing note of a window; inline content */
	public static function footer(null|string|int|float|Stringable|InlineContent ...$content): InlineBlockBuilder {
		return (new InlineBlockBuilder(static fn (Node ...$children): Node => new Footer(...$children)))->add(...$content);
	}

	/** A paragraph of these inline pieces */
	public static function p(null|string|int|float|Stringable|InlineContent ...$content): InlineBlockBuilder {
		return (new InlineBlockBuilder(static fn (Node ...$children): Node => new Paragraph(...$children)))->add(...$content);
	}

	/**
	 * Preformatted text (<pre>): strings keep their whitespace exactly, every "\n" is a line
	 *
	 * For text that is already laid out, e.g. pretty-printed JSON; inline content
	 * (styles, links) is allowed.
	 */
	public static function pre(null|string|int|float|Stringable|InlineContent ...$content): InlineBlockBuilder {
		return (new InlineBlockBuilder(static fn (Node ...$children): Node => new Preformatted(...$children)))->add(...$content);
	}

	public static function h1(null|string|int|float|Stringable|InlineContent ...$content): InlineBlockBuilder {
		return (new InlineBlockBuilder(static fn (Node ...$children): Node => new Heading(1, ...$children)))->add(...$content);
	}

	public static function h2(null|string|int|float|Stringable|InlineContent ...$content): InlineBlockBuilder {
		return (new InlineBlockBuilder(static fn (Node ...$children): Node => new Heading(2, ...$children)))->add(...$content);
	}

	/** The title of a section in a section, or a heading in one; deeper levels clamp to it */
	public static function h3(null|string|int|float|Stringable|InlineContent ...$content): InlineBlockBuilder {
		return (new InlineBlockBuilder(static fn (Node ...$children): Node => new Heading(3, ...$children)))->add(...$content);
	}

	public static function hr(): HorizontalRule {
		return new HorizontalRule();
	}

	/** A possible page break */
	public static function pagebreak(): PageBreak {
		return new PageBreak();
	}

	/**
	 * A table; add() takes only rows, see also addRow() and addHeaderRow()
	 *
	 * @param int $spacing Space between rows and columns, a level from 0 (compact) to 2
	 */
	public static function table(bool $border=false, int $spacing=0): TableBuilder {
		return new TableBuilder($border, $spacing);
	}

	/** A table row; add() takes only cells */
	public static function tr(CellBuilder|TableCell ...$cells): TrBuilder {
		return new TrBuilder(...$cells);
	}

	/** A data cell; add() takes any blocks */
	public static function td(
		null|string|int|float|Stringable|Content $content=null,
		?Align $align=null,
		int $colspan=1,
	): CellBuilder {
		return (new CellBuilder(false, $align, $colspan))->add($content);
	}

	/** A header cell; add() takes any blocks */
	public static function th(
		null|string|int|float|Stringable|Content $content=null,
		?Align $align=null,
		int $colspan=1,
	): CellBuilder {
		return (new CellBuilder(true, $align, $colspan))->add($content);
	}

	/** A field list; add() takes only fields (B::dt()), see also addField() */
	public static function dl(DtBuilder|Field ...$fields): DlBuilder {
		return (new DlBuilder())->add(...$fields);
	}

	/** A field with this name; add() takes only values (B::dd()) */
	public static function dt(null|string|int|float|Stringable|InlineContent ...$name): DtBuilder {
		return new DtBuilder(...$name);
	}

	/**
	 * A value of a field; the unit and the note follow it, the note in italics and never
	 * emphasised: B::dd(719, note: '(4.25 × the QL of the target)')
	 *
	 * With `emphasised: false`, the value is shown plain, not wrapped in the exporters'
	 * emphasis, for a mixed value whose own <strong>s around the numbers should stay the
	 * only emphasis: B::dd(B::strong(B::number(10, width: 4)), '-', B::strong(B::number(20, width: 4)), ' ', 'NP', emphasised: false)
	 */
	public static function dd(
		null|string|int|float|Stringable|InlineContent $content=null,
		?string $unit=null,
		null|string|int|float|Stringable|InlineContent $note=null,
		bool $emphasised=true,
	): DdBuilder {
		return (new DdBuilder($unit, $note, $emphasised))->add($content);
	}

	/** An unordered list; add() takes only items (B::li()), see also addItem() */
	public static function ul(): ListBuilder {
		return new ListBuilder();
	}

	/** An ordered list; add() takes only items (B::li()), see also addItem() */
	public static function ol(int $start=1): ListBuilder {
		return new ListBuilder(true, $start);
	}

	/**
	 * A list item; add() takes any blocks
	 *
	 * @param null|string|Image $icon An image reference (rdb:12345, tdb:GFX_…) or image; a web
	 *                                image is no bullet and left out
	 */
	public static function li(
		null|string|int|float|Stringable|Content $content=null,
		null|string|Image $icon=null,
	): LiBuilder {
		$icon = is_string($icon) ? self::img($icon) : $icon;
		return (new LiBuilder($icon?->isWeb() === true ? null : $icon))->add($content);
	}

	// ------------------------------------------------------------------
	// Widgets
	// ------------------------------------------------------------------

	/** A choice between values; add() takes only options, see also addOption() */
	public static function choice(string $command, CommandChannel $via=CommandChannel::Tell, bool $inline=false): ChoiceBuilder {
		return new ChoiceBuilder($command, $via, $inline);
	}

	/** An option of a choice; the label is its content */
	public static function option(
		string|int $value,
		null|string|int|float|Stringable|InlineContent $label=null,
		bool $selected=false,
	): OptionBuilder {
		return (new OptionBuilder((string)$value, $selected))->add($label);
	}

	/** A horizontal scale with a marker */
	public static function slider(
		float $pos,
		float $min=0,
		float $max=100,
		?string $left=null,
		?string $right=null,
		?string $marker=null,
	): WidgetNode {
		return new WidgetNode(new Slider($pos, $min, $max, $left, $right, $marker));
	}

	/** Marks something as not available in game */
	public static function unavailable(): WidgetNode {
		return new WidgetNode(new Unavailable());
	}

	/**
	 * A point in time with date and time, shown in the bot's (or the reader's) time zone
	 *
	 * $when is a Unix time or a date; if it is null or 0, $else is returned instead (e.g. 'Never')
	 * and no element is made.
	 */
	public static function datetime(null|int|DateTimeInterface $when, null|string|int|float|Stringable|InlineContent $else=null): null|string|int|float|Stringable|InlineContent {
		$value = self::pointInTime($when);
		return $value === null ? $else : new WidgetNode(new Datetime($value));
	}

	/** A date, like B::datetime() */
	public static function date(null|int|DateTimeInterface $when, null|string|int|float|Stringable|InlineContent $else=null): null|string|int|float|Stringable|InlineContent {
		$value = self::pointInTime($when);
		return $value === null ? $else : new WidgetNode(new Date($value));
	}

	/** A time of day, like B::datetime() */
	public static function time(null|int|DateTimeInterface $when, null|string|int|float|Stringable|InlineContent $else=null): null|string|int|float|Stringable|InlineContent {
		$value = self::pointInTime($when);
		return $value === null ? $else : new WidgetNode(new Time($value));
	}

	/**
	 * A length of time in seconds, e.g. until a ban ends
	 *
	 * Only null is "none"; 0 seconds is a duration, too.
	 */
	public static function duration(?int $seconds, null|string|int|float|Stringable|InlineContent $else=null): null|string|int|float|Stringable|InlineContent {
		return $seconds === null ? $else : new WidgetNode(new Duration($seconds));
	}

	/** A command parameter inside B::syntax() */
	public static function param(null|string|int|float|Stringable|InlineContent ...$content): WidgetBuilder {
		return new WidgetBuilder(new Param(), ...$content);
	}

	/** An optional part inside B::syntax(): a B::param(), a literal or a choice, shown as [ ] */
	public static function optional(null|string|int|float|Stringable|InlineContent ...$content): WidgetBuilder {
		return new WidgetBuilder(new Optional(), ...$content);
	}

	/**
	 * An inline number padded to $width digits, so numbers in running text align
	 *
	 * The number pads with black zeros (on the left for Align::Right, the default); content
	 * that already fills the width is kept as it is. Without $width, the content is kept as
	 * it is, too; content that is not a number as well, with a warning.
	 */
	public static function number(
		null|string|int|float|Stringable|InlineContent $content=null,
		?int $width=null,
		Align $align=Align::Right,
	): WidgetBuilder {
		return new WidgetBuilder(new Number($width, $align), $content);
	}

	/** Any widget with its content */
	public static function widget(Widget $widget, null|string|int|float|Stringable|Content ...$children): WidgetBuilder {
		return new WidgetBuilder($widget, ...$children);
	}

	// ------------------------------------------------------------------
	// Inline
	// ------------------------------------------------------------------

	/** A sequence of inline content */
	public static function text(null|string|int|float|Stringable|InlineContent ...$content): TextBuilder {
		return new TextBuilder(...$content);
	}

	/**
	 * The parts with $separator between them, and $last (if given) between the last two:
	 * join([B::strong('a'), B::strong('b'), B::strong('c')], last: ' and ') is "a, b and c".
	 * null parts are skipped.
	 *
	 * @param iterable<null|string|int|float|Stringable|InlineContent> $parts
	 */
	public static function join(
		iterable $parts,
		null|string|int|float|Stringable|InlineContent $separator=', ',
		null|string|int|float|Stringable|InlineContent $last=null,
	): TextBuilder {
		$parts = array_values(array_filter(
			is_array($parts) ? $parts : iterator_to_array($parts, false),
			static fn (mixed $part): bool => $part !== null,
		));
		$content = [];
		foreach ($parts as $i => $part) {
			if ($i > 0) {
				$content[] = ($i === count($parts) - 1 && $last !== null) ? $last : $separator;
			}
			$content[] = $part;
		}
		return new TextBuilder(...$content);
	}

	public static function br(): LineBreak {
		return new LineBreak();
	}

	/** A style by name; content without a style if there is no style of that name */
	public static function style(StyleName|string $style, null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		$style = is_string($style) ? StyleName::tryFrom($style) : $style;
		return new ElementBuilder(
			static fn (Node ...$children): array => $style === null ? array_values($children) : [new Style($style, ...$children)],
			...$content
		);
	}

	/** Emphasis */
	public static function strong(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Strong, ...$content);
	}

	/** Code: a command, a formula; looks like strong() */
	public static function code(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Code, ...$content);
	}

	/** The colour of the window title */
	public static function header(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Header, ...$content);
	}

	/** The colour of section titles */
	public static function header2(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Header2, ...$content);
	}

	/** The colour of the title of a section in a section; without a theme colour it is like strong() */
	public static function header3(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Header3, ...$content);
	}

	public static function on(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::On, ...$content);
	}

	public static function off(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Off, ...$content);
	}

	public static function neutral(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Neutral, ...$content);
	}

	public static function omni(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Omni, ...$content);
	}

	public static function clan(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Clan, ...$content);
	}

	public static function unknown(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Unknown, ...$content);
	}

	/** Content of an AI (Alien Invasion) perk or item */
	public static function aicolor(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::AiColor, ...$content);
	}

	/** Content of a Shadowlands perk or item */
	public static function slcolor(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::SlColor, ...$content);
	}

	/** A part matching a search */
	public static function match(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Match, ...$content);
	}

	/** The currently selected choice */
	public static function selected(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Selected, ...$content);
	}

	/** Command syntax, a bot command without prefix */
	public static function syntax(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Syntax, ...$content);
	}

	/**
	 * What the user typed, echoed back: a search term, a name, an unknown parameter
	 *
	 * The exporter decides how it looks ('…' in the game and in text, inline code in
	 * Discord); never put quotes around it yourself.
	 */
	public static function kbd(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Kbd, ...$content);
	}

	/** An error message, or part of one; shown as its content, a bot styles it with a Transformer */
	public static function error(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Error, ...$content);
	}

	/**
	 * The confirmation that something was changed (not the result of a query); shown as
	 * its content, like error()
	 */
	public static function success(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Success, ...$content);
	}

	/** An error message from AoXML with {name} slots, like format(): error(format(…)) */
	public static function formatError(string $format, null|string|int|float|Stringable|InlineContent ...$args): ElementBuilder {
		return self::error(self::format($format, ...$args));
	}

	/** A success message from AoXML with {name} slots, like format(): success(format(…)) */
	public static function formatSuccess(string $format, null|string|int|float|Stringable|InlineContent ...$args): ElementBuilder {
		return self::success(self::format($format, ...$args));
	}

	/**
	 * An emoji, and the plain text for clients that cannot show it (the game client of the
	 * classic servers, BBML relays). Whitespace around the emoji belongs to it:
	 * `B::emoji('🌈 ', '')` is the emoji and a space, or nothing.
	 */
	public static function emoji(string $emoji, string $alt): Emoji {
		return new Emoji($emoji, $alt);
	}

	/** Underline */
	public static function u(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Underline, ...$content);
	}

	/** Italic */
	public static function i(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Italic, ...$content);
	}

	public static function black(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Black, ...$content);
	}

	public static function white(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::White, ...$content);
	}

	public static function yellow(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Yellow, ...$content);
	}

	public static function blue(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Blue, ...$content);
	}

	public static function green(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Green, ...$content);
	}

	public static function red(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Red, ...$content);
	}

	public static function orange(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Orange, ...$content);
	}

	public static function grey(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Grey, ...$content);
	}

	public static function cyan(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Cyan, ...$content);
	}

	public static function violet(null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		return self::style(StyleName::Violet, ...$content);
	}

	/** A raw colour, #RRGGBB; content without a colour if it is not one */
	public static function color(string $hex, null|string|int|float|Stringable|InlineContent ...$content): ElementBuilder {
		$hex = \Safe\preg_match('/^#?([0-9A-Fa-f]{6})$/', $hex, $m) === 1 && isset($m[1]) ? '#' . strtoupper($m[1]) : null;
		return new ElementBuilder(
			static fn (Node ...$children): array => $hex === null ? array_values($children) : [new Color($hex, ...$children)],
			...$content
		);
	}

	/**
	 * An item; the content is its name, the link text
	 *
	 * With the rdb id of its icon, targets that show images show the icon in the link too,
	 * or instead of the name with show: ItemShow::Icon; the others always show the name.
	 */
	public static function item(
		int $low,
		?int $high=null,
		int $ql=1,
		null|string|int|float|Stringable|InlineContent $label=null,
		?int $icon=null,
		ItemShow $show=ItemShow::Both,
	): ElementBuilder {
		return new ElementBuilder(static fn (Node ...$children): array => [new ItemLink($low, $high ?? $low, $ql, $icon, $show, ...$children)], $label);
	}

	/** A nano program; the content is the link text */
	public static function nano(int $id, null|string|int|float|Stringable|InlineContent ...$label): ElementBuilder {
		return new ElementBuilder(static fn (Node ...$children): array => [new NanoLink($id, ...$children)], ...$label);
	}

	/** A skill; the content is the link text */
	public static function skill(int $id, null|string|int|float|Stringable|InlineContent ...$label): ElementBuilder {
		return new ElementBuilder(static fn (Node ...$children): array => [new SkillLink($id, ...$children)], ...$label);
	}

	/** A character; without content, the name is the link text */
	public static function char(string $name, null|string|int|float|Stringable|InlineContent ...$label): ElementBuilder {
		return new ElementBuilder(static fn (Node ...$children): array => [new CharLink($name, ...$children)], ...$label);
	}

	/** A waypoint on playfield $pf; the content is the link text */
	public static function waypoint(
		int $x,
		int $y,
		int $pf,
		null|string|int|float|Stringable|InlineContent $label=null,
	): ElementBuilder {
		return new ElementBuilder(static fn (Node ...$children): array => [new WaypointLink($x, $y, $pf, ...$children)], $label);
	}

	/**
	 * A command for this bot, without prefix: B::cmd('help', 'Help')
	 *
	 * The command is text and items (B::item()); any other content is kept as its text only.
	 * The label is the link text; without one, the link text is the command as the user
	 * would type it (CommandDisplay::Command: "!help") or send it (CommandDisplay::Tell:
	 * "/tell Bot !help"). An unavailable command is no link: its label is invisible and keeps
	 * its width, and the command may be empty.
	 */
	public static function cmd(
		null|string|int|float|Stringable|InlineContent $command,
		null|string|int|float|Stringable|CommandDisplay $label=null,
		CommandChannel $via=CommandChannel::Tell,
		bool $unavailable=false,
	): ElementBuilder {
		$label = $label === null ? CommandDisplay::Command : ($label instanceof CommandDisplay ? $label : (string)$label);
		return new ElementBuilder(
			static fn (Node ...$content): array => [new CommandLink(CommandLink::commandOf(...$content), $label, $via, $unavailable)],
			$command
		);
	}

	/** A command for the game client; without content, the command is the link text */
	public static function client(string $command, null|string|int|float|Stringable|InlineContent ...$label): ElementBuilder {
		return new ElementBuilder(static fn (Node ...$children): array => [new ClientCommandLink($command, ...$children)], ...$label);
	}

	/** An external link */
	public static function url(string $href, null|string|int|float|Stringable|InlineContent ...$label): ElementBuilder {
		return new ElementBuilder(static fn (Node ...$children): array => [new UrlLink($href, ...$children)], ...$label);
	}

	/** An item icon (48×48) by its rdb id; null (nothing) if the id is not positive */
	public static function icon(int $id): ?Icon {
		return $id > 0 ? new Icon($id) : null;
	}

	/**
	 * An image, rdb:12345, tdb:GFX_… or an https URL; null (nothing) if the reference is invalid
	 *
	 * @param ?string $alt The text instead of the image; for a web image also the label of its link
	 */
	public static function img(string $src, ?string $alt=null): ?Image {
		return Image::fromSource($src, $alt);
	}

	/** The bot's name */
	public static function myname(): Placeholder {
		return new Placeholder('myname');
	}

	/** The bot's guild */
	public static function myguild(): Placeholder {
		return new Placeholder('myguild');
	}

	/** The command prefix */
	public static function symbol(): Placeholder {
		return new Placeholder('symbol');
	}

	/** Any placeholder */
	public static function var(string $name): Placeholder {
		return new Placeholder($name);
	}

	// ------------------------------------------------------------------

	/** A number with a word: count(1, 'ban') is "1 ban", count(2, 'ban') is "2 bans" */
	public static function count(int|float $n, string $singular, ?string $plural=null): string {
		return "{$n} " . ((float)$n === 1.0 ? $singular : ($plural ?? "{$singular}s"));
	}

	/** A Unix time or a date as DateTimeImmutable; null and 0 are none */
	private static function pointInTime(null|int|DateTimeInterface $when): ?\DateTimeImmutable {
		if ($when === null || $when === 0) {
			return null;
		}
		if ($when instanceof DateTimeInterface) {
			return \DateTimeImmutable::createFromInterface($when);
		}
		return new SafeDateTimeImmutable("@{$when}");
	}
}
