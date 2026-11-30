<?php declare(strict_types=1);

namespace AO\Markup\Tests\Builder;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\{Document, Window};
use AO\Markup\Export\{AomlExporter, AoXmlSerializer, DiscordExporter, HtmlExporter};
use AO\Markup\Import\BbmlImporter;
use AO\Markup\Node\{Paragraph, PopupLink, Text};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\TreeDump;
use AO\Markup\Widget\WidgetRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** B::prepend(), B::append() and documents as content of B::document() */
final class BuildComposeTest extends TestCase {
	/** @return iterable<string,array{string,string}> */
	public static function providePrepend(): iterable {
		yield 'paragraph' => ["Hello <strong>you</strong>\nline 2", "[Org] Nady: Hello <font color=#FFFFFF>you</font>\nline 2"];
		yield 'pre, whitespace unchanged' => ["<pre>\n  a  b\n\n    c\n</pre>", "[Org] Nady:   a  b\n\n    c"];
		yield 'heading: a line in its colour' => ['<h2>Foo</h2>bar', "[Org] Nady: <font color=#FCA712>Foo</font>\n\nbar"];
		yield 'keep: its first block' => ['<keep>a</keep>', '[Org] Nady: a'];
		yield 'table: own paragraph' => [
			'<table><tr><td>a</td><td>b</td></tr></table>',
			"[Org] Nady:\n\na  b",
		];
		yield 'indent: own paragraph, directly before it' => ['<indent>x</indent>', "[Org] Nady:\n    x"];
		yield 'center: own paragraph' => ['<center>c</center>', "[Org] Nady:\n\n<center>c</center>"];
		yield 'empty document' => ['', '[Org] Nady:'];
	}

	#[DataProvider('providePrepend')]
	public function testPrepend(string $aoxml, string $aoml): void {
		$document = B::prepend(self::parse($aoxml), '[Org] Nady:', $aoxml === '' || str_contains($aoml, "Nady:\n") ? null : ' ');
		$this->assertSame($aoml, self::aoml($document));
	}

	public function testPrependToPreformattedInHtmlAndDiscord(): void {
		$document = B::prepend(self::parse("<pre>\n  a  b\n</pre>"), B::strong('[Org]'), ' ');
		$this->assertSame(
			"<div class=\"aom-message\">\n<div class=\"aom-pre\"><strong class=\"aom-strong\">[Org]</strong>   a  b</div>\n</div>",
			(new HtmlExporter())->export($document, self::context())
		);
		$this->assertSame([['content' => "**[Org]**\u{A0}\u{A0} a\u{A0} b"]], (new DiscordExporter())->toMessages($document, self::context()));
	}

	public function testPrependToHeadingInHtmlAndDiscord(): void {
		$document = B::prepend(self::parse('<h2>Foo</h2>'), 'Nady: ');
		$this->assertSame(
			'<div class="aom-message">Nady: <span class="aom-header2">Foo</span></div>',
			(new HtmlExporter())->export($document, self::context())
		);
		$this->assertSame([['content' => 'Nady: Foo']], (new DiscordExporter())->toMessages($document, self::context()));
	}

	public function testPrependAPopupLinkToADocumentWithWindow1(): void {
		$document = self::parse('See <popup window="window1">this</popup><window id="window1" title="Doc">d</window>');
		$char = B::window('Nady');
		$char->add('A character');
		$result = B::prepend($document, $char->link('Nady'), ': ');
		$this->assertSame(
			"<popup window=\"window2\">Nady</popup>: See <popup window=\"window1\">this</popup>\n\n"
			. "<window id=\"window2\" title=\"Nady\">\n\tA character\n</window>\n\n"
			. "<window id=\"window1\" title=\"Doc\">\n\td\n</window>\n",
			self::aoxml($result)
		);
	}

	public function testMergeRenamesCollidingWindowsAndFollowsTheLinks(): void {
		$own = self::parse(
			'Own <popup window="window1">one</popup> <popup window="window2">two</popup>'
			. '<window id="window1" title="One">1</window><window id="window2" title="Two">2</window>'
		);
		$foreign = (new BbmlImporter(literal: true))->import('From Tyr: <a href="text://<font color=#FFFF00>T</font>' . "\n\nx  y\">pop</a>");
		$merged = B::document($own, $foreign);
		$this->assertSame(['window1', 'window2', 'window3'], array_keys($merged->windows));
		$this->assertTrue($merged->windows['window3']->literal);
		$this->assertSame(
			"Own <popup window=\"window1\">one</popup> <popup window=\"window2\">two</popup>\n\n"
			. "From Tyr: <popup window=\"window3\">pop</popup>\n\n"
			. "<window id=\"window1\" title=\"One\">\n\t1\n</window>\n\n"
			. "<window id=\"window2\" title=\"Two\">\n\t2\n</window>\n\n"
			. "<window id=\"window3\" literal=\"true\">\n\t<pre>\n<color value=\"#FFFF00\">T</color>\n\nx  y\n\t</pre>\n</window>\n",
			self::aoxml($merged)
		);
	}

	public function testLinksInsideOtherWindowsFollowTheirWindow(): void {
		// Popups in windows are not shown as links, but the tree keeps them and they are renamed, too
		$first = new Document(windows: self::parse('<window id="window1" title="A">a</window>')->windows);
		$second = self::parse('<popup window="window1">x</popup><window id="window1" title="B">b</window><window id="window2" title="C">c</window>');
		$second = $second->withWindow(new Window('window2', 'C', false, new Paragraph(new PopupLink('window1', new Text('back')))));
		$merged = B::document($first, $second);
		$this->assertSame(['window1', 'window3', 'window2'], array_keys($merged->windows));
		$this->assertSame(
			"<popup window=\"window3\">x</popup>\n\n"
			. "<window id=\"window1\" title=\"A\">\n\ta\n</window>\n\n"
			. "<window id=\"window3\" title=\"B\">\n\tb\n</window>\n\n"
			. "<window id=\"window2\" title=\"C\">\n\t<popup window=\"window3\">back</popup>\n</window>\n",
			self::aoxml($merged)
		);
	}

	public function testMergedDocumentRoundTrip(): void {
		$foreign = (new BbmlImporter(literal: true))->import('<a href="text://<font color=#FFFF00>T</font>' . "\n\na  b\">Tyr</a>");
		$details = B::window('Details', 'window1');
		$details->add('Own content');
		$merged = B::append($foreign, ' ', $details->link('[details]'));
		$aoxml = self::aoxml($merged);
		$this->assertSame(
			// The foreign window1 comes first and keeps its id; the own window1 becomes window2
			"<popup window=\"window1\">Tyr</popup> <popup window=\"window2\">[details]</popup>\n\n"
			. "<window id=\"window1\" literal=\"true\">\n\t<pre>\n<color value=\"#FFFF00\">T</color>\n\na  b\n\t</pre>\n</window>\n\n"
			. "<window id=\"window2\" title=\"Details\">\n\tOwn content\n</window>\n",
			$aoxml
		);
		$this->assertSame(TreeDump::document($merged), TreeDump::document(self::parse($aoxml)));
	}

	public function testAppendToPreformattedAndToATable(): void {
		$this->assertSame("a  b [x]", self::aoml(B::append(self::parse("<pre>\na  b\n</pre>"), ' [x]')));
		$this->assertSame("a  b\n\n[x]", self::aoml(B::append(self::parse('<table><tr><td>a</td><td>b</td></tr></table>'), '[x]')));
	}

	public function testDocumentsInBlockBuilders(): void {
		$inner = self::parse('<popup window="window1">p</popup><window id="window1" title="W">w</window>');
		$document = B::document(B::section('S', $inner));
		$this->assertSame(
			"<section title=\"S\">\n\t<popup window=\"window1\">p</popup>\n</section>\n\n<window id=\"window1\" title=\"W\">\n\tw\n</window>\n",
			self::aoxml($document)
		);
	}

	private static function parse(string $aoxml): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse($aoxml);
	}

	private static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Bot', 'symbol' => '!']));
	}

	private static function aoml(Document $document): string {
		return (new AomlExporter())->export($document, self::context());
	}

	private static function aoxml(Document $document): string {
		return (new AoXmlSerializer())->export($document, self::context());
	}
}
