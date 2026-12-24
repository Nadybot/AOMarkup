<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Context\{ArrayPlaceholderProvider, DefaultTheme, RenderContext};
use AO\Markup\Export\{AomlExporter, AoXmlSerializer, AnsiExporter, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Import\BbmlImporter;
use AO\Markup\Node\StyleName;
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\AnsiNotation;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <aicolor> and <slcolor>, content coloured by the expansion of a perk or item */
final class ExpansionStyleTest extends TestCase {
	public function testThemeColours(): void {
		$theme = new DefaultTheme();
		$this->assertSame('#00DE42', $theme->colorOf(StyleName::AiColor));
		$this->assertSame('#FF6666', $theme->colorOf(StyleName::SlColor));
		$this->assertTrue(StyleName::AiColor->isSemantic());
		$this->assertTrue(StyleName::SlColor->isSemantic());
	}

	public function testAoml(): void {
		$this->assertSame(
			'<font color=#00DE42>Mountaineer</font> <font color=#FF6666>Enhance DNA</font>',
			self::export(new AomlExporter(), '<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>')
		);
	}

	public function testBbmlKeepsTheNames(): void {
		$this->assertSame(
			'<aicolor>Mountaineer<end> <slcolor>Enhance DNA<end>',
			self::export(new BbmlExporter(), '<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>')
		);
	}

	public function testAnsiUsesTheThemeColours(): void {
		$this->assertSame(
			AnsiNotation::toEscapes("{#89D2E8}{#00DE42}Mountaineer{/} {#FF6666}Enhance DNA{/}{/}\n"),
			self::export(new AnsiExporter(), '<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>')
		);
		$this->assertSame(
			"Mountaineer Enhance DNA\n",
			self::export(new PlainExporter(), '<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>')
		);
	}

	public function testHtmlUsesItsClasses(): void {
		$this->assertSame(
			'<div class="aom-message"><span class="aom-aicolor">Mountaineer</span>'
			. ' <span class="aom-slcolor">Enhance DNA</span></div>',
			self::export(new HtmlExporter(), '<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>')
		);
	}

	public function testDiscordShowsJustTheText(): void {
		$this->assertSame(
			['content' => 'Mountaineer Enhance DNA'],
			self::exportDiscord('<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>')
		);
	}

	/** A newer relay peer may export the tags again; the importer keeps them, no guessing */
	public function testImportKeepsTheNamesAndDoesNotGuess(): void {
		$checker = static function (BbmlImporter $importer): string {
			return (new AoXmlSerializer())->export(
				$importer->import('<aicolor>Mountaineer<end> <slcolor>Enhance DNA<end> <font color=#00DE42>x</font> <green>y<end>'),
				new RenderContext(new ArrayPlaceholderProvider([]))
			);
		};
		$logger = TestLogger::create();
		$this->assertSame(
			"<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>"
			. " <color value=\"#00DE42\">x</color> <green>y</green>\n",
			$checker(new BbmlImporter($logger))
		);
		$this->assertSame([], $logger->records->all());
	}

	/** Round trip over BBML: export and import keep the named styles */
	public function testRoundTrip(): void {
		$bbml = self::export(new BbmlExporter(), '<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>');
		$logger = TestLogger::create();
		$this->assertSame(
			"<aicolor>Mountaineer</aicolor> <slcolor>Enhance DNA</slcolor>\n",
			(new AoXmlSerializer())->export(
				(new BbmlImporter($logger))->import($bbml),
				new RenderContext(new ArrayPlaceholderProvider([]))
			)
		);
		$this->assertSame([], $logger->records->all());
	}

	private function export(Exporter $exporter, string $input): string {
		$logger = TestLogger::create();
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($input);
		$context = new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Bot', 'symbol' => '!']), logger: $logger);
		$this->assertSame([], $logger->records->all());
		return $exporter->export($document, $context);
	}

	/** @return array<mixed> */
	private static function exportDiscord(string $input): array {
		$logger = TestLogger::create();
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($input);
		$context = new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Bot', 'symbol' => '!']), logger: $logger);
		return (new DiscordExporter())->toMessages($document, $context)[0];
	}
}
