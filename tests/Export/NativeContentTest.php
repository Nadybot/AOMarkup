<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{DiscordExporter, HtmlExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** A native renderer renders the children of its widget in the exporter's format */
final class NativeContentTest extends TestCase {
	private const INPUT = '<optional><strong>2×</strong> <item id="275909" ql="1">Gelatinous Lump</item></optional>';

	public function testDiscordRendersTheChildrenAsMarkdown(): void {
		$logger = TestLogger::create();
		$exporter = (new DiscordExporter())->addNativeRenderer(new FrameRenderer());
		$message = $exporter->toMessages(self::parse(self::INPUT, $logger), self::context($logger))[0];
		$this->assertSame(
			"---\n**2×** [Gelatinous Lump](https://auno.org/ao/db.php?id=275909&ql=1)\n---\n\n---\na\n---",
			$message['content'] ?? null
		);
	}

	public function testHtmlRendersTheChildrenAsHtml(): void {
		$logger = TestLogger::create();
		$exporter = (new HtmlExporter())->addNativeRenderer(new FrameRenderer());
		$this->assertStringContainsString(
			"---\n<strong class=\"aom-strong\">2×</strong> ",
			$exporter->export(self::parse(self::INPUT, $logger), self::context($logger))
		);
	}

	private static function parse(string $input, TestLogger $logger): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($input . "\n\n<optional>a</optional>");
	}

	private static function context(TestLogger $logger): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Bot', 'symbol' => '!']), logger: $logger);
	}
}
