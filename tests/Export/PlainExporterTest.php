<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Context\{ArrayPlaceholderProvider, DefaultTheme, DefaultTimeFormatter, RenderContext};
use AO\Markup\Export\{AnsiExporter, Exporter, PlainExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\AnsiNotation;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Cases the samples don't cover; the samples are in SamplesTest */
final class PlainExporterTest extends TestCase {
	private const TWO_WINDOWS = 'Body <popup window="a">A</popup><window id="a" title="TA">a1</window><window id="b" title="TB">b1</window>';

	/** @return iterable<string,array{string,string}> */
	public static function provideCases(): iterable {
		yield 'preformatted text keeps its spaces, right-aligned text is not aligned' => [
			"a<pre>\n  x  <strong>y</strong>\n\nz</pre><right>r</right>",
			"a\n\n  x  y\n\nz\n\nr\n",
		];
		yield 'a literal window has no title' => [
			"<popup window=\"w\">pop</popup><window id=\"w\" literal=\"true\"><pre>\n<color value=\"#FFFF00\">T</color>\n\n  x</pre></window>",
			"T\n\n  x\n",
		];
		yield 'a section without its own indent: the section in it still has its one' => [
			'<section title="A" indent="false"><section title="B">x<br>y</section></section>',
			"A\nB\n    x\n    y\n",
		];
		yield 'layout table with multi-line cell' => [
			'<table><tr><td>a</td><td>bb<br>c</td><td>d</td></tr><tr><td>long cell</td><td align="right">x</td><td>y</td></tr></table>',
			"a          bb  d\n           c\nlong cell   x  y\n",
		];
		yield 'colspan wider than its columns' => [
			'<table border><tr><th>A</th><th>B</th></tr><tr><td colspan="2">a long spanning cell</td></tr><tr><td>1</td><td>2</td></tr></table>',
			"A │ B\n──┼─────────────────\na long spanning cell\n1 │ 2\n",
		];
		yield 'centred cell' => [
			'<table><tr><td align="center">x</td><td>|</td></tr><tr><td>abcde</td><td>|</td></tr></table>',
			"  x    |\nabcde  |\n",
		];
		yield 'nested and numbered lists' => [
			'<ol start="9"><li>a<ul><li>b</li><li>c<br>d</li></ul></li><li>e</li></ol>',
			" 9. a\n    • b\n    • c\n      d\n10. e\n",
		];
		yield 'several values per field' => [
			'<dl><dt>Key</dt><dd>one</dd><dd>two<br>three</dd><dt>K2</dt></dl>',
			"Key: one\n     two\n     three\nK2:\n",
		];
		yield 'urls' => [
			'See <url href="https://x.org">X</url> and <url href="https://y.org">https://y.org</url>',
			"See X (https://x.org) and https://y.org\n",
		];
		yield 'commands' => [
			'<cmd show="tell" via="priv">a</cmd> <cmd show="tell" via="org">b</cmd> <cmd label="C">c</cmd> <char>Nady</char> <client>/assist Nady</client>',
			"/g Bot !a /o !b C Nady /assist Nady\n",
		];
		yield 'message with a window' => [
			'See <popup window="a">this</popup>.<window id="a" title="A">x<hr/><h1>H</h1></window>',
			"See this.\n\nA\n\nx\n\n" . str_repeat('─', 40) . "\n\nH\n",
		];
		yield 'a dropped page break continues the previous paragraph' => [
			'<keep>a</keep><pagebreak/><repeat>b</repeat>',
			"a\nb\n",
		];
		yield 'a page break between paragraphs joins them' => [
			'a<pagebreak/>b',
			"a\nb\n",
		];
		yield 'consecutive page breaks act as one' => [
			'a<pagebreak/><pagebreak/>b',
			"a\nb\n",
		];
		yield 'next to a heading, the page break just falls away' => [
			'a<pagebreak/><h2>H</h2>',
			"a\n\nH\n",
		];
		yield 'a black label keeps its width as spaces' => [
			'<black>[ON]</black> <cmd label="[OFF]">a</cmd> <black>[XYZ]</black>x',
			"     [OFF]      x\n",
		];
		yield 'an unavailable command keeps its width as spaces' => [
			'<cmd label="[ON]" unavailable="true"/> <cmd label="[OFF]">a</cmd> <cmd unavailable="true">b</cmd>x',
			"     [OFF]   x\n",
		];
		yield 'indent continues a paragraph only' => [
			"a\n\n<indent>b</indent>\n\n<indent>c</indent>",
			"a\n    b\n\n    c\n",
		];
		yield 'inline choice' => [
			'<choice command="x" inline><option value="1">One</option><option value="2" selected>Two</option></choice>',
			"One [Two]\n",
		];
		yield 'a line of only images is dropped with its line break' => [
			"Search: x\n\n<img src=\"rdb:1\"/><br/>Wing (QL 20)\n\n<img src=\"rdb:2\"/> <img src=\"rdb:3\"/><br/>Egg<br/><strong><img src=\"rdb:4\"/></strong>",
			"Search: x\n\nWing (QL 20)\n\nEgg\n",
		];
		yield 'a paragraph of only images disappears' => [
			"a\n\n<img src=\"rdb:1\"/>\n\nb",
			"a\n\nb\n",
		];
		yield 'an image in a line of text keeps the line' => [
			'<img src="rdb:1"/> a<br/><br/>b',
			" a\n\nb\n",
		];
		yield 'empty document' => ['', ''];
	}

	#[DataProvider('provideCases')]
	public function testPlain(string $input, string $expected): void {
		$this->assertSame($expected, self::export(new PlainExporter(), $input));
	}

	public function testAnsiRestoresTheEnclosingColour(): void {
		$this->assertSame(
			AnsiNotation::toEscapes("{#89D2E8}{#00DE42}a {#FF0000}b{/} c{/} {u}{#219CFF}!<cmd>{/}{/u}{/}\n"),
			self::export(new AnsiExporter(), '<green>a <red>b</red> c</green> <cmd>&lt;cmd&gt;</cmd>')
		);
	}

	public function testAnsiUrlsAreHyperlinks(): void {
		$this->assertSame(
			AnsiNotation::toEscapes("{#89D2E8}{link https://x.org}{u}{#219CFF}X{/}{/u}{/link}{/}\n"),
			self::export(new AnsiExporter(), '<url href="https://x.org">X</url>')
		);
	}

	public function testAnsiColoursCanBeDisabled(): void {
		$this->assertSame(
			AnsiNotation::toEscapes("a b c {u}!<cmd>{/u}\n"),
			self::export(new AnsiExporter(colors: false), '<green>a <red>b</red> c</green> <cmd>&lt;cmd&gt;</cmd>')
		);
	}

	public function testAnsiBlackBackgroundWrapsTheMessage(): void {
		$this->assertSame(
			"\e[40m" . AnsiNotation::toEscapes('{#89D2E8}{#00DE42}a {#FF0000}b{/} c{/}{/}', blackBackground: true) . "\e[0m\n",
			self::export(new AnsiExporter(blackBackground: true), '<green>a <red>b</red> c</green>')
		);
	}

	public function testAnsiColoursCanBeDisabledWithABlackBackground(): void {
		$this->assertSame(
			"\e[40ma b c \e[4m!<cmd>\e[24m\e[0m\n",
			self::export(new AnsiExporter(colors: false, blackBackground: true), '<green>a <red>b</red> c</green> <cmd>&lt;cmd&gt;</cmd>')
		);
	}

	public function testAnsiColorsTheWholeMessage(): void {
		$this->assertSame(
			AnsiNotation::toEscapes("{#89D2E8}plain {#FFFFFF}bold{/}{/}\n"),
			self::export(new AnsiExporter(), 'plain <strong>bold</strong>')
		);
	}

	public function testAnsiColorsTheBodyAndTheWindowOnce(): void {
		$this->assertSame(
			AnsiNotation::toEscapes("{#89D2E8}See {u}{#219CFF}this{/}{/u}.\n\n{#FFFF00}A{/}\n\nin window{/}\n"),
			self::export(new AnsiExporter(), 'See <popup window="a">this</popup>.<window id="a" title="A">in window</window>')
		);
	}

	public function testAnsiWindowLayoutIsOffByDefault(): void {
		$this->assertSame(
			"\e[40mBody \e[4mA\e[24m\n\nTA\n\na1\n\nTB\n\nb1\e[0m\n",
			self::export(new AnsiExporter(colors: false, blackBackground: true), self::TWO_WINDOWS)
		);
	}

	public function testAnsiWindowLayoutWithOneWindow(): void {
		$input = 'Body <popup window="a">A</popup><window id="a" title="TA">a1' . "\n\n" . 'a2</window>';
		$layout = ['windowSeparator' => true, 'windowIndent' => ' ', 'windowDivider' => '---', 'colors' => false];
		$this->assertSame(
			"Body \e[4mA\e[24m\n\n TA\n\n a1\n\n a2\n",
			self::export(new AnsiExporter(...$layout), $input),
			'no background: the separator is an empty line'
		);
		$this->assertSame(
			"\e[40mBody \e[4mA\e[24m\n\e[0m\n\e[40m TA\n\n a1\n\n a2\e[0m\n",
			self::export(new AnsiExporter(...$layout, blackBackground: true), $input),
			'the separator is printed without the black background'
		);
	}

	public function testAnsiWindowLayoutWithTwoWindows(): void {
		$this->assertSame(
			"\e[40mBody \e[4mA\e[24m\n\e[0m\n\e[40m TA\n\n a1\n---\n TB\n\n b1\e[0m\n",
			self::export(new AnsiExporter(colors: false, blackBackground: true, windowSeparator: true, windowIndent: ' ', windowDivider: '---'), self::TWO_WINDOWS)
		);
		$this->assertSame(
			"Body \e[4mA\e[24m\n\n  TA\n\n  a1\n\n  TB\n\n  b1\n",
			self::export(new AnsiExporter(colors: false, windowIndent: '  '), self::TWO_WINDOWS),
			'without a divider, windows are separated by an empty line'
		);
	}

	public function testAnsiSeparatorRestoresTheBackgroundAndTheColour(): void {
		$this->assertSame(
			"\e[40m" . AnsiNotation::toEscapes("{#89D2E8}See {u}{#219CFF}this{/}{/u}.\n", blackBackground: true)
				. "\e[0m\n\e[40m" . AnsiNotation::toEscapes("{#89D2E8} {#FFFF00}A{/}\n\n in window{/}", blackBackground: true) . "\e[0m\n",
			self::export(
				new AnsiExporter(blackBackground: true, windowSeparator: true, windowIndent: ' '),
				'See <popup window="a">this</popup>.<window id="a" title="A">in window</window>'
			)
		);
	}

	public function testAnsiSinglePopupIsIndentedWithoutSeparator(): void {
		$this->assertSame(
			"\e[40m TA\n\n a1\e[0m\n",
			self::export(
				new AnsiExporter(colors: false, blackBackground: true, windowSeparator: true, windowIndent: ' ', windowDivider: '---'),
				'<popup window="a">A</popup><window id="a" title="TA">a1</window>'
			)
		);
	}

	public function testAnsiStaysEmptyForAnEmptyDocument(): void {
		$this->assertSame('', self::export(new AnsiExporter(), ''));
	}

	public function testAnsiDefaultColorComesFromTheTheme(): void {
		$theme = new class () extends DefaultTheme {
			public function windowColor(): string {
				return '#00FF00';
			}
		};
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse('a');
		$context = new RenderContext(new ArrayPlaceholderProvider([]), theme: $theme);
		$this->assertSame(AnsiNotation::toEscapes("{#00FF00}a{/}\n"), (new AnsiExporter())->export($document, $context));
	}

	public function testAnsiBlackLabelsAreSpaces(): void {
		$this->assertSame(
			AnsiNotation::toEscapes("{#89D2E8}     {u}{#219CFF}[OFF]{/}{/u}{/}\n"),
			self::export(new AnsiExporter(), '<black>[ON]</black> <cmd label="[OFF]">a</cmd>')
		);
	}

	public function testBulletIsConfigurable(): void {
		$this->assertSame("- a\n", self::export(new PlainExporter(bullet: '-'), '<ul><li>a</li></ul>'));
	}

	public function testTimeWidgetsUseTheFallback(): void {
		$input = 'Until <datetime value="2026-11-26T18:02:00+01:00"/> (<date value="2026-11-26T17:02:00Z"/>,'
			. ' <time value="2026-11-26T17:02:00Z"/>), in <duration seconds="529200"/>.';
		$this->assertSame("Until 2026-11-26 17:02 (2026-11-26, 17:02), in 6 days 3 hrs.\n", self::export(new PlainExporter(), $input));

		$logger = TestLogger::create();
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($input);
		$context = new RenderContext(
			new ArrayPlaceholderProvider([]),
			logger: $logger,
			time: new DefaultTimeFormatter(new DateTimeZone('America/New_York'), 'm/d/Y h:i A', 'm/d/Y', 'h:i A'),
		);
		$this->assertSame(
			"Until 11/26/2026 12:02 PM (11/26/2026, 12:02 PM), in 6 days 3 hrs.\n",
			(new PlainExporter())->export($document, $context)
		);
		$this->assertSame([], $logger->records->all());
	}

	public function testMissingPlaceholdersAreLogged(): void {
		$logger = TestLogger::create();
		$this->assertSame("a  b\n", self::export(new PlainExporter(), 'a <var name="nope"/> b', $logger));
		$this->assertCount(1, $logger->records->all());
	}

	private static function export(Exporter $exporter, string $input, ?TestLogger $logger=null): string {
		$logger ??= TestLogger::create();
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($input);
		$context = new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Bot', 'symbol' => '!']), logger: $logger);
		return $exporter->export($document, $context);
	}
}
