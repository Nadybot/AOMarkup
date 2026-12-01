<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, DefaultTheme, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Node\StyleName;
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <kbd>: what the user typed, echoed back; the exporter adds the quotes */
final class KbdTest extends TestCase {
	private const MESSAGE = 'No formula <kbd>it\'s "x"</kbd> found.';

	public function testGameQuotesTheHighlightedText(): void {
		$this->assertSame('No formula \'<font color=#FFFFFF>it\'s "x"</font>\' found.', self::export(new AomlExporter(), self::MESSAGE));
		$this->assertSame('No formula \'<highlight>it\'s "x"<end>\' found.', self::export(new BbmlExporter(), self::MESSAGE));
	}

	public function testTextQuotesIt(): void {
		$this->assertSame("No formula 'it's \"x\"' found.\n", self::export(new PlainExporter(), self::MESSAGE));
		$this->assertStringContainsString("'\e[38;2;255;255;255mit's \"x\"", self::export(new AnsiExporter(), self::MESSAGE));
	}

	public function testDiscordShowsInlineCode(): void {
		$this->assertSame(
			[['content' => 'No formula `@everyone **x**` found.']],
			(new DiscordExporter())->toMessages(self::parse('No formula <kbd>@everyone **x**</kbd> found.'), self::context())
		);
		$this->assertSame(
			[['content' => 'No formula ``a`b`` found.']],
			(new DiscordExporter())->toMessages(self::parse('No formula <kbd>a`b</kbd> found.'), self::context())
		);
	}

	public function testDiscordQuotesItInACodeBlock(): void {
		$messages = (new DiscordExporter())->toMessages(
			self::parse('<table><tr><th>Name</th></tr><tr><td><kbd>x</kbd></td></tr></table>'),
			self::context()
		);
		$this->assertStringContainsString("'x'", $messages[0]['content'] ?? '');
	}

	public function testHtml(): void {
		$this->assertStringContainsString(
			'No formula <kbd class="aom-kbd">it&#39;s &quot;x&quot;</kbd> found.',
			self::export(new HtmlExporter(), self::MESSAGE)
		);
	}

	public function testRoundTrip(): void {
		$aoxml = self::export(new AoXmlSerializer(), self::MESSAGE);
		$this->assertSame("No formula <kbd>it's \"x\"</kbd> found.\n", $aoxml);
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
	}

	public function testBuilderAndFormat(): void {
		$serialize = static fn (Document $d): string => (new AoXmlSerializer())->export($d, self::context());
		$this->assertSame(
			"No formula <kbd>a&lt;/b&gt;</kbd> found.\n",
			$serialize(B::document(B::format('No formula {name} found.', name: B::kbd('a</b>'))))
		);
		$this->assertSame(
			"No formula <kbd>a&lt;/b&gt;</kbd> found.\n",
			$serialize(B::document(B::format('No formula <kbd>{name}</kbd> found.', name: 'a</b>')))
		);
	}

	public function testTheThemeColourFallsBackToHighlight(): void {
		$theme = new DefaultTheme();
		$this->assertSame($theme->colorOf(StyleName::Strong), $theme->colorOf(StyleName::Kbd));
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
