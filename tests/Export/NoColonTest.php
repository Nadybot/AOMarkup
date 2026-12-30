<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\{Build as B, Document};
use AO\Markup\Builder\BuildContext;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Export\{AnsiExporter, AoXmlSerializer, AomlExporter, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Node\FieldList;
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\Paginator;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <dl colon="false">: the terms without a colon, everything else as before */
final class NoColonTest extends TestCase {
	private const RECIPE = '<dl colon="false"><dt>Electrical Engineering</dt><dd>425</dd>'
		. '<dt>Mechanical Engineering</dt><dd note="(5 × the QL of the target)">1000</dd></dl>';

	public function testPlainTextAndAnsiLeaveOutOnlyTheColon(): void {
		$this->assertSame(
			"Electrical Engineering   425\n"
				. "Mechanical Engineering  1000 (5 × the QL of the target)\n",
			self::export(new PlainExporter(), self::RECIPE)
		);
		$this->assertSame(
			"Electrical Engineering   425\n"
				. "Mechanical Engineering  1000 \e[3m(5 × the QL of the target)\e[23m\n",
			self::export(new AnsiExporter(colors: false), self::RECIPE)
		);
	}

	public function testAomlAndBbmlKeepTheBlackZerosAndATwoSpaceGap(): void {
		$this->assertSame(
			"Electrical Engineering    <font color=#000000>0</font><font color=#FFFFFF>425</font>\n"
				. 'Mechanical Engineering  <font color=#FFFFFF>1000</font> <i>(5 × the QL of the target)</i>',
			self::export(new AomlExporter(), self::RECIPE)
		);
		$this->assertSame(
			"Electrical Engineering    <black>0<end><highlight>425<end>\n"
				. 'Mechanical Engineering  <highlight>1000<end> <i>(5 × the QL of the target)</i>',
			self::export(new BbmlExporter(), self::RECIPE)
		);
	}

	public function testTheGapIsTwoSpacesInsteadOfColonAndSpace(): void {
		$this->assertSame("ab  1\nc   2\n", self::export(new PlainExporter(), '<dl colon="false"><dt>ab</dt><dd>1</dd><dt>c</dt><dd>2</dd></dl>'));
		$this->assertSame("ab: 1\nc:  2\n", self::export(new PlainExporter(), '<dl><dt>ab</dt><dd>1</dd><dt>c</dt><dd>2</dd></dl>'));
		$this->assertSame("Empty\na      1\n", self::export(new PlainExporter(), '<dl colon="false"><dt>Empty</dt><dt>a</dt><dd>1</dd></dl>'));
	}

	public function testDiscordShowsOneLinePerFieldWithoutCodeBlock(): void {
		$this->assertSame(
			[['content' => "Electrical Engineering **425**\nMechanical Engineering **1000** *(5 × the QL of the target)*"]],
			(new DiscordExporter())->toMessages(self::parse(self::RECIPE), self::context())
		);
	}

	public function testHtmlMarksTheList(): void {
		$this->assertStringContainsString(
			'<dl class="aom-fields aom-numeric aom-no-colon">',
			self::export(new HtmlExporter(), self::RECIPE)
		);
		$this->assertStringContainsString(
			'<dl class="aom-fields aom-numeric aom-dd-first">',
			self::export(new HtmlExporter(), '<dl dd-first="true" colon="false"><dt>a</dt><dd>1</dd></dl>'),
			'a dd-first list has no colon anyway'
		);
	}

	public function testHorizontalPairsHaveNoColon(): void {
		$this->assertSame("Shiny Thigh    Bright Waist    Empty\n", self::export(
			new PlainExporter(),
			'<dl colon="false" flow="horizontal"><dt>Shiny</dt><dd>Thigh</dd><dt>Bright</dt><dd>Waist</dd><dt>Empty</dt></dl>'
		));
	}

	public function testNoEffectOnDdFirst(): void {
		$ddFirst = '<dl dd-first="true"><dt>1h Blunt</dt><dd>1.63</dd><dt>1h Edged</dt><dd>12.50</dd></dl>';
		$this->assertSame(
			self::export(new AomlExporter(), $ddFirst),
			self::export(new AomlExporter(), str_replace('<dl ', '<dl colon="false" ', $ddFirst))
		);
	}

	public function testAnInvalidValueIsAWarningAndKeepsTheColon(): void {
		$logger = TestLogger::create();
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse('<dl colon="no"><dt>a</dt><dd>1</dd></dl>');
		$this->assertSame(
			['AoXML line 1: Attribute "colon" of <dl> must be true or false, not "no"'],
			array_map(static fn ($record): string => (string)$record->message, $logger->records->all())
		);
		$this->assertSame("a: 1\n", (new PlainExporter())->export($document, self::context()));
	}

	public function testRoundTripWritesTheAttributeOnlyIfFalse(): void {
		$aoxml = self::export(new AoXmlSerializer(), self::RECIPE);
		$this->assertStringStartsWith("<dl colon=\"false\">\n\t<dt>Electrical Engineering</dt>", $aoxml);
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
		$this->assertStringStartsWith("<dl>\n", self::export(new AoXmlSerializer(), '<dl colon="true"><dt>a</dt><dd>1</dd></dl>'));
	}

	public function testBuilderCarriesTheFlagAndCopiesKeepIt(): void {
		$list = B::dl()
			->withoutColon()
			->addField('Electrical Engineering', B::dd('425'))
			->addField('Mechanical Engineering', B::dd('1000', note: '(5 × the QL of the target)'))
			->build();
		$this->assertFalse($list->colon);
		$this->assertTrue(B::dl()->addField('a', '1')->build()->colon);
		$this->assertTrue(B::dl()->withoutColon()->withoutColon(false)->addField('a', '1')->build()->colon);
		$this->assertFalse($list->withFields(B::dt('b')->add(B::dd('2'))->field(new BuildContext()))->colon);
		$this->assertSame(self::export(new AoXmlSerializer(), self::RECIPE), (new AoXmlSerializer())->export(B::document($list), self::context()));

		$fields = implode('', array_map(static fn (int $i): string => "<dt>Skill {$i}</dt><dd>{$i}</dd>", range(1, 200)));
		$document = self::parse("<popup window=\"w\">T</popup><window id=\"w\" title=\"T\"><dl colon=\"false\">{$fields}</dl></window>");
		$pages = (new Paginator())->paginate($document, new AomlExporter(), self::context(), 1_500);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$part = $page->windows['w']->children[0] ?? null;
			$this->assertInstanceOf(FieldList::class, $part);
			$this->assertFalse($part->colon, 'a split keeps colon="false"');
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
