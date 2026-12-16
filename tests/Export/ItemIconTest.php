<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext, TemplateLinkResolver};
use AO\Markup\Document;
use AO\Markup\Export\{AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Import\BbmlImporter;
use AO\Markup\Node\ItemShow;
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\TreeDump;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Item icons: <item icon show> and <icon id>, 48×48 images from the rdb */
final class ItemIconTest extends TestCase {
	private const AOXML = '<item id="150922" ql="10" icon="41157">Screwdriver</item>, '
		. '<item id="150922" ql="10" icon="41157" show="icon">Screwdriver</item>, '
		. '<item id="150922" ql="10" icon="41157" show="text">Screwdriver</item>, <icon id="22906"/>';

	private const ITEM = 'https://auno.org/ao/db.php?id=150922&amp;ql=10';

	/** @return iterable<string,array{Exporter,string}> */
	public static function provideTargets(): iterable {
		$link = "<a href='itemref://150922/150922/10'>";
		$game = "{$link}<img src=rdb://41157> Screwdriver</a>, {$link}<img src=rdb://41157></a>, {$link}Screwdriver</a>, <img src=rdb://22906>";
		yield 'aoml' => [new AomlExporter(), $game];
		yield 'bbml' => [new BbmlExporter(), $game];
		// Like an <img>, the icon leaves the space before it
		yield 'plain' => [new PlainExporter(), "Screwdriver, Screwdriver, Screwdriver, \n"];
		$item = '<a class="aom-item" href="' . self::ITEM . '">';
		yield 'html' => [
			new HtmlExporter(),
			"<div class=\"aom-message\">{$item}<img class=\"aom-icon\" src=\"https://icons.example/41157.png\" alt=\"\"> Screwdriver</a>, "
				. "{$item}<img class=\"aom-icon\" src=\"https://icons.example/41157.png\" alt=\"Screwdriver\" title=\"Screwdriver\"></a>, "
				. "{$item}Screwdriver</a>, <img class=\"aom-icon\" src=\"https://icons.example/22906.png\" alt=\"\"></div>",
		];
	}

	#[DataProvider('provideTargets')]
	public function testPerTarget(Exporter $exporter, string $expected): void {
		$this->assertSame($expected, $exporter->export(self::parse(self::AOXML), self::context()));
	}

	public function testDiscordShowsTheName(): void {
		$url = html_entity_decode(self::ITEM);
		$this->assertSame(
			[['content' => "[Screwdriver]({$url}), [Screwdriver]({$url}), [Screwdriver]({$url}), "]],
			(new DiscordExporter())->toMessages(self::parse(self::AOXML), self::context())
		);
	}

	public function testHtmlWithoutAnIconUrlShowsTheName(): void {
		$item = '<a class="aom-item" href="' . self::ITEM . '">';
		$this->assertSame(
			"<div class=\"aom-message\">{$item}Screwdriver</a>, {$item}Screwdriver</a>, {$item}Screwdriver</a>, </div>",
			(new HtmlExporter())->export(self::parse(self::AOXML), new RenderContext(new ArrayPlaceholderProvider([])))
		);
	}

	public function testSerializerAndBuilder(): void {
		$this->assertSame(self::AOXML . "\n", self::serialize(self::parse(self::AOXML)));
		$built = B::document(
			B::item(150922, 150922, 10, 'Screwdriver', icon: 41157),
			', ',
			B::item(150922, 150922, 10, 'Screwdriver', icon: 41157, show: ItemShow::Icon),
			', ',
			B::item(150922, 150922, 10, 'Screwdriver', icon: 41157, show: ItemShow::Text),
			', ',
			B::icon(22906),
		);
		$this->assertSame(TreeDump::document(self::parse(self::AOXML)), TreeDump::document($built));
		$this->assertNull(B::icon(0));
	}

	public function testAnIconIs48PixelsWide(): void {
		$aoxml = '<popup window="w">W</popup><window id="w" title="T"><table>'
			. '<tr><td><icon id="1"/></td><td><item id="1" ql="1" icon="2" show="icon">A</item></td><td>x</td></tr>'
			. '<tr><td>S</td><td>T</td><td>y</td></tr></table></window>';
		$this->assertStringContainsString(
			"<img src=rdb://1>  <a href='itemref://1/1/1'><img src=rdb://2></a>  x\nS          T          y",
			(new AomlExporter())->export(self::parse($aoxml), self::context())
		);
	}

	/** @return iterable<string,array{string,string,list<string>}> */
	public static function provideMistakes(): iterable {
		yield 'show without icon' => ['<item id="1" ql="1" show="icon">x</item>', "<item id=\"1\" ql=\"1\">x</item>\n", ['<item> with show but without icon, show is ignored']];
		yield 'an invalid show' => ['<item id="1" ql="1" icon="2" show="all">x</item>', "<item id=\"1\" ql=\"1\" icon=\"2\">x</item>\n", ['Invalid show="all" on <item>, use both, icon or text']];
		yield 'an icon that is no positive number' => ['<item id="1" ql="1" icon="0">x</item>', "<item id=\"1\" ql=\"1\">x</item>\n", [
			'Attribute "icon" of <item> must be the positive number of an rdb icon, not "0"; ignored',
		]];
		yield 'an invalid <icon>' => ['a<icon id="rdb:1"/><icon/>', "a\n", [
			'Attribute "id" of <icon> must be the positive number of an rdb icon, not "rdb:1"; ignored',
			'<icon> without id, ignored',
		]];
	}

	/** @param list<string> $warnings */
	#[DataProvider('provideMistakes')]
	public function testMistakes(string $aoxml, string $expected, array $warnings): void {
		$logger = TestLogger::create();
		$this->assertSame($expected, self::serialize((new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($aoxml)));
		$this->assertSame(
			array_map(static fn (string $w): string => "AoXML line 1: {$w}", $warnings),
			array_map(static fn ($r): string => (string)$r->message, $logger->records->all())
		);
	}

	/** @return iterable<string,array{string,string}> */
	public static function provideImports(): iterable {
		yield 'icon and name' => ["<a href='itemref://1/2/3'><img src=rdb://41157> Name</a>", "<item id=\"1/2\" ql=\"3\" icon=\"41157\">Name</item>\n"];
		yield 'only the icon' => ["<a href='itemref://1/2/3'><img src=rdb://41157></a>", "<item id=\"1/2\" ql=\"3\" icon=\"41157\" show=\"icon\"></item>\n"];
		yield 'an image elsewhere in the link stays an image' => [
			"<a href='itemref://1/2/3'>Name <img src=rdb://41157></a>",
			"<item id=\"1/2\" ql=\"3\">Name <img src=\"rdb:41157\"/></item>\n",
		];
		yield 'a tdb image is no icon' => [
			"<a href='itemref://1/2/3'><img src=tdb://id:GFX_X>Name</a>",
			"<item id=\"1/2\" ql=\"3\"><img src=\"tdb:GFX_X\"/>Name</item>\n",
		];
		yield 'an rdb image outside of a link stays an image' => ['<img src=rdb://41157> Name', "<img src=\"rdb:41157\"/> Name\n"];
	}

	#[DataProvider('provideImports')]
	public function testImport(string $bbml, string $expected): void {
		$this->assertSame($expected, self::serialize((new BbmlImporter(TestLogger::create()))->import($bbml)));
	}

	public function testRoundTripThroughAoml(): void {
		$aoml = (new AomlExporter())->export(self::parse(self::AOXML), self::context());
		$this->assertSame(
			'<item id="150922" ql="10" icon="41157">Screwdriver</item>, <item id="150922" ql="10" icon="41157" show="icon"></item>, '
				. "<item id=\"150922\" ql=\"10\">Screwdriver</item>, <img src=\"rdb:22906\"/>\n",
			self::serialize((new BbmlImporter(TestLogger::create()))->import($aoml))
		);
	}

	private static function parse(string $aoxml): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins(), TestLogger::create()))->parse($aoxml);
	}

	private static function serialize(Document $document): string {
		return (new AoXmlSerializer())->export($document, self::context());
	}

	private static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider([]), links: new TemplateLinkResolver(iconTemplate: 'https://icons.example/{icon}.png'));
	}
}
