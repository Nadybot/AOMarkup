<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use function Safe\preg_replace;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\TreeDump;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A field value that is not emphasised (<dd emphasised="false">): the exporters wrap no
 * emphasis around it, only the own styles of its children show. A mixed value can then keep
 * its own emphasis, e.g. the numbers of a range. unit, note and the numeric alignment are
 * unaffected by the flag; in plain text and ANSI the value shows the same as with emphasis
 */
final class FieldEmphasisTest extends TestCase {
	/** A mixed value with its own emphasis, next to an emphasised value of the default */
	private const DD_FIRST = '<dl dd-first="true">'
		. '<dt>Shiny</dt><dd emphasised="false"><strong><number width="4">10</number></strong>-'
		. '<strong><number width="4">20</number></strong> NP</dd>'
		. '<dt>Bright</dt><dd>5</dd></dl>';

	private const PLAIN = '<dl><dt>State</dt><dd emphasised="false">online</dd></dl>';

	private const CANONICAL_DD_FIRST = "<dl dd-first=\"true\">\n"
		. "\t<dt>Shiny</dt><dd emphasised=\"false\"><strong><number width=\"4\">10</number></strong>"
		. '-<strong><number width="4">20</number></strong> NP</dd>' . "\n"
		. "\t<dt>Bright</dt><dd>5</dd>\n</dl>\n";

	/** @return iterable<string,array{Exporter,string}> */
	public static function provideTargets(): iterable {
		// Values first, right-aligned; only the numbers keep their own emphasis,
		// the NP and the term are plain
		yield 'aoml' => [
			new AomlExporter(),
			"<font color=#FFFFFF><font color=#000000>00</font>10</font>-<font color=#FFFFFF><font color=#000000>00</font>20</font> NP Shiny\n"
				. '                 <font color=#FFFFFF>5</font> Bright',
		];
		yield 'bbml' => [
			new BbmlExporter(),
			"<highlight><black>00<end>10<end>-<highlight><black>00<end>20<end> NP Shiny\n"
				. '                 <highlight>5<end> Bright',
		];
	}

	#[DataProvider('provideTargets')]
	public function testValueStaysPlain(Exporter $exporter, string $expected): void {
		$this->assertSame($expected, $exporter->export(self::parse(self::DD_FIRST), self::context()));
	}

	public function testDiscordWrapsNoBoldAroundIt(): void {
		$this->assertSame(
			[['content' => "**10**-**20** NP Shiny\n**5** Bright"]],
			(new DiscordExporter())->toMessages(self::parse(self::DD_FIRST), self::context())
		);
	}

	public function testHtmlMarksItWithAomPlain(): void {
		$this->assertSame(
			"<div class=\"aom-message\">\n<dl class=\"aom-fields\">\n"
				. '<dt>State</dt><dd class="aom-plain">online</dd>' . "\n</dl>\n</div>",
			(new HtmlExporter())->export(self::parse(self::PLAIN), self::context())
		);
	}

	/** In plain text and ANSI the value shows the same as with emphasis */
	public function testTextTargetsAreUnchanged(): void {
		$this->assertSame(
			"  10-  20 NP Shiny\n           5 Bright\n",
			(new PlainExporter())->export(self::parse(self::DD_FIRST), self::context())
		);
		$ansi = (new AnsiExporter())->export(self::parse(self::DD_FIRST), self::context());
		$plain = preg_replace('/\e\[[0-9;]+m/', '', $ansi);
		$this->assertSame("  10-  20 NP Shiny\n           5 Bright\n", $plain);
	}

	public function testTintColoursThePlainValueLikeTheName(): void {
		$document = B::tint(B::document(
			B::dl(B::dt('State')->add(B::dd('online', emphasised: false), B::dd('5')))
		), '#FF0000');
		$this->assertSame(
			"<font color=#FF0000>State</font>: <font color=#FF0000>online</font>\n         <font color=#FFFFFF>5</font>",
			(new AomlExporter())->export($document, self::context())
		);
	}

	public function testEmphasisedTrueIsTheCanonicalFormForTheDefault(): void {
		$this->assertSame(
			"<dl>\n\t<dt>State</dt><dd>online</dd>\n</dl>\n",
			self::serialize(self::parse('<dl><dt>State</dt><dd emphasised="true">online</dd></dl>'))
		);
	}

	public function testTheBuilderGivesTheSameTree(): void {
		$built = B::document(B::dl(
			B::dt('Shiny')->add(
				B::dd(
					B::text(
						B::strong(B::number(10, width: 4)),
						'-',
						B::strong(B::number(20, width: 4)),
						' ',
						'NP'
					),
					emphasised: false,
				)
			),
			B::dt('Bright')->add(B::dd(5)),
		)->ddFirst());
		$this->assertSame(TreeDump::document(self::parse(self::CANONICAL_DD_FIRST)), TreeDump::document($built));
	}

	/** @return iterable<string,array{string,string,list<string>}> */
	public static function provideMistakes(): iterable {
		yield 'a false value that is not valid' => [
			'<dl><dt>A</dt><dd emphasised="1">online</dd></dl>',
			"<dl>\n\t<dt>A</dt><dd>online</dd>\n</dl>\n",
			['Attribute "emphasised" of <dd> must be true or false, not "1"'],
		];
	}

	/** @param list<string> $warnings */
	#[DataProvider('provideMistakes')]
	public function testMistakes(string $aoxml, string $expected, array $warnings): void {
		$logger = TestLogger::create();
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($aoxml);
		$this->assertSame($expected, self::serialize($document));
		$this->assertSame(
			array_map(static fn (string $w): string => "AoXML line 1: {$w}", $warnings),
			array_map(static fn ($r): string => (string)$r->message, $logger->records->all())
		);
	}

	private static function parse(string $aoxml): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins(), TestLogger::create()))->parse($aoxml);
	}

	private static function serialize(Document $document): string {
		return (new AoXmlSerializer())->export($document, self::context());
	}

	private static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider([]));
	}
}
