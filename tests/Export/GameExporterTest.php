<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\{Document, Window};
use AO\Markup\Export\{AomlExporter, AoXmlSerializer, BbmlExporter, Exporter};
use AO\Markup\Import\BbmlImporter;
use AO\Markup\Metric\MonospaceMetric;
use AO\Markup\Node\{Footer, Fragment, Paragraph, PopupLink, Text};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** AOML and BBML cases the samples don't cover; the samples are in SamplesTest */
final class GameExporterTest extends TestCase {
	/** @return iterable<string,array{string,string}> */
	public static function provideAoml(): iterable {
		yield 'quotes only escaped inside popups' => [
			'A "q" &amp; &lt;x&gt; <popup window="w">open "it"</popup>.<window id="w" title="T &quot;1&quot;">say "hi"</window>',
			"A \"q\" &amp; &lt;x&gt; <a href=\"text://<font color=#89D2E8><font color=#FFFF00>T &quot;1&quot;</font>\n\n"
			. 'say &quot;hi&quot;">open "it"</a>.',
		];
		yield 'links' => [
			'<nano id="5">N</nano> <char>Nady</char> <waypoint x="1" y="2" pf="585">W</waypoint> <client>/assist Nady</client>',
			"<a href='itemid://53019/5'>N</a> <a href='user://Nady'>Nady</a> <a href='chatcmd:///waypoint 1 2 585'>W</a>"
			. " <a href='chatcmd:///assist Nady'>/assist Nady</a>",
		];
		yield 'commands' => [
			'<cmd label="x">o&apos;neil</cmd> <cmd via="priv">a</cmd> <cmd via="org" show="tell">b</cmd>',
			"<a href='chatcmd:///tell Bot !o&#39;neil'>x</a> <a href='chatcmd:///g Bot !a'>!a</a>"
			. " <a href='chatcmd:///o !b'>/o !b</a>",
		];
		yield 'bot commands are escaped like typed text' => [
			'<cmd label="select">settings save error_format &lt;red&gt;{message}&lt;/red&gt;</cmd>'
			. ' <cmd label="x" via="priv">say a &amp; &quot;b&quot;</cmd> <cmd via="org">say &lt;b&gt;</cmd>',
			"<a href='chatcmd:///tell Bot !settings save error_format &lt;red&gt;{message}&lt;/red&gt;'>select</a>"
			. " <a href='chatcmd:///g Bot !say a &amp; &quot;b&quot;'>x</a> <a href='chatcmd:///o !say &lt;b&gt;'>!say &lt;b&gt;</a>",
		];
		yield 'choice options are bot commands' => [
			'<choice command="settings save f"><option value="&lt;red&gt;x&lt;/red&gt;">red</option></choice>',
			"<font color=#FFFFFF>red</font> [<a href='chatcmd:///tell Bot !settings save f &lt;red&gt;x&lt;/red&gt;'>select</a>]",
		];
		yield 'client commands are not escaped' => [
			'<client>/say &lt;b&gt;</client> <url href="https://x.org/?a=&lt;b&gt;">X</url>',
			"<a href='chatcmd:///say <b>'>/say &lt;b&gt;</a> <a href='chatcmd:///start https://x.org/?a=<b>'>X</a>",
		];
		yield 'urls keep their query' => [
			'<url href="https://x.org/?a=1&amp;b=2">X</url>',
			"<a href='chatcmd:///start https://x.org/?a=1&b=2'>X</a>",
		];
		yield 'images' => [
			'<img src="rdb:12"/> <img src="tdb:GFX_X"/>',
			'<img src=rdb://12> <img src=tdb://id:GFX_X>',
		];
		yield 'left-aligned numbers get the zeros behind' => [
			'<table><tr><td>1</td><td>abc</td></tr><tr><td>100</td><td>d</td></tr></table>',
			"1<font color=#000000>00</font>  abc\n100  d",
		];
		yield 'preformatted text as it is, right alignment' => [
			"a<pre>\n  x  <strong>y</strong>\n\nz</pre><right>r</right>",
			"a\n\n  x  <font color=#FFFFFF>y</font>\n\nz\n\n<div align=right>r</div>",
		];
		yield 'a literal window has neither title nor window colour' => [
			"<popup window=\"w\">pop</popup><window id=\"w\" literal=\"true\"><pre>\n<color value=\"#FFFF00\">T</color>\n\n  x</pre></window>",
			"<a href=\"text://<font color=#FFFF00>T</font>\n\n  x\">pop</a>",
		];
		yield 'a page break between preformatted blocks joins them' => [
			"<pre>\na  1</pre><pagebreak/><pre>\nb  2</pre><pagebreak/>c",
			"a  1\nb  2\nc",
		];
		yield 'lists, rule and centre' => [
			'<ol><li>a</li><li>b<br>c</li></ol><hr/><center>x</center>',
			"1. a\n2. b\n    c\n\n<img src=tdb://id:GFX_GUI_FRIENDLIST_SPLITTER>\n\n<center>x</center>",
		];
		yield 'an icon is the bullet (48 px wide), a bullet character is escaped' => [
			'<ul><li icon="rdb:296405"><item id="206062" ql="1">Permafrost</item></li><li icon="rdb:12">a<br>b</li><li icon="rdb:13"></li></ul>',
			"<img src=rdb://296405> <a href='itemref://206062/206062/1'>Permafrost</a>\n<img src=rdb://12> a\n           b\n<img src=rdb://13>",
		];
		yield 'entries separated by page breaks stay on their own lines' => [
			'<popup window="w">T</popup><window id="w" title="T"><cmd label="C1">a</cmd>1<pagebreak/><cmd label="C2">b</cmd>2<pagebreak/><cmd label="C3">c</cmd>3</window>',
			"<a href=\"text://<font color=#89D2E8><font color=#FFFF00>T</font>\n\n"
			. "<a href='chatcmd:///tell Bot !a'>C1</a>1\n"
			. "<a href='chatcmd:///tell Bot !b'>C2</a>2\n"
			. "<a href='chatcmd:///tell Bot !c'>C3</a>3\">T</a>",
		];
		yield 'a popup link inside a window is just text' => [
			'<popup window="a">A</popup><window id="a" title="A">x</window><window id="b" title="B"><popup window="a">A</popup></window>',
			"<a href=\"text://<font color=#89D2E8><font color=#FFFF00>A</font>\n\nx\">A</a>",
		];
	}

	#[DataProvider('provideAoml')]
	public function testAoml(string $input, string $expected): void {
		$this->assertSame($expected, self::export(new AomlExporter(), $input));
	}

	public function testBbmlEscapesBotCommands(): void {
		$this->assertSame(
			"<a href='chatcmd:///tell Bot !settings save f &lt;red&gt;x&lt;/red&gt;'>select</a>",
			self::export(new BbmlExporter(), '<cmd label="select">settings save f &lt;red&gt;x&lt;/red&gt;</cmd>')
		);
	}

	/** The importer decodes the href, so an escaped bot command comes back raw */
	public function testEscapedBotCommandsImportBack(): void {
		$input = '<cmd label="select">settings save f &lt;red&gt;x&lt;/red&gt; &amp; it&apos;s &quot;q&quot;</cmd>';
		$aoml = self::export(new AomlExporter(), $input);
		$document = (new BbmlImporter(TestLogger::create(), botName: 'Bot', symbol: '!'))->import($aoml);
		$this->assertSame(
			"<cmd label=\"select\">settings save f &lt;red&gt;x&lt;/red&gt; &amp; it's \"q\"</cmd>\n",
			(new AoXmlSerializer())->export($document, new RenderContext(new ArrayPlaceholderProvider([])))
		);
	}

	public function testBbmlListIcons(): void {
		$this->assertSame(
			"<img src=rdb://12> a\n           b",
			self::export(new BbmlExporter(), '<ul><li icon="rdb:12">a<br>b</li></ul>')
		);
	}

	public function testBulletCharactersAreEscaped(): void {
		$this->assertSame(
			"&lt; a\n   b",
			self::export(new AomlExporter(bullet: '<'), '<ul><li>a<br>b</li></ul>')
		);
	}

	public function testAValueOfOneColourIsNotEmphasised(): void {
		$input = '<dl><dt>Status</dt><dd><off>Offline</off></dd><dt>AI</dt><dd> <green>0</green> </dd>'
			. '<dt>Hex</dt><dd><color value="#123456">x</color></dd><dt>Mixed</dt><dd><off>a</off> b</dd>'
			. '<dt>Match</dt><dd><match>m</match></dd><dt>U</dt><dd><u>u</u></dd></dl>';
		$this->assertSame(
			"Status: <off>Offline<end>\nAI:       <green>0<end>\nHex:    <font color=#123456>x</font>\n"
			. "Mixed:  <highlight><off>a<end> b<end>\nMatch:  <highlight><red>[<end>m<red>]<end><end>\nU:       <highlight><u>u</u><end>",
			self::export(new BbmlExporter(), $input)
		);
		$this->assertStringStartsWith(
			'Status: <font color=#FF6666>Offline</font>',
			self::export(new AomlExporter(), $input)
		);
	}

	public function testBbmlIndentsWithTabs(): void {
		// A section in a section has no header2-tagged title: BBML has no level-3 style, it gets highlight
		$this->assertSame(
			"<header2>A<end>\n<tab><highlight>B<end>\n<tab><tab>x\n<tab><tab>y",
			self::export(new BbmlExporter(), '<section title="A"><section title="B">x<br>y</section></section>')
		);
	}

	public function testSectionWithoutItsOwnIndent(): void {
		// indent="false" leaves out only this section's own level: the content of the section
		// in it still gets the one level of it
		$this->assertSame(
			'<font color=#FCA712>A</font>'
			. "\n<font color=#FFFFFF>B</font>"
			. "\n    x\n    y",
			self::export(new AomlExporter(), '<section title="A" indent="false"><section title="B">x<br>y</section></section>')
		);
		$this->assertSame(
			"<header2>A<end>\n<highlight>B<end>\n<tab>x\n<tab>y",
			self::export(new BbmlExporter(), '<section title="A" indent="false"><section title="B">x<br>y</section></section>')
		);
	}

	public function testBbmlKeepsStyleNames(): void {
		$this->assertSame(
			'<highlight>a<end> <on>b<end> <red>[<end>c<red>]<end> <font color=#123456>d</font> <u>e</u>',
			self::export(new BbmlExporter(), '<strong>a</strong> <on>b</on> <match>c</match> <color value="#123456">d</color> <u>e</u>')
		);
	}

	public function testBbmlMergesAroundPageBreaks(): void {
		$this->assertSame(
			"<a href=\"text://<font color=#89D2E8><header>T<end>\n\n"
			. "<a href='chatcmd:///tell Bot !a'>C1</a>1\n"
			. "<a href='chatcmd:///tell Bot !b'>C2</a>2\n"
			. "<a href='chatcmd:///tell Bot !c'>C3</a>3\">T</a>",
			self::export(
				new BbmlExporter(),
				'<popup window="w">T</popup><window id="w" title="T"><cmd label="C1">a</cmd>1<pagebreak/><cmd label="C2">b</cmd>2<pagebreak/><cmd label="C3">c</cmd>3</window>'
			)
		);
	}

	public function testBbmlKeepsBlackLabels(): void {
		$this->assertSame(
			"<header2>A<end>\n\n<black>[ON]<end> <a href='chatcmd:///tell Bot !config a'>[OFF]</a>",
			self::export(
				new BbmlExporter(),
				'<h2>A</h2><black>[ON]</black> <cmd label="[OFF]">config a</cmd>'
			)
		);
		$this->assertSame(
			"<font color=#FCA712>A</font>\n\n<font color=#000000>[ON]</font> <a href='chatcmd:///tell Bot !config a'>[OFF]</a>",
			self::export(
				new AomlExporter(),
				'<h2>A</h2><black>[ON]</black> <cmd label="[OFF]">config a</cmd>'
			)
		);
	}

	public function testUnavailableCommandsAreBlackText(): void {
		$input = '<cmd label="[ON]" unavailable="true"/> <cmd label="[ON]" unavailable="true">config a on</cmd> <cmd label="[OFF]">config a off</cmd>';
		$this->assertSame(
			"<black>[ON]<end> <black>[ON]<end> <a href='chatcmd:///tell Bot !config a off'>[OFF]</a>",
			self::export(new BbmlExporter(), $input)
		);
		$this->assertSame(
			"<font color=#000000>[ON]</font> <font color=#000000>[ON]</font> <a href='chatcmd:///tell Bot !config a off'>[OFF]</a>",
			self::export(new AomlExporter(), $input)
		);
	}

	public function testTheMetricCanBeReplaced(): void {
		$this->assertSame(
			"A:   <font color=#FFFFFF>1</font>\nBcd: <font color=#FFFFFF>2</font>",
			self::export(new AomlExporter(metric: new MonospaceMetric()), '<dl><dt>A</dt><dd>1</dd><dt>Bcd</dt><dd>2</dd></dl>')
		);
	}

	public function testFooterParagraphsAreItalic(): void {
		// A footer built in code may hold paragraphs instead of inline content: every line of it
		// is in italics, without wrapping a block in an inline style
		$document = new Document(
			new Fragment(new PopupLink('w', new Text('open'))),
			['w' => new Window('w', 'T', false, new Paragraph(new Text('x')), new Footer(new Paragraph(new Text('a')), new Paragraph(new Text('b'))))],
		);
		$output = (new AomlExporter())->export($document, new RenderContext(new ArrayPlaceholderProvider([])));
		$this->assertStringContainsString("x\n\n<i>a</i>\n\n<i>b</i>", $output);
	}

	private static function export(Exporter $exporter, string $input): string {
		$logger = TestLogger::create();
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($input);
		$context = new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Bot', 'symbol' => '!']), logger: $logger);
		return $exporter->export($document, $context);
	}
}
