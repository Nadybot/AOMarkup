<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\AnsiNotation;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** A section's title is inline content; a `<cmd>` in it links everywhere it can */
final class RichTitleTest extends TestCase {
	private const SAMPLE = '<popup window="w">T</popup><window id="w" title="T">'
		. '<section><h2>Bans <cmd label="Refresh">refresh</cmd></h2>1 ban</section>'
		. '<section title="Plain">text</section></window>';

	public function testAoml(): void {
		$this->assertSame(
			'<a href="text://<font color=#89D2E8><font color=#FFFF00>T</font>'
			. "\n\n"
			. "<font color=#FCA712>Bans <a href='chatcmd:///tell Bot !refresh'>Refresh</a></font>\n"
			. "    1 ban\n\n"
			. "<font color=#FCA712>Plain</font>\n"
			. '    text">T</a>',
			self::export(new AomlExporter(), self::SAMPLE)
		);
	}

	public function testBbml(): void {
		$this->assertSame(
			'<a href="text://<font color=#89D2E8><header>T<end>'
			. "\n\n"
			. "<header2>Bans <a href='chatcmd:///tell Bot !refresh'>Refresh</a><end>\n"
			. "<tab>1 ban\n\n"
			. "<header2>Plain<end>\n"
			. "<tab>text\">T</a>",
			self::export(new BbmlExporter(), self::SAMPLE)
		);
	}

	public function testPlainAndAnsiShowTheTitleText(): void {
		$this->assertSame(
			"T\n\nBans Refresh\n    1 ban\n\nPlain\n    text\n",
			self::export(new PlainExporter(), self::SAMPLE)
		);
		$this->assertSame(
			AnsiNotation::toEscapes(
				'{#89D2E8}{#FFFF00}T{/}'
				. "\n\n"
				. '{#FCA712}Bans {u}{#219CFF}Refresh{/}{/u}{/}' . "\n"
				. "    1 ban\n\n"
				. '{#FCA712}Plain{/}' . "\n"
				. "    text{/}\n"
			),
			self::export(new AnsiExporter(), self::SAMPLE)
		);
	}

	public function testHtml(): void {
		$this->assertSame(
			'<div class="aom-message"><a class="aom-popup" href="#aom-w">T</a></div>'
			. "\n" . '<section class="aom-window" id="aom-w">'
			. "\n" . '<h1 class="aom-title">T</h1>'
			. "\n" . '<section class="aom-section">'
			. "\n" . '<h2>Bans <a class="aom-cmd" data-cmd="refresh">Refresh</a></h2>'
			. "\n" . '<p>1 ban</p>'
			. "\n" . '</section>'
			. "\n" . '<section class="aom-section">'
			. "\n" . '<h2>Plain</h2>'
			. "\n" . '<p>text</p>'
			. "\n" . '</section>'
			. "\n" . '</section>',
			self::export(new HtmlExporter(), self::SAMPLE)
		);
	}

	/** The window is only sections: every section is an embed field, the title its name */
	public function testDiscordFieldsDeriveTheNameFromTheTitle(): void {
		$this->assertSame(
			[
				[
					'content' => '',
					'embeds' => [
						[
							'title' => 'T',
							'fields' => [
								['name' => 'Bans Refresh', 'value' => '1 ban'],
								['name' => 'Plain', 'value' => 'text'],
							],
						],
					],
				],
			],
			(new DiscordExporter())->toMessages(self::parse(self::SAMPLE), self::context())
		);
	}

	/** A paragraph among the sections sends the window to the description: the title is a heading */
	public function testDiscordDescriptionHeadings(): void {
		$document = self::parse(
			'<popup window="w">T</popup><window id="w" title="T">'
			. '<section><h2>Bans <cmd label="Refresh">refresh</cmd></h2>1 ban</section>'
			. '<section title="Plain">text</section>More</window>'
		);
		$this->assertSame(
			[
				[
					'content' => '',
					'embeds' => [
						[
							'title' => 'T',
							'description' => "### Bans `Refresh`\n1 ban\n### Plain\ntext\n\nMore",
						],
					],
				],
			],
			(new DiscordExporter())->toMessages($document, self::context())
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
