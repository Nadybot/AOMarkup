<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** <optional>: an optional part of a command syntax, shown in brackets */
final class OptionalTest extends TestCase {
	/** @return iterable<string,array{string,string}> */
	public static function provideSyntax(): iterable {
		yield 'parameter' => ['<syntax>alts <optional><param>name</param></optional></syntax>', '!alts [<name>]'];
		yield 'literal' => ['<syntax>raid <optional>all</optional></syntax>', '!raid [all]'];
		yield 'choice' => ['<syntax>tell <optional><param>arg</param>|all</optional></syntax>', '!tell [<arg>|all]'];
		yield 'repeated' => [
			'<syntax>roll <optional><param>arg1</param></optional> <optional><param>arg2</param></optional> ...</syntax>',
			'!roll [<arg1>] [<arg2>] ...',
		];
		yield 'nested' => ['<syntax>a <optional><param>x</param> <optional><param>y</param></optional></optional></syntax>', '!a [<x> [<y>]]'];
	}

	#[DataProvider('provideSyntax')]
	public function testPlainText(string $aoxml, string $expected): void {
		$this->assertSame("{$expected}\n", self::export(new PlainExporter(), $aoxml));
	}

	#[DataProvider('provideSyntax')]
	public function testGame(string $aoxml, string $expected): void {
		$escaped = htmlspecialchars($expected, ENT_NOQUOTES);
		$this->assertSame("<highlight>{$escaped}<end>", self::export(new BbmlExporter(), $aoxml));
		$this->assertSame("<font color=#FFFFFF>{$escaped}</font>", self::export(new AomlExporter(), $aoxml));
	}

	public function testBbmlFromNadybot(): void {
		$this->assertSame(
			'<highlight>!alts [&lt;name&gt;]<end>',
			self::export(new BbmlExporter(), '<syntax>alts <optional><param>name</param></optional></syntax>')
		);
	}

	public function testOtherTargets(): void {
		$aoxml = '<syntax>tell <optional><param>arg</param>|all</optional></syntax>';
		$this->assertStringContainsString('!tell [<arg>|all]', self::export(new AnsiExporter(), $aoxml));
		$this->assertSame(
			[['content' => '`!tell [<arg>|all]`']],
			(new DiscordExporter())->toMessages(self::parse($aoxml), self::context())
		);
		$this->assertStringContainsString('<code class="aom-syntax">!tell [&lt;arg&gt;|all]</code>', self::export(new HtmlExporter(), $aoxml));
	}

	public function testRoundTrip(): void {
		$aoxml = "<syntax>tell <optional><param>arg</param>|all</optional></syntax>\n";
		$this->assertSame($aoxml, self::export(new AoXmlSerializer(), $aoxml));
	}

	public function testBuilder(): void {
		$this->assertSame(
			"<syntax>alts <optional><param>name</param></optional></syntax>\n",
			(new AoXmlSerializer())->export(B::document(B::syntax('alts ', B::optional(B::param('name')))), self::context())
		);
		$this->assertSame(
			"<syntax>raid <optional>all</optional></syntax>\n",
			(new AoXmlSerializer())->export(B::document(B::format('<syntax>raid <optional>all</optional></syntax>')), self::context())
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
