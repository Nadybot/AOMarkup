<?php declare(strict_types=1);

namespace AO\Markup\Tests\Import;

use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Export\{AomlExporter, AoXmlSerializer};
use AO\Markup\Import\{BbmlImporter, Fidelity};
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Import cases the samples don't cover; the samples are in SamplesTest::testImport() */
final class BbmlImporterTest extends TestCase {
	/** @return iterable<string,array{0:string,1:string,2:list<string>,3?:Fidelity}> */
	public static function provideCases(): iterable {
		yield 'colours stay colours, black padding is kept' => [
			'a <font color=#123456>b</font> <font color=#000000>00</font>1 <black>0</black>',
			"<pre>\na <color value=\"#123456\">b</color> <black>00</black>1 <black>0</black>\n</pre>\n",
			[],
		];
		yield 'structured: black padding is dropped' => [
			'a <font color=#123456>b</font> <font color=#000000>00</font>1 <black>0</black>',
			"a <color value=\"#123456\">b</color> 1\n",
			[],
			Fidelity::Structured,
		];
		yield 'a bracketed black label is an unavailable command' => [
			'<black>[ON]<end> <font color=#000000>[OFF]</font> x',
			"<cmd label=\"[ON]\" unavailable=\"true\"/> <cmd label=\"[OFF]\" unavailable=\"true\"/> x\n",
			[],
		];
		yield 'structured: a bracketed black label is an unavailable command, other black is padding' => [
			'<black>[ON]<end> <font color=#000000>[OFF]</font> <black>00<end>1 <black>[a][b]<end>2 <black>[ <highlight>x<end> ]<end>3',
			"<cmd label=\"[ON]\" unavailable=\"true\"/> <cmd label=\"[OFF]\" unavailable=\"true\"/> 1 2 3\n",
			[],
			Fidelity::Structured,
		];
		yield 'runs of spaces and tabs inside a line are kept' => [
			"a<tab><tab>b\nx  y",
			"<pre>\na        b\nx  y\n</pre>\n",
			[],
		];
		yield 'structured: runs of spaces and tabs collapse' => ["a<tab><tab>b\nx  y", "a b\nx y\n", [], Fidelity::Structured];
		yield 'leading spaces that are no indentation are kept' => ["  lead\nx", "<pre>\n  lead\nx\n</pre>\n", []];
		yield 'structured: leading spaces are dropped' => ["  lead\nx", "lead\nx\n", [], Fidelity::Structured];
		yield 'spaces at the end of a line are invisible' => ["trail  \nx", "trail\nx\n", []];
		yield 'several empty lines are kept' => ["a\n\n\n\nb", "<pre>\na\n\n\n\nb\n</pre>\n", []];
		yield 'structured: several empty lines are one' => ["a\n\n\n\nb", "a\n\nb\n", [], Fidelity::Structured];
		yield 'empty lines around the content are invisible' => ["\n\na  b\n\n", "<pre>\na  b\n</pre>\n", []];
		yield 'a heading line followed by its indented lines stays a styled line' => [
			"<header2>Foo<end>\n<tab>a\n<tab>b",
			"<header2>Foo</header2>\n\n<indent>\n\ta\n\tb\n</indent>\n",
			[],
		];
		yield 'a heading line followed by an empty line is a heading' => [
			"<header2>Foo<end>\n\n<tab>a",
			"<h2>Foo</h2>\n\n<indent>\n\ta\n</indent>\n",
			[],
		];
		yield 'a heading, several empty lines and an indented line' => [
			"<header2>Foo<end>\n\n\n\n<tab>Bar",
			"<pre>\n<header2>Foo</header2>\n\n\n\n    Bar\n</pre>\n",
			[],
		];
		yield 'right and center alignment' => [
			"<div align=right>r</div>\n<div align=\"center\">c</div>\n<div align=left>l</div>",
			"<right>\n\tr\n</right>\n\n<center>\n\tc\n</center>\n\nl\n",
			[],
		];
		yield 'aligned lines are kept exactly, too' => [
			"<div align=right>a  b</div>",
			"<right>\n\t<pre>\na  b\n\t</pre>\n</right>\n",
			[],
		];
		yield 'an unclosed black label is an unavailable command' => [
			'<black>[ON]<end>',
			"<cmd label=\"[ON]\" unavailable=\"true\"/>\n",
			[],
		];
		yield 'header colours inside a line stay colour styles' => [
			'Item: <header2>Foo<end> and <header>Bar<end>',
			"Item: <header2>Foo</header2> and <header>Bar</header>\n",
			[],
		];
		yield 'styles spanning lines' => [
			"<highlight>a\nb<end> c",
			"<strong>a</strong>\n<strong>b</strong> c\n",
			[],
		];
		yield 'structured: leading tabs indent, nested' => [
			"x\n<tab><tab>deep\n<tab>flat\n\n<tab>again",
			"x\n\n<indent>\n\t<indent>\n\t\tdeep\n\t</indent>\n\n\tflat\n\n\tagain\n</indent>\n",
			[],
			Fidelity::Structured,
		];
		yield 'leading tabs indent, if that looks the same' => [
			"x\n<tab>a\n<tab><tab>deep\n\n<tab>again",
			"x\n\n<indent>\n\ta\n\n\t<indent>\n\t\tdeep\n\t</indent>\n\n\tagain\n</indent>\n",
			[],
		];
		yield 'structured: four leading spaces are a tab' => [
			"x\n    y\n  z",
			"x\n\n<indent>\n\ty\n</indent>\n\nz\n",
			[],
			Fidelity::Structured,
		];
		yield 'four leading spaces are a tab' => ["x\n    y", "x\n\n<indent>\n\ty\n</indent>\n", []];
		yield 'links' => [
			"<a href='user://Nady'>Nady</a> <a href='user://Nady'>she</a> <a href='itemid://53019/123'>N</a>"
			. " <a href='chatcmd:///waypoint 10 20 585'>W</a> <a href='chatcmd:///start https://x.org'>X</a>"
			. " <a href='chatcmd:///g <myname> <symbol>join'>join</a> <a href='chatcmd:///o <symbol>online'><symbol>online</a>"
			. " <a href='chatcmd:///assist Nady'>/assist Nady</a> <a href='foo://bar'>F</a>",
			'<char>Nady</char> <char name="Nady">she</char> <nano id="123">N</nano> <waypoint x="10" y="20" pf="585">W</waypoint>'
			. ' <url href="https://x.org">X</url> <cmd label="join" via="priv">join</cmd> <cmd via="org">online</cmd>'
			. " <client>/assist Nady</client> F\n",
			['BBML: unknown link target "foo://bar", only the link text is kept'],
		];
		yield 'images' => [
			'<img src=rdb://123> <img src=tdb://id:GFX_GUI_X> <img src=nope>',
			"<img src=\"rdb:123\"/> <img src=\"tdb:GFX_GUI_X\"/>\n",
			['BBML: unknown image source "nope"'],
		];
		yield 'several popups, no nesting' => [
			"<a href=\"text://<header>A<end>\n\nx <a href=&quot;text://y&quot;>nested</a>\">A</a> and <a href=\"text://B content\">B</a>",
			"<popup window=\"window1\">A</popup> and <popup window=\"window2\">B</popup>\n\n"
			. "<window id=\"window1\" title=\"A\">\n\tx nested\n</window>\n\n<window id=\"window2\" title=\"B\">\n\tB content\n</window>\n",
			['BBML: popups inside popups are not supported, only the link text is kept'],
		];
		yield 'page breaks stay page breaks, also mid-line' => [
			'foo<pagebreak/>bar',
			"foo\n\n<pagebreak/>\n\nbar\n",
			[],
		];
		yield 'consecutive page breaks stay page breaks' => [
			"a\n<pagebreak/><pagebreak/>\nb",
			"a\n\n<pagebreak/>\n\n<pagebreak/>\n\nb\n",
			[],
		];
		yield 'a page break as the first token of a popup' => [
			'<a href="text://<pagebreak>foo">bar</a>',
			'<popup window="window1">bar</popup>' . "\n\n"
			. "<window id=\"window1\" title=\"bar\">\n\t<pagebreak/>\n\n\tfoo\n</window>\n",
			[],
		];
		yield 'a page break as the last token of a popup' => [
			'<a href="text://foo' . "\n" . '<pagebreak>">bar</a>',
			'<popup window="window1">bar</popup>' . "\n\n"
			. "<window id=\"window1\" title=\"bar\">\n\tfoo\n\n\t<pagebreak/>\n</window>\n",
			[],
		];
		yield 'a clicked old makeChatcmd() link sends &#39; as written' => [
			'bestql 1 1 300 10 <a href=&#39;itemref://270338/270339/0&#39;>Miy&#39;s Melee Armor Cloak</a>',
			"bestql 1 1 300 10 <item id=\"270338/270339\" ql=\"0\">Miy's Melee Armor Cloak</item>\n",
			[],
		];
		yield 'entity-quoted attribute values' => [
			"<a href=&#39;itemref://160656/160657/0&#39;>Turquoise Organic Combat Suit</a> "
				. '<a href=&quot;chatcmd:///tell <myname> help&quot;>help</a> <font color=&#39;#123456&#39;>c</font>',
			"<item id=\"160656/160657\" ql=\"0\">Turquoise Organic Combat Suit</item> <cmd label=\"help\">help</cmd> <color value=\"#123456\">c</color>\n",
			[],
		];
		yield 'a style spanning a page break' => [
			'<highlight>a<pagebreak>b<end>',
			"<strong>a</strong>\n\n<pagebreak/>\n\n<strong>b</strong>\n",
			[],
		];
		yield 'structured: center and broken markup' => [
			'<center>c1<br>c2</center>rest <end> </font> <blink>x</blink>',
			"<center>\n\tc1\n\tc2\n</center>\n\nrest x\n",
			['BBML: <end> without an opening tag', 'BBML: </font> without an opening tag', 'BBML: unknown tag <blink>'],
			Fidelity::Structured,
		];
	}

	/** @param list<string> $warnings */
	#[DataProvider('provideCases')]
	public function testImport(string $bbml, string $aoxml, array $warnings, Fidelity $fidelity=Fidelity::Exact): void {
		$logger = TestLogger::create();
		$this->assertSame($aoxml, self::serialize((new BbmlImporter($logger, fidelity: $fidelity))->import($bbml)));
		$this->assertSame($warnings, array_map(static fn ($r): string => (string)$r->message, $logger->records->all()));
	}

	/** @return iterable<string,array{string,string}> */
	public static function provideTables(): iterable {
		yield 'two rows' => ["a | b\nc | d", "<table border=\"true\">\n\t<tr><td>a</td><td>b</td></tr>\n\t<tr><td>c</td><td>d</td></tr>\n</table>\n"];
		yield 'header line and underline, numbers right-aligned' => [
			"Name     Value\n-----\nx | 1\ny | 22",
			"<table border=\"true\">\n\t<tr><th>Name</th><th align=\"right\">Value</th></tr>\n\t<tr><td>x</td><td>1</td></tr>\n\t<tr><td>y</td><td>22</td></tr>\n</table>\n",
		];
		yield 'underlined first row' => [
			"<u>A | B</u>\nx | y",
			"<table border=\"true\">\n\t<tr><th>A</th><th>B</th></tr>\n\t<tr><td>x</td><td>y</td></tr>\n</table>\n",
		];
		yield 'coloured separators, indented, without header' => [
			"<tab>a <highlight>|<end> 10\n<tab>b <highlight>|<end> 200\ntext",
			"<indent>\n\t<table border=\"true\">\n\t\t<tr><td>a</td><td align=\"right\">10</td></tr>\n\t\t<tr><td>b</td><td align=\"right\">200</td></tr>\n\t</table>\n</indent>\n\ntext\n",
		];
		yield 'separators at the edges' => ["| a | b |\n| c | d |", "<table border=\"true\">\n\t<tr><td>a</td><td>b</td></tr>\n\t<tr><td>c</td><td>d</td></tr>\n</table>\n"];
		yield 'shorter rows span the rest' => [
			"a | b | c\nd | e | f\ng | h",
			"<table border=\"true\">\n\t<tr><td>a</td><td>b</td><td>c</td></tr>\n\t<tr><td>d</td><td>e</td><td>f</td></tr>\n\t<tr><td>g</td><td colspan=\"2\">h</td></tr>\n</table>\n",
		];
		yield 'one line is no table' => ['only one | line', "only one | line\n"];
		yield 'only one row with the most columns' => ["a | b | c\nd | e", "a | b | c\nd | e\n"];
		yield 'bars are no separators' => ["bar ||||| x\nbar || y", "bar ||||| x\nbar || y\n"];
		yield 'a style around separators applies to every cell' => [
			"<highlight>a | <i>b | c</i><end>\nd | e | <font color=#FF0000>f</font>",
			"<table border=\"true\">\n"
				. "\t<tr><td><strong>a</strong></td><td><strong><i>b</i></strong></td><td><strong><i>c</i></strong></td></tr>\n"
				. "\t<tr><td>d</td><td>e</td><td><color value=\"#FF0000\">f</color></td></tr>\n"
				. "</table>\n",
		];
		yield 'rows must be consecutive' => ["a | b\nplain line\nc | d", "a | b\nplain line\nc | d\n"];
	}

	#[DataProvider('provideTables')]
	public function testTables(string $bbml, string $aoxml): void {
		$logger = TestLogger::create();
		$this->assertSame($aoxml, self::serialize((new BbmlImporter($logger, detectTables: true))->import($bbml)));
		$this->assertSame([], $logger->records->all());
	}

	/** @return iterable<string,array{string,string}> */
	public static function provideLists(): iterable {
		yield 'bullets' => ["Items:\n- one\n- two <highlight>2<end>\n- three", "Items:\n\n<ul>\n\t<li>one</li>\n\t<li>two <strong>2</strong></li>\n\t<li>three</li>\n</ul>\n"];
		yield 'the same bullet only' => ["* a\n* b\n- c", "<ul>\n\t<li>a</li>\n\t<li>b</li>\n</ul>\n\n- c\n"];
		yield 'numbers without gaps' => ["3. x\n4. y\n6. z", "<ol start=\"3\">\n\t<li>x</li>\n\t<li>y</li>\n</ol>\n\n6. z\n"];
		yield 'nested lists' => [
			"- a\n    - a1\n    - a2\n- b",
			"<ul>\n\t<li>\n\t\ta\n\n\t\t<ul>\n\t\t\t<li>a1</li>\n\t\t\t<li>a2</li>\n\t\t</ul>\n\t</li>\n\t<li>b</li>\n</ul>\n",
		];
		yield 'one line is no list' => ["- only one\ntext", "- only one\ntext\n"];
		yield 'a bullet needs a space' => ["-5 degrees\n-3 degrees", "-5 degrees\n-3 degrees\n"];
	}

	#[DataProvider('provideLists')]
	public function testLists(string $bbml, string $aoxml): void {
		$logger = TestLogger::create();
		$this->assertSame($aoxml, self::serialize((new BbmlImporter($logger, detectLists: true))->import($bbml)));
		$this->assertSame([], $logger->records->all());
	}

	public function testOurOwnAomlListsComeBack(): void {
		$aoml = "<a href=\"text://<font color=#89D2E8><font color=#FFFF00>T</font>\n\n- a\n- b\">T</a>";
		$this->assertStringContainsString("<ul>\n\t\t<li>a</li>\n\t\t<li>b</li>\n\t</ul>", self::serialize((new BbmlImporter(detectLists: true))->import($aoml)));
	}

	public function testTablesAreOnlyDetectedWhenAskedFor(): void {
		$this->assertSame("a | b\nc | d\n", self::serialize((new BbmlImporter())->import("a | b\nc | d")));
		$this->assertSame("- a\n- b\n", self::serialize((new BbmlImporter())->import("- a\n- b")));
	}

	public function testPlainAomlWithTheBotsName(): void {
		$aoml = '<a href="text://<font color=#89D2E8><font color=#FFFF00>Help</font>' . "\n\n"
			. "<a href='chatcmd:///tell Nadybot !aggdef 1.2'>/tell Nadybot !aggdef 1.2</a> <a href='chatcmd:///tell Nadybot !help'>!help</a>"
			. '">Help</a>';
		$this->assertSame(
			"<popup window=\"window1\">Help</popup>\n\n<window id=\"window1\" title=\"Help\">\n\t<cmd show=\"tell\">aggdef 1.2</cmd> <cmd>help</cmd>\n</window>\n",
			self::serialize((new BbmlImporter(botName: 'Nadybot', symbol: '!'))->import($aoml))
		);
		$this->assertStringContainsString('<client command="/tell Nadybot !help">!help</client>', self::serialize((new BbmlImporter())->import($aoml)));
	}

	/** Rendered BBML must look like Nadybot's Blob made it: same colours, line breaks and spaces */
	public function testLayoutLikeBlob(): void {
		$aoml = self::aoml((new BbmlImporter())->import("<a href=\"text://<header>T<end>\n\n<header2>Foo<end>\n\n\n\n<tab>Bar\">T</a>"));
		$this->assertSame("<a href=\"text://<font color=#89D2E8><font color=#FFFF00>T</font>\n\n<font color=#FCA712>Foo</font>\n\n\n\n    Bar\">T</a>", $aoml);
	}

	public function testLiteralPopupsComeBackAsTheyWere(): void {
		$bbml = "<a href=\"text://<font color=#FFFF00>T</font>\n\nx  y\n\n\n    z\">pop</a>";
		$document = (new BbmlImporter(literal: true))->import($bbml);
		$window = $document->getWindow('window1');
		$this->assertNotNull($window);
		$this->assertTrue($window->literal);
		$this->assertSame('', $window->title);
		$this->assertSame($bbml, self::aoml($document));
		$this->assertSame(
			"<popup window=\"window1\">pop</popup>\n\n<window id=\"window1\" literal=\"true\">\n\t<pre>\n"
			. "<color value=\"#FFFF00\">T</color>\n\nx  y\n\n\n    z\n\t</pre>\n</window>\n",
			self::serialize($document)
		);
	}

	public function testLiteralPopupsStillInterpretBbml(): void {
		$document = (new BbmlImporter(literal: true))->import(
			"<a href=\"text://<header>T<end>\n\n<permheader>H\n</permheader><highlight>x<end><tab><myname><pagebreak>y\">pop</a>"
		);
		$this->assertSame(
			"<popup window=\"window1\">pop</popup>\n\n<window id=\"window1\" literal=\"true\">\n\t<pre>\n"
			. "<header>T</header>\n\nH\n<strong>x</strong>    <myname/>y\n\t</pre>\n</window>\n",
			self::serialize($document)
		);
	}

	public function testTheSamePopupWithoutLiteralHasATitle(): void {
		$document = (new BbmlImporter())->import("<a href=\"text://<font color=#FFFF00>T</font>\n\nx  y\n\n\n    z\">T</a>");
		$window = $document->getWindow('window1');
		$this->assertNotNull($window);
		$this->assertFalse($window->literal);
		$this->assertSame('T', $window->title);
		$this->assertSame(
			"<a href=\"text://<font color=#89D2E8><font color=#FFFF00>T</font>\n\nx  y\n\n\n    z\">T</a>",
			self::aoml($document)
		);
	}

	public function testOnlyThePopupsOfALiteralImportAreLiteral(): void {
		$this->assertSame(
			"<pre>\na  b <popup window=\"window1\">x</popup>\n</pre>\n\n<window id=\"window1\" literal=\"true\">\n\t<pre>\nc\n\t</pre>\n</window>\n",
			self::serialize((new BbmlImporter(literal: true))->import('a  b <a href="text://c">x</a>'))
		);
	}

	private static function aoml(\AO\Markup\Document $document): string {
		return (new AomlExporter())->export($document, new RenderContext(new ArrayPlaceholderProvider([])));
	}

	private static function serialize(\AO\Markup\Document $document): string {
		return (new AoXmlSerializer())->export($document, new RenderContext(new ArrayPlaceholderProvider([])));
	}
}
