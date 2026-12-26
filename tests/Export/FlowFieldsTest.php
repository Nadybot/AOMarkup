<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\{Build as B, Document};
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Export\{AnsiExporter, AoXmlSerializer, AomlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Node\FieldList;
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\Paginator;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <dl flow="horizontal">: the key/value pairs next to each other, separated by four spaces */
final class FlowFieldsTest extends TestCase {
	private const TRICKLE = '<dl flow="horizontal"><dt>Shiny</dt><dd><item id="247115" ql="1">Thigh</item>'
		. ' <cmd label="[add]">add shiny 1</cmd></dd><dt>Bright</dt><dd>Waist</dd><dt>Faded</dt><dd>Feet</dd></dl>';

	public function testAomlJoinsThePairsOnOneLine(): void {
		$this->assertSame(
			"Shiny: <font color=#FFFFFF><a href='itemref://247115/247115/1'>Thigh</a>"
				. " <a href='chatcmd:///tell Bot !add shiny 1'>[add]</a></font>    Bright: <font color=#FFFFFF>Waist</font>"
				. '    Faded: <font color=#FFFFFF>Feet</font>',
			self::export(new AomlExporter(), self::TRICKLE)
		);
	}

	public function testPlainTextAndAnsiJoinThePairs(): void {
		$this->assertSame(
			"Shiny: Thigh [add]    Bright: Waist    Faded: Feet\n",
			self::export(new PlainExporter(), self::TRICKLE)
		);
		$this->assertSame(
			"Shiny: \e]8;;https://auno.org/ao/db.php?id=247115&ql=1\e\\\e[4mThigh\e[24m\e]8;;\e\\ \e[4m[add]\e[24m    Bright: Waist    Faded: Feet\n",
			self::export(new AnsiExporter(colors: false), self::TRICKLE)
		);
	}

	public function testNumericValuesAreNotPaddedOrAligned(): void {
		$this->assertSame("a: 1200    b: 20    c: 7\n", self::export(
			new PlainExporter(),
			'<dl flow="horizontal"><dt>a</dt><dd>1200</dd><dt>b</dt><dd>20</dd><dt>c</dt><dd>7</dd></dl>'
		));
	}

	public function testFurtherValuesEndTheLineAndPairsAfterThemStartANewOne(): void {
		$this->assertSame("Speed: slow\n12\nNext: x\n", self::export(
			new PlainExporter(),
			'<dl flow="horizontal"><dt>Speed</dt><dd>slow</dd><dd>12</dd><dt>Next</dt><dd>x</dd></dl>'
		));
	}

	public function testAnEmptyFieldIsAUnitOfItsOwn(): void {
		$this->assertSame(
			"Empty:    a: 1\n",
			self::export(new PlainExporter(), '<dl flow="horizontal"><dt>Empty</dt><dt>a</dt><dd>1</dd></dl>')
		);
	}

	public function testDdFirstFlipsTheOrderWithinAPair(): void {
		$this->assertSame("1.63 1h Blunt    12.50 1h Edged\n", self::export(
			new PlainExporter(),
			'<dl dd-first="true" flow="horizontal"><dt>1h Blunt</dt><dd>1.63</dd><dt>1h Edged</dt><dd>12.50</dd></dl>'
		));
	}

	public function testDiscordKeepsTheVerticalLayout(): void {
		$this->assertSame(
			[['content' => "a: **1**\nb: **2**"]],
			(new DiscordExporter())->toMessages(
				self::parse('<dl flow="horizontal"><dt>a</dt><dd>1</dd><dt>b</dt><dd>2</dd></dl>'),
				self::context()
			)
		);
	}

	public function testHtmlMarksTheListInsteadOfNumeric(): void {
		$this->assertStringContainsString(
			'<dl class="aom-fields aom-flow">',
			self::export(new HtmlExporter(), '<dl flow="horizontal"><dt>a</dt><dd>1</dd></dl>'),
			'never numeric-aligned, there is no column layout'
		);
	}

	public function testAnUnknownFlowValueIsAWarningAndRendersVertically(): void {
		$diagonal = '<dl flow="diagonal"><dt>a</dt><dd>1</dd></dl>';
		$this->assertSame(
			['AoXML line 1: Attribute "flow" of <dl> must be "horizontal" or "vertical", not "diagonal", using the default "vertical"'],
			self::warnings($diagonal),
			'also renders vertically: ' . self::export(new PlainExporter(), $diagonal)
		);
		$this->assertSame(
			['AoXML line 1: Attribute "flow" of <dl> needs a value, using the default "vertical"'],
			self::warnings('<dl flow><dt>a</dt><dd>1</dd></dl>')
		);
	}

	public function testRoundTripKeepsTheAttribute(): void {
		$aoxml = self::export(new AoXmlSerializer(), '<dl flow="horizontal"><dt>a</dt><dd>1</dd></dl>');
		$this->assertStringStartsWith("<dl flow=\"horizontal\">\n\t<dt>a</dt>", $aoxml);
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
		$this->assertStringStartsWith("<dl>\n", self::export(new AoXmlSerializer(), '<dl><dt>a</dt><dd>1</dd></dl>'));
	}

	public function testBuilderCarriesTheFlagAndThePaginatorKeepsIt(): void {
		$list = B::dl()->horizontal()->addField('a', '1')->build();
		$this->assertTrue($list->isHorizontal());
		$this->assertFalse(B::dl()->addField('a', '1')->build()->isHorizontal());
		$this->assertTrue($list->withFields(B::dt('b')->add(B::dd('2'))->field(new \AO\Markup\Builder\BuildContext()))->isHorizontal());

		$ddFirst = B::dl()->ddFirst()->horizontal()->addField(B::skill(101, '1h Blunt'), '1.63')->build();
		$this->assertTrue($ddFirst->isDdFirst());
		$this->assertTrue($ddFirst->isHorizontal());

		$fields = implode('', array_map(static fn (int $i): string => "<dt>Skill {$i}</dt><dd>{$i}</dd>", range(1, 60)));
		$document = self::parse("<popup window=\"w\">T</popup><window id=\"w\" title=\"T\"><dl flow=\"horizontal\">{$fields}</dl></window>");
		$pages = (new Paginator())->paginate($document, new AomlExporter(), self::context(), 1_500);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$list = $page->windows['w']->children[0] ?? null;
			$this->assertInstanceOf(FieldList::class, $list);
			$this->assertTrue($list->isHorizontal(), 'a split keeps flow="horizontal"');
		}
	}

	/** @return list<string> The parser warnings */
	private static function warnings(string $aoxml): array {
		$logger = TestLogger::create();
		(new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($aoxml);
		return array_map(static fn ($record): string => (string)$record->message, $logger->records->all());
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
