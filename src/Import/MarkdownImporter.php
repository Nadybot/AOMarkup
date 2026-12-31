<?php declare(strict_types=1);

namespace AO\Markup\Import;

use function Safe\{preg_match, preg_split};

use AO\Markup\Document;
use AO\Markup\Export\TextContent;
use AO\Markup\Node\{
	Align,
	Emoji,
	Fragment,
	CommandLink,
	Heading,
	HorizontalRule,
	Image,
	InlineNode,
	ItemLink,
	LineBreak,
	ListBlock,
	ListItem,
	Node,
	Paragraph,
	Placeholder,
	Preformatted,
	Quote,
	Section,
	Style,
	StyleName,
	Table,
	TableCell,
	TableRow,
	Text,
	UrlLink,
};
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block as CmBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline as CmInline;
use League\CommonMark\Extension\Strikethrough\{Strikethrough, StrikethroughExtension};
use League\CommonMark\Extension\Table as CmTable;
use League\CommonMark\Node\Block\Paragraph as CmParagraph;
use League\CommonMark\Node\Inline\{Newline, Text as CmText};
use League\CommonMark\Node\Node as CmNode;
use League\CommonMark\Parser\MarkdownParser;
use AO\Markup\Transform\Tree;
use Psr\Log\{LoggerInterface, NullLogger};

/**
 * Reads Markdown (CommonMark with GitHub tables and strikethrough), e.g. the answer of an AI
 *
 * Needs league/commonmark. Raw HTML in it (game links, <symbol>, <myname>) is read by the
 * BbmlImporter, so it gives the same elements as everywhere: an itemref link is an <item>,
 * a chatcmd link to this bot a <cmd>. The mapping is in docs/AoXML.md §7;
 * tests/Import/Markdown is its specification.
 */
final class MarkdownImporter implements Importer {
	/** Tags that are not closed, so they do not open a group of raw HTML */
	private const VOID_TAGS = ['br', 'img', 'symbol', 'myname', 'myguild', 'tab'];

	/** An emoji: a flag, a keycap, or one shown as emoji by default or with U+FE0F, with skin tone and ZWJ sequence */
	private const EMOJI = '(?:\p{Regional_Indicator}{2}|[#*0-9]\x{FE0F}?\x{20E3}'
		. '|(?:\p{Emoji_Presentation}|\p{Extended_Pictographic}\x{FE0F})\p{Emoji_Modifier}?'
		. '(?:\x{200D}\p{Extended_Pictographic}\x{FE0F}?\p{Emoji_Modifier}?)*)';

	/** Marks code in the BBML of raw HTML (BBML has no code): MARK, its number, MARK_END */
	private const MARK = "\u{E000}";
	private const MARK_END = "\u{E001}";

	/** @var list<string> The code marked in raw HTML, by number */
	private array $codes = [];

	/**
	 * @param ?string $botName  Name of the bot, so chatcmd links to it become <cmd>
	 * @param ?string $symbol   Command prefix of the bot, stripped from those commands
	 * @param bool    $sections A "## Title" starts a <section> that lasts until the next # or ## heading
	 */
	public function __construct(
		private LoggerInterface $logger=new NullLogger(),
		private ?string $botName=null,
		private ?string $symbol=null,
		private bool $sections=false,
	) {
	}

	public function import(string $input): Document {
		if (!class_exists(MarkdownParser::class)) {
			$this->logger->warning('MarkdownImporter needs league/commonmark, the text is imported as it is');
			return new Document(new Fragment(...array_map(
				static fn (string $paragraph): Paragraph => new Paragraph(new Text($paragraph)),
				array_values(array_filter(preg_split('/\n\s*\n/', trim($input)), static fn (string $p): bool => $p !== ''))
			)));
		}
		$environment = new Environment(['html_input' => 'allow', 'allow_unsafe_links' => true]);
		$environment->addExtension(new CommonMarkCoreExtension());
		$environment->addExtension(new CmTable\TableExtension());
		$environment->addExtension(new StrikethroughExtension());
		$markdown = (new MarkdownParser($environment))->parse($input);
		$this->codes = [];
		return new Document(new Fragment(...($this->sections ? $this->sectioned($markdown) : $this->blocks($markdown))));
	}

	/** @return list<Node> */
	private function blocks(CmNode $parent): array {
		$blocks = [];
		foreach ($parent->children() as $child) {
			array_push($blocks, ...$this->block($child));
		}
		return $blocks;
	}

	/** @return list<Node> */
	private function block(CmNode $node): array {
		return match (true) {
			$node instanceof CmParagraph => self::paragraph($this->inlines($node)),
			$node instanceof CmBlock\Heading => [new Heading($node->getLevel() === 1 ? 1 : 2, ...$this->inlines($node))],
			$node instanceof CmBlock\ListBlock => [$this->list($node)],
			$node instanceof CmBlock\BlockQuote => [new Quote(...$this->blocks($node))],
			$node instanceof CmBlock\ThematicBreak => [new HorizontalRule()],
			$node instanceof CmBlock\FencedCode, $node instanceof CmBlock\IndentedCode => [self::code($node->getLiteral())],
			$node instanceof CmBlock\HtmlBlock => $this->bbmlBlocks($node->getLiteral()),
			$node instanceof CmTable\Table => [$this->table($node)],
			default => $this->unsupported($node),
		};
	}

	/**
	 * @param list<Node> $inlines
	 *
	 * @return list<Paragraph>
	 */
	private static function paragraph(array $inlines): array {
		return count($inlines) === 0 ? [] : [new Paragraph(...$inlines)];
	}

	private function list(CmBlock\ListBlock $list): ListBlock {
		$data = $list->getListData();
		$items = [];
		foreach ($list->children() as $item) {
			$items []= new ListItem(null, ...$this->blocks($item));
		}
		$ordered = $data->type === CmBlock\ListBlock::TYPE_ORDERED;
		return new ListBlock($ordered, $ordered ? ($data->start ?? 1) : 1, ...$items);
	}

	/** A code block: its lines as they are, in the code style */
	private static function code(string $literal): Preformatted {
		$nodes = [];
		foreach (explode("\n", rtrim($literal, "\n")) as $i => $line) {
			if ($i > 0) {
				$nodes []= new LineBreak();
			}
			array_push($nodes, ...self::codeText($line));
		}
		return new Preformatted(new Style(StyleName::Code, ...$nodes));
	}

	/**
	 * The text of code, with <symbol>, <myname> and <myguild> as placeholders
	 *
	 * Markdown keeps code as it is, but a command in backticks is where an AI shows a command,
	 * with the placeholders the bot gave it.
	 *
	 * @return list<Node>
	 */
	private static function codeText(string $code): array {
		$nodes = [];
		foreach (preg_split('/(<(?:symbol|myname|myguild)\s*\/?>)/i', $code, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY) as $part) {
			$nodes []= preg_match('/^<(symbol|myname|myguild)\s*\/?>$/i', $part, $match) === 1 && isset($match[1])
				? new Placeholder(strtolower($match[1]))
				: new Text($part);
		}
		return $nodes;
	}

	private function table(CmTable\Table $table): Table {
		$rows = [];
		foreach ($table->children() as $section) {
			foreach ($section->children() as $row) {
				$cells = [];
				foreach ($row->children() as $cell) {
					if (!$cell instanceof CmTable\TableCell) {
						continue;
					}
					$header = $cell->getType() === CmTable\TableCell::TYPE_HEADER;
					$align = $cell->getAlign();
					$cells []= new TableCell(
						$header,
						$header && $align !== null ? Align::from($align) : null,
						1,
						...self::paragraph($this->inlines($cell))
					);
				}
				$rows []= new TableRow(...$cells);
			}
		}
		return new Table(true, 0, ...$rows);
	}

	/** @return list<Node> */
	private function unsupported(CmNode $node): array {
		$this->logger->warning('Markdown {class} is not supported, keeping its content', ['class' => $node::class]);
		return $this->blocks($node);
	}

	/**
	 * The inline content of a Markdown node
	 *
	 * Raw HTML from an opening tag to its closing one (an <a> with its link text) is one group,
	 * read by the BbmlImporter as BBML, with the Markdown inside it written as BBML.
	 *
	 * @return list<Node>
	 */
	private function inlines(CmNode $parent): array {
		$children = iterator_to_array($parent->children(), false);
		$nodes = [];
		for ($i = 0; $i < count($children); $i++) {
			$child = $children[$i];
			if (!$child instanceof CmInline\HtmlInline) {
				array_push($nodes, ...$this->inline($child));
				continue;
			}
			$bbml = '';
			$depth = 0;
			for (; $i < count($children); $i++) {
				$bbml .= $this->bbml($children[$i]);
				if ($children[$i] instanceof CmInline\HtmlInline) {
					$depth += self::depth($children[$i]->getLiteral());
					if ($depth <= 0) {
						break;
					}
				}
			}
			array_push($nodes, ...$this->bbmlInlines($bbml));
		}
		return self::mergeText($nodes);
	}

	/** @return list<Node> */
	private function inline(CmNode $node): array {
		return match (true) {
			$node instanceof CmText => $this->text($node->getLiteral()),
			$node instanceof Newline => [$node->getType() === Newline::HARDBREAK ? new LineBreak() : new Text(' ')],
			$node instanceof CmInline\Code => [new Style(StyleName::Code, ...self::codeText($node->getLiteral()))],
			$node instanceof CmInline\Emphasis => [new Style(StyleName::Italic, ...$this->inlines($node))],
			$node instanceof CmInline\Strong => [new Style(StyleName::Strong, ...$this->inlines($node))],
			// Game links (itemref://, chatcmd://) are read like the raw HTML of one
			$node instanceof CmInline\Link => preg_match('/^https?:/i', $node->getUrl()) === 1
				? [new UrlLink($node->getUrl(), ...$this->inlines($node))]
				: $this->bbmlInlines($this->bbml($node)),
			// An https image is a web image (shown by HTML, a link elsewhere); any other one its alt text
			$node instanceof CmInline\Image => $this->image($node),
			$node instanceof Strikethrough => $this->inlines($node),
			default => $this->unsupportedInline($node),
		};
	}

	/** @return list<Node> */
	private function image(CmInline\Image $node): array {
		$alt = $this->inlines($node);
		$image = Image::fromSource($node->getUrl(), TextContent::of(...$alt));
		return $image?->isWeb() === true ? [$image] : $alt;
	}

	/** @return list<Node> */
	private function unsupportedInline(CmNode $node): array {
		$this->logger->warning('Markdown {class} is not supported, keeping its content', ['class' => $node::class]);
		return $this->inlines($node);
	}

	/**
	 * Text with its emojis as <emoji alt="">: shown where emojis can be shown, nothing elsewhere
	 *
	 * Marked code (from raw HTML) becomes <code> again.
	 *
	 * @return list<Node>
	 */
	private function text(string $text): array {
		$nodes = [];
		$mark = self::MARK . '[0-9]+' . self::MARK_END;
		foreach (preg_split("/({$mark}|" . self::EMOJI . ')/u', $text, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY) as $part) {
			$code = str_starts_with($part, self::MARK) ? ($this->codes[(int)trim($part, self::MARK . self::MARK_END)] ?? null) : null;
			if ($code !== null) {
				$nodes []= new Style(StyleName::Code, ...self::codeText($code));
			} elseif (preg_match('/^' . self::EMOJI . '$/u', $part) === 1) {
				$nodes []= new Emoji($part, '');
			} else {
				$nodes []= new Text($part);
			}
		}
		return $nodes;
	}

	/** Text in which marked code can only be text: a command, a link label */
	private function plain(string $text): string {
		return \Safe\preg_replace_callback(
			'/' . self::MARK . '(\d+)' . self::MARK_END . '/u',
			fn (array $match): string => $this->codes[(int)$match[1]] ?? '',
			$text
		);
	}

	/**
	 * A node from the BbmlImporter with the code and emojis in its text restored
	 *
	 * @return list<Node>
	 */
	private function restore(Node $node): array {
		if ($node instanceof Text) {
			return $this->text($node->text);
		}
		if ($node instanceof CommandLink) {
			return [new CommandLink(
				array_map(fn (Text|ItemLink $part): Text|ItemLink => $part instanceof Text ? new Text($this->plain($part->text)) : $part, $node->command),
				is_string($node->label) ? $this->plain($node->label) : $node->label,
				$node->via,
				$node->unavailable,
			)];
		}
		return [Tree::flatMapChildren($node, fn (Node $child): array => $this->restore($child))];
	}

	/** A Markdown node inside a group of raw HTML, written as BBML */
	private function bbml(CmNode $node): string {
		$children = fn (): string => implode('', array_map(fn (CmNode $n): string => $this->bbml($n), iterator_to_array($node->children(), false)));
		return match (true) {
			$node instanceof CmInline\HtmlInline => $node->getLiteral(),
			$node instanceof CmText => self::escape($node->getLiteral()),
			$node instanceof Newline => $node->getType() === Newline::HARDBREAK ? '<br>' : ' ',
			// BBML has no code: marked, and restored after the import
			$node instanceof CmInline\Code => self::MARK . (array_push($this->codes, $node->getLiteral()) - 1) . self::MARK_END,
			$node instanceof CmInline\Emphasis => '<i>' . $children() . '</i>',
			$node instanceof CmInline\Strong => '<highlight>' . $children() . '<end>',
			// commonmark encodes the URL of a link; a game link is sent as written
			$node instanceof CmInline\Link => '<a href="' . htmlspecialchars(rawurldecode($node->getUrl()), \ENT_QUOTES | \ENT_HTML5, 'UTF-8') . '">' . $children() . '</a>',
			default => $children(),
		};
	}

	/** How an HTML tag changes the nesting: an opening tag +1, a closing one -1, a void one 0 */
	private static function depth(string $tag): int {
		if (str_starts_with($tag, '</')) {
			return -1;
		}
		if (str_ends_with($tag, '/>') || preg_match('/^<([a-z0-9]+)/i', $tag, $match) !== 1 || !isset($match[1])) {
			return 0;
		}
		return in_array(strtolower($match[1]), self::VOID_TAGS, true) ? 0 : 1;
	}

	/** @return list<Node> */
	private function bbmlInlines(string $bbml): array {
		$nodes = [];
		foreach ($this->bbmlBlocks($bbml) as $block) {
			if ($block instanceof Paragraph || $block instanceof Fragment) {
				array_push($nodes, ...$block->children);
			} elseif ($block instanceof InlineNode) {
				$nodes []= $block;
			} else {
				$this->logger->warning('Raw HTML in a line of Markdown gave a {class}, dropped', ['class' => $block::class]);
			}
		}
		return $nodes;
	}

	/** @return list<Node> */
	private function bbmlBlocks(string $bbml): array {
		$importer = new BbmlImporter($this->logger, botName: $this->botName, symbol: $this->symbol, fidelity: Fidelity::Structured);
		$blocks = [];
		foreach ($importer->import($bbml)->body->children as $block) {
			array_push($blocks, ...$this->restore($block));
		}
		return $blocks;
	}

	private static function escape(string $text): string {
		return htmlspecialchars($text, \ENT_NOQUOTES | \ENT_HTML5, 'UTF-8');
	}

	/**
	 * @param list<Node> $nodes
	 *
	 * @return list<Node>
	 */
	private static function mergeText(array $nodes): array {
		$result = [];
		$text = null;
		foreach ($nodes as $node) {
			if ($node instanceof Text) {
				$text = ($text ?? '') . $node->text;
				continue;
			}
			if ($text !== null) {
				$result []= new Text($text);
				$text = null;
			}
			$result []= $node;
		}
		if ($text !== null) {
			$result []= new Text($text);
		}
		return $result;
	}

	/**
	 * The blocks, each "## Title" with the blocks up to the next # or ## heading as a section
	 *
	 * @return list<Node>
	 */
	private function sectioned(CmNode $markdown): array {
		$result = [];
		$title = null;
		$content = [];
		foreach ($markdown->children() as $child) {
			if ($child instanceof CmBlock\Heading && $child->getLevel() <= 2) {
				if ($title !== null) {
					$result []= new Section($title, true, ...$content);
				}
				$title = null;
				$content = [];
				if ($child->getLevel() === 2) {
					$title = new Heading(2, ...$this->inlines($child));
					continue;
				}
			}
			if ($title === null) {
				array_push($result, ...$this->block($child));
			} else {
				array_push($content, ...$this->block($child));
			}
		}
		if ($title !== null) {
			$result []= new Section($title, true, ...$content);
		}
		return $result;
	}
}
