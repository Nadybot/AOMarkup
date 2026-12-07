<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <code> looks like <strong> in every target */
final class CodeTest extends TestCase {
	private const MESSAGE = 'Try <code>!bestql 1 1 300</code> and <strong>x</strong>.';

	public function testItLooksLikeStrong(): void {
		$this->assertSame('Try <font color=#FFFFFF>!bestql 1 1 300</font> and <font color=#FFFFFF>x</font>.', self::export(new AomlExporter(), self::MESSAGE));
		$this->assertSame('Try <highlight>!bestql 1 1 300<end> and <highlight>x<end>.', self::export(new BbmlExporter(), self::MESSAGE));
		$this->assertSame("Try !bestql 1 1 300 and x.\n", self::export(new PlainExporter(), self::MESSAGE));
		$this->assertStringContainsString("Try \e[38;2;255;255;255m!bestql 1 1 300", self::export(new AnsiExporter(), self::MESSAGE));
		$this->assertSame(
			[['content' => 'Try **!bestql 1 1 300** and **x**.']],
			(new DiscordExporter())->toMessages(self::parse(self::MESSAGE), self::context())
		);
		$this->assertStringContainsString('Try <strong class="aom-code">!bestql 1 1 300</strong> and <strong class="aom-strong">x</strong>.', self::export(new HtmlExporter(), self::MESSAGE));
	}

	public function testRoundTripAndBuilder(): void {
		$this->assertSame("Try <code>!bestql 1 1 300</code> and <strong>x</strong>.\n", self::export(new AoXmlSerializer(), self::MESSAGE));
		$this->assertSame(
			"Try <code>a&lt;b</code>\n",
			(new AoXmlSerializer())->export(B::document('Try ', B::code('a<b')), self::context())
		);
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
