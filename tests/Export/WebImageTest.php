<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\{Build as B, Document};
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Export\{AnsiExporter, AoXmlSerializer, AomlExporter, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Node\{Fragment, Image, ImageSource, Text, UrlLink};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\{Paginator, WebImageResolver};
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <img src="https://…" alt>: an image from the web, shown by HTML, a link everywhere else */
final class WebImageTest extends TestCase {
	private const URL = 'https://www.ao-universe.com/user/upload/knowledge/746/hollow_reaper.png';

	private const LINE = 'Boss<br/><img src="' . self::URL . '" alt="Reaper"/><br/>after';

	public function testHtmlShowsTheImage(): void {
		$this->assertSame(
			'<div class="aom-message">Boss<br>' . "\n"
				. '<img class="aom-web-image" src="' . self::URL . '" alt="Reaper" loading="lazy" referrerpolicy="no-referrer"><br>' . "\n"
				. 'after</div>',
			self::export(new HtmlExporter(), self::LINE)
		);
		$this->assertStringContainsString(
			'alt="Image"',
			self::export(new HtmlExporter(), '<img src="' . self::URL . '"/>'),
			'without alt, the label'
		);
	}

	public function testOtherTargetsShowTheLinkAndKeepTheLine(): void {
		$link = 'Boss<br/>[<url href="' . self::URL . '">Reaper</url>]<br/>after';
		foreach ([new AomlExporter(), new BbmlExporter(), new PlainExporter(), new AnsiExporter(colors: false)] as $exporter) {
			$this->assertSame(self::export($exporter, $link), self::export($exporter, self::LINE), $exporter::class);
		}
		$this->assertSame("Boss\n[Reaper (" . self::URL . ")]\nafter\n", self::export(new PlainExporter(), self::LINE));
		$this->assertSame(
			"Boss\n[<a href='chatcmd:///start " . self::URL . "'>Reaper</a>]\nafter",
			self::export(new AomlExporter(), self::LINE)
		);
		$this->assertSame(
			[['content' => "Boss\n[[Reaper](" . self::URL . ")]\nafter"]],
			(new DiscordExporter())->toMessages(self::parse(self::LINE), self::context())
		);
	}

	public function testTheLabelIsImageWithoutAlt(): void {
		$this->assertSame('[Image (' . self::URL . ")]\n", self::export(new PlainExporter(), '<img src="' . self::URL . '"/>'));
		$this->assertSame('[Image (' . self::URL . ")]\n", self::export(new PlainExporter(), '<img src="' . self::URL . '" alt=""/>'));
	}

	public function testInALinkOnlyTheLabelIsShownAsPartOfTheOuterLink(): void {
		$aoxml = '<url href="https://x.org/">see <img src="https://x.org/a.png"/></url> <popup window="w">'
			. '<img src="https://x.org/b.png" alt="Map"/></popup><window id="w" title="W">x</window>';
		$aoml = self::export(new AomlExporter(), $aoxml);
		$this->assertStringStartsWith("<a href='chatcmd:///start https://x.org/'>see [Image]</a> <a href=\"text://", $aoml);
		$this->assertStringEndsWith('">[Map]</a>', $aoml);
		$this->assertSame("see [Image] (https://x.org/)\n", self::export(new PlainExporter(), '<url href="https://x.org/">see <img src="https://x.org/a.png"/></url>'));
		$this->assertStringContainsString(
			'<a class="aom-url" href="https://x.org/">see <img class="aom-web-image" src="https://x.org/a.png"',
			self::export(new HtmlExporter(), $aoxml),
			'clickable in HTML'
		);
	}

	public function testGameImagesStayAsTheyAre(): void {
		$this->assertSame("a\nb\n", self::export(new PlainExporter(), 'a<br/><img src="rdb:123" alt="Icon"/><br/>b'), 'a line of only game images is dropped');
		$this->assertSame('<img src=rdb://123><img src=tdb://id:GFX_X>', self::export(new AomlExporter(), '<img src="rdb:123" alt="Icon"/><img src="tdb:GFX_X"/>'));
		$this->assertSame(
			'<div class="aom-message"><span class="aom-image" data-src="rdb:123" role="img" aria-label="Icon"></span><span class="aom-image" data-src="tdb:GFX_X"></span></div>',
			self::export(new HtmlExporter(), '<img src="rdb:123" alt="Icon"/><img src="tdb:GFX_X"/>')
		);
	}

	public function testOnlyHttpsIsAWebImage(): void {
		foreach (['http://x.org/a.png', 'data:image/png;base64,AAAA', 'javascript:alert(1)', 'https://', 'https:// x.org/a.png', 'ftp://x.org/a.png'] as $src) {
			$this->assertSame(
				["AoXML line 1: Invalid image \"{$src}\", use rdb:<number>, tdb:<name> or an https URL"],
				self::warnings('<img src="' . $src . '"/>'),
				$src
			);
			$this->assertNull(B::img($src), $src);
		}
		$this->assertSame(
			['AoXML line 1: Invalid icon "https://x.org/a.png", use rdb:<number> or tdb:<name>'],
			self::warnings('<ul><li icon="https://x.org/a.png">a</li></ul>'),
			'a web image is no bullet'
		);
		$this->assertNull(B::li('a', icon: 'https://x.org/a.png')->build()->icon);
	}

	public function testTheNodeTellsWebFromGameImages(): void {
		$web = B::img(self::URL, alt: 'Reaper');
		$this->assertInstanceOf(Image::class, $web);
		$this->assertTrue($web->isWeb());
		$this->assertSame(ImageSource::Web, $web->source);
		$this->assertSame(self::URL, $web->src());
		$this->assertSame('Reaper', $web->label());
		$this->assertEquals(
			new Fragment(new Text('['), new UrlLink(self::URL, new Text('Reaper')), new Text(']')),
			$web->link()
		);

		$game = B::img('rdb:123', alt: 'Icon');
		$this->assertNotNull($game);
		$this->assertFalse($game->isWeb());
		$this->assertSame('rdb:123', $game->src());
		$this->assertSame('Image', (new Image(ImageSource::Web, self::URL))->label());
	}

	public function testTheResolverReplacesWebImagesOnly(): void {
		$document = self::parse('<img src="rdb:1"/> ' . self::LINE);
		$resolved = (new WebImageResolver())->transform($document, self::context());
		$this->assertSame(
			"<img src=\"rdb:1\"/> Boss\n[<url href=\"" . self::URL . "\">Reaper</url>]\nafter\n",
			(new AoXmlSerializer())->export($resolved, self::context())
		);
		$plain = self::parse('no images');
		$this->assertSame($plain, (new WebImageResolver())->transform($plain, self::context()), 'unchanged documents stay');
	}

	public function testRoundTrip(): void {
		$aoxml = self::export(new AoXmlSerializer(), '<img src="' . self::URL . '" alt="Reaper"/><img src="rdb:1" alt="Icon"/><img src="tdb:GFX_X"/>');
		$this->assertSame('<img src="' . self::URL . "\" alt=\"Reaper\"/><img src=\"rdb:1\" alt=\"Icon\"/><img src=\"tdb:GFX_X\"/>\n", $aoxml);
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
	}

	public function testThePaginatorMeasuresTheLink(): void {
		$lines = implode('<br/>', array_map(static fn (int $i): string => "<img src=\"https://x.org/{$i}.png\" alt=\"Picture {$i}\"/>", range(1, 200)));
		$document = self::parse("<popup window=\"w\">T</popup><window id=\"w\" title=\"T\">{$lines}</window>");
		$exporter = new AomlExporter();
		$pages = (new Paginator())->paginate($document, $exporter, self::context(), 2_000);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$this->assertLessThanOrEqual(2_000, strlen($exporter->export($page, self::context())));
		}
	}

	/** @return list<string> */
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
