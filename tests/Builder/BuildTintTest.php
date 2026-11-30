<?php declare(strict_types=1);

namespace AO\Markup\Tests\Builder;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\{Document, Window};
use AO\Markup\Export\{AomlExporter, AoXmlSerializer, DiscordExporter, HtmlExporter, PlainExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\Paginator;
use AO\Markup\Widget\WidgetRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** B::tint(): a default text colour for the body, and B::prepend() in front of it */
final class BuildTintTest extends TestCase {
	/** @return iterable<string,array{string,string}> */
	public static function provideTintedPrepend(): iterable {
		yield 'paragraph, each line coloured' => [
			"Hello\nline 2",
			"<font color=#FF0000>[Org]</font> Nady: <font color=#123456>Hello</font>\n<font color=#123456>line 2</font>",
		];
		yield 'inner styles and colours win' => [
			'Hi <strong>you</strong> <color value="#00FF00">g</color>',
			'<font color=#FF0000>[Org]</font> Nady: <font color=#123456>Hi <font color=#FFFFFF>you</font> <font color=#00FF00>g</font></font>',
		];
		yield 'pre, whitespace unchanged' => [
			"<pre>\n  a  b\n\n    c\n</pre>",
			"<font color=#FF0000>[Org]</font> Nady: <font color=#123456>  a  b</font>\n\n<font color=#123456>    c</font>",
		];
		yield 'heading keeps its colour' => [
			'<h2>Foo</h2>bar',
			"<font color=#FF0000>[Org]</font> Nady: <font color=#FCA712>Foo</font>\n\n<font color=#123456>bar</font>",
		];
		yield 'table: own paragraph, header cells keep their style' => [
			'<table><tr><th>H</th></tr><tr><td>a</td></tr></table>',
			"<font color=#FF0000>[Org]</font> Nady: \n\n<font color=#FFFFFF>H</font>\n<font color=#123456>a</font>",
		];
		yield 'lists and field names' => [
			'<ul><li>x</li></ul><dl><dt>k</dt><dd>v</dd></dl>',
			"<font color=#FF0000>[Org]</font> Nady: \n\n- <font color=#123456>x</font>\n\n<font color=#123456>k</font>: <font color=#FFFFFF>v</font>",
		];
	}

	#[DataProvider('provideTintedPrepend')]
	public function testTintedPrepend(string $aoxml, string $aoml): void {
		$document = B::prepend(B::tint(self::parse($aoxml), '#123456'), B::color('#FF0000', '[Org]'), ' Nady: ');
		$this->assertSame($aoml, (new AomlExporter())->export($document, self::context()));
	}

	public function testWindowsAreNotTinted(): void {
		$document = B::tint(self::parse('<popup window="w">p</popup><window id="w" title="W">inside</window>'), '123456');
		$this->assertSame(
			"<color value=\"#123456\"><popup window=\"w\">p</popup></color>\n\n<window id=\"w\" title=\"W\">\n\tinside\n</window>\n",
			(new AoXmlSerializer())->export($document, self::context())
		);
	}

	public function testInvalidColourChangesNothing(): void {
		$document = self::parse('a');
		$this->assertSame($document, B::tint($document, 'red'));
	}

	public function testHtmlHasNoLineBreakBetweenPrefixAndFirstLine(): void {
		$document = B::prepend(B::tint(self::parse("<pre>\n  a\n</pre>"), '#123456'), 'Nady: ');
		$this->assertSame(
			"<div class=\"aom-message\">\n<div class=\"aom-pre\">Nady: <span class=\"aom-color\" style=\"color:#123456\">  a</span></div>\n</div>",
			(new HtmlExporter())->export($document, self::context())
		);
		$document = B::prepend(B::tint(self::parse("one\n\ntwo"), '#123456'), 'Nady: ');
		$this->assertStringContainsString(
			'<p>Nady: <span class="aom-color" style="color:#123456">one</span></p>',
			(new HtmlExporter())->export($document, self::context())
		);
	}

	public function testDiscordAndPlainTextIgnoreTheColour(): void {
		$document = B::prepend(B::tint(self::parse('Hello <strong>you</strong>'), '#123456'), 'Nady: ');
		$this->assertSame([['content' => 'Nady: Hello **you**']], (new DiscordExporter())->toMessages($document, self::context()));
		$this->assertSame("Nady: Hello you\n", (new PlainExporter())->export($document, self::context()));
	}

	public function testPaginationKeepsTheColourOnEveryPage(): void {
		$lines = implode('', array_map(static fn (int $i): string => "Line {$i} with some text\n\n", range(1, 30)));
		$document = B::tint(self::parse("Message <popup window=\"w\">open</popup><window id=\"w\" title=\"W\">{$lines}</window>"), '#123456');
		$pages = (new Paginator())->paginate($document, new AomlExporter(), self::context(), 400);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$aoml = (new AomlExporter())->export($page, self::context());
			$this->assertStringStartsWith('<font color=#123456>Message <a href="text://', $aoml);
		}
	}

	public function testATintedParagraphIsStillSplitBetweenLines(): void {
		$lines = implode("\n", array_map(static fn (int $i): string => "Line {$i} with some text", range(1, 30)));
		// Tinted content in a window, as Nadybot's relays get it from other bots' messages
		$window = new Window('w', 'W', false, ...B::tint(self::parse($lines), '#123456')->body->children);
		$tinted = new Document(self::parse('<popup window="w">open</popup>')->body, ['w' => $window]);
		$pages = (new Paginator())->paginate($tinted, new AomlExporter(), self::context(), 400);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$this->assertStringContainsString('<font color=#123456>Line ', (new AomlExporter())->export($page, self::context()));
		}
	}

	private static function parse(string $aoxml): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse($aoxml);
	}

	private static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider([]));
	}
}
