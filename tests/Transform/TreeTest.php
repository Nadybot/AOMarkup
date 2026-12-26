<?php declare(strict_types=1);

namespace AO\Markup\Tests\Transform;

use AO\Markup\Document;
use AO\Markup\Node\Node;
use AO\Markup\Node\{Color, Paragraph, Text};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Transform\Tree;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\TestCase;

/** Tree::walkDocument(): like mapDocument(), but the map gets the ancestors */
final class TreeTest extends TestCase {
	public function testTheMapGetsTheAncestorChain(): void {
		$document = self::parse('<color value="#0000FF"><color value="#00FF00">x</color></color>');
		$chains = [];
		Tree::walkDocument($document, static function (Node $node, array $ancestors) use (&$chains): Node {
			$chains []= [self::describe($node), array_map(self::describe(...), $ancestors)];
			return $node;
		});
		$this->assertSame(
			[
				['P', []],
				['#0000FF', ['P']],
				['#00FF00', ['P', '#0000FF']],
				['"x"', ['P', '#0000FF', '#00FF00']],
			],
			$chains
		);
	}

	public function testAMappedNodeIsTheAncestorOfItsChildren(): void {
		$document = self::parse('<color value="#FF0000">x</color>');
		$seen = [];
		Tree::walkDocument($document, static function (Node $node, array $ancestors) use (&$seen): Node {
			if ($node instanceof Color) {
				$node = new Color('#0000FF', new Text('mapped: '), ...$node->children);
			}
			$seen []= self::describe($node);
			return $node;
		});
		// The Text is mapped again, as the child of the mapped colour
		$this->assertSame(['P', '#0000FF', '"mapped: "', '"x"'], $seen);
	}

	public function testUnchangedDocumentsKeepTheirIdentity(): void {
		$document = self::parse('unchanged paragraph');
		$this->assertSame(
			$document,
			Tree::walkDocument($document, static fn (Node $node): Node => $node)
		);
	}

	public function testStructuralNodesAreDescendedInto(): void {
		$document = self::parse(
			'<dl><dt>a</dt><dd><color value="#123456">v</color></dd></dl>'
			. '<table><tr><td><color value="#654321">t</color></td></tr></table>'
		);
		$seen = [];
		Tree::walkDocument($document, static function (Node $node) use (&$seen): Node {
			if ($node instanceof Color) {
				$seen []= $node->hex;
			}
			return $node;
		});
		$this->assertSame(['#123456', '#654321'], $seen);
	}

	private static function describe(Node $node): string {
		return match (true) {
			$node instanceof Color => $node->hex,
			$node instanceof Paragraph => 'P',
			$node instanceof Text => "\"{$node->text}\"",
			default => $node::class,
		};
	}

	private static function parse(string $input): Document {
		return (new AoXmlParser(WidgetRegistry::withBuiltins(), TestLogger::create()))->parse($input);
	}
}
