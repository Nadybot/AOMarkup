<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Node\FieldList;
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\Paginator;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <dl dd-first="true">: values first, right-aligned, then their terms */
final class DdFirstTest extends TestCase {
	private const TRICKLE = '<dl dd-first="true"><dt><skill id="101">1h Blunt</skill></dt><dd>1.63</dd>'
		. '<dt>1h Edged</dt><dd>0.98</dd><dt>Something</dt><dd>12.50</dd></dl>';

	public function testAomlPadsNumbersWithBlackZeros(): void {
		$this->assertSame(
			"<font color=#000000>0</font><font color=#FFFFFF>1.63</font> <a href='skillid://101'>1h Blunt</a>\n"
				. "<font color=#000000>0</font><font color=#FFFFFF>0.98</font> 1h Edged\n"
				. '<font color=#FFFFFF>12.50</font> Something',
			self::export(new AomlExporter(), self::TRICKLE)
		);
		$this->assertSame(
			"<black>0<end><highlight>1.63<end> <a href='skillid://101'>1h Blunt</a>\n"
				. "<black>0<end><highlight>0.98<end> 1h Edged\n"
				. '<highlight>12.50<end> Something',
			self::export(new BbmlExporter(), self::TRICKLE)
		);
	}

	public function testPlainTextAndAnsiAlignTheValues(): void {
		$this->assertSame(" 1.63 1h Blunt\n 0.98 1h Edged\n12.50 Something\n", self::export(new PlainExporter(), self::TRICKLE));
		$this->assertSame(" 1.63 \e[4m1h Blunt\e[24m\n 0.98 1h Edged\n12.50 Something\n", self::export(new AnsiExporter(colors: false), self::TRICKLE));
	}

	public function testUnitsFollowTheValueAndTermsLineUp(): void {
		$this->assertSame(
			" 1.2 s      Attack\n 300 points Init\nslow        Speed\n  12\n            Empty\n",
			self::export(
				new PlainExporter(),
				'<dl dd-first="true"><dt>Attack</dt><dd unit="s">1.2</dd><dt>Init</dt><dd unit="points">300</dd>'
					. '<dt>Speed</dt><dd>slow</dd><dd>12</dd><dt>Empty</dt></dl>'
			)
		);
	}

	public function testDiscordPutsTheValueFirst(): void {
		$this->assertSame(
			[['content' => "**1.63** 1h Blunt\n**0.98** 1h Edged\n**12.50** Something"]],
			(new DiscordExporter())->toMessages(self::parse(self::TRICKLE), self::context())
		);
		$messages = (new DiscordExporter())->toMessages(
			self::parse('<popup window="w">T</popup><window id="w" title="T"><section title="Body">' . self::TRICKLE . '</section></window>'),
			self::context()
		);
		$this->assertSame(
			[['name' => 'Body', 'value' => "**1.63** 1h Blunt\n**0.98** 1h Edged\n**12.50** Something"]],
			$messages[0]['embeds'][0]['fields'] ?? null,
			'as an embed field value'
		);
	}

	public function testHtmlMarksTheList(): void {
		$this->assertStringContainsString(
			'<dl class="aom-fields aom-numeric aom-dd-first">',
			self::export(new HtmlExporter(), self::TRICKLE)
		);
	}

	public function testRoundTrip(): void {
		$aoxml = self::export(new AoXmlSerializer(), self::TRICKLE);
		$this->assertStringStartsWith("<dl dd-first=\"true\">\n\t<dt><skill id=\"101\">1h Blunt</skill></dt><dd>1.63</dd>\n", $aoxml);
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
		$this->assertStringStartsWith("<dl>\n", self::export(new AoXmlSerializer(), '<dl><dt>a</dt><dd>1</dd></dl>'));
	}

	public function testBuilder(): void {
		$list = B::dl()->ddFirst()->addField(B::skill(101, '1h Blunt'), '1.63')->addField('1h Edged', '12.50')->build();
		$this->assertTrue($list->isDdFirst());
		$this->assertFalse(B::dl()->addField('a', '1')->build()->isDdFirst());
		$this->assertSame(
			" 1.63 1h Blunt\n12.50 1h Edged\n",
			(new PlainExporter())->export(B::document($list), self::context())
		);
	}

	public function testPagesKeepTheDisplay(): void {
		$fields = implode('', array_map(static fn (int $i): string => "<dt>Skill {$i}</dt><dd>{$i}.5</dd>", range(1, 60)));
		$document = self::parse("<popup window=\"w\">T</popup><window id=\"w\" title=\"T\"><dl dd-first=\"true\">{$fields}</dl></window>");
		$pages = (new Paginator())->paginate($document, new AomlExporter(), self::context(), 1500);
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $page) {
			$list = $page->windows['w']->children[0] ?? null;
			$this->assertInstanceOf(FieldList::class, $list);
			$this->assertTrue($list->isDdFirst());
		}
		$aoml = (new AomlExporter())->export($pages[0], self::context());
		$this->assertStringContainsString('<font color=#000000>0</font><font color=#FFFFFF>1.5</font> Skill 1', $aoml, 'aligned on the whole list');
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
