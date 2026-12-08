<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Node\{Emoji, Node, Style, StyleName, Text};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\{Paginator, Tree};
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** <error>, <success> (neutral, styled by the bot) and <emoji alt> */
final class ErrorSuccessEmojiTest extends TestCase {
	/** @return iterable<string,array{Exporter,string}> */
	public static function provideNeutral(): iterable {
		yield 'aoml' => [new AomlExporter(), 'No theme x. Theme changed.'];
		yield 'bbml' => [new BbmlExporter(), 'No theme x. Theme changed.'];
		yield 'plain' => [new PlainExporter(), "No theme x. Theme changed.\n"];
		yield 'ansi' => [new AnsiExporter(colors: false), "No theme x. Theme changed.\n"];
		yield 'html' => [new HtmlExporter(), '<div class="aom-message"><span class="aom-error">No theme x.</span> <span class="aom-success">Theme changed.</span></div>'];
	}

	#[DataProvider('provideNeutral')]
	public function testErrorAndSuccessShowTheirContent(Exporter $exporter, string $expected): void {
		$this->assertSame($expected, self::export($exporter, '<error>No theme x.</error> <success>Theme changed.</success>'));
	}

	public function testDiscordShowsTheContent(): void {
		$this->assertSame(
			[['content' => 'No theme x. Theme changed.']],
			(new DiscordExporter())->toMessages(self::parse('<error>No theme x.</error> <success>Theme changed.</success>'), self::context())
		);
	}

	public function testBuildersAndFormat(): void {
		$serialize = static fn (Document $d): string => (new AoXmlSerializer())->export($d, self::context());
		$this->assertSame(
			"<error>No theme <kbd>dark</kbd> found.</error>\n",
			$serialize(B::document(B::format('<error>No theme <kbd>{t}</kbd> found.</error>', t: 'dark')))
		);
		$this->assertSame(
			"<error>a</error> <success>b</success> <emoji alt=\"x\">✗</emoji>\n",
			$serialize(B::document(B::error('a'), ' ', B::success('b'), ' ', B::emoji('✗', 'x')))
		);
	}

	public function testFormatErrorAndFormatSuccess(): void {
		$serialize = static fn (Document $d): string => (new AoXmlSerializer())->export($d, self::context());
		$this->assertEquals(
			B::document(B::error(B::format('No theme <kbd>{t}</kbd> found.', t: 'x'))),
			B::document(B::formatError('No theme <kbd>{t}</kbd> found.', t: 'x'))
		);
		$this->assertSame(
			"<error>No theme <kbd>x</kbd> found.</error>\n",
			$serialize(B::document(B::formatError('No theme {t} found.', t: B::kbd('x'))))
		);
		$this->assertSame(
			"<error>No theme <kbd>a&lt;b&gt;</kbd> found.</error>\n",
			$serialize(B::document(B::formatError('No theme <kbd>{t}</kbd> found.', t: 'a<b>')))
		);
		$this->assertSame(
			"<success>Theme <strong>dark</strong> set.</success>\n",
			$serialize(B::document(B::formatSuccess('Theme <strong>{t}</strong> set.', t: 'dark')))
		);
	}

	public function testATransformerReplacesThem(): void {
		$document = self::parse('<error>No theme <kbd>x</kbd>.</error>');
		$styled = static function (Node $node) use (&$styled): Node {
			if ($node instanceof Style && $node->style === StyleName::Error) {
				return new Style(StyleName::Red, new Emoji('✗', '×'), new Text(' '), ...$node->children);
			}
			return Tree::mapChildren($node, $styled);
		};
		$document = Tree::mapDocument($document, $styled);
		$this->assertSame(
			"<font color=#FF0000>× No theme '<font color=#FFFFFF>x</font>'.</font>",
			(new AomlExporter())->export($document, self::context())
		);
	}

	/** @return iterable<string,array{string}> */
	public static function provideEmojis(): iterable {
		yield 'variation selector' => ["\u{2764}\u{FE0F}"];
		yield 'ZWJ sequence' => ["\u{1F469}\u{200D}\u{1F4BB}"];
		yield 'skin tone' => ["\u{1F44D}\u{1F3FD}"];
		yield 'flag' => ["\u{1F1E9}\u{1F1EA}"];
	}

	#[DataProvider('provideEmojis')]
	public function testEmojiPerTarget(string $emoji): void {
		$aoxml = "<red><emoji alt=\"[x]\">{$emoji}</emoji> text</red>";
		$this->assertSame('<font color=#FF0000>[x] text</font>', self::export(new AomlExporter(), $aoxml));
		$this->assertSame("<font color=#FF0000>{$emoji} text</font>", self::export(new AomlExporter(emoji: true), $aoxml));
		$this->assertSame('<red>[x] text<end>', self::export(new BbmlExporter(), $aoxml));
		$this->assertSame("{$emoji} text\n", self::export(new PlainExporter(), $aoxml));
		$this->assertSame("{$emoji} text\n", self::export(new AnsiExporter(colors: false), $aoxml));
		$this->assertSame(
			"<div class=\"aom-message\"><span class=\"aom-red\"><span class=\"aom-emoji\" role=\"img\" aria-label=\"[x]\">{$emoji}</span> text</span></div>",
			self::export(new HtmlExporter(), $aoxml)
		);
		$this->assertSame([['content' => "{$emoji} text"]], (new DiscordExporter())->toMessages(self::parse($aoxml), self::context()));
		$serialized = self::export(new AoXmlSerializer(), $aoxml);
		$this->assertSame("{$aoxml}\n", $serialized);
		$this->assertSame($serialized, self::export(new AoXmlSerializer(), $serialized));
	}

	public function testWhitespaceAroundTheEmojiGoesWithIt(): void {
		$aoxml = '<emoji alt="">🌈 </emoji><red>Hi!</red><emoji alt=""> 🌈</emoji> <strong>R</strong> won, <emoji alt="[x] ">❌ </emoji>lost';
		$this->assertSame("<font color=#FF0000>Hi!</font> <font color=#FFFFFF>R</font> won, [x] lost", self::export(new AomlExporter(), $aoxml));
		$this->assertSame('<red>Hi!<end> <highlight>R<end> won, [x] lost', self::export(new BbmlExporter(), $aoxml));
		$this->assertSame([['content' => '🌈 Hi! 🌈 **R** won, ❌ lost']], (new DiscordExporter())->toMessages(self::parse($aoxml), self::context()));
		$this->assertSame("🌈 Hi! 🌈 R won, ❌ lost\n", self::export(new PlainExporter(), $aoxml));
		$this->assertStringStartsWith(
			'<div class="aom-message"><span class="aom-emoji" role="img" aria-label="">🌈 </span><span class="aom-red">Hi!</span>',
			self::export(new HtmlExporter(), $aoxml)
		);
		$this->assertSame("{$aoxml}\n", self::export(new AoXmlSerializer(), $aoxml));
		$this->assertSame("<emoji alt=\"\"> 🌈 </emoji>\n", self::export(new AoXmlSerializer(), "<emoji alt=\"\">\n\t🌈\n</emoji>"), 'a run is one space');
	}

	public function testEmojiInADiscordCodeBlock(): void {
		$messages = (new DiscordExporter())->toMessages(
			self::parse('<table><tr><th>A</th></tr><tr><td><emoji alt="x">✅</emoji> ok</td></tr></table>'),
			self::context()
		);
		$this->assertStringContainsString('✅ ok', $messages[0]['content'] ?? '');
	}

	public function testPagesUseTheAltTextToo(): void {
		$lines = implode('', array_map(static fn (int $i): string => "<emoji alt=\"[ok]\">✅</emoji> Line {$i} with some text\n\n", range(1, 40)));
		$document = self::parse("<popup window=\"w\">T</popup><window id=\"w\" title=\"T\">{$lines}</window>");
		$pages = (new Paginator())->paginate($document, new AomlExporter(), self::context(), 800);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$aoml = (new AomlExporter())->export($page, self::context());
			$this->assertStringContainsString('[ok] Line', $aoml);
			$this->assertStringNotContainsString('✅', $aoml);
		}
	}

	public function testInvalidEmojis(): void {
		$logger = TestLogger::create();
		$parse = static fn (string $aoxml) => (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($aoxml);
		$serialize = static fn (Document $d): string => (new AoXmlSerializer())->export($d, self::context());
		$this->assertSame("<emoji alt=\"✅\">✅</emoji>\n", $serialize($parse('<emoji>✅</emoji>')), 'no alt: the emoji');
		$this->assertSame("ok\n", $serialize($parse('<emoji alt="ok"></emoji>')), 'no emoji: the alt text');
		$this->assertSame("ok\n", $serialize($parse('<emoji alt="ok"> </emoji>')), 'only whitespace: the alt text');
		$this->assertCount(3, $logger->records->all());
	}

	private static function parse(string $aoxml): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins(), TestLogger::create()))->parse($aoxml);
	}

	private static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Bot', 'symbol' => '!']));
	}

	private static function export(Exporter $exporter, string $aoxml): string {
		return $exporter->export(self::parse($aoxml), self::context());
	}
}
