<?php declare(strict_types=1);

namespace AO\Markup\Tests\Export;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AnsiExporter, AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, PlainExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\TreeDump;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The note of a field value (<dd note> or <note>): after the value and unit, in italics, never emphasised */
final class FieldNoteTest extends TestCase {
	private const ELEMENT = '<dl><dt>Mechanical Engineering</dt><dd>719<note>(4.25 × the QL of the target)</note></dd>'
		. '<dt>Weaponsmithing</dt><dd unit="pts">1,200</dd></dl>';

	private const ATTRIBUTE = '<dl><dt>Mechanical Engineering</dt><dd note="(4.25 × the QL of the target)">719</dd>'
		. '<dt>Weaponsmithing</dt><dd unit="pts">1,200</dd></dl>';

	/** @return iterable<string,array{Exporter,string}> */
	public static function provideTargets(): iterable {
		yield 'aoml' => [
			new AomlExporter(),
			"Mechanical Engineering:  <font color=#000000>0</font><font color=#FFFFFF>719</font> <i>(4.25 × the QL of the target)</i>\n"
				. 'Weaponsmithing:          <font color=#FFFFFF>1,200</font> pts',
		];
		yield 'bbml' => [
			new BbmlExporter(),
			"Mechanical Engineering:  <black>0<end><highlight>719<end> <i>(4.25 × the QL of the target)</i>\n"
				. 'Weaponsmithing:          <highlight>1,200<end> pts',
		];
		yield 'plain' => [new PlainExporter(), "Mechanical Engineering:   719 (4.25 × the QL of the target)\nWeaponsmithing:         1,200 pts\n"];
		yield 'html' => [
			new HtmlExporter(),
			"<div class=\"aom-message\">\n<dl class=\"aom-fields aom-numeric\">\n"
				. "<dt>Mechanical Engineering</dt><dd>719 <i class=\"aom-note\">(4.25 × the QL of the target)</i></dd>\n"
				. "<dt>Weaponsmithing</dt><dd>1,200 <span class=\"aom-unit\">pts</span></dd>\n</dl>\n</div>",
		];
	}

	#[DataProvider('provideTargets')]
	public function testBothFormsPerTarget(Exporter $exporter, string $expected): void {
		$this->assertSame($expected, $exporter->export(self::parse(self::ELEMENT), self::context()));
		$this->assertSame($expected, $exporter->export(self::parse(self::ATTRIBUTE), self::context()));
	}

	public function testDiscord(): void {
		$this->assertSame(
			[['content' => "Mechanical Engineering: **719** *(4.25 × the QL of the target)*\nWeaponsmithing: **1,200** pts"]],
			(new DiscordExporter())->toMessages(self::parse(self::ELEMENT), self::context())
		);
	}

	public function testAnsiShowsItInItalics(): void {
		$this->assertStringContainsString("\e[3m(4.25 × the QL of the target)", (new AnsiExporter())->export(self::parse(self::ELEMENT), self::context()));
	}

	public function testCanonicalFormAndBuilder(): void {
		$canonical = "<dl>\n\t<dt>Mechanical Engineering</dt><dd note=\"(4.25 × the QL of the target)\">719</dd>\n"
			. "\t<dt>Weaponsmithing</dt><dd unit=\"pts\">1,200</dd>\n</dl>\n";
		$this->assertSame($canonical, self::serialize(self::parse(self::ELEMENT)));
		$this->assertSame($canonical, self::serialize(self::parse(self::ATTRIBUTE)));
		$built = B::document(B::dl(
			B::dt('Mechanical Engineering')->add(B::dd(719, note: '(4.25 × the QL of the target)')),
			B::dt('Weaponsmithing')->add(B::dd('1,200', unit: 'pts')),
		));
		$this->assertSame(TreeDump::document(self::parse(self::ATTRIBUTE)), TreeDump::document($built));
	}

	public function testANoteWithElementsStaysAnElement(): void {
		$aoxml = "<dl>\n\t<dt>A</dt><dd unit=\"m\">7<note>(QL of <item id=\"1/2\" ql=\"3\">X</item>)</note></dd>\n</dl>\n";
		$this->assertSame($aoxml, self::serialize(self::parse($aoxml)));
		$this->assertSame($aoxml, self::serialize(B::document(B::dl(B::dt('A')->add(
			B::dd(7, unit: 'm', note: B::format('(QL of <item id="1/2" ql="3">{name}</item>)', name: 'X'))
		)))));
		$this->assertSame(
			"A: <font color=#FFFFFF>7</font> m <i>(QL of <a href='itemref://1/2/3'>X</a>)</i>",
			(new AomlExporter())->export(self::parse($aoxml), self::context())
		);
	}

	public function testTheNoteIsNeverEmphasised(): void {
		$this->assertSame(
			'A: <font color=#FFFFFF>7</font> <i>(x <font color=#FFFFFF>QL</font>)</i>',
			(new AomlExporter())->export(self::parse('<dl><dt>A</dt><dd>7<note>(x <strong>QL</strong>)</note></dd></dl>'), self::context())
		);
	}

	public function testDdFirstPutsTheNoteAfterTheTerm(): void {
		$aoxml = '<dl dd-first="true"><dt>Mechanical Engineering</dt><dd note="(rule)">719</dd><dd note="x">12</dd><dt>Nano</dt><dd>1,200</dd></dl>';
		$this->assertSame("  719 Mechanical Engineering (rule)\n   12 x\n1,200 Nano\n", (new PlainExporter())->export(self::parse($aoxml), self::context()));
		$this->assertSame(
			[['content' => "**719** Mechanical Engineering *(rule)*\n**12** *x*\n**1,200** Nano"]],
			(new DiscordExporter())->toMessages(self::parse($aoxml), self::context())
		);
	}

	public function testTintColoursTheNoteLikeTheName(): void {
		$document = B::tint(B::document(B::dl(B::dt('A')->add(B::dd(7, note: 'n')))), '#FF0000');
		$this->assertSame(
			'<font color=#FF0000>A</font>: <font color=#FFFFFF>7</font> <i><font color=#FF0000>n</font></i>',
			(new AomlExporter())->export($document, self::context())
		);
	}

	/** @return iterable<string,array{string,string,list<string>}> */
	public static function provideMistakes(): iterable {
		yield 'a note before the value' => [
			'<dl><dt>A</dt><dd><note>n</note>7</dd></dl>',
			"<dl>\n\t<dt>A</dt><dd note=\"n\">7</dd>\n</dl>\n",
			['<note> belongs at the end of <dd>, showing it after the value'],
		];
		yield 'two notes' => [
			'<dl><dt>A</dt><dd>7<note>a</note><note>b</note></dd></dl>',
			"<dl>\n\t<dt>A</dt><dd note=\"a b\">7</dd>\n</dl>\n",
			['<dd> with more than one <note>, joining them'],
		];
		yield 'attribute and element' => [
			'<dl><dt>A</dt><dd note="a">7<note>b</note></dd></dl>',
			"<dl>\n\t<dt>A</dt><dd note=\"a\">7</dd>\n</dl>\n",
			['A <dd> cannot have a note attribute and a <note>; using the note attribute'],
		];
		yield 'an empty note is none' => ['<dl><dt>A</dt><dd note="">7<note> </note></dd></dl>', "<dl>\n\t<dt>A</dt><dd>7</dd>\n</dl>\n", [
			'A <dd> cannot have a note attribute and a <note>; using the note attribute',
		]];
		yield 'a note outside of <dd>' => ['a <note>b</note>', "a <i>b</i>\n", ['<note> only belongs in <dd>, showing its content in italics']];
	}

	/** @param list<string> $warnings */
	#[DataProvider('provideMistakes')]
	public function testMistakes(string $aoxml, string $expected, array $warnings): void {
		$logger = TestLogger::create();
		$document = (new AoXmlParser(WidgetRegistry::withBuiltins(), $logger))->parse($aoxml);
		$this->assertSame($expected, self::serialize($document));
		$this->assertSame(
			array_map(static fn (string $w): string => "AoXML line 1: {$w}", $warnings),
			array_map(static fn ($r): string => (string)$r->message, $logger->records->all())
		);
	}

	private static function parse(string $aoxml): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins(), TestLogger::create()))->parse($aoxml);
	}

	private static function serialize(Document $document): string {
		return (new AoXmlSerializer())->export($document, self::context());
	}

	private static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider([]));
	}
}
