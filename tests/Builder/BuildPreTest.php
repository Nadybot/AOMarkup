<?php declare(strict_types=1);

namespace AO\Markup\Tests\Builder;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Export\{AomlExporter, AoXmlSerializer, PlainExporter};
use AO\Markup\Node\{LineBreak, Preformatted, Text};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Widget\WidgetRegistry;
use PHPUnit\Framework\TestCase;

/** B::pre(): preformatted text, whitespace kept exactly */
final class BuildPreTest extends TestCase {
	public function testWhitespaceIsKept(): void {
		$pre = B::pre("{\n  \"a\":\t1,\n\n    \"b\"  :  2\n}")->build();
		$this->assertInstanceOf(Preformatted::class, $pre);
		$this->assertEquals(
			new Preformatted(
				new Text('{'),
				new LineBreak(),
				new Text("  \"a\":\t1,"),
				new LineBreak(),
				new LineBreak(),
				new Text('    "b"  :  2'),
				new LineBreak(),
				new Text('}'),
			),
			$pre
		);
	}

	public function testPrettyPrintedJsonInAWindow(): void {
		$json = \Safe\json_encode(['name' => 'Nady', 'list' => [1, 2]], \JSON_PRETTY_PRINT);
		$document = B::window('Your config')->add(B::pre($json))->asDocument();
		$aoml = (new AomlExporter())->export($document, self::context());
		$this->assertStringContainsString(
			"{\n    \"name\": \"Nady\",\n    \"list\": [\n        1,\n        2\n    ]\n}",
			html_entity_decode($aoml, \ENT_QUOTES)
		);
	}

	public function testInlineContentAndAdd(): void {
		$document = B::document(B::pre('  key = ', B::strong('"value"'))->add("\n  other = 1"));
		$this->assertSame("  key = \"value\"\n  other = 1\n", (new PlainExporter())->export($document, self::context()));
	}

	public function testSameTreeAsAoxml(): void {
		$document = B::document(B::pre("  a  b\n\n c"));
		$aoxml = (new AoXmlSerializer())->export($document, self::context());
		$parsed = (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse($aoxml);
		$this->assertEquals($document->body, $parsed->body);
	}

	private static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider([]));
	}
}
