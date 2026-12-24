<?php declare(strict_types=1);

namespace AO\Markup\Import;

use function Safe\{preg_match, preg_match_all, preg_replace};

use AO\Markup\Context\{ArrayPlaceholderProvider, PlaceholderProvider, RenderContext};
use AO\Markup\{Document, Window};
use AO\Markup\Export\{AomlExporter, TextContent};
use AO\Markup\Import\Bbml\{BbmlLine, BbmlToken, BbmlTokenizer, InlineStack, ListDetector, TableDetector};
use AO\Markup\Node\{
	Center,
	CharLink,
	ClientCommandLink,
	Color,
	CommandChannel,
	CommandDisplay,
	CommandLink,
	Container,
	Heading,
	Image,
	ImageSource,
	Indent,
	ItemLink,
	ItemShow,
	LineBreak,
	ListBlock,
	NanoLink,
	Node,
	PageBreak,
	Paragraph,
	Placeholder,
	PopupLink,
	Preformatted,
	Repeat,
	Right,
	SkillLink,
	Style,
	StyleName,
	Table,
	Text,
	UrlLink,
	WaypointLink,
};
use AO\Markup\Node\Fragment;
use Psr\Log\{LoggerInterface, NullLogger};

/**
 * Reads BBML, the Budabot markup language (<highlight>…<end>, <tab>, text:// popups, …)
 *
 * Funcom AOML is a subset of BBML, so plain AOML is read as well. The translation is
 * literal, but clean, and never guesses: <font color> becomes a Color node (colours are
 * never turned back into semantic styles), aligned text stays text (no tables, no
 * sections, no footers), and nothing becomes a widget. By default nothing visible is lost
 * either (Fidelity::Exact): what cannot be expressed as structure becomes a Preformatted
 * block. The rules are in docs/AoXML.md §6.
 */
final class BbmlImporter implements Importer {
	/** BBML colour tags and the styles they become */
	private const STYLES = [
		'highlight' => StyleName::Strong,
		'header' => StyleName::Header,
		'header2' => StyleName::Header2,
		'on' => StyleName::On,
		'off' => StyleName::Off,
		'neutral' => StyleName::Neutral,
		'omni' => StyleName::Omni,
		'clan' => StyleName::Clan,
		'unknown' => StyleName::Unknown,
		'aicolor' => StyleName::AiColor,
		'slcolor' => StyleName::SlColor,
		'white' => StyleName::White,
		'yellow' => StyleName::Yellow,
		'blue' => StyleName::Blue,
		'green' => StyleName::Green,
		'red' => StyleName::Red,
		'orange' => StyleName::Orange,
		'grey' => StyleName::Grey,
		'cyan' => StyleName::Cyan,
		'violet' => StyleName::Violet,
	];

	/** What Nadybot makes of a <tab> */
	private const TAB = '    ';

	private const PLACEHOLDERS = [PlaceholderProvider::MY_NAME, PlaceholderProvider::MY_GUILD, PlaceholderProvider::SYMBOL];

	/** @var array<string,Window> */
	private array $windows = [];

	/** Renders structure and preformatted text to compare them, see decide() */
	private ?AomlExporter $exporter = null;

	private ?RenderContext $context = null;

	/**
	 * @param ?string  $botName      Name of the bot, to recognise its commands in plain AOML
	 *                               ("/tell Nadybot !help"); BBML uses <myname>
	 * @param ?string  $symbol       Command prefix of the bot, for the same purpose; BBML uses <symbol>
	 * @param bool     $detectTables Turn lines with "|" between columns into tables. This guesses, so
	 *                               it is off by default; see docs/AoXML.md §6.1
	 * @param bool     $detectLists  Turn lines that start with "- ", "* ", "• " or "1. " into lists.
	 *                               This guesses, too; see docs/AoXML.md §6.2
	 * @param Fidelity $fidelity     Exact: nothing visible is lost, structure only where it looks the
	 *                               same; Structured: always structure, whitespace collapses
	 * @param bool     $literal      The popups were rendered by someone else (another bot): their
	 *                               windows are literal, without a title, kept exactly as they are
	 */
	public function __construct(
		private LoggerInterface $logger=new NullLogger(),
		private ?string $botName=null,
		private ?string $symbol=null,
		private bool $detectTables=false,
		private bool $detectLists=false,
		private Fidelity $fidelity=Fidelity::Exact,
		private bool $literal=false,
	) {
	}

	public function import(string $input): Document {
		$this->windows = [];
		$body = $this->blocks((new BbmlTokenizer())->tokenize($input), inWindow: false);
		$windows = $this->windows;
		$this->windows = [];
		return new Document(new Fragment(...$body), $windows);
	}

	/**
	 * The window of a text:// popup; returns its id
	 *
	 * @param list<Node> $label
	 */
	private function window(string $content, array $label): string {
		$tokens = (new BbmlTokenizer())->tokenize(str_replace('&quot;', '"', $content));
		$id = 'window' . (count($this->windows) + 1);
		if ($this->literal) {
			// Already rendered: no title, no window colour to drop; like Blob, <permheader>
			// and <pagebreak> are removed, their content stays
			$tokens = array_values(array_filter(
				$tokens,
				static fn (BbmlToken $t): bool => !$t->isTag('permheader', 'pagebreak') && !$t->isClosingTag('permheader'),
			));
			$this->windows[$id] = new Window($id, '', true);
			$this->windows[$id] = new Window($id, '', true, ...$this->blocks($tokens, inWindow: true, literal: true));
			return $id;
		}

		// Text::makeBlob() starts with the window colour and the title in <header>
		if (isset($tokens[0]) && $tokens[0]->isTag('font')) {
			array_shift($tokens);
		}
		$title = trim(TextContent::of(...$label));
		if (count($tokens) >= 3 && $tokens[0]->isTag('header') && $tokens[1]->type === BbmlToken::TEXT && $tokens[2]->isTag('end')) {
			$title = trim($tokens[1]->text);
			$tokens = array_slice($tokens, 3);
			while (isset($tokens[0]) && $tokens[0]->type === BbmlToken::NEWLINE) {
				array_shift($tokens);
			}
		} elseif (self::firstLineText($tokens) === $title) {
			// Plain AOML: the title is the first line, in any colour
			$tokens = self::withoutFirstLine($tokens);
		}
		$this->windows[$id] = new Window($id, $title);
		$this->windows[$id] = new Window($id, $title, false, ...$this->blocks($tokens, inWindow: true));
		return $id;
	}

	/**
	 * The text of the first line, if an empty line follows it
	 *
	 * @param list<BbmlToken> $tokens
	 */
	private static function firstLineText(array $tokens): ?string {
		$text = '';
		foreach ($tokens as $i => $token) {
			if ($token->type === BbmlToken::NEWLINE) {
				return ($tokens[$i + 1] ?? null)?->type === BbmlToken::NEWLINE ? trim($text) : null;
			}
			if ($token->type === BbmlToken::TEXT) {
				$text .= $token->text;
			} elseif (!$token->isTag('font', 'end') && !$token->isClosingTag('font')) {
				return null;
			}
		}
		return null;
	}

	/**
	 * The tokens after the first line and the empty lines that follow it
	 *
	 * @param list<BbmlToken> $tokens
	 *
	 * @return list<BbmlToken>
	 */
	private static function withoutFirstLine(array $tokens): array {
		while (count($tokens) > 0 && $tokens[0]->type !== BbmlToken::NEWLINE) {
			array_shift($tokens);
		}
		while (count($tokens) > 0 && $tokens[0]->type === BbmlToken::NEWLINE) {
			array_shift($tokens);
		}
		return $tokens;
	}

	/**
	 * Lines become paragraphs, empty lines separate them, leading <tab>s indent them
	 *
	 * @param list<BbmlToken> $tokens
	 * @param bool            $literal Always keep the lines exactly (a literal window)
	 *
	 * @return list<Node>
	 */
	private function blocks(array $tokens, bool $inWindow, bool $literal=false): array {
		/** @var list<array{list<BbmlLine>,string}> $frames Lines of the open block tags (permheader, center, div) */
		$frames = [[[], '']];
		$line = [];
		$open = [];
		foreach ($tokens as $token) {
			if ($token->type === BbmlToken::NEWLINE || $token->isTag('br')) {
				$this->finishLine($line, $open, $frames, $inWindow, always: true);
			} elseif ($token->isTag('pagebreak')) {
				$this->finishLine($line, $open, $frames, $inWindow);
				self::addItem($frames, new BbmlLine(0, BbmlLine::BLOCK, new PageBreak()));
			} elseif ($token->isTag('permheader', 'center', 'div')) {
				$this->finishLine($line, $open, $frames, $inWindow);
				$frames []= [[], $token->name === 'div' ? 'div:' . strtolower(trim($token->attributes['align'] ?? 'left')) : $token->name];
			} elseif ($token->isClosingTag('permheader', 'center', 'div') && count($frames) > 1 && strtok($frames[count($frames) - 1][1], ':') === $token->name) {
				$this->finishLine($line, $open, $frames, $inWindow);
				[$items, $name] = array_pop($frames) ?? [[], ''];
				if ($name !== 'permheader' && $name !== 'center' && $name !== 'div:center' && $name !== 'div:right') {
					// <div align=left> is the default alignment: its lines just continue
					foreach ($items as $item) {
						self::addItem($frames, $item);
					}
					continue;
				}
				$children = $this->decide($items, $inWindow, $literal);
				$node = match ($name) {
					'permheader' => new Repeat(...$children),
					'div:right' => new Right(...$children),
					default => new Center(...$children),
				};
				self::addItem($frames, new BbmlLine(0, BbmlLine::BLOCK, $node, inner: $items));
			} else {
				$line []= $token;
			}
		}
		$this->finishLine($line, $open, $frames, $inWindow);

		// Block tags that were never closed just end
		$items = [];
		foreach ($frames as $frame) {
			array_push($items, ...$frame[0]);
		}
		return $this->decide($items, $inWindow, $literal);
	}

	/**
	 * The blocks of a container: structure where it looks exactly the same, otherwise the lines
	 * as they are
	 *
	 * The lines between two blocks (<center>, <permheader>, <pagebreak>, …) are decided on
	 * together: they become structure (paragraphs, headings, indents) if the AOML of that looks
	 * exactly like the AOML of the lines kept as they are, and one Preformatted block if not.
	 * Tables and lists found by the detectors were asked for, so they are always kept.
	 *
	 * @param list<BbmlLine> $items
	 * @param bool           $literal Always keep the lines as they are
	 *
	 * @return list<Node>
	 */
	private function decide(array $items, bool $inWindow, bool $literal): array {
		if ($this->fidelity === Fidelity::Structured && !$literal) {
			return $this->fold($items, 0, $inWindow);
		}
		// Detected tables and lists are blocks, too; a table takes its header from a <permheader> before it
		$items = $this->detect($items, 0, $inWindow);
		$blocks = [];
		$segment = [];
		foreach ([...$items, null] as $item) {
			if ($item !== null && $item->kind !== BbmlLine::BLOCK) {
				$segment []= $item;
				continue;
			}
			$preformatted = self::preformatted($segment);
			if ($preformatted !== null) {
				array_push($blocks, ...($literal ? [$preformatted] : $this->exactBlocks($segment, $preformatted, $inWindow)));
			}
			if ($item !== null) {
				$blocks []= $item->node;
			}
			$segment = [];
		}
		return $blocks;
	}

	/**
	 * Structure if it looks the same as the lines, then structure with the headings kept as
	 * lines (an <h2> is separated from the lines after it by an empty line), then the lines
	 *
	 * @param list<BbmlLine> $segment
	 *
	 * @return list<Node>
	 */
	private function exactBlocks(array $segment, Preformatted $preformatted, bool $inWindow): array {
		$structured = $this->fold($segment, 0, $inWindow);
		if (self::hasDetected($structured) || $this->looksSame($structured, $preformatted)) {
			return $structured;
		}
		$headingsAsLines = array_map(static fn (BbmlLine $item): BbmlLine => $item->kind === BbmlLine::HEADING && $item->node instanceof Heading
			? new BbmlLine(
				$item->level,
				BbmlLine::LINE,
				new Fragment(new Style($item->node->level === 1 ? StyleName::Header : StyleName::Header2, ...$item->node->children)),
				$item->tokens,
				exact: $item->exact,
			)
			: $item, $segment);
		if ($headingsAsLines !== $segment) {
			$structured = $this->fold($headingsAsLines, 0, $inWindow);
			if ($this->looksSame($structured, $preformatted)) {
				return $structured;
			}
		}
		return [$preformatted];
	}

	/**
	 * The lines exactly as they are, without the empty lines around them; null if there are none
	 *
	 * @param list<BbmlLine> $items
	 */
	private static function preformatted(array $items): ?Preformatted {
		$lines = array_map(static fn (BbmlLine $item): array => $item->kind === BbmlLine::BLANK ? [] : self::exact($item->exact), $items);
		while (count($lines) > 0 && count($lines[0]) === 0) {
			array_shift($lines);
		}
		while (count($lines) > 0 && count($lines[count($lines) - 1]) === 0) {
			array_pop($lines);
		}
		if (count($lines) === 0) {
			return null;
		}
		$nodes = [];
		foreach ($lines as $i => $line) {
			if ($i > 0) {
				$nodes []= new LineBreak();
			}
			array_push($nodes, ...$line);
		}
		return new Preformatted(...$nodes);
	}

	/** @param list<Node> $nodes */
	private static function hasDetected(array $nodes): bool {
		foreach ($nodes as $node) {
			if ($node instanceof Table || $node instanceof ListBlock
					|| ($node instanceof Container && self::hasDetected($node->children))) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Does the structure look exactly like the preformatted lines in the game?
	 *
	 * Both are rendered as AOML; spaces at the end of a line are invisible and ignored.
	 *
	 * @param list<Node> $structured
	 */
	private function looksSame(array $structured, Preformatted $preformatted): bool {
		$this->exporter ??= new AomlExporter();
		$this->context ??= new RenderContext(new ArrayPlaceholderProvider([]));
		$render = fn (Node ...$blocks): string => \Safe\preg_replace(
			'/[ \t]+$/m',
			'',
			$this->exporter->export(new Document(new Fragment(...$blocks)), $this->context),
		);
		return $render(...$structured) === $render($preformatted);
	}

	/**
	 * Add the current line to the innermost open block
	 *
	 * @param list<BbmlToken>                      $line
	 * @param list<array{string,string|StyleName}> $open
	 * @param list<array{list<BbmlLine>,string}>   $frames
	 * @param bool                                 $always Also add an empty line (it separates paragraphs)
	 */
	private function finishLine(array &$line, array &$open, array &$frames, bool $inWindow, bool $always=false): void {
		if (count($line) > 0 || $always) {
			self::addItem($frames, $this->line($line, $open, $inWindow));
		}
		$line = [];
	}

	/**
	 * @param list<array{list<BbmlLine>,string}> $frames
	 *
	 * @param-out list<array{list<BbmlLine>,string}> $frames
	 */
	private static function addItem(array &$frames, BbmlLine $item): void {
		[$items, $name] = array_pop($frames) ?? [[], ''];
		$items []= $item;
		$frames []= [$items, $name];
	}

	/**
	 * One line: its indentation level, its kind (line, heading, blank) and its content
	 *
	 * @param list<BbmlToken>                      $tokens
	 * @param list<array{string,string|StyleName}> $open   Inline tags still open from the previous line
	 */
	private function line(array $tokens, array &$open, bool $inWindow): BbmlLine {
		// Leading <tab>s are the indentation, and so are 4 spaces each (what Nadybot makes of a <tab>)
		$level = 0;
		$spaces = 0;
		$indentation = '';
		while (count($tokens) > 0) {
			if ($tokens[0]->isTag('tab')) {
				$level++;
				$indentation .= self::TAB;
				array_shift($tokens);
				continue;
			}
			if ($tokens[0]->type !== BbmlToken::TEXT) {
				break;
			}
			$text = $tokens[0]->text;
			$stripped = ltrim($text, ' ');
			$spaces += strlen($text) - strlen($stripped);
			$indentation .= substr($text, 0, strlen($text) - strlen($stripped));
			if ($stripped !== '') {
				$tokens[0] = new BbmlToken(BbmlToken::TEXT, $stripped);
				break;
			}
			array_shift($tokens);
		}
		$level += intdiv($spaces, 4);
		$indent = $indentation === '' ? [] : [new Text($indentation)];

		// A line that is only <header>…<end> or <header2>…<end> is a heading
		if (count($open) === 0 && count($tokens) >= 3 && $tokens[0]->isTag('header', 'header2') && $tokens[count($tokens) - 1]->isTag('end')) {
			$inner = array_slice($tokens, 1, -1);
			if (count(array_filter($inner, static fn (BbmlToken $t): bool => $t->isTag('end', 'font') || $t->isClosingTag('font'))) === 0) {
				$children = $this->inline($inner, $open, $inWindow);
				$style = $tokens[0]->name === 'header' ? StyleName::Header : StyleName::Header2;
				return new BbmlLine(
					$level,
					BbmlLine::HEADING,
					new Heading($style === StyleName::Header ? 1 : 2, ...self::clean($children)),
					$tokens,
					exact: [...$indent, new Style($style, ...$children)],
				);
			}
		}

		$raw = $this->inline($tokens, $open, $inWindow);
		$nodes = self::clean($raw);
		if (count($nodes) === 0) {
			return new BbmlLine($level, BbmlLine::BLANK, new Fragment());
		}
		return new BbmlLine($level, BbmlLine::LINE, new Fragment(...$nodes), $tokens, exact: [...$indent, ...$raw]);
	}

	/**
	 * Build blocks from lines: consecutive lines on the same level form a paragraph,
	 * lines on a deeper level go into an <indent>
	 *
	 * @param list<BbmlLine> $items
	 *
	 * @return list<Node>
	 */
	private function fold(array $items, int $level=0, bool $inWindow=true): array {
		$items = $this->detect($items, $level, $inWindow);
		$blocks = [];
		$paragraph = [];
		$count = count($items);
		for ($i = 0; $i < $count; $i++) {
			$item = $items[$i];
			[$itemLevel, $kind, $node] = [$item->level, $item->kind, $item->node];
			if ($kind === BbmlLine::BLANK) {
				self::flushParagraph($paragraph, $blocks);
				continue;
			}
			if ($itemLevel > $level && $kind !== BbmlLine::BLOCK) {
				self::flushParagraph($paragraph, $blocks);
				$deeper = [];
				while ($i < $count && $items[$i]->kind !== BbmlLine::BLOCK && ($items[$i]->level > $level || $items[$i]->kind === BbmlLine::BLANK)) {
					$deeper []= $items[$i++];
				}
				// Empty lines after the indented lines belong to this level again
				while (count($deeper) > 0 && $deeper[count($deeper) - 1]->kind === BbmlLine::BLANK) {
					array_pop($deeper);
					$i--;
				}
				$i--;
				$blocks []= new Indent(...$this->fold($deeper, $level + 1, $inWindow));
				continue;
			}
			if ($kind === BbmlLine::LINE) {
				$paragraph []= $node;
				continue;
			}
			self::flushParagraph($paragraph, $blocks);
			$blocks []= $node;
		}
		self::flushParagraph($paragraph, $blocks);
		return $blocks;
	}

	/**
	 * Tables and lists, if they are to be detected, become blocks
	 *
	 * @param list<BbmlLine> $items
	 *
	 * @return list<BbmlLine>
	 */
	private function detect(array $items, int $level, bool $inWindow): array {
		$inline = function (array $tokens) use ($inWindow): array {
			$open = [];
			return self::clean($this->inline(array_values($tokens), $open, $inWindow));
		};
		if ($this->detectTables) {
			$items = (new TableDetector($inline))->detect($items, $level);
		}
		if ($this->detectLists) {
			$fold = fn (array $lines): array => $this->fold(array_values($lines), $level + 1, $inWindow);
			$items = (new ListDetector($inline, $fold))->detect($items, $level);
		}
		return $items;
	}

	/**
	 * Lines collected so far become a paragraph
	 *
	 * @param list<Node> $paragraph
	 * @param list<Node> $blocks
	 */
	private static function flushParagraph(array &$paragraph, array &$blocks): void {
		if (count($paragraph) === 0) {
			return;
		}
		$nodes = [];
		foreach ($paragraph as $i => $line) {
			if ($i > 0) {
				$nodes []= new LineBreak();
			}
			array_push($nodes, ...$line instanceof Container ? $line->children : [$line]);
		}
		$blocks []= new Paragraph(...$nodes);
		$paragraph = [];
	}

	/**
	 * Inline content of one line, exactly as it is: clean() or exact() make it tidy
	 *
	 * Tags that are still open at the end of the line are closed there and opened again
	 * on the next line ($open), so styles may span lines.
	 *
	 * @param list<BbmlToken>                      $tokens
	 * @param list<array{string,string|StyleName}> $open
	 *
	 * @return list<Node>
	 */
	private function inline(array $tokens, array &$open, bool $inWindow): array {
		$stack = new InlineStack($open, fn (array $tag, array $children): ?Node => $this->element($tag, $children, $inWindow));
		foreach ($tokens as $token) {
			if ($token->type === BbmlToken::TEXT) {
				$stack->append(new Text($token->text));
				continue;
			}
			$name = $token->name;
			if ($token->closing) {
				$closed = match ($name) {
					'font' => $stack->closeLast('style', 'color', 'black'),
					'a' => $stack->closeLast('link'),
					'u', 'i' => $stack->closeLast($name),
					default => true,
				};
				if (!$closed) {
					$this->logger->warning('BBML: </{name}> without an opening tag', ['name' => $name]);
				}
				continue;
			}
			if ($name === 'end') {
				if (!$stack->closeLast('style', 'color', 'black')) {
					$this->logger->warning('BBML: <end> without an opening tag');
				}
			} elseif (isset(self::STYLES[$name])) {
				$stack->open(['style', self::STYLES[$name]]);
			} elseif ($name === 'black' || $name === 'u' || $name === 'i') {
				$stack->open([$name, '']);
			} elseif ($name === 'font') {
				$stack->open(['color', self::color($token->attributes['color'] ?? '')]);
			} elseif ($name === 'a') {
				$stack->open(['link', $token->attributes['href'] ?? '']);
			} elseif (in_array($name, self::PLACEHOLDERS, true)) {
				$stack->append(new Placeholder($name));
			} elseif ($name === 'tab') {
				$stack->append(new Text(self::TAB));
			} elseif ($name === 'img') {
				$image = $this->image($token->attributes['src'] ?? '');
				if ($image !== null) {
					$stack->append($image);
				}
			} else {
				$this->logger->warning('BBML: unknown tag <{name}>', ['name' => $name]);
			}
		}
		[$nodes, $open] = $stack->finish();
		return $nodes;
	}

	/**
	 * The node for a closed inline tag
	 *
	 * @param array{string,string|StyleName} $tag
	 * @param list<Node>                     $children
	 */
	private function element(array $tag, array $children, bool $inWindow): ?Node {
		[$kind, $value] = $tag;
		if (count($children) === 0 && $kind !== 'link') {
			return null;
		}
		return match ($kind) {
			'style' => $value instanceof StyleName ? new Style($value, ...$children) : null,
			// Black text is invisible padding (black zeros), like <black>; a bracketed
			// black label is a command that is not available in the current state
			'color' => match (true) {
				$value === '#000000' => self::blackLabel($children),
				is_string($value) && $value !== '' => new Color($value, ...$children),
				default => new Fragment(...$children),
			},
			'black' => self::blackLabel($children),
			'u' => new Style(StyleName::Underline, ...$children),
			'i' => new Style(StyleName::Italic, ...$children),
			'link' => $this->link(is_string($value) ? $value : '', $children, $inWindow),
			default => new Fragment(...$children),
		};
	}

	/**
	 * The node for a black run: padding, or an unavailable command if it is a bracketed label
	 *
	 * A blob marks commands that are not available in the current state with black text of
	 * exactly one bracketed label, `[ON]`. They render nothing, but they keep their space,
	 * so the columns around them stay aligned. Any other black text (black zeros and
	 * spaces) is padding: it stays black text, which exact() keeps and clean() drops.
	 *
	 * @param list<Node> $children
	 */
	private static function blackLabel(array $children): Node {
		if (count($children) !== 1 || !$children[0] instanceof Text
				|| self::matches('#^\[[^[\]]+\]$#u', trim($children[0]->text)) === null) {
			return new Style(StyleName::Black, ...$children);
		}
		return new CommandLink([], $children[0]->text, CommandChannel::Tell, true);
	}

	private function image(string $src): ?Image {
		if (($m = self::matches('#^rdb://(\d+)$#', $src)) !== null) {
			return new Image(ImageSource::Rdb, $m[1]);
		}
		if (($m = self::matches('#^tdb://id:([A-Za-z0-9_]+)$#', $src)) !== null) {
			return new Image(ImageSource::Tdb, $m[1]);
		}
		$this->logger->warning('BBML: unknown image source "{src}"', ['src' => $src]);
		return null;
	}

	/**
	 * The groups of a match, or null
	 *
	 * @return ?array<int,string>
	 */
	private static function matches(string $pattern, string $subject): ?array {
		return preg_match($pattern, $subject, $match) === 1 ? $match : null;
	}

	/** "#RRGGBB" in upper case, or "" if it is no colour */
	private static function color(string $value): string {
		$value = trim($value, "'\" ");
		return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1 ? strtoupper($value) : '';
	}

	/**
	 * An item link; an rdb image at its start is the item's icon, and the rest is its name
	 *
	 * @param list<Node> $children
	 */
	private static function itemLink(int $low, int $high, int $ql, array $children): ItemLink {
		$first = $children[0] ?? null;
		if (!$first instanceof Image || $first->source !== ImageSource::Rdb || !ctype_digit($first->id) || (int)$first->id < 1) {
			return new ItemLink($low, $high, $ql, null, ItemShow::Both, ...$children);
		}
		$name = array_slice($children, 1);
		if (($name[0] ?? null) instanceof Text) {
			$rest = ltrim($name[0]->text);
			$name = $rest === '' ? array_slice($name, 1) : [new Text($rest), ...array_slice($name, 1)];
		}
		return new ItemLink($low, $high, $ql, (int)$first->id, $name === [] ? ItemShow::Icon : ItemShow::Both, ...$name);
	}

	/**
	 * The node for <a href>, by its target
	 *
	 * @param list<Node> $children
	 */
	private function link(string $href, array $children, bool $inWindow): Node {
		if (str_starts_with($href, 'text://')) {
			if ($inWindow) {
				$this->logger->warning('BBML: popups inside popups are not supported, only the link text is kept');
				return new Fragment(...$children);
			}
			return new PopupLink($this->window(substr($href, 7), $children), ...$children);
		}
		$href = BbmlTokenizer::decode($href);
		$label = self::signature($children);
		$text = trim(TextContent::of(...$children));
		return match (true) {
			($m = self::matches('#^itemref://(\d+)/(\d+)/(\d+)$#', $href)) !== null => self::itemLink((int)$m[1], (int)$m[2], (int)$m[3], $children),
			($m = self::matches('#^itemid://53019/(\d+)$#', $href)) !== null => new NanoLink((int)$m[1], ...$children),
			($m = self::matches('#^skillid://(\d+)$#', $href)) !== null => new SkillLink((int)$m[1], ...$children),
			($m = self::matches('#^user://(.+)$#', $href)) !== null => new CharLink($m[1], ...($text === $m[1] ? [] : $children)),
			self::matches('#^https?://#', $href) !== null => new UrlLink($href, ...($text === $href ? [] : $children)),
			str_starts_with($href, 'chatcmd://') => $this->chatCommand(substr($href, 10), $children, $label, $text),
			default => $this->unknownLink($href, $children),
		};
	}

	/**
	 * A chatcmd:// link: a bot command, a URL, a waypoint or a client command
	 *
	 * @param list<Node> $children
	 */
	private function chatCommand(string $command, array $children, string $label, string $text): Node {
		[$command, $label] = $this->withPlaceholders($command, $label);
		if (($m = self::matches('#^/tell <myname> (?:<symbol>)?(.+)$#', $command)) !== null) {
			return $this->botCommand($m[1], CommandChannel::Tell, '/tell <myname> <symbol>', $children, $label, $text);
		}
		if (($m = self::matches('#^/g <myname> (?:<symbol>)?(.+)$#', $command)) !== null) {
			return $this->botCommand($m[1], CommandChannel::Priv, '/g <myname> <symbol>', $children, $label, $text);
		}
		if (($m = self::matches('#^/o <symbol>(.+)$#', $command)) !== null) {
			return $this->botCommand($m[1], CommandChannel::Org, '/o <symbol>', $children, $label, $text);
		}
		if (($m = self::matches('#^/start (\S+)$#', $command)) !== null) {
			return new UrlLink($m[1], ...($text === $m[1] ? [] : $children));
		}
		if (($m = self::matches('#^/waypoint (-?\d+) (-?\d+) (\d+)$#', $command)) !== null) {
			return new WaypointLink((int)$m[1], (int)$m[2], (int)$m[3], ...$children);
		}
		if (str_contains($command, '<')) {
			$this->logger->warning('BBML: client command with placeholders kept as text: {command}', ['command' => $command]);
		}
		return new ClientCommandLink($command, ...($text === $command ? [] : $children));
	}

	/**
	 * Plain AOML has the bot's name and command prefix instead of <myname> and <symbol>
	 *
	 * @return array{string,string} The command and the link text
	 */
	private function withPlaceholders(string $command, string $label): array {
		return [$this->placeholdersIn($command), $this->placeholdersIn($label)];
	}

	/** "/tell Nadybot !help" becomes "/tell <myname> <symbol>help", if bot name and symbol are known */
	private function placeholdersIn(string $text): string {
		if (isset($this->botName)) {
			foreach (['/tell', '/g'] as $channel) {
				$prefix = "{$channel} {$this->botName} ";
				if (str_starts_with($text, $prefix)) {
					$text = "{$channel} <myname> " . substr($text, strlen($prefix));
				}
			}
		}
		if (isset($this->symbol) && $this->symbol !== '') {
			$text = preg_replace('#^((?:/tell|/g) <myname> |/o )?' . preg_quote($this->symbol, '#') . '#', '$1<symbol>', $text);
		}
		return $text;
	}

	/**
	 * A bot command; the link text is left out if it is what <cmd> would show anyway
	 *
	 * @param string     $prefix   How the command is sent, "/tell <myname> <symbol>"
	 * @param list<Node> $children The link text
	 * @param string     $label    The link text with placeholders as "<name>"
	 * @param string     $text     The link text, trimmed
	 */
	private function botCommand(string $command, CommandChannel $via, string $prefix, array $children, string $label, string $text): CommandLink {
		$link = new CommandLink(self::commandParts($command), CommandDisplay::Command, $via);
		if ($label === "<symbol>{$link->text()}") {
			return $link;
		}
		if ($label === $prefix . $link->text()) {
			return new CommandLink($link->command, CommandDisplay::Tell, $via);
		}
		if (self::hasImage($children)) {
			$this->logger->warning('BBML: the text of a command link is plain text, the image in it is dropped');
		}
		return new CommandLink($link->command, $text, $via);
	}

	/**
	 * The parts of a bot command: an item dragged into it is an item link, the rest is text
	 *
	 * @return list<Text|ItemLink>
	 */
	private static function commandParts(string $command): array {
		$pattern = '#<a\s+href\s*=\s*(["\']?)itemref://(\d+)/(\d+)/(\d+)\1\s*>(.*?)</a>#is';
		$parts = [];
		$offset = 0;
		preg_match_all($pattern, $command, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
		foreach ($matches as $match) {
			[$whole, $start] = $match[0];
			if ($start > $offset) {
				$parts []= new Text(substr($command, $offset, $start - $offset));
			}
			$name = $match[5][0];
			$parts []= new ItemLink((int)$match[2][0], (int)$match[3][0], (int)$match[4][0], null, ItemShow::Both, ...($name === '' ? [] : [new Text($name)]));
			$offset = $start + strlen($whole);
		}
		if ($offset < strlen($command)) {
			$parts []= new Text(substr($command, $offset));
		}
		return $parts;
	}

	/** @param list<Node> $nodes */
	private static function hasImage(array $nodes): bool {
		foreach ($nodes as $node) {
			if ($node instanceof Image || ($node instanceof Container && self::hasImage($node->children))) {
				return true;
			}
		}
		return false;
	}

	/** @param list<Node> $children */
	private function unknownLink(string $href, array $children): Node {
		$this->logger->warning('BBML: unknown link target "{href}", only the link text is kept', ['href' => $href]);
		return new Fragment(...$children);
	}

	/**
	 * The link text with placeholders as "<name>", to compare it with a command
	 *
	 * @param list<Node> $nodes
	 */
	private static function signature(array $nodes): string {
		$result = '';
		foreach ($nodes as $node) {
			$result .= match (true) {
				$node instanceof Text => $node->text,
				$node instanceof Placeholder => "<{$node->name}>",
				$node instanceof Container => self::signature($node->children),
				default => '',
			};
		}
		return trim(preg_replace('/\s+/', ' ', $result));
	}

	/**
	 * A line as it looks: move spaces at the edges of styles outside, unwrap fragments and
	 * merge adjacent texts, but keep every space and the black padding
	 *
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	private static function exact(array $nodes): array {
		return self::normalise($nodes, exact: true);
	}

	/**
	 * Collapse whitespace, trim the line, drop black padding, move spaces at the edges of
	 * styles outside, unwrap fragments and merge adjacent texts
	 *
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	private static function clean(array $nodes): array {
		$flat = self::normalise($nodes);
		// Trim the line
		while (count($flat) > 0 && $flat[0] instanceof Text && ltrim($flat[0]->text) === '') {
			array_shift($flat);
		}
		if (count($flat) > 0 && $flat[0] instanceof Text) {
			$flat[0] = new Text(ltrim($flat[0]->text));
		}
		while (count($flat) > 0 && $flat[count($flat) - 1] instanceof Text && rtrim($flat[count($flat) - 1]->text) === '') {
			array_pop($flat);
		}
		if (count($flat) > 0 && ($last = $flat[count($flat) - 1]) instanceof Text) {
			$flat[count($flat) - 1] = new Text(rtrim($last->text));
		}
		return $flat;
	}

	/**
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	private static function normalise(array $nodes, bool $exact=false): array {
		$result = [];
		$push = static function (Node $node) use (&$result, $exact): void {
			$last = count($result) > 0 ? $result[count($result) - 1] : null;
			if ($node instanceof Text && $last instanceof Text) {
				$text = $last->text . $node->text;
				$result[count($result) - 1] = new Text($exact ? $text : preg_replace('/ {2,}/', ' ', $text));
				return;
			}
			if ($node instanceof Text && $node->text === '') {
				return;
			}
			$result []= $node;
		};
		foreach ($nodes as $node) {
			if ($node instanceof Fragment) {
				foreach (self::normalise($node->children, $exact) as $child) {
					$push($child);
				}
				continue;
			}
			if ($node instanceof Text) {
				$push(new Text($exact ? $node->text : preg_replace('/[ \t]+/', ' ', $node->text)));
				continue;
			}
			if (!$node instanceof Container) {
				$push($node);
				continue;
			}
			if (!$exact && $node instanceof Style && $node->style === StyleName::Black) {
				// Black padding; exporters pad tables and fields themselves
				continue;
			}
			// Spaces at the edges of styles and link texts belong outside of them
			$children = self::normalise($node->children, $exact);
			$before = $after = '';
			if (count($children) > 0 && $children[0] instanceof Text && $children[0]->text !== ltrim($children[0]->text)) {
				$stripped = ltrim($children[0]->text);
				$before = $exact ? substr($children[0]->text, 0, strlen($children[0]->text) - strlen($stripped)) : ' ';
				$children[0] = new Text($stripped);
			}
			$lastIndex = count($children) - 1;
			if ($lastIndex >= 0 && $children[$lastIndex] instanceof Text && $children[$lastIndex]->text !== rtrim($children[$lastIndex]->text)) {
				$stripped = rtrim($children[$lastIndex]->text);
				$after = $exact ? substr($children[$lastIndex]->text, strlen($stripped)) : ' ';
				$children[$lastIndex] = new Text($stripped);
			}
			$children = array_values(array_filter($children, static fn (Node $c): bool => !$c instanceof Text || $c->text !== ''));
			$push(new Text($before));
			if (count($children) > 0 || (!$node instanceof Style && !$node instanceof Color)) {
				$push(self::rebuild($node, $children));
			}
			$push(new Text($after));
		}
		return $result;
	}

	/**
	 * $node with new children (links)
	 *
	 * @param list<Node> $children
	 */
	private static function rebuild(Node $node, array $children): Node {
		return match (true) {
			$node instanceof Style => new Style($node->style, ...$children),
			$node instanceof Color => new Color($node->hex, ...$children),
			$node instanceof ItemLink => new ItemLink($node->lowId, $node->highId, $node->ql, $node->icon, $node->show, ...$children),
			$node instanceof NanoLink => new NanoLink($node->id, ...$children),
			$node instanceof SkillLink => new SkillLink($node->id, ...$children),
			$node instanceof CharLink => new CharLink($node->name, ...$children),
			$node instanceof ClientCommandLink => new ClientCommandLink($node->command, ...$children),
			$node instanceof UrlLink => new UrlLink($node->href, ...$children),
			$node instanceof WaypointLink => new WaypointLink($node->x, $node->y, $node->playfield, ...$children),
			$node instanceof PopupLink => new PopupLink($node->window, ...$children),
			default => $node,
		};
	}
}
