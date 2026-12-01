<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Node\Quote;
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\Paginator;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <quote>: a set-off quote or sample, every line marked */
final class QuoteTest extends TestCase {
	private const SAMPLE = 'Before<quote><h1>Page header</h1><section title="Section">Some text</section></quote>After';

	public function testGameHasABarInFrontOfEveryLine(): void {
		$this->assertSame(
			"Before\n\n"
				. "<font color=#C3C3C3>|</font> <font color=#FFFF00>Page header</font>\n"
				. "<font color=#C3C3C3>|</font>\n"
				. "<font color=#C3C3C3>|</font> <font color=#FCA712>Section</font>\n"
				. "<font color=#C3C3C3>|</font>     Some text\n\n"
				. 'After',
			self::export(new AomlExporter(), self::SAMPLE)
		);
		$this->assertSame(
			"Before\n\n"
				. "<grey>|<end> <header>Page header<end>\n"
				. "<grey>|<end>\n"
				. "<grey>|<end> <header2>Section<end>\n"
				. "<grey>|<end> <tab>Some text\n\n"
				. 'After',
			self::export(new BbmlExporter(), self::SAMPLE)
		);
	}

	public function testText(): void {
		$this->assertSame(
			"Before\n\n| Page header\n|\n| Section\n|     Some text\n\nAfter\n",
			self::export(new PlainExporter(), self::SAMPLE)
		);
		$this->assertStringContainsString(
			"\e[38;2;195;195;195m|\e[38;2;137;210;232m Some text",
			self::export(new AnsiExporter(), '<quote>Some text</quote>')
		);
	}

	public function testAQuoteInAQuoteHasTwoBars(): void {
		$this->assertSame("| a\n|\n| | b\n", self::export(new PlainExporter(), '<quote>a<quote>b</quote></quote>'));
	}

	public function testDiscord(): void {
		$this->assertSame(
			[['content' => "Before\n\n> ## Page header\n> ### Section\n> Some text\n\nAfter"]],
			(new DiscordExporter())->toMessages(self::parse(self::SAMPLE), self::context())
		);
		$this->assertSame(
			[['content' => "> a\n> \n> b"]],
			(new DiscordExporter())->toMessages(self::parse('<quote>a<quote>b</quote></quote>'), self::context()),
			'Discord does not nest quotes'
		);
	}

	public function testHtml(): void {
		$this->assertStringContainsString(
			'<blockquote class="aom-quote">a</blockquote>',
			self::export(new HtmlExporter(), '<quote>a</quote>')
		);
	}

	public function testRoundTrip(): void {
		$aoxml = self::export(new AoXmlSerializer(), self::SAMPLE);
		$this->assertStringContainsString("<quote>\n\t<h1>Page header</h1>\n", $aoxml);
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
	}

	public function testBuilder(): void {
		$document = B::document(B::quote(B::h1('Title'), 'text'));
		$this->assertInstanceOf(Quote::class, $document->body->children[0] ?? null);
		$this->assertSame("| Title\n|\n| text\n", (new PlainExporter())->export($document, self::context()));
	}

	public function testPagesKeepTheBars(): void {
		$lines = implode('', array_map(static fn (int $i): string => "Line {$i} with some text\n\n", range(1, 40)));
		$document = self::parse("<popup window=\"w\">T</popup><window id=\"w\" title=\"T\"><quote>{$lines}</quote></window>");
		$pages = (new Paginator())->paginate($document, new AomlExporter(), self::context(), 800);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$this->assertInstanceOf(Quote::class, $page->windows['w']->children[0] ?? null);
			$this->assertStringContainsString('<font color=#C3C3C3>|</font> Line ', (new AomlExporter())->export($page, self::context()));
		}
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
