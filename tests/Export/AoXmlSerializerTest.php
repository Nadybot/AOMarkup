<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use function Safe\{file_get_contents, glob};

use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\AoXmlSerializer;
use AO\Markup\Node\{Fragment, Heading, LineBreak, Paragraph, Section, Text};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\TreeDump;
use AO\Markup\Widget\Builtin\Datetime;
use AO\Markup\Widget\{WidgetNode, WidgetRegistry};
use Beste\Psr\Log\TestLogger;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

final class AoXmlSerializerTest extends TestCase {
	/** @return iterable<string,array{string}> */
	public static function provideSamples(): iterable {
		foreach (glob(__DIR__ . '/../Samples/*/input.aoxml') as $file) {
			yield basename(dirname($file)) => [$file];
		}
	}

	/** The sample inputs are written in canonical form */
	#[DataProvider('provideSamples')]
	public function testSamplesAreCanonical(string $file): void {
		$input = file_get_contents($file);
		$this->assertSame($input, self::serialize(self::parse($input)));
	}

	/** @return iterable<string,array{string}> */
	public static function provideRoundTrips(): iterable {
		yield 'escapes' => ['a &lt;b&gt; &amp; "c" \'d\''];
		yield 'attribute escapes' => ['<url href="https://x.org/?a=1&amp;b=&quot;2&quot;">x</url>'];
		yield 'line breaks' => ["one\ntwo\n\nthree"];
		yield 'break at start and end' => ['<br>a<br>'];
		yield 'several breaks' => ["a<br><br>b\n<br>c"];
		yield 'breaks next to spaces' => ['a <br>b<br> c'];
		yield 'breaks in elements' => ['<i>a<br></i><br><strong><br>b</strong>'];
		yield 'breaks in cells' => ['<table><tr><td><br>x</td></tr></table><dl><dt>a<br></dt><dd><br></dd></dl>'];
		yield 'styles' => ['<strong>a <i>b</i></strong> <u>c</u> <match>d</match> <selected>e</selected> <syntax>f</syntax> <green>g</green> <header>h</header> <header2>i</header2>'];
		yield 'colour' => ['<color value="#ABCDEF">x</color>'];
		yield 'items' => ['<item id="1/2" ql="3">x</item> <item id="5" ql="1">y</item>'];
		yield 'nano and skill' => ['<nano id="12">n</nano> <skill id="51">s</skill>'];
		yield 'chars' => ['<char>Nady</char> <char name="Nady">she</char>'];
		yield 'commands' => ['<cmd>help</cmd> <cmd show="tell" via="priv">demo</cmd> <cmd label="Help" via="org">help x</cmd>'];
		yield 'client commands' => ['<client>/assist Nady</client> <client command="/macro a /assist a">M</client>'];
		yield 'waypoint' => ['<waypoint x="1" y="2" pf="585">Camp</waypoint>'];
		yield 'images' => ['<img src="rdb:123"/> <img src="tdb:GFX_X"/>'];
		yield 'placeholders' => ['<myname/> <myguild/> <symbol/> <var name="x"/>'];
		yield 'section' => ["<section title=\"A &quot;B&quot;\">\n\tx\n\n\t<section title=\"C\">y</section>\n</section>"];
		yield 'section without its own indent' => [
			"<section title=\"A\" indent=\"false\">\n\tx\n\n\t<section title=\"C\">y</section>\n</section>",
		];
		yield 'rich section titles' => [
			"<section>\n\t<h2>Overview <cmd>time</cmd> [R]</h2>\n\n\tx"
			. "\n\n\t<section><h3><strong>Nested</strong></h3>y</section>\n</section>",
		];
		yield 'field list' => ['<dl><dt>A</dt><dd unit="s">1</dd><dt><strong>B</strong></dt><dd>2</dd><dd>3</dd></dl>'];
		yield 'table' => ['<table border><tr><th align="right">H</th><th>I</th></tr><tr><td colspan="2">x<br>y</td></tr></table>'];
		yield 'layout table' => ['<table><tr><td>a</td><td><ul><li>b</li></ul></td></tr></table>'];
		yield 'lists' => ['<ol start="3"><li icon="rdb:1">a</li><li>b<ul><li>c</li></ul></li></ol>'];
		yield 'unavailable commands' => ['<cmd label="[ON]" unavailable="true"/> <cmd label="[OFF]" via="priv" unavailable="true">a</cmd>'];
		yield 'black labels' => ['<black>[ON]</black> [x <black>[OFF]</black> x] <color value="#000000">raw</color> <black>00</black>1'];
		yield 'blocks' => ['<h1>T</h1><h2>U</h2><hr/><center>c</center><keep>k</keep><repeat>r</repeat><pagebreak/><indent>i</indent>'];
		yield 'windows' => ['See <popup window="a"><strong>2</strong> bans</popup>.<window id="a" title="A">x<footer>Data by\nAuno</footer></window>'];
		yield 'empty window' => ['<window id="a" title="A"></window>'];
		yield 'preformatted' => ["<pre>\n  a  b\n\n\n<strong> x </strong>\t<black>00</black>1  \n</pre>"];
		yield 'preformatted with breaks at the edges' => ["<pre>\n\na<br>\n\n</pre>"];
		yield 'preformatted, nested' => ["<indent><pre>\n x\n<i>\ny </i>\n</pre>after</indent>"];
		yield 'right' => ['<right>r<pre>\n  r</pre></right>'];
		yield 'literal window' => ["<popup window=\"a\">x</popup><window id=\"a\" literal=\"true\"><pre>\n<color value=\"#FFFF00\">T</color>\n\n  y\n</pre></window>"];
		yield 'widgets' => ['<slider pos="73.5" min="10" left="L"/> x <unavailable/> <syntax>a <param>b</param></syntax>'];
		yield 'times' => ['Until <datetime value="2026-11-26T17:02:00Z"/> <date value="2026-11-26T18:02:00+01:00"/> <time value="2026-11-26T12:02:00-05:30"/>, in <duration seconds="529200"/>'];
		yield 'zero and negative duration' => ['<duration seconds="0"/> <duration seconds="-60"/>'];
		yield 'choice' => ['<choice command="settings save x" via="priv" inline><option value="0" selected>No</option><option value="1"><strong>Yes</strong></option></choice>'];
	}

	/** Parsing the canonical form gives the same tree, and the canonical form is stable */
	#[DataProvider('provideRoundTrips')]
	public function testRoundTrip(string $input): void {
		$logger = TestLogger::create();
		$document = self::parse($input, $logger);
		$this->assertSame([], array_map(static fn ($r): string => (string)$r->message, $logger->records->all()), 'The input itself must be valid');

		$canonical = self::serialize($document);
		$reparsed = self::parse($canonical, $logger);
		$this->assertSame(TreeDump::document($document), TreeDump::document($reparsed), "Canonical form:\n{$canonical}");
		$this->assertSame($canonical, self::serialize($reparsed));
		$this->assertSame([], array_map(static fn ($r): string => (string)$r->message, $logger->records->all()));
	}

	public function testCanonicalForm(): void {
		$this->assertSame(
			<<<'AOXML'
				<popup window="a">Open</popup>

				<window id="a" title="A">
					<table border="true">
						<tr><th align="right">H</th></tr>
						<tr>
							<td>
								one
								two
							</td>
						</tr>
					</table>

					<choice command="x">
						<option value="1" selected="true">One</option>
					</choice>
				</window>

				AOXML,
			self::serialize(self::parse(
				'<window id="a" title="A"><table border><tr><th align="right">H</th></tr>'
				. "<tr><td>one\ntwo</td></tr></table><choice command=\"x\"><option value=\"1\" selected>One</option></choice></window>"
				. '<popup window="a">Open</popup>'
			))
		);
	}

	public function testCanonicalTimes(): void {
		$this->assertSame(
			"<datetime value=\"2026-11-26T17:02:00Z\"/> <date value=\"2026-11-26T17:02:00Z\"/> <time value=\"2026-11-26T18:02:00+01:00\"/>\n",
			self::serialize(self::parse(
				'<datetime value="2026-11-26T17:02Z"/> <date value="2026-11-26T17:02:00+00:00"/> <time value="2026-11-26T18:02:00+0100"/>'
			))
		);
		$built = new Document(new Fragment(new Paragraph(
			new WidgetNode(new Datetime(new DateTimeImmutable('2026-07-01 12:00:00', new DateTimeZone('Europe/Berlin')))),
		)));
		$this->assertSame("<datetime value=\"2026-07-01T12:00:00+02:00\"/>\n", self::serialize($built));
	}

	public function testBuiltTree(): void {
		$document = new Document(new Fragment(new Paragraph(new Text('a < b'))));
		$this->assertSame("a &lt; b\n", self::serialize($document));
	}

	public function testSectionTitlesAreSerializedInCanonicalForm(): void {
		$logger = TestLogger::create();
		$this->assertSame(
			"<section title=\"S\">\n\tx\n</section>\n",
			self::serialize(self::parse('<section title="S">x</section>', $logger))
		);
		$this->assertSame([], array_map(static fn ($r): string => (string)$r->message, $logger->records->all()));
		// A title that is not a single text run goes into the leading <h2>, no attribute
		$this->assertSame(
			"<section>\n\t<h2>S <cmd>time</cmd></h2>\n\n\tx\n</section>\n",
			self::serialize(self::parse('<section><h2>S <cmd>time</cmd></h2>x</section>'))
		);
		$h = new Document(new Fragment(new Section(
			new Heading(2, new Text('S'), new LineBreak(), new Text('B')),
			true,
			new Paragraph(new Text('x')),
		)));
		$this->assertSame("<section>\n\t<h2>\n\t\tS\n\t\tB\n\t</h2>\n\n\tx\n</section>\n", self::serialize($h));
		// The text form with both title forms (a semantic error) round-trips: the attribute is
		// the title, the <h2> is a normal heading inside
		$this->assertSame(
			"<section title=\"A\">\n\t<h2>B</h2>\n\n\tx\n</section>\n",
			self::serialize(self::parse('<section title="A"><h2>B</h2>x</section>'))
		);
	}

	private static function parse(string $input, ?TestLogger $logger=null): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger ?? TestLogger::create()))->parse($input);
	}

	private static function serialize(Document $document): string {
		return (new AoXmlSerializer())->export($document, new RenderContext(new ArrayPlaceholderProvider([])));
	}
}
