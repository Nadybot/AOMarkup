<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\{Build as B, Document};
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Export\{AnsiExporter, AoXmlSerializer, AomlExporter, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Node\{Fragment, Table};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\Paginator;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <table spacing>: a level of space between rows and columns */
final class TableSpacingTest extends TestCase {
	private const ROWS = '<tr><th>Boss</th><th>Loot</th></tr><tr><td>A</td><td>B</td></tr><tr><td>C</td><td>D</td></tr>';

	public function testLevelZeroIsTheCompactLayout(): void {
		$this->assertSame(
			self::export(new PlainExporter(), '<table>' . self::ROWS . '</table>'),
			self::export(new PlainExporter(), '<table spacing="0">' . self::ROWS . '</table>')
		);
		$this->assertSame("Boss  Loot\nA     B\nC     D\n", self::export(new PlainExporter(), '<table>' . self::ROWS . '</table>'));
	}

	public function testPlainTextHasEmptyLinesBetweenRowsButNotAfterTheHeader(): void {
		$this->assertSame(
			"Boss      Loot\nA         B\n\nC         D\n",
			self::export(new PlainExporter(), '<table spacing="1">' . self::ROWS . '</table>')
		);
		$this->assertSame(
			"Boss          Loot\nA             B\n\n\nC             D\n",
			self::export(new PlainExporter(), '<table spacing="2">' . self::ROWS . '</table>')
		);
		$this->assertSame(
			"Boss      Loot\nA         B\n\nC         D\n",
			self::export(new AnsiExporter(colors: false), '<table spacing="1">' . self::ROWS . '</table>')
		);
	}

	public function testHeaderRowsStayTogether(): void {
		$this->assertSame(
			"Top\nBoss      Loot\nA         B\n",
			self::export(new PlainExporter(), '<table spacing="1"><tr><th colspan="2">Top</th></tr><tr><th>Boss</th><th>Loot</th></tr><tr><td>A</td><td>B</td></tr></table>')
		);
	}

	public function testBorderLinesGoOnThroughTheSpace(): void {
		$this->assertSame(
			"Boss   │   Loot\n"
				. "───────┼───────\n"
				. "A      │   B\n"
				. "       │\n"
				. "C      │   D\n",
			self::export(new PlainExporter(), '<table border="true" spacing="1">' . self::ROWS . '</table>')
		);
		$this->assertSame(
			"<u><font color=#FFFFFF>Boss</font>   |   <font color=#FFFFFF>Loot</font></u>\n"
				. "A       |   B\n"
				. "         |\n"
				. 'C       |   D',
			self::export(new AomlExporter(), '<table border="true" spacing="1">' . self::ROWS . '</table>')
		);
	}

	public function testGameTargetsWidenTheColumnGap(): void {
		$this->assertSame(
			"<font color=#FFFFFF>Boss</font>      <font color=#FFFFFF>Loot</font>\n"
				. "A          B\n"
				. "\n"
				. 'C          D',
			self::export(new AomlExporter(), '<table spacing="1">' . self::ROWS . '</table>')
		);
		$this->assertSame(
			"<highlight>Boss<end>      <highlight>Loot<end>\n"
				. "A          B\n"
				. "\n"
				. 'C          D',
			self::export(new BbmlExporter(), '<table spacing="1">' . self::ROWS . '</table>')
		);
	}

	public function testDiscordCodeBlockHasTheSpace(): void {
		$this->assertSame(
			[['content' => "```\nBoss      Loot\nA         B\n\nC         D\n```"]],
			(new DiscordExporter())->toMessages(self::parse('<table spacing="1">' . self::ROWS . '</table>'), self::context())
		);
	}

	public function testHtmlHasAClassPerLevel(): void {
		$this->assertStringContainsString('<table class="aom-table aom-border aom-spacing-2">', self::export(new HtmlExporter(), '<table border="true" spacing="2">' . self::ROWS . '</table>'));
		$this->assertStringContainsString('<table class="aom-table">', self::export(new HtmlExporter(), '<table spacing="0">' . self::ROWS . '</table>'));
	}

	public function testOtherValuesAreAWarningAndTheNearestLevel(): void {
		$this->assertSame(
			[2, ['AoXML line 1: Attribute "spacing" of <table> must be a level from 0 to 2, not "5", using 2']],
			self::spacing('<table spacing="5">' . self::ROWS . '</table>')
		);
		$this->assertSame(
			[0, ['AoXML line 1: Attribute "spacing" of <table> must be a level from 0 to 2, not "-1", using 0']],
			self::spacing('<table spacing="-1">' . self::ROWS . '</table>')
		);
		$this->assertSame(
			[0, ['AoXML line 1: Attribute "spacing" of <table> must be a level from 0 to 2, not "wide", using 0']],
			self::spacing('<table spacing="wide">' . self::ROWS . '</table>')
		);
		$this->assertSame(
			[0, ['AoXML line 1: Attribute "spacing" of <table> must be a level from 0 to 2, not no value, using 0']],
			self::spacing('<table spacing>' . self::ROWS . '</table>')
		);
		$this->assertSame(2, (new Table(false, 9))->spacing, 'the node takes the nearest level, too');
	}

	public function testRoundTripWritesTheAttributeOnlyIfNotZero(): void {
		$aoxml = self::export(new AoXmlSerializer(), '<table spacing="1">' . self::ROWS . '</table>');
		$this->assertStringStartsWith("<table spacing=\"1\">\n", $aoxml);
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
		$this->assertStringStartsWith("<table>\n", self::export(new AoXmlSerializer(), '<table spacing="0">' . self::ROWS . '</table>'));
	}

	public function testBuilder(): void {
		$table = B::table(spacing: 1)->addHeaderRow('Boss', 'Loot')->addRow('A', 'B')->addRow('C', 'D');
		$this->assertSame(1, $table->build()->spacing);
		$this->assertSame(0, B::table()->build()->spacing);
		$this->assertSame(
			self::export(new AoXmlSerializer(), '<table spacing="1">' . self::ROWS . '</table>'),
			(new AoXmlSerializer())->export(B::document($table), self::context())
		);
		$this->assertSame(1, $table->build()->withRows()->spacing);
	}

	public function testNoPageStartsOrEndsWithSpaceAndTheHeaderIsRepeated(): void {
		$rows = implode('', array_map(static fn (int $i): string => "<tr><td>Boss {$i}</td><td>Loot {$i}</td></tr>", range(1, 150)));
		$document = self::parse("<popup window=\"w\">T</popup><window id=\"w\" title=\"T\"><table spacing=\"2\"><tr><th>Boss</th><th>Loot</th></tr>{$rows}</table></window>");
		$pages = (new Paginator())->paginate($document, new PlainExporter(), self::context(), 1_500);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$table = $page->windows['w']->children[0] ?? null;
			$this->assertInstanceOf(Table::class, $table);
			$this->assertSame(2, $table->spacing);
			$this->assertTrue($table->rows[0]->isHeader());
			$text = (new PlainExporter())->export(new Document(new Fragment($table)), self::context());
			$this->assertMatchesRegularExpression('/\ABoss +Loot\nBoss \d+ +Loot \d+\n/', $text, 'no space after the repeated header');
			$this->assertStringEndsNotWith("\n\n", $text, 'no space at the end of a page');
		}
	}

	/** @return array{int,list<string>} The spacing of the parsed table, and the warnings */
	private static function spacing(string $aoxml): array {
		$logger = TestLogger::create();
		$table = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($aoxml)->body->children[0] ?? null;
		self::assertInstanceOf(Table::class, $table);
		return [$table->spacing, array_map(static fn ($record): string => (string)$record->message, $logger->records->all())];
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
