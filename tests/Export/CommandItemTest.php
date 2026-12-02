<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Import\BbmlImporter;
use AO\Markup\Node\{CommandDisplay, CommandLink, ItemLink, Text};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Items in bot commands: dragged into the chat, never typed, so they stay item links */
final class CommandItemTest extends TestCase {
	private const BESTQL = '<cmd show="tell">bestql 1 1 200 8 <item id="160656/160657" ql="0">Turquoise Organic Combat Suit</item></cmd>';
	private const WISH = '<cmd label="ask">wish from Nady <item id="160656/160657" ql="250">Miy\'s &amp; Suit</item> from Bag</cmd>';

	public function testGameWritesTheItemAsALinkWithoutQuotes(): void {
		$bestql = "<a href='chatcmd:///tell Bot !bestql 1 1 200 8 <a href=itemref://160656/160657/0>Turquoise Organic Combat Suit</a>'>"
			. '/tell Bot !bestql 1 1 200 8 Turquoise Organic Combat Suit</a>';
		$this->assertSame($bestql, self::export(new AomlExporter(), self::BESTQL));
		$this->assertSame($bestql, self::export(new BbmlExporter(), self::BESTQL));
	}

	public function testTheItemNameIsEscapedLikeTypedText(): void {
		$this->assertSame(
			"<a href='chatcmd:///tell Bot !wish from Nady <a href=itemref://160656/160657/250>Miy&#39;s &amp; Suit</a> from Bag'>ask</a>",
			self::export(new AomlExporter(), self::WISH)
		);
	}

	public function testOtherTargetsShowTheItemName(): void {
		$this->assertSame("/tell Bot !bestql 1 1 200 8 Turquoise Organic Combat Suit ask\n", self::export(new PlainExporter(), self::BESTQL . ' ' . self::WISH));
		$this->assertStringContainsString('/tell Bot !bestql 1 1 200 8 Turquoise Organic Combat Suit', self::export(new AnsiExporter(), self::BESTQL));
		$this->assertSame(
			[['content' => '`/tell Bot !bestql 1 1 200 8 Turquoise Organic Combat Suit`']],
			(new DiscordExporter())->toMessages(self::parse(self::BESTQL), self::context())
		);
		$this->assertStringContainsString(
			'<a class="aom-cmd" data-cmd="wish from Nady &lt;a href=&quot;itemref://160656/160657/250&quot;&gt;Miy&#39;s &amp;amp; Suit&lt;/a&gt; from Bag">ask</a>',
			self::export(new HtmlExporter(), self::WISH)
		);
	}

	public function testRoundTrip(): void {
		$aoxml = self::BESTQL . ' ' . self::WISH . "\n";
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
	}

	/** @return iterable<string,array{string,string}> */
	public static function provideNadybotLinks(): iterable {
		yield 'Text::makeChatcmd() writes \' as &#39;' => [
			"<a href='chatcmd:///tell Bot bestql 1 1 200 8 <a href=&#39;itemref://160656/160657/0&#39;>Turquoise Organic Combat Suit</a>'>Breakpoints</a>",
			'<cmd label="Breakpoints">bestql 1 1 200 8 <item id="160656/160657" ql="0">Turquoise Organic Combat Suit</item></cmd>',
		];
		yield 'an item without quotes' => [
			"<a href='chatcmd:///tell Bot wish from Nady <a href=itemref://160656/160657/250>Turquoise Organic Combat Suit</a> from Bag'>ask</a>",
			'<cmd label="ask">wish from Nady <item id="160656/160657" ql="250">Turquoise Organic Combat Suit</item> from Bag</cmd>',
		];
		yield 'an item in double quotes, as the client sends it' => [
			"<a href='chatcmd:///tell Bot !x <a href=\"itemref://1/2/3\">A</a> y'>z</a>",
			'<cmd label="z">x <item id="1/2" ql="3">A</item> y</cmd>',
		];
		yield 'an item escaped like typed text, as AOMarkup writes it' => [
			"<a href='chatcmd:///tell Bot !wish from Nady <a href=itemref://160656/160657/250>Miy&#39;s &amp; Suit</a> from Bag'>ask</a>",
			'<cmd label="ask">wish from Nady <item id="160656/160657" ql="250">Miy\'s &amp; Suit</item> from Bag</cmd>',
		];
	}

	#[DataProvider('provideNadybotLinks')]
	public function testImport(string $bbml, string $aoxml): void {
		$logger = TestLogger::create();
		$document = (new BbmlImporter($logger, botName: 'Bot', symbol: '!'))->import($bbml);
		$this->assertSame("{$aoxml}\n", (new AoXmlSerializer())->export($document, self::context()));
		$this->assertSame([], $logger->records->all());
	}

	public function testExportImportsBack(): void {
		$aoml = self::export(new AomlExporter(), self::WISH);
		$document = (new BbmlImporter(TestLogger::create(), botName: 'Bot', symbol: '!'))->import($aoml);
		$this->assertSame(self::WISH . "\n", (new AoXmlSerializer())->export($document, self::context()));
	}

	public function testBuilder(): void {
		$item = B::item(160656, 160657, 250, 'Turquoise Organic Combat Suit');
		$expected = "<cmd label=\"ask\">wish from Nady <item id=\"160656/160657\" ql=\"250\">Turquoise Organic Combat Suit</item> from Bag</cmd>\n";
		$this->assertSame($expected, self::serialize(B::document(B::cmd(B::text('wish from Nady ', $item, ' from Bag'), 'ask'))));
		$this->assertSame(
			$expected,
			self::serialize(B::document(B::format('<cmd label="ask">wish from {name} {item} from Bag</cmd>', name: 'Nady', item: $item)))
		);
		$this->assertSame("<cmd show=\"tell\">help</cmd>\n", self::serialize(B::document(B::cmd('help', CommandDisplay::Tell))));
		$this->assertSame("<cmd>say hi</cmd>\n", self::serialize(B::document(B::cmd(B::text('say ', B::strong('hi'))))));
	}

	public function testTheNode(): void {
		$link = new CommandLink([new Text('bestql 1 '), new ItemLink(1, 2, 3)]);
		$this->assertSame('bestql 1 QL 3', $link->text());
		$this->assertEquals([new Text('a b'), new ItemLink(1, 1, 1)], CommandLink::commandOf(new Text('a'), new Text(' b'), new ItemLink(1, 1, 1)));
		$this->assertEquals([new Text('x')], CommandLink::of('x')->command);
	}

	public function testAChoiceLinkIsPlainText(): void {
		$aoml = self::export(
			new AomlExporter(),
			'<choice command="s" inline="true"><option value="0" selected="true">No</option><option value="1"><red>Always</red></option></choice>'
		);
		$this->assertStringContainsString("<a href='chatcmd:///tell Bot !s 1'>Always</a>", $aoml);
	}

	private static function parse(string $aoxml): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins(), TestLogger::create()))->parse($aoxml);
	}

	private static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Bot', 'symbol' => '!']));
	}

	private static function serialize(Document $document): string {
		return (new AoXmlSerializer())->export($document, self::context());
	}

	private static function export(Exporter $exporter, string $aoxml): string {
		return $exporter->export(self::parse($aoxml), self::context());
	}
}
