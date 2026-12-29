<?php declare(strict_types=1);

namespace AO\Markup\Tests\Widget;

use AO\Markup\Build as B;
use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\{AomlExporter, AoXmlSerializer, BbmlExporter, DiscordExporter, HtmlExporter, PlainExporter};
use AO\Markup\Metric\{AoFontMetric, MonospaceMetric, TextMetric};
use AO\Markup\Node\{Align, Container, Node, Style, StyleName, Text};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\TreeDump;
use AO\Markup\Widget\{ExpansionContext, WidgetRegistry};
use AO\Markup\Widget\Builtin\Number;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** <number> pads an inline number to a width, so numbers in running text align */
final class NumberTest extends TestCase {
	private static function ctx(TextMetric $metric): ExpansionContext {
		return new ExpansionContext(new RenderContext(new ArrayPlaceholderProvider([])), $metric);
	}

	/** The content of a fallback as text, with black padding shown as [black: …] */
	private static function shape(Node $node): string {
		if (!$node instanceof Container) {
			throw new \LogicException($node::class);
		}
		$result = '';
		foreach ($node->children as $child) {
			$result .= match (true) {
				$child instanceof Text => $child->text,
				$child instanceof Style => $child->style === StyleName::Black
					? '[black: ' . self::shape($child) . ']'
					: self::shape($child),
				default => throw new \LogicException($child::class),
			};
		}
		return $result;
	}

	/** @param array<string,string> $attributes */
	private function widget(array $attributes, ?TestLogger $logger=null): Number {
		$node = WidgetRegistry::withBuiltins()->create('number', $attributes, $logger ?? TestLogger::create(), new Text('98'));
		$this->assertNotNull($node);
		$widget = $node->widget;
		$this->assertInstanceOf(Number::class, $widget);
		return $widget;
	}

	public function testNumericContentPadsWithBlackZeros(): void {
		$number = new Number(width: 3);
		$this->assertSame('[black: 0]98', self::shape($number->fallback(self::ctx(new AoFontMetric()), new Text('98'))));
		$this->assertSame('[black: 0]98', self::shape($number->fallback(self::ctx(new MonospaceMetric()), new Text('98'))));
	}

	public function testContentThatFillsTheWidthIsKept(): void {
		$number = new Number(width: 3);
		$this->assertSame('190', self::shape($number->fallback(self::ctx(new AoFontMetric()), new Text('190'))));
	}

	public function testOtherContentIsKeptWithAWarning(): void {
		$number = new Number(width: 12);
		foreach ([new AoFontMetric(), new MonospaceMetric()] as $metric) {
			$logger = TestLogger::create();
			$ctx = new ExpansionContext(new RenderContext(new ArrayPlaceholderProvider([]), logger: $logger), $metric);
			$this->assertSame('98-103', self::shape($number->fallback($ctx, new Text('98-103'))));
			$this->assertSame(
				['<number>: "98-103" is not a number, shown without padding'],
				array_map(static fn ($r): string => (string)$r->message, $logger->records->all())
			);
		}
		$logger = TestLogger::create();
		$this->assertSame(
			'<div class="aom-message">98-103</div>',
			(new HtmlExporter())->export(self::document('<number width="12">98-103</number>'), new RenderContext(new ArrayPlaceholderProvider([]), logger: $logger))
		);
		$this->assertCount(1, $logger->records->all());
	}

	public function testLeftPadsOnTheRight(): void {
		$this->assertSame(
			'98 ',
			self::shape((new Number(width: 3, align: Align::Left))->fallback(self::ctx(new MonospaceMetric()), new Text('98')))
		);
	}

	public function testCenterPadsOnBothSides(): void {
		$center = new Number(width: 3, align: Align::Center);
		// 8 px of gap, 4 px per side: one space each, none of them wide enough for a whole digit
		$this->assertSame(' 98 ', self::shape($center->fallback(self::ctx(new AoFontMetric()), new Text('98'))));
		$this->assertSame('98 ', self::shape($center->fallback(self::ctx(new MonospaceMetric()), new Text('98'))));
	}

	public function testSpacesAreRoundedToTheNearestOne(): void {
		$center = new Number(width: 6, align: Align::Center);
		// 32 px of gap, 16 px per side: two black zeros on the left; on the right, 16 px are
		// 3.2 spaces, so 3 (15 px) instead of 4 (20 px), like the padding of table cells
		$this->assertSame('[black: 00]98   ', self::shape($center->fallback(self::ctx(new AoFontMetric()), new Text('98'))));
	}

	public function testWithoutWidthTheContentIsKept(): void {
		foreach ([null, 0] as $width) {
			$number = new Number(width: $width);
			$this->assertSame('98', self::shape($number->fallback(self::ctx(new AoFontMetric()), new Text('98'))));
		}
	}

	public function testAttributes(): void {
		$this->assertSame(3, $this->widget(['width' => '3'])->width);
		$this->assertSame(Align::Right, $this->widget(['width' => '3'])->align);
		$this->assertSame(Align::Left, $this->widget(['width' => '3', 'align' => 'left'])->align);
		$this->assertSame(Align::Center, $this->widget(['width' => '3', 'align' => 'center'])->align);
	}

	public function testBadAttributesGiveWarnings(): void {
		$logger = TestLogger::create();
		$this->widget(['width' => 'wide', 'align' => 'middle', 'ql' => '9'], $logger);
		$this->assertSame([
			'<number>: invalid value "wide" for attribute "width"',
			'<number>: invalid value "middle" for attribute "align"',
			'<number> has no attribute "ql"',
		], array_map(static fn ($r): string => (string)$r->message, $logger->records->all()));
	}

	public function testInGameTargets(): void {
		$document = self::document('<number width="3">98</number>');
		$this->assertSame('<font color=#000000>0</font>98', (new AomlExporter())->export($document, self::render()));
		$this->assertSame('<black>0<end>98', (new BbmlExporter())->export($document, self::render()));
		// A proportional target cannot pad: the black zeros are dropped
		$this->assertSame(
			[['content' => '98']],
			(new DiscordExporter())->toMessages($document, self::render())
		);
	}

	public function testInMonospaceTargets(): void {
		// The black zeros come out as spaces
		$this->assertSame(" 98\n", (new PlainExporter())->export(self::document('<number width="3">98</number>'), self::render()));
	}

	public function testHtmlAlignsItInABox(): void {
		$exporter = new HtmlExporter();
		$this->assertSame(
			'<div class="aom-message"><span class="aom-number" style="min-width:3ch;text-align:right">98</span></div>',
			$exporter->export(self::document('<number width="3">98</number>'), self::render())
		);
		$this->assertStringContainsString(
			'text-align:left">2,5',
			$exporter->export(self::document('<number width="6" align="left">2,5</number>'), self::render())
		);
	}

	public function testCanonicalForm(): void {
		$this->assertSame('<number width="3">98</number>' . "\n", self::serialize('<number width="3">98</number>'));
		$this->assertSame('<number width="3" align="left">98</number>' . "\n", self::serialize('<number width="3" align="left">98</number>'));
		// align right is the default
		$this->assertSame('<number width="9">98</number>' . "\n", self::serialize('<number width="9" align="right">98</number>'));
	}

	public function testBuilder(): void {
		$document = B::document(B::p(B::number(98, width: 3)));
		$this->assertSame(
			TreeDump::document(self::document('<number width="3">98</number>')),
			TreeDump::document($document)
		);

		// The implant use case: the note of a field value carries the QL range
		$range = B::dl(B::dt('Shiny')->add(B::dd(29, note: B::format(
			'(QL {min} - QL {max}) -> {a} / {t}',
			min: B::number('98', width: 3),
			max: B::number(103, width: 3),
			a: '202',
			t: '474',
		))));
		$this->assertSame(
			"<dl>\n"
			. "\t<dt>Shiny</dt><dd>29<note>(QL <number width=\"3\">98</number> - QL <number width=\"3\">103</number>) -&gt; 202 / 474</note></dd>\n"
			. "</dl>\n",
			(new AoXmlSerializer())->export(B::document($range), self::render())
		);
		$this->assertSame(
			"Shiny: 29 (QL  98 - QL 103) -> 202 / 474\n",
			(new PlainExporter())->export(B::document($range), self::render())
		);
	}

	private static function document(string $aoxml): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse($aoxml . "\n");
	}

	private static function serialize(string $aoxml): string {
		return (new AoXmlSerializer())->export(self::document($aoxml), self::render());
	}

	private static function render(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider(['myname' => 'Nadybot', 'symbol' => '!']));
	}
}
